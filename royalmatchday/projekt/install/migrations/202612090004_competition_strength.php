<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_competition_strength (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, league_id INT UNSIGNED NOT NULL,
        season_id INT UNSIGNED NOT NULL, country VARCHAR(80) NOT NULL, tier INT UNSIGNED NOT NULL,
        profile JSON NOT NULL, observed JSON NOT NULL, admin_id INT UNSIGNED NOT NULL,
        created_at INT UNSIGNED NOT NULL, INDEX revision (league_id,season_id,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_competition_strength_reference (
        team_id INT UNSIGNED NOT NULL, squad VARCHAR(10) NOT NULL, season_id INT UNSIGNED NOT NULL,
        league_id INT UNSIGNED NOT NULL, label VARCHAR(100) NOT NULL, country VARCHAR(80) NOT NULL,
        PRIMARY KEY (team_id,squad,season_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
