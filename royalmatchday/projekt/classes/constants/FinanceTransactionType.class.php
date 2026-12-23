<?php

final class FinanceTransactionType {
	const TRANSFER = 'transfer';
	const SALARY = 'salary';
	const LICENSE_FEE = 'license_fee';
	const SANCTION = 'sanction';
	const SPONSOR = 'sponsor';
	const MATCH_REVENUE = 'match_revenue';
	const PRIZE_MONEY = 'prize_money';
	const CONSTRUCTION = 'construction';
	const REFUND = 'refund';
	const YOUTH = 'youth';
	const STAFF = 'staff';

	public static function all() {
		return array(
			self::TRANSFER, self::SALARY, self::LICENSE_FEE, self::SANCTION,
			self::SPONSOR, self::MATCH_REVENUE, self::PRIZE_MONEY,
			self::CONSTRUCTION, self::REFUND, self::YOUTH, self::STAFF
		);
	}

	public static function assertValid($type) {
		$type = (string) $type;
		if (!in_array($type, self::all(), true)) {
			throw new InvalidArgumentException('Ungültiger Finanzbuchungstyp: ' . $type);
		}
		return $type;
	}
}

?>
