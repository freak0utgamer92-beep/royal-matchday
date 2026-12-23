<?php
/** IFAB 2026/27 treatment eligibility, persisted with the player and match. */
final class SpatialMedicalState {
    public static function decision(array $facts) {
        $exceptions=array('goalkeeper_injured','goalkeeper_collision_both_need_attention','same_team_collision_both_need_attention',
            'documented_medical_emergency','injured_by_cautioned_or_sent_off_opponent','injured_designated_penalty_kicker');
        foreach($exceptions as $key)if(!empty($facts[$key]))return array('must_leave'=>false,'minimum_seconds'=>0,'exception'=>$key,'treatment_location'=>'on_field_permitted');
        $required=!empty($facts['play_stopped_for_injury']) || !empty($facts['medical_staff_signalled']) || !empty($facts['on_field_attention_requested']);
        return array('must_leave'=>$required || !empty($facts['voluntarily_leaves']),
            'minimum_seconds'=>$required?60:0,'exception'=>$required?null:'voluntary_departure_without_restart_delay',
            'treatment_location'=>'off_field_after_initial_assessment');
    }
    public static function leave(SimulationMatch $m,SimulationPlayer $p,$injuryId,array $decision) {
        if(!$decision['must_leave'])return;
        $cell=$m->spatialState['players'][$p->id];$edge=array($cell[0],$cell[1]<=2?0:DiscretePitchState::WIDTH);
        // Off-field availability is explicit; the edge is an entry point, not
        // a claim that the player is still participating at that pitch cell.
        DiscretePitchState::move($m,$p,$edge,'medical_departure_to_touchline',12);
        $p->medicalAbsence=array('injury_event_id'=>(int)$injuryId,'departure_cell'=>$edge,'minimum_seconds'=>$decision['minimum_seconds'],
            'restart_action_ordinal'=>null,'eligible_action_ordinal'=>null,'referee_permission'=>false,'ruleset'=>'IFAB_2026_27');
    }
    public static function restartClock(SimulationMatch $m,SimulationPlayer $p) {
        if(!$p->medicalAbsence)return;
        $ordinal=(int)$m->spatialState['action_ordinal'];
        $p->medicalAbsence['restart_action_ordinal']=$ordinal;
        $p->medicalAbsence['eligible_action_ordinal']=$ordinal+($p->medicalAbsence['minimum_seconds']?SpatialModelProfile::ACTIONS_PER_MINUTE:0);
        $p->medicalAbsence['clock_model']='one_running_minute_in_fixed_discrete_action_intervals';
    }
    public static function releaseDue(SimulationMatch $m,$periodBoundary=false) {
        $returned=array();
        foreach(DiscretePitchState::players($m,true) as $p)if($p->medicalAbsence) {
            $absence=$p->medicalAbsence;
            if(!$periodBoundary && ($absence['eligible_action_ordinal']===null || $m->spatialState['action_ordinal']<$absence['eligible_action_ordinal']))continue;
            $absence['referee_permission']=true;$absence['return_reason']=$periodBoundary?'period_boundary_exception':'one_minute_elapsed_after_restart';
            $absence['return_action_ordinal']=(int)$m->spatialState['action_ordinal'];
            $absence['return_cell']=$m->spatialState['players'][$p->id];$absence['entry_boundary']='touchline';
            $p->medicalAbsence=null;$returned[]=array('player'=>$p,'facts'=>$absence);
        }
        return $returned;
    }
}
