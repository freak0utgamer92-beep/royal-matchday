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
 * Provides all transferable youth players.
 */
class YouthMarketplaceModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig("youth_enabled");
	}

	public function getTemplateParameters() {

		$positionFilter = $this->_websoccer->getRequestParameter("position");
		$positionMainInput = trim((string) $this->_websoccer->getRequestParameter("position_main"));
		$allowedMain = array('T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS');
		$positionMainFilter = in_array($positionMainInput, $allowedMain, true) ? $positionMainInput : null;

		$count = YouthPlayersDataService::countTransferableYouthPlayers($this->_websoccer, $this->_db, $positionFilter, $positionMainFilter);
		$eps = getConfig("entries_per_page");
		$paginator = new Paginator($count, $eps, $this->_websoccer);

		if ($positionFilter != null) {
			$paginator->addParameter("position", $positionFilter);
		}
		if ($positionMainFilter != null) {
			$paginator->addParameter("position_main", $positionMainFilter);
		}

		$players = YouthPlayersDataService::getTransferableYouthPlayers($this->_websoccer, $this->_db, $paginator->getFirstIndex(), $eps, $positionFilter, $positionMainFilter);
		$loanPlayers = YouthPlayersDataService::getLoanMarketYouthPlayers($this->_websoccer, $this->_db, $paginator->getFirstIndex(), $eps, $positionFilter, $positionMainFilter);

		$freePlayers = array();
		$freeWhere = "(team_id IS NULL OR team_id = 0 OR team_id = '') AND age <= 17";
		$freeParams = "";
		if ($positionFilter != null) {
			$freeWhere .= " AND position = '%s'";
			$freeParams = $positionFilter;
		}
		if ($positionMainFilter != null) {
			$freeWhere .= " AND position_main = '%s'";
			if ($freeParams === "") $freeParams = $positionMainFilter;
			else $freeParams = array($freeParams, $positionMainFilter);
		}
		$freeWhere .= " ORDER BY strength DESC, lastname ASC";
		$r = $this->_db->querySelect(
			'id,firstname,lastname,position,position_main,nation,age,strength,team_id',
			'youthplayer',
			$freeWhere,
			$freeParams,
			100
		);
		while ($p = $r->fetch_array()) $freePlayers[] = $p;
		$r->free();

		$minOfferAge = class_exists('YouthTransfersDataService')
			? YouthTransfersDataService::getYouthContractOfferMinAge($this->_websoccer)
			: 16;

		return array(
			"players" => $players,
			"loanplayers" => $loanPlayers,
			"freeplayers" => $freePlayers,
			"paginator" => $paginator,
			"youth_offer_min_age" => $minOfferAge,
			"youth_transfer_offers_enabled" => getConfig('transferoffers_enabled'),
		);
	}

}

?>