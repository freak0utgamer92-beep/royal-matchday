<?php

/**
 * Executes buy option for an active loan contract.
 */
class LoanBuyOptionController implements IActionController {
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
		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$loanId = (int) $parameters['id'];
		$result = $this->_db->querySelect('*', 'player_loan_contract', 'id = %d AND status = \'active\'', $loanId, 1);
		$loan = $result->fetch_array();
		$result->free();
		if (!$loan) {
			throw new Exception(getMessage('loan_buy_option_err_not_found'));
		}
		if ((int) $loan['borrower_team_id'] !== (int) $clubId) {
			throw new Exception(getMessage('loan_buy_option_err_not_allowed'));
		}
		$price = (int) $loan['buy_option_price'];
		if ($price <= 0) {
			throw new Exception(getMessage('loan_buy_option_err_not_available'));
		}
		$totalMatches = max(1, (int) (isset($loan['match_count_total']) ? $loan['match_count_total'] : 0));
		$playedMatches = (int) (isset($loan['match_count_played']) ? $loan['match_count_played'] : 0);
		if (($playedMatches * 100) < (50 * $totalMatches)) {
			throw new Exception(getMessage('loan_buy_option_err_not_enough_playtime'));
		}

		$borrowerTeamId = (int) $loan['borrower_team_id'];
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, $borrowerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_finanzordnung_insolvency_active'));
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($this->_db, $borrowerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_ffp_transfer_blocked'));
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($this->_db, $borrowerTeamId)) {
			throw new Exception(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
		}

		$borrowerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $borrowerTeamId);
		$lenderTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $loan['lender_team_id']);
		$installmentSeasons = isset($loan['buy_option_installment_seasons']) ? max(1, min(5, (int) $loan['buy_option_installment_seasons'])) : 1;
		if ((int) ($borrowerTeam['team_budget'] ?? 0) < AdvancedTransferDataService::firstInstallmentAmount($price, $installmentSeasons)) {
			throw new Exception(getMessage('loan_buy_option_err_budget_not_enough'));
		}
		$completionEventId = 0;
		if ($installmentSeasons > 1) {
			AdvancedTransferDataService::prepareInstallmentSchema($this->_db);
		}
		TransferCompletionService::begin($this->_db);
		try {
		$result = $this->_db->querySelect('id', 'player_loan_contract', "id=%d AND status='active' FOR UPDATE", $loanId);
		$stillActive = $result->fetch_assoc();
		$result->free();
		if (!$stillActive) {
			throw new BusinessRuleException('Diese Kaufoption wurde bereits bearbeitet.');
		}
		$result = $this->_db->querySelect('finanz_budget', 'verein', 'id=%d FOR UPDATE', $borrowerTeamId);
		$budget = $result->fetch_assoc();
		$result->free();
		if ((int) ($budget['finanz_budget'] ?? 0) < AdvancedTransferDataService::firstInstallmentAmount($price, $installmentSeasons)) {
			throw new BusinessRuleException(getMessage('loan_buy_option_err_budget_not_enough'));
		}

		if ($installmentSeasons > 1) {
			AdvancedTransferDataService::createInstallmentPlan($this->_websoccer, $this->_db, (int) $loan['player_id'], (int) $loan['lender_team_id'],
				(int) $loan['borrower_team_id'], $price, $installmentSeasons, true);
		} else {
			BankAccountDataService::debitAmount($this->_websoccer, $this->_db, (int) $loan['borrower_team_id'], $price,
				'transfer_transaction_subject_fee', isset($lenderTeam['team_name']) ? $lenderTeam['team_name'] : getConfig('projectname'), (int) $loan['player_id']);
			BankAccountDataService::creditAmount($this->_websoccer, $this->_db, (int) $loan['lender_team_id'], $price,
				'transfer_transaction_subject_fee', isset($borrowerTeam['team_name']) ? $borrowerTeam['team_name'] : getConfig('projectname'), (int) $loan['player_id']);
		}
		AdvancedTransferDataService::applyResaleBonusIfAny($this->_websoccer,$this->_db,(int) $loan['player_id'],$price,(int) $loan['lender_team_id']);
		AdvancedTransferDataService::applyLoanPurchaseContract($this->_websoccer,$this->_db,$loan);
		$youthSolidarityAmount = YouthSolidarityDataService::applyFirstTransferCompensation($this->_websoccer, $this->_db, (int) $loan['player_id'], (int) $loan['lender_team_id'], $price);
		if (class_exists('FanclubReactionsService')) {
			FanclubReactionsService::triggerStarSale($this->_websoccer, $this->_db, (int) $loan['lender_team_id'], (int) $loan['player_id'], (int) $price);
		}
		$completionEvent = null;
		if (class_exists('AdvancedTransferDataService')) {
			$completionEvent = AdvancedTransferDataService::logPermanentTransferAfterLoanPurchase($this->_websoccer, $this->_db,
				(int) $loan['player_id'], (int) $loan['lender_team_id'], (int) $loan['borrower_team_id'], $price, $installmentSeasons, (int) $youthSolidarityAmount);
		}

		$this->_db->queryUpdate(
			array(
				'verein_id' => (string) $loan['borrower_team_id'],
				'lending_owner_id' => '',
				'lending_matches' => '0',
				'lending_fee' => '0',
			),
			'spieler',
			'id = %d',
			$loan['player_id']
		);
		$this->_db->queryUpdate(
			array(
				'status' => 'completed_buy_option',
				'resolved_ts' => (string) getNowAsTimestamp(),
			),
			'player_loan_contract',
			'id = %d',
			$loanId
		);
		if (is_array($completionEvent)) {
			$completionEventId = TransferCompletionService::storeRequired($this->_db, $completionEvent);
		} else {
			throw new RuntimeException('Permanent loan purchase did not create a transfer completion payload.');
		}
		TransferCompletionService::commit($this->_db);
		} catch (Throwable $e) {
			TransferCompletionService::rollback($this->_db);
			throw $e;
		}
		TransferCompletionService::dispatchAfterCommit($this->_websoccer, $this->_db, $completionEventId, $completionEvent);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('loan_buy_option_success'), ''));
		return 'myteam';
	}
}

?>
