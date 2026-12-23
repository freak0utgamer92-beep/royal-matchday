<?php
if (!class_exists('SeasonCycleService', false)) {
	$seasonCycleServiceFile = __DIR__ . '/SeasonCycleService.class.php';
	if (is_file($seasonCycleServiceFile)) require_once $seasonCycleServiceFile;
}
/**
 * Hall of Fame / Saison-Awards: Schema, Berechnung, Abfragen.
 */
class HallOfFameService {

	const T_AWARD = 'hall_of_fame_award';
	const T_ENTRY = 'hall_of_fame_award_entry';
	const T_ICON = 'hall_of_fame_award_icon';

	const GLOBAL_LEAGUE_ID = 0;

	/** Mindest-Minuten für Noten-Awards (ca. 5 Spiele) */
	const MIN_MINUTES_GRADE = 450;
	const GLOBAL_MIN_MINUTES_MAJOR = 1200;
	const GLOBAL_MIN_MINUTES_U21 = 900;
	const GLOBAL_MIN_MINUTES_SCORER = 600;
	const GLOBAL_MIN_MINUTES_GERD = 900;

	/** @var array<string,array<string,mixed>> scope: league_only | global_only | international */
	private static $_awardDefs;

	/**
	 * Internationale Pokal-/Turnier-Awards (Champions League, Europa League, WM, EM).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function buildInternationalAwardDefinitions() {
		$comps = array(
			'cl' => array('title' => 'Champions League', 'sort' => 200),
			'el' => array('title' => 'Europa League', 'sort' => 320),
			'ecl' => array('title' => 'Conference League', 'sort' => 680),
			'wm' => array('title' => 'Weltmeisterschaft', 'sort' => 440),
			'em' => array('title' => 'Europameisterschaft', 'sort' => 560),
		);
		$kinds = array(
			'sieger' => array('label' => 'Sieger', 'suffix' => 'Mannschaft mit dem Turniersieg (Finale / Archiv).'),
			'spieler_turnier' => array('label' => 'Spieler des Turniers', 'suffix' => 'Beste Durchschnittsnote in diesem Wettbewerb (Mindestminuten im Turnier).'),
			'offensive' => array('label' => 'Beste Offensive', 'suffix' => 'Meiste erzielte Tore im Turnier (Mannschaft).'),
			'defensive' => array('label' => 'Beste Defensive', 'suffix' => 'Wenigste Gegentore im Turnier (Mannschaft).'),
			'torschuetze' => array('label' => 'Torschützenkönig', 'suffix' => 'Die meisten Tore in diesem Wettbewerb.'),
			'vorlage' => array('label' => 'Bester Vorlagengeber', 'suffix' => 'Die meisten Vorlagen in diesem Wettbewerb.'),
			'torwart' => array('label' => 'Bester Torwart', 'suffix' => 'Beste Durchschnittsnote unter Torhütern in diesem Wettbewerb.'),
			'verteidiger' => array('label' => 'Bester Verteidiger', 'suffix' => 'Beste Note auf IV/LV/RV in diesem Wettbewerb.'),
			'mittelfeld' => array('label' => 'Bester Mittelfeldspieler', 'suffix' => 'Beste Note auf LM/RM/DM/ZM in diesem Wettbewerb.'),
			'fairplay' => array('label' => 'Fair-Play-Award', 'suffix' => 'Ehrung für besonders faires Auftreten im Wettbewerb.', 'mode' => 'manual'),
			'neuzugang' => array('label' => 'Bester Neuzugang', 'suffix' => 'Ehrung für den herausragenden Neuzugang des Wettbewerbs.', 'mode' => 'manual'),
		);
		$out = array();
		foreach ($comps as $ck => $ci) {
			$i = 0;
			foreach ($kinds as $kk => $kd) {
				$code = 'int_' . $ck . '_' . $kk;
				$out[$code] = array(
					'code' => $code,
					'name' => $ci['title'] . ' – ' . $kd['label'],
					'description' => $kd['suffix'],
					'scope' => 'international',
					'intl_comp' => $ck,
					'intl_kind' => $kk,
					'mode' => isset($kd['mode']) ? $kd['mode'] : 'auto',
					'sort' => (int) $ci['sort'] + $i,
				);
				$i++;
			}
		}
		return $out;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public static function getAwardDefinitions() {
		if (self::$_awardDefs !== null) {
			return self::$_awardDefs;
		}
		$leagueOnly = array(
			'liga_meister' => array(
				'code' => 'liga_meister',
				'name' => 'Meister',
				'description' => 'Tabellenführer nach Punkten aus allen Ligaspielen dieser Liga in dieser Saison.',
				'scope' => 'league_only',
				'mode' => 'auto',
				'sort' => 10,
			),
			'liga_spieler_der_saison' => array(
				'code' => 'liga_spieler_der_saison',
				'name' => 'Spieler der Saison',
				'description' => 'Bester Spieler nach Durchschnittsnote – nur Ligaspiele dieser Liga, genügend Einsatzminuten.',
				'scope' => 'league_only',
				'mode' => 'auto_suggest',
				'sort' => 20,
			),
			'liga_beste_offensive' => array(
				'code' => 'liga_beste_offensive',
				'name' => 'Beste Offensive',
				'description' => 'Mannschaft mit den meisten erzielten Toren in den Ligaspielen dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'auto',
				'sort' => 30,
			),
			'liga_beste_defensive' => array(
				'code' => 'liga_beste_defensive',
				'name' => 'Beste Defensive',
				'description' => 'Mannschaft mit den wenigsten Gegentoren in den Ligaspielen dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'auto',
				'sort' => 40,
			),
			'liga_torschuetzenkoenig' => array(
				'code' => 'liga_torschuetzenkoenig',
				'name' => 'Torschützenkönig',
				'description' => 'Die meisten Tore in Ligaspielen dieser Liga (Mindestminuten).',
				'scope' => 'league_only',
				'mode' => 'auto',
				'sort' => 50,
			),
			'liga_bester_vorlagengeber' => array(
				'code' => 'liga_bester_vorlagengeber',
				'name' => 'Bester Vorlagengeber',
				'description' => 'Die meisten Vorlagen in Ligaspielen dieser Liga (Mindestminuten).',
				'scope' => 'league_only',
				'mode' => 'auto',
				'sort' => 60,
			),
			'liga_bester_torwart' => array(
				'code' => 'liga_bester_torwart',
				'name' => 'Bester Torwart',
				'description' => 'Beste Durchschnittsnote unter Torhütern – nur Ligaspiele dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'auto_suggest',
				'sort' => 70,
			),
			'liga_bester_vertreidiger' => array(
				'code' => 'liga_bester_vertreidiger',
				'name' => 'Bester Verteidiger',
				'description' => 'Beste Note auf IV, LV oder RV – nur Ligaspiele dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'auto_suggest',
				'sort' => 80,
			),
			'liga_bester_mittelfeldspieler' => array(
				'code' => 'liga_bester_mittelfeldspieler',
				'name' => 'Bester Mittelfeldspieler',
				'description' => 'Beste Note auf LM, RM, DM oder ZM – nur Ligaspiele dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'auto_suggest',
				'sort' => 90,
			),
			'liga_fairplay' => array(
				'code' => 'liga_fairplay',
				'name' => 'Fair-Play-Award',
				'description' => 'Ehrung für besonders faires Auftreten in dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'manual',
				'sort' => 95,
			),
			'liga_neuzugang' => array(
				'code' => 'liga_neuzugang',
				'name' => 'Bester Neuzugang',
				'description' => 'Ehrung für den herausragenden Neuzugang dieser Liga.',
				'scope' => 'league_only',
				'mode' => 'manual',
				'sort' => 98,
			),
		);
		$globalOnly = array(
			'manager_des_jahres' => array(
				'code' => 'manager_des_jahres',
				'name' => 'Manager des Jahres',
				'description' => 'Ehrung für den erfolgreichsten oder herausragendsten User-Manager der Saison. Vergabe über das Admin-Panel (manuell).',
				'scope' => 'global_only',
				'mode' => 'manual',
				'sort' => 5,
			),
			'ballon_dor' => array(
				'code' => 'ballon_dor',
				'name' => 'Ballon d\'Or',
				'description' => 'Bester Gesamtspieler der Saison: Note, positionsabhängige Produktion, Mannschaftserfolg und Konstanz – alle Pflichtspiele ohne Freundschaftsspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 110,
			),
			'the_best' => array(
				'code' => 'the_best',
				'name' => 'The Best FIFA Football Awards',
				'description' => 'Leistungsindex (PPI) aus Note, Toren, Vorlagen und Einsatzminuten – alle Pflichtspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 120,
			),
			'goldener_schuh' => array(
				'code' => 'goldener_schuh',
				'name' => 'Goldener Schuh',
				'description' => 'Die meisten Saisontore in allen gewerteten Pflichtspielen.',
				'scope' => 'global_only',
				'mode' => 'auto',
				'sort' => 130,
			),
			'puskas' => array(
				'code' => 'puskas',
				'name' => 'Puskás-Preis',
				'description' => 'Bestes besonderes Tor der Saison. Ohne qualifiziertes Spezialtor wird der Preis nicht automatisch vergeben.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 140,
			),
			'kopa' => array(
				'code' => 'kopa',
				'name' => 'Kopa Trophy',
				'description' => 'Bester U21-Spieler aus Note, Produktion, Einsatzzeit und Mannschaftserfolg – alle Pflichtspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 150,
			),
			'yashin' => array(
				'code' => 'yashin',
				'name' => 'Yashin Trophy',
				'description' => 'Bester Torwart aus Note, Einsatzzeit und Team-Defensivleistung – alle Pflichtspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 160,
			),
			'globe_soccer' => array(
				'code' => 'globe_soccer',
				'name' => 'Globe Soccer Award',
				'description' => 'Mix aus individueller Leistung, Produktion, Mannschaftserfolg und Einsatzzeit – alle Pflichtspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 170,
			),
			'europa_spieler' => array(
				'code' => 'europa_spieler',
				'name' => 'Europas Fußballer des Jahres',
				'description' => 'Bester Spieler mit europäischer Staatsangehörigkeit – alle Pflichtspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 180,
			),
			'gerd_mueller' => array(
				'code' => 'gerd_mueller',
				'name' => 'Gerd-Müller-Trophäe',
				'description' => 'Effizientester Elite-Torschütze: Tore pro 90, Gesamttore, Note und Vorlagen – offensive Positionen.',
				'scope' => 'global_only',
				'mode' => 'auto',
				'sort' => 190,
			),
			'cruyff' => array(
				'code' => 'cruyff',
				'name' => 'Johan-Cruyff-Trophäe der Männer',
				'description' => 'Bester kreativer Mittelfeldspieler aus Note, Vorlagen, Toren und Einsatzzeit – alle Pflichtspiele.',
				'scope' => 'global_only',
				'mode' => 'auto_suggest',
				'sort' => 195,
			),
			'klub_des_jahres' => array(
				'code' => 'klub_des_jahres',
				'name' => 'Klub des Jahres der Männer',
				'description' => 'Stärkster Verein nach Erfolgsquote, Torbilanz und internationalem Anteil aus echten Pflichtspielen – ohne Freundschaftsspiele.',
				'scope' => 'global_only',
				'mode' => 'auto',
				'sort' => 198,
			),
		);
		$ceremony = array(
			'cruyff_trainer_v2'=>array('Johan-Cruyff-Trophäe für Trainer','global_only'),
			'weltelf_v2'=>array('Weltelf der Saison','global_only'),
			'liga_elf_v2'=>array('Elf der Saison','league_only'),
			'liga_bester_stuermer_v2'=>array('Bester Stürmer','league_only'),
			'liga_nachwuchs_v2'=>array('Bester Nachwuchsspieler','league_only'),
			'liga_ueberraschung_v2'=>array('Überraschungsteam der Saison','league_only'),
		);
		require_once __DIR__.'/RmdAwardCatalogue.class.php';
		foreach (RmdAwardCatalogue::EXTRA as $code=>$name) {
			$ceremony[$code]=array($name,str_starts_with($code,'liga_')?'league_only':'global_only');
		}
		self::$_awardDefs = array_merge($leagueOnly,$globalOnly,self::buildInternationalAwardDefinitions());
		foreach ($ceremony as $code=>[$name,$scope]) {
			self::$_awardDefs[$code] = array('code'=>$code,'name'=>$name,'scope'=>$scope,'mode'=>'ceremony',
				'description'=>'Saisonbezogene Auszeichnung mit gespeicherter Leistungsgrundlage.','sort'=>199);
		}
		return self::$_awardDefs;
	}

	/**
	 * @param string $scope league_only|global_only|international
	 * @return array<int,string>
	 */
	public static function getAwardCodesForScope($scope) {
		$out = array();
		foreach (self::getAwardDefinitions() as $code => $def) {
			if ((isset($def['scope']) ? $def['scope'] : '') === $scope) {
				$out[] = $code;
			}
		}
		return $out;
	}

	public static function isEnabled() {
		return (int) getConfig('halloffame_enabled', 1) === 1;
	}

	/**
	 * Mindest-Minuten für Spieler-Awards (Ballon, Torschütze, Torwart, U21 …). Standard 450 ≈ 5×90 Min.
	 * Vereins-Awards (z. B. Klub des Jahres) nutzen diesen Wert nicht.
	 */
	private static function minMinutesForPlayerAwards() {
		$v = (int) self::cfgVal('halloffame_min_minutes_grade', self::MIN_MINUTES_GRADE);
		if ($v < 1) {
			$v = self::MIN_MINUTES_GRADE;
		}
		if ($v > 5000) {
			$v = 5000;
		}
		return $v;
	}

	/**
	 * Lädt Hall-of-Fame-Texte in global $msg nach, falls der Message-Cache sie nicht enthält
	 * (z. B. Cron executeJob, Admin „Saison beenden“ ohne vollständigen Frontend-Cache).
	 *
	 * @param string|null $lang ISO-Sprachcode (de, en, …); null = aktuelle I18n-Sprache bzw. erste supported_language
	 */
	public static function ensureHalloffameMessagesLoaded($lang = null) {
		global $msg;
		if (!isset($msg) || !is_array($msg)) {
			$msg = array();
		}
		if (isset($msg['halloffame_news_league_title']) && isset($msg['halloffame_news_league_body'])) {
			return;
		}
		$langResolved = $lang;
		if ($langResolved === null || $langResolved === '') {
			$langResolved = self::resolveDefaultLanguageForMessages();
		}
		self::mergeHalloffameMessagesForLanguage($langResolved);
	}

	private static function resolveDefaultLanguageForMessages() {
		try {
			if (class_exists('I18n') && function_exists('getConfig')) {
				$i18n = I18n::getInstance(getConfig('supported_languages'));
				return $i18n->getCurrentLanguage();
			}
		} catch (Throwable $e) {
			// ignore
		}
		if (function_exists('getConfig')) {
			$sl = getConfig('supported_languages');
			if (is_string($sl) && strlen($sl)) {
				$parts = array_map('trim', explode(',', $sl));
				if (isset($parts[0]) && strlen($parts[0]) >= 2) {
					return strtolower(substr($parts[0], 0, 2));
				}
			}
		}
		return 'de';
	}

