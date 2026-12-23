<?php

final class FootballWorldFeatures {
    public static function hub(DbConnection $db,$website): array {
        if (!$website instanceof WebSoccer || !(int)$website->getUser()->id) return [];
        $club = (int)$website->getUser()->getClubId($website,$db);
        $fixture = $club ? (MatchesDataService::getNextMatches($website,$db,$club,1)[0] ?? null) : null;
        if ($fixture) {
            $logos = array_column(RmdSpotlightService::query($db,'SELECT id,bild FROM verein WHERE id IN (?,?)',
                [(int)$fixture['match_home_id'],(int)$fixture['match_guest_id']]),'bild','id');
            $fixture['home_logo'] = $logos[$fixture['match_home_id']] ?? '';
            $fixture['guest_logo'] = $logos[$fixture['match_guest_id']] ?? '';
        }
        return ['fixture'=>$fixture,'events'=>self::upcomingEvents($db)];
    }

    public static function upcomingEvents(DbConnection $db): array {
        $now = (int)getNowAsTimestamp();
        $calendar = FmtvService::calendar($db,$now,$now+30*86400);
        $events = [];
        foreach ($calendar as $event) {
            if ($event['status']!=='scheduled' || !in_array($event['format'],['awards','ceremony'],true)) continue;
            $events[] = ['at'=>(int)$event['scheduled_at'],'title'=>$event['round_name'] ?: $event['competition'],
                'show'=>(int)$event['id']];
        }
        if (RmdSpotlightService::ready($db)) {
            $announcements = RmdSpotlightService::query($db,"SELECT title,destination,countdown_at FROM rmd_spotlight
                WHERE kind='community' AND state='published' AND audience='all'
                AND starts_at<=? AND (ends_at=0 OR ends_at>?) AND countdown_at BETWEEN ? AND ?
                ORDER BY countdown_at,id LIMIT 5",[$now,$now,$now,$now+30*86400]);
            foreach ($announcements as $announcement) {
                try {
                    $destination = RmdSpotlightService::destination($announcement['destination']);
                } catch (InvalidArgumentException $error) {
                    $destination = '';
                }
                $events[] = ['at'=>(int)$announcement['countdown_at'],'title'=>$announcement['title'],'url'=>$destination];
            }
        }
        usort($events,static fn(array $left,array $right): int => $left['at'] <=> $right['at']);
        return array_slice($events,0,5);
    }

    public static function heritage(DbConnection $db,PublicWebsiteService $site,array $leagues,int $cycle): array {
        $visible = implode(',',array_map('intval',array_keys($leagues)));
        if ($visible==='') return [];
        $data = [];
        if ($site->tableExists('player_club_legacy')) {
            $data['legends'] = $site->rows("SELECT P.id AS player_id,P.picture AS player_picture,
                COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS player_name,
                V.id AS club_id,V.liga_id AS league_id,V.name AS club_name,V.bild AS crest,A.legacy_points,
                A.appearances,A.goals,A.assists,A.titles,A.awards,A.hall_of_fame_at,P.nation,COUNT(*) OVER() AS total
                FROM player_club_legacy A JOIN verein V ON V.id=A.club_id JOIN spieler P ON P.id=A.player_id
                LEFT JOIN verein C ON C.id=P.verein_id
                WHERE V.liga_id IN ($visible) AND (C.id IS NULL OR C.liga_id IN ($visible))
                AND (A.hall_of_fame=1 OR A.legacy_level='legend')
                ORDER BY A.legacy_points DESC,A.player_id LIMIT 24");
        }
        if ($site->tableExists(ManagerLegacyService::T_LEGACY)) {
            $data['managerLegends'] = $site->rows("SELECT U.id,U.nick,U.picture,A.legacy_points,A.matches_total,A.wins_total,A.titles_total
                FROM ".ManagerLegacyService::T_LEGACY." A JOIN user U ON U.id=A.user_id AND U.status=1
                WHERE A.rank_key IN ('hall_of_fame','club_legend')
                ORDER BY A.legacy_points DESC,A.wins_total DESC,U.nick,U.id LIMIT 24");
        }
        $data['milestones'] = self::milestones($db,$site,$leagues,$cycle);
        $data['dynasties'] = FootballWorldDynasties::build($db,$site,array_column($site->leagues(false),null,'id'),$cycle);
        return $data;
    }

    public static function milestones(DbConnection $db,PublicWebsiteService $site,array $leagues,int $cycle,int $limit=24): array {
        $visible = implode(',',array_map('intval',array_keys($leagues)));
        if ($visible==='' || !$site->tableExists('club_history_events')) return [];
        $limit = max(1,min(100,$limit));
        return RmdSpotlightService::query($db,"SELECT H.title,H.event_date,H.player_id,H.club_id,V.liga_id AS league_id,V.name AS club_name,V.bild AS crest,
                P.picture AS player_picture,COUNT(*) OVER() AS total FROM club_history_events H JOIN verein V ON V.id=H.club_id
                LEFT JOIN spieler P ON P.id=H.player_id
                LEFT JOIN verein C ON C.id=P.verein_id
                LEFT JOIN saison S ON S.id=H.season_id
                WHERE V.liga_id IN ($visible) AND (C.id IS NULL OR C.liga_id IN ($visible))
                AND H.event_subtype IN ('legacy_status','appearances','goals','assists','clean_sheets')
                AND H.event_date BETWEEN 1 AND ? AND (?=0 OR S.season_cycle_id=?)
                ORDER BY H.event_date DESC,H.id DESC LIMIT $limit",[(int)getNowAsTimestamp(),$cycle,$cycle]);
    }

    public static function records(PublicWebsiteService $site,array $leagues,int $cycle,string $metricFilter='',int $league=0): array {
        $ids = implode(',',array_map('intval',array_keys($leagues)));
        if ($ids==='' || !$site->tableExists(StatisticsAggregationService::TABLE)) return [];
        $cycleFilter = $cycle ? ' AND Y.season_cycle_id='.$cycle : '';
        $out = [];
        foreach (['goals'=>['Meiste Tore in einer Ligasaison','Tore'],
            'assists'=>['Meiste Vorlagen in einer Ligasaison','Vorlagen'],
            'matches'=>['Meiste Einsätze in einer Ligasaison','Einsätze']] as $metric=>[$label,$suffix]) {
            if ($metricFilter!=='' && $metricFilter!==$metric) continue;
            $leagueFilter = $league ? ' AND S.league_id='.$league : '';
            $rows = $site->rows("SELECT P.id AS player_id,P.picture AS player_picture,
                COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS player_name,
                V.id AS club_id,V.name AS club_name,V.bild AS crest,Y.name AS season,Y.id AS season_id,S.league_id, L.name AS league_name,S.$metric AS value
                FROM core_player_season_statistics S JOIN saison Y ON Y.id=S.season_id
                JOIN spieler P ON P.id=S.player_id JOIN verein V ON V.id=S.team_id JOIN liga L ON L.id=S.league_id
                LEFT JOIN verein C ON C.id=P.verein_id
                WHERE S.league_id IN ($ids) AND V.liga_id IN ($ids) AND (C.id IS NULL OR C.liga_id IN ($ids))
                AND S.$metric>0 $cycleFilter $leagueFilter ORDER BY S.$metric DESC,S.season_id,S.player_id LIMIT ".($metricFilter===''?1:10));
            foreach ($rows as $row) $out[] = $row+['label'=>$label,'suffix'=>$suffix,'metric'=>$metric];
        }
        return $out;
    }

    public static function observatory(DbConnection $db,PublicWebsiteService $site,array $leagues,bool $public): array {
        if (!FootballWorldArchive::ready($db) || !$leagues) return [];
        $ids = implode(',',array_map('intval',array_keys($leagues)));
        $transfer = $public ? 'NULL' : 'AVG(NULLIF(T.amount,0))';
        $reversal = $site->tableExists('transfer') && $site->rows("SHOW COLUMNS FROM transfer LIKE 'reversed_at'")
            ? ' AND NOT EXISTS (SELECT 1 FROM transfer R WHERE R.id=T.transfer_id AND R.reversed_at>0)' : '';
        return array_reverse($site->rows("SELECT W.cycle_id,Y.name,
            (SELECT COUNT(*) FROM rmd_world_club_snapshot A WHERE A.cycle_id=W.cycle_id AND A.league_id IN ($ids)) AS clubs,
            (SELECT SUM(A.market_value) FROM rmd_world_club_snapshot A WHERE A.cycle_id=W.cycle_id AND A.league_id IN ($ids)) AS value,
            (SELECT $transfer FROM rmd_world_transfer_snapshot T
                JOIN rmd_world_club_snapshot S ON S.club_id=T.seller_club_id AND S.cycle_id=T.cycle_id AND S.league_id IN ($ids)
                JOIN liga X ON X.id=S.league_id AND X.public_transfer_access=1
                JOIN rmd_world_club_snapshot B ON B.club_id=T.buyer_club_id AND B.cycle_id=T.cycle_id AND B.league_id IN ($ids)
                JOIN liga Z ON Z.id=B.league_id AND Z.public_transfer_access=1 WHERE T.cycle_id=W.cycle_id $reversal) AS average_fee
            FROM rmd_world_season_snapshot W JOIN season_cycle Y ON Y.id=W.cycle_id
            ORDER BY Y.start_date DESC,W.cycle_id DESC LIMIT 10"));
    }
}
