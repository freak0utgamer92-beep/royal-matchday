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
 * Marks player as ready for borrowing.
 */
class LendPlayerController implements IActionController {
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

		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);

		// check if it is own player (pro or linked reserve team)
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $parameters["id"]);
		$playerClubId = (int) ($player["team_id"] ?? 0);
		if (!class_exists('ReserveTeamsDataService') || !ReserveTeamsDataService::isClubInUserStructure($this->_db, $clubId, $playerClubId)) {
			throw new Exception(getMessage("lending_err_notownplayer"));
		}

		// check if player is borrowed by user
		if ($player["lending_owner_id"] > 0) {
			throw new Exception(getMessage("lending_err_borrowed_player"));
		}

		// check if player is already offered for lending
		if ($player["lending_fee"] > 0) {
			throw new Exception(getMessage("lending_err_alreadyoffered"));
		}

		// check if player is on transfermarket
		if ($player["player_transfermarket"] > 0) {
			throw new Exception(getMessage("lending_err_on_transfermarket"));
		}

		// check violation of minimum team size (same squad the player belongs to)
		$teamSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $playerClubId);
		if ($teamSize <= getConfig("transfermarket_min_teamsize")) {
			throw new Exception(getMessage("lending_err_teamsize_too_small", $teamSize));
		}

		// Player contract and lending use the same season model (remaining seasons).
		$minBidBoundary = round($player["player_marketvalue"] / 2);

		$seasons = isset($parameters['seasons']) ? (int) $parameters['seasons'] : 0;
		$minS = PlayersDataService::getLendingSeasonsMin();
		$maxS = PlayersDataService::getLendingSeasonsMax();
		if ($seasons < $minS || $seasons > $maxS) {
			throw new Exception(sprintf(getMessage('lending_hire_err_illegalduration'), $minS, $maxS));
		}
		$contractSeasons = (int) $player['player_contract_matches'];
		if ($seasons > $contractSeasons) {
			throw new Exception(getMessage('lending_hire_err_contractendingtoosoon', $contractSeasons));
		}

		$this->updatePlayer($player["player_id"], $parameters["fee"], $seasons);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("lend_player_success"),""));

		if (class_exists('ReserveTeamsDataService')) {
			return ReserveTeamsDataService::getReturnPageForPlayerClub($this->_db, $clubId, $playerClubId);
		}
		return "myteam";
	}

	private function updatePlayer($playerId, $fee, $seasons) {

		$columns = array(
			"lending_fee" => $fee,
			"lending_matches" => max(1, (int) $seasons),
		);

		$fromTable = "spieler";
		$whereCondition = "id = %d";
		$parameters = $playerId;

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
	}

}

?>