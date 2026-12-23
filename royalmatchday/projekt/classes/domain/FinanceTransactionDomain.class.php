<?php

final class FinanceTransactionDomain {
	private $_data;

	private function __construct(array $data) {
		$this->_data = $data;
	}

	public static function booking($reference, $amount, $sourceClubId = 0, $targetClubId = 0, $category = '') {
		$reference = trim((string) $reference);
		if ($reference === '') {
			throw new InvalidArgumentException('Finance transaction requires a unique reference.');
		}
		$amount = (int) $amount;
		if ($amount < 0) {
			throw new InvalidArgumentException('Finance amount must not be negative.');
		}
		$sourceClubId = max(0, (int) $sourceClubId);
		$targetClubId = max(0, (int) $targetClubId);
		if ($sourceClubId < 1 && $targetClubId < 1) {
			throw new DomainException('Finance transaction requires a source or target club.');
		}
		$category = FinanceTransactionType::assertValid($category);
		return new self(array(
			'reference' => substr($reference, 0, 160),
			'amount' => $amount,
			'source_club_id' => $sourceClubId,
			'target_club_id' => $targetClubId,
			'category' => $category
		));
	}

	public function toArray() {
		return $this->_data;
	}
}

?>
