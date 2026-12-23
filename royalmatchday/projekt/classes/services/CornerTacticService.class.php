<?php
/******************************************************
 * Eckball-Präferenzen (Aufstellung → Simulation).
 ******************************************************/

class CornerTacticService {

	const ATTACK_STANDARD = 'standard_cross';
	const ATTACK_NEAR_POST = 'near_post';
	const ATTACK_SHORT = 'short_corner';

	const DEFEND_MAN = 'man_mark';
	const DEFEND_ZONAL = 'zonal';
	const DEFEND_MIXED = 'mixed';

	/**
	 * @return array<int,string>
	 */
	public static function getAttackKeys() {
		return array(self::ATTACK_STANDARD, self::ATTACK_NEAR_POST, self::ATTACK_SHORT);
	}

	/**
	 * @return array<int,string>
	 */
	public static function getDefendKeys() {
		return array(self::DEFEND_MAN, self::DEFEND_ZONAL, self::DEFEND_MIXED);
	}

	/**
	 * @param string $value
	 * @return string
	 */
	public static function normalizeAttack($value) {
		$value = trim((string) $value);
		if (in_array($value, self::getAttackKeys(), true)) {
			return $value;
		}
		return self::ATTACK_STANDARD;
	}

	/**
	 * @param string $value
	 * @return string
	 */
	public static function normalizeDefend($value) {
		$value = trim((string) $value);
		if (in_array($value, self::getDefendKeys(), true)) {
			return $value;
		}
		return self::DEFEND_MIXED;
	}

	/**
	 * Verschiebt Gewichte zwischen "gefährliche Ecke" und "geklärt" — ohne Toreintrag im Spielstand.
	 *
	 * @param array<string,int> $weights
	 * @return array<string,int>
	 */
	public static function adjustCornerTickerWeights(array $weights, SimulationTeam $attacking, SimulationTeam $defending) {
		$w = $weights;
		$atk = self::normalizeAttack(isset($attacking->cornerAttack) ? $attacking->cornerAttack : '');
		$def = self::normalizeDefend(isset($defending->cornerDefend) ? $defending->cornerDefend : '');

		if ($atk === self::ATTACK_NEAR_POST) {
			$w['Ecke'] = (isset($w['Ecke']) ? (int) $w['Ecke'] : 0) + 5;
			$w['Ecke_kein_Tor'] = (isset($w['Ecke_kein_Tor']) ? (int) $w['Ecke_kein_Tor'] : 0) - 3;
		} elseif ($atk === self::ATTACK_SHORT) {
			$w['Ecke'] = (isset($w['Ecke']) ? (int) $w['Ecke'] : 0) + 2;
			$w['Ecke_kein_Tor'] = (isset($w['Ecke_kein_Tor']) ? (int) $w['Ecke_kein_Tor'] : 0) - 1;
		}

		if ($def === self::DEFEND_MAN) {
			$w['Ecke'] = (isset($w['Ecke']) ? (int) $w['Ecke'] : 0) - 4;
			$w['Ecke_kein_Tor'] = (isset($w['Ecke_kein_Tor']) ? (int) $w['Ecke_kein_Tor'] : 0) + 5;
		} elseif ($def === self::DEFEND_ZONAL) {
			$w['Ecke'] = (isset($w['Ecke']) ? (int) $w['Ecke'] : 0) - 2;
			$w['Ecke_kein_Tor'] = (isset($w['Ecke_kein_Tor']) ? (int) $w['Ecke_kein_Tor'] : 0) + 3;
		} elseif ($def === self::DEFEND_MIXED) {
			$w['Ecke'] = (isset($w['Ecke']) ? (int) $w['Ecke'] : 0) - 1;
			$w['Ecke_kein_Tor'] = (isset($w['Ecke_kein_Tor']) ? (int) $w['Ecke_kein_Tor'] : 0) + 2;
		}

		foreach ($w as $k => $v) {
			$w[$k] = max(1, (int) $v);
		}
		return $w;
	}
}
