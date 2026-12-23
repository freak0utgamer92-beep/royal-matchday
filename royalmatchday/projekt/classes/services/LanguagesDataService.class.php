<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 ******************************************************/

/**
 * Data service for player language skills and language barrier effects.
 *
 * MVP scope:
 * - Store: mother language + up to 2 foreign languages + levels
 * - Initial backfill for existing players when viewed
 * - Match penalty based on whether a player can understand the league language
 * - Dolmetscher (translator) staff reduces the penalty
 */
class LanguagesDataService {

	// ISO-ish language codes used in this MVP.
	public static $LANG_DE = 'de';
	public static $LANG_EN = 'en';
	public static $LANG_JA = 'ja';
	public static $LANG_NL = 'nl';
	public static $LANG_ES = 'es';
	public static $LANG_FR = 'fr';
	public static $LANG_IT = 'it';
	public static $LANG_PT = 'pt';
	public static $LANG_TR = 'tr';
	public static $LANG_AR = 'ar';
	public static $LANG_RU = 'ru';
	public static $LANG_PL = 'pl';
	public static $LANG_SV = 'sv';
	public static $LANG_DA = 'da';
	public static $LANG_NO = 'no';
	public static $LANG_FI = 'fi';
	public static $LANG_CS = 'cs';
	public static $LANG_SK = 'sk';
	public static $LANG_HU = 'hu';
	public static $LANG_RO = 'ro';
	public static $LANG_BG = 'bg';
	public static $LANG_SR = 'sr';
	public static $LANG_HR = 'hr';
	public static $LANG_SL = 'sl';
	public static $LANG_EL = 'el';
	public static $LANG_UK = 'uk';
	public static $LANG_ZH = 'zh';
	public static $LANG_KO = 'ko';

	/**
	 * Some DB code stores last_team_change_date as YYYYMMDD instead of unix timestamp.
	 * Normalize to unix timestamp to make "years in country" computations consistent.
	 */
	private static function normalizeMaybeDayKeyToTimestamp($value) {
		$v = (int) $value;
		if ($v <= 0) {
			return 0;
		}
		// Looks like YYYYMMDD (e.g. 20240701)
		if ($v >= 19000101 && $v <= 21991231) {
			$s = (string) $v;
			if (strlen($s) === 8) {
				$y = (int) substr($s, 0, 4);
				$m = (int) substr($s, 4, 2);
				$d = (int) substr($s, 6, 2);
				$ts = @mktime(0, 0, 0, $m, $d, $y);
				return $ts ? (int) $ts : 0;
			}
		}
		// Otherwise assume it already is unix timestamp.
		return $v;
	}

	/**
	 * Normalizes country/nationality labels to a stable lookup key.
	 */
	private static function normalizeCountryKey($value) {
		$s = trim((string) $value);
		if (!strlen($s)) {
			return '';
		}
		$s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
		// normalize quotes/apostrophes and accents that commonly appear in country names
		$s = str_replace(array('’', '´', '`', '‘'), '\'', $s);
		$s = str_replace(array('ä','ö','ü','ß'), array('ae','oe','ue','ss'), $s);
		// remove punctuation
		$s = preg_replace('/[\.,"“”\(\)\[\]\{\}\-]/u', ' ', $s);
		$s = preg_replace('/\s+/u', ' ', $s);
		return trim($s);
	}

	/**
	 * Safe config getter: getConfig() throws if key is missing.
	 */
	public static function getConfigOrDefault($key, $default) {
		try {
			$v = getConfig($key);
			if ($v === null) {
				return $default;
			}
			if (is_string($v) && !strlen(trim($v))) {
				return $default;
			}
			return $v;
		} catch (Exception $e) {
			return $default;
		}
	}

	public static function getConfigOrDefaultInt($key, $default) {
		return (int) self::getConfigOrDefault($key, $default);
	}

	/**
	 * Deterministic pseudo-random [0..1) for stable language skills per player.
	 */
	private static function rng01($seed, $salt) {
		$seed = (string) $seed;
		$salt = (string) $salt;
		$h = crc32($seed . '|' . $salt);
		// crc32 returns signed on some PHP builds; normalize.
		$h = (int) $h;
		if ($h < 0) {
			$h = $h * -1;
		}
		return ($h % 1000000) / 1000000.0;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		if (!$db || !(string) $table || !(string) $column) {
			return false;
		}
		$table = (string) $table;
		$column = (string) $column;
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	/**
	 * Ensures language columns exist in `spieler`.
	 */
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		// Ensure we only call this when the game has the player table.
		if (!self::_hasColumn($db, 'spieler', 'id') && !self::_hasColumn($db, 'spieler', 'verein_id')) {
			return;
		}

		$add = function ($column, $ddl) use ($db) {
			if (!self::_hasColumn($db, 'spieler', $column)) {
				@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `" . $column . "` " . $ddl);
			}
		};

		$add('language_mother', "VARCHAR(10) NOT NULL DEFAULT ''");
		$add('language_foreign1', "VARCHAR(10) NOT NULL DEFAULT ''");
		$add('language_foreign1_level', "TINYINT(3) NOT NULL DEFAULT 0");
		$add('language_foreign2', "VARCHAR(10) NOT NULL DEFAULT ''");
		$add('language_foreign2_level', "TINYINT(3) NOT NULL DEFAULT 0");
		$add('language_foreign3', "VARCHAR(10) NOT NULL DEFAULT ''");
		$add('language_foreign3_level', "TINYINT(3) NOT NULL DEFAULT 0");
		$add('language_foreign4', "VARCHAR(10) NOT NULL DEFAULT ''");
		$add('language_foreign4_level', "TINYINT(3) NOT NULL DEFAULT 0");
		$add('language_foreign5', "VARCHAR(10) NOT NULL DEFAULT ''");
		$add('language_foreign5_level', "TINYINT(3) NOT NULL DEFAULT 0");

		// Language course (added now, even if MVP UI comes next).
		$add('language_course_slot', "TINYINT(3) NOT NULL DEFAULT 0"); // 1 or 2
		$add('language_course_target_level', "TINYINT(3) NOT NULL DEFAULT 0"); // next target stage
		$add('language_course_weeks_remaining', "INT(11) NOT NULL DEFAULT 0");
		$add('language_course_weeks_total', "INT(11) NOT NULL DEFAULT 0"); // initial total weeks for progress UI
		$add('language_course_last_week', "INT(11) NOT NULL DEFAULT 0");

		// Add same schema for youth players (MVP for courses in youth team UI).
		if (self::_hasColumn($db, 'youthplayer', 'id')) {
			$addYouth = function ($column, $ddl) use ($db) {
				if (!self::_hasColumn($db, 'youthplayer', $column)) {
					@$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `" . $column . "` " . $ddl);
				}
			};

			$addYouth('language_mother', "VARCHAR(10) NOT NULL DEFAULT ''");
			$addYouth('language_foreign1', "VARCHAR(10) NOT NULL DEFAULT ''");
			$addYouth('language_foreign1_level', "TINYINT(3) NOT NULL DEFAULT 0");
			$addYouth('language_foreign2', "VARCHAR(10) NOT NULL DEFAULT ''");
			$addYouth('language_foreign2_level', "TINYINT(3) NOT NULL DEFAULT 0");
			$addYouth('language_foreign3', "VARCHAR(10) NOT NULL DEFAULT ''");
			$addYouth('language_foreign3_level', "TINYINT(3) NOT NULL DEFAULT 0");
			$addYouth('language_foreign4', "VARCHAR(10) NOT NULL DEFAULT ''");
			$addYouth('language_foreign4_level', "TINYINT(3) NOT NULL DEFAULT 0");
			$addYouth('language_foreign5', "VARCHAR(10) NOT NULL DEFAULT ''");
			$addYouth('language_foreign5_level', "TINYINT(3) NOT NULL DEFAULT 0");

			$addYouth('language_course_slot', "TINYINT(3) NOT NULL DEFAULT 0");
			$addYouth('language_course_target_level', "TINYINT(3) NOT NULL DEFAULT 0");
			$addYouth('language_course_weeks_remaining', "INT(11) NOT NULL DEFAULT 0");
			$addYouth('language_course_weeks_total', "INT(11) NOT NULL DEFAULT 0");
			$addYouth('language_course_last_week', "INT(11) NOT NULL DEFAULT 0");
		}
	}

