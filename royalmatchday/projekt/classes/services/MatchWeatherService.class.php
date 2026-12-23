<?php
/******************************************************
 * Dynamisches Wetter: Jahreszeit nach Spieltag, Land, Konfiguration.
 * Live-Wechsel + Liveticker; Zustand auf spiel gespeichert.
 ******************************************************/

class MatchWeatherService {

	private static function _cfg($key, $default = '') {
		global $conf;
		return isset($conf[$key]) ? $conf[$key] : $default;
	}

	private static function _cfgInt($key, $default = 0) {
		return (int) self::_cfg($key, (string) (int) $default);
	}

	const PHASE_SUMMER = 'summer';
	const PHASE_AUTUMN = 'autumn';
	const PHASE_WINTER = 'winter';
	const PHASE_SPRING = 'spring';

	const TYPE_SUNNY = 'sunny';
	const TYPE_CLOUDY = 'cloudy';
	const TYPE_RAIN = 'rain';
	const TYPE_SNOW = 'snow';

	/**
	 * Standard-Spieltag → Jahreszeit (anpassbar via sim_weather_season_json).
	 */
	private static function _defaultSeasonBands() {
		return array(
			self::PHASE_SUMMER => array(array(1, 5), array(19, 22)),
			self::PHASE_AUTUMN => array(array(6, 10)),
			self::PHASE_WINTER => array(array(11, 13)),
			self::PHASE_SPRING => array(array(14, 18)),
		);
	}

	/**
	 * Aktive Spieltag→Jahreszeit-Zuordnung: Code-Standard oder Override aus $conf['sim_weather_season_json'].
	 *
	 * @return array<string, array<int, array{0:int,1:int}>>
	 */
	public static function getEffectiveSeasonBands() {
		$bands = self::_defaultSeasonBands();
		$json = (string) self::_cfg('sim_weather_season_json', '');
		if (strlen(trim($json)) > 2) {
			$dec = @json_decode(trim($json), true);
			if (is_array($dec)) {
				$bands = $dec;
			}
		}
		return $bands;
	}

	/**
	 * @return array<string, string> phase => "1-5, 19-22"
	 */
	public static function seasonBandsToInputStrings(array $bands) {
		$order = array(self::PHASE_SUMMER, self::PHASE_AUTUMN, self::PHASE_WINTER, self::PHASE_SPRING);
		$out = array();
		foreach ($order as $ph) {
			$parts = array();
			if (!empty($bands[$ph]) && is_array($bands[$ph])) {
				foreach ($bands[$ph] as $range) {
					if (is_array($range) && count($range) >= 2) {
						$parts[] = (int) $range[0] . '-' . (int) $range[1];
					}
				}
			}
			$out[$ph] = implode(', ', $parts);
		}
		return $out;
	}

	/**
	 * @param array<string, string> $inputs phase => Freitext "1-5, 19-22"
	 * @return array<string, array<int, array{0:int,1:int}>> Leere Felder → Standard-Band dieser Phase
	 */
	public static function mergeSeasonBandsFromInputs(array $inputs) {
		$defaults = self::_defaultSeasonBands();
		$order = array(self::PHASE_SUMMER, self::PHASE_AUTUMN, self::PHASE_WINTER, self::PHASE_SPRING);
		$merged = array();
		foreach ($order as $ph) {
			$str = isset($inputs[$ph]) ? trim((string) $inputs[$ph]) : '';
			$ranges = self::_parseMatchdayRangesString($str);
			$merged[$ph] = count($ranges) ? $ranges : (isset($defaults[$ph]) ? $defaults[$ph] : array());
		}
		return $merged;
	}

