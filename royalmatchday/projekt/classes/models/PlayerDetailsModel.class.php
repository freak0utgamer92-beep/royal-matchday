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
class PlayerDetailsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {

		$playerId = (int) $this->_websoccer->getRequestParameter("id");
		if ($playerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);

		if (!isset($player["player_id"])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$player['player_picture_folder'] = 'player';
		if (trim((string) ($player['player_picture'] ?? '')) === '' && class_exists('PlayerAuctionDataService')) {
			$auctionPicture = PlayerAuctionDataService::getLatestPictureForPlayer($this->_db, $playerId);
			if ($auctionPicture !== '') {
				$player['player_picture'] = $auctionPicture;
				$player['player_picture_folder'] = 'player_auction';
			}
		}
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::canUserSeePlayer($this->_db, $playerId, $this->_websoccer)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (class_exists("PlayerAttributeDefinitionService")) {
			$row = array("position_main" => isset($player["player_position_main"]) ? $player["player_position_main"] : "");
			for ($pai = 1; $pai <= 8; $pai++) {
				$pk = "player_pa_" . $pai;
				$row["pa_" . $pai] = isset($player[$pk]) ? $player[$pk] : 50;
			}
			$player["player_attribute_rows"] = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($row);
		} else {
			$player["player_attribute_rows"] = array();
		}
		if (class_exists("PlayerGlobalAttributeService")) {
			$player["player_global_attribute_categories"] = PlayerGlobalAttributeService::getCategoryRowsForPlayer(
				$player,
				$player["player_attribute_rows"]
			);
		} else {
			$player["player_global_attribute_categories"] = array();
		}

		$player['position_ratings']=PlayerRatingService::positionRatings($this->_db,false,(int)$playerId);
		$player["player_confidence_effective"] = isset($player["player_self_confidence"]) ? (int) $player["player_self_confidence"] : 50;
		$player["player_confidence_effects_rows"] = array();
		if (class_exists('PlayerConfidenceService')) {
			PlayerConfidenceService::ensureSchema($this->_db);
			$base = isset($player["player_self_confidence"]) ? (int) $player["player_self_confidence"] : 50;
			$fx = isset($player["player_self_confidence_effects"]) ? $player["player_self_confidence_effects"] : '';
			$player["player_confidence_effective"] = PlayerConfidenceService::effectiveValue($base, PlayerConfidenceService::decodeEffects($fx));
			$player["player_confidence_effects_rows"] = PlayerConfidenceService::effectRowsForProfile($fx, $this->_i18n);
			$player["player_confidence_zone_red_below"] = PlayerConfidenceService::getDisplayRedBelow();
			$player["player_confidence_zone_green_above"] = PlayerConfidenceService::getDisplayGreenAbove();
		} else {
			$player["player_confidence_zone_red_below"] = 40;
			$player["player_confidence_zone_green_above"] = 85;
		}

		$player["active_transfer_clauses"] = array();
		$result = $this->_db->querySelect('*', 'transfer_player_clause',
			'player_id = %d AND status = \'active\' ORDER BY id ASC',
			$playerId);
		while ($row = $result->fetch_array()) {
			$player["active_transfer_clauses"][] = $row;
		}
		$result->free();

		$injuryHistory = array();
		if (class_exists('InjuriesDataService')) {
			try {
				$injuryHistory = InjuriesDataService::getHistoryByPlayer($this->_db, $playerId, 100);
			} catch (Exception $e) {
				$injuryHistory = array();
			}
		}

		$payload = array("player" => $player, "injuryHistory" => $injuryHistory);
        if ((string)$this->_websoccer->getRequestParameter('page') === 'player') return PlayerProfilePolicyService::prepare($this->_websoccer,$this->_db,$payload);
        return $payload;
	}

}

?>
