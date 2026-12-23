<?php
/** User-selected ruleset. Eligibility is not proof that an incident occurred. */
final class VarRulePolicy {
    const RULESET = 'IFAB_2026_27';
    public static function eligibility($subject, array $facts=array(), array $options=array()) {
        $permitted=in_array($subject,array('goal','penalty','direct_red','mistaken_identity'),true);
        if($subject==='clearly_incorrect_second_caution')
            $permitted=!empty($facts['second_caution_shown']) && !empty($facts['clear_error']);
        if($subject==='incorrect_corner')
            $permitted=!empty($options['review_incorrect_corner']) && !empty($facts['immediate_correction_without_restart_delay']);
        return array('ruleset'=>self::RULESET,'subject'=>$subject,'eligible'=>$permitted,
            'physical_facts_verified'=>false,'scope'=>'protocol_eligibility_not_physical_proof');
    }
}
