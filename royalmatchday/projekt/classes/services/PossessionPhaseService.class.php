<?php
/** Observes control, independently of the legacy attack_id. Never draws randomness. */
final class PossessionPhaseService {
    public static function snapshot(SimulationMatch $m) {
        $p=$m->getPlayerWithBall();
        return array('carrier_id'=>$p instanceof SimulationPlayer?(int)$p->id:null,
            'team_id'=>$p instanceof SimulationPlayer?(int)$p->team->id:null,'zone'=>(string)$m->zone,
            'minute'=>(int)$m->minute,'after_event_id'=>(int)$m->standardEventSequence);
    }
    public static function assignment(SimulationMatch $m,$old,$new,$reason) {
        if(in_array($reason,array('state_restore','discipline_context_only','discipline_context_restore'),true))return;
        $s=&$m->possessionPhaseState;$team=$new instanceof SimulationPlayer?(int)$new->team->id:0;
        $restart=in_array($reason,array('opening_kickoff','second_half_kickoff','kickoff_after_goal','offside_restart'),true);
        if($team && (empty($s['active_id']) || (int)($s['team_id']??0)!==$team || $restart)) {
            $s['last_closed_phase']=array('id'=>(int)($s['active_id']??0),'team_id'=>$s['team_id']??null,
                'last_ball_event_id'=>(int)($s['last_ball_event_id']??0),'end_reason'=>$reason);
            $s['sequence']=(int)($s['sequence']??0)+1;$s['active_id']=$s['sequence'];$s['team_id']=$team;
            $s['start_reason']=$reason;$s['start_after_event_id']=(int)$m->standardEventSequence;
            $s['last_ball_event_id']=0;
        }
    }
    public static function stamp(SimulationMatch $m,array &$e,$observation) {
        $s=&$m->possessionPhaseState;
        if(empty($s['active_id']) && !$observation)self::assignment($m,null,$m->getPlayerWithBall(),'initial_observed_control');
        $e['possession_phase_id']=(int)($s['active_id']??0);
        $e['possession_phase_team_id']=$s['team_id']??null;
        $e['previous_possession_event_id']=(int)($s['last_ball_event_id']??0);
        // A failed pass closes the PASSER's phase even though the setter has
        // already transferred control to the interceptor before recording it.
        $closed=$s['last_closed_phase']??array();
        if($e['event_type']==='pass_intercepted' && (int)($closed['team_id']??0)===(int)$e['team_id']) {
            $e['possession_phase_id']=(int)$closed['id'];$e['possession_phase_team_id']=$closed['team_id'];
            $e['previous_possession_event_id']=(int)$closed['last_ball_event_id'];
            $e['possession_end_reason']='interception';
        }
        $e['control_checkpoint']=$s;
        if(!$observation) {
            $e['control_interval']=array('before'=>$s['last_recorded_state']??null,
                'after'=>self::snapshot($m),'transitions'=>$m->v21PendingBallTransitions,
                'semantics'=>'actual_states_at_consecutive_physical_record_boundaries_not_inferred_movements');
            $s['last_recorded_state']=self::snapshot($m);$e['control_checkpoint']=$s;
            if((int)$e['team_id']===(int)($s['team_id']??0) && !in_array($e['event_type'],array('yellow_card','red_card','second_yellow_card','injury','foul'),true)) {
                $s['last_ball_event_id']=(int)$e['event_id'];$e['control_checkpoint']=$s;
            }
        }
    }
    public static function restore(SimulationMatch $m,array $events) {
        foreach($events as $e)if(isset($e['control_checkpoint']))$m->possessionPhaseState=$e['control_checkpoint'];
    }
}
