<?php

class ScoutingWatchlistDataService {
	const TABLE = 'scouting_watchlist';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`club_id` int(11) NOT NULL,
			`player_id` int(11) NOT NULL,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`note` varchar(255) DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `club_player` (`club_id`, `player_id`),
			KEY `club_id` (`club_id`),
			KEY `player_id` (`player_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		@$db->connection->query($sql);
	}

	public static function addPlayer(DbConnection $db, $clubId, $playerId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$playerId = (int) $playerId;
		if ($clubId < 1 || $playerId < 1) {
			return;
		}
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenPlayer($db, $playerId)) {
			return;
		}
		$sql = sprintf(
			"INSERT IGNORE INTO `%s` (`club_id`, `player_id`, `created_at`) VALUES (%d, %d, %d)",
			self::TABLE,
			$clubId,
			$playerId,
			getNowAsTimestamp()
		);
		$db->connection->query($sql);
	}

	public static function getPlayerIds(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$ids = array();
		$result = $db->querySelect(
			'W.player_id',
			self::TABLE . ' AS W INNER JOIN spieler AS P ON P.id = W.player_id LEFT JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id',
			'W.club_id = %d AND (P.verein_id IS NULL OR P.verein_id = 0 OR COALESCE(L.visibility_mode,\'active\') = \'active\') ORDER BY W.created_at DESC, W.id DESC',
			(int) $clubId,
			80
		);
		while ($row = $result->fetch_array()) {
			$ids[] = (int) $row['player_id'];
		}
		$result->free();
		return $ids;
	}
}

?>
