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
 * Data service for teams
 */
class TeamsDataService {

	/**
	 * ORDER BY für Ligatabellen auf `verein` (optional mit Tabellenalias, z. B. "C." oder "V.").
	 */
	public static function vereinLeagueStandingsOrderSql($tableAlias = '') {
		$p = strlen((string) $tableAlias) ? rtrim((string) $tableAlias, '.') . '.' : '';
		return $p . 'sa_punkte DESC, (' . $p . 'sa_tore - ' . $p . 'sa_gegentore) DESC, '
			. $p . 'sa_siege DESC, ' . $p . 'sa_unentschieden DESC, ' . $p . 'sa_tore DESC, ' . $p . 'name ASC';
	}

	/**
	 * Provides data about team with specified ID.
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @param int $teamId ID of requested team
	 * @return array team information as an assoc. array.
	 */
	public static function getTeamById(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$fromTable = self::_getFromPart($websoccer);

		// where
		$whereCondition = 'C.id = %d AND C.status = 1';
		$parameters = $teamId;

		// select
		$columns['C.id'] = 'team_id';
		$columns['C.bild'] = 'team_logo';
		$columns['C.name'] = 'team_name';
		$columns['C.kurz'] = 'team_short';
		$columns['C.strength'] = 'team_strength';
		$columns['C.finanz_budget'] = 'team_budget';
		$columns['C.min_target_rank'] = 'team_min_target_rank';
		$columns['C.nationalteam'] = 'is_nationalteam';
		$columns['C.is_reserve'] = 'is_reserve';
		$columns['C.captain_id'] = 'captain_id';
		$columns['C.interimmanager'] = 'interimmanager';

		$columns['C.history'] = 'team_history';

		if (self::hasClubColorColumns($db)) {
			$columns['C.color_primary'] = 'team_color_primary';
			$columns['C.color_secondary'] = 'team_color_secondary';
			$columns['C.colors_raw'] = 'team_colors_raw';
		}

		$columns['L.name'] = 'team_league_name';
		$columns['L.land'] = 'league_country';
		$columns['L.id'] = 'team_league_id';
		$columns['SPON.name'] = 'team_sponsor_name';
		$columns['SPON.bild'] = 'team_sponsor_picture';
		$columns['SPON.id'] = 'team_sponsor_id';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PU.nick ELSE U.nick END)'] = 'team_user_name';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PU.id ELSE U.id END)'] = 'team_user_id';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PU.email ELSE U.email END)'] = 'team_user_email';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PU.picture ELSE U.picture END)'] = 'team_user_picture';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PDEPUTY.nick ELSE DEPUTY.nick END)'] = 'team_deputyuser_name';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PDEPUTY.id ELSE DEPUTY.id END)'] = 'team_deputyuser_id';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PDEPUTY.email ELSE DEPUTY.email END)'] = 'team_deputyuser_email';
		$columns['(CASE WHEN C.is_reserve = 1 THEN PDEPUTY.picture ELSE DEPUTY.picture END)'] = 'team_deputyuser_picture';

		// statistic
		$columns['C.sa_tore'] = 'team_season_goals';
		$columns['C.sa_gegentore'] = 'team_season_againsts';
		$columns['C.sa_spiele'] = 'team_season_matches';
		$columns['C.sa_siege'] = 'team_season_wins';
		$columns['C.sa_niederlagen'] = 'team_season_losses';
		$columns['C.sa_unentschieden'] = 'team_season_draws';
		$columns['C.sa_punkte'] = 'team_season_score';

		$columns['C.st_tore'] = 'team_total_goals';
		$columns['C.st_gegentore'] = 'team_total_againsts';
		$columns['C.st_spiele'] = 'team_total_matches';
		$columns['C.st_siege'] = 'team_total_wins';
		$columns['C.st_niederlagen'] = 'team_total_losses';
		$columns['C.st_unentschieden'] = 'team_total_draws';
		$columns['C.st_punkte'] = 'team_total_score';

		$teaminfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$team = (isset($teaminfos[0])) ? $teaminfos[0] : array();

		if (isset($team['team_user_email'])) {
			$team['user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $team['team_user_picture'], $team['team_user_email'], 20);
		}

		if (isset($team['team_deputyuser_email'])) {
			$team['deputyuser_picture'] = UsersDataService::getUserProfilePicture($websoccer, $team['team_deputyuser_picture'], $team['team_deputyuser_email'], 20);
		}

		return $team;
	}

	/**
	 * Provides name, budget, user ID (without name), league name and league id of team with specified ID.
	 * Query is cached.
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @param int $teamId ID of requested team.
	 * @return array data about requested team as assoc. array. If not found, then empty array. If no team ID provided, then NULL.
	 */
	public static function getTeamSummaryById(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!$teamId) {
			return NULL;
		}
		$fromTable = 'verein AS C';
		$fromTable .= ' LEFT JOIN verein AS PC ON PC.id = C.parent_club_id';
		$fromTable .= ' LEFT JOIN liga AS L ON C.liga_id = L.id';

		// where
		$whereCondition = 'C.status = 1 AND C.id = %d';
		$parameters = $teamId;

		// select
		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';
		$columns['C.finanz_budget'] = 'team_budget';
		$columns['C.bild'] = 'team_picture';

		$columns['(CASE WHEN C.is_reserve = 1 THEN COALESCE(PC.user_id, C.user_id) ELSE C.user_id END)'] = 'user_id';

		$columns['L.name'] = 'team_league_name';
		$columns['L.id'] = 'team_league_id';

		$teaminfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$team = (isset($teaminfos[0])) ? $teaminfos[0] : array();

		return $team;
	}

	/**
	 * Provides clubs in order of league table criteria.
	 * Additionally updates league history at first time of user session.
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @param int $leagueId league ID
	 * @return array array of teams, ordered by table criteria.
	 */
	public static function getTeamsOfLeagueOrderedByTableCriteria(WebSoccer $websoccer, DbConnection $db, $leagueId) {

		// get current season
		$result = $db->querySelect('id','saison',
				'liga_id = %d AND beendet = \'0\' ORDER BY name DESC', $leagueId, 1);
		$season = $result->fetch_array();
		$result->free();

		$fromTable = 'verein AS C';
		$fromTable .= ' LEFT JOIN user AS U ON C.user_id = U.id';
		$fromTable .= ' LEFT JOIN leaguehistory AS PREVDAY ON (PREVDAY.team_id = C.id AND PREVDAY.matchday = (C.sa_spiele - 1)';
		if ($season) {
			$fromTable .= ' AND PREVDAY.season_id = ' . $season['id'];
		}
		$fromTable .= ')';

		$columns = array();
		$columns['C.id'] = 'id';
		$columns['C.name'] = 'name';
		$columns['C.sa_punkte'] = 'score';
		$columns['C.sa_tore'] = 'goals';
		$columns['C.sa_gegentore'] = 'goals_received';
		$columns['(C.sa_tore - C.sa_gegentore)'] = 'goals_diff';
		$columns['C.sa_siege'] = 'wins';
		$columns['C.sa_niederlagen'] = 'defeats';
		$columns['C.sa_unentschieden'] = 'draws';
		$columns['C.sa_spiele'] = 'matches';

		$columns['C.bild'] = 'picture';

		$columns['U.id'] = 'user_id';
		$columns['U.nick'] = 'user_name';
		$columns['U.email'] = 'user_email';
		$columns['U.picture'] = 'user_picture';

		$columns['PREVDAY.rank'] = 'previous_rank';

		// order by
		$whereCondition = 'C.liga_id = %d AND C.status = \'1\' ORDER BY ' . self::vereinLeagueStandingsOrderSql('C');
		$parameters = $leagueId;

		$teams = array();

		// shall update league history? DO this only every 10 minutes
		$now = getNowAsTimestamp();
		$updateHistory = FALSE;
		if ($season && (!isset($_SESSION['leaguehist']) || $_SESSION['leaguehist'] < ($now - 600))) {
			$_SESSION['leaguehist'] = $now;
			$updateHistory = TRUE;

			$queryTemplate = 'REPLACE INTO leaguehistory ';
			$queryTemplate .= '(team_id, season_id, user_id, matchday, `rank`) ';
			$queryTemplate .= 'VALUES (%d, ' . $season['id'] . ', %s, %d, %d);';
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$rank = 0;
		while ($team = $result->fetch_array()) {
			$rank++;
			$team['user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $team['user_picture'], $team['user_email'], 20);
			$teams[] = $team;

			// update history
			if ($updateHistory && $team['matches']) {
				$userId = ($team['user_id']) ? $team['user_id'] : 'DEFAULT';
				$query = sprintf($queryTemplate, $team['id'], $userId, $team['matches'], $rank);
				$db->executeQuery($query);
			}
		}
		$result->free();

		return $teams;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @param int $seasonId season ID
	 * @param string $type table type: null|home|guest
	 * @return array array of teams, ordered by table criteria.
	 */
	public static function getTeamsOfSeasonOrderedByTableCriteria(WebSoccer $websoccer, DbConnection $db, $seasonId, $type) {
		$fromTable = 'team_league_statistics AS S';
		$fromTable .= ' INNER JOIN verein AS C ON C.id = S.team_id';
		$fromTable .= ' LEFT JOIN user AS U ON C.user_id = U.id';

		$whereCondition = 'S.season_id = %d';
		$parameters = $seasonId;

		$columns['C.id'] = 'id';
		$columns['C.name'] = 'name';
		$columns['C.bild'] = 'picture';

		$fieldPrefix = 'total';
		if ($type == 'home') {
			$fieldPrefix = 'home';
		} else if ($type == 'guest') {
			$fieldPrefix = 'guest';
		}

		$columns['S.' . $fieldPrefix . '_points'] = 'score';
		$columns['S.' . $fieldPrefix . '_goals'] = 'goals';
		$columns['S.' . $fieldPrefix . '_goalsreceived'] = 'goals_received';
		$columns['S.' . $fieldPrefix . '_goalsdiff'] = 'goals_diff';
		$columns['S.' . $fieldPrefix . '_wins'] = 'wins';
		$columns['S.' . $fieldPrefix . '_draws'] = 'draws';
		$columns['S.' . $fieldPrefix . '_losses'] = 'defeats';
		$columns['(S.' . $fieldPrefix . '_wins + S.' . $fieldPrefix . '_draws + S.' . $fieldPrefix . '_losses)'] = 'matches';

		$columns['U.id'] = 'user_id';
		$columns['U.nick'] = 'user_name';
		$columns['U.email'] = 'user_email';
		$columns['U.picture'] = 'user_picture';

		$teams = array();

		$whereCondition .= ' ORDER BY score DESC, goals_diff DESC, wins DESC, draws DESC, goals DESC, name ASC';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		while ($team = $result->fetch_array()) {
			$team['user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $team['user_picture'], $team['user_email'], 20);
			$teams[] = $team;
		}
		$result->free();

		return $teams;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @param int $leagueId league id
	 * @param string $type table type: null|home|guest
	 * @return array array of teams, ordered by table criteria.
	 */
	public static function getTeamsOfLeagueOrderedByAlltimeTableCriteria(WebSoccer $websoccer, DbConnection $db, $leagueId, $type = null) {
		$fromTable = 'team_league_statistics AS S';
		$fromTable .= ' INNER JOIN verein AS C ON C.id = S.team_id';
		$fromTable .= ' INNER JOIN saison AS SEASON ON SEASON.id = S.season_id';
		$fromTable .= ' LEFT JOIN user AS U ON C.user_id = U.id';

		$whereCondition = 'SEASON.liga_id = %d';
		$parameters = $leagueId;

		$columns['C.id'] = 'id';
		$columns['C.name'] = 'name';
		$columns['C.bild'] = 'picture';

		$fieldPrefix = 'total';
		if ($type == 'home') {
			$fieldPrefix = 'home';
		} else if ($type == 'guest') {
			$fieldPrefix = 'guest';
		}

		$columns['SUM(S.' . $fieldPrefix . '_points)'] = 'score';
		$columns['SUM(S.' . $fieldPrefix . '_goals)'] = 'goals';
		$columns['SUM(S.' . $fieldPrefix . '_goalsreceived)'] = 'goals_received';
		$columns['SUM(S.' . $fieldPrefix . '_goalsdiff)'] = 'goals_diff';
		$columns['SUM(S.' . $fieldPrefix . '_wins)'] = 'wins';
		$columns['SUM(S.' . $fieldPrefix . '_draws)'] = 'draws';
		$columns['SUM(S.' . $fieldPrefix . '_losses)'] = 'defeats';
		$columns['SUM((S.' . $fieldPrefix . '_wins + S.' . $fieldPrefix . '_draws + S.' . $fieldPrefix . '_losses))'] = 'matches';

		$columns['U.id'] = 'user_id';
		$columns['U.nick'] = 'user_name';
		$columns['U.email'] = 'user_email';
		$columns['U.picture'] = 'user_picture';

		$teams = array();

		$whereCondition .= ' GROUP BY C.id ORDER BY score DESC, goals_diff DESC, wins DESC, draws DESC, goals DESC, name ASC';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		while ($team = $result->fetch_array()) {
			$team['user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $team['user_picture'], $team['user_email'], 20);
			$teams[] = $team;
		}
		$result->free();

		return $teams;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @param int $teamId ID of team of which the table rank shall be determined.
	 * @return number team's current table position (rank). 0 if no matches have been played yet.
	 */
	public static function getTableRankOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$subQuery = '(SELECT COUNT(*) FROM verein AS T2 WHERE'
                . ' T2.liga_id = T1.liga_id'
				. ' AND (T2.sa_punkte > T1.sa_punkte'
				. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) > (T1.sa_tore - T1.sa_gegentore)'
				. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege > T1.sa_siege'
				. ' OR T2.sa_punkte = T1.sa_punkte AND (T2.sa_tore - T2.sa_gegentore) = (T1.sa_tore - T1.sa_gegentore) AND T2.sa_siege = T1.sa_siege AND T2.sa_tore > T1.sa_tore))';

		$columns = $subQuery . ' + 1 AS RNK';
		$fromTable = 'verein AS T1';
		$whereCondition = 'T1.id = %d';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $teamId);
		$teamRank = $result->fetch_array();
		$result->free();

		if ($teamRank) {
			return (int) $teamRank['RNK'];
		}

		return 0;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application Context
	 * @param DbConnection $db DB connection
	 * @return array array of teams which do not have a manager or only an interims manager assigned.
	 */
	public static function getTeamsWithoutUser(WebSoccer $websoccer, DbConnection $db, ?int $limit = 300, bool $includeStadiumPicture = false) {
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($db);
		}
		$fromTable = 'verein AS C';
		$fromTable .= ' INNER JOIN liga AS L ON C.liga_id = L.id';
		$fromTable .= ' LEFT JOIN stadion AS S ON C.stadion_id = S.id';

		$whereCondition = 'nationalteam != \'1\' AND C.is_reserve != 1 AND (C.user_id = 0 OR C.user_id IS NULL OR C.interimmanager = \'1\') AND C.status = 1';
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($websoccer)) {
			$whereCondition .= ' AND ' . LeagueVisibilityService::publicLeagueWhere('L');
		}

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';
		$columns['C.finanz_budget'] = 'team_budget';
		$columns['C.bild'] = 'team_picture';
		$columns['C.strength'] = 'team_strength';
		$columns['C.st_spiele'] = 'team_total_matches';
		$columns['L.id'] = 'league_id';
		$columns['L.name'] = 'league_name';
		$columns['L.land'] = 'league_country';
		$columns['L.logo'] = 'league_logo';
		$columns['S.p_steh'] = 'stadium_p_steh';
		$columns['S.p_sitz'] = 'stadium_p_sitz';
		$columns['S.p_haupt_steh'] = 'stadium_p_haupt_steh';
		$columns['S.p_haupt_sitz'] = 'stadium_p_haupt_sitz';
		$columns['S.p_vip'] = 'stadium_p_vip';
		$columns['(SELECT COALESCE(SUM(P.marktwert),0) FROM spieler AS P WHERE P.verein_id = C.id AND P.status = 1)'] = 'squad_marketvalue';
		$columns['(SELECT COUNT(*) FROM spieler AS P2 WHERE P2.verein_id = C.id AND P2.status = 1)'] = 'squad_players';
		$columns['(SELECT COALESCE(AVG(TIMESTAMPDIFF(YEAR,P3.geburtstag,CURDATE())),0) FROM spieler AS P3 WHERE P3.verein_id = C.id AND P3.status = 1)'] = 'squad_avg_age';

		// order by
		$whereCondition .= ' ORDER BY league_country ASC, league_name ASC, team_name ASC';

		$teams = array();

		if ($includeStadiumPicture) $columns['S.picture'] = 'stadium_picture';
		$result = $db->querySelect($columns, $fromTable, $whereCondition, array(), $limit);
		while ($team = $result->fetch_array()) {
			$teams[$team['league_country']][] = $team;
		}
		$result->free();

		return $teams;
	}

	/**
	 * @return array list of national teams without manager, grouped by continental federation code (e.g. UEFA).
	 */
	public static function getNationalTeamsWithoutUser(WebSoccer $websoccer, DbConnection $db) {
		$from = "verein AS C";
		$from .= " LEFT JOIN federation_country AS FC ON UPPER(TRIM(FC.country_code)) = UPPER(TRIM(C.kurz))";
		$from .= " LEFT JOIN federation AS F ON F.id = FC.continental_federation_id";

		$where = "C.nationalteam = '1' AND (C.user_id = 0 OR C.user_id IS NULL OR C.interimmanager = '1') AND C.status = 1";
		$where .= " ORDER BY COALESCE(F.code,'ZZZ') ASC, C.name ASC";

		$cols = array();
		$cols['C.id'] = 'team_id';
		$cols['C.name'] = 'team_name';
		$cols['C.kurz'] = 'country_code';
		$cols['COALESCE(F.code,\'INT\')'] = 'continental_code';
		$cols['COALESCE(F.name,\'International\')'] = 'continental_name';

		$out = array();
		$res = $db->querySelect($cols, $from, $where, array(), 500);
		while ($row = $res->fetch_array()) {
			$name = strtoupper(trim((string) ($row['team_name'] ?? '')));
			$isU19 = (strpos($name, 'U19') !== false);
			// U19-Nationalteams werden automatisch zusammen mit dem A-Team zugewiesen.
			// Deshalb niemals als separat übernehmbares "freies Team" anzeigen.
			if ($isU19) {
				continue;
			}
			$key = (string) ($row['continental_code'] ?? 'INT');
			$out[$key][] = $row;
		}
		$res->free();
		return $out;
	}

	/**
	 * Provide total number of teams which do not have a manager at the moment.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @return int total number of teams without manager.
	 */
	public static function countTeamsWithoutManager(WebSoccer $websoccer, DbConnection $db) {
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($db);
		}
		$fromTable = 'verein AS C INNER JOIN liga AS L ON C.liga_id = L.id';
		$whereCondition = '(C.user_id = 0 OR C.user_id IS NULL) AND C.status = 1 AND C.is_reserve != 1';
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($websoccer)) {
			$whereCondition .= ' AND ' . LeagueVisibilityService::publicLeagueWhere('L');
		}
		$result = $db->querySelect('COUNT(*) AS hits', $fromTable, $whereCondition);
		$teams = $result->fetch_array();
		$result->free();

		if (isset($teams['hits'])) {
			return $teams['hits'];
		}

		return 0;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application context
	 * @param DbConnection $db DB connection
	 * @param string $query complete club name or part of it.
	 * @return array list of matching club names.
	 */
	public static function findTeamNames(WebSoccer $websoccer, DbConnection $db, $query) {
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($db);
		}
		$columns = 'C.name';
		$fromTable = 'verein AS C INNER JOIN liga AS L ON C.liga_id = L.id';
		$whereCondition = 'UPPER(C.name) LIKE \'%s%%\' AND C.status = 1 AND C.is_reserve != 1';
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($websoccer)) {
			$whereCondition .= ' AND ' . LeagueVisibilityService::publicLeagueWhere('L');
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, strtoupper($query), 10);

		$teams = array();
		while($team = $result->fetch_array()) {
			$teams[] = $team['name'];
		}
		$result->free();

		return $teams;
	}

	/**
	 * Provides number of players in team of specified ID. Only counts players who are not on transfer market and not marked as borrowable.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB connection.
	 * @param int $clubId club ID.
	 * @return int number of players playing for specified team.
	 */
	public static function getTeamSize(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$columns = 'COUNT(*) AS number';

		$fromTable = 'spieler';
		$whereCondition = 'verein_id = %d AND status = \'1\' AND transfermarkt != \'1\' AND lending_fee = 0';
		$parameters = $clubId;

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$players = $result->fetch_array();
		$result->free();

		return ($players['number']) ? $players['number'] : 0;
	}

	/**
	 * Provides the sum of all wages of players who belong the the specified team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $clubId ID of team
	 * @return int sum of all wages. 0 if team has no players or team ID is invalid.
	 */
	public static function getTotalPlayersSalariesOfTeam(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$columns = 'SUM(vertrag_gehalt) AS salary';

		$fromTable = 'spieler';
		$whereCondition = 'verein_id = %d AND status = \'1\'';
		$parameters = $clubId;

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$players = $result->fetch_array();
		$result->free();

		return ($players['salary']) ? $players['salary'] : 0;
	}

	/**
	 * Provides ID of selected team captain of specified team.
	 * NOTE: Does not check whether player is still member of the team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB Connection.
	 * @param int $clubId team id.
	 * @return int ID of team captain. 0 if no captain available.
	 */
	public static function getTeamCaptainIdOfTeam(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$result = $db->querySelect('captain_id','verein', 'id = %d', $clubId);
		$team = $result->fetch_array();
		$result->free();

		return (isset($team['captain_id'])) ? $team['captain_id'] : 0;
	}

	/**
	 * Check if team has enough budget to pay the secified salary.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB Connection.
	 * @param I18n $i18n I18n.
	 * @param int $clubId team id.
	 * @param int $salary Salary which the user whishes to offer.
	 * @throws Exception if budget is not enough. Exception contains translated message.
	 */
	public static function validateWhetherTeamHasEnoughBudgetForSalaryBid(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $clubId, $salary) {

		// get salary sum of all players
		$result = $db->querySelect('SUM(vertrag_gehalt) AS salary_sum', 'spieler', "verein_id = %d", $clubId);
		$players = $result->fetch_array();
		$result->free();

		// check if team can afford at least X matches
		$minBudget = ($players['salary_sum'] + $salary) * 2;
		$team = self::getTeamSummaryById($websoccer, $db, $clubId);
		if ($team['team_budget'] < $minBudget) {
			throw new Exception(getMessage("extend-contract_cannot_afford_offer"));
		}
	}

	private static $_clubColorColumnsAvailable = null;

	/**
	 * @param DbConnection $db
	 * @return bool
	 */
	public static function hasClubColorColumns(DbConnection $db) {
		if (self::$_clubColorColumnsAvailable !== null) {
			return (bool) self::$_clubColorColumnsAvailable;
		}
		$ok = false;
		try {
			$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'color_primary'");
			$ok = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
		} catch (Throwable $e) {
			$ok = false;
		}
		self::$_clubColorColumnsAvailable = $ok;
		return $ok;
	}

	/**
	 * Hex-Farbe für CSS (nur #rgb / #rrggbb).
	 *
	 * @param mixed $raw
	 * @return string
	 */
	public static function sanitizeClubColorForCss($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		if ($raw[0] !== '#') {
			if (preg_match('/^([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $raw)) {
				$raw = '#' . $raw;
			}
		}
		if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $raw)) {
			return strtolower($raw);
		}
		if (preg_match('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![0-9a-fA-F])/', $raw, $m)) {
			return strtolower('#' . $m[1]);
		}
		return '';
	}

	/**
	 * Vereinsfarben aus Admin/DB für UI-Theming.
	 *
	 * @param array $team Zeile mit team_color_primary, team_color_secondary, team_colors_raw
	 * @return array{has_brand:bool,primary:string,secondary:string,primary_rgb:string,secondary_rgb:string}
	 */
	public static function resolveClubTheme(array $team) {
		$primary = self::sanitizeClubColorForCss($team['team_color_primary'] ?? '');
		$secondary = self::sanitizeClubColorForCss($team['team_color_secondary'] ?? '');

		if ($primary === '' || $secondary === '') {
			$hexList = array();
			$raw = (string) ($team['team_colors_raw'] ?? '');
			if (preg_match_all('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![0-9a-fA-F])/', $raw, $matches)) {
				foreach ($matches[0] as $hit) {
					$c = self::sanitizeClubColorForCss($hit);
					if ($c !== '' && !in_array($c, $hexList, true)) {
						$hexList[] = $c;
					}
				}
			}
			if ($primary === '' && isset($hexList[0])) {
				$primary = $hexList[0];
			}
			if ($secondary === '' && isset($hexList[1])) {
				$secondary = $hexList[1];
			}
		}

		if ($primary !== '' && $secondary === '') {
			$secondary = $primary;
		}

		$primaryRgb = self::hexColorToRgbCsv($primary);
		$secondaryRgb = self::hexColorToRgbCsv($secondary);

		return array(
			'has_brand' => ($primary !== ''),
			'primary' => $primary,
			'secondary' => $secondary,
			'primary_rgb' => $primaryRgb,
			'secondary_rgb' => $secondaryRgb,
		);
	}

	/**
	 * @param string $hex
	 * @return string "r,g,b" oder leer
	 */
	public static function hexColorToRgbCsv($hex) {
		$hex = ltrim(self::sanitizeClubColorForCss($hex), '#');
		if (strlen($hex) === 3) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
			return '';
		}
		return hexdec(substr($hex, 0, 2)) . ',' . hexdec(substr($hex, 2, 2)) . ',' . hexdec(substr($hex, 4, 2));
	}

	private static function _getFromPart(WebSoccer $websoccer) {
		$fromTable = 'verein AS C';
		$fromTable .= ' LEFT JOIN verein AS PC ON PC.id = C.parent_club_id';
		$fromTable .= ' LEFT JOIN liga AS L ON C.liga_id = L.id';
		$fromTable .= ' LEFT JOIN sponsor AS SPON ON C.sponsor_id = SPON.id';
		$fromTable .= ' LEFT JOIN user AS U ON C.user_id = U.id';
		$fromTable .= ' LEFT JOIN user AS DEPUTY ON C.user_id_actual = DEPUTY.id';
		$fromTable .= ' LEFT JOIN user AS PU ON PC.user_id = PU.id';
		$fromTable .= ' LEFT JOIN user AS PDEPUTY ON PC.user_id_actual = PDEPUTY.id';
		return $fromTable;
	}

}
?>
