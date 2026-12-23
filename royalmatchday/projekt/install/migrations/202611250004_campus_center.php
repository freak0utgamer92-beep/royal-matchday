<?php

return static function (DbConnection $db): void {
    $c = $db->connection;
    foreach ([
        "CREATE TABLE IF NOT EXISTS campus_v3_type (
            code VARCHAR(32) PRIMARY KEY, category VARCHAR(24) NOT NULL, label VARCHAR(100) NOT NULL,
            unlock_level TINYINT UNSIGNED NOT NULL DEFAULT 1, sort_order SMALLINT NOT NULL DEFAULT 0,
            active TINYINT NOT NULL DEFAULT 1, public TINYINT NOT NULL DEFAULT 1,
            infrastructure SMALLINT UNSIGNED NOT NULL DEFAULT 25, upkeep INT UNSIGNED NOT NULL DEFAULT 0,
            profile VARCHAR(16) NOT NULL DEFAULT 'infra', asset VARCHAR(180) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_category (
            code VARCHAR(24) PRIMARY KEY, label VARCHAR(100) NOT NULL, sort_order SMALLINT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_stage (
            building_id INT NOT NULL PRIMARY KEY, points INT UNSIGNED DEFAULT NULL, upkeep INT UNSIGNED DEFAULT NULL,
            asset VARCHAR(180) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_site (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, club_id INT NOT NULL, type VARCHAR(16) NOT NULL,
            name VARCHAR(90) NOT NULL, place VARCHAR(120) NOT NULL DEFAULT '', description VARCHAR(600) NOT NULL DEFAULT '',
            public TINYINT NOT NULL DEFAULT 1, admin_image VARCHAR(180) NOT NULL DEFAULT '',
            KEY campus_site_club (club_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, club_id INT NOT NULL, site_id INT UNSIGNED NOT NULL,
            title VARCHAR(90) NOT NULL, building_type VARCHAR(32) NOT NULL DEFAULT '', public TINYINT NOT NULL,
            cover TINYINT NOT NULL, crop_x TINYINT UNSIGNED NOT NULL, crop_y TINYINT UNSIGNED NOT NULL,
            image MEDIUMBLOB NOT NULL, thumb MEDIUMBLOB NOT NULL,
            FOREIGN KEY (site_id) REFERENCES campus_v3_site(id) ON DELETE CASCADE,
            KEY campus_media_club (club_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_assignment (
            club_id INT NOT NULL, type VARCHAR(32) NOT NULL, site_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (club_id,type), FOREIGN KEY (site_id) REFERENCES campus_v3_site(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, club_id INT NOT NULL, season_id INT NOT NULL DEFAULT 0,
            type VARCHAR(32) NOT NULL, event VARCHAR(24) NOT NULL, level SMALLINT NOT NULL DEFAULT 0,
            cost INT NOT NULL DEFAULT 0, happened INT UNSIGNED NOT NULL, points INT UNSIGNED NOT NULL DEFAULT 0,
            KEY campus_history_club (club_id,season_id,happened)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_order (
            club_id INT NOT NULL, building_id INT NOT NULL, cost INT UNSIGNED NOT NULL,
            batch CHAR(24) NOT NULL, PRIMARY KEY (club_id,building_id), KEY campus_order_batch (club_id,batch)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_condition (
            club_id INT NOT NULL, type VARCHAR(32) NOT NULL, last_service INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (club_id,type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS campus_v3_charge (
            club_id INT NOT NULL, season_id INT NOT NULL, building_type VARCHAR(32) NOT NULL,
            PRIMARY KEY (club_id,season_id,building_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "INSERT IGNORE INTO campus_v3_category VALUES
            ('sport','Training & Sport',10),('fans','Fans',20),('youth','Nachwuchs',30),
            ('club','Verein & Business',40),('special','Spezial',50),('stadium','Stadion',60)"
    ] as $query) $c->query($query);

    foreach (['allow_images','allow_upgrades'] as $flag) {
        $columns=$c->query("SHOW COLUMNS FROM campus_v3_type WHERE Field='$flag'");
        $present=$columns->num_rows>0;
        $columns->free();
        if (!$present) $c->query("ALTER TABLE campus_v3_type ADD COLUMN $flag TINYINT NOT NULL DEFAULT 1");
    }

    $types = [
        ['training','sport','Trainingszentrum',1,'infra',65,4500,1000000,3,'effect_training'],
        ['fitness','sport','Fitnesszentrum',2,'infra',35,3400,450000,4,'effect_training'],
        ['medicine','sport','Medizinzentrum',3,'infra',45,4700,600000,5,'effect_injury'],
        ['recovery','sport','Regenerationszentrum',2,'infra',30,3100,350000,3,'effect_training'],
        ['fanshop','fans','Fanshop',1,'business',40,4300,350000,3,''],
        ['catering','fans','Catering',2,'business',35,4200,450000,3,''],
        ['fanpark','fans','Fanpark',3,'fan',35,2600,500000,4,'effect_tickets'],
        ['museum','fans','Vereinsmuseum',4,'prestige',45,3700,700000,6,''],
        ['youth','youth','Jugendzentrum',1,'youth',40,3800,520000,4,'effect_youthscouting'],
        ['academy','youth','Akademie',3,'youth',60,5500,900000,6,'effect_youthscouting'],
        ['boarding','youth','Jugendinternat',4,'youth',45,4300,600000,6,'effect_youthscouting'],
        ['scouting','youth','Scoutingzentrum',2,'youth',35,4000,420000,4,'effect_youthscouting'],
        ['media','club','Medienzentrum',4,'prestige',35,3100,550000,5,''],
        ['hotel','club','Vereinshotel',5,'business',60,6500,1100000,7,''],
        ['office','club','Geschäftsstelle',1,'infra',40,3200,400000,3,''],
        ['sponsor','club','Sponsorenzentrum',4,'business',45,4300,650000,5,''],
        ['hall','special','Hall of Fame',6,'prestige',35,2800,800000,6,''],
        ['solar','special','Solaranlage',6,'infra',40,1800,1100000,7,''],
        ['esports','special','E-Sports-Center',5,'fan',40,4000,950000,6,'effect_tickets']
    ];
    $insert = $c->prepare('INSERT IGNORE INTO campus_v3_type (code,category,label,unlock_level,sort_order,infrastructure,upkeep,profile) VALUES(?,?,?,?,?,?,?,?)');
    $rows = $c->prepare('SELECT id,infra_level,description FROM stadiumbuilding WHERE infra_area=? ORDER BY infra_level DESC,id DESC');
    $definition = $c->prepare('INSERT INTO stadiumbuilding(name,description,required_building_id,costs,construction_time_days,premiumfee,effect_training,effect_youthscouting,effect_injury,effect_tickets,effect_fanpopularity,effect_income,infra_area,infra_level) VALUES(?,?,?,?,?,0,?,?,?,?,0,0,?,?)');
    foreach ($types as $sort => [$code,$category,$label,$unlock,$profile,$infra,$upkeep,$cost,$days,$effect]) {
        $insert->bind_param('sssiiiis',$code,$category,$label,$unlock,$sort,$infra,$upkeep,$profile);
        $insert->execute();
        $rows->bind_param('s',$code);
        $rows->execute();
        $latest = $rows->get_result()->fetch_assoc();
        // Preserve existing chains, including custom levels. Only new types get the default ten levels.
        if ($latest && (int)$latest['infra_level'] < 1) continue;
        $seeded = !$latest || str_starts_with((string)$latest['description'], 'Vereinsgelände 3.0');
        if (!$seeded) continue;
        $predecessor = $latest ? (int)$latest['id'] : null;
        for ($level = (int)($latest['infra_level'] ?? 0)+1; $level <= 10; $level++) {
            $name = $label . ' · Stufe ' . $level;
            $description = 'Vereinsgelände 3.0 · ' . $label;
            $fee = $cost * $level;
            $duration = $days + intdiv($level-1,2);
            $training = $effect === 'effect_training' ? min(5,$level) : 0;
            $youth = $effect === 'effect_youthscouting' ? min(3,(int)ceil($level/3)) : 0;
            $injury = $effect === 'effect_injury' ? min(2,(int)ceil($level/5)) : 0;
            $tickets = $effect === 'effect_tickets' ? min(4,$level) : 0;
            $definition->bind_param('ssiiiiiiisi',$name,$description,$predecessor,$fee,$duration,$training,$youth,$injury,$tickets,$code,$level);
            $definition->execute();
            $predecessor = $c->insert_id;
        }
    }
    $definition->close();
    $rows->close();
    $insert->close();
};
