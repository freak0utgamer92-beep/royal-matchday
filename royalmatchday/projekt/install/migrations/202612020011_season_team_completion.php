<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_team_review_member (
            review_id INT UNSIGNED NOT NULL, user_id INT NOT NULL,
            assigned_by INT NOT NULL, assigned_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (review_id,user_id), KEY member_cases (user_id,review_id),
            FOREIGN KEY (review_id) REFERENCES rmd_team_review(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_season_execution_options (
            cycle_id INT UNSIGNED PRIMARY KEY, winter_break_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            national_cup TINYINT UNSIGNED NOT NULL DEFAULT 1, international TINYINT UNSIGNED NOT NULL DEFAULT 1,
            youth TINYINT UNSIGNED NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_season_competition_step (
            cycle_id INT UNSIGNED NOT NULL, stage VARCHAR(24) NOT NULL, reference_id INT UNSIGNED NOT NULL,
            completed_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (cycle_id,stage,reference_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
