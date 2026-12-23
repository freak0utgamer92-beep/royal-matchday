<?php

/** Read model for the versioned signing record. Settlement is handled by the existing transfer service. */
class TransferSigningDataService {
	public static function confirmations(array $offer, array $revisions, array $messages, array $seller, array $buyer) {
		$clubVersion = 0;
		$playerVersion = 0;
		$sellerAt = 0;
		$sellerActor = 0;
		$buyerAt = 0;
		$playerAt = 0;
		$signedAt = 0;
		$clubAccepted = ($offer['club_status'] ?? '') === 'accepted';
		$playerAccepted = ($offer['player_status'] ?? '') === 'accepted' && TransferNegotiationService::offerRequiresPlayerContract($offer);
		foreach ($revisions as $revision) {
			$version = (int) $revision['revision_number'];
			if ($revision['phase'] === TransferNegotiationService::PHASE_CLUB && !$clubVersion) {
				$clubVersion = $version;
				if ($clubAccepted && (int) $revision['created_by'] === (int) ($offer['sender_user_id'] ?? -1)) {
					$buyerAt = (int) $revision['created_at'];
				}
			} elseif ($revision['phase'] === TransferNegotiationService::PHASE_PLAYER && !$playerVersion) {
				$playerVersion = $version;
			}
		}

		foreach ($messages as $message) {
			$key = $message['message_key'] ?? '';
			$data = json_decode((string) ($message['payload_json'] ?? ''), true);
			if ($clubAccepted && in_array($key, ['club_accepted', 'club_accepted_loan'], true)
					&& $clubVersion && (int) ($data['revision'] ?? 0) === $clubVersion) {
				if ((int) $message['sender_club_id'] === (int) $offer['receiver_club_id']) {
					$sellerAt = (int) $message['created_at'];
					$sellerActor = (int) $message['sender_user_id'];
				} elseif ((int) $message['sender_club_id'] === (int) $offer['sender_club_id']) {
					$buyerAt = (int) $message['created_at'];
					// Submitting the counteroffer binds the selling club to this version.
					foreach ($revisions as $revision) {
						if ((int) $revision['revision_number'] === $clubVersion) {
							$sellerAt = (int) $revision['created_at'];
							$sellerActor = (int) $revision['created_by'];
							break;
						}
					}
				}
			}
			if ($playerAccepted && $playerVersion && in_array($key, ['player_accepted','player_accepted_user_transfer'], true)
					&& ((int) ($data['revision'] ?? 0) === $playerVersion
						|| (empty($data['revision']) && (int) $message['created_at'] === (int) ($offer['player_accepted_at'] ?? 0)))) {
				$playerAt = (int) $message['created_at'];
			}
			if ($key === 'admin_pending' && (int) ($data['club_revision'] ?? -1) === $clubVersion
					&& (int) ($data['player_revision'] ?? -1) === $playerVersion) {
				$signedAt = (int) $message['created_at'];
			}
		}

		return [
			'seller'=>$seller, 'buyer'=>$buyer, 'club_version'=>$clubVersion, 'player_version'=>$playerVersion,
			'seller_at'=>$sellerAt, 'seller_actor'=>$sellerActor, 'buyer_at'=>$buyerAt, 'player_at'=>$playerAt, 'signed_at'=>$signedAt,
			'club_accepted'=>$clubAccepted, 'player_required'=>TransferNegotiationService::offerRequiresPlayerContract($offer),
			'player_accepted'=>$playerAccepted,
		];
	}

	public static function snapshot(DbConnection $db, array $offer, array $seller, array $buyer, int $transferId, bool $isLoan, array $player) {
		$identity = static function (array $team) use ($db) {
			$user = (int) ($team['user_id'] ?? 0);
			$nickname = '';
			if ($user) {
				$result = $db->querySelect('nick', 'user', 'id = %d', $user, 1);
				$nickname = (string) ($result->fetch_assoc()['nick'] ?? '');
				$result->free();
			}
			return ['id'=>(int) $team['team_id'], 'name'=>(string) $team['team_name'],
				'bild'=>basename((string) ($team['team_picture'] ?? '')), 'user_id'=>$user, 'manager_name'=>$nickname];
		};
		$offerId = (int) $offer['id'];
		$result = self::confirmations($offer, TransferNegotiationService::revisions($db,$offerId),
			TransferNegotiationService::messages($db,$offerId), $identity($seller), $identity($buyer));
		if ($result['seller_actor'] && $result['seller_actor'] !== (int) $seller['user_id']) {
			throw new BusinessRuleException('Die Vereinsführung des abgebenden Vereins hat sich geändert. Die Freigabe muss erneuert werden.');
		}
		$result['transfer_id'] = $transferId;
		$result['executed_at'] = getNowAsTimestamp();
		if (!$result['signed_at'] && $result['club_version'] && (!$result['player_required'] || $result['player_version'])
				&& ($offer['current_phase'] ?? '') === TransferNegotiationService::PHASE_COMPLETE) {
			$result['signed_at'] = $result['executed_at'];
		}
		$result['is_loan'] = $isLoan;
		$result['exchange_names'] = $offer['__forum_exchange_lines'] ?? [];
		$result['club_terms'] = TransferNegotiationService::clubTerms($offer);
		if ($isLoan) {
			$result['farewell'] = ['Der Spieler sammelt beim aufnehmenden Verein Spielpraxis.'];
		} elseif ((int) ($player['player_marketvalue'] ?? 0) > 0
				&& (int) ($offer['offer_amount'] ?? 0) >= (int) $player['player_marketvalue']) {
			$result['farewell'] = ['Sportlich ein Verlust, aber die vereinbarte Ablöse gibt dem Verein Spielraum.',
				'Jetzt kommt es darauf an, wie der Verein die Lücke im Kader schließt.'];
		} else {
			$result['farewell'] = ['Der Abgang wird im Kader spürbar sein. Jetzt ist die sportliche Leitung gefragt.'];
		}
		return $result;
	}
}
