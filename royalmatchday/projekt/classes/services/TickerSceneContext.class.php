<?php
/** Read-only normalization of engine facts. Unknown facts remain null. */
final class TickerSceneContext {
    public static function fromMatch(SimulationMatch $match, array $event) {
        $teamId=(int)($event['team_id']??0);
        if (!in_array($teamId,array((int)$match->homeTeam->id,(int)$match->guestTeam->id),true)) return null;
        $team=$teamId===(int)$match->homeTeam->id?$match->homeTeam:$match->guestTeam;
        $opponent=$team===$match->homeTeam?$match->guestTeam:$match->homeTeam;
        $ball=$match->getPlayerWithBall(); $previous=$match->getPreviousPlayerWithBall();
        $flags=(array)($event['flags']??array()); $roles=(array)($event['roles']??array());
        // Both physical engine paths identify own goals, but one records the
        // established finish_type instead of the optional goal_flavor alias.
        // Keep semantic actions on their own event, never inherit them from the attack.
        if (($event['event_type']??'')==='treatment' && !empty($flags['medical_facts']['initial_assessment_on_field'])) {
            if (!empty($flags['medical_facts']['play_stopped_for_injury'])) $flags['treatment_state']??='pause';
            if (!empty($flags['medical_facts']['goalkeeper_injured']) && !empty($roles['actor']['id'])) {
                $flags['medical_actor']='goalkeeper';
                $roles['goalkeeper']??=$roles['actor'];
            }
        }
        if (($event['event_type']??'')==='var_review') {
            $verdict=$event['outcome']??'';
            if ($verdict==='checking') $flags['var_stage']??='review';
            if (in_array($verdict,['penalty','no_penalty','penalty_withdrawn','red_confirmed','red_withdrawn'],true)) {
                $flags['var_decision']??=$verdict;
                $incident=$flags['decision_incident']??[];
                $flags['card_outcome']??=$incident['final_adjudication']['card']??$incident['final_card_decision']??null;
            }
        }
        if (!empty($flags['pass_path']['inaccurate'])) $flags['pass_failure_reason']??='inaccurate';
        if (!empty($event['blueprint_scene']['events'])) {
            $flags['blueprint_events']=$event['blueprint_scene']['events'];
        }
        if (($event['event_type']??'')==='ball_carry' && isset($flags['start_cell'][0],$flags['end_cell'][0])
            && ($flags['physical_model']??'')==='discrete_pitch_v1') {
            $flags['progress_cells']=($flags['end_cell'][0]-$flags['start_cell'][0])
                * DiscretePitchState::direction($match,$event['team_id']);
        }
        if(($flags['finish_type']??'')==='own_goal')$flags['goal_flavor']='own_goal';
		$side=$flags['attack_side']??null;
        $side=array('L'=>'left','R'=>'right','M'=>'center')[$side]??$side;
        $chain=array();
        foreach ((array)$match->standardEventHistory as $prior) {
            if ((int)($prior['attack_id']??0)>0 && (int)$prior['attack_id']===(int)($event['attack_id']??0)
                && (int)$prior['event_id']<=(int)($event['event_id']??0)) $chain[]=$prior;
        }
        $chain=array_slice($chain,-64);
        $previousEvents=array_values(array_filter((array)$match->standardEventHistory,function($prior)use($event){
            return (int)$prior['event_id']<(int)$event['event_id'] && (int)$prior['minute']>=(int)$event['minute']-12;
        }));
        $snapshot=$event['match_snapshot']??array();
        // Old ledger rows without a snapshot cannot prove historical tactics/weather.
        $tactics=empty($flags['decision_only_projection'])?($snapshot['tactics']??array()):array();
        $score=$snapshot['score']??array('home'=>(int)$match->homeTeam->getGoals(),'away'=>(int)$match->guestTeam->getGoals());
        $actingScore=$team===$match->homeTeam?$score['home']:$score['away'];
        $opponentScore=$team===$match->homeTeam?$score['away']:$score['home'];
        $scoreBefore=$snapshot['score_before']??null;$scoreBeforeEvidence=null;
        if(($event['event_type']??'')==='goal' && ($event['outcome']??'')==='goal'
            && empty($flags['penalty_shootout']) && isset($snapshot['score']['home'],$snapshot['score']['away'])) {
            $own=$team===$match->homeTeam?'home':'away';
            $other=$own==='home'?'away':'home';
            $consistent=is_array($scoreBefore) && isset($scoreBefore[$own],$scoreBefore[$other])
                && (int)$scoreBefore[$own]+1===(int)$score[$own] && (int)$scoreBefore[$other]===(int)$score[$other];
            if(!$consistent && (int)$score[$own]>0) {
                $scoreBefore=$score;$scoreBefore[$own]--;
                $scoreBeforeEvidence=array('method'=>'confirmed_goal_delta_from_saved_score','event_id'=>(int)$event['event_id']);
            }
        }
        return array('schema_version'=>2,'event_id'=>(int)($event['event_id']??0),
            'minute'=>(int)($event['minute']??$match->minute),'stoppage_time'=>self::stoppageTime($match,(int)($event['minute']??$match->minute)),
            'event_type'=>(string)($event['event_type']??''),'event_subtype'=>(string)($event['outcome']??''),
            'acting_team_id'=>$teamId,'opponent_team_id'=>(int)$opponent->id,
            'acting_side'=>$team===$match->homeTeam?'home':'away',
            'acting_team_name'=>(string)$team->name,'opponent_team_name'=>(string)$opponent->name,
            'possession_team_id'=>array_key_exists('possession_team_id',$snapshot)?$snapshot['possession_team_id']:($ball instanceof SimulationPlayer?(int)$ball->team->id:null),
            'previous_possession_team_id'=>array_key_exists('previous_possession_team_id',$snapshot)?$snapshot['previous_possession_team_id']:($previous instanceof SimulationPlayer?(int)$previous->team->id:null),
            'roles'=>$roles,'zone'=>$event['zone']??null,'side'=>$side,
            'distance'=>!empty($flags['shot_distance_m'])?$flags['shot_distance_m']:null,'chance_quality'=>$flags['chance_quality']??null,
            'shot_type'=>$flags['finish_type']??null,'pass_type'=>$flags['assist_type']??null,
            'score'=>$score,
            'score_before'=>$scoreBefore,'score_before_evidence'=>$scoreBeforeEvidence,
            'active_player_counts'=>$snapshot['active_player_counts']??null,
            'previous_relevant_events'=>array_slice($previousEvents,-40),
            'score_state'=>$actingScore===$opponentScore?'draw':($actingScore>$opponentScore?'leading':'trailing'),
            'phase'=>$event['phase']??null,'tactics'=>$tactics,'weather'=>empty($flags['decision_only_projection'])?($snapshot['weather']??null):null,
            'period'=>$snapshot['period']??null,
            'event_chain_id'=>(int)($event['attack_id']??0),'event_chain'=>$chain,
            'previous_event_id'=>(int)($event['previous_event_id']??0),'flags'=>$flags,
            'possession_phase_id'=>(int)($event['possession_phase_id']??0),
            'previous_possession_event_id'=>(int)($event['previous_possession_event_id']??0),
            'v21_cause_event_id'=>(int)($event['v21_cause_event_id']??0),'spatial_scene'=>$event['spatial_scene']??null,
            'importance'=>(int)($event['importance']??0),'engine_scene'=>(array)($event['scene_context']??array()));
    }
    public static function snapshot(SimulationMatch $match) {
        $tactics=array();
        foreach(array('home'=>$match->homeTeam,'away'=>$match->guestTeam) as $side=>$team)
            foreach(array('formationPreset','tacticDef','tacticMid','tacticAtt','pressDef','pressMid','pressAtt','tempo','buildupRisk','attackingWidth','attackFocus','defensiveWidth') as $field)
                $tactics[$side][$field]=$team->$field??null;
        $minute=(int)$match->minute;$regularEnd=max(90,(int)$match->regularTimeEndMinute);
        $period='regular';
        if($match->extraTimeStarted && $minute>$regularEnd)
            $period=$minute-$regularEnd<=15+(int)$match->extraFirstHalfStoppageMinutes?'extra_time_first':'extra_time_second';
        $counts=array();foreach(array($match->homeTeam,$match->guestTeam) as $team) {
            $ids=array();foreach((array)$team->positionsAndPlayers as $line)foreach((array)$line as $p)
                if($p instanceof SimulationPlayer)$ids[(int)$p->id]=true;
            $counts[(int)$team->id]=count($ids);
        }
        return array('tactics'=>$tactics,'weather'=>$match->weatherType??null,'period'=>$period,'active_player_counts'=>$counts);
    }
    private static function stoppageTime(SimulationMatch $match,$minute) {
        $firstEnd=45+(int)$match->firstHalfStoppageMinutes;
        if($minute>45 && $minute<=$firstEnd)return $minute-45;
        $regularBase=90+(int)$match->firstHalfStoppageMinutes;
        if($minute>$regularBase && (!$match->extraTimeStarted || $minute<=(int)$match->regularTimeEndMinute))return $minute-$regularBase;
        return 0; // Extra-time clock requires its actual period boundary, not minute-90.
    }
}
