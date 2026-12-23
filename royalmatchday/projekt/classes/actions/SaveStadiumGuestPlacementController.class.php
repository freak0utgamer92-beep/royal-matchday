<?php
/******************************************************

******************************************************/

/**
 * Persists guest sector placement (which home zone hosts the guest block visually / in distribution).
 */
class SaveStadiumGuestPlacementController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			return null;
		}
		$placement = isset($parameters["guest_sector_placement"]) ? $parameters["guest_sector_placement"] : "";
		if (!in_array($placement, array("opposite", "north", "south"), true)) {
			throw new Exception(getMessage("stadium_guest_placement_invalid"));
		}
		if (StadiumsDataService::getCurrentConstructionOrderOfTeam($this->_websoccer, $this->_db, $teamId)) {
			throw new Exception(getMessage("stadium_extend_err_constructionongoing"));
		}
		if (class_exists("StadiumExpansionDataService") && StadiumExpansionDataService::getActiveProject($this->_db, $teamId)) {
			throw new Exception(getMessage("stadium_modular_err_active_project"));
		}
		$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);
		if (!$stadium) {
			return null;
		}
		$this->_db->queryUpdate(array("guest_sector_placement" => $placement), "stadion", "id = %d", (int) $stadium["stadium_id"]);
		$stadiumAfter = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);
		if ($stadiumAfter) {
			StadiumsDataService::syncSectorCapacitiesFromStadiumData($this->_db, (int) $stadiumAfter["stadium_id"], $stadiumAfter);
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("stadium_guest_placement_saved"), ""));
		return "stadium";
	}
}
