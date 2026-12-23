<?php
/**
 * Youth camp feature service: schema, CRUD helpers and automation.
 */
class YouthCampDataService {
	private static $_columnCache = array();

	/**
	 * The academy artwork is part of the FTG installation.  A camp is matched by
	 * its name, so administrators never have to upload the images one by one.
	 * Keep file names ASCII-only: they are safe on every supported web server.
	 */
	private static function normalizeCampArtworkKey($name) {
		$name = strtr((string) $name, array(
			'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
			'É' => 'E', 'é' => 'e', 'Í' => 'I', 'í' => 'i', 'Ó' => 'O', 'ó' => 'o', 'Ú' => 'U', 'ú' => 'u',
			'Ã' => 'A', 'ã' => 'a', 'Ç' => 'C', 'ç' => 'c', 'Ñ' => 'N', 'ñ' => 'n'
		));
		$name = strtolower($name);
		return trim((string) preg_replace('/[^a-z0-9]+/', '-', $name), '-');
	}

	public static function getBundledCampImage($campName, $storedImage = '') {
		static $artwork = array(
			'abidjan-talent-centre' => 'abidjan-talent-centre.png',
			'amsterdam-ausbildungszentrum' => 'amsterdam-ausbildungszentrum.png',
			'amsterdam-talent-lab' => 'amsterdam-talent-lab.png',
			'anadolu-yetenek-merkezi' => 'anadolu-yetenek-merkezi.png',
			'barcelona-talentzentrum' => 'barcelona-talentzentrum.png',
			'barcelona-tecnica' => 'barcelona-tecnica.png',
			'bruessel-talent-hub' => 'bruessel-talent-hub.png',
			'buenos-aires-futbol-base' => 'buenos-aires-futbol-base.png',
			'buenos-aires-nachwuchsnetz' => 'buenos-aires-nachwuchsnetz.png',
			'dakar-football-academy' => 'dakar-football-academy.png',
			'dakar-perspektivcamp' => 'dakar-perspektivcamp.png',
			'istanbul-genclik-merkezi' => 'istanbul-genclik-merkezi.png',
			'lisboa-criativa' => 'lisboa-criativa.png',
			'lissabon-technikcamp' => 'lissabon-technikcamp.png',
			'london-academy-hub' => 'london-academy-hub.png',
			'london-elite-youth' => 'london-elite-youth.png',
			'lyon-academie' => 'lyon-academie.png',
			'madrid-cantera' => 'madrid-cantera.png',
			'mailand-scoutingzentrum' => 'mailand-scoutingzentrum.png',
			'manchester-north-academy' => 'manchester-north-academy.png',
			'milano-settore-giovanile' => 'milano-settore-giovanile.png',
			'muenchen-nachwuchsleistungszentrum' => 'muenchen-nachwuchsleistungszentrum.png',
			'muenchen-nachwuchsnetz' => 'muenchen-nachwuchsnetz.png',
			'paris-formation' => 'paris-formation.png',
			'paris-talentcamp' => 'paris-talentcamp.png',
			'porto-formacao' => 'porto-formacao.png',
			'rio-talentos' => 'rio-talentos.png',
			'roma-calcio-giovani' => 'roma-calcio-giovani.png',
			'rosario-talents' => 'rosario-talents.png',
			'rotterdam-academy' => 'rotterdam-academy.png',
			'ruhrgebiet-talentzentrum' => 'ruhrgebiet-talentzentrum.png',
			'salzburg-jugendzentrum' => 'salzburg-jugendzentrum.png',
			'sao-paulo-futebol-talentos' => 'sao-paulo-futebol-talentos.png',
			'sao-paulo-talentnetz' => 'sao-paulo-talentnetz.png',
			'zuerich-nachwuchscenter' => 'zuerich-nachwuchscenter.png'
		);
		$key = self::normalizeCampArtworkKey($campName);
		if (!isset($artwork[$key])) {
			return '';
		}
		$storedImage = trim((string) $storedImage);
		$legacyImages = array('amsterdam.webp', 'barcelona.webp', 'coverciano.webp', 'dubai.webp', 'lisbon.webp', 'london.webp', 'munich.webp', 'saopaulo.webp');
		return ($storedImage === '' || in_array(strtolower($storedImage), $legacyImages, true)) ? $artwork[$key] : '';
	}

