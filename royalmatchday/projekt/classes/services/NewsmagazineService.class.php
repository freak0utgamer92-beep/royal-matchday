<?php

class NewsmagazineService {
	const TABLE_ISSUE = 'newsmagazine_issue';
	const TABLE_ARTICLE = 'newsmagazine_article';
	const TABLE_SETTING = 'newsmagazine_setting';
	const TABLE_PROMPT = 'newsmagazine_prompt';
	const TABLE_EXPERT = 'newsmagazine_expert';

	private static $_schemaEnsured = false;
	private static $_articleEditorialColumns = null;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_ISSUE . "` (
			`id` INT(10) NOT NULL AUTO_INCREMENT,
			`liga_id` SMALLINT(5) NOT NULL,
			`saison_id` INT(10) NOT NULL DEFAULT 0,
			`spieltag` SMALLINT(5) NOT NULL DEFAULT 0,
			`title` VARCHAR(255) NOT NULL,
			`status` VARCHAR(16) NOT NULL DEFAULT 'draft',
			`style_key` VARCHAR(32) NOT NULL DEFAULT 'neutral',
			`generated_input_json` MEDIUMTEXT NULL,
			`summary_text` MEDIUMTEXT NULL,
			`created_at` INT(11) NOT NULL,
			`updated_at` INT(11) NOT NULL DEFAULT 0,
			`publish_after_ts` INT(11) NOT NULL DEFAULT 0,
			`published_at` INT(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_nm_issue_liga_status` (`liga_id`,`status`,`created_at`),
			KEY `idx_nm_issue_liga_spieltag` (`liga_id`,`saison_id`,`spieltag`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_ARTICLE . "` (
			`id` INT(10) NOT NULL AUTO_INCREMENT,
			`issue_id` INT(10) NOT NULL,
			`category_key` VARCHAR(32) NOT NULL,
			`title` VARCHAR(255) NOT NULL,
			`body` MEDIUMTEXT NULL,
			`sort_order` SMALLINT(5) NOT NULL DEFAULT 0,
			`source_kind` VARCHAR(20) NOT NULL DEFAULT 'auto',
			`news_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			`story_depth` VARCHAR(16) NOT NULL DEFAULT '',
			`story_id` VARCHAR(96) NOT NULL DEFAULT '',
			`story_phase` VARCHAR(24) NOT NULL DEFAULT '',
			`perspective` VARCHAR(24) NOT NULL DEFAULT '',
			`subject_player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_nm_article_issue` (`issue_id`,`sort_order`),
			KEY `idx_nm_article_story` (`story_id`,`issue_id`),
			KEY `idx_nm_article_player` (`subject_player_id`,`category_key`,`issue_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_SETTING . "` (
			`id` INT(10) NOT NULL AUTO_INCREMENT,
			`liga_id` SMALLINT(5) NOT NULL DEFAULT 0,
			`enabled` TINYINT(1) NOT NULL DEFAULT 1,
			`rhythm` SMALLINT(5) NOT NULL DEFAULT 1,
			`auto_publish` TINYINT(1) NOT NULL DEFAULT 1,
			`delay_minutes` SMALLINT(5) NOT NULL DEFAULT 10,
			`style_key` VARCHAR(32) NOT NULL DEFAULT 'neutral',
			`cat_matchreport` TINYINT(1) NOT NULL DEFAULT 1,
			`cat_preview` TINYINT(1) NOT NULL DEFAULT 1,
			`cat_rumor` TINYINT(1) NOT NULL DEFAULT 1,
			`cat_column` TINYINT(1) NOT NULL DEFAULT 1,
			`cat_interview` TINYINT(1) NOT NULL DEFAULT 1,
			`last_generated_matchday` SMALLINT(5) NOT NULL DEFAULT 0,
			`gpt_enabled` TINYINT(1) NOT NULL DEFAULT 0,
			`gpt_api_key` VARCHAR(255) NULL,
			`gpt_model` VARCHAR(64) NOT NULL DEFAULT 'gpt-4o-mini',
			`updated_at` INT(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nm_setting_liga` (`liga_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_PROMPT . "` (
			`id` INT(10) NOT NULL AUTO_INCREMENT,
			`style_key` VARCHAR(32) NOT NULL,
			`prompt_template` MEDIUMTEXT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_nm_prompt_style` (`style_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_EXPERT . "` (
			`id` INT(10) NOT NULL AUTO_INCREMENT,
			`country_code` VARCHAR(8) NOT NULL DEFAULT 'GLOBAL',
			`name` VARCHAR(80) NOT NULL,
			`style_key` VARCHAR(32) NOT NULL,
			`persona` VARCHAR(255) NULL,
			`active` TINYINT(1) NOT NULL DEFAULT 1,
			`sort_order` SMALLINT(5) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_nm_expert_active` (`active`,`country_code`,`sort_order`,`id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::seedDefaults($db);
		self::ensureSettingColumns($db);
		self::$_schemaEnsured = true;
	}

	private static function ensureSettingColumns(DbConnection $db) {
		$cols = array(
			'cat_voices' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `cat_voices` TINYINT(1) NOT NULL DEFAULT 1",
			'gpt_enabled' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `gpt_enabled` TINYINT(1) NOT NULL DEFAULT 0",
			'gpt_api_key' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `gpt_api_key` VARCHAR(255) NULL",
			'gpt_model' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `gpt_model` VARCHAR(64) NOT NULL DEFAULT 'gpt-4o-mini'",
			'style_mode' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `style_mode` VARCHAR(16) NOT NULL DEFAULT 'fixed'",
			'variation_level' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `variation_level` VARCHAR(16) NOT NULL DEFAULT 'mittel'",
			'length_key' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `length_key` VARCHAR(16) NOT NULL DEFAULT 'mittel'",
			'expert_mode' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `expert_mode` VARCHAR(16) NOT NULL DEFAULT 'rotate'",
			'last_expert_id' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `last_expert_id` INT(10) NOT NULL DEFAULT 0",
			'expert_last_country' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `expert_last_country` VARCHAR(8) NOT NULL DEFAULT 'GLOBAL'",
			'expert_last_ids_json' => "ALTER TABLE `" . self::TABLE_SETTING . "` ADD COLUMN `expert_last_ids_json` MEDIUMTEXT NULL"
		);
		foreach ($cols as $name => $sql) {
			$r = @$db->connection->query("SHOW COLUMNS FROM `" . self::TABLE_SETTING . "` LIKE '" . $db->connection->real_escape_string($name) . "'");
			$exists = ($r && $r->num_rows > 0);
			if ($r) { $r->free(); }
			if (!$exists) {
				@$db->connection->query($sql);
			}
		}
		$r = @$db->connection->query("SHOW COLUMNS FROM `" . self::TABLE_EXPERT . "` LIKE 'country_code'");
		$exists = ($r && $r->num_rows > 0);
		if ($r) { $r->free(); }
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE_EXPERT . "` ADD COLUMN `country_code` VARCHAR(8) NOT NULL DEFAULT 'GLOBAL' AFTER `id`");
		}
	}

	private static function seedDefaults(DbConnection $db) {
		$exists = $db->querySelect('id', self::TABLE_SETTING, 'liga_id = 0', array(), 1);
		$row = $exists ? $exists->fetch_array() : null;
		if ($exists) { $exists->free(); }
		if (!$row) {
			$db->queryInsert(array(
				'liga_id' => '0', 'enabled' => '1', 'rhythm' => '1', 'auto_publish' => '1', 'delay_minutes' => '10',
				'style_key' => 'neutral', 'cat_matchreport' => '1', 'cat_preview' => '1', 'cat_rumor' => '1',
				'cat_column' => '1', 'cat_interview' => '1', 'last_generated_matchday' => '0', 'updated_at' => (string) getNowAsTimestamp()
			), self::TABLE_SETTING);
		}
		$styles = array(
			'neutral' => 'Schreibe sachlich und kompakt.',
			'serioes' => 'Schreibe seriös, analytisch und nüchtern.',
			'emotional' => 'Schreibe emotional und mit mehr Spannung.',
			'humor' => 'Schreibe locker mit Humor, aber ohne Übertreibung.',
			'boulevard' => 'Schreibe zuspitzend wie ein Boulevard-Magazin.'
		);
		foreach ($styles as $k => $tpl) {
			$r = $db->querySelect('id', self::TABLE_PROMPT, "style_key = '%s'", $k, 1);
			$rr = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			if (!$rr) {
				$db->queryInsert(array('style_key' => (string) $k, 'prompt_template' => (string) $tpl), self::TABLE_PROMPT);
			}
		}
		$categoryTemplates = array(
			'standard' => "Erstelle einen kurzen Fußball-Newsartikel.\n\nKontext:\n- Liga: {liga}\n- Spieltag: {spieltag}\n- Teams: {ma1} vs {ma2}\n- Spieler: {sp1}\n- Kategorie: {kategorie}\n- Stil: {stil}\n- Länge: {laenge}\n\nAnforderungen:\n- realistisch wie Sportzeitung\n- keine Floskeln wiederholen\n- variiere Satzanfänge",
			'preview' => "Schreibe eine Spielvorschau für {ma1} gegen {ma2}. Formkurve neutral andeuten, Spannung aufbauen, kein Ergebnis vorwegnehmen. Stil {stil}, Länge {laenge}.",
			'rumor' => "Erstelle ein Transfergerücht zu {sp1}. Nur Spekulation, nutze Begriffe wie angeblich, Insider, Berichten zufolge. Teams optional {ma1}, {ma2}. Stil {stil}, Länge {laenge}.",
			'interview' => "Erstelle ein kurzes Interview-Zitat von {sp1}. Realistisch, keine extremen Aussagen, 1-2 Sätze. Kontext {kontext}. Stil {stil}.",
			'derby' => "Schreibe einen emotionalen Derby-Text für {ma1} gegen {ma2}. Fokus Rivalität, Fans, Bedeutung. Stil emotional oder boulevard.",
			'column' => "Schreibe eine Expertenmeinung zu {ma1} vs {ma2}. Ton analytisch, leicht provokant möglich, maximal 3 Sätze. Stil {stil}."
		);
		foreach ($categoryTemplates as $pk => $ptxt) {
			$r = $db->querySelect('id', self::TABLE_PROMPT, "style_key = '%s'", 'cat_' . $pk, 1);
			$rr = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			if (!$rr) {
				$db->queryInsert(array('style_key' => 'cat_' . $pk, 'prompt_template' => $ptxt), self::TABLE_PROMPT);
			}
		}
		$experts = array(
			// Deutschland
			array('country_code' => 'DE', 'name' => 'Marcel Weber', 'style_key' => 'analytisch', 'persona' => 'ruhig, analytisch', 'sort_order' => 1),
			array('country_code' => 'DE', 'name' => 'Klaus Berger', 'style_key' => 'kritisch', 'persona' => 'hart, kritisch', 'sort_order' => 2),
			array('country_code' => 'DE', 'name' => 'Svenja Neumann', 'style_key' => 'modern', 'persona' => 'modern, datenbasiert', 'sort_order' => 3),
			array('country_code' => 'DE', 'name' => 'Tobias Richter', 'style_key' => 'taktisch', 'persona' => 'fokussiert auf Matchplan', 'sort_order' => 4),
			array('country_code' => 'DE', 'name' => 'Jan Hoffmann', 'style_key' => 'locker', 'persona' => 'locker mit leichter Ironie', 'sort_order' => 5),
			// England
			array('country_code' => 'EN', 'name' => 'James Walker', 'style_key' => 'analytisch', 'persona' => 'klar und präzise', 'sort_order' => 1),
			array('country_code' => 'EN', 'name' => 'Oliver Smith', 'style_key' => 'kritisch', 'persona' => 'direkt und kritisch', 'sort_order' => 2),
			array('country_code' => 'EN', 'name' => 'Harry Collins', 'style_key' => 'modern', 'persona' => 'modern und datenbasiert', 'sort_order' => 3),
			array('country_code' => 'EN', 'name' => 'Liam Turner', 'style_key' => 'taktisch', 'persona' => 'taktisch orientiert', 'sort_order' => 4),
			array('country_code' => 'EN', 'name' => 'Jack Bennett', 'style_key' => 'locker', 'persona' => 'locker und pointiert', 'sort_order' => 5),
			// Frankreich
			array('country_code' => 'FR', 'name' => 'Julien Moreau', 'style_key' => 'analytisch', 'persona' => 'präzise und ruhig', 'sort_order' => 1),
			array('country_code' => 'FR', 'name' => 'Antoine Dubois', 'style_key' => 'kritisch', 'persona' => 'klar und streng', 'sort_order' => 2),
			array('country_code' => 'FR', 'name' => 'Lucas Garnier', 'style_key' => 'modern', 'persona' => 'modern und frisch', 'sort_order' => 3),
			array('country_code' => 'FR', 'name' => 'Pierre Laurent', 'style_key' => 'taktisch', 'persona' => 'tief im Matchplan', 'sort_order' => 4),
			array('country_code' => 'FR', 'name' => 'Maxime Lefevre', 'style_key' => 'emotional', 'persona' => 'emotional und fan-nah', 'sort_order' => 5),
			// Italien
			array('country_code' => 'IT', 'name' => 'Marco Rossi', 'style_key' => 'taktisch', 'persona' => 'defensiv-taktisch', 'sort_order' => 1),
			array('country_code' => 'IT', 'name' => 'Alessandro Bianchi', 'style_key' => 'analytisch', 'persona' => 'ruhig und analytisch', 'sort_order' => 2),
			array('country_code' => 'IT', 'name' => 'Luca Romano', 'style_key' => 'kritisch', 'persona' => 'kritisch und direkt', 'sort_order' => 3),
			array('country_code' => 'IT', 'name' => 'Matteo Conti', 'style_key' => 'modern', 'persona' => 'modern, datenbasiert', 'sort_order' => 4),
			array('country_code' => 'IT', 'name' => 'Davide Esposito', 'style_key' => 'emotional', 'persona' => 'temperamentvoll', 'sort_order' => 5),
			// Niederlande
			array('country_code' => 'NL', 'name' => 'Daan de Vries', 'style_key' => 'analytisch', 'persona' => 'analytisch und sachlich', 'sort_order' => 1),
			array('country_code' => 'NL', 'name' => 'Lars Jansen', 'style_key' => 'taktisch', 'persona' => 'positionsspiel-fokussiert', 'sort_order' => 2),
			array('country_code' => 'NL', 'name' => 'Milan Bakker', 'style_key' => 'modern', 'persona' => 'modern und mutig', 'sort_order' => 3),
			array('country_code' => 'NL', 'name' => 'Sven van Dijk', 'style_key' => 'kritisch', 'persona' => 'kritisch und klar', 'sort_order' => 4),
			array('country_code' => 'NL', 'name' => 'Noah Visser', 'style_key' => 'locker', 'persona' => 'locker und nahbar', 'sort_order' => 5),
			// Türkei
			array('country_code' => 'TR', 'name' => 'Emre Yılmaz', 'style_key' => 'emotional', 'persona' => 'emotional und leidenschaftlich', 'sort_order' => 1),
			array('country_code' => 'TR', 'name' => 'Kerem Kaya', 'style_key' => 'analytisch', 'persona' => 'klar und strukturiert', 'sort_order' => 2),
			array('country_code' => 'TR', 'name' => 'Burak Demir', 'style_key' => 'kritisch', 'persona' => 'kritisch und direkt', 'sort_order' => 3),
			array('country_code' => 'TR', 'name' => 'Hakan Şahin', 'style_key' => 'taktisch', 'persona' => 'taktik-orientiert', 'sort_order' => 4),
			array('country_code' => 'TR', 'name' => 'Oğuz Aydın', 'style_key' => 'locker', 'persona' => 'locker und pointiert', 'sort_order' => 5),
			// Spanien
			array('country_code' => 'ES', 'name' => 'Carlos Martínez', 'style_key' => 'analytisch', 'persona' => 'sachlich und klar', 'sort_order' => 1),
			array('country_code' => 'ES', 'name' => 'Javier López', 'style_key' => 'kritisch', 'persona' => 'kritisch und prägnant', 'sort_order' => 2),
			array('country_code' => 'ES', 'name' => 'Sergio Gómez', 'style_key' => 'taktisch', 'persona' => 'ballbesitz-fokussiert', 'sort_order' => 3),
			array('country_code' => 'ES', 'name' => 'Daniel Ruiz', 'style_key' => 'modern', 'persona' => 'modern, datenbasiert', 'sort_order' => 4),
			array('country_code' => 'ES', 'name' => 'Álvaro Navarro', 'style_key' => 'emotional', 'persona' => 'emotional, fan-nah', 'sort_order' => 5),
			// Portugal
			array('country_code' => 'PT', 'name' => 'João Silva', 'style_key' => 'analytisch', 'persona' => 'ruhig und analytisch', 'sort_order' => 1),
			array('country_code' => 'PT', 'name' => 'Tiago Ferreira', 'style_key' => 'kritisch', 'persona' => 'kritisch und klar', 'sort_order' => 2),
			array('country_code' => 'PT', 'name' => 'Pedro Costa', 'style_key' => 'modern', 'persona' => 'modern und mutig', 'sort_order' => 3),
			array('country_code' => 'PT', 'name' => 'Miguel Santos', 'style_key' => 'taktisch', 'persona' => 'taktisch geschult', 'sort_order' => 4),
			array('country_code' => 'PT', 'name' => 'André Carvalho', 'style_key' => 'locker', 'persona' => 'locker und spontan', 'sort_order' => 5),
			// Brasilien
			array('country_code' => 'BR', 'name' => 'Carlos Eduardo', 'style_key' => 'emotional', 'persona' => 'leidenschaftlich und dynamisch', 'sort_order' => 1),
			array('country_code' => 'BR', 'name' => 'Rafael Souza', 'style_key' => 'analytisch', 'persona' => 'analytisch und ruhig', 'sort_order' => 2),
			array('country_code' => 'BR', 'name' => 'Bruno Santos', 'style_key' => 'locker', 'persona' => 'locker und kreativ', 'sort_order' => 3),
			array('country_code' => 'BR', 'name' => 'Lucas Oliveira', 'style_key' => 'modern', 'persona' => 'modern, datengetrieben', 'sort_order' => 4),
			array('country_code' => 'BR', 'name' => 'Felipe Costa', 'style_key' => 'kritisch', 'persona' => 'kritisch und direkt', 'sort_order' => 5),
			// Argentinien
			array('country_code' => 'AR', 'name' => 'Juan Pérez', 'style_key' => 'emotional', 'persona' => 'temperamentvoll', 'sort_order' => 1),
			array('country_code' => 'AR', 'name' => 'Nicolás Fernández', 'style_key' => 'analytisch', 'persona' => 'sachlich und klar', 'sort_order' => 2),
			array('country_code' => 'AR', 'name' => 'Martín López', 'style_key' => 'kritisch', 'persona' => 'kritisch und präzise', 'sort_order' => 3),
			array('country_code' => 'AR', 'name' => 'Diego Ramírez', 'style_key' => 'taktisch', 'persona' => 'taktisch und diszipliniert', 'sort_order' => 4),
			array('country_code' => 'AR', 'name' => 'Santiago Torres', 'style_key' => 'locker', 'persona' => 'locker mit Charme', 'sort_order' => 5),
			// USA
			array('country_code' => 'US', 'name' => 'Michael Johnson', 'style_key' => 'analytisch', 'persona' => 'datenfokussiert', 'sort_order' => 1),
			array('country_code' => 'US', 'name' => 'David Miller', 'style_key' => 'kritisch', 'persona' => 'klar und direkt', 'sort_order' => 2),
			array('country_code' => 'US', 'name' => 'Chris Anderson', 'style_key' => 'modern', 'persona' => 'modern und prägnant', 'sort_order' => 3),
			array('country_code' => 'US', 'name' => 'Ryan Walker', 'style_key' => 'locker', 'persona' => 'locker und zugänglich', 'sort_order' => 4),
			array('country_code' => 'US', 'name' => 'Tyler Scott', 'style_key' => 'emotional', 'persona' => 'emotional und motivierend', 'sort_order' => 5),
			// Saudi Arabien
			array('country_code' => 'SA', 'name' => 'Fahad Al-Harbi', 'style_key' => 'analytisch', 'persona' => 'sachlich und klar', 'sort_order' => 1),
			array('country_code' => 'SA', 'name' => 'Saud Al-Otaibi', 'style_key' => 'kritisch', 'persona' => 'kritisch und streng', 'sort_order' => 2),
			array('country_code' => 'SA', 'name' => 'Khalid Al-Dossari', 'style_key' => 'taktisch', 'persona' => 'taktisch fokussiert', 'sort_order' => 3),
			array('country_code' => 'SA', 'name' => 'Nasser Al-Qahtani', 'style_key' => 'modern', 'persona' => 'modern und datenorientiert', 'sort_order' => 4),
			array('country_code' => 'SA', 'name' => 'Abdullah Al-Faisal', 'style_key' => 'emotional', 'persona' => 'emotional und fan-nah', 'sort_order' => 5)
		);
		foreach ($experts as $e) {
			$r = $db->querySelect('id', self::TABLE_EXPERT, "country_code = '%s' AND name = '%s'", array((string) $e['country_code'], (string) $e['name']), 1);
			$rw = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			if (!$rw) {
				$db->queryInsert(array(
					'country_code' => (string) $e['country_code'],
					'name' => (string) $e['name'],
					'style_key' => (string) $e['style_key'],
					'persona' => (string) $e['persona'],
					'active' => '1',
					'sort_order' => (string) ((int) $e['sort_order'])
				), self::TABLE_EXPERT);
			}
		}
	}

	public static function getSettings(DbConnection $db, $ligaId) {
		self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$global = self::getSettingRow($db, 0);
		$league = $ligaId > 0 ? self::getSettingRow($db, $ligaId) : array();
		if (!$global) {
			$global = array('enabled' => 1, 'rhythm' => 1, 'auto_publish' => 1, 'delay_minutes' => 10, 'style_key' => 'neutral', 'cat_matchreport' => 1, 'cat_preview' => 1, 'cat_rumor' => 1, 'cat_column' => 1, 'cat_interview' => 1, 'cat_voices' => 1, 'last_generated_matchday' => 0);
		}
		$out = $global;
		foreach ($league as $k => $v) {
			$out[$k] = $v;
		}
		$out['liga_id'] = $ligaId;
		return $out;
	}

