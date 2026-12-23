<?php

require_once(__DIR__ . '/../services/ScoutingRegionNetworkDataService.class.php');

class UpgradeScoutingRegionNetworkController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$regionKey = (string) ($parameters['region_key'] ?? '');
		$regionName = (string) ($parameters['region_name'] ?? '');
		$newBoost = ScoutingRegionNetworkDataService::upgrade($this->_db, $clubId, $regionKey, $regionName);
		if ($newBoost > 0) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_region_upgrade_success"), ""));
		}
		return "scouting-regions";
	}
}

?>
