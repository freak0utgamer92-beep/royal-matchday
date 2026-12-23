<?php

/** Plans national youth memberships for the existing match and standings services. */
final class RmdYouthCompetitionPlan {
    public const MIGRATION='202612120009';
    private const STRUCTURE=[
        'DE'=>[['U19-Bundesliga','U19-BL'],['2. U19-Bundesliga','U19-2BL','U19 Bundesliga 2'],['U19-Regionalliga','U19-RL'],['U19-Oberliga','U19-OL']],
        'EN'=>[['U19 Premier League','U19-PL'],['U19 Championship','U19-CH']],
        'ES'=>[['División de Honor U19','U19-DH'],['Liga Nacional U19','U19-LN']],
        'IT'=>[['Primavera 1','PRIM1'],['Primavera 2','PRIM2']],
        'FR'=>[['Ligue U19 1','U19-L1','Championnat National U19'],['Ligue U19 2','U19-L2','Championnat National U19 2']],
        'NL'=>[['Eredivisie U19','U19-ERE']], 'BE'=>[['Pro League U19','U19-BE']],
        'PT'=>[['Liga Portugal U19','U19-LP']], 'TR'=>[['Süper Lig U19','U19-SL','U19 Süper Lig'],['1. Lig U19','U19-T1L']],
        'AT'=>[['U19-Bundesliga','U19-AT']], 'CH'=>[['U19 Super League','U19-CH1'],['U19 Challenge League','U19-CH2']],
        'GB-SCT'=>[['Scottish U19 Premiership','U19-SPL']],
    ];
    private static ?WeakMap $installed=null;

