<?php
/** Domain-separated, checkpointable commentary choices. Never touches mt_rand. */
final class EditorialRandom {
    public static function number(SimulationMatch $match, $min, $max) {
        if ($min === $max) return $min;
        $ordinal = ++$match->editorialRandomSequence;
        $digest = hash('sha256', 'editorial-v1:'.$match->id.':'.$ordinal.':'.$match->minute);
        return $min + (int)(hexdec(substr($digest, 0, 8)) % ($max - $min + 1));
    }
    public static function player(SimulationMatch $match, SimulationTeam $team, $exclude = null) {
        $players = array();
        foreach ((array)$team->positionsAndPlayers as $group) foreach ((array)$group as $p)
            if ($p instanceof SimulationPlayer && (!$exclude || $p->id !== $exclude->id)) $players[$p->id] = $p;
        ksort($players); $players = array_values($players);
        return $players ? $players[self::number($match, 0, count($players)-1)] : null;
    }
}
