<?php

/** Read-only projections of the native engine, persisted in its existing transaction. */
final class LivePlayerSnapshotService {
    private const TABLE = 'match_live_player_snapshot';

    private static function available(DbConnection $db): bool {
        static $availability;
        if (!($db->connection instanceof mysqli)) return false;
        $availability ??= new WeakMap();
        if (!isset($availability[$db->connection])) {
            $result = $db->connection->query("SHOW TABLES LIKE 'match\_live\_player\_snapshot'");
            $availability[$db->connection] = $result && $result->num_rows > 0;
            if ($result) $result->free();
        }
        return $availability[$db->connection];
    }

    public static function save(DbConnection $db, SimulationMatch $match): void {
        if (!self::available($db) || $match->id < 1) return;
        $conceded = array();
        foreach (StandardMatchEventService::physicalHistory($match) as $event) {
            if (!empty($event['flags']['penalty_shootout'])) continue;
            if ($event['event_type'] === 'goal' || ($event['event_type'] === 'penalty' && $event['outcome'] === 'goal')) {
                $keeper = (int) ($event['roles']['goalkeeper']['id'] ?? 0);
                if ($keeper) $conceded[$keeper] = ($conceded[$keeper] ?? 0) + 1;
            }
        }

        $players = array();
        foreach (SpatialMatchRatings::participants($match) as $id => $p) {
            if ($p->getMinutesPlayed() < 1) continue;
            $rating = SpatialMatchRatings::inputs($match, $p, $conceded[$id] ?? 0);
            $players[$id] = array(
                'minutes'=>$p->getMinutesPlayed(), 'grade'=>SpatialMatchRatings::mark($rating),
                'fitness'=>array('stamina'=>$p->strengthStamina, 'freshness'=>$p->strengthFreshness),
                'goals'=>$rating['goals'], 'assists'=>$rating['assists'], 'yellow'=>$rating['yellow_cards'], 'red'=>(int) $rating['sent_off'],
                'shots'=>$p->getShoots(), 'on_target'=>$rating['shots_on_target'], 'saves'=>$rating['saves'],
                'conceded'=>$rating['goals_conceded'], 'passes_ok'=>$p->getPassesSuccessed(), 'passes_failed'=>$p->getPassesFailed(),
                'duels_won'=>$p->getWonTackles(), 'duels_lost'=>$p->getLostTackles(), 'interceptions'=>$rating['interceptions'],
                'contacts'=>$p->getBallContacts(), 'fouls'=>$p->getFoulsCommitted(), 'fouls_suffered'=>$p->getFoulsSuffered(),
                'dribbles'=>$p->getDribblesWon(), 'blocks'=>$p->getBlockedShots(), 'recoveries'=>$p->getRecoveries(),
                'losses'=>$p->getBallLosses(), 'big_missed'=>$p->getBigChancesMissed(),
                'catches'=>$p->getGoalkeeperCatches(), 'parries'=>$p->getGoalkeeperParries(), 'sprint_duels'=>$p->getSprintDuelsWon(),
            );
        }
        $payload = json_encode($players, JSON_THROW_ON_ERROR);
        $id = (int) $match->id;
        $minute = (int) $match->minute;
        $statement = $db->connection->prepare('INSERT INTO '.self::TABLE.' (match_id,minute,player_data) VALUES (?,?,?) ON DUPLICATE KEY UPDATE player_data=?');
        if (!$statement || !$statement->bind_param('iiss', $id, $minute, $payload, $payload) || !$statement->execute()) {
            throw new RuntimeException('Der Live-Spielerzwischenstand konnte nicht gespeichert werden.');
        }
        $statement->close();
    }

    public static function visible(DbConnection $db, int $matchId, int $displayMinute): array {
        if (!self::available($db) || $displayMinute < 2) return array();
        // A minute can be shown before all events of that minute are published.
        $result = $db->querySelect('minute,player_data', self::TABLE,
            'match_id = %d AND minute < %d ORDER BY minute DESC', array($matchId, $displayMinute), 2);
        if (!$result) return array();
        $rows = array();
        while ($row = $result->fetch_assoc()) {
            $rows[] = array('minute'=>(int) $row['minute'], 'players'=>json_decode($row['player_data'], true) ?: array());
        }
        $result->free();
        return $rows;
    }
}
