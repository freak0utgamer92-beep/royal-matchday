<?php

final class ClubDomain extends DomainEntity {
	public static function fromState(array $state) {
		return new self(
			self::positiveId($state['club_id'] ?? $state['id'] ?? 0, 'Club'),
			array(
				'active' => !array_key_exists('active', $state) || !empty($state['active']),
				'budget' => array_key_exists('budget', $state) ? (int) $state['budget'] : null,
				'national_team' => !empty($state['national_team'])
			)
		);
	}

	public function assertCanBuy($amount) {
		$this->assertActive();
		$amount = self::nonNegativeInt($amount, 'Transfer amount');
		if ($this->value('budget', null) !== null && (int) $this->value('budget') < $amount) {
			throw new DomainException('Club budget is insufficient.');
		}
	}

	public function assertCanBeManaged() {
		$this->assertActive();
	}

	private function assertActive() {
		if (!$this->value('active', true)) {
			throw new DomainException('Inactive club cannot perform this action.');
		}
	}
}

?>
