<?php
/**
 * TV rights system (phase 1):
 * - Country-level contracts (one deal for all leagues of a country)
 * - 5-year country ranking based on international matches
 * - Automatic season-start payouts (federation + clubs)
 */
class TvRightsService {
	const TABLE_CONTRACT = 'tv_country_contract';
	const TABLE_RANKING_SEASON = 'tv_country_ranking_season';
	const TABLE_RANKING_5Y = 'tv_country_ranking_5y';
	const TABLE_PAYOUT_FED = 'tv_country_payout_federation';
	const TABLE_PAYOUT_CLUB = 'tv_country_payout_club';
	const TABLE_CONFIG = 'tv_rights_config';
	const TABLE_BASE_VALUE = 'tv_country_base_value';
	const TABLE_PARTNER_BID = 'tv_country_partner_bid';

	private static $START_BASE_VALUES = array(
		'DE' => 180000000,
		'EN' => 200000000,
		'ES' => 170000000,
		'FR' => 140000000,
		'IT' => 130000000,
		'NL' => 90000000,
		'TR' => 80000000,
		'PT' => 70000000,
		'BR' => 60000000,
		'AR' => 55000000,
		'US' => 75000000,
		'SA' => 65000000,
	);

	private static $TV_PARTNERS = array(
		'SportStream24',
		'LigaTV',
		'WorldSports+',
		'PrimeFootball',
		'GlobalSports Network',
		'EliteSports TV',
		'Infinity Sports',
		'OneFootball Network',
		'ProLive Sports',
		'Ultimate Match TV',
		'EuroSport Network',
		'MatchZone TV',
		'Football One',
		'TopLeague Broadcast',
		'Stadium Live',
		'Kickoff TV',
		'NextGen Sports',
		'Victory Sports Network',
		'AllStar Sports TV',
		'MegaSports USA',
		'ArenaVision',
		'SportDigital+',
		'GlobalKick TV',
		'Prime Arena',
	);

	private static $COUNTRY_PARTNER_START_BIDS = array(
		'EN' => array('PrimeFootball' => 210000000, 'GlobalSports Network' => 205000000, 'WorldSports+' => 198000000, 'SportStream24' => 190000000),
		'DE' => array('SportStream24' => 185000000, 'PrimeFootball' => 180000000, 'GlobalSports Network' => 178000000, 'LigaTV' => 175000000),
		'ES' => array('WorldSports+' => 175000000, 'PrimeFootball' => 170000000, 'EuroSport Network' => 165000000),
		'FR' => array('EuroSport Network' => 145000000, 'PrimeFootball' => 140000000, 'Stadium Live' => 135000000),
		'IT' => array('MatchZone TV' => 135000000, 'PrimeFootball' => 130000000, 'GlobalSports Network' => 128000000),
		'NL' => array('SportDigital+' => 95000000, 'ArenaVision' => 90000000, 'Football One' => 88000000),
		'TR' => array('ArenaVision' => 85000000, 'GlobalKick TV' => 80000000, 'Prime Arena' => 78000000),
		'PT' => array('SportDigital+' => 75000000, 'ArenaVision' => 70000000, 'Kickoff TV' => 68000000),
		'US' => array('MegaSports USA' => 80000000, 'NextGen Sports' => 78000000, 'AllStar Sports TV' => 75000000),
		'SA' => array('GlobalSports Network' => 70000000, 'Prime Arena' => 68000000, 'EliteSports TV' => 65000000),
		'BR' => array('GlobalKick TV' => 65000000, 'ArenaVision' => 60000000, 'Football One' => 58000000),
		'AR' => array('ArenaVision' => 60000000, 'SportDigital+' => 55000000, 'Kickoff TV' => 52000000),
	);

	private static $PARTNER_INTEREST_PROFILE = array(
		// International heavyweights
		'PrimeFootball' => array('top' => 1.22, 'strong' => 1.15, 'mid' => 1.00, 'small' => 0.92, 'intl' => 1.05),
		'GlobalSports Network' => array('top' => 1.10, 'strong' => 1.08, 'mid' => 1.05, 'small' => 1.00, 'intl' => 1.08),
		'WorldSports+' => array('top' => 1.16, 'strong' => 1.10, 'mid' => 1.00, 'small' => 0.93, 'intl' => 1.04),
		'EliteSports TV' => array('top' => 1.08, 'strong' => 1.05, 'mid' => 1.00, 'small' => 0.97, 'intl' => 1.06),
		'Infinity Sports' => array('top' => 1.04, 'strong' => 1.02, 'mid' => 1.00, 'small' => 0.98, 'intl' => 1.03),
		'OneFootball Network' => array('top' => 1.06, 'strong' => 1.04, 'mid' => 1.01, 'small' => 0.99, 'intl' => 1.04),
		'ProLive Sports' => array('top' => 1.03, 'strong' => 1.02, 'mid' => 1.00, 'small' => 0.99, 'intl' => 1.03),
		'Ultimate Match TV' => array('top' => 1.05, 'strong' => 1.03, 'mid' => 1.00, 'small' => 0.98, 'intl' => 1.04),

		// Europe focus
		'SportStream24' => array('top' => 1.14, 'strong' => 1.10, 'mid' => 1.00, 'small' => 0.95, 'intl' => 0.96),
		'LigaTV' => array('top' => 1.12, 'strong' => 1.06, 'mid' => 0.98, 'small' => 0.93, 'intl' => 0.94),
		'EuroSport Network' => array('top' => 1.10, 'strong' => 1.10, 'mid' => 1.03, 'small' => 0.96, 'intl' => 0.97),
		'MatchZone TV' => array('top' => 1.08, 'strong' => 1.08, 'mid' => 1.02, 'small' => 0.97, 'intl' => 0.95),
		'Football One' => array('top' => 1.02, 'strong' => 1.05, 'mid' => 1.06, 'small' => 1.02, 'intl' => 0.98),
		'TopLeague Broadcast' => array('top' => 1.11, 'strong' => 1.07, 'mid' => 1.00, 'small' => 0.95, 'intl' => 0.95),
		'Stadium Live' => array('top' => 1.06, 'strong' => 1.06, 'mid' => 1.03, 'small' => 1.00, 'intl' => 0.96),
		'Kickoff TV' => array('top' => 0.98, 'strong' => 1.00, 'mid' => 1.05, 'small' => 1.06, 'intl' => 0.98),

		// US/entertainment
		'NextGen Sports' => array('top' => 1.03, 'strong' => 1.01, 'mid' => 1.03, 'small' => 0.98, 'intl' => 1.07),
		'Victory Sports Network' => array('top' => 1.02, 'strong' => 1.01, 'mid' => 1.02, 'small' => 0.98, 'intl' => 1.06),
		'AllStar Sports TV' => array('top' => 1.01, 'strong' => 1.00, 'mid' => 1.03, 'small' => 0.99, 'intl' => 1.06),
		'MegaSports USA' => array('top' => 1.00, 'strong' => 1.00, 'mid' => 1.02, 'small' => 0.98, 'intl' => 1.10),

		// Regional specialists
		'ArenaVision' => array('top' => 0.95, 'strong' => 1.00, 'mid' => 1.08, 'small' => 1.12, 'intl' => 1.02),
		'SportDigital+' => array('top' => 0.93, 'strong' => 0.98, 'mid' => 1.10, 'small' => 1.14, 'intl' => 1.00),
		'GlobalKick TV' => array('top' => 0.94, 'strong' => 1.00, 'mid' => 1.07, 'small' => 1.10, 'intl' => 1.03),
		'Prime Arena' => array('top' => 0.94, 'strong' => 0.99, 'mid' => 1.06, 'small' => 1.11, 'intl' => 1.03),
	);

