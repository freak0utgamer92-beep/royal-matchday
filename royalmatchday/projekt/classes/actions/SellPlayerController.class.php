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

class SellPlayerController implements IActionController {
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
		if (!getConfig("transfermarket_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();
		if (class_exists('SportCourtDataService') && SportCourtDataService::isManagerBanned($this->_db, (int) $user->id)) {
			throw new Exception(getMessage('sportcourt_err_manager_banned'));
		}

		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);

		// check if it is own player (pro or linked reserve team)
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $parameters["id"]);
		if (class_exists('LeagueVisibilityService') && (LeagueVisibilityService::isHiddenClub($this->_db, $clubId) || LeagueVisibilityService::isHiddenPlayer($this->_db, (int) $parameters["id"]))) {
			throw new Exception("Hintergrundvereine können keine Spieler auf den Transfermarkt setzen.");
		}
		$playerClubId = (int) ($player["team_id"] ?? 0);
		if (!class_exists('ReserveTeamsDataService') || !ReserveTeamsDataService::isClubInUserStructure($this->_db, $clubId, $playerClubId)) {
			throw new Exception("nice try");
		}

		// check if player is already on market
		if ($player["player_transfermarket"]) {
			throw new Exception(getMessage("sell_player_already_on_list"));
		}
		if (class_exists('PlayerTransferLockService')
			&& PlayerTransferLockService::isLocked($this->_db, (int) $player['player_id'])) {
			throw new BusinessRuleException(PlayerTransferLockService::getLockMessage($this->_db, (int) $player['player_id']));
		}

		// check if player is borrowed or lendable. User should not come to this point, so message is not important.
		if ($player["lending_fee"] > 0) {
			throw new Exception(getMessage("lending_err_alreadyoffered"));
		}

		// check violation of minimum team size
		$teamSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $clubId);
		if ($teamSize <= getConfig("transfermarket_min_teamsize")) {
			throw new Exception(getMessage("sell_player_teamsize_too_small", $teamSize));
		}

		$minBid = isset($parameters['min_bid']) && trim((string) $parameters['min_bid']) !== ''
			? max(0, (int) $parameters['min_bid']) : 0;
		$minBidBoundary = round($player["player_marketvalue"] / 2);
		if ($minBid > 0 && $minBid < $minBidBoundary) {
			throw new BusinessRuleException(getMessage("sell_player_min_bid_too_low"));
		}

		$this->updatePlayer($player["player_id"], $minBid);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("sell_player_success"),""));

		return "transfermarket";
	}

	public function updatePlayer($playerId, $minBid) {

		$now = getNowAsTimestamp();

		$columns["transfermarkt"] = 1;
		$columns["transfer_start"] = $now;
		$columns["transfer_ende"] = $now + 24 * 3600 * getConfig("transfermarket_duration_days");
		$columns["transfer_mindestgebot"] = $minBid;

		$fromTable = "spieler";
		$whereCondition = "id = %d";
		$parameters = $playerId;

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
	}

}

?>
