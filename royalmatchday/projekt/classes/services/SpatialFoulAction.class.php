<?php
/** Select a concrete illegal contact action from the reachable participants.
 * This creates action facts before disciplinary classification, not prose afterwards.
 */
final class SpatialFoulAction {
    public static function resolve(array $offender,array $victim,$technicalSkill,$freshness,$draw) {
        if(max(abs($offender[0]-$victim[0]),abs($offender[1]-$victim[1]))>1)throw new LogicException('Unreachable foul action');
        $actions=array('late_tackle'=>28,'tripping'=>22,'holding'=>20,'pulling'=>15,'pushing'=>15);
        if($offender===$victim)$actions['holding']+=10;
        if($freshness<65 || $technicalSkill<60)$actions['late_tackle']+=10;
        $pick=($draw-1)*array_sum($actions)/10000;$selected='late_tackle';
        foreach($actions as $a=>$weight){$pick-=$weight;if($pick<0){$selected=$a;break;}}
        $ball=in_array($selected,array('late_tackle','tripping'),true);
        return array('contact_mechanism'=>$selected,'challenge_for_ball'=>$ball,
            'contact_body_part'=>$ball?'leg':($selected==='pushing'?'upper_body':'body'),
            'physical_action'=>array('model'=>'discrete_illegal_contact_r31','offender_cell'=>$offender,'victim_cell'=>$victim,
                'mechanism'=>$selected,'technical_skill'=>$technicalSkill,'freshness'=>$freshness,'draw'=>$draw,'eligible_weights'=>$actions));
    }
}
