<?php

/**
 * Controls which professional player details are visible at a given scouting
 * progress. Raw values remain available to the simulation and matching logic;
 * only presentation values are masked here.
 */
class ScoutingVisibilityService {
	public static function decorate(array $player, $progress) {
		$progress = max(0, min(100, (int) $progress));
		$strength = max(1, min(100, (float) ($player['strength'] ?? 1)));
		$potential = max(1, min(100, (float) (($player['potential'] ?? 0) ?: $strength)));
		$marketValue = max(0, (int) ($player['market_value_raw'] ?? 0));
		$transferFee = max(0, (int) ($player['transfer_fee_raw'] ?? 0));

		$player['knowledge_level'] = self::level($progress);
		$player['knowledge_label'] = self::label($progress);
		$player['strength_display'] = self::ratingDisplay($strength, $progress, false);
		$player['potential_display'] = self::ratingDisplay($potential, $progress, true);
		$player['market_value_display'] = self::moneyDisplay($marketValue, $progress);
		$player['transfer_fee_display'] = $progress >= 75
			? self::moneyDisplay($transferFee, $progress)
			: 'Noch unbekannt';
		$player['details_visible'] = $progress >= 75;
		$player['exact_details_visible'] = $progress >= 100;

		return $player;
	}

	public static function ratingDisplay($value, $progress, $potential = false) {
		$value = max(1, min(100, (float) $value));
		$progress = max(0, min(100, (int) $progress));
		if ($progress < 25) {
			return '?';
		}
		if ($progress >= 100 || (!$potential && $progress >= 75)) {
			return PlayerRatingService::format($value);
		}
		$spread = $progress < 50 ? 8 : ($progress < 75 ? 4 : 2);
		return PlayerRatingService::format(max(1, $value - $spread)) . '–' . PlayerRatingService::format(min(100, $value + $spread));
	}

	public static function moneyDisplay($value, $progress) {
		$value = max(0, (int) $value);
		$progress = max(0, min(100, (int) $progress));
		if ($progress < 25 || $value < 1) {
			return $progress < 25 ? 'Noch unbekannt' : self::formatMoney($value);
		}
		if ($progress >= 75) {
			return self::formatMoney($value);
		}
		$spread = $progress < 50 ? 30 : 15;
		$min = (int) floor($value * (100 - $spread) / 100);
		$max = (int) ceil($value * (100 + $spread) / 100);
		return self::formatMoney($min) . ' – ' . self::formatMoney($max);
	}

	private static function level($progress) {
		if ($progress >= 100) return 'complete';
		if ($progress >= 75) return 'advanced';
		if ($progress >= 50) return 'profile';
		if ($progress >= 25) return 'estimate';
		return 'discovered';
	}

	private static function label($progress) {
		if ($progress >= 100) return 'Vollständig gescoutet';
		if ($progress >= 75) return 'Detaillierter Bericht';
		if ($progress >= 50) return 'Leistungsprofil';
		if ($progress >= 25) return 'Erste Einschätzung';
		return 'Neu entdeckt';
	}

	private static function formatMoney($value) {
		return MarketValuePresentationService::format($value, getConfig('game_currency'));
	}
}

?>
