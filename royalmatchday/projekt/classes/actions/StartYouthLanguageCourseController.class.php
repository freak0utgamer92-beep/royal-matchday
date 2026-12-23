<?php

/**
 * Starts a language course for a youth player (youthplayer table).
 */
class StartYouthLanguageCourseController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!class_exists('LanguagesDataService') || !class_exists('StaffsDataService') || !class_exists('YouthPlayersDataService')) {
			return null;
		}

		if (!LanguagesDataService::getConfigOrDefaultInt('language_courses_enabled', 1)) {
			throw new Exception(getMessage('language_course_error_disabled'));
		}

		$user = $this->_websoccer->getUser();
		$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$playerId = isset($parameters['id']) ? (int) $parameters['id'] : 0;
		$slot = isset($parameters['slot']) ? (int) $parameters['slot'] : 0;

		if ($playerId < 1) {
			throw new Exception('Invalid player ID.');
		}
		if ($slot < 1 || $slot > 5) {
			throw new Exception(getMessage('language_course_error_slot_invalid'));
		}

		LanguagesDataService::ensureSchema($this->_db);

		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $playerId);

		$playerTeamId = isset($player['team_id']) ? (int) $player['team_id'] : 0;
		if ($playerTeamId !== $teamId) {
			throw new Exception(getMessage('language_course_error_player_team'));
		}

		$courseSlot = (int) ($player['language_course_slot'] ?? 0);
		$courseWeeksRemaining = (int) ($player['language_course_weeks_remaining'] ?? 0);
		if ($courseSlot > 0 && $courseWeeksRemaining > 0) {
			throw new Exception(getMessage('language_course_error_course_active'));
		}

		// Determine foreign language & level from selected slot.
		$foreignCode = '';
		$foreignLevel = 0;
		switch ((int) $slot) {
			case 1:
				$foreignCode = (string) ($player['language_foreign1'] ?? '');
				$foreignLevel = (int) ($player['language_foreign1_level'] ?? 0);
				break;
			case 2:
				$foreignCode = (string) ($player['language_foreign2'] ?? '');
				$foreignLevel = (int) ($player['language_foreign2_level'] ?? 0);
				break;
			case 3:
				$foreignCode = (string) ($player['language_foreign3'] ?? '');
				$foreignLevel = (int) ($player['language_foreign3_level'] ?? 0);
				break;
			case 4:
				$foreignCode = (string) ($player['language_foreign4'] ?? '');
				$foreignLevel = (int) ($player['language_foreign4_level'] ?? 0);
				break;
			case 5:
				$foreignCode = (string) ($player['language_foreign5'] ?? '');
				$foreignLevel = (int) ($player['language_foreign5_level'] ?? 0);
				break;
		}

		if (!strlen($foreignCode)) {
			throw new Exception(getMessage('language_course_error_slot_empty'));
		}

		if ($foreignLevel >= 3) {
			throw new Exception(getMessage('language_course_error_level_max'));
		}

		$targetLevel = $foreignLevel + 1;
		if ($targetLevel > 3) {
			throw new Exception(getMessage('language_course_error_level_max'));
		}

		$requiredWeeks = LanguagesDataService::getCourseWeeksForStepFromLevel($foreignLevel);

		// Translator reduces the remaining learning time.
		$translatorActive = false;
		try {
			if ((int) StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1) === 1) {
				$translator = StaffsDataService::getActiveStaffByPosition($this->_db, $teamId, StaffsDataService::POS_TRANSLATOR);
				$translatorActive = !empty($translator);
			}
		} catch (Exception $e) {
			$translatorActive = false;
		}

		$bonusPct = LanguagesDataService::getConfigOrDefaultInt('language_translator_learning_bonus_pct', 20);
		$speedFactor = $translatorActive ? (1.0 + max(0, $bonusPct) / 100.0) : 1.0;
		if ($speedFactor < 1.0) {
			$speedFactor = 1.0;
		}

		// Bonus if the youth player is active in the target language environment.
		$teamLang = '';
		if (class_exists('LanguagesDataService')) {
			$teamLang = LanguagesDataService::getTeamLanguageCode($this->_db, $teamId);
		}
		$seasonMatches = (int) ($player['st_matches'] ?? 0);
		// Realism: require at least one youth match if the player wants to learn the current league language.
		if (strlen((string) $teamLang) && ($foreignCode === $teamLang) && $seasonMatches < 1) {
			throw new Exception(getMessage('language_course_error_season_required'));
		}
		$activeInLand = strlen((string) $teamLang) && ($foreignCode === $teamLang) && $seasonMatches > 0;
		$activeInLandBonusPct = LanguagesDataService::getConfigOrDefaultInt('language_course_active_in_land_bonus_pct', 25);
		if ($activeInLand && $activeInLandBonusPct > 0) {
			$speedFactor *= (1.0 + (float) $activeInLandBonusPct / 100.0);
		}

		$effectiveWeeks = (int) ceil($requiredWeeks / $speedFactor);
		if ($effectiveWeeks < 1) {
			$effectiveWeeks = 1;
		}

		$costPerWeek = (int) LanguagesDataService::getConfigOrDefaultInt('language_course_cost_per_week', 30000);

		// Optional: budget check before starting course.
		if ($costPerWeek > 0) {
			$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $teamId);
			if (isset($team['team_budget']) && ((int) $team['team_budget']) < $costPerWeek) {
				throw new Exception(getMessage('language_course_error_insufficient_budget'));
			}

			$playerName = trim(((string) ($player['firstname'] ?? '')) . ' ' . ((string) ($player['lastname'] ?? '')));
			if (!strlen($playerName)) {
				$playerName = 'Youth #' . $playerId;
			}

			BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId, $costPerWeek,
				'language_course_weekly_fee_subject', $playerName);
		}

		$weekSeconds = 7 * 24 * 3600;
		$currentWeek = (int) floor(getNowAsTimestamp() / max(1, $weekSeconds));

		$dbUpdate = array(
			'language_course_slot' => (string) $slot,
			'language_course_target_level' => (string) $targetLevel,
			'language_course_weeks_remaining' => (string) $effectiveWeeks,
			'language_course_weeks_total' => (string) $effectiveWeeks,
			'language_course_last_week' => (string) $currentWeek,
		);
		$this->_db->queryUpdate($dbUpdate, 'youthplayer', 'id = %d', (int) $playerId);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('language_course_success_started'), ''));

		return 'youthplayer';
	}
}

?>

