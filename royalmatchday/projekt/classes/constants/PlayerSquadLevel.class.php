<?php

final class PlayerSquadLevel {
	const PROFESSIONAL = 'professional';
	const RESERVE = 'reserve';
	const U19 = 'u19';
	const YOUTH = 'youth';
	const ACADEMY = 'academy';
	const NATIONAL_TEAM = 'national';
	const NATIONAL_U19 = 'national_u19';
	const FREE_AGENT = 'free_agent';

	public static function all() {
		return array(
			self::PROFESSIONAL, self::RESERVE, self::U19, self::YOUTH,
			self::ACADEMY, self::NATIONAL_TEAM, self::NATIONAL_U19, self::FREE_AGENT
		);
	}

	public static function normalize($level) {
		$level = strtolower(trim((string) $level));
		$aliases = array('pro' => self::PROFESSIONAL, 'senior' => self::PROFESSIONAL, 'first_team' => self::PROFESSIONAL);
		if (isset($aliases[$level])) $level = $aliases[$level];
		if (!in_array($level, self::all(), true)) {
			throw new InvalidArgumentException('Ungültige Kaderstufe: ' . $level);
		}
		return $level;
	}

	public static function isYouth($level) {
		return in_array((string) $level, array(self::U19, self::YOUTH, self::ACADEMY, self::NATIONAL_U19), true);
	}
}

?>
