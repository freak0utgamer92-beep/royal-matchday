<?php
/** Original referee perception and final review decision, with no state mutation. */
final class SpatialIncidentAdjudicator {
    public static function contact(array $facts,$priorCautions,$observedInside,$varEnabled) {
        if(!is_bool($observedInside))throw new LogicException('Referee area perception is not a recorded boolean');
        $truth=SpatialMisconductDecision::contact($facts,$priorCautions);
        $observed=$facts;$observed['location']['inside_penalty_area']=$observedInside;
        $original=SpatialMisconductDecision::contact($observed,$priorCautions);$subjects=array();
        $subjects=SpatialVarVisibility::contact($original,$truth);
        $reviewed=$varEnabled && count($subjects)>0;$final=$reviewed?$truth:$original;
        return array('original'=>$original,'physical_truth'=>$truth,'final'=>$final,'review_subjects'=>$reviewed?$subjects:array(),
            'card_changed'=>$original['card']!==$final['card'],'restart_changed'=>$original['restart']!==$final['restart'],
            'original_card_provisional'=>$original['card']!==$final['card'] && in_array($original['card'],array('yellow','second_yellow','red'),true),
            'requires_final_card_after_review'=>$original['card']!==$final['card'] && in_array($final['card'],array('yellow','second_yellow','red'),true),
            'ruleset'=>SpatialRuleDecision::RULESET);
    }
}
