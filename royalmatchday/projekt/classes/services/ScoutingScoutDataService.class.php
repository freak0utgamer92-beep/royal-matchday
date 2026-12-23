<?php

class ScoutingScoutDataService {
	const SCOUT_TABLE = 'scouting_scouts';
	const CLUB_TABLE = 'scouting_club_scouts';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::SCOUT_TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`name` varchar(128) NOT NULL,
			`nationality` varchar(64) NOT NULL DEFAULT '',
			`age` int(11) NOT NULL DEFAULT 40,
			`specialization` varchar(96) NOT NULL DEFAULT '',
			`talent_rating` int(11) NOT NULL DEFAULT 70,
			`player_analysis` int(11) NOT NULL DEFAULT 70,
			`youth_rating` int(11) NOT NULL DEFAULT 70,
			`accuracy` int(11) NOT NULL DEFAULT 70,
			`network` int(11) NOT NULL DEFAULT 70,
			`experience` int(11) NOT NULL DEFAULT 70,
			`salary` int(11) NOT NULL DEFAULT 50000,
			`contract_seasons` int(11) NOT NULL DEFAULT 2,
			`picture` varchar(255) DEFAULT NULL,
			`regions` text DEFAULT NULL,
			`market_status` varchar(24) NOT NULL DEFAULT 'available',
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `market_status` (`market_status`),
			KEY `name` (`name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::CLUB_TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`club_id` int(11) NOT NULL,
			`scout_id` int(11) NOT NULL,
			`hired_at` int(11) NOT NULL DEFAULT 0,
			`contract_until` int(11) NOT NULL DEFAULT 0,
			`salary` int(11) NOT NULL DEFAULT 0,
			`status` varchar(24) NOT NULL DEFAULT 'free',
			`current_order_id` int(11) NOT NULL DEFAULT 0,
			`dev_points` int(11) NOT NULL DEFAULT 2,
			`scout_xp` int(11) NOT NULL DEFAULT 0,
			`reputation` int(11) NOT NULL DEFAULT 35,
			`languages` varchar(255) NOT NULL DEFAULT '',
			`last_course` varchar(96) NOT NULL DEFAULT '',
			`last_course_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `club_scout_unique` (`club_id`, `scout_id`),
			KEY `club_id` (`club_id`),
			KEY `scout_id` (`scout_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::ensureClubColumn($db, 'dev_points', "int(11) NOT NULL DEFAULT 2");
		self::ensureClubColumn($db, 'scout_xp', "int(11) NOT NULL DEFAULT 0");
		self::ensureClubColumn($db, 'reputation', "int(11) NOT NULL DEFAULT 35");
		self::ensureClubColumn($db, 'languages', "varchar(255) NOT NULL DEFAULT ''");
		self::ensureClubColumn($db, 'last_course', "varchar(96) NOT NULL DEFAULT ''");
		self::ensureClubColumn($db, 'last_course_at', "int(11) NOT NULL DEFAULT 0");
	}

	private static function ensureClubColumn(DbConnection $db, $column, $definition) {
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if ($column === '') return;
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::CLUB_TABLE . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$exists = $res && $res->num_rows > 0;
		if ($res) $res->free();
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `" . self::CLUB_TABLE . "` ADD COLUMN `" . $column . "` " . $definition);
		}
	}

	public static function seedDefaults(DbConnection $db) {
		self::ensureSchema($db);
		$res = $db->querySelect('COUNT(*) AS cnt', self::SCOUT_TABLE, '1=1', null, 1);
		$row = $res->fetch_array();
		$res->free();
		if ((int) ($row['cnt'] ?? 0) > 0) {
			return;
		}

		$rows = array(
			array('Carlos Mendes', 'Portugal', 45, 'Offensivtalente', 91, 83, 88, 86, 78, 76, 85000, 2, 'Portugal=95;Spanien=82;Brasilien=61;Südamerika=58'),
			array('Erik Lund', 'Schweden', 39, 'Jugendtalente', 84, 79, 91, 82, 76, 72, 68000, 2, 'Schweden=91;Norwegen=77;Dänemark=70;Skandinavien=85'),
			array('Samuel Okoro', 'Nigeria', 43, 'Afrika Talente', 86, 75, 84, 81, 79, 68, 78000, 3, 'Westafrika=93;Nigeria=90;Frankreich=45;Afrika=68'),
			array('Marco Bellini', 'Italien', 48, 'Defensivexperte', 80, 88, 72, 90, 65, 71, 105000, 2, 'Italien=94;Schweiz=68;Österreich=62;Balkan=55'),
			array('Tobias Keller', 'Deutschland', 41, 'Datenanalyse', 82, 90, 78, 87, 71, 69, 72000, 2, 'Deutschland=94;Österreich=72;Schweiz=70;Europa=78'),
			array('Paulo Santos', 'Brasilien', 44, 'Südamerika Spezialist', 89, 81, 92, 74, 88, 76, 95000, 2, 'Brasilien=96;Argentinien=67;Uruguay=55;Kolumbien=50'),
			array('Diego Valverde', 'Argentinien', 38, 'Technik-Scout', 87, 80, 85, 76, 82, 74, 82000, 2, 'Argentinien=92;Chile=66;Uruguay=60;Südamerika=78'),
			array('Jan de Vries', 'Niederlande', 36, 'Jugendtalente', 83, 73, 85, 76, 79, 70, 68000, 1, 'Benelux=92;Skandinavien=72;Deutschland=60;Frankreich=50'),
			array('Milan Kovac', 'Kroatien', 42, 'Osteuropa Spezialist', 78, 76, 80, 78, 71, 64, 68000, 2, 'Balkan=90;Osteuropa=67;Deutschland=48;Türkei=40')
		);

		foreach ($rows as $r) {
			$db->queryInsert(array(
				'name' => $r[0],
				'nationality' => $r[1],
				'age' => $r[2],
				'specialization' => $r[3],
				'talent_rating' => $r[4],
				'player_analysis' => $r[5],
				'youth_rating' => $r[6],
				'accuracy' => $r[7],
				'network' => $r[8],
				'experience' => $r[9],
				'salary' => $r[10],
				'contract_seasons' => $r[11],
				'regions' => $r[12],
				'market_status' => 'available',
				'created_at' => getNowAsTimestamp(),
				'updated_at' => getNowAsTimestamp()
			), self::SCOUT_TABLE);
		}
	}

	public static function ensureStarterClubScouts(DbConnection $db, $clubId) {
		self::seedDefaults($db);
		$count = 0;
		$res = $db->querySelect('COUNT(*) AS cnt', self::CLUB_TABLE, 'club_id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		$count = (int) ($row['cnt'] ?? 0);
		if ($count > 0) {
			return;
		}

		$result = $db->querySelect('*', self::SCOUT_TABLE, "name IN ('Carlos Mendes', 'Erik Lund') ORDER BY id ASC", null, 2);
		while ($scout = $result->fetch_array()) {
			self::hireScout($db, $clubId, (int) $scout['id']);
		}
		$result->free();
	}

	public static function hireScout(DbConnection $db, $clubId, $scoutId) {
		self::ensureSchema($db);
		$scout = self::getScout($db, $scoutId);
		if (!$scout) {
			return false;
		}
		$exists = $db->querySelect('id', self::CLUB_TABLE, 'club_id = %d AND scout_id = %d', array((int) $clubId, (int) $scoutId), 1);
		$existsRow = $exists->fetch_array();
		$exists->free();
		if ($existsRow) {
			return true;
		}
		$db->queryInsert(array(
			'club_id' => (int) $clubId,
			'scout_id' => (int) $scoutId,
			'hired_at' => getNowAsTimestamp(),
			'contract_until' => getNowAsTimestamp() + (max(1, (int) $scout['contract_seasons']) * 365 * 24 * 60 * 60),
			'salary' => (int) $scout['salary'],
			'status' => 'free',
			'current_order_id' => 0
		), self::CLUB_TABLE);
		return true;
	}

	public static function distributeDevelopmentPoint(DbConnection $db, $clubId, $clubScoutId, $attribute) {
		self::ensureSchema($db);
		$allowed = array(
			'talent_rating' => 'Talentbewertung',
			'player_analysis' => 'Spieleranalyse',
			'youth_rating' => 'Jugendtalente',
			'accuracy' => 'Genauigkeit',
			'network' => 'Regionenkenntnis',
			'experience' => 'Arbeitsgeschwindigkeit'
		);
		if (!isset($allowed[$attribute])) {
			return false;
		}
		$clubScout = self::getClubScoutRow($db, $clubId, $clubScoutId);
		if (!$clubScout || (int) ($clubScout['dev_points'] ?? 0) < 1) {
			return false;
		}
		$scout = self::getScout($db, (int) $clubScout['scout_id']);
		if (!$scout) {
			return false;
		}
		$newValue = min(99, (int) ($scout[$attribute] ?? 0) + 1);
		$scoutUpdate = array(
			$attribute => $newValue,
			'updated_at' => getNowAsTimestamp()
		);
		if ($attribute !== 'experience') {
			$scoutUpdate['experience'] = min(99, (int) ($scout['experience'] ?? 0) + 1);
		}
		$db->queryUpdate($scoutUpdate, self::SCOUT_TABLE, 'id = %d', (int) $clubScout['scout_id']);
		$db->queryUpdate(array(
			'dev_points' => max(0, (int) ($clubScout['dev_points'] ?? 0) - 1),
			'scout_xp' => (int) ($clubScout['scout_xp'] ?? 0) + 20,
			'reputation' => min(100, (int) ($clubScout['reputation'] ?? 35) + 1)
		), self::CLUB_TABLE, 'id = %d AND club_id = %d', array((int) $clubScoutId, (int) $clubId));
		return $allowed[$attribute];
	}

	public static function bookDevelopmentCourse(DbConnection $db, $clubId, $clubScoutId, $course) {
		self::ensureSchema($db);
		$courses = self::developmentCourses();
		if (!isset($courses[$course])) {
			return false;
		}
		$clubScout = self::getClubScoutRow($db, $clubId, $clubScoutId);
		if (!$clubScout) {
			return false;
		}
		$scout = self::getScout($db, (int) $clubScout['scout_id']);
		if (!$scout) {
			return false;
		}
		$cfg = $courses[$course];
		$updates = array('updated_at' => getNowAsTimestamp());
		if (!empty($cfg['attribute'])) {
			$attr = (string) $cfg['attribute'];
			$updates[$attr] = min(99, (int) ($scout[$attr] ?? 0) + (int) $cfg['bonus']);
		}
		$db->queryUpdate($updates, self::SCOUT_TABLE, 'id = %d', (int) $clubScout['scout_id']);
		$db->queryUpdate(array(
			'dev_points' => (int) ($clubScout['dev_points'] ?? 0) + (int) $cfg['points'],
			'scout_xp' => (int) ($clubScout['scout_xp'] ?? 0) + (int) $cfg['xp'],
			'reputation' => min(100, (int) ($clubScout['reputation'] ?? 35) + (int) $cfg['reputation']),
			'languages' => self::mergeLanguage((string) ($clubScout['languages'] ?? ''), (string) ($cfg['language'] ?? '')),
			'last_course' => (string) $cfg['label'],
			'last_course_at' => getNowAsTimestamp()
		), self::CLUB_TABLE, 'id = %d AND club_id = %d', array((int) $clubScoutId, (int) $clubId));
		return $cfg;
	}

	public static function developmentCourses() {
		return array(
			'data_analysis' => array('label' => 'Datenanalyse', 'attribute' => 'player_analysis', 'bonus' => 2, 'points' => 1, 'xp' => 60, 'reputation' => 1, 'cost' => 250000, 'duration' => 14, 'hint' => '+2 Spieleranalyse'),
			'talent_detection' => array('label' => 'Talenterkennung', 'attribute' => 'talent_rating', 'bonus' => 3, 'points' => 1, 'xp' => 80, 'reputation' => 2, 'cost' => 500000, 'duration' => 21, 'hint' => '+3 Talentbewertung'),
			'youth_development' => array('label' => 'Jugendförderung', 'attribute' => 'youth_rating', 'bonus' => 4, 'points' => 1, 'xp' => 80, 'reputation' => 2, 'cost' => 450000, 'duration' => 21, 'hint' => '+4 Jugendtalente'),
			'negotiation' => array('label' => 'Verhandlungstraining', 'attribute' => 'accuracy', 'bonus' => 3, 'points' => 1, 'xp' => 70, 'reputation' => 1, 'cost' => 350000, 'duration' => 14, 'hint' => '+3 Berichtssicherheit'),
			'language_pt' => array('label' => 'Sprachkurs Portugiesisch', 'attribute' => '', 'bonus' => 0, 'points' => 1, 'xp' => 50, 'reputation' => 1, 'cost' => 180000, 'duration' => 14, 'hint' => 'Sprache: PT', 'language' => 'PT')
		);
	}

	private static function getClubScoutRow(DbConnection $db, $clubId, $clubScoutId) {
		$res = $db->querySelect('*', self::CLUB_TABLE, 'id = %d AND club_id = %d', array((int) $clubScoutId, (int) $clubId), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		return $row ? $row : null;
	}

	private static function mergeLanguage($raw, $language) {
		$languages = array();
		foreach (explode(',', (string) $raw) as $item) {
			$item = strtoupper(trim($item));
			if ($item !== '') $languages[] = $item;
		}
		$language = strtoupper(trim((string) $language));
		if ($language !== '') $languages[] = $language;
		$languages = array_values(array_unique($languages));
		return implode(', ', $languages);
	}

	public static function releaseScout(DbConnection $db, $clubId, $clubScoutId) {
		self::ensureSchema($db);
		$db->queryDelete(self::CLUB_TABLE, 'id = %d AND club_id = %d', array((int) $clubScoutId, (int) $clubId));
	}

	public static function assignFreeScoutToOrder(DbConnection $db, $clubId, $orderId) {
		self::ensureStarterClubScouts($db, $clubId);
		$result = $db->querySelect('CS.id, CS.scout_id', self::CLUB_TABLE . ' AS CS', "CS.club_id = %d AND (CS.current_order_id = 0 OR CS.current_order_id IS NULL) ORDER BY CS.id ASC", (int) $clubId, 1);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) {
			return 0;
		}
		$db->queryUpdate(array('status' => 'mission', 'current_order_id' => (int) $orderId), self::CLUB_TABLE, 'id = %d', (int) $row['id']);
		return (int) $row['scout_id'];
	}

	public static function updateScoutAssignment(DbConnection $db, $clubId, $orderId, $scoutId) {
		self::ensureSchema($db);
		$db->queryUpdate(array('status' => 'free', 'current_order_id' => 0), self::CLUB_TABLE, 'club_id = %d AND current_order_id = %d', array((int) $clubId, (int) $orderId));
		if ((int) $scoutId > 0) {
			$db->queryUpdate(array('status' => 'mission', 'current_order_id' => (int) $orderId), self::CLUB_TABLE, 'club_id = %d AND scout_id = %d', array((int) $clubId, (int) $scoutId));
		}
	}

	public static function getScout(DbConnection $db, $scoutId) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', self::SCOUT_TABLE, 'id = %d', (int) $scoutId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : null;
	}

	public static function getClubScouts(DbConnection $db, $clubId) {
		self::ensureStarterClubScouts($db, $clubId);
		$rows = array();
		$result = $db->querySelect('CS.id AS club_scout_id, CS.status AS club_status, CS.current_order_id, CS.contract_until, CS.salary AS club_salary, CS.dev_points, CS.scout_xp, CS.reputation, CS.languages AS club_languages, CS.last_course, CS.last_course_at, S.*', self::CLUB_TABLE . ' AS CS INNER JOIN ' . self::SCOUT_TABLE . ' AS S ON S.id = CS.scout_id', 'CS.club_id = %d ORDER BY CS.id ASC', (int) $clubId, 50);
		while ($row = $result->fetch_array()) {
			$rows[] = self::decorateScout($row);
		}
		$result->free();
		return $rows;
	}

	public static function getMarketScouts(DbConnection $db, $clubId) {
		self::seedDefaults($db);
		$rows = array();
		$result = $db->querySelect('S.*', self::SCOUT_TABLE . ' AS S LEFT JOIN ' . self::CLUB_TABLE . ' AS CS ON CS.scout_id = S.id AND CS.club_id = ' . (int) $clubId, "CS.id IS NULL AND S.market_status = 'available' ORDER BY S.talent_rating DESC, S.salary ASC", null, 50);
		while ($row = $result->fetch_array()) {
			$rows[] = self::decorateScout($row);
		}
		$result->free();
		return $rows;
	}

	public static function getKpis(DbConnection $db, $clubId) {
		$scouts = self::getClubScouts($db, $clubId);
		$total = count($scouts);
		$mission = 0;
		$salary = 0;
		$network = 0;
		foreach ($scouts as $s) {
			if ($s['club_status'] === 'mission') $mission++;
			$salary += (int) $s['salary'];
			$network += (int) $s['network'];
		}
		return array(
			'active' => $total,
			'max' => 8,
			'mission' => $mission,
			'free' => max(0, $total - $mission),
			'salary' => $salary,
			'network' => $total ? (int) round($network / $total) : 0
		);
	}

	public static function getCoverageByContinent(DbConnection $db, $clubId) {
		$scouts = self::getClubScouts($db, $clubId);
		$buckets = array(
			'Europa' => array(),
			'Südamerika' => array(),
			'Afrika' => array(),
			'Asien' => array(),
			'Nordamerika' => array(),
			'Ozeanien' => array()
		);

		foreach ($scouts as $scout) {
			foreach ((array) ($scout['regions'] ?? array()) as $region) {
				$continent = self::continentForRegion((string) ($region['name'] ?? ''));
				if ($continent && isset($buckets[$continent])) {
					$buckets[$continent][] = max(0, min(100, (int) ($region['value'] ?? 0)));
				}
			}
		}

		$out = array();
		foreach ($buckets as $label => $values) {
			$value = count($values) ? (int) round(array_sum($values) / count($values)) : 0;
			$out[] = array('region' => $label, 'value' => $value);
		}
		return $out;
	}

	public static function getNetworkCoverage(DbConnection $db, $clubId) {
		$coverage = self::getCoverageByContinent($db, $clubId);
		if (!count($coverage)) return 0;
		$sum = 0;
		foreach ($coverage as $row) {
			$sum += (int) ($row['value'] ?? 0);
		}
		return (int) round($sum / max(1, count($coverage)));
	}

	public static function decorateScout(array $row) {
		$regions = self::parseRegions((string) ($row['regions'] ?? ''));
		$name = (string) ($row['name'] ?? '');
		$initials = '';
		foreach (preg_split('/\s+/', trim($name)) as $part) {
			if ($part !== '') $initials .= strtoupper(substr($part, 0, 1));
		}
		return array(
			'id' => (int) ($row['id'] ?? 0),
			'club_scout_id' => (int) ($row['club_scout_id'] ?? 0),
			'name' => $name,
			'initials' => substr($initials, 0, 2),
			'nationality' => (string) ($row['nationality'] ?? ''),
			'age' => (int) ($row['age'] ?? 0),
			'specialization' => (string) ($row['specialization'] ?? ''),
			'talent_rating' => (int) ($row['talent_rating'] ?? 0),
			'player_analysis' => (int) ($row['player_analysis'] ?? 0),
			'youth_rating' => (int) ($row['youth_rating'] ?? 0),
			'accuracy' => (int) ($row['accuracy'] ?? 0),
			'network' => (int) ($row['network'] ?? 0),
			'experience' => (int) ($row['experience'] ?? 0),
			'level' => self::levelFromExperience((int) ($row['experience'] ?? 0), (int) ($row['scout_xp'] ?? 0)),
			'level_label' => self::levelLabel(self::levelFromExperience((int) ($row['experience'] ?? 0), (int) ($row['scout_xp'] ?? 0))),
			'dev_points' => max(0, (int) ($row['dev_points'] ?? 2)),
			'scout_xp' => max(0, (int) ($row['scout_xp'] ?? 0)),
			'reputation' => max(0, min(100, (int) ($row['reputation'] ?? 35))),
			'languages' => self::languagesForScout($row),
			'last_course' => (string) ($row['last_course'] ?? ''),
			'last_course_at' => (int) ($row['last_course_at'] ?? 0),
			'salary' => (int) ($row['club_salary'] ?? ($row['salary'] ?? 0)),
			'contract_seasons' => (int) ($row['contract_seasons'] ?? 0),
			'picture' => (string) ($row['picture'] ?? ''),
			'regions' => $regions,
			'top_region' => count($regions) ? $regions[0]['name'] : '',
			'club_status' => (string) ($row['club_status'] ?? 'market'),
			'current_order_id' => (int) ($row['current_order_id'] ?? 0)
		);
	}

	private static function levelFromExperience($experience, $xp) {
		return max(1, min(7, (int) floor((max(0, $experience - 55) + max(0, $xp / 25)) / 8) + 1));
	}

	private static function levelLabel($level) {
		$labels = array(1 => 'Anfänger', 2 => 'Junior Scout', 3 => 'Scout', 4 => 'Senior Scout', 5 => 'Chefscout', 6 => 'Elite Scout', 7 => 'Weltklasse Scout');
		return $labels[max(1, min(7, (int) $level))];
	}

	private static function languagesForScout(array $row) {
		$base = array('EN');
		$nat = (string) ($row['nationality'] ?? '');
		if ($nat === 'Portugal' || $nat === 'Brasilien') $base = array('PT', 'ES');
		elseif ($nat === 'Deutschland') $base = array('DE', 'EN');
		elseif ($nat === 'Schweden') $base = array('SV', 'EN');
		elseif ($nat === 'Italien') $base = array('IT', 'EN');
		elseif ($nat === 'Nigeria') $base = array('EN', 'FR');
		$extra = array();
		foreach (explode(',', (string) ($row['club_languages'] ?? '')) as $item) {
			$item = strtoupper(trim($item));
			if ($item !== '') $extra[] = $item;
		}
		return implode(', ', array_values(array_unique(array_merge($base, $extra))));
	}

	public static function parseRegions($raw) {
		$out = array();
		foreach (explode(';', (string) $raw) as $pair) {
			$pair = trim($pair);
			if ($pair === '') continue;
			$parts = explode('=', $pair, 2);
			$name = trim($parts[0]);
			$value = isset($parts[1]) ? (int) trim($parts[1]) : 0;
			$out[] = array('name' => $name, 'value' => max(0, min(100, $value)));
		}
		return $out;
	}

	private static function continentForRegion($name) {
		$text = strtolower(trim((string) $name));
		$text = strtr($text, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'á' => 'a', 'í' => 'i', 'ó' => 'o'));
		$map = array(
			'Europa' => array('europa', 'westeuropa', 'osteuropa', 'suedeuropa', 'nordeuropa', 'skandinavien', 'benelux', 'balkan', 'deutschland', 'oesterreich', 'schweiz', 'spanien', 'portugal', 'italien', 'frankreich', 'niederlande', 'schweden', 'norwegen', 'daenemark', 'kroatien', 'polen', 'tschechien', 'tuerkei'),
			'Südamerika' => array('suedamerika', 'brasilien', 'argentinien', 'uruguay', 'chile', 'kolumbien', 'peru', 'paraguay', 'ecuador', 'bolivien', 'venezuela'),
			'Afrika' => array('afrika', 'westafrika', 'nordafrika', 'nigeria', 'marokko', 'ghana', 'senegal', 'kamerun', 'elfenbeinkueste', 'aegypten', 'suedafrika', 'algerien', 'tunesien'),
			'Asien' => array('asien', 'japan', 'suedkorea', 'china', 'saudi', 'katar', 'iran', 'indien'),
			'Nordamerika' => array('nordamerika', 'usa', 'mexiko', 'kanada', 'costa rica', 'jamaika'),
			'Ozeanien' => array('ozeanien', 'australien', 'neuseeland')
		);
		foreach ($map as $continent => $needles) {
			foreach ($needles as $needle) {
				if (strpos($text, $needle) !== false) {
					return $continent;
				}
			}
		}
		return '';
	}
}

?>
