<?php
/** Select a ball-control action before resolving the defender's challenge. */
final class SpatialDribbleDecision {
    public static function resolve($technique,$defence,$freshness,$lateralExit,$draw) {
        if($draw<1 || $draw>10000)throw new InvalidArgumentException('Dribble draw outside range');
        $weights=array('close_control'=>70);
        if($technique>=55)$weights['body_feint']=max(5,$technique-45);
        if($technique>=70 && $freshness>=45)$weights['stepover']=max(5,$technique-60);
        if($lateralExit && $technique>=50)$weights['direction_change']=25;
        $pick=($draw-1)*array_sum($weights)/10000;$action='close_control';
        foreach($weights as $name=>$weight){$pick-=$weight;if($pick<0){$action=$name;break;}}
        $cost=array('close_control'=>0,'body_feint'=>3,'stepover'=>7,'direction_change'=>2)[$action];
        $technicalGain=$action==='close_control'?0:(int)round(($technique-60)/5);
        return array('action'=>$action,'success_percent'=>max(12,min(88,50+(int)round(MatchSimulationDynamicsService::effectiveQualityGap($technique-$defence)*0.55)+$technicalGain-$cost+(int)round(($freshness-70)/10))),
            'technique'=>$technique,'opponent_defence'=>$defence,'freshness'=>$freshness,'lateral_exit_available'=>(bool)$lateralExit,
            'eligible_weights'=>$weights,'physical_draw'=>$draw,'model'=>'discrete_dribble_v1');
    }
}
