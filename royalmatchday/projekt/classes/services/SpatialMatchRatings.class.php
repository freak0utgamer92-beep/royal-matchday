<?php
/** Shared native assessment formula. Live projections never feed gameplay. */
final class SpatialMatchRatings {
    const MODEL='observed_match_ratings_v1';
    public static function apply(SimulationMatch $m) {
        if(!$m->isCompleted || $m->decisionType==='abandoned')throw new LogicException('Final ratings require a normally finished match');
        if(isset($m->spatialState['final_ratings']))return;
        $players=self::participants($m);
        $conceded=array();$sources=array();
        foreach(StandardMatchEventService::physicalHistory($m) as $e) {
            if(!empty($e['flags']['penalty_shootout']))continue;
            foreach($e['roles'] as $role)if(!empty($role['id']))$sources[$role['id']][$e['event_id']]=true;
            if(($e['event_type']==='goal' || ($e['event_type']==='penalty' && $e['outcome']==='goal')) && !empty($e['roles']['goalkeeper']['id'])) {
                $id=$e['roles']['goalkeeper']['id'];$conceded[$id]=($conceded[$id]??0)+1;
            }
        }
        $ratings=array();foreach($players as $p) {
            if($p->getMinutesPlayed()<=0)continue;
            $f=self::inputs($m,$p,$conceded[$p->id]??0);
            $mark=self::mark($f);$p->setMark($mark);
            $ratings[$p->id]=array('mark'=>$mark,'inputs'=>$f,'source_event_ids'=>array_keys($sources[$p->id]??array()));
        }
        $m->spatialState['final_ratings']=array('model'=>self::MODEL,'evaluation'=>'transparent_heuristic_not_measured_player_quality','players'=>$ratings);
    }

    public static function updateLiveMarks(SimulationMatch $m): void {
        if (!class_exists('StandardMatchEventService', false)) return;
        $players = self::participants($m);
        $conceded = array();
        foreach (StandardMatchEventService::physicalHistory($m) as $e) {
            if (!empty($e['flags']['penalty_shootout'])) continue;
            if (($e['event_type'] === 'goal' || ($e['event_type'] === 'penalty' && $e['outcome'] === 'goal')) && !empty($e['roles']['goalkeeper']['id'])) {
                $id = (int) $e['roles']['goalkeeper']['id'];
                $conceded[$id] = ($conceded[$id] ?? 0) + 1;
            }
        }
        foreach ($players as $p) {
            if ($p->getMinutesPlayed() <= 0) continue;
            $f = self::inputs($m, $p, $conceded[$p->id] ?? 0);
            $p->setMark(self::mark($f));
        }
    }

    public static function participants(SimulationMatch $match): array {
        $players = DiscretePitchState::players($match, true);
        foreach (array($match->homeTeam, $match->guestTeam) as $team) {
            foreach ($team->removedPlayers as $player) $players[$player->id] = $player;
        }
        return $players;
    }

    public static function inputs(SimulationMatch $match, SimulationPlayer $player, int $conceded): array {
        return array(
            'goals'=>$player->getGoals(), 'assists'=>$player->getAssists(),
            'shots_on_target'=>$player->getShotsOnTarget(), 'interceptions'=>$player->getInterceptions(),
            'blocked_shots'=>$player->getBlockedShots(), 'passes_ok'=>$player->getPassesSuccessed(),
            'saves'=>$player->getSaves(), 'goals_conceded'=>$conceded, 'yellow_cards'=>$player->yellowCards,
            'sent_off'=>!empty($player->redCard) || count($match->spatialState['cards'][$player->id]??array())>=2,
        );
    }

    public static function mark(array $f): float {
        $mark=3.5-0.60*$f['goals']-0.25*$f['assists']-min(0.15,0.025*$f['shots_on_target'])-min(0.25,0.025*$f['interceptions'])
            -min(0.25,0.05*($f['blocked_shots']??0))-min(0.20,0.008*($f['passes_ok']??0))
            -min(0.9,0.07*$f['saves'])+0.20*$f['goals_conceded']+0.15*$f['yellow_cards']+($f['sent_off']?0.6:0);
        return round(max(1.0,min(6.0,$mark)),2);
    }
}
