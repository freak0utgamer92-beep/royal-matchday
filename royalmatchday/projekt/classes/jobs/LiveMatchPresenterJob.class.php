<?php

/** Publishes already simulated match events according to the shared live clock. */
class LiveMatchPresenterJob extends AbstractJob {
	function execute() {
		if (!class_exists('LiveMatchPresentationService', false)) {
			require_once dirname(__DIR__) . '/services/LiveMatchPresentationService.class.php';
		}
		LiveMatchPresentationService::processOpenMatches($this->_websoccer, $this->_db);
	}
}

