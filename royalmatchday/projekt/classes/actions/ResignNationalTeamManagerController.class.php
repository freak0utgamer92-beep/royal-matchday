<?php

class ResignNationalTeamManagerController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$userId = (int) $this->_websoccer->getUser()->id;
		$teamId = (int) ($parameters['verein_id'] ?? 0);
		if ((int) ($parameters['confirm'] ?? 0) !== 1 || $userId < 1 || $teamId < 1) {
			throw new Exception(getMessage('cancellation_confirmation_required'));
		}
		$res = $this->_db->querySelect('id,name', 'verein', "id = %d AND user_id = %d AND status = '1' AND nationalteam = '1'", array($teamId, $userId), 1);
		$team = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		if (!$team) { throw new Exception(getMessage('cancellation_national_not_managed')); }

		BoardManagementService::assertUserMayResignNationalTeam($this->_db, $userId);
		$reason = self::normalizeReason($parameters['reason'] ?? 'sporting_reasons');
		if (class_exists('ManagerDepartureForumPublisherService')) {
			ManagerDepartureForumPublisherService::publishResignation($this->_db, $userId, $teamId, $reason);
		}
		if (class_exists('UserCareerDataService')) {
			UserCareerDataService::closeAssignment($this->_db, $userId, $teamId, 'voluntary_resignation', $reason);
		}
		$this->_db->queryUpdate(array('user_id' => '', 'captain_id' => '', 'interimmanager' => '1'), 'verein', "id = %d AND user_id = %d AND nationalteam = '1'", array($teamId, $userId));
		if (class_exists('ClubTakeoverApplicationService')) { ClubTakeoverApplicationService::markNationalTeamVacant($this->_db, $teamId); }
		$hours = max(1, (int) getConfig('board_takeover_ban_hours', 24));
		BoardManagementService::registerNationalResignation($this->_db, $userId, $hours);
		CoreDomainEventPublisherService::publishRequired($this->_websoccer, $this->_db, DomainEventTypes::MANAGER_CHANGED_CLUB_V1, 'manager', $userId,
			'manager-resigned-national:' . $userId . ':' . $teamId . ':' . getNowAsTimestamp(), array(
				'user_id' => $userId, 'old_club_id' => $teamId, 'new_club_id' => 0,
				'change_type' => 'national_team_resignation', 'departure_reason' => $reason, 'is_national_team' => true
			));
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('cancellation_national_resign_success', $hours), ''));
		return 'cancellation';
	}

	private static function normalizeReason($reason) {
		$allowed = array('sporting_reasons','new_challenge','motivation','time_reasons','association_direction','other');
		$reason = trim((string) $reason);
		return in_array($reason, $allowed, true) ? $reason : 'other';
	}
}

?>
