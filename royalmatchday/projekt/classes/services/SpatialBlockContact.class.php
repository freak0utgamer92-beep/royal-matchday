<?php
/** Discrete contact/pose resolution, before referee adjudication. No card selection. */
final class SpatialBlockContact {
    /** Coarse departing ball, resolved from the existing contact draws.
     * Units are cells/action intervals, not measured velocity or biomechanics.
     * A block only earns a corner if this finite route actually crosses the end line.
     */
    public static function departure(array $contact,array $goal,$pose,$movement,$body='foot') {
        $forward=$goal[0]>=$contact[0]?1:-1;
        $maximum=array('foot'=>6,'head'=>5,'torso'=>3,'arm'=>4)[$body]??3;
        $range=1+min($maximum-1,(int)floor(($pose-1)*$maximum/10000));
        $sector=min(3,(int)floor(($movement-1)/2500));
        // The forward sector is a lateral deflection away from the goal mouth.
        // Straight goal-bound ricochets/own goals require their own goal-plane
        // resolution and must not be silently converted into corners here.
        $target=array(array($contact[0]-$forward*6,$contact[1]),array($contact[0],-1),array($contact[0],5),
            array($forward>0?13:-1,$contact[1]<=2?1:3))[$sector];
        // A cell is about twice as wide as it is long. A forced 1:1 diagonal
        // sent forward blocks over the touchline before reaching the end line.
        // Trace toward the actual boundary target instead.
        $planned=DiscretePitchState::route($contact,$target);
        $route=array($contact);$cell=$contact;$outcome='loose_ball';
        for($step=1;$step<=min($range,count($planned)-1);$step++) {
            $cell=$planned[$step];$route[]=$cell;
            if($cell[0]<0 || $cell[0]>12){$outcome='goal_line_out';break;}
            if($cell[1]<0 || $cell[1]>4){$outcome='touchline_out';break;}
        }
        return array('model'=>'bounded_discrete_block_deflection_r31','contact_cell'=>$contact,'terminal_cell'=>$cell,
            'traversed_route'=>$route,'range_cells'=>$range,'planned_target'=>$target,'contact_body_part'=>$body,'outcome'=>$outcome,
            'attacking_goal_line_crossed'=>$outcome==='goal_line_out' && ($goal[0]>=6?$cell[0]>12:$cell[0]<0),
            'pose_draw'=>$pose,'movement_draw'=>$movement,'measured_trajectory'=>false);
    }
    public static function resolve(array $source,array $contact,array $goal,array $wide,$aimOnTarget,$bodyRoll,$poseRoll,$movementRoll) {
        foreach(array($bodyRoll,$poseRoll,$movementRoll) as $roll)if(!is_int($roll) || $roll<1 || $roll>10000)throw new LogicException('Invalid block-contact physical draw');
        $body=$bodyRoll<=SpatialModelProfile::BLOCK_FOOT_THROUGH?'foot':($bodyRoll<=SpatialModelProfile::BLOCK_TORSO_THROUGH?'torso':($bodyRoll<=SpatialModelProfile::BLOCK_HEAD_THROUGH?'head':'arm'));
        $arm=$body==='arm';$target=$aimOnTarget?$goal:$wide;
        return array('model'=>'discrete_ball_body_contact_v1','source_cell'=>$source,'contact_cell'=>$contact,
            'intended_target_cell'=>$target,'aim_on_target'=>(bool)$aimOnTarget,'body_part'=>$body,
            'arm_pose'=>$arm?($poseRoll<=SpatialModelProfile::EXTENDED_ARM_THROUGH?'extended_away_from_body':'natural_for_block_motion'):'not_applicable',
            'movement_toward_ball'=>$arm && $movementRoll<=SpatialModelProfile::ARM_MOVEMENT_TO_BALL_THROUGH,
            'resolution_draws'=>array('body'=>$bodyRoll,'pose'=>$poseRoll,'movement'=>$movementRoll),
            'departure'=>self::departure($contact,$goal,$poseRoll,$movementRoll,$body),
            'location_precision'=>'discrete_cells','biomechanical_tracking'=>false,'resolved_before_adjudication'=>true);
    }
}
