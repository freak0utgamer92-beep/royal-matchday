<?php

return static function (DbConnection $db): void {
    $tables = [
        "rmd_world_league_close (
            season_id INT UNSIGNED PRIMARY KEY, cycle_id INT UNSIGNED NOT NULL,
            league_id INT UNSIGNED NOT NULL, captured_at INT UNSIGNED NOT NULL,
            KEY cycle_league (cycle_id,league_id))",
        "rmd_world_club_snapshot (
            cycle_id INT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL, league_id INT UNSIGNED NOT NULL,
            country_code VARCHAR(100) NOT NULL, club_name VARCHAR(150) NOT NULL, league_name VARCHAR(100) NOT NULL,
            club_picture VARCHAR(255) NOT NULL, squad_players INT UNSIGNED NOT NULL,
            market_value BIGINT UNSIGNED NOT NULL, capacity INT UNSIGNED NULL,
            table_rank INT UNSIGNED NOT NULL, points INT NOT NULL, goals_for INT NOT NULL, goals_against INT NOT NULL,
            manager_assigned TINYINT NOT NULL, captured_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (cycle_id,club_id), KEY cycle_league (cycle_id,league_id),
            KEY club_history (club_id,cycle_id))",
        "rmd_world_club_finance (
            cycle_id INT UNSIGNED NOT NULL, club_id INT UNSIGNED NOT NULL,
            budget BIGINT NULL, booked_income BIGINT UNSIGNED NULL, booked_expense BIGINT UNSIGNED NULL,
            PRIMARY KEY (cycle_id,club_id))",
        "rmd_world_transfer_snapshot (
            cycle_id INT UNSIGNED NOT NULL, transfer_id INT UNSIGNED NOT NULL,
            seller_club_id INT UNSIGNED NOT NULL,buyer_club_id INT UNSIGNED NOT NULL,player_name VARCHAR(200) NOT NULL,
            effective_at INT UNSIGNED NOT NULL, amount BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (cycle_id,transfer_id), KEY cycle_time (cycle_id,effective_at,transfer_id))",
        "rmd_world_season_snapshot (
            cycle_id INT UNSIGNED PRIMARY KEY, captured_at INT UNSIGNED NOT NULL, cutoff_at INT UNSIGNED NOT NULL,
            match_count INT UNSIGNED NOT NULL, results JSON NOT NULL)",
    ];
    foreach ($tables as $definition) {
        $db->connection->query('CREATE TABLE IF NOT EXISTS '.$definition.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
};