	/**
	 * @return array<int, array{0:int,1:int}>
	 */
	private static function _parseMatchdayRangesString($str) {
		$out = array();
		foreach (preg_split('/\s*,\s*/', trim((string) $str)) as $part) {
			if ($part === '') {
				continue;
			}
			if (!preg_match('/^(\d+)\s*-\s*(\d+)$/', $part, $m)) {
				continue;
			}
			$a = (int) $m[1];
			$b = (int) $m[2];
			if ($a < 1) {
				$a = 1;
			}
			if ($b < 1) {
				$b = 1;
			}
			if ($a > 99) {
				$a = 99;
			}
			if ($b > 99) {
				$b = 99;
			}
			if ($a > $b) {
				$t = $a;
				$a = $b;
				$b = $t;
			}
			$out[] = array($a, $b);
		}
		return $out;
	}

	public static function isEnabled() {
		return self::_cfgInt('sim_weather_enabled', 1) === 1;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `country_weather_config` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`country_key` varchar(64) NOT NULL,
			`season_phase` varchar(16) NOT NULL,
			`pct_clear` smallint(5) NOT NULL DEFAULT 25,
			`pct_cloudy` smallint(5) NOT NULL DEFAULT 25,
			`pct_rain` smallint(5) NOT NULL DEFAULT 25,
			`pct_snow` smallint(5) NOT NULL DEFAULT 25,
			`temp_min` smallint(5) NOT NULL DEFAULT 10,
			`temp_max` smallint(5) NOT NULL DEFAULT 20,
			`wind_min` smallint(5) NOT NULL DEFAULT 5,
			`wind_max` smallint(5) NOT NULL DEFAULT 20,
			`enabled` tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_country_phase` (`country_key`,`season_phase`),
			KEY `idx_country` (`country_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::_ensureSpielWeatherColumns($db);
		if (class_exists('CompetitionContextService')) {
			CompetitionContextService::ensureSpielTextContextColumns($db);
		}
		self::_ensureTickerMessages($db);
		if (!self::_hasCountryRows($db)) {
			self::installDefaultCountryProfiles($db);
		}
	}

	private static function _hasCountryRows(DbConnection $db) {
		$r = @$db->connection->query('SELECT COUNT(*) AS c FROM country_weather_config');
		if (!$r) {
			return true;
		}
		$row = $r->fetch_array();
		$r->free();
		return $row && (int) $row['c'] > 0;
	}

	private static function _ensureSpielWeatherColumns(DbConnection $db) {
		if (!$db->connection) {
			return;
		}
		$need = array(
			'weather_type' => "ALTER TABLE `spiel` ADD COLUMN `weather_type` varchar(16) NOT NULL DEFAULT 'sunny'",
			'weather_temp' => "ALTER TABLE `spiel` ADD COLUMN `weather_temp` smallint(5) NOT NULL DEFAULT 20",
			'weather_wind' => "ALTER TABLE `spiel` ADD COLUMN `weather_wind` smallint(5) NOT NULL DEFAULT 10",
			'weather_season' => "ALTER TABLE `spiel` ADD COLUMN `weather_season` varchar(16) NOT NULL DEFAULT 'summer'",
			'weather_live_done' => "ALTER TABLE `spiel` ADD COLUMN `weather_live_done` tinyint(1) NOT NULL DEFAULT 0",
		);
		foreach ($need as $col => $ddl) {
			$esc = mysqli_real_escape_string($db->connection, $col);
			$chk = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE '" . $esc . "'");
			if ($chk && $chk->num_rows > 0) {
				if ($chk) {
					$chk->free();
				}
				continue;
			}
			if ($chk) {
				$chk->free();
			}
			@$db->connection->query($ddl);
		}
	}

