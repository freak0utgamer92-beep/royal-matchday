<?php

/**
 * Ausstiegsklausel für Jugendspieler (analog TriggerReleaseClauseController / Profis).
 */
class YouthTriggerReleaseClauseController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('youth_enabled') || !getConfig('transferoffers_enabled')) {
			return null;
		}
		YouthTransfersDataService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		if (class_exists('SportCourtDataService') && SportCourtDataService::isManagerBanned($this->_db, (int) $user->id)) {
			throw new Exception(getMessage('sportcourt_err_manager_banned'));
		}
		$buyerTeamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($buyerTeamId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}

		$moneyKeys = array('contract_salary', 'contract_goal_bonus', 'contract_appearance_bonus', 'contract_assist_bonus', 'contract_title_bonus',
			'contract_clean_sheet_bonus', 'contract_release_clause');
		foreach ($moneyKeys as $k) {
			if (isset($parameters[$k])) {
				$parameters[$k] = StringUtil::digitsOnlyInt($parameters[$k]);
			}
		}

		$youthplayerId = (int) $parameters['id'];
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $youthplayerId);
		$sellerTeamId = (int) $player['team_id'];
		if ($sellerTeamId < 1 || $sellerTeamId === $buyerTeamId) {
			throw new Exception(getMessage('transfer_bid_on_own_player'));
		}

		// Financial order: release clause transfers are blocked for insolvent clubs (buyer + seller).
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, (int) $buyerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_finanzordnung_insolvency_active'));
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($this->_db, (int) $buyerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_ffp_transfer_blocked'));
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($this->_db, (int) $buyerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
		}

		if (isset($player['lending_owner_id']) && (int) $player['lending_owner_id'] > 0) {
			throw new Exception(getMessage('transfer_release_clause_err_borrowed'));
		}

		$mapped = YouthPlayersDataService::mapYouthToDirectOfferPlayerArray($player);
		$releaseClause = (int) $mapped['player_contract_release_clause'];
		if ($releaseClause < 1) {
			throw new Exception(getMessage('transfer_release_clause_err_not_defined'));
		}

		$buyerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $buyerTeamId);
		if (!$buyerTeam || (int) $buyerTeam['team_budget'] < $releaseClause) {
			throw new Exception(getMessage('transfer_bid_budget_too_less'));
		}

		$offeredSalary = isset($parameters['contract_salary']) ? (int) $parameters['contract_salary'] : (int) $mapped['player_contract_salary'];
		$offeredGoalBonus = isset($parameters['contract_goal_bonus']) ? (int) $parameters['contract_goal_bonus'] : (int) $mapped['player_contract_goalbonus'];
		$offeredAppearance = isset($parameters['contract_appearance_bonus']) ? (int) $parameters['contract_appearance_bonus'] : (int) $mapped['player_contract_appearance_bonus'];
		$offeredAssist = isset($parameters['contract_assist_bonus']) ? (int) $parameters['contract_assist_bonus'] : (int) $mapped['player_contract_assist_bonus'];
		$offeredTitle = isset($parameters['contract_title_bonus']) ? (int) $parameters['contract_title_bonus'] : (int) $mapped['player_contract_title_bonus'];
		$offeredCleanSheet = isset($parameters['contract_clean_sheet_bonus']) ? (int) $parameters['contract_clean_sheet_bonus'] : (int) $mapped['player_contract_clean_sheet_bonus'];
		$offeredReleaseClause = isset($parameters['contract_release_clause']) ? (int) $parameters['contract_release_clause'] : (int) $mapped['player_contract_release_clause'];
		$offeredMatches = isset($parameters['contract_matches']) ? (int) $parameters['contract_matches'] : (int) $mapped['player_contract_matches'];
		if ($offeredMatches < 1 || $offeredMatches > 6) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '6')));
		}

		$playerForValidate = array(
			'player_id' => (int) $mapped['player_id'],
			'contract_salary' => (int) $mapped['player_contract_salary'],
			'goal_bonus' => (int) $mapped['player_contract_goalbonus'],
			'appearance_bonus' => (int) $mapped['player_contract_appearance_bonus'],
			'assist_bonus' => (int) $mapped['player_contract_assist_bonus'],
			'title_bonus' => (int) $mapped['player_contract_title_bonus'],
			'clean_sheet_bonus' => (int) $mapped['player_contract_clean_sheet_bonus'],
			'release_clause' => (int) $mapped['player_contract_release_clause'],
			'contract_matches' => (int) $mapped['player_contract_matches'],
			'market_value' => (int) $mapped['player_marketvalue'],
		);

		$this->validateYouthReleaseClauseAcceptance($mapped, $playerForValidate, $offeredSalary, $offeredGoalBonus, $offeredMatches,
			$offeredAppearance, $offeredAssist, $offeredTitle, $offeredCleanSheet, $offeredReleaseClause);

		TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid($this->_websoccer, $this->_db, $this->_i18n, $buyerTeamId, $offeredSalary);

		$teamSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $buyerTeamId);
		if ($teamSize < getConfig('transfermarket_min_teamsize')) {
			throw new Exception(getMessage('sell_player_teamsize_too_small', $teamSize));
		}

		YouthTransfersDataService::executeYouthReleaseClause($this->_websoccer, $this->_db, $this->_i18n, $youthplayerId, $buyerTeamId, array(
			'contract_salary' => $offeredSalary,
			'contract_goal_bonus' => $offeredGoalBonus,
			'contract_appearance_bonus' => $offeredAppearance,
			'contract_assist_bonus' => $offeredAssist,
			'contract_title_bonus' => $offeredTitle,
			'contract_clean_sheet_bonus' => $offeredCleanSheet,
			'contract_release_clause' => $offeredReleaseClause,
			'contract_matches' => $offeredMatches,
		));

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('transfer_release_clause_success'), ''));
		return null;
	}

	private function validateYouthReleaseClauseAcceptance(array $mapped, array $player, $offeredSalary, $offeredGoalBonus, $offeredSeasons,
			$offeredAppearance, $offeredAssist, $offeredTitle, $offeredCleanSheet, $offeredReleaseClause) {
		$satisfaction = isset($mapped['player_strength_satisfaction']) ? (int) $mapped['player_strength_satisfaction'] : 50;
		$strength = isset($mapped['player_strength']) ? (int) $mapped['player_strength'] : 50;
		$demandSeed = (((int) $player['player_id'] * 37) + ($strength * 13)) % 11;
		$salaryFactor = 1.10 + ($demandSeed / 100);
		if ($satisfaction < 50) {
			$salaryFactor += 0.05;
		}
		$minSalary = (int) ceil(((int) $player['contract_salary']) * $salaryFactor);
		$baseSalary = (int) $player['contract_salary'];
		$goalFloor = (int) ceil($baseSalary * 0.006);
		$minGoalBonus = max((int) ceil(((int) $player['goal_bonus']) * (1.20 + (($demandSeed % 6) / 100))), $goalFloor);
		$minSeasons = max(1, min(6, (int) $player['contract_matches'] + (($satisfaction < 45) ? 1 : 0)));
		$minAppearance = max((int) $player['appearance_bonus'], (int) ceil($baseSalary * 0.008));
		$minAssist = max((int) $player['assist_bonus'], (int) ceil($baseSalary * 0.006));
		$minTitle = max((int) $player['title_bonus'], (int) ceil($baseSalary * 0.02));
		$minCleanSheet = max((int) $player['clean_sheet_bonus'], (int) ceil($baseSalary * 0.007));
		$marketValue = isset($player['market_value']) ? (int) $player['market_value'] : 0;
		$rcPlayer = array(
			'player_id' => (int) ($player['player_id'] ?? 0),
			'player_contract_release_clause' => (int) ($mapped['player_contract_release_clause'] ?? 0),
			'player_marketvalue' => $marketValue,
		);
		$minReleaseClause = DirectTransferOfferModel::negotiableReleaseClauseFloor($rcPlayer, $marketValue, $demandSeed, $satisfaction, $strength);

		if ((int) $offeredSalary < (int) floor($minSalary * 0.85)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_salary'));
		}
		if ((int) $offeredGoalBonus < (int) floor($minGoalBonus * 0.80)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_goalbonus'));
		}
		if ((int) $offeredSeasons < (int) floor($minSeasons * 0.85)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_matches'));
		}
		if ((int) $offeredAppearance < (int) floor($minAppearance * 0.80)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_appearance_bonus'));
		}
		if ((int) $offeredAssist < (int) floor($minAssist * 0.80)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_assist_bonus'));
		}
		if ((int) $offeredTitle < (int) floor($minTitle * 0.80)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_title_bonus'));
		}
		if ((int) $offeredCleanSheet < (int) floor($minCleanSheet * 0.80)) {
			throw new Exception(getMessage('transfer_release_clause_rejected_clean_sheet_bonus'));
		}
		if ((int) $offeredReleaseClause > 300000000) {
			throw new Exception(getMessage('transfer_release_clause_rejected_release_clause'));
		}
		$score = 0.0;
		$score += 0.48 * min(1.25, ((int) $offeredSalary) / max(1, $minSalary));
		$score += 0.12 * min(1.25, ((int) $offeredGoalBonus) / max(1, $minGoalBonus));
		$score += 0.08 * min(1.25, ((int) $offeredAppearance) / max(1, $minAppearance));
		$score += 0.07 * min(1.25, ((int) $offeredAssist) / max(1, $minAssist));
		$score += 0.08 * min(1.25, ((int) $offeredTitle) / max(1, $minTitle));
		$score += 0.07 * min(1.25, ((int) $offeredCleanSheet) / max(1, $minCleanSheet));
		if ($minReleaseClause > 0) {
			$score += 0.03 * min(1.25, ((int) $offeredReleaseClause) / max(1, max(1, $minReleaseClause)));
		} else {
			$score += 0.03 * 1.0;
		}
		$score += 0.07 * min(1.25, ((int) $offeredSeasons) / max(1, $minSeasons));
		$requiredScore = 0.93 + max(0, (55 - (int) $satisfaction)) / 500;
		if ($score < $requiredScore) {
			throw new Exception(getMessage('transfer_release_clause_contract_rejected'));
		}
	}
}
