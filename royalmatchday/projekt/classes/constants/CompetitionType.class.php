<?php

/**
 * Central competition identifiers used by newer code paths.
 *
 * Legacy modules still contain older string literals such as "wc" or "ec".
 * New work should use these constants so tournament type checks stay
 * searchable and typo-safe.
 */
final class CompetitionType {
	const WORLD_CUP = 'wc';
	const EUROPEAN_CHAMPIONSHIP = 'ec';
	const U19_WORLD_CUP = 'u19_wc';
	const U19_EUROPEAN_CHAMPIONSHIP = 'u19_ec';
	const LEAGUE = 'league';
	const NATIONAL_CUP = 'national_cup';
	const INTERNATIONAL = 'international';
	const FRIENDLY = 'friendly';

	public static function nationalTournamentTypes() {
		return array(
			self::WORLD_CUP,
			self::EUROPEAN_CHAMPIONSHIP,
			self::U19_WORLD_CUP,
			self::U19_EUROPEAN_CHAMPIONSHIP,
		);
	}

	public static function isNationalTournament($type) {
		return in_array((string) $type, self::nationalTournamentTypes(), true);
	}

	public static function isNationalTeam($type) {
		return self::isNationalTournament($type);
	}

	public static function isU19($type) {
		return in_array((string) $type, array(self::U19_WORLD_CUP, self::U19_EUROPEAN_CHAMPIONSHIP), true);
	}
}

?>
