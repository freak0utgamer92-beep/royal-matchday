<?php

/**
 * Allows a manager to trigger and pay an active release clause immediately.
 */
class TriggerReleaseClauseController implements IActionController {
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
		if (class_exists('SportCourtDataService') && SportCourtDataService::isManagerBanned($this->_db, (int) $user->id)) {
			throw new Exception(getMessage('sportcourt_err_manager_banned'));
		}
		$buyerTeamId = $user->getClubId($this->_websoccer, $this->_db);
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

		$playerId = (int) $parameters['id'];
		$columns = array(
			'P.id' => 'player_id',
			'P.vorname' => 'first_name',
			'P.nachname' => 'last_name',
			'P.kunstname' => 'pseudonym',
			'P.verein_id' => 'seller_team_id',
			'P.transfermarkt' => 'on_transfermarket',
			'P.transfer_start' => 'transfer_start',
			'P.transfer_ende' => 'transfer_end',
			'P.vertrag_gehalt' => 'contract_salary',
			'P.vertrag_ausstiegsklausel' => 'release_clause',
			'P.vertrag_torpraemie' => 'goal_bonus',
			'P.vertrag_spiele' => 'contract_matches',
			'P.vertrag_einsatzpraemie' => 'appearance_bonus',
			'P.vertrag_vorlagenpraemie' => 'assist_bonus',
			'P.vertrag_titelpraemie' => 'title_bonus',
			'P.vertrag_zu_null_praemie' => 'clean_sheet_bonus',
			'P.marktwert' => 'market_value',
			'P.lending_owner_id' => 'lending_owner_id',
			'C.user_id' => 'seller_user_id',
			'C.name' => 'seller_team_name',
		);
		$fromTable = 'spieler AS P LEFT JOIN verein AS C ON C.id = P.verein_id LEFT JOIN liga AS L ON L.id = C.liga_id';
		$result = $this->_db->querySelect($columns, $fromTable, "P.id = %d AND P.status = 1 AND (P.verein_id IS NULL OR P.verein_id = 0 OR COALESCE(L.visibility_mode,'active') = 'active')", $playerId, 1);
		$player = $result->fetch_array();
		$result->free();
		if (!$player) {
			throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		}

		// Financial order: transfers and contract negotiations are blocked for insolvent clubs.
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, (int) $buyerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_finanzordnung_insolvency_active'));
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($this->_db, (int) $buyerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_ffp_transfer_blocked'));
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($this->_db, (int) $buyerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
		}

		if ((int) $player['seller_team_id'] < 1 || (int) $player['seller_team_id'] === (int) $buyerTeamId) {
			throw new Exception(getMessage('transfer_bid_on_own_player'));
		}
		if ((int) $player['lending_owner_id'] > 0) {
			throw new Exception(getMessage('transfer_release_clause_err_borrowed'));
		}

		$releaseClause = (int) $player['release_clause'];
		if ($releaseClause < 1) {
			throw new Exception(getMessage('transfer_release_clause_err_not_defined'));
		}

		$buyerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $buyerTeamId);
		if (!$buyerTeam || (int) $buyerTeam['team_budget'] < $releaseClause) {
			throw new Exception(getMessage('transfer_bid_budget_too_less'));
		}
		$offeredSalary = isset($parameters["contract_salary"]) ? (int) $parameters["contract_salary"] : (int) $player["contract_salary"];
		$offeredGoalBonus = isset($parameters["contract_goal_bonus"]) ? (int) $parameters["contract_goal_bonus"] : (int) $player["goal_bonus"];
		$offeredAppearance = isset($parameters["contract_appearance_bonus"]) ? (int) $parameters["contract_appearance_bonus"] : (int) $player["appearance_bonus"];
		$offeredAssist = isset($parameters["contract_assist_bonus"]) ? (int) $parameters["contract_assist_bonus"] : (int) $player["assist_bonus"];
		$offeredTitle = isset($parameters["contract_title_bonus"]) ? (int) $parameters["contract_title_bonus"] : (int) $player["title_bonus"];
		$offeredCleanSheet = isset($parameters["contract_clean_sheet_bonus"]) ? (int) $parameters["contract_clean_sheet_bonus"] : (int) $player["clean_sheet_bonus"];
		$offeredReleaseClause = isset($parameters["contract_release_clause"]) ? (int) $parameters["contract_release_clause"] : (int) $player["release_clause"];
		$offeredMatches = isset($parameters["contract_matches"]) ? (int) $parameters["contract_matches"] : (int) $player["contract_matches"];
		if ($offeredMatches < 1 || $offeredMatches > 6) {
			throw new Exception(getMessage("validationerror_number_between", array("1", "6")));
		}

