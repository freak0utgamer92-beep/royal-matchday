<?php

if (empty($admin['r_admin']) || !empty($admin['r_demo'])) {
    http_response_code(403);
    throw new RuntimeException(getMessage('error_access_denied'));
}

require_once __DIR__.'/../includes/player-assessment-review-view.php';
echo '<link rel="stylesheet" href="css/player-assessment-review.css"><main class="assessment-review"><h1>Spielerbewertungen &amp; Datenqualität</h1>';
if (!PlayerAssessmentReviewService::ready($db)) {
    echo '<p><a href="index.php?site=database-migrations">Migration 202611200008 ausführen</a></p></main>';
    return;
}

$tabs=['overview'=>'Übersicht','players'=>'Spielerbewertungen','club'=>'Vereinsprüfung','quality'=>'Datenqualität',
    'identity'=>'Identitätskonflikte','history'=>'Freigabehistorie','stats'=>'Statistiken'];
$tab=is_string($_GET['tab']??'') && isset($tabs[$_GET['tab']??''])?$_GET['tab']:'overview';
$case=is_string($_GET['case']??null)?$_GET['case']:'';
$page=max(1,min(10000,(int)($_GET['p']??1)));
$club=max(0,(int)($_GET['club_id']??0));
$filters=is_array($_GET['filter']??null)?$_GET['filter']:[];
$csrf=(string)$_SESSION['admincenter_csrf'];
$selection='assessment_review_batch';
$error='';$notice='';$results=[];$pending=null;

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['csrf']??null) || $csrf==='' || !hash_equals($csrf,$_POST['csrf'])) {
        http_response_code(403);
        throw new RuntimeException('Ungültige Formularbestätigung.');
    }
    $operation=$_POST['operation']??'';
    $postedCase=is_string($_POST['case']??null)?$_POST['case']:'';
    $token=is_string($_POST['token']??null)?$_POST['token']:'';
    $reason=is_string($_POST['reason']??null)?$_POST['reason']:'';
    try {
        if ($operation==='bulk_preview') {
            $keys=is_array($_POST['cases']??null)?$_POST['cases']:[];
            $selectionMode=$_POST['selection']??'selected';
            if (!in_array($selectionMode,['selected','club_eligible','club_high','club_clean'],true)) throw new InvalidArgumentException('Ungültige Auswahl.');
            if ($selectionMode!=='selected') {
                if (!$club) throw new InvalidArgumentException('Bitte zuerst einen Verein auswählen.');
                $candidates=PlayerAssessmentReviewQueries::list($db,['club_id'=>$club],1,250);
                if ($candidates['more']) throw new InvalidArgumentException('Bitte für diesen Kader Teilmengen von höchstens 250 Spielern prüfen.');
                $keys=array_column($candidates['rows'],'case_key');
            }
            $keys=array_values(array_unique(array_filter($keys,'is_string')));
            if (!$keys || count($keys)>250) throw new InvalidArgumentException('Bitte 1 bis 250 Spieler auswählen.');
            $operationType=$_POST['decision']??'approve';
            if (!in_array($operationType,['approve','deferred','rejected'],true)) throw new InvalidArgumentException('Ungültige Sammelaktion.');
            $candidates=[];
            foreach ($keys as $key) {
                try {
                    $data=PlayerAssessmentReviewService::detail($db,$key);
                    if ($club && $data['clubId']!==$club) throw new InvalidArgumentException('Spieler gehört nicht zum gewählten Verein.');
                    if (!$data['proposal'] && $data['type']!=='s' && $selectionMode!=='selected') continue;
                    if ($selectionMode==='club_high' && $data['quality']['quality']!=='high') continue;
                    if ($selectionMode==='club_clean' && ($data['flags'] || !$data['proposal'])) continue;
                    $issue=$operationType==='approve'?PlayerAssessmentReviewService::issue($data,true):null;
                    if ($operationType!=='approve' && (!$data['proposal'] || $data['status']==='approved')) $issue='Entscheidung für diesen Vorschlag nicht verfügbar.';
                    $candidates[$key]=['token'=>$data['token'],'name'=>$data['playerName'],'issue'=>$issue,'changes'=>$data['plan']['changes']];
                } catch (InvalidArgumentException $problem) {
                    $candidates[$key]=['token'=>'','name'=>$key,'issue'=>$problem->getMessage(),'changes'=>[]];
                }
            }
            if (!$candidates) throw new InvalidArgumentException('Die Auswahl enthält keine Vorschläge.');
            $pending=['id'=>bin2hex(random_bytes(20)),'expires'=>time()+900,'decision'=>$operationType,'items'=>$candidates];
            $_SESSION[$selection]=$pending;
        } elseif ($operation==='bulk_confirm') {
            $pending=$_SESSION[$selection]??null;
            if (!$pending || $pending['expires']<time() || !hash_equals($pending['id'],$token) || ($_POST['confirm']??'')!=='1') {
                throw new InvalidArgumentException('Die Zusammenfassung ist abgelaufen oder die Bestätigung fehlt.');
            }
            if (trim($reason)==='' || mb_strlen(trim($reason))>1000) throw new InvalidArgumentException('Bitte eine Begründung angeben.');
            unset($_SESSION[$selection]);
            $exclude=array_filter((array)($_POST['exclude']??[]),'is_string');
            foreach ($pending['items'] as $key=>$candidate) {
                if ($candidate['issue'] || in_array($key,$exclude,true)) {
                    $results[]=[$key,$candidate['name'],$candidate['issue']??'Ausgeschlossen'];
                    continue;
                }
                try {
                    if ($pending['decision']==='approve') PlayerAssessmentReviewService::approve($db,$key,$candidate['token'],true,false,$reason,$admin);
                    else PlayerAssessmentReviewService::decide($db,$key,$candidate['token'],$pending['decision'],$reason,$admin,true);
                    $results[]=[$key,$candidate['name'],'Gespeichert'];
                } catch (Throwable $problem) {
                    $results[]=[$key,$candidate['name'],$problem instanceof InvalidArgumentException?$problem->getMessage():'Schreibfehler. Bitte Serverprotokoll prüfen.'];
                    if (!($problem instanceof InvalidArgumentException)) error_log($problem->getMessage());
                }
            }
            $pending=null;
        } elseif ($operation==='rollback') {
            if (($_POST['confirm']??'')!=='1') throw new InvalidArgumentException('Bitte die Rücknahme bestätigen.');
            $newLog=PlayerAssessmentReviewService::rollback($db,(int)($_POST['log_id']??0),$reason,$admin);
            $notice='Rücknahme gespeichert. Historie #'.$newLog.'.';
        } else {
            $case=$postedCase;
            if ($operation==='draft') {
                PlayerAssessmentReviewService::draft($db,$case,$token,PlayerAssessmentReviewService::request($_POST),$reason,$admin);
                $notice='Entwurf gespeichert.';
            } elseif ($operation==='approve') {
                if (($_POST['confirm']??'')!=='1') throw new InvalidArgumentException('Bitte die Freigabe ausdrücklich bestätigen.');
                $entry=PlayerAssessmentReviewService::approve($db,$case,$token,false,($_POST['ack']??'')==='1',$reason,$admin);
                $notice='Spielerbewertung freigegeben. Historie #'.$entry.'.';
            } elseif ($operation==='refresh') {
                $case=PlayerAssessmentReviewService::refresh($db,$case,$token,$reason,$admin);
                $notice='Bewertung auf dem aktuellen Spielerstand berechnet.';
            } elseif (in_array($operation,['deferred','rejected','open'],true)) {
                PlayerAssessmentReviewService::decide($db,$case,$token,$operation,$reason,$admin);
                $notice='Entscheidung gespeichert.';
            } else {
                throw new InvalidArgumentException('Unbekannte Aktion.');
            }
        }
    } catch (Throwable $problem) {
        $error=$problem instanceof InvalidArgumentException?$problem->getMessage():'Der Vorgang konnte nicht gespeichert werden. Details stehen im Serverprotokoll.';
        if (!($problem instanceof InvalidArgumentException)) error_log('Spielerbewertungen: '.$problem->getMessage());
    }
}
echo '<nav class="assessment-tabs" aria-label="Spielerbewertungen">';
foreach ($tabs as $key=>$title) echo '<a href="'.arUrl($key).'"'.($key===$tab?' aria-current="page"':'').'>'.arEsc($title).'</a>';
echo '</nav>';
if ($notice!=='') echo '<p class="assessment-notice" role="status">'.arEsc($notice).'</p>';
if ($error!=='') echo '<p class="assessment-warning" role="alert">'.arEsc($error).'</p>';

