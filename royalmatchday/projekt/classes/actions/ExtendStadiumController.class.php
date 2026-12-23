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
 * Validates or executes a stadium extension order.
 */
class ExtendStadiumController implements IActionController {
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
		StadiumsDataService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			return null;
		}

		$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);
		if (!$stadium) {
			return null;
		}

		$trib = isset($parameters["extend_tribune"]) ? $parameters["extend_tribune"] : $this->_websoccer->getRequestParameter("extend_tribune");
		$amt = (int) (isset($parameters["extend_amount"]) ? $parameters["extend_amount"] : $this->_websoccer->getRequestParameter("extend_amount"));
		$extendSeats = (int) (isset($parameters["extend_seats"]) ? $parameters["extend_seats"] : $this->_websoccer->getRequestParameter("extend_seats"));
		$extendStanding = (int) (isset($parameters["extend_standing"]) ? $parameters["extend_standing"] : $this->_websoccer->getRequestParameter("extend_standing"));

		// Default missing deltas to 0, so the "no delta => return null" check works reliably.
		if (!isset($parameters["side_standing"])) {
			$parameters["side_standing"] = 0;
		}
		if (!isset($parameters["side_seats"])) {
			$parameters["side_seats"] = 0;
		}
		if (!isset($parameters["grand_standing"])) {
			$parameters["grand_standing"] = 0;
		}
		if (!isset($parameters["grand_seats"])) {
			$parameters["grand_seats"] = 0;
		}
		if (!isset($parameters["vip"])) {
			$parameters["vip"] = 0;
		}

		// New classic UI input: explicit seats + standing.
		if (strlen((string) $trib) && ($extendSeats !== 0 || $extendStanding !== 0)) {
			switch ($trib) {
				case 'main_grand':
					// Haupttribüne: seats-only
					$parameters["grand_standing"] = 0;
					$parameters["grand_seats"] = $extendSeats;
					break;
				case 'vip':
					$parameters["vip"] = $extendSeats;
					break;
				case 'opposite':
				case 'north':
				case 'south':
					$parameters["side_standing"] = $extendStanding;
					$parameters["side_seats"] = $extendSeats;
					break;
				default:
					// Ignore unknown tribune input.
					break;
			}
		} elseif (strlen((string) $trib) && $amt > 0) {
			// Legacy behaviour: classic UI passed a single "extend_amount".
			$d = StadiumsDataService::mapExtensionTribuneToSeatDeltas($trib, $amt, $stadium);
			$parameters["side_standing"] = $d["side_standing"];
			$parameters["side_seats"] = $d["side_seats"];
			$parameters["grand_standing"] = $d["grand_standing"];
			$parameters["grand_seats"] = $d["grand_seats"];
			$parameters["vip"] = $d["vip"];
		}

		if (!$parameters["side_standing"] && !$parameters["side_seats"]
				&& !$parameters["grand_standing"] && !$parameters["grand_seats"] && !$parameters["vip"]) {
			return null;
		}

		$deltas = ['places_stands'=>(int)$parameters['side_standing'],'places_seats'=>(int)$parameters['side_seats'],
			'places_stands_grand'=>(int)$parameters['grand_standing'],'places_seats_grand'=>(int)$parameters['grand_seats'],'places_vip'=>(int)$parameters['vip']];
		if (min($deltas) < 0) StadiumCenterLayout::validateReduction($this->_db,$stadium,(string)$trib,$deltas);
		// max limit exceeded?
		$seatsSide = $stadium["places_stands"] + $stadium["places_seats"] + $parameters["side_standing"] + $parameters["side_seats"];
		if ($deltas["places_stands"] + $deltas["places_seats"] > 0 && $seatsSide > getConfig("stadium_max_side")) {
			throw new Exception(getMessage("stadium_extend_err_exceed_max_side",getConfig("stadium_max_side")));
		}

		$seatsGrand = $stadium["places_stands_grand"] + $stadium["places_seats_grand"] + $parameters["grand_standing"] + $parameters["grand_seats"];
		if ($deltas["places_stands_grand"] + $deltas["places_seats_grand"] > 0 && $seatsGrand > getConfig("stadium_max_grand")) {
			throw new Exception(getMessage("stadium_extend_err_exceed_max_grand",getConfig("stadium_max_grand")));
		}

		$seatsVip = $stadium["places_vip"] + $parameters["vip"];
		if ($deltas["places_vip"] > 0 && $seatsVip > getConfig("stadium_max_vip")) {
			throw new Exception(getMessage("stadium_extend_err_exceed_max_vip", getConfig("stadium_max_vip")));
		}

		$totalCapacity = $seatsSide + $seatsGrand + $seatsVip;
		$maxTotal = (int) getConfig("stadium_max_total");
		if (array_sum($deltas) > 0 && $maxTotal > 0 && $totalCapacity > $maxTotal) {
			throw new Exception(getMessage("stadium_extend_err_exceed_max_total", $maxTotal));
		}

		// is construction already on-going?
		if (StadiumsDataService::getCurrentConstructionOrderOfTeam($this->_websoccer, $this->_db, $teamId) != NULL) {
			throw new Exception(getMessage("stadium_extend_err_constructionongoing"));
		}

		if (class_exists('StadiumExpansionDataService') && StadiumExpansionDataService::getActiveProject($this->_db, $teamId)) {
			throw new Exception(getMessage("stadium_modular_err_block_classic"));
		}

		if (isset($parameters["validate-only"]) && $parameters["validate-only"]) {
			return "stadium";
		}
		SaveStadiumCenterController::requirePost();

		// builder got selected? Illegal builder ID can only happen due to a bug or user input manipulation.
		$builderId = $this->_websoccer->getRequestParameter("offerid");
		$offerKey = (int) $this->_websoccer->getRequestParameter("offer_key");
		$offers = StadiumsDataService::getBuilderOffersForExtension($this->_websoccer, $this->_db, $teamId,
				(int) $parameters["side_standing"],
				(int) $parameters["side_seats"],
				(int) $parameters["grand_standing"],
				(int) $parameters["grand_seats"],
				(int) $parameters["vip"],
				$offerKey,
				(string) $trib);
		if ($builderId == NULL || !isset($offers[$builderId])) {
			throw new Exception("Illegal offer ID.");
		}

		// can user afford it?
		$offer = $offers[$builderId];
		$totalCosts = $offer["totalCosts"];
		$costOverrun = StadiumsDataService::calculateConstructionCostOverrun($teamId, $offer);
		$connection = $this->_db->connection;
		$connection->begin_transaction();
		try {
		$r = $this->_db->querySelect('finanz_budget,stadion_id','verein','id=%d FOR UPDATE',[$teamId]);
		$team = $r->fetch_assoc();
		$r->free();
		if (!$team || (int)$team['stadion_id'] !== (int)$stadium['stadium_id']) throw new RuntimeException('Das Stadion wurde inzwischen geändert.');
		if (StadiumsDataService::getCurrentConstructionOrderOfTeam($this->_websoccer,$this->_db,$teamId)
			|| StadiumExpansionDataService::getActiveProject($this->_db,$teamId)) {
			throw new RuntimeException(getMessage('stadium_extend_err_constructionongoing'));
		}

		if ($team["finanz_budget"] < $totalCosts) {
			throw new Exception(getMessage("stadium_extend_err_too_expensive"));
		}
		if (min($deltas) < 0) {
			$fresh = StadiumsDataService::getStadiumByTeamId($this->_websoccer,$this->_db,$teamId);
			StadiumCenterLayout::validateReduction($this->_db,$fresh,(string)$trib,$deltas);
		}
		$blockName = trim((string)$this->_websoccer->getRequestParameter('center_block_name'));
		$blockId = (string)$this->_websoccer->getRequestParameter('center_block_target');
		if ($blockId !== '') {
			$layout = StadiumCenterLayout::decodeForView(StadiumCenterLayout::load($this->_db,(int)$team['stadion_id']));
			if (!in_array($blockId,array_column($layout['blocks'],'id'),true)) throw new RuntimeException('Der gewählte Stadionblock ist nicht mehr verfügbar.');
			if ($blockName !== '') throw new RuntimeException('Wähle einen vorhandenen Block oder vergib einen Namen für einen neuen Block.');
		} elseif ($blockName !== '') {
			$blockId = StadiumCenterLayout::reserveNewBlock($this->_db,(int)$team['stadion_id'],$blockName);
		}

		// try to debit premium fee
		if ($offer["builder_premiumfee"]) {
			PremiumDataService::debitAmount($this->_websoccer, $this->_db, $user->id, $offer["builder_premiumfee"], "extend-stadium");
		}

		// debit money
		BankAccountDataService::bookDebit($this->_websoccer, $this->_db, $teamId,
			$totalCosts,
			"stadium_extend_transaction_subject",
			$offer["builder_name"],['source_system'=>'stadium','reference_type'=>'stadium','reference_id'=>(int)$team['stadion_id']],true);

		// create construction order
		$tribuneCode = strlen((string) $trib) ? (string) $trib : 'opposite';
		$this->_db->queryInsert(array(
				"team_id" => $teamId,
				"center_block_id" => $blockId ?: null,
				"builder_id" => $builderId,
				"started" => getNowAsTimestamp(),
				"deadline" => $offer["deadline"],
				"original_deadline" => $offer["deadline"],
				"tribune_code" => $tribuneCode,
				"agreed_cost" => $totalCosts,
				"schedule_reliability" => $offer["schedule_reliability"],
				"cost_reliability" => $offer["cost_reliability"],
				"build_quality" => $offer["build_quality"],
				"specialization" => $offer["specialization"],
				"offer_key" => $offer["offer_key"],
				"cost_overrun" => $costOverrun,
				"cost_overrun_applied" => 0,
				"p_steh" => ($parameters["side_standing"]) ? $parameters["side_standing"] : 0,
				"p_sitz" => ($parameters["side_seats"]) ? $parameters["side_seats"] : 0,
				"p_haupt_steh" => ($parameters["grand_standing"]) ? $parameters["grand_standing"] : 0,
				"p_haupt_sitz" => ($parameters["grand_seats"]) ? $parameters["grand_seats"] : 0,
				"p_vip" => ($parameters["vip"]) ? $parameters["vip"] : 0
				),"stadium_construction");
		StadiumsDataService::markBuilderOfferDecision($this->_db, $teamId, $builderId, $offer['project_hash']);
		ActionLogDataService::createOrUpdateActionLog($this->_websoccer, $this->_db, $user->id, 'extend-stadium');
		$connection->commit();
		} catch (Throwable $error) {
			$connection->rollback();
			throw $error;
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("stadium_extend_success"),""));

		$seats = array_sum($deltas);
		if ($seats > 0) BadgesDataService::awardBadgeIfApplicable($this->_websoccer, $this->_db, $user->id, 'stadium_construction_by_x', $seats);

		return "stadium";
	}

}

?>
