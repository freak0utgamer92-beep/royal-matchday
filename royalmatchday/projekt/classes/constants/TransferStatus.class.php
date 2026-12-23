<?php

/**
 * Shared lifecycle of every transfer source (market, room, AI, auction).
 */
final class TransferStatus {
	const NEED = 'need';
	const CANDIDATE = 'candidate';
	const REVIEW = 'review';
	const OFFER = 'offer';
	const NEGOTIATION = 'negotiation';
	const ACCEPTED = 'accepted';
	const VERIFICATION = 'verification';
	const CONTRACT = 'contract';
	const PAYMENT = 'payment';
	const SQUAD_CHANGE = 'squad_change';
	const HISTORY = 'history';
	const COMPLETED = 'completed';
	const CANCELLED = 'cancelled';

	public static function all() {
		return array(
			self::NEED, self::CANDIDATE, self::REVIEW, self::OFFER,
			self::NEGOTIATION, self::ACCEPTED, self::VERIFICATION,
			self::CONTRACT, self::PAYMENT, self::SQUAD_CHANGE,
			self::HISTORY, self::COMPLETED, self::CANCELLED
		);
	}

	public static function assertValid($status) {
		$status = (string) $status;
		if (!in_array($status, self::all(), true)) {
			throw new InvalidArgumentException('Ungültiger Transferstatus: ' . $status);
		}
		return $status;
	}

	public static function isFinal($status) {
		return in_array((string) $status, array(self::COMPLETED, self::CANCELLED), true);
	}
}

?>
