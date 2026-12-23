<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_award_policy (
            id TINYINT UNSIGNED PRIMARY KEY, config_json JSON NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_hybrid (
            ballot_id INT UNSIGNED PRIMARY KEY, electorate INT UNSIGNED NOT NULL,
            manager_weight TINYINT UNSIGNED NOT NULL, rules_json JSON NOT NULL, final_json JSON NULL,
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_elector (
            ballot_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, PRIMARY KEY (ballot_id,user_id),
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_hybrid(ballot_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_vote_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ballot_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL, candidate_id INT UNSIGNED NOT NULL, voted_at INT UNSIGNED NOT NULL,
            KEY award_vote_history (ballot_id,user_id,id),
            FOREIGN KEY (ballot_id,user_id) REFERENCES rmd_award_elector(ballot_id,user_id),
            FOREIGN KEY (ballot_id,candidate_id) REFERENCES rmd_award_candidate(ballot_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_media_scope (
            newsroom_id INT NOT NULL PRIMARY KEY, country VARCHAR(40) NOT NULL,
            region VARCHAR(40) NOT NULL, conflict_club INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_country_region (
            country VARCHAR(40) NOT NULL PRIMARY KEY, region VARCHAR(40) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_jury (
            ballot_id INT UNSIGNED NOT NULL, journalist_id INT NOT NULL,
            candidate_id INT UNSIGNED NOT NULL, profile_json JSON NOT NULL,
            PRIMARY KEY (ballot_id,journalist_id),
            FOREIGN KEY (ballot_id,candidate_id) REFERENCES rmd_award_candidate(ballot_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_gala (
            ballot_id INT UNSIGNED PRIMARY KEY, show_id BIGINT NOT NULL, reveal_offset SMALLINT UNSIGNED NOT NULL,
            KEY award_gala_show (show_id,reveal_offset),
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_schedule (
            cycle_id INT UNSIGNED NOT NULL, league_id INT NOT NULL, period_end INT UNSIGNED NOT NULL,
            category VARCHAR(32) NOT NULL, period_start INT UNSIGNED NOT NULL, stats_until INT UNSIGNED NOT NULL,
            deadline INT UNSIGNED NOT NULL, ballot_id INT UNSIGNED NULL,
            responsible_id INT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(16) NOT NULL DEFAULT 'planned',
            PRIMARY KEY (cycle_id,league_id,period_end,category), UNIQUE KEY (ballot_id),
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
