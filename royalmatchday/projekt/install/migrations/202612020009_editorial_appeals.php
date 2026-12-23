<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_court_appeal (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, case_id INT NOT NULL,
            decision_id INT NOT NULL, user_id INT NOT NULL, reason TEXT NOT NULL,
            filed_at INT UNSIGNED NOT NULL, outcome VARCHAR(20) NOT NULL DEFAULT 'open',
            ruling TEXT NULL, reviewed_at INT UNSIGNED NOT NULL DEFAULT 0, reviewed_by INT NOT NULL DEFAULT 0,
            UNIQUE KEY one_appeal (decision_id,user_id), KEY appeal_case (case_id,id),
            KEY appeal_open (outcome,filed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_editorial_submission (
            review_id INT UNSIGNED PRIMARY KEY, submitted_by INT NOT NULL, submitted_at INT UNSIGNED NOT NULL,
            title VARCHAR(180) NOT NULL, article TEXT NOT NULL, state VARCHAR(20) NOT NULL DEFAULT 'submitted',
            feedback VARCHAR(2000) NOT NULL DEFAULT '', news_id INT NOT NULL DEFAULT 0,
            KEY editorial_state (state,submitted_at),
            FOREIGN KEY (review_id) REFERENCES rmd_team_review(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_editorial_revision (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, review_id INT UNSIGNED NOT NULL,
            snapshot MEDIUMTEXT NOT NULL, returned_at INT UNSIGNED NOT NULL, returned_by INT NOT NULL,
            KEY editorial_history (review_id,id),
            FOREIGN KEY (review_id) REFERENCES rmd_team_review(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_editorial_task_run (
            assignment_id INT UNSIGNED NOT NULL, season_id INT UNSIGNED NOT NULL,
            matchday SMALLINT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL,
            PRIMARY KEY (assignment_id,season_id,matchday,phase)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
