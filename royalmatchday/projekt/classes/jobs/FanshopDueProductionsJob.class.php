<?php
/******************************************************
 *
 * Fanshop: fertig gewordene Produktionen periodisch ins Lager übernehmen.
 * Verkauf bleibt weiterhin an Heimspiel-Events gebunden.
 *
 ******************************************************/

/**
 * @author owsPro contributors
 */
class FanshopDueProductionsJob extends AbstractJob {

	/**
	 * @see AbstractJob::execute()
	 */
	function execute() {
		if (!class_exists('FanshopDataService')) {
			return;
		}
		FanshopDataService::processDueProductions($this->_websoccer, $this->_db);
		MerchandisingService::recurringSales($this->_websoccer, $this->_db);
		FanshopDataService::processAutomation($this->_websoccer, $this->_db);
	}
}

?>

