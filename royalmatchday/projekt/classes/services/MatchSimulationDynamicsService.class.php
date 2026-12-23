<?php

/**
 * Dynamic modifiers for match simulation:
 * - Match phases (early/mid/late)
 * - 9-zone progression helpers
 * - Upset bonus for underdogs
 */
class MatchSimulationDynamicsService {

	public static function initializeMatchContext(WebSoccer $websoccer, SimulationMatch $match) {
		if ($match->upsetBonusHome > 0 || $match->upsetBonusGuest > 0) {
			return;
		}

		$home = (int) $match->homeTeam->computeTotalStrength($websoccer, $match);
		$guest = (int) $match->guestTeam->computeTotalStrength($websoccer, $match);
		$diff = abs($home - $guest);
		if ($diff < 1) {
			return;
		}

		$underdogBonus = min(12, max(5, (int) round($diff / 40)));
		if ($home < $guest) {
			$match->upsetBonusHome = $underdogBonus;
		} else {
			$match->upsetBonusGuest = $underdogBonus;
		}
	}

	public static function updatePhase(SimulationMatch $match) {
		$m = (int) $match->minute;
		if ($m <= 20) {
			$match->phase = 'early';
		} elseif ($m <= 70) {
			$match->phase = 'mid';
		} else {
			$match->phase = 'late';
		}
	}

	public static function getTeamActionBonus(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$bonus = 0;

		// dynamic phase profile
		if ($match->phase === 'early') {
			$bonus += 1;
		} elseif ($match->phase === 'late') {
			$bonus += 3;
		}

		// trailing teams take more risk in late phase
		$goalDiff = $team->getGoals() - $opponent->getGoals();
		$trailingBonus = 0;
		if ($goalDiff < 0) {
			$trailingBonus += 4;
			if ($match->phase === 'late') {
				$trailingBonus += min(16, 6 + abs($goalDiff) * 3);
			}
		}
		if ($trailingBonus > 0 && self::isProtectivePlan($team)) {
			// A defensive/counter setup may still come back, but it should not
			// receive the full "must score" engine boost of an attacking setup.
			$trailingBonus = max(1, (int) ceil($trailingBonus * 0.45));
		}
		$bonus += $trailingBonus;

		// Pressing contributes to chaotic chance creation.
		$press = (int) $team->pressDef + (int) $team->pressMid + (int) $team->pressAtt;
		$bonus += max(0, (int) round(($press - 3) * 1.2));

		// morale contributes to risk-taking confidence.
		$bonus += (int) round(max(0, (int) $team->morale - 50) / 25);

		// upset bonus for underdog team.
		if ((int) $team->id === (int) $match->homeTeam->id) {
			$bonus += (int) $match->upsetBonusHome;
		} else {
			$bonus += (int) $match->upsetBonusGuest;
		}

		// knockout pressure and "must score" situations in late phase.
		if ($match->phase === 'late' && ($match->type === 'Pokalspiel' || $match->penaltyShootingEnabled)) {
			if ($goalDiff < 0) {
				$bonus += 6;
			} elseif ($goalDiff === 0) {
				$bonus += 3;
			}
		}

		// Team momentum (small bounded effect).
		if (isset($team->momentum)) {
			$bonus += (int) max(-5, min(5, (int) $team->momentum));
		}

		return max(-12, min(22, $bonus));
	}

	/**
	 * Returns a small, symmetrical modifier for a clear average- XI strength
	 * difference. This is deliberately not an automatic-win rule: it starts only
	 * above four points and remains capped, so tactics, form and upsets still
	 * matter. It prevents 76-vs-56 squads from repeatedly creating the same
	 * number of credible attacks as if both elevens were equal.
	 */
	public static function effectiveQualityGap(float $gap): float {
		$magnitude=abs($gap);
		$uncompressed=12.0;
		$tail=6.0;
		if ($magnitude<=$uncompressed) return $gap;
		// Compress large contrasts inside probability formulas while keeping the underlying ratings.
		return ($gap<0?-1:1)*($uncompressed+$tail*log1p(($magnitude-$uncompressed)/$tail));
	}

	public static function getStrengthGapAttackModifier(WebSoccer $websoccer, SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$teamAverage = self::_averageOnPitchStrength($websoccer, $match, $team);
		$opponentAverage = self::_averageOnPitchStrength($websoccer, $match, $opponent);
		$gap = $teamAverage - $opponentAverage;
		if (abs($gap) <= 4) {
			return 0;
		}
		$scale = max(0, min(150, (int) getConfig('sim_strength_gap_attack_scale_pct', 75))) / 100;
		if ($scale <= 0) {
			return 0;
		}
		$modifier = (int) round((abs(self::effectiveQualityGap($gap)) - 4) * 0.55 * $scale);
		$modifier = max(1, min(16, $modifier));
		return $gap > 0 ? $modifier : -$modifier;
	}

