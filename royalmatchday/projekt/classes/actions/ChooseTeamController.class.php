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

class ChooseTeamController implements IActionController {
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
		if (!class_exists('ClubTakeoverApplicationService')) {
			$svc = __DIR__ . '/../services/ClubTakeoverApplicationService.class.php';
			if (is_file($svc)) {
				require_once $svc;
			}
		}

		// check whether featue is enabled
		if (!getConfig("assign_team_automatically")) {
			throw new Exception(getMessage("freeclubs_msg_error"));
		}

		if ($user->getClubId($this->_websoccer, $this->_db) > 0) {
			throw new Exception(getMessage("freeclubs_msg_error_user_is_already_manager"));
		}

		BoardManagementService::assertUserMayTakeClub($this->_db, $user->id);

		$teamId = (int) $parameters["teamId"];
        if (LeagueVisibilityService::isHiddenClub($this->_db,$teamId)) throw new RuntimeException('Dieser Verein ist nicht öffentlich freigegeben.');

		// check whether club still has no manager
		$fromTable = "verein";
		$whereCondition = "id = %d AND status = 1 AND nationalteam <> '1' AND COALESCE(is_reserve,0)=0 AND (user_id = 0 OR user_id IS NULL OR interimmanager = '1')";
		$result = $this->_db->querySelect("id, liga_id, (SELECT COALESCE(SUM(P.marktwert),0) FROM spieler AS P WHERE P.verein_id = verein.id AND P.status = 1) AS squad_marketvalue", $fromTable, $whereCondition, $teamId);
		$club = $result->fetch_array();
		$result->free();

		if (!isset($club["id"])) {
			throw new Exception(getMessage("freeclubs_msg_error"));
		}

		if (class_exists('ClubTakeoverApplicationService')) {
			$availability = ClubTakeoverApplicationService::getAvailability($this->_db, array('team_id' => (int) $teamId, 'league_id' => (int) ($club['liga_id'] ?? 0), 'squad_marketvalue' => (int) ($club['squad_marketvalue'] ?? 0)), (int) ($club['squad_marketvalue'] ?? 0), (int) $user->id);
			if (!empty($availability['requires_application'])) {
				throw new Exception('Dieser Verein kann nur über eine Bewerbung übernommen werden.');
			}
			if (!empty($availability['is_locked'])) {
				throw new Exception('Dieser Verein ist derzeit für Übernahmen gesperrt.');
			}
		}

		$columns = array();
		$columns["user_id"] = $user->id;
		$columns["interimmanager"] = "0";

		// update record
		if (count($columns)) {
			$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $teamId);
            if ($this->_db->connection->affected_rows !== 1) throw new RuntimeException('Dieser Verein wurde inzwischen vergeben.');
		}
		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::MANAGER_CHANGED_CLUB_V1,
			'manager',
			(int) $user->id,
			'manager-changed-club:user:' . (int) $user->id . ':club:' . (int) $teamId . ':primary:' . getNowAsTimestamp(),
			array(
				'user_id' => (int) $user->id,
				'old_club_id' => 0,
				'new_club_id' => (int) $teamId,
				'change_type' => 'direct_primary_takeover',
				'is_national_team' => false
			)
		);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("freeclubs_msg_success"),
				""));

		if (class_exists('ManagerReferralService') && $user && $user->id) {
			ManagerReferralService::tryQualifyReferral($this->_websoccer, $this->_db, (int) $user->id);
		}

        $public = new PublicWebsiteService($this->_db,$this->_websoccer);
        if ($public->tableExists('public_site_claims')) $public->execute('DELETE FROM public_site_claims WHERE user_id=?',[(int) $user->id]);
		return "office";
	}

}

?>
