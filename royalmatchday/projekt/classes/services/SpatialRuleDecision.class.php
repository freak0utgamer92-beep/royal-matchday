<?php
/** IFAB 2026/27 adjudication from stored model facts. No random draws in decisions. */
final class SpatialRuleDecision {
    const RULESET='IFAB_2026_27';
    public static function contact(array $f,$previousCautions=0) {
        return SpatialMisconductDecision::contact($f,$previousCautions);
    }
    public static function offside(array $f) {
        foreach(array('receiver_progress','ball_progress','second_last_opponent_progress') as $key)
            if(!isset($f[$key]))throw new LogicException('Incomplete offside geometry');
        $exempt=in_array($f['restart']??'',array('corner','throw_in','goal_kick'),true);
        $position=!$exempt && $f['receiver_progress']>6 && $f['receiver_progress']>$f['ball_progress']
            && $f['receiver_progress']>$f['second_last_opponent_progress'];
        $offence=$position && !empty($f['active_involvement']);
        return array('position'=>$position,'offence'=>$offence,'restart'=>$offence?'indirect_free_kick':'play_on',
            'ruleset'=>self::RULESET,'facts'=>$f);
    }
    public static function review(array $incident,array $observed) {
        $type=$incident['review_type'];$eligible=VarRulePolicy::eligibility($type,$incident);
        if(!$eligible['eligible'])return array('performed'=>false,'reason'=>'ineligible_subject','eligibility'=>$eligible);
        $final=$incident['physical_decision'];
        $geometryRed=$type==='direct_red' && ($final['offence']??'')!=='serious_foul_play'
            && in_array('denying_obvious_goal_scoring_opportunity',$final['simultaneous_grounds']??array(),true);
        return array('performed'=>true,'review_type'=>$type,'original_decision'=>$observed,'final_decision'=>$final,
            'method'=>in_array($type,array('goal','penalty'),true) || $geometryRed?'simulated_var_check':'simulated_on_field_review',
            'evidence'=>$incident['facts'],'ruleset'=>self::RULESET,'eligibility'=>$eligible);
    }
    public static function goalLine(array $facts) {
        if(!isset($facts['whole_ball_crossed'],$facts['between_posts'],$facts['under_crossbar']))throw new LogicException('Incomplete goal-line facts');
        return array('goal'=>$facts['whole_ball_crossed'] && $facts['between_posts'] && $facts['under_crossbar'],
            'facts'=>$facts,'ruleset'=>self::RULESET);
    }
}