	private static function _averageOnPitchStrength(WebSoccer $websoccer, SimulationMatch $match, SimulationTeam $team) {
		$total = 0;
		$count = 0;
		foreach ((array) $team->positionsAndPlayers as $players) {
			foreach ((array) $players as $player) {
				if ($player instanceof SimulationPlayer) {
					$total += $player->getTotalStrength($websoccer, $match);
					$count++;
				}
			}
		}
		return $count > 0 ? $total / $count : 0;
	}

	private static function isProtectivePlan(SimulationTeam $team) {
		// Counter is a transition style, not an automatic low-block switch.
		// Only a genuinely low offensive setting should suppress late chase pressure.
		return isset($team->offensive) && (int) $team->offensive < 40;
	}

	public static function onSuccessfulPass(SimulationMatch $match, SimulationPlayer $player, $targetPosition, $targetPlayer = null) {
		$current = self::normalizeZone($match->zone);
		$rows = array('D' => 0, 'M' => 1, 'A' => 2);
		$cols = array('L' => 0, 'M' => 1, 'R' => 2);

		$row = $rows[substr($current, 0, 1)];
		$col = $cols[substr($current, 1, 1)];

		if ($targetPosition === PLAYER_POSITION_STRIKER) {
			$row = min(2, $row + 1);
		} elseif ($targetPosition === PLAYER_POSITION_DEFENCE || $targetPosition === PLAYER_POSITION_GOALY) {
			$row = max(0, $row - 1);
		}

		$sideRoll = SimulationHelper::getMagicNumber(1, 100);
		$preferredSide = ($targetPlayer instanceof SimulationPlayer)
			? self::sideForMainPosition($targetPlayer->mainPosition)
			: self::sideForMainPosition($player->mainPosition);
		$attackTactic = strtolower((string) $player->team->tacticAtt);
		$opponent = ($match->homeTeam->id == $player->team->id) ? $match->guestTeam : $match->homeTeam;
		$behavior = MatchBehaviorService::getProfile($match, $player->team, $opponent);
		$attackWidth = $behavior['attacking_width'];
		$attackFocus = (string) ($behavior['attack_focus'] ?? 'balanced');
		// The focus moves the ball into a zone more often. It runs before the
		// general width rules, so a manager can deliberately create flank or
		// central matchups without receiving a universal attacking bonus.
		if ($attackFocus === 'left' && $sideRoll <= 76) {
			$col = 0;
		} elseif ($attackFocus === 'right' && $sideRoll <= 76) {
			$col = 2;
		} elseif ($attackFocus === 'center' && $sideRoll <= 76) {
			$col = 1;
		} elseif (($attackWidth === 'wide' || in_array($attackTactic, array('wings', 'wing_play', 'wide_play'), true)) && $sideRoll <= ($attackWidth === 'wide' ? 84 : 72)) {
			// A wide instruction must create wide attacks even when the receiver's
			// registered position is central (common in narrow formations).
			if ($preferredSide === '') {
				$currentSide = substr($current, 1, 1);
				$preferredSide = in_array($currentSide, array('L', 'R'), true)
					? $currentSide
					: (SimulationHelper::getMagicNumber(0, 1) === 0 ? 'L' : 'R');
			}
			$col = $preferredSide === 'L' ? 0 : 2;
		} elseif (($attackWidth === 'narrow' || in_array($attackTactic, array('center', 'center_play'), true)) && $sideRoll <= ($attackWidth === 'narrow' ? 84 : 72)) {
			$preferredSide = 'M';
			$col = 1;
		} elseif ($preferredSide === 'L') {
			if ($sideRoll <= 65) $col = max(0, $col - 1);
			elseif ($sideRoll >= 90) $col = min(2, $col + 1);
		} elseif ($preferredSide === 'R') {
			if ($sideRoll <= 65) $col = min(2, $col + 1);
			elseif ($sideRoll >= 90) $col = max(0, $col - 1);
		} elseif ($preferredSide === 'M') {
			if ($col < 1) $col++;
			elseif ($col > 1) $col--;
		} elseif ($sideRoll <= 25) {
			$col = max(0, $col - 1);
		} elseif ($sideRoll >= 75) {
			$col = min(2, $col + 1);
		}

		$match->previousZone = $match->zone;
		$match->zone = $targetPlayer instanceof SimulationPlayer && $targetPlayer->position===PLAYER_POSITION_GOALY
			? 'DM' : self::buildZone($row, $col);
		$match->tickerZoneSwitch = substr($match->previousZone, 1, 1) !== substr($match->zone, 1, 1);
	}

	public static function initialZoneForPlayer($player) {
		if (!($player instanceof SimulationPlayer)) {
			return 'DM';
		}
		$row = 'M';
		if ((string) $player->position === (string) PLAYER_POSITION_GOALY
				|| (string) $player->position === (string) PLAYER_POSITION_DEFENCE) {
			$row = 'D';
		} elseif ((string) $player->position === (string) PLAYER_POSITION_STRIKER) {
			$row = 'A';
		}
		$side = self::sideForMainPosition($player->mainPosition);
		return $row . ($side !== '' ? $side : 'M');
	}

