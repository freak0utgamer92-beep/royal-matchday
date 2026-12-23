<?php
/******************************************************
 * Vorstand / Managerentlassung — periodische Auswertung aller Vereine.
 ******************************************************/

class BoardManagementJob extends AbstractJob {

	function execute() {
		BoardManagementService::runForAllClubs($this->_websoccer, $this->_db);
	}
}
