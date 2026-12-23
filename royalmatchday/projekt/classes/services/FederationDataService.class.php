<?php

class FederationDataService {

	private static $_bootstrapped = false;
	private static $_schemaChecked = false;
	private static $_fundTransactionGroup = '';
	private const TABLE_FUND = 'federation_fund';
	private const TABLE_FUND_TX = 'federation_fund_transaction';

	public static function bootstrap(DbConnection $db) {
		if (self::$_bootstrapped) {
			return;
		}

		self::ensureSchema($db);
		self::ensureInitialFederations($db);
		self::ensureInitialCountries($db);
		self::ensureInitialCompetitions($db);
		self::ensureInitialRules($db);
		self::assignLeaguesToFederations($db);
		self::ensureDefaultMessageTemplates($db);

		self::$_bootstrapped = true;
	}

	/**
	 * Self-heal helper:
	 * Ensures federation seed data exists even when a previous migration/cache state left tables empty.
	 */
	public static function ensureSeedData(DbConnection $db) {
		self::ensureSchema($db);
		$count = 0;
		if (self::_hasTable($db, 'federation')) {
			$res = $db->connection->query("SELECT COUNT(*) AS c FROM `federation`");
			$row = $res ? $res->fetch_assoc() : null;
			if ($res) {
				$res->free();
			}
			$count = (int) ($row['c'] ?? 0);
		}

		if ($count < 1) {
			self::ensureInitialFederations($db);
			self::ensureInitialCountries($db);
			self::ensureInitialCompetitions($db);
			self::ensureInitialRules($db);
			self::assignLeaguesToFederations($db);
			self::ensureDefaultMessageTemplates($db);
		}
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaChecked) {
			return;
		}

