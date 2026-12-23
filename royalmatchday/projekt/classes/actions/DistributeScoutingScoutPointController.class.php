<?php

require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');

class DistributeScoutingScoutPointController implements IActionController {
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
		$attribute = (string) ($parameters['attribute'] ?? '');
		$label = ScoutingScoutDataService::distributeDevelopmentPoint($this->_db, $clubId, $clubScoutId, $attribute);
		if ($label) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_scout_development_point_success", $label), ""));
		} else {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING, getMessage("scouting_scout_development_point_error"), ""));
		}
		return NULL;
	}
}

?>
