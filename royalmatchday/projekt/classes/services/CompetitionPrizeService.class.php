<?php

/** One traceable entry point for competition prize credits. */
class CompetitionPrizeService {
	public static function credit(
		WebSoccer $websoccer,
		DbConnection $db,
		$teamId,
		$amount,
		$subject,
		$sender,
		$competitionType,
		$competitionReference,
		$seasonId,
		$payoutKey,
        bool $withinTransaction = false
	) {
		$teamId = (int) $teamId;
		$amount = max(0, (int) $amount);
		$seasonId = max(0, (int) $seasonId);
		$payoutKey = trim((string) $payoutKey);
		if ($teamId < 1 || $amount < 1 || $payoutKey === '') return false;
		$idempotencyKey = 'competition-prize:' . strtolower(trim((string) $competitionType))
			. ':' . $seasonId . ':' . $teamId . ':' . hash('sha256', $payoutKey);
		return BankAccountDataService::bookCredit(
			$websoccer,
			$db,
			$teamId,
			$amount,
			$subject,
			$sender,
			array(
				'source_system' => 'competition',
				'reference_type' => substr((string) $competitionType, 0, 80),
				'reference_id' => max(0, (int) $competitionReference),
				'season_id' => $seasonId,
				'idempotency_key' => $idempotencyKey,
				'force' => true
			),
            $withinTransaction
		);
	}
}

?>
