<?php

class HomeShoutboxService {
	const TABLE = 'home_shoutbox_message';
	const MUTE_TABLE = 'home_shoutbox_mute';
	const REPORT_TABLE = 'home_shoutbox_report';
	const FLOOD_SECONDS = 8;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` INT NOT NULL AUTO_INCREMENT,
			`channel` VARCHAR(20) NOT NULL,
			`user_id` INT NOT NULL,
			`club_id` INT NOT NULL,
			`message` VARCHAR(220) NOT NULL,
			`created_at` INT NOT NULL,
			PRIMARY KEY (`id`),
			INDEX `idx_channel_created` (`channel`, `created_at`),
			INDEX `idx_user_created` (`user_id`, `created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		$db->executeQuery($sql);

		$sql2 = "CREATE TABLE IF NOT EXISTS `" . self::MUTE_TABLE . "` (
			`id` INT NOT NULL AUTO_INCREMENT,
			`user_id` INT NOT NULL,
			`until_ts` INT NOT NULL,
			`reason` VARCHAR(255) NOT NULL,
			`created_by` INT NOT NULL,
			`created_at` INT NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_user` (`user_id`),
			INDEX `idx_until` (`until_ts`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		$db->executeQuery($sql2);

		$sql3 = "CREATE TABLE IF NOT EXISTS `" . self::REPORT_TABLE . "` (
			`id` INT NOT NULL AUTO_INCREMENT,
			`message_id` INT NOT NULL,
			`channel` VARCHAR(20) NOT NULL,
			`reporter_user_id` INT NOT NULL,
			`created_at` INT NOT NULL,
			PRIMARY KEY (`id`),
			INDEX `idx_msg` (`message_id`),
			INDEX `idx_reporter` (`reporter_user_id`),
			INDEX `idx_created` (`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		$db->executeQuery($sql3);
	}

	public static function normalizeChannel($channel) {
		$channel = strtolower(trim((string) $channel));
		if ($channel === 'friendly') $channel = 'matchday';
		if (!in_array($channel, array('chat', 'matchday', 'transfer'))) {
			return 'chat';
		}
		return $channel;
	}

	public static function getMessages(DbConnection $db, $channel, $limit = 50) {
		$channel = self::normalizeChannel($channel);
		$limit = max(1, min(100, (int) $limit));
		$columns = array(
			'M.id' => 'id',
			'M.message' => 'message',
			'M.created_at' => 'created_at',
			'M.user_id' => 'user_id',
			'U.nick' => 'user_name',
			'V.id' => 'club_id',
			'V.name' => 'club_name',
			'V.bild' => 'club_picture'
		);
		$from = self::TABLE . ' AS M'
			. ' INNER JOIN `user` AS U ON U.id = M.user_id'
			. ' LEFT JOIN verein AS V ON V.id = M.club_id';
		$where = 'M.channel = \'%s\' ORDER BY M.id DESC';
		$res = $db->querySelect($columns, $from, $where, $channel, $limit);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return array_reverse($rows);
	}

	public static function canPostNow(DbConnection $db, $userId, $nowTs) {
		$userId = (int) $userId;
		$nowTs = (int) $nowTs;
		$res = $db->querySelect(array('created_at'), self::TABLE, 'user_id = %d ORDER BY id DESC', $userId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return TRUE;
		}
		$lastTs = (int) $row['created_at'];
		return (($nowTs - $lastTs) >= self::FLOOD_SECONDS);
	}

	public static function createMessage(DbConnection $db, $channel, $userId, $clubId, $message, $nowTs) {
		$db->queryInsert(array(
			'channel' => self::normalizeChannel($channel),
			'user_id' => (int) $userId,
			'club_id' => (int) $clubId,
			'message' => trim((string) $message),
			'created_at' => (int) $nowTs
		), self::TABLE);
	}

	public static function getMuteUntil(DbConnection $db, $userId, $nowTs) {
		$userId = (int) $userId;
		$nowTs = (int) $nowTs;
		$res = $db->querySelect(array('until_ts'), self::MUTE_TABLE, 'user_id = %d', $userId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return 0;
		}
		$until = (int) $row['until_ts'];
		if ($until > $nowTs) {
			return $until;
		}
		// cleanup expired mute
		$db->queryDelete(self::MUTE_TABLE, 'user_id = %d', $userId);
		return 0;
	}

	public static function muteUser(DbConnection $db, $userId, $untilTs, $reason, $createdBy, $nowTs) {
		$userId = (int) $userId;
		$untilTs = (int) $untilTs;
		$db->queryDelete(self::MUTE_TABLE, 'user_id = %d', $userId);
		$db->queryInsert(array(
			'user_id' => $userId,
			'until_ts' => $untilTs,
			'reason' => substr((string) $reason, 0, 255),
			'created_by' => (int) $createdBy,
			'created_at' => (int) $nowTs
		), self::MUTE_TABLE);
	}

	public static function unmuteUser(DbConnection $db, $userId) {
		$db->queryDelete(self::MUTE_TABLE, 'user_id = %d', (int) $userId);
	}

	public static function createReport(DbConnection $db, $messageId, $channel, $reporterUserId, $nowTs) {
		$db->queryInsert(array(
			'message_id' => (int) $messageId,
			'channel' => self::normalizeChannel($channel),
			'reporter_user_id' => (int) $reporterUserId,
			'created_at' => (int) $nowTs
		), self::REPORT_TABLE);
	}
}

?>
