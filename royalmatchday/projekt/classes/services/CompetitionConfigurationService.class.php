<?php

/**
 * Persistent competition configuration layered on top of the legacy cup tables.
 * Existing cup and spiel rows remain the execution source; these tables provide
 * stable country rules, round presets and season state.
 */
class CompetitionConfigurationService {

	const TABLE_CONFIG = 'competition_config';
	const TABLE_ROUND = 'competition_round_config';
	const TABLE_SEASON = 'competition_season';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db->connection) {
			return false;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_CONFIG . "` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`competition_type` VARCHAR(32) NOT NULL DEFAULT 'national_cup',
			`country_key` VARCHAR(80) NOT NULL,
			`country_code` VARCHAR(12) NOT NULL DEFAULT '',
			`country_name` VARCHAR(120) NOT NULL DEFAULT '',
			`display_name` VARCHAR(160) NOT NULL DEFAULT '',
			`active` TINYINT(1) NOT NULL DEFAULT 1,
			`main_field_size` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`draw_mode` VARCHAR(32) NOT NULL DEFAULT 'free',
			`underdog_home_mode` VARCHAR(40) NOT NULL DEFAULT 'early_rounds',
			`underdog_home_until_round` SMALLINT UNSIGNED NOT NULL DEFAULT 3,
			`final_stadium_id` INT UNSIGNED NOT NULL DEFAULT 0,
			`minimum_rest_days` SMALLINT UNSIGNED NOT NULL DEFAULT 2,
			`round_gap_days` SMALLINT UNSIGNED NOT NULL DEFAULT 14,
			`created_at` INT UNSIGNED NOT NULL DEFAULT 0,
			`updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_competition_country` (`competition_type`,`country_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_ROUND . "` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`config_id` INT UNSIGNED NOT NULL,
			`round_order` SMALLINT UNSIGNED NOT NULL,
			`round_code` VARCHAR(50) NOT NULL DEFAULT '',
			`round_name` VARCHAR(120) NOT NULL,
			`participant_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`legs` TINYINT UNSIGNED NOT NULL DEFAULT 1,
			`extra_time` TINYINT(1) NOT NULL DEFAULT 1,
			`penalties` TINYINT(1) NOT NULL DEFAULT 1,
			`home_rule` VARCHAR(40) NOT NULL DEFAULT 'configured',
			`neutral_venue` TINYINT(1) NOT NULL DEFAULT 0,
			`day_offset` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`prize_amount` BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_competition_round` (`config_id`,`round_order`),
			KEY `idx_competition_round_config` (`config_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_SEASON . "` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`config_id` INT UNSIGNED NOT NULL,
			`season_id` INT UNSIGNED NOT NULL,
			`season_name` VARCHAR(80) NOT NULL DEFAULT '',
			`cup_id` INT UNSIGNED NOT NULL DEFAULT 0,
			`cup_name` VARCHAR(160) NOT NULL DEFAULT '',
			`participant_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`main_field_size` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`qualification_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`status` VARCHAR(32) NOT NULL DEFAULT 'scheduled',
			`created_at` INT UNSIGNED NOT NULL DEFAULT 0,
			`updated_at` INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_competition_season` (`config_id`,`season_id`),
			KEY `idx_competition_season_cup` (`cup_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		return self::tableExists($db, self::TABLE_CONFIG)
			&& self::tableExists($db, self::TABLE_ROUND)
			&& self::tableExists($db, self::TABLE_SEASON);
	}

	public static function syncDiscoveredCountries(DbConnection $db) {
		self::ensureSchema($db);
		$hasCode = self::columnExists($db, 'liga', 'country_code');
		$columns = $hasCode ? 'land,country_code' : "land,'' AS country_code";
		$where = self::columnExists($db, 'liga', 'is_reserve')
			? "(is_reserve IS NULL OR is_reserve = 0) AND TRIM(COALESCE(land,'')) <> ''"
			: "TRIM(COALESCE(land,'')) <> ''";
		$res = $db->querySelect($columns, 'liga', $where . ' GROUP BY land' . ($hasCode ? ',country_code' : '') . ' ORDER BY land ASC');
		$out = array();
		while ($row = $res->fetch_array()) {
			$out[] = self::ensureNationalConfig(
				$db,
				(string) ($row['land'] ?? ''),
				(string) ($row['country_code'] ?? '')
			);
		}
		$res->free();
		return array_values(array_filter($out));
	}

	public static function ensureNationalConfig(DbConnection $db, $countryName, $countryCode = '') {
		self::ensureSchema($db);
		$countryName = trim((string) $countryName);
		$countryCode = self::canonicalCountryCode($countryName, $countryCode);
		$key = self::countryKey($countryName, $countryCode);
		if ($key === '') {
			return array();
		}
        if (RmdCompetitionRewards::ready($db)) {
            $canonical=RmdCompetitionTimes::country($countryName?:$countryCode);
            if (isset(CompetitionCoreConfiguration::NATIONS[$canonical])) {
                $nation=CompetitionCoreConfiguration::NATIONS[$canonical][0];
                $configured=RmdSpotlightService::query($db,"SELECT * FROM competition_config WHERE competition_type='national_cup'
                    AND competitioncore_rules IS NOT NULL AND (country_key IN (?,?,?) OR country_name=?)
                    ORDER BY (country_key=?) DESC,id LIMIT 1",[$key,$canonical,$canonical==='GB-SCT'?'SCO':$canonical,$nation,$canonical])[0]??null;
                if ($configured) return $configured;
            }
        }
		$res = $db->querySelect('*', self::TABLE_CONFIG, "competition_type = 'national_cup' AND country_key = '%s'", $key, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			$now = getNowAsTimestamp();
			$db->queryInsert(array(
				'competition_type' => 'national_cup',
				'country_key' => $key,
				'country_code' => $countryCode,
				'country_name' => $countryName,
				'display_name' => self::defaultCupName($countryName, $countryCode),
				'active' => '1',
				'main_field_size' => '0',
				'draw_mode' => 'free',
				'underdog_home_mode' => 'early_rounds',
				'underdog_home_until_round' => '3',
				'final_stadium_id' => '0',
				'minimum_rest_days' => '2',
				'round_gap_days' => '14',
				'created_at' => (string) $now,
				'updated_at' => (string) $now,
			), self::TABLE_CONFIG);
			$id = (int) $db->getLastInsertedId();
			$res = $db->querySelect('*', self::TABLE_CONFIG, 'id = %d', $id, 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
		} elseif (
			trim((string) ($row['country_name'] ?? '')) !== $countryName
			|| strtoupper(trim((string) ($row['country_code'] ?? ''))) !== $countryCode
		) {
			$db->queryUpdate(array(
				'country_name' => $countryName,
				'country_code' => $countryCode,
				'updated_at' => (string) getNowAsTimestamp(),
			), self::TABLE_CONFIG, 'id = %d', (int) $row['id']);
			$row['country_name'] = $countryName;
			$row['country_code'] = $countryCode;
		}
		return is_array($row) ? $row : array();
	}

	public static function getNationalConfig(DbConnection $db, $countryName, $countryCode = '') {
		return self::ensureNationalConfig($db, $countryName, $countryCode);
	}

	/**
	 * Repairs legacy country-code collisions without touching cup fixtures,
	 * schedules, or any manually configured timing values.
	 */
	public static function repairCountryIdentity(DbConnection $db) {
		self::ensureSchema($db);
		self::syncDiscoveredCountries($db);
		$countryName = 'Österreich';
		$config = self::ensureNationalConfig($db, $countryName, 'AT');
		if ((int) ($config['id'] ?? 0) > 0 && trim((string) ($config['display_name'] ?? '')) === 'DFB-Pokal') {
			$db->queryUpdate(array(
				'display_name' => 'ÖFB-Cup',
				'updated_at' => (string) getNowAsTimestamp(),
			), self::TABLE_CONFIG, 'id = %d', (int) $config['id']);
		}
	}

	public static function saveNationalConfig(DbConnection $db, $configId, array $values) {
		self::ensureSchema($db);
		$configId = (int) $configId;
		if ($configId < 1) {
			return false;
		}
		$fieldSize = (int) ($values['main_field_size'] ?? 0);
		if (!in_array($fieldSize, array(0, 8, 16, 32, 64, 128), true)) {
			$fieldSize = 0;
		}
		$drawMode = (string) ($values['draw_mode'] ?? 'free');
		if (!in_array($drawMode, array('free', 'seeded'), true)) {
			$drawMode = 'free';
		}
		$homeMode = (string) ($values['underdog_home_mode'] ?? 'early_rounds');
		if (!in_array($homeMode, array('always', 'early_rounds', 'first_round', 'random', 'disabled'), true)) {
			$homeMode = 'early_rounds';
		}
		$db->queryUpdate(array(
			'display_name' => trim((string) ($values['display_name'] ?? '')),
			'active' => !empty($values['active']) ? '1' : '0',
			'main_field_size' => (string) $fieldSize,
			'draw_mode' => $drawMode,
			'underdog_home_mode' => $homeMode,
			'underdog_home_until_round' => (string) max(0, min(20, (int) ($values['underdog_home_until_round'] ?? 3))),
			'final_stadium_id' => (string) max(0, (int) ($values['final_stadium_id'] ?? 0)),
			'minimum_rest_days' => (string) max(0, min(14, (int) ($values['minimum_rest_days'] ?? 2))),
			'round_gap_days' => (string) max(1, min(90, (int) ($values['round_gap_days'] ?? 14))),
			'updated_at' => (string) getNowAsTimestamp(),
		), self::TABLE_CONFIG, 'id = %d', $configId);
		return true;
	}

	public static function synchronizeRoundPreset(DbConnection $db, $configId, $mainSize, $hasQualification, $gapDays) {
		self::ensureSchema($db);
		$configId = (int) $configId;
		$mainSize = max(2, (int) $mainSize);
		$gapDays = max(1, (int) $gapDays);
		if ($configId < 1) {
			return array();
		}
		$labels = self::roundLabels($mainSize);
		if ($hasQualification) {
			array_unshift($labels, trim((string) getConfig('national_cup_qualification_round_name', 'Qualifikation')) ?: 'Qualifikation');
		}
		$out = array();
		foreach ($labels as $index => $label) {
			$order = $index + 1;
			$isFinal = $index === count($labels) - 1;
			$res = $db->querySelect('*', self::TABLE_ROUND, 'config_id = %d AND round_order = %d', array($configId, $order), 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			$data = array(
				'config_id' => (string) $configId,
				'round_order' => (string) $order,
				'round_code' => self::slug($label),
				'round_name' => $label,
				'participant_count' => (string) ($hasQualification && $index === 0 ? 0 : max(2, (int) ($mainSize / pow(2, $hasQualification ? $index - 1 : $index)))),
				'legs' => '1',
				'extra_time' => '1',
				'penalties' => '1',
				'home_rule' => $isFinal ? 'neutral' : 'configured',
				'neutral_venue' => $isFinal ? '1' : '0',
				'day_offset' => (string) ($index * $gapDays),
			);
			if ($row) {
				// Keep admin-managed match rules and prizes, but repair names/order.
				$db->queryUpdate(array(
					'round_code' => $data['round_code'],
					'round_name' => $data['round_name'],
					'participant_count' => $data['participant_count'],
					'day_offset' => $data['day_offset'],
				), self::TABLE_ROUND, 'id = %d', (int) $row['id']);
				$row = array_merge($row, $data);
			} else {
				$data['prize_amount'] = '0';
				$db->queryInsert($data, self::TABLE_ROUND);
				$data['id'] = (int) $db->getLastInsertedId();
				$row = $data;
			}
			$out[] = $row;
		}
		return $out;
	}

	public static function getRoundConfigs(DbConnection $db, $configId) {
		self::ensureSchema($db);
		$configId = (int) $configId;
		if ($configId < 1) {
			return array();
		}
		$rows = array();
		$res = $db->querySelect(
			'*',
			self::TABLE_ROUND,
			'config_id = %d ORDER BY round_order ASC,id ASC',
			$configId,
			100
		);
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function saveRoundConfigs(DbConnection $db, $configId, array $roundValues) {
		self::ensureSchema($db);
		$configId = (int) $configId;
		if ($configId < 1) {
			return false;
		}
		foreach ($roundValues as $roundId => $values) {
			$roundId = (int) $roundId;
			if ($roundId < 1 || !is_array($values)) {
				continue;
			}
			$res = $db->querySelect(
				'id',
				self::TABLE_ROUND,
				'id = %d AND config_id = %d',
				array($roundId, $configId),
				1
			);
			$row = $res->fetch_array();
			$res->free();
			if (!$row) {
				continue;
			}
			$legs = (int) ($values['legs'] ?? 1);
			if (!in_array($legs, array(1, 2), true)) {
				$legs = 1;
			}
			$homeRule = (string) ($values['home_rule'] ?? 'configured');
			if (!in_array($homeRule, array('configured', 'random', 'underdog', 'neutral'), true)) {
				$homeRule = 'configured';
			}
			$db->queryUpdate(array(
				'legs' => (string) $legs,
				'extra_time' => !empty($values['extra_time']) ? '1' : '0',
				'penalties' => !empty($values['penalties']) ? '1' : '0',
				'home_rule' => $homeRule,
				'neutral_venue' => !empty($values['neutral_venue']) ? '1' : '0',
				'day_offset' => (string) max(0, min(730, (int) ($values['day_offset'] ?? 0))),
			), self::TABLE_ROUND, 'id = %d', $roundId);
		}
		return true;
	}

	public static function recordSeason(DbConnection $db, $configId, $seasonId, $seasonName, $cupId, $cupName, $participants, $mainSize, $qualificationCount, $status = 'scheduled') {
		self::ensureSchema($db);
		$configId = (int) $configId;
		$seasonId = (int) $seasonId;
		if ($configId < 1 || $seasonId < 1) {
			return;
		}
		$res = $db->querySelect('id', self::TABLE_SEASON, 'config_id = %d AND season_id = %d', array($configId, $seasonId), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$data = array(
			'config_id' => (string) $configId,
			'season_id' => (string) $seasonId,
			'season_name' => (string) $seasonName,
			'cup_id' => (string) max(0, (int) $cupId),
			'cup_name' => (string) $cupName,
			'participant_count' => (string) max(0, (int) $participants),
			'main_field_size' => (string) max(0, (int) $mainSize),
			'qualification_count' => (string) max(0, (int) $qualificationCount),
			'status' => (string) $status,
			'updated_at' => (string) getNowAsTimestamp(),
		);
		if ($row) {
			$db->queryUpdate($data, self::TABLE_SEASON, 'id = %d', (int) $row['id']);
		} else {
			$data['created_at'] = (string) getNowAsTimestamp();
			$db->queryInsert($data, self::TABLE_SEASON);
		}
	}

	public static function getMinimumRestDaysForLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return max(0, (int) getConfig('competition_minimum_rest_days', 2));
		}
		$columns = self::columnExists($db, 'liga', 'country_code') ? 'land,country_code' : "land,'' AS country_code";
		$res = $db->querySelect($columns, 'liga', 'id = %d', $leagueId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return max(0, (int) getConfig('competition_minimum_rest_days', 2));
		}
		$config = self::getNationalConfig($db, (string) ($row['land'] ?? ''), (string) ($row['country_code'] ?? ''));
		return max(0, (int) ($config['minimum_rest_days'] ?? 2));
	}

	/**
	 * Keeps competition spacing aligned with the interval selected in Season Scheduler.
	 */
	public static function applySchedulerCadenceForLeague(DbConnection $db, $leagueId, $matchdayIntervalDays, $cupRoundGapDays = 0) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$matchdayIntervalDays = max(1, (int) $matchdayIntervalDays);
		$minimumRestDays = class_exists('SeasonSchedulerService')
			? SeasonSchedulerService::recommendedMinimumRestDays($matchdayIntervalDays)
			: max(1, min(14, $matchdayIntervalDays - 1));
		$roundGapDays = (int) $cupRoundGapDays > 0
			? max(1, min(90, (int) $cupRoundGapDays))
			: (class_exists('SeasonSchedulerService')
				? SeasonSchedulerService::recommendedCupRoundGapDays($matchdayIntervalDays)
				: max(4, min(90, $matchdayIntervalDays * 4)));
		if ($leagueId < 1) {
			return array('minimum_rest_days' => $minimumRestDays, 'round_gap_days' => $roundGapDays);
		}

		$columns = self::columnExists($db, 'liga', 'country_code') ? 'land,country_code' : "land,'' AS country_code";
		$res = $db->querySelect($columns, 'liga', 'id = %d', $leagueId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return array('minimum_rest_days' => $minimumRestDays, 'round_gap_days' => $roundGapDays);
		}

		$config = self::getNationalConfig($db, (string) ($row['land'] ?? ''), (string) ($row['country_code'] ?? ''));
		$configId = (int) ($config['id'] ?? 0);
		if ($configId > 0) {
			$db->queryUpdate(array(
				'minimum_rest_days' => (string) $minimumRestDays,
				'round_gap_days' => (string) $roundGapDays,
				'updated_at' => (string) getNowAsTimestamp(),
			), self::TABLE_CONFIG, 'id = %d', $configId);
		}

		return array('minimum_rest_days' => $minimumRestDays, 'round_gap_days' => $roundGapDays);
	}

	public static function getNationalConfigForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$countryCodeExpr = self::columnExists($db, 'liga', 'country_code') ? 'L.country_code' : "''";
		$res = $db->querySelect(
			'L.land,' . $countryCodeExpr . ' AS country_code',
			'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$teamId,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return array();
		}
		return self::getNationalConfig(
			$db,
			(string) ($row['land'] ?? ''),
			(string) ($row['country_code'] ?? '')
		);
	}

	public static function resolveNationalFinalStadium(DbConnection $db, $homeTeamId, $guestTeamId, int $seasonId = 0) {
		$homeTeamId = (int) $homeTeamId;
		$guestTeamId = (int) $guestTeamId;
		if ($homeTeamId < 1 || $guestTeamId < 1) {
			return 0;
		}
		$config = self::getNationalConfigForTeam($db, $homeTeamId);
		$configuredId = max(0, (int) ($config['final_stadium_id'] ?? 0));
		if ($configuredId > 0) {
			$stadium = $db->querySelect('id', 'stadion', 'id = %d', $configuredId, 1);
			$row = $stadium ? $stadium->fetch_array() : null;
			if ($stadium) {
				$stadium->free();
			}
			if ($row) {
				return $configuredId;
			}
		}

		$awardedStadium = StadiumFinalHostingService::domesticVenue($db, $seasonId, $homeTeamId, $guestTeamId);
		if ($awardedStadium > 0) return $awardedStadium;

		$countryName = trim((string) ($config['country_name'] ?? ''));
		$where = "V.status = '1' AND V.nationalteam != '1' AND V.stadion_id > 0"
			. ' AND V.id != %d AND V.id != %d';
		$params = array($homeTeamId, $guestTeamId);
		if ($countryName !== '') {
			$where .= " AND L.land = '%s'";
			$params[] = $countryName;
		}
		$res = $db->querySelect(
			'V.stadion_id AS stadium_id',
			'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id',
			$where . ' ORDER BY RAND()',
			$params,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return max(0, (int) ($row['stadium_id'] ?? 0));
	}

	public static function getUnderdogHomeBiasForTeam(DbConnection $db, $teamId, $cupName, $roundName) {
		$config = self::getNationalConfigForTeam($db, (int) $teamId);
		$mode = (string) ($config['underdog_home_mode'] ?? 'early_rounds');
		if ($mode === 'disabled' || $mode === 'random') {
			return 50;
		}
		if ($mode === 'always') {
			return 100;
		}
		$roundName = trim((string) $roundName);
		if ($mode === 'first_round') {
			return (
				stripos($roundName, 'qual') !== false
				|| preg_match('/(?:runde|round)\s*1\b/i', $roundName)
			) ? 100 : 50;
		}

		$cupName = trim((string) $cupName);
		$roundOrder = 99;
		if ($cupName !== '' && $roundName !== '') {
			$res = $db->querySelect(
				'R.id,R.name',
				'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
				"TRIM(C.name) = '%s' ORDER BY R.firstround_date ASC,R.id ASC",
				$cupName
			);
			$order = 0;
			while ($row = $res->fetch_array()) {
				$order++;
				if (strcasecmp(trim((string) ($row['name'] ?? '')), $roundName) === 0) {
					$roundOrder = $order;
					break;
				}
			}
			$res->free();
		}
		$until = max(1, (int) ($config['underdog_home_until_round'] ?? 3));
		return $roundOrder <= $until ? 100 : 50;
	}

	private static function defaultCupName($countryName, $countryCode) {
		$map = array(
			'DE' => 'DFB-Pokal',
			'AT' => 'ÖFB-Cup',
			'EN' => 'FA Cup',
			'GB' => 'FA Cup',
			'ES' => 'Copa del Rey',
			'FR' => 'Coupe de France',
			'IT' => 'Coppa Italia',
		);
		$code = strtoupper(trim((string) $countryCode));
		if (isset($map[$code])) {
			return $map[$code];
		}
		$nameKey = self::slug($countryName);
		$byName = array(
			'deutschland' => 'DFB-Pokal',
			'osterreich' => 'ÖFB-Cup',
			'england' => 'FA Cup',
			'spanien' => 'Copa del Rey',
			'frankreich' => 'Coupe de France',
			'italien' => 'Coppa Italia',
		);
		return isset($byName[$nameKey]) ? $byName[$nameKey] : trim((string) $countryName) . '-Pokal';
	}

	private static function roundLabels($mainSize) {
		$labels = array();
		$n = max(2, (int) $mainSize);
		$number = 1;
		while ($n > 2) {
			if ($n === 16) {
				$labels[] = 'Achtelfinale';
			} elseif ($n === 8) {
				$labels[] = 'Viertelfinale';
			} elseif ($n === 4) {
				$labels[] = 'Halbfinale';
			} else {
				$labels[] = 'Runde ' . $number++;
			}
			$n = (int) ($n / 2);
		}
		$labels[] = 'Finale';
		return $labels;
	}

	private static function countryKey($countryName, $countryCode) {
		$countryCode = self::canonicalCountryCode($countryName, $countryCode);
		return $countryCode !== '' ? $countryCode : self::slug($countryName);
	}

	private static function canonicalCountryCode($countryName, $countryCode) {
		$knownCodes = array(
			'deutschland' => 'DE', 'osterreich' => 'AT', 'schweiz' => 'CH',
			'england' => 'EN', 'frankreich' => 'FR', 'italien' => 'IT',
			'spanien' => 'ES', 'belgien' => 'BE', 'niederlande' => 'NL',
			'polen' => 'PL', 'portugal' => 'PT', 'turkei' => 'TR',
			'schottland' => 'GB-SCT', 'scotland' => 'GB-SCT'
		);
		$nameKey = self::slug($countryName);
		if (isset($knownCodes[$nameKey])) {
			return $knownCodes[$nameKey];
		}
		$code = strtoupper(trim((string) $countryCode));
		return match ($code) { 'SCO'=>'GB-SCT', 'GB-ENG'=>'EN', default=>$code };
	}

	private static function slug($value) {
		$value = trim((string) $value);
		if (function_exists('iconv')) {
			$converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
			if ($converted !== false) {
				$value = $converted;
			}
		}
		$value = strtolower($value);
		$value = preg_replace('/[^a-z0-9]+/', '-', $value);
		return trim((string) $value, '-');
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = $db->connection->real_escape_string((string) $table);
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $res && $res->num_rows > 0;
		if ($res) {
			$res->free();
		}
		return $exists;
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$table = str_replace('`', '', (string) $table);
		$column = $db->connection->real_escape_string((string) $column);
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = $res && $res->num_rows > 0;
		if ($res) {
			$res->free();
		}
		return $exists;
	}
}
