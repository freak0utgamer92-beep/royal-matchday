<?php
return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS rmd_team_assignment (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
            team_role VARCHAR(24) NOT NULL, league_id INT NOT NULL DEFAULT 0,
            country VARCHAR(40) NOT NULL DEFAULT '', starts_at INT UNSIGNED NOT NULL,
            ends_at INT UNSIGNED NOT NULL DEFAULT 0, revoked_at INT UNSIGNED NOT NULL DEFAULT 0,
            is_substitute TINYINT NOT NULL DEFAULT 0, created_by INT NOT NULL,
            KEY team_assignments (user_id, revoked_at, starts_at, ends_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_team_task (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, assignment_id INT UNSIGNED NOT NULL,
            title VARCHAR(120) NOT NULL, description VARCHAR(2000) NOT NULL,
            due_at INT UNSIGNED NOT NULL DEFAULT 0, completed_at INT UNSIGNED NOT NULL DEFAULT 0,
            overdue_notice_at INT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT NOT NULL, created_at INT UNSIGNED NOT NULL,
            KEY team_tasks (assignment_id, completed_at, due_at),
            KEY team_due_tasks (completed_at,overdue_notice_at,due_at),
            FOREIGN KEY (assignment_id) REFERENCES rmd_team_assignment(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_team_audit (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
            actor_id INT NOT NULL, event VARCHAR(24) NOT NULL, details VARCHAR(1600) NOT NULL,
            created_at INT UNSIGNED NOT NULL, KEY team_user_history (user_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_delivery_rule (
            ballot_id INT UNSIGNED PRIMARY KEY, notice_mode VARCHAR(10) NOT NULL,
            reminder_hours SMALLINT UNSIGNED NOT NULL, results_done TINYINT NOT NULL DEFAULT 0,
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS rmd_award_delivery (
            ballot_id INT UNSIGNED NOT NULL, user_id INT NOT NULL, event VARCHAR(12) NOT NULL,
            sent_at INT UNSIGNED NOT NULL, PRIMARY KEY (ballot_id,user_id,event),
            FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ] as $sql) {
        if (!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
    }
};
