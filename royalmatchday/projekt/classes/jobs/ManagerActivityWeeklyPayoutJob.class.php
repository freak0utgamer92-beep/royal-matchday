<?php

/**
 * Weekly manager activity bonus payouts (previous ISO week).
 */
class ManagerActivityWeeklyPayoutJob extends AbstractJob {

	function execute() {
		if (!class_exists('ManagerActivityService')) {
			return;
		}
		$weekKey = ManagerActivityService::getWeekKey((int) getNowAsTimestamp() - 7 * 86400);
		ManagerActivityService::processWeeklyPayouts($this->_websoccer, $this->_db, $weekKey);
	}
}
