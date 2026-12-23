<?php

/**
 * Transferzentrale für eingehende, ausgehende, laufende, abgeschlossene und
 * abgelehnte Verhandlungen.
 */
class TransferOffersModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return (getConfig('transferoffers_enabled') == 1);
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$userId = (int) $this->_websoccer->getUser()->id;
		$now = (int) getNowAsTimestamp();
		$tabs = array('all','incoming', 'outgoing', 'contracts', 'completed', 'rejected', 'archive');
		$activeTab = strtolower(trim((string) $this->_websoccer->getRequestParameter('tab')));
		if (!in_array($activeTab, $tabs, true)) {
			$activeTab = 'all';
		}

		$groups = array(
			'incoming' => array(),
			'outgoing' => array(),
			'contracts' => array(),
			'rejected' => array(),
		);
		$allOffers = DirectTransfersDataService::getTransferCenterOffers(
			$this->_websoccer,
			$this->_db,
			$clubId,
			$userId,
			300
		);
		foreach ($allOffers as $offer) {
			$offer = $this->decorateOffer($offer, $clubId, $now);
			$playerCanRenegotiate = (string) ($offer['club_status'] ?? '') === 'accepted'
				&& in_array((string) ($offer['player_status'] ?? ''), array('rejected_terms', 'rejected_move'), true)
				&& (int) ($offer['offer_rejected_date'] ?? 0) === 0
				&& ((int) ($offer['expires_at'] ?? 0) === 0 || (int) $offer['expires_at'] >= $now);
			$isRejected = !$playerCanRenegotiate && ((int) $offer['offer_rejected_date'] > 0
				|| (string) $offer['club_status'] === 'rejected'
				|| in_array((string) $offer['player_status'], array('rejected_terms', 'rejected_move'), true)
				|| (string) $offer['status_key'] === 'expired');
			if ($isRejected) {
				$groups['rejected'][] = $offer;
				continue;
			}
			if (in_array((string) $offer['current_phase'], array('player_contract', 'completion'), true)
					|| (string) $offer['club_status'] === 'accepted') {
				$groups['contracts'][] = $offer;
				continue;
			}
			if ((int) $offer['receiver_club_id'] === $clubId) {
				$groups['incoming'][] = $offer;
			} else {
				$groups['outgoing'][] = $offer;
			}
		}

		$completed = array();
		try {
			$completed = TransfermarketDataService::getCompletedTransfersForFeed(
				$this->_websoccer,
				$this->_db,
				'(T.buyer_club_id = %d OR T.seller_club_id = %d) ORDER BY T.datum DESC',
				array($clubId, $clubId),
				0,
				100
			);
		} catch (Throwable $ignored) {
			$completed = array();
		}
		$completedStats = array('arrivals' => 0, 'departures' => 0, 'loans' => 0, 'swaps' => 0, 'income' => 0, 'expenses' => 0);
		foreach ($completed as &$transfer) {
			$transfer['direction'] = ((int) $transfer['to_id'] === $clubId) ? 'arrival' : 'departure';
			$transfer['display_name'] = trim((string) ($transfer['player_pseudonym'] ?? '')) !== ''
				? (string) $transfer['player_pseudonym']
				: trim((string) ($transfer['player_firstname'] ?? '') . ' ' . (string) ($transfer['player_lastname'] ?? ''));
			$transfer['is_loan'] = ((string) ($transfer['directtransfer_is_loan'] ?? '0') === '1');
			$transfer['amount'] = $transfer['is_loan']
				? (int) ($transfer['directtransfer_loan_fee'] ?? 0)
				: (int) ($transfer['directtransfer_amount'] ?? 0);
			$presentation = null;
			if (class_exists('TransferHypeService')) {
				try {
					$presentation = TransferHypeService::findForCompletedTransfer(
						$this->_db, (int)($transfer['transfer_id']??0), (int)($transfer['player_id']??0),
						(int)($transfer['to_id']??0), (int)($transfer['transfer_date']??0)
					);
				} catch (Throwable $ignored) {}
			}
			$terms = is_array($presentation) && isset($presentation['transfer_terms']) && is_array($presentation['transfer_terms'])
				? $presentation['transfer_terms'] : array();
			$historicTerms = $this->completedEventTerms((int)($transfer['transfer_id'] ?? 0));
			foreach ($historicTerms as $termKey => $termValue) {
				if (!array_key_exists($termKey, $terms)) {
					$terms[$termKey] = $termValue;
				}
			}
			$terms += array(
				'is_loan'=>$transfer['is_loan'], 'amount'=>$transfer['amount'],
				'installment_seasons'=>max(1,(int)($transfer['installment_seasons']??1)),
				'loan_fee'=>(int)($transfer['directtransfer_loan_fee']??0),
				'loan_buy_option_price'=>(int)($transfer['directtransfer_loan_buy_option_price']??0),
				'loan_buy_obligation'=>(string)($transfer['directtransfer_loan_buy_obligation']??'0')==='1',
				'loan_buy_obligation_price'=>(int)($transfer['directtransfer_loan_buy_obligation_price']??0),
				'resale_bonus_pct'=>0, 'performance_metric'=>'', 'performance_target'=>0, 'performance_bonus_amount'=>0,
				'exchange_players'=>array(), 'comment'=>'', 'contract_seasons'=>(int)($presentation['contract_seasons']??0),
				'contract_salary'=>(int)($presentation['salary']??0), 'contract_goal_bonus'=>0, 'contract_appearance_bonus'=>0,
				'contract_assist_bonus'=>0, 'contract_title_bonus'=>0, 'contract_clean_sheet_bonus'=>0, 'contract_release_clause'=>0
			);
			$transfer['detail_terms'] = $terms;
			$transfer['negotiation_messages'] = is_array($presentation) && !empty($presentation['negotiation_messages']) ? $presentation['negotiation_messages'] : array();
			$transfer['presentation_offer_id'] = is_array($presentation) ? (int)($presentation['offer_id']??0) : 0;
			$transfer['has_presentation'] = $transfer['presentation_offer_id'] > 0;
			if ($transfer['direction'] === 'departure') {
				$transfer['detail_terms'] = array_filter($terms, static fn($key) => strpos($key, 'contract_') !== 0, ARRAY_FILTER_USE_KEY);
				$transfer['negotiation_messages'] = array_values(array_filter($transfer['negotiation_messages'],
					static fn($message) => ($message['phase'] ?? '') === 'club_offer'));
			}
			if (!$transfer['negotiation_messages'] && $transfer['presentation_offer_id'] > 0 && class_exists('TransferNegotiationService')) {
				try { $transfer['negotiation_messages'] = TransferNegotiationService::messages($this->_db, $transfer['presentation_offer_id'],500,0,$transfer['direction'] === 'arrival'); } catch (Throwable $ignored) {}
			}
			if ($transfer['is_loan']) {
				$completedStats['loans']++;
			} elseif ($transfer['direction'] === 'arrival') {
				$completedStats['arrivals']++;
			} else {
				$completedStats['departures']++;
			}
			if ((int) ($transfer['exchangeplayer1_id'] ?? 0) > 0 || (int) ($transfer['exchangeplayer2_id'] ?? 0) > 0) {
				$completedStats['swaps']++;
			}
			if ($transfer['direction'] === 'arrival') {
				$completedStats['expenses'] += $transfer['amount'];
			} else {
				$completedStats['income'] += $transfer['amount'];
			}
		}
		unset($transfer);

		$selectedContract = null;
		$selectedMessages = array();
		$selectedId = (int) $this->_websoccer->getRequestParameter('selected');
		foreach ($groups['contracts'] as $candidate) {
			if ($selectedContract === null || (int) $candidate['offer_id'] === $selectedId) {
				$selectedContract = $candidate;
			}
			if ((int) $candidate['offer_id'] === $selectedId) {
				break;
			}
		}
		if ($selectedContract && class_exists('TransferNegotiationService')) {
			$selectedMessages = TransferNegotiationService::messages($this->_db, (int) $selectedContract['offer_id']);
		}

		$todayStart = strtotime(date('Y-m-d 00:00:00', $now));
		$todayCompleted = 0;
		foreach ($completed as $transfer) {
			if ((int) ($transfer['transfer_date'] ?? 0) >= $todayStart) {
				$todayCompleted++;
			}
		}
		$rejectedStats = array('club' => 0, 'player' => 0, 'expired' => 0, 'cancelled' => 0, 'amount' => 0);
		foreach ($groups['rejected'] as $offer) {
			$rejectedStats['amount'] += (int) $offer['offer_amount'];
			if ((string) $offer['status_key'] === 'expired') {
				$rejectedStats['expired']++;
			} elseif (in_array((string) $offer['player_status'], array('rejected_terms', 'rejected_move'), true)) {
				$rejectedStats['player']++;
			} elseif ((string) $offer['rejection_code'] === 'cancelled') {
				$rejectedStats['cancelled']++;
			} else {
				$rejectedStats['club']++;
			}
		}

		return array(
			'transfer_center_tab' => $activeTab,
			'transfer_center_room_details' => in_array($activeTab,['all','incoming','outgoing','contracts'],true)
				? array_column($this->activeRoomSummaries($clubId,$userId),null,'id') : [],
			'transfer_center_all' => array_merge($groups['incoming'], $groups['contracts'], $groups['outgoing']),
			'transfer_center_archive' => $activeTab === 'archive' && TransferNegotiationService::managesClub($this->_db, $clubId, $userId) ? TransferNegotiationService::archiveForClub($this->_db, $clubId) : array(),
			'transfer_center_incoming' => $groups['incoming'],
			'transfer_center_outgoing' => $groups['outgoing'],
			'transfer_center_contracts' => $groups['contracts'],
			'transfer_center_completed' => $completed,
			'transfer_center_rejected' => $groups['rejected'],
			'transfer_center_selected_contract' => $selectedContract,
			'transfer_center_selected_messages' => $selectedMessages,
			'transfer_center_completed_stats' => $completedStats,
			'transfer_center_rejected_stats' => $rejectedStats,
			'transfer_center_dashboard' => array(
				'new' => count($groups['incoming']),
				'waiting' => count($groups['outgoing']),
				'contracts' => count($groups['contracts']),
				'today_completed' => $todayCompleted,
			),
			'transfer_center_counts' => array(
				'incoming' => count($groups['incoming']),
				'outgoing' => count($groups['outgoing']),
				'contracts' => count($groups['contracts']),
				'completed' => count($completed),
				'rejected' => count($groups['rejected']),
			),
			'transfer_center_now' => $now,
		);
	}

	/**
	 * Reconstructs clauses of transfers that were completed before the
	 * presentation payload started persisting a full snapshot.
	 */
	private function completedEventTerms($transferId) {
		$transferId = (int) $transferId;
		if ($transferId < 1 || !isset($this->_db->connection)) {
			return array();
		}
		$sql = "SELECT payload_json FROM `core_domain_event` WHERE aggregate_type='transfer'"
			. " AND aggregate_id=" . $transferId . " AND event_type='transfer.completed.v1' ORDER BY id DESC LIMIT 1";
		$result = @$this->_db->connection->query($sql);
		if (!$result || !($row = $result->fetch_assoc())) {
			return array();
		}
		$payload = json_decode((string) ($row['payload_json'] ?? ''), true);
		if (!is_array($payload)) {
			return array();
		}
		$exchangePlayers = array();
		foreach ((array) ($payload['exchange_player_names'] ?? array()) as $name) {
			$name = trim((string) $name);
			if ($name !== '') $exchangePlayers[] = $name;
		}
		return array(
			'is_loan' => !empty($payload['is_loan']),
			'amount' => (int) ($payload['amount'] ?? 0),
			'installment_seasons' => max(1, (int) ($payload['installment_seasons'] ?? 1)),
			'resale_bonus_pct' => (int) ($payload['resale_bonus_pct'] ?? 0),
			'performance_metric' => (string) ($payload['performance_metric'] ?? ''),
			'performance_target' => (int) ($payload['performance_target'] ?? 0),
			'performance_bonus_amount' => (int) ($payload['performance_bonus_amount'] ?? 0),
			'exchange_players' => $exchangePlayers,
			'loan_seasons' => max(1, (int) ($payload['loan_seasons'] ?? 1)),
			'loan_fee' => (int) ($payload['loan_fee'] ?? 0),
			'loan_salary_share_pct' => (int) ($payload['loan_salary_share_pct'] ?? 0),
			'loan_min_play_pct' => (int) ($payload['loan_min_play_pct'] ?? 0),
			'loan_buy_option_price' => (int) ($payload['loan_buy_option_price'] ?? 0),
			'loan_buy_obligation' => (string) ($payload['loan_buy_obligation'] ?? '0') === '1',
			'loan_buy_obligation_price' => (int) ($payload['loan_buy_obligation_price'] ?? 0),
			'contract_release_clause' => (int) ($payload['contract_release_clause'] ?? 0)
		);
	}

	/** Records exposed in fmPad link to the same rooms as the full transfer center. */
	public function activeRoomSummaries($clubId, $userId) {
		if (!$this->renderView() || !TransferNegotiationService::managesClub($this->_db, $clubId, $userId)) {
			return array();
		}
		$now = (int) getNowAsTimestamp();
		$offers = DirectTransfersDataService::getTransferCenterOffers($this->_websoccer, $this->_db, $clubId, $userId, 200);
		$summaries = array();
		foreach ($offers as $offer) {
			if ((int) $offer['offer_rejected_date'] > 0 || !empty($offer['completed_at']) || TransferNegotiationService::isExpired($offer)) {
				continue;
			}
			$offer = $this->decorateOffer($offer, $clubId, $now);
			$incoming = $offer['direction'] === 'incoming';
			$clubStatus = (string) $offer['club_status'];
			$actionRequired = $offer['admin_status'] !== 'pending' && ($incoming
				? !in_array($clubStatus, array('accepted', 'rejected', 'countered'), true)
				: in_array($clubStatus, array('accepted', 'countered'), true) && $offer['player_status'] !== 'rejected_move');
			$loan = (string) $offer['loan_enabled'] === '1';
			$id = (int) $offer['offer_id'];
			$summaries[$id] = array(
				'id' => $id,
				'player' => $offer['display_name'],
				'partner' => $offer['partner_club_name'],
				'player_id' => (int) $offer['player_id'],
				'picture' => (string) ($offer['player_picture'] ?? ''),
				'position' => (string) ($offer['player_position_main'] ?? ''),
				'age' => (int) ($offer['player_age'] ?? 0),
				'flag' => empty($offer['player_nationality']) ? '' : $this->_websoccer->getSkin()->getImage(
					'flags/players/' . PlayersDataService::getFlagFilename($offer['player_nationality']) . '.png'),
				'buyer' => $offer['sender_club_name'],
				'seller' => $offer['receiver_club_name'],
				'buyer_picture' => (string) ($offer['sender_club_picture'] ?? ''),
				'seller_picture' => (string) ($offer['receiver_club_picture'] ?? ''),
				'direction' => $offer['direction'],
				'phase' => (string) $offer['current_phase'],
				'contract_seasons' => (int) ($offer['contract_matches'] ?? 0),
				'ready' => !$incoming && $clubStatus === 'accepted' && $offer['player_status'] === 'accepted' && $offer['admin_status'] !== 'pending',
				'waiting' => !$actionRequired && $clubStatus !== 'rejected' && $offer['admin_status'] !== 'pending',
				'unread' => 0,
				'status' => $offer['status_label'],
				'action_required' => $actionRequired,
				'loan' => $loan,
				'amount' => (int) ($loan ? ($offer['loan_fee'] ?? 0) : $offer['offer_amount']),
				'installments' => $loan ? null : max(1, (int) $offer['installment_seasons']),
				'expires_at' => (int) $offer['expires_at'],
				'updated_at' => (int) $offer['offer_submitted_date'],
				'url' => $this->_websoccer->getInternalUrl('transfer-negotiation', 'offer_id=' . $id),
			);
		}
		if ($summaries) {
			$ids = implode(',', array_keys($summaries));
			$result = $this->_db->connection->query(
				"SELECT M.offer_id, M.rendered_text, M.created_at FROM transfer_negotiation_message M "
				. "INNER JOIN (SELECT MAX(id) AS message_id FROM transfer_negotiation_message WHERE offer_id IN ($ids) GROUP BY offer_id) L "
				. "ON L.message_id = M.id"
			);
			while ($result && ($message = $result->fetch_assoc())) {
				$id = (int) $message['offer_id'];
				$summaries[$id]['last_message'] = $message['rendered_text'];
				$summaries[$id]['updated_at'] = (int) $message['created_at'];
			}
			if ($result) {
				$result->free();
			}
			$unread = $this->_db->querySelect('M.offer_id,COUNT(*) AS total',
				'transfer_negotiation_message M LEFT JOIN transfer_negotiation_workspace W ON W.offer_id=M.offer_id AND W.club_id='.(int)$clubId.' AND W.user_id='.(int)$userId,
				'M.offer_id IN ('.$ids.') AND M.sender_user_id<>'.(int)$userId
				." AND M.message_key NOT IN ('club_greeting','club_reviewing','club_reviewing_again') AND M.id>COALESCE(W.last_message_id,0) GROUP BY M.offer_id");
			foreach ($unread as $row) $summaries[(int)$row['offer_id']]['unread'] = (int) $row['total'];
			$unread->free();
		}
		usort($summaries, static function (array $a, array $b) {
			return ($b['action_required'] <=> $a['action_required'])
				?: (($a['expires_at'] ?: PHP_INT_MAX) <=> ($b['expires_at'] ?: PHP_INT_MAX))
				?: ($b['updated_at'] <=> $a['updated_at']);
		});
		return $summaries;
	}

	private function decorateOffer(array $offer, $clubId, $now) {
		$offer['display_name'] = trim((string) ($offer['player_pseudonym'] ?? '')) !== ''
			? (string) $offer['player_pseudonym']
			: trim((string) ($offer['player_firstname'] ?? '') . ' ' . (string) ($offer['player_lastname'] ?? ''));
		$incoming = (int) ($offer['receiver_club_id'] ?? 0) === (int) $clubId;
		$offer['direction'] = $incoming ? 'incoming' : 'outgoing';
		$offer['partner_club_id'] = $incoming ? (int) $offer['sender_club_id'] : (int) $offer['receiver_club_id'];
		$offer['partner_club_name'] = $incoming ? (string) $offer['sender_club_name'] : (string) $offer['receiver_club_name'];
		$offer['partner_club_picture'] = $incoming ? (string) ($offer['sender_club_picture'] ?? '') : (string) ($offer['receiver_club_picture'] ?? '');
		$offer['partner_manager_name'] = $incoming ? (string) ($offer['sender_user_name'] ?? 'Vereinsführung') : (string) ($offer['receiver_user_name'] ?? 'Vereinsführung');
		$offer['own_manager_name'] = $incoming ? (string) ($offer['receiver_user_name'] ?? 'Manager') : (string) ($offer['sender_user_name'] ?? 'Manager');
		$expires = (int) ($offer['expires_at'] ?? 0);
		$offer['remaining_seconds'] = $expires > 0 ? max(0, $expires - (int) $now) : 0;
		$offer['age_seconds'] = max(0, (int) $now - (int) ($offer['offer_submitted_date'] ?? 0));
		$offer['status_key'] = 'reviewing';
		$offer['status_label'] = $incoming ? 'Neu' : 'Wird geprüft';
		if ((string) ($offer['admin_status'] ?? '') === 'pending') {
			$offer['status_key'] = 'contract';
			$offer['status_label'] = 'Adminfreigabe ausstehend';
		} elseif (TransferNegotiationService::isExpired($offer)) {
			$offer['status_key'] = 'expired';
			$offer['status_label'] = 'Abgelaufen';
		} elseif ((string) ($offer['club_status'] ?? '') === 'countered') {
			$offer['status_key'] = 'countered';
			$offer['status_label'] = $incoming ? 'Gegenangebot gesendet' : 'Gegenangebot erhalten';
		} elseif ((string) ($offer['player_status'] ?? '') === 'accepted') {
			$offer['status_key'] = 'accepted';
			$offer['status_label'] = 'Vertrag angenommen';
		} elseif (in_array((string) ($offer['player_status'] ?? ''), array('rejected_terms', 'rejected_move'), true)) {
			$offer['status_key'] = 'rejected';
			$offer['status_label'] = 'Vom Spieler abgelehnt';
		} elseif ((string) ($offer['club_status'] ?? '') === 'rejected' || (int) ($offer['offer_rejected_date'] ?? 0) > 0) {
			$offer['status_key'] = 'rejected';
			$offer['status_label'] = 'Abgelehnt';
		} elseif ((string) ($offer['club_status'] ?? '') === 'accepted') {
			$offer['status_key'] = 'contract';
			$offer['status_label'] = 'Spielerverhandlung';
		}
		$reason = trim((string) ($offer['offer_rejected_message'] ?? ''));
		if ($reason === '') {
			$reason = trim((string) ($offer['player_response_text'] ?? ''));
		}
		$offer['rejection_reason'] = $reason !== '' ? $reason : $this->rejectionLabel((string) ($offer['rejection_code'] ?? ''));
		return $offer;
	}

	private function rejectionLabel($code) {
		$labels = array(
			'club_rejected' => 'Die Transferbedingungen wurden vom Verein abgelehnt.',
			'salary_too_low' => 'Das angebotene Gehalt ist zu niedrig.',
			'goal_bonus_too_low' => 'Die Torprämie entspricht nicht den Vorstellungen des Spielers.',
			'appearance_bonus_too_low' => 'Die Einsatzprämie ist nicht ausreichend.',
			'assist_bonus_too_low' => 'Die Vorlagenprämie ist nicht ausreichend.',
			'title_bonus_too_low' => 'Die Titelprämie ist nicht ausreichend.',
			'clean_sheet_bonus_too_low' => 'Die Zu-null-Prämie ist nicht ausreichend.',
			'contract_too_short' => 'Die angebotene Vertragsdauer in Saisons ist zu kurz.',
			'overall_package_too_low' => 'Das Vertragspaket überzeugt den Spieler nicht.',
			'not_interested_in_move' => 'Der Spieler möchte nicht zu diesem Verein wechseln.',
			'expired' => 'Das Angebot ist ohne Einigung abgelaufen.',
			'cancelled' => 'Das Angebot wurde vom anbietenden Verein zurückgezogen.',
		);
		return isset($labels[$code]) ? $labels[$code] : 'Das Angebot wurde nicht angenommen.';
	}
}

?>
