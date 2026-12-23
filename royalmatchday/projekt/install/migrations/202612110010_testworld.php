<?php
return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_testworld_run (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NOT NULL,
        state VARCHAR(16) NOT NULL, options JSON NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
        updated_at BIGINT UNSIGNED NOT NULL, error_text VARCHAR(500) NULL,
        KEY testworld_state (state,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_testworld_item (
        run_id INT UNSIGNED NOT NULL, number INT UNSIGNED NOT NULL, league_id INT UNSIGNED NOT NULL,
        club_id INT UNSIGNED NOT NULL DEFAULT 0, club_name VARCHAR(80) NOT NULL, state VARCHAR(16) NOT NULL,
        plan JSON NOT NULL, payload MEDIUMBLOB NULL, summary JSON NULL,
        PRIMARY KEY (run_id,number), KEY testworld_progress (run_id,state,number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_testworld_origin (
        kind VARCHAR(12) NOT NULL, entity_id INT UNSIGNED NOT NULL, run_id INT UNSIGNED NOT NULL,
        item_number INT UNSIGNED NOT NULL, PRIMARY KEY (kind,entity_id), KEY testworld_origin_run (run_id,item_number)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
