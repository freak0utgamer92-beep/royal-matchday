<?php
class PlayerTalksPlugin {
	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!$event || !$event->match) return;
		try {
			$db = $event->db;
			if (!class_exists('PlayerTalksDataService')) {
				require_once dirname(__FILE__) . '/../services/PlayerTalksDataService.class.php';
			}
			PlayerTalksDataService::ensureSchema($db);
			if (!PlayerTalksDataService::isEnabled()) return;

			$matchId = (int) ($event->match->id ?? 0);
			if ($matchId < 1) return;
			$r = $db->querySelect('id,spieltyp,home_verein,gast_verein', 'spiel', 'id = %d', $matchId, 1);
			$m = $r->fetch_array();
			$r->free();
			if (!$m) return;
			if ((string) ($m['spieltyp'] ?? '') !== 'Ligaspiel') return;

			$homeId = (int) ($m['home_verein'] ?? 0);
			$guestId = (int) ($m['gast_verein'] ?? 0);
			if ($homeId > 0) PlayerTalksDataService::maybeCreateWeeklyTalkForTeam($event->websoccer, $db, $homeId);
			if ($guestId > 0) PlayerTalksDataService::maybeCreateWeeklyTalkForTeam($event->websoccer, $db, $guestId);
		} catch (\Throwable $e) {
			// fail open
		}
	}
}

