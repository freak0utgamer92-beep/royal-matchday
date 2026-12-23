<?php

/**
 * Persoenlicher Manager-Hub mit Aufgaben, Notizen und Vereinsueberblick.
 */
class ManagerPhoneService {
	const TABLE_TASK = 'manager_phone_task';
	const TABLE_NOTE = 'manager_phone_note';
	const TABLE_SETTINGS = 'manager_phone_settings';

	private static $taskCategories = array('transfer', 'squad', 'contract', 'training', 'youth', 'finance', 'stadium', 'other');
	private static $noteCategories = array('transfer', 'squad', 'tactics', 'youth', 'finance', 'other');
	private static $priorities = array('low', 'normal', 'high', 'urgent');
	private static $dueModes = array('none', 'today', 'tomorrow', 'next_match', 'transfer_deadline', 'custom');

	public static function installSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_TASK . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`user_id` int(10) unsigned NOT NULL,
			`title` varchar(160) NOT NULL DEFAULT '',
			`description` varchar(1000) NOT NULL DEFAULT '',
			`category` varchar(24) NOT NULL DEFAULT 'other',
			`priority` varchar(16) NOT NULL DEFAULT 'normal',
			`due_mode` varchar(24) NOT NULL DEFAULT 'none',
			`due_at` int(11) unsigned NOT NULL DEFAULT 0,
			`link_url` varchar(255) NOT NULL DEFAULT '',
			`link_label` varchar(100) NOT NULL DEFAULT '',
			`status` varchar(16) NOT NULL DEFAULT 'open',
			`completed_at` int(11) unsigned NOT NULL DEFAULT 0,
			`deleted_at` int(11) unsigned NOT NULL DEFAULT 0,
			`created_at` int(11) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(11) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_manager_phone_user_status` (`user_id`,`status`,`updated_at`),
			KEY `idx_manager_phone_due` (`user_id`,`status`,`due_at`),
			KEY `idx_manager_phone_deleted` (`user_id`,`deleted_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		self::runSchemaQuery($db, $sql, 'Manager-Handy-Tabelle');
	}

	public static function installPhoneHubSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		$noteSql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_NOTE . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`user_id` int(10) unsigned NOT NULL,
			`title` varchar(160) NOT NULL DEFAULT '',
			`content` text NOT NULL,
			`category` varchar(24) NOT NULL DEFAULT 'other',
			`is_pinned` tinyint(1) unsigned NOT NULL DEFAULT 0,
			`deleted_at` int(11) unsigned NOT NULL DEFAULT 0,
			`created_at` int(11) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(11) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_manager_phone_note_user` (`user_id`,`deleted_at`,`is_pinned`,`updated_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		$settingsSql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_SETTINGS . "` (
			`user_id` int(10) unsigned NOT NULL,
			`reminders_enabled` tinyint(1) unsigned NOT NULL DEFAULT 1,
			`sound_enabled` tinyint(1) unsigned NOT NULL DEFAULT 0,
			`badges_enabled` tinyint(1) unsigned NOT NULL DEFAULT 1,
			`updated_at` int(11) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`user_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		self::runSchemaQuery($db, $noteSql, 'Manager-Handy-Notizen');
		self::runSchemaQuery($db, $settingsSql, 'Manager-Handy-Einstellungen');
	}

	public static function listTasks(DbConnection $db, $userId, $view) {
		$userId = (int) $userId;
		$view = in_array($view, array('open', 'done', 'all'), true) ? $view : 'open';
		$where = '`user_id`=' . $userId . ' AND `deleted_at`=0';
		if ($view === 'open') $where .= " AND `status`='open'";
		if ($view === 'done') $where .= " AND `status`='done'";
		$sql = "SELECT * FROM `" . self::TABLE_TASK . "` WHERE " . $where
			. " ORDER BY CASE WHEN `status`='open' THEN 0 ELSE 1 END,"
			. " CASE `priority` WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,"
			. " CASE WHEN `due_at`=0 THEN 1 ELSE 0 END,`due_at` ASC,`updated_at` DESC LIMIT 250";
		$result = $db->connection->query($sql);
		if (!$result) throw new RuntimeException('Aufgaben konnten nicht geladen werden. Bitte die neue Datenbankmigration ausfuehren.');
		$tasks = array();
		while ($row = $result->fetch_assoc()) $tasks[] = self::serializeTask($row);
		$result->free();
		return array('tasks' => $tasks, 'counts' => self::getTaskCounts($db, $userId));
	}

	public static function listNotes(DbConnection $db, $userId) {
		$result = $db->connection->query("SELECT * FROM `" . self::TABLE_NOTE . "` WHERE `user_id`=" . (int) $userId . " AND `deleted_at`=0 ORDER BY `is_pinned` DESC,`updated_at` DESC LIMIT 250");
		if (!$result) throw new RuntimeException('Notizen konnten nicht geladen werden. Bitte die neue Datenbankmigration ausfuehren.');
		$notes = array();
		while ($row = $result->fetch_assoc()) $notes[] = self::serializeNote($row);
		$result->free();
		return $notes;
	}

	public static function getManagerContext(DbConnection $db, $clubId, $managerName) {
		$context = array('club_id' => 0, 'club_name' => 'Mein Verein', 'club_picture' => '', 'manager_name' => self::cleanText($managerName, 80));
		if ((int) $clubId < 1) return $context;
		$result = $db->querySelect('id,name,bild', 'verein', 'id=%d', (int) $clubId, 1);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) return $context;
		$context['club_id'] = (int) $row['id'];
		$context['club_name'] = self::cleanText($row['name'], 120);
		$context['club_picture'] = basename(str_replace('\\', '/', (string) $row['bild']));
		return $context;
	}

	public static function getHomeData(DbConnection $db, $userId, $clubId) {
		$now = getNowAsTimestamp();
		$home = array(
			'date_label' => self::germanDate($now),
			'next_match' => null,
			'tasks' => self::getTaskCounts($db, (int) $userId),
			'squad' => array('players' => 0, 'injured' => 0, 'returning_soon' => 0),
			'transfers' => array('offers' => 0, 'negotiations' => 0, 'auctions_today' => 0),
			'finance' => array('budget' => 0, 'club_value' => 0),
			'today' => array()
		);
		if ((int) $clubId < 1) return $home;

		$clubId = (int) $clubId;
		$sql = "SELECT M.id,M.datum,M.home_verein,M.gast_verein,VH.name AS home_name,VH.bild AS home_picture,VG.name AS away_name,VG.bild AS away_picture,COALESCE(NULLIF(L.name,''),NULLIF(M.pokalname,''),M.spieltyp) AS competition FROM `spiel` M LEFT JOIN `verein` VH ON VH.id=M.home_verein LEFT JOIN `verein` VG ON VG.id=M.gast_verein LEFT JOIN `liga` L ON L.id=M.liga_id WHERE M.datum>" . $now . " AND (M.berechnet IS NULL OR M.berechnet!='1') AND (M.home_verein=" . $clubId . " OR M.gast_verein=" . $clubId . ") ORDER BY M.datum ASC LIMIT 1";
		$result = @$db->connection->query($sql);
		if ($result && ($row = $result->fetch_assoc())) {
			$home['next_match'] = array(
				'id' => (int) $row['id'], 'timestamp' => (int) $row['datum'],
				'date' => date('d.m.', (int) $row['datum']), 'time' => date('H:i', (int) $row['datum']),
				'home_name' => (string) $row['home_name'], 'away_name' => (string) $row['away_name'],
				'home_picture' => basename(str_replace('\\', '/', (string) $row['home_picture'])),
				'away_picture' => basename(str_replace('\\', '/', (string) $row['away_picture'])),
				'competition' => (string) $row['competition'], 'url' => '?page=match&id=' . (int) $row['id']
			);
		}
		if ($result) $result->free();

		$result = @$db->connection->query("SELECT COUNT(*) AS players,SUM(CASE WHEN `verletzt`>0 THEN 1 ELSE 0 END) AS injured,SUM(CASE WHEN `verletzt` BETWEEN 1 AND 3 THEN 1 ELSE 0 END) AS returning_soon FROM `spieler` WHERE `verein_id`=" . $clubId);
		if ($result && ($row = $result->fetch_assoc())) {
			$home['squad'] = array('players' => (int) $row['players'], 'injured' => (int) $row['injured'], 'returning_soon' => (int) $row['returning_soon']);
		}
		if ($result) $result->free();

		$result = @$db->connection->query("SELECT COUNT(*) AS offers FROM `transfer_offer` WHERE `receiver_club_id`=" . $clubId . " AND (`rejected_date`=0 OR `admin_approval_pending`='1')");
		if ($result && ($row = $result->fetch_assoc())) $home['transfers']['offers'] = (int) $row['offers'];
		if ($result) $result->free();
		$home['transfers']['negotiations'] = $home['transfers']['offers'];

		$tomorrow = strtotime('tomorrow', $now);
		$result = @$db->connection->query("SELECT COUNT(*) AS auctions FROM `spieler` WHERE `transfermarkt`='1' AND `transfer_ende`>=" . $now . " AND `transfer_ende`<" . $tomorrow);
		if ($result && ($row = $result->fetch_assoc())) $home['transfers']['auctions_today'] = (int) $row['auctions'];
		if ($result) $result->free();

		$result = $db->querySelect('finanz_budget', 'verein', 'id=%d', $clubId, 1);
		$row = $result->fetch_array();
		$result->free();
		if ($row) $home['finance']['budget'] = (int) $row['finanz_budget'];
		$result = @$db->connection->query("SELECT COALESCE(SUM(`marktwert`),0) AS club_value FROM `spieler` WHERE `verein_id`=" . $clubId);
		if ($result && ($row = $result->fetch_assoc())) $home['finance']['club_value'] = (int) $row['club_value'];
		if ($result) $result->free();

		if ($home['next_match'] && $home['next_match']['timestamp'] < $tomorrow) $home['today'][] = 'Spiel um ' . $home['next_match']['time'] . ' Uhr';
		if ($home['transfers']['auctions_today'] > 0) $home['today'][] = $home['transfers']['auctions_today'] . ' Transferauktion(en) enden heute';
		if ($home['tasks']['badge'] > 0) $home['today'][] = $home['tasks']['badge'] . ' Aufgabe(n) faellig';
		return $home;
	}

	public static function getMoreData(DbConnection $db, $userId) {
		self::purgeTrash($db, (int) $userId);
		$trash = array();
		$sql = "SELECT 'task' AS item_type,id,title,deleted_at FROM `" . self::TABLE_TASK . "` WHERE user_id=" . (int) $userId . " AND deleted_at>0 UNION ALL SELECT 'note' AS item_type,id,title,deleted_at FROM `" . self::TABLE_NOTE . "` WHERE user_id=" . (int) $userId . " AND deleted_at>0 ORDER BY deleted_at DESC LIMIT 100";
		$result = $db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) $trash[] = array('type' => $row['item_type'], 'id' => (int) $row['id'], 'title' => $row['title'], 'deleted_at' => (int) $row['deleted_at']);
			$result->free();
		}
		$activity = array('tasks_created' => 0, 'tasks_done' => 0, 'notes_created' => 0, 'completion_rate' => 0);
		$result = $db->connection->query("SELECT COUNT(*) AS created,SUM(status='done') AS done FROM `" . self::TABLE_TASK . "` WHERE user_id=" . (int) $userId);
		if ($result && ($row = $result->fetch_assoc())) {
			$activity['tasks_created'] = (int) $row['created'];
			$activity['tasks_done'] = (int) $row['done'];
			$activity['completion_rate'] = $activity['tasks_created'] ? (int) round($activity['tasks_done'] * 100 / $activity['tasks_created']) : 0;
		}
		if ($result) $result->free();
		$result = $db->connection->query("SELECT COUNT(*) AS created FROM `" . self::TABLE_NOTE . "` WHERE user_id=" . (int) $userId);
		if ($result && ($row = $result->fetch_assoc())) $activity['notes_created'] = (int) $row['created'];
		if ($result) $result->free();
		return array('settings' => self::getSettings($db, $userId), 'trash' => $trash, 'activity' => $activity);
	}

	public static function saveTask(DbConnection $db, $userId, array $input, $clubId) {
		$userId = (int) $userId;
		$id = isset($input['id']) ? (int) $input['id'] : 0;
		$title = self::cleanText(isset($input['title']) ? $input['title'] : '', 160);
		if ($title === '') throw new InvalidArgumentException('Bitte einen Titel fuer die Aufgabe eingeben.');
		$columns = array(
			'user_id' => $userId,
			'title' => $title,
			'description' => self::cleanText(isset($input['description']) ? $input['description'] : '', 1000, true),
			'category' => self::allow(isset($input['category']) ? $input['category'] : 'other', self::$taskCategories, 'other'),
			'priority' => self::allow(isset($input['priority']) ? $input['priority'] : 'normal', self::$priorities, 'normal'),
			'due_mode' => self::allow(isset($input['due_mode']) ? $input['due_mode'] : 'none', self::$dueModes, 'none'),
			'updated_at' => getNowAsTimestamp()
		);
		$columns['due_at'] = self::resolveDueAt($db, $columns['due_mode'], isset($input['due_date']) ? $input['due_date'] : '', (int) $clubId);
		if ($id > 0) {
			self::assertOwner($db, self::TABLE_TASK, $id, $userId, 'Aufgabe');
			$db->queryUpdate($columns, self::TABLE_TASK, 'id=%d AND user_id=%d', array($id, $userId));
			return $id;
		}
		$columns['status'] = 'open';
		$columns['created_at'] = getNowAsTimestamp();
		$db->queryInsert($columns, self::TABLE_TASK, array('description'));
		return (int) $db->getLastInsertedId();
	}

	public static function saveNote(DbConnection $db, $userId, array $input) {
		$userId = (int) $userId;
		$id = isset($input['id']) ? (int) $input['id'] : 0;
		$title = self::cleanText(isset($input['title']) ? $input['title'] : '', 160);
		if ($title === '') throw new InvalidArgumentException('Bitte einen Titel fuer die Notiz eingeben.');
		$columns = array(
			'user_id' => $userId, 'title' => $title,
			'content' => self::cleanText(isset($input['content']) ? $input['content'] : '', 5000, true),
			'category' => self::allow(isset($input['category']) ? $input['category'] : 'other', self::$noteCategories, 'other'),
			'is_pinned' => !empty($input['is_pinned']) ? 1 : 0, 'updated_at' => getNowAsTimestamp()
		);
		if ($id > 0) {
			self::assertOwner($db, self::TABLE_NOTE, $id, $userId, 'Notiz');
			$db->queryUpdate($columns, self::TABLE_NOTE, 'id=%d AND user_id=%d', array($id, $userId));
			return $id;
		}
		$columns['created_at'] = getNowAsTimestamp();
		$db->queryInsert($columns, self::TABLE_NOTE, array('content'));
		return (int) $db->getLastInsertedId();
	}

	public static function toggleTask(DbConnection $db, $userId, $id, $done) {
		self::assertOwner($db, self::TABLE_TASK, $id, $userId, 'Aufgabe');
		$now = getNowAsTimestamp();
		$db->queryUpdate(array('status' => $done ? 'done' : 'open', 'completed_at' => $done ? $now : 0, 'updated_at' => $now), self::TABLE_TASK, 'id=%d AND user_id=%d', array((int) $id, (int) $userId));
	}

	public static function pinNote(DbConnection $db, $userId, $id, $pinned) {
		self::assertOwner($db, self::TABLE_NOTE, $id, $userId, 'Notiz');
		$db->queryUpdate(array('is_pinned' => $pinned ? 1 : 0, 'updated_at' => getNowAsTimestamp()), self::TABLE_NOTE, 'id=%d AND user_id=%d', array((int) $id, (int) $userId));
	}

	public static function deleteItem(DbConnection $db, $userId, $type, $id) {
		$table = $type === 'note' ? self::TABLE_NOTE : self::TABLE_TASK;
		self::assertOwner($db, $table, $id, $userId, $type === 'note' ? 'Notiz' : 'Aufgabe');
		$db->queryUpdate(array('deleted_at' => getNowAsTimestamp(), 'updated_at' => getNowAsTimestamp()), $table, 'id=%d AND user_id=%d', array((int) $id, (int) $userId));
	}

	public static function restoreItem(DbConnection $db, $userId, $type, $id) {
		$table = $type === 'note' ? self::TABLE_NOTE : self::TABLE_TASK;
		self::assertOwner($db, $table, $id, $userId, $type === 'note' ? 'Notiz' : 'Aufgabe', true);
		$db->queryUpdate(array('deleted_at' => 0, 'updated_at' => getNowAsTimestamp()), $table, 'id=%d AND user_id=%d', array((int) $id, (int) $userId));
	}

	public static function noteToTask(DbConnection $db, $userId, $id, $clubId) {
		self::assertOwner($db, self::TABLE_NOTE, $id, $userId, 'Notiz');
		$result = $db->querySelect('*', self::TABLE_NOTE, 'id=%d AND user_id=%d', array((int) $id, (int) $userId), 1);
		$row = $result->fetch_array();
		$result->free();
		return self::saveTask($db, $userId, array('title' => $row['title'], 'description' => $row['content'], 'category' => in_array($row['category'], self::$taskCategories, true) ? $row['category'] : 'other'), $clubId);
	}

	public static function saveSettings(DbConnection $db, $userId, array $input) {
		$values = array(
			'reminders_enabled' => !empty($input['reminders_enabled']) ? 1 : 0,
			'sound_enabled' => !empty($input['sound_enabled']) ? 1 : 0,
			'badges_enabled' => !empty($input['badges_enabled']) ? 1 : 0,
			'updated_at' => getNowAsTimestamp()
		);
		$result = $db->querySelect('user_id', self::TABLE_SETTINGS, 'user_id=%d', (int) $userId, 1);
		$exists = (bool) $result->fetch_array();
		$result->free();
		if ($exists) $db->queryUpdate($values, self::TABLE_SETTINGS, 'user_id=%d', (int) $userId);
		else {
			$values['user_id'] = (int) $userId;
			$db->queryInsert($values, self::TABLE_SETTINGS);
		}
	}

	private static function getSettings(DbConnection $db, $userId) {
		$settings = array('reminders' => true, 'sound' => false, 'badges' => true);
		$result = $db->querySelect('*', self::TABLE_SETTINGS, 'user_id=%d', (int) $userId, 1);
		$row = $result->fetch_array();
		$result->free();
		if ($row) $settings = array('reminders' => (bool) $row['reminders_enabled'], 'sound' => (bool) $row['sound_enabled'], 'badges' => (bool) $row['badges_enabled']);
		return $settings;
	}

	private static function getTaskCounts(DbConnection $db, $userId) {
		$endToday = strtotime('tomorrow', getNowAsTimestamp()) - 1;
		$sql = "SELECT COUNT(*) AS total_count,SUM(status='open') AS open_count,SUM(status='done') AS done_count,SUM(status='open' AND due_at>0 AND due_at<=" . (int) $endToday . ") AS badge_count FROM `" . self::TABLE_TASK . "` WHERE user_id=" . (int) $userId . " AND deleted_at=0";
		$result = $db->connection->query($sql);
		$row = $result ? $result->fetch_assoc() : array();
		if ($result) $result->free();
		return array('all' => (int) @$row['total_count'], 'open' => (int) @$row['open_count'], 'done' => (int) @$row['done_count'], 'badge' => (int) @$row['badge_count']);
	}

	private static function resolveDueAt(DbConnection $db, $mode, $customDate, $clubId) {
		$now = getNowAsTimestamp();
		if ($mode === 'today') return strtotime('tomorrow', $now) - 1;
		if ($mode === 'tomorrow') return strtotime('+2 days midnight', $now) - 1;
		if ($mode === 'custom') {
			$date = trim((string) $customDate);
			if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new InvalidArgumentException('Bitte ein gueltiges Faelligkeitsdatum waehlen.');
			$timestamp = strtotime($date . ' 23:59:59');
			if (!$timestamp) throw new InvalidArgumentException('Das Faelligkeitsdatum ist ungueltig.');
			return (int) $timestamp;
		}
		if ($mode === 'next_match' && $clubId > 0) {
			$result = $db->querySelect('MIN(datum) AS due_at', 'spiel', "datum>%d AND (berechnet IS NULL OR berechnet!='1') AND (home_verein=%d OR gast_verein=%d)", array($now, $clubId, $clubId), 1);
			$row = $result->fetch_array(); $result->free();
			return max(0, (int) @$row['due_at']);
		}
		if ($mode === 'transfer_deadline') {
			$result = $db->querySelect('MIN(transfer_ende) AS due_at', 'spieler', "transfermarkt='1' AND transfer_ende>%d", $now, 1);
			$row = $result->fetch_array(); $result->free();
			return max(0, (int) @$row['due_at']);
		}
		return 0;
	}

	private static function serializeTask(array $row) {
		return array('id' => (int) $row['id'], 'title' => (string) $row['title'], 'description' => (string) $row['description'], 'category' => (string) $row['category'], 'priority' => (string) $row['priority'], 'due_mode' => (string) $row['due_mode'], 'due_at' => (int) $row['due_at'], 'due_date' => ((int) $row['due_at'] > 0) ? date('Y-m-d', (int) $row['due_at']) : '', 'link_url' => (string) $row['link_url'], 'link_label' => (string) $row['link_label'], 'status' => (string) $row['status']);
	}

	private static function serializeNote(array $row) {
		return array('id' => (int) $row['id'], 'title' => (string) $row['title'], 'content' => (string) $row['content'], 'category' => (string) $row['category'], 'is_pinned' => (bool) $row['is_pinned'], 'updated_at' => (int) $row['updated_at']);
	}

	private static function assertOwner(DbConnection $db, $table, $id, $userId, $label, $includeDeleted = false) {
		$where = 'id=%d AND user_id=%d' . ($includeDeleted ? '' : ' AND deleted_at=0');
		$result = $db->querySelect('id', $table, $where, array((int) $id, (int) $userId), 1);
		$row = $result->fetch_array(); $result->free();
		if (!$row) throw new RuntimeException($label . ' nicht gefunden.');
	}

	private static function purgeTrash(DbConnection $db, $userId) {
		$cutoff = getNowAsTimestamp() - 7 * 86400;
		$db->queryDelete(self::TABLE_TASK, 'user_id=%d AND deleted_at>0 AND deleted_at<%d', array((int) $userId, $cutoff));
		$db->queryDelete(self::TABLE_NOTE, 'user_id=%d AND deleted_at>0 AND deleted_at<%d', array((int) $userId, $cutoff));
	}

	private static function runSchemaQuery(DbConnection $db, $sql, $label) {
		if (!$db->connection->query($sql)) throw new RuntimeException($label . ' konnte nicht angelegt werden: ' . $db->connection->error);
	}

	private static function germanDate($timestamp) {
		$days = array('Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag');
		$months = array(1 => 'Januar', 'Februar', 'Maerz', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember');
		return $days[(int) date('w', $timestamp)] . ', ' . date('d.', $timestamp) . ' ' . $months[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
	}

	private static function allow($value, array $allowed, $fallback) {
		$value = trim((string) $value);
		return in_array($value, $allowed, true) ? $value : $fallback;
	}

	private static function cleanText($value, $length, $multiline = false) {
		$value = trim(strip_tags((string) $value));
		if (!$multiline) $value = preg_replace('/\s+/', ' ', $value);
		if (function_exists('mb_substr')) return mb_substr($value, 0, $length, 'UTF-8');
		return substr($value, 0, $length);
	}
}
