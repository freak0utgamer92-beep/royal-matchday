<?php
/** Coarse nine-cell ball transport, not an individual movement/coordinate model. */
final class DiscretePassResolver {
    public static function route($source, $target) {
        $rows = array('D','M','A'); $cols = array('L','M','R');
        if (!preg_match('/^[DMA][LMR]$/', $source) || !preg_match('/^[DMA][LMR]$/', $target))
            throw new InvalidArgumentException('A discrete pass needs two known team-relative zones.');
        $r = array_search($source[0], $rows, true); $c = array_search($source[1], $cols, true);
        $tr = array_search($target[0], $rows, true); $tc = array_search($target[1], $cols, true);
        $path = array($source);
        // Defined model rule: advance one row/column at a time, allowing diagonal cells.
        while ($r !== $tr || $c !== $tc) {
            $r += $tr <=> $r; $c += $tc <=> $c;
            $path[] = $rows[$r].$cols[$c];
        }
        return $path;
    }
    private static function coverage(SimulationPlayer $player) {
        // Explicit ROLE coverage assumption, never advertised as measured player location.
        if ($player->position === PLAYER_POSITION_GOALY) return array('AM');
        $row = $player->position === PLAYER_POSITION_DEFENCE ? 'A'
            : ($player->position === PLAYER_POSITION_STRIKER ? 'D' : 'M');
        return array($row.'L', $row.'M', $row.'R');
    }
    public static function keeperReturn(SimulationPlayer $passer, SimulationPlayer $receiver,
            SimulationTeam $opponent, $source, $failed) {
        $path = self::route($source, 'DM'); $candidates = array();
        foreach ((array)$opponent->positionsAndPlayers as $group) foreach ((array)$group as $p) {
            if (!($p instanceof SimulationPlayer)) continue;
            $eligible = array_values(array_intersect($path, self::coverage($p)));
            if ($eligible) $candidates[$p->id] = array('player'=>$p, 'zones'=>$eligible);
        }
        ksort($candidates); $interceptor = null; $interceptZone = null;
        if ($failed && $candidates) {
            $list = array_values($candidates);
            $choice = $list[SimulationHelper::getMagicNumber(0, count($list)-1)];
            $interceptor = $choice['player']; $interceptZone = $choice['zones'][0];
        }
        $received = !$failed; $end = $received ? 'DM' : ($interceptZone ?? end($path));
        $traversed = array_slice($path, 0, array_search($end, $path, true)+1);
        return array('version'=>2, 'model'=>'nine_cell_role_coverage_v1',
            'passer_id'=>(int)$passer->id, 'receiver_id'=>(int)$receiver->id,
            'zone_reference_team_id'=>(int)$passer->team->id, 'source_zone'=>$source,
            'intended_receiver_zone'=>'DM', 'planned_ball_route'=>$path, 'traversed_ball_route'=>$traversed,
            'resolved_ball_zone'=>$end, 'outcome'=>$received?'received':($interceptor?'intercepted':'loose_ball'),
            'interceptor_id'=>$interceptor ? (int)$interceptor->id : null, 'interceptor'=>$interceptor,
            'eligible_interceptors'=>array_map(function($c){return array('player_id'=>(int)$c['player']->id,
                'eligible_zones'=>$c['zones'], 'evidence'=>'coarse_role_coverage_not_tracked_position');},array_values($candidates)),
            'trajectory_recorded'=>false, 'discrete_route_resolved'=>true, 'distance_m'=>null,
            'data_gaps'=>array('individual_player_positions_not_simulated','exact_distance_and_flight_time_not_simulated'));
    }
    public static function facts(array $resolution) {
        unset($resolution['interceptor']); return $resolution;
    }
    public static function completedKeeperFacts(SimulationMatch $m, SimulationPlayer $from, SimulationPlayer $to, $source) {
        if ($to->position !== PLAYER_POSITION_GOALY) return null;
        return self::facts(self::keeperReturn($from,$to,SimulationHelper::getOpponentTeam($from,$m),$source,false));
    }
}
