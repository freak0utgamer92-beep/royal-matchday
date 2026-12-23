<?php

return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_world_player_snapshot (
            cycle_id INT UNSIGNED NOT NULL, player_id INT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL,
            player_name VARCHAR(255) NOT NULL, picture VARCHAR(255) NOT NULL,
            position VARCHAR(100) NOT NULL, strength DECIMAL(6,2) NULL, market_value BIGINT NULL,
            PRIMARY KEY (cycle_id,player_id), KEY player_history (player_id,cycle_id),
            KEY club_squad (cycle_id,club_id,player_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "ALTER TABLE rmd_world_club_snapshot
            ADD COLUMN IF NOT EXISTS manager_id INT UNSIGNED NULL,
            ADD INDEX IF NOT EXISTS manager_history (manager_id,cycle_id)",
        "ALTER TABLE rmd_world_transfer_snapshot ADD COLUMN IF NOT EXISTS player_id INT UNSIGNED NULL",
        "ALTER TABLE rmd_season_execution_move
            ADD COLUMN IF NOT EXISTS decision_kind VARCHAR(20) NULL,
            ADD COLUMN IF NOT EXISTS source_name VARCHAR(255) NULL,
            ADD COLUMN IF NOT EXISTS target_name VARCHAR(255) NULL,
            ADD COLUMN IF NOT EXISTS source_tier SMALLINT UNSIGNED NULL,
            ADD COLUMN IF NOT EXISTS target_tier SMALLINT UNSIGNED NULL,
            ADD INDEX IF NOT EXISTS club_history (club_id,cycle_id)"
    ] as $sql) RmdSpotlightService::query($db,$sql);
};