	/** Store the bundled artwork name for new and legacy catalog rows once. */
	public static function syncBundledCampImages(DbConnection $db) {
		static $synced = array();
		$key = is_object($db->connection) ? spl_object_hash($db->connection) : 'default';
		if (isset($synced[$key])) {
			return;
		}
		$synced[$key] = true;
		$result = @$db->connection->query('SELECT id, name, image FROM `youthcamp`');
		if (!$result) {
			return;
		}
		while ($row = $result->fetch_assoc()) {
			$image = self::getBundledCampImage((string) ($row['name'] ?? ''), (string) ($row['image'] ?? ''));
			if ($image !== '') {
				$db->queryUpdate(array('image' => $image), 'youthcamp', 'id = %d', (int) $row['id']);
			}
		}
		$result->free();
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
		$column = preg_replace('/[^A-Za-z0-9_]/', '', (string) $column);
		$connectionKey = is_object($db->connection) ? spl_object_hash($db->connection) : 'default';
		$key = $connectionKey . ':' . $table . ':' . $column;
		if (array_key_exists($key, self::$_columnCache)) {
			return self::$_columnCache[$key];
		}
		$result = @$db->connection->query(
			"SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'"
		);
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		self::$_columnCache[$key] = $exists;
		return $exists;
	}

	private static function addCompatibleSelectColumn(array &$columns, DbConnection $db, $table, $column, $qualifiedColumn, $alias, $fallbackSql) {
		$expression = self::hasColumn($db, $table, $column)
			? (string) $qualifiedColumn
			: (string) $fallbackSql . ' /* fallback_' . preg_replace('/[^A-Za-z0-9_]/', '', (string) $alias) . ' */';
		$columns[$expression] = (string) $alias;
	}

