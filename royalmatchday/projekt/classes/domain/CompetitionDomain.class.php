<?php

final class CompetitionDomain extends DomainEntity {
	const DRAFT = 'draft';
	const PLANNED = 'planned';
	const ACTIVE = 'active';
	const COMPLETED = 'completed';
	const ARCHIVED = 'archived';

	public static function fromState(array $state) {
		$status = (string) ($state['status'] ?? self::DRAFT);
		if (!in_array($status, self::statuses(), true)) {
			throw new InvalidArgumentException('Unknown competition status: ' . $status);
		}
		return new self(
			self::positiveId($state['competition_id'] ?? $state['id'] ?? 0, 'Competition'),
			array(
				'type' => trim((string) ($state['type'] ?? '')),
				'status' => $status,
				'season_id' => max(0, (int) ($state['season_id'] ?? 0))
			)
		);
	}

	public static function statuses() {
		return array(self::DRAFT, self::PLANNED, self::ACTIVE, self::COMPLETED, self::ARCHIVED);
	}

	public function assertCanTransitionTo($nextStatus) {
		$allowed = array(
			self::DRAFT => array(self::PLANNED),
			self::PLANNED => array(self::ACTIVE),
			self::ACTIVE => array(self::COMPLETED),
			self::COMPLETED => array(self::ARCHIVED),
			self::ARCHIVED => array()
		);
		if (!in_array((string) $nextStatus, $allowed[$this->value('status')], true)) {
			throw new DomainException('Invalid competition status transition.');
		}
	}
}

?>
