<?php

/**
 * Single entry point for completed-transfer domain events.
 *
 * The authoritative transfer row remains the aggregate source. All optional
 * projections receive the same normalized payload, independent of whether the
 * transfer originated from the market, a direct offer, an auction or a clause.
 */
class TransferCompletionService {
	private static $_transactionalSchemaReady = false;

	/**
	 * Mandatory part of a transfer transaction.
	 *
	 * The caller must invoke this after writing the transfer row and before
	 * committing. Storage/process errors intentionally abort the transfer.
	 */
	public static function storeRequired(DbConnection $db, array $payload) {
		$transfer = TransferDomain::completedFromPayload($payload);
		$payload = $transfer->toPayload();
		if ($payload['offer_id'] > 0 && class_exists('TransferProcessService')) {
			TransferProcessService::completeByOffer($db, $payload['offer_id'], $payload['transfer_id']);
		}
        $payload['occurred_at']=getNowAsTimestamp();
        $payload['museum_context']=ClubMuseumService::captureTransfer($db,$payload);
		$eventKey = DomainEventTypes::TRANSFER_COMPLETED_V1 . ':' . $payload['transfer_id'];
		return DomainEventOutboxService::store(
			$db,
			DomainEventTypes::TRANSFER_COMPLETED_V1,
			'transfer',
			$payload['transfer_id'],
			$eventKey,
			$payload,
			false
		);
	}

	/**
	 * Optional fast path after the surrounding business transaction committed.
	 * A failure here is durable because the already committed outbox row remains
	 * pending/failed and can be retried by the outbox job.
	 */
	public static function dispatchAfterCommit(WebSoccer $websoccer, DbConnection $db, $eventId, array $payload = array()) {
		try {
			return DomainEventOutboxService::processEventById($websoccer, $db, (int) $eventId);
		} catch (Throwable $e) {
			try {
				if (class_exists('ErrorHandlingService') && class_exists('SideEffectException')) {
					ErrorHandlingService::capture(
						$db,
						new SideEffectException(
							'Transfer follow-up processing failed: ' . $e->getMessage(),
							true,
							'Der Transfer ist abgeschlossen; ausstehende Meldungen werden erneut verarbeitet.',
							array('event_id' => (int) $eventId),
							0,
							$e
						),
						array(
							'component' => 'transfer',
							'operation' => 'dispatch-after-commit',
							'transfer_id' => (int) ($payload['transfer_id'] ?? 0),
						)
					);
				}
			} catch (Throwable $loggingError) {
			}
			self::writeFallbackLog($e, $payload);
			return false;
		}
	}

	public static function begin(DbConnection $db) {
		self::assertTransactionalSchemaReady($db);
		if (!@$db->connection->begin_transaction()) {
			throw new RuntimeException('Transfer transaction could not be started: ' . $db->connection->error);
		}
	}

	public static function commit(DbConnection $db) {
		if (!@$db->connection->commit()) {
			throw new RuntimeException('Transfer transaction could not be committed: ' . $db->connection->error);
		}
	}

	public static function rollback(DbConnection $db) {
		@$db->connection->rollback();
	}

	private static function assertTransactionalSchemaReady(DbConnection $db) {
		if (self::$_transactionalSchemaReady) {
			return;
		}
		if (class_exists('DatabaseMigrationService')
				&& method_exists('DatabaseMigrationService', 'isMigrationApplied')
				&& defined('DatabaseMigrationService::TRANSFER_OUTBOX_ATOMICITY_MIGRATION')
				&& !DatabaseMigrationService::isMigrationApplied($db, DatabaseMigrationService::TRANSFER_OUTBOX_ATOMICITY_MIGRATION)) {
			throw new RuntimeException(
				'Migration ' . DatabaseMigrationService::TRANSFER_OUTBOX_ATOMICITY_MIGRATION
				. ' must be applied before completing transfers.'
			);
		}
		DomainEventOutboxService::assertSchemaInstalled($db);
		foreach (array('transfer', 'spieler', 'konto', 'core_domain_event', 'core_domain_event_handler',
				'core_transfer_process', 'core_transfer_process_history') as $table) {
			$escaped = $db->connection->real_escape_string($table);
			$result = @$db->connection->query(
				"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
				. "AND TABLE_NAME='" . $escaped . "' LIMIT 1"
			);
			$row = $result ? $result->fetch_array() : null;
			if ($result) {
				$result->free();
			}
			if (!$row || strtoupper((string) $row['ENGINE']) !== 'INNODB') {
				throw new RuntimeException('Transactional transfer table is missing or not InnoDB: ' . $table);
			}
		}
		self::$_transactionalSchemaReady = true;
	}

	public static function playerDisplayName(WebSoccer $websoccer, DbConnection $db, $playerId, $fallback = '') {
		$name = trim((string) $fallback);
		if ($name !== '') {
			return $name;
		}
		if (class_exists('PlayersDataService')) {
			$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $playerId);
			if (is_array($player)) {
				if (class_exists('TransfermarketDataService')) {
					return TransfermarketDataService::resolveTransferPlayerDisplayName($player);
				}
				$pseudo = trim((string) (isset($player['player_pseudonym']) ? $player['player_pseudonym'] : ''));
				$first = trim((string) (isset($player['player_firstname']) ? $player['player_firstname'] : ''));
				$last = trim((string) (isset($player['player_lastname']) ? $player['player_lastname'] : ''));
				$name = $pseudo !== '' ? $pseudo : trim($first . ' ' . $last);
			}
		}
		return $name !== '' ? $name : ('Spieler #' . (int) $playerId);
	}

	private static function writeFallbackLog(Throwable $e, array $payload) {
		try {
			$line = date('c') . ' transfer=' . (int) (isset($payload['transfer_id']) ? $payload['transfer_id'] : 0)
				. ' event-outbox-error=' . str_replace(array("\r", "\n"), ' ', $e->getMessage()) . PHP_EOL;
			@file_put_contents(BASE_FOLDER . '/runtime/domain-event-fallback.log', $line, FILE_APPEND);
		} catch (Throwable $ignored) {
		}
	}
}

?>
