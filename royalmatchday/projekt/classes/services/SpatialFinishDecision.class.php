<?php
/** Physical finish selection. Inputs are discrete state, not narrative requests.
 * Aerial balls are either headed, struck before landing, struck after one bounce,
 * or explicitly brought to ground. No measured coordinates/flight heights claimed.
 */
final class SpatialFinishDecision {
    public static function resolve(array $facts, $draw) {
        if($draw<1 || $draw>10000)throw new InvalidArgumentException('Finish draw outside range');
        $distance=(int)$facts['distance_m'];$tech=(int)$facts['technique'];
        $options=array('controlled'=>40);
        if($facts['aerial']) {
            $options=array('controlled'=>40);
            if($distance<=18)$options['header']=65;
            if($tech>=60 && $distance<=30)$options['volley']=max(5,$tech-45);
            if($tech>=50 && $distance<=30)$options['half_volley']=20;
        } else {
            if($facts['immediate_delivery'] && $distance<=30 && $tech>=50)$options['direct']=25;
            if($tech>=65 && $distance>=13 && $distance<=30)$options['curl']=max(5,$tech-50);
            if($tech>=55 && $distance<=25)$options['placed']=30;
            if($facts['keeper_off_line'] && $tech>=65 && $distance<=25)$options['chip']=25;
        }
        $pick=(($draw-1)*array_sum($options))/10000;$selected='controlled';
        foreach($options as $key=>$weight){$pick-=$weight;if($pick<0){$selected=$key;break;}}
        $type=in_array($selected,array('header','volley','half_volley','placed','chip'),true)?$selected:($distance>=23?'distance':'normal');
        // Technique has a cost as well as an opportunity; not a free goal bonus.
        $accuracy=array('controlled'=>0,'header'=>-3,'volley'=>-9,'half_volley'=>-6,'direct'=>-5,'curl'=>-4,'placed'=>5,'chip'=>-6)[$selected];
        if($facts['under_pressure'] && in_array($selected,array('curl','placed'),true))$accuracy-=7;
        $conversion=array('controlled'=>0,'header'=>0,'volley'=>-2,'half_volley'=>-1,'direct'=>2,'curl'=>2,'placed'=>-1,'chip'=>5)[$selected];
        return array('selection'=>$selected,'finish_type'=>$type,'finish_technique'=>$selected==='controlled'?'standard':$selected,
            'finish_control'=>in_array($selected,array('header','volley','direct'),true)?'first_time':($selected==='half_volley'?'after_bounce':'controlled'),
            'control_to_ground'=>$facts['aerial'] && $selected==='controlled',
            'accuracy_delta'=>$accuracy,'conversion_delta'=>$conversion,
            'facts'=>$facts,'eligible_weights'=>$options,'physical_draw'=>$draw,'model'=>'discrete_finish_v1');
    }
}
