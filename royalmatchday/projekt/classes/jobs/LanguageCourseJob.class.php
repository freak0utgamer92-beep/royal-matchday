<?php

/**
 * Processes active language courses:
 * - Debits weekly course fees
 * - Decrements remaining learning time
 * - Advances foreign language levels when finished
 */
class LanguageCourseJob extends AbstractJob {

	public function execute() {
		if (!class_exists('LanguagesDataService') || !LanguagesDataService::getConfigOrDefaultInt('language_courses_enabled', 1)) {
			return;
		}

		LanguagesDataService::ensureSchema($this->_db);

		$this->_processCourses();
	}

	private function _processCourses() {
		$weekSeconds = 7 * 24 * 3600;
		$currentWeek = (int) floor(getNowAsTimestamp() / max(1, $weekSeconds));

		$costPerWeek = (int) LanguagesDataService::getConfigOrDefaultInt('language_course_cost_per_week', 30000);
		if ($costPerWeek < 0) {
			$costPerWeek = 0;
		}

		$result = $this->_db->querySelect('*', 'spieler',
			"status = 1 AND language_course_slot IN (1,2,3,4,5) AND language_course_weeks_remaining > 0 AND language_course_last_week < %d",
			(int) $currentWeek);

		while ($row = $result->fetch_array()) {
			try {
				$teamId = (int) ($row['verein_id'] ?? 0);
				if ($teamId < 1) {
					continue;
				}

				$courseSlot = (int) $row['language_course_slot'];
				$targetLevel = (int) $row['language_course_target_level'];
				$weeksRemaining = (int) $row['language_course_weeks_remaining'];
				$lastWeek = (int) $row['language_course_last_week'];
				$playedSeasonMatches = (int) ($row['sa_spiele'] ?? ($row['player_season_matches'] ?? 0));

				if ($courseSlot < 1 || $courseSlot > 5) {
					continue;
				}
				if ($targetLevel < 1 || $targetLevel > 3) {
					continue;
				}
				if ($weeksRemaining < 1) {
					continue;
				}

				$deltaWeeks = max(0, $currentWeek - $lastWeek);
				if ($deltaWeeks <= 0) {
					continue;
				}

				$weeksToProcess = min($weeksRemaining, $deltaWeeks);
				if ($weeksToProcess <= 0) {
					continue;
				}

				// Determine learning speed factor.
				$teamLang = '';
				$targetLang = '';
				if (class_exists('LanguagesDataService')) {
					$teamLang = LanguagesDataService::getTeamLanguageCode($this->_db, $teamId);
				}
				switch ($courseSlot) {
					case 1:
						$targetLang = (string) ($row['language_foreign1'] ?? '');
						break;
					case 2:
						$targetLang = (string) ($row['language_foreign2'] ?? '');
						break;
					case 3:
						$targetLang = (string) ($row['language_foreign3'] ?? '');
						break;
					case 4:
						$targetLang = (string) ($row['language_foreign4'] ?? '');
						break;
					case 5:
						$targetLang = (string) ($row['language_foreign5'] ?? '');
						break;
				}

				$translatorActive = FALSE;
				if (class_exists('StaffsDataService')) {
					try {
						if ((int) StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1) === 1) {
							$translator = StaffsDataService::getActiveStaffByPosition($this->_db, $teamId, StaffsDataService::POS_TRANSLATOR);
							$translatorActive = !empty($translator);
						}
					} catch (Exception $e) {
						$translatorActive = FALSE;
					}
				}

				$speedFactor = 1.0;
				if ($translatorActive) {
					$bonusPct = LanguagesDataService::getConfigOrDefaultInt('language_translator_learning_bonus_pct', 20);
					$speedFactor *= (1.0 + max(0, $bonusPct) / 100.0);
				}

				$activeInLand = strlen((string) $teamLang) && ($targetLang === $teamLang) && ($playedSeasonMatches > 0);
				$activeInLandBonusPct = LanguagesDataService::getConfigOrDefaultInt('language_course_active_in_land_bonus_pct', 25);
				if ($activeInLand && $activeInLandBonusPct > 0) {
					$speedFactor *= (1.0 + (float) $activeInLandBonusPct / 100.0);
				}

				// Pay course fee for all weeks we skip.
				$costTotal = $costPerWeek * $weeksToProcess;
				if ($costTotal > 0) {
					$firstName = (string) ($row['vorname'] ?? '');
					$lastName = (string) ($row['nachname'] ?? '');
					$playerName = trim($firstName . ' ' . $lastName);
					if (!strlen($playerName)) {
						$playerName = 'Player #' . (int) $row['id'];
					}
					BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId, $costTotal,
						'language_course_weekly_fee_subject', $playerName);
				}

				// Faster learning consumes more "effective weeks" than calendar weeks.
				$effectiveReduction = (int) ceil($weeksToProcess * $speedFactor);
				$newWeeksRemaining = $weeksRemaining - $effectiveReduction;

				if ($newWeeksRemaining <= 0) {
					// Course finished: apply new foreign level.
					$foreignLevelColumn = '';
					switch ($courseSlot) {
						case 1:
							$foreignLevelColumn = 'language_foreign1_level';
							break;
						case 2:
							$foreignLevelColumn = 'language_foreign2_level';
							break;
						case 3:
							$foreignLevelColumn = 'language_foreign3_level';
							break;
						case 4:
							$foreignLevelColumn = 'language_foreign4_level';
							break;
						case 5:
							$foreignLevelColumn = 'language_foreign5_level';
							break;
					}
					if (!strlen($foreignLevelColumn)) {
						continue;
					}
					$dbUpdate = array(
						$foreignLevelColumn => (string) $targetLevel,
						'language_course_slot' => '0',
						'language_course_target_level' => '0',
						'language_course_weeks_remaining' => '0',
						'language_course_weeks_total' => '0',
						'language_course_last_week' => '0',
					);
					$this->_db->queryUpdate($dbUpdate, 'spieler', 'id = %d', (int) $row['id']);
				} else {
					$dbUpdate = array(
						'language_course_weeks_remaining' => (string) $newWeeksRemaining,
						'language_course_last_week' => (string) $currentWeek,
					);
					$this->_db->queryUpdate($dbUpdate, 'spieler', 'id = %d', (int) $row['id']);
				}
			} catch (Throwable $t) {
				// Skip player if anything goes wrong. The job must not crash.
				continue;
			}
		}

		$result->free();

		// Process youth players as well.
		$this->_processYouthCourses($currentWeek, $costPerWeek);
	}

	private function _processYouthCourses($currentWeek, $costPerWeek) {
		if ($costPerWeek < 0) {
			$costPerWeek = 0;
		}

		$result = $this->_db->querySelect('*', 'youthplayer',
			"language_course_slot IN (1,2,3,4,5) AND language_course_weeks_remaining > 0 AND language_course_last_week < %d",
			(int) $currentWeek);

		while ($row = $result->fetch_array()) {
			try {
				$teamId = (int) ($row['team_id'] ?? 0);
				if ($teamId < 1) {
					continue;
				}

				$courseSlot = (int) $row['language_course_slot'];
				$targetLevel = (int) $row['language_course_target_level'];
				$weeksRemaining = (int) $row['language_course_weeks_remaining'];
				$lastWeek = (int) $row['language_course_last_week'];
				$playedSeasonMatches = (int) ($row['st_matches'] ?? 0);

				if ($courseSlot < 1 || $courseSlot > 5) {
					continue;
				}
				if ($targetLevel < 1 || $targetLevel > 3) {
					continue;
				}
				if ($weeksRemaining < 1) {
					continue;
				}

				$deltaWeeks = max(0, $currentWeek - $lastWeek);
				if ($deltaWeeks <= 0) {
					continue;
				}

				$weeksToProcess = min($weeksRemaining, $deltaWeeks);
				if ($weeksToProcess <= 0) {
					continue;
				}

				$teamLang = '';
				$targetLang = '';
				if (class_exists('LanguagesDataService')) {
					$teamLang = LanguagesDataService::getTeamLanguageCode($this->_db, $teamId);
				}
				switch ($courseSlot) {
					case 1:
						$targetLang = (string) ($row['language_foreign1'] ?? '');
						break;
					case 2:
						$targetLang = (string) ($row['language_foreign2'] ?? '');
						break;
					case 3:
						$targetLang = (string) ($row['language_foreign3'] ?? '');
						break;
					case 4:
						$targetLang = (string) ($row['language_foreign4'] ?? '');
						break;
					case 5:
						$targetLang = (string) ($row['language_foreign5'] ?? '');
						break;
				}

				$translatorActive = FALSE;
				if (class_exists('StaffsDataService')) {
					try {
						if ((int) StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1) === 1) {
							$translator = StaffsDataService::getActiveStaffByPosition($this->_db, $teamId, StaffsDataService::POS_TRANSLATOR);
							$translatorActive = !empty($translator);
						}
					} catch (Exception $e) {
						$translatorActive = FALSE;
					}
				}

				$speedFactor = 1.0;
				if ($translatorActive) {
					$bonusPct = LanguagesDataService::getConfigOrDefaultInt('language_translator_learning_bonus_pct', 20);
					$speedFactor *= (1.0 + max(0, $bonusPct) / 100.0);
				}

				$activeInLand = strlen((string) $teamLang) && ($targetLang === $teamLang) && ($playedSeasonMatches > 0);
				$activeInLandBonusPct = LanguagesDataService::getConfigOrDefaultInt('language_course_active_in_land_bonus_pct', 25);
				if ($activeInLand && $activeInLandBonusPct > 0) {
					$speedFactor *= (1.0 + (float) $activeInLandBonusPct / 100.0);
				}

				// Pay course fee for all weeks we skip.
				$costTotal = $costPerWeek * $weeksToProcess;
				if ($costTotal > 0) {
					$firstName = (string) ($row['firstname'] ?? '');
					$lastName = (string) ($row['lastname'] ?? '');
					$playerName = trim($firstName . ' ' . $lastName);
					if (!strlen($playerName)) {
						$playerName = 'Youth #' . (int) $row['id'];
					}

					BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId, $costTotal,
						'language_course_weekly_fee_subject', $playerName);
				}

				$effectiveReduction = (int) ceil($weeksToProcess * $speedFactor);
				$newWeeksRemaining = $weeksRemaining - $effectiveReduction;

				if ($newWeeksRemaining <= 0) {
					$foreignLevelColumn = '';
					switch ($courseSlot) {
						case 1:
							$foreignLevelColumn = 'language_foreign1_level';
							break;
						case 2:
							$foreignLevelColumn = 'language_foreign2_level';
							break;
						case 3:
							$foreignLevelColumn = 'language_foreign3_level';
							break;
						case 4:
							$foreignLevelColumn = 'language_foreign4_level';
							break;
						case 5:
							$foreignLevelColumn = 'language_foreign5_level';
							break;
					}
					if (!strlen($foreignLevelColumn)) {
						continue;
					}
					$dbUpdate = array(
						$foreignLevelColumn => (string) $targetLevel,
						'language_course_slot' => '0',
						'language_course_target_level' => '0',
						'language_course_weeks_remaining' => '0',
						'language_course_weeks_total' => '0',
						'language_course_last_week' => '0',
					);
					$this->_db->queryUpdate($dbUpdate, 'youthplayer', 'id = %d', (int) $row['id']);
				} else {
					$dbUpdate = array(
						'language_course_weeks_remaining' => (string) $newWeeksRemaining,
						'language_course_last_week' => (string) $currentWeek,
					);
					$this->_db->queryUpdate($dbUpdate, 'youthplayer', 'id = %d', (int) $row['id']);
				}
			} catch (Throwable $t) {
				continue;
			}
		}

		$result->free();
	}
}

?>