    public static function ready(DbConnection $db): bool {
        self::$installed??=new WeakMap();
        if (isset(self::$installed[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return self::$installed[$db->connection]=true;
    }

    public static function profiles(): array {
        $profiles=[];
        foreach (self::STRUCTURE as $country=>$definitions) {
            $nation=CompetitionCoreConfiguration::NATIONS[$country];
            $size=0;
            foreach ($nation[5] as [$name]) {
                $size+=CompetitionCoreConfiguration::startLeague(['land'=>$nation[0],'name'=>$name])['clubs']??0;
            }
            if (in_array($country,['CH','TR'],true)) $size=36;
            $levels=count($definitions);
            foreach ($definitions as $offset=>$definition) {
                [$name,$code]=$definition;
                $profiles[]=['land'=>$nation[0],'name'=>$name,'code'=>$code,'alias'=>$definition[2]??$name,
                    'level'=>$offset+1,'capacity'=>intdiv($size,$levels)+($offset<$size%$levels?1:0),
                    'up'=>$offset>0?3:0,'down'=>$offset+1<$levels?3:0];
            }
        }
        return $profiles;
    }

    public static function leagues(DbConnection $db,string $nation=''): array {
        if (!self::ready($db)) return [];
        $nation=self::canonicalNation($nation);
        $leagues=RmdSpotlightService::query($db,"SELECT * FROM youth_league WHERE rmd_code IS NOT NULL".
            ($nation!==''?' AND land=?':'').' ORDER BY land,level,id',$nation!==''?[$nation]:[]);
        $capacities=array_column(self::profiles(),'capacity','code');
        foreach ($leagues as &$league) {
            $code=$league['rmd_code'];
            if (in_array($code,['U19-PL','U19-CH','U19-DH','U19-LN'],true)) {
                $league['rmd_capacity']=$capacities[$code];
            }
        }
        unset($league);
        return $leagues;
    }

    public static function integrityReady(DbConnection $db): bool {
        static $installed;
        $installed??=new WeakMap();
        if (isset($installed[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612120011')) return false;
        return $installed[$db->connection]=true;
    }

    public static function cycleScope(DbConnection $db,int $season): array {
        $scope=RmdSpotlightService::query($db,"SELECT L.*,S.id,S.beendet,C.id cycle,C.status,C.start_date
            FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id JOIN liga L ON L.id=S.liga_id
            WHERE S.id=?",[$season])[0]??[];
        if ($scope) $scope['land']=self::canonicalNation(RmdTestSquadService::leagueNation($scope));
        return $scope;
    }

    private static function canonicalNation(string $nation): string {
        $code=LeagueReputationService::countryCode($nation);
        return CompetitionCoreConfiguration::NATIONS[$code][0]??trim($nation);
    }

    private static function seniorLeagueIds(DbConnection $db,string $nation): array {
        $nation=self::canonicalNation($nation);
        $columns=array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM liga'),'Field');
        $country=in_array('country_code',$columns,true)?'country_code':"''";
        $ids=[];
        foreach (RmdSpotlightService::query($db,"SELECT id,land,$country country_code FROM liga WHERE COALESCE(is_reserve,0)=0") as $league) {
            $code=LeagueReputationService::countryCode($league['land']??'')??LeagueReputationService::countryCode($league['country_code']??'');
            if ((CompetitionCoreConfiguration::NATIONS[$code][0]??trim((string)$league['land']))===$nation) $ids[]=(int)$league['id'];
        }
        return $ids;
    }

    public static function seasonYouthLeagueScope(DbConnection $db,string $nation,array $scheduledLeagues=[]): array {
        if (in_array(self::canonicalNation($nation),['Schweiz','Türkei'],true)) {
            return self::seniorLeagueIds($db,$nation);
        }
        return $scheduledLeagues;
    }

    public static function clubs(DbConnection $db,string $nation,array $leagueIds=[]): array {
        $ids=self::seniorLeagueIds($db,$nation);
        if ($leagueIds) $ids=array_values(array_intersect($ids,$leagueIds));
        if (!$ids) return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $reputation=RmdSpotlightService::query($db,"SHOW COLUMNS FROM verein WHERE Field='reputation'")?'V.reputation':'NULL';
        $importedYouth=self::importedYouthTeam($db);
        return RmdSpotlightService::query($db,"SELECT V.id,V.name,$reputation reputation,V.status,
            EXISTS (SELECT 1 FROM youthplayer Y WHERE Y.team_id=V.id) has_squad,
            (EXISTS (SELECT 1 FROM verein J WHERE J.parent_club_id=V.id AND J.team_type='u19')
             OR {$importedYouth}) has_youth_team
            FROM verein V WHERE V.liga_id IN ($marks) AND COALESCE(V.is_reserve,0)=0
            AND COALESCE(V.nationalteam,'0')='0' AND COALESCE(V.team_type,'first')='first' ORDER BY V.name,V.id",$ids);
    }

    public static function insertMembership(DbConnection $db,int $league,int $club,int $season): bool {
        $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        if (!self::integrityReady($db)) {
            $q('INSERT INTO youth_league_membership(youth_league_id,verein_id,saison_id) VALUES (?,?,?)',[$league,$club,$season]);
            return true;
        }
        $cycle=(int)(self::cycleScope($db,$season)['cycle']??0);
        if (!$cycle) throw new DomainException('Die Auswahl benötigt eine gültige Spielweltsaison.');
        RmdSpotlightService::query($db,'INSERT INTO youth_league_membership(youth_league_id,verein_id,saison_id,season_cycle_id)
            VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$league,$club,$season,$cycle],$inserted);
        return $inserted===1;
    }

    public static function fixturesExist(DbConnection $db,string $nation,int $cycle): bool {
        return (bool)RmdSpotlightService::query($db,"SELECT 1 FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
            JOIN youth_league Y ON Y.id=M.youth_league_id WHERE S.season_cycle_id=? AND Y.land=?
            AND M.youth_league_match='1' LIMIT 1",[$cycle,$nation]);
    }

    public static function plan(DbConnection $db,string $nation,int $season,int $start,array $leagueIds=[],bool $allowUnfinishedPreview=false,bool $locked=false): array {
        $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $leagues=self::leagues($db,$nation);
        if (!$leagues) return [];
        $cycle=$season>0?(int)(self::cycleScope($db,$season)['cycle']??0):0;
        if ($season>0 && !$cycle) return [];
        if (!$leagueIds && $cycle) $leagueIds=array_column($q('SELECT liga_id FROM saison WHERE season_cycle_id=?',[$cycle]),'liga_id');
        $clubs=self::clubs($db,$nation,$leagueIds);
        $ratings=self::ratings($db,$clubs,$start);
        $teamIds=array_map('intval',array_keys(array_filter($ratings,static fn($rating)=>$rating['active'] && $rating['has_team'])));
        $managed=array_map('intval',array_column($leagues,'id'));
        $marks=implode(',',array_fill(0,count($managed),'?'));
        $previous=$q("SELECT MAX(S.season_cycle_id) cycle FROM youth_league_membership M JOIN saison S ON S.id=M.saison_id
            WHERE M.youth_league_id IN ($marks) AND S.season_cycle_id>0".($cycle?' AND S.season_cycle_id<?':''),
            $cycle?[...$managed,$cycle]:$managed);
        $previous=(int)($previous[0]['cycle']??0);

        $placed=array_fill_keys($managed,[]);
        $used=[];
        $promotions=[];
        if ($previous) {
            if ($q("SELECT 1 FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
                WHERE S.season_cycle_id=? AND M.youth_league_id IN ($marks) AND M.simulated='0' LIMIT 1",[$previous,...$managed])) {
                if (!$allowUnfinishedPreview) throw new DomainException($nation.' hat noch offene Jugendligaspiele in der Vorsaison.');
            }
            $standings=$q("SELECT M.youth_league_id,M.verein_id,M.saison_id,COALESCE(T.played,0) played
                FROM youth_league_membership M JOIN saison S ON S.id=M.saison_id JOIN verein V ON V.id=M.verein_id
                LEFT JOIN youth_league_standings T ON T.youth_league_id=M.youth_league_id AND T.saison_id=M.saison_id AND T.verein_id=M.verein_id
                WHERE S.season_cycle_id=? AND M.youth_league_id IN ($marks)
                ORDER BY M.youth_league_id,T.points DESC,(T.goals_for-T.goals_against) DESC,T.goals_for DESC,V.name,M.verein_id",[$previous,...$managed]);
            $previousRank=[];
            foreach ($standings as $row) {
                $club=(int)$row['verein_id'];
                if (isset($used[$club])) throw new DomainException($nation.' hat eine mehrfache historische Jugendzuordnung.');
                if (empty($ratings[$club]['active']) || empty($ratings[$club]['has_team'])) continue;
                $used[$club]=true;
                $league=(int)$row['youth_league_id'];
                $placed[$league][]=$club;
                $previousRank[$league][]=$row;
            }
            for ($offset=0;$offset<count($leagues)-1;$offset++) {
                $upper=$leagues[$offset];
                $lower=$leagues[$offset+1];
                $upId=(int)$upper['id'];
                $downId=(int)$lower['id'];
                $top=$previousRank[$upId]??[];
                $bottom=$previousRank[$downId]??[];
                $slots=min((int)$upper['relegate_down_count'],(int)$lower['promote_up_count'],
                    intdiv(count($top),2),intdiv(count($bottom),2));
                if ($allowUnfinishedPreview || !$slots || min(array_column($top,'played'))<1 || min(array_column($bottom,'played'))<1) continue;
                $promotedRows=array_slice($bottom,0,$slots);
                $up=array_map('intval',array_column($promotedRows,'verein_id'));
                foreach ($promotedRows as $promoted) {
                    $promotions[]=['club'=>(int)$promoted['verein_id'],'league'=>$downId,'season'=>(int)$promoted['saison_id']];
                }
                $down=array_map('intval',array_column(array_slice($top,-$slots),'verein_id'));
                $placed[$upId]=[...array_values(array_diff($placed[$upId],$down)),...$up];
                $placed[$downId]=[...array_values(array_diff($placed[$downId],$up)),...$down];
            }
        }
        $existing=$season>0?$q("SELECT M.id,M.saison_id,M.youth_league_id,M.verein_id FROM youth_league_membership M
            JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND M.youth_league_id IN ($marks)
            ORDER BY M.id".($locked?' FOR UPDATE':''),[$cycle,...$managed]):[];
        $pinned=$anchors=[];
        foreach ($existing as $row) {
            $club=(int)$row['verein_id'];
            $league=(int)$row['youth_league_id'];
            $anchor=(int)$row['saison_id'];
            if (isset($pinned[$club]) || !isset($ratings[$club])) {
                throw new DomainException($nation.' hat eine doppelte oder ungültige Zuordnung für Verein '.$club.'.');
            }
            if (isset($anchors[$league]) && $anchors[$league]!==$anchor) {
                throw new DomainException($nation.' · Dieselbe Jugendliga ('.$league.') nutzt mehrere Saisonreferenzen.');
            }
            $anchors[$league]=$anchor;
            $pinned[$club]=$league;
        }
        $reserved=self::integrityReady($db)?$q("SELECT verein_id,youth_league_id FROM rmd_youth_assignment_pending
            WHERE youth_league_id IN ($marks) ORDER BY verein_id".($locked?' FOR UPDATE':''),$managed):[];
        foreach ($placed as &$teams) $teams=array_values(array_diff($teams,array_keys($pinned)));
        unset($teams);
        $resize=false;
        if ($previous) foreach ($leagues as $league) {
            $leagueId=(int)$league['id'];
            if (!in_array($league['rmd_code'],['U19-PL','U19-CH','U19-DH','U19-LN'],true)) continue;
            $max=max(0,(int)$league['rmd_capacity']-count(array_keys($pinned,$leagueId,true)));
            if (count($placed[$leagueId])>$max) {
                $placed[$leagueId]=array_slice($placed[$leagueId],0,$max);
                $resize=true;
            }
        }
        foreach ($pinned as $club=>$league) $placed[$league][]=$club;
        $pending=array_values(array_diff($teamIds,...array_values($placed)));
        if (!$previous) {
            foreach ($reserved as $row) {
                $club=(int)$row['verein_id'];
                $league=(int)$row['youth_league_id'];
                $capacity=(int)($leagues[array_search($league,$managed,true)]['rmd_capacity']);
                if (!in_array($club,$pending,true) || count($placed[$league])>=$capacity) continue;
                $placed[$league][]=$club;
                $pending=array_values(array_diff($pending,[$club]));
            }
            usort($pending,static fn($left,$right)=>($ratings[$right]['score']<=>$ratings[$left]['score'])
                ?: strcmp((string)$ratings[$left]['name'],(string)$ratings[$right]['name']) ?: ($left<=>$right));
        }
        $lowest=end($managed);
        $underfilled=count($pending)<array_sum(array_column($leagues,'rmd_capacity'));
        foreach ($leagues as $offset=>$league) {
            $id=(int)$league['id'];
            if ($previous && !$resize && $id!==$lowest) continue;
            $vacancies=max(0,(int)$league['rmd_capacity']-count($placed[$id]));
            if ($underfilled && !$previous && !$pinned && !$reserved && count($leagues)>1) {
                $vacancies=min($vacancies,(int)ceil(count($pending)/(count($leagues)-$offset)));
            }
            $placed[$id]=[...$placed[$id],...array_splice($pending,0,$vacancies)];
        }
        return ['leagues'=>$leagues,'placed'=>$placed,'ratings'=>$ratings,'initial'=>$previous===0,'promotions'=>$promotions,
            'waiting'=>$pending,'existing'=>$pinned,'season'=>$season,'leagueSeasons'=>$anchors+array_fill_keys($managed,$season)];
    }

    private static function ratings(DbConnection $db,array $clubs,int $start): array {
        $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $ids=array_map('intval',array_column($clubs,'id'));
        if (!$ids) return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $eligible=YouthInternationalCompetition::assess($db,$ids,$start);
        $academy=$q("SHOW TABLES LIKE 'youth_academy'")
            ?array_column($q("SELECT team_id,training_quality FROM youth_academy WHERE team_id IN ($marks)",$ids),'training_quality','team_id'):[];
        $players=[];
        foreach ($q("SELECT id,team_id,strength,position,position_main FROM youthplayer WHERE team_id IN ($marks) ORDER BY strength DESC,id",$ids) as $player) {
            $players[(int)$player['team_id']][]=$player;
        }
        $ratings=[];
        foreach ($clubs as $club) {
            $id=(int)$club['id'];
            $permitted=array_fill_keys(array_column($eligible[$id]['eligible'],0),true);
            $top=[];
            foreach ($players[$id]??[] as $player) {
                if (!isset($permitted[$player['id']])) continue;
                $top[]=max(0,min(100,(float)$player['strength']));
                if (count($top)===18) break;
            }
            $available=count($permitted);
            $weighted=$top?70*array_sum($top)/count($top):0;
            $weight=$top?70:0;
            foreach ([[20,$academy[$id]??null],[10,$club['reputation']??null]] as [$factor,$value]) {
                if ($value===null) continue;
                $weighted+=$factor*max(0,min(100,(float)$value));
                $weight+=$factor;
            }
            $issues=$eligible[$id]['issues'];
            $active=(string)$club['status']==='1';
            if (!$active) $issues[]='Profiverein ist inaktiv';
            if ($available>=YouthInternationalCompetition::MIN_PLAYERS && $available<11) $issues[]='Weniger als elf spielberechtigte Spieler';
            $ratings[$id]=['name'=>$club['name'],'score'=>$weight?round($weighted/$weight,3):0,
                'eligible'=>$available,'fit'=>$active && $available>=YouthInternationalCompetition::MIN_PLAYERS
                    && $eligible[$id]['goalkeepers']>0,'issues'=>$issues,
                'active'=>$active,'has_team'=>(bool)($club['has_squad']||$club['has_youth_team']),
                'has_squad'=>(bool)$club['has_squad'],'players'=>count($players[$id]??[])];
        }
        return $ratings;
    }

    public static function freeMatchDate(DbConnection $db,int $season,int $timestamp,string $time,array $teams,bool $againstInternational): int {
        if (!self::ready($db) || !$teams) return $timestamp;
        $query=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
        $cycle=(int)($query('SELECT season_cycle_id FROM saison WHERE id=?',[$season])[0]['season_cycle_id']??0);
        if (!$cycle) return $timestamp;
        $marks=implode(',',array_fill(0,count($teams),'?'));
        $filter=$againstInternational?'M.international_phase IS NOT NULL':"M.youth_league_match='1' AND M.international_phase IS NULL";
        for ($offset=0;$offset<366;$offset++) {
            $day=RmdCompetitionTimes::shift($timestamp,$offset,'00:00');
            $end=RmdCompetitionTimes::shift($day,1,'00:00');
            if (!$query("SELECT 1 FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
                WHERE S.season_cycle_id=? AND M.matchdate>=? AND M.matchdate<? AND $filter
                AND (M.home_team_id IN ($marks) OR M.guest_team_id IN ($marks)) LIMIT 1",[$cycle,$day,$end,...$teams,...$teams])) {
                return RmdCompetitionTimes::shift($timestamp,$offset,$time);
            }
        }
        throw new DomainException('Innerhalb eines Jahres ist kein gemeinsamer Jugendspieltag frei.');
    }

    public static function validate(array $plan,bool $allowPartial=false): void {
        foreach ($plan['leagues']??[] as $league) {
            $teams=$plan['placed'][(int)$league['id']];
            $count=count($teams);
            if ($count<2 || $count>(int)$league['rmd_capacity']) {
                throw new DomainException($league['land'].' · '.$league['name'].' benötigt mindestens zwei zugeordnete Mannschaften innerhalb der Sollgröße.');
            }
            if ($plan['initial'] && count($plan['leagues'])>1 && !$allowPartial && $count!==(int)$league['rmd_capacity']) {
                throw new DomainException($league['land'].' · '.$league['name'].' ist noch nicht vollständig besetzt ('.$count.' / '.$league['rmd_capacity'].').');
            }
        }
    }

    public static function lockNation(DbConnection $db,string $nation): void {
        RmdSpotlightService::query($db,'SELECT id FROM youth_league WHERE land=? ORDER BY id FOR UPDATE',[$nation]);
    }

    private static function transaction(DbConnection $db,callable $work): mixed {
        return TrainingCenterService::inTransaction($db)?$work():TrainingCenterService::atomic($db,$work);
    }

    public static function assign(DbConnection $db,string $nation,int $season,int $start,array $leagueIds=[],
        ?WebSoccer $website=null,bool $allowPartial=false): array {
        return self::transaction($db,static function()use($db,$nation,$season,$start,$leagueIds,$website,$allowPartial) {
            $nation=self::canonicalNation($nation);
            self::lockNation($db,$nation);
            $scope=self::cycleScope($db,$season);
            if (!$scope || $scope['land']!==$nation || $scope['beendet']==='1') {
                throw new DomainException('Für '.$nation.' ist eine offene Spielweltsaison erforderlich.');
            }
            if (self::fixturesExist($db,$nation,(int)$scope['cycle'])) {
                $leagues=self::leagues($db,$nation);
                if (!$leagues) return [];
                $ids=array_map('intval',array_column($leagues,'id'));
                $marks=implode(',',array_fill(0,count($ids),'?'));
                $placed=array_fill_keys($ids,[]);
                $anchors=[];
                foreach (RmdSpotlightService::query($db,"SELECT M.youth_league_id,M.verein_id,M.saison_id
                    FROM youth_league_membership M JOIN saison S ON S.id=M.saison_id
                    WHERE S.season_cycle_id=? AND M.youth_league_id IN ($marks) ORDER BY M.id",
                    [(int)$scope['cycle'],...$ids]) as $row) {
                    $id=(int)$row['youth_league_id'];
                    $anchor=(int)$row['saison_id'];
                    if (isset($anchors[$id]) && $anchors[$id]!==$anchor) {
                        throw new DomainException($nation.' · Dieselbe Jugendliga ('.$id.') nutzt mehrere Saisonreferenzen.');
                    }
                    $anchors[$id]=$anchor;
                    $placed[$id][]=(int)$row['verein_id'];
                }
                return ['placed'=>$placed,'season'=>$season,'leagueSeasons'=>$anchors+array_fill_keys($ids,$season)];
            }
            if (self::integrityReady($db)) {
                $conflict=RmdSpotlightService::query($db,"SELECT M.verein_id FROM youth_league_membership M
                    JOIN verein V ON V.id=M.verein_id JOIN liga L ON L.id=V.liga_id
                    LEFT JOIN youth_league Y ON Y.id=M.youth_league_id
                    WHERE M.season_cycle_id=? AND L.land=? AND (Y.id IS NULL OR Y.land<>? OR Y.rmd_code IS NULL) LIMIT 1",
                    [(int)$scope['cycle'],$nation,$nation]);
                if ($conflict) throw new DomainException($nation.' · Verein '.$conflict[0]['verein_id'].' besitzt eine abweichende nationale Jugendzuordnung.');
            }
            $plan=self::plan($db,$nation,$season,$start,$leagueIds,false,true);
            if (!$plan) return [];
            self::validate($plan,$allowPartial);
            self::apply($db,$nation,$plan,$website);
            if (self::integrityReady($db)) foreach ($plan['waiting'] as $team) {
                RmdSpotlightService::query($db,'INSERT INTO rmd_youth_assignment_pending(verein_id) VALUES (?)
                    ON DUPLICATE KEY UPDATE youth_league_id=NULL',[$team]);
            }
            return $plan;
        });
    }

    private static function apply(DbConnection $db,string $nation,array $plan,?WebSoccer $website=null): int {
        $count=0;
        foreach ($plan['placed'] as $league=>$teams) {
            foreach ($teams as $team) {
                if (!isset($plan['existing'][$team])) {
                    if (!self::insertMembership($db,$league,$team,$plan['leagueSeasons'][$league])) {
                        throw new DomainException($nation.' · Verein '.$team.' gehört bereits einer nationalen Jugendliga an.');
                    }
                    $count++;
                }
                if (self::integrityReady($db)) {
                    RmdSpotlightService::query($db,'DELETE FROM rmd_youth_assignment_pending WHERE verein_id=?',[$team]);
                }
            }
        }
        foreach ($plan['promotions'] as $promotion) {
            $snapshot=RmdCompetitionRewards::snapshot($db,$promotion['season'],'youth',(string)$promotion['league']);
            if (!$snapshot || empty($snapshot['promotion'])) continue;
            CompetitionPrizeService::credit($website??WebSoccer::getInstance(),$db,$promotion['club'],(int)$snapshot['promotion'],
                'youth_league_reward_subject','Jugend-Aufstiegsprämie','youth_promotion',$promotion['league'],$promotion['season'],
                'promotion:'.$promotion['league'],true);
        }
        return $count;
    }

    public static function openSeason(DbConnection $db,string $nation): int {
        $ids=self::seniorLeagueIds($db,$nation);
        if (!$ids) return 0;
        $marks=implode(',',array_fill(0,count($ids),'?'));
        return (int)(RmdSpotlightService::query($db,"SELECT S.id FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id
            WHERE S.liga_id IN ($marks) AND S.beendet='0'
            AND C.status IN ('setup','active','running') ORDER BY C.id DESC,S.id LIMIT 1",$ids)[0]['id']??0);
    }

    public static function prepare(DbConnection $db,string $nation,int $now,bool $write=false): array {
        $nation=self::canonicalNation($nation);
        if (!self::integrityReady($db)) return [];
        $work=static function()use($db,$nation,$now,$write) {
            if ($write) self::lockNation($db,$nation);
            $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
            $season=self::openSeason($db,$nation);
            $scope=self::cycleScope($db,$season);
            $fixed=$scope && ($scope['status']!=='setup' || self::fixturesExist($db,$nation,(int)$scope['cycle']));
            $current=$scope?$q('SELECT M.verein_id,M.youth_league_id FROM youth_league_membership M
                JOIN youth_league Y ON Y.id=M.youth_league_id WHERE M.season_cycle_id=? AND Y.land=?'
                .($write?' FOR UPDATE':''),[(int)$scope['cycle'],$nation]):[];
            $current=array_map('intval',array_column($current,'youth_league_id','verein_id'));
            $plan=self::plan($db,$nation,$fixed?0:$season,$fixed?$now:((int)($scope['start_date']??0)?:$now),
                self::seniorLeagueIds($db,$nation),$fixed,$write);
            if (!$plan) return [];
            $plan['fixed']=(bool)$fixed;
            $plan['current']=$current;
            $plan['pending']=[];
            $plan['added']=0;
            $plan['reserved']=0;
            $planned=[];
            foreach ($plan['placed'] as $division=>$teams) {
                foreach ($teams as $team) $planned[$team]=$division;
            }
            $capacity=array_sum(array_column($plan['leagues'],'rmd_capacity'));
            $complete=count($plan['leagues'])===1 || count($planned)===$capacity;
            $storedAssignments=array_column($q("SELECT P.* FROM rmd_youth_assignment_pending P JOIN youth_league Y ON Y.id=P.youth_league_id
                WHERE Y.land=?".($write?' FOR UPDATE':''),[$nation]),null,'verein_id');
            $first=$plan['leagues'][0];
            $firstId=(int)$first['id'];
            $firstReserved=count(array_filter($storedAssignments,static fn($row)=>(int)$row['youth_league_id']===$firstId
                && ($planned[(int)$row['verein_id']]??0)===$firstId));
            // An already filled top division anchors the initial ranking when the lower division is added.
            $expanding=in_array($first['rmd_code'],['U19-CH1','U19-SL'],true) && $firstReserved>=(int)$first['rmd_capacity'];
            $plan['can_apply']=$season && !$fixed && $plan['initial'] && $complete;
            $allowReservation=!$season && $plan['initial'] && ($complete || $expanding);
            if ($write && $plan['can_apply']) $plan['added']=self::apply($db,$nation,$plan);
            foreach ($plan['ratings'] as $team=>$rating) {
                if (isset($current[$team]) || !$rating['active'] || !$rating['has_team']) continue;
                if ($write && $plan['can_apply'] && isset($planned[$team])) continue;
                $target=$allowReservation?($planned[$team]??null):($storedAssignments[$team]['youth_league_id']??null);
                if ($write) {
                    $q('INSERT INTO rmd_youth_assignment_pending(verein_id,youth_league_id) VALUES (?,?)
                        ON DUPLICATE KEY UPDATE youth_league_id=?',[$team,$target,$target]);
                    if ($target) $plan['reserved']++;
                }
                $stored=$write?['youth_league_id'=>$target]:($storedAssignments[$team]??null);
                $plan['pending'][$team]=$stored;
            }
            return $plan;
        };
        return $write?self::transaction($db,$work):$work();
    }

    private static function importedYouthTeam(DbConnection $db): string {
        if (!RmdSpotlightService::query($db,"SHOW TABLES LIKE 'external_import_mapping'")) return '0';
        return "EXISTS (SELECT 1 FROM external_import_mapping I
            WHERE (I.internal_id=V.id OR (V.transfermarkt_verein_id>0 AND CAST(I.match_key AS BINARY)=CAST(V.transfermarkt_verein_id AS BINARY)))
            AND I.internal_type='verein' AND I.source='transfermarkt' AND I.entity_type='club_squad'
            AND (JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(I.payload_json),I.payload_json,NULL),'$.type'))='youth'
                OR JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(I.payload_json),I.payload_json,NULL),'$.youth_source'))='true'))";
    }

    public static function noticeSquad(DbConnection $db,int $club,int $now): void {
        if (!$club || !self::integrityReady($db)) return;
        $importedYouth=self::importedYouthTeam($db);
        $row=RmdSpotlightService::query($db,"SELECT L.* FROM verein V JOIN liga L ON L.id=V.liga_id
            WHERE V.id=? AND V.status=1 AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.team_type,'first')='first' AND COALESCE(V.nationalteam,'0')='0'
            AND (EXISTS (SELECT 1 FROM youthplayer Y WHERE Y.team_id=V.id)
                OR EXISTS (SELECT 1 FROM verein J WHERE J.parent_club_id=V.id AND J.team_type='u19')
                OR {$importedYouth})",[$club])[0]??null;
        if (!$row) return;
        $nation=self::canonicalNation(RmdTestSquadService::leagueNation($row));
        $leagues=self::leagues($db,$nation);
        if (!$leagues) return;
        if (count($leagues)===1) {
            self::prepare($db,$nation,$now,true);
            return;
        }
        self::transaction($db,static function()use($db,$club,$nation) {
            self::lockNation($db,$nation);
            $season=self::openSeason($db,$nation);
            $cycle=(int)(self::cycleScope($db,$season)['cycle']??0);
            if ($cycle && RmdSpotlightService::query($db,'SELECT 1 FROM youth_league_membership WHERE season_cycle_id=? AND verein_id=?',[$cycle,$club])) return;
            RmdSpotlightService::query($db,'INSERT INTO rmd_youth_assignment_pending(verein_id) VALUES (?) ON DUPLICATE KEY UPDATE verein_id=verein_id',[$club]);
        });
    }

    /** Corrects a membership when the published schedule proves the intended division. */
    public static function repairPublished(DbConnection $db,int $target,int $season,int $club,int $source): int {
        if (!self::integrityReady($db) || $source<1 || $target<1 || $source===$target || $club<1) {
            throw new DomainException('Bitte Mannschaft, Ausgangsliga und abweichende Zielliga auswählen.');
        }
        return self::transaction($db,static function()use($db,$target,$season,$club,$source) {
            $scope=self::cycleScope($db,$season);
            $nation=$scope['land']??'';
            if (!$nation) throw new DomainException('Keine offene Spielweltsaison gefunden.');
            $nation=self::canonicalNation($nation);
            self::lockNation($db,$nation);
            $scope=self::cycleScope($db,$season);
            if ($scope['beendet']==='1' || !in_array($scope['status'],['setup','active','running'],true)) {
                throw new DomainException('Abgeschlossene Spielzeiten können hier nicht geändert werden.');
            }
            $cycle=(int)$scope['cycle'];
            $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
            $divisions=array_column(self::leagues($db,$nation),null,'id');
            $clubRows=array_column(self::clubs($db,$nation),null,'id');
            if (!isset($divisions[$source],$divisions[$target],$clubRows[$club])) {
                throw new DomainException('Mannschaft und beide Ligen müssen zur selben nationalen Jugendstruktur gehören.');
            }
            $members=$q('SELECT * FROM youth_league_membership WHERE season_cycle_id=? AND (youth_league_id IN (?,?) OR verein_id=?) FOR UPDATE',
                [$cycle,$source,$target,$club]);
            $current=array_column($members,null,'verein_id')[$club]??null;
            if (!$current || (int)$current['youth_league_id']!==$source) {
                throw new DomainException('Die bestätigte Ausgangsliga stimmt nicht.');
            }
            $targetMembers=[];
            $sourceMembers=[];
            $teams=[$source=>[],$target=>[]];
            $anchors=[];
            foreach ($q("SELECT Y.youth_league_id,Y.youth_saison_id,Y.home_team_id,Y.guest_team_id
                FROM youthmatch Y JOIN saison S ON S.id=Y.youth_saison_id
                WHERE S.season_cycle_id=? AND Y.youth_league_id IN (?,?) AND Y.youth_league_match='1'",[$cycle,$source,$target]) as $match) {
                $id=(int)$match['youth_league_id'];
                $anchor=(int)$match['youth_saison_id'];
                if (isset($anchors[$id]) && $anchors[$id]!==$anchor) {
                    throw new DomainException('Ein Spielplan verwendet mehrere Saisonreferenzen.');
                }
                $anchors[$id]=$anchor;
                $teams[$id][(int)$match['home_team_id']]=true;
                $teams[$id][(int)$match['guest_team_id']]=true;
            }
            foreach ($members as $row) {
                $id=(int)$row['youth_league_id'];
                $team=(int)$row['verein_id'];
                if ($team===$club) continue;
                if ($id===$target) $targetMembers[$team]=true;
                if ($id===$source) $sourceMembers[$team]=true;
                if ((int)($anchors[$id]??$row['saison_id'])!==(int)$row['saison_id']) {
                    throw new DomainException('Eine weitere Zuordnung passt nicht zur Saisonreferenz des Spielplans.');
                }
            }
            $targetMembers[$club]=true;
            if (isset($teams[$source][$club]) || !isset($teams[$target][$club])
                || array_diff_key($teams[$target],$targetMembers) || array_diff_key($targetMembers,$teams[$target])
                || ($teams[$source] && (array_diff_key($teams[$source],$sourceMembers) || array_diff_key($sourceMembers,$teams[$source])))
                || count($targetMembers)>(int)$divisions[$target]['rmd_capacity']) {
                throw new DomainException('Die Änderung lässt sich anhand der veröffentlichten Spielpläne nicht eindeutig bestätigen.');
            }
            $conflictingResults=$q('SELECT 1 FROM youth_league_standings T JOIN saison S ON S.id=T.saison_id
                WHERE S.season_cycle_id=? AND T.verein_id=? AND (T.played>0 OR T.points<>0)
                AND (T.youth_league_id<>? OR T.saison_id<>?) LIMIT 1',[$cycle,$club,$target,$anchors[$target]]);
            if ($conflictingResults) throw new DomainException('Für die Mannschaft liegen widersprüchliche Tabellenwerte vor.');
            $q('UPDATE youth_league_membership SET youth_league_id=?,saison_id=? WHERE id=?',[$target,$anchors[$target],(int)$current['id']]);
            return 1;
        });
    }

    public static function manual(DbConnection $db,int $target,int $season,array $clubs,int $source=0): int {
        if (!self::integrityReady($db)) throw new DomainException('Die Datenbankmigration für Jugendzuordnungen fehlt.');
        $clubs=array_map(static fn($id)=>filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]),$clubs);
        if (!$clubs || in_array(false,$clubs,true)) throw new DomainException('Bitte mindestens eine gültige Mannschaft auswählen.');
        $clubs=array_values(array_unique($clubs));
        $scope=self::cycleScope($db,$season);
        $nation=$scope['land']??'';
        if (!$nation || $scope['beendet']==='1' || $scope['status']!=='setup') throw new DomainException('Bitte eine Spielweltsaison in Vorbereitung auswählen.');
        return self::transaction($db,static function()use($db,$target,$season,$clubs,$source,$scope,$nation) {
            self::lockNation($db,$nation);
            $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
            $league=$q('SELECT id,rmd_capacity FROM youth_league WHERE id=? AND land=?',[$target,$nation])[0]??null;
            $live=self::cycleScope($db,$season);
            if (!$league || ($live['status']??'')!=='setup' || ($live['beendet']??'1')==='1'
                || self::fixturesExist($db,$nation,(int)$scope['cycle'])) {
                throw new DomainException('Saison oder Spielplan ist verbindlich. Die Zuordnung kann hier nicht geändert werden.');
            }
            if ($source && !$q('SELECT id FROM youth_league WHERE id=? AND land=?',[$source,$nation])) {
                throw new DomainException('Die Ausgangsliga muss zur gewählten Nation gehören.');
            }
            $allowed=[];
            foreach (self::clubs($db,$nation) as $row) {
                $allowed[(int)$row['id']]=(string)$row['status']==='1' && ($row['has_squad']||$row['has_youth_team']);
            }
            $rows=$q('SELECT id,verein_id,youth_league_id,saison_id FROM youth_league_membership WHERE season_cycle_id=? FOR UPDATE',[(int)$scope['cycle']]);
            $assigned=array_column($rows,null,'verein_id');
            $anchors=array_values(array_unique(array_column(array_filter($rows,static fn($row)=>
                (int)$row['youth_league_id']===$target),'saison_id')));
            if (count($anchors)>1) throw new DomainException('Die gewählten Ligen verwenden unterschiedliche Saisonreferenzen.');
            $season=(int)($anchors[0]??$season);
            $capacity=(int)($league['rmd_capacity']??0);
            $count=count(array_filter($rows,static fn($row)=>(int)$row['youth_league_id']===$target));
            $changed=0;
            foreach ($clubs as $club) {
                if (empty($allowed[$club])) throw new DomainException('Verein '.$club.' besitzt keinen passenden Jugendkader.');

                $current=$assigned[$club]??null;
                if ((int)($current['youth_league_id']??0)===$target) continue;
                if ($source && (int)($current['youth_league_id']??0)!==$source) {
                    throw new DomainException('Die bestätigte Ausgangsliga stimmt für Verein '.$club.' nicht mehr.');
                }
                if ($current && !$source) throw new DomainException('Verein '.$club.' ist bereits national zugeordnet.');
                if ($capacity && $count>=$capacity) throw new DomainException('Die Liga hat keine weiteren freien Plätze.');
                if ($current) {
                    $q('UPDATE youth_league_membership SET youth_league_id=?,saison_id=? WHERE id=?',
                        [$target,$season,(int)$current['id']]);
                } elseif (!self::insertMembership($db,$target,$club,$season)) {
                    throw new DomainException('Verein '.$club.' wurde bereits national zugeordnet.');
                }
                $q('DELETE FROM rmd_youth_assignment_pending WHERE verein_id=?',[$club]);
                $changed++;
                $count++;
            }
            return $changed;
        });
    }
}
