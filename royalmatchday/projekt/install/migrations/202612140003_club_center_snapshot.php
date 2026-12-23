<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_club_center_snapshot (
        cycle_id INT UNSIGNED NOT NULL,
        team_id INT UNSIGNED NOT NULL,
        scope ENUM('pro','reserve','youth') NOT NULL,
        phase ENUM('start','winter','final') NOT NULL,
        recorded_at BIGINT UNSIGNED NOT NULL,
        players INT UNSIGNED NOT NULL,
        avg_age DECIMAL(8,4) NULL,
        avg_strength DECIMAL(8,4) NULL,
        market_value BIGINT UNSIGNED NULL,
        PRIMARY KEY (cycle_id,team_id,scope,phase),
        KEY idx_club_center_snapshot_team (team_id,recorded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