	private static function _ensureTickerMessages(DbConnection $db) {
		$msgs = array(
			'Wetter auf dem Platz: sonnig und {temp}°C, Wind {wind} km/h.',
			'Bewölkter Himmel heute — {temp}°C, Wind {wind} km/h.',
			'Es regnet — schwierige Bedingungen für beide Teams!',
			'Schneefall! Das Spiel wird unberechenbar.',
			'Es beginnt stärker zu regnen — die Bedingungen werden schwerer!',
			'Der Regen lässt etwas nach.',
			'Starker Wind beeinflusst die langen Bälle.',
			'Die Hitze setzt den Spielern zu — hohe Temperaturen.',
			'Es beginnt leicht zu regnen.',
		);
		$existing = array();
		try {
			$ex = $db->querySelect('nachricht', 'spiel_text', "aktion = 'Wetter'", array(), 300);
			while ($ex && ($x = $ex->fetch_array())) {
				$existing[trim((string) ($x['nachricht'] ?? ''))] = true;
			}
			if ($ex) $ex->free();
		} catch (Exception $e) {
			$existing = array();
		}
		foreach ($msgs as $m) {
			$txt = trim((string) $m);
			if ($txt !== '' && isset($existing[$txt])) {
				continue;
			}
			$ins = array('aktion' => 'Wetter', 'nachricht' => $m);
			try {
				$db->queryInsert($ins, 'spiel_text');
			} catch (Exception $e) {
			}
		}
	}

	/**
	 * @return string summer|autumn|winter|spring
	 */
	public static function getSeasonPhaseForMatchday($matchday) {
		$matchday = (int) $matchday;
		if ($matchday < 1) {
			$matchday = 1;
		}
		$bands = self::getEffectiveSeasonBands();
		foreach ($bands as $phase => $ranges) {
			if (!is_array($ranges)) {
				continue;
			}
			foreach ($ranges as $range) {
				if (!is_array($range) || count($range) < 2) {
					continue;
				}
				$a = (int) $range[0];
				$b = (int) $range[1];
				if ($matchday >= $a && $matchday <= $b) {
					return (string) $phase;
				}
			}
		}
		return self::PHASE_SUMMER;
	}

	/**
	 * @param DbConnection $db
	 * @param int $ligaId Von Spiel oder Heimverein
	 * @return string
	 */
	public static function resolveCountryKey(DbConnection $db, $ligaId) {
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return 'Default';
		}
		$res = $db->querySelect('land', 'liga', 'id = %d', $ligaId, 1);
		$row = $res->fetch_array();
		$res->free();
		$land = ($row && isset($row['land'])) ? trim((string) $row['land']) : '';
		return strlen($land) ? $land : 'Default';
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function loadConfigRow(DbConnection $db, $countryKey, $seasonPhase) {
		self::ensureSchema($db);
		$countryKey = trim((string) $countryKey);
		$seasonPhase = trim((string) $seasonPhase);
		if (!strlen($countryKey)) {
			$countryKey = 'Default';
		}
		$res = $db->querySelect('*', 'country_weather_config',
			'country_key = \'%s\' AND season_phase = \'%s\' AND enabled = 1', array($countryKey, $seasonPhase), 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row && $countryKey !== 'Default') {
			return self::loadConfigRow($db, 'Default', $seasonPhase);
		}
		return $row ? $row : null;
	}

