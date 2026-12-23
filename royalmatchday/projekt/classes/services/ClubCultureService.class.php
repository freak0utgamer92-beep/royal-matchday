<?php

final class ClubCultureService {
    public const MIGRATION = '202611280005';
    public const COOPERATION = [
        'youth'=>'Nachwuchspartnerschaft', 'sport'=>'Sportliche Kooperation',
        'scouting'=>'Scoutingpartnerschaft', 'international'=>'Internationale Partnerschaft',
        'economic'=>'Wirtschaftliche Kooperation', 'strategic'=>'Strategische Partnerschaft',
    ];
    public const LIFECYCLE = [
        'new'=>'Neu gegründet','active'=>'Aktiv','established'=>'Etabliert',
        'inactive'=>'Inaktiv','dormant'=>'Ruhend','dissolved'=>'Aufgelöst',
    ];
    public const ORIGINS = [
        'regional'=>'Traditionelles Regionalderby','city'=>'Historisches Stadtderby',
        'historical'=>'Historische sportliche Rivalität','dynamic'=>'In Royal Matchday entstanden',
        'agreed'=>'Von den Vereinen vereinbart',
    ];
    public const FAN_TYPES = ['local'=>'Lokal','regional'=>'Regional','national'=>'National','international'=>'International'];
    public const FAN_FOCUS = ['community'=>'Gemeinschaft','family'=>'Familien','tradition'=>'Tradition','active'=>'Aktive Fanszene','digital'=>'Digital'];
    public const FAN_ACTIVITIES = ['club_meet','away','forum','family','tour'];

