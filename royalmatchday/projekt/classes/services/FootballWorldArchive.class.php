<?php

final class FootballWorldArchive {
    public const MIGRATION = '202612070002';

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public const RFI_MIGRATION = '202612190002';

    public static function rfiReady(DbConnection $db): bool {
        return self::ready($db) && DatabaseMigrationService::isMigrationApplied($db,self::RFI_MIGRATION);
    }

    /** Called with the final table intact, before league moves or resets. */
    public static function captureLeague(DbConnection $db,int $season,int $cycle,int $league): void {
        if (!$cycle || !self::ready($db)) return;
        $query = [RmdSpotlightService::class,'query'];
        RmdCommunityAwards::transaction($db,static function() use ($db,$query,$season,$cycle,$league): void {
            $locked = $query($db,"SELECT S.id,L.land,L.name FROM saison S JOIN liga L ON L.id=S.liga_id
                WHERE S.id=? AND S.season_cycle_id=? AND L.id=? AND COALESCE(L.is_reserve,0)=0
                AND ".LeagueVisibilityService::publicLeagueWhere('L').' FOR UPDATE',[$season,$cycle,$league])[0] ?? null;
            if (!$locked || $query($db,'SELECT season_id FROM rmd_world_league_close WHERE season_id=?',[$season])) return;
            $time = (int)getNowAsTimestamp();
            $country = FootballWorldService::country($locked);
            $query($db,"INSERT INTO rmd_world_club_snapshot
                (cycle_id,club_id,league_id,country_code,club_name,league_name,club_picture,squad_players,
                 market_value,capacity,table_rank,points,goals_for,goals_against,manager_assigned,captured_at)
                SELECT ?,V.id,?, ?, V.name,?,COALESCE(V.bild,''),COALESCE(P.players,0),COALESCE(P.market_value,0),
                    CASE WHEN T.id IS NOT NULL THEN COALESCE(T.p_steh,0)+COALESCE(T.p_sitz,0) END,
                    ROW_NUMBER() OVER (ORDER BY V.sa_punkte DESC,V.sa_tore-V.sa_gegentore DESC,
                        V.sa_siege DESC,V.sa_unentschieden DESC,V.sa_tore DESC,V.id),
                    COALESCE(V.sa_punkte,0),COALESCE(V.sa_tore,0),COALESCE(V.sa_gegentore,0),
                    (COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)>0),?
                FROM verein V LEFT JOIN stadion T ON T.id=V.stadion_id
                LEFT JOIN (SELECT P.verein_id,COUNT(*) AS players,SUM(GREATEST(0,COALESCE(P.marktwert,0))) AS market_value
                    FROM spieler P JOIN verein R ON R.id=P.verein_id WHERE R.liga_id=? AND P.status=1 GROUP BY P.verein_id) P ON P.verein_id=V.id
                WHERE V.liga_id=? AND V.status=1 AND V.nationalteam<>'1' AND COALESCE(V.is_reserve,0)=0 AND V.sa_spiele>0",
                [$cycle,$league,$country,$locked['name'],$time,$league,$league]);
            if (self::rfiReady($db)) {
                $query($db,"UPDATE rmd_world_club_snapshot A JOIN verein V ON V.id=A.club_id
                    SET A.manager_id=COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)
                    WHERE A.cycle_id=? AND A.league_id=?",[$cycle,$league]);
                $query($db,"INSERT INTO rmd_world_player_snapshot
                    (cycle_id,player_id,club_id,player_name,picture,position,strength,market_value)
                    SELECT A.cycle_id,P.id,P.verein_id,
                        COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))),
                        COALESCE(P.picture,''),COALESCE(P.position,''),P.w_staerke,P.marktwert
                    FROM rmd_world_club_snapshot A JOIN spieler P ON P.verein_id=A.club_id
                    WHERE A.cycle_id=? AND A.league_id=? AND P.status=1 AND P.team_type='first'",[$cycle,$league]);
            }
            $query($db,'INSERT INTO rmd_world_league_close (season_id,cycle_id,league_id,captured_at) VALUES (?,?,?,?)',[$season,$cycle,$league,$time]);
        });
    }

    /** Seal at the end of the cycle. Older cycles without original league data stay unsealed. */
    public static function finalize(DbConnection $db,int $cycle): ?array {
        if (!$cycle || !self::ready($db)) return null;
        $query = [RmdSpotlightService::class,'query'];
        $snapshot = null;
        RmdCommunityAwards::transaction($db,static function() use ($db,$query,$cycle,&$snapshot): void {
            $state = $query($db,'SELECT id,start_date,completed_at,status FROM season_cycle WHERE id=? FOR UPDATE',[$cycle])[0] ?? null;
            if (!$state || $state['status']==='setup') return;
            $saved = $query($db,'SELECT * FROM rmd_world_season_snapshot WHERE cycle_id=?',[$cycle])[0] ?? null;
            if ($saved) {
                $snapshot = $saved;
                return;
            }
            $counts = $query($db,"SELECT COUNT(*) AS expected,COUNT(A.season_id) AS captured,
                SUM(CASE WHEN COALESCE(S.beendet,'0')='1' THEN 0 ELSE 1 END) AS pending
                FROM saison S JOIN liga L ON L.id=S.liga_id LEFT JOIN rmd_world_league_close A ON A.season_id=S.id
                WHERE S.season_cycle_id=? AND COALESCE(L.is_reserve,0)=0 AND ".LeagueVisibilityService::publicLeagueWhere('L'),[$cycle])[0];
            if (!$counts['expected'] || $counts['expected']!==$counts['captured'] || $counts['pending']) return;
            if ($query($db,"SELECT S.id FROM saison S WHERE S.season_cycle_id=? AND COALESCE(S.beendet,'0')<>'1' LIMIT 1",[$cycle])) return;
            $now = (int)getNowAsTimestamp();
            $from = (int)$state['start_date'];
            $cutoff = min($now,(int)($state['completed_at'] ?: $now));
            $site = new PublicWebsiteService($db,null);
            self::captureFinance($db,$site,$cycle,$from,$cutoff);
            self::captureTransfers($db,$site,$cycle,$from,$cutoff);
            $matches = $query($db,"SELECT M.id,M.home_tore,M.gast_tore,M.datum,M.spieltyp,M.pokalname,M.pokalrunde,
                H.club_name AS home_name,G.club_name AS guest_name,H.club_id AS home_id,G.club_id AS away_id,
                H.league_id AS home_league,G.league_id AS away_league"
                .($site->rows("SHOW COLUMNS FROM spiel LIKE 'winner_team_id'")?', M.winner_team_id':', 0 AS winner_team_id')
                ." FROM spiel M JOIN saison S ON S.id=M.saison_id
                JOIN rmd_world_club_snapshot H ON H.cycle_id=S.season_cycle_id AND H.club_id=M.home_verein
                JOIN rmd_world_club_snapshot G ON G.cycle_id=S.season_cycle_id AND G.club_id=M.gast_verein
                WHERE S.season_cycle_id=? AND M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
                AND M.datum BETWEEN 1 AND ? ORDER BY M.datum DESC,M.id DESC",[$cycle,$cutoff]);
            $results = ['records'=>[],'cup_finals'=>[],'fixtures'=>[],'recent_matches'=>array_slice($matches,0,50)];
            foreach ($matches as $match) {
                $fixture = 'f'.$match['home_league'].':'.$match['away_league'];
                $results['fixtures'][$fixture] = ($results['fixtures'][$fixture] ?? 0)+1;
                $total = (int)$match['home_tore']+(int)$match['gast_tore'];
                $previous = $results['records'][$fixture] ?? null;
                if (!$previous || $total>$previous['goals'] ||
                    ($total===$previous['goals'] && [$match['datum'],$match['id']]<[$previous['datum'],$previous['id']])) {
                    $results['records'][$fixture] = $match+['goals'=>$total];
                }
                if ($match['spieltyp']!=='Pokalspiel' || $match['pokalrunde']!=='Finale' || !$match['pokalname']) continue;
                $winner = (int)$match['winner_team_id'];
                if (!$winner && (int)$match['home_tore']!==(int)$match['gast_tore']) {
                    $winner = (int)($match['home_tore']>$match['gast_tore']?$match['home_id']:$match['away_id']);
                }
                if (in_array($winner,[(int)$match['home_id'],(int)$match['away_id']],true)) {
                    $results['cup_finals'][] = $match+['winner'=>$winner];
                }
            }
            $clubs = array_column(self::clubs($db,$cycle),null,'team_id');
            $indexMatches = [];
            foreach ($matches as $match) {
                if ($match['home_tore']===null || $match['gast_tore']===null ||
                    !isset($clubs[$match['home_id']],$clubs[$match['away_id']])) continue;
                $indexMatches[] = $match+['home_verein'=>$match['home_id'],'gast_verein'=>$match['away_id']];
            }
            $results['club_power'] = array_map(static fn($rating)=>array_intersect_key($rating,array_flip(
                ['team_id','score','factors','matches','international_matches','weight'])),
                FootballWorldAnalytics::power($clubs,$indexMatches));
            $row = ['cycle_id'=>$cycle,'captured_at'=>$now,'cutoff_at'=>$cutoff,'match_count'=>count($matches),
                'results'=>json_encode($results,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
            $query($db,'INSERT INTO rmd_world_season_snapshot (cycle_id,captured_at,cutoff_at,match_count,results) VALUES (?,?,?,?,?)',array_values($row));
            $snapshot = $row;
        });
        return $snapshot;
    }

    private static function captureFinance(DbConnection $db,PublicWebsiteService $site,int $cycle,int $from,int $until): void {
        $ledger = $from && $site->tableExists('konto');
        $totals = $ledger ? 'COALESCE(K.income,0),COALESCE(K.expense,0)' : 'NULL,NULL';
        $join = $ledger ? 'LEFT JOIN (SELECT K.verein_id,SUM(GREATEST(K.betrag,0)) AS income,SUM(GREATEST(-K.betrag,0)) AS expense
            FROM konto K JOIN rmd_world_club_snapshot S ON S.club_id=K.verein_id AND S.cycle_id=?
            WHERE K.datum BETWEEN ? AND ? GROUP BY K.verein_id) K ON K.verein_id=A.club_id' : '';
        RmdSpotlightService::query($db,"INSERT INTO rmd_world_club_finance (cycle_id,club_id,budget,booked_income,booked_expense)
            SELECT A.cycle_id,A.club_id,V.finanz_budget,$totals FROM rmd_world_club_snapshot A
            JOIN verein V ON V.id=A.club_id $join WHERE A.cycle_id=?", $ledger?[$cycle,$from,$until,$cycle]:[$cycle]);
    }

    private static function captureTransfers(DbConnection $db,PublicWebsiteService $site,int $cycle,int $from,int $until): void {
        if (!$from || !$site->tableExists('transfer')) return;
        $reverse = $site->rows("SHOW COLUMNS FROM transfer LIKE 'reversed_at'")?' AND COALESCE(T.reversed_at,0)=0':'';
        $loans = $site->rows("SHOW COLUMNS FROM transfer LIKE 'directtransfer_is_loan'")?' AND COALESCE(T.directtransfer_is_loan,0)=0':'';
        $playerColumn=self::rfiReady($db)?',player_id':'';
        $playerId=$playerColumn?',T.spieler_id':'';
        RmdSpotlightService::query($db,"INSERT INTO rmd_world_transfer_snapshot
            (cycle_id,transfer_id,seller_club_id,buyer_club_id,player_name,effective_at,amount$playerColumn)
            SELECT ?,T.id,T.seller_club_id,T.buyer_club_id,
                COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname)),''),T.datum,GREATEST(COALESCE(T.directtransfer_amount,0),0)$playerId
            FROM transfer T JOIN rmd_world_club_snapshot A ON A.club_id=T.seller_club_id AND A.cycle_id=?
            JOIN rmd_world_club_snapshot B ON B.club_id=T.buyer_club_id AND B.cycle_id=A.cycle_id
            JOIN liga L ON L.id=A.league_id JOIN liga R ON R.id=B.league_id
            LEFT JOIN spieler P ON P.id=T.spieler_id
            WHERE T.datum BETWEEN ? AND ? AND A.club_id<>B.club_id
                AND L.public_transfer_access=1 AND R.public_transfer_access=1
                AND COALESCE(T.transfer_youth_promotion,'')=''".$reverse.$loans,[$cycle,$cycle,$from,$until]);
    }

    public static function load(DbConnection $db,int $cycle): ?array {
        if (!$cycle || !self::ready($db)) return null;
        $snapshot = RmdSpotlightService::query($db,'SELECT * FROM rmd_world_season_snapshot WHERE cycle_id=?',[$cycle])[0] ?? null;
        if ($snapshot) $snapshot['results'] = json_decode($snapshot['results'],true,32,JSON_THROW_ON_ERROR);
        return $snapshot;
    }

    public static function clubs(DbConnection $db,int $cycle): array {
        return RmdSpotlightService::query($db,"SELECT A.club_id AS team_id,A.club_name AS team_name,A.league_id,A.league_name,
            A.club_picture AS team_picture,A.squad_players,A.market_value AS squad_marketvalue,A.capacity,A.table_rank,
            A.country_code,A.points,A.goals_for,A.goals_against,A.manager_assigned
            FROM rmd_world_club_snapshot A JOIN liga L ON L.id=A.league_id
            WHERE A.cycle_id=? AND ".LeagueVisibilityService::publicLeagueWhere('L').' ORDER BY A.league_id,A.table_rank',[$cycle]);
    }

    public static function transferRows(DbConnection $db,int $cycle,bool $public): array {
        $site = new PublicWebsiteService($db,null);
        $reverse = $site->tableExists('transfer') && $site->rows("SHOW COLUMNS FROM transfer LIKE 'reversed_at'")
            ? ' AND NOT EXISTS (SELECT 1 FROM transfer T WHERE T.id=A.transfer_id AND T.reversed_at>0)' : '';
        $playerColumn=!$public && self::rfiReady($db)?'A.player_id':'NULL';
        return RmdSpotlightService::query($db,"SELECT A.transfer_id AS id,A.player_name,A.effective_at AS datum,$playerColumn AS player_id,
            ".($public?'NULL':'A.amount')." AS amount,S.club_name AS seller,B.club_name AS buyer,
            S.country_code AS origin,B.country_code AS destination,S.club_id AS seller_id,B.club_id AS buyer_id
            FROM rmd_world_transfer_snapshot A
            JOIN rmd_world_club_snapshot S ON S.cycle_id=A.cycle_id AND S.club_id=A.seller_club_id
            JOIN rmd_world_club_snapshot B ON B.cycle_id=A.cycle_id AND B.club_id=A.buyer_club_id
            JOIN liga L ON L.id=S.league_id JOIN liga R ON R.id=B.league_id
            WHERE A.cycle_id=? AND L.public_transfer_access=1 AND R.public_transfer_access=1 AND "
                .LeagueVisibilityService::publicLeagueWhere('L').' AND '.LeagueVisibilityService::publicLeagueWhere('R').$reverse.'
            ORDER BY A.effective_at DESC,A.transfer_id DESC',[$cycle]);
    }

    /** Only committed moves are historical facts. Older rows may lack their original reason. */
    public static function leagueMoves(DbConnection $db,int $cycle,int $club=0): array {
        if (!self::rfiReady($db)) return [];
        $filter=$club?'M.club_id=?':'M.cycle_id=?';
        return RmdSpotlightService::query($db,"SELECT M.cycle_id,M.club_id,M.source_league_id,M.target_league_id,
            COALESCE(A.club_name,V.name) AS club_name,COALESCE(A.club_picture,V.bild) AS crest,
            COALESCE(M.source_name,A.league_name,S.name) AS source_name,COALESCE(M.target_name,T.name) AS target_name,
            M.source_tier,M.target_tier,M.decision_kind,M.completed_at,A.table_rank,A.points,E.successor_cycle
            FROM rmd_season_execution_move M JOIN season_cycle C ON C.id=M.cycle_id
            JOIN liga S ON S.id=M.source_league_id JOIN liga T ON T.id=M.target_league_id
            LEFT JOIN verein V ON V.id=M.club_id
            LEFT JOIN rmd_world_club_snapshot A ON A.cycle_id=M.cycle_id AND A.club_id=M.club_id
            LEFT JOIN rmd_season_execution E ON E.cycle_id=M.cycle_id
            WHERE $filter AND M.completed_at>0 AND C.status IN ('completed','finished')
              AND S.is_reserve=0 AND T.is_reserve=0 AND (".LeagueVisibilityService::publicLeagueWhere('S')
                .' OR '.LeagueVisibilityService::publicLeagueWhere('T').")
              AND S.visibility_mode<>'disabled' AND T.visibility_mode<>'disabled'
            ORDER BY C.start_date DESC,M.cycle_id DESC,M.completed_at DESC,M.club_id LIMIT 250",[$club?:$cycle]);
    }

    /** Internal squad history only, drawn from sealed seasons and visible leagues. */
    public static function playerHistory(DbConnection $db,int $cycle,int $club,int $player): array {
        if (!self::rfiReady($db) || (!$player && (!$cycle || !$club))) return [];
        $filter=$player?'P.player_id=?':'P.cycle_id=? AND P.club_id=?';
        $order=$player?'C.start_date DESC,P.cycle_id DESC':'P.position,P.player_name,P.player_id';
        return RmdSpotlightService::query($db,"SELECT P.*,A.club_name,A.club_picture,A.league_name,C.name AS season,W.cutoff_at AS recorded_at
            FROM rmd_world_player_snapshot P
            JOIN rmd_world_club_snapshot A ON A.cycle_id=P.cycle_id AND A.club_id=P.club_id
            JOIN rmd_world_season_snapshot W ON W.cycle_id=P.cycle_id
            JOIN season_cycle C ON C.id=P.cycle_id AND C.status IN ('completed','finished')
            JOIN liga L ON L.id=A.league_id WHERE $filter AND ".LeagueVisibilityService::publicLeagueWhere('L')
            ." ORDER BY $order LIMIT 250",$player?[$player]:[$cycle,$club]);
    }

    public static function leagueTitleRecords(DbConnection $db,int $cycle,int $league): array {
        if (!self::ready($db)) return [];
        return RmdSpotlightService::query($db,"SELECT A.club_id,COUNT(DISTINCT S.id) AS titles,
            GROUP_CONCAT(DISTINCT A.cycle_id ORDER BY A.cycle_id DESC) AS seasons,
            MAX(A.cycle_id) AS latest_cycle
            FROM rmd_world_club_snapshot A
            JOIN rmd_world_season_snapshot W ON W.cycle_id=A.cycle_id
            JOIN season_cycle C ON C.id=A.cycle_id AND C.status IN ('completed','finished')
            JOIN saison S ON S.season_cycle_id=A.cycle_id AND S.liga_id=A.league_id AND S.platz_1_id=A.club_id AND S.beendet='1'
            JOIN liga L ON L.id=A.league_id
            WHERE (?=0 OR A.cycle_id=?) AND (?=0 OR A.league_id=?) AND ".LeagueVisibilityService::publicLeagueWhere('L')
            .' GROUP BY A.club_id ORDER BY titles DESC,A.club_id LIMIT 20',[$cycle,$cycle,$league,$league]);
    }

    public static function managerSeasons(DbConnection $db,int $manager): array {
        if (!$manager || !self::rfiReady($db)) return [];
        return RmdSpotlightService::query($db,"SELECT A.cycle_id,A.club_id,A.club_name,A.club_picture,
            A.league_name,A.table_rank,A.points,C.name AS season,U.nick
            FROM rmd_world_club_snapshot A
            JOIN rmd_world_season_snapshot W ON W.cycle_id=A.cycle_id
            JOIN season_cycle C ON C.id=A.cycle_id AND C.status IN ('completed','finished')
            JOIN user U ON U.id=A.manager_id AND U.status=1 JOIN liga L ON L.id=A.league_id
            WHERE A.manager_id=? AND ".LeagueVisibilityService::publicLeagueWhere('L')
            .' ORDER BY C.start_date DESC,A.cycle_id DESC,A.club_id LIMIT 100',[$manager]);
    }

    public static function playerGrowth(DbConnection $db,array $players): array {
        if (!$players || !self::rfiReady($db)) return [];
        $ids=implode(',',array_map('intval',$players));
        return RmdSpotlightService::query($db,"SELECT X.player_id,X.strength,X.previous_strength,X.season,X.previous_season,
            X.strength-X.previous_strength AS improvement FROM (
                SELECT P.player_id,P.strength,C.name AS season,
                    LAG(P.strength) OVER (PARTITION BY P.player_id ORDER BY C.start_date,C.id) AS previous_strength,
                    LAG(C.name) OVER (PARTITION BY P.player_id ORDER BY C.start_date,C.id) AS previous_season,
                    ROW_NUMBER() OVER (PARTITION BY P.player_id ORDER BY C.start_date DESC,C.id DESC) AS sequence
                FROM rmd_world_player_snapshot P JOIN season_cycle C ON C.id=P.cycle_id
                JOIN rmd_world_season_snapshot W ON W.cycle_id=P.cycle_id
                JOIN rmd_world_club_snapshot A ON A.cycle_id=P.cycle_id AND A.club_id=P.club_id
                JOIN liga L ON L.id=A.league_id
                WHERE P.player_id IN ($ids) AND C.status IN ('completed','finished') AND ".LeagueVisibilityService::publicLeagueWhere('L')."
            ) X WHERE X.sequence=1 AND X.strength>X.previous_strength ORDER BY improvement DESC,X.player_id LIMIT 10");
    }

    public static function integrity(DbConnection $db,int $cycle): array {
        if (!$cycle || !self::rfiReady($db)) return [];
        return RmdSpotlightService::query($db,"SELECT
            EXISTS(SELECT 1 FROM rmd_world_season_snapshot W WHERE W.cycle_id=C.id) AS sealed,
            (SELECT COUNT(*) FROM saison S JOIN liga L ON L.id=S.liga_id
                WHERE S.season_cycle_id=C.id AND L.is_reserve=0 AND ".LeagueVisibilityService::publicLeagueWhere('L').") AS expected,
            (SELECT COUNT(*) FROM rmd_world_league_close L WHERE L.cycle_id=C.id) AS captured,
            (SELECT COUNT(*) FROM rmd_world_club_snapshot A WHERE A.cycle_id=C.id) AS clubs,
            (SELECT COUNT(*) FROM rmd_world_player_snapshot P WHERE P.cycle_id=C.id) AS players,
            (SELECT COUNT(*) FROM rmd_world_player_snapshot P LEFT JOIN rmd_world_club_snapshot A
                ON A.cycle_id=P.cycle_id AND A.club_id=P.club_id WHERE P.cycle_id=C.id AND A.club_id IS NULL) AS orphan_players,
            (SELECT COUNT(*) FROM rmd_season_execution_move M WHERE M.cycle_id=C.id AND M.completed_at>0) AS moves,
            (SELECT COUNT(*) FROM rmd_season_execution_move M WHERE M.cycle_id=C.id AND M.completed_at=0) AS pending_moves
            FROM season_cycle C WHERE C.id=?",[$cycle])[0]??[];
    }

    public static function visibleMatches(array $matches,array $leagues): array {
        return array_values(array_filter($matches,static fn($match)=>isset($leagues[$match['home_league']],$leagues[$match['away_league']])));
    }

    public static function publicMatchCount(array $snapshot,array $leagues): int {
        $count = 0;
        foreach ($snapshot['results']['fixtures'] ?? [] as $pair=>$number) {
            [$from,$to] = explode(':',substr($pair,1));
            if (isset($leagues[$from],$leagues[$to])) $count += (int)$number;
        }
        return $count;
    }
}
