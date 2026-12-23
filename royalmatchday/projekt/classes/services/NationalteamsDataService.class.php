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
 * Data service for national teams data.
 */
class NationalteamsDataService {

	/**
	 * Creates a new unseen notification about any event which shall catch the user's attention.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB connection.
	 * @return int ID of national team managed by the current user, or NULL if user does not manage a national team.
	 */
	public static function getNationalTeamManagedByCurrentUser(WebSoccer $websoccer, DbConnection $db, $teamType = 'first') {
		$teamType = strtolower(trim((string) $teamType));
		$where = "user_id = %d AND (nationalteam = '1' OR team_type IN ('national','nationalteam','u19'))";
		$params = array((int) $websoccer->getUser()->id);
		$hasTeamType = self::hasVereinTeamTypeColumn($db);
		if ($hasTeamType) {
			if ($teamType === 'u19') {
				$where .= " AND team_type = 'u19'";
			} else {
				// Some installations store national teams with a dedicated team_type.
				// For "first" scope, accept any non-u19 variant.
				$where .= " AND (team_type IS NULL OR team_type = '' OR team_type = 'first' OR team_type = 'national' OR team_type = 'nationalteam')";
			}
		}
		$res = $db->querySelect("id","verein", $where, $params, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		if ($row && isset($row["id"])) {
			return (int) $row["id"];
		}
		// Fallback: if team_type values differ in legacy/custom setups, use any managed A-team national side.
		if ($teamType !== 'u19') {
			$res2 = $db->querySelect("id", "verein", "user_id = %d AND (nationalteam = '1' OR team_type IN ('national','nationalteam')) ORDER BY id ASC", array((int) $websoccer->getUser()->id), 1);
			$row2 = $res2 ? $res2->fetch_array() : null;
			if ($res2) { $res2->free(); }
			if ($row2 && isset($row2['id'])) {
				return (int) $row2['id'];
			}
		}

		// For U19, fallback to manager's A-team nation and auto-create/resolve U19 team.
		if ($teamType === 'u19') {
			$first = self::getNationalTeamManagedByCurrentUser($websoccer, $db, 'first');
			if ($first) {
				return self::getOrCreateRelatedNationalTeam($db, (int) $first, 'u19', (int) $websoccer->getUser()->id);
			}
		}

		return NULL;
	}

	public static function getOrCreateRelatedNationalTeam(DbConnection $db, $baseTeamId, $targetTeamType, $managerUserId = 0) {
		$baseTeamId = (int) $baseTeamId;
		$targetTeamType = strtolower(trim((string) $targetTeamType));
		if ($baseTeamId < 1 || ($targetTeamType !== 'u19')) {
			return 0;
		}
		$res = $db->querySelect('id,name,kurz,user_id,status', 'verein', "id = %d AND nationalteam = '1'", $baseTeamId, 1);
		$base = $res->fetch_array();
		$res->free();
		if (!$base) {
			return 0;
		}
		$code = trim((string) (isset($base['kurz']) ? $base['kurz'] : ''));
		$baseName = trim((string) (isset($base['name']) ? $base['name'] : ''));
		if (!strlen($code) && !strlen($baseName)) {
			return 0;
		}

		$whereU19 = "nationalteam = '1' AND (kurz = '%s' OR name = '%s')";
		if (self::hasVereinTeamTypeColumn($db)) {
			$whereU19 = "nationalteam = '1' AND team_type = 'u19' AND (kurz = '%s' OR name = '%s')";
		}
		$r2 = $db->querySelect('id,user_id', 'verein', $whereU19, array($code, $baseName . ' U19'), 1);
		$u19 = $r2->fetch_array();
		$r2->free();
		if ($u19) {
			$u19Id = (int) (isset($u19['id']) ? $u19['id'] : 0);
			if ($u19Id > 0 && (int) $managerUserId > 0 && (int) (isset($u19['user_id']) ? $u19['user_id'] : 0) < 1) {
				$db->queryUpdate(array('user_id' => (string) (int) $managerUserId), 'verein', 'id = %d', $u19Id);
			}
			return $u19Id;
		}

		$name = (strlen($baseName) ? $baseName : $code) . ' U19';
		$insert = array(
			'name' => $name,
			'kurz' => $code,
			'nationalteam' => '1',
			'status' => '1',
			'user_id' => ((int) $managerUserId > 0) ? (string) (int) $managerUserId : null,
			'liga_id' => null,
			'interimmanager' => '0',
			'finanz_budget' => '0',
			'strength' => '0'
		);
		if (self::hasVereinTeamTypeColumn($db)) {
			$insert['team_type'] = 'u19';
		}
		$db->queryInsert($insert, 'verein');
		return (int) $db->getLastInsertedId();
	}

	/**
	 * Provides players of specified national team, grouped by position.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $clubId ID of team.
	 * @param string $positionSort ASC|DESC
	 * @return array two dim array. first dim: Position name, second dim: List of players of this position.
	 */
	public static function getNationalPlayersOfTeamByPosition(WebSoccer $websoccer, DbConnection $db, $clubId, $positionSort = "ASC") {
		$columns = array(
				"P.id" => "id",
				"vorname" => "firstname",
				"nachname" => "lastname",
				"kunstname" => "pseudonym",
				"verletzt" => "matches_injured",
				"gesperrt_nationalteam" => "matches_blocked",
				"position" => "position",
				"position_main" => "position_main",
				"position_second" => "position_second",
				"position_third" => "position_third",
				"w_staerke" => "strength",
				"w_technik" => "strength_technique",
				"w_kondition" => "strength_stamina",
				"w_frische" => "strength_freshness",
				"w_zufriedenheit" => "strength_satisfaction",
				"transfermarkt" => "transfermarket",
				"nation" => "player_nationality",
				"picture" => "picture",
				"P.sa_tore" => "st_goals",
				"P.sa_assists" => "st_assists",
				"P.sa_spiele" => "st_matches",
				"P.sa_karten_gelb" => "st_cards_yellow",
				"P.sa_karten_gelb_rot" => "st_cards_yellow_red",
				"P.sa_karten_rot" => "st_cards_red",
				"marktwert" => "marketvalue",
				"P.note_schnitt" => "club_grade",
				"P.w_selbstvertrauen" => "confidence",
				"verein_id" => "team_id",
				"C.name" => "team_name",
				"L.name" => "league_name"
		);

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,CURDATE())';
		} else {
			$ageColumn = 'age';
		}
		$columns[$ageColumn] = 'age';

