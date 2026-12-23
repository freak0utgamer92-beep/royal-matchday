<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_award_prize (
            ballot_id INT UNSIGNED PRIMARY KEY, club_amount INT UNSIGNED NOT NULL DEFAULT 0,
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_nominee_club (
            candidate_id INT UNSIGNED PRIMARY KEY, club_id INT UNSIGNED NOT NULL, league_id INT UNSIGNED NOT NULL,
            KEY award_club (club_id,candidate_id),
            FOREIGN KEY (candidate_id) REFERENCES rmd_award_candidate(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_closed (
            ballot_id INT UNSIGNED PRIMARY KEY, settled_at INT UNSIGNED NOT NULL, total_votes INT UNSIGNED NOT NULL,
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_result (
            ballot_id INT UNSIGNED NOT NULL, candidate_id INT UNSIGNED NOT NULL, votes INT UNSIGNED NOT NULL,
            winner TINYINT NOT NULL DEFAULT 0, prize_booked INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (ballot_id,candidate_id), KEY award_winners (winner,ballot_id),
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_closed(ballot_id),
            FOREIGN KEY (ballot_id,candidate_id) REFERENCES rmd_award_candidate(ballot_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
