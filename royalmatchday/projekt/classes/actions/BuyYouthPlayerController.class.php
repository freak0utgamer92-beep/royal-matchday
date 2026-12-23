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
 * Buys a transferable youth player from another team.
 */
class BuyYouthPlayerController implements IActionController {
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
		// check if feature is enabled
		if (!getConfig("youth_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();

		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		// check if it is already own player
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $parameters["id"]);
		YouthTransferPolicyService::assertInstantTransferAllowed($this->_websoccer, $player);
		if ($clubId == $player["team_id"]) {
			throw new Exception(getMessage("youthteam_buy_err_ownplayer"));
		}

		// player must not be tranfered from one of user's other teams
		$result = $this->_db->querySelect("user_id","verein", "id = %d", $player["team_id"]);
		$playerteam = $result->fetch_array();
		$result->free();
		if ($playerteam["user_id"] == $user->id) {
			throw new Exception(getMessage("youthteam_buy_err_ownplayer_otherteam"));
		}

		// check if enough budget
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		if ($team["team_budget"] < $player["transfer_fee"]) {
			throw new Exception(getMessage("youthteam_buy_err_notenoughbudget"));
		}

		// credit / debit amount
		$prevTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $player["team_id"]);
		YouthTransferPolicyService::settleInstantTransfer($this->_websoccer, $this->_db, $clubId, (int) $player["team_id"],
			(int) $player["transfer_fee"], (string) $team["team_name"], (string) $prevTeam["team_name"]);

		// update player
		$this->_db->queryUpdate(array(
			"team_id" => $clubId,
			"transfer_fee" => 0,
			"loan_market_enabled" => "0",
			"loan_market_fee" => 0
		),"youthplayer", "id = %d", $parameters["id"]);

		if (class_exists('YouthTransfersDataService')) {
			YouthTransfersDataService::logCompletedTransfer($this->_db, (int) $parameters["id"], (int) $player["team_id"], (int) $clubId,
				(int) $player["transfer_fee"], 'instant', null);
		}

		// create notification
		NotificationsDataService::createNotification($this->_websoccer, $this->_db, $prevTeam["user_id"], "youthteam_transfer_notification",
			array("player" => $player["firstname"] . " " . $player["lastname"],
				"newteam" => $team["team_name"]), "youth_transfer", "team", "id=" . $clubId);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("youthteam_buy_success"),""));

		return "youth-team";
	}

}

?>