	public static function onTurnover(SimulationMatch $match) {
		$current = self::normalizeZone($match->zone);
		$rowChr = substr($current, 0, 1);
		$colChr = substr($current, 1, 1);
		$row = ($rowChr === 'A') ? 0 : (($rowChr === 'M') ? 1 : 2);
		$col = ($colChr === 'L') ? 2 : (($colChr === 'R') ? 0 : 1);
		$match->previousZone = $match->zone;
		$match->zone = self::buildZone($row, $col);
		$match->tickerZoneSwitch = substr($match->previousZone, 1, 1) !== substr($match->zone, 1, 1);
	}

	public static function getShootZoneModifier(SimulationMatch $match, SimulationPlayer $player) {
		$zone = self::normalizeZone($match->zone);
		$row = substr($zone, 0, 1);
		$mod = 0;
		if ($row === 'A') {
			$mod += 8;
		} elseif ($row === 'M') {
			$mod -= 3;
		} else {
			$mod -= 10;
		}
		if ($player->position !== PLAYER_POSITION_STRIKER && $row !== 'A') {
			$mod -= 5; // distance shot penalty outside attack zone
		}
		return max(-18, min(12, $mod));
	}

	public static function getZonePressBlockModifier(SimulationMatch $match, SimulationTeam $attTeam, SimulationTeam $defTeam, $actionType) {
		$zone = self::normalizeZone($match->zone);
		$row = substr($zone, 0, 1);
		$press = (int) $defTeam->pressDef + (int) $defTeam->pressMid + (int) $defTeam->pressAtt;
		$block = 0;
		if ($row === 'A') {
			$block = (int) round($press * 0.9);
		} elseif ($row === 'M') {
			$block = (int) round($press * 0.6);
		} else {
			$block = (int) round($press * 0.3);
		}
		$attacksWide = in_array((string) $attTeam->tacticAtt, array('wings', 'wing_play', 'wide_play'), true)
			|| in_array((string) $attTeam->tacticMid, array('wing_play', 'wide_play'), true);
		$attacksDirect = (string) $attTeam->tacticAtt === 'counter'
			|| (string) $attTeam->tacticMid === 'long_balls'
			|| !empty($attTeam->longPasses);
		$attacksFromDistance = (string) $attTeam->tacticAtt === 'long_shots';
		$behavior = MatchBehaviorService::getProfile($match, $defTeam, $attTeam);
		$zoneColumn = substr($zone, 1, 1);
		// Defensive width changes where the same defensive work is concentrated;
		// it is deliberately not a blanket defensive-strength modifier.
		if ($behavior['defensive_width'] === 'narrow') {
			$block += $zoneColumn === 'M' ? 2 : -1;
		} elseif ($behavior['defensive_width'] === 'wide') {
			$block += $zoneColumn === 'M' ? -1 : 2;
		}
		if ((int) $behavior['rest_defense'] > 0 && $row !== 'A') {
			$block += (int) $behavior['rest_defense'];
		} elseif ((int) $behavior['rest_defense'] < 0 && $row !== 'A') {
			$block += (int) $behavior['rest_defense'];
		}
		if ($defTeam->tacticDef === 'deep_line' && $row === 'A') {
			// A low block closes central box entries best, but should yield more
			// access from the wings and in front of the box instead of being a
			// universal defensive bonus.
			$block += ($attacksWide || $attacksFromDistance) ? 1 : 2;
		}
		if ($defTeam->tacticDef === 'high_line' && $row === 'D') {
			// A high line gains pressure against a slow build-up, but is exposed
			// once a counter or long ball escapes that first line.
			$block += $attacksDirect ? -2 : 1;
		}
		if ($actionType === 'pass') {
			return max(0, min(10, $block));
		}
		if ($actionType === 'shoot') {
			return max(0, min(8, (int) round($block * 0.75)));
		}
		return max(0, min(6, (int) round($block * 0.55)));
	}

	private static function normalizeZone($zone) {
		$z = strtoupper(trim((string) $zone));
		$valid = array('AL','AM','AR','ML','MM','MR','DL','DM','DR');
		return in_array($z, $valid) ? $z : 'MM';
	}

	private static function sideForMainPosition($mainPosition) {
		$position = strtoupper(trim((string) $mainPosition));
		if (in_array($position, array('LV', 'LAV', 'LM', 'LA', 'LS'), true)) {
			return 'L';
		}
		if (in_array($position, array('RV', 'RAV', 'RM', 'RA', 'RS'), true)) {
			return 'R';
		}
		return '';
	}

	private static function buildZone($row, $col) {
		$rowMap = array(0 => 'D', 1 => 'M', 2 => 'A');
		$colMap = array(0 => 'L', 1 => 'M', 2 => 'R');
		return $rowMap[(int) $row] . $colMap[(int) $col];
	}
}
