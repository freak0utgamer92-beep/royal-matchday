<?php

final class FanCenterService {
    public const MIGRATION = '202611260011';
    public const GROUPS = [
        'hardcore'=>['Hardcore-Fans','Tradition, Derbys und Stehplätze',94,76,13,'#2564ca'],
        'core'=>['Stammfans','Dauerkarten und Identifikation',86,72,17,'#11905a'],
        'family'=>['Familien-Fans','Familienangebote und Sicherheit',68,60,30,'#5688c3'],
        'fairweather'=>['Erfolgsfans','Titel, Stars und internationale Spiele',39,72,16,'#7951ba'],
        'casual'=>['Gelegenheitsfans','Topspiele, Events und Angebote',46,55,23,'#d06a28'],
        'corporate'=>['Corporate / VIP','Hospitality, Komfort und Prestige',54,86,7,'#4d617e'],
    ];
    public const TASKS = [
        'fan_actions'=>'Fanaktionen organisieren', 'fan_clubs'=>'Fanclubs betreuen',
        'fan_expectations'=>'Fanerwartungen analysieren', 'fan_surveys'=>'Fanumfragen durchführen',
        'fan_conflicts'=>'Konflikte bearbeiten', 'fan_international'=>'Internationale Fanpflege',
    ];
    // Name, asset, effect description, base cost, preparation hours, cooldown days, mood, binding, growth in %, reach.
    public const ACTIONS = [
        'training'=>['Öffentliches Training','training-1','Nähe zwischen Mannschaft und Fans',5000,24,14,2,0,.04,0],
        'autograph'=>['Autogrammstunde','events','Spielerpopularität für 14 Tage',15000,48,21,1,1,.02,0],
        'family'=>['Familientag','family','Familien-Fans gewinnen',30000,72,35,2,1,.24,0],
        'opening'=>['Saisoneröffnung','sport','Fanstimmung und Fanshop-Nachfrage',75000,72,120,3,1,.18,0],
        'forum'=>['Fanforum mit dem Vorstand','conference','Vertrauen und Kommunikation stärken',2500,24,28,2,1,.01,0],
        'away'=>['Auswärtsfahrt unterstützen','bus','Stammfans langfristig binden',20000,48,28,1,2,.07,0],
        'club_meet'=>['Fanclub-Treffen','fans','Fanclubs und Bindung stärken',10000,48,28,1,2,.10,0],
        'social'=>['Soziales Engagement','club','Öffentliches Vereinsimage stärken',50000,72,60,2,1,.13,0],
        'international'=>['Internationaler Fantag','fanpark','Vorhandene internationale Fanclubs unterstützen',150000,120,90,2,1,.20,3],
        'anniversary'=>['Vereinsjubiläum','museum','Tradition und Identifikation stärken',100000,96,300,3,3,.18,1],
        'tour'=>['Stadionführung','tours','Familien und Gelegenheitsfans erreichen',5000,24,21,1,1,.08,0],
    ];
    public const SETTINGS = ['event_cost'=>1,'event_effect'=>1,'staff_effect'=>1,'match_binding'=>1,
        'club_growth'=>1,'growth_cap'=>.5,'ticket_link'=>1,'merch_link'=>1,'sponsor_link'=>1];

