<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Assigns an additional club to user who already managesat least one club.
 */
class ChooseAdditionalTeamController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {

		$user = $this->_websoccer->getUser();
		if (!class_exists('ClubTakeoverApplicationService')) {
			$svc = __DIR__ . '/../services/ClubTakeoverApplicationService.class.php';
			if (is_file($svc)) {
				require_once $svc;
			}
		}

		// check whether feature is enabled
		$maxTeams = (int)getConfig('max_number_teams_per_user');
		if (!getConfig('assign_team_automatically') && $maxTeams > 1) {
			throw new Exception(getMessage('freeclubs_msg_error'));
		}

		// check minimum highscore
		$minHighscore = (int)getConfig('additional_team_min_highscore');
		if ($minHighscore) {
			$result = $this->_db->querySelect('highscore','user',
					'id = %d', $user->id);
			$userinfo = $result->fetch_array();
			$result->free();

			if ($minHighscore > $userinfo['highscore']) {
				throw new Exception(getMessage('freeclubs_msg_error_minhighscore', $minHighscore));
			}
		}

		// check maximum number of teams per user
		$fromTable = 'verein';
		$result = $this->_db->querySelect('id,liga_id', $fromTable, 'user_id = %d', $user->id);
		$teamsOfUser = array();
		while ($teamOfUser = $result->fetch_array()) {
			$teamsOfUser[$teamOfUser['liga_id']][] = $teamOfUser['id'];
		}
		$result->free();

		if (count($teamsOfUser) >= getConfig('max_number_teams_per_user')) {
			throw new Exception(getMessage('freeclubs_msg_error_max_number_of_teams', $maxTeams));
		}

		BoardManagementService::assertUserMayTakeClub($this->_db, $user->id);

		$teamId = $parameters['teamId'];

		// check whether club still has no manager
		$result = $this->_db->querySelect('id,user_id,liga_id,interimmanager', $fromTable, 'id = %d AND status = 1', $teamId);
		$club = $result->fetch_array();
		$result->free();

		if ($club['user_id'] && !$club['interimmanager']) {
			throw new Exception(getMessage('freeclubs_msg_error'));
		}

		if (class_exists('ClubTakeoverApplicationService')) {
			$mv = 0;
			$mvRes = $this->_db->querySelect('COALESCE(SUM(marktwert),0) AS mv', 'spieler', 'verein_id = %d AND status = 1', (int) $teamId, 1);
			$mvRow = $mvRes->fetch_array();
			$mvRes->free();
			$mv = (int) ($mvRow['mv'] ?? 0);
			$availability = ClubTakeoverApplicationService::getAvailability($this->_db, array('team_id' => (int) $teamId, 'league_id' => (int) ($club['liga_id'] ?? 0), 'squad_marketvalue' => $mv), $mv, (int) $user->id);
			if (!empty($availability['requires_application'])) {
				throw new Exception('Dieser Verein kann nur über eine Bewerbung übernommen werden.');
			}
			if (!empty($availability['is_locked'])) {
				throw new Exception('Dieser Verein ist derzeit für Übernahmen gesperrt.');
			}
		}

		// user may not pick a club from the same league
		if (isset($teamsOfUser[$club['liga_id']])) {
			throw new Exception(getMessage('freeclubs_msg_error_no_club_from_same_league'));
		}

		$managedClubIds = array();
		foreach ($teamsOfUser as $clubIds) {
			foreach ($clubIds as $managedClubId) {
				$managedClubIds[] = (int) $managedClubId;
			}
		}
		$managerDomain = ManagerDomain::fromState(array(
			'manager_id' => (int) $user->id,
			'club_ids' => $managedClubIds
		));
		$managerDomain->assertCanJoinClub((int) $teamId, $maxTeams);
		$targetClub = ClubDomain::fromState(array(
			'club_id' => (int) $teamId,
			'active' => true
		));
		$targetClub->assertCanBeManaged();

		// update record
		$this->_db->queryUpdate(array('user_id' => $user->id, 'interimmanager' => '0'), $fromTable, "id = %d", $teamId);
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
				'change_type' => 'direct_takeover',
				'is_national_team' => false
			)
		);

		$user->setClubId($teamId);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('freeclubs_msg_success'),''));

		return 'office';
	}

}

?>
