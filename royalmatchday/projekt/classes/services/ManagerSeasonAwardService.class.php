<?php

/**
 * Automatic manager season awards (Phase 3b).
 */
class ManagerSeasonAwardService {
	const T_AWARD = 'manager_season_award';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return class_exists('ManagerActivityService') && ManagerActivityService::isEnabled()
			&& (int) getConfig('manager_season_award_enabled', 1) === 1;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_AWARD . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`season_id` INT(10) UNSIGNED NOT NULL,
				`league_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`award_key` VARCHAR(32) NOT NULL,
				`user_id` INT(10) UNSIGNED NOT NULL,
				`team_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`stat_line` VARCHAR(255) NOT NULL DEFAULT '',
				`legacy_bonus` SMALLINT(6) NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_season_award` (`season_id`,`league_id`,`award_key`),
				KEY `idx_user` (`user_id`),
				KEY `idx_season` (`season_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function getAwardKeys() {
		return array('most_active', 'champion', 'best_win_rate');
	}

	/**
	 * @return int Total legacy bonus from season awards (lifetime).
	 */
	public static function sumLegacyBonusForUser(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		if ($userId < 1) {
			return 0;
		}
		$res = $db->querySelect('COALESCE(SUM(legacy_bonus),0) AS s', self::T_AWARD, 'user_id = %d', $userId);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return (int) ($row['s'] ?? 0);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getRecentAwards(DbConnection $db, I18n $i18n, $limit = 40) {
		self::ensureSchema($db);
		$limit = max(1, min(100, (int) $limit));
		$rows = array();
		$sql = 'SELECT A.*, S.name AS season_name, L.name AS league_name, U.nick, V.name AS team_name'
			. ' FROM `' . self::T_AWARD . '` AS A'
			. ' INNER JOIN `saison` AS S ON S.id = A.season_id'
			. ' LEFT JOIN `liga` AS L ON L.id = A.league_id'
			. ' INNER JOIN `user` AS U ON U.id = A.user_id'
			. ' LEFT JOIN `verein` AS V ON V.id = A.team_id'
			. ' ORDER BY A.created_at DESC, A.id DESC LIMIT ' . $limit;
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$row['award_label'] = $i18n->getMessage('manager_award_' . ($row['award_key'] ?? ''));
				$rows[] = $row;
			}
			$r->free();
		}
		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getUserAwards(DbConnection $db, I18n $i18n, $userId, $limit = 30) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		if ($userId < 1) {
			return array();
		}
		$limit = max(1, min(50, (int) $limit));
		$rows = array();
		$sql = 'SELECT A.*, S.name AS season_name, L.name AS league_name, V.name AS team_name'
			. ' FROM `' . self::T_AWARD . '` AS A'
			. ' INNER JOIN `saison` AS S ON S.id = A.season_id'
			. ' LEFT JOIN `liga` AS L ON L.id = A.league_id'
			. ' LEFT JOIN `verein` AS V ON V.id = A.team_id'
			. ' WHERE A.user_id = ' . $userId
			. ' ORDER BY A.created_at DESC LIMIT ' . $limit;
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$row['award_label'] = $i18n->getMessage('manager_award_' . ($row['award_key'] ?? ''));
				$rows[] = $row;
			}
			$r->free();
		}
		return $rows;
	}

	/**
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function getSeasonsWithAwards(DbConnection $db, $limit = 12) {
		self::ensureSchema($db);
		$limit = max(1, min(30, (int) $limit));
		$rows = array();
		$sql = 'SELECT DISTINCT A.season_id AS id, S.name AS name'
			. ' FROM `' . self::T_AWARD . '` AS A'
			. ' INNER JOIN `saison` AS S ON S.id = A.season_id'
			. ' ORDER BY A.season_id DESC LIMIT ' . $limit;
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$rows[] = array('id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? ''));
			}
			$r->free();
		}
		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getAwardsForSeason(DbConnection $db, I18n $i18n, $seasonId, $leagueId = 0) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1) {
			return array();
		}
		$where = 'A.season_id = ' . $seasonId;
		if ($leagueId > 0) {
			$where .= ' AND A.league_id = ' . $leagueId;
		}
		$rows = array();
		$sql = 'SELECT A.*, U.nick, V.name AS team_name, L.name AS league_name'
			. ' FROM `' . self::T_AWARD . '` AS A'
			. ' INNER JOIN `user` AS U ON U.id = A.user_id'
			. ' LEFT JOIN `verein` AS V ON V.id = A.team_id'
			. ' LEFT JOIN `liga` AS L ON L.id = A.league_id'
			. ' WHERE ' . $where
			. ' ORDER BY A.league_id ASC, A.award_key ASC';
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$row['award_label'] = $i18n->getMessage('manager_award_' . ($row['award_key'] ?? ''));
				$rows[] = $row;
			}
			$r->free();
		}
		return $rows;
	}

	public static function processLeagueSeasonEnd(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		if (class_exists('ManagerActivityService')) {
			ManagerActivityService::ensureSchema($db);
		}
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1 || $leagueId < 1) {
			return;
		}

		self::deleteAutoAwards($db, $seasonId, $leagueId);
		$range = self::getSeasonMatchTimeRange($db, $seasonId);
		$now = (int) getNowAsTimestamp();

		$winners = array();
		$active = self::computeMostActive($db, $range);
		if ($active) {
			$winners['most_active'] = $active;
		}
		$champ = self::computeChampion($db, $seasonId, $leagueId);
		if ($champ) {
			$winners['champion'] = $champ;
		}
		$wr = self::computeBestWinRate($db, $seasonId, $leagueId);
		if ($wr) {
			$winners['best_win_rate'] = $wr;
		}

		foreach ($winners as $key => $w) {
			$bonus = (int) getConfig('manager_season_award_legacy_' . $key, self::defaultLegacyBonus($key));
			self::storeAward($db, $seasonId, $leagueId, $key, $w, $bonus, $now);
			if (class_exists('ManagerLegacyService') && (int) ($w['user_id'] ?? 0) > 0) {
				ManagerLegacyService::recomputeUser($websoccer, $db, (int) $w['user_id']);
			}
		}
	}

	public static function recomputeForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return false;
		}
		$res = $db->querySelect('liga_id', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row || (int) ($row['liga_id'] ?? 0) < 1) {
			return false;
		}
		self::processLeagueSeasonEnd($websoccer, $db, $seasonId, (int) $row['liga_id']);
		return true;
	}

	private static function defaultLegacyBonus($key) {
		$map = array('most_active' => 10, 'champion' => 25, 'best_win_rate' => 15);
		return isset($map[$key]) ? $map[$key] : 5;
	}

	private static function deleteAutoAwards(DbConnection $db, $seasonId, $leagueId) {
		$db->executeQuery(
			'DELETE FROM `' . self::T_AWARD . '` WHERE season_id = ' . (int) $seasonId
				. ' AND league_id = ' . (int) $leagueId
		);
	}

	private static function storeAward(DbConnection $db, $seasonId, $leagueId, $awardKey, array $winner, $legacyBonus, $now) {
		$userId = (int) ($winner['user_id'] ?? 0);
		if ($userId < 1) {
			return;
		}
		$db->queryInsert(array(
			'season_id' => (string) (int) $seasonId,
			'league_id' => (string) (int) $leagueId,
			'award_key' => (string) $awardKey,
			'user_id' => (string) $userId,
			'team_id' => (string) (int) ($winner['team_id'] ?? 0),
			'stat_line' => substr((string) ($winner['stat_line'] ?? ''), 0, 255),
			'legacy_bonus' => (string) max(0, (int) $legacyBonus),
			'created_at' => (string) $now,
		), self::T_AWARD);
	}

	/**
	 * @return array{from:int,to:int}|null
	 */
	private static function getSeasonMatchTimeRange(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		$sql = 'SELECT MIN(M.datum) AS tmin, MAX(M.datum) AS tmax FROM spiel AS M'
			. " WHERE M.saison_id = {$seasonId} AND M.berechnet = '1'";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row || empty($row['tmin']) || empty($row['tmax'])) {
			return null;
		}
		return array('from' => (int) $row['tmin'], 'to' => (int) $row['tmax']);
	}

	private static function computeMostActive(DbConnection $db, $range) {
		if (!$range || !class_exists('ManagerActivityService')) {
			return null;
		}
		$from = (int) $range['from'];
		$to = (int) $range['to'];
		$sql = 'SELECT E.user_id, SUM(E.points_awarded) AS pts, MAX(V.id) AS team_id'
			. ' FROM `' . ManagerActivityService::T_EVENT . '` AS E'
			. ' LEFT JOIN verein AS V ON V.user_id = E.user_id AND V.status = 1 AND V.nationalteam = \'0\''
			. " WHERE E.created_at >= {$from} AND E.created_at <= {$to}"
			. ' GROUP BY E.user_id ORDER BY pts DESC, E.user_id ASC LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row || (int) ($row['user_id'] ?? 0) < 1) {
			return null;
		}
		return array(
			'user_id' => (int) $row['user_id'],
			'team_id' => (int) ($row['team_id'] ?? 0),
			'stat_line' => (int) ($row['pts'] ?? 0) . ' Aktivitätspunkte',
		);
	}

	private static function computeChampion(DbConnection $db, $seasonId, $leagueId) {
		$seasonId = (int) $seasonId;
		$res = $db->querySelect('platz_1_id', 'saison', 'id = %d', $seasonId, 1);
		$srow = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$teamId = $srow ? (int) ($srow['platz_1_id'] ?? 0) : 0;
		if ($teamId < 1) {
			$ach = $db->querySelect('team_id', 'achievement', 'season_id = %d AND `rank` = 1', $seasonId, 1);
			$arow = $ach ? $ach->fetch_array() : null;
			if ($ach) {
				$ach->free();
			}
			$teamId = $arow ? (int) ($arow['team_id'] ?? 0) : 0;
		}
		if ($teamId < 1) {
			return null;
		}
		$tres = $db->querySelect('user_id, name', 'verein', 'id = %d', $teamId, 1);
		$trow = $tres ? $tres->fetch_array() : null;
		if ($tres) {
			$tres->free();
		}
		$uid = $trow ? (int) ($trow['user_id'] ?? 0) : 0;
		if ($uid < 1) {
			return null;
		}
		return array(
			'user_id' => $uid,
			'team_id' => $teamId,
			'stat_line' => $trow ? (string) ($trow['name'] ?? '') : '',
		);
	}

	private static function computeBestWinRate(DbConnection $db, $seasonId, $leagueId) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$minMatches = max(3, (int) getConfig('manager_season_award_min_matches_winrate', 8));
		$sql = 'SELECT V.id AS team_id, V.user_id, V.name AS team_name,'
			. ' COUNT(*) AS matches,'
			. ' SUM(CASE WHEN (M.home_verein = V.id AND M.home_tore > M.gast_tore)'
			. ' OR (M.gast_verein = V.id AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END) AS wins'
			. ' FROM verein AS V'
			. ' INNER JOIN spiel AS M ON (M.home_verein = V.id OR M.gast_verein = V.id)'
			. " AND M.saison_id = {$seasonId} AND M.berechnet = '1'"
			. " AND M.spieltyp <> 'Freundschaft'"
			. " WHERE V.liga_id = {$leagueId} AND V.user_id > 0 AND V.status = 1"
			. ' GROUP BY V.id HAVING matches >= ' . $minMatches
			. ' ORDER BY (wins / matches) DESC, wins DESC, matches DESC LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row || (int) ($row['user_id'] ?? 0) < 1) {
			return null;
		}
		$matches = (int) ($row['matches'] ?? 0);
		$wins = (int) ($row['wins'] ?? 0);
		$pct = $matches > 0 ? (int) round(100 * $wins / $matches) : 0;
		return array(
			'user_id' => (int) $row['user_id'],
			'team_id' => (int) ($row['team_id'] ?? 0),
			'stat_line' => $pct . '% (' . $wins . '/' . $matches . ')',
		);
	}
}