    public static function ready(DbConnection $db): bool {
        static $result;
        $result ??= new WeakMap();
        return $result[$db->connection] ??= DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function query(DbConnection $db,string $sql,array $values=[]): array {
        $stmt=$db->connection->prepare($sql);
        try {
            $stmt->execute($values);
            $result=$stmt->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        } finally {
            $stmt->close();
        }
    }

    public static function settings(DbConnection $db): array {
        return array_replace(self::SETTINGS,array_column(self::query($db,'SELECT setting,value FROM fan_center_settings'),'value','setting'));
    }

    public static function settingDefinitions(): array {
        $fields=[
            'event_cost'=>['Kostenfaktor für Fanaktionen',.25,3], 'event_effect'=>['Wirkungsfaktor für Fanaktionen',0,2],
            'staff_effect'=>['Einfluss der Mitarbeiterqualität',0,2], 'match_binding'=>['Langfristige Bindung durch Serien',0,2],
            'club_growth'=>['Fanclub-Wachstum',0,3], 'growth_cap'=>['Maximaler Zuwachs pro Fanaktion in Prozent',0,1],
            'ticket_link'=>['Einfluss auf Ticketnachfrage',0,2], 'merch_link'=>['Einfluss auf Fanshop-Nachfrage',0,2],
            'sponsor_link'=>['Einfluss auf Sponsorenattraktivität',0,2],
        ];
        foreach (self::ACTIONS as $key=>$action) {
            $fields['cost_'.$key]=[$action[0].' · Basiskosten',100,1000000];
            $fields['enabled_'.$key]=[$action[0].' · verfügbar (0/1)',0,1];
        }
        foreach (self::GROUPS as $key=>$group) $fields['sensitivity_'.$key]=[$group[0].' · Preissensibilität',0,60];
        return $fields;
    }

    public static function settingDefaults(): array {
        $fields=self::SETTINGS;
        foreach (self::ACTIONS as $key=>$action) {
            $fields['cost_'.$key]=$action[3];
            $fields['enabled_'.$key]=1;
        }
        foreach (self::GROUPS as $key=>$group) $fields['sensitivity_'.$key]=$group[4];
        return $fields;
    }

    public static function token(): string {
        return $_SESSION['fan_center_token'] ??= bin2hex(random_bytes(32));
    }

    public static function atomic(DbConnection $db,callable $operation): mixed {
        $db->connection->begin_transaction();
        try {
            $value=$operation();
            $db->connection->commit();
            return $value;
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    public static function currentSeason(DbConnection $db,int $club): int {
        $now=getNowAsTimestamp();
        return (int)(self::query($db,"SELECT S.id,(SELECT MIN(M.datum) FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.datum>0) kickoff
            FROM saison S JOIN verein V ON V.liga_id=S.liga_id WHERE V.id=? AND S.beendet='0'
            ORDER BY CASE WHEN kickoff<=? THEN 0 WHEN kickoff>? THEN 1 ELSE 2 END,
                CASE WHEN kickoff<=? THEN kickoff END DESC,CASE WHEN kickoff>? THEN kickoff END ASC,S.id DESC LIMIT 1",
            [$club,$now,$now,$now,$now])[0]['id']??0);
    }

    public static function staff(WebSoccer $env,DbConnection $db,int $club): array {
        if (!StaffCenterService::installed($db)) return [];
        $service=new StaffCenterService($db,$env);
        $row=self::query($db,"SELECT M.* FROM staff_member M JOIN staff_center_role R ON R.role_code=M.position AND R.enabled=1
            WHERE M.team_id=? AND M.status='active' AND M.contract_seasons_remaining>0 AND M.position='fan_officer' ORDER BY M.id LIMIT 1",[$club])[0]??[];
        if (!$row || empty($service->settings()['enabled'])) return [];
        $staff=$service->staffCard($row,$service->roles());
        $staff['fan_attributes']=[
            'Kommunikation'=>$row['marketing'],'Organisation'=>$row['organization'],
            'Konfliktmanagement'=>$staff['profile']['stats']['judgement']??$row['efficiency'],
            'Fanverständnis'=>$row['experience'],'Netzwerkpflege'=>$staff['profile']['stats']['network']??$row['trend'],
            'Wirtschaftlichkeit'=>$staff['profile']['stats']['cost_management']??$row['sales'],
        ];
        return $staff;
    }

    public static function facilities(DbConnection $db,int $club): array {
        return CampusCenterService::ready($db) ? CampusCenterEffects::active($db,$club) : [];
    }

    public static function state(DbConnection $db,int $club,array $profile): array {
        $baseline=round(42+0.32*(float)($profile['hardcore_pct']??15)+0.41*(float)($profile['core_pct']??35));
        return self::query($db,'SELECT * FROM fan_center_club WHERE club_id=?',[$club])[0]
            ?? ['binding'=>$baseline,'reach'=>0];
    }

    public static function network(DbConnection $db,int $club): array {
        return self::query($db,'SELECT country,interest FROM fan_center_network WHERE club_id=? AND interest>=4 ORDER BY interest DESC,country',[$club]);
    }

    private static function addInterest(DbConnection $db,int $club,string $country,int $points): void {
        $country=mb_substr(trim($country),0,80);
        if ($country==='' || $points<1) return;
        self::query($db,'INSERT INTO fan_center_network (club_id,country,interest) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE interest=LEAST(600,interest+?)',[$club,$country,$points,$points]);
    }

    // Called inside the award release transaction. The seasonal key prevents stacking across awards.
    public static function applyAwardInterest(DbConnection $db,int $cycle,int $ceremony,string $code,int $club,int $points,int $at): void {
        $market=self::query($db,"SELECT N.country,N.interest FROM fan_center_network N
            JOIN verein V ON V.id=N.club_id AND V.nationalteam='0' JOIN liga L ON L.id=V.liga_id AND L.land<>''
            WHERE N.club_id=? AND N.country<>'' AND N.country<>L.land AND N.interest BETWEEN 4 AND 599
            ORDER BY N.interest DESC,N.country LIMIT 1 FOR UPDATE",[$club])[0]??null;
        if (!$market) return;
        $delta=min(5,$points,600-(int)$market['interest']);
        if ($delta<1) return;
        $affected=0;
        RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_award_fan_effect
            (cycle_id,club_id,ceremony_id,award_code,country,interest_points,created_at) VALUES (?,?,?,?,?,?,?)',
            [$cycle,$club,$ceremony,$code,$market['country'],$delta,$at],$affected);
        if ($affected===1) self::addInterest($db,$club,$market['country'],$delta);
    }

    public static function updateState(DbConnection $db,int $club,array $profile,int $bindingDelta,int $reachDelta): void {
        $before=self::state($db,$club,$profile);
        $binding=max(20,min(100,(int)$before['binding']+$bindingDelta));
        $reach=max(0,min(100,(int)$before['reach']+$reachDelta));
        self::query($db,'INSERT INTO fan_center_club (club_id,binding,reach,updated_at) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE binding=?,reach=?,updated_at=?',[$club,$binding,$reach,getNowAsTimestamp(),$binding,$reach,getNowAsTimestamp()]);
    }

    public static function sample(DbConnection $db,int $club,int $season,array $profile,?int $opening=null,bool $observe=true): void {
        if ($season<1 || !$profile) return;
        $now=getNowAsTimestamp();
        $state=self::state($db,$club,$profile);
        $config=self::query($db,'SELECT min_target_rank,liga_id FROM verein WHERE id=?',[$club])[0]??[];
        $size=(int)(self::query($db,"SELECT COUNT(*) n FROM verein WHERE liga_id=? AND status=1 AND nationalteam='0' AND team_type='first' AND is_reserve=0",[(int)($config['liga_id']??0)])[0]['n']??0);
        $target=(int)($config['min_target_rank']??0);
        if ($target<1 || $target>$size) $target=max(1,(int)ceil($size*.75));
        $fans=(int)$profile['fans_total'];
        $mood=(int)$profile['fan_mood'];
        $groups=[];
        foreach (self::GROUPS as $key=>$meta) $groups[$key]=(float)$profile[$key.'_pct'];
        $groups=json_encode($groups,JSON_THROW_ON_ERROR);
        $network=json_encode(self::network($db,$club),JSON_THROW_ON_ERROR);
        $update=$observe ? 'ON DUPLICATE KEY UPDATE fans_latest=VALUES(fans_latest),mood_latest=VALUES(mood_latest),
            mood_min=LEAST(mood_min,VALUES(mood_min)),mood_max=GREATEST(mood_max,VALUES(mood_max)),mood_sum=mood_sum+VALUES(mood_sum),
            observations=observations+1,binding=VALUES(binding),reach=VALUES(reach),groups_latest=VALUES(groups_latest),network=VALUES(network),updated_at=VALUES(updated_at)' :
            'ON DUPLICATE KEY UPDATE club_id=club_id';

        self::query($db,"INSERT INTO fan_center_seasons (club_id,season_id,target_rank,fans_open,fans_latest,mood_latest,mood_min,
            mood_max,mood_sum,observations,binding,reach,groups_open,groups_latest,network,updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,1,?,?,?,?,?,?) $update",
            [$club,$season,$target,$opening??$fans,$fans,$mood,$mood,$mood,$mood,$state['binding'],$state['reach'],$groups,$groups,$network,$now]);
    }

    public static function captureMatch(DbConnection $db,int $club,int $opponent,int $match,string $kind,string $result,int $before,bool $insideTransaction=false): void {
        if (!$match || !self::ready($db)) return;
        $capture=static function () use ($db,$club,$opponent,$match,$kind,$result,$before) {
            $profile=self::query($db,'SELECT * FROM club_fan_profile WHERE club_id=? FOR UPDATE',[$club])[0]??[];
            if (!$profile) return;
            if (self::query($db,'SELECT match_id FROM fan_center_match_events WHERE match_id=? AND club_id=?',[$match,$club])) return;
            self::query($db,'INSERT INTO fan_center_match_events VALUES (?,?)',[$match,$club]);
            $config=self::settings($db);
            $context=self::query($db,'SELECT M.saison_id,M.pokalname,L.land AS home_country,O.land AS guest_country
                FROM spiel M JOIN verein H ON H.id=? JOIN verein G ON G.id=? LEFT JOIN liga L ON L.id=H.liga_id
                LEFT JOIN liga O ON O.id=G.liga_id WHERE M.id=?',[$club,$opponent,$match])[0]??[];
            $home=(string)($context['home_country']??'');
            $foreign=(string)($context['guest_country']??'');
            $international=$kind==='cup' && $home!=='' && $foreign!=='' && $home!==$foreign;
            $up=$result==='win' && $profile['win_streak']>0 && $profile['win_streak']%4===0;
            $down=$result==='loss' && $profile['loss_streak']>0 && $profile['loss_streak']%6===0;
            $binding=(int)round(((int)$up-(int)$down)*$config['match_binding']);
            if ($kind!=='friendly') {
                self::addInterest($db,$club,$home,(int)round(($result==='win'?2:1)*$config['club_growth']));
                if ($international) {
                    self::addInterest($db,$club,$foreign,(int)round(($result==='win'?3:1)*$config['club_growth']));
                    if ($result==='win') {
                        $player=self::query($db,"SELECT nation FROM spieler WHERE verein_id=? AND team_type='first'
                            AND status='1' AND nation IS NOT NULL AND nation<>'' AND nation<>?
                            AND st_spiele>=4 AND st_tore+st_assists>=5 AND note_schnitt>0 AND note_schnitt<=2.8
                            ORDER BY st_tore+st_assists DESC,id LIMIT 1",[$club,$home])[0]??[];
                        if ($player) self::addInterest($db,$club,$player['nation'],(int)round($config['club_growth']));
                    }
                }
                self::updateState($db,$club,$profile,$binding,$international && $result==='win'?1:0);
            }
            $season=$kind==='league'?(int)($context['saison_id']??0):0;
            self::sample($db,$club,$season?:self::currentSeason($db,$club),$profile,$before);
        };
        if (!$insideTransaction) {
            self::atomic($db,$capture);
            return;
        }
        $db->connection->query('SAVEPOINT fan_center_capture');
        try {
            $capture();
        } catch (Throwable $error) {
            $db->connection->query('ROLLBACK TO SAVEPOINT fan_center_capture');
            throw $error;
        } finally {
            $db->connection->query('RELEASE SAVEPOINT fan_center_capture');
        }
    }

    public static function profile(DbConnection $db,int $club): array {
        return self::query($db,'SELECT * FROM club_fan_profile WHERE club_id=?',[$club])[0]??[];
    }

    public static function marketBonus(DbConnection $db,int $club,string $channel): float {
        if (!self::ready($db)) return 0;
        $config=self::settings($db);
        $state=self::query($db,'SELECT reach,binding FROM fan_center_club WHERE club_id=?',[$club])[0]??[];
        $reach=(int)($state['reach']??0);
        if ($channel==='ticket') return max(-.04,min(.06,((int)($state['binding']??60)-60)/1000*$config['ticket_link']));
        if ($channel==='sponsor') return min(.08,$reach/1000*$config['sponsor_link']);
        $active=(int)(self::query($db,"SELECT MAX(bonus) bonus FROM fan_center_actions
            WHERE club_id=? AND code='opening' AND status='done' AND bonus_until>?",[$club,getNowAsTimestamp()])[0]['bonus']??0);
        return min(.15,($reach/1300+$active/100)*$config['merch_link']);
    }

    public static function playerBonus(DbConnection $db,int $club): array {
        if (!self::ready($db)) return [];
        $rows=self::query($db,"SELECT player_id,MAX(bonus) bonus FROM fan_center_actions
            WHERE club_id=? AND code='autograph' AND status='done' AND bonus_until>? AND player_id>0 GROUP BY player_id",[$club,getNowAsTimestamp()]);
        return array_column($rows,'bonus','player_id');
    }
}

