<?php

/**
 * Internal player performance score (0-100).
 *
 * This is intentionally separate from the visible match grade. The score is
 * based on positional tasks and individual actions, so a player can develop
 * well even when the team loses.
 */
class PlayerPerformanceScoreService {

	public static function forDevelopment(int $score,string $position): int {
		// Put the positional score distributions on a common scale for development.
		$adjustment=match(PlayerRatingService::group($position)) {
			'T'=>-6, 'IV'=>11, 'AV'=>12, 'DM','ZM','OM'=>-3, 'MS'=>-7, default=>0,
		};
		return self::clampInt($score+$adjustment,0,100);
	}

	public static function developmentSkills(SimulationPlayer $player): array {
		$attempted=$player->getPassesSuccessed()+$player->getPassesFailed();
		$duels=$player->getWonTackles()+$player->getLostTackles();
		$minutes=max(25,(int)$player->getMinutesPlayed());
		$signals=[
			'pass'=>self::ratio($player->getPassesSuccessed(),$attempted,.74)-.74,
			'defense'=>self::ratio($player->getWonTackles(),$duels,.55)-.55
				+ min(.15,self::per90($player->getInterceptions(),$minutes)*.025),
			'finish'=>(self::ratio($player->getShotsOnTarget(),$player->getShoots(),.40)-.40)*.5,
			'control'=>min(.18,self::per90($player->getDribblesWon(),$minutes)*.045),
			'keeper'=>min(.18,self::per90($player->getSaves(),$minutes)*.03),
		];
		return array_map(static fn($v)=>round(max(-.22,min(.22,$v)),4),$signals);
	}

	public static function computeForSimulationPlayer(SimulationPlayer $player, ?SimulationMatch $match = null) {
		$pos = class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::normalizeMainPosition((string) $player->mainPosition)
			: strtoupper((string) $player->mainPosition);
		$minutes = max(0, (int) $player->getMinutesPlayed());

		if ($pos === 'T') {
			$score = self::scoreGoalkeeper($player, $minutes);
		} elseif (in_array($pos, array('IV', 'LV', 'RV', 'LI', 'RI'), true)) {
			$score = self::scoreDefender($player, $minutes);
		} elseif (in_array($pos, array('DM', 'ZM', 'OM', 'LM', 'RM'), true)) {
			$score = self::scoreMidfielder($player, $minutes);
		} else {
			$score = self::scoreAttacker($player, $minutes);
		}

		$score = 0.85 * $score + 0.15 * self::scoreFromVisibleMark($player->getMark());
		if ((int) $player->redCard > 0) {
			$score -= 12;
		}
		if ($minutes < 10) {
			$score = 45 + ($score - 45) * self::minutesFactor($minutes);
		}
		return self::clampInt($score, 0, 100);
	}

	public static function minutesFactor($minutes) {
		$m = max(0, (int) $minutes);
		if ($m >= 90) {
			return 1.0;
		}
		if ($m >= 60) {
			return 0.80 + (($m - 60) / 30.0) * 0.20;
		}
		if ($m >= 30) {
			return 0.45 + (($m - 30) / 30.0) * 0.35;
		}
		if ($m >= 10) {
			return 0.15 + (($m - 10) / 20.0) * 0.30;
		}
		return ($m / 10.0) * 0.15;
	}

	private static function scoreFromVisibleMark($mark) {
		$m = (float) $mark;
		if ($m < 1.0 || $m > 6.0) {
			return 50;
		}
		return self::clampInt((6.0 - $m) / 5.0 * 100.0, 0, 100);
	}

