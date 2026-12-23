<?php

/**
 * Central seasonal statistics cache.
 *
 * Primary data remains spiel + spiel_berechnung. This table is a rebuildable
 * projection used by Datacenter, rankings and award diagnostics.
 */
class StatisticsAggregationService {
	const TABLE = 'core_player_season_statistics';

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`season_id` int(10) unsigned NOT NULL,
			`player_id` int(10) unsigned NOT NULL,
			`team_id` int(10) unsigned NOT NULL DEFAULT 0,
			`league_id` int(10) unsigned NOT NULL DEFAULT 0,
			`matches` int(10) unsigned NOT NULL DEFAULT 0,
			`minutes` int(10) unsigned NOT NULL DEFAULT 0,
			`goals` int(10) unsigned NOT NULL DEFAULT 0,
			`assists` int(10) unsigned NOT NULL DEFAULT 0,
			`yellow_cards` int(10) unsigned NOT NULL DEFAULT 0,
			`red_cards` int(10) unsigned NOT NULL DEFAULT 0,
			`grade_sum` decimal(14,4) NOT NULL DEFAULT 0,
			`grade_count` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`season_id`,`player_id`,`league_id`),
			KEY `idx_core_stats_player` (`player_id`,`season_id`),
			KEY `idx_core_stats_league` (`league_id`,`season_id`),
			KEY `idx_core_stats_goals` (`season_id`,`goals`),
			KEY `idx_core_stats_assists` (`season_id`,`assists`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Statistik-Aggregation konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function rebuild(DbConnection $db) {
		self::installSchema($db);
		$now = (int) getNowAsTimestamp();
		$sql = "INSERT INTO `" . self::TABLE . "`
			(`season_id`,`player_id`,`team_id`,`league_id`,`matches`,`minutes`,`goals`,`assists`,
			 `yellow_cards`,`red_cards`,`grade_sum`,`grade_count`,`updated_at`)
			SELECT M.saison_id,B.spieler_id,MAX(B.team_id),COALESCE(MAX(V.liga_id),0),
				COUNT(DISTINCT B.spiel_id),SUM(COALESCE(B.minuten_gespielt,0)),
				SUM(COALESCE(B.tore,0)),SUM(COALESCE(B.assists,0)),
				SUM(COALESCE(B.karte_gelb,0)),SUM(COALESCE(B.karte_rot,0)),
				SUM(CASE WHEN B.note > 0 AND B.minuten_gespielt > 0 THEN B.note ELSE 0 END),
				SUM(CASE WHEN B.note > 0 AND B.minuten_gespielt > 0 THEN 1 ELSE 0 END),
				" . $now . "
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id=B.spiel_id
			LEFT JOIN verein V ON V.id=B.team_id
			WHERE M.berechnet='1' AND M.spieltyp<>'Freundschaft' AND M.saison_id>0
			GROUP BY M.saison_id,B.spieler_id,COALESCE(V.liga_id,0)";
		$db->connection->begin_transaction();
		$affected = 0;
		try {
			$db->executeQuery('DELETE FROM `' . self::TABLE . '`');
			$db->executeQuery($sql);
			$affected = (int) $db->connection->affected_rows;
			$db->connection->commit();
		} catch (Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
		return $affected;
	}

	public static function definitions() {
		return array(
			'goals' => array('label' => 'Tore', 'expression' => 'SUM(S.goals)', 'higher_is_better' => true),
			'assists' => array('label' => 'Vorlagen', 'expression' => 'SUM(S.assists)', 'higher_is_better' => true),
			'scorers' => array('label' => 'Scorer', 'expression' => 'SUM(S.goals + S.assists)', 'higher_is_better' => true),
			'matches' => array('label' => 'Pflichtspiele', 'expression' => 'SUM(S.matches)', 'higher_is_better' => true),
			'yellow_cards' => array('label' => 'Gelbe Karten', 'expression' => 'SUM(S.yellow_cards)', 'higher_is_better' => true),
			'red_cards' => array('label' => 'Rote Karten', 'expression' => 'SUM(S.red_cards)', 'higher_is_better' => true),
			'average_grade' => array(
				'label' => 'Durchschnittsnote',
				'expression' => 'CASE WHEN SUM(S.grade_count)>0 THEN SUM(S.grade_sum)/SUM(S.grade_count) ELSE 99 END',
				'higher_is_better' => false
			)
		);
	}

	public static function tableExists(DbConnection $db) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$ok = $r && $r->num_rows > 0;
		if ($r) $r->free();
		return $ok;
	}
}

?>
