<?php

final class MatchStatus {
	const SCHEDULED = 'scheduled';
	const ACTIVE = 'active';
	const COMPLETED = 'completed';
	// Read-model values used by match lists and their existing CSS/Twig logic.
	const LIVE = 'live';
	const FINISHED = 'finished';
	const POSTPONED = 'postponed';
	const CANCELLED = 'cancelled';
	const ABANDONED = 'abandoned';

	public static function all() {
		return array(
			self::SCHEDULED, self::ACTIVE, self::COMPLETED, self::LIVE,
			self::FINISHED, self::POSTPONED, self::CANCELLED, self::ABANDONED,
		);
	}

	public static function assertValid($status) {
		$status = (string) $status;
		if (!in_array($status, self::all(), true)) {
			throw new InvalidArgumentException('Ungültiger Spielstatus: ' . $status);
		}
		return $status;
	}

	public static function isPlayable($status) {
		return in_array((string) $status, array(self::SCHEDULED, self::POSTPONED), true);
	}
}

?>
