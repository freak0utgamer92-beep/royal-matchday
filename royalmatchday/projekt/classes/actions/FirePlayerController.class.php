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
 * Controller that removes player from team.
 *
 * @author Ingo Hofmann
 */
class FirePlayerController implements IActionController {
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
		if (!getConfig("enable_player_resignation")) {
			return;
		}

		$user = $this->_websoccer->getUser();

		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$financeClubId = (class_exists('ReserveTeamsDataService'))
			? ReserveTeamsDataService::getFinanceClubIdForUser($this->_db, $clubId)
			: $clubId;

		// check if it is own player (pro or linked reserve team)
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $parameters["id"]);
		$playerClubId = (int) ($player["team_id"] ?? 0);
		if (!class_exists('ReserveTeamsDataService') || !ReserveTeamsDataService::isClubInUserStructure($this->_db, $clubId, $playerClubId)) {
			throw new Exception("nice try");
		}

		// check violation of minimum team size (count players in the same squad)
		$teamSize = $this->getTeamSize($playerClubId);
		if ($teamSize <= getConfig("transfermarket_min_teamsize")) {
			throw new Exception(getMessage("sell_player_teamsize_too_small", $teamSize));
		}

		// check and withdraw compensation
		if (getConfig("player_resignation_compensation_matches") > 0) {
			$compensation = getConfig("player_resignation_compensation_matches") * $player["player_contract_salary"];

			$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $financeClubId);
			if ($team["team_budget"] < $compensation) {
				throw new Exception(getMessage("fireplayer_tooexpensive"));
			}

			BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $financeClubId, $compensation, "fireplayer_compensation_subject",
				$player["player_firstname"] . " " . $player["player_lastname"]);

		}

		$this->updatePlayer($player["player_id"]);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("fireplayer_success"),""));

		// A null return leaves the modal open in the current frontend action
		// dispatcher although the database operation succeeded. Return to the
		// squad explicitly so the manager sees the updated roster and message.
		return "myteam";
	}

	private function updatePlayer($playerId) {

		$columns["verein_id"] = 0;
		$columns["vertrag_spiele"] = 0;
		$columns["transfermarkt"] = 0;
		$columns["transfer_start"] = 0;
		$columns["transfer_ende"] = 0;

		$fromTable = "spieler";
		$whereCondition = "id = %d";
		$parameters = $playerId;

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
	}

	private function getTeamSize($clubId) {
		$columns = "COUNT(*) AS number";

		$fromTable = "spieler";
		$whereCondition = "verein_id = %d AND status = 1 AND transfermarkt != 1";
		$parameters = $clubId;

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$players = $result->fetch_array();
		$result->free();

		return $players["number"];
	}

}

?>
