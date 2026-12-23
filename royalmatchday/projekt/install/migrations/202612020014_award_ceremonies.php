<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_ceremony_policy (
            id TINYINT PRIMARY KEY, config JSON NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_ceremony_juror (
            journalist_id INT PRIMARY KEY, weights JSON NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_ceremony_expectation (
            cycle_id INT UNSIGNED NOT NULL, club_id INT NOT NULL, league_id INT NOT NULL,
            target_rank SMALLINT UNSIGNED NOT NULL, recorded_at INT NOT NULL,
            PRIMARY KEY (cycle_id,club_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_ceremony (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, cycle_id INT UNSIGNED NOT NULL,
            season_id INT NOT NULL, league_id INT NOT NULL, scope VARCHAR(16) NOT NULL,
            title VARCHAR(120) NOT NULL, config JSON NOT NULL, prepared_at INT NOT NULL,
            scheduled_at INT NOT NULL, show_id BIGINT NULL,
            UNIQUE KEY ceremony_scope (cycle_id,scope,league_id), UNIQUE KEY ceremony_show (show_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_ceremony_award (
            ceremony_id INT UNSIGNED NOT NULL, code VARCHAR(48) NOT NULL,
            label VARCHAR(120) NOT NULL, mode VARCHAR(12) NOT NULL, results JSON NOT NULL,
            sort_order SMALLINT NOT NULL, reveal_offset SMALLINT UNSIGNED NOT NULL,
            released_at INT NOT NULL DEFAULT 0, PRIMARY KEY (ceremony_id,code),
            FOREIGN KEY (ceremony_id) REFERENCES rmd_ceremony(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_ceremony_ballot (
            ceremony_id INT UNSIGNED NOT NULL, code VARCHAR(48) NOT NULL, journalist_id INT NOT NULL,
            profile JSON NOT NULL, choices JSON NOT NULL,
            PRIMARY KEY (ceremony_id,code,journalist_id),
            FOREIGN KEY (ceremony_id,code) REFERENCES rmd_ceremony_award(ceremony_id,code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_ceremony_notice (
            ceremony_id INT UNSIGNED NOT NULL, user_id INT NOT NULL,
            event VARCHAR(16) NOT NULL, sent_at INT NOT NULL,
            PRIMARY KEY (ceremony_id,user_id,event), FOREIGN KEY (ceremony_id) REFERENCES rmd_ceremony(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rmd_award_forecast (
            cycle_id INT UNSIGNED NOT NULL, week_key DATE NOT NULL, created_at INT NOT NULL,
            ranking JSON NOT NULL, article_id INT NOT NULL DEFAULT 0, PRIMARY KEY (cycle_id,week_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
