<?php
require_once __DIR__.'/../services/TrainingCenterService.class.php';

final class TrainingCenterController implements IActionController {
    private $env;
    private $db;

    public function __construct(I18n $i18n, WebSoccer $env, DbConnection $db) {
        $this->env=$env;
        $this->db=$db;
    }

    public function executeAction($parameters) {
        $data=$_POST;
        $token=$_SESSION['training_center_token']??'';
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || $token==='' || !is_string($data['token']??null) || !hash_equals($token,$data['token'])) {
            throw new Exception('Bitte lade die Trainingszentrale neu und versuche es erneut.');
        }
        $db=$this->db;
        $env=$this->env;
        $teams=TrainingCenterService::teams($env,$db);
        $squad=is_string($data['squad']??null)?$data['squad']:'';
        $team=(int)($teams[$squad]??0);
        if (!$team || !TrainingCenterService::installed($db)) throw new Exception('Diese Mannschaft steht für das Training nicht zur Verfügung.');
        $now=(int)getNowAsTimestamp();
        $offset=max(0,min(12,(int)($data['training_week']??0)));
        $week=TrainingCenterService::monday($now,$offset);
        $scope=TrainingCenterService::quote($db,$squad);
        $operation=$data['training_op']??'';
        TrainingCenterService::ensureSettings($db,$team,$squad);
        TrainingCenterService::atomic($db,function() use($db,$env,$team,$squad,$scope,$week,$now,$operation,$data) {
            $settings=TrainingCenterService::settings($db,$team,$squad,true);
            switch ($operation) {
                case 'personal_fitness':
                    TrainingPhysicalService::book($db,$team,$squad,$data,$now);
                    return;
                case 'personal_cancel':
                    TrainingPhysicalService::cancel($db,$team,$squad,(int)($data['fitness_id']??0),$now);
                    return;
                case 'individual_start':
                    $input=$data['player_ids']??$data['player_id']??'';
                    if (!is_scalar($input) || !preg_match('/^[0-9]{1,10}(?:,[0-9]{1,10}){0,79}$/D',(string)$input)) {
                        throw new Exception('Bitte wähle bis zu 80 Spieler dieser Mannschaft aus.');
                    }
                    $ids=array_values(array_unique(array_map('intval',explode(',',(string)$input))));
                    $clubPlayers=implode(',',$ids);
                    $table=$squad==='youth'?'youthplayer':'spieler';
                    $owner=$squad==='youth'?'team_id':'verein_id';
                    $status=$squad==='youth'?'':' AND status=1';
                    $allowed=TrainingCenterService::rows($db,"SELECT id FROM $table WHERE id IN ($clubPlayers) AND $owner=$team AND COALESCE(verletzt,0)=0$status ORDER BY id FOR UPDATE");
                    if (count($allowed)!==count($ids)) throw new Exception('Mindestens ein Spieler steht für diese Mannschaft nicht zur Verfügung.');
                    IndividualTrainingService::startForSquad($env,$db,$team,$squad,[
                        'player_ids'=>$clubPlayers,'training_type'=>$data['training_type']??'',
                        'intensity'=>$data['intensity']??'','duration'=>$data['duration']??0,'start_date'=>$data['development_start']??''
                    ]);
                    return;
                case 'individual_intensity':
                    IndividualTrainingService::changeIntensity($env,$db,$team,$squad,(int)($data['training_id']??0),
                        is_string($data['intensity']??null)?$data['intensity']:'',$now);
                    return;
                case 'individual_cancel':
                case 'individual_cancel_all':
                    $playerScope=$squad==='youth'?'youth':'senior';
                    $ids=[(int)($data['training_id']??0)];
                    if ($operation==='individual_cancel_all') {
                        $active=IndividualTrainingService::getTeamActiveTrainings($db,$team);
                        $ids=array_column(array_filter($active,static fn($row)=>$row['player_scope']===$playerScope),'id');
                    }
                    $result=IndividualTrainingService::cancelAndRefundTrainings($env,$db,$team,$ids,'Trainingszentrale',true,$playerScope);
                    if (!$result['cancelled']) throw new Exception('Dieses Einzeltraining ist nicht mehr aktiv.');
                    return;
                case 'settings':
                    $mode=$data['mode']??$settings['mode'];
                    $philosophy=$data['philosophy']??$settings['philosophy'];
                    if (!is_string($mode) || !isset(TrainingCenterService::MODES[$mode]) || !is_string($philosophy) || !isset(TrainingCenterService::PHILOSOPHIES[$philosophy])) {
                        throw new Exception('Ungültige Trainingseinstellung.');
                    }
                    $prepare=isset($data['full_settings'])?(int)isset($data['prepare']):(int)$settings['prepare'];
                    $protect=isset($data['full_settings'])?(int)isset($data['protect']):(int)$settings['protect'];
                    $modeSql=TrainingCenterService::quote($db,$mode);
                    $philosophySql=TrainingCenterService::quote($db,$philosophy);
                    TrainingCenterService::query($db,"UPDATE training_center_setting SET mode=$modeSql,philosophy=$philosophySql,prepare=$prepare,protect=$protect,planned_at=0 WHERE team_id=$team AND squad=$scope");
                    if ($mode==='assistant') TrainingCenterService::assistant($env,$db,$team,$squad,$week,
                        array_replace($settings,['mode'=>$mode,'philosophy'=>$philosophy,'prepare'=>$prepare,'protect'=>$protect]));
                    return;
                case 'suggest':
                case 'fill':
                    TrainingCenterService::assistant($env,$db,$team,$squad,$week,$settings,$operation==='fill');
                    return;
                case 'remove_slot':
                case 'slot':
                case 'restday':
                    if ($settings['mode']==='assistant') throw new Exception('Für manuelle Änderungen wähle Manager oder Hybrid.');
                    $day=(string)($data['training_date']??'');
                    if ($day<$week->format('Y-m-d') || $day>=$week->modify('+7 days')->format('Y-m-d') || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)) {
                        throw new Exception('Ungültiges Trainingsdatum.');
                    }
                    $slots=$operation==='restday'?[1,2,3]:[(int)($data['slot']??0)];
                    foreach ($slots as $slot) {
                        if (!isset(TrainingCenterService::HOURS[$slot])) throw new Exception('Ungültiger Trainingsslot.');
                        if (TrainingCenterService::due($day,$slot)<=$now) {
                            if ($operation==='restday') continue;
                            throw new Exception('Die Einheit liegt bereits in der Vergangenheit.');
                        }
                        $clear=in_array($operation,['restday','remove_slot'],true);
                        $kind=$clear?'free':($data['kind']??'');
                        $intensity=$clear?1:(int)($data['intensity']??0);
                        $this->writeSlot($team,$squad,$day,$slot,$kind,$intensity,
                            $operation!=='remove_slot' && ($operation==='restday'||isset($data['locked'])),$now,false,(int)($data['match_id']??0));
                    }
                    return;
                case 'copy':
                case 'template_save':
                case 'template_load':
                    if ($settings['mode']==='assistant' && $operation!=='template_save') throw new Exception('Für manuelle Änderungen wähle Manager oder Hybrid.');
                    $name=trim((string)($data['template_name']??''));
                    if ($operation!=='copy' && ($name==='' || mb_strlen($name)>50)) throw new Exception('Bitte gib einen Vorlagennamen mit höchstens 50 Zeichen an.');
                    $name=TrainingCenterService::quote($db,$name);
                    $source=$operation==='copy'?$week->modify('-7 days'):$week;
                    $entries=TrainingCenterService::units($db,$team,$squad,$source->format('Y-m-d'),$source->modify('+7 days')->format('Y-m-d'));
                    if ($operation==='template_load') {
                        $stored=TrainingCenterService::rows($db,"SELECT units FROM training_center_template WHERE team_id=$team AND squad=$scope AND name=$name")[0]??null;
                        if (!$stored) throw new Exception('Die Trainingsvorlage wurde nicht gefunden.');
                        $entries=json_decode($stored['units'],true,512,JSON_THROW_ON_ERROR);
                    } else {
                        $entries=array_map(static fn($unit)=>[
                            'weekday'=>(int)(new DateTimeImmutable($unit['training_date']))->format('N')-1,
                            'slot'=>(int)$unit['slot'], 'kind'=>$unit['kind'], 'intensity'=>(int)$unit['intensity']
                        ],array_values(array_filter($entries,static fn($unit)=>isset(TrainingCenterService::TYPES[$unit['kind']]))));
                    }
                    if (!$entries) throw new Exception('Der ausgewählte Plan enthält keine Einheiten.');
                    if ($operation==='template_save') {
                        $json=TrainingCenterService::quote($db,json_encode($entries,JSON_THROW_ON_ERROR));
                        TrainingCenterService::query($db,"INSERT INTO training_center_template VALUES($team,$scope,$name,$json) ON DUPLICATE KEY UPDATE units=$json");
                        return;
                    }
                    foreach ($entries as $entry) {
                        $day=$week->modify('+'.(int)$entry['weekday'].' days')->format('Y-m-d');
                        $slot=(int)$entry['slot'];
                        if (TrainingCenterService::due($day,$slot)>$now) {
                            $this->writeSlot($team,$squad,$day,$slot,$entry['kind'],(int)$entry['intensity'],false,$now,true);
                        }
                    }
                    return;
                default:
                    throw new Exception('Unbekannte Trainingsaktion.');
            }
        });
        $env->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Trainingszentrale','Änderungen gespeichert.'));
        return 'training';
    }

    private function writeSlot(int $team,string $squad,string $day,int $slot,$kind,int $level,bool $locked,int $now,bool $skipInvalid=false,int $requestedMatch=0): void {
        $db=$this->db;
        if (!is_string($kind) || !isset(TrainingCenterService::TYPES[$kind])) throw new Exception('Ungültige Trainingsart.');
        $definition=TrainingCenterService::TYPES[$kind];
        $stamp=TrainingCenterService::due($day,$slot);
        $dayStart=(new DateTimeImmutable($day))->getTimestamp();
        $matches=TrainingCenterService::calendar($db,$team,$squad,$dayStart,$dayStart+8*86400);
        $rules=TrainingCenterService::slotRules($matches,$stamp,$now,false,$definition[1]==='prep'?$requestedMatch:0);
        $next=$rules['next'];
        $prep=$definition[1]==='prep';
        $camp=$squad!=='youth' && $kind!=='free' && TrainingCenterService::camp($db,$team,$stamp,$stamp+1);
        if ($camp || !TrainingCenterService::permitted($kind,$rules) || $level<1 || $level>TrainingCenterService::cap($squad,$kind,$rules)
            || ($prep && $requestedMatch && $requestedMatch!==(int)$next['id'])) {
            if ($skipInvalid) return;
            throw new Exception('Diese Einheit ist für den Termin oder das Zielspiel nicht verfügbar.');
        }
        TrainingCenterService::saveSlot($db,$team,$squad,$day,$slot,$kind,$level,$locked,'manual',$prep?(int)$next['id']:0);
    }
}
