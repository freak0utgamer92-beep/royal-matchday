<?php
/**
 * Social Feed: Vereinsposts, User-Kommentare, Vereinsantworten, Likes, Following.
 */
class SocialFeedDataService {

	const T_POST = 'social_feed_post';
	const T_COMMENT = 'social_feed_comment';
	const T_REPLY = 'social_feed_club_reply';
	const T_LIKE = 'social_feed_like';
	const T_FOLLOW = 'social_feed_follow';
	const T_BAN = 'social_feed_user_ban';
	const T_REPORT = 'social_feed_comment_report';
	const T_JOURNALIST = 'social_feed_journalist';
	const T_TEMPLATE = 'social_feed_rumor_template';
	const T_RUMOR_META = 'social_feed_rumor_meta';
	const T_RUMOR_STATE = 'social_feed_rumor_player_state';
	const T_RUMOR_EVENT = 'social_feed_rumor_event';
	const RUMOR_TRANSFER_HALF_SEASON_MATCHES = 8;
	const RUMOR_TRANSFER_FULL_SEASON_MATCHES = 16;

	const MAX_TEXT = 500;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_POST . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`verein_id` int(10) NOT NULL,
				`text` varchar(500) NOT NULL,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_sf_post_verein` (`verein_id`,`created_at`),
				KEY `idx_sf_post_created` (`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_COMMENT . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`post_id` int(10) NOT NULL,
				`user_id` int(10) NOT NULL,
				`text` varchar(500) NOT NULL,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_sf_c_post` (`post_id`,`created_at`),
				KEY `idx_sf_c_user` (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_REPLY . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`comment_id` int(10) NOT NULL,
				`verein_id` int(10) NOT NULL,
				`text` varchar(500) NOT NULL,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_sf_reply_comment` (`comment_id`),
				KEY `idx_sf_reply_verein` (`verein_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_LIKE . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`post_id` int(10) NOT NULL,
				`user_id` int(10) NOT NULL,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_sf_like` (`post_id`,`user_id`),
				KEY `idx_sf_like_user` (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_FOLLOW . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`user_id` int(10) NOT NULL,
				`verein_id` int(10) NOT NULL,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_sf_follow` (`user_id`,`verein_id`),
				KEY `idx_sf_follow_verein` (`verein_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_BAN . '` (
				`user_id` int(10) NOT NULL,
				`banned_until` int(11) NOT NULL DEFAULT 0,
				`reason` varchar(255) NOT NULL DEFAULT \'\',
				PRIMARY KEY (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_REPORT . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`comment_id` int(10) NOT NULL,
				`reporter_user_id` int(10) NOT NULL,
				`created_at` int(11) NOT NULL,
				`status` tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_sf_report` (`comment_id`,`reporter_user_id`),
				KEY `idx_sf_report_open` (`status`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		self::maybeUpgradeUtf8mb4($db);
		self::ensurePostLinkColumns($db);
		self::ensurePostRumorColumns($db);
		self::ensureRumorTables($db);
		self::seedRumorDefaults($db);
	}

	/**
	 * Optionale Presse-/News-URL am Post (ALTER bei bestehenden Installationen).
	 */
	private static function ensurePostLinkColumns(DbConnection $db) {
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_POST . '` LIKE \'link_url\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query(
				'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `link_url` VARCHAR(512) NULL DEFAULT NULL AFTER `text`'
			);
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_POST . '` LIKE \'link_label\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query(
				'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `link_label` VARCHAR(120) NOT NULL DEFAULT \'\' AFTER `link_url`'
			);
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_POST . '` LIKE \'feed_category\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `' . self::T_POST . '` ADD COLUMN `feed_category` VARCHAR(24) NOT NULL DEFAULT \'social\' AFTER `link_label`');
		}
		if ($res) $res->free();
	}

	private static function ensurePostRumorColumns(DbConnection $db) {
		$checks = array(
			'author_type' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `author_type` VARCHAR(16) NOT NULL DEFAULT \'club\' AFTER `verein_id`',
			'journalist_id' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `journalist_id` INT(10) NULL DEFAULT NULL AFTER `author_type`',
			'rumor_type' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `rumor_type` VARCHAR(32) NOT NULL DEFAULT \'\' AFTER `link_label`',
			'player_id' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `player_id` INT(10) NULL DEFAULT NULL AFTER `rumor_type`',
			'target_verein_id' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `target_verein_id` INT(10) NULL DEFAULT NULL AFTER `player_id`',
			'rumor_accuracy' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `rumor_accuracy` TINYINT(3) NOT NULL DEFAULT 0 AFTER `target_verein_id`'
			,
			'rumor_quality' => 'ALTER TABLE `' . self::T_POST . '` ADD COLUMN `rumor_quality` VARCHAR(16) NOT NULL DEFAULT \'normal\' AFTER `rumor_accuracy`'
		);
		foreach ($checks as $col => $ddl) {
			$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_POST . '` LIKE \'' . $col . '\'');
			if ($res && $res->num_rows < 1) {
				@$db->connection->query($ddl);
			}
			if ($res) {
				$res->free();
			}
		}
	}

	private static function ensureRumorTables(DbConnection $db) {
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_JOURNALIST . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`name` varchar(80) NOT NULL,
				`picture` varchar(255) NOT NULL DEFAULT \'\',
				`credibility` tinyint(3) NOT NULL DEFAULT 50,
				`activity` tinyint(3) NOT NULL DEFAULT 50,
				`speciality_scope` varchar(32) NOT NULL DEFAULT \'all\',
				`speciality_value` varchar(64) NOT NULL DEFAULT \'\',
				`source_type` varchar(16) NOT NULL DEFAULT \'mixed\',
				`enabled` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_sf_j_enabled` (`enabled`,`activity`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_TEMPLATE . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`rumor_type` varchar(32) NOT NULL,
				`template_text` varchar(500) NOT NULL,
				`enabled` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_sf_tpl_type` (`rumor_type`,`enabled`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_RUMOR_META . '` (
				`meta_key` varchar(64) NOT NULL,
				`meta_value` varchar(255) NOT NULL DEFAULT \'\',
				PRIMARY KEY (`meta_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_RUMOR_STATE . '` (
				`player_id` int(10) NOT NULL,
				`last_rumor_at` int(11) NOT NULL DEFAULT 0,
				`active_post_id` int(10) NOT NULL DEFAULT 0,
				`last_known_verein_id` int(10) NOT NULL DEFAULT 0,
				`transfer_sa_spiele` smallint(5) NOT NULL DEFAULT 0,
				PRIMARY KEY (`player_id`),
				KEY `idx_sf_rstate_ts` (`last_rumor_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_RUMOR_EVENT . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`event_type` varchar(32) NOT NULL,
				`offer_id` int(10) NOT NULL DEFAULT 0,
				`player_id` int(10) NOT NULL,
				`source_verein_id` int(10) NOT NULL,
				`target_verein_id` int(10) NOT NULL,
				`journalist_id` int(10) NOT NULL DEFAULT 0,
				`status` varchar(16) NOT NULL DEFAULT \'open\',
				`posted_interest` tinyint(1) NOT NULL DEFAULT 0,
				`posted_talks` tinyint(1) NOT NULL DEFAULT 0,
				`posted_near_done` tinyint(1) NOT NULL DEFAULT 0,
				`posted_herewego` tinyint(1) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL,
				`updated_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_sf_re_player` (`player_id`,`status`),
				KEY `idx_sf_re_offer` (`offer_id`,`status`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_RUMOR_STATE . '` LIKE \'last_known_verein_id\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `' . self::T_RUMOR_STATE . '` ADD COLUMN `last_known_verein_id` INT(10) NOT NULL DEFAULT 0 AFTER `active_post_id`');
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_RUMOR_STATE . '` LIKE \'transfer_sa_spiele\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `' . self::T_RUMOR_STATE . '` ADD COLUMN `transfer_sa_spiele` SMALLINT(5) NOT NULL DEFAULT 0 AFTER `last_known_verein_id`');
		}
		if ($res) {
			$res->free();
		}

		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_JOURNALIST . '` LIKE \'picture\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `' . self::T_JOURNALIST . '` ADD COLUMN `picture` VARCHAR(255) NOT NULL DEFAULT \'\' AFTER `name`');
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_RUMOR_EVENT . '` LIKE \'posted_near_done\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `' . self::T_RUMOR_EVENT . '` ADD COLUMN `posted_near_done` TINYINT(1) NOT NULL DEFAULT 0 AFTER `posted_talks`');
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_RUMOR_EVENT . '` LIKE \'journalist_id\'');
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `' . self::T_RUMOR_EVENT . '` ADD COLUMN `journalist_id` INT(10) NOT NULL DEFAULT 0 AFTER `target_verein_id`');
		}
		if ($res) {
			$res->free();
		}

		if (defined('UPLOAD_FOLDER')) {
			$dir = rtrim((string) UPLOAD_FOLDER, '/\\') . DIRECTORY_SEPARATOR . 'rumorjournalist';
			if (!is_dir($dir)) {
				@mkdir($dir, 0755, true);
			}
		}
	}

	private static function seedRumorDefaults(DbConnection $db) {
		$r = $db->querySelect('COUNT(*) AS c', self::T_JOURNALIST, '1=1', '', 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || (int) $row['c'] < 1) {
			$seed = array(
				array('name' => 'Transfer Insider', 'credibility' => 82, 'activity' => 72, 'speciality_scope' => 'all', 'speciality_value' => '', 'source_type' => 'insider', 'enabled' => 1),
				array('name' => 'Liga Reporter', 'credibility' => 68, 'activity' => 58, 'speciality_scope' => 'league', 'speciality_value' => '', 'source_type' => 'mixed', 'enabled' => 1),
				array('name' => 'Sports News', 'credibility' => 60, 'activity' => 65, 'speciality_scope' => 'all', 'speciality_value' => '', 'source_type' => 'mixed', 'enabled' => 1),
				array('name' => 'Transfer Radar', 'credibility' => 48, 'activity' => 80, 'speciality_scope' => 'all', 'speciality_value' => '', 'source_type' => 'boulevard', 'enabled' => 1),
			);
			foreach ($seed as $s) {
				$db->queryInsert($s, self::T_JOURNALIST);
			}
		}
		$r = $db->querySelect('COUNT(*) AS c', self::T_TEMPLATE, '1=1', '', 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || (int) $row['c'] < 1) {
			$tpl = array(
				array('rumor_type' => 'transfer', 'template_text' => '🔄 {spieler} könnte vor einem Wechsel zu {verein_neu} stehen.', 'enabled' => 1),
				array('rumor_type' => 'loan', 'template_text' => '📤 {spieler} wird mit einer Leihe zu {verein_neu} in Verbindung gebracht.', 'enabled' => 1),
				array('rumor_type' => 'free', 'template_text' => '📉 Der Vertrag von {spieler} läuft bald aus – {verein_neu} zeigt Interesse.', 'enabled' => 1),
				array('rumor_type' => 'uncertain', 'template_text' => '👀 Mehrere Vereine beobachten die Situation von {spieler}.', 'enabled' => 1),
				array('rumor_type' => 'hit_offer_insider', 'template_text' => '🟢 Insider: {ma1} arbeitet konkret an einer Verpflichtung von {sp1}. Gespräche laufen bereits.', 'enabled' => 1),
				array('rumor_type' => 'hit_offer_normal', 'template_text' => '🟡 Gerücht: {ma1} beschäftigt sich intensiv mit {sp1}.', 'enabled' => 1),
				array('rumor_type' => 'hit_offer_spec', 'template_text' => '🔴 Spekulation: Rund um {sp1} wird ein möglicher Wechsel zu {ma1} diskutiert.', 'enabled' => 1),
				array('rumor_type' => 'hit_talks_insider', 'template_text' => '🟢 Die Verhandlungen zwischen {ma2} und {ma1} wegen {sp1} sind fortgeschritten.', 'enabled' => 1),
				array('rumor_type' => 'hit_talks_normal', 'template_text' => '🟡 Zwischen {ma2} und {ma1} laufen offenbar konkrete Gespräche zu {sp1}.', 'enabled' => 1),
				array('rumor_type' => 'hit_talks_spec', 'template_text' => '🔴 Es heißt, {ma1} könnte bei {sp1} jetzt ernst machen.', 'enabled' => 1),
				array('rumor_type' => 'hit_herewego', 'template_text' => '✅ HERE WE GO! {sp1} wird sich {ma1} anschließen. Einigung erzielt!', 'enabled' => 1),
			);
			foreach ($tpl as $t) {
				$db->queryInsert($t, self::T_TEMPLATE);
			}
		}
		self::ensureRealEventDefaultTemplates($db);
		self::ensureCuratedRumorTemplates($db);
	}

	private static function getRealEventDefaultTemplates() {
		return array(
			'hit_offer_insider' => '🟢 Insider: {ma1} arbeitet konkret an einer Verpflichtung von {sp1}. Gespräche laufen bereits.',
			'hit_offer_normal' => '🟡 Gerücht: {ma1} beschäftigt sich intensiv mit {sp1}.',
			'hit_offer_spec' => '🔴 Spekulation: Rund um {sp1} wird ein möglicher Wechsel zu {ma1} diskutiert.',
			'hit_talks_insider' => '🟢 Die Verhandlungen zwischen {ma2} und {ma1} wegen {sp1} sind fortgeschritten.',
			'hit_talks_normal' => '🟡 Zwischen {ma2} und {ma1} laufen offenbar konkrete Gespräche zu {sp1}.',
			'hit_talks_spec' => '🔴 Es heißt, {ma1} könnte bei {sp1} jetzt ernst machen.',
			'hit_near_done' => '🤝 Fast geschafft: Bei {sp1} zwischen {ma2} und {ma1} soll nur noch ein Detail fehlen.',
			'hit_herewego' => '✅ HERE WE GO! {sp1} wird sich {ma1} anschließen. Einigung erzielt!',
			'transfer_failed' => '❌ Transfer geplatzt! Der Wechsel von {sp1} zu {ma1} ist gescheitert.',
			'loan_failed' => '🔁 Leih-Deal geplatzt: {sp1} wird nicht zu {ma1} wechseln.',
			'player_rejected' => '🚫 {sp1} hat den Wechsel zu {ma1} abgelehnt.',
			'talks_delayed' => '⏳ Verhandlungen um {sp1} verzögern sich. Zwischen {ma2} und {ma1} ist weiter alles offen.',
			'contract_failed' => '⚠️ Vertragsverlängerung abgelehnt: {sp1} und {ma1} finden keine Einigung.',
		);
	}

	private static function getDefaultRealEventTemplate($eventKey) {
		$defaults = self::getRealEventDefaultTemplates();
		$eventKey = trim((string) $eventKey);
		if (isset($defaults[$eventKey])) {
			return (string) $defaults[$eventKey];
		}
		return '';
	}

	private static function ensureRealEventDefaultTemplates(DbConnection $db) {
		$defaults = self::getRealEventDefaultTemplates();
		foreach ($defaults as $type => $text) {
			$r = $db->querySelect('id', self::T_TEMPLATE, 'rumor_type = \'%s\'', $type, 1);
			$row = $r->fetch_array();
			$r->free();
			if (!$row) {
				$db->queryInsert(array('rumor_type' => $type, 'template_text' => $text, 'enabled' => 1), self::T_TEMPLATE);
			}
		}
	}

	private static function replaceTemplatesForType(DbConnection $db, $rumorType, array $texts) {
		$db->queryDelete(self::T_TEMPLATE, 'rumor_type = \'%s\'', (string) $rumorType);
		foreach ($texts as $txt) {
			$t = trim((string) $txt);
			if (!strlen($t)) {
				continue;
			}
			$db->queryInsert(array(
				'rumor_type' => (string) $rumorType,
				'template_text' => $t,
				'enabled' => 1
			), self::T_TEMPLATE);
		}
	}

	/**
	 * Kuratierter Textpool mit hoher Varianz und klaren Event-Typen.
	 * Entfernt redundante/unscharfe Vorlagen je Typ und setzt einen sauberen Standard.
	 */
	private static function ensureCuratedRumorTemplates(DbConnection $db) {
		$versionKey = 'curated_templates_v3';
		$vr = $db->querySelect('meta_value', self::T_RUMOR_META, 'meta_key = \'%s\'', $versionKey, 1);
		$vrow = $vr->fetch_array();
		$vr->free();
		if ($vrow && (string) ($vrow['meta_value'] ?? '') === '1') {
			return;
		}
		$curated = array(
			// Nur Spekulation – echte Verpflichtungen kommen vom Transfer-System (DirectTransfers / Markt) + Newsmagazin.
			'transfer' => array(
				'🔄 Gerücht: {verein_neu} soll {spieler} ({verein_alt}) auf dem Zettel haben.',
				'👀 Medien bringen {spieler} mit einem möglichen Wechsel zu {verein_neu} in Verbindung.',
				'Diskutiert wird ein Transfer von {spieler} – {verein_neu} wird als Interessent genannt.',
				'Im Umfeld von {spieler} gibt es Hinweise auf Bewegung Richtung {verein_neu}.',
				'Noch nichts Offizielles, aber {verein_neu} wird mit {spieler} in Verbindung gebracht.',
			),
			'loan' => array(
				'📤 Spekulation: Eine Leihe von {spieler} zu {verein_neu} wird in Erwägung gezogen.',
				'🤔 Gerücht: {verein_neu} prüft angeblich eine Ausleihe von {spieler} ({verein_alt}).',
				'Beobachter sehen {spieler} möglicherweise vor einem kurzfristigen Engagement bei {verein_neu}.',
				'In Medien kursiert ein möglicher Leih-Deal: {spieler} und {verein_neu}.',
			),
			'free' => array(
				'📉 Der Vertrag von {spieler} bei {verein_alt} steht Thema – {verein_neu} wird mit Interesse in Verbindung gebracht.',
				'🤔 Zukunftsfrage: Wird {spieler} ({verein_alt}) langfristig bleiben? {verein_neu} soll informiert sein.',
				'Gerücht: Um {spieler} entbrennt Spekulation – auch {verein_neu} wird genannt.',
				'Noch keine Entscheidung bei {spieler}; {verein_neu} soll die Lage beobachten.',
			),
			'uncertain' => array(
				'🤔 Zukunft offen: Ein Wechsel von {spieler} zu {verein_neu} steht im Raum.',
				'👀 {verein_neu} zeigt Interesse an {spieler} von {verein_alt}.',
				'Ein möglicher Wechsel von {spieler} zu {verein_neu} wird diskutiert.',
				'Gerüchte um {spieler} und {verein_neu} nehmen zu.',
				'Noch keine Entscheidung: Die Lage um {spieler} bleibt offen.',
			),
			'hit_offer_insider' => array(
				'🕵️ Insider berichten: {ma1} hat ein konkretes Angebot für {sp1} abgegeben.',
				'Aus Vereinskreisen heißt es, dass {ma1} bei {sp1} ernst gemacht hat.',
				'Insider-Update: {ma1} hat bei {ma2} wegen {sp1} offiziell angefragt.',
				'Quellen melden ein konkretes Angebot von {ma1} für {sp1}.',
			),
			'hit_offer_normal' => array(
				'📰 Medien berichten über ein mögliches Angebot von {ma1} für {sp1}.',
				'Gerücht: {ma1} bereitet ein Angebot für {sp1} vor.',
				'Bei {ma2} soll ein Angebot von {ma1} für {sp1} eingegangen sein.',
				'{ma1} wird mit einem Vorstoß bei {sp1} in Verbindung gebracht.',
			),
			'hit_offer_spec' => array(
				'🔍 Beobachter spekulieren über ein mögliches Angebot von {ma1} für {sp1}.',
				'Rund um {sp1} wird ein Schritt von {ma1} erwartet.',
				'Spekulationen nehmen zu: {ma1} könnte bei {sp1} ernst machen.',
				'Im Umfeld von {sp1} wird über einen Vorstoß von {ma1} gesprochen.',
			),
			'hit_talks_insider' => array(
				'🤝 {ma1} und {ma2} befinden sich in fortgeschrittenen Gesprächen über {sp1}.',
				'Insider: Die Verhandlungen zwischen {ma1} und {ma2} wegen {sp1} laufen intensiv.',
				'Quellen sehen den Deal um {sp1} in einer entscheidenden Verhandlungsphase.',
				'Die Gespräche über {sp1} zwischen {ma1} und {ma2} sollen deutlich vorangekommen sein.',
			),
			'hit_talks_normal' => array(
				'{ma1} und {ma2} verhandeln über einen möglichen Transfer von {sp1}.',
				'Verhandlungen laufen: {sp1} könnte zu {ma1} wechseln.',
				'Der Austausch zwischen {ma1} und {ma2} über {sp1} hält an.',
				'Bei {sp1} sind beide Clubs in Gesprächen über die nächsten Schritte.',
			),
			'hit_talks_spec' => array(
				'Es wird spekuliert, dass sich {ma1} und {ma2} bei {sp1} annähern.',
				'Beobachter vermuten Fortschritte im Poker um {sp1}.',
				'Im Transferpoker um {sp1} verdichten sich Hinweise auf laufende Gespräche.',
				'Die Lage um {sp1} bleibt dynamisch – ein Gesprächsstand wird erwartet.',
			),
			'hit_near_done' => array(
				'⏳ Der Deal um {sp1} steht kurz vor dem Abschluss.',
				'Fast geschafft: Zwischen {ma1} und {ma2} fehlen bei {sp1} nur noch Details.',
				'Transfer auf der Zielgeraden: {ma1} nähert sich einer Einigung mit {ma2}.',
				'Bei {sp1} scheint der Durchbruch zwischen {ma1} und {ma2} nahe.',
			),
			'hit_herewego' => array(
				'🚨 Here we go! {sp1} wird Spieler von {ma1}.',
				'Deal fix: {sp1} wechselt von {ma2} zu {ma1}.',
				'Transfer bestätigt: {sp1} unterschreibt bei {ma1}.',
				'Es ist durch: {sp1} schließt sich {ma1} an.',
			),
			'transfer_failed' => array(
				'❌ Der Transfer von {sp1} zu {ma1} ist gescheitert.',
				'Keine Einigung: Der Deal zwischen {ma1} und {ma2} über {sp1} ist geplatzt.',
				'Die Gespräche um {sp1} wurden ohne Ergebnis beendet.',
				'Transfer geplatzt: {sp1} bleibt vorerst bei {ma2}.',
			),
			'loan_failed' => array(
				'❌ Die geplante Leihe von {sp1} zu {ma1} ist gescheitert.',
				'Keine Einigung bei der Leihe von {sp1} zwischen {ma1} und {ma2}.',
				'Leihdeal geplatzt: {sp1} wechselt vorerst nicht zu {ma1}.',
				'Die Leihverhandlungen um {sp1} wurden abgebrochen.',
			),
			'player_rejected' => array(
				'🙅 {sp1} hat ein Angebot von {ma1} abgelehnt.',
				'{sp1} lehnt einen Wechsel zu {ma1} ab.',
				'Kein Wechsel: {sp1} entscheidet sich gegen {ma1}.',
				'{sp1} sagt dem Deal mit {ma1} ab.',
			),
			'talks_delayed' => array(
				'⏳ Die Gespräche zwischen {ma1} und {ma2} über {sp1} verzögern sich.',
				'Verhandlungen über {sp1} ziehen sich länger als erwartet.',
				'Der Transferpoker um {sp1} bleibt offen – weitere Gespräche folgen.',
				'Bei {sp1} sind noch Details ungeklärt, der Deal verzögert sich.',
			),
			'contract_failed' => array(
				'🚫 {sp1} lehnt eine Vertragsverlängerung bei {ma1} ab.',
				'Keine Einigung: {sp1} verlängert den Vertrag bei {ma1} nicht.',
				'Vertragsgespräche gescheitert: {sp1} und {ma1} finden keinen Konsens.',
				'{sp1} und {ma1} gehen ohne Verlängerung auseinander.',
			),
		);
		foreach ($curated as $type => $texts) {
			self::replaceTemplatesForType($db, $type, $texts);
		}
		$er = $db->querySelect('meta_key', self::T_RUMOR_META, 'meta_key = \'%s\'', $versionKey, 1);
		$exists = $er->fetch_array();
		$er->free();
		if ($exists) {
			$db->queryUpdate(array('meta_value' => '1'), self::T_RUMOR_META, 'meta_key = \'%s\'', $versionKey);
		} else {
			$db->queryInsert(array('meta_key' => $versionKey, 'meta_value' => '1'), self::T_RUMOR_META);
		}
	}

	/**
	 * @return string|NULL gültige http(s)-URL oder NULL
	 */
	public static function normalizePostLinkUrl($raw, ?WebSoccer $websoccer = NULL) {
		$url = trim((string) $raw);
		if (!strlen($url)) {
			return NULL;
		}
		if (isset($url[0]) && $url[0] === '/') {
			if ($websoccer === NULL) {
				return NULL;
			}
			$ctx = rtrim((string) $websoccer->getConfig('context_root'), '/');
			$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
			if ($host === '') {
				return NULL;
			}
			$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
				|| (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
			$scheme = $isHttps ? 'https' : 'http';
			$url = $scheme . '://' . $host . $ctx . $url;
		} elseif (!preg_match('#^https?://#i', $url)) {
			$url = 'https://' . $url;
		}
		if (strlen($url) > 512) {
			$url = substr($url, 0, 512);
		}
		if (!filter_var($url, FILTER_VALIDATE_URL)) {
			return NULL;
		}
		$scheme = parse_url($url, PHP_URL_SCHEME);
		if ($scheme !== 'http' && $scheme !== 'https') {
			return NULL;
		}
		return $url;
	}

	/**
	 * Umstellung auf utf8mb4 (Emojis), wenn Text-Spalten noch auf utf8/latin1 stehen.
	 * Nur SHOW TABLE STATUS reichte z.T. nicht (z.B. wenn DB-Default schon utf8mb4 war).
	 */
	private static function columnCharacterSet(DbConnection $db, $table, $column) {
		$t = $db->connection->real_escape_string($table);
		$c = $db->connection->real_escape_string($column);
		$res = @$db->connection->query(
			'SELECT CHARACTER_SET_NAME FROM INFORMATION_SCHEMA.COLUMNS '
			. 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'' . $t . '\' AND COLUMN_NAME = \'' . $c . '\' LIMIT 1'
		);
		if (!$res) {
			return NULL;
		}
		$row = $res->fetch_assoc();
		$res->free();
		if (!$row || !isset($row['CHARACTER_SET_NAME'])) {
			return NULL;
		}
		return strtolower((string) $row['CHARACTER_SET_NAME']);
	}

	private static function maybeUpgradeUtf8mb4(DbConnection $db) {
		$checks = array(
			array(self::T_POST, 'text'),
			array(self::T_COMMENT, 'text'),
			array(self::T_REPLY, 'text'),
			array(self::T_BAN, 'reason'),
		);
		$needConvert = FALSE;
		foreach ($checks as $pair) {
			$cs = self::columnCharacterSet($db, $pair[0], $pair[1]);
			if ($cs === NULL) {
				continue;
			}
			if ($cs !== 'utf8mb4') {
				$needConvert = TRUE;
				break;
			}
		}
		if (!$needConvert) {
			$res = @$db->connection->query("SHOW TABLE STATUS LIKE '" . self::T_POST . "'");
			if ($res) {
				$row = $res->fetch_array(MYSQLI_ASSOC);
				$res->free();
				if ($row && isset($row['Collation']) && stripos((string) $row['Collation'], 'utf8mb4') === FALSE) {
					$needConvert = TRUE;
				}
			}
		}
		if (!$needConvert) {
			return;
		}
		foreach (array(self::T_POST, self::T_COMMENT, self::T_REPLY, self::T_LIKE, self::T_FOLLOW, self::T_BAN, self::T_REPORT, self::T_JOURNALIST, self::T_TEMPLATE, self::T_RUMOR_META, self::T_RUMOR_STATE, self::T_RUMOR_EVENT) as $tbl) {
			@$db->connection->query('ALTER TABLE `' . $tbl . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
		}
	}

	public static function queueRealTransferEvent(WebSoccer $websoccer, DbConnection $db, $eventType, $offerId, $playerId, $sourceVereinId, $targetVereinId) {
		self::ensureSchema($db);
		$now = $websoccer->getNowAsTimestamp();
		$eventType = trim((string) $eventType);
		if (!strlen($eventType)) {
			$eventType = 'offer';
		}
		$db->queryInsert(array(
			'event_type' => $eventType,
			'offer_id' => (string) (int) $offerId,
			'player_id' => (string) (int) $playerId,
			'source_verein_id' => (string) (int) $sourceVereinId,
			'target_verein_id' => (string) (int) $targetVereinId,
			'journalist_id' => '0',
			'status' => 'open',
			'created_at' => (string) $now,
			'updated_at' => (string) $now
		), self::T_RUMOR_EVENT);
	}

	public static function markRealTransferAccepted(WebSoccer $websoccer, DbConnection $db, $playerId, $sourceVereinId, $targetVereinId) {
		self::ensureSchema($db);
		$now = $websoccer->getNowAsTimestamp();
		$db->queryUpdate(
			array('status' => 'accepted', 'updated_at' => (string) $now),
			self::T_RUMOR_EVENT,
			'player_id = %d AND source_verein_id = %d AND target_verein_id = %d AND status IN (\'open\',\'delayed\')',
			array((int) $playerId, (int) $sourceVereinId, (int) $targetVereinId)
		);
	}

	/**
	 * Transferangebot abgelehnt / zurückgezogen: Gerücht sofort schließen und Feed-Meldung posten.
	 *
	 * @param string $reason club|player|cancel
	 */
	public static function publishTransferOfferEnded(WebSoccer $websoccer, DbConnection $db, $offerId, $reason = 'club') {
		self::ensureSchema($db);
		self::ensureRealEventDefaultTemplates($db);
		$offerId = (int) $offerId;
		if ($offerId < 1) {
			return;
		}
		$offer = self::getTransferOfferRow($db, $offerId);
		if (!$offer && $reason !== 'cancel') {
			$ev = $db->querySelect('*', self::T_RUMOR_EVENT, 'offer_id = %d ORDER BY id DESC', $offerId, 1);
			$eventRow = $ev->fetch_array();
			$ev->free();
			if (!$eventRow) {
				return;
			}
			$offer = array(
				'player_id' => (int) ($eventRow['player_id'] ?? 0),
				'receiver_club_id' => (int) ($eventRow['source_verein_id'] ?? 0),
				'sender_club_id' => (int) ($eventRow['target_verein_id'] ?? 0),
				'loan_enabled' => ((string) ($eventRow['event_type'] ?? '') === 'loan_offer') ? '1' : '0',
				'rejected_message' => '',
			);
		}
		if (!$offer) {
			return;
		}

		$now = $websoccer->getNowAsTimestamp();
		$db->queryUpdate(
			array('status' => 'closed', 'updated_at' => (string) $now),
			self::T_RUMOR_EVENT,
			'offer_id = %d AND status IN (\'open\',\'accepted\',\'delayed\')',
			$offerId
		);

		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		if (!$player) {
			return;
		}
		$sourceClub = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $offer['receiver_club_id']);
		$targetClub = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $offer['sender_club_id']);
		if (!$sourceClub || !$targetClub) {
			return;
		}

		$isLoan = ((string) ($offer['loan_enabled'] ?? '0') === '1');
		if ($reason === 'player' || strlen(trim((string) ($offer['rejected_message'] ?? '')))) {
			$eventKey = $isLoan ? 'loan_failed' : 'player_rejected';
		} else {
			$eventKey = $isLoan ? 'loan_failed' : 'transfer_failed';
		}

		$context = array(
			'player_name' => self::buildPlayerNameForRumor($player),
			'source_name' => (string) ($sourceClub['team_name'] ?? ''),
			'target_name' => (string) ($targetClub['team_name'] ?? ''),
			'player_id' => (int) $offer['player_id'],
			'source_verein_id' => (int) $offer['receiver_club_id'],
			'target_verein_id' => (int) $offer['sender_club_id'],
			'offer_id' => $offerId,
		);
		if (self::hasRecentRumorPost($db, $eventKey, (int) $offer['player_id'], (int) $offer['sender_club_id'], 7200)) {
			return;
		}
		$journalist = self::pickJournalistForEvent($db);
		self::publishRealEventRumor($websoccer, $db, $context, $eventKey, $journalist);
	}

	public static function publishContractExtensionRejected(WebSoccer $websoccer, DbConnection $db, $clubId, $playerId, $reasonText = '') {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$playerId = (int) $playerId;
		if ($clubId < 1 || $playerId < 1) {
			return;
		}
		$player = PlayersDataService::getPlayerById($websoccer, $db, $playerId);
		$club = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
		if (!$player || !$club) {
			return;
		}
		$journalist = self::pickJournalistForEvent($db);
		if (!$journalist) {
			return;
		}
		$playerName = self::buildPlayerNameForRumor($player);
		$clubName = (string) ($club['team_name'] ?? '');
		$template = self::pickRumorTemplate($db, 'contract_failed');
		if (!strlen($template)) {
			$template = '⚠️ Vertragsverlängerung abgelehnt: {sp1} und {ma1} finden keine Einigung.';
		}
		$text = strtr($template, array(
			'{sp1}' => $playerName,
			'{spieler}' => $playerName,
			'{ma1}' => $clubName,
			'{verein_neu}' => $clubName,
		));
		if (strlen(trim((string) $reasonText))) {
			$text .= ' (' . trim((string) $reasonText) . ')';
		}
		self::createRumorPost(
			$db,
			$clubId,
			(int) $journalist['id'],
			'contract_failed',
			$playerId,
			$clubId,
			$text,
			mt_rand(68, 92),
			$websoccer->getNowAsTimestamp(),
			'normal'
		);
	}

	public static function processRealTransferRumorEvents(WebSoccer $websoccer, DbConnection $db) {
		require_once __DIR__.'/MediaNewsroomService.class.php';
		if (MediaNewsroomService::ready($db) || MediaNewsroomService::isNight($websoccer->getNowAsTimestamp())) return 0;
		self::ensureSchema($db);
		$now = $websoccer->getNowAsTimestamp();
		$r = $db->querySelect('*', self::T_RUMOR_EVENT, 'status IN (\'open\',\'accepted\',\'delayed\') ORDER BY created_at ASC');
		while ($event = $r->fetch_array()) {
			$eventId = (int) $event['id'];
			$journalist = self::resolveEventJournalist($db, $event);
			$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $event['player_id']);
			if (!$player) {
				$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
				continue;
			}
			$sourceClub = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $event['source_verein_id']);
			$targetClub = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $event['target_verein_id']);
			if (!$sourceClub || !$targetClub) {
				continue;
			}
			$context = array(
				'player_name' => self::buildPlayerNameForRumor($player),
				'source_name' => (string) ($sourceClub['team_name'] ?? ''),
				'target_name' => (string) ($targetClub['team_name'] ?? ''),
				'player_id' => (int) $event['player_id'],
				'source_verein_id' => (int) $event['source_verein_id'],
				'target_verein_id' => (int) $event['target_verein_id'],
			);

			$offer = self::getTransferOfferRow($db, (int) $event['offer_id']);
			$isRejected = ($offer && (int) ($offer['rejected_date'] ?? 0) > 0);
			if ($isRejected) {
				$isLoan = ((string) ($offer['loan_enabled'] ?? '0') === '1') || ((string) ($event['event_type'] ?? '') === 'loan_offer');
				$finalKey = $isLoan ? 'loan_failed' : (strlen(trim((string) ($offer['rejected_message'] ?? ''))) ? 'player_rejected' : 'transfer_failed');
				$context['offer_id'] = (int) ($event['offer_id'] ?? 0);
				if (!self::hasRecentRumorPost($db, $finalKey, (int) $context['player_id'], (int) $context['target_verein_id'], 7200)) {
					self::publishRealEventRumor($websoccer, $db, $context, $finalKey, $journalist);
				}
				$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
				continue;
			}
			if (!$offer && (int) ($event['offer_id'] ?? 0) > 0) {
				$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
				continue;
			}

			if ((int) $event['posted_interest'] === 0) {
				$chance = mt_rand(60, 90);
				if (mt_rand(1, 100) <= $chance) {
					self::publishRealEventRumor($websoccer, $db, $context, 'hit_offer', $journalist);
					$db->queryUpdate(array('posted_interest' => '1', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
				}
			}
			$eventAge = $now - (int) $event['created_at'];
			if ((int) $event['posted_interest'] === 1 && (int) $event['posted_talks'] === 0 && $eventAge >= 86400 && (string) $event['status'] === 'open') {
				self::publishRealEventRumor($websoccer, $db, $context, 'hit_talks', $journalist);
				$db->queryUpdate(array('posted_talks' => '1', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
			}
			if ((int) $event['posted_talks'] === 1 && (int) $event['posted_herewego'] === 0 && $eventAge >= 172800 && (string) $event['status'] === 'open' && (int) $event['posted_near_done'] === 0) {
				self::publishRealEventRumor($websoccer, $db, $context, 'hit_near_done', $journalist);
				$db->queryUpdate(array('posted_near_done' => '1', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
			}
			if ((string) $event['status'] === 'accepted' && (int) $event['posted_herewego'] === 0) {
				$buyingClubId = (int) $event['target_verein_id'];
				if (self::isPlayerAtBuyingClub($player, $buyingClubId)) {
					self::publishRealEventRumor($websoccer, $db, $context, 'hit_herewego', $journalist);
					$db->queryUpdate(
						array('posted_herewego' => '1', 'status' => 'closed', 'updated_at' => (string) $now),
						self::T_RUMOR_EVENT,
						'id = %d',
						$eventId
					);
				} else {
					$db->queryUpdate(
						array('status' => 'open', 'updated_at' => (string) $now),
						self::T_RUMOR_EVENT,
						'id = %d',
						$eventId
					);
				}
				continue;
			}

			if ((string) $event['status'] === 'open' && $eventAge >= 172800) {
				$isLoan = ((string) ($event['event_type'] ?? '') === 'loan_offer');
				$isRealOffer = self::isRealTransferOfferEvent($event);
				if ($eventAge >= 259200) {
					if ($isRealOffer) {
						self::publishRealEventRumor($websoccer, $db, $context, $isLoan ? 'loan_failed' : 'transfer_failed', $journalist);
						$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
						continue;
					}
					$outcome = self::pickOutcomeForJournalist($journalist);
					if ($outcome === 'success') {
						self::publishRealEventRumor($websoccer, $db, $context, 'hit_herewego', $journalist);
						$db->queryUpdate(array('posted_herewego' => '1', 'status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
						continue;
					}
					if ($outcome === 'failed') {
						self::publishRealEventRumor($websoccer, $db, $context, $isLoan ? 'loan_failed' : 'transfer_failed', $journalist);
						$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
						continue;
					}
					if ($outcome === 'delayed') {
						self::publishRealEventRumor($websoccer, $db, $context, 'talks_delayed', $journalist);
						$db->queryUpdate(array('status' => 'delayed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
						continue;
					}
					self::publishRealEventRumor($websoccer, $db, $context, 'player_rejected', $journalist);
					$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
					continue;
				}
			}
			if ((string) $event['status'] === 'delayed' && $eventAge >= 518400) {
				self::publishRealEventRumor($websoccer, $db, $context, $isLoan ? 'loan_failed' : 'transfer_failed', $journalist);
				$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::T_RUMOR_EVENT, 'id = %d', $eventId);
				continue;
			}
		}
		$r->free();
	}

	private static function getTransferOfferRow(DbConnection $db, $offerId) {
		$offerId = (int) $offerId;
		if ($offerId < 1) {
			return NULL;
		}
		$r = $db->querySelect('*', 'transfer_offer', 'id = %d', $offerId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	private static function isRealTransferOfferEvent(array $event) {
		return (int) ($event['offer_id'] ?? 0) > 0;
	}

	private static function isPlayerAtBuyingClub(array $player, $buyingClubId) {
		$buyingClubId = (int) $buyingClubId;
		if ($buyingClubId < 1) {
			return false;
		}
		$currentClubId = (int) ($player['team_id'] ?? 0);
		if ($currentClubId < 1) {
			$currentClubId = (int) ($player['verein_id'] ?? 0);
		}
		return $currentClubId === $buyingClubId;
	}

	private static function isOfferAlreadyAccepted(DbConnection $db, $offerId) {
		$offerId = (int) $offerId;
		if ($offerId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('status', self::T_RUMOR_EVENT, 'offer_id = %d ORDER BY id DESC', $offerId, 1);
		$row = $r->fetch_array();
		$r->free();
		return ($row && (string) ($row['status'] ?? '') === 'accepted');
	}

	private static function buildPlayerNameForRumor(array $player) {
		$kunstname = isset($player['player_pseudonym']) ? trim((string) $player['player_pseudonym']) : '';
		if (strlen($kunstname)) {
			return $kunstname;
		}
		return trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
	}

	private static function publishRealEventRumor(WebSoccer $websoccer, DbConnection $db, array $context, $eventKey, $journalist = NULL) {
		if (!$journalist) {
			$journalist = self::pickJournalistForEvent($db);
		}
		if (!$journalist) {
			return;
		}
		if (self::isProToOwnReserveRumorTarget($db, (int) ($context['source_verein_id'] ?? 0), (int) ($context['target_verein_id'] ?? 0))) {
			return;
		}
		$quality = self::pickRealRumorQuality($eventKey, $journalist);
		$templateKey = $eventKey . '_' . $quality;
		if ($eventKey === 'hit_herewego') {
			$templateKey = 'hit_herewego';
			$quality = 'insider';
		}
		$template = self::pickRumorTemplate($db, $templateKey);
		if (!strlen($template)) {
			$template = self::pickRumorTemplate($db, $eventKey);
		}
		if (!strlen($template)) {
			$template = self::getDefaultRealEventTemplate($eventKey);
		}
		if (!strlen($template)) {
			return;
		}
		$text = strtr($template, array(
			'{spieler}' => $context['player_name'],
			'{sp1}' => $context['player_name'],
			'{verein_alt}' => $context['source_name'],
			'{ma2}' => $context['source_name'],
			'{verein_neu}' => $context['target_name'],
			'{ma1}' => $context['target_name'],
		));
		$offerId = (int) ($context['offer_id'] ?? 0);
		if ($offerId > 0 && self::transferOfferHasPlayerExchange($db, $offerId)) {
			if (stripos($text, 'tausch') === false && stripos($text, 'spieler') === false) {
				$text .= ' (inkl. Spielertausch)';
			}
		}
		if ($eventKey === 'hit_herewego' && stripos($text, 'HERE WE GO') === FALSE) {
			$text = '✅ HERE WE GO! ' . $text;
		}
		$acc = ($quality === 'insider') ? mt_rand(78, 96) : (($quality === 'normal') ? mt_rand(55, 75) : mt_rand(35, 55));
		self::createRumorPost(
			$db,
			(int) $context['source_verein_id'],
			(int) $journalist['id'],
			$eventKey,
			(int) $context['player_id'],
			(int) $context['target_verein_id'],
			$text,
			$acc,
			$websoccer->getNowAsTimestamp(),
			$quality
		);
	}

	private static function hasRecentRumorPost(DbConnection $db, $rumorType, $playerId, $targetVereinId, $withinSeconds = 3600) {
		$rumorType = trim((string) $rumorType);
		$playerId = (int) $playerId;
		$targetVereinId = (int) $targetVereinId;
		$withinSeconds = max(60, (int) $withinSeconds);
		if ($rumorType === '' || $playerId < 1) {
			return false;
		}
		$since = (function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time()) - $withinSeconds;
		$r = $db->querySelect(
			'id',
			self::T_POST,
			"rumor_type = '%s' AND player_id = %d AND target_verein_id = %d AND created_at >= %d",
			array($rumorType, $playerId, $targetVereinId, $since),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return ($row && (int) ($row['id'] ?? 0) > 0);
	}

	private static function transferOfferHasPlayerExchange(DbConnection $db, $offerId) {
		$offer = self::getTransferOfferRow($db, $offerId);
		if (!$offer) {
			return false;
		}
		if (class_exists('DirectTransfersDataService')) {
			$ids = DirectTransfersDataService::exchangeIdsFromOfferRow($offer);
			if (count($ids['out'] ?? array()) || count($ids['in'] ?? array())) {
				return true;
			}
		}
		$raw = trim((string) ($offer['exchange_payload'] ?? ''));
		return strlen($raw) > 2;
	}

	private static function pickJournalistForEvent(DbConnection $db) {
		self::ensureSchema($db);
		$list = array();
		$r = $db->querySelect('*', self::T_JOURNALIST, 'enabled = 1 ORDER BY activity DESC, credibility DESC');
		while ($row = $r->fetch_array()) {
			$weight = max(1, (int) $row['activity']);
			if ((string) ($row['source_type'] ?? '') === 'insider') {
				$weight += 20;
			}
			for ($i = 0; $i < $weight; $i += 10) {
				$list[] = $row;
			}
		}
		$r->free();
		if (!count($list)) {
			$r = $db->querySelect('*', self::T_JOURNALIST, '1=1 ORDER BY id ASC', '', 1);
			$row = $r->fetch_array();
			$r->free();
			return $row ? $row : NULL;
		}
		return $list[array_rand($list)];
	}

	private static function pickRealRumorQuality($eventKey, $journalist = NULL) {
		if ($eventKey === 'hit_herewego') {
			return 'insider';
		}
		$profile = self::getJournalistProfile($journalist);
		$wInsider = (int) ($profile['quality_insider'] ?? 0);
		$wNormal = (int) ($profile['quality_normal'] ?? 0);
		$wSpec = (int) ($profile['quality_spec'] ?? 0);
		$total = max(1, $wInsider + $wNormal + $wSpec);
		$roll = mt_rand(1, $total);
		if ($roll <= $wInsider) {
			return 'insider';
		}
		if ($roll <= ($wInsider + $wNormal)) {
			return 'normal';
		}
		return 'spec';
	}

	private static function getJournalistProfile($journalist) {
		$sourceType = strtolower(trim((string) ($journalist['source_type'] ?? 'mixed')));
		if ($sourceType === 'insider') {
			return array(
				'success' => self::getRumorWeightFromConfig('social_feed_profile_insider_success_pct', 55),
				'failed' => self::getRumorWeightFromConfig('social_feed_profile_insider_failed_pct', 25),
				'delayed' => self::getRumorWeightFromConfig('social_feed_profile_insider_delayed_pct', 12),
				'rejected' => self::getRumorWeightFromConfig('social_feed_profile_insider_rejected_pct', 8),
				'quality_insider' => self::getRumorWeightFromConfig('social_feed_profile_insider_quality_insider_pct', 72),
				'quality_normal' => self::getRumorWeightFromConfig('social_feed_profile_insider_quality_normal_pct', 22),
				'quality_spec' => self::getRumorWeightFromConfig('social_feed_profile_insider_quality_spec_pct', 6),
			);
		}
		if ($sourceType === 'boulevard') {
			return array(
				'success' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_success_pct', 25),
				'failed' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_failed_pct', 45),
				'delayed' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_delayed_pct', 20),
				'rejected' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_rejected_pct', 10),
				'quality_insider' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_quality_insider_pct', 30),
				'quality_normal' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_quality_normal_pct', 30),
				'quality_spec' => self::getRumorWeightFromConfig('social_feed_profile_boulevard_quality_spec_pct', 40),
			);
		}
		return array(
			'success' => self::getRumorWeightFromConfig('social_feed_profile_mixed_success_pct', 40),
			'failed' => self::getRumorWeightFromConfig('social_feed_profile_mixed_failed_pct', 35),
			'delayed' => self::getRumorWeightFromConfig('social_feed_profile_mixed_delayed_pct', 15),
			'rejected' => self::getRumorWeightFromConfig('social_feed_profile_mixed_rejected_pct', 10),
			'quality_insider' => self::getRumorWeightFromConfig('social_feed_profile_mixed_quality_insider_pct', 55),
			'quality_normal' => self::getRumorWeightFromConfig('social_feed_profile_mixed_quality_normal_pct', 30),
			'quality_spec' => self::getRumorWeightFromConfig('social_feed_profile_mixed_quality_spec_pct', 15),
		);
	}

	private static function pickOutcomeForJournalist($journalist) {
		$p = self::getJournalistProfile($journalist);
		$total = max(1, (int) $p['success'] + (int) $p['failed'] + (int) $p['delayed'] + (int) $p['rejected']);
		$roll = mt_rand(1, $total);
		$cutSuccess = (int) $p['success'];
		$cutFailed = $cutSuccess + (int) $p['failed'];
		$cutDelayed = $cutFailed + (int) $p['delayed'];
		if ($roll <= $cutSuccess) {
			return 'success';
		}
		if ($roll <= $cutFailed) {
			return 'failed';
		}
		if ($roll <= $cutDelayed) {
			return 'delayed';
		}
		return 'rejected';
	}

	private static function getRumorWeightFromConfig($configKey, $defaultValue) {
		$value = (int) $defaultValue;
		if (function_exists('getConfig')) {
			try {
				$cfg = getConfig($configKey, (string) $defaultValue);
				if ($cfg !== NULL && $cfg !== '') {
					$value = (int) $cfg;
				}
			} catch (Exception $e) {
				// keep default
			}
		}
		if ($value < 0) {
			return 0;
		}
		if ($value > 1000) {
			return 1000;
		}
		return $value;
	}

	private static function resolveEventJournalist(DbConnection $db, array $event) {
		$jid = (int) ($event['journalist_id'] ?? 0);
		if ($jid > 0) {
			$r = $db->querySelect('*', self::T_JOURNALIST, 'id = %d AND enabled = 1', $jid, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row) {
				return $row;
			}
		}
		$journalist = self::pickJournalistForEvent($db);
		if ($journalist && (int) ($event['id'] ?? 0) > 0) {
			$db->queryUpdate(
				array('journalist_id' => (string) (int) $journalist['id']),
				self::T_RUMOR_EVENT,
				'id = %d',
				(int) $event['id']
			);
		}
		return $journalist;
	}

	public static function generateDailyRumors(WebSoccer $websoccer, DbConnection $db, $minPerDay = 3, $maxPerDay = 10) {
		require_once __DIR__.'/MediaNewsroomService.class.php';
		if (MediaNewsroomService::ready($db)) return 0;
		self::ensureSchema($db);
		$now = $websoccer->getNowAsTimestamp();
		$dayKey = (string) floor($now / 86400);
		$r = $db->querySelect('meta_value', self::T_RUMOR_META, 'meta_key = \'last_rumor_day\'', '', 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && (string) $row['meta_value'] === $dayKey) {
			return 0;
		}
		$count = mt_rand(max(1, (int) $minPerDay), max((int) $minPerDay, (int) $maxPerDay));
		$written = 0;
		for ($i = 0; $i < $count; $i++) {
			if (self::createSingleRumor($websoccer, $db, $now)) {
				$written++;
			}
		}
		$exists = $db->querySelect('meta_key', self::T_RUMOR_META, 'meta_key = \'last_rumor_day\'', '', 1);
		$has = $exists->fetch_array();
		$exists->free();
		if ($has) {
			$db->queryUpdate(array('meta_value' => $dayKey), self::T_RUMOR_META, 'meta_key = \'%s\'', 'last_rumor_day');
		} else {
			$db->queryInsert(array('meta_key' => 'last_rumor_day', 'meta_value' => $dayKey), self::T_RUMOR_META);
		}
		return $written;
	}

	public static function processRumorSchedule(WebSoccer $websoccer, DbConnection $db, $minPerDay = 3, $maxPerDay = 10) {
		require_once __DIR__.'/MediaNewsroomService.class.php';
		if (MediaNewsroomService::ready($db) || MediaNewsroomService::isNight($websoccer->getNowAsTimestamp())) return 0;
		self::ensureSchema($db);
		$now = $websoccer->getNowAsTimestamp();
		$dayKey = (string) floor($now / 86400);
		$state = self::getRumorScheduleState($db);

		$min = max(1, (int) $minPerDay);
		$max = max($min, (int) $maxPerDay);

		if ((string) ($state['day'] ?? '') !== $dayKey) {
			$state['day'] = $dayKey;
			$state['remaining'] = mt_rand($min, $max);
			$state['next_at'] = self::computeNextRumorTimestamp($now, max(1, (int) $state['remaining']));
			self::saveRumorScheduleState($db, $state);
		}

		$remaining = max(0, (int) ($state['remaining'] ?? 0));
		if ($remaining < 1) {
			return 0;
		}
		if ((int) ($state['next_at'] ?? 0) > $now) {
			return 0;
		}
		if (!self::createSingleRumor($websoccer, $db, $now)) {
			$state['next_at'] = self::computeRetryRumorTimestamp($now);
			self::saveRumorScheduleState($db, $state);
			return 0;
		}

		$remaining--;
		$state['remaining'] = $remaining;
		$dayEndTs = (((int) floor($now / 86400)) + 1) * 86400 - 1;
		if ($remaining > 0) {
			$state['next_at'] = self::computeNextRumorTimestamp($now, $remaining);
		} else {
			$state['next_at'] = $dayEndTs + 1;
		}
		self::saveRumorScheduleState($db, $state);
		return 1;
	}

	private static function getRumorDayPhase($ts) {
		$hour = (int) gmdate('G', (int) $ts);
		if ($hour >= 7 && $hour <= 22) {
			return 'day';
		}
		return 'night';
	}

	private static function computeRetryRumorTimestamp($nowTs) {
		if (self::getRumorDayPhase($nowTs) === 'day') {
			return (int) $nowTs + mt_rand(900, 3600);
		}
		return (int) $nowTs + mt_rand(3600, 10800);
	}

	private static function computeNextRumorTimestamp($nowTs, $remaining) {
		$nowTs = (int) $nowTs;
		$remaining = max(1, (int) $remaining);
		$dayEndTs = (((int) floor($nowTs / 86400)) + 1) * 86400 - 1;
		$window = max(900, $dayEndTs - $nowTs);
		$avg = max(900, (int) floor($window / $remaining));

		if (self::getRumorDayPhase($nowTs) === 'day') {
			$avg = max(1800, (int) round($avg * 0.85));
			$jitter = (int) floor($avg * 0.35);
			$minGap = max(1800, $avg - $jitter);
			$maxGap = max($minGap + 600, $avg + $jitter);
			return $nowTs + mt_rand($minGap, $maxGap);
		}

		// Nachts seltener: längere Abstände.
		$avg = max(3600, (int) round($avg * 1.60));
		$jitter = (int) floor($avg * 0.35);
		$minGap = max(3600, $avg - $jitter);
		$maxGap = max($minGap + 900, $avg + $jitter);
		return $nowTs + mt_rand($minGap, $maxGap);
	}

	private static function getRumorScheduleState(DbConnection $db) {
		$out = array('day' => '', 'remaining' => 0, 'next_at' => 0);
		$r = $db->querySelect('meta_key, meta_value', self::T_RUMOR_META, 'meta_key IN (\'rumor_schedule_day\',\'rumor_schedule_remaining\',\'rumor_schedule_next_at\')');
		while ($row = $r->fetch_array()) {
			$key = (string) ($row['meta_key'] ?? '');
			$val = (string) ($row['meta_value'] ?? '');
			if ($key === 'rumor_schedule_day') {
				$out['day'] = $val;
			} elseif ($key === 'rumor_schedule_remaining') {
				$out['remaining'] = (int) $val;
			} elseif ($key === 'rumor_schedule_next_at') {
				$out['next_at'] = (int) $val;
			}
		}
		$r->free();
		return $out;
	}

	private static function saveRumorScheduleState(DbConnection $db, array $state) {
		self::upsertRumorMetaValue($db, 'rumor_schedule_day', (string) ($state['day'] ?? ''));
		self::upsertRumorMetaValue($db, 'rumor_schedule_remaining', (string) max(0, (int) ($state['remaining'] ?? 0)));
		self::upsertRumorMetaValue($db, 'rumor_schedule_next_at', (string) max(0, (int) ($state['next_at'] ?? 0)));
	}

	private static function upsertRumorMetaValue(DbConnection $db, $key, $value) {
		$r = $db->querySelect('meta_key', self::T_RUMOR_META, 'meta_key = \'%s\'', $key, 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row) {
			$db->queryUpdate(array('meta_value' => (string) $value), self::T_RUMOR_META, 'meta_key = \'%s\'', $key);
		} else {
			$db->queryInsert(array('meta_key' => (string) $key, 'meta_value' => (string) $value), self::T_RUMOR_META);
		}
	}

	private static function createSingleRumor(WebSoccer $websoccer, DbConnection $db, $nowTs) {
		$candidate = self::pickRumorCandidatePlayer($websoccer, $db, $nowTs);
		if (!$candidate) {
			$candidate = self::pickRumorCandidatePlayerRelaxed($websoccer, $db, $nowTs);
		}
		if (!$candidate) {
			return FALSE;
		}
		$journalist = self::pickJournalistForCandidate($db, $candidate);
		if (!$journalist) {
			$journalist = self::pickJournalistForEvent($db);
		}
		if (!$journalist) {
			return FALSE;
		}
		$rumorType = (string) ($candidate['detected_type'] ?? '');
		if ($rumorType === '') {
			$rumorType = self::detectRumorType($candidate);
		}
		if ($rumorType === NULL || $rumorType === '') {
			$rumorType = self::detectRumorTypeFallback($candidate);
		}
		$targetClub = self::pickTargetClub($db, $candidate, $rumorType);
		if (!$targetClub) {
			return FALSE;
		}
		$template = self::pickRumorTemplate($db, $rumorType);
		if (!strlen($template)) {
			return FALSE;
		}
		$text = self::renderRumorText($template, $candidate, $targetClub);
		$accMin = max(30, min(50, (int) $journalist['credibility'] - 20));
		$accMax = max($accMin, min(95, (int) $journalist['credibility'] + 5));
		$accuracy = mt_rand($accMin, $accMax);
		// Fiktive Gerüchte: keine vorgetäuschten „Here we go“-Bestätigungen.
		$postId = self::createRumorPost(
			$db,
			(int) $candidate['verein_id'],
			(int) $journalist['id'],
			$rumorType,
			(int) $candidate['id'],
			(int) $targetClub['id'],
			$text,
			$accuracy,
			$nowTs
		);
		$exists = $db->querySelect('player_id', self::T_RUMOR_STATE, 'player_id = %d', (int) $candidate['id'], 1);
		$state = $exists->fetch_array();
		$exists->free();
		$values = array('last_rumor_at' => (string) $nowTs, 'active_post_id' => (string) $postId);
		if ($state) {
			$db->queryUpdate($values, self::T_RUMOR_STATE, 'player_id = %d', (int) $candidate['id']);
		} else {
			$values['player_id'] = (string) (int) $candidate['id'];
			$values['last_known_verein_id'] = (string) (int) $candidate['verein_id'];
			$values['transfer_sa_spiele'] = (string) (int) ($candidate['sa_spiele'] ?? 0);
			$db->queryInsert($values, self::T_RUMOR_STATE);
		}
		return TRUE;
	}

	private static function pickRumorCandidatePlayer(WebSoccer $websoccer, DbConnection $db, $nowTs) {
		$cooldown = 3 * 86400;
		$sql = 'SELECT P.id, P.vorname, P.nachname, P.kunstname, P.verein_id, P.verein_id AS origin_verein_id, P.position, P.age, P.vertrag_spiele,
				P.st_spiele, P.sa_spiele, P.st_tore, P.st_assists, P.w_staerke, P.marktwert, P.team_type AS player_team_type,
				V.name AS verein_name, V.strength AS verein_strength, V.finanz_budget, V.liga_id, V.team_type AS club_team_type, V.is_reserve,
				L.land AS liga_land
			FROM spieler AS P
			INNER JOIN verein AS V ON V.id = P.verein_id
			LEFT JOIN liga AS L ON L.id = V.liga_id
			LEFT JOIN ' . self::T_RUMOR_STATE . ' AS RS ON RS.player_id = P.id
			WHERE V.status = \'1\'
			  AND V.nationalteam = \'0\'
			  AND P.verein_id IS NOT NULL
			  AND P.verein_id > 0
			  AND P.status = \'1\'
			  AND P.transfermarkt = \'0\'
			  AND COALESCE(L.visibility_mode, \'active\') = \'active\'
			  AND (RS.last_rumor_at IS NULL OR RS.last_rumor_at < ' . (int) ($nowTs - $cooldown) . ')
			ORDER BY RAND() LIMIT 120';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return NULL;
		}
		$candidates = array();
		while ($row = $res->fetch_assoc()) {
			if (!self::passesTransferCooldown($websoccer, $db, $row)) {
				continue;
			}
			$type = self::detectRumorType($row);
			if ($type !== NULL) {
				$row['detected_type'] = $type;
				$weight = 10;
				$clubType = strtolower((string) ($row['club_team_type'] ?? 'first'));
				$playerType = strtolower((string) ($row['player_team_type'] ?? 'first'));
				if ($clubType === 'first') { $weight += 6; } else { $weight += 4; }
				if ($playerType === 'first') { $weight += 5; } else { $weight += 4; }
				$mv = (int) ($row['marktwert'] ?? 0);
				if ($mv > 0 && $mv < 3000000) { $weight += 5; } // bench/depth profile
				$str = (int) ($row['verein_strength'] ?? 50);
				if ($str <= 55) { $weight += 4; } // underdogs appear more often
				if ((int) ($row['is_reserve'] ?? 0) === 1) { $weight += 3; }
				$row['_pick_weight'] = max(1, $weight);
				$candidates[] = $row;
			}
		}
		$res->free();
		if (!count($candidates)) {
			return NULL;
		}
		return self::pickWeightedAssocRow($candidates, '_pick_weight');
	}

	private static function getRumorCooldownMatchThreshold(WebSoccer $websoccer, $configKey, $defaultValue, $minValue, $maxValue) {
		$value = (int) $defaultValue;
		try {
			$cfg = $websoccer->getConfig($configKey);
			if ($cfg !== NULL && $cfg !== '') {
				$value = (int) $cfg;
			}
		} catch (Exception $e) {
		}
		if ($value < (int) $minValue) {
			$value = (int) $minValue;
		}
		if ($value > (int) $maxValue) {
			$value = (int) $maxValue;
		}
		return $value;
	}

	private static function passesTransferCooldown(WebSoccer $websoccer, DbConnection $db, array $playerRow) {
		$playerId = (int) ($playerRow['id'] ?? 0);
		$currentVerein = (int) ($playerRow['verein_id'] ?? 0);
		$currentSaSpiele = (int) ($playerRow['sa_spiele'] ?? 0);
		if ($playerId < 1 || $currentVerein < 1) {
			return FALSE;
		}
		$r = $db->querySelect('*', self::T_RUMOR_STATE, 'player_id = %d', $playerId, 1);
		$state = $r->fetch_array();
		$r->free();
		if (!$state) {
			return TRUE;
		}
		$lastKnownVerein = (int) ($state['last_known_verein_id'] ?? 0);
		$transferSaSpiele = (int) ($state['transfer_sa_spiele'] ?? 0);
		if ($lastKnownVerein > 0 && $lastKnownVerein !== $currentVerein) {
			$db->queryUpdate(
				array(
					'last_known_verein_id' => (string) $currentVerein,
					'transfer_sa_spiele' => (string) $currentSaSpiele
				),
				self::T_RUMOR_STATE,
				'player_id = %d',
				$playerId
			);
			return FALSE;
		}
		if ($lastKnownVerein < 1) {
			$db->queryUpdate(array('last_known_verein_id' => (string) $currentVerein), self::T_RUMOR_STATE, 'player_id = %d', $playerId);
		}
		$halfSeasonMatches = self::getRumorCooldownMatchThreshold(
			$websoccer,
			'social_feed_rumor_halfseason_matches',
			self::RUMOR_TRANSFER_HALF_SEASON_MATCHES,
			1,
			60
		);
		$fullSeasonMatches = self::getRumorCooldownMatchThreshold(
			$websoccer,
			'social_feed_rumor_fullseason_matches',
			self::RUMOR_TRANSFER_FULL_SEASON_MATCHES,
			max(2, $halfSeasonMatches),
			120
		);
		$playedSinceTransfer = max(0, $currentSaSpiele - $transferSaSpiele);
		$stSpiele = (int) ($playerRow['st_spiele'] ?? 0);
		$isNotPlaying = ($stSpiele <= 2);
		$relaxedHalf = max(1, (int) floor($halfSeasonMatches * 0.5));
		if ($playedSinceTransfer < $relaxedHalf) {
			return FALSE;
		}
		if (!$isNotPlaying && $playedSinceTransfer < max($relaxedHalf, (int) floor($fullSeasonMatches * 0.65))) {
			return FALSE;
		}
		return TRUE;
	}

	private static function detectRumorType(array $p) {
		$contract = isset($p['vertrag_spiele']) ? (int) $p['vertrag_spiele'] : 99;
		$stSp = max(0, (int) ($p['st_spiele'] ?? 0));
		$saSp = max(1, (int) ($p['sa_spiele'] ?? 0));
		$usage = min(100, (int) round(($stSp * 100.0) / $saSp));
		$age = (int) ($p['age'] ?? 26);
		$perf = ((int) ($p['st_tore'] ?? 0) + (int) ($p['st_assists'] ?? 0));
		$mv = (int) ($p['marktwert'] ?? 0);

		if ($contract > 0 && $contract <= 12) {
			return 'free';
		}
		if ($age <= 23 && ($usage <= 50 || $stSp <= 3)) {
			return 'loan';
		}
		if ($usage <= 55 || $perf >= 6 || $mv >= 500000) {
			return 'transfer';
		}
		if ($age >= 30 || $contract <= 24) {
			return 'uncertain';
		}
		return NULL;
	}

	/** Fallback wenn die strengen Kriterien keinen Kandidaten liefern. */
	private static function detectRumorTypeFallback(array $p) {
		$types = array('transfer', 'transfer', 'loan', 'uncertain', 'free');
		return $types[array_rand($types)];
	}

	/**
	 * Lockerere Kandidatensuche (kürzerer Gerücht-Cooldown, ohne Transfer-Spiel-Cooldown).
	 */
	private static function pickRumorCandidatePlayerRelaxed(WebSoccer $websoccer, DbConnection $db, $nowTs) {
		$cooldown = 86400;
		$sql = 'SELECT P.id, P.vorname, P.nachname, P.kunstname, P.verein_id, P.verein_id AS origin_verein_id, P.position, P.age, P.vertrag_spiele,
				P.st_spiele, P.sa_spiele, P.st_tore, P.st_assists, P.w_staerke, P.marktwert, P.team_type AS player_team_type,
				V.name AS verein_name, V.strength AS verein_strength, V.finanz_budget, V.liga_id, V.team_type AS club_team_type, V.is_reserve,
				L.land AS liga_land
			FROM spieler AS P
			INNER JOIN verein AS V ON V.id = P.verein_id
			LEFT JOIN liga AS L ON L.id = V.liga_id
			LEFT JOIN ' . self::T_RUMOR_STATE . ' AS RS ON RS.player_id = P.id
			WHERE V.status = \'1\'
			  AND V.nationalteam = \'0\'
			  AND P.verein_id > 0
			  AND P.status = \'1\'
			  AND P.transfermarkt = \'0\'
			  AND COALESCE(L.visibility_mode, \'active\') = \'active\'
			  AND (RS.last_rumor_at IS NULL OR RS.last_rumor_at < ' . (int) ($nowTs - $cooldown) . ')
			ORDER BY RAND() LIMIT 40';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return NULL;
		}
		$row = $res->fetch_assoc();
		$res->free();
		if (!$row) {
			return NULL;
		}
		$row['detected_type'] = self::detectRumorTypeFallback($row);
		return $row;
	}

	/** Tagesplan für fiktive Gerüchte zurücksetzen (Admin). */
	public static function resetRumorScheduleForToday(DbConnection $db, $minPerDay = 3, $maxPerDay = 10) {
		self::ensureSchema($db);
		$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
		$dayKey = (string) floor($now / 86400);
		$min = max(1, (int) $minPerDay);
		$max = max($min, (int) $maxPerDay);
		$state = array(
			'day' => $dayKey,
			'remaining' => mt_rand($min, $max),
			'next_at' => $now,
		);
		self::saveRumorScheduleState($db, $state);
		return (int) $state['remaining'];
	}

	private static function pickJournalistForCandidate(DbConnection $db, array $candidate) {
		$res = $db->querySelect('*', self::T_JOURNALIST, 'enabled = 1 ORDER BY activity DESC, id ASC');
		$list = array();
		while ($row = $res->fetch_array()) {
			$ok = TRUE;
			$scope = (string) ($row['speciality_scope'] ?? 'all');
			$value = trim((string) ($row['speciality_value'] ?? ''));
			if ($scope === 'league' && strlen($value) && (int) $value !== (int) ($candidate['liga_id'] ?? 0)) {
				$ok = FALSE;
			}
			if ($scope === 'country' && strlen($value) && strcasecmp($value, (string) ($candidate['liga_land'] ?? '')) !== 0) {
				$ok = FALSE;
			}
			if ($ok) {
				$weight = max(1, (int) ($row['activity'] ?? 50));
				for ($i = 0; $i < $weight; $i += 10) {
					$list[] = $row;
				}
			}
		}
		$res->free();
		if (!count($list)) {
			return NULL;
		}
		return $list[array_rand($list)];
	}

	/**
	 * Keine Gerüchte „Profi → Reserve/II des gleichen Vereins“ (z. B. SGE → SGE II).
	 */
	private static function isProToOwnReserveRumorTarget(DbConnection $db, $fromClubId, $toClubId) {
		$fromClubId = (int) $fromClubId;
		$toClubId = (int) $toClubId;
		if ($fromClubId < 1 || $toClubId < 1 || $fromClubId === $toClubId) {
			return FALSE;
		}
		if (class_exists('ReserveTeamsDataService')) {
			ReserveTeamsDataService::ensureSchema($db);
		}
		$r = $db->querySelect('is_reserve, parent_club_id', 'verein', 'id = %d', $toClubId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return FALSE;
		}
		if ((int) ($row['is_reserve'] ?? 0) === 1 && (int) ($row['parent_club_id'] ?? 0) === $fromClubId) {
			return TRUE;
		}
		return FALSE;
	}

	private static function pickTargetClub(DbConnection $db, array $candidate, $rumorType) {
		if (class_exists('ReserveTeamsDataService')) {
			ReserveTeamsDataService::ensureSchema($db);
		}
		$originId = (int) $candidate['verein_id'];
		$originStrength = (int) ($candidate['verein_strength'] ?? 50);
		$playerStrength = (int) ($candidate['w_staerke'] ?? 50);
		$playerValue = (int) ($candidate['marktwert'] ?? 0);
		$land = (string) ($candidate['liga_land'] ?? '');
		$position = trim((string) ($candidate['position'] ?? ''));
		$sql = 'SELECT V.id, V.name, V.strength, V.finanz_budget, V.liga_id, L.land
				FROM verein AS V
				LEFT JOIN liga AS L ON L.id = V.liga_id
				WHERE V.status = \'1\'
				  AND V.nationalteam = \'0\'
				  AND COALESCE(L.visibility_mode, \'active\') = \'active\'
				  AND V.id <> ' . $originId . '
				  AND COALESCE(V.is_reserve, 0) = 0
				  AND COALESCE(V.team_type, \'first\') = \'first\'
				  AND (V.parent_club_id IS NULL OR V.parent_club_id = 0 OR V.parent_club_id <> ' . $originId . ')
				ORDER BY RAND() LIMIT 140';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return NULL;
		}
		$pool = array();
		while ($row = $res->fetch_assoc()) {
			$s = (int) ($row['strength'] ?? 0);
			$budget = (int) ($row['finanz_budget'] ?? 0);
			$requiredBudget = max(50000, (int) round($playerValue * (($rumorType === 'loan') ? 0.15 : (($rumorType === 'free') ? 0.05 : 0.65))));
			$budgetRatio = ($requiredBudget > 0) ? ($budget / $requiredBudget) : 1.0;
			$weight = 10.0;
			if ($budgetRatio >= 1.0) { $weight += 8.0; } else { $weight += max(0.5, $budgetRatio * 4.0); }
			$strDiff = $s - $originStrength;
			if ($strDiff >= -4) { $weight += 5.0; } else { $weight += max(0.5, 3.0 - (abs($strDiff) / 10.0)); }
			if ($playerStrength >= 78 && $s >= 60) { $weight += 3.0; }
			if ($land !== '' && (string) ($row['land'] ?? '') !== '' && strcasecmp($land, (string) $row['land']) === 0) { $weight += 2.0; }
			if (self::clubHasPositionNeed($db, (int) $row['id'], $position)) { $weight += 3.0; }
			if ($s <= 55) { $weight += 4.0; } // keep low clubs present
			if ($budget < 2000000) { $weight += 2.5; }
			$row['_pick_weight'] = max(1, (int) round($weight * 10));
			$pool[] = $row;
		}
		$res->free();
		if (!count($pool)) {
			return NULL;
		}
		return self::pickWeightedAssocRow($pool, '_pick_weight');
	}

	private static function clubHasPositionNeed(DbConnection $db, $clubId, $position) {
		if (!strlen($position)) {
			return TRUE;
		}
		$r = $db->querySelect('COUNT(*) AS c', 'spieler', 'verein_id = %d AND position = \'%s\' AND status = \'1\'', array((int) $clubId, $position), 1);
		$row = $r->fetch_array();
		$r->free();
		return ((int) ($row['c'] ?? 0)) < 6;
	}

	private static function pickWeightedAssocRow(array $rows, $weightKey) {
		if (!count($rows)) {
			return NULL;
		}
		$total = 0;
		foreach ($rows as $row) {
			$total += max(1, (int) ($row[$weightKey] ?? 1));
		}
		if ($total <= 0) {
			return $rows[array_rand($rows)];
		}
		$roll = mt_rand(1, $total);
		$acc = 0;
		foreach ($rows as $row) {
			$acc += max(1, (int) ($row[$weightKey] ?? 1));
			if ($roll <= $acc) {
				return $row;
			}
		}
		return $rows[array_rand($rows)];
	}

	private static function pickRumorTemplate(DbConnection $db, $rumorType) {
		$rows = array();
		$r = $db->querySelect('template_text', self::T_TEMPLATE, 'enabled = 1 AND rumor_type = \'%s\' ORDER BY RAND()', $rumorType);
		while ($row = $r->fetch_array()) {
			$rows[] = (string) $row['template_text'];
		}
		$r->free();
		if (count($rows)) {
			return $rows[0];
		}
		$r = $db->querySelect('template_text', self::T_TEMPLATE, 'enabled = 1 AND rumor_type = \'uncertain\' ORDER BY RAND()', '', 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (string) $row['template_text'] : '';
	}

	private static function renderRumorText($template, array $candidate, array $targetClub) {
		$playerName = trim((string) ($candidate['kunstname'] ?: ($candidate['vorname'] . ' ' . $candidate['nachname'])));
		$map = array(
			'{spieler}' => $playerName,
			'{verein_alt}' => (string) ($candidate['verein_name'] ?? ''),
			'{verein_neu}' => (string) ($targetClub['name'] ?? ''),
			'{sp1}' => $playerName,
			'{ma1}' => (string) ($targetClub['name'] ?? ''),
		);
		return strtr((string) $template, $map);
	}

	public static function createRumorPost(DbConnection $db, $originVereinId, $journalistId, $rumorType, $playerId, $targetVereinId, $text, $accuracy, $createdAt = NULL, $quality = 'normal') {
		require_once __DIR__.'/MediaNewsroomService.class.php';
		if (MediaNewsroomService::ready($db)) {
			$now=(int)getNowAsTimestamp(); $lock="CONCAT(LEFT(DATABASE(),40),':royal-media-social')";
			$got=$db->queryRows("SELECT GET_LOCK($lock,2) acquired");
			if ((int)($got[0]['acquired']??0)!==1) return 0;
			try {
				$rules=MediaNewsroomService::rules($db);
				if ($rules['editorial_paused'] || MediaNewsroomService::isNight($now,$rules['editorial_night_start'],$rules['editorial_night_end'])) return 0;
				$day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Berlin'))->setTime(0,0)->getTimestamp();
				$counts=$db->queryRows("SELECT COUNT(*) total,COALESCE(MAX(created_at),0) last FROM social_feed_post WHERE author_type='journalist' AND created_at BETWEEN $day AND $now")[0];
				if ((int)$counts['total']>=MediaNewsroomService::dailyLimits($db,$now)['social'] || $now-(int)$counts['last']<600) return 0;
				$mapped=$db->queryRows('SELECT J.id,J.persona_json FROM social_feed_journalist S JOIN media_journalist J ON J.id=S.media_journalist_id WHERE S.enabled=1 AND J.enabled=1 AND S.id='.(int)$journalistId);
				if (!$mapped) return 0;
				$persona=json_decode($mapped[0]['persona_json']??'',true)?:[];
				$weekly=$db->queryRows("SELECT COUNT(*) total FROM social_feed_post WHERE author_type='journalist' AND journalist_id=".(int)$journalistId.' AND created_at>='.($now-7*86400));
				if ((int)$weekly[0]['total']>=($persona['weekly_social']??3)) return 0;
				return self::createRumorPostNow($db,$originVereinId,$journalistId,$rumorType,$playerId,$targetVereinId,$text,$accuracy,$now,$quality);
			} finally { $db->queryRows("SELECT RELEASE_LOCK($lock)"); }
		}
		if (MediaNewsroomService::isNight((int)getNowAsTimestamp())) return 0;
		return self::createRumorPostNow($db,$originVereinId,$journalistId,$rumorType,$playerId,$targetVereinId,$text,$accuracy,$createdAt,$quality);
	}
	private static function createRumorPostNow(DbConnection $db, $originVereinId, $journalistId, $rumorType, $playerId, $targetVereinId, $text, $accuracy, $createdAt = NULL, $quality = 'normal') {
		// Rumor assets are bound by IDs. Never persist a player/club combination that
		// cannot be resolved; this prevents name-based picture or crest mix-ups later.
		$originVereinId = (int) $originVereinId;
		$targetVereinId = (int) $targetVereinId;
		$playerId = (int) $playerId;
		$journalistId = (int) $journalistId;
		if ($originVereinId < 1 || $journalistId < 1) {
			return 0;
		}
		$text = self::normalizeRumorText($text);
		if ($text === '' || preg_match('/\\{(?:spieler|verein_alt|verein_neu|sp1|ma1|ma2)\\}/i', $text)) {
			return 0;
		}
		$playerExists = true;
		$playerClubId = 0;
		if ($playerId > 0) {
			$playerResult = $db->querySelect('id,verein_id', 'spieler', 'id = %d', $playerId, 1);
			$playerRow = $playerResult->fetch_array();
			$playerResult->free();
			$playerExists = (bool) $playerRow;
			$playerClubId = $playerRow ? (int) ($playerRow['verein_id'] ?? 0) : 0;
		}
		$requestedClubIds = array($originVereinId);
		if ($targetVereinId > 0) {
			$requestedClubIds[] = $targetVereinId;
		}
		$clubResult = $db->querySelect('id', 'verein', 'id IN (' . implode(',', array_unique($requestedClubIds)) . ') AND status = 1');
		$clubIds = array();
		while ($clubRow = $clubResult->fetch_array()) {
			$clubIds[(int) $clubRow['id']] = true;
		}
		$clubResult->free();
		$journalistResult = $db->querySelect('id', self::T_JOURNALIST, 'id = %d AND enabled = 1', $journalistId, 1);
		$journalistExists = (bool) $journalistResult->fetch_array();
		$journalistResult->free();
		$allowedPlayerClubs = $targetVereinId > 0 ? array($originVereinId, $targetVereinId) : array($originVereinId);
		if (!$playerExists || ($playerId > 0 && !in_array($playerClubId, $allowedPlayerClubs, true))
				|| empty($clubIds[$originVereinId]) || ($targetVereinId > 0 && empty($clubIds[$targetVereinId])) || !$journalistExists) {
			return 0;
		}
		$createdAt = ($createdAt === NULL) ? getNowAsTimestamp() : (int) $createdAt;
		$db->queryInsert(array(
			'verein_id' => (string) (int) $originVereinId,
			'author_type' => 'journalist',
			'journalist_id' => (string) (int) $journalistId,
			'text' => $text,
			'rumor_type' => (string) $rumorType,
			'player_id' => (string) (int) $playerId,
			'target_verein_id' => (string) (int) $targetVereinId,
			'rumor_accuracy' => (string) max(0, min(100, (int) $accuracy)),
			'rumor_quality' => (string) $quality,
			'created_at' => (string) $createdAt
		), self::T_POST);
		$postId = (int) $db->getLastInsertedId();

		// Fanforum trigger: journalist rumors should be discussed in club forum as well.
		if (class_exists('FanForumService')) {
			try {
				FanForumService::onJournalistRumor($db, (int) $targetVereinId, (int) $originVereinId, (string) $text, (int) $createdAt);
			} catch (Throwable $e) {
				// fail open
			}
		}

		return $postId;
	}

	public static function utf8Safe($value) {
		return LeagueNewsDataService::utf8SafeForView($value);
	}

	public static function getJournalistPictureUrl(WebSoccer $websoccer, $pictureFile) {
		$f = trim((string) $pictureFile);
		if (!strlen($f)) {
			return '';
		}
		return rtrim($websoccer->getConfig('context_root'), '/') . '/uploads/rumorjournalist/' . $f;
	}

	public static function pullFlash(WebSoccer $websoccer) {
		if (!isset($_SESSION['social_feed_flash']) || !is_array($_SESSION['social_feed_flash'])) {
			return;
		}
		$f = $_SESSION['social_feed_flash'];
		unset($_SESSION['social_feed_flash']);
		$type = isset($f['type']) ? (string) $f['type'] : 'success';
		if ($type !== 'info' && $type !== 'success' && $type !== 'warning' && $type !== 'error') {
			$type = 'success';
		}
		$websoccer->addFrontMessage(new FrontMessage($type, (string) ($f['title'] ?? ''), (string) ($f['message'] ?? '')));
	}

	public static function setFlash($type, $title, $message = '') {
		$_SESSION['social_feed_flash'] = array('type' => $type, 'title' => $title, 'message' => $message);
	}

	/**
	 * @return array<int,string>
	 */
	public static function getBlockedPhrases(WebSoccer $websoccer) {
		try {
			$raw = (string) $websoccer->getConfig('social_feed_wordblock');
		} catch (Exception $e) {
			return array();
		}
		if (!strlen(trim($raw))) {
			return array();
		}
		$lines = preg_split('/\r\n|\r|\n/', $raw);
		$out = array();
		foreach ($lines as $line) {
			$t = trim($line);
			if (strlen($t)) {
				$out[] = mb_strtolower($t, 'UTF-8');
			}
		}
		return $out;
	}

	public static function textViolatesWordblock(WebSoccer $websoccer, $text) {
		$phrases = self::getBlockedPhrases($websoccer);
		if (!count($phrases)) {
			return FALSE;
		}
		$low = mb_strtolower((string) $text, 'UTF-8');
		foreach ($phrases as $p) {
			if ($p !== '' && mb_strpos($low, $p, 0, 'UTF-8') !== FALSE) {
				return TRUE;
			}
		}
		return FALSE;
	}

	public static function normalizeText($text, $max = NULL) {
		if ($max === NULL) {
			$max = self::MAX_TEXT;
		}
		$t = trim((string) $text);
		if (function_exists('mb_substr')) {
			if (mb_strlen($t, 'UTF-8') > $max) {
				$t = mb_substr($t, 0, $max, 'UTF-8');
			}
		} elseif (strlen($t) > $max) {
			$t = substr($t, 0, $max);
		}
		return $t;
	}

	/**
	 * Automatic rumor texts must also work on older database connections that
	 * cannot persist emoji characters. Keep user posts untouched, but remove
	 * decorative emoji from generated rumors before they become question marks.
	 */
	private static function normalizeRumorText($text) {
		$text = self::normalizeText($text);
		$text = preg_replace('/[\\x{2600}-\\x{27BF}\\x{10000}-\\x{10FFFF}]/u', '', $text);
		$text = preg_replace('/\\s{2,}/u', ' ', (string) $text);
		return trim((string) $text);
	}

	private static function cleanStoredRumorTextForView($text) {
		// Existing entries may already contain one question mark per lost emoji byte.
		return trim((string) preg_replace('/\\?{2,}\\s*/', '', (string) $text));
	}

	public static function userIsCommentBanned(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('banned_until', self::T_BAN, 'user_id = %d', $userId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return FALSE;
		}
		$until = (int) ($row['banned_until'] ?? 0);
		return $until > getNowAsTimestamp();
	}

	public static function userManagesClub(DbConnection $db, $userId, $vereinId) {
		$userId = (int) $userId;
		$vereinId = (int) $vereinId;
		if ($userId < 1 || $vereinId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('id', 'verein', 'id = %d AND user_id = %d AND status = 1 AND nationalteam != \'1\'', array($vereinId, $userId), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	/**
	 * Social Feed: erlaubt sowohl Verein als auch Nationalmannschaft (verein.nationalteam = '1').
	 */
	public static function userManagesVerein(DbConnection $db, $userId, $vereinId) {
		$userId = (int) $userId;
		$vereinId = (int) $vereinId;
		if ($userId < 1 || $vereinId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('id', 'verein', 'id = %d AND user_id = %d AND status = 1', array($vereinId, $userId), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	public static function createPost(DbConnection $db, WebSoccer $websoccer, $vereinId, $text, $linkUrlRaw = NULL, $linkLabelRaw = NULL, $feedCategory = 'social') {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$vereinId = (int) $vereinId;
		if (!self::userManagesVerein($db, $uid, $vereinId)) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$text = self::normalizeText($text);
		if (!strlen($text)) {
			throw new Exception(getMessage('social_feed_err_empty'));
		}
		if (self::textViolatesWordblock($websoccer, $text)) {
			throw new Exception(getMessage('social_feed_err_wordblock'));
		}
		$reference = MediaStreamService::articleReference($websoccer, (string)$linkUrlRaw);
		$linkUrl = self::normalizePostLinkUrl($linkUrlRaw !== NULL ? $linkUrlRaw : '', $websoccer);
		$linkLabel = '';
		if ($reference && $reference['page'] === 'club-news-details') {
			$article = MediaStreamService::publicClubArticle($db, $reference['id']);
			if (!$article || (int)$article['verein_id'] !== $vereinId) throw new Exception(getMessage('error_access_denied'));
			$linkUrl = '?page=club-news-details&id='.$reference['id'];
			$linkLabel = $article['title'];
		} elseif ($reference && $reference['page'] === 'media-center') {
			$article = MediaCenterDataService::getArticle($db, $reference['id']);
			if (!$article) throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
			$linkUrl = '?page=media-center&article='.$reference['id'];
			$linkLabel = $article['title'];
		} elseif ($linkUrl !== NULL) {
			$linkLabel = self::normalizeText($linkLabelRaw !== NULL ? (string) $linkLabelRaw : '', 120);
		} elseif ($linkUrlRaw !== NULL && strlen(trim((string) $linkUrlRaw))) {
			throw new Exception(getMessage('social_feed_err_bad_link'));
		}
		$now = $websoccer->getNowAsTimestamp();
		$insert = array(
			'verein_id' => (string) $vereinId,
			'text' => $text,
			'feed_category' => $feedCategory === 'club_news' ? 'club_news' : 'social',
			'created_at' => (string) $now,
		);
		if ($linkUrl !== NULL) {
			$insert['link_url'] = $linkUrl;
			$insert['link_label'] = $linkLabel;
		}
		$db->queryInsert($insert, self::T_POST);
		return (int) $db->getLastInsertedId();
	}

	/**
	 * Creates a system-generated club post without manager user permission checks.
	 * Intended for automated modules (e.g. stock market ticker).
	 */
	public static function createSystemPost(DbConnection $db, $vereinId, $text, $linkUrlRaw = NULL, $linkLabelRaw = NULL, $feedCategory = 'social', bool $uniqueLink = false) {
		self::ensureSchema($db);
		$vereinId = (int) $vereinId;
		if ($vereinId < 1) {
			return 0;
		}
		$club = $db->querySelect('id,status,nationalteam', 'verein', 'id = %d', $vereinId, 1);
		$crow = $club ? $club->fetch_array() : null;
		if ($club) {
			$club->free();
		}
		if (!$crow || (int) ($crow['status'] ?? 0) !== 1 || (string) ($crow['nationalteam'] ?? '0') === '1') {
			return 0;
		}
		$text = self::normalizeText($text);
		if (!strlen($text)) {
			return 0;
		}
		$linkUrl = NULL;
		$linkLabel = '';
		if ($linkUrlRaw !== NULL) {
			$raw = trim((string) $linkUrlRaw);
			if (preg_match('/^https?:\/\//i', $raw)) {
				$linkUrl = substr($raw, 0, 512);
				$linkLabel = self::normalizeText($linkLabelRaw !== NULL ? (string) $linkLabelRaw : '', 120);
			}
		}
		if ($uniqueLink && $linkUrl !== NULL) {
			$result = $db->querySelect('id',self::T_POST,"verein_id = %d AND link_url = '%s'",
				[$vereinId,$linkUrl],1);
			$existing = (int) ($result->fetch_assoc()['id'] ?? 0);
			$result->free();
			if ($existing) { return $existing; }
		}
		$insert = array(
			'verein_id' => (string) $vereinId,
			'text' => $text,
			'feed_category' => $feedCategory === 'club_news' ? 'club_news' : 'social',
			'created_at' => (string) getNowAsTimestamp(),
		);
		if ($linkUrl !== NULL) {
			$insert['link_url'] = $linkUrl;
			$insert['link_label'] = $linkLabel;
		}
		$db->queryInsert($insert, self::T_POST);
		return (int) $db->getLastInsertedId();
	}

	public static function createComment(DbConnection $db, WebSoccer $websoccer, $postId, $text) {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		if (self::userIsCommentBanned($db, $uid)) {
			throw new Exception(getMessage('social_feed_err_banned'));
		}
		$postId = (int) $postId;
		$post = self::getPostById($db, $postId);
		if (!$post) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$text = self::normalizeText($text);
		if (!strlen($text)) {
			throw new Exception(getMessage('social_feed_err_empty'));
		}
		if (self::textViolatesWordblock($websoccer, $text)) {
			throw new Exception(getMessage('social_feed_err_wordblock'));
		}
		$now = $websoccer->getNowAsTimestamp();
		$db->queryInsert(array(
			'post_id' => (string) $postId,
			'user_id' => (string) $uid,
			'text' => $text,
			'created_at' => (string) $now,
		), self::T_COMMENT);
		return (int) $db->getLastInsertedId();
	}

	public static function createClubReply(DbConnection $db, WebSoccer $websoccer, $commentId, $text) {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$commentId = (int) $commentId;
		$comment = self::getCommentById($db, $commentId);
		if (!$comment) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$post = self::getPostById($db, (int) $comment['post_id']);
		if (!$post) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$clubId = (int) $post['verein_id'];
		if (!self::userManagesVerein($db, $uid, $clubId)) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$existing = self::getReplyForComment($db, $commentId);
		if ($existing) {
			throw new Exception(getMessage('social_feed_err_reply_exists'));
		}
		$text = self::normalizeText($text);
		if (!strlen($text)) {
			throw new Exception(getMessage('social_feed_err_empty'));
		}
		if (self::textViolatesWordblock($websoccer, $text)) {
			throw new Exception(getMessage('social_feed_err_wordblock'));
		}
		$now = $websoccer->getNowAsTimestamp();
		$db->queryInsert(array(
			'comment_id' => (string) $commentId,
			'verein_id' => (string) $clubId,
			'text' => $text,
			'created_at' => (string) $now,
		), self::T_REPLY);
		return (int) $db->getLastInsertedId();
	}

	public static function toggleLike(DbConnection $db, WebSoccer $websoccer, $postId) {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$postId = (int) $postId;
		if (!self::getPostById($db, $postId)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$r = $db->querySelect('id', self::T_LIKE, 'post_id = %d AND user_id = %d', array($postId, $uid), 1);
		$row = $r->fetch_array();
		$r->free();
		$now = $websoccer->getNowAsTimestamp();
		if ($row) {
			$db->queryDelete(self::T_LIKE, 'id = %d', (int) $row['id']);
			return FALSE;
		}
		$db->queryInsert(array(
			'post_id' => (string) $postId,
			'user_id' => (string) $uid,
			'created_at' => (string) $now,
		), self::T_LIKE);
		return TRUE;
	}

	public static function toggleFollow(DbConnection $db, WebSoccer $websoccer, $vereinId) {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$vereinId = (int) $vereinId;
		$r = $db->querySelect('id', 'verein', 'id = %d AND status = 1', $vereinId, 1);
		if (!$r->fetch_array()) {
			$r->free();
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$r->free();
		$r = $db->querySelect('id', self::T_FOLLOW, 'user_id = %d AND verein_id = %d', array($uid, $vereinId), 1);
		$row = $r->fetch_array();
		$r->free();
		$now = $websoccer->getNowAsTimestamp();
		if ($row) {
			$db->queryDelete(self::T_FOLLOW, 'id = %d', (int) $row['id']);
			return FALSE;
		}
		$db->queryInsert(array(
			'user_id' => (string) $uid,
			'verein_id' => (string) $vereinId,
			'created_at' => (string) $now,
		), self::T_FOLLOW);
		return TRUE;
	}

	public static function deletePost(DbConnection $db, WebSoccer $websoccer, $postId) {
		self::ensureSchema($db);
		$postId = (int) $postId;
		$post = self::getPostById($db, $postId);
		if (!$post) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		$isAdmin = $websoccer->getUser()->isAdmin();
		if (!$isAdmin && !self::userManagesVerein($db, $uid, (int) $post['verein_id'])) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$comments = self::getCommentIdsForPost($db, $postId);
		foreach ($comments as $cid) {
			$db->queryDelete(self::T_REPLY, 'comment_id = %d', (int) $cid);
			$db->queryDelete(self::T_REPORT, 'comment_id = %d', (int) $cid);
			$db->queryDelete(self::T_COMMENT, 'id = %d', (int) $cid);
		}
		$db->queryDelete(self::T_LIKE, 'post_id = %d', $postId);
		$db->queryDelete(self::T_POST, 'id = %d', $postId);
	}

	public static function deleteComment(DbConnection $db, WebSoccer $websoccer, $commentId) {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$commentId = (int) $commentId;
		$c = self::getCommentById($db, $commentId);
		if (!$c) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$isAdmin = $websoccer->getUser()->isAdmin();
		$isOwner = ((int) ($c['user_id'] ?? 0) === $uid);
		if (!$isAdmin && !$isOwner) {
			throw new Exception(getMessage('error_access_denied'));
		}
		self::purgeCommentById($db, $commentId);
	}

	/**
	 * Admin (Backend): Kommentar inkl. Antwort und Meldungen entfernen.
	 */
	public static function purgeCommentById(DbConnection $db, $commentId) {
		self::ensureSchema($db);
		$commentId = (int) $commentId;
		$comment = self::getCommentById($db, $commentId);
		if (!$comment) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$db->queryDelete(self::T_REPLY, 'comment_id = %d', $commentId);
		$db->queryDelete(self::T_REPORT, 'comment_id = %d', $commentId);
		$db->queryDelete(self::T_COMMENT, 'id = %d', $commentId);
	}

	public static function reportComment(DbConnection $db, WebSoccer $websoccer, $commentId) {
		self::ensureSchema($db);
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$commentId = (int) $commentId;
		$comment = self::getCommentById($db, $commentId);
		if (!$comment) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if ((int) $comment['user_id'] === $uid) {
			throw new Exception(getMessage('social_feed_err_report_own'));
		}
		$r = $db->querySelect('id', self::T_REPORT, 'comment_id = %d AND reporter_user_id = %d', array($commentId, $uid), 1);
		if ($r->fetch_array()) {
			$r->free();
			throw new Exception(getMessage('social_feed_err_report_dup'));
		}
		$r->free();
		$now = $websoccer->getNowAsTimestamp();
		$db->queryInsert(array(
			'comment_id' => (string) $commentId,
			'reporter_user_id' => (string) $uid,
			'created_at' => (string) $now,
			'status' => '0',
		), self::T_REPORT);
	}

	public static function banUserHours(DbConnection $db, WebSoccer $websoccer, $targetUserId, $hours) {
		self::ensureSchema($db);
		$targetUserId = (int) $targetUserId;
		$hours = (int) $hours;
		if ($targetUserId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if ($hours < 1) {
			$hours = 24;
		}
		if ($hours > 8760) {
			$hours = 8760;
		}
		$until = $websoccer->getNowAsTimestamp() + $hours * 3600;
		$exists = $db->querySelect('user_id', self::T_BAN, 'user_id = %d', $targetUserId, 1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) {
			$db->queryUpdate(array(
				'banned_until' => (string) $until,
				'reason' => 'admin',
			), self::T_BAN, 'user_id = %d', $targetUserId);
		} else {
			$db->queryInsert(array(
				'user_id' => (string) $targetUserId,
				'banned_until' => (string) $until,
				'reason' => 'admin',
			), self::T_BAN);
		}
	}

	/** @return array<string,mixed>|NULL */
	public static function getPostById(DbConnection $db, $postId) {
		$r = $db->querySelect('*', self::T_POST, 'id = %d', (int) $postId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	/** @return array<string,mixed>|NULL */
	public static function getCommentById(DbConnection $db, $commentId) {
		$r = $db->querySelect('*', self::T_COMMENT, 'id = %d', (int) $commentId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	/** @return array<string,mixed>|NULL */
	public static function getReplyForComment(DbConnection $db, $commentId) {
		$r = $db->querySelect('*', self::T_REPLY, 'comment_id = %d', (int) $commentId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	/** @return array<int,int> */
	private static function getCommentIdsForPost(DbConnection $db, $postId) {
		$ids = array();
		$r = $db->querySelect('id', self::T_COMMENT, 'post_id = %d', (int) $postId);
		while ($row = $r->fetch_array()) {
			$ids[] = (int) $row['id'];
		}
		$r->free();
		return $ids;
	}

	/**
	 * @return array<int,int>
	 */
	public static function getFollowedVereinIds(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return array();
		}
		$ids = array();
		$r = $db->querySelect('verein_id', self::T_FOLLOW, 'user_id = %d', $userId);
		while ($row = $r->fetch_array()) {
			$ids[] = (int) $row['verein_id'];
		}
		$r->free();
		return $ids;
	}

	public static function userLikesPost(DbConnection $db, $userId, $postId) {
		$userId = (int) $userId;
		$postId = (int) $postId;
		if ($userId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('id', self::T_LIKE, 'post_id = %d AND user_id = %d', array($postId, $userId), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	public static function userFollowsVerein(DbConnection $db, $userId, $vereinId) {
		$userId = (int) $userId;
		$vereinId = (int) $vereinId;
		if ($userId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('id', self::T_FOLLOW, 'user_id = %d AND verein_id = %d', array($userId, $vereinId), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	/**
	 * @param array<int,int>|NULL $vereinFilter null = all; array of ids = following only
	 * @param int|NULL $singleVerein filter one club
	 * @return array<int,array<string,mixed>>
	 */
	public static function getPosts(WebSoccer $websoccer, DbConnection $db, $limit, $offset = 0, $vereinFilter = NULL, $searchVereinId = NULL, bool $savedOnly = false, string $textQuery = '', array $editorialAuthor = [], array $preferences = [], bool $clubNewsOnly = false) {
		self::ensureSchema($db);
		$limit = max(1, min(50, (int) $limit));
		$offset = max(0, (int) $offset);

		$whereParts = array('1=1');
		$params = array();
		if ($editorialAuthor) {
			$whereParts[] = "P.author_type='journalist'";
			if (!empty($editorialAuthor['journalist'])) {
				$whereParts[] = 'J.media_journalist_id = %d';
				$params[] = (int)$editorialAuthor['journalist'];
			} elseif (!empty($editorialAuthor['newsroom'])) {
				$whereParts[] = 'J.media_journalist_id IN (SELECT id FROM media_journalist WHERE newsroom_id = %d)';
				$params[] = (int)$editorialAuthor['newsroom'];
			}
		}
		if ($savedOnly) {
			$userId = (int)$websoccer->getUser()->id;
			if ($userId < 1 || !self::bookmarksAvailable($db)) return array();
			$whereParts[] = 'EXISTS (SELECT 1 FROM social_feed_bookmark B WHERE B.post_id=P.id AND B.user_id=%d)';
			$params[] = $userId;
		}

		if ($searchVereinId !== NULL && (int) $searchVereinId > 0) {
			$whereParts[] = 'P.verein_id = %d';
			$params[] = (int) $searchVereinId;
		}

		if ($textQuery !== '') {
			$whereParts[] = 'LOCATE(\'%s\',P.text)>0';
			$params[] = mb_substr($textQuery, 0, 100);
		}

		if (is_array($vereinFilter)) {
			if (!count($vereinFilter)) {
				return array();
			}
			$ids = array_map('intval', $vereinFilter);
			$ids = array_filter($ids, function ($x) { return $x > 0; });
			if (!count($ids)) {
				return array();
			}
			$whereParts[] = 'P.verein_id IN (' . implode(',', $ids) . ')';
		}

		if ($clubNewsOnly) $whereParts[] = "P.author_type='club' AND P.feed_category='club_news'";
		$mixFederation = !$clubNewsOnly && !$editorialAuthor && !$savedOnly && $textQuery === '' && $vereinFilter === null && $searchVereinId === null;
		$applyPreferences = ($preferences['scope_mode'] ?? 'all') === 'custom';
		$nativeOffset = ($mixFederation || $applyPreferences) ? 0 : $offset;
		$whereParts[] = "COALESCE(L.visibility_mode,'active') = 'active'";
		$whereSql = implode(' AND ', $whereParts).' ORDER BY P.created_at DESC,P.id DESC';
		if (!$applyPreferences) $whereSql .= ' LIMIT '.$nativeOffset.', '.($offset - $nativeOffset + $limit);

		$from = self::T_POST . ' AS P INNER JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id LEFT JOIN ' . self::T_JOURNALIST . ' AS J ON J.id = P.journalist_id';
		$cols = array(
			'P.id' => 'id',
			'P.verein_id' => 'verein_id',
			'P.text' => 'text',
			'P.link_url' => 'link_url',
			'P.link_label' => 'link_label',
			'P.feed_category' => 'feed_category',
			'P.created_at' => 'created_at',
			'V.name' => 'verein_name',
			'V.kurz' => 'verein_kurz',
			'V.bild' => 'verein_bild',
			'V.strength' => 'verein_strength',
			'V.finanz_budget' => 'verein_budget',
			'P.author_type' => 'author_type',
			'P.journalist_id' => 'journalist_id',
			'P.rumor_type' => 'rumor_type',
			'P.player_id' => 'player_id',
			'P.target_verein_id' => 'target_verein_id',
			'P.rumor_accuracy' => 'rumor_accuracy',
			'J.name' => 'journalist_name',
			'J.picture' => 'journalist_picture',
			'J.media_journalist_id' => 'media_journalist_id',
		);

		if (count($params)) {
			$r = $db->querySelect($cols, $from, $whereSql, $params);
		} else {
			$r = $db->querySelect($cols, $from, $whereSql);
		}
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();

		if ($mixFederation) {
			$rows = array_merge($rows, self::getFederationFeedRows($db, $applyPreferences ? 100 : $offset + $limit));
		}
		if ($applyPreferences) {
			$user = $websoccer->getUser();
			$rows = MediaPreferenceService::filterItems($db, $rows, $preferences, (int)$user->id, (int)$user->getClubId($websoccer, $db));
		}

		usort($rows, function ($a, $b) {
			$ta = (int) ($a['created_at'] ?? 0);
			$tb = (int) ($b['created_at'] ?? 0);
			if ($ta === $tb) {
				return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
			}
			return $tb <=> $ta;
		});
		$results = array_slice($rows, $offset - $nativeOffset, $limit);
		return array_map(static function (array $row) use ($websoccer, $db) {
			return self::enrichPostRow($websoccer, $db, $row);
		}, $results);
	}

	public static function bookmarksAvailable(DbConnection $db): bool {
		return (bool)$db->queryRows("SHOW TABLES LIKE 'social_feed_bookmark'");
	}

	public static function savedPostIds(DbConnection $db, int $userId, array $postIds): array {
		$postIds = array_filter(array_map('intval', $postIds), static fn($id) => $id > 0);
		if ($userId < 1 || !$postIds || !self::bookmarksAvailable($db)) return array();
		return array_map('intval', array_column($db->queryRows("SELECT post_id FROM social_feed_bookmark
			WHERE user_id=$userId AND post_id IN (" . implode(',', $postIds) . ')'), 'post_id'));
	}

	public static function setBookmark(WebSoccer $websoccer, DbConnection $db, int $postId, bool $save): void {
		$userId = (int)$websoccer->getUser()->id;
		if ($userId < 1 || $postId < 1 || !self::bookmarksAvailable($db)) {
			throw new ApplicationValidationException('Merkliste ist derzeit nicht verfügbar.');
		}
		if (!$save) {
			$db->connection->query("DELETE FROM social_feed_bookmark WHERE user_id=$userId AND post_id=$postId");
			return;
		}
		$now = (int)getNowAsTimestamp();
		$db->connection->query("INSERT INTO social_feed_bookmark (user_id,post_id,saved_at)
			SELECT $userId,P.id,$now FROM social_feed_post P JOIN verein V ON V.id=P.verein_id
			LEFT JOIN liga L ON L.id=V.liga_id WHERE P.id=$postId AND COALESCE(L.visibility_mode,'active')='active'
			ON DUPLICATE KEY UPDATE saved_at=social_feed_bookmark.saved_at");
	}

	private static function getFederationFeedRows(DbConnection $db, $limit) {
		if (!class_exists('FederationDataService')) {
			return array();
		}
		FederationDataService::ensureSchema($db);
		$allowedTemplateKeys = array(
			'insolvency_ultimatum_started',
			'insolvency_transfer_ban_imposed',
			'insolvency_administration',
			'sportgericht_points',
			'sportgericht_fine',
			'sportgericht_decision',
			'infrastructure_license_denied',
			'insolvency_transfer_ban_lifted',
			'insolvency_rescued',
			'competition_excluded',
			'investigation',
			'nationalteam_draw_wc',
			'nationalteam_draw_ec',
			'tv_rights_contract',
			'tv_rights_payout',
		);
		$escaped = array();
		foreach ($allowedTemplateKeys as $k) {
			$escaped[] = "'" . $db->connection->real_escape_string($k) . "'";
		}
		if (!count($escaped)) {
			return array();
		}
		$sql = "SELECT L.id, L.federation_id, L.federation_name, L.message_text, L.created_at, F.code AS federation_code
				FROM federation_event_log AS L
				LEFT JOIN federation AS F ON F.id = L.federation_id
				WHERE L.template_key IN (" . implode(',', $escaped) . ")
				ORDER BY L.created_at DESC,L.id ASC
				LIMIT " . max(1, min(100, (int) $limit));
		$res = $db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$out = array();
		while ($row = $res->fetch_assoc()) {
			$out[] = array(
				'id' => -(int) $row['id'],
				'verein_id' => 0,
				'text' => (string) ($row['message_text'] ?? ''),
				'link_url' => '',
				'link_label' => '',
				'feed_category' => 'social',
				'created_at' => (int) ($row['created_at'] ?? 0),
				'verein_name' => (string) ($row['federation_name'] ?? 'Verband'),
				'verein_kurz' => (string) ($row['federation_code'] ?? 'VB'),
				'verein_bild' => '',
				'author_type' => 'federation',
				'journalist_id' => 0,
				'rumor_type' => '',
				'player_id' => 0,
				'target_verein_id' => 0,
				'rumor_accuracy' => 0,
				'journalist_name' => '',
			);
		}
		$res->free();
		return $out;
	}

	public static function enrichPostRow(WebSoccer $websoccer, DbConnection $db, array $row) {
		$pid = (int) $row['id'];
		if (($row['author_type'] ?? '') === 'journalist' && trim((string) ($row['rumor_type'] ?? '')) !== '') {
			$row['text'] = self::cleanStoredRumorTextForView($row['text'] ?? '');
		}
		$originClubName = (string) ($row['verein_name'] ?? '');
		$row['link_url'] = isset($row['link_url']) ? (string) $row['link_url'] : '';
		$row['link_label'] = isset($row['link_label']) ? (string) $row['link_label'] : '';
		$reference = MediaStreamService::articleReference($websoccer, $row['link_url']);
		if ($reference) {
			$isClubArticle = $reference['page'] === 'club-news-details';
			$article = $isClubArticle ? MediaStreamService::publicClubArticle($db, $reference['id'])
				: MediaCenterDataService::getArticle($db, $reference['id']);
			$row['source_club_news_id'] = $isClubArticle ? $reference['id'] : 0;
			$row['link_url'] = $article ? $websoccer->getInternalUrl($reference['page'], $reference['key'].'='.$reference['id']) : '';
			$row['link_label'] = $article['title'] ?? '';
			if ($article && $isClubArticle) {
				$row['linked_article_cover'] = ClubNewsDataService::getHeroImageUrlForNews($websoccer, $db, $reference['id']);
			}
			if ($article && !$isClubArticle) {
				$row['media_newsroom_id'] = (int)$article['newsroom_id'];
				$row['media_newsroom_name'] = $article['newsroom_name'];
			}
		}

		$row['logo_url'] = LeagueNewsDataService::getClubPictureUrl($websoccer, $row['verein_bild'] ?? '');
		if (($row['author_type'] ?? 'club') === 'journalist') {
			$row['verein_name'] = (string) ($row['journalist_name'] ?: 'Journalist');
			$row['logo_url'] = self::getJournalistPictureUrl($websoccer, $row['journalist_picture'] ?? '');
		} elseif (($row['author_type'] ?? 'club') === 'federation') {
			$row['logo_url'] = '';
		}
		$row['like_count'] = self::countLikes($db, $pid);
		$row['comment_count'] = self::countComments($db, $pid);
		$row['player_asset'] = self::getPlayerAssetForPost($websoccer, $db, (int) ($row['player_id'] ?? 0));
		$row['target_club_asset'] = self::getClubAssetForPost($websoccer, $db, (int) ($row['target_verein_id'] ?? 0));
		$row['source_club_asset'] = array(
			'id' => (int) ($row['verein_id'] ?? 0),
			'name' => $originClubName,
			'logo_url' => LeagueNewsDataService::getClubPictureUrl($websoccer, $row['verein_bild'] ?? ''),
			'primary_rgb' => '35, 87, 217',
			'secondary_rgb' => '20, 48, 131',
		);
		$sourceTheme = self::getClubThemeForPost($db, (int) ($row['verein_id'] ?? 0));
		if ($sourceTheme) {
			$row['source_club_asset'] = array_merge($row['source_club_asset'], $sourceTheme);
		}
		$row['visual_template'] = self::resolveVisualTemplateForPost($row);
		$row['visual_state'] = self::resolveVisualStateForPost($row);
		$visualSeed = abs((int)crc32((string)($row['id'] ?? 0).'|'.(string)($row['player_id'] ?? 0).'|'.(string)($row['target_verein_id'] ?? 0).'|'.$row['visual_state']));
		$exactCounts = array('rumor'=>18, 'confirmed'=>9, 'failed'=>9, 'column'=>20, 'analysis'=>32);
		$exactCount = (int)($exactCounts[$row['visual_state']] ?? 0);
		$row['visual_asset_source'] = $exactCount > 0 ? 'exact' : 'none';
		$row['visual_asset_variant'] = $exactCount > 0 ? 1 + ($visualSeed % $exactCount) : 0;
		$row['visual_variant'] = ($row['visual_asset_variant'] > 0 && $row['visual_asset_variant'] % 2 === 0) ? 3 : 1;
		$row['visual_background_url'] = self::resolveVisualBackgroundUrl($websoccer, $row['visual_state'], $row);
		$row['asset_validation_ok'] = self::validatePostAssets($row);
		$reach = self::calculateAtmosphereCounts($row);
		$row['display_like_count'] = $reach['likes'] + (int) $row['like_count'];
		$row['display_comment_count'] = $reach['comments'] + (int) $row['comment_count'];
		$row['display_share_count'] = $reach['shares'];
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		$isNativePost = ($pid > 0);
		$row['liked_by_me'] = $isNativePost ? self::userLikesPost($db, $uid, $pid) : FALSE;
		$row['followed_by_me'] = ((int) ($row['verein_id'] ?? 0) > 0) ? self::userFollowsVerein($db, $uid, (int) $row['verein_id']) : FALSE;
		$handle = trim((string) ($row['verein_kurz'] ?? ''));
		if (($row['author_type'] ?? 'club') === 'journalist') {
			$handle = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($row['journalist_name'] ?? 'journalist'));
			$handle = strtolower(substr($handle, 0, 12));
		}
		if ($handle === '') {
			$handle = substr(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($row['verein_name'] ?? '')), 0, 8);
		}
		$row['handle'] = $handle;
		if (function_exists('mb_substr')) {
			$row['initials'] = mb_strtoupper(mb_substr($handle, 0, 2, 'UTF-8'), 'UTF-8');
		} else {
			$row['initials'] = strtoupper(substr($handle, 0, 2));
		}
		return $row;
	}

	private static function getPlayerAssetForPost(WebSoccer $websoccer, DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array();
		}
		$r = $db->querySelect('id,vorname,nachname,kunstname,picture,verein_id,position_main,nation,marktwert', 'spieler', 'id = %d', $playerId, 1);
		$p = $r->fetch_array();
		$r->free();
		if (!$p) {
			return array();
		}
		$name = trim((string) ($p['kunstname'] ?? ''));
		if ($name === '') {
			$name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
		}
		$picture = trim((string) ($p['picture'] ?? ''));
		return array(
			'id' => (int) $p['id'],
			'name' => $name,
			'picture_url' => $picture !== '' ? rtrim((string) $websoccer->getConfig('context_root'), '/') . '/uploads/player/' . $picture : '',
			'club_id' => (int) ($p['verein_id'] ?? 0),
			'position' => (string) ($p['position_main'] ?? ''),
			'nation' => (string) ($p['nation'] ?? ''),
			'market_value' => (int) ($p['marktwert'] ?? 0),
		);
	}

	private static function getClubAssetForPost(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		$r = $db->querySelect('id,name,kurz,bild,strength,finanz_budget', 'verein', 'id = %d AND status = 1', $clubId, 1);
		$c = $r->fetch_array();
		$r->free();
		if (!$c) {
			return array();
		}
		$asset = array(
			'id' => (int) $c['id'],
			'name' => (string) ($c['name'] ?? ''),
			'logo_url' => LeagueNewsDataService::getClubPictureUrl($websoccer, $c['bild'] ?? ''),
			'strength' => (int) ($c['strength'] ?? 0),
			'budget' => (int) ($c['finanz_budget'] ?? 0),
		);
		$theme = self::getClubThemeForPost($db, $clubId);
		return $theme ? array_merge($asset, $theme) : $asset;
	}

	private static function getClubThemeForPost(DbConnection $db, $clubId) {
		if ($clubId < 1 || !class_exists('TeamsDataService') || !TeamsDataService::hasClubColorColumns($db)) {
			return array();
		}
		$r = $db->querySelect('color_primary,color_secondary', 'verein', 'id = %d', (int) $clubId, 1);
		$c = $r->fetch_array();
		$r->free();
		if (!$c) {
			return array();
		}
		$theme = TeamsDataService::resolveClubTheme(array(
			'team_color_primary' => (string) ($c['color_primary'] ?? ''),
			'team_color_secondary' => (string) ($c['color_secondary'] ?? ''),
		));
		return !empty($theme['has_brand']) ? $theme : array();
	}

	private static function resolveVisualTemplateForPost(array $row) {
		$rumorType = trim((string) ($row['rumor_type'] ?? ''));
		$player = isset($row['player_asset']) && is_array($row['player_asset']) ? $row['player_asset'] : array();
		$transferTypes = array('transfer', 'loan', 'free', 'uncertain', 'hit_offer', 'hit_offer_insider', 'hit_offer_normal', 'hit_offer_spec', 'hit_talks', 'hit_talks_insider', 'hit_talks_normal', 'hit_talks_spec', 'hit_near_done', 'hit_herewego', 'transfer_failed', 'loan_failed', 'player_rejected', 'talks_delayed', 'accepted', 'transfer_done', 'confirmed');
		if ($rumorType !== '' && !empty($player['id']) && in_array($rumorType, $transferTypes, true)) {
			if (in_array($rumorType, array('hit_herewego', 'accepted', 'transfer_done', 'confirmed'), true)) {
				return 'social_transfer_confirmed';
			}
			if (in_array($rumorType, array('transfer_failed', 'loan_failed', 'player_rejected', 'contract_failed'), true)) {
				return 'social_transfer_failed';
			}
			$value = (int) ($player['market_value'] ?? 0);
			if ($value >= 80000000) {
				return 'social_transfer_premium';
			}
			return $value >= 20000000 ? 'social_transfer_standard' : 'social_transfer_compact';
		}
		if (!empty($player['id'])) {
			return 'social_player_update';
		}
		if (($row['author_type'] ?? '') === 'federation') {
			return 'social_federation';
		}
		return 'social_club_post';
	}

	private static function resolveVisualStateForPost(array $row) {
		$template = (string) ($row['visual_template'] ?? '');
		if ($template === 'social_transfer_confirmed') {
			return 'confirmed';
		}
		if ($template === 'social_transfer_failed') {
			return 'failed';
		}
		if (strpos($template, 'social_transfer_') === 0) return 'rumor';
		$text = strtolower((string)($row['text'] ?? ''));
		if (preg_match('/verletz|ausfall|comeback|rückkehr|rueckkehr|reha/', $text)) return 'injury';
		if (preg_match('/trainer|coach|entlass|verlängert|verlaengert/', $text)) return 'coach';
		if (preg_match('/kolumne|meinung|standpunkt|kommentar/', $text)) return 'column';
		if (preg_match('/analyse|taktik|formation|statistik/', $text)) return 'analysis';
		if (preg_match('/spielbericht|endstand|halbzeit|schlusspfiff|[0-9]+\s*:\s*[0-9]+/', $text)) return 'match-report';
		if (preg_match('/highlight|tor des tages|spieler des tages|best of/', $text)) return 'highlights';
		return 'general';
	}

	private static function resolveVisualBackgroundUrl(WebSoccer $websoccer, $state, array $row = array()) {
		$folders = array(
			'rumor' => 'transfer-rumor', 'confirmed' => 'transfer-confirmed', 'failed' => 'transfer-failed',
			'analysis' => 'analysis', 'match-report' => 'match-report', 'coach' => 'coach', 'injury' => 'injury',
			'highlights' => 'highlights', 'column' => 'column', 'general' => 'general',
		);
		if (!isset($folders[$state])) {
			return '';
		}
		$assetVariant = (int)($row['visual_asset_variant'] ?? 0);
		if ($assetVariant < 1) $assetVariant = 1;
		if (($row['visual_asset_source'] ?? '') === 'exact') {
			$variant = str_pad((string)$assetVariant, 2, '0', STR_PAD_LEFT);
			return rtrim((string) $websoccer->getConfig('context_root'), '/') . '/img/media-library/exact/' . $folders[$state] . '/' . $variant . '.webp';
		}
		return '';
	}

	private static function validatePostAssets(array $row) {
		if (($row['author_type'] ?? '') === 'federation') {
			return true;
		}
		if ((int) ($row['verein_id'] ?? 0) < 1) {
			return false;
		}
		if ((int) ($row['player_id'] ?? 0) > 0 && empty($row['player_asset']['id'])) {
			return false;
		}
		if ((int) ($row['target_verein_id'] ?? 0) > 0 && empty($row['target_club_asset']['id'])) {
			return false;
		}
		return true;
	}

	private static function calculateAtmosphereCounts(array $row) {
		$postId = abs((int) ($row['id'] ?? 0));
		$seed = abs((int) crc32($postId . '|' . (string) ($row['rumor_type'] ?? '') . '|' . (int) ($row['verein_id'] ?? 0)));
		$playerValue = (int) ($row['player_asset']['market_value'] ?? 0);
		$clubStrength = max((int) ($row['verein_strength'] ?? 0), (int) ($row['target_club_asset']['strength'] ?? 0));
		$clubBudget = max((int) ($row['verein_budget'] ?? 0), (int) ($row['target_club_asset']['budget'] ?? 0));
		$base = 45 + ($clubStrength * 4) + min(240, (int) floor($clubBudget / 1000000)) + min(1800, (int) floor($playerValue / 100000));
		if (trim((string) ($row['rumor_type'] ?? '')) !== '') {
			$base += 160 + ((int) ($row['rumor_accuracy'] ?? 0) * 3);
		}
		if (($row['visual_template'] ?? '') === 'social_transfer_confirmed') {
			$base = (int) round($base * 1.8);
		}
		$likes = max(20, (int) round($base * (0.78 + (($seed % 45) / 100))));
		$comments = max(2, (int) round($likes * (0.055 + (($seed % 7) / 100))));
		$shares = max(1, (int) round($likes * (0.025 + (($seed % 5) / 100))));
		return array('likes' => $likes, 'comments' => $comments, 'shares' => $shares);
	}

	/** @return array<string,mixed>|NULL */
	public static function getPostForView(WebSoccer $websoccer, DbConnection $db, $postId) {
		self::ensureSchema($db);
		$postId = (int) $postId;
		$from = self::T_POST . ' AS P INNER JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id=V.liga_id LEFT JOIN ' . self::T_JOURNALIST . ' AS J ON J.id = P.journalist_id';
		$cols = array(
			'P.id' => 'id',
			'P.verein_id' => 'verein_id',
			'P.text' => 'text',
			'P.link_url' => 'link_url',
			'P.link_label' => 'link_label',
			'P.created_at' => 'created_at',
			'V.name' => 'verein_name',
			'V.kurz' => 'verein_kurz',
			'V.bild' => 'verein_bild',
			'P.author_type' => 'author_type',
			'P.journalist_id' => 'journalist_id',
			'P.rumor_type' => 'rumor_type',
			'P.player_id' => 'player_id',
			'P.target_verein_id' => 'target_verein_id',
			'P.rumor_accuracy' => 'rumor_accuracy',
			'J.name' => 'journalist_name',
			'J.picture' => 'journalist_picture',
			'J.media_journalist_id' => 'media_journalist_id',
		);
		$r = $db->querySelect($cols, $from, "P.id = %d AND COALESCE(L.visibility_mode,'active') = 'active'", $postId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return NULL;
		}
		return self::enrichPostRow($websoccer, $db, $row);
	}

	public static function countLikes(DbConnection $db, $postId) {
		$r = $db->connection->query('SELECT COUNT(*) AS c FROM `' . self::T_LIKE . '` WHERE post_id = ' . (int) $postId);
		$row = $r ? $r->fetch_array() : NULL;
		if ($r) {
			$r->free();
		}
		return $row ? (int) $row['c'] : 0;
	}

	public static function countComments(DbConnection $db, $postId) {
		$r = $db->connection->query('SELECT COUNT(*) AS c FROM `' . self::T_COMMENT . '` WHERE post_id = ' . (int) $postId);
		$row = $r ? $r->fetch_array() : NULL;
		if ($r) {
			$r->free();
		}
		return $row ? (int) $row['c'] : 0;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getCommentsWithReplies(WebSoccer $websoccer, DbConnection $db, $postId) {
		$postId = (int) $postId;
		$from = self::T_COMMENT . ' AS C INNER JOIN `user` AS U ON U.id = C.user_id';
		$cols = array(
			'C.id' => 'id',
			'C.post_id' => 'post_id',
			'C.user_id' => 'user_id',
			'C.text' => 'text',
			'C.created_at' => 'created_at',
			'U.nick' => 'user_nick',
		);
		$r = $db->querySelect($cols, $from, 'C.post_id = %d ORDER BY C.created_at ASC', $postId);
		$out = array();
		while ($row = $r->fetch_array()) {
			$reply = self::getReplyForComment($db, (int) $row['id']);
			$row['reply'] = NULL;
			if ($reply) {
				$vr = $db->querySelect('name,kurz,bild', 'verein', 'id = %d', (int) $reply['verein_id'], 1);
				$club = $vr->fetch_array();
				$vr->free();
				$row['reply'] = array(
					'text' => $reply['text'],
					'created_at' => $reply['created_at'],
					'verein_name' => $club ? $club['name'] : '',
					'logo_url' => $club ? LeagueNewsDataService::getClubPictureUrl($websoccer, $club['bild'] ?? '') : '',
				);
			}
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	/**
	 * Transfer-Gerüchte aus dem Social Feed (Journalisten-Posts mit rumor_type).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getTransferRumorPosts(WebSoccer $websoccer, DbConnection $db, $limit, $offset = 0) {
		self::ensureSchema($db);
		$limit = max(1, min(50, (int) $limit));
		$offset = max(0, (int) $offset);

		$from = self::T_POST . ' AS P INNER JOIN verein AS V ON V.id = P.verein_id LEFT JOIN ' . self::T_JOURNALIST . ' AS J ON J.id = P.journalist_id';
		$cols = array(
			'P.id' => 'id',
			'P.verein_id' => 'verein_id',
			'P.text' => 'text',
			'P.link_url' => 'link_url',
			'P.link_label' => 'link_label',
			'P.created_at' => 'created_at',
			'V.name' => 'verein_name',
			'V.kurz' => 'verein_kurz',
			'V.bild' => 'verein_bild',
			'P.author_type' => 'author_type',
			'P.journalist_id' => 'journalist_id',
			'P.rumor_type' => 'rumor_type',
			'P.player_id' => 'player_id',
			'P.target_verein_id' => 'target_verein_id',
			'P.rumor_accuracy' => 'rumor_accuracy',
			'P.rumor_quality' => 'rumor_quality',
			'J.name' => 'journalist_name',
			'J.picture' => 'journalist_picture',
			'J.media_journalist_id' => 'media_journalist_id',
		);
		$whereSql = "P.rumor_type <> '' ORDER BY P.created_at DESC LIMIT " . $offset . ', ' . $limit;
		$r = $db->querySelect($cols, $from, $whereSql);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = self::enrichPostRow($websoccer, $db, $row);
		}
		$r->free();
		return $rows;
	}

	/**
	 * @param DbConnection $db
	 * @return int
	 */
	public static function countTransferRumorPosts(DbConnection $db) {
		self::ensureSchema($db);
		$row = $db->querySelect('COUNT(P.id) AS cnt', self::T_POST . ' AS P', "P.rumor_type <> ''", array(), 1);
		$cnt = 0;
		if ($row && ($r = $row->fetch_array())) {
			$cnt = (int) $r['cnt'];
		}
		if ($row) {
			$row->free();
		}
		return $cnt;
	}

	public static function formatRelativeTime(I18n $i18n, $nowTs, $postTs) {
		$nowTs = (int) $nowTs;
		$postTs = (int) $postTs;
		$diff = max(0, $nowTs - $postTs);
		if ($diff < 45) {
			return $i18n->getMessage('social_feed_time_now');
		}
		if ($diff < 3600) {
			$m = max(1, (int) floor($diff / 60));
			return $i18n->getMessage('social_feed_time_minutes', array($m));
		}
		if ($diff < 86400) {
			$h = max(1, (int) floor($diff / 3600));
			return $i18n->getMessage('social_feed_time_hours', array($h));
		}
		if ($diff < 86400 * 7) {
			$d = max(1, (int) floor($diff / 86400));
			return $i18n->getMessage('social_feed_time_days', array($d));
		}
		return date('d.m.Y H:i', $postTs);
	}

	/**
	 * Suche Vereine für Autocomplete/Liste (Name enthält).
	 *
	 * @return array<int,array{id:int,name:string,kurz:string}>
	 */
	public static function searchVereine(DbConnection $db, $query, $limit = 20) {
		$q = trim((string) $query);
		if (strlen($q) < 2) {
			return array();
		}
		$limit = max(1, min(40, (int) $limit));
		$like = '%' . $q . '%';
		$from = 'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id';
		$cols = array('V.id' => 'id', 'V.name' => 'name', 'V.kurz' => 'kurz');
		$r = $db->querySelect($cols, $from, "V.status = 1 AND V.nationalteam = '0' AND COALESCE(L.visibility_mode,'active') = 'active' AND V.name LIKE '%s' ORDER BY V.name ASC LIMIT " . $limit, $like);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'name' => (string) $row['name'],
				'kurz' => (string) ($row['kurz'] ?? ''),
			);
		}
		$r->free();
		return $out;
	}
}
