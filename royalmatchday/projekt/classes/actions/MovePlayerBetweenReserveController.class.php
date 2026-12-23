<?php
/******************************************************
 * Moves a player between professional and reserve team.
 ******************************************************/

class MovePlayerBetweenReserveController implements IActionController {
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
		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		if (!$clubId) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$playerId = isset($parameters['id']) ? (int) $parameters['id'] : 0;
		$targetTeam = isset($parameters['target']) ? trim((string) $parameters['target']) : 'reserve';
		if ($playerId < 1) {
			throw new Exception(getMessage('reserve_move_err_illegal_player'));
		}

		ReserveTeamsDataService::movePlayerBetweenLinkedTeams(
			$this->_websoccer,
			$this->_db,
			$this->_i18n,
			$clubId,
			$playerId,
			$targetTeam
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('reserve_move_success'),
			''
		));

		return 'myteam';
	}
}

?>
