<?php
/** Decision provenance. Captures existing physical facts; never generates an offence or movement. */
final class MatchIncidentService {
    public static function begin(SimulationMatch $m,SimulationPlayer $victim,SimulationPlayer $offender,$outcome,$flavor='',?array $physical=null) {
        $m->decisionIncident=array('incident_id'=>(int)$m->id.':'.((int)$m->standardEventSequence+1).':'.$victim->id.':'.$offender->id,
            'source_event_id'=>(int)$m->standardEventSequence,'minute'=>(int)$m->minute,'zone'=>(string)$m->zone,
            'zone_reference_team_id'=>(int)$victim->team->id,
            'offender_id'=>(int)$offender->id,'victim_id'=>(int)$victim->id,
            'offender_team_id'=>(int)$offender->team->id,'victim_team_id'=>(int)$victim->team->id,
            'action'=>'tackle','offence'=>'tackle_foul','card_offence'=>$flavor!==''?(string)$flavor:'tackle_foul',
            'initial_card_decision'=>(string)$outcome,'review_type'=>'penalty',
            'physical_detail_available'=>false,'original_decision'=>null,'final_decision'=>null,'restart'=>null);
        $m->decisionIncident['provenance_quality']=array(
            'offender'=>'actual_selected_tackler','zone'=>'actual_coarse_ball_zone',
            'contact_mechanism'=>'not_simulated','card_qualification'=>'legacy_probability_outcome_not_physical_severity',
            'penalty_area_geometry'=>'not_simulated');
        $m->decisionIncident['unresolved_facts']=array('contact_mechanism','force_or_severity','precise_penalty_area_location');
        $m->decisionIncident['ruleset']=VarRulePolicy::RULESET;
        // The record cursor can be a defensive observation by somebody else.
        // Keep it distinct from the last proven ball action of the actual victim.
        $carrier=$m->getPlayerWithBall();
        $m->decisionIncident['source_event_relation']='preceding_record_not_necessarily_cause';
        $m->decisionIncident['possession_context_event_id']=$carrier instanceof SimulationPlayer
            && (int)$carrier->id===(int)$victim->id
            ?(int)($m->possessionPhaseState['last_ball_event_id']??0):0;
        $id=$m->decisionIncident['incident_id'];
        $m->decisionIncident['actions']=array(array('action_id'=>$id.':foul','type'=>'tackle_foul',
            'actor_id'=>(int)$offender->id,'affected_id'=>(int)$victim->id,'zone'=>(string)$m->zone,
            'zone_reference_team_id'=>(int)$victim->team->id,
            'outcome'=>'play_stopped','detail'=>'specific_contact_mechanism_not_resolved'));
        if($flavor!=='') {
            // Resolved discipline behaviour after the foul, not a new tackle mechanism.
            $m->decisionIncident['actions'][]=array('action_id'=>$id.':misconduct','type'=>'misconduct',
                'behaviour'=>(string)$flavor,'actor_id'=>(int)$offender->id,
                'ball_in_play_before'=>false,'ball_in_play_after'=>false,'changes_restart'=>false,
                'resolution_source'=>'engine_discipline_selection_before_card');
            $m->decisionIncident['card_action_id']=$id.':misconduct';
        } else $m->decisionIncident['card_action_id']=$id.':foul';
        if($physical!==null) {
            if((int)$physical['offender_id']!==(int)$offender->id || (int)$physical['victim_id']!==(int)$victim->id)
                throw new LogicException('Physical incident participant mismatch');
            $decision=PhysicalContactResolution::adjudicate($physical);
            if($decision['card']!==$outcome)throw new LogicException('Card contradicts physical contact');
            $i=&$m->decisionIncident;$i['physical_contact']=$physical;$i['adjudication_facts_available']=true;
            $i['offence']=$decision['offence'];$i['card_offence']=$decision['offence'];
            $i['contact_mechanism']=$physical['contact_mechanism'];
            $i['penalty_area_fact']=$physical['location']['inside_penalty_area'];
            $i['original_decision']=$decision['restart'];$i['final_decision']=$decision['restart'];$i['restart']=$decision['restart'];
            $i['actions'][0]['contact_quality']=$physical['contact_quality'];
            $i['actions'][0]['detail']='explicit_discrete_contact_resolution_not_biomechanics';
            $i['unresolved_facts']=array('contact_body_part','exact_coordinates','biomechanical_force');
            $i['provenance_quality']['card_qualification']='derived_from_preceding_discrete_contact';
            $i['provenance_quality']['penalty_area_geometry']='sampled_subregion_no_coordinates';
        }
    }
    public static function context(SimulationMatch $m,$type,array $roles) {
        $i=$m->decisionIncident;
        if(!$i || (int)$i['minute']!==(int)$m->minute || !in_array($type,array('foul','yellow_card','second_yellow_card','red_card','var_review','penalty','free_kick','injury'),true))return null;
        $ids=array();foreach($roles as $p)if(!empty($p['id']))$ids[]=(int)$p['id'];
        if(in_array($type,array('yellow_card','second_yellow_card','red_card'),true)
            && (int)($roles['offender']['id']??$roles['actor']['id']??0)!==(int)$i['offender_id'])return null;
        if(!array_intersect($ids,array($i['offender_id'],$i['victim_id'])) && !in_array($type,array('penalty','free_kick'),true))return null;
        return $i;
    }
    public static function distanceMisconduct(SimulationMatch $m,SimulationPlayer $offender,SimulationPlayer $taker) {
        $parent=$m->decisionIncident;
        $id=$m->id.':distance:'.($m->standardEventSequence+1).':'.$offender->id;
        $m->decisionIncident=array('incident_id'=>$id,'parent_incident_id'=>$parent['incident_id']??null,
            'source_event_id'=>(int)$m->standardEventSequence,'minute'=>(int)$m->minute,'zone'=>$m->zone,
            'zone_reference_team_id'=>(int)$taker->team->id,'offender_id'=>(int)$offender->id,
            'victim_id'=>0,'offender_team_id'=>(int)$offender->team->id,'victim_team_id'=>null,
            'action'=>'restart_distance_misconduct','offence'=>'failure_to_respect_distance','card_offence'=>'abstand',
            'contact_foul'=>false,'restart'=>'free_kick','original_decision'=>'free_kick','final_decision'=>'free_kick',
            'restart_taker_id'=>(int)$taker->id,'restart_taker_name'=>$taker->name,'changes_restart'=>false,
            'actions'=>array(array('action_id'=>$id.':misconduct','actor_id'=>(int)$offender->id,
                'type'=>'failure_to_respect_distance','ball_in_play'=>false)), 'card_action_id'=>$id.':misconduct');
    }
    public static function card(SimulationMatch $m,$type,array $roles,$eventId) {
        $id=(int)($roles['actor']['id']??0);$prior=$m->cardEventHistory[$id]??array();
        $proof=array('prior_cautions'=>$prior,'sent_off'=>in_array($type,array('red_card','second_yellow_card'),true));
        if(in_array($type,array('yellow_card','second_yellow_card'),true)) {
            $prior[]=array('event_id'=>(int)$eventId,'minute'=>(int)$m->minute,'clock'=>MatchClockService::snapshot($m),
                'incident_id'=>$m->decisionIncident['incident_id']??null);
            $m->cardEventHistory[$id]=array_slice($prior,-2);
        }
        return $proof;
    }
    public static function restore(SimulationMatch $m,array $events) {
        foreach($events as $e)if(isset($e['decision_checkpoint'])) {
            $m->cardEventHistory=$e['decision_checkpoint']['cards']??array();
            $m->decisionIncident=$e['decision_checkpoint']['incident']??array();
        }
    }
}
