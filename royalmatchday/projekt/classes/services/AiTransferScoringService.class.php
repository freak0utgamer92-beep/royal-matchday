<?php
/**
 * Interner transfer_score für KI-Bewertung (Phase 1).
 */
class AiTransferScoringService {

	/**
	 * @param array<string,mixed> $playerRow DB/spieler or PlayersDataService shape
	 * @param array<string,mixed> $profile ai_club_profiles row
	 */
	public static function computeTransferScore(array $playerRow, array $profile = array(), array $need = array()) {
		$strength = (int) ($playerRow['strength'] ?? $playerRow['w_staerke'] ?? 50);
		$age = (int) ($playerRow['age'] ?? 25);
		$mv = (int) ($playerRow['marketvalue'] ?? $playerRow['marktwert'] ?? 0);
		$form = (int) ($playerRow['player_grade'] ?? $playerRow['note_last_match'] ?? 0);
		$fresh = (int) ($playerRow['freshness'] ?? $playerRow['w_frische'] ?? 50);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		$potential = max($strength, (int) ($playerRow['potenzial'] ?? $strength));
		$development = (int) ($playerRow['development_rate'] ?? 100);

		$score = (int) round(0.38 * $strength + 0.12 * min(100, $fresh));
		$needGroup = strtoupper((string) ($need['group'] ?? $need['position_group'] ?? ''));
		if ($needGroup !== '' && class_exists('AiTransferSquadAnalysisService')) {
			$mainGroup = AiTransferSquadAnalysisService::positionGroupForMain((string) ($playerRow['position_main'] ?? ''));
			$secondGroup = AiTransferSquadAnalysisService::positionGroupForMain((string) ($playerRow['position_second'] ?? ''));
			$thirdGroup = AiTransferSquadAnalysisService::positionGroupForMain((string) ($playerRow['position_third'] ?? ''));
			if ($mainGroup === $needGroup) {
				$score += 25;
			} elseif ($secondGroup === $needGroup) {
				$score += 16;
			} elseif ($thirdGroup === $needGroup) {
				$score += 10;
			} else {
				// Kein Transfer nur wegen eines guten Gesamtwerts auf der falschen Position.
				$score -= 35;
			}
		}
		$context = isset($need['context']) && is_array($need['context']) ? $need['context'] : array();
		$unitStrength = (float) ($context['average_strength'] ?? 0);
		if ($unitStrength > 0) {
			$upgrade = $strength - $unitStrength;
			$score += max(-10, min(14, (int) round($upgrade * 1.5)));
		}
		$needType = (string) ($need['need_type'] ?? '');
		if ($needType === 'succession' && $age <= 25) {
			$score += 8;
		} elseif (($needType === 'rotation' || $needType === 'injury') && $fresh >= 75) {
			$score += 6;
		}
		if ($age <= 21) {
			$score += ($philosophy === 'talent') ? 18 : 8;
		} elseif ($age >= 32) {
			$score += ($philosophy === 'veteran' || $philosophy === 'stars') ? 10 : -8;
		}
		if ($mv > 0) {
			$score += (int) round(min(15, log10(max(1, $mv)) * 2));
		}
		if ($form > 0 && $form <= 6) {
			$score += (int) round((6 - $form) * 3);
		}
		if ($philosophy === 'stars' && $strength >= 80) {
			$score += 10;
		}
		if ($philosophy === 'budget' && $mv > 5000000) {
			$score -= 12;
		}
		$personality = (string) ($profile['personality'] ?? 'default');
		if ($personality === 'talent_scout' && $age <= 23) {
			$score += 8;
		}
		if ($personality === 'star_hunter' && $strength >= 78) {
			$score += 10;
		}
		if ($personality === 'frugal' && $mv > 3000000) {
			$score -= 6;
		}
		if ($personality === 'panic_buyer' && $strength >= 70) {
			// Panikkäufer werden nur bei einem echten dringenden Bedarf aggressiver.
			$score += ((int) ($need['priority_score'] ?? 0) >= 75) ? 5 : 0;
		}
		if ($age <= 23) {
			$gap = max(0, $potential - $strength);
			$readiness = max(.2, min(1.0, ($strength - 42) / 32));
			$score += (int) round(min(14, $gap * .55 * $readiness));
			if ($development > 120) $score += 4;
			elseif ($development < 80) $score -= 3;
		}
		return max(0, min(100, $score));
	}

	public static function marketValueBidAmount($marketValue, $pct) {
		$mv = max(0, (int) $marketValue);
		$pct = max(50, min(200, (int) $pct));
		if ($mv < 1) {
			return max(1000, (int) round(50000 * ($pct / 100)));
		}
		return max(1000, (int) round($mv * ($pct / 100)));
	}
}
