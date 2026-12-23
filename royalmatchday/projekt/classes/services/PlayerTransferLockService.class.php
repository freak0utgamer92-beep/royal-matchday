<?php

/**
 * Prevents an acquired player from being placed straight back on the market.
 * The current season cycle provides the two natural boundaries: its midpoint
 * (winter break) and planned end (season end).
 */
class PlayerTransferLockService {
	private static $schemaChecked = false;

	public static function ensureSchema(DbConnection $db) {
		if (self::$schemaChecked) return;
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { self::$schemaChecked = true; return; }
		self::$schemaChecked = true;
		$check = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'transfer_resale_lock_until'");
		$exists = ($check && $check->num_rows > 0);
		if ($check) $check->free();
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `transfer_resale_lock_until` int(11) NOT NULL DEFAULT 0 AFTER `last_team_change_date`, ADD KEY `idx_spieler_resale_lock` (`transfer_resale_lock_until`)");
		}
	}

	public static function applyAfterPermanentTransfer(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$until = self::nextBoundary($db, getNowAsTimestamp());
		$changes=['transfer_resale_lock_until'=>(string)$until];
		if (RmdCalendarContractService::installed($db)) $changes['rmd_contract_until']=null;
		$db->queryUpdate($changes,'spieler','id = %d',(int)$playerId);
		return $until;
	}

	public static function isLocked(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$result = $db->querySelect('transfer_resale_lock_until', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row && (int) ($row['transfer_resale_lock_until'] ?? 0) > getNowAsTimestamp();
	}

	public static function getLockMessage(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$result = $db->querySelect('transfer_resale_lock_until', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		$until = (int) ($row['transfer_resale_lock_until'] ?? 0);
		return $until > 0
			? 'Dieser Spieler hat nach seinem Transfer noch eine Verkaufssperre bis ' . date('d.m.Y H:i', $until) . '.'
			: 'Dieser Spieler hat nach seinem Transfer noch eine Verkaufssperre.';
	}

	private static function nextBoundary(DbConnection $db, $now) {
		$now = (int) $now;
		$row = null;
		$result = @$db->connection->query("SELECT start_date,planned_end_date FROM `season_cycle` WHERE start_date > 0 AND planned_end_date > start_date AND (status <> 'completed' OR completed_at = 0) ORDER BY start_date DESC,id DESC LIMIT 1");
		if ($result) {
			$row = $result->fetch_assoc();
			$result->free();
		}
		if ($row) {
			$start = (int) $row['start_date'];
			$end = (int) $row['planned_end_date'];
			$winter = $start + (int) floor(($end - $start) / 2);
			if ($now < $winter) return $winter;
			if ($now < $end) return $end;
		}
		// Legacy installations without season_cycle retain a conservative, finite lock.
		return $now + (90 * 86400);
	}
}

?>
