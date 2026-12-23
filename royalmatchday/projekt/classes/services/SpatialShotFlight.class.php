<?php
/** Discrete goal-plane aim and execution BEFORE blocking/keeper resolution.
 * Normalised model coordinates, never measured player tracking or metres.
 * Side is always viewed by the attacking shooter.
 */
final class SpatialShotFlight {
    const MODEL='normalised_goal_plane_r31_v1';
    public static function resolve(array $f,array $draws) {
        foreach(array('side','height','horizontal_error','vertical_error') as $key)
            if(!isset($draws[$key]) || $draws[$key]<1 || $draws[$key]>10000)throw new LogicException('Missing physical shot draw: '.$key);
        $sideIndex=min(2,(int)(($draws['side']-1)*3/10000));
        $side=array('left','centre','right')[$sideIndex];$x=array(-0.72,0,0.72)[$sideIndex];
        $technique=$f['technique'];$h=min(2,(int)(($draws['height']-1)*3/10000));
        if($technique==='chip')$h=2;
        if($technique==='placed' && $h===2)$h=0;
        $height=array('low','middle','high')[$h];$z=array(0.18,0.5,0.82)[$h];
        // Execution dispersion depends on existing physical accuracy and skill.
        $spread=max(0.55,min(1.45,1.65-$f['accuracy_percent']/100));
        $dx=($draws['horizontal_error']/5000-1)*$spread;
        $dz=($draws['vertical_error']/5000-1)*$spread*0.72;
        $actualX=$x+$dx;$actualZ=$z+$dz;
        $inside=abs($actualX)<=1 && $actualZ<=1; // A low shot bounces on the ground.
        $actualZ=max(0.03,$actualZ);
        $hitCrossbar = abs($actualZ - 1.0) <= 0.07 && abs($actualX) <= 1.05;
        $hitPost = !$hitCrossbar && abs(abs($actualX) - 1.0) <= 0.08 && $actualZ <= 1.05;
        $framePart = $hitCrossbar ? 'crossbar' : ($hitPost ? 'post' : null);
        if ($framePart !== null) {
            $inside = false;
        }
        $missType = $inside ? null : ($framePart === 'crossbar' ? 'post_off_target' : ($framePart === 'post' ? 'post_on_target' : ($actualZ > 1 ? 'over' : 'wide')));
        $keeperX=max(-1,min(1,($f['keeper_lateral_cell']-2)*0.5));
        $reach=max(0.85,min(1.4,1.05+($f['keeper_strength']-50)/150));
        $demand=sqrt(pow($actualX-$keeperX,2)+pow(max(0,$actualZ-0.35),2));
        $reachMargin=$reach-$demand;
        $keeperDelta=max(-15,min(20,(int)round(-$reachMargin*18)));
        return array('model'=>self::MODEL,'units'=>'normalised_goal_plane','perspective'=>'attacking_shooter',
            'aim'=>array('side'=>$side,'height'=>$height,'x'=>$x,'z'=>$z),
            'execution'=>array('x'=>$actualX,'z'=>$actualZ,'deviation_x'=>$dx,'deviation_z'=>$dz,
                'inside_goal_frame'=>$inside,'side'=>$actualX< -0.3?'left':($actualX>0.3?'right':'centre'),
                'height'=>$actualZ<0.34?'low':($actualZ>0.67?'high':'middle'),
                'frame_part'=>$framePart,
                'miss'=>$missType),
            'keeper'=>array('lateral_x'=>$keeperX,'reach'=>$reach,'maximum_dive_reach'=>$reach+0.2,'physically_reachable'=>$demand<=$reach+0.2,'demand'=>$demand,'reach_margin'=>$reachMargin,
                'conversion_delta'=>$keeperDelta,'contact_model'=>$reachMargin<0.15?'extended_reach':'secure_reach'),
            'input_facts'=>$f,'physical_draws'=>$draws);
    }
}
