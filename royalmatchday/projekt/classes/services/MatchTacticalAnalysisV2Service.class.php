<?php
require_once __DIR__.'/MatchEventMetrics.class.php';
require_once __DIR__.'/MatchClockService.class.php';
require_once __DIR__.'/TacticsV2Catalog.class.php';

/** Read-only match analysis. Input is the same server-filtered journal used by the ticker. */
final class MatchTacticalAnalysisV2Service {
    private const ZONES=['DL','DM','DR','ML','MM','MR','AL','AM','AR'];
    private const TECHNICAL=['match_boundary','weather','commentary','substitution_preparation'];
    public static function build(array $match,array $rows,array $privateTeamIds=[],array $lineups=[],?array $range=null): array {
        $ids=['home'=>(int)($match['match_home_id']??0),'guest'=>(int)($match['match_guest_id']??0)];
        $names=['home'=>(string)($match['match_home_name']??'Heim'),'guest'=>(string)($match['match_guest_name']??'Gast')];
        $owned=[];foreach($ids as $side=>$id)if($id>0&&in_array($id,$privateTeamIds,true))$owned[]=$side;
        $events=[];$seen=[];$players=[];$shootout=['home'=>0,'guest'=>0];$shootoutSeen=false;$options=[];$clockFallback=false;$ordinals=[];$lastRecordedMinute=0;
        $clock=['first_added'=>(int)($match['match_first_half_stoppage_minutes']??0),'regular_end'=>(int)($match['match_regular_time_end_minute']??0),'extra_first_added'=>(int)($match['match_extra_first_half_stoppage_minutes']??0)];
        $visible=max(0,(int)($match['match_minutes']??0));$finished=!empty($match['match_simulated']);
        foreach($rows as $row){
            if(!is_array($row))continue;
            $e=isset($row['event_context'])?json_decode((string)$row['event_context'],true):$row;
            if(!is_array($e)||!is_string($e['event_type']??null)||$e['event_type']==='')continue;
            $e['roles']=array_filter(is_array($e['roles']??null)?$e['roles']:[],static fn($person)=>is_array($person));
            if(isset($e['match_id'])&&(int)$e['match_id']!==(int)($match['match_id']??0))continue;
            $minute=(int)($e['minute']??$row['minute']??0);if($minute<0||$minute>$visible)continue;
            $eventId=(int)($e['event_id']??0);$key=$eventId>0?'id:'.$eventId:'row:'.hash('sha256',json_encode($e));if(isset($seen[$key]))continue;$seen[$key]=true;
            $f=is_array($e['flags']??null)?$e['flags']:[];$c=$f['clock']??null;
            if(($f['physical_model']??'')==='discrete_pitch_v1'&&(int)($f['physical_action_ordinal']??0)>0)$ordinals[(int)$f['physical_action_ordinal']]=true;
            $lastRecordedMinute=max($lastRecordedMinute,$minute);
            if(!is_array($c)||!is_string($c['period']??null)||!is_string($c['label']??null)||!in_array($c['period'],['first','first_added','second','second_added','extra_first','extra_first_added','extra_second','extra_second_added','shootout','penalties','penalty_shootout'],true)){$c=MatchClockService::at($minute,$clock);$clockFallback=true;}
            $e['minute']=$minute;
            $side=array_search((int)($e['team_id']??0),$ids,true);if($side===false)continue;
            $shoot=!empty($f['penalty_shootout'])||in_array($c['period'],['shootout','penalties','penalty_shootout'],true);
            if($shoot){$shootoutSeen=true;if(($e['outcome']??'')==='goal')$shootout[$side]++;continue;}
            if(in_array($e['event_type'],self::TECHNICAL,true)||!empty($f['ticker_v2_observation']))continue;
            $e['_side']=$side;$e['_clock']=['raw_minute'=>$minute,'label'=>(string)$c['label'],'period'=>(string)$c['period']];
            $e['_key']=$key;$e['flags']=$f;$events[]=$e;$options[$minute]=(string)$c['label'];
            foreach($e['roles']??[] as $person){if(!is_array($person))continue;$id=(int)($person['id']??0);$ps=array_search((int)($person['team_id']??0),$ids,true);if($id<1||$ps===false)continue;
                $players[$id]=['id'=>$id,'side'=>$ps,'name'=>(string)($person['name']??('Spieler #'.$id)),'position'=>(string)($person['main_position']??$person['position']??''),'number'=>null,'picture'=>'','point'=>null];
            }
        }
        usort($events,static fn($a,$b)=>[$a['minute'],$a['event_id']??0]<=>[$b['minute'],$b['event_id']??0]);ksort($options);
        foreach($lineups as $side=>$tactic)if(isset($ids[$side]))foreach($tactic['layout']??[] as $point){
            $id=(int)($point['id']??0);if($id<1)continue;
            $players[$id]=array_replace($players[$id]??['id'=>$id,'side'=>$side,'name'=>'Spieler #'.$id,'position'=>'','number'=>null,'picture'=>'','point'=>null],
                ['name'=>(string)($point['name']??$players[$id]['name']??('Spieler #'.$id)),'position'=>(string)($point['position']??''),'number'=>!empty($point['shirt_number'])?(int)$point['shirt_number']:null]);
            if(isset($point['x'],$point['y'])&&is_numeric($point['x'])&&is_numeric($point['y']))$players[$id]['point']=[max(0,min(100,(float)$point['x'])),max(0,min(100,(float)$point['y']))];
        }
        $phases=[['p1','1.–20. Minute',1,20,['first']],['p2','21.–45. Minute',21,45,['first','first_added']],['p3','46.–60. Minute',46,60,['second']],['p4','61.–75. Minute',61,75,['second']],['p5','76.–90. Minute',76,90,['second','second_added']],['p6','91.–105. Minute',91,105,['extra_first','extra_first_added']],['p7','106.–120. Minute',106,120,['extra_second','extra_second_added']]];
        $views=['all'=>self::aggregate($events,$ids,$owned)];$phaseData=[];$viewRanges=[];
        foreach($phases as [$key,$label,$from,$to,$periods]){
            $subset=array_values(array_filter($events,static function($e)use($from,$to,$periods){$base=(int)explode('+',$e['_clock']['label'])[0];return in_array($e['_clock']['period'],$periods,true)&&$base>=$from&&$base<=$to;}));
            if(!$subset)continue;$views[$key]=self::aggregate($subset,$ids,$owned);$viewRanges[$key]=[min(array_column($subset,'minute')),max(array_column($subset,'minute'))];$phaseData[]=['key'=>$key,'label'=>$label,'from'=>$from,'to'=>$to];
        }
        if($range!==null){$a=max(0,min($visible,(int)($range[0]??0)));$b=max($a,min($visible,(int)($range[1]??$visible)));$views['custom']=self::aggregate(array_values(array_filter($events,static fn($e)=>$e['minute']>=$a&&$e['minute']<=$b)),$ids,$owned);$viewRanges['custom']=[$a,$b];}
        $changes=[];$prepared=['home'=>[],'guest'=>[]];$initial=['home'=>null,'guest'=>null];
        foreach($events as $e){$side=$e['_side'];$f=$e['flags'];$teamId=$ids[$side];
            $profileSide=array_search((int)($f['tactics_v2']['team_id']??0),$ids,true);
            if($profileSide!==false&&in_array($profileSide,$owned,true)&&$initial[$profileSide]===null&&!empty($f['tactics_v2']['team']))$initial[$profileSide]=self::settings((array)$f['tactics_v2']['team']);
            $type=$e['event_type'];if(!in_array($type,['tactical_change','formation_change','substitution'],true))continue;
            $own=in_array($side,$owned,true);$raw=(int)$e['minute'];$change=['id'=>$e['_key'],'raw_minute'=>$raw,'clock'=>$e['_clock']['label'],'side'=>$side,'type'=>$type,'players'=>[],'private'=>$own,'source'=>null,'fields'=>[],'plan_id'=>null];
            foreach($e['roles']??[] as $role=>$person)if(is_array($person)&&!empty($person['id'])&&in_array($role,['in','out','player_in','player_out','sub_in','sub_out','actor','incoming','outgoing'],true))$change['players'][]=(int)$person['id'];
            if($own){
                $source=(string)($f['tactics_v2_source']??'');$change['source']=preg_match('/^(base|manual|plan:[1-8])$/D',$source)?$source:null;
                if(preg_match('/^plan:([1-8])$/D',$source,$m))$change['plan_id']=(int)$m[1];
                $tc=$f['tactical_change']??[];$before=self::evidenceDocument($tc['before']['tactics_v2']??null);$after=self::evidenceDocument($tc['after']['tactics_v2']??null);
                if($initial[$side]===null&&$before)$initial[$side]=self::settings($before['team']??[]);
                foreach(TacticsV2Catalog::get()['team'] as $key=>$definition)if(isset($after['team'][$key])&&($before['team'][$key]??null)!==$after['team'][$key])$change['fields'][]=['label'=>$definition['label'],'before'=>$definition['values'][$before['team'][$key]??'']??'Nicht erfasst','after'=>$definition['values'][$after['team'][$key]]??'Nicht erfasst'];
                foreach($after['slots']??[] as $slot=>$assignment){$old=$before['slots'][$slot]??[];foreach(['role','duty','instructions'] as $field)if(($old[$field]??null)!==($assignment[$field]??null))$change['fields'][]=['label'=>'Spieler #'.(int)($assignment['player_id']??0).' · '.['role'=>'Rolle','duty'=>'Aufgabe','instructions'=>'Anweisungen'][$field],'before'=>self::assignmentLabel($field,$old[$field]??null),'after'=>self::assignmentLabel($field,$assignment[$field]??null)];}
            }
            $beforeEvents=array_values(array_filter($events,static fn($x)=>$x['minute']>=max(0,$raw-12)&&$x['minute']<$raw));
            $afterEvents=array_values(array_filter($events,static fn($x)=>$x['minute']>$raw&&$x['minute']<=min($visible,$raw+12)));
            $before=self::aggregate($beforeEvents,$ids,[]);$after=self::aggregate($afterEvents,$ids,[]);
            $change['before']=$before['teams'][$side];$change['after']=$after['teams'][$side];$change['before_minutes']=min(12,$raw);$change['after_minutes']=max(0,min(12,$visible-$raw));
            $otherSide=$side==='home'?'guest':'home';$change['before_allowed_shots']=$before['teams'][$otherSide]['shots'];$change['after_allowed_shots']=$after['teams'][$otherSide]['shots'];
            $change['assessment']='Nicht ausreichend bewertbar';
            if($change['before_minutes']>=8&&$change['after_minutes']>=8&&count($beforeEvents)>=8&&count($afterEvents)>=8){$delta=$change['after']['shots']-$change['before']['shots'];$other=$side==='home'?'guest':'home';$allowedDelta=$after['teams'][$other]['shots']-$before['teams'][$other]['shots'];$change['assessment']=$delta-$allowedDelta>1?'Positive Veränderung beobachtet':($delta-$allowedDelta< -1?'Negative Veränderung beobachtet':'Keine eindeutige Veränderung');}
            $change['overlaps']=0;foreach($events as $other)if($other['_key']!==$e['_key']&&in_array($other['event_type'],['substitution','tactical_change','formation_change','red_card','second_yellow_card'],true)&&abs($other['minute']-$raw)<=12)$change['overlaps']++;
            $changes[]=$change;
        }
        foreach($owned as $side){$doc=self::document($match['match_'.$side.'_tactics_v2']??null);foreach($doc['plans']??[] as $plan)$prepared[$side][]=['id'=>$plan['id'],'minute'=>$plan['minute'],'condition'=>$plan['condition'],'priority'=>$plan['priority'],'changes'=>self::settings($plan['changes']??[])];}
        foreach($changes as $i=>&$change){$end=$visible;foreach(array_slice($changes,$i+1) as $later)if($later['side']===$change['side']&&$later['type']!=='substitution'){$end=$later['raw_minute'];break;}$change['until_raw']=$end;$change['duration']=max(0,$end-$change['raw_minute']);}unset($change);
        $regular=['home'=>0,'guest'=>0];$play=['home'=>0,'guest'=>0];foreach($events as $e)if(self::goal($e)){$play[$e['_side']]++;if(!str_starts_with($e['_clock']['period'],'extra_'))$regular[$e['_side']]++;}
        $native=false;foreach($events as $e)if(($e['flags']['physical_model']??'')==='discrete_pitch_v1'){$native=true;break;}
        $fullJournal=$ordinals&&min(array_keys($ordinals))===1&&count($ordinals)===max(array_keys($ordinals))&&$lastRecordedMinute>=max(0,$visible-1)&&count($rows)<10000;
        $scoreAvailable=$native&&$fullJournal;
        $recordedPenalties=[];foreach(['home','guest'] as $side){$p=$match['match_penalty_goals_'.$side]??$match['match_'.$side.'_penalty_goals']??null;$recordedPenalties[$side]=$p===null?null:(int)$p;}
        // Engine metadata may already contain the future final result during live presentation.
        if(!$shootoutSeen)$shootout=$finished?$recordedPenalties:['home'=>null,'guest'=>null];
        $decision=$match['match_decision_type']??'';$hasExtra=false;foreach($events as $e)if(str_starts_with($e['_clock']['period'],'extra_')){$hasExtra=true;break;}
        $hasExtra=$hasExtra||($finished&&in_array($decision,['penalties','extra_time'],true));
        $showPenalties=$shootoutSeen||($finished&&$decision==='penalties');
        $winner=null;if($finished){$final=$decision==='penalties'?$shootout:($scoreAvailable?$play:['home'=>(int)($match['match_goals_home']??0),'guest'=>(int)($match['match_goals_guest']??0)]);if($final['home']!==null&&$final['guest']!==null&&$final['home']!==$final['guest'])$winner=$final['home']>$final['guest']?'home':'guest';}
        return ['version'=>2,'match_id'=>(int)($match['match_id']??0),'names'=>$names,'owned'=>$owned,'available'=>count($events)>0,'native'=>$native,'full_journal'=>(bool)$fullJournal,'extended'=>self::extended($events),'clock_fallback'=>$clockFallback,'limited'=>count($rows)>=10000,'phases'=>$phaseData,'view_ranges'=>$viewRanges,'clock_options'=>(object)$options,'views'=>$views,'players'=>(object)$players,'changes'=>$changes,'prepared'=>$prepared,'initial'=>$initial,'score'=>['available'=>$scoreAvailable,'regular'=>$scoreAvailable?$regular:null,'play'=>$scoreAvailable?$play:null,'penalties'=>$showPenalties?$shootout:null,'extra_time'=>$hasExtra,'winner'=>$winner,'finished'=>$finished],'definitions'=>self::definitions(),'markers'=>self::markers($events),'info'=>['data'=>'Sichtbares Ereignisjournal','zones'=>'Erfolgreiche Ballaktionen pro Zone; Gastzonen werden auf dieselbe Feldrichtung gespiegelt.','routes'=>'Eindeutige protokollierte Angriffsketten im letzten Drittel, nach erster erfasster Ballaktion im letzten Drittel des Zeitfensters gruppiert. Eine Kette kann mehrere Zeitfenster berühren.','pressing'=>'Tatsächlich ausgeführte Ballattacken unter erfasster V2-Pressingvorgabe. Keine Laufwege ohne Ballaktion.']];
    }
    private static function extended(array $events): bool {foreach($events as $e)if(isset($e['flags']['tactics_v2']))return true;return false;}
    /** Effective event snapshots intentionally have no catalog version/plans. Do not fill missing evidence with defaults. */
    private static function evidenceDocument($value): ?array {
        if(is_string($value))$value=json_decode($value,true);
        if(!is_array($value))return null;
        $team=[];foreach(self::settings((array)($value['team']??[])) as $key=>$item)$team[$key]=$item['value'];
        $slots=[];foreach((array)($value['slots']??[]) as $key=>$slot){
            if(!is_array($slot))continue;
            try{$valid=TacticsV2Catalog::normalize(['version'=>1,'slots'=>[$key=>$slot]]);$slots[$key]=$valid['slots'][$key];}catch(Throwable $error){}
        }
        return ['team'=>$team,'slots'=>$slots];
    }
    private static function document($value): ?array {try{return TacticsV2Catalog::normalize($value);}catch(Throwable $e){return null;}}
    private static function settings(array $values): array {$out=[];foreach(TacticsV2Catalog::get()['team'] as $key=>$item)if(is_string($values[$key]??null)&&isset($item['values'][$values[$key]]))$out[$key]=['value'=>$values[$key],'label'=>$item['label'],'text'=>$item['values'][$values[$key]]];return $out;}
    private static function assignmentLabel(string $field,$value): string {
        $c=TacticsV2Catalog::get();if($field==='role')return $c['roles'][$value??'']['label']??'Nicht erfasst';if($field==='duty')return $c['duties'][$value??'']??'Nicht erfasst';
        $labels=[];foreach(is_array($value)?$value:[] as $key=>$v)if(isset($c['instructions'][$key]['values'][$v]))$labels[]=$c['instructions'][$key]['label'].': '.$c['instructions'][$key]['values'][$v];return $labels?implode(' · ',$labels):'Rollenstandard';
    }
    private static function goal(array $e): bool {return empty($e['flags']['penalty_shootout'])&&($e['flags']['var_decision']??'')!=='overturned'&&($e['flags']['goal_line_decision']??'')!=='no_goal'&&(($e['event_type']??'')==='goal'||(in_array($e['event_type']??'',['penalty','free_kick'],true)&&($e['outcome']??'')==='goal'));}
    private static function emptyTeam(): array {return array_fill_keys(['actions','successful','shots','on_target','goals','passes','passes_ok','regains','high_regains','losses','central','central_ok','wide','wide_ok','depth','depth_ok','dribbles','dribbles_ok','crosses','crosses_ok','overloads','press','press_wins'],0)+['press_coverage'=>false,'press_unknown'=>false,'risk'=>[],'chains'=>[],'counters'=>[],'profiles'=>[]];}
    private static function ratio($n,$d): ?float {return $d>0?round(100*$n/$d,1):null;}
    public static function aggregate(array $events,array $ids,array $owned): array {
        $teams=['home'=>self::emptyTeam(),'guest'=>self::emptyTeam()];$zones=[];foreach(self::ZONES as $zone)$zones[$zone]=['home'=>0,'guest'=>0,'home_ok'=>0,'guest_ok'=>0,'home_press'=>0,'guest_press'=>0,'home_regains'=>0,'guest_regains'=>0,'home_losses'=>0,'guest_losses'=>0,'home_shots'=>0,'guest_shots'=>0,'players'=>[]];
        $players=[];$playerSides=[];$duels=[];$pressSeen=[];$ticks=[];
        foreach($events as $e){$eventSide=$e['_side'];$s=$eventSide;$f=$e['flags'];$type=$e['event_type'];$roles=$e['roles']??[];
            // A defender's deflection is an unsuccessful pass by the passer's team.
            if(MatchEventMetrics::isCompletedPass($e)||MatchEventMetrics::isFailedPass($e)){$passSide=array_search(MatchEventMetrics::passTeamId($e),$ids,true);if($passSide!==false)$s=$passSide;if($type==='defensive_action'&&($e['outcome']??'')==='pass_deflected'&&empty($roles['passer']['team_id']))$s=$eventSide==='home'?'guest':'home';}
            $t=&$teams[$s];if(($f['physical_model']??'')==='discrete_pitch_v1')$t['native_actions']=true;
            foreach($roles as $person)if(!empty($person['id']))$playerSides[(int)$person['id']]=array_search((int)($person['team_id']??0),$ids,true);
            $actor=$roles['passer']??$roles['shooter']??$roles['actor']??$roles['winner']??[];$actorId=(int)($actor['id']??0);$actorSide=array_search((int)($actor['team_id']??0),$ids,true);
            foreach($roles as $person)if(is_array($person)&&!empty($person['id'])&&!isset($players[(int)$person['id']]))$players[(int)$person['id']]=['actions'=>0,'shots'=>0,'goals'=>0,'passes'=>0,'passes_ok'=>0,'dribbles'=>0,'dribbles_ok'=>0,'depth'=>0,'depth_ok'=>0,'regains'=>0,'losses'=>0,'profile'=>null,'profile_clock'=>null];
            $attempt=MatchEventMetrics::isAttempt($e);$goal=self::goal($e);$passOk=MatchEventMetrics::isCompletedPass($e);$passFail=MatchEventMetrics::isFailedPass($e);$ballAction=$attempt||$passOk||$passFail||in_array($type,['duel_ball_won','dribble_completed','ball_carry','sprint_duel','defensive_action','second_ball'],true);
            $success=$passOk||($type==='dribble_completed'&&($f['dribble_resolution']['succeeded']??true))||$type==='duel_ball_won'||($type==='ball_carry'&&($e['outcome']??'')==='advanced')||($type==='sprint_duel'&&(int)($roles['winner']['team_id']??0)===$ids[$s])||($attempt&&MatchEventMetrics::isOnTarget($e));
            if($ballAction){$t['actions']++;$t['successful']+=(int)$success;if($actorId&&$actorSide===$s)$players[$actorId]['actions']++;}
            if($attempt){$t['shots']++;$t['on_target']+=(int)MatchEventMetrics::isOnTarget($e);if($actorId&&$actorSide===$s)$players[$actorId]['shots']++;}
            if($goal){$t['goals']++;if($actorId&&$actorSide===$s&&empty($f['own_goal']))$players[$actorId]['goals']++;}
            if($passOk||$passFail){$ps=$s;
                // Separate resolutions (e.g. a deflection followed by a corner) may share a tick.
                // Journal event IDs are deduplicated at ingestion, never merge real passes by tick.
                {$teams[$ps]['passes']++;$teams[$ps]['passes_ok']+=(int)$passOk;$pid=(int)($roles['passer']['id']??$actorId);if($pid&&isset($players[$pid])){$players[$pid]['passes']++;$players[$pid]['passes_ok']+=(int)$passOk;}
                    $risk=$f['tactics_v2']['team']['buildup_risk']??null;if(in_array($risk,['safe','balanced','risky'],true)){$teams[$ps]['risk'][$risk]['attempts']=($teams[$ps]['risk'][$risk]['attempts']??0)+1;$teams[$ps]['risk'][$risk]['ok']=($teams[$ps]['risk'][$risk]['ok']??0)+(int)$passOk;}
                }
            }
            $zone=strtoupper((string)($e['zone']??''));$zone=preg_match('/^[DMA][LMR]$/D',$zone)?$zone:null;$world=$zone;
            $reference=array_search((int)($e['zone_reference_team_id']??$ids[$eventSide]),$ids,true);
            if($zone&&$reference==='guest')$world=strtr($zone,['D'=>'A','A'=>'D','L'=>'R','R'=>'L']);
            $zone=$world;if($zone&&$s==='guest')$zone=strtr($zone,['D'=>'A','A'=>'D','L'=>'R','R'=>'L']);
            if($ballAction&&$zone){$zones[$world][$s]++;$zones[$world][$s.'_ok']+=(int)$success;foreach($roles as $person)if(is_array($person)&&!empty($person['id']))$zones[$world]['players'][(int)$person['id']]=true;
                $lane=$zone[1]==='M'?'central':'wide';$t[$lane]++;$t[$lane.'_ok']+=(int)$success;if($attempt)$zones[$world][$s.'_shots']++;
                $chain=(int)($e['possession_phase_id']??0);if($chain<1)$chain=(int)($e['chain_id']??0);if($chain<1)$chain=(int)($e['attack_id']??0);if($chain>0)$t['routes_recorded']=true;
                if($zone[0]==='A'&&$chain>0){$laneKey=['L'=>'left','M'=>'center','R'=>'right'][$zone[1]];if(!isset($t['chains'][$chain]))$t['chains'][$chain]=['lane'=>$laneKey,'ok'=>false,'shots'=>0,'goals'=>0];$t['chains'][$chain]['ok']=$t['chains'][$chain]['ok']||$success;$t['chains'][$chain]['shots']+=(int)$attempt;$t['chains'][$chain]['goals']+=(int)$goal;}
            }
            if(!empty($f['counterattack'])&&!empty($f['transition_ball_win_event_id'])){$cid=(int)$f['transition_ball_win_event_id'];$t['counters'][$cid]=($t['counters'][$cid]??false)||$attempt;}
            if(isset($f['tactics_v2'])&&(int)($f['tactics_v2']['team_id']??0)===$ids[$s]){if(($f['tactics_v2']['recording_version']??0)>=2)$t['press_coverage']=true;else $t['press_unknown']=true;
                if(in_array($s,$owned,true)&&$actorId&&$actorSide===$s){$profile=is_array($f['tactics_v2']['player']??null)?$f['tactics_v2']['player']:[];$c=TacticsV2Catalog::get();if(is_string($profile['role']??null)&&isset($c['roles'][$profile['role']])){$ins=[];foreach((array)($profile['instructions']??[]) as $k=>$v)if(is_string($v)&&isset($c['instructions'][$k]['values'][$v]))$ins[]=$c['instructions'][$k]['label'].': '.$c['instructions'][$k]['values'][$v];$players[$actorId]['profile']=['role'=>$c['roles'][$profile['role']]['label'],'duty'=>is_string($profile['duty']??null)?($c['duties'][$profile['duty']]??'Nicht erfasst'):'Nicht erfasst','instructions'=>$ins];$players[$actorId]['profile_clock']=$e['_clock']['label'];}
                    $t['profiles']=self::settings((array)($f['tactics_v2']['team']??[]));
                }
            }
            if(isset($f['pressing_action'])){$p=$f['pressing_action'];$ps=array_search((int)($p['team_id']??0),$ids,true);$pk=($p['team_id']??0).':'.($p['action_ordinal']??$e['_key']);if($ps!==false&&!isset($pressSeen[$pk])){$pressSeen[$pk]=true;$teams[$ps]['press_coverage']=true;$teams[$ps]['press']++;$teams[$ps]['press_wins']+=(int)!empty($p['won']);if($world)$zones[$world][$ps.'_press']++;}}
            if(isset($f['dribble_resolution']['attacker_id'])){$pid=(int)$f['dribble_resolution']['attacker_id'];$ps=self::personSide($pid,$roles,$ids);if($ps!==null){$teams[$ps]['dribbles']++;$teams[$ps]['dribbles_ok']+=(int)!empty($f['dribble_resolution']['succeeded']);if(isset($players[$pid])){$players[$pid]['dribbles']++;$players[$pid]['dribbles_ok']+=(int)!empty($f['dribble_resolution']['succeeded']);}}}
            if(($f['pass_path']['model']??'')==='discrete_through_pass_race_v1'||!empty($f['through_pass_attempt'])){$t['depth']++;$ok=$passOk;$t['depth_ok']+=(int)$ok;$pid=(int)($roles['receiver']['id']??$roles['runner']['id']??0);if(isset($players[$pid])){$players[$pid]['depth']++;$players[$pid]['depth_ok']+=(int)$ok;}}
            if(!empty($f['delivery_resolution'])&&($passOk||$passFail)){$t['crosses']++;$t['crosses_ok']+=(int)$passOk;}
            if(isset($f['numerical_attackers'],$f['numerical_defenders'])&&$f['numerical_attackers']>$f['numerical_defenders']&&$ballAction)$t['overloads']++;
            $winner=null;$loser=null;
            if($type==='duel_ball_won'){$winner=$roles['winner']??$roles['actor']??null;$loser=$roles['loser']??$roles['opponent']??null;}
            if($type==='pass_intercepted'){$winner=$roles['interceptor']??null;$loser=$roles['passer']??null;}
            if($winner){$ws=array_search((int)($winner['team_id']??0),$ids,true);$wid=(int)($winner['id']??0);if($ws!==false){$teams[$ws]['regains']++;if($zone&&($ws===$s?$zone[0]==='A':$zone[0]==='D'))$teams[$ws]['high_regains']++;if($world)$zones[$world][$ws.'_regains']++;if(isset($players[$wid]))$players[$wid]['regains']++;}}
            if($passFail||$loser){$ls=$loser?array_search((int)($loser['team_id']??0),$ids,true):$s;$lid=(int)($loser['id']??$roles['passer']['id']??0);if($ls!==false){$teams[$ls]['losses']++;if($world)$zones[$world][$ls.'_losses']++;if(isset($players[$lid]))$players[$lid]['losses']++;}}
            $a=$roles['winner']??null;$b=$roles['loser']??$roles['opponent']??null;
            if(in_array($type,['duel_ball_won','sprint_duel'],true)&&!empty($a['id'])&&!empty($b['id'])&&($a['team_id']??0)!==($b['team_id']??0)){$pair=[(int)$a['id'],(int)$b['id']];sort($pair);$key=implode(':',$pair);if(!isset($duels[$key]))$duels[$key]=['players'=>$pair,'count'=>0,'wins'=>[]];$duels[$key]['count']++;$duels[$key]['wins'][(int)$a['id']]=($duels[$key]['wins'][(int)$a['id']]??0)+1;}
            $ordinal=(int)($f['physical_action_ordinal']??0);$ball=$e['ball_state']??[];
            if(($f['physical_model']??'')==='discrete_pitch_v1'&&$ordinal>0&&array_key_exists('possession_team_id',$ball)){
                $ballZone=strtoupper((string)($ball['zone']??''));$ballSide=array_search((int)($ball['possession_team_id']??0),$ids,true);
                $ballReference=array_search((int)($ball['zone_reference_team_id']??0),$ids,true);
                if($ballReference==='guest')$ballZone=strtr($ballZone,['D'=>'A','A'=>'D','L'=>'R','R'=>'L']);
                if(!isset($ticks[$ordinal])||$ticks[$ordinal]['id']<(int)($e['event_id']??0))$ticks[$ordinal]=['id'=>(int)($e['event_id']??0),'side'=>$ballSide,'zone'=>$ballReference!==false&&isset($zones[$ballZone])?$ballZone:null];
            }
            unset($t);
        }
        foreach($zones as &$zone){$zone['home_ticks']=0;$zone['guest_ticks']=0;}unset($zone);
        foreach($ticks as $tick)if($tick['side']!==false&&$tick['zone']!==null)$zones[$tick['zone']][$tick['side'].'_ticks']++;
        foreach($zones as &$zone)$zone['players']=array_map('intval',array_keys($zone['players']));unset($zone);
        $indices=[];$defs=self::definitions();foreach($teams as $s=>&$t){$other=$s==='home'?'guest':'home';$opp=$teams[$other];$t['pass_accuracy']=self::ratio($t['passes_ok'],$t['passes']);$t['attacks']=count($t['chains']);$t['counter_attacks']=count($t['counters']);$t['counter_shots']=count(array_filter($t['counters']));$t['routes']=[];foreach(['left','center','right'] as $lane){$chains=array_filter($t['chains'],static fn($a)=>$a['lane']===$lane);$t['routes'][$lane]=['attempts'=>count($chains),'successful'=>count(array_filter($chains,static fn($a)=>$a['ok'])),'shots'=>array_sum(array_column($chains,'shots')),'goals'=>array_sum(array_column($chains,'goals'))];}
            $indices[$s]=['pressing'=>!$t['press_coverage']||$t['press_unknown']?null:self::ratio($t['press_wins'],$t['press']),'center'=>self::ratio($t['central_ok'],$t['central']),'wing'=>self::ratio($t['wide_ok'],$t['wide']),'transition'=>self::ratio($t['counter_shots'],$t['counter_attacks']),'rest_defense'=>self::ratio(count($opp['counters'])-count(array_filter($opp['counters'])),count($opp['counters'])),'defense'=>self::ratio($opp['shots']-$opp['on_target'],$opp['shots']),'compactness'=>null,'buildup'=>$t['pass_accuracy']];
            if(!in_array($s,$owned,true)){$t['profiles']=[];$t['risk']=[];}
        }unset($t);
        foreach($teams as $side=>&$team){
            if(empty($team['native_actions']))foreach(['depth','depth_ok','dribbles','dribbles_ok','crosses','crosses_ok','overloads'] as $metric)if($team[$metric]===0)$team[$metric]=null;
            if(empty($team['routes_recorded'])){$team['attacks']=null;foreach($team['routes'] as &$route)foreach($route as &$value)$value=null;unset($route,$value);}
            if(!$team['press_coverage']||$team['press_unknown'])foreach($zones as &$zone)$zone[$side.'_press']=null;unset($zone);
            unset($team['chains'],$team['counters'],$team['risk'],$team['routes_recorded']);
        }unset($team);
        if(!$ticks)foreach($zones as &$zone){$zone['home_ticks']=null;$zone['guest_ticks']=null;}unset($zone);
        foreach($players as $pid=>&$player){$side=$playerSides[$pid]??null;if($side!==null&&$side!==false&&empty($teams[$side]['native_actions']))foreach(['depth','depth_ok','dribbles','dribbles_ok'] as $metric)if($player[$metric]===0)$player[$metric]=null;}unset($player);
        uasort($duels,static fn($a,$b)=>$b['count']<=>$a['count']);return ['teams'=>$teams,'zones'=>$zones,'indices'=>$indices,'players'=>(object)$players,'duels'=>array_values($duels),'event_count'=>count($events)];
    }
    private static function personSide(int $id,array $roles,array $ids): ?string {foreach($roles as $p)if(is_array($p)&&(int)($p['id']??0)===$id){$s=array_search((int)($p['team_id']??0),$ids,true);return $s===false?null:$s;}return null;}
    private static function definitions(): array {return ['pressing'=>['label'=>'Pressingwirkung','formula'=>'100 × gewonnene / protokollierte Ballattacken. Fehlende Erfassung bleibt unbekannt.'],'center'=>['label'=>'Zentrumskontrolle','formula'=>'100 × erfolgreiche / alle erfassten zentralen Ballaktionen. Kein Anteil am gesamten Ballbesitz.'],'wing'=>['label'=>'Flügelwirkung','formula'=>'100 × erfolgreiche / alle erfassten seitlichen Ballaktionen.'],'transition'=>['label'=>'Umschaltspiel','formula'=>'100 × eindeutig protokollierte Konter mit Abschluss / alle solchen Konter.'],'rest_defense'=>['label'=>'Restverteidigung','formula'=>'100 × erfasste gegnerische Konter ohne Abschluss / alle erfassten gegnerischen Konter. Kein Kausalbeweis für die Absicherung.'],'defense'=>['label'=>'Defensivstabilität','formula'=>'100 × gegnerische Abschlüsse außerhalb des Tores / alle gegnerischen Abschlüsse. Auch Abschlussqualität beeinflusst den Wert.'],'compactness'=>['label'=>'Kompaktheit','formula'=>'Nicht verfügbar: Diese Auswertung verwendet kein vollständiges zeitbezogenes Abstandsmodell aller Mannschaftsteile.'],'buildup'=>['label'=>'Aufbauspiel','formula'=>'100 × angekommene / abgeschlossene Passversuche. Null Versuche ergeben keinen Index.']];}
    private static function markers(array $events): array {
        $corrected=[];$out=[];
        foreach($events as $event)if($event['event_type']==='var_review'&&!empty($event['flags']['rescinded_card_event_id']))$corrected[(int)$event['flags']['rescinded_card_event_id']]=true;
        foreach($events as $event){
            $type=$event['event_type'];
            if(self::goal($event))$type='goal';
            elseif($type==='var_review'&&!empty($event['flags']['rescinded_card_event_id']))$type='card_review';
            elseif(!in_array($type,['substitution','tactical_change','formation_change','red_card','second_yellow_card'],true))continue;
            if(isset($corrected[(int)($event['event_id']??0)])&&in_array($type,['red_card','second_yellow_card'],true))$type='card_corrected';
            $out[]=['id'=>$event['_key'],'clock'=>$event['_clock']['label'],'raw_minute'=>$event['minute'],'side'=>$event['_side'],'type'=>$type];
        }
        return $out;
    }
}
