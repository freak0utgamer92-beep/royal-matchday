<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Data service for matches.
 */
class MatchesDataService {
	private static $_clubColorColumnsAvailable = null;

	private static function _stripSeasonSuffixFromCupName($cupName) {
		$cupName = trim((string) $cupName);
		$cupName = preg_replace('/\s+Saison\s+\d+\s*$/i', '', $cupName);
		return trim((string) $cupName);
	}

	private static function _cupRoundSortWeight($roundName) {
		$rn = trim((string) $roundName);
		$l = function_exists('mb_strtolower') ? mb_strtolower($rn, 'UTF-8') : strtolower($rn);
		if (class_exists('NationalCupService')) {
			foreach (NationalCupService::qualificationRoundNamesForMatching() as $qa) {
				$ql = function_exists('mb_strtolower') ? mb_strtolower(trim((string) $qa), 'UTF-8') : strtolower(trim((string) $qa));
				if ($l === $ql) {
					return 10;
				}
			}
		} elseif ($l === 'qualifikation') {
			return 10;
		}
		if ($l === 'runde 1') return 20;
		if ($l === 'sechzehntelfinale') return 30;
		if ($l === 'achtelfinale') return 40;
		if ($l === 'viertelfinale' || $l === '1/4-finale' || $l === '1/4 finale' || $l === 'quarterfinal' || $l === 'quarter-finals' || $l === 'quarter finals') return 50;
		if ($l === 'halbfinale' || $l === '1/2-finale' || $l === '1/2 finale' || $l === 'semifinale' || $l === 'semifinals') return 60;
		if ($l === 'finale') return 70;
		if (preg_match('/^runde\s+(\d+)$/i', $rn, $m)) {
			return 20 + ((int) $m[1]);
		}
		return 1000;
	}

	/**
	 * Entfernt unsichtbare Unicode-Leerzeichen (NBSP U+00A0, schmales NBSP, BOM, ZWSP …).
	 * Excel/phpMyAdmin-Kopien landen sonst als „anderer“ Pokalname in <code>spiel</code> — die Oberfläche zeigt dann nur einen Teil der Runden.
	 */
	private static function _normalizePokalLabelForQuery($s) {
		$s = trim((string) $s);
		if ($s === '' || !function_exists('preg_replace')) {
			return $s;
		}
		return trim(preg_replace('/[\x{00A0}\x{FEFF}\x{202F}\x{2007}\x{200B}-\x{200D}]+/u', '', $s));
	}

	/**
	 * SQL-Ausdruck: Spalte wie {@see _normalizePokalLabelForQuery} normalisiert (UTF-8-NBSP C2A0, UTF-8-BOM EFBBBF, schmales NBSP E280AF).
	 *
	 * @param string $columnExpr z. B. <code>M.pokalname</code> oder <code>pokalname</code>
	 */
	private static function _sqlPokalLabelNormalizedExpr($columnExpr) {
		$columnExpr = trim((string) $columnExpr);
		return 'TRIM(REPLACE(REPLACE(REPLACE(COALESCE(' . $columnExpr . ',\'\'), UNHEX(\'C2A0\'), \'\'), UNHEX(\'EFBBBF\'), \'\'), UNHEX(\'E280AF\'), \'\'))';
	}

	/**
	 * Identische offene Ansetzungen (z. B. doppelte spiel-Zeilen) nur einmal zurückgeben — niedrigste match_id zuerst.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @param int $maxNumber
	 * @return array<int,array<string,mixed>>
	 */
	private static function _dedupeNextMatchRows(array $rows, $maxNumber) {
		$maxNumber = (int) $maxNumber;
		if ($maxNumber < 1) {
			return array();
		}
		$seen = array();
		$out = array();
		foreach ($rows as $match) {
			if (!is_array($match)) {
				continue;
			}
			$hid = (int) ($match['match_home_id'] ?? 0);
			$gid = (int) ($match['match_guest_id'] ?? 0);
			$a = min($hid, $gid);
			$b = max($hid, $gid);
			$ts = (int) ($match['match_date'] ?? 0);
			$rawType = trim((string) ($match['match_type'] ?? ''));
			$pn = trim((string) ($match['match_pokalname'] ?? ''));
			$pr = trim((string) ($match['match_pokalrunde'] ?? ''));
			$sid = (int) ($match['match_saison_id'] ?? 0);
			$lid = (int) ($match['match_liga_id'] ?? 0);
			$md = (int) ($match['match_spieltag'] ?? 0);
			$key = $rawType . '|' . $sid . '|' . $lid . '|' . $md . '|' . $ts . '|' . $a . '-' . $b . '|' . $pn . '|' . $pr;
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$match['match_type'] = self::_convertLeagueType($rawType);
			$out[] = $match;
			if (count($out) >= $maxNumber) {
				break;
			}
		}
		return $out;
	}

	public static function getNextMatches(WebSoccer $websoccer, DbConnection $db, $clubId, $maxNumber, ?int $calendarStart = null, ?int $calendarEnd = null) {
		$fromTable = self::_getFromPart($websoccer);
		self::ensureSpielCupJoinOnFrom($db, $fromTable);

		// where
		// Allow editing formations shortly before kickoff even if kickoff time is already reached,
		// as long as the simulation has not started yet (minutes NULL/0).
		$whereCondition = 'M.berechnet != \'1\' AND (HOME.id = %d OR GUEST.id = %d) AND (M.datum > %d OR (M.datum <= %d AND (M.minutes IS NULL OR M.minutes = 0))) ORDER BY M.datum ASC, M.id ASC';
		$now = getNowAsTimestamp();
		$parameters = array($clubId, $clubId, $now, $now);
		if ($calendarStart !== null && $calendarEnd !== null) {
			$whereCondition = '(HOME.id = %d OR GUEST.id = %d) AND M.datum >= %d AND M.datum < %d ORDER BY M.datum ASC, M.id ASC';
			$parameters = array($clubId, $clubId, $calendarStart, $calendarEnd);
		}


		// select
		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'match_date';
		$columns['M.spieltyp'] = 'match_type';
		$columns['M.saison_id'] = 'match_saison_id';
		$columns['M.liga_id'] = 'match_liga_id';
		$columns['M.spieltag'] = 'match_spieltag';
		self::appendSpielCupSelectColumns($db, $columns, 'match_pokalname', 'match_pokalrunde');
		$columns['HOME.id'] = 'match_home_id';
		$columns['HOME.name'] = 'match_home_name';
		$columns['GUEST.id'] = 'match_guest_id';
		$columns['GUEST.name'] = 'match_guest_name';

		$maxNumber = (int) $maxNumber;
		$fetchCap = $maxNumber;
		if ($maxNumber > 0) {
			$fetchCap = min(250, max(40, $maxNumber * 6));
		}
		$limitArg = ($maxNumber > 0 && $fetchCap > 0) ? (string) $fetchCap : null;
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limitArg);
		$matches = array();
		while ($match = $result->fetch_array()) {
			$matches[] = $match;
		}
		$result->free();

