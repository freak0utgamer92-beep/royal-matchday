<?php
/******************************************************
 *
 * This file is part of OpenWebSoccer-Sim.
 *
 ******************************************************/

/**
 * Data service for staff (Mitarbeiter).
 */
class StaffsDataService {

	// Staff positions
	const POS_CO_TRAINER = 'co_trainer';
	const POS_GOALKEEPER_TRAINER = 'goalkeeper_trainer';
	const POS_DOCTOR = 'team_doctor';
	const POS_SCOUT = 'scout';
	const POS_ANALYST = 'tactical_analyst';
	const POS_TRANSLATOR = 'translator';
	const POS_FITNESS_TRAINER = 'fitness_trainer';
	const POS_PHYSIO = 'physiotherapist';
	const POS_PLAYER_ANALYST = 'player_analyst';
	const POS_PERFORMANCE_ANALYST = 'performance_analyst';
	const POS_RESERVE_TRAINER = 'reserve_trainer';
	const POS_YOUTH_TRAINER = 'youth_trainer';
	const POS_YOUTH_DIRECTOR = 'youth_director';
	const POS_FAN_OFFICER = 'fan_officer';
	const POS_STADIUM_ANNOUNCER = 'stadium_announcer';
	const POS_FANSHOP_MANAGER = 'fanshop_manager';

	// Staff positions labels for UI (Deutsch).
	public static function getPositionLabelDe($position) {
		$pos = (string) $position;
		switch ($pos) {
			case self::POS_CO_TRAINER:
				return 'Co-Trainer';
			case self::POS_GOALKEEPER_TRAINER:
				return 'Torwarttrainer';
			case self::POS_DOCTOR:
				return 'Mannschaftsarzt';
			case self::POS_SCOUT:
				return 'Scout';
			case self::POS_ANALYST:
				return 'Taktikanalyst';
			case self::POS_TRANSLATOR:
				return 'Dolmetscher';
			case self::POS_FITNESS_TRAINER:
				return 'Fitnesstrainer';
			case self::POS_PHYSIO:
				return 'Physiotherapeut';
			case self::POS_PLAYER_ANALYST:
				return 'Spieleranalyst';
			case self::POS_PERFORMANCE_ANALYST:
				return 'Leistungsanalyst';
			case self::POS_RESERVE_TRAINER:
				return 'Reservetrainer';
			case self::POS_YOUTH_TRAINER:
				return 'Jugendtrainer';
			case self::POS_YOUTH_DIRECTOR:
				return 'Jugendabteilungsleiter';
			case self::POS_FAN_OFFICER:
				return 'Fanbeauftragter';
			case self::POS_STADIUM_ANNOUNCER:
				return 'Stadionsprecher';
			case self::POS_FANSHOP_MANAGER:
				return 'Fanshop-Manager';
			default:
				return $pos;
		}
	}

	/**
	 * Safe config getter: returns default if config key is missing.
	 * getConfig() throws on missing entries.
	 */
	public static function getConfigOrDefault($key, $default) {
		try {
			$v = getConfig($key);
			if ($v === NULL) {
				return $default;
			}
			$vStr = (string) $v;
			// treat empty string as missing
			return strlen($vStr) ? $v : $default;
		} catch (Exception $e) {
			return $default;
		}
	}

	public static function getConfigOrDefaultInt($key, $default) {
		return (int) self::getConfigOrDefault($key, $default);
	}

	public static function getConfigOrDefaultFloat($key, $default) {
		return (float) self::getConfigOrDefault($key, $default);
	}

	private static function hasStaffColumn(DbConnection $db, $columnName) {
		$columnName = trim((string) $columnName);
		if (!strlen($columnName)) {
			return false;
		}
		$escaped = $columnName;
		if (isset($db->connection) && method_exists($db->connection, 'real_escape_string')) {
			$escaped = $db->connection->real_escape_string($columnName);
		} else {
			$escaped = addslashes($columnName);
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `staff_member` LIKE '" . $escaped . "'");
		if (!$res) {
			return false;
		}
		$exists = ((int) $res->num_rows) > 0;
		$res->free();
		return $exists;
	}

	/**
	 * Creates/updates required DB tables.
	 */
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('StaffCenterService') && StaffCenterService::installed($db)) {
			return true;
		}
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		// staff members table
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `staff_member` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`position` enum('co_trainer','goalkeeper_trainer','team_doctor','scout','tactical_analyst','translator','fitness_trainer','physiotherapist','player_analyst','performance_analyst','reserve_trainer','youth_trainer','youth_director','fan_officer','stadium_announcer','fanshop_manager') NOT NULL,
			`team_id` int(10) NOT NULL DEFAULT 0,
			`status` enum('market','active') NOT NULL DEFAULT 'market',
			`name` varchar(60) NOT NULL,
			`nationality` varchar(30) NOT NULL DEFAULT '',
			`age` tinyint(3) NOT NULL DEFAULT 0,
			`strength` tinyint(3) NOT NULL DEFAULT 0,
			`tactics` tinyint(3) NOT NULL DEFAULT 50,
			`experience` tinyint(3) NOT NULL DEFAULT 50,
			`organization` tinyint(3) NOT NULL DEFAULT 50,
			`marketing` tinyint(3) NOT NULL DEFAULT 50,
			`sales` tinyint(3) NOT NULL DEFAULT 50,
			`trend` tinyint(3) NOT NULL DEFAULT 50,
			`efficiency` tinyint(3) NOT NULL DEFAULT 50,
			`salary_weekly_base` int(11) NOT NULL DEFAULT 0,
			`contract_seasons_total` tinyint(3) NOT NULL DEFAULT 1,
			`contract_seasons_remaining` tinyint(3) NOT NULL DEFAULT 0,
			`last_salary_week` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_staff_team_pos_status` (`team_id`,`position`,`status`),
			KEY `idx_staff_status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		// Extend enum for existing installations.
		@$db->connection->query("ALTER TABLE `staff_member` MODIFY `position` enum('co_trainer','goalkeeper_trainer','team_doctor','scout','tactical_analyst','translator','fitness_trainer','physiotherapist','player_analyst','performance_analyst','reserve_trainer','youth_trainer','youth_director','fan_officer','stadium_announcer','fanshop_manager') NOT NULL");
		if (!self::hasStaffColumn($db, 'tactics')) {
			@$db->connection->query("ALTER TABLE `staff_member` ADD COLUMN `tactics` tinyint(3) NOT NULL DEFAULT 50 AFTER `strength`");
		}
		if (!self::hasStaffColumn($db, 'experience')) {
			$after = self::hasStaffColumn($db, 'tactics') ? 'tactics' : 'strength';
			@$db->connection->query("ALTER TABLE `staff_member` ADD COLUMN `experience` tinyint(3) NOT NULL DEFAULT 50 AFTER `" . $after . "`");
		}
		$commerceColumns = array('organization', 'marketing', 'sales', 'trend', 'efficiency');
		$afterColumn = 'experience';
		foreach ($commerceColumns as $column) {
			if (!self::hasStaffColumn($db, $column)) {
				@$db->connection->query("ALTER TABLE `staff_member` ADD COLUMN `" . $column . "` tinyint(3) NOT NULL DEFAULT 50 AFTER `" . $afterColumn . "`");
			}
			$afterColumn = $column;
		}

