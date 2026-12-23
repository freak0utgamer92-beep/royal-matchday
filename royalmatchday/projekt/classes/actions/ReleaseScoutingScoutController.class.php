<?php

require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');

class ReleaseScoutingScoutController implements IActionController {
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
		$clubScoutId = (int) ($parameters['id'] ?? 0);
		if ($clubScoutId > 0) {
			ScoutingScoutDataService::releaseScout($this->_db, $clubId, $clubScoutId);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_scout_release_success"), ""));
		}
		return "scouting-scouts";
	}
}

?>
