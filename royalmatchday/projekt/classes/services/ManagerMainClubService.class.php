<?php

/**
 * Legacy-Hauptverein: ein Verein pro Manager für Rangliste, Legacy & Missionen.
 */
class ManagerMainClubService {
	const T_MAIN = 'manager_main_club';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return (int) getConfig('manager_main_club_enabled', 1) === 1
			&& class_exists('ManagerActivityService') && ManagerActivityService::isEnabled();
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_MAIN . "` (
				`user_id` INT(10) UNSIGNED NOT NULL,
				`club_id` INT(10) UNSIGNED NOT NULL,
				`set_at` INT(10) UNSIGNED NOT NULL,
				`changes_count` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`user_id`),
				KEY `idx_club` (`club_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function needsSelection(DbConnection $db, $userId) {
		if (!self::isEnabled()) {
			return false;
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		if ($userId < 1 || count(self::getSelectableClubs($db, $userId)) < 1) {
			return false;
		}
		return self::getLegacyClubId($db, $userId) < 1;
	}

	public static function getLegacyClubId(DbConnection $db, $userId) {
		if (!self::isEnabled()) {
			return self::fallbackClubId($db, $userId);
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		$res = $db->querySelect('club_id', self::T_MAIN, 'user_id = %d', $userId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$clubId = $row ? (int) ($row['club_id'] ?? 0) : 0;
		if ($clubId < 1) {
			return 0;
		}
		if (!self::userOwnsClub($db, $userId, $clubId)) {
			return 0;
		}
		return $clubId;
	}

	public static function getLegacyClubProfile(DbConnection $db, $userId) {
		$clubId = self::getLegacyClubId($db, $userId);
		if ($clubId < 1) {
			return array('club_id' => 0, 'club_name' => '', 'league_name' => '', 'land' => '');
		}
		$res = $db->querySelect(
			'V.id, V.name, L.name AS league_name, L.land AS land',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d AND V.status = 1',
			$clubId,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return array('club_id' => 0, 'club_name' => '', 'league_name' => '', 'land' => '');
		}
		return array(
			'club_id' => (int) ($row['id'] ?? 0),
			'club_name' => (string) ($row['name'] ?? ''),
			'league_name' => (string) ($row['league_name'] ?? ''),
			'land' => (string) ($row['land'] ?? ''),
		);
	}

	/**
	 * @return array<int,array{id:int,name:string,league_name:string,land:string}>
	 */
	public static function getSelectableClubs(DbConnection $db, $userId) {
		$userId = (int) $userId;
		$clubs = array();
		$res = $db->querySelect(
			'V.id, V.name, L.name AS league_name, L.land AS land',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.user_id = %d AND V.status = 1 AND V.nationalteam = \'0\' ORDER BY V.name ASC',
			$userId
		);
		if ($res) {
			while ($r = $res->fetch_array()) {
				$clubs[] = array(
					'id' => (int) ($r['id'] ?? 0),
					'name' => (string) ($r['name'] ?? ''),
					'league_name' => (string) ($r['league_name'] ?? ''),
					'land' => (string) ($r['land'] ?? ''),
				);
			}
			$res->free();
		}
		return $clubs;
	}

	public static function canChangeClub(DbConnection $db, $userId) {
		if (!self::isEnabled()) {
			return false;
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		$res = $db->querySelect('changes_count', self::T_MAIN, 'user_id = %d', $userId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$maxChanges = max(0, (int) getConfig('manager_main_club_max_changes_per_season', 1));
		if ($maxChanges < 1) {
			return false;
		}
		$used = $row ? (int) ($row['changes_count'] ?? 0) : 0;
		return $used < $maxChanges;
	}

	public static function setMainClub(WebSoccer $websoccer, DbConnection $db, $userId, $clubId) {
		if (!self::isEnabled()) {
			return false;
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		$clubId = (int) $clubId;
		if ($userId < 1 || $clubId < 1 || !self::userOwnsClub($db, $userId, $clubId)) {
			return false;
		}

		$now = (int) getNowAsTimestamp();
		$existing = self::getLegacyClubId($db, $userId);
		if ($existing === $clubId) {
			return true;
		}
		if ($existing > 0 && !self::canChangeClub($db, $userId)) {
			return false;
		}

		if ($existing > 0) {
			$res = $db->querySelect('changes_count', self::T_MAIN, 'user_id = %d', $userId, 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			$db->queryUpdate(array(
				'club_id' => (string) $clubId,
				'set_at' => (string) $now,
				'changes_count' => (string) ((int) ($row['changes_count'] ?? 0) + 1),
			), self::T_MAIN, 'user_id = %d', $userId);
		} else {
			$db->queryInsert(array(
				'user_id' => (string) $userId,
				'club_id' => (string) $clubId,
				'set_at' => (string) $now,
				'changes_count' => '0',
			), self::T_MAIN);
		}

		if (class_exists('ManagerLegacyService') && $websoccer) {
			ManagerLegacyService::recomputeUser($websoccer, $db, $userId);
		}
		return true;
	}

	private static function userOwnsClub(DbConnection $db, $userId, $clubId) {
		$res = $db->querySelect(
			'id',
			'verein',
			'id = %d AND user_id = %d AND status = 1 AND nationalteam = \'0\'',
			array((int) $clubId, (int) $userId),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return (bool) $row;
	}

	private static function fallbackClubId(DbConnection $db, $userId) {
		$res = $db->querySelect('id', 'verein', 'user_id = %d AND status = 1 AND nationalteam = \'0\' ORDER BY id ASC', (int) $userId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['id'] ?? 0) : 0;
	}
}
