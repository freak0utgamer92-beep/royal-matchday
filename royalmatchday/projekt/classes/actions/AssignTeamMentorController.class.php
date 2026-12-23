<?php
class AssignTeamMentorController implements IActionController {
	private $_websoccer;
	private $_db;
	private $_i18n;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!class_exists('MentorSquadService') || !MentorSquadService::isEnabled()) {
			throw new Exception($this->_i18n->getMessage('veteran_mentor_err_disabled'));
		}

		$userClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$teamId = (int) $this->_websoccer->getRequestParameter('team_id');
		$playerId = (int) $this->_websoccer->getRequestParameter('player_id');

		if ($teamId < 1) {
			$teamId = $userClubId;
		}
		self::_assertOwnsTeam($this->_db, $userClubId, $teamId);

		MentorSquadService::assignMentor($this->_db, $teamId, $playerId);

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			$playerId > 0
				? $this->_i18n->getMessage('veteran_mentor_success_assigned')
				: $this->_i18n->getMessage('veteran_mentor_success_cleared'),
			''
		));

		return 'training';
	}

	private static function _assertOwnsTeam(DbConnection $db, $userClubId, $targetTeamId) {
		$allowed = array((int) $userClubId);
		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($db);
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($db, $userClubId);
				if ((int) ($linked['professional_club_id'] ?? 0) > 0) {
					$allowed[] = (int) $linked['professional_club_id'];
				}
				if ((int) ($linked['reserve_club_id'] ?? 0) > 0) {
					$allowed[] = (int) $linked['reserve_club_id'];
				}
			} catch (Exception $e) {
				// fail open
			}
		}
		if (!in_array((int) $targetTeamId, $allowed, true)) {
			throw new Exception(getMessage('veteran_mentor_err_team'));
		}
	}
}
