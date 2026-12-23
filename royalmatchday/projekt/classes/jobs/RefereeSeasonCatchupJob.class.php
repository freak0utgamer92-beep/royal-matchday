<?php
/******************************************************
 * Verarbeitet beendete Saisons ohne Eintrag in referee_season_processed (Nachziehen).
 ******************************************************/

class RefereeSeasonCatchupJob extends AbstractJob {

	/**
	 * @see AbstractJob::execute()
	 */
	function execute() {
		if (!class_exists('RefereeSeasonService')) {
			return;
		}
		RefereeSeasonService::processUnprocessedEndedSeasons($this->_websoccer, $this->_db, 5);
	}
}
