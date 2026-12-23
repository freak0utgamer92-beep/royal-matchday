<?php

final class ScoutingStatus {
	const ACTIVE = 'active';
	const MISSION = 'mission';
	const DISCOVERED = 'discovered';
	const POOL_PLAYER = 'pool_player';
	const RUNNING = 'running';
	const REPORT_READY = 'report_ready';
	const RESOLVED_SIGNED = 'resolved_signed';
	const RESOLVED_REJECTED = 'resolved_rejected';
	const RESOLVED_EMPTY = 'resolved_empty';
	const RESOLVED_CONTINUE = 'resolved_continue';
	const CANCELLED = 'cancelled';
	const ARCHIVED = 'archived';

	public static function all() {
		return array(
			self::ACTIVE, self::MISSION, self::DISCOVERED, self::POOL_PLAYER,
			self::RUNNING, self::REPORT_READY, self::RESOLVED_SIGNED,
			self::RESOLVED_REJECTED, self::RESOLVED_EMPTY, self::RESOLVED_CONTINUE, self::CANCELLED,
			self::ARCHIVED
		);
	}

	public static function assertValid($status) {
		$status = (string) $status;
		if (!in_array($status, self::all(), true)) {
			throw new InvalidArgumentException('Ungültiger Scoutingstatus: ' . $status);
		}
		return $status;
	}

	public static function isResolved($status) {
		return in_array((string) $status, array(
			self::RESOLVED_SIGNED, self::RESOLVED_REJECTED,
			self::RESOLVED_EMPTY, self::RESOLVED_CONTINUE, self::CANCELLED
		), true);
	}
}

?>