	/**
	 * Produces the effective weather lottery for the engine and the preview.
	 *
	 * Older installations already have country profiles in the database, often
	 * with 30–40% rain.  Re-seeding those rows would overwrite an admin's work,
	 * so the calibration is a non-destructive layer: excessive rain is capped
	 * and its remainder is assigned proportionally to clear/cloudy conditions.
	 */
	private static function _effectiveProbabilities(array $row) {
		$p = array(
			self::TYPE_SUNNY => max(0, (int) ($row['pct_clear'] ?? 0)),
			self::TYPE_CLOUDY => max(0, (int) ($row['pct_cloudy'] ?? 0)),
			self::TYPE_RAIN => max(0, (int) ($row['pct_rain'] ?? 0)),
			self::TYPE_SNOW => max(0, (int) ($row['pct_snow'] ?? 0)),
		);
		$sum = array_sum($p);
		if ($sum < 1) {
			return array(self::TYPE_SUNNY => 100, self::TYPE_CLOUDY => 0, self::TYPE_RAIN => 0, self::TYPE_SNOW => 0);
		}
		foreach ($p as $key => $value) {
			$p[$key] = (int) round(100 * $value / $sum);
		}

		$rainCap = self::_cfgInt('sim_weather_rain_cap_pct', 18);
		if ($rainCap > 0 && $p[self::TYPE_RAIN] > $rainCap) {
			$remainder = $p[self::TYPE_RAIN] - $rainCap;
			$p[self::TYPE_RAIN] = $rainCap;
			$fairShare = $p[self::TYPE_SUNNY] + $p[self::TYPE_CLOUDY];
			if ($fairShare > 0) {
				$sunnyShare = (int) round($remainder * $p[self::TYPE_SUNNY] / $fairShare);
				$p[self::TYPE_SUNNY] += $sunnyShare;
				$p[self::TYPE_CLOUDY] += $remainder - $sunnyShare;
			} else {
				$p[self::TYPE_CLOUDY] += $remainder;
			}
		}
		$delta = 100 - array_sum($p);
		if ($delta !== 0) {
			$p[self::TYPE_CLOUDY] = max(0, $p[self::TYPE_CLOUDY] + $delta);
		}
		return $p;
	}

	/**
	 * @param array $row country_weather_config
	 * @return array type,temp,wind
	 */
	/**
	 * Wahrscheinlichkeiten aus country_weather_config (Vorschau / Prognose, kein garantiertes Ergebnis).
	 * Für Begegnungen ohne Ligaspieltag kann die Vorschau den Anstoßtermin als Saisonbezug verwenden.
	 *
	 * @return array<string,mixed>|null keys: probabilities (sunny|cloudy|rain|snow => int %), primary_type, primary_pct, phase, wind_min, wind_max, temp_min, temp_max
	 */
	public static function getPreviewForecast(DbConnection $db, $ligaId, $matchday, int $kickoff = 0) {
		if (!self::isEnabled()) {
			return NULL;
		}
		self::ensureSchema($db);
		$country = self::resolveCountryKey($db, (int) $ligaId);
		$phase = self::getSeasonPhaseForMatchday($matchday);
		if ($kickoff > 0) {
			$month = (int) date('n', $kickoff);
			if (in_array(strtolower($country), ['brasilien', 'brazil', 'argentinien', 'argentina'], true)) {
				$month = ($month + 5) % 12 + 1;
			}
			$phase = match (true) {
				$month <= 2 || $month === 12 => self::PHASE_WINTER,
				$month <= 5 => self::PHASE_SPRING,
				$month <= 8 => self::PHASE_SUMMER,
				default => self::PHASE_AUTUMN,
			};
		}
		$row = self::loadConfigRow($db, $country, $phase);
		if (!$row || !is_array($row)) {
			return NULL;
		}
		$norm = self::_effectiveProbabilities($row);
		arsort($norm);
		$primary = (string) key($norm);
		$primaryPct = (int) $norm[$primary];
		return array(
			'probabilities' => $norm,
			'primary_type' => $primary,
			'primary_pct' => $primaryPct,
			'phase' => $phase,
			'wind_min' => (int) $row['wind_min'],
			'wind_max' => (int) $row['wind_max'],
			'temp_min' => (int) $row['temp_min'],
			'temp_max' => (int) $row['temp_max'],
		);
	}

	public static function rollWeatherFromConfig(array $row) {
		$p = self::_effectiveProbabilities($row);
		$type = SimulationHelper::selectItemFromProbabilities($p);
		$tmin = (int) $row['temp_min'];
		$tmax = (int) $row['temp_max'];
		if ($tmax < $tmin) {
			$x = $tmin;
			$tmin = $tmax;
			$tmax = $x;
		}
		$temp = ($tmin === $tmax) ? $tmin : mt_rand($tmin, $tmax);
		$wmin = (int) $row['wind_min'];
		$wmax = (int) $row['wind_max'];
		if ($wmax < $wmin) {
			$x = $wmin;
			$wmin = $wmax;
			$wmax = $x;
		}
		$wind = ($wmin === $wmax) ? $wmin : mt_rand($wmin, $wmax);
		return array('type' => $type, 'temp' => $temp, 'wind' => $wind);
	}

