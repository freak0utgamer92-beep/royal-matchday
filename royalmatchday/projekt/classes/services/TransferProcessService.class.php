<?php

/**
 * Gemeinsame, nachvollziehbare Prozessspur für Manager-, TransferRoom- und KI-Transfers.
 * Die eigentliche Fachlogik bleibt in transfer_offer/transfer_angebot und den vorhandenen Services.
 */
class TransferProcessService {
	const TABLE = 'core_transfer_process';
	const TABLE_HISTORY = 'core_transfer_process_history';

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`source_type` varchar(32) NOT NULL,
			`source_ref_id` int(10) unsigned NOT NULL DEFAULT 0,
			`buyer_club_id` int(10) unsigned NOT NULL DEFAULT 0,
			`seller_club_id` int(10) unsigned NOT NULL DEFAULT 0,
			`player_id` int(10) unsigned NOT NULL DEFAULT 0,
			`offer_id` int(10) unsigned NOT NULL DEFAULT 0,
			`state` varchar(24) NOT NULL DEFAULT '" . TransferStatus::NEED . "',
			`reason_code` varchar(64) NOT NULL DEFAULT '',
			`context_json` text NULL,
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_transfer_process_source` (`source_type`,`source_ref_id`),
			KEY `idx_transfer_process_state` (`state`,`updated_at`),
			KEY `idx_transfer_process_club` (`buyer_club_id`,`seller_club_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		$history = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_HISTORY . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`process_id` bigint(20) unsigned NOT NULL,
			`from_state` varchar(24) NOT NULL DEFAULT '',
			`to_state` varchar(24) NOT NULL DEFAULT '',
			`reason_code` varchar(64) NOT NULL DEFAULT '',
			`context_json` text NULL,
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_transfer_process_history` (`process_id`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($sql) || !$db->connection->query($history)) {
			throw new RuntimeException('Transferprozess-Tabellen konnten nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function record(DbConnection $db, $source, $sourceRefId, $state, array $data = array(), $reason = '') {
		$state = TransferDomain::assertState($state);
		$source = substr(preg_replace('/[^a-z0-9_-]/i', '', (string) $source), 0, 32);
		$sourceRefId = (int) $sourceRefId;
		if ($source === '' || $sourceRefId < 1) return 0;
		$now = getNowAsTimestamp();
		$sourceEsc = $db->connection->real_escape_string($source);
		$q = @$db->connection->query("SELECT * FROM `" . self::TABLE . "` WHERE source_type='" . $sourceEsc . "' AND source_ref_id=" . $sourceRefId . " LIMIT 1");
		$old = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		$context = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($old) {
			TransferDomain::assertTransition((string) $old['state'], $state);
			$processId = (int) $old['id'];
			$db->queryUpdate(array(
				'buyer_club_id' => (string) (int) ($data['buyer_club_id'] ?? $old['buyer_club_id']),
				'seller_club_id' => (string) (int) ($data['seller_club_id'] ?? $old['seller_club_id']),
				'player_id' => (string) (int) ($data['player_id'] ?? $old['player_id']),
				'offer_id' => (string) (int) ($data['offer_id'] ?? $old['offer_id']),
				'state' => $state, 'reason_code' => substr((string) $reason, 0, 64),
				'context_json' => $context ?: '{}', 'updated_at' => (string) $now
			), self::TABLE, 'id = %d', $processId);
			$from = (string) $old['state'];
		} else {
			$db->queryInsert(array(
				'source_type' => $source, 'source_ref_id' => (string) $sourceRefId,
				'buyer_club_id' => (string) (int) ($data['buyer_club_id'] ?? 0),
				'seller_club_id' => (string) (int) ($data['seller_club_id'] ?? 0),
				'player_id' => (string) (int) ($data['player_id'] ?? 0),
				'offer_id' => (string) (int) ($data['offer_id'] ?? 0),
				'state' => $state, 'reason_code' => substr((string) $reason, 0, 64),
				'context_json' => $context ?: '{}', 'created_at' => (string) $now, 'updated_at' => (string) $now
			), self::TABLE, array('context_json'));
			$processId = (int) $db->getLastInsertedId();
			$from = '';
		}
		$db->queryInsert(array('process_id' => (string) $processId, 'from_state' => $from, 'to_state' => $state,
			'reason_code' => substr((string) $reason, 0, 64), 'context_json' => $context ?: '{}', 'created_at' => (string) $now),
			self::TABLE_HISTORY, array('context_json'));
		return $processId;
	}

	public static function completeByOffer(DbConnection $db, $offerId, $transferId) {
		$result = $db->querySelect('*', self::TABLE, 'offer_id = %d', (int) $offerId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if ($row) {
			self::record($db, (string) $row['source_type'], (int) $row['source_ref_id'], TransferStatus::COMPLETED, array(
				'buyer_club_id' => (int) $row['buyer_club_id'], 'seller_club_id' => (int) $row['seller_club_id'],
				'player_id' => (int) $row['player_id'], 'offer_id' => (int) $offerId, 'transfer_id' => (int) $transferId
			), 'transfer_completed');
		}
	}
}

?>