		$this->validatePlayerAcceptance($player, $offeredSalary, $offeredGoalBonus, $offeredMatches,
			$offeredAppearance, $offeredAssist, $offeredTitle, $offeredCleanSheet, $offeredReleaseClause);
		TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid($this->_websoccer, $this->_db, $this->_i18n, $buyerTeamId, $offeredSalary);

		$completionEventId = 0;
		$completionPayload = array();
		TransferCompletionService::begin($this->_db);
		try {
		// Existing resale clause of prior contract may trigger now.
		AdvancedTransferDataService::applyResaleBonusIfAny($this->_websoccer, $this->_db, $playerId, $releaseClause, (int) $player['seller_team_id']);

		BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $buyerTeamId, $releaseClause,
			'transfer_transaction_subject_fee', $player['seller_team_name'], $playerId);
		BankAccountDataService::creditAmount($this->_websoccer, $this->_db, (int) $player['seller_team_id'], $releaseClause,
			'transfer_transaction_subject_fee', $buyerTeam['team_name'], $playerId);
		$youthSolidarityAmount = YouthSolidarityDataService::applyFirstTransferCompensation($this->_websoccer, $this->_db, $playerId, (int) $player['seller_team_id'], $releaseClause);
		if (class_exists('FanclubReactionsService')) {
			FanclubReactionsService::triggerStarSale($this->_websoccer, $this->_db, (int) $player['seller_team_id'], (int) $playerId, (int) $releaseClause);
		}

		$this->_db->queryUpdate(
			array(
				'verein_id' => $buyerTeamId,
				'transfermarkt' => 0,
				'transfer_start' => 0,
				'transfer_ende' => 0,
				'transfer_mindestgebot' => 0,
				'lending_owner_id' => '',
				'lending_matches' => 0,
				'lending_fee' => 0,
				'vertrag_gehalt' => $offeredSalary,
				'vertrag_torpraemie' => $offeredGoalBonus,
				'vertrag_spiele' => $offeredMatches,
				'vertrag_einsatzpraemie' => $offeredAppearance,
				'vertrag_vorlagenpraemie' => $offeredAssist,
				'vertrag_titelpraemie' => $offeredTitle,
				'vertrag_zu_null_praemie' => $offeredCleanSheet,
				'vertrag_ausstiegsklausel' => $offeredReleaseClause,
			),
			'spieler',
			'id = %d',
			$playerId
		);

		// Refresh active clause records for the player's new contract.
		AdvancedTransferDataService::storeClausesForNewContract($this->_websoccer, $this->_db, $playerId, (int) $player['seller_team_id'], array(
			'release_clause' => $offeredReleaseClause,
			'resale_bonus_pct' => 0,
			'performance_metric' => '',
			'performance_target' => 0,
			'performance_bonus_amount' => 0,
		));

		$this->_db->queryDelete('transfer_angebot', 'spieler_id = %d', $playerId);

		$logColumns = array(
			'spieler_id' => $playerId,
			'seller_user_id' => (int) $player['seller_user_id'],
			'seller_club_id' => (int) $player['seller_team_id'],
			'buyer_user_id' => (int) $user->id,
			'buyer_club_id' => $buyerTeamId,
			'datum' => getNowAsTimestamp(),
			'directtransfer_amount' => $releaseClause,
			'transfer_youth_solidarity_amount' => (int) $youthSolidarityAmount,
		);
		$this->_db->queryInsert($logColumns, 'transfer');
		$transferId = (int) $this->_db->getLastInsertedId();

