<?php
return static function (DbConnection $db): void {
    if (!$db->connection->query("CREATE TABLE IF NOT EXISTS rmd_import_review (
        task_id INT UNSIGNED PRIMARY KEY, club_id INT NOT NULL,
        season_id INT NOT NULL, reward_club_id INT NOT NULL,
        report TEXT NULL, submitted_at INT UNSIGNED NOT NULL DEFAULT 0,
        reviewer_id INT NOT NULL DEFAULT 0, reviewed_at INT UNSIGNED NOT NULL DEFAULT 0,
        reward_amount INT UNSIGNED NOT NULL DEFAULT 0, paid_at INT UNSIGNED NOT NULL DEFAULT 0,
        feedback VARCHAR(2000) NOT NULL DEFAULT '', status VARCHAR(16) NOT NULL DEFAULT 'assigned',
        UNIQUE KEY rmd_import_once (club_id,season_id), KEY rmd_import_queue (status,submitted_at),
        FOREIGN KEY (task_id) REFERENCES rmd_team_task(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) throw new RuntimeException($db->connection->error);
};
