<?php
/**
 * Support tickets: schema, CRUD, uploads, notifications.
 */
class SupportTicketDataService {

	const TABLE_TICKET = 'support_ticket';
	const TABLE_MESSAGE = 'support_ticket_message';
	const TABLE_CATEGORY = 'support_ticket_category';

	const CAT_ALLGEMEIN = 'allgemein';
	const CAT_FRAGEN = 'frage';
	const CAT_FEHLER = 'fehler';
	const CAT_VERBESSERUNG = 'verbesserung';

	const STATUS_OFFEN = 'offen';
	const STATUS_IN_BEARBEITUNG = 'in_bearbeitung';
	const STATUS_RUECKFRAGE = 'rueckfrage';
	const STATUS_BEANTWORTET = 'beantwortet';
	const STATUS_GESCHLOSSEN = 'geschlossen';
	const STATUS_ABGELEHNT = 'abgelehnt';

	const PRI_LOW = 'niedrig';
	const PRI_NORMAL = 'normal';
	const PRI_HIGH = 'hoch';

	private static $_columnExistsCache = array();

	public static function supportAreas() {
		return array(
			'club' => array(
				'label' => 'Mein Verein',
				'icon' => 'icon-shield',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_NORMAL,
				'team' => 'Datenpflege',
				'subcategories' => array('Fehlender Spieler', 'Falscher Spieler im Kader', 'Spieler doppelt vorhanden', 'Spieler falsche Position', 'Falsches Spielerbild', 'Falsche Staerke / Marktwert', 'Falscher Vertrag', 'Fehlender / falscher Trainer', 'Vereinsname falsch', 'Vereinslogo falsch', 'Stadiondaten falsch', 'Kader allgemein', 'Sonstiges zum Verein'),
				'fields' => array('Spielername', 'Position', 'Geburtsdatum optional', 'Quelle optional'),
				'examples' => array('Fehlender oder falscher Spieler im Kader', 'Falscher Vertrag oder Gehalt', 'Falsche Werte (Staerke, Potential, Marktwert)', 'Falsches Vereinslogo oder Trikot', 'Stadiondaten oder Vereinsinformationen falsch'),
			),
			'match' => array(
				'label' => 'Spiel / Match',
				'icon' => 'icon-play-circle',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_HIGH,
				'team' => 'Simulationsteam',
				'subcategories' => array('Fehler im Liveticker', 'Falscher Livetickertext', 'Ergebnis stimmt nicht', 'Tor / Ereignis fehlt', 'VAR-Fehler', 'Kartenfehler', 'Wechselproblem', 'Aufstellung im Spiel falsch', 'Taktikaenderung falsch', 'Live-Eingriff funktioniert nicht', 'Match haengt / laeuft nicht weiter', 'Elfmeterschiessen', 'Verlaengerung / Nachspielzeit', 'Statistik falsch', 'Spielbericht falsch', 'Sonstiger Match-Fehler'),
				'fields' => array('Spiel', 'Minute', 'Ereignis'),
				'examples' => array('Fehler im Liveticker oder Spielbericht', 'Ergebnis oder Statistik stimmt nicht', 'VAR, Karten, Wechsel oder Ereignis fehlt', 'Match haengt oder laeuft nicht weiter'),
			),
			'squad' => array(
				'label' => 'Spieler & Kader',
				'icon' => 'icon-group',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_NORMAL,
				'team' => 'Datenpflege',
				'subcategories' => array('Spielerwerte', 'Position / Nebenposition', 'Marktwert', 'Staerke / Potential', 'Verletzung', 'Sperre', 'Vertrag', 'Training', 'Einzeltraining', 'Zufriedenheit', 'Spielerrolle', 'Spieler fehlt', 'Spieler doppelt', 'Sonstiger Spielerfehler'),
				'fields' => array('Spielername', 'Was ist falsch?'),
				'examples' => array('Spielerwert, Position oder Marktwert falsch', 'Verletzung, Sperre, Vertrag oder Rolle falsch', 'Spieler fehlt oder ist doppelt vorhanden'),
			),
			'transfers' => array(
				'label' => 'Transfers & Vertraege',
				'icon' => 'icon-random',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_NORMAL,
				'team' => 'Game-System',
				'subcategories' => array('Transferangebot funktioniert nicht', 'Spieler nicht kaufbar', 'Spieler nicht leihbar', 'Falsche Abloese', 'Falscher Marktwert', 'Angebot verschwunden', 'Auktion', 'Transfermarkt', 'Vertragsverlaengerung', 'Gehalt', 'Leihe', 'Scoutingtransfer', 'Transferhistorie', 'Sonstiges'),
				'fields' => array('Spielername', 'Angebot / Verein'),
				'examples' => array('Angebot, Leihe oder Auktion funktioniert nicht', 'Abloese, Gehalt oder Marktwert wirkt falsch', 'Transferhistorie oder Vertragsverlaengerung fehlerhaft'),
			),
			'competitions' => array(
				'label' => 'Wettbewerbe',
				'icon' => 'icon-trophy',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_NORMAL,
				'team' => 'Wettbewerbe',
				'subcategories' => array('Liga', 'Pokal', 'Champions League', 'Europa League', 'Super Cup', 'Weltmeisterschaft', 'Europameisterschaft', 'Spielplan', 'Tabelle', 'Auf-/Abstieg', 'Qualifikation', 'Auslosung', 'Preisgeld', 'Sonstiges'),
				'fields' => array('Wettbewerb', 'Saison / Spieltag'),
				'examples' => array('Spielplan, Tabelle oder Qualifikation falsch', 'Auslosung, Auf-/Abstieg oder Preisgeld unklar'),
			),
			'finances' => array(
				'label' => 'Finanzen & Sponsoren',
				'icon' => 'icon-money',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_NORMAL,
				'team' => 'Game-System',
				'subcategories' => array('Kontostand falsch', 'Einnahme fehlt', 'Ausgabe falsch', 'Sponsor', 'Sponsorangebot', 'Sponsorverhandlung', 'Stadionsponsor', 'Bandenwerbung', 'Namensrechte', 'Fanshop', 'TV-Vertrag', 'Boerse', 'Sonstige Finanzen'),
				'fields' => array('Betrag / Sponsor', 'Buchung oder Angebot'),
				'examples' => array('Kontostand oder Buchung stimmt nicht', 'Sponsorangebot, Verhandlung oder Namensrechte fehlerhaft'),
			),
			'stadium_fans' => array(
				'label' => 'Stadion & Fans',
				'icon' => 'icon-ticket',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_NORMAL,
				'team' => 'Fans & Stadion',
				'subcategories' => array('Stadionausbau', 'Stadionbautraeger', 'Tribuenen', 'Eintrittspreise', 'Wartung', 'Zuschauer', 'Fanbasis', 'Fanstimmung', 'Fanforum', 'Fanclubs', 'Partnervereine', 'Derbys / Rivalitaeten', 'Sonstiges'),
				'fields' => array('Bereich', 'Was ist betroffen?'),
				'examples' => array('Stadionausbau, Preise oder Zuschauer fehlerhaft', 'Fanbasis, Fanforum, Fanclubs oder Derbys betroffen'),
			),
			'account_tech' => array(
				'label' => 'Account & Technik',
				'icon' => 'icon-desktop',
				'category' => self::CAT_FEHLER,
				'priority' => self::PRI_HIGH,
				'team' => 'Technik',
				'subcategories' => array('Login', 'Passwort / Zugriff', 'Anzeigeproblem', 'Mobile Darstellung', 'Browserproblem', 'Seite laedt nicht', 'Fehlermeldung', 'Upload funktioniert nicht', 'Benachrichtigung', 'Nachrichten', 'Performance', 'Sonstiger technischer Fehler'),
				'fields' => array('Seite / URL', 'Fehlermeldung'),
				'examples' => array('Login, Zugriff oder Passwort funktioniert nicht', 'Anzeige, Mobile, Browser oder Performance betroffen', 'Upload, Benachrichtigung oder Nachrichten fehlerhaft'),
			),
			'question' => array(
				'label' => 'Frage / Hilfe',
				'icon' => 'icon-question-sign',
				'category' => self::CAT_FRAGEN,
				'priority' => self::PRI_LOW,
				'team' => 'Support',
				'subcategories' => array('Wie funktioniert Feature X?', 'Regelwerk', 'Transfers', 'Finanzen', 'Stadion', 'Match / Taktik', 'Jugend', 'Scouting', 'Wettbewerbe', 'Sonstige Frage'),
				'fields' => array('Frage'),
				'examples' => array('Regelwerk oder Feature erklaeren', 'Fragen zu Transfers, Finanzen, Stadion, Match oder Jugend'),
			),
			'improvement' => array(
				'label' => 'Verbesserungsvorschlag',
				'icon' => 'icon-lightbulb',
				'category' => self::CAT_VERBESSERUNG,
				'priority' => self::PRI_LOW,
				'team' => 'Produkt',
				'subcategories' => array('Neues Feature', 'Bestehendes Feature verbessern', 'UI / Design', 'Simulation', 'Match / Liveticker', 'Transfers', 'Finanzen', 'Stadion', 'Fans', 'Admin', 'Sonstiges'),
				'fields' => array('Idee', 'Nutzen'),
				'examples' => array('Neues Feature vorschlagen', 'UI, Simulation oder bestehende Funktion verbessern'),
			),
		);
	}