if ($pending) arBulkPreview($pending,$csrf,$tab,$club);
if ($results) arTable(['Spieler','Ergebnis'],array_map(static fn($row)=>[
    '<a href="'.arUrl('players',['case'=>$row[0]]).'">'.arEsc($row[1]).'</a>',arEsc($row[2])],$results));

if ($case!=='') {
    try {
        arDetail(PlayerAssessmentReviewService::detail($db,$case),$csrf,$tab);
    } catch (InvalidArgumentException $problem) {
        echo '<p class="assessment-warning">'.arEsc($problem->getMessage()).'</p>';
    }
} elseif ($tab==='overview') {
    $counts=PlayerAssessmentReviewQueries::counts($db);
    $conflicts=PlayerAssessmentReviewQueries::conflicts($db,1,6);
    arMetrics($counts+['identities'=>$conflicts['total']]);
    $activity=PlayerAssessmentReviewQueries::activity($db);
    echo '<div class="assessment-grid">';
    arActivity('Letzte Sofascore-Importe',$activity['imports'],static fn($r)=>['index.php?site=sofascore-import#sofascore-run-'.(int)$r['id'],
        'Import #'.$r['id'].' · '.$r['applied_count'].' gespeichert',date('d.m.Y H:i',$r['created_at'])]);
    arActivity('Neue Vorschläge',$activity['updates'],static fn($r)=>[htmlspecialchars_decode(arUrl('players',['case'=>$r['case_key']])),
        $r['name'],date('d.m.Y H:i',$r['updated_at'])]);
    arActivity('Letzte Freigaben',$activity['approvals'],static fn($r)=>[htmlspecialchars_decode(arUrl('history',['log'=>$r['id']])),
        $r['player_name']?:$r['case_key'],date('d.m.Y H:i',$r['created_at'])]);
    arActivity('Fehlgeschlagene Freigaben',$activity['errors'],static fn($r)=>[htmlspecialchars_decode(arUrl('history',['log'=>$r['id']])),
        $r['player_name']?:$r['case_key'],$r['error']]);
    arActivity('Offene Identitäten',$conflicts['rows'],static fn($r)=>[htmlspecialchars_decode(arUrl('identity',['case'=>'s:'.$r['id']])),
        $r['name'],'Sofascore #'.$r['id']]);
    echo '</div>';
} elseif (in_array($tab,['players','club','quality'],true)) {
    $options=PlayerAssessmentReviewQueries::options($db);
    if ($tab==='club') {
        arClub($options['clubs'],$club,$club?PlayerAssessmentReviewQueries::counts($db,$club):[]);
        if ($club) $filters['club_id']=$club;
    } else {
        arFilters($tab,$filters,$options);
    }
    if ($tab==='quality') echo '<p>Die Datenqualität berücksichtigt die Sicherheit der Bewertungs-Engine, belegte Minuten, Vollständigkeit, Wettbewerbe und Positionsdaten. Sammelfreigaben benötigen hohe Qualität und einen unauffälligen Vorschlag.</p>';
    if ($tab!=='club' || $club) {
        $listing=PlayerAssessmentReviewQueries::list($db,$filters,$page);
        arPlayers($listing['rows'],$csrf,$tab,$club);
        arPagination($tab,$page,$listing['more'],['filter'=>$filters,'club_id'=>$club?:null]);
    }
} elseif ($tab==='identity') {
    $list=PlayerAssessmentReviewQueries::conflicts($db,$page);
    arConflicts($list['rows']);
    arPagination($tab,$page,$list['more']);
} elseif ($tab==='history') {
    $id=(int)($_GET['log']??0);
    if ($id>0 && ($entry=PlayerAssessmentReviewService::logEntry($db,$id))) arHistoryDetail($entry,$csrf,$db);
    else {
        $listing=PlayerAssessmentReviewQueries::logs($db,$page);
        arHistory($listing['rows']);
        arPagination($tab,$page,$listing['more']);
    }
} elseif ($tab==='stats') {
    arStatistics(PlayerAssessmentReviewQueries::counts($db),PlayerAssessmentReviewQueries::stats($db));
}
echo '</main><script src="js/player-assessment-review.js" defer></script>';
