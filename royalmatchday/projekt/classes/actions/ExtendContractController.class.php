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
define("MINIMUM_SATISFACTION_FOR_EXTENSION", 30);
define("SATISFACTION_DECREASE", 10);
define("SATISFACTION_INCREASE", 10);

class ExtendContractController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {

		$user = $this->_websoccer->getUser();

		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$financeClubId = (class_exists('ReserveTeamsDataService'))
			? ReserveTeamsDataService::getFinanceClubIdForUser($this->_db, $clubId)
			: $clubId;

		// Financial order: insolvent clubs are under compulsory administration.
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, $financeClubId)) {
			throw new Exception(getMessage('extend-contract_err_finanzordnung_insolvency_active'));
		}

		// check if it is own player (pro or linked reserve team)
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $parameters["id"]);
        PlayerProfilePolicyService::assertAction($this->_websoccer,$this->_db,$player,'extend_contract');
		$playerClubId = (int) ($player["team_id"] ?? 0);
		if (!class_exists('ReserveTeamsDataService') || !ReserveTeamsDataService::isClubInUserStructure($this->_db, $clubId, $playerClubId)) {
			throw new Exception("nice try");
		}

		// if player is not happy at club, he does not want to extend at all
		$satisfaction = $player["player_strength_satisfaction"];
		if ($satisfaction < MINIMUM_SATISFACTION_FOR_EXTENSION) {
			throw new Exception(getMessage("extend-contract_player_is_unhappy"));
		}

		// check if player is already on market
		if ($player["player_transfermarket"]) {
			throw new Exception(getMessage("sell_player_already_on_list"));
		}

		$averageSalary = $this->getAverageSalary($player["player_strength"]);
		$minDemands = $this->computeMinDemands($player, $averageSalary);
		$offered = array(
			"salary" => (int) $parameters["salary"],
			"goal_bonus" => (int) $parameters["goal_bonus"],
			"matches" => (int) $parameters["seasons"],
			"appearance_bonus" => isset($parameters["appearance_bonus"]) ? (int) $parameters["appearance_bonus"] : 0,
			"assist_bonus" => isset($parameters["assist_bonus"]) ? (int) $parameters["assist_bonus"] : 0,
			"title_bonus" => isset($parameters["title_bonus"]) ? (int) $parameters["title_bonus"] : 0,
			"clean_sheet_bonus" => isset($parameters["clean_sheet_bonus"]) ? (int) $parameters["clean_sheet_bonus"] : 0,
			"release_clause" => isset($parameters["release_clause"]) ? (int) $parameters["release_clause"] : 0,
		);

		// check if club can pay this salary
		TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid($this->_websoccer, $this->_db, $this->_i18n, $clubId, $parameters["salary"]);
		$rejectMessage = $this->evaluateOfferAgainstDemands($offered, $minDemands, (int) $player["player_strength_satisfaction"]);
		if ($rejectMessage !== "") {
			$this->decreaseSatisfaction($player["player_id"], $player["player_strength_satisfaction"]);
			if (class_exists('SocialFeedDataService')) {
				try {
					SocialFeedDataService::publishContractExtensionRejected(
						$this->_websoccer,
						$this->_db,
						(int) $clubId,
						(int) $player["player_id"],
						(string) getMessage($rejectMessage)
					);
				} catch (Exception $e) {
					// fail open
				}
			}
			throw new Exception(getMessage($rejectMessage));
		}

		$contract = ContractDomain::forPlayer(
			(int) $player['player_id'],
			(int) $clubId,
			(int) $parameters['seasons'],
			(int) $parameters['salary'],
			array(
				'goal' => (int) $offered['goal_bonus'],
				'appearance' => (int) $offered['appearance_bonus'],
				'assist' => (int) $offered['assist_bonus'],
				'title' => (int) $offered['title_bonus'],
				'clean_sheet' => (int) $offered['clean_sheet_bonus']
			)
		);

		$this->updatePlayer(
			$player["player_id"],
			$player["player_strength_satisfaction"],
			(int) $player["player_contract_salary"],
			$offered["salary"],
			$offered["goal_bonus"],
			$offered["matches"],
			$offered["appearance_bonus"],
			$offered["assist_bonus"],
			$offered["title_bonus"],
			$offered["clean_sheet_bonus"],
			$offered["release_clause"]
		);

		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::PLAYER_CONTRACT_EXTENDED_V1,
			'player',
			(int) $player['player_id'],
			'player-contract-extended:' . (int) $player['player_id'] . ':'
				. sha1(implode(':', array(
					(int) ($player['player_contract_matches'] ?? 0),
					(int) $parameters['seasons'],
					(int) $parameters['salary'],
					(int) $offered['goal_bonus'],
					(int) $offered['appearance_bonus'],
					(int) $offered['assist_bonus'],
					(int) $offered['title_bonus'],
					(int) $offered['clean_sheet_bonus'],
					(int) $offered['release_clause']
				))),
			array(
				'player_id' => (int) $player['player_id'],
				'club_id' => (int) $clubId,
				'user_id' => (int) $user->id,
				'seasons' => (int) $parameters['seasons'],
				'salary' => (int) $parameters['salary'],
				'total_fixed_contract_cost' => $contract->totalFixedCost(),
				'strength' => (int) ($player['player_strength'] ?? 0)
			)
		);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("extend-contract_success"),""));

		return null;
	}

	private function getAverageSalary($playerStrength) {
		$columns = "AVG(vertrag_gehalt) AS average_salary";
		$fromTable = "spieler";
		$whereCondition = "w_staerke >= %d AND w_staerke <= %d AND status = 1";

		$parameters = array($playerStrength - 10, $playerStrength + 10);

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$avg = $result->fetch_array();
		$result->free();

		if (isset($avg["average_salary"])) {
			return $avg["average_salary"];
		}

		return $playerStrength;
	}

	private function decreaseSatisfaction($playerId, $oldValue) {
		if ($oldValue <= SATISFACTION_DECREASE) {
			return;
		}

		$newValue = $oldValue - SATISFACTION_DECREASE;
		$columns["w_zufriedenheit"] = $newValue;
		$fromTable = "spieler";
		$whereCondition = "id = %d";
		$parameters = $playerId;

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
	}

	private function computeMinDemands($player, $averageSalary) {
		$satisfaction = isset($player["player_strength_satisfaction"]) ? (int) $player["player_strength_satisfaction"] : 50;
		$strength = isset($player["player_strength"]) ? (int) $player["player_strength"] : 50;
		$demandSeed = (($player["player_id"] * 37) + ($strength * 13)) % 11; // 0..10

		if ($player["player_contract_salary"] > $averageSalary) {
			$salaryFactor = 1.10 + ($demandSeed / 100);
		} else {
			$salaryFactor = (200 - $satisfaction) / 100;
		}
		$salaryFactor = max(1.1, $salaryFactor);
		$minSalary = (int) round($player["player_contract_salary"] * $salaryFactor);
		if ($averageSalary < ($player["player_contract_salary"] * 2)) {
			$minSalaryOfAverage = (int) round(0.9 * $averageSalary);
			$minSalary = max($minSalary, $minSalaryOfAverage);
		}

		$goalFactor = 1.20 + (($demandSeed % 6) / 100); // 1.20 - 1.25
		$baseSalary = (int) $player["player_contract_salary"];
		$goalFloor = ($player["player_position"] === "striker" || $player["player_position"] === "midfield") ? (int) ceil($baseSalary * 0.01) : (int) ceil($baseSalary * 0.004);
		$minGoal = max((int) ceil($player["player_contract_goalbonus"] * $goalFactor), $goalFloor);
		$minSeasons = max(1, min(6, (int) $player["player_contract_matches"] + (($satisfaction < 45) ? 1 : 0)));

		$bonusFactor = 1.00 + (($demandSeed % 4) / 100); // 1.00 - 1.03
		$marketValue = isset($player["player_marketvalue"]) ? (int) $player["player_marketvalue"] : 0;
		$minReleaseClause = DirectTransferOfferModel::negotiableReleaseClauseFloor($player, $marketValue, $demandSeed, $satisfaction, $strength);
		return array(
			"salary" => $minSalary,
			"goal_bonus" => $minGoal,
			"matches" => $minSeasons,
			"appearance_bonus" => max((int) ceil(((int) $player["player_contract_appearance_bonus"]) * $bonusFactor), (int) ceil($baseSalary * 0.008)),
			"assist_bonus" => max((int) ceil(((int) $player["player_contract_assist_bonus"]) * $bonusFactor), (int) ceil($baseSalary * 0.006)),
			"title_bonus" => max((int) ceil(((int) $player["player_contract_title_bonus"]) * $bonusFactor), (int) ceil($baseSalary * 0.02)),
			"clean_sheet_bonus" => max((int) ceil(((int) $player["player_contract_clean_sheet_bonus"]) * $bonusFactor), (int) ceil($baseSalary * 0.007)),
			"release_clause" => $minReleaseClause
		);
	}

	private function evaluateOfferAgainstDemands($offered, $demands, $satisfaction) {
		if ($offered["matches"] < 1 || $offered["matches"] > 6) {
			return "extend-contract_matches_too_low";
		}
		if ($offered["salary"] < (int) floor($demands["salary"] * 0.90)) {
			return "extend-contract_salary_too_low";
		}
		if ($offered["goal_bonus"] < (int) floor($demands["goal_bonus"] * 0.85)) {
			return "extend-contract_goalbonus_too_low";
		}
		if ($offered["appearance_bonus"] < (int) floor($demands["appearance_bonus"] * 0.80)) {
			return "extend-contract_appearance_bonus_too_low";
		}
		if ($offered["assist_bonus"] < (int) floor($demands["assist_bonus"] * 0.80)) {
			return "extend-contract_assist_bonus_too_low";
		}
		if ($offered["title_bonus"] < (int) floor($demands["title_bonus"] * 0.80)) {
			return "extend-contract_title_bonus_too_low";
		}
		if ($offered["clean_sheet_bonus"] < (int) floor($demands["clean_sheet_bonus"] * 0.80)) {
			return "extend-contract_clean_sheet_bonus_too_low";
		}
		if ($offered["release_clause"] > 300000000) {
			return "extend-contract_release_clause_too_low";
		}
		if ($offered["matches"] < (int) floor($demands["matches"] * 0.90)) {
			return "extend-contract_matches_too_low";
		}

		$weights = array("salary" => 0.48, "goal_bonus" => 0.12, "appearance_bonus" => 0.08, "assist_bonus" => 0.07, "title_bonus" => 0.08, "clean_sheet_bonus" => 0.07, "release_clause" => 0.03, "matches" => 0.07);
		$score = 0.0;
		foreach ($weights as $key => $weight) {
			$dem = (int) $demands[$key];
			if ($key === "release_clause" && $dem < 1) {
				$score += $weight * 1.0;
				continue;
			}
			$target = max(1, $dem);
			$ratio = min(1.25, ((int) $offered[$key]) / $target);
			$score += $weight * $ratio;
		}
		$requiredScore = 0.93 + max(0, (55 - (int) $satisfaction)) / 500; // 0.93 .. 1.04
		if ($score < $requiredScore) {
			return "extend-contract_offer_overall_too_low";
		}
		return "";
	}

	public function updatePlayer($playerId, $oldSatisfaction, $oldSalary, $newSalary, $newGoalBonus, $newSeasons, $newAppearanceBonus, $newAssistBonus, $newTitleBonus, $newCleanSheetBonus, $newReleaseClause) {
		$satisfaction = min(100, $oldSatisfaction + SATISFACTION_INCREASE);

		$columns["w_zufriedenheit"] = $satisfaction;
		$columns["vertrag_gehalt"] = $newSalary;
		$columns["vertrag_torpraemie"] = $newGoalBonus;
		$columns["vertrag_spiele"] = $newSeasons;
        if (RmdCalendarContractService::installed($this->_db)) $columns['rmd_contract_until']=null;
		$columns["vertrag_einsatzpraemie"] = max(0, (int) $newAppearanceBonus);
		$columns["vertrag_vorlagenpraemie"] = max(0, (int) $newAssistBonus);
		$columns["vertrag_titelpraemie"] = max(0, (int) $newTitleBonus);
		$columns["vertrag_zu_null_praemie"] = max(0, (int) $newCleanSheetBonus);
		$columns["vertrag_ausstiegsklausel"] = max(0, (int) $newReleaseClause);

		$fromTable = "spieler";
		$whereCondition = "id = %d";
		$parameters = $playerId;

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);

		if (class_exists('PlayerConfidenceService')) {
			PlayerConfidenceService::ensureSchema($this->_db);
			$oldSal = (int) $oldSalary;
			$newSal = (int) $newSalary;
			$g = max(1, (int) getConfig('sim_confidence_evt_contract_games'));
			if ($newSal > $oldSal) {
				PlayerConfidenceService::addEffect($this->_db, (int) $playerId, 'contract_up',
					(int) getConfig('sim_confidence_evt_contract_up'), $g, FALSE);
			} elseif ($newSal < $oldSal) {
				PlayerConfidenceService::addEffect($this->_db, (int) $playerId, 'contract_down',
					(int) getConfig('sim_confidence_evt_contract_down'), $g, FALSE);
			}
		}
	}

}

?>
