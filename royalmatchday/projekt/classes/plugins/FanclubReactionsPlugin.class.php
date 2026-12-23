<?php
/**
 * Phase 2.1: situational fanclub reactions after matches.
 */
class FanclubReactionsPlugin {

	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!class_exists('FanclubReactionsService')) {
			return;
		}
		$match = $event->match;
		if (!$match || !isset($match->homeTeam) || !isset($match->guestTeam)) {
			return;
		}
		// Skip friendlies and national teams to avoid spam and keep reactions meaningful.
		if ((string) $match->type === 'Freundschaft') {
			return;
		}
		if (!empty($match->homeTeam->isNationalTeam) || !empty($match->guestTeam->isNationalTeam)) {
			return;
		}

		$homeGoals = (int) (isset($match->homeTeam->goals) ? $match->homeTeam->goals : 0);
		$guestGoals = (int) (isset($match->guestTeam->goals) ? $match->guestTeam->goals : 0);
		$isLateDecider = !empty($match->tickerLateDeciderGoal) || !empty($match->endedByLateDeciderWhistle);

		FanclubReactionsService::triggerMatchOutcome(
			$event->websoccer,
			$event->db,
			(int) $match->id,
			(int) $match->homeTeam->id,
			(int) $match->guestTeam->id,
			$homeGoals,
			$guestGoals,
			$isLateDecider
		);
	}
}

?>
