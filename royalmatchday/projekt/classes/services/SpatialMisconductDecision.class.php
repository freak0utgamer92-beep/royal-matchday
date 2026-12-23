<?php
/** IFAB 2026/27: combine physical severity and recorded tactical consequence. */
final class SpatialMisconductDecision {
    public static function contact(array $facts,$previousCautions=0) {
        $d=PhysicalContactResolution::adjudicate($facts);$opportunity=$facts['attack_opportunity']??array();
        $known=($opportunity['model']??'')===SpatialAttackOpportunity::MODEL && !empty($opportunity['verified']);
        $dogso=$known && !empty($opportunity['denies_obvious_opportunity']);
        $spa=$known && !empty($opportunity['stops_promising_attack']);
        $challenge=!empty($facts['challenge_for_ball']) && !in_array($facts['contact_mechanism']??'',array('holding','pulling','pushing','no_ball_challenge'),true);
        if(!$challenge && ($facts['contact_quality']??'')==='excessive_force'){$d['offence']='violent_conduct';$d['red_basis']='excessive_force_without_ball_challenge';}
        $inside=$facts['location']['inside_penalty_area'];$reasons=array($d['offence']);
        if($d['card']!=='fair' && $dogso) {
            $reasons[]='denying_obvious_goal_scoring_opportunity';
            if($d['card']!=='red') {
                if($inside && $challenge) {
                    // Recklessness and tactical DOGSO are simultaneous grounds:
                    // one caution, with physical recklessness taking priority.
                    if($d['card']!=='yellow'){$d['card']='yellow';$d['offence']='dogso_challenge_penalty';}
                } else {$d['card']='red';$d['offence']='denying_obvious_goal_scoring_opportunity';$d['red_basis']='dogso';}
            }
        } elseif($d['card']!=='fair' && $spa) {
            $reasons[]='stopping_promising_attack';
            if($d['card']==='foul' && !($inside && $challenge)){$d['card']='yellow';$d['offence']='stopping_promising_attack';}
        }
        if($d['card']==='yellow' && $previousCautions>=1)$d['card']='second_yellow';
        $d['simultaneous_grounds']=array_values(array_unique($reasons));$d['previous_cautions']=(int)$previousCautions;
        $d['ruleset']=SpatialRuleDecision::RULESET;$d['one_sanction_for_simultaneous_action']=true;
        return $d;
    }
    public static function handball(array $f,$previousCautions=0) {
        foreach(array('deliberate','unnaturally_bigger','goalkeeper','inside_own_penalty_area','denies_obvious_opportunity','stops_promising_attack','handler_scores_directly') as $key)
            if(!is_bool($f[$key]??null))throw new LogicException('Missing handball fact: '.$key);
        if(!in_array($f['body_part']??'',array('hand','arm','shoulder','other'),true))throw new LogicException('Unknown handball contact body part');
        $arm=in_array($f['body_part'],array('hand','arm'),true);$legalKeeper=$f['goalkeeper'] && $f['inside_own_penalty_area'];
        $offence=$arm && !$legalKeeper && ($f['deliberate'] || $f['unnaturally_bigger'] || $f['handler_scores_directly']);
        $d=array('card'=>$offence?'foul':'fair','offence'=>$offence?'handball':'none','restart'=>$offence?($f['inside_own_penalty_area']?'penalty':'free_kick'):'play_on',
            'disallow_goal'=>$offence && $f['handler_scores_directly'],'ruleset'=>SpatialRuleDecision::RULESET,'facts'=>$f);
        if(!$offence)return $d;
        if($f['denies_obvious_opportunity']) {
            $red=$f['deliberate'] || !$f['inside_own_penalty_area'];$d['card']=$red?'red':'yellow';
            $d['offence']=$red?'dogso_handball':'dogso_non_deliberate_handball_penalty';
        } elseif($f['stops_promising_attack'] && ($f['deliberate'] || !$f['inside_own_penalty_area'])) {
            $d['card']='yellow';$d['offence']='spa_handball';
        } elseif($f['deliberate'] && $f['handler_scores_directly']){$d['card']='yellow';$d['offence']='attempt_score_by_hand';}
        if($d['card']==='yellow' && $previousCautions>=1)$d['card']='second_yellow';return $d;
    }
    /** Separate Law 12 handling restrictions from ordinary outfield handball.
     * Callers must supply actual touch history, not infer it from a pass label.
     * Restart double-touch and deliberate circumvention are separate offences.
     */
    public static function goalkeeperHandling(array $f) {
        foreach(array('goalkeeper','inside_own_penalty_area','hand_arm_contact',
            'released_from_hand_control','another_player_touched_since_release',
            'deliberate_teammate_kick','direct_teammate_throw_in',
            'clearly_kicked_or_attempted_release','restart_second_touch') as $key)
            if(!is_bool($f[$key]??null))throw new LogicException('Missing goalkeeper handling fact: '.$key);
        if(!$f['goalkeeper'] || !$f['inside_own_penalty_area'])throw new LogicException('Goalkeeper handling restriction requires a keeper inside their own area');
        if($f['restart_second_touch'])throw new LogicException('Restart second touch requires its own tactical and disciplinary adjudication');
        $reason=null;
        if($f['hand_arm_contact']) {
            if($f['released_from_hand_control'] && !$f['another_player_touched_since_release'])$reason='goalkeeper_handling_again_after_release';
            elseif(!$f['clearly_kicked_or_attempted_release']) {
                if($f['deliberate_teammate_kick'])$reason='goalkeeper_handles_deliberate_teammate_kick';
                elseif($f['direct_teammate_throw_in'])$reason='goalkeeper_handles_direct_teammate_throw_in';
            }
        }
        return array('card'=>$reason?'foul':'fair','offence'=>$reason??'none','restart'=>$reason?'indirect_free_kick':'play_on',
            'disciplinary_card'=>null,'ruleset'=>SpatialRuleDecision::RULESET,'facts'=>$f);
    }
}