	private static function scoreGoalkeeper(SimulationPlayer $player, $minutes) {
		$saves = (int) $player->getSaves();
		$conceded = (int) $player->getGoalsConcededInsideBox() + (int) $player->getGoalsConcededOutsideBox();
		$attempts = $saves + $conceded;
		$saveRate = self::ratio($saves, $attempts, 0.64);
		$passRate = self::ratio($player->getPassesSuccessed(), $player->getPassesSuccessed() + $player->getPassesFailed(), 0.70);

		$score = 48;
		$score += ($saveRate - 0.62) * 60;
		$score += min(24, self::per90($saves, $minutes) * 3.2);
		$score += min(10, self::per90($player->getGoalkeeperCatches() + $player->getGoalkeeperParries(), $minutes) * 1.4);
		$score += ($passRate - 0.70) * 16;
		$score -= min(18, self::per90($conceded, $minutes) * 3.2);
		$score -= (int) $player->getErrorsLeadingToGoals() * 16 + (int) $player->getErrorsLeadingToShots() * 8;
		return self::clampInt($score, 0, 100);
	}

	private static function scoreDefender(SimulationPlayer $player, $minutes) {
		$won = (int) $player->getWonTackles();
		$lost = (int) $player->getLostTackles();
		$tackleRate = self::ratio($won, $won + $lost, 0.56);
		$passRate = self::ratio($player->getPassesSuccessed(), $player->getPassesSuccessed() + $player->getPassesFailed(), 0.74);

		$score = 46;
		$score += ($tackleRate - 0.52) * 44;
		$score += min(14, self::per90($won, $minutes) * 1.7);
		$score += min(16, self::per90($player->getInterceptions() + $player->getRecoveries(), $minutes) * 1.1);
		$score += min(10, self::per90($player->getBlockedShots(), $minutes) * 3.0);
		$score += ($passRate - 0.72) * 18;
		$score -= min(12, self::per90($player->getBallLosses(), $minutes) * 0.9);
		$score -= (int) $player->getErrorsLeadingToGoals() * 18 + (int) $player->getErrorsLeadingToShots() * 8;
		return self::clampInt($score, 0, 100);
	}

	private static function scoreMidfielder(SimulationPlayer $player, $minutes) {
		$passRate = self::ratio($player->getPassesSuccessed(), $player->getPassesSuccessed() + $player->getPassesFailed(), 0.76);
		$contacts90 = self::per90($player->getBallContacts(), $minutes);

		$score = 45;
		$score += ($passRate - 0.74) * 36;
		$score += min(14, $contacts90 / 8.0);
		$score += (int) $player->getAssists() * 12 + (int) $player->getGoals() * 14;
		$score += min(16, self::per90($player->getInterceptions() + $player->getRecoveries(), $minutes) * 1.0);
		$score += min(9, self::per90($player->getBallWinsFinalThird(), $minutes) * 2.0);
		$score -= min(14, self::per90($player->getBallLosses(), $minutes) * 0.8);
		return self::clampInt($score, 0, 100);
	}

	private static function scoreAttacker(SimulationPlayer $player, $minutes) {
		$passRate = self::ratio($player->getPassesSuccessed(), $player->getPassesSuccessed() + $player->getPassesFailed(), 0.70);
		$score = 42;
		$score += (int) $player->getGoals() * 18 + (int) $player->getAssists() * 12;
		$score += min(16, self::per90($player->getShotsOnTarget(), $minutes) * 3.5);
		$score += min(13, self::per90($player->getDribblesWon(), $minutes) * 2.2);
		$score += min(8, self::per90($player->getBallWinsFinalThird(), $minutes) * 1.8);
		$score += ($passRate - 0.68) * 12;
		$score -= (int) $player->getBigChancesMissed() * 6;
		$score -= min(12, self::per90($player->getBallLosses(), $minutes) * 0.7);
		return self::clampInt($score, 0, 100);
	}

	private static function ratio($num, $den, $fallback) {
		$den = (float) $den;
		if ($den <= 0.0) {
			return (float) $fallback;
		}
		return max(0.0, min(1.0, (float) $num / $den));
	}

	private static function per90($value, $minutes) {
		$m = max(1, (int) $minutes);
		return ((float) $value) * 90.0 / $m;
	}

	private static function clampInt($value, $min, $max) {
		return (int) max((int) $min, min((int) $max, round((float) $value)));
	}
}

?>