	public static function assignToMatch(SimulationMatch $match, $type, $temp, $wind, $seasonPhase, $liveDone = 0) {
		$match->weatherType = (string) $type;
		$match->weatherTempC = (int) $temp;
		$match->weatherWindKmh = (int) $wind;
		$match->weatherSeasonPhase = (string) $seasonPhase;
		$match->weatherLiveEventDone = (int) $liveDone;
	}

	public static function bootstrapNewMatch(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match, array $matchinfo) {
		if (!self::isEnabled()) {
			self::assignToMatch($match, self::TYPE_SUNNY, 20, 10, self::PHASE_SUMMER, 0);
			return;
		}
		self::ensureSchema($db);
        self::attachCampusPitch($db,$match);
		$md = isset($matchinfo['match_spieltag']) ? (int) $matchinfo['match_spieltag'] : 0;
		$phase = self::getSeasonPhaseForMatchday($md);
		$ligaForLand = isset($matchinfo['match_league_id']) ? (int) $matchinfo['match_league_id'] : 0;
		$country = self::resolveCountryKey($db, $ligaForLand);
		$row = self::loadConfigRow($db, $country, $phase);
		if (!$row) {
			self::assignToMatch($match, self::TYPE_CLOUDY, 15, 15, $phase, 0);
			return;
		}
		$w = self::rollWeatherFromConfig($row);
		self::assignToMatch($match, $w['type'], $w['temp'], $w['wind'], $phase, 0);
	}

	public static function restoreOnMatch(SimulationMatch $match, array $matchinfo) {
		$t = isset($matchinfo['weather_type']) ? (string) $matchinfo['weather_type'] : self::TYPE_SUNNY;
		if (!strlen($t)) {
			$t = self::TYPE_SUNNY;
		}
		$match->weatherType = $t;
		$match->weatherTempC = isset($matchinfo['weather_temp']) ? (int) $matchinfo['weather_temp'] : 20;
		$match->weatherWindKmh = isset($matchinfo['weather_wind']) ? (int) $matchinfo['weather_wind'] : 10;
		$match->weatherSeasonPhase = isset($matchinfo['weather_season']) ? (string) $matchinfo['weather_season'] : self::PHASE_SUMMER;
		$match->weatherLiveEventDone = isset($matchinfo['weather_live_done']) ? (int) $matchinfo['weather_live_done'] : 0;
	}

	public static function attachCampusPitch(DbConnection $db,SimulationMatch $match): void {
        if (!empty($match->isAtForeignStadium) || !empty($match->homeTeam->isNationalTeam) || !empty($match->homeTeam->isYouthTeam)) return;
        $match->campusFrostProtection=CampusCenterEffects::rated($db,(int)$match->homeTeam->id,'frost',0.35);
    }

	public static function persistColumns(SimulationMatch $match) {
		return array(
			'weather_type' => (string) $match->weatherType,
			'weather_temp' => (string) (int) $match->weatherTempC,
			'weather_wind' => (string) (int) $match->weatherWindKmh,
			'weather_season' => (string) $match->weatherSeasonPhase,
			'weather_live_done' => (string) ((int) $match->weatherLiveEventDone),
		);
	}

	/**
	 * Pro Simulations-Minute: Hitze-Fatigue + optional Live-Wetter + Ticker.
	 */
	public static function onSimulatedMinute(DbConnection $db, WebSoccer $websoccer, SimulationMatch $match) {
		if (!self::isEnabled()) {
			return;
		}
		if ($match->isCompleted) {
			return;
		}
		MatchWeatherImpact::applyMinuteFatigue($match);
		self::_maybeLiveWeatherShift($db, $match);
	}

