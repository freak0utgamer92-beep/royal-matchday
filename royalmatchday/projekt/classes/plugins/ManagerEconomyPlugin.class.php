<?php
class ManagerEconomyPlugin {
	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!class_exists('ManagerEconomyService') || !ManagerEconomyService::isEnabled() || !ManagerEconomyService::isSchemaReady($event->db) || empty($event->match)) return;
		$m=$event->match; if(!isset($m->homeTeam)||!isset($m->guestTeam))return;
		$hg=method_exists($m->homeTeam,'getGoals')?(int)$m->homeTeam->getGoals():0;
		$ag=method_exists($m->guestTeam,'getGoals')?(int)$m->guestTeam->getGoals():0;
		ManagerEconomyService::processCompletedMatch($event->db,(int)$m->id,(int)$m->homeTeam->id,(int)$m->guestTeam->id,$hg,$ag,((string)$m->type==='Freundschaft'));
	}
}
?>
