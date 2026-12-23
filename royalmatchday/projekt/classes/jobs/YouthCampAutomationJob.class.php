<?php
/**
 * Executes youth camp automation:
 * - finish building camps
 * - debit daily maintenance
 * - generate weekly youth offers
 * - remove expired offers
 */
class YouthCampAutomationJob extends AbstractJob {
	public function execute() {
		if (!class_exists('YouthCampDataService')) {
			return;
		}
		if (!(bool) YouthCampDataService::getConfigOrDefaultInt('youth_camp_enabled', 1)) {
			return;
		}
		YouthCampDataService::ensureSchema($this->_db);
		if (class_exists('YouthAcademyDataService')) {
			YouthAcademyDataService::ensureSchema($this->_db);
		}
		YouthCampDataService::processAutomation($this->_websoccer, $this->_db);
		if (class_exists('YouthAcademyDataService')) {
			YouthAcademyDataService::processConfiguredAutomation($this->_websoccer, $this->_db, 0);
		}
	}
}

?>