	private static function _maybeLiveWeatherShift(DbConnection $db, SimulationMatch $match) {
		$stage = (int) $match->weatherLiveEventDone; // 0 = none, 1 = rain started (light), 2 = escalated/finished
		if ($stage >= 2) return;
		if ($match->minute < 15 || $match->minute > 85) {
			return;
		}
		// A per-minute roll made an 18% setting almost guarantee rain in every
		// match.  Weather can now change at two clear match checkpoints only.
		if (!in_array((int) $match->minute, array(30, 60), true)) {
			return;
		}
		$pTrigger = (int) getConfig('sim_weather_live_chance', 8);
		if ($pTrigger <= 0) {
			return;
		}
		if ($pTrigger > 25) {
			$pTrigger = 25;
		}
		if (SimulationHelper::getMagicNumber(1, 100) > $pTrigger) {
			return;
		}
		$cur = (string) $match->weatherType;
		if ($cur === self::TYPE_SNOW) {
			if (SimulationHelper::getMagicNumber(1, 100) > 15) {
				return;
			}
		}
		$new = $cur;

		// Escalation logic:
		// - If it starts raining from sun/clouds, narrate light rain first (stage 1).
		// - If it already rains and stage 0/1, it may intensify once (stage 2).
		// - Rain -> cloudy still possible (stage 2).
		if ($cur === self::TYPE_CLOUDY || $cur === self::TYPE_SUNNY) {
			$new = (SimulationHelper::getMagicNumber(1, 100) <= 70) ? self::TYPE_RAIN : self::TYPE_CLOUDY;
			if ($new === self::TYPE_RAIN) {
				$match->weatherType = $new;
				$match->weatherLiveEventDone = 1;
				self::_insertTicker($db, $match, 8); // light rain starts
				return;
			}
			return;
		}

		if ($cur === self::TYPE_RAIN) {
			// If rain already ongoing, we either ease off or intensify once.
			$roll = SimulationHelper::getMagicNumber(1, 100);
			if ($roll <= 45) {
				// Ease off to cloudy.
				$match->weatherType = self::TYPE_CLOUDY;
				$match->weatherLiveEventDone = 2;
				self::_insertTicker($db, $match, 5);
				return;
			}
			// Intensify (only once).
			if ($stage < 2) {
				$match->weatherLiveEventDone = 2;
				self::_insertTicker($db, $match, 4);
			}
			return;
		}
	}

	/**
	 * @param int $messageIndex 0-basiert in unserer Seed-Reihenfolge — wir wählen passende Text-ID aus DB.
	 */
	private static function _insertTicker(DbConnection $db, SimulationMatch $match, $variantIndex = null) {
		TickerV2Output::decision($db,$match,'weather',$match->homeTeam,array(),'weather',
			array('weather_type'=>(string)$match->weatherType,'weather_temperature'=>(int)$match->weatherTempC,
				'weather_wind'=>(int)$match->weatherWindKmh,'weather_notice'=>$variantIndex));
	}

	/** Liveticker: Wind / Hitze / Schnee (einmalig je Ereignis möglich) */
	public static function maybeTickerAmbient(DbConnection $db, SimulationMatch $match) {
		if (!self::isEnabled()) {
			return;
		}
		if ($match->minute !== 12 && $match->minute !== 55) {
			return;
		}
		$w = (int) $match->weatherWindKmh;
		if ($match->minute === 12 && $w >= 28 && SimulationHelper::getMagicNumber(1, 100) <= 40) {
			self::_insertTicker($db, $match, 6);
		}
		$t = (int) $match->weatherTempC;
		if ($match->minute === 55 && $match->weatherType === self::TYPE_SUNNY && $t >= 30 && SimulationHelper::getMagicNumber(1, 100) <= 35) {
			self::_insertTicker($db, $match, 7);
		}
	}

