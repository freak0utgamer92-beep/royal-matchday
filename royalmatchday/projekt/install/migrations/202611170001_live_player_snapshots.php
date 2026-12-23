<?php

/** Installation through the regular AdminCenter migration runner. */
final class LivePlayerSnapshotsMigration202611170001 {
    public static function up(DbConnection $db): void {
        if (!$db->connection->query(
            'CREATE TABLE IF NOT EXISTS match_live_player_snapshot (
                match_id INT UNSIGNED NOT NULL,
                minute SMALLINT UNSIGNED NOT NULL,
                player_data MEDIUMTEXT NOT NULL,
                PRIMARY KEY (match_id, minute)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        )) throw new RuntimeException('Live-Spielerzwischenstände konnten nicht eingerichtet werden.');
    }
}