		$fromTable = "spieler AS P";
		$fromTable .= " INNER JOIN nationalplayer AS NP ON NP.player_id = P.id";
		$fromTable .= " LEFT JOIN verein AS C ON C.id = P.verein_id";
		$fromTable .= " LEFT JOIN liga AS L ON L.id = C.liga_id";
		$whereCondition = "P.status = 1 AND NP.team_id = %d ORDER BY position ". $positionSort . ", position_main ASC, nachname ASC, vorname ASC";
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $clubId, 50);

		$players = array();
		while ($player = $result->fetch_array()) {
			$player["position"] = PlayersDataService::_convertPosition($player["position"]);
			$player["player_nationality_filename"] = PlayersDataService::getFlagFilename($player["player_nationality"]);
			$player["marketvalue"] = PlayersDataService::getMarketValue($websoccer, $player, "");
			self::decorateCoachPlayer($player);
			$players[$player["position"]][] = $player;
		}
		$result->free();

		return $players;
	}

	/**
	 * Builds the decision data used by the national coach dashboard.
	 */
	public static function getCoachDashboard(WebSoccer $websoccer, DbConnection $db, $teamId, array $groupedPlayers, $maxSquad = 26) {
		$all = array();
		$counts = array('goaly' => 0, 'defense' => 0, 'midfield' => 0, 'striker' => 0);
		foreach ($groupedPlayers as $position => $rows) {
			$positionKey = self::normalizeCoachPositionKey($position);
			if (!isset($counts[$positionKey])) $counts[$positionKey] = 0;
			$counts[$positionKey] += count($rows);
			foreach ($rows as $row) $all[] = $row;
		}
		$total = count($all);
		$sumStrength = 0; $sumForm = 0; $sumFitness = 0;
		$injured = 0; $blocked = 0; $outOfForm = 0; $keepersWithoutPractice = 0;
		foreach ($all as $p) {
			$sumStrength += (int) $p['strength'];
			$sumForm += (int) $p['form'];
			$sumFitness += (int) $p['fitness'];
			if ((int) $p['matches_injured'] > 0) $injured++;
			if ((int) $p['matches_blocked'] > 0) $blocked++;
			if ((int) $p['form'] < 65) $outOfForm++;
			if (self::normalizeCoachPositionKey($p['position']) === 'goaly' && (int) $p['st_matches'] < 3) $keepersWithoutPractice++;
		}
		$top = array(
			'form' => self::topCoachPlayer($all, 'form'),
			'matches' => self::topCoachPlayer($all, 'st_matches'),
			'goals' => self::topCoachPlayer($all, 'st_goals'),
			'grade' => self::topCoachPlayer($all, 'club_grade', false)
		);
		return array(
			'total' => $total,
			'max' => (int) $maxSquad,
			'remaining' => max(0, (int) $maxSquad - $total),
			'counts' => $counts,
			'targets' => ((int) $maxSquad === 23)
				? array('goaly' => 3, 'defense' => 7, 'midfield' => 7, 'striker' => 6)
				: array('goaly' => 3, 'defense' => 8, 'midfield' => 8, 'striker' => 7),
			'avg_strength' => $total ? round($sumStrength / $total) : 0,
			'avg_form' => $total ? round($sumForm / $total) : 0,
			'avg_fitness' => $total ? round($sumFitness / $total) : 0,
			'injured' => $injured,
			'blocked' => $blocked,
			'out_of_form' => $outOfForm,
			'keepers_without_practice' => $keepersWithoutPractice,
			'top' => $top
		);
	}

	private static function normalizeCoachPositionKey($position) {
		$key = strtolower(trim((string) $position));
		$map = array(
			'torwart' => 'goaly', 'goalkeeper' => 'goaly', 'goaly' => 'goaly',
			'abwehr' => 'defense', 'defender' => 'defense', 'defense' => 'defense',
			'mittelfeld' => 'midfield', 'midfielder' => 'midfield', 'midfield' => 'midfield',
			'sturm' => 'striker', 'forward' => 'striker', 'striker' => 'striker'
		);
		return isset($map[$key]) ? $map[$key] : $key;
	}

	public static function findCoachCandidatesCount(WebSoccer $websoccer, DbConnection $db, $nationality, $teamId, array $filters, $ageMin = null, $ageMax = null) {
		$r = self::executeCoachCandidateQuery($db, 'COUNT(*) AS hits', 1, $nationality, $teamId, $filters, $ageMin, $ageMax);
		$row = $r->fetch_array();
		$r->free();
		return (int) (isset($row['hits']) ? $row['hits'] : 0);
	}

	public static function findCoachCandidates(WebSoccer $websoccer, DbConnection $db, $nationality, $teamId, array $filters, $startIndex, $limit, $ageMin = null, $ageMax = null) {
		$columns = array(
			'P.id' => 'id', 'P.vorname' => 'firstname', 'P.nachname' => 'lastname', 'P.kunstname' => 'pseudonym',
			'P.picture' => 'picture', 'P.position' => 'position', 'P.position_main' => 'position_main',
			'P.position_second' => 'position_second', 'P.position_third' => 'position_third',
			'P.w_staerke' => 'strength', 'P.w_technik' => 'strength_technique',
			'P.w_kondition' => 'strength_stamina', 'P.w_frische' => 'strength_freshness',
			'P.w_zufriedenheit' => 'strength_satisfaction', 'P.w_selbstvertrauen' => 'confidence',
			'P.verletzt' => 'matches_injured', 'P.gesperrt_nationalteam' => 'matches_blocked',
			'P.marktwert' => 'marketvalue_raw', 'P.note_schnitt' => 'club_grade',
			'P.sa_spiele' => 'st_matches', 'P.sa_tore' => 'st_goals', 'P.sa_assists' => 'st_assists',
			'P.sa_karten_gelb' => 'st_cards_yellow', 'P.sa_karten_rot' => 'st_cards_red',
			self::getAgeSqlExpression() => 'age', 'C.id' => 'team_id', 'C.name' => 'team_name', 'L.name' => 'league_name'
		);
		$r = self::executeCoachCandidateQuery($db, $columns, ((int) $startIndex) . ',' . ((int) $limit), $nationality, $teamId, $filters, $ageMin, $ageMax);
		$players = array();
		while ($player = $r->fetch_array()) {
			$player['position'] = PlayersDataService::_convertPosition($player['position']);
			$player['marketvalue'] = $player['marketvalue_raw'];
			$player['marketvalue'] = PlayersDataService::getMarketValue($websoccer, $player, '');
			self::decorateCoachPlayer($player);
			$players[] = $player;
		}
		$r->free();
		return $players;
	}

	private static function executeCoachCandidateQuery(DbConnection $db, $columns, $limit, $nationality, $teamId, array $filters, $ageMin, $ageMax) {
		$where = "P.status = 1 AND P.nation = '%s' AND P.id NOT IN (SELECT player_id FROM nationalplayer WHERE team_id = %d)";
		$params = array($nationality, (int) $teamId);
		$search = trim((string) (isset($filters['q']) ? $filters['q'] : ''));
		if (strlen($search)) {
			$where .= " AND (P.vorname LIKE '%%%s%%' OR P.nachname LIKE '%%%s%%' OR P.kunstname LIKE '%%%s%%' OR C.name LIKE '%%%s%%')";
			$params[] = $search; $params[] = $search; $params[] = $search; $params[] = $search;
		}
		if (!empty($filters['position'])) { $where .= " AND P.position = '%s'"; $params[] = $filters['position']; }
		if (!empty($filters['club'])) { $where .= " AND P.verein_id = %d"; $params[] = (int) $filters['club']; }
		if (!empty($filters['league'])) { $where .= " AND C.liga_id = %d"; $params[] = (int) $filters['league']; }
		if (isset($filters['strength_min']) && (int) $filters['strength_min'] > 0) { $where .= ' AND P.w_staerke >= %d'; $params[] = (int) $filters['strength_min']; }
		if (isset($filters['form_min']) && (int) $filters['form_min'] > 0) { $where .= ' AND P.w_frische >= %d'; $params[] = (int) $filters['form_min']; }
		if (isset($filters['injured']) && $filters['injured'] !== '') { $where .= ((string) $filters['injured'] === '1') ? ' AND P.verletzt > 0' : ' AND P.verletzt = 0'; }
		$ageSql = self::getAgeSqlExpression();
		if ($ageMin !== null) { $where .= ' AND (' . $ageSql . ') >= %d'; $params[] = (int) $ageMin; }
		if ($ageMax !== null) { $where .= ' AND (' . $ageSql . ') <= %d'; $params[] = (int) $ageMax; }
		$where .= ' ORDER BY (P.w_staerke * .42 + P.w_frische * .20 + P.w_kondition * .15 + P.w_zufriedenheit * .08 + P.w_selbstvertrauen * .08) DESC, P.w_staerke DESC';
		return $db->querySelect($columns, 'spieler AS P LEFT JOIN verein AS C ON C.id = P.verein_id LEFT JOIN liga AS L ON L.id = C.liga_id', $where, $params, $limit);
	}

	public static function getCoachFilterOptions(DbConnection $db, $nationality) {
		$clubs = array(); $leagues = array();
		$r = $db->querySelect('DISTINCT C.id,C.name,L.id AS league_id,L.name AS league_name', 'spieler AS P LEFT JOIN verein AS C ON C.id=P.verein_id LEFT JOIN liga AS L ON L.id=C.liga_id', "P.status=1 AND P.nation='%s' AND C.id IS NOT NULL ORDER BY C.name ASC", $nationality);
		while ($row = $r->fetch_array()) {
			$clubs[] = array('id' => (int) $row['id'], 'name' => $row['name']);
			if (!empty($row['league_id'])) $leagues[(int) $row['league_id']] = array('id' => (int) $row['league_id'], 'name' => $row['league_name']);
		}
		$r->free();
		return array('clubs' => $clubs, 'leagues' => array_values($leagues));
	}

	private static function decorateCoachPlayer(array &$player) {
		$player['fitness'] = max(0, min(100, (int) (isset($player['strength_stamina']) ? $player['strength_stamina'] : 0)));
		$player['form'] = max(0, min(100, (int) (isset($player['strength_freshness']) ? $player['strength_freshness'] : 0)));
		$player['morale'] = max(0, min(100, (int) (isset($player['strength_satisfaction']) ? $player['strength_satisfaction'] : 0)));
		$player['club_grade'] = round((float) (isset($player['club_grade']) ? $player['club_grade'] : 0), 2);
		$score = ((int) $player['strength'] * .42) + ($player['form'] * .20) + ($player['fitness'] * .15)
			+ ($player['morale'] * .08) + ((int) (isset($player['confidence']) ? $player['confidence'] : 50) * .08)
			+ min(7, (int) (isset($player['st_matches']) ? $player['st_matches'] : 0) / 5);
		if ((int) (isset($player['matches_injured']) ? $player['matches_injured'] : 0) > 0) $score -= 28;
		if ((int) (isset($player['matches_blocked']) ? $player['matches_blocked'] : 0) > 0) $score -= 12;
		$player['recommendation_score'] = max(0, min(100, round($score)));
		$player['recommendation_stars'] = max(1, min(5, (int) ceil($player['recommendation_score'] / 20)));
		$labels = array(1 => 'Keine Empfehlung', 2 => 'Nur Reserve', 3 => 'Alternative', 4 => 'Sollte nominiert werden', 5 => 'Unverzichtbar');
		$player['recommendation_label'] = $labels[$player['recommendation_stars']];
	}

	private static function topCoachPlayer(array $players, $key, $descending = true) {
		if (!count($players)) return array();
		usort($players, function($a, $b) use ($key, $descending) {
			$av = isset($a[$key]) ? (float) $a[$key] : 0; $bv = isset($b[$key]) ? (float) $b[$key] : 0;
			if ($key === 'club_grade') { if ($av <= 0) $av = 99; if ($bv <= 0) $bv = 99; }
			return $descending ? (($av < $bv) ? 1 : -1) : (($av > $bv) ? 1 : -1);
		});
		return $players[0];
	}

	/**
	 * Fills the remaining squad slots with a balanced selection according to
	 * the requested coach criterion.
	 */
	public static function batchNominatePlayers(WebSoccer $websoccer, DbConnection $db, $teamId, $mode, $isU19 = false) {
		$teamId = (int) $teamId;
		$allowedModes = array('strength', 'grade', 'marketvalue', 'recommendation');
		$mode = strtolower(trim((string) $mode));
		if ($teamId < 1 || !in_array($mode, $allowedModes, true)) return 0;

		$countryName = self::resolveNationalTeamCountryName($db, $teamId);
		if (!strlen($countryName)) return 0;
		$maxSquad = $isU19 ? 23 : 26;
		$targets = $isU19
			? array('Torwart' => 3, 'Abwehr' => 7, 'Mittelfeld' => 7, 'Sturm' => 6)
			: array('Torwart' => 3, 'Abwehr' => 8, 'Mittelfeld' => 8, 'Sturm' => 7);

		$currentIds = array();
		$currentCounts = array('Torwart' => 0, 'Abwehr' => 0, 'Mittelfeld' => 0, 'Sturm' => 0);
		$existing = $db->querySelect(
			'NP.player_id,P.position',
			'nationalplayer AS NP INNER JOIN spieler AS P ON P.id=NP.player_id',
			'NP.team_id = %d',
			$teamId,
			100
		);
		while ($row = $existing->fetch_array()) {
			$pid = (int) $row['player_id'];
			$currentIds[$pid] = true;
			$rawPosition = (string) $row['position'];
			$canonicalPosition = self::normalizeCoachPositionKey($rawPosition);
			$countPosition = array_search($canonicalPosition, array(
				'Torwart' => 'goaly',
				'Abwehr' => 'defense',
				'Mittelfeld' => 'midfield',
				'Sturm' => 'striker'
			), true);
			if ($countPosition !== false) $currentCounts[$countPosition]++;
		}
		$existing->free();
		$slots = $maxSquad - count($currentIds);
		if ($slots < 1) return 0;

		$orderBy = 'P.w_staerke DESC,P.w_technik DESC,P.w_frische DESC';
		if ($mode === 'grade') {
			$orderBy = 'CASE WHEN P.note_schnitt IS NULL OR P.note_schnitt <= 0 THEN 999 ELSE P.note_schnitt END ASC,P.w_staerke DESC';
		} elseif ($mode === 'marketvalue') {
			$orderBy = 'P.marktwert DESC,P.w_staerke DESC';
		} elseif ($mode === 'recommendation') {
			$orderBy = '(P.w_staerke*.42 + P.w_frische*.20 + P.w_kondition*.15 + P.w_zufriedenheit*.08 + P.w_selbstvertrauen*.08 + LEAST(7,P.sa_spiele/5)) DESC,P.w_staerke DESC';
		}
		$where = "P.status=1 AND P.nation='%s' AND P.verletzt=0 AND P.gesperrt_nationalteam=0 "
			. "AND P.id NOT IN (SELECT player_id FROM nationalplayer)";
		$params = array($countryName);
		if ($isU19) {
			$where .= ' AND (' . self::getAgeSqlExpression() . ') BETWEEN 16 AND 19';
		}
		$where .= ' ORDER BY ' . $orderBy;
		$candidateResult = $db->querySelect('P.id,P.position', 'spieler AS P', $where, $params, 2000);
		$candidates = array();
		while ($row = $candidateResult->fetch_array()) $candidates[] = $row;
		$candidateResult->free();

		$selected = array();
		foreach ($candidates as $candidate) {
			if (count($selected) >= $slots) break;
			$position = (string) $candidate['position'];
			if (!isset($targets[$position])) continue;
			$alreadySelected = isset($currentCounts[$position]) ? (int) $currentCounts[$position] : 0;
			foreach ($selected as $selectedCandidate) {
				if ((string) $selectedCandidate['position'] === $position) $alreadySelected++;
			}
			if ($alreadySelected < (int) $targets[$position]) {
				$selected[] = $candidate;
			}
		}
		if (count($selected) < $slots) {
			$selectedIds = array();
			foreach ($selected as $candidate) $selectedIds[(int) $candidate['id']] = true;
			foreach ($candidates as $candidate) {
				if (count($selected) >= $slots) break;
				$pid = (int) $candidate['id'];
				if ($pid > 0 && !isset($selectedIds[$pid])) {
					$selected[] = $candidate;
					$selectedIds[$pid] = true;
				}
			}
		}

		$added = 0;
		foreach ($selected as $candidate) {
			$pid = (int) $candidate['id'];
			if ($pid < 1) continue;
			$db->queryInsert(array('team_id' => (string) $teamId, 'player_id' => (string) $pid), 'nationalplayer');
			$added++;
		}
		return $added;
	}

	/**
	 * Count for players search.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param string $nationality Nationality as in DB.
	 * @param int $teamId ID of team.
	 * @param string $firstName first name.
	 * @param string $lastName surname or pseudonym.
	 * @param string $position position as in DB (Torwart|ABwehr|Mittelfeld|Sturm)
	 * @param string $mainPosition main position as in DB (T, LV, IV, ...)
	 * @return int number of found players.
	 */
	public static function findPlayersCount(WebSoccer $websoccer, DbConnection $db, $nationality, $teamId,
			$firstName, $lastName, $position, $mainPosition, $ageMin = null, $ageMax = null) {
		$columns = "COUNT(*) AS hits";

		$result = self::executeFindQuery($websoccer, $db, $columns, 1, $nationality, $teamId, $firstName, $lastName, $position, $mainPosition, $ageMin, $ageMax);
		$players = $result->fetch_array();
		$result->free();

		if (isset($players["hits"])) {
			return $players["hits"];
		}

		return 0;
	}

	/**
	 * Players search for national teams.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param string $nationality Nationality as in DB.
	 * @param int $teamId ID of team.
	 * @param string $firstName first name.
	 * @param string $lastName surname or pseudonym.
	 * @param string $position position as in DB (Torwart|ABwehr|Mittelfeld|Sturm)
	 * @param string $mainPosition main position as in DB (T, LV, IV, ...)
	 * @param int $startIndex fetch start index.
	 * @param int $entries_per_page number of entries per pae.
	 * @return array list of found players.
	 */
	public static function findPlayers(WebSoccer $websoccer, DbConnection $db, $nationality, $teamId,
			$firstName, $lastName, $position, $mainPosition, $startIndex, $entries_per_page, $ageMin = null, $ageMax = null, $orderBy = '') {

		$columns["P.id"] = "id";
		$columns["P.vorname"] = "firstname";
		$columns["P.nachname"] = "lastname";
		$columns["P.kunstname"] = "pseudonym";

		$columns["P.position"] = "position";
		$columns["P.position_main"] = "position_main";
		$columns["P.position_second"] = "position_second";

		$columns["P.w_staerke"] = "strength";
		$columns["P.w_technik"] = "strength_technique";
		$columns["P.w_kondition"] = "strength_stamina";
		$columns["P.w_frische"] = "strength_freshness";
		$columns["P.w_zufriedenheit"] = "strength_satisfaction";
		$columns[self::getAgeSqlExpression()] = "age";

		$columns["C.id"] = "team_id";
		$columns["C.name"] = "team_name";

		$limit = $startIndex .",". $entries_per_page;
		$result = self::executeFindQuery($websoccer, $db, $columns, $limit, $nationality, $teamId, $firstName, $lastName, $position, $mainPosition, $ageMin, $ageMax, $orderBy);

		$players = array();
		while ($player = $result->fetch_array()) {
			$player["position"] = PlayersDataService::_convertPosition($player["position"]);
			$players[] = $player;

		}
		$result->free();

		return $players;

	}

	private static function executeFindQuery(WebSoccer $websoccer, DbConnection $db, $columns, $limit,
			$nationality, $teamId, $firstName, $lastName, $position, $mainPosition, $ageMin = null, $ageMax = null, $orderBy = '') {
		$whereCondition = "P.status = 1 AND P.nation = '%s' AND P.verletzt = 0 AND P.id NOT IN (SELECT player_id FROM nationalplayer WHERE team_id = %d)";
		$parameters = array();
		$parameters[] = $nationality;
		$parameters[] = $teamId;

		$ageSql = self::getAgeSqlExpression();
		if ($ageMin !== null) {
			$whereCondition .= " AND (" . $ageSql . ") >= %d";
			$parameters[] = (int) $ageMin;
		}
		if ($ageMax !== null) {
			$whereCondition .= " AND (" . $ageSql . ") <= %d";
			$parameters[] = (int) $ageMax;
		}

		if ($firstName != null) {
			$firstName = ucfirst($firstName);
			$whereCondition .= " AND P.vorname LIKE '%s%%'";
			$parameters[] = $firstName;
		}

		if ($lastName != null) {
			$lastName = ucfirst($lastName);
			$whereCondition .= " AND (P.nachname LIKE '%s%%' OR P.kunstname LIKE '%s%%')";
			$parameters[] = $lastName;
			$parameters[] = $lastName;
		}

		if ($position != null) {
			$whereCondition .= " AND P.position = '%s'";
			$parameters[] = $position;
		}

		if ($mainPosition != null) {
			$whereCondition .= " AND (P.position_main = '%s' OR P.position_second = '%s')";
			$parameters[] = $mainPosition;
			$parameters[] = $mainPosition;
		}

		if (strlen(trim((string) $orderBy))) {
			$whereCondition .= " ORDER BY " . $orderBy;
		} else {
			$whereCondition .= " ORDER BY w_staerke DESC, w_technik DESC";
		}

		$fromTable = "spieler AS P";
		$fromTable .= " LEFT JOIN verein AS C ON C.id = P.verein_id";

		return $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
	}

	private static function getAgeSqlExpression() {
		if (getConfig('players_aging') == 'birthday' && self::hasSpielerGeburtstagColumn()) {
			return 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())';
		}
		return 'P.age';
	}

	private static function hasVereinTeamTypeColumn(DbConnection $db) {
		static $checked = null;
		if ($checked !== null) {
			return $checked;
		}
		$checked = false;
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'team_type'");
		if ($res && $res->num_rows > 0) {
			$checked = true;
		}
		if ($res) { $res->free(); }
		return $checked;
	}

	private static function hasSpielerGeburtstagColumn() {
		// Keep query layer simple for broad host compatibility; fallback to age if unsure.
		return false;
	}

	public static function countGoalkeepersInNationalTeam(DbConnection $db, $teamId) {
		$from = 'nationalplayer AS NP INNER JOIN spieler AS P ON P.id = NP.player_id';
		$r = $db->querySelect('COUNT(*) AS hits', $from, "NP.team_id = %d AND P.position = 'Torwart' AND P.status = 1", (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) (isset($row['hits']) ? $row['hits'] : 0);
	}

	public static function getU19SuggestionList(WebSoccer $websoccer, DbConnection $db, $nationality, $teamId, $mode, $limit = 20) {
		$limit = max(1, min(50, (int) $limit));
		$orderBy = 'P.w_staerke DESC, P.w_technik DESC';
		if ($mode === 'form') {
			$orderBy = 'P.w_frische DESC, P.w_kondition DESC, P.w_staerke DESC';
		} elseif ($mode === 'market') {
			$orderBy = 'P.marktwert DESC, P.w_staerke DESC';
		}
		return self::findPlayers($websoccer, $db, $nationality, $teamId, null, null, null, null, 0, $limit, 16, 19, $orderBy);
	}

	public static function resolveNationalTeamCountryName(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return '';
		}
		$r = $db->querySelect('name,kurz', 'verein', 'id = %d', $teamId, 1);
		$team = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if (!$team) {
			return '';
		}
		$name = trim((string) (isset($team['name']) ? $team['name'] : ''));
		$kurz = trim((string) (isset($team['kurz']) ? $team['kurz'] : ''));
		if (substr($name, -4) === ' U19') {
			$base = trim(substr($name, 0, -4));
			if (strlen($base)) {
				return $base;
			}
		}
		if (strlen($kurz)) {
			$r2 = $db->querySelect('name', 'verein', "nationalteam = '1' AND name NOT LIKE '%% U19' AND kurz = '%s' ORDER BY id ASC", $kurz, 1);
			$a = $r2 ? $r2->fetch_array() : null;
			if ($r2) { $r2->free(); }
			if ($a && !empty($a['name'])) {
				return (string) $a['name'];
			}
		}
		return $name;
	}

	/**
	 * Provides number of future matches in that the specified team is involved in.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team
	 * @return int number of next matches to play.
	 */
	public static function countNextMatches(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$columns = "COUNT(*) AS hits";
		$fromTable = "spiel";

		$result = $db->querySelect($columns, $fromTable, "(home_verein = %d OR gast_verein = %d) AND datum > %d", array($teamId, $teamId,getNowAsTimestamp()));
		$matches = $result->fetch_array();
		$result->free();

		if (isset($matches["hits"])) {
			return $matches["hits"];
		}

		return 0;
	}

	/**
	 * Provides next matches for specified team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team.
	 * @param int $startIndex fetch index start.
	 * @param int $eps entries per page.
	 * @return array list of found matches.
	 */
	public static function getNextMatches(WebSoccer $websoccer, DbConnection $db, $teamId, $startIndex, $eps) {
		$whereCondition = "(home_verein = %d OR gast_verein = %d) AND datum > %d ORDER BY datum ASC";
		return MatchesDataService::getMatchesByCondition($websoccer, $db, $whereCondition,
				array($teamId, $teamId,getNowAsTimestamp()), $startIndex . "," . $eps);
	}

	/**
	 * Provides number of simulates matches in that the specified team was involved in.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team
	 * @return int number of simulated matches.
	 */
	public static function countSimulatedMatches(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$columns = "COUNT(*) AS hits";
		$fromTable = "spiel";

		$result = $db->querySelect($columns, $fromTable, "(home_verein = %d OR gast_verein = %d) AND berechnet = '1'", array($teamId, $teamId));
		$matches = $result->fetch_array();
		$result->free();

		if (isset($matches["hits"])) {
			return $matches["hits"];
		}

		return 0;
	}

	/**
	 * Provides simulated matches of specified team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team.
	 * @param int $startIndex fetch index start.
	 * @param int $eps entries per page.
	 * @return array list of found matches.
	 */
	public static function getSimulatedMatches(WebSoccer $websoccer, DbConnection $db, $teamId, $startIndex, $eps) {
		$whereCondition = "(home_verein = %d OR gast_verein = %d) AND berechnet = '1' ORDER BY datum DESC";
		return MatchesDataService::getMatchesByCondition($websoccer, $db, $whereCondition,
				array($teamId, $teamId), $startIndex . "," . $eps);
	}
}
?>