	public static function announceKickoffWeather(DbConnection $db, SimulationMatch $match) {
		if (!self::isEnabled()) {
			return;
		}
		$idx = 0;
		switch ($match->weatherType) {
			case self::TYPE_CLOUDY:
				$idx = 1;
				break;
			case self::TYPE_RAIN:
				$idx = 2;
				break;
			case self::TYPE_SNOW:
				$idx = 3;
				break;
			default:
				$idx = 0;
		}
		self::_insertTicker($db, $match, $idx);
	}

	public static function installDefaultCountryProfiles(DbConnection $db) {
		$pack = self::_defaultDataPack();
		foreach ($pack as $country => $seasons) {
			foreach ($seasons as $phase => $cfg) {
				$row = array(
					'country_key' => $country,
					'season_phase' => $phase,
					'pct_clear' => (string) (int) $cfg[0],
					'pct_cloudy' => (string) (int) $cfg[1],
					'pct_rain' => (string) (int) $cfg[2],
					'pct_snow' => (string) (int) $cfg[3],
					'temp_min' => (string) (int) $cfg[4],
					'temp_max' => (string) (int) $cfg[5],
					'wind_min' => (string) (int) $cfg[6],
					'wind_max' => (string) (int) $cfg[7],
					'enabled' => '1',
				);
				try {
					$db->queryInsert($row, 'country_weather_config');
				} catch (Exception $e) {
				}
			}
		}
	}

