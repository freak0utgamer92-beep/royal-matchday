<?php

final class ContractStatus {
	const PENDING = 'pending';
	const ACTIVE = 'active';
	const EXPIRING = 'expiring';
	const EXPIRED = 'expired';
	const EXTENDED = 'extended';
	const TERMINATED = 'terminated';
	// Existing squad-card presentation states. Their stored values deliberately
	// remain unchanged so templates and installations stay compatible.
	const LONG = 'long';
	const SHORT = 'short';
	const ENDING = 'ending';
	const ON_LOAN = 'on_loan';

	public static function all() {
		return array(
			self::PENDING, self::ACTIVE, self::EXPIRING, self::EXPIRED,
			self::EXTENDED, self::TERMINATED, self::LONG, self::SHORT,
			self::ENDING, self::ON_LOAN,
		);
	}

	public static function assertValid($status) {
		$status = (string) $status;
		if (!in_array($status, self::all(), true)) {
			throw new InvalidArgumentException('Ungültiger Vertragsstatus: ' . $status);
		}
		return $status;
	}

	public static function isFinal($status) {
		return in_array((string) $status, array(self::EXPIRED, self::TERMINATED), true);
	}
}

?>
