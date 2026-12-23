<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_test_season_run (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        preflight_id INT UNSIGNED NOT NULL UNIQUE,
        cycle_id INT UNSIGNED NOT NULL,
        planned SMALLINT UNSIGNED NOT NULL,
        completed SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        virtual_at BIGINT UNSIGNED NOT NULL,
        state VARCHAR(16) NOT NULL,
        claimed_job VARCHAR(40) NULL,
        last_error VARCHAR(500) NULL,
        updated_at BIGINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_test_season_due (
        run_id INT UNSIGNED NOT NULL,
        job_id VARCHAR(40) NOT NULL,
        due_at BIGINT UNSIGNED NOT NULL,
        priority SMALLINT NOT NULL,
        PRIMARY KEY (run_id,job_id),
        KEY timeline (run_id,due_at,priority,job_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
