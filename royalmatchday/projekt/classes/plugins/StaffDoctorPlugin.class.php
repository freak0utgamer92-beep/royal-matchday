<?php

/**
 * Team doctor staff plugin: reduces injury duration after matches.
 */
class StaffDoctorPlugin {

	/**
	 * @param MatchCompletedEvent $event
	 */
	public static function onMatchCompleted(MatchCompletedEvent $event) {
		if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return;
		}

		// do not consider friendlies
		if ($event->match->type == 'Freundschaft' || $event->match->homeTeam->isNationalTeam) {
			return;
		}

		$homeTeamId = (int) $event->match->homeTeam->id;
		$guestTeamId = (int) $event->match->guestTeam->id;
		if ($homeTeamId < 1 || $guestTeamId < 1) {
			return;
		}

		$homeDoctor = StaffsDataService::getActiveStaffForDoctorBonus($event->websoccer, $event->db, $homeTeamId);
		$guestDoctor = StaffsDataService::getActiveStaffForDoctorBonus($event->websoccer, $event->db, $guestTeamId);

		if (!$homeDoctor && !$guestDoctor) {
			return;
		}

		$basePct = (float) StaffsDataService::getConfigOrDefaultFloat('staff_doctor_injury_reduction_pct', 20);
		$capPct = (float) StaffsDataService::getConfigOrDefaultFloat('staff_doctor_injury_reduction_cap_pct', 15);
		if ($capPct <= 0) {
			$capPct = 15.0;
		}
		if ($basePct <= 0) {
			return;
		}

		$teamCountryHome = StaffsDataService::getTeamCountryCode($event->db, $homeTeamId);
		$teamCountryGuest = StaffsDataService::getTeamCountryCode($event->db, $guestTeamId);

		$homeMult = 1.0;
		$guestMult = 1.0;
		if ($homeDoctor) {
			$homeMult = self::_nationalityMultiplier($homeDoctor['nationality'], $teamCountryHome);
		}
		if ($guestDoctor) {
			$guestMult = self::_nationalityMultiplier($guestDoctor['nationality'], $teamCountryGuest);
		}

		$homeReductionPct = 0.0;
		$guestReductionPct = 0.0;
		if ($homeDoctor) {
			$homeReductionPct = ($homeDoctor['strength'] / 100.0) * $basePct * $homeMult;
			$homeReductionPct = min($capPct, max(0.0, $homeReductionPct));
		}
		if ($guestDoctor) {
			$guestReductionPct = ($guestDoctor['strength'] / 100.0) * $basePct * $guestMult;
			$guestReductionPct = min($capPct, max(0.0, $guestReductionPct));
		}

		$playerTable = 'spieler';
		$result = $event->db->querySelect('id,verein_id AS team_id,verletzt AS injured', $playerTable,
			'(verein_id = %d OR verein_id = %d) AND verletzt > 0', array($homeTeamId, $guestTeamId));

		while ($player = $result->fetch_array()) {
			$reductionPct = 0.0;
			if ((int) $player['team_id'] === $homeTeamId) {
				$reductionPct = $homeReductionPct;
			} elseif ((int) $player['team_id'] === $guestTeamId) {
				$reductionPct = $guestReductionPct;
			}

			if ($reductionPct > 0) {
				$injured = (int) $player['injured'];
				$reduceBy = (int) round($injured * ($reductionPct / 100.0));
				$newInjured = max(0, $injured - $reduceBy);
				if ($newInjured !== $injured) {
					$event->db->queryUpdate(array('verletzt' => $newInjured), $playerTable, 'id = %d', (int) $player['id']);
				}
			}
		}
		$result->free();
	}

	private static function _nationalityMultiplier($staffNationality, $teamCountry) {
		$s = (string) $staffNationality;
		$t = (string) $teamCountry;
		$sameMult = (float) StaffsDataService::getConfigOrDefaultFloat('staff_nationality_same_multiplier', 1.05);
		$otherMult = (float) StaffsDataService::getConfigOrDefaultFloat('staff_nationality_other_multiplier', 0.95);
		if ($sameMult <= 0) {
			$sameMult = 1.0;
		}
		if ($otherMult <= 0) {
			$otherMult = 1.0;
		}
		if (strlen($s) > 0 && $s === $t) {
			return $sameMult;
		}
		return $otherMult;
	}
}

?>

