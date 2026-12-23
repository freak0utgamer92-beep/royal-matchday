<?php

return static function (DbConnection $db): void {
    $q=[RmdSpotlightService::class,'query'];
    foreach (['preis_haupt_steh','preis_haupt_sitz'] as $column) {
        if (!$q($db,"SHOW COLUMNS FROM liga LIKE '$column'")) {
            $q($db,"ALTER TABLE liga ADD COLUMN $column DECIMAL(9,2) NULL");
        }
    }
    foreach (['preis_steh','preis_sitz','preis_vip'] as $column) {
        $type=$q($db,"SHOW COLUMNS FROM liga LIKE '$column'")[0]['Type']??'';
        if (!str_starts_with($type,'decimal')) $q($db,"ALTER TABLE liga MODIFY COLUMN $column DECIMAL(9,2) NULL");
    }
    if (!$q($db,"SHOW COLUMNS FROM stadion LIKE 'rmd_vip_seats_per_unit'")) {
        $q($db,"ALTER TABLE stadion ADD COLUMN rmd_vip_seats_per_unit SMALLINT UNSIGNED NOT NULL DEFAULT 1");
    }
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_stadium_league (
        league_id INT UNSIGNED PRIMARY KEY, baseline JSON NOT NULL, rules JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_stadium_demand_anchor (
        club_id INT UNSIGNED PRIMARY KEY, capacity JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_stadium_season (
        cycle_id INT UNSIGNED NOT NULL, league_id INT UNSIGNED NOT NULL, metrics JSON NOT NULL,
        PRIMARY KEY (cycle_id,league_id), KEY history (league_id,cycle_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_stadium_review (
        cycle_id INT UNSIGNED NOT NULL, league_id INT UNSIGNED NOT NULL,
        previous_values JSON NOT NULL, current_values JSON NOT NULL, factors JSON NOT NULL,
        PRIMARY KEY (cycle_id,league_id), KEY history (league_id,cycle_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q($db,"CREATE TABLE IF NOT EXISTS rmd_stadium_youth_sale (
        match_id INT UNSIGNED PRIMARY KEY, club_id INT UNSIGNED NOT NULL, league_id INT UNSIGNED NOT NULL,
        cycle_id INT UNSIGNED NOT NULL, context VARCHAR(20) NOT NULL, payload JSON NOT NULL,
        KEY season_league (cycle_id,league_id,club_id,context)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach ($q($db,"SELECT id FROM liga WHERE COALESCE(is_reserve,0)=0 ORDER BY id") as $row) {
        StadiumEconomyService::initialize($db,(int)$row['id']);
    }
    $q($db,"INSERT IGNORE INTO rmd_stadium_demand_anchor (club_id,capacity)
        SELECT V.id,JSON_OBJECT('stands',COALESCE(S.p_steh,0),'seats',COALESCE(S.p_sitz,0),
            'stands_grand',COALESCE(S.p_haupt_steh,0),'seats_grand',COALESCE(S.p_haupt_sitz,0),
            'vip',COALESCE(S.p_vip,0)*S.rmd_vip_seats_per_unit)
        FROM verein V JOIN stadion S ON S.id=V.stadion_id
        WHERE COALESCE(V.nationalteam,'0')='0' AND COALESCE(V.is_reserve,0)=0");
};
