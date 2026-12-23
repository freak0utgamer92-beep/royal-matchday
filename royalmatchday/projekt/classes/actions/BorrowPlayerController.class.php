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
 * Hire lendable player.
 */
class BorrowPlayerController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		// check if feature is enabled
		if (!getConfig("lending_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();

		$clubId = $user->getClubId($this->_websoccer, $this->_db);

		// check if user has team
		if ($clubId == null) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		// check if it is already own player
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $parameters["id"]);
		if ($clubId == $player["team_id"]) {
			throw new Exception(getMessage("lending_hire_err_ownplayer"));
		}

		// check if player is borrowed by any user
		if ($player["lending_owner_id"] > 0) {
			throw new Exception(getMessage("lending_hire_err_borrowed_player"));
		}

		// check if player is offered for lending
		if ($player["lending_fee"] == 0) {
			throw new Exception(getMessage("lending_hire_err_notoffered"));
		}
		$offerSeasons = (int) $player['lending_matches'];
		if ($offerSeasons < 1) {
			throw new Exception(getMessage('lending_err_invalid_offer'));
		}

		// check if player is on transfermarket
		if ($player["player_transfermarket"] > 0) {
			throw new Exception(getMessage("lending_err_on_transfermarket"));
		}

		$seasons = $offerSeasons;
		$minS = PlayersDataService::getLendingSeasonsMin();
		$maxS = PlayersDataService::getLendingSeasonsMax();
		if ($seasons < $minS || $seasons > $maxS) {
			throw new Exception(sprintf(getMessage('lending_hire_err_illegalduration'), $minS, $maxS));
		}

		$contractSeasons = (int) $player['player_contract_matches'];
		if ($seasons > $contractSeasons) {
			throw new Exception(getMessage('lending_hire_err_contractendingtoosoon', $contractSeasons));
		}

		// Fee = per-season fee × number of seasons (charged upfront).
		$fee = $seasons * (int) $player['lending_fee'];
		// Salary buffer: at least 5 units, or ~8 per loan season (not match-based).
		$salaryBufferUnits = max(5, $seasons * 8);
		$minBudget = $fee + $salaryBufferUnits * (int) $player['player_contract_salary'];
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		if ($team["team_budget"] < $minBudget) {
			throw new Exception(getMessage("lending_hire_err_budget_too_low"));
		}

		// deduct and credit fee
		BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $clubId, $fee, "lending_fee_subject", $player["team_name"], (int) $player["player_id"]);
		BankAccountDataService::creditAmount($this->_websoccer, $this->_db, $player["team_id"], $fee, "lending_fee_subject", $team["team_name"], (int) $player["player_id"]);

		$this->updatePlayer($player['player_id'], $player['team_id'], $clubId, $seasons);

		// create notification for owner
		$playerName = (strlen($player['player_pseudonym'])) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];
		if ($player['team_user_id']) {
			NotificationsDataService::createNotification($this->_websoccer, $this->_db, $player['team_user_id'], 'lending_notification_lent',
				array('player' => $playerName, 'seasons' => $seasons, 'newteam' => $team['team_name']),
				'lending_lent', 'player', 'id=' . $player['player_id']);
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("lending_hire_success"),""));

		return "myteam";
	}

	private function updatePlayer($playerId, $ownerId, $clubId, $seasons) {

		PlayersDataService::ensureLendingSeasonAckColumn($this->_db);
		$columns = array(
			'lending_matches' => $seasons,
			"lending_owner_id" => $ownerId,
			"verein_id" => $clubId,
			"lending_season_ack" => '0',
		);

		$fromTable = "spieler";
		$whereCondition = "id = %d";

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $playerId);
	}

}

?>