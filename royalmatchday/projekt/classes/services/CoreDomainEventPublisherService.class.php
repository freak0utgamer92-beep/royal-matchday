<?php

/**
 * Creates stable, idempotent outbox records for completed business operations.
 */
final class CoreDomainEventPublisherService {
	/**
	 * Publish a required event for a completed business operation.
	 */
	public static function publishRequired(
			WebSoccer $websoccer,
			DbConnection $db,
			$eventType,
			$aggregateType,
			$aggregateId,
			$eventKey,
			array $payload = array()) {
		DomainEventTypes::assertSupported($eventType);
		return DomainEventOutboxService::publish(
			$websoccer,
			$db,
			(string) $eventType,
			(string) $aggregateType,
			(int) $aggregateId,
			(string) $eventKey,
			self::payload($eventType, $eventKey, $payload, false),
			true
		);
	}

	/**
	 * Store the event inside an already active business transaction.
	 */
	public static function storeRequired(
			DbConnection $db,
			$eventType,
			$aggregateType,
			$aggregateId,
			$eventKey,
			array $payload = array()) {
		DomainEventTypes::assertSupported($eventType);
		return DomainEventOutboxService::store(
			$db,
			(string) $eventType,
			(string) $aggregateType,
			(int) $aggregateId,
			(string) $eventKey,
			self::payload($eventType, $eventKey, $payload, false),
			false
		);
	}

	public static function dispatchAfterCommit(
			WebSoccer $websoccer,
			DbConnection $db,
			$eventId) {
		if ((int) $eventId > 0) {
			DomainEventOutboxService::processEventById($websoccer, $db, (int) $eventId);
		}
	}

	private static function payload($eventType, $eventKey, array $payload, $legacyEffectsApplied) {
		return array_merge(array(
			'event_version' => 1,
			'occurred_at' => getNowAsTimestamp(),
			'event_type' => (string) $eventType,
			'event_key' => (string) $eventKey,
			'legacy_effects_already_applied' => (bool) $legacyEffectsApplied
		), $payload);
	}

	private function __construct() {
	}
}

?>
