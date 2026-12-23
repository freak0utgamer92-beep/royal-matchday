<?php

/**
 * Stores player-strength reports submitted from a club profile.
 * The table is intentionally small: a currently open report is shared by all
 * managers, while the most recent reporter and timestamp stay visible to the
 * admin who handles the correction.
 */
class PlayerStrengthReportService {

	const TABLE = 'player_strength_report';

	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`player_id` int(10) unsigned NOT NULL,
			`club_id` int(10) unsigned NOT NULL,
			`reporter_user_id` int(10) unsigned NOT NULL DEFAULT 0,
			`reporter_name` varchar(120) NOT NULL DEFAULT '',
			`player_name` varchar(190) NOT NULL DEFAULT '',
			`ws_strength` tinyint unsigned NOT NULL DEFAULT 0,
			`fminside_rating` smallint unsigned NOT NULL DEFAULT 0,
			`status` varchar(32) NOT NULL DEFAULT 'open',
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			`resolved_at` int(10) unsigned NOT NULL DEFAULT 0,
			`notification_sent_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_open_player_report` (`player_id`,`status`),
			KEY `idx_strength_report_open` (`status`,`updated_at`),
			KEY `idx_strength_report_club` (`club_id`,`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Die Tabelle für Stärkemeldungen konnte nicht angelegt werden.');
		}
		// Installationen mit der zuerst ausgelieferten Meldungstabelle erhalten
		// das Zustellmerkmal nachträglich. So wird jede Rückmeldung genau einmal
		// versendet, auch wenn sie schon vor diesem Update erledigt wurde.
		if (!self::hasColumn($db, 'notification_sent_at')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `notification_sent_at` int(10) unsigned NOT NULL DEFAULT 0 AFTER `resolved_at`");
		}
	}

	public static function createReport(WebSoccer $websoccer, DbConnection $db, $playerId, $clubId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		$clubId = (int) $clubId;
		if ($playerId < 1 || $clubId < 1) throw new InvalidArgumentException('Ungültiger Spieler.');
		$user = $websoccer->getUser();
		$userId = $user ? (int) $user->id : 0;
		if ($userId < 1) throw new AccessDeniedException(getMessage('error_access_denied'));
		// Do not rely solely on the session club: it can lag behind a manager or
		// deputy assignment. Verify the effective assignment of the submitted club.
		$ownershipResult = $db->querySelect(
			'id',
			'verein',
			'id = %d AND (user_id = %d OR user_id_actual = %d)',
			array($clubId, $userId, $userId),
			1
		);
		$mayReport = $ownershipResult && $ownershipResult->fetch_array();
		if ($ownershipResult) $ownershipResult->free();
		$ownClubId = (int) $user->getClubId($websoccer, $db);
		if (!$mayReport && class_exists('ReserveTeamsDataService')) {
			$mayReport = ReserveTeamsDataService::isClubInUserStructure($db, $ownClubId, $clubId);
		}
		if (!$mayReport) throw new AccessDeniedException(getMessage('error_access_denied'));

		$result = $db->querySelect(
			'P.id,P.verein_id,P.vorname,P.nachname,P.w_staerke,P.fminside_rating,V.name AS club_name',
			'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id',
			'P.id = %d AND P.verein_id = %d AND P.status = \'1\'',
			array($playerId, $clubId),
			1
		);
		$player = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$player) throw new Exception('Der Spieler gehört nicht zu diesem Verein oder ist nicht mehr aktiv.');

		// Legacy installations do not have spieler.pseudonym. The report only
		// needs a human-readable label, so use the stable name columns.
		$name = trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
		$now = getNowAsTimestamp();
		$reporter = trim((string) ($user->nick ?? 'Manager'));
		$escape = function($value) use ($db) { return $db->connection->real_escape_string((string) $value); };
		$sql = "INSERT INTO `" . self::TABLE . "` (`player_id`,`club_id`,`reporter_user_id`,`reporter_name`,`player_name`,`ws_strength`,`fminside_rating`,`status`,`created_at`,`updated_at`) VALUES ("
			. $playerId . ',' . $clubId . ',' . $userId . ',\'' . $escape($reporter) . '\',\'' . $escape($name) . '\','
			. max(0, (int) ($player['w_staerke'] ?? 0)) . ',' . max(0, (int) ($player['fminside_rating'] ?? 0))
			. ",'open'," . $now . ',' . $now . ") ON DUPLICATE KEY UPDATE `reporter_user_id`=VALUES(`reporter_user_id`),`reporter_name`=VALUES(`reporter_name`),`player_name`=VALUES(`player_name`),`ws_strength`=VALUES(`ws_strength`),`fminside_rating`=VALUES(`fminside_rating`),`updated_at`=VALUES(`updated_at`)";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Die Stärkemeldung konnte nicht gespeichert werden.');
		return array('player_name' => $name, 'club_name' => (string) ($player['club_name'] ?? ''), 'was_existing' => $db->connection->affected_rows === 2);
	}

	public static function getOpenReports(DbConnection $db, $limit = 100) {
		self::ensureSchema($db);
		$limit = max(1, min(250, (int) $limit));
		$result = $db->querySelect('R.*,V.name AS club_name', self::TABLE . ' AS R LEFT JOIN verein AS V ON V.id = R.club_id', "R.status = 'open' ORDER BY R.updated_at DESC, R.id DESC", array(), $limit);
		$rows = array();
		while ($result && ($row = $result->fetch_array())) $rows[] = $row;
		if ($result) $result->free();
		return $rows;
	}

	public static function resolveReport(DbConnection $db, $reportId) {
		self::ensureSchema($db);
		$reportId = (int) $reportId;
		if ($reportId < 1) return false;
		// Keep the unique (player_id,status) key free for a future report of the
		// same player. The ID makes every resolved state distinct.
		$db->queryUpdate(array('status' => 'resolved_' . $reportId, 'resolved_at' => getNowAsTimestamp(), 'updated_at' => getNowAsTimestamp()), self::TABLE, 'id = %d AND status = \'open\'', $reportId);
		return true;
	}

	/** Marks every currently open report as resolved and returns the affected count. */
	public static function resolveAllOpenReports(DbConnection $db) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		$sql = "UPDATE `" . self::TABLE . "` SET `status`=CONCAT('resolved_', `id`), `resolved_at`=" . (int) $now . ", `updated_at`=" . (int) $now . " WHERE `status`='open'";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Die Stärkemeldungen konnten nicht als erledigt markiert werden.');
		}
		return max(0, (int) $db->connection->affected_rows);
	}

	/**
	 * Sends the manager(s) a mailbox message once an admin has handled their
	 * report. This also catches reports resolved before notifications existed.
	 */
	public static function notifyResolvedReports(WebSoccer $websoccer, DbConnection $db, $limit = 500) {
		self::ensureSchema($db);
		if (!class_exists('NotificationsDataService')) return 0;
		$limit = max(1, min(1000, (int) $limit));
		$hasTimestampColumn = self::hasColumn($db, 'notification_sent_at');
		$where = "R.status LIKE 'resolved_%' AND RIGHT(R.status, 9) <> '_notified'";
		if ($hasTimestampColumn) $where .= ' AND R.notification_sent_at = 0';
		$result = $db->querySelect(
			"R.*,V.name AS club_name,CASE WHEN V.user_id_actual > 0 THEN V.user_id_actual ELSE V.user_id END AS club_user_id",
			self::TABLE . ' AS R LEFT JOIN verein AS V ON V.id = R.club_id',
			$where . ' ORDER BY R.resolved_at ASC, R.id ASC',
			array(),
			$limit
		);
		$sent = 0;
		while ($result && ($report = $result->fetch_array())) {
			$recipients = array();
			foreach (array((int) ($report['reporter_user_id'] ?? 0), (int) ($report['club_user_id'] ?? 0)) as $userId) {
				if ($userId > 0) $recipients[$userId] = true;
			}
			if (!count($recipients)) continue;
			foreach (array_keys($recipients) as $userId) {
				NotificationsDataService::createNotification(
					$websoccer,
					$db,
					(int) $userId,
					'player_strength_report_resolved_notification',
					array(
						'player' => (string) ($report['player_name'] ?? 'Der gemeldete Spieler'),
						'club' => (string) ($report['club_name'] ?? '')
					),
					'player_strength_report',
					'player',
					'id=' . (int) ($report['player_id'] ?? 0),
					(int) ($report['club_id'] ?? 0)
				);
			}
			$updates = array('status' => substr((string) $report['status'], 0, 22) . '_notified');
			if ($hasTimestampColumn) $updates['notification_sent_at'] = getNowAsTimestamp();
			$db->queryUpdate($updates, self::TABLE, 'id = %d', (int) $report['id']);
			$sent += count($recipients);
		}
		if ($result) $result->free();
		return $sent;
	}

	private static function hasColumn(DbConnection $db, $column) {
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . self::TABLE . "` LIKE '" . $db->connection->real_escape_string((string) $column) . "'");
		$hasColumn = $result && $result->num_rows > 0;
		if ($result) $result->free();
		return $hasColumn;
	}
}

?>