		// In case the table existed from an older deploy: widen nationality.
		@$db->connection->query("ALTER TABLE `staff_member` MODIFY `nationality` varchar(30) NOT NULL DEFAULT ''");

		// single row meta for market refresh timestamp
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `staff_market_state` (
			`id` int(1) NOT NULL,
			`last_refresh_ts` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		// ensure row exists
		$res = @$db->connection->query("SELECT `id` FROM `staff_market_state` WHERE `id` = 1");
		if ($res && $res->num_rows < 1) {
			@$db->connection->query("INSERT INTO `staff_market_state` (`id`,`last_refresh_ts`) VALUES (1,0)");
		}
		if ($res) {
			$res->free();
		}

		// global cooldown after dismiss to block hires for 24h
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `staff_hire_cooldown` (
			`team_id` int(10) NOT NULL,
			`cooldown_until_ts` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`team_id`),
			KEY `idx_staff_hire_cooldown_until` (`cooldown_until_ts`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		// per-season dismissal limit: 1 dismissal per position per season
		// Use VARCHAR instead of ENUM for better compatibility with older MySQL setups.
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `staff_dismissal_log` (
			`team_id` int(10) NOT NULL,
			`position` varchar(30) NOT NULL,
			`season_id` int(10) NOT NULL,
			`dismissed_ts` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`team_id`,`position`,`season_id`),
			KEY `idx_staff_dismissal_season` (`season_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	private static function _hasTable(DbConnection $db, $table) {
		if (!$db || !(string) $table) {
			return false;
		}
		$table = (string) $table;
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	/**
	 * Returns current season id for the team (league where beendet='0'), or 0.
	 */
	public static function getCurrentSeasonIdForTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		try {
			$teamId = (int) $teamId;
			if ($teamId < 1) {
				return 0;
			}
			$leagueRowRes = $db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
			$leagueRow = $leagueRowRes->fetch_array();
			$leagueRowRes->free();
			$leagueId = ($leagueRow && isset($leagueRow['liga_id'])) ? (int) $leagueRow['liga_id'] : 0;
			if ($leagueId < 1) {
				return 0;
			}

			$seasonRes = $db->querySelect('id', 'saison',
				'liga_id = %d AND beendet = \'0\' ORDER BY name DESC', $leagueId, 1);
			$seasonRow = $seasonRes->fetch_array();
			$seasonRes->free();
			return ($seasonRow && isset($seasonRow['id'])) ? (int) $seasonRow['id'] : 0;
		} catch (Exception $e) {
			return 0;
		}
	}

	public static function hasDismissedPositionThisSeason(DbConnection $db, $teamId, $position, $seasonId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		$position = (string) $position;
		if ($teamId < 1 || $seasonId < 1 || !strlen($position)) {
			return false;
		}

		// If schema migration failed for some reason, don't crash the UI.
		if (!self::_hasTable($db, 'staff_dismissal_log')) {
			return false;
		}

		try {
			$res = $db->querySelect('COUNT(*) AS cnt', 'staff_dismissal_log',
				"team_id = %d AND position = '%s' AND season_id = %d",
				array($teamId, $position, $seasonId), 1);
			$row = $res->fetch_array();
			$res->free();
			$cnt = ($row && isset($row['cnt'])) ? (int) $row['cnt'] : 0;
			return $cnt > 0;
		} catch (Exception $e) {
			// Fail open: load UI without the limit info.
			return false;
		}
	}

	public static function computeSalaryWeeklyBase($strength) {
		$strength = max(0, (int) $strength);
		$factor = (int) self::getConfigOrDefaultInt('staff_salary_factor_per_strength', 160);
		if ($factor < 0) {
			$factor = 0;
		}
		$weekly = (int) round($strength * $factor);
		if ($weekly < 2500) {
			$weekly = 2500;
		}
		return $weekly;
	}

	private static function computeProfileWeeklySalary($strength, $experience) {
		$strength = max(0, min(100, (int) $strength));
		$experience = max(0, min(100, (int) $experience));
		$weekly = 1200 + ($strength * 70) + ($experience * 35);
		return max(2500, (int) round($weekly));
	}

	public static function getStaffMemberById(DbConnection $db, $staffId) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', 'staff_member', 'id = %d', (int) $staffId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : NULL;
	}

	public static function getActiveStaffByPositionForTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', 'staff_member',
			"team_id = %d AND status = 'active'", (int) $teamId);
		$out = array();
		while ($r = $result->fetch_array()) {
			$out[(string) $r['position']] = $r;
		}
		$result->free();
		return $out;
	}

	public static function getActiveStaffByPosition(DbConnection $db, $teamId, $position) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', 'staff_member',
			"team_id = %d AND status = 'active' AND position = '%s'", array((int) $teamId, (string) $position), 1);
		$r = $res->fetch_array();
		$res->free();
		return $r ? $r : NULL;
	}

	/**
	 * Team country for "nationality" comparisons (league land).
	 */
	public static function getTeamCountryCode(DbConnection $db, $teamId) {
		$columns['L.land'] = 'team_country';
		$fromTable = 'verein AS C INNER JOIN liga AS L ON C.liga_id = L.id';
		$result = $db->querySelect($columns, $fromTable, 'C.id = %d', (int) $teamId, 1);
		$r = $result->fetch_array();
		$result->free();
		return $r && isset($r['team_country']) ? (string) $r['team_country'] : '';
	}

	private static function getNationalityMultiplier($staffNationality, $teamCountry) {
		$s = (string) $staffNationality;
		$t = (string) $teamCountry;
		$sameMult = (float) self::getConfigOrDefaultFloat('staff_nationality_same_multiplier', 1.05);
		$otherMult = (float) self::getConfigOrDefaultFloat('staff_nationality_other_multiplier', 0.95);
		if ($sameMult <= 0) {
			$sameMult = 1.0;
		}
		if ($otherMult <= 0) {
			$otherMult = 1.0;
		}
		if (strlen($s) > 0 && $s === $t) {
			return $sameMult;
		}
		return $otherMult;
	}

	/**
	 * Calculates analyst bonus in percent (0..cap).
	 */
	public static function getAnalystBonusPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return 0.0;
		}
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0.0;
		}
		$analyst = self::getActiveStaffByPosition($db, $teamId, self::POS_ANALYST);
		if (!$analyst) {
			return 0.0;
		}
		$strength = (int) $analyst['strength'];

		$basePct = (float) self::getConfigOrDefaultFloat('staff_analyst_match_bonus_pct', 20);
		$capPct = (float) self::getConfigOrDefaultFloat('staff_analyst_match_bonus_cap_pct', 10);
		if ($capPct <= 0) {
			$capPct = 10.0;
		}

		$bonus = ($strength / 100.0) * $basePct;

		$teamCountry = self::getTeamCountryCode($db, $teamId);
		$mult = self::getNationalityMultiplier($analyst['nationality'], $teamCountry);
		$bonus *= $mult;

		return max(0.0, min($capPct, $bonus));
	}

	public static function getActiveStaffForCoTrainerBonus(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}
		return self::getActiveStaffByPosition($db, (int) $teamId, self::POS_CO_TRAINER);
	}

	public static function getActiveStaffForDoctorBonus(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}
		return self::getActiveStaffByPosition($db, (int) $teamId, self::POS_DOCTOR);
	}

	public static function getActiveFanshopManager(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}
		return self::getActiveStaffByPosition($db, (int) $teamId, self::POS_FANSHOP_MANAGER);
	}

	public static function getFanshopRevenueBonusPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$staff = self::getActiveFanshopManager($websoccer, $db, $teamId);
		if (!$staff) {
			return 0.0;
		}
		$score = ((int) ($staff['sales'] ?? 50) * 0.45) + ((int) ($staff['marketing'] ?? 50) * 0.35) + ((int) ($staff['trend'] ?? 50) * 0.20);
		$synergy=class_exists('StaffCenterService') ? StaffCenterService::fanshopSynergy($db,(int)$teamId,$staff) : 0.0;
		return max(0.0, min(12.0, round($score / 100.0 * 10.0 + $synergy, 1)));
	}

	public static function getFanshopProductionCostReductionPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$staff = self::getActiveFanshopManager($websoccer, $db, $teamId);
		if (!$staff) {
			return 0.0;
		}
		$score = ((int) ($staff['efficiency'] ?? 50) * 0.72) + ((int) ($staff['organization'] ?? 50) * 0.28);
		return max(0.0, min(8.0, round($score / 100.0 * 6.0, 1)));
	}

	public static function getFanshopCollectionBonusPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$staff = self::getActiveFanshopManager($websoccer, $db, $teamId);
		if (!$staff) {
			return 0.0;
		}
		$score = ((int) ($staff['marketing'] ?? 50) * 0.55) + ((int) ($staff['trend'] ?? 50) * 0.45);
		$synergy=class_exists('StaffCenterService') ? StaffCenterService::fanshopSynergy($db,(int)$teamId,$staff) : 0.0;
		return max(0.0, min(12.0, round($score / 100.0 * 10.0 + $synergy, 1)));
	}

	/**
	 * Starts hiring a staff member (slot must be empty).
	 *
	 * @throws Exception on illegal state.
	 */
	public static function hireStaff(WebSoccer $websoccer, DbConnection $db, $teamId, $staffId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$staffId = (int) $staffId;
		if ($teamId < 1) {
			throw new Exception('Invalid team.');
		}
		if ($staffId < 1) {
			throw new Exception('Invalid staff.');
		}

		$cooldownUntil = self::getHireCooldownUntilTs($db, $teamId);
		$now = getNowAsTimestamp();
		if ($cooldownUntil > $now) {
			$remainingSeconds = $cooldownUntil - $now;
			// Convert to hours to display without too much precision.
			$remainingHours = (int) ceil($remainingSeconds / 3600.0);
			throw new Exception(getMessage('mitarbeiter_error_hire_cooldown', array($remainingHours)));
		}

		$staff = self::getStaffMemberById($db, $staffId);
		if (!$staff || (int) $staff['team_id'] !== 0 || $staff['status'] !== 'market') {
			throw new Exception('Illegal staff selection.');
		}

		$position = (string) $staff['position'];
		$existing = self::getActiveStaffByPosition($db, $teamId, $position);
		if ($existing) {
			throw new Exception('Position is not empty.');
		}

		$db->queryUpdate(array(
			'team_id' => (string) $teamId,
			'status' => 'active',
			'contract_seasons_remaining' => (string) (int) $staff['contract_seasons_total'],
			'last_salary_week' => '0'
		), 'staff_member', 'id = %d', $staffId);
	}

	/**
	 * @return int cooldown timestamp (unix seconds) or 0.
	 */
	public static function getHireCooldownUntilTs(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$res = $db->querySelect('cooldown_until_ts', 'staff_hire_cooldown', 'team_id = %d', $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row && isset($row['cooldown_until_ts']) ? (int) $row['cooldown_until_ts'] : 0;
	}

	public static function setHireCooldownUntilTs(DbConnection $db, $teamId, $untilTs) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$untilTs = (int) $untilTs;
		if ($teamId < 1) {
			return;
		}
		if ($untilTs < 0) {
			$untilTs = 0;
		}
		// upsert style for PK collision
		$db->queryUpdate(array(
			'cooldown_until_ts' => (string) $untilTs
		), 'staff_hire_cooldown', 'team_id = %d', $teamId);

		// If row does not exist yet, insert it.
		// (queryUpdate above would affect 0 rows, so check quickly.)
		$check = $db->querySelect('team_id', 'staff_hire_cooldown', 'team_id = %d', $teamId, 1);
		$checkRow = $check->fetch_array();
		$check->free();
		if (!$checkRow) {
			$db->queryInsert(array(
				'team_id' => (string) $teamId,
				'cooldown_until_ts' => (string) $untilTs
			), 'staff_hire_cooldown');
		}
	}

	/**
	 * Calculates one-time dismissal compensation ("complete salary until contract end").
	 */
	public static function calculateDismissCompensation(WebSoccer $websoccer, DbConnection $db, array $staff) {
		$remainingSeasons = (int) (isset($staff['contract_seasons_remaining']) ? $staff['contract_seasons_remaining'] : 0);
		if ($remainingSeasons <= 0) {
			return 0;
		}

		$seasonSalary = self::getFinalSeasonSalary($websoccer, $db, $staff);
		if ($seasonSalary <= 0) {
			return 0;
		}
		return (int) round($seasonSalary * $remainingSeasons);
	}

	/**
	 * Dismiss staff (slot becomes empty and staff goes back to market).
	 */
	public static function dismissStaff(WebSoccer $websoccer, DbConnection $db, $teamId, $position) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			throw new Exception('Invalid team.');
		}
		$position = (string) $position;

		$staff = self::getActiveStaffByPosition($db, $teamId, $position);
		if (!$staff) {
			return;
		}

		// Restriction: only one dismissal per position per season.
		$seasonId = self::getCurrentSeasonIdForTeam($db, $teamId);
		if ($seasonId > 0 && self::hasDismissedPositionThisSeason($db, $teamId, $position, $seasonId)) {
			throw new Exception(getMessage('mitarbeiter_error_dismiss_limit_per_season'));
		}

		$nowTs = getNowAsTimestamp();

		// Compensation: pay full salary until contract end (one-time).
		$compensation = self::calculateDismissCompensation($websoccer, $db, $staff);
		if ($compensation > 0) {
			BankAccountDataService::debitAmount($websoccer, $db, $teamId, $compensation,
				'staff_dismiss_compensation_subject', self::getConfigOrDefault('projectname', 'owspro'));
		}

		// After dismissal: block any hiring for 24h.
		$cooldownUntil = $nowTs + 24 * 3600;
		$existingCooldown = self::getHireCooldownUntilTs($db, $teamId);
		if ($existingCooldown > $cooldownUntil) {
			$cooldownUntil = $existingCooldown;
		}
		self::setHireCooldownUntilTs($db, $teamId, $cooldownUntil);

		$db->queryUpdate(array(
			'team_id' => '0',
			'status' => 'market',
			'contract_seasons_remaining' => (string) (int) $staff['contract_seasons_total'],
			'last_salary_week' => '0'
		), 'staff_member', 'id = %d', (int) $staff['id']);

		// Record the dismissal to enforce "1 dismissal per position per season".
		if ($seasonId > 0 && self::_hasTable($db, 'staff_dismissal_log')) {
			$db->queryInsert(array(
				'team_id' => (string) $teamId,
				'position' => (string) $position,
				'season_id' => (string) $seasonId,
				'dismissed_ts' => (string) $nowTs,
			), 'staff_dismissal_log');
		}
	}

	/**
	 * Computes the current "week bucket" for weekly salary.
	 */
	public static function getCurrentSalaryWeekBucket() {
		$weekSeconds = 7 * 24 * 3600;
		return (int) floor(getNowAsTimestamp() / max(1, $weekSeconds));
	}

	public static function getFinalWeeklySalary(WebSoccer $websoccer, DbConnection $db, array $staffRow) {
		if (isset($staffRow['contract_salary_season'])) {
			return (int) round($staffRow['contract_salary_season'] / self::getSalaryWeeksPerSeason());
		}
		$strength = isset($staffRow['strength']) ? (int) $staffRow['strength'] : 50;
		$experience = isset($staffRow['experience']) ? (int) $staffRow['experience'] : 50;
		$weekly = self::computeProfileWeeklySalary($strength, $experience);
		$mult = (float) self::getConfigOrDefaultFloat('staff_salary_global_multiplier', 1.0);
		if ($mult <= 0) {
			$mult = 1.0;
		}
		$weekly = (int) round($weekly * $mult);
		$seasonCap = self::getSeasonSalaryCap();
		if ($seasonCap > 0) {
			$maxWeeklyByCap = (int) floor($seasonCap / max(1, self::getSalaryWeeksPerSeason()));
			if ($maxWeeklyByCap > 0) {
				$weekly = min($weekly, $maxWeeklyByCap);
			}
		}
		return max(0, $weekly);
	}

	public static function getFinalSeasonSalary(WebSoccer $websoccer, DbConnection $db, array $staffRow) {
		if (isset($staffRow['contract_salary_season'])) {
			return (int) $staffRow['contract_salary_season'];
		}
		$season = (int) round(self::getFinalWeeklySalary($websoccer, $db, $staffRow) * self::getSalaryWeeksPerSeason());
		$seasonCap = self::getSeasonSalaryCap();
		if ($seasonCap > 0) {
			$season = min($season, $seasonCap);
		}
		return max(0, $season);
	}

	public static function getSalaryWeeksPerSeason() {
		$weeksPerSeason = (int) self::getConfigOrDefaultInt('finance_staff_weekly_salary_weeks_per_season', 34);
		if ($weeksPerSeason <= 0) {
			$weeksPerSeason = 34;
		}
		return $weeksPerSeason;
	}

	public static function getSeasonSalaryCap() {
		$cap = (int) self::getConfigOrDefaultInt('staff_salary_season_cap', 450000);
		if ($cap < 0) {
			$cap = 0;
		}
		return $cap;
	}

	/**
	 * Refreshes the staff market if refresh interval passed.
	 * Does NOT process weekly payments (MVP safety for UI rendering).
	 */
	public static function refreshMarketIfNeeded(WebSoccer $websoccer, DbConnection $db) {
		if (class_exists('StaffCenterService') && StaffCenterService::installed($db)) {
			return;
		}
		self::ensureSchema($db);
		// Older market generations could leave the name empty when a country key
		// did not match a folder in admin/config/names (for example Oesterreich).
		// Repair those records before the view reads them so an existing market does
		// not have to wait for its next 48-hour refresh.
		self::repairUnnamedMarketStaff($db);
		$marketSize = 100;
		$refreshAfterSeconds = 48 * 3600;

		$state = $db->querySelect('last_refresh_ts', 'staff_market_state', 'id = %d', (int) 1, 1);
		$row = $state->fetch_array();
		$state->free();
		$lastTs = isset($row['last_refresh_ts']) ? (int) $row['last_refresh_ts'] : 0;

		$now = getNowAsTimestamp();
		$resMarket = $db->querySelect('COUNT(*) AS cnt', 'staff_member', "status = 'market'", 1);
		$marketRow = $resMarket->fetch_array();
		$resMarket->free();
		$currentMarketSize = isset($marketRow['cnt']) ? (int) $marketRow['cnt'] : 0;

		$resLegacy = $db->querySelect('COUNT(*) AS cnt', 'staff_member',
			"status = 'market' AND name LIKE '%s'", 'Staff %', 1);
		$legacyRow = $resLegacy->fetch_array();
		$resLegacy->free();
		$legacyCnt = isset($legacyRow['cnt']) ? (int) $legacyRow['cnt'] : 0;

		$fullRefreshDue = ($lastTs <= 0 || ($now - $lastTs) >= $refreshAfterSeconds || $legacyCnt > 0);
		if (!$fullRefreshDue && $currentMarketSize === $marketSize) {
			return;
		}

		if ($fullRefreshDue) {
			@$db->connection->query("DELETE FROM staff_member WHERE status = 'market'");
			$toCreate = $marketSize;
		} elseif ($currentMarketSize < $marketSize) {
			// Hiring removes one market entry. Refill only that vacancy without resetting the 48-hour timer.
			$toCreate = $marketSize - $currentMarketSize;
		} else {
			// Keep older installations with oversized settings at the fixed market capacity.
			$resIds = $db->querySelect('id', 'staff_member', "status = 'market' ORDER BY strength DESC, id DESC");
			$index = 0;
			while ($idRow = $resIds->fetch_array()) {
				if ($index >= $marketSize) {
					$db->queryDelete('staff_member', 'id = %d', (int) $idRow['id']);
				}
				$index++;
			}
			$resIds->free();
			return;
		}

		// Countries list might be empty depending on installation/config.
		// Make sure we still rebuild the market with a fallback list.
		try {
			$countries = class_exists('YouthPlayersDataService') ? YouthPlayersDataService::getPossibleScoutingCountries() : array();
		} catch (Throwable $t) {
			$countries = array();
		}
		if (!is_array($countries) || count($countries) < 1) {
			// Fallback: common ISO-like codes (will still work with name generation fallback).
			$countries = array('DE', 'EN', 'FR', 'ES', 'IT');
		}
		// Every country with an active first-team league receives a guaranteed local
		// share in a full market rebuild. The remaining slots keep the international mix.
		$localCountrySlots = array();
		if ($fullRefreshDue) {
			$resCountries = @$db->connection->query(
				"SELECT DISTINCT TRIM(L.land) AS land FROM liga L INNER JOIN verein V ON V.liga_id=L.id "
				. "WHERE V.status='1' AND COALESCE(V.nationalteam,0)=0 AND COALESCE(V.is_reserve,0)=0 "
				. "AND COALESCE(L.is_reserve,0)=0 AND TRIM(COALESCE(L.land,''))<>'' ORDER BY L.land"
			);
			while ($resCountries && ($countryRow = $resCountries->fetch_assoc())) {
				for ($slot = 0; $slot < 4; $slot++) {
					$localCountrySlots[] = (string) $countryRow['land'];
				}
			}
			if ($resCountries) { $resCountries->free(); }
			shuffle($localCountrySlots);
		}

		$positions = array(
			StaffsDataService::POS_CO_TRAINER,
			StaffsDataService::POS_GOALKEEPER_TRAINER,
			StaffsDataService::POS_FITNESS_TRAINER,
			StaffsDataService::POS_DOCTOR,
			StaffsDataService::POS_PHYSIO,
			StaffsDataService::POS_SCOUT,
			StaffsDataService::POS_ANALYST,
			StaffsDataService::POS_PLAYER_ANALYST,
			StaffsDataService::POS_PERFORMANCE_ANALYST,
			StaffsDataService::POS_RESERVE_TRAINER,
			StaffsDataService::POS_YOUTH_TRAINER,
			StaffsDataService::POS_YOUTH_DIRECTOR,
			StaffsDataService::POS_FAN_OFFICER,
			StaffsDataService::POS_STADIUM_ANNOUNCER,
			StaffsDataService::POS_FANSHOP_MANAGER,
			StaffsDataService::POS_TRANSLATOR,
		);

		$minStrength = 40;
		$maxStrength = 90;
		$contractMin = 1;
		$contractMax = 5;
		$ageMin = 25;
		$ageMax = 55;

		for ($i = 0; $i < $toCreate; $i++) {
			$position = $positions[array_rand($positions)];
			$nationality = isset($localCountrySlots[$i])
				? $localCountrySlots[$i]
				: $countries[array_rand($countries)];
			$organization = rand(35, 95);
			$marketing = rand(35, 95);
			$sales = rand(35, 95);
			$trend = rand(35, 95);
			$efficiency = rand(35, 95);
			$strength = rand($minStrength, $maxStrength);
			if ($position === StaffsDataService::POS_FANSHOP_MANAGER) {
				$strength = (int) round(($organization + $marketing + $sales + $trend + $efficiency) / 5);
			}
			$age = rand($ageMin, $ageMax);
			$contractTotal = rand($contractMin, $contractMax);
			$experience = rand(30, 95);

			$gender = (mt_rand(1, 100) <= 25) ? 'female' : 'male';
			$name = self::generateStaffName((string) $nationality, $gender);
			$salaryBase = self::computeProfileWeeklySalary($strength, $experience);

			$columns = array(
				'position' => $position,
				'team_id' => '0',
				'status' => 'market',
				'name' => $name,
				'nationality' => (string) $nationality,
				'age' => (string) $age,
				'strength' => (string) $strength,
				'tactics' => (string) rand(35, 95),
				'experience' => (string) $experience,
				'organization' => (string) $organization,
				'marketing' => (string) $marketing,
				'sales' => (string) $sales,
				'trend' => (string) $trend,
				'efficiency' => (string) $efficiency,
				'salary_weekly_base' => (string) $salaryBase,
				'contract_seasons_total' => (string) $contractTotal,
				'contract_seasons_remaining' => (string) $contractTotal,
				'last_salary_week' => '0',
				'created_at' => (string) $now,
			);
			$db->queryInsert($columns, 'staff_member');
		}

		if ($fullRefreshDue) {
			$db->queryUpdate(array('last_refresh_ts' => $now), 'staff_market_state', 'id = %d', (int) 1);
		}
	}

	/**
	 * Backfills missing or encoding-damaged names created by older generators.
	 */
	private static function repairUnnamedMarketStaff(DbConnection $db) {
		$result = $db->querySelect('id, name, nationality', 'staff_member', "status = 'market'");
		while ($staff = $result->fetch_array()) {
			if (!self::needsStaffNameRepair((string) ($staff['name'] ?? ''))) {
				continue;
			}
			$name = self::generateStaffName((string) ($staff['nationality'] ?? ''));
			if ($name !== '') {
				$db->queryUpdate(array('name' => $name), 'staff_member', 'id = %d', (int) $staff['id']);
			}
		}
		$result->free();
	}

	private static function _getItemFromFile($fileName) {
		if (!file_exists($fileName)) {
			throw new Exception('Missing name file: ' . $fileName);
		}
		$items = file($fileName, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		$itemsCount = count($items);
		if (!$itemsCount) {
			throw new Exception('Empty name file: ' . $fileName);
		}
		return $items[mt_rand(0, $itemsCount - 1)];
	}

	/**
	 * The staff table is still used on installations with a legacy connection
	 * charset. Store generated names in a portable ASCII spelling so characters
	 * such as the e acute in "Andre" cannot turn into a question mark.
	 */
	private static function normalizeGeneratedStaffName($name) {
		$name = trim((string) $name);
		if (function_exists('iconv')) {
			$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
			if (is_string($ascii) && $ascii !== '') {
				$name = $ascii;
			}
		}
		$name = preg_replace("/[^A-Za-z .'-]/", '', $name);
		return trim((string) preg_replace('/\\s+/', ' ', $name));
	}

	private static function needsStaffNameRepair($name) {
		$name = trim((string) $name);
		return $name === '' || preg_match('/[?]|Ã|Â|�/u', $name) === 1;
	}

	/**
	 * Generates a realistic "Vorname Nachname" based on nationality folder.
	 */
	public static function generateStaffName($nationality, $gender = 'male') {
		$country = trim((string) $nationality);
		$baseDir = BASE_FOLDER . '/admin/config/names';
		$countryAliases = array(
			'DE' => 'Deutschland', 'GER' => 'Deutschland', 'AT' => 'Deutschland', 'ÖSTERREICH' => 'Deutschland', 'OESTERREICH' => 'Deutschland', 'AUSTRIA' => 'Deutschland', 'CH' => 'Deutschland',
			'EN' => 'England', 'GB' => 'England', 'UK' => 'England', 'US' => 'England', 'USA' => 'England',
			'IT' => 'Italien', 'ITA' => 'Italien', 'ES' => 'Spanien', 'ESP' => 'Spanien',
		);
		if (isset($countryAliases[strtoupper($country)])) {
			$country = $countryAliases[strtoupper($country)];
		}
		if (!is_dir($baseDir . '/' . $country)) {
			$country = 'England';
		}
		$firstFile = $baseDir . '/' . $country . '/firstnames.txt';
		$lastFile = $baseDir . '/' . $country . '/lastnames.txt';

		try {
			if (strtolower((string) $gender) === 'female') {
				$femaleNames = array(
					'Deutschland' => array('Anna', 'Laura', 'Julia', 'Sophie', 'Lea', 'Katharina', 'Nina', 'Clara'),
					'England' => array('Sophie', 'Emily', 'Olivia', 'Charlotte', 'Amelia', 'Grace', 'Jessica', 'Hannah'),
					'Italien' => array('Sofia', 'Giulia', 'Martina', 'Alessia', 'Elena', 'Chiara', 'Francesca', 'Valentina'),
					'Spanien' => array('Sofia', 'Lucia', 'Marta', 'Elena', 'Laura', 'Carmen', 'Paula', 'Isabel'),
				);
				$list = isset($femaleNames[$country]) ? $femaleNames[$country] : $femaleNames['England'];
				$firstName = $list[array_rand($list)];
			} else {
				$firstName = self::_getItemFromFile($firstFile);
			}
			$lastName = self::_getItemFromFile($lastFile);
			return self::normalizeGeneratedStaffName($firstName . ' ' . $lastName);
		} catch (Exception $e) {
			$firstNames = strtolower((string) $gender) === 'female'
				? array('Sofia', 'Julia', 'Laura', 'Anna', 'Elena')
				: array('Daniel', 'Marco', 'Luca', 'Michael', 'Stefan');
			$lastNames = array('Fischer', 'Silva', 'Bianchi', 'Keller', 'Wagner');
			return self::normalizeGeneratedStaffName($firstNames[array_rand($firstNames)] . ' ' . $lastNames[array_rand($lastNames)]);
		}
	}

	public static function isFemaleStaffName($name) {
		$parts = preg_split('/\s+/', trim((string) $name));
		$firstName = isset($parts[0]) ? strtolower($parts[0]) : '';
		$femaleNames = array(
			'anna', 'laura', 'julia', 'giulia', 'sophie', 'sophia', 'sofia', 'lea', 'katharina', 'nina', 'clara',
			'emily', 'olivia', 'charlotte', 'amelia', 'grace', 'jessica', 'hannah', 'martina', 'alessia', 'elena',
			'chiara', 'francesca', 'valentina', 'lucia', 'marta', 'carmen', 'paula', 'isabel', 'maria', 'sara', 'sarah'
		);
		return in_array($firstName, $femaleNames, true);
	}

	/**
	 * Called when a league season ends (admin "season-complete").
	 * Staff contracts are season-based, so we decrement remaining seasons
	 * and move expired staff back to the market.
	 */
	public static function decreaseStaffContractsByOneSeason(WebSoccer $websoccer, DbConnection $db, $leagueId, bool $schemaReady=false) {
		if (!$schemaReady) self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return;
		}

        $renewable=ClubProtectionService::managedClubSql('C','P','L');
        $joins=' INNER JOIN verein C ON C.id=S.team_id LEFT JOIN verein P ON P.id=C.parent_club_id AND C.is_reserve=1'
            .' LEFT JOIN liga L ON L.id=COALESCE(P.liga_id,C.liga_id)';
		// 1) decrement remaining
		$contractSql = 'UPDATE staff_member AS S'
			. $joins
			. ' SET S.contract_seasons_remaining = GREATEST(0, S.contract_seasons_remaining - 1)'
			. ' WHERE C.liga_id = ' . $leagueId . ' AND S.status = \'active\' AND '.$renewable;
		$db->executeQuery($contractSql);

		// 2) release expired staff back to market
		$releaseSql = 'UPDATE staff_member AS S'
			. $joins
			. ' SET S.team_id = 0,'
			. '     S.status = \'market\','
			. '     S.last_salary_week = 0,'
			. '     S.contract_seasons_remaining = S.contract_seasons_total'
			. ' WHERE C.liga_id = ' . $leagueId . ' AND S.status = \'active\' AND S.contract_seasons_remaining = 0 AND '.$renewable;
		$db->executeQuery($releaseSql);
	}

	public static function getActiveStaffForFitnessBonus(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}
		return self::getActiveStaffByPosition($db, (int) $teamId, self::POS_FITNESS_TRAINER);
	}

	public static function getActiveStaffForPhysioBonus(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}
		return self::getActiveStaffByPosition($db, (int) $teamId, self::POS_PHYSIO);
	}

	private static function _computeRolePct(WebSoccer $websoccer, DbConnection $db, $teamId, $position, $basePctCfg, $capPctCfg) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return 0.0;
		$staff = self::getActiveStaffByPosition($db, $teamId, (string) $position);
		if (!$staff) return 0.0;
		$basePct = (float) self::getConfigOrDefaultFloat($basePctCfg, 0.0);
		$capPct = (float) self::getConfigOrDefaultFloat($capPctCfg, 0.0);
		if ($basePct <= 0 || $capPct <= 0) return 0.0;
		$pct = ((int) $staff['strength'] / 100.0) * $basePct;
		$pct *= self::getNationalityMultiplier((string) ($staff['nationality'] ?? ''), self::getTeamCountryCode($db, $teamId));
		return min($capPct, max(0.0, $pct));
	}

	public static function getFitnessFatigueReductionPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::_computeRolePct(
			$websoccer,
			$db,
			$teamId,
			self::POS_FITNESS_TRAINER,
			'staff_fitness_fatigue_reduction_pct',
			'staff_fitness_fatigue_reduction_cap_pct'
		);
	}

	public static function getFitnessRecoveryBonusPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::_computeRolePct(
			$websoccer,
			$db,
			$teamId,
			self::POS_FITNESS_TRAINER,
			'staff_fitness_recovery_bonus_pct',
			'staff_fitness_recovery_bonus_cap_pct'
		);
	}

	public static function getFitnessInjuryPreventionPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::_computeRolePct(
			$websoccer,
			$db,
			$teamId,
			self::POS_FITNESS_TRAINER,
			'staff_fitness_injury_prevention_pct',
			'staff_fitness_injury_prevention_cap_pct'
		);
	}

	public static function getPhysioInjuryPreventionPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::_computeRolePct(
			$websoccer,
			$db,
			$teamId,
			self::POS_PHYSIO,
			'staff_physio_injury_prevention_pct',
			'staff_physio_injury_prevention_cap_pct'
		);
	}

	public static function getPhysioDurationReductionPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::_computeRolePct(
			$websoccer,
			$db,
			$teamId,
			self::POS_PHYSIO,
			'staff_physio_injury_duration_reduction_pct',
			'staff_physio_injury_duration_reduction_cap_pct'
		);
	}

	public static function getPhysioReturnFormBonusPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		return self::_computeRolePct(
			$websoccer,
			$db,
			$teamId,
			self::POS_PHYSIO,
			'staff_physio_return_form_bonus_pct',
			'staff_physio_return_form_bonus_cap_pct'
		);
	}

	public static function getActiveReserveTrainer(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) return NULL;
		$teamId = (int) $teamId;
		$ids = array();
		if ($teamId > 0) $ids[] = $teamId;
		if (class_exists('ReserveTeamsDataService') && $teamId > 0) {
			try {
				$links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $teamId);
				$resClubId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
				$proClubId = isset($links['professional_club_id']) ? (int) $links['professional_club_id'] : 0;
				if ($resClubId > 0) $ids[] = $resClubId;
				if ($proClubId > 0) $ids[] = $proClubId;
			} catch (Throwable $e) {
				// ignore
			}
		}
		$ids = array_values(array_unique(array_filter($ids, function($v) { return ((int) $v) > 0; })));
		foreach ($ids as $id) {
			$staff = self::getActiveStaffByPosition($db, (int) $id, self::POS_RESERVE_TRAINER);
			if ($staff) return $staff;
		}
		return NULL;
	}

	public static function getActiveYouthTrainer(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) return NULL;
		$teamId = (int) $teamId;
		$ids = array();
		if ($teamId > 0) $ids[] = $teamId;
		if (class_exists('ReserveTeamsDataService') && $teamId > 0) {
			try {
				$links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $teamId);
				$resClubId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
				$proClubId = isset($links['professional_club_id']) ? (int) $links['professional_club_id'] : 0;
				if ($resClubId > 0) $ids[] = $resClubId;
				if ($proClubId > 0) $ids[] = $proClubId;
			} catch (Throwable $e) {
				// ignore
			}
		}
		$ids = array_values(array_unique(array_filter($ids, function($v) { return ((int) $v) > 0; })));
		foreach ($ids as $id) {
			$staff = self::getActiveStaffByPosition($db, (int) $id, self::POS_YOUTH_TRAINER);
			if ($staff) return $staff;
		}
		return NULL;
	}

	/**
	 * Unified youth boost (0..cap %): scouting success, camp quality, match development, positive MV growth.
	 */
	public static function getYouthDirectorBoostPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return 0.0;
		}
		self::ensureSchema($db);
		return self::_computeRolePct(
			$websoccer,
			$db,
			(int) $teamId,
			self::POS_YOUTH_DIRECTOR,
			'staff_youth_director_boost_base_pct',
			'staff_youth_director_boost_cap_pct'
		);
	}

	/**
	 * Extra popularity points (0..cap) for ticket sales / fill rate (home matches).
	 */
	public static function getFanOfficerAudiencePopularityShift(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return 0;
		}
		self::ensureSchema($db);
		return (int) round(self::_computeRolePct(
			$websoccer,
			$db,
			(int) $teamId,
			self::POS_FAN_OFFICER,
			'staff_fan_officer_audience_base_pct',
			'staff_fan_officer_audience_cap_pct'
		));
	}

	/**
	 * Softens match-result popularity swings (0..cap, interpreted as mitigation strength).
	 */
	public static function getFanOfficerMatchPopularityMitigationPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return 0.0;
		}
		self::ensureSchema($db);
		return self::_computeRolePct(
			$websoccer,
			$db,
			(int) $teamId,
			self::POS_FAN_OFFICER,
			'staff_fan_officer_result_damp_base_pct',
			'staff_fan_officer_result_damp_cap_pct'
		);
	}

	/**
	 * Extra home-side match performance bonus (0..cap %), scaled like analyst (see TacticalSystemService).
	 */
	public static function getStadiumAnnouncerHomeBonusPct(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::getConfigOrDefaultInt('staff_enabled', 1)) {
			return 0.0;
		}
		self::ensureSchema($db);
		return self::_computeRolePct(
			$websoccer,
			$db,
			(int) $teamId,
			self::POS_STADIUM_ANNOUNCER,
			'staff_announcer_home_base_pct',
			'staff_announcer_home_cap_pct'
		);
	}

	/**
	 * Pulls generated youth strength toward the configured maximum (scout / camp).
	 */
	public static function applyYouthDirectorGeneratedStrength(WebSoccer $websoccer, DbConnection $db, $teamId, $minStrength, $maxStrength, $strength) {
		$teamId = (int) $teamId;
		$minStrength = (int) $minStrength;
		$maxStrength = (int) $maxStrength;
		$strength = (int) $strength;
		if ($teamId < 1 || $maxStrength <= $minStrength) {
			return $strength;
		}
		$b = self::getYouthDirectorBoostPct($websoccer, $db, $teamId);
		if ($b <= 0) {
			return $strength;
		}
		$pull = ($b / 100.0) * 0.5;
		if ($pull > 0.35) {
			$pull = 0.35;
		}
		$strength = (int) round($strength + ($maxStrength - $strength) * $pull);
		return max($minStrength, min($maxStrength, $strength));
	}

	/**
	 * Adjusts multiplicative fan popularity factor after a match (same team id as the affected user).
	 */
	public static function adjustPopularityFactorForFanOfficer(WebSoccer $websoccer, DbConnection $db, $teamId, $popFactor) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return $popFactor;
		}
		$mit = self::getFanOfficerMatchPopularityMitigationPct($websoccer, $db, $teamId);
		if ($mit <= 0) {
			return $popFactor;
		}
		$m = min(0.6, $mit / 100.0);
		$popFactor = (float) $popFactor;
		if ($popFactor < 1.0) {
			$popFactor = 1.0 - (1.0 - $popFactor) * (1.0 - $m);
		} elseif ($popFactor > 1.0) {
			$popFactor = 1.0 + ($popFactor - 1.0) * (1.0 + $m * 0.4);
			if ($popFactor > 1.12) {
				$popFactor = 1.12;
			}
		}
		return $popFactor;
	}
}

?>
