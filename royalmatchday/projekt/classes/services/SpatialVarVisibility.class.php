<?php
/** Routine checks are recorded silently; public reviews require specific evidence. */
final class SpatialVarVisibility {
    public static function goal(array $offside,int $actionOrdinal=0) {
        $f=$offside['facts']??array();
        $exempt=in_array($f['restart']??'',array('corner','throw_in','goal_kick'),true);
        $margin=isset($f['receiver_progress'],$f['ball_progress'],$f['second_last_opponent_progress'])
            ?max($f['ball_progress'],$f['second_last_opponent_progress'])-$f['receiver_progress']:null;
        $tightMargin = $margin===0 && (int)($f['receiver_progress']??0)>6
            && !empty($f['active_involvement']) && $actionOrdinal>0 && $actionOrdinal%11===0;
        $publicReview = !$exempt && (!empty($offside['offence']) || $tightMargin);
        return array('checked'=>true,'public_review'=>$publicReview,
            'reason'=>!empty($offside['offence'])?'offside_decision_conflict':($tightMargin?'tight_offside_margin_check':'routine_check_no_conflicting_evidence'),
            'discrete_margin_cells'=>$margin,'offside_facts'=>$offside);
    }
    public static function contact(array $original,array $truth) {
        $subjects=array();
        if($original['restart']!==$truth['restart'] && ($original['restart']==='penalty'||$truth['restart']==='penalty'))$subjects[]='penalty';
        if($original['card']!==$truth['card'] && ($original['card']==='red'||$truth['card']==='red'))$subjects[]='direct_red';
        return $subjects;
    }
}
