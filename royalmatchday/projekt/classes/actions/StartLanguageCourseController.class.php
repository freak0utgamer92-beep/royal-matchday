<?php

/**
 * Starts a language course for a foreign language slot (1 or 2).
 */
class StartLanguageCourseController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!class_exists('LanguagesDataService') || !class_exists('StaffsDataService')) {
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

		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
        PlayerProfilePolicyService::assertAction($this->_websoccer,$this->_db,$player,'language_course');
		if (!isset($player['team_id']) && !isset($player['player_team_id'])) {
			// In this code base `team_id` is the club the player belongs to.
			// If for some reason it isn't present, fail open to avoid crashes.
		}

		// Validate ownership: player must belong to the club structure you are currently viewing.
		// Reserve setup uses linked clubs (professional <-> reserve). So we accept both.
		$allowedTeamIds = array();
		$allowedTeamIds[] = $teamId;
		if (class_exists('ReserveTeamsDataService')) {
			try {
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $teamId);
				if (isset($linked['professional_club_id'])) {
					$allowedTeamIds[] = (int) $linked['professional_club_id'];
				}
				if (isset($linked['reserve_club_id']) && (int) $linked['reserve_club_id'] > 0) {
					$allowedTeamIds[] = (int) $linked['reserve_club_id'];
				}
			} catch (Exception $e) {
				// fail open: keep only the current teamId
			}
		}
		$allowedTeamIds = array_values(array_unique(array_filter($allowedTeamIds, function ($v) {
			return ((int) $v) > 0;
		})));

		$playerTeamId = isset($player['team_id']) ? (int) $player['team_id'] : 0;
		$playerEffectiveTeamId = isset($player['effective_team_id']) ? (int) $player['effective_team_id'] : 0;
		$belongs = in_array($playerTeamId, $allowedTeamIds, true) || ($playerEffectiveTeamId > 0 && in_array($playerEffectiveTeamId, $allowedTeamIds, true));
		if (!$belongs) {
			throw new Exception(getMessage('language_course_error_player_team'));
		}

		$courseSlot = (int) ($player['player_language_course_slot'] ?? 0);
		$courseWeeksRemaining = (int) ($player['player_language_course_weeks_remaining'] ?? 0);
		if ($courseSlot > 0 && $courseWeeksRemaining > 0) {
			throw new Exception(getMessage('language_course_error_course_active'));
		}

		// Determine foreign language & level from selected slot.
		$foreignCode = '';
		$foreignLevel = 0;
		switch ((int) $slot) {
			case 1:
				$foreignCode = (string) ($player['player_language_foreign1'] ?? '');
				$foreignLevel = (int) ($player['player_language_foreign1_level'] ?? 0);
				break;
			case 2:
				$foreignCode = (string) ($player['player_language_foreign2'] ?? '');
				$foreignLevel = (int) ($player['player_language_foreign2_level'] ?? 0);
				break;
			case 3:
				$foreignCode = (string) ($player['player_language_foreign3'] ?? '');
				$foreignLevel = (int) ($player['player_language_foreign3_level'] ?? 0);
				break;
			case 4:
				$foreignCode = (string) ($player['player_language_foreign4'] ?? '');
				$foreignLevel = (int) ($player['player_language_foreign4_level'] ?? 0);
				break;
			case 5:
				$foreignCode = (string) ($player['player_language_foreign5'] ?? '');
				$foreignLevel = (int) ($player['player_language_foreign5_level'] ?? 0);
				break;
		}

		if (!strlen($foreignCode)) {
			throw new Exception(getMessage('language_course_error_slot_empty'));
		}

		// Foreign languages: max level is 3 (level 4 is mother language only).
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
			$translator = StaffsDataService::getActiveStaffByPosition($this->_db, $teamId, StaffsDataService::POS_TRANSLATOR);
			$translatorActive = !empty($translator);
		} catch (Exception $e) {
			$translatorActive = false;
		}

		$bonusPct = LanguagesDataService::getConfigOrDefaultInt('language_translator_learning_bonus_pct', 20);
		$speedFactor = $translatorActive ? (1.0 + max(0, $bonusPct) / 100.0) : 1.0;
		if ($speedFactor < 1.0) {
			$speedFactor = 1.0;
		}

		// Bonus if the player is active in the target language environment.
		$teamLang = '';
		if (strlen((string) $teamId) && class_exists('LanguagesDataService')) {
			$teamLang = LanguagesDataService::getTeamLanguageCode($this->_db, $teamId);
		}
		// Some installations do not reliably maintain `spieler.sa_spiele` for the current season.
		// Use match reports as a source of truth to determine whether the player already played
		// at least one league match in the current season of the current club.
		$seasonMatches = (int) ($player['player_season_matches'] ?? 0);
		try {
			$seasonId = 0;
			$sRes = $this->_db->querySelect(
				'MAX(saison_id) AS sid',
				'spiel',
				"(spieltyp = 'Ligaspiel') AND saison_id IS NOT NULL AND saison_id > 0 AND (home_verein = %d OR gast_verein = %d)",
				array($teamId, $teamId),
				1
			);
			$sRow = $sRes->fetch_array();
			$sRes->free();
			$seasonId = (int) ($sRow['sid'] ?? 0);

			if ($seasonId > 0) {
				$cRes = $this->_db->querySelect(
					'COUNT(*) AS hits',
					"spiel_berechnung AS S INNER JOIN spiel AS M ON M.id = S.spiel_id",
					"S.spieler_id = %d AND S.minuten_gespielt > 0 AND M.spieltyp = 'Ligaspiel' AND M.saison_id = %d",
					array($playerId, $seasonId),
					1
				);
				$cRow = $cRes->fetch_array();
				$cRes->free();
				$reported = (int) ($cRow['hits'] ?? 0);
				if ($reported > $seasonMatches) {
					$seasonMatches = $reported;
				}
			}
		} catch (\Throwable $ignored) {
			// keep DB value fallback
		}
		// Realism: only require a played match if the player wants to learn the *current* league language.
		// Example: transferred from England -> Germany: German courses unlock only after at least one match in Germany.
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
			$playerName = trim(((string) ($player['player_firstname'] ?? '')) . ' ' . ((string) ($player['player_lastname'] ?? '')));
			if (!strlen($playerName)) {
				$playerName = 'Player #' . $playerId;
			}
			BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId, $costPerWeek,
				'language_course_weekly_fee_subject', $playerName);
		}

		$weekSeconds = 7 * 24 * 3600;
		$currentWeek = (int) floor(getNowAsTimestamp() / max(1, $weekSeconds));

		// Store course in `spieler` table.
		$dbUpdate = array(
			'language_course_slot' => (string) $slot,
			'language_course_target_level' => (string) $targetLevel,
			'language_course_weeks_remaining' => (string) $effectiveWeeks,
			'language_course_weeks_total' => (string) $effectiveWeeks,
			'language_course_last_week' => (string) $currentWeek,
		);
		$this->_db->queryUpdate($dbUpdate, 'spieler', 'id = %d', (int) $playerId);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('language_course_success_started'), ''));

		return 'player';
	}
}

?>

