<?php
/**
 * „Titel & Erfolge“ im Vereinsprofil: Liga-Meisterschaften, nationale Pokale, CL/EL/Supercup (aus Spielen),
 * WM/EM für Nationalteams, plus Hall-of-Fame-Mannschaftsawards (international).
 */
class TeamTitlesService {

	private static function ctxRoot() {
		return rtrim((string) getConfig('context_root'), '/');
	}

	private static function baseFolder() {
		return defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__DIR__, 2);
	}

	/**
	 * Statisches Bild unter img/verein_titel/{name}.(png|svg|webp) oder leer.
	 */
	public static function resolveVereinTitelAssetWebPath($basename, bool $withContext = true) {
		$base = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $basename));
		if ($base === '') {
			return '';
		}
		$dir = self::baseFolder() . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'verein_titel' . DIRECTORY_SEPARATOR;
		foreach (array('png', 'svg', 'webp', 'jpg') as $ext) {
			$fn = $base . '.' . $ext;
			if (is_file($dir . $fn)) {
				return ($withContext ? self::ctxRoot() . '/' : '') . 'img/verein_titel/' . $fn;
			}
		}
		return '';
	}

	/**
	 * Landespokal-Icon: zuerst pro Liga-Datei pokal_liga_{id}, sonst pokal_default, sonst HoF-Override wäre möglich später.
	 */
	public static function resolveLandespokalIconWebPath(DbConnection $db, $leagueId) {
		$lid = (int) $leagueId;
		if ($lid > 0) {
			$p = self::resolveVereinTitelAssetWebPath('pokal_liga_' . $lid);
			if ($p !== '') {
				return $p;
			}
			$land = self::leagueField($db, $lid, 'land');
			$countryAsset = self::countryAssetKey($land);
			if ($countryAsset !== '') {
				$p = self::resolveVereinTitelAssetWebPath('cup_' . $countryAsset);
				if ($p !== '') return $p;
			}
		}
		$p = self::resolveVereinTitelAssetWebPath('pokal_default');
		return $p;
	}

	/**
	 * Meisterschafts-Icon: HoF-Upload Liga + liga_meister, sonst Fallback-Datei.
	 */
	public static function resolveMeisterIconWebPath(DbConnection $db, $leagueId) {
		$lid = (int) $leagueId;
		$existingFallback = '';
		if ($lid > 0 && class_exists('HallOfFameService')) {
			HallOfFameService::ensureSchema($db);
			$url = HallOfFameService::resolveAwardIconWebPathWithContext($db, 'liga_meister', 'league', (string) $lid);
			if ($url !== '' && strpos($url, '/uploads/hof_awards/') !== false) return $url;
			$existingFallback = $url;
		}
		if ($lid > 0) {
			$name = self::leagueField($db, $lid, 'name');
			$leagueAsset = self::leagueAssetKey($name);
			if ($leagueAsset !== '') {
				$p = self::resolveVereinTitelAssetWebPath('league_' . $leagueAsset);
				if ($p !== '') return $p;
			}
		}
		if ($existingFallback !== '') return $existingFallback;
		$p = self::resolveVereinTitelAssetWebPath('meister_default');
		return $p;
	}

	private static function leagueField(DbConnection $db, $leagueId, $field) {
		$field = in_array($field, array('name', 'land'), true) ? $field : 'name';
		$r = $db->querySelect('`' . $field . '`', 'liga', 'id = %d', (int) $leagueId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return $row ? (string) $row[$field] : '';
	}

	public static function leagueAssetKey($name) {
		$key = self::normCup($name);
		$map = array(
			'bundesliga' => 'bundesliga', '1. bundesliga' => 'bundesliga', '2. bundesliga' => '2_bundesliga',
			'premier league' => 'premier_league', 'laliga' => 'la_liga', 'ligue 1' => 'ligue_1', 'serie a' => 'serie_a',
			'eredivisie' => 'eredivisie', 'liga portugal' => 'liga_portugal', 'liga portugal betclic' => 'liga_portugal',
			'primeira liga' => 'liga_portugal', 'la liga' => 'la_liga', 'primera división' => 'la_liga',
			'süper lig' => 'super_lig', 'super lig' => 'super_lig'
		);
		return isset($map[$key]) ? $map[$key] : '';
	}

	private static function countryAssetKey($country) {
		$key = self::normCup($country);
		$map = array('deutschland'=>'deutschland','frankreich'=>'frankreich','italien'=>'italien','niederlande'=>'niederlande','portugal'=>'portugal','spanien'=>'spanien','türkei'=>'tuerkei','turkei'=>'tuerkei');
		return isset($map[$key]) ? $map[$key] : '';
	}

	private static function normCup($name) {
		return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name)), 'UTF-8');
	}

	/**
	 * @return string cl|el|sc|wm|em|national
	 */
	public static function classifyPokalname($pokalname) {
		$pn = self::normCup($pokalname);
		if ($pn === '') {
			return 'national';
		}
		$cl = self::normCup(getConfig('intcomp_cl_name', 'Champions League'));
		$el = self::normCup(getConfig('intcomp_el_name', 'Europa League'));
		$sc = self::normCup(getConfig('intcomp_supercup_name', 'Super Cup'));
		if ($pn === $cl || (strpos($pn, 'champions') !== false && strpos($pn, 'league') !== false)) {
			return 'cl';
		}
		if ($pn === $el || strpos($pn, 'europa league') !== false) {
			return 'el';
		}
		if ($pn === $sc || strpos($pn, 'supercup') !== false || strpos($pn, 'super cup') !== false) {
			return 'sc';
		}
		if (strpos($pn, 'weltmeist') !== false || strpos($pn, 'world cup') !== false) {
			return 'wm';
		}
		if (strpos($pn, 'europameist') !== false) {
			return 'em';
		}
		return 'national';
	}

	private static function winnerTeamId($homeId, $gastId, $homeTore, $gastTore) {
		$ht = (int) $homeTore;
		$gt = (int) $gastTore;
		if ($ht > $gt) {
			return (int) $homeId;
		}
		if ($gt > $ht) {
			return (int) $gastId;
		}
		return 0;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function fetchCupFinalWins(DbConnection $db, $teamId) {
		$tid = (int) $teamId;
		if ($tid < 1) {
			return array();
		}
		$sql = 'SELECT M.id, M.saison_id, S.name AS season_name, M.pokalname, M.home_verein, M.gast_verein, M.home_tore, M.gast_tore, '
			. 'VH.name AS home_name, VG.name AS gast_name '
			. 'FROM `spiel` M '
			. 'INNER JOIN `saison` S ON S.id = M.saison_id '
			. 'LEFT JOIN `verein` VH ON VH.id = M.home_verein '
			. 'LEFT JOIN `verein` VG ON VG.id = M.gast_verein '
			. "WHERE M.spieltyp = 'Pokalspiel' AND M.pokalrunde = 'Finale' AND M.berechnet = '1' "
			. 'AND (M.home_verein = ' . $tid . ' OR M.gast_verein = ' . $tid . ') '
			. 'ORDER BY M.saison_id DESC, M.id DESC';
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$w = self::winnerTeamId($row['home_verein'], $row['gast_verein'], $row['home_tore'], $row['gast_tore']);
				if ($w !== $tid) {
					continue;
				}
				$oppId = ((int) $row['home_verein'] === $tid) ? (int) $row['gast_verein'] : (int) $row['home_verein'];
				$oppName = ((int) $row['home_verein'] === $tid) ? (string) $row['gast_name'] : (string) $row['home_name'];
				$row['opponent_id'] = $oppId;
				$row['opponent_name'] = $oppName;
				$row['cup_kind'] = self::classifyPokalname($row['pokalname']);
				$row['score_label'] = (int) $row['home_tore'] . ':' . (int) $row['gast_tore'];
				$out[] = $row;
			}
			$r->free();
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function fetchLeagueChampionships(DbConnection $db, $teamId) {
		$tid = (int) $teamId;
		if ($tid < 1) {
			return array();
		}
		$sql = 'SELECT A.id AS achievement_id, S.id AS season_id, S.name AS season_name, L.id AS league_id, L.name AS league_name, '
			. 'U.id AS user_id, U.nick AS user_name '
			. 'FROM `achievement` A '
			. 'INNER JOIN `saison` S ON S.id = A.season_id '
			. 'INNER JOIN `liga` L ON L.id = S.liga_id '
			. 'LEFT JOIN `user` U ON U.id = A.user_id '
			. 'WHERE A.team_id = ' . $tid . ' AND A.`rank` = 1 AND A.season_id IS NOT NULL '
			. 'ORDER BY S.id DESC';
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$out[] = $row;
			}
			$r->free();
		}
		return $out;
	}

	/**
	 * Ergänzt eine noch nicht final geschriebene Meisterschaft, wenn sie mathematisch nicht mehr zu verlieren ist.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function fetchClinchedLeagueChampionship(DbConnection $db, $teamId, $primaryLeagueId, array $existingWins) {
		$tid = (int) $teamId;
		$leagueId = (int) $primaryLeagueId;
		if ($tid < 1 || $leagueId < 1) {
			return null;
		}

		$seasonRes = @$db->connection->query(
			'SELECT S.id AS season_id, S.name AS season_name, L.id AS league_id, L.name AS league_name '
			. 'FROM `saison` S INNER JOIN `liga` L ON L.id = S.liga_id '
			. 'WHERE S.liga_id = ' . $leagueId . " AND S.beendet = '0' "
			. 'ORDER BY S.id DESC LIMIT 1'
		);
		$season = $seasonRes ? $seasonRes->fetch_assoc() : null;
		if ($seasonRes) {
			$seasonRes->free();
		}
		if (!$season) {
			return null;
		}
		$seasonId = (int) ($season['season_id'] ?? 0);
		foreach ($existingWins as $win) {
			if ((int) ($win['season_id'] ?? 0) === $seasonId) {
				return null;
			}
		}

		$tableSql = 'SELECT V.id AS team_id, V.name AS team_name, V.user_id, U.nick AS user_name, '
			. 'V.sa_punkte AS points, (V.sa_tore - V.sa_gegentore) AS goal_diff, V.sa_siege AS wins, V.sa_unentschieden AS draws, '
			. 'V.sa_tore AS goals_for, V.sa_spiele AS matches '
			. 'FROM `verein` V LEFT JOIN `user` U ON U.id = V.user_id '
			. 'WHERE V.liga_id = ' . $leagueId . " AND V.status = '1' "
			. 'ORDER BY ' . self::leagueStandingsOrderSql('V') . ' LIMIT 2';
		$tableRes = @$db->connection->query($tableSql);
		$leader = $tableRes ? $tableRes->fetch_assoc() : null;
		$second = $tableRes ? $tableRes->fetch_assoc() : null;
		if ($tableRes) {
			$tableRes->free();
		}
		if (!$leader || (int) ($leader['team_id'] ?? 0) !== $tid) {
			return null;
		}

		$remaining = 0;
		$remRes = @$db->connection->query(
			'SELECT COUNT(DISTINCT M.spieltag) AS remaining_matchdays '
			. 'FROM `spiel` M '
			. "WHERE M.spieltyp = 'Ligaspiel' AND M.liga_id = " . $leagueId
			. ' AND M.saison_id = ' . $seasonId
			. " AND (M.berechnet IS NULL OR M.berechnet <> '1')"
		);
		if ($remRes) {
			$remRow = $remRes->fetch_assoc();
			$remaining = (int) ($remRow['remaining_matchdays'] ?? 0);
			$remRes->free();
		}

		$pointsWin = defined('POINTS_WIN') ? (int) POINTS_WIN : 3;
		$leaderPoints = (int) ($leader['points'] ?? 0);
		$secondPoints = $second ? (int) ($second['points'] ?? 0) : -999999;
		if ($leaderPoints <= $secondPoints + ($remaining * $pointsWin)) {
			return null;
		}

		return array(
			'achievement_id' => 0,
			'season_id' => $seasonId,
			'season_name' => (string) ($season['season_name'] ?? ''),
			'league_id' => (int) ($season['league_id'] ?? $leagueId),
			'league_name' => (string) ($season['league_name'] ?? ''),
			'user_id' => (int) ($leader['user_id'] ?? 0),
			'user_name' => (string) ($leader['user_name'] ?? ''),
			'clinched' => 1,
			'remaining_matchdays' => $remaining,
		);
	}

	/**
	 * Hall of Fame: Einträge mit team_id, ohne Spieler (Mannschaft / User-only ausgeschlossen wenn player gesetzt).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function fetchHofTeamRows(DbConnection $db, $teamId, $mode) {
		$tid = (int) $teamId;
		$mode = (string) $mode; // global | intl_club | intl_nt
		if ($tid < 1 || !class_exists('HallOfFameService')) {
			return array();
		}
		HallOfFameService::ensureSchema($db);
		$sql = 'SELECT E.award_code, E.season_id, E.stat_line, S.name AS season_name, A.name AS award_name '
			. 'FROM `hall_of_fame_award_entry` E '
			. 'LEFT JOIN `hall_of_fame_award` A ON A.code = E.award_code '
			. 'LEFT JOIN `saison` S ON S.id = E.season_id '
			. 'WHERE E.team_id = ' . $tid
			. ' AND (E.player_id IS NULL OR E.player_id = 0) ';
		if ($mode === 'global') {
			$sql .= " AND E.award_code LIKE 'klub\\_%' ";
		} elseif ($mode === 'intl_nt') {
			$sql .= " AND (E.award_code LIKE 'int\\_wm\\_%' OR E.award_code LIKE 'int\\_em\\_%') ";
		} else {
			$sql .= " AND E.award_code LIKE 'int\\_%' AND E.award_code NOT LIKE 'int\\_wm\\_%' AND E.award_code NOT LIKE 'int\\_em\\_%' ";
		}
		$sql .= ' ORDER BY E.season_id DESC, E.id DESC';
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$out[] = $row;
			}
			$r->free();
		}
		return $out;
	}

	private static function yearsPreview(array $rows, $seasonKey = 'season_name') {
		$ys = array();
		foreach ($rows as $row) {
			$y = trim((string) ($row[$seasonKey] ?? ''));
			if ($y !== '' && !in_array($y, $ys, true)) {
				$ys[] = $y;
			}
		}
		return $ys;
	}

	private static function leagueStandingsOrderSql($tableAlias = '') {
		$p = strlen((string) $tableAlias) ? rtrim((string) $tableAlias, '.') . '.' : '';
		return $p . 'sa_punkte DESC, (' . $p . 'sa_tore - ' . $p . 'sa_gegentore) DESC, '
			. $p . 'sa_siege DESC, ' . $p . 'sa_unentschieden DESC, ' . $p . 'sa_tore DESC, ' . $p . 'name ASC';
	}

	private static function hofIconUrl(DbConnection $db, $awardCode) {
		if (!class_exists('HallOfFameService')) {
			return '';
		}
		$ck = HallOfFameService::extractIntlCompKeyFromAwardCode($awardCode);
		if ($ck !== '') {
			return HallOfFameService::resolveAwardIconWebPathWithContext($db, $awardCode, 'intl', $ck);
		}
		return HallOfFameService::resolveAwardIconWebPath($awardCode);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function getTitlesPresentation(DbConnection $db, $teamId, $isNationalTeam, $primaryLeagueId) {
		$teamId = (int) $teamId;
		$primaryLeagueId = (int) $primaryLeagueId;
		$isNt = $isNationalTeam === true || $isNationalTeam === 1 || $isNationalTeam === '1';

		$leagueWins = $isNt ? array() : self::fetchLeagueChampionships($db, $teamId);
		if (!$isNt) {
			$clinchedLeagueWin = self::fetchClinchedLeagueChampionship($db, $teamId, $primaryLeagueId, $leagueWins);
			if ($clinchedLeagueWin) {
				array_unshift($leagueWins, $clinchedLeagueWin);
			}
		}
		$cupWins = self::fetchCupFinalWins($db, $teamId);

		$natCups = array();
		$byKind = array('cl' => array(), 'el' => array(), 'sc' => array(), 'wm' => array(), 'em' => array());
		foreach ($cupWins as $cw) {
			$k = $cw['cup_kind'];
			if ($k === 'national') {
				$natCups[] = $cw;
			} elseif (isset($byKind[$k])) {
				$byKind[$k][] = $cw;
			}
		}

		if ($isNt) {
			$intlCupRows = array_merge($byKind['wm'], $byKind['em']);
		} else {
			$intlCupRows = array_merge($byKind['cl'], $byKind['el'], $byKind['sc']);
		}

		$hofIntlRows = self::fetchHofTeamRows($db, $teamId, $isNt ? 'intl_nt' : 'intl_club');
		$hofGlobalRows = $isNt ? array() : self::fetchHofTeamRows($db, $teamId, 'global');

		$leagueIconLeagueId = $primaryLeagueId;
		if ($leagueIconLeagueId < 1 && count($leagueWins)) {
			$leagueIconLeagueId = (int) ($leagueWins[0]['league_id'] ?? 0);
		}

		$summary = array(
			'league' => count($leagueWins),
			'pokal' => count($natCups),
			'cl' => count($byKind['cl']),
			'el' => count($byKind['el']),
			'sc' => count($byKind['sc']),
			'wm' => count($byKind['wm']),
			'em' => count($byKind['em']),
		);

		$summaryIcons = array(
			'league' => self::resolveMeisterIconWebPath($db, $leagueIconLeagueId),
			'pokal' => self::resolveLandespokalIconWebPath($db, $leagueIconLeagueId),
			'cl' => self::resolveVereinTitelAssetWebPath('cl') ?: self::resolveVereinTitelAssetWebPath('intl_cl'),
			'el' => self::resolveVereinTitelAssetWebPath('el') ?: self::resolveVereinTitelAssetWebPath('intl_el'),
			'sc' => self::resolveVereinTitelAssetWebPath('supercup') ?: self::resolveVereinTitelAssetWebPath('sc'),
			'wm' => self::resolveVereinTitelAssetWebPath('wm') ?: self::resolveVereinTitelAssetWebPath('intl_wm'),
			'em' => self::resolveVereinTitelAssetWebPath('em') ?: self::resolveVereinTitelAssetWebPath('intl_em'),
		);

		$nationalRows = array();
		if (!$isNt) {
			$nationalRows[] = array(
				'key' => 'meister',
				'title_key' => 'team_titles_row_meister',
				'icon_url' => self::resolveMeisterIconWebPath($db, $leagueIconLeagueId),
				'years' => self::yearsPreview($leagueWins),
				'count' => count($leagueWins),
				'details' => $leagueWins,
			);
			$nationalRows[] = array(
				'key' => 'landespokal',
				'title_key' => 'team_titles_row_pokal',
				'icon_url' => self::resolveLandespokalIconWebPath($db, $leagueIconLeagueId),
				'years' => self::yearsPreview($natCups),
				'count' => count($natCups),
				'details' => $natCups,
			);
		}

		$intlRows = array();
		if ($isNt) {
			if (count($byKind['wm'])) {
				$intlRows[] = array(
					'key' => 'wm',
					'title_key' => 'team_titles_row_wm',
					'icon_url' => $summaryIcons['wm'],
					'years' => self::yearsPreview($byKind['wm']),
					'count' => count($byKind['wm']),
					'details' => $byKind['wm'],
					'kind' => 'cup',
				);
			}
			if (count($byKind['em'])) {
				$intlRows[] = array(
					'key' => 'em',
					'title_key' => 'team_titles_row_em',
					'icon_url' => $summaryIcons['em'],
					'years' => self::yearsPreview($byKind['em']),
					'count' => count($byKind['em']),
					'details' => $byKind['em'],
					'kind' => 'cup',
				);
			}
		} else {
			$rowDefs = array(
				'cl' => 'team_titles_row_cl',
				'el' => 'team_titles_row_el',
				'sc' => 'team_titles_row_sc',
			);
			foreach ($rowDefs as $kind => $msgKey) {
				if (!count($byKind[$kind])) {
					continue;
				}
				$iconKey = $kind === 'sc' ? 'sc' : $kind;
				$intlRows[] = array(
					'key' => $kind,
					'title_key' => $msgKey,
					'icon_url' => $summaryIcons[$iconKey],
					'years' => self::yearsPreview($byKind[$kind]),
					'count' => count($byKind[$kind]),
					'details' => $byKind[$kind],
					'kind' => 'cup',
				);
			}
		}

		$buildGroups = function (array $rows) use ($db) {
			$groups = array();
			foreach ($rows as $hr) {
				$code = (string) $hr['award_code'];
				if (!isset($groups[$code])) {
					$groups[$code] = array(
						'award_code' => $code,
						'award_name' => (string) ($hr['award_name'] ?? $code),
						'icon_url' => TeamTitlesService::hofIconUrl($db, $code),
						'wins' => array(),
					);
				}
				$groups[$code]['wins'][] = $hr;
			}
			foreach ($groups as &$g) {
				$g['count'] = count($g['wins']);
				$g['years'] = TeamTitlesService::yearsPreview($g['wins'], 'season_name');
			}
			unset($g);
			return array_values($groups);
		};
		$hofTeamGroups = $buildGroups($hofIntlRows);
		$hofGlobalGroups = $buildGroups($hofGlobalRows);

		$timeline = array();
		foreach ($leagueWins as $lw) {
			$timeline[] = array(
				'type' => 'league',
				'season_name' => (string) ($lw['season_name'] ?? ''),
				'label' => (string) ($lw['league_name'] ?? ''),
				'sub' => '',
				'icon_url' => self::resolveMeisterIconWebPath($db, (int) ($lw['league_id'] ?? 0)),
			);
		}
		foreach ($intlCupRows as $cw) {
			$timeline[] = array(
				'type' => 'cup',
				'season_name' => (string) ($cw['season_name'] ?? ''),
				'label' => (string) ($cw['pokalname'] ?? ''),
				'sub' => isset($cw['opponent_name']) ? (string) $cw['opponent_name'] : '',
				'icon_url' => $summaryIcons[$cw['cup_kind']] ?? self::resolveVereinTitelAssetWebPath($cw['cup_kind']),
			);
		}
		foreach ($natCups as $cw) {
			$timeline[] = array(
				'type' => 'cup',
				'season_name' => (string) ($cw['season_name'] ?? ''),
				'label' => (string) ($cw['pokalname'] ?? ''),
				'sub' => isset($cw['opponent_name']) ? (string) $cw['opponent_name'] : '',
				'icon_url' => $summaryIcons['pokal'],
			);
		}
		usort($timeline, function ($a, $b) {
			return strcmp((string) ($b['season_name'] ?? ''), (string) ($a['season_name'] ?? ''));
		});
		$timeline = array_slice($timeline, 0, 8);

		$hasAny = count($leagueWins) + count($natCups) + count($intlCupRows) + count($hofIntlRows) + count($hofGlobalRows) > 0;

		return array(
			'is_national_team' => $isNt,
			'summary' => $summary,
			'summary_icons' => $summaryIcons,
			'national_rows' => $nationalRows,
			'international_rows' => $intlRows,
			'hof_team_groups' => $hofTeamGroups,
			'hof_global_groups' => $hofGlobalGroups,
			'timeline' => $timeline,
			'has_any' => $hasAny,
			'primary_league_id' => $leagueIconLeagueId,
		);
	}
}
