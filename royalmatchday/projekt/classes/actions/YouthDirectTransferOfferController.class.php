<?php

/**
 * Direktangebot für Jugendspieler: Validierung und Angebotsdaten wie bei Profis (DirectTransferOfferController).
 */
class YouthDirectTransferOfferController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('youth_enabled')) {
			return null;
		}
		if (!getConfig('transferoffers_enabled')) {
			return null;
		}
		YouthTransfersDataService::ensureSchema($this->_db);

		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId === null || (int) $clubId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n,
			(int) $this->_websoccer->getRequestParameter('id'));
		YouthTransferPolicyService::assertDirectOfferAllowed($this->_websoccer, $player);
		if ((int) $clubId === (int) $player['team_id']) {
			throw new Exception(getMessage('youthteam_buy_err_ownplayer'));
		}

		$receiverClubId = DirectTransfersDataService::resolveSellerClubIdForIncomingOffer($this->_db, array(
			'team_id' => (int) ($player['team_id'] ?? 0),
			'effective_team_id' => (int) ($player['team_id'] ?? 0),
		));
		if ($receiverClubId < 1) {
			throw new Exception(getMessage('transferoffer_err_nomanager'));
		}
		$result = $this->_db->querySelect('user_id', 'verein', 'id = %d', $receiverClubId);
		$playerteam = $result->fetch_array();
		$result->free();
		if (!$playerteam) {
			throw new Exception(getMessage('transferoffer_err_nomanager'));
		}
		$receiverUserId = (int) ($playerteam['user_id'] ?? 0);
		if ($receiverUserId > 0 && $receiverUserId === (int) $this->_websoccer->getUser()->id) {
			throw new Exception(getMessage('youthteam_buy_err_ownplayer_otherteam'));
		}

		$this->checkIfThereAreAlreadyOpenOffersFromUser((int) $player['id']);
		$this->checkIfUserIsAllowedToSendAlternativeOffers((int) $player['id']);
		$this->checkYouthPlayersTransferStop((int) $player['id']);

		if (!empty($parameters['exchangeplayer1'])) {
			$this->checkExchangePlayer((int) $parameters['exchangeplayer1']);
		}
		if (!empty($parameters['exchangeplayer2'])) {
			$this->checkExchangePlayer((int) $parameters['exchangeplayer2']);
		}

		$moneyKeys = array('amount', 'loan_fee', 'loan_buy_option_price', 'loan_buy_obligation_price', 'contract_salary', 'contract_goal_bonus',
			'contract_appearance_bonus', 'contract_assist_bonus', 'contract_clean_sheet_bonus', 'contract_title_bonus', 'contract_release_clause',
			'performance_bonus_amount');
		foreach ($moneyKeys as $k) {
			if (isset($parameters[$k])) {
				$parameters[$k] = StringUtil::digitsOnlyInt($parameters[$k]);
			}
		}

		if (!empty($parameters['exchangeplayer1']) || !empty($parameters['exchangeplayer2'])) {
			$teamSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $clubId);
			$numberOfSizeReduction = !empty($parameters['exchangeplayer2']) ? 1 : 0;
			if ($teamSize < (getConfig('transfermarket_min_teamsize') - $numberOfSizeReduction)) {
				throw new Exception(getMessage('sell_player_teamsize_too_small', $teamSize));
			}
		}

		if ($receiverUserId > 0) {
			$noOfTransactions = TransfermarketDataService::getTransactionsBetweenUsers($this->_websoccer, $this->_db,
				$receiverUserId, $this->_websoccer->getUser()->id);
			$maxTransactions = getConfig('transfermarket_max_transactions_between_users');
			if ($noOfTransactions >= $maxTransactions) {
				throw new Exception(getMessage('transfer_bid_too_many_transactions_with_user', $noOfTransactions));
			}
		}

		$mapped = YouthPlayersDataService::mapYouthToDirectOfferPlayerArray($player);

		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		$installmentSeasons = isset($parameters['installment_seasons']) ? (int) $parameters['installment_seasons'] : 1;
		$offerAmount = isset($parameters['amount']) ? (int) $parameters['amount'] : 0;
		$loanEnabled = isset($parameters['loan_enabled']) && (string) $parameters['loan_enabled'] === '1';
		$loanFee = isset($parameters['loan_fee']) ? (int) $parameters['loan_fee'] : 0;
		$immediateAmount = ($installmentSeasons > 1) ? (int) ceil($offerAmount / $installmentSeasons) : $offerAmount;
		$totalOffers = $this->getSumOfAllOpenOffers() + $this->getSumOfAllOpenYouthOffers() + $immediateAmount + ($loanEnabled ? $loanFee : 0);
		if ($team['team_budget'] < $totalOffers) {
			throw new Exception(getMessage('transferoffer_err_totaloffers_too_high'));
		}

		$offeredSalary = isset($parameters['contract_salary']) ? (int) $parameters['contract_salary'] : (int) $mapped['player_contract_salary'];
		TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid($this->_websoccer, $this->_db, $this->_i18n, $clubId, $offeredSalary);

		$offeredMatches = isset($parameters['contract_matches']) ? (int) $parameters['contract_matches'] : (int) getConfig('transferoffers_contract_matches');
		if ($offeredMatches < 1 || $offeredMatches > 6) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '6')));
		}

		$youthHasExchange = !empty($parameters['exchangeplayer1']) || !empty($parameters['exchangeplayer2']);
		if (!$loanEnabled && $offerAmount < 1 && !$youthHasExchange) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '1000000000')));
		}
		if ($installmentSeasons < 1 || $installmentSeasons > 5) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '5')));
		}
		$loanBuyOptionInstallments = isset($parameters['loan_buy_option_installment_seasons']) ? (int) $parameters['loan_buy_option_installment_seasons'] : 1;
		$loanBuyObligationInstallments = isset($parameters['loan_buy_obligation_installment_seasons']) ? (int) $parameters['loan_buy_obligation_installment_seasons'] : 1;
		if ($loanBuyOptionInstallments < 1 || $loanBuyOptionInstallments > 5 || $loanBuyObligationInstallments < 1 || $loanBuyObligationInstallments > 5) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '5')));
		}
		if ($loanEnabled) {
			$loanSeasons = isset($parameters['loan_seasons']) ? (int) $parameters['loan_seasons'] : 0;
			if ($loanSeasons < 1 || $loanSeasons > 2) {
				throw new Exception(getMessage('validationerror_number_between', array('1', '2')));
			}
			$salaryShare = isset($parameters['loan_salary_share_pct']) ? (int) $parameters['loan_salary_share_pct'] : 0;
			$minPlayPct = isset($parameters['loan_min_play_pct']) ? (int) $parameters['loan_min_play_pct'] : 0;
			if ($salaryShare < 0 || $salaryShare > 100 || $minPlayPct < 0 || $minPlayPct > 100) {
				throw new Exception(getMessage('validationerror_number_between', array('0', '100')));
			}
		}

		$advancedData = array(
			'contract_matches' => $offeredMatches,
			'contract_salary' => $offeredSalary,
			'contract_goal_bonus' => isset($parameters['contract_goal_bonus']) ? (int) $parameters['contract_goal_bonus'] : (int) $mapped['player_contract_goalbonus'],
			'contract_appearance_bonus' => isset($parameters['contract_appearance_bonus']) ? (int) $parameters['contract_appearance_bonus'] : (int) $mapped['player_contract_appearance_bonus'],
			'contract_assist_bonus' => isset($parameters['contract_assist_bonus']) ? (int) $parameters['contract_assist_bonus'] : (int) $mapped['player_contract_assist_bonus'],
			'contract_title_bonus' => isset($parameters['contract_title_bonus']) ? (int) $parameters['contract_title_bonus'] : (int) $mapped['player_contract_title_bonus'],
			'contract_clean_sheet_bonus' => isset($parameters['contract_clean_sheet_bonus']) ? (int) $parameters['contract_clean_sheet_bonus'] : (int) $mapped['player_contract_clean_sheet_bonus'],
			'contract_release_clause' => isset($parameters['contract_release_clause']) ? (int) $parameters['contract_release_clause'] : (int) $mapped['player_contract_release_clause'],
			'resale_bonus_pct' => isset($parameters['resale_bonus_pct']) ? (int) $parameters['resale_bonus_pct'] : 0,
			'performance_metric' => isset($parameters['performance_metric']) ? trim((string) $parameters['performance_metric']) : '',
			'performance_target' => isset($parameters['performance_target']) ? (int) $parameters['performance_target'] : 0,
			'performance_bonus_amount' => isset($parameters['performance_bonus_amount']) ? (int) $parameters['performance_bonus_amount'] : 0,
			'loan_enabled' => $loanEnabled ? '1' : '0',
			'loan_seasons' => isset($parameters['loan_seasons']) ? (int) $parameters['loan_seasons'] : 0,
			'loan_fee' => isset($parameters['loan_fee']) ? (int) $parameters['loan_fee'] : 0,
			'loan_salary_share_pct' => isset($parameters['loan_salary_share_pct']) ? (int) $parameters['loan_salary_share_pct'] : 0,
			'loan_min_play_pct' => isset($parameters['loan_min_play_pct']) ? (int) $parameters['loan_min_play_pct'] : 0,
			'loan_buy_option_price' => isset($parameters['loan_buy_option_price']) ? (int) $parameters['loan_buy_option_price'] : 0,
			'loan_buy_option_installment_seasons' => max(1, min(5, $loanBuyOptionInstallments)),
			'loan_buy_obligation' => (isset($parameters['loan_buy_obligation']) && (string) $parameters['loan_buy_obligation'] === '1') ? '1' : '0',
			'loan_buy_obligation_price' => isset($parameters['loan_buy_obligation_price']) ? (int) $parameters['loan_buy_obligation_price'] : 0,
			'loan_buy_obligation_installment_seasons' => max(1, min(5, $loanBuyObligationInstallments)),
			'installment_seasons' => max(1, min(5, $installmentSeasons)),
		);

		$ex1 = isset($parameters['exchangeplayer1']) ? (int) $parameters['exchangeplayer1'] : 0;
		$ex2 = isset($parameters['exchangeplayer2']) ? (int) $parameters['exchangeplayer2'] : 0;

		$offerMsg = isset($parameters['comment']) ? (string) $parameters['comment'] : '';
		if ($receiverUserId < 1 && $offerMsg === '') {
			$offerMsg = '[Angebot an KI-Verein]';
		}

		YouthTransfersDataService::createYouthTransferOffer($this->_websoccer, $this->_db,
			(int) $player['id'],
			$this->_websoccer->getUser()->id,
			$clubId,
			$receiverUserId,
			$receiverClubId,
			isset($parameters['amount']) ? (int) $parameters['amount'] : 0,
			$offerMsg,
			$advancedData,
			$ex1,
			$ex2
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('transferoffer_submitted_title'),
			getMessage('transferoffer_submitted_message')));

		return null;
	}

	private function checkIfThereAreAlreadyOpenOffersFromUser($youthPlayerId) {
		if (getConfig('transferoffers_adminapproval_required')) {
			return;
		}
		$youthPlayerId = (int) $youthPlayerId;
		if ($youthPlayerId < 1) {
			return;
		}
		$result = $this->_db->querySelect('COUNT(*) AS hits', 'youth_transfer_offer',
			'rejected_date = 0 AND sender_user_id = %d AND youthplayer_id = %d',
			array($this->_websoccer->getUser()->id, $youthPlayerId));
		$count = $result->fetch_array();
		$result->free();
		if ($count['hits']) {
			throw new Exception(getMessage('transferoffer_err_open_offers_exist'));
		}
	}

	private function checkIfUserIsAllowedToSendAlternativeOffers($youthplayerId) {
		$result = $this->_db->querySelect('COUNT(*) AS hits', 'youth_transfer_offer',
			'rejected_date > 0 AND rejected_allow_alternative = \'0\' AND youthplayer_id = %d AND sender_user_id = %d',
			array($youthplayerId, $this->_websoccer->getUser()->id));
		$count = $result->fetch_array();
		$result->free();
		if ($count['hits']) {
			throw new Exception(getMessage('transferoffer_err_noalternative_allowed'));
		}
	}

	private function checkYouthPlayersTransferStop($youthplayerId) {
		if (getConfig('transferoffers_transfer_stop_days') < 1) {
			return;
		}
		$transferBoundary = getNowAsTimestamp() - 24 * 3600 * getConfig('transferoffers_transfer_stop_days');
		$result = $this->_db->querySelect('COUNT(*) AS hits', 'youth_transfer',
			'youthplayer_id = %d AND transfer_date > %d',
			array($youthplayerId, $transferBoundary));
		$count = $result->fetch_array();
		$result->free();
		if ($count['hits']) {
			throw new Exception(getMessage('transferoffer_err_transferstop', getConfig('transferoffers_transfer_stop_days')));
		}
	}

	private function checkExchangePlayer($playerId) {
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$playerName = (strlen($player['player_pseudonym'])) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];

		if ($player['player_transfermarket'] || $player['team_user_id'] != $this->_websoccer->getUser()->id) {
			throw new Exception(getMessage('transferoffer_err_exchangeplayer_on_transfermarket', $playerName));
		}

		$result = $this->_db->querySelect('COUNT(*) AS hits', 'transfer_offer',
			'rejected_date = 0 AND (offer_player1 = %d OR offer_player2 = %d)',
			array($playerId, $playerId));
		$count = $result->fetch_array();
		$result->free();
		if ($count['hits']) {
			throw new Exception(getMessage('transferoffer_err_exchangeplayer_involved_in_other_offers', $playerName));
		}

		$result = $this->_db->querySelect('COUNT(*) AS hits', 'youth_transfer_offer',
			'rejected_date = 0 AND (offer_player1 = %d OR offer_player2 = %d)',
			array($playerId, $playerId));
		$count = $result->fetch_array();
		$result->free();
		if ($count['hits']) {
			throw new Exception(getMessage('transferoffer_err_exchangeplayer_involved_in_other_offers', $playerName));
		}

		try {
			$this->checkPlayersTransferStop($playerId);
		} catch (Exception $e) {
			throw new Exception(getMessage('transferoffer_err_exchangeplayer_transferstop', $playerName));
		}
	}

	private function checkPlayersTransferStop($playerId) {
		if (getConfig('transferoffers_transfer_stop_days') < 1) {
			return;
		}
		$transferBoundary = getNowAsTimestamp() - 24 * 3600 * getConfig('transferoffers_transfer_stop_days');
		$result = $this->_db->querySelect('COUNT(*) AS hits', 'transfer',
			'spieler_id = %d AND datum > %d',
			array($playerId, $transferBoundary));
		$count = $result->fetch_array();
		$result->free();
		if ($count['hits']) {
			throw new Exception(getMessage('transferoffer_err_transferstop', getConfig('transferoffers_transfer_stop_days')));
		}
	}

	private function getSumOfAllOpenOffers() {
		$result = $this->_db->querySelect('SUM(offer_amount) AS amount', 'transfer_offer',
			'rejected_date = 0 AND sender_user_id = %d',
			$this->_websoccer->getUser()->id);
		$sum = $result->fetch_array();
		$result->free();
		return $sum['amount'] ? (int) $sum['amount'] : 0;
	}

	private function getSumOfAllOpenYouthOffers() {
		$result = $this->_db->querySelect('SUM(offer_amount) AS amount', 'youth_transfer_offer',
			'rejected_date = 0 AND sender_user_id = %d',
			$this->_websoccer->getUser()->id);
		$sum = $result->fetch_array();
		$result->free();
		return $sum['amount'] ? (int) $sum['amount'] : 0;
	}
}
