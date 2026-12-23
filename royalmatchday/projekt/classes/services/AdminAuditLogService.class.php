<?php
/**
 * Revisionssicheres Admin-Audit fuer kritische Aenderungen.
 *
 * Die Fachseiten behalten ihre bestehende Logik. Dieses Protokoll dokumentiert,
 * wer wann welche kritische Adminaktion ausgefuehrt hat.
 */
class AdminAuditLogService {
	const TABLE = 'admin_action_audit';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
		self::installSchema($db);
	}

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`admin_id` int(10) unsigned NOT NULL DEFAULT 0,
			`admin_name` varchar(120) NOT NULL DEFAULT '',
			`action_key` varchar(80) NOT NULL DEFAULT '',
			`target_type` varchar(60) NOT NULL DEFAULT '',
			`target_id` varchar(120) NOT NULL DEFAULT '',
			`severity` varchar(16) NOT NULL DEFAULT 'info',
			`summary` varchar(255) NOT NULL DEFAULT '',
			`payload_json` mediumtext NULL,
			`ip_address` varchar(64) NOT NULL DEFAULT '',
			`user_agent` varchar(255) NOT NULL DEFAULT '',
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_admin_action_audit_admin` (`admin_id`,`created_at`),
			KEY `idx_admin_action_audit_action` (`action_key`,`created_at`),
			KEY `idx_admin_action_audit_target` (`target_type`,`target_id`),
			KEY `idx_admin_action_audit_severity` (`severity`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Admin-Audit-Tabelle konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function record(DbConnection $db, $adminId, $adminName, $actionKey, $targetType, $targetId, $summary, array $payload = array(), $severity = 'info') {
		if (!self::tableExists($db)) return false;
		$severity = in_array((string) $severity, array('info','warn','critical'), true) ? (string) $severity : 'info';
		try {
			$db->queryInsert(array(
				'admin_id' => (string) max(0, (int) $adminId),
				'admin_name' => substr((string) $adminName, 0, 120),
				'action_key' => substr((string) $actionKey, 0, 80),
				'target_type' => substr((string) $targetType, 0, 60),
				'target_id' => substr((string) $targetId, 0, 120),
				'severity' => $severity,
				'summary' => substr((string) $summary, 0, 255),
				'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
				'ip_address' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
				'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
				'created_at' => (string) time(),
			), self::TABLE);
			return true;
		} catch (Throwable $e) {
			return false;
		}
	}

	public static function latest(DbConnection $db, $limit = 50, array $filters = array()) {
		if (!self::tableExists($db)) return array();
		$where = array('1=1');
		$params = array();
		if (!empty($filters['action_key'])) {
			$where[] = 'action_key = "%s"';
			$params[] = (string) $filters['action_key'];
		}
		if (!empty($filters['severity'])) {
			$where[] = 'severity = "%s"';
			$params[] = (string) $filters['severity'];
		}
		if (!empty($filters['admin_id'])) {
			$where[] = 'admin_id = %d';
			$params[] = (int) $filters['admin_id'];
		}
		$whereSql = implode(' AND ', $where) . ' ORDER BY id DESC';
		$r = $db->querySelect('*', self::TABLE, $whereSql, count($params) === 1 ? $params[0] : $params, max(1, min(250, (int) $limit)));
		$out = array();
		while ($row = $r->fetch_array()) $out[] = $row;
		$r->free();
		return $out;
	}

	public static function dashboard(DbConnection $db) {
		$out = array('ready' => self::tableExists($db), 'total' => 0, 'critical' => 0, 'warn' => 0, 'recent' => array());
		if (!$out['ready']) return $out;
		$out['total'] = self::countRows($db, '1=1');
		$out['critical'] = self::countRows($db, 'severity = "critical"');
		$out['warn'] = self::countRows($db, 'severity = "warn"');
		$out['recent'] = self::latest($db, 8);
		return $out;
	}

	public static function tableExists(DbConnection $db) {
		$table = $db->connection->real_escape_string(self::TABLE);
		$r = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if (!$r) return false;
		$ok = $r->num_rows > 0;
		$r->free();
		return $ok;
	}

	private static function countRows(DbConnection $db, $where) {
		$r = $db->querySelect('COUNT(*) AS amount', self::TABLE, $where, array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['amount'] ?? 0);
	}
}
