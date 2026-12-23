<?php
/**
 * Phase 2: Eingehende Direktangebote an KI-Vereine (Verkäufer) — annehmen/ablehnen, nicht blind.
 */
class AiTransferNegotiationService {

	/**
	 * Alle offenen User-Angebote an KI-Vereine (unabhängig vom Club-Tick).
	 *
	 * @return array{accepted:int,rejected:int}
	 */
	public static function processAllPendingIncomingOffers(WebSoccer $websoccer, DbConnection $db) {
		return self::_processIncomingOffers($websoccer, $db, 0);
	}

	/**
	 * Offene Verhandlungen, bei denen ein KI-Verein Käufer ist und der
	 * verkaufende Verein bereits zugestimmt hat. Diese Angebote liegen nicht im
	 * normalen "incoming to AI seller"-Pfad, müssen aber trotzdem Vertragsangebot
	 * und Abschluss erhalten.
	 *
	 * @return array{accepted:int,rejected:int,countered:int,completed:int,errors:int}
	 */
	public static function processAllPendingAiBuyerOffers(WebSoccer $websoccer, DbConnection $db) {
		$out = array('accepted' => 0, 'rejected' => 0, 'countered' => 0, 'completed' => 0, 'errors' => 0);
		if (!getConfig('transferoffers_enabled') || !class_exists('DirectTransfersDataService')) {
			return $out;
		}
		$systemUserId = class_exists('AiTransferMarketService') ? AiTransferMarketService::aiSystemUserId($db) : 0;
		if ($systemUserId < 1) {
			return $out;
		}
		$limit = AiTransferConfigService::incomingOffersPerRun();
		$sql = 'SELECT O.* FROM `transfer_offer` AS O'
			. ' INNER JOIN verein AS S ON S.id = O.sender_club_id AND COALESCE(NULLIF(S.user_id_actual,0),S.user_id,0)=0'
			. ' INNER JOIN verein AS R ON R.id = O.receiver_club_id'
			. ' INNER JOIN liga AS LS ON LS.id = S.liga_id'
			. ' INNER JOIN liga AS LR ON LR.id = R.liga_id'
			. " WHERE O.sender_user_id = " . (int) $systemUserId
			. " AND COALESCE(LS.visibility_mode,'active') <> 'disabled' AND COALESCE(LS.public_transfer_access,1) = 1"
			. " AND COALESCE(LR.visibility_mode,'active') <> 'disabled' AND COALESCE(LR.public_transfer_access,1) = 1"
			. " AND O.rejected_date = 0 AND O.admin_approval_pending = '0'"
			. " AND O.club_status = 'accepted'"
			. " AND O.player_status IN ('negotiating','rejected_terms','accepted')"
			. " ORDER BY O.club_accepted_at ASC, O.submitted_date ASC LIMIT " . max(1, (int) $limit);
		$q = @$db->connection->query($sql);
		if (!$q) {
			return $out;
		}
		while ($offer = $q->fetch_array()) {
			$offerId = (int) ($offer['id'] ?? 0);
			if ($offerId < 1 || !self::_isAiBuyerOffer($websoccer, $db, $offer)) {
				continue;
			}
			$result = self::settleAiBuyerOffer($websoccer, $db, $offerId);
			$status = (string) ($result['status'] ?? '');
			if ($status === 'completed' || $status === 'admin_pending') {
				$out['completed']++;
				self::_log($db, (int) ($offer['sender_club_id'] ?? 0), (int) ($offer['player_id'] ?? 0), 'ai_buyer_completed', 'offer=' . $offerId, (int) ($offer['offer_amount'] ?? 0));
			} elseif ($status === 'player_rejected') {
				$out['rejected']++;
				self::_log($db, (int) ($offer['sender_club_id'] ?? 0), (int) ($offer['player_id'] ?? 0), 'ai_buyer_player_reject', substr((string) ($result['message'] ?? ''), 0, 120), (int) ($offer['offer_amount'] ?? 0));
			} elseif ($status === 'accepted') {
				$out['accepted']++;
			} elseif ($status === 'error') {
				$out['errors']++;
				self::_log($db, (int) ($offer['sender_club_id'] ?? 0), (int) ($offer['player_id'] ?? 0), 'ai_buyer_error', substr((string) ($result['message'] ?? 'unknown'), 0, 120), (int) ($offer['offer_amount'] ?? 0));
			}
		}
		$q->free();
		return $out;
	}

	/**
	 * @return array{accepted:int,rejected:int}
	 */
	public static function processIncomingOffers(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile) {
		return self::_processIncomingOffers($websoccer, $db, (int) $clubId, $profile);
	}

