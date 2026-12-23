<?php

class YouthDevelopmentService {
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) return;
		YouthPlayersDataService::ensureSchema($db);
		if (!self::_hasColumn($db, 'youthplayer', 'dev_points_total')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `dev_points_total` int(11) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'dev_points_season')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `dev_points_season` int(11) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'dev_points_season_id')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `dev_points_season_id` int(11) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'dev_last_match_change')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `dev_last_match_change` int(11) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'dev_last_event')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `dev_last_event` varchar(32) DEFAULT ''");
		}
		if (!self::_hasColumn($db, 'youthplayer', 'dev_wonderkid')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `dev_wonderkid` enum('1','0') NOT NULL DEFAULT '0'");
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `youth_development_log` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youthplayer_id` int(10) NOT NULL,
				`match_id` int(10) NOT NULL DEFAULT 0,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`minutes_played` smallint(5) NOT NULL DEFAULT 0,
				`grade` decimal(3,1) NOT NULL DEFAULT 0.0,
				`potential` tinyint(3) NOT NULL DEFAULT 50,
				`base_change` int(11) NOT NULL DEFAULT 0,
				`event_change` int(11) NOT NULL DEFAULT 0,
				`total_change` int(11) NOT NULL DEFAULT 0,
				`event_type` varchar(32) DEFAULT '',
				`created_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_youth_dev_player` (`youthplayer_id`,`created_ts`),
				KEY `idx_youth_dev_match` (`match_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function getRecentLogs(DbConnection $db, $playerId, $limit = 5) {
		self::ensureSchema($db);
		$rows = array();
		$res = $db->querySelect('*', 'youth_development_log', 'youthplayer_id = %d ORDER BY id DESC', (int) $playerId, (int) max(1, $limit));
		while ($r = $res->fetch_array()) $rows[] = $r;
		$res->free();
		return $rows;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		if (!$res) return false;
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}
}

