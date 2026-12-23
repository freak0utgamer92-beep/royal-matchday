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
 * Lets a user resign from managed teams without disabling account.
 */
class ResignManagerController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$userId = (int) $this->_websoccer->getUser()->id;
		if ($userId < 1) {
			throw new Exception(getMessage("freeclubs_msg_error"));
		}

		if (!BoardManagementService::userHasAnyManagedTeam($this->_db, $userId)) {
			throw new Exception(getMessage("cancellation_resign_no_team_error"));
		}

		BoardManagementService::assertUserMayTakeClub($this->_db, $userId);

		$managedIds = BoardManagementService::getManagedTeamIds($this->_db, $userId);
		$requestedId = isset($parameters['verein_id']) ? (int) $parameters['verein_id'] : 0;

		if (count($managedIds) > 1) {
			if ($requestedId < 1 || !in_array($requestedId, $managedIds, true)) {
				throw new Exception(getMessage('cancellation_resign_pick_team_error'));
			}
			$resignTeamId = $requestedId;
		} else {
			$resignTeamId = (int) $managedIds[0];
			if ($requestedId > 0 && $requestedId !== $resignTeamId) {
				throw new Exception(getMessage('cancellation_resign_pick_team_error'));
			}
		}

		$user = $this->_websoccer->getUser();
		$previousClubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if (class_exists('ManagerDepartureForumPublisherService')) {
			ManagerDepartureForumPublisherService::publishResignation($this->_db, $userId, $resignTeamId, 'new_challenge');
		}

		$this->_db->queryUpdate(
			array(
				"user_id" => '',
				"captain_id" => '',
				"interimmanager" => '1',
			),
			"verein",
			"status = '1' AND user_id = %d AND id = %d",
			array($userId, $resignTeamId)
		);
		if (class_exists('ClubTakeoverApplicationService')) {
			ClubTakeoverApplicationService::markNationalTeamVacant($this->_db, $resignTeamId);
		}
		if (class_exists('FreeClubsForumSyncService')) {
			try { FreeClubsForumSyncService::notifyVacancy($this->_db, $resignTeamId, $userId, 'resignation'); FreeClubsForumSyncService::sync($this->_db); } catch (Throwable $e) { error_log('Free clubs forum sync: ' . $e->getMessage()); }
		}

		$hours = max(1, (int) getConfig('board_takeover_ban_hours', 24));
		BoardManagementService::registerVoluntaryResignation($this->_db, $userId, $hours);
		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::MANAGER_CHANGED_CLUB_V1,
			'manager',
			(int) $userId,
			'manager-changed-club:user:' . (int) $userId . ':club:' . (int) $resignTeamId . ':resigned:' . getNowAsTimestamp(),
			array(
				'user_id' => (int) $userId,
				'old_club_id' => (int) $resignTeamId,
				'new_club_id' => 0,
				'change_type' => 'voluntary_resignation'
			)
		);

		$remainingIds = BoardManagementService::getManagedTeamIds($this->_db, $userId);
		if ($previousClubId === (int) $resignTeamId) {
			if (count($remainingIds)) {
				$user->setClubId($remainingIds[0]);
			} else {
				$user->setClubId(null);
			}
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage("cancellation_resign_success", $hours),
			""
		));

		return "office";
	}
}

?>
