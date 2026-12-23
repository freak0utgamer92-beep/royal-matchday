<?php

final class FootballWorldAnalytics {
    public const WEIGHTS = ['results'=>30,'squad'=>25,'international'=>20,'form'=>15,'consistency'=>10];

    public static function international(string $name): bool {
        foreach (['cl'=>'Champions League','el'=>'Europa League','ecl'=>'Conference League','supercup'=>'Super Cup'] as $key=>$default) {
            if (strcasecmp(trim($name), trim((string)getConfig('intcomp_'.$key.'_name',$default)))===0) return true;
        }
        return false;
    }

    public static function matches(DbConnection $db, int $cycle, array $clubs, int $cutoff, bool $tactics): array {
        if (!$cycle || !$clubs || !$cutoff) return [];
        $ids = implode(',',array_map('intval',array_keys($clubs)));
        $columns = '';
        if ($tactics) {
            $available = array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM spiel'),'Field');
            foreach (['home','gast'] as $side) {
                foreach (['setup','formation_preset','tactic_def','tactic_mid','tactic_att','press_def','press_mid','press_att'] as $field) {
                    $column = $side.'_'.$field;
                    $columns .= ','.(in_array($column,$available,true) ? 'M.'.$column : 'NULL').' AS '.$column;
                }
            }
        }
        return RmdSpotlightService::query($db,"SELECT M.id,M.datum,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.spieltyp,M.pokalname $columns
            FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND M.datum BETWEEN 1 AND ? AND M.berechnet='1'
            AND M.home_tore>=0 AND M.gast_tore>=0 AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
            AND M.home_verein IN ($ids) AND M.gast_verein IN ($ids)
            ORDER BY M.datum DESC,M.id DESC",[$cycle,$cutoff]);
    }

    public static function power(array $clubs, array $matches): array {
        $domestic = $international = [];
        foreach ($matches as $match) {
            $isInternational = $match['spieltyp']==='Pokalspiel' && self::international((string)$match['pokalname']);
            if (!$isInternational && $match['spieltyp']!=='Ligaspiel') continue;
            $home = (int)$match['home_tore'];
            $away = (int)$match['gast_tore'];
            $points = $home===$away ? 1 : ($home>$away ? 3 : 0);
            $awayPoints = $home===$away ? 1 : 3-$points;
            if ($isInternational) {
                $international[$match['home_verein']][] = $points;
                $international[$match['gast_verein']][] = $awayPoints;
            } else {
                $domestic[$match['home_verein']][] = $points;
                $domestic[$match['gast_verein']][] = $awayPoints;
            }
        }
        $values = [];
        foreach ($clubs as $id=>$club) {
            if (!empty($club['squad_players']) && !empty($club['squad_marketvalue'])) {
                $values[$id] = $club['squad_marketvalue']/$club['squad_players'];
            }
        }
        $maxValue = max($values ?: [0]);
        $rows = [];
        foreach ($domestic as $id=>$points) {
            if (!isset($clubs[$id])) continue;
            $mean = array_sum($points)/(3*count($points));
            $variance = array_sum(array_map(static fn($p)=>($p/3-$mean)**2,$points))/count($points);
            $continental = $international[$id] ?? [];
            $recent = array_slice($points,0,5);
            $factors = [
                'results'=>$mean*100,
                'squad'=>isset($values[$id]) ? 100*$values[$id]/$maxValue : null,
                'international'=>$continental ? array_sum($continental)*100/(3*count($continental)) : null,
                'form'=>array_sum($recent)*100/(3*count($recent)),
                'consistency'=>max(0,$mean-sqrt($variance)/2)*100,
            ];
            $total = $weight = 0;
            foreach (self::WEIGHTS as $factor=>$percentage) {
                if ($factors[$factor]===null) continue;
                $total += $factors[$factor]*$percentage;
                $weight += $percentage;
            }
            $rows[] = $clubs[$id]+['score'=>round($total/$weight,2),'factors'=>$factors,
                'matches'=>count($points),'international_matches'=>count($continental),'weight'=>$weight];
        }
        usort($rows,static fn($a,$b)=>$b['score']<=>$a['score'] ?: $b['matches']<=>$a['matches'] ?: $a['team_id']<=>$b['team_id']);
        return $rows;
    }

    public static function withArchive(array $clubs, array $matches, ?array $snapshot): array {
        if (!isset($snapshot['results']['club_power'])) return self::power($clubs,$matches);
        $rows = [];
        foreach ($snapshot['results']['club_power'] as $entry) {
            $id = (int)$entry['team_id'];
            if (isset($clubs[$id])) $rows[] = $clubs[$id]+$entry;
        }
        return $rows;
    }

    public static function tactics(array $matches): array {
        $formations = $styles = $pressing = $covered = [];
        foreach ($matches as $match) {
            if ($match['spieltyp']!=='Ligaspiel') continue;
            foreach (['home','gast'] as $side) {
                $formation = MatchTacticsAnalyticsService::formationLabel($match[$side.'_formation_preset'], $match[$side.'_setup']);
                if ($formation==='Unbekannt / nicht gespeichert') continue;
                $formations[$formation] = ($formations[$formation] ?? 0)+1;
                foreach (['def'=>'Abwehr','mid'=>'Aufbau','att'=>'Angriff'] as $key=>$label) {
                    $style = $match[$side.'_tactic_'.$key];
                    if ($style!==null && $style!=='') {
                        $name = $label.' · '.TacticalSystemService::getTacticLabel($style);
                        $styles[$name] = ($styles[$name] ?? 0)+1;
                    }
                    $press = $match[$side.'_press_'.$key];
                    if ($press!==null && in_array((int)$press,[0,1,2],true)) {
                        $covered[$label] = ($covered[$label] ?? 0)+1;
                        $pressing[$label] = ($pressing[$label] ?? 0)+((int)$press===2 ? 1 : 0);
                    }
                }
            }
        }
        arsort($formations);
        arsort($styles);
        return ['formations'=>$formations,'styles'=>$styles,'pressing'=>$pressing,'covered'=>$covered];
    }

    public static function talent(DbConnection $db, PublicWebsiteService $site, array $cycle, int $cutoff, array $clubs): array {
        if (!$cycle || !$clubs || !$site->tableExists(StatisticsAggregationService::TABLE)) return [];
        $ids = implode(',',array_map('intval',array_keys($clubs)));
        $leagueIds = implode(',',array_unique(array_map('intval',array_column($clubs,'league_id'))));
        if (!$leagueIds) return [];
        $cohort = RmdSpotlightService::query($db,"SELECT P.id,MAX(P.nation) AS nation,
            TIMESTAMPDIFF(YEAR,MAX(P.geburtstag),DATE(FROM_UNIXTIME(?))) AS age,
            SUM(A.minutes) AS minutes,SUM(A.matches) AS appearances
            FROM core_player_season_statistics A JOIN saison S ON S.id=A.season_id
            JOIN spieler P ON P.id=A.player_id LEFT JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id
            WHERE S.season_cycle_id=? AND A.team_id IN ($ids) AND A.league_id IN ($leagueIds) AND A.minutes>0
                AND (V.id IS NULL OR (L.id IS NOT NULL AND ".LeagueVisibilityService::publicLeagueWhere('L')."))
            GROUP BY P.id HAVING age BETWEEN 15 AND 55",[(int)$cycle['start_date'],(int)$cycle['id']]);
        $ageBands = $nations = [];
        $minTotal = $minYouth = $playersYouth = 0;
        foreach ($cohort as $row) {
            $age = (int)$row['age'];
            $minutes = (int)$row['minutes'];
            $band = $age<21 ? 'U21' : ($age<25 ? '21–24' : ($age<30 ? '25–29' : '30+'));
            $ageBands[$band] = ($ageBands[$band] ?? 0)+1;
            $minTotal += $minutes;
            if ($age>=21) continue;
            $playersYouth++;
            $minYouth += $minutes;
            $nation = trim((string)$row['nation']) ?: 'Ohne Nation';
            $nations[$nation] ??= ['players'=>0,'minutes'=>0];
            $nations[$nation]['players']++;
            $nations[$nation]['minutes'] += $minutes;
        }
        uasort($nations,static fn($a,$b)=>$b['minutes']<=>$a['minutes']);
        $promotions = null;
        if ($site->tableExists('youth_academy_history')) {
            $promotions = (int)(RmdSpotlightService::query($db,"SELECT COUNT(DISTINCT academy_player_id) AS n
                FROM youth_academy_history WHERE team_id IN ($ids) AND event_type='promoted_u19'
                AND created_ts BETWEEN ? AND ?",[(int)$cycle['start_date'],$cutoff])[0]['n'] ?? 0);
        }
        return ['age'=>$ageBands,'nations'=>$nations,'minutes'=>$minYouth,'totalMinutes'=>$minTotal,
            'players'=>$playersYouth,'promotions'=>$promotions];
    }
}

