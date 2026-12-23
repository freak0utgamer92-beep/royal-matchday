<?php
require_once BASE_FOLDER.'/classes/services/RmdSimulationLabQueue.class.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    if (empty($admin['r_admin']) || !empty($admin['r_demo']) || $_SERVER['REQUEST_METHOD']!=='POST'
        || !is_string($_POST['csrf']??null) || !hash_equals($acCsrf,$_POST['csrf'])) {
        http_response_code(403);
        throw new RuntimeException('Die Formularbestätigung ist ungültig.');
    }
    $state = $_SESSION['rmd_simulation_lab'] ?? ['history'=>[]];
    $action = $_POST['action'] ?? '';
    $owner = (int)($admin['id']??0);
    $id = (string)($_POST['id']??'');
    $queue = isset($db) && $owner>0 && RmdSimulationLabQueue::ready($db);
    $run = null;
    if ($action==='start') {
        if (!$queue) throw new InvalidArgumentException('Bitte zuerst die Migration 202612020016 für das Simulation Lab anwenden.');
        $count = ($_POST['count']??'')==='custom' ? ($_POST['custom_count']??0) : ($_POST['count']??0);
        $run = RmdSimulationLab::newRun((string)($_POST['scenario']??''),(int)$count,RmdSimulationLab::isLocalRequest($_SERVER),
            (string)($_POST['mode']??'full'),(array)($_POST['analysis']??[]),(int)($_POST['seed']??0));
        $run = RmdSimulationLabQueue::create($db,$owner,$run);
    } elseif (in_array($action,['step','load','pause','resume','cancel','results','csv','coverage','compare','export'],true)) {
        if (!$queue) throw new InvalidArgumentException('Bitte zuerst die Migration 202612020016 für das Simulation Lab anwenden.');
        if ($action==='step') $run = RmdSimulationLabQueue::advance($website,$db,$owner,$id);
        elseif (in_array($action,['pause','resume','cancel'],true)) $run = RmdSimulationLabQueue::control($db,$owner,$id,$action);
        else $run = RmdSimulationLabQueue::read($db,$owner,$id);
        if ($action==='results' || $action==='csv') {
            $score = trim((string)($_POST['score']??''));
            $minGoals = max(0,(int)($_POST['min_goals']??0));
            $filtered = [];
            $frequency = [];
            $largest = $richest = 0;
            foreach ($run['score_rows'] as $index=>[$home,$away]) {
                $display = $home.':'.$away;
                $frequency[$display] = ($frequency[$display]??0)+1;
                $largest = max($largest,abs($home-$away));
                $richest = max($richest,$home+$away);
                if (($score==='' || $score===$display) && $home+$away>=$minGoals) $filtered[] = [$index+1,$home,$away];
            }
            if ($action==='csv') {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="rmd-lab-'.$id.'.csv"');
                $file = fopen('php://output','wb');
                fwrite($file,"\xEF\xBB\xBF");
                fputcsv($file,['Spiel','Heim','Gast','Heimtore','Gasttore'],';','"','');
                foreach ($filtered as [$game,$home,$away]) fputcsv($file,[$game,'Labor Heim','Labor Gast',$home,$away],';','"','');
                fclose($file);
                return;
            }
            arsort($frequency);
            $highestWins = $highestScores = [];
            foreach (array_keys($frequency) as $result) {
                [$home,$away] = array_map('intval',explode(':',$result));
                if ($largest>0 && abs($home-$away)===$largest) $highestWins[] = $result;
                if ($home+$away===$richest) $highestScores[] = $result;
            }
            $page = max(1,min(max(1,(int)ceil(count($filtered)/25)),(int)($_POST['number']??1)));
            echo json_encode(['rows'=>array_slice($filtered,($page-1)*25,25),'page'=>$page,'count'=>count($filtered),
                'frequency'=>$frequency,'highest_wins'=>$highestWins,'highest_scores'=>$highestScores],JSON_THROW_ON_ERROR);
            return;
        }
        if ($action==='export') {
            if (empty($run['done'])) throw new InvalidArgumentException('Für diesen Lauf wurden noch keine Spiele ausgewertet.');
            $report = empty($run['coverage']) ? null : RmdLabCoverage::report(
                RmdSimulationLabQueue::inventory($db,$run),$run['coverage'],(int)$run['done'],in_array('diagnose',$run['analysis'],true),$run['scenario']??null
            );
            header('Content-Type: text/html; charset=utf-8');
            header('Content-Disposition: attachment; filename="rmd-lab-auswertung-'.$run['id'].'.html"');
            include __DIR__.'/rmd-simulation-lab-export.inc.php';
            return;
        }
        if ($action==='coverage') {
            if (empty($run['coverage'])) throw new InvalidArgumentException('Dieser Lauf enthält keine gemessenen Coverage-Daten.');
            $diagnose = in_array('diagnose',$run['analysis'],true);
            $report = RmdLabCoverage::report(RmdSimulationLabQueue::inventory($db,$run),$run['coverage'],$run['done'],$diagnose,$run['scenario']??null);
            $selected = (string)($_POST['category']??'');
            $textSearch = mb_strtolower(trim((string)($_POST['text_search']??'')));
            $entryPage = max(1,(int)($_POST['text_page']??1));
            $report['text_measured'] = (bool)array_intersect($run['analysis']??[],['texts','diagnose']);
            $report['variant_rotation'] = ($run['coverage']['rotation']??'')==='least_tried';
            foreach ($report['categories'] as &$category) {
                if ($selected!==$category['name']) unset($category['entries']);
                else {
                    $entries = $category['entries'];
                    if ($textSearch!=='') $entries = array_values(array_filter($entries,static fn($entry)=>
                        str_contains(mb_strtolower($entry['id'].' '.$entry['text'].' '.($entry['main']??'')),$textSearch)));
                    usort($entries,static fn($a,$b)=>($b['metrics']['rendered']??0)<=>($a['metrics']['rendered']??0) ?: $a['id']<=>$b['id']);
                    $category['filtered'] = count($entries);
                    $category['entries'] = array_slice($entries,($entryPage-1)*30,30);
                }
            }
            echo json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        if ($action==='compare') {
            $other = RmdSimulationLabQueue::read($db,$owner,(string)($_POST['other']??''));
            if ($run['status']!=='complete' || $other['status']!=='complete') throw new InvalidArgumentException('Für den Vergleich sind zwei abgeschlossene Läufe erforderlich.');
            $summary = static function(array $entry): array {
                $frequency = [];
                foreach ($entry['score_rows'] as [$home,$away]) {
                    $key = $home.':'.$away;
                    $frequency[$key] = ($frequency[$key]??0)+1;
                }
                $coverage = $entry['coverage'] ?? null;
                return ['id'=>$entry['id'],'seed'=>$entry['seed'],'scenario'=>$entry['scenario'],'target'=>$entry['target'],
                    'strategy'=>$entry['strategy'],'engine'=>$entry['engine'],'settings'=>$entry['settings'],'inventory'=>$entry['inventory']??null,
                    'analysis'=>$entry['analysis'],'frequency'=>$frequency,'matches'=>$entry['score_rows'],
                    'categories'=>$coverage ? count($coverage['categories']) : null,
                    'texts'=>$coverage && array_intersect($entry['analysis'],['texts','diagnose'])
                        ? count(array_filter($coverage['texts'],static fn($text)=>!empty($text['rendered']))) : null];
            };
            $first = $summary($run);
            $second = $summary($other);
            $sameScores = $first['matches']===$second['matches'];
            $errors = static function(array $entry) use ($db): array {
                if (empty($entry['coverage']) || !in_array('diagnose',$entry['analysis'],true)) return [];
                $report = RmdLabCoverage::report(RmdSimulationLabQueue::inventory($db,$entry),$entry['coverage'],$entry['done'],true);
                $findings = [];
                foreach ($report['categories'] as $category) foreach ($category['entries'] as $text) {
                    foreach ($text['findings']['error']??[] as $error) $findings[] = '#'.$text['id'].' · '.$error;
                }
                return $findings;
            };
            $diagnosticsComparable = in_array('diagnose',$run['analysis'],true) && in_array('diagnose',$other['analysis'],true);
            $left = $diagnosticsComparable ? $errors($run) : [];
            $right = $diagnosticsComparable ? $errors($other) : [];
            unset($first['matches'],$second['matches']);
            echo json_encode(['first'=>$first,'second'=>$second,'same_scores'=>$sameScores,
                'diagnostics_comparable'=>$diagnosticsComparable,'new_errors'=>array_values(array_diff($right,$left)),
                'resolved_errors'=>array_values(array_diff($left,$right))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            return;
        }
    } elseif ($action==='inventory-check') {
        if (!$queue) throw new InvalidArgumentException('Das Simulation Lab ist nicht verfügbar.');
        echo json_encode(RmdLabCoverage::checkInventory(RmdLabCoverage::inventory($db)),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        return;
    } elseif ($action==='bench-options' || $action==='bench') {
        if (!$queue) throw new InvalidArgumentException('Bitte zuerst die Migration 202612020016 für das Simulation Lab anwenden.');
        $response = $action==='bench-options'
            ? ['events'=>array_keys(RmdSimulationLab::benchEvents()),'categories'=>array_keys(RmdLabCoverage::inventory($db)['categories'])]
            : RmdSimulationLab::eventBench($db,(string)($_POST['event']??''),(string)($_POST['category']??''),
                (int)($_POST['text_id']??0),(int)($_POST['count']??0));
        echo json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        return;
    } elseif ($action==='development') {
        $profile = (string)($_POST['profile']??'');
        $state['development'] = RmdSimulationLab::development($profile,(int)($_POST['performance']??-1),(int)($_POST['injury']??-1));
        array_unshift($state['history'],['label'=>RmdSimulationLab::PROFILES[$profile],'scope'=>'3 Saisons','result'=>'Ausgewertet']);
    } elseif ($action==='check') {
        array_unshift($state['history'],RmdSimulationLab::check((string)($_POST['check']??'')));
    } else {
        throw new InvalidArgumentException('Unbekannte Aktion.');
    }
    $state['history'] = array_slice($state['history'],0,12);
    unset($state['run']);
    $_SESSION['rmd_simulation_lab'] = $state;
    $state['metrics'] = RmdSimulationLab::metrics($run ?? []);
    $state['reference'] = RmdSimulationLab::reference($run ?? []);
    $state['archives'] = $queue ? RmdSimulationLabQueue::archives($db,$owner) : [];
    if ($run) $state['run'] = array_diff_key($run,array_flip(['score_rows','coverage']))+['coverage_available'=>!empty($run['coverage'])];
    echo json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    echo json_encode(['error'=>$error->getMessage()],JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if (http_response_code()!==403) {
        http_response_code(500);
        error_log('RMD Simulation Lab: '.$error->getMessage());
    }
    echo json_encode(['error'=>http_response_code()===403 ? $error->getMessage() :
        'Der Testlauf konnte nicht fortgesetzt werden. Details stehen im PHP-Fehlerprotokoll.'],JSON_UNESCAPED_UNICODE);
}