	/**
	 * Configured duration for a single learning step (0->1, 1->2, 2->3).
	 */
	public static function getCourseWeeksForStepFromLevel($fromLevel) {
		$fromLevel = (int) $fromLevel;
		if ($fromLevel <= 0) {
			return max(1, self::getConfigOrDefaultInt('language_course_weeks_0_to_1', 12));
		}
		if ($fromLevel === 1) {
			return max(1, self::getConfigOrDefaultInt('language_course_weeks_1_to_2', 16));
		}
		// 2->3
		return max(1, self::getConfigOrDefaultInt('language_course_weeks_2_to_3', 4));
	}

	public static function weeksToMonthsCeil($weeks) {
		$weeks = (int) $weeks;
		if ($weeks <= 0) {
			return 0;
		}
		return (int) ceil($weeks / 4.0);
	}

	/**
	 * Normalizes a nationality/country string into a language code.
	 *
	 * Note: MVP uses heuristics because existing DB data may store either ISO codes
	 * (e.g. DE, BR) or full nation labels (e.g. Germany, Brasil).
	 */
	public static function normalizeNationToLanguageCode($nation) {
		$n = trim((string) $nation);
		if (!strlen($n)) {
			return self::$LANG_EN;
		}

		$u = strtoupper($n);
		// Common ISO codes already stored.
		$mapIso = array(
			'DE' => self::$LANG_DE,
			'AT' => self::$LANG_DE,
			'CH' => self::$LANG_DE,
			'JP' => self::$LANG_JA,
			'JPN' => self::$LANG_JA,
			'NL' => self::$LANG_NL,
			'NLD' => self::$LANG_NL,
			'BR' => self::$LANG_PT,
			'PT' => self::$LANG_PT,
			'TR' => self::$LANG_TR,
			'ES' => self::$LANG_ES,
			'FR' => self::$LANG_FR,
			'IT' => self::$LANG_IT,
			'EN' => self::$LANG_EN,
			'GB' => self::$LANG_EN,
			'CA' => self::$LANG_EN,
			'CAN' => self::$LANG_EN,
			'US' => self::$LANG_EN,
			'USA' => self::$LANG_EN,
			'AU' => self::$LANG_EN,
			'AUS' => self::$LANG_EN,
			'NZ' => self::$LANG_EN,
			'NZL' => self::$LANG_EN,
			'IE' => self::$LANG_EN,
			'IRL' => self::$LANG_EN,

			'RU' => self::$LANG_RU,
			'RUS' => self::$LANG_RU,
			'UA' => self::$LANG_UK,
			'UKR' => self::$LANG_UK,
			'PL' => self::$LANG_PL,
			'POL' => self::$LANG_PL,

			'SE' => self::$LANG_SV,
			'SWE' => self::$LANG_SV,
			'DK' => self::$LANG_DA,
			'DNK' => self::$LANG_DA,
			'NO' => self::$LANG_NO,
			'NOR' => self::$LANG_NO,
			'FI' => self::$LANG_FI,
			'FIN' => self::$LANG_FI,

			'CZ' => self::$LANG_CS,
			'CZE' => self::$LANG_CS,
			'CS' => self::$LANG_CS,
			'SK' => self::$LANG_SK,
			'SVK' => self::$LANG_SK,
			'HU' => self::$LANG_HU,
			'HUN' => self::$LANG_HU,
			'RO' => self::$LANG_RO,
			'ROU' => self::$LANG_RO,
			'ROM' => self::$LANG_RO,
			'BG' => self::$LANG_BG,
			'BGR' => self::$LANG_BG,
			'RS' => self::$LANG_SR,
			'SRB' => self::$LANG_SR,
			'HR' => self::$LANG_HR,
			'HRV' => self::$LANG_HR,
			'SI' => self::$LANG_SL,
			'SVN' => self::$LANG_SL,

			'GR' => self::$LANG_EL,
			'GRC' => self::$LANG_EL,
			'EL' => self::$LANG_EL,

			'CN' => self::$LANG_ZH,
			'CHN' => self::$LANG_ZH,
			'KR' => self::$LANG_KO,
			'KOR' => self::$LANG_KO,
		);
		if (isset($mapIso[$u])) {
			return $mapIso[$u];
		}

		// Exact country -> language mapping (per user spec).
		$key = self::normalizeCountryKey($n);
		$exact = array(
			// Europe
			'albanien' => 'sq',
			'andorra' => 'ca',
			'belgien' => 'nl',
			'bosnien und herzegowina' => 'bs',
			'bulgarien' => 'bg',
			'daenemark' => 'da',
			'deutschland' => 'de',
			'estland' => 'et',
			'finnland' => 'fi',
			'frankreich' => 'fr',
			'griechenland' => 'el',
			'irland' => 'en',
			'island' => 'is',
			'italien' => 'it',
			'kosovo' => 'sq',
			'kroatien' => 'hr',
			'lettland' => 'lv',
			'liechtenstein' => 'de',
			'litauen' => 'lt',
			'luxemburg' => 'lb',
			'malta' => 'mt',
			'moldau' => 'ro',
			'monaco' => 'fr',
			'montenegro' => 'cnr',
			'niederlande' => 'nl',
			'nordmazedonien' => 'mk',
			'norwegen' => 'no',
			'oesterreich' => 'de',
			'polen' => 'pl',
			'portugal' => 'pt',
			'rumaenien' => 'ro',
			'russland' => 'ru',
			'san marino' => 'it',
			'schweden' => 'sv',
			'schweiz' => 'de',
			'serbien' => 'sr',
			'slowakei' => 'sk',
			'slowenien' => 'sl',
			'spanien' => 'es',
			'tschechien' => 'cs',
			'ukraine' => 'uk',
			'ungarn' => 'hu',
			'vatikanstadt' => 'it',
			'vereinigtes koenigreich' => 'en',
			'belarus' => 'ru',

			// Africa
			'aegypten' => 'ar',
			'algerien' => 'ar',
			'angola' => 'pt',
			'aequatorialguinea' => 'es',
			'aethiopien' => 'am',
			'benin' => 'fr',
			'botswana' => 'en',
			'burkina faso' => 'fr',
			'burundi' => 'rn',
			'cabo verde' => 'pt',
			'cote d\'ivoire' => 'fr',
			'elfenbeinkueste' => 'fr',
			'dschibuti' => 'ar',
			'eritrea' => 'ti',
			'eswatini' => 'ss',
			'gabun' => 'fr',
			'gambia' => 'en',
			'ghana' => 'en',
			'guinea' => 'fr',
			'guinea bissau' => 'pt',
			'kamerun' => 'fr',
			'kenia' => 'sw',
			'komoren' => 'swb',
			'kongo republik' => 'fr',
			'kongo drc' => 'fr',
			'kongo dr' => 'fr',
			'lesotho' => 'st',
			'liberia' => 'en',
			'libyen' => 'ar',
			'madagaskar' => 'mg',
			'malawi' => 'en',
			'mali' => 'fr',
			'marokko' => 'ar',
			'mauretanien' => 'ar',
			'mauritius' => 'en',
			'mosambik' => 'pt',
			'namibia' => 'en',
			'niger' => 'fr',
			'nigeria' => 'en',
			'ruanda' => 'rw',
			'sambia' => 'en',
			'sao tome und principe' => 'pt',
			'senegal' => 'fr',
			'seychellen' => 'crs',
			'sierra leone' => 'en',
			'simbabwe' => 'en',
			'somalia' => 'so',
			'suedafrika' => 'zu',
			'sudan' => 'ar',
			'suedsudan' => 'en',
			'tansania' => 'sw',
			'togo' => 'fr',
			'tschad' => 'ar',
			'tunesien' => 'ar',
			'uganda' => 'en',
			'zentralafrikanische republik' => 'fr',

			// Asia
			'afghanistan' => 'prs',
			'armenien' => 'hy',
			'aserbaidschan' => 'az',
			'bahrain' => 'ar',
			'bangladesch' => 'bn',
			'bhutan' => 'dz',
			'brunei' => 'ms',
			'china' => 'zh',
			'georgien' => 'ka',
			'indien' => 'hi',
			'indonesien' => 'id',
			'irak' => 'ar',
			'iran' => 'fa',
			'israel' => 'he',
			'japan' => 'ja',
			'jemen' => 'ar',
			'jordanien' => 'ar',
			'kambodscha' => 'km',
			'kasachstan' => 'kk',
			'katar' => 'ar',
			'kirgisistan' => 'ky',
			'kuwait' => 'ar',
			'laos' => 'lo',
			'libanon' => 'ar',
			'malaysia' => 'ms',
			'malediven' => 'dv',
			'mongolei' => 'mn',
			'myanmar' => 'my',
			'nepal' => 'ne',
			'nordkorea' => 'ko',
			'oman' => 'ar',
			'pakistan' => 'ur',
			'palaestina' => 'ar',
			'philippinen' => 'fil',
			'saudi arabien' => 'ar',
			'singapur' => 'en',
			'sri lanka' => 'si',
			'syrien' => 'ar',
			'suedkorea' => 'ko',
			'tadschikistan' => 'tg',
			'taiwan' => 'zh',
			'thailand' => 'th',
			'timor leste' => 'tet',
			'tuerkei' => 'tr',
			'turkmenistan' => 'tk',
			'usbekistan' => 'uz',
			'vereinigte arabische emirate' => 'ar',
			'vietnam' => 'vi',
			'zypern' => 'el',

			// Americas
			'antigua und barbuda' => 'en',
			'argentinien' => 'es',
			'bahamas' => 'en',
			'barbados' => 'en',
			'belize' => 'en',
			'bolivien' => 'es',
			'brasilien' => 'pt',
			'chile' => 'es',
			'costa rica' => 'es',
			'dominica' => 'en',
			'dominikanische republik' => 'es',
			'ecuador' => 'es',
			'el salvador' => 'es',
			'grenada' => 'en',
			'guatemala' => 'es',
			'guyana' => 'en',
			'haiti' => 'ht',
			'honduras' => 'es',
			'jamaika' => 'en',
			'kanada' => 'en',
			'kolumbien' => 'es',
			'kuba' => 'es',
			'mexiko' => 'es',
			'nicaragua' => 'es',
			'panama' => 'es',
			'paraguay' => 'es',
			'peru' => 'es',
			'st kitts und nevis' => 'en',
			'st lucia' => 'en',
			'st vincent und die grenadinen' => 'en',
			'suriname' => 'nl',
			'trinidad und tobago' => 'en',
			'uruguay' => 'es',
			'usa' => 'en',
			'venezuela' => 'es',

			// Oceania
			'australien' => 'en',
			'fidschi' => 'en',
			'kiribati' => 'en',
			'marshallinseln' => 'en',
			'mikronesien' => 'en',
			'nauru' => 'na',
			'neuseeland' => 'en',
			'palau' => 'en',
			'papua neuguinea' => 'tpi',
			'samoa' => 'sm',
			'salomonen' => 'en',
			'tonga' => 'to',
			'tuvalu' => 'en',
			'vanuatu' => 'bi',
		);
		if (isset($exact[$key])) {
			return (string) $exact[$key];
		}

		$lower = function_exists('mb_strtolower') ? mb_strtolower($n, 'UTF-8') : strtolower($n);

		// Fuzzy mapping for common names.
		$contains = function ($needle) use ($lower) {
			return function_exists('mb_strpos') ? mb_strpos($lower, $needle, 0, 'UTF-8') !== false : strpos($lower, $needle) !== false;
		};

		// Group-based mapping for broad world coverage (deterministic, no randomness).
		// German speaking countries/labels.
		if ($contains('germany') || $contains('deutschland') || $contains('österreich') || $contains('osterreich') || $contains('austria') || $contains('schweiz') || $contains('switzerland') || $contains('liechtenstein') || $contains('deutsch')) {
			return self::$LANG_DE;
		}
		if ($contains('brazil') || $contains('brasil') || $contains('brasilien')) {
			return self::$LANG_PT;
		}
		if ($contains('turkey') || $contains('tuerkei') || $contains('türkei') || $contains('türk') || $contains('turk') || $contains('trkiye')) {
			return self::$LANG_TR;
		}
		// Spanish speaking (covers most Latin America as well).
		if ($contains('spain') || $contains('spanien') || $contains('espa') || $contains('espana') || $contains('españ')
			|| $contains('mexiko') || $contains('mexico') || $contains('argentin') || $contains('chile') || $contains('peru') || $contains('uruguay') || $contains('paraguay')
			|| $contains('bolivi') || $contains('colombi') || $contains('ecuador') || $contains('venezu') || $contains('guatem') || $contains('hondur') || $contains('nicarag')
			|| $contains('costa rica') || $contains('panama') || $contains('el salvador') || $contains('dominikan') || $contains('puerto rico')) {
			return self::$LANG_ES;
		}
		// French speaking.
		if ($contains('france') || $contains('frankreich') || $contains('franc')
			|| $contains('belgien') || $contains('belgium') || $contains('luxemb') || $contains('monaco')
			|| $contains('senegal') || $contains('ivory') || $contains('côte') || $contains('cote') || $contains('cameroon') || $contains('cameroun')
			|| $contains('tunisia') || $contains('tunisie') || $contains('algeria') || $contains('algérie') || $contains('morocco') || $contains('maroc')) {
			return self::$LANG_FR;
		}
		if ($contains('canada') || $contains('kanada')) {
			return self::$LANG_EN;
		}
		if ($contains('italy') || $contains('italien') || $contains('italia') || $contains('ital')) {
			return self::$LANG_IT;
		}
		// English speaking / common "international" mother tongues.
		if ($contains('england') || $contains('britain') || $contains('united kingdom') || $contains('uk')
			|| $contains('united states') || $contains('usa') || $contains('australia') || $contains('new zealand') || $contains('ireland')
			|| $contains('nigeria') || $contains('ghana') || $contains('kenya') || $contains('south africa') || $contains('südafrika')) {
			return self::$LANG_EN;
		}
		// Portuguese speaking.
		if ($contains('portugal') || $contains('portug') || $contains('brazil') || $contains('brasil') || $contains('brasilien') || $contains('angola') || $contains('mozambique')) {
			return self::$LANG_PT;
		}

		// Arabic speaking (broad).
		if ($contains('saudi') || $contains('saudi-arab') || $contains('saudi arabia') || $contains('arabien')
			|| $contains('uae') || $contains('vereinigte arabische emirate') || $contains('emirate')
			|| $contains('qatar') || $contains('katar')
			|| $contains('kuwait') || $contains('kuwait')
			|| $contains('egypt') || $contains('ägypten') || $contains('aegypt')
			|| $contains('morocco') || $contains('marokko') || $contains('maroc')
			|| $contains('algeria') || $contains('algerien') || $contains('algérie')
			|| $contains('tunisia') || $contains('tunesien') || $contains('tunisie')
			|| $contains('iraq') || $contains('irak') || $contains('jordan') || $contains('jordanien')
			|| $contains('lebanon') || $contains('libanon') || $contains('syria') || $contains('syrien')
			|| $contains('palestin') || $contains('oman') || $contains('bahrain')
		) {
			return self::$LANG_AR;
		}

		// Slavic / Eastern Europe.
		if ($contains('russia') || $contains('russland') || $contains('russ')) {
			return self::$LANG_RU;
		}
		if ($contains('ukraine') || $contains('ukrain') || $contains('ukrain')) {
			return self::$LANG_UK;
		}
		if ($contains('poland') || $contains('polen') || $contains('polsk')) {
			return self::$LANG_PL;
		}

		// Nordics.
		if ($contains('sweden') || $contains('schweden') || $contains('svensk')) {
			return self::$LANG_SV;
		}
		if ($contains('denmark') || $contains('dänemark') || $contains('daenemark') || $contains('dansk')) {
			return self::$LANG_DA;
		}
		if ($contains('norway') || $contains('norwegen') || $contains('norsk')) {
			return self::$LANG_NO;
		}
		if ($contains('finland') || $contains('finnland') || $contains('suomi')) {
			return self::$LANG_FI;
		}

		// Central/Eastern Europe.
		if ($contains('czech') || $contains('tschech') || $contains('cesk') || $contains('česk')) {
			return self::$LANG_CS;
		}
		if ($contains('slovakia') || $contains('slowakei') || $contains('slovensk')) {
			return self::$LANG_SK;
		}
		if ($contains('hungary') || $contains('ungarn') || $contains('magyar')) {
			return self::$LANG_HU;
		}
		if ($contains('romania') || $contains('rumänien') || $contains('rumaenien') || $contains('român') || $contains('roman')) {
			return self::$LANG_RO;
		}
		if ($contains('bulgaria') || $contains('bulgarien') || $contains('българ') || $contains('bulgar')) {
			return self::$LANG_BG;
		}
		if ($contains('serbia') || $contains('serbien') || $contains('srbij') || $contains('serb')) {
			return self::$LANG_SR;
		}
		if ($contains('croatia') || $contains('kroatien') || $contains('hrvat')) {
			return self::$LANG_HR;
		}
		if ($contains('slovenia') || $contains('slowenien') || $contains('sloven')) {
			return self::$LANG_SL;
		}

		// Greek.
		if ($contains('greece') || $contains('griechenland') || $contains('hellas') || $contains('ellin')) {
			return self::$LANG_EL;
		}

		// Chinese / Korean.
		if ($contains('china') || $contains('chinese') || $contains('hong kong') || $contains('taiwan')) {
			return self::$LANG_ZH;
		}
		if ($contains('korea') || $contains('korean') || $contains('südkorea') || $contains('suedkorea') || $contains('north korea')) {
			return self::$LANG_KO;
		}
		if ($contains('netherlands') || $contains('nederland') || $contains('niederlande') || $contains('niederländ') || $contains('holland')) {
			return self::$LANG_NL;
		}
		if ($contains('japan') || $contains('nippon')) {
			return self::$LANG_JA;
		}

		// Fallback: default to English (never randomize mother language).
		return self::$LANG_EN;
	}

