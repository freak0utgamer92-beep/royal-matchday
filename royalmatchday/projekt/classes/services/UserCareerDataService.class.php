<?php

class UserCareerDataService {
	const TABLE = 'user_career';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !isset($db->connection)) {
			return;
		}
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`user_id` int(10) unsigned NOT NULL,
			`team_id` int(10) unsigned NOT NULL,
			`is_nationalteam` tinyint(1) NOT NULL DEFAULT '0',
			`date_from` int(10) unsigned DEFAULT NULL,
			`date_to` int(10) unsigned DEFAULT NULL,
			`source` varchar(32) DEFAULT 'system',
			`departure_type` varchar(32) NOT NULL DEFAULT '',
			`departure_reason` varchar(64) NOT NULL DEFAULT '',
			`created_at` int(10) unsigned DEFAULT NULL,
			`updated_at` int(10) unsigned DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `uc_user_idx` (`user_id`),
			KEY `uc_team_idx` (`team_id`),
			KEY `uc_open_idx` (`user_id`,`date_to`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		@$db->connection->query($sql);
		self::ensureColumn($db, 'departure_type', "varchar(32) NOT NULL DEFAULT '' AFTER `source`");
		self::ensureColumn($db, 'departure_reason', "varchar(64) NOT NULL DEFAULT '' AFTER `departure_type`");
	}

	private static function ensureColumn(DbConnection $db, $column, $definition) {
		$escaped = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . self::TABLE . "` LIKE '" . $escaped . "'");
		$exists = $result && $result->num_rows > 0;
		if ($result) { $result->free(); }
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `" . $escaped . "` " . $definition);
		}
	}

	public static function ensureUserCareer(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		self::ensureSchema($db);
		self::bootstrapFromAchievementsIfEmpty($db, $userId);
		self::syncCurrentAssignments($db, $userId);
	}

	public static function getEntriesForUser(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return array();
		}
		self::ensureSchema($db);

		$rows = array();
		$columns = array(
			'UC.id' => 'id',
			'UC.user_id' => 'user_id',
			'UC.team_id' => 'team_id',
			'UC.is_nationalteam' => 'is_nationalteam',
			'UC.date_from' => 'date_from',
			'UC.date_to' => 'date_to',
			'UC.source' => 'source',
			'UC.departure_type' => 'departure_type',
			'UC.departure_reason' => 'departure_reason',
			'T.name' => 'team_name'
		);
		$from = self::TABLE . ' AS UC LEFT JOIN verein AS T ON T.id = UC.team_id';
		$where = 'UC.user_id = %d ORDER BY (UC.date_to IS NULL) DESC, UC.date_to DESC, UC.date_from DESC, UC.id DESC';
		$res = $db->querySelect($columns, $from, $where, $userId);
		while ($r = $res->fetch_array()) {
			$rows[] = $r;
		}
		$res->free();
		return $rows;
	}

	public static function closeAssignment(DbConnection $db, $userId, $teamId, $departureType, $departureReason = '') {
		$userId = (int) $userId;
		$teamId = (int) $teamId;
		if ($userId < 1 || $teamId < 1) {
			return;
		}
		self::ensureSchema($db);
		$db->queryUpdate(array(
			'date_to' => (string) getNowAsTimestamp(),
			'departure_type' => substr(trim((string) $departureType), 0, 32),
			'departure_reason' => substr(trim((string) $departureReason), 0, 64),
			'updated_at' => (string) getNowAsTimestamp()
		), self::TABLE, 'user_id = %d AND team_id = %d AND date_to IS NULL', array($userId, $teamId));
	}

	public static function syncCurrentAssignments(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}

		$now = time();
		$currentTeams = array();
		$teamRes = $db->querySelect('id,nationalteam', 'verein', 'user_id = %d AND status = 1', $userId);
		while ($t = $teamRes->fetch_array()) {
			$teamId = (int) $t['id'];
			$currentTeams[$teamId] = ((int) ($t['nationalteam'] ?? 0) === 1) ? 1 : 0;
		}
		$teamRes->free();

		$openRows = array();
		$openRes = $db->querySelect('id,team_id', self::TABLE, 'user_id = %d AND date_to IS NULL', $userId);
		while ($o = $openRes->fetch_array()) {
			$openRows[] = $o;
		}
		$openRes->free();

		foreach ($currentTeams as $teamId => $isNationalteam) {
			$foundOpen = false;
			foreach ($openRows as $o) {
				if ((int) ($o['team_id'] ?? 0) === (int) $teamId) {
					$foundOpen = true;
					break;
				}
			}
			if (!$foundOpen) {
				$db->queryInsert(array(
					'user_id' => (string) $userId,
					'team_id' => (string) $teamId,
					'is_nationalteam' => (string) (int) $isNationalteam,
					'date_from' => (string) $now,
					'date_to' => null,
					'source' => 'system',
					'created_at' => (string) $now,
					'updated_at' => (string) $now
				), self::TABLE);
			}
		}

		foreach ($openRows as $o) {
			$teamId = (int) ($o['team_id'] ?? 0);
			if (!isset($currentTeams[$teamId])) {
				$db->queryUpdate(array(
					'date_to' => (string) $now,
					'updated_at' => (string) $now
				), self::TABLE, 'id = %d', (int) ($o['id'] ?? 0));
			}
		}
	}

	private static function bootstrapFromAchievementsIfEmpty(DbConnection $db, $userId) {
		$countRes = $db->querySelect('COUNT(*) AS cnt', self::TABLE, 'user_id = %d', $userId, 1);
		$countRow = $countRes ? $countRes->fetch_array() : null;
		if ($countRes) { $countRes->free(); }
		if ((int) ($countRow['cnt'] ?? 0) > 0) {
			return;
		}

		$regDate = time();
		$regRes = $db->querySelect('datum_anmeldung', 'user', 'id = %d', $userId, 1);
		if ($regRes) {
			$regRow = $regRes->fetch_array();
			if ($regRow && (int) ($regRow['datum_anmeldung'] ?? 0) > 0) {
				$regDate = (int) $regRow['datum_anmeldung'];
			}
			$regRes->free();
		}

		$columns = array(
			'TEAM.id' => 'team_id',
			'TEAM.nationalteam' => 'nationalteam',
			'MIN(A.date_recorded)' => 'date_from',
			'MAX(A.date_recorded)' => 'date_to'
		);
		$from = 'achievement AS A INNER JOIN verein AS TEAM ON TEAM.id = A.team_id';
		$where = 'A.user_id = %d GROUP BY TEAM.id, TEAM.nationalteam';
		$res = $db->querySelect($columns, $from, $where, $userId);
		$now = time();
		while ($r = $res->fetch_array()) {
			$fromTs = (int) ($r['date_from'] ?? 0);
			$toTs = (int) ($r['date_to'] ?? 0);
			$db->queryInsert(array(
				'user_id' => (string) $userId,
				'team_id' => (string) (int) ($r['team_id'] ?? 0),
				'is_nationalteam' => ((int) ($r['nationalteam'] ?? 0) === 1) ? '1' : '0',
				'date_from' => (string) ($fromTs > 0 ? $fromTs : $regDate),
				'date_to' => (string) ($toTs > 0 ? $toTs : $regDate),
				'source' => 'bootstrap',
				'created_at' => (string) $now,
				'updated_at' => (string) $now
			), self::TABLE);
		}
		$res->free();
	}
}

?>
