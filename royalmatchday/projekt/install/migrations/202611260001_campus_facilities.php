<?php

return static function (DbConnection $db): void {
    $c=$db->connection;
    $c->query("CREATE TABLE IF NOT EXISTS campus_facility_rule (
        building_id INT PRIMARY KEY, title VARCHAR(100) NOT NULL, cost INT UNSIGNED NOT NULL,
        days SMALLINT UNSIGNED NOT NULL, capacity INT UNSIGNED NOT NULL, demand SMALLINT UNSIGNED NOT NULL,
        variable_cost SMALLINT UNSIGNED NOT NULL, price SMALLINT UNSIGNED NOT NULL,
        effects JSON NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS campus_facility_preferences (
        club_id INT NOT NULL, type VARCHAR(32) NOT NULL, settings JSON NOT NULL,
        PRIMARY KEY (club_id,type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS campus_facility_synergy (
        source VARCHAR(32) NOT NULL, target VARCHAR(32) NOT NULL, effect VARCHAR(24) NOT NULL,
        value SMALLINT UNSIGNED NOT NULL, enabled TINYINT NOT NULL DEFAULT 1,
        PRIMARY KEY (source,target,effect)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS campus_facility_event (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, club_id INT NOT NULL, type VARCHAR(32) NOT NULL,
        event_on DATE NOT NULL, due_at INT UNSIGNED NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'planned',
        used INT UNSIGNED NOT NULL DEFAULT 0, revenue INT UNSIGNED NOT NULL DEFAULT 0, costs INT UNSIGNED NOT NULL DEFAULT 0,
        hotel_rooms INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY club_offday(club_id,event_on), KEY due_facility_event(status,due_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS campus_facility_settled (
        club_id INT NOT NULL, match_id INT NOT NULL, PRIMARY KEY(club_id,match_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS campus_facility_usage (
        club_id INT NOT NULL, match_id INT NOT NULL, type VARCHAR(32) NOT NULL, season_id INT NOT NULL,
        used INT UNSIGNED NOT NULL, capacity INT UNSIGNED NOT NULL,
        PRIMARY KEY(club_id,match_id,type), KEY club_facility_season(club_id,season_id,type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $categories=['stadium'=>'Stadion','fans'=>'Fans & Erlebnis','traffic'=>'Verkehr & Anreise',
        'youth'=>'Nachwuchs','sport'=>'Sport & Gesundheit','club'=>'Verein & Business','special'=>'Spezial & Nachhaltigkeit'];
    $durations=[[1,2,3,5,7],[3,5,7,10,14],[5,8,12,18,25],[7,12,18,25,35]];
    $points=[10,25,45,70,100];
    // Code, name, unlock, profile, construction costs (thousand euros), duration class.
    $catalog=[
        'stadium'=>[
            ['floodlight','Flutlicht',2,'infra',[40,80,150,250,400],1],
            ['videowall','Videowand',3,'fan',[50,100,200,350,550],1],
            ['security','Sicherheitszentrum',3,'fan',[25,60,120,200,350],0],
            ['undersoil','Rasenheizung',8,'infra',[100,150,220,300,450],2],
            ['sanitary','Sanitäranlagen',2,'fan',[20,45,90,150,250],0],
            ['stadium_wifi','Stadion-WLAN',11,'fan',[15,40,80,150,250],0],
            ['hospitality','Hospitality-Bereich',12,'business',[100,250,450,700,1000],2],
            ['accessibility','Barrierefreiheit',2,'fan',[20,40,80,120,200],0],
        ],
        'fans'=>[
            ['fanshop','Fanshop',1,'business',[25,60,120,250,450],0],
            ['catering','Catering',1,'business',[15,40,90,180,350],0],
            ['fanpark','Fanpark',4,'fan',[30,75,150,300,500],1],
            ['restaurant','Vereinsrestaurant',9,'business',[50,100,200,350,600],1],
            ['museum','Vereinsmuseum',11,'prestige',[40,100,200,400,750],1],
            ['tours','Stadiontouren',10,'fan',[10,25,50,100,180],0],
            ['family','Familienbereich',10,'fan',[15,35,75,120,200],0],
        ],
        'traffic'=>[
            ['parking','Parkplatz',1,'infra',[20,45,90,180,300],0],
            ['garage','Parkhaus',6,'infra',[150,250,450,750,1200],2],
            ['shuttle','Shuttle-Service',6,'fan',[15,30,60,100,180],0],
            ['transit','ÖPNV-Anbindung',6,'sustainability',[25,50,100,200,350],1],
            ['bicycle','Fahrradparkplätze',2,'sustainability',[5,10,20,40,75],0],
            ['bus','Busparkplatz',6,'infra',[10,25,50,80,150],0],
        ],
        'youth'=>[
            ['youth','Jugendzentrum',3,'youth',[50,120,250,450,750],1],
            ['academy','Jugendakademie',5,'youth',[100,200,400,750,1200],2],
            ['boarding','Jugendinternat',8,'youth',[75,150,300,550,900],1],
            ['scouting','Scoutingzentrum',6,'youth',[40,90,180,350,600],1],
            ['education','Jugendbildungszentrum',14,'youth',[25,60,120,220,400],1],
        ],
        'sport'=>[
            ['training','Trainingszentrum',1,'infra',[60,150,300,600,1000],1],
            ['fitness','Fitnesszentrum',4,'infra',[30,75,150,280,450],1],
            ['medicine','Medizinisches Zentrum',5,'infra',[50,120,250,450,750],1],
            ['rehab','Rehazentrum',10,'infra',[40,90,180,350,600],1],
            ['recovery','Regenerationszentrum',7,'infra',[25,60,120,220,400],1],
            ['analysis','Analysezentrum',13,'infra',[20,50,100,200,350],1],
            ['indoor','Trainingshalle',12,'infra',[80,180,350,600,900],2],
        ],
        'club'=>[
            ['office','Geschäftsstelle',1,'business',[40,100,200,400,650],1],
            ['media','Medienzentrum',7,'prestige',[30,75,150,300,500],1],
            ['sponsor','Sponsorenzentrum',9,'business',[50,120,250,450,750],1],
            ['hotel','Vereinshotel',15,'business',[150,300,600,1000,1500],3],
            ['conference','Konferenzzentrum',16,'business',[75,150,300,500,850],2],
            ['warehouse','Merchandising-Lager',4,'business',[20,50,100,180,300],0],
            ['ticketservice','Ticketservice-Zentrum',4,'fan',[15,35,75,140,250],0],
        ],
        'special'=>[
            ['hall','Hall of Fame',15,'prestige',[25,60,120,250,400],1],
            ['solar','Solaranlage',11,'sustainability',[50,120,250,450,750],2],
            ['rainwater','Regenwasseranlage',14,'sustainability',[20,50,100,180,300],1],
            ['esports','E-Sports-Center',13,'prestige',[50,100,200,350,600],1],
            ['battery','Energiespeicher',16,'sustainability',[40,90,180,300,500],2],
            ['events','Veranstaltungszentrum',17,'business',[80,180,350,600,1000],2],
        ],
    ];
    // Demand and variable costs are in basis points. Capacity is per home match, except room and boarding stock.
    $commercial=[
        'fanshop'=>[[60,160,450,900,1800],[500,500,600,700,800],6500,24,[2,9,20,42,78]],
        'catering'=>[[450,1800,8000,10000,14000],[1500,2200,3000,3800,4500],[6500,6500,7300,7800,8200],6,[3,8,18,35,60]],
        'fanpark'=>[[80,220,550,1000,2200],[240,330,420,510,600],7200,9,[6,14,32,65,100]],
        'restaurant'=>[[25,55,110,220,450],[170,210,250,300,350],7200,23,[8,18,35,65,105]],
        'museum'=>[[25,70,180,360,700],[160,210,270,320,380],5100,9,[7,17,35,62,105]],
        'tours'=>[[15,35,80,160,350],[100,120,150,190,230],5800,8,[3,7,16,30,52]],
        'parking'=>[[100,250,500,1000,2000],[1750,1750,1750,1750,1750],1500,4,[3,6,14,28,50]],
        'garage'=>[[300,600,1200,2400,4000],[1750,1750,1750,1750,1750],1800,6,[12,25,45,80,130]],
        'shuttle'=>[[90,240,520,1000,2000],[500,500,500,500,500],0,0,[8,17,36,65,105]],
        'hotel'=>[[10,20,40,70,100],[32,40,48,56,64],6000,85,[15,30,60,100,160]],
        'conference'=>[[15,35,80,160,320],[25,35,45,55,65],6500,55,[12,26,54,96,160]],
        'events'=>[[100,250,500,950,1600],[45,55,65,75,85],6900,20,[15,35,65,105,175]],
        'boarding'=>[[8,16,32,48,64],[0,0,0,0,0],0,1400,[12,25,50,80,120]],
        'youth'=>[[6,10,14,19,25],[0,0,0,0,0],0,0,[8,18,34,62,100]],
        'sanitary'=>[[900,3500,9000,24000,55000],[0,0,0,0,0],0,0,[3,7,16,25,42]],
        'bicycle'=>[[40,100,250,600,1100],[0,0,0,0,0],0,0,[1,3,5,8,15]],
        'bus'=>[[4,8,16,30,50],[0,0,0,0,0],0,0,[2,5,10,18,32]],
    ];
    $effects=[
        'floodlight'=>['power'=>[100,200,300,400,500]],
        'videowall'=>['ads'=>[50,100,150,200,300],'power'=>[100,200,300,400,500]],
        'security'=>['ticket'=>[20,35,50,65,80]],
        'undersoil'=>['power'=>[500,600,700,800,900],'frost'=>[700,1400,2100,2800,3500]],
        'sanitary'=>['ticket'=>[15,25,40,60,80],'water'=>[900,1000,1100,1200,1300]],
        'stadium_wifi'=>['ads'=>[15,25,40,60,100]],
        'hospitality'=>['vip'=>[60,120,200,275,350]],
        'accessibility'=>['ticket'=>[15,30,50,70,90]],
        'fanpark'=>['fan'=>[30,60,90,120,150],'ticket'=>[15,32,50,68,85]],
        'family'=>['ticket'=>[25,45,65,85,105]],
        'parking'=>['ticket'=>[15,30,50,65,80]],
        'garage'=>['ticket'=>[60,150,185,220,250]],
        'shuttle'=>['ticket'=>[20,40,60,80,100]],
        'transit'=>['ticket'=>[40,65,90,120,150]],
        'bicycle'=>['ticket'=>[10,20,30,40,50]],
        'bus'=>['ticket'=>[10,20,30,40,50]],
        'youth'=>['youth'=>[20,35,60,85,100]],
        'academy'=>['youth'=>[35,65,100,150,200]],
        'scouting'=>['youth'=>[60,110,180,260,350]],
        'education'=>['youth'=>[35,55,75,100,130]],
        'training'=>['training'=>[100,200,300,400,500],'water'=>[600,700,800,1000,1200]],
        'fitness'=>['fitness'=>[100,200,400,600,800]],
        'medicine'=>['risk'=>[100,200,400,600,800]],
        'rehab'=>['rehab'=>[200,400,600,800,1000]],
        'recovery'=>['recovery'=>[200,400,600,800,1000]],
        'analysis'=>['analysis'=>[200,400,600,800,1000]],
        'indoor'=>['weather'=>[500,1000,1500,2000,2500]],
        'office'=>['admin'=>[30,60,90,120,150]],
        'media'=>['sponsor'=>[20,45,75,115,150]],
        'sponsor'=>['sponsor'=>[75,150,255,375,500]],
        'warehouse'=>['logistics'=>[75,150,250,375,500]],
        'ticketservice'=>['ticket'=>[15,30,50,80,110]],
        'hall'=>['fan'=>[15,30,45,65,85]],
        'solar'=>['electricity'=>[500,1000,1500,2000,2500]],
        'rainwater'=>['water_savings'=>[500,1000,1500,2000,2500]],
        'esports'=>['sponsor'=>[15,30,50,75,100],'fan'=>[35,70,110,150,190]],
    ];
    $fixed=['videowall'=>[4,8,15,25,40],'medicine'=>[7,17,36,70,120]];
    $titles=['videowall'=>['Einfache Anzeigetafel','Digitale Anzeigetafel','LED-Videowand','HD-Großbildschirm','Premium-Multimedia-System'],
        'catering'=>['Verkaufsstände','Imbissbereiche','Gastronomie-Netz','Food-Court','Premium-Catering']];
    $synergies=[
        ['fanpark','catering','demand',500],['fanpark','fanshop','demand',500],
        ['garage','stadium','ticket',50],['vip','hospitality','vip',800],
        ['conference','hotel','demand',800],['media','sponsor','sponsor',300],
        ['hall','museum','demand',500],['scouting','boarding','youth',175],
        ['medicine','rehab','rehab',300],['fitness','recovery','recovery',350],
        ['battery','solar','electricity',1000],['training','rainwater','water_savings',300],
        ['tours','museum','demand',250],['museum','tours','demand',250],
    ];
    $c->begin_transaction();
    try {
        $c->query("UPDATE stadiumbuilding SET infra_area='garage' WHERE infra_area='parking' AND infra_level>5
            AND name IN ('Parkhaus','Grosses Parkhaus','Großes Parkhaus','Mobilitaetszentrum','Mobilitätszentrum')");
        $categoryStmt=$c->prepare('INSERT INTO campus_v3_category (code,label,sort_order) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE label=VALUES(label),sort_order=VALUES(sort_order)');
        $typeStmt=$c->prepare('INSERT INTO campus_v3_type (code,category,label,unlock_level,sort_order,profile) VALUES(?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE category=VALUES(category),label=VALUES(label),unlock_level=VALUES(unlock_level),sort_order=VALUES(sort_order),profile=VALUES(profile)');
        $lookup=$c->prepare('SELECT id,infra_level FROM stadiumbuilding WHERE infra_area=? ORDER BY id');
        $definition=$c->prepare('INSERT INTO stadiumbuilding (name,description,required_building_id,costs,construction_time_days,
            premiumfee,effect_training,effect_youthscouting,effect_injury,effect_tickets,effect_fanpopularity,effect_income,infra_area,infra_level)
            VALUES(?,?,?,?,?,0,0,0,0,0,0,0,?,?)');
        $rules=$c->prepare('INSERT IGNORE INTO campus_facility_rule VALUES(?,?,?,?,?,?,?,?,?)');
        $stage=$c->prepare('INSERT INTO campus_v3_stage (building_id,points,upkeep) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE points=COALESCE(points,VALUES(points)),upkeep=COALESCE(upkeep,VALUES(upkeep))');
        $sort=0;
        foreach ($catalog as $category=>$facilities) {
            $categoryStmt->bind_param('ssi',$category,$categories[$category],$sort);
            $categoryStmt->execute();
            foreach ($facilities as [$code,$label,$unlock,$profile,$costs,$size]) {
                $typeStmt->bind_param('sssiis',$code,$category,$label,$unlock,$sort,$profile);
                $typeStmt->execute();
                $sort++;
                $lookup->bind_param('s',$code);
                $lookup->execute();
                $existing=[];
                foreach ($lookup->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $existing[(int)$row['infra_level']][]=(int)$row['id'];
                $prior=null;
                for ($i=0;$i<5;$i++) {
                    $level=$i+1;
                    $cost=$costs[$i]*1000;
                    $days=$code==='catering' && $level===3 ? 7 : $durations[$size][$i];
                    $title=$titles[$code][$i] ?? $label.' · Stufe '.$level;
                    if (empty($existing[$level])) {
                        $definition->bind_param('ssiiisi',$title,$label,$prior,$cost,$days,$code,$level);
                        $definition->execute();
                        $existing[$level]=[$c->insert_id];
                    }
                    $prior=$existing[$level][0];
                }
                foreach ($existing as $level=>$ids) {
                    $i=max(0,min(4,$level-1));
                    $capacity=$commercial[$code][0][$i] ?? 0;
                    $demand=$commercial[$code][1][$i] ?? 0;
                    $variable=$commercial[$code][2] ?? 0;
                    if (is_array($variable)) $variable=$variable[$i];
                    $price=$commercial[$code][3] ?? 0;
                    $upkeep=1000*($commercial[$code][4][$i] ?? $fixed[$code][$i] ?? max(1,(int)round($costs[$i]*0.14)));
                    $cost=$costs[$i]*1000;
                    $days=$code==='catering' && $i===2 ? 7 : $durations[$size][$i];
                    $title=$titles[$code][$i] ?? $label.' · Stufe '.$level;
                    $values=[];
                    foreach ($effects[$code] ?? [] as $effect=>$curve) $values[$effect]=$curve[$i];
                    $json=json_encode((object)$values,JSON_THROW_ON_ERROR);
                    foreach ($ids as $id) {
                        $rules->bind_param('isiiiiiis',$id,$title,$cost,$days,$capacity,$demand,$variable,$price,$json);
                        $rules->execute();
                        $stage->bind_param('iii',$id,$points[$i],$upkeep);
                        $stage->execute();
                    }
                }
            }
        }
        // Import previously upgraded standalone video walls without touching any owned facility row.
        $c->query("INSERT IGNORE INTO buildings_of_team (team_id,building_id,construction_deadline,construction_started,completion_notified)
            SELECT V.id,B.id,1,0,1 FROM verein V JOIN stadion S ON S.id=V.stadion_id
            JOIN stadiumbuilding B ON B.infra_area='videowall' AND B.infra_level BETWEEN 1 AND LEAST(5,S.level_videowall)
            JOIN campus_facility_rule R ON R.building_id=B.id
            LEFT JOIN (SELECT DISTINCT T.team_id FROM buildings_of_team T JOIN stadiumbuilding D ON D.id=T.building_id
                WHERE D.infra_area='videowall') Owned ON Owned.team_id=V.id
            WHERE Owned.team_id IS NULL AND S.level_videowall>1 AND V.status=1 AND COALESCE(V.is_reserve,0)=0 AND V.nationalteam='0'");
        $synergy=$c->prepare('INSERT IGNORE INTO campus_facility_synergy(source,target,effect,value) VALUES(?,?,?,?)');
        foreach ($synergies as [$source,$target,$effect,$value]) {
            $synergy->bind_param('sssi',$source,$target,$effect,$value);
            $synergy->execute();
        }
        $c->commit();
    } catch (Throwable $error) {
        $c->rollback();
        throw $error;
    }
};