	private static function _hasConstraint(DbConnection $db, $constraintName) {
		$constraintName = (string) $constraintName;
		if (!strlen($constraintName)) {
			return false;
		}
		try {
			$sql = "SELECT COUNT(*) AS cnt FROM information_schema.TABLE_CONSTRAINTS " .
				"WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = '" . $db->connection->real_escape_string($constraintName) . "'";
			$res = @$db->connection->query($sql);
			if (!$res) {
				return false;
			}
			$row = $res->fetch_array();
			$res->free();
			return ((int) ($row['cnt'] ?? 0)) > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `youthcamp` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`name` varchar(80) NOT NULL,
			`country` varchar(60) NOT NULL,
			`image` varchar(200) NOT NULL DEFAULT '',
			`build_cost` int(11) NOT NULL DEFAULT 0,
			`daily_cost` int(11) NOT NULL DEFAULT 0,
			`active` enum('1','0') NOT NULL DEFAULT '1',
			PRIMARY KEY (`id`),
			KEY `idx_youthcamp_active` (`active`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `youthcamp_team` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`team_id` int(10) NOT NULL,
			`camp_id` int(10) NOT NULL,
			`status` varchar(20) NOT NULL DEFAULT 'building',
			`build_start_ts` int(11) NOT NULL DEFAULT 0,
			`build_end_ts` int(11) NOT NULL DEFAULT 0,
			`last_cost_ts` int(11) NOT NULL DEFAULT 0,
			`last_generation_ts` int(11) NOT NULL DEFAULT 0,
			`closed_ts` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_youthcamp_team_team_status` (`team_id`,`status`),
			KEY `idx_youthcamp_team_camp` (`camp_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `youthcamp_offer` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`team_id` int(10) NOT NULL,
			`team_camp_id` int(10) NOT NULL,
			`camp_id` int(10) NOT NULL,
			`firstname` varchar(60) NOT NULL,
			`lastname` varchar(60) NOT NULL,
			`age` tinyint(3) NOT NULL DEFAULT 16,
			`position` varchar(20) NOT NULL,
			`nation` varchar(60) NOT NULL,
			`groesse` smallint(4) NOT NULL DEFAULT 180,
			`starker_fuss` varchar(20) NOT NULL DEFAULT 'rechts',
			`strength` tinyint(3) NOT NULL DEFAULT 10,
			`created_ts` int(11) NOT NULL DEFAULT 0,
			`expires_ts` int(11) NOT NULL DEFAULT 0,
			`status` varchar(20) NOT NULL DEFAULT 'open',
			PRIMARY KEY (`id`),
			KEY `idx_yco_team_status` (`team_id`,`status`),
			KEY `idx_yco_expires` (`expires_ts`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		// Enforce "camp delete only when unused" via FK restriction (idempotent).
		try {
			if (!self::_hasConstraint($db, 'fk_youthcamp_team_camp')) {
				@$db->connection->query("ALTER TABLE `youthcamp_team`
					ADD CONSTRAINT `fk_youthcamp_team_camp`
					FOREIGN KEY (`camp_id`) REFERENCES `youthcamp` (`id`) ON DELETE RESTRICT");
			}
			if (!self::_hasConstraint($db, 'fk_youthcamp_offer_camp')) {
				@$db->connection->query("ALTER TABLE `youthcamp_offer`
					ADD CONSTRAINT `fk_youthcamp_offer_camp`
					FOREIGN KEY (`camp_id`) REFERENCES `youthcamp` (`id`) ON DELETE RESTRICT");
			}
		} catch (\Throwable $e) {
			// fail open for incompatible installations
		}
		// Eine erfolgreiche versionierte Migration darf keine zuvor gecachten
		// Negativtreffer für optionale Spalten im selben Request behalten.
		self::$_columnCache = array();
	}

	public static function getConfigOrDefaultInt($key, $default) {
		try {
			$v = (int) getConfig($key);
			return ($v > 0) ? $v : (int) $default;
		} catch (Exception $e) {
			return (int) $default;
		}
	}

	/**
	 * Keep the global location catalog usable after a fresh installation or a
	 * legacy import. Without active definitions no club can receive its initial
	 * location and the academy would render an empty locations page.
	 */
	public static function ensureUsableCampDefinitions(DbConnection $db) {
		self::ensureSchema($db);
		$countResult = $db->querySelect('COUNT(*) AS cnt, SUM(active = \'1\') AS active_cnt', 'youthcamp', '1=1', array(), 1);
		$counts = $countResult->fetch_array();
		$countResult->free();
		$total = (int) ($counts['cnt'] ?? 0);
		$active = (int) ($counts['active_cnt'] ?? 0);
		if ($total > 0) {
			// The saved catalog is intentional. Only recover it if every entry was
			// disabled, because that state otherwise leaves users with no action.
			if ($active < 1) {
				$db->queryUpdate(array('active' => '1'), 'youthcamp', "active = '0'");
			}
			return;
		}

		$locations = array(
			array('München Nachwuchsnetz', 'Deutschland', 100000, 12000),
			array('Barcelona Talentzentrum', 'Spanien', 300000, 18000),
			array('London Academy Hub', 'England', 350000, 20000),
			array('Paris Talentcamp', 'Frankreich', 250000, 17000),
			array('Mailand Scoutingzentrum', 'Italien', 250000, 17000),
			array('Amsterdam Ausbildungszentrum', 'Niederlande', 300000, 18000),
			array('Lissabon Technikcamp', 'Portugal', 350000, 19000),
			array('São Paulo Talentnetz', 'Brasilien', 650000, 30000),
			array('Buenos Aires Nachwuchsnetz', 'Argentinien', 600000, 28000),
			array('Dakar Perspektivcamp', 'Senegal', 450000, 24000)
		);
		foreach ($locations as $location) {
			$db->queryInsert(array(
				'name' => $location[0],
				'country' => $location[1],
				'image' => '',
				'build_cost' => $location[2],
				'daily_cost' => $location[3],
				'active' => '1'
			), 'youthcamp');
		}
	}

	private static function getRegionalScoutingFocus($country) {
		$country = strtolower((string) $country);
		if (strpos($country, 'brasil') !== false || strpos($country, 'argentin') !== false) return 'attack';
		if (strpos($country, 'ital') !== false) return 'defense';
		if (strpos($country, 'span') !== false || strpos($country, 'nieder') !== false) return 'midfield';
		if (strpos($country, 'deutsch') !== false || strpos($country, 'eng') !== false) return 'midfield';
		return 'random';
	}

	public static function getCampDefinitions(DbConnection $db, $onlyActive = true) {
		self::ensureSchema($db);
		self::ensureUsableCampDefinitions($db);
		self::syncBundledCampImages($db);
		$where = $onlyActive ? "active = '1' ORDER BY name ASC" : "1=1 ORDER BY active DESC, name ASC";
		$res = $db->querySelect('*', 'youthcamp', $where);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	/**
	 * Every club starts its academy with one active local scouting location.
	 * Definitions in youthcamp are global choices; youthcamp_team contains the
	 * actual location owned by a club. Older academies only had the former,
	 * leaving the locations screen empty even though the ten definitions existed.
	 */
	public static function ensureInitialHomeCampForTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		self::ensureUsableCampDefinitions($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return false;
		}

		// Do not recreate a location deliberately closed by a manager.
		$existingResult = $db->querySelect('COUNT(*) AS cnt', 'youthcamp_team', 'team_id = %d', $teamId, 1);
		$existing = $existingResult->fetch_array();
		$existingResult->free();
		if ((int) ($existing['cnt'] ?? 0) > 0) {
			return false;
		}

		$country = '';
		$clubResult = $db->querySelect(
			"COALESCE(L.land, '') AS country",
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$teamId,
			1
		);
		$club = $clubResult->fetch_array();
		$clubResult->free();
		if ($club) {
			$country = trim((string) ($club['country'] ?? ''));
		}

		$camp = null;
		$baseWhere = "active = '1' AND academy_level_required <= 1";
		if ($country !== '') {
			$localResult = $db->querySelect('*', 'youthcamp', $baseWhere . " AND LOWER(country) = LOWER('%s') ORDER BY quality DESC, id ASC", $country, 1);
			$camp = $localResult->fetch_array();
			$localResult->free();
		}
		if (!$camp) {
			$fallbackResult = $db->querySelect('*', 'youthcamp', $baseWhere . ' ORDER BY quality DESC, id ASC', array(), 1);
			$camp = $fallbackResult->fetch_array();
			$fallbackResult->free();
		}
		if (!$camp) {
			return false;
		}

		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'team_id' => $teamId,
			'camp_id' => (int) $camp['id'],
			'status' => 'active',
			'build_start_ts' => $now,
			'build_end_ts' => $now,
			'last_cost_ts' => $now,
			'last_generation_ts' => $now,
			'closed_ts' => 0
		), 'youthcamp_team');
		return true;
	}

	public static function getTeamCamps(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		self::syncBundledCampImages($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$cols = array(
			'TC.id' => 'id',
			'TC.team_id' => 'team_id',
			'TC.camp_id' => 'camp_id',
			'TC.status' => 'status',
			'TC.build_start_ts' => 'build_start_ts',
			'TC.build_end_ts' => 'build_end_ts',
			'TC.last_cost_ts' => 'last_cost_ts',
			'TC.last_generation_ts' => 'last_generation_ts',
			'TC.closed_ts' => 'closed_ts',
			'C.name' => 'camp_name',
			'C.country' => 'camp_country',
			'C.image' => 'camp_image',
			'C.build_cost' => 'build_cost',
			'C.daily_cost' => 'daily_cost',
			'C.active' => 'camp_active'
		);
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp', 'region', 'C.region', 'region', "CAST('' AS CHAR)");
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp', 'specialization', 'C.specialization', 'specialization', "CAST('Vielseitige Talente' AS CHAR)");
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp', 'position_group', 'C.position_group', 'position_group', "CAST('random' AS CHAR)");
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp', 'quality', 'C.quality', 'quality', 'CAST(70 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp', 'reputation', 'C.reputation', 'reputation', 'CAST(60 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp', 'academy_level_required', 'C.academy_level_required', 'academy_level_required', 'CAST(1 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_team', 'scouting_focus', 'TC.scouting_focus', 'scouting_focus', "CAST('random' AS CHAR)");
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_team', 'director_mode', 'TC.director_mode', 'director_mode', "CAST('balanced' AS CHAR)");
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_team', 'monthly_budget', 'TC.monthly_budget', 'monthly_budget', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_team', 'generated_players_total', 'TC.generated_players_total', 'generated_players_total', 'CAST(0 AS SIGNED)');
		$from = 'youthcamp_team AS TC INNER JOIN youthcamp AS C ON C.id = TC.camp_id';
		$res = $db->querySelect($cols, $from, 'TC.team_id = %d ORDER BY TC.id DESC', $teamId);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function getOpenOffersByTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$cols = array(
			'O.id' => 'id',
			'O.team_id' => 'team_id',
			'O.team_camp_id' => 'team_camp_id',
			'O.camp_id' => 'camp_id',
			'O.firstname' => 'firstname',
			'O.lastname' => 'lastname',
			'O.age' => 'age',
			'O.position' => 'position',
			'O.nation' => 'nation',
			'O.groesse' => 'groesse',
			'O.starker_fuss' => 'starker_fuss',
			'O.strength' => 'strength',
			'O.created_ts' => 'created_ts',
			'O.expires_ts' => 'expires_ts',
			'O.status' => 'status',
			'C.name' => 'camp_name',
			'C.country' => 'camp_country',
			'C.image' => 'camp_image'
		);
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'talent', 'O.talent', 'talent', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'potential', 'O.potential', 'potential', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'development_stability', 'O.development_stability', 'development_stability', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'estimated_potential_min', 'O.estimated_potential_min', 'estimated_potential_min', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'estimated_potential_max', 'O.estimated_potential_max', 'estimated_potential_max', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'scouting_confidence', 'O.scouting_confidence', 'scouting_confidence', 'CAST(20 AS SIGNED)');
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'observation_status', 'O.observation_status', 'observation_status', "CAST('new' AS CHAR)");
		self::addCompatibleSelectColumn($cols, $db, 'youthcamp_offer', 'observed_until', 'O.observed_until', 'observed_until', 'CAST(0 AS SIGNED)');
		$from = 'youthcamp_offer AS O INNER JOIN youthcamp AS C ON C.id = O.camp_id';
		$res = $db->querySelect($cols, $from, "O.team_id = %d AND O.status = 'open' ORDER BY O.created_ts DESC", $teamId);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function getOfferById(DbConnection $db, $offerId) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', 'youthcamp_offer', 'id = %d', (int) $offerId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : null;
	}

	public static function getTeamCampById(DbConnection $db, $teamCampId) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', 'youthcamp_team', 'id = %d', (int) $teamCampId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : null;
	}

	public static function countActiveOrBuildingCamps(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$res = $db->querySelect('COUNT(*) AS cnt', 'youthcamp_team', "team_id = %d AND status IN ('building','active')", $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['cnt'] ?? 0);
	}

	public static function hasCampInstance(DbConnection $db, $teamId, $campId) {
		$teamId = (int) $teamId;
		$campId = (int) $campId;
		$res = $db->querySelect('COUNT(*) AS cnt', 'youthcamp_team', "team_id = %d AND camp_id = %d AND status IN ('building','active','closed')", array($teamId, $campId), 1);
		$row = $res->fetch_array();
		$res->free();
		return ((int) ($row['cnt'] ?? 0)) > 0;
	}

	public static function processAutomation(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
		if (class_exists('YouthAcademyDataService')) {
			YouthAcademyDataService::ensureSchema($db);
		}
		$now = getNowAsTimestamp();
		$offerDays = self::getConfigOrDefaultInt('youth_camp_offer_days', 28);
		$generateDays = self::getConfigOrDefaultInt('youth_camp_generate_days', 7);
		$generateSecs = max(1, $generateDays) * 24 * 3600;
		$daySecs = 24 * 3600;

		// 1) Building -> active.
		@$db->connection->query("UPDATE `youthcamp_team` SET `status`='active', `last_cost_ts`=" . (int) $now . ", `last_generation_ts`=" . (int) $now . " WHERE `status`='building' AND `build_end_ts` > 0 AND `build_end_ts` <= " . (int) $now);

		// 2) Daily maintenance for active camps.
		$cols = array(
			'TC.id' => 'team_camp_id',
			'TC.team_id' => 'team_id',
			'TC.last_cost_ts' => 'last_cost_ts',
			'C.name' => 'camp_name',
			'C.daily_cost' => 'daily_cost'
		);
		$from = 'youthcamp_team AS TC INNER JOIN youthcamp AS C ON C.id = TC.camp_id';
		$res = $db->querySelect($cols, $from, "TC.status = 'active' AND C.active = '1'");
		while ($row = $res->fetch_array()) {
			$lastCost = (int) ($row['last_cost_ts'] ?? 0);
			if ($lastCost <= 0) {
				$lastCost = $now;
			}
			$daysDue = (int) floor(max(0, $now - $lastCost) / $daySecs);
			if ($daysDue <= 0) {
				continue;
			}
			$daysDue = min(30, $daysDue);
			$dailyCost = max(0, (int) ($row['daily_cost'] ?? 0));
			if ($dailyCost > 0) {
				$total = (int) ($dailyCost * $daysDue);
				BankAccountDataService::debitAmount($websoccer, $db, (int) $row['team_id'], $total, 'youthcamp_daily_cost_subject', (string) $row['camp_name']);
			}
			$db->queryUpdate(
				array('last_cost_ts' => $lastCost + $daysDue * $daySecs),
				'youthcamp_team',
				'id = %d',
				(int) $row['team_camp_id']
			);
		}
		$res->free();

		// 3) Weekly generation: 1 offer per camp per interval.
		$hasGeneratedPlayersTotal = self::hasColumn($db, 'youthcamp_team', 'generated_players_total');
		$colsGen = array(
			'TC.id' => 'team_camp_id',
			'TC.team_id' => 'team_id',
			'TC.camp_id' => 'camp_id',
			'TC.last_generation_ts' => 'last_generation_ts',
			'C.country' => 'camp_country'
		);
		self::addCompatibleSelectColumn($colsGen, $db, 'youthcamp_team', 'scouting_focus', 'TC.scouting_focus', 'scouting_focus', "CAST('random' AS CHAR)");
		self::addCompatibleSelectColumn($colsGen, $db, 'youthcamp_team', 'generated_players_total', 'TC.generated_players_total', 'generated_players_total', 'CAST(0 AS SIGNED)');
		self::addCompatibleSelectColumn($colsGen, $db, 'youthcamp', 'position_group', 'C.position_group', 'camp_position_group', "CAST('random' AS CHAR)");
		self::addCompatibleSelectColumn($colsGen, $db, 'youthcamp', 'quality', 'C.quality', 'camp_quality', 'CAST(70 AS SIGNED)');
		self::addCompatibleSelectColumn($colsGen, $db, 'youthcamp', 'generation_weight', 'C.generation_weight', 'camp_generation_weight', 'CAST(100 AS SIGNED)');
		$resGen = $db->querySelect($colsGen, $from, "TC.status = 'active' AND C.active = '1'");
		while ($row = $resGen->fetch_array()) {
			$lastGen = (int) ($row['last_generation_ts'] ?? 0);
			if ($lastGen <= 0) {
				// Initialize once for legacy rows; otherwise generation would never start
				// because $lastGen would be treated as "now" on every request.
				$db->queryUpdate(
					array('last_generation_ts' => (int) $now),
					'youthcamp_team',
					'id = %d',
					(int) $row['team_camp_id']
				);
				$lastGen = $now;
			}
			$effectiveGenerateSecs = $generateSecs;
			if (class_exists('StaffsDataService')) {
				$director = StaffsDataService::getActiveStaffByPosition($db, (int) $row['team_id'], 'youth_director');
				$directorStrength = (int) ($director['strength'] ?? 0);
				$intervalBonus = max(0, min(80, (int) getConfig('youth_academy_director_interval_bonus', 10)));
				$directorInfluence = max(0, min(200, (int) getConfig('youth_academy_director_influence', 100))) / 100;
				$reduction = min(.8, ($directorStrength / 100) * ($intervalBonus / 100) * $directorInfluence);
				$effectiveGenerateSecs = max($daySecs, (int) round($generateSecs * (1 - $reduction)));
			}
			$cycles = (int) floor(max(0, $now - $lastGen) / $effectiveGenerateSecs);
			if ($cycles <= 0) {
				continue;
			}
			$cycles = min(4, $cycles);
            $competition=CompetitionStrengthService::forTeam($db,0,(int)$row['team_id'],'youth');
            $competition['academy_chance']=max(1,min(30,$competition['academy_chance']+(int)round(((int)($row['camp_quality']??70)-70)/6)));
			for ($i = 0; $i < $cycles; $i++) {
				$profile = YouthPlayersDataService::generateRandomYouthProfile((string) $row['camp_country'], 16, 18,$competition);
				$search=(string)($row['scouting_focus']??'random');
				$siteFocus=(string)($row['camp_position_group']??'random');$siteWeight=max(0,min(100,(int)($row['camp_generation_weight']??100)));
				if($search==='random'&&$siteFocus!=='random'&&mt_rand(1,100)<=$siteWeight)$search=$siteFocus;
				elseif($search==='random'&&mt_rand(1,100)<=30)$search=self::getRegionalScoutingFocus((string)$row['camp_country']);
				if($search==='goalkeeper')$profile['position']='Torwart';
				elseif($search==='defense')$profile['position']=array('LV','IV','RV')[mt_rand(0,2)];
				elseif($search==='midfield')$profile['position']=array('LM','ZM','DM','OM','RM')[mt_rand(0,4)];
				elseif($search==='attack')$profile['position']=array('LS','MS','RS')[mt_rand(0,2)];
				$db->queryInsert(array(
					'team_id' => (int) $row['team_id'],
					'team_camp_id' => (int) $row['team_camp_id'],
					'camp_id' => (int) $row['camp_id'],
					'firstname' => (string) ($profile['firstname'] ?? ''),
					'lastname' => (string) ($profile['lastname'] ?? ''),
					'age' => (int) ($profile['age'] ?? 16),
					'position' => (string) ($profile['position'] ?? 'Mittelfeld'),
					'nation' => (string) ($profile['nation'] ?? ''),
					'groesse' => (int) ($profile['groesse'] ?? 180),
					'starker_fuss' => (string) ($profile['starker_fuss'] ?? 'rechts'),
					'strength' => (int) ($profile['strength'] ?? 10),
					'created_ts' => (int) $now,
					'expires_ts' => (int) ($now + max(1, $offerDays) * $daySecs),
					'status' => 'open'
				), 'youthcamp_offer');
			}
			$generationUpdate = array('last_generation_ts' => $lastGen + $cycles * $effectiveGenerateSecs);
			if ($hasGeneratedPlayersTotal) {
				$generationUpdate['generated_players_total'] = (int) ($row['generated_players_total'] ?? 0) + $cycles;
			}
			$db->queryUpdate(
				$generationUpdate,
				'youthcamp_team',
				'id = %d',
				(int) $row['team_camp_id']
			);
		}
		$resGen->free();

		// 4) Expire outdated offers.
		$expirySql = "DELETE FROM `youthcamp_offer` WHERE `status`='open' AND `expires_ts` > 0 AND `expires_ts` <= " . (int) $now;
		if (self::hasColumn($db, 'youthcamp_offer', 'observation_status') && self::hasColumn($db, 'youthcamp_offer', 'observed_until')) {
			$expirySql .= " AND (`observation_status` <> 'observing' OR `observed_until` <= " . (int) $now . ")";
		}
		@$db->connection->query($expirySql);
	}
}

?>
