<?php
/** Persistent, evidence-based phase tracker. Tactical observations are separate. */
final class TickerV2MatchPhaseTracker {
    public static function tick(DbConnection $db,SimulationMatch $match) {
        if ($match->editorialOutputPolicy === 'disabled') return null;
        if (!$match->laboratoryCoverage) TickerV2History::restore($db,$match);
        $result=self::advance($db,$match);
        if(!$match->laboratoryCoverage && $match->tickerV2PhaseState && StandardMatchEventLedgerService::isAvailable($db)) {
            $events=$match->standardEventHistory;$last=end($events);
            if($last) {
                $last['ticker_v2_phase_state']=$match->tickerV2PhaseState;
                $db->queryUpdate(array('context_json'=>MatchEventContextCodec::encode($last)),StandardMatchEventLedgerService::TABLE,
                    'match_id = %d AND event_id = %d',array((int)$match->id,(int)$last['event_id']));
            }
        }
        return $result;
    }
    private static function advance(DbConnection $db,SimulationMatch $match) {
        if(!isset($match->tickerV2PhaseState))$match->tickerV2PhaseState=array('candidate'=>null,'announced'=>array(),'last_announcement'=>-20,'count'=>0);
        $state=&$match->tickerV2PhaseState;$minute=(int)$match->minute;
        $events=array_filter($match->standardEventHistory,function($e)use($minute){return (int)$e['minute']>=$minute-8 && (int)$e['minute']<=$minute
            && empty($e['flags']['ticker_v2_observation'])
            && !in_array($e['event_type'],array('match_phase','tactical_observation','tactical_change','match_boundary','weather'),true);});
        $minutes=array_unique(array_column($events,'minute'));
        if(count($events)<12 || count($minutes)<6) {
            // Missing evidence interrupts persistence, it cannot bridge a quiet gap.
            $state['candidate']=null;
            return null;
        }
        $evidenceIds=array_values(array_unique(array_map('intval',array_column($events,'event_id'))));
        $lastEvidenceId=$evidenceIds?max($evidenceIds):0;
        $home=(int)$match->homeTeam->id;$away=(int)$match->guestTeam->id;$counts=array($home=>0,$away=>0);$shots=0;$shotsByTeam=array($home=>0,$away=>0);
        foreach($events as $e){if(isset($counts[(int)$e['team_id']]))$counts[(int)$e['team_id']]++;if(in_array($e['event_type'],array('shot','goal'),true)){$shots++;if(isset($shotsByTeam[(int)$e['team_id']]))$shotsByTeam[(int)$e['team_id']]++;}}
        $total=max(1,array_sum($counts));$share=$counts[$home]/$total;
        $phase=$shots>=4 && $shotsByTeam[$home]>0 && $shotsByTeam[$away]>0?'open':($share>=0.70?'home_control':($share<=0.30?'away_control':'balanced'));
        $affected=$phase==='away_control'?$away:$home;
        $specific=self::recogniseSpecific(array_values($events),array($home,$away));
        if($specific){$phase=$specific['phase_type'];$affected=$specific['affected_team'];}
        $controlledPasses=0;$progressivePasses=0;$dangerousShots=0;
        foreach ($events as $event) {
            if (in_array($event['event_type'],['shot','goal'],true)
                && (!empty($event['flags']['inside_box']) || ($event['flags']['chance_quality']??0)>=55)) $dangerousShots++;
            if ($event['event_type']!=='pass_completed') continue;
            $controlledPasses++;
            if (!empty($event['flags']['box_entry']) || str_starts_with($event['zone']??'','A')) $progressivePasses++;
        }
        if ($phase==='balanced' && $shots<=1 && $dangerousShots===0 && $controlledPasses>=12
            && $progressivePasses*5<=$controlledPasses) {
            $phase=$minute<=16?'probing':'quiet';
        }
        $dominant=$share>=0.64?$home:($share<=0.36?$away:null);
        if ($dominant!==null && $shotsByTeam[$dominant]>=3 && $shotsByTeam[$dominant===$home?$away:$home]<=1
            && in_array($phase,['balanced','home_control','away_control','sustained_pressure'],true)) {
            $phase='dominance';$affected=$dominant;
        }
        if ($phase==='sustained_pressure' && $minute>=77
            && ($affected===$home?$match->homeTeam->getGoals()<$match->guestTeam->getGoals():$match->guestTeam->getGoals()<$match->homeTeam->getGoals())) {
            $phase='late_pressure';
        }
        if(!$state['candidate'] || $state['candidate']['phase_type']!==$phase || $state['candidate']['affected_team']!==$affected) {
            $state['candidate']=array('phase_type'=>$phase,'affected_team'=>$affected,'zone'=>null,'side'=>null,
                'first_seen'=>$minute,'last_seen'=>$minute,'evidence_count'=>1,'confidence'=>0,'already_announced'=>false,'cooldown'=>15);
            $state['candidate']['last_evidence_id']=$lastEvidenceId;
            $state['candidate']['evidence_event_ids']=$evidenceIds;
            return null;
        }
        $candidate=&$state['candidate'];
        if($candidate['last_seen']===$minute || ($candidate['last_evidence_id']??0)===$lastEvidenceId)return null;
        $candidate['last_seen']=$minute;$candidate['evidence_count']++;
        $candidate['last_evidence_id']=$lastEvidenceId;
        $candidate['evidence_event_ids']=$evidenceIds;
        if($specific)$candidate['specific_evidence_event_ids']=$specific['event_ids'];
        $candidate['confidence']=min(1.0,count($events)/20);
        $persistence=in_array($phase,['probing','quiet','dominance','late_pressure'],true)?3:5;
        if($minute-$candidate['first_seen']<$persistence || $candidate['evidence_count']<$persistence || $state['count']>=6
            || $minute-$state['last_announcement']<15 || $minute-($state['announced'][$phase]??-30)<25)return null;
        $team=$affected===$home?$match->homeTeam:$match->guestTeam;
        $flowPhase=array('open'=>'wild','sustained_pressure'=>'pressure','quiet'=>'quiet','probing'=>'probing',
            'dominance'=>'dominance','late_pressure'=>'late_pressure')[$phase]??null;
        $flags=array('phase_evidence'=>$candidate,'flow_phase'=>$flowPhase,'quiet_reason'=>$phase==='quiet'?'slow_buildup':null,'phase_metrics'=>array('home_actions'=>$counts[$home],'away_actions'=>$counts[$away],
            'shots'=>$shots,'shots_by_team'=>$shotsByTeam,'window_start'=>$minute-8,'window_end'=>$minute),'is_key_event'=>false);
        $saved=$match->standardCurrentEvent;
        $editorialContext=MatchEditorialContext::build($match,'interim');
        $editorialContext['window']=$flags['phase_metrics'];$editorialContext['window_evidence']=$candidate;
        $flags['match_editorial']=MatchEditorialService::render($editorialContext);
        $output=TickerV2Output::decision($db,$match,'match_phase',$team,array(),$phase,$flags);
        $match->standardCurrentEvent=$saved;
        // A classified window remains assessed even when its prose is omitted.
        // Otherwise an empty editorial repeats the same observation every minute,
        // changing the stored event sequence (and legacy physical consumers).
        $state['count']++;$state['last_announcement']=$minute;$state['announced'][$phase]=$minute;
        $candidate['already_announced']=!empty($output['visible']);
        $candidate['assessed_without_publication']=empty($output['visible']);
        return $output;
    }
    public static function text(array $s) {
        $m=$s['flags']['phase_metrics']??array();if(!$m)return '';
        if ($s['event_subtype']==='probing') return 'Beide Mannschaften tasten sich in die Partie. Im Aufbau gab es mehrere Passfolgen und wenig Torgefahr.';
        if ($s['event_subtype']==='quiet') return 'Der Ball läuft durch die Reihen. In dieser Phase gab es wenige Aktionen im letzten Drittel und wenig Torgefahr.';
        if ($s['event_subtype']==='dominance') return $s['acting_team_name'].' bestimmt diese Phase und hat die letzten Abschlüsse für sich.';
        if ($s['event_subtype']==='late_pressure') return $s['acting_team_name'].' liegt zurück und drängt in der Schlussphase mit mehreren Abschlüssen auf ein Tor.';
        if($s['event_subtype']==='balanced')return 'In den vergangenen Minuten haben beide Mannschaften ähnlich viele registrierte Ballaktionen.';
        if($s['event_subtype']==='open')return 'Die Partie ist offener geworden: In den vergangenen Minuten gab es mehrere Abschlüsse auf beiden Seiten.';
        if(in_array($s['event_subtype'],array('home_control','away_control'),true))return $s['acting_team_name'].' hat in den vergangenen Minuten deutlich mehr registrierte Ballaktionen.';
        if($s['event_subtype']==='pressing_pressure')return $s['acting_team_name'].' hat in den vergangenen Minuten mehrfach durch Pressing einen Ballgewinn, Rückpass oder langen Ball erzwungen.';
        if($s['event_subtype']==='counter_phase')return $s['acting_team_name'].' hat in den vergangenen Minuten mehrfach nach einem Ballgewinn direkt umgeschaltet.';
        if($s['event_subtype']==='sustained_pressure')return $s['acting_team_name'].' hat in den vergangenen Minuten wiederholt im letzten Drittel angegriffen und mehrere Abschlüsse herausgespielt.';
        return '';
    }
    /** Only completed physical observations, never a tactical intention alone. */
    public static function recogniseSpecific(array $events,array $teamIds) {
        foreach($teamIds as $team) {
            $sets=array('pressing_pressure'=>array(),'counter_phase'=>array(),'sustained_pressure'=>array());$shots=0;
            foreach($events as $e) {
                if((int)$e['team_id']!==(int)$team)continue;
                $f=$e['flags'];$type=$e['event_type'];
                if(($type==='pressing' && in_array($e['outcome'],array('forced_backpass','forced_long_ball'),true))
                    || ($type==='duel_ball_won' && $e['outcome']==='won' && !empty($f['pressing'])))$sets['pressing_pressure'][]=$e;
                if($type==='duel_ball_won' && $e['outcome']==='won' && !empty($f['counterattack']) && !empty($f['possession_changed']))$sets['counter_phase'][]=$e;
                if(strpos($e['zone']??'','A')===0 && in_array($type,array('pass_completed','shot','goal'),true))$sets['sustained_pressure'][]=$e;
                if(in_array($type,array('shot','goal'),true))$shots++;
            }
            foreach($sets as $phase=>$evidence) {
                $minutes=array_column($evidence,'minute');$minimum=$phase==='sustained_pressure'?8:5;
                if(count($evidence)<$minimum || count(array_unique($minutes))<3 || max($minutes)-min($minutes)<5)continue;
                if($phase==='sustained_pressure' && $shots<4)continue;
                return array('phase_type'=>$phase,'affected_team'=>(int)$team,'event_ids'=>array_column($evidence,'event_id'));
            }
        }
        return null;
    }
}
