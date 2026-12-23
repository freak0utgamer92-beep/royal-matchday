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

class SellYouthPlayerController implements IActionController {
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
		if (!getConfig("youth_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();

		$clubId = $user->getClubId($this->_websoccer, $this->_db);

		// check if it is own player
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $parameters["id"]);
		if ($clubId != $player["team_id"]) {
			throw new Exception(getMessage("youthteam_err_notownplayer"));
		}

		// check if player is already on market
		$alreadyOnMarket = ((int) $player["transfer_fee"] > 0)
			|| (isset($player["loan_market_enabled"]) && (string) $player["loan_market_enabled"] === "1");
		if ($alreadyOnMarket) {
			throw new Exception(getMessage("youthteam_sell_err_alreadyonmarket"));
		}

		$mode = isset($parameters['mode']) ? strtolower(trim((string) $parameters['mode'])) : 'sell';
		$isLoan = ($mode === 'loan');
		$transferFee = $isLoan ? 0 : (isset($parameters["transfer_fee"]) ? (int) $parameters["transfer_fee"] : 0);
		$loanEnabled = $isLoan ? "1" : (!empty($parameters["loan_market_enabled"]) ? "1" : "0");
		$loanFee = isset($parameters["loan_market_fee"]) ? (int) $parameters["loan_market_fee"] : 0;
		$loanSeasons = isset($parameters['loan_market_seasons']) ? (int) $parameters['loan_market_seasons'] : 0;
		if ($transferFee < 0 || $loanFee < 0) {
			throw new Exception(getMessage("validationerror_number_between", array("0", "1000000000")));
		}
		if ($isLoan) {
			$minS = class_exists('PlayersDataService') ? PlayersDataService::getLendingSeasonsMin() : 1;
			$maxS = class_exists('PlayersDataService') ? PlayersDataService::getLendingSeasonsMax() : 2;
			if ($loanFee < 1 || $loanSeasons < $minS || $loanSeasons > $maxS) {
				throw new Exception(getMessage("validationerror_required"));
			}
		} elseif ($transferFee < 1) {
			throw new Exception(getMessage("validationerror_required"));
		}

		$this->updatePlayer($parameters["id"], $transferFee, $loanEnabled, $loanFee, $loanSeasons);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage($isLoan ? "youthteam_lend_success" : "youthteam_sell_success"),""));

		return "youth-team";
	}

	private function updatePlayer($playerId, $transferFee, $loanEnabled, $loanFee, $loanSeasons = 0) {
		YouthPlayersDataService::ensureSchema($this->_db);

		$columns = array(
			"transfer_fee" => $transferFee,
			"loan_market_enabled" => $loanEnabled,
			"loan_market_fee" => $loanEnabled === "1" ? $loanFee : 0,
			"loan_market_seasons" => $loanEnabled === "1" ? max(1, (int) $loanSeasons) : 0,
		);

		$fromTable = "youthplayer";
		$whereCondition = "id = %d";

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $playerId);
	}

}

?>