<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_test_season_preflight (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        token CHAR(32) NOT NULL UNIQUE,
        admin_id INT UNSIGNED NOT NULL,
        cycle_id INT UNSIGNED NOT NULL,
        name VARCHAR(100) NOT NULL,
        options JSON NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'queued',
        result JSON NULL,
        created_at BIGINT UNSIGNED NOT NULL,
        completed_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
        KEY test_season_preflight_status (status,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
