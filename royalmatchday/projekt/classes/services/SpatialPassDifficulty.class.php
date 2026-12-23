<?php
final class SpatialPassDifficulty {
    public static function resolve(array $source,array $target,$technique,$freshness,$pressure,$tempo,$risk) {
        $tempo=is_numeric($tempo)?(int)$tempo:(array('calm'=>30,'normal'=>50,'high'=>75)[$tempo]??50);
        $risk=is_numeric($risk)?(int)$risk:(array('safe'=>25,'balanced'=>50,'risky'=>75)[$risk]??50);
        $distance=max(abs($target[0]-$source[0]),abs($target[1]-$source[1]));
        $lateral=abs($target[1]-$source[1]);
        $techniqueOffset=MatchSimulationDynamicsService::effectiveQualityGap((float)$technique-65);
        $failure=max(3,min(45,5+$distance*2+$lateral+min(3,$pressure)*3
            +(int)round(max(0,75-$freshness)/8)+(int)round(($tempo-50)/20)
            +(int)round(($risk-50)/25)-(int)round($techniqueOffset/3)));
        return array('failure_percent'=>$failure,'distance_cells'=>$distance,'lateral_change_cells'=>$lateral,
            'technique'=>$technique,'freshness'=>$freshness,'reachable_opponent_pressure'=>$pressure,
            'tempo'=>$tempo,'risk'=>$risk,'model'=>'discrete_pass_difficulty_r31');
    }
}
