<?php

/**
 * Monitors advanced transfer clauses and loan contract endings.
 */
class AdvancedTransferMonitoringJob extends AbstractJob {

	function execute() {
		$this->repairPrematureLoanReturns();
		$this->processPerformanceBonuses();
		$this->processLoans();
	}

	/**
	 * end_ts=0 means that a loan is waiting for the completed league seasons.
	 * A returned contract with that value can only have been ended by the former
	 * calendar-based monitor and must be restored before normal monitoring runs.
	 */
	private function repairPrematureLoanReturns() {
		$result = $this->_db->querySelect('*', 'player_loan_contract', "status = 'returned' AND end_ts = 0");
		while ($loan = $result->fetch_array()) {
			$playerId = (int) $loan['player_id'];
			$lenderId = (int) $loan['lender_team_id'];
			$borrowerId = (int) $loan['borrower_team_id'];
			$playerResult = $this->_db->querySelect('verein_id', 'spieler', 'id = %d', $playerId, 1);
			$player = $playerResult->fetch_array();
			$playerResult->free();
			// Never overwrite a player who has since legitimately moved elsewhere.
			if (!$player || (int) $player['verein_id'] !== $lenderId || $lenderId < 1 || $borrowerId < 1) continue;
			$remaining = max(1, (int) ($loan['loan_seasons_remaining'] ?? $loan['loan_seasons'] ?? 1));
			$this->_db->queryUpdate(array(
				'verein_id' => (string) $borrowerId,
				'lending_owner_id' => (string) $lenderId,
				'lending_matches' => (string) $remaining
			), 'spieler', 'id = %d', $playerId);
			$this->_db->queryUpdate(array('status' => 'active', 'resolved_ts' => '0'), 'player_loan_contract', 'id = %d', (int) $loan['id']);
		}
		$result->free();
	}

