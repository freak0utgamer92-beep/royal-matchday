<?php

/**
 * Durable domain-event outbox with synchronous fast-path and retry support.
 *
 * Business operations store an event in the same transaction as their
 * authoritative data. Handlers run after commit and are tracked separately,
 * so a failed projection can be retried without repeating successful handlers.
 */
class DomainEventOutboxService {
	const TABLE_EVENT = 'core_domain_event';
	const TABLE_HANDLER = 'core_domain_event_handler';
	const LOCK_TIMEOUT = 300;
	const MAX_ATTEMPTS = 12;

	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db, $force = false) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$force && class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		if (self::$_schemaEnsured) {
			return;
		}
		$sqlEvent = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_EVENT . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`event_key` varchar(160) NOT NULL,
			`event_type` varchar(80) NOT NULL,
			`aggregate_type` varchar(40) NOT NULL DEFAULT '',
			`aggregate_id` int(10) unsigned NOT NULL DEFAULT 0,
			`payload_json` mediumtext NOT NULL,
			`status` varchar(20) NOT NULL DEFAULT 'pending',
			`attempts` smallint(5) unsigned NOT NULL DEFAULT 0,
			`next_attempt_at` int(10) unsigned NOT NULL DEFAULT 0,
			`last_error` text NULL,
			`created_at` int(10) unsigned NOT NULL DEFAULT 0,
			`processed_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_core_domain_event_key` (`event_key`),
			KEY `idx_core_domain_event_dispatch` (`status`,`next_attempt_at`,`id`),
			KEY `idx_core_domain_event_aggregate` (`aggregate_type`,`aggregate_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		$sqlHandler = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_HANDLER . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`event_id` bigint(20) unsigned NOT NULL,
			`handler_key` varchar(100) NOT NULL,
			`status` varchar(20) NOT NULL DEFAULT 'pending',
			`attempts` smallint(5) unsigned NOT NULL DEFAULT 0,
			`locked_at` int(10) unsigned NOT NULL DEFAULT 0,
			`last_error` text NULL,
			`processed_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_core_domain_event_handler` (`event_id`,`handler_key`),
			KEY `idx_core_domain_event_handler_status` (`status`,`locked_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sqlEvent)) {
			throw new Exception('Domain event table could not be created: ' . $db->connection->error);
		}
		if (!@$db->connection->query($sqlHandler)) {
			throw new Exception('Domain event handler table could not be created: ' . $db->connection->error);
		}
		self::$_schemaEnsured = true;
	}

	/**
	 * Stores one unique event and immediately tries its handlers.
	 *
	 * Re-publishing the same event_key is safe and resumes incomplete handlers.
	 */
	public static function publish(WebSoccer $websoccer, DbConnection $db, $eventType, $aggregateType,
			$aggregateId, $eventKey, array $payload, $dispatchNow = true) {
		self::ensureSchema($db);
		$eventId = self::store($db, $eventType, $aggregateType, $aggregateId, $eventKey, $payload, false);
		if ($dispatchNow && $eventId > 0) {
			self::processEventById($websoccer, $db, $eventId);
		}
		return $eventId;
	}

	/**
	 * Stores an event without executing handlers.
	 *
	 * Set $allowSchemaCreation to false for transactional business operations:
	 * CREATE TABLE implicitly commits in MySQL and would break atomicity.
	 */
	public static function store(DbConnection $db, $eventType, $aggregateType,
			$aggregateId, $eventKey, array $payload, $allowSchemaCreation = true) {
		if ($allowSchemaCreation) {
			self::ensureSchema($db);
		} else {
			self::assertSchemaInstalled($db);
		}
		$eventType = trim((string) $eventType);
		$eventKey = trim((string) $eventKey);
		if ($eventType === '' || $eventKey === '') {
			throw new InvalidArgumentException('Domain event type and key are required.');
		}
		$eventId = self::findEventIdByKey($db, $eventKey);
		if ($eventId < 1) {
			$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if ($json === false) {
				throw new InvalidArgumentException('Domain event payload could not be encoded.');
			}
			try {
				$db->queryInsert(array(
					'event_key' => substr($eventKey, 0, 160),
					'event_type' => substr($eventType, 0, 80),
					'aggregate_type' => substr(trim((string) $aggregateType), 0, 40),
					'aggregate_id' => (string) max(0, (int) $aggregateId),
					'payload_json' => $json,
					'status' => WorkflowStatus::PENDING,
					'attempts' => '0',
					'next_attempt_at' => '0',
					'created_at' => (string) getNowAsTimestamp(),
					'processed_at' => '0'
				), self::TABLE_EVENT, array('last_error'));
				$eventId = (int) $db->getLastInsertedId();
			} catch (Throwable $e) {
				// A concurrent request may have inserted the same unique event.
				$eventId = self::findEventIdByKey($db, $eventKey);
				if ($eventId < 1) {
					throw $e;
				}
			}
		}
		return $eventId;
	}

	public static function assertSchemaInstalled(DbConnection $db) {
		foreach (array(self::TABLE_EVENT, self::TABLE_HANDLER) as $table) {
			$escaped = $db->connection->real_escape_string($table);
			$result = @$db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
			$exists = $result && $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists) {
				throw new RuntimeException(
					'Transactional outbox is not installed (missing table ' . $table
					. '). Run the database migrations before completing transfers.'
				);
			}
		}
		return true;
	}

	public static function processPending(WebSoccer $websoccer, DbConnection $db, $limit = 50) {
		self::ensureSchema($db);
		$limit = max(1, min(200, (int) $limit));
		$now = getNowAsTimestamp();
		$result = $db->querySelect(
			'id',
			self::TABLE_EVENT,
			"status IN ('pending','failed','processing') AND attempts < %d AND next_attempt_at <= %d ORDER BY id ASC",
			array(self::MAX_ATTEMPTS, $now),
			$limit
		);
		$ids = array();
		while ($row = $result->fetch_array()) {
			$ids[] = (int) $row['id'];
		}
		$result->free();
		$deadline=RmdTestSeasonRun::workDeadline();
		$processed=0;
		foreach ($ids as $eventId) {
			if ($deadline!==null && microtime(true)>=$deadline) break;
			self::processEventById($websoccer, $db, $eventId);
			$processed++;
		}
		return $processed;
	}

	public static function processEventById(WebSoccer $websoccer, DbConnection $db, $eventId) {
		self::ensureSchema($db);
		$event = self::getEventById($db, $eventId);
		if (!$event || (string) $event['status'] === WorkflowStatus::COMPLETED) {
			return false;
		}
		$payload = json_decode((string) $event['payload_json'], true);
		if (!is_array($payload)) {
			self::markEventFailure($db, $event, 'Invalid JSON payload.');
			return false;
		}
		// Events written before the project-wide rollout did not always carry
		// their envelope identifiers inside the payload. Typed handlers need
		// these values for idempotent projections, so enrich old records here.
		if (empty($payload['event_key'])) {
			$payload['event_key'] = (string) $event['event_key'];
		}
		if (empty($payload['event_type'])) {
			$payload['event_type'] = (string) $event['event_type'];
		}
		try {
			$handlerKeys = self::handlerKeysForEvent((string) $event['event_type'], $payload);
		} catch (Throwable $e) {
			self::markEventFailure($db, $event, $e->getMessage());
			return false;
		}
		self::ensureHandlerRows($db, (int) $event['id'], $handlerKeys);
		$db->queryUpdate(
			array(
				'status' => WorkflowStatus::PROCESSING,
				'attempts' => (string) ((int) $event['attempts'] + 1),
				'next_attempt_at' => (string) (getNowAsTimestamp() + self::LOCK_TIMEOUT),
				'last_error' => ''
			),
			self::TABLE_EVENT,
			'id = %d',
			(int) $event['id']
		);
		$errors = array();
		foreach ($handlerKeys as $handlerKey) {
			try {
				if (!self::claimHandler($db, (int) $event['id'], $handlerKey)) {
					continue;
				}
				self::invokeHandler($websoccer, $db, (string) $event['event_type'], $handlerKey, $payload, (int)$event['id']);
				$db->queryUpdate(
					array(
						'status' => WorkflowStatus::COMPLETED,
						'locked_at' => '0',
						'last_error' => '',
						'processed_at' => (string) getNowAsTimestamp()
					),
					self::TABLE_HANDLER,
					"event_id = %d AND handler_key = '%s'",
					array((int) $event['id'], $handlerKey)
				);
			} catch (Throwable $e) {
				$message = self::errorText($e);
				$errors[] = $handlerKey . ': ' . $message;
				self::markHandlerFailure($db, (int) $event['id'], $handlerKey, $message);
			}
		}
		$remaining = self::countIncompleteHandlers($db, (int) $event['id']);
		if ($remaining === 0) {
			$db->queryUpdate(
				array(
					'status' => WorkflowStatus::COMPLETED,
					'next_attempt_at' => '0',
					'last_error' => '',
					'processed_at' => (string) getNowAsTimestamp()
				),
				self::TABLE_EVENT,
				'id = %d',
				(int) $event['id']
			);
			return true;
		}
		$attempts = (int) $event['attempts'] + 1;
		$db->queryUpdate(
			array(
				'status' => WorkflowStatus::FAILED,
				'next_attempt_at' => (string) (getNowAsTimestamp() + self::retryDelay($attempts)),
				'last_error' => substr(implode(' | ', $errors), 0, 4000)
			),
			self::TABLE_EVENT,
			'id = %d',
			(int) $event['id']
		);
		return false;
	}

	public static function retryEvent(WebSoccer $websoccer, DbConnection $db, $eventId) {
		self::ensureSchema($db);
		$db->queryUpdate(
			array('status' => WorkflowStatus::PENDING, 'attempts' => '0', 'next_attempt_at' => '0', 'last_error' => ''),
			self::TABLE_EVENT,
			'id = %d',
			(int) $eventId
		);
		$db->queryUpdate(
			array('status' => WorkflowStatus::FAILED, 'attempts' => '0', 'locked_at' => '0', 'last_error' => ''),
			self::TABLE_HANDLER,
			"event_id = %d AND status <> 'completed'",
			(int) $eventId
		);
		return self::processEventById($websoccer, $db, (int) $eventId);
	}

	public static function retryAllFailed(WebSoccer $websoccer, DbConnection $db, $limit = 100) {
		self::ensureSchema($db);
		$limit = max(1, min(500, (int) $limit));
		$result = $db->querySelect('id', self::TABLE_EVENT, "status='failed' ORDER BY id ASC", array(), $limit);
		$ids = array();
		while ($row = $result->fetch_array()) $ids[] = (int) $row['id'];
		$result->free();
		foreach ($ids as $eventId) {
			$db->queryUpdate(
				array('status' => WorkflowStatus::PENDING, 'attempts' => '0', 'next_attempt_at' => '0', 'last_error' => ''),
				self::TABLE_EVENT,
				'id = %d',
				$eventId
			);
			$db->queryUpdate(
				array('status' => WorkflowStatus::FAILED, 'attempts' => '0', 'locked_at' => '0', 'last_error' => ''),
				self::TABLE_HANDLER,
				"event_id = %d AND status <> 'completed'",
				$eventId
			);
		}
		return self::processPending($websoccer, $db, $limit);
	}

	public static function getStatusCounts(DbConnection $db) {
		self::ensureSchema($db);
		$counts = array(
			WorkflowStatus::PENDING => 0,
			WorkflowStatus::PROCESSING => 0,
			WorkflowStatus::COMPLETED => 0,
			WorkflowStatus::FAILED => 0
		);
		$result = $db->querySelect('status,COUNT(*) AS amount', self::TABLE_EVENT, '1=1 GROUP BY status', array());
		while ($row = $result->fetch_array()) {
			$counts[(string) $row['status']] = (int) $row['amount'];
		}
		$result->free();
		return $counts;
	}

	public static function getRecentEvents(DbConnection $db, $limit = 100) {
		self::ensureSchema($db);
		$limit = max(1, min(500, (int) $limit));
		$result = $db->querySelect('*', self::TABLE_EVENT, '1=1 ORDER BY id DESC', array(), $limit);
		$events = array();
		while ($row = $result->fetch_array()) {
			$events[] = $row;
		}
		$result->free();
		return $events;
	}

	public static function getHandlersForEvent(DbConnection $db, $eventId) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', self::TABLE_HANDLER, 'event_id = %d ORDER BY id ASC', (int) $eventId);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	private static function findEventIdByKey(DbConnection $db, $eventKey) {
		$result = $db->querySelect('id', self::TABLE_EVENT, "event_key = '%s'", (string) $eventKey, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? (int) $row['id'] : 0;
	}

	private static function getEventById(DbConnection $db, $eventId) {
		$result = $db->querySelect('*', self::TABLE_EVENT, 'id = %d', (int) $eventId, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	private static function handlerKeysForEvent($eventType, array $payload) {
		if ($eventType === DomainEventTypes::TRANSFER_COMPLETED_V1) {
			return TransferCompletedEventHandlerService::getHandlerKeys($payload);
		}
		if (CoreDomainEventHandlerService::supports($eventType)) {
			return CoreDomainEventHandlerService::getHandlerKeys($eventType, $payload);
		}
		throw new RuntimeException('No dispatcher registered for event type: ' . $eventType);
	}

	private static function invokeHandler(WebSoccer $websoccer, DbConnection $db, $eventType, $handlerKey, array $payload, int $eventId) {
		if ($handlerKey === 'mailbox.domain-report') {
			MailboxDomainReports::deliver($db,$eventType,$eventId,$payload);
			return;
		}
		if ($eventType === DomainEventTypes::TRANSFER_COMPLETED_V1) {
			TransferCompletedEventHandlerService::handle($websoccer, $db, $handlerKey, $payload);
			return;
		}
		if (CoreDomainEventHandlerService::supports($eventType)) {
			CoreDomainEventHandlerService::handle($websoccer, $db, $eventType, $handlerKey, $payload);
			return;
		}
		throw new RuntimeException('No dispatcher registered for event type: ' . $eventType);
	}

	private static function ensureHandlerRows(DbConnection $db, $eventId, array $handlerKeys) {
		foreach ($handlerKeys as $handlerKey) {
			$handlerKey = substr(trim((string) $handlerKey), 0, 100);
			if ($handlerKey === '') {
				continue;
			}
			$key = $db->connection->real_escape_string($handlerKey);
			@$db->connection->query(
				"INSERT IGNORE INTO `" . self::TABLE_HANDLER . "` "
				. "(`event_id`,`handler_key`,`status`,`attempts`,`locked_at`,`processed_at`) VALUES "
				. "(" . (int) $eventId . ",'" . $key . "','pending',0,0,0)"
			);
		}
	}

	private static function claimHandler(DbConnection $db, $eventId, $handlerKey) {
		$now = getNowAsTimestamp();
		$stale = $now - self::LOCK_TIMEOUT;
		$key = $db->connection->real_escape_string((string) $handlerKey);
		$sql = "UPDATE `" . self::TABLE_HANDLER . "` SET status='processing',locked_at=" . (int) $now . ",attempts=attempts+1,last_error='' "
			. "WHERE event_id=" . (int) $eventId . " AND handler_key='" . $key . "' AND attempts < " . (int) self::MAX_ATTEMPTS
			. " AND (status IN ('pending','failed') OR (status='processing' AND locked_at <= " . (int) $stale . "))";
		$db->connection->query($sql);
		return ((int) $db->connection->affected_rows > 0);
	}

	private static function markHandlerFailure(DbConnection $db, $eventId, $handlerKey, $message) {
		$db->queryUpdate(
			array(
				'status' => WorkflowStatus::FAILED,
				'locked_at' => '0',
				'last_error' => substr((string) $message, 0, 4000)
			),
			self::TABLE_HANDLER,
			"event_id = %d AND handler_key = '%s'",
			array((int) $eventId, (string) $handlerKey)
		);
	}

	private static function markEventFailure(DbConnection $db, array $event, $message) {
		$attempts = (int) $event['attempts'] + 1;
		$db->queryUpdate(
			array(
				'status' => WorkflowStatus::FAILED,
				'attempts' => (string) $attempts,
				'next_attempt_at' => (string) (getNowAsTimestamp() + self::retryDelay($attempts)),
				'last_error' => substr((string) $message, 0, 4000)
			),
			self::TABLE_EVENT,
			'id = %d',
			(int) $event['id']
		);
	}

	private static function countIncompleteHandlers(DbConnection $db, $eventId) {
		$result = $db->querySelect(
			'COUNT(*) AS amount',
			self::TABLE_HANDLER,
			"event_id = %d AND status <> 'completed'",
			(int) $eventId,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ? (int) $row['amount'] : 0;
	}

	private static function retryDelay($attempts) {
		$power = min(8, max(0, (int) $attempts - 1));
		return min(21600, 60 * (1 << $power));
	}

	private static function errorText(Throwable $e) {
		$message = trim((string) $e->getMessage());
		if ($message === '') {
			$message = get_class($e);
		}
		return substr($message, 0, 1000);
	}
}

?>
