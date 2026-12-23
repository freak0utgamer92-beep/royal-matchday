<?php
/** Versioned candidate parameters; changes invalidate runtime checkpoints. */
final class SpatialModelProfile {
    const NAME='spatial_r31_goal_plane_contact_deflection_shot_selection_v5_sliding_v1_rating_gap';
    const ACTIONS_PER_MINUTE=7;
    const OUTSIDE_FOUL_PER_10000=1400;
    const INSIDE_FOUL_PER_10000=200;
    const RECKLESS_FROM=8500;
    const EXCESSIVE_FROM=9750;
    const BOOKED_CONTACT_PERCENT=55;
    const GOAL_CONVERSION_BASE=56;
    const GOAL_STRENGTH_DIVISOR=2.2;
    const GOAL_CONVERSION_MAX=86;
    const HOME_FINISHING_PER_STRENGTH_POINT=0.5;
    public static function finishingVenueAdjustment(SimulationMatch $match,SimulationTeam $shootingTeam,int $actionOrdinal): int {
        $bonus=$match->homeFieldStrengthBonus;
        if ($bonus===null) $bonus=$match->isSoldOut?(float)getConfig('sim_home_field_advantage',2):0.0;
        $side=$shootingTeam->id===$match->homeTeam->id?1:-1;
        $points=max(-5.0,min(5.0,(float)$bonus))*self::HOME_FINISHING_PER_STRENGTH_POINT;
        // Spread fractional percentage points over action intervals without consuming a match draw.
        $whole=(int)floor(abs($points));
        $fraction=abs($points)-$whole;
        $partial=($actionOrdinal%4)<4*$fraction?1:0;
        return $side*($points<0?-1:1)*($whole+$partial);
    }
    const REACHABLE_SHOT_BLOCK_PERCENT=20;
    const BLOCK_GOALWARD_MOTION_FROM=2001;
    public static function shotGoalProbability($shooterStrength,$keeperStrength,$distance) {
        $distPenalty = $distance <= 14 ? 0 : (int)round(($distance - 14) * 1.4);
        $gap=MatchSimulationDynamicsService::effectiveQualityGap($shooterStrength-$keeperStrength);
        return max(8,min(self::GOAL_CONVERSION_MAX,self::GOAL_CONVERSION_BASE+
            (int)round($gap/self::GOAL_STRENGTH_DIVISOR)-$distPenalty));
    }
    const KEEPER_ILLEGAL_HANDLING_PER_10000=15;
    const BLOCK_FOOT_THROUGH=7000;
    const BLOCK_TORSO_THROUGH=9300;
    const BLOCK_HEAD_THROUGH=9800;
    const EXTENDED_ARM_THROUGH=6500;
    const ARM_MOVEMENT_TO_BALL_THROUGH=1200;
    public static function snapshot() {
        return array('name'=>self::NAME,'actions_per_minute'=>self::ACTIONS_PER_MINUTE,
            'outside_foul_per_10000'=>self::OUTSIDE_FOUL_PER_10000,'inside_foul_per_10000'=>self::INSIDE_FOUL_PER_10000,
            'reckless_from'=>self::RECKLESS_FROM,'excessive_from'=>self::EXCESSIVE_FROM,
            'booked_contact_percent'=>self::BOOKED_CONTACT_PERCENT,'goal_conversion_base'=>self::GOAL_CONVERSION_BASE,
            'goal_strength_divisor'=>self::GOAL_STRENGTH_DIVISOR,'goal_conversion_max'=>self::GOAL_CONVERSION_MAX,
            'home_finishing_per_strength_point'=>self::HOME_FINISHING_PER_STRENGTH_POINT,
            'reachable_shot_block_percent'=>self::REACHABLE_SHOT_BLOCK_PERCENT,'block_goalward_motion_from'=>self::BLOCK_GOALWARD_MOTION_FROM,
            'keeper_illegal_handling_per_10000'=>self::KEEPER_ILLEGAL_HANDLING_PER_10000,
            'block_body_thresholds'=>array(self::BLOCK_FOOT_THROUGH,self::BLOCK_TORSO_THROUGH,self::BLOCK_HEAD_THROUGH),
            'extended_arm_through'=>self::EXTENDED_ARM_THROUGH,'arm_movement_to_ball_through'=>self::ARM_MOVEMENT_TO_BALL_THROUGH);
    }
}
