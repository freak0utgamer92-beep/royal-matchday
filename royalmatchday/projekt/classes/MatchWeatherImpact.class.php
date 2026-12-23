<?php
/******************************************************
 * Wendet Wetter auf Simulations-Wahrscheinlichkeiten an (gedeckelt).
 * Stärke über Admin-Settings skalierbar (sim_weather_*_effect_pct).
 ******************************************************/

class MatchWeatherImpact {

	private static function _cfgPct($key, $default = 100) {
		global $conf;
		if (!isset($conf[$key])) {
			return max(0, min(200, (int) $default));
		}
		return max(0, min(200, (int) $conf[$key]));
	}

	/**
	 * @return float 0–4 (200% * 200%)
	 */
	private static function _factorGlobalAnd($categoryKey) {
		return (self::_cfgPct('sim_weather_impact_global_pct', 100) / 100.0)
			* (self::_cfgPct($categoryKey, 100) / 100.0);
	}

	/** Zusätzliche Fehlpass-Wahrscheinlichkeit (Prozentpunkte auf Erfolgsseite abziehen) */
	public static function adjustPass(array &$pFailed, SimulationMatch $match) {
		if (!MatchWeatherService::isEnabled()) {
			return;
		}
		$before = $pFailed;
		$comp = self::_passFailComponents($match);
		$fPass = self::_factorGlobalAnd('sim_weather_pass_effect_pct');
		$fWind = (self::_cfgPct('sim_weather_impact_global_pct', 100) / 100.0)
			* (self::_cfgPct('sim_weather_pass_effect_pct', 100) / 100.0)
			* (self::_cfgPct('sim_weather_wind_effect_pct', 100) / 100.0);
		$bonus = (int) round($comp['surface'] * $fPass + $comp['wind'] * $fWind);
		$bonus = max(0, min(20, $bonus));
		if ($bonus < 1) {
			return;
		}
		$pFailed[FALSE] = max(5, min(95, $pFailed[FALSE] - $bonus));
		$pFailed[TRUE] = 100 - $pFailed[FALSE];
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::probabilityAdjustment($match, 'weather', 'pass_probability', $before, $pFailed,
				'Untergrund und Wind haben die Passwahrscheinlichkeit angepasst.');
		}
	}

	public static function adjustShootGoal(array &$pGoal, SimulationMatch $match, SimulationPlayer $shooter) {
		if (!MatchWeatherService::isEnabled()) {
			return;
		}
		$before = $pGoal;
		$typePen = 0;
		switch ($match->weatherType) {
			case MatchWeatherService::TYPE_RAIN:
				// Weather affects the quality of a finish proportionally.  A fixed
				// percentage-point deduction flattened a 30% chance and a 1% punt
				// to almost the same value in heavy rain.
				$typePen = 8;
				if ($shooter->position !== PLAYER_POSITION_STRIKER) {
					$typePen += 6; // distance attempts suffer notably in rain
				}
				break;
			case MatchWeatherService::TYPE_SNOW:
				$typePen = 12*(1-$match->campusFrostProtection);
				break;
			case MatchWeatherService::TYPE_CLOUDY:
				$typePen = 2;
				break;
			default:
				$typePen = 0;
		}
		$windPen = ((int) $match->weatherWindKmh >= 25) ? 4 : 0;

		$fShoot = self::_factorGlobalAnd('sim_weather_shoot_effect_pct');
		$fWind = (self::_cfgPct('sim_weather_impact_global_pct', 100) / 100.0)
			* (self::_cfgPct('sim_weather_shoot_effect_pct', 100) / 100.0)
			* (self::_cfgPct('sim_weather_wind_effect_pct', 100) / 100.0);

		$pen = (int) round($typePen * $fShoot + $windPen * $fWind);
		$pen = max(0, min(30, $pen));
		if ($pen < 1) {
			return;
		}
		$pGoal[TRUE] = max(1, min(95, (int) round($pGoal[TRUE] * (100 - $pen) / 100)));
		// Keeper handling errors are more frequent in rain, but must not turn
		// an otherwise hopeless attempt into a realistic scoring chance.
		if ($match->weatherType === MatchWeatherService::TYPE_RAIN) {
			$handlingBonus = (int) min(2, floor($before[TRUE] * 0.04));
			$pGoal[TRUE] = max(1, min(95, $pGoal[TRUE] + $handlingBonus));
		}
		$pGoal[FALSE] = 100 - $pGoal[TRUE];
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::probabilityAdjustment($match, 'weather', 'shot_probability', $before, $pGoal,
				'Wettertyp und Wind haben die Abschlusswahrscheinlichkeit angepasst.');
		}
	}

	public static function adjustDribbleTackle(array &$pWin, SimulationMatch $match) {
		if (!MatchWeatherService::isEnabled()) {
			return;
		}
		$before = $pWin;
		$f = self::_factorGlobalAnd('sim_weather_dribble_effect_pct');
		if ($f < 0.001) {
			return;
		}
		if ($match->weatherType === MatchWeatherService::TYPE_RAIN) {
			$adj = (int) max(1, round(5 * $f));
			$pWin[TRUE] = max(1, min(99, $pWin[TRUE] - $adj));
			$pWin[FALSE] = 100 - $pWin[TRUE];
		} elseif ($match->weatherType === MatchWeatherService::TYPE_SNOW) {
			$chaosAmp = max(1, (int) round(10 * $f));
			$chaos = SimulationHelper::getMagicNumber(-$chaosAmp, $chaosAmp);
			$pull = (int) max(1, round(6 * $f));
			$pWin[TRUE] = max(1, min(99, $pWin[TRUE] + $chaos - $pull));
			$pWin[FALSE] = 100 - $pWin[TRUE];
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::probabilityAdjustment($match, 'weather', 'duel_probability', $before, $pWin,
				'Wetter hat Dribbling und Zweikampf beeinflusst.');
		}
	}

	public static function adjustInjuryRisk(array &$pInjured, SimulationMatch $match) {
		if (!MatchWeatherService::isEnabled()) {
			return;
		}
		$before = $pInjured;
		$fInj = self::_factorGlobalAnd('sim_weather_injury_effect_pct');
		if ($fInj < 0.001) {
			return;
		}
		$add = 0.0;
		$t = (int) $match->weatherTempC;
		if ($t >= 30 || $t <= 2) {
			$add += 0.05*($t<=2 ? 1-$match->campusFrostProtection : 1);
		}
		if ($match->weatherType === MatchWeatherService::TYPE_SNOW) {
			$add += 0.04*(1-$match->campusFrostProtection);
		}
		if ($add < 0.001) {
			return;
		}
		$mult = 1.0 + $add * $fInj;
		$pInjured[TRUE] = (int) max(1, min(99, round($pInjured[TRUE] * $mult)));
		$pInjured[FALSE] = 100 - $pInjured[TRUE];
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::probabilityAdjustment($match, 'weather', 'injury_probability', $before, $pInjured,
				'Temperatur und Wettertyp haben das Verletzungsrisiko angepasst.');
		}
	}

	public static function applyMinuteFatigue(SimulationMatch $match) {
		if (!MatchWeatherService::isEnabled()) {
			return;
		}
		$t = (int) $match->weatherTempC;
		if ($t < 28) {
			return;
		}
		if ($match->minute % 17 !== 0) {
			return;
		}
		$fHeat = self::_factorGlobalAnd('sim_weather_heat_fatigue_pct');
		if ($fHeat < 0.001) {
			return;
		}
		$chance = (int) max(0, min(100, round(28 * $fHeat)));
		if ($chance < 1) {
			return;
		}

		$fatigued = 0;
		foreach ($match->homeTeam->positionsAndPlayers as $players) {
			foreach ($players as $player) {
				if ($player->position === PLAYER_POSITION_GOALY) {
					continue;
				}
				if (SimulationHelper::getMagicNumber(1, 100) <= $chance) {
					$player->strengthFreshness = max(1, (int) $player->strengthFreshness - 1);
					$player->markStrengthDirty();
					$fatigued++;
				}
			}
		}
		foreach ($match->guestTeam->positionsAndPlayers as $players) {
			foreach ($players as $player) {
				if ($player->position === PLAYER_POSITION_GOALY) {
					continue;
				}
				if (SimulationHelper::getMagicNumber(1, 100) <= $chance) {
					$player->strengthFreshness = max(1, (int) $player->strengthFreshness - 1);
					$player->markStrengthDirty();
					$fatigued++;
				}
			}
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'weather', 'heat_fatigue', $fatigued > 0 ? 'triggered' : 'suppressed',
				'heat_fatigue_roll', $fatigued > 0 ? 'freshness_reduced' : 'no_player_affected',
				$fatigued > 0 ? 'Hitze hat Frischewerte reduziert.' : 'Hitzepruefung lief, aber kein Spieler verlor Frische.',
				array('affected_players' => $fatigued, 'chance_pct' => $chance, 'temperature_c' => $t));
		}
	}

	/**
	 * @return array{surface:int,wind:int}
	 */
	private static function _passFailComponents(SimulationMatch $match) {
		$w = (int) $match->weatherWindKmh;
		$windPenalty = (int) min(5, max(0, round(($w - 15) / 6)));

		switch ($match->weatherType) {
			case MatchWeatherService::TYPE_CLOUDY:
				$base = 3;
				break;
			case MatchWeatherService::TYPE_RAIN:
				$base = 12;
				break;
			case MatchWeatherService::TYPE_SNOW:
				$base = 16;
				break;
			default:
				$base = 0;
		}
		$surface = $base;
		$holder = $match->getPlayerWithBall();
		if ($holder && $holder->team && $holder->team->longPasses) {
			$surface += ($match->weatherType === MatchWeatherService::TYPE_RAIN) ? 4 : (($match->weatherType === MatchWeatherService::TYPE_SNOW) ? 6 : 2);
		}
		return array(
			'surface' => max(0, min(20, (int)round($surface*($match->weatherType===MatchWeatherService::TYPE_SNOW ? 1-$match->campusFrostProtection : 1)))),
			'wind' => max(0, min(5, $windPenalty)),
		);
	}
}