	/**
	 * @return array country => phase => [clear,cloud,rain,snow,tmin,tmax,wmin,wmax]
	 */
	private static function _defaultDataPack() {
		return array(
			'Deutschland' => array(
				self::PHASE_SUMMER => array(35, 30, 30, 5, 18, 30, 5, 20),
				self::PHASE_AUTUMN => array(20, 40, 35, 5, 8, 18, 10, 25),
				self::PHASE_WINTER => array(15, 30, 30, 25, -5, 8, 10, 30),
				self::PHASE_SPRING => array(25, 35, 35, 5, 8, 20, 5, 20),
			),
			'England' => array(
				self::PHASE_SUMMER => array(25, 35, 35, 5, 15, 25, 10, 30),
				self::PHASE_AUTUMN => array(15, 45, 35, 5, 10, 18, 15, 35),
				self::PHASE_WINTER => array(10, 40, 35, 15, 2, 10, 20, 40),
				self::PHASE_SPRING => array(20, 40, 35, 5, 8, 18, 10, 30),
			),
			'Frankreich' => array(
				self::PHASE_SUMMER => array(45, 25, 25, 5, 18, 32, 5, 20),
				self::PHASE_AUTUMN => array(25, 35, 35, 5, 10, 20, 10, 25),
				self::PHASE_WINTER => array(20, 30, 30, 20, 0, 10, 10, 25),
				self::PHASE_SPRING => array(30, 30, 35, 5, 10, 22, 5, 20),
			),
			'Italien' => array(
				self::PHASE_SUMMER => array(60, 20, 15, 5, 22, 38, 5, 20),
				self::PHASE_AUTUMN => array(35, 30, 30, 5, 12, 25, 5, 20),
				self::PHASE_WINTER => array(30, 30, 25, 15, 0, 12, 5, 20),
				self::PHASE_SPRING => array(40, 25, 30, 5, 12, 25, 5, 20),
			),
			'Niederlande' => array(
				self::PHASE_SUMMER => array(30, 35, 30, 5, 15, 25, 15, 30),
				self::PHASE_AUTUMN => array(20, 40, 35, 5, 8, 18, 20, 35),
				self::PHASE_WINTER => array(15, 35, 30, 20, -2, 8, 20, 40),
				self::PHASE_SPRING => array(25, 35, 35, 5, 8, 18, 15, 30),
			),
			'Turkey' => array(
				self::PHASE_SUMMER => array(65, 20, 10, 5, 25, 40, 5, 20),
				self::PHASE_AUTUMN => array(40, 25, 30, 5, 15, 28, 5, 20),
				self::PHASE_WINTER => array(35, 25, 25, 15, 0, 12, 5, 20),
				self::PHASE_SPRING => array(45, 25, 25, 5, 15, 28, 5, 20),
			),
			'Türkei' => array(
				self::PHASE_SUMMER => array(65, 20, 10, 5, 25, 40, 5, 20),
				self::PHASE_AUTUMN => array(40, 25, 30, 5, 15, 28, 5, 20),
				self::PHASE_WINTER => array(35, 25, 25, 15, 0, 12, 5, 20),
				self::PHASE_SPRING => array(45, 25, 25, 5, 15, 28, 5, 20),
			),
			'Spanien' => array(
				self::PHASE_SUMMER => array(75, 15, 5, 5, 25, 40, 5, 20),
				self::PHASE_AUTUMN => array(50, 25, 20, 5, 18, 30, 5, 20),
				self::PHASE_WINTER => array(45, 25, 20, 10, 5, 18, 5, 20),
				self::PHASE_SPRING => array(55, 20, 20, 5, 15, 28, 5, 20),
			),
			'Portugal' => array(
				self::PHASE_SUMMER => array(70, 15, 10, 5, 20, 35, 10, 25),
				self::PHASE_AUTUMN => array(45, 25, 25, 5, 15, 25, 10, 25),
				self::PHASE_WINTER => array(40, 25, 25, 10, 5, 15, 10, 25),
				self::PHASE_SPRING => array(50, 25, 20, 5, 15, 25, 10, 25),
			),
			'Brasilien' => array(
				self::PHASE_SUMMER => array(30, 25, 40, 5, 25, 35, 5, 20),
				self::PHASE_AUTUMN => array(35, 25, 35, 5, 22, 30, 5, 20),
				self::PHASE_WINTER => array(40, 25, 30, 5, 18, 28, 5, 20),
				self::PHASE_SPRING => array(35, 25, 35, 5, 22, 32, 5, 20),
			),
			'Argentinien' => array(
				self::PHASE_SUMMER => array(45, 25, 25, 5, 22, 35, 10, 25),
				self::PHASE_AUTUMN => array(30, 30, 30, 10, 10, 22, 10, 25),
				self::PHASE_WINTER => array(25, 25, 25, 25, -2, 12, 10, 30),
				self::PHASE_SPRING => array(35, 25, 30, 10, 12, 25, 10, 25),
			),
			'USA' => array(
				self::PHASE_SUMMER => array(50, 20, 25, 5, 20, 38, 5, 25),
				self::PHASE_AUTUMN => array(35, 25, 30, 10, 10, 25, 10, 30),
				self::PHASE_WINTER => array(25, 25, 25, 25, -5, 10, 10, 35),
				self::PHASE_SPRING => array(40, 25, 30, 5, 12, 25, 10, 25),
			),
			'Saudi Arabien' => array(
				self::PHASE_SUMMER => array(85, 10, 3, 2, 30, 45, 5, 25),
				self::PHASE_AUTUMN => array(70, 15, 10, 5, 25, 35, 5, 25),
				self::PHASE_WINTER => array(60, 20, 15, 5, 10, 25, 5, 25),
				self::PHASE_SPRING => array(75, 15, 8, 2, 20, 35, 5, 25),
			),
			'Default' => array(
				self::PHASE_SUMMER => array(40, 30, 25, 5, 18, 28, 5, 22),
				self::PHASE_AUTUMN => array(25, 35, 35, 5, 10, 20, 10, 28),
				self::PHASE_WINTER => array(20, 35, 30, 15, 0, 10, 12, 32),
				self::PHASE_SPRING => array(30, 30, 35, 5, 10, 22, 8, 24),
			),
		);
	}
}
