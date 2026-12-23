<?php

/**
 * Fachlicher Ablauf der zweistufigen Transferverhandlung.
 * Vereins- und Spielervertrag werden getrennt bestätigt, bleiben aber unter einer offer_id.
 */
class TransferNegotiationService {
	const PHASE_CLUB = 'club_offer';
	const PHASE_PLAYER = 'player_contract';
	const PHASE_COMPLETE = 'completion';

	public static function addMessage(DbConnection $db, $offerId, $phase, $senderType, $renderedText, $messageKey = '', array $payload = array()) {
		$db->queryInsert(array(
			'offer_id' => (string) (int) $offerId,
			'phase' => substr((string) $phase, 0, 32),
			'sender_type' => substr((string) $senderType, 0, 20),
			'sender_user_id' => (string) (int) ($payload['sender_user_id'] ?? 0),
			'sender_club_id' => (string) (int) ($payload['sender_club_id'] ?? 0),
			'sender_player_id' => (string) (int) ($payload['sender_player_id'] ?? 0),
			'message_key' => substr((string) $messageKey, 0, 80),
			'rendered_text' => (string) $renderedText,
			'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
			'created_at' => (string) getNowAsTimestamp(),
		), 'transfer_negotiation_message');
	}

	public static function addRevision(DbConnection $db, $offerId, $phase, array $terms, $createdBy): int {
		$r = $db->querySelect('MAX(revision_number) AS rev', 'transfer_offer_revision', 'offer_id = %d', (int) $offerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		$version = 1 + (int) ($row['rev'] ?? 0);
		$db->queryInsert(array(
			'offer_id' => (string) (int) $offerId,
			'revision_number' => (string) $version,
			'phase' => substr((string) $phase, 0, 32),
			'terms_json' => json_encode($terms, JSON_UNESCAPED_UNICODE),
			'created_by' => (string) (int) $createdBy,
			'created_at' => (string) getNowAsTimestamp(),
		), 'transfer_offer_revision');
		return $version;
	}

	public static function initializeOffer(WebSoccer $websoccer, DbConnection $db, $offerId) {
		$offer = self::getOffer($db, $offerId);
		if (!$offer) { return; }
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		$name = self::playerName(is_array($player) ? $player : array());
		self::addMessage($db, $offerId, self::PHASE_CLUB, 'system',
			'Der Verhandlungsraum für ' . $name . ' wurde eröffnet.', 'club_greeting');
		$terms = self::clubTerms($offer);
		$db->queryUpdate(array('club_terms_json' => json_encode($terms, JSON_UNESCAPED_UNICODE)), 'transfer_offer', 'id = %d', (int) $offerId);
		$version = self::addRevision($db, $offerId, self::PHASE_CLUB, $terms, (int) $offer['sender_user_id']);
		self::addMessage($db, $offerId, self::PHASE_CLUB, 'manager', self::renderClubOffer($name, $terms, (string) ($offer['offer_message'] ?? ''), self::exchangeOfferText($websoccer, $db, $offer)), 'club_offer_submitted', array('revision' => $version, 'sender_user_id' => (int) $offer['sender_user_id'], 'sender_club_id' => (int) $offer['sender_club_id']));
		self::addMessage($db, $offerId, self::PHASE_CLUB, 'system',
			'Das Angebot wartet auf die Entscheidung des verkaufenden Vereins.', 'club_reviewing');
	}

	public static function assertRoomPost() {
		$token = $_SESSION['rmd_negotiation_csrf'] ?? '';
		$submitted = $_POST['negotiation_csrf'] ?? '';
		if (!getConfig('transferoffers_enabled') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
				|| !is_string($submitted) || $token === '' || !hash_equals($token, $submitted)) {
			throw new BusinessRuleException('Bitte öffne den Verhandlungsraum neu und bestätige die Aktion dort.');
		}
	}

	private static function withOfferLock(DbConnection $db, $offerId, callable $action) {
		$key = "CONCAT(LEFT(SHA2(DATABASE(),256),32), ':rmd_transfer:', " . (int) $offerId . ")";
		$result = $db->connection->query("SELECT GET_LOCK($key, 3) AS acquired");
		$lock = $result->fetch_assoc();
		$result->free();
		if ((int) ($lock['acquired'] ?? 0) !== 1) {
			throw new BusinessRuleException('Dieses Angebot wird gerade bearbeitet. Bitte versuche es erneut.');
		}
		try {
			return $action();
		} finally {
			$db->connection->query("SELECT RELEASE_LOCK($key)")->free();
		}
	}

	public static function revisionNumber(DbConnection $db, $offerId, $phase) {
		$result = $db->querySelect('MAX(revision_number) AS current_revision', 'transfer_offer_revision',
			"offer_id = %d AND phase = '%s'", array($offerId, $phase), 1);
		$row = $result->fetch_assoc();
		$result->free();
		return (int) ($row['current_revision'] ?? 0);
	}

	private static function matchesRevision($expected, $current) {
		return $expected === null || (ctype_digit((string) $expected) && (int) $expected === $current);
	}

	public static function acceptClub(WebSoccer $websoccer, DbConnection $db, $offerId, $actorUserId = 0, $expectedClubRevision = null) {
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $actorUserId, $expectedClubRevision) {
			return self::acceptClubLocked($websoccer, $db, $offerId, $actorUserId, $expectedClubRevision);
		});
	}

	private static function acceptClubLocked(WebSoccer $websoccer, DbConnection $db, $offerId, $actorUserId = 0, $expectedClubRevision = null) {
		$offer = self::getOffer($db, $offerId);
		if (!$offer || (int) ($offer['rejected_date'] ?? 0) > 0 || self::isExpired($offer)) { return false; }
		$clubVersion = self::revisionNumber($db, $offerId, self::PHASE_CLUB);
		if (!self::matchesRevision($expectedClubRevision, $clubVersion)) {
			throw new BusinessRuleException('Das Vereinsangebot wurde geändert. Bitte öffne den Raum erneut und prüfe die aktuelle Fassung.');
		}

		// A repeated request must not create a second chat entry or a second bell
		// notification. This can happen when a manager refreshes after accepting.
		if ((string) ($offer['club_status'] ?? '') === 'accepted') { return true; }
		// A seller's counteroffer is a pending proposal, not an acceptance. Only
		// the buyer (or an AI buyer whose sender_user_id is 0) may accept it.
		if ((string) ($offer['club_status'] ?? '') === 'countered'
			&& (int) $actorUserId !== (int) ($offer['sender_user_id'] ?? 0)) {
			return false;
		}
		if ($clubVersion === 0) {
			self::addRevision($db, $offerId, self::PHASE_CLUB, self::clubTerms($offer), (int) $offer['sender_user_id']);
			$clubVersion = self::revisionNumber($db, $offerId, self::PHASE_CLUB);
		}

		$now = getNowAsTimestamp();
		$acceptingClubId = (string) ($offer['club_status'] ?? '') === 'countered'
			? (int) $offer['sender_club_id'] : (int) $offer['receiver_club_id'];
		// Bei zwei Managervereinen bleibt die Vertragsphase erhalten. Die
		// automatische Zusage greift erst auf das abgegebene Vertragsangebot.
		$opensPlayerContract = self::offerRequiresPlayerContract($offer);
		$db->queryUpdate(array(
			'club_status' => 'accepted', 'player_status' => $opensPlayerContract ? 'negotiating' : 'accepted',
			'current_phase' => $opensPlayerContract ? self::PHASE_PLAYER : self::PHASE_COMPLETE, 'club_accepted_at' => (string) $now,
			'player_accepted_at' => $opensPlayerContract ? (string) ($offer['player_accepted_at'] ?? 0) : (string) $now,
			'expires_at' => (string) ($now + max(24, min(168, (int) getConfig('transferoffers_club_acceptance_hours', 72))) * 3600),
		), 'transfer_offer', 'id = %d', (int) $offerId);
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		$name = self::playerName($player);
		$acceptedPackage = self::renderCompleteClubTerms($websoccer, $db, $offer, self::clubTerms($offer));
		if ($opensPlayerContract) {
			self::addMessage($db, $offerId, self::PHASE_CLUB, ((int) $actorUserId > 0 ? 'manager' : 'club_ai'), "Wir akzeptieren verbindlich das folgende Gesamtpaket:\n" . $acceptedPackage . "\n\nSie können nun mit " . $name . " über einen Vertrag verhandeln.", 'club_accepted', array('sender_user_id' => (int) $actorUserId, 'sender_club_id' => $acceptingClubId, 'revision' => $clubVersion));
			self::addMessage($db, $offerId, self::PHASE_PLAYER, 'player', "Guten Tag,\n\nvielen Dank für Ihr Interesse. Ich bin bereit, mir Ihr Vertragsangebot anzuhören.", 'player_greeting', array('sender_player_id' => (int) $offer['player_id']));
		} else {
			self::addMessage($db, $offerId, self::PHASE_CLUB, ((int) $actorUserId > 0 ? 'manager' : 'club_ai'), "Wir akzeptieren die angebotenen Leihbedingungen.\n\nDa es sich um eine reine Leihe ohne feste Anschlussverpflichtung handelt, ist kein separates Vertragsangebot an " . $name . " erforderlich.", 'club_accepted_loan', array('sender_user_id' => (int) $actorUserId, 'sender_club_id' => $acceptingClubId, 'revision' => $clubVersion));
			self::addMessage($db, $offerId, self::PHASE_COMPLETE, 'system', 'Die Leihe ist bereit für den Abschluss.', 'loan_ready_to_complete');
		}
		// The buyer needs a real bell notification when the negotiation changes
		// from the club phase to the player-contract phase. Use an existing,
		// already cached message key so this hotfix works without rebuilding the
		// translation cache first.
		$buyerUserId = (int) ($offer['sender_user_id'] ?? 0);
		if ($buyerUserId > 0 && $buyerUserId !== (int) $actorUserId) {
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$buyerUserId,
				'transferoffer_accepted_title',
				array('offerid'=>(int) $offerId),
				'transferoffer',
				'transfer-negotiation',
				'offer_id=' . (int) $offerId,
				(int) ($offer['sender_club_id'] ?? 0)
			);
		}
		return true;
	}

	public static function ensureTransferRoomClubAccepted(WebSoccer $websoccer, DbConnection $db, $offerId) {
		$offerId = (int) $offerId;
		if ($offerId < 1) { return false; }
		$q = @$db->connection->query(
			"SELECT id FROM `transferroom_interests` WHERE offer_id=" . $offerId
			. " AND status IN ('offer_created','completed') LIMIT 1"
		);
		$isTransferRoomOffer = (bool) ($q ? $q->fetch_array() : null);
		if ($q) { $q->free(); }
		if (!$isTransferRoomOffer) { return false; }
		$offer = self::getOffer($db, $offerId);
		if (!$offer) { return false; }
		return self::acceptClub($websoccer, $db, $offerId);
	}

	public static function offerRequiresPlayerContract(array $offer) {
		if ((string) ($offer['loan_enabled'] ?? '0') !== '1') {
			return true;
		}
		return ((string) ($offer['loan_buy_obligation'] ?? '0') === '1' && (int) ($offer['loan_buy_obligation_price'] ?? 0) > 0);
	}

	/**
	 * User-versus-user transfers are an agreement between the two managers.
	 * The player must therefore not block the agreed transfer through the AI
	 * willingness or contract checks.
	 */
	public static function isUserToUserOffer(WebSoccer $websoccer, DbConnection $db, array $offer) {
		if ((int) ($offer['sender_user_id'] ?? 0) < 1) {
			return false;
		}
		$buyer = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) ($offer['sender_club_id'] ?? 0));
		$seller = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) ($offer['receiver_club_id'] ?? 0));
		return (int) ($buyer['user_id'] ?? 0) > 0 && (int) ($seller['user_id'] ?? 0) > 0;
	}

	public static function submitClubCounter(WebSoccer $websoccer, DbConnection $db, $offerId, $sellerUserId, array $terms, $expectedRevision = null) {
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $sellerUserId, $terms, $expectedRevision) {
			if (!self::matchesRevision($expectedRevision,self::revisionNumber($db,$offerId,self::PHASE_CLUB))) {
				throw new BusinessRuleException('Das Vereinsangebot wurde inzwischen aktualisiert.');
			}
			return self::submitClubCounterLocked($websoccer, $db, $offerId, $sellerUserId, $terms);
		});
	}

	private static function submitClubCounterLocked(WebSoccer $websoccer, DbConnection $db, $offerId, $sellerUserId, array $terms) {
		$offer = self::getOffer($db, $offerId);
		if (!$offer || (int) ($offer['rejected_date'] ?? 0) > 0 || self::isExpired($offer)
				|| !in_array((string) $offer['club_status'], array('pending', 'reviewing', 'countered'), true)) { throw new Exception('Das Angebot ist nicht mehr verfügbar.'); }
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $offer['receiver_club_id']);
		if (!$team || (int) ($team['user_id'] ?? 0) !== (int) $sellerUserId) { throw new Exception('Nur der verkaufende Verein darf ein Gegenangebot erstellen.'); }
		$amount = max(0, (int) ($terms['amount'] ?? 0));
		$installments = max(1, min(5, (int) ($terms['installments'] ?? 1)));
		$resale = max(0, min(100, (int) ($terms['resale_pct'] ?? 0)));
		$db->queryUpdate(array(
			'offer_amount'=>(string)$amount, 'installment_seasons'=>(string)$installments,
			'weiterverkauf_bonus_pct'=>(string)$resale, 'leistungsbonus_betrag'=>(string)max(0,(int)($terms['bonus_amount']??0)),
			'club_status'=>'countered', 'current_phase'=>self::PHASE_CLUB, 'expires_at'=>(string)(getNowAsTimestamp()+72*3600),
		), 'transfer_offer', 'id = %d', (int) $offerId);
		$offer = self::getOffer($db, $offerId);
		$revision = self::clubTerms($offer);
		$db->queryUpdate(array('club_terms_json' => json_encode($revision, JSON_UNESCAPED_UNICODE)), 'transfer_offer', 'id = %d', (int) $offerId);
		$version = self::addRevision($db, $offerId, self::PHASE_CLUB, $revision, (int) $sellerUserId);
		$text = "Ihr Angebot bildet eine Grundlage für weitere Gespräche.\n\nUnser Gegenangebot als vollständiges Gesamtpaket:\n" . self::renderCompleteClubTerms($websoccer, $db, $offer, $revision) . "\n\nWichtig: Eine Annahme bestätigt sämtliche oben genannten Bestandteile einschließlich Tauschspielern und Weiterverkaufsbeteiligung.";
		self::addMessage($db, $offerId, self::PHASE_CLUB, 'manager', $text, 'club_countered', array('revision' => $version, 'sender_user_id'=>(int)$sellerUserId,'sender_club_id'=>(int)$offer['receiver_club_id']));
		$buyerUserId = (int) $offer['sender_user_id'];
		if ($buyerUserId > 0) {
			NotificationsDataService::createNotification($websoccer,$db,$buyerUserId,'transferoffer_notification_countered',
				['offerid'=>(int)$offerId,'revision'=>self::revisionNumber($db,$offerId,self::PHASE_CLUB)],
				'transferoffer','transfer-negotiation','offer_id='.(int)$offerId,(int)$offer['sender_club_id']);
		}
		return true;
	}

	public static function closeClubOffer(DbConnection $db, $offerId, $clubId, $userId, $comment, $expectedClubRevision = null, $expectedPlayerRevision = null) {
		return self::withOfferLock($db, $offerId, static function () use ($db, $offerId, $clubId, $userId, $comment, $expectedClubRevision, $expectedPlayerRevision) {
			$offer = self::roomAccess($db, $offerId, $clubId, $userId);
			$buyer = $offer && (int) $offer['sender_club_id'] === (int) $clubId;
			if (!$offer || self::isExpired($offer) || (int) $offer['rejected_date'] > 0
					|| (int) $offer['admin_approval_pending'] > 0 || (string) $offer['player_status'] === 'accepted'
					|| (!$buyer && (string) $offer['club_status'] === 'accepted')) {
				throw new BusinessRuleException('Dieses Angebot kann nicht mehr beendet werden.');
			}
			if (!self::matchesRevision($expectedClubRevision, $offer['room_club_revision'])
					|| !self::matchesRevision($expectedPlayerRevision, $offer['room_player_revision'])) {
				throw new BusinessRuleException('Das Angebot wurde geändert. Bitte öffne den Raum erneut und prüfe die aktuelle Fassung.');
			}
			$code = $buyer && $offer['club_status'] !== 'countered' ? 'cancelled' : 'club_rejected';
			$db->queryUpdate(array('rejected_date' => (string) getNowAsTimestamp(), 'club_status' => 'rejected',
				'rejected_message' => $comment, 'rejection_code' => $code, 'rejected_allow_alternative' => '0'),
				'transfer_offer', 'id = %d', $offerId);
			self::addMessage($db, $offerId, $offer['current_phase'], 'manager', $comment, $code,
				array('sender_user_id' => $userId, 'sender_club_id' => $clubId));
		});
	}

	public static function requestImprovedClubOffer(WebSoccer $websoccer, DbConnection $db, $offerId, $actorUserId, $senderType, $reasonCode, $message = '') {
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $actorUserId, $senderType, $reasonCode, $message) {
			return self::requestImprovedClubOfferLocked($websoccer, $db, $offerId, $actorUserId, $senderType, $reasonCode, $message);
		});
	}

	private static function requestImprovedClubOfferLocked(WebSoccer $websoccer, DbConnection $db, $offerId, $actorUserId, $senderType, $reasonCode, $message = '') {
		$offer = self::getOffer($db, $offerId);
		if (!$offer || (int) ($offer['rejected_date'] ?? 0) > 0 || self::isExpired($offer)
				|| (string) $offer['club_status'] === 'accepted') { return false; }
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		$terms = self::suggestImprovedClubTerms($offer, is_array($player) ? $player : array());
		// A swap player is part of the consideration, not an invisible extra.
		// Credit a conservative 70% of his market value and only demand the cash gap.
		if (empty($terms['loan'])) {
			$exchangeCredit = self::exchangeCredit($websoccer, $db, $offer);
			if ($exchangeCredit > 0) {
				$terms['amount'] = max(0, (int) $terms['amount'] - $exchangeCredit);
			}
		}
		$now = getNowAsTimestamp();
		$db->queryUpdate(array(
			'offer_amount' => (string) (int) $terms['amount'],
			'installment_seasons' => (string) max(1, (int) $terms['installments']),
			'weiterverkauf_bonus_pct' => (string) max(0, (int) $terms['resale_pct']),
			'leistungsbonus_typ' => (string) ($terms['bonus_metric'] ?? ''),
			'leistungsbonus_schwelle' => (string) max(0, (int) ($terms['bonus_target'] ?? 0)),
			'leistungsbonus_betrag' => (string) max(0, (int) ($terms['bonus_amount'] ?? 0)),
			'loan_fee' => (string) max(0, (int) ($terms['loan_fee'] ?? 0)),
			'loan_salary_share_pct' => (string) max(0, min(100, (int) ($terms['salary_share'] ?? 0))),
			'loan_min_play_pct' => (string) max(0, min(100, (int) ($terms['min_play'] ?? 0))),
			'loan_buy_option_price' => (string) max(0, (int) ($terms['buy_option'] ?? 0)),
			'rejected_date' => '0',
			'rejected_allow_alternative' => '1',
			'rejected_message' => (string) $message,
			'rejection_code' => (string) $reasonCode,
			'club_status' => 'countered',
			'current_phase' => self::PHASE_CLUB,
			'expires_at' => (string) ($now + 72 * 3600),
		), 'transfer_offer', 'id = %d', (int) $offerId);
		$offer = self::getOffer($db, $offerId);
		$revision = self::clubTerms($offer);
		$db->queryUpdate(array('club_terms_json' => json_encode($revision, JSON_UNESCAPED_UNICODE)), 'transfer_offer', 'id = %d', (int) $offerId);
		self::addRevision($db, $offerId, self::PHASE_CLUB, $revision, (int) $actorUserId);
		$name = self::playerName(is_array($player) ? $player : array());
		$text = trim((string) $message);
		if ($text === '') {
			$text = "Nach Prüfung können wir Ihr Angebot noch nicht annehmen.";
		}
		$text .= "\n\nDamit wir weiterverhandeln können, stellen wir uns folgendes vollständiges Gesamtpaket vor:\n" . self::renderCompleteClubTerms($websoccer, $db, $offer, $revision);
		$text .= "\n\nWichtig: Eine Annahme bestätigt sämtliche Bestandteile einschließlich Tauschspielern und Weiterverkaufsbeteiligung.";
		$text .= "\n\nSie können dieses Gegenangebot annehmen oder ein verbessertes Angebot einreichen.";
		self::addMessage($db, $offerId, self::PHASE_CLUB, (string) $senderType, $text, (string) $reasonCode, array('sender_user_id' => (int) $actorUserId, 'sender_club_id' => (int) $offer['receiver_club_id'], 'sender_player_id' => (int) ($offer['player_id'] ?? 0), 'player' => $name));
		return true;
	}

	public static function resubmitClubOffer(WebSoccer $websoccer, DbConnection $db, $offerId, $buyerUserId, array $terms, $comment = '', $expectedRevision = null) {
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $buyerUserId, $terms, $comment, $expectedRevision) {
			if (!self::matchesRevision($expectedRevision,self::revisionNumber($db,$offerId,self::PHASE_CLUB))) {
				throw new BusinessRuleException('Das Vereinsangebot wurde inzwischen aktualisiert.');
			}
			return self::resubmitClubOfferLocked($websoccer, $db, $offerId, $buyerUserId, $terms, $comment);
		});
	}

	private static function resubmitClubOfferLocked(WebSoccer $websoccer, DbConnection $db, $offerId, $buyerUserId, array $terms, $comment = '') {
		$offer = self::getOffer($db, $offerId);
		if (!$offer || (int) ($offer['sender_user_id'] ?? 0) !== (int) $buyerUserId) {
			throw new Exception('Dieses Angebot kann nicht bearbeitet werden.');
		}
		// A rejected offer is not a permanent ban. Managers may improve their
		// terms and continue the same negotiation; open duplicate offers remain
		// prevented by the offer controller.
		if (!in_array((string) ($offer['club_status'] ?? ''), array('countered','rejected','reviewing'), true)) {
			throw new Exception('Dieses Angebot wartet nicht auf ein verbessertes Vereinsangebot.');
		}
		$amount = max(0, (int) ($terms['amount'] ?? 0));
		$loan = !empty($terms['loan_enabled']) && (string) $terms['loan_enabled'] === '1';
		$installments = max(1, min(5, (int) ($terms['installments'] ?? 1)));
		$updates = array(
			'offer_amount' => (string) $amount,
			'offer_message' => (string) $comment,
			'installment_seasons' => (string) $installments,
			'weiterverkauf_bonus_pct' => (string) max(0, min(100, (int) ($terms['resale_pct'] ?? 0))),
			'leistungsbonus_typ' => (string) ($terms['bonus_metric'] ?? ''),
			'leistungsbonus_schwelle' => (string) max(0, (int) ($terms['bonus_target'] ?? 0)),
			'leistungsbonus_betrag' => (string) max(0, (int) ($terms['bonus_amount'] ?? 0)),
			'loan_enabled' => $loan ? '1' : '0',
			'loan_seasons' => (string) ($loan ? max(1, min(2, (int) ($terms['loan_seasons'] ?? 1))) : 0),
			'loan_fee' => (string) ($loan ? max(0, (int) ($terms['loan_fee'] ?? 0)) : 0),
			'loan_salary_share_pct' => (string) ($loan ? max(0, min(100, (int) ($terms['salary_share'] ?? 0))) : 0),
			'loan_min_play_pct' => (string) ($loan ? max(0, min(100, (int) ($terms['min_play'] ?? 0))) : 0),
			'loan_buy_option_price' => (string) ($loan ? max(0, (int) ($terms['buy_option'] ?? 0)) : 0),
			'loan_buy_option_installment_seasons' => (string) max(1, min(5, (int) ($terms['buy_option_installments'] ?? 1))),
			'loan_buy_obligation' => (!empty($terms['buy_obligation_enabled']) && $loan) ? '1' : '0',
			'loan_buy_obligation_price' => (string) ($loan ? max(0, (int) ($terms['buy_obligation'] ?? 0)) : 0),
			'loan_buy_obligation_installment_seasons' => (string) max(1, min(5, (int) ($terms['buy_obligation_installments'] ?? 1))),
			'rejected_date' => '0',
			'rejected_message' => '',
			'rejection_code' => '',
			'rejected_allow_alternative' => '1',
			'club_status' => 'reviewing',
			'current_phase' => self::PHASE_CLUB,
			'expires_at' => (string) (getNowAsTimestamp() + 72 * 3600),
		);
		if (!empty($terms['clear_exchange'])) {
			$updates['offer_player1'] = '0';
			$updates['offer_player2'] = '0';
			$updates['exchange_payload'] = json_encode(array('out' => array(), 'in' => array()));
		}
		$db->queryUpdate($updates, 'transfer_offer', 'id = %d', (int) $offerId);
		$offer = self::getOffer($db, $offerId);
		$revision = self::clubTerms($offer);
		$db->queryUpdate(array('club_terms_json' => json_encode($revision, JSON_UNESCAPED_UNICODE)), 'transfer_offer', 'id = %d', (int) $offerId);
		$version = self::addRevision($db, $offerId, self::PHASE_CLUB, $revision, (int) $buyerUserId);
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		$name = self::playerName($player);
		self::addMessage($db, $offerId, self::PHASE_CLUB, 'manager', self::renderClubOffer($name, $revision, (string) $comment, self::exchangeOfferText($websoccer, $db, $offer)), 'club_offer_resubmitted', array('revision' => $version, 'sender_user_id' => (int) $buyerUserId, 'sender_club_id' => (int) $offer['sender_club_id']));
		self::addMessage($db, $offerId, self::PHASE_CLUB, 'system',
			'Die neue Angebotsfassung wartet auf die Entscheidung des verkaufenden Vereins.', 'club_reviewing_again');
		return true;
	}

	public static function submitPlayerContract(WebSoccer $websoccer, DbConnection $db, $offerId, $buyerUserId, array $terms, $expectedPlayerRevision = null, $expectedClubRevision = null) {
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $buyerUserId, $terms, $expectedPlayerRevision, $expectedClubRevision) {
			if (!self::matchesRevision($expectedPlayerRevision,self::revisionNumber($db,$offerId,self::PHASE_PLAYER))
					|| !self::matchesRevision($expectedClubRevision,self::revisionNumber($db,$offerId,self::PHASE_CLUB))) {
				throw new BusinessRuleException('Die Verhandlung wurde inzwischen aktualisiert. Bitte prüfe die aktuelle Fassung.');
			}
			return self::submitPlayerContractLocked($websoccer, $db, $offerId, $buyerUserId, $terms);
		});
	}

	private static function submitPlayerContractLocked(WebSoccer $websoccer, DbConnection $db, $offerId, $buyerUserId, array $terms) {
		$offer = self::getOffer($db, $offerId);
		if (!$offer || (int) $offer['sender_user_id'] !== (int) $buyerUserId || (string) ($offer['club_status'] ?? '') !== 'accepted') {
			throw new BusinessRuleException('Das Vereinsangebot ist nicht für eine Vertragsverhandlung freigegeben.');
		}
		if (self::isExpired($offer) || (int) ($offer['rejected_date'] ?? 0) > 0) {
			throw new BusinessRuleException('Die Zustimmung des Vereins ist abgelaufen oder das Angebot wurde beendet.');
		}
		if (!self::offerRequiresPlayerContract($offer) || !in_array((string) $offer['player_status'], array('negotiating', 'rejected_terms', 'rejected_move'), true)) {
			throw new BusinessRuleException('In dieser Phase ist kein neues Vertragsangebot möglich.');
		}
		if ((int) ($terms['matches'] ?? 0) < 1 || (int) ($terms['matches'] ?? 0) > 6 || (int) ($terms['salary'] ?? 0) < 1) {
			throw new BusinessRuleException('Der Vertrag benötigt ein positives Saisongehalt und eine Laufzeit von 1 bis 6 Saisons.');
		}
		$userToUser = self::isUserToUserOffer($websoccer, $db, $offer);
		if (!$userToUser && self::playerReofferAfter($db, $offer) > getNowAsTimestamp()) {
			throw new BusinessRuleException('Der Spieler hat den Wechsel abgelehnt. Die Frist für ein erneutes Angebot läuft noch.');
		}
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		if (!is_array($player)) {
			throw new BusinessRuleException('Der Spieler ist für diese Vertragsverhandlung nicht mehr verfügbar.');
		}
		$columns = array();
		foreach (array('matches','salary','goal_bonus','appearance_bonus','assist_bonus','title_bonus','clean_sheet_bonus','release_clause') as $key) {
			$columns['contract_' . $key] = (string) max(0, (int) ($terms[$key] ?? 0));
		}
		$columns['player_contract_terms_json'] = json_encode($terms, JSON_UNESCAPED_UNICODE);
		$db->queryUpdate($columns, 'transfer_offer', 'id = %d', (int) $offerId);
		$version = self::addRevision($db, $offerId, self::PHASE_PLAYER, $terms, (int) $buyerUserId);
		$name = self::playerName($player);
		self::addMessage($db, $offerId, self::PHASE_PLAYER, 'manager', self::renderContractOffer($name, $terms), 'player_contract_submitted', array('revision' => $version, 'sender_user_id' => (int) $buyerUserId));

		$willingness = $userToUser ? array('willing'=>true) : self::willingness($db, $offer, $player);
		if (!$willingness['willing']) {
			$text = "Auch wenn mein Verein das Angebot annimmt, muss ich Ihnen leider mitteilen, dass ich derzeit nicht zu Ihrem Verein wechseln möchte.";
			$db->queryUpdate(array('player_status' => 'rejected_move', 'current_phase' => self::PHASE_PLAYER, 'rejection_code' => 'not_interested_in_move', 'player_response_text' => $text, 'player_reoffer_after' => (string) (getNowAsTimestamp() + 30 * 86400)), 'transfer_offer', 'id = %d', (int) $offerId);
			self::addMessage($db, $offerId, self::PHASE_PLAYER, 'player', $text, 'not_interested_in_move', array('sender_player_id' => (int) $offer['player_id']));
			return array('accepted' => false, 'code' => 'not_interested_in_move', 'text' => $text);
		}

		$evaluation = self::evaluateContract($player, $terms);
		if (!$evaluation['accepted']) {
			$db->queryUpdate(array('player_status' => 'rejected_terms', 'current_phase' => self::PHASE_PLAYER, 'rejection_code' => $evaluation['code'], 'player_response_text' => $evaluation['text']), 'transfer_offer', 'id = %d', (int) $offerId);
			self::addMessage($db, $offerId, self::PHASE_PLAYER, 'player', $evaluation['text'], $evaluation['code'], array('sender_player_id' => (int) $offer['player_id']));
			return $evaluation;
		}
		$text = "Vielen Dank.\n\nMit den angebotenen Vertragsbedingungen bin ich einverstanden.\n\nDer Vertrag kann zur abschließenden Transferprüfung vorgelegt werden.";
		$db->queryUpdate(array('player_status' => 'accepted', 'current_phase' => self::PHASE_COMPLETE, 'player_accepted_at' => (string) getNowAsTimestamp(), 'player_reoffer_after' => '0', 'rejection_code' => '', 'player_response_text' => $text), 'transfer_offer', 'id = %d', (int) $offerId);
		self::addMessage($db, $offerId, self::PHASE_PLAYER, 'player', $text, 'player_accepted', array('sender_player_id' => (int) $offer['player_id'], 'revision' => $version));
		// Die Zusage des Spielers ist einer der wenigen Transfer-Meilensteine,
		// die zusätzlich zum dauerhaften Postfach-Eintrag an die Glocke gehören.
		NotificationsDataService::createNotification(
			$websoccer,
			$db,
			(int) $buyerUserId,
			$name . ' hat das Vertragsangebot angenommen.',
			array('offerid'=>(int) $offerId),
			'transferoffer',
			'transfer-negotiation',
			'offer_id=' . (int) $offerId,
			(int) ($offer['sender_club_id'] ?? 0)
		);
		return array('accepted' => true, 'code' => '', 'text' => $text);
	}

	public static function complete(WebSoccer $websoccer, DbConnection $db, $offerId, $buyerUserId, $expectedClubRevision = null, $expectedPlayerRevision = null) {
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $buyerUserId, $expectedClubRevision, $expectedPlayerRevision) {
			return self::completeLocked($websoccer, $db, $offerId, $buyerUserId, $expectedClubRevision, $expectedPlayerRevision);
		});
	}

	private static function completeLocked(WebSoccer $websoccer, DbConnection $db, $offerId, $buyerUserId, $expectedClubRevision = null, $expectedPlayerRevision = null) {
		$offer = self::getOffer($db, $offerId);
		if (!$offer || (int) $offer['sender_user_id'] !== (int) $buyerUserId || (string) ($offer['club_status'] ?? '') !== 'accepted' || (string) ($offer['player_status'] ?? '') !== 'accepted') {
			throw new Exception('Verein und Spieler müssen dem Transfer zugestimmt haben.');
		}
		if ((string) ($offer['admin_status'] ?? '') === 'pending') {
			return 'admin_pending';
		}
		if (self::isExpired($offer) || (int) ($offer['rejected_date'] ?? 0) > 0) {
			throw new BusinessRuleException('Das Transferangebot ist nicht mehr gültig.');
		}
		$clubVersion = self::revisionNumber($db, $offerId, self::PHASE_CLUB);
		$playerVersion = self::revisionNumber($db, $offerId, self::PHASE_PLAYER);
		if (!self::matchesRevision($expectedClubRevision, $clubVersion)
				|| !self::matchesRevision($expectedPlayerRevision, $playerVersion)) {
			throw new BusinessRuleException('Die Dokumente wurden geändert. Bitte prüfe die aktuelle Fassung vor dem Abschluss.');
		}
		if (getConfig('transferoffers_adminapproval_required')) {
			$db->queryUpdate(array('admin_approval_pending' => '1', 'admin_status' => 'pending', 'current_phase' => self::PHASE_COMPLETE), 'transfer_offer', 'id = %d', (int) $offerId);
			self::addMessage($db, $offerId, self::PHASE_COMPLETE, 'system', 'Die Einigung wurde erzielt und wartet auf die Adminfreigabe.', 'admin_pending',
				array('club_revision' => $clubVersion, 'player_revision' => $playerVersion));
			return 'admin_pending';
		}
		return DirectTransfersDataService::executeTransferFromOffer($websoccer, $db, (int) $offerId) ? 'completed' : false;
	}

	public static function decideAdminApproval(WebSoccer $websoccer, DbConnection $db, $offerId, $adminId, $decision) {
		if ($adminId < 1 || !in_array($decision, array('approve','decline'), true)) {
			throw new InvalidArgumentException('Ungültige Transferfreigabe.');
		}
		return self::withOfferLock($db, $offerId, static function () use ($websoccer, $db, $offerId, $adminId, $decision) {
			$offer = self::getOffer($db, $offerId);
			if (!$offer || (int) $offer['admin_approval_pending'] !== 1 || (int) $offer['rejected_date'] > 0) {
				throw new BusinessRuleException('Für dieses Angebot ist keine Freigabe offen.');
			}
			if ($decision === 'approve') {
				return DirectTransfersDataService::executeTransferFromOffer($websoccer, $db, $offerId);
			}
			$db->queryUpdate(array('admin_approval_pending'=>'0', 'admin_status'=>'declined',
				'rejected_date'=>(string) getNowAsTimestamp(), 'rejection_code'=>'admin_declined',
				'rejected_message'=>'Der Transfer wurde von der Administration abgelehnt.'),
				'transfer_offer', 'id = %d', $offerId);
			self::addMessage($db, $offerId, self::PHASE_COMPLETE, 'admin', 'Die Freigabe wurde verweigert.',
				'admin_declined', array('admin_id'=>(int) $adminId));
			return true;
		});
	}

	public static function isExpired(array $offer) {
		$expiresAt = (int) ($offer['expires_at'] ?? 0);
		return (int) ($offer['admin_approval_pending'] ?? 0) === 0 && $expiresAt > 0 && $expiresAt < getNowAsTimestamp();
	}

	public static function playerReofferAfter(DbConnection $db, array $offer) {
		$result = $db->querySelect('MAX(player_reoffer_after) AS retry_at', 'transfer_offer',
			'player_id = %d AND sender_club_id = %d AND player_reoffer_after > %d',
			array((int) $offer['player_id'], (int) $offer['sender_club_id'], getNowAsTimestamp()), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) { $result->free(); }
		return (int) ($row['retry_at'] ?? 0);
	}

	public static function revisions(DbConnection $db, $offerId) {
		$result = $db->querySelect('revision_number, phase, terms_json, created_at, created_by', 'transfer_offer_revision',
			'offer_id = %d ORDER BY revision_number DESC', (int) $offerId);
		$history = array();
		while ($result && ($row = $result->fetch_assoc())) {
			$row['terms'] = json_decode($row['terms_json'], true);
			unset($row['terms_json']);
			if (is_array($row['terms'])) {
				$history[] = $row;
			}
		}
		if ($result) { $result->free(); }
		return $history;
	}

	/** Retain the offers removed by settlement in the same transaction. */
	public static function archivePlayerOffers(DbConnection $db, $playerId, $completedOfferId, $transferId, array $player, array $signing = array()) {
		$result = $db->querySelect('*', 'transfer_offer', 'player_id = %d FOR UPDATE', (int) $playerId);
		while ($result && ($row = $result->fetch_assoc())) {
			$completed = (int) $row['id'] === (int) $completedOfferId;
			$row['archived_player'] = array_intersect_key($player, array_flip(array(
				'player_id', 'player_firstname', 'player_lastname', 'player_pseudonym', 'player_picture', 'player_position_main',
				'player_position_second', 'player_position_third', 'player_age', 'player_strength', 'player_marketvalue',
				'player_nationality', 'player_nationality_filename'
			)));
			if ($completed && $signing) { $row['archived_signing'] = $signing; }
			$db->queryInsert(array(
				'offer_id' => (string) $row['id'],
				'buyer_club_id' => (string) $row['sender_club_id'],
				'seller_club_id' => (string) $row['receiver_club_id'],
				'transfer_id' => $completed ? (string) $transferId : '0',
				'archived_at' => (string) getNowAsTimestamp(),
				'status' => $completed ? 'completed' : ((int) $row['rejected_date'] > 0 ? 'rejected' : 'superseded'),
				'offer_json' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
			), 'transfer_negotiation_archive');
		}
		if ($result) { $result->free(); }
	}

	public static function archiveForClub(DbConnection $db, $clubId) {
		if ($clubId < 1) { return array(); }
		$result = $db->querySelect('A.offer_id, A.archived_at, A.status, A.offer_json, B.name AS buyer, S.name AS seller',
			'transfer_negotiation_archive A LEFT JOIN verein B ON B.id = A.buyer_club_id LEFT JOIN verein S ON S.id = A.seller_club_id',
			'(A.buyer_club_id = %d OR A.seller_club_id = %d) ORDER BY A.archived_at DESC, A.offer_id DESC', array($clubId, $clubId), 100);
		$entries = array();
		while ($row = $result->fetch_assoc()) {
			$offer = json_decode($row['offer_json'], true);
			$row['player'] = self::playerName($offer['archived_player'] ?? array());
			$row['amount'] = (int) (!empty($offer['loan_enabled']) ? ($offer['loan_fee'] ?? 0) : ($offer['offer_amount'] ?? 0));
			$row['reason'] = (string) ($offer['rejection_code'] ?? '');
			$row['season'] = (string) ($offer['archived_season_name'] ?? '');
			unset($row['offer_json']);
			$entries[] = $row;
		}
		$result->free();
		return $entries;
	}

	public static function roomAccess(DbConnection $db, $offerId, $clubId, $userId) {
		if ($clubId < 1 || $userId < 1) { return null; }
		$result = $db->querySelect("O.*, (SELECT COALESCE(MAX(R.revision_number),0) FROM transfer_offer_revision R
				WHERE R.offer_id=O.id AND R.phase='club_offer') AS room_club_revision,
				(SELECT COALESCE(MAX(R.revision_number),0) FROM transfer_offer_revision R
				WHERE R.offer_id=O.id AND R.phase='player_contract') AS room_player_revision",
			'transfer_offer O JOIN verein V ON (O.sender_club_id = V.id OR O.receiver_club_id = V.id)',
			'V.id = %d AND V.user_id = %d AND O.id = %d', array($clubId, $userId, $offerId), 1);
		$row = $result->fetch_assoc();
		$result->free();
		return $row ?: null;
	}

	public static function postRoomMessage(DbConnection $db, $offerId, $clubId, $userId, $nonce, $message, $reaction, ?WebSoccer $websoccer = null) {
		$message = trim($message);
		if ($message === '' || strlen($message) > 4000 || !preg_match('/^[a-f0-9]{32}$/D', $nonce)) {
			throw new InvalidArgumentException('Bitte gib eine Nachricht mit höchstens 1.000 Zeichen ein.');
		}
		if (!in_array($reaction, array('', 'interested', 'skeptical', 'agree', 'reject'), true)) {
			throw new InvalidArgumentException('Diese Reaktion ist nicht verfügbar.');
		}
		self::withOfferLock($db, $offerId, static function () use ($db, $offerId, $clubId, $userId, $nonce, $message, $reaction, $websoccer) {
			$offer = self::roomAccess($db, $offerId, $clubId, $userId);
			if (!$offer || self::isExpired($offer) || (int) $offer['rejected_date'] > 0) {
				throw new BusinessRuleException('Diese Verhandlung ist beendet.');
			}
			if ($websoccer && ($offer['current_phase'] !== self::PHASE_CLUB || !self::isUserToUserOffer($websoccer, $db, $offer))) {
				throw new BusinessRuleException('Freie Nachrichten stehen in der Vereinsverhandlung zwischen Managern zur Verfügung.');
			}
			$key = 'live_' . $userId . '_' . $nonce;
			if (self::messageExists($db, $offerId, $key)) { return; }
			self::addMessage($db, $offerId, $offer['current_phase'], 'manager', $message, $key,
				array('sender_user_id' => $userId, 'sender_club_id' => $clubId, 'reaction' => $reaction));
			if ($websoccer) {
				$partner = (int) ($offer['sender_club_id'] == $clubId ? $offer['receiver_club_id'] : $offer['sender_club_id']);
				$result = $db->querySelect('user_id', 'verein', 'id = %d', $partner, 1);
				$recipient = (int) ($result->fetch_assoc()['user_id'] ?? 0);
				$result->free();
				if ($recipient > 0 && $recipient !== (int) $userId) {
					NotificationsDataService::createNotification($websoccer, $db, $recipient,
						'transferoffer_notification_room_message', array('offerid'=>(int) $offerId), 'transferoffer',
						'transfer-negotiation', 'offer_id=' . (int) $offerId, $partner);
				}
			}
		});
	}

	public static function managesClub(DbConnection $db, $clubId, $userId) {
		if ($clubId < 1 || $userId < 1) { return false; }
		$result = $db->querySelect('id', 'verein', 'id = %d AND user_id = %d', array($clubId, $userId), 1);
		$ownsClub = (bool) $result->fetch_assoc();
		$result->free();
		return $ownsClub;
	}

	public static function archivedOffer(DbConnection $db, $offerId, $clubId) {
		if ($clubId < 1) { return null; }
		$result = $db->querySelect('status, archived_at, offer_json, transfer_id', 'transfer_negotiation_archive',
			'offer_id = %d AND (buyer_club_id = %d OR seller_club_id = %d)', array($offerId, $clubId, $clubId), 1);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) { $result->free(); }
		if ($row) {
			$row['offer'] = json_decode($row['offer_json'], true);
			unset($row['offer_json']);
		}
		return $row;
	}

	public static function getOffer(DbConnection $db, $offerId) {
		$r = $db->querySelect('*', 'transfer_offer', 'id = %d', (int) $offerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return $row ?: null;
	}

	public static function messages(DbConnection $db, $offerId, int $limit = 500, int $before = 0, bool $includeContract = true) {
		$out = array();
		$where = 'offer_id = %d' . ($includeContract ? '' : " AND phase <> 'player_contract'") . ($before > 0 ? ' AND id < %d' : '') . ' ORDER BY id DESC';
		$parameters = $before > 0 ? [(int) $offerId,$before] : [(int) $offerId];
		$r = $db->querySelect('*', 'transfer_negotiation_message', $where, $parameters, max(1,min(500,$limit)));
		while ($r && ($row = $r->fetch_array())) {
			if (in_array($row['message_key'], array('club_greeting', 'club_reviewing', 'club_reviewing_again'), true)) {
				$row['sender_type'] = 'system';
				$row['sender_user_id'] = 0;
			}
			// Bereits gespeicherte Nachrichten aus der ersten Version ebenfalls korrekt
			// als Saisons anzeigen, ohne die Verhandlungshistorie umzuschreiben.
			$row['rendered_text'] = preg_replace_callback(
				'/•\s*Laufzeit:\s*(\d+)\s*Saison\(en\)/u',
				function ($match) {
					$seasons = (int) $match[1];
					return '• Vertragsdauer: ' . $seasons . ' ' . ($seasons === 1 ? 'Saison' : 'Saisons');
				},
				(string) ($row['rendered_text'] ?? '')
			);
			$payload = json_decode((string) $row['payload_json'],true);
			$row['revision'] = (int) ($payload['revision'] ?? 0);
			$out[] = $row;
		}
		if ($r) { $r->free(); }
		return array_reverse($out);
	}

	private static function messageExists(DbConnection $db, $offerId, $messageKey) {
		$r = $db->querySelect('id', 'transfer_negotiation_message',
			"offer_id = %d AND message_key = '%s'",
			array((int) $offerId, substr((string) $messageKey, 0, 80)),
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return (bool) $row;
	}

	private static function evaluateContract(array $player, array $terms) {
		$demands = DirectTransferOfferModel::computeContractDemandsForPlayer($player);
		$checks = array(
			'salary' => array('salary_too_low', 'Das angebotene Gehalt entspricht noch nicht meinen Vorstellungen. Wenn Sie diesen Punkt verbessern, bin ich zu weiteren Gesprächen bereit.'),
			'goal_bonus' => array('goal_bonus_too_low', 'Grundsätzlich kann ich mir einen Wechsel vorstellen. Bei der Torprämie wünsche ich mir jedoch bessere Konditionen.'),
			'appearance_bonus' => array('appearance_bonus_too_low', 'Die angebotene Einsatzprämie ist für mich noch nicht ausreichend. Mit einer Anpassung können wir die Gespräche fortsetzen.'),
			'assist_bonus' => array('assist_bonus_too_low', 'Die angebotene Vorlagenprämie entspricht noch nicht meinen Erwartungen.'),
			'title_bonus' => array('title_bonus_too_low', 'Bei der Titelprämie möchte ich bessere Konditionen verhandeln.'),
			'clean_sheet_bonus' => array('clean_sheet_bonus_too_low', 'Die Zu-null-Prämie entspricht noch nicht meinen Vorstellungen. Wenn Sie diesen Punkt anpassen, können wir die Gespräche fortsetzen.'),
			'matches' => array('contract_too_short', 'Die angebotene Vertragsdauer bietet mir nicht die gewünschte Planungssicherheit. Ich wünsche mir mehr Saisons.'),
		);
		foreach ($checks as $key => $response) {
			$minimum = (int) ($demands[$key] ?? 0);
			if ($minimum > 0 && (int) ($terms[$key] ?? 0) < (int) floor($minimum * 0.80)) {
				return array('accepted' => false, 'code' => $response[0], 'text' => $response[1]);
			}
		}
		$weights = isset($demands['weights']) && is_array($demands['weights'])
			? $demands['weights']
			: array('salary'=>48,'goal_bonus'=>8,'appearance_bonus'=>10,'assist_bonus'=>7,'title_bonus'=>7,'clean_sheet_bonus'=>5,'release_clause'=>5,'matches'=>10);
		$score = 0;
		foreach ($weights as $key => $weight) {
			if ((int) $weight < 1) { continue; }
			$demand = max(1, (int) ($demands[$key] ?? 1));
			$score += min(1.15, (int) ($terms[$key] ?? 0) / $demand) * $weight;
		}
		if ($score < 90) {
			return array('accepted' => false, 'code' => 'overall_package_too_low', 'text' => 'Vielen Dank für das Angebot. Einzelne Punkte sind interessant, das Gesamtpaket überzeugt mich jedoch noch nicht vollständig. Sie können die Konditionen direkt überarbeiten.');
		}
		return array('accepted' => true, 'code' => '', 'text' => '');
	}

	private static function willingness(DbConnection $db, array $offer, array $player) {
		$buyer = self::averageStrength($db, (int) $offer['sender_club_id']);
		$seller = self::averageStrength($db, (int) $offer['receiver_club_id']);
		$gap = $seller - $buyer;
		$roll = abs(crc32((string) $offer['player_id'] . ':' . (string) $offer['sender_club_id'])) % 100;
		return array('willing' => !($gap >= 9 && $roll < min(80, 25 + $gap * 3)), 'buyer_strength' => $buyer, 'seller_strength' => $seller);
	}

	private static function averageStrength(DbConnection $db, $clubId) {
		$r = $db->querySelect('AVG(w_staerke) AS avg_strength', 'spieler', "verein_id = %d AND status = '1'", (int) $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		return (float) ($row['avg_strength'] ?? 0);
	}

	public static function clubTerms(array $offer) {
		return array(
			'amount'=>(int)($offer['offer_amount']??0), 'installments'=>(int)($offer['installment_seasons']??1),
			'resale_pct'=>(int)($offer['weiterverkauf_bonus_pct']??0), 'bonus_metric'=>(string)($offer['leistungsbonus_typ']??''),
			'bonus_target'=>(int)($offer['leistungsbonus_schwelle']??0), 'bonus_amount'=>(int)($offer['leistungsbonus_betrag']??0),
			'loan'=>(string)($offer['loan_enabled']??'0')==='1', 'loan_fee'=>(int)($offer['loan_fee']??0),
			'loan_seasons'=>(int)($offer['loan_seasons']??0), 'salary_share'=>(int)($offer['loan_salary_share_pct']??0),
			'min_play'=>(int)($offer['loan_min_play_pct']??0), 'buy_option'=>(int)($offer['loan_buy_option_price']??0),
			'buy_obligation'=>(int)($offer['loan_buy_obligation_price']??0),
			'buy_option_installments' => max(1, (int) ($offer['loan_buy_option_installment_seasons'] ?? 1)),
			'buy_obligation_enabled' => (string) ($offer['loan_buy_obligation'] ?? '0') === '1',
			'buy_obligation_installments' => max(1, (int) ($offer['loan_buy_obligation_installment_seasons'] ?? 1)),
			'exchange' => DirectTransfersDataService::exchangeIdsFromOfferRow($offer)
		);
	}

	private static function suggestImprovedClubTerms(array $offer, array $player) {
		$terms = self::clubTerms($offer);
		$market = max(0, (int) ($player['player_marketvalue'] ?? $player['marktwert'] ?? 0));
		if (!empty($terms['loan'])) {
			$terms['loan_fee'] = max((int) $terms['loan_fee'], (int) round($market * 0.08), 100000);
			$terms['salary_share'] = max((int) $terms['salary_share'], 80);
			if ((int) $terms['min_play'] > 80) {
				$terms['min_play'] = 70;
			}
			if ((int) $terms['buy_option'] < 1 && $market > 0) {
				$terms['buy_option'] = (int) round($market * 1.1);
			}
		} else {
			$base = max((int) $terms['amount'], $market);
			$terms['amount'] = max(1, (int) round($base * 1.12));
			if ((int) $terms['resale_pct'] < 5) {
				$terms['resale_pct'] = 5;
			}
		}
		return $terms;
	}

	private static function exchangeCredit(WebSoccer $websoccer, DbConnection $db, array $offer) {
		$ids = DirectTransfersDataService::exchangeIdsFromOfferRow($offer);
		$total = 0;
		foreach (($ids['out'] ?? array()) as $playerId) {
			$exchange = PlayersDataService::getPlayerById($websoccer, $db, (int) $playerId);
			if (!is_array($exchange)) { continue; }
			$total += max(0, (int) ($exchange['player_marketvalue'] ?? $exchange['marktwert'] ?? 0));
		}
		return (int) round($total * 0.70);
	}

	private static function renderClubTermsAsBulletList(array $t) {
		$lines = array();
		if (!empty($t['loan'])) {
			$loanSeasons = max(1, (int) ($t['loan_seasons'] ?? 1));
			$lines[] = '• Leihdauer: ' . $loanSeasons . ' ' . ($loanSeasons === 1 ? 'Saison' : 'Saisons');
			$lines[] = '• Leihgebühr: ' . number_format((int) ($t['loan_fee'] ?? 0), 0, ',', '.') . ' €';
			$lines[] = '• Gehaltsübernahme: ' . (int) ($t['salary_share'] ?? 0) . ' %';
			$lines[] = '• Mindesteinsatzquote: ' . (int) ($t['min_play'] ?? 0) . ' %';
			if ((int) ($t['buy_option'] ?? 0) > 0) { $lines[] = '• Kaufoption: ' . number_format((int) $t['buy_option'], 0, ',', '.') . ' €'; }
		} else {
			$lines[] = '• Ablöse: ' . number_format((int) ($t['amount'] ?? 0), 0, ',', '.') . ' €';
			$lines[] = '• Zahlung in ' . max(1, (int) ($t['installments'] ?? 1)) . ' Rate(n)';
			if ((int) ($t['resale_pct'] ?? 0) > 0) { $lines[] = '• Weiterverkaufsbeteiligung: ' . (int) $t['resale_pct'] . ' %'; }
			if ((int) ($t['bonus_amount'] ?? 0) > 0) { $lines[] = '• Leistungsbonus: bis zu ' . number_format((int) $t['bonus_amount'], 0, ',', '.') . ' €'; }
		}
		return implode("\n", $lines);
	}

	private static function renderCompleteClubTerms(WebSoccer $websoccer, DbConnection $db, array $offer, array $terms) {
		$lines = array(self::renderClubTermsAsBulletList($terms));
		foreach (self::exchangeOfferText($websoccer, $db, $offer) as $line) { $lines[] = '• ' . $line; }
		return implode("\n", array_filter($lines, 'strlen'));
	}

	private static function renderClubOffer($name, array $t, $comment, array $exchangeText = array()) {
		$lines = array('Guten Tag,', '', 'unser Angebot für ' . $name . ' lautet:');
		if ($t['loan']) {
			$loanSeasons = (int) $t['loan_seasons'];
			$lines[] = '• Leihdauer: ' . $loanSeasons . ' ' . ($loanSeasons === 1 ? 'Saison' : 'Saisons');
			$lines[] = '• Leihgebühr: ' . number_format($t['loan_fee'], 0, ',', '.') . ' €';
			$lines[] = '• Gehaltsübernahme: ' . $t['salary_share'] . ' %';
			$lines[] = '• Mindesteinsatzquote: ' . $t['min_play'] . ' %';
			if ($t['buy_option'] > 0) { $lines[] = '• Kaufoption: ' . number_format($t['buy_option'], 0, ',', '.') . ' €'; }
			if ($t['buy_obligation'] > 0) { $lines[] = '• Kaufpflicht: ' . number_format($t['buy_obligation'], 0, ',', '.') . ' €'; }
		} else {
			$lines[] = '• Ablöse: ' . number_format($t['amount'], 0, ',', '.') . ' €';
			$lines[] = '• Zahlung in ' . max(1, $t['installments']) . ' Rate(n)';
			if ($t['bonus_amount'] > 0) { $lines[] = '• Leistungsbonus: bis zu ' . number_format($t['bonus_amount'], 0, ',', '.') . ' €'; }
			if ($t['resale_pct'] > 0) { $lines[] = '• Weiterverkaufsbeteiligung: ' . $t['resale_pct'] . ' %'; }
		}
		foreach ($exchangeText as $line) {
			$lines[] = '• ' . $line;
		}
		if (trim($comment) !== '') { $lines[] = ''; $lines[] = trim($comment); }
		$lines[] = ''; $lines[] = 'Wir freuen uns auf Ihre Rückmeldung.';
		return implode("\n", $lines);
	}

	/**
	 * Renders all saved swap players, in both directions, for the immutable
	 * offer message. This prevents a two-player swap from being reduced to the
	 * legacy offer_player1/2 display.
	 */
	private static function exchangeOfferText(WebSoccer $websoccer, DbConnection $db, array $offer) {
		if (!class_exists('DirectTransfersDataService')) {
			return array();
		}
		$bundle = DirectTransfersDataService::exchangeIdsFromOfferRow($offer);
		$lines = array();
		$outNames = DirectTransfersDataService::resolvePlayerDisplayNames($websoccer, $db, $bundle['out']);
		$inNames = DirectTransfersDataService::resolvePlayerDisplayNames($websoccer, $db, $bundle['in']);
		if (count($outNames)) {
			$lines[] = 'Tauschspieler unseres Vereins: ' . implode(', ', $outNames);
		}
		if (count($inNames)) {
			$lines[] = 'Zusätzliche Spieler des Verkäufers: ' . implode(', ', $inNames);
		}
		return $lines;
	}

	private static function renderContractOffer($name, array $t) {
		$seasons = max(0, (int) ($t['matches'] ?? 0));
		$lines = array(
			'Guten Tag,', '', 'unser Vertragsangebot für ' . $name . ' lautet:',
			'• Vertragsdauer: ' . $seasons . ' ' . ($seasons === 1 ? 'Saison' : 'Saisons'),
			'• Gehalt pro Saison: ' . number_format((int) ($t['salary'] ?? 0), 0, ',', '.') . ' €',
		);
		$labels = array('goal_bonus' => 'Torprämie', 'appearance_bonus' => 'Einsatzprämie', 'assist_bonus' => 'Vorlagenprämie', 'title_bonus' => 'Titelprämie', 'clean_sheet_bonus' => 'Zu-null-Prämie');
		foreach ($labels as $key => $label) {
			if ((int) ($t[$key] ?? 0) > 0) {
				$lines[] = '• ' . $label . ': ' . number_format((int) $t[$key], 0, ',', '.') . ' €';
			}
		}
		if ((int) ($t['release_clause'] ?? 0) > 0) {
			$lines[] = '• Ausstiegsklausel: ' . number_format((int) $t['release_clause'], 0, ',', '.') . ' €';
		}
		return implode("\n", $lines);
	}

	private static function playerName(array $player) {
		return trim((string) ($player['player_pseudonym'] ?? '')) !== '' ? (string) $player['player_pseudonym'] : trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
	}
}
