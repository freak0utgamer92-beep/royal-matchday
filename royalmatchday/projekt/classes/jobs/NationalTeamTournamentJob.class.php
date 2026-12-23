<?php

class NationalTeamTournamentJob extends AbstractJob {

	function execute() {
		if (!class_exists('NationalTeamTournamentService')) return;
		NationalTeamTournamentService::processAutomationForCurrentSeason($this->_websoccer, $this->_db);
	}
}

?>