	/**
	 * @param array<string,mixed>|null $profileOnly
	 * @return array{accepted:int,rejected:int,countered:int,completed:int,errors:int}
	 */
	private static function _processIncomingOffers(WebSoccer $websoccer, DbConnection $db, $clubIdFilter = 0, $profileOnly = null) {
		$out = array('accepted' => 0, 'rejected' => 0, 'countered' => 0, 'completed' => 0, 'errors' => 0);
		if (!getConfig('transferoffers_enabled') || !class_exists('DirectTransfersDataService')) {
			return $out;
		}
		$clubIdFilter = (int) $clubIdFilter;
		if ($clubIdFilter > 0 && !AiTransferClubGuard::isAiControlledClub($db, $clubIdFilter, $websoccer)) {
			return $out;
		}
		$limit = AiTransferConfigService::incomingOffersPerRun();
		$maxAgeDays = AiTransferConfigService::incomingOfferMaxAgeDays();
		$expireBeforeTs = getNowAsTimestamp() - ($maxAgeDays * 86400);
		$sql = 'SELECT O.* FROM `transfer_offer` AS O'
			. ' INNER JOIN verein AS S ON S.id = O.sender_club_id'
			. ' INNER JOIN verein AS R ON R.id = O.receiver_club_id AND COALESCE(NULLIF(R.user_id_actual,0),R.user_id,0)=0'
			. ' INNER JOIN liga AS LS ON LS.id = S.liga_id'
			. ' INNER JOIN liga AS LR ON LR.id = R.liga_id'
			. " WHERE O.rejected_date = 0 AND O.admin_approval_pending = '0'"
			. " AND COALESCE(LS.visibility_mode,'active') <> 'disabled' AND COALESCE(LS.public_transfer_access,1) = 1"
			. " AND COALESCE(LR.visibility_mode,'active') <> 'disabled' AND COALESCE(LR.public_transfer_access,1) = 1"
			. " AND O.club_status IN ('draft','reviewing','countered','accepted')";
		if ($clubIdFilter > 0) {
			$sql .= ' AND O.receiver_club_id = ' . $clubIdFilter;
		}
		$sql .= ' ORDER BY O.submitted_date ASC, O.offer_amount DESC LIMIT ' . $limit;
		$q = @$db->connection->query($sql);
		if (!$q) {
			return $out;
		}
		while ($offer = $q->fetch_array()) {
			$offerId = (int) ($offer['id'] ?? 0);
			$clubId = (int) ($offer['receiver_club_id'] ?? 0);
			if ($offerId < 1 || $clubId < 1) {
				continue;
			}
			$submittedTs = (int) ($offer['submitted_date'] ?? 0);
			if ($submittedTs > 0 && $submittedTs < $expireBeforeTs) {
				$db->queryUpdate(array(
					'rejected_date' => (string) getNowAsTimestamp(),
					'rejected_message' => 'Automatisch beendet: Angebot war zu lange offen.',
					'club_status' => 'rejected',
					'rejection_code' => 'expired',
				), 'transfer_offer', 'id = %d', $offerId);
				$out['rejected']++;
				self::_log($db, $clubId, (int) ($offer['player_id'] ?? 0), 'incoming_reject', 'reject_timeout', (int) ($offer['offer_amount'] ?? 0));
				self::_recordOfferProcess($db, $offer, 'cancelled', 'reject_timeout', 'Das Angebot wurde automatisch beendet, weil es zu lange unbeantwortet war.');
				self::_notifySenderOfDecision($websoccer, $db, $offer, false);
				continue;
			}
			if (!AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$isAiBuyer = self::_isAiBuyerOffer($websoccer, $db, $offer);
			if ($isAiBuyer && (string) ($offer['club_status'] ?? '') === 'accepted') {
				$result = self::settleAiBuyerOffer($websoccer, $db, $offerId);
				if (($result['status'] ?? '') === 'completed' || ($result['status'] ?? '') === 'admin_pending') {
					$out['completed']++;
				} elseif (($result['status'] ?? '') === 'error') {
					$out['errors']++;
				} else {
					$out['accepted']++;
				}
				continue;
			}
			if ($isAiBuyer && (string) ($offer['club_status'] ?? '') === 'countered') {
				$result = self::settleAiBuyerOffer($websoccer, $db, $offerId);
				if (($result['status'] ?? '') === 'completed' || ($result['status'] ?? '') === 'admin_pending') {
					$out['completed']++;
				} elseif (($result['status'] ?? '') === 'accepted') {
					$out['accepted']++;
				} elseif (($result['status'] ?? '') === 'error') {
					$out['errors']++;
				}
				continue;
			}
			// An AI seller must wait for the human buyer to accept or revise its
			// counteroffer. Re-processing the offer must never accept the seller's
			// own counter automatically.
			if (!$isAiBuyer && (string) ($offer['club_status'] ?? '') === 'countered') {
				continue;
			}
			if (self::_isAcceptedTransferRoomOffer($db, $offerId)) {
				if (class_exists('TransferNegotiationService') && TransferNegotiationService::ensureTransferRoomClubAccepted($websoccer, $db, $offerId)) {
					$result = $isAiBuyer ? self::settleAiBuyerOffer($websoccer, $db, $offerId) : array('status' => 'accepted');
					if (($result['status'] ?? '') === 'completed' || ($result['status'] ?? '') === 'admin_pending') {
						$out['completed']++;
					} else {
						$out['accepted']++;
					}
					self::_log($db, $clubId, (int) ($offer['player_id'] ?? 0), 'incoming_accept', 'transferroom_offer=' . $offerId, (int) ($offer['offer_amount'] ?? 0));
					self::_recordOfferProcess($db, $offer, (($result['status'] ?? '') === 'completed') ? 'completed' : 'accepted', 'transferroom_offer_accepted', 'Das Angebot passt zu einem zuvor bestätigten TransferRoom-Vorschlag.');
				}
				continue;
			}
			$profile = ($profileOnly !== null && $clubIdFilter > 0)
				? $profileOnly
				: AiTransferClubProfileService::ensureProfile($db, $clubId);
			$decision = self::_evaluateIncomingOffer($db, $clubId, $offer, $profile);
			if ($decision === 'accept') {
				$soldPlayerId = (int) ($offer['player_id'] ?? 0);
				$soldRow = null;
				if ($soldPlayerId > 0) {
					$pr = $db->querySelect(
						'id,verein_id,marktwert,w_staerke,age,position_main',
						'spieler',
						'id = %d AND verein_id = %d',
						array($soldPlayerId, $clubId),
						1
					);
					$soldRow = $pr ? $pr->fetch_array() : null;
					if ($pr) {
						$pr->free();
					}
				}
				if (class_exists('TransferNegotiationService') && TransferNegotiationService::acceptClub($websoccer, $db, $offerId, 0)) {
					if (!class_exists('AiTransferCoreSquadService')) {
						$corePath = dirname(__FILE__) . '/AiTransferCoreSquadService.class.php';
						if (is_file($corePath)) require_once $corePath;
					}
					if ($soldRow && class_exists('AiTransferCoreSquadService')) {
						$core = AiTransferCoreSquadService::getPlayerStatus($db, $clubId, $soldRow);
						AiTransferCoreSquadService::reserveCoreSale($db, $clubId, $soldPlayerId, $core, (int) ($offer['offer_amount'] ?? 0));
					}
					$result = $isAiBuyer ? self::settleAiBuyerOffer($websoccer, $db, $offerId) : array('status' => 'accepted');
					if (($result['status'] ?? '') === 'completed' || ($result['status'] ?? '') === 'admin_pending') {
						$out['completed']++;
					} else {
						$out['accepted']++;
					}
					self::_log($db, $clubId, $soldPlayerId, 'incoming_accept', 'offer=' . $offerId, (int) ($offer['offer_amount'] ?? 0));
					self::_recordOfferProcess($db, $offer, (($result['status'] ?? '') === 'completed') ? 'completed' : 'accepted', 'offer_accepted', 'Das Angebot erfüllt die sportliche und finanzielle Verkaufsbewertung des Vereins.');
				}
			} else {
				$canImprove = ((string) $decision === 'reject_low_offer');
				if ($canImprove && $isAiBuyer && class_exists('TransferNegotiationService')) {
					if (TransferNegotiationService::requestImprovedClubOffer($websoccer, $db, $offerId, 0, 'club_ai', (string) $decision, "Nach Prüfung akzeptieren wir nur angepasste Konditionen.")) {
						if (self::_aiBuyerCanAffordOffer($websoccer, $db, $offerId)) {
							$result = self::settleAiBuyerOffer($websoccer, $db, $offerId);
							if (($result['status'] ?? '') === 'completed' || ($result['status'] ?? '') === 'admin_pending') {
								$out['completed']++;
							} else {
								$out['accepted']++;
							}
							self::_log($db, $clubId, (int) ($offer['player_id'] ?? 0), 'incoming_accept_counter', $decision, (int) ($offer['offer_amount'] ?? 0));
							self::_recordOfferProcess($db, $offer, (($result['status'] ?? '') === 'completed') ? 'completed' : 'accepted', 'counter_accepted', 'Nach angepassten Konditionen konnte der Verein dem Angebot zustimmen.');
						} else {
							$out['countered']++;
							self::_log($db, $clubId, (int) ($offer['player_id'] ?? 0), 'incoming_counter_wait_budget', $decision, (int) ($offer['offer_amount'] ?? 0));
							self::_recordOfferProcess($db, $offer, 'negotiation', 'counter_wait_budget', 'Die Ablöse ist grundsätzlich verhandelbar, aber der Käufer muss die angepassten Konditionen noch finanzieren.');
						}
						continue;
					}
				}
				if ($canImprove && class_exists('TransferNegotiationService')
						&& TransferNegotiationService::requestImprovedClubOffer($websoccer, $db, $offerId, 0, 'club_ai', (string) $decision, "Nach Prüfung können wir Ihr Angebot noch nicht annehmen.\n\nDie angebotenen Konditionen liegen unter unseren Vorstellungen.")) {
					$out['countered']++;
					self::_log($db, $clubId, (int) ($offer['player_id'] ?? 0), 'incoming_counter', $decision, (int) ($offer['offer_amount'] ?? 0));
					self::_recordOfferProcess($db, $offer, 'negotiation', 'counter_offer_requested', 'Der Spieler ist nicht grundsätzlich unverkäuflich, die angebotene Ablöse liegt aber unter der geforderten Schmerzgrenze.');
					self::_notifySenderOfDecision($websoccer, $db, $offer, false);
					continue;
				}
				$db->queryUpdate(array(
					'rejected_date' => (string) getNowAsTimestamp(),
					'club_status' => 'rejected',
					'rejection_code' => (string) $decision,
					'rejected_allow_alternative' => '0',
				), 'transfer_offer', 'id = %d', $offerId);
				if (class_exists('TransferNegotiationService')) {
					TransferNegotiationService::addMessage($db, $offerId, TransferNegotiationService::PHASE_CLUB, 'club_ai', "Nach Prüfung können wir Ihr Angebot nicht annehmen.\n\nDer Spieler ist für uns aktuell sportlich nicht verzichtbar. Ein verbessertes Angebot ist für diese Verhandlung nicht vorgesehen.", (string) $decision, array('sender_club_id' => $clubId));
				}
				$out['rejected']++;
				self::_log($db, $clubId, (int) ($offer['player_id'] ?? 0), 'incoming_reject', $decision, (int) ($offer['offer_amount'] ?? 0));
				self::_recordOfferProcess($db, $offer, 'cancelled', (string) $decision, self::_decisionExplanation((string) $decision));
				self::_notifySenderOfDecision($websoccer, $db, $offer, false);
			}
		}
		$q->free();
		return $out;
	}

	public static function settleAiBuyerOffer(WebSoccer $websoccer, DbConnection $db, $offerId) {
		$offerId = (int) $offerId;
		if ($offerId < 1 || !class_exists('TransferNegotiationService')) {
			return array('status' => 'ignored');
		}
		$offer = TransferNegotiationService::getOffer($db, $offerId);
		if (!$offer || !self::_isAiBuyerOffer($websoccer, $db, $offer)) {
			return array('status' => 'ignored');
		}
		if (!self::_aiToAiCompletionSlotAvailable($db, $offer)) {
			return array('status' => 'waiting_market_slot', 'message' => 'Der KI-Markt hat sein heutiges Abschlussziel erreicht.');
		}
		try {
			if ((string) ($offer['club_status'] ?? '') !== 'accepted') {
				if (!TransferNegotiationService::acceptClub($websoccer, $db, $offerId, 0)) {
					return array('status' => 'error', 'message' => 'club_accept_failed');
				}
				$offer = TransferNegotiationService::getOffer($db, $offerId);
			}
			if (!$offer) {
				return array('status' => 'error', 'message' => 'offer_missing_after_accept');
			}
			if ((string) ($offer['player_status'] ?? '') === 'rejected_move') {
				return array('status' => 'player_rejected', 'message' => (string) ($offer['rejection_code'] ?? 'not_interested_in_move'));
			}
			if (!TransferNegotiationService::offerRequiresPlayerContract($offer)) {
				$blockReason = self::_aiBuyerCompletionBlockReason($websoccer, $db, $offer);
				if ($blockReason !== '') {
					self::_closeBlockedAiOffer($db, $offer, $blockReason);
					return array('status' => 'error', 'message' => $blockReason);
				}
				$status = TransferNegotiationService::complete($websoccer, $db, $offerId, (int) $offer['sender_user_id']);
				if ($status === 'completed') self::_logCompletedDecision($db, $offer, false);
				return array('status' => $status ? (string) $status : 'error', 'message' => $status ? '' : self::_completionFailedMessage($offer));
			}
			if ((string) ($offer['player_status'] ?? '') !== 'accepted') {
				$player = PlayersDataService::getPlayerById($websoccer, $db, (int) ($offer['player_id'] ?? 0));
				$terms = self::_aiContractTermsForOffer($offer, is_array($player) ? $player : array());
				$result = TransferNegotiationService::submitPlayerContract($websoccer, $db, $offerId, (int) $offer['sender_user_id'], $terms);
				if (empty($result['accepted'])) {
					return array('status' => 'player_rejected', 'message' => (string) ($result['code'] ?? ''));
				}
			}
			$offer = TransferNegotiationService::getOffer($db, $offerId);
			if (!$offer) {
				return array('status' => 'error', 'message' => 'angebot fehlt nach spielerverhandlung');
			}
			$blockReason = self::_aiBuyerCompletionBlockReason($websoccer, $db, $offer);
			if ($blockReason !== '') {
				self::_closeBlockedAiOffer($db, $offer, $blockReason);
				return array('status' => 'error', 'message' => $blockReason);
			}
			$status = TransferNegotiationService::complete($websoccer, $db, $offerId, (int) $offer['sender_user_id']);
			if ($status === 'completed') self::_logCompletedDecision($db, $offer, true);
			return array('status' => $status ? (string) $status : 'error', 'message' => $status ? '' : self::_completionFailedMessage($offer));
		} catch (Throwable $e) {
			return array('status' => 'error', 'message' => substr($e->getMessage(), 0, 180));
		}
	}

	private static function _isAiBuyerOffer(WebSoccer $websoccer, DbConnection $db, array $offer) {
		$senderClubId = (int) ($offer['sender_club_id'] ?? 0);
		if ($senderClubId < 1) {
			return false;
		}
		if (!AiTransferClubGuard::isAiControlledClub($db, $senderClubId, $websoccer)) {
			return false;
		}
		$systemUserId = class_exists('AiTransferMarketService') ? AiTransferMarketService::aiSystemUserId($db) : 0;
		return ((int) ($offer['sender_user_id'] ?? 0) === (int) $systemUserId && $systemUserId > 0);
	}

	private static function _aiBuyerCompletionBlockReason(WebSoccer $websoccer, DbConnection $db, array $offer) {
		$offerId = (int) ($offer['id'] ?? 0);
		$buyerClubId = (int) ($offer['sender_club_id'] ?? 0);
		$sellerClubId = (int) ($offer['receiver_club_id'] ?? 0);
		$playerId = (int) ($offer['player_id'] ?? 0);
		if ($offerId < 1 || $buyerClubId < 1 || $sellerClubId < 1 || $playerId < 1) {
			return 'abschluss blockiert: unvollständige Angebotsdaten';
		}
		$playerResult = $db->querySelect('verein_id,last_team_change_date', 'spieler', 'id = %d', $playerId, 1);
		$playerRow = $playerResult ? $playerResult->fetch_array() : null;
		if ($playerResult) $playerResult->free();
		if (!$playerRow || (int) ($playerRow['verein_id'] ?? 0) !== $sellerClubId) {
			return 'abschluss blockiert: Spieler gehört nicht mehr zum Verkäuferverein';
		}
		$sellerIsAi = AiTransferClubGuard::isAiControlledClub($db, $sellerClubId, $websoccer);
		if ($sellerIsAi && class_exists('PlayerTransferLockService')
			&& PlayerTransferLockService::isLocked($db, $playerId)) {
			return 'abschluss blockiert: Spielerwechsel-Sperre bis zur Winterpause oder zum Saisonende aktiv';
		}
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($db, $buyerClubId)) {
			return 'abschluss blockiert: Insolvenzverwaltung beim Käufer aktiv';
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($db, $buyerClubId)) {
			return 'abschluss blockiert: Financial-Fairplay-Sperre beim Käufer';
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($db, $buyerClubId)) {
			return 'abschluss blockiert: Sportgericht-Sperre beim Käufer';
		}
		$buyer = TeamsDataService::getTeamSummaryById($websoccer, $db, $buyerClubId);
		$seller = TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerClubId);
		if (!$buyer || !$seller) {
			return 'abschluss blockiert: Käufer- oder Verkäuferverein nicht gefunden';
		}
		return '';
	}

	private static function _completionFailedMessage(array $offer) {
		return 'abschluss fehlgeschlagen ohne Exception: angebot #' . (int) ($offer['id'] ?? 0)
			. ', käufer #' . (int) ($offer['sender_club_id'] ?? 0)
			. ', verkäufer #' . (int) ($offer['receiver_club_id'] ?? 0)
			. ', spieler #' . (int) ($offer['player_id'] ?? 0);
	}

	private static function _closeBlockedAiOffer(DbConnection $db, array $offer, $reason) {
		$offerId = (int) ($offer['id'] ?? 0);
		if ($offerId < 1) return;
		$db->queryUpdate(array(
			'rejected_date' => (string) getNowAsTimestamp(),
			'club_status' => 'rejected',
			'rejection_code' => 'ai_completion_blocked',
			'rejected_message' => substr((string) $reason, 0, 255),
		), 'transfer_offer', 'id = %d', $offerId);
	}

	private static function _logCompletedDecision(DbConnection $db, array $offer, $playerContractAccepted) {
		$buyerId = (int) ($offer['sender_club_id'] ?? 0);
		$playerId = (int) ($offer['player_id'] ?? 0);
		$latestReason = '';
		$q = @$db->connection->query("SELECT detail FROM `ai_transfer_activity` WHERE club_id=" . $buyerId
			. " AND player_id=" . $playerId . " AND action IN ('direct_offer','direct_loan_offer','transfer_list_bid') ORDER BY id DESC LIMIT 1");
		if ($q) {
			$row = $q->fetch_array();
			$latestReason = trim((string) ($row['detail'] ?? ''));
			$q->free();
		}
		$reason = array(
			'explanation' => $latestReason !== '' ? $latestReason : 'Sportlicher Kaderbedarf und positive Transferbewertung führten zum Abschluss.',
			'decision' => 'accepted',
			'seller_decision' => 'Der Verkäuferverein hat das Angebot angenommen.',
			'player_decision' => $playerContractAccepted
				? 'Der Spieler hat die angebotenen Vertragskonditionen angenommen.'
				: 'Für diesen Transfer war keine gesonderte Vertragsentscheidung erforderlich.',
			'amount' => (int) ($offer['offer_amount'] ?? 0),
			'installment_seasons' => max(1, (int) ($offer['installment_seasons'] ?? 1)),
			'loan' => ((string) ($offer['loan_enabled'] ?? '0') === '1') ? 1 : 0,
			'loan_fee' => (int) ($offer['loan_fee'] ?? 0),
		);
		$json = json_encode($reason, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$db->queryInsert(array(
			'club_id' => (string) $buyerId,
			'player_id' => (string) $playerId,
			'need_id' => '0',
			'request_id' => '0',
			'action_type' => 'transfer_completed',
			'decision' => 'accepted',
			'score' => '100',
			'reason_data' => $json === false ? '{}' : $json,
			'created_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_decisions');
		if (self::_sellerIsAi($db, (int) ($offer['receiver_club_id'] ?? 0))) {
			self::_log($db, $buyerId, $playerId, 'ai_ai_completed',
				'seller=' . (int) ($offer['receiver_club_id'] ?? 0) . ';offer=' . (int) ($offer['id'] ?? 0),
				(int) ($offer['offer_amount'] ?? 0));
		}
	}

	private static function _aiToAiCompletionSlotAvailable(DbConnection $db, array $offer) {
		if (!self::_sellerIsAi($db, (int) ($offer['receiver_club_id'] ?? 0))) return true;
		$target = AiTransferConfigService::aiToAiCompletionTargetToday();
		if ($target < 1) return false;
		$dayStart = strtotime('today', getNowAsTimestamp());
		$q = @$db->connection->query("SELECT COUNT(*) AS c FROM ai_transfer_activity WHERE action='ai_ai_completed' AND created_at >= " . (int) $dayStart);
		$row = $q ? $q->fetch_array() : null; if ($q) $q->free();
		return (int) ($row['c'] ?? 0) < $target;
	}

	private static function _sellerIsAi(DbConnection $db, $clubId) {
		if ($clubId < 1) return false;
		$r = $db->querySelect('COALESCE(NULLIF(user_id_actual,0),user_id,0) AS manager_id', 'verein', 'id = %d', $clubId, 1); $row = $r ? $r->fetch_array() : null; if ($r) $r->free();
		return (bool) $row && (int) ($row['manager_id'] ?? 0) < 1;
	}

	private static function _aiBuyerCanAffordOffer(WebSoccer $websoccer, DbConnection $db, $offerId) {
		$offer = TransferNegotiationService::getOffer($db, (int) $offerId);
		if (!$offer) {
			return false;
		}
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) ($offer['sender_club_id'] ?? 0));
		if (!$team) {
			return false;
		}
		$installments = max(1, (int) ($offer['installment_seasons'] ?? 1));
		$immediate = (int) ceil((int) ($offer['offer_amount'] ?? 0) / $installments);
		if ((string) ($offer['loan_enabled'] ?? '0') === '1') {
			$immediate += (int) ($offer['loan_fee'] ?? 0);
		}
		return ((int) ($team['team_budget'] ?? 0) >= $immediate);
	}

	private static function _aiContractTermsForOffer(array $offer, array $player) {
		$terms = array(
			'matches' => max(1, (int) ($offer['contract_matches'] ?? getConfig('transferoffers_contract_matches', 3))),
			'salary' => max(1000, (int) ($offer['contract_salary'] ?? 0)),
			'goal_bonus' => max(0, (int) ($offer['contract_goal_bonus'] ?? 0)),
			'appearance_bonus' => max(0, (int) ($offer['contract_appearance_bonus'] ?? 0)),
			'assist_bonus' => max(0, (int) ($offer['contract_assist_bonus'] ?? 0)),
			'title_bonus' => max(0, (int) ($offer['contract_title_bonus'] ?? 0)),
			'clean_sheet_bonus' => max(0, (int) ($offer['contract_clean_sheet_bonus'] ?? 0)),
			'release_clause' => max(0, (int) ($offer['contract_release_clause'] ?? 0)),
		);
		if (class_exists('DirectTransferOfferModel') && count($player)) {
			$demands = DirectTransferOfferModel::computeContractDemandsForPlayer($player);
			foreach ($terms as $key => $value) {
				$terms[$key] = max((int) $value, (int) ($demands[$key] ?? 0));
			}
			$terms['salary'] = (int) ceil($terms['salary'] * 1.05);
		}
		return $terms;
	}

	private static function _isAcceptedTransferRoomOffer(DbConnection $db, $offerId) {
		$offerId = (int) $offerId;
		if ($offerId < 1) {
			return false;
		}
		$q = @$db->connection->query(
			"SELECT id FROM `transferroom_interests` WHERE offer_id=" . $offerId
			. " AND status IN ('offer_created','completed') LIMIT 1"
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) {
			$q->free();
		}
		return (bool) $row;
	}

	/**
	 * @param array<string,mixed> $offer
	 */
	private static function _notifySenderOfDecision(WebSoccer $websoccer, DbConnection $db, array $offer, $accepted) {
		$senderUserId = (int) ($offer['sender_user_id'] ?? 0);
		$senderClubId = (int) ($offer['sender_club_id'] ?? 0);
		if ($senderUserId < 1 || !class_exists('NotificationsDataService') || !class_exists('PlayersDataService')) {
			return;
		}
		// AI-to-AI decisions belong in the admin log, never in a manager mailbox.
		if ($senderClubId < 1 || AiTransferClubGuard::isAiControlledClub($db, $senderClubId, $websoccer)) {
			return;
		}
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) ($offer['player_id'] ?? 0));
		if (!$player) {
			return;
		}
		$playerName = !empty($player['player_pseudonym'])
			? (string) $player['player_pseudonym']
			: trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
		$receiverTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) ($offer['receiver_club_id'] ?? 0));
		$receiverClubLabel = (is_array($receiverTeam) && !empty($receiverTeam['team_name']))
			? (string) $receiverTeam['team_name'] : getMessage('entity_club');
		if ($accepted) {
			NotificationsDataService::createNotification($websoccer, $db, $senderUserId, 'transferoffer_notification_executed',
				array('playername' => $playerName, 'ai_generated' => 1), 'transferoffer', 'transferoffers', 'tab=sent', $senderClubId);
		} else {
			NotificationsDataService::createNotification($websoccer, $db, $senderUserId, 'transferoffer_notification_rejected',
				array('playername' => $playerName, 'receiverclub' => $receiverClubLabel, 'ai_generated' => 1), 'transferoffer', 'transferoffers', 'tab=sent', $senderClubId);
		}
	}

	/**
	 * @param array<string,mixed> $offer transfer_offer row
	 * @param array<string,mixed> $profile
	 * @return string accept|reject_* 
	 */
	private static function _evaluateIncomingOffer(DbConnection $db, $clubId, array $offer, array $profile) {
		$playerId = (int) ($offer['player_id'] ?? 0);
		$amount = (int) ($offer['offer_amount'] ?? 0);
		$exchangeValue = 0;
		if (class_exists('DirectTransfersDataService')) {
			$bundle = DirectTransfersDataService::exchangeIdsFromOfferRow($offer);
			foreach ((array)($bundle['out'] ?? array()) as $exchangePlayerId) {
				$xr = $db->querySelect('marktwert,status,verein_id', 'spieler', 'id = %d', (int)$exchangePlayerId, 1);
				$xp = $xr ? $xr->fetch_array() : null; if ($xr) $xr->free();
				// Tauschspieler werden bewusst konservativ mit 70 % Marktwert
				// angerechnet: Die KI erkennt ihren Wert, verlangt aber keinen 1:1-Tausch.
				if ($xp && (string)($xp['status'] ?? '0') === '1' && (int)($xp['verein_id'] ?? 0) === (int)($offer['sender_club_id'] ?? 0)) {
					$exchangeValue += (int)round(max(0, (int)$xp['marktwert']) * 0.70);
				}
			}
		}
		$effectiveOfferValue = $amount + $exchangeValue;
		$r = $db->querySelect(
			'id,marktwert,w_staerke,age,position_main,position_second,position_third,unsellable,verein_id,vertrag_spiele,vertrag_gehalt,transfermarkt,potenzial,potenzial_band_min,potenzial_band_max,development_rate',
			'spieler',
			'id = %d AND verein_id = %d',
			array($playerId, (int) $clubId),
			1
		);
		$player = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$player) {
			return 'reject_no_player';
		}
		if ((string) ($player['unsellable'] ?? '0') === '1') {
			return 'reject_unsellable';
		}
		$isLoan = !empty($offer['loan_enabled']) && (string) $offer['loan_enabled'] === '1';
		if ($isLoan && class_exists('AiTransferLoanEvaluationService')) {
			$loanDecision = AiTransferLoanEvaluationService::evaluate(
				$db,
				(int) $clubId,
				(int) ($offer['sender_club_id'] ?? 0),
				$player,
				$offer,
				$profile
			);
			return !empty($loanDecision['accepted']) ? 'accept' : 'reject_' . (string) $loanDecision['code'];
		}
		$mv = max(1, (int) ($player['marktwert'] ?? 0));
		if (!class_exists('AiTransferCoreSquadService')) {
			$corePath = dirname(__FILE__) . '/AiTransferCoreSquadService.class.php';
			if (is_file($corePath)) require_once $corePath;
		}
		$coreStatus = class_exists('AiTransferCoreSquadService')
			? AiTransferCoreSquadService::getPlayerStatus($db, $clubId, $player)
			: array('tier' => 'normal', 'minimum_offer_pct' => 0);
		// Die drei wichtigsten Spieler werden nicht durch die KI verkauft.
		if ((string) ($coreStatus['tier'] ?? '') === 'core_top') {
			return 'reject_core_top';
		}
		$coreMinimum = (int) round($mv * ((int) ($coreStatus['minimum_offer_pct'] ?? 0) / 100));
		if ($coreMinimum > 0 && $effectiveOfferValue < $coreMinimum) {
			return 'reject_core_' . (string) ($coreStatus['tier'] ?? 'player');
		}
		if (!empty($coreStatus['protected'])
			&& !AiTransferCoreSquadService::mayAcceptCoreSale($db, $clubId, $coreStatus)) {
			return 'reject_core_sale_limit';
		}
		$strength = (int) ($player['w_staerke'] ?? 0);
		$captainId = self::_resolveCaptainId($db, $clubId);
		$protection = self::_saleProtectionReason($db, $clubId, $player, $profile, $captainId);
		$needAmount = self::_minimumAcceptedAmount($db, $mv, $player, $profile, $offer, $protection);
		if ($effectiveOfferValue < $needAmount) {
			return 'reject_low_offer';
		}
		if ($protection !== '' && $effectiveOfferValue < self::_protectedPlayerPainAmount($mv, $protection)) {
			return 'reject_' . $protection;
		}
		$grp = AiTransferSquadAnalysisService::positionGroupForMain((string) ($player['position_main'] ?? ''));
		$analysis = AiTransferSquadAnalysisService::analyzeClub($db, $clubId);
		$counts = array('T' => 0, 'IV' => 0, 'AV' => 0, 'DM' => 0, 'ZM' => 0, 'OM' => 0, 'FL' => 0, 'STU' => 0);
		$q2 = @$db->connection->query(
			"SELECT position_main FROM spieler WHERE status = '1' AND verein_id = " . (int) $clubId
		);
		if ($q2) {
			while ($row = $q2->fetch_array()) {
				$g = AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_main'] ?? ''));
				if ($g !== '') {
					$counts[$g]++;
				}
			}
			$q2->free();
		}
		$minPerLine = array('T' => 1, 'IV' => 3, 'AV' => 2, 'DM' => 1, 'ZM' => 2, 'OM' => 1, 'FL' => 2, 'STU' => 2);
		if ($grp !== '' && ($counts[$grp] ?? 0) <= ($minPerLine[$grp] ?? 2)) {
			return 'reject_last_position';
		}
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ((int) ($analysis['squad_count'] ?? 0) < AiTransferConfigService::minSquadSize()) {
			return 'reject_squad_small';
		}
		return 'accept';
	}

	private static function _minimumAcceptedAmount(DbConnection $db, $marketValue, array $player, array $profile, array $offer, $protection) {
		if (!class_exists('AiTransferValuationService')) require_once dirname(__FILE__) . '/AiTransferValuationService.class.php';
		$valuation = AiTransferValuationService::valuate($db, $player, array(
			'buyer_club_id' => (int) ($offer['sender_club_id'] ?? 0), 'seller_club_id' => (int) ($player['verein_id'] ?? 0),
			'transfer_list' => (string) ($player['transfermarkt'] ?? '0') === '1', 'demand_count' => 1,
			'risk_level' => (string) ($profile['risk_level'] ?? 'balanced'), 'philosophy' => (string) ($profile['philosophy'] ?? 'balanced'),
			'personality' => (string) ($profile['personality'] ?? 'default')
		));
		$pct = AiTransferConfigService::sellMinPct();
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		$risk = (string) ($profile['risk_level'] ?? 'balanced');
		$strength = (int) ($player['w_staerke'] ?? 0);
		$age = (int) ($player['age'] ?? 25);
		// Alter, Potenzial, Vertrag und Transferliste stecken bereits im zentralen Korridor.
		if ($age <= AiTransferConfigService::protectedTalentAge() && $strength >= 65 && $philosophy === 'talent') {
			$pct += 8;
		}
		if ($strength >= AiTransferConfigService::protectedStarStrength()) {
			$pct += ($philosophy === 'stars') ? 25 : 12;
		}
		if ($risk === 'cautious') {
			$pct += 8;
		} elseif ($risk === 'aggressive') {
			$pct -= 4;
		}
		if ($protection !== '') {
			$pct += 15;
		}
		if (!empty($offer['loan_enabled']) && (string) $offer['loan_enabled'] === '1') {
			$pct = max(15, (int) round($pct * 0.25));
		}
		// Profil und Kader-Schutz modulieren den gemeinsamen wirtschaftlichen Korridor,
		// nicht mehr erneut den nackten Marktwert.
		$profileFactor = max(.82, min(1.35, $pct / max(1, AiTransferConfigService::sellMinPct())));
		$profileMinimum = (int) round(max(1, (int) $valuation['expected_low']) * $profileFactor);
		return max((int) ceil(max(1, (int)$marketValue) * 0.50), $profileMinimum);
	}

	private static function _protectedPlayerPainAmount($marketValue, $reason) {
		$pct = 135;
		if ($reason === 'captain') {
			$pct = 145;
		} elseif ($reason === 'star') {
			$pct = 150;
		} elseif ($reason === 'talent_young') {
			$pct = 135;
		}
		return (int) round(max(1, (int) $marketValue) * ($pct / 100));
	}

	private static function _saleProtectionReason(DbConnection $db, $clubId, array $player, array $profile, $captainId) {
		$playerId = (int) ($player['id'] ?? 0);
		if ($captainId > 0 && $captainId === $playerId) {
			return 'captain';
		}
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		$strength = (int) ($player['w_staerke'] ?? 0);
		$age = (int) ($player['age'] ?? 25);
		if ($philosophy === 'talent' && $age <= AiTransferConfigService::protectedTalentAge() && $strength >= 62) {
			return 'talent_young';
		}
		if ($philosophy === 'stars' && $strength >= AiTransferConfigService::protectedStarStrength()) {
			return 'star';
		}
		return '';
	}

	private static function _resolveCaptainId(DbConnection $db, $clubId) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'captain_id'");
		if ($res && $res->num_rows > 0) {
			$res->free();
			$r = $db->querySelect('captain_id', 'verein', 'id = %d', (int) $clubId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			return (int) ($row['captain_id'] ?? 0);
		}
		if ($res) {
			$res->free();
		}
		return 0;
	}

	private static function _log(DbConnection $db, $clubId, $playerId, $action, $detail, $amount) {
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'action' => substr((string) $action, 0, 32),
			'detail' => substr((string) $detail, 0, 255),
			'amount' => (string) (int) $amount,
			'created_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_activity');
	}

	/** Creates one consistent admin-audit trail for every direct offer decision. */
	private static function _recordOfferProcess(DbConnection $db, array $offer, $state, $reasonCode, $explanation) {
		if (!class_exists('TransferProcessService')) {
			$path = dirname(__FILE__) . '/TransferProcessService.class.php';
			if (is_file($path)) require_once $path;
		}
		$offerId = (int) ($offer['id'] ?? 0);
		if ($offerId < 1 || !class_exists('TransferProcessService')) return;
		$amount = (int) ($offer['offer_amount'] ?? 0);
		$installments = max(1, (int) ($offer['installment_seasons'] ?? 1));
		$loan = ((string) ($offer['loan_enabled'] ?? '0') === '1');
		TransferProcessService::record($db, 'transfer_offer', $offerId, (string) $state, array(
			'buyer_club_id' => (int) ($offer['sender_club_id'] ?? 0),
			'seller_club_id' => (int) ($offer['receiver_club_id'] ?? 0),
			'player_id' => (int) ($offer['player_id'] ?? 0),
			'offer_id' => $offerId,
			'decision_context' => array(
				'explanation' => (string) $explanation,
				'decision' => (string) $reasonCode,
				'amount' => $amount,
				'installment_seasons' => $installments,
				'immediate_cost' => (int) ceil($amount / $installments) + ($loan ? (int) ($offer['loan_fee'] ?? 0) : 0),
				'loan' => $loan ? 1 : 0,
				'loan_fee' => (int) ($offer['loan_fee'] ?? 0),
			)
		), (string) $reasonCode);
	}

	private static function _decisionExplanation($decision) {
		$map = array(
			'reject_no_player' => 'Der Spieler gehört nicht mehr zum Verein und kann deshalb nicht verhandelt werden.',
			'reject_unsellable' => 'Der Spieler ist vom Verein ausdrücklich als unverkäuflich geschützt.',
			'reject_core_top' => 'Der Spieler gehört zum geschützten Kern der Startelf und wird von der KI nicht verkauft.',
			'reject_core_sale_limit' => 'Die Saisonobergrenze für Verkäufe aus dem geschützten Kernkader ist erreicht.',
			'reject_low_offer' => 'Die gebotene Ablöse liegt unter der sportlich und finanziell berechneten Schmerzgrenze.',
			'reject_last_position' => 'Ein Verkauf würde die Positionsgruppe im Kader zu dünn machen.',
			'reject_squad_small' => 'Der Kader ist insgesamt zu klein, daher ist der Spieler sportlich nicht verzichtbar.',
		);
		return isset($map[$decision]) ? $map[$decision] : 'Der Verein lehnt das Angebot nach der Kader-, Schutz- und Finanzprüfung ab.';
	}
}
