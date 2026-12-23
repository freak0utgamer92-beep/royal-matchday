<?php
require_once __DIR__.'/../services/TrainingCenterService.class.php';

class TrainingModel implements IModel {
    private $_db;
    private $_websoccer;

    public function __construct($db, $i18n, $websoccer) {
        $this->_db=$db;
        $this->_websoccer=$websoccer;
    }

    public function renderView() { return true; }

    public function getTemplateParameters() {
        $env=$this->_websoccer;
        $db=$this->_db;
        $now=(int)getNowAsTimestamp();
        $teams=TrainingCenterService::teams($env,$db);
        $squad=(string)$env->getRequestParameter('squad');
        if (!isset(TrainingCenterService::SQUADS[$squad])) $squad='pro';
        $offset=max(-52,min(12,(int)$env->getRequestParameter('training_week')));
        $week=TrainingCenterService::monday($now,$offset);
        $end=$week->modify('+7 days');
        $tab=(string)$env->getRequestParameter('training_tab');
        $selected=(int)$env->getRequestParameter('training_match');
        $tabs=['overview'=>'Übersicht','plan'=>'Wochenplan','preparation'=>'Spielvorbereitung','tactics'=>'Taktiktraining',
            'individual'=>'Einzeltraining','fitness'=>'Belastung & Fitness','staff'=>'Trainerteam'];
        if (!isset($tabs[$tab])) $tab='overview';
        $out=['teams'=>$teams,'squad'=>$squad,'team'=>$teams[$squad]??0,'tabs'=>$tabs,'tab'=>$tab,'week'=>$offset,
            'label'=>$week->format('d.m.').' – '.$end->modify('-1 day')->format('d.m.Y'),'ready'=>TrainingCenterService::installed($db),
            'squads'=>TrainingCenterService::SQUADS,'suppress_global_sidebar'=>true];
        $team=$out['team'];
        if (!$team || !$out['ready']) return $out;
        $settings=TrainingCenterService::settings($db,$team,$squad);
        $matches=TrainingCenterService::calendar($db,$team,$squad,min($now,$week->getTimestamp()),max($end->getTimestamp()+8*86400,$now+(in_array($tab,['individual','fitness'],true)?105:($tab==='preparation'?84:45))*86400));
        $context=(string)$env->getConfig('context_root');
        $club=TrainingCenterService::rows($db,"SELECT name,bild FROM verein WHERE id=$team")[0]??[];
        $club['picture']=self::picture('club',$club['bild']??'',$context);
        $upcoming=array_values(array_filter($matches,static fn($match)=>!$match['played'] && !$match['minutes'] && $match['kickoff']>$now));
        $next=array_column($tab==='preparation'?$upcoming:$matches,null,'id')[$selected]??($upcoming[0]??null);
        if ($tab==='preparation' && $next && ($next['kickoff']<$week->getTimestamp() || $next['kickoff']>=$end->getTimestamp())
            && $env->getRequestParameter('training_week')===null) {
            $week=TrainingCenterService::monday(max($now,(int)$next['kickoff']-86400));
            $end=$week->modify('+7 days');
            $offset=(int)TrainingCenterService::monday($now)->diff($week)->format('%r%a')/7;
            $out['week']=$offset;
            $out['label']=$week->format('d.m.').' – '.$end->modify('-1 day')->format('d.m.Y');
        }
        $days=[];
        for ($i=0;$i<7;$i++) {
            $day=$week->modify("+$i days")->format('Y-m-d');
            $days[$day]=['date'=>$day,'label'=>['Mo','Di','Mi','Do','Fr','Sa','So'][$i],'matches'=>[],'slots'=>[],'load'=>0];
            foreach (TrainingCenterService::HOURS as $slot=>$hour) $days[$day]['slots'][$slot]=['future'=>TrainingCenterService::due($day,$slot)>$now];
        }
        foreach ($matches as &$m) {
            $m['home_logo']=self::picture('club',$m['home_logo'],$context);
            $m['away_logo']=self::picture('club',$m['away_logo'],$context);
            $m['competition_logo']=self::picture($m['type']==='Ligaspiel'?'league':'cup',$m['competition_logo'],$context);
            $day=date('Y-m-d',(int)$m['kickoff']);
            $m['date']=$day;
            $m['time']=date('d.m.Y H:i',(int)$m['kickoff']);
            $m['picker_week']=(int)(TrainingCenterService::monday($now)->diff(TrainingCenterService::monday(max($now,(int)$m['kickoff']-86400)))->format('%r%a')/7);
            if (isset($days[$day])) $days[$day]['matches'][]=$m;
            if ((int)$m['id']===(int)($next['id']??0)) $next=$m;
        }
        unset($m);
        $matchesById=array_column($matches,null,'id');
        $upcoming=array_map(static fn($match)=>$matchesById[$match['id']],$upcoming);
        if (in_array($tab,['individual','fitness'],true) && TrainingPhysicalService::ready($db)) {
            $lineups=TrainingPhysicalService::nominations($db,$team,$squad==='youth',
                TrainingPhysicalService::openMatchRows($db,$team,$squad==='youth',$now,$now+105*86400));
            foreach ($upcoming as &$match) $match['nominations']=$lineups[$match['id']]??[];
            unset($match);
        }
        $types=TrainingCenterService::TYPES;
        $camp=$squad==='youth'?null:TrainingCenterService::camp($db,$team,$week->getTimestamp(),$end->getTimestamp());
        foreach ($days as &$dayEntry) {
            $date=$dayEntry['date'];
            $today=date('Y-m-d',$now);
            $dayEntry['status']=$date===$today?'today':($date<$today?'past':'future');
            foreach ($dayEntry['slots'] as $number=>&$entry) {
                $due=TrainingCenterService::due($date,$number);
                $rules=TrainingCenterService::slotRules($matches,$due,$now,false,$tab==='preparation'?(int)($next['id']??0):0);
                $entry['match_id_next']=(int)($rules['next']['id']??0);
                $entry['prep_fixture']=$rules['next'] ? $rules['next']['time'].' · '.$rules['next']['home_name'].' – '.$rules['next']['away_name'] : '';
                $entry['clock']=date('H:i',$due);
                $entry['allowed']=[];
                foreach ($types as $key=>$definition) {
                    $campSlot=$camp && $due>=(int)$camp['datum_start'] && $due<=(int)$camp['datum_ende'];
                    if ((!$campSlot || $key==='free') && TrainingCenterService::permitted($key,$rules)) {
                        $entry['allowed'][$key]=TrainingCenterService::cap($squad,$key,$rules);
                    }
                }
                $entry['targets']=[];
                if ($tab==='plan' && $entry['future']) foreach ($upcoming as $fixture) {
                    $fixtureRules=TrainingCenterService::slotRules($matches,$due,$now,false,(int)$fixture['id']);
                    if ($campSlot || !TrainingCenterService::permitted('prep_scout',$fixtureRules)) continue;
                    $limits=[];
                    foreach ($types as $id=>$definition) {
                        if ($definition[1]==='prep' && TrainingCenterService::permitted($id,$fixtureRules)) $limits[$id]=TrainingCenterService::cap($squad,$id,$fixtureRules);
                    }
                    $entry['targets'][]=['id'=>$fixture['id'],'label'=>$fixture['time'].' · '.$fixture['home_name'].' – '.$fixture['away_name'],'limits'=>$limits];
                }
                $entry['can_train']=count($entry['allowed'])>1 || $entry['targets'];
                $entry['label']=$rules['matchday'] && isset($entry['allowed']['regeneration']) ? 'Regeneration planen'
                    : ($rules['matchday'] && isset($entry['allowed']['prep_scout']) ? 'Matchvorbereitung planen' : 'Training planen');
            }
            unset($entry);
        }
        unset($dayEntry);
        $units=TrainingCenterService::units($db,$team,$squad,$week->format('Y-m-d'),$end->format('Y-m-d'));
        foreach ($units as $unit) {
            $day=$unit['training_date'];
            $slot=(int)$unit['slot'];
            $days[$day]['slots'][$slot]+=$unit;
            $days[$day]['slots'][$slot]['result']=json_decode($unit['effect']??'',true);
            $days[$day]['slots'][$slot]['target']=$matchesById[$unit['match_id']]??null;
            if ($tab==='plan' && (int)$unit['match_id'] && isset($matchesById[$unit['match_id']])) {
                $rules=TrainingCenterService::slotRules($matches,(int)$unit['due_at'],$now,false,(int)$unit['match_id']);
                $days[$day]['slots'][$slot]['match_id_next']=(int)($rules['next']['id']??0);
                $days[$day]['slots'][$slot]['prep_fixture']=$unit['match_id'] && $rules['next'] ? $rules['next']['time'].' · '.$rules['next']['home_name'].' – '.$rules['next']['away_name'] : '';
                foreach ($types as $key=>$def) if ($def[1]==='prep') {
                    if (TrainingCenterService::permitted($key,$rules)) $days[$day]['slots'][$slot]['allowed'][$key]=TrainingCenterService::cap($squad,$key,$rules);
                    else unset($days[$day]['slots'][$slot]['allowed'][$key]);
                }
            }
            if (in_array($unit['state'],['planned','done'],true)) {
                $days[$day]['load']+=(TrainingCenterService::TYPES[$unit['kind']][4]??0)*(int)$unit['intensity'];
            }
        }
        $players=TrainingCenterService::roster($db,$team,$squad,$now);
        $portraits=[];
        if ($squad==='youth' && in_array($tab,['individual','fitness'],true)
            && TrainingCenterService::rows($db,"SHOW COLUMNS FROM youthplayer LIKE 'portrait_url'")) {
            $portraits=array_column(TrainingCenterService::rows($db,"SELECT id,portrait_url FROM youthplayer WHERE team_id=$team"),'portrait_url','id');
        }
        foreach ($players as &$player) {
            $player['picture']=self::picture('player',$portraits[$player['id']]??$player['picture']??'',$context);
        }
        unset($player);
        $periods=TrainingPhysicalService::periods($db,$team,$squad,$week->getTimestamp(),$end->getTimestamp());
        $names=array_column($players,'name','id');
        $outcomes=[];
        foreach (TrainingPhysicalService::results($db,$team,$squad,$week->format('Y-m-d'),$end->format('Y-m-d')) as $effect) {
            $outcomes[$effect['training_date']][$effect['period_id']]=$effect;
        }
        foreach ($days as $key=>&$day) {
            $begin=new DateTimeImmutable($key);
            $day['personal']=[];
            foreach ($periods as $period) {
                if ($period['start_at']<$begin->modify('+1 day')->getTimestamp() && min($period['end_at'],$period['cancelled_at']??PHP_INT_MAX)>$begin->getTimestamp()) {
                    $day['personal'][]=['name'=>$names[$period['player_id']]??'Ehemaliger Kaderspieler','label'=>TrainingPhysicalService::KINDS[$period['kind']], 'effect'=>$outcomes[$key][$period['id']]??null];
                }
            }
        }
        unset($day);
        $staff=TrainingCenterService::staff($db,$team,$squad,(int)$teams['pro']);
        $coach=TrainingCenterService::responsibleStaff($staff,$squad);
        $meanFresh=TrainingCenterService::average($players,'freshness');
        $meanFit=TrainingCenterService::average($players,'fitness');
        $tactics=TrainingCenterService::tactics($env,$db,$team,$squad,$next);
        $scope=TrainingCenterService::quote($db,$squad);
        $trendStart=TrainingCenterService::quote($db,$week->modify('-4 weeks')->format('Y-m-d'));
        $trendEnd=TrainingCenterService::quote($db,$end->format('Y-m-d'));
        $chart=TrainingCenterService::rows($db,"SELECT YEARWEEK(training_date,3) week,AVG(freshness) freshness,AVG(fitness) fitness
            FROM training_center_snapshot WHERE team_id=$team AND squad=$scope AND training_date>=$trendStart AND training_date<$trendEnd GROUP BY week ORDER BY week");
        $completed=TrainingCenterService::rows($db,"SELECT tactics,kind FROM training_center_unit WHERE team_id=$team AND squad=$scope
            AND state='done' AND executed_at>=".($now-28*86400)." AND tactics IS NOT NULL");
        $prep=$next ? TrainingCenterService::rows($db,"SELECT kind,state,training_date,slot,due_at FROM training_center_unit WHERE team_id=$team AND squad=$scope
            AND match_id=".(int)$next['id']." ORDER BY training_date,slot") : [];
        $titles=[];
        foreach (TacticsV2Catalog::get()['team'] as $key=>$opts) {
            if (isset($tactics['document']['team'][$key])) {
                $value=$tactics['document']['team'][$key];
                $titles[$opts['label']??$key]=$opts['values'][$value]??$value;
            }
        }
        $rosterById=array_column($players,null,'id');
        $roles=[];
        foreach ($tactics['document']['slots']??[] as $role) {
            $roles[]=['position'=>$role['position'],'player'=>$rosterById[$role['player_id']]['name']??'–',
                'role'=>TacticsV2Catalog::get()['roles'][$role['role']]['label']??$role['role']];
        }
        $_SESSION['training_center_token']=$_SESSION['training_center_token']??bin2hex(random_bytes(32));
        $atRisk=count(array_filter($players,static fn($p)=>!$p['injured'] && $p['risk']>=2));
        $personalTab=in_array($tab,['individual','fitness'],true);
        $individualTypes=$personalTab ? IndividualTrainingService::availableTypes($db,$squad==='youth') : [];
        $profiles=$personalTab ? $this->individualProfiles($players,$team,$squad,$club,$individualTypes,$now) : [];
        $prepChoices=[];
        if ($tab==='preparation' && $next) foreach ($days as $d) foreach ($d['slots'] as $unit) {
            if (!$unit['future'] || (int)$unit['match_id_next']!==(int)$next['id']) continue;
            foreach ($unit['allowed'] as $key=>$cap) if ($types[$key][1]==='prep' && (empty($unit['kind']) || $unit['kind']==='free' || $unit['state']==='archived'
                || ($unit['kind']===$key && $unit['state']==='planned' && (int)$unit['match_id']===(int)$next['id']))) $prepChoices[$key]=true;
        }
        $dateOfMatch=$next ? TrainingCenterService::monday((int)$next['kickoff']) : $week;
        $prepWeek=(int)round(($dateOfMatch->getTimestamp()-TrainingCenterService::monday($now)->getTimestamp())/(7*86400));
        $trainingApprovals=$squad==='pro' && !$offset && in_array($tab,['overview','plan'],true)
            ? ClubTrainingApprovals::pending($db,$team,(int)$env->getUser()->id) : [];
        return $out+['club'=>$club,'prepWeek'=>$prepWeek,'trainingApprovals'=>$trainingApprovals,'approvalToken'=>FanCenterService::token(),
            'weekMatches'=>array_values(array_filter($matches,static fn($match)=>$match['kickoff']>=$week->getTimestamp() && $match['kickoff']<$end->getTimestamp())),
            'coach'=>$coach,'upcoming'=>$upcoming,'prepChoices'=>$prepChoices,
            'physicalReady'=>TrainingPhysicalService::ready($db),'physicalKinds'=>TrainingPhysicalService::KINDS,
            'matchesJson'=>json_encode($personalTab?$upcoming:[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),
            'profilesJson'=>json_encode($profiles,JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),
            'past'=>$offset<0,'days'=>$days,'next'=>$next,'now'=>$now,'players'=>$players,'staff'=>$staff,'settings'=>$settings,
            'types'=>TrainingCenterService::TYPES,'intensities'=>TrainingCenterService::INTENSITIES,'modes'=>TrainingCenterService::MODES,
            'philosophies'=>TrainingCenterService::PHILOSOPHIES,'riskLabels'=>['Niedrig','Normal','Erhöht','Hoch','Kritisch'],
            'freshness'=>$meanFresh!==null?round($meanFresh):null,
            'fitness'=>$meanFit!==null?round($meanFit):null,
            'atRisk'=>$atRisk,'injured'=>count(array_filter($players,static fn($p)=>$p['injured']>0)),
            'chartJson'=>json_encode($chart,JSON_THROW_ON_ERROR|JSON_HEX_TAG),'tactics'=>$tactics,'tacticsTitles'=>$titles,'roles'=>$roles,
            'familiarity'=>TrainingCenterService::familiarity($tactics,$completed),'preparation'=>$prep,
            'camp'=>$camp,
            'templates'=>TrainingCenterService::rows($db,"SELECT name FROM training_center_template WHERE team_id=$team AND squad=$scope ORDER BY name"),
            'assistantPreview'=>$tab==='plan' && $offset>=0 ? TrainingCenterService::assistant($env,$db,$team,$squad,$week,$settings,false,true) : [],
            'individualTypes'=>$individualTypes,
            'individualLevels'=>IndividualTrainingService::getIntensityDefinitions(),
            'token'=>$_SESSION['training_center_token'],
        ];
    }
    private static function picture(string $folder, ?string $value, string $context): string {
        $value=trim((string)$value);
        if (preg_match('~^https?://[^\s]+$~iD',$value)) return $value;
        if (preg_match('~^/(?:uploads/(?:club|player|cup|league)|generated/youth_scout_portraits)/[^?\s]+$~D',$value)
            && !str_contains($value,'..') && !str_contains($value,chr(92))) return rtrim($context,'/').$value;
        return OfficeTicketDesignService::imagePath($folder,$value,$context);
    }

    private function individualProfiles(array $players,int $team,string $squad,array $club,array $types,int $now): array {
        if (!$players) return [];
        $scope=$squad==='youth'?'youth':'senior';
        $history=TrainingCenterService::rows($this->_db,"SELECT H.*,
            (SELECT SUM(new_value-old_value) FROM player_individual_training_log L WHERE L.training_id=H.id) change_points
            FROM (SELECT T.id,T.player_id,T.training_type,T.status,T.date_start,T.days_processed,
                ROW_NUMBER() OVER (PARTITION BY T.player_id ORDER BY T.id DESC) ordinal
                FROM player_individual_training T WHERE T.team_id=$team AND T.player_scope='$scope') H
            WHERE H.ordinal<=6 ORDER BY H.id DESC");
        $byPlayer=[];
        foreach ($history as $row) $byPlayer[(int)$row['player_id']][]=$row;
        $data=[];
        $teamTable=$squad==='youth'?'youthplayer':'spieler';
        $owner=$squad==='youth'?'team_id':'verein_id';
        $discipline=$squad==='youth' ? (TrainingCenterService::rows($this->_db,"SHOW COLUMNS FROM youthplayer LIKE 'gesperrt'") ? 'gesperrt' : '0 AS gesperrt')
            : 'gesperrt,gesperrt_cups';
        $suspensions=array_column(TrainingCenterService::rows($this->_db,"SELECT id,$discipline FROM $teamTable WHERE $owner=$team"),null,'id');
        $bookings=[];
        $effects=[];
        foreach (TrainingPhysicalService::results($this->_db,$team,$squad,date('Y-m-d',$now-30*86400),date('Y-m-d',$now+86400)) as $effect) {
            if (count($effects[$effect['player_id']]??[])<7) $effects[$effect['player_id']][]=$effect;
        }
        foreach (TrainingPhysicalService::periods($this->_db,$team,$squad,$now,$now+105*86400) as $period) {
            $period['start_label']=date('d.m.Y',(int)$period['start_at']);
            $period['end_label']=date('d.m.Y',(int)$period['end_at']-1);
            $bookings[$period['player_id']][]=$period;
        }
        foreach ($players as $player) {
            $id=(int)$player['id'];
            $profile=$player+['club'=>$club['name']??'','logo'=>$club['picture']??'',
                'squad'=>TrainingCenterService::SQUADS[$squad],'history'=>$byPlayer[$id]??[]];
            $profile['w_frische']=$player['freshness'];
            $profile['bookings']=$bookings[$id]??[];
            $profile['suspensions']=$suspensions[$id]??[];
            $profile['physicalHistory']=$effects[$id]??[];
            $profile['goals']=[];
            foreach ($types as $goal=>$definition) {
                if (!IndividualTrainingService::eligibleGoal($definition,(string)$player['position'])) continue;
                $profile['goals'][$goal]=['label'=>$definition['label']];
            }
            $data[$id]=$profile;
        }
        return $data;
    }
}

