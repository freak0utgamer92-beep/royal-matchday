<?php

final class SeasonPhase {
	const PRESEASON = 'preseason';
	const FIRST_HALF = 'first_half';
	const WINTER = 'winter';
	const SECOND_HALF = 'second_half';
	const POSTSEASON = 'postseason';
	const ANY = 'any';

	public static function all() {
		return array(self::PRESEASON, self::FIRST_HALF, self::WINTER, self::SECOND_HALF, self::POSTSEASON, self::ANY);
	}

	public static function assertValid($phase) {
		$phase = (string) $phase;
		if (!in_array($phase, self::all(), true)) {
			throw new InvalidArgumentException('Ungültige Saisonphase: ' . $phase);
		}
		return $phase;
	}
}

?>
