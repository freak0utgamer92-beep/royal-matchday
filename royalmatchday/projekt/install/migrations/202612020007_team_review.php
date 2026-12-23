<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_team_review (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, review_kind VARCHAR(20) NOT NULL,
            record_id INT UNSIGNED NOT NULL, league_id INT NOT NULL,
            title VARCHAR(180) NOT NULL, brief TEXT NOT NULL, closes_at INT UNSIGNED NOT NULL,
            quorum SMALLINT UNSIGNED NOT NULL DEFAULT 1, state VARCHAR(20) NOT NULL DEFAULT 'open',
            decision VARCHAR(20) NOT NULL DEFAULT '', rationale TEXT NULL,
            created_by INT NOT NULL, created_at INT UNSIGNED NOT NULL, decided_by INT NOT NULL DEFAULT 0,
            decided_at INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY review_record (review_kind,record_id),
            KEY review_queue (review_kind,state,closes_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_team_review_vote (
            review_id INT UNSIGNED NOT NULL, user_id INT NOT NULL,
            assignment_id INT UNSIGNED NOT NULL, choice VARCHAR(20) NOT NULL,
            reason VARCHAR(2000) NOT NULL, submitted_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (review_id,user_id), KEY review_assignment (assignment_id),
            FOREIGN KEY (review_id) REFERENCES rmd_team_review(id),
            FOREIGN KEY (assignment_id) REFERENCES rmd_team_assignment(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
