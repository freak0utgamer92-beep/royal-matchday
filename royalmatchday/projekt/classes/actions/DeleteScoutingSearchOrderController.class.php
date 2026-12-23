<?php

require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');

class DeleteScoutingSearchOrderController implements IActionController {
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
		$id = (int) ($parameters['id'] ?? 0);
		if ($id > 0) {
			ScoutingScoutDataService::updateScoutAssignment($this->_db, $clubId, $id, 0);
			ScoutingSearchOrderDataService::delete($this->_db, $clubId, $id);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_search_order_delete_success"), ""));
		}
		return "scouting-search-orders";
	}
}

?>
