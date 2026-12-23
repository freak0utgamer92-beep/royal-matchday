<?php
class ProcessTeamEffectsJob extends AbstractJob {

	public function execute() {
		if (!class_exists('TeamEffectsDataService')) {
			require_once dirname(__FILE__) . '/../services/TeamEffectsDataService.class.php';
		}
		if (!class_exists('PlayerReputationService')) {
			require_once dirname(__FILE__) . '/../services/PlayerReputationService.class.php';
		}
		if (!class_exists('MentorSquadService')) {
			require_once dirname(__FILE__) . '/../services/MentorSquadService.class.php';
		}

		try {
			TeamEffectsDataService::ensureSchema($this->_db);
			PlayerReputationService::ensureSchema($this->_db);
			MentorSquadService::ensureSchema($this->_db);
		} catch (Throwable $e) {
			return;
		}

		if (!TeamEffectsDataService::isEnabled()) {
			return;
		}

		TeamEffectsDataService::expireDueEffects($this->_db);
		PlayerReputationService::processTmSyncQueueBatch($this->_db, 8);
		MentorSquadService::processWeeklyMentorEffects($this->_db);
	}
}
