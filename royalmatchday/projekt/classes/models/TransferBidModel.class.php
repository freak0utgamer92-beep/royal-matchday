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
 * @author Ingo Hofmann
 */
class TransferBidModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_player;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$playerId = (int) $this->_websoccer->getRequestParameter("id");
		if ($playerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$this->_player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		if ((int) ($this->_player['team_id'] ?? 0) > 0 && (int) ($this->_player['team_id'] ?? 0) !== (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db)) {
			$url = $this->_websoccer->getInternalUrl('transfer-negotiation', 'id=' . $playerId . '&offer_mode=buy&source=transfermarket');
			if (!headers_sent()) {
				header('Location: ' . $url, true, 302);
				exit;
			}
		}

		if (class_exists('PlayerAuctionDataService') && PlayerAuctionDataService::isEnabled()) {
			$auction = PlayerAuctionDataService::getActiveAuctionForPlayer($this->_websoccer, $this->_db, $playerId);
			if ($auction && (int) $auction['id'] > 0) {
				$url = $this->_websoccer->getInternalUrl('transfer-auction-detail', 'id=' . (int) $auction['id']);
				if (!headers_sent()) {
					header('Location: ' . $url, true, 302);
					exit;
				}
			}
		}

		return ((int) ($this->_player["player_transfermarket"] ?? 0) === 1);
	}

	public function getTemplateParameters() {

		$highestBid = TransfermarketDataService::getHighestBidForPlayer($this->_websoccer, $this->_db, $this->_player["player_id"], $this->_player["transfer_start"], $this->_player["transfer_end"]);
		$bids = TransfermarketDataService::getBidsForPlayer($this->_websoccer, $this->_db, $this->_player["player_id"]);
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$isOwner = ((int) ($this->_player["team_id"] ?? 0) > 0 && (int) ($this->_player["team_id"] ?? 0) === (int) $clubId);

		return array("player" => $this->_player, "highestbid" => $highestBid, "bids" => $bids, "isOwner" => $isOwner);
	}

}

?>
