<?php

/**
 * Central editorial scoring and classification for Media Center 3.0.
 *
 * This service only evaluates known game data. It never upgrades a simulated
 * rumor to contact, offer, negotiation or completion without a real trigger.
 */
class MediaEditorialDecisionService {
	const STATUS_SPECULATION = 0;
	const STATUS_OBSERVATION = 1;
	const STATUS_MEDIA_INTEREST = 2;
	const STATUS_CONTACT = 3;
	const STATUS_OFFER = 4;
	const STATUS_NEGOTIATION = 5;
	const STATUS_AGREEMENT = 6;
	const STATUS_COMPLETED = 7;

	public static function transferStoryKey($playerId, $targetClubId) {
		return 'transfer-' . max(0, (int) $playerId) . '-' . max(0, (int) $targetClubId);
	}

	public static function phaseForAction($action) {
		$action = strtolower(trim((string) $action));
		if (in_array($action, array('transfer_completed', 'completed', 'chain_sale_completed'), true)) return self::STATUS_COMPLETED;
		if (in_array($action, array('accepted', 'agreement'), true)) return self::STATUS_AGREEMENT;
		if (in_array($action, array('counter', 'negotiation'), true)) return self::STATUS_NEGOTIATION;
		if (in_array($action, array('direct_offer', 'direct_loan_offer', 'transfer_list_bid', 'transfer_list_loan', 'offer'), true)) return self::STATUS_OFFER;
		if ($action === 'contact') return self::STATUS_CONTACT;
		if (in_array($action, array('chain_started', 'chain_replacement', 'interest'), true)) return self::STATUS_MEDIA_INTEREST;
		if (in_array($action, array('list_for_sale', 'observation'), true)) return self::STATUS_OBSERVATION;
		return self::STATUS_SPECULATION;
	}

	public static function sourceStatusForPhase($phase) {
		$phase = (int) $phase;
		if ($phase >= self::STATUS_COMPLETED) return 'official';
		if ($phase >= self::STATUS_OFFER) return 'verified_event';
		if ($phase >= self::STATUS_CONTACT) return 'reported_contact';
		if ($phase >= self::STATUS_OBSERVATION) return 'editorial_assessment';
		return 'media_speculation';
	}

	public static function calculateTransferFit(array $context) {
		$score = 18;
		$playerStrength = max(0, (int) ($context['player_strength'] ?? 0));
		$targetStrength = max(0, (int) ($context['target_strength'] ?? 0));
		$positionBest = max(0, (int) ($context['target_position_best'] ?? 0));
		$marketValue = max(0, (int) ($context['marketvalue'] ?? 0));
		$budget = max(0, (int) ($context['target_budget'] ?? 0));
		$contractMatches = max(0, (int) ($context['contract_matches'] ?? 0));
		$age = max(0, (int) ($context['age'] ?? 0));

		if ($playerStrength > 0 && $targetStrength > 0) {
			$gap = abs($playerStrength - $targetStrength);
			$score += $gap <= 4 ? 18 : ($gap <= 9 ? 11 : ($gap <= 14 ? 4 : -10));
		}
		if ($playerStrength > 0 && $positionBest > 0) {
			if ($playerStrength >= $positionBest + 2) $score += 18;
			elseif ($playerStrength >= $positionBest - 4) $score += 11;
			else $score -= 8;
		}
		if ($budget > 0 && $marketValue > 0) {
			if ($budget >= $marketValue * 2) $score += 16;
			elseif ($budget >= $marketValue) $score += 10;
			elseif ($budget >= $marketValue * 0.6) $score += 2;
			else $score -= 18;
		}
		if ($contractMatches > 0 && $contractMatches <= 20) $score += 7;
		elseif ($contractMatches >= 70) $score -= 7;
		if ($age >= 18 && $age <= 23) $score += 7;
		elseif ($age >= 31) $score -= 3;
		if (!empty($context['position_need'])) $score += 12;
		if (!empty($context['same_club'])) $score = 0;

		return max(0, min(100, $score));
	}

	public static function probability(array $context, $phase, $fitScore) {
		$phase = (int) $phase;
		$probability = 8 + (int) round(max(0, min(100, (int) $fitScore)) * 0.45);
		if ($phase >= self::STATUS_OBSERVATION) $probability += 8;
		if ($phase >= self::STATUS_MEDIA_INTEREST) $probability += 8;
		if ($phase >= self::STATUS_CONTACT) $probability += 10;
		if ($phase >= self::STATUS_OFFER) $probability += 17;
		if ($phase >= self::STATUS_NEGOTIATION) $probability += 10;
		if ($phase >= self::STATUS_AGREEMENT) $probability = max($probability, 92);
		if ($phase >= self::STATUS_COMPLETED) return 100;
		if (!empty($context['seller_blocks'])) $probability -= 25;
		if (!empty($context['is_loan'])) $probability -= 3;
		return max(5, min(96, $probability));
	}

	public static function newsScore(array $context, $phase, $fitScore) {
		$score = 10 + (int) round(max(0, min(100, (int) $fitScore)) * 0.25);
		$marketValue = max(0, (int) ($context['marketvalue'] ?? 0));
		$amount = max(0, (int) ($context['amount'] ?? 0));
		$strength = max(0, (int) ($context['player_strength'] ?? 0));
		$age = max(0, (int) ($context['age'] ?? 0));
		if ($marketValue >= 50000000) $score += 18;
		elseif ($marketValue >= 20000000) $score += 12;
		elseif ($marketValue >= 5000000) $score += 6;
		if ($strength >= 85) $score += 18;
		elseif ($strength >= 78) $score += 12;
		elseif ($strength >= 70) $score += 5;
		if ($age > 0 && $age <= 21) $score += 6;
		if ($amount > 0 && $marketValue > 0 && $amount >= $marketValue * 1.5) $score += 8;
		if (!empty($context['same_league'])) $score += 4;
		if (!empty($context['is_record'])) $score += 18;
		$score += min(22, max(0, (int) $phase) * 3);
		return max(0, min(100, $score));
	}

	public static function storyDepth($newsScore) {
		$score = max(0, min(100, (int) $newsScore));
		if ($score >= 80) return 'feature';
		if ($score >= 60) return 'top';
		if ($score >= 30) return 'standard';
		return 'flash';
	}

	public static function readMinutesForText(array $copy): int {
		$text = strip_tags(implode(' ', [$copy['title'] ?? '', $copy['subtitle'] ?? '', $copy['body'] ?? '']));
		preg_match_all('/[\p{L}\p{N}]+(?:[-’\x27][\p{L}\p{N}]+)*/u', $text, $words);
		return max(1, (int)ceil(count($words[0]) / 220));
	}

	public static function readMinutesForDepth($depth) {
		if ($depth === 'feature') return 5;
		if ($depth === 'top') return 4;
		if ($depth === 'standard') return 3;
		return 1;
	}
}

?>
