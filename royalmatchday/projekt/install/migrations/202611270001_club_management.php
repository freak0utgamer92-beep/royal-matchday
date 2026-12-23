<?php

return static function (DbConnection $db): void {
    foreach ([
        "CREATE TABLE IF NOT EXISTS club_management_event (
            club_id INT NOT NULL,event_ref VARCHAR(115) NOT NULL,kind VARCHAR(32) NOT NULL,
            happened_at INT NOT NULL,expires_at INT NOT NULL,impact JSON NOT NULL,
            PRIMARY KEY(club_id,event_ref),KEY club_window(club_id,expires_at,happened_at)
        )",
        "CREATE TABLE IF NOT EXISTS staff_employment_station (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,staff_id INT NOT NULL,club_id INT NOT NULL,
            club_name VARCHAR(120) NOT NULL,crest VARCHAR(255) NOT NULL DEFAULT '',position VARCHAR(64) NOT NULL,
            started_at INT NULL,start_season INT NULL,observed_at INT NOT NULL,ended_at INT NULL,end_season INT NULL,
            salary INT NOT NULL,seasons_served SMALLINT NOT NULL DEFAULT 0,entry_quality SMALLINT NULL,exit_quality SMALLINT NULL,
            end_reason VARCHAR(25) NULL, active_staff INT GENERATED ALWAYS AS (IF(ended_at IS NULL,staff_id,NULL)) STORED,
            UNIQUE KEY one_active_staff(active_staff), KEY history(staff_id,id)
        )",
        "CREATE TABLE IF NOT EXISTS staff_employment_renewal (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,station_id INT NOT NULL,renewed_at INT NOT NULL,
            season_id INT NOT NULL,salary INT NOT NULL,additional_seasons SMALLINT NOT NULL,KEY station(station_id,id)
        )",
        "CREATE TABLE IF NOT EXISTS office_club_visit (
            club_id INT NOT NULL,user_id INT NOT NULL,last_seen INT NOT NULL,
            PRIMARY KEY(club_id,user_id)
        )",
        "CREATE TABLE IF NOT EXISTS club_board_manager (
            club_id INT PRIMARY KEY,user_id INT NOT NULL,took_over INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_board_policy (
            club_id INT PRIMARY KEY,philosophy VARCHAR(20) NOT NULL,changed_at INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_board_season_target (
            club_id INT NOT NULL,season_id INT NOT NULL,philosophy VARCHAR(20) NOT NULL,targets JSON NOT NULL,
            PRIMARY KEY(club_id,season_id)
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_automation_limits (
            club_id INT PRIMARY KEY,order_limit INT NOT NULL,utilization SMALLINT NOT NULL,margin SMALLINT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS sponsor_market_scope (
            sponsor_id INT PRIMARY KEY,scope VARCHAR(16) NOT NULL,targets JSON NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_sponsor_event_terms (
            contract_id INT PRIMARY KEY,max_amount INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_sponsor_outfitter_terms (
            contract_id INT PRIMARY KEY,discount_pct SMALLINT NOT NULL,sales_pct SMALLINT NOT NULL,
            marketing_grant INT NOT NULL,min_units INT NOT NULL,exclusive_edition TINYINT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_outfitter_season (
            contract_id INT NOT NULL,season_id INT NOT NULL,units INT NOT NULL DEFAULT 0,grant_paid TINYINT NOT NULL DEFAULT 0,
            PRIMARY KEY(contract_id,season_id)
        )",
        "CREATE TABLE IF NOT EXISTS club_sponsor_league_terms (
            contract_id INT PRIMARY KEY,promotion_pct SMALLINT NOT NULL,relegation_pct SMALLINT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_sponsor_event_grant (
            contract_id INT NOT NULL,season_id INT NOT NULL,action_id INT NOT NULL,amount INT NOT NULL,
            PRIMARY KEY(contract_id,season_id),UNIQUE KEY by_event(action_id)
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_inventory_season (
            club_id INT PRIMARY KEY,season_id INT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_prior_stock (
            club_id INT NOT NULL,product_id INT NOT NULL,quantity INT NOT NULL,value_cents BIGINT NOT NULL,
            discount SMALLINT NOT NULL DEFAULT 0,PRIMARY KEY(club_id,product_id)
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_player_order (
            production_id INT PRIMARY KEY,player_id INT NOT NULL,player_name VARCHAR(180) NOT NULL,popularity SMALLINT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_player_stock (
            club_id INT NOT NULL,product_id INT NOT NULL,player_id INT NOT NULL,player_name VARCHAR(180) NOT NULL,
            popularity SMALLINT NOT NULL,quantity INT NOT NULL,value_cents BIGINT NOT NULL,PRIMARY KEY(club_id,product_id,player_id)
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_preorder (
            production_id INT PRIMARY KEY,club_id INT NOT NULL,quantity INT NOT NULL,price INT NOT NULL,
            opened_at INT NOT NULL,fulfilled_at INT NULL,sold INT NOT NULL DEFAULT 0,KEY by_club(club_id,fulfilled_at)
        )",
        "CREATE TABLE IF NOT EXISTS club_shop_international (
            club_id INT PRIMARY KEY,active TINYINT NOT NULL,paid_season INT NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS club_management_training_plan (
            proposal_id INT PRIMARY KEY,plan JSON NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS club_management_proposal (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,club_id INT NOT NULL,manager_id INT NOT NULL,staff_id INT NOT NULL,
            kind VARCHAR(24) NOT NULL,subject_id INT NOT NULL,quantity INT NOT NULL,cost INT NOT NULL,
            created_at INT NOT NULL,expires_at INT NOT NULL,status VARCHAR(16) NOT NULL DEFAULT 'pending',
            open_flag INT GENERATED ALWAYS AS (IF(status='pending',subject_id,NULL)) STORED,
            UNIQUE KEY one_open(club_id,kind,open_flag),KEY club_status(club_id,status,expires_at)
        )"
    ] as $sql) $db->connection->query($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    if (FanCenterDashboard::hasTable($db,'fanshop_special_editions') && FanCenterDashboard::hasTable($db,'fanshop_products')) {
        $insert=$db->connection->prepare("INSERT IGNORE INTO fanshop_collections
            (name,type,unlock_fanshop_level,cost,duration_days,popularity_reset,sales_bonus_percent,affected_category_id,is_active)
            VALUES (?,'Aktion',3,?,?,0,?,(SELECT id FROM fanshop_product_categories WHERE name=?),1)");
        foreach ([
            ['Weihnachtsaktion',9000,21,14,'Accessoires'],['Saisoneröffnung',14000,14,14,'Trikots'],
            ['Derby-Aktion',12000,7,18,'Fanartikel'],['Saisonabschluss',8500,14,12,'Trikots'],
            ['Vereinsjubiläum',19000,30,20,'Premium'],
        ] as $campaign) $insert->execute($campaign);
        $insert->close();
        $insert=$db->connection->prepare("INSERT IGNORE INTO fanshop_products (category_id,name,description,image,unlock_fanshop_level,production_cost,
            production_time_hours,default_price,min_price,max_price,base_popularity,saturation_loss_per_month,storage_size,is_player_product,sort_order,is_active)
            SELECT C.id,?,'Personalisierter Fanartikel','',?,?,?,?,?,?,100,3,1,1,210,1 FROM fanshop_product_categories C WHERE C.name='Spielerartikel'");
        foreach ([
            ['Spielertrikot',5,19,18,75,40,150],['Spielerschal',8,9,14,29,15,55],
            ['Signiertes Spielertrikot',15,40,32,129,75,250],
        ] as $product) $insert->execute($product);
        $insert->close();
        $db->connection->query("INSERT IGNORE INTO fanshop_special_editions
            (name,unlock_fanshop_level,cost,product_name,duration_days,demand_bonus_percent,is_active)
            VALUES ('Ausrüster-Sonderedition',8,45000,'Ausrüstertrikot',28,18,1)");
        $db->connection->query("INSERT IGNORE INTO fanshop_products (category_id,name,description,image,unlock_fanshop_level,production_cost,
            production_time_hours,default_price,min_price,max_price,base_popularity,saturation_loss_per_month,storage_size,is_special_product,sort_order,is_active)
            SELECT C.id,'Ausrüstertrikot','Exklusives Trikot aus einer Ausrüsterpartnerschaft','',8,24,16,85,55,145,100,4,1,1,200,1
            FROM fanshop_product_categories C WHERE C.name='Sonderedition'");
    }
    if (FanCenterDashboard::hasTable($db,'fanshop_inventory')) {
        $db->connection->query("INSERT IGNORE INTO club_shop_inventory_season (club_id,season_id)
            SELECT I.verein_id,MAX(S.id) FROM fanshop_inventory I
            JOIN verein V ON V.id=I.verein_id JOIN saison S ON S.liga_id=V.liga_id AND S.beendet='0'
            GROUP BY I.verein_id");
    }
    if (FanCenterDashboard::hasTable($db,'staff_center_task')) {
        $db->connection->query("UPDATE staff_center_task SET mode='recommend' WHERE task='sponsor_sign' AND mode='auto'");
    }
    if (FanCenterDashboard::hasTable($db,'staff_member')) {
        ClubManagementService::query($db,"INSERT IGNORE INTO staff_employment_station
            (staff_id,club_id,club_name,crest,position,observed_at,salary)
            SELECT P.id,V.id,V.name,COALESCE(V.bild,''),P.position,?,COALESCE(P.contract_salary_season,0)
            FROM staff_member P JOIN verein V ON V.id=P.team_id
            WHERE P.status='active' AND P.contract_seasons_remaining>0",[getNowAsTimestamp()]);
    }
};
