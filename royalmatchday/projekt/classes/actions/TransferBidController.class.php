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
 * Submits a new bid on the transfer market.
 */
class TransferBidController implements IActionController {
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
		// check if feature is enabled
		if (!getConfig('transfermarket_enabled')) {
			return;
		}

		$user = $this->_websoccer->getUser();
		if (class_exists('SportCourtDataService') && SportCourtDataService::isManagerBanned($this->_db, (int) $user->id)) {
			throw new Exception(getMessage('sportcourt_err_manager_banned'));
		}

		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		$playerId = $parameters['id'];

		// check if user has a club
		if ($clubId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}
		if (class_exists('PlayerBankSaleService')) PlayerBankSaleService::assertRebuyAllowed($this->_db, (int)$clubId, (int)$playerId);

		// check if it is not own player
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenPlayer($this->_db, (int) $playerId)) {
			throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		}
		if (class_exists('PlayerAuctionDataService') && PlayerAuctionDataService::isEnabled()) {
			$auction = PlayerAuctionDataService::getActiveAuctionForPlayer($this->_websoccer, $this->_db, (int) $playerId);
			if ($auction && (int) $auction['id'] > 0) {
				throw new Exception(getMessage('transfermarket_err_player_on_auction'));
			}
		}
		$moneyKeys = array('amount', 'handmoney', 'contract_salary', 'contract_goal_bonus', 'contract_appearance_bonus', 'contract_assist_bonus',
			'contract_clean_sheet_bonus', 'contract_title_bonus', 'contract_release_clause', 'performance_bonus_amount', 'loan_fee',
			'loan_buy_option_price', 'loan_buy_obligation_price');
		foreach ($moneyKeys as $k) {
			if (isset($parameters[$k])) {
				$parameters[$k] = StringUtil::digitsOnlyInt($parameters[$k]);
			}
		}
		$isFreeAgent = ((int) ($player['team_id'] ?? 0) < 1);
		if ($isFreeAgent) {
			$parameters['amount'] = 0;
			$parameters['handmoney'] = 0;
			$parameters['resale_bonus_pct'] = 0;
			$parameters['performance_metric'] = '';
			$parameters['performance_target'] = 0;
			$parameters['performance_bonus_amount'] = 0;
			$parameters['loan_enabled'] = '0';
			$parameters['loan_seasons'] = 0;
			$parameters['loan_fee'] = 0;
			$parameters['loan_salary_share_pct'] = 0;
			$parameters['loan_min_play_pct'] = 0;
			$parameters['loan_buy_option_price'] = 0;
			$parameters['loan_buy_option_installment_seasons'] = 1;
			$parameters['loan_buy_obligation'] = '0';
			$parameters['loan_buy_obligation_price'] = 0;
			$parameters['loan_buy_obligation_installment_seasons'] = 1;
			$parameters['installment_seasons'] = 1;
		}

		// Transfersperre wegen Minus/Finanzordnung: blockiert nur den KÄUFER (Bieter), nicht den Verkäufer.
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, (int) $clubId)) {
			throw new Exception(getMessage('transfermarket_err_finanzordnung_insolvency_active'));
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($this->_db, (int) $clubId)) {
			throw new Exception(getMessage('transfermarket_err_ffp_transfer_blocked'));
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($this->_db, (int) $clubId)) {
			throw new Exception(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
		}

		if ($user->id == $player['team_user_id']) {
			throw new Exception(getMessage('transfer_bid_on_own_player'));
		}

		// check if player is still on transfer list
		if (!$player['player_transfermarket']) {
			throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		}

		$now = getNowAsTimestamp();

		// Imports and older player records can contain a missing salary. A bid
		// must still create a real contract, so fill a safe value from strength
		// and market value before validating and persisting the offer.
		$automaticSalary = TransfermarketDataService::minimumContractSalaryForPlayer($player);
		$currentSalary = max(0, (int) ($player['player_contract_salary'] ?? 0));
		$minSalary = max($automaticSalary, (int) ceil($currentSalary * 1.1));
		if ((int) ($parameters['contract_salary'] ?? 0) < 1) {
			$parameters['contract_salary'] = $minSalary;
		}

		// player must accept the new salary
		if ($parameters['contract_salary'] < $minSalary) {
			throw new Exception($isFreeAgent ? 'Vielen Dank für Ihr Angebot. Das angebotene Gehalt entspricht noch nicht meinen Vorstellungen. Wenn Sie diesen Punkt verbessern, bin ich zu weiteren Gesprächen bereit.' : getMessage('transfer_bid_salary_too_less'));
		}

		// check goal bonus
		$minGoalBonus = $player['player_contract_goalbonus'] * 1.1;
		if ($parameters['contract_goal_bonus'] < $minGoalBonus) {
			throw new Exception($isFreeAgent ? 'Grundsätzlich kann ich mir einen Wechsel vorstellen. Bei der Torprämie wünsche ich mir jedoch bessere Konditionen.' : getMessage('transfer_bid_goalbonus_too_less'));
		}

		// optional bonus clauses: must not be worse than current (10% raise similar to goal bonus)
		$minAppearanceBonus = (isset($player['player_contract_appearance_bonus']) ? (int) $player['player_contract_appearance_bonus'] : 0);
		$minAssistBonus = (isset($player['player_contract_assist_bonus']) ? (int) $player['player_contract_assist_bonus'] : 0);
		$minCleanSheetBonus = (isset($player['player_contract_clean_sheet_bonus']) ? (int) $player['player_contract_clean_sheet_bonus'] : 0);
		$minTitleBonus = (isset($player['player_contract_title_bonus']) ? (int) $player['player_contract_title_bonus'] : 0);
		$minReleaseClause = (isset($player['player_contract_release_clause']) ? (int) $player['player_contract_release_clause'] : 0);
		$loanEnabled = isset($parameters['loan_enabled']) && (string) $parameters['loan_enabled'] === '1';
		if ($isFreeAgent) {
			$loanEnabled = false;
		}
		$installmentSeasons = isset($parameters['installment_seasons']) ? (int) $parameters['installment_seasons'] : 1;
		$loanBuyOptionInstallments = isset($parameters['loan_buy_option_installment_seasons']) ? (int) $parameters['loan_buy_option_installment_seasons'] : 1;
		$loanBuyObligationInstallments = isset($parameters['loan_buy_obligation_installment_seasons']) ? (int) $parameters['loan_buy_obligation_installment_seasons'] : 1;
		if ($installmentSeasons < 1 || $installmentSeasons > 5) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '5')));
		}
		if ($loanBuyOptionInstallments < 1 || $loanBuyOptionInstallments > 5 || $loanBuyObligationInstallments < 1 || $loanBuyObligationInstallments > 5) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '5')));
		}
		$loanSeasons = isset($parameters['loan_seasons']) ? (int) $parameters['loan_seasons'] : 0;
		if ($loanEnabled && ($loanSeasons < 1 || $loanSeasons > 2)) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '2')));
		}
		if ($loanEnabled) {
			$salaryShare = isset($parameters['loan_salary_share_pct']) ? (int) $parameters['loan_salary_share_pct'] : 0;
			$minPlayPct = isset($parameters['loan_min_play_pct']) ? (int) $parameters['loan_min_play_pct'] : 0;
			if ($salaryShare < 0 || $salaryShare > 100 || $minPlayPct < 0 || $minPlayPct > 100) {
				throw new Exception(getMessage('validationerror_number_between', array('0', '100')));
			}
		}

		if (isset($parameters['contract_appearance_bonus']) && (int) $parameters['contract_appearance_bonus'] < (int) ceil($minAppearanceBonus * 1.1)) {
			throw new Exception(getMessage('transfer_bid_contract_conditions_too_low'));
		}
		if (isset($parameters['contract_assist_bonus']) && (int) $parameters['contract_assist_bonus'] < (int) ceil($minAssistBonus * 1.1)) {
			throw new Exception(getMessage('transfer_bid_contract_conditions_too_low'));
		}
		if (isset($parameters['contract_clean_sheet_bonus']) && (int) $parameters['contract_clean_sheet_bonus'] < (int) ceil($minCleanSheetBonus * 1.1)) {
			throw new Exception(getMessage('transfer_bid_contract_conditions_too_low'));
		}
		if (isset($parameters['contract_title_bonus']) && (int) $parameters['contract_title_bonus'] < (int) ceil($minTitleBonus * 1.1)) {
			throw new Exception(getMessage('transfer_bid_contract_conditions_too_low'));
		}
		if (isset($parameters['contract_release_clause']) && (int) $parameters['contract_release_clause'] < (int) ceil($minReleaseClause * 1.1)) {
			throw new Exception(getMessage('transfer_bid_contract_conditions_too_low'));
		}

		// check if user has been already traded too often with the other user
		if ($player['team_id'] > 0) {
			$noOfTransactions = TransfermarketDataService::getTransactionsBetweenUsers($this->_websoccer, $this->_db, $player['team_user_id'], $user->id);
			$maxTransactions = getConfig('transfermarket_max_transactions_between_users');
			if ($noOfTransactions >= $maxTransactions) {
				throw new Exception(getMessage('transfer_bid_too_many_transactions_with_user', $noOfTransactions));
			}
		}

		// get existing highest bid
		$highestBid = TransfermarketDataService::getHighestBidForPlayer($this->_websoccer, $this->_db, $parameters['id'], $player['transfer_start'], $player['transfer_end']);

		// with transfer-fee: check if own bid amount is higher than existing bid
		// pure loan offers may have 0 transfer fee and should bypass this check
		if (!$isFreeAgent && !$loanEnabled) {
			$minBid = $player['transfer_min_bid'] - 1;
			if (isset($highestBid['amount'])) {
				$minBid = $highestBid['amount'];
			}

			if ($parameters['amount'] <= $minBid) {
				throw new Exception(getMessage('transfer_bid_amount_must_be_higher', $minBid));
			}
			// without transfer fee: compare contract conditions
		} else if (isset($highestBid['contract_matches'])) {

			// we compare the total income of the whole offered contract duraction
			$ownBidValue = $parameters['handmoney'] + $parameters['contract_matches'] * $parameters['contract_salary'];

			$opponentSalary = $highestBid['hand_money'] + $highestBid['contract_matches'] * $highestBid['contract_salary'];

			// consider goal bonus only for midfield and striker, assuming player scores 10 goals
			if ($player['player_position'] == 'midfield' || $player['player_position'] == 'striker') {
				$ownBidValue += 10 * $parameters['contract_goal_bonus'];
				$opponentSalary += 10 * $highestBid['contract_goalbonus'];
			}
			// rough heuristic for additional clauses (free transfer case)
			$ownBidValue += $parameters['contract_matches'] * (int) (isset($parameters['contract_appearance_bonus']) ? $parameters['contract_appearance_bonus'] : 0);
			$ownBidValue += 5 * (int) (isset($parameters['contract_assist_bonus']) ? $parameters['contract_assist_bonus'] : 0);
			$ownBidValue += 10 * (int) (isset($parameters['contract_clean_sheet_bonus']) ? $parameters['contract_clean_sheet_bonus'] : 0);
			$ownBidValue += (int) (isset($parameters['contract_title_bonus']) ? $parameters['contract_title_bonus'] : 0);

			$opponentSalary += $highestBid['contract_matches'] * (int) (isset($highestBid['contract_appearance_bonus']) ? $highestBid['contract_appearance_bonus'] : 0);
			$opponentSalary += 5 * (int) (isset($highestBid['contract_assist_bonus']) ? $highestBid['contract_assist_bonus'] : 0);
			$opponentSalary += 10 * (int) (isset($highestBid['contract_clean_sheet_bonus']) ? $highestBid['contract_clean_sheet_bonus'] : 0);
			$opponentSalary += (int) (isset($highestBid['contract_title_bonus']) ? $highestBid['contract_title_bonus'] : 0);

			if ($ownBidValue <= $opponentSalary) {
				throw new Exception(getMessage('transfer_bid_contract_conditions_too_low'));
			}

		}

		// check if budget is enough (hand money/fee + assume that the team consists of 20 players with same salary, then it should survive for 2 matches)
		TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid($this->_websoccer, $this->_db, $this->_i18n, $clubId, $parameters['contract_salary']);

		// check if budget is enough for all current highest bids of user.
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		$result = $this->_db->querySelect('SUM(abloese) + SUM(handgeld) AS bidsamount','transfer_angebot',
				'user_id = %d AND ishighest = \'1\'', $user->id);
		$bids = $result->fetch_array();
		$result->free();
		$immediateAmount = $isFreeAgent ? 0 : (($installmentSeasons > 1) ? (int) ceil(((int) $parameters['amount']) / $installmentSeasons) : (int) $parameters['amount']);
		if (isset($bids['bidsamount']) && ($parameters['handmoney'] + $immediateAmount + $bids['bidsamount']) >= $team['team_budget']) {
			throw new Exception(getMessage('transfer_bid_budget_for_all_bids_too_less'));
		}

		// save bid
		$releaseClause = isset($player['player_contract_release_clause']) ? (int) $player['player_contract_release_clause'] : 0;
		if ($releaseClause > 0 && $player['team_id'] > 0 && (int) $parameters['amount'] >= $releaseClause) {
			// enforce immediate transfer at clause value
			$parameters['amount'] = $releaseClause;
			$this->saveBid($playerId, $user->id, $clubId, $parameters, $isFreeAgent, (int) ($player['team_id'] ?? 0));
			$this->_db->queryUpdate(array('transfer_ende' => (string) ($now - 1)), 'spieler', 'id = %d', $playerId);
			TransfermarketDataService::executeOpenTransfers($this->_websoccer, $this->_db);
		} else {
			$this->saveBid($playerId, $user->id, $clubId, $parameters, $isFreeAgent, (int) ($player['team_id'] ?? 0));
		}

		// mark previous highest bid as outbidden
		if (isset($highestBid['bid_id'])) {
			$this->_db->queryUpdate(array('ishighest' => '0'),'transfer_angebot',
					'id = %d', $highestBid['bid_id']);
		}

		// notify outbidden user
		if (isset($highestBid['user_id']) && $highestBid['user_id']) {
			$playerName = (strlen($player['player_pseudonym'])) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];
			NotificationsDataService::createNotification($this->_websoccer, $this->_db, $highestBid['user_id'],
				'transfer_bid_notification_outbidden', array('player' => $playerName), 'transfermarket', 'transfer-bid', 'id=' . $playerId);
		}
		// notify seller/owner that a new offer arrived
		if (isset($player['team_user_id']) && (int) $player['team_user_id'] > 0) {
			$playerName = (strlen($player['player_pseudonym'])) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];
			NotificationsDataService::createNotification($this->_websoccer, $this->_db, (int) $player['team_user_id'],
				'transfer_bid_notification_received', array('player' => $playerName), 'transfermarket', 'transfer-bid', 'id=' . $playerId);
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('transfer_bid_success'), $isFreeAgent
					? 'Vielen Dank. Ich prüfe Ihr Vertragsangebot gemeinsam mit den weiteren Konditionen. Die Entscheidung erfolgt zum angegebenen Zeitpunkt.'
					: 'Das Vereinsangebot wurde übermittelt. Der weitere Verlauf ist in der Transferverhandlung sichtbar.'));

		return null;
	}

	private function saveBid($playerId, $userId, $clubId, $parameters, $isFreeAgent = false, $sellerClubId = 0) {
		$loanEnabled = isset($parameters['loan_enabled']) && (string) $parameters['loan_enabled'] === '1';
		if ($isFreeAgent) {
			$loanEnabled = false;
		}
		$loanSeasons = isset($parameters['loan_seasons']) ? (int) $parameters['loan_seasons'] : 0;
		$loanBuyOptionInstallments = isset($parameters['loan_buy_option_installment_seasons']) ? (int) $parameters['loan_buy_option_installment_seasons'] : 1;
		$loanBuyObligationInstallments = isset($parameters['loan_buy_obligation_installment_seasons']) ? (int) $parameters['loan_buy_obligation_installment_seasons'] : 1;
		$installmentSeasons = isset($parameters['installment_seasons']) ? (int) $parameters['installment_seasons'] : 1;

		$columns['spieler_id'] = $playerId;
		$columns['user_id'] = $userId;
		$columns['datum'] = getNowAsTimestamp();
		$columns['abloese'] = $isFreeAgent ? 0 : (int) ($parameters['amount'] ?? 0);
		$columns['handgeld'] = $isFreeAgent ? 0 : (int) ($parameters['handmoney'] ?? 0);
		$columns['vertrag_spiele'] = $parameters['contract_matches'];
		$columns['vertrag_gehalt'] = $parameters['contract_salary'];
		$columns['vertrag_torpraemie'] = $parameters['contract_goal_bonus'];
		$columns['vertrag_einsatzpraemie'] = isset($parameters['contract_appearance_bonus']) ? (int) $parameters['contract_appearance_bonus'] : 0;
		$columns['vertrag_vorlagenpraemie'] = isset($parameters['contract_assist_bonus']) ? (int) $parameters['contract_assist_bonus'] : 0;
		$columns['vertrag_zu_null_praemie'] = isset($parameters['contract_clean_sheet_bonus']) ? (int) $parameters['contract_clean_sheet_bonus'] : 0;
		$columns['vertrag_titelpraemie'] = isset($parameters['contract_title_bonus']) ? (int) $parameters['contract_title_bonus'] : 0;
		$columns['vertrag_ausstiegsklausel'] = isset($parameters['contract_release_clause']) ? (int) $parameters['contract_release_clause'] : 0;
		$columns['weiterverkauf_bonus_pct'] = $isFreeAgent ? 0 : (isset($parameters['resale_bonus_pct']) ? (int) $parameters['resale_bonus_pct'] : 0);
		$columns['leistungsbonus_typ'] = ($isFreeAgent ? '' : ((isset($parameters['performance_metric']) && class_exists('AdvancedTransferDataService'))
			? AdvancedTransferDataService::normalizePerformanceMetric($parameters['performance_metric'])
			: ''));
		$columns['leistungsbonus_schwelle'] = $isFreeAgent ? 0 : (isset($parameters['performance_target']) ? (int) $parameters['performance_target'] : 0);
		$columns['leistungsbonus_betrag'] = $isFreeAgent ? 0 : (isset($parameters['performance_bonus_amount']) ? (int) $parameters['performance_bonus_amount'] : 0);
		$columns['loan_enabled'] = $loanEnabled ? '1' : '0';
		$columns['loan_seasons'] = $loanEnabled ? $loanSeasons : 0;
		$columns['loan_fee'] = $loanEnabled && isset($parameters['loan_fee']) ? (int) $parameters['loan_fee'] : 0;
		$columns['loan_salary_share_pct'] = $loanEnabled && isset($parameters['loan_salary_share_pct']) ? (int) $parameters['loan_salary_share_pct'] : 0;
		$columns['loan_min_play_pct'] = $loanEnabled && isset($parameters['loan_min_play_pct']) ? (int) $parameters['loan_min_play_pct'] : 0;
		$columns['loan_buy_option_price'] = $loanEnabled && isset($parameters['loan_buy_option_price']) ? (int) $parameters['loan_buy_option_price'] : 0;
		$columns['loan_buy_option_installment_seasons'] = $loanEnabled ? $loanBuyOptionInstallments : 1;
		$columns['loan_buy_obligation'] = ($loanEnabled && isset($parameters['loan_buy_obligation']) && (string) $parameters['loan_buy_obligation'] === '1') ? '1' : '0';
		$columns['loan_buy_obligation_price'] = $loanEnabled && isset($parameters['loan_buy_obligation_price']) ? (int) $parameters['loan_buy_obligation_price'] : 0;
		$columns['loan_buy_obligation_installment_seasons'] = $loanEnabled ? $loanBuyObligationInstallments : 1;
		$columns['installment_seasons'] = max(1, $installmentSeasons);
		$columns['verein_id'] = $clubId;
		$columns['ishighest'] = '1';

		if (class_exists('AdvancedTransferDataService') && !$isFreeAgent && (int) $sellerClubId > 0
				&& $columns['loan_enabled'] === '1'
				&& !AdvancedTransferDataService::bidShouldExecuteAsLoan($columns, (int) $columns['abloese'], (int) $sellerClubId)) {
			$columns['loan_enabled'] = '0';
			$columns['loan_seasons'] = 0;
			$columns['loan_fee'] = 0;
			$columns['loan_salary_share_pct'] = 0;
			$columns['loan_min_play_pct'] = 0;
			$columns['loan_buy_option_price'] = 0;
			$columns['loan_buy_option_installment_seasons'] = 1;
			$columns['loan_buy_obligation'] = '0';
			$columns['loan_buy_obligation_price'] = 0;
			$columns['loan_buy_obligation_installment_seasons'] = 1;
		}

		$fromTable = 'transfer_angebot';

		$this->_db->queryInsert($columns, $fromTable);

	}

}

?>
