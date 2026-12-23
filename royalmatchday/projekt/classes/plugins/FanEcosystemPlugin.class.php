<?php
/**
 * Updates fan ecosystem after completed matches.
 */
class FanEcosystemPlugin {

	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!class_exists('FanEcosystemService') || empty($event->match)) {
			return;
		}
		$match = $event->match;
		if (!isset($match->homeTeam) || !isset($match->guestTeam)) {
			return;
		}
		// goals ist privat auf SimulationTeam — direkter Zugriff liefert 0 → alles wurde als Unentschieden gewertet.
		$homeGoals = (is_object($match->homeTeam) && method_exists($match->homeTeam, 'getGoals'))
			? (int) $match->homeTeam->getGoals() : 0;
		$guestGoals = (is_object($match->guestTeam) && method_exists($match->guestTeam, 'getGoals'))
			? (int) $match->guestTeam->getGoals() : 0;
		$isFriendly = ((string) $match->type === 'Freundschaft');
		$competitionType = $isFriendly ? 'friendly' : (((string) $match->type === 'Pokalspiel') ? 'cup' : 'league');
		$competitionName = (string) ($match->cupName ?? '');
		$isFinal = stripos((string) ($match->cupRoundName ?? ''), 'final') !== false;
		$isDerby = class_exists('ClubRelationsService') && FanCenterDashboard::hasTable($event->db,ClubRelationsService::T_REL)
			&& ClubRelationsService::isAcceptedDerbyBetween($event->db, (int) $match->homeTeam->id, (int) $match->guestTeam->id);
		$titleRace = !empty($match->stakesTitleRace) || !empty($match->stakesPromotionRace);
		FanEcosystemService::onMatchCompleted(
			$event->websoccer,
			$event->db,
			(int) $match->homeTeam->id,
			(int) $match->guestTeam->id,
			$homeGoals,
			$guestGoals,
			$isFriendly,
			array(
				'home' => array('inside_transaction'=>!empty($event->withinSimulationTransaction),'match_id' => (int) $match->id, 'foreign_stadium' => !empty($match->isAtForeignStadium), 'is_derby' => $isDerby, 'title_race' => $titleRace, 'competition_type' => $competitionType, 'competition_name' => $competitionName, 'is_final' => $isFinal),
				'guest' => array('inside_transaction'=>!empty($event->withinSimulationTransaction),'match_id' => (int) $match->id, 'is_derby' => $isDerby, 'title_race' => $titleRace, 'competition_type' => $competitionType, 'competition_name' => $competitionName, 'is_final' => $isFinal),
			)
		);
	}
}

?>
