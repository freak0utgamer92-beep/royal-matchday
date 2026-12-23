<?php

class TeamHierarchyModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$players = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $teamId);
		$captainId = TeamsDataService::getTeamCaptainIdOfTeam($this->_websoccer, $this->_db, $teamId);
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $teamId);
		$teamName = isset($team['team_name']) ? (string) $team['team_name'] : '';
		$managerName = '';
		$u = $this->_websoccer->getUser();
		if ($u && $u->username) {
			$managerName = (string) $u->username;
		}

		$h = TeamHierarchyService::buildHierarchy($this->_websoccer, $this->_db, $players, $captainId, $managerName, $teamName);
		$reserveLinks = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $teamId);

		return array_merge($h, array(
			'suppress_global_sidebar' => true,
			'hierarchy_team' => $team,
			'captain_id' => $captainId,
			'reserve_club_id' => isset($reserveLinks['reserve_club_id']) ? (int) $reserveLinks['reserve_club_id'] : 0,
			'current_is_reserve' => isset($reserveLinks['current_is_reserve']) ? (int) $reserveLinks['current_is_reserve'] : 0,
		));
	}
}
