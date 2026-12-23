<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_award_ballot (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(120) NOT NULL, description VARCHAR(1000) NOT NULL,
            category VARCHAR(32) NOT NULL, season_id INT UNSIGNED NOT NULL,
            league_id INT UNSIGNED NOT NULL DEFAULT 0, country VARCHAR(40) NOT NULL DEFAULT '',
            audience VARCHAR(12) NOT NULL, starts_at INT UNSIGNED NOT NULL,
            ends_at INT UNSIGNED NOT NULL, publish_at INT UNSIGNED NOT NULL,
            allow_change TINYINT NOT NULL DEFAULT 0, released TINYINT NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NOT NULL, created_at INT UNSIGNED NOT NULL,
            KEY award_window (released, starts_at, ends_at, publish_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_candidate (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ballot_id INT UNSIGNED NOT NULL,
            subject_id INT UNSIGNED NOT NULL, name_snapshot VARCHAR(160) NOT NULL,
            details_snapshot VARCHAR(255) NOT NULL, club_logo VARCHAR(255) NOT NULL DEFAULT '',
            owner_id INT UNSIGNED NOT NULL, other_owner_id INT UNSIGNED NOT NULL DEFAULT 0,
            reason VARCHAR(500) NOT NULL,
            UNIQUE KEY award_subject (ballot_id, subject_id),
            UNIQUE KEY award_candidate_scope (ballot_id, id),
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_vote (
            ballot_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
            candidate_id INT UNSIGNED NOT NULL, voted_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (ballot_id, user_id),
            KEY award_tally (ballot_id, candidate_id),
            FOREIGN KEY (ballot_id, candidate_id) REFERENCES rmd_award_candidate(ballot_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
