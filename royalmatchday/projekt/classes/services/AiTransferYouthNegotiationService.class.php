<?php
/**
 * Eingehende Jugend-Kaufangebote an KI-Vereine (user_id = 0).
 */
class AiTransferYouthNegotiationService {

	/**
	 * @return array{accepted:int,rejected:int}
	 */
	public static function processIncomingOffers(WebSoccer $websoccer, DbConnection $db) {
		$out = array('accepted' => 0, 'rejected' => 0);
		if (!getConfig('youth_enabled') || !getConfig('transferoffers_enabled') || !AiTransferConfigService::isEnabled()) {
			return $out;
		}
		if (!class_exists('YouthTransfersDataService')) {
			return $out;
		}
		YouthTransfersDataService::ensureSchema($db);
		$limit = max(1, min(20, (int) getConfig('ai_transfer_incoming_per_run', 12)));
		$q = @$db->connection->query(
			'SELECT O.* FROM `youth_transfer_offer` AS O'
			. ' INNER JOIN verein AS V ON V.id = O.receiver_club_id AND COALESCE(NULLIF(V.user_id_actual,0),V.user_id,0)=0'
			. ' INNER JOIN youthplayer AS Y ON Y.id = O.youthplayer_id AND Y.team_id = O.receiver_club_id'
			. " WHERE O.rejected_date = 0 AND O.admin_approval_pending = '0'"
			. ' ORDER BY O.offer_amount DESC, O.submitted_date ASC LIMIT ' . $limit
		);
		if (!$q) {
			return $out;
		}
		while ($offer = $q->fetch_array()) {
			$offerId = (int) ($offer['id'] ?? 0);
			$clubId = (int) ($offer['receiver_club_id'] ?? 0);
			if ($offerId < 1 || $clubId < 1) {
				continue;
			}
			if (!AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
			$decision = self::_evaluateOffer($websoccer, $db, $clubId, $offer, $profile);
			if ($decision === 'accept') {
				try {
					YouthTransfersDataService::executeYouthTransferFromOffer($websoccer, $db, $offerId);
					$out['accepted']++;
					self::_log($db, $clubId, (int) ($offer['youthplayer_id'] ?? 0), 'youth_incoming_accept', 'offer=' . $offerId, (int) ($offer['offer_amount'] ?? 0));
				} catch (Throwable $e) {
					self::_reject($db, $offerId, 'execute_failed');
					$out['rejected']++;
				}
			} else {
				self::_reject($db, $offerId, $decision);
				$out['rejected']++;
				self::_notifySender($websoccer, $db, $offer);
			}
		}
		$q->free();
		return $out;
	}

	/**
	 * @param array<string,mixed> $offer
	 * @param array<string,mixed> $profile
	 * @return string accept|reject_*
	 */
	private static function _evaluateOffer(WebSoccer $websoccer, DbConnection $db, $clubId, array $offer, array $profile) {
		$youthId = (int) ($offer['youthplayer_id'] ?? 0);
		if ($youthId < 1) {
			return 'reject_no_player';
		}
		try {
			$i18n = I18n::getInstance(getConfig('supported_languages'));
			$youth = YouthPlayersDataService::getYouthPlayerById($websoccer, $db, $i18n, $youthId);
		} catch (Throwable $e) {
			return 'reject_no_player';
		}
		if ((int) ($youth['team_id'] ?? 0) !== (int) $clubId) {
			return 'reject_no_player';
		}
		if (isset($youth['lending_owner_id']) && (int) $youth['lending_owner_id'] > 0) {
			return 'reject_on_loan';
		}
		$amount = (int) ($offer['offer_amount'] ?? 0);
		$mv = max(1, (int) ($youth['marketvalue'] ?? $youth['marktwert'] ?? 0));
		$strength = (int) ($youth['strength'] ?? $youth['w_staerke'] ?? 0);
		$minPct = AiTransferConfigService::sellMinPct();
		if ($amount < (int) round($mv * ($minPct / 100))) {
			return 'reject_low_offer';
		}
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ($philosophy === 'talent' && (int) ($youth['age'] ?? 99) <= 19 && $amount < (int) round($mv * 1.2)) {
			return 'reject_talent_young';
		}
		if ($philosophy === 'stars' && $strength >= 72 && $amount < (int) round($mv * 1.35)) {
			return 'reject_star';
		}
		$adv = array();
		if (!empty($offer['advanced_json'])) {
			$decoded = json_decode((string) $offer['advanced_json'], true);
			if (is_array($decoded)) {
				$adv = $decoded;
			}
		}
		if (!empty($adv['loan_enabled']) && (string) $adv['loan_enabled'] === '1') {
			return 'reject_youth_loan';
		}
		$mapped = YouthPlayersDataService::mapYouthToDirectOfferPlayerArray($youth);
		$offeredSalary = isset($adv['contract_salary']) ? (int) $adv['contract_salary'] : (int) ($mapped['player_contract_salary'] ?? 0);
		$minSalary = (int) ceil(((int) ($mapped['player_contract_salary'] ?? 1000)) * 1.05);
		if ($offeredSalary < (int) floor($minSalary * 0.85)) {
			return 'reject_contract';
		}
		return 'accept';
	}

	/**
	 * @param array<string,mixed> $offer
	 */
	private static function _notifySender(WebSoccer $websoccer, DbConnection $db, array $offer) {
		$senderUserId = (int) ($offer['sender_user_id'] ?? 0);
		$senderClubId = (int) ($offer['sender_club_id'] ?? 0);
		if ($senderUserId < 1 || !class_exists('NotificationsDataService')) {
			return;
		}
		if ($senderClubId < 1 || AiTransferClubGuard::isAiControlledClub($db, $senderClubId, $websoccer)) {
			return;
		}
		$youthId = (int) ($offer['youthplayer_id'] ?? 0);
		$playerName = '';
		if ($youthId > 0 && class_exists('YouthPlayersDataService')) {
			try {
				$i18n = I18n::getInstance(getConfig('supported_languages'));
				$y = YouthPlayersDataService::getYouthPlayerById($websoccer, $db, $i18n, $youthId);
				$playerName = trim((string) ($y['firstname'] ?? '') . ' ' . (string) ($y['lastname'] ?? ''));
			} catch (Throwable $e) {
				$playerName = '';
			}
		}
		$receiverTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) ($offer['receiver_club_id'] ?? 0));
		$receiverClubLabel = (is_array($receiverTeam) && !empty($receiverTeam['team_name']))
			? (string) $receiverTeam['team_name'] : getMessage('entity_club');
		NotificationsDataService::createNotification($websoccer, $db, $senderUserId, 'transferoffer_notification_rejected',
			array('playername' => $playerName, 'receiverclub' => $receiverClubLabel, 'ai_generated' => 1), 'transferoffer', 'transferoffers', 'tab=sent', $senderClubId);
	}

	private static function _reject(DbConnection $db, $offerId, $reason) {
		$db->queryUpdate(array(
			'rejected_date' => (string) getNowAsTimestamp(),
			'rejected_message' => substr((string) $reason, 0, 255),
			'rejected_allow_alternative' => '1',
		), 'youth_transfer_offer', 'id = %d', (int) $offerId);
	}

	private static function _log(DbConnection $db, $clubId, $playerId, $action, $detail, $amount) {
		if (!class_exists('AiTransferSchemaService')) {
			return;
		}
		AiTransferSchemaService::ensureSchema($db);
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'action' => substr((string) $action, 0, 32),
			'detail' => substr((string) $detail, 0, 255),
			'amount' => (string) (int) $amount,
			'created_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_activity');
	}
}
