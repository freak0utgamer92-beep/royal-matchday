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
 * Sends an offer for a direct transfer from one manager to another.
 *
 * @author Ingo Hofmann
 */
class DirectTransferOfferController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {

		// check if feature is enabled
		if (!getConfig("transferoffers_enabled")) {
			return;
		}

		if ($this->_websoccer->getRequestParameter('page') === 'transfer-negotiation') {
			TransferNegotiationService::assertRoomPost();
		}
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		DirectTransfersDataService::expireTimedOutOffers($this->_db, (int)$this->_websoccer->getUser()->id);
		if (class_exists('SportCourtDataService') && SportCourtDataService::isManagerBanned($this->_db, (int) $this->_websoccer->getUser()->id)) {
			throw new Exception(getMessage('sportcourt_err_manager_banned'));
		}

		// check if user has team
		if ($clubId == null) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $this->_websoccer->getRequestParameter("id"));
        PlayerProfilePolicyService::assertAction($this->_websoccer,$this->_db,$player,'transfer');
		$receiverClubId = DirectTransfersDataService::resolveSellerClubIdForIncomingOffer($this->_db, $player);
		if ($receiverClubId < 1) {
			throw new Exception(getMessage('transferoffer_err_nomanager'));
		}

		// Transfersperre wegen Minus/Finanzordnung: blockiert nur den KÄUFER (Angebot-Absender), nicht den Verkäufer (Empfänger/Spielerverein).
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, (int) $clubId)) {
			throw new Exception(getMessage('transfermarket_err_finanzordnung_insolvency_active'));
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($this->_db, (int) $clubId)) {
			throw new Exception(getMessage('transfermarket_err_ffp_transfer_blocked'));
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($this->_db, (int) $clubId)) {
			throw new Exception(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
		}

		$receiverUserId = (int) ($player['team_user_id'] ?? 0);
		// Der Verein ist für den Empfänger maßgeblich. Bei Reserve-/Leihkonstellationen
		// kann der am Spieler gelieferte team_user_id leer oder veraltet sein, obwohl
		// der Zielverein von einem Manager geführt wird. Das verhinderte unter
		// anderem die Glocken-Benachrichtigung für neue Angebote.
		$receiverManagerResult = $this->_db->querySelect('user_id', 'verein', 'id = %d', $receiverClubId, 1);
		$receiverManager = $receiverManagerResult ? $receiverManagerResult->fetch_array() : null;
		if ($receiverManagerResult) {
			$receiverManagerResult->free();
		}
		if ($receiverManager && (int) ($receiverManager['user_id'] ?? 0) > 0) {
			$receiverUserId = (int) $receiverManager['user_id'];
		}

		if ($receiverUserId > 0 && $receiverUserId == $this->_websoccer->getUser()->id) {
			throw new Exception(getMessage("transferoffer_err_ownplayer"));
		}
		// Ein Angebot zwischen zwei echten Managervereinen ist eine direkte
		// Vereinbarung. Ablehnungs- und Wechselsperren gelten nur für Angebote
		// an KI-Vereine; sie dürfen hier keine neue Verhandlung blockieren.
		$isManagerToManagerTransfer = $receiverUserId > 0 && (int) $this->_websoccer->getUser()->id > 0;

		// Auch transfergelistete Vereinsspieler nutzen die einheitliche Verhandlung.
		if ($player["player_unsellable"]) {
			throw new Exception(getMessage("transferoffer_err_unsellable"));
		}

		$existingOfferId = isset($parameters['offer_id']) ? (int) $parameters['offer_id'] : 0;
		$isResubmission = false;
		if ($existingOfferId > 0) {
			$existingResult = $this->_db->querySelect('*', 'transfer_offer',
				'id = %d AND sender_user_id = %d AND player_id = %d',
				array($existingOfferId, (int) $this->_websoccer->getUser()->id, (int) $player['player_id']),
				1);
			$existingOffer = $existingResult ? $existingResult->fetch_array() : null;
			if ($existingResult) {
				$existingResult->free();
			}
			if ($existingOffer && in_array((string) ($existingOffer['club_status'] ?? ''), array('countered', 'rejected', 'reviewing'), true)
					&& ((int) ($existingOffer['rejected_date'] ?? 0) === 0
						|| (int) ($existingOffer['rejected_allow_alternative'] ?? 0) > 0
						|| (string) ($existingOffer['rejection_code'] ?? '') === 'reject_low_offer')) {
				$isResubmission = true;
			}
		}

		// Block only duplicate open offers for the same player (not per receiving club).
		if (!$isResubmission) {
			$this->checkIfThereAreAlreadyOpenOffersFromUser((int) $player["player_id"]);
		}

		// A rejection closes only the previous offer. The buyer may always submit
		// a better follow-up offer; duplicate offers are still blocked above.

		// Die Wechselsperre ist nur für KI-Transfers relevant. Bei zwei
		// Managern entscheiden die beteiligten Vereine selbst über den Wechsel.
		if (!$isManagerToManagerTransfer) {
			$this->checkPlayersTransferStop($player["player_id"]);
		}

		// check exchange players (paired rows: buyer club <-> seller club, max 5)
		$pairs = $this->collectExchangePairsFromRequest((int) $player['player_id']);
		$exchangeOut = $pairs['out'];
		$exchangeIn = $pairs['in'];
		if (!count($exchangeOut) && !count($exchangeIn)) {
			$exchangeOut = array_filter(array(
				isset($parameters['exchangeplayer1']) ? (int) $parameters['exchangeplayer1'] : 0,
				isset($parameters['exchangeplayer2']) ? (int) $parameters['exchangeplayer2'] : 0,
			));
			$exchangeOut = array_values(array_filter($exchangeOut));
			$exchangeIn = array();
		}

		foreach ($exchangeOut as $pid) {
			$this->checkExchangePlayer((int) $pid, $isManagerToManagerTransfer);
		}
		$sellerUserId = $receiverUserId;
		foreach ($exchangeIn as $pid) {
			$this->checkIncomingExchangePlayer((int) $pid, $sellerUserId, $receiverClubId, (int) $player['player_id'], $isManagerToManagerTransfer);
		}

		$moneyKeys = array('amount', 'loan_fee', 'loan_buy_option_price', 'loan_buy_obligation_price', 'contract_salary', 'contract_goal_bonus',
			'contract_appearance_bonus', 'contract_assist_bonus', 'contract_clean_sheet_bonus', 'contract_title_bonus', 'contract_release_clause',
			'performance_bonus_amount');
		foreach ($moneyKeys as $k) {
			if (isset($parameters[$k])) {
				$parameters[$k] = StringUtil::digitsOnlyInt($parameters[$k]);
			}
		}

		$outCount = count($exchangeOut);
		$inCount = count($exchangeIn);
		if ($outCount > 0) {
			$teamSize = TeamsDataService::getTeamSize($this->_websoccer, $this->_db, $clubId);
			if (($teamSize - $outCount) < getConfig("transfermarket_min_teamsize")) {
				throw new Exception(getMessage("sell_player_teamsize_too_small", $teamSize));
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

		// check if budget is enough to pay this amount and sum of other open offers
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		$installmentSeasons = isset($parameters['installment_seasons']) ? (int) $parameters['installment_seasons'] : 1;
		$offerAmount = isset($parameters['amount']) ? (int) $parameters['amount'] : 0;
		$loanEnabled = isset($parameters['loan_enabled']) && (string) $parameters['loan_enabled'] === '1';
		$loanFee = isset($parameters['loan_fee']) ? (int) $parameters['loan_fee'] : 0;
		$immediateAmount = AdvancedTransferDataService::firstInstallmentAmount($offerAmount, $installmentSeasons);
		$totalOffers = $this->getSumOfAllOpenOffers($isResubmission ? $existingOfferId : 0) + $immediateAmount + ($loanEnabled ? $loanFee : 0);
		if ($team["team_budget"] < $totalOffers) {
			throw new Exception(getMessage("transferoffer_err_totaloffers_too_high"));
		}

		// Der Spielervertrag wird erst nach Zustimmung des Vereins verhandelt.
		$offeredSalary = 0;
		$offeredMatches = 0;

		$hasPlayerExchange = ($outCount > 0 || $inCount > 0);
		if (!$loanEnabled && $offerAmount < 1 && !$hasPlayerExchange) {
			throw new Exception(getMessage("validationerror_number_between", array("1", "1000000000")));
		}
		if ($installmentSeasons < 1 || $installmentSeasons > 5) {
			throw new Exception(getMessage("validationerror_number_between", array("1", "5")));
		}
		$loanBuyOptionInstallments = isset($parameters['loan_buy_option_installment_seasons']) ? (int) $parameters['loan_buy_option_installment_seasons'] : 1;
		$loanBuyObligationInstallments = isset($parameters['loan_buy_obligation_installment_seasons']) ? (int) $parameters['loan_buy_obligation_installment_seasons'] : 1;
		if ($loanBuyOptionInstallments < 1 || $loanBuyOptionInstallments > 5 || $loanBuyObligationInstallments < 1 || $loanBuyObligationInstallments > 5) {
			throw new Exception(getMessage("validationerror_number_between", array("1", "5")));
		}
		if ($loanEnabled) {
			$loanSeasons = isset($parameters['loan_seasons']) ? (int) $parameters['loan_seasons'] : 0;
			if ($loanSeasons < 1 || $loanSeasons > 2) {
				throw new Exception(getMessage("validationerror_number_between", array("1", "2")));
			}
			$salaryShare = isset($parameters['loan_salary_share_pct']) ? (int) $parameters['loan_salary_share_pct'] : 0;
			$minPlayPct = isset($parameters['loan_min_play_pct']) ? (int) $parameters['loan_min_play_pct'] : 0;
			if ($salaryShare < 0 || $salaryShare > 100 || $minPlayPct < 0 || $minPlayPct > 100) {
				throw new Exception(getMessage("validationerror_number_between", array("0", "100")));
			}
		}

		// submit offer
		$ex1 = isset($exchangeOut[0]) ? (int) $exchangeOut[0] : 0;
		$ex2 = isset($exchangeOut[1]) ? (int) $exchangeOut[1] : 0;
		$advancedData = array(
			'contract_matches' => $offeredMatches,
			'contract_salary' => $offeredSalary,
			'contract_goal_bonus' => 0,
			'contract_appearance_bonus' => 0,
			'contract_assist_bonus' => 0,
			'contract_title_bonus' => 0,
			'contract_clean_sheet_bonus' => 0,
			'contract_release_clause' => 0,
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
			'loan_buy_option_installment_seasons' => $loanBuyOptionInstallments,
			'loan_buy_obligation' => (isset($parameters['loan_buy_obligation']) && (string) $parameters['loan_buy_obligation'] === '1') ? '1' : '0',
			'loan_buy_obligation_price' => isset($parameters['loan_buy_obligation_price']) ? (int) $parameters['loan_buy_obligation_price'] : 0,
			'loan_buy_obligation_installment_seasons' => $loanBuyObligationInstallments,
			'installment_seasons' => $installmentSeasons,
			'exchange_out_ids' => $exchangeOut,
			'exchange_in_ids' => $exchangeIn,
		);
		if ($isResubmission && class_exists('TransferNegotiationService')) {
			TransferNegotiationService::resubmitClubOffer($this->_websoccer, $this->_db, $existingOfferId, (int) $this->_websoccer->getUser()->id, array(
				'amount' => isset($parameters['amount']) ? (int) $parameters['amount'] : 0,
				'installments' => $installmentSeasons,
				'resale_pct' => $advancedData['resale_bonus_pct'],
				'bonus_metric' => $advancedData['performance_metric'],
				'bonus_target' => $advancedData['performance_target'],
				'bonus_amount' => $advancedData['performance_bonus_amount'],
				'loan_enabled' => $advancedData['loan_enabled'],
				'loan_seasons' => $advancedData['loan_seasons'],
				'loan_fee' => $advancedData['loan_fee'],
				'salary_share' => $advancedData['loan_salary_share_pct'],
				'min_play' => $advancedData['loan_min_play_pct'],
				'buy_option' => $advancedData['loan_buy_option_price'],
				'buy_option_installments' => $advancedData['loan_buy_option_installment_seasons'],
				'buy_obligation_enabled' => $advancedData['loan_buy_obligation'],
				'buy_obligation' => $advancedData['loan_buy_obligation_price'],
				'buy_obligation_installments' => $advancedData['loan_buy_obligation_installment_seasons'],
				'clear_exchange' => !empty($parameters['clear_exchange']),
			), isset($parameters["comment"]) ? (string) $parameters["comment"] : '',
				$this->_websoccer->getRequestParameter('page') === 'transfer-negotiation'
					? (string) $this->_websoccer->getRequestParameter('club_revision') : null);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
					getMessage("transferoffer_submitted_title"),
					"Das verbesserte Angebot wurde übermittelt."));
			return null;
		}
		DirectTransfersDataService::createTransferOffer($this->_websoccer, $this->_db,
			$player['player_id'], $this->_websoccer->getUser()->id, $clubId, $receiverUserId, $receiverClubId,
				isset($parameters["amount"]) ? (int) $parameters["amount"] : 0, $parameters["comment"], $ex1, $ex2,
				$advancedData);

		// show success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("transferoffer_submitted_title"),
				getMessage("transferoffer_submitted_message")));

		if (class_exists('ManagerActivityService')) {
			$uid = (int) $this->_websoccer->getUser()->id;
			$amount = isset($parameters['amount']) ? (int) $parameters['amount'] : 0;
			$hasEx = !empty($parameters['exchange_player1']) || !empty($parameters['exchange_player2']);
			ManagerActivityService::record($this->_websoccer, $this->_db, $uid, 'transfer_offer', array(
				'amount' => $amount,
				'has_exchange' => $hasEx ? 1 : 0,
			));
		}

		return null;
	}

	private function checkIfThereAreAlreadyOpenOffersFromUser($playerId) {

		// do not check if admins approve transfers manually anyway
		if (getConfig("transferoffers_adminapproval_required")) {
			return;
		}

		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return;
		}
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		DirectTransfersDataService::expireOpenOffersForUserOutsideClub($this->_db, (int) $this->_websoccer->getUser()->id, $clubId);

		$result = $this->_db->querySelect("COUNT(*) AS hits","transfer_offer",
				"rejected_date = 0 AND sender_user_id = %d AND sender_club_id = %d AND player_id = %d",
				array($this->_websoccer->getUser()->id, $clubId, $playerId));
		$count = $result->fetch_array();
		$result->free();

		if ($count["hits"]) {
			throw new Exception(getMessage("transferoffer_err_open_offers_exist"));
		}
	}

	private function checkIfUserIsAllowedToSendAlternativeOffers($playerId) {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$result = $this->_db->querySelect("COUNT(*) AS hits","transfer_offer",
				"rejected_date > 0 AND rejected_allow_alternative = '0' AND player_id = %d AND sender_user_id = %d AND sender_club_id = %d",
				array($playerId, $this->_websoccer->getUser()->id, $clubId));
		$count = $result->fetch_array();
		$result->free();

		if ($count["hits"]) {
			throw new Exception(getMessage("transferoffer_err_noalternative_allowed"));
		}
	}

	private function checkPlayersTransferStop($playerId) {

		// transfer stop configured?
		if (getConfig("transferoffers_transfer_stop_days") < 1) {
			return;
		}

		$transferBoundary = getNowAsTimestamp() - 24 * 3600 * getConfig("transferoffers_transfer_stop_days");

		$result = $this->_db->querySelect("COUNT(*) AS hits","transfer",
				"spieler_id = %d AND datum > %d",
				array($playerId, $transferBoundary));
		$count = $result->fetch_array();
		$result->free();

		if ($count["hits"]) {
			throw new Exception(getMessage("transferoffer_err_transferstop",getConfig("transferoffers_transfer_stop_days")));
		}
	}

	private function checkExchangePlayer($playerId, $skipTransferStop = false) {
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$playerName = (strlen($player["player_pseudonym"])) ? $player["player_pseudonym"] : $player["player_firstname"] . " " . $player["player_lastname"];

		// Check if selected players are not on transfer market and belong to own team
		$ownClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$playerClubId = isset($player['effective_team_id']) ? (int) $player['effective_team_id'] : (int) ($player['team_id'] ?? 0);
		$belongsToOwnStructure = class_exists('ReserveTeamsDataService')
			? ReserveTeamsDataService::isClubInUserStructure($this->_db, $ownClubId, $playerClubId)
			: ((int) ($player['team_user_id'] ?? 0) === (int) $this->_websoccer->getUser()->id);
		if ($player["player_transfermarket"] || !$belongsToOwnStructure) {
			throw new BusinessRuleException(getMessage("transferoffer_err_exchangeplayer_on_transfermarket", $playerName));
		}

		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if (DirectTransfersDataService::isPlayerInOpenSenderExchange($this->_db, $this->_websoccer->getUser()->id, $playerId, $clubId)) {
			throw new BusinessRuleException(getMessage("transferoffer_err_exchangeplayer_involved_in_other_offers", $playerName));
		}

		// check transfer stop of player
		if (!$skipTransferStop) {
			try {
				$this->checkPlayersTransferStop($playerId);
			} catch(Exception $e) {
				// replace error message
				throw new Exception(getMessage("transferoffer_err_exchangeplayer_transferstop", $playerName));
			}
		}
	}

	/**
	 * Reads exchange_out_i / exchange_in_i (i=1..5). A row may list only the buyer's player(s),
	 * only the seller's, or both; empty rows are skipped.
	 *
	 * @return array{out:array<int,int>,in:array<int,int>}
	 */
	private function collectExchangePairsFromRequest($mainTargetPlayerId) {
		$out = array();
		$in = array();
		$max = DirectTransfersDataService::EXCHANGE_MAX_PAIRS;
		for ($i = 1; $i <= $max; $i++) {
			$o = (int) $this->_websoccer->getRequestParameter("exchange_out_" . $i);
			$inn = (int) $this->_websoccer->getRequestParameter("exchange_in_" . $i);
			if ($o < 1 && $inn < 1) {
				continue;
			}
			if ($o > 0) {
				if ($o === $mainTargetPlayerId) {
					throw new Exception(getMessage("transferoffer_err_exchange_main_player"));
				}
				$out[] = $o;
			}
			if ($inn > 0) {
				if ($inn === $mainTargetPlayerId) {
					throw new Exception(getMessage("transferoffer_err_exchange_main_player"));
				}
				$in[] = $inn;
			}
		}
		$merged = array_merge($out, $in);
		if (count($merged) !== count(array_unique($merged))) {
			throw new Exception(getMessage("transferoffer_err_exchange_duplicate_player"));
		}
		return array("out" => $out, "in" => $in);
	}

	/**
	 * Validates a player the buyer wants to receive from the seller (other club).
	 */
	private function checkIncomingExchangePlayer($playerId, $sellerUserId, $sellerClubId, $mainTargetPlayerId, $skipTransferStop = false) {
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$playerName = (strlen($player["player_pseudonym"])) ? $player["player_pseudonym"] : $player["player_firstname"] . " " . $player["player_lastname"];

		if ($playerId === $mainTargetPlayerId) {
			throw new Exception(getMessage("transferoffer_err_exchange_main_player"));
		}

		$effectiveTeam = isset($player["effective_team_id"]) ? (int) $player["effective_team_id"] : (int) $player["team_id"];
		$belongsToSellerStructure = class_exists('ReserveTeamsDataService')
			? ReserveTeamsDataService::isClubInUserStructure($this->_db, (int) $sellerClubId, $effectiveTeam)
			: ((int) ($player['team_user_id'] ?? 0) === (int) $sellerUserId);
		if ($player["player_transfermarket"] || !$belongsToSellerStructure) {
			throw new Exception(getMessage("transferoffer_err_exchange_incoming_not_seller_player", $playerName));
		}

		$sellerClubId = (int) $sellerClubId;
		if ($sellerClubId > 0) {
			if (!$belongsToSellerStructure) {
				throw new Exception(getMessage("transferoffer_err_exchange_incoming_not_seller_player", $playerName));
			}
		}

		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if (DirectTransfersDataService::isPlayerInOpenSenderExchange($this->_db, $this->_websoccer->getUser()->id, $playerId, $clubId)) {
			throw new Exception(getMessage("transferoffer_err_exchangeplayer_involved_in_other_offers", $playerName));
		}

		if (!$skipTransferStop) {
			try {
				$this->checkPlayersTransferStop($playerId);
			} catch (Exception $e) {
				throw new Exception(getMessage("transferoffer_err_exchangeplayer_transferstop", $playerName));
			}
		}
	}

	private function getSumOfAllOpenOffers($excludeOfferId = 0) {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$excludeOfferId = (int) $excludeOfferId;
		DirectTransfersDataService::expireOpenOffersForUserOutsideClub($this->_db, (int) $this->_websoccer->getUser()->id, $clubId);
		// Only a club offer that can still consume the buyer's budget is a
		// reservation. Accepted offers in the player/completion phase, expired
		// rows and legacy rows already marked as completed must not block new
		// enquiries forever.
		$where = "rejected_date = 0 AND sender_user_id = %d AND sender_club_id = %d"
			. " AND club_status IN ('draft','submitted','reviewing','countered')"
			. " AND current_phase = 'club_offer'"
			. " AND (expires_at = 0 OR expires_at > %d)";
		$params = array($this->_websoccer->getUser()->id, $clubId);
		$params[] = getNowAsTimestamp();
		if ($excludeOfferId > 0) {
			$where .= " AND id <> %d";
			$params[] = $excludeOfferId;
		}
		$result = $this->_db->querySelect("offer_amount, installment_seasons, loan_enabled, loan_fee", "transfer_offer", $where, $params);
		$total = 0;
		while ($result && ($offer = $result->fetch_array())) {
			$installments = isset($offer["installment_seasons"]) ? max(1, min(5, (int) $offer["installment_seasons"])) : 1;
			$total += AdvancedTransferDataService::firstInstallmentAmount($offer['offer_amount'], $installments);
			if ((string) ($offer["loan_enabled"] ?? "0") === "1") {
				$total += (int) ($offer["loan_fee"] ?? 0);
			}
		}
		if ($result) {
			$result->free();
		}
		return $total;
	}

}

?>
