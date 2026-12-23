<?php

class TicketPricingService {
	private static $schemaChecked = false;

	public static function contexts() {
		return array('league', 'cup', 'international', 'friendly');
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$schemaChecked) return;
		self::$schemaChecked = true;
		$columns = array(
			'preis_liga_stehen' => "INT(11) NOT NULL DEFAULT 10",
			'preis_liga_sitz' => "INT(11) NOT NULL DEFAULT 20",
			'preis_liga_haupt_stehen' => "INT(11) NOT NULL DEFAULT 12",
			'preis_liga_haupt_sitze' => "INT(11) NOT NULL DEFAULT 24",
			'preis_liga_vip' => "INT(11) NOT NULL DEFAULT 100",
			'preis_liga_gast' => "INT(11) NOT NULL DEFAULT 10",
			'preis_pokal_stehen' => "INT(11) NOT NULL DEFAULT 11",
			'preis_pokal_sitz' => "INT(11) NOT NULL DEFAULT 22",
			'preis_pokal_haupt_stehen' => "INT(11) NOT NULL DEFAULT 13",
			'preis_pokal_haupt_sitze' => "INT(11) NOT NULL DEFAULT 26",
			'preis_pokal_vip' => "INT(11) NOT NULL DEFAULT 110",
			'preis_pokal_gast' => "INT(11) NOT NULL DEFAULT 11",
			'preis_int_stehen' => "INT(11) NOT NULL DEFAULT 14",
			'preis_int_sitz' => "INT(11) NOT NULL DEFAULT 30",
			'preis_int_haupt_stehen' => "INT(11) NOT NULL DEFAULT 18",
			'preis_int_haupt_sitze' => "INT(11) NOT NULL DEFAULT 36",
			'preis_int_vip' => "INT(11) NOT NULL DEFAULT 150",
			'preis_int_gast' => "INT(11) NOT NULL DEFAULT 14",
			'preis_fre_stehen' => "INT(11) NOT NULL DEFAULT 8",
			'preis_fre_sitz' => "INT(11) NOT NULL DEFAULT 16",
			'preis_fre_haupt_stehen' => "INT(11) NOT NULL DEFAULT 10",
			'preis_fre_haupt_sitze' => "INT(11) NOT NULL DEFAULT 20",
			'preis_fre_vip' => "INT(11) NOT NULL DEFAULT 80",
			'preis_fre_gast' => "INT(11) NOT NULL DEFAULT 8"
		);
		foreach ($columns as $name => $ddl) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE '" . $db->connection->real_escape_string($name) . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) $res->free();
			if (!$exists) {
				@$db->connection->query("ALTER TABLE `verein` ADD COLUMN `" . $name . "` " . $ddl);
			}
		}
		// Important: no full-table migration UPDATE here.
		// Running broad UPDATEs in frontend requests can cause lock contention/deadlocks
		// when users save ticket prices concurrently. Defaults are handled by column DDL.
	}

	public static function resolveMatchContext(SimulationMatch $match) {
		$type = (string) $match->type;
		if ($type === 'Freundschaft') return 'friendly';
		if ($type === 'Ligaspiel') return 'league';
		$cupName = strtolower(trim((string) $match->cupName));
		$cl = strtolower(trim((string) getConfig('intcomp_cl_name', 'Champions League')));
		$el = strtolower(trim((string) getConfig('intcomp_el_name', 'Europa League')));
		$sc = strtolower(trim((string) getConfig('intcomp_supercup_name', 'Super Cup')));
		if ($cupName === $cl || $cupName === $el || $cupName === $sc) {
			return 'international';
		}
		return 'cup';
	}

	public static function prefixByContext($context) {
		if ($context === 'league') return 'preis_liga_';
		if ($context === 'cup') return 'preis_pokal_';
		if ($context === 'international') return 'preis_int_';
		return 'preis_fre_';
	}
}

?>
