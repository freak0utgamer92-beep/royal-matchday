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
 * Provides offers for a stadium extension
 */
class StadiumExtensionModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	
	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);

		$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);
		$trib = $this->_websoccer->getRequestParameter("extend_tribune");
		$amt = (int) $this->_websoccer->getRequestParameter("extend_amount");
		$extendSeats = (int) $this->_websoccer->getRequestParameter("extend_seats");
		$extendStanding = (int) $this->_websoccer->getRequestParameter("extend_standing");

		// Default deltas in case the request does not match the classic tribune workflow.
		$sideSt = 0;
		$sideSe = 0;
		$grSt = 0;
		$grSe = 0;
		$vip = 0;

		$useNewInputs = ($extendSeats > 0 || $extendStanding > 0);
		if ($stadium && strlen((string) $trib) && $useNewInputs) {
			// Classic UI lets the user pick seat vs standing explicitly.
			switch ($trib) {
				case 'main_grand':
					$grSt = 0; // main grand stands are fixed to 0 by design
					$grSe = $extendSeats;
					break;
				case 'vip':
					$vip = $extendSeats;
					break;
				case 'opposite':
				case 'north':
				case 'south':
					$sideSt = $extendStanding;
					$sideSe = $extendSeats;
					break;
			}
		} elseif ($stadium && strlen((string) $trib) && $amt > 0) {
			// Legacy behaviour: split based on existing stadium composition.
			$d = StadiumsDataService::mapExtensionTribuneToSeatDeltas($trib, $amt, $stadium);
			$sideSt = $d["side_standing"];
			$sideSe = $d["side_seats"];
			$grSt = $d["grand_standing"];
			$grSe = $d["grand_seats"];
			$vip = $d["vip"];
		} else {
			$sideSt = (int) $this->_websoccer->getRequestParameter("side_standing");
			$sideSe = (int) $this->_websoccer->getRequestParameter("side_seats");
			$grSt = (int) $this->_websoccer->getRequestParameter("grand_standing");
			$grSe = (int) $this->_websoccer->getRequestParameter("grand_seats");
			$vip = (int) $this->_websoccer->getRequestParameter("vip");
		}

		$offers = StadiumsDataService::getBuilderOffersForExtension($this->_websoccer, $this->_db, $teamId,
				$sideSt, $sideSe, $grSt, $grSe, $vip);
		
		return array(
			'stadiumCenterToken'=>SaveStadiumCenterController::token(),
			"offers" => $offers,
			"extend_tribune" => $trib,
			"extend_amount" => $amt,
			"side_standing" => $sideSt,
			"side_seats" => $sideSe,
			"grand_standing" => $grSt,
			"grand_seats" => $grSe,
			"vip" => $vip
		);
	}
	
}

?>
