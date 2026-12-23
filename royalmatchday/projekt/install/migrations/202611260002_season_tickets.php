<?php

return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS ticketing_season_pass (
        club_id INT NOT NULL, season_id INT NOT NULL, stadium_id INT NOT NULL, kickoff INT UNSIGNED NOT NULL,
        home_games SMALLINT UNSIGNED NOT NULL, phase VARCHAR(12) NOT NULL DEFAULT 'planning',
        options JSON NOT NULL, offers JSON NOT NULL, sales JSON NULL, booked_at INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (club_id,season_id), KEY season_phase (season_id,phase)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};

