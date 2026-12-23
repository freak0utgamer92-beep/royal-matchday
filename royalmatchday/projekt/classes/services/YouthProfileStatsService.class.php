<?php
/**
 * Youth player profile stats in the same UI shape as pro profiles.
 */
class YouthProfileStatsService {

	public static function isGoalkeeperRow(array $player) {
		$pm = isset($player['position_main']) ? (string) $player['position_main'] : '';
		$pg = isset($player['position']) ? (string) $player['position'] : '';
		return ($pm === 'T') || (strcasecmp($pg, 'Torwart') === 0);
	}

    private static function internationalMatch(DbConnection $db): string {
        return (new CompetitionCenterData($db))->has('youthmatch','international_phase')
            ? 'M.international_phase IS NOT NULL' : '0=1';
    }

	public static function getCompetitionStats(DbConnection $db, $playerId, $currentSeasonOnly) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array('rows' => array(), 'totals' => self::getEmptyTotals());
		}
		if (class_exists('YouthLeagueDataService')) {
			YouthLeagueDataService::ensureSchema($db);
		}

		$motmExpr = '0';
		if (class_exists('MatchAwardsService') && MatchAwardsService::ensureYouthMatchMotmSchema($db)) {
			$motmExpr = 'COUNT(DISTINCT CASE WHEN M.motm_player_id = MP.player_id THEN M.id ELSE NULL END)';
		}

        $international=self::internationalMatch($db);
        $seasonFilter = $currentSeasonOnly ? " AND (
            ($international AND EXISTS (SELECT 1 FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id
                WHERE S.id=M.youth_saison_id AND C.status='active'))
            OR (NOT ($international) AND YEAR(FROM_UNIXTIME(M.matchdate))=YEAR(FROM_UNIXTIME(".(int)getNowAsTimestamp().")))
        )" : '';
		$sql = "
			SELECT
				CASE WHEN $international THEN 'YL-UEFA' ELSE CONCAT('YL-',COALESCE(YL.id,0)) END AS comp_key,
				MAX(CASE WHEN $international THEN 'UEFA Youth League' ELSE COALESCE(YL.name,'Jugendliga') END) AS comp_label,
				MAX(COALESCE(PL.logo, '')) AS league_logo,
				GROUP_CONCAT(DISTINCT NULLIF(TRIM(TEAM.bild), '') SEPARATOR '|') AS team_logos,
				COUNT(DISTINCT MP.match_id) AS matches,
				SUM(COALESCE(MP.goals,0)) AS goals,
				SUM(COALESCE(MP.assists,0)) AS assists,
				SUM(COALESCE(MP.card_yellow,0)) AS yellow,
				SUM(COALESCE(MP.card_red,0)) AS red,
				SUM(COALESCE(MP.minutes_played,0)) AS minutes,
				AVG(CASE WHEN MP.grade > 0 THEN MP.grade ELSE NULL END) AS grade_avg,
				0 AS sub_in,
				0 AS sub_out,
				SUM(CASE WHEN (MP.position_main = 'T' OR MP.position = 'Torwart')
					THEN IF(MP.team_id = M.home_team_id, COALESCE(M.guest_goals,0), COALESCE(M.home_goals,0))
					ELSE 0 END) AS goals_against,
				SUM(CASE WHEN (MP.position_main = 'T' OR MP.position = 'Torwart')
					AND IF(MP.team_id = M.home_team_id, COALESCE(M.guest_goals,0), COALESCE(M.home_goals,0)) = 0
					THEN 1 ELSE 0 END) AS clean_sheets,
				' . $motmExpr . ' AS spieler_des_spiels
			FROM youthmatch_player AS MP
			INNER JOIN youthmatch AS M ON M.id = MP.match_id
			INNER JOIN verein AS TEAM ON TEAM.id = MP.team_id
			LEFT JOIN youth_league AS YL ON YL.id = COALESCE(M.youth_league_id, 0)
			LEFT JOIN liga AS PL
				ON LOWER(TRIM(COALESCE(PL.land, ''))) = LOWER(TRIM(COALESCE(YL.land, '')))
				AND LOWER(TRIM(COALESCE(PL.name, ''))) = LOWER(TRIM(REPLACE(REPLACE(COALESCE(YL.name, ''), ' U19', ''), ' u19', '')))
			WHERE MP.player_id = " . $playerId . "
				AND MP.minutes_played > 0
				AND M.simulated = '1' $seasonFilter
			GROUP BY comp_key
			ORDER BY comp_label ASC";

		$rows = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = self::normalizeRow($row);
			}
			$res->free();
		}
		return array('rows' => $rows, 'totals' => self::computeTotals($rows));
	}

	public static function getAvailableSeasonIds(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array();
		}
		$years = array();
		$seasonYear=self::seasonYear($db);
		$sql = "SELECT DISTINCT ($seasonYear) AS sid
			FROM youthmatch_player MP
			INNER JOIN youthmatch M ON M.id = MP.match_id
			WHERE MP.player_id = " . $playerId . "
				AND MP.minutes_played > 0
				AND M.simulated = '1'
				AND M.matchdate > 0
			ORDER BY sid DESC";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$years[] = (int) ($row['sid'] ?? 0);
			}
			$res->free();
		}
		return $years;
	}

    private static function seasonYear(DbConnection $db): string {
        $year='YEAR(FROM_UNIXTIME(M.matchdate))';
        if (self::internationalMatch($db)==='0=1' || !(new CompetitionCenterData($db))->has('season_cycle','start_date')) {
            return $year;
        }
        return "CASE WHEN M.international_phase IS NOT NULL THEN COALESCE(
            (SELECT YEAR(FROM_UNIXTIME(NULLIF(C.start_date,0))) FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id
                WHERE S.id=M.youth_saison_id),$year) ELSE $year END";
    }

	public static function getCurrentSeasonId(DbConnection $db) {
		return (int) date('Y');
	}

	public static function getSeasonCompetitionOptions(DbConnection $db, $playerId, $seasonId, $scope) {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		if ($playerId < 1 || $seasonId < 1 || (string) $scope !== 'gesamt') {
			return array();
		}
        $options=[['key'=>'YL-0','label'=>'Jugendliga']];
        if (self::internationalMatch($db)!=='0=1') {
            require_once __DIR__.'/RmdSpotlightService.class.php';
            $seasonYear=self::seasonYear($db);
            if (RmdSpotlightService::query($db,"SELECT M.id FROM youthmatch M JOIN youthmatch_player P ON P.match_id=M.id
                WHERE M.international_phase IS NOT NULL AND M.simulated='1' AND P.minutes_played>0
                AND P.player_id=? AND ($seasonYear)=? LIMIT 1",[$playerId,$seasonId])) {
                $options[]=['key'=>'YL-UEFA','label'=>'UEFA Youth League'];
            }
        }
        return $options;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getSeasonMatchList(DbConnection $db, $playerId, $seasonId, $scope, $compKey = '', $limit = 20) {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		$limit = max(1, min(50, (int) $limit));
		if ($playerId < 1 || $seasonId < 1 || (string) $scope !== 'gesamt') {
			return array();
		}
		if (class_exists('YouthLeagueDataService')) {
			YouthLeagueDataService::ensureSchema($db);
		}

        $seasonYear=self::seasonYear($db);
        $competitionFilter=self::competitionFilter($db,$compKey);
        $international=self::internationalMatch($db);
		$sql = "SELECT
			M.id AS match_id,
			M.matchdate AS match_ts,
			M.home_team_id,
			M.guest_team_id,
			M.home_goals,
			M.guest_goals,
			MP.team_id AS player_team_id,
			MP.minutes_played AS minutes,
			MP.goals,
			MP.assists,
			MP.grade,
			MP.position,
			MP.position_main AS player_position_main,
			CASE WHEN $international THEN 'YL-UEFA' ELSE 'YL-0' END AS comp_key,
			CASE WHEN $international THEN 'UEFA Youth League' ELSE COALESCE(YL.name,'Jugendliga') END AS comp_label,
			COALESCE(PL.logo, '') AS league_logo,
			OH.name AS home_name,
			OG.name AS guest_name,
			OH.bild AS home_logo,
			OG.bild AS guest_logo
			FROM youthmatch_player MP
			INNER JOIN youthmatch M ON M.id = MP.match_id
			INNER JOIN verein OH ON OH.id = M.home_team_id
			INNER JOIN verein OG ON OG.id = M.guest_team_id
			LEFT JOIN youth_league YL ON YL.id = COALESCE(M.youth_league_id, 0)
			LEFT JOIN liga PL ON LOWER(TRIM(COALESCE(PL.land, ''))) = LOWER(TRIM(COALESCE(YL.land, '')))
				AND LOWER(TRIM(COALESCE(PL.name, ''))) = LOWER(TRIM(REPLACE(REPLACE(COALESCE(YL.name, ''), ' U19', ''), ' u19', '')))
			WHERE MP.player_id = " . $playerId . "
				AND MP.minutes_played > 0
				AND M.simulated = '1'
				AND ($seasonYear) = " . $seasonId . " $competitionFilter
			ORDER BY M.matchdate DESC
			LIMIT " . $limit;

		$rows = array();
		$res = @$db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$ctx = rtrim((string) (function_exists('getConfig') ? getConfig('context_root') : ''), '/');
		while ($row = $res->fetch_assoc()) {
			$playerTeamId = (int) ($row['player_team_id'] ?? 0);
			$homeId = (int) ($row['home_team_id'] ?? 0);
			$isHome = ($playerTeamId === $homeId);
			$oppName = $isHome ? (string) ($row['guest_name'] ?? '') : (string) ($row['home_name'] ?? '');
			$oppLogo = $isHome ? (string) ($row['guest_logo'] ?? '') : (string) ($row['home_logo'] ?? '');
			$hg = (int) ($row['home_goals'] ?? 0);
			$gg = (int) ($row['guest_goals'] ?? 0);
			$rows[] = array(
				'match_id' => (int) ($row['match_id'] ?? 0),
				'match_ts' => (int) ($row['match_ts'] ?? 0),
				'date_label' => ((int) ($row['match_ts'] ?? 0)) > 0 && function_exists('getFormattedDate')
					? getFormattedDate((int) $row['match_ts']) : '—',
				'comp_label' => (string) ($row['comp_label'] ?? 'Jugendliga'),
				'comp_key' => (string) ($row['comp_key'] ?? 'YL-0'),
				'league_logo' => (string) ($row['league_logo'] ?? ''),
				'league_logo_url' => strlen((string) ($row['league_logo'] ?? ''))
					? $ctx . '/uploads/league/' . rawurlencode((string) $row['league_logo']) : '',
				'is_home' => $isHome,
				'opponent_name' => $oppName,
				'opponent_logo' => $oppLogo,
				'opponent_logo_url' => strlen($oppLogo) ? $ctx . '/uploads/club/' . rawurlencode($oppLogo) : '',
				'score_label' => $hg . ':' . $gg,
				'result_class' => ($isHome && $hg > $gg) || (!$isHome && $gg > $hg) ? 'is-win'
					: (($hg === $gg) ? 'is-draw' : 'is-loss'),
				'minutes' => (int) ($row['minutes'] ?? 0),
				'goals' => (int) ($row['goals'] ?? 0),
				'assists' => (int) ($row['assists'] ?? 0),
				'grade' => (float) ($row['grade'] ?? 0),
				'grade_label' => ((float) ($row['grade'] ?? 0)) > 0
					? number_format((float) $row['grade'], 2, ',', '.') : '—',
				'position_label' => (string) ($row['position'] ?? ''),
			);
		}
		$res->free();
		return $rows;
	}

    private static function competitionFilter(DbConnection $db,string $compKey): string {
        $international=self::internationalMatch($db);
        return match ($compKey) {
            'YL-UEFA'=>" AND ($international)",
            'YL-0'=>" AND NOT ($international)",
            default=>'',
        };
    }

	public static function getSeasonMatchData(DbConnection $db, $playerId, $seasonId, $scope, string $compKey = '') {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		if ($playerId < 1) {
			return self::emptyMatchData();
		}

		$where = "MP.player_id = " . $playerId . " AND MP.minutes_played > 0 AND M.simulated = '1'";
		if ($seasonId > 0) {
			$where .= " AND (".self::seasonYear($db).") = ".$seasonId;
		}
		$where .= self::competitionFilter($db,$compKey);
		if ($scope !== 'gesamt') {
			return self::emptyMatchData();
		}

		$sql = "SELECT
			COUNT(*) AS matches,
			SUM(COALESCE(MP.minutes_played,0)) AS minutes,
			SUM(COALESCE(MP.goals,0)) AS goals,
			SUM(COALESCE(MP.assists,0)) AS assists,
			AVG(CASE WHEN MP.grade > 0 THEN MP.grade ELSE NULL END) AS grade_avg,
			SUM(COALESCE(MP.shoots,0)) AS shoots,
			0 AS shots_on_target,
			0 AS big_chances_missed,
			0 AS goals_inside_box,
			0 AS goals_outside_box,
			0 AS dribbles_won,
			SUM(COALESCE(MP.passes_successed,0)) AS passes_successed,
			SUM(COALESCE(MP.passes_failed,0)) AS passes_failed,
			SUM(COALESCE(MP.wontackles,0)) AS wontackles,
			SUM(COALESCE(MP.losttackles,0)) AS losttackles,
			SUM(COALESCE(MP.interceptions,0)) AS interceptions,
			SUM(COALESCE(MP.fouls_committed,0)) AS fouls_committed,
			SUM(COALESCE(MP.fouls_suffered,0)) AS fouls_suffered,
			0 AS ball_losses,
			0 AS blocked_shots,
			0 AS errors_leading_to_shots,
			0 AS errors_leading_to_goals,
			0 AS ball_wins_final_third,
			0 AS recoveries,
			0 AS sprint_duels_won,
			SUM(COALESCE(MP.ballcontacts,0)) AS run_distance_m,
			SUM(COALESCE(MP.saves,0)) AS saves,
			0 AS saves_inside_box,
			0 AS saves_outside_box,
			0 AS goalkeeper_catches,
			0 AS goalkeeper_parries,
			0 AS goals_conceded_inside_box,
			0 AS goals_conceded_outside_box
			FROM youthmatch_player MP
			INNER JOIN youthmatch M ON M.id = MP.match_id
			WHERE " . $where . " LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) {
			return self::emptyMatchData();
		}
		return self::buildMatchDataPayload($row);
	}

	private static function buildMatchDataPayload(array $row) {
		$minutes = max(0, (int) ($row['minutes'] ?? 0));
		$per90 = function ($v) use ($minutes) {
			$v = (float) $v;
			if ($minutes < 1) { return 0.0; }
			return round(($v / $minutes) * 90.0, 2);
		};
		$passesOk = (int) ($row['passes_successed'] ?? 0);
		$passesFail = (int) ($row['passes_failed'] ?? 0);
		$passesTotal = max(1, $passesOk + $passesFail);
		$tackleWon = (int) ($row['wontackles'] ?? 0);
		$tackleLost = (int) ($row['losttackles'] ?? 0);
		$tackleTotal = max(1, $tackleWon + $tackleLost);
		$shoots = max(0, (int) ($row['shoots'] ?? 0));
		$goals = max(0, (int) ($row['goals'] ?? 0));
		$conv = ($shoots > 0) ? min(100.0, round(($goals * 100.0) / $shoots, 1)) : 0.0;

		return array(
			'matches' => max(0, (int) ($row['matches'] ?? 0)),
			'minutes' => $minutes,
			'goals' => $goals,
			'assists' => max(0, (int) ($row['assists'] ?? 0)),
			'grade_avg' => isset($row['grade_avg']) ? (float) $row['grade_avg'] : 0.0,
			'run_distance_m' => max(0, (int) ($row['run_distance_m'] ?? 0)),
			'run_distance_per90_m' => $per90((int) ($row['run_distance_m'] ?? 0)),
			'sprint_duels_won' => max(0, (int) ($row['sprint_duels_won'] ?? 0)),
			'categories' => array(
				'angriff' => array(
					array('label' => 'Schüsse', 'value' => $shoots, 'per90' => $per90($shoots)),
					array('label' => 'Tor-Verwertung', 'value_text' => number_format($conv, 1, ',', '.') . '%'),
				),
				'paesse' => array(
					array('label' => 'Passquote', 'value_text' => number_format(($passesOk * 100.0) / $passesTotal, 1, ',', '.') . '% (' . $passesOk . '/' . ($passesOk + $passesFail) . ')'),
				),
				'verteidigung' => array(
					array('label' => 'Gew. Zweikämpfe', 'value_text' => $tackleWon . '/' . ($tackleWon + $tackleLost) . ' (' . number_format(($tackleWon * 100.0) / $tackleTotal, 1, ',', '.') . '%)'),
					array('label' => 'Abgefangene Bälle', 'value' => (int) ($row['interceptions'] ?? 0), 'per90' => $per90((int) ($row['interceptions'] ?? 0))),
					array('label' => 'Fouls (begangen / erlitten)', 'value_text' => ((int) ($row['fouls_committed'] ?? 0)) . ' / ' . ((int) ($row['fouls_suffered'] ?? 0))),
				),
				'torhueter' => array(
					array('label' => 'Paraden', 'value' => (int) ($row['saves'] ?? 0), 'per90' => $per90((int) ($row['saves'] ?? 0))),
				),
			)
		);
	}

	private static function emptyMatchData() {
		return array(
			'matches' => 0, 'minutes' => 0, 'goals' => 0, 'assists' => 0, 'grade_avg' => 0.0,
			'run_distance_m' => 0, 'run_distance_per90_m' => 0.0, 'sprint_duels_won' => 0,
			'categories' => array('angriff' => array(), 'paesse' => array(), 'verteidigung' => array(), 'torhueter' => array())
		);
	}

	public static function getEmptyTotals() {
		return array(
			'comp_label' => '',
			'matches' => 0,
			'goals' => 0,
			'assists' => 0,
			'yellow' => 0,
			'yellow_red' => 0,
			'red' => 0,
			'sub_in' => 0,
			'sub_out' => 0,
			'minutes' => 0,
			'grade_avg' => 0.0,
			'goals_against' => 0,
			'clean_sheets' => 0,
			'elf_des_tages' => null,
			'spieler_des_spiels' => 0,
		);
	}

	private static function normalizeRow(array $row) {
		$teamLogosRaw = isset($row['team_logos']) ? (string) $row['team_logos'] : '';
		$teamLogos = array();
		if (strlen($teamLogosRaw)) {
			$parts = explode('|', $teamLogosRaw);
			foreach ($parts as $p) {
				$p = trim((string) $p);
				if ($p !== '') {
					$teamLogos[$p] = $p;
				}
			}
			$teamLogos = array_values($teamLogos);
		}
		$label = isset($row['comp_label']) ? (string) $row['comp_label'] : '';
		if ($label !== '' && stripos($label, 'u19') === false) {
			$label .= ' U19';
		}
		return array(
			'comp_key' => isset($row['comp_key']) ? (string) $row['comp_key'] : '',
			'comp_label' => $label,
			'league_logo' => isset($row['league_logo']) ? trim((string) $row['league_logo']) : '',
			'team_logos' => $teamLogos,
			'matches' => (int) ($row['matches'] ?? 0),
			'goals' => (int) ($row['goals'] ?? 0),
			'assists' => (int) ($row['assists'] ?? 0),
			'yellow' => (int) ($row['yellow'] ?? 0),
			'yellow_red' => 0,
			'red' => (int) ($row['red'] ?? 0),
			'sub_in' => 0,
			'sub_out' => 0,
			'minutes' => (int) ($row['minutes'] ?? 0),
			'grade_avg' => isset($row['grade_avg']) ? (float) $row['grade_avg'] : 0.0,
			'goals_against' => (int) ($row['goals_against'] ?? 0),
			'clean_sheets' => (int) ($row['clean_sheets'] ?? 0),
			'elf_des_tages' => null,
			'spieler_des_spiels' => isset($row['spieler_des_spiels']) ? (int) $row['spieler_des_spiels'] : 0,
		);
	}

	private static function computeTotals(array $rows) {
		$t = self::getEmptyTotals();
		if (!count($rows)) {
			return $t;
		}
		$t['comp_label'] = 'Σ';
		$gradeNum = 0.0;
		$gradeDen = 0;
		foreach ($rows as $r) {
			$t['matches'] += (int) $r['matches'];
			$t['goals'] += (int) $r['goals'];
			$t['assists'] += (int) $r['assists'];
			$t['yellow'] += (int) $r['yellow'];
			$t['red'] += (int) $r['red'];
			$t['minutes'] += (int) $r['minutes'];
			$t['goals_against'] += (int) $r['goals_against'];
			$t['clean_sheets'] += (int) $r['clean_sheets'];
			$m = (int) $r['matches'];
			$t['spieler_des_spiels'] += (isset($r['spieler_des_spiels']) ? (int) $r['spieler_des_spiels'] : 0);
			if ($m > 0 && isset($r['grade_avg']) && (float) $r['grade_avg'] > 0) {
				$gradeNum += (float) $r['grade_avg'] * $m;
				$gradeDen += $m;
			}
		}
		if ($gradeDen > 0) {
			$t['grade_avg'] = $gradeNum / $gradeDen;
		}
		return $t;
	}
}

?>
