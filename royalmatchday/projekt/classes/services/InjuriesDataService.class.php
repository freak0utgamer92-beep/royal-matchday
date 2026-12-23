<?php

/**
 * Injury management: schema, generation, assignment and player history.
 */
class InjuriesDataService {

	private static function _hasTable(DbConnection $db, $table) {
		$t = trim((string) $table);
		if (!strlen($t)) return false;
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $t . "'");
		if (!$res) return false;
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$t = trim((string) $table);
		$c = trim((string) $column);
		if (!strlen($t) || !strlen($c)) return false;
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $t . "` LIKE '" . $c . "'");
		if (!$res) return false;
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	private static function _addColumnIfMissing(DbConnection $db, $table, $column, $definition) {
		if (!self::_hasColumn($db, $table, $column)) {
			@$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition);
		}
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!self::_hasColumn($db, 'spieler', 'id')) {
			return;
		}

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `injury_type` (
				`id` INT(11) NOT NULL AUTO_INCREMENT,
				`name` VARCHAR(120) NOT NULL,
				`category` VARCHAR(60) NOT NULL DEFAULT '',
				`min_matches` INT(11) NOT NULL DEFAULT 1,
				`max_matches` INT(11) NOT NULL DEFAULT 3,
				`weight` INT(11) NOT NULL DEFAULT 10,
				`active` TINYINT(1) NOT NULL DEFAULT 1,
				`body_zones` VARCHAR(160) NOT NULL DEFAULT '',
				`mechanisms` VARCHAR(160) NOT NULL DEFAULT '',
				`contact_allowed` TINYINT(1) NOT NULL DEFAULT 1,
				`non_contact_allowed` TINYINT(1) NOT NULL DEFAULT 1,
				`acute` TINYINT(1) NOT NULL DEFAULT 1,
				`overuse` TINYINT(1) NOT NULL DEFAULT 0,
				`can_play_on` TINYINT(1) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::_addColumnIfMissing($db, 'injury_type', 'body_zones', "VARCHAR(160) NOT NULL DEFAULT ''");
		self::_addColumnIfMissing($db, 'injury_type', 'mechanisms', "VARCHAR(160) NOT NULL DEFAULT ''");
		self::_addColumnIfMissing($db, 'injury_type', 'contact_allowed', "TINYINT(1) NOT NULL DEFAULT 1");
		self::_addColumnIfMissing($db, 'injury_type', 'non_contact_allowed', "TINYINT(1) NOT NULL DEFAULT 1");
		self::_addColumnIfMissing($db, 'injury_type', 'acute', "TINYINT(1) NOT NULL DEFAULT 1");
		self::_addColumnIfMissing($db, 'injury_type', 'overuse', "TINYINT(1) NOT NULL DEFAULT 0");
		self::_addColumnIfMissing($db, 'injury_type', 'can_play_on', "TINYINT(1) NOT NULL DEFAULT 0");

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `player_injury_history` (
				`id` INT(11) NOT NULL AUTO_INCREMENT,
				`player_id` INT(11) NOT NULL,
				`player_scope` VARCHAR(16) NOT NULL DEFAULT 'spieler',
				`team_id` INT(11) NOT NULL DEFAULT 0,
				`created_at` INT(11) NOT NULL,
				`injury_type_id` INT(11) NOT NULL DEFAULT 0,
				`injury_name` VARCHAR(120) NOT NULL DEFAULT '',
				`category` VARCHAR(60) NOT NULL DEFAULT '',
				`source` VARCHAR(30) NOT NULL DEFAULT 'match',
				`body_zone` VARCHAR(40) NOT NULL DEFAULT '',
				`mechanism` VARCHAR(40) NOT NULL DEFAULT '',
				`contact_type` VARCHAR(40) NOT NULL DEFAULT '',
				`impact_severity` INT(11) NOT NULL DEFAULT 0,
				`duration_matches` INT(11) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_player` (`player_id`),
				KEY `idx_team` (`team_id`),
				KEY `idx_created` (`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		if (!self::_hasColumn($db, 'player_injury_history', 'player_scope')) {
			@$db->connection->query("ALTER TABLE `player_injury_history` ADD COLUMN `player_scope` VARCHAR(16) NOT NULL DEFAULT 'spieler' AFTER `player_id`");
		}
		self::_addColumnIfMissing($db, 'player_injury_history', 'body_zone', "VARCHAR(40) NOT NULL DEFAULT ''");
		self::_addColumnIfMissing($db, 'player_injury_history', 'mechanism', "VARCHAR(40) NOT NULL DEFAULT ''");
		self::_addColumnIfMissing($db, 'player_injury_history', 'contact_type', "VARCHAR(40) NOT NULL DEFAULT ''");
		self::_addColumnIfMissing($db, 'player_injury_history', 'impact_severity', "INT(11) NOT NULL DEFAULT 0");
		if (self::_hasColumn($db, 'youthplayer', 'id') && !self::_hasColumn($db, 'youthplayer', 'verletzt')) {
			@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `verletzt` TINYINT(3) NOT NULL DEFAULT 0");
		}

		$result = $db->querySelect('COUNT(*) AS hits', 'injury_type', '1=1', array(), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		$hits = isset($row['hits']) ? (int) $row['hits'] : 0;
		if ($hits < 1) {
			self::seedDefaultInjuryTypes($db);
		}
		self::seedInjuryMedicalContextDefaults($db);
	}

	private static function seedDefaultInjuryTypes(DbConnection $db) {
		$defaults = array(
			array('Muskelfaserriss', 'Muskelverletzung', 10, 20, 7),
			array('Muskelbündelriss', 'Muskelverletzung', 14, 24, 4),
			array('Muskelzerrung', 'Muskelverletzung', 3, 8, 12),
			array('Oberschenkelverletzung', 'Muskelverletzung', 4, 10, 9),
			array('Wadenverletzung', 'Muskelverletzung', 4, 9, 10),
			array('Leistenverletzung', 'Muskelverletzung', 5, 12, 8),
			array('Hüftbeugerzerrung', 'Muskelverletzung', 3, 9, 8),
			array('Adduktorenprobleme', 'Muskelverletzung', 3, 8, 9),
			array('Muskelverhärtung', 'Muskelverletzung', 1, 4, 13),
			array('Rückenmuskelzerrung', 'Muskelverletzung', 2, 7, 10),

			array('Mittelfußbruch', 'Knochenverletzung', 25, 55, 3),
			array('Schienbeinbruch', 'Knochenverletzung', 28, 60, 2),
			array('Wadenbeinbruch', 'Knochenverletzung', 24, 52, 2),
			array('Armbruch', 'Knochenverletzung', 16, 35, 3),
			array('Handbruch', 'Knochenverletzung', 10, 25, 4),
			array('Schlüsselbeinbruch', 'Knochenverletzung', 18, 38, 3),
			array('Nasenbruch', 'Knochenverletzung', 3, 9, 7),
			array('Zehenbruch', 'Knochenverletzung', 4, 10, 8),
			array('Fingerbruch', 'Knochenverletzung', 3, 9, 8),
			array('Stressfraktur', 'Knochenverletzung', 14, 32, 4),

			array('Kreuzbandriss', 'Baender-und-Gelenke', 30, 60, 1),
			array('Innenbandriss', 'Baender-und-Gelenke', 14, 30, 3),
			array('Außenbandriss', 'Baender-und-Gelenke', 12, 26, 3),
			array('Bänderdehnung', 'Baender-und-Gelenke', 4, 10, 9),
			array('Sprunggelenksverletzung', 'Baender-und-Gelenke', 5, 12, 9),
			array('Knieverstauchung', 'Baender-und-Gelenke', 4, 10, 9),
			array('Meniskusriss', 'Baender-und-Gelenke', 12, 26, 3),
			array('Kapselverletzung', 'Baender-und-Gelenke', 5, 12, 7),
			array('Knöchelverletzung', 'Baender-und-Gelenke', 4, 11, 9),
			array('Schulterluxation', 'Baender-und-Gelenke', 10, 24, 3),

			array('Achillessehnenriss', 'Sehnenverletzung', 22, 50, 2),
			array('Sehnenentzündung', 'Sehnenverletzung', 6, 15, 7),
			array('Patellasehnenreizung', 'Sehnenverletzung', 5, 13, 8),
			array('Achillessehnenreizung', 'Sehnenverletzung', 5, 12, 8),
			array('Hamstring-Sehnenreizung', 'Sehnenverletzung', 5, 12, 7),
			array('Sehnenansatzreizung', 'Sehnenverletzung', 4, 10, 8),
			array('Fußsehnenreizung', 'Sehnenverletzung', 4, 10, 8),
			array('Patellasehnenentzündung', 'Sehnenverletzung', 7, 16, 6),
			array('Bizepssehnenreizung', 'Sehnenverletzung', 5, 11, 7),
			array('Adduktorensehnenreizung', 'Sehnenverletzung', 5, 11, 7),

			array('Prellung', 'Prellung-und-kleine-Verletzung', 1, 3, 20),
			array('Gehirnerschütterung', 'Prellung-und-kleine-Verletzung', 3, 8, 6),
			array('Platzwunde', 'Prellung-und-kleine-Verletzung', 1, 3, 13),
			array('Rückenprobleme', 'Prellung-und-kleine-Verletzung', 2, 8, 9),
			array('Oberschenkelprellung', 'Prellung-und-kleine-Verletzung', 1, 4, 12),
			array('Hüftprellung', 'Prellung-und-kleine-Verletzung', 1, 4, 11),
			array('Schulterprellung', 'Prellung-und-kleine-Verletzung', 1, 4, 11),
			array('Rippenprellung', 'Prellung-und-kleine-Verletzung', 2, 6, 8),
			array('Blaue Flecken', 'Prellung-und-kleine-Verletzung', 1, 2, 14),
			array('Tiefe Schnittwunde', 'Prellung-und-kleine-Verletzung', 1, 4, 8),

			array('Ermüdungsbruch', 'Sonstige', 16, 36, 3),
			array('Überlastung', 'Sonstige', 2, 7, 11),
			array('Schambeinreizung', 'Sonstige', 6, 14, 6),
			array('Fußgelenkblockade', 'Sonstige', 3, 8, 8),
			array('Nackenverspannung', 'Sonstige', 1, 4, 10),
			array('Rumpfverletzung', 'Sonstige', 4, 11, 7),
			array('Achsfehlbelastung', 'Sonstige', 3, 8, 7),
			array('Überdehnung', 'Sonstige', 2, 6, 9),
			array('Schienbeinkantensyndrom', 'Sonstige', 5, 12, 6),
			array('Fersenreizung', 'Sonstige', 4, 10, 7)
		);

		foreach ($defaults as $d) {
			$db->queryInsert(array(
				'name' => $d[0],
				'category' => $d[1],
				'min_matches' => (int) $d[2],
				'max_matches' => (int) $d[3],
				'weight' => (int) $d[4],
				'active' => 1
			), 'injury_type');
		}
	}

	private static function _csv(array $values) {
		$out = array();
		foreach ($values as $value) {
			$value = strtoupper(trim((string) $value));
			if ($value !== '' && !in_array($value, $out, true)) {
				$out[] = $value;
			}
		}
		return implode(',', $out);
	}

	private static function _injuryMedicalContextDefaults() {
		$m = array();
		$add = function ($name, array $zones, array $mechanisms, $contact, $nonContact,
				$acute = true, $overuse = false, $canPlayOn = false) use (&$m) {
			$m[$name] = array(
				'body_zones' => InjuriesDataService::_csv($zones),
				'mechanisms' => InjuriesDataService::_csv($mechanisms),
				'contact_allowed' => $contact ? 1 : 0,
				'non_contact_allowed' => $nonContact ? 1 : 0,
				'acute' => $acute ? 1 : 0,
				'overuse' => $overuse ? 1 : 0,
				'can_play_on' => $canPlayOn ? 1 : 0,
			);
		};

		$add('Muskelfaserriss', array('THIGH','CALF'), array('SPRINT','OVERLOAD','NON_CONTACT'), false, true, true, false, false);
		$add('Muskelbündelriss', array('THIGH','CALF'), array('SPRINT','OVERLOAD','NON_CONTACT'), false, true, true, false, false);
		$add('Muskelzerrung', array('THIGH','CALF'), array('SPRINT','TWIST','OVERLOAD','NON_CONTACT'), false, true, true, false, true);
		$add('Oberschenkelverletzung', array('THIGH'), array('SPRINT','OVERLOAD','KICK','COLLISION','TACKLE'), true, true, true, false, true);
		$add('Wadenverletzung', array('CALF'), array('SPRINT','OVERLOAD','NON_CONTACT'), false, true, true, false, true);
		$add('Leistenverletzung', array('GROIN'), array('SPRINT','TWIST','OVERLOAD','NON_CONTACT'), false, true, true, false, true);
		$add('Hüftbeugerzerrung', array('HIP','GROIN'), array('SPRINT','TWIST','OVERLOAD'), false, true, true, false, true);
		$add('Adduktorenprobleme', array('GROIN','THIGH'), array('SPRINT','TWIST','OVERLOAD','REPETITIVE'), false, true, true, true, true);
		$add('Muskelverhärtung', array('THIGH','CALF','BACK'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Rückenmuskelzerrung', array('BACK'), array('TWIST','FALL','OVERLOAD','COLLISION'), true, true, true, false, true);

		$add('Mittelfußbruch', array('FOOT'), array('TACKLE','KICK','LANDING'), true, false, true, false, false);
		$add('Schienbeinbruch', array('SHIN'), array('TACKLE','KICK','COLLISION'), true, false, true, false, false);
		$add('Wadenbeinbruch', array('SHIN','CALF'), array('TACKLE','COLLISION','LANDING'), true, false, true, false, false);
		$add('Armbruch', array('ARM'), array('FALL','COLLISION'), true, true, true, false, false);
		$add('Handbruch', array('HAND'), array('FALL','KICK','SHOT_BLOCK','COLLISION'), true, true, true, false, false);
		$add('Schlüsselbeinbruch', array('SHOULDER'), array('FALL','COLLISION'), true, true, true, false, false);
		$add('Nasenbruch', array('HEAD'), array('HEADER','COLLISION','KICK'), true, false, true, false, false);
		$add('Zehenbruch', array('FOOT'), array('KICK','TACKLE'), true, false, true, false, false);
		$add('Fingerbruch', array('HAND'), array('FALL','COLLISION','SHOT_BLOCK'), true, true, true, false, false);
		$add('Stressfraktur', array('FOOT','SHIN'), array('OVERLOAD','REPETITIVE'), false, true, false, true, false);

		$add('Kreuzbandriss', array('KNEE'), array('TWIST','LANDING','TACKLE'), true, true, true, false, false);
		$add('Innenbandriss', array('KNEE'), array('TACKLE','TWIST','LANDING'), true, true, true, false, false);
		$add('Außenbandriss', array('KNEE','ANKLE'), array('TACKLE','TWIST','LANDING'), true, true, true, false, false);
		$add('Bänderdehnung', array('KNEE','ANKLE'), array('TWIST','LANDING','TACKLE'), true, true, true, false, true);
		$add('Sprunggelenksverletzung', array('ANKLE'), array('TACKLE','LANDING','TWIST'), true, true, true, false, true);
		$add('Knieverstauchung', array('KNEE'), array('TWIST','LANDING','TACKLE'), true, true, true, false, true);
		$add('Meniskusriss', array('KNEE'), array('TWIST','LANDING','TACKLE'), true, true, true, false, false);
		$add('Kapselverletzung', array('KNEE','ANKLE','HAND'), array('TWIST','TACKLE','COLLISION','SHOT_BLOCK'), true, true, true, false, true);
		$add('Knöchelverletzung', array('ANKLE'), array('TACKLE','LANDING','TWIST'), true, true, true, false, true);
		$add('Schulterluxation', array('SHOULDER'), array('FALL','COLLISION'), true, true, true, false, false);

		$add('Achillessehnenriss', array('HEEL','CALF'), array('SPRINT','PUSH_OFF','NON_CONTACT'), false, true, true, false, false);
		$add('Sehnenentzündung', array('KNEE','HEEL','FOOT','GROIN','SHOULDER','ARM'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Patellasehnenreizung', array('KNEE'), array('OVERLOAD','REPETITIVE','JUMP','LANDING'), false, true, false, true, true);
		$add('Achillessehnenreizung', array('HEEL','CALF'), array('OVERLOAD','REPETITIVE','SPRINT'), false, true, false, true, true);
		$add('Hamstring-Sehnenreizung', array('THIGH'), array('SPRINT','OVERLOAD','REPETITIVE'), false, true, true, true, true);
		$add('Sehnenansatzreizung', array('KNEE','HEEL','FOOT','GROIN','SHOULDER'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Fußsehnenreizung', array('FOOT','HEEL'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Patellasehnenentzündung', array('KNEE'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Bizepssehnenreizung', array('ARM','SHOULDER'), array('FALL','OVERLOAD','COLLISION'), true, true, true, true, true);
		$add('Adduktorensehnenreizung', array('GROIN'), array('SPRINT','OVERLOAD','REPETITIVE'), false, true, true, true, true);

		$add('Prellung', array('THIGH','CALF','HIP','SHOULDER','CHEST','ARM','BACK','HAND'), array('TACKLE','KICK','COLLISION','FALL','SHOT_BLOCK'), true, false, true, false, true);
		$add('Gehirnerschütterung', array('HEAD'), array('HEADER','COLLISION','FALL'), true, false, true, false, false);
		$add('Platzwunde', array('HEAD'), array('HEADER','COLLISION','KICK'), true, false, true, false, true);
		$add('Rückenprobleme', array('BACK'), array('FALL','COLLISION','OVERLOAD'), true, true, true, true, true);
		$add('Oberschenkelprellung', array('THIGH'), array('KICK','TACKLE','COLLISION'), true, false, true, false, true);
		$add('Hüftprellung', array('HIP'), array('FALL','COLLISION','TACKLE'), true, false, true, false, true);
		$add('Schulterprellung', array('SHOULDER'), array('FALL','COLLISION'), true, false, true, false, true);
		$add('Rippenprellung', array('CHEST'), array('COLLISION','FALL','KICK'), true, false, true, false, true);
		$add('Blaue Flecken', array('THIGH','CALF','HIP','SHOULDER','CHEST','ARM','HAND'), array('TACKLE','KICK','COLLISION','SHOT_BLOCK'), true, false, true, false, true);
		$add('Tiefe Schnittwunde', array('THIGH','SHIN','FOOT','HEAD','ARM'), array('TACKLE','COLLISION','KICK'), true, false, true, false, false);

		$add('Ermüdungsbruch', array('FOOT','SHIN'), array('OVERLOAD','REPETITIVE'), false, true, false, true, false);
		$add('Überlastung', array('THIGH','CALF','KNEE','FOOT','BACK','GROIN'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Schambeinreizung', array('GROIN','HIP'), array('OVERLOAD','REPETITIVE'), false, true, false, true, false);
		$add('Fußgelenkblockade', array('FOOT','ANKLE'), array('TWIST','LANDING','OVERLOAD'), true, true, true, true, true);
		$add('Nackenverspannung', array('NECK'), array('COLLISION','OVERLOAD','FALL'), true, true, true, true, true);
		$add('Rumpfverletzung', array('CORE','CHEST','BACK'), array('COLLISION','FALL','TWIST'), true, true, true, false, true);
		$add('Achsfehlbelastung', array('KNEE','ANKLE','FOOT'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		$add('Überdehnung', array('THIGH','CALF','GROIN','KNEE'), array('SPRINT','TWIST','LANDING'), true, true, true, false, true);
		$add('Schienbeinkantensyndrom', array('SHIN'), array('OVERLOAD','REPETITIVE'), false, true, false, true, false);
		$add('Fersenreizung', array('HEEL'), array('OVERLOAD','REPETITIVE'), false, true, false, true, true);
		return $m;
	}

	public static function seedInjuryMedicalContextDefaults(DbConnection $db) {
		$map = self::_injuryMedicalContextDefaults();
		foreach ($map as $name => $columns) {
			try {
				$db->queryUpdate($columns, 'injury_type', "name = '%s'", $name);
			} catch (Exception $e) {
				// Keep custom installations resilient; missing legacy rows are harmless.
			}
		}
	}

	public static function getConfigOrDefaultInt($key, $defaultValue) {
		$k = trim((string) $key);
		if (!strlen($k)) return (int) $defaultValue;
		try {
			$v = getConfig($k);
			if ($v === null || $v === '') return (int) $defaultValue;
			return (int) $v;
		} catch (Exception $e) {
			return (int) $defaultValue;
		}
	}

	public static function getConfigOrDefaultFloat($key, $defaultValue) {
		$k = trim((string) $key);
		if (!strlen($k)) return (float) $defaultValue;
		try {
			$v = getConfig($k);
			if ($v === null || $v === '') return (float) $defaultValue;
			return (float) $v;
		} catch (Exception $e) {
			return (float) $defaultValue;
		}
	}

	private static function _listContains($csv, $value) {
		$value = strtoupper(trim((string) $value));
		if ($value === '') return true;
		$list = array();
		foreach (explode(',', strtoupper((string) $csv)) as $item) {
			$item = trim($item);
			if ($item !== '') $list[$item] = true;
		}
		if (!count($list)) return true;
		return isset($list[$value]);
	}

	private static function _injuryTypeMatchesMedicalContext(array $row, array $context) {
		$zone = strtoupper(trim((string) ($context['body_zone'] ?? '')));
		$mechanism = strtoupper(trim((string) ($context['mechanism'] ?? '')));
		$contactType = strtoupper(trim((string) ($context['contact_type'] ?? '')));
		if ($zone !== '' && !self::_listContains((string) ($row['body_zones'] ?? ''), $zone)) {
			return false;
		}
		if ($mechanism !== '' && !self::_listContains((string) ($row['mechanisms'] ?? ''), $mechanism)) {
			return false;
		}
		if ($contactType === 'NONE' && (int) ($row['non_contact_allowed'] ?? 1) !== 1) {
			return false;
		}
		if ($contactType !== '' && $contactType !== 'NONE' && (int) ($row['contact_allowed'] ?? 1) !== 1) {
			return false;
		}
		return true;
	}

	private static function _pickInjuryType(DbConnection $db, array $medicalContext = array()) {
		$result = $db->querySelect('*', 'injury_type', 'active = 1', array());
		$list = array();
		$fallbackList = array();
		while ($row = $result->fetch_array()) {
			$weight = max(1, (int) ($row['weight'] ?? 1));
			for ($i = 0; $i < $weight; $i++) {
				$fallbackList[] = $row;
				if (!count($medicalContext) || self::_injuryTypeMatchesMedicalContext($row, $medicalContext)) {
					$list[] = $row;
				}
			}
		}
		$result->free();
		if (!count($list)) {
			$list = $fallbackList;
		}
		if (!count($list)) return null;
		return $list[array_rand($list)];
	}

	private static function _computeDoctorDurationReductionPct(?WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!class_exists('StaffsDataService')) return 0.0;
		if (!StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) return 0.0;

		if (!$websoccer) return 0.0;

		$doctor = StaffsDataService::getActiveStaffForDoctorBonus($websoccer, $db, (int) $teamId);
		if (!$doctor) return 0.0;

		$base = self::getConfigOrDefaultFloat('injury_doctor_duration_reduction_pct', 10.0);
		$cap = self::getConfigOrDefaultFloat('injury_doctor_duration_reduction_cap_pct', 20.0);
		$pct = ((int) $doctor['strength'] / 100.0) * $base;
		return min($cap, max(0.0, $pct));
	}

	private static function _computeInjuryPreventionPct(?WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !class_exists('StaffsDataService')) return 0.0;
		if (!StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) return 0.0;

		$total = 0.0;
		$doctorRiskReductionPct = self::getConfigOrDefaultFloat('injury_doctor_risk_reduction_pct', 10.0);
		if ($doctorRiskReductionPct > 0 && $websoccer) {
			$doctor = StaffsDataService::getActiveStaffForDoctorBonus($websoccer, $db, $teamId);
			if ($doctor) {
				$total += ((int) $doctor['strength'] / 100.0) * $doctorRiskReductionPct;
			}
		}
		$total += StaffsDataService::getFitnessInjuryPreventionPct($websoccer, $db, $teamId);
		$total += StaffsDataService::getPhysioInjuryPreventionPct($websoccer, $db, $teamId);
		return min(80.0, max(0.0, $total));
	}

	private static function _isSevereInjuryCategory($category) {
		$c = mb_strtolower(trim((string) $category));
		if (strpos($c, 'knochen') !== false) return true;
		if (strpos($c, 'sehnen') !== false) return true;
		return false;
	}

	private static function _isMajorInjury($injuryName, $category, $minMatches) {
		if (self::_isSevereInjuryCategory($category)) return true;
		$minMatches = (int) $minMatches;
		$majorMin = max(1, self::getConfigOrDefaultInt('injury_freshness_major_min_matches', 14));
		if ($minMatches >= $majorMin) return true;
		$n = mb_strtolower(trim((string) $injuryName));
		$needles = array(
			'kreuzband', 'meniskus', 'achillessehnenriss', 'schienbeinbruch', 'wadenbeinbruch',
			'stressfraktur', 'schlüsselbeinbruch', 'armbruch', 'handbruch', 'ermüdungsbruch'
		);
		foreach ($needles as $needle) {
			if (strpos($n, $needle) !== false) return true;
		}
		return false;
	}

	private static function _isKnockFriendlyCategory($category, $injuryName = '', $minMatches = 0) {
		if (self::_isMajorInjury($injuryName, $category, $minMatches)) return false;
		if (self::_isSevereInjuryCategory($category)) return false;
		$c = mb_strtolower(trim((string) $category));
		if (strpos($c, 'prellung') !== false) return true;
		if (strpos($c, 'muskel') !== false) return true;
		if (strpos($c, 'baender') !== false || strpos($c, 'gelenk') !== false) return true;
		if (strpos($c, 'sonstige') !== false) return true;
		return false;
	}

	private static function _fetchFreshnessForPlayer(DbConnection $db, $playerId, $scope = 'spieler') {
		$playerId = (int) $playerId;
		if ($playerId < 1) return 50;

		$table = ($scope === 'youthplayer') ? 'youthplayer' : 'spieler';
		if (!self::_hasColumn($db, $table, 'w_frische')) return 50;

		$r = $db->querySelect('w_frische', $table, 'id = %d', $playerId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) return 50;
		return max(0, min(100, (int) ($row['w_frische'] ?? 50)));
	}

	/**
	 * Frische moduliert die Ausfallzeit nach dem Eintreten (kein Aufstellungsverbot durch Frische).
	 */
	private static function _applyFreshnessDurationMix($freshness, $duration, $category, $rolledBeforeFallback, $injuryName = '', $typeMinMatches = 0) {
		$duration = max(1, (int) $duration);
		$rolledBeforeFallback = max(1, (int) $rolledBeforeFallback);
		$category = (string) $category;
		$injuryName = (string) $injuryName;
		$typeMinMatches = max(0, (int) $typeMinMatches);
		$freshness = max(0, min(100, (int) $freshness));

		if (!self::getConfigOrDefaultInt('injury_freshness_duration_enabled', 1)) {
			return array('duration' => $duration, 'is_knock' => false, 'category' => $category);
		}

		$highTh = self::getConfigOrDefaultFloat('injury_freshness_high_threshold', 72.0);
		$lowTh = self::getConfigOrDefaultFloat('injury_freshness_low_threshold', 38.0);
		$highRedPct = self::getConfigOrDefaultFloat('injury_freshness_high_reduction_pct', 42.0);
		$lowIncPct = self::getConfigOrDefaultFloat('injury_freshness_low_increase_pct', 12.0);
		$boneMaxRed = self::getConfigOrDefaultFloat('injury_freshness_bone_max_reduction_pct', 8.0);
		$knockMax = max(1, self::getConfigOrDefaultInt('injury_freshness_knock_max_matches', 2));
		$knockEligibleMax = max(1, self::getConfigOrDefaultInt('injury_freshness_knock_eligible_rolled_max', 12));
		$major = self::_isMajorInjury($injuryName, $category, $typeMinMatches);
		$severe = self::_isSevereInjuryCategory($category);

		if ($major) {
			if ($freshness <= $lowTh && $lowIncPct > 0) {
				$t = min(1.0, ($lowTh - $freshness) / max(1.0, $lowTh));
				$duration = (int) round($duration * (1.0 + ($lowIncPct / 100.0) * $t));
			}
			return array('duration' => max(1, $duration), 'is_knock' => false, 'category' => $category);
		}

		if ($severe) {
			if ($freshness >= $highTh && $boneMaxRed > 0) {
				$t = min(1.0, ($freshness - $highTh) / max(1.0, 100.0 - $highTh));
				$duration = max(1, (int) round($duration * (1.0 - ($boneMaxRed / 100.0) * $t)));
			} elseif ($freshness <= $lowTh && $lowIncPct > 0) {
				$t = min(1.0, ($lowTh - $freshness) / max(1.0, $lowTh));
				$duration = (int) round($duration * (1.0 + ($lowIncPct / 100.0) * $t));
			}
			return array('duration' => max(1, $duration), 'is_knock' => false, 'category' => $category);
		}

		if ($freshness >= $highTh && $highRedPct > 0) {
			$t = min(1.0, ($freshness - $highTh) / max(1.0, 100.0 - $highTh));
			$duration = max(1, (int) round($duration * (1.0 - ($highRedPct / 100.0) * $t)));
		} elseif ($freshness <= $lowTh && $lowIncPct > 0) {
			$t = min(1.0, ($lowTh - $freshness) / max(1.0, $lowTh));
			$duration = (int) round($duration * (1.0 + ($lowIncPct / 100.0) * $t));
		}

		$isKnock = false;
		if ($freshness >= $highTh
			&& self::_isKnockFriendlyCategory($category, $injuryName, $typeMinMatches)
			&& $rolledBeforeFallback <= $knockEligibleMax
			&& $duration <= $knockMax) {
			$duration = max(1, min($knockMax, $duration));
			$isKnock = true;
			$category = 'Angeschlagen';
		}

		return array('duration' => max(1, $duration), 'is_knock' => $isKnock, 'category' => $category);
	}

	public static function assignInjuryToPlayer(WebSoccer $websoccer, DbConnection $db, $playerId, $teamId, $source, $fallbackMatches = 0,
			array $medicalContext = array()) {
		$playerId = (int) $playerId;
		$teamId = (int) $teamId;
		$fallbackMatches = (int) $fallbackMatches;
		if ($playerId < 1 || $teamId < 1) return;

		self::ensureSchema($db);

		$r = $db->querySelect('id,verein_id,vorname,nachname,kunstname,verletzt,status', 'spieler', 'id = %d', $playerId, 1);
		$p = $r->fetch_array();
		$r->free();
		if (!$p || (int) $p['status'] !== 1) return;

		$existing = (int) ($p['verletzt'] ?? 0);
		if ($existing > 0) return;

		// Staff prevention may fully avoid an incoming injury.
		$preventionPct = self::_computeInjuryPreventionPct($websoccer, $db, $teamId);
        $campusProtection=CampusCenterEffects::rated($db,(int)$teamId,'risk',0.12);
        $preventionPct += (100-$preventionPct)*$campusProtection;
		if ($preventionPct > 0) {
			$roll = mt_rand(1, 10000) / 100.0;
			if ($roll <= $preventionPct) {
				return;
			}
		}

		$injuryType = self::_pickInjuryType($db, $medicalContext);
		$typeMinM = 0;
		if ($injuryType) {
			$minM = max(1, (int) $injuryType['min_matches']);
			$typeMinM = $minM;
			$maxM = max($minM, (int) $injuryType['max_matches']);
			$duration = mt_rand($minM, $maxM);
		} else {
			$duration = max(1, $fallbackMatches > 0 ? $fallbackMatches : 3);
			$injuryType = array(
				'id' => 0,
				'name' => 'Verletzung',
				'category' => 'Sonstige'
			);
		}

		$rolledDuration = $duration;
		$injuryName = (string) ($injuryType['name'] ?? 'Verletzung');
		$category = (string) ($injuryType['category'] ?? 'Sonstige');
		$isKnock = false;

		// If strategy already produced a larger outage, respect it.
		$duration = max($duration, max(1, $fallbackMatches));

		$freshness = self::_fetchFreshnessForPlayer($db, $playerId, 'spieler');
		$mix = self::_applyFreshnessDurationMix($freshness, $duration, $category, $rolledDuration, $injuryName, $typeMinM);
		$duration = (int) $mix['duration'];
		$category = (string) $mix['category'];
		$isKnock = !empty($mix['is_knock']);
		if ($isKnock) {
			$injuryName = 'Angeschlagen';
		}

		// Doctor can reduce absence.
		$reductionPct = self::_computeDoctorDurationReductionPct($websoccer, $db, $teamId);
		if (class_exists('StaffsDataService')) {
			$reductionPct += StaffsDataService::getPhysioDurationReductionPct($websoccer, $db, $teamId);
		}
		$reductionPct = min(80.0, max(0.0, $reductionPct));
		if ($reductionPct > 0) {
			$reduceBy = (int) round($duration * ($reductionPct / 100.0));
			$duration = max(1, $duration - $reduceBy);
		}

		$duration=max(1,(int)round($duration*(1-CampusCenterEffects::rated($db,(int)$teamId,'rehab',0.15))));
        $db->queryUpdate(array('verletzt' => $duration), 'spieler', 'id = %d', $playerId);

		// Long injury -> confidence dip on diagnosis.
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			$longTh = max(1, (int) getConfig('sim_confidence_long_injury_threshold_matches', 14));
			if ($duration >= $longTh) {
				PlayerConfidenceService::ensureSchema($db);
				$dip = abs((int) getConfig('sim_confidence_long_injury_base_dip', 6));
				if ($dip > 0) {
					try {
						$r0 = $db->querySelect('w_selbstvertrauen', 'spieler', 'id = %d', $playerId, 1);
						$row0 = $r0->fetch_array();
						$r0->free();
						if ($row0) {
							$b0 = (int) ($row0['w_selbstvertrauen'] ?? 50);
							if ($b0 < 1) $b0 = 50;
							$b1 = max(1, min(100, $b0 - $dip));
							$db->queryUpdate(array('w_selbstvertrauen' => (string) $b1), 'spieler', 'id = %d', $playerId);
						}
					} catch (Exception $e) {
						// ignore
					}
				}
			}
		}

		$name = (strlen((string) $p['kunstname']) > 0) ? $p['kunstname'] : trim($p['vorname'] . ' ' . $p['nachname']);

		$db->queryInsert(array(
			'player_id' => $playerId,
			'player_scope' => 'spieler',
			'team_id' => $teamId,
			'created_at' => getNowAsTimestamp(),
			'injury_type_id' => (int) ($injuryType['id'] ?? 0),
			'injury_name' => $injuryName,
			'category' => $category,
			'source' => (string) $source,
			'body_zone' => strtoupper(trim((string) ($medicalContext['body_zone'] ?? ''))),
			'mechanism' => strtoupper(trim((string) ($medicalContext['mechanism'] ?? ''))),
			'contact_type' => strtoupper(trim((string) ($medicalContext['contact_type'] ?? ''))),
			'impact_severity' => max(0, min(100, (int) ($medicalContext['impact_severity'] ?? 0))),
			'duration_matches' => $duration
		), 'player_injury_history');

		$ur = $db->querySelect('user_id,name', 'verein', 'id = %d', $teamId, 1);
		$team = $ur->fetch_array();
		$ur->free();
		$userId = isset($team['user_id']) ? (int) $team['user_id'] : 0;
		if ($userId > 0) {
			$srcText = ($source === 'training') ? 'im Training' : 'im Spiel';
			if ($isKnock) {
				$message = 'Spieler {playername} hat sich ' . $srcText . ' angeschlagen. Ausfallzeit: {duration} Spieltag(e).';
			} else {
				$message = 'Spieler {playername} hat sich ' . $srcText . ' verletzt. Diagnose: {injury}. Ausfallzeit: {duration} Spieltage.';
			}
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$userId,
				$message,
				array(
					'playername' => $name,
					'injury' => $injuryName,
					'duration' => (string) $duration
				),
				'injury',
				'player',
				'id=' . $playerId,
				$teamId
			);
		}
	}

	public static function maybeCreateTrainingInjury(WebSoccer $websoccer, DbConnection $db, $player, $teamId, $intensity) {
		$playerId = (int) ($player['id'] ?? 0);
		if ($playerId < 1) return false;
		if ((int) ($player['matches_injured'] ?? 0) > 0) return false;

		self::ensureSchema($db);

		$basePct = self::getConfigOrDefaultFloat('injury_training_probability_pct', 2.0);
		$globalMult = max(0.1, self::getConfigOrDefaultFloat('injury_global_frequency_multiplier', 1.0));
		$trainingMult = max(0.1, self::getConfigOrDefaultFloat('injury_training_multiplier', 1.0));

		$freshness = (int) ($player['strength_freshness'] ?? 50);
		$fatigueRisk = max(0.0, (60.0 - (float) $freshness) / 100.0); // adds up to +60%
		$intensityRisk = max(0.0, ((float) $intensity - 50.0) / 100.0); // adds up to +50%
		$chance = $basePct * $globalMult * $trainingMult;
		$chance *= (1.0 + $fatigueRisk + $intensityRisk);

		// Doctor/Fitness/Physio reduce injury risk.
		$riskReducePct = self::_computeInjuryPreventionPct($websoccer, $db, (int) $teamId);
		if ($riskReducePct > 0) {
			$chance = max(0.1, $chance * (1.0 - ($riskReducePct / 100.0)));
		}

		$roll = mt_rand(1, 10000) / 100.0;
		if ($roll > $chance) return false;

		self::assignInjuryToPlayer($websoccer, $db, $playerId, (int) $teamId, 'training', 0);
		return true;
	}

	public static function getHistoryByPlayer(DbConnection $db, $playerId, $limit = 50) {
		$playerId = (int) $playerId;
		if ($playerId < 1) return array();
		self::ensureSchema($db);

		$out = array();
		$result = $db->querySelect(
			'id,created_at,injury_name,category,source,body_zone,mechanism,contact_type,impact_severity,duration_matches',
			'player_injury_history',
			'player_id = %d AND player_scope = \'%s\' ORDER BY created_at DESC, id DESC',
			array($playerId, 'spieler'),
			(int) $limit
		);
		while ($row = $result->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'created_at' => (int) $row['created_at'],
				'injury_name' => (string) $row['injury_name'],
				'category' => (string) $row['category'],
				'source' => (string) $row['source'],
				'body_zone' => (string) ($row['body_zone'] ?? ''),
				'mechanism' => (string) ($row['mechanism'] ?? ''),
				'contact_type' => (string) ($row['contact_type'] ?? ''),
				'impact_severity' => (int) ($row['impact_severity'] ?? 0),
				'duration_matches' => (int) $row['duration_matches']
			);
		}
		$result->free();
		return $out;
	}

	/**
	 * Backfill a minimal history entry for already injured players that predate the injury-history feature.
	 * This allows the UI to show a diagnosis instead of only "Ausfall X".
	 */
	public static function ensureLegacyHistoryForPlayer(DbConnection $db, int $playerId) {
		if ($playerId < 1) return;
		self::ensureSchema($db);

		$r = $db->querySelect('verletzt', 'spieler', 'id = %d', $playerId, 1);
		$p = $r->fetch_array();
		$r->free();
		$remaining = (int) ($p['verletzt'] ?? 0);
		if ($remaining <= 0) return;

		$ex = $db->querySelect(
			'COUNT(*) AS hits',
			'player_injury_history',
			"player_id = %d AND player_scope = 'spieler'",
			$playerId,
			1
		);
		$row = $ex->fetch_array();
		$ex->free();
		if ((int) ($row['hits'] ?? 0) > 0) return;

		// Try to infer a matching injury type from the remaining duration.
		$injuryTypeRow = null;
		try {
			$injuryRes = $db->querySelect(
				'id,name,category,min_matches,max_matches,weight',
				'injury_type',
				'active = 1 AND min_matches <= %d AND max_matches >= %d ORDER BY weight DESC, id ASC',
				array($remaining, $remaining),
				1
			);
			$injuryTypeRow = $injuryRes ? $injuryRes->fetch_array() : null;
			if ($injuryRes) $injuryRes->free();
		} catch (Exception $e) {
			$injuryTypeRow = null;
		}

		$injuryTypeId = (int) ($injuryTypeRow['id'] ?? 0);
		$injuryName = (string) ($injuryTypeRow['name'] ?? 'Verletzung');
		$category = (string) ($injuryTypeRow['category'] ?? 'Sonstige');

		$db->queryInsert(array(
			'player_id' => $playerId,
			'player_scope' => 'spieler',
			'team_id' => 0,
			'created_at' => getNowAsTimestamp(),
			'injury_type_id' => $injuryTypeId,
			'injury_name' => $injuryName,
			'category' => $category,
			'source' => 'legacy',
			'duration_matches' => $remaining
		), 'player_injury_history');
	}

	public static function assignInjuryToYouthPlayer(WebSoccer $websoccer, DbConnection $db, $playerId, $teamId, $source, $fallbackMatches = 0,
			array $medicalContext = array()) {
		$playerId = (int) $playerId;
		$teamId = (int) $teamId;
		$fallbackMatches = (int) $fallbackMatches;
		if ($playerId < 1 || $teamId < 1) return;

		self::ensureSchema($db);
		if (!self::_hasColumn($db, 'youthplayer', 'id')) return;

		$r = $db->querySelect('id,team_id,firstname,lastname,verletzt', 'youthplayer', 'id = %d', $playerId, 1);
		$p = $r->fetch_array();
		$r->free();
		if (!$p) return;
		if ((int) ($p['verletzt'] ?? 0) > 0) return;

		$injuryType = self::_pickInjuryType($db, $medicalContext);
		$typeMinM = 0;
		if ($injuryType) {
			$minM = max(1, (int) $injuryType['min_matches']);
			$typeMinM = $minM;
			$maxM = max($minM, (int) $injuryType['max_matches']);
			$duration = mt_rand($minM, $maxM);
		} else {
			$duration = max(1, $fallbackMatches > 0 ? $fallbackMatches : 3);
			$injuryType = array('id' => 0, 'name' => 'Verletzung', 'category' => 'Sonstige');
		}
		$rolledDuration = $duration;
		$injuryName = (string) ($injuryType['name'] ?? 'Verletzung');
		$category = (string) ($injuryType['category'] ?? 'Sonstige');
		$isKnock = false;
		$duration = max($duration, max(1, $fallbackMatches));

		$preventionPct = self::_computeInjuryPreventionPct($websoccer, $db, $teamId);
        $campusProtection=CampusCenterEffects::rated($db,(int)$teamId,'risk',0.12);
        $preventionPct += (100-$preventionPct)*$campusProtection;
		if ($preventionPct > 0) {
			$roll = mt_rand(1, 10000) / 100.0;
			if ($roll <= $preventionPct) {
				return;
			}
		}

		$freshness = self::_fetchFreshnessForPlayer($db, $playerId, 'youthplayer');
		$mix = self::_applyFreshnessDurationMix($freshness, $duration, $category, $rolledDuration, $injuryName, $typeMinM);
		$duration = (int) $mix['duration'];
		$category = (string) $mix['category'];
		$isKnock = !empty($mix['is_knock']);
		if ($isKnock) {
			$injuryName = 'Angeschlagen';
		}

		$reductionPct = self::_computeDoctorDurationReductionPct($websoccer, $db, $teamId);
		if (class_exists('StaffsDataService')) {
			$reductionPct += StaffsDataService::getPhysioDurationReductionPct($websoccer, $db, $teamId);
		}
		$reductionPct = min(80.0, max(0.0, $reductionPct));
		if ($reductionPct > 0) {
			$reduceBy = (int) round($duration * ($reductionPct / 100.0));
			$duration = max(1, $duration - $reduceBy);
		}

		$duration=max(1,(int)round($duration*(1-CampusCenterEffects::rated($db,(int)$teamId,'rehab',0.15))));
        $db->queryUpdate(array('verletzt' => $duration), 'youthplayer', 'id = %d', $playerId);

		$name = trim(((string) $p['firstname']) . ' ' . ((string) $p['lastname']));

		$db->queryInsert(array(
			'player_id' => $playerId,
			'player_scope' => 'youthplayer',
			'team_id' => $teamId,
			'created_at' => getNowAsTimestamp(),
			'injury_type_id' => (int) ($injuryType['id'] ?? 0),
			'injury_name' => $injuryName,
			'category' => $category,
			'source' => (string) $source,
			'body_zone' => strtoupper(trim((string) ($medicalContext['body_zone'] ?? ''))),
			'mechanism' => strtoupper(trim((string) ($medicalContext['mechanism'] ?? ''))),
			'contact_type' => strtoupper(trim((string) ($medicalContext['contact_type'] ?? ''))),
			'impact_severity' => max(0, min(100, (int) ($medicalContext['impact_severity'] ?? 0))),
			'duration_matches' => $duration
		), 'player_injury_history');

		$ur = $db->querySelect('user_id', 'verein', 'id = %d', $teamId, 1);
		$team = $ur->fetch_array();
		$ur->free();
		$userId = isset($team['user_id']) ? (int) $team['user_id'] : 0;
		if ($userId > 0) {
			$srcText = ($source === 'training') ? 'im Training' : 'im Spiel';
			if ($isKnock) {
				$youthMessage = 'Jugendspieler {playername} hat sich ' . $srcText . ' angeschlagen. Ausfallzeit: {duration} Spieltag(e).';
			} else {
				$youthMessage = 'Jugendspieler {playername} hat sich ' . $srcText . ' verletzt. Diagnose: {injury}. Ausfallzeit: {duration} Spieltage.';
			}
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$userId,
				$youthMessage,
				array(
					'playername' => $name,
					'injury' => $injuryName,
					'duration' => (string) $duration
				),
				'injury',
				'youthplayer',
				'id=' . $playerId,
				$teamId
			);
		}
	}

	public static function getHistoryByYouthPlayer(DbConnection $db, $playerId, $limit = 50) {
		$playerId = (int) $playerId;
		if ($playerId < 1) return array();
		self::ensureSchema($db);

		$out = array();
		$result = $db->querySelect(
			'id,created_at,injury_name,category,source,duration_matches',
			'player_injury_history',
			'player_id = %d AND player_scope = \'%s\' ORDER BY created_at DESC, id DESC',
			array($playerId, 'youthplayer'),
			(int) $limit
		);
		while ($row = $result->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'created_at' => (int) $row['created_at'],
				'injury_name' => (string) $row['injury_name'],
				'category' => (string) $row['category'],
				'source' => (string) $row['source'],
				'duration_matches' => (int) $row['duration_matches']
			);
		}
		$result->free();
		return $out;
	}

	/**
	 * Backfill history for youth players injured before history existed.
	 */
	public static function ensureLegacyHistoryForYouthPlayer(DbConnection $db, $youthplayerId) {
		$youthplayerId = (int) $youthplayerId;
		if ($youthplayerId < 1) {
			return;
		}
		self::ensureSchema($db);
		if (!self::_hasColumn($db, 'youthplayer', 'id')) {
			return;
		}

		$r = $db->querySelect('verletzt', 'youthplayer', 'id = %d', $youthplayerId, 1);
		$p = $r->fetch_array();
		$r->free();
		$remaining = (int) ($p['verletzt'] ?? 0);
		if ($remaining <= 0) {
			return;
		}

		$ex = $db->querySelect(
			'COUNT(*) AS hits',
			'player_injury_history',
			"player_id = %d AND player_scope = 'youthplayer'",
			$youthplayerId,
			1
		);
		$row = $ex->fetch_array();
		$ex->free();
		if ((int) ($row['hits'] ?? 0) > 0) {
			return;
		}

		$injuryTypeRow = null;
		try {
			$injuryRes = $db->querySelect(
				'id,name,category,min_matches,max_matches,weight',
				'injury_type',
				'active = 1 AND min_matches <= %d AND max_matches >= %d ORDER BY weight DESC, id ASC',
				array($remaining, $remaining),
				1
			);
			$injuryTypeRow = $injuryRes ? $injuryRes->fetch_array() : null;
			if ($injuryRes) {
				$injuryRes->free();
			}
		} catch (Exception $e) {
			$injuryTypeRow = null;
		}

		$injuryTypeId = (int) ($injuryTypeRow['id'] ?? 0);
		$injuryName = (string) ($injuryTypeRow['name'] ?? 'Verletzung');
		$category = (string) ($injuryTypeRow['category'] ?? 'Sonstige');

		$db->queryInsert(array(
			'player_id' => $youthplayerId,
			'player_scope' => 'youthplayer',
			'team_id' => 0,
			'created_at' => getNowAsTimestamp(),
			'injury_type_id' => $injuryTypeId,
			'injury_name' => $injuryName,
			'category' => $category,
			'source' => 'legacy',
			'duration_matches' => $remaining
		), 'player_injury_history');
	}

	/**
	 * @return array|null { injury_name, remaining_matches, duration_matches }
	 */
	public static function getActiveInjuryDetailsForProPlayer(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return null;
		}
		self::ensureSchema($db);
		$r = $db->querySelect('verletzt', 'spieler', 'id = %d AND status = 1', $playerId, 1);
		$p = $r->fetch_array();
		$r->free();
		if (!$p) {
			return null;
		}
		$remaining = (int) ($p['verletzt'] ?? 0);
		if ($remaining <= 0) {
			return null;
		}
		self::ensureLegacyHistoryForPlayer($db, $playerId);
		$h = $db->querySelect(
			'injury_name, duration_matches',
			'player_injury_history',
			"player_id = %d AND player_scope = 'spieler' ORDER BY created_at DESC, id DESC",
			$playerId,
			1
		);
		$row = $h->fetch_array();
		$h->free();
		$injuryName = trim((string) ($row['injury_name'] ?? ''));
		if ($injuryName === '') {
			$injuryName = '—';
		}
		$orig = (int) ($row['duration_matches'] ?? $remaining);
		return array(
			'injury_name' => $injuryName,
			'remaining_matches' => $remaining,
			'duration_matches' => max(1, $orig),
		);
	}

	/**
	 * Verletztenliste + Profil: auch laufende Historie-Einträge, wenn verletzt=0 aber Rückkehr noch in der Zukunft liegt.
	 *
	 * @return array|null { injury_name, remaining_matches, duration_matches }
	 */
	public static function getProInjuryDetailsForList(DbConnection $db, $playerId) {
		$active = self::getActiveInjuryDetailsForProPlayer($db, $playerId);
		if ($active) {
			return $active;
		}

		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return null;
		}
		self::ensureSchema($db);

		$r = $db->querySelect('status', 'spieler', 'id = %d', $playerId, 1);
		$p = $r->fetch_array();
		$r->free();
		if (!$p) {
			return null;
		}
		$playerStatus = $p['status'] ?? '';
		if ((string) $playerStatus !== '1' && (int) $playerStatus !== 1) {
			return null;
		}

		$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
		$h = $db->querySelect(
			'injury_name, duration_matches, created_at',
			'player_injury_history',
			"player_id = %d AND player_scope = 'spieler' ORDER BY created_at DESC, id DESC",
			$playerId,
			1
		);
		$row = $h->fetch_array();
		$h->free();
		if (!$row) {
			return null;
		}

		$startTs = (int) ($row['created_at'] ?? 0);
		$duration = max(1, (int) ($row['duration_matches'] ?? 1));
		$returnTs = $startTs + ($duration * 3 * 86400);
		if ($startTs < 1 || $returnTs <= $now) {
			return null;
		}

		$remaining = max(1, (int) ceil(($returnTs - $now) / (3 * 86400)));
		$injuryName = trim((string) ($row['injury_name'] ?? ''));
		if ($injuryName === '') {
			$injuryName = '—';
		}

		return array(
			'injury_name' => $injuryName,
			'remaining_matches' => $remaining,
			'duration_matches' => $duration,
		);
	}

	/**
	 * @return array|null { injury_name, remaining_matches, duration_matches }
	 */
	public static function getActiveInjuryDetailsForYouthPlayer(DbConnection $db, $youthplayerId) {
		$youthplayerId = (int) $youthplayerId;
		if ($youthplayerId < 1) {
			return null;
		}
		self::ensureSchema($db);
		if (!self::_hasColumn($db, 'youthplayer', 'verletzt')) {
			return null;
		}
		$r = $db->querySelect('verletzt', 'youthplayer', 'id = %d', $youthplayerId, 1);
		$p = $r->fetch_array();
		$r->free();
		if (!$p) {
			return null;
		}
		$remaining = (int) ($p['verletzt'] ?? 0);
		if ($remaining <= 0) {
			return null;
		}
		self::ensureLegacyHistoryForYouthPlayer($db, $youthplayerId);
		$h = $db->querySelect(
			'injury_name, duration_matches',
			'player_injury_history',
			"player_id = %d AND player_scope = 'youthplayer' ORDER BY created_at DESC, id DESC",
			$youthplayerId,
			1
		);
		$row = $h->fetch_array();
		$h->free();
		$injuryName = trim((string) ($row['injury_name'] ?? ''));
		if ($injuryName === '') {
			$injuryName = '—';
		}
		$orig = (int) ($row['duration_matches'] ?? $remaining);
		return array(
			'injury_name' => $injuryName,
			'remaining_matches' => $remaining,
			'duration_matches' => max(1, $orig),
		);
	}

	/**
	 * @return array|null { injury_name, remaining_matches, duration_matches }
	 */
	public static function getYouthInjuryDetailsForList(DbConnection $db, $youthplayerId) {
		$active = self::getActiveInjuryDetailsForYouthPlayer($db, $youthplayerId);
		if ($active) {
			return $active;
		}

		$youthplayerId = (int) $youthplayerId;
		if ($youthplayerId < 1) {
			return null;
		}
		self::ensureSchema($db);

		$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
		$h = $db->querySelect(
			'injury_name, duration_matches, created_at',
			'player_injury_history',
			"player_id = %d AND player_scope = 'youthplayer' ORDER BY created_at DESC, id DESC",
			$youthplayerId,
			1
		);
		$row = $h->fetch_array();
		$h->free();
		if (!$row) {
			return null;
		}

		$startTs = (int) ($row['created_at'] ?? 0);
		$duration = max(1, (int) ($row['duration_matches'] ?? 1));
		$returnTs = $startTs + ($duration * 3 * 86400);
		if ($startTs < 1 || $returnTs <= $now) {
			return null;
		}

		$remaining = max(1, (int) ceil(($returnTs - $now) / (3 * 86400)));
		$injuryName = trim((string) ($row['injury_name'] ?? ''));
		if ($injuryName === '') {
			$injuryName = '—';
		}

		return array(
			'injury_name' => $injuryName,
			'remaining_matches' => $remaining,
			'duration_matches' => $duration,
		);
	}
}

?>
