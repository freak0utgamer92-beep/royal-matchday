<?php
/**
 * Stadion-Sponsoring: Naming Rights + Bandenwerbung.
 *
 * - Naming Rights: Einmalzahlung + Saisonbetrag; wirkt auf Stadionanzeige; Laufzeit in Saisons.
 * - Bandenwerbung: Einmalzahlung + Saisonbetrag; Slot-Obergrenze abhängig von Gesamtkapazität.
 *
 * Admin-Pools werden in separaten Tabellen gepflegt.
 */
class StadiumSponsoringDataService {

	const T_SPONSOR = 'stadium_sponsor';
	const T_OFFER = 'stadium_sponsor_offer';
	const T_NAMING = 'stadium_naming_contract';
	const T_AD = 'stadium_ad_contract';
	const T_HISTORY = 'stadium_sponsor_history';
	const T_NOTIFY = 'stadium_sponsor_notify_state';
	const T_COOLDOWN = 'stadium_sponsor_offer_cooldown';
	const T_META = 'stadium_sponsor_meta';

	/** @var bool */
	private static $_schemaEnsured = false;

	private static function columnExists(DbConnection $db, $table, $column) {
		$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
		$column = $db->connection->real_escape_string((string) $column);
		$result = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static $_columnCache = array();

	private static function tableColumns(DbConnection $db, $table) {
		$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
		if (isset(self::$_columnCache[$table])) {
			return self::$_columnCache[$table];
		}
		$columns = array();
		$result = $db->connection->query("SHOW COLUMNS FROM `" . $table . "`");
		if ($result) {
			while ($row = $result->fetch_array()) {
				$columns[(string) ($row['Field'] ?? '')] = true;
			}
			$result->free();
		}
		self::$_columnCache[$table] = $columns;
		return $columns;
	}

	private static function filterExistingColumns(DbConnection $db, $table, array $data) {
		$columns = self::tableColumns($db, $table);
		if (empty($columns)) {
			return $data;
		}
		$filtered = array();
		foreach ($data as $column => $value) {
			if (isset($columns[$column])) {
				$filtered[$column] = $value;
			}
		}
		return $filtered;
	}

	private static function queryInsertExisting(DbConnection $db, $table, array $data) {
		$data = self::filterExistingColumns($db, $table, $data);
		if (!empty($data)) {
			$db->queryInsert($data, $table);
		}
	}

	private static function queryUpdateExisting(DbConnection $db, $table, array $data, $whereCondition, $parameters) {
		$data = self::filterExistingColumns($db, $table, $data);
		if (!empty($data)) {
			$db->queryUpdate($data, $table, $whereCondition, $parameters);
		}
	}

	private static function addColumnIfMissing(DbConnection $db, $table, $column, $definition) {
		if (self::columnExists($db, $table, $column)) {
			return;
		}
		$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
		$columnSafe = preg_replace('/[^A-Za-z0-9_]/', '', (string) $column);
		try {
			$result = $db->connection->query(
				"ALTER TABLE `" . $table . "` ADD COLUMN `" . $columnSafe . "` " . (string) $definition
			);
			if ($result === false && !self::columnExists($db, $table, $columnSafe)) {
				throw new RuntimeException('Spalte ' . $table . '.' . $columnSafe . ' konnte nicht angelegt werden.');
			}
		} catch (Throwable $e) {
			// A concurrent request may have added the same column meanwhile.
			if (!self::columnExists($db, $table, $columnSafe)) {
				throw $e;
			}
		}
	}

	/**
	 * Cooldown-Tabelle immer anlegen (auch wenn ensureSchema bereits lief, z. B. nach Update).
	 */
	private static function ensureMetaTable(DbConnection $db) {
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_META . "` (
				`meta_key` VARCHAR(64) NOT NULL,
				`meta_value` VARCHAR(255) NOT NULL DEFAULT '',
				PRIMARY KEY (`meta_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	private static function getMetaValue(DbConnection $db, $key) {
		self::ensureMetaTable($db);
		$r = $db->querySelect('meta_value', self::T_META, 'meta_key = \'%s\'', (string) $key, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (string) ($row['meta_value'] ?? '') : '';
	}

	private static function setMetaValue(DbConnection $db, $key, $value) {
		self::ensureMetaTable($db);
		$key = (string) $key;
		$exists = $db->querySelect('meta_key', self::T_META, 'meta_key = \'%s\'', $key, 1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) {
			$db->queryUpdate(array('meta_value' => (string) $value), self::T_META, 'meta_key = \'%s\'', $key);
		} else {
			$db->queryInsert(array('meta_key' => $key, 'meta_value' => (string) $value), self::T_META);
		}
	}

	/**
	 * Einmalig: Cooldowns nach fehlerhaftem Massen-Ablehnen (fehlende Tabelle) zurücksetzen.
	 */
	private static function maybeResetDeclineCooldownsOnce(DbConnection $db) {
		if (self::getMetaValue($db, 'decline_cooldown_reset_v2') === '1') {
			return;
		}
		// Tabelle ist vom Aufrufer (ensureCooldownTable) bereits angelegt – kein ensureCooldownTable() hier (Endlosschleife).
		@$db->connection->query('DELETE FROM `' . self::T_COOLDOWN . '`');
		self::setMetaValue($db, 'decline_cooldown_reset_v2', '1');
	}

	private static function ensureCooldownTable(DbConnection $db) {
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_COOLDOWN . "` (
				`team_id` INT(10) UNSIGNED NOT NULL,
				`sponsor_type` ENUM('naming','ads') NOT NULL,
				`slot_index` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`next_offer_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`team_id`,`sponsor_type`,`slot_index`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::maybeResetDeclineCooldownsOnce($db);
	}

	/** Frühester Zeitpunkt (Unix), ab dem wieder Angebote möglich sind (0 = kein Cooldown). */
	public static function getEarliestOfferCooldownEnd(DbConnection $db, $teamId) {
		self::ensureCooldownTable($db);
		$teamId = (int) $teamId;
		$now = (int) getNowAsTimestamp();
		$r = $db->querySelect(
			'MIN(next_offer_at) AS ts',
			self::T_COOLDOWN,
			'team_id = %d AND next_offer_at > %d',
			array($teamId, $now),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return $row ? max(0, (int) ($row['ts'] ?? 0)) : 0;
	}

	public static function clearExpiredOfferCooldowns(DbConnection $db) {
		self::ensureCooldownTable($db);
		$now = (int) getNowAsTimestamp();
		$db->queryDelete(self::T_COOLDOWN, 'next_offer_at > 0 AND next_offer_at <= %d', $now);
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		self::ensureCooldownTable($db);
		if (self::$_schemaEnsured) {
			return;
		}
		self::$_schemaEnsured = true;

		// Sponsor pool (admin-managed)
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_SPONSOR . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`source_key` VARCHAR(190) NOT NULL DEFAULT '',
				`source_status` VARCHAR(16) NOT NULL DEFAULT 'custom',
				`country_code` VARCHAR(8) NOT NULL DEFAULT '',
				`country_name` VARCHAR(64) NOT NULL DEFAULT '',
				`league_name` VARCHAR(96) NOT NULL DEFAULT '',
				`league_level` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`sponsor_type` ENUM('naming','ads') NOT NULL,
				`name` VARCHAR(128) NOT NULL,
				`logo` VARCHAR(128) DEFAULT NULL,
				`naming_pattern` VARCHAR(128) NOT NULL DEFAULT '{SPONSOR} Arena',
				`min_capacity` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`value_min` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`value_max` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`per_home_match_min` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`per_home_match_max` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`min_duration_matches` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1,
				`max_duration_matches` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 5,
				`active` TINYINT(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_type_active` (`sponsor_type`,`active`),
				KEY `idx_min_cap` (`min_capacity`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// Team offers (expire after N days)
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_OFFER . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`sponsor_type` ENUM('naming','ads') NOT NULL,
				`sponsor_id` INT(10) UNSIGNED NOT NULL,
				`slot_index` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`amount_once` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`amount_per_home_match` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`duration_home_matches` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1,
				`created_at` INT(10) UNSIGNED NOT NULL,
				`expires_at` INT(10) UNSIGNED NOT NULL,
				`negotiation_round` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_team_type` (`team_id`,`sponsor_type`),
				KEY `idx_expires` (`expires_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// Active naming contract (0 or 1 per team)
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_NAMING . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`sponsor_id` INT(10) UNSIGNED NOT NULL,
				`display_name` VARCHAR(128) NOT NULL,
				`amount_once` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`amount_per_season` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`duration_seasons` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1,
				`total_earned` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`fan_penalty` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`remaining_home_matches` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`last_processed_season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`started_at` INT(10) UNSIGNED NOT NULL,
				`active` TINYINT(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_team_active` (`team_id`,`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// Active ad contracts (multiple slots per team)
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_AD . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`sponsor_id` INT(10) UNSIGNED NOT NULL,
				`slot_index` SMALLINT(5) UNSIGNED NOT NULL,
				`amount_once` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`amount_per_home_match` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`remaining_home_matches` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`duration_seasons` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1,
				`total_earned` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`last_processed_season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`started_at` INT(10) UNSIGNED NOT NULL,
				`active` TINYINT(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_team_slot_active` (`team_id`,`slot_index`,`active`),
				KEY `idx_team_active` (`team_id`,`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// Simple history log (admin monitoring)
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_HISTORY . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`sponsor_type` ENUM('naming','ads') NOT NULL,
				`sponsor_id` INT(10) UNSIGNED NOT NULL,
				`slot_index` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`amount_once` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`amount_per_home_match` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`duration_home_matches` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`display_name` VARCHAR(128) NOT NULL DEFAULT '',
				`total_earned` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`started_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`ended_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_team` (`team_id`),
				KEY `idx_type` (`sponsor_type`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// Backward-compatible schema extensions. Explicit existence checks are
		// required because mysqli strict mode turns duplicate columns into exceptions.
		self::addColumnIfMissing($db, self::T_SPONSOR, 'source_key', "VARCHAR(190) NOT NULL DEFAULT '' AFTER `id`");
		self::addColumnIfMissing($db, self::T_SPONSOR, 'source_status', "VARCHAR(16) NOT NULL DEFAULT 'custom' AFTER `source_key`");
		self::addColumnIfMissing($db, self::T_SPONSOR, 'country_code', "VARCHAR(8) NOT NULL DEFAULT '' AFTER `source_status`");
		self::addColumnIfMissing($db, self::T_SPONSOR, 'country_name', "VARCHAR(64) NOT NULL DEFAULT '' AFTER `country_code`");
		self::addColumnIfMissing($db, self::T_SPONSOR, 'league_name', "VARCHAR(96) NOT NULL DEFAULT '' AFTER `country_name`");
		self::addColumnIfMissing($db, self::T_SPONSOR, 'league_level', "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0 AFTER `league_name`");
		self::addColumnIfMissing(
			$db,
			self::T_SPONSOR,
			'naming_pattern',
			"VARCHAR(128) NOT NULL DEFAULT '{SPONSOR} Arena' AFTER `logo`"
		);
		self::addColumnIfMissing(
			$db,
			self::T_OFFER,
			'amount_once',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `slot_index`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_OFFER,
			'negotiation_round',
			'TINYINT(3) UNSIGNED NOT NULL DEFAULT 0 AFTER `expires_at`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_NAMING,
			'amount_once',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `display_name`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_NAMING,
			'amount_per_season',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `amount_once`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_NAMING,
			'duration_seasons',
			'SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1 AFTER `amount_per_season`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_NAMING,
			'total_earned',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `duration_seasons`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_AD,
			'amount_once',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `slot_index`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_AD,
			'duration_seasons',
			'SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1 AFTER `remaining_home_matches`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_HISTORY,
			'amount_once',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `slot_index`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_HISTORY,
			'display_name',
			"VARCHAR(128) NOT NULL DEFAULT '' AFTER `duration_home_matches`"
		);
		self::addColumnIfMissing(
			$db,
			self::T_HISTORY,
			'total_earned',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `display_name`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_HISTORY,
			'started_at',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `total_earned`'
		);
		@$db->connection->query("UPDATE `" . self::T_SPONSOR . "` SET min_duration_matches = GREATEST(1, ROUND(min_duration_matches / 22)), max_duration_matches = GREATEST(1, ROUND(max_duration_matches / 22)) WHERE min_duration_matches > 10 OR max_duration_matches > 20");
		@$db->connection->query("UPDATE `" . self::T_OFFER . "` SET duration_home_matches = GREATEST(1, ROUND(duration_home_matches / 22)) WHERE duration_home_matches > 20");
		@$db->connection->query("UPDATE `" . self::T_NAMING . "` SET remaining_home_matches = GREATEST(1, ROUND(remaining_home_matches / 22)), duration_seasons = GREATEST(1, ROUND(duration_seasons / 22)) WHERE remaining_home_matches > 20 OR duration_seasons > 20");
		@$db->connection->query("UPDATE `" . self::T_AD . "` SET remaining_home_matches = GREATEST(1, ROUND(remaining_home_matches / 22)) WHERE remaining_home_matches > 20");
		foreach ([self::T_NAMING=>['team_active','team_id,active'],self::T_AD=>['team_slot_active','team_id,slot_index,active']] as $table=>[$index,$columns]) {
			$current = $db->connection->query("SHOW INDEX FROM $table");
			$indexes = array_column($current->fetch_all(MYSQLI_ASSOC),'Key_name');
			$current->free();
			if (in_array('uniq_'.$index,$indexes,true)) $db->connection->query("ALTER TABLE $table DROP INDEX uniq_$index");
			if (!in_array('idx_'.$index,$indexes,true)) $db->connection->query("ALTER TABLE $table ADD INDEX idx_$index ($columns)");
		}
		self::addColumnIfMissing(
			$db,
			self::T_NAMING,
			'last_processed_season_id',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `remaining_home_matches`'
		);
		self::addColumnIfMissing(
			$db,
			self::T_AD,
			'last_processed_season_id',
			'INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `total_earned`'
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_NOTIFY . "` (
				`team_id` INT(10) UNSIGNED NOT NULL,
				`last_naming_offer_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`last_notified_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`last_notified_signature` VARCHAR(96) NOT NULL DEFAULT '',
				PRIMARY KEY (`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::addColumnIfMissing(
			$db,
			self::T_NOTIFY,
			'last_notified_signature',
			"VARCHAR(96) NOT NULL DEFAULT '' AFTER `last_notified_at`"
		);

		self::ensureDefaultSponsorPool($db);
	}

	/** Installiert den festen landestypischen Pool genau einmal. */
	public static function ensureDefaultSponsorPool(DbConnection $db) {
		return self::replaceWithCanonicalSponsorPool($db, false);
	}

	public static function replaceWithCanonicalSponsorPool(DbConnection $db, $force = false) {
		$marker = 'canonical_stadium_sponsor_pool_v1300';
		if (!$force && self::getMetaValue($db, $marker) === '1') {
			return 1300;
		}
		$dataFile = __DIR__ . '/StadiumSponsorCanonicalPoolData.php';
		if (!class_exists('StadiumSponsorCanonicalPoolData', false) && is_file($dataFile)) {
			require_once $dataFile;
		}
		if (!class_exists('StadiumSponsorCanonicalPoolData', false)) {
			throw new RuntimeException('Die Installationsdaten für die 1.300 Stadion-Sponsoren fehlen.');
		}
		$rows = StadiumSponsorCanonicalPoolData::rows();
		if (count($rows) !== 1300) {
			throw new RuntimeException('Der feste Stadion-Sponsorenbestand muss genau 1.300 Einträge enthalten.');
		}
		$connection = $db->connection;
		$transactionStarted = method_exists($connection, 'begin_transaction') ? $connection->begin_transaction() : false;
		try {
			if (!$connection->query('DELETE FROM `' . self::T_OFFER . '`')) {
				throw new RuntimeException('Alte Stadion-Sponsorangebote konnten nicht entfernt werden.');
			}
			if (!$connection->query('DELETE FROM `' . self::T_COOLDOWN . '`')) {
				throw new RuntimeException('Alte Stadion-Sponsor-Cooldowns konnten nicht entfernt werden.');
			}
			if (!$connection->query('UPDATE `' . self::T_SPONSOR . '` SET `active`=0')) {
				throw new RuntimeException('Der bisherige Stadion-Sponsorenbestand konnte nicht deaktiviert werden.');
			}
			$deleteSql = 'DELETE S FROM `' . self::T_SPONSOR . '` S '
				. 'LEFT JOIN `' . self::T_NAMING . '` N ON N.sponsor_id=S.id '
				. 'LEFT JOIN `' . self::T_AD . '` A ON A.sponsor_id=S.id '
				. 'LEFT JOIN `' . self::T_HISTORY . '` H ON H.sponsor_id=S.id '
				. 'WHERE N.id IS NULL AND A.id IS NULL AND H.id IS NULL';
			if (!$connection->query($deleteSql)) {
				throw new RuntimeException('Nicht mehr verwendete Stadion-Sponsoren konnten nicht ersetzt werden.');
			}
			$columns = array('source_key','source_status','country_code','country_name','league_name','league_level','sponsor_type','name','logo','naming_pattern','min_capacity','value_min','value_max','per_home_match_min','per_home_match_max','min_duration_matches','max_duration_matches','active');
			foreach (array_chunk($rows, 100) as $chunk) {
				$values = array();
				foreach ($chunk as $record) {
					$escaped = array();
					foreach ($columns as $column) {
						$escaped[] = "'" . $connection->real_escape_string((string) ($record[$column] ?? '')) . "'";
					}
					$values[] = '(' . implode(',', $escaped) . ')';
				}
				$sql = 'INSERT INTO `' . self::T_SPONSOR . '` (`' . implode('`,`', $columns) . '`) VALUES ' . implode(',', $values);
				if (!$connection->query($sql)) {
					throw new RuntimeException('Der neue Stadion-Sponsorenbestand konnte nicht importiert werden: ' . $connection->error);
				}
			}
			self::setMetaValue($db, $marker, '1');
			if ($transactionStarted) {
				$connection->commit();
			}
		} catch (Throwable $exception) {
			if ($transactionStarted) {
				$connection->rollback();
			}
			throw $exception;
		}
		return count($rows);
	}

	/**
	 * Stellt fälschlich beendete Bandenverträge wieder her (active=0, aber Restlaufzeit > 0).
	 */
	public static function repairInactiveAdContractsWithRemaining(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$res = $db->querySelect('id', self::T_AD, 'team_id = %d AND active = 0 AND remaining_home_matches > 0', $teamId);
		$fixed = 0;
		while ($row = $res->fetch_array()) {
			$db->queryUpdate(array('active' => '1'), self::T_AD, 'id = %d', (int) ($row['id'] ?? 0));
			$fixed++;
		}
		$res->free();
		return $fixed;
	}

	public static function offerRejectCooldownSeconds() {
		$hours = max(1, (int) getConfig('stadium_sponsoring_offer_reject_hours', 24));
		return $hours * 3600;
	}

	private static function offerNotifySignature(array $offer) {
		$type = (($offer['sponsor_type'] ?? '') === 'ads') ? 'ads' : 'naming';
		$slot = (int) ($offer['slot_index'] ?? 0);
		$id = (int) ($offer['id'] ?? 0);
		return $type . ':' . $slot . ':' . $id;
	}

	public static function isOfferSlotOnCooldown(DbConnection $db, $teamId, $sponsorType, $slotIndex = 0) {
		self::ensureCooldownTable($db);
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$sponsorType = ($sponsorType === 'ads') ? 'ads' : 'naming';
		$slotIndex = (int) $slotIndex;
		$r = $db->querySelect('next_offer_at', self::T_COOLDOWN,
			'team_id = %d AND sponsor_type = \'%s\' AND slot_index = %d',
			array($teamId, $sponsorType, $slotIndex),
			1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return false;
		}
		return (int) ($row['next_offer_at'] ?? 0) > (int) getNowAsTimestamp();
	}

	private static function setOfferSlotCooldown(DbConnection $db, $teamId, $sponsorType, $slotIndex, $nextOfferAt) {
		self::ensureCooldownTable($db);
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$sponsorType = ($sponsorType === 'ads') ? 'ads' : 'naming';
		$slotIndex = (int) $slotIndex;
		$nextOfferAt = (int) $nextOfferAt;
		$exists = $db->querySelect('team_id', self::T_COOLDOWN,
			'team_id = %d AND sponsor_type = \'%s\' AND slot_index = %d',
			array($teamId, $sponsorType, $slotIndex),
			1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) {
			$db->queryUpdate(
				array('next_offer_at' => (string) $nextOfferAt),
				self::T_COOLDOWN,
				'team_id = %d AND sponsor_type = \'%s\' AND slot_index = %d',
				array($teamId, $sponsorType, $slotIndex)
			);
		} else {
			$db->queryInsert(array(
				'team_id' => (string) $teamId,
				'sponsor_type' => $sponsorType,
				'slot_index' => (string) $slotIndex,
				'next_offer_at' => (string) $nextOfferAt,
			), self::T_COOLDOWN);
		}
	}

	/**
	 * Angebot ablehnen; neues Angebot erst nach Cooldown (Konfig: stadium_sponsoring_offer_reject_hours).
	 */
	public static function declineOffer(WebSoccer $websoccer, DbConnection $db, $teamId, $offerId) {
		self::ensureCooldownTable($db);
		self::ensureSchema($db);
		self::lockedForClub($db,(int)$teamId,static function () use ($websoccer,$db,$teamId,$offerId) {
			self::declineOfferLocked($websoccer,$db,(int)$teamId,(int)$offerId);
		});
	}

	private static function declineOfferLocked(WebSoccer $websoccer, DbConnection $db, int $teamId, int $offerId) {
		$teamId = (int) $teamId;
		$offerId = (int) $offerId;
		if ($teamId < 1 || $offerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$r = $db->querySelect('*', self::T_OFFER, 'id = %d AND team_id = %d', array($offerId, $teamId), 1);
		$offer = $r->fetch_array();
		$r->free();
		if (!$offer) {
			throw new Exception(getMessage('stadium_sponsor_err_offer_expired'));
		}
		$type = (($offer['sponsor_type'] ?? '') === 'ads') ? 'ads' : 'naming';
		$slot = (int) ($offer['slot_index'] ?? 0);
		self::recordMailboxOutcome($db,$teamId,$offerId,'declined');
		$db->queryDelete(self::T_OFFER, 'id = %d AND team_id = %d', array($offerId, $teamId));
		$nextAt = (int) $websoccer->getNowAsTimestamp() + self::offerRejectCooldownSeconds();
		self::setOfferSlotCooldown($db, $teamId, $type, $slot, $nextAt);
	}

	public static function isNamingEnabled() {
		return ((int) getConfig('stadium_sponsoring_naming_enabled', 1) === 1);
	}

	public static function isAdsEnabled() {
		return ((int) getConfig('stadium_sponsoring_ads_enabled', 1) === 1);
	}

	public static function offerValidDays() {
		return max(1, min(14, (int) getConfig('stadium_sponsoring_offer_valid_days', 3)));
	}

	public static function namingMinCapacity() {
		return max(0, (int) getConfig('stadium_sponsoring_naming_min_capacity', 20000));
	}

	public static function adsMinCapacity() {
		return max(0, (int) getConfig('stadium_sponsoring_ads_min_capacity', 5000));
	}

	public static function fanPenaltyMin() {
		return max(0, (int) getConfig('stadium_sponsoring_fan_penalty_min', 2));
	}

	public static function fanPenaltyMax() {
		return max(self::fanPenaltyMin(), (int) getConfig('stadium_sponsoring_fan_penalty_max', 8));
	}

	/** @return int */
	public static function calculateAdSlotsFromCapacity($capacity) {
		$cap = max(0, (int) $capacity);
		if ($cap < 1) {
			return 0;
		}
		if ($cap < 25000) {
			return 6;
		}
		if ($cap < 45000) {
			return 8;
		}
		if ($cap < 65000) {
			return 10;
		}
		return 12;
	}

	/** @return array<string,mixed>|null */
	public static function getActiveNamingContract(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$from = self::T_NAMING . ' AS C LEFT JOIN ' . self::T_SPONSOR . ' AS S ON S.id = C.sponsor_id';
		$r = $db->querySelect('C.*,S.name AS sponsor_name,S.logo AS sponsor_logo', $from, 'C.team_id = %d AND C.active = 1', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getActiveAdContracts(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$from = self::T_AD . ' AS C LEFT JOIN ' . self::T_SPONSOR . ' AS S ON S.id = C.sponsor_id';
		$res = $db->querySelect('C.*,S.name AS sponsor_name,S.logo AS sponsor_logo', $from, 'C.team_id = %d AND C.active = 1 ORDER BY C.slot_index ASC', $teamId);
		$rows = array();
		while ($row = $res->fetch_array()) {
			if (!strlen(trim((string) ($row['sponsor_name'] ?? '')))) {
				$row['sponsor_name'] = 'Sponsor #' . (int) ($row['sponsor_id'] ?? 0);
			}
			$row['slot_index'] = (int) ($row['slot_index'] ?? 0);
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	/** @return array<string,mixed>|null */
	public static function getOffer(DbConnection $db, $teamId, $sponsorType, $slotIndex = 0) {
		self::ensureSchema($db);
		$sponsorType = ($sponsorType === 'ads') ? 'ads' : 'naming';
		$slotIndex = (int) $slotIndex;
		$now = getNowAsTimestamp();
		$from = self::T_OFFER . ' AS O INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id = O.sponsor_id';
		$r = $db->querySelect('O.*,S.name AS sponsor_name,S.logo AS sponsor_logo,S.naming_pattern', $from,
			'O.team_id = %d AND O.sponsor_type = \'%s\' AND O.slot_index = %d AND O.expires_at > %d ORDER BY O.id DESC',
			array((int) $teamId, $sponsorType, $slotIndex, $now),
			1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	/** @return array<string,mixed>|null */
	public static function getOrCreateOffer(WebSoccer $websoccer, DbConnection $db, $teamId, $sponsorType, $slotIndex, $capacityTotal) {
		self::ensureSchema($db);
		self::clearExpiredOfferCooldowns($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) return null;
		$sponsorType = ($sponsorType === 'ads') ? 'ads' : 'naming';
		$slotIndex = (int) $slotIndex;

		$existing = self::getOffer($db, $teamId, $sponsorType, $slotIndex);
		if ($existing) {
			return $existing;
		}
		if (self::isOfferSlotOnCooldown($db, $teamId, $sponsorType, $slotIndex)) {
			return null;
		}

		$now = $websoccer->getNowAsTimestamp();
		$expiresAt = $now + self::offerValidDays() * 86400;
		$cap = max(0, (int) $capacityTotal);

		$scope = self::getTeamSponsorScope($db, $teamId);
		$where = "sponsor_type = '%s' AND active = 1 AND min_capacity <= %d"
			. " AND (country_code = '' OR country_code = '%s')"
			. ' AND (league_level = 0 OR league_level = %d)';
		$res = $db->querySelect('*', self::T_SPONSOR, $where, array($sponsorType, $cap, $scope['country_code'], $scope['league_level']), 0);
		$pool = array();
		$fallbackPool = array();
		while ($row = $res->fetch_array()) {
			if ((string) ($row['country_code'] ?? '') === $scope['country_code']
					&& (int) ($row['league_level'] ?? 0) === $scope['league_level']) {
				$pool[] = $row;
			} else {
				$fallbackPool[] = $row;
			}
		}
		$res->free();
		if (!count($pool)) {
			$pool = $fallbackPool;
		}
		if (!count($pool)) {
			return null;
		}
		$pick = $pool[array_rand($pool)];
		$sid = (int) ($pick['id'] ?? 0);
		if ($sid < 1) return null;

		$minDur = max(1, (int) ($pick['min_duration_matches'] ?? 1));
		$maxDur = max($minDur, (int) ($pick['max_duration_matches'] ?? 5));
		$dur = mt_rand($minDur, $maxDur);

		$score = self::calculateClubOfferScore($db, $teamId, $cap);
		$minV = (int) ($pick['value_min'] ?? 0);
		$maxV = max($minV, (int) ($pick['value_max'] ?? 0));
		$minP = (int) ($pick['per_home_match_min'] ?? 0);
		$maxP = max($minP, (int) ($pick['per_home_match_max'] ?? 0));
		$amountOnce = self::valueWithinRange($minV, $maxV, $score);
		$amountPer = self::valueWithinRange($minP, $maxP, $score);

		self::queryInsertExisting($db, self::T_OFFER, array(
			'team_id' => (string) $teamId,
			'sponsor_type' => $sponsorType,
			'sponsor_id' => (string) $sid,
			'slot_index' => (string) max(0, $slotIndex),
			'amount_once' => (string) max(0, $amountOnce),
			'amount_per_home_match' => (string) max(0, $amountPer),
			'duration_home_matches' => (string) max(1, $dur),
			'created_at' => (string) $now,
			'expires_at' => (string) $expiresAt,
		));

		return self::getOffer($db, $teamId, $sponsorType, $slotIndex);
	}

	private static function getTeamSponsorScope(DbConnection $db, $teamId) {
		$fields = 'L.land,L.name AS league_name';
		if (self::columnExists($db, 'liga', 'country_code')) {
			$fields .= ',L.country_code';
		}
		if (self::columnExists($db, 'liga', 'league_level')) {
			$fields .= ',L.league_level';
		}
		$res = $db->querySelect($fields, 'verein AS V INNER JOIN liga AS L ON L.id=V.liga_id', 'V.id = %d', (int) $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		$countrySource = trim((string) ($row['country_code'] ?? ''));
		if ($countrySource === '') {
			$countrySource = (string) ($row['land'] ?? '');
		}
		if (class_exists('SponsorsDataService')) {
			$countryCode = SponsorsDataService::normalizeCountryCodeForSponsor($countrySource);
		} else {
			$map = array('deutschland'=>'DE','england'=>'GB','frankreich'=>'FR','italien'=>'IT','niederlande'=>'NL','portugal'=>'PT','spanien'=>'ES');
			$key = strtolower(trim($countrySource));
			$countryCode = isset($map[$key]) ? $map[$key] : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $countrySource), 0, 2));
		}
		$leagueLevel = max(0, (int) ($row['league_level'] ?? 0));
		if ($leagueLevel < 1) {
			$name = strtolower((string) ($row['league_name'] ?? ''));
			if (strpos($name, '3. liga') !== false || strpos($name, '3_liga') !== false) {
				$leagueLevel = 3;
			} elseif (preg_match('/(^|[^0-9])2([^0-9]|$)|championship|ligue 2|serie b|segunda/', $name)) {
				$leagueLevel = 2;
			} else {
				$leagueLevel = 1;
			}
		}
		return array('country_code' => $countryCode, 'league_level' => $leagueLevel);
	}

	private static function calculateClubOfferScore(DbConnection $db, $teamId, $capacity) {
		$capacityScore = min(1, max(0, (int) $capacity) / 70000);
		$marketValue = 0;
		try {
			$r = $db->querySelect('COALESCE(SUM(marktwert),0) AS value', 'spieler', 'verein_id = %d AND status = 1', (int) $teamId, 1);
			$row = $r->fetch_array();
			$r->free();
			$marketValue = max(0, (int) ($row['value'] ?? 0));
		} catch (Throwable $e) {
			$marketValue = 0;
		}
		$valueScore = min(1, log(1 + ($marketValue / 1000000), 10) / 3);
		return max(0.12, min(0.98, $capacityScore * 0.45 + $valueScore * 0.55));
	}

	private static function valueWithinRange($minimum, $maximum, $score) {
		$minimum = max(0, (int) $minimum);
		$maximum = max($minimum, (int) $maximum);
		if ($maximum === $minimum) {
			return $minimum;
		}
		$position = max(0, min(1, (float) $score + (mt_rand(-8, 8) / 100)));
		return (int) round($minimum + (($maximum - $minimum) * $position));
	}

	public static function getHistory(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$from = self::T_HISTORY . ' AS H LEFT JOIN ' . self::T_SPONSOR . ' AS S ON S.id = H.sponsor_id';
		$res = $db->querySelect('H.*,S.name AS sponsor_name,S.logo AS sponsor_logo', $from, 'H.team_id = %d ORDER BY H.ended_at DESC,H.id DESC', (int) $teamId, 100);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$row['contract_total'] = max(0, (int) ($row['amount_once'] ?? 0) + (int) ($row['total_earned'] ?? 0));
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function negotiateOffer(WebSoccer $websoccer, DbConnection $db, $teamId, $offerId, array $request) {
		self::ensureSchema($db);
		$now = (int) $websoccer->getNowAsTimestamp();
		$from = self::T_OFFER . ' AS O INNER JOIN ' . self::T_SPONSOR . ' AS S ON S.id = O.sponsor_id';
		$r = $db->querySelect('O.*,S.value_min,S.value_max,S.per_home_match_min,S.per_home_match_max,S.min_duration_matches,S.max_duration_matches', $from, 'O.id = %d AND O.team_id = %d', array((int) $offerId, (int) $teamId), 1);
		$offer = $r->fetch_array();
		$r->free();
		if (!$offer || (int) ($offer['expires_at'] ?? 0) <= $now) {
			throw new Exception(getMessage('stadium_sponsor_err_offer_expired'));
		}
		$round = (int) ($offer['negotiation_round'] ?? 0);
		if ($round >= 3) {
			throw new Exception(getMessage('stadium_sponsor_negotiation_final'));
		}
		$currentOnce = max(0, (int) ($offer['amount_once'] ?? 0));
		$currentAnnual = max(0, (int) ($offer['amount_per_home_match'] ?? 0));
		$currentDuration = max(1, (int) ($offer['duration_home_matches'] ?? 1));
		$wantedOnce = max(0, (int) ($request['amount_once'] ?? $currentOnce));
		$wantedAnnual = max(0, (int) ($request['amount_per_season'] ?? $currentAnnual));
		$wantedDuration = max(1, (int) ($request['duration_seasons'] ?? $currentDuration));
		$maxOnce = max((int) ($offer['value_max'] ?? 0), $currentOnce);
		$maxAnnual = max((int) ($offer['per_home_match_max'] ?? 0), $currentAnnual);
		$maxDuration = max((int) ($offer['max_duration_matches'] ?? 1), $currentDuration);
		$aggression = 0.0;
		if ($currentOnce > 0) $aggression += max(0, ($wantedOnce - $currentOnce) / $currentOnce);
		if ($currentAnnual > 0) $aggression += max(0, ($wantedAnnual - $currentAnnual) / $currentAnnual);
		$aggression += max(0, ($wantedDuration - $maxDuration) / max(1, $maxDuration));
		$chance = max(8, min(95, (int) round(88 - ($aggression * 115) - ($round * 12))));
		$withinSponsorLimits = $wantedOnce <= (int) round($maxOnce * 1.08)
			&& $wantedAnnual <= (int) round($maxAnnual * 1.08)
			&& $wantedDuration <= $maxDuration;
		$accepted = $withinSponsorLimits && mt_rand(1, 100) <= $chance;

		if (!$accepted) {
			$withdrawChance = min(90, max(0, (int) round(($aggression - 0.55) * 48) + ($round * 12)));
			if ($aggression >= 2.0 || ($withdrawChance > 0 && mt_rand(1, 100) <= $withdrawChance)) {
				$db->queryDelete(self::T_OFFER, 'id = %d AND team_id = %d', array((int) $offerId, (int) $teamId));
				self::setOfferSlotCooldown(
					$db,
					(int) $teamId,
					(($offer['sponsor_type'] ?? '') === 'ads') ? 'ads' : 'naming',
					(int) ($offer['slot_index'] ?? 0),
					$now + self::offerRejectCooldownSeconds()
				);
				return array('accepted' => false, 'withdrawn' => true, 'chance' => $chance, 'round' => $round + 1, 'final' => true);
			}
		}

		if ($accepted) {
			// An accepted counteroffer must be stored exactly as shown to the manager.
			$newOnce = $wantedOnce;
			$newAnnual = $wantedAnnual;
			$newDuration = $wantedDuration;
			$newRound = 3;
		} else {
			$factor = max(0.2, 0.58 - ($round * 0.12));
			$newOnce = min((int) round($maxOnce * 1.08), (int) round($currentOnce + (($wantedOnce - $currentOnce) * $factor)));
			$newAnnual = min((int) round($maxAnnual * 1.08), (int) round($currentAnnual + (($wantedAnnual - $currentAnnual) * $factor)));
			$newDuration = min($maxDuration, max(1, (int) round($currentDuration + (($wantedDuration - $currentDuration) * $factor))));
			$newRound = $round + 1;
		}
		self::queryUpdateExisting($db, self::T_OFFER, array(
			'amount_once' => (string) max(0, $newOnce),
			'amount_per_home_match' => (string) max(0, $newAnnual),
			'duration_home_matches' => (string) max(1, $newDuration),
			'negotiation_round' => (string) $newRound,
		), 'id = %d AND team_id = %d', array((int) $offerId, (int) $teamId));
		return array('accepted' => $accepted, 'withdrawn' => false, 'chance' => $chance, 'round' => $round + 1, 'final' => $newRound >= 3);
	}

	/**
	 * Push + Benachrichtigung bei neuem Stadion-Sponsor-Angebot (Naming oder Bande).
	 *
	 * @param array<string,mixed> $offer
	 */
	public static function notifyTeamAboutStadiumOffer(WebSoccer $websoccer, DbConnection $db, $teamId, array $offer) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$offerId = (int) ($offer['id'] ?? 0);
		if ($teamId < 1 || $offerId < 1) {
			return;
		}

		$signature = self::offerNotifySignature($offer);
		$stateRes = $db->querySelect('last_notified_signature,last_naming_offer_id,last_notified_at', self::T_NOTIFY, 'team_id = %d', $teamId, 1);
		$state = $stateRes->fetch_array();
		$stateRes->free();
		if ($state && (string) ($state['last_notified_signature'] ?? '') === $signature) {
			return;
		}

		$now = (int) $websoccer->getNowAsTimestamp();
		$intervalHours = max(24, (int) getConfig('stadium_sponsoring_notification_interval_hours', 168));
		if ($state && (int) ($state['last_notified_at'] ?? 0) > $now - ($intervalHours * 3600)) {
			return;
		}
		$update = array(
			'last_notified_at' => (string) $now,
			'last_notified_signature' => $signature,
		);
		if (($offer['sponsor_type'] ?? '') === 'naming') {
			$update['last_naming_offer_id'] = (string) $offerId;
		}
		if ($state) {
			$db->queryUpdate($update, self::T_NOTIFY, 'team_id = %d', $teamId);
		} else {
			$update['team_id'] = (string) $teamId;
			$update['last_naming_offer_id'] = (string) (($offer['sponsor_type'] ?? '') === 'naming' ? $offerId : 0);
			$db->queryInsert($update, self::T_NOTIFY);
		}

		$clubRes = $db->querySelect('user_id', 'verein', 'id = %d AND user_id IS NOT NULL AND user_id > 0', $teamId, 1);
		$club = $clubRes->fetch_array();
		$clubRes->free();
		$userId = (int) ($club['user_id'] ?? 0);
		if ($userId < 1 || !class_exists('NotificationsDataService')) {
			return;
		}

		$partner = trim((string) ($offer['sponsor_name'] ?? ''));
		if ($partner === '') {
			$partner = '#' . (int) ($offer['sponsor_id'] ?? 0);
		}
		$isNaming = (($offer['sponsor_type'] ?? '') === 'naming');
		$msgKey = $isNaming ? 'stadium_notification_naming_offer' : 'stadium_notification_ads_offer';
		if (empty($offer['sponsor_name'])) $offer['sponsor_name'] = $partner;
		$msgData = ['partner'=>$partner,'mail_stadium_offers'=>[self::mailboxOffer($offer)]];
		if (!$isNaming) {
			$msgData['slot'] = (string) (int) ($offer['slot_index'] ?? 0);
		}
		NotificationsDataService::createNotification(
			$websoccer,
			$db,
			$userId,
			$msgKey,
			$msgData,
			'stadium',
			'stadium',
			'stadium_tab=sponsoring',
			$teamId
		);
	}

	/** @deprecated use notifyTeamAboutStadiumOffer */
	public static function notifyTeamAboutStadiumNamingOffer(WebSoccer $websoccer, DbConnection $db, $teamId, array $offer) {
		self::notifyTeamAboutStadiumOffer($websoccer, $db, $teamId, $offer);
	}

	/**
	 * Prüft offene Stadion-Sponsor-Angebote und sendet ggf. Benachrichtigungen (BoardManagementJob).
	 */
	public static function notifyClubsAboutStadiumNamingOffers(WebSoccer $websoccer, DbConnection $db) {
		self::notifyClubsAboutStadiumSponsorOffers($websoccer, $db);
	}

	public static function mailboxOffer(array $offer): array {
		return [
			'id'=>(int)$offer['id'],'name'=>(string)$offer['sponsor_name'],'logo'=>basename((string)($offer['sponsor_logo'] ?? '')),
			'slot'=>$offer['sponsor_type'],'guaranteed'=>(int)$offer['amount_per_home_match'],
			'once'=>(int)$offer['amount_once'],'seasons'=>(int)$offer['duration_home_matches'],'deadline'=>(int)$offer['expires_at'],
		];
	}

	/** Erzeugt offene Stadionangebote und versendet eine Zusammenfassung je Verein. */
	public static function notifyClubsAboutStadiumSponsorOffers(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
		$clubs = $db->querySelect('id,user_id', 'verein', "status='1' AND nationalteam='0' AND user_id>0");
		while ($club = $clubs->fetch_array()) {
			$teamId = (int) ($club['id'] ?? 0);
			$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
			if (!$stadium) continue;
			$capacity = (int) (($stadium['places_stands'] ?? 0) + ($stadium['places_seats'] ?? 0)
				+ ($stadium['places_stands_grand'] ?? 0) + ($stadium['places_seats_grand'] ?? 0)
				+ ($stadium['places_vip'] ?? 0));
			$offers = array();
			if (self::isNamingEnabled() && $capacity >= self::namingMinCapacity()
					&& !self::getActiveNamingContract($db, $teamId)) {
				$offer = self::getOrCreateOffer($websoccer, $db, $teamId, 'naming', 0, $capacity);
				if ($offer) $offers[(int) $offer['id']] = $offer;
			}
			if (self::isAdsEnabled() && $capacity >= self::adsMinCapacity()) {
				$occupied = array();
				foreach (self::getActiveAdContracts($db, $teamId) as $contract) {
					$occupied[(int) ($contract['slot_index'] ?? 0)] = true;
				}
				for ($slot = 1; $slot <= self::calculateAdSlotsFromCapacity($capacity); $slot++) {
					if (isset($occupied[$slot])) continue;
					$offer = self::getOrCreateOffer($websoccer, $db, $teamId, 'ads', $slot, $capacity);
					if ($offer) $offers[(int) $offer['id']] = $offer;
				}
			}
			if (!count($offers)) continue;
			$offerIds = array_keys($offers);
			sort($offerIds, SORT_NUMERIC);
			$signature = 'daily:' . sha1(implode(',', $offerIds));
			$stateResult = $db->querySelect('team_id,last_notified_signature', self::T_NOTIFY, 'team_id = %d', $teamId, 1);
			$state = $stateResult ? $stateResult->fetch_array() : null;
			if ($stateResult) $stateResult->free();
			if ($state && (string) ($state['last_notified_signature'] ?? '') === $signature) continue;
			NotificationsDataService::createNotification(
				$websoccer, $db, (int) $club['user_id'], 'stadium_notification_sponsor_offers',
				['count'=>(string)count($offers),'mail_stadium_offers'=>array_values(array_map([self::class,'mailboxOffer'],$offers))],
				'stadium', 'stadium', 'stadium_tab=sponsoring', $teamId
			);
			$update = array(
				'last_notified_at' => (string) $websoccer->getNowAsTimestamp(),
				'last_notified_signature' => $signature,
			);
			if ($state) {
				$db->queryUpdate($update, self::T_NOTIFY, 'team_id = %d', $teamId);
			} else {
				$update['team_id'] = (string) $teamId;
				$update['last_naming_offer_id'] = '0';
				$db->queryInsert($update, self::T_NOTIFY);
			}
		}
		$clubs->free();
	}

	private static function lockedForClub(DbConnection $db,int $club,callable $work,bool $withinTransaction=false): void {
        if ($withinTransaction) $db->connection->query('SAVEPOINT stadium_sponsor');
        else $db->connection->begin_transaction();
        try {
            $r=$db->querySelect('id,liga_id','verein','id=%d FOR UPDATE',[$club]);
            $team=$r->fetch_assoc();
            $r->free();
            if (!$team) throw new RuntimeException('Verein für Stadion-Sponsoring nicht verfügbar.');
            $work((int)$team['liga_id']);
            if ($withinTransaction) $db->connection->query('RELEASE SAVEPOINT stadium_sponsor');
            else $db->connection->commit();
        } catch (Throwable $error) {
            if ($withinTransaction) {
                $db->connection->query('ROLLBACK TO SAVEPOINT stadium_sponsor');
                $db->connection->query('RELEASE SAVEPOINT stadium_sponsor');
            } else $db->connection->rollback();
            throw $error;
        }
    }

    public static function acceptNamingOffer(WebSoccer $websoccer, DbConnection $db, $teamId, $offerId) {
        self::ensureSchema($db);
        self::lockedForClub($db,(int)$teamId,static fn()=> self::acceptNamingOfferLocked($websoccer,$db,$teamId,$offerId));
    }

    public static function acceptAdOffer(WebSoccer $websoccer, DbConnection $db, $teamId, $offerId, $slotIndex) {
        self::ensureSchema($db);
        self::lockedForClub($db,(int)$teamId,static fn()=> self::acceptAdOfferLocked($websoccer,$db,$teamId,$offerId,$slotIndex));
    }

    public static function processHomeMatch(WebSoccer $websoccer, DbConnection $db, $matchId, $homeTeamId, bool $withinTransaction=false) {
        if ((int)$homeTeamId < 1 || (int)$matchId < 1) return;
        self::ensureSchema($db);
        self::lockedForClub($db,(int)$homeTeamId,static fn($league)=>self::processHomeMatchLocked($websoccer,$db,$matchId,$homeTeamId,$league),$withinTransaction);
    }

    private static function acceptNamingOfferLocked(WebSoccer $websoccer, DbConnection $db, $teamId, $offerId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$offerId = (int) $offerId;
		$now = $websoccer->getNowAsTimestamp();

		$active = self::getActiveNamingContract($db, $teamId);
		if ($active) {
			throw new Exception(getMessage('stadium_sponsor_err_naming_active'));
		}
		$r = $db->querySelect('*', self::T_OFFER, 'id = %d AND team_id = %d AND sponsor_type = \'naming\'', array($offerId, $teamId), 1);
		$offer = $r->fetch_array();
		$r->free();
		if (!$offer || (int) ($offer['expires_at'] ?? 0) <= $now) {
			throw new Exception(getMessage('stadium_sponsor_err_offer_expired'));
		}

		$sponsorId = (int) ($offer['sponsor_id'] ?? 0);
		$sr = $db->querySelect('*', self::T_SPONSOR, 'id = %d AND sponsor_type = \'naming\' AND active = 1', $sponsorId, 1);
		$sponsor = $sr->fetch_array();
		$sr->free();
		if (!$sponsor) {
			throw new Exception(getMessage('stadium_sponsor_err_no_sponsor'));
		}

		$fanPenalty = mt_rand(self::fanPenaltyMin(), self::fanPenaltyMax());
		$sponsorName = trim((string) ($sponsor['name'] ?? ''));
		if ($sponsorName === '') {
			$sponsorName = 'Sponsor';
		}
		$stadiumName = '';
		$stadiumResult = $db->querySelect('S.name', 'stadion AS S INNER JOIN verein AS V ON V.stadion_id = S.id', 'V.id = %d', $teamId, 1);
		$stadiumRow = $stadiumResult->fetch_array();
		$stadiumResult->free();
		$stadiumName = trim((string) ($stadiumRow['name'] ?? ''));
		$pattern = trim((string) ($sponsor['naming_pattern'] ?? ''));
		if ($pattern === '') {
			$pattern = '{SPONSOR} Arena';
		}
		$displayName = trim(str_replace(array('{SPONSOR}', '{STADION}'), array($sponsorName, $stadiumName), $pattern));
		if ($displayName === '') {
			$displayName = $sponsorName . ' Arena';
		}
		$duration = max(1, (int) ($offer['duration_home_matches'] ?? 1));
		$annual = max(0, (int) ($offer['amount_per_home_match'] ?? 0));

		self::queryInsertExisting($db, self::T_NAMING, array(
			'team_id' => (string) $teamId,
			'sponsor_id' => (string) $sponsorId,
			'display_name' => $displayName,
			'amount_once' => (string) max(0, (int) ($offer['amount_once'] ?? 0)),
			'amount_per_season' => (string) $annual,
			'fan_penalty' => (string) $fanPenalty,
			'remaining_home_matches' => (string) $duration,
			'duration_seasons' => (string) $duration,
			'total_earned' => '0',
			'started_at' => (string) $now,
			'active' => '1',
		));

		$once = max(0, (int) ($offer['amount_once'] ?? 0));
		if ($once > 0) {
			BankAccountDataService::bookCredit($websoccer,$db,$teamId,$once,'stadium_naming_rights_subject',$displayName,['source_system'=>'stadium','idempotency_key'=>'stadium:naming:offer:'.$offerId],true);
		}

		// fanbeliebtheit on manager user
		$ur = $db->querySelect('user_id', 'verein', 'id = %d', $teamId, 1);
		$urow = $ur->fetch_array();
		$ur->free();
		$uid = (int) ($urow['user_id'] ?? 0);
		if ($uid > 0) {
			$fr = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $uid, 1);
			$f = $fr->fetch_array();
			$fr->free();
			$cur = $f ? (int) ($f['fanbeliebtheit'] ?? 50) : 50;
			$new = max(1, min(100, $cur - $fanPenalty));
			$db->queryUpdate(array('fanbeliebtheit' => (string) $new), 'user', 'id = %d', $uid);
		}

		self::recordMailboxOutcome($db,$teamId,$offerId,'accepted');
		// consume offer
		$db->queryDelete(self::T_OFFER, 'id = %d', $offerId);
	}

	private static function acceptAdOfferLocked(WebSoccer $websoccer, DbConnection $db, $teamId, $offerId, $slotIndex) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$offerId = (int) $offerId;
		$slotIndex = (int) $slotIndex;
		$now = $websoccer->getNowAsTimestamp();
		$capacityResult = $db->querySelect('S.p_steh + S.p_sitz + S.p_haupt_steh + S.p_haupt_sitz + S.p_vip AS capacity_total', 'stadion AS S INNER JOIN verein AS V ON V.stadion_id = S.id', 'V.id = %d', $teamId, 1);
		$capacityRow = $capacityResult->fetch_array();
		$capacityResult->free();
		$maximumSlots = self::calculateAdSlotsFromCapacity((int) ($capacityRow['capacity_total'] ?? 0));
		if ($slotIndex < 1 || $slotIndex > $maximumSlots) {
			throw new Exception(getMessage('stadium_sponsor_err_slot_taken'));
		}

		$r = $db->querySelect('*', self::T_AD, 'team_id = %d AND slot_index = %d AND active = 1', array($teamId, $slotIndex), 1);
		$existing = $r->fetch_array();
		$r->free();
		if ($existing) {
			throw new Exception(getMessage('stadium_sponsor_err_slot_taken'));
		}

		$r = $db->querySelect('*', self::T_OFFER, 'id = %d AND team_id = %d AND sponsor_type = \'ads\'', array($offerId, $teamId), 1);
		$offer = $r->fetch_array();
		$r->free();
		if (!$offer || (int) ($offer['expires_at'] ?? 0) <= $now) {
			throw new Exception(getMessage('stadium_sponsor_err_offer_expired'));
		}

		$sponsorId = (int) ($offer['sponsor_id'] ?? 0);
		$sr = $db->querySelect('*', self::T_SPONSOR, 'id = %d AND sponsor_type = \'ads\' AND active = 1', $sponsorId, 1);
		$sponsor = $sr->fetch_array();
		$sr->free();
		if (!$sponsor) {
			throw new Exception(getMessage('stadium_sponsor_err_no_sponsor'));
		}

		self::queryInsertExisting($db, self::T_AD, array(
			'team_id' => (string) $teamId,
			'sponsor_id' => (string) $sponsorId,
			'slot_index' => (string) max(1, $slotIndex),
			'amount_once' => (string) max(0, (int) ($offer['amount_once'] ?? 0)),
			'amount_per_home_match' => (string) max(0, (int) ($offer['amount_per_home_match'] ?? 0)),
			'remaining_home_matches' => (string) max(1, (int) ($offer['duration_home_matches'] ?? 1)),
			'duration_seasons' => (string) max(1, (int) ($offer['duration_home_matches'] ?? 1)),
			'total_earned' => '0',
			'started_at' => (string) $now,
			'active' => '1',
		));

		$once = max(0, (int) ($offer['amount_once'] ?? 0));
		if ($once > 0) {
			BankAccountDataService::bookCredit($websoccer,$db,$teamId,$once,'stadium_pitchside_ads_subject',(string)($sponsor['name'] ?? 'Sponsor'),['source_system'=>'stadium','idempotency_key'=>'stadium:ads:offer:'.$offerId],true);
		}

		self::recordMailboxOutcome($db,$teamId,$offerId,'accepted');
		$db->queryDelete(self::T_OFFER, 'id = %d', $offerId);
	}

	private static function recordMailboxOutcome(DbConnection $db,int $club,int $offer,string $status): void {
		if (DatabaseMigrationService::isMigrationApplied($db,'202611280003')) {
			$db->queryInsert(['offer_id'=>$offer,'team_id'=>$club,'status'=>$status],'stadium_sponsor_offer_outcome');
		}
	}

	/**
	 * Wird bei Heimspielen aufgerufen.
	 * Verträge laufen in Saison-Einheiten:
	 * - Auszahlung (Ads) einmal pro Saison
	 * - Laufzeitreduktion einmal pro Saison (Ads + Naming)
	 * - Ende inkl. History, wenn Restlaufzeit 0 erreicht
	 */
	private static function processHomeMatchLocked(WebSoccer $websoccer, DbConnection $db, $matchId, $homeTeamId, int $league) {
		self::ensureSchema($db);
		$homeTeamId = (int) $homeTeamId;
		if ($homeTeamId < 1) return;
		$matchId = (int) $matchId;
		$seasonId = 0;
		if ($matchId > 0) {
			$ms = $db->querySelect('saison_id', 'spiel', 'id = %d', $matchId, 1);
			$mr = $ms->fetch_array();
			$ms->free();
			$seasonId = (int) ($mr['saison_id'] ?? 0);
            if ($seasonId && $league) $seasonId = SeasonCycleService::seasonForLeague($db,$seasonId,$league);
		}

		if ($seasonId < 1) return;
        $seasonIds = SeasonCycleService::seasonIds($db,$seasonId);
        // ads payout + season decrement (once per season; ohne saison_id nicht abbuchen)
		$ads = self::getActiveAdContracts($db, $homeTeamId);
        $canImproveAds=$ads && CampusFacilityOperations::ready($db);
        $campusCards=$canImproveAds ? CampusCenterEffects::operatingCards($db,$homeTeamId) : [];
        $campusLinks=$canImproveAds ? CampusFacilityOperations::synergies($db) : [];
        $advertising=[];
        foreach (['videowall','stadium_wifi'] as $facility) {
            $bonus=min($facility==='videowall' ? 0.03 : 0.01,CampusFacilityOperations::effect($campusCards,'ads',$campusLinks,$facility));
            if ($bonus>0) $advertising[$facility]=$bonus;
        }
		foreach ($ads as $c) {
			if ($seasonId < 1) {
				continue;
			}
			if (in_array((int)($c['last_processed_season_id'] ?? 0),$seasonIds,true)) {
				continue;
			}
			$per = max(0, (int) ($c['amount_per_home_match'] ?? 0));
			if ($per > 0) {
				$sid = (int) ($c['sponsor_id'] ?? 0);
				$sr = $db->querySelect('name', self::T_SPONSOR, 'id = %d', $sid, 1);
				$s = $sr->fetch_array();
				$sr->free();
				$label = $s ? (string) ($s['name'] ?? 'Sponsor') : 'Sponsor';
				BankAccountDataService::bookCredit($websoccer,$db,$homeTeamId,$per,'stadium_pitchside_ads_subject',$label,['source_system'=>'stadium','season_id'=>$seasonId,'idempotency_key'=>'stadium:ads:season:'.(int)$c['id'].':'.$seasonId],true);
                $base=$per;
                foreach ($advertising as $facility=>$rate) {
                    $extra=(int)round($base*$rate);
                    if (!$extra) continue;
                    $id=(int)$campusCards[$facility]['completed']['id'];
                    $name=$facility==='videowall' ? 'Videowand' : 'Stadion-WLAN';
                    BankAccountDataService::bookCredit($websoccer,$db,$homeTeamId,$extra,'stadiumenvironment_matchincome_subject',$name,
                        ['source_system'=>'campus','season_id'=>$seasonId,'reference_type'=>'campus_building','reference_id'=>$id,
                         'idempotency_key'=>"campus:ads:{$c['id']}:$seasonId:$facility"],true);
                    $per+=$extra;
                }
			}
			$rem = max(0, (int) ($c['remaining_home_matches'] ?? 0) - 1);
			$earned = max(0, (int) ($c['total_earned'] ?? 0) + $per);
			$upd = array(
				'remaining_home_matches' => (string) $rem,
				'total_earned' => (string) $earned
			);
			if ($seasonId > 0) {
				$upd['last_processed_season_id'] = (string) $seasonId;
			}
			if ($rem <= 0) {
				$upd['active'] = '0';
				self::queryInsertExisting($db, self::T_HISTORY, array(
					'team_id' => (string) $homeTeamId,
					'sponsor_type' => 'ads',
					'sponsor_id' => (string) (int) ($c['sponsor_id'] ?? 0),
					'slot_index' => (string) (int) ($c['slot_index'] ?? 0),
					'amount_once' => (string) max(0, (int) ($c['amount_once'] ?? 0)),
					'amount_per_home_match' => (string) max(0, (int) ($c['amount_per_home_match'] ?? 0)),
					'duration_home_matches' => (string) max(1, (int) ($c['duration_seasons'] ?? 1)),
					'display_name' => (string) ($c['sponsor_name'] ?? ''),
					'total_earned' => (string) $earned,
					'started_at' => (string) (int) ($c['started_at'] ?? 0),
					'ended_at' => (string) getNowAsTimestamp(),
				));
			}
			self::queryUpdateExisting($db, self::T_AD, $upd, 'id = %d', (int) ($c['id'] ?? 0));
		}

		// naming season decrement (once per season)
		$n = self::getActiveNamingContract($db, $homeTeamId);
		if ($n) {
			if ($seasonId < 1) {
				return;
			}
			if (in_array((int)($n['last_processed_season_id'] ?? 0),$seasonIds,true)) {
				return;
			}
			$annual = max(0, (int) ($n['amount_per_season'] ?? 0));
			if ($annual > 0) {
				BankAccountDataService::bookCredit($websoccer,$db,$homeTeamId,$annual,'stadium_naming_rights_subject',(string)($n['display_name'] ?? 'Namensrechte'),['source_system'=>'stadium','season_id'=>$seasonId,'idempotency_key'=>'stadium:naming:season:'.(int)$n['id'].':'.$seasonId],true);
			}
			$earned = max(0, (int) ($n['total_earned'] ?? 0) + $annual);
			$rem = max(0, (int) ($n['remaining_home_matches'] ?? 0) - 1);
			$upd = array('remaining_home_matches' => (string) $rem, 'total_earned' => (string) $earned);
			if ($seasonId > 0) {
				$upd['last_processed_season_id'] = (string) $seasonId;
			}
			if ($rem <= 0) {
				$upd['active'] = '0';
				self::queryInsertExisting($db, self::T_HISTORY, array(
					'team_id' => (string) $homeTeamId,
					'sponsor_type' => 'naming',
					'sponsor_id' => (string) (int) ($n['sponsor_id'] ?? 0),
					'slot_index' => '0',
					'amount_once' => (string) max(0, (int) ($n['amount_once'] ?? 0)),
					'amount_per_home_match' => (string) $annual,
					'duration_home_matches' => (string) max(1, (int) ($n['duration_seasons'] ?? 1)),
					'display_name' => (string) ($n['display_name'] ?? ''),
					'total_earned' => (string) $earned,
					'started_at' => (string) (int) ($n['started_at'] ?? 0),
					'ended_at' => (string) getNowAsTimestamp(),
				));
			}
			self::queryUpdateExisting($db, self::T_NAMING, $upd, 'id = %d', (int) ($n['id'] ?? 0));
		}
	}
}
