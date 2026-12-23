<?php

final class SquadDomain extends DomainEntity {
	public static function forClub($clubId, array $playerIds = array(), $maximumSize = 0) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $playerIds))));
		return new self(
			self::positiveId($clubId, 'Squad club'),
			array('player_ids' => $ids, 'maximum_size' => max(0, (int) $maximumSize))
		);
	}

	public function assertCanRegister($playerId) {
		$playerId = self::positiveId($playerId, 'Squad player');
		$ids = $this->value('player_ids', array());
		if (in_array($playerId, $ids, true)) {
			throw new DomainException('Player is already registered in this squad.');
		}
		$maximum = (int) $this->value('maximum_size', 0);
		if ($maximum > 0 && count($ids) >= $maximum) {
			throw new DomainException('Squad size limit has been reached.');
		}
	}
}

?>
