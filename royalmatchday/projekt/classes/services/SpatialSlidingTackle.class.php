<?php
/** Discrete ground challenge. Cells/action intervals are model units, not tracking.
 * Style is selected before its contact is resolved; no commentary input is used.
 */
final class SpatialSlidingTackle {
    const MODEL='discrete_sliding_challenge_r31_v1';
    public static function selection(array $f,$draw) {
        if($draw<1 || $draw>10000)throw new LogicException('Invalid sliding selection draw');
        $distance=DiscretePitchState::distance($f['defender_cell'],$f['ball_cell']);
        $eligible=$distance<=1 && $f['ball_height']==='ground' && !$f['goalkeeper'];
        $threshold=$eligible?max(200,min(1600,600+$distance*500+(int)round(($f['technique']-65)*8))):0;
        if($f['booked'])$threshold=(int)round($threshold*0.55);
        return array('model'=>self::MODEL,'eligible'=>$eligible,'selected'=>$eligible && $draw<=$threshold,
            'selection_per_10000'=>$threshold,'physical_draw'=>$draw,'distance_cells'=>$distance,'input_facts'=>$f);
    }
    public static function resolve(array $f,$draw) {
        if($draw<1 || $draw>10000 || DiscretePitchState::distance($f['defender_cell'],$f['ball_cell'])>1
            || $f['ball_height']!=='ground' || $f['goalkeeper'])throw new LogicException('Sliding challenge has no reachable ground ball');
        $distance=DiscretePitchState::distance($f['defender_cell'],$f['ball_cell']);
        $foul=max(100,min(2400,(int)$f['base_foul_per_10000']+(int)round((70-$f['technique'])*10+(75-$f['freshness'])*8)+$distance*150));
        $win=max(20,min(80,50+($f['technique']-$f['attacker_technique'])/2+($f['freshness']-75)/5-$distance*8));
        $winnerThreshold=$foul+(10000-$foul)*$win/100;
        $outcome=$draw<=$foul?'foul':($draw<=$winnerThreshold?'ball_won':'missed');
        return array('model'=>self::MODEL,'technique'=>'sliding','resolved_before_event'=>true,'outcome'=>$outcome,
            'contact_order'=>$outcome==='foul'?'opponent_before_ball':($outcome==='ball_won'?'ball_first':'no_ball_or_opponent_contact'),
            'ball_contact'=>$outcome==='ball_won','opponent_contact'=>$outcome==='foul',
            'opponent_contact_body_part'=>$outcome==='foul'?'leg':null,
            'body_route'=>DiscretePitchState::route($f['defender_cell'],$f['ball_cell']),
            'physical_draw'=>$draw,'foul_per_10000'=>$foul,'ball_win_given_no_foul_percent'=>$win,'input_facts'=>$f);
    }
}
