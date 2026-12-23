<?php

class ScoutingRegionNetworkDataService {
	const TABLE = 'scouting_region_network';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`club_id` int(11) NOT NULL,
			`region_key` varchar(64) NOT NULL,
			`region_name` varchar(96) NOT NULL DEFAULT '',
			`boost` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `club_region_unique` (`club_id`, `region_key`),
			KEY `club_id` (`club_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	public static function getBoosts(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$out = array();
		$res = @$db->querySelect('*', self::TABLE, 'club_id = %d', (int) $clubId);
		if (!$res) {
			return $out;
		}
		while ($row = $res->fetch_array()) {
			$out[(string) ($row['region_key'] ?? '')] = max(0, min(35, (int) ($row['boost'] ?? 0)));
		}
		$res->free();
		return $out;
	}

	public static function upgrade(DbConnection $db, $clubId, $regionKey, $regionName) {
		self::ensureSchema($db);
		$regionKey = self::normalizeRegionKey($regionKey);
		$regionName = trim((string) $regionName);
		if ($regionKey === '') {
			return 0;
		}

		$res = @$db->querySelect('*', self::TABLE, "club_id = %d AND region_key = '%s'", array((int) $clubId, $regionKey), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}

		$boost = min(35, ((int) ($row['boost'] ?? 0)) + 5);
		$payload = array(
			'club_id' => (int) $clubId,
			'region_key' => $regionKey,
			'region_name' => $regionName,
			'boost' => $boost,
			'updated_at' => getNowAsTimestamp()
		);

		if (!empty($row['id'])) {
			$db->queryUpdate($payload, self::TABLE, 'id = %d', (int) $row['id']);
		} else {
			$db->queryInsert($payload, self::TABLE);
		}
		return $boost;
	}

	private static function normalizeRegionKey($value) {
		$text = strtolower(trim((string) $value));
		$text = strtr($text, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ã' => 'a'));
		return preg_replace('/[^a-z0-9]+/', '', $text);
	}
}

?>