		$playerName = strlen($player['pseudonym']) ? $player['pseudonym'] : $player['first_name'] . ' ' . $player['last_name'];
		$completionPayload = array(
			'transfer_id' => $transferId,
			'player_id' => $playerId,
			'player_name' => $playerName,
			'seller_user_id' => (int) $player['seller_user_id'],
			'seller_club_id' => (int) $player['seller_team_id'],
			'buyer_user_id' => (int) $user->id,
			'buyer_club_id' => (int) $buyerTeamId,
			'amount' => $releaseClause,
			'is_loan' => false,
			'source' => 'release_clause',
			'source_id' => $playerId,
			'seller_team_name' => (string) $player['seller_team_name'],
			'buyer_team_name' => (string) (isset($buyerTeam['team_name']) ? $buyerTeam['team_name'] : ''),
			'publish_news' => true,
			'award_users' => true,
			'mark_social_accepted' => false,
			'publish_external_forum' => true,
			'contract_release_clause' => $offeredReleaseClause
		);
		$completionEventId = TransferCompletionService::storeRequired($this->_db, $completionPayload);
		TransferCompletionService::commit($this->_db);
		} catch (Throwable $e) {
			TransferCompletionService::rollback($this->_db);
			throw $e;
		}
		TransferCompletionService::dispatchAfterCommit($this->_websoccer, $this->_db, $completionEventId, $completionPayload);
		NotificationsDataService::createNotification($this->_websoccer, $this->_db, (int) $user->id,
			'transfer_bid_notification_transfered', array('player' => $playerName), 'transfermarket', 'player', 'id=' . $playerId);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('transfer_release_clause_success'), ''));
		return null;
	}

	private function validatePlayerAcceptance(array $player, $offeredSalary, $offeredGoalBonus, $offeredSeasons, $offeredAppearance, $offeredAssist, $offeredTitle, $offeredCleanSheet, $offeredReleaseClause) {
		$satisfaction = 50;
		$strength = 50;
		$playerData = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, (int) $player["player_id"]);
		if (isset($playerData["player_strength_satisfaction"])) {
			$satisfaction = (int) $playerData["player_strength_satisfaction"];
		}
		if (isset($playerData["player_strength"])) {
			$strength = (int) $playerData["player_strength"];
		}
		$demandSeed = (((int) $player["player_id"] * 37) + ($strength * 13)) % 11;
		$salaryFactor = 1.10 + ($demandSeed / 100);
		if ($satisfaction < 50) {
			$salaryFactor += 0.05;
		}
		$minSalary = (int) ceil(((int) $player["contract_salary"]) * $salaryFactor);
		$baseSalary = (int) $player["contract_salary"];
		$goalFloor = (int) ceil($baseSalary * 0.006);
		$minGoalBonus = max((int) ceil(((int) $player["goal_bonus"]) * (1.20 + (($demandSeed % 6) / 100))), $goalFloor);
		$minSeasons = max(1, min(6, (int) $player["contract_matches"] + (($satisfaction < 45) ? 1 : 0)));
		$minAppearance = max((int) $player["appearance_bonus"], (int) ceil($baseSalary * 0.008));
		$minAssist = max((int) $player["assist_bonus"], (int) ceil($baseSalary * 0.006));
		$minTitle = max((int) $player["title_bonus"], (int) ceil($baseSalary * 0.02));
		$minCleanSheet = max((int) $player["clean_sheet_bonus"], (int) ceil($baseSalary * 0.007));
		$marketValue = isset($player["market_value"]) ? (int) $player["market_value"] : 0;
		$mappedRc = array(
			"player_id" => (int) $player["player_id"],
			"player_contract_release_clause" => (int) $player["release_clause"],
			"player_marketvalue" => $marketValue,
		);
		$minReleaseClause = DirectTransferOfferModel::negotiableReleaseClauseFloor($mappedRc, $marketValue, $demandSeed, $satisfaction, $strength);

		if ((int) $offeredSalary < (int) floor($minSalary * 0.85)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_salary"));
		}
		if ((int) $offeredGoalBonus < (int) floor($minGoalBonus * 0.80)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_goalbonus"));
		}
		if ((int) $offeredSeasons < (int) floor($minSeasons * 0.85)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_matches"));
		}
		if ((int) $offeredAppearance < (int) floor($minAppearance * 0.80)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_appearance_bonus"));
		}
		if ((int) $offeredAssist < (int) floor($minAssist * 0.80)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_assist_bonus"));
		}
		if ((int) $offeredTitle < (int) floor($minTitle * 0.80)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_title_bonus"));
		}
		if ((int) $offeredCleanSheet < (int) floor($minCleanSheet * 0.80)) {
			throw new Exception(getMessage("transfer_release_clause_rejected_clean_sheet_bonus"));
		}
		if ((int) $offeredReleaseClause > 300000000) {
			throw new Exception(getMessage("transfer_release_clause_rejected_release_clause"));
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
			throw new Exception(getMessage("transfer_release_clause_contract_rejected"));
		}
	}
}

?>