	private static function mergeHalloffameMessagesForLanguage($lang) {
		global $msg;
		if (!isset($msg) || !is_array($msg)) {
			$msg = array();
		}
		$lang = strtolower(substr((string) $lang, 0, 2));
		if (!preg_match('/^[a-z]{2}$/', $lang)) {
			$lang = 'de';
		}
		$modDir = defined('FOLDER_MODULES') ? FOLDER_MODULES : (dirname(__DIR__) . '/../modules');
		$path = $modDir . '/halloffame/messages_' . $lang . '.xml';
		if (!is_file($path)) {
			$path = $modDir . '/halloffame/messages_de.xml';
		}
		if (!is_file($path)) {
			return;
		}
		$xml = @simplexml_load_file($path);
		if (!$xml || !isset($xml->message)) {
			return;
		}
		foreach ($xml->message as $node) {
			$id = (string) $node['id'];
			if ($id === '') {
				continue;
			}
			$msg[$id] = (string) $node;
		}
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_AWARD . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`code` varchar(64) NOT NULL,
				`name` varchar(160) NOT NULL,
				`description` varchar(2000) NOT NULL DEFAULT \'\',
				`scope` varchar(16) NOT NULL DEFAULT \'both\',
				`mode` varchar(20) NOT NULL DEFAULT \'auto\',
				`sort_order` smallint(5) NOT NULL DEFAULT 0,
				`enabled` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_hof_award_code` (`code`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_ENTRY . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`award_code` varchar(64) NOT NULL,
				`season_id` int(10) NOT NULL,
				`season_cycle_id` int(10) NOT NULL DEFAULT 0,
				`league_id` int(10) NOT NULL DEFAULT 0,
				`player_id` int(10) DEFAULT NULL,
				`team_id` int(10) DEFAULT NULL,
				`user_id` int(10) DEFAULT NULL,
				`stat_line` varchar(255) NOT NULL DEFAULT \'\',
				`is_manual` tinyint(1) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_hof_entry_season` (`season_id`,`league_id`),
				KEY `idx_hof_entry_award` (`award_code`,`season_id`),
				KEY `idx_hof_entry_player` (`player_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `hall_of_fame_global_done` (
				`season_id` int(10) NOT NULL,
				`processed_at` int(11) NOT NULL,
				PRIMARY KEY (`season_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		self::seedAwardDefinitions($db);
		@$db->connection->query(
			'DELETE FROM `' . self::T_ENTRY . '` WHERE `award_code` = \'klub_des_jahres\' AND `league_id` > 0'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_ICON . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`award_code` varchar(64) NOT NULL,
				`context_type` varchar(16) NOT NULL,
				`context_ref` varchar(32) NOT NULL DEFAULT \'\',
				`image_file` varchar(255) NOT NULL DEFAULT \'\',
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_hof_award_icon` (`award_code`,`context_type`,`context_ref`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
	}

	public static function seedAwardDefinitions(DbConnection $db) {
		$defs = self::getAwardDefinitions();
		$esc = function ($s) use ($db) {
			return method_exists($db->connection, 'real_escape_string')
				? $db->connection->real_escape_string($s) : addslashes($s);
		};
		foreach ($defs as $def) {
			$code = $esc($def['code']);
			$name = $esc($def['name']);
			$desc = $esc($def['description']);
			$scope = $esc($def['scope']);
			$mode = $esc($def['mode']);
			$sort = (int) $def['sort'];
			$sql = "INSERT INTO `" . self::T_AWARD . "` (`code`,`name`,`description`,`scope`,`mode`,`sort_order`,`enabled`)
				SELECT '$code', '$name', '$desc', '$scope', '$mode', $sort, 1
				FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `" . self::T_AWARD . "` WHERE `code` = '$code' LIMIT 1)";
			@$db->connection->query($sql);
		}
		foreach ($defs as $def) {
			$code = $esc($def['code']);
			$scope = $esc($def['scope']);
			@$db->connection->query('UPDATE `' . self::T_AWARD . '` SET `scope` = \'' . $scope . '\' WHERE `code` = \'' . $code . '\' LIMIT 1');
		}
	}

	/**
	 * Vor Statistik-Reset beim Saisonende einer Liga aufrufen.
	 */
	public static function processLeagueSeasonEnd(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1 || $leagueId < 1) {
			return;
		}
		require_once __DIR__.'/RmdAwardCeremony.class.php';
		$cycle = self::seasonCycleId($db,$seasonId);
		if (RmdAwardCeremony::enabled($db,$cycle)) {
			if (RmdCommunityAwards::query($db,"SELECT id FROM liga WHERE id=? AND is_reserve=0",[$leagueId])) {
				RmdAwardCeremony::stage($db,$cycle,$seasonId,$leagueId,'league');
			}
			return;
		}
		self::deleteAutoEntriesForScope($db, $seasonId, $leagueId);
		self::computeAndStore($websoccer, $db, $seasonId, $leagueId, FALSE);
		self::publishBundledAwardNews($websoccer, $db, $seasonId, $leagueId, 'league', '');
	}

	/**
	 * Globale Awards (league_id = 0) für eine abgeschlossene Saison – einmalig.
	 */
	public static function processGlobalSeasonEnd(WebSoccer $websoccer, DbConnection $db, $seasonId, $force = FALSE) {
		if (!self::isEnabled()) {
			return array('ok' => FALSE, 'message' => 'disabled');
		}
		self::ensureSchema($db);
		$seasonId = self::getCanonicalCycleSeasonId($db, (int) $seasonId);
		if ($seasonId < 1) {
			return array('ok' => FALSE, 'message' => 'invalid season');
		}
		require_once __DIR__.'/RmdAwardCeremony.class.php';
		if (RmdAwardCeremony::enabled($db,self::seasonCycleId($db,$seasonId))) {
			return array('ok'=>FALSE,'message'=>'Die Golden Night wird vom Award-Job vorbereitet.');
		}
		if (!$force) {
			$chk = $db->querySelect('season_id', 'hall_of_fame_global_done', 'season_id = %d', $seasonId, 1);
			if ($chk && $chk->fetch_array()) {
				if ($chk && method_exists($chk, 'free')) {
					$chk->free();
				}
				return array('ok' => FALSE, 'message' => 'already_done');
			}
			if ($chk && method_exists($chk, 'free')) {
				$chk->free();
			}
		} else {
			$db->queryDelete('hall_of_fame_global_done', 'season_id = %d', $seasonId);
		}

		self::deleteAutoEntriesForScope($db, $seasonId, self::GLOBAL_LEAGUE_ID);
		self::computeAndStore($websoccer, $db, $seasonId, self::GLOBAL_LEAGUE_ID, TRUE);
		self::publishBundledAwardNews($websoccer, $db, $seasonId, 0, 'global', '');
		foreach (array('cl', 'el', 'ecl', 'wm', 'em') as $competition) {
			self::publishBundledAwardNews($websoccer, $db, $seasonId, 0, 'international', $competition);
		}

		$db->queryDelete('hall_of_fame_global_done', 'season_id = %d', $seasonId);
		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'processed_at' => (string) getNowAsTimestamp(),
		), 'hall_of_fame_global_done');

		return array('ok' => TRUE, 'message' => 'ok');
	}

	/**
	 * A season row belongs to one league. Global awards use one canonical row
	 * for all season rows with the same name, so a world award exists once.
	 */
	public static function getCanonicalCycleSeasonId(DbConnection $db, $seasonId) {
		$ids = self::getCycleSeasonIds($db, $seasonId);
		return count($ids) ? min($ids) : (int) $seasonId;
	}

	public static function getCycleSeasonIds(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return array();
		if (class_exists('SeasonCycleService') && SeasonCycleService::tableAvailable($db)) {
			return SeasonCycleService::seasonIds($db, $seasonId);
		}
		$r = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if (!$row) return array($seasonId);
		if (trim((string) $row['name']) === '') return array($seasonId);
		$name = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string((string) $row['name']) : addslashes((string) $row['name']);
		$q = @$db->connection->query("SELECT id FROM saison WHERE name='" . $name . "' ORDER BY id ASC");
		$ids = array();
		if ($q) {
			while ($item = $q->fetch_assoc()) $ids[] = (int) $item['id'];
			$q->free();
		}
		return count($ids) ? $ids : array($seasonId);
	}

	public static function processGlobalCycleIfComplete(WebSoccer $websoccer, DbConnection $db, $seasonId) {
		$ids = self::getCycleSeasonIds($db, $seasonId);
		if (!count($ids)) return array('ok' => FALSE, 'message' => 'invalid season');
		$r = @$db->connection->query(
			'SELECT COUNT(*) AS open_count FROM saison WHERE id IN (' . implode(',', array_map('intval', $ids)) . ") AND beendet<>'1'"
		);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if ((int) ($row['open_count'] ?? 0) > 0) {
			return array('ok' => FALSE, 'message' => 'cycle_not_complete');
		}
		if (class_exists('SeasonCycleService')) SeasonCycleService::updateCompletion($db, $seasonId);
		return self::processGlobalSeasonEnd($websoccer, $db, min($ids), FALSE);
	}

	/**
	 * Removes historic scope errors and normalizes global entries to one
	 * canonical season id per season name. Manual winners are preferred.
	 */
	public static function repairGlobalAwardScopes(DbConnection $db) {
		self::ensureSchema($db);
		$globalCodes = array_merge(
			self::getAwardCodesForScope('global_only'),
			self::getAwardCodesForScope('international')
		);
		if (!count($globalCodes)) return array('removed' => 0, 'normalized' => 0);
		$quoted = array();
		foreach ($globalCodes as $code) {
			$quoted[] = "'" . (method_exists($db->connection, 'real_escape_string')
				? $db->connection->real_escape_string($code) : addslashes($code)) . "'";
		}
		$codeSql = implode(',', $quoted);
		$removed = 0;
		$normalized = 0;
		$r = @$db->connection->query(
			'SELECT E.id,E.award_code,E.season_id,E.is_manual,S.name
			 FROM `' . self::T_ENTRY . '` E
			 LEFT JOIN saison S ON S.id=E.season_id
			 WHERE E.league_id=0 AND E.award_code IN (' . $codeSql . ')
			 ORDER BY E.is_manual DESC,E.id DESC'
		);
		$keep = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$canonical = self::getCanonicalCycleSeasonId($db, (int) $row['season_id']);
				// Der Saisonname ist nur Anzeige. Derselbe Name darf in zwei echten
				// Zyklen vorkommen, ohne deren Awards miteinander zu verschmelzen.
				$key = (string) $row['award_code'] . '|' . (string) $canonical;
				if (isset($keep[$key])) {
					$db->queryDelete(self::T_ENTRY, 'id = %d', (int) $row['id']);
					$removed++;
				} else {
					$keep[$key] = (int) $row['id'];
					if ((int) $row['season_id'] !== $canonical) {
						$db->queryUpdate(array(
							'season_id' => (string) $canonical,
							'season_cycle_id' => (string) self::seasonCycleId($db, $canonical)
						), self::T_ENTRY, 'id = %d', (int) $row['id']);
						$normalized++;
					}
				}
			}
			$r->free();
		}
		@$db->connection->query(
			'DELETE FROM `' . self::T_ENTRY . '` WHERE league_id>0 AND award_code IN (' . $codeSql . ')'
		);
		$done = @$db->connection->query('SELECT season_id,processed_at FROM hall_of_fame_global_done ORDER BY processed_at DESC');
		$cycles = array();
		if ($done) {
			while ($row = $done->fetch_assoc()) {
				$canonical = self::getCanonicalCycleSeasonId($db, (int) $row['season_id']);
				if (!isset($cycles[$canonical])) $cycles[$canonical] = (int) $row['processed_at'];
			}
			$done->free();
			$db->executeQuery('DELETE FROM hall_of_fame_global_done');
			foreach ($cycles as $canonical => $processedAt) {
				$db->queryInsert(array(
					'season_id' => (string) $canonical,
					'processed_at' => (string) $processedAt
				), 'hall_of_fame_global_done');
			}
		}
		return array('removed' => $removed, 'normalized' => $normalized);
	}

	/**
	 * @param int $leagueId 0 = global
	 */
	private static function deleteAutoEntriesForScope(DbConnection $db, $seasonId, $leagueId) {
		$db->executeQuery(
			'DELETE FROM `' . self::T_ENTRY . '` WHERE `season_id` = ' . (int) $seasonId
				. ' AND `league_id` = ' . (int) $leagueId . ' AND `is_manual` = 0'
				. ((int)$leagueId === 0 && (int)getConfig('intcomp_ecl_enabled',0)!==1 ? " AND LEFT(award_code,8)<>'int_ecl_'" : '')
		);
	}

	/**
	 * @param bool $global league_id 0 = alle Vereine
	 */
	private static function computeAndStore(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId, $global) {
		$defs = self::getAwardDefinitions();
		$ts = getNowAsTimestamp();

		foreach ($defs as $code => $def) {
			if (in_array($def['mode'],['manual','ceremony'],true)) {
				continue;
			}
			$scope = isset($def['scope']) ? $def['scope'] : 'global_only';
			if ($scope === 'global_only' && !$global) {
				continue;
			}
			if ($scope === 'league_only' && $global) {
				continue;
			}
			if ($scope === 'international' && (!$global || (str_starts_with($code,'int_ecl_')
				&& (int)getConfig('intcomp_ecl_enabled',0)!==1))) {
				continue;
			}
			$row = self::computeAwardForScope($db, $seasonId, $leagueId, $global, $code);
			if ($row === null) {
				continue;
			}
			$pid = isset($row['player_id']) ? (int) $row['player_id'] : 0;
			$tid = isset($row['team_id']) ? (int) $row['team_id'] : 0;
			$uid = isset($row['user_id']) ? (int) $row['user_id'] : 0;
			$db->queryInsert(array(
				'award_code' => $code,
				'season_id' => (string) $seasonId,
				'season_cycle_id' => (string) self::seasonCycleId($db, $seasonId),
				'league_id' => (string) $leagueId,
				'player_id' => (string) max(0, $pid),
				'team_id' => (string) max(0, $tid),
				'user_id' => (string) max(0, $uid),
				'stat_line' => isset($row['stat_line']) ? substr((string) $row['stat_line'], 0, 255) : '',
				'is_manual' => '0',
				'created_at' => (string) $ts,
			), self::T_ENTRY);
			self::afterAwardEntryStored($websoccer, $db, $seasonId, $leagueId, $global, $code, $pid, $tid, $uid, FALSE);
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function computeAwardForScope(DbConnection $db, $seasonId, $leagueId, $global, $code) {
		$lg = $global ? 0 : (int) $leagueId;
		$strictLiga = !$global && $lg > 0;

		if ($code === 'liga_meister') {
			return self::qBestClub($db, $seasonId, $lg);
		}
		if ($code === 'liga_spieler_der_saison') {
			return self::qBestAvgGrade($db, $seasonId, $lg, NULL, $strictLiga);
		}
		if ($code === 'liga_beste_offensive') {
			return self::qLigaTeamGoalsMax($db, $seasonId, $lg, TRUE);
		}
		if ($code === 'liga_beste_defensive') {
			return self::qLigaTeamGoalsMax($db, $seasonId, $lg, FALSE);
		}
		if ($code === 'liga_torschuetzenkoenig') {
			return self::qTopGoals($db, $seasonId, $lg, $strictLiga);
		}
		if ($code === 'liga_bester_vorlagengeber') {
			return self::qTopAssists($db, $seasonId, $lg, $strictLiga);
		}
		if ($code === 'liga_bester_torwart') {
			return self::qBestAvgGrade($db, $seasonId, $lg, 'T', $strictLiga);
		}
		if ($code === 'liga_bester_vertreidiger') {
			return self::qBestAvgGradeDefLine($db, $seasonId, $lg, $strictLiga);
		}
		if ($code === 'liga_bester_mittelfeldspieler') {
			return self::qBestAvgGradeMidLine($db, $seasonId, $lg, $strictLiga);
		}

		if ($code === 'goldener_schuh') {
			return self::qTopGoals($db, $seasonId, $lg, FALSE);
		}
		if ($code === 'gerd_mueller') {
			return self::qGerdMueller($db, $seasonId, $lg);
		}
		if ($code === 'ballon_dor') {
			return self::qBallonDor($db, $seasonId, $lg, '');
		}
		if ($code === 'the_best') {
			return self::qBestPpi($db, $seasonId, $lg);
		}
		if ($code === 'yashin') {
			return self::qYashin($db, $seasonId, $lg);
		}
		if ($code === 'kopa') {
			return self::qBestYoungPlayer($db, $seasonId, $lg);
		}
		if ($code === 'puskas') {
			return self::qPuskas($db, $seasonId, $lg);
		}
		if ($code === 'cruyff') {
			return self::qBestMidfieldAttack($db, $seasonId, $lg);
		}
		if ($code === 'globe_soccer') {
			return self::qGlobeSoccer($db, $seasonId, $lg);
		}
		if ($code === 'europa_spieler') {
			return self::qTopEuropeanPlayer($db, $seasonId, $lg);
		}
		if ($code === 'klub_des_jahres') {
			return self::qBestClub($db, $seasonId, $lg);
		}
		if (strpos($code, 'int_') === 0) {
			return self::computeInternationalAward($db, $seasonId, $code);
		}
		return null;
	}

	private static function leagueOnlyWhere($leagueId) {
		$lid = (int) $leagueId;
		if ($lid < 1) {
			return '';
		}
		return " AND M.spieltyp = 'Ligaspiel' AND M.liga_id = " . $lid;
	}

	private static function leagueFilterSql($leagueId) {
		$activeLeague = self::activeAwardLeagueSql('T.liga_id');
		if ((int) $leagueId === 0) {
			return $activeLeague;
		}
		return 'T.liga_id = ' . (int) $leagueId . ' AND ' . $activeLeague;
	}

	private static function activeAwardLeagueSql($leagueColumn) {
		return '(' . $leagueColumn . ' IS NULL OR ' . $leagueColumn
			. " IN (SELECT L.id FROM liga L WHERE COALESCE(L.visibility_mode,'active') = 'active'))";
	}

	private static function matchBaseSql(DbConnection $db, $seasonId, $global = FALSE) {
		return "M.berechnet = '1' AND M.spieltyp != 'Freundschaft' AND "
			. self::seasonIdPredicate($db, $seasonId, $global, 'M');
	}

	private static function seasonIdPredicate(DbConnection $db, $seasonId, $global, $alias = 'M') {
		$ids = $global ? self::getCycleSeasonIds($db, $seasonId) : array((int) $seasonId);
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (!count($ids)) $ids = array((int) $seasonId);
		return $alias . '.saison_id IN (' . implode(',', $ids) . ')';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getEntriesForView(DbConnection $db, $seasonId, $leagueId, $awardCodeFilter = null) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($leagueId === self::GLOBAL_LEAGUE_ID) {
			$seasonId = self::getCanonicalCycleSeasonId($db, $seasonId);
		} elseif (class_exists('SeasonCycleService')) {
			$seasonId = SeasonCycleService::seasonForLeague($db, $seasonId, $leagueId);
		}
		$where = 'E.season_id = ' . $seasonId . ' AND E.league_id = ' . $leagueId;
		if ($awardCodeFilter !== null && strlen((string) $awardCodeFilter)) {
			$esc = method_exists($db->connection, 'real_escape_string')
				? $db->connection->real_escape_string((string) $awardCodeFilter) : addslashes((string) $awardCodeFilter);
			$where .= " AND E.award_code = '" . $esc . "'";
		}
		$sql = 'SELECT E.*, A.name AS award_name, A.description AS award_description FROM `' . self::T_ENTRY . '` E '
			. 'LEFT JOIN `' . self::T_AWARD . '` A ON A.code = E.award_code WHERE ' . $where
			. ' ORDER BY COALESCE(A.sort_order, 999) ASC, E.id ASC';
		$r = @$db->connection->query($sql);
		$rows = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$rows[] = self::enrichRow($db, $row);
			}
			$r->free();
		}
		return $rows;
	}

	/**
	 * @param bool $onlyGlobal league_id
	 */
	public static function getSeasonOptions(DbConnection $db, $onlyEnded = TRUE) {
		if (class_exists('SeasonCycleService') && SeasonCycleService::tableAvailable($db)) {
			$status = $onlyEnded ? "C.status='completed'" : '1=1';
			$r = @$db->connection->query("SELECT C.id AS cycle_id,C.name,MIN(S.id) AS id FROM season_cycle C INNER JOIN saison S ON S.season_cycle_id=C.id WHERE " . $status . " GROUP BY C.id,C.name ORDER BY C.id DESC");
			$out=array(); if($r){while($row=$r->fetch_assoc())$out[]=$row;$r->free();} if(count($out)) return $out;
		}
		$w = $onlyEnded ? "beendet = '1'" : '1=1';
		$r = @$db->connection->query('SELECT MIN(id) AS id, name FROM saison WHERE ' . $w . ' GROUP BY name ORDER BY MAX(id) DESC');
		$out = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$out[] = $row;
			}
			$r->free();
		}
		return $out;
	}

	/**
	 * Liefert alle Gewinner eines Saisonabschlusses als ein gemeinsames News-Paket.
	 */
	public static function buildAwardNewsBundle(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId,
			$scope = 'league', $competition = '') {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$scope = in_array((string) $scope, array('league', 'global', 'international'), true) ? (string) $scope : 'league';
		$competition = strtolower(preg_replace('/[^a-z]/', '', (string) $competition));
		$entryLeagueId = $scope === 'league' ? $leagueId : self::GLOBAL_LEAGUE_ID;
		$entries = self::getEntriesForView($db, $seasonId, $entryLeagueId);
		$definitions = self::getAwardDefinitions();
		$cards = array();
		$hero = null;
		foreach ($entries as $entry) {
			$code = (string) ($entry['award_code'] ?? '');
			$definition = isset($definitions[$code]) ? $definitions[$code] : array();
			$definitionScope = (string) ($definition['scope'] ?? '');
			if ($scope === 'league' && $definitionScope !== 'league_only') continue;
			if ($scope === 'global' && $definitionScope !== 'global_only') continue;
			if ($scope === 'international'
				&& ($definitionScope !== 'international' || (string) ($definition['intl_comp'] ?? '') !== $competition)) continue;

			$winner = trim((string) ($entry['player_name'] ?? ''));
			if ($winner === '') $winner = trim((string) ($entry['team_name'] ?? ''));
			if ($winner === '') $winner = trim((string) ($entry['user_nick'] ?? ''));
			$picture = trim((string) ($entry['player_picture'] ?? ''));
			$contextType = $scope === 'league' ? 'league' : ($scope === 'international' ? 'international' : 'global');
			$contextRef = $scope === 'league' ? (string) $leagueId : ($scope === 'international' ? $competition : '');
			$card = array(
				'code' => $code,
				'name' => (string) ($entry['award_name'] ?? ($definition['name'] ?? $code)),
				'award' => (string) ($entry['award_name'] ?? ($definition['name'] ?? $code)),
				'description' => (string) ($entry['award_description'] ?? ($definition['description'] ?? '')),
				'winner' => $winner,
				'player_id' => (int) ($entry['player_id'] ?? 0),
				'team_id' => (int) ($entry['team_id'] ?? 0),
				'team_name' => (string) ($entry['team_name'] ?? ''),
				'team' => (string) ($entry['team_name'] ?? ''),
				'team_logo_url' => LeagueNewsDataService::getClubPictureUrl($websoccer, (string) ($entry['team_logo'] ?? '')),
				'team_logo' => LeagueNewsDataService::getClubPictureUrl($websoccer, (string) ($entry['team_logo'] ?? '')),
				'player_picture_url' => $picture !== '' ? rtrim((string) $websoccer->getConfig('context_root'), '/') . '/uploads/player/' . rawurlencode(basename($picture)) : '',
				'picture' => $picture !== '' ? rtrim((string) $websoccer->getConfig('context_root'), '/') . '/uploads/player/' . rawurlencode(basename($picture)) : '',
				'icon_url' => self::resolveAwardIconWebPathWithContext($db, $code, $contextType, $contextRef),
				'icon' => self::resolveAwardIconWebPathWithContext($db, $code, $contextType, $contextRef),
				'stat_line' => (string) ($entry['stat_line'] ?? ''),
				'stat' => (string) ($entry['stat_line'] ?? ''),
			);
			$isHero = ($scope === 'league' && $code === 'liga_meister')
				|| ($scope === 'global' && $code === 'klub_des_jahres')
				|| ($scope === 'international' && (string) ($definition['intl_kind'] ?? '') === 'sieger');
			if ($isHero) $hero = $card; else $cards[] = $card;
		}

		$seasonName = self::_seasonName($db, $seasonId);
		$leagueName = '';
		if ($leagueId > 0) {
			$r = $db->querySelect('name', 'liga', 'id = %d', $leagueId, 1);
			$row = $r->fetch_array(); $r->free();
			$leagueName = $row ? (string) $row['name'] : '';
		}
		$competitionNames = array('cl' => 'Champions League', 'el' => 'Europa League', 'ecl' => 'Conference League', 'wm' => 'Weltmeisterschaft', 'em' => 'Europameisterschaft');
		if ($scope === 'global') {
			$leagueName = 'Globale Auszeichnungen';
			$title = 'Globale Auszeichnungen – ' . $seasonName;
			$kicker = 'Weltfußball · ' . $seasonName . ' · Auszeichnungen';
			$intro = 'Die globalen Auszeichnungen stehen fest. Die besten Spieler und Vereine der Fußballwelt wurden gemeinsam ausgezeichnet.';
			$query = 'tab=global&season_id=' . $seasonId;
		} elseif ($scope === 'international') {
			$label = isset($competitionNames[$competition]) ? $competitionNames[$competition] : strtoupper($competition);
			$leagueName = $label;
			$title = $label . ' – Sieger & Auszeichnungen der ' . $seasonName;
			$kicker = $label . ' · ' . $seasonName . ' · Auszeichnungen';
			$intro = 'Der Wettbewerb ist beendet. Sieger und sämtliche Auszeichnungen dieser Saison stehen fest.';
			$query = 'tab=international&season_id=' . $seasonId . '&competition=' . rawurlencode($competition);
		} else {
			$title = $leagueName . ' – Auszeichnungen der ' . $seasonName;
			$kicker = $leagueName . ' · ' . $seasonName . ' · Auszeichnungen';
			$intro = 'Die Saison ist beendet. Neben dem Meister stehen auch die offiziellen Auszeichnungen der abgelaufenen Saison fest.';
			$query = 'tab=league&season_id=' . $seasonId . '&league_id=' . $leagueId;
		}
		return array(
			'season_id' => $seasonId, 'league_id' => $leagueId, 'scope' => $scope,
			'competition' => $competition, 'season_name' => $seasonName, 'league_name' => $leagueName,
			'title' => trim($title, " –"), 'kicker' => trim($kicker, " ·"), 'intro' => $intro,
			'hero' => $hero, 'awards' => $cards, 'award_count' => count($cards) + ($hero ? 1 : 0),
			'halloffame_query' => $query,
		);
	}

	/** Vorhandene Einzelmeldungen werden beim Öffnen direkt als neue Zusammenfassung dargestellt. */
	public static function buildLegacyAwardNewsBundle(WebSoccer $websoccer, DbConnection $db, $title, $body = '', $leagueId = 0) {
		$haystack = trim(strip_tags((string) $title . ' ' . (string) $body));
		$definitions = self::getAwardDefinitions();
		$matched = null;
		$matchedCode = null;
		$matchedLength = 0;
		foreach ($definitions as $code => $definition) {
			$name = (string) ($definition['name'] ?? $code);
			if (stripos($haystack, $name) !== false && strlen($name) > $matchedLength) {
				$matched = $definition;
				$matchedCode = $code;
				$matchedLength = strlen($name);
			}
		}
		if ($matched === null && stripos($haystack, 'Hall of Fame') === false) return null;
		$scopeName = (string) (($matched !== null ? ($matched['scope'] ?? null) : null) ?? 'global_only');
		$scope = $scopeName === 'league_only' ? 'league' : ($scopeName === 'international' ? 'international' : 'global');
		$competition = $scope === 'international' && $matched !== null ? (string) ($matched['intl_comp'] ?? '') : '';
		$seasonId = 0;
		$candidates = array();
		if (preg_match('/(?:19|20)\d{2}/', $haystack, $m)) {
			$esc = method_exists($db->connection, 'real_escape_string') ? $db->connection->real_escape_string($m[0]) : addslashes($m[0]);
			$r = @$db->connection->query("SELECT id, liga_id FROM saison WHERE name LIKE '%" . $esc . "%' ORDER BY id DESC");
			while ($r && ($row = $r->fetch_assoc())) $candidates[] = $row;
			if ($r) $r->free();
		}
		if (!count($candidates)) {
			$options = self::getSeasonOptions($db, true);
			foreach ($options as $option) $candidates[] = array('id' => (int) $option['id'], 'liga_id' => 0);
		}
		$fallback = null;
		foreach ($candidates as $candidate) {
			$candidateSeasonId = (int) ($candidate['id'] ?? 0);
			$candidateLeagueId = $scope === 'league' ? (int) ($leagueId ?: ($candidate['liga_id'] ?? 0)) : 0;
			if ($candidateSeasonId < 1 || ($scope === 'league' && $candidateLeagueId < 1)) continue;
			$entries = self::getEntriesForView($db, $candidateSeasonId,
				$scope === 'league' ? $candidateLeagueId : self::GLOBAL_LEAGUE_ID, $matchedCode);
			if (!count($entries)) continue;
			if ($fallback === null) $fallback = array($candidateSeasonId, $candidateLeagueId);
			foreach ($entries as $entry) {
				foreach (array('player_name', 'team_name', 'user_nick') as $field) {
					$value = trim((string) ($entry[$field] ?? ''));
					if ($value !== '' && stripos($haystack, $value) !== false) {
						$seasonId = $candidateSeasonId;
						$leagueId = $candidateLeagueId;
						break 3;
					}
				}
			}
		}
		if ($seasonId < 1 && $fallback !== null) {
			$seasonId = (int) $fallback[0];
			$leagueId = (int) $fallback[1];
		}
		if ($seasonId < 1 || ($scope === 'league' && (int) $leagueId < 1)) return null;
		$bundle = self::buildAwardNewsBundle($websoccer, $db, $seasonId, (int) $leagueId, $scope, $competition);
		return $bundle['award_count'] > 0 ? $bundle : null;
	}

	/** Bündelt bereits vorhandene Hall-of-Fame-Einzelnews rückwirkend und entfernt sie erst nach erfolgreicher Übernahme. */
	public static function migrateLegacyPublicAwardNews(WebSoccer $websoccer, DbConnection $db) {
		if (!class_exists('LeagueNewsDataService')) return 0;
		$result = @$db->connection->query("SELECT id, titel, nachricht FROM news WHERE titel LIKE 'Hall of Fame:%'");
		if (!$result) return 0;
		$groups = array();
		while ($row = $result->fetch_assoc()) {
			$bundle = self::buildLegacyAwardNewsBundle($websoccer, $db, $row['titel'], $row['nachricht'], 0);
			if ($bundle === null) continue;
			$key = (string) $bundle['scope'] . '|' . (int) $bundle['season_id'] . '|' .
				(int) $bundle['league_id'] . '|' . (string) $bundle['competition'];
			if (!isset($groups[$key])) $groups[$key] = array('bundle' => $bundle, 'ids' => array());
			$groups[$key]['ids'][] = (int) $row['id'];
		}
		$result->free();
		$deletedIds = array();
		foreach ($groups as $group) {
			$bundle = $group['bundle'];
			$articleId = self::publishBundledAwardNews($websoccer, $db, (int) $bundle['season_id'],
				(int) $bundle['league_id'], (string) $bundle['scope'], (string) $bundle['competition']);
			if ($articleId > 0) $deletedIds = array_merge($deletedIds, $group['ids']);
		}
		$deletedIds = array_values(array_unique(array_filter(array_map('intval', $deletedIds))));
		if (count($deletedIds)) {
			@$db->connection->query('DELETE FROM news WHERE id IN (' . implode(',', $deletedIds) . ')');
		}
		return count($deletedIds);
	}

	public static function publishCeremonyNews(WebSoccer $website,DbConnection $db,int $season,int $league,string $scope): void {
		self::publishBundledAwardNews($website,$db,$season,$league,
			in_array($scope,['league','global'],true) ? $scope : 'international',
			in_array($scope,['league','global'],true) ? '' : $scope);
	}

	private static function publishBundledAwardNews(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId,
			$scope, $competition) {
		if (!class_exists('LeagueNewsDataService')) return 0;
		$bundle = self::buildAwardNewsBundle($websoccer, $db, $seasonId, $leagueId, $scope, $competition);
		if ((int) $bundle['award_count'] < 1) return 0;
		$targetLeagueId = (int) $leagueId;
		if ($targetLeagueId < 1) {
			$teamId = (int) (($bundle['hero']['team_id'] ?? 0));
			if ($teamId < 1 && count($bundle['awards'])) $teamId = (int) ($bundle['awards'][0]['team_id'] ?? 0);
			$targetLeagueId = self::resolveNewsLigaId($db, 0, 0, $teamId);
		}
		if ($targetLeagueId < 1) return 0;
		$key = 'hof|' . (string) $scope . '|' . (int) $seasonId . '|' . $targetLeagueId . '|' . (string) $competition;
		return (int) LeagueNewsDataService::upsertAutomatedAwardNewsArticle($db, $targetLeagueId, $bundle['title'],
			LeagueNewsDataService::CAT_SAISON_ANALYSE, $bundle['intro'], self::firstUserId($db), $key);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Manuelle Vergabe (ersetzt automatischen Eintrag für diesen Award/Zeitraum).
	 *
	 * @param int $playerId 0 wenn nur Manager/Verein
	 * @param int $userId Manager
	 * @param int $teamId Verein
	 */
	public static function assignWinnerManual(DbConnection $db, $awardCode, $seasonId, $leagueId, $playerId, $userId, $teamId, $statLine) {
		self::ensureSchema($db);
		$awardCode = preg_replace('/[^a-z0-9_]/', '', (string) $awardCode);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$definition = self::getAwardDefinitions()[$awardCode] ?? null;
		$scope = $definition ? (string) ($definition['scope'] ?? '') : '';
		if ($scope === 'global_only' || $scope === 'international') {
			$leagueId = self::GLOBAL_LEAGUE_ID;
			$seasonId = self::getCanonicalCycleSeasonId($db, $seasonId);
		} elseif ($scope === 'league_only') {
			if ($leagueId < 1) {
				$r = $db->querySelect('liga_id', 'saison', 'id = %d', $seasonId, 1);
				$row = $r ? $r->fetch_array() : null;
				if ($r) $r->free();
				$leagueId = (int) ($row['liga_id'] ?? 0);
			}
			if ($leagueId > 0 && class_exists('SeasonCycleService')) {
				$seasonId = SeasonCycleService::seasonForLeague($db, $seasonId, $leagueId);
			}
		}
		if ($seasonId < 1 || !strlen($awardCode)) {
			return FALSE;
		}
		require_once __DIR__.'/RmdAwardCeremony.class.php';
		if (RmdAwardCeremony::ready($db) && RmdCommunityAwards::query($db,
			'SELECT A.code FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
			WHERE C.season_id=? AND C.league_id=? AND A.code=? LIMIT 1',[$seasonId,$leagueId,$awardCode])) return FALSE;
		$esc = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($awardCode) : addslashes($awardCode);
		$db->executeQuery(
			'DELETE FROM `' . self::T_ENTRY . '` WHERE `award_code` = \'' . $esc . '\' AND `season_id` = ' . $seasonId
				. ' AND `league_id` = ' . $leagueId
		);
		$db->queryInsert(array(
			'award_code' => $awardCode,
			'season_id' => (string) $seasonId,
			'season_cycle_id' => (string) self::seasonCycleId($db, $seasonId),
			'league_id' => (string) $leagueId,
			'player_id' => (string) max(0, (int) $playerId),
			'team_id' => (string) max(0, (int) $teamId),
			'user_id' => (string) max(0, (int) $userId),
			'stat_line' => substr((string) $statLine, 0, 255),
			'is_manual' => '1',
			'created_at' => (string) getNowAsTimestamp(),
		), self::T_ENTRY);
		try {
			$ws = WebSoccer::getInstance();
			self::afterAwardEntryStored($ws, $db, $seasonId, $leagueId, $leagueId === 0, $awardCode,
				max(0, (int) $playerId), max(0, (int) $teamId), max(0, (int) $userId), TRUE);
		} catch (Exception $e) {
			// Admin ohne vollständigen Front-Kontext: Seiteneffekte optional
		}
		return TRUE;
	}

	private static function seasonCycleId(DbConnection $db, $seasonId) {
		return class_exists('SeasonCycleService') ? (int) SeasonCycleService::cycleIdForSeason($db, $seasonId) : 0;
	}

	/**
	 * Alle Hall-of-Fame-Einträge eines Spielers (Profil-Reiter „Awards“).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getPlayerAwardHistory(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array();
		}
		$sql = 'SELECT E.*, A.name AS award_name, A.sort_order AS award_sort, S.name AS season_name, L.name AS league_name '
			. 'FROM `' . self::T_ENTRY . '` E '
			. 'LEFT JOIN `' . self::T_AWARD . '` A ON A.code = E.award_code '
			. 'LEFT JOIN `saison` S ON S.id = E.season_id '
			. 'LEFT JOIN `liga` L ON L.id = E.league_id AND E.league_id > 0 '
			. 'WHERE E.player_id = ' . $playerId . ' '
			. 'ORDER BY E.season_id DESC, COALESCE(A.sort_order, 999) ASC, E.id DESC';
		$r = @$db->connection->query($sql);
		$rows = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$rows[] = $row;
			}
			$r->free();
		}
		return $rows;
	}

	/**
	 * Public URL path (with context_root) for an award icon: img/hof_awards/{code}.png|.svg|… or _default.svg
	 *
	 * @param string $awardCode
	 * @return string relative web path starting with /img/…
	 */
	public static function resolveAwardIconWebPath($awardCode) {
		$code = preg_replace('/[^a-z0-9_]/', '', (string) $awardCode);
		$ctx = (string) getConfig('context_root');
		$ctx = rtrim($ctx, '/');
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__DIR__, 2);
		$dir = $base . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'hof_awards' . DIRECTORY_SEPARATOR;
		$candidates = array();
		if (strlen($code)) {
			$candidates[] = $code . '.png';
			$candidates[] = $code . '.svg';
			$candidates[] = $code . '.webp';
			$candidates[] = $code . '.jpg';
			require_once __DIR__.'/RmdAwardCatalogue.class.php';
			if (isset(RmdAwardCatalogue::TROPHIES[$code])) $candidates[] = RmdAwardCatalogue::TROPHIES[$code] . '.webp';
		}
		$candidates[] = '_default.svg';
		$candidates[] = '_default.png';
		foreach ($candidates as $fn) {
			if (is_file($dir . $fn)) {
				return $ctx . '/img/hof_awards/' . $fn;
			}
		}
		return '';
	}

	/**
	 * Aus Award-Code den internationalen Wettbewerb ableiten: cl | el | wm | em oder leer.
	 */
	public static function extractIntlCompKeyFromAwardCode($awardCode) {
		if (preg_match('/^int_(cl|el|ecl|wm|em)_/', (string) $awardCode, $m)) {
			return $m[1];
		}
		return '';
	}

	private static function ensureHofAwardsUploadDir() {
		if (!defined('UPLOAD_FOLDER')) {
			return;
		}
		$dir = rtrim(UPLOAD_FOLDER, '/\\') . DIRECTORY_SEPARATOR . 'hof_awards';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
	}

	/**
	 * @return array{0:string,1:string}|null [context_type, context_ref]
	 */
	public static function normalizeAwardIconContext($contextType, $contextRef) {
		$ct = strtolower(trim((string) $contextType));
		if (!in_array($ct, array('global', 'league', 'intl'), true)) {
			return null;
		}
		$cr = trim((string) $contextRef);
		if ($ct === 'global') {
			return array('global', '');
		}
		if ($ct === 'league') {
			$lid = (int) $cr;
			if ($lid < 1) {
				return null;
			}
			return array('league', (string) $lid);
		}
		if (!preg_match('/^(cl|el|ecl|wm|em)$/', $cr)) {
			return null;
		}
		return array('intl', $cr);
	}

	/**
	 * Prüft, ob ein Award-Code zum gewählten Kontext passt (global / Liga / CL|EL|WM|EM).
	 */
	public static function awardCodeMatchesIconContext($awardCode, $contextType, $contextRef) {
		$norm = self::normalizeAwardIconContext($contextType, $contextRef);
		if ($norm === null) {
			return false;
		}
		$code = preg_replace('/[^a-z0-9_]/', '', (string) $awardCode);
		if (!strlen($code)) {
			return false;
		}
		$defs = self::getAwardDefinitions();
		if (!isset($defs[$code])) {
			return false;
		}
		$d = $defs[$code];
		if ($norm[0] === 'global') {
			return isset($d['scope']) && $d['scope'] === 'global_only';
		}
		if ($norm[0] === 'league') {
			return isset($d['scope']) && $d['scope'] === 'league_only';
		}
		$prefix = 'int_' . $norm[1] . '_';
		return strncmp($code, $prefix, strlen($prefix)) === 0;
	}

	public static function getAwardIconOverrideRow(DbConnection $db, $awardCode, $contextType, $contextRef) {
		self::ensureSchema($db);
		$norm = self::normalizeAwardIconContext($contextType, $contextRef);
		if ($norm === null) {
			return null;
		}
		$code = preg_replace('/[^a-z0-9_]/', '', (string) $awardCode);
		if (!strlen($code)) {
			return null;
		}
		$res = $db->querySelect(
			'*',
			self::T_ICON,
			"`award_code` = '%s' AND `context_type` = '%s' AND `context_ref` = '%s'",
			array($code, $norm[0], $norm[1]),
			1
		);
		$row = $res->fetch_assoc();
		$res->free();
		return $row ? $row : null;
	}

	/**
	 * Öffentliche Icon-URL: zuerst Admin-Upload (uploads/hof_awards/), sonst img/hof_awards/{code}.*.
	 *
	 * @param string $contextType global|league|intl
	 * @param string $contextRef '' | Liga-ID | cl|el|wm|em
	 */
	public static function resolveAwardIconWebPathWithContext(DbConnection $db, $awardCode, $contextType, $contextRef) {
		self::ensureSchema($db);
		$norm = self::normalizeAwardIconContext($contextType, $contextRef);
		if ($norm !== null) {
			$code = preg_replace('/[^a-z0-9_]/', '', (string) $awardCode);
			if (strlen($code)) {
				$row = self::getAwardIconOverrideRow($db, $code, $norm[0], $norm[1]);
				if ($row && strlen((string) $row['image_file'])) {
					$fn = basename((string) $row['image_file']);
					if ($fn !== '' && $fn === $row['image_file'] && preg_match('/^[A-Za-z0-9._-]+$/', $fn)) {
						$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__DIR__, 2);
						$full = $base . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hof_awards' . DIRECTORY_SEPARATOR . $fn;
						if (is_file($full)) {
							$ctx = rtrim((string) getConfig('context_root'), '/');
							return $ctx . '/uploads/hof_awards/' . $fn;
						}
					}
				}
			}
		}
		return self::resolveAwardIconWebPath($awardCode);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function listAwardIconOverrides(DbConnection $db) {
		self::ensureSchema($db);
		$sql = 'SELECT * FROM `' . self::T_ICON . '` ORDER BY `context_type` ASC, `context_ref` ASC, `award_code` ASC';
		$rows = array();
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$row['league_name'] = '';
				if (($row['context_type'] ?? '') === 'league' && (int) ($row['context_ref'] ?? 0) > 0) {
					$lr = $db->querySelect('name', 'liga', 'id = %d', (int) $row['context_ref'], 1);
					$l = $lr->fetch_assoc();
					$lr->free();
					if ($l && isset($l['name'])) {
						$row['league_name'] = (string) $l['name'];
					}
				}
				$rows[] = $row;
			}
			$r->free();
		}
		return $rows;
	}

	public static function deleteAwardIconOverride(DbConnection $db, $id) {
		self::ensureSchema($db);
		$id = (int) $id;
		if ($id < 1) {
			return false;
		}
		$res = $db->querySelect('*', self::T_ICON, 'id = %d', $id, 1);
		$row = $res->fetch_assoc();
		$res->free();
		if (!$row) {
			return false;
		}
		$fn = basename((string) $row['image_file']);
		if ($fn !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $fn) && defined('UPLOAD_FOLDER')) {
			$path = rtrim(UPLOAD_FOLDER, '/\\') . DIRECTORY_SEPARATOR . 'hof_awards' . DIRECTORY_SEPARATOR . $fn;
			if (is_file($path)) {
				@unlink($path);
			}
		}
		$db->queryDelete(self::T_ICON, 'id = %d', $id);
		return true;
	}

	/**
	 * Speichert ein hochgeladenes Bild als Override. Nutzt FileUploadHelper → uploads/hof_awards/.
	 *
	 * @throws Exception
	 */
	public static function saveAwardIconOverrideFromUpload($i18n, DbConnection $db, $awardCode, $contextType, $contextRef, $requestFieldName = 'icon_file') {
		self::ensureSchema($db);
		$field = preg_replace('/[^a-z0-9_]/', '', (string) $requestFieldName);
		if ($field === '') {
			$field = 'icon_file';
		}
		if (!isset($_FILES[$field]) || empty($_FILES[$field]['tmp_name'])) {
			throw new Exception($i18n->getMessage('validationerror_imageupload_noimagefile'));
		}
		$norm = self::normalizeAwardIconContext($contextType, $contextRef);
		if ($norm === null) {
			throw new Exception($i18n->getMessage('halloffame_icons_error_invalid_context'));
		}
		if (!self::awardCodeMatchesIconContext($awardCode, $contextType, $contextRef)) {
			throw new Exception($i18n->getMessage('halloffame_icons_error_invalid_award'));
		}
		$code = preg_replace('/[^a-z0-9_]/', '', (string) $awardCode);
		self::ensureHofAwardsUploadDir();
		$old = self::getAwardIconOverrideRow($db, $code, $norm[0], $norm[1]);
		if ($old && strlen((string) $old['image_file'])) {
			$oldFn = basename((string) $old['image_file']);
			if ($oldFn !== '' && preg_match('/^[A-Za-z0-9._-]+$/', $oldFn) && defined('UPLOAD_FOLDER')) {
				$oldPath = rtrim(UPLOAD_FOLDER, '/\\') . DIRECTORY_SEPARATOR . 'hof_awards' . DIRECTORY_SEPARATOR . $oldFn;
				if (is_file($oldPath)) {
					@unlink($oldPath);
				}
			}
		}
		$baseName = 'hof_' . substr(md5($norm[0] . '|' . $norm[1] . '|' . $code . '|' . microtime(true)), 0, 20);
		$ext = FileUploadHelper::uploadImageFile($i18n, $field, $baseName, 'hof_awards');
		$stored = $baseName . '.' . $ext;
		$esc = function ($s) use ($db) {
			return $db->connection->real_escape_string((string) $s);
		};
		$sql = 'INSERT INTO `' . self::T_ICON . '` (`award_code`,`context_type`,`context_ref`,`image_file`) VALUES ('
			. '\'' . $esc($code) . '\','
			. '\'' . $esc($norm[0]) . '\','
			. '\'' . $esc($norm[1]) . '\','
			. '\'' . $esc($stored) . '\')'
			. ' ON DUPLICATE KEY UPDATE `image_file` = \'' . $esc($stored) . '\'';
		$db->executeQuery($sql);
	}

	/**
	 * Player profile „Auszeichnungen“: grouped by award, four sections, wins with season + club for expand.
	 *
	 * @return array{sections: array<int, array<string,mixed>>}
	 */
	public static function getPlayerAwardsGroupedForProfile(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array('sections' => array(), 'has_awards' => false);
		}
		$sql = 'SELECT E.*, A.name AS award_name, A.sort_order AS award_sort, A.description AS award_description, '
			. 'S.name AS season_name, L.name AS league_name, '
			. 'V.name AS team_name, V.bild AS team_logo '
			. 'FROM `' . self::T_ENTRY . '` E '
			. 'LEFT JOIN `' . self::T_AWARD . '` A ON A.code = E.award_code '
			. 'LEFT JOIN `saison` S ON S.id = E.season_id '
			. 'LEFT JOIN `liga` L ON L.id = E.league_id AND E.league_id > 0 '
			. 'LEFT JOIN `verein` V ON V.id = E.team_id AND E.team_id > 0 '
			. 'WHERE E.player_id = ' . $playerId . ' '
			. 'ORDER BY E.season_id DESC, COALESCE(A.sort_order, 999) ASC, E.id DESC';
		$r = @$db->connection->query($sql);
		$rows = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$rows[] = $row;
			}
			$r->free();
		}
		$defs = self::getAwardDefinitions();
		$buckets = array(
			'global' => array(),
			'league' => array(),
			'intl' => array(),
			'wm_em' => array(),
		);
		foreach ($rows as $row) {
			$code = (string) $row['award_code'];
			$def = isset($defs[$code]) ? $defs[$code] : null;
			$scope = ($def && isset($def['scope'])) ? (string) $def['scope'] : 'global_only';
			if (preg_match('/^int_(wm|em)_/', $code)) {
				$cat = 'wm_em';
			} elseif (preg_match('/^int_(cl|el|ecl)_/', $code)) {
				$cat = 'intl';
			} elseif ($scope === 'international') {
				$cat = 'intl';
			} elseif ($scope === 'league_only') {
				$cat = 'league';
			} else {
				$cat = 'global';
			}
			$leagueId = (int) ($row['league_id'] ?? 0);
			$bucketKey = ($cat === 'league') ? ($code . '|' . $leagueId) : $code;
			$iconCtxType = 'global';
			$iconCtxRef = '';
			if ($cat === 'league') {
				$iconCtxType = 'league';
				$iconCtxRef = (string) max(0, $leagueId);
			} elseif ($cat === 'intl' || $cat === 'wm_em') {
				$iconCtxType = 'intl';
				$iconCtxRef = self::extractIntlCompKeyFromAwardCode($code);
			}
			if (!isset($buckets[$cat][$bucketKey])) {
				$iconResolved = ($iconCtxType === 'intl' && $iconCtxRef === '')
					? self::resolveAwardIconWebPath($code)
					: self::resolveAwardIconWebPathWithContext($db, $code, $iconCtxType, $iconCtxRef);
				$buckets[$cat][$bucketKey] = array(
					'award_code' => $code,
					'award_name' => strlen((string) $row['award_name']) ? (string) $row['award_name'] : $code,
					'award_description' => isset($row['award_description']) ? (string) $row['award_description'] : '',
					'sort' => (int) (isset($row['award_sort']) ? $row['award_sort'] : 999),
					'icon_url' => $iconResolved,
					'league_id' => ($cat === 'league') ? $leagueId : 0,
					'league_name' => ($cat === 'league' && $leagueId > 0) ? (string) ($row['league_name'] ?? '') : '',
					'wins' => array(),
				);
			}
			$buckets[$cat][$bucketKey]['wins'][] = array(
				'season_name' => (string) ($row['season_name'] ?? ''),
				'season_id' => (int) ($row['season_id'] ?? 0),
				'team_id' => (int) ($row['team_id'] ?? 0),
				'team_name' => (string) ($row['team_name'] ?? ''),
				'team_logo' => (string) ($row['team_logo'] ?? ''),
				'stat_line' => (string) ($row['stat_line'] ?? ''),
			);
		}
		$sectionOrder = array(
			array('key' => 'global', 'label_message_id' => 'halloffame_profile_section_global'),
			array('key' => 'league', 'label_message_id' => 'halloffame_profile_section_league'),
			array('key' => 'intl', 'label_message_id' => 'halloffame_profile_section_international'),
			array('key' => 'wm_em', 'label_message_id' => 'halloffame_profile_section_wm_em'),
		);
		$sections = array();
		foreach ($sectionOrder as $so) {
			$key = $so['key'];
			$groups = array();
			foreach ($buckets[$key] as $g) {
				$g['win_count'] = count($g['wins']);
				$g['summary_stat_line'] = ($g['win_count'] > 0 && isset($g['wins'][0]['stat_line'])) ? (string) $g['wins'][0]['stat_line'] : '';
				$groups[] = $g;
			}
			usort($groups, function ($a, $b) {
				$la = isset($a['league_name']) ? (string) $a['league_name'] : '';
				$lb = isset($b['league_name']) ? (string) $b['league_name'] : '';
				if ($la !== '' || $lb !== '') {
					$c = strcmp($la, $lb);
					if ($c !== 0) {
						return $c;
					}
				}
				if ($a['sort'] === $b['sort']) {
					return strcmp($a['award_name'], $b['award_name']);
				}
				return $a['sort'] - $b['sort'];
			});
			$sections[] = array(
				'key' => $key,
				'label_message_id' => $so['label_message_id'],
				'groups' => $groups,
			);
		}
		$hasAwards = false;
		foreach ($sections as $sx) {
			if (count($sx['groups']) > 0) {
				$hasAwards = true;
				break;
			}
		}
		return array('sections' => $sections, 'has_awards' => $hasAwards);
	}

	public static function deleteEntryById(DbConnection $db, $id) {
		require_once __DIR__.'/RmdAwardCeremony.class.php';
		if (RmdAwardCeremony::ready($db) && RmdCommunityAwards::query($db,
			"SELECT E.id FROM hall_of_fame_award_entry E JOIN rmd_ceremony C ON C.season_id=E.season_id AND C.league_id=E.league_id
			JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
			AND A.code COLLATE utf8mb4_unicode_ci=CONVERT(E.award_code USING utf8mb4) COLLATE utf8mb4_unicode_ci
			WHERE E.id=? LIMIT 1",[(int)$id])) return FALSE;
		$id = (int) $id;
		if ($id < 1) {
			return FALSE;
		}
		$db->queryDelete(self::T_ENTRY, 'id = %d', $id);
		return TRUE;
	}

	public static function updateAwardDescription(DbConnection $db, $code, $description) {
		self::ensureSchema($db);
		$code = preg_replace('/[^a-z0-9_]/', '', (string) $code);
		if (!strlen($code)) {
			return FALSE;
		}
		$db->queryUpdate(
			array('description' => substr((string) $description, 0, 2000)),
			self::T_AWARD,
			"code = '%s'",
			$code
		);
		return TRUE;
	}

	public static function getAwardRowsFromDb(DbConnection $db) {
		self::ensureSchema($db);
		$sql = 'SELECT * FROM `' . self::T_AWARD . '` ORDER BY sort_order ASC, id ASC';
		$r = @$db->connection->query($sql);
		$rows = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$rows[] = $row;
			}
			$r->free();
		}
		return $rows;
	}

	public static function getRecordCounts(DbConnection $db) {
		self::ensureSchema($db);
		$sql = 'SELECT award_code, COUNT(*) AS c FROM `' . self::T_ENTRY . '` WHERE (player_id IS NOT NULL AND player_id > 0) OR (team_id IS NOT NULL AND team_id > 0) OR (user_id IS NOT NULL AND user_id > 0) GROUP BY award_code';
		$r = @$db->connection->query($sql);
		$map = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$map[(string) $row['award_code']] = (int) $row['c'];
			}
			$r->free();
		}
		return $map;
	}

	private static function enrichRow(DbConnection $db, array $row) {
		$row['player_name'] = '';
		$row['player_picture'] = '';
		$row['team_name'] = '';
		$row['team_logo'] = '';
		$row['user_nick'] = '';

		if (!empty($row['player_id']) && (int) $row['player_id'] > 0) {
			$pr = $db->querySelect('vorname,nachname,kunstname,picture', 'spieler', 'id = %d', (int) $row['player_id'], 1);
			$p = $pr ? $pr->fetch_array() : null;
			if ($pr) {
				$pr->free();
			}
			if ($p) {
				$row['player_name'] = trim((strlen((string) $p['kunstname']) ? $p['kunstname'] : $p['vorname'] . ' ' . $p['nachname']));
				$row['player_picture'] = isset($p['picture']) ? (string) $p['picture'] : '';
			}
		}
		if (!empty($row['team_id']) && (int) $row['team_id'] > 0) {
			$tr = $db->querySelect('name,bild', 'verein', 'id = %d', (int) $row['team_id'], 1);
			$t = $tr ? $tr->fetch_array() : null;
			if ($tr) {
				$tr->free();
			}
			if ($t) {
				$row['team_name'] = (string) $t['name'];
				$row['team_logo'] = isset($t['bild']) ? (string) $t['bild'] : '';
			}
		}
		if (!empty($row['user_id']) && (int) $row['user_id'] > 0) {
			$ur = $db->querySelect('nick', 'user', 'id = %d', (int) $row['user_id'], 1);
			$u = $ur ? $ur->fetch_array() : null;
			if ($ur) {
				$ur->free();
			}
			if ($u) {
				$row['user_nick'] = (string) $u['nick'];
			}
		}
		return $row;
	}

	private static function qTopGoals(DbConnection $db, $seasonId, $leagueId, $strictLeagueMatches = FALSE) {
		$min = ((int) $leagueId === 0 && !$strictLeagueMatches) ? self::GLOBAL_MIN_MINUTES_SCORER : self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$lm = ($strictLeagueMatches && (int) $leagueId > 0) ? self::leagueOnlyWhere($leagueId) : '';
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a, AVG(NULLIF(B.note,0)) AS avgn, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			$lm
			AND B.minuten_gespielt > 0
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY g DESC, (g * 90 / GREATEST(1, mins)) DESC, a DESC, avgn ASC, mins DESC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => (int) $row['g'] . ' Tore',
		);
	}

	private static function qTopGoalsStriker(DbConnection $db, $seasonId, $leagueId) {
		$min = self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			AND P.position_main IN ('MS','LS','RS','LM','RM','OM')
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY g DESC, mins ASC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return self::qTopGoals($db, $seasonId, $leagueId, FALSE);
		}
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => (int) $row['g'] . ' Tore (Sturm)',
		);
	}

	private static function qTopAssists(DbConnection $db, $seasonId, $leagueId, $strictLeagueMatches = FALSE) {
		$min = self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$lm = ($strictLeagueMatches && (int) $leagueId > 0) ? self::leagueOnlyWhere($leagueId) : '';
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(COALESCE(B.assists,0)) AS a, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			$lm
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY a DESC, mins DESC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row || (int) $row['a'] < 1) {
			return null;
		}
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => (int) $row['a'] . ' Vorlagen',
		);
	}

	/**
	 * @param string|null $posMain T or null
	 */
	private static function qBestAvgGrade(DbConnection $db, $seasonId, $leagueId, $posMain, $strictLeagueMatches = FALSE) {
		$min = self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$lm = ($strictLeagueMatches && (int) $leagueId > 0) ? self::leagueOnlyWhere($leagueId) : '';
		$pos = '';
		if ($posMain === 'T') {
			$pos = " AND (B.position_main = 'T' OR B.position = 'Torwart') ";
		}
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			$lm
			AND B.note > 0 AND B.minuten_gespielt > 0
			$pos
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY avgn ASC, mins DESC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$note = round((float) $row['avgn'], 2);
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => 'Note: ' . number_format($note, 2, ',', ''),
		);
	}

	private static function qBestAvgGradeDefLine(DbConnection $db, $seasonId, $leagueId, $strictLeagueMatches) {
		$min = self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$lm = ($strictLeagueMatches && (int) $leagueId > 0) ? self::leagueOnlyWhere($leagueId) : '';
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			$lm
			AND B.note > 0 AND B.minuten_gespielt > 0
			AND B.position_main IN ('IV','LV','RV')
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY avgn ASC, mins DESC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$note = round((float) $row['avgn'], 2);
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => 'Note: ' . number_format($note, 2, ',', '') . ' (Abwehr)',
		);
	}

	private static function qBestAvgGradeMidLine(DbConnection $db, $seasonId, $leagueId, $strictLeagueMatches) {
		$min = self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$lm = ($strictLeagueMatches && (int) $leagueId > 0) ? self::leagueOnlyWhere($leagueId) : '';
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			$lm
			AND B.note > 0 AND B.minuten_gespielt > 0
			AND B.position_main IN ('LM','RM','DM','ZM')
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY avgn ASC, mins DESC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$note = round((float) $row['avgn'], 2);
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => 'Note: ' . number_format($note, 2, ',', '') . ' (Mittelfeld)',
		);
	}

	/**
	 * @param bool $forGoalsFor true = meiste Tore, false = wenigste Gegentore
	 */
	private static function qLigaTeamGoalsMax(DbConnection $db, $seasonId, $leagueId, $forGoalsFor) {
		$lid = (int) $leagueId;
		if ($lid < 1) {
			return null;
		}
		$order = $forGoalsFor ? 'gf DESC' : 'ga ASC';
		$sql = 'SELECT T.id, T.name,'
			. ' SUM(CASE WHEN M.home_verein = T.id THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS gf,'
			. ' SUM(CASE WHEN M.home_verein = T.id THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS ga'
			. ' FROM verein T'
			. ' INNER JOIN spiel M ON (M.home_verein = T.id OR M.gast_verein = T.id)'
			. ' WHERE M.saison_id = ' . (int) $seasonId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'"
			. ' AND M.liga_id = ' . $lid
			. " AND T.liga_id = " . $lid
			. " AND T.nationalteam = '0'"
			. ' GROUP BY T.id, T.name'
			. ' HAVING (' . ($forGoalsFor ? 'gf' : 'ga') . ' >= 0)'
			. ' ORDER BY ' . $order . ', T.id ASC LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$stat = $forGoalsFor
			? ((int) $row['gf'] . ' Tore (Liga)')
			: ((int) $row['ga'] . ' Gegentore (Liga)');
		return array(
			'player_id' => 0,
			'team_id' => (int) $row['id'],
			'stat_line' => $stat,
		);
	}

	private static function gradeScoreSql($avgExpr = 'AVG(B.note)') {
		$a = (string) $avgExpr;
		return "(CASE"
			. " WHEN $a <= 1.00 THEN 100"
			. " WHEN $a <= 1.50 THEN 100 - (($a - 1.00) / 0.50 * 5)"
			. " WHEN $a <= 2.00 THEN 95 - (($a - 1.50) / 0.50 * 7)"
			. " WHEN $a <= 2.50 THEN 88 - (($a - 2.00) / 0.50 * 10)"
			. " WHEN $a <= 3.00 THEN 78 - (($a - 2.50) / 0.50 * 13)"
			. " WHEN $a <= 3.50 THEN 65 - (($a - 3.00) / 0.50 * 17)"
			. " WHEN $a <= 4.00 THEN 48 - (($a - 3.50) / 0.50 * 18)"
			. " WHEN $a <= 4.50 THEN 30 - (($a - 4.00) / 0.50 * 15)"
			. " WHEN $a <= 5.00 THEN 15 - (($a - 4.50) / 0.50 * 10)"
			. " ELSE 0 END)";
	}

	private static function minutesScoreSql($minutesExpr = 'SUM(B.minuten_gespielt)', $target = 2700) {
		$target = max(1, (int) $target);
		return "LEAST(100, (($minutesExpr) / $target) * 100)";
	}

	private static function productionScoreSql($goalsExpr = 'SUM(B.tore)', $assistsExpr = 'SUM(COALESCE(B.assists,0))', $posExpr = 'MAX(COALESCE(P.position_main,B.position_main))') {
		$g = (string) $goalsExpr;
		$a = (string) $assistsExpr;
		$p = (string) $posExpr;
		return "LEAST(100, CASE"
			. " WHEN $p IN ('MS','LS','RS','LA','RA') THEN (($g * 65) + ($a * 35)) / 28"
			. " WHEN $p = 'OM' THEN (($g * 40) + ($a * 60)) / 24"
			. " WHEN $p = 'ZM' THEN (($g * 25) + ($a * 75)) / 22"
			. " WHEN $p = 'DM' THEN (($g * 15) + ($a * 40)) / 16"
			. " WHEN $p IN ('IV','LV','RV') THEN (($g * 12) + ($a * 18)) / 10"
			. " WHEN $p = 'T' THEN 0"
			. " ELSE (($g * 35) + ($a * 45)) / 22 END)";
	}

	private static function teamStatsSubquery(DbConnection $db, $seasonId, $global = TRUE) {
		$seasonWhere = self::seasonIdPredicate($db, (int) $seasonId, (bool) $global, 'M');
		return "(SELECT X.tid,"
			. " COUNT(*) AS matches,"
			. " SUM(X.pts) AS pts,"
			. " SUM(3) AS maxpts,"
			. " SUM(X.gf) AS gf,"
			. " SUM(X.ga) AS ga,"
			. " SUM(X.gf - X.ga) AS gd,"
			. " SUM(CASE WHEN X.is_international = 1 THEN 1 ELSE 0 END) AS intl_matches"
			. " FROM ("
			. " SELECT M.home_verein AS tid,"
			. " CASE WHEN COALESCE(M.home_tore,0) > COALESCE(M.gast_tore,0) THEN 3 WHEN COALESCE(M.home_tore,0) = COALESCE(M.gast_tore,0) THEN 1 ELSE 0 END AS pts,"
			. " COALESCE(M.home_tore,0) AS gf, COALESCE(M.gast_tore,0) AS ga,"
			. " CASE WHEN M.spieltyp = 'Pokalspiel' AND COALESCE(M.pokalname,'') IN ('Champions League','Europa League','Weltmeisterschaft','Europameisterschaft') THEN 1 ELSE 0 END AS is_international"
			. " FROM spiel M WHERE $seasonWhere AND M.berechnet = '1' AND M.spieltyp != 'Freundschaft'"
			. " UNION ALL"
			. " SELECT M.gast_verein AS tid,"
			. " CASE WHEN COALESCE(M.gast_tore,0) > COALESCE(M.home_tore,0) THEN 3 WHEN COALESCE(M.home_tore,0) = COALESCE(M.gast_tore,0) THEN 1 ELSE 0 END AS pts,"
			. " COALESCE(M.gast_tore,0) AS gf, COALESCE(M.home_tore,0) AS ga,"
			. " CASE WHEN M.spieltyp = 'Pokalspiel' AND COALESCE(M.pokalname,'') IN ('Champions League','Europa League','Weltmeisterschaft','Europameisterschaft') THEN 1 ELSE 0 END AS is_international"
			. " FROM spiel M WHERE $seasonWhere AND M.berechnet = '1' AND M.spieltyp != 'Freundschaft'"
			. " ) X GROUP BY X.tid)";
	}

	private static function teamSuccessScoreSql(bool $grouped=TRUE) {
		$pts=$grouped?'MAX(TS.pts)':'TS.pts';
		$max=$grouped?'MAX(TS.maxpts)':'TS.maxpts';
		$gd=$grouped?'MAX(TS.gd)':'TS.gd';
		return "LEAST(100, GREATEST(0, (COALESCE($pts,0) / GREATEST(1,COALESCE($max,1)) * 80) + LEAST(20, GREATEST(-20, COALESCE($gd,0)) * 1.5)))";
	}

	private static function teamDefensiveScoreSql() {
		return "LEAST(100, GREATEST(0, 100 - ((COALESCE(MAX(TS.ga),0) / GREATEST(1,COALESCE(MAX(TS.matches),1))) * 30)))";
	}

	private static function globalAwardMinMinutes($code) {
		if ($code === 'kopa') return self::GLOBAL_MIN_MINUTES_U21;
		if ($code === 'goldener_schuh') return self::GLOBAL_MIN_MINUTES_SCORER;
		if ($code === 'gerd_mueller') return self::GLOBAL_MIN_MINUTES_GERD;
		return self::GLOBAL_MIN_MINUTES_MAJOR;
	}

    public static function ceremonyPlayerRows(DbConnection $db,int $season,int $league=0,bool $positions=false,bool $rated=false,bool $leagueOnly=false,bool $separateLeagues=true): array {
        $base=self::matchBaseSql($db,$season,$league===0);
        if ($rated) {
            $base.=" AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL";
        }
        if ($league) $base.=" AND M.spieltyp='Ligaspiel' AND M.liga_id=$league";
        if ($leagueOnly) $base.=" AND M.spieltyp='Ligaspiel'";
        $teamStats=self::teamStatsSubquery($db,$season,$league===0);
        $teamScore=self::teamSuccessScoreSql(false);
        $grade=self::gradeScoreSql('X.avgn');
        $production=self::productionScoreSql('X.goals','X.assists','D.pos');
        $minutes=self::minutesScoreSql('X.minutes',2700);
        $outside=RmdCommunityAwards::query($db,"SHOW COLUMNS FROM spiel_berechnung LIKE 'goals_outside_box'")
            ? 'COALESCE(B.goals_outside_box,0)' : '0';
        $pos="UPPER(COALESCE(NULLIF(B.position,''),NULLIF(B.position_main,''),''))";
        $extraSelect=$extraSum='';
        if ($rated) {
            $pos="UPPER(COALESCE(NULLIF(B.position_main,''),NULLIF(B.position,''),''))";
            $columns=array_column(RmdCommunityAwards::query($db,'SHOW COLUMNS FROM spiel_berechnung'),'Field');
            $extended=['interceptions','blocked_shots','errors_leading_to_shots','recoveries','ball_losses',
                'dribbles_won','saves','goals_conceded_inside_box','goals_conceded_outside_box','goalkeeper_catches'];
            foreach (['wontackles','losttackles','passes_successed','passes_failed','shoots',...$extended] as $field) {
                $expression=in_array($field,$columns,true)?'B.'.$field:'NULL';
                if ($expression!=='NULL' && in_array($field,$extended,true)) {
                    $expression=in_array('performance_score',$columns,true)?"IF(B.performance_score>0,$expression,NULL)":'NULL';
                }
                $extraSelect.=", $expression AS $field";
                $extraSum.=", IF(COUNT($field)=COUNT(*),SUM($field),NULL) AS $field";
            }
            $extraSelect.=", M.liga_id AS match_league, IF(M.spieltyp='Ligaspiel',B.tore,0) AS league_goals,
                IF(B.minuten_gespielt>=90 AND IF(B.team_id=M.home_verein,M.gast_tore,M.home_tore)=0,1,0) AS clean_sheets,
                IF(M.spieltyp='Pokalspiel' AND M.pokalrunde='Finale',B.note*B.minuten_gespielt,0) AS final_note";
            $extraSum.=", SUM(clean_sheets) AS clean_sheets,COUNT(*) AS appearances,SUM(final_note) AS final_note,
                SUM(league_goals) AS league_goals, SUM(note*minutes) AS weighted_note";
        }
        $byLeague=$rated && $leagueOnly && !$league && $separateLeagues;
        $leagueGroup=$byLeague?',match_league':'';
        $group=($positions?'player_id,pos':'player_id').$leagueGroup;
        $join=($positions?' AND D.pos=X.pos':'').($byLeague?' AND D.match_league=X.match_league':'');
        return RmdCommunityAwards::query($db,"WITH appearances AS (
            SELECT B.spieler_id AS player_id,B.team_id,B.minuten_gespielt AS minutes,B.tore AS goals,
                ".($rated?'B.assists':'COALESCE(B.assists,0)')." AS assists,B.note,B.karte_gelb AS yellow,B.karte_rot AS red,
                $outside AS special_goals, $pos AS pos,M.datum,
                IF(M.spieltyp='Pokalspiel',B.minuten_gespielt,0) AS cup_minutes,
                IF(M.spieltyp='Pokalspiel' AND M.pokalrunde='Finale',B.minuten_gespielt,0) AS final_minutes,
                $teamScore AS team_score $extraSelect
            FROM spiel_berechnung B JOIN spiel M ON M.id=B.spiel_id
            JOIN verein V ON V.id=B.team_id AND V.is_reserve=0
            LEFT JOIN $teamStats TS ON TS.tid=B.team_id
            WHERE $base AND B.note>0 AND B.minuten_gespielt>0
        ), totals AS (
            SELECT $group, SUM(goals) AS goals,".($rated?'IF(COUNT(assists)=COUNT(*),SUM(assists),NULL)':'SUM(assists)')." AS assists,SUM(minutes) AS minutes,
                AVG(note) AS avgn,STDDEV_POP(note) AS grade_spread,SUM(special_goals) AS special_goals,
                SUM(yellow) AS yellow,SUM(red) AS red,SUM(cup_minutes) AS cup_minutes,SUM(final_minutes) AS final_minutes,
                SUM(team_score*minutes)/SUM(minutes) AS team_score,MAX(datum) AS last_played $extraSum
            FROM appearances GROUP BY $group
        ), dominant AS (
            SELECT player_id,team_id,pos $leagueGroup,ROW_NUMBER() OVER (PARTITION BY $group ORDER BY SUM(minutes) DESC,MAX(datum) DESC,team_id,pos) AS rn
            FROM appearances GROUP BY player_id,team_id,pos $leagueGroup
        )
        SELECT X.*,D.pos AS position,D.team_id,V.name AS club,V.bild AS crest,V.user_id AS manager_id,
            COALESCE(NULLIF(P.kunstname,''),CONCAT_WS(' ',P.vorname,P.nachname)) AS name,
            P.picture,P.nation,P.marktwert AS market_value,P.geburtstag AS birth_date,TIMESTAMPDIFF(YEAR,P.geburtstag,FROM_UNIXTIME(X.last_played)) AS age,
            $grade AS grade_score,$production AS production_score,
            0.4*($grade)+0.25*($production)+0.20*X.team_score+0.15*($minutes) AS score
        FROM totals X JOIN dominant D ON D.player_id=X.player_id AND D.rn=1 $join
        JOIN spieler P ON P.id=X.player_id JOIN verein V ON V.id=D.team_id
        WHERE X.minutes>=? ORDER BY score DESC,X.avgn,X.goals DESC,X.assists DESC,X.minutes DESC,X.player_id",
        [$rated ? 1 : ($league ? self::minMinutesForPlayerAwards() : self::globalAwardMinMinutes('ballon_dor'))]);
    }

    public static function ceremonyLegacyWinner(DbConnection $db,int $season,int $league,string $code): ?array {
        $row=self::computeAwardForScope($db,$season,$league,$league===0,$code);
        return $row ? self::enrichRow($db,$row) : null;
    }

	private static function qBallonDor(DbConnection $db, $seasonId, $leagueId, $extraWhere = '') {
		$min = self::globalAwardMinMinutes('ballon_dor');
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$prod = self::productionScoreSql();
		$team = self::teamSuccessScoreSql();
		$mins = self::minutesScoreSql('SUM(B.minuten_gespielt)', 2700);
		$score = "(($grade * 0.40) + ($prod * 0.25) + ($team * 0.20) + ($mins * 0.15))";
		$teamSub = self::teamStatsSubquery($db, $seasonId, TRUE);
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a,"
			. " AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " LEFT JOIN $teamSub TS ON TS.tid = B.team_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0 $extraWhere"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min"
			. " ORDER BY award_score DESC, avgn ASC, g DESC, a DESC, mins DESC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'Score');
	}

	private static function qBestPpi(DbConnection $db, $seasonId, $leagueId) {
		$min = self::globalAwardMinMinutes('the_best');
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$prod = self::productionScoreSql();
		$mins = self::minutesScoreSql('SUM(B.minuten_gespielt)', 2700);
		$score = "(($grade * 0.50) + ($prod * 0.35) + ($mins * 0.15))";
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a,"
			. " AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min"
			. " ORDER BY award_score DESC, avgn ASC, g DESC, a DESC, mins DESC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'PPI');
	}

	private static function qYashin(DbConnection $db, $seasonId, $leagueId) {
		$min = self::GLOBAL_MIN_MINUTES_MAJOR;
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$mins = self::minutesScoreSql('SUM(B.minuten_gespielt)', 2700);
		$def = self::teamDefensiveScoreSql();
		$score = "(($grade * 0.70) + ($mins * 0.20) + ($def * 0.10))";
		$teamSub = self::teamStatsSubquery($db, $seasonId, TRUE);
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, 0 AS g, 0 AS a,"
			. " AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " LEFT JOIN $teamSub TS ON TS.tid = B.team_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0"
			. " AND (COALESCE(P.position_main,B.position_main) = 'T' OR B.position = 'Torwart')"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min"
			. " ORDER BY award_score DESC, avgn ASC, mins DESC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'Yashin');
	}

	private static function qGerdMueller(DbConnection $db, $seasonId, $leagueId) {
		$min = self::globalAwardMinMinutes('gerd_mueller');
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$mins = 'SUM(B.minuten_gespielt)';
		$g = 'SUM(B.tore)';
		$a = 'SUM(COALESCE(B.assists,0))';
		$g90 = "LEAST(100, (($g * 90 / GREATEST(1,$mins)) / 1.05) * 100)";
		$totalGoals = "LEAST(100, ($g / 35) * 100)";
		$assistScore = "LEAST(100, ($a / 18) * 100)";
		$score = "(($g90 * 0.50) + ($totalGoals * 0.30) + ($grade * 0.10) + ($assistScore * 0.10))";
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, $g AS g, $a AS a,"
			. " AVG(B.note) AS avgn, $mins AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0"
			. " AND COALESCE(P.position_main,B.position_main) IN ('MS','LS','RS','LA','RA')"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min AND g >= 15"
			. " ORDER BY award_score DESC, (g * 90 / GREATEST(1,mins)) DESC, g DESC, avgn ASC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'Gerd');
	}

	private static function singlePlayerScoreRow(DbConnection $db, $sql, $label) {
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$score = isset($row['award_score']) ? (float) $row['award_score'] : 0.0;
		$parts = $label . ': ' . number_format($score, 1, ',', '');
		if (isset($row['g'])) $parts .= ' · ' . (int) $row['g'] . 'T';
		if (isset($row['a'])) $parts .= ' · ' . (int) $row['a'] . 'A';
		if (isset($row['avgn'])) $parts .= ' · Note ' . number_format((float) $row['avgn'], 2, ',', '');
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => $parts,
		);
	}

	private static function qBestYoungPlayer(DbConnection $db, $seasonId, $leagueId) {
		$min = self::globalAwardMinMinutes('kopa');
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$prod = self::productionScoreSql();
		$mins = self::minutesScoreSql('SUM(B.minuten_gespielt)', 2100);
		$team = self::teamSuccessScoreSql();
		$score = "(($grade * 0.50) + ($prod * 0.25) + ($mins * 0.15) + ($team * 0.10))";
		$teamSub = self::teamStatsSubquery($db, $seasonId, TRUE);
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a,"
			. " AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " LEFT JOIN $teamSub TS ON TS.tid = B.team_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0 AND P.age <= 21"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min"
			. " ORDER BY award_score DESC, avgn ASC, mins DESC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'Kopa');
	}

	private static function qTopGoalsOutsideBox(DbConnection $db, $seasonId, $leagueId) {
		$min = self::minMinutesForPlayerAwards();
		$lf = self::leagueFilterSql($leagueId);
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(COALESCE(B.goals_outside_box,0)) AS gx, SUM(B.minuten_gespielt) AS mins
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein T ON T.id = B.team_id
			WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0) . "
			AND $lf
			GROUP BY B.spieler_id, B.team_id
			HAVING mins >= $min
			ORDER BY gx DESC, mins DESC, pid ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		return $row;
	}

	private static function qPuskas(DbConnection $db, $seasonId, $leagueId) {
		$row = self::qTopGoalsOutsideBox($db, $seasonId, $leagueId);
		if (!$row || (int) $row['gx'] < 1) {
			return null;
		}
		return array(
			'player_id' => (int) $row['pid'],
			'team_id' => (int) $row['tid'],
			'stat_line' => (int) $row['gx'] . ' Tore außerhalb des Strafraums',
		);
	}

	private static function qBestMidfieldAttack(DbConnection $db, $seasonId, $leagueId) {
		$min = self::globalAwardMinMinutes('ballon_dor');
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$assistScore = "LEAST(100, (SUM(COALESCE(B.assists,0)) / 20) * 100)";
		$goalScore = "LEAST(100, (SUM(B.tore) / 18) * 100)";
		$mins = self::minutesScoreSql('SUM(B.minuten_gespielt)', 2700);
		$score = "(($grade * 0.45) + ($assistScore * 0.30) + ($goalScore * 0.15) + ($mins * 0.10))";
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a,"
			. " AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0"
			. " AND COALESCE(P.position_main,B.position_main) IN ('OM','ZM')"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min"
			. " ORDER BY award_score DESC, a DESC, avgn ASC, g DESC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'Cruyff');
	}

	private static function qGlobeSoccer(DbConnection $db, $seasonId, $leagueId) {
		$min = self::globalAwardMinMinutes('ballon_dor');
		$lf = self::leagueFilterSql($leagueId);
		$grade = self::gradeScoreSql('AVG(B.note)');
		$prod = self::productionScoreSql();
		$team = self::teamSuccessScoreSql();
		$mins = self::minutesScoreSql('SUM(B.minuten_gespielt)', 2700);
		$score = "(($grade * 0.35) + ($prod * 0.25) + ($team * 0.30) + ($mins * 0.10))";
		$teamSub = self::teamStatsSubquery($db, $seasonId, TRUE);
		$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(COALESCE(B.assists,0)) AS a,"
			. " AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins, $score AS award_score"
			. " FROM spiel_berechnung B"
			. " INNER JOIN spiel M ON M.id = B.spiel_id"
			. " INNER JOIN verein T ON T.id = B.team_id"
			. " INNER JOIN spieler P ON P.id = B.spieler_id"
			. " LEFT JOIN " . self::teamStatsSubquery($db, $seasonId, TRUE) . " TS ON TS.tid = B.team_id"
			. " WHERE " . self::matchBaseSql($db, $seasonId, (int) $leagueId === 0)
			. " AND $lf AND B.note > 0 AND B.minuten_gespielt > 0"
			. " GROUP BY B.spieler_id, B.team_id"
			. " HAVING mins >= $min"
			. " ORDER BY award_score DESC, avgn ASC, g DESC, a DESC, pid ASC LIMIT 1";
		return self::singlePlayerScoreRow($db, $sql, 'Globe');
	}

	private static function qTopEuropeanPlayer(DbConnection $db, $seasonId, $leagueId) {
		$nations = self::europeanNationsSql();
		return self::qBallonDor($db, $seasonId, $leagueId, " AND P.nation IN ($nations)");
	}

	private static function europeanNationsSql() {
		$list = array(
			'Albanien', 'Andorra', 'Armenien', 'Aserbaidschan', 'Belgien', 'Bosnien und Herzegowina', 'Bulgarien',
			'Deutschland', 'Dänemark', 'Estland', 'Finnland', 'Frankreich', 'Georgien', 'Gibraltar', 'Griechenland',
			'Irland', 'Island', 'Italien', 'Kasachstan', 'Kosovo', 'Kroatien', 'Lettland', 'Liechtenstein', 'Litauen',
			'Luxemburg', 'Malta', 'Moldawien', 'Montenegro', 'Niederlande', 'Nordmazedonien', 'Norwegen', 'Österreich',
			'Polen', 'Portugal', 'Rumänien', 'Russland', 'San Marino', 'Schweden', 'Schweiz', 'Serbien', 'Slowakei',
			'Slowenien', 'Spanien', 'Tschechien', 'Türkei', 'Ukraine', 'Ungarn', 'Vereinigtes Königreich', 'England',
			'Schottland', 'Wales', 'Nordirland', 'Israel', 'Zypern',
		);
		$q = array();
		foreach ($list as $n) {
			$q[] = "'" . addslashes($n) . "'";
		}
		return implode(',', $q);
	}

	/**
	 * global league_id = 0: Punkte aus allen gewerteten Pflichtspielen (Liga + Pokale inkl. international).
	 * Liga: nur Ligaspiele dieser Liga (Meister).
	 */
	private static function qBestClub(DbConnection $db, $seasonId, $leagueId) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1) {
			return null;
		}
		if ($leagueId === 0) {
			return self::qBestClubAllCompetitions($db, $seasonId);
		}
		$final = RmdCommunityAwards::query($db,'SELECT platz_1_id FROM saison WHERE id=? AND liga_id=?',[$seasonId,$leagueId])[0] ?? null;
		if (!$final) return null;
		if ((int)$final['platz_1_id'] > 0) {
			return ['team_id'=>(int)$final['platz_1_id'],'stat_line'=>'1. Platz in der Abschlusstabelle'];
		}
		$leader = RmdCommunityAwards::query($db,"SELECT V.id,V.sa_punkte FROM verein V
			WHERE V.liga_id=? AND V.nationalteam='0' AND V.sa_spiele>0
			AND ?=(SELECT S.id FROM saison S LEFT JOIN season_cycle C ON C.id=S.season_cycle_id
				WHERE S.liga_id=V.liga_id AND S.beendet<>'1'
				ORDER BY (C.status='active') DESC,S.id DESC LIMIT 1)
			ORDER BY V.sa_punkte DESC,(V.sa_tore-V.sa_gegentore) DESC,V.sa_siege DESC,V.sa_unentschieden DESC,V.sa_tore DESC,V.id ASC LIMIT 1",
			[$leagueId,$seasonId])[0] ?? null;
		if ($leader) {
			return ['team_id'=>(int)$leader['id'],'stat_line'=>(int)$leader['sa_punkte'].' Punkte'];
		}
		$matchLeague = ' AND M.liga_id = ' . $leagueId;
		$sql = 'SELECT T.id, T.name,'
			. ' SUM(CASE WHEN M.home_verein = T.id THEN'
			. ' CASE WHEN COALESCE(M.home_tore,0) > COALESCE(M.gast_tore,0) THEN 3'
			. ' WHEN COALESCE(M.home_tore,0) = COALESCE(M.gast_tore,0) THEN 1 ELSE 0 END'
			. ' WHEN M.gast_verein = T.id THEN'
			. ' CASE WHEN COALESCE(M.gast_tore,0) > COALESCE(M.home_tore,0) THEN 3'
			. ' WHEN COALESCE(M.home_tore,0) = COALESCE(M.gast_tore,0) THEN 1 ELSE 0 END'
			. ' ELSE 0 END) AS pts,'
			. ' SUM(CASE WHEN M.home_verein = T.id THEN COALESCE(M.home_tore,0) - COALESCE(M.gast_tore,0)'
			. ' WHEN M.gast_verein = T.id THEN COALESCE(M.gast_tore,0) - COALESCE(M.home_tore,0) ELSE 0 END) AS gd,'
			. ' SUM(CASE WHEN M.home_verein=T.id THEN M.home_tore>M.gast_tore ELSE M.gast_tore>M.home_tore END) AS wins,'
			. ' SUM(M.home_tore=M.gast_tore) AS draws,'
			. ' SUM(CASE WHEN M.home_verein=T.id THEN M.home_tore ELSE M.gast_tore END) AS goals'
			. ' FROM verein T'
			. ' INNER JOIN spiel M ON (M.home_verein = T.id OR M.gast_verein = T.id)'
			. ' WHERE M.saison_id = ' . $seasonId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'"
			. $matchLeague
			. ' AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL'
			. " AND T.nationalteam = '0'"
			. ' AND ' . self::activeAwardLeagueSql('T.liga_id')
			. ' GROUP BY T.id, T.name'
			. ' HAVING pts > 0'
			. ' ORDER BY pts DESC, gd DESC, wins DESC, draws DESC, goals DESC, T.id ASC'
			. ' LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if ($row && (int) $row['pts'] > 0) {
			return array(
				'player_id' => 0,
				'team_id' => (int) $row['id'],
				'stat_line' => (int) $row['pts'] . ' Punkte',
			);
		}
		return null;
	}

	/**
	 * Klub des Jahres: 3-1-0 über alle nicht-Freundschaftsspiele der Saison (Liga + nationale/internationale Pokale).
	 */
	private static function qBestClubAllCompetitions(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		$teamSub = self::teamStatsSubquery($db, $seasonId, TRUE);
		$success = "(S.pts / GREATEST(1,S.maxpts) * 100)";
		$gdScore = "LEAST(100, GREATEST(0, 50 + (S.gd / GREATEST(1,S.matches) * 12)))";
		$intlScore = "LEAST(100, (S.intl_matches / GREATEST(1,S.matches)) * 180)";
		$score = "(($success * 0.70) + ($gdScore * 0.20) + ($intlScore * 0.10))";
		$sql = 'SELECT T.id, T.name, S.pts, S.maxpts, S.gd, S.matches, S.intl_matches, ' . $score . ' AS club_score'
			. ' FROM verein T'
			. ' INNER JOIN ' . $teamSub . ' S ON S.tid = T.id'
			. " WHERE T.nationalteam = '0'"
			. ' AND ' . self::activeAwardLeagueSql('T.liga_id')
			. ' AND S.matches > 0'
			. ' ORDER BY club_score DESC, (S.pts / GREATEST(1,S.maxpts)) DESC, S.gd DESC, T.id ASC'
			. ' LIMIT 1';
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if ($row && (float) $row['club_score'] > 0) {
			return array(
				'player_id' => 0,
				'team_id' => (int) $row['id'],
				'stat_line' => 'Club-Score: ' . number_format((float) $row['club_score'], 1, ',', '') . ' · ' . (int) $row['pts'] . '/' . (int) $row['maxpts'] . ' Punkte',
			);
		}
		return null;
	}

	private static function intlCupMatchWhere(DbConnection $db, $comp) {
		$comp = (string) $comp;
		if ($comp === 'cl') {
			$n = self::cfgVal('intcomp_cl_name', 'Champions League');
			$e = method_exists($db->connection, 'real_escape_string') ? $db->connection->real_escape_string($n) : addslashes($n);
			return "M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $e . "'";
		}
		if ($comp === 'el') {
			$n = self::cfgVal('intcomp_el_name', 'Europa League');
			$e = method_exists($db->connection, 'real_escape_string') ? $db->connection->real_escape_string($n) : addslashes($n);
			return "M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $e . "'";
		}
		if ($comp === 'ecl') {
			$name = $db->connection->real_escape_string(self::cfgVal('intcomp_ecl_name', 'Conference League'));
			return "M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $name . "'";
		}
		if ($comp === 'wm') {
			return "M.spieltyp = 'Pokalspiel' AND M.pokalname = 'Weltmeisterschaft'";
		}
		if ($comp === 'em') {
			return "M.spieltyp = 'Pokalspiel' AND M.pokalname = 'Europameisterschaft'";
		}
		return '1=0';
	}

	private static function computeInternationalAward(DbConnection $db, $seasonId, $code) {
		if (!preg_match('/^int_(cl|el|ecl|wm|em)_(sieger|spieler_turnier|offensive|defensive|torschuetze|vorlage|torwart|verteidiger|mittelfeld)$/', $code, $m)) {
			return null;
		}
		$comp = $m[1];
		$kind = $m[2];
		$cup = self::intlCupMatchWhere($db, $comp);
		$seasonId = (int) $seasonId;
		$seasonWhere = self::seasonIdPredicate($db, $seasonId, TRUE, 'M');
		$seasonIds = self::getCycleSeasonIds($db, $seasonId);
		$seasonIdsSql = implode(',', array_map('intval', count($seasonIds) ? $seasonIds : array($seasonId)));
		$min = 180;

		if ($kind === 'sieger') {
			if (in_array($comp,array('cl','el','ecl'),true) && RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'international_competition_archive'")) {
				$r = @$db->connection->query(
					'SELECT winner_team_id FROM international_competition_archive WHERE season_id IN (' . $seasonIdsSql . ')'
					. " AND competition_code = '" . $comp . "' LIMIT 1"
				);
				$row = $r ? $r->fetch_assoc() : null;
				if ($r) {
					$r->free();
				}
				if ($row && (int) $row['winner_team_id'] > 0) {
					return array(
						'player_id' => 0,
						'team_id' => (int) $row['winner_team_id'],
						'stat_line' => 'Sieger (Archiv)',
					);
				}
			}
			$r = @$db->connection->query(
				'SELECT M.home_verein,M.gast_verein,M.home_tore,M.gast_tore FROM spiel M WHERE ' . $seasonWhere
				. ' AND ' . $cup . " AND M.pokalrunde = 'Finale' AND M.berechnet = '1' ORDER BY M.id DESC LIMIT 1"
			);
			$fr = $r ? $r->fetch_assoc() : null;
			if ($r) {
				$r->free();
			}
			if ($fr) {
				$ht = (int) $fr['home_tore'];
				$gt = (int) $fr['gast_tore'];
				$tid = ($ht > $gt) ? (int) $fr['home_verein'] : (($gt > $ht) ? (int) $fr['gast_verein'] : 0);
				if ($tid > 0) {
					return array('player_id' => 0, 'team_id' => $tid, 'stat_line' => 'Finale');
				}
			}
			return null;
		}

		if ($kind === 'offensive') {
			$sql = 'SELECT T.id, T.name,'
				. ' SUM(CASE WHEN M.home_verein = T.id THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS gf'
				. ' FROM verein T INNER JOIN spiel M ON (M.home_verein = T.id OR M.gast_verein = T.id)'
				. ' WHERE ' . $seasonWhere . ' AND M.berechnet = \'1\' AND ' . $cup
				. ' GROUP BY T.id, T.name ORDER BY gf DESC, T.id ASC LIMIT 1';
			$r = @$db->connection->query($sql);
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) {
				$r->free();
			}
			if (!$row || (int) $row['gf'] < 1) {
				return null;
			}
			return array('player_id' => 0, 'team_id' => (int) $row['id'], 'stat_line' => (int) $row['gf'] . ' Tore (Turnier)');
		}

		if ($kind === 'defensive') {
			$sql = 'SELECT T.id, T.name,'
				. ' SUM(CASE WHEN M.home_verein = T.id THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS ga'
				. ' FROM verein T INNER JOIN spiel M ON (M.home_verein = T.id OR M.gast_verein = T.id)'
				. ' WHERE ' . $seasonWhere . ' AND M.berechnet = \'1\' AND ' . $cup
				. ' GROUP BY T.id, T.name ORDER BY ga ASC, T.id ASC LIMIT 1';
			$r = @$db->connection->query($sql);
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) {
				$r->free();
			}
			if (!$row) {
				return null;
			}
			return array('player_id' => 0, 'team_id' => (int) $row['id'], 'stat_line' => (int) $row['ga'] . ' Gegentore (Turnier)');
		}

		$posExtra = '';
		if ($kind === 'torwart') {
			$posExtra = " AND (B.position_main = 'T' OR B.position = 'Torwart') ";
		} elseif ($kind === 'verteidiger') {
			$posExtra = " AND B.position_main IN ('IV','LV','RV') ";
		} elseif ($kind === 'mittelfeld') {
			$posExtra = " AND B.position_main IN ('LM','RM','DM','ZM') ";
		}

		if ($kind === 'spieler_turnier' || $kind === 'torwart' || $kind === 'verteidiger' || $kind === 'mittelfeld') {
			$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, AVG(B.note) AS avgn, SUM(B.minuten_gespielt) AS mins
				FROM spiel_berechnung B
				INNER JOIN spiel M ON M.id = B.spiel_id
				WHERE $seasonWhere AND M.berechnet = '1' AND B.note > 0 AND B.minuten_gespielt > 0
				AND $cup
				$posExtra
				GROUP BY B.spieler_id, B.team_id
				HAVING mins >= $min
				ORDER BY avgn ASC, mins DESC, B.spieler_id ASC LIMIT 1";
			$r = @$db->connection->query($sql);
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) {
				$r->free();
			}
			if (!$row) {
				return null;
			}
			$note = round((float) $row['avgn'], 2);
			return array(
				'player_id' => (int) $row['pid'],
				'team_id' => (int) $row['tid'],
				'stat_line' => 'Note: ' . number_format($note, 2, ',', ''),
			);
		}

		if ($kind === 'torschuetze') {
			$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(B.tore) AS g, SUM(B.minuten_gespielt) AS mins
				FROM spiel_berechnung B INNER JOIN spiel M ON M.id = B.spiel_id
				WHERE $seasonWhere AND M.berechnet = '1' AND $cup
				GROUP BY B.spieler_id, B.team_id HAVING mins >= $min
				ORDER BY g DESC, mins DESC, B.spieler_id ASC LIMIT 1";
			$r = @$db->connection->query($sql);
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) {
				$r->free();
			}
			if (!$row || (int) $row['g'] < 1) {
				return null;
			}
			return array(
				'player_id' => (int) $row['pid'],
				'team_id' => (int) $row['tid'],
				'stat_line' => (int) $row['g'] . ' Tore (Turnier)',
			);
		}

		if ($kind === 'vorlage') {
			$sql = "SELECT B.spieler_id AS pid, B.team_id AS tid, SUM(COALESCE(B.assists,0)) AS a, SUM(B.minuten_gespielt) AS mins
				FROM spiel_berechnung B INNER JOIN spiel M ON M.id = B.spiel_id
				WHERE $seasonWhere AND M.berechnet = '1' AND $cup
				GROUP BY B.spieler_id, B.team_id HAVING mins >= $min
				ORDER BY a DESC, mins DESC, B.spieler_id ASC LIMIT 1";
			$r = @$db->connection->query($sql);
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) {
				$r->free();
			}
			if (!$row || (int) $row['a'] < 1) {
				return null;
			}
			return array(
				'player_id' => (int) $row['pid'],
				'team_id' => (int) $row['tid'],
				'stat_line' => (int) $row['a'] . ' Vorlagen (Turnier)',
			);
		}

		return null;
	}

	private static function cfgVal($key, $default = null) {
		try {
			if (function_exists('getConfig')) {
				return getConfig($key, $default);
			}
		} catch (Exception $e) {
			// ignore
		}
		return $default;
	}

	/**
	 * Benachrichtigungen, News, Marktwert-Bonus nach gespeichertem Award.
	 */
	private static function afterAwardEntryStored(WebSoccer $websoccer, DbConnection $db, $seasonId, $leagueId, $global,
			$code, $pid, $tid, $uid, $isManual) {
		$defs = self::getAwardDefinitions();
		$awardName = isset($defs[$code]['name']) ? $defs[$code]['name'] : $code;
		$seasonName = self::_seasonName($db, (int) $seasonId);
		self::recordAwardAssignedEvent($websoccer, $db, $seasonId, $seasonName, $leagueId, $global,
			$code, $awardName, $pid, $tid, $uid, $isManual);
	}

	/**
	 * Runs retryable award projections after the award entry and event exist.
	 */
	public static function applyAwardAssignedProjections(WebSoccer $websoccer, DbConnection $db, array $payload) {
		if ((int) self::cfgVal('halloffame_side_effects_enabled', 1) !== 1) return true;
		$code = (string) ($payload['award_code'] ?? '');
		$awardName = (string) ($payload['award_name'] ?? $code);
		$seasonId = (int) ($payload['season_id'] ?? 0);
		$seasonName = (string) ($payload['season_name'] ?? '');
		$leagueId = (int) ($payload['league_id'] ?? 0);
		$pid = (int) ($payload['player_id'] ?? 0);
		$tid = (int) ($payload['team_id'] ?? 0);
		$uid = (int) ($payload['user_id'] ?? 0);
		self::ensureHalloffameMessagesLoaded(null);

		if ($code === 'ballon_dor' && $pid > 0) {
			$pct = (int) self::cfgVal('halloffame_ballon_mv_percent', 5);
			if ($pct > 0) {
				self::applyBallonDorMarketValueBonus($db, $pid, $pct);
			}
		}

		if ((int) self::cfgVal('halloffame_notify_enabled', 1) === 1 && class_exists('NotificationsDataService')) {
			self::sendAwardNotifications($websoccer, $db, $awardName, $seasonId, $seasonName, $pid, $tid, $uid);
		}

		// Öffentliche Meldungen entstehen erst nach der vollständigen Berechnung als Zusammenfassung.
		return true;
	}

	private static function recordAwardAssignedEvent(WebSoccer $websoccer, DbConnection $db, $seasonId, $seasonName,
			$leagueId, $global, $code, $awardName, $pid, $tid, $uid, $isManual) {
		CoreDomainEventPublisherService::publishRequired(
			$websoccer,
			$db,
			DomainEventTypes::AWARD_ASSIGNED_V1,
			'award',
			(int) $seasonId,
			'award-assigned:' . (string) $code . ':season:' . (int) $seasonId
				. ':league:' . (int) $leagueId . ':manual:' . ($isManual ? '1' : '0')
				. ':winner:' . sha1((int) $pid . ':' . (int) $tid . ':' . (int) $uid),
			array(
				'award_code' => (string) $code,
				'award_name' => (string) $awardName,
				'season_id' => (int) $seasonId,
				'season_name' => (string) $seasonName,
				'league_id' => (int) $leagueId,
				'is_global' => (bool) $global,
				'is_manual' => (bool) $isManual,
				'player_id' => (int) $pid,
				'team_id' => (int) $tid,
				'user_id' => (int) $uid
			)
		);
	}

	private static function _seasonName(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return '';
		}
		$r = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (string) $row['name'] : '';
	}

	private static function applyBallonDorMarketValueBonus(DbConnection $db, $playerId, $percent) {
		$playerId = (int) $playerId;
		if ($playerId < 1 || $percent < 1) {
			return;
		}
		$r = $db->querySelect('verein_id, marktwert', 'spieler', 'id = %d', $playerId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return;
		}
		$old = max(0, (int) $row['marktwert']);
		$vid = (int) $row['verein_id'];
		$new = (int) round($old * (1 + $percent / 100.0));
		if ($new <= $old) {
			$new = $old + 1;
		}
		if (class_exists('MarketValueStrengthSystemService')) {
			$new = MarketValueStrengthSystemService::normalizeMarketValue($new);
			if ($new <= $old) {
				$new = MarketValueStrengthSystemService::normalizeMarketValue($old + 100);
			}
		}
		$db->queryUpdate(array('marktwert' => (string) $new), 'spieler', 'id = %d', $playerId);
		if (class_exists('PlayerMarketValueHistoryService')) {
			PlayerMarketValueHistoryService::recordSeniorChange($db, $playerId, $new, $vid);
		}
	}

	private static function resolveManagerUserIdForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$r = $db->querySelect('user_id, user_id_actual', 'verein', 'id = %d', $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return 0;
		}
		$u = (int) ($row['user_id_actual'] ?? 0);
		if ($u > 0) {
			return $u;
		}
		return (int) ($row['user_id'] ?? 0);
	}

	private static function getPlayerDisplayName(DbConnection $db, $playerId) {
		$r = $db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return '';
		}
		$kn = trim((string) ($row['kunstname'] ?? ''));
		if (strlen($kn)) {
			return $kn;
		}
		return trim((string) $row['vorname'] . ' ' . (string) $row['nachname']);
	}

	private static function getTeamName(DbConnection $db, $teamId) {
		$r = $db->querySelect('name', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (string) $row['name'] : '';
	}

	private static function firstAdminId(DbConnection $db) {
		$r = @$db->connection->query('SELECT id FROM `admin` ORDER BY id ASC LIMIT 1');
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		return $row ? (int) $row['id'] : 0;
	}

	private static function firstUserId(DbConnection $db) {
		$r = @$db->connection->query('SELECT id FROM `user` ORDER BY id ASC LIMIT 1');
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		return $row ? (int) $row['id'] : 0;
	}

	private static function resolveNewsLigaId(DbConnection $db, $entryLeagueId, $pid, $tid) {
		$lid = (int) $entryLeagueId;
		if ($lid > 0) {
			return $lid;
		}
		if ($pid > 0) {
			$r = $db->querySelect('V.liga_id', 'spieler P INNER JOIN verein V ON V.id = P.verein_id', 'P.id = %d', (int) $pid, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) $row['liga_id'] > 0) {
				return (int) $row['liga_id'];
			}
		}
		if ($tid > 0) {
			$r = $db->querySelect('liga_id', 'verein', 'id = %d', (int) $tid, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) $row['liga_id'] > 0) {
				return (int) $row['liga_id'];
			}
		}
		return 0;
	}

	private static function sendAwardNotifications(WebSoccer $websoccer, DbConnection $db, $awardName, $seasonId, $seasonName, $pid, $tid, $uid) {
		$targetPage = 'halloffame';
		$targetQs = 'tab=league&season_id=' . (int) $seasonId;
		$type = 'halloffame_award';

		if ((int) $uid > 0 && (int) $pid < 1) {
			NotificationsDataService::createNotification($websoccer, $db, (int) $uid, 'halloffame_notify_manager_award',
				array('award' => $awardName, 'season' => $seasonName),
				$type, $targetPage, $targetQs, NULL);
			return;
		}
		if ((int) $pid > 0) {
			if ($tid < 1) {
				$r = $db->querySelect('verein_id', 'spieler', 'id = %d', (int) $pid, 1);
				$row = $r->fetch_array();
				$r->free();
				$tid = $row ? (int) $row['verein_id'] : 0;
			}
			$muid = self::resolveManagerUserIdForTeam($db, $tid);
			$pname = self::getPlayerDisplayName($db, (int) $pid);
			if ($muid > 0) {
				NotificationsDataService::createNotification($websoccer, $db, $muid, 'halloffame_notify_club_player_award',
					array('award' => $awardName, 'season' => $seasonName, 'player' => $pname),
					$type, $targetPage, $targetQs, $tid > 0 ? $tid : NULL);
			}
			return;
		}
		if ((int) $tid > 0 && (int) $uid < 1) {
			$muid = self::resolveManagerUserIdForTeam($db, (int) $tid);
			$tname = self::getTeamName($db, (int) $tid);
			if ($muid > 0) {
				NotificationsDataService::createNotification($websoccer, $db, $muid, 'halloffame_notify_club_award',
					array('award' => $awardName, 'season' => $seasonName, 'club' => $tname),
					$type, $targetPage, $targetQs, (int) $tid);
			}
		}
	}

	private static function publishWebsiteNewsIfPossible(DbConnection $db, $awardName, $seasonName, $pid, $tid, $uid) {
		$aid = self::firstAdminId($db);
		if ($aid < 1) {
			return;
		}
		$winner = '';
		if ($pid > 0) {
			$winner = self::getPlayerDisplayName($db, $pid);
		} elseif ($uid > 0) {
			$ur = $db->querySelect('nick', 'user', 'id = %d', (int) $uid, 1);
			$u = $ur->fetch_array();
			if ($ur) {
				$ur->free();
			}
			$winner = $u ? (string) $u['nick'] : '';
		} elseif ($tid > 0) {
			$winner = self::getTeamName($db, $tid);
		}
		if (!strlen($winner)) {
			return;
		}
		$title = function_exists('getMessage') ? getMessage('halloffame_news_website_title') : 'Hall of Fame';
		$title = str_replace(array('{award}', '{season}'), array($awardName, $seasonName), $title);
		$title = substr($title, 0, 100);
		$body = function_exists('getMessage') ? getMessage('halloffame_news_website_body') : '{winner} – {award} ({season}).';
		$body = str_replace(array('{winner}', '{award}', '{season}'), array($winner, $awardName, $seasonName), $body);
		$db->queryInsert(array(
			'datum' => (string) getNowAsTimestamp(),
			'autor_id' => (string) $aid,
			'titel' => $title,
			'nachricht' => $body,
			'status' => '1',
		), 'news');
	}

	private static function publishLeagueNewsIfPossible(DbConnection $db, $awardName, $seasonName, $entryLeagueId, $pid, $tid, $uid) {
		$ligaId = self::resolveNewsLigaId($db, $entryLeagueId, $pid, $tid);
		if ($ligaId < 1) {
			return;
		}
		$r = $db->querySelect('league_leader_user_id', 'liga', 'id = %d', $ligaId, 1);
		$lrow = $r->fetch_array();
		$r->free();
		$author = $lrow && (int) ($lrow['league_leader_user_id'] ?? 0) > 0
			? (int) $lrow['league_leader_user_id'] : self::firstUserId($db);
		if ($author < 1) {
			return;
		}
		$winner = '';
		if ($pid > 0) {
			$winner = self::getPlayerDisplayName($db, $pid);
		} elseif ($uid > 0) {
			$ur = $db->querySelect('nick', 'user', 'id = %d', (int) $uid, 1);
			$u = $ur->fetch_array();
			if ($ur) {
				$ur->free();
			}
			$winner = $u ? (string) $u['nick'] : '';
		} elseif ($tid > 0) {
			$winner = self::getTeamName($db, $tid);
		}
		if (!strlen($winner)) {
			return;
		}
		$title = function_exists('getMessage') ? getMessage('halloffame_news_league_title') : '{award}';
		$title = str_replace(array('{award}', '{season}'), array($awardName, $seasonName), $title);
		$body = function_exists('getMessage') ? getMessage('halloffame_news_league_body') : '';
		$body = str_replace(array('{winner}', '{award}', '{season}'), array($winner, $awardName, $seasonName), $body);
		$blocks = array(array(
			'type' => 'text',
			'content' => array('body' => $body),
		));
		LeagueNewsDataService::insertAutomatedNewsArticle($db, $ligaId, $title, 'saison_analyse', $blocks, $author);
	}
}
