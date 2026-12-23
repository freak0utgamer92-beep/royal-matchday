<?php
/**
 * Stores uploaded competition logos for match types (e.g. cl/el/wm/em).
 */
class CompetitionLogoService {
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		// Table for uploaded competition logos per match_type.
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `competition_logo` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`match_type` varchar(20) NOT NULL,
			`name` varchar(60) DEFAULT NULL,
			`logo` varchar(255) DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_competition_logo_type` (`match_type`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}
}
?>

