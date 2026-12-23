<?php
class FanForumPlugin {
	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!class_exists('FanForumService') || empty($event->match)) {
			return;
		}
		try {
			$match = $event->match;
			if (!isset($match->homeTeam) || !isset($match->guestTeam)) {
				return;
			}
			$homeGoals = (int) (isset($match->homeTeam->goals) ? $match->homeTeam->goals : 0);
			$guestGoals = (int) (isset($match->guestTeam->goals) ? $match->guestTeam->goals : 0);
			FanForumService::onMatchCompleted(
				$event->websoccer,
				$event->db,
				(int) $match->id,
				(int) $match->homeTeam->id,
				(int) $match->guestTeam->id,
				$homeGoals,
				$guestGoals
			);
		} catch (Throwable $e) {
			// never break match pipeline
		}
	}
}

