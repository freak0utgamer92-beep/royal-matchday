<?php

class MarketValuePresentationService {

	public static function round($value) {
		if (class_exists('YouthPlayersDataService')) {
			return YouthPlayersDataService::roundMarketValueForDisplay($value);
		}

		if (!is_numeric($value)) {
			$value = preg_replace('/[^0-9]/', '', (string) $value);
		}
		$value = max(0, (int) $value);
		if ($value < 1) {
			return 0;
		}
		$step = ($value >= 1000000) ? 100000 : 100;
		return (int) (round($value / $step) * $step);
	}

	public static function format($value, $currency = null, $thousandsSeparator = '.') {
		if ($currency === null) {
			$currency = getConfig('game_currency', '€');
		}
		$amount = self::round($value);
		$formatted = number_format($amount, 0, ',', (string) $thousandsSeparator);
		$currency = trim((string) $currency);
		return $currency !== '' ? $formatted . ' ' . $currency : $formatted;
	}
}

?>
