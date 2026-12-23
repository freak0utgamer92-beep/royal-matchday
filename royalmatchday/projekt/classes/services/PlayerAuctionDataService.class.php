<?php
/******************************************************
 * Spieler-Auktionen: Gebote, Escrow, Aktivierung, Abschluss.
 ******************************************************/

class PlayerAuctionDataService {
	private static $_pictureColumnAvailable = null;

	public static function isEnabled() {
		return (int) getConfig('playerauction_enabled') === 1;
	}

	public static function getDefaultMinBid() {
		return max(1, (int) getConfig('playerauction_default_min_bid'));
	}

	public static function getDefaultMaxBid() {
		return max(1, (int) getConfig('playerauction_default_max_bid'));
	}

	public static function getMaxSquadPlayers() {
		return max(1, (int) getConfig('playerauction_max_squad_players'));
	}

	public static function hasPictureColumn(DbConnection $db) {
		if (self::$_pictureColumnAvailable !== null) {
			return self::$_pictureColumnAvailable;
		}
		$result = @$db->connection->query("SHOW COLUMNS FROM `player_auction` LIKE 'picture'");
		self::$_pictureColumnAvailable = (bool) ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return self::$_pictureColumnAvailable;
	}

	public static function getLatestPictureForPlayer(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1 || !self::hasPictureColumn($db)) {
			return '';
		}
		$result = $db->querySelect('picture', 'player_auction',
			"player_id = %d AND picture != '' ORDER BY id DESC", $playerId, 1);
		$row = $result->fetch_array();
		$result->free();
		return trim((string) ($row['picture'] ?? ''));
	}

	public static function getAuctionType(array $auction) {
		$type = isset($auction['auction_type']) ? (string) $auction['auction_type'] : 'standard';
		return in_array($type, array('standard', 'deadline', 'hold24', 'undercover'), true) ? $type : 'standard';
	}

	/**
	 * Server-side reveal state for undercover auctions.
	 * Values not yet revealed must be removed before they reach a template.
	 */
	public static function getUndercoverVisibility(array $auction, $now = null) {
		if ($now === null) {
			$now = (int) getNowAsTimestamp();
		}
		$isUndercover = self::getAuctionType($auction) === 'undercover';
		$hoursLeft = max(0, ((int) ($auction['end_ts'] ?? 0)) - (int) $now) / 3600;
		return array(
			'is_undercover' => $isUndercover,
			'nation' => !$isUndercover || $hoursLeft <= (int) ($auction['reveal_nation_hours'] ?? 48),
			'club' => !$isUndercover || $hoursLeft <= (int) ($auction['reveal_club_hours'] ?? 24),
			'strength' => !$isUndercover || $hoursLeft <= (int) ($auction['reveal_strength_hours'] ?? 12),
			'player' => !$isUndercover || $hoursLeft <= (int) ($auction['reveal_player_hours'] ?? 6),
			'hours_left' => $hoursLeft,
		);
	}

	/** Mindestgebotsschritt pro Gebotsabgabe (0 in DB = Standard). */
	public static function effectiveMinBid(array $auction) {
		$m = (int) $auction['min_bid'];
		return $m > 0 ? $m : self::getDefaultMinBid();
	}

	/** Maximalgebotsschritt pro Gebotsabgabe (0 in DB = Standard). */
	public static function effectiveMaxBid(array $auction) {
		$m = (int) $auction['max_bid'];
		return $m > 0 ? $m : self::getDefaultMaxBid();
	}

	/**
	 * Zulässiger Gebotsbetrag (absolut) für die nächste Abgabe.
	 *
	 * @return array{min:int,max:int,min_step:int,max_step:int}
	 */
	public static function getBidAmountRange(array $auction, $currentHigh) {
		$high = (int) $currentHigh;
		$minStep = self::effectiveMinBid($auction);
		$maxStep = self::effectiveMaxBid($auction);
		if ($maxStep < $minStep) {
			$maxStep = $minStep;
		}
		if ($high > 0) {
			return array(
				'min' => $high + $minStep,
				'max' => $high + $maxStep,
				'min_step' => $minStep,
				'max_step' => $maxStep,
			);
		}
		return array(
			'min' => $minStep,
			'max' => $maxStep,
			'min_step' => $minStep,
			'max_step' => $maxStep,
		);
	}

	/** Nächstes Pflichtgebot (untere Grenze der Gebotsspanne). */
	public static function getNextRequiredBid(array $auction, $currentHigh) {
		$range = self::getBidAmountRange($auction, $currentHigh);
		return (int) $range['min'];
	}

	/** Obergrenze für die nächste Gebotsabgabe. */
	public static function getMaxAllowedBid(array $auction, $currentHigh) {
		$range = self::getBidAmountRange($auction, $currentHigh);
		return (int) $range['max'];
	}

	public static function getAuctionById(WebSoccer $websoccer, DbConnection $db, $auctionId) {
		$result = $db->querySelect('*', 'player_auction', 'id = %d', $auctionId, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	public static function getCurrentHighAmount(WebSoccer $websoccer, DbConnection $db, $auctionId) {
		$result = $db->querySelect('MAX(amount) AS hi', 'player_auction_bid', 'auction_id = %d', $auctionId, 1);
		$row = $result->fetch_array();
		$result->free();
		return (isset($row['hi']) && $row['hi'] !== null) ? (int) $row['hi'] : 0;
	}

	/**
	 * Aktuell führender Bieter (Escrow = höchstes Gebot). Leeres Array, wenn noch kein Gebot.
	 *
	 * @return array team_id (int), team_name (string)
	 */
	public static function getLeadingBidderTeam(WebSoccer $websoccer, DbConnection $db, array $auction) {
		$tid = isset($auction['escrow_team_id']) && strlen($auction['escrow_team_id']) ? (int) $auction['escrow_team_id'] : 0;
		if ($tid < 1) {
			return array('team_id' => 0, 'team_name' => '');
		}
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
		$name = isset($team['team_name']) ? $team['team_name'] : '';
		return array('team_id' => $tid, 'team_name' => $name);
	}

	/**
	 * Wie getLeadingBidderTeam, bei abgeschlossenem Verkauf zusätzlich Gewinner-Verein (Escrow ist dann leer).
	 *
	 * @return array team_id (int), team_name (string)
	 */
	public static function getLeadingBidderTeamDisplay(WebSoccer $websoccer, DbConnection $db, array $auction) {
		$lead = self::getLeadingBidderTeam($websoccer, $db, $auction);
		if ($lead['team_id'] > 0) {
			return $lead;
		}
		if (isset($auction['status']) && $auction['status'] === 'processed' && isset($auction['winner_team_id']) && strlen($auction['winner_team_id'])) {
			$wid = (int) $auction['winner_team_id'];
			if ($wid > 0) {
				$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $wid);
				$name = isset($team['team_name']) ? $team['team_name'] : '';
				return array('team_id' => $wid, 'team_name' => $name);
			}
		}
		return $lead;
	}

	public static function getRankedTeamBids(WebSoccer $websoccer, DbConnection $db, $auctionId) {
		$sql = 'SELECT B.id, B.team_id, B.user_id, B.amount FROM player_auction_bid AS B '
			. 'INNER JOIN (SELECT team_id, MAX(amount) AS ma FROM player_auction_bid WHERE auction_id = %d GROUP BY team_id) AS X '
			. 'ON B.team_id = X.team_id AND B.amount = X.ma AND B.auction_id = %d '
			. 'ORDER BY B.amount DESC, B.id ASC';
		$q = sprintf($sql, (int) $auctionId, (int) $auctionId);
		$res = $db->executeQuery($q);
		$seen = array();
		$ranked = array();
		while ($row = $res->fetch_array()) {
			$tid = (int) $row['team_id'];
			if (isset($seen[$tid])) {
				continue;
			}
			$seen[$tid] = true;
			$ranked[] = $row;
		}
		$res->free();
		return $ranked;
	}

	public static function activateScheduledAuctions(WebSoccer $websoccer, DbConnection $db) {
		$now = getNowAsTimestamp();
		$db->queryUpdate(
			array('status' => 'active'),
			'player_auction',
			"status = 'scheduled' AND start_ts <= %d AND end_ts > %d",
			array($now, $now)
		);
	}

	public static function refundCancelledAuctionEscrows(WebSoccer $websoccer, DbConnection $db) {
		$result = $db->querySelect('*', 'player_auction', "status = 'cancelled' AND escrow_team_id IS NOT NULL AND escrow_amount IS NOT NULL AND escrow_amount > 0");
		while ($row = $result->fetch_array()) {
			self::refundEscrowRow($websoccer, $db, $row);
		}
		$result->free();
	}

	private static function refundEscrowRow(WebSoccer $websoccer, DbConnection $db, array $auction) {
		$teamId = (int) $auction['escrow_team_id'];
		$amount = (int) $auction['escrow_amount'];
		if ($teamId < 1 || $amount < 1) {
			return;
		}
		$sender = getMessage('player_auction_bank_sender');
		BankAccountDataService::creditAmount($websoccer, $db, $teamId, $amount, 'player_auction_escrow_refund', $sender);
		$db->queryUpdate(
			array(
				'escrow_team_id' => '',
				'escrow_amount' => '0',
				'escrow_user_id' => '',
			),
			'player_auction',
			'id = %d',
			(int) $auction['id']
		);
	}

	public static function processEndedAuctions(WebSoccer $websoccer, DbConnection $db) {
		$now = getNowAsTimestamp();
		$result = $db->querySelect('*', 'player_auction', "status = 'active' AND end_ts < %d", $now);
		while ($row = $result->fetch_array()) {
			self::settleAuction($websoccer, $db, $row);
		}
		$result->free();
	}

	public static function settleAuction(WebSoccer $websoccer, DbConnection $db, array $auction) {
		$auctionId = (int) $auction['id'];
		$ranked = self::getRankedTeamBids($websoccer, $db, $auctionId);
		if (!count($ranked)) {
			self::refundEscrowRow($websoccer, $db, $auction);
			$db->queryUpdate(
				array('status' => 'ended_unsold', 'processed_ts' => (string) getNowAsTimestamp()),
				'player_auction',
				'id = %d',
				$auctionId
			);
			return;
		}

		$disqualified = array();
		$sender = getMessage('player_auction_bank_sender');
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $auction['player_id']);
		if (!isset($player['player_id'])) {
			self::refundEscrowRow($websoccer, $db, $auction);
			$db->queryUpdate(
				array('status' => 'ended_unsold', 'processed_ts' => (string) getNowAsTimestamp(), 'admin_note' => 'player missing'),
				'player_auction',
				'id = %d',
				$auctionId
			);
			return;
		}

		foreach ($ranked as $cand) {
			$teamId = (int) $cand['team_id'];
			$userId = (int) $cand['user_id'];
			$amount = (int) $cand['amount'];
			if (isset($disqualified[$teamId])) {
				continue;
			}

			$auction = self::getAuctionById($websoccer, $db, $auctionId);
			$isEscrow = ((int) $auction['escrow_team_id'] === $teamId
				&& (int) $auction['escrow_amount'] === $amount);

			if ($isEscrow) {
				$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
				if (!isset($team['team_id']) || (int) $team['team_budget'] < 0) {
					self::refundEscrowRow($websoccer, $db, $auction);
					$disqualified[$teamId] = true;
					continue;
				}
			} else {
				$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
				if (!isset($team['team_id']) || (int) $team['team_budget'] < $amount) {
					$disqualified[$teamId] = true;
					continue;
				}
				BankAccountDataService::debitAmount($websoccer, $db, $teamId, $amount, 'player_auction_escrow_debit', $sender);
			}

			$maxSquad = self::getMaxSquadPlayers();
			$size = TeamsDataService::getTeamSize($websoccer, $db, $teamId);
			if ($size + 1 > $maxSquad) {
				if ($isEscrow) {
					self::refundEscrowRow($websoccer, $db, self::getAuctionById($websoccer, $db, $auctionId));
				} else {
					BankAccountDataService::creditAmount($websoccer, $db, $teamId, $amount, 'player_auction_escrow_refund', $sender);
				}
				$disqualified[$teamId] = true;
				continue;
			}

			self::completeWinnerTransfer($websoccer, $db, $auction, $player, $teamId, $userId, $amount);
			return;
		}

		$auction = self::getAuctionById($websoccer, $db, $auctionId);
		self::refundEscrowRow($websoccer, $db, $auction);
		$db->queryUpdate(
			array('status' => 'ended_unsold', 'processed_ts' => (string) getNowAsTimestamp()),
			'player_auction',
			'id = %d',
			$auctionId
		);
		self::notifyAuctionEndedLosers($websoccer, $db, $auctionId, $player, 0, 0);
	}

	private static function completeWinnerTransfer(WebSoccer $websoccer, DbConnection $db, array $auction, array $player, $winnerTeamId, $winnerUserId, $winAmount) {
		$auctionId = (int) $auction['id'];
		$playerId = (int) $player['player_id'];
		$playerName = strlen($player['player_pseudonym']) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];
		// For insolvency auctions the player may already be removed from the squad (`spieler.verein_id` emptied),
		// so we must credit the stored seller_team_id from the auction row.
		$sellerClubId = 0;
		if (isset($auction['seller_team_id']) && (int) $auction['seller_team_id'] > 0) {
			$sellerClubId = (int) $auction['seller_team_id'];
		} elseif (isset($player['team_id']) && (int) ($player['team_id'] ?? 0) > 0) {
			$sellerClubId = (int) $player['team_id'];
		}

		$completionPayload = array();
		$completionEventId = 0;
		TransferCompletionService::begin($db);
		try {
		if ($sellerClubId > 0) {
			$buyerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $winnerTeamId);
			$buyerName = isset($buyerTeam['team_name']) ? $buyerTeam['team_name'] : '';
			BankAccountDataService::creditAmount($websoccer, $db, $sellerClubId, $winAmount, 'player_auction_seller_fee', $buyerName);
		}

		$db->queryUpdate(
			array(
				'transfermarkt' => '0',
				'transfer_start' => '0',
				'transfer_ende' => '0',
				'verein_id' => (string) $winnerTeamId,
				'vertrag_spiele' => (string) $auction['contract_matches'],
				'vertrag_gehalt' => (string) $auction['contract_salary'],
				'vertrag_torpraemie' => (string) $auction['contract_goalbonus'],
				'vertrag_einsatzpraemie' => (string) (isset($auction['contract_appearance_bonus']) ? $auction['contract_appearance_bonus'] : 0),
				'vertrag_vorlagenpraemie' => (string) (isset($auction['contract_assist_bonus']) ? $auction['contract_assist_bonus'] : 0),
				'vertrag_titelpraemie' => (string) (isset($auction['contract_title_bonus']) ? $auction['contract_title_bonus'] : 0),
				'vertrag_zu_null_praemie' => (string) (isset($auction['contract_clean_sheet_bonus']) ? $auction['contract_clean_sheet_bonus'] : 0),
				'vertrag_ausstiegsklausel' => (string) (isset($auction['contract_release_clause']) ? $auction['contract_release_clause'] : 0),
			),
			'spieler',
			'id = %d',
			$playerId
		);
		if (class_exists('PlayerTransferLockService')) {
			PlayerTransferLockService::applyAfterPermanentTransfer($db, $playerId);
		}

		if (class_exists('PlayerConfidenceService') && $sellerClubId > 0 && $winnerTeamId > 0) {
			PlayerConfidenceService::onTransferBetweenClubs($db, $playerId, $sellerClubId, $winnerTeamId, FALSE);
		}

		$logcolumns = array(
			'spieler_id' => (string) $playerId,
			'seller_user_id' => (isset($player['team_user_id']) && !empty($player['team_user_id'])) ? (string) $player['team_user_id'] : '',
			'seller_club_id' => $sellerClubId > 0 ? (string) $sellerClubId : '',
			'buyer_user_id' => (string) $winnerUserId,
			'buyer_club_id' => (string) $winnerTeamId,
			'datum' => (string) getNowAsTimestamp(),
			'bid_id' => '0',
			'directtransfer_amount' => (string) $winAmount,
		);
		$db->queryInsert($logcolumns, 'transfer');
		$transferId = (int) $db->getLastInsertedId();
		$completionPayload = array(
			'transfer_id' => $transferId,
			'player_id' => $playerId,
			'player_name' => $playerName,
			'seller_user_id' => !empty($player['team_user_id']) ? (int) $player['team_user_id'] : 0,
			'seller_club_id' => $sellerClubId,
			'buyer_user_id' => $winnerUserId,
			'buyer_club_id' => $winnerTeamId,
			'amount' => $winAmount,
			'is_loan' => false,
			'source' => 'player_auction',
			'source_id' => $auctionId,
			'seller_team_name' => (string) (isset($player['team_name']) ? $player['team_name'] : ''),
			'buyer_team_name' => (string) (isset($buyerTeam['team_name']) ? $buyerTeam['team_name'] : ''),
			'publish_news' => true,
			'award_users' => true,
			'mark_social_accepted' => false,
			'publish_external_forum' => true
		);
		$completionEventId = TransferCompletionService::storeRequired($db, $completionPayload);

		$db->queryUpdate(
			array(
				'status' => 'processed',
				'processed_ts' => (string) getNowAsTimestamp(),
				'winner_team_id' => (string) $winnerTeamId,
				'winner_user_id' => (string) $winnerUserId,
				'winner_amount' => (string) $winAmount,
				'escrow_team_id' => '',
				'escrow_amount' => '0',
				'escrow_user_id' => '',
			),
			'player_auction',
			'id = %d',
			$auctionId
		);
		TransferCompletionService::commit($db);
		} catch (Throwable $e) {
			TransferCompletionService::rollback($db);
			throw $e;
		}
		TransferCompletionService::dispatchAfterCommit($websoccer, $db, $completionEventId, $completionPayload);

		$amountLabel = number_format($winAmount, 0, ',', ' ') . ' ' . getConfig('game_currency');
		NotificationsDataService::createNotification($websoccer, $db, $winnerUserId,
			'player_auction_notify_won', array('player' => $playerName, 'amount' => $amountLabel),
			'transfermarket', 'transfer-auction-detail', 'id=' . $auctionId);

		self::notifyAuctionEndedLosers($websoccer, $db, $auctionId, $player, $winnerTeamId, $winnerUserId);
	}

	private static function notifyAuctionEndedLosers(WebSoccer $websoccer, DbConnection $db, $auctionId, array $player, $winnerTeamId, $winnerUserId) {
		$playerName = strlen($player['player_pseudonym']) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'];
		$result = $db->querySelect('DISTINCT user_id, team_id', 'player_auction_bid', 'auction_id = %d', $auctionId);
		$seen = array();
		while ($row = $result->fetch_array()) {
			$uid = (int) $row['user_id'];
			$tid = (int) $row['team_id'];
			if ($uid < 1 || isset($seen[$uid])) {
				continue;
			}
			if ($tid === (int) $winnerTeamId && $uid === (int) $winnerUserId) {
				continue;
			}
			$seen[$uid] = true;
			NotificationsDataService::createNotification($websoccer, $db, $uid,
				'player_auction_notify_lost', array('player' => $playerName),
				'transfermarket', 'transfer-auction-detail', 'id=' . $auctionId);
		}
		$result->free();
	}

	public static function placeBid(WebSoccer $websoccer, DbConnection $db, $userId, $clubId, $auctionId, $amount) {
		if (!self::isEnabled()) {
			throw new Exception(getMessage('player_auction_err_disabled'));
		}
		if ($clubId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}
		if (class_exists('AiTransferIntegrationService')) {
			AiTransferIntegrationService::assertClubMayBidOnAuction($db, (int) $clubId);
		}

		// Insolvent clubs may not place auction bids (transfers are blocked for them).
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($db, (int) $clubId)) {
			throw new Exception(getMessage('player_auction_err_finanzordnung_insolvency_active'));
		}

		$auction = self::getAuctionById($websoccer, $db, $auctionId);
		if (!$auction) {
			throw new Exception(getMessage('player_auction_err_not_found'));
		}
		if ($auction['status'] !== 'active') {
			throw new Exception(getMessage('player_auction_err_not_active'));
		}
		$now = getNowAsTimestamp();
		if ($now < (int) $auction['start_ts'] || $now >= (int) $auction['end_ts']) {
			throw new Exception(getMessage('player_auction_err_time'));
		}
		$amount = (int) $amount;
		if ($amount < 1 || $amount != round($amount)) {
			throw new Exception(getMessage('player_auction_err_whole_amount'));
		}
		$high = self::getCurrentHighAmount($websoccer, $db, $auctionId);
		$range = self::getBidAmountRange($auction, $high);
		if ($amount < $range['min']) {
			throw new Exception(getMessage('player_auction_err_underbid', array($range['min'])));
		}
		if ($amount > $range['max']) {
			throw new Exception(getMessage('player_auction_err_overbid', array($range['max'])));
		}

		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $auction['player_id']);
		if (!isset($player['player_id'])) {
			throw new Exception(getMessage('player_auction_err_player'));
		}
		if ((int) $player['team_id'] === (int) $clubId) {
			throw new Exception(getMessage('player_auction_err_own_player'));
		}

		$prevTeam = strlen($auction['escrow_team_id']) ? (int) $auction['escrow_team_id'] : 0;
		$prevAmount = strlen($auction['escrow_amount']) ? (int) $auction['escrow_amount'] : 0;
		$prevUser = strlen($auction['escrow_user_id']) ? (int) $auction['escrow_user_id'] : 0;
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
		$availableBudget = (int) $team['team_budget'] + ($prevTeam === (int) $clubId ? $prevAmount : 0);
		if ($availableBudget < $amount) {
			throw new Exception(getMessage('player_auction_err_budget'));
		}
		$maxSquad = self::getMaxSquadPlayers();
		$size = TeamsDataService::getTeamSize($websoccer, $db, $clubId);
		if ($size + 1 > $maxSquad) {
			throw new Exception(getMessage('player_auction_err_squad_full', array($maxSquad)));
		}

		$sender = getMessage('player_auction_bank_sender');
		if ($prevTeam > 0 && $prevAmount > 0) {
			BankAccountDataService::creditAmount($websoccer, $db, $prevTeam, $prevAmount, 'player_auction_escrow_refund', $sender);
		}

		BankAccountDataService::debitAmount($websoccer, $db, $clubId, $amount, 'player_auction_escrow_debit', $sender);

		$db->queryInsert(
			array(
				'auction_id' => (string) $auctionId,
				'team_id' => (string) $clubId,
				'user_id' => (string) $userId,
				'amount' => (string) $amount,
				'created_ts' => (string) $now,
			),
			'player_auction_bid'
		);

		$auctionUpdate = array(
				'escrow_team_id' => (string) $clubId,
				'escrow_amount' => (string) $amount,
				'escrow_user_id' => (string) $userId,
			);
		if (self::getAuctionType($auction) === 'hold24') {
			$holdHours = max(1, min(72, (int) ($auction['hold_hours'] ?? 24)));
			$auctionUpdate['hold_started_ts'] = (string) $now;
			$auctionUpdate['end_ts'] = (string) ($now + $holdHours * 3600);
		}
		$db->queryUpdate(
			$auctionUpdate,
			'player_auction',
			'id = %d',
			$auctionId
		);

		if ($prevTeam > 0 && $prevTeam !== (int) $clubId && $prevUser > 0) {
			NotificationsDataService::createNotification($websoccer, $db, $prevUser,
				'player_auction_notify_outbidden', array('player' => (strlen($player['player_pseudonym']) ? $player['player_pseudonym'] : $player['player_firstname'] . ' ' . $player['player_lastname'])),
				'transfermarket', 'transfer-auction-detail', 'id=' . $auctionId);
		}
	}

	public static function getUserBidRowsForAuction(WebSoccer $websoccer, DbConnection $db, $auctionId, $userId) {
		$result = $db->querySelect('*', 'player_auction_bid', 'auction_id = %d AND user_id = %d ORDER BY id DESC', array($auctionId, $userId));
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	/** @return array<string> */
	public static function getOpenAuctionStatuses() {
		return array('active', 'scheduled', 'paused');
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function getActiveAuctionForPlayer(WebSoccer $websoccer, DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if (!self::isEnabled() || $playerId < 1) {
			return null;
		}
		$statuses = self::getOpenAuctionStatuses();
		$inList = "'" . implode("','", $statuses) . "'";
		$result = $db->querySelect(
			'id, player_id, status, end_ts',
			'player_auction',
			'player_id = %d AND status IN (' . $inList . ')',
			$playerId,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	public static function removeFromTransferMarket(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return;
		}
		$db->queryUpdate(
			array(
				'transfermarkt' => '0',
				'transfer_start' => '0',
				'transfer_ende' => '0',
				'transfer_mindestgebot' => '0',
			),
			'spieler',
			'id = %d',
			$playerId
		);
	}

	/**
	 * Spieler mit laufender Spieler-Auktion nicht als „ablösefrei“ auf dem Transfermarkt listen.
	 */
	public static function purgeTransferMarketListingsForOpenAuctions(WebSoccer $websoccer, DbConnection $db) {
		if (!self::isEnabled()) {
			return;
		}
		$statuses = self::getOpenAuctionStatuses();
		$inList = "'" . implode("','", $statuses) . "'";
		$db->queryUpdate(
			array(
				'transfermarkt' => '0',
				'transfer_start' => '0',
				'transfer_ende' => '0',
				'transfer_mindestgebot' => '0',
			),
			'spieler',
			'transfermarkt = \'1\' AND id IN (SELECT player_id FROM player_auction WHERE status IN (' . $inList . '))',
			array()
		);
	}

	/**
	 * SQL-Ausschluss für Transferlisten-Abfragen (alias P).
	 */
	public static function appendExcludeOpenAuctionsSql($whereCondition) {
		if (!self::isEnabled()) {
			return $whereCondition;
		}
		// Nicht verkaufte Auktionsware bleibt im Auktionsarchiv und darf nicht
		// automatisch als frei verpflichtbarer Spieler auftauchen.
		$statuses = array_merge(self::getOpenAuctionStatuses(), array('ended_unsold'));
		$inList = "'" . implode("','", $statuses) . "'";
		return $whereCondition
			. ' AND P.id NOT IN (SELECT player_id FROM player_auction WHERE status IN (' . $inList . '))';
	}
}

?>