    public static function ready(DbConnection $db): bool {
        static $cache;
        $cache ??= new WeakMap();
        if (!empty($cache[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return $cache[$db->connection] = true;
    }

    public static function token(): string {
        return $_SESSION['club_culture_token'] ??= bin2hex(random_bytes(32));
    }

    public static function requirePost(): void {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($_POST['culture_token']??null)
            || !hash_equals(self::token(),$_POST['culture_token'])) {
            throw new RuntimeException('Bitte lade die Vereinsbeziehungen neu und bestätige die Aktion erneut.');
        }
    }

    public static function seedHistorical(DbConnection $db): void {
        // Stable Transfermarkt club identifiers, independent of local URLs and display names.
        $rivalries = [
            [33,16,'regional','Revierderby',96],[27,72,'city','Münchner Derby',92],
            [418,13,'city','Derbi madrileño',94],[371,124,'city','Old Firm',96],
            [41,35,'city','Hamburger Stadtderby',91],[5,46,'city','Derby della Madonnina',94],
        ];
        $columns = $db->executeQuery("SHOW COLUMNS FROM verein LIKE 'transfermarkt_verein_id'");
        if (!$columns->num_rows) return;
        foreach ($rivalries as [$first,$second,$origin,$name,$intensity]) {
            $clubs = FanCenterService::query($db,"SELECT id,transfermarkt_verein_id FROM verein
                WHERE transfermarkt_verein_id IN (?,?) AND nationalteam='0' AND is_reserve=0 AND team_type='first'
                ORDER BY status DESC,id",[$first,$second]);
            $ids=[];
            foreach ($clubs as $club) $ids[$club['transfermarkt_verein_id']] ??= (int)$club['id'];
            if (!isset($ids[$first],$ids[$second])) continue;
            $a=min($ids[$first],$ids[$second]);
            $b=max($ids[$first],$ids[$second]);
            FanCenterService::query($db,"INSERT INTO club_relation
                (pair_key,club_a_id,club_b_id,relation_type,status,initiator_club_id,created_ts,updated_ts,
                 relationship_score,rivalry_origin,rivalry_name,culture_strength)
                VALUES (?, ?, ?, 'derby','accepted',0,0,0,0,?,?,?)
                ON DUPLICATE KEY UPDATE pair_key=pair_key",["$a:$b",$a,$b,$origin,$name,$intensity]);
        }
    }

    public static function record(DbConnection $db,int $club,string $key,string $kind,int $item,int $at,string $text,?int $value=null): void {
        FanCenterService::query($db,'INSERT INTO club_culture_history
            (club_id,event_key,kind,item_id,event_at,value_after,summary) VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE event_key=event_key',[$club,$key,$kind,$item,$at,$value,mb_substr($text,0,255)]);
    }

    public static function observeMatch(DbConnection $db,int $matchId): void {
        if (!self::ready($db) || !$matchId) return;
        FanCenterService::atomic($db, static function () use ($db,$matchId) {
            $match=FanCenterService::query($db,"SELECT M.* FROM spiel M JOIN verein H ON H.id=M.home_verein
                JOIN verein G ON G.id=M.gast_verein WHERE M.id=? AND M.berechnet='1'
                AND H.team_type='first' AND G.team_type='first' AND H.is_reserve=0 AND G.is_reserve=0
                AND H.nationalteam='0' AND G.nationalteam='0'",[$matchId])[0]??null;
            if (!$match || (int)$match['home_verein']===(int)$match['gast_verein'] || (int)$match['datum']>getNowAsTimestamp()) return;
            if (!self::insert($db,'INSERT IGNORE INTO club_culture_match (match_id,processed_at) VALUES (?,?)',
                [$matchId,getNowAsTimestamp()])) return;
            $a=min((int)$match['home_verein'],(int)$match['gast_verein']);
            $b=max((int)$match['home_verein'],(int)$match['gast_verein']);
            $now=getNowAsTimestamp();
            FanCenterService::query($db,'INSERT IGNORE INTO club_culture_pair (club_a,club_b,last_match) VALUES (?,?,?)',[$a,$b,$now]);
            FanCenterService::query($db,'SELECT club_a FROM club_culture_pair WHERE club_a=? AND club_b=? FOR UPDATE',[$a,$b]);
            $published=self::publishedCondition($db,'M');
            $rows=FanCenterService::query($db,"SELECT id,saison_id,spieltyp,pokalrunde,datum,home_tore,gast_tore FROM spiel M
                WHERE berechnet='1' AND datum<=? AND datum>=? $published AND
                ((home_verein=? AND gast_verein=?) OR (home_verein=? AND gast_verein=?)) ORDER BY datum DESC,id DESC LIMIT 160",
                [$now,$now-6*365*86400,$a,$b,$b,$a]);
            $seasons=[];
            $competitive=0;
            $major=0;
            $friendly=0;
            foreach ($rows as $row) {
                if (in_array(mb_strtolower($row['spieltyp']),['freundschaft','freundschaftsspiel','friendly'],true)) {
                    if ((int)$row['datum']>=$now-90*86400) $friendly++;
                    continue;
                }
                $season=(int)$row['saison_id'];
                if (!$season) $season=date('Y',(int)$row['datum']);
                $final=mb_strtolower(trim((string)$row['pokalrunde']));
                $weight=in_array($final,['finale','final','endspiel'],true)?9:($final!==''?5:3);
                $seasons[$season]=min(20,($seasons[$season]??0)+$weight);
                $competitive++;
                if ($weight>3) $major++;
            }
            $elapsed=max(0,intdiv($now-(int)($rows[0]['datum']??$now),90*86400));
            $rivalry=max(0,min(100,array_sum($seasons)+min(20,max(0,count($seasons)-1)*8)-$elapsed*4));
            $score=min(24,$friendly*3);
            $fanScore=max(-100,min(100,$friendly*2-intdiv($rivalry,4)));
            FanCenterService::query($db,'UPDATE club_culture_pair SET club_score=?,rivalry=?,fan_score=?,last_match=? WHERE club_a=? AND club_b=?',
                [$score,$rivalry,$fanScore,(int)($rows[0]['datum']??$match['datum']),$a,$b]);
            $derby=FanCenterService::query($db,"SELECT id,status,rivalry_origin,culture_strength FROM club_relation WHERE pair_key=? AND relation_type='derby' FOR UPDATE",["$a:$b"])[0]??null;
            if (!$derby && getConfig('club_culture_rivalries',1) && $competitive>=6 && count($seasons)>=2 && $major>=1 && $rivalry>=42) {
                $id=self::insert($db,"INSERT IGNORE INTO club_relation
                    (pair_key,club_a_id,club_b_id,relation_type,status,initiator_club_id,created_ts,updated_ts,
                     rivalry_origin,rivalry_name,culture_strength)
                    VALUES (?,?,?,'derby','accepted',0,?,?,'dynamic','Sportliche Rivalität',?)",["$a:$b",$a,$b,$now,$now,$rivalry]);
                if ($id) {
                    $teams=FanCenterService::query($db,'SELECT id,name,COALESCE(NULLIF(user_id,0),user_id_actual) recipient FROM verein WHERE id IN (?,?)',[$a,$b]);
                    $names=array_column($teams,'name','id');
                    foreach ($teams as $team) {
                        $club=(int)$team['id'];
                        $other=$club===$a?$b:$a;
                        $summary='Sportliche Rivalität mit '.$names[$other].' entstanden.';
                        self::record($db,$club,"rivalry:birth:$id",'rivalry',$id,$now,$summary,$rivalry);
                        MessagesDataService::createManagerInboxMessage($db,(int)$team['recipient'],$club,'Vereinsbeziehungen','Neue sportliche Rivalität',$summary,
                            ['category'=>'match','actions'=>[['label'=>'Rivalitätsprofil öffnen','page'=>'club-relations','query'=>'tab=derbies&relation='.$id]]]);
                    }
                }
            } elseif ($derby && $derby['status']==='accepted') {
                $id=(int)$derby['id'];
                $value=$derby['rivalry_origin']==='dynamic'?$rivalry:max((int)$derby['culture_strength'], $rivalry);
                if ($derby['rivalry_origin']==='dynamic') FanCenterService::query($db,'UPDATE club_relation SET culture_strength=? WHERE id=?',[$value,$id]);
                foreach ([$a,$b] as $club) self::record($db,$club,"rivalry:match:$matchId",'rivalry',$id,$now,'Rivalitätsduell abgeschlossen.', $value);
            }
            $partner=FanCenterService::query($db,"SELECT id,status,accepted_ts,created_ts,relationship_score,culture_strength FROM club_relation
                WHERE pair_key=? AND relation_type='partner' FOR UPDATE",["$a:$b"])[0]??null;
            if ($partner && $partner['status']==='accepted' && $friendly>0
                && in_array(mb_strtolower($match['spieltyp']),['freundschaft','freundschaftsspiel','friendly'],true)
                && (int)$match['datum'] >= (int)($partner['accepted_ts']??$partner['created_ts'])) {
                $id=(int)$partner['id'];
                $quarter=date('Y',(int)$match['datum']).'-'.ceil(date('n',(int)$match['datum'])/3);
                $key="partner:fixture:$id:$quarter";
                if (!FanCenterService::query($db,'SELECT 1 FROM club_culture_history WHERE club_id=? AND event_key=?',[$a,$key])) {
                    $value=min(100,max(0,(int)($partner['culture_strength']??$partner['relationship_score']))+1);
                    FanCenterService::query($db,'UPDATE club_relation SET culture_strength=?,last_event_ts=? WHERE id=?',[$value,$now,$id]);
                    foreach ([$a,$b] as $club) self::record($db,$club,$key,'partner',$id,$now,'Gemeinsames Freundschaftsspiel absolviert.', $value);
                }
            }
        });
    }

    public static function run(WebSoccer $env,DbConnection $db,int $limit=70): void {
        if (!self::ready($db) || !FanCenterService::ready($db) || !getConfig('club_culture_automatic',1)) return;
        $now=getNowAsTimestamp();
        $published=self::publishedCondition($db,'M');
        self::expireRequests($db,$now);
        $matches=FanCenterService::query($db,"SELECT M.id FROM spiel M JOIN verein H ON H.id=M.home_verein
            JOIN verein G ON G.id=M.gast_verein LEFT JOIN club_culture_match C ON C.match_id=M.id
            WHERE M.berechnet='1' AND M.datum BETWEEN ? AND ? AND C.match_id IS NULL
            AND H.team_type='first' AND G.team_type='first' AND H.is_reserve=0 AND G.is_reserve=0
            AND H.nationalteam='0' AND G.nationalteam='0' AND H.id<>G.id
            $published
            ORDER BY M.datum,M.id LIMIT 60",[$now-45*86400,$now]);
        foreach ($matches as $match) {
            try { self::observeMatch($db,(int)$match['id']); }
            catch (Throwable $error) { error_log('Fankultur Spiel '.$match['id'].': '.$error->getMessage()); }
        }
        $week=(int)date('oW',$now);
        $month=(int)date('Ym',$now);
        $clubs=FanCenterService::query($db,"SELECT V.id FROM verein V JOIN club_fan_profile F ON F.club_id=V.id
            LEFT JOIN club_culture_cycle C ON C.club_id=V.id WHERE V.status=1 AND V.nationalteam='0'
            AND V.is_reserve=0 AND V.team_type='first'
            AND (COALESCE(C.week_key,0)<? OR COALESCE(C.month_key,0)<?)
            ORDER BY COALESCE(C.week_key,0),V.id LIMIT ".max(1,min(150,$limit)),[$week,$month]);
        foreach ($clubs as $club) {
            try { self::processClub($db,(int)$club['id'],$now,$week,$month); }
            catch (Throwable $error) { error_log('Fankultur Verein '.$club['id'].': '.$error->getMessage()); }
        }
    }

    private static function expireRequests(DbConnection $db,int $now): void {
        FanCenterService::atomic($db,static function () use ($db,$now) {
            $rows=FanCenterService::query($db,"SELECT id,club_a_id,club_b_id,relation_type,status,updated_ts
                FROM club_relation WHERE status IN ('pending','dissolve_pending')
                AND updated_ts BETWEEN 1 AND ? ORDER BY updated_ts,id LIMIT 100 FOR UPDATE",[$now-30*86400]);
            foreach ($rows as $row) {
                $id=(int)$row['id'];
                $next=$row['status']==='pending'?'expired':'accepted';
                FanCenterService::query($db,'UPDATE club_relation SET status=?,updated_ts=? WHERE id=?',[$next,$now,$id]);
                foreach ([$row['club_a_id'],$row['club_b_id']] as $side) self::record($db,(int)$side,
                    'request:expired:'.$id.':'.$row['updated_ts'],$row['relation_type']==='partner'?'partner':'rivalry',
                    $id,$now,'Anfrage nach 30 Tagen abgelaufen.');
            }
        });
    }

    public static function publishedCondition(DbConnection $db,string $alias): string {
        static $columns;
        $columns ??= new WeakMap();
        $available=$columns[$db->connection] ??= (bool)$db->executeQuery("SHOW COLUMNS FROM spiel LIKE 'live_presentation_finished'")->num_rows;
        return $available ? "AND (COALESCE($alias.live_presentation_started_at,0)=0 OR $alias.live_presentation_finished=1)" : '';
    }

    public static function enforceCap(DbConnection $db,int $club,int $fans): void {
        if (!self::ready($db)) return;
        FanCenterService::query($db,"UPDATE fanclub F JOIN (
            SELECT id,COALESCE(SUM(members_count) OVER (ORDER BY id ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING),0) previous_members
            FROM fanclub WHERE club_id=? AND culture_status<>'dissolved'
        ) R ON R.id=F.id SET F.members_count=LEAST(F.members_count,GREATEST(0,?-R.previous_members))
            WHERE F.members_count>GREATEST(0,?-R.previous_members)",[$club,$fans,$fans]);
    }

    private static function processClub(DbConnection $db,int $club,int $now,int $week,int $month): void {
        FanCenterService::atomic($db, static function () use ($db,$club,$now,$week,$month) {
            FanCenterService::query($db,'INSERT IGNORE INTO club_culture_cycle (club_id) VALUES (?)',[$club]);
            $cycle=FanCenterService::query($db,'SELECT * FROM club_culture_cycle WHERE club_id=? FOR UPDATE',[$club])[0];
            if ($cycle['week_key']>=$week && $cycle['month_key']>=$month) return;
            $profile=FanCenterService::query($db,'SELECT * FROM club_fan_profile WHERE club_id=? FOR UPDATE',[$club])[0]??null;
            if (!$profile) return;
            $team=FanCenterService::query($db,'SELECT V.name,COALESCE(NULLIF(V.user_id,0),V.user_id_actual) user_id,L.land,S.stadt city FROM verein V
                LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id=?',[$club])[0];
            $state=FanCenterService::state($db,$club,$profile);
            $limit=max(0,(int)$profile['fans_total']);
            $mood=(int)$profile['fan_mood'];
            $binding=(int)$state['binding'];
            $groups=FanCenterService::query($db,"SELECT * FROM fanclub WHERE club_id=? AND culture_status<>'dissolved' ORDER BY id FOR UPDATE",[$club]);
            $remaining=$limit;
            $growthFactor=(float)(FanCenterService::settings($db)['club_growth']??1);
            foreach ($groups as $fanclub) {
                $before=(int)$fanclub['members_count'];
                $change=$cycle['month_key']<$month ? self::monthlyGrowth($mood,$binding,$growthFactor) : 0;
                $members=max(0,min(65000,$remaining,$before+(int)round($before*$change)));
                $id=(int)$fanclub['id'];
                $quiet=$cycle['month_key']<$month ? ($members<8 && $mood<58 ? (int)$fanclub['quiet_months']+1 : 0) : (int)$fanclub['quiet_months'];
                $status=$fanclub['culture_status'];
                if ($cycle['month_key']<$month) {
                    $age=intdiv(max(0,$now-(int)$fanclub['created_ts']),86400);
                    $status=match(true) {
                        $quiet>=9 && $members<5 && !$fanclub['recognized_at']=>'dissolved',
                        $quiet>=5=>'dormant', $quiet>=3=>'inactive', $age<45=>'new',
                        $age>=365 && (int)$fanclub['loyalty']>=72=>'established', default=>'active',
                    };
                }
                if ($status==='dissolved') $members=0;
                $remaining-=$members;
                $loyalty=max(0,min(100,(int)$fanclub['loyalty']+($cycle['month_key']<$month?($mood>=72?1:($mood<48?-1:0)):0)));
                if ($cycle['month_key']<$month || $members!==$before) {
                    FanCenterService::query($db,'UPDATE fanclub SET members_count=?,loyalty=?,mood=?,influence=?,culture_status=?,quiet_months=?,updated_ts=? WHERE id=?',
                        [$members,$loyalty,$mood,min(100,(int)round(100*sqrt($members/max(1,$limit)))),$status,$quiet,$now,$id]);
                    self::record($db,$club,"fanclub:$id:$month:$week",'fanclub',$id,$now,
                        $fanclub['name'].' · '.number_format($members,0,',','.').' Mitglieder' . ($status!==$fanclub['culture_status']?' · '.self::LIFECYCLE[$status]:''),$members);
                }
            }
            if ($cycle['week_key']<$week) self::found($db,$club,$team,$groups,$remaining,$limit,$mood,$binding,$state,$now,$week);
            if ($cycle['month_key']<$month) {
                self::reviewPartnerships($db,$club,$now,$month);
                self::coolRivalries($db,$club,$now,$month);
            }
            FanCenterService::query($db,'UPDATE club_culture_cycle SET week_key=GREATEST(week_key,?),month_key=GREATEST(month_key,?) WHERE club_id=?',[$week,$month,$club]);
        });
    }

    public static function monthlyGrowth(int $mood,int $binding,float $factor): float {
        return max(-.14,min(.13,(($mood-62)/250+($binding-68)/500)*max(0,min(3,$factor))));
    }

    private static function found(DbConnection $db,int $club,array $team,array $groups,int $remaining,int $limit,int $mood,int $binding,array $state,int $now,int $week): void {
        $country=trim((string)$team['land']);
        $city=trim((string)$team['city']);
        if ($country==='' || $remaining<12 || $mood<40 || count($groups)>=max(1,min(160,(int)floor(sqrt($limit)/9)))) return;
        $density=count($groups);
        $chance=max(0,min(70,(int)round((min(70,log10(max(10,$limit))*12)+$mood+$binding)/4)-$density*3));
        $roll=(int)sprintf('%u',crc32("$club:$week:fanclub"))%100;
        if ($density>0 && $roll>=$chance) return;
        $home=$country;
        $kind=$density===0?'local':($city!=='' && $density<3?'regional':'national');
        if ($density>=2 && (int)$state['reach']>=20 && $roll<20) {
            foreach (FanCenterService::network($db,$club) as $region) {
                if ($region['country']===$home || (int)$region['interest']<18) continue;
                $country=$region['country'];
                $kind='international';
                break;
            }
        }
        $location=$kind==='international'?$country:($city?:$country);
        $members=min($remaining,max(12,min(120,(int)round(sqrt($limit)*.15))));
        $focus=$kind==='international'?'digital':($roll%3===0?'family':($roll%3===1?'active':'community'));
        $name=self::fanclubName($db,$club,$team['name'],$location,$focus);
        $id=self::insert($db,"INSERT INTO fanclub
            (club_id,creator_user_id,name,description,members_count,created_ts,updated_ts,founded_year,location,loyalty,mood,influence,
             culture_country,culture_kind,culture_focus,culture_origin,culture_status)
            VALUES (?,0,?,'',?,?,?,?,?,?,?,?,?,?,?,'generated','new')",
            [$club,$name,$members,$now,$now,(int)date('Y',$now),$location,max(40,min(88,$binding)),$mood,
             min(100,(int)round(100*sqrt($members/max(1,$limit)))),$country,$kind,$focus]);
        self::record($db,$club,"fanclub:found:$id",'fanclub',$id,$now,$name.' gegründet · '.$members.' Mitglieder',$members);
        MessagesDataService::createManagerInboxMessage($db,(int)$team['user_id'],$club,'Fanbetreuung','Neuer Fanclub gegründet',
            $name.' in '.$location.' hat sich mit '.number_format($members,0,',','.').' Mitgliedern organisiert.',
            ['category'=>'fans','actions'=>[['label'=>'Fanclub öffnen','page'=>'club-relations','query'=>'tab=fanclubs&fanclub='.$id]]]);
    }

    public static function fanclubName(DbConnection $db,int $club,string $team,string $location,string $focus,int $except=0): string {
        $short=trim(preg_replace('/^(?:FC|FK|CF|SC|SV|VfB|VfL|TSV)\s+/iu','',trim($team)));
        if ($short==='') $short=trim($team);
        $prefix=match($focus) {
            'family'=>'Fanfreunde', 'active'=>'Kurvenfreunde', 'digital'=>'Fan-Netzwerk',
            default=>'Fankreis',
        };
        $location=trim($location);
        $name=$prefix.' '.mb_substr($short,0,40);
        if ($location!=='' && mb_stripos($short,$location)===false && mb_stripos($location,$short)===false) {
            $name.=' · '.mb_substr($location,0,20);
        }
        $used=array_column(FanCenterService::query($db,'SELECT name FROM fanclub WHERE club_id=? AND id<>?',[$club,$except]),'name');
        $used=array_flip(array_map('mb_strtolower',$used));
        $candidate=$name;
        for ($suffix=2;isset($used[mb_strtolower($candidate)]);$suffix++) $candidate=$name.' · '.$suffix;
        return $candidate;
    }

    private static function reviewPartnerships(DbConnection $db,int $club,int $now,int $month): void {
        $rows=FanCenterService::query($db,"SELECT * FROM club_relation WHERE club_a_id=? AND status='accepted'
            AND relation_type='partner' FOR UPDATE",[$club]);
        foreach ($rows as $row) {
            $id=(int)$row['id'];
            $opponent=(int)$row['club_b_id'];
            $anchor=(int)($row['accepted_ts']??$row['created_ts']);
            $previous=(int)($row['culture_strength']??$row['relationship_score']);
            $loan=null;
            if (FanCenterDashboard::hasTable($db,'player_loan_contract')) {
                $loan=FanCenterService::query($db,"SELECT id FROM player_loan_contract WHERE start_ts BETWEEN ? AND ?
                    AND ((lender_team_id=? AND borrower_team_id=?) OR (lender_team_id=? AND borrower_team_id=?))
                    AND status NOT IN ('cancelled','rejected') AND NOT EXISTS (
                        SELECT 1 FROM club_culture_history H WHERE H.club_id=? AND H.event_key=CONCAT('partner:loan:',player_loan_contract.id))
                    ORDER BY id LIMIT 1",[max($anchor,$now-35*86400),$now,$club,$opponent,$opponent,$club,$club])[0]??null;
            }
            if ($loan) {
                $value=min(100,$previous+2);
                FanCenterService::query($db,'UPDATE club_relation SET culture_strength=?,last_event_ts=? WHERE id=?',[$value,$now,$id]);
                foreach ([$club,$opponent] as $side) self::record($db,$side,'partner:loan:'.$loan['id'],'partner',$id,$now,'Bestätigte Leihe zwischen den Partnervereinen.', $value);
            } elseif (max($anchor,(int)$row['last_event_ts'])<$now-120*86400 && $previous>0) {
                $value=max(0,$previous-1);
                FanCenterService::query($db,'UPDATE club_relation SET culture_strength=? WHERE id=?',[$value,$id]);
                foreach ([$club,$opponent] as $side) self::record($db,$side,"partner:quiet:$id:$month",'partner',$id,$now,'Partnerschaft länger ohne dokumentierte Zusammenarbeit.', $value);
            }
        }
    }

    private static function coolRivalries(DbConnection $db,int $club,int $now,int $month): void {
        $pairs=FanCenterService::query($db,'SELECT club_b,rivalry,fan_score FROM club_culture_pair
            WHERE club_a=? AND last_match<? AND rivalry>0 FOR UPDATE',[$club,$now-90*86400]);
        foreach ($pairs as $pair) {
            $opponent=(int)$pair['club_b'];
            $strength=max(0,(int)$pair['rivalry']-2);
            $fan=(int)$pair['fan_score'];
            FanCenterService::query($db,'UPDATE club_culture_pair SET rivalry=?,fan_score=? WHERE club_a=? AND club_b=?',
                [$strength,$fan<0?$fan+1:$fan,$club,$opponent]);
            $row=FanCenterService::query($db,"SELECT id FROM club_relation WHERE pair_key=? AND relation_type='derby'
                AND rivalry_origin='dynamic' AND status='accepted' FOR UPDATE",["$club:$opponent"])[0]??null;
            if (!$row) continue;
            $id=(int)$row['id'];
            FanCenterService::query($db,'UPDATE club_relation SET culture_strength=? WHERE id=?',[$strength,$id]);
            foreach ([$club,$opponent] as $side) self::record($db,$side,"rivalry:quiet:$id:$month",'rivalry',$id,$now,
                'Rivalitätsintensität nach längerer Spielpause gesunken.',$strength);
        }
    }

    public static function recognize(DbConnection $db,int $club,int $id): void {
        if (!self::ready($db)) throw new RuntimeException('Die Datenbankmigration für Fankultur fehlt.');
        FanCenterService::atomic($db,static function () use ($db,$club,$id) {
            $row=FanCenterService::query($db,'SELECT * FROM fanclub WHERE club_id=? AND id=? FOR UPDATE',[$club,$id])[0]??null;
            if (!$row || $row['recognized_at'] || !in_array($row['culture_status'],['active','established'],true)
                || (int)$row['members_count']<12 || (int)$row['loyalty']<55) {
                throw new RuntimeException('Dieser Fanclub erfüllt die Voraussetzungen für eine Anerkennung derzeit nicht.');
            }
            $now=getNowAsTimestamp();
            FanCenterService::query($db,'UPDATE fanclub SET recognized_at=? WHERE id=?',[$now,$id]);
            self::record($db,$club,"fanclub:recognized:$id",'fanclub',$id,$now,$row['name'].' offiziell anerkannt.');
        });
    }

    public static function activityTarget(DbConnection $db,int $club,int $id,bool $lock=false): ?array {
        if (!$id || !self::ready($db)) return null;
        return FanCenterService::query($db,"SELECT id,name,recognized_at,loyalty FROM fanclub
            WHERE id=? AND club_id=? AND culture_status IN ('new','active','established','inactive')".($lock?' FOR UPDATE':''),[$id,$club])[0]??null;
    }

    public static function completeActivity(DbConnection $db,int $club,int $fanclub,int $action,int $now,string $label,float $effect): void {
        $target=self::activityTarget($db,$club,$fanclub,true);
        if (!$target) return;
        $loyalty=min(100,(int)$target['loyalty']+(int)round(min(2,$effect*2)));
        FanCenterService::query($db,"UPDATE fanclub SET loyalty=?,quiet_months=0,updated_ts=?,
            culture_status=IF(culture_status='inactive','active',culture_status) WHERE id=?",[$loyalty,$now,$fanclub]);
        self::record($db,$club,"fanclub:action:$action",'fanclub',$fanclub,$now,$label.' · '.$target['name']);
    }

    public static function saveHistoricalRivalry(DbConnection $db,int $a,int $b,string $origin,string $name,int $strength): void {
        $name=trim($name);
        if ($a<1 || $b<1 || $a===$b || !in_array($origin,['regional','city','historical'],true)
            || $name==='' || mb_strlen($name)>120 || $strength<1 || $strength>100) {
            throw new RuntimeException('Prüfe Vereinsduo, Rivalitätsart, Namen und Intensität.');
        }
        [$a,$b]=[min($a,$b),max($a,$b)];
        FanCenterService::atomic($db,static function () use ($db,$a,$b,$origin,$name,$strength) {
            if (count(FanCenterService::query($db,"SELECT id FROM verein WHERE id IN (?,?) AND nationalteam='0'
                AND is_reserve=0 AND team_type='first' ORDER BY id FOR UPDATE",[$a,$b]))!==2) {
                throw new RuntimeException('Die Rivalität benötigt zwei gültige Vereinsmannschaften.');
            }
            $row=FanCenterService::query($db,"SELECT id,status,rivalry_origin FROM club_relation WHERE pair_key=? AND relation_type='derby' FOR UPDATE",["$a:$b"])[0]??null;
            if ($row && $row['status']!=='accepted') throw new RuntimeException('Für dieses Duo liegt bereits eine andere Entscheidung vor.');
            $now=getNowAsTimestamp();
            if ($row) {
                $id=(int)$row['id'];
                FanCenterService::query($db,'UPDATE club_relation SET rivalry_origin=?,rivalry_name=?,culture_strength=? WHERE id=?',[$origin,$name,$strength,$id]);
            } else {
                $id=self::insert($db,"INSERT INTO club_relation (pair_key,club_a_id,club_b_id,relation_type,status,initiator_club_id,created_ts,updated_ts,rivalry_origin,rivalry_name,culture_strength)
                    VALUES (?,?,?,'derby','accepted',0,?,?,?,?,?)",["$a:$b",$a,$b,$now,$now,$origin,$name,$strength]);
            }
            foreach ([$a,$b] as $club) self::record($db,$club,"historical:$id:$now",'rivalry',$id,$now,$name.' historisch eingeordnet.',$strength);
        });
    }

    public static function saveAdminFanclub(DbConnection $db,int $club,int $id,string $name,string $country,string $location,string $kind,int $members): void {
        if ($club<1 || mb_strlen($name)<3 || mb_strlen($name)>80 || $country==='' || mb_strlen($country)>80
            || mb_strlen($location)>120 || !isset(self::FAN_TYPES[$kind]) || $members<0 || $members>65000) {
            throw new RuntimeException('Prüfe Fanclubname, Standort, Reichweite und Mitgliederzahl.');
        }
        FanCenterService::atomic($db,static function () use ($db,$club,$id,$name,$country,$location,$kind,$members) {
            $profile=FanCenterService::query($db,'SELECT fans_total,fan_mood FROM club_fan_profile WHERE club_id=? FOR UPDATE',[$club])[0]??null;
            if (!$profile) throw new RuntimeException('Für diesen Verein fehlt eine erfasste Fanbasis.');
            $taken=(int)FanCenterService::query($db,"SELECT COALESCE(SUM(members_count),0) n FROM fanclub
                WHERE club_id=? AND id<>? AND culture_status<>'dissolved'",[$club,$id])[0]['n'];
            if ($members+$taken>(int)$profile['fans_total']) throw new RuntimeException('Die Mitgliederzahl überschreitet die erfasste Fanbasis.');
            $now=getNowAsTimestamp();
            if ($id) {
                $row=FanCenterService::query($db,'SELECT id FROM fanclub WHERE id=? AND club_id=? FOR UPDATE',[$id,$club])[0]??null;
                if (!$row) throw new RuntimeException('Der Fanclub gehört zu einem anderen Verein.');
                FanCenterService::query($db,'UPDATE fanclub SET name=?,culture_country=?,location=?,culture_kind=?,members_count=?,updated_ts=? WHERE id=?',
                    [$name,$country,$location,$kind,$members,$now,$id]);
            } else {
                if (FanCenterService::query($db,'SELECT id FROM fanclub WHERE club_id=? AND name=? AND culture_country=? LIMIT 1',[$club,$name,$country])) {
                    throw new RuntimeException('Dieser Fanclub ist bereits erfasst.');
                }
                $id=self::insert($db,"INSERT INTO fanclub (club_id,creator_user_id,name,description,members_count,created_ts,updated_ts,
                    founded_year,location,mood,culture_country,culture_kind,culture_origin)
                    VALUES (?,0,?,'',?,0,?,0,?,?,?,?,'admin')",[$club,$name,$members,$now,$location,$profile['fan_mood'],$country,$kind]);
            }
            self::record($db,$club,"fanclub:admin:$id:$now",'fanclub',$id,$now,$name.' im AdminCenter gepflegt.',$members);
        });
    }

    /** A positive return confirms an insert. For tables with a generated key it is the new ID. */
    private static function insert(DbConnection $db,string $sql,array $parameters): int {
        $statement=$db->connection->prepare($sql);
        try {
            $statement->execute($parameters);
            return $statement->affected_rows===1 ? max(1,(int)$statement->insert_id) : 0;
        } finally {
            $statement->close();
        }
    }
}
