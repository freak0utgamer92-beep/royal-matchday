<?php

/**
 * Transfer aggregate and its shared lifecycle.
 *
 * Persistence, messages and UI stay in application services. This object owns
 * the terminology, completion invariants and normalized event contract.
 */
final class TransferDomain extends DomainEntity {
	const NEED = TransferStatus::NEED;
	const CANDIDATE = TransferStatus::CANDIDATE;
	const REVIEW = TransferStatus::REVIEW;
	const OFFER = TransferStatus::OFFER;
	const NEGOTIATION = TransferStatus::NEGOTIATION;
	const ACCEPTED = TransferStatus::ACCEPTED;
	const VERIFICATION = TransferStatus::VERIFICATION;
	const CONTRACT = TransferStatus::CONTRACT;
	const PAYMENT = TransferStatus::PAYMENT;
	const SQUAD_CHANGE = TransferStatus::SQUAD_CHANGE;
	const HISTORY = TransferStatus::HISTORY;
	const COMPLETED = TransferStatus::COMPLETED;
	const CANCELLED = TransferStatus::CANCELLED;

	public static function states() {
		return TransferStatus::all();
	}

	public static function assertState($state) {
		return TransferStatus::assertValid($state);
	}

	public static function assertTransition($from, $to) {
		$from = self::assertState($from);
		$to = self::assertState($to);
		if ($from === $to) {
			return true;
		}
		if (TransferStatus::isFinal($from)) {
			throw new DomainException('Ein abgeschlossener Transferprozess darf nicht erneut geöffnet werden.');
		}
		if ($to === self::CANCELLED || $to === self::COMPLETED) {
			return true;
		}
		// Analyse-, KI- und TransferRoom-Läufe dürfen einen offenen Vorgang erneut
		// bewerten. Nur die fachlichen Endzustände sind unumkehrbar.
		return true;
	}

	public static function completedFromPayload(array $payload) {
		$payload = self::normalizeCompletedPayload($payload);
		$transferId = self::positiveId($payload['transfer_id'], 'Transfer');
		$playerId = self::positiveId($payload['player_id'], 'Transfer player');
		$buyerClubId = self::positiveId($payload['buyer_club_id'], 'Buyer club');
		$sellerClubId = max(0, (int) $payload['seller_club_id']);
		if ($sellerClubId > 0 && $sellerClubId === $buyerClubId) {
			throw new DomainException('Buyer and seller club must be different.');
		}

		$player = PlayerDomain::fromState(array(
			'player_id' => $playerId,
			'club_id' => $sellerClubId,
			'active' => true
		));
		$player->assertTransferableFrom($sellerClubId);
		$buyer = ClubDomain::fromState(array('club_id' => $buyerClubId, 'active' => true));
		$buyer->assertCanBuy($payload['amount']);
		$squad = SquadDomain::forClub($buyerClubId);
		$squad->assertCanRegister($playerId);
		$finance = FinanceTransactionDomain::booking(
			'transfer:' . $transferId,
			$payload['amount'],
			$buyerClubId,
			$sellerClubId,
			FinanceTransactionType::TRANSFER
		);
		$payload['finance_reference'] = $finance->toArray()['reference'];
		$payload['state'] = self::COMPLETED;
		return new self($transferId, $payload);
	}

	public function toPayload() {
		$payload = $this->toArray();
		unset($payload['id']);
		return $payload;
	}

	private static function normalizeCompletedPayload(array $payload) {
		$integerKeys = array(
			'transfer_id', 'player_id', 'seller_user_id', 'seller_club_id',
			'buyer_user_id', 'buyer_club_id', 'amount', 'source_id', 'offer_id',
			'loan_fee', 'loan_buy_option_price', 'loan_buy_obligation_price',
			'loan_seasons', 'loan_salary_share_pct', 'loan_min_play_pct',
			'contract_release_clause', 'resale_bonus_pct', 'performance_target',
			'performance_bonus_amount', 'installment_seasons'
		);
		foreach ($integerKeys as $key) {
			$payload[$key] = isset($payload[$key]) ? (int) $payload[$key] : 0;
			if ($payload[$key] < 0) {
				throw new InvalidArgumentException('Transfer value must not be negative: ' . $key);
			}
		}
		$booleanDefaults = array(
			'is_loan' => false,
			'publish_news' => true,
			'publish_external_forum' => true,
			'award_users' => true,
			'mark_social_accepted' => false,
			'publish_social_post' => true,
			'run_ai_review' => true,
			'run_fan_forum' => true,
			'run_veteran_join' => true,
			'run_reputation' => true,
			'run_manager_mission' => true
		);
		foreach ($booleanDefaults as $key => $default) {
			$payload[$key] = array_key_exists($key, $payload) ? !empty($payload[$key]) : $default;
		}
		foreach (array('source', 'player_name', 'seller_team_name', 'buyer_team_name', 'performance_metric') as $key) {
			$payload[$key] = trim((string) ($payload[$key] ?? ''));
		}
		$payload['source'] = substr($payload['source'] !== '' ? $payload['source'] : 'unknown', 0, 40);
		$payload['loan_buy_obligation'] = !empty($payload['loan_buy_obligation']) ? '1' : '0';
		$payload['exchange_player_names'] = isset($payload['exchange_player_names']) && is_array($payload['exchange_player_names'])
			? array_values($payload['exchange_player_names']) : array();
		if ($payload['installment_seasons'] < 1) {
			$payload['installment_seasons'] = 1;
		}
		return $payload;
	}
}

?>
