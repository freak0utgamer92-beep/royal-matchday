<?php

class JoinFriendlyTournamentController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		FriendlyTournamentService::ensureSchema($this->_db);
		$tournamentId = (int) ($parameters['id'] ?? 0);
		if ($tournamentId < 1) {
			throw new Exception(getMessage('friendlytournament_err_not_found'));
		}

		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}
		$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
		$baseClubId = (int) ($linked['professional_club_id'] ?? 0);
		if ($baseClubId < 1) {
			$baseClubId = $clubId;
		}

		try {
			FriendlyTournamentService::joinTournament($this->_db, $tournamentId, $baseClubId, (int) $user->id);
		} catch (Exception $e) {
			$msg = (string) $e->getMessage();
			if (stripos($msg, 'Duplicate') !== false) {
				$msg = getMessage('friendlytournament_joined_already');
			}
			throw new Exception($msg);
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('friendlytournament_join_success'),
			''
		));
		return 'friendly-matches';
	}
}

?>
