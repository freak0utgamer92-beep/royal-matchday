<?php
class CreditPlugin {
	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!$event || !$event->match) return;

		// only process league matchdays ("pro Spieltag")
		try {
			$db = $event->db;
			if (!class_exists('CreditDataService')) {
				require_once dirname(__FILE__) . '/../services/CreditDataService.class.php';
			}
			CreditDataService::ensureSchema($db);

			$matchId = (int) ($event->match->id ?? 0);
			if ($matchId < 1) return;

			$r = $db->querySelect('id,saison_id,spieltag,spieltyp,home_verein,gast_verein', 'spiel', 'id = %d', $matchId, 1);
			$m = $r->fetch_array();
			$r->free();
			if (!$m) return;
			if ((string) ($m['spieltyp'] ?? '') !== 'Ligaspiel') return;

			$seasonId = (int) ($m['saison_id'] ?? 0);
			$matchday = (int) ($m['spieltag'] ?? 0);
			$homeId = (int) ($m['home_verein'] ?? 0);
			$guestId = (int) ($m['gast_verein'] ?? 0);
			if ($seasonId < 1 || $matchday < 1) return;

			// Each team plays once per matchday → this will run once per match for both teams.
			// Idempotent by (seasonId,matchday) on the contract row.
			if ($homeId > 0) {
				CreditDataService::processInstallmentForMatchday($event->websoccer, $db, $homeId, $seasonId, $matchday, $event->withinSimulationTransaction);
			}
			if ($guestId > 0) {
				CreditDataService::processInstallmentForMatchday($event->websoccer, $db, $guestId, $seasonId, $matchday, $event->withinSimulationTransaction);
			}
		} catch (Throwable $e) {
			if ($event->withinSimulationTransaction) throw $e;
			error_log('Kreditabrechnung am Spieltag: ' . $e->getMessage());
		}
	}
}