	private function processPerformanceBonuses() {
		$result = $this->_db->querySelect('C.id', 'transfer_player_clause C INNER JOIN spieler P ON P.id=C.player_id',
			"C.status='active' AND C.clause_type='performance' AND C.triggered='0' AND
			CASE C.metric WHEN 'goals' THEN P.st_tore WHEN 'assists' THEN P.st_assists WHEN 'matches' THEN P.st_spiele END >= C.target_value ORDER BY C.id");
		foreach ($result as $row) {
			FinanceSeasonSettlementService::settlePerformanceClause($this->_websoccer, $this->_db, (int) $row['id']);
		}
		$result->free();
	}


	private function processLoans() {
		$now = getNowAsTimestamp();
		$result = $this->_db->querySelect('*', 'player_loan_contract',
			'status = \'active\' AND end_ts > 0 AND end_ts <= %d', $now);
		while ($loan = $result->fetch_array()) {
			$playerId = (int) $loan['player_id'];
			$this->processLoanMinimumPlayRule($loan);
			if ((string) $loan['buy_obligation'] === '1' && (int) $loan['buy_obligation_price'] > 0) {
				$lenderTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $loan['lender_team_id']);
				$borrowerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $loan['borrower_team_id']);
				$obligationInstallments = isset($loan['buy_obligation_installment_seasons']) ? max(1, min(5, (int) $loan['buy_obligation_installment_seasons'])) : 1;
				$completionEventId = 0;
				AdvancedTransferDataService::prepareInstallmentSchema($this->_db);
				TransferCompletionService::begin($this->_db);
				try {
					$locked = $this->_db->querySelect('*', 'player_loan_contract',
						"id=%d AND status='active' AND end_ts > 0 AND end_ts <= %d FOR UPDATE", [(int) $loan['id'],$now]);
					$activeLoan = $locked->fetch_assoc();
					$locked->free();
					if (!$activeLoan) {
						TransferCompletionService::rollback($this->_db);
						continue;
					}
					$loan = $activeLoan;

				if ($obligationInstallments > 1) {
					AdvancedTransferDataService::createInstallmentPlan($this->_websoccer, $this->_db, (int) $loan['player_id'], (int) $loan['lender_team_id'],
						(int) $loan['borrower_team_id'], (int) $loan['buy_obligation_price'], $obligationInstallments, true);
				} else {
					BankAccountDataService::debitAmount($this->_websoccer, $this->_db, (int) $loan['borrower_team_id'],
						(int) $loan['buy_obligation_price'], 'transfer_transaction_subject_fee',
						isset($lenderTeam['team_name']) ? $lenderTeam['team_name'] : getConfig('projectname'),
						$playerId, 0, true);
					BankAccountDataService::creditAmount($this->_websoccer, $this->_db, (int) $loan['lender_team_id'],
						(int) $loan['buy_obligation_price'], 'transfer_transaction_subject_fee',
						isset($borrowerTeam['team_name']) ? $borrowerTeam['team_name'] : getConfig('projectname'),
						$playerId, 0, true);
				}
				AdvancedTransferDataService::applyResaleBonusIfAny($this->_websoccer, $this->_db,
						$playerId, (int) $loan['buy_obligation_price'], (int) $loan['lender_team_id']);
					AdvancedTransferDataService::applyLoanPurchaseContract($this->_websoccer, $this->_db, $loan);
					$youthSolidarityAmount = YouthSolidarityDataService::applyFirstTransferCompensation(
					$this->_websoccer,
					$this->_db,
					$playerId,
					(int) $loan['lender_team_id'],
					(int) $loan['buy_obligation_price']
				);
				if (class_exists('FanclubReactionsService')) {
					FanclubReactionsService::triggerStarSale($this->_websoccer, $this->_db, (int) $loan['lender_team_id'], (int) $playerId, (int) $loan['buy_obligation_price']);
				}
				$completionEvent = null;
				if (class_exists('AdvancedTransferDataService')) {
					$completionEvent = AdvancedTransferDataService::logPermanentTransferAfterLoanPurchase($this->_websoccer, $this->_db,
						$playerId, (int) $loan['lender_team_id'], (int) $loan['borrower_team_id'], (int) $loan['buy_obligation_price'], $obligationInstallments, (int) $youthSolidarityAmount);
				}
				$this->_db->queryUpdate(
					array(
						'lending_owner_id' => '',
						'lending_fee' => '0',
						'lending_matches' => '0',
						'verein_id' => (string) $loan['borrower_team_id']
					),
					'spieler',
					'id = %d',
					$playerId
				);
				$this->_db->queryUpdate(
					array('status' => 'completed_buy_obligation', 'resolved_ts' => (string) $now),
					'player_loan_contract',
					'id = %d',
					$loan['id']
				);
				if (is_array($completionEvent)) {
					$completionEventId = TransferCompletionService::storeRequired($this->_db, $completionEvent);
				} else {
					throw new RuntimeException('Loan obligation did not create a transfer completion payload.');
				}
				TransferCompletionService::commit($this->_db);
				} catch (Throwable $e) {
					TransferCompletionService::rollback($this->_db);
					throw $e;
				}
				TransferCompletionService::dispatchAfterCommit($this->_websoccer, $this->_db, $completionEventId, $completionEvent);
			} else {
				// end of loan without purchase: return to lender
				$this->_db->queryUpdate(
					array('verein_id' => (string) $loan['lender_team_id'], 'lending_owner_id' => '', 'lending_fee' => '0', 'lending_matches' => '0'),
					'spieler',
					'id = %d',
					$playerId
				);
				$this->_db->queryUpdate(
					array('status' => 'returned', 'resolved_ts' => (string) $now),
					'player_loan_contract',
					'id = %d',
					$loan['id']
				);
			}
		}
		$result->free();
	}

	private function processLoanMinimumPlayRule($loan) {
		$minPlayPct = isset($loan['min_play_pct']) ? (int) $loan['min_play_pct'] : 0;
		$alreadyProcessed = isset($loan['fee_refund_processed']) && (string) $loan['fee_refund_processed'] === '1';
		if ($minPlayPct <= 0 || $alreadyProcessed) {
			return;
		}
		$total = max(1, (int) $loan['match_count_total']);
		$played = (int) $loan['match_count_played'];
		$actualPct = ($played * 100.0) / $total;
		if ($actualPct + 0.0001 >= $minPlayPct) {
			$this->_db->queryUpdate(array('fee_refund_processed' => '1'), 'player_loan_contract', 'id = %d', $loan['id']);
			return;
		}

		$refundAmount = ((int) $loan['loan_fee'] > 0) ? (int) $loan['loan_fee'] : 500000;
		$lenderTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $loan['lender_team_id']);
		$borrowerTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $loan['borrower_team_id']);
		BankAccountDataService::debitAmount($this->_websoccer, $this->_db, (int) $loan['lender_team_id'],
			$refundAmount, 'transfer_loan_minplay_penalty_subject',
			isset($borrowerTeam['team_name']) ? $borrowerTeam['team_name'] : getConfig('projectname'),
			(int) $loan['player_id']);
		BankAccountDataService::creditAmount($this->_websoccer, $this->_db, (int) $loan['borrower_team_id'],
			$refundAmount, 'transfer_loan_minplay_penalty_subject',
			isset($lenderTeam['team_name']) ? $lenderTeam['team_name'] : getConfig('projectname'),
			(int) $loan['player_id']);
		$this->_db->queryUpdate(array('fee_refund_processed' => '1'), 'player_loan_contract', 'id = %d', $loan['id']);
	}
}

?>