		if (!self::_hasTable($db, 'federation')) {
			$db->connection->query(
				"CREATE TABLE `federation` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`name` varchar(100) NOT NULL,
					`code` varchar(20) NOT NULL,
					`federation_type` enum('global','continental','national') NOT NULL,
					`parent_id` int(10) DEFAULT NULL,
					`country_code` varchar(8) DEFAULT NULL,
					`country_name` varchar(80) DEFAULT NULL,
					`logo` varchar(255) DEFAULT NULL,
					`strictness` tinyint(3) NOT NULL DEFAULT 50,
					`financial_control` tinyint(3) NOT NULL DEFAULT 50,
					`activity` tinyint(3) NOT NULL DEFAULT 50,
					`is_system` tinyint(1) NOT NULL DEFAULT 1,
					`created_at` int(11) NOT NULL DEFAULT 0,
					`updated_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					UNIQUE KEY `uniq_federation_code` (`code`),
					KEY `idx_federation_parent` (`parent_id`),
					KEY `idx_federation_type` (`federation_type`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		} elseif (!self::_hasColumn($db, 'federation', 'logo')) {
			$db->connection->query("ALTER TABLE `federation` ADD COLUMN `logo` varchar(255) DEFAULT NULL");
		}

		if (!self::_hasTable($db, 'federation_country')) {
			$db->connection->query(
				"CREATE TABLE `federation_country` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`name` varchar(80) NOT NULL,
					`country_code` varchar(8) NOT NULL,
					`continental_federation_id` int(10) DEFAULT NULL,
					`national_federation_id` int(10) DEFAULT NULL,
					PRIMARY KEY (`id`),
					UNIQUE KEY `uniq_fc_country_code` (`country_code`),
					KEY `idx_fc_continental` (`continental_federation_id`),
					KEY `idx_fc_national` (`national_federation_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}

		if (!self::_hasTable($db, 'federation_competition')) {
			$db->connection->query(
				"CREATE TABLE `federation_competition` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`name` varchar(120) NOT NULL,
					`competition_type` varchar(40) NOT NULL DEFAULT 'cup',
					`federation_id` int(10) NOT NULL,
					`created_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					KEY `idx_fcomp_federation` (`federation_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
		if (!self::_hasTable($db, 'federation_rule')) {
			$db->connection->query(
				"CREATE TABLE `federation_rule` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`federation_id` int(10) NOT NULL,
					`rule_key` varchar(60) NOT NULL,
					`rule_value` varchar(255) NOT NULL,
					`updated_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					UNIQUE KEY `uniq_federation_rule` (`federation_id`,`rule_key`),
					KEY `idx_federation_rule_fed` (`federation_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
		if (!self::_hasTable($db, 'federation_social_event')) {
			$db->connection->query(
				"CREATE TABLE `federation_social_event` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`federation_id` int(10) NOT NULL,
					`event_type` varchar(32) NOT NULL,
					`title` varchar(150) NOT NULL,
					`message` varchar(600) NOT NULL,
					`created_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					KEY `idx_fse_created` (`created_at`),
					KEY `idx_fse_federation` (`federation_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}

		if (!self::_hasColumn($db, 'liga', 'federation_id')) {
			$db->connection->query("ALTER TABLE `liga` ADD COLUMN `federation_id` int(10) DEFAULT NULL");
		}
		if (!self::_hasColumn($db, 'liga', 'country_code')) {
			$db->connection->query("ALTER TABLE `liga` ADD COLUMN `country_code` varchar(8) DEFAULT NULL");
		}
		if (!self::_hasIndex($db, 'liga', 'idx_liga_federation_id')) {
			$db->connection->query("ALTER TABLE `liga` ADD INDEX `idx_liga_federation_id` (`federation_id`)");
		}
		if (!self::_hasIndex($db, 'liga', 'idx_liga_country_code')) {
			$db->connection->query("ALTER TABLE `liga` ADD INDEX `idx_liga_country_code` (`country_code`)");
		}

		if (!self::_hasTable($db, 'federation_message_template')) {
			$db->connection->query(
				"CREATE TABLE `federation_message_template` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`template_key` varchar(80) NOT NULL,
					`category` varchar(40) NOT NULL DEFAULT 'general',
					`locale` varchar(5) NOT NULL DEFAULT 'de',
					`title` varchar(255) NOT NULL DEFAULT '',
					`body` mediumtext NOT NULL,
					`updated_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					UNIQUE KEY `uniq_fmt_key_locale` (`template_key`,`locale`),
					KEY `idx_fmt_cat` (`category`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}

		if (!self::_hasTable($db, 'federation_event_log')) {
			$db->connection->query(
				"CREATE TABLE `federation_event_log` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`federation_id` int(10) NOT NULL,
					`federation_name` varchar(120) NOT NULL,
					`category` varchar(40) NOT NULL DEFAULT 'general',
					`message_text` mediumtext NOT NULL,
					`template_key` varchar(80) DEFAULT NULL,
					`league_id` int(10) DEFAULT NULL,
					`club_id` int(10) DEFAULT NULL,
					`country_code` varchar(8) DEFAULT NULL,
					`match_id` int(10) DEFAULT NULL,
					`season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0,
					`created_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					KEY `idx_fel_created` (`created_at`),
					KEY `idx_fel_country` (`country_code`),
					KEY `idx_fel_fed` (`federation_id`),
					KEY `idx_fel_cat` (`category`),
					KEY `idx_fel_season` (`season_cycle_id`,`created_at`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
		if (!self::_hasTable($db, self::TABLE_FUND)) {
			$db->connection->query(
				"CREATE TABLE `" . self::TABLE_FUND . "` (
					`federation_id` int(10) NOT NULL,
					`balance` bigint(20) NOT NULL DEFAULT 0,
					`updated_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`federation_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
		if (!self::_hasTable($db, self::TABLE_FUND_TX)) {
			$db->connection->query(
				"CREATE TABLE `" . self::TABLE_FUND_TX . "` (
					`id` int(10) NOT NULL AUTO_INCREMENT,
					`federation_id` int(10) NOT NULL,
					`league_id` int(10) NOT NULL DEFAULT 0,
					`source_club_id` int(10) NOT NULL DEFAULT 0,
					`target_club_id` int(10) NOT NULL DEFAULT 0,
					`tx_type` varchar(40) NOT NULL DEFAULT 'general',
					`amount_total` bigint(20) NOT NULL DEFAULT 0,
					`amount_payout` bigint(20) NOT NULL DEFAULT 0,
					`amount_sink` bigint(20) NOT NULL DEFAULT 0,
					`description` varchar(255) DEFAULT NULL,
					`season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0,
					`transaction_group` varchar(64) NOT NULL DEFAULT '',
					`created_at` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`id`),
					KEY `idx_fft_fed` (`federation_id`,`created_at`),
					KEY `idx_fft_league` (`league_id`,`created_at`),
					KEY `idx_fft_type` (`tx_type`,`created_at`),
					KEY `idx_fft_season` (`season_cycle_id`,`created_at`),
					KEY `idx_fft_group` (`transaction_group`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8"
			);
		}
		if (!self::_hasColumn($db, 'federation_event_log', 'season_cycle_id')) {
			$db->connection->query("ALTER TABLE `federation_event_log` ADD COLUMN `season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0 AFTER `match_id`");
		}
		if (!self::_hasIndex($db, 'federation_event_log', 'idx_fel_season')) {
			$db->connection->query("ALTER TABLE `federation_event_log` ADD INDEX `idx_fel_season` (`season_cycle_id`,`created_at`)");
		}
		if (!self::_hasColumn($db, self::TABLE_FUND_TX, 'season_cycle_id')) {
			$db->connection->query("ALTER TABLE `" . self::TABLE_FUND_TX . "` ADD COLUMN `season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0 AFTER `description`");
		}
		if (!self::_hasColumn($db, self::TABLE_FUND_TX, 'transaction_group')) {
			$db->connection->query("ALTER TABLE `" . self::TABLE_FUND_TX . "` ADD COLUMN `transaction_group` varchar(64) NOT NULL DEFAULT '' AFTER `season_cycle_id`");
		}
		if (!self::_hasIndex($db, self::TABLE_FUND_TX, 'idx_fft_season')) {
			$db->connection->query("ALTER TABLE `" . self::TABLE_FUND_TX . "` ADD INDEX `idx_fft_season` (`season_cycle_id`,`created_at`)");
		}
		if (!self::_hasIndex($db, self::TABLE_FUND_TX, 'idx_fft_group')) {
			$db->connection->query("ALTER TABLE `" . self::TABLE_FUND_TX . "` ADD INDEX `idx_fft_group` (`transaction_group`)");
		}
		if (self::_hasTable($db, 'season_cycle')) {
			$db->connection->query("UPDATE `federation_event_log` E SET E.season_cycle_id=COALESCE((SELECT C.id FROM `season_cycle` C WHERE C.start_date>0 AND C.start_date<=E.created_at AND (C.completed_at=0 OR C.completed_at>=E.created_at) ORDER BY C.start_date DESC LIMIT 1),0) WHERE E.season_cycle_id=0");
			$db->connection->query("UPDATE `" . self::TABLE_FUND_TX . "` T SET T.season_cycle_id=COALESCE((SELECT C.id FROM `season_cycle` C WHERE C.start_date>0 AND C.start_date<=T.created_at AND (C.completed_at=0 OR C.completed_at>=T.created_at) ORDER BY C.start_date DESC LIMIT 1),0) WHERE T.season_cycle_id=0");
		}

		self::$_schemaChecked = true;

		if (defined('UPLOAD_FOLDER')) {
			$dir = rtrim((string) UPLOAD_FOLDER, '/\\') . DIRECTORY_SEPARATOR . 'federation';
			if (!is_dir($dir)) {
				@mkdir($dir, 0755, true);
			}
		}
	}

	private static function ensureInitialFederations(DbConnection $db) {
		$now = time();
		$all = self::_getFederationDefinitions();

		foreach ($all as $definition) {
			$existing = self::_getFederationByCode($db, $definition['code']);
			if ($existing) {
				continue;
			}

			$parentId = null;
			if (strlen((string) $definition['parent_code'])) {
				$parent = self::_getFederationByCode($db, $definition['parent_code']);
				$parentId = $parent ? (int) $parent['id'] : null;
			}

			$columns = array(
				'name' => $definition['name'],
				'code' => $definition['code'],
				'federation_type' => $definition['federation_type'],
				'parent_id' => $parentId,
				'country_code' => $definition['country_code'],
				'country_name' => $definition['country_name'],
				'strictness' => (string) $definition['strictness'],
				'financial_control' => (string) $definition['financial_control'],
				'activity' => (string) $definition['activity'],
				'is_system' => '1',
				'created_at' => (string) $now,
				'updated_at' => (string) $now
			);
			$db->queryInsert($columns, 'federation');
		}
	}

	private static function ensureInitialCountries(DbConnection $db) {
		$countries = self::_getCountryDefinitions();
		foreach ($countries as $country) {
			$national = self::_getFederationByCode($db, $country['national_code']);
			$continental = self::_getFederationByCode($db, $country['continental_code']);
			if (!$national || !$continental) {
				continue;
			}

			$escapedCode = $db->connection->real_escape_string($country['country_code']);
			$result = $db->connection->query("SELECT `id` FROM `federation_country` WHERE `country_code` = '" . $escapedCode . "' LIMIT 1");
			$row = $result ? $result->fetch_assoc() : null;
			if ($result) {
				$result->free();
			}

			if ($row) {
				$db->connection->query(
					"UPDATE `federation_country`
					 SET `name` = '" . $db->connection->real_escape_string($country['name']) . "',
						 `continental_federation_id` = " . (int) $continental['id'] . ",
						 `national_federation_id` = " . (int) $national['id'] . "
					 WHERE `id` = " . (int) $row['id']
				);
				continue;
			}

			$columns = array(
				'name' => $country['name'],
				'country_code' => $country['country_code'],
				'continental_federation_id' => (string) $continental['id'],
				'national_federation_id' => (string) $national['id']
			);
			$db->queryInsert($columns, 'federation_country');
		}
	}

	private static function assignLeaguesToFederations(DbConnection $db) {
		$map = self::_getLeagueMap();
		$result = $db->querySelect('id,name,land,is_reserve', 'liga', '1=1');
		while ($league = $result->fetch_array()) {
			if ((int) $league['is_reserve'] === 1) {
				continue;
			}
			$normalizedName = self::_normalize((string) $league['name']);
			if (!isset($map[$normalizedName])) {
				continue;
			}

			$countryCode = $map[$normalizedName]['country_code'];
			$federation = self::_getFederationByCode($db, $map[$normalizedName]['national_code']);
			if (!$federation) {
				continue;
			}

			$db->connection->query(
				"UPDATE `liga`
				 SET `federation_id` = " . (int) $federation['id'] . ",
					 `country_code` = '" . $db->connection->real_escape_string($countryCode) . "'
				 WHERE `id` = " . (int) $league['id']
			);
		}
		$result->free();
	}

	private static function ensureInitialCompetitions(DbConnection $db) {
		$now = time();
		$competitions = self::_getCompetitionDefinitions();
		foreach ($competitions as $competition) {
			$federation = self::_getFederationByCode($db, $competition['federation_code']);
			if (!$federation) {
				continue;
			}

			$escapedName = $db->connection->real_escape_string($competition['name']);
			$result = $db->connection->query(
				"SELECT `id` FROM `federation_competition`
				 WHERE `name` = '" . $escapedName . "'
				   AND `federation_id` = " . (int) $federation['id'] . "
				 LIMIT 1"
			);
			$exists = ($result && $result->num_rows > 0);
			if ($result) {
				$result->free();
			}
			if ($exists) {
				continue;
			}

			$columns = array(
				'name' => $competition['name'],
				'competition_type' => $competition['competition_type'],
				'federation_id' => (string) $federation['id'],
				'created_at' => (string) $now
			);
			$db->queryInsert($columns, 'federation_competition');
		}
	}

	private static function ensureInitialRules(DbConnection $db) {
		if (self::_hasTable($db, 'federation_rule')) {
			$db->connection->query(
				"DELETE FROM `federation_rule` WHERE `rule_key` IN ('infrastructure_min_level','license_required','stadium_safety_min')"
			);
		}
		$now = time();
		$rules = self::_getDefaultRules();
		$federations = self::getFederations($db);
		foreach ($federations as $federation) {
			$federationId = (int) $federation['id'];
			foreach ($rules as $ruleKey => $defaultValue) {
				$escapedRuleKey = $db->connection->real_escape_string($ruleKey);
				$result = $db->connection->query(
					"SELECT `id` FROM `federation_rule`
					 WHERE `federation_id` = " . $federationId . "
					   AND `rule_key` = '" . $escapedRuleKey . "'
					 LIMIT 1"
				);
				$exists = ($result && $result->num_rows > 0);
				if ($result) {
					$result->free();
				}
				if ($exists) {
					continue;
				}
				$db->queryInsert(array(
					'federation_id' => (string) $federationId,
					'rule_key' => $ruleKey,
					'rule_value' => (string) $defaultValue,
					'updated_at' => (string) $now
				), 'federation_rule');
			}
		}
	}

	private static function ensureDefaultMessageTemplates(DbConnection $db) {
		if (!self::_hasTable($db, 'federation_message_template')) {
			return;
		}
		$now = time();
		$defaults = array(
			array(
				'template_key' => 'sportgericht_points',
				'category' => 'sportgericht',
				'locale' => 'de',
				'title' => 'Punktabzug',
				'body' => 'Das Sportgericht des {verband} hat entschieden, dass dem {ma1} {punkte} Punkte abgezogen werden.'
			),
			array(
				'template_key' => 'sportgericht_fine',
				'category' => 'sportgericht',
				'locale' => 'de',
				'title' => 'Geldstrafe',
				'body' => '{verband} verhängt eine Geldstrafe in Höhe von {betrag} €.'
			),
			array(
				'template_key' => 'infrastructure_license_denied',
				'category' => 'infrastructure',
				'locale' => 'de',
				'title' => 'Lizenz verweigert',
				'body' => 'Der {verband} verweigert die Lizenz für die kommende Saison.'
			),
			array(
				'template_key' => 'infrastructure_stadium_uefa',
				'category' => 'infrastructure',
				'locale' => 'de',
				'title' => 'Stadion (international)',
				'body' => 'Die UEFA lässt das Stadion nicht für internationale Spiele zu.'
			),
			array(
				'template_key' => 'tax_annual',
				'category' => 'tax',
				'locale' => 'de',
				'title' => 'Jährliche Verbandsabgabe',
				'body' => 'Der {verband} erhebt die jährliche Abgabe in Höhe von {betrag} €.'
			),
			array(
				'template_key' => 'insolvency_administration',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Zwangsverwaltung',
				'body' => 'Der {verband} hat den Verein unter Zwangsverwaltung gestellt. Es gilt eine Transfersperre sowie ein Verbot von Vertragsverhandlungen.'
			),
			array(
				'template_key' => 'insolvency_transfer_ban_imposed',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Transfersperre',
				'body' => 'Der {verband} verhängt gegen {ma1} eine Transfersperre.'
			),
			array(
				'template_key' => 'insolvency_transfer_ban_lifted',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Transfersperre aufgehoben',
				'body' => 'Der {verband} hebt die Transfersperre für {ma1} auf.'
			),
			array(
				'template_key' => 'insolvency_ultimatum_started',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Ultimatum',
				'body' => 'Der {verband} setzt dem {ma1} ein Ultimatum bis {ma2}. In dieser Zeit gilt Transfersperre und Kreditverbot.'
			),
			array(
				'template_key' => 'insolvency_ultimatum_expired',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Ultimatum abgelaufen',
				'body' => 'Das Ultimatum für {ma1} ist abgelaufen. Der {verband} greift nun ein.'
			),
			array(
				'template_key' => 'insolvency_players_auctioned',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Spieler freigegeben',
				'body' => 'Der {verband} hat Spieler von {ma1} freigegeben. Diese werden über Auktionen angeboten.'
			),
			array(
				'template_key' => 'insolvency_rescued',
				'category' => 'insolvency',
				'locale' => 'de',
				'title' => 'Entwarnung',
				'body' => '{ma1} hat die finanziellen Auflagen erfüllt. Der {verband} hebt die Transfersperre/Zwangsverwaltung auf.'
			),
			array(
				'template_key' => 'nationalteam_draw_wc',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Weltmeisterschaft ausgelost',
				'body' => 'Die FIFA hat die Weltmeisterschaft ausgelost und terminiert.'
			),
			array(
				'template_key' => 'nationalteam_draw_ec',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Europameisterschaft ausgelost',
				'body' => 'Die UEFA hat die Europameisterschaft ausgelost und terminiert.'
			),
			array(
				'template_key' => 'nationalteam_pool_income',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Turnier-Pool',
				'body' => '{verband} hat für {ma1} einen Teilnahmegebühr-Pool in Höhe von {betrag} € aufgebaut.'
			),
			array(
				'template_key' => 'nationalteam_participation_fee_payout',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Teilnahmegebühr ausgezahlt',
				'body' => '{verband} hat die Teilnahmegebühr für {ma1} nach dem Finale gleichmäßig an alle Teilnehmer ausgeschüttet.'
			),
			array(
				'template_key' => 'competition_excluded',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Ausschluss',
				'body' => '{verband} schließt den Verein aus dem Wettbewerb aus.'
			),
			array(
				'template_key' => 'investigation',
				'category' => 'social',
				'locale' => 'de',
				'title' => 'Untersuchung',
				'body' => 'Offiziell: Der {verband} hat eine Untersuchung eingeleitet.'
			),
			array(
				'template_key' => 'fund_income',
				'category' => 'tax',
				'locale' => 'de',
				'title' => 'Verbandskasse: Einnahme',
				'body' => '{verband} verbucht {betrag} € als Einnahme in die Verbandskasse ({liga}).'
			),
			array(
				'template_key' => 'fund_redistribution',
				'category' => 'tax',
				'locale' => 'de',
				'title' => 'Verbandskasse: Umverteilung',
				'body' => '{verband} verteilt {betrag} € aus der Verbandskasse in {liga} um.'
			),
			array(
				'template_key' => 'fund_admin_sink',
				'category' => 'tax',
				'locale' => 'de',
				'title' => 'Verbandskasse: Verwaltung',
				'body' => '{verband} verwendet {betrag} € fuer Verwaltung/Buerokratie.'
			),
			array(
				'template_key' => 'fund_youth_support',
				'category' => 'social',
				'locale' => 'de',
				'title' => 'Verband foerdert Jugend',
				'body' => '{verband} startet ein Jugendfoerderprogramm und stellt {betrag} € bereit.'
			),
			array(
				'template_key' => 'fund_prize_boost',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Preisgeld erhoeht',
				'body' => '{verband} erhoeht Preisgelder und schuettet {betrag} € aus.'
			),
			array(
				'template_key' => 'intcomp_prize_payout',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Preisgelder ausgezahlt',
				'body' => 'Die {verband} hat die Praemien fuer den Wettbewerb und seine jeweilige Runde ausgezahlt.'
			),
			array(
				'template_key' => 'intcomp_draw',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Auslosung & Terminierung',
				'body' => 'Die {verband} hat die naechste Runde ausgelost und terminiert.'
			),
			array(
				'template_key' => 'fifa_share_received',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'FIFA-Anteil erhalten',
				'body' => 'Die FIFA erhaelt {betrag} € als Anteil aus Einnahmen von {ma1}.'
			),
			array(
				'template_key' => 'intcomp_pool_income',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'Wettbewerbspool aufgebaut',
				'body' => '{verband} hat fuer {ma1} einen Einnahmepool von {betrag} € aufgebaut.'
			),
			array(
				'template_key' => 'fifa_global_income',
				'category' => 'competition',
				'locale' => 'de',
				'title' => 'FIFA globale Einnahmen',
				'body' => 'Die FIFA verbucht globale Saison-Einnahmen in Hoehe von {betrag} €.'
			),
			array(
				'template_key' => 'tv_rights_contract',
				'category' => 'social',
				'locale' => 'de',
				'title' => 'TV-Rechte neu vergeben',
				'body' => '{verband} hat den TV-Vertrag fuer {ma1} neu vergeben. Partner: {ma2}. Jahreswert: {betrag} €.'
			),
			array(
				'template_key' => 'tv_rights_payout',
				'category' => 'social',
				'locale' => 'de',
				'title' => 'TV-Rechte ausgezahlt',
				'body' => '{verband} hat TV-Gelder fuer {ma1} ausgezahlt. Gesamtbetrag: {betrag} €.'
			)
		);
		foreach ($defaults as $tpl) {
			$key = $db->connection->real_escape_string($tpl['template_key']);
			$loc = $db->connection->real_escape_string($tpl['locale']);
			$res = $db->connection->query(
				"SELECT `id` FROM `federation_message_template` WHERE `template_key` = '" . $key . "' AND `locale` = '" . $loc . "' LIMIT 1"
			);
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if ($exists) {
				continue;
			}
			$db->queryInsert(array(
				'template_key' => $tpl['template_key'],
				'category' => $tpl['category'],
				'locale' => $tpl['locale'],
				'title' => $tpl['title'],
				'body' => $tpl['body'],
				'updated_at' => (string) $now
			), 'federation_message_template');
		}
	}

	public static function getFederations(DbConnection $db) {
		self::ensureSchema($db);
		$federations = array();
		$result = $db->querySelect('*', 'federation', '1=1 ORDER BY FIELD(federation_type,\'global\',\'continental\',\'national\'), name ASC');
		while ($row = $result->fetch_array()) {
			$federations[] = $row;
		}
		$result->free();
		return $federations;
	}

	public static function getFederationFundBalance(DbConnection $db, $federationId) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		if ($federationId < 1) {
			return 0;
		}
		self::ensureFundRow($db, $federationId);
		$r = $db->querySelect('balance', self::TABLE_FUND, 'federation_id = %d', $federationId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['balance'] ?? 0);
	}

	public static function creditFederationFund(DbConnection $db, $federationId, $amount, $txType, $description = '', $leagueId = 0, $sourceClubId = 0, $targetClubId = 0, $amountPayout = 0, $amountSink = 0) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		$amount = max(0, (int) $amount);
		if ($federationId < 1 || $amount < 1) {
			return;
		}
		$ownsTransactionGroup = self::beginFundTransactionGroup();
		self::ensureFundRow($db, $federationId);
		$current = self::getFederationFundBalance($db, $federationId);
		$db->queryUpdate(
			array('balance' => (string) ($current + $amount), 'updated_at' => (string) time()),
			self::TABLE_FUND,
			'federation_id = %d',
			$federationId
		);
		self::logFederationFundTransaction($db, array(
			'federation_id' => $federationId,
			'league_id' => (int) $leagueId,
			'source_club_id' => (int) $sourceClubId,
			'target_club_id' => (int) $targetClubId,
			'tx_type' => (string) $txType,
			'amount_total' => $amount,
			'amount_payout' => (int) $amountPayout,
			'amount_sink' => (int) $amountSink,
			'description' => $description
		));
		self::autoRouteUpstreamOnIncome($db, $federationId, $amount, (string) $txType, (string) $description);
		self::endFundTransactionGroup($ownsTransactionGroup);
	}

	public static function debitFederationFund(DbConnection $db, $federationId, $amount, $txType, $description = '', $leagueId = 0, $sourceClubId = 0, $targetClubId = 0, $amountPayout = 0, $amountSink = 0) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		$amount = max(0, (int) $amount);
		if ($federationId < 1 || $amount < 1) {
			return 0;
		}
		$ownsTransactionGroup = self::beginFundTransactionGroup();
		self::ensureFundRow($db, $federationId);
		$current = self::getFederationFundBalance($db, $federationId);
		$effective = min($current, $amount);
		if ($effective < 1) {
			self::endFundTransactionGroup($ownsTransactionGroup);
			return 0;
		}
		$db->queryUpdate(
			array('balance' => (string) ($current - $effective), 'updated_at' => (string) time()),
			self::TABLE_FUND,
			'federation_id = %d',
			$federationId
		);
		self::logFederationFundTransaction($db, array(
			'federation_id' => $federationId,
			'league_id' => (int) $leagueId,
			'source_club_id' => (int) $sourceClubId,
			'target_club_id' => (int) $targetClubId,
			'tx_type' => (string) $txType,
			'amount_total' => 0 - $effective,
			'amount_payout' => (int) $amountPayout,
			'amount_sink' => (int) $amountSink,
			'description' => $description
		));
		self::endFundTransactionGroup($ownsTransactionGroup);
		return $effective;
	}

	public static function distributeIncomeWithSink(WebSoccer $websoccer, DbConnection $db, $federationId, $leagueId, $sourceClubId, $incomeAmount, $incomeType, $subjectText, $excludeTeamIds = array(), bool $transactional = false) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		$leagueId = (int) $leagueId;
		$sourceClubId = (int) $sourceClubId;
		$incomeAmount = max(0, (int) $incomeAmount);
		if ($federationId < 1 || $leagueId < 1 || $incomeAmount < 1) {
			return array('income' => 0, 'payout' => 0, 'sink' => 0);
		}
		$ownsTransactionGroup = self::beginFundTransactionGroup();
        try {

		$rules = self::getFederationRulesByFederationId($db, $federationId);
		// Sonderfall: Steuern sind reine Abgabe, keine Sofort-Umverteilung.
		if ($incomeType === 'income_tax') {
			$payoutAmount = 0;
			$sinkAmount = $incomeAmount;
		} else {
			$payoutPct = (int) (string) ($rules['fund_payout_pct'] ?? '70');
			$sinkPct = (int) (string) ($rules['fund_sink_pct'] ?? (string) (100 - $payoutPct));
			$payoutPct = max(0, min(100, $payoutPct));
			$sinkPct = max(0, min(100, $sinkPct));
			$totalPct = $payoutPct + $sinkPct;
			if ($totalPct <= 0) {
				$payoutPct = 70;
				$sinkPct = 30;
			} elseif ($totalPct !== 100) {
				$payoutPct = (int) floor(($payoutPct * 100) / $totalPct);
				$sinkPct = 100 - $payoutPct;
			}
			$payoutAmount = (int) floor($incomeAmount * $payoutPct / 100);
			$sinkAmount = max(0, $incomeAmount - $payoutAmount);
		}

		self::creditFederationFund($db, $federationId, $incomeAmount, $incomeType, $subjectText, $leagueId, $sourceClubId, 0, $payoutAmount, $sinkAmount);
		if ($sinkAmount > 0) {
			// Sink bleibt als administrativer Anteil in der Verbandskasse gebunden
			// (nicht als Auszahlung an Vereine).
			self::logFederationFundTransaction($db, array(
				'federation_id' => $federationId,
				'league_id' => (int) $leagueId,
				'source_club_id' => (int) $sourceClubId,
				'target_club_id' => 0,
				'tx_type' => 'admin_sink',
				'amount_total' => 0,
				'amount_payout' => 0,
				'amount_sink' => (int) $sinkAmount,
				'description' => 'Ein Teil der Einnahmen wird fuer administrative Zwecke verwendet.'
			));
		}

		$exclude = array();
		$exclude[$sourceClubId] = true;
		foreach ((array) $excludeTeamIds as $tid) {
			$tid = (int) $tid;
			if ($tid > 0) {
				$exclude[$tid] = true;
			}
		}

		$distributed = 0;
		// Steuern: keine direkte Rückverteilung an Vereine.
		if ($incomeType !== 'income_tax') {
			$recipients = array();
			$res = $db->querySelect('id', 'verein', 'liga_id = %d AND status = 1', $leagueId);
			while ($row = $res->fetch_array()) {
				$teamId = (int) ($row['id'] ?? 0);
				if ($teamId > 0 && !isset($exclude[$teamId])) {
					$recipients[] = $teamId;
				}
			}
			$res->free();

			$recipientCount = count($recipients);
			if ($payoutAmount > 0 && $recipientCount > 0) {
				$share = (int) floor($payoutAmount / $recipientCount);
				if ($share > 0) {
					foreach ($recipients as $recipientTeamId) {
						BankAccountDataService::creditAmount($websoccer, $db, $recipientTeamId, $share, 'federation_fund_distribution_subject', getConfig('projectname'),0,0,$transactional);
						$distributed += $share;
						self::debitFederationFund($db, $federationId, $share, 'payout_redistribution', 'Umverteilung durch Verband.', $leagueId, $sourceClubId, $recipientTeamId, $share, 0);
					}
				}
			}
		}
            return array('income' => $incomeAmount, 'payout' => $distributed, 'sink' => $sinkAmount);
        } finally {
            self::endFundTransactionGroup($ownsTransactionGroup);
        }
	}

	public static function getFederationLogoUrl(WebSoccer $websoccer, $logoFile) {
		$f = trim((string) $logoFile);
		if (!strlen($f)) {
			return '';
		}
		return rtrim($websoccer->getConfig('context_root'), '/') . '/uploads/federation/' . $f;
	}

	public static function getFederationHierarchyByLeagueId(DbConnection $db, $leagueId) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return null;
		}
		$result = $db->querySelect('id,name,federation_id,country_code', 'liga', 'id = %d', $leagueId, 1);
		$league = $result->fetch_array();
		$result->free();
		if (!$league || (int) $league['federation_id'] < 1) {
			return null;
		}
		$national = self::getFederationById($db, (int) $league['federation_id']);
		if (!$national) {
			return null;
		}
		$continental = ((int) $national['parent_id'] > 0) ? self::getFederationById($db, (int) $national['parent_id']) : null;
		$global = ($continental && (int) $continental['parent_id'] > 0) ? self::getFederationById($db, (int) $continental['parent_id']) : null;
		return array(
			'league' => $league,
			'national' => $national,
			'continental' => $continental,
			'global' => $global
		);
	}

	public static function getRegulatoryProfileByLeagueId(DbConnection $db, $leagueId) {
		$chain = self::getFederationHierarchyByLeagueId($db, $leagueId);
		if (!$chain || !$chain['national']) {
			return null;
		}
		$national = $chain['national'];
		return array(
			'strictness' => (int) $national['strictness'],
			'financial_control' => (int) $national['financial_control'],
			'activity' => (int) $national['activity'],
			'sports_court_national' => (string) $national['name'],
			'sports_court_international' => $chain['continental'] ? (string) $chain['continental']['name'] : 'FIFA'
		);
	}

	public static function getSportsCourtByLeagueId(DbConnection $db, $leagueId, $international = false) {
		$chain = self::getFederationHierarchyByLeagueId($db, $leagueId);
		if (!$chain) {
			return '';
		}
		if ($international) {
			if ($chain['continental']) {
				return (string) $chain['continental']['name'];
			}
			if ($chain['global']) {
				return (string) $chain['global']['name'];
			}
			return 'FIFA';
		}
		return $chain['national'] ? (string) $chain['national']['name'] : '';
	}

	public static function getFederationRulesByFederationId(DbConnection $db, $federationId) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		$rules = self::_getDefaultRules();
		if ($federationId < 1) {
			return $rules;
		}
		$result = $db->querySelect('rule_key,rule_value', 'federation_rule', 'federation_id = %d', $federationId);
		while ($row = $result->fetch_array()) {
			$rules[(string) $row['rule_key']] = (string) $row['rule_value'];
		}
		$result->free();
		return $rules;
	}

	public static function saveFederationRule(DbConnection $db, $federationId, $ruleKey, $ruleValue) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		if ($federationId < 1 || !strlen(trim((string) $ruleKey))) {
			return;
		}
		$ruleKey = trim((string) $ruleKey);
		$ruleValue = trim((string) $ruleValue);
		$now = time();
		$escapedRuleKey = $db->connection->real_escape_string($ruleKey);
		$result = $db->connection->query(
			"SELECT `id` FROM `federation_rule`
			 WHERE `federation_id` = " . $federationId . "
			   AND `rule_key` = '" . $escapedRuleKey . "'
			 LIMIT 1"
		);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		if ($row) {
			$db->queryUpdate(array('rule_value' => $ruleValue, 'updated_at' => (string) $now), 'federation_rule', 'id = %d', (int) $row['id']);
		} else {
			$db->queryInsert(array(
				'federation_id' => (string) $federationId,
				'rule_key' => $ruleKey,
				'rule_value' => $ruleValue,
				'updated_at' => (string) $now
			), 'federation_rule');
		}
	}

	public static function getFederationById(DbConnection $db, $federationId) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', 'federation', 'id = %d', (int) $federationId, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row;
	}

	public static function addSocialEvent(DbConnection $db, $federationId, $eventType, $title, $message) {
		self::ensureSchema($db);
		$federationId = (int) $federationId;
		if ($federationId < 1) {
			return;
		}
		$db->queryInsert(array(
			'federation_id' => (string) $federationId,
			'event_type' => substr(trim((string) $eventType), 0, 32),
			'title' => substr(trim((string) $title), 0, 150),
			'message' => substr(trim((string) $message), 0, 600),
			'created_at' => (string) time()
		), 'federation_social_event');
	}

	public static function getRecentSocialEvents(DbConnection $db, $limit = 8) {
		self::ensureSchema($db);
		$events = array();
		$limit = max(1, min(30, (int) $limit));
		$sql = "SELECT E.*, F.name AS federation_name, F.code AS federation_code
				FROM federation_social_event AS E
				INNER JOIN federation AS F ON F.id = E.federation_id
				ORDER BY E.id DESC
				LIMIT " . $limit;
		$result = $db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$events[] = $row;
			}
			$result->free();
		}
		return $events;
	}

	/**
	 * Zentrale Zuordnung: welcher Verband ist für Liga/Match/Wettbewerb zuständig?
	 * $ctx: league_id?, match_id?, club_id?, scope? (national|continental|international|world|fifa|uefa|wm)
	 */
	public static function getResponsibleAssociation(DbConnection $db, array $ctx) {
		self::ensureSchema($db);
		$leagueId = isset($ctx['league_id']) ? (int) $ctx['league_id'] : 0;
		$matchId = isset($ctx['match_id']) ? (int) $ctx['match_id'] : 0;
		$clubId = isset($ctx['club_id']) ? (int) $ctx['club_id'] : 0;
		$scope = isset($ctx['scope']) ? strtolower(trim((string) $ctx['scope'])) : 'national';

		if ($matchId > 0) {
			$result = $db->querySelect('liga_id,home_verein', 'spiel', 'id = %d', $matchId, 1);
			$m = $result->fetch_array();
			$result->free();
			if ($m) {
				if (!empty($m['liga_id'])) {
					$leagueId = (int) $m['liga_id'];
				} elseif (!empty($m['home_verein'])) {
					$r2 = $db->querySelect('liga_id', 'verein', 'id = %d', (int) $m['home_verein'], 1);
					$v = $r2->fetch_array();
					$r2->free();
					if ($v && !empty($v['liga_id'])) {
						$leagueId = (int) $v['liga_id'];
					}
				}
			}
		}
		if ($leagueId < 1 && $clubId > 0) {
			$r = $db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
			$v = $r->fetch_array();
			$r->free();
			if ($v && !empty($v['liga_id'])) {
				$leagueId = (int) $v['liga_id'];
			}
		}

		$chain = ($leagueId > 0) ? self::getFederationHierarchyByLeagueId($db, $leagueId) : null;
		$national = $chain ? $chain['national'] : null;
		$continental = $chain ? $chain['continental'] : null;
		$global = $chain ? $chain['global'] : null;
		$fifa = self::_getFederationByCode($db, 'FIFA');

		$primary = $national;
		if (in_array($scope, array('world', 'wm', 'fifa', 'global'), true)) {
			$primary = $fifa ? $fifa : $global;
		} elseif (in_array($scope, array('international', 'continental', 'uefa'), true)) {
			$primary = $continental ? $continental : ($fifa ? $fifa : $national);
		} else {
			$primary = $national ? $national : ($continental ? $continental : $fifa);
		}

		return array(
			'league_id' => $leagueId,
			'national' => $national,
			'continental' => $continental,
			'global' => $global,
			'fifa' => $fifa,
			'primary' => $primary,
			'scope' => $scope,
			'chain' => $chain
		);
	}

	public static function getMessageTemplates(DbConnection $db, $locale = null) {
		self::ensureSchema($db);
		$list = array();
		$locale = $locale ? $db->connection->real_escape_string($locale) : '';
		$sql = 'SELECT * FROM `federation_message_template`';
		if (strlen($locale)) {
			$sql .= " WHERE `locale` = '" . $locale . "'";
		}
		$sql .= ' ORDER BY `category` ASC, `template_key` ASC';
		$result = $db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$list[] = $row;
			}
			$result->free();
		}
		return $list;
	}

	public static function getMessageTemplateByKey(DbConnection $db, $templateKey, $locale = 'de') {
		self::ensureSchema($db);
		$templateKey = trim((string) $templateKey);
		$locale = trim((string) $locale);
		if (!strlen($templateKey)) {
			return null;
		}
		$k = $db->connection->real_escape_string($templateKey);
		$l = $db->connection->real_escape_string(strlen($locale) ? $locale : 'de');
		$result = $db->connection->query(
			"SELECT * FROM `federation_message_template` WHERE `template_key` = '" . $k . "' AND `locale` = '" . $l . "' LIMIT 1"
		);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		return $row;
	}

	public static function saveMessageTemplate(DbConnection $db, array $data) {
		self::ensureSchema($db);
		$id = isset($data['id']) ? (int) $data['id'] : 0;
		$templateKey = trim((string) (isset($data['template_key']) ? $data['template_key'] : ''));
		$category = trim((string) (isset($data['category']) ? $data['category'] : 'general'));
		$locale = trim((string) (isset($data['locale']) ? $data['locale'] : 'de'));
		$title = isset($data['title']) ? (string) $data['title'] : '';
		$body = isset($data['body']) ? (string) $data['body'] : '';
		if (!strlen($templateKey) || !strlen($body)) {
			return false;
		}
		$now = time();
		$columns = array(
			'template_key' => substr($templateKey, 0, 80),
			'category' => substr($category, 0, 40),
			'locale' => substr($locale, 0, 5),
			'title' => substr($title, 0, 255),
			'body' => $body,
			'updated_at' => (string) $now
		);
		if ($id > 0) {
			$db->queryUpdate($columns, 'federation_message_template', 'id = %d', $id);
			return $id;
		}
		$db->queryInsert($columns, 'federation_message_template');
		return (int) $db->getLastInsertedId();
	}

	public static function deleteMessageTemplate(DbConnection $db, $id) {
		self::ensureSchema($db);
		$id = (int) $id;
		if ($id < 1) {
			return;
		}
		$db->queryDelete('federation_message_template', 'id = %d', $id);
	}

	/**
	 * Platzhalter: {verband}, {ma1}, {ma2}, {betrag}, {punkte}, {liga}
	 */
	public static function renderMessageTemplate(DbConnection $db, $templateKey, $locale, array $vars) {
		$row = self::getMessageTemplateByKey($db, $templateKey, $locale);
		if (!$row) {
			$row = self::getMessageTemplateByKey($db, $templateKey, 'de');
		}
		if (!$row) {
			return '';
		}
		$text = (string) $row['body'];
		$map = array(
			'{verband}' => isset($vars['verband']) ? (string) $vars['verband'] : '',
			'{ma1}' => isset($vars['ma1']) ? (string) $vars['ma1'] : '',
			'{ma2}' => isset($vars['ma2']) ? (string) $vars['ma2'] : '',
			'{betrag}' => isset($vars['betrag']) ? (string) $vars['betrag'] : '',
			'{punkte}' => isset($vars['punkte']) ? (string) $vars['punkte'] : '',
			'{liga}' => isset($vars['liga']) ? (string) $vars['liga'] : ''
		);
		return str_replace(array_keys($map), array_values($map), $text);
	}

	public static function logFederationEvent(DbConnection $db, array $data) {
		self::ensureSchema($db);
		$federationId = isset($data['federation_id']) ? (int) $data['federation_id'] : 0;
		$messageText = isset($data['message_text']) ? trim((string) $data['message_text']) : '';
		if ($federationId < 1 || !strlen($messageText)) {
			return 0;
		}
		$fed = self::getFederationById($db, $federationId);
		$name = $fed ? (string) $fed['name'] : 'Verband';
		$columns = array(
			'season_cycle_id' => (string) (isset($data['season_cycle_id']) ? max(0, (int) $data['season_cycle_id']) : self::getCurrentSeasonCycleId($db)),
			'federation_id' => (string) $federationId,
			'federation_name' => substr($name, 0, 120),
			'category' => substr(trim((string) (isset($data['category']) ? $data['category'] : 'general')), 0, 40),
			'message_text' => $messageText,
			'template_key' => isset($data['template_key']) ? substr(trim((string) $data['template_key']), 0, 80) : null,
			'league_id' => isset($data['league_id']) && (int) $data['league_id'] > 0 ? (string) (int) $data['league_id'] : null,
			'club_id' => isset($data['club_id']) && (int) $data['club_id'] > 0 ? (string) (int) $data['club_id'] : null,
			'country_code' => isset($data['country_code']) ? substr(trim((string) $data['country_code']), 0, 8) : null,
			'match_id' => isset($data['match_id']) && (int) $data['match_id'] > 0 ? (string) (int) $data['match_id'] : null,
			'created_at' => (string) time()
		);
		$db->queryInsert($columns, 'federation_event_log');
		return (int) $db->getLastInsertedId();
	}

	/**
	 * Rendert eine Vorlage mit dem zuständigen Verband, schreibt ins Protokoll (Verbandsmeldungen).
	 * $ctx: league_id, match_id, club_id, scope wie bei getResponsibleAssociation.
	 */
	public static function emitAssociationMessage(DbConnection $db, array $ctx, $templateKey, $locale, array $vars, $category = 'general') {
		$assoc = self::getResponsibleAssociation($db, $ctx);
		$fed = $assoc['primary'];
		if (!$fed) {
			return '';
		}
		$vars['verband'] = (string) $fed['name'];
		$tplRow = self::getMessageTemplateByKey($db, $templateKey, $locale);
		if ($tplRow && !empty($tplRow['category'])) {
			$category = (string) $tplRow['category'];
		}
		$text = self::renderMessageTemplate($db, $templateKey, $locale, $vars);
		if (!strlen($text)) {
			$text = (string) $fed['name'] . ': ' . $templateKey;
		}
		$country = null;
		if (!empty($assoc['chain']['league']['country_code'])) {
			$country = (string) $assoc['chain']['league']['country_code'];
		}
		$leagueId = null;
		if (!empty($assoc['chain']['league']['id'])) {
			$leagueId = (int) $assoc['chain']['league']['id'];
		} elseif ($assoc['league_id'] > 0) {
			$leagueId = (int) $assoc['league_id'];
		}
		self::logFederationEvent($db, array(
			'federation_id' => (int) $fed['id'],
			'category' => $category,
			'message_text' => $text,
			'template_key' => $templateKey,
			'league_id' => $leagueId,
			'club_id' => isset($ctx['club_id']) ? (int) $ctx['club_id'] : null,
			'country_code' => $country,
			'match_id' => isset($ctx['match_id']) ? (int) $ctx['match_id'] : null
		));
		return $text;
	}

	public static function getFederationEventLog(DbConnection $db, array $filter = array(), $limit = 100, $offset = 0) {
		self::ensureSchema($db);
		$limit = max(1, min(500, (int) $limit));
		$offset = max(0, (int) $offset);
		$where = array('1=1');
		if (!empty($filter['country_code'])) {
			$cc = $db->connection->real_escape_string((string) $filter['country_code']);
			$where[] = "`country_code` = '" . $cc . "'";
		}
		if (!empty($filter['category'])) {
			$cat = $db->connection->real_escape_string((string) $filter['category']);
			$where[] = "`category` = '" . $cat . "'";
		}
		if (!empty($filter['federation_id'])) {
			$where[] = '`federation_id` = ' . (int) $filter['federation_id'];
		}
		if (isset($filter['season_cycle_id'])) {
			$where[] = '`season_cycle_id` = ' . max(0, (int) $filter['season_cycle_id']);
		}
		if (!empty($filter['created_from'])) {
			$where[] = '`created_at` >= ' . max(0, (int) $filter['created_from']);
		}
		if (!empty($filter['created_to'])) {
			$where[] = '`created_at` <= ' . max(0, (int) $filter['created_to']);
		}
		$sql = 'SELECT * FROM `federation_event_log` WHERE ' . implode(' AND ', $where) . ' ORDER BY `id` DESC LIMIT ' . $offset . ',' . $limit;
		$rows = array();
		$result = $db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$rows[] = $row;
			}
			$result->free();
		}
		return $rows;
	}

	public static function getFederationFundTransactions(DbConnection $db, array $filter = array(), $limit = 100, $offset = 0) {
		self::ensureSchema($db);
		$limit = max(1, min(500, (int) $limit));
		$offset = max(0, (int) $offset);
		$where = array('1=1');
		if (!empty($filter['federation_id'])) {
			$where[] = 'T.`federation_id` = ' . (int) $filter['federation_id'];
		}
		if (!empty($filter['tx_type'])) {
			$txType = $db->connection->real_escape_string((string) $filter['tx_type']);
			$where[] = "T.`tx_type` = '" . $txType . "'";
		}
		if (isset($filter['season_cycle_id'])) {
			$where[] = 'T.`season_cycle_id` = ' . max(0, (int) $filter['season_cycle_id']);
		}
		if (!empty($filter['created_from'])) {
			$where[] = 'T.`created_at` >= ' . max(0, (int) $filter['created_from']);
		}
		if (!empty($filter['created_to'])) {
			$where[] = 'T.`created_at` <= ' . max(0, (int) $filter['created_to']);
		}
		$sql = "SELECT T.*, F.name AS federation_name
				FROM `" . self::TABLE_FUND_TX . "` AS T
				INNER JOIN `federation` AS F ON F.id = T.federation_id
				WHERE " . implode(' AND ', $where) . "
				ORDER BY T.id DESC
				LIMIT " . $offset . "," . $limit;
		$rows = array();
		$result = $db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$rows[] = $row;
			}
			$result->free();
		}
		return $rows;
	}

	public static function getFederationCountriesForSelect(DbConnection $db) {
		self::ensureSchema($db);
		$list = array();
		if (!self::_hasTable($db, 'federation_country')) {
			return $list;
		}
		$result = $db->connection->query('SELECT `name`,`country_code` FROM `federation_country` ORDER BY `name` ASC');
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$list[] = $row;
			}
			$result->free();
		}
		return $list;
	}

	private static function _getFederationByCode(DbConnection $db, $code) {
		$escaped = $db->connection->real_escape_string($code);
		$result = $db->connection->query("SELECT * FROM `federation` WHERE `code` = '" . $escaped . "' LIMIT 1");
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		return $row;
	}

	private static function _normalize($value) {
		$value = trim((string) $value);
		if (function_exists('mb_strtolower')) {
			$value = mb_strtolower($value, 'UTF-8');
		} else {
			$value = strtolower($value);
		}
		$value = str_replace(array('ä', 'ö', 'ü', 'ß'), array('ae', 'oe', 'ue', 'ss'), $value);
		$value = str_replace(array('á', 'à', 'â', 'ã', 'é', 'è', 'ê', 'í', 'ì', 'î', 'ó', 'ò', 'ô', 'õ', 'ú', 'ù', 'û', 'ç', 'ñ'), array('a', 'a', 'a', 'a', 'e', 'e', 'e', 'i', 'i', 'i', 'o', 'o', 'o', 'o', 'u', 'u', 'u', 'c', 'n'), $value);
		return preg_replace('/[^a-z0-9]+/', '', $value);
	}

	private static function _getLeagueMap() {
		$rows = array(
			array('Bundesliga', 'DE', 'DFB'),
			array('2. Bundesliga', 'DE', 'DFB'),
			array('Premier League', 'EN', 'FA'),
			array('Championship', 'EN', 'FA'),
			array('La Liga', 'ES', 'RFEF'),
			array('Segunda Division', 'ES', 'RFEF'),
			array('Serie A', 'IT', 'FIGC'),
			array('Serie B', 'IT', 'FIGC'),
			array('Ligue 1', 'FR', 'FFF'),
			array('Ligue 2', 'FR', 'FFF'),
			array('Eredivisie', 'NL', 'KNVB'),
			array('Super Lig', 'TR', 'TFF'),
			array('Primeira Liga', 'PT', 'FPF'),
			array('Brasileirao', 'BR', 'CBF'),
			array('Primera Division', 'AR', 'AFA'),
			array('MLS', 'US', 'USSF'),
			array('Saudi Pro League', 'SA', 'SAFF')
		);

		$map = array();
		foreach ($rows as $row) {
			$map[self::_normalize($row[0])] = array(
				'country_code' => $row[1],
				'national_code' => $row[2]
			);
		}
		return $map;
	}

	private static function _getFederationDefinitions() {
		return array(
			array('name' => 'FIFA', 'code' => 'FIFA', 'federation_type' => 'global', 'parent_code' => '', 'country_code' => null, 'country_name' => null, 'strictness' => 85, 'financial_control' => 80, 'activity' => 70),

			array('name' => 'UEFA', 'code' => 'UEFA', 'federation_type' => 'continental', 'parent_code' => 'FIFA', 'country_code' => null, 'country_name' => 'Europa', 'strictness' => 80, 'financial_control' => 85, 'activity' => 80),
			array('name' => 'CONMEBOL', 'code' => 'CONMEBOL', 'federation_type' => 'continental', 'parent_code' => 'FIFA', 'country_code' => null, 'country_name' => 'Suedamerika', 'strictness' => 75, 'financial_control' => 72, 'activity' => 72),
			array('name' => 'CONCACAF', 'code' => 'CONCACAF', 'federation_type' => 'continental', 'parent_code' => 'FIFA', 'country_code' => null, 'country_name' => 'Nord-/Mittelamerika', 'strictness' => 70, 'financial_control' => 70, 'activity' => 68),
			array('name' => 'AFC', 'code' => 'AFC', 'federation_type' => 'continental', 'parent_code' => 'FIFA', 'country_code' => null, 'country_name' => 'Asien', 'strictness' => 72, 'financial_control' => 74, 'activity' => 75),
			array('name' => 'CAF', 'code' => 'CAF', 'federation_type' => 'continental', 'parent_code' => 'FIFA', 'country_code' => null, 'country_name' => 'Afrika', 'strictness' => 70, 'financial_control' => 68, 'activity' => 70),
			array('name' => 'OFC', 'code' => 'OFC', 'federation_type' => 'continental', 'parent_code' => 'FIFA', 'country_code' => null, 'country_name' => 'Ozeanien', 'strictness' => 65, 'financial_control' => 62, 'activity' => 65),

			array('name' => 'DFB', 'code' => 'DFB', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'DE', 'country_name' => 'Deutschland', 'strictness' => 82, 'financial_control' => 88, 'activity' => 80),
			array('name' => 'FA', 'code' => 'FA', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'EN', 'country_name' => 'England', 'strictness' => 80, 'financial_control' => 82, 'activity' => 82),
			array('name' => 'RFEF', 'code' => 'RFEF', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'ES', 'country_name' => 'Spanien', 'strictness' => 78, 'financial_control' => 80, 'activity' => 78),
			array('name' => 'FIGC', 'code' => 'FIGC', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'IT', 'country_name' => 'Italien', 'strictness' => 79, 'financial_control' => 80, 'activity' => 77),
			array('name' => 'FFF', 'code' => 'FFF', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'FR', 'country_name' => 'Frankreich', 'strictness' => 79, 'financial_control' => 81, 'activity' => 79),
			array('name' => 'KNVB', 'code' => 'KNVB', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'NL', 'country_name' => 'Niederlande', 'strictness' => 75, 'financial_control' => 77, 'activity' => 76),
			array('name' => 'TFF', 'code' => 'TFF', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'TR', 'country_name' => 'Tuerkei', 'strictness' => 76, 'financial_control' => 74, 'activity' => 78),
			array('name' => 'FPF', 'code' => 'FPF', 'federation_type' => 'national', 'parent_code' => 'UEFA', 'country_code' => 'PT', 'country_name' => 'Portugal', 'strictness' => 74, 'financial_control' => 76, 'activity' => 74),

			array('name' => 'CBF', 'code' => 'CBF', 'federation_type' => 'national', 'parent_code' => 'CONMEBOL', 'country_code' => 'BR', 'country_name' => 'Brasilien', 'strictness' => 70, 'financial_control' => 69, 'activity' => 85),
			array('name' => 'AFA', 'code' => 'AFA', 'federation_type' => 'national', 'parent_code' => 'CONMEBOL', 'country_code' => 'AR', 'country_name' => 'Argentinien', 'strictness' => 71, 'financial_control' => 68, 'activity' => 82),

			array('name' => 'USSF', 'code' => 'USSF', 'federation_type' => 'national', 'parent_code' => 'CONCACAF', 'country_code' => 'US', 'country_name' => 'USA', 'strictness' => 73, 'financial_control' => 76, 'activity' => 77),

			array('name' => 'SAFF', 'code' => 'SAFF', 'federation_type' => 'national', 'parent_code' => 'AFC', 'country_code' => 'SA', 'country_name' => 'Saudi Arabien', 'strictness' => 67, 'financial_control' => 71, 'activity' => 79)
		);
	}

	private static function _getCountryDefinitions() {
		return array(
			array('country_code' => 'DE', 'name' => 'Deutschland', 'continental_code' => 'UEFA', 'national_code' => 'DFB'),
			array('country_code' => 'EN', 'name' => 'England', 'continental_code' => 'UEFA', 'national_code' => 'FA'),
			array('country_code' => 'ES', 'name' => 'Spanien', 'continental_code' => 'UEFA', 'national_code' => 'RFEF'),
			array('country_code' => 'IT', 'name' => 'Italien', 'continental_code' => 'UEFA', 'national_code' => 'FIGC'),
			array('country_code' => 'FR', 'name' => 'Frankreich', 'continental_code' => 'UEFA', 'national_code' => 'FFF'),
			array('country_code' => 'NL', 'name' => 'Niederlande', 'continental_code' => 'UEFA', 'national_code' => 'KNVB'),
			array('country_code' => 'TR', 'name' => 'Tuerkei', 'continental_code' => 'UEFA', 'national_code' => 'TFF'),
			array('country_code' => 'PT', 'name' => 'Portugal', 'continental_code' => 'UEFA', 'national_code' => 'FPF'),
			array('country_code' => 'BR', 'name' => 'Brasilien', 'continental_code' => 'CONMEBOL', 'national_code' => 'CBF'),
			array('country_code' => 'AR', 'name' => 'Argentinien', 'continental_code' => 'CONMEBOL', 'national_code' => 'AFA'),
			array('country_code' => 'US', 'name' => 'USA', 'continental_code' => 'CONCACAF', 'national_code' => 'USSF'),
			array('country_code' => 'SA', 'name' => 'Saudi Arabien', 'continental_code' => 'AFC', 'national_code' => 'SAFF')
		);
	}

	private static function _getCompetitionDefinitions() {
		return array(
			array('name' => 'Champions League', 'competition_type' => 'international', 'federation_code' => 'UEFA'),
			array('name' => 'Europa League', 'competition_type' => 'international', 'federation_code' => 'UEFA'),
			array('name' => 'Super Cup', 'competition_type' => 'international', 'federation_code' => 'UEFA'),
			array('name' => 'Weltmeisterschaft (WM)', 'competition_type' => 'global', 'federation_code' => 'FIFA'),
			array('name' => 'Europameisterschaft (EM)', 'competition_type' => 'continental', 'federation_code' => 'UEFA')
		);
	}

	private static function _getDefaultRules() {
		return array(
			'max_transfer_debt' => '25000000',
			'sanction_points_limit' => '12',

			// Finanzordnung (Taxes & Insolvency) defaults
			'tax_annual_liga1_eur' => '5000000',
			'tax_annual_liga2_eur' => '2500000',
			'tax_annual_liga3_eur' => '1000000',
			'insolvency_budget_threshold_eur' => '-20000000',
			'insolvency_release_budget_eur' => '1000000',
			'insolvency_ultimatum_days' => '3',
			'insolvency_max_players_removed' => '5',
			'insolvency_auction_duration_hours' => '24',
			'fund_payout_pct' => '70',
			'fund_sink_pct' => '30',
			'fund_prize_pct' => '40',
			'fund_redistribution_pct' => '40',
			'fund_youth_pct' => '20',
			'federation_upstream_enabled' => '1',
			'federation_upstream_tx_types' => 'income_tax,income_fine,intcomp_pool_income',
			'national_upstream_pct' => '8',
			'fifa_upstream_pct' => '7',
			'ffp_warn_balance_eur' => '-5000000',
			'ffp_critical_balance_eur' => '-15000000',
			'ffp_extreme_balance_eur' => '-30000000',
			'ffp_fine_amount_eur' => '1500000',
			'ffp_points_deduction' => '3',
			'ffp_transfer_block_days' => '30',
		);
	}

	private static function ensureFundRow(DbConnection $db, $federationId) {
		$federationId = (int) $federationId;
		if ($federationId < 1) {
			return;
		}
		$r = $db->querySelect('federation_id', self::TABLE_FUND, 'federation_id = %d', $federationId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			$db->queryInsert(array(
				'federation_id' => (string) $federationId,
				'balance' => '0',
				'updated_at' => (string) time()
			), self::TABLE_FUND);
		}
	}

	public static function routeContinentalIncomeShareToFifa(DbConnection $db, $continentalFederationId, $baseAmount, $reason = '', $overridePct = null) {
		self::ensureSchema($db);
		$continentalFederationId = (int) $continentalFederationId;
		$baseAmount = max(0, (int) $baseAmount);
		if ($continentalFederationId < 1 || $baseAmount < 1) {
			return 0;
		}
		$continental = self::getFederationById($db, $continentalFederationId);
		if (!$continental || (string) ($continental['federation_type'] ?? '') !== 'continental') {
			return 0;
		}
		$fifa = self::_getFederationByCode($db, 'FIFA');
		if (!$fifa || (int) ($fifa['id'] ?? 0) < 1) {
			return 0;
		}

		$pct = is_numeric($overridePct) ? (int) $overridePct : null;
		if ($pct === null) {
			$rules = self::getFederationRulesByFederationId($db, $continentalFederationId);
			$pct = (int) (string) ($rules['fifa_upstream_pct'] ?? '7');
		}
		$pct = max(0, min(100, (int) $pct));
		if ($pct < 1) {
			return 0;
		}

		$share = (int) floor($baseAmount * $pct / 100);
		if ($share < 1) {
			return 0;
		}
		$ownsTransactionGroup = self::beginFundTransactionGroup();

		$desc = strlen(trim((string) $reason)) ? trim((string) $reason) : 'Anteil fuer FIFA aus kontinentalen Einnahmen';
		$effective = self::debitFederationFund(
			$db,
			$continentalFederationId,
			$share,
			'upstream_to_fifa',
			$desc,
			0, 0, 0,
			$share,
			0
		);
		if ($effective < 1) {
			self::endFundTransactionGroup($ownsTransactionGroup);
			return 0;
		}

		self::creditFederationFund(
			$db,
			(int) $fifa['id'],
			$effective,
			'income_fifa_share',
			'Anteil von ' . (string) ($continental['name'] ?? 'Kontinentalverband'),
			0, 0, 0,
			0, 0
		);
		self::addSocialEvent(
			$db,
			(int) $fifa['id'],
			'fifa_share_received',
			'FIFA: Anteil erhalten',
			'Die FIFA erhaelt ' . (int) $effective . ' EUR als Anteil von ' . (string) ($continental['name'] ?? 'Kontinentalverband') . '.'
		);
		self::emitAssociationMessage(
			$db,
			array('scope' => 'fifa'),
			'fifa_share_received',
			'de',
			array(
				'ma1' => (string) ($continental['name'] ?? 'Kontinentalverband'),
				'betrag' => (string) (int) $effective,
				'liga' => ''
			),
			'competition'
		);

		self::endFundTransactionGroup($ownsTransactionGroup);
		return (int) $effective;
	}

	private static function autoRouteUpstreamOnIncome(DbConnection $db, $federationId, $amount, $txType, $description = '') {
		$federationId = (int) $federationId;
		$amount = max(0, (int) $amount);
		$txType = trim((string) $txType);
		if ($federationId < 1 || $amount < 1 || $txType === '') return;

		// Prevent loops / re-routing of routed incomes.
		if (strpos($txType, 'upstream_') === 0) return;
		if (in_array($txType, array('income_fifa_share', 'income_continental_share', 'income_global_base'), true)) return;

		$fed = self::getFederationById($db, $federationId);
		if (!$fed) return;
		$fedType = (string) ($fed['federation_type'] ?? '');
		if (!in_array($fedType, array('national', 'continental'), true)) return;

		$rules = self::getFederationRulesByFederationId($db, $federationId);
		$enabled = (int) (string) ($rules['federation_upstream_enabled'] ?? '1');
		if ($enabled !== 1) return;

		$allowedCsv = trim((string) ($rules['federation_upstream_tx_types'] ?? 'income_tax,income_fine,intcomp_pool_income'));
		$allowed = array_filter(array_map('trim', explode(',', $allowedCsv)));
		if (count($allowed) && !in_array($txType, $allowed, true)) return;

		if ($fedType === 'national') {
			$parentId = (int) ($fed['parent_id'] ?? 0);
			if ($parentId < 1) return;
			$parent = self::getFederationById($db, $parentId);
			if (!$parent || (string) ($parent['federation_type'] ?? '') !== 'continental') return;
			$pct = (int) (string) ($rules['national_upstream_pct'] ?? '8');
			$pct = max(0, min(100, $pct));
			if ($pct < 1) return;
			$share = (int) floor($amount * $pct / 100);
			if ($share < 1) return;

			$effective = self::debitFederationFund(
				$db, $federationId, $share, 'upstream_to_continental',
				'Anteil aus nationalen Einnahmen an ' . (string) ($parent['name'] ?? 'Kontinentalverband'),
				0, 0, 0, $share, 0
			);
			if ($effective < 1) return;
			self::creditFederationFund(
				$db, (int) ($parent['id'] ?? 0), $effective, 'income_continental_share',
				'Anteil von ' . (string) ($fed['name'] ?? 'Nationalverband'),
				0, 0, 0, 0, 0
			);
			self::addSocialEvent(
				$db, (int) ($parent['id'] ?? 0), 'continental_share_received',
				'Kontinentalverband: Anteil erhalten',
				(string) ($parent['name'] ?? 'Kontinentalverband') . ' erhaelt ' . (int) $effective . ' EUR Anteil von ' . (string) ($fed['name'] ?? 'Nationalverband') . '.'
			);
			return;
		}

		// Continental -> FIFA
		$fifa = self::_getFederationByCode($db, 'FIFA');
		if (!$fifa || (int) ($fifa['id'] ?? 0) < 1) return;
		$pct = (int) (string) ($rules['fifa_upstream_pct'] ?? '7');
		$pct = max(0, min(100, $pct));
		if ($pct < 1) return;
		$share = (int) floor($amount * $pct / 100);
		if ($share < 1) return;

		$effective = self::debitFederationFund(
			$db, $federationId, $share, 'upstream_to_fifa',
			'Anteil aus kontinentalen Einnahmen an FIFA',
			0, 0, 0, $share, 0
		);
		if ($effective < 1) return;
		self::creditFederationFund(
			$db, (int) ($fifa['id'] ?? 0), $effective, 'income_fifa_share',
			'Anteil von ' . (string) ($fed['name'] ?? 'Kontinentalverband'),
			0, 0, 0, 0, 0
		);
		self::addSocialEvent(
			$db, (int) ($fifa['id'] ?? 0), 'fifa_share_received',
			'FIFA: Anteil erhalten',
			'Die FIFA erhaelt ' . (int) $effective . ' EUR als Anteil von ' . (string) ($fed['name'] ?? 'Kontinentalverband') . '.'
		);
	}

	private static function logFederationFundTransaction(DbConnection $db, array $tx) {
		$transactionGroup = isset($tx['transaction_group']) ? trim((string) $tx['transaction_group']) : self::$_fundTransactionGroup;
		if ($transactionGroup === '') {
			$transactionGroup = self::createFundTransactionGroup();
		}
		$db->queryInsert(array(
			'season_cycle_id' => (string) (isset($tx['season_cycle_id']) ? max(0, (int) $tx['season_cycle_id']) : self::getCurrentSeasonCycleId($db)),
			'transaction_group' => substr($transactionGroup, 0, 64),
			'federation_id' => (string) (int) ($tx['federation_id'] ?? 0),
			'league_id' => (string) (int) ($tx['league_id'] ?? 0),
			'source_club_id' => (string) (int) ($tx['source_club_id'] ?? 0),
			'target_club_id' => (string) (int) ($tx['target_club_id'] ?? 0),
			'tx_type' => substr((string) ($tx['tx_type'] ?? 'general'), 0, 40),
			'amount_total' => (string) (int) ($tx['amount_total'] ?? 0),
			'amount_payout' => (string) (int) ($tx['amount_payout'] ?? 0),
			'amount_sink' => (string) (int) ($tx['amount_sink'] ?? 0),
			'description' => isset($tx['description']) ? substr((string) $tx['description'], 0, 255) : '',
			'created_at' => (string) time()
		), self::TABLE_FUND_TX);
	}

	private static function beginFundTransactionGroup() {
		if (self::$_fundTransactionGroup !== '') {
			return false;
		}
		self::$_fundTransactionGroup = self::createFundTransactionGroup();
		return true;
	}

	private static function endFundTransactionGroup($ownsTransactionGroup) {
		if ($ownsTransactionGroup) {
			self::$_fundTransactionGroup = '';
		}
	}

	private static function createFundTransactionGroup() {
		return date('YmdHis') . '-' . substr(sha1(uniqid('', true)), 0, 12);
	}

	private static function getCurrentSeasonCycleId(DbConnection $db) {
		if (!self::_hasTable($db, 'season_cycle')) {
			return 0;
		}
		$result = $db->connection->query("SELECT C.`id` FROM `season_cycle` C INNER JOIN `saison` S ON S.`season_cycle_id`=C.`id` GROUP BY C.`id`,C.`status` ORDER BY FIELD(C.`status`,'active','setup','completed'), C.`id` DESC LIMIT 1");
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		return max(0, (int) ($row['id'] ?? 0));
	}

	private static function _hasTable(DbConnection $db, $table) {
		$result = $db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$result = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static function _hasIndex(DbConnection $db, $table, $indexName) {
		$result = $db->connection->query("SHOW INDEX FROM `" . $table . "` WHERE `Key_name` = '" . $db->connection->real_escape_string($indexName) . "'");
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}
}

?>
