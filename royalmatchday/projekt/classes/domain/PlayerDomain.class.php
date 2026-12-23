<?php

final class PlayerDomain extends DomainEntity {
	public static function fromState(array $state) {
		return new self(
			self::positiveId($state['player_id'] ?? $state['id'] ?? 0, 'Player'),
			array(
				'club_id' => max(0, (int) ($state['club_id'] ?? 0)),
				'active' => !array_key_exists('active', $state) || !empty($state['active']),
				'age' => max(0, (int) ($state['age'] ?? 0)),
				'strength' => max(0, (int) ($state['strength'] ?? 0))
			)
		);
	}

	public function assertTransferableFrom($sellerClubId) {
		if (!$this->value('active', true)) {
			throw new DomainException('Inactive player cannot be transferred.');
		}
		if ((int) $sellerClubId > 0 && (int) $this->value('club_id', 0) !== (int) $sellerClubId) {
			throw new DomainException('Player does not belong to the stated seller club.');
		}
	}
}

?>
