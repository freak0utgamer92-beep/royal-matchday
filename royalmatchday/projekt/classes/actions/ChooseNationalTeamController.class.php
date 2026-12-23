<?php

/**
 * Assigns a national team to the current user (in addition to a club).
 */
class ChooseNationalTeamController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();

		if (!getConfig("assign_team_automatically")) {
			throw new Exception(getMessage("freeclubs_msg_error"));
		}
		BoardManagementService::assertUserMayTakeNationalTeam($this->_db, $user->id);

		// user may already manage a club, but only one national team
		if (class_exists('NationalteamsDataService')) {
			$existing = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db);
			if ($existing) {
				throw new Exception(getMessage("freeclubs_msg_error_user_is_already_national_manager"));
			}
		}

		$teamId = (int) $parameters["teamId"];
		if ($teamId < 1) {
			throw new Exception(getMessage("freeclubs_msg_error"));
		}

		$fromTable = "verein";
		$whereCondition = "id = %d AND status = 1 AND nationalteam = '1' AND (user_id = 0 OR user_id IS NULL OR interimmanager = '1')";
		$result = $this->_db->querySelect("id,liga_id,nationalteam", $fromTable, $whereCondition, $teamId);
		$club = $result->fetch_array();
		$result->free();
		if (!isset($club["id"])) {
			throw new Exception(getMessage("freeclubs_msg_error"));
		}
		if (class_exists('ClubTakeoverApplicationService')) {
			$availability = ClubTakeoverApplicationService::getAvailability($this->_db, array(
				'team_id' => $teamId,
				'league_id' => (int) ($club['liga_id'] ?? 0),
				'nationalteam' => '1'
			), 0, (int) $user->id);
			if (empty($availability['is_direct'])) {
				throw new Exception(getMessage('freeclubs_nationalteam_requires_application'));
			}
		}

		$this->_db->queryUpdate(array("user_id" => $user->id, "interimmanager" => "0"), $fromTable, $whereCondition, $teamId);
		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::MANAGER_CHANGED_CLUB_V1,
			'manager',
			(int) $user->id,
			'manager-changed-club:user:' . (int) $user->id . ':club:' . (int) $teamId . ':joined:' . getNowAsTimestamp(),
			array(
				'user_id' => (int) $user->id,
				'old_club_id' => 0,
				'new_club_id' => (int) $teamId,
				'change_type' => 'national_team_takeover',
				'is_national_team' => true
			)
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("freeclubs_msg_success_nationalteam"), ""));
		return "nationalteam";
	}
}

?>