	public static function normalizeSupportArea($area) {
		$area = strtolower(trim((string) $area));
		$areas = self::supportAreas();
		return isset($areas[$area]) ? $area : 'club';
	}

	public static function supportAreaLabel($area) {
		$area = self::normalizeSupportArea($area);
		$areas = self::supportAreas();
		return (string) $areas[$area]['label'];
	}

	public static function categories(DbConnection $db) {
		self::ensureSchema($db);
		$result = $db->querySelect('category_id', self::TABLE_CATEGORY, "active = '1' ORDER BY sort_order ASC, category_label ASC");
		$items = array();
		while ($row = $result->fetch_array()) {
			$id = trim((string) ($row['category_id'] ?? ''));
			if (strlen($id)) {
				$items[] = $id;
			}
		}
		$result->free();
		return $items;
	}

	public static function categoryOptions(DbConnection $db) {
		self::ensureSchema($db);
		$result = $db->querySelect(
			array('category_id' => 'category_id', 'category_label' => 'category_label'),
			self::TABLE_CATEGORY,
			"active = '1' ORDER BY sort_order ASC, category_label ASC"
		);
		$items = array();
		while ($row = $result->fetch_array()) {
			$id = trim((string) ($row['category_id'] ?? ''));
			$label = trim((string) ($row['category_label'] ?? ''));
			if (!strlen($id)) {
				continue;
			}
			if (!strlen($label)) {
				$label = self::humanizeCategoryId($id);
			}
			$items[$id] = $label;
		}
		$result->free();
		return $items;
	}

