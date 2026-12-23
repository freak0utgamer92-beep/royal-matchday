<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_evolution_event (
        cycle_id INT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL, cutoff BIGINT NOT NULL,
        real_at BIGINT NOT NULL, settings JSON NOT NULL, status VARCHAR(16) NOT NULL,
        completed_at BIGINT NOT NULL DEFAULT 0, last_error VARCHAR(255) DEFAULT NULL,
        PRIMARY KEY(cycle_id,phase)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_evolution_item (
        cycle_id INT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL,
        scope VARCHAR(6) NOT NULL, player_id INT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL,
        player_name VARCHAR(255) NOT NULL DEFAULT '', position_code VARCHAR(12) NOT NULL DEFAULT '',
        squad VARCHAR(8) NOT NULL, age SMALLINT NOT NULL DEFAULT 0,
        forecast JSON DEFAULT NULL, outcome JSON DEFAULT NULL,
        delta SMALLINT NOT NULL DEFAULT 0, breakthrough TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY(cycle_id,phase,scope,player_id),
        KEY evolution_club(cycle_id,phase,club_id,player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_evolution_limits (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY, revision INT UNSIGNED NOT NULL, settings JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_evolution_notice (
        cycle_id INT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL, club_id INT UNSIGNED NOT NULL,
        PRIMARY KEY(cycle_id,phase,club_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
