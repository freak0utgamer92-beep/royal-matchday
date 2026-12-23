<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_season_step (
            season_id INT UNSIGNED NOT NULL, step_code VARCHAR(24) NOT NULL,
            reference_id INT UNSIGNED NOT NULL, completed_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (season_id,step_code,reference_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_season_preparation (
            cycle_id INT UNSIGNED PRIMARY KEY, checked_at INT UNSIGNED NOT NULL DEFAULT 0,
            notified_ready TINYINT NOT NULL DEFAULT 0, details TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