	private static $CONFIG_DEFAULTS = array(
		'system_enabled' => 1,
		'manual_mode' => 0,
		'season_start_seq' => 3,
		'contract_duration_seasons' => 5,
		'association_percent' => 15,
		'clubs_percent' => 85,
		'split_equal_percent' => 50,
		'split_table_percent' => 30,
		'split_performance_percent' => 20,
		'bid_random_min_pct' => 95,
		'bid_random_max_pct' => 110,
		'multiplier_rank_1_2' => 2.0,
		'multiplier_rank_3_4' => 1.7,
		'multiplier_rank_5_6' => 1.4,
		'multiplier_rank_7_8' => 1.1,
		'multiplier_rank_9_10' => 0.9,
		'multiplier_rank_rest' => 0.6,
		// UEFA-like coefficient scoring (CL/EL/ECL).
		'tv_coef_use_uefa_rules' => 1,
		'tv_coef_include_ecl' => 1,
		'tv_coef_points_win_main' => 2.0,
		'tv_coef_points_draw_main' => 1.0,
		'tv_coef_points_loss_main' => 0.0,
		'tv_coef_points_win_qual' => 1.0,
		'tv_coef_points_draw_qual' => 0.5,
		'tv_coef_points_loss_qual' => 0.0,
		'tv_coef_bonus_cl_ko_round' => 1.5,
		'tv_coef_bonus_el_ko_round' => 1.0,
		'tv_coef_bonus_ecl_ko_round' => 0.5,
	);

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_CONTRACT . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`country_code` varchar(8) NOT NULL,
				`country_name` varchar(80) NOT NULL DEFAULT \'\',
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`tv_partner` varchar(120) NOT NULL DEFAULT \'\',
				`start_season_name` varchar(64) NOT NULL,
				`start_season_seq` int(10) NOT NULL DEFAULT 0,
				`end_season_seq` int(10) NOT NULL DEFAULT 0,
				`duration_seasons` smallint(5) NOT NULL DEFAULT 5,
				`total_value` bigint(20) NOT NULL DEFAULT 0,
				`annual_value` bigint(20) NOT NULL DEFAULT 0,
				`club_share_pct` smallint(5) NOT NULL DEFAULT 85,
				`association_share_pct` smallint(5) NOT NULL DEFAULT 15,
				`multiplier` decimal(5,2) NOT NULL DEFAULT 1.00,
				`is_seeded` tinyint(1) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_tv_contract_country` (`country_code`,`start_season_seq`,`end_season_seq`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_RANKING_SEASON . '` (
				`season_name` varchar(64) NOT NULL,
				`season_seq` int(10) NOT NULL DEFAULT 0,
				`country_code` varchar(8) NOT NULL,
				`country_name` varchar(80) NOT NULL DEFAULT \'\',
				`points_raw` decimal(14,4) NOT NULL DEFAULT 0,
				`teams_count` int(10) NOT NULL DEFAULT 0,
				`points_norm` decimal(14,4) NOT NULL DEFAULT 0,
				`rank_pos` int(10) NOT NULL DEFAULT 9999,
				`multiplier` decimal(5,2) NOT NULL DEFAULT 0.60,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`season_name`,`country_code`),
				KEY `idx_tv_rank_season_seq` (`season_seq`,`rank_pos`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_RANKING_5Y . '` (
				`season_name` varchar(64) NOT NULL,
				`season_seq` int(10) NOT NULL DEFAULT 0,
				`country_code` varchar(8) NOT NULL,
				`country_name` varchar(80) NOT NULL DEFAULT \'\',
				`points_5y` decimal(14,4) NOT NULL DEFAULT 0,
				`rank_pos` int(10) NOT NULL DEFAULT 9999,
				`multiplier` decimal(5,2) NOT NULL DEFAULT 0.60,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`season_name`,`country_code`),
				KEY `idx_tv_rank5y_seq` (`season_seq`,`rank_pos`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_PAYOUT_FED . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_name` varchar(64) NOT NULL,
				`country_code` varchar(8) NOT NULL,
				`contract_id` int(10) NOT NULL DEFAULT 0,
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`amount` bigint(20) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_tv_payout_fed_once` (`season_name`,`country_code`,`contract_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_PAYOUT_CLUB . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_name` varchar(64) NOT NULL,
				`country_code` varchar(8) NOT NULL,
				`contract_id` int(10) NOT NULL DEFAULT 0,
				`league_id` int(10) NOT NULL DEFAULT 0,
				`team_id` int(10) NOT NULL DEFAULT 0,
				`equal_amount` bigint(20) NOT NULL DEFAULT 0,
				`table_amount` bigint(20) NOT NULL DEFAULT 0,
				`performance_amount` bigint(20) NOT NULL DEFAULT 0,
				`total_amount` bigint(20) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_tv_payout_club_once` (`season_name`,`team_id`,`contract_id`),
				KEY `idx_tv_payout_country` (`season_name`,`country_code`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_CONFIG . '` (
				`config_key` varchar(64) NOT NULL,
				`config_value` varchar(255) NOT NULL,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`config_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_BASE_VALUE . '` (
				`country_code` varchar(8) NOT NULL,
				`base_value` bigint(20) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`country_code`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_PARTNER_BID . '` (
				`country_code` varchar(8) NOT NULL,
				`partner_name` varchar(120) NOT NULL,
				`base_bid` bigint(20) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`country_code`,`partner_name`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		self::ensureDefaultPartnerBids($db);
	}

	private static function ensureDefaultPartnerBids(DbConnection $db) {
		foreach (self::$COUNTRY_PARTNER_START_BIDS as $countryCode => $partnerBids) {
			$cc = strtoupper(trim((string) $countryCode));
			if ($cc === '') continue;
			foreach ($partnerBids as $partner => $bid) {
				$partner = trim((string) $partner);
				if ($partner === '') continue;
				$bid = max(1000000, (int) $bid);
				$ccEsc = $db->connection->real_escape_string($cc);
				$partnerEsc = $db->connection->real_escape_string($partner);
				@$db->connection->query(
					"INSERT INTO `" . self::TABLE_PARTNER_BID . "` (`country_code`,`partner_name`,`base_bid`,`updated_at`) VALUES ('"
					. $ccEsc . "','" . $partnerEsc . "'," . $bid . "," . (int) time() . ") ON DUPLICATE KEY UPDATE "
					. "`base_bid` = VALUES(`base_bid`), `updated_at` = VALUES(`updated_at`)"
				);
			}
		}
	}

	private static function getCountryMarketTier(DbConnection $db, $countryCode, $baseBid) {
		$cc = strtoupper(trim((string) $countryCode));
		if (in_array($cc, array('US', 'BR', 'AR', 'SA'), true)) return 'intl';
		$v = max(0, (int) $baseBid);
		if ($v >= 160000000) return 'top';
		if ($v >= 120000000) return 'strong';
		if ($v >= 80000000) return 'mid';
		return 'small';
	}

	private static function getSenderInterestMultiplier($partnerName, $tier) {
		$p = trim((string) $partnerName);
		$t = trim((string) $tier);
		if (!isset(self::$PARTNER_INTEREST_PROFILE[$p])) return 1.0;
		$profile = self::$PARTNER_INTEREST_PROFILE[$p];
		$mul = isset($profile[$t]) ? (float) $profile[$t] : 1.0;
		return max(0.7, min(1.5, $mul));
	}

	/** @return array<string,mixed> */
	public static function getConfigForAdmin(DbConnection $db) {
		self::ensureSchema($db);
		$out = self::$CONFIG_DEFAULTS;
		$r = @$db->connection->query('SELECT config_key, config_value FROM `' . self::TABLE_CONFIG . '`');
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$k = (string) ($row['config_key'] ?? '');
				if ($k === '' || !array_key_exists($k, $out)) continue;
				$v = (string) ($row['config_value'] ?? '');
				$out[$k] = is_float(self::$CONFIG_DEFAULTS[$k] + 0) ? (float) $v : (int) $v;
			}
			$r->free();
		}
		return $out;
	}

	public static function saveConfigFromAdmin(DbConnection $db, array $input) {
		self::ensureSchema($db);
		foreach (self::$CONFIG_DEFAULTS as $key => $default) {
			if (!isset($input[$key])) continue;
			$val = is_float($default + 0) ? (float) $input[$key] : (int) $input[$key];
			$keyEsc = $db->connection->real_escape_string((string) $key);
			$valEsc = $db->connection->real_escape_string((string) $val);
			@$db->connection->query(
				"INSERT INTO `" . self::TABLE_CONFIG . "` (`config_key`,`config_value`,`updated_at`) VALUES ('"
				. $keyEsc . "','" . $valEsc . "'," . (int) time() . ") ON DUPLICATE KEY UPDATE "
				. "`config_value` = VALUES(`config_value`), `updated_at` = VALUES(`updated_at`)"
			);
		}
	}

	/** @return array<string,int> */
	public static function getBaseValuesForAdmin(DbConnection $db) {
		self::ensureSchema($db);
		$map = self::$START_BASE_VALUES;
		$r = @$db->connection->query('SELECT country_code, base_value FROM `' . self::TABLE_BASE_VALUE . '`');
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$cc = strtoupper(trim((string) ($row['country_code'] ?? '')));
				if ($cc !== '') $map[$cc] = (int) ($row['base_value'] ?? 0);
			}
			$r->free();
		}
		ksort($map);
		return $map;
	}

	public static function saveBaseValuesFromAdmin(DbConnection $db, array $values) {
		self::ensureSchema($db);
		foreach ($values as $cc => $val) {
			$code = strtoupper(trim((string) $cc));
			if ($code === '') continue;
			$base = max(0, (int) $val);
			$ccEsc = $db->connection->real_escape_string($code);
			@$db->connection->query(
				"INSERT INTO `" . self::TABLE_BASE_VALUE . "` (`country_code`,`base_value`,`updated_at`) VALUES ('"
				. $ccEsc . "'," . (int) $base . "," . (int) time() . ") ON DUPLICATE KEY UPDATE "
				. "`base_value` = VALUES(`base_value`), `updated_at` = VALUES(`updated_at`)"
			);
		}
	}

	/** @return array<int,array<string,mixed>> */
	public static function getPartnerBidsForAdmin(DbConnection $db, $countryCode = '') {
		self::ensureSchema($db);
		$where = '1=1';
		if (strlen(trim((string) $countryCode))) {
			$where .= " AND country_code = '" . $db->connection->real_escape_string(strtoupper(trim((string) $countryCode))) . "'";
		}
		$out = array();
		$r = @$db->connection->query(
			'SELECT country_code, partner_name, base_bid FROM `' . self::TABLE_PARTNER_BID . '` WHERE ' . $where . ' ORDER BY country_code ASC, base_bid DESC, partner_name ASC'
		);
		if ($r) {
			while ($row = $r->fetch_assoc()) $out[] = $row;
			$r->free();
		}
		return $out;
	}

	private static function cfg(DbConnection $db, $key) {
		$cfg = self::getConfigForAdmin($db);
		return isset($cfg[$key]) ? $cfg[$key] : null;
	}

	private static function getSeasonSequenceMap(DbConnection $db) {
		$map = array();
		$sql = 'SELECT name, MAX(id) AS mx FROM saison GROUP BY name ORDER BY mx ASC';
		$r = @$db->connection->query($sql);
		$i = 1;
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$n = trim((string) ($row['name'] ?? ''));
				if ($n === '') continue;
				$map[$n] = $i++;
			}
			$r->free();
		}
		return $map;
	}

	private static function seasonSeqByName(DbConnection $db, $seasonName) {
		$map = self::getSeasonSequenceMap($db);
		$n = trim((string) $seasonName);
		return isset($map[$n]) ? (int) $map[$n] : 0;
	}

	private static function getStartBaseValueByCountry(DbConnection $db, $countryCode) {
		$cc = strtoupper(trim((string) $countryCode));
		$map = self::getBaseValuesForAdmin($db);
		return isset($map[$cc]) ? (int) $map[$cc] : 50000000;
	}

	private static function multiplierByRank(DbConnection $db, $rank) {
		$r = (int) $rank;
		if ($r >= 1 && $r <= 2) return (float) self::cfg($db, 'multiplier_rank_1_2');
		if ($r >= 3 && $r <= 4) return (float) self::cfg($db, 'multiplier_rank_3_4');
		if ($r >= 5 && $r <= 6) return (float) self::cfg($db, 'multiplier_rank_5_6');
		if ($r >= 7 && $r <= 8) return (float) self::cfg($db, 'multiplier_rank_7_8');
		if ($r >= 9 && $r <= 10) return (float) self::cfg($db, 'multiplier_rank_9_10');
		return (float) self::cfg($db, 'multiplier_rank_rest');
	}

	/**
	 * Returns configured competition definitions for coefficient calculation.
	 * Conference League is prepared and can be enabled later via config.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function getCoefficientCompetitionDefinitions(DbConnection $db) {
		$defs = array(
			'cl' => array(
				'name' => (string) getConfig('intcomp_cl_name', 'Champions League'),
				'ko_bonus' => (float) self::cfg($db, 'tv_coef_bonus_cl_ko_round'),
			),
			'el' => array(
				'name' => (string) getConfig('intcomp_el_name', 'Europa League'),
				'ko_bonus' => (float) self::cfg($db, 'tv_coef_bonus_el_ko_round'),
			),
		);
		if ((int) self::cfg($db, 'tv_coef_include_ecl') === 1) {
			$defs['ecl'] = array(
				'name' => (string) getConfig('intcomp_ecl_name', 'Conference League'),
				'ko_bonus' => (float) self::cfg($db, 'tv_coef_bonus_ecl_ko_round'),
			);
		}
		return $defs;
	}

	private static function detectRoundPhase($roundName) {
		$r = mb_strtolower(trim((string) $roundName), 'UTF-8');
		if ($r === '') return 'main';
		if (strpos($r, 'qual') !== false) return 'qual';
		if (strpos($r, 'playoff') !== false || strpos($r, 'play-off') !== false) return 'qual';
		return 'main';
	}

	private static function detectKnockoutStage($roundName) {
		$r = mb_strtolower(trim((string) $roundName), 'UTF-8');
		if ($r === '') return '';
		if (strpos($r, 'achtelfinale') !== false || strpos($r, 'round of 16') !== false) return 'r16';
		if (strpos($r, 'viertelfinale') !== false || strpos($r, 'quarter') !== false) return 'qf';
		if (strpos($r, 'halbfinale') !== false || strpos($r, 'semi') !== false) return 'sf';
		if ($r === 'finale' || $r === 'final') return 'f';
		return '';
	}

	private static function getLeagueCountryMap(DbConnection $db) {
		$out = array();
		$r = $db->querySelect('id,country_code,federation_id,name,land', 'liga', '1=1');
		while ($row = $r->fetch_array()) {
			$cc = strtoupper(trim((string) ($row['country_code'] ?? '')));
			$out[(int) $row['id']] = array(
				'country_code' => $cc,
				'federation_id' => (int) ($row['federation_id'] ?? 0),
				'league_name' => (string) ($row['name'] ?? ''),
				'country_name' => (string) ($row['land'] ?? ''),
			);
		}
		$r->free();
		return $out;
	}

	private static function getTeamCountryInfo(DbConnection $db, $teamId, array &$cache, $leagueMap) {
		$tid = (int) $teamId;
		if ($tid < 1) return null;
		if (isset($cache[$tid])) return $cache[$tid];
		$r = $db->querySelect('id,liga_id,name', 'verein', 'id = %d', $tid, 1);
		$t = $r->fetch_array();
		$r->free();
		if (!$t) {
			$cache[$tid] = null;
			return null;
		}
		$lid = (int) ($t['liga_id'] ?? 0);
		$li = isset($leagueMap[$lid]) ? $leagueMap[$lid] : null;
		$cache[$tid] = array(
			'team_id' => $tid,
			'team_name' => (string) ($t['name'] ?? ''),
			'league_id' => $lid,
			'country_code' => $li ? (string) ($li['country_code'] ?? '') : '',
			'country_name' => $li ? (string) ($li['country_name'] ?? '') : '',
			'federation_id' => $li ? (int) ($li['federation_id'] ?? 0) : 0,
		);
		return $cache[$tid];
	}

	private static function truncateTo3Decimals($value) {
		$v = (float) $value;
		if ($v >= 0) {
			return floor($v * 1000.0) / 1000.0;
		}
		return ceil($v * 1000.0) / 1000.0;
	}

	public static function updateCountryRankingForSeasonName(DbConnection $db, $seasonName) {
		self::ensureSchema($db);
		$seasonName = trim((string) $seasonName);
		if ($seasonName === '') return;
		$seasonSeq = self::seasonSeqByName($db, $seasonName);
		if ($seasonSeq < 1) return;

		$compDefs = self::getCoefficientCompetitionDefinitions($db);
		$compByName = array();
		$cupSqlIn = array();
		foreach ($compDefs as $code => $def) {
			$cname = trim((string) ($def['name'] ?? ''));
			if ($cname === '') continue;
			$compByName[$cname] = array(
				'code' => (string) $code,
				'ko_bonus' => (float) ($def['ko_bonus'] ?? 0.0),
			);
			$cupSqlIn[] = '\'' . $db->connection->real_escape_string($cname) . '\'';
		}
		if (!count($cupSqlIn)) {
			return;
		}
		$leagueMap = self::getLeagueCountryMap($db);
		$teamCache = array();
		$points = array();
		$teamsByCountry = array();
		$roundBonusReached = array(); // key: comp|team|stage
		$winMain = (float) self::cfg($db, 'tv_coef_points_win_main');
		$drawMain = (float) self::cfg($db, 'tv_coef_points_draw_main');
		$lossMain = (float) self::cfg($db, 'tv_coef_points_loss_main');
		$winQual = (float) self::cfg($db, 'tv_coef_points_win_qual');
		$drawQual = (float) self::cfg($db, 'tv_coef_points_draw_qual');
		$lossQual = (float) self::cfg($db, 'tv_coef_points_loss_qual');
		if ((int) self::cfg($db, 'tv_coef_use_uefa_rules') !== 1) {
			$winQual = $winMain;
			$drawQual = $drawMain;
			$lossQual = $lossMain;
		}

		$sql = 'SELECT M.id, M.pokalname, M.pokalrunde, M.home_verein, M.gast_verein, M.home_tore, M.gast_tore '
			. 'FROM spiel M INNER JOIN saison S ON S.id = M.saison_id '
			. 'WHERE S.name = \'' . $db->connection->real_escape_string($seasonName) . '\' '
			. 'AND M.berechnet = \'1\' AND M.spieltyp = \'Pokalspiel\' '
			. 'AND M.pokalname IN (' . implode(',', $cupSqlIn) . ')';
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($m = $r->fetch_assoc()) {
				$home = self::getTeamCountryInfo($db, (int) $m['home_verein'], $teamCache, $leagueMap);
				$away = self::getTeamCountryInfo($db, (int) $m['gast_verein'], $teamCache, $leagueMap);
				if ($home && $home['country_code'] !== '') {
					if (!isset($points[$home['country_code']])) $points[$home['country_code']] = 0.0;
					$teamsByCountry[$home['country_code']][(int) $home['team_id']] = true;
				}
				if ($away && $away['country_code'] !== '') {
					if (!isset($points[$away['country_code']])) $points[$away['country_code']] = 0.0;
					$teamsByCountry[$away['country_code']][(int) $away['team_id']] = true;
				}

				$compName = (string) ($m['pokalname'] ?? '');
				$compMeta = isset($compByName[$compName]) ? $compByName[$compName] : null;
				if (!$compMeta) {
					continue;
				}
				$round = trim((string) ($m['pokalrunde'] ?? ''));
				$isQuali = (self::detectRoundPhase($round) === 'qual');
				$winPts = $isQuali ? $winQual : $winMain;
				$drawPts = $isQuali ? $drawQual : $drawMain;
				$lossPts = $isQuali ? $lossQual : $lossMain;

				$ht = (int) ($m['home_tore'] ?? 0);
				$gt = (int) ($m['gast_tore'] ?? 0);
				if ($home && $home['country_code'] !== '') {
					$points[$home['country_code']] += ($ht > $gt ? $winPts : ($ht === $gt ? $drawPts : $lossPts));
				}
				if ($away && $away['country_code'] !== '') {
					$points[$away['country_code']] += ($gt > $ht ? $winPts : ($ht === $gt ? $drawPts : $lossPts));
				}

				$stage = self::detectKnockoutStage($round);
				if ($stage !== '') {
					$compCode = (string) ($compMeta['code'] ?? '');
					if ($home) $roundBonusReached[$compCode . '|' . (int) $home['team_id'] . '|' . $stage] = $home;
					if ($away) $roundBonusReached[$compCode . '|' . (int) $away['team_id'] . '|' . $stage] = $away;
				}
			}
			$r->free();
		}

		foreach ($roundBonusReached as $k => $info) {
			$parts = explode('|', (string) $k);
			$compCode = (string) ($parts[0] ?? '');
			$stage = (string) ($parts[2] ?? '');
			$cc = (string) ($info['country_code'] ?? '');
			if ($cc === '') continue;
			if (!isset($points[$cc])) $points[$cc] = 0.0;
			$bonus = 0.0;
			foreach ($compDefs as $code => $def) {
				if ($compCode === (string) $code && in_array($stage, array('r16', 'qf', 'sf', 'f'), true)) {
					$bonus = (float) ($def['ko_bonus'] ?? 0.0);
					break;
				}
			}
			$points[$cc] += $bonus;
		}

		// Keep configured countries always present.
		foreach (array_keys(self::$START_BASE_VALUES) as $cc) {
			if (!isset($points[$cc])) $points[$cc] = 0.0;
		}

		$rows = array();
		foreach ($points as $cc => $raw) {
			$teamCount = isset($teamsByCountry[$cc]) ? max(1, count($teamsByCountry[$cc])) : 1;
			$norm = ((float) $raw) / (float) $teamCount;
			$rows[] = array(
				'country_code' => $cc,
				'country_name' => self::countryNameByCode($db, $cc),
				'points_raw' => self::truncateTo3Decimals((float) $raw),
				'teams_count' => $teamCount,
				'points_norm' => self::truncateTo3Decimals((float) $norm),
			);
		}
		usort($rows, function ($a, $b) {
			if ((float) $a['points_norm'] === (float) $b['points_norm']) {
				return strcmp((string) $a['country_code'], (string) $b['country_code']);
			}
			return ((float) $a['points_norm'] > (float) $b['points_norm']) ? -1 : 1;
		});
		$rank = 1;
		foreach ($rows as $row) {
			$mult = self::multiplierByRank($db, $rank);
			$sqlUp = 'INSERT INTO `' . self::TABLE_RANKING_SEASON . '` (`season_name`,`season_seq`,`country_code`,`country_name`,`points_raw`,`teams_count`,`points_norm`,`rank_pos`,`multiplier`,`updated_at`) VALUES ('
				. '\'' . $db->connection->real_escape_string($seasonName) . '\','
				. (int) $seasonSeq . ','
				. '\'' . $db->connection->real_escape_string($row['country_code']) . '\','
				. '\'' . $db->connection->real_escape_string($row['country_name']) . '\','
				. (float) $row['points_raw'] . ','
				. (int) $row['teams_count'] . ','
				. (float) $row['points_norm'] . ','
				. (int) $rank . ','
				. (float) $mult . ','
				. (int) time()
				. ') ON DUPLICATE KEY UPDATE '
				. '`season_seq`=VALUES(`season_seq`),`country_name`=VALUES(`country_name`),`points_raw`=VALUES(`points_raw`),'
				. '`teams_count`=VALUES(`teams_count`),`points_norm`=VALUES(`points_norm`),`rank_pos`=VALUES(`rank_pos`),'
				. '`multiplier`=VALUES(`multiplier`),`updated_at`=VALUES(`updated_at`)';
			@$db->connection->query($sqlUp);
			$rank++;
		}
		self::update5YearRanking($db, $seasonName, $seasonSeq);
	}

	public static function updateCountryRankingForAllSeasons(DbConnection $db) {
		self::ensureSchema($db);
		$seasons = array();
		$r = $db->querySelect('DISTINCT name AS season_name', 'saison', 'name IS NOT NULL AND name != \'\' ORDER BY id ASC');
		while ($row = $r->fetch_array()) {
			$sn = trim((string) ($row['season_name'] ?? ''));
			if ($sn !== '') $seasons[] = $sn;
		}
		$r->free();
		foreach ($seasons as $seasonName) {
			self::updateCountryRankingForSeasonName($db, $seasonName);
		}
	}

	private static function update5YearRanking(DbConnection $db, $seasonName, $seasonSeq) {
		$minSeq = max(1, (int) $seasonSeq - 4);
		$sql = 'SELECT country_code, MAX(country_name) AS country_name, SUM(points_norm) AS p FROM `' . self::TABLE_RANKING_SEASON . '` '
			. 'WHERE season_seq >= ' . $minSeq . ' AND season_seq <= ' . (int) $seasonSeq . ' GROUP BY country_code';
		$r = @$db->connection->query($sql);
		$rows = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$rows[] = array(
					'country_code' => (string) $row['country_code'],
					'country_name' => (string) ($row['country_name'] ?? ''),
					'p' => (float) ($row['p'] ?? 0),
				);
			}
			$r->free();
		}
		$seasonHistory = array(); // [country][seq] => points_norm
		$hs = @$db->connection->query(
			'SELECT country_code, season_seq, points_norm FROM `' . self::TABLE_RANKING_SEASON . '` '
			. 'WHERE season_seq >= ' . (int) $minSeq . ' AND season_seq <= ' . (int) $seasonSeq
		);
		if ($hs) {
			while ($h = $hs->fetch_assoc()) {
				$cc = (string) ($h['country_code'] ?? '');
				$sq = (int) ($h['season_seq'] ?? 0);
				if ($cc === '' || $sq < 1) continue;
				$seasonHistory[$cc][$sq] = (float) ($h['points_norm'] ?? 0);
			}
			$hs->free();
		}
		usort($rows, function ($a, $b) use ($seasonSeq, $minSeq, $seasonHistory) {
			if ((float) $a['p'] === (float) $b['p']) {
				for ($s = (int) $seasonSeq; $s >= (int) $minSeq; $s--) {
					$ap = (float) ($seasonHistory[(string) $a['country_code']][$s] ?? 0);
					$bp = (float) ($seasonHistory[(string) $b['country_code']][$s] ?? 0);
					if ($ap === $bp) continue;
					return ($ap > $bp) ? -1 : 1;
				}
				return strcmp((string) $a['country_code'], (string) $b['country_code']);
			}
			return ((float) $a['p'] > (float) $b['p']) ? -1 : 1;
		});
		$rank = 1;
		foreach ($rows as $row) {
			$mult = self::multiplierByRank($db, $rank);
			$prevRank = 0;
			try {
				$prev = $db->querySelect(
					'rank_pos',
					self::TABLE_RANKING_5Y,
					"season_seq = %d AND country_code = '%s'",
					array((int) $seasonSeq - 1, (string) ($row['country_code'] ?? '')),
					1
				);
				$pr = $prev ? $prev->fetch_array() : null;
				if ($prev) $prev->free();
				if ($pr) $prevRank = (int) ($pr['rank_pos'] ?? 0);
			} catch (Throwable $e) {
				// Safety: keep ranking update running even if a "movement" query fails.
				$prevRank = 0;
			}
			$sqlUp = 'INSERT INTO `' . self::TABLE_RANKING_5Y . '` (`season_name`,`season_seq`,`country_code`,`country_name`,`points_5y`,`rank_pos`,`multiplier`,`updated_at`) VALUES ('
				. '\'' . $db->connection->real_escape_string($seasonName) . '\','
				. (int) $seasonSeq . ','
				. '\'' . $db->connection->real_escape_string($row['country_code']) . '\','
				. '\'' . $db->connection->real_escape_string($row['country_name']) . '\','
				. self::truncateTo3Decimals((float) $row['p']) . ','
				. (int) $rank . ','
				. (float) $mult . ','
				. (int) time()
				. ') ON DUPLICATE KEY UPDATE '
				. '`season_seq`=VALUES(`season_seq`),`country_name`=VALUES(`country_name`),`points_5y`=VALUES(`points_5y`),'
				. '`rank_pos`=VALUES(`rank_pos`),`multiplier`=VALUES(`multiplier`),`updated_at`=VALUES(`updated_at`)';
			@$db->connection->query($sqlUp);
			try {
				self::emitRankingMovementSocial($db, (string) $seasonName, (string) $row['country_code'], (string) $row['country_name'], $prevRank, (int) $rank, (float) $row['p']);
			} catch (Throwable $e) {
				// Ignore social errors; ranking update must stay intact.
			}
			$rank++;
		}
	}

	private static function emitRankingMovementSocial(DbConnection $db, $seasonName, $countryCode, $countryName, $prevRank, $newRank, $points5y) {
		if (!class_exists('FederationDataService')) return;
		try {
			$fid = self::resolveFederationIdByCountryCode($db, $countryCode);
		} catch (Throwable $e) {
			return;
		}
		if ($fid < 1) return;
		$countryLabel = strlen(trim((string) $countryName)) ? (string) $countryName : strtoupper((string) $countryCode);

		try {
			if ($prevRank > 0 && $newRank < $prevRank) {
				FederationDataService::addSocialEvent(
					$db,
					$fid,
					'tv_ranking_up',
					'TV-Ranking steigt',
					$countryLabel . ' klettert in der 5-Jahreswertung auf Platz ' . (int) $newRank
						. ' (Saison ' . (string) $seasonName . ', Koeffizient ' . number_format((float) $points5y, 2, ',', '.') . ').'
				);
			} elseif ($prevRank > 0 && $newRank > $prevRank) {
				FederationDataService::addSocialEvent(
					$db,
					$fid,
					'tv_ranking_down',
					'TV-Ranking fällt',
					$countryLabel . ' fällt in der 5-Jahreswertung auf Platz ' . (int) $newRank
						. ' (Saison ' . (string) $seasonName . '). TV-Verluste sind möglich.'
				);
			}
			if ($newRank >= 9) {
				FederationDataService::addSocialEvent(
					$db,
					$fid,
					'tv_ranking_crisis',
					'Internationale Krise',
					$countryLabel . ' liegt nur auf Platz ' . (int) $newRank . ' der 5-Jahreswertung. Einnahmen sinken deutlich.'
				);
			}
		} catch (Throwable $e) {
			// ignore social insert errors
		}
	}

	private static function resolveFederationIdByCountryCode(DbConnection $db, $countryCode) {
		$cc = strtoupper(trim((string) $countryCode));
		if ($cc === '') return 0;
		$r = $db->querySelect('federation_id', 'liga', "country_code = '%s' AND federation_id IS NOT NULL AND federation_id > 0", $cc, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['federation_id'] ?? 0);
	}

	public static function applySeasonStartByLeague(WebSoccer $websoccer, DbConnection $db, $seasonName, $leagueId) {
		self::ensureSchema($db);
		if (!class_exists('FederationDataService')) return;
		if ((int) self::cfg($db, 'system_enabled') !== 1) return;
		FederationDataService::bootstrap($db);
		$seasonName = trim((string) $seasonName);
		$leagueId = (int) $leagueId;
		if ($seasonName === '' || $leagueId < 1) return;

		$seasonSeq = self::seasonSeqByName($db, $seasonName);
		if ($seasonSeq < (int) self::cfg($db, 'season_start_seq')) {
			return; // start from season 3
		}

		$lg = $db->querySelect('country_code,land,federation_id', 'liga', 'id = %d', $leagueId, 1);
		$lrow = $lg->fetch_array();
		$lg->free();
		if (!$lrow) return;
		$cc = strtoupper(trim((string) ($lrow['country_code'] ?? '')));
		if ($cc === '') return;
		$countryName = (string) ($lrow['land'] ?? '');
		$federationId = (int) ($lrow['federation_id'] ?? 0);

		$contract = self::getActiveContractForSeason($db, $cc, $seasonSeq);
		if (!$contract) {
			$contract = self::createCountryContractForSeason($db, $seasonName, $seasonSeq, $cc, $countryName, $federationId);
		}
		if (!$contract) return;
		self::payCountryContractForSeason($websoccer, $db, $seasonName, $seasonSeq, $cc, $countryName, $federationId, $contract);
	}

	/** @return array<int,array<string,mixed>> */
	public static function getRanking5YHistory(DbConnection $db, $seasonName) {
		self::ensureSchema($db);
		$seasonSeq = self::seasonSeqByName($db, $seasonName);
		if ($seasonSeq < 1) return array();
		$from = max(1, $seasonSeq - 4);

		$base = self::getRanking5Y($db, $seasonName);
		$history = array();
		foreach ($base as $row) {
			$cc = (string) ($row['country_code'] ?? '');
			if ($cc === '') continue;
			$history[$cc] = array(
				'country_code' => $cc,
				'country_name' => (string) ($row['country_name'] ?? ''),
				'rank_pos' => (int) ($row['rank_pos'] ?? 0),
				'points_5y' => (float) ($row['points_5y'] ?? 0),
				'multiplier' => (float) ($row['multiplier'] ?? 0),
				's1' => 0.0, 's2' => 0.0, 's3' => 0.0, 's4' => 0.0, 's5' => 0.0,
			);
		}

		$r = @$db->connection->query(
			'SELECT season_seq, country_code, points_norm FROM `' . self::TABLE_RANKING_SEASON . '` '
			. 'WHERE season_seq >= ' . (int) $from . ' AND season_seq <= ' . (int) $seasonSeq
		);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$cc = (string) ($row['country_code'] ?? '');
				if (!isset($history[$cc])) continue;
				$idx = (int) ($row['season_seq'] ?? 0) - $from + 1; // 1..5
				if ($idx < 1 || $idx > 5) continue;
				$key = 's' . $idx;
				$history[$cc][$key] = (float) ($row['points_norm'] ?? 0);
			}
			$r->free();
		}
		usort($history, function ($a, $b) {
			return (int) ($a['rank_pos'] ?? 9999) <=> (int) ($b['rank_pos'] ?? 9999);
		});
		return $history;
	}

	private static function getActiveContractForSeason(DbConnection $db, $countryCode, $seasonSeq) {
		$sql = 'SELECT * FROM `' . self::TABLE_CONTRACT . '` WHERE country_code = \''
			. $db->connection->real_escape_string((string) $countryCode) . '\' AND start_season_seq <= ' . (int) $seasonSeq
			. ' AND end_season_seq >= ' . (int) $seasonSeq . ' ORDER BY id DESC LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $row ? $row : null;
	}

	private static function createCountryContractForSeason(DbConnection $db, $seasonName, $seasonSeq, $countryCode, $countryName, $federationId) {
		$mult = 1.0;
		$base = self::getStartBaseValueByCountry($db, $countryCode);
		$duration = max(1, (int) self::cfg($db, 'contract_duration_seasons'));
		$annualBase = (int) round($base * $mult);

		$winning = self::runPartnerBidding($db, $countryCode, $annualBase, $mult);
		$annual = (int) $winning['bid'];
		$total = (int) ($annual * $duration);

		$db->queryInsert(array(
			'country_code' => strtoupper((string) $countryCode),
			'country_name' => (string) $countryName,
			'federation_id' => (string) max(0, (int) $federationId),
			'tv_partner' => (string) $winning['partner'],
			'start_season_name' => (string) $seasonName,
			'start_season_seq' => (string) (int) $seasonSeq,
			'end_season_seq' => (string) ((int) $seasonSeq + $duration - 1),
			'duration_seasons' => (string) $duration,
			'total_value' => (string) $total,
			'annual_value' => (string) $annual,
			'club_share_pct' => (string) max(0, min(100, (int) self::cfg($db, 'clubs_percent'))),
			'association_share_pct' => (string) max(0, min(100, (int) self::cfg($db, 'association_percent'))),
			'multiplier' => (string) $mult,
			'is_seeded' => '0',
			'created_at' => (string) time(),
			'updated_at' => (string) time(),
		), self::TABLE_CONTRACT);
		$id = (int) $db->getLastInsertedId();
		$r = $db->querySelect('*', self::TABLE_CONTRACT, 'id = %d', $id, 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && $federationId > 0 && class_exists('FederationDataService')) {
			self::emitTvFederationTemplateEvent(
				$db,
				(int) $federationId,
				'tv_rights_contract',
				array(
					'ma1' => strtoupper((string) $countryCode),
					'ma2' => (string) ($row['tv_partner'] ?? ''),
					'betrag' => (string) (int) ($row['annual_value'] ?? 0),
					'liga' => '',
				),
				'social',
				(string) $countryCode
			);
			FederationDataService::addSocialEvent(
				$db,
				(int) $federationId,
				'tv_rights_contract',
				'TV-Rechte: ' . $countryName,
				'Neuer TV-Deal mit ' . (string) ($row['tv_partner'] ?? 'TV-Partner')
					. ' – Saison ' . $seasonName . ', Wert: ' . number_format((int) ($row['annual_value'] ?? 0), 0, ',', '.') . ' EUR p.a.'
			);
		}
		return $row;
	}

	private static function runPartnerBidding(DbConnection $db, $countryCode, $annualBase, $countryFactor = 1.0) {
		$annualBase = max(1000000, (int) $annualBase);
		$randMin = max(50, min(200, (int) self::cfg($db, 'bid_random_min_pct')));
		$randMax = max($randMin, min(250, (int) self::cfg($db, 'bid_random_max_pct')));
		$countryFactor = max(0.3, (float) $countryFactor);
		$cc = strtoupper(trim((string) $countryCode));

		$candidates = array();
		$r = @$db->connection->query(
			"SELECT partner_name, base_bid FROM `" . self::TABLE_PARTNER_BID . "` WHERE country_code = '"
			. $db->connection->real_escape_string($cc) . "'"
		);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$p = trim((string) ($row['partner_name'] ?? ''));
				$b = (int) ($row['base_bid'] ?? 0);
				if ($p !== '' && $b > 0) $candidates[$p] = $b;
			}
			$r->free();
		}
		if (!count($candidates)) {
			foreach (self::$TV_PARTNERS as $p) $candidates[$p] = $annualBase;
		}

		$best = array('partner' => array_key_first($candidates), 'bid' => 0);
		foreach ($candidates as $p => $baseBid) {
			$tier = self::getCountryMarketTier($db, $cc, (int) $baseBid);
			$interest = self::getSenderInterestMultiplier($p, $tier);
			$factor = mt_rand($randMin, $randMax) / 100.0;
			$bid = (int) round(max(1000000, (int) $baseBid) * $countryFactor * $interest * $factor);
			if ($bid > $best['bid']) {
				$best = array('partner' => $p, 'bid' => $bid);
			}
		}
		if ((int) $best['bid'] < 1) $best['bid'] = $annualBase;
		return $best;
	}

	private static function payCountryContractForSeason(WebSoccer $websoccer, DbConnection $db, $seasonName, $seasonSeq, $countryCode, $countryName, $federationId, array $contract) {
		$contractId = (int) ($contract['id'] ?? 0);
		if ($contractId < 1) return;
		$annual = max(0, (int) ($contract['annual_value'] ?? 0));
		if ($annual < 1) return;

		// idempotency: if federation payout exists, season already paid for this country.
		$chk = $db->querySelect('id', self::TABLE_PAYOUT_FED, "season_name = '%s' AND country_code = '%s' AND contract_id = %d", array($seasonName, strtoupper($countryCode), $contractId), 1);
		$exists = $chk->fetch_array();
		$chk->free();
		if ($exists) return;

		$fedPct = max(0, min(100, (int) ($contract['association_share_pct'] ?? 15)));
		$clubPct = max(0, min(100, (int) ($contract['club_share_pct'] ?? 85)));
		if (($fedPct + $clubPct) !== 100) {
			$fedPct = 15;
			$clubPct = 85;
		}
		$fedAmount = (int) floor($annual * $fedPct / 100);
		$clubPool = max(0, $annual - $fedAmount);

		if ($federationId > 0 && class_exists('FederationDataService')) {
			FederationDataService::creditFederationFund(
				$db,
				$federationId,
				$fedAmount,
				'tv_rights_income',
				'TV-Rechte Anteil ' . $seasonName . ' (' . strtoupper($countryCode) . ')',
				0,
				0,
				0,
				0,
				0
			);
		}
		$db->queryInsert(array(
			'season_name' => (string) $seasonName,
			'country_code' => strtoupper((string) $countryCode),
			'contract_id' => (string) $contractId,
			'federation_id' => (string) max(0, (int) $federationId),
			'amount' => (string) $fedAmount,
			'created_at' => (string) time(),
		), self::TABLE_PAYOUT_FED);

		$clubs = self::getCountryClubs($db, $countryCode);
		if (!count($clubs)) return;

		// International Exclusion Fix:
		// Clubs, die vom internationalen Wettbewerb ausgeschlossen sind, dürfen aus einem internationalen TV-Vertrag
		// kein Geld erhalten. Diese Sperre wird in `federation_international_block` gespeichert (consumed=0 = aktiv).
		$excludedTeamIds = array();
		try {
			$teamIds = array();
			foreach ($clubs as $c) {
				$teamIds[] = (int) ($c['team_id'] ?? 0);
			}
			$teamIds = array_values(array_filter($teamIds, function ($x) { return $x > 0; }));
			if (count($teamIds)) {
				$in = implode(',', $teamIds);
				$resEx = @$db->connection->query(
					'SELECT DISTINCT team_id FROM federation_international_block
					 WHERE consumed = 0 AND team_id IN (' . $in . ')'
				);
				if ($resEx) {
					while ($exRow = $resEx->fetch_assoc()) {
						$tid = (int) ($exRow['team_id'] ?? 0);
						if ($tid > 0) $excludedTeamIds[$tid] = true;
					}
					$resEx->free();
				}
			}
		} catch (Exception $e) {
			// If the table doesn't exist (older installs), keep old behavior.
		}
		if (count($excludedTeamIds)) {
			$eligible = array();
			foreach ($clubs as $c) {
				$tid = (int) ($c['team_id'] ?? 0);
				if ($tid > 0 && isset($excludedTeamIds[$tid])) {
					continue;
				}
				$eligible[] = $c;
			}
			$clubs = $eligible;
		}
		if (!count($clubs)) return;

		$previousSeason = self::findPreviousSeasonNameBySeq($db, $seasonSeq);
		$tableWeights = self::computeTableWeights($db, $clubs, $previousSeason);
		$perfWeights = self::computePerformanceWeights($db, $clubs, $previousSeason);

		$eqPct = max(0, min(100, (int) self::cfg($db, 'split_equal_percent')));
		$tbPct = max(0, min(100, (int) self::cfg($db, 'split_table_percent')));
		$pfPct = max(0, min(100, (int) self::cfg($db, 'split_performance_percent')));
		if (($eqPct + $tbPct + $pfPct) !== 100) {
			$eqPct = 50; $tbPct = 30; $pfPct = 20;
		}
		$equalPool = (int) floor($clubPool * ((float) $eqPct / 100));
		$tablePool = (int) floor($clubPool * ((float) $tbPct / 100));
		$perfPool = max(0, $clubPool - $equalPool - $tablePool);

		$equalShare = (int) floor($equalPool / count($clubs));
		$tableAlloc = self::proportionalAllocate($tablePool, $tableWeights);
		$perfAlloc = self::proportionalAllocate($perfPool, $perfWeights);

		foreach ($clubs as $c) {
			$tid = (int) $c['team_id'];
			$eq = $equalShare;
			$ta = isset($tableAlloc[$tid]) ? (int) $tableAlloc[$tid] : 0;
			$pa = isset($perfAlloc[$tid]) ? (int) $perfAlloc[$tid] : 0;
			$total = max(0, $eq + $ta + $pa);
			if ($total > 0) {
				BankAccountDataService::creditAmount(
					$websoccer,
					$db,
					$tid,
					$total,
					'TV-Rechte Auszahlung (' . strtoupper((string) $countryCode) . ')',
					(string) ($contract['tv_partner'] ?? 'TV-Rechte')
				);
			}
			$db->queryInsert(array(
				'season_name' => (string) $seasonName,
				'country_code' => strtoupper((string) $countryCode),
				'contract_id' => (string) $contractId,
				'league_id' => (string) (int) $c['league_id'],
				'team_id' => (string) $tid,
				'equal_amount' => (string) $eq,
				'table_amount' => (string) $ta,
				'performance_amount' => (string) $pa,
				'total_amount' => (string) $total,
				'created_at' => (string) time(),
			), self::TABLE_PAYOUT_CLUB);
		}
		if ($federationId > 0 && class_exists('FederationDataService')) {
			self::emitTvFederationTemplateEvent(
				$db,
				(int) $federationId,
				'tv_rights_payout',
				array(
					'ma1' => strtoupper((string) $countryCode),
					'betrag' => (string) $annual,
					'liga' => '',
				),
				'social',
				(string) $countryCode
			);
			FederationDataService::addSocialEvent(
				$db,
				$federationId,
				'tv_rights_payout',
				'TV-Rechte Auszahlung',
				'TV-Gelder ausgezahlt (' . strtoupper((string) $countryCode) . ', Saison ' . $seasonName . '): '
					. number_format($clubPool, 0, ',', '.') . ' EUR an Vereine, '
					. number_format($fedAmount, 0, ',', '.') . ' EUR an Verband.'
			);
		}
	}

	private static function emitTvFederationTemplateEvent(
		DbConnection $db,
		$federationId,
		$templateKey,
		array $vars,
		$category = 'social',
		$countryCode = ''
	) {
		if (!class_exists('FederationDataService')) return;
		$federationId = (int) $federationId;
		if ($federationId < 1) return;
		$fed = FederationDataService::getFederationById($db, $federationId);
		if (!$fed) return;
		$vars['verband'] = (string) ($fed['name'] ?? 'Verband');
		$text = FederationDataService::renderMessageTemplate($db, (string) $templateKey, 'de', $vars);
		if (!strlen(trim((string) $text))) {
			$text = (string) $vars['verband'] . ': ' . (string) $templateKey;
		}
		FederationDataService::logFederationEvent($db, array(
			'federation_id' => $federationId,
			'category' => (string) $category,
			'message_text' => (string) $text,
			'template_key' => (string) $templateKey,
			'country_code' => strtoupper(trim((string) $countryCode)),
		));
	}

	private static function getCountryClubs(DbConnection $db, $countryCode) {
		$out = array();
		$r = $db->querySelect('id,name,liga_id', 'verein', "status = 1 AND liga_id IN (SELECT id FROM liga WHERE country_code = '%s')", strtoupper((string) $countryCode));
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'team_id' => (int) ($row['id'] ?? 0),
				'team_name' => (string) ($row['name'] ?? ''),
				'league_id' => (int) ($row['liga_id'] ?? 0),
			);
		}
		$r->free();
		return $out;
	}

	private static function findPreviousSeasonNameBySeq(DbConnection $db, $seasonSeq) {
		$map = self::getSeasonSequenceMap($db);
		$wanted = (int) $seasonSeq - 1;
		if ($wanted < 1) return '';
		foreach ($map as $name => $seq) {
			if ((int) $seq === $wanted) return (string) $name;
		}
		return '';
	}

	private static function computeTableWeights(DbConnection $db, array $clubs, $seasonName) {
		$w = array();
		foreach ($clubs as $c) $w[(int) $c['team_id']] = 1.0;
		if ($seasonName === '') return $w;

		$clubIds = array();
		foreach ($clubs as $c) $clubIds[] = (int) $c['team_id'];
		$set = array_flip($clubIds);
		$scores = array();
		foreach ($clubIds as $id) $scores[$id] = array('pts' => 0, 'gd' => 0, 'gf' => 0);

		$sql = 'SELECT M.home_verein,M.gast_verein,M.home_tore,M.gast_tore FROM spiel M INNER JOIN saison S ON S.id = M.saison_id '
			. 'WHERE S.name = \'' . $db->connection->real_escape_string((string) $seasonName) . '\' '
			. 'AND M.berechnet = \'1\' AND M.spieltyp = \'Ligaspiel\'';
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($m = $r->fetch_assoc()) {
				$h = (int) ($m['home_verein'] ?? 0);
				$g = (int) ($m['gast_verein'] ?? 0);
				if (!isset($set[$h]) || !isset($set[$g])) continue;
				$ht = (int) ($m['home_tore'] ?? 0);
				$gt = (int) ($m['gast_tore'] ?? 0);
				$scores[$h]['gf'] += $ht; $scores[$h]['gd'] += ($ht - $gt);
				$scores[$g]['gf'] += $gt; $scores[$g]['gd'] += ($gt - $ht);
				if ($ht > $gt) { $scores[$h]['pts'] += 3; }
				elseif ($gt > $ht) { $scores[$g]['pts'] += 3; }
				else { $scores[$h]['pts'] += 1; $scores[$g]['pts'] += 1; }
			}
			$r->free();
		}
		foreach ($scores as $tid => $s) {
			$w[$tid] = max(1.0, (float) $s['pts'] + ((float) $s['gd'] * 0.05) + ((float) $s['gf'] * 0.01));
		}
		return $w;
	}

	private static function computePerformanceWeights(DbConnection $db, array $clubs, $seasonName) {
		$w = array();
		foreach ($clubs as $c) $w[(int) $c['team_id']] = 1.0;
		if ($seasonName === '') return $w;

		$sql = 'SELECT B.team_id, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a, AVG(CASE WHEN B.note > 0 THEN B.note ELSE NULL END) AS avgn '
			. 'FROM spiel_berechnung B INNER JOIN spiel M ON M.id = B.spiel_id INNER JOIN saison S ON S.id = M.saison_id '
			. 'WHERE S.name = \'' . $db->connection->real_escape_string((string) $seasonName) . '\' AND M.berechnet = \'1\' AND M.spieltyp != \'Freundschaft\' '
			. 'GROUP BY B.team_id';
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$tid = (int) ($row['team_id'] ?? 0);
				if (!isset($w[$tid])) continue;
				$avgn = (float) ($row['avgn'] ?? 0);
				if ($avgn <= 0) $avgn = 3.5;
				$score = ((6.0 - $avgn) * 10.0) + ((int) ($row['g'] ?? 0) * 0.3) + ((int) ($row['a'] ?? 0) * 0.2);
				$w[$tid] = max(1.0, $score);
			}
			$r->free();
		}
		return $w;
	}

	private static function proportionalAllocate($total, array $weights) {
		$total = max(0, (int) $total);
		$out = array();
		if ($total < 1 || !count($weights)) return $out;
		$sum = 0.0;
		foreach ($weights as $w) $sum += max(0.0, (float) $w);
		if ($sum <= 0.0) {
			$equal = (int) floor($total / count($weights));
			foreach ($weights as $k => $_w) $out[$k] = $equal;
			return $out;
		}
		$fraction = array();
		$used = 0;
		foreach ($weights as $k => $w) {
			$raw = ($total * max(0.0, (float) $w) / $sum);
			$base = (int) floor($raw);
			$out[$k] = $base;
			$fraction[$k] = $raw - $base;
			$used += $base;
		}
		$rest = $total - $used;
		arsort($fraction);
		foreach ($fraction as $k => $f) {
			if ($rest <= 0) break;
			$out[$k] += 1;
			$rest--;
		}
		return $out;
	}

	private static function countryNameByCode(DbConnection $db, $countryCode) {
		$cc = strtoupper(trim((string) $countryCode));
		if ($cc === '') return '';
		if (class_exists('FederationDataService')) {
			$rows = FederationDataService::getFederationCountriesForSelect($db);
			foreach ($rows as $r) {
				if (strtoupper((string) ($r['country_code'] ?? '')) === $cc) {
					return (string) ($r['name'] ?? $cc);
				}
			}
		}
		return $cc;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getContracts(DbConnection $db, $countryCode = '') {
		self::ensureSchema($db);
		$where = '1=1';
		if (strlen(trim((string) $countryCode))) {
			$where .= " AND country_code = '" . $db->connection->real_escape_string(strtoupper(trim((string) $countryCode))) . "'";
		}
		$sql = 'SELECT * FROM `' . self::TABLE_CONTRACT . '` WHERE ' . $where . ' ORDER BY start_season_seq DESC, country_code ASC';
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) $out[] = $row;
			$r->free();
		}
		return $out;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getRankingSeason(DbConnection $db, $seasonName) {
		self::ensureSchema($db);
		$sql = 'SELECT * FROM `' . self::TABLE_RANKING_SEASON . '` WHERE season_name = \'' . $db->connection->real_escape_string((string) $seasonName) . '\' ORDER BY rank_pos ASC, country_code ASC';
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) $out[] = $row;
			$r->free();
		}
		return $out;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getRanking5Y(DbConnection $db, $seasonName) {
		self::ensureSchema($db);
		$sql = 'SELECT * FROM `' . self::TABLE_RANKING_5Y . '` WHERE season_name = \'' . $db->connection->real_escape_string((string) $seasonName) . '\' ORDER BY rank_pos ASC, country_code ASC';
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) $out[] = $row;
			$r->free();
		}
		return $out;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getPayoutsForSeason(DbConnection $db, $seasonName, $countryCode = '') {
		self::ensureSchema($db);
		$where = "season_name = '" . $db->connection->real_escape_string((string) $seasonName) . "'";
		if (strlen(trim((string) $countryCode))) {
			$where .= " AND country_code = '" . $db->connection->real_escape_string(strtoupper(trim((string) $countryCode))) . "'";
		}
		$out = array('federation' => array(), 'clubs' => array());
		$rf = @$db->connection->query('SELECT * FROM `' . self::TABLE_PAYOUT_FED . '` WHERE ' . $where . ' ORDER BY country_code ASC');
		if ($rf) {
			while ($row = $rf->fetch_assoc()) $out['federation'][] = $row;
			$rf->free();
		}
		$rc = @$db->connection->query('SELECT * FROM `' . self::TABLE_PAYOUT_CLUB . '` WHERE ' . $where . ' ORDER BY country_code ASC, total_amount DESC');
		if ($rc) {
			while ($row = $rc->fetch_assoc()) $out['clubs'][] = $row;
			$rc->free();
		}
		return $out;
	}

	/** @return array<string,mixed> */
	public static function getCountryPayoutSummary(DbConnection $db, $seasonName, $countryCode = '') {
		self::ensureSchema($db);
		$summary = array(
			'clubs_equal' => 0,
			'clubs_table' => 0,
			'clubs_performance' => 0,
			'clubs_total' => 0,
			'federation_total' => 0,
			'contract_annual_total' => 0,
		);
		$where = "season_name = '" . $db->connection->real_escape_string((string) $seasonName) . "'";
		if (strlen(trim((string) $countryCode))) {
			$where .= " AND country_code = '" . $db->connection->real_escape_string(strtoupper(trim((string) $countryCode))) . "'";
		}

		$rf = @$db->connection->query(
			'SELECT SUM(amount) AS a FROM `' . self::TABLE_PAYOUT_FED . '` WHERE ' . $where
		);
		if ($rf) {
			$row = $rf->fetch_assoc();
			$summary['federation_total'] = (int) ($row['a'] ?? 0);
			$rf->free();
		}

		$rc = @$db->connection->query(
			'SELECT SUM(equal_amount) AS e, SUM(table_amount) AS t, SUM(performance_amount) AS p, SUM(total_amount) AS s
			 FROM `' . self::TABLE_PAYOUT_CLUB . '` WHERE ' . $where
		);
		if ($rc) {
			$row = $rc->fetch_assoc();
			$summary['clubs_equal'] = (int) ($row['e'] ?? 0);
			$summary['clubs_table'] = (int) ($row['t'] ?? 0);
			$summary['clubs_performance'] = (int) ($row['p'] ?? 0);
			$summary['clubs_total'] = (int) ($row['s'] ?? 0);
			$rc->free();
		}

		$wc = 'start_season_name = \'' . $db->connection->real_escape_string((string) $seasonName) . '\'';
		if (strlen(trim((string) $countryCode))) {
			$wc .= " AND country_code = '" . $db->connection->real_escape_string(strtoupper(trim((string) $countryCode))) . "'";
		}
		$rco = @$db->connection->query(
			'SELECT SUM(annual_value) AS a FROM `' . self::TABLE_CONTRACT . '` WHERE ' . $wc
		);
		if ($rco) {
			$row = $rco->fetch_assoc();
			$summary['contract_annual_total'] = (int) ($row['a'] ?? 0);
			$rco->free();
		}
		if ((int) $summary['contract_annual_total'] < 1 && strlen(trim((string) $countryCode))) {
			$seasonSeq = self::seasonSeqByName($db, $seasonName);
			if ($seasonSeq > 0) {
				$contract = self::getActiveContractForSeason($db, strtoupper(trim((string) $countryCode)), $seasonSeq);
				if ($contract) {
					$summary['contract_annual_total'] = (int) ($contract['annual_value'] ?? 0);
				}
			}
		}
		if ((int) $summary['contract_annual_total'] < 1) {
			$summary['contract_annual_total'] = (int) $summary['clubs_total'] + (int) $summary['federation_total'];
		}

		return $summary;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getClubPayoutDetailsForSeason(DbConnection $db, $seasonName, $countryCode = '', $limit = 200) {
		self::ensureSchema($db);
		$where = "P.season_name = '" . $db->connection->real_escape_string((string) $seasonName) . "'";
		if (strlen(trim((string) $countryCode))) {
			$where .= " AND P.country_code = '" . $db->connection->real_escape_string(strtoupper(trim((string) $countryCode))) . "'";
		}
		$sql = 'SELECT P.*, V.name AS team_name, V.bild AS team_logo, L.name AS league_name
			FROM `' . self::TABLE_PAYOUT_CLUB . '` P
			LEFT JOIN verein V ON V.id = P.team_id
			LEFT JOIN liga L ON L.id = P.league_id
			WHERE ' . $where . '
			ORDER BY P.total_amount DESC, P.country_code ASC, P.team_id ASC
			LIMIT ' . max(1, min(500, (int) $limit));
		$out = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) $out[] = $row;
			$r->free();
		}
		return $out;
	}

	/** @return array<int,string> */
	public static function getKnownCountryCodes(DbConnection $db) {
		self::ensureSchema($db);
		$set = array();
		foreach (array_keys(self::$START_BASE_VALUES) as $cc) $set[$cc] = true;
		$r = @$db->connection->query("SELECT DISTINCT country_code FROM liga WHERE country_code IS NOT NULL AND country_code != ''");
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$cc = strtoupper(trim((string) ($row['country_code'] ?? '')));
				if ($cc !== '') $set[$cc] = true;
			}
			$r->free();
		}
		$codes = array_keys($set);
		sort($codes);
		return $codes;
	}

	public static function triggerSeasonStartForAllCountries(WebSoccer $websoccer, DbConnection $db, $seasonName) {
		self::ensureSchema($db);
		$seasonName = trim((string) $seasonName);
		if ($seasonName === '') return;
		$r = $db->querySelect('id,country_code', 'liga', 'country_code IS NOT NULL AND country_code != \'\' ORDER BY id ASC');
		$seen = array();
		while ($row = $r->fetch_array()) {
			$cc = strtoupper(trim((string) ($row['country_code'] ?? '')));
			if ($cc === '' || isset($seen[$cc])) continue;
			$seen[$cc] = true;
			self::applySeasonStartByLeague($websoccer, $db, $seasonName, (int) ($row['id'] ?? 0));
		}
		$r->free();
	}
}