	private static function getSettingRow(DbConnection $db, $ligaId) {
		$r = $db->querySelect('*', self::TABLE_SETTING, 'liga_id = %d', (int) $ligaId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return $row ? $row : array();
	}

	public static function saveSettings(DbConnection $db, $ligaId, array $input) {
		self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$data = array(
			'liga_id' => (string) $ligaId,
			'enabled' => !empty($input['enabled']) ? '1' : '0',
			'rhythm' => (string) max(1, min(5, (int) (isset($input['rhythm']) ? $input['rhythm'] : 1))),
			'auto_publish' => !empty($input['auto_publish']) ? '1' : '0',
			'delay_minutes' => (string) max(0, min(240, (int) (isset($input['delay_minutes']) ? $input['delay_minutes'] : 10))),
			'style_key' => substr(trim((string) (isset($input['style_key']) ? $input['style_key'] : 'neutral')), 0, 32),
			'cat_matchreport' => !empty($input['cat_matchreport']) ? '1' : '0',
			'cat_preview' => !empty($input['cat_preview']) ? '1' : '0',
			'cat_rumor' => !empty($input['cat_rumor']) ? '1' : '0',
			'cat_column' => !empty($input['cat_column']) ? '1' : '0',
			'cat_interview' => !empty($input['cat_interview']) ? '1' : '0',
			'cat_voices' => !empty($input['cat_voices']) ? '1' : '0',
			'gpt_enabled' => !empty($input['gpt_enabled']) ? '1' : '0',
			'gpt_api_key' => substr(trim((string) (isset($input['gpt_api_key']) ? $input['gpt_api_key'] : '')), 0, 255),
			'gpt_model' => substr(trim((string) (isset($input['gpt_model']) ? $input['gpt_model'] : 'gpt-4o-mini')), 0, 64),
			'style_mode' => substr(trim((string) (isset($input['style_mode']) ? $input['style_mode'] : 'fixed')), 0, 16),
			'variation_level' => substr(trim((string) (isset($input['variation_level']) ? $input['variation_level'] : 'mittel')), 0, 16),
			'length_key' => substr(trim((string) (isset($input['length_key']) ? $input['length_key'] : 'mittel')), 0, 16),
			'expert_mode' => substr(trim((string) (isset($input['expert_mode']) ? $input['expert_mode'] : 'rotate')), 0, 16),
			'updated_at' => (string) getNowAsTimestamp()
		);
		$current = self::getSettingRow($db, $ligaId);
		if ($current) {
			$db->queryUpdate($data, self::TABLE_SETTING, 'liga_id = %d', $ligaId);
		} else {
			$data['last_generated_matchday'] = '0';
			$db->queryInsert($data, self::TABLE_SETTING);
		}
	}

	public static function getIssuesForLeague(DbConnection $db, $ligaId, $limit = 20) {
		self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$limit = max(1, (int) $limit);
		$t = self::TABLE_ISSUE;
		// Pro Saison+Spieltag+Titel nur eine Zeile (neueste id), damit das Archiv bei früheren Doppel-Generierungen nicht explodiert.
		$sql = 'SELECT I.* FROM `' . $t . '` I INNER JOIN (
				SELECT MAX(id) AS id FROM `' . $t . '`
				WHERE liga_id = ' . $ligaId . " AND status = 'published'
				GROUP BY saison_id, spieltag, TRIM(title)
			) U ON U.id = I.id
			ORDER BY I.published_at DESC, I.id DESC
			LIMIT " . $limit;
		$out = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = $row;
			}
			$res->free();
		}
		return $out;
	}

	public static function getIssueById(DbConnection $db, $issueId, $includeDraft = false) {
		self::ensureSchema($db);
		$where = $includeDraft ? 'id = %d' : 'id = %d AND status = \'published\'';
		$r = $db->querySelect('*', self::TABLE_ISSUE, $where, (int) $issueId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if (!$row) { return null; }
		$arts = $db->querySelect('*', self::TABLE_ARTICLE, 'issue_id = %d ORDER BY sort_order ASC, id ASC', (int) $issueId);
		$row['articles'] = array();
		while ($a = $arts->fetch_array()) { $row['articles'][] = $a; }
		$arts->free();
		return $row;
	}

	public static function processAutoGeneration(WebSoccer $websoccer, DbConnection $db, $onlyLigaId = 0) {
		self::ensureSchema($db);
		self::publishDueDrafts($db);
		$onlyLigaId = (int) $onlyLigaId;
		$where = $onlyLigaId > 0 ? 'is_reserve = 0 AND id = %d ORDER BY id ASC' : 'is_reserve = 0 ORDER BY id ASC';
		$params = $onlyLigaId > 0 ? $onlyLigaId : array();
		$leagues = $db->querySelect('id,name', 'liga', $where, $params);
		while ($league = $leagues->fetch_array()) {
			$ligaId = (int) $league['id'];
			$settings = self::getSettings($db, $ligaId);
			if ((int) (isset($settings['enabled']) ? $settings['enabled'] : 0) !== 1) {
				continue;
			}
			$seasonId = self::getCurrentSeasonIdByLeague($db, $ligaId);
			if ($seasonId < 1) { continue; }
			$latestMd = self::getLatestCompletedMatchday($db, $seasonId, $ligaId);
			// Season preview only before first completed matchday.
			if ($latestMd < 1) {
				self::generateSeasonPreviewIssueIfMissing($websoccer, $db, $ligaId, $seasonId, $settings);
			}
			$maxMd = self::getMaxScheduledMatchday($db, $seasonId, $ligaId);
			if ($maxMd > 0 && $latestMd >= $maxMd) {
				self::generateSeasonReviewIssueIfMissing($websoccer, $db, $ligaId, $seasonId, $maxMd, $settings);
			}
			if ($latestMd < 1) { continue; }
			$lastDone = (int) (isset($settings['last_generated_matchday']) ? $settings['last_generated_matchday'] : 0);
			// New season safety: old matchday markers must not block generation.
			if ($lastDone > $latestMd) {
				$lastDone = 0;
				$db->queryUpdate(
					array('last_generated_matchday' => '0', 'updated_at' => (string) getNowAsTimestamp()),
					self::TABLE_SETTING,
					'liga_id = %d',
					$ligaId
				);
			}
			$rhythm = max(1, (int) (isset($settings['rhythm']) ? $settings['rhythm'] : 1));
			$ex = $db->querySelect(
				'id',
				self::TABLE_ISSUE,
				'liga_id = %d AND saison_id = %d AND spieltag = %d',
				array($ligaId, $seasonId, $latestMd),
				1
			);
			$exRow = $ex ? $ex->fetch_array() : null;
			if ($ex) {
				$ex->free();
			}
			$alreadyExistsForCurrentSeason = !empty($exRow['id']);

			// Immer stoppen, sobald für diesen Spieltag schon eine Ausgabe existiert (auch wenn last_generated_matchday noch 0 ist).
			if ($alreadyExistsForCurrentSeason) {
				if ($lastDone < $latestMd) {
					$db->queryUpdate(
						array('last_generated_matchday' => (string) $latestMd, 'updated_at' => (string) getNowAsTimestamp()),
						self::TABLE_SETTING,
						'liga_id = %d',
						$ligaId
					);
				}
				continue;
			}
			if (($latestMd % $rhythm) !== 0) {
				continue;
			}
			if ($latestMd <= $lastDone) {
				continue;
			}
			// Kein allowDuplicate: sonst wird bei jedem Seitenaufruf erneut generiert (wechselnde Interviews / Archiv-Müll).
			$issueId = self::generateIssueForMatchday($websoccer, $db, $ligaId, $seasonId, $latestMd, $settings, false);
			if ($issueId > 0) {
				$db->queryUpdate(array('last_generated_matchday' => (string) $latestMd, 'updated_at' => (string) getNowAsTimestamp()), self::TABLE_SETTING, 'liga_id = %d', $ligaId);
			}
		}
		$leagues->free();
	}

	public static function ensureSpecialIssuesForLeague(WebSoccer $websoccer, DbConnection $db, $ligaId, array $options = array()) {
		self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$diag = array(
			'liga_id' => $ligaId,
			'season_id' => 0,
			'latest_md' => 0,
			'max_md' => 0,
			'league_teams_count' => 0,
			'preview_issues_before' => 0,
			'preview_issues_after' => 0,
			'preview_inserted' => 0,
			'review_issues_before' => 0,
			'review_issues_after' => 0,
			'review_inserted' => 0,
			'review_season_complete' => 0,
			'forced_preview' => !empty($options['force_preview']) ? 1 : 0
		);
		if ($ligaId < 1) { return $diag; }
		$seasonId = self::getCurrentSeasonIdByLeague($db, $ligaId);
		$diag['season_id'] = (int) $seasonId;
		if ($seasonId < 1) { return $diag; }
		$settings = self::getSettings($db, $ligaId);
		$diag['league_teams_count'] = (int) count(self::getLeagueTeamsSnapshot($db, $ligaId, $seasonId));
		$diag['team_query_ok'] = 0;
		$diag['team_fallback_used'] = 0;
		$diag['teams_from_schedule'] = 0;
		$diag['preview_issues_before'] = (int) self::countSpecialIssues($db, $ligaId, $seasonId, 'Saisonvorschau');
		$latestMd = self::getLatestCompletedMatchday($db, $seasonId, $ligaId);
		$maxMd = self::getMaxScheduledMatchday($db, $seasonId, $ligaId);
		$diag['latest_md'] = (int) $latestMd;
		$diag['max_md'] = (int) $maxMd;
		if (!empty($options['force_preview'])) {
			$diag['preview_inserted'] = self::generateSeasonPreviewIssueForced($websoccer, $db, $ligaId, $seasonId, $settings) ? 1 : 0;
		} elseif ($latestMd < 1) {
			$diag['preview_inserted'] = self::generateSeasonPreviewIssueIfMissing($websoccer, $db, $ligaId, $seasonId, $settings) ? 1 : 0;
		} else {
			$diag['preview_inserted'] = 0;
		}
		$diag['review_issues_before'] = (int) self::countSpecialIssues($db, $ligaId, $seasonId, 'Saisonrückblick');
		$seasonComplete = ($maxMd > 0 && $latestMd >= $maxMd);
		$diag['review_season_complete'] = $seasonComplete ? 1 : 0;
		if ($seasonComplete) {
			self::generateSeasonReviewIssueIfMissing($websoccer, $db, $ligaId, $seasonId, $maxMd, $settings);
		}
		$diag['preview_issues_after'] = (int) self::countSpecialIssues($db, $ligaId, $seasonId, 'Saisonvorschau');
		$diag['review_issues_after'] = (int) self::countSpecialIssues($db, $ligaId, $seasonId, 'Saisonrückblick');
		$diag['review_inserted'] = ($diag['review_issues_after'] > $diag['review_issues_before']) ? 1 : 0;
		return $diag;
	}

	private static function countSpecialIssues(DbConnection $db, $ligaId, $seasonId, $needle) {
		$r = $db->querySelect(
			'COUNT(*) AS hits',
			self::TABLE_ISSUE,
			"liga_id = %d AND saison_id = %d AND title LIKE '%s'",
			array((int) $ligaId, (int) $seasonId, '%' . trim((string) $needle) . '%'),
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return (int) ($row['hits'] ?? 0);
	}

	private static function getMaxScheduledMatchday(DbConnection $db, $seasonId, $ligaId) {
		$sql = "SELECT MAX(spieltag) AS mx
			FROM spiel
			WHERE saison_id = " . (int) $seasonId . " AND liga_id = " . (int) $ligaId . " AND spieltyp = 'Ligaspiel'";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		return $row ? (int) ($row['mx'] ?? 0) : 0;
	}

	private static function hasSpecialIssue(DbConnection $db, $ligaId, $seasonId, $needle) {
		$needle = trim((string) $needle);
		if ($needle === '') { return false; }
		$r = $db->querySelect(
			'id',
			self::TABLE_ISSUE,
			"liga_id = %d AND saison_id = %d AND title LIKE '%s' ORDER BY id DESC",
			array((int) $ligaId, (int) $seasonId, '%' . $needle . '%'),
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return !empty($row['id']);
	}

	private static function generateSeasonPreviewIssueIfMissing(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, array $settings) {
		if (self::hasSpecialIssue($db, $ligaId, $seasonId, 'Saisonvorschau')) {
			return false;
		}
		$issue = self::buildSeasonPreviewIssuePayload($websoccer, $db, $ligaId, $seasonId, $settings);
		if (!$issue || !isset($issue['articles']) || count($issue['articles']) < 1) {
			return false;
		}
		self::insertSpecialIssue($db, (int) $ligaId, (int) $seasonId, 1, (string) $issue['title'], (array) $issue['input'], (array) $issue['articles']);
		return true;
	}

	private static function generateSeasonPreviewIssueForced(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, array $settings) {
		$issue = self::buildSeasonPreviewIssuePayload($websoccer, $db, $ligaId, $seasonId, $settings);
		if (!$issue || !isset($issue['articles']) || count($issue['articles']) < 1) {
			return false;
		}
		self::insertSpecialIssue($db, (int) $ligaId, (int) $seasonId, 1, (string) $issue['title'], (array) $issue['input'], (array) $issue['articles']);
		return true;
	}

	private static function generateSeasonReviewIssueIfMissing(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday, array $settings) {
		if (self::hasSpecialIssue($db, $ligaId, $seasonId, 'Saisonrückblick')) {
			return;
		}
		$issue = self::buildSeasonReviewIssuePayload($websoccer, $db, $ligaId, $seasonId, $matchday, $settings);
		if (!$issue || !isset($issue['articles']) || count($issue['articles']) < 1) {
			return;
		}
		self::insertSpecialIssue($db, (int) $ligaId, (int) $seasonId, (int) $matchday, (string) $issue['title'], (array) $issue['input'], (array) $issue['articles']);
	}

	private static function insertSpecialIssue(DbConnection $db, $ligaId, $seasonId, $matchday, $title, array $input, array $articles) {
		$now = (int) getNowAsTimestamp();
		$db->queryInsert(array(
			'liga_id' => (string) (int) $ligaId,
			'saison_id' => (string) (int) $seasonId,
			'spieltag' => (string) max(1, (int) $matchday),
			'title' => self::sanitizeDbText((string) $title),
			'status' => 'published',
			'style_key' => 'neutral',
			'generated_input_json' => self::sanitizeDbText(json_encode($input)),
			'summary_text' => self::sanitizeDbText(self::buildSummaryText($articles)),
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
			'publish_after_ts' => '0',
			'published_at' => (string) $now
		), self::TABLE_ISSUE);
		$issueId = (int) $db->getLastInsertedId();
		$sort = 0;
		foreach ($articles as $article) {
			if (!is_array($article) || empty($article['title'])) { continue; }
			$db->queryInsert(self::articleInsertData($db, array(
				'issue_id' => (string) $issueId,
				'category_key' => (string) (isset($article['category']) ? $article['category'] : 'special'),
				'title' => self::sanitizeDbText((string) $article['title']),
				'body' => self::sanitizeDbText((string) (isset($article['body']) ? $article['body'] : '')),
				'sort_order' => (string) $sort,
				'source_kind' => 'special'
			), $article), self::TABLE_ARTICLE);
			$sort++;
		}
	}

	public static function generateIssueForMatchday(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday, array $settings = array(), $allowDuplicate = false) {
		self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) { return 0; }

		if (!$allowDuplicate) {
			$r = $db->querySelect('id', self::TABLE_ISSUE, 'liga_id = %d AND saison_id = %d AND spieltag = %d', array($ligaId, $seasonId, $matchday), 1);
			$exists = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
			if ($exists) { return (int) $exists['id']; }
		}

		if (empty($settings)) {
			$settings = self::getSettings($db, $ligaId);
		}
		$style = (string) (isset($settings['style_key']) ? $settings['style_key'] : 'neutral');
		$styleMode = (string) (isset($settings['style_mode']) ? $settings['style_mode'] : 'fixed');
		if ($styleMode === 'random') {
			$pool = array('neutral','serioes','emotional','humor','boulevard');
			$style = $pool[array_rand($pool)];
		}
		$lengthKey = (string) (isset($settings['length_key']) ? $settings['length_key'] : 'mittel');
		$variationLevel = (string) (isset($settings['variation_level']) ? $settings['variation_level'] : 'mittel');
		$leagueName = 'Liga ' . $ligaId;
		if (class_exists('LeagueDataService')) {
			$league = LeagueDataService::getLeagueById($websoccer, $db, $ligaId);
			$leagueName = isset($league['league_name']) ? (string) $league['league_name'] : ('Liga ' . $ligaId);
		} else {
			$lr = $db->querySelect('name', 'liga', 'id = %d', (int) $ligaId, 1);
			$lrow = $lr ? $lr->fetch_array() : null;
			if ($lr) { $lr->free(); }
			if ($lrow && !empty($lrow['name'])) {
				$leagueName = (string) $lrow['name'];
			}
		}

		$matches = self::getMatchdayMatches($db, $seasonId, $ligaId, $matchday);
		if (count($matches) < 1) { return 0; }
		$nextMatches = self::getMatchdayMatches($db, $seasonId, $ligaId, $matchday + 1, false);
		$prevSummaries = self::getRecentIssueSummaries($db, $ligaId, 3);
		$input = array(
			'liga' => $leagueName,
			'spieltag' => $matchday,
			'style' => $style,
			'results' => $matches,
			'next_matchday' => $nextMatches,
			'recent_summaries' => $prevSummaries
		);

		$articles = array();
		if ((int) (isset($settings['cat_matchreport']) ? $settings['cat_matchreport'] : 1) === 1) {
			$articles[] = self::buildMatchReportArticle($db, $ligaId, $seasonId, $leagueName, $matchday, $matches, $style);
		}
		$articles[] = self::buildLeaguePulseArticle($db, $seasonId, $ligaId, $leagueName, $matchday, $matches);
		if ((int) (isset($settings['cat_preview']) ? $settings['cat_preview'] : 1) === 1) {
			$articles[] = self::buildPreviewArticle($db, $seasonId, $ligaId, $leagueName, $matchday + 1, $nextMatches, $lengthKey);
		}
		if ((int) (isset($settings['cat_rumor']) ? $settings['cat_rumor'] : 1) === 1) {
			$articles[] = self::buildRumorArticle($db, $ligaId, $seasonId, $matchday, $lengthKey);
			$lockerArt = self::buildLockerRoomPressArticle($websoccer, $db, $ligaId, $lengthKey);
			if ($lockerArt && isset($lockerArt['title']) && strlen((string) $lockerArt['title'])) {
				$lockerArt['category'] = 'locker_room';
				$articles[] = $lockerArt;
			}
			if (class_exists('TeamHierarchyMagazineService')) {
				$hPress = TeamHierarchyMagazineService::buildHierarchyPressArticle($websoccer, $db, $ligaId, $nextMatches, $matches);
				if ($hPress && isset($hPress['title']) && strlen((string) $hPress['title'])) {
					$hPress['category'] = 'hierarchy';
					$articles[] = $hPress;
				}
			}
		}
		$expert = self::pickExpert($db, $ligaId, $settings);
		if ((int) (isset($settings['cat_column']) ? $settings['cat_column'] : 1) === 1) {
			$articles[] = self::buildColumnArticle($matches, $style, $expert, $lengthKey);
		}
		if ((int) (isset($settings['cat_interview']) ? $settings['cat_interview'] : 1) === 1) {
			$articles[] = self::buildInterviewArticle($websoccer, $db, $ligaId, $lengthKey);
			if (class_exists('TeamHierarchyMagazineService')) {
				$voiceArt = TeamHierarchyMagazineService::buildVoiceArticle($websoccer, $db, $ligaId, $nextMatches, $matches);
				if ($voiceArt && isset($voiceArt['title']) && strlen((string) $voiceArt['title'])) {
					$articles[] = $voiceArt;
				}
			}
		}
		if ((int) (isset($settings['cat_voices']) ? $settings['cat_voices'] : 1) === 1 && class_exists('PressInterviewMagazineService')) {
			$pressVoice = PressInterviewMagazineService::buildVoicesArticle($websoccer, $db, $ligaId, $nextMatches, $matches);
			if ($pressVoice && isset($pressVoice['title']) && strlen((string) $pressVoice['title'])) {
				$articles[] = $pressVoice;
			}
		}
		$gptEnabled = ((int) (isset($settings['gpt_enabled']) ? $settings['gpt_enabled'] : 0) === 1);
		$gptApiKey = trim((string) (isset($settings['gpt_api_key']) ? $settings['gpt_api_key'] : ''));
		$gptModel = trim((string) (isset($settings['gpt_model']) ? $settings['gpt_model'] : 'gpt-4o-mini'));
		if ($gptEnabled && strlen($gptApiKey) > 10) {
			$promptTemplates = self::getPromptTemplates($db);
			$historyBodies = self::getRecentArticleBodies($db, $ligaId, 18);
			$articles = self::rewriteArticlesWithGpt($articles, $input, $style, $gptApiKey, $gptModel, $promptTemplates, $historyBodies, $lengthKey, $variationLevel, $expert);
		}
		$articles = array_values(array_filter($articles, function($a) { return is_array($a) && !empty($a['title']); }));
		$articles = self::applyEditorialScoring($articles, 'league|' . $ligaId . '|season|' . $seasonId . '|matchday|' . $matchday);
		if (count($articles) < 1) { return 0; }

		$title = 'Newsmagazin ' . $leagueName . ' - Spieltag ' . $matchday;
		$now = (int) getNowAsTimestamp();
		$autoPublish = (int) (isset($settings['auto_publish']) ? $settings['auto_publish'] : 1) === 1;
		$delay = max(0, (int) (isset($settings['delay_minutes']) ? $settings['delay_minutes'] : 10)) * 60;
		$status = $autoPublish && $delay <= 0 ? 'published' : 'draft';
		$publishAfter = $autoPublish ? ($now + $delay) : 0;
		$publishedAt = ($status === 'published') ? $now : 0;

		$db->queryInsert(array(
			'liga_id' => (string) $ligaId,
			'saison_id' => (string) $seasonId,
			'spieltag' => (string) $matchday,
			'title' => self::sanitizeDbText($title),
			'status' => $status,
			'style_key' => $style,
			'generated_input_json' => self::sanitizeDbText(json_encode($input)),
			'summary_text' => self::sanitizeDbText(self::buildSummaryText($articles)),
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
			'publish_after_ts' => (string) $publishAfter,
			'published_at' => (string) $publishedAt
		), self::TABLE_ISSUE);
		$issueId = (int) $db->getLastInsertedId();

		$sort = 0;
		foreach ($articles as $article) {
			$db->queryInsert(self::articleInsertData($db, array(
				'issue_id' => (string) $issueId,
				'category_key' => (string) $article['category'],
				'title' => self::sanitizeDbText((string) $article['title']),
				'body' => self::sanitizeDbText((string) $article['body']),
				'sort_order' => (string) $sort,
				'source_kind' => 'auto'
			), $article), self::TABLE_ARTICLE);
			$sort++;
		}
		return $issueId;
	}

	private static function sanitizeDbText($text) {
		$text = (string) $text;
		if ($text === '') {
			return $text;
		}
		// DB tables here use utf8 (3-byte), so remove emoji/non-BMP characters.
		$text = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $text);
		return (string) $text;
	}

	private static function articleInsertData(DbConnection $db, array $base, array $article) {
		if (self::$_articleEditorialColumns === null) {
			self::$_articleEditorialColumns = self::hasTableColumn($db, self::TABLE_ARTICLE, 'news_score');
		}
		if (!self::$_articleEditorialColumns) return $base;
		$base['news_score'] = (string) max(0, min(100, (int) ($article['news_score'] ?? 0)));
		$base['story_depth'] = substr((string) ($article['story_depth'] ?? ''), 0, 16);
		$base['story_id'] = substr((string) ($article['story_id'] ?? ''), 0, 96);
		$base['story_phase'] = substr((string) ($article['story_phase'] ?? ''), 0, 24);
		$base['perspective'] = substr((string) ($article['perspective'] ?? ''), 0, 24);
		$base['subject_player_id'] = (string) max(0, (int) ($article['subject_player_id'] ?? 0));
		return $base;
	}

	private static function applyEditorialScoring(array $articles, $seed) {
		$bases = array('matchreport' => 72, 'league_pulse' => 58, 'preview' => 60, 'rumor' => 62, 'locker_room' => 64, 'hierarchy' => 66, 'column' => 52, 'interview' => 56, 'voices' => 54, 'transfer_feature' => 75);
		$out = array(); $seen = array();
		foreach ($articles as $index => $article) {
			$title = trim((string) ($article['title'] ?? '')); $body = trim((string) ($article['body'] ?? ''));
			$key = strtolower(preg_replace('/\s+/', ' ', $title . '|' . $body));
			if ($title === '' || isset($seen[$key])) continue;
			$seen[$key] = true; $category = (string) ($article['category'] ?? 'other');
			if (!isset($article['news_score'])) $article['news_score'] = min(84, (int) ($bases[$category] ?? 45) + (int) floor(strlen($body) / 180));
			if (empty($article['story_depth'])) $article['story_depth'] = NewsmagazineEditorialService::depthForScore((int) $article['news_score']);
			if (empty($article['story_id'])) $article['story_id'] = $category . '_' . substr(sha1((string) $seed . '|' . $title . '|' . $index), 0, 24);
			$out[] = $article;
		}
		return $out;
	}

	private static function getCurrentSeasonIdByLeague(DbConnection $db, $ligaId) {
		$r = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = \'0\' ORDER BY id DESC', (int) $ligaId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return $row ? (int) $row['id'] : 0;
	}

	private static function getLatestCompletedMatchday(DbConnection $db, $seasonId, $ligaId) {
		$sql = "SELECT M.spieltag
			FROM spiel M
			WHERE M.saison_id = " . (int) $seasonId . " AND M.spieltyp = 'Ligaspiel' AND M.liga_id = " . (int) $ligaId . "
			GROUP BY M.spieltag
			HAVING SUM(CASE WHEN M.berechnet = '1' THEN 1 ELSE 0 END) = COUNT(*)
			ORDER BY M.spieltag DESC LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		return $row ? (int) $row['spieltag'] : 0;
	}

	private static function getMatchdayMatches(DbConnection $db, $seasonId, $ligaId, $matchday, $onlyComputed = true) {
		$where = "M.saison_id = %d AND M.liga_id = %d AND M.spieltyp = 'Ligaspiel' AND M.spieltag = %d";
		$params = array((int) $seasonId, (int) $ligaId, (int) $matchday);
		if ($onlyComputed) {
			$where .= " AND M.berechnet = '1'";
		}
		$from = 'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein';
		$cols = array(
			'M.id' => 'id',
			'M.spieltag' => 'spieltag',
			'M.home_verein' => 'home_id',
			'M.gast_verein' => 'guest_id',
			'H.name' => 'home_name',
			'G.name' => 'guest_name',
			'H.bild' => 'home_logo',
			'G.bild' => 'guest_logo',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals',
			'M.berechnet' => 'berechnet'
		);
		$r = $db->querySelect($cols, $from, $where . ' ORDER BY M.id ASC', $params, 64);
		$out = array();
		while ($row = $r->fetch_array()) { $out[] = $row; }
		$r->free();
		return $out;
	}

	private static function getRecentIssueSummaries(DbConnection $db, $ligaId, $limit) {
		$r = $db->querySelect('summary_text', self::TABLE_ISSUE, 'liga_id = %d AND status = \'published\' ORDER BY published_at DESC, id DESC', (int) $ligaId, (int) $limit);
		$out = array();
		while ($row = $r->fetch_array()) {
			$s = trim((string) (isset($row['summary_text']) ? $row['summary_text'] : ''));
			if ($s !== '') { $out[] = $s; }
		}
		$r->free();
		return $out;
	}

	private static function stylePhrase($style, array $map) {
		$style = (string) $style;
		if (isset($map[$style])) { return $map[$style]; }
		return $map['neutral'];
	}

	/**
	 * Tabellenplätze (1 = Tabellenführer) je Vereins-ID.
	 *
	 * @return array<int,int>
	 */
	private static function getLeagueTableRanksForMagazine(DbConnection $db, $ligaId) {
		$ligaId = (int) $ligaId;
		$r = $db->querySelect('id, sa_punkte, sa_tore, sa_gegentore, sa_siege', 'verein', 'liga_id = %d AND nationalteam = 0', $ligaId, 60);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		usort($rows, function($a, $b) {
			$pa = isset($a['sa_punkte']) ? (int) $a['sa_punkte'] : 0;
			$pb = isset($b['sa_punkte']) ? (int) $b['sa_punkte'] : 0;
			if ($pa !== $pb) {
				return ($pa > $pb) ? -1 : 1;
			}
			$da = (isset($a['sa_tore']) ? (int) $a['sa_tore'] : 0) - (isset($a['sa_gegentore']) ? (int) $a['sa_gegentore'] : 0);
			$dbd = (isset($b['sa_tore']) ? (int) $b['sa_tore'] : 0) - (isset($b['sa_gegentore']) ? (int) $b['sa_gegentore'] : 0);
			if ($da !== $dbd) {
				return ($da > $dbd) ? -1 : 1;
			}
			$sa = isset($a['sa_siege']) ? (int) $a['sa_siege'] : 0;
			$sb = isset($b['sa_siege']) ? (int) $b['sa_siege'] : 0;
			if ($sa !== $sb) {
				return ($sa > $sb) ? -1 : 1;
			}
			return 0;
		});
		$out = array();
		$rank = 1;
		foreach ($rows as $row) {
			$out[(int) $row['id']] = $rank;
			$rank++;
		}
		return $out;
	}

	/**
	 * @return array<string,int>
	 */
	private static function emptyTeamFormProfile() {
		return array(
			'win_streak' => 0,
			'loss_streak' => 0,
			'wins_last5' => 0,
			'games_last5' => 0,
			'unbeaten_streak' => 0
		);
	}

	/**
	 * Chronologische W/L/D-Liste (ältestes Spiel zuerst) → Formkennzahlen.
	 *
	 * @param array<int,string> $chrono
	 * @return array<string,int>
	 */
	private static function deriveFormProfileFromSequence(array $chrono) {
		$empty = self::emptyTeamFormProfile();
		if (count($chrono) < 1) {
			return $empty;
		}
		$rev = array_reverse($chrono);
		$win_streak = 0;
		for ($i = 0; $i < count($rev); $i++) {
			if ($rev[$i] === 'W') {
				$win_streak++;
			} else {
				break;
			}
		}
		$loss_streak = 0;
		for ($i = 0; $i < count($rev); $i++) {
			if ($rev[$i] === 'L') {
				$loss_streak++;
			} else {
				break;
			}
		}
		$unbeaten_streak = 0;
		for ($i = 0; $i < count($rev); $i++) {
			if ($rev[$i] === 'W' || $rev[$i] === 'D') {
				$unbeaten_streak++;
			} else {
				break;
			}
		}
		$last5 = array_slice($rev, 0, 5);
		$wins_last5 = 0;
		for ($i = 0; $i < count($last5); $i++) {
			if ($last5[$i] === 'W') {
				$wins_last5++;
			}
		}
		return array(
			'win_streak' => $win_streak,
			'loss_streak' => $loss_streak,
			'wins_last5' => $wins_last5,
			'games_last5' => count($last5),
			'unbeaten_streak' => $unbeaten_streak
		);
	}

	/**
	 * Letzte Ligaspiele vor dem angegebenen Spieltag → Form pro Verein.
	 *
	 * @return array<int,array<string,int>>
	 */
	private static function buildLeagueTeamFormProfiles(DbConnection $db, $seasonId, $ligaId, $beforeMatchday) {
		$seasonId = (int) $seasonId;
		$ligaId = (int) $ligaId;
		$beforeMatchday = (int) $beforeMatchday;
		$byTeam = array();
		if ($seasonId < 1 || $ligaId < 1 || $beforeMatchday < 2) {
			return $byTeam;
		}
		$sql = "SELECT home_verein AS hid, gast_verein AS gid, home_tore AS ht, gast_tore AS gt
			FROM spiel
			WHERE saison_id = " . $seasonId . " AND liga_id = " . $ligaId . "
				AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND spieltag < " . $beforeMatchday . "
			ORDER BY spieltag ASC, id ASC";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $byTeam;
		}
		while ($row = $res->fetch_assoc()) {
			$h = isset($row['hid']) ? (int) $row['hid'] : 0;
			$g = isset($row['gid']) ? (int) $row['gid'] : 0;
			$ht = isset($row['ht']) ? (int) $row['ht'] : 0;
			$gt = isset($row['gt']) ? (int) $row['gt'] : 0;
			if ($h < 1 || $g < 1) {
				continue;
			}
			if (!isset($byTeam[$h])) {
				$byTeam[$h] = array();
			}
			if (!isset($byTeam[$g])) {
				$byTeam[$g] = array();
			}
			if ($ht > $gt) {
				$byTeam[$h][] = 'W';
				$byTeam[$g][] = 'L';
			} elseif ($gt > $ht) {
				$byTeam[$g][] = 'W';
				$byTeam[$h][] = 'L';
			} else {
				$byTeam[$h][] = 'D';
				$byTeam[$g][] = 'D';
			}
		}
		$res->free();
		$out = array();
		foreach ($byTeam as $tid => $seq) {
			$out[(int) $tid] = self::deriveFormProfileFromSequence($seq);
		}
		return $out;
	}

	private static function teamTrainerPressureStory($rank, $n, array $form, $relFrom) {
		$rank = (int) $rank;
		$n = (int) $n;
		$relFrom = (int) $relFrom;
		if ($rank < 1 || $n < 1) {
			return false;
		}
		$inRel = ($rank >= $relFrom);
		$lowerHalf = ($rank > (int) max(1, floor($n * 0.55)));
		if (!$inRel && !$lowerHalf) {
			return false;
		}
		$l = isset($form['loss_streak']) ? (int) $form['loss_streak'] : 0;
		$w5 = isset($form['wins_last5']) ? (int) $form['wins_last5'] : 0;
		$g5 = isset($form['games_last5']) ? (int) $form['games_last5'] : 0;
		if ($l >= 2) {
			return true;
		}
		if ($g5 >= 4 && $w5 === 0) {
			return true;
		}
		if ($inRel && $l >= 1 && $g5 >= 3) {
			return true;
		}
		return false;
	}

	/**
	 * Story-Punkte ohne Ergebnis (Vorschau) bzw. Ergänzung zu Toren (Spielbericht).
	 *
	 * @param array<string,int> $hForm
	 * @param array<string,int> $gForm
	 */
	private static function scoreMagazineNarrativeInterest($hRank, $gRank, $n, array $hForm, array $gForm, $isDerby) {
		$score = 0;
		$n = max(1, (int) $n);
		$hRank = (int) $hRank;
		$gRank = (int) $gRank;

		$topCut = max(3, (int) ceil($n * 0.20));
		$relSlots = max(3, (int) ceil($n * 0.22));
		$relFrom = $n - $relSlots + 1;

		$hTop = ($hRank <= $topCut);
		$gTop = ($gRank <= $topCut);
		$hRel = ($hRank >= $relFrom);
		$gRel = ($gRank >= $relFrom);

		if ($hTop && $gTop) {
			$score += 142;
		} elseif ($hRel && $gRel) {
			$score += 138;
		} elseif (($hTop && $gRel) || ($gTop && $hRel)) {
			$score += 108;
		}

		if ($isDerby) {
			$score += 80;
		}

		$hW = isset($hForm['win_streak']) ? (int) $hForm['win_streak'] : 0;
		$hL = isset($hForm['loss_streak']) ? (int) $hForm['loss_streak'] : 0;
		$gW = isset($gForm['win_streak']) ? (int) $gForm['win_streak'] : 0;
		$gL = isset($gForm['loss_streak']) ? (int) $gForm['loss_streak'] : 0;

		if ($hL >= 4 || $gL >= 4) {
			$score += 88;
		} elseif ($hL >= 3 || $gL >= 3) {
			$score += 72;
		} elseif ($hL >= 2 || $gL >= 2) {
			$score += 30;
		}

		if ($hW >= 5 || $gW >= 5) {
			$score += 90;
		} elseif ($hW >= 4 || $gW >= 4) {
			$score += 78;
		} elseif (($hW >= 3 && $hTop) || ($gW >= 3 && $gTop)) {
			$score += 50;
		} elseif ($hW >= 3 || $gW >= 3) {
			$score += 40;
		}

		$hU = isset($hForm['unbeaten_streak']) ? (int) $hForm['unbeaten_streak'] : 0;
		$gU = isset($gForm['unbeaten_streak']) ? (int) $gForm['unbeaten_streak'] : 0;
		if ($hU >= 8 || $gU >= 8) {
			$score += 46;
		} elseif ($hU >= 6 || $gU >= 6) {
			$score += 32;
		}

		$euA = $topCut + 1;
		$euB = min($relFrom - 1, max($euA, (int) floor($n * 0.50)));
		if ($euB >= $euA) {
			if ($hRank >= $euA && $hRank <= $euB && $gRank >= $euA && $gRank <= $euB) {
				$score += 44;
			}
		}

		if (self::teamTrainerPressureStory($hRank, $n, $hForm, $relFrom)) {
			$score += 54;
		}
		if (self::teamTrainerPressureStory($gRank, $n, $gForm, $relFrom)) {
			$score += 54;
		}

		if ($n >= 8 && abs($hRank - $gRank) <= 2) {
			$score += 20;
		}

		return $score;
	}

	/**
	 * Story-Punkte inkl. Torzahl (bereits gespielt).
	 *
	 * @param array<string,mixed> $m
	 * @param array<string,int> $hForm
	 * @param array<string,int> $gForm
	 */
	private static function scoreMagazineStoryMatch(array $m, $hRank, $gRank, $n, array $hForm, array $gForm, $isDerby) {
		$hg = isset($m['home_goals']) ? (int) $m['home_goals'] : 0;
		$gg = isset($m['guest_goals']) ? (int) $m['guest_goals'] : 0;
		$goals = $hg + $gg;
		return min(16, $goals * 2) + self::scoreMagazineNarrativeInterest($hRank, $gRank, $n, $hForm, $gForm, $isDerby);
	}

	/**
	 * Wählt die spieltagsrelevanteste Partie (nicht nur torreichste).
	 *
	 * @param array<int,array<string,mixed>> $matches
	 * @return array<string,mixed>|null
	 */
	public static function pickStoryMatchForMagazine(DbConnection $db, $seasonId, $ligaId, $matchday, array $matches) {
		if (count($matches) < 1) {
			return null;
		}
		if (count($matches) === 1) {
			return $matches[0];
		}
		$seasonId = (int) $seasonId;
		$ligaId = (int) $ligaId;
		$matchday = (int) $matchday;
		$ranks = self::getLeagueTableRanksForMagazine($db, $ligaId);
		$nTeams = max(1, count($ranks));
		$formMap = self::buildLeagueTeamFormProfiles($db, $seasonId, $ligaId, $matchday);

		$best = null;
		$bestScore = -1;
		foreach ($matches as $m) {
			$hid = (int) (isset($m['home_id']) ? $m['home_id'] : 0);
			$gid = (int) (isset($m['guest_id']) ? $m['guest_id'] : 0);
			$hRank = ($hid > 0 && isset($ranks[$hid])) ? (int) $ranks[$hid] : 50;
			$gRank = ($gid > 0 && isset($ranks[$gid])) ? (int) $ranks[$gid] : 50;
			$hForm = isset($formMap[$hid]) ? $formMap[$hid] : self::emptyTeamFormProfile();
			$gForm = isset($formMap[$gid]) ? $formMap[$gid] : self::emptyTeamFormProfile();
			$hn = isset($m['home_name']) ? (string) $m['home_name'] : '';
			$gn = isset($m['guest_name']) ? (string) $m['guest_name'] : '';
			$derby = self::isClassicDerbyName($hn, $gn);
			$sc = self::scoreMagazineStoryMatch($m, $hRank, $gRank, $nTeams, $hForm, $gForm, $derby);
			if ($best === null) {
				$best = $m;
				$bestScore = $sc;
				continue;
			}
			if ($sc > $bestScore) {
				$bestScore = $sc;
				$best = $m;
				continue;
			}
			if ($sc === $bestScore) {
				$tga = (isset($m['home_goals']) ? (int) $m['home_goals'] : 0) + (isset($m['guest_goals']) ? (int) $m['guest_goals'] : 0);
				$tgb = (isset($best['home_goals']) ? (int) $best['home_goals'] : 0) + (isset($best['guest_goals']) ? (int) $best['guest_goals'] : 0);
				if ($tga > $tgb) {
					$best = $m;
				} elseif ($tga === $tgb) {
					$ida = (int) (isset($m['id']) ? $m['id'] : 0);
					$idb = (int) (isset($best['id']) ? $best['id'] : 0);
					if ($ida > 0 && $idb > 0 && $ida < $idb) {
						$best = $m;
					}
				}
			}
		}
		return $best;
	}

	/**
	 * Topspiel für die Vorschau (nächster Spieltag): gleiche Story-Gewichtung wie beim Spielbericht, aber ohne Tore.
	 * Form = alle bislang berechneten Ligaspiele vor dem gewählten Spieltag ($nextMatchday).
	 *
	 * @param array<int,array<string,mixed>> $fixtures
	 * @return array<string,mixed>|null
	 */
	public static function pickStoryPreviewMatchForMagazine(DbConnection $db, $seasonId, $ligaId, $nextMatchday, array $fixtures) {
		if (count($fixtures) < 1) {
			return null;
		}
		if (count($fixtures) === 1) {
			return $fixtures[0];
		}
		$seasonId = (int) $seasonId;
		$ligaId = (int) $ligaId;
		$nextMatchday = (int) $nextMatchday;
		$ranks = self::getLeagueTableRanksForMagazine($db, $ligaId);
		$nTeams = max(1, count($ranks));
		$formMap = self::buildLeagueTeamFormProfiles($db, $seasonId, $ligaId, $nextMatchday);

		$best = null;
		$bestScore = -1;
		$bestRankGap = 999;
		foreach ($fixtures as $m) {
			$hid = (int) (isset($m['home_id']) ? $m['home_id'] : 0);
			$gid = (int) (isset($m['guest_id']) ? $m['guest_id'] : 0);
			$hRank = ($hid > 0 && isset($ranks[$hid])) ? (int) $ranks[$hid] : 50;
			$gRank = ($gid > 0 && isset($ranks[$gid])) ? (int) $ranks[$gid] : 50;
			$hForm = isset($formMap[$hid]) ? $formMap[$hid] : self::emptyTeamFormProfile();
			$gForm = isset($formMap[$gid]) ? $formMap[$gid] : self::emptyTeamFormProfile();
			$hn = isset($m['home_name']) ? (string) $m['home_name'] : '';
			$gn = isset($m['guest_name']) ? (string) $m['guest_name'] : '';
			$derby = self::isClassicDerbyName($hn, $gn);
			$sc = self::scoreMagazineNarrativeInterest($hRank, $gRank, $nTeams, $hForm, $gForm, $derby);
			$rankGap = abs($hRank - $gRank);
			if ($best === null) {
				$best = $m;
				$bestScore = $sc;
				$bestRankGap = $rankGap;
				continue;
			}
			if ($sc > $bestScore) {
				$bestScore = $sc;
				$best = $m;
				$bestRankGap = $rankGap;
				continue;
			}
			if ($sc === $bestScore) {
				if ($rankGap < $bestRankGap) {
					$best = $m;
					$bestRankGap = $rankGap;
				} elseif ($rankGap === $bestRankGap) {
					$ida = (int) (isset($m['id']) ? $m['id'] : 0);
					$idb = (int) (isset($best['id']) ? $best['id'] : 0);
					if ($ida > 0 && $idb > 0 && $ida < $idb) {
						$best = $m;
					}
				}
			}
		}
		return $best;
	}

	private static function isClassicDerbyName($homeName, $guestName) {
		$h = function_exists('mb_strtolower') ? mb_strtolower((string) $homeName, 'UTF-8') : strtolower((string) $homeName);
		$g = function_exists('mb_strtolower') ? mb_strtolower((string) $guestName, 'UTF-8') : strtolower((string) $guestName);
		$tokens = array('united', 'city', 'real', 'atletico', 'atleti', 'barcelona', 'bayern', 'dortmund', 'madrid', 'inter', 'milan', 'juventus', 'roma', 'lazio', 'porto', 'benfica', 'köln', 'koeln', 'schalke', 'gladbach');
		foreach ($tokens as $t) {
			if (strpos($h, $t) !== false && strpos($g, $t) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function loadMatchScorersAggregated(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return array();
		}
		$sql = "SELECT P.id AS player_id, P.vorname, P.nachname, B.team_id, SUM(COALESCE(B.tore,0)) AS g
			FROM spiel_berechnung B
			INNER JOIN spieler P ON P.id = B.spieler_id
			WHERE B.spiel_id = " . $matchId . " AND COALESCE(B.tore,0) > 0
			GROUP BY B.spieler_id, B.team_id
			ORDER BY g DESC, P.nachname ASC";
		$res = @$db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$fn = isset($row['vorname']) ? (string) $row['vorname'] : '';
				$ln = isset($row['nachname']) ? (string) $row['nachname'] : '';
				$name = trim($fn . ' ' . $ln);
				$out[] = array(
					'player_id' => isset($row['player_id']) ? (int) $row['player_id'] : 0,
					'name' => strlen($name) ? $name : 'ein Schlüsselspieler',
					'team_id' => isset($row['team_id']) ? (int) $row['team_id'] : 0,
					'goals' => isset($row['g']) ? (int) $row['g'] : 0
				);
			}
			$res->free();
		}
		return $out;
	}

	private static function detectSoloStarName(array $scorers, $winnerTeamId, $winnerGoals) {
		$winnerTeamId = (int) $winnerTeamId;
		$winnerGoals = (int) $winnerGoals;
		if ($winnerTeamId < 1 || $winnerGoals < 2) {
			return '';
		}
		$bestName = '';
		$bestG = 0;
		foreach ($scorers as $s) {
			if ((int) (isset($s['team_id']) ? $s['team_id'] : 0) !== $winnerTeamId) {
				continue;
			}
			$g = (int) (isset($s['goals']) ? $s['goals'] : 0);
			if ($g > $bestG) {
				$bestG = $g;
				$bestName = (string) (isset($s['name']) ? $s['name'] : '');
			}
		}
		if ($bestG >= 3) {
			return $bestName;
		}
		if ($bestG >= 2 && $bestG >= $winnerGoals - 1 && $winnerGoals <= 5) {
			return $bestName;
		}
		return '';
	}

	private static function pickPlayerFromBerechnung(DbConnection $db, $matchId, $teamId, $mode) {
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		if ($matchId < 1 || $teamId < 1) {
			return 'ein Schlüsselspieler';
		}
		if ($mode === 'top_scorer') {
			$sql = "SELECT P.vorname, P.nachname FROM spiel_berechnung B
				INNER JOIN spieler P ON P.id = B.spieler_id
				WHERE B.spiel_id = " . $matchId . " AND B.team_id = " . $teamId . " AND COALESCE(B.tore,0) > 0
				GROUP BY B.spieler_id ORDER BY SUM(B.tore) DESC LIMIT 1";
		} elseif ($mode === 'worst') {
			$sql = "SELECT P.vorname, P.nachname FROM spiel_berechnung B
				INNER JOIN spieler P ON P.id = B.spieler_id
				WHERE B.spiel_id = " . $matchId . " AND B.team_id = " . $teamId . "
					AND COALESCE(B.minuten_gespielt,0) > 0 AND COALESCE(B.note,0) > 0
				ORDER BY B.note DESC, COALESCE(B.tore,0) ASC LIMIT 1";
		} else {
			$sql = "SELECT P.vorname, P.nachname FROM spiel_berechnung B
				INNER JOIN spieler P ON P.id = B.spieler_id
				WHERE B.spiel_id = " . $matchId . " AND B.team_id = " . $teamId . "
					AND COALESCE(B.minuten_gespielt,0) > 0 AND COALESCE(B.note,0) > 0
				ORDER BY B.note ASC, COALESCE(B.tore,0) DESC LIMIT 1";
		}
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			if ($mode === 'worst' || $mode === 'best') {
				return self::pickPlayerFromBerechnung($db, $matchId, $teamId, 'top_scorer');
			}
			return 'ein Schlüsselspieler';
		}
		$fn = isset($row['vorname']) ? trim((string) $row['vorname']) : '';
		$ln = isset($row['nachname']) ? trim((string) $row['nachname']) : '';
		$n = trim($fn . ' ' . $ln);
		return strlen($n) ? $n : 'ein Schlüsselspieler';
	}

	private static function pickGlobalTopScorerName(array $scorers) {
		if (!count($scorers)) {
			return 'ein Schlüsselspieler';
		}
		return (string) $scorers[0]['name'];
	}

	/**
	 * @param array<int,int> $tableRanks
	 * @param array<int,array<string,mixed>> $scorers
	 * @return array{id:string,title_tpl:string,body_tpl:string,ma1:string,ma2:string,sp1:string}
	 */
	private static function classifyMatchScenario(DbConnection $db, array $top, array $tableRanks, array $scorers) {
		$home = (string) $top['home_name'];
		$guest = (string) $top['guest_name'];
		$hid = (int) (isset($top['home_id']) ? $top['home_id'] : 0);
		$gid = (int) (isset($top['guest_id']) ? $top['guest_id'] : 0);
		$mid = (int) (isset($top['id']) ? $top['id'] : 0);
		$hg = isset($top['home_goals']) ? (int) $top['home_goals'] : 0;
		$gg = isset($top['guest_goals']) ? (int) $top['guest_goals'] : 0;
		$total = $hg + $gg;
		$diff = abs($hg - $gg);
		$draw = ($hg === $gg);
		$nTeams = max(1, count($tableRanks));
		$homeRank = ($hid > 0 && isset($tableRanks[$hid])) ? (int) $tableRanks[$hid] : 99;
		$guestRank = ($gid > 0 && isset($tableRanks[$gid])) ? (int) $tableRanks[$gid] : 99;
		$crisisRank = (int) max(2, (int) ceil($nTeams * 0.62));
		$upswingRank = (int) max(2, (int) ceil($nTeams * 0.55));

		$winnerId = 0;
		$loserId = 0;
		$winnerGoals = 0;
		$loserGoals = 0;
		if (!$draw) {
			if ($hg > $gg) {
				$winnerId = $hid;
				$loserId = $gid;
				$winnerGoals = $hg;
				$loserGoals = $gg;
			} else {
				$winnerId = $gid;
				$loserId = $hid;
				$winnerGoals = $gg;
				$loserGoals = $hg;
			}
		}

		$soloName = $draw ? '' : self::detectSoloStarName($scorers, $winnerId, $winnerGoals);
		$isDerby = self::isClassicDerbyName($home, $guest);

		$favSide = null;
		if ($homeRank < $guestRank) {
			$favSide = 'home';
		} elseif ($guestRank < $homeRank) {
			$favSide = 'guest';
		}

		$favoriteSlip = false;
		if ($favSide === 'home' && ($draw || $gg > $hg)) {
			$favoriteSlip = true;
		} elseif ($favSide === 'guest' && ($draw || $hg > $gg)) {
			$favoriteSlip = true;
		}

		$underdogWin = false;
		if (!$draw) {
			$winnerRank = ($hg > $gg) ? $homeRank : $guestRank;
			$loserRank = ($hg > $gg) ? $guestRank : $homeRank;
			if ($winnerRank - $loserRank >= 5) {
				$underdogWin = true;
			}
		}

		$winnerRankVal = $draw ? 0 : (($hg > $gg) ? $homeRank : $guestRank);
		$loserRankVal = $draw ? 0 : (($hg > $gg) ? $guestRank : $homeRank);

		$crisisLoser = !$draw && $loserRankVal >= $crisisRank;
		$upswingWinner = !$draw && $winnerRankVal >= $upswingRank;
		$weakLoser = !$draw && $loserGoals <= 1 && $diff >= 2;

		$id = 'standard_sieg';
		$titleTpl = '{ma1} setzt sich gegen {ma2} durch';
		$bodyTpl = "Zwischen {ma1} und {ma2} entschied am Ende die Chancenverwertung.\n\n{sp1} gehörte zu den auffälligsten Akteuren auf dem Platz.\n\nDie Partie bleibt für beide Seiten ein wichtiger Marker im Saisonverlauf.";
		$ma1 = $home;
		$ma2 = $guest;
		$sp1 = self::pickGlobalTopScorerName($scorers);

		if (strlen($soloName)) {
			$id = 'solo_star';
			$titleTpl = 'Überragender {sp1}: Spieler entscheidet Partie fast im Alleingang';
			$bodyTpl = "Manche Spiele werden von einzelnen Spielern geprägt – genau das war bei {sp1} der Fall. Mit einer herausragenden Leistung führte er {ma1} gegen {ma2} zum Erfolg.\n\nImmer wieder setzte er Akzente, gewann entscheidende Duelle und sorgte für die gefährlichsten Aktionen. Die Defensive von {ma2} fand kaum Mittel gegen ihn.\n\nEin Auftritt, der nicht nur den Unterschied machte, sondern auch lange in Erinnerung bleiben dürfte.";
			$ma1 = ($hg > $gg) ? $home : $guest;
			$ma2 = ($hg > $gg) ? $guest : $home;
			$sp1 = $soloName;
		} elseif ($isDerby) {
			$id = 'derby';
			$titleTpl = 'Emotionen pur: Derby zwischen {ma1} und {ma2} eskaliert';
			$bodyTpl = "Wenn {ma1} auf {ma2} trifft, geht es um mehr als nur Punkte – das zeigte sich auch diesmal eindrucksvoll. Von Beginn an war die Partie von Emotionen, intensiven Zweikämpfen und hitzigen Szenen geprägt.\n\nDie Fans sorgten für eine beeindruckende Atmosphäre, während auf dem Platz kein Zentimeter verschenkt wurde. {sp1} stand dabei besonders im Fokus und wurde immer wieder hart attackiert.\n\nAm Ende war es ein Derby, das seinem Namen gerecht wurde – intensiv, laut und voller Leidenschaft.";
			$ma1 = $home;
			$ma2 = $guest;
			$sp1 = self::pickGlobalTopScorerName($scorers);
			if ($sp1 === 'ein Schlüsselspieler' && $mid > 0) {
				$sp1 = self::pickPlayerFromBerechnung($db, $mid, $hid, 'best');
			}
		} elseif ($total >= 5) {
			$id = 'spektakel';
			$titleTpl = 'Torfestival zwischen {ma1} und {ma2} begeistert die Fans';
			$bodyTpl = "Was für ein Spiel! Das Duell zwischen {ma1} und {ma2} entwickelte sich zu einem echten Spektakel mit zahlreichen Torchancen auf beiden Seiten.\n\nOffensiv präsentierten sich beide Teams in Topform, während defensiv immer wieder Lücken sichtbar wurden. Besonders {sp1} sorgte mit seinen Aktionen für Gefahr und brachte die Defensive des Gegners mehrfach ins Wanken.\n\nAm Ende bleibt ein Spiel, das den Zuschauern lange in Erinnerung bleiben dürfte – mit Tempo, Emotionen und vielen Highlights.";
			$ma1 = $home;
			$ma2 = $guest;
			$sp1 = self::pickGlobalTopScorerName($scorers);
		} elseif ($total > 0 && $total <= 2) {
			$id = 'defensiv';
			$titleTpl = 'Taktik statt Tore: {ma1} und {ma2} liefern sich Geduldsspiel';
			$bodyTpl = "Nicht jedes Spiel wird durch viele Tore entschieden – das Duell zwischen {ma1} und {ma2} war ein Paradebeispiel dafür. Beide Teams standen defensiv kompakt und ließen nur wenige Chancen zu.\n\nDas Spiel war geprägt von taktischer Disziplin und intensiven Zweikämpfen im Mittelfeld. {sp1} versuchte immer wieder, kreative Impulse zu setzen, fand jedoch kaum Räume.\n\nAm Ende blieb ein Spiel, das vor allem taktisch interessierte Zuschauer begeisterte.";
			$ma1 = $home;
			$ma2 = $guest;
			$tidFocus = $hid;
			if ($mid > 0) {
				$sp1 = self::pickPlayerFromBerechnung($db, $mid, $tidFocus, 'best');
				$sp2 = self::pickPlayerFromBerechnung($db, $mid, $gid, 'best');
				if ($sp2 !== 'ein Schlüsselspieler' && $sp1 === 'ein Schlüsselspieler') {
					$sp1 = $sp2;
				}
			}
		} elseif ($draw && $total === 0) {
			$id = 'ausgeglichen';
			$titleTpl = 'Leistungsgerechtes Ergebnis zwischen {ma1} und {ma2}';
			$bodyTpl = "Das Duell zwischen {ma1} und {ma2} war über weite Strecken ausgeglichen. Beide Teams hatten ihre Phasen und konnten sich Chancen erspielen.\n\nWährend {ma1} etwas mehr Ballbesitz hatte, setzte {ma2} immer wieder gefährliche Konter. {sp1} war dabei einer der auffälligsten Spieler auf dem Platz.\n\nAm Ende steht ein Ergebnis, das dem Spielverlauf gerecht wird.";
			$ma1 = $home;
			$ma2 = $guest;
			if ($mid > 0) {
				$sp1 = self::pickPlayerFromBerechnung($db, $mid, $hid, 'best');
			}
		} elseif ($underdogWin) {
			$id = 'underdog';
			$titleTpl = 'Sensation perfekt: {ma1} überrascht gegen {ma2}';
			$bodyTpl = "Damit hatte kaum jemand gerechnet: {ma1} gelingt ein beeindruckender Erfolg gegen {ma2}. Mit einer disziplinierten Leistung und hoher Effizienz setzte sich das Team verdient durch.\n\nVor allem {sp1} überzeugte mit einer starken Vorstellung und war maßgeblich am Erfolg beteiligt. Während {ma2} über weite Strecken ideenlos wirkte, nutzte {ma1} seine Chancen konsequent aus.\n\nDieser Sieg könnte mehr als nur drei Punkte wert sein – er könnte der Startschuss für eine starke Phase sein.";
			$ma1 = ($hg > $gg) ? $home : $guest;
			$ma2 = ($hg > $gg) ? $guest : $home;
			$wid = ($hg > $gg) ? $hid : $gid;
			$sp1 = ($mid > 0 && $wid > 0) ? self::pickPlayerFromBerechnung($db, $mid, $wid, 'best') : $sp1;
		} elseif ($favoriteSlip) {
			$id = 'favorit_strauchelt';
			$titleTpl = 'Favorit {ma1} lässt Punkte gegen {ma2} liegen';
			$bodyTpl = "Als klarer Favorit ins Spiel gegangen, konnte {ma1} die Erwartungen nicht erfüllen. Gegen {ma2} fehlte es über weite Strecken an Durchschlagskraft und Kreativität.\n\nTrotz mehr Ballbesitz gelang es kaum, gefährliche Situationen zu kreieren. {sp1} blieb weitgehend wirkungslos und konnte dem Spiel nicht seinen Stempel aufdrücken.\n\nFür {ma1} ist dieses Ergebnis ein Rückschlag im Kampf um die oberen Plätze.";
			if ($favSide === 'home') {
				$ma1 = $home;
				$ma2 = $guest;
				$fid = $hid;
			} else {
				$ma1 = $guest;
				$ma2 = $home;
				$fid = $gid;
			}
			$sp1 = ($mid > 0 && $fid > 0) ? self::pickPlayerFromBerechnung($db, $mid, $fid, 'worst') : $sp1;
		} elseif ($crisisLoser) {
			$id = 'krise';
			$titleTpl = 'Krise bei {ma1}: Druck wächst nach nächster Niederlage';
			$bodyTpl = "Die Lage bei {ma1} spitzt sich weiter zu. Nach der erneuten Niederlage gegen {ma2} ist die Stimmung im Umfeld angespannt. Besonders die Art und Weise, wie das Team aktuell auftritt, sorgt für Unruhe bei Fans und Verantwortlichen.\n\nSpieler wie {sp1} wirkten über weite Strecken des Spiels gehemmt und konnten ihre gewohnte Leistung nicht abrufen. Intern soll es bereits erste Gespräche über mögliche Veränderungen geben.\n\nDie kommenden Spiele könnten entscheidend sein – gelingt keine schnelle Trendwende, droht {ma1} eine echte Krisensaison.";
			$ma1 = ($hg > $gg) ? $guest : $home;
			$ma2 = ($hg > $gg) ? $home : $guest;
			$lid = ($hg > $gg) ? $gid : $hid;
			$sp1 = ($mid > 0 && $lid > 0) ? self::pickPlayerFromBerechnung($db, $mid, $lid, 'worst') : $sp1;
		} elseif ($upswingWinner) {
			$id = 'aufschwung';
			$titleTpl = '{ma1} findet zurück in die Spur';
			$bodyTpl = "Nach schwierigen Wochen zeigt {ma1} endlich wieder aufsteigende Form. Der Auftritt gegen {ma2} war geprägt von Stabilität und klaren Strukturen.\n\nBesonders {sp1} zeigte eine starke Leistung und war einer der entscheidenden Faktoren im Spiel. Die Mannschaft wirkte geschlossen und deutlich fokussierter als zuletzt.\n\nSollte {ma1} diese Leistung bestätigen, könnte die Trendwende endgültig geschafft sein.";
			$ma1 = ($hg > $gg) ? $home : $guest;
			$ma2 = ($hg > $gg) ? $guest : $home;
			$wid = ($hg > $gg) ? $hid : $gid;
			$sp1 = ($mid > 0 && $wid > 0) ? self::pickPlayerFromBerechnung($db, $mid, $wid, 'best') : $sp1;
		} elseif ($weakLoser) {
			$id = 'schwach';
			$titleTpl = 'Ideenlos und harmlos: {ma1} enttäuscht gegen {ma2}';
			$bodyTpl = "Der Auftritt von {ma1} gegen {ma2} ließ viele Fragen offen. Über weite Strecken fehlte es an Tempo, Kreativität und Durchschlagskraft.\n\nAuch Spieler wie {sp1} konnten dem Spiel keine Impulse geben und blieben unter ihren Möglichkeiten. Insgesamt wirkte das Team uninspiriert und ohne klare Linie.\n\nSollte sich daran nichts ändern, drohen schwierige Wochen für {ma1}.";
			$ma1 = ($hg > $gg) ? $guest : $home;
			$ma2 = ($hg > $gg) ? $home : $guest;
			$lid = ($hg > $gg) ? $gid : $hid;
			$sp1 = ($mid > 0 && $lid > 0) ? self::pickPlayerFromBerechnung($db, $mid, $lid, 'worst') : $sp1;
		} elseif ($draw || $diff <= 1) {
			$id = 'ausgeglichen';
			$titleTpl = 'Leistungsgerechtes Ergebnis zwischen {ma1} und {ma2}';
			$bodyTpl = "Das Duell zwischen {ma1} und {ma2} war über weite Strecken ausgeglichen. Beide Teams hatten ihre Phasen und konnten sich Chancen erspielen.\n\nWährend {ma1} etwas mehr Ballbesitz hatte, setzte {ma2} immer wieder gefährliche Konter. {sp1} war dabei einer der auffälligsten Spieler auf dem Platz.\n\nAm Ende steht ein Ergebnis, das dem Spielverlauf gerecht wird.";
			$ma1 = $home;
			$ma2 = $guest;
			$sp1 = self::pickGlobalTopScorerName($scorers);
			if ($sp1 === 'ein Schlüsselspieler' && $mid > 0) {
				$sp1 = self::pickPlayerFromBerechnung($db, $mid, $hid, 'best');
			}
		} else {
			$wid = ($hg > $gg) ? $hid : $gid;
			if ($mid > 0 && $wid > 0) {
				$sp1 = self::pickPlayerFromBerechnung($db, $mid, $wid, 'best');
			}
			$ma1 = ($hg > $gg) ? $home : $guest;
			$ma2 = ($hg > $gg) ? $guest : $home;
		}

		return array(
			'id' => $id,
			'title_tpl' => $titleTpl,
			'body_tpl' => $bodyTpl,
			'ma1' => $ma1,
			'ma2' => $ma2,
			'sp1' => $sp1
		);
	}

	private static function fillMatchScenarioTemplate($tpl, $ma1, $ma2, $sp1) {
		return str_replace(array('{ma1}', '{ma2}', '{sp1}'), array($ma1, $ma2, $sp1), (string) $tpl);
	}

	private static function buildMatchReportArticle(DbConnection $db, $ligaId, $seasonId, $leagueName, $matchday, array $matches, $style) {
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if (count($matches) < 1) {
			return array(
				'category' => 'matchreport',
				'title' => 'Spielberichte - ' . $leagueName . ' (Spieltag ' . $matchday . ')',
				'body' => ''
			);
		}
		$top = self::pickStoryMatchForMagazine($db, $seasonId, $ligaId, $matchday, $matches);
		if (!$top || (int) (isset($top['home_id']) ? $top['home_id'] : 0) < 1) {
			$intro = self::stylePhrase($style, array(
				'neutral' => 'Der Spieltag bot mehrere interessante Partien.',
				'serioes' => 'Der Spieltag lieferte eine klare Leistungsstruktur mit nachvollziehbaren Ergebnissen.',
				'emotional' => 'Was für ein Spieltag - Drama, Jubel und bittere Momente lagen dicht beieinander.',
				'humor' => 'Es wurde gespielt, gegrätscht und gejubelt - der Ball hatte kaum eine ruhige Minute.',
				'boulevard' => 'Knaller, Wende, Frust! Dieser Spieltag hatte alles, was Schlagzeilen braucht.'
			));
			$lines = array();
			foreach ($matches as $m) {
				$lines[] = '- ' . $m['home_name'] . ' ' . (int) $m['home_goals'] . ':' . (int) $m['guest_goals'] . ' ' . $m['guest_name'];
			}
			return array(
				'category' => 'matchreport',
				'title' => 'Spielberichte - ' . $leagueName . ' (Spieltag ' . $matchday . ')',
				'body' => $intro . "\n\n" . implode("\n", $lines)
			);
		}

		$tableRanks = self::getLeagueTableRanksForMagazine($db, $ligaId);
		$mid = (int) (isset($top['id']) ? $top['id'] : 0);
		$scorers = self::loadMatchScorersAggregated($db, $mid);
		$sc = self::classifyMatchScenario($db, $top, $tableRanks, $scorers);

		$title = self::fillMatchScenarioTemplate($sc['title_tpl'], $sc['ma1'], $sc['ma2'], $sc['sp1']);
		$body = self::fillMatchScenarioTemplate($sc['body_tpl'], $sc['ma1'], $sc['ma2'], $sc['sp1']);

		if (count($matches) > 1) {
			$body .= "\n\n—\n\nWeitere Ergebnisse am Spieltag:\n";
			foreach ($matches as $row) {
				if ((int) (isset($row['id']) ? $row['id'] : 0) === $mid) {
					continue;
				}
				$body .= (string) $row['home_name'] . ' ' . (int) $row['home_goals'] . ':' . (int) $row['guest_goals'] . ' ' . (string) $row['guest_name'] . "\n";
			}
		}

		return array(
			'category' => 'matchreport',
			'title' => $title,
			'body' => $body
		);
	}

	private static function buildPreviewArticle(DbConnection $db, $seasonId, $ligaId, $leagueName, $nextMatchday, array $nextMatches, $lengthKey) {
		if (count($nextMatches) < 1) {
			return array(
				'category' => 'preview',
				'title' => 'Vorschau',
				'body' => 'Der kommende Spieltag ist in dieser Liga noch nicht final terminiert. Sobald die nächsten Paarungen feststehen, folgt hier eine aktualisierte Topspiel-Vorschau mit Fokus auf Form, Tabellenlage und Schlüsselduelle.'
			);
		}
		$nextMatchday = (int) $nextMatchday;
		$top = self::pickStoryPreviewMatchForMagazine($db, (int) $seasonId, (int) $ligaId, $nextMatchday, $nextMatches);
		if ($top === null) {
			$top = $nextMatches[0];
		}
		$len = self::normalizeLengthKey($lengthKey, 'mittel');
		$body = self::buildThreeBlockText('preview', $len, array(
			'ma1' => (string) $top['home_name'],
			'ma2' => (string) $top['guest_name'],
			'sp1' => 'ein Schlüsselspieler'
		), true);
		return array('category' => 'preview', 'title' => 'Topspiel-Vorschau - Spieltag ' . $nextMatchday, 'body' => $body);
	}

	private static function buildLeaguePulseArticle(DbConnection $db, $seasonId, $ligaId, $leagueName, $matchday, array $matches) {
		$table = self::getLeagueTeamsSnapshot($db, $ligaId, $seasonId);
		if (count($table) < 2) {
			return array();
		}
		usort($table, function($a, $b) {
			$pa = (int) ($a['points'] ?? 0);
			$pb = (int) ($b['points'] ?? 0);
			if ($pa !== $pb) { return ($pa > $pb) ? -1 : 1; }
			$da = (int) ($a['gd'] ?? 0);
			$dbd = (int) ($b['gd'] ?? 0);
			if ($da !== $dbd) { return ($da > $dbd) ? -1 : 1; }
			return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
		});
		$leader = $table[0];
		$runnerUp = $table[1];
		$tail = $table[count($table) - 1];
		$surprise = isset($table[min(4, count($table) - 1)]) ? $table[min(4, count($table) - 1)] : $leader;
		$focusPlayer = self::pickSeasonTopPlayerByStat($db, $seasonId, $ligaId, 'goals');
		if ($focusPlayer === '') { $focusPlayer = self::pickLeagueTopPlayerName($db, $ligaId); }
		$topMatch = (count($matches) > 0) ? $matches[0] : null;
		$verein1 = $topMatch ? (string) ($topMatch['home_name'] ?? $leader['name']) : (string) $leader['name'];
		$verein2 = $topMatch ? (string) ($topMatch['guest_name'] ?? $runnerUp['name']) : (string) $runnerUp['name'];
		$ergebnis = $topMatch ? ((int) ($topMatch['home_goals'] ?? 0) . ':' . (int) ($topMatch['guest_goals'] ?? 0)) : '2:1';
		$vars = array(
			'spieltag' => (string) (int) $matchday,
			'verein1' => $verein1,
			'verein2' => $verein2,
			'verein3' => (string) ($table[min(2, count($table) - 1)]['name'] ?? $surprise['name']),
			'team1' => (string) $leader['name'],
			'team2' => (string) $runnerUp['name'],
			'team3' => (string) ($table[min(2, count($table) - 1)]['name'] ?? $surprise['name']),
			'team4' => (string) ($table[min(3, count($table) - 1)]['name'] ?? $surprise['name']),
			'team5' => (string) $tail['name'],
			'team6' => (string) ($table[min(5, count($table) - 1)]['name'] ?? $tail['name']),
			'teamX' => (string) $surprise['name'],
			'teamY' => (string) $tail['name'],
			'sp1' => $focusPlayer,
			'ma1' => (string) $tail['name'],
			'ma2' => (string) $leader['name'],
			'trainer1' => (string) $tail['name'],
			'trainer2' => (string) $runnerUp['name'],
			'taktik' => self::pickTacticTrend($ligaId, $seasonId, $matchday),
			'punkte' => (string) abs(((int) ($leader['points'] ?? 0)) - ((int) ($runnerUp['points'] ?? 0))),
			'ergebnis' => $ergebnis
		);
		$themePools = self::getLeaguePulseThemePools();
		$themeNames = array_keys($themePools);
		$seed = 'league_pulse|' . $leagueName . '|' . (int) $seasonId . '|' . (int) $matchday;
		$theme = $themeNames[abs((int) crc32($seed)) % count($themeNames)];
		$parts = $themePools[$theme];
		$intro = self::pickFromPool($parts['intro'], $seed . '|i');
		$main = self::pickFromPool($parts['main'], $seed . '|m');
		$extra = self::pickFromPool($parts['extra'], $seed . '|e');
		$outro = self::pickFromPool($parts['outro'], $seed . '|o');
		$body = self::fillTemplate($intro . ' ' . $main . ' ' . $extra . ' ' . $outro, $vars);
		return array(
			'category' => 'league_pulse',
			'title' => 'Liga-Update - Spieltag ' . (int) $matchday . ' (' . self::getLeaguePulseThemeLabel($theme) . ')',
			'body' => trim($body)
		);
	}

	private static function buildRumorArticle(DbConnection $db, $ligaId, $seasonId, $matchday, $lengthKey) {
		$playerCtx = self::getRandomRumorPlayerContext($db, $ligaId);
		if (!$playerCtx) { return array(); }
		$currentClubId = (int) $playerCtx['club_id'];
		$currentLeagueId = (int) $playerCtx['league_id'];
		$clubs = array();
		if ((int) ($playerCtx['target_club_id'] ?? 0) > 0) {
			$knownTarget = self::getRumorTargetClub($db, (int) $playerCtx['target_club_id']);
			if ($knownTarget) $clubs[] = $knownTarget;
		}
		foreach (self::getRumorTargetClubs($db, $currentClubId, $currentLeagueId, 3) as $targetClub) {
			$alreadyIncluded = false;
			foreach ($clubs as $club) { if ((int) $club['id'] === (int) $targetClub['id']) { $alreadyIncluded = true; break; } }
			if (!$alreadyIncluded) $clubs[] = $targetClub;
			if (count($clubs) >= 2) break;
		}
		if (count($clubs) < 2) {
			$fallbackClubs = self::getRumorTargetClubs($db, $currentClubId, 0, 2);
			foreach ($fallbackClubs as $fallbackClub) {
				$alreadyIncluded = false;
				foreach ($clubs as $club) {
					if ((int) $club['id'] === (int) $fallbackClub['id']) { $alreadyIncluded = true; break; }
				}
				if (!$alreadyIncluded) $clubs[] = $fallbackClub;
				if (count($clubs) >= 2) break;
			}
		}
		if (count($clubs) < 2) { return array(); }
		foreach ($clubs as $index => $club) {
			$clubs[$index]['competitor_count'] = self::countPositionCompetitors($db, (int) $club['id'], (string) $playerCtx['position']);
		}
		$continuity = self::getRumorContinuity($db, (int) $playerCtx['id'], (int) $clubs[0]['id']);
		$seed = 'league|' . (int) $ligaId . '|season|' . (int) $seasonId . '|matchday|' . (int) $matchday . '|player|' . (int) $playerCtx['id'];
		return NewsmagazineEditorialService::buildRumorStory($playerCtx, $clubs, $continuity, $seed);
	}

	private static function buildColumnArticle(array $matches, $style, array $expert, $lengthKey) {
		$expertName = isset($expert['name']) ? (string) $expert['name'] : 'Marcel';
		$ma1 = isset($matches[0]['home_name']) ? (string) $matches[0]['home_name'] : 'Team A';
		$ma2 = isset($matches[0]['guest_name']) ? (string) $matches[0]['guest_name'] : 'Team B';
		$hg = isset($matches[0]['home_goals']) ? (int) $matches[0]['home_goals'] : 0;
		$gg = isset($matches[0]['guest_goals']) ? (int) $matches[0]['guest_goals'] : 0;
		$winner = ($hg > $gg) ? $ma1 : (($gg > $hg) ? $ma2 : '');
		$loser = ($hg > $gg) ? $ma2 : (($gg > $hg) ? $ma1 : '');
		$goalDiff = abs($hg - $gg);
		$totalGoals = $hg + $gg;

		$templates = array();
		if ($hg === $gg) {
			$templates = array(
				"{experte}: \"Unterm Strich ist das Remis zwischen {ma1} und {ma2} leistungsgerecht. Beide Teams hatten ihre Phasen, aber keines konnte sich entscheidend absetzen.\"",
				"{experte}: \"{ma1} und {ma2} haben sich heute weitgehend neutralisiert. Das Ergebnis passt zum Spielverlauf, auch wenn beide Seiten den Siegtreffer auf dem Fuß hatten.\""
			);
		} elseif ($goalDiff >= 3) {
			$templates = array(
				"{experte}: \"{winner} war in dieser Partie klar tonangebend und hat {loser} verdient deutlich geschlagen. Gerade in den entscheidenden Momenten wirkte {winner} strukturierter und konsequenter.\"",
				"{experte}: \"Das war eine Machtdemonstration von {winner}. {loser} kam kaum in stabile Abläufe und musste die Niederlage in dieser Höhe akzeptieren.\""
			);
		} elseif ($totalGoals >= 5) {
			$templates = array(
				"{experte}: \"Das Duell zwischen {ma1} und {ma2} war ein offener Schlagabtausch mit vielen Umschaltmomenten. Am Ende hat {winner} die entscheidenden Szenen effizienter zu Ende gespielt.\"",
				"{experte}: \"Viele Tore, hohes Tempo und wenig Leerlauf: Für die Fans war das ein Highlight. {winner} hat sich den Erfolg mit der besseren Chancenverwertung erarbeitet.\""
			);
		} else {
			$templates = array(
				"{experte}: \"{winner} hat sich in einer engen Partie gegen {loser} durchgesetzt. Ausschlaggebend waren die klareren Abläufe in den Schlüsselmomenten.\"",
				"{experte}: \"Über weite Strecken war das ein ausgeglichenes Spiel, aber {winner} hat im letzten Drittel präziser agiert. Genau dieser Unterschied hat das Ergebnis geprägt.\""
			);
		}
		$tpl = $templates[array_rand($templates)];
		$body = strtr($tpl, array(
			'{experte}' => $expertName,
			'{ma1}' => $ma1,
			'{ma2}' => $ma2,
			'{winner}' => $winner !== '' ? $winner : $ma1,
			'{loser}' => $loser !== '' ? $loser : $ma2
		));
		return array('category' => 'column', 'title' => 'Expertenmeinung - ' . $expertName, 'body' => $body);
	}

	private static function getLeagueFirstTeamIds(DbConnection $db, $ligaId, $limit = 12) {
		$limit = max(1, (int) $limit);
		$ligaId = (int) $ligaId;
		$ids = array();
		$sql = "SELECT id FROM verein WHERE liga_id = " . $ligaId . " AND status = 1";
		if (self::hasVereinColumn($db, 'team_type')) {
			$sql .= " AND COALESCE(team_type, 'first') = 'first'";
		}
		if (self::hasVereinColumn($db, 'is_reserve')) {
			$sql .= " AND COALESCE(is_reserve, 0) = 0";
		}
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$ids[] = (int) $row['id'];
			}
			$res->free();
		}
		shuffle($ids);
		return array_slice($ids, 0, $limit);
	}

	private static function buildLockerRoomPressArticle(WebSoccer $websoccer, DbConnection $db, $ligaId, $lengthKey) {
		if (!class_exists('TeamHierarchyService') || !class_exists('PlayersDataService') || !class_exists('TeamsDataService')) {
			return array();
		}
		foreach (self::getLeagueFirstTeamIds($db, $ligaId, 14) as $tid) {
			$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $tid);
			if (count($players) < 6) {
				continue;
			}
			$cap = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $tid);
			$h = TeamHierarchyService::buildHierarchy($websoccer, $db, $players, $cap, '', '');
			$avg = (float) $h['hierarchy_avg_morale'];
			if (count($h['hierarchy_alerts']) < 1 && $avg >= 56.0) {
				continue;
			}
			$sum = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
			$club = isset($sum['team_name']) ? (string) $sum['team_name'] : ('Verein #' . $tid);
			$len = self::normalizeLengthKey($lengthKey, 'mittel');
			$body = self::buildThreeBlockText('locker_room', $len, array('sp1' => 'die Mannschaft', 'ma1' => $club, 'ma2' => 'die Liga'), true);
			if ($body === '') {
				return array();
			}
			return array('category' => 'rumor', 'title' => 'Kabine: Stimmung bei ' . $club, 'body' => $body);
		}
		return array();
	}

	private static function buildInterviewArticle(WebSoccer $websoccer, DbConnection $db, $ligaId, $lengthKey) {
		$pick = null;
		$clubName = '';
		if (class_exists('TeamHierarchyService') && class_exists('PlayersDataService') && class_exists('TeamsDataService')) {
			foreach (self::getLeagueFirstTeamIds($db, $ligaId, 12) as $tid) {
				$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $tid);
				if (count($players) < 5) {
					continue;
				}
				$cap = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $tid);
				$h = TeamHierarchyService::buildHierarchy($websoccer, $db, $players, $cap, '', '');
				$candidates = array_merge($h['hierarchy_tier_leadership'], $h['hierarchy_tier_very']);
				usort($candidates, function ($a, $b) {
					$sa = (int) (isset($a['strength_satisfaction']) ? $a['strength_satisfaction'] : 50);
					$sb = (int) (isset($b['strength_satisfaction']) ? $b['strength_satisfaction'] : 50);
					return $sa <=> $sb;
				});
				foreach ($candidates as $p) {
					if ((int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 50) < 54) {
						$pick = $p;
						$sum = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
						$clubName = isset($sum['team_name']) ? (string) $sum['team_name'] : '';
						break 2;
					}
				}
			}
		}
		$len = self::normalizeLengthKey($lengthKey, 'mittel');
		if ($pick !== null) {
			$pseudonym = trim((string) (isset($pick['pseudonym']) ? $pick['pseudonym'] : ''));
			$name = trim(((string) (isset($pick['firstname']) ? $pick['firstname'] : '')) . ' ' . ((string) (isset($pick['lastname']) ? $pick['lastname'] : '')));
			if ($pseudonym !== '') {
				$name = $pseudonym;
			}
			if ($name === '') {
				$name = 'Ein Spieler';
			}
			$body = self::buildThreeBlockText('interview_tense', $len, array('sp1' => $name, 'ma1' => $clubName, 'ma2' => 'den Gegner'), true);
			if ($body === '') {
				$body = self::buildThreeBlockText('interview', $len, array('sp1' => $name, 'ma1' => $clubName, 'ma2' => 'den Gegner'), true);
			}
			return array('category' => 'interview', 'title' => 'Kurzinterview - ' . $name . ' – klare Worte', 'body' => $body);
		}
		$vf = '';
		if (self::hasVereinColumn($db, 'team_type')) {
			$vf .= " AND COALESCE(V.team_type, 'first') = 'first'";
		}
		if (self::hasVereinColumn($db, 'is_reserve')) {
			$vf .= " AND COALESCE(V.is_reserve, 0) = 0";
		}
		$pf = self::hasSpielerColumn($db, 'team_type') ? " AND P.team_type = 'first'" : '';
		$ps = self::hasSpielerColumn($db, 'status') ? " AND P.status = '1'" : '';
		$sql = "SELECT P.vorname, P.nachname, P.kunstname, V.name AS club_name
			FROM spieler P INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . (int) $ligaId . " AND V.status = 1
				" . $vf . $ps . $pf . "
			ORDER BY RAND() LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) { return array(); }
		$pseudonym = trim((string) (isset($row['kunstname']) ? $row['kunstname'] : ''));
		$name = trim(((string) (isset($row['vorname']) ? $row['vorname'] : '')) . ' ' . ((string) (isset($row['nachname']) ? $row['nachname'] : '')));
		if ($pseudonym !== '') {
			$name = $pseudonym;
		}
		if ($name === '') { $name = 'Ein Spieler'; }
		$club = (string) (isset($row['club_name']) ? $row['club_name'] : '');
		$body = self::buildThreeBlockText('interview', $len, array('sp1' => $name, 'ma1' => $club, 'ma2' => 'den Gegner'), true);
		return array('category' => 'interview', 'title' => 'Kurzinterview - ' . $name, 'body' => $body);
	}

	private static function getRandomRumorPlayerContext(DbConnection $db, $ligaId = 0) {
		$activityContext = self::getRecentRumorActivityContext($db, (int) $ligaId);
		if ($activityContext) return $activityContext;
		$sel = array('P.id', 'P.vorname', 'P.nachname', 'P.kunstname', 'P.verein_id', 'P.position_main', 'P.nation', 'P.picture', 'P.potenzial', 'P.sa_spiele', 'P.sa_tore', 'P.sa_assists', 'P.note_schnitt', 'V.name AS club_name');
		if (self::hasSpielerColumn($db, 'team_type')) {
			$sel[] = 'P.team_type AS player_team_type';
		} else {
			$sel[] = "'first' AS player_team_type";
		}
		if (self::hasSpielerColumn($db, 'marktwert')) {
			$sel[] = 'P.marktwert';
		} else {
			$sel[] = '0 AS marktwert';
		}
		if (self::hasSpielerColumn($db, 'age')) {
			$sel[] = 'P.age';
		} else {
			$sel[] = 'NULL AS age';
		}
		if (self::hasSpielerColumn($db, 'w_staerke')) {
			$sel[] = 'P.w_staerke';
		} else {
			$sel[] = '50 AS w_staerke';
		}
		if (self::hasSpielerColumn($db, 'vertrag_spiele')) {
			$sel[] = 'P.vertrag_spiele';
		} else {
			$sel[] = '99 AS vertrag_spiele';
		}
		$sel[] = 'V.liga_id';
		if (self::hasVereinColumn($db, 'team_type')) {
			$sel[] = 'V.team_type AS club_team_type';
		} else {
			$sel[] = "'first' AS club_team_type";
		}
		if (self::hasVereinColumn($db, 'is_reserve')) {
			$sel[] = 'V.is_reserve';
		} else {
			$sel[] = '0 AS is_reserve';
		}
		if (self::hasVereinColumn($db, 'strength')) {
			$sel[] = 'V.strength';
		} else {
			$sel[] = '50 AS strength';
		}
		if (self::hasVereinColumn($db, 'finanz_budget')) {
			$sel[] = 'V.finanz_budget';
		} else {
			$sel[] = '0 AS finanz_budget';
		}
		$spStatus = self::hasSpielerColumn($db, 'status') ? "P.status = '1' AND " : '';
		$sql = "SELECT " . implode(', ', $sel) . "
			FROM spieler P
			INNER JOIN verein V ON V.id = P.verein_id
			WHERE " . $spStatus . "V.status = 1
			ORDER BY COALESCE(P.marktwert,0) DESC, COALESCE(P.w_staerke,0) DESC, P.id DESC LIMIT 220";
		$res = @$db->connection->query($sql);
		$candidates = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$name = trim(((string) (isset($row['vorname']) ? $row['vorname'] : '')) . ' ' . ((string) (isset($row['nachname']) ? $row['nachname'] : '')));
				if ($name === '') { continue; }
				$weight = 8;
				$clubType = strtolower((string) (isset($row['club_team_type']) ? $row['club_team_type'] : 'first'));
				$playerType = strtolower((string) (isset($row['player_team_type']) ? $row['player_team_type'] : 'first'));
				if ($clubType === 'first') { $weight += 8; } else { $weight -= 4; }
				if ($playerType === 'first') { $weight += 8; } else { $weight -= 3; }
				$marketValue = (int) (isset($row['marktwert']) ? $row['marktwert'] : 0);
				if ($marketValue >= 50000000) { $weight += 24; }
				elseif ($marketValue >= 20000000) { $weight += 18; }
				elseif ($marketValue >= 7000000) { $weight += 11; }
				$strength = (int) (isset($row['w_staerke']) ? $row['w_staerke'] : 50);
				if ($strength >= 82) { $weight += 24; }
				elseif ($strength >= 76) { $weight += 16; }
				elseif ($strength >= 70) { $weight += 8; }
				$age = (int) (isset($row['age']) ? $row['age'] : 30);
				if ($age <= 21 && $strength >= 68) { $weight += 12; }
				$contractMatches = (int) (isset($row['vertrag_spiele']) ? $row['vertrag_spiele'] : 99);
				if ($contractMatches > 0 && $contractMatches <= 18) { $weight += 12; }
				if ((int) (isset($row['is_reserve']) ? $row['is_reserve'] : 0) === 1) { $weight -= 8; }
				$row['_pick_weight'] = max(1, $weight);
				$candidates[] = $row;
			}
			$res->free();
		}
		if (!count($candidates)) { return null; }
		$pick = self::pickWeightedAssoc($candidates, '_pick_weight');
		if (!$pick) { return null; }
		return array(
			'id' => isset($pick['id']) ? (int) $pick['id'] : 0,
			'name' => trim((string) ($pick['kunstname'] ?? '')) !== '' ? trim((string) $pick['kunstname']) : trim(((string) (isset($pick['vorname']) ? $pick['vorname'] : '')) . ' ' . ((string) (isset($pick['nachname']) ? $pick['nachname'] : ''))),
			'club_id' => isset($pick['verein_id']) ? (int) $pick['verein_id'] : 0,
			'club_name' => (string) ($pick['club_name'] ?? ''),
			'league_id' => isset($pick['liga_id']) ? (int) $pick['liga_id'] : 0,
			'position' => (string) ($pick['position_main'] ?? ''),
			'nation' => (string) ($pick['nation'] ?? ''),
			'picture' => (string) ($pick['picture'] ?? ''),
			'age' => (int) ($pick['age'] ?? 0),
			'strength' => (int) ($pick['w_staerke'] ?? 0),
			'potential' => (int) ($pick['potenzial'] ?? 0),
			'market_value' => (int) ($pick['marktwert'] ?? 0),
			'contract_matches' => (int) ($pick['vertrag_spiele'] ?? 0),
			'season_games' => (int) ($pick['sa_spiele'] ?? 0),
			'season_goals' => (int) ($pick['sa_tore'] ?? 0),
			'season_assists' => (int) ($pick['sa_assists'] ?? 0),
			'rating' => (float) ($pick['note_schnitt'] ?? 0)
		);
	}

	private static function getRecentRumorActivityContext(DbConnection $db, $ligaId) {
		$ligaId = (int) $ligaId;
		$sql = "SELECT A.action,A.club_id AS target_club_id,P.id,P.vorname,P.nachname,P.kunstname,P.verein_id,P.position_main,P.nation,P.picture,P.potenzial,P.sa_spiele,P.sa_tore,P.sa_assists,P.note_schnitt,P.marktwert,P.age,P.w_staerke,P.vertrag_spiele,V.name AS club_name,V.liga_id
			FROM ai_transfer_activity A
			INNER JOIN spieler P ON P.id=A.player_id
			INNER JOIN verein V ON V.id=P.verein_id
			INNER JOIN verein T ON T.id=A.club_id
			WHERE A.action IN ('direct_offer','direct_loan_offer','transfer_list_bid','transfer_list_loan','chain_started','chain_replacement')
				AND A.club_id<>P.verein_id AND P.status='1' AND V.status=1 AND T.status=1";
		if ($ligaId > 0) $sql .= " AND (V.liga_id=" . $ligaId . " OR T.liga_id=" . $ligaId . ")";
		$sql .= " ORDER BY A.created_at DESC,A.id DESC LIMIT 12";
		$res = @$db->connection->query($sql);
		$rows = array();
		if ($res) { while ($row = $res->fetch_assoc()) $rows[] = $row; $res->free(); }
		if (!count($rows)) return null;
		$pick = $rows[self::deterministicIndex('rumor-activity|' . $ligaId . '|' . date('Y-m-d'), count($rows))];
		$phaseMap = array('direct_offer' => 'offer', 'direct_loan_offer' => 'offer', 'transfer_list_bid' => 'negotiation', 'transfer_list_loan' => 'negotiation', 'chain_started' => 'interest', 'chain_replacement' => 'interest');
		return array(
			'id' => (int) $pick['id'], 'name' => trim((string) ($pick['kunstname'] ?? '')) !== '' ? trim((string) $pick['kunstname']) : trim((string) $pick['vorname'] . ' ' . (string) $pick['nachname']),
			'club_id' => (int) $pick['verein_id'], 'club_name' => (string) $pick['club_name'], 'league_id' => (int) $pick['liga_id'], 'target_club_id' => (int) $pick['target_club_id'],
			'position' => (string) $pick['position_main'], 'nation' => (string) $pick['nation'], 'picture' => (string) $pick['picture'], 'age' => (int) $pick['age'],
			'strength' => (int) $pick['w_staerke'], 'potential' => (int) $pick['potenzial'], 'market_value' => (int) $pick['marktwert'], 'contract_matches' => (int) $pick['vertrag_spiele'],
			'season_games' => (int) $pick['sa_spiele'], 'season_goals' => (int) $pick['sa_tore'], 'season_assists' => (int) $pick['sa_assists'], 'rating' => (float) $pick['note_schnitt'],
			'rumor_phase' => (string) ($phaseMap[(string) $pick['action']] ?? 'interest')
		);
	}

	private static function deterministicIndex($seed, $count) {
		if ((int) $count < 1) return 0;
		return ((int) sprintf('%u', crc32((string) $seed))) % (int) $count;
	}

	private static function getRumorTargetClub(DbConnection $db, $clubId) {
		$res = @$db->connection->query("SELECT id,name,bild,strength FROM verein WHERE id=" . (int) $clubId . " AND status=1 LIMIT 1");
		$row = $res ? $res->fetch_assoc() : null; if ($res) $res->free();
		if (!$row || self::isInvalidRumorTargetClubName((string) $row['name'])) return null;
		return array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'logo' => (string) ($row['bild'] ?? ''), 'strength' => (int) ($row['strength'] ?? 0));
	}

	private static function getRumorTargetClubs(DbConnection $db, $excludeClubId, $preferOtherLeagueId, $limit) {
		$excludeClubId = (int) $excludeClubId;
		$preferOtherLeagueId = (int) $preferOtherLeagueId;
		$limit = max(1, (int) $limit);
		$out = array();

		if ($preferOtherLeagueId > 0) {
			$sqlA = "SELECT id,name,bild,strength FROM verein
				WHERE status = 1 AND id <> " . $excludeClubId . " AND liga_id <> " . $preferOtherLeagueId;
			if (self::hasVereinColumn($db, 'team_type')) {
				$sqlA .= " AND COALESCE(team_type, 'first') = 'first'";
			}
			if (self::hasVereinColumn($db, 'is_reserve')) {
				$sqlA .= " AND COALESCE(is_reserve, 0) = 0";
			}
			$sqlA .= " ORDER BY RAND() LIMIT " . $limit;
			$rA = @$db->connection->query($sqlA);
			if ($rA) {
				while ($row = $rA->fetch_assoc()) {
					$n = isset($row['name']) ? trim((string) $row['name']) : '';
					if ($n !== '' && !self::isInvalidRumorTargetClubName($n) && !isset($out[(int) $row['id']])) { $out[(int) $row['id']] = array('id' => (int) $row['id'], 'name' => $n, 'logo' => (string) ($row['bild'] ?? ''), 'strength' => (int) ($row['strength'] ?? 0)); }
				}
				$rA->free();
			}
		}

		if (count($out) < $limit) {
			$need = $limit - count($out);
			$sqlB = "SELECT id,name,bild,strength FROM verein
				WHERE status = 1 AND id <> " . $excludeClubId;
			if (self::hasVereinColumn($db, 'team_type')) {
				$sqlB .= " AND COALESCE(team_type, 'first') = 'first'";
			}
			if (self::hasVereinColumn($db, 'is_reserve')) {
				$sqlB .= " AND COALESCE(is_reserve, 0) = 0";
			}
			$sqlB .= " ORDER BY RAND() LIMIT " . (int) max($need * 2, 4);
			$rB = @$db->connection->query($sqlB);
			if ($rB) {
				while ($row = $rB->fetch_assoc()) {
					$n = isset($row['name']) ? trim((string) $row['name']) : '';
					if ($n !== '' && !self::isInvalidRumorTargetClubName($n) && !isset($out[(int) $row['id']])) { $out[(int) $row['id']] = array('id' => (int) $row['id'], 'name' => $n, 'logo' => (string) ($row['bild'] ?? ''), 'strength' => (int) ($row['strength'] ?? 0)); }
					if (count($out) >= $limit) { break; }
				}
				$rB->free();
			}
		}
		return array_slice(array_values($out), 0, $limit);
	}

	private static function countPositionCompetitors(DbConnection $db, $clubId, $position) {
		$clubId = (int) $clubId; $position = trim((string) $position);
		if ($clubId < 1 || $position === '') return 0;
		$escaped = $db->connection->real_escape_string($position);
		$sql = "SELECT COUNT(*) AS c FROM spieler WHERE verein_id=" . $clubId . " AND status='1' AND (position_main='" . $escaped . "' OR position_second='" . $escaped . "' OR position_third='" . $escaped . "')";
		$res = @$db->connection->query($sql); $row = $res ? $res->fetch_assoc() : null; if ($res) $res->free();
		return $row ? (int) $row['c'] : 0;
	}

	private static function getRumorContinuity(DbConnection $db, $playerId, $targetClubId = 0) {
		$playerId = (int) $playerId;
		if ($playerId < 1 || !self::hasTableColumn($db, self::TABLE_ARTICLE, 'subject_player_id')) return array('count' => 0);
		$storyId = 'transfer_' . $playerId . '_' . max(0, (int) $targetClubId);
		$sql = "SELECT COUNT(*) AS c,MAX(issue_id) AS last_issue_id FROM `" . self::TABLE_ARTICLE . "` WHERE category_key='rumor' AND story_id='" . $db->connection->real_escape_string($storyId) . "'";
		$res = @$db->connection->query($sql); $row = $res ? $res->fetch_assoc() : null; if ($res) $res->free();
		return array('count' => $row ? (int) $row['c'] : 0, 'last_issue_id' => $row ? (int) $row['last_issue_id'] : 0);
	}

	private static function isInvalidRumorTargetClubName($name) {
		$n = trim((string) $name);
		if ($n === '') {
			return true;
		}
		// Extra safety for legacy datasets where reserve markers are encoded in club names.
		if (preg_match('/\b(II|U19|U23|Reserve)\b/i', $n)) {
			return true;
		}
		return false;
	}

	private static function getRandomPlayerNameForLeague(DbConnection $db, $ligaId) {
		$ps = self::hasSpielerColumn($db, 'status') ? " AND P.status = '1'" : '';
		$sql = "SELECT P.vorname, P.nachname
			FROM spieler P INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . (int) $ligaId . " AND V.status = 1" . $ps . "
			ORDER BY RAND() LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) { return 'ein Spieler'; }
		$name = trim(((string) (isset($row['vorname']) ? $row['vorname'] : '')) . ' ' . ((string) (isset($row['nachname']) ? $row['nachname'] : '')));
		return ($name !== '') ? $name : 'ein Spieler';
	}

	private static function renderTemplate($template, array $vars) {
		$map = array();
		foreach ($vars as $k => $v) {
			$map['{' . $k . '}'] = (string) $v;
		}
		return strtr((string) $template, $map);
	}

	private static function normalizeLengthKey($length, $default = 'mittel') {
		$length = strtolower(trim((string) $length));
		if ($length === 'kurz' || $length === 'mittel' || $length === 'lang') {
			return $length;
		}
		return $default;
	}

	private static function pickWeightedAssoc(array $rows, $weightKey) {
		if (!count($rows)) {
			return null;
		}
		$total = 0;
		foreach ($rows as $r) {
			$total += max(1, (int) (isset($r[$weightKey]) ? $r[$weightKey] : 1));
		}
		if ($total <= 0) {
			return $rows[array_rand($rows)];
		}
		$roll = mt_rand(1, $total);
		$acc = 0;
		foreach ($rows as $r) {
			$acc += max(1, (int) (isset($r[$weightKey]) ? $r[$weightKey] : 1));
			if ($roll <= $acc) {
				return $r;
			}
		}
		return $rows[array_rand($rows)];
	}

	private static function buildThreeBlockText($category, $length, array $vars, $allowFallback = true) {
		$pools = self::getThreeBlockPools();
		$cat = isset($pools[$category]) ? $category : null;
		$len = self::normalizeLengthKey($length, 'mittel');
		if ($cat && isset($pools[$cat][$len])) {
			$entry = $pools[$cat][$len];
			$start = $entry['start'][array_rand($entry['start'])];
			$main = $entry['main'][array_rand($entry['main'])];
			$end = $entry['end'][array_rand($entry['end'])];
			return self::renderTemplate(trim($start . ' ' . $main . ' ' . $end), $vars);
		}
		if ($allowFallback) {
			$tpl = self::pickTemplate($category, $len);
			return self::renderTemplate($tpl, $vars);
		}
		return '';
	}

	private static function getThreeBlockPools() {
		return array(
			'preview' => array(
				'mittel' => array(
					'start' => array(
						"{ma1} geht mit Rückenwind ins Spiel gegen {ma2}.",
						"Ein interessantes Duell erwartet uns: {ma1} trifft auf {ma2}.",
						"{ma2} reist zu {ma1}."
					),
					'main' => array(
						"Während {ma1} zuletzt überzeugen konnte, steht {ma2} unter Druck.",
						"Beide Teams befinden sich in unterschiedlichen Formkurven.",
						"Die Ausgangslage verspricht Spannung."
					),
					'end' => array(
						"Beide Teams benötigen wichtige Punkte.",
						"Ein enges Spiel ist sehr wahrscheinlich.",
						"Details könnten den Unterschied machen."
					)
				),
				'lang' => array(
					'start' => array(
						"Wenn {ma1} auf {ma2} trifft, ist Spannung garantiert.",
						"{ma1} empfängt {ma2} in einem Duell mit viel Brisanz."
					),
					'main' => array(
						"Während {ma1} zuletzt mit stabilen Leistungen überzeugte, sucht {ma2} noch nach Konstanz.",
						"Beide Mannschaften stehen unter Druck, wichtige Punkte einzufahren."
					),
					'end' => array(
						"Dieses Spiel könnte richtungsweisend für beide Teams werden.",
						"Besonders im Fokus steht {sp1}, der das Spiel entscheiden könnte."
					)
				)
			),
			'rumor' => array(
				'mittel' => array(
					'start' => array(
						"Insider berichten, dass {ma1} ein Auge auf {sp1} geworfen hat.",
						"Bei {ma2} könnte es Bewegung geben."
					),
					'main' => array(
						"Eine Verpflichtung scheint nicht ausgeschlossen.",
						"{sp1} steht offenbar im Fokus mehrerer Vereine."
					),
					'end' => array(
						"Offiziell bestätigt wurde bisher nichts.",
						"Konkrete Gespräche wurden bislang nicht bestätigt."
					)
				),
				'lang' => array(
					'start' => array(
						"Rund um {sp1} verdichten sich die Gerüchte.",
						"Transfergerüchte um {sp1} nehmen Fahrt auf."
					),
					'main' => array(
						"Angeblich beobachtet {ma1} die Situation genau, auch {ma2} soll Interesse zeigen.",
						"Besonders {ma1} scheint ernsthaft interessiert zu sein, intern wird bereits über mögliche Angebote diskutiert."
					),
					'end' => array(
						"Ob es zu einem Wechsel kommt, bleibt abzuwarten.",
						"In den kommenden Wochen könnte es konkreter werden."
					)
				)
			),
			'interview' => array(
				'mittel' => array(
					'start' => array(
						"{sp1} zeigt sich optimistisch.",
						"{sp1} betont den Teamfokus."
					),
					'main' => array(
						"'Wir haben hart gearbeitet und wollen das jetzt auf dem Platz zeigen.'",
						"'Wir dürfen uns nicht ausruhen.'"
					),
					'end' => array(
						"Der Fokus liegt klar auf dem nächsten Spiel.",
						"Die Mannschaft will den positiven Trend fortsetzen."
					)
				),
				'lang' => array(
					'start' => array(
						"{sp1} äußerte sich nach dem Spiel selbstbewusst.",
						"Im Interview zeigte sich {sp1} kämpferisch."
					),
					'main' => array(
						"'Wir wissen, was wir können. Jetzt gilt es, konstant zu bleiben und unsere Leistung abzurufen.'",
						"'Jedes Spiel ist wichtig. Wir müssen unsere Chancen nutzen und als Team auftreten.'"
					),
					'end' => array(
						"Die Aussagen unterstreichen den klaren Fokus auf Konstanz.",
						"Damit sendet {sp1} ein klares Signal an Team und Fans."
					)
				)
			),
			'interview_tense' => array(
				'mittel' => array(
					'start' => array(
						"{sp1} spricht offen über die Stimmung im Team.",
						"Im Gespräch mit {sp1} wird deutlich: Nicht alle sind zufrieden."
					),
					'main' => array(
						"'Wir erwarten Klarheit und Fairness – intern und vom Trainerstab.'",
						"'Es reicht nicht, nur über Qualität zu reden, wenn die Stimmung nicht stimmt.'"
					),
					'end' => array(
						"Bei {ma1} dürfte die nächste Woche auch außerhalb des Platzes spannend werden.",
						"Fans und Umfeld beobachten die Entwicklung genau."
					)
				),
				'lang' => array(
					'start' => array(
						"{sp1} macht keinen Hehl daraus, dass die Stimmung in der Kabine angespannt ist.",
						"Ein klares Statement von {sp1}: Die Mannschaft ist mit der aktuellen Situation unzufrieden."
					),
					'main' => array(
						"'Wir sind Profis, aber wir sind auch ein Team mit Meinungen. Irgendwann muss man Dinge ansprechen.'",
						"'Wenn Führungsspieler unruhig werden, merkt das der gesamte Kader – das müssen wir lösen.'"
					),
					'end' => array(
						"Die Worte von {sp1} dürften intern für Gesprächsstoff sorgen.",
						"Wie {ma1} reagiert, bleibt abzuwarten – extern wird der Druck wachsen."
					)
				)
			),
			'locker_room' => array(
				'mittel' => array(
					'start' => array(
						"Aus dem Umfeld von {ma1} heißt es, die Stimmung in der Kabine sei brüchig.",
						"Bei {ma1} kursieren interne Bedenken – zufrieden wirkt nicht jeder."
					),
					'main' => array(
						"Mehrere Spieler würden die aktuelle Chemie kritisch sehen.",
						"Gerade die Führungsriege soll mit der Lage hadern."
					),
					'end' => array(
						"Ob das sportlich durchschlägt, wird sich zeigen.",
						"Der Verein kommentiert öffentlich zurückhaltend – was die Gerüchteküche anheizt."
					)
				),
				'lang' => array(
					'start' => array(
						"Hinter vorgehaltener Hand berichten Insider von Unmut bei {ma1}.",
						"In der Liga wird gemunkelt, dass {ma1} intern nicht an einem Strang zieht."
					),
					'main' => array(
						"Die Mannschafts-Moral gilt als angeschlagen; Führungsspieler wären mit dem Kurs nicht einverstanden.",
						"Ein Klima der Unzufriedenheit könnte auch die Leistung auf dem Platz beeinflussen."
					),
					'end' => array(
						"Trainerstab und sportliche Leitung stehen nun unter Beobachtung.",
						"Die nächsten Spiele gelten als Puffer – oder als Zündstoff."
					)
				)
			),
			'derby' => array(
				'mittel' => array(
					'start' => array(
						"Das Derby zwischen {ma1} und {ma2} steht an.",
						"{ma1} trifft im Derby auf {ma2}."
					),
					'main' => array(
						"Emotionen und Spannung sind garantiert.",
						"Beide Teams wollen die Vorherrschaft sichern."
					),
					'end' => array(
						"Die Fans erwarten ein intensives Spiel.",
						"Die Bedeutung dieser Partie ist enorm."
					)
				),
				'lang' => array(
					'start' => array(
						"Wenn {ma1} auf {ma2} trifft, steht mehr als nur ein Spiel auf dem Spiel.",
						"Das mit Spannung erwartete Derby zwischen {ma1} und {ma2} steht an."
					),
					'main' => array(
						"Das Derby verspricht Emotionen, Intensität und pure Leidenschaft.",
						"Fans und Spieler fiebern diesem besonderen Duell entgegen."
					),
					'end' => array(
						"Kleinigkeiten könnten den Ausgang entscheiden.",
						"In solchen Spielen zählt neben Qualität vor allem Mentalität."
					)
				)
			),
			'column' => array(
				'kurz' => array(
					'start' => array(
						"{experte}: '{ma1} wirkt aktuell stabiler als {ma2}.",
						"{experte}: 'Das wird ein enges Spiel zwischen {ma1} und {ma2}."
					),
					'main' => array(
						"{ma2} muss defensiv deutlich zulegen.",
						"Kleinigkeiten werden hier entscheiden."
					),
					'end' => array("'", "'")
				),
				'mittel' => array(
					'start' => array(
						"{experte}: '{ma1} hat aktuell die bessere Form, aber {ma2} ist nicht zu unterschätzen.",
						"{experte}: 'Ich sehe leichte Vorteile bei {ma1}, doch {ma2} darf man keinesfalls unterschätzen."
					),
					'main' => array(
						"Entscheidend wird sein, welches Team im Mittelfeld die Kontrolle übernimmt.",
						"{sp1} könnte den Unterschied machen."
					),
					'end' => array("'", "'")
				),
				'lang' => array(
					'start' => array(
						"{experte}: 'Ich sehe leichte Vorteile bei {ma1}, vor allem aufgrund der aktuellen Stabilität im Spiel.",
						"{experte}: 'Dieses Spiel wird meiner Meinung nach im Mittelfeld entschieden."
					),
					'main' => array(
						"Dennoch darf man {ma2} keinesfalls unterschätzen, denn individuell ist dort genug Qualität vorhanden.",
						"Wenn {ma1} dort die Kontrolle übernimmt, wird es schwer für {ma2}."
					),
					'end' => array(
						"Es könnte am Ende auf Details ankommen.'",
						"Gleichzeitig hat {ma2} Spieler wie {sp1}, die aus dem Nichts etwas kreieren können.'"
					)
				)
			)
		);
	}

	private static function pickTemplate($category, $length) {
		$pool = self::getStaticTemplatePool();
		$cat = isset($pool[$category]) ? $category : 'column';
		$len = isset($pool[$cat][$length]) ? $length : 'lang';
		$list = $pool[$cat][$len];
		return $list[array_rand($list)];
	}

	private static function getStaticTemplatePool() {
		return array(
			'column' => array(
				'kurz' => array(
					"{experte}: '{ma1} wirkt aktuell stabiler als {ma2}.'",
					"{experte}: 'Das wird ein enges Spiel zwischen {ma1} und {ma2}.'",
					"{experte}: '{ma2} muss defensiv deutlich zulegen.'",
					"{experte}: 'Kleinigkeiten werden hier entscheiden.'"
				),
				'mittel' => array(
					"{experte}: '{ma1} bringt aktuell die bessere Form mit, aber {ma2} hat das Potenzial, jederzeit zurückzuschlagen.'",
					"{experte}: 'Ich sehe leichte Vorteile bei {ma1}, doch {ma2} darf man keinesfalls unterschätzen.'",
					"{experte}: 'Entscheidend wird sein, welches Team im Mittelfeld die Kontrolle übernimmt.'",
					"{experte}: '{sp1} könnte heute den Unterschied machen.'"
				),
				'lang' => array(
					"{experte}: 'Ich sehe leichte Vorteile bei {ma1}, vor allem aufgrund der aktuellen Stabilität im Spiel. Dennoch darf man {ma2} keinesfalls unterschätzen, denn individuell ist dort genug Qualität vorhanden, um jederzeit zuzuschlagen.'",
					"{experte}: 'Dieses Spiel wird meiner Meinung nach im Mittelfeld entschieden. Wenn {ma1} dort die Kontrolle übernimmt, wird es schwer für {ma2}. Gleichzeitig hat {ma2} Spieler wie {sp1}, die aus dem Nichts etwas kreieren können.'",
					"{experte}: 'Ich erwarte ein intensives und ausgeglichenes Spiel. Beide Teams haben ihre Stärken, aber auch klare Schwächen. Am Ende wird entscheidend sein, wer effizienter mit seinen Chancen umgeht.'",
					"{experte}: '{ma2} steht unter Druck und muss liefern. {ma1} hingegen kann etwas befreiter aufspielen. Genau das könnte am Ende den Unterschied machen.'",
					"{experte}: 'Für mich ist das ein klassisches 50:50-Spiel. Beide Teams haben die Qualität, das Spiel zu gewinnen. Es wird stark auf die Tagesform ankommen.'"
				)
			),
			'preview' => array(
				'mittel' => array(
					"{ma1} geht mit Rückenwind ins Spiel gegen {ma2}. Während {ma1} zuletzt überzeugen konnte, steht {ma2} unter Druck.",
					"Ein interessantes Duell erwartet uns: {ma1} trifft auf {ma2}. Beide Teams befinden sich in unterschiedlichen Formkurven.",
					"{ma2} reist zu {ma1}. Die Ausgangslage verspricht Spannung, da beide Teams wichtige Punkte benötigen."
				),
				'lang' => array(
					"Wenn {ma1} auf {ma2} trifft, ist Spannung garantiert. Während {ma1} zuletzt mit stabilen Leistungen überzeugte, sucht {ma2} noch nach Konstanz. Dieses Spiel könnte richtungsweisend für beide Teams werden.",
					"{ma1} empfängt {ma2} in einem Duell mit viel Brisanz. Beide Mannschaften stehen unter Druck, wichtige Punkte einzufahren. Besonders im Fokus steht {sp1}, der das Spiel entscheiden könnte.",
					"Wenn {ma1} auf {ma2} trifft, ist Spannung garantiert. Beide Teams gehen mit unterschiedlichen Voraussetzungen in dieses Duell, doch die Zielsetzung ist klar: Punkte müssen her. Besonders {sp1} könnte in diesem Spiel eine entscheidende Rolle einnehmen und den Unterschied ausmachen.",
					"{ma1} empfängt {ma2} zu einem Spiel, das für beide Mannschaften richtungsweisend sein könnte. Während {ma1} auf die eigene Stärke vertraut, will {ma2} auswärts ein Ausrufezeichen setzen. Kleinigkeiten könnten am Ende über Sieg oder Niederlage entscheiden.",
					"Das Duell zwischen {ma1} und {ma2} verspricht ein intensives Spiel auf Augenhöhe. Beide Teams haben ihre Qualitäten bereits angedeutet, müssen diese nun aber konstant abrufen. Im Fokus steht vor allem {sp1}, der mit seiner individuellen Klasse den Unterschied machen kann.",
					"{ma2} reist zu {ma1} mit dem klaren Ziel, wichtige Punkte mitzunehmen. Doch das Heimteam wird alles daransetzen, die Partie zu kontrollieren und den eigenen Fans einen Sieg zu schenken. Es dürfte ein taktisch geprägtes Spiel werden.",
					"Ein spannendes Duell erwartet die Fans, wenn {ma1} auf {ma2} trifft. Beide Teams haben in den letzten Spielen Licht und Schatten gezeigt, weshalb der Ausgang dieser Partie völlig offen erscheint."
				)
			),
			'rumor' => array(
				'mittel' => array(
					"Insider berichten, dass {ma1} ein Auge auf {sp1} geworfen hat. Eine Verpflichtung scheint nicht ausgeschlossen.",
					"Bei {ma2} könnte es Bewegung geben: {sp1} steht offenbar im Fokus mehrerer Vereine."
				),
				'lang' => array(
					"Rund um {sp1} verdichten sich die Gerüchte. Angeblich beobachtet {ma1} die Situation genau. Auch {ma2} soll Interesse zeigen. Ob es zu einem Wechsel kommt, bleibt abzuwarten.",
					"Transfergerüchte um {sp1} nehmen Fahrt auf. Besonders {ma1} scheint ernsthaft interessiert zu sein. Intern wird bereits über mögliche Angebote diskutiert.",
					"Rund um {sp1} nehmen die Spekulationen weiter zu. Mehrere Quellen berichten, dass {ma1} großes Interesse an einer Verpflichtung haben soll. Auch {ma2} wird immer wieder mit dem Spieler in Verbindung gebracht. Eine Entscheidung scheint jedoch noch nicht gefallen zu sein.",
					"Die Zukunft von {sp1} ist derzeit eines der heißesten Themen auf dem Transfermarkt. Während {ma1} angeblich konkrete Gespräche führt, soll auch {ma2} die Situation genau beobachten. Offiziell bestätigt ist bislang nichts – doch die Zeichen verdichten sich.",
					"{sp1} könnte vor einem wichtigen Karriereschritt stehen. Insider berichten, dass sowohl {ma1} als auch {ma2} intensiv über eine Verpflichtung nachdenken. Ob es zu einem Wechsel kommt, dürfte sich in den kommenden Wochen entscheiden.",
					"Immer mehr Gerüchte ranken sich um {sp1}. Angeblich arbeitet {ma1} bereits an einem Angebot, während {ma2} noch zögert. Klar ist: Der Spieler steht im Fokus und könnte schon bald für Bewegung auf dem Transfermarkt sorgen.",
					"Die Gerüchteküche rund um {sp1} brodelt gewaltig. Mehrere Vereine sollen Interesse zeigen, darunter auch {ma1}. Ob sich daraus ein konkreter Transfer entwickelt, bleibt abzuwarten."
				)
			),
			'interview' => array(
				'mittel' => array(
					"{sp1} zeigt sich optimistisch: 'Wir haben hart gearbeitet und wollen das jetzt auf dem Platz zeigen.'",
					"'Wir dürfen uns nicht ausruhen', betont {sp1}. Der Fokus liegt klar auf dem nächsten Spiel."
				),
				'lang' => array(
					"{sp1} äußerte sich nach dem Spiel selbstbewusst: 'Wir wissen, was wir können. Jetzt gilt es, konstant zu bleiben und unsere Leistung abzurufen.'",
					"Im Interview zeigte sich {sp1} kämpferisch: 'Jedes Spiel ist wichtig. Wir müssen unsere Chancen nutzen und als Team auftreten.'",
					"{sp1} zeigte sich nach dem Spiel zufrieden, aber auch selbstkritisch: 'Wir haben vieles richtig gemacht, aber es gibt noch einige Dinge, die wir verbessern müssen. Wichtig ist, dass wir als Team auftreten und weiter hart arbeiten.'",
					"Im Interview betonte {sp1}: 'Wir wussten, dass es kein einfaches Spiel wird. Am Ende haben wir aber die Ruhe bewahrt und unsere Chancen genutzt. Genau das müssen wir auch in den nächsten Spielen zeigen.'",
					"{sp1} äußerte sich nach der Partie kämpferisch: 'Wir dürfen uns jetzt nicht zurücklehnen. Die Saison ist noch lang und wir müssen konstant bleiben, wenn wir unsere Ziele erreichen wollen.'",
					"Vor dem nächsten Spiel sagte {sp1}: 'Wir sind gut vorbereitet und wissen, was auf uns zukommt. Jetzt liegt es an uns, das auch auf dem Platz umzusetzen.'",
					"{sp1} fand klare Worte: 'Wir haben als Mannschaft funktioniert, und genau das war heute der Schlüssel. Jeder hat für den anderen gearbeitet.'"
				)
			),
			'derby' => array(
				'mittel' => array(
					"Das Derby zwischen {ma1} und {ma2} steht an. Emotionen und Spannung sind garantiert.",
					"{ma1} trifft im Derby auf {ma2}. Beide Teams wollen die Vorherrschaft sichern."
				),
				'lang' => array(
					"Wenn {ma1} auf {ma2} trifft, steht mehr als nur ein Spiel auf dem Spiel. Das Derby verspricht Emotionen, Intensität und pure Leidenschaft.",
					"Das mit Spannung erwartete Derby zwischen {ma1} und {ma2} steht an. Fans und Spieler fiebern diesem besonderen Duell entgegen.",
					"Wenn {ma1} auf {ma2} trifft, geht es um weit mehr als nur drei Punkte. Das Derby elektrisiert Fans, Spieler und Verantwortliche gleichermaßen. Die Atmosphäre wird aufgeheizt sein, und beide Teams werden alles geben, um die Vorherrschaft für sich zu entscheiden.",
					"Das Derby zwischen {ma1} und {ma2} steht vor der Tür und verspricht ein emotionales Spektakel. Beide Teams kennen sich bestens, was die Partie umso intensiver macht. Hier zählen nicht nur spielerische Qualitäten, sondern auch Leidenschaft und Wille.",
					"Ein besonderes Spiel erwartet die Fans, wenn {ma1} und {ma2} aufeinandertreffen. Die Rivalität ist groß, die Bedeutung des Spiels noch größer. Fehler werden gnadenlos bestraft, und oft entscheiden Kleinigkeiten über den Ausgang.",
					"Das Derby zwischen {ma1} und {ma2} sorgt traditionell für große Emotionen. Die Fans fiebern diesem Spiel entgegen, und auch auf dem Platz wird es heiß hergehen. Ein echtes Highlight im Kalender.",
					"Wenn {ma1} und {ma2} aufeinandertreffen, ist die Spannung kaum zu überbieten. Beide Teams wollen nicht nur gewinnen, sondern auch ein Zeichen setzen."
				)
			)
		);
	}

	private static function buildSummaryText(array $articles) {
		$parts = array();
		foreach ($articles as $a) {
			$parts[] = (string) (isset($a['title']) ? $a['title'] : '');
		}
		return substr(implode(' | ', $parts), 0, 1500);
	}

	private static function rewriteArticlesWithGpt(array $articles, array $input, $style, $apiKey, $model, array $promptTemplates, array $historyBodies, $lengthKey, $variationLevel, array $expert) {
		$out = $articles;
		$temp = 0.7;
		if ($variationLevel === 'niedrig') { $temp = 0.45; }
		else if ($variationLevel === 'hoch') { $temp = 0.95; }
		for ($i = 0; $i < count($out); $i++) {
			$cat = isset($out[$i]['category']) ? (string) $out[$i]['category'] : 'standard';
			if ($cat === 'matchreport' || $cat === 'voices') {
				continue;
			}
			$template = isset($promptTemplates[$cat]) ? $promptTemplates[$cat] : (isset($promptTemplates['standard']) ? $promptTemplates['standard'] : 'Schreibe einen realistischen Fußball-Newsartikel.');
			$body = isset($out[$i]['body']) ? (string) $out[$i]['body'] : '';
			$title = isset($out[$i]['title']) ? (string) $out[$i]['title'] : '';
			$attempt = 0;
			$newBody = $body;
			$newTitle = $title;
			while ($attempt < 3) {
				$gen = self::generateWithGpt($apiKey, $model, $temp, self::buildPromptForArticle($template, $input, $style, $lengthKey, $cat, $title, $body, $historyBodies, $expert));
				if (is_array($gen)) {
					if (!empty($gen['title'])) { $newTitle = substr(trim((string) $gen['title']), 0, 255); }
					if (!empty($gen['body'])) { $newBody = trim((string) $gen['body']); }
				}
				if ($newBody === '') { $attempt++; continue; }
				$sim = self::maxSimilarityPercent($newBody, $historyBodies);
				if ($sim <= 70) { break; }
				$attempt++;
			}
			$out[$i]['title'] = $newTitle;
			$out[$i]['body'] = $newBody;
			$historyBodies[] = $newBody;
			if (count($historyBodies) > 30) { array_shift($historyBodies); }
		}
		return $out;
	}

	private static function getPromptTemplates(DbConnection $db) {
		$r = $db->querySelect('style_key,prompt_template', self::TABLE_PROMPT, "style_key IN ('cat_standard','cat_preview','cat_rumor','cat_interview','cat_derby','cat_column') ORDER BY style_key ASC");
		$out = array();
		while ($row = $r->fetch_array()) {
			$key = str_replace('cat_', '', (string) $row['style_key']);
			$out[$key] = (string) $row['prompt_template'];
		}
		$r->free();
		if (!isset($out['standard'])) { $out['standard'] = 'Erstelle einen realistischen Fußballartikel.'; }
		return $out;
	}

	private static function getRecentArticleBodies(DbConnection $db, $ligaId, $limit) {
		$sql = "SELECT A.body
			FROM " . self::TABLE_ARTICLE . " A
			INNER JOIN " . self::TABLE_ISSUE . " I ON I.id = A.issue_id
			WHERE I.liga_id = " . (int) $ligaId . " AND I.status = 'published'
			ORDER BY I.published_at DESC, A.id DESC
			LIMIT " . (int) max(3, min(60, (int) $limit));
		$res = @$db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$b = trim((string) (isset($row['body']) ? $row['body'] : ''));
				if ($b !== '') { $out[] = $b; }
			}
			$res->free();
		}
		return $out;
	}

	private static function buildPromptForArticle($template, array $input, $style, $lengthKey, $category, $title, $body, array $historyBodies, array $expert) {
		$ma1 = '-'; $ma2 = '-';
		if (isset($input['results'][0]['home_name'])) { $ma1 = (string) $input['results'][0]['home_name']; }
		if (isset($input['results'][0]['guest_name'])) { $ma2 = (string) $input['results'][0]['guest_name']; }
		$expertName = isset($expert['name']) ? (string) $expert['name'] : 'Marcel';
		$expertStyle = isset($expert['style_key']) ? (string) $expert['style_key'] : 'analytisch';
		$expertPersona = isset($expert['persona']) ? (string) $expert['persona'] : 'ruhig, analytisch';
		$replace = array(
			'{liga}' => (string) (isset($input['liga']) ? $input['liga'] : '-'),
			'{spieltag}' => (string) (isset($input['spieltag']) ? $input['spieltag'] : '-'),
			'{ma1}' => $ma1,
			'{ma2}' => $ma2,
			'{sp1}' => 'Ein Spieler',
			'{kategorie}' => (string) $category,
			'{stil}' => (string) $style,
			'{laenge}' => (string) $lengthKey,
			'{kontext}' => 'neutral',
			'{experte_name}' => $expertName,
			'{experte_stil}' => $expertStyle,
			'{experte_persona}' => $expertPersona
		);
		$base = strtr((string) $template, $replace);
		$variantLine = self::pickPromptVariantLine($category, $ma1, $ma2);
		$history = array_slice($historyBodies, 0, 3);
		return $base . "\n\nVariante:\n" . $variantLine
			. "\n\nExperte:\nName: " . $expertName . "\nStil: " . $expertStyle . "\nPersona: " . $expertPersona
			. "\n\nVermeide ähnliche Formulierungen wie:\n- " . implode("\n- ", $history)
			. "\n\nAktueller Entwurf Titel: " . $title . "\nAktueller Entwurf Text:\n" . $body
			. "\n\nAntworte NUR als JSON-Objekt: {\"title\":\"...\",\"body\":\"...\"}";
	}

	private static function pickPromptVariantLine($category, $ma1, $ma2) {
		$pools = array(
			'preview' => array(
				'Klassische Spielvorschau.',
				'Vorschau mit Fokus auf Schlüsselspieler.',
				'Vorschau aus Sicht von ' . $ma1 . '.',
				'Vorschau aus Sicht von ' . $ma2 . '.',
				'Topspiel-Stil mit leichter Dramatik.'
			),
			'rumor' => array(
				'Transfergerücht als Kern.',
				'Fokus auf mögliche Vertragsverlängerung.',
				'Mehrere Vereine zeigen Interesse.',
				'Gerücht wird im Text angezweifelt.',
				'Insider-Story mit Spannung.'
			),
			'interview' => array(
				'Interview nach Sieg.',
				'Interview nach Niederlage.',
				'Interview vor wichtigem Spiel.',
				'Interview neutral.',
				'Interview mit selbstkritischer Note.',
				'Interview mit Spannungen in der Kabine (Team-Hierarchie).'
			),
			'interview_tense' => array(
				'Interview: Unzufriedenheit und interne Spannungen.',
				'Klare Worte zur Mannschaftssituation.',
				'Führungsspieler kritisiert interne Lage.'
			),
			'locker_room' => array(
				'Gerücht: Kabinenstimmung und Teamchemie.',
				'Insider-Text zu internem Unmut.',
				'Fokus auf Moral und Hierarchie im Kader.'
			),
			'derby' => array(
				'Derby-Fokus: Fans.',
				'Derby-Fokus: Rivalität.',
				'Derby-Fokus: Historie.',
				'Derby-Fokus: Emotion.',
				'Derby-Fokus: Boulevard-Stil.'
			),
			'column' => array(
				'Expertenmeinung mit analytischem Schwerpunkt.',
				'Expertenmeinung mit kritischem Fokus.',
				'Expertenmeinung mit emotionaler Note.',
				'Expertenmeinung in lockerem Ton.',
				'Expertenmeinung mit direkter Kante.'
			),
			'standard' => array(
				'Sportzeitungs-Stil mit klarer Struktur.',
				'Abwechslungsreiche Satzanfänge verwenden.',
				'Keine Standardfloskeln wiederholen.'
			)
		);
		$key = isset($pools[$category]) ? $category : 'standard';
		$arr = $pools[$key];
		return $arr[array_rand($arr)];
	}

	private static function pickExpert(DbConnection $db, $ligaId, array $settings) {
		$mode = isset($settings['expert_mode']) ? (string) $settings['expert_mode'] : 'rotate';
		$lastId = isset($settings['last_expert_id']) ? (int) $settings['last_expert_id'] : 0;
		$countryCode = self::resolveLeagueCountryCode($db, $ligaId);
		$rows = array();
		$r = $db->querySelect('id,name,style_key,persona,country_code', self::TABLE_EXPERT, "active = 1 AND country_code = '%s' ORDER BY sort_order ASC, id ASC", $countryCode);
		while ($row = $r->fetch_array()) { $rows[] = $row; }
		$r->free();
		if (count($rows) < 1) {
			$r = $db->querySelect('id,name,style_key,persona,country_code', self::TABLE_EXPERT, "active = 1 ORDER BY sort_order ASC, id ASC");
			while ($row = $r->fetch_array()) { $rows[] = $row; }
			$r->free();
		}
		if (count($rows) < 1) {
			return array('id' => 0, 'name' => 'Marcel', 'style_key' => 'analytisch', 'persona' => 'ruhig, analytisch');
		}
		$pick = $rows[0];
		if ($mode === 'random') {
			$pick = $rows[array_rand($rows)];
		} else {
			foreach ($rows as $idx => $row) {
				if ((int) $row['id'] === $lastId) {
					$pick = $rows[($idx + 1) % count($rows)];
					break;
				}
			}
		}
		$db->queryUpdate(array(
			'last_expert_id' => (string) ((int) $pick['id']),
			'expert_last_country' => isset($pick['country_code']) ? (string) $pick['country_code'] : 'GLOBAL'
		), self::TABLE_SETTING, 'liga_id = %d', (int) $ligaId);
		return $pick;
	}

	private static function resolveLeagueCountryCode(DbConnection $db, $ligaId) {
		$ligaId = (int) $ligaId;
		$r = $db->querySelect('land', 'liga', 'id = %d', $ligaId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		$land = strtolower(trim((string) ($row ? $row['land'] : '')));
		if ($land === '') { return 'GLOBAL'; }
		$map = array(
			'deutschland' => 'DE', 'germany' => 'DE',
			'england' => 'EN', 'united kingdom' => 'EN', 'uk' => 'EN',
			'frankreich' => 'FR', 'france' => 'FR',
			'italien' => 'IT', 'italy' => 'IT',
			'niederlande' => 'NL', 'netherlands' => 'NL', 'holland' => 'NL',
			'tuerkei' => 'TR', 'türkei' => 'TR', 'turkey' => 'TR',
			'spanien' => 'ES', 'spain' => 'ES',
			'portugal' => 'PT',
			'brasilien' => 'BR', 'brazil' => 'BR',
			'argentinien' => 'AR', 'argentina' => 'AR',
			'usa' => 'US', 'united states' => 'US', 'vereinigte staaten' => 'US',
			'saudi arabien' => 'SA', 'saudi arabia' => 'SA'
		);
		return isset($map[$land]) ? $map[$land] : 'GLOBAL';
	}

	private static function generateWithGpt($apiKey, $model, $temperature, $prompt) {
		$payload = array(
			'model' => $model,
			'messages' => array(
				array('role' => 'system', 'content' => 'Du bist Sportredakteur eines Ingame-Fußballmagazins.'),
				array('role' => 'user', 'content' => $prompt)
			),
			'temperature' => (float) $temperature
		);
		$ch = function_exists('curl_init') ? curl_init('https://api.openai.com/v1/chat/completions') : null;
		if (!$ch) { return null; }
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey));
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
		curl_setopt($ch, CURLOPT_TIMEOUT, 25);
		$raw = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($code < 200 || $code >= 300 || !is_string($raw) || $raw === '') { return null; }
		$data = json_decode($raw, true);
		if (!is_array($data) || !isset($data['choices'][0]['message']['content'])) { return null; }
		$content = trim((string) $data['choices'][0]['message']['content']);
		if ($content === '') { return null; }
		$obj = json_decode($content, true);
		if (!is_array($obj)) { return null; }
		return $obj;
	}

	private static function maxSimilarityPercent($text, array $history) {
		$text = trim((string) $text);
		if ($text === '' || count($history) < 1) { return 0; }
		$max = 0;
		foreach ($history as $h) {
			$pct = 0.0;
			similar_text(mb_substr($text, 0, 900), mb_substr((string) $h, 0, 900), $pct);
			if ($pct > $max) { $max = $pct; }
		}
		return (int) round($max);
	}

	private static function getLeagueName(WebSoccer $websoccer, DbConnection $db, $ligaId) {
		$name = 'Liga ' . (int) $ligaId;
		if (class_exists('LeagueDataService')) {
			$l = LeagueDataService::getLeagueById($websoccer, $db, (int) $ligaId);
			if ($l && isset($l['league_name']) && strlen((string) $l['league_name'])) {
				return (string) $l['league_name'];
			}
		}
		$r = $db->querySelect('name', 'liga', 'id = %d', (int) $ligaId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if ($row && isset($row['name']) && strlen((string) $row['name'])) {
			$name = (string) $row['name'];
		}
		return $name;
	}

	private static function getLeagueTeamsSnapshot(DbConnection $db, $ligaId, $seasonId = 0, $diag = null) {
		$out = array();
		if (is_array($diag)) {
			$diag = array('query_ok' => 0, 'fallback_used' => 0, 'teams_from_schedule' => 0);
		}
		$hasPts = self::hasVereinColumn($db, 'sa_punkte');
		$hasGoals = self::hasVereinColumn($db, 'sa_tore');
		$hasAgainst = self::hasVereinColumn($db, 'sa_gegentore');
		$hasWins = self::hasVereinColumn($db, 'sa_siege');
		$hasNational = self::hasVereinColumn($db, 'nationalteam');
		$hasLogo = self::hasVereinColumn($db, 'bild');
		$natClubSql = ($hasNational ? " AND (nationalteam IS NULL OR nationalteam = '0' OR nationalteam = 0)" : '');
		$sql = "SELECT id, name, " . ($hasLogo ? "bild" : "'' AS bild") . ","
			. ($hasPts ? " sa_punkte" : " 0 AS sa_punkte") . ","
			. ($hasGoals ? " sa_tore" : " 0 AS sa_tore") . ","
			. ($hasAgainst ? " sa_gegentore" : " 0 AS sa_gegentore") . ","
			. ($hasWins ? " sa_siege" : " 0 AS sa_siege") . "
			FROM verein
			WHERE liga_id = " . (int) $ligaId . $natClubSql . "
			ORDER BY name ASC";
		$res = @$db->connection->query($sql);
		if (!$res) { return $out; }
		if (is_array($diag)) {
			$diag['query_ok'] = 1;
		}
		while ($r = $res->fetch_assoc()) {
			$out[] = array(
				'id' => (int) ($r['id'] ?? 0),
				'name' => (string) ($r['name'] ?? ''),
				'logo' => (string) ($r['bild'] ?? ''),
				'points' => (int) ($r['sa_punkte'] ?? 0),
				'gd' => ((int) ($r['sa_tore'] ?? 0)) - ((int) ($r['sa_gegentore'] ?? 0)),
				'wins' => (int) ($r['sa_siege'] ?? 0)
			);
		}
		$res->free();
		// Fresh installations can have empty liga_id assignments for clubs before first maintenance run.
		// Fallback: take all non-national clubs to allow season preview generation.
		if (!count($out)) {
			if (is_array($diag)) {
				$diag['fallback_used'] = 1;
			}
			$sql2 = "SELECT id, name, " . ($hasLogo ? "bild" : "'' AS bild") . ","
				. ($hasPts ? " sa_punkte" : " 0 AS sa_punkte") . ","
				. ($hasGoals ? " sa_tore" : " 0 AS sa_tore") . ","
				. ($hasAgainst ? " sa_gegentore" : " 0 AS sa_gegentore") . ","
				. ($hasWins ? " sa_siege" : " 0 AS sa_siege") . "
				FROM verein
				WHERE 1=1" . $natClubSql . "
				ORDER BY name ASC";
			$res2 = @$db->connection->query($sql2);
			if ($res2) {
				while ($r = $res2->fetch_assoc()) {
					$out[] = array(
						'id' => (int) ($r['id'] ?? 0),
						'name' => (string) ($r['name'] ?? ''),
						'logo' => (string) ($r['bild'] ?? ''),
						'points' => (int) ($r['sa_punkte'] ?? 0),
						'gd' => ((int) ($r['sa_tore'] ?? 0)) - ((int) ($r['sa_gegentore'] ?? 0)),
						'wins' => (int) ($r['sa_siege'] ?? 0)
					);
				}
				$res2->free();
			}
		}
		// Teams from scheduled league matches (robust if verein.liga_id is wrong but spiel rows exist).
		if (!count($out) && (int) $seasonId > 0 && (int) $ligaId > 0) {
			$natJoin = ($hasNational ? " AND (v.nationalteam IS NULL OR v.nationalteam = '0' OR v.nationalteam = 0)" : '');
			$sql3 = "SELECT v.id, v.name, " . ($hasLogo ? "v.bild" : "'' AS bild") . ","
				. ($hasPts ? " v.sa_punkte" : " 0 AS sa_punkte") . ","
				. ($hasGoals ? " v.sa_tore" : " 0 AS sa_tore") . ","
				. ($hasAgainst ? " v.sa_gegentore" : " 0 AS sa_gegentore") . ","
				. ($hasWins ? " v.sa_siege" : " 0 AS sa_siege") . "
				FROM verein v
				INNER JOIN (
					SELECT home_verein AS tid FROM spiel
					WHERE saison_id = " . (int) $seasonId . " AND liga_id = " . (int) $ligaId . " AND spieltyp = 'Ligaspiel'
					UNION
					SELECT gast_verein AS tid FROM spiel
					WHERE saison_id = " . (int) $seasonId . " AND liga_id = " . (int) $ligaId . " AND spieltyp = 'Ligaspiel'
				) t ON t.tid = v.id
				WHERE v.id > 0" . $natJoin . "
				ORDER BY v.name ASC";
			$res3 = @$db->connection->query($sql3);
			if ($res3) {
				if (is_array($diag)) {
					$diag['teams_from_schedule'] = 1;
				}
				while ($r = $res3->fetch_assoc()) {
					$out[] = array(
						'id' => (int) ($r['id'] ?? 0),
						'name' => (string) ($r['name'] ?? ''),
						'logo' => (string) ($r['bild'] ?? ''),
						'points' => (int) ($r['sa_punkte'] ?? 0),
						'gd' => ((int) ($r['sa_tore'] ?? 0)) - ((int) ($r['sa_gegentore'] ?? 0)),
						'wins' => (int) ($r['sa_siege'] ?? 0)
					);
				}
				$res3->free();
			}
		}
		return $out;
	}

	private static function hasVereinColumn(DbConnection $db, $columnName) {
		$columnName = trim((string) $columnName);
		if ($columnName === '') return false;
		$r = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE '" . $db->connection->real_escape_string($columnName) . "'");
		if (!$r) return false;
		$ok = ($r->num_rows > 0);
		$r->free();
		return $ok;
	}

	private static function hasSpielerColumn(DbConnection $db, $columnName) {
		$columnName = trim((string) $columnName);
		if ($columnName === '') return false;
		$r = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE '" . $db->connection->real_escape_string($columnName) . "'");
		if (!$r) return false;
		$ok = ($r->num_rows > 0);
		$r->free();
		return $ok;
	}

	/**
	 * @param string $table bare table name (letters, digits, underscore)
	 */
	private static function hasTableColumn(DbConnection $db, $table, $columnName) {
		$table = (string) $table;
		$columnName = trim((string) $columnName);
		if ($columnName === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
			return false;
		}
		$r = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($columnName) . "'");
		if (!$r) return false;
		$ok = ($r->num_rows > 0);
		$r->free();
		return $ok;
	}

	/** Strength expression for ORDER BY (standard install: w_staerke only; legacy may have staerke). */
	private static function spielerStrengthSelectExpr(DbConnection $db) {
		$hasW = self::hasSpielerColumn($db, 'w_staerke');
		$hasS = self::hasSpielerColumn($db, 'staerke');
		if ($hasW && $hasS) {
			return 'COALESCE(P.w_staerke, P.staerke, 0) AS st';
		}
		if ($hasW) {
			return 'COALESCE(P.w_staerke, 0) AS st';
		}
		if ($hasS) {
			return 'COALESCE(P.staerke, 0) AS st';
		}
		return '0 AS st';
	}

	private static function hasDbTable(DbConnection $db, $tableName) {
		$tableName = trim((string) $tableName);
		if ($tableName === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $tableName)) {
			return false;
		}
		$r = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($tableName) . "'");
		if (!$r) {
			return false;
		}
		$ok = ($r->num_rows > 0);
		$r->free();
		return $ok;
	}

	/** @var bool|null */
	private static $_hasTransferTable = null;

	private static function hasTransferLogTable(DbConnection $db) {
		if (self::$_hasTransferTable !== null) {
			return self::$_hasTransferTable;
		}
		$r = @$db->connection->query("SHOW TABLES LIKE 'transfer'");
		if (!$r) {
			self::$_hasTransferTable = false;
			return false;
		}
		$ok = ($r->num_rows > 0);
		$r->free();
		self::$_hasTransferTable = $ok;
		return $ok;
	}

	private static function hasTransferColumn(DbConnection $db, $columnName) {
		$columnName = trim((string) $columnName);
		if ($columnName === '' || !self::hasTransferLogTable($db)) {
			return false;
		}
		$r = @$db->connection->query("SHOW COLUMNS FROM `transfer` LIKE '" . $db->connection->real_escape_string($columnName) . "'");
		if (!$r) {
			return false;
		}
		$ok = ($r->num_rows > 0);
		$r->free();
		return $ok;
	}

	private static function getTransferImpactByTeam(DbConnection $db, $seasonId, $ligaId) {
		$impact = array();
		if (!self::hasTransferLogTable($db)) {
			return $impact;
		}
		$hasSeasonCol = self::hasTransferColumn($db, 'saison_id');
		$sql = "SELECT buyer_club_id AS tid, SUM(COALESCE(directtransfer_amount,0)) AS total
			FROM transfer
			WHERE buyer_club_id IN (SELECT id FROM verein WHERE liga_id = " . (int) $ligaId . ")";
		if ($hasSeasonCol) {
			$sql .= " AND saison_id = " . (int) $seasonId;
		}
		$sql .= " GROUP BY buyer_club_id";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$impact[(int) ($row['tid'] ?? 0)] = (int) ($row['total'] ?? 0);
			}
			$res->free();
		}
		return $impact;
	}

	private static function buildSeasonPreviewIssuePayload(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, array $settings) {
		$leagueName = self::getLeagueName($websoccer, $db, $ligaId);
		$teams = self::getLeagueTeamsSnapshot($db, $ligaId, $seasonId);
		if (count($teams) < 2) { return null; }
		$transfers = self::getTransferImpactByTeam($db, $seasonId, $ligaId);
		foreach ($teams as &$t) {
			$tr = isset($transfers[$t['id']]) ? (int) $transfers[$t['id']] : 0;
			$noise = mt_rand(-12, 12);
			$t['projection'] = ((int) $t['points'] * 3) + ((int) $t['wins'] * 2) + ((int) $t['gd']) + (int) floor($tr / 1000000) + $noise;
			$t['transfer_amount'] = $tr;
		}
		unset($t);
		usort($teams, function($a, $b) {
			$pa = (int) ($a['projection'] ?? 0);
			$pb = (int) ($b['projection'] ?? 0);
			if ($pa === $pb) {
				return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
			}
			return ($pa > $pb) ? -1 : 1;
		});
		$top = array_slice($teams, 0, min(5, count($teams)));
		$bottom = array_slice($teams, max(0, count($teams) - min(4, count($teams))));
		$surprise = isset($teams[min(count($teams) - 1, 4)]) ? $teams[min(count($teams) - 1, 4)] : $teams[0];
		$risk = isset($teams[count($teams) - 1]) ? $teams[count($teams) - 1] : $teams[0];
		$focusPlayer = self::pickLeagueTopPlayerName($db, $ligaId);
		$transferStory = self::pickTopTransferStory($db, $seasonId, $ligaId);
		$coachClub = isset($bottom[0]['name']) ? (string) $bottom[0]['name'] : (string) $risk['name'];
		$storyline1 = (count($top) >= 2) ? ($top[0]['name'] . ' vs ' . $top[1]['name']) : ((string) $top[0]['name']);
		$storyline2 = implode(', ', array_map(function($row) { return (string) $row['name']; }, $bottom));
		$previewLead = self::fillTemplate(self::pickTextTemplate('season_preview', array(
			'Die neue Saison steht in den Startlöchern – und vieles deutet darauf hin, dass {team1} erneut ganz oben angreifen wird.',
			'Nach einer intensiven Transferphase geht {team2} mit großen Ambitionen in die Saison.',
			'Experten sehen {team3} als Geheimfavoriten – das Team könnte für eine Überraschung sorgen.',
			'Die Kräfteverhältnisse scheinen klar, doch gerade in dieser Liga ist alles möglich.',
			'{team4} hat im Sommer clever nachgerüstet – ein Angriff auf die oberen Plätze ist realistisch.',
			'Die Fans dürfen sich auf eine ausgeglichene Saison freuen, in der mehrere Teams um den Titel kämpfen.',
			'Nach einer enttäuschenden Vorsaison steht {team5} unter Druck, endlich wieder zu liefern.',
			'Die Vorbereitung deutet darauf hin, dass {team6} bereit ist für den nächsten Schritt.',
			'{team7} wird von vielen Experten unterschätzt – genau darin liegt ihre Chance.',
			'Ein spannendes Titelrennen zwischen {team1} und {team2} scheint vorprogrammiert.',
			'Die Liga steht vor einem Umbruch – mehrere Teams haben ihre Kader komplett verändert.',
			'{team8} könnte zum Zünglein an der Waage werden – gegen sie Punkte zu holen wird schwer.',
			'Die Fans hoffen auf eine spektakuläre Saison mit vielen Toren und Emotionen.',
			'Besonders im Mittelfeld der Tabelle wird ein harter Kampf erwartet.',
			'Die Ausgangslage ist offen wie selten zuvor.'
		), $leagueName, $seasonId), self::buildTemplateVars($teams, $top, $bottom, $focusPlayer, $coachClub, $risk));
		$surpriseText = self::fillTemplate(self::pickTextTemplate('surprise', array(
			'{teamX} sorgt aktuell für Furore – so stark hatte sie kaum jemand erwartet.',
			'Die Entwicklung von {teamX} gehört zu den größten Überraschungen der Saison.',
			'Mit mutigem Fußball spielt sich {teamX} in den Fokus der Liga.',
			'{teamX} beweist Woche für Woche, dass sie mehr können als viele dachten.',
			'Die Euphorie rund um {teamX} wächst von Spieltag zu Spieltag.'
		), $leagueName, $seasonId), self::buildTemplateVars($teams, $top, $bottom, $focusPlayer, $coachClub, $risk, $surprise['name'], $risk['name']));
		$disappointText = self::fillTemplate(self::pickTextTemplate('disappoint', array(
			'Ganz anders die Lage bei {teamY} – die Erwartungen werden bislang klar verfehlt.',
			'{teamY} steckt tief in der Krise – die Leistungen bleiben hinter den Ansprüchen zurück.',
			'Für {teamY} läuft bisher wenig zusammen – die Kritik nimmt zu.',
			'Die Saison von {teamY} entwickelt sich zur Enttäuschung.',
			'Der Druck auf {teamY} wächst mit jedem Spieltag.'
		), $leagueName, $seasonId), self::buildTemplateVars($teams, $top, $bottom, $focusPlayer, $coachClub, $risk, $surprise['name'], $risk['name']));
		$playerTrainerText = self::fillTemplate(self::pickTextTemplate('player_trainer', array(
			'{sp1} entwickelt sich zum Schlüsselspieler bei {team1}.',
			'Mit konstant starken Leistungen überzeugt {sp2} auf ganzer Linie.',
			'{sp3} steht aktuell besonders im Fokus – seine Formkurve zeigt nach oben.',
			'Die Entwicklung von {sp4} gehört zu den spannendsten Geschichten der Saison.',
			'{sp5} beweist Woche für Woche seine Klasse.',
			'Für {trainer1} wird die Luft dünner – die Ergebnisse bleiben aus.',
			'{trainer2} hat sein Team stabilisiert und sorgt für neue Hoffnung.',
			'Die Arbeit von {trainer3} trägt Früchte – das Team wirkt deutlich verbessert.',
			'Nach schwachem Start steht {trainer4} zunehmend unter Druck.',
			'{trainer5} hat es geschafft, eine echte Einheit zu formen.'
		), $leagueName, $seasonId), self::buildTemplateVars($teams, $top, $bottom, $focusPlayer, $coachClub, $risk));
		$storylineText = self::fillTemplate(self::pickTextTemplate('storyline', array(
			'Das Titelrennen zwischen {team1} und {team2} spitzt sich weiter zu.',
			'Im Tabellenkeller kämpfen gleich mehrere Teams ums Überleben.',
			'Die Liga erlebt einen spannenden Umbruch – viele neue Gesichter prägen das Bild.',
			'Der Kampf um die internationalen Plätze wird immer intensiver.',
			'{team3} und {team4} liefern sich ein packendes Duell um die Top 4.',
			'Vier Teams kämpfen aktuell um den Klassenerhalt – Spannung garantiert.',
			'Die Dominanz von {team1} könnte diese Saison ernsthaft gebrochen werden.',
			'Ein Generationenwechsel bei {team2} sorgt für frischen Wind.',
			'Die Liga entwickelt sich zunehmend zu einer der spannendsten Europas.',
			'Die Abstände in der Tabelle werden immer kleiner.',
			'{team5} steckt mitten in einer Ergebniskrise.',
			'Eine Siegesserie hat {team6} plötzlich nach oben katapultiert.',
			'Der Kampf um Platz 1 ist so eng wie selten zuvor.',
			'Die Liga wird aktuell von überraschenden Ergebnissen geprägt.',
			'Mehrere Trainerwechsel sorgen für Unruhe im Wettbewerb.'
		), $leagueName, $seasonId), self::buildTemplateVars($teams, $top, $bottom, $focusPlayer, $coachClub, $risk));
		$megaText = $previewLead . "\n\n🧨 " . $storylineText . "\n\n⭐ " . $playerTrainerText;
		$articles = array(
			array(
				'category' => 'season_preview',
				'title' => '🏆 Saisonvorschau ' . $leagueName,
				'body' => $previewLead . "\n\n"
					. "Die neue Saison steht vor der Tür – und sie verspricht Spannung pur.\n\n"
					. "📈 Tabellenprognose (Top):\n" . self::formatNumberedTeams($top, 1) . "\n\n"
					. "⚠️ Abstiegskandidaten:\n" . self::formatNumberedTeams($bottom, max(1, count($teams) - count($bottom) + 1))
			),
			array(
				'category' => 'season_storylines',
				'title' => '🔥 Storylines zum Saisonstart',
				'body' => "🔍 Überraschungskandidat: " . (string) $surprise['name'] . "\n"
					. $surpriseText . "\n\n"
					. "⚠️ Enttäuschungskandidat: " . (string) $risk['name'] . "\n"
					. $disappointText . "\n\n"
					. "🎯 Spieler im Fokus: " . $focusPlayer . "\n"
					. $playerTrainerText . "\n\n"
					. "🔥 Trainer unter Druck: " . $coachClub . "\n"
					. "Ein schwacher Start könnte bereits Konsequenzen haben.\n\n"
					. "💸 Transfer-Analyse:\n" . $transferStory . "\n\n"
					. "🧨 Mögliche Storylines:\n"
					. "- Titelrennen: " . $storyline1 . "\n"
					. "- Abstiegskampf: " . (strlen($storyline2) ? $storyline2 : (string) $risk['name']) . "\n"
					. "- Umbruch bei " . (string) $risk['name'] . "\n\n"
					. "🗞️ Dynamische Zeile: " . $storylineText
			),
			array(
				'category' => 'season_mega',
				'title' => '💥 Mega-Artikel: Vorschau + Storyline + Spieler',
				'body' => $megaText
			)
		);
		return array(
			'title' => 'Saisonvorschau ' . $leagueName . ' ' . (int) $seasonId,
			'input' => array('kind' => 'season_preview', 'liga' => $leagueName, 'saison_id' => (int) $seasonId),
			'articles' => $articles
		);
	}

	private static function pickLeagueTopPlayerName(DbConnection $db, $ligaId) {
		$stSel = self::spielerStrengthSelectExpr($db);
		$teamFilter = self::hasSpielerColumn($db, 'team_type')
			? " AND COALESCE(P.team_type, 'first') = 'first'"
			: '';
		$statusFilter = self::hasSpielerColumn($db, 'status') ? " AND P.status = '1'" : '';
		$sql = "SELECT P.vorname, P.nachname, P.kunstname, " . $stSel . "
			FROM spieler P
			INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . (int) $ligaId . $statusFilter . $teamFilter . "
			ORDER BY st DESC, P.id ASC LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) { return 'Top-Spieler der Liga'; }
		$pseudo = trim((string) ($row['kunstname'] ?? ''));
		if ($pseudo !== '') { return $pseudo; }
		return trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	}

	private static function pickTopTransferStory(DbConnection $db, $seasonId, $ligaId) {
		if (!self::hasTransferLogTable($db)) {
			return 'Der Transfermarkt blieb ruhig, kleinere Kaderanpassungen könnten dennoch entscheidend werden.';
		}
		$hasSeasonCol = self::hasTransferColumn($db, 'saison_id');
		$sql = "SELECT T.directtransfer_amount,
				COALESCE(NULLIF(TRIM(P.kunstname),''), TRIM(CONCAT(COALESCE(P.vorname,''),' ',COALESCE(P.nachname,'')))) AS player_name,
				B.name AS buyer_name
			FROM transfer T
			LEFT JOIN spieler P ON P.id = T.spieler_id
			LEFT JOIN verein B ON B.id = T.buyer_club_id
			WHERE B.liga_id = " . (int) $ligaId;
		if ($hasSeasonCol) {
			$sql .= " AND T.saison_id = " . (int) $seasonId;
		}
		$sql .= "
			ORDER BY COALESCE(T.directtransfer_amount,0) DESC, T.id DESC LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) {
			return 'Der Transfermarkt blieb ruhig, kleinere Kaderanpassungen könnten dennoch entscheidend werden.';
		}
		$player = trim((string) ($row['player_name'] ?? ''));
		$buyer = trim((string) ($row['buyer_name'] ?? ''));
		$fee = (int) ($row['directtransfer_amount'] ?? 0);
		$feeText = $fee > 0 ? number_format($fee, 0, ',', ' ') . ' ' . (string) getConfig('game_currency') : 'ablösefrei';
		return 'Der Wechsel von ' . ($player !== '' ? $player : 'einem Schlüsselspieler') . ' zu ' . ($buyer !== '' ? $buyer : 'einem Topklub') . ' (' . $feeText . ') könnte das Kräfteverhältnis spürbar verändern.';
	}

	private static function formatNumberedTeams(array $teams, $startAt) {
		$lines = array();
		$idx = max(1, (int) $startAt);
		foreach ($teams as $t) {
			$lines[] = $idx . '. ' . (string) ($t['name'] ?? 'Team');
			$idx++;
		}
		return implode("\n", $lines);
	}

	private static function pickTextTemplate($groupKey, array $templates, $leagueName, $seasonId) {
		if (!count($templates)) { return ''; }
		$seed = (string) $groupKey . '|' . (string) $leagueName . '|' . (int) $seasonId;
		$hash = function_exists('crc32') ? (int) crc32($seed) : mt_rand();
		$idx = abs($hash) % count($templates);
		return (string) $templates[$idx];
	}

	private static function fillTemplate($template, array $vars) {
		$template = (string) $template;
		if ($template === '') { return ''; }
		foreach ($vars as $k => $v) {
			$template = str_replace('{' . (string) $k . '}', (string) $v, $template);
		}
		return $template;
	}

	private static function buildTemplateVars(array $teams, array $top, array $bottom, $focusPlayer, $coachClub, array $riskRow, $teamX = '', $teamY = '') {
		$t = function($idx, $fallback = 'Team') use ($teams) {
			return isset($teams[$idx]['name']) ? (string) $teams[$idx]['name'] : (string) $fallback;
		};
		$team1 = isset($top[0]['name']) ? (string) $top[0]['name'] : $t(0);
		$team2 = isset($top[1]['name']) ? (string) $top[1]['name'] : $t(1, $team1);
		$team3 = isset($top[2]['name']) ? (string) $top[2]['name'] : $t(2, $team2);
		$team4 = isset($top[3]['name']) ? (string) $top[3]['name'] : $t(3, $team3);
		$team5 = isset($bottom[0]['name']) ? (string) $bottom[0]['name'] : (string) ($riskRow['name'] ?? $team4);
		$team6 = isset($bottom[1]['name']) ? (string) $bottom[1]['name'] : $team5;
		$team7 = isset($teams[6]['name']) ? (string) $teams[6]['name'] : $team6;
		$team8 = isset($teams[7]['name']) ? (string) $teams[7]['name'] : $team7;
		$sp = trim((string) $focusPlayer);
		if ($sp === '') { $sp = 'Top-Spieler'; }
		return array(
			'team1' => $team1, 'team2' => $team2, 'team3' => $team3, 'team4' => $team4,
			'team5' => $team5, 'team6' => $team6, 'team7' => $team7, 'team8' => $team8,
			'teamX' => ($teamX !== '' ? (string) $teamX : $team4),
			'teamY' => ($teamY !== '' ? (string) $teamY : $team5),
			'sp1' => $sp, 'sp2' => $sp, 'sp3' => $sp, 'sp4' => $sp, 'sp5' => $sp,
			'trainer1' => (string) $coachClub, 'trainer2' => (string) $team2, 'trainer3' => (string) $team3,
			'trainer4' => (string) $team4, 'trainer5' => (string) $team1
		);
	}

	private static function pickFromPool(array $pool, $seed) {
		if (!count($pool)) { return ''; }
		$idx = abs((int) crc32((string) $seed)) % count($pool);
		return (string) $pool[$idx];
	}

	private static function getLeaguePulseThemeLabel($theme) {
		$labels = array(
			'matchday' => 'Spieltag-Zusammenfassung',
			'title' => 'Titelkampf',
			'crisis' => 'Krise',
			'surprise' => 'Überraschungsteam',
			'coach' => 'Trainer unter Druck',
			'transfer' => 'Transfergerüchte',
			'focus' => 'Spieler im Fokus',
			'mood' => 'Liga-Stimmung',
			'tactics' => 'Taktik-Trend',
			'development' => 'Liga-Entwicklung'
		);
		return isset($labels[$theme]) ? (string) $labels[$theme] : 'Liga-Update';
	}

	private static function pickTacticTrend($ligaId, $seasonId, $matchday) {
		$list = array('4-2-3-1', '4-3-3', '3-4-2-1', '4-4-2', '3-5-2', 'hohes Pressing', 'Ballbesitzfokus', 'schnelles Umschalten');
		$idx = abs((int) crc32((string) $ligaId . '|' . (string) $seasonId . '|' . (string) $matchday . '|taktik')) % count($list);
		return $list[$idx];
	}

	private static function getLeaguePulseThemePools() {
		return array(
			'matchday' => array(
				'intro' => array(
					'Der {spieltag}. Spieltag hatte es in sich.',
					'Spannung pur am {spieltag}. Spieltag.',
					'Ein intensiver Spieltag liegt hinter der Liga.',
					'Der Spieltag bot alles, was Fußballfans lieben.',
					'Mit vielen Wendungen ging ein packender Spieltag zu Ende.'
				),
				'main' => array(
					'{verein1} setzte sich mit {ergebnis} gegen {verein2} durch.',
					'{verein1} gewann knapp gegen {verein2}.',
					'{verein1} zeigte sich effektiv vor dem Tor und besiegte {verein2}.',
					'{verein1} holte gegen {verein2} einen wichtigen Sieg.',
					'{verein1} sicherte sich gegen {verein2} drei Punkte.'
				),
				'extra' => array(
					'Besonders {sp1} überzeugte mit einer starken Leistung.',
					'Die Tabelle rückt dadurch enger zusammen.',
					'{verein3} ließ gleichzeitig wichtige Punkte liegen.',
					'Viele enge Duelle sorgten für Diskussionen.',
					'Die Dynamik im Tabellenmittelfeld nimmt weiter zu.'
				),
				'outro' => array(
					'Die nächsten Spiele werden entscheidend.',
					'Die Liga bleibt damit hochspannend.',
					'Die Ausgangslage bleibt offen.',
					'Die Fans dürfen sich auf weitere Highlights freuen.',
					'Im Rennen um die Plätze zählt nun jedes Detail.'
				)
			),
			'title' => array(
				'intro' => array('Das Titelrennen bleibt spannend.', 'Der Kampf um die Spitze spitzt sich weiter zu.', 'Keine Entscheidung in Sicht an der Tabellenspitze.', 'Die Liga erlebt einen packenden Titelkampf.', 'An der Spitze bleibt alles offen.'),
				'main' => array('{verein1} und {verein2} liefern sich ein Duell auf Augenhöhe.', '{verein1} bleibt knapp vor {verein2}.', 'Zwischen {verein1} und {verein2} liegen nur {punkte} Punkte.', '{verein1} und {verein2} schenken sich nichts.', '{verein1} und {verein2} prägen das Titelrennen.'),
				'extra' => array('Jeder Fehler kann jetzt entscheidend sein.', 'Die Formkurve beider Teams bleibt stabil.', 'Das direkte Duell wirft bereits seine Schatten voraus.', 'Auch das Torverhältnis könnte noch eine Rolle spielen.', 'Der Druck steigt von Woche zu Woche.'),
				'outro' => array('Die kommenden Wochen versprechen Hochspannung.', 'Der Titelkampf ist offen wie lange nicht.', 'Die Liga steht vor einem heißen Endspurt.', 'Die Fans können sich auf ein Finale mit Drama freuen.', 'Die Spitze bleibt unter Strom.')
			),
			'crisis' => array(
				'intro' => array('{verein1} steckt in einer schwierigen Phase.', 'Bei {verein1} bleibt die Lage angespannt.', 'Die Krise bei {verein1} verschärft sich.', '{verein1} findet aktuell keinen Rhythmus.', '{verein1} läuft den Erwartungen hinterher.'),
				'main' => array('Die Ergebnisse bleiben aus.', 'Die Mannschaft wirkt verunsichert.', 'Klare Abläufe sind derzeit kaum zu erkennen.', 'Offensiv fehlen die entscheidenden Impulse.', 'Defensiv leistet sich das Team zu viele Fehler.'),
				'extra' => array('Auch {sp1} kann aktuell kaum Akzente setzen.', 'Trainer {ma1} gerät zunehmend unter Druck.', 'Im Umfeld wachsen die Zweifel am aktuellen Kurs.', 'Die Fans verlieren langsam die Geduld.', 'Intern wird über Veränderungen diskutiert.'),
				'outro' => array('Die nächsten Spiele sind richtungsweisend.', 'Ohne Trendwende drohen harte Wochen.', 'Jetzt braucht das Team schnell ein Erfolgserlebnis.', 'Die Lage bleibt vorerst kritisch.', 'Die kommenden Duelle könnten über viel entscheiden.')
			),
			'surprise' => array(
				'intro' => array('{verein1} überrascht derzeit die gesamte Liga.', '{verein1} sorgt weiterhin für Aufsehen.', 'Kaum jemand hatte {verein1} so stark erwartet.', '{verein1} spielt eine bemerkenswerte Saisonphase.', 'Der Lauf von {verein1} geht weiter.'),
				'main' => array('Mit konstant starken Leistungen sammelt das Team wichtige Punkte.', 'Die Mannschaft präsentiert sich reif und stabil.', 'Mutiger Fußball bringt dem Team immer mehr Anerkennung.', 'Das Team überzeugt mit klarem Plan.', 'Der Auftritt wirkt Woche für Woche gefestigter.'),
				'extra' => array('Vor allem {sp1} entwickelt sich zum Schlüsselspieler.', 'Trainer {ma1} hat die richtige Mischung gefunden.', 'Die Balance zwischen Defensive und Offensive stimmt.', 'Das Selbstvertrauen ist in jeder Aktion sichtbar.', 'Auch in engen Phasen bleibt das Team ruhig.'),
				'outro' => array('Diese Entwicklung könnte lange tragen.', 'Die Liga muss {verein1} inzwischen ernst nehmen.', 'Die Euphorie im Umfeld wächst weiter.', 'Der nächste Härtetest wartet bereits.', 'Die Überraschung ist längst kein Zufall mehr.')
			),
			'coach' => array(
				'intro' => array('Die Situation für {ma1} wird zunehmend kritisch.', 'Intern wächst der Druck auf den Trainer von {verein1}.', 'Bei {verein1} steht der Trainer im Fokus.', 'Die Diskussion um {ma1} nimmt Fahrt auf.', 'Die Geduld mit {ma1} wird kleiner.'),
				'main' => array('Eine Niederlage könnte bereits das Aus bedeuten.', 'Die Mannschaft wirkt nicht gefestigt.', 'Die Ergebnisse bleiben hinter den Erwartungen zurück.', 'Der gewünschte Fortschritt ist bisher kaum sichtbar.', 'Die Linie des Teams wird immer öfter hinterfragt.'),
				'extra' => array('Auch die Körpersprache der Mannschaft wirkt unsicher.', 'Im Umfeld werden bereits Nachfolger gehandelt.', 'Die nächsten Partien gelten als Bewährungsprobe.', 'Die Führungsetage erwartet eine sofortige Reaktion.', 'Die Fans fordern klare Antworten.'),
				'outro' => array('Die kommenden Spiele entscheiden über den Kurs.', 'Für {ma1} zählen jetzt nur Resultate.', 'Die Lage bleibt angespannt.', 'Eine schnelle Trendwende ist Pflicht.', 'Jetzt braucht es ein klares Zeichen.')
			),
			'transfer' => array(
				'intro' => array('Die Gerüchteküche läuft auf Hochtouren.', 'Transferthemen dominieren aktuell die Schlagzeilen.', 'Rund um mögliche Wechsel nimmt die Dynamik zu.', 'Hinter den Kulissen wird intensiv verhandelt.', 'Der Transfermarkt sorgt für neue Spekulationen.'),
				'main' => array('{sp1} wird mit einem Wechsel zu {verein2} in Verbindung gebracht.', 'Ein möglicher Transfer von {sp1} könnte die Liga verändern.', 'Insider berichten von ersten Gesprächen rund um {sp1}.', 'Mehrere Klubs beobachten die Situation um {sp1}.', '{verein2} soll {sp1} auf der Liste haben.'),
				'extra' => array('Noch gibt es keine offizielle Bestätigung.', 'Die beteiligten Vereine halten sich bislang bedeckt.', 'Im Umfeld werden unterschiedliche Szenarien diskutiert.', 'Ein Abschluss in den nächsten Tagen gilt als möglich.', 'Die Ablösefrage bleibt der Knackpunkt.'),
				'outro' => array('Bis zur Entscheidung bleibt viel offen.', 'Die nächsten Tage könnten Bewegung bringen.', 'Ein Transfer hätte deutliche Auswirkungen auf das Kräfteverhältnis.', 'Die Liga beobachtet die Entwicklung genau.', 'Das Thema dürfte weiter für Schlagzeilen sorgen.')
			),
			'focus' => array(
				'intro' => array('{sp1} überzeugt derzeit auf ganzer Linie.', '{sp1} rückt immer stärker ins Rampenlicht.', '{sp1} prägt die aktuelle Phase seines Teams.', 'Der Fokus liegt aktuell klar auf {sp1}.', '{sp1} spielt sich in den Vordergrund.'),
				'main' => array('Mit konstanten Leistungen liefert er Woche für Woche ab.', 'Seine Formkurve zeigt deutlich nach oben.', 'Im letzten Drittel setzt er immer wieder den Unterschied.', 'Er gibt seinem Team Struktur und Tempo.', 'Seine Präsenz auf dem Platz ist aktuell herausragend.'),
				'extra' => array('Trainer {ma1} baut zunehmend auf ihn.', 'Viele sehen in ihm den Schlüsselspieler.', 'Auch in engen Spielen übernimmt er Verantwortung.', 'Seine Entwicklung ist eine der spannendsten der Liga.', 'Er bleibt aktuell ein zentraler Faktor im Offensivspiel.'),
				'outro' => array('Bleibt er stabil, ist noch mehr möglich.', 'Die Erwartungen an ihn steigen weiter.', 'Sein Einfluss könnte im Saisonverlauf noch wachsen.', 'Die Konkurrenz hat ihn längst auf dem Zettel.', 'Die nächsten Wochen werden zeigen, wie konstant er bleibt.')
			),
			'mood' => array(
				'intro' => array('Die Stimmung in der Liga ist angespannt.', 'Rund um die Liga wird intensiv diskutiert.', 'Die aktuelle Lage sorgt für viel Gesprächsstoff.', 'In vielen Fanlagern wächst die Unruhe.', 'Die öffentliche Debatte wird hitziger.'),
				'main' => array('Fans diskutieren besonders über {verein1}.', 'Auch Experten zeigen sich kritisch gegenüber den jüngsten Entwicklungen.', 'Mehrere Entscheidungen der letzten Wochen werden hinterfragt.', 'Die sportliche Lage sorgt für geteilte Meinungen.', 'Die Erwartungshaltung steigt in vielen Vereinen.'),
				'extra' => array('In den sozialen Kanälen nimmt die Debatte weiter Fahrt auf.', 'Besonders rund um {sp1} wird viel analysiert.', 'Die Vereine bemühen sich um Ruhe nach außen.', 'Hinter den Kulissen laufen viele Gespräche.', 'Die Nervosität ist bei mehreren Teams spürbar.'),
				'outro' => array('Die nächsten Spieltage könnten die Lage beruhigen.', 'Die Liga bleibt damit emotional aufgeladen.', 'Eine klare sportliche Antwort ist nun gefragt.', 'Die Dynamik bleibt vorerst unruhig.', 'Die Entwicklung bleibt spannend zu beobachten.')
			),
			'tactics' => array(
				'intro' => array('Taktisch ist in der Liga ein klarer Trend erkennbar.', 'Immer mehr Teams setzen auf {taktik}.', 'Die Liga verändert sich spürbar im taktischen Bereich.', 'Auf vielen Plätzen ähnelt sich das strategische Bild.', 'Die Trainer passen ihre Systeme sichtbar an.'),
				'main' => array('Trainer {ma1} gilt dabei als einer der Vorreiter.', 'Die Entwicklung ist in vielen Partien deutlich zu sehen.', 'Andere Teams ziehen zunehmend nach.', 'Auch Topklubs reagieren auf den neuen Trend.', 'Die Umsetzung wird von Spieltag zu Spieltag präziser.'),
				'extra' => array('Vor allem im Umschaltspiel zeigt sich der Effekt.', 'Die Pressinghöhe hat sich bei mehreren Teams verändert.', 'Die Passmuster im Aufbau wirken strukturierter.', 'Viele Duelle werden dadurch taktisch noch anspruchsvoller.', 'Die Balance zwischen Risiko und Kontrolle bleibt zentral.'),
				'outro' => array('Der Trend dürfte die Liga weiter prägen.', 'In den kommenden Wochen werden weitere Anpassungen erwartet.', 'Der taktische Wettbewerb wird damit noch intensiver.', 'Die Entwicklung bleibt ein spannender Faktor der Saison.', 'Die Trainerduelle gewinnen weiter an Bedeutung.')
			),
			'development' => array(
				'intro' => array('Die Liga entwickelt sich zunehmend ausgeglichen.', 'Im Gesamtbild verändert sich die Liga spürbar.', 'Die Dynamik im Wettbewerb nimmt weiter zu.', 'Neue Kräfteverhältnisse entstehen.', 'Der Wettbewerb wird in der Breite stärker.'),
				'main' => array('Neue Teams rücken in den Fokus.', 'Traditionsclubs geraten stärker unter Druck.', 'Mehrere Vereine arbeiten erfolgreich an ihrem Umbruch.', 'Die Unterschiede zwischen oben und unten werden kleiner.', 'Immer mehr Teams punkten konstant auf gutem Niveau.'),
				'extra' => array('Trainer wie {ma1} prägen diese Entwicklung sichtbar.', 'Auch junge Spieler wie {sp1} geben neue Impulse.', 'Das Umfeld reagiert mit wachsendem Interesse.', 'Die Tabellenregionen bleiben eng beieinander.', 'Viele Klubs setzen inzwischen auf langfristige Konzepte.'),
				'outro' => array('Die Liga gewinnt dadurch weiter an Spannung.', 'Diese Entwicklung dürfte den Saisonverlauf prägen.', 'Für die Fans bedeutet das viele offene Rennen.', 'Die nächsten Spieltage werden den Trend bestätigen oder bremsen.', 'Die Richtung ist klar: mehr Konkurrenz, mehr Intensität.')
			)
		);
	}

	private static function buildSeasonReviewIssuePayload(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday, array $settings) {
		$leagueName = self::getLeagueName($websoccer, $db, $ligaId);
		$table = self::getLeagueTeamsSnapshot($db, $ligaId, $seasonId);
		if (count($table) < 2) { return null; }
		usort($table, function($a, $b) {
			$pa = (int) ($a['points'] ?? 0);
			$pb = (int) ($b['points'] ?? 0);
			if ($pa !== $pb) { return ($pa > $pb) ? -1 : 1; }
			$da = (int) ($a['gd'] ?? 0);
			$dbd = (int) ($b['gd'] ?? 0);
			if ($da !== $dbd) { return ($da > $dbd) ? -1 : 1; }
			return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
		});
		$champion = $table[0];
		$surprise = isset($table[min(4, count($table) - 1)]) ? $table[min(4, count($table) - 1)] : $champion;
		$disappoint = $table[count($table) - 1];
		$topScorer = self::pickSeasonTopPlayerByStat($db, $seasonId, $ligaId, 'goals');
		$topAssist = self::pickSeasonTopPlayerByStat($db, $seasonId, $ligaId, 'assists');
		$poty = $topScorer !== '' ? $topScorer : self::pickLeagueTopPlayerName($db, $ligaId);
		$line = self::pickSeasonHighlightLine($db, $seasonId, $ligaId);
		$xi = self::computeSeasonElevenAndPersist($db, $seasonId, $ligaId);
		$reviewText = self::fillTemplate(self::pickTextTemplate('season_review', array(
			'{team1} krönt sich nach einer starken Saison verdient zum Meister.',
			'Mit beeindruckender Konstanz sichert sich {team1} den Titel.',
			'Die Saison wird vor allem wegen des packenden Titelrennens in Erinnerung bleiben.',
			'{teamX} ist die Überraschung der Saison.',
			'Mit mutigem Fußball hat {teamX} alle Erwartungen übertroffen.',
			'Für {teamY} endet die Saison enttäuschend.',
			'Die Erwartungen an {teamY} wurden klar verfehlt.',
			'Die Saison von {teamY} wirft viele Fragen auf.',
			'{sp1} wird als Spieler der Saison ausgezeichnet.',
			'Mit seinen Leistungen hat {sp2} die Liga geprägt.',
			'{sp3} sichert sich die Torjägerkrone.',
			'Die Saison bot zahlreiche Highlights und unvergessliche Momente.',
			'Vor allem der Abstiegskampf entwickelte sich zu einem echten Krimi.',
			'Diese Saison wird vielen Fans lange in Erinnerung bleiben.',
			'Ein Jahr voller Emotionen geht zu Ende.'
		), $leagueName, $seasonId), self::buildTemplateVars($table, array_slice($table, 0, 5), array_slice($table, -4), $poty, $disappoint['name'], $disappoint, $surprise['name'], $disappoint['name']));
		$articles = array(
			array(
				'category' => 'season_review',
				'title' => '🏁 Saisonrückblick ' . $leagueName,
				'body' => $reviewText . "\n\n"
					. "Eine Saison voller Emotionen, Überraschungen und Dramen geht zu Ende.\n\n"
					. "🏆 Meister: " . (string) $champion['name'] . "\nMit Konstanz und Qualität setzte sich der Klub verdient durch.\n\n"
					. "🔥 Überraschung der Saison: " . (string) $surprise['name'] . "\n"
					. "❌ Enttäuschung der Saison: " . (string) $disappoint['name']
			),
			array(
				'category' => 'season_awards',
				'title' => '👑 Awards & Storyline-Auflösung',
				'body' => "👑 Spieler der Saison: " . $poty . "\n"
					. "⚽ Torschützenkönig: " . ($topScorer !== '' ? $topScorer : 'n/a') . "\n"
					. "🎯 Vorlagenkönig: " . ($topAssist !== '' ? $topAssist : 'n/a') . "\n\n"
					. "🏆 Elf der Saison: " . (count($xi) ? implode(', ', $xi) : 'wurde ermittelt') . "\n\n"
					. "🧨 Saison-Storyline:\nDer Kampf in Spitze und Tabellenkeller blieb bis zum letzten Spieltag offen.\n\n"
					. "🔥 Highlight/Skandal:\n" . $line
			)
		);
		return array(
			'title' => 'Saisonrückblick ' . $leagueName . ' ' . (int) $seasonId,
			'input' => array('kind' => 'season_review', 'liga' => $leagueName, 'saison_id' => (int) $seasonId, 'matchday' => (int) $matchday),
			'articles' => $articles
		);
	}

	private static function pickSeasonTopPlayerByStat(DbConnection $db, $seasonId, $ligaId, $mode) {
		if (!self::hasDbTable($db, 'spiel_berechnung') || !self::hasTableColumn($db, 'spiel_berechnung', 'tore')) {
			return '';
		}
		$field = 'B.tore';
		if ($mode === 'assists' && self::hasTableColumn($db, 'spiel_berechnung', 'assists')) {
			$field = 'B.assists';
		}
		$sql = "SELECT P.vorname, P.nachname, P.kunstname, SUM(COALESCE(" . $field . ",0)) AS v
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $ligaId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY B.spieler_id
			ORDER BY v DESC, P.nachname ASC
			LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) { return ''; }
		$pseudo = trim((string) ($row['kunstname'] ?? ''));
		if ($pseudo !== '') { return $pseudo; }
		return trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	}

	private static function pickSeasonHighlightLine(DbConnection $db, $seasonId, $ligaId) {
		$sql = "SELECT H.name AS home_name, G.name AS guest_name, M.home_tore, M.gast_tore, ABS(COALESCE(M.home_tore,0)-COALESCE(M.gast_tore,0)) AS diff, (COALESCE(M.home_tore,0)+COALESCE(M.gast_tore,0)) AS goals
			FROM spiel M
			INNER JOIN verein H ON H.id = M.home_verein
			INNER JOIN verein G ON G.id = M.gast_verein
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $ligaId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			ORDER BY goals DESC, diff DESC, M.id DESC LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) {
			return 'Mehrere Wendungen und Trainerwechsel prägten den Saisonverlauf.';
		}
		return 'Der ' . (int) ($row['home_tore'] ?? 0) . ':' . (int) ($row['gast_tore'] ?? 0) . '-Schlagabtausch von ' . (string) ($row['home_name'] ?? 'Team A') . ' gegen ' . (string) ($row['guest_name'] ?? 'Team B') . ' bleibt unvergessen.';
	}

	private static function computeSeasonElevenAndPersist(DbConnection $db, $seasonId, $ligaId) {
		if (!self::hasDbTable($db, 'spiel_berechnung')
			|| !self::hasTableColumn($db, 'spiel_berechnung', 'spieler_id')
			|| !self::hasTableColumn($db, 'spiel_berechnung', 'note')
			|| !self::hasTableColumn($db, 'spiel_berechnung', 'position_main')) {
			return array();
		}
		$hasMin = self::hasTableColumn($db, 'spiel_berechnung', 'minuten_gespielt');
		$minFilter = $hasMin ? 'COALESCE(B.minuten_gespielt,0) > 0 AND ' : '';
		$sql = "SELECT B.spieler_id, B.position_main, AVG(COALESCE(B.note,0)) AS avg_note
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $ligaId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
				AND " . $minFilter . " COALESCE(B.note,0) > 0
			GROUP BY B.spieler_id, B.position_main
			ORDER BY avg_note ASC, B.spieler_id ASC";
		$res = @$db->connection->query($sql);
		$rows = array();
		if ($res) {
			while ($r = $res->fetch_assoc()) { $rows[] = $r; }
			$res->free();
		}
		$used = array();
		$pick = function(array $allowed) use (&$rows, &$used) {
			foreach ($rows as $r) {
				$pid = (int) ($r['spieler_id'] ?? 0);
				$pm = (string) ($r['position_main'] ?? '');
				if ($pid < 1 || isset($used[$pid]) || !in_array($pm, $allowed, true)) { continue; }
				$used[$pid] = true;
				return $pid;
			}
			return 0;
		};
		$slots = array(
			array('T'), array('LV'), array('IV'), array('IV'), array('RV'),
			array('ZM','DM','OM'), array('ZM','DM','OM'), array('ZM','DM','OM'),
			array('LS','LM'), array('MS','LS','RS'), array('RS','RM')
		);
		$ids = array();
		foreach ($slots as $s) {
			$pid = (int) $pick($s);
			if ($pid > 0) { $ids[] = $pid; }
		}
		if (count($ids) > 0 && self::hasDbTable($db, 'teamoftheday')) {
			@$db->connection->query("DELETE FROM teamoftheday WHERE season_id = " . (int) $seasonId . " AND statistic_id = 2");
			foreach ($ids as $pid) {
				@$db->connection->query(
					"INSERT INTO teamoftheday (season_id, matchday, statistic_id, player_id, position_main)
					 VALUES (" . (int) $seasonId . ", -1, 2, " . (int) $pid . ", '')"
				);
			}
		}
		$names = array();
		if (count($ids) > 0) {
			$sqlNames = "SELECT id, vorname, nachname, kunstname FROM spieler WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")";
			$rsn = @$db->connection->query($sqlNames);
			$map = array();
			if ($rsn) {
				while ($n = $rsn->fetch_assoc()) {
					$pseudo = trim((string) ($n['kunstname'] ?? ''));
					$map[(int) ($n['id'] ?? 0)] = ($pseudo !== '') ? $pseudo : trim((string) ($n['vorname'] ?? '') . ' ' . (string) ($n['nachname'] ?? ''));
				}
				$rsn->free();
			}
			foreach ($ids as $pid) {
				if (isset($map[$pid])) { $names[] = $map[$pid]; }
			}
		}
		return $names;
	}

	public static function publishDueDrafts(DbConnection $db) {
		self::ensureSchema($db);
		$now = (int) getNowAsTimestamp();
		@$db->connection->query("UPDATE `" . self::TABLE_ISSUE . "` SET status='published', published_at=" . $now . ", updated_at=" . $now . " WHERE status='draft' AND publish_after_ts > 0 AND publish_after_ts <= " . $now);
	}

	public static function publishIssue(DbConnection $db, $issueId) {
		$now = (int) getNowAsTimestamp();
		$db->queryUpdate(array('status' => 'published', 'published_at' => (string) $now, 'updated_at' => (string) $now), self::TABLE_ISSUE, 'id = %d', (int) $issueId);
	}

	/**
	 * Bewertet einen echten Transfer und bündelt relevante Meldungen im Transfer-Radar.
	 */
	public static function appendTransferArticleToLatestIssue(WebSoccer $websoccer, DbConnection $db, $buyerClubId, $sellerClubId, $playerDisplayName, $amount, $isLoan, $playerId = 0) {
		self::ensureSchema($db);
		$buyerClubId = (int) $buyerClubId;
		$sellerClubId = (int) $sellerClubId;
		if ($buyerClubId < 1 || !class_exists('TeamsDataService')) {
			return;
		}
		$buyer = TeamsDataService::getTeamSummaryById($websoccer, $db, $buyerClubId);
		if (!is_array($buyer)) {
			return;
		}
		$ligaId = (int) (isset($buyer['team_league_id']) ? $buyer['team_league_id'] : 0);
		if ($ligaId < 1) {
			return;
		}
		$settings = self::getSettings($db, $ligaId);
		if ((int) (isset($settings['enabled']) ? $settings['enabled'] : 0) !== 1) {
			return;
		}
		$seller = ($sellerClubId > 0) ? TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerClubId) : null;
		$clubIds = array_values(array_filter(array_unique(array($buyerClubId, $sellerClubId))));
		if (count($clubIds)) {
			$strengthResult = @$db->connection->query('SELECT id, strength FROM verein WHERE id IN (' . implode(',', array_map('intval', $clubIds)) . ')');
			if ($strengthResult) {
				while ($clubRow = $strengthResult->fetch_assoc()) {
					if ((int) $clubRow['id'] === $buyerClubId) { $buyer['team_strength'] = (int) $clubRow['strength']; }
					if (is_array($seller) && (int) $clubRow['id'] === $sellerClubId) { $seller['team_strength'] = (int) $clubRow['strength']; }
				}
				$strengthResult->free();
			}
		}
		$buyerName = isset($buyer['team_name']) ? (string) $buyer['team_name'] : '';
		if ($buyerName === '') {
			return;
		}
		$sellerName = (is_array($seller) && isset($seller['team_name'])) ? (string) $seller['team_name'] : '';
		$name = trim((string) $playerDisplayName);
		if ($name === '') {
			return;
		}
		$player = self::getTransferNewsPlayer($db, (int) $playerId, $name);
		$avgRes = @$db->connection->query("SELECT AVG(COALESCE(P.marktwert,0)) AS avg_mv FROM spieler P INNER JOIN verein V ON V.id=P.verein_id WHERE V.liga_id=" . (int) $ligaId . " AND P.status='1'");
		$avgRow = $avgRes ? $avgRes->fetch_assoc() : null;
		if ($avgRes) { $avgRes->free(); }
		$buyer['_league_avg_market_value'] = $avgRow ? (int) $avgRow['avg_mv'] : 0;
		$score = self::scoreTransferNews($player, $buyer, is_array($seller) ? $seller : array(), (int) $amount, (bool) $isLoan);
		if ($score < 30) {
			return;
		}
		$player['name'] = $name;
		$featureStory = NewsmagazineEditorialService::buildCompletedTransferStory($player, $buyer, is_array($seller) ? $seller : array(), (int) $amount, (bool) $isLoan, $score, 'confirmed|' . (int) $playerId . '|' . $buyerClubId . '|' . (int) getNowAsTimestamp());
		$title = (string) ($featureStory['title'] ?? ('Transfer: ' . $name . ' - ' . $buyerName));
		$body = (string) ($featureStory['body'] ?? ($buyerName . ' bestätigt den Wechsel von ' . $name . '.'));
		$r = $db->querySelect('id', self::TABLE_ISSUE, 'liga_id = %d ORDER BY id DESC', $ligaId, 1);
		$irow = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$irow || (int) (isset($irow['id']) ? $irow['id'] : 0) < 1) {
			return;
		}
		$issueId = (int) $irow['id'];
		$radarEntry = array(
			'player_id' => (int) $playerId,
			'player' => $name,
			'player_picture' => isset($player['picture']) ? (string) $player['picture'] : '',
			'from' => $sellerName,
			'from_logo' => is_array($seller) && isset($seller['team_picture']) ? (string) $seller['team_picture'] : '',
			'to' => $buyerName,
			'to_logo' => isset($buyer['team_picture']) ? (string) $buyer['team_picture'] : '',
			'amount' => (int) $amount,
			'is_loan' => $isLoan ? 1 : 0,
			'score' => $score,
			'tier' => $score >= 85 ? 'topstory' : ($score >= 70 ? 'article' : ($score >= 50 ? 'brief' : 'radar')),
			'created_at' => (int) getNowAsTimestamp()
		);
		self::appendTransferRadarEntry($db, $issueId, $radarEntry);
		if ($score < 70) {
			return;
		}
		$maxSort = 0;
		$resMx = @$db->connection->query('SELECT MAX(sort_order) AS mx FROM `' . self::TABLE_ARTICLE . '` WHERE issue_id = ' . (int) $issueId);
		if ($resMx) {
			$mx = $resMx->fetch_assoc();
			$resMx->free();
			if ($mx && isset($mx['mx']) && $mx['mx'] !== null && $mx['mx'] !== '') {
				$maxSort = (int) $mx['mx'];
			}
		}
		$db->queryInsert(self::articleInsertData($db, array(
			'issue_id' => (string) $issueId,
			'category_key' => 'transfer_feature',
			'title' => substr(trim($title), 0, 255),
			'body' => $body,
			'sort_order' => (string) ($maxSort + 1),
			'source_kind' => 'transfer'
		), $featureStory), self::TABLE_ARTICLE);
	}

	public static function scoreTransferNews(array $player, array $buyer, array $seller, $amount, $isLoan) {
		$fee = max(0, (int) $amount);
		$marketValue = max(0, (int) (isset($player['marktwert']) ? $player['marktwert'] : 0));
		$strength = max(0, (int) (isset($player['w_staerke']) ? $player['w_staerke'] : 0));
		$age = max(0, (int) (isset($player['age']) ? $player['age'] : 0));
		$score = 4;
		if ($fee >= 100000000) { $score += 35; }
		elseif ($fee >= 50000000) { $score += 28; }
		elseif ($fee >= 20000000) { $score += 21; }
		elseif ($fee >= 5000000) { $score += 13; }
		elseif ($fee >= 1000000) { $score += 7; }
		if ($marketValue >= 80000000) { $score += 20; }
		elseif ($marketValue >= 40000000) { $score += 16; }
		elseif ($marketValue >= 20000000) { $score += 12; }
		elseif ($marketValue >= 5000000) { $score += 7; }
		if ($strength >= 85) { $score += 22; }
		elseif ($strength >= 80) { $score += 17; }
		elseif ($strength >= 75) { $score += 12; }
		elseif ($strength >= 70) { $score += 7; }
		if ($age > 0 && $age <= 21 && $strength >= 68) { $score += 9; }
		elseif ($age > 0 && $age <= 23) { $score += 4; }
		$buyerStrength = (int) (isset($buyer['team_strength']) ? $buyer['team_strength'] : (isset($buyer['strength']) ? $buyer['strength'] : 0));
		$sellerStrength = (int) (isset($seller['team_strength']) ? $seller['team_strength'] : (isset($seller['strength']) ? $seller['strength'] : 0));
		if (max($buyerStrength, $sellerStrength) >= 80) { $score += 8; }
		elseif (max($buyerStrength, $sellerStrength) >= 70) { $score += 4; }
		$buyerLeague = (int) (isset($buyer['team_league_id']) ? $buyer['team_league_id'] : 0);
		$sellerLeague = (int) (isset($seller['team_league_id']) ? $seller['team_league_id'] : 0);
		if ($buyerLeague > 0 && $buyerLeague === $sellerLeague) { $score += 5; }
		if ($marketValue > 0 && $fee >= (int) round($marketValue * 1.5)) { $score += 7; }
		$leagueAverage = (int) (isset($buyer['_league_avg_market_value']) ? $buyer['_league_avg_market_value'] : 0);
		if ($leagueAverage > 0 && $marketValue >= $leagueAverage * 3) { $score += 8; }
		elseif ($leagueAverage > 0 && $marketValue >= $leagueAverage * 2) { $score += 4; }
		if ($isLoan) { $score -= 10; }
		return max(0, min(100, $score));
	}

	private static function getTransferNewsPlayer(DbConnection $db, $playerId, $displayName) {
		$cols = array('id', 'vorname', 'nachname', 'kunstname', 'marktwert', 'w_staerke', "TIMESTAMPDIFF(YEAR, geburtstag, CURDATE()) AS age", 'picture', 'position_main', 'nation', 'potenzial', 'vertrag_spiele', 'sa_spiele', 'sa_tore', 'sa_assists', 'note_schnitt');
		$where = (int) $playerId > 0 ? ('id = ' . (int) $playerId) : '';
		if ($where === '') {
			$escaped = $db->connection->real_escape_string(trim((string) $displayName));
			$where = "TRIM(CONCAT(COALESCE(vorname,''),' ',COALESCE(nachname,''))) = '" . $escaped . "' OR kunstname = '" . $escaped . "'";
		}
		$res = @$db->connection->query('SELECT ' . implode(',', $cols) . ' FROM spieler WHERE ' . $where . ' ORDER BY id DESC LIMIT 1');
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		return $row ? $row : array();
	}

	private static function appendTransferRadarEntry(DbConnection $db, $issueId, array $entry) {
		$res = @$db->connection->query("SELECT id, body FROM `" . self::TABLE_ARTICLE . "` WHERE issue_id = " . (int) $issueId . " AND category_key = 'transfer_radar' ORDER BY id ASC LIMIT 1");
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		$items = array();
		if ($row && !empty($row['body'])) {
			$decoded = json_decode((string) $row['body'], true);
			if (is_array($decoded)) { $items = $decoded; }
		}
		$items[] = $entry;
		usort($items, function($a, $b) {
			$scoreA = (int) (isset($a['score']) ? $a['score'] : 0);
			$scoreB = (int) (isset($b['score']) ? $b['score'] : 0);
			if ($scoreA !== $scoreB) { return $scoreB <=> $scoreA; }
			return (int) (isset($b['created_at']) ? $b['created_at'] : 0) <=> (int) (isset($a['created_at']) ? $a['created_at'] : 0);
		});
		$items = array_slice($items, 0, 25);
		$body = self::sanitizeDbText(json_encode($items));
		if ($row) {
			$db->queryUpdate(array('title' => 'Transfer-Radar', 'body' => $body), self::TABLE_ARTICLE, 'id = %d', (int) $row['id']);
			return;
		}
		$db->queryInsert(array(
			'issue_id' => (string) (int) $issueId,
			'category_key' => 'transfer_radar',
			'title' => 'Transfer-Radar',
			'body' => $body,
			'sort_order' => '90',
			'source_kind' => 'transfer'
		), self::TABLE_ARTICLE);
	}
}

?>
