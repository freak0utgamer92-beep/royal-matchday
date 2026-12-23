<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_season_execution (
            cycle_id INT UNSIGNED PRIMARY KEY, mode VARCHAR(20) NOT NULL,
            successor_name VARCHAR(20) NOT NULL DEFAULT '', successor_start INT UNSIGNED NOT NULL DEFAULT 0,
            interval_days SMALLINT UNSIGNED NOT NULL DEFAULT 3,
            approved_at INT UNSIGNED NOT NULL DEFAULT 0, approved_by INT NOT NULL DEFAULT 0,
            successor_cycle INT UNSIGNED NOT NULL DEFAULT 0, finished_at INT UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_season_execution_step (
            cycle_id INT UNSIGNED NOT NULL, season_id INT UNSIGNED NOT NULL,
            started_at INT UNSIGNED NOT NULL, completed_at INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (cycle_id,season_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_season_execution_move (
            cycle_id INT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL,
            source_league_id INT UNSIGNED NOT NULL, target_league_id INT UNSIGNED NOT NULL,
            started_at INT UNSIGNED NOT NULL DEFAULT 0, completed_at INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (cycle_id,club_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
