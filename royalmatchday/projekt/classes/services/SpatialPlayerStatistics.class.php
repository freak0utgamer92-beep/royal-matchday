<?php
/** Existing product statistics projected once, at native physical event creation. */
final class SpatialPlayerStatistics {
    private static function add($p,$name,$amount=1){if($p)$p->{'set'.$name}($p->{'get'.$name}()+$amount);}
    public static function apply(SimulationMatch $m,$type,array $roles,$outcome,array $flags) {
        if(!empty($flags['penalty_shootout']))return;
        $restartPlayer=$roles['passer']??$roles['actor']??null;
        if($restartPlayer && $type==='corner' && $outcome==='goal_delivery')$restartPlayer->team->cornersWon++;
        if($restartPlayer && (($type==='free_kick' && $outcome==='short_pass') || $type==='indirect_free_kick'))$restartPlayer->team->freeKicksAwarded++;
        if(in_array($type,array('duel_ball_won','dribble_completed'),true)) {
            if($type==='duel_ball_won'){self::add($roles['winner']??null,'WonTackles');self::add($roles['loser']??null,'LostTackles');}
            if($type==='dribble_completed')self::add($roles['winner']??null,'DribblesWon');
        }
        if($type==='second_ball')self::add($roles['winner']??null,'Recoveries');
        if($type==='sprint_duel'){
            self::add($roles['winner']??null,'SprintDuelsWon');
            if(($flags['recovery']??true)!==false)self::add($roles['winner']??null,'Recoveries');
            if(($flags['race_resolution']['kind']??'')==='pursuit_of_ball_carrier' && empty($flags['race_resolution']['runner_retained']))
                self::add($roles['opponent']??null,'BallLosses');
        }
        $winner=$type==='pass_intercepted'?($roles['interceptor']??null):($type==='duel_ball_won'?($roles['winner']??null):null);
        if($winner && DiscretePitchState::relative($m,$winner->team->id,$m->spatialState['ball'])[0]>=9)self::add($winner,'BallWinsFinalThird');
        if($type==='pass_intercepted')self::add($roles['passer']??null,'BallLosses');
        if($type==='duel_ball_won')self::add($roles['loser']??null,'BallLosses');
        $shot=in_array($type,array('shot','goal','penalty'),true);$inside=$type==='penalty' || !empty($flags['inside_box']);
        $keeper=$roles['goalkeeper']??null;
        if($type==='goalkeeper_control' && !empty($flags['delivery_resolution']) && ($flags['keeper_action']??'')==='catch')
            self::add($keeper,'GoalkeeperCatches'); // Cross interception is not a saved shot.
        if($shot && $outcome==='saved') {
            self::add($keeper,$inside?'SavesInsideBox':'SavesOutsideBox');
            if(($flags['keeper_action']??'')==='catch')self::add($keeper,'GoalkeeperCatches');
            elseif(($flags['keeper_action']??'')==='parry')self::add($keeper,'GoalkeeperParries');
        }
        if($shot && $outcome==='goal') {
            self::add($roles['scorer']??$roles['shooter']??null,$inside?'GoalsInsideBox':'GoalsOutsideBox');
            self::add($keeper,$inside?'GoalsConcededInsideBox':'GoalsConcededOutsideBox');
        }
        if($shot && $outcome!=='goal' && $outcome!=='goal_line_pending' && ($flags['chance_quality']??0)>=70)
            self::add($roles['shooter']??null,'BigChancesMissed');
    }
}
