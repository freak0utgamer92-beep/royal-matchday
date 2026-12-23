<?php
/** Resolved delivery properties, not a trajectory invented by the commentator. */
final class MatchBallDelivery {
    public static function describe($assistType,$longBall=false) {
        $type=(string)$assistType;
        if(in_array($type,array('cross_low','cutback'),true))$height='ground';
        elseif(in_array($type,array('cross_high','cross','half_space_cross','counter_cross','overlap_cross'),true))$height='aerial';
        elseif($longBall || in_array($type,array('long_ball','goalkeeper_long_ball'),true))$height='aerial';
        else $height='ground';
        return array('kind'=>$type!==''?$type:($longBall?'long_ball':'short_pass'),
            'height'=>$height,'resolution'=>'delivery_type_rule_before_finish','continuous_trajectory_available'=>false);
    }
    public static function incoming(SimulationMatch $m,SimulationPlayer $shooter) {
        foreach(array_reverse((array)$m->standardEventHistory) as $e) {
            if(!empty($e['flags']['ticker_v2_observation']))continue;
            if((int)$m->minute-(int)$e['minute']>3)break;
            if((int)$e['team_id']!==(int)$shooter->team->id)break;
            $type=$e['event_type'];
            if(in_array($type,array('pass_completed','long_pass_completed','free_kick'),true) || !empty($e['flags']['v21_completed_circulation'])) {
                if((int)($e['roles']['receiver']['id']??0)!==(int)$shooter->id)return null;
                $delivery=$e['flags']['ball_delivery']??self::describe($e['flags']['assist_type']??'', $type==='long_pass_completed');
                $delivery['source_event_id']=(int)$e['event_id'];return $delivery;
            }
            // A duel or intervening shot ends the incoming aerial delivery.
            if(!in_array($type,array('sprint_duel','build_up','tactical_observation'),true))break;
        }
        return null;
    }
}
