<?php

final class LeagueReputationService {
    public const WEIGHTS = [35,25,15,10,10,5];
    public const FACTORS = ['Internationale Leistungen','Sportliche Qualität','Wirtschaftskraft','Spielerentwicklung','Infrastruktur','Reichweite'];
    private const COUNTRIES = [
        'DE'=>['de','deutschland','germany'], 'GB-ENG'=>['eng','en','england','gb-eng','gb'],
        'ES'=>['es','spanien','spain','españa'], 'TR'=>['tr','türkei','turkey','türkiye'],
        'FR'=>['fr','frankreich','france'], 'IT'=>['it','italien','italy','italia'],
        'NL'=>['nl','niederlande','netherlands','holland','nederland'],
        'BE'=>['be','belgien','belgium','belgië','belgique'], 'CH'=>['ch','schweiz','suisse','switzerland'],
        'AT'=>['at','österreich','austria'],
        'PT'=>['pt','portugal'], 'GB-SCT'=>['gb-sct','sco','schottland','scotland'],
    ];

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,'202612070001');
    }

    public static function score(array $factors, array $weights = self::WEIGHTS): float {
        $score = 0.0;
        foreach ($weights as $index=>$weight) {
            $score += $factors[$index] * $weight;
        }
        return round($score / 100,2);
    }

    public static function classification(float $score): string {
        $classes = [95=>'Weltelite',90=>'Weltklasse',80=>'Internationale Spitzenliga',70=>'International etablierte Liga',
            60=>'Starke Profiliga',50=>'Etablierte Profiliga',40=>'Entwicklungsorientierte Profiliga',30=>'Unterklassige Liga',
            20=>'Regionale Liga',0=>'Amateurbereich'];
        foreach ($classes as $limit=>$label) if ($score >= $limit) return $label;
        return $classes[0];
    }

    public static function settings(DbConnection $db): array {
        if (!self::ready($db)) return ['id'=>0,'weights'=>self::WEIGHTS,'season_cap'=>3.0,'seed_overrides'=>[]];
        $row = RmdSpotlightService::query($db,'SELECT * FROM rmd_league_reputation_config ORDER BY id DESC LIMIT 1',[])[0];
        $row['weights'] = json_decode($row['weights'],true,512,JSON_THROW_ON_ERROR);
        $row['seed_overrides'] = json_decode($row['seed_overrides'],true,512,JSON_THROW_ON_ERROR);
        return $row;
    }

    private static function values($input): array {
        if (!is_array($input) || array_keys($input) !== range(0,5)) throw new InvalidArgumentException('Sechs Werte sind erforderlich.');
        foreach ($input as &$value) {
            if (!is_scalar($value) || !is_numeric($value) || !is_finite((float)$value) || $value < 0 || $value > 100) {
                throw new InvalidArgumentException('Werte müssen zwischen 0 und 100 liegen.');
            }
            $value = round((float)$value,2);
        }
        return $input;
    }

    public static function save(DbConnection $db, int $adminId, int $expected, $weights, $cap, ?string $seedKey, $seed): void {
        if (!self::ready($db) || $adminId < 1) throw new DomainException('Konfiguration nicht verfügbar.');
        $weights = self::values($weights);
        if (abs(array_sum($weights) - 100) > 0.00001 || !is_scalar($cap) || !is_numeric($cap) || $cap < 0 || $cap > 100) {
            throw new InvalidArgumentException('Gewichtungen müssen zusammen 100 % ergeben. Die Saisonobergrenze liegt zwischen 0 und 100.');
        }
        $db->connection->begin_transaction();
        try {
            RmdSpotlightService::query($db,'SELECT id FROM rmd_league_reputation_config WHERE id=1 FOR UPDATE',[]);
            $old = self::settings($db);
            if ((int)$old['id'] !== $expected) throw new DomainException('Die Konfiguration wurde inzwischen geändert. Bitte neu laden.');
            $overrides = $old['seed_overrides'];
            if ($seedKey !== null) {
                $leagues = array_column(self::seeds($db,$old),'key');
                if (!in_array($seedKey,$leagues,true)) throw new InvalidArgumentException('Unbekannte Liga.');
                $overrides[$seedKey] = self::values($seed);
            }
            RmdSpotlightService::query($db,'INSERT INTO rmd_league_reputation_config
                (weights,season_cap,seed_overrides,changed_by,created_at) VALUES (?,?,?,?,?)',
                [json_encode($weights),round((float)$cap,2),json_encode((object)$overrides),$adminId,getNowAsTimestamp()]);
            $db->connection->commit();
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
    }

    public static function countryCode($value): ?string {
        $country = mb_strtolower(trim((string)$value),'UTF-8');
        foreach (self::COUNTRIES as $code=>$aliases) {
            if (in_array($country,$aliases,true)) return $code;
        }
        return null;
    }

    public static function seeds(DbConnection $db, array $settings, bool $expandRegional = false): array {
        $mapped = [];
        foreach (RmdSpotlightService::query($db, "SELECT id,name,land,league_level,international_eligible,visibility_mode FROM liga WHERE COALESCE(is_reserve,0)=0",[]) as $league) {
            if ($code = self::countryCode($league['land'])) $mapped[$code][] = $league;
        }
        $rows = [];
        foreach (require BASE_FOLDER.'/content/rmd-league-reputation-seeds.php' as $code=>[$country,$tiers]) {
            foreach ($tiers as $index=>[$name,$factors]) {
                $tier = $index+1;
                $key = $code.'-'.$tier;
                $countryLeagues = $mapped[$code] ?? [];
                $exact = array_values(array_filter($countryLeagues,static fn($r)=>mb_strtolower(trim((string)$r['name']))===mb_strtolower($name)));
                $candidates = array_values(array_filter($countryLeagues,static fn($r)=>(int)$r['league_level']===$tier));
                $matched = count($exact) === 1 ? $exact[0] : (count($candidates)===1 ? $candidates[0] : []);
                $factors = $settings['seed_overrides'][$key] ?? $factors;
                $regional = $key==='DE-4' && $expandRegional && $candidates;
                foreach ($regional ? $candidates : [$matched] as $entry) {
                    $rows[] = ['key'=>$key,'league_id'=>(int)($entry['id'] ?? 0),'country_code'=>$code,'country'=>$country,'tier'=>$tier,
                        'international_eligible'=>(int)($entry['international_eligible'] ?? 0),'visibility'=>$entry['visibility_mode'] ?? '',
                        'league_name'=>$regional ? $entry['name'] : $name,'factors'=>$factors,'score'=>self::score($factors,$settings['weights']),
                        'weights'=>$settings['weights']];
                }
            }
        }
        return $rows;
    }

    public static function ranking(DbConnection $db, int $cycleId = 0): array {
        if (!self::ready($db)) return [];
        $settings = self::settings($db);
        if ($cycleId > 0) {
            $rows = RmdSpotlightService::query($db,"SELECT W.cycle_id,W.league_id,W.league_name,W.country_code,W.score,W.factors,W.created_at,C.weights
                FROM rmd_league_reputation_snapshot W JOIN liga L ON L.id=W.league_id
                JOIN rmd_league_reputation_config C ON C.id=W.config_id
                WHERE W.cycle_id=? AND L.visibility_mode IN ('active','background') ORDER BY W.score DESC,W.league_name",[$cycleId]);
        } else {
            $rows = [];
            $stored = array_column(RmdSpotlightService::query($db,"SELECT W.cycle_id,W.league_id,W.league_name,W.country_code,W.score,W.factors,W.created_at,C.weights
                FROM rmd_league_reputation_snapshot W JOIN rmd_league_reputation_config C ON C.id=W.config_id JOIN (SELECT league_id,MAX(cycle_id) cycle_id FROM rmd_league_reputation_snapshot GROUP BY league_id) X
                ON X.league_id=W.league_id AND X.cycle_id=W.cycle_id",[]),null,'league_id');
            foreach (self::seeds($db,$settings,true) as $seed) {
                if ($seed['league_id'] && in_array($seed['visibility'],['active','background'],true)) {
                    $rows[] = $stored[$seed['league_id']] ?? $seed + ['cycle_id'=>0];
                }
            }
            usort($rows,static fn($a,$b)=>($b['score'] <=> $a['score']) ?: strcmp($a['league_name'],$b['league_name']));
        }
        foreach ($rows as &$row) {
            $row['classification'] = self::classification((float)$row['score']);
            if (is_string($row['factors'])) $row['factors'] = json_decode($row['factors'],true,512,JSON_THROW_ON_ERROR);
            if (is_string($row['weights'])) $row['weights'] = json_decode($row['weights'],true,512,JSON_THROW_ON_ERROR);
        }
        return $rows;
    }

    /** Missing observations keep their previous score. The cap applies to the published total. */
    public static function evolve(array $previous, array $observations, array $weights, float $cap, float $published): array {
        $factors = $previous;
        foreach ($observations as $index=>$value) {
            if ($value !== null) $factors[$index] = max(0,min(100,$previous[$index] * .7 + $value * .3));
        }
        $raw = self::score($factors,$weights);
        $score = round(max($published - $cap,min($published + $cap,$raw)),2);
        return ['factors'=>array_map(static fn($v)=>round($v,4),$factors),'score'=>$score,'uncapped'=>$raw];
    }

    public static function snapshotForSeason(DbConnection $db, int $seasonId): void {
        $cycle = SeasonCycleService::cycleIdForSeason($db,$seasonId);
        if (!$cycle) return;
        $db->connection->begin_transaction();
        try {
            RmdSpotlightService::query($db,'SELECT id FROM rmd_league_reputation_config WHERE id=1 FOR UPDATE',[]);
            $state = RmdSpotlightService::query($db,"SELECT C.name,C.status,
                (SELECT COUNT(*) FROM saison S WHERE S.season_cycle_id=C.id AND COALESCE(S.beendet,'0')<>'1') open_count,
                (SELECT MAX(cycle_id) FROM rmd_league_reputation_snapshot) last_cycle,
                EXISTS(SELECT 1 FROM season_cycle P JOIN saison S ON S.season_cycle_id=P.id WHERE P.id<C.id AND S.beendet='1') earlier_cycle
                FROM season_cycle C WHERE C.id=?",[$cycle])[0] ?? [];
            if (!$state || $state['status'] === 'setup' || (int)$state['open_count'] || (int)$state['last_cycle'] >= $cycle) {
                $db->connection->commit();
                return;
            }
            $config = self::settings($db);
            $seasonOne = !(int)$state['earlier_cycle'] || preg_match('/^(?:Saison|Season)\s+1$/iu',trim((string)$state['name'])) === 1;
            $evidence = self::observations($db,$cycle,!$seasonOne);
            $latest = array_column(RmdSpotlightService::query($db,'SELECT W.league_id,W.score,W.factors
                FROM rmd_league_reputation_snapshot W JOIN (SELECT league_id,MAX(cycle_id) cycle_id
                FROM rmd_league_reputation_snapshot GROUP BY league_id) X ON X.league_id=W.league_id AND X.cycle_id=W.cycle_id',[]),null,'league_id');
            foreach (self::seeds($db,$config,true) as $seed) {
                $id = $seed['league_id'];
                if (!$id || !isset($evidence[$id])) continue;
                $previous = $latest[$id] ?? $seed;
                if (is_string($previous['factors'])) $previous['factors'] = json_decode($previous['factors'],true,512,JSON_THROW_ON_ERROR);
                $observed = $evidence[$id];
                if (!$seasonOne && !$seed['international_eligible']) {
                    $top = null;
                    if (!$top) {
                        foreach ($evidence as $candidate) if ($candidate['country_code']===$seed['country_code'] && $candidate['tier']===1) { $top=$candidate; break; }
                    }
                    $observed['factors'][0] = $top && $top['factors'][0] !== null
                        ? max(0,min(100,$previous['factors'][0]+.12*($top['factors'][0]-$top['initial_international']))) : null;
                }
                $result = self::evolve($previous['factors'],$observed['factors'],$config['weights'],
                    (float)$config['season_cap'],(float)$previous['score']);
                RmdSpotlightService::query($db,'INSERT INTO rmd_league_reputation_snapshot
                    (cycle_id,league_id,league_name,country_code,score,factors,observations,config_id,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$cycle,$id,$seed['league_name'],$seed['country_code'],$result['score'],json_encode($result['factors'],JSON_THROW_ON_ERROR),
                    json_encode($observed+['uncapped_score'=>$result['uncapped']],JSON_THROW_ON_ERROR),$config['id'],getNowAsTimestamp()]);
            }
            $db->connection->commit();
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
    }

    private static function observations(DbConnection $db, int $cycle, bool $international): array {
        $seeds = array_column(self::seeds($db,self::settings($db),true),null,'league_id');
        $membership = RmdSpotlightService::query($db,"SELECT DISTINCT M.liga_id,M.home_verein club_id FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND M.spieltyp='Ligaspiel' AND M.berechnet='1'
            UNION SELECT DISTINCT M.liga_id,M.gast_verein FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND M.spieltyp='Ligaspiel' AND M.berechnet='1'",[$cycle,$cycle]);
        if (!$membership) return [];
        $clubIds = array_values(array_unique(array_map('intval',array_column($membership,'club_id'))));
        $ids = implode(',',$clubIds);
        $referenceDate=(int)getNowAsTimestamp();
        $fanTable = (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'club_fan_profile'",[]);
        $clubRankingTable = (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'pro_club_world_ranking'",[]);
        $reachColumn = $fanTable ? 'F.fans_total' : 'NULL AS fans_total';
        $rankingColumn = $clubRankingTable ? 'CASE WHEN R.played>0 THEN R.points/R.played END reputation' : 'NULL AS reputation';
        $reachJoin = $fanTable ? 'LEFT JOIN club_fan_profile F ON F.club_id=V.id' : '';
        $rankingJoin = $clubRankingTable ? 'LEFT JOIN pro_club_world_ranking R ON R.club_id=V.id' : '';
        $clubs = array_column(RmdSpotlightService::query($db,"SELECT V.id,V.finanz_budget,
            CASE WHEN S.id IS NOT NULL THEN COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)+COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0) END capacity,
            A.strength,A.development,$reachColumn,$rankingColumn
            FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id
            LEFT JOIN (SELECT verein_id,AVG(NULLIF(w_staerke,0)) strength,AVG(CASE WHEN TIMESTAMPDIFF(YEAR,geburtstag,FROM_UNIXTIME($referenceDate)) BETWEEN 0 AND 23 THEN NULLIF(potenzial,0) END) development
                FROM spieler WHERE status='1' AND team_type='first' AND verein_id IN ($ids) GROUP BY verein_id) A ON A.verein_id=V.id
            $reachJoin $rankingJoin
            WHERE V.id IN ($ids)",[]),null,'id');
        $development = [];
        if (RmdSpotlightService::query($db,"SHOW TABLES LIKE 'core_player_development_run'",[])) {
            $development = array_column(RmdSpotlightService::query($db,"SELECT P.verein_id,
                SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(D.result_json),D.result_json,'{}'),'$.strength_delta')) AS SIGNED))
                    / COUNT(DISTINCT D.player_id) growth
                FROM core_player_development_run D JOIN saison S ON S.id=D.season_id
                JOIN spieler P ON P.id=D.player_id WHERE S.season_cycle_id=? AND D.player_type='senior'
                AND D.status='completed' AND P.verein_id IN ($ids)
                AND TIMESTAMPDIFF(YEAR,P.geburtstag,FROM_UNIXTIME($referenceDate)) BETWEEN 0 AND 23
                GROUP BY P.verein_id",[$cycle]),'growth','verein_id');
        }
        $totals = [];
        $members = [];
        foreach ($membership as $item) {
            $id = (int)$item['liga_id'];
            $club = $clubs[$item['club_id']] ?? null;
            if (!$club || !isset($seeds[$id])) continue;
            $members[$item['club_id']] = $id;
            $totals[$id][] = [
                null,
                $club['strength'] === null ? null : (float)$club['strength'] * .85 + ($club['reputation'] === null
                    ? (float)$club['strength'] : min(100,(float)$club['reputation'] * 100/3)) * .15,
                $club['finanz_budget'] === null ? null : max(0,min(100,log10(max(1,(float)$club['finanz_budget']))*11)),
                isset($development[$item['club_id']]) && $club['development'] !== null
                    ? max(0,min(100,(float)$club['development'] + 4*(float)$development[$item['club_id']]))
                    : $club['development'],
                $club['capacity'] > 0 ? min(100,log10($club['capacity'])*20) : null,
                $club['fans_total'] > 0 ? min(100,log10($club['fans_total'])*16) : null,
            ];
        }
        $points = [];
        if ($international) {
            $matches = RmdSpotlightService::query($db,"SELECT M.pokalname,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore
                FROM spiel M JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND M.spieltyp='Pokalspiel'
                AND M.berechnet='1' AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL",[$cycle]);
            foreach ($matches as $match) {
                if (!in_array(CompetitionContextService::detectInternationalTournamentKind($match['pokalname']),
                    [CompetitionContextService::TYPE_CL,CompetitionContextService::TYPE_EL],true)) continue;
                foreach ([['home_verein','home_tore','gast_tore'],['gast_verein','gast_tore','home_tore']] as [$club,$scored,$allowed]) {
                    $league = $members[$match[$club]] ?? 0;
                    if ($league) $points[$league][] = $match[$scored] == $match[$allowed] ? 1 : ($match[$scored] > $match[$allowed] ? 3 : 0);
                }
            }
        }
        $rows = [];
        foreach ($totals as $id=>$signals) {
            $factors = [isset($points[$id]) ? 100*array_sum($points[$id])/(3*count($points[$id])) : null];
            for ($i=1;$i<6;$i++) {
                $values = array_filter(array_column($signals,$i),static fn($value)=>$value!==null);
                $factors[] = $values ? array_sum($values)/count($values) : null;
            }
            $rows[$id] = ['factors'=>$factors,'club_count'=>count($signals),'international_results'=>count($points[$id] ?? []),
                'country_code'=>$seeds[$id]['country_code'],'tier'=>$seeds[$id]['tier'],'initial_international'=>$seeds[$id]['factors'][0]];
        }
        return $rows;
    }
}