	/**
	 * Determines the team language based on its league country (`liga.land`).
	 */
	public static function getTeamLanguageCode(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return '';
		}

		// Reuse existing helper to avoid DB-column alias issues.
		if (class_exists('StaffsDataService')) {
			try {
				$country = StaffsDataService::getTeamCountryCode($db, $teamId);
				return self::normalizeNationToLanguageCode($country);
			} catch (Exception $e) {
				// fall through
			}
		}

		return '';
	}

	/**
	 * Returns the player's target-language level for the given team language.
	 * Level mapping:
	 * 0 = no knowledge, 1 = basic, 2 = simple comm., 3+ = fluent (we store as 3).
	 *
	 * Mother language is treated as fluent (3).
	 */
	public static function getLanguageLevelForTeamLanguage(array $playerRow, $teamLanguageCode) {
		$teamLang = (string) $teamLanguageCode;
		if (!strlen($teamLang)) {
			return 3; // no baseline -> no penalty
		}

		$mother = isset($playerRow['language_mother']) ? (string) $playerRow['language_mother'] : '';
		if (strlen($mother) && $mother === $teamLang) {
			return 3;
		}

		$f1 = isset($playerRow['language_foreign1']) ? (string) $playerRow['language_foreign1'] : '';
		$f1Level = isset($playerRow['language_foreign1_level']) ? (int) $playerRow['language_foreign1_level'] : 0;
		if (strlen($f1) && $f1 === $teamLang) {
			return max(0, min(3, $f1Level));
		}

		$f2 = isset($playerRow['language_foreign2']) ? (string) $playerRow['language_foreign2'] : '';
		$f2Level = isset($playerRow['language_foreign2_level']) ? (int) $playerRow['language_foreign2_level'] : 0;
		if (strlen($f2) && $f2 === $teamLang) {
			return max(0, min(3, $f2Level));
		}

		// Support up to foreign5.
		for ($i = 3; $i <= 5; $i++) {
			$codeKey = 'language_foreign' . $i;
			$levelKey = 'language_foreign' . $i . '_level';
			$code = isset($playerRow[$codeKey]) ? (string) $playerRow[$codeKey] : '';
			$lvl = isset($playerRow[$levelKey]) ? (int) $playerRow[$levelKey] : 0;
			if (strlen($code) && $code === $teamLang) {
				return max(0, min(3, $lvl));
			}
		}

		return 0;
	}

	private static function _residenceYearsToLevel($years) {
		$years = (float) $years;
		if ($years <= 1.0) {
			return 0;
		}
		if ($years <= 3.0) {
			return 1;
		}
		if ($years <= 6.0) {
			return 2;
		}
		return 3;
	}

	/**
	 * Computes initial (backfill) languages for existing players.
	 * This intentionally avoids a deterministic "always English" rule.
	 */
	private static function _computeInitialLanguagesForPlayer($playerId, $motherLang, $teamLang, $age, $strength, $isYouth, $lastTeamChangeTs = 0, $contractMatches = 0) {
		$eliteThreshold = self::getConfigOrDefaultInt('language_elite_strength_threshold', 85);
		$elite = ((int) $strength) >= $eliteThreshold;

		$isSameLang = (strlen($teamLang) && $teamLang === $motherLang);

		$seed = (int) $playerId;
		$nowTs = getNowAsTimestamp();

		// Residence estimation:
		// - prefer explicit data (last_team_change_date)
		// - else approximate using contract matches
		// - else fallback to probabilistic heuristic
		$usedData = FALSE;
		$residenceYears = 0.0;
		if ((int) $lastTeamChangeTs > 0) {
			$lastTeamChangeTs = self::normalizeMaybeDayKeyToTimestamp($lastTeamChangeTs);
			$residenceYears = max(0.0, ((float) $nowTs - (float) $lastTeamChangeTs) / (365.0 * 24 * 3600));
			$usedData = TRUE;
		} elseif ((int) $contractMatches > 0) {
			// Rough proxy: 30 matches ~= one season; clamp to avoid extreme values.
			$residenceYears = min(12.0, ((float) $contractMatches) / 30.0);
			$usedData = TRUE;
		}

		if (!$usedData) {
			// heuristic estimate (keeps system non-predictable)
			$u = self::rng01($seed, 'residence');

			$residenceMaxYears = 1.5;
			if (!$isYouth) {
				// make 18y-olds significantly less likely to already know much
				$residenceMaxYears = ($age !== null && (int) $age <= 20) ? 3.0 : ($elite ? 8.0 : 6.0);
			}

			// Nationality influence (heuristic):
			// - reduce "automatic English" for many Western-European mothers
			// - keep slightly higher odds for South-American / Portuguese profiles
			if (!$isSameLang && $teamLang === self::$LANG_EN) {
				if (in_array($motherLang, array(self::$LANG_DE, self::$LANG_FR, self::$LANG_IT), true)) {
					$residenceMaxYears *= 0.75;
				} elseif ($motherLang === self::$LANG_ES) {
					$residenceMaxYears *= 0.85;
				} elseif ($motherLang === self::$LANG_PT) {
					$residenceMaxYears *= 0.95;
				} elseif ($motherLang === self::$LANG_TR) {
					$residenceMaxYears *= 0.80;
				}
			}

			// skew distribution towards low years (non-deterministic feeling)
			$skewPower = $isYouth ? 3.2 : (($age !== null && (int) $age <= 20) ? 3.0 : 2.0);
			$residenceYears = ($u ** $skewPower) * $residenceMaxYears;
		}

		// Youth learns slower; keep most youths near mother tongue.
		if ($isYouth) {
			$residenceYears *= 0.35;
		}

		// elite override: some top players already have strong comm. even after low residence.
		$overrideRoll = self::rng01($seed, 'elite_override');
		$teamLevel = 0;
		if (!$isSameLang) {
			$teamLevel = self::_residenceYearsToLevel($residenceYears);
			if ($elite && $overrideRoll < 0.30) {
				$teamLevel = max(2, $teamLevel);
				// sometimes even fluent
				if ($overrideRoll < 0.10) {
					$teamLevel = 3;
				}
			}
		}

		$foreign1 = '';
		$foreign1Level = 0;
		if (strlen($teamLang) && !$isSameLang && $teamLevel >= 1) {
			// Fremdsprachen are not guaranteed:
			// the longer the residence, the higher the probability to already have a foreign slot.
			$baseProb = 0.0;
			if ($teamLevel === 1) {
				$baseProb = 0.55;
			} elseif ($teamLevel === 2) {
				$baseProb = 0.80;
			} else { // 3+
				$baseProb = 0.95;
			}
			if ($isYouth) {
				$baseProb *= 0.25;
			}
			if ($elite) {
				$baseProb = min(1.0, $baseProb + 0.15);
			}

			$rollExists = self::rng01($seed, 'foreign1_exists');
			if ($rollExists < $baseProb) {
				$foreign1 = (string) $teamLang;

				// level jitter around computed residence level
				$rollLvl = self::rng01($seed, 'foreign1_level');
				if ($teamLevel === 1) {
					$foreign1Level = ((float) $rollLvl < 0.25) ? 2 : 1;
				} elseif ($teamLevel === 2) {
					$foreign1Level = ((float) $rollLvl < 0.20) ? 3 : 2;
				} else {
					$foreign1Level = ((float) $rollLvl < 0.15) ? 2 : 3;
				}
			}
		}

		// second foreign language (optional)
		$foreign2 = '';
		$foreign2Level = 0;

		// Treat most European mother tongues as "EU" for realistic language pools.
		$euMothers = array(
			self::$LANG_DE, self::$LANG_FR, self::$LANG_IT, self::$LANG_ES, self::$LANG_PT, self::$LANG_TR, self::$LANG_NL,
			'pl','cs','sk','hu','ro','bg','sr','hr','sl','el','uk','sv','da','no','fi','is','et','lv','lt','sq','ca','bs','lb','mt','mk','cnr'
		);
		$isEu = in_array($motherLang, $euMothers, true);

		$secondChance = $isYouth ? 0.05 : ($elite ? 0.35 : 0.16);
		// If foreign1 is missing, slightly reduce foreign2 chances too (keeps "only mother" common).
		if (!$foreign1) {
			$secondChance *= 0.6;
		}

		$roll2 = self::rng01($seed, 'foreign2');
		if ($roll2 < $secondChance) {
			// Language pool depends on region inferred from mother.
			// Candidate pool for foreign2 (excluding mother + foreign1).
			$candidates = array();
			if ($isEu) {
				$candidates = array(
					self::$LANG_EN => 0.50,
					self::$LANG_ES => 0.15,
					self::$LANG_DE => 0.15,
					self::$LANG_NL => 0.05,
					self::$LANG_FR => 0.10,
					self::$LANG_IT => 0.10,
				);
			} else {
				$candidates = array(
					self::$LANG_EN => 0.40,
					self::$LANG_ES => 0.25,
					self::$LANG_PT => 0.20,
					self::$LANG_FR => 0.10,
					self::$LANG_IT => 0.05,
					self::$LANG_NL => 0.02,
				);
			}

			// normalize deterministic selection
			$pickR = self::rng01($seed, 'foreign2_pick');
			$sum = 0.0;
			foreach ($candidates as $code => $w) {
				// exclude duplicates / mother language
				if ($code === $motherLang || ($foreign1 && $code === $foreign1)) {
					continue;
				}
				$sum += (float) $w;
			}
			if ($sum > 0) {
				$target = $pickR * $sum;
				$acc = 0.0;
				$selected = '';
				foreach ($candidates as $code => $w) {
					if ($code === $motherLang || ($foreign1 && $code === $foreign1)) {
						continue;
					}
					$acc += (float) $w;
					if ($acc >= $target) {
						$selected = (string) $code;
						break;
					}
				}

				if (strlen($selected)) {
					$foreign2 = $selected;
					// foreign2 level distribution: mostly basic/communication, fluent mostly for elite
					$lvlRoll = self::rng01($seed, 'foreign2_level');
					if ($elite) {
						if ($lvlRoll < 0.18) {
							$foreign2Level = 3;
						} elseif ($lvlRoll < 0.62) {
							$foreign2Level = 2;
						} else {
							$foreign2Level = 1;
						}
					} else {
						if ($lvlRoll < 0.30) {
							$foreign2Level = 2;
						} else {
							$foreign2Level = 1;
						}
					}
				}
			}
		}

		// Additional foreign languages (3..5) are optional and probabilistic.
		// This keeps variety and restores the "multiple languages exist" feel.
		$foreign3 = '';
		$foreign3Level = 0;
		$foreign4 = '';
		$foreign4Level = 0;
		$foreign5 = '';
		$foreign5Level = 0;

		$already = array();
		$already[] = (string) $motherLang;
		if (strlen($foreign1)) $already[] = (string) $foreign1;
		if (strlen($foreign2)) $already[] = (string) $foreign2;

		$genExtra = function ($slotNo, $baseChance) use ($seed, $elite, $isYouth, $isEu, &$already) {
			$baseChance = (float) $baseChance;
			if ($isYouth) {
				$baseChance *= 0.25;
			}
			if ($elite) {
				$baseChance = min(1.0, $baseChance + 0.10);
			}
			$r = self::rng01($seed, 'foreign' . $slotNo);
			if ($r >= $baseChance) {
				return array('', 0);
			}

			// Candidate pool: weighted, but never guarantees English.
			$candidates = $isEu
				? array(
					self::$LANG_EN => 0.42,
					self::$LANG_ES => 0.10,
					self::$LANG_FR => 0.10,
					self::$LANG_DE => 0.10,
					self::$LANG_IT => 0.08,
					self::$LANG_PT => 0.05,
					self::$LANG_NL => 0.05,
					self::$LANG_RU => 0.04,
					self::$LANG_AR => 0.02,
					self::$LANG_ZH => 0.02,
					self::$LANG_KO => 0.02,
				)
				: array(
					self::$LANG_EN => 0.38,
					self::$LANG_ES => 0.20,
					self::$LANG_FR => 0.12,
					self::$LANG_PT => 0.10,
					self::$LANG_AR => 0.08,
					self::$LANG_RU => 0.05,
					self::$LANG_DE => 0.04,
					self::$LANG_IT => 0.02,
					self::$LANG_NL => 0.01,
				);

			// normalize deterministic selection
			$pickR = self::rng01($seed, 'foreign' . $slotNo . '_pick');
			$sum = 0.0;
			foreach ($candidates as $code => $w) {
				if (in_array($code, $already, true)) {
					continue;
				}
				$sum += (float) $w;
			}
			if ($sum <= 0) {
				return array('', 0);
			}
			$target = $pickR * $sum;
			$acc = 0.0;
			$selected = '';
			foreach ($candidates as $code => $w) {
				if (in_array($code, $already, true)) {
					continue;
				}
				$acc += (float) $w;
				if ($acc >= $target) {
					$selected = (string) $code;
					break;
				}
			}
			if (!strlen($selected)) {
				return array('', 0);
			}

			// Levels: mostly 1-2, fluent(3) mostly for elite.
			$lvlRoll = self::rng01($seed, 'foreign' . $slotNo . '_level');
			$level = 1;
			if ($elite) {
				$level = ($lvlRoll < 0.20) ? 3 : (($lvlRoll < 0.65) ? 2 : 1);
			} else {
				$level = ($lvlRoll < 0.25) ? 2 : 1;
			}

			$already[] = $selected;
			return array($selected, $level);
		};

		list($foreign3, $foreign3Level) = $genExtra(3, $elite ? 0.22 : 0.10);
		list($foreign4, $foreign4Level) = $genExtra(4, $elite ? 0.14 : 0.06);
		list($foreign5, $foreign5Level) = $genExtra(5, $elite ? 0.09 : 0.03);

		return array(
			'mother' => (string) $motherLang,
			'foreign1' => (string) $foreign1,
			'foreign1_level' => (int) $foreign1Level,
			'foreign2' => (string) $foreign2,
			'foreign2_level' => (int) $foreign2Level,
			'foreign3' => (string) $foreign3,
			'foreign3_level' => (int) $foreign3Level,
			'foreign4' => (string) $foreign4,
			'foreign4_level' => (int) $foreign4Level,
			'foreign5' => (string) $foreign5,
			'foreign5_level' => (int) $foreign5Level,
		);
	}

	/**
	 * Public wrapper used by match simulation when language columns were not initialized yet.
	 */
	public static function computeInitialLanguagesForPlayerFromInputs($playerId, $motherLang, $teamLang, $age, $strength, $isYouth, $lastTeamChangeTs = 0, $contractMatches = 0) {
		return self::_computeInitialLanguagesForPlayer($playerId, $motherLang, $teamLang, $age, $strength, $isYouth, $lastTeamChangeTs, $contractMatches);
	}

	public static function ensurePlayerLanguagesInitialized(WebSoccer $websoccer, DbConnection $db, array &$player) {
		if (!isset($player['player_id'])) {
			return;
		}

		// When schema is missing or user does not have a team, we can still backfill based on nation.
		$teamId = isset($player['team_id']) ? (int) $player['team_id'] : 0;
		$age = isset($player['player_age']) ? (int) $player['player_age'] : 0;
		$strength = isset($player['player_strength']) ? (int) $player['player_strength'] : 0;
		$teamType = isset($player['player_team_type']) ? (string) $player['player_team_type'] : '';

		$isYouth = FALSE;
		if ($teamType === 'u19' || $teamType === 'u23') {
			$isYouth = TRUE;
		} elseif ($age > 0 && $age < 19) {
			$isYouth = TRUE;
		}

		$mother = isset($player['player_language_mother']) ? (string) $player['player_language_mother'] : '';
		$f1 = isset($player['player_language_foreign1']) ? (string) $player['player_language_foreign1'] : '';
		$f1Level = isset($player['player_language_foreign1_level']) ? (int) $player['player_language_foreign1_level'] : 0;
		$f2 = isset($player['player_language_foreign2']) ? (string) $player['player_language_foreign2'] : '';
		$f2Level = isset($player['player_language_foreign2_level']) ? (int) $player['player_language_foreign2_level'] : 0;
		$f3 = isset($player['player_language_foreign3']) ? (string) $player['player_language_foreign3'] : '';
		$f3Level = isset($player['player_language_foreign3_level']) ? (int) $player['player_language_foreign3_level'] : 0;
		$f4 = isset($player['player_language_foreign4']) ? (string) $player['player_language_foreign4'] : '';
		$f4Level = isset($player['player_language_foreign4_level']) ? (int) $player['player_language_foreign4_level'] : 0;
		$f5 = isset($player['player_language_foreign5']) ? (string) $player['player_language_foreign5'] : '';
		$f5Level = isset($player['player_language_foreign5_level']) ? (int) $player['player_language_foreign5_level'] : 0;

		$courseSlot = (int) ($player['player_language_course_slot'] ?? 0);
		$courseWeeksRemaining = (int) ($player['player_language_course_weeks_remaining'] ?? 0);
		$courseActive = ($courseSlot > 0 && $courseWeeksRemaining > 0);

		// Determine expected mother from nationality (player_nationality already exists in UI mapping).
		$expectedMotherLang = self::normalizeNationToLanguageCode($player['player_nationality']);
		$motherMismatch = (strlen($expectedMotherLang) && strlen($mother) && $mother !== $expectedMotherLang);

		$teamLang = '';
		if ($teamId > 0) {
			$teamLang = self::getTeamLanguageCode($db, $teamId);
		}

		// If a course is active, do not touch foreign languages; only fix obviously wrong mother tongue.
		if ($courseActive) {
			if ($motherMismatch || (!strlen($mother) && strlen((string) $player['player_nationality']))) {
				$player['player_language_mother'] = $expectedMotherLang;
				try {
					$db->queryUpdate(array('language_mother' => (string) $expectedMotherLang), 'spieler', 'id = %d', (int) $player['player_id']);
				} catch (Exception $e) {
					// fail open
				}
			}
			return;
		}

		// Estimate whether the player should already have team language in a foreign slot.
		$lastTeamChangeTs = isset($player['player_last_team_change_date']) ? (int) $player['player_last_team_change_date'] : 0;
		$lastTeamChangeTs = self::normalizeMaybeDayKeyToTimestamp($lastTeamChangeTs);
		$contractMatches = isset($player['player_contract_matches']) ? (int) $player['player_contract_matches'] : 0;

		$expectedTeamLevel = 0;
		if (strlen($teamLang) && $teamLang !== $expectedMotherLang) {
			$resYears = 0.0;
			$nowTs = getNowAsTimestamp();
			if ($lastTeamChangeTs > 0) {
				$resYears = max(0.0, ((float) $nowTs - (float) $lastTeamChangeTs) / (365.0 * 24 * 3600));
			} elseif ($contractMatches > 0) {
				$resYears = min(12.0, ((float) $contractMatches) / 30.0);
			}
			if ($isYouth) {
				$resYears *= 0.35;
			}
			$expectedTeamLevel = self::_residenceYearsToLevel($resYears);
		}

		$hasTeamLangForeign = FALSE;
		if (strlen($teamLang)) {
			if (strlen($f1) && $f1 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f2) && $f2 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f3) && $f3 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f4) && $f4 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f5) && $f5 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
		}

		// Option 2 (in-game): after at least one season match, the league language should become available in a foreign slot.
		$forcedForeignSlots = array();
		// This prevents "missing language so no course is possible" (e.g. Ito -> Deutsch).
		// NOTE: We do NOT require season matches for auto-filling foreign language slots.
		// The season-match rule is enforced only when starting a course for the current league language.
		if (!$courseActive && strlen($teamLang) && $teamLang !== $expectedMotherLang && !$hasTeamLangForeign) {
			// If we assign a language code, level must be >= 1 so UI shows it.
			$forcedLevel = (int) max(1, min(3, $expectedTeamLevel));
			// Fill first empty foreign slot.
			if (!strlen($f1)) {
				$f1 = (string) $teamLang;
				$f1Level = $forcedLevel;
				$forcedForeignSlots[1] = array('code' => $f1, 'level' => $f1Level);
			} elseif (!strlen($f2)) {
				$f2 = (string) $teamLang;
				$f2Level = $forcedLevel;
				$forcedForeignSlots[2] = array('code' => $f2, 'level' => $f2Level);
			} elseif (!strlen($f3)) {
				$f3 = (string) $teamLang;
				$f3Level = $forcedLevel;
				$forcedForeignSlots[3] = array('code' => $f3, 'level' => $f3Level);
			} elseif (!strlen($f4)) {
				$f4 = (string) $teamLang;
				$f4Level = $forcedLevel;
				$forcedForeignSlots[4] = array('code' => $f4, 'level' => $f4Level);
			} elseif (!strlen($f5)) {
				$f5 = (string) $teamLang;
				$f5Level = $forcedLevel;
				$forcedForeignSlots[5] = array('code' => $f5, 'level' => $f5Level);
			}

			// Persist slot assignment so UI/controller can use it immediately.
			try {
				$updateCols = array(
					'language_foreign1' => (string) $f1,
					'language_foreign1_level' => (string) (int) $f1Level,
					'language_foreign2' => (string) $f2,
					'language_foreign2_level' => (string) (int) $f2Level,
					'language_foreign3' => (string) $f3,
					'language_foreign3_level' => (string) (int) $f3Level,
					'language_foreign4' => (string) $f4,
					'language_foreign4_level' => (string) (int) $f4Level,
					'language_foreign5' => (string) $f5,
					'language_foreign5_level' => (string) (int) $f5Level,
				);
				$db->queryUpdate($updateCols, 'spieler', 'id = %d', (int) $player['player_id']);
			} catch (Exception $e) {
				// fail open
			}

			$hasTeamLangForeign = TRUE;
		}

		$needsBackfill = (!strlen($mother) && strlen((string) $player['player_nationality']))
			|| $motherMismatch
			|| (!strlen($f1) && !strlen($f2) && !strlen($f3) && !strlen($f4) && !strlen($f5))
			|| ($expectedTeamLevel >= 1 && !$hasTeamLangForeign);
		if (!$needsBackfill) {
			return;
		}

		$init = self::_computeInitialLanguagesForPlayer(
			(int) $player['player_id'],
			(string) $expectedMotherLang,
			(string) $teamLang,
			$age,
			$strength,
			$isYouth,
			(int) $lastTeamChangeTs,
			(int) $contractMatches
		);

		// Re-apply forced foreign slot assignments even if we now backfill due to mother mismatch.
		foreach ($forcedForeignSlots as $slot => $data) {
			$code = (string) ($data['code'] ?? '');
			$level = (int) ($data['level'] ?? 0);
			if (!strlen($code)) {
				continue;
			}
			if ($slot === 1) {
				$init['foreign1'] = $code;
				$init['foreign1_level'] = $level;
			} elseif ($slot === 2) {
				$init['foreign2'] = $code;
				$init['foreign2_level'] = $level;
			} elseif ($slot === 3) {
				$init['foreign3'] = $code;
				$init['foreign3_level'] = $level;
			} elseif ($slot === 4) {
				$init['foreign4'] = $code;
				$init['foreign4_level'] = $level;
			} elseif ($slot === 5) {
				$init['foreign5'] = $code;
				$init['foreign5_level'] = $level;
			}
		}

		$player['player_language_mother'] = $init['mother'];
		$player['player_language_foreign1'] = $init['foreign1'];
		$player['player_language_foreign1_level'] = $init['foreign1_level'];
		$player['player_language_foreign2'] = $init['foreign2'];
		$player['player_language_foreign2_level'] = $init['foreign2_level'];
		$player['player_language_foreign3'] = $init['foreign3'];
		$player['player_language_foreign3_level'] = $init['foreign3_level'];
		$player['player_language_foreign4'] = $init['foreign4'];
		$player['player_language_foreign4_level'] = $init['foreign4_level'];
		$player['player_language_foreign5'] = $init['foreign5'];
		$player['player_language_foreign5_level'] = $init['foreign5_level'];

		// Persist backfill so match simulation and UI remain consistent.
		try {
			$columns = array(
				'language_mother' => (string) $init['mother'],
				'language_foreign1' => (string) $init['foreign1'],
				'language_foreign1_level' => (string) (int) $init['foreign1_level'],
				'language_foreign2' => (string) $init['foreign2'],
				'language_foreign2_level' => (string) (int) $init['foreign2_level'],
				'language_foreign3' => (string) $init['foreign3'],
				'language_foreign3_level' => (string) (int) $init['foreign3_level'],
				'language_foreign4' => (string) $init['foreign4'],
				'language_foreign4_level' => (string) (int) $init['foreign4_level'],
				'language_foreign5' => (string) $init['foreign5'],
				'language_foreign5_level' => (string) (int) $init['foreign5_level'],
			);
			$db->queryUpdate($columns, 'spieler', 'id = %d', (int) $player['player_id']);
		} catch (Exception $e) {
			// Fail silently; MVP should never block the player page.
		}
	}

	/**
	 * Backfills youthplayer language fields + course status columns when missing.
	 */
	public static function ensureYouthPlayerLanguagesInitialized(WebSoccer $websoccer, DbConnection $db, array &$player) {
		if (!isset($player['id'])) {
			return;
		}

		$youthId = (int) $player['id'];
		$teamId = isset($player['team_id']) ? (int) $player['team_id'] : 0;
		$age = isset($player['age']) ? (int) $player['age'] : 0;
		$strength = isset($player['strength']) ? (int) $player['strength'] : 0;
		$motherNation = (string) ($player['nation'] ?? '');

		$mother = isset($player['language_mother']) ? (string) $player['language_mother'] : '';
		$f1 = isset($player['language_foreign1']) ? (string) $player['language_foreign1'] : '';
		$f1Level = isset($player['language_foreign1_level']) ? (int) $player['language_foreign1_level'] : 0;
		$f2 = isset($player['language_foreign2']) ? (string) $player['language_foreign2'] : '';
		$f2Level = isset($player['language_foreign2_level']) ? (int) $player['language_foreign2_level'] : 0;
		$f3 = isset($player['language_foreign3']) ? (string) $player['language_foreign3'] : '';
		$f3Level = isset($player['language_foreign3_level']) ? (int) $player['language_foreign3_level'] : 0;
		$f4 = isset($player['language_foreign4']) ? (string) $player['language_foreign4'] : '';
		$f4Level = isset($player['language_foreign4_level']) ? (int) $player['language_foreign4_level'] : 0;
		$f5 = isset($player['language_foreign5']) ? (string) $player['language_foreign5'] : '';
		$f5Level = isset($player['language_foreign5_level']) ? (int) $player['language_foreign5_level'] : 0;

		$courseSlot = (int) ($player['language_course_slot'] ?? 0);
		$courseWeeksRemaining = (int) ($player['language_course_weeks_remaining'] ?? 0);
		$courseActive = ($courseSlot > 0 && $courseWeeksRemaining > 0);

		$motherLang = self::normalizeNationToLanguageCode($motherNation);
		$motherMismatch = (strlen($mother) && $mother !== $motherLang);

		$teamLang = '';
		if ($teamId > 0) {
			$teamLang = self::getTeamLanguageCode($db, $teamId);
		}

		// If a course is active, do not touch foreign languages; only fix mother tongue.
		if ($courseActive) {
			if ($motherMismatch || (!strlen($mother) && strlen($motherNation))) {
				$player['language_mother'] = $motherLang;
				try {
					$db->queryUpdate(array('language_mother' => (string) $motherLang), 'youthplayer', 'id = %d', $youthId);
				} catch (Exception $e) {
					// fail open
				}
			}
			return;
		}

		// youth proxy for residence: use st_matches as a rough time-in-environment hint.
		$contractMatches = isset($player['st_matches']) ? (int) $player['st_matches'] : 0;
		$expectedTeamLevel = 0;
		if (strlen($teamLang) && $teamLang !== $motherLang) {
			$resYears = min(6.0, ((float) $contractMatches) / 30.0);
			$resYears *= 0.35;
			$expectedTeamLevel = self::_residenceYearsToLevel($resYears);
		}

		$hasTeamLangForeign = FALSE;
		if (strlen($teamLang)) {
			if (strlen($f1) && $f1 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f2) && $f2 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f3) && $f3 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f4) && $f4 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
			if (strlen($f5) && $f5 === $teamLang) {
				$hasTeamLangForeign = TRUE;
			}
		}

		// Option 2 (in-game): after at least one youth match, the league language should become available.
		$forcedForeignSlots = array();
		if (!$courseActive
			&& strlen($teamLang)
			&& $teamLang !== $motherLang
			&& $contractMatches >= 1
			&& !$hasTeamLangForeign) {
			$forcedLevel = (int) max(1, min(3, $expectedTeamLevel));
			if (!strlen($f1)) {
				$f1 = (string) $teamLang;
				$f1Level = $forcedLevel;
				$forcedForeignSlots[1] = array('code' => $f1, 'level' => $f1Level);
			} elseif (!strlen($f2)) {
				$f2 = (string) $teamLang;
				$f2Level = $forcedLevel;
				$forcedForeignSlots[2] = array('code' => $f2, 'level' => $f2Level);
			} elseif (!strlen($f3)) {
				$f3 = (string) $teamLang;
				$f3Level = $forcedLevel;
				$forcedForeignSlots[3] = array('code' => $f3, 'level' => $f3Level);
			} elseif (!strlen($f4)) {
				$f4 = (string) $teamLang;
				$f4Level = $forcedLevel;
				$forcedForeignSlots[4] = array('code' => $f4, 'level' => $f4Level);
			} elseif (!strlen($f5)) {
				$f5 = (string) $teamLang;
				$f5Level = $forcedLevel;
				$forcedForeignSlots[5] = array('code' => $f5, 'level' => $f5Level);
			}
			try {
				$updateCols = array(
					'language_foreign1' => (string) $f1,
					'language_foreign1_level' => (string) (int) $f1Level,
					'language_foreign2' => (string) $f2,
					'language_foreign2_level' => (string) (int) $f2Level,
					'language_foreign3' => (string) $f3,
					'language_foreign3_level' => (string) (int) $f3Level,
					'language_foreign4' => (string) $f4,
					'language_foreign4_level' => (string) (int) $f4Level,
					'language_foreign5' => (string) $f5,
					'language_foreign5_level' => (string) (int) $f5Level,
				);
				$db->queryUpdate($updateCols, 'youthplayer', 'id = %d', $youthId);
			} catch (Exception $e) {
				// fail open
			}
			$hasTeamLangForeign = TRUE;
		}

		$needsBackfill = (!strlen($mother) && strlen($motherNation))
			|| $motherMismatch
			|| (!strlen($f1) && !strlen($f2) && !strlen($f3) && !strlen($f4) && !strlen($f5))
			|| ($expectedTeamLevel >= 1 && !$hasTeamLangForeign);
		if (!$needsBackfill) {
			return;
		}

		$init = self::computeInitialLanguagesForPlayerFromInputs(
			$youthId,
			$motherLang,
			$teamLang,
			$age,
			$strength,
			TRUE,
			0,
			$contractMatches
		);

		// Re-apply forced foreign slot assignments even if we now backfill due to mother mismatch.
		foreach ($forcedForeignSlots as $slot => $data) {
			$code = (string) ($data['code'] ?? '');
			$level = (int) ($data['level'] ?? 0);
			if (!strlen($code)) {
				continue;
			}
			if ($slot === 1) {
				$init['foreign1'] = $code;
				$init['foreign1_level'] = $level;
			} elseif ($slot === 2) {
				$init['foreign2'] = $code;
				$init['foreign2_level'] = $level;
			} elseif ($slot === 3) {
				$init['foreign3'] = $code;
				$init['foreign3_level'] = $level;
			} elseif ($slot === 4) {
				$init['foreign4'] = $code;
				$init['foreign4_level'] = $level;
			} elseif ($slot === 5) {
				$init['foreign5'] = $code;
				$init['foreign5_level'] = $level;
			}
		}

		$player['language_mother'] = $init['mother'];
		$player['language_foreign1'] = $init['foreign1'];
		$player['language_foreign1_level'] = (int) $init['foreign1_level'];
		$player['language_foreign2'] = $init['foreign2'];
		$player['language_foreign2_level'] = (int) $init['foreign2_level'];
		$player['language_foreign3'] = $init['foreign3'];
		$player['language_foreign3_level'] = (int) $init['foreign3_level'];
		$player['language_foreign4'] = $init['foreign4'];
		$player['language_foreign4_level'] = (int) $init['foreign4_level'];
		$player['language_foreign5'] = $init['foreign5'];
		$player['language_foreign5_level'] = (int) $init['foreign5_level'];

		try {
			$columns = array(
				'language_mother' => (string) $init['mother'],
				'language_foreign1' => (string) $init['foreign1'],
				'language_foreign1_level' => (string) (int) $init['foreign1_level'],
				'language_foreign2' => (string) $init['foreign2'],
				'language_foreign2_level' => (string) (int) $init['foreign2_level'],
				'language_foreign3' => (string) $init['foreign3'],
				'language_foreign3_level' => (string) (int) $init['foreign3_level'],
				'language_foreign4' => (string) $init['foreign4'],
				'language_foreign4_level' => (string) (int) $init['foreign4_level'],
				'language_foreign5' => (string) $init['foreign5'],
				'language_foreign5_level' => (string) (int) $init['foreign5_level'],
			);
			$db->queryUpdate($columns, 'youthplayer', 'id = %d', $youthId);
		} catch (Exception $e) {
			// fail open
		}
	}

	/**
	 * Sprachzeilen fürs Spielerprofil (ohne zufällige Grundkenntnisse in fremden Sprachen).
	 *
	 * @param array<string,mixed> $player
	 * @return array<int,array<string,mixed>>
	 */
	public static function buildProfileLanguageDisplayLines(DbConnection $db, array $player) {
		$lines = array();
		$motherCode = trim((string) ($player['player_language_mother'] ?? ''));
		if ($motherCode !== '') {
			$lines[] = array(
				'code' => $motherCode,
				'is_mother' => true,
				'level' => 0,
			);
		}

		$teamId = (int) ($player['team_id'] ?? 0);
		$teamLang = $teamId > 0 ? self::getTeamLanguageCode($db, $teamId) : '';
		$motherLang = strlen($motherCode) ? $motherCode : self::normalizeNationToLanguageCode((string) ($player['player_nationality'] ?? ''));
		$expectedTeamLevel = self::estimateTeamLanguageLevelForProfile($db, $player, $motherLang, $teamLang);

		for ($slot = 1; $slot <= 5; $slot++) {
			$code = trim((string) ($player['player_language_foreign' . $slot] ?? ''));
			$level = (int) ($player['player_language_foreign' . $slot . '_level'] ?? 0);
			if ($code === '' || $level < 1 || $code === $motherLang) {
				continue;
			}
			$show = ($level >= 2);
			if (!$show && $level === 1 && strlen($teamLang) && $code === $teamLang && $expectedTeamLevel >= 1) {
				$show = true;
			}
			if (!$show) {
				continue;
			}
			$lines[] = array(
				'code' => $code,
				'is_mother' => false,
				'level' => $level,
			);
		}

		return $lines;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	public static function attachProfileLanguageDisplay(DbConnection $db, array &$player) {
		$player['profile_language_lines'] = self::buildProfileLanguageDisplayLines($db, $player);
	}

	/**
	 * Geschätztes Niveau der Vereinssprache (wie in ensurePlayerLanguagesInitialized).
	 *
	 * @param array<string,mixed> $player
	 */
	private static function estimateTeamLanguageLevelForProfile(DbConnection $db, array $player, $motherLang, $teamLang) {
		$teamLang = trim((string) $teamLang);
		$motherLang = trim((string) $motherLang);
		if ($teamLang === '' || $teamLang === $motherLang) {
			return 0;
		}

		$teamType = isset($player['player_team_type']) ? (string) $player['player_team_type'] : '';
		$age = isset($player['player_age']) ? (int) $player['player_age'] : 0;
		$isYouth = ($teamType === 'u19' || $teamType === 'u23' || ($age > 0 && $age < 19));
		if (!empty($player['is_youth_profile'])) {
			$isYouth = true;
		}

		$lastTeamChangeTs = isset($player['player_last_team_change_date']) ? (int) $player['player_last_team_change_date'] : 0;
		$lastTeamChangeTs = self::normalizeMaybeDayKeyToTimestamp($lastTeamChangeTs);
		$contractMatches = isset($player['player_contract_matches']) ? (int) $player['player_contract_matches'] : 0;

		$resYears = 0.0;
		$nowTs = getNowAsTimestamp();
		if ($lastTeamChangeTs > 0) {
			$resYears = max(0.0, ((float) $nowTs - (float) $lastTeamChangeTs) / (365.0 * 24 * 3600));
		} elseif ($contractMatches > 0) {
			$resYears = min(12.0, ((float) $contractMatches) / 30.0);
		}
		if ($isYouth) {
			$resYears *= 0.35;
		}

		return self::_residenceYearsToLevel($resYears);
	}
}

?>

