<?php

return static function (DbConnection $db): void {
    FanEcosystemService::ensureSchema($db);
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_settings (
        setting VARCHAR(48) PRIMARY KEY, value DECIMAL(12,3) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_actions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        club_id INT NOT NULL, season_id INT NOT NULL, code VARCHAR(32) NOT NULL,
        player_id INT NOT NULL DEFAULT 0, country VARCHAR(80) NOT NULL DEFAULT '',
        status VARCHAR(12) NOT NULL, cost INT NOT NULL, created_at INT NOT NULL, due_at INT NOT NULL DEFAULT 0,
        completed_at INT NOT NULL DEFAULT 0, mood_delta SMALLINT NOT NULL DEFAULT 0, fan_delta INT NOT NULL DEFAULT 0,
        bonus SMALLINT NOT NULL DEFAULT 0, bonus_until INT NOT NULL DEFAULT 0, source VARCHAR(12) NOT NULL,
        KEY queue (status,due_at), KEY club_actions (club_id,season_id,code,created_at), KEY club_effects (club_id,bonus_until)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_club (
        club_id INT PRIMARY KEY, binding SMALLINT NOT NULL, reach SMALLINT NOT NULL DEFAULT 0, updated_at INT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_network (
        club_id INT NOT NULL, country VARCHAR(80) NOT NULL, interest INT NOT NULL DEFAULT 0,
        PRIMARY KEY (club_id,country)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_seasons (
        club_id INT NOT NULL, season_id INT NOT NULL, target_rank SMALLINT NOT NULL,
        fans_open INT NOT NULL, fans_latest INT NOT NULL, mood_latest SMALLINT NOT NULL,
        mood_min SMALLINT NOT NULL, mood_max SMALLINT NOT NULL, mood_sum BIGINT NOT NULL, observations INT NOT NULL,
        binding SMALLINT NOT NULL, reach SMALLINT NOT NULL, groups_open JSON NOT NULL, groups_latest JSON NOT NULL, network JSON NOT NULL,
        updated_at INT NOT NULL,
        PRIMARY KEY (club_id,season_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_automation (
        club_id INT PRIMARY KEY, last_check INT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS fan_center_match_events (
        match_id INT NOT NULL, club_id INT NOT NULL, PRIMARY KEY (match_id,club_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if (FanCenterDashboard::hasTable($db,'frontend_nav_item')) {
        $db->connection->query("UPDATE frontend_nav_item SET label_override='Fan-Zentrale'
            WHERE item_type='page' AND page_id='fan-ecosystem' AND label_override='Fanbasis'");
    }
    JobConfigFileService::registerJob(BASE_FOLDER.'/admin/config/jobs.xml','fancenter',[
        'name'=>'Process fan events and delegations','name_de'=>'Fanaktionen und Delegation verarbeiten',
        'class'=>'ProcessFanCenterJob','interval'=>'5','last_ping'=>'','stop'=>'0','error'=>'','inittime'=>'0',
    ]);
    if (!FanCenterDashboard::hasTable($db,'campus_facility_rule')
        || !FanCenterDashboard::hasTable($db,'campus_v3_stage')) return;
    FanCenterService::atomic($db,static function () use ($db) {
        $types=[
            'fan_center'=>['Fan-Zentrum','Anlaufstelle für Fanclubs und Fanbeauftragte.','img/campus-center/fans.webp',4,[150000,330000,600000],[6500,14500,28000]],
            'fan_mile'=>['Fanmeile','Platz für Familienangebote und Veranstaltungen vor Heimspielen.','img/campus-center/fanpark.webp',7,[250000,480000,900000],[9000,19000,36000]],
        ];
        foreach ($types as $code=>[$label,$description,$picture,$unlock,$costs,$upkeep]) {
            FanCenterService::query($db,"INSERT IGNORE INTO campus_v3_type
                (code,category,label,unlock_level,sort_order,profile,asset) VALUES (?,'fans',?,?,70,'fan',?)",
                [$code,$label,$unlock,$picture]);
            $parent=null;
            foreach ($costs as $index=>$cost) {
                $level=$index+1;
                $days=4+$index*3;
                $name=$label.' · Stufe '.$level;
                $row=FanCenterService::query($db,'SELECT id FROM stadiumbuilding WHERE infra_area=? AND infra_level=? ORDER BY id LIMIT 1',[$code,$level])[0]??[];
                if (!$row) {
                    FanCenterService::query($db,'INSERT INTO stadiumbuilding (name,description,required_building_id,costs,
                        construction_time_days,premiumfee,effect_training,effect_youthscouting,effect_injury,effect_tickets,
                        effect_fanpopularity,effect_income,infra_area,infra_level) VALUES (?,?,?,?,?,0,0,0,0,0,0,0,?,?)',
                        [$name,$description,$parent,$cost,$days,$code,$level]);
                }
                $parent=(int)($row['id']??$db->connection->insert_id);
                FanCenterService::query($db,'INSERT IGNORE INTO campus_v3_stage (building_id,points,upkeep,asset) VALUES (?,?,?,?)',
                    [$parent,12*$level,$upkeep[$index],$picture]);
                $effects=json_encode(['fan'=>25*$level],JSON_THROW_ON_ERROR);
                FanCenterService::query($db,'INSERT IGNORE INTO campus_facility_rule VALUES (?,?,?,?,0,0,0,0,?)',
                    [$parent,$name,$cost,$days,$effects]);
            }
        }
        FanCenterService::query($db,"INSERT IGNORE INTO campus_facility_synergy (source,target,effect,value) VALUES
            ('fan_mile','catering','demand',400),('fan_mile','fanshop','demand',350)");
    });
};

