<?php

require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');

class HireScoutingScoutController implements IActionController {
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
		$scoutId = (int) ($parameters['id'] ?? 0);
		if ($scoutId > 0) {
			ScoutingScoutDataService::hireScout($this->_db, $clubId, $scoutId);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_scout_hire_success"), ""));
		}
		return "scouting-scouts";
	}
}

?>
