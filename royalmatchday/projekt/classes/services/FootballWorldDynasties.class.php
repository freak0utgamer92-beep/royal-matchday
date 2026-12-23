<?php

final class FootballWorldDynasties {
    public static function build(DbConnection $db, PublicWebsiteService $site, array $leagues, int $cycle=0): array {
        if (!$leagues || !FootballWorldArchive::ready($db)) return [];
        $archive = RmdSpotlightService::query($db,"SELECT Y.id AS cycle_id,Y.name,Y.start_date,W.cutoff_at,W.results
            FROM season_cycle Y LEFT JOIN rmd_world_season_snapshot W ON W.cycle_id=Y.id
            WHERE Y.status IN ('completed','finished') AND (?=0 OR Y.start_date<=(SELECT start_date FROM season_cycle WHERE id=?))
            ORDER BY Y.start_date DESC,Y.id DESC",[$cycle,$cycle]);
        if (count($archive)<3) return [];
        $archive = array_reverse($archive);
        $ids = implode(',',array_map('intval',array_keys($leagues)));
        $cycleIds = implode(',',array_map('intval',array_column($archive,'cycle_id')));
        $rows = RmdSpotlightService::query($db,"SELECT A.*,L.league_level
            FROM rmd_world_club_snapshot A JOIN liga L ON L.id=A.league_id
            WHERE A.league_id IN ($ids) AND A.cycle_id IN ($cycleIds)");
        $clubs = [];
        foreach ($rows as $club) $clubs[$club['club_id']][$club['cycle_id']] = $club;
        $matches = RmdSpotlightService::query($db,"SELECT C.season_cycle_id AS cycle_id,T.club_id,COUNT(*) AS matches,
            SUM(IF(T.club_id=M.home_verein,M.home_tore>M.gast_tore,M.gast_tore>M.home_tore)) AS wins
            FROM spiel M JOIN saison C ON C.id=M.saison_id
            JOIN rmd_world_season_snapshot W ON W.cycle_id=C.season_cycle_id
            JOIN rmd_world_club_snapshot H ON H.cycle_id=W.cycle_id AND H.club_id=M.home_verein AND H.league_id IN ($ids)
            JOIN rmd_world_club_snapshot G ON G.cycle_id=W.cycle_id AND G.club_id=M.gast_verein AND G.league_id IN ($ids)
            JOIN rmd_world_club_snapshot T ON T.cycle_id=W.cycle_id AND T.club_id IN (M.home_verein,M.gast_verein)
            WHERE M.berechnet='1' AND M.home_tore>=0 AND M.gast_tore>=0
            AND M.spieltyp='Ligaspiel' AND M.datum BETWEEN 1 AND W.cutoff_at AND W.cycle_id IN ($cycleIds)
            GROUP BY C.season_cycle_id,T.club_id");
        foreach ($matches as $row) {
            $clubs[$row['club_id']][$row['cycle_id']]['matches'] = (int)$row['matches'];
            $clubs[$row['club_id']][$row['cycle_id']]['wins'] = (int)$row['wins'];
        }
        foreach ($archive as &$cycle) {
            $cycle['clubAwards'] = [];
            $results = $cycle['results']===null ? [] : json_decode($cycle['results'],true,32,JSON_THROW_ON_ERROR);
            foreach (FootballWorldArchive::visibleMatches($results['cup_finals'] ?? [],$leagues) as $final) {
                $winner = (int)$final['winner'];
                $kind = FootballWorldAnalytics::international($final['pokalname']) ? 'international' : 'cups';
                $cycle['clubAwards'][$winner][$kind] = ($cycle['clubAwards'][$winner][$kind] ?? 0)+1;
            }
        }
        unset($cycle);
        $core = [];
        if ($site->tableExists(StatisticsAggregationService::TABLE)) {
            foreach (RmdSpotlightService::query($db,"SELECT A.team_id,A.player_id,S.season_cycle_id AS cycle_id
                FROM core_player_season_statistics A JOIN saison S ON S.id=A.season_id
                WHERE A.league_id IN ($ids) AND S.season_cycle_id IN ($cycleIds) AND A.minutes>=900") as $player) {
                $core[$player['team_id']][$player['cycle_id']][$player['player_id']] = true;
            }
        }
        $promotions = [];
        if ($site->tableExists('youth_academy_history')) {
            foreach (RmdSpotlightService::query($db,"SELECT H.team_id,W.cycle_id,COUNT(DISTINCT H.academy_player_id) AS n
                FROM youth_academy_history H
                JOIN season_cycle C ON H.created_ts>=C.start_date
                JOIN rmd_world_season_snapshot W ON W.cycle_id=C.id AND H.created_ts<=W.cutoff_at
                JOIN rmd_world_club_snapshot A ON A.club_id=H.team_id AND A.cycle_id=W.cycle_id AND A.league_id IN ($ids)
                WHERE H.event_type='promoted_u19' AND W.cycle_id IN ($cycleIds) GROUP BY H.team_id,W.cycle_id") as $row) {
                $promotions[$row['team_id']][$row['cycle_id']] = (int)$row['n'];
            }
        }
        $managers = [];
        if ($site->tableExists('club_manager_eras')) {
            foreach (RmdSpotlightService::query($db,'SELECT club_id,manager_name,started_at,ended_at FROM club_manager_eras') as $era) {
                if (isset($clubs[$era['club_id']])) $managers[$era['club_id']][] = $era;
            }
        }
        return self::detect($archive,$clubs,$core,$promotions,$managers);
    }

    public static function detect(array $cycles, array $clubs, array $core, array $promotions, array $managers): array {
        $best = [];
        foreach ($clubs as $clubId=>$history) {
            for ($start=0; $start<=count($cycles)-3; $start++) {
                $seasons = [];
                for ($end=$start; $end<min(count($cycles),$start+12); $end++) {
                    $cycle = $cycles[$end];
                    if (!isset($history[$cycle['cycle_id']])) break;
                    $row = $history[$cycle['cycle_id']];
                    $awards = $cycle['clubAwards'][$clubId] ?? [];
                    $seasons[] = $row+['label'=>$cycle['name'],'cutoff'=>$cycle['cutoff_at'],'start'=>$cycle['start_date'],
                        'cups'=>(int)($awards['cups'] ?? 0),'international'=>(int)($awards['international'] ?? 0)];
                    if (count($seasons)<3) continue;
                    foreach (self::evaluate($seasons,$core[$clubId] ?? [],$promotions[$clubId] ?? [],$managers[$clubId] ?? []) as $era) {
                        $key = $clubId.'#'.$era['type'];
                        if (!isset($best[$key]) || $era['score']>$best[$key]['score'] ||
                            ($era['score']===$best[$key]['score'] && $era['length']>$best[$key]['length'])) $best[$key] = $era;
                    }
                }
            }
        }
        $ranked = array_values($best);
        usort($ranked,static fn($a,$b)=>$b['score']<=>$a['score'] ?: $b['length']<=>$a['length'] ?: $a['club_id']<=>$b['club_id'] ?: strcmp($a['type'],$b['type']));
        return array_slice($ranked,0,50);
    }

    private static function evaluate(array $seasons, array $core, array $promotions, array $managers): array {
        $first = $seasons[0];
        $last = $seasons[array_key_last($seasons)];
        $length = count($seasons);
        $leagueTitles = count(array_filter($seasons,static fn($s)=>(int)$s['table_rank']===1 && (int)$s['league_level']===1));
        $cups = array_sum(array_column($seasons,'cups'));
        $international = array_sum(array_column($seasons,'international'));
        $matches = array_sum(array_column($seasons,'matches'));
        $winRate = $matches ? array_sum(array_column($seasons,'wins'))/$matches : null;
        $levels = max(0,(int)$first['league_level']-(int)$last['league_level']);
        $sameNation = count(array_unique(array_column($seasons,'country_code')))===1;
        $gain = $first['market_value']>0 ? max(0,$last['market_value']/$first['market_value']-1) : 0;
        $marketGrowth = 0;
        $youthYears = $youth = 0;
        $retained = $core[$first['cycle_id']] ?? [];
        foreach ($seasons as $index=>$season) {
            if ($index && $season['market_value']>$seasons[$index-1]['market_value']) $marketGrowth++;
            $n = $promotions[$season['cycle_id']] ?? 0;
            $youth += $n;
            $youthYears += $n>0 ? 1 : 0;
            $retained = array_intersect_key($retained,$core[$season['cycle_id']] ?? []);
        }
        $manager = '';
        foreach ($managers as $era) {
            if ((int)$era['started_at']<=(int)$first['start'] &&
                (!(int)$era['ended_at'] || (int)$era['ended_at']>=(int)$last['cutoff'])) {
                $manager = $era['manager_name'];
                break;
            }
        }
        $categories = [];
        if ($leagueTitles+$cups>=3 && ($leagueTitles>=2 || $cups>=3))
            $categories['Nationale Dominanz'] = [min(70,18*$leagueTitles+12*$cups),'Titel in der höchsten Liga und nationalen Pokalen'];
        if ($international>=2)
            $categories['Europäische Großmacht'] = [min(70,28*$international),'Internationale Titel'];
        if (count($retained)>=5 && $winRate>=.60)
            $categories['Goldene Generation'] = [min(70,8*count($retained)) ,count($retained).' Stammspieler mit mindestens 900 Ligaminuten je Saison'];
        if ($youth>=6 && $youthYears>=3)
            $categories['Nachwuchsschmiede'] = [min(70,8*$youth),$youth.' dokumentierte Übernahmen aus der Akademie in die U19'];
        if ($levels>=2 && $sameNation && (int)$last['league_level']<=2)
            $categories['Aufstiegsmärchen'] = [min(70,23*$levels),'Von Ligaebene '.$first['league_level'].' auf '.$last['league_level']];
        if ($gain>=.50 && $marketGrowth>=ceil(($length-1)*.66))
            $categories['Wirtschaftliche Erfolgsgeschichte'] = [min(70,45*$gain+7*$marketGrowth),'Wachstum des archivierten Kaderwerts um '.round($gain*100).' %'];
        if ($manager!=='' && $leagueTitles+$cups+$international>=2 && $winRate>=.55)
            $categories['Managerära'] = [min(70,14*($leagueTitles+$cups+$international)+6*$length),$manager];
        $out = [];
        foreach ($categories as $type=>[$evidence,$description]) {
            $out[] = ['club_id'=>$last['club_id'],'club_name'=>$last['club_name'],'crest'=>$last['club_picture'],
                'type'=>$type,'description'=>$description,'start'=>$first['label'],'end'=>$last['label'],'endCycle'=>(int)$last['cycle_id'],
                'league_id'=>(int)$last['league_id'],'length'=>$length,
                'seasons'=>array_map(static fn($season)=>['cycle_id'=>(int)$season['cycle_id'],'label'=>$season['label'],
                    'table_rank'=>(int)$season['table_rank'],
                    'titles'=>(int)((int)$season['table_rank']===1 && (int)$season['league_level']===1)+$season['cups']+$season['international']],$seasons),
                'titles'=>$leagueTitles+$cups+$international,'winRate'=>$winRate===null ? null : $winRate*100,
                'score'=>round($evidence+min(15,3*$length)+15*($winRate ?? 0))];
        }
        return $out;
    }
}

