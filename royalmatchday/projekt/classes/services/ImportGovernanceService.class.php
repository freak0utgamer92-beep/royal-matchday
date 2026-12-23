<?php
/**
 * Gemeinsame Governance-Schicht fuer externe Datenquellen.
 *
 * Punkt 18 trennt bewusst Import, Mapping und Feld-Eigentum. Karriereende/Tod
 * ist hier absichtlich nicht enthalten und kann spaeter als eigener Status-Sync
 * angebunden werden.
 */
class ImportGovernanceService {
	const QUEUE_TABLE = 'external_import_queue';
	const QUEUE_ITEM_TABLE = 'external_import_queue_item';
	const MAPPING_TABLE = 'external_import_mapping';
	const FIELD_TABLE = 'external_import_field_ownership';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
		self::installSchema($db);
		self::seedDefaultFieldOwnership($db);
	}

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::exec($db, "CREATE TABLE IF NOT EXISTS `" . self::QUEUE_TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`source` varchar(40) NOT NULL DEFAULT '',
			`entity_type` varchar(40) NOT NULL DEFAULT '',
			`label` varchar(190) NOT NULL DEFAULT '',
			`status` varchar(24) NOT NULL DEFAULT 'draft',
			`total_items` int(10) unsigned NOT NULL DEFAULT 0,
			`new_count` int(10) unsigned NOT NULL DEFAULT 0,
			`changed_count` int(10) unsigned NOT NULL DEFAULT 0,
			`unmapped_count` int(10) unsigned NOT NULL DEFAULT 0,
			`conflict_count` int(10) unsigned NOT NULL DEFAULT 0,
			`applied_count` int(10) unsigned NOT NULL DEFAULT 0,
			`payload_json` mediumtext NULL,
			`created_by` int(10) unsigned NOT NULL DEFAULT 0,
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_external_import_queue_status` (`status`,`updated_at`),
			KEY `idx_external_import_queue_source` (`source`,`entity_type`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		self::exec($db, "CREATE TABLE IF NOT EXISTS `" . self::QUEUE_ITEM_TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`queue_id` int(10) unsigned NOT NULL DEFAULT 0,
			`source` varchar(40) NOT NULL DEFAULT '',
			`entity_type` varchar(40) NOT NULL DEFAULT '',
			`external_id` varchar(120) NOT NULL DEFAULT '',
			`internal_type` varchar(40) NOT NULL DEFAULT '',
			`internal_id` int(10) unsigned NOT NULL DEFAULT 0,
			`status` varchar(24) NOT NULL DEFAULT 'new',
			`match_confidence` tinyint(3) unsigned NOT NULL DEFAULT 0,
			`match_key` varchar(190) NOT NULL DEFAULT '',
			`changes_json` mediumtext NULL,
			`conflict_json` mediumtext NULL,
			`raw_json` mediumtext NULL,
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_external_import_item_queue` (`queue_id`,`status`),
			KEY `idx_external_import_item_external` (`source`,`entity_type`,`external_id`),
			KEY `idx_external_import_item_internal` (`internal_type`,`internal_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		self::exec($db, "CREATE TABLE IF NOT EXISTS `" . self::MAPPING_TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`source` varchar(40) NOT NULL DEFAULT '',
			`entity_type` varchar(40) NOT NULL DEFAULT '',
			`external_id` varchar(120) NOT NULL DEFAULT '',
			`internal_type` varchar(40) NOT NULL DEFAULT '',
			`internal_id` int(10) unsigned NOT NULL DEFAULT 0,
			`confidence` tinyint(3) unsigned NOT NULL DEFAULT 0,
			`match_key` varchar(190) NOT NULL DEFAULT '',
			`payload_json` mediumtext NULL,
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_external_import_mapping` (`source`,`entity_type`,`external_id`,`internal_type`),
			KEY `idx_external_import_mapping_internal` (`internal_type`,`internal_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		self::exec($db, "CREATE TABLE IF NOT EXISTS `" . self::FIELD_TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`source` varchar(40) NOT NULL DEFAULT '',
			`entity_type` varchar(40) NOT NULL DEFAULT '',
			`field_name` varchar(80) NOT NULL DEFAULT '',
			`owner` varchar(40) NOT NULL DEFAULT '',
			`write_policy` varchar(20) NOT NULL DEFAULT 'allow',
			`description` text NULL,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_external_import_field` (`source`,`entity_type`,`field_name`),
			KEY `idx_external_import_field_policy` (`source`,`entity_type`,`write_policy`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public static function seedDefaultFieldOwnership(DbConnection $db) {
		if (!self::tableExists($db, self::FIELD_TABLE)) return;
		foreach (self::defaultFieldPolicies() as $row) {
			$existing = $db->querySelect('id', self::FIELD_TABLE, 'source = "%s" AND entity_type = "%s" AND field_name = "%s"',
				array($row['source'], $row['entity_type'], $row['field_name']), 1);
			$has = $existing->fetch_array();
			$existing->free();
			if ($has) continue;
			$db->queryInsert(array(
				'source' => $row['source'],
				'entity_type' => $row['entity_type'],
				'field_name' => $row['field_name'],
				'owner' => $row['owner'],
				'write_policy' => $row['write_policy'],
				'description' => $row['description'],
				'updated_at' => time(),
			), self::FIELD_TABLE);
		}
	}

	public static function defaultFieldPolicies() {
		$rows = array();
		foreach (array('w_staerke','w_technik','w_kondition','potenzial','talent','talent_factor','development_rate','pro_readiness','fminside_rating','fminside_potential','fminside_attributes_json') as $field) {
			$rows[] = self::policy('fmeditor', 'player', $field, 'fmeditor', 'allow', 'FM-Editor darf Leistungs-, Potenzial- und Attributwerte pflegen.');
			$rows[] = self::policy('fminside', 'player', $field, 'fminside', 'allow', 'FMInside darf Leistungs-, Potenzial- und Attributwerte pflegen.');
		}
		foreach (array('marktwert','spieler_beschreibung','spielstil','transfermarkt_player_id','verein_id','vertrag_spiele','vertrag_gehalt') as $field) {
			$rows[] = self::policy('fmeditor', 'player', $field, 'game', 'protect', 'Dieses Feld gehoert nicht dem FM-Editor-Import und wird bei Updates geschuetzt.');
		}
		foreach (array('marktwert','transfermarkt_player_id','picture','position','position_main','position_second','position_third','nation','geburtstag','height','foot') as $field) {
			$rows[] = self::policy('transfermarkt', 'player', $field, 'transfermarkt', 'allow', 'Transfermarkt ist die Quelle fuer Marktwert, Profil- und externe ID-Daten.');
		}
		foreach (array('w_staerke','potenzial','talent','spielstil','history','verein_id','vertrag_spiele','vertrag_gehalt') as $field) {
			$rows[] = self::policy('transfermarkt', 'player', $field, 'game', 'protect', 'Transfermarkt darf interne Entwicklung, Historie, Spielstil und Verträge nicht ueberschreiben.');
		}
		foreach (array('w_staerke','marktwert','potenzial','spielstil','verein_id') as $field) {
			$rows[] = self::policy('reputation-sync', 'player', $field, 'game', 'protect', 'Reputations-Sync veraendert Rufsignale, nicht Kernwerte.');
		}
		return $rows;
	}

	public static function filterWritableColumns(DbConnection $db, $source, $entityType, array $columns, array $options = array()) {
		$source = self::normalizeSource($source);
		$entityType = self::normalizeEntityType($entityType);
		$policies = self::loadFieldPolicies($db, $source, $entityType);
		$accepted = array();
		$blocked = array();
		foreach ($columns as $field => $value) {
			$field = (string) $field;
			$decision = isset($policies[$field]) ? $policies[$field] : self::classifyColumn($source, $entityType, $field);
			$policy = (string) ($decision['write_policy'] ?? 'allow');
			if ($policy === 'allow' || (!empty($options['force']) && $policy === 'conflict')) {
				$accepted[$field] = $value;
			} else {
				$blocked[$field] = $decision;
			}
		}
		return array('accepted' => $accepted, 'blocked' => $blocked);
	}

	public static function classifyColumn($source, $entityType, $field) {
		$field = (string) $field;
		if ($entityType === 'player') {
			if (preg_match('/^(st_|sa_|note_|stats_|history|last_match|sperre|verletzung)/', $field)) {
				return self::decision('game', 'protect', 'Spiel-, Statistik- und Historienwerte entstehen intern und werden nicht importiert.');
			}
			if (in_array($field, array('verein_id','team_id','vertrag_spiele','vertrag_gehalt','vertrag_bis','spielstil','spieler_beschreibung'), true)) {
				return self::decision('game', 'protect', 'Verein, Vertrag, Spielstil und Beschreibung bleiben interne beziehungsweise manuelle Daten.');
			}
			if (($source === 'fmeditor' || $source === 'fminside')
					&& (preg_match('/^(pa_|ga_|standard_)/', $field)
						|| in_array($field, array('w_staerke','w_technik','w_kondition','potenzial','talent','talent_factor','development_rate','pro_readiness','fminside_rating','fminside_potential','fminside_attributes_json'), true))) {
				return self::decision($source, 'allow', 'Leistungs-, Potenzial- oder Attributwert gehoert zur FM-Datenquelle.');
			}
			if (($source === 'fmeditor' || $source === 'fminside') && $field === 'marktwert') {
				return self::decision('transfermarkt', 'protect', 'Marktwert bleibt Transfermarkt-/Marktwertlogik und wird nicht vom FM-Editor ueberschrieben.');
			}
			if ($source === 'transfermarkt'
					&& in_array($field, array('marktwert','transfermarkt_player_id','picture','position','position_main','position_second','position_third','position_third','nation','geburtstag','height','foot'), true)) {
				return self::decision('transfermarkt', 'allow', 'Profil- oder Marktwertfeld gehoert zur Transfermarkt-Quelle.');
			}
		}
		return self::decision('manual', 'conflict', 'Keine eindeutige Feld-Eigentümerschaft hinterlegt; Import soll dies in der Vorschau als Konflikt zeigen.');
	}

	public static function getDashboard(DbConnection $db) {
		$tablesReady = self::tableExists($db, self::QUEUE_TABLE)
			&& self::tableExists($db, self::QUEUE_ITEM_TABLE)
			&& self::tableExists($db, self::MAPPING_TABLE)
			&& self::tableExists($db, self::FIELD_TABLE);
		$out = array(
			'tables_ready' => $tablesReady,
			'queue_total' => 0,
			'queue_conflicts' => 0,
			'queue_unmapped' => 0,
			'mappings' => 0,
			'field_policies' => 0,
			'queues' => array(),
			'mapping_summary' => array(),
			'field_policies_preview' => self::defaultFieldPolicies(),
		);
		if (!$tablesReady) return $out;
		$out['queue_total'] = self::countRows($db, self::QUEUE_TABLE, '1=1');
		$out['queue_conflicts'] = self::sumColumn($db, self::QUEUE_TABLE, 'conflict_count');
		$out['queue_unmapped'] = self::sumColumn($db, self::QUEUE_TABLE, 'unmapped_count');
		$out['mappings'] = self::countRows($db, self::MAPPING_TABLE, '1=1');
		$out['field_policies'] = self::countRows($db, self::FIELD_TABLE, '1=1');
		$result = $db->querySelect('*', self::QUEUE_TABLE, '1=1 ORDER BY updated_at DESC, id DESC', array(), 8);
		while ($row = $result->fetch_array()) $out['queues'][] = $row;
		$result->free();
		$result = $db->querySelect('source, entity_type, COUNT(*) AS amount', self::MAPPING_TABLE, '1=1 GROUP BY source, entity_type ORDER BY source ASC, entity_type ASC');
		while ($row = $result->fetch_array()) $out['mapping_summary'][] = $row;
		$result->free();
		$out['field_policies_preview'] = array();
		$result = $db->querySelect('*', self::FIELD_TABLE, '1=1 ORDER BY source ASC, entity_type ASC, field_name ASC', array(), 80);
		while ($row = $result->fetch_array()) $out['field_policies_preview'][] = $row;
		$result->free();
		return $out;
	}

	public static function tableExists(DbConnection $db, $table) {
		$table = $db->connection->real_escape_string((string) $table);
		$r = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if (!$r) return false;
		$ok = $r->num_rows > 0;
		$r->free();
		return $ok;
	}

	private static function policy($source, $entityType, $field, $owner, $writePolicy, $description) {
		return array(
			'source' => $source,
			'entity_type' => $entityType,
			'field_name' => $field,
			'owner' => $owner,
			'write_policy' => $writePolicy,
			'description' => $description,
		);
	}

	private static function decision($owner, $policy, $description) {
		return array('owner' => $owner, 'write_policy' => $policy, 'description' => $description);
	}

	private static function loadFieldPolicies(DbConnection $db, $source, $entityType) {
		if (!self::tableExists($db, self::FIELD_TABLE)) return array();
		$out = array();
		$r = $db->querySelect('*', self::FIELD_TABLE, 'source = "%s" AND entity_type = "%s"', array($source, $entityType));
		while ($row = $r->fetch_array()) $out[(string) $row['field_name']] = $row;
		$r->free();
		return $out;
	}

	private static function countRows(DbConnection $db, $table, $where) {
		$r = $db->querySelect('COUNT(*) AS amount', $table, $where);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['amount'] ?? 0);
	}

	private static function sumColumn(DbConnection $db, $table, $column) {
		$r = $db->querySelect('COALESCE(SUM(`' . $column . '`),0) AS amount', $table, '1=1');
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['amount'] ?? 0);
	}

	private static function normalizeSource($source) {
		$source = strtolower(trim((string) $source));
		if ($source === 'fm-editor' || $source === 'fm_editor') return 'fmeditor';
		if ($source === 'fm-inside' || $source === 'fm_inside') return 'fminside';
		return $source !== '' ? $source : 'unknown';
	}

	private static function normalizeEntityType($entityType) {
		$entityType = strtolower(trim((string) $entityType));
		if ($entityType === 'spieler') return 'player';
		if ($entityType === 'verein' || $entityType === 'club') return 'club';
		return $entityType !== '' ? $entityType : 'unknown';
	}

	private static function exec(DbConnection $db, $sql) {
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Import-Governance-Schema konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}
}
