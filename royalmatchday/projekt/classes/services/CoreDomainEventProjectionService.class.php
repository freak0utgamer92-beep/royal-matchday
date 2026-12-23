<?php

/**
 * Queryable integration journal for project-wide domain events.
 *
 * It is intentionally separate from business history. Its purpose is to show
 * administrators which typed projection really ran for which event.
 */
final class CoreDomainEventProjectionService {
	const TABLE = 'core_domain_event_projection';

	public static function record(DbConnection $db, $eventType, $handlerKey, array $payload) {
		self::assertSchemaInstalled($db);
		$eventKey = trim((string) ($payload['event_key'] ?? ''));
		if ($eventKey === '') {
			throw new InvalidArgumentException('Core projection requires event_key.');
		}
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($json === false) {
			throw new InvalidArgumentException('Core projection payload could not be encoded.');
		}
		$sql = "INSERT INTO `" . self::TABLE . "` "
			. "(`event_key`,`event_type`,`handler_key`,`payload_checksum`,`processed_at`) VALUES "
			. "('" . $db->connection->real_escape_string(substr($eventKey, 0, 160)) . "',"
			. "'" . $db->connection->real_escape_string(substr((string) $eventType, 0, 80)) . "',"
			. "'" . $db->connection->real_escape_string(substr((string) $handlerKey, 0, 100)) . "',"
			. "'" . hash('sha256', $json) . "'," . (int) getNowAsTimestamp() . ") "
			. "ON DUPLICATE KEY UPDATE payload_checksum=VALUES(payload_checksum),processed_at=VALUES(processed_at)";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Core projection could not be recorded: ' . $db->connection->error);
		}
		return true;
	}

	public static function statusByType(DbConnection $db) {
		self::assertSchemaInstalled($db);
		$result = $db->querySelect(
			'event_type,COUNT(*) AS amount,MAX(processed_at) AS last_processed_at',
			self::TABLE,
			'1=1 GROUP BY event_type ORDER BY event_type ASC',
			array()
		);
		$rows = array();
		while ($row = $result->fetch_array()) $rows[(string) $row['event_type']] = $row;
		$result->free();
		return $rows;
	}

	private static function assertSchemaInstalled(DbConnection $db) {
		$table = $db->connection->real_escape_string(self::TABLE);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $result && $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists) {
			throw new RuntimeException('Missing migration table ' . self::TABLE . '. Run database migrations.');
		}
	}

	private function __construct() {
	}
}

?>
