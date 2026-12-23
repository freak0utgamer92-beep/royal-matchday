<?php

final class ManagerDomain extends DomainEntity {
	public static function fromState(array $state) {
		return new self(
			self::positiveId($state['manager_id'] ?? $state['user_id'] ?? $state['id'] ?? 0, 'Manager'),
			array(
				'club_ids' => array_values(array_unique(array_filter(array_map('intval', $state['club_ids'] ?? array())))),
				'national_team_id' => max(0, (int) ($state['national_team_id'] ?? 0))
			)
		);
	}

	public function assertCanJoinClub($clubId, $maximumClubs) {
		$clubId = self::positiveId($clubId, 'Manager club');
		$clubs = $this->value('club_ids', array());
		if (in_array($clubId, $clubs, true)) {
			throw new DomainException('Manager already controls this club.');
		}
		if ((int) $maximumClubs > 0 && count($clubs) >= (int) $maximumClubs) {
			throw new DomainException('Manager has reached the club limit.');
		}
	}
}

?>
