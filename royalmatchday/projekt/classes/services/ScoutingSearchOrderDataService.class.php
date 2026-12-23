<?php

class ScoutingSearchOrderDataService {
	const TABLE = 'scouting_search_order';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`club_id` int(11) NOT NULL,
			`position_general` varchar(32) DEFAULT NULL,
			`position_specific` varchar(32) DEFAULT NULL,
			`position` varchar(32) NOT NULL DEFAULT '',
			`age_min` int(11) NOT NULL DEFAULT 16,
			`age_max` int(11) NOT NULL DEFAULT 22,
			`nationality_region` varchar(32) DEFAULT NULL,
			`nationality_country` varchar(64) DEFAULT NULL,
			`nationality` varchar(64) DEFAULT NULL,
			`min_strength` int(11) NOT NULL DEFAULT 1,
			`potential_min` int(11) NOT NULL DEFAULT 75,
			`market_value_max` int(11) NOT NULL DEFAULT 0,
			`sources` varchar(255) DEFAULT NULL,
			`regions` varchar(255) DEFAULT NULL,
			`countries` text NULL,
			`leagues` text NULL,
			`priority` varchar(16) NOT NULL DEFAULT 'medium',
			`scout_id` int(11) NOT NULL DEFAULT 0,
			`duration_days` int(11) NOT NULL DEFAULT 7,
			`status` varchar(16) NOT NULL DEFAULT 'active',
			`progress` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			`expires_at` int(11) NOT NULL DEFAULT 0,
			`last_discovery_tick` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `club_id` (`club_id`),
			KEY `status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		@$db->connection->query($sql);
		
		self::addColumnIfMissing($db, 'position_general', 'varchar(32) DEFAULT NULL');
		self::addColumnIfMissing($db, 'position_specific', 'varchar(32) DEFAULT NULL');
		self::addColumnIfMissing($db, 'nationality_region', 'varchar(32) DEFAULT NULL');
		self::addColumnIfMissing($db, 'nationality_country', 'varchar(64) DEFAULT NULL');
		self::addColumnIfMissing($db, 'countries', 'text NULL');
		self::addColumnIfMissing($db, 'leagues', 'text NULL');
		self::addColumnIfMissing($db, 'scout_id', 'int(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'duration_days', 'int(11) NOT NULL DEFAULT 7');
		self::addColumnIfMissing($db, 'updated_at', 'int(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'expires_at', 'int(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'last_discovery_tick', 'int(11) NOT NULL DEFAULT 0');
	}

	private static function addColumnIfMissing(DbConnection $db, $column, $definition) {
		$column = (string) $column;
		$escaped = $db->connection->real_escape_string($column);
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::TABLE . "` LIKE '" . $escaped . "'");
		$exists = ($res && $res->num_rows > 0);
		if ($res) {
			$res->free();
		}
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `" . $escaped . "` " . $definition);
		}
	}

	public static function create(DbConnection $db, $clubId, array $data) {
		self::ensureSchema($db);
		
		// Calculate expiration time based on duration
		$durationDays = (int) ($data['duration_days'] ?? 7);
		$createdAt = getNowAsTimestamp();
		$expiresAt = getNowAsTimestamp() + ($durationDays * 24 * 60 * 60);
		
		$db->queryInsert(array(
			'club_id' => (int) $clubId,
			'position_general' => (string) ($data['position_general'] ?? ''),
			'position_specific' => (string) ($data['position_specific'] ?? ''),
			'position' => (string) ($data['position'] ?? 'ST'),
			'age_min' => (int) ($data['age_min'] ?? 17),
			'age_max' => (int) ($data['age_max'] ?? 22),
			'nationality_region' => (string) ($data['nationality_region'] ?? ''),
			'nationality_country' => (string) ($data['nationality_country'] ?? ''),
			'nationality' => (string) ($data['nationality_country'] ?? ''),
			'min_strength' => (int) ($data['min_strength'] ?? 75),
			'potential_min' => (int) ($data['potential_min'] ?? 85),
			'market_value_max' => (int) ($data['market_value_max'] ?? 10000000),
			'sources' => (string) ($data['sources'] ?? ''),
			'regions' => (string) ($data['regions'] ?? ''),
			'countries' => (string) ($data['countries'] ?? ''),
			'leagues' => (string) ($data['leagues'] ?? ''),
			'priority' => (string) ($data['priority'] ?? 'medium'),
			'scout_id' => (int) ($data['scout_id'] ?? 0),
			'duration_days' => $durationDays,
			'status' => 'active',
			'progress' => 0,
			'created_at' => $createdAt,
			'updated_at' => $createdAt,
			'expires_at' => $expiresAt
		), self::TABLE);
		return (int) $db->getLastInsertedId();
	}

	public static function getActive(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$orders = array();
		$result = $db->querySelect('*', self::TABLE, 'club_id = %d AND status = \'active\' ORDER BY created_at DESC, id DESC', (int) $clubId, 50);
		while ($row = $result->fetch_array()) {
			$row['progress'] = self::computeProgress($row);
			$orders[] = $row;
		}
		$result->free();
		return $orders;
	}

	public static function getById(DbConnection $db, $clubId, $id) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', self::TABLE, 'club_id = %d AND id = %d', array((int) $clubId, (int) $id), 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	public static function update(DbConnection $db, $clubId, $id, array $data) {
		self::ensureSchema($db);
		$order = self::getById($db, $clubId, $id);
		if (!$order) {
			return false;
		}
		$durationDays = max(1, min(30, (int) ($data['duration_days'] ?? ($order['duration_days'] ?? 7))));
		$createdAt = (int) ($order['created_at'] ?? getNowAsTimestamp());
		if ($createdAt < 1) $createdAt = getNowAsTimestamp();
		$db->queryUpdate(array(
			'position_general' => (string) ($data['position_general'] ?? ($order['position_general'] ?? '')),
			'position_specific' => (string) ($data['position_specific'] ?? ($order['position_specific'] ?? '')),
			'position' => (string) ($data['position'] ?? ($order['position'] ?? '')),
			'age_min' => (int) ($data['age_min'] ?? ($order['age_min'] ?? 17)),
			'age_max' => (int) ($data['age_max'] ?? ($order['age_max'] ?? 22)),
			'nationality_region' => (string) ($data['nationality_region'] ?? ($order['nationality_region'] ?? '')),
			'nationality_country' => (string) ($data['nationality_country'] ?? ($order['nationality_country'] ?? '')),
			'nationality' => (string) ($data['nationality_country'] ?? ($order['nationality'] ?? '')),
			'min_strength' => (int) ($data['min_strength'] ?? ($order['min_strength'] ?? 75)),
			'potential_min' => (int) ($data['potential_min'] ?? ($order['potential_min'] ?? 85)),
			'market_value_max' => (int) ($data['market_value_max'] ?? ($order['market_value_max'] ?? 0)),
			'sources' => (string) ($data['sources'] ?? ($order['sources'] ?? '')),
			'regions' => (string) ($data['regions'] ?? ($order['regions'] ?? '')),
			'countries' => (string) ($data['countries'] ?? ($order['countries'] ?? '')),
			'leagues' => (string) ($data['leagues'] ?? ($order['leagues'] ?? '')),
			'priority' => (string) ($data['priority'] ?? ($order['priority'] ?? 'medium')),
			'scout_id' => (int) ($data['scout_id'] ?? ($order['scout_id'] ?? 0)),
			'duration_days' => $durationDays,
			'updated_at' => getNowAsTimestamp(),
			'expires_at' => $createdAt + ($durationDays * 24 * 60 * 60)
		), self::TABLE, 'club_id = %d AND id = %d', array((int) $clubId, (int) $id));
		return true;
	}

	public static function delete(DbConnection $db, $clubId, $id) {
		self::ensureSchema($db);
		$db->queryDelete(self::TABLE, 'club_id = %d AND id = %d', array((int) $clubId, (int) $id));
	}

	public static function computeProgress(array $row) {
		$created = (int) ($row['created_at'] ?? 0);
		$expires = (int) ($row['expires_at'] ?? 0);
		if ($created < 1 || $expires <= $created) {
			return max(0, min(100, (int) ($row['progress'] ?? 0)));
		}
		$now = getNowAsTimestamp();
		if ($now >= $expires) {
			return 100;
		}
		$percent = (int) floor((($now - $created) / max(1, $expires - $created)) * 100);
		return max(0, min(99, $percent));
	}
}

?>
