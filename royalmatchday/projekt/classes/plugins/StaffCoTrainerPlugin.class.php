<?php

/**
 * Co-Trainer staff plugin: boosts training effects slightly and reduces negative impact.
 */
class StaffCoTrainerPlugin {

	/**
	 * @param PlayerTrainedEvent $event
	 */
	public static function onPlayerTrained(PlayerTrainedEvent $event) {
		if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return;
		}

		$teamId = (int) $event->teamId;
		if ($teamId < 1) {
			return;
		}

		$staff = StaffsDataService::getActiveStaffForCoTrainerBonus($event->websoccer, $event->db, $teamId);
		if (!$staff) {
			return;
		}

		$strength = (int) $staff['strength'];
		$basePct = (float) StaffsDataService::getConfigOrDefaultFloat('staff_coach_training_bonus_pct', 20);
		$capPct = (float) StaffsDataService::getConfigOrDefaultFloat('staff_coach_training_bonus_cap_pct', 15);
		if ($capPct <= 0) {
			$capPct = 15.0;
		}
		if ($basePct <= 0) {
			return;
		}

		$bonusPct = ($strength / 100.0) * $basePct;
		if ($bonusPct > $capPct) {
			$bonusPct = $capPct;
		}

		// Nationality multiplier (same league country slightly better, others slightly worse).
		$teamCountry = StaffsDataService::getTeamCountryCode($event->db, $teamId);
		// Reuse internal helper by calling getAnalystBonusPct with adjusted config? Keep simple here.
		$mult = 1.0;
		$same = (string) $staff['nationality'];
		$t = (string) $teamCountry;
		if (strlen($same) > 0 && $same === $t) {
			$mult = (float) StaffsDataService::getConfigOrDefaultFloat('staff_nationality_same_multiplier', 1.05);
			if ($mult <= 0) {
				$mult = 1.0;
			}
		} else {
			$mult = (float) StaffsDataService::getConfigOrDefaultFloat('staff_nationality_other_multiplier', 0.95);
			if ($mult <= 0) {
				$mult = 1.0;
			}
		}
		$bonusPct *= $mult;
		if ($bonusPct > $capPct) {
			$bonusPct = $capPct;
		}

		$apply = function (&$effect) use ($bonusPct) {
			$effect = (int) $effect;
			if ($effect === 0) {
				return;
			}
			// Positive effects get stronger; negative effects get less negative.
			if ($effect > 0) {
				$effect = (int) round($effect * (1.0 + $bonusPct / 100.0));
			} else {
				$effect = (int) round($effect * (1.0 - $bonusPct / 100.0));
			}
		};

		$apply($event->effectFreshness);
		$apply($event->effectTechnique);
		$apply($event->effectStamina);
		$apply($event->effectSatisfaction);
	}
}

?>