	public static function resolveCategoryLabel(DbConnection $db, $categoryId) {
		$id = trim((string) $categoryId);
		if (!strlen($id)) {
			return '';
		}
		$result = $db->querySelect('category_label', self::TABLE_CATEGORY, "category_id = '%s'", $id, 1);
		$row = $result->fetch_array();
		$result->free();
		$label = trim((string) ($row['category_label'] ?? ''));
		return strlen($label) ? $label : self::humanizeCategoryId($id);
	}

	public static function createCategory(DbConnection $db, $label) {
		self::ensureSchema($db);
		$cleanLabel = trim((string) $label);
		if (mb_strlen($cleanLabel) < 2) {
			throw new Exception(getMessage('support_ticket_admin_category_err_short'));
		}
		$categoryId = self::buildCategoryIdFromLabel($cleanLabel);
		if (mb_strlen($categoryId) < 2) {
			throw new Exception(getMessage('support_ticket_admin_category_err_invalid'));
		}
		$exists = $db->querySelect('category_id', self::TABLE_CATEGORY, "category_id = '%s'", $categoryId, 1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) {
			$db->queryUpdate(
				array('category_label' => mb_substr($cleanLabel, 0, 64), 'active' => '1'),
				self::TABLE_CATEGORY,
				"category_id = '%s'",
				$categoryId
			);
			return $categoryId;
		}
		$db->queryInsert(array(
			'category_id' => $categoryId,
			'category_label' => mb_substr($cleanLabel, 0, 64),
			'sort_order' => 100,
			'active' => '1',
		), self::TABLE_CATEGORY);
		return $categoryId;
	}

	public static function deactivateCategory(DbConnection $db, $categoryId) {
		self::ensureSchema($db);
		$id = trim((string) $categoryId);
		if (!strlen($id)) {
			return;
		}
		$db->queryUpdate(array('active' => '0'), self::TABLE_CATEGORY, "category_id = '%s'", $id);
	}

	public static function moveCategory(DbConnection $db, $categoryId, $direction) {
		self::ensureSchema($db);
		$id = trim((string) $categoryId);
		$dir = strtolower(trim((string) $direction));
		if (!strlen($id) || ($dir !== 'up' && $dir !== 'down')) {
			return;
		}
		$currentRes = $db->querySelect(
			array('category_id' => 'category_id', 'sort_order' => 'sort_order'),
			self::TABLE_CATEGORY,
			"active = '1' AND category_id = '%s'",
			$id,
			1
		);
		$current = $currentRes->fetch_array();
		$currentRes->free();
		if (!$current) {
			return;
		}
		$currentOrder = (int) ($current['sort_order'] ?? 100);

		$cmp = ($dir === 'up') ? '<' : '>';
		$ord = ($dir === 'up') ? 'DESC' : 'ASC';
		$neighborRes = $db->querySelect(
			array('category_id' => 'category_id', 'sort_order' => 'sort_order'),
			self::TABLE_CATEGORY,
			"active = '1' AND sort_order " . $cmp . " %d ORDER BY sort_order " . $ord . ", category_label " . $ord,
			array($currentOrder),
			1
		);
		$neighbor = $neighborRes->fetch_array();
		$neighborRes->free();
		if (!$neighbor) {
			return;
		}

		$neighborId = (string) ($neighbor['category_id'] ?? '');
		$neighborOrder = (int) ($neighbor['sort_order'] ?? 100);
		if (!strlen($neighborId)) {
			return;
		}

		$db->queryUpdate(array('sort_order' => $neighborOrder), self::TABLE_CATEGORY, "category_id = '%s'", $id);
		$db->queryUpdate(array('sort_order' => $currentOrder), self::TABLE_CATEGORY, "category_id = '%s'", $neighborId);
	}

	public static function statuses() {
		return array(
			self::STATUS_OFFEN,
			self::STATUS_IN_BEARBEITUNG,
			self::STATUS_RUECKFRAGE,
			self::STATUS_BEANTWORTET,
			self::STATUS_GESCHLOSSEN,
			self::STATUS_ABGELEHNT,
		);
	}

