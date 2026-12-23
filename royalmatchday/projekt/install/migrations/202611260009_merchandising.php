<?php

return static function (DbConnection $db): void {
    FanshopDataService::ensureMasterDataSchema($db);
    $c = $db->connection;
    if (!$c->query("SHOW COLUMNS FROM fanshop_inventory LIKE 'value_cents'")->fetch_assoc()) {
        $c->query('ALTER TABLE fanshop_inventory ADD value_cents BIGINT UNSIGNED NULL');
    }
    $c->query('UPDATE fanshop_inventory I LEFT JOIN fanshop_products P ON P.id=I.product_id
        LEFT JOIN fanshop_product L ON L.id=I.product_id
        SET I.value_cents=GREATEST(0,I.quantity)*ROUND(100*COALESCE(P.production_cost,L.production_cost,0))
        WHERE I.value_cents IS NULL');
    $c->query("CREATE TABLE IF NOT EXISTS fanshop_sale_event (
        club_id INT NOT NULL, channel VARCHAR(12) NOT NULL, event_id INT NOT NULL,
        season_id INT NOT NULL, booked_at INT NOT NULL,
        PRIMARY KEY(club_id,channel,event_id), KEY season_lookup(club_id,season_id,booked_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS fanshop_sale_line (
        club_id INT NOT NULL, channel VARCHAR(12) NOT NULL, event_id INT NOT NULL,
        product_id INT NOT NULL, player_id INT NOT NULL DEFAULT 0, quantity INT NOT NULL,
        revenue INT NOT NULL, cost_cents BIGINT NOT NULL,
        PRIMARY KEY(club_id,channel,event_id,product_id,player_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS fanshop_marketing_event (
        club_id INT NOT NULL, kind VARCHAR(15) NOT NULL, subject_id INT NOT NULL, event_id INT NOT NULL,
        PRIMARY KEY(club_id,kind,subject_id,event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS fanshop_verified_event (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, club_id INT NOT NULL, edition_id INT NOT NULL,
        occurred_at INT NOT NULL, source_label VARCHAR(180) NOT NULL,
        UNIQUE KEY official_source(club_id,edition_id,source_label), KEY event_lookup(club_id,edition_id,occurred_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS fanshop_club_policy (
        club_id INT NOT NULL PRIMARY KEY, season_budget INT UNSIGNED NOT NULL DEFAULT 0,
        modes JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$c->query("SHOW COLUMNS FROM club_fanshop_products LIKE 'popularity_since'")->fetch_assoc()) {
        $c->query('ALTER TABLE club_fanshop_products ADD popularity_since INT UNSIGNED NOT NULL DEFAULT 0');
    }
    $c->query('UPDATE club_fanshop_products SET popularity_since=' . getNowAsTimestamp() . ' WHERE popularity_since=0');
    $insert = $c->prepare("INSERT IGNORE INTO fanshop_products(category_id,name,description,image,unlock_fanshop_level,production_cost,
        production_time_hours,default_price,min_price,max_price,base_popularity,saturation_loss_per_month,storage_size,sort_order,is_active)
        SELECT id,?,'','',?,?,?,?,?,?,100,?,1,?,1 FROM fanshop_product_categories WHERE name=?");
    foreach ([
        ['Schlüsselanhänger','Kleinteile',2,2,6,7,11], ['Vereinsfahne','Fanartikel',3,6,10,18,13],
        ['Wimpel','Fanartikel',4,4,8,12,13], ['Kindertrikot','Trikots',6,12,16,45,17],
        ['Trainingsshirt','Kleidung',7,14,16,40,17], ['Hoodie','Kleidung',7,20,20,55,17],
        ['Vereinsmaskottchen','Fanartikel',9,8,12,25,23], ['Drittes Trikot','Trikots',10,20,20,80,25],
        ['Trainingsjacke','Kleidung',11,25,24,65,25], ['Modellstadion','Premium',14,30,36,85,27],
        ['Vereinschronik','Premium',16,15,24,45,31]
    ] as [$name,$category,$level,$cost,$hours,$price,$sort]) {
        $insert->execute([$name,$level,$cost,$hours,$price,round($price*.65,2),round($price*1.75,2),$category==='Trikots'?2.5:1.5,$sort,$category]);
    }
    $insert->close();
    $insert = $c->prepare("INSERT IGNORE INTO fanshop_collections(name,type,unlock_fanshop_level,cost,duration_days,
        popularity_reset,sales_bonus_percent,affected_category_id,is_active)
        VALUES (?,'Aktion',?,?,?,?,?,(SELECT id FROM fanshop_product_categories WHERE name=?),1)");
    foreach ([
        ['Winterkollektion',3,200000,30,0,15,'Kleidung'], ['Sommerkollektion',3,200000,30,0,15,'Kleidung'],
        ['International Collection',10,800000,45,0,15,'Trikots'], ['Familienkollektion',4,300000,30,0,10,'Fanartikel'],
        ['Trainingskollektion',7,300000,30,0,12,'Kleidung']
    ] as $row) $insert->execute($row);
    $insert->close();
    $insert = $c->prepare("INSERT IGNORE INTO fanshop_special_editions
        (name,unlock_fanshop_level,cost,product_name,duration_days,demand_bonus_percent,is_active) VALUES (?,?,?,?,?,?,1)");
    foreach ([
        ['Abschiedsedition',8,200000,'Abschiedsschal',21,20],
        ['Stadioneröffnung',5,150000,'Eröffnungsschal',21,20],
        ['Vereinslegende',15,400000,'Legenden-Shirt',30,30]
    ] as $row) $insert->execute($row);
    $insert->close();
    $c->query("INSERT IGNORE INTO fanshop_products(category_id,name,description,image,unlock_fanshop_level,production_cost,
        production_time_hours,default_price,min_price,max_price,base_popularity,saturation_loss_per_month,storage_size,is_special_product,sort_order,is_active)
        SELECT C.id,E.product_name,E.name,'',E.unlock_fanshop_level,
        CASE WHEN E.product_name LIKE '%schal%' THEN 8 WHEN E.product_name LIKE '%box%' THEN 26 ELSE 16.50 END,
        18,42,24,75,100,6,1,1,100+E.id,1
        FROM fanshop_special_editions E JOIN fanshop_product_categories C ON C.name='Sonderedition'");
};

