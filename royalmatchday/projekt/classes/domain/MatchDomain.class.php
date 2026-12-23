<?php

final class MatchDomain extends DomainEntity {
	public static function scheduled($matchId, $homeClubId, $guestClubId, $competitionId = 0) {
		$home = self::positiveId($homeClubId, 'Home club');
		$guest = self::positiveId($guestClubId, 'Guest club');
		if ($home === $guest) {
			throw new DomainException('A club cannot play against itself.');
		}
		return new self(self::positiveId($matchId, 'Match'), array(
			'home_club_id' => $home,
			'guest_club_id' => $guest,
			'competition_id' => max(0, (int) $competitionId),
			'status' => 'scheduled'
		));
	}

	public function completed($homeGoals, $guestGoals, $decisionType = 'regular') {
		$homeGoals = self::nonNegativeInt($homeGoals, 'Home goals');
		$guestGoals = self::nonNegativeInt($guestGoals, 'Guest goals');
		$decisionType = (string) $decisionType;
		if (!in_array($decisionType, array('regular', 'extra_time', 'penalties', 'draw'), true)) {
			throw new InvalidArgumentException('Unknown match decision type.');
		}
		$state = $this->toArray();
		unset($state['id']);
		return new self($this->id(), array_merge($state, array(
			'home_goals' => $homeGoals,
			'guest_goals' => $guestGoals,
			'decision_type' => $decisionType,
			'status' => MatchStatus::COMPLETED
		)));
	}
}

?>