	public static function priorities() {
		return array(self::PRI_LOW, self::PRI_NORMAL, self::PRI_HIGH);
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$db->executeQuery(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_TICKET . '` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`user_id` int(11) NOT NULL,
				`team_id` int(11) DEFAULT NULL,
				`liga_id` int(11) DEFAULT NULL,
				`category` varchar(32) NOT NULL,
				`title` varchar(255) NOT NULL,
				`priority` varchar(16) NOT NULL DEFAULT \'normal\',
				`status` varchar(32) NOT NULL DEFAULT \'offen\',
				`area` varchar(255) DEFAULT NULL,
				`bug_what` text,
				`bug_expected` text,
				`screenshot_path` varchar(512) DEFAULT NULL,
				`user_agent` varchar(512) DEFAULT NULL,
				`created_at` int(11) NOT NULL,
				`updated_at` int(11) NOT NULL,
				`last_reply_at` int(11) DEFAULT NULL,
				PRIMARY KEY (`id`),
				KEY `user_id` (`user_id`),
				KEY `status` (`status`),
				KEY `category` (`category`),
				KEY `liga_id` (`liga_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
		$db->executeQuery(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_MESSAGE . '` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`ticket_id` int(11) NOT NULL,
				`user_id` int(11) DEFAULT NULL,
				`body` mediumtext NOT NULL,
				`attachment_path` varchar(512) DEFAULT NULL,
				`is_internal` tinyint(1) NOT NULL DEFAULT 0,
				`is_staff` tinyint(1) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `ticket_id` (`ticket_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
		$db->executeQuery(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_CATEGORY . '` (
				`category_id` varchar(32) NOT NULL,
				`category_label` varchar(64) NOT NULL,
				`sort_order` int(11) NOT NULL DEFAULT 100,
				`active` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`category_id`),
				KEY `idx_sort` (`sort_order`,`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
		self::seedDefaultCategories($db);
		self::ensureSupportCenterColumns($db);
	}

	public static function ensureSupportCenterColumns(DbConnection $db) {
		$columns = array(
			'support_area' => "varchar(64) NOT NULL DEFAULT '' AFTER `category`",
			'support_subcategory' => "varchar(128) NOT NULL DEFAULT '' AFTER `support_area`",
			'assignment_team' => "varchar(64) NOT NULL DEFAULT '' AFTER `support_subcategory`",
			'context_json' => "mediumtext NULL AFTER `bug_expected`",
			'impacted_now' => "tinyint(1) NOT NULL DEFAULT 0 AFTER `priority`",
			'page_identifier' => "varchar(128) NOT NULL DEFAULT '' AFTER `context_json`",
			'page_url' => "varchar(512) NOT NULL DEFAULT '' AFTER `page_identifier`",
			'match_id' => "int(11) NOT NULL DEFAULT 0 AFTER `page_url`",
			'player_id' => "int(11) NOT NULL DEFAULT 0 AFTER `match_id`",
		);
		foreach ($columns as $name => $definition) {
			if (!self::columnExists($db, self::TABLE_TICKET, $name)) {
				if (@$db->connection->query("ALTER TABLE `" . self::TABLE_TICKET . "` ADD COLUMN `" . $name . "` " . $definition)) {
					self::$_columnExistsCache[self::TABLE_TICKET . '.' . $name] = true;
				}
			}
		}
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$safeTable = str_replace('`', '', (string) $table);
		$safeColumn = $db->connection->real_escape_string((string) $column);
		$key = $safeTable . '.' . $safeColumn;
		if (array_key_exists($key, self::$_columnExistsCache)) {
			return (bool) self::$_columnExistsCache[$key];
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $safeTable . "` LIKE '" . $safeColumn . "'");
		$exists = false;
		if ($res) {
			$exists = ($res->num_rows > 0);
			$res->free();
		}
		self::$_columnExistsCache[$key] = $exists;
		return $exists;
	}

	private static function filterExistingTicketColumns(DbConnection $db, array $data) {
		$filtered = array();
		foreach ($data as $column => $value) {
			if (self::columnExists($db, self::TABLE_TICKET, $column)) {
				$filtered[$column] = $value;
			}
		}
		return $filtered;
	}

	public static function normalizeCategory($cat) {
		$c = strtolower(trim((string) $cat));
		return in_array($c, self::defaultCategoryIds(), true) ? $c : self::CAT_ALLGEMEIN;
	}

	public static function normalizePriority($p) {
		$p = strtolower(trim((string) $p));
		return in_array($p, self::priorities(), true) ? $p : self::PRI_NORMAL;
	}

	public static function normalizeStatus($s) {
		$s = strtolower(trim((string) $s));
		return in_array($s, self::statuses(), true) ? $s : self::STATUS_OFFEN;
	}

	public static function countOpenTicketsForUser(DbConnection $db, $userId) {
		$uid = (int) $userId;
		$result = $db->querySelect(
			'COUNT(*) AS c',
			self::TABLE_TICKET,
			'user_id = %d AND status NOT IN (\'geschlossen\',\'abgelehnt\')',
			array($uid),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ? (int) $row['c'] : 0;
	}

	public static function getTicketRow(DbConnection $db, $ticketId) {
		$id = (int) $ticketId;
		$result = $db->querySelect('*', self::TABLE_TICKET, 'id = %d', array($id), 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ?: null;
	}

	public static function listTicketsForUser(DbConnection $db, $userId, $categoryFilter = null) {
		self::ensureSchema($db);
		$uid = (int) $userId;
		$where = 'user_id = %d';
		$params = array($uid);
		if ($categoryFilter !== null && strlen((string) $categoryFilter)) {
			$cat = self::normalizeCategoryWithDb($db, $categoryFilter);
			$where .= ' AND category = \'%s\'';
			$params[] = $cat;
		}
		$where .= ' ORDER BY last_reply_at DESC, updated_at DESC, id DESC';
		$result = $db->querySelect('*', self::TABLE_TICKET, $where, $params, 200);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	public static function getMessagesForTicket(DbConnection $db, $ticketId, $includeInternal) {
		self::ensureSchema($db);
		$id = (int) $ticketId;
		$where = 'ticket_id = %d';
		$params = array($id);
		if (!$includeInternal) {
			$where .= ' AND is_internal = \'0\'';
		}
		$where .= ' ORDER BY id ASC';
		$result = $db->querySelect('*', self::TABLE_MESSAGE, $where, $params, 500);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	public static function addMessage(DbConnection $db, $ticketId, $body, $opts = array()) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		$cols = array(
			'ticket_id' => (string) (int) $ticketId,
			'body' => (string) $body,
			'is_internal' => !empty($opts['internal']) ? '1' : '0',
			'is_staff' => !empty($opts['staff']) ? '1' : '0',
			'created_at' => (string) $now,
		);
		if (array_key_exists('user_id', $opts) && $opts['user_id'] !== null) {
			$cols['user_id'] = (string) (int) $opts['user_id'];
		}
		if (!empty($opts['attachment_path'])) {
			$cols['attachment_path'] = (string) $opts['attachment_path'];
		}
		$db->queryInsert($cols, self::TABLE_MESSAGE);
		return (int) $db->getLastInsertedId();
	}

	public static function updateTicketTimestamps(DbConnection $db, $ticketId) {
		$now = getNowAsTimestamp();
		$db->queryUpdate(
			array('updated_at' => (string) $now, 'last_reply_at' => (string) $now),
			self::TABLE_TICKET,
			'id = %d',
			array((int) $ticketId)
		);
	}

	public static function setTicketStatus(DbConnection $db, $ticketId, $status) {
		$st = self::normalizeStatus($status);
		$now = getNowAsTimestamp();
		$db->queryUpdate(
			array('status' => $st, 'updated_at' => (string) $now),
			self::TABLE_TICKET,
			'id = %d',
			array((int) $ticketId)
		);
	}

	/**
	 * @return int ticket id
	 */
	public static function createTicket(WebSoccer $websoccer, DbConnection $db, array $data) {
		self::ensureSchema($db);
		if (self::countOpenTicketsForUser($db, $data['user_id']) >= 25) {
			throw new Exception(getMessage('support_ticket_err_limit_open'));
		}
		$areaId = self::normalizeSupportArea($data['support_area'] ?? '');
		$areas = self::supportAreas();
		$area = $areas[$areaId];
		$submittedSubcategory = trim((string)($data['support_subcategory'] ?? ''));
		$subcategory = $submittedSubcategory === '' && !empty($data['subcategory_optional'])
			? '' : self::normalizeSupportSubcategory($areaId,$submittedSubcategory);
		$impactedNow = !empty($data['impacted_now']) ? 1 : 0;
		$hasSupportArea = trim((string) ($data['support_area'] ?? '')) !== '';
		$category = self::normalizeCategoryWithDb($db, $data['category'] ?? ($area['category'] ?? self::CAT_ALLGEMEIN));
		if ($hasSupportArea || empty($data['category'])) {
			$category = self::normalizeCategoryWithDb($db, $area['category'] ?? self::CAT_ALLGEMEIN);
		}
		$priority = self::calculatePriority($areaId, $subcategory, $impactedNow);
		$rawTitle = trim((string) ($data['title'] ?? ''));
		if ($rawTitle === '') {
			$rawTitle = self::supportAreaLabel($areaId) . ' - ' . $subcategory;
		}
		$now = getNowAsTimestamp();
		$cols = array(
			'user_id' => (string) (int) $data['user_id'],
			'category' => $category,
			'title' => mb_substr($rawTitle, 0, 255),
			'priority' => $priority,
			'status' => self::STATUS_OFFEN,
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
			'last_reply_at' => (string) $now,
		) + self::filterExistingTicketColumns($db, array(
			'support_area' => $areaId,
			'support_subcategory' => mb_substr($subcategory, 0, 128),
			'assignment_team' => mb_substr((string) ($area['team'] ?? ''), 0, 64),
			'impacted_now' => (string) $impactedNow,
			'context_json' => self::buildContextJson($data),
			'page_identifier' => mb_substr(trim((string) ($data['page_identifier'] ?? '')), 0, 128),
			'page_url' => mb_substr(trim((string) ($data['page_url'] ?? '')), 0, 512),
			'match_id' => (string) (int) ($data['match_id'] ?? 0),
			'player_id' => (string) (int) ($data['player_id'] ?? 0),
		));
		if (strlen($cols['title']) < 3) {
			throw new Exception(getMessage('support_ticket_err_title'));
		}
		$desc = trim((string) ($data['description'] ?? ''));
		if (strlen($desc) < 10) {
			throw new Exception(getMessage('support_ticket_err_description'));
		}
		$teamId = (int) ($data['team_id'] ?? 0);
		if ($teamId > 0) {
			$cols['team_id'] = (string) $teamId;
		}
		$ligaId = (int) ($data['liga_id'] ?? 0);
		if ($ligaId > 0) {
			$cols['liga_id'] = (string) $ligaId;
		}
		$cat = $cols['category'];
		if ($cat === self::CAT_FEHLER) {
			$area = trim((string) ($data['area'] ?? ''));
			if (strlen($area)) {
				$cols['area'] = mb_substr($area, 0, 255);
			}
			$bw = trim((string) ($data['bug_what'] ?? ''));
			if (strlen($bw)) {
				$cols['bug_what'] = $bw;
			}
			$bexp = trim((string) ($data['bug_expected'] ?? ''));
			if (strlen($bexp)) {
				$cols['bug_expected'] = $bexp;
			}
		}
		$ua = trim((string) ($data['user_agent'] ?? ''));
		if (strlen($ua)) {
			$cols['user_agent'] = mb_substr($ua, 0, 512);
		}
		$shot = trim((string) ($data['screenshot_path'] ?? ''));
		if (strlen($shot)) {
			$cols['screenshot_path'] = $shot;
		}
		$db->queryInsert($cols, self::TABLE_TICKET);
		$ticketId = (int) $db->getLastInsertedId();

		$body = $desc;
		$structured = self::formatStructuredContextForMessage($areaId, $subcategory, $data, $priority);
		if (strlen($structured)) {
			$body .= "\n\n---\n" . $structured;
		}
		if ($cat === self::CAT_FEHLER) {
			$extra = array();
			if (!empty($cols['area'])) {
				$extra[] = getMessage('support_ticket_msg_area') . ' ' . $cols['area'];
			}
			if (!empty($cols['bug_what'])) {
				$extra[] = getMessage('support_ticket_msg_what') . ' ' . $cols['bug_what'];
			}
			if (!empty($cols['bug_expected'])) {
				$extra[] = getMessage('support_ticket_msg_expected') . ' ' . $cols['bug_expected'];
			}
			if (count($extra) && !strlen($structured)) {
				$body .= "\n\n---\n" . implode("\n", $extra);
			}
		}
		$messageId = self::addMessage($db, $ticketId, $body, array(
			'user_id' => (int) $data['user_id'],
			'staff' => false,
			'internal' => false,
		));

		if (!empty($data['private_upload'])) SupportHelpService::storeUpload($db,$data['private_upload'],null,$ticketId,$messageId);
		if ($cat === self::CAT_FRAGEN && $websoccer->getConfig('support_ticket_auto_reply_frage', '1') === '1') {
			self::addMessage($db, $ticketId, getMessage('support_ticket_auto_reply_frage_body'), array(
				'user_id' => null,
				'staff' => true,
				'internal' => false,
			));
			self::updateTicketTimestamps($db, $ticketId);
			self::setTicketStatus($db, $ticketId, self::STATUS_BEANTWORTET);
		}

		if ($websoccer->getConfig('support_ticket_notify_admins', '1') === '1') {
			self::notifyAdminsNewTicket($websoccer, $db, $ticketId, $cols['title']);
		}

		return $ticketId;
	}

	public static function notifyAdminsNewTicket(WebSoccer $websoccer, DbConnection $db, $ticketId, $title) {
		// r_admin liegt auf admin, nicht auf user (siehe User::isAdmin()). Ingame-Notifications brauchen user.id.
		$from = 'user AS u INNER JOIN admin AS a ON LENGTH(TRIM(COALESCE(u.email, \'\'))) > 0'
			. ' AND LENGTH(TRIM(COALESCE(a.email, \'\'))) > 0 AND LOWER(TRIM(a.email)) = LOWER(TRIM(u.email))';
		$result = $db->querySelect('DISTINCT u.id', $from, 'a.r_admin = \'1\'', array(), 500);
		$q = 'id=' . (int) $ticketId;
		while ($row = $result->fetch_array()) {
			$aid = (int) $row['id'];
			if ($aid < 1) {
				continue;
			}
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$aid,
				'support_ticket_notification_new',
				array('ticket' => (string) $ticketId, 'title' => $title),
				'support_ticket',
				'support-ticket-detail',
				$q,
				null
			);
		}
		$result->free();
	}

	public static function notifyUserTicketReply(WebSoccer $websoccer, DbConnection $db, $userId, $ticketId, $title) {
		$tr = self::getTicketRow($db, $ticketId);
		$teamId = ($tr && !empty($tr['team_id']) && (int) $tr['team_id'] > 0) ? (int) $tr['team_id'] : null;
		NotificationsDataService::createNotification(
			$websoccer,
			$db,
			(int) $userId,
			'support_ticket_notification_reply',
			array('ticket' => (string) $ticketId, 'title' => $title),
			'support_ticket',
			'support-ticket-detail',
			'id=' . (int) $ticketId,
			$teamId
		);
	}

	public static function notifyUserTicketClosed(WebSoccer $websoccer, DbConnection $db, $userId, $ticketId, $title) {
		$tr = self::getTicketRow($db, $ticketId);
		$teamId = ($tr && !empty($tr['team_id']) && (int) $tr['team_id'] > 0) ? (int) $tr['team_id'] : null;
		NotificationsDataService::createNotification(
			$websoccer,
			$db,
			(int) $userId,
			'support_ticket_notification_closed',
			array('ticket' => (string) $ticketId, 'title' => $title),
			'support_ticket',
			'support-tickets',
			'',
			$teamId
		);
	}

	public static function staffReply(DbConnection $db, WebSoccer $websoccer, I18n $i18n, $ticketId, $body, $attachmentPath = '', $internal = false, ?array $upload = null) {
		$ticket = self::getTicketRow($db, $ticketId);
		if (!$ticket) {
			throw new Exception($i18n->getMessage('error_invalid_page'));
		}
		$b = trim((string) $body);
		if (strlen($b) < 2) {
			throw new Exception($i18n->getMessage('support_ticket_err_reply_empty'));
		}
		$messageId = self::addMessage($db, $ticketId, $b, array(
			'staff' => true,
			'internal' => (bool) $internal,
			'attachment_path' => $attachmentPath,
		));
		SupportHelpService::storeUpload($db,$upload,null,(int)$ticketId,$messageId);
		if (!$internal) {
			self::updateTicketTimestamps($db, $ticketId);
			$prev = $ticket['status'];
			$newStatus = $prev;
			if ($prev === self::STATUS_OFFEN || $prev === self::STATUS_IN_BEARBEITUNG
					|| $prev === self::STATUS_GESCHLOSSEN || $prev === self::STATUS_ABGELEHNT) {
				$newStatus = self::STATUS_BEANTWORTET;
			}
			if ($newStatus !== $prev) {
				self::setTicketStatus($db, $ticketId, $newStatus);
			}
			if ((int)$ticket['user_id'] > 0) self::notifyUserTicketReply($websoccer, $db, (int)$ticket['user_id'], (int)$ticketId, (string)$ticket['title']);
		}
	}

	public static function userReply(DbConnection $db, WebSoccer $websoccer, I18n $i18n, $ticketId, $userId, $body, $attachmentPath = '', ?array $upload = null) {
		$ticket = self::getTicketRow($db, $ticketId);
		if (!$ticket || (int) $ticket['user_id'] !== (int) $userId) {
			throw new Exception($i18n->getMessage('error_invalid_page'));
		}
		if (in_array($ticket['status'], array(self::STATUS_GESCHLOSSEN, self::STATUS_ABGELEHNT), true)) {
			throw new Exception($i18n->getMessage('support_ticket_err_closed'));
		}
		$b = trim((string) $body);
		if (strlen($b) < 2) {
			throw new Exception($i18n->getMessage('support_ticket_err_reply_empty'));
		}
		$messageId = self::addMessage($db, $ticketId, $b, array(
			'user_id' => (int) $userId,
			'staff' => false,
			'internal' => false,
			'attachment_path' => $attachmentPath,
		));
		SupportHelpService::storeUpload($db,$upload,null,(int)$ticketId,$messageId);
		self::updateTicketTimestamps($db, $ticketId);
		if ($ticket['status'] === self::STATUS_BEANTWORTET || $ticket['status'] === self::STATUS_RUECKFRAGE) {
			self::setTicketStatus($db, $ticketId, self::STATUS_OFFEN);
		}
	}

	public static function handleUpload($fieldName, $subDir) {
		if (!isset($_FILES[$fieldName]) || !isset($_FILES[$fieldName]['tmp_name']) || !strlen((string) $_FILES[$fieldName]['tmp_name'])) {
			return '';
		}
		$tmp = (string) $_FILES[$fieldName]['tmp_name'];
		$name = (string) ($_FILES[$fieldName]['name'] ?? '');
		$ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
		$allowed = array('jpg', 'jpeg', 'png', 'webp', 'gif');
		if (!in_array($ext, $allowed, true)) {
			throw new Exception(getMessage('support_ticket_err_upload_type'));
		}
		$targetDir = BASE_FOLDER . '/uploads/' . $subDir;
		if (!is_dir($targetDir)) {
			@mkdir($targetDir, 0777, true);
		}
		if (!is_writable($targetDir)) {
			throw new Exception(getMessage('support_ticket_err_upload_failed'));
		}
		$fileName = 'st_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
		$targetPath = $targetDir . '/' . $fileName;
		if (!@move_uploaded_file($tmp, $targetPath)) {
			throw new Exception(getMessage('support_ticket_err_upload_failed'));
		}
		return 'uploads/' . $subDir . '/' . $fileName;
	}

	public static function listTicketsAdmin(DbConnection $db, array $filters) {
		self::ensureSchema($db);
		$where = array('1=1');
		$params = array();
		if (!empty($filters['category'])) {
			$where[] = 'T.category = \'%s\'';
			$params[] = self::normalizeCategoryWithDb($db, $filters['category']);
		}
		if (!empty($filters['status'])) {
			$where[] = 'T.status = \'%s\'';
			$params[] = self::normalizeStatus($filters['status']);
		}
		if (!empty($filters['priority'])) {
			$where[] = 'T.priority = \'%s\'';
			$params[] = self::normalizePriority($filters['priority']);
		}
		if (!empty($filters['liga_id'])) {
			$where[] = 'T.liga_id = %d';
			$params[] = (int) $filters['liga_id'];
		}
		if (!empty($filters['date_from'])) {
			$where[] = 'T.created_at >= %d';
			$params[] = (int) $filters['date_from'];
		}
		if (!empty($filters['date_to'])) {
			$where[] = 'T.created_at <= %d';
			$params[] = (int) $filters['date_to'];
		}
		$ws = implode(' AND ', $where) . ' ORDER BY T.last_reply_at DESC, T.id DESC';
		$cols = array(
			'T.id' => 'id',
			'T.user_id' => 'user_id',
			'T.team_id' => 'team_id',
			'T.liga_id' => 'liga_id',
			'T.category' => 'category',
			'T.title' => 'title',
			'T.priority' => 'priority',
			'T.status' => 'status',
			'T.created_at' => 'created_at',
			'T.last_reply_at' => 'last_reply_at',
			'U.nick' => 'user_nick',
			'V.name' => 'team_name',
			'L.name' => 'league_name',
		);
		$from = self::TABLE_TICKET . ' AS T INNER JOIN `user` AS U ON U.id = T.user_id'
			. ' LEFT JOIN verein AS V ON V.id = T.team_id'
			. ' LEFT JOIN liga AS L ON L.id = T.liga_id';
		$result = $db->querySelect($cols, $from, $ws, $params, 500);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	public static function getLeaguesForFilter(DbConnection $db) {
		$result = $db->querySelect(array('id' => 'id', 'name' => 'name'), 'liga', '1=1 ORDER BY name ASC', array(), 500);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	private static function seedDefaultCategories(DbConnection $db) {
		$defaults = self::defaultCategories();
		foreach ($defaults as $d) {
			$r = $db->querySelect('category_id', self::TABLE_CATEGORY, "category_id = '%s'", $d['id'], 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row) {
				continue;
			}
			$db->queryInsert(array(
				'category_id' => $d['id'],
				'category_label' => $d['label'],
				'sort_order' => (int) $d['sort_order'],
				'active' => '1',
			), self::TABLE_CATEGORY);
		}
	}

	private static function normalizeCategoryWithDb(DbConnection $db, $cat) {
		$c = strtolower(trim((string) $cat));
		return in_array($c, self::categories($db), true) ? $c : self::CAT_ALLGEMEIN;
	}

	public static function normalizeSupportSubcategory($areaId, $subcategory) {
		$areaId = self::normalizeSupportArea($areaId);
		$areas = self::supportAreas();
		$sub = trim((string) $subcategory);
		$list = isset($areas[$areaId]['subcategories']) ? (array) $areas[$areaId]['subcategories'] : array();
		if ($sub !== '' && in_array($sub, $list, true)) {
			return $sub;
		}
		return count($list) ? (string) $list[0] : 'Sonstiges';
	}

	public static function calculatePriority($areaId, $subcategory, $impactedNow) {
		$areaId = self::normalizeSupportArea($areaId);
		$subcategory = mb_strtolower((string) $subcategory, 'UTF-8');
		$areas = self::supportAreas();
		$priority = (string) ($areas[$areaId]['priority'] ?? self::PRI_NORMAL);
		if ((int) $impactedNow > 0) {
			$priority = self::PRI_HIGH;
		}
		if (strpos($subcategory, 'login') !== false || strpos($subcategory, 'laedt nicht') !== false
				|| strpos($subcategory, 'haengt') !== false || strpos($subcategory, 'nicht weiter') !== false
				|| strpos($subcategory, 'zugriff') !== false) {
			$priority = self::PRI_HIGH;
		}
		if ($areaId === 'improvement' || $areaId === 'question' || strpos($subcategory, 'bild') !== false) {
			$priority = ((int) $impactedNow > 0) ? self::PRI_NORMAL : self::PRI_LOW;
		}
		return self::normalizePriority($priority);
	}

	private static function buildContextJson(array $data) {
		$context = array(
			'fields' => array(),
			'origin_id' => (int)($data['origin_id'] ?? 0),
			'page_identifier' => trim((string) ($data['page_identifier'] ?? '')),
			'page_url' => trim((string) ($data['page_url'] ?? '')),
			'match_id' => (int) ($data['match_id'] ?? 0),
			'player_id' => (int) ($data['player_id'] ?? 0),
			'user_agent' => trim((string) ($data['user_agent'] ?? '')),
		);
		$fieldMap = array(
			'urgency_hint' => 'Gemeldete Auswirkung',
			'context_player_name' => 'Spielername',
			'context_position' => 'Position',
			'context_birthdate' => 'Geburtsdatum',
			'context_source' => 'Quelle',
			'context_match_minute' => 'Minute',
			'context_event' => 'Ereignis',
			'context_entity' => 'Betroffenes Objekt',
			'context_amount' => 'Betrag / Sponsor',
		);
		foreach ($fieldMap as $key => $label) {
			$value = trim((string) ($data[$key] ?? ''));
			if ($value !== '') {
				$context['fields'][$label] = mb_substr($value, 0, 500);
			}
		}
		if (function_exists('json_encode')) {
			return json_encode($context);
		}
		return serialize($context);
	}

	public static function decodeTicketContext(array $ticket) {
		$raw = trim((string) ($ticket['context_json'] ?? ''));
		if ($raw === '') {
			return array('fields' => array());
		}
		$decoded = function_exists('json_decode') ? json_decode($raw, true) : null;
		if (is_array($decoded)) {
			if (!isset($decoded['fields']) || !is_array($decoded['fields'])) {
				$decoded['fields'] = array();
			}
			return $decoded;
		}
		$unser = @unserialize($raw);
		return is_array($unser) ? $unser : array('fields' => array());
	}

	private static function formatStructuredContextForMessage($areaId, $subcategory, array $data, $priority) {
		$lines = array();
		$lines[] = 'Bereich: ' . self::supportAreaLabel($areaId);
		if ($subcategory !== '') $lines[] = 'Unterkategorie: ' . $subcategory;
		$lines[] = 'Prioritaet: ' . self::normalizePriority($priority);
		$lines[] = 'Beeintraechtigt aktuell das Spielen: ' . (!empty($data['impacted_now']) ? 'Ja' : 'Nein');
		$context = self::decodeTicketContext(array('context_json' => self::buildContextJson($data)));
		if (!empty($context['match_id'])) {
			$lines[] = 'Match-ID: ' . (int) $context['match_id'];
		}
		if (!empty($context['player_id'])) {
			$lines[] = 'Spieler-ID: ' . (int) $context['player_id'];
		}
		foreach ((array) ($context['fields'] ?? array()) as $label => $value) {
			$lines[] = $label . ': ' . $value;
		}
		return implode("\n", $lines);
	}

	private static function defaultCategories() {
		return array(
			array('id' => self::CAT_ALLGEMEIN, 'label' => 'Allgemeines', 'sort_order' => 10),
			array('id' => self::CAT_FRAGEN, 'label' => 'Frage', 'sort_order' => 20),
			array('id' => self::CAT_FEHLER, 'label' => 'Fehler', 'sort_order' => 30),
			array('id' => self::CAT_VERBESSERUNG, 'label' => 'Verbesserung', 'sort_order' => 40),
		);
	}

	private static function defaultCategoryIds() {
		$ids = array();
		foreach (self::defaultCategories() as $item) {
			$ids[] = $item['id'];
		}
		return $ids;
	}

	private static function buildCategoryIdFromLabel($label) {
		$id = strtolower(trim((string) $label));
		$id = str_replace(array('ä', 'ö', 'ü', 'ß'), array('ae', 'oe', 'ue', 'ss'), $id);
		$id = preg_replace('/[^a-z0-9]+/', '_', $id);
		$id = trim((string) $id, '_');
		return substr($id, 0, 32);
	}

	private static function humanizeCategoryId($id) {
		$txt = str_replace('_', ' ', (string) $id);
		if (!strlen($txt)) {
			return '';
		}
		return mb_convert_case($txt, MB_CASE_TITLE, 'UTF-8');
	}
}