		return self::_dedupeNextMatchRows($matches, $calendarStart !== null && $calendarEnd !== null ? PHP_INT_MAX : $maxNumber);
	}

	public static function getNextMatch(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$fromTable = self::_getFromPart($websoccer);
		$formationTable = 'aufstellung';
		$fromTable .= ' LEFT JOIN ' . $formationTable . ' AS HOME_F ON HOME_F.verein_id = HOME.id AND HOME_F.match_id = M.id';
		$fromTable .= ' LEFT JOIN ' . $formationTable . ' AS GUEST_F ON GUEST_F.verein_id = GUEST.id AND GUEST_F.match_id = M.id';

		// where
		$whereCondition = 'M.berechnet != \'1\' AND (HOME.id = %d OR GUEST.id = %d) AND (M.datum > %d OR (M.datum <= %d AND (M.minutes IS NULL OR M.minutes = 0))) ORDER BY M.datum ASC, M.id ASC';
		$now = getNowAsTimestamp();
		$parameters = array($clubId, $clubId, $now, $now);

		// select
		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'match_date';
		$columns['M.spieltyp'] = 'match_type';
		$columns['HOME.id'] = 'match_home_id';
		$columns['HOME.name'] = 'match_home_name';
		$columns['HOME_F.id'] = 'match_home_formation_id';
		$columns['GUEST.id'] = 'match_guest_id';
		$columns['GUEST.name'] = 'match_guest_name';
		$columns['GUEST_F.id'] = 'match_guest_formation_id';

		$matchinfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);

		$pend = self::_tryBuildCupPendingQueueNextMatch($websoccer, $db, (int) $clubId);

		if (!count($matchinfos)) {
			return $pend ? $pend : array();
		}
		$matchinfo = $matchinfos[0];
		$matchinfo['match_type'] = self::_convertLeagueType($matchinfo['match_type']);
		if ($pend && (int) ($pend['match_date'] ?? 0) > 0
				&& (int) ($pend['match_date'] ?? 0) < (int) ($matchinfo['match_date'] ?? 0)) {
			return $pend;
		}
		return $matchinfo;
	}

	public static function getLiveMatch(WebSoccer $websoccer, DbConnection $db) {
		$fromTable = self::_getFromPart($websoccer);

		// where
		$whereCondition = 'M.berechnet != \'1\' AND M.minutes > 0 AND (HOME.user_id = %d OR GUEST.user_id = %d) AND M.datum < %d ORDER BY M.datum DESC';
		$parameters = array($websoccer->getUser()->id, $websoccer->getUser()->id,getNowAsTimestamp());

		// select
		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'match_date';
		$columns['M.spieltyp'] = 'match_type';
		$columns['HOME.id'] = 'match_home_id';
		$columns['HOME.name'] = 'match_home_name';
		$columns['GUEST.id'] = 'match_guest_id';
		$columns['GUEST.name'] = 'match_guest_name';

		$matchinfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);

		if (!count($matchinfos)) {
			$matchinfo = array();
		} else {
			$matchinfo = $matchinfos[0];
			$matchinfo['match_type'] = self::_convertLeagueType($matchinfo['match_type']);
		}

		return $matchinfo;
	}

	public static function getMatchById(WebSoccer $websoccer, DbConnection $db, $matchId, $loadStadiumInfo = TRUE, $loadSeasonInfo = FALSE) {
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($db);
		}

		$fromTable = self::_getFromPart($websoccer);
		self::ensureSpielCupJoinOnFrom($db, $fromTable);

		if ($loadStadiumInfo) {
			$fromTable .= ' LEFT JOIN stadion AS S ON  S.id = IF(M.stadion_id IS NOT NULL, M.stadion_id, HOME.stadion_id)';
			$columns['S.name'] = 'match_stadium_name';
			$columns['S.picture'] = 'match_stadium_picture';
		}

		if ($loadSeasonInfo) {
			$fromTable .= ' LEFT JOIN saison AS SEASON ON SEASON.id = M.saison_id';
			$columns['SEASON.name'] = 'match_season_name';
			$columns['SEASON.liga_id'] = 'match_league_id';
			$fromTable .= ' LEFT JOIN liga AS MATCH_LEAGUE ON MATCH_LEAGUE.id = SEASON.liga_id';
			$columns['MATCH_LEAGUE.name'] = 'match_league_name';
		}

		$fromTable .= ' LEFT JOIN liga AS HOME_LEAGUE_LAND ON HOME_LEAGUE_LAND.id = HOME.liga_id';
		$columns['HOME_LEAGUE_LAND.land'] = 'match_home_league_land';

		// where
		$whereCondition = 'M.id = %d';
		$parameters = $matchId;

		// select
		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'match_date';
		$columns['M.spieltyp'] = 'match_type';
		$columns['HOME.id'] = 'match_home_id';
		$columns['HOME.name'] = 'match_home_name';
		$columns['HOME.nationalteam'] = 'match_home_nationalteam';
		$columns['HOME.bild'] = 'match_home_picture';
		if (self::hasClubColorColumns($db)) {
			$columns['HOME.color_primary'] = 'match_home_color_primary';
			$columns['HOME.color_secondary'] = 'match_home_color_secondary';
		}
		$columns['GUEST.id'] = 'match_guest_id';
		$columns['GUEST.name'] = 'match_guest_name';
		$columns['GUEST.nationalteam'] = 'match_guest_nationalteam';
		$columns['GUEST.bild'] = 'match_guest_picture';
		if (self::hasClubColorColumns($db)) {
			$columns['GUEST.color_primary'] = 'match_guest_color_primary';
			$columns['GUEST.color_secondary'] = 'match_guest_color_secondary';
		}
		self::appendSpielCupSelectColumns($db, $columns, 'match_cup_name', 'match_cup_round');
		self::appendSpielCupGroupColumn($db, $columns, 'match_cup_group');
		$columns['M.spieltag'] = 'match_matchday';
		$columns['M.saison_id'] = 'match_season_id';
		$columns['M.berechnet'] = 'match_simulated';
		$columns['M.home_tore'] = 'match_goals_home';
		$columns['M.gast_tore'] = 'match_goals_guest';
		if (self::spielTableHasColumn($db, 'decision_type')) {
			$columns['M.decision_type'] = 'match_decision_type';
		}
		if (self::spielTableHasColumn($db, 'home_penalty_goals')) {
			$columns['M.home_penalty_goals'] = 'match_penalty_goals_home';
			$columns['M.gast_penalty_goals'] = 'match_penalty_goals_guest';
		}
		if (self::spielTableHasColumn($db, 'home_goals_after_90')) {
			$columns['M.home_goals_after_90'] = 'match_goals_after_90_home';
			$columns['M.gast_goals_after_90'] = 'match_goals_after_90_guest';
		}
		if (self::spielTableHasColumn($db, 'home_goals_after_120')) {
			$columns['M.home_goals_after_120'] = 'match_goals_after_120_home';
			$columns['M.gast_goals_after_120'] = 'match_goals_after_120_guest';
		}
		if (self::spielTableHasColumn($db, 'regular_time_end_minute')) {
			$columns['M.regular_time_end_minute'] = 'match_regular_time_end_minute';
		}
		if (self::spielTableHasColumn($db, 'extra_time_end_minute')) {
			$columns['M.extra_time_end_minute'] = 'match_extra_time_end_minute';
		}
		if (self::spielTableHasColumn($db, 'first_half_stoppage_minutes')) {
			$columns['M.first_half_stoppage_minutes'] = 'match_first_half_stoppage_minutes';
		}
		if (self::spielTableHasColumn($db, 'extra_first_half_stoppage_minutes')) {
			$columns['M.extra_first_half_stoppage_minutes'] = 'match_extra_first_half_stoppage_minutes';
		}
		if (self::spielTableHasColumn($db, 'live_pause_until')) {
			$columns['M.live_pause_until'] = 'match_live_pause_until';
		}
		$columns['M.bericht'] = 'match_deprecated_report';
		$columns['M.minutes'] = 'match_minutes';
		$columns['M.home_noformation'] = 'match_home_noformation';
		$columns['M.guest_noformation'] = 'match_guest_noformation';
		$columns['M.home_user_id'] = 'match_home_user_id';
		$columns['M.gast_user_id'] = 'match_guest_user_id';
		$columns['HOMEUSER.nick'] = 'match_home_user_nick';
		$columns['HOMEUSER.picture'] = 'match_home_user_picture';
		$columns['HOMEUSER.email'] = 'match_home_user_email';
		$columns['GUESTUSER.nick'] = 'match_guest_user_nick';
		$columns['GUESTUSER.picture'] = 'match_guest_user_picture';
		$columns['GUESTUSER.email'] = 'match_guest_user_email';
		$columns['M.zuschauer'] = 'match_audience';
		$columns['M.soldout'] = 'match_soldout';
		$columns['M.elfmeter'] = 'match_penalty_enabled';
		$columns['M.home_offensive'] = 'match_home_offensive';
		$columns['M.gast_offensive'] = 'match_guest_offensive';
		$columns['M.home_longpasses'] = 'match_home_longpasses';
		$columns['M.gast_longpasses'] = 'match_guest_longpasses';
		$columns['M.home_counterattacks'] = 'match_home_counterattacks';
		$columns['M.gast_counterattacks'] = 'match_guest_counterattacks';
		$columns['M.home_corners'] = 'match_home_corners';
		$columns['M.gast_corners'] = 'match_guest_corners';
		$columns['M.home_freistoesse'] = 'match_home_freekicks';
		$columns['M.gast_freistoesse'] = 'match_guest_freekicks';
		if (self::spielTableHasColumn($db, 'weather_type')) {
			$columns['M.weather_type'] = 'match_weather_type';
		}
		if (self::spielTableHasColumn($db, 'weather_temp')) {
			$columns['M.weather_temp'] = 'match_weather_temp';
		}
		if (self::spielTableHasColumn($db, 'weather_wind')) {
			$columns['M.weather_wind'] = 'match_weather_wind';
		}
		if (self::spielTableHasColumn($db, 'weather_season')) {
			$columns['M.weather_season'] = 'match_weather_season';
		}
		// Für Spielbericht-Aufstellung: gespeichertes Linien-Setup (entspricht TacticalSystemService::setupForPreset)
		$columns['M.home_setup'] = 'match_home_setup';
		$columns['M.gast_setup'] = 'match_guest_setup';
		if (class_exists('MatchAwardsService')) {
			MatchAwardsService::ensureSchema($db);
			$fromTable .= ' LEFT JOIN spieler AS MOTM ON MOTM.id = M.motm_player_id';
			$columns['M.motm_player_id'] = 'match_motm_player_id';
			$columns['MOTM.vorname'] = 'match_motm_firstname';
			$columns['MOTM.nachname'] = 'match_motm_lastname';
			$columns['MOTM.kunstname'] = 'match_motm_pseudonym';
			$columns['MOTM.picture'] = 'match_motm_picture';
		}

		// data about substitutions
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$columns['M.home_w' . $subNo . '_raus'] = 'match_home_sub' . $subNo . '_out';
			$columns['M.home_w' . $subNo . '_rein'] = 'match_home_sub' . $subNo . '_in';
			$columns['M.home_w' . $subNo . '_minute'] = 'match_home_sub' . $subNo . '_minute';
			$columns['M.home_w' . $subNo . '_condition'] = 'match_home_sub' . $subNo . '_condition';

			$columns['M.gast_w' . $subNo . '_raus'] = 'match_guest_sub' . $subNo . '_out';
			$columns['M.gast_w' . $subNo . '_rein'] = 'match_guest_sub' . $subNo . '_in';
			$columns['M.gast_w' . $subNo . '_minute'] = 'match_guest_sub' . $subNo . '_minute';
			$columns['M.gast_w' . $subNo . '_condition'] = 'match_guest_sub' . $subNo . '_condition';
		}

		if (class_exists('RefereeDataService')) {
			RefereeDataService::ensureSchema($db);
			$fromTable .= ' LEFT JOIN `referee` AS REF ON REF.id = M.referee_id';
			$columns['M.referee_id'] = 'match_referee_id';
			$columns['REF.name'] = 'match_referee_name';
			$columns['REF.nation'] = 'match_referee_nation';
			$columns['REF.career_level'] = 'match_referee_level';
		}

		$matchinfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$match = (isset($matchinfos[0])) ? $matchinfos[0] : array();
		if (!empty($match)) {
			$match['match_home_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $match['match_home_user_picture'] ?? '', $match['match_home_user_email'] ?? '');
			$match['match_guest_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $match['match_guest_user_picture'] ?? '', $match['match_guest_user_email'] ?? '');
		}

		if (isset($match['match_type'])) {
			$match['match_spieltyp_raw'] = $match['match_type'];
			$match['match_type'] = self::_convertLeagueType($match['match_type']);
		}

		if (class_exists('RefereeDataService')) {
			RefereeDataService::ensureFriendlyRefereeOnLoadedMatch($websoccer, $db, $match);

			// Ensure referee is known already for upcoming scheduled matches (league/cup too),
			// and correct obvious wrong-country assignments before kickoff.
			$rid = isset($match['match_referee_id']) ? (int) $match['match_referee_id'] : 0;
			$min = isset($match['match_minutes']) ? (int) $match['match_minutes'] : 0;
			$isSimulated = isset($match['match_simulated']) && $match['match_simulated'] === '1';
			if (!$isSimulated && $min <= 0) {
				$matchinfo = array(
					'match_id' => (int) ($match['match_id'] ?? 0),
					'referee_id' => $rid,
					'minutes' => $min,
					'type' => (string) ($match['match_spieltyp_raw'] ?? ''),
					'home_id' => (int) ($match['match_home_id'] ?? 0),
					'guest_id' => (int) ($match['match_guest_id'] ?? 0),
					'home_match_country' => trim((string) ($match['match_home_league_land'] ?? '')),
					'match_league_id' => (int) ($match['match_league_id'] ?? 0),
					'cup_name' => (string) ($match['match_cup_name'] ?? ''),
					'cup_roundname' => (string) ($match['match_cup_round'] ?? ''),
					'match_kickoff_ts' => (int) ($match['date'] ?? 0),
					'match_date' => (int) ($match['date'] ?? 0),
				);
				RefereeDataService::ensureMatchHasReferee($websoccer, $db, $matchinfo);
				if (!empty($matchinfo['referee_id'])) {
					$row = RefereeDataService::getRowById($db, (int) $matchinfo['referee_id']);
					if ($row) {
						$match['match_referee_id'] = (int) $matchinfo['referee_id'];
						$match['match_referee_name'] = $row['name'];
						$match['match_referee_nation'] = isset($row['nation']) ? $row['nation'] : '';
						$match['match_referee_level'] = isset($row['career_level']) ? $row['career_level'] : '';
					}
				}
			}
		}

		if ((int)($match['match_date']??0)>time()) {
			$match['match_simulated']='0';
			$match['match_minutes']=0;
			$match['match_deprecated_report']='';
			foreach (array_keys($match) as $key) {
				if (str_starts_with($key,'match_goals_') || str_starts_with($key,'match_penalty_goals_')
					|| str_starts_with($key,'match_motm_')) $match[$key]=null;
			}
		}
		return $match;
	}

	private static function hasClubColorColumns(DbConnection $db) {
		if (self::$_clubColorColumnsAvailable !== null) {
			return (bool) self::$_clubColorColumnsAvailable;
		}
		$ok = false;
		try {
			$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'color_primary'");
			$ok = ($res && $res->num_rows > 0);
			if ($res) $res->free();
		} catch (\Throwable $e) {
			$ok = false;
		}
		self::$_clubColorColumnsAvailable = $ok;
		return $ok;
	}

	/**
	 * Nur Spalten aus $columns übernehmen, die in `spiel` existieren (verhindert WSOD bei fehlenden Migrationen).
	 *
	 * @param DbConnection $db
	 * @param array<string,string> $columns key => alias
	 * @return array<string,string>
	 */
	public static function filterSpielSelectColumns(DbConnection $db, array $columns) {
		$out = array();
		foreach ($columns as $key => $alias) {
			$dbCol = $key;
			if (strpos($dbCol, 'M.') === 0) {
				$dbCol = substr($dbCol, 2);
			}
			if (self::spielTableHasColumn($db, $dbCol)) {
				$out[$key] = $alias;
			}
		}
		// Kernspalten müssen immer dabei sein (sonst „SELECT  FROM spiel“ → WSOD).
		$essential = array('M.id' => 'match_id', 'M.home_verein' => 'match_home_id', 'M.gast_verein' => 'match_guest_id',
			'M.berechnet' => 'match_simulated', 'M.minutes' => 'match_minutes');
		foreach ($essential as $key => $alias) {
			if (!isset($out[$key]) && isset($columns[$key])) {
				$out[$key] = $alias;
			}
		}
		return $out;
	}

	/**
	 * @param DbConnection $db
	 * @param array<string,mixed> $columns Spaltenname (ohne M.) => Wert
	 * @return array<string,mixed>
	 */
	public static function filterSpielUpdateColumns(DbConnection $db, array $columns) {
		$out = array();
		foreach ($columns as $key => $val) {
			if (self::spielTableHasColumn($db, (string) $key)) {
				$out[$key] = $val;
			}
		}
		return $out;
	}

	public static function getMatchSubstitutionsById(WebSoccer $websoccer, DbConnection $db, $matchId) {
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($db);
			SimulationStateHelper::ensureLiveMatchTacticSchema($db);
		}

		$fromTable = 'spiel AS M';

		// where
		$whereCondition = 'M.id = %d';
		$parameters = $matchId;

		// select
		$columns = array();
		$columns['M.id'] = 'match_id';
		$columns['M.home_verein'] = 'match_home_id';
		$columns['M.gast_verein'] = 'match_guest_id';
		$columns['M.berechnet'] = 'match_simulated';
		$columns['M.minutes'] = 'match_minutes';

		$columns['M.home_offensive'] = 'match_home_offensive';
		$columns['M.home_offensive_changed'] = 'match_home_offensive_changed';
		$columns['M.home_longpasses'] = 'match_home_longpasses';
		$columns['M.home_counterattacks'] = 'match_home_counterattacks';
		$columns['M.home_freekickplayer'] = 'match_home_freekickplayer';
		$columns['M.home_corner_left_player'] = 'match_home_corner_left_player';
		$columns['M.home_corner_right_player'] = 'match_home_corner_right_player';
		$columns['M.home_freekick_left_player'] = 'match_home_freekick_left_player';
		$columns['M.home_freekick_right_player'] = 'match_home_freekick_right_player';
		$columns['M.home_penalty_player'] = 'match_home_penalty_player';
		$columns['M.home_formation_preset'] = 'match_home_formation_preset';
		$columns['M.home_setup'] = 'match_home_setup';

		$columns['M.gast_offensive_changed'] = 'match_guest_offensive_changed';
		$columns['M.gast_offensive'] = 'match_guest_offensive';
		$columns['M.gast_longpasses'] = 'match_guest_longpasses';
		$columns['M.gast_counterattacks'] = 'match_guest_counterattacks';
		$columns['M.gast_freekickplayer'] = 'match_guest_freekickplayer';
		$columns['M.gast_corner_left_player'] = 'match_guest_corner_left_player';
		$columns['M.gast_corner_right_player'] = 'match_guest_corner_right_player';
		$columns['M.gast_freekick_left_player'] = 'match_guest_freekick_left_player';
		$columns['M.gast_freekick_right_player'] = 'match_guest_freekick_right_player';
		$columns['M.gast_penalty_player'] = 'match_guest_penalty_player';
		$columns['M.gast_formation_preset'] = 'match_guest_formation_preset';
		$columns['M.gast_setup'] = 'match_guest_setup';

		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$columns['M.home_w'. $subNo . '_raus'] = 'home_sub'. $subNo . '_out';
			$columns['M.home_w'. $subNo . '_rein'] = 'home_sub'. $subNo . '_in';
			$columns['M.home_w'. $subNo . '_minute'] = 'home_sub'. $subNo . '_minute';
			$columns['M.home_w'. $subNo . '_condition'] = 'home_sub'. $subNo . '_condition';
			$columns['M.home_w'. $subNo . '_position'] = 'home_sub'. $subNo . '_position';

			$columns['M.gast_w'. $subNo . '_raus'] = 'guest_sub'. $subNo . '_out';
			$columns['M.gast_w'. $subNo . '_rein'] = 'guest_sub'. $subNo . '_in';
			$columns['M.gast_w'. $subNo . '_minute'] = 'guest_sub'. $subNo . '_minute';
			$columns['M.gast_w'. $subNo . '_condition'] = 'guest_sub'. $subNo . '_condition';
			$columns['M.gast_w'. $subNo . '_position'] = 'guest_sub'. $subNo . '_position';
		}

		$columns['M.home_tactic_def'] = 'match_home_tactic_def';
		$columns['M.home_tactic_mid'] = 'match_home_tactic_mid';
		$columns['M.home_tactic_att'] = 'match_home_tactic_att';
		$columns['M.home_press_def'] = 'match_home_press_def';
		$columns['M.home_press_mid'] = 'match_home_press_mid';
		$columns['M.home_press_att'] = 'match_home_press_att';
		foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			$columns['M.home_' . $behaviorKey] = 'match_home_' . $behaviorKey;
		}
		$columns['M.gast_tactic_def'] = 'match_guest_tactic_def';
		$columns['M.gast_tactic_mid'] = 'match_guest_tactic_mid';
		$columns['M.gast_tactic_att'] = 'match_guest_tactic_att';
		$columns['M.gast_press_def'] = 'match_guest_press_def';
		$columns['M.gast_press_mid'] = 'match_guest_press_mid';
		$columns['M.gast_press_att'] = 'match_guest_press_att';
		foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			$columns['M.gast_' . $behaviorKey] = 'match_guest_' . $behaviorKey;
		}

		$columns = self::filterSpielSelectColumns($db, $columns);
		if (!count($columns)) {
			self::resetSpielSchemaRuntimeCache();
			$columns = self::filterSpielSelectColumns($db, $columns);
		}

		$matchinfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$match = (isset($matchinfos[0])) ? $matchinfos[0] : array();

		return $match;
	}

	/**
	 * Display-Namen (Kunstname oder Vor-/Nachname) für Spieler-IDs.
	 *
	 * @param DbConnection $db
	 * @param array $ids
	 * @return array id => Name
	 */
	public static function getPlayerDisplayNamesByIds(DbConnection $db, array $ids) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (!count($ids)) {
			return array();
		}
		$columns['id'] = 'id';
		$columns['vorname'] = 'firstname';
		$columns['nachname'] = 'lastname';
		$columns['kunstname'] = 'pseudonym';
		$inList = implode(',', $ids);
		$result = $db->querySelect($columns, 'spieler', 'id IN (' . $inList . ')', NULL);
		$names = array();
		while ($row = $result->fetch_array()) {
			$pid = (int) $row['id'];
			if (strlen(trim((string) $row['pseudonym']))) {
				$names[$pid] = trim((string) $row['pseudonym']);
			} else {
				$names[$pid] = trim((string) $row['firstname'] . ' ' . (string) $row['lastname']);
			}
		}
		$result->free();
		return $names;
	}

	public static function getLastMatch(WebSoccer $websoccer, DbConnection $db) {
		// where
		$whereCondition = 'M.berechnet = 1 AND (HOME.user_id = %d OR GUEST.user_id = %d) AND M.datum < %d ORDER BY M.datum DESC';
		$parameters = array($websoccer->getUser()->id, $websoccer->getUser()->id,getNowAsTimestamp());

		return self::_getMatchSummaryByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	public static function getLiveMatchByTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		// where
		$whereCondition = 'M.berechnet != 1 AND (HOME.id = %d OR GUEST.id = %d) AND M.minutes > 0 ORDER BY M.datum DESC';
		$parameters = array($teamId, $teamId);

		return self::_getMatchSummaryByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	private static function _getMatchSummaryByCondition(WebSoccer $websoccer, DbConnection $db, $whereCondition, $parameters) {
		$fromTable = self::_getFromPart($websoccer);

		// select
		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'match_date';
		$columns['M.spieltyp'] = 'match_type';
		$columns['HOME.id'] = 'match_home_id';
		$columns['HOME.name'] = 'match_home_name';
		$columns['GUEST.id'] = 'match_guest_id';
		$columns['GUEST.name'] = 'match_guest_name';
		$columns['M.home_tore'] = 'match_goals_home';
		$columns['M.gast_tore'] = 'match_goals_guest';

		$matchinfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);

		if (!count($matchinfos)) {
			$matchinfo = array();
		} else {
			$matchinfo = $matchinfos[0];
			$matchinfo['match_type'] = self::_convertLeagueType($matchinfo['match_type']);
		}

		return $matchinfo;
	}

	public static function getPreviousMatches($matchinfo, WebSoccer $websoccer, DbConnection $db) {
		$fromTable = self::_getFromPart($websoccer);

		// where
		$whereCondition = 'M.berechnet = 1 AND (HOME.id = %d AND GUEST.id = %d OR HOME.id = %d AND GUEST.id = %d) ORDER BY M.datum DESC';
		$parameters = array($matchinfo['match_home_id'], $matchinfo['match_guest_id'], $matchinfo['match_guest_id'], $matchinfo['match_home_id']);

		// select
		$columns['M.id'] = 'id';
		$columns['HOME.name'] = 'home_team';
		$columns['GUEST.name'] = 'guest_team';
		$columns['M.home_tore'] = 'home_goals';
		$columns['M.gast_tore'] = 'guest_goals';

		$matches = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 4);
		while ($matchinfo = $result->fetch_array()) {
			$matches[] = $matchinfo;
		}
		$result->free();
		return $matches;
	}

	public static function getCupRoundsByCupname($websoccer, DbConnection $db) {

		$cuprounds = array();
		$matchCupNames = array();
		
		// 1. Get rounds from cup_round table (legacy structure)
		$columns['C.name'] = 'cup';
		$columns['R.name'] = 'round';
		$columns['R.firstround_date'] = 'round_date';

		// get rounds from matches
		$fromTable = 'cup_round AS R ';
		$fromTable .= ' INNER JOIN cup AS C ON C.id = R.cup_id';
		$result = $db->querySelect($columns, $fromTable, 'archived != \'1\' ORDER BY cup ASC, round_date ASC');

		while ($cup = $result->fetch_array()) {
			$cupName = trim((string) ($cup['cup'] ?? ''));
			$roundName = trim((string) ($cup['round'] ?? ''));
			if ($cupName !== '' && $roundName !== '') {
				if (!isset($cuprounds[$cupName])) {
					$cuprounds[$cupName] = array();
				}
				if (!in_array($roundName, $cuprounds[$cupName])) {
					$cuprounds[$cupName][] = $roundName;
				}
			}
		}
		$result->free();

		// 2. Get rounds from spiel table (legacy: pokalname/pokalrunde on spiel)
		// Skip when those columns are absent (cup_id / cup.name is used instead).
		if (self::spielTableHasColumn($db, 'pokalname')) {
		$spiel_result = $db->querySelect(
			'DISTINCT S.pokalname AS cup_name, S.pokalrunde AS round_name',
			'spiel AS S',
			"S.spieltyp = 'Pokalspiel' AND COALESCE(S.pokalname, '') <> '' ORDER BY S.pokalname ASC, S.pokalrunde ASC"
		);

		while ($cup = $spiel_result->fetch_array()) {
			$cupName = trim((string) ($cup['cup_name'] ?? ''));
			$roundName = trim((string) ($cup['round_name'] ?? ''));
			if ($cupName !== '') {
				$matchCupNames[$cupName] = true;
			}
			if ($roundName === '') {
				$roundName = 'Runde 1';
			}
			if ($cupName !== '' && $roundName !== '') {
				if (!isset($cuprounds[$cupName])) {
					$cuprounds[$cupName] = array();
				}
				if (!in_array($roundName, $cuprounds[$cupName])) {
					$cuprounds[$cupName][] = $roundName;
				}
			}
		}
		$spiel_result->free();
		}

		// Drop stale legacy cups from cup/cup_round that have no real matches anymore.
		if (count($matchCupNames)) {
			foreach (array_keys($cuprounds) as $cupName) {
				if (!isset($matchCupNames[$cupName])) {
					unset($cuprounds[$cupName]);
				}
			}
		}

		// Apply configured competition sizing rules and semantic round ordering.
		$configuredTeamCounts = array();
		if (class_exists('NationalCupService')) {
			try {
				$preview = NationalCupService::getCompetitionPreview($db);
				foreach ((array) $preview as $row) {
					$n = trim((string) ($row['name'] ?? ''));
					$t = (int) ($row['team_count'] ?? 0);
					if ($n !== '' && $t > 1) {
						$key = function_exists('mb_strtolower') ? mb_strtolower($n, 'UTF-8') : strtolower($n);
						$configuredTeamCounts[$key] = $t;
					}
				}
			} catch (Exception $e) {
			}
		}

		foreach ($cuprounds as $cupName => $rounds) {
			$rounds = array_values(array_unique(array_map('trim', (array) $rounds)));
			$base = self::_stripSeasonSuffixFromCupName($cupName);
			$baseKey = function_exists('mb_strtolower') ? mb_strtolower($base, 'UTF-8') : strtolower($base);
			$targetTeams = isset($configuredTeamCounts[$baseKey]) ? (int) $configuredTeamCounts[$baseKey] : 0;
			if ($targetTeams > 0 && $targetTeams < 36) {
				$hasQuali = false;
				if (class_exists('NationalCupService')) {
					$qAliases = NationalCupService::qualificationRoundNamesForMatching();
					foreach ($rounds as $rLabel) {
						foreach ($qAliases as $qa) {
							if (strcasecmp(trim((string) $rLabel), trim((string) $qa)) === 0) {
								$hasQuali = true;
								break 2;
							}
						}
					}
				} else {
				$hasQuali = in_array('Qualifikation', $rounds, true);
				}
				$hasRound1 = in_array('Runde 1', $rounds, true);
				// 24-team and smaller cups should not show extra "Runde 1" besides qualification.
				if ($hasQuali && $hasRound1) {
					$rounds = array_values(array_filter($rounds, function ($r) {
						return $r !== 'Runde 1';
					}));
				}
			}
			usort($rounds, function ($a, $b) {
				$wa = MatchesDataService::_cupRoundSortWeight($a);
				$wb = MatchesDataService::_cupRoundSortWeight($b);
				if ($wa === $wb) {
					return strcmp((string) $a, (string) $b);
				}
				return ($wa < $wb) ? -1 : 1;
			});
			$cuprounds[$cupName] = $rounds;
		}

		return $cuprounds;
	}

	private static function _pokalRoundNameCiKey($roundName) {
		$s = self::_normalizePokalLabelForQuery(trim((string) $roundName));
		return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
	}

	/**
	 * Geordnete Rundenbezeichnungen aus Admin-Struktur (cup_round), für Chronologie- und Fetch-Mapping.
	 *
	 * @return array<int,string>
	 */
	private static function _pokalCupRoundOrderFromStructure(DbConnection $db, $cupName) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$names = array();
		if ($cupName === '') {
			return $names;
		}
		foreach (array($cupName, self::_stripSeasonSuffixFromCupName($cupName)) as $tryCup) {
			$tryCup = trim((string) $tryCup);
			if ($tryCup === '') {
				continue;
			}
			$r = $db->querySelect(
				'R.name AS round',
				'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
				"C.archived != '1' AND TRIM(C.name) = '%s' ORDER BY R.firstround_date ASC, R.id ASC",
				array($tryCup),
				500
			);
			while ($row = $r->fetch_array()) {
				$rn = trim((string) ($row['round'] ?? ''));
				if ($rn !== '') {
					$names[] = $rn;
				}
			}
			$r->free();
			if (count($names)) {
				break;
			}
		}
		usort($names, function ($a, $b) {
			$wa = MatchesDataService::_cupRoundSortWeight($a);
			$wb = MatchesDataService::_cupRoundSortWeight($b);
			if ($wa === $wb) return strcmp((string) $a, (string) $b);
			return $wa <=> $wb;
		});
		return $names;
	}

	/**
	 * Distinct pokalrunde-Werte aus spiel (chronologisch nach frühestem Datum).
	 *
	 * @return array<int,string>
	 */
	private static function _pokalDistinctPokalrundenForCupSeasonUnion(DbConnection $db, $cupName, $seasonSegBareSaisonId) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$out = array();
		if ($cupName === '' || trim((string) $seasonSegBareSaisonId) === '') {
			return $out;
		}
		$pnEq = self::_sqlPokalLabelNormalizedExpr('pokalname') . " = '%s'";
		$where = "spieltyp = 'Pokalspiel' AND " . $pnEq . " AND pokalrunde IS NOT NULL AND TRIM(COALESCE(pokalrunde,'')) != ''"
			. ' AND ' . $seasonSegBareSaisonId
			. ' GROUP BY TRIM(COALESCE(pokalrunde,\'\')) ORDER BY MIN(datum) ASC';
		$res = $db->querySelect('TRIM(COALESCE(pokalrunde,\'\')) AS pr', 'spiel', $where, array($cupName), 200);
		while ($row = $res->fetch_array()) {
			$n = trim((string) ($row['pr'] ?? ''));
			if ($n !== '') {
				$out[] = $n;
			}
		}
		$res->free();
		return $out;
	}

	/**
	 * Wenn für die UI-Runde keine spiel-Zeilen existieren: nur **Namens-Mapping auf derselben
	 * Struktur-Position** (cup_round vs. pokalrunde), z. B. Konfiguration „Viertelfinale“ aber DB „Runde 1“
	 * am **gleichen** Index — **nicht** spätere UI-Runden mit früheren DB-Runden füllen (sonst dieselben
	 * Paarungen unter Achtelfinale/Viertelfinale, obwohl die noch nicht erreicht sind).
	 *
	 * @return array<string,mixed> use_round (normalized), note, …
	 */
	private static function _pokalResolveFetchRoundWhenEmpty(DbConnection $db, $cupName, $requestedRoundUi, $seasonSegBareSaisonId) {
		$cupN = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$req = self::_normalizePokalLabelForQuery(trim((string) $requestedRoundUi));
		$ret = array(
			'use_round' => '',
			'note' => '',
			'requested_round' => $req,
		);
		if ($cupN === '' || $req === '' || trim((string) $seasonSegBareSaisonId) === '') {
			return $ret;
		}
		$cupOrder = self::_pokalCupRoundOrderFromStructure($db, $cupN);
		if (!count($cupOrder)) {
			$ret['note'] = 'no_cup_structure';
			return $ret;
		}
		$reqIdx = -1;
		foreach ($cupOrder as $i => $nm) {
			if (self::_pokalRoundNameCiKey($nm) === self::_pokalRoundNameCiKey($req)) {
				$reqIdx = (int) $i;
				break;
			}
		}
		if ($reqIdx < 0) {
			$ret['note'] = 'requested_not_in_cup_structure';
			return $ret;
		}
		$dbRounds = self::_pokalDistinctPokalrundenForCupSeasonUnion($db, $cupN, $seasonSegBareSaisonId);
		if (!count($dbRounds)) {
			$ret['note'] = 'no_spiel_rounds';
			return $ret;
		}
		$idxFor = function ($roundLabel) use ($cupOrder) {
			foreach ($cupOrder as $i => $nm) {
				if (self::_pokalRoundNameCiKey($nm) === self::_pokalRoundNameCiKey($roundLabel)) {
					return (int) $i;
				}
			}
			return -1;
		};
		$maxDbIdx = -1;
		foreach ($dbRounds as $dr) {
			$ix = $idxFor($dr);
			if ($ix >= 0) {
				$maxDbIdx = max($maxDbIdx, $ix);
			}
		}
		if ($maxDbIdx < 0) {
			$ret['note'] = 'db_rounds_not_in_structure';
			return $ret;
		}
		foreach ($dbRounds as $dr) {
			if ($idxFor($dr) !== $reqIdx) {
				continue;
			}
			$use = self::_normalizePokalLabelForQuery($dr);
			if (self::_pokalRoundNameCiKey($use) !== self::_pokalRoundNameCiKey($req)) {
				$ret['note'] = 'mapped_same_structure_index_different_label';
				$ret['structure_index'] = $reqIdx;
			} else {
				$ret['note'] = 'exact_match_expected_but_empty_query_elsewhere';
			}
			$ret['use_round'] = $use;
			return $ret;
		}
		if ($reqIdx > $maxDbIdx) {
			$ret['note'] = 'future_round_no_spiel_rows_yet';
			$ret['max_structure_index_with_spiele'] = $maxDbIdx;
			return $ret;
		}
		$ret['note'] = 'no_db_round_at_same_structure_index';
		$ret['structure_index_requested'] = $reqIdx;
		$ret['max_structure_index_with_spiele'] = $maxDbIdx;
		return $ret;
	}

	/**
	 * Pokalrunden für K.-o.-Rekonstruktion (Elim/Survivor): **semantische** Turnier-Reihenfolge
	 * ({@see _cupRoundSortWeight}), nicht nur frühestes Datum — sonst können z. B. Achtelfinale-Altzeilen oder
	 * vorgezogene Ansetzungen vor der Qualifikation sortieren und fälschlich Sieger als ausgeschieden zählen.
	 * Bei gleichem Gewicht: frühestes gewertetes Datum, sonst frühestes Ansetzdatum, dann Name.
	 *
	 * @return array<int,string>
	 */
	private static function _pokalChronologicalRoundNames(DbConnection $db, $cupName, $seasonId) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$seasonId = (int) $seasonId;
		if ($cupName === '') {
			return array();
		}
		$list = self::_pokalSeasonIdsForCupUnion($db, $cupName, $seasonId, 0);
		$seasonSeg = count($list) ? self::_pokalSqlSeasonInOrLegacyClause('saison_id', $list, $seasonId < 1) : '';
		if ($seasonSeg === '') {
			return array();
		}
		$pnEq = self::_sqlPokalLabelNormalizedExpr('pokalname') . " = '%s'";
		$r = $db->querySelect(
			'TRIM(COALESCE(pokalrunde,\'\')) AS pokalrunde, COALESCE(MIN(CASE WHEN berechnet = \'1\' THEN datum END), MIN(datum)) AS sortkey',
			'spiel',
			"spieltyp = 'Pokalspiel' AND " . $pnEq . " AND pokalrunde IS NOT NULL AND TRIM(COALESCE(pokalrunde,'')) != ''"
				. ' AND ' . $seasonSeg
				. ' GROUP BY TRIM(COALESCE(pokalrunde,\'\'))',
			array($cupName)
		);
		$buf = array();
		while ($row = $r->fetch_array()) {
			$rn = trim((string) ($row['pokalrunde'] ?? ''));
			if ($rn !== '') {
				$buf[] = array(
					'name' => $rn,
					'sortkey' => (int) ($row['sortkey'] ?? 0),
				);
			}
		}
		$r->free();
		$haveKey = array();
		$maxSort = 0;
		foreach ($buf as $it) {
			$haveKey[self::_pokalRoundNameCiKey($it['name'])] = true;
			$maxSort = max($maxSort, (int) ($it['sortkey'] ?? 0));
		}
		foreach (self::_pokalCupRoundOrderFromStructure($db, $cupName) as $cfgRn) {
			$cfgRn = trim((string) $cfgRn);
			if ($cfgRn === '') {
				continue;
			}
			$key = self::_pokalRoundNameCiKey($cfgRn);
			if (isset($haveKey[$key])) {
				continue;
			}
			$haveKey[$key] = true;
			$w = (int) self::_cupRoundSortWeight($cfgRn);
			$buf[] = array(
				'name' => $cfgRn,
				'sortkey' => $maxSort + 100000 * $w,
			);
		}
		usort($buf, function ($a, $b) {
			$wa = self::_cupRoundSortWeight($a['name']);
			$wb = self::_cupRoundSortWeight($b['name']);
			if ($wa !== $wb) {
				return ($wa < $wb) ? -1 : 1;
			}
			$ka = (int) $a['sortkey'];
			$kb = (int) $b['sortkey'];
			if ($ka !== $kb) {
				return ($ka < $kb) ? -1 : 1;
			}
			return strcmp((string) $a['name'], (string) $b['name']);
		});
		$out = array();
		foreach ($buf as $item) {
			$out[] = (string) $item['name'];
		}
		return $out;
	}

	private static function _pokalFindRoundIndex(array $roundOrder, $roundName) {
		$roundName = trim((string) $roundName);
		if ($roundName === '') {
			return -1;
		}
		foreach ($roundOrder as $i => $r) {
			if (strcasecmp(trim((string) $r), $roundName) === 0) {
				return (int) $i;
			}
		}
		return -1;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function _pokalFetchRoundMatchesRaw(DbConnection $db, $cupName, $seasonId, $roundName) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$roundName = self::_normalizePokalLabelForQuery(trim((string) $roundName));
		$rsid = (int) self::resolvePokalSeasonIdForCupRound($db, $cupName, $roundName, (int) $seasonId);
		$list = self::_pokalSeasonIdsForCupUnion($db, $cupName, (int) $seasonId, $rsid);
		if (!count($list)) {
			return array();
		}
		$seasonSeg = self::_pokalSqlSeasonInOrLegacyClause('saison_id', $list, (int) $seasonId < 1);
		$pnEq = self::_sqlPokalLabelNormalizedExpr('pokalname') . " = '%s'";
		$prEq = self::_sqlPokalLabelNormalizedExpr('pokalrunde') . " = '%s'";
		$r = $db->querySelect(
			'id, home_verein, gast_verein, home_tore, gast_tore, berechnet',
			'spiel',
			"spieltyp = 'Pokalspiel' AND " . $pnEq . ' AND ' . $prEq
				. ' AND ' . $seasonSeg
				. ' ORDER BY id ASC',
			array($cupName, $roundName)
		);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	/**
	 * Mehrere berechnete K.O.-Zeilen zum **gleichen** Vereins-Paar: nur die mit der **höchsten id** zählen.
	 * Sonst können widersprüchliche Duplikate nacheinander beide Vereine als „eliminiert“ markieren — die Anzeige
	 * verliert dann echte Rundenpartien (typisch: nur noch ein Teil der Paarungen sichtbar).
	 *
	 * @param array<int,array<string,mixed>> $rows Zeilen wie von {@see _pokalFetchRoundMatchesRaw}
	 * @return array<int,array<string,mixed>>
	 */
	private static function _pokalDedupeBerechnetKoRowsByPairLatestId(array $rows) {
		$best = array();
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			if ((string) ($row['berechnet'] ?? '') !== '1') {
				continue;
			}
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			if ($h < 1 || $g < 1) {
				continue;
			}
			$hg = (int) ($row['home_tore'] ?? 0);
			$gg = (int) ($row['gast_tore'] ?? 0);
			if ($hg === $gg) {
				continue;
			}
			$a = min($h, $g);
			$b = max($h, $g);
			$key = (string) $a . '_' . (string) $b;
			$id = (int) ($row['id'] ?? 0);
			if (!isset($best[$key]) || (int) ($best[$key]['id'] ?? 0) < $id) {
				$best[$key] = $row;
			}
		}
		return array_values($best);
	}

	private static function _pokalRoundUsesNonEmptyGroups(DbConnection $db, $cupName, $seasonId, $roundName) {
		// Kein "LIMIT 1" in der WHERE-Klausel: querySelect hängt den 5. Parameter als LIMIT an — sonst „LIMIT 1 LIMIT 1“ (Syntaxfehler).
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$roundName = self::_normalizePokalLabelForQuery(trim((string) $roundName));
		$rsid = (int) self::resolvePokalSeasonIdForCupRound($db, $cupName, $roundName, (int) $seasonId);
		$list = self::_pokalSeasonIdsForCupUnion($db, $cupName, (int) $seasonId, $rsid);
		if (!count($list)) {
			return false;
		}
		$seasonSeg = self::_pokalSqlSeasonInOrLegacyClause('saison_id', $list, (int) $seasonId < 1);
		$pnEq = self::_sqlPokalLabelNormalizedExpr('pokalname') . " = '%s'";
		$prEq = self::_sqlPokalLabelNormalizedExpr('pokalrunde') . " = '%s'";
		$r = $db->querySelect(
			'id',
			'spiel',
			"spieltyp = 'Pokalspiel' AND " . $pnEq . ' AND ' . $prEq
				. ' AND pokalgruppe IS NOT NULL AND pokalgruppe != \'\''
				. ' AND ' . $seasonSeg,
			array($cupName, $roundName),
			1
		);
		$ok = (bool) $r->fetch_array();
		$r->free();
		return $ok;
	}

	/**
	 * Öffentlicher Wrapper (z. B. SimulationCupMatchHelper bei Pending-Rettung über alle Runden).
	 */
	public static function pokalRoundUsesNonEmptyGroups(DbConnection $db, $cupName, $seasonId, $roundName) {
		return self::_pokalRoundUsesNonEmptyGroups($db, trim((string) $cupName), (int) $seasonId, trim((string) $roundName));
	}

	/**
	 * Team-IDs, die die Zielrunde nach K.-o.-Logik aus früheren Runden erreichen dürfen (nur Einzel-K.O., keine Gruppenphase).
	 *
	 * @return array<int>|null null = Filter nicht anwenden
	 */
	private static function _pokalAliveTeamIdsForRound(DbConnection $db, $cupName, $seasonId, $targetRoundName) {
		$workSeasonId = (int) $seasonId;
		$chron = self::_pokalChronologicalRoundNames($db, $cupName, $workSeasonId);
		if (!count($chron) && $workSeasonId > 0) {
			$dom = self::resolveDominantPokalSeasonIdForCup($db, $cupName);
			if ($dom > 0 && $dom !== $workSeasonId) {
				$workSeasonId = $dom;
				$chron = self::_pokalChronologicalRoundNames($db, $cupName, $workSeasonId);
			}
		}
		if (!count($chron)) {
			return null;
		}
		$idx = self::_pokalFindRoundIndex($chron, $targetRoundName);
		if ($idx < 1) {
			return null;
		}
		if (self::_pokalRoundUsesNonEmptyGroups($db, $cupName, $workSeasonId, $targetRoundName)) {
			return null;
		}
		$r0 = trim((string) $chron[0]);
		$rows0 = self::_pokalFetchRoundMatchesRaw($db, $cupName, $workSeasonId, $r0);
		$alive = array();
		foreach ($rows0 as $row) {
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			if ($h > 0) {
				$alive[$h] = TRUE;
			}
			if ($g > 0) {
				$alive[$g] = TRUE;
			}
		}
		// Freilos / Direkteinsteiger: in der ersten Chronologie-Runde (z. B. Quali) nicht vorkommen,
		// stehen aber bereits in der Zielrunde → sonst bei pokal_display_filter_survivors ganze Paarungen unsichtbar.
		foreach (self::_pokalFetchRoundMatchesRaw($db, $cupName, $workSeasonId, trim((string) $targetRoundName)) as $row) {
			$h = (int) ($row['home_verein'] ?? 0);
			$g = (int) ($row['gast_verein'] ?? 0);
			if ($h > 0) {
				$alive[$h] = TRUE;
			}
			if ($g > 0) {
				$alive[$g] = TRUE;
			}
		}
		if (!count($alive)) {
			return null;
		}
		for ($i = 0; $i < $idx; $i++) {
			$rn = trim((string) $chron[$i]);
			foreach (self::_pokalDedupeBerechnetKoRowsByPairLatestId(self::_pokalFetchRoundMatchesRaw($db, $cupName, $workSeasonId, $rn)) as $row) {
				$h = (int) ($row['home_verein'] ?? 0);
				$g = (int) ($row['gast_verein'] ?? 0);
				if ($h < 1 || $g < 1) {
					continue;
				}
				$hg = (int) ($row['home_tore'] ?? 0);
				$gg = (int) ($row['gast_tore'] ?? 0);
				if ($hg > $gg) {
					unset($alive[$g]);
				} elseif ($hg < $gg) {
					unset($alive[$h]);
				}
			}
		}
		$ids = array_keys($alive);
		if (!count($ids)) {
			return null;
		}
		return $ids;
	}

	/**
	 * Berechnete K.-o.-Verlierer aus allen Runden **vor** der Zielrunde (für Diagnose: welches Spiel wen rauswirft).
	 *
	 * @return array<int,array<string,int>>
	 */
	private static function _pokalEliminationKoEventsBeforeRoundName(DbConnection $db, $cupName, $seasonId, $targetRoundName) {
		$events = array();
		$workSeasonId = (int) $seasonId;
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$targetRoundName = trim((string) $targetRoundName);
		if ($cupName === '' || $workSeasonId < 1 || $targetRoundName === '') {
			return $events;
		}
		$chron = self::_pokalChronologicalRoundNames($db, $cupName, $workSeasonId);
		if (!count($chron)) {
			$dom = self::resolveDominantPokalSeasonIdForCup($db, $cupName);
			if ($dom > 0) {
				$workSeasonId = $dom;
				$chron = self::_pokalChronologicalRoundNames($db, $cupName, $workSeasonId);
			}
		}
		if (!count($chron)) {
			return $events;
		}
		if (self::_pokalRoundUsesNonEmptyGroups($db, $cupName, $workSeasonId, $targetRoundName)) {
			return $events;
		}
		$idx = self::_pokalFindRoundIndex($chron, $targetRoundName);
		if ($idx < 1) {
			return $events;
		}
		for ($i = 0; $i < $idx; $i++) {
			$rn = trim((string) $chron[$i]);
			foreach (self::_pokalDedupeBerechnetKoRowsByPairLatestId(self::_pokalFetchRoundMatchesRaw($db, $cupName, $workSeasonId, $rn)) as $row) {
				$h = (int) ($row['home_verein'] ?? 0);
				$g = (int) ($row['gast_verein'] ?? 0);
				if ($h < 1 || $g < 1) {
					continue;
				}
				$hg = (int) ($row['home_tore'] ?? 0);
				$gg = (int) ($row['gast_tore'] ?? 0);
				$mid = (int) ($row['id'] ?? 0);
				if ($hg > $gg) {
					$events[] = array(
						'source_round' => $rn,
						'match_id' => $mid,
						'home_verein' => $h,
						'gast_verein' => $g,
						'home_tore' => $hg,
						'gast_tore' => $gg,
						'loser_team_id' => $g,
					);
				} elseif ($hg < $gg) {
					$events[] = array(
						'source_round' => $rn,
						'match_id' => $mid,
						'home_verein' => $h,
						'gast_verein' => $g,
						'home_tore' => $hg,
						'gast_tore' => $gg,
						'loser_team_id' => $h,
					);
				}
			}
		}
		return $events;
	}

	/**
	 * Verlierer aus allen **früheren** K.-o.-Runden (berechnet, eindeutiger Sieger), für Zombie-Filter in der Anzeige.
	 *
	 * @return array<int,bool>
	 */
	private static function _pokalEliminatedTeamIdsBeforeRoundName(DbConnection $db, $cupName, $seasonId, $targetRoundName) {
		$elim = array();
		foreach (self::_pokalEliminationKoEventsBeforeRoundName($db, $cupName, $seasonId, $targetRoundName) as $ev) {
			$lid = (int) ($ev['loser_team_id'] ?? 0);
			if ($lid > 0) {
				$elim[$lid] = true;
			}
		}
		return $elim;
	}

	/**
	 * Verlierer aller Pokalrunden **vor** der Zielrunde (berechnet, eindeutiger Sieger), für Pending-Bereinigung beim Routing.
	 * Enge Menge — im Gegensatz zu „alle Verlierer des Pokals in der Saison“, damit spätere/gleichzeitige Runden
	 * keine Warteschlangen der nächsten Runde leeren.
	 *
	 * @return array<int,bool> team_id => true
	 */
	public static function pokalEliminatedTeamIdsBeforeRound(DbConnection $db, $cupName, $seasonId, $targetRoundName) {
		return self::_pokalEliminatedTeamIdsBeforeRoundName($db, $cupName, (int) $seasonId, trim((string) $targetRoundName));
	}

	/**
	 * Wird nur mit <code>pokal_elim_zombie_filter_defer_until_first_result = 1</code> genutzt: mindestens eine Partie
	 * dieser Rohliste ausgewertet (<code>simulated</code>/<code>berechnet</code>) → dann Zombie-Filter anwenden.
	 */
	private static function _pokalMergedHasAnyBerechnetForZombieGuard(array $matches) {
		foreach ($matches as $m) {
			if (!is_array($m)) {
				continue;
			}
			if ((string) ($m['simulated'] ?? '') === '1' || (string) ($m['berechnet'] ?? '') === '1') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Survivor-/Elim-Vorbereitung wie in {@see sanitizePokalRoundMatchesForDisplay} (eine Quelle der Wahrheit).
	 *
	 * @param array<int,array<string,mixed>> $matches
	 * @return array<string,mixed>
	 */
	private static function _pokalSanitizeFilterState(DbConnection $db, $cupName, $seasonId, $cupRoundName, array $matches) {
		$cupName = trim((string) $cupName);
		$cupRoundName = trim((string) $cupRoundName);
		$seasonId = (int) $seasonId;
		$usesGroups = false;
		if ($cupName !== '' && $seasonId > 0 && $cupRoundName !== '') {
			$usesGroups = self::_pokalRoundUsesNonEmptyGroups($db, $cupName, $seasonId, $cupRoundName);
		}
		$elimPre = array();
		$elimZombieActive = false;
		if ($cupName !== '' && $seasonId > 0 && $cupRoundName !== '' && !$usesGroups) {
			$deferZombie = (int) getConfig('pokal_elim_zombie_filter_defer_until_first_result', 0) === 1;
			if (!$deferZombie || self::_pokalMergedHasAnyBerechnetForZombieGuard($matches)) {
				$elimPre = self::_pokalEliminatedTeamIdsBeforeRoundName($db, $cupName, $seasonId, $cupRoundName);
				$elimZombieActive = true;
			}
		}
		$aliveIds = null;
		if ((int) getConfig('pokal_display_filter_survivors', 0) === 1
			&& $cupName !== '' && $seasonId > 0 && $cupRoundName !== '') {
			$aliveList = self::_pokalAliveTeamIdsForRound($db, $cupName, $seasonId, $cupRoundName);
			if (is_array($aliveList) && count($aliveList)) {
				$aliveIds = array();
				foreach ($aliveList as $tid) {
					$tid = (int) $tid;
					if ($tid > 0) {
						$aliveIds[$tid] = TRUE;
					}
				}
			}
		}
		$nOpen = 0;
		$nBlockedAlive = 0;
		foreach ($matches as $m) {
			if (!is_array($m)) {
				continue;
			}
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			$pendingSlot = !empty($m['cup_pending_slot']) || ($h > 0 && $g < 1 && (int) ($m['id'] ?? 0) < 0);
			if ($h < 1 || $pendingSlot || $g < 1 || $h === $g) {
				continue;
			}
			$blockedByElim = count($elimPre) && (isset($elimPre[$h]) || isset($elimPre[$g]));
			if ($blockedByElim) {
				continue;
			}
			$nOpen++;
			if (is_array($aliveIds) && (!isset($aliveIds[$h]) || !isset($aliveIds[$g]))) {
				$nBlockedAlive++;
			}
		}
		$survivorPartialConflict = ($nOpen > 0 && $nBlockedAlive > 0 && $nBlockedAlive < $nOpen);
		if ($survivorPartialConflict) {
			$aliveIds = null;
		}
		return array(
			'uses_groups' => $usesGroups,
			'elim_pre' => $elimPre,
			'elim_zombie_filter_active' => $elimZombieActive,
			'alive_ids' => $aliveIds,
			'survivor_active_after_guard' => is_array($aliveIds),
			'n_open' => $nOpen,
			'n_blocked_alive' => $nBlockedAlive,
			'survivor_partial_conflict' => $survivorPartialConflict,
		);
	}

	/**
	 * Zeilenweise Entscheidungen für Admin-Diagnose (warum fliegt eine Partie raus?).
	 *
	 * @param array<int,array<string,mixed>> $merged
	 * @param array<string,mixed> $st {@see _pokalSanitizeFilterState}
	 * @param array<int,array<string,mixed>> $sanitizedOut
	 * @param array<string,int> $pairMaxIdByKey Paarschlüssel min_max => höchste Spiel-id (Dedupe)
	 * @return array<int,array<string,mixed>>
	 */
	private static function _pokalSanitizeMergedRowsAudit(array $merged, array $st, array $sanitizedOut, array $pairMaxIdByKey = array()) {
		$elimPre = isset($st['elim_pre']) && is_array($st['elim_pre']) ? $st['elim_pre'] : array();
		$aliveIds = isset($st['alive_ids']) ? $st['alive_ids'] : null;
		$outIds = array();
		foreach ($sanitizedOut as $r) {
			if (is_array($r)) {
				$outIds[(int) ($r['id'] ?? 0)] = true;
			}
		}
		$audit = array();
		foreach ($merged as $ix => $m) {
			if (!is_array($m)) {
				continue;
			}
			$id = (int) ($m['id'] ?? 0);
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			$pendingSlot = !empty($m['cup_pending_slot']) || ($h > 0 && $g < 1 && $id < 0);
			$reasons = array();
			if ($h < 1) {
				$reasons[] = 'skip_no_home';
			} elseif (!$pendingSlot && ($g < 1 || $h === $g)) {
				$reasons[] = 'skip_incomplete_or_self_non_pending';
			} elseif ($pendingSlot && $h === $g) {
				$reasons[] = 'skip_pending_self';
			} else {
				if (is_array($aliveIds)) {
					if (!isset($aliveIds[$h])) {
						$reasons[] = 'survivor_not_alive_home';
					}
					if ($g > 0 && !isset($aliveIds[$g])) {
						$reasons[] = 'survivor_not_alive_guest';
					}
				}
				if (count($elimPre)) {
					if ($h > 0 && isset($elimPre[$h])) {
						$reasons[] = 'elim_home_marked_loser_earlier';
					}
					if ($g > 0 && isset($elimPre[$g])) {
						$reasons[] = 'elim_guest_marked_loser_earlier';
					}
				}
			}
			$pass1 = (count($reasons) === 0);
			$pairKey = '';
			$dedupe = '';
			if ($pass1 && !$pendingSlot && $h > 0 && $g > 0) {
				$pairKey = (string) min($h, $g) . '_' . (string) max($h, $g);
				$maxForPair = isset($pairMaxIdByKey[$pairKey]) ? (int) $pairMaxIdByKey[$pairKey] : 0;
				if ($id > 0 && $maxForPair > 0 && $id < $maxForPair) {
					$dedupe = 'pair_dedupe_lower_id_removed_kept_match_id_' . $maxForPair;
				}
			} elseif ($pass1 && $pendingSlot) {
				$pairKey = 'pending';
			}
			$audit[] = array(
				'input_index' => (int) $ix,
				'id' => $id,
				'home_id' => $h,
				'guest_id' => $g,
				'home_team' => trim((string) ($m['home_team'] ?? '')),
				'guest_team' => trim((string) ($m['guest_team'] ?? '')),
				'pending_slot' => $pendingSlot ? 1 : 0,
				'simulated' => (string) ($m['simulated'] ?? ''),
				'home_goals' => (int) ($m['home_goals'] ?? 0),
				'guest_goals' => (int) ($m['guest_goals'] ?? 0),
				'date' => (int) ($m['date'] ?? 0),
				'pass1' => $pass1 ? 1 : 0,
				'drop_reasons' => $reasons,
				'pair_key' => $pairKey,
				'dedupe_note' => $dedupe,
				'in_final_output' => ($id !== 0 && isset($outIds[$id])) ? 1 : 0,
			);
		}
		return $audit;
	}

	/**
	 * Höchste Spiel-id pro Vereins-Paar unter pass1-Vollpartien (entspricht Dedupe in {@see sanitizePokalRoundMatchesForDisplay}).
	 *
	 * @param array<int,array<string,mixed>> $matches
	 * @param array<int,bool> $elimPre
	 * @param array<int,true>|null $aliveIds
	 * @return array<string,int> pairKey => max id
	 */
	private static function _pokalPairMaxIdByKeyFromPass1(array $matches, array $elimPre, $aliveIds) {
		$pass1 = array();
		foreach ($matches as $m) {
			if (!is_array($m)) {
				continue;
			}
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			$pendingSlot = !empty($m['cup_pending_slot']) || ($h > 0 && $g < 1 && (int) ($m['id'] ?? 0) < 0);
			if ($h < 1) {
				continue;
			}
			if (!$pendingSlot && ($g < 1 || $h === $g)) {
				continue;
			}
			if ($pendingSlot && $h === $g) {
				continue;
			}
			if (is_array($aliveIds)) {
				if (!isset($aliveIds[$h])) {
					continue;
				}
				if ($g > 0 && !isset($aliveIds[$g])) {
					continue;
				}
			}
			if (count($elimPre) && (($h > 0 && isset($elimPre[$h])) || ($g > 0 && isset($elimPre[$g])))) {
				continue;
			}
			$pass1[] = $m;
		}
		$pairMax = array();
		foreach ($pass1 as $m) {
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			$pendingSlot = !empty($m['cup_pending_slot']) || ($h > 0 && $g < 1 && (int) ($m['id'] ?? 0) < 0);
			if ($pendingSlot) {
				continue;
			}
			if ($h < 1 || $g < 1) {
				continue;
			}
			$nk = (string) min($h, $g) . '_' . (string) max($h, $g);
			$ida = (int) ($m['id'] ?? 0);
			if (!isset($pairMax[$nk]) || $pairMax[$nk] < $ida) {
				$pairMax[$nk] = $ida;
			}
		}
		return $pairMax;
	}

	/**
	 * @param array<int,int> $ids
	 * @return array<int,string>
	 */
	private static function _pokalVereinNamesByIds(DbConnection $db, array $ids) {
		$out = array();
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($x) {
			return (int) $x > 0;
		})));
		if (!count($ids) || !$db->connection) {
			return $out;
		}
		$ids = array_slice($ids, 0, 150);
		$in = implode(',', $ids);
		if ($in === '') {
			return $out;
		}
		$q = @$db->connection->query('SELECT id, name FROM verein WHERE id IN (' . $in . ')');
		if ($q) {
			while ($row = $q->fetch_array()) {
				$vid = (int) ($row['id'] ?? 0);
				if ($vid > 0) {
					$out[$vid] = trim((string) ($row['name'] ?? ''));
				}
			}
			$q->free();
		}
		return $out;
	}

	/**
	 * Pokal-Rundenliste für die Anzeige bereinigen: keine Selbstgegner, keine Zombie-Zeilen (bereits ausgeschieden).
	 * Optional: <code>pokal_display_filter_survivors = 1</code>.
	 * Vollständige Zweier-Paarungen: identisches Paar (Heim/Gast) nur einmal (höchste <code>id</code>).
	 * Alle verbleibenden Vollpartien werden angezeigt (kein „Greedy pro Verein“): sonst verschwinden bei DB-Duplikaten
	 * ganze Paare aus der Liste, obwohl die Vereine noch in der Runde sind. Pending-Slots (Gast offen) danach, wenn der
	 * Heimverein in keiner Vollpartie vorkommt.
	 * Wenn der Survivor-Filter nur einen Teil der Roh-Vollpartien verwerfen würde, die der Elim-Filter (Verlierer
	 * früherer Runden) noch nicht verwirft, wird nur er deaktiviert — Verlierer-Zeilen bleiben ausgeblendet.
	 * Qualifikation oft idx<1 ohne Survivor-Filter.
	 * Verlierer-„Zombie“-Filter: **standardmäßig immer** (ausgeschiedene Vereine aus früheren Runden nicht in dieser Runde).
	 * Optional <code>pokal_elim_zombie_filter_defer_until_first_result = 1</code>: Filter erst, sobald in dieser Runde ein Spiel
	 * ausgewertet ist — dann sind vor Anpfiff alle DB-Zeilen sichtbar (u. U. inkl. Datenmüll).
	 *
	 * @param array<int,array<string,mixed>> $matches Zeilen wie von getMatchesByCondition (home_id, guest_id, id, …)
	 * @param array<string,mixed>|null $sanitizeDiag optional: bei Array-Referenz werden Pipeline-Kennzahlen gesetzt (Admin-Debug).
	 * @return array<int,array<string,mixed>>
	 */
	public static function sanitizePokalRoundMatchesForDisplay(DbConnection $db, $cupName, $seasonId, $cupRoundName, array $matches, &$sanitizeDiag = null) {
		$cupName = trim((string) $cupName);
		$cupRoundName = trim((string) $cupRoundName);
		$seasonId = (int) $seasonId;
		$nInput = count($matches);
		$st = self::_pokalSanitizeFilterState($db, $cupName, $seasonId, $cupRoundName, $matches);
		$usesGroups = (bool) ($st['uses_groups'] ?? false);
		$elimPre = isset($st['elim_pre']) && is_array($st['elim_pre']) ? $st['elim_pre'] : array();
		$aliveIds = array_key_exists('alive_ids', $st) ? $st['alive_ids'] : null;
		$survivorActiveAfterGuard = (bool) ($st['survivor_active_after_guard'] ?? false);
		$nOpen = (int) ($st['n_open'] ?? 0);
		$nBlockedAlive = (int) ($st['n_blocked_alive'] ?? 0);
		$survivorPartialConflict = (bool) ($st['survivor_partial_conflict'] ?? false);
		$pass1 = array();
		foreach ($matches as $m) {
					if (!is_array($m)) {
						continue;
					}
					$h = (int) ($m['home_id'] ?? 0);
					$g = (int) ($m['guest_id'] ?? 0);
			$pendingSlot = !empty($m['cup_pending_slot']) || ($h > 0 && $g < 1 && (int) ($m['id'] ?? 0) < 0);
			if ($h < 1) {
						continue;
					}
			if (!$pendingSlot && ($g < 1 || $h === $g)) {
				continue;
			}
			if ($pendingSlot && $h === $g) {
				continue;
			}
			if (is_array($aliveIds)) {
				if (!isset($aliveIds[$h])) {
					continue;
				}
				if ($g > 0 && !isset($aliveIds[$g])) {
					continue;
				}
			}
			if (count($elimPre) && (($h > 0 && isset($elimPre[$h])) || ($g > 0 && isset($elimPre[$g])))) {
				continue;
			}
			$pass1[] = $m;
		}
		$fullRows = array();
		$pendRows = array();
		foreach ($pass1 as $m) {
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			$pendingSlot = !empty($m['cup_pending_slot']) || ($h > 0 && $g < 1 && (int) ($m['id'] ?? 0) < 0);
			if ($pendingSlot) {
				$pendRows[] = $m;
			} else {
				$fullRows[] = $m;
			}
		}
		$pairBest = array();
		foreach ($fullRows as $m) {
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			if ($h < 1 || $g < 1) {
				continue;
			}
			$nk = (string) min($h, $g) . '_' . (string) max($h, $g);
			$ida = (int) ($m['id'] ?? 0);
			if (!isset($pairBest[$nk]) || (int) ($pairBest[$nk]['id'] ?? 0) < $ida) {
				$pairBest[$nk] = $m;
			}
		}
		$out = array_values($pairBest);
		usort($out, function ($a, $b) {
			$da = (int) ($a['date'] ?? 0);
			$dbt = (int) ($b['date'] ?? 0);
			if ($da !== $dbt) {
				return $da <=> $dbt;
			}
			return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
		});
		$used = array();
		foreach ($out as $m) {
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			if ($h > 0) {
				$used[$h] = TRUE;
			}
			if ($g > 0) {
				$used[$g] = TRUE;
			}
		}
		usort($pendRows, function ($a, $b) {
			return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
		});
		foreach ($pendRows as $m) {
			$h = (int) ($m['home_id'] ?? 0);
			if ($h < 1 || isset($used[$h])) {
				continue;
			}
			$used[$h] = TRUE;
			$out[] = $m;
		}
		usort($out, function ($a, $b) {
			$da = (int) ($a['date'] ?? 0);
			$dbt = (int) ($b['date'] ?? 0);
			if ($da !== $dbt) {
				return $da <=> $dbt;
			}
			$ida = (int) ($a['id'] ?? 0);
			$idb = (int) ($b['id'] ?? 0);
			$pa = ($ida < 0) ? 1 : 0;
			$pb = ($idb < 0) ? 1 : 0;
			if ($pa !== $pb) {
				return $pa <=> $pb;
			}
			return $ida <=> $idb;
		});
		if (is_array($sanitizeDiag)) {
			$sanitizeDiag = array(
				'input_rows' => $nInput,
				'elim_pre_count' => count($elimPre),
				'elim_zombie_filter_active' => (bool) ($st['elim_zombie_filter_active'] ?? false),
				'group_phase_skipped_filters' => $usesGroups,
				'survivor_config_on' => ((int) getConfig('pokal_display_filter_survivors', 0) === 1),
				'survivor_filter_active' => $survivorActiveAfterGuard,
				'survivor_partial_conflict' => $survivorPartialConflict,
				'n_open_matches_for_survivor_guard' => $nOpen,
				'n_blocked_by_survivor' => $nBlockedAlive,
				'pass1_rows' => count($pass1),
				'full_pair_rows_before_pair_dedupe' => count($fullRows),
				'unique_pairs_after_dedupe' => count($pairBest),
				'pending_provisional_rows' => count($pendRows),
				'output_rows' => count($out),
			);
		}
		return $out;
	}

	/**
	 * Liefert die in `spiel` tatsächlich verwendete saison_id für Pokalname+Runde.
	 * Wichtig: Auslands-/Landespokale hängen an der Saison-Zeile der betreffenden Liga, nicht an der User-Bundesliga-Saison.
	 * Es wird die **häufigste** saison_id genutzt (nicht nur MIN(id)), damit einzelne Alt-/Fehlzeilen mit falscher Saison
	 * nicht die Paarungsliste leeren, während der Spotlight-Fallback noch ein Spiel findet.
	 */
	public static function resolvePokalSeasonIdForCupRound(DbConnection $db, $cupName, $cupRound, $pageSeasonId = 0) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$cupRound = self::_normalizePokalLabelForQuery(trim((string) $cupRound));
		if ($cupName === '' || $cupRound === '') {
			return 0;
		}
		$cn = $db->connection->real_escape_string($cupName);
		$cr = $db->connection->real_escape_string($cupRound);
		$pn = self::_sqlPokalLabelNormalizedExpr('pokalname');
		$pr = self::_sqlPokalLabelNormalizedExpr('pokalrunde');
		$pageSeasonId = (int) $pageSeasonId;
		$scopeIds = self::_pokalSeasonCycleIds($db, $pageSeasonId);
		$scopeSql = count($scopeIds) ? ' AND saison_id IN (' . implode(',', $scopeIds) . ')' : '';
		$sql = "SELECT saison_id FROM spiel WHERE spieltyp = 'Pokalspiel' AND {$pn} = '{$cn}' AND {$pr} = '{$cr}'" . $scopeSql
			. " GROUP BY saison_id ORDER BY COUNT(*) DESC, MIN(id) ASC LIMIT 1";
		$q = @$db->connection->query($sql);
		$row = null;
		if ($q) {
			$row = $q->fetch_array();
			$q->free();
		}
		$sid = $row ? (int) ($row['saison_id'] ?? 0) : 0;
		if ($sid > 0) {
			return $sid;
		}
		if ($pageSeasonId > 0) {
			return $pageSeasonId;
		}
		return self::resolveDominantPokalSeasonIdForCup($db, $cupName);
	}

	/**
	 * Alle technischen Liga-Saisonzeilen eines gemeinsamen, gleich benannten Saisonzyklus.
	 * Bis season_cycle_id auf jeder Installation vorhanden ist, ist der Saisonname die stabile
	 * Bruecke zwischen den vom Scheduler je Liga erzeugten Saisonzeilen.
	 *
	 * @return array<int,int>
	 */
	private static function _pokalSeasonCycleIds(DbConnection $db, $pageSeasonId) {
		$pageSeasonId = (int) $pageSeasonId;
		if ($pageSeasonId < 1 || !$db->connection) {
			return array();
		}
		$ids = array($pageSeasonId => true);
		$q = @$db->connection->query('SELECT name FROM saison WHERE id = ' . $pageSeasonId . ' LIMIT 1');
		$name = '';
		if ($q) {
			$row = $q->fetch_array();
			$name = trim((string) ($row['name'] ?? ''));
			$q->free();
		}
		if ($name !== '') {
			$escaped = mysqli_real_escape_string($db->connection, $name);
			$q = @$db->connection->query("SELECT id FROM saison WHERE TRIM(COALESCE(name,'')) = '" . $escaped . "'");
			if ($q) {
				while ($row = $q->fetch_array()) {
					$id = (int) ($row['id'] ?? 0);
					if ($id > 0) {
						$ids[$id] = true;
					}
				}
				$q->free();
			}
		}
		$list = array_keys($ids);
		sort($list, SORT_NUMERIC);
		return $list;
	}

	/**
	 * Dominante saison_id aller Pokalspiele dieses Pokalnamens (für Aggregationen / Übersichten).
	 */
	public static function resolveDominantPokalSeasonIdForCup(DbConnection $db, $cupName) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		if ($cupName === '') {
			return 0;
		}
		$cn = $db->connection->real_escape_string($cupName);
		$pn = self::_sqlPokalLabelNormalizedExpr('pokalname');
		$sql = "SELECT saison_id FROM spiel WHERE spieltyp = 'Pokalspiel' AND {$pn} = '{$cn}'"
			. " GROUP BY saison_id ORDER BY COUNT(*) DESC, MIN(id) ASC LIMIT 1";
		$q = @$db->connection->query($sql);
		if ($q && ($row = $q->fetch_array())) {
			$q->free();
			return (int) ($row['saison_id'] ?? 0);
		}
		if ($q) {
			$q->free();
		}
		return 0;
	}

	/**
	 * Alle in `spiel` für diesen Pokalnamen vorkommenden positiven saison_id (plus Seiten-/Runden-Hinweis),
	 * damit Anzeige/Sanitizing für **jeden** Pokalwettbewerb alle Zeilen trifft — auch gemischte IDs je Liga/Pokal-Saison.
	 *
	 * @return array<int,int>
	 */
	private static function _pokalSeasonIdsForCupUnion(DbConnection $db, $cupName, $pageSeasonId, $roundStatsSeasonId = 0) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$pageSeasonId = (int) $pageSeasonId;
		$scopeIds = self::_pokalSeasonCycleIds($db, $pageSeasonId);
		$scopeLookup = array_fill_keys($scopeIds, true);
		$ids = array();
		foreach (array($pageSeasonId, (int) $roundStatsSeasonId) as $s) {
			if ($s > 0 && (!$pageSeasonId || isset($scopeLookup[$s]))) {
				$ids[$s] = true;
			}
		}
		if ($cupName !== '' && $db->connection) {
			$cn = mysqli_real_escape_string($db->connection, $cupName);
			$pn = self::_sqlPokalLabelNormalizedExpr('pokalname');
			$sql = "SELECT DISTINCT CAST(saison_id AS UNSIGNED) AS sid FROM spiel WHERE spieltyp = 'Pokalspiel'"
				. " AND {$pn} = '" . $cn . "'"
				. " AND saison_id IS NOT NULL AND CAST(saison_id AS UNSIGNED) > 0"
				. (count($scopeIds) ? ' AND CAST(saison_id AS UNSIGNED) IN (' . implode(',', $scopeIds) . ')' : '');
			$q = @$db->connection->query($sql);
			if ($q) {
				while ($row = $q->fetch_array()) {
					$sx = (int) ($row['sid'] ?? 0);
					if ($sx > 0) {
						$ids[$sx] = true;
					}
				}
				$q->free();
			}
		}
		$list = array_keys($ids);
		sort($list, SORT_NUMERIC);
		return $list;
	}

	/**
	 * @param string $columnExpr z. B. <code>M.saison_id</code> oder <code>S.saison_id</code>
	 * @param array<int,int> $seasonIdList
	 */
	private static function _pokalSqlSeasonInOrLegacyClause($columnExpr, array $seasonIdList, $includeLegacy = true) {
		$columnExpr = trim((string) $columnExpr);
		if ($columnExpr === '') {
			return '';
		}
		$seasonIdList = array_values(array_unique(array_map('intval', $seasonIdList)));
		$seasonIdList = array_values(array_filter($seasonIdList, function ($v) {
			return (int) $v > 0;
		}));
		sort($seasonIdList, SORT_NUMERIC);
		if (!count($seasonIdList)) {
			return '';
		}
		$in = implode(',', $seasonIdList);
		if (!$includeLegacy) {
			return $columnExpr . ' IN (' . $in . ')';
		}
		return '(' . $columnExpr . ' IN (' . $in . ') OR ' . $columnExpr . ' IS NULL OR ' . $columnExpr . ' = \'\' OR ' . $columnExpr . ' = \'0\' OR ' . $columnExpr . ' = 0)';
	}

	/**
	 * Öffentliches WHERE-Segment für `spiel`-Abfragen (alle Saison-IDs dieses Pokalnamens + Legacy-NULL/0).
	 * NationalCupModel, Statistiken, Admin-Hilfen: dieselbe Logik wie bei der Pokal-Spielliste.
	 */
	public static function pokalSeasonUnionWhereSql(DbConnection $db, $cupName, $pageSeasonId, $roundStatsSeasonId, $columnExpr) {
		$list = self::_pokalSeasonIdsForCupUnion($db, trim((string) $cupName), (int) $pageSeasonId, (int) $roundStatsSeasonId);
		if (!count($list)) {
			if ((int) $pageSeasonId > 0) {
				return self::_pokalSqlSeasonInOrLegacyClause(trim((string) $columnExpr), array((int) $pageSeasonId), false);
			}
			return '';
		}
		return self::_pokalSqlSeasonInOrLegacyClause(trim((string) $columnExpr), $list, (int) $pageSeasonId < 1);
	}

	/**
	 * WHERE-Segment für Pokal-Listen (Alias <code>M</code>): alle relevanten saison_id + Legacy.
	 */
	private static function _pokalSqlSeasonUnionForCupDisplay(DbConnection $db, $cupName, $pageSeasonId, $roundStatsSeasonId) {
		$list = self::_pokalSeasonIdsForCupUnion($db, trim((string) $cupName), (int) $pageSeasonId, (int) $roundStatsSeasonId);
		if (!count($list)) {
			return '';
		}
		return self::_pokalSqlSeasonInOrLegacyClause('M.saison_id', $list, (int) $pageSeasonId < 1);
	}

	/**
	 * @return int cup_round.id oder 0
	 */
	private static function _resolveCupRoundIdByCupAndRoundName(DbConnection $db, $cupName, $cupRoundName) {
		$cupName = trim((string) $cupName);
		$cupRoundName = trim((string) $cupRoundName);
		if ($cupName === '' || $cupRoundName === '') {
			return 0;
		}
		$r = $db->querySelect(
			'R.id',
			'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
			"TRIM(C.name) = '%s' AND TRIM(R.name) = '%s'",
			array($cupName, $cupRoundName),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (int) ($row['id'] ?? 0) : 0;
	}

	/**
	 * Ergänzt die Rundenliste um Teams, die in cup_round_pending warten (noch kein Eintrag in spiel).
	 *
	 * @param array<int,array<string,mixed>> $matches
	 * @return array<int,array<string,mixed>>
	 */
	private static function _appendCupRoundPendingProvisionalMatches(WebSoccer $websoccer, DbConnection $db, $cupName, $cupRoundName, array $matches) {
		$cupName = trim((string) $cupName);
		$cupRoundName = trim((string) $cupRoundName);
		$roundId = self::_resolveCupRoundIdByCupAndRoundName($db, $cupName, $cupRoundName);
		if ($roundId < 1) {
			return $matches;
		}
		$assigned = array();
		foreach ($matches as $m) {
			if (!is_array($m)) {
				continue;
			}
			$h = (int) ($m['home_id'] ?? 0);
			$g = (int) ($m['guest_id'] ?? 0);
			if ($h > 0) {
				$assigned[$h] = true;
			}
			if ($g > 0) {
				$assigned[$g] = true;
			}
		}
		$rf = $db->querySelect('firstround_date', 'cup_round', 'id = %d', $roundId, 1);
		$rd = $rf->fetch_array();
		$rf->free();
		$ts = (int) ($rd['firstround_date'] ?? 0);
		if ($ts < 1) {
			$ts = getNowAsTimestamp();
		}
		$placeGuest = '';
		try {
			$placeGuest = $websoccer->getMessage('nationalcup_pending_opponent');
		} catch (\Throwable $e) {
			$placeGuest = '';
		}
		$r = $db->querySelect(
			'P.team_id, V.name, V.bild',
			'cup_round_pending AS P INNER JOIN verein AS V ON V.id = P.team_id',
			'P.cup_round_id = %d ORDER BY V.name ASC',
			$roundId,
			500
		);
		while ($row = $r->fetch_array()) {
			$tid = (int) ($row['team_id'] ?? 0);
			if ($tid < 1 || isset($assigned[$tid])) {
				continue;
			}
			$matches[] = array(
				'id' => -$tid,
				'type' => 'Pokalspiel',
				'cup_name' => $cupName,
				'cup_round' => $cupRoundName,
				'home_noformation' => '',
				'guest_noformation' => '',
				'home_team' => (string) ($row['name'] ?? ''),
				'home_team_picture' => (string) ($row['bild'] ?? ''),
				'home_id' => $tid,
				'home_user_id' => '',
				'home_user_nick' => '',
				'home_user_email' => '',
				'home_user_picture' => '',
				'guest_team' => $placeGuest,
				'guest_team_picture' => '',
				'guest_id' => 0,
				'guest_user_id' => '',
				'guest_user_nick' => '',
				'guest_user_email' => '',
				'guest_user_picture' => '',
				'home_goals' => 0,
				'guest_goals' => 0,
				'simulated' => '0',
				'minutes' => '',
				'date' => $ts,
				'cup_pending_slot' => '1',
			);
			$assigned[$tid] = true;
		}
		$r->free();
		return $matches;
	}

	/**
	 * Nächstes „Spiel“ aus Pokal-Warteschlange (noch kein spiel-Datensatz).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function _tryBuildCupPendingQueueNextMatch(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return null;
		}
		$activeCupCondition = self::spielTableHasColumn($db, 'cup_id')
			? "EXISTS (SELECT 1 FROM spiel CM INNER JOIN saison CS ON CS.id = CM.saison_id WHERE CS.beendet <> '1' AND CM.spieltyp = 'Pokalspiel' AND (CM.cup_id = C.id OR TRIM(CM.pokalname) = TRIM(C.name)))"
			: "EXISTS (SELECT 1 FROM spiel CM INNER JOIN saison CS ON CS.id = CM.saison_id WHERE CS.beendet <> '1' AND CM.spieltyp = 'Pokalspiel' AND TRIM(CM.pokalname) = TRIM(C.name))";
		$r = $db->querySelect(
			'P.team_id, R.firstround_date, R.name AS round_name, C.name AS cup_name',
			'cup_round_pending AS P INNER JOIN cup_round AS R ON R.id = P.cup_round_id INNER JOIN cup AS C ON C.id = R.cup_id',
			'P.team_id = %d AND ' . $activeCupCondition . ' ORDER BY R.firstround_date ASC, R.id ASC',
			$clubId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || (int) ($row['team_id'] ?? 0) !== $clubId) {
			return null;
		}
		$vr = $db->querySelect('name', 'verein', 'id = %d', $clubId, 1);
		$vrow = $vr->fetch_array();
		$vr->free();
		$clubName = (string) ($vrow['name'] ?? '');
		$ts = (int) ($row['firstround_date'] ?? 0);
		if ($ts < 1) {
			$ts = getNowAsTimestamp();
		}
		$ph = '';
		try {
			$ph = $websoccer->getMessage('next_match_cup_pending_opponent');
		} catch (\Throwable $e) {
			$ph = '';
		}
		return array(
			'match_id' => 0,
			'match_date' => $ts,
			'match_type' => 'cup',
			'match_home_id' => $clubId,
			'match_home_name' => $clubName,
			'match_home_formation_id' => '',
			'match_guest_id' => 0,
			'match_guest_name' => $ph,
			'match_guest_formation_id' => '',
			'match_cup_pending_queue' => '1',
			'match_cup_name' => trim((string) ($row['cup_name'] ?? '')),
			'match_cup_round' => trim((string) ($row['round_name'] ?? '')),
		);
	}

	private static function _sqlExprNormalizedCupNameForWhere(DbConnection $db) {
		if (self::spielTableHasColumn($db, 'cup_id')) {
			return self::_sqlPokalLabelNormalizedExpr('WSDCUP.name');
		}
		if (self::spielTableHasColumn($db, 'pokalname')) {
			return self::_sqlPokalLabelNormalizedExpr('M.pokalname');
		}
		return 'TRIM(COALESCE(\'\',\'\'))';
	}

	private static function _sqlExprNormalizedCupRoundForWhere(DbConnection $db) {
		if (self::spielTableHasColumn($db, 'cup_round_id')) {
			return self::_sqlPokalLabelNormalizedExpr('WSDCROUND.name');
		}
		if (self::spielTableHasColumn($db, 'pokalrunde')) {
			return self::_sqlPokalLabelNormalizedExpr('M.pokalrunde');
		}
		return 'TRIM(COALESCE(\'\',\'\'))';
	}

	public static function getMatchesByMatchday(WebSoccer $websoccer, DbConnection $db, $seasonId, $matchDay) {
		// where
		$whereCondition = 'M.saison_id = %d AND M.spieltag = %d  ORDER BY M.datum ASC';
		$parameters = array($seasonId, $matchDay);

		return self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, 500);
	}

	/**
	 * Roh-Pokalzeilen + Pending-Merge, identisch zu {@see getMatchesByCupRound} vor Sanitize.
	 *
	 * @return array<string,mixed>
	 */
	private static function _getCupRoundMergedPipelineStage(WebSoccer $websoccer, DbConnection $db, $cupName, $cupRound, $seasonId) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$cupRound = self::_normalizePokalLabelForQuery(trim((string) $cupRound));
		$seasonId = (int) $seasonId;
		$resolvedSid = self::resolvePokalSeasonIdForCupRound($db, $cupName, $cupRound, $seasonId);
		$filterSeason = $resolvedSid > 0 ? $resolvedSid : $seasonId;
		$seasonSeg = self::_pokalSqlSeasonUnionForCupDisplay($db, $cupName, $seasonId, $resolvedSid);

		$pnEq = self::_sqlExprNormalizedCupNameForWhere($db) . " = '%s'";
		$prEq = self::_sqlExprNormalizedCupRoundForWhere($db) . " = '%s'";
		$whereCondition = $pnEq . ' AND ' . $prEq . '  ORDER BY M.datum ASC';
		$parameters = array($cupName, $cupRound);
		if ($seasonSeg !== '') {
			$whereCondition = $seasonSeg . ' AND ' . $whereCondition;
		}
		$cupRoundFetchLimit = 400;
		$cupRoundFetch = $cupRound;
		$roundFetchResolution = array();
		$matches = self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, $cupRoundFetchLimit);
		$unboundFallback = false;
		$runde1EmptyRoundFallback = false;

		if (!count($matches) && $seasonId < 1 && ($seasonSeg !== '' || $filterSeason > 0)) {
			$whereUnbound = $pnEq . ' AND ' . $prEq . ' ORDER BY M.datum ASC';
			$matches = self::getMatchesByCondition($websoccer, $db, $whereUnbound, array($cupName, $cupRound), $cupRoundFetchLimit);
			if (count($matches)) {
				$unboundFallback = true;
				$domSid = self::resolveDominantPokalSeasonIdForCup($db, $cupName);
				if ($domSid > 0) {
					$filterSeason = $domSid;
				}
			}
		}

		// Fallback for legacy/generated cup matches without explicit round name.
		if (!count($matches) && $cupRound === 'Runde 1') {
			$rnExpr = self::_sqlExprNormalizedCupRoundForWhere($db);
			$fallbackWhere = self::_sqlExprNormalizedCupNameForWhere($db) . " = '%s' AND (" . $rnExpr . " = '' OR " . $rnExpr . " IS NULL) ORDER BY M.datum ASC";
			$fp = array($cupName);
			if ($seasonSeg !== '') {
				$fallbackWhere = $seasonSeg . ' AND ' . $fallbackWhere;
			}
			$matches = self::getMatchesByCondition($websoccer, $db, $fallbackWhere, $fp, $cupRoundFetchLimit);
			if (count($matches)) {
				$runde1EmptyRoundFallback = true;
			}
		}

		if (!count($matches)) {
			$unionIds = self::_pokalSeasonIdsForCupUnion($db, $cupName, $seasonId, (int) $resolvedSid);
			$bareSeg = self::_pokalSqlSeasonInOrLegacyClause('saison_id', $unionIds, $seasonId < 1);
			if ($bareSeg !== '') {
				$roundFetchResolution = self::_pokalResolveFetchRoundWhenEmpty($db, $cupName, $cupRound, $bareSeg);
				$fetchRound = trim((string) ($roundFetchResolution['use_round'] ?? ''));
				if ($fetchRound !== '' && self::_pokalRoundNameCiKey($fetchRound) !== self::_pokalRoundNameCiKey($cupRound)) {
					$cupRoundFetch = $fetchRound;
					$whereMapped = $pnEq . ' AND ' . $prEq . '  ORDER BY M.datum ASC';
					$paramsMapped = array($cupName, $fetchRound);
					if ($seasonSeg !== '') {
						$matches = self::getMatchesByCondition($websoccer, $db, $seasonSeg . ' AND ' . $whereMapped, $paramsMapped, $cupRoundFetchLimit);
					} else {
						$matches = self::getMatchesByCondition($websoccer, $db, $whereMapped, $paramsMapped, $cupRoundFetchLimit);
					}
					if (!count($matches) && $seasonId < 1 && ($seasonSeg !== '' || $filterSeason > 0)) {
						$whereUnboundMapped = $pnEq . ' AND ' . $prEq . ' ORDER BY M.datum ASC';
						$matches = self::getMatchesByCondition($websoccer, $db, $whereUnboundMapped, $paramsMapped, $cupRoundFetchLimit);
						if (count($matches)) {
							$unboundFallback = true;
							$domSid = self::resolveDominantPokalSeasonIdForCup($db, $cupName);
							if ($domSid > 0) {
								$filterSeason = $domSid;
							}
						}
					}
				}
			}
		}

		$merged = self::_appendCupRoundPendingProvisionalMatches($websoccer, $db, $cupName, $cupRound, $matches);
		if (!count($roundFetchResolution)) {
			$roundFetchResolution = array(
				'note' => count($matches) > 0 ? 'direct_fetch_hits_no_remap' : 'no_resolver_call_empty_result',
				'requested_round' => $cupRound,
				'use_round' => $cupRoundFetch,
			);
		}
		return array(
			'cup_name' => $cupName,
			'cup_round' => $cupRound,
			'cup_round_fetch' => $cupRoundFetch,
			'round_fetch_resolution' => $roundFetchResolution,
			'page_season_id' => $seasonId,
			'resolved_round_season_id' => (int) $resolvedSid,
			'filter_season_for_sanitize' => (int) $filterSeason,
			'season_union_sql' => (string) $seasonSeg,
			'season_union_ids' => self::_pokalSeasonIdsForCupUnion($db, $cupName, $seasonId, (int) $resolvedSid),
			'dominant_cup_season_id' => (int) self::resolveDominantPokalSeasonIdForCup($db, $cupName),
			'raw_db_rows' => count($matches),
			'after_pending_merge_rows' => count($merged),
			'unbound_season_fallback_used' => $unboundFallback,
			'runde1_empty_round_fallback_used' => $runde1EmptyRoundFallback,
			'merged' => $merged,
		);
	}

	public static function getMatchesByCupRound(WebSoccer $websoccer, DbConnection $db, $cupName, $cupRound, $seasonId = 0) {
		$stage = self::_getCupRoundMergedPipelineStage($websoccer, $db, $cupName, $cupRound, (int) $seasonId);
		return self::sanitizePokalRoundMatchesForDisplay(
			$db,
			(string) $stage['cup_name'],
			(int) $stage['filter_season_for_sanitize'],
			(string) $stage['cup_round'],
			(array) $stage['merged']
		);
	}

	/**
	 * Admin/Diagnose: erklärt falsche Teamlisten und Zähler (Saison-Union, Elim/Survivor, Dedupe).
	 *
	 * @return array<string,mixed>
	 */
	public static function nationalCupRoundPipelineDiagnostics(WebSoccer $websoccer, DbConnection $db, $cupName, $cupRound, $pageSeasonId) {
		$stage = self::_getCupRoundMergedPipelineStage($websoccer, $db, $cupName, $cupRound, (int) $pageSeasonId);
		$cupN = (string) $stage['cup_name'];
		$roundN = (string) $stage['cup_round'];
		$fSeason = (int) $stage['filter_season_for_sanitize'];

		$sanitizeDiag = array();
		$sanitized = self::sanitizePokalRoundMatchesForDisplay($db, $cupN, $fSeason, $roundN, (array) $stage['merged'], $sanitizeDiag);

		$st = self::_pokalSanitizeFilterState($db, $cupN, $fSeason, $roundN, (array) $stage['merged']);
		$elimPre = isset($st['elim_pre']) && is_array($st['elim_pre']) ? $st['elim_pre'] : array();
		$aliveIds = array_key_exists('alive_ids', $st) ? $st['alive_ids'] : null;
		$pairMax = self::_pokalPairMaxIdByKeyFromPass1((array) $stage['merged'], $elimPre, $aliveIds);
		$inputRowAudit = self::_pokalSanitizeMergedRowsAudit((array) $stage['merged'], $st, $sanitized, $pairMax);

		$koEvents = self::_pokalEliminationKoEventsBeforeRoundName($db, $cupN, $fSeason, $roundN);
		$koTrunc = false;
		if (count($koEvents) > 80) {
			$koEvents = array_slice($koEvents, 0, 80);
			$koTrunc = true;
		}
		$allTeamIds = array();
		foreach ($koEvents as $ev) {
			$allTeamIds[] = (int) ($ev['home_verein'] ?? 0);
			$allTeamIds[] = (int) ($ev['gast_verein'] ?? 0);
			$allTeamIds[] = (int) ($ev['loser_team_id'] ?? 0);
		}
		$vm = self::_pokalVereinNamesByIds($db, $allTeamIds);
		$koEventsRich = array();
		foreach ($koEvents as $ev) {
			$h = (int) ($ev['home_verein'] ?? 0);
			$g = (int) ($ev['gast_verein'] ?? 0);
			$l = (int) ($ev['loser_team_id'] ?? 0);
			$koEventsRich[] = array_merge($ev, array(
				'home_name' => (string) ($vm[$h] ?? ''),
				'guest_name' => (string) ($vm[$g] ?? ''),
				'loser_name' => (string) ($vm[$l] ?? ''),
			));
		}

		$spielSnap = array();
		$matchIds = array();
		foreach ((array) $stage['merged'] as $mx) {
			if (is_array($mx)) {
				$mid = (int) ($mx['id'] ?? 0);
				if ($mid > 0) {
					$matchIds[] = $mid;
				}
			}
		}
		$matchIds = array_values(array_unique($matchIds));
		if (count($matchIds) && $db->connection) {
			$matchIds = array_slice($matchIds, 0, 80);
			$in = implode(',', $matchIds);
			if ($in !== '') {
				$qs = @$db->connection->query('SELECT id, saison_id, pokalrunde, berechnet, home_verein, gast_verein, home_tore, gast_tore FROM spiel WHERE id IN (' . $in . ') ORDER BY id ASC');
				if ($qs) {
					while ($rw = $qs->fetch_assoc()) {
						$rid = (int) ($rw['id'] ?? 0);
						if ($rid < 1) {
							continue;
						}
						$spielSnap[$rid] = array(
							'saison_id' => (int) ($rw['saison_id'] ?? 0),
							'pokalrunde_db' => trim((string) ($rw['pokalrunde'] ?? '')),
							'berechnet' => (string) ($rw['berechnet'] ?? ''),
							'home_verein' => (int) ($rw['home_verein'] ?? 0),
							'gast_verein' => (int) ($rw['gast_verein'] ?? 0),
							'home_tore' => (int) ($rw['home_tore'] ?? 0),
							'gast_tore' => (int) ($rw['gast_tore'] ?? 0),
						);
					}
					$qs->free();
				}
			}
		}

		$chron = self::_pokalChronologicalRoundNames($db, $cupN, $fSeason);
		$chronIdx = self::_pokalFindRoundIndex($chron, $roundN);
		$usesGroups = ($cupN !== '' && $fSeason > 0 && $roundN !== '')
			? self::_pokalRoundUsesNonEmptyGroups($db, $cupN, $fSeason, $roundN)
			: false;

		$distinctSids = array();
		$cupFetchDiag = (string) (isset($stage['cup_round_fetch']) ? $stage['cup_round_fetch'] : $roundN);
		if ($cupN !== '' && $roundN !== '') {
			$cn = $db->connection->real_escape_string($cupN);
			$pn = self::_sqlPokalLabelNormalizedExpr('pokalname');
			$pr = self::_sqlPokalLabelNormalizedExpr('pokalrunde');
			$roundLabels = array_unique(array_filter(array($roundN, $cupFetchDiag), function ($r) {
				return trim((string) $r) !== '';
			}));
			foreach ($roundLabels as $rl) {
				$cr = $db->connection->real_escape_string(trim((string) $rl));
				$q = @$db->connection->query(
					"SELECT DISTINCT CAST(saison_id AS UNSIGNED) AS sid FROM spiel WHERE spieltyp = 'Pokalspiel'"
						. " AND {$pn} = '{$cn}' AND {$pr} = '{$cr}' AND saison_id IS NOT NULL AND CAST(saison_id AS UNSIGNED) > 0"
						. ' ORDER BY sid ASC'
				);
				if ($q) {
					while ($row = $q->fetch_array()) {
						$sid = (int) ($row['sid'] ?? 0);
						if ($sid > 0) {
							$distinctSids[] = $sid;
						}
					}
					$q->free();
				}
			}
			$distinctSids = array_values(array_unique($distinctSids));
			sort($distinctSids, SORT_NUMERIC);
		}

		$lastSql = '';
		try {
			if (isset($db->lastQueryForDebug)) {
				$lastSql = (string) $db->lastQueryForDebug;
			}
		} catch (Throwable $e) {
		}

		$out = array(
			'active_round' => $roundN,
			'chronological_round_order' => $chron,
			'active_round_chron_index' => $chronIdx,
			'chron_note' => $chronIdx < 0
				? 'Rundenname nicht in chronologischer K.-o.-Reihe (Gewicht/Datum) — Elim/Survivor-Logik greift ggf. nicht wie erwartet.'
				: ($chronIdx < 1 ? 'Index < 1 (z. B. Quali): Survivor-Filter wird oft nicht angewendet.' : ''),
			'round_uses_pokalgruppe' => $usesGroups,
			'distinct_saison_ids_this_round' => $distinctSids,
			'sanitized_output_rows' => count($sanitized),
			'sanitize_detail' => $sanitizeDiag,
			'fetch_stage' => array(
				'page_season_id' => (int) $stage['page_season_id'],
				'resolved_round_season_id' => (int) $stage['resolved_round_season_id'],
				'filter_season_for_sanitize' => $fSeason,
				'dominant_cup_season_id' => (int) $stage['dominant_cup_season_id'],
				'season_union_ids' => $stage['season_union_ids'],
				'season_union_sql' => (string) $stage['season_union_sql'],
				'cup_round_fetch' => (string) (isset($stage['cup_round_fetch']) ? $stage['cup_round_fetch'] : $roundN),
				'round_fetch_resolution' => isset($stage['round_fetch_resolution']) && is_array($stage['round_fetch_resolution'])
					? $stage['round_fetch_resolution']
					: array(),
				'raw_db_rows' => (int) $stage['raw_db_rows'],
				'after_pending_merge_rows' => (int) $stage['after_pending_merge_rows'],
				'unbound_season_fallback_used' => (bool) $stage['unbound_season_fallback_used'],
				'runde1_empty_round_fallback_used' => (bool) $stage['runde1_empty_round_fallback_used'],
			),
			'filter_state' => array(
				'uses_groups' => (bool) ($st['uses_groups'] ?? false),
				'elim_zombie_filter_active' => (bool) ($st['elim_zombie_filter_active'] ?? false),
				'elim_pre_team_ids_sample' => array_slice(array_keys($elimPre), 0, 48),
				'survivor_active_after_guard' => (bool) ($st['survivor_active_after_guard'] ?? false),
				'survivor_partial_conflict' => (bool) ($st['survivor_partial_conflict'] ?? false),
			),
			'elimination_ko_events' => $koEventsRich,
			'elimination_ko_events_truncated' => $koTrunc,
			'input_row_audit' => $inputRowAudit,
			'spiel_row_snapshot' => $spielSnap,
			'diag_hints' => array(
				'drop_reasons elim_*: Verein steht in elim_pre (Verlierer aus früherer K.-o.-Runde laut berechnet) — prüfe spiel: doppelte Ergebnisse, falsche pokalrunde, berechnet=0 obwohl ausgespielt. Mit pokal_elim_zombie_filter_defer_until_first_result=1 wird dieser Filter bis zum ersten ausgewerteten Spiel dieser Runde ausgesetzt.',
				'dedupe_note: zwei Zeilen gleiches Paar — es bleibt die höhere Spiel-id; andere Zeile in DB prüfen/archivieren.',
				'elimination_ko_events: Partien die Verlierer-IDs liefern (nur eindeutige KO-Ergebnisse, pro Paar höchste id).',
				'spiel_row_snapshot: DB-Zustand zu den Match-ids der Rohliste (saison_id / pokalrunde).',
				'cup_round_fetch: nur bei gleichem Cup-Struktur-Index wie die UI-Runde anderes pokalrunde-Label in der DB (Namens-Mapping), nicht „zukünftige“ Runden mit früheren Ansetzungen füllen.',
				'round_fetch_resolution.note „direct_fetch_hits_no_remap“: erste Abfrage hatte schon Treffer — kein Fetch-Mapping nötig (Resolver nicht gelaufen).',
			),
			'last_sql' => $lastSql,
		);
		return $out;
	}

	public static function getMatchesByCupRoundAndGroup(WebSoccer $websoccer, DbConnection $db, $cupName, $cupRound, $cupGroup, $seasonId = 0) {
		$cupName = self::_normalizePokalLabelForQuery(trim((string) $cupName));
		$cupRound = self::_normalizePokalLabelForQuery(trim((string) $cupRound));
		$seasonId = (int) $seasonId;
		$resolvedSid = self::resolvePokalSeasonIdForCupRound($db, $cupName, $cupRound, $seasonId);
		$filterSeason = $resolvedSid > 0 ? $resolvedSid : $seasonId;
		$seasonSeg = self::_pokalSqlSeasonUnionForCupDisplay($db, $cupName, $seasonId, $resolvedSid);

		$pnEq = self::_sqlExprNormalizedCupNameForWhere($db) . " = '%s'";
		$prEq = self::_sqlExprNormalizedCupRoundForWhere($db) . " = '%s'";
		$whereCondition = $pnEq . ' AND ' . $prEq;
		$parameters = array($cupName, $cupRound);
		$g = trim((string) $cupGroup);
		if (self::spielTableHasColumn($db, 'pokalgruppe')) {
		if ($g === '') {
			$whereCondition .= ' AND (M.pokalgruppe IS NULL OR M.pokalgruppe = \'\')';
		} else {
			$whereCondition .= ' AND M.pokalgruppe = \'%s\'';
			$parameters[] = $g;
		}
		} elseif ($g !== '') {
			$whereCondition .= ' AND 1=0';
		}
		if ($seasonSeg !== '') {
			$whereCondition = $seasonSeg . ' AND ' . $whereCondition;
		}
		$whereCondition .= ' ORDER BY M.datum ASC';

		$cupRoundFetchLimit = 400;
		$matches = self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, $cupRoundFetchLimit);
		if (!count($matches) && $seasonId < 1 && ($seasonSeg !== '' || $filterSeason > 0)) {
			$whereUnbound = $pnEq . ' AND ' . $prEq;
			$paramsUnbound = array($cupName, $cupRound);
			if (self::spielTableHasColumn($db, 'pokalgruppe')) {
			if ($g === '') {
				$whereUnbound .= ' AND (M.pokalgruppe IS NULL OR M.pokalgruppe = \'\')';
			} else {
				$whereUnbound .= ' AND M.pokalgruppe = \'%s\'';
				$paramsUnbound[] = $g;
				}
			} elseif ($g !== '') {
				$whereUnbound .= ' AND 1=0';
			}
			$whereUnbound .= ' ORDER BY M.datum ASC';
			$matches = self::getMatchesByCondition($websoccer, $db, $whereUnbound, $paramsUnbound, $cupRoundFetchLimit);
			if (count($matches)) {
				$domSid = self::resolveDominantPokalSeasonIdForCup($db, $cupName);
				if ($domSid > 0) {
					$filterSeason = $domSid;
				}
			}
		}
		$merged = $matches;
		if (trim((string) $cupGroup) === '') {
			$merged = self::_appendCupRoundPendingProvisionalMatches($websoccer, $db, $cupName, $cupRound, $matches);
		}
		return self::sanitizePokalRoundMatchesForDisplay($db, $cupName, $filterSeason, $cupRound, $merged);
	}

	public static function getLatestMatches(WebSoccer $websoccer, DbConnection $db, $limit = 20, $ignoreFriendlies = FALSE) {
		// where
		$whereCondition = 'M.berechnet = 1 AND M.datum <= UNIX_TIMESTAMP()';
		if ($ignoreFriendlies) {
			$whereCondition .= ' AND M.spieltyp != \'Freundschaft\'';
		}
		$whereCondition .= ' ORDER BY M.datum DESC';
		$parameters = array();

		return self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, $limit);
	}

	public static function getLatestMatchesByUser(WebSoccer $websoccer, DbConnection $db, $userId) {
		// where
		$whereCondition = 'M.berechnet = 1 AND M.datum <= UNIX_TIMESTAMP() AND (M.home_user_id = %d OR M.gast_user_id = %d) ORDER BY M.datum DESC';
		$parameters = array($userId, $userId);

		return self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, 20);
	}

	public static function getLatestMatchesByTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		// where
		$whereCondition = 'M.berechnet = 1 AND M.datum <= UNIX_TIMESTAMP() AND (HOME.id = %d OR GUEST.id = %d) ORDER BY M.datum DESC';
		$parameters = array($teamId, $teamId);

		return self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, 20);
	}

	/**
	 * Latest results for a club profile: same rows as getMatchesByCondition plus league / cup group metadata.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLatestMatchesByTeamExtended(WebSoccer $websoccer, DbConnection $db, $teamId, $limit = 50) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$fromTable = self::_getFromPart($websoccer);
		self::ensureSpielCupJoinOnFrom($db, $fromTable);
		$fromTable .= ' LEFT JOIN liga AS LEAGUE ON M.liga_id = LEAGUE.id';

		$columns = array();
		self::appendSpielCupSelectColumns($db, $columns);
		self::appendSpielCupGroupColumn($db, $columns);

		$columns['M.id'] = 'id';
		$columns['M.spieltyp'] = 'type';
		$columns['M.liga_id'] = 'match_liga_id';
		$columns['M.saison_id'] = 'match_saison_id';
		$columns['M.home_noformation'] = 'home_noformation';
		$columns['M.guest_noformation'] = 'guest_noformation';
		$columns['HOME.name'] = 'home_team';
		$columns['HOME.bild'] = 'home_team_picture';
		$columns['HOME.id'] = 'home_id';
		$columns['HOMEUSER.id'] = 'home_user_id';
		$columns['HOMEUSER.nick'] = 'home_user_nick';
		$columns['HOMEUSER.email'] = 'home_user_email';
		$columns['HOMEUSER.picture'] = 'home_user_picture';
		$columns['GUEST.name'] = 'guest_team';
		$columns['GUEST.bild'] = 'guest_team_picture';
		$columns['GUEST.id'] = 'guest_id';
		$columns['GUESTUSER.id'] = 'guest_user_id';
		$columns['GUESTUSER.nick'] = 'guest_user_nick';
		$columns['GUESTUSER.email'] = 'guest_user_email';
		$columns['GUESTUSER.picture'] = 'guest_user_picture';
		$columns['M.home_tore'] = 'home_goals';
		$columns['M.gast_tore'] = 'guest_goals';
		$columns['M.berechnet'] = 'simulated';
		$columns['M.minutes'] = 'minutes';
		$columns['M.datum'] = 'date';
		$columns['M.spieltag'] = 'matchday';
		$columns['LEAGUE.name'] = 'league_name';
		$columns['LEAGUE.logo'] = 'league_logo';

		$whereCondition = 'M.berechnet = 1 AND M.datum <= UNIX_TIMESTAMP() AND (HOME.id = %d OR GUEST.id = %d) ORDER BY M.datum DESC';
		$parameters = array($teamId, $teamId);

		$matches = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
		while ($matchinfo = $result->fetch_array()) {
			// A match is fully precomputed before its public live presentation has
			// finished. Never leak that final minute/score into result lists while
			// the match page and homepage are still presenting an earlier state.
			if (class_exists('LiveMatchPresentationService')
					&& LiveMatchPresentationService::isEnabled()
					&& LiveMatchPresentationService::schemaAvailable($db)
					&& (int) ($matchinfo['date'] ?? 0) <= (int) $websoccer->getNowAsTimestamp()) {
				if ((int) ($matchinfo['simulated'] ?? 0) === 1) {
					LiveMatchPresentationService::scheduleMatch(
						$db,
						(int) ($matchinfo['id'] ?? 0),
						(int) $websoccer->getNowAsTimestamp()
					);
				}
				$liveState = LiveMatchPresentationService::displayState(
					$db,
					(int) ($matchinfo['id'] ?? 0),
					(int) $websoccer->getNowAsTimestamp()
				);
				$matchinfo['minutes'] = (int) $liveState['minute'];
				$matchinfo['minute_label'] = (string) $liveState['minute_label'];
				$matchinfo['home_goals'] = (int) $liveState['home_goals'];
				$matchinfo['guest_goals'] = (int) $liveState['guest_goals'];
				$matchinfo['simulated'] = !empty($liveState['finished']) ? 1 : 0;
			}
			$matchinfo['home_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $matchinfo['home_user_picture'], $matchinfo['home_user_email']);
			$matchinfo['guest_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $matchinfo['guest_user_picture'], $matchinfo['guest_user_email']);
			$ts = (int) $matchinfo['date'];
			$matchinfo['date_short'] = date('d.m.', $ts);
			$matchinfo['date_full'] = date('d.m.Y', $ts);
			$matchinfo['time_short'] = date('H:i', $ts);
			$matches[] = $matchinfo;
		}
		$result->free();
		return $matches;
	}

	/**
	 * Next senior match for home sidebar: time, logos, competition (no links).
	 *
	 * @return array|null keys: match_id, timestamp, home_picture, guest_picture, competition, home_goals, guest_goals (null for upcoming)
	 */
	public static function getNextSeniorSidebarMatch(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$fromTable = self::_getFromPart($websoccer);
		$fromTable .= ' LEFT JOIN saison AS SEASON ON SEASON.id = M.saison_id';
		$fromTable .= ' LEFT JOIN liga AS LEAGUE ON LEAGUE.id = SEASON.liga_id';
		$now = getNowAsTimestamp();
		$whereCondition = 'M.berechnet != \'1\' AND (M.saison_id IS NULL OR M.saison_id = 0 OR COALESCE(SEASON.beendet,0) <> 1) AND (HOME.id = %d OR GUEST.id = %d) AND (M.datum > %d OR (M.datum <= %d AND (M.minutes IS NULL OR M.minutes = 0))) ORDER BY M.datum ASC, M.id ASC';
		$parameters = array($teamId, $teamId, $now, $now);
		$row = self::_fetchSeniorSidebarRow($db, $fromTable, $whereCondition, $parameters);
		$leagueCard = self::_seniorSidebarCardFromRow($row, FALSE);

		$pend = self::_tryBuildCupPendingQueueNextMatch($websoccer, $db, $teamId);
		$pendCard = null;
		if ($pend) {
			$hp = '';
			$vr = $db->querySelect('bild', 'verein', 'id = %d', $teamId, 1);
			$vrow = $vr->fetch_array();
			$vr->free();
			if ($vrow) {
				$hp = trim((string) ($vrow['bild'] ?? ''));
			}
			$cn = trim((string) ($pend['match_cup_name'] ?? ''));
			$cr = trim((string) ($pend['match_cup_round'] ?? ''));
			$comp = getMessage('matchtype_cup');
			if ($cn !== '' && $cr !== '') {
				$comp = $cn . ' · ' . $cr;
			} elseif ($cn !== '') {
				$comp = $cn;
			}
			$pendCard = array(
				'match_id' => 0,
				'timestamp' => (int) ($pend['match_date'] ?? 0),
				'home_picture' => $hp,
				'guest_picture' => '',
				'competition' => $comp,
				'home_goals' => null,
				'guest_goals' => null,
				'cup_pending_sidebar' => '1',
			);
		}
		if (!$leagueCard) {
			return $pendCard;
		}
		if (!$pendCard) {
			return $leagueCard;
		}
		$tL = (int) ($leagueCard['timestamp'] ?? 0);
		$tP = (int) ($pendCard['timestamp'] ?? 0);
		if ($tP > 0 && ($tL < 1 || $tP < $tL)) {
			return $pendCard;
		}
		return $leagueCard;
	}

	/**
	 * Last finished senior match for home sidebar.
	 *
	 * @return array|null
	 */
	public static function getLastSeniorSidebarMatch(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$fromTable = self::_getFromPart($websoccer);
		$fromTable .= ' LEFT JOIN saison AS SEASON ON SEASON.id = M.saison_id';
		$fromTable .= ' LEFT JOIN liga AS LEAGUE ON LEAGUE.id = SEASON.liga_id';
		$whereCondition = 'M.berechnet = 1 AND M.datum <= UNIX_TIMESTAMP() AND (HOME.id = %d OR GUEST.id = %d) ORDER BY M.datum DESC';
		$parameters = array($teamId, $teamId);
		$row = self::_fetchSeniorSidebarRow($db, $fromTable, $whereCondition, $parameters);
		return self::_seniorSidebarCardFromRow($row, TRUE);
	}

	private static function _fetchSeniorSidebarRow(DbConnection $db, &$fromTable, $whereCondition, $parameters) {
		self::ensureSpielCupJoinOnFrom($db, $fromTable);
		$columns = array();
		self::appendSpielCupSelectColumns($db, $columns);
		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'date';
		$columns['M.spieltyp'] = 'type';
		$columns['HOME.bild'] = 'home_team_picture';
		$columns['GUEST.bild'] = 'guest_team_picture';
		$columns['M.home_tore'] = 'home_goals';
		$columns['M.gast_tore'] = 'guest_goals';
		$columns['LEAGUE.name'] = 'league_name';
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	private static function _seniorSidebarCardFromRow($row, $includeGoals) {
		if (!$row) {
			return null;
		}
		$card = array(
			'match_id' => (int) ($row['match_id'] ?? 0),
			'timestamp' => (int) $row['date'],
			'home_picture' => trim((string) ($row['home_team_picture'] ?? '')),
			'guest_picture' => trim((string) ($row['guest_team_picture'] ?? '')),
			'competition' => self::_formatSeniorCompetitionLabel($row),
			'home_goals' => null,
			'guest_goals' => null
		);
		if ($includeGoals) {
			$card['home_goals'] = (int) ($row['home_goals'] ?? 0);
			$card['guest_goals'] = (int) ($row['guest_goals'] ?? 0);
		}
		return $card;
	}

	private static function _formatSeniorCompetitionLabel($row) {
		$t = isset($row['type']) ? (string) $row['type'] : '';
		if ($t === 'Freundschaft') {
			return getMessage('matchtype_friendly');
		}
		if ($t === 'Ligaspiel') {
			$ln = trim((string) ($row['league_name'] ?? ''));
			return strlen($ln) ? $ln : getMessage('matchtype_league');
		}
		if ($t === 'Pokalspiel') {
			$cn = trim((string) ($row['cup_name'] ?? ''));
			$cr = trim((string) ($row['cup_round'] ?? ''));
			if (strlen($cn) && strlen($cr)) {
				return $cn . ' · ' . $cr;
			}
			if (strlen($cn)) {
				return $cn;
			}
			return getMessage('matchtype_cup');
		}
		return getMessage('matchtype_friendly');
	}

	public static function getTodaysMatches(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page) {

		$startTs = mktime (0, 0, 1, date('n'), date('j'), date('Y'));
		$endTs = $startTs + 3600 * 24;

		// where
		$whereCondition = 'M.datum >= %d AND M.datum < %d ORDER BY M.datum ASC';
		$parameters = array($startTs, $endTs);

		$limit = $startIndex .','. $entries_per_page;
		return self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, $limit);
	}

	public static function countTodaysMatches(WebSoccer $websoccer, DbConnection $db) {

		$startTs = mktime (0, 0, 1, date('n'), date('j'), date('Y'));
		$endTs = $startTs + 3600 * 24;

		// where
		$whereCondition = 'M.datum >= %d AND M.datum < %d';
		$parameters = array($startTs, $endTs);

		$result = $db->querySelect('COUNT(*) AS hits','spiel AS M', $whereCondition, $parameters);
		$matches = $result->fetch_array();
		$result->free();

		if ($matches) {
			return $matches['hits'];
		}

		return 0;
	}


	public static function getMatchesByTeamAndTimeframe(WebSoccer $websoccer, DbConnection $db, $teamId, $dateStart, $dateEnd) {
		// where
		$whereCondition = '(HOME.id = %d OR GUEST.id = %d) AND datum >= %d AND datum <= %d ORDER BY M.datum DESC';
		$parameters = array($teamId, $teamId, $dateStart, $dateEnd);

		return self::getMatchesByCondition($websoccer, $db, $whereCondition, $parameters, 20);
	}

	public static function getMatchdayNumberOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$columns = 'spieltag AS matchday';
		$fromTable = 'spiel';
		$whereCondition = 'spieltyp = \'Ligaspiel\' AND berechnet = 1 AND (home_verein = %d OR gast_verein = %d) ORDER BY datum DESC';
		$parameters = array($teamId, $teamId);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$matches = $result->fetch_array();
		$result->free();

		if ($matches) {
			return (int) $matches['matchday'];
		}

		return 0;
	}

	/**
	 * Anzahl bereits berechneter Pokalspiele eines Vereins (für Sponsor-Freischaltung).
	 *
	 * @return int
	 */
	public static function getPlayedCupMatchCountOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$result = $db->querySelect(
			'COUNT(*) AS cnt',
			'spiel',
			"spieltyp = 'Pokalspiel' AND berechnet = 1 AND (home_verein = %d OR gast_verein = %d)",
			array($teamId, $teamId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ? max(0, (int) ($row['cnt'] ?? 0)) : 0;
	}

	public static function getMatchReportPlayerRecords(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId, $useCache = true) {
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureExtendedStatsSchema($db);
		}

		$fromTable = 'spiel_berechnung AS M';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = M.spieler_id';

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstName';
		$columns['P.nachname'] = 'lastName';
		$columns['P.kunstname'] = 'pseudonym';
		$columns['P.position'] = 'position';
		$columns['P.picture'] = 'picture';

		$columns['M.position'] = 'match_position';
		$columns['M.position_main'] = 'position_main';

		$columns['M.note'] = 'grade';
		$columns['M.tore'] = 'goals';
		$columns['M.verletzt'] = 'injured';
		$columns['M.gesperrt'] = 'blocked';
		$columns['M.karte_gelb'] = 'yellowCards';
		$columns['M.karte_rot'] = 'redCard';
		$columns['M.feld'] = 'playstatus';
		$columns['M.minuten_gespielt'] = 'minutesPlayed';
		$columns['M.assists'] = 'assists';
		$columns['M.ballcontacts'] = 'ballcontacts';
		$columns['M.wontackles'] = 'wontackles';
		$columns['M.losttackles'] = 'losttackles';
		$columns['M.shoots'] = 'shoots';
		$columns['M.passes_successed'] = 'passes_successed';
		$columns['M.passes_failed'] = 'passes_failed';
		$columns['M.interceptions'] = 'interceptions';
		$columns['M.fouls_committed'] = 'fouls_committed';
		$columns['M.fouls_suffered'] = 'fouls_suffered';
		$columns['M.saves'] = 'saves';
		$columns['M.shots_on_target'] = 'shots_on_target';
		$columns['M.big_chances_missed'] = 'big_chances_missed';
		$columns['M.goals_inside_box'] = 'goals_inside_box';
		$columns['M.goals_outside_box'] = 'goals_outside_box';
		$columns['M.dribbles_won'] = 'dribbles_won';
		$columns['M.ball_losses'] = 'ball_losses';
		$columns['M.blocked_shots'] = 'blocked_shots';
		$columns['M.errors_leading_to_shots'] = 'errors_leading_to_shots';
		$columns['M.errors_leading_to_goals'] = 'errors_leading_to_goals';
		$columns['M.ball_wins_final_third'] = 'ball_wins_final_third';
		$columns['M.recoveries'] = 'recoveries';
		$columns['M.goalkeeper_catches'] = 'goalkeeper_catches';
		$columns['M.goalkeeper_parries'] = 'goalkeeper_parries';
		$columns['M.saves_inside_box'] = 'saves_inside_box';
		$columns['M.saves_outside_box'] = 'saves_outside_box';
		$columns['M.goals_conceded_inside_box'] = 'goals_conceded_inside_box';
		$columns['M.goals_conceded_outside_box'] = 'goals_conceded_outside_box';
		$columns['M.sprint_duels_won'] = 'sprint_duels_won';
		$columns['M.run_distance_m'] = 'run_distance_m';
		$columns['M.w_kondition'] = 'strength_stamina';
		$columns['M.w_frische'] = 'strength_freshness';
		$columns['M.age'] = 'age';
		$columns['M.w_staerke'] = 'strength';

		$order = 'field(M.position_main, \'T\', \'LV\', \'IV\', \'RV\', \'DM\', \'LM\', \'ZM\', \'RM\', \'OM\', \'LS\', \'MS\', \'RS\')';
		$whereCondition = 'M.spiel_id = %d AND M.team_id = %d AND M.feld != \'Ersatzbank\' ORDER BY ' . $order . ', M.id ASC';
		$parameters = array($matchId, $teamId);

		if ($useCache) {
			return $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters);
		}
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$players = array();
		while ($row = $result->fetch_array()) {
			$players[] = $row;
		}
		$result->free();
		return $players;
	}

	public static function getMatchReportBenchPlayerRecords(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId) {
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureExtendedStatsSchema($db);
		}

		$fromTable = 'spiel_berechnung AS M';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = M.spieler_id';

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstName';
		$columns['P.nachname'] = 'lastName';
		$columns['P.kunstname'] = 'pseudonym';
		$columns['P.position'] = 'position';
		$columns['P.picture'] = 'picture';

		$columns['M.position'] = 'match_position';
		$columns['M.position_main'] = 'position_main';

		$columns['M.note'] = 'grade';
		$columns['M.tore'] = 'goals';
		$columns['M.verletzt'] = 'injured';
		$columns['M.gesperrt'] = 'blocked';
		$columns['M.karte_gelb'] = 'yellowCards';
		$columns['M.karte_rot'] = 'redCard';
		$columns['M.feld'] = 'playstatus';
		$columns['M.minuten_gespielt'] = 'minutesPlayed';
		$columns['M.assists'] = 'assists';
		$columns['M.ballcontacts'] = 'ballcontacts';
		$columns['M.wontackles'] = 'wontackles';
		$columns['M.losttackles'] = 'losttackles';
		$columns['M.shoots'] = 'shoots';
		$columns['M.passes_successed'] = 'passes_successed';
		$columns['M.passes_failed'] = 'passes_failed';
		$columns['M.interceptions'] = 'interceptions';
		$columns['M.fouls_committed'] = 'fouls_committed';
		$columns['M.fouls_suffered'] = 'fouls_suffered';
		$columns['M.saves'] = 'saves';
		$columns['M.shots_on_target'] = 'shots_on_target';
		$columns['M.big_chances_missed'] = 'big_chances_missed';
		$columns['M.goals_inside_box'] = 'goals_inside_box';
		$columns['M.goals_outside_box'] = 'goals_outside_box';
		$columns['M.dribbles_won'] = 'dribbles_won';
		$columns['M.ball_losses'] = 'ball_losses';
		$columns['M.blocked_shots'] = 'blocked_shots';
		$columns['M.errors_leading_to_shots'] = 'errors_leading_to_shots';
		$columns['M.errors_leading_to_goals'] = 'errors_leading_to_goals';
		$columns['M.ball_wins_final_third'] = 'ball_wins_final_third';
		$columns['M.recoveries'] = 'recoveries';
		$columns['M.goalkeeper_catches'] = 'goalkeeper_catches';
		$columns['M.goalkeeper_parries'] = 'goalkeeper_parries';
		$columns['M.saves_inside_box'] = 'saves_inside_box';
		$columns['M.saves_outside_box'] = 'saves_outside_box';
		$columns['M.goals_conceded_inside_box'] = 'goals_conceded_inside_box';
		$columns['M.goals_conceded_outside_box'] = 'goals_conceded_outside_box';
		$columns['M.sprint_duels_won'] = 'sprint_duels_won';
		$columns['M.run_distance_m'] = 'run_distance_m';
		$columns['M.w_kondition'] = 'strength_stamina';
		$columns['M.w_frische'] = 'strength_freshness';
		$columns['M.age'] = 'age';
		$columns['M.w_staerke'] = 'strength';

		$order = 'field(M.position_main, \'T\', \'LV\', \'IV\', \'RV\', \'DM\', \'LM\', \'ZM\', \'RM\', \'OM\', \'LS\', \'MS\', \'RS\')';
		$whereCondition = 'M.spiel_id = %d AND M.team_id = %d AND M.feld = \'Ersatzbank\' ORDER BY ' . $order . ', M.id ASC';
		$parameters = array($matchId, $teamId);

		$players = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters);
		return $players;
	}

	public static function getMatchPlayerRecordsByField(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId) {

		$fromTable = 'spiel_berechnung AS M';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = M.spieler_id';

		$columns = array(
				'P.id' => 'id',
				'P.vorname' => 'firstname',
				'P.nachname' => 'lastname',
				'P.kunstname' => 'pseudonym',
				'P.verletzt' => 'matches_injured',
				'P.position' => 'position',
				'P.position_main' => 'position_main',
				'P.position_second' => 'position_second',
				'P.position_third' => 'position_third',
				'P.w_staerke' => 'strength',
				'P.w_technik' => 'strength_technique',
				'P.w_kondition' => 'strength_stamina',
				'P.w_frische' => 'strength_freshness',
				'P.w_zufriedenheit' => 'strength_satisfaction',
				'P.nation' => 'player_nationality',
				'P.picture' => 'picture',
				'P.sa_tore' => 'st_goals',
				'P.sa_spiele' => 'st_matches',
				'P.sa_karten_gelb' => 'st_cards_yellow',
				'P.sa_karten_gelb_rot' => 'st_cards_yellow_red',
				'P.sa_karten_rot' => 'st_cards_red',
				'M.id' => 'match_record_id',
				'M.position' => 'match_position',
				'M.position_main' => 'match_position_main',
				'M.feld' => 'field',
				'M.note' => 'grade'
		);

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())';
		} else {
			$ageColumn = 'P.age';
		}
		$columns[$ageColumn] = 'age';

		$whereCondition = 'M.spiel_id = %d AND M.team_id = %d AND M.feld != \'Ausgewechselt\' ORDER BY field(M.position_main, \'T\', \'LV\', \'IV\', \'RV\', \'DM\', \'LM\', \'ZM\', \'RM\', \'OM\', \'LS\', \'MS\', \'RS\'), M.id ASC';
		$parameters = array($matchId, $teamId);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$players = array();
		while ($player = $result->fetch_array()) {
			$field = ($player['field'] === '1') ? 'field' : 'bench';
			$player['position'] = PlayersDataService::_convertPosition($player['position']);
			$players[$field][] = $player;

		}
		$result->free();

		return $players;
	}

	public static function getMatchReportMessages(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $matchId) {
		if (class_exists('MatchReportDataCleanupService')) {
			MatchReportDataCleanupService::runIfNeeded($db);
		}

		$fromTable = 'matchreport AS R';
		$fromTable .= ' INNER JOIN spiel_text AS T ON R.message_id = T.id';

		$columns['R.id'] = 'report_id';
		$columns['R.message_id'] = 'message_id';
		$columns['R.minute'] = 'minute';
		$columns['R.playernames'] = 'playerNames';
		$columns['R.goals'] = 'goals';
		$columns['R.custom_text'] = 'custom_text';
		$columns['T.nachricht'] = 'message';
		$columns['T.aktion'] = 'type';
		$columns['R.active_home'] = 'active_home';
		$liveFilter = false;
		if (class_exists('LiveMatchPresentationService')
				&& LiveMatchPresentationService::isEnabled()
				&& LiveMatchPresentationService::schemaAvailable($db)) {
			$columns['R.live_visible_at'] = 'live_visible_at';
			$liveState = LiveMatchPresentationService::displayState($db, $matchId);
			$liveFilter = empty($liveState['finished']);
		}
		if (class_exists('StandardMatchEventService') && StandardMatchEventService::storageColumnsAvailable($db)) {
			$columns['R.event_context'] = 'event_context';
			$columns['R.event_type'] = 'event_type';
			$columns['R.event_id'] = 'event_id';
			$columns['R.previous_event_id'] = 'previous_event_id';
			$columns['R.next_event_id'] = 'next_event_id';
			$columns['R.parent_event_id'] = 'parent_event_id';
			$columns['R.attack_id'] = 'attack_id';
			$columns['R.scene_id'] = 'scene_id';
			$columns['R.event_importance'] = 'event_importance';
			$columns['R.chance_quality'] = 'chance_quality';
		}

		$whereCondition = 'R.match_id = %d';
		if ($liveFilter) {
			$whereCondition .= ' AND R.live_visible_at > 0 AND R.live_visible_at <= ' . time();
		}
		$parameters = $matchId;

		$reportmessages = array();
		$match = null; // required only for team name replacements

		foreach (self::iterateMatchReportRows($db, $columns, $fromTable, $whereCondition, $parameters) as $reportmessage) {
			$reportType = (string) ($reportmessage['type'] ?? '');
			if ((int) getConfig('live_match_show_sub_preparation', 1) !== 1
					&& strpos($reportType, 'Auswechslung_Vorbereitung') === 0) {
				continue;
			}
			if ((int) getConfig('live_match_show_position_changes', 1) !== 1
					&& in_array($reportType, array(
						'Formation_Position_Geaendert', 'Formation_Mehrere_Positionen_Geaendert'
					), true)) {
				continue;
			}

			// replace placeholders
			$players = self::normalizeTickerPlayersByType(
				isset($reportmessage['type']) ? (string) $reportmessage['type'] : '',
				explode(';', (string) $reportmessage['playerNames'])
			);
			$commentaryContext=json_decode((string)($reportmessage['event_context']??''),true);
			$metadataOnly=($commentaryContext['ticker_v2']['commentary_source']??'')==='event_metadata';
			$useCustom = $metadataOnly || (isset($reportmessage['custom_text']) && strlen(trim((string) $reportmessage['custom_text'])));
			if (
				$useCustom
				&& class_exists('PlayerPlaystyleTickerService')
				&& PlayerPlaystyleTickerService::looksLikePlaystyleTickerText((string) $reportmessage['custom_text'])
			) {
				$useCustom = false;
			}
			if ($useCustom) {
				$rmsg = $metadataOnly ? '' : (string) $reportmessage['custom_text'];
			} else {
				$rmsg = $reportmessage['message'];
				// remove escaping slashes
				$rmsg = stripslashes($rmsg);

				$msgKey = strip_tags($rmsg);
				if (hasMessage($msgKey)) {
					$rmsg = getMessage($msgKey);
				}
			}

			$eventContext = json_decode((string) ($reportmessage['event_context'] ?? ''), true);
			// Structured reports already store names in the category's role order.
			$slotPlayers = !empty($eventContext['roles'])
				? explode(';', (string) $reportmessage['playerNames']) : $players;
			for($playerIndex = 1; $playerIndex <= count($slotPlayers); $playerIndex++) {
				$rmsg = str_replace('{sp' . $playerIndex . '}', (string) $slotPlayers[$playerIndex - 1], $rmsg);
			}
			$rmsg = self::replaceTickerAliasPlaceholders(
				$rmsg,
				isset($reportmessage['type']) ? (string) $reportmessage['type'] : '',
				$slotPlayers
			);
			// Keep the selected commentary unchanged after placeholder expansion.

			// replace team/context placeholders
			$needsMatchContext = (strpos($rmsg, '{ma1}') !== false || strpos($rmsg, '{ma2}') !== false);
			if (!$needsMatchContext && class_exists('MatchCommentaryTemplateService')) {
				$needsMatchContext = MatchCommentaryTemplateService::hasExtendedPlaceholders($rmsg);
			}
			if ($needsMatchContext) {
				if ($match == null) {
					$match = self::getMatchById($websoccer, $db, $matchId, TRUE, TRUE);
				}

				if (strpos($rmsg, '{ma1}') !== false || strpos($rmsg, '{ma2}') !== false) {
					if ($reportmessage['active_home']) {
						$rmsg = str_replace('{ma1}', $match['match_home_name'], $rmsg);
						$rmsg = str_replace('{ma2}', $match['match_guest_name'], $rmsg);
					} else {
						$rmsg = str_replace('{ma1}', $match['match_guest_name'], $rmsg);
						$rmsg = str_replace('{ma2}', $match['match_home_name'], $rmsg);
					}
				}
				if (class_exists('MatchCommentaryTemplateService')) {
					$rmsg = MatchCommentaryTemplateService::replaceDisplayPlaceholders($rmsg, is_array($match) ? $match : array(), $reportmessage);
				}
			}


			// Typed V2.1 reports: escape raw text while preserving safe broadcast formatting tags
			if (($commentaryContext['ticker_v2']['commentary_source'] ?? '') === 'v21_recorded_sequence') {
				$rmsg = htmlspecialchars($rmsg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$rmsg = preg_replace('/&lt;(\/?(?:strong|b|em|i|span|small|br|badge)(?:\s+[^&>]*)?)&gt;/i', '<$1>', $rmsg);
			}
			$reportmessage['message'] = $rmsg;
			MatchTickerViewHelper::applyViewMetadata($reportmessage, $db);
			$reportmessages[] = $reportmessage;
		}

		return $reportmessages;
	}

	/** Small buffered batches allow nested lookups without retaining the whole
	 * mysqli result alongside the rendered history. Keyset paging preserves ties.
	 * No ticker row is dropped and the database audit payload stays unchanged.
	 */
	private static function iterateMatchReportRows($db, array $columns, $fromTable, $where, $parameters) {
		$cursor = null;
		do {
			$condition = $where;
			if ($cursor !== null) {
				$condition .= ' AND (R.minute < ' . $cursor[0]
					. ' OR (R.minute = ' . $cursor[0] . ' AND R.id < ' . $cursor[1] . '))';
			}
			$result = $db->querySelect($columns, $fromTable,
				$condition . ' ORDER BY R.minute DESC, R.id DESC', $parameters, 64);
			$batch = array();
			try {
				while ($row = $result->fetch_assoc()) {
					if (!empty($row['event_context'])) {
						$row['event_context'] = json_encode(MatchTickerViewHelper::presentationContext($row['event_context']),
							JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
					}
					$batch[] = $row;
				}
			} finally {
				$result->free();
			}
			if(!$batch && $cursor===null && $db->connection instanceof mysqli) {
                $archived=array();foreach(NativeMatchArchiveService::rows($db,(int)$parameters,'public_report') as $raw) {
                    $row=array();foreach($columns as $expression=>$alias) {
                        $parts=explode('.',$expression,2);
                        $row[$alias]=($parts[0]==='R')?($raw[$parts[1]]??null):'';
                    }
                    if(!empty($row['event_context']))$row['event_context']=json_encode(MatchTickerViewHelper::presentationContext($row['event_context']),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                    $archived[]=$row;
                }
                usort($archived,function($a,$b){return ((int)$b['minute']<=>(int)$a['minute'])?:((int)$b['report_id']<=>(int)$a['report_id']);});
                foreach($archived as $row)yield $row;
                return;
            }
			foreach ($batch as $row) {
				$cursor = array((int) $row['minute'], (int) $row['report_id']);
				yield $row;
			}
		} while (count($batch) === 64);
	}

	/**
	 * Stable placeholder roles by action type.
	 *
	 * sp1..sp4 are kept backward-compatible and enriched for clearer semantics:
	 * - Tor_mit_vorlage*: sp1 scorer, sp2 assist, sp3 goalkeeper
	 * - Tor, Elfmeter, Freistoss variants: sp1 shooter/scorer, sp2 goalkeeper
	 * - Ecke*: sp1 corner taker, sp2 target player
	 *
	 * @param string $type
	 * @param array<int,string> $players
	 * @return array<int,string>
	 */
	private static function normalizeTickerPlayersByType($type, array $players) {
		$type = (string) $type;
		$p = array_values(array_map('trim', $players));
		if (strpos($type, 'Formation_') === 0 || strpos($type, 'Auswechslung_Vorbereitung') === 0
				|| strpos($type, 'Nachspielzeit_') === 0) {
			return $p;
		}
		$sp1 = isset($p[0]) ? (string) $p[0] : '';
		$sp2 = isset($p[1]) ? (string) $p[1] : '';
		$sp3 = isset($p[2]) ? (string) $p[2] : '';
		$sp4 = isset($p[3]) ? (string) $p[3] : '';

		if (preg_match('/^Tor_mit_vorlage(?:_|$)/', $type)) {
			if ($sp3 === '') { $sp3 = $sp2; }
			return array($sp1, $sp2, $sp3, $sp4);
		}
		if (preg_match('/^(?:Freistoss_Hereingabe_|Ecke_(?:Geklaert|Gefangen|Herausgefaustet|Abgefangen|Abschluss_Daneben)|Flanke_|Abseits(?:_|$)|Foul_ohne_Karte$)/', $type)) {
			return array($sp1, $sp2, $sp3, $sp4);
		}
		if (preg_match('/^Tor(?:_|$)/', $type) || preg_match('/^Elfmeter_/', $type) || preg_match('/^Freistoss_/', $type) || preg_match('/^Torschuss_/', $type)) {
			// Open-play goal with assist may be stored under generic "Tor" when no Tor_mit_vorlage texts exist:
			// sp1 scorer, sp2 assist, sp3 goalkeeper.
			if (preg_match('/^Tor(?:_|$)/', $type) && $sp2 !== '' && $sp3 !== '' && $sp2 !== $sp3) {
				if ($sp4 === '') { $sp4 = $sp3; }
				return array($sp1, $sp2, $sp3, $sp4);
			}
			// Stable fallback for legacy texts that reference {sp3}/{sp4}.
			// sp1 = shooter/scorer, sp2 = goalie, sp3 = goalie fallback, sp4 = opponent fallback.
			if ($sp3 === '') { $sp3 = $sp2; }
			if ($sp4 === '') { $sp4 = $sp3; }
			return array($sp1, $sp2, $sp3, $sp4);
		}
		if (preg_match('/^Ecke(?:_|$)/', $type)) {
			if ($sp3 === '') { $sp3 = $sp2; }
			return array($sp1, $sp2, $sp3, $sp4);
		}
		// Generic: always return 4 slots so placeholders don't leak unresolved.
		return array($sp1, $sp2, $sp3, $sp4);
	}

	/**
	 * Stable slot resolver with strict action-type semantics.
	 * No text-context heuristics to avoid wrong remapping.
	 *
	 * @param string $template
	 * @param string $type
	 * @param array<int,string> $players
	 * @return array<int,string>
	 */
	private static function resolveSmartPlayerSlots($template, $type, array $players) {
		return self::normalizeTickerPlayersByType($type, $players);
	}

	/**
	 * Named aliases so ticker texts can be written semantically.
	 * Supported: {scorer}, {assist}, {goalie}, {goalkeeper}, {interceptor},
	 * {corner_taker}, {corner_target}, {opponent}
	 *
	 * @param string $message
	 * @param string $type
	 * @param array<int,string> $players
	 * @return string
	 */
	private static function replaceTickerAliasPlaceholders($message, $type, array $players) {
		$msg = (string) $message;
		$type = (string) $type;
		$sp1 = isset($players[0]) ? (string) $players[0] : '';
		$sp2 = isset($players[1]) ? (string) $players[1] : '';
		$sp3 = isset($players[2]) ? (string) $players[2] : '';
		$sp4 = isset($players[3]) ? (string) $players[3] : '';

		$map = array(
			'{scorer}' => $sp1,
			'{assist}' => '',
			'{goalie}' => '',
			'{goalkeeper}' => '',
			'{interceptor}' => $sp3,
			'{corner_taker}' => '',
			'{corner_target}' => '',
			'{opponent}' => ($sp4 !== '' ? $sp4 : $sp3),
		);

		if (preg_match('/^Tor_mit_vorlage(?:_|$)/', $type)) {
			$map['{assist}'] = $sp2;
			$map['{goalie}'] = $sp3;
			$map['{goalkeeper}'] = $sp3;
		} elseif (preg_match('/^Tor(?:_|$)/', $type) || preg_match('/^Elfmeter_/', $type) || preg_match('/^Freistoss_/', $type) || preg_match('/^Torschuss_/', $type)) {
			if (preg_match('/^Tor(?:_|$)/', $type) && $sp2 !== '' && $sp3 !== '' && $sp2 !== $sp3) {
				$map['{assist}'] = $sp2;
				$map['{goalie}'] = $sp3;
				$map['{goalkeeper}'] = $sp3;
			} else {
				$map['{goalie}'] = $sp2;
				$map['{goalkeeper}'] = $sp2;
			}
		} elseif (preg_match('/^Ecke(?:_|$)/', $type)) {
			$map['{corner_taker}'] = $sp1;
			$map['{corner_target}'] = $sp2;
		}

		foreach ($map as $ph => $value) {
			$msg = str_replace($ph, (string) $value, $msg);
		}
		return $msg;
	}

	/**
	 * Cleans up awkward leftovers after empty placeholder replacement,
	 * e.g. "von hat" if assist is missing.
	 *
	 * @param string $message
	 * @return string
	 */
	private static function sanitizeTickerMessageAfterPlaceholderReplacement($message) {
		$msg = (string) $message;

		// dangling preposition before punctuation or end
		$msg = preg_replace('/\b(von|by|from)\s+(?=[\.,!\?:;]|$)/iu', '', $msg);
		// common German leftover after assist removal: "von hat/ist/..."
		$msg = preg_replace('/\bvon\s+(?=(hat|ist|war|wird|kann|konnte|setzt|zieht|schie(?:ß|ss)t|trifft|traf|dr(?:ü|ue)ckt)\b)/iu', '', $msg);
		// common English leftover after assist removal
		$msg = preg_replace('/\b(from|by)\s+(?=(is|was|has|had|can|could|puts|shoots|hits|scores)\b)/iu', '', $msg);
		// tidy spaces around punctuation
		$msg = preg_replace('/\s+([,.;:!?])/u', '$1', $msg);
		$msg = preg_replace('/\s{2,}/u', ' ', $msg);
		return trim((string) $msg);
	}

	/**
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param string $whereCondition
	 * @param array $parameters
	 * @param string $limit
	 * @return array list of matches.
	 */
	public static function getMatchesByCondition(WebSoccer $websoccer, DbConnection $db, $whereCondition, $parameters, $limit) {
		$fromTable = self::getMatchListFromClause();
		self::ensureSpielCupJoinOnFrom($db, $fromTable);

		$columns = array();
		self::appendSpielCupSelectColumns($db, $columns);

		$columns['M.id'] = 'id';
		$columns['M.spieltyp'] = 'type';
		$columns['M.home_noformation'] = 'home_noformation';
		$columns['M.guest_noformation'] = 'guest_noformation';
		$columns['HOME.name'] = 'home_team';
		$columns['HOME.bild'] = 'home_team_picture';
		$columns['HOME.id'] = 'home_id';
		$columns['HOMEUSER.id'] = 'home_user_id';
		$columns['HOMEUSER.nick'] = 'home_user_nick';
		$columns['HOMEUSER.email'] = 'home_user_email';
		$columns['HOMEUSER.picture'] = 'home_user_picture';
		$columns['GUEST.name'] = 'guest_team';
		$columns['GUEST.bild'] = 'guest_team_picture';
		$columns['GUEST.id'] = 'guest_id';
		$columns['GUESTUSER.id'] = 'guest_user_id';
		$columns['GUESTUSER.nick'] = 'guest_user_nick';
		$columns['GUESTUSER.email'] = 'guest_user_email';
		$columns['GUESTUSER.picture'] = 'guest_user_picture';
		$columns['M.home_tore'] = 'home_goals';
		$columns['M.gast_tore'] = 'guest_goals';
		$columns['M.berechnet'] = 'simulated';
		$columns['M.minutes'] = 'minutes';
		$columns['M.datum'] = 'date';

		$matches = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
		while ($matchinfo = $result->fetch_array()) {
			if ((int)$matchinfo['date']>time()) {
				$matchinfo['simulated']='0';
				$matchinfo['minutes']=0;
				$matchinfo['home_goals']=null;
				$matchinfo['guest_goals']=null;
			}
			$matchinfo['home_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $matchinfo['home_user_picture'], $matchinfo['home_user_email']);
			$matchinfo['guest_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $matchinfo['guest_user_picture'], $matchinfo['guest_user_email']);
			$matches[] = $matchinfo;
		}
		$result->free();
		return $matches;
	}

	/**
	 * Aufstellung zum Spiel (Startelf-Slots spieler1..11).
	 *
	 * @param DbConnection $db
	 * @param int $matchId
	 * @param int $teamId verein_id
	 * @return array
	 */
	/**
	 * Live score/minute without query cache (avoids stale 3:0 while reports already show 5:0).
	 *
	 * @return array{home_goals:int,guest_goals:int,minutes:int}
	 */
	public static function getMatchLiveScoreUncached(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return array('home_goals' => 0, 'guest_goals' => 0, 'minutes' => 0);
		}
		$columns = array(
			'home_tore' => 'home_goals',
			'gast_tore' => 'guest_goals',
			'minutes' => 'minutes',
		);
		$result = $db->querySelect($columns, 'spiel', 'id = %d', $matchId, 1);
		if (!$result) {
			return array('home_goals' => 0, 'guest_goals' => 0, 'minutes' => 0);
		}
		$row = $result->fetch_array();
		if ($result && method_exists($result, 'free')) {
			$result->free();
		}
		if (!is_array($row)) {
			return array('home_goals' => 0, 'guest_goals' => 0, 'minutes' => 0);
		}
		return array(
			'home_goals' => (int) ($row['home_goals'] ?? 0),
			'guest_goals' => (int) ($row['guest_goals'] ?? 0),
			'minutes' => (int) ($row['minutes'] ?? 0),
		);
	}

	public static function getMatchFormationRow(DbConnection $db, $matchId, $teamId) {
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		if ($matchId < 1 || $teamId < 1) {
			return array();
		}
		$result = $db->querySelect('*', 'aufstellung', 'match_id = %d AND verein_id = %d', array($matchId, $teamId), 1);
		if (!$result) {
			return array();
		}
		$row = $result->fetch_array();
		if ($result && method_exists($result, 'free')) {
			$result->free();
		}
		return is_array($row) ? $row : array();
	}

	private static function _getFromPart(WebSoccer $websoccer) {
		return self::getMatchListFromClause();
	}

	/** @var array<string,true>|null */
	private static $_spielTableColumnsLower = null;

	/** @var array<string,bool> Ergebnis von Live-SELECT <code>… FROM spiel LIMIT 0</code> pro Spalte (nur sensible Spalten). */
	private static $_spielColumnUsableProbe = array();

	/**
	 * Pro Request: ob <code>M.&lt;spalte&gt;</code> im echten Match-FROM (inkl. Cup-JOINs) selektierbar ist.
	 * Unterscheidet sich von {@see _spielColumnSelectProbe} (nur <code>FROM spiel</code>) — verhindert z. B. „pokalname“ laut Probe,
	 * aber Fehler im vollen Join-Kontext.
	 *
	 * @var array<string,bool>
	 */
	private static $_matchListSelectableCache = array();

	/**
	 * Löscht gecachte <code>spiel</code>-Schema-Erkennung (PHP-FPM: statische Klassenvariablen überleben mehrere HTTP-Requests).
	 * Wird nach DB-Verbindung pro Request aufgerufen, damit Migrationen (z. B. Wechsel pokalname → cup_id) sofort greifen.
	 */
	public static function resetSpielSchemaRuntimeCache() {
		self::$_spielTableColumnsLower = null;
		self::$_spielColumnUsableProbe = array();
		self::$_matchListSelectableCache = array();
	}

	/**
	 * Prüft, ob <code>spiel</code> die Spalte wirklich hat (echter SELECT, kein Schema-Cache).
	 *
	 * @param string $columnName nur [a-z0-9_]
	 */
	private static function _spielColumnSelectProbe(DbConnection $db, $columnName) {
		$columnName = strtolower(preg_replace('/[^a-z0-9_]/', '', (string) $columnName));
		if ($columnName === '') {
			return false;
		}
		if (array_key_exists($columnName, self::$_spielColumnUsableProbe)) {
			return self::$_spielColumnUsableProbe[$columnName];
		}
		$ok = false;
		try {
			$safe = str_replace('`', '``', $columnName);
			$r = $db->connection->query('SELECT `' . $safe . '` FROM `spiel` LIMIT 0');
			if ($r && method_exists($r, 'free')) {
				$r->free();
				$ok = true;
			}
		} catch (Throwable $e) {
			$ok = false;
		}
		self::$_spielColumnUsableProbe[$columnName] = $ok;
		return $ok;
	}

	/**
	 * Spaltennamen der Tabelle <code>spiel</code> (kleingeschrieben), einmal pro Request gecacht.
	 * Zuerst <code>information_schema.COLUMNS</code>, sonst <code>SHOW COLUMNS</code> (robuster bei Hosts mit abweichendem SHOW-Verhalten).
	 *
	 * @return array<string,true>
	 */
	public static function getSpielTableColumnsLower(DbConnection $db) {
		if (self::$_spielTableColumnsLower !== null) {
			return self::$_spielTableColumnsLower;
		}
		self::$_spielTableColumnsLower = array();
		try {
			// information_schema is authoritative (avoids empty/wrong SHOW COLUMNS rows on some hosts).
			$res = $db->executeQuery(
				'SELECT LOWER(`COLUMN_NAME`) AS `col` FROM `information_schema`.`COLUMNS` '
					. "WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = 'spiel'"
			);
			if ($res && method_exists($res, 'fetch_array')) {
				while ($row = $res->fetch_array(MYSQLI_ASSOC)) {
					$f = '';
					if (isset($row['col'])) {
						$f = strtolower((string) $row['col']);
					} elseif (isset($row['COL'])) {
						$f = strtolower((string) $row['COL']);
					} elseif (isset($row['COLUMN_NAME'])) {
						$f = strtolower((string) $row['COLUMN_NAME']);
					}
					if ($f !== '') {
						self::$_spielTableColumnsLower[$f] = true;
					}
				}
				if (method_exists($res, 'free')) {
					$res->free();
				}
			}
		} catch (Throwable $e) {
			self::$_spielTableColumnsLower = array();
		}
		if (!count(self::$_spielTableColumnsLower)) {
			try {
				$res = $db->executeQuery('SHOW COLUMNS FROM `spiel`');
				if ($res && method_exists($res, 'fetch_array')) {
					while ($row = $res->fetch_array(MYSQLI_ASSOC)) {
						$f = '';
						if (isset($row['Field'])) {
							$f = strtolower((string) $row['Field']);
						} elseif (isset($row['field'])) {
							$f = strtolower((string) $row['field']);
						}
						if ($f !== '') {
							self::$_spielTableColumnsLower[$f] = true;
						}
					}
					if (method_exists($res, 'free')) {
						$res->free();
					}
				}
			} catch (Throwable $e) {
				self::$_spielTableColumnsLower = array();
			}
		}
		return self::$_spielTableColumnsLower;
	}

	public static function spielTableHasColumn(DbConnection $db, $columnName) {
		$columnName = strtolower(preg_replace('/[^a-z0-9_]/', '', (string) $columnName));
		if ($columnName === '') {
			return false;
		}
		// Für Pokal-/Cup-Spalten: nur echte SELECT-Tauglichkeit zählt (verhindert M.pokalname trotz fehlender Spalte).
		static $probeColumns = array(
			'cup_id' => true,
			'cup_round_id' => true,
			'pokalname' => true,
			'pokalrunde' => true,
			'pokalgruppe' => true,
		);
		if (isset($probeColumns[$columnName])) {
			return self::_spielColumnSelectProbe($db, $columnName);
		}
		$cols = self::getSpielTableColumnsLower($db);
		if (!count($cols)) {
			return self::_spielColumnSelectProbe($db, $columnName);
		}
		return isset($cols[$columnName]);
	}

	/**
	 * Kombination aus {@see spielTableHasColumn} und Selektierbarkeit im echten Match-FROM (wie Spielplan/Sidebar).
	 * Für WHERE/Case-Ausdrücke, die <code>M.pokalname</code> o. Ä. nutzen — konsistent mit {@see appendSpielCupSelectColumns}.
	 *
	 * @param string $columnName nur [a-z0-9_]
	 */
	public static function spielMatchListHasSelectableColumn(DbConnection $db, $columnName) {
		return self::spielTableHasColumn($db, $columnName) && self::_matchListFromSelectableColumn($db, $columnName);
	}

	/**
	 * Standard-Match-FROM inkl. Cup-JOINs nach Spalten-Probe (ohne Rekursion mit {@see _matchListFromSelectableColumn}).
	 *
	 * @return string
	 */
	private static function _matchListFromForProbeBasedCupJoin(DbConnection $db) {
		$from = self::getMatchListFromClause();
		if (strpos($from, 'WSDCUP') !== false) {
			return $from;
		}
		if (self::spielTableHasColumn($db, 'cup_id')) {
			$from .= ' LEFT JOIN cup AS WSDCUP ON WSDCUP.id = M.cup_id';
			if (self::spielTableHasColumn($db, 'cup_round_id')) {
				$from .= ' LEFT JOIN cup_round AS WSDCROUND ON WSDCROUND.id = M.cup_round_id';
			}
		}
		return $from;
	}

	/**
	 * @param string $columnName nur [a-z0-9_], Spalte auf <code>spiel</code> (Alias <code>M</code>)
	 */
	private static function _matchListFromSelectableColumn(DbConnection $db, $columnName) {
		$columnName = strtolower(preg_replace('/[^a-z0-9_]/', '', (string) $columnName));
		if ($columnName === '' || !($db->connection instanceof mysqli)) {
			return false;
		}
		if (array_key_exists($columnName, self::$_matchListSelectableCache)) {
			return self::$_matchListSelectableCache[$columnName];
		}
		$ok = false;
		$from = self::_matchListFromForProbeBasedCupJoin($db);
		$safe = str_replace('`', '``', $columnName);
		$sql = 'SELECT M.`' . $safe . '` FROM ' . $from . ' LIMIT 0';
		try {
			$r = @$db->connection->query($sql);
			if ($r && method_exists($r, 'free')) {
				$r->free();
				$ok = true;
			}
		} catch (Throwable $e) {
			$ok = false;
		}
		self::$_matchListSelectableCache[$columnName] = $ok;
		return $ok;
	}

	/**
	 * JOIN auf <code>cup</code>/<code>cup_round</code>, sobald <code>spiel.cup_id</code> existiert
	 * (Pokalname liegt dann in <code>cup.name</code> statt in <code>spiel.pokalname</code>).
	 */
	public static function ensureSpielCupJoinOnFrom(DbConnection $db, &$fromTable) {
		if (strpos($fromTable, 'WSDCUP') !== false) {
			return;
		}
		if (!self::spielTableHasColumn($db, 'cup_id')) {
			return;
		}
		$fromTable .= ' LEFT JOIN cup AS WSDCUP ON WSDCUP.id = M.cup_id';
		if (self::spielTableHasColumn($db, 'cup_round_id')) {
			$fromTable .= ' LEFT JOIN cup_round AS WSDCROUND ON WSDCROUND.id = M.cup_round_id';
		}
	}

	/**
	 * Liefert <code>cup_name</code> / <code>cup_round</code> (Alias) passend zum Schema.
	 * Vorher ggf. {@see ensureSpielCupJoinOnFrom} aufrufen, wenn <code>cup_id</code>-Pfad genutzt wird.
	 *
	 * @param string $cupNameAlias
	 * @param string $cupRoundAlias
	 */
	public static function appendSpielCupSelectColumns(DbConnection $db, array &$columns, $cupNameAlias = 'cup_name', $cupRoundAlias = 'cup_round') {
		if (self::spielTableHasColumn($db, 'cup_id') && self::_matchListFromSelectableColumn($db, 'cup_id')) {
			// Korrelierte Subqueries: Cup-Name/-Runde ohne WSDCUP-Join im FROM (vermeidet fehlerhafte M.pokalname-Pfade).
			$columns['(SELECT `_cws_cn`.name FROM `cup` AS `_cws_cn` WHERE `_cws_cn`.id = M.cup_id LIMIT 1)'] = $cupNameAlias;
			if (self::spielTableHasColumn($db, 'cup_round_id') && self::_matchListFromSelectableColumn($db, 'cup_round_id')) {
				$columns['(SELECT `_cws_rn`.name FROM `cup_round` AS `_cws_rn` WHERE `_cws_rn`.id = M.cup_round_id LIMIT 1)'] = $cupRoundAlias;
			} elseif (self::spielTableHasColumn($db, 'pokalrunde') && self::_matchListFromSelectableColumn($db, 'pokalrunde')) {
				$columns['M.pokalrunde'] = $cupRoundAlias;
			} else {
				$columns["CONCAT('','')"] = $cupRoundAlias;
			}
			return;
		}
		if (self::spielTableHasColumn($db, 'pokalname') && self::_matchListFromSelectableColumn($db, 'pokalname')) {
			$columns['M.pokalname'] = $cupNameAlias;
			if (self::spielTableHasColumn($db, 'pokalrunde') && self::_matchListFromSelectableColumn($db, 'pokalrunde')) {
				$columns['M.pokalrunde'] = $cupRoundAlias;
			} else {
				$columns["CONCAT('','')"] = $cupRoundAlias;
			}
			return;
		}
		$columns["CONCAT('')"] = $cupNameAlias;
		$columns["CONCAT('','')"] = $cupRoundAlias;
	}

	/**
	 * Optional <code>cup_group</code> aus <code>pokalgruppe</code> oder Platzhalter.
	 *
	 * @param string $alias
	 */
	public static function appendSpielCupGroupColumn(DbConnection $db, array &$columns, $alias = 'cup_group') {
		if (self::spielTableHasColumn($db, 'pokalgruppe') && self::_matchListFromSelectableColumn($db, 'pokalgruppe')) {
			$columns['M.pokalgruppe'] = $alias;
		} else {
			$columns["CONCAT('','','')"] = $alias;
		}
	}

	/**
	 * Standard-FROM inkl. JOIN auf <code>cup</code>, falls nötig (Pokalname nicht in <code>spiel</code>).
	 */
	public static function getMatchListFromClauseWithSpielCupJoin(DbConnection $db) {
		$from = self::getMatchListFromClause();
		self::ensureSpielCupJoinOnFrom($db, $from);
		return $from;
	}

	/**
	 * Standard-JOINs für Profi-Spiele (Liste / Spielplan).
	 */
	public static function getMatchListFromClause() {
		$fromTable = 'spiel AS M';
		$fromTable .= ' INNER JOIN verein AS HOME ON M.home_verein = HOME.id';
		$fromTable .= ' INNER JOIN verein AS GUEST ON M.gast_verein = GUEST.id';
		$fromTable .= ' LEFT JOIN user AS HOMEUSER ON M.home_user_id = HOMEUSER.id';
		$fromTable .= ' LEFT JOIN user AS GUESTUSER ON M.gast_user_id = GUESTUSER.id';
		return $fromTable;
	}

	/**
	 * Nur Lesen: welche <code>spiel</code>-Spalten die Live-DB hat und welche Ausdrücke für Pokalname/-runde gebaut werden.
	 * Für Admin-Diagnose (z. B. „Unknown column m.pokalname“).
	 *
	 * @return array<string,mixed>
	 */
	public static function getSpielCupSchemaDiagnostics(DbConnection $db) {
		$dbName = '';
		try {
			$res = $db->executeQuery('SELECT DATABASE() AS `_dbn`');
			if ($res && method_exists($res, 'fetch_array')) {
				$row = $res->fetch_array(MYSQLI_ASSOC);
				if (is_array($row)) {
					$dbName = (string) ($row['_dbn'] ?? $row['_DBN'] ?? '');
				}
				if (method_exists($res, 'free')) {
					$res->free();
				}
			}
		} catch (Throwable $e) {
			$dbName = '';
		}

		$colsMap = self::getSpielTableColumnsLower($db);
		$allCols = array_keys((array) $colsMap);
		sort($allCols);

		$probeKeys = array('cup_id', 'cup_round_id', 'pokalname', 'pokalrunde', 'pokalgruppe');
		$probe = array();
		foreach ($probeKeys as $k) {
			$probe[$k] = self::spielTableHasColumn($db, $k);
		}

		$matchListSelectable = array();
		foreach ($probeKeys as $mk) {
			$matchListSelectable[$mk] = self::_matchListFromSelectableColumn($db, $mk);
		}

		$cupSelect = array();
		self::appendSpielCupSelectColumns($db, $cupSelect, 'cup_name', 'cup_round');
		$cupSelectRows = array();
		foreach ($cupSelect as $expr => $alias) {
			$cupSelectRows[] = array('expr' => (string) $expr, 'alias' => (string) $alias);
		}

		$grp = array();
		self::appendSpielCupGroupColumn($db, $grp, 'cup_group');
		$grpRows = array();
		foreach ($grp as $expr => $alias) {
			$grpRows[] = array('expr' => (string) $expr, 'alias' => (string) $alias);
		}

		$from = self::getMatchListFromClauseWithSpielCupJoin($db);

		$drySql = '';
		$dryOk = null;
		$dryErr = '';
		try {
			$testCols = array('M.id' => '_dry_id');
			self::appendSpielCupSelectColumns($db, $testCols, 'cup_name', 'cup_round');
			$parts = array();
			foreach ($testCols as $k => $v) {
				$safeAlias = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $v);
				$parts[] = $k . ' AS `' . str_replace('`', '``', $safeAlias) . '`';
			}
			$drySql = 'SELECT ' . implode(', ', $parts) . ' FROM ' . $from . ' WHERE 1=0 LIMIT 1';
			if ($db->connection instanceof mysqli) {
				$r = @$db->connection->query($drySql);
				if ($r) {
					$dryOk = true;
					if (method_exists($r, 'free')) {
						$r->free();
					}
				} else {
					$dryOk = false;
					$dryErr = (string) $db->connection->error;
				}
			}
		} catch (Throwable $e) {
			$dryOk = false;
			$dryErr = $e->getMessage();
		}

		return array(
			'database_name' => $dbName,
			'spiel_column_count' => count($allCols),
			'spiel_columns' => $allCols,
			'probe_flags' => $probe,
			'match_list_selectable' => $matchListSelectable,
			'appendSpielCupSelectColumns' => $cupSelectRows,
			'appendSpielCupGroupColumn' => $grpRows,
			'from_clause' => $from,
			'dry_run_sql' => $drySql,
			'dry_run_ok' => $dryOk,
			'dry_run_error' => $dryErr,
		);
	}

	private static function _convertLeagueType($dbValue) {
		switch ($dbValue) {
			case 'Ligaspiel':
				return 'league';
			case 'Pokalspiel':
				return 'cup';
			case 'Freundschaft':
				return 'friendly';
		}
	}
}
?>
