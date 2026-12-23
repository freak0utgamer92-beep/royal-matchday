<?php
/** Captures the EXISTING kickoff-team draw, adds a hash-derived side choice.
 * Stored on ledger events; never redraws historical or resumed decisions. */
final class TickerV21PrematchDecision {
    public static function choice(SimulationMatch $match) {
        return hexdec(hash('sha256','blueprint-v21-choice:'.$match->id.':'.$match->homeTeam->id.':'.$match->guestTeam->id)[0])%2===0?'kickoff':'direction';
    }
    public static function capture(SimulationMatch $match,SimulationTeam $first,SimulationPlayer $player,SimulationTeam $coinWinner=null) {
        if(!empty($match->v21PrematchDecision))return $match->v21PrematchDecision;
        $other=$first===$match->homeTeam?$match->guestTeam:$match->homeTeam;
        $hash=hash('sha256','blueprint-v21-choice:'.$match->id.':'.$match->homeTeam->id.':'.$match->guestTeam->id);
        $choice=self::choice($match);
        $winner=$coinWinner??($choice==='kickoff'?$first:$other);
        return $match->v21PrematchDecision=array('version'=>1,'decision_id'=>'prematch:'.$match->id,
            'first_team_id'=>(int)$first->id,'first_team_name'=>$first->name,
            'second_team_id'=>(int)$other->id,'second_team_name'=>$other->name,
            'first_player_id'=>(int)$player->id,'first_player_name'=>$player->name,
            'toss_winner_id'=>(int)$winner->id,'toss_winner_name'=>$winner->name,'choice'=>$choice,
            'home_name'=>$match->homeTeam->name,'home_direction'=>hexdec($hash[1])%2===0?'von links nach rechts':'von rechts nach links',
            'direction_reference'=>'virtual_pitch_orientation_not_geographic',
            'coin_toss_winner_team_id'=>(int)$winner->id,'coin_toss_choice'=>$choice,
            'first_half_kickoff_team_id'=>(int)$first->id,'second_half_kickoff_team_id'=>(int)$other->id,
            'provenance'=>'single_existing_gameplay_draw_used_as_coin_toss_plus_hash_choice');
    }
    public static function secondHalf(SimulationMatch $match) {
        $d=$match->v21PrematchDecision;if(empty($d) || !empty($d['second_started']))return false;
        $team=(int)$d['second_team_id']===(int)$match->homeTeam->id?$match->homeTeam:$match->guestTeam;
        $players=array();foreach((array)$team->positionsAndPlayers as $line)foreach((array)$line as $p)
            if($p instanceof SimulationPlayer && $p->position!==PLAYER_POSITION_GOALY)$players[(int)$p->id]=$p;
        if(!$players)return false;ksort($players,SORT_NUMERIC);$player=reset($players);
        $match->setPlayerWithBall($player,'second_half_kickoff');
        $match->zone=MatchSimulationDynamicsService::initialZoneForPlayer($player);$match->previousZone=$match->zone;
        $match->v21PrematchDecision['second_started']=true;
        $match->v21PrematchDecision['second_player_id']=(int)$player->id;
        return true;
    }
}
