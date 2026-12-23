<?php

/**
 * Adds the first V2 story layer above raw match actions.
 *
 * The simulation remains action-driven. This service observes emitted ticker
 * actions and adds context: scenes, attack identities, pressure phases,
 * control shifts, tactics, weather, late drama, competition stakes and
 * recurring player moments.
 */
class MatchStoryEngineService {

	public static function maybeBuildStoryText(SimulationMatch $match, $actionType, $isHomeActive, $focusPlayer = null) {
		$actionType = (string) $actionType;
		$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
		$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
		if (!$activeTeam || !$opponentTeam) {
			return '';
		}

		self::_trackAction($match, $activeTeam, $actionType, $focusPlayer);

		$minute = (int) $match->minute;
		$importance = self::_importance($actionType, $minute);
		$group = self::_storyGroup($match, $actionType, $activeTeam, $importance, $focusPlayer);
		if ($group === '') {
			return '';
		}
		if (!self::_canEmit($match, $group, $importance)) {
			return '';
		}

		$text = '';
		switch ($group) {
			case 'goal_afterglow':
				$text = self::_goalAfterglow($match, $activeTeam, $opponentTeam);
				break;
			case 'late_pressure':
				$text = self::_latePressure($match, $activeTeam, $opponentTeam);
				break;
			case 'dominance':
				$text = self::_dominance($match, $activeTeam, $opponentTeam);
				break;
			case 'attack_scene':
				$text = self::_attackScene($match, $activeTeam, $opponentTeam, $focusPlayer);
				break;
			case 'match_scene':
				$text = self::_matchScene($match, $activeTeam, $opponentTeam, $actionType, $focusPlayer);
				break;
			case 'scene_pressure':
				$text = self::_scenePressure($match, $activeTeam, $opponentTeam);
				break;
			case 'relief':
				$text = self::_relief($match, $activeTeam, $opponentTeam);
				break;
			case 'control':
				$text = self::_control($match, $activeTeam, $opponentTeam);
				break;
			case 'turning_point':
				$text = self::_turningPoint($match, $activeTeam, $opponentTeam, $actionType);
				break;
			case 'private_duel':
				$text = self::_privateDuel($match, $activeTeam, $opponentTeam);
				break;
			case 'calm_phase':
				$text = self::_calmPhase($match, $activeTeam, $opponentTeam);
				break;
			case 'match_character':
				$text = self::_matchCharacter($match, $activeTeam, $opponentTeam);
				break;
			case 'match_identity':
				$text = self::_matchIdentity($match, $activeTeam, $opponentTeam, $actionType, $focusPlayer);
				break;
			case 'player_memory':
				$text = self::_playerMemory($match, $activeTeam, $opponentTeam, $focusPlayer, $actionType);
				break;
			case 'tactic':
				$text = self::_tactic($match, $activeTeam, $opponentTeam);
				break;
			case 'weather':
				$text = self::_weather($match, $activeTeam, $opponentTeam);
				break;
			case 'match_context':
				$text = self::_matchContext($match, $activeTeam, $opponentTeam, $actionType, $focusPlayer);
				break;
			case 'dynamic_narrative':
				$text = self::_dynamicNarrative($match, $activeTeam, $opponentTeam, $actionType, $focusPlayer);
				break;
			case 'stakes':
				$text = self::_stakes($match, $activeTeam, $opponentTeam);
				break;
			case 'mentality':
				$text = self::_mentality($match, $activeTeam, $opponentTeam, $actionType, $focusPlayer);
				break;
			case 'long_term_narrative':
				$text = self::_longTermNarrative($match, $activeTeam, $opponentTeam, $actionType, $focusPlayer);
				break;
			case 'highlight_build':
				$text = self::_highlightBuild($match, $activeTeam, $opponentTeam, $focusPlayer);
				break;
		}

		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, $group);
		return $text;
	}

	private static function _trackAction(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $focusPlayer = null) {
		$match->storyActionCount = (int) $match->storyActionCount + 1;
		if ((int) $match->storyRunTeamId === (int) $activeTeam->id) {
			$match->storyRunLength = (int) $match->storyRunLength + 1;
		} else {
			$match->storyRunTeamId = (int) $activeTeam->id;
			$match->storyRunLength = 1;
		}

		$danger = self::_dangerDelta($actionType);
		if ((int) $activeTeam->id === (int) $match->homeTeam->id) {
			$match->storyDangerHome = max(0, min(100, (int) $match->storyDangerHome + $danger));
			$match->storyDangerGuest = max(0, (int) $match->storyDangerGuest - 2);
		} else {
			$match->storyDangerGuest = max(0, min(100, (int) $match->storyDangerGuest + $danger));
			$match->storyDangerHome = max(0, (int) $match->storyDangerHome - 2);
		}

		self::_trackAttack($match, $activeTeam, $actionType, $danger);
		self::_trackScene($match, $activeTeam, $actionType, $danger, $focusPlayer);
		if (class_exists('MatchSceneCommentaryService')) {
			MatchSceneCommentaryService::track($match, $activeTeam, $actionType, $focusPlayer);
		}
		self::_trackPlayerMemory($match, $focusPlayer, $actionType);
		self::_trackDirectDuel($match, $focusPlayer);
		self::_updateControl($match, $activeTeam, $actionType, $danger);
		self::_updatePressure($match, $activeTeam);
		self::_updateMatchCharacter($match, $actionType);
		if (class_exists('MatchNarrativeCommentaryService')) {
			MatchNarrativeCommentaryService::track($match, $activeTeam, $actionType, $focusPlayer);
		}
		if (class_exists('MatchMentalityCommentaryService')) {
			MatchMentalityCommentaryService::track($match, $activeTeam, $actionType, $focusPlayer);
		}
		if (class_exists('MatchLongTermNarrativeCommentaryService')) {
			MatchLongTermNarrativeCommentaryService::track($match, $activeTeam, $actionType, $focusPlayer);
		}
		if (class_exists('MatchIdentityEngineService')) {
			MatchIdentityEngineService::track($match, $activeTeam, $actionType, $focusPlayer);
		}
	}

	private static function _trackAttack(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $danger) {
		$minute = (int) $match->minute;
		$teamChanged = ((int) $match->storyAttackTeamId !== (int) $activeTeam->id);
		$gapTooLarge = ((int) $match->storyAttackLastMinute > 0 && ($minute - (int) $match->storyAttackLastMinute) > 4);
		$hardReset = (self::_isGoalAction($actionType) || (string) $actionType === 'Elfmeter_erfolg');
		if ((int) $match->storyAttackId < 1 || $teamChanged || $gapTooLarge || $hardReset) {
			$match->storyAttackId = (int) $match->storyAttackId + 1;
			$match->storyAttackTeamId = (int) $activeTeam->id;
			$match->storyAttackStartMinute = $minute;
			$match->storyAttackStep = 0;
			$match->storyAttackDanger = 0;
			$match->storyAttackActions = array();
		}
		$match->storyAttackLastMinute = $minute;
		$match->storyAttackStep = (int) $match->storyAttackStep + 1;
		$match->storyAttackDanger = max(0, min(100, (int) $match->storyAttackDanger + (int) $danger));
		if (!isset($match->storyAttackActions) || !is_array($match->storyAttackActions)) {
			$match->storyAttackActions = array();
		}
		$match->storyAttackActions[] = (string) $actionType;
		if (count($match->storyAttackActions) > 8) {
			$match->storyAttackActions = array_slice($match->storyAttackActions, -8);
		}
	}

	private static function _trackScene(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $danger, $focusPlayer = null) {
		$minute = (int) $match->minute;
		$type = (string) $actionType;
		$teamChanged = ((int) $match->storySceneTeamId !== (int) $activeTeam->id);
		$gapTooLarge = ((int) $match->storySceneEndMinute > 0 && ($minute - (int) $match->storySceneEndMinute) > 5);
		$sceneEnds = self::_isSceneEndingAction($type);
		if ((int) $match->storySceneId < 1 || $teamChanged || $gapTooLarge || ($sceneEnds && (string) $match->storySceneResult !== 'open')) {
			$match->storySceneId = (int) $match->storySceneId + 1;
			$match->storySceneTeamId = (int) $activeTeam->id;
			$match->storySceneStartMinute = $minute;
			$match->storySceneDanger = 0;
			$match->storySceneAttackType = self::_inferAttackType($match, $activeTeam, $type);
			$match->storySceneResult = 'open';
			$match->storySceneActions = array();
		}
		$match->storySceneEndMinute = $minute;
		$match->storySceneDanger = max(0, min(100, (int) $match->storySceneDanger + (int) $danger + self::_sceneBonus($match, $activeTeam, $type)));
		if (!isset($match->storySceneActions) || !is_array($match->storySceneActions)) {
			$match->storySceneActions = array();
		}
		$match->storySceneActions[] = $type;
		if (count($match->storySceneActions) > 12) {
			$match->storySceneActions = array_slice($match->storySceneActions, -12);
		}
		$match->storySceneAttackType = self::_inferAttackType($match, $activeTeam, $type);
		if ($sceneEnds) {
			$match->storySceneResult = self::_sceneResult($type);
		}
	}

	private static function _sceneBonus(SimulationMatch $match, SimulationTeam $activeTeam, $actionType) {
		$bonus = 0;
		$type = (string) $actionType;
		if ((int) $match->storyRunTeamId === (int) $activeTeam->id && (int) $match->storyRunLength >= 3) {
			$bonus += 2;
		}
		if (strpos($type, 'Seitenwechsel') !== false || !empty($match->tickerZoneSwitch)) {
			$bonus += 3;
		}
		if (!empty($match->tickerBigChance)) {
			$bonus += 16;
		}
		return $bonus;
	}

	private static function _isSceneEndingAction($actionType) {
		$type = (string) $actionType;
		return self::_isGoalAction($type)
			|| strpos($type, 'Torschuss') !== false
			|| strpos($type, 'Elfmeter') !== false
			|| strpos($type, 'Freistoss_treffer') !== false
			|| strpos($type, 'Ecke_kein_Tor') !== false;
	}

	private static function _sceneResult($actionType) {
		$type = (string) $actionType;
		if (self::_isGoalAction($type) || $type === 'Elfmeter_erfolg' || $type === 'Freistoss_treffer') {
			return 'goal';
		}
		if (strpos($type, 'Torschuss_auf') !== false || strpos($type, 'Torschuss') !== false) {
			return 'shot';
		}
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false) {
			return 'set_piece';
		}
		return 'closed';
	}

	private static function _inferAttackType(SimulationMatch $match, SimulationTeam $activeTeam, $actionType) {
		$type = (string) $actionType;
		$actions = (isset($match->storySceneActions) && is_array($match->storySceneActions)) ? $match->storySceneActions : array();
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Elfmeter') !== false) {
			return 'set_piece';
		}
		if (strpos($type, 'Torschuss') !== false && (int) $match->storySceneDanger < 35 && count($actions) <= 3) {
			return 'distance';
		}
		if ((string) $activeTeam->tacticAtt === 'counter' || !empty($activeTeam->counterattacks) || (count($actions) <= 3 && (strpos($type, 'turnover') !== false || strpos($type, 'pressing') !== false))) {
			return 'counter';
		}
		if ((string) $activeTeam->tacticAtt === 'wings' || (string) $activeTeam->tacticMid === 'wide_play' || !empty($match->tickerZoneSwitch)) {
			return 'wing';
		}
		if ((string) $activeTeam->tacticAtt === 'center' || (string) $activeTeam->tacticMid === 'short_passing') {
			return (count($actions) >= 4) ? 'controlled' : 'center';
		}
		if (count($actions) >= 5) {
			return 'controlled';
		}
		return 'build_up';
	}

	private static function _trackDirectDuel(SimulationMatch $match, $focusPlayer) {
		if (!$focusPlayer || !isset($focusPlayer->id) || !isset($focusPlayer->name)) {
			return;
		}
		$opponentName = '';
		if (!empty($match->tickerPreShotDuelOpponent)) {
			$opponentName = (string) $match->tickerPreShotDuelOpponent;
		}
		if ($opponentName === '') {
			return;
		}
		$key = (int) $focusPlayer->id . '|' . md5($opponentName);
		if (!isset($match->storyDuelMemory) || !is_array($match->storyDuelMemory)) {
			$match->storyDuelMemory = array();
		}
		if (!isset($match->storyDuelMemory[$key])) {
			$match->storyDuelMemory[$key] = array(
				'count' => 0,
				'player' => (string) $focusPlayer->name,
				'opponent' => $opponentName,
				'last_minute' => 0
			);
		}
		$match->storyDuelMemory[$key]['count']++;
		$match->storyDuelMemory[$key]['last_minute'] = (int) $match->minute;
	}

	private static function _updateControl(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $danger) {
		$delta = 1 + min(5, (int) floor(max(0, (int) $danger) / 6));
		$type = (string) $actionType;
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false) {
			$delta = max(1, (int) floor($delta / 2));
		}
		if ((int) $activeTeam->id === (int) $match->homeTeam->id) {
			$match->storyControlHome = min(100, (int) $match->storyControlHome + $delta);
			$match->storyControlGuest = max(0, (int) $match->storyControlGuest - max(1, (int) floor($delta / 2)));
		} else {
			$match->storyControlGuest = min(100, (int) $match->storyControlGuest + $delta);
			$match->storyControlHome = max(0, (int) $match->storyControlHome - max(1, (int) floor($delta / 2)));
		}
	}

	private static function _updatePressure(SimulationMatch $match, SimulationTeam $activeTeam) {
		$teamDanger = ((int) $activeTeam->id === (int) $match->homeTeam->id) ? (int) $match->storyDangerHome : (int) $match->storyDangerGuest;
		$isPressure = ((int) $match->storyRunLength >= 4 || (int) $match->storySceneDanger >= 42 || $teamDanger >= 50);
		if (!$isPressure) {
			return;
		}
		if ((int) $match->storyPressureTeamId === (int) $activeTeam->id) {
			$match->storyPressureLevel = min(10, (int) $match->storyPressureLevel + 1);
		} else {
			$match->storyPressureTeamId = (int) $activeTeam->id;
			$match->storyPressureLevel = 1;
		}
	}

	private static function _trackPlayerMemory(SimulationMatch $match, $focusPlayer, $actionType) {
		if (!$focusPlayer || !isset($focusPlayer->id)) {
			return;
		}
		$pid = (int) $focusPlayer->id;
		if ($pid < 1) {
			return;
		}
		if (!isset($match->storyPlayerMemory) || !is_array($match->storyPlayerMemory)) {
			$match->storyPlayerMemory = array();
		}
		if (!isset($match->storyPlayerMemory[$pid]) || !is_array($match->storyPlayerMemory[$pid])) {
			$match->storyPlayerMemory[$pid] = array(
				'actions' => 0,
				'shots' => 0,
				'duels' => 0,
				'passes_failed' => 0,
				'last_minute' => 0
			);
		}
		$match->storyPlayerMemory[$pid]['actions']++;
		$match->storyPlayerMemory[$pid]['last_minute'] = (int) $match->minute;
		if (strpos((string) $actionType, 'Torschuss') !== false || strpos((string) $actionType, 'Tor') !== false) {
			$match->storyPlayerMemory[$pid]['shots']++;
		}
		if (strpos((string) $actionType, 'Zweikampf') !== false || strpos((string) $actionType, 'Duell') !== false) {
			$match->storyPlayerMemory[$pid]['duels']++;
		}
		if (strpos((string) $actionType, 'Pass_daneben') !== false) {
			$match->storyPlayerMemory[$pid]['passes_failed']++;
		}
	}

	private static function _updateMatchCharacter(SimulationMatch $match, $actionType) {
		$homeDanger = (int) $match->storyDangerHome;
		$guestDanger = (int) $match->storyDangerGuest;
		$totalDanger = $homeDanger + $guestDanger;
		$type = (string) $actionType;
		if (self::_isGoalAction($type) && ((int) $match->homeTeam->getGoals() + (int) $match->guestTeam->getGoals()) >= 4) {
			$match->storyMatchCharacter = 'torfestival';
		} elseif ((int) $match->minute >= 70 && abs((int) $match->homeTeam->getGoals() - (int) $match->guestTeam->getGoals()) <= 1 && self::_hasStakes($match)) {
			$match->storyMatchCharacter = 'drama';
		} elseif ($totalDanger >= 75 && abs($homeDanger - $guestDanger) <= 18) {
			$match->storyMatchCharacter = 'open_match';
		} elseif ($totalDanger < 18 && (int) $match->minute >= 25) {
			$match->storyMatchCharacter = 'midfield_battle';
		} elseif ((int) $match->storyRunLength >= 5) {
			$match->storyMatchCharacter = 'pressure_game';
		}
	}

	private static function _dangerDelta($actionType) {
		$t = (string) $actionType;
		if (self::_isGoalAction($t) || strpos($t, 'Elfmeter_erfolg') !== false || strpos($t, 'Freistoss_treffer') !== false) {
			return 28;
		}
		if (strpos($t, 'Torschuss') !== false || strpos($t, 'Duell_vor_Abschluss') !== false) {
			return 12;
		}
		if (strpos($t, 'Ecke') !== false || strpos($t, 'Freistoss') !== false) {
			return 8;
		}
		if ($t === 'pressing_interception' || $t === 'turnover_error') {
			return 5;
		}
		return 1;
	}

	private static function _isGoalAction($actionType) {
		$type = (string) $actionType;
		return $type === 'Tor'
			|| strpos($type, 'Tor_') === 0
			|| strpos($type, 'Eigentor') !== false
			|| $type === 'Elfmeter_erfolg'
			|| $type === 'Freistoss_treffer';
	}

	private static function _importance($actionType, $minute) {
		if (class_exists('MatchEventPipelineService')) {
			return MatchEventPipelineService::eventPriority($actionType);
		}
		$importance = self::_dangerDelta($actionType) * 3;
		if ((int) $minute >= 75) {
			$importance += 14;
		}
		if ((int) $minute >= 88) {
			$importance += 10;
		}
		return max(0, min(100, $importance));
	}

	private static function _storyGroup(SimulationMatch $match, $actionType, SimulationTeam $activeTeam, $importance, $focusPlayer = null) {
		$minute = (int) $match->minute;
		$type = (string) $actionType;

		if (self::_isGoalAction($type) || $type === 'Elfmeter_erfolg' || $type === 'Freistoss_treffer') {
			return 'goal_afterglow';
		}
		if (strpos($type, 'Karte_rot') !== false || strpos($type, 'Verletzung') !== false || strpos($type, 'Elfmeter') !== false) {
			return 'turning_point';
		}
		if ($minute >= 78 && ((int) $match->homeTeam->getGoals() !== (int) $match->guestTeam->getGoals())) {
			if ($importance >= 35 || (int) $match->storyRunLength >= 3) {
				return 'late_pressure';
			}
		}
		if (self::_privateDuelWantsText($match)) {
			return 'private_duel';
		}
		if ($focusPlayer && self::_playerMemoryWantsText($match, $focusPlayer, $type)) {
			return 'player_memory';
		}
		if (self::_hasStakes($match) && $minute >= 65 && ($importance >= 30 || strpos($type, 'Torschuss') !== false)) {
			return 'stakes';
		}
		if (class_exists('MatchMentalityCommentaryService') && MatchMentalityCommentaryService::wantsStory($match, $type, $activeTeam, self::_opponentFor($match, $activeTeam), $importance, $focusPlayer)) {
			return 'mentality';
		}
		if (class_exists('MatchLongTermNarrativeCommentaryService') && MatchLongTermNarrativeCommentaryService::wantsStory($match, $type, $activeTeam, self::_opponentFor($match, $activeTeam), $importance, $focusPlayer)) {
			return 'long_term_narrative';
		}
		if (class_exists('MatchNarrativeCommentaryService') && MatchNarrativeCommentaryService::wantsStory($match, $type, $activeTeam, self::_opponentFor($match, $activeTeam), $importance, $focusPlayer)) {
			return 'dynamic_narrative';
		}
		if (class_exists('MatchSceneCommentaryService') && MatchSceneCommentaryService::wantsStory($match, $type, $activeTeam, self::_opponentFor($match, $activeTeam), $importance, $focusPlayer)) {
			return 'match_scene';
		}
		if (class_exists('MatchContextCommentaryService') && MatchContextCommentaryService::wantsStory($match, $type, $activeTeam, self::_opponentFor($match, $activeTeam), $importance)) {
			return 'match_context';
		}
		if (class_exists('MatchIdentityEngineService') && MatchIdentityEngineService::wantsStory($match, $type, $activeTeam, self::_opponentFor($match, $activeTeam), $importance, $focusPlayer)) {
			return 'match_identity';
		}
		if ((string) $match->weatherType === 'rain' && ($importance >= 25 || SimulationHelper::getMagicNumber(1, 100) <= 8)) {
			return 'weather';
		}
		if ((int) $match->storyRunLength >= 4) {
			return 'dominance';
		}
		if ((int) $match->storyPressureLevel >= 2 && (int) $match->storyPressureTeamId === (int) $activeTeam->id) {
			return 'scene_pressure';
		}
		if ((int) $match->storyPressureTeamId > 0 && (int) $match->storyPressureTeamId !== (int) $activeTeam->id && (strpos($type, 'Pass_daneben') === false)) {
			return 'relief';
		}
		if (abs((int) $match->storyControlHome - (int) $match->storyControlGuest) >= 24 && SimulationHelper::getMagicNumber(1, 100) <= 30) {
			return 'control';
		}
		if ((int) $match->storyAttackStep >= 3 && (int) $match->storyAttackDanger >= 18) {
			return 'attack_scene';
		}
		if ($importance >= 45) {
			return 'highlight_build';
		}
		if ((string) $match->storyMatchCharacter !== '' && $minute >= 25 && SimulationHelper::getMagicNumber(1, 100) <= 8) {
			return 'match_character';
		}
		if ($minute >= 20 && $importance <= 8 && (int) $match->storyRunLength <= 2 && SimulationHelper::getMagicNumber(1, 100) <= 6) {
			return 'calm_phase';
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= 10) {
			return 'tactic';
		}
		return '';
	}

	private static function _playerMemoryWantsText(SimulationMatch $match, $focusPlayer, $actionType) {
		if (!$focusPlayer || !isset($focusPlayer->id)) {
			return false;
		}
		$pid = (int) $focusPlayer->id;
		if (!isset($match->storyPlayerMemory[$pid]) || !is_array($match->storyPlayerMemory[$pid])) {
			return false;
		}
		$m = $match->storyPlayerMemory[$pid];
		$minute = (int) $match->minute;
		if ($minute < 35) {
			return false;
		}
		if (strpos((string) $actionType, 'Pass_daneben') !== false && (int) $m['passes_failed'] >= 3) {
			return (SimulationHelper::getMagicNumber(1, 100) <= 55);
		}
		if ((strpos((string) $actionType, 'Zweikampf') !== false || strpos((string) $actionType, 'Duell') !== false) && (int) $m['duels'] >= 3) {
			return (SimulationHelper::getMagicNumber(1, 100) <= 45);
		}
		if ((strpos((string) $actionType, 'Torschuss') !== false || strpos((string) $actionType, 'Tor') !== false) && (int) $m['shots'] >= 2) {
			return (SimulationHelper::getMagicNumber(1, 100) <= 40);
		}
		return false;
	}

	private static function _privateDuelWantsText(SimulationMatch $match) {
		if (!isset($match->storyDuelMemory) || !is_array($match->storyDuelMemory)) {
			return false;
		}
		foreach ($match->storyDuelMemory as $duel) {
			if (isset($duel['count']) && (int) $duel['count'] >= 5 && isset($duel['last_minute']) && ((int) $match->minute - (int) $duel['last_minute']) <= 1) {
				return (SimulationHelper::getMagicNumber(1, 100) <= 55);
			}
		}
		return false;
	}

	private static function _canEmit(SimulationMatch $match, $group, $importance) {
		if (!isset($match->storyLastMinuteByGroup) || !is_array($match->storyLastMinuteByGroup)) {
			$match->storyLastMinuteByGroup = array();
		}
		$minute = (int) $match->minute;
		$globalGap = ($importance >= 60) ? 2 : 5;
		if ((int) $match->storyLastMinute > 0 && ($minute - (int) $match->storyLastMinute) < $globalGap) {
			return false;
		}
		$lastGroupMinute = isset($match->storyLastMinuteByGroup[$group]) ? (int) $match->storyLastMinuteByGroup[$group] : -99;
		$groupGap = ($group === 'goal_afterglow') ? 1 : (($group === 'tactic') ? 14 : (($group === 'player_memory' || $group === 'private_duel') ? 10 : (($group === 'relief') ? 7 : 8)));
		if (($minute - $lastGroupMinute) < $groupGap) {
			return false;
		}
		if ($group !== 'goal_afterglow' && $group !== 'stakes' && SimulationHelper::getMagicNumber(1, 100) <= 18) {
			return false;
		}
		if (class_exists('MatchEventPipelineService') && !MatchEventPipelineService::canEmitStoryGroup($match, $group, $importance)) {
			return false;
		}
		return true;
	}

	private static function _remember(SimulationMatch $match, $group) {
		if (!isset($match->storyLastMinuteByGroup) || !is_array($match->storyLastMinuteByGroup)) {
			$match->storyLastMinuteByGroup = array();
		}
		$match->storyLastMinute = (int) $match->minute;
		$match->storyLastMinuteByGroup[(string) $group] = (int) $match->minute;
	}

	private static function _goalAfterglow(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (class_exists('MatchSceneCommentaryService')) {
			$sceneText = MatchSceneCommentaryService::buildGoalStoryText($match, $team, $opponent);
			if (is_string($sceneText) && trim($sceneText) !== '') {
				return trim($sceneText);
			}
		}
		$minute = (int) $match->minute;
		if ($minute >= 85) {
			return 'Das Stadion hält den Atem an. Dieser Treffer verändert die Schlussphase komplett, ' . $opponent->name . ' muss jetzt alles nach vorne werfen.';
		}
		if (self::_hasStakes($match)) {
			return self::_stakes($match, $team, $opponent);
		}
		return 'Der Treffer verändert die Statik dieses Spiels. ' . $team->name . ' wirkt jetzt deutlich selbstbewusster, während ' . $opponent->name . ' eine Antwort finden muss.';
	}

	private static function _matchScene(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $focusPlayer = null) {
		if (class_exists('MatchSceneCommentaryService')) {
			$text = MatchSceneCommentaryService::buildStoryText($match, $actionType, $team, $opponent, $focusPlayer);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		return self::_attackScene($match, $team, $opponent, $focusPlayer);
	}

	private static function _latePressure(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$trailing = ((int) $match->homeTeam->getGoals() < (int) $match->guestTeam->getGoals()) ? $match->homeTeam : $match->guestTeam;
		$leading = ((int) $match->homeTeam->getGoals() > (int) $match->guestTeam->getGoals()) ? $match->homeTeam : $match->guestTeam;
		if ($trailing && (int) $team->id === (int) $trailing->id) {
			return $team->name . ' erhöht in der Schlussphase sichtbar das Risiko. Jeder Ball wird jetzt sofort nach vorne getragen.';
		}
		if ($leading && (int) $team->id === (int) $leading->id) {
			return $team->name . ' versucht, die Führung über die Zeit zu bringen. ' . $opponent->name . ' sucht immer hektischer nach der Lücke.';
		}
		return $team->name . ' spürt, dass hier noch etwas möglich ist. Die Partie kippt jetzt von Minute zu Minute stärker.';
	}

	private static function _dominance(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$danger = ((int) $team->id === (int) $match->homeTeam->id) ? (int) $match->storyDangerHome : (int) $match->storyDangerGuest;
		if ($danger >= 45) {
			return $team->name . ' schnürt ' . $opponent->name . ' jetzt tief in der eigenen Hälfte ein. Ein Treffer liegt förmlich in der Luft.';
		}
		return $team->name . ' kontrolliert diese Phase zunehmend. ' . $opponent->name . ' kommt kaum noch sauber aus der eigenen Hälfte.';
	}

	private static function _attackScene(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$steps = (int) $match->storyAttackStep;
		$danger = (int) $match->storyAttackDanger;
		$name = ($focusPlayer && isset($focusPlayer->name)) ? (string) $focusPlayer->name : '';
		$attackType = (string) $match->storySceneAttackType;
		if ($attackType === 'counter') {
			return 'Nach dem Ballgewinn schaltet ' . $team->name . ' blitzschnell um. ' . $opponent->name . ' muss jetzt im Rückwärtsgang verteidigen.';
		}
		if ($attackType === 'wing') {
			return $team->name . ' sucht erneut den Weg über den Flügel. Die Szene gewinnt Breite und der Strafraum füllt sich langsam.';
		}
		if ($attackType === 'center') {
			return 'Mit kurzen Pässen sucht ' . $team->name . ' die Lücke durch das Zentrum. ' . $opponent->name . ' muss eng verschieben.';
		}
		if ($attackType === 'distance') {
			return 'Da ist plötzlich Platz vor der Box. ' . $team->name . ' kann den Abschluss aus der zweiten Reihe vorbereiten.';
		}
		if ($attackType === 'set_piece') {
			return 'Jetzt ruht der Ball, und genau solche Momente können gefährlich werden. ' . $opponent->name . ' sortiert die Zuordnung.';
		}
		if ($danger >= 45) {
			return $team->name . ' verbindet jetzt mehrere Aktionen sauber miteinander. ' . $opponent->name . ' bekommt in dieser Szene keinen richtigen Zugriff.';
		}
		if ($name !== '') {
			return 'Die Szene läuft weiter über ' . $name . '. ' . $team->name . ' bleibt nach ' . $steps . ' Stationen am Ball und sucht die nächste Lücke.';
		}
		return 'Der Angriff bleibt lebendig. ' . $team->name . ' hält den Ball in der gefährlichen Zone und zwingt ' . $opponent->name . ' weiter zum Verschieben.';
	}

	private static function _scenePressure(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if ((int) $match->storySceneDanger >= 70) {
			return $team->name . ' schnürt den Gegner jetzt tief ein. Die Zuschauer werden lauter, weil sich die nächste große Chance andeutet.';
		}
		if ((int) $match->storyPressureLevel >= 4) {
			return $team->name . ' erhöht den Druck jetzt deutlich. ' . $opponent->name . ' findet kaum noch Entlastung.';
		}
		return $team->name . ' bleibt in dieser Phase dran. Der Führungstreffer liegt zwar noch nicht zwingend in der Luft, aber die Richtung ist klar.';
	}

	private static function _relief(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$match->storyPressureTeamId = 0;
		$match->storyPressureLevel = 0;
		if ((string) $team->tacticAtt === 'counter' || !empty($team->counterattacks)) {
			return 'Endlich kann ' . $team->name . ' einmal durchschnaufen. Der Ballgewinn öffnet sogar Raum für einen schnellen Gegenstoß.';
		}
		return $team->name . ' verschafft sich mit dieser Aktion etwas Luft. ' . $opponent->name . ' muss den nächsten Druckmoment neu aufbauen.';
	}

	private static function _control(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$homeControl = (int) $match->storyControlHome;
		$guestControl = (int) $match->storyControlGuest;
		$controlTeam = ($homeControl >= $guestControl) ? $match->homeTeam : $match->guestTeam;
		$otherTeam = ((int) $controlTeam->id === (int) $match->homeTeam->id) ? $match->guestTeam : $match->homeTeam;
		if ($controlTeam && $otherTeam) {
			return $controlTeam->name . ' kontrolliert derzeit das Spielgeschehen. ' . $otherTeam->name . ' findet aktuell kaum Zugriff auf die entscheidenden Zonen.';
		}
		return $team->name . ' bekommt immer mehr Kontrolle, während ' . $opponent->name . ' reagieren muss.';
	}

	private static function _turningPoint(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType) {
		$type = (string) $actionType;
		if (strpos($type, 'Karte_rot') !== false) {
			return 'Das ist ein echter Wendepunkt. Mit einem Mann weniger wird die Aufgabe für ' . $team->name . ' jetzt deutlich komplizierter.';
		}
		if (strpos($type, 'Elfmeter') !== false) {
			return 'Plötzlich steht dieses Spiel an einem Kipppunkt. Ein Elfmeter kann die gesamte Statik der Partie verändern.';
		}
		if (strpos($type, 'Verletzung') !== false) {
			return 'Diese Verletzung reißt spürbar Rhythmus aus dem Spiel. ' . $team->name . ' muss sich jetzt neu sortieren.';
		}
		return 'Diese Szene verändert den Rhythmus der Partie. Beide Mannschaften müssen jetzt neu reagieren.';
	}

	private static function _privateDuel(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (!isset($match->storyDuelMemory) || !is_array($match->storyDuelMemory)) {
			return '';
		}
		foreach ($match->storyDuelMemory as $duel) {
			if (isset($duel['count'], $duel['player'], $duel['opponent']) && (int) $duel['count'] >= 5) {
				return 'Heute liefern sich ' . $duel['player'] . ' und ' . $duel['opponent'] . ' ein echtes Privatduell. Schon zum fünften Mal treffen beide direkt aufeinander.';
			}
		}
		return '';
	}

	private static function _calmPhase(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if ((int) $match->minute >= 60) {
			return 'Die Partie nimmt sich gerade eine kurze Pause. Beide Mannschaften ordnen sich neu, bevor die Schlussphase beginnt.';
		}
		return 'Das Spiel hat sich inzwischen etwas beruhigt. ' . $team->name . ' und ' . $opponent->name . ' neutralisieren sich im Moment vor allem im Mittelfeld.';
	}

	private static function _matchCharacter(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		switch ((string) $match->storyMatchCharacter) {
			case 'torfestival':
				return 'Dieses Spiel kennt kaum Pausen. Jeder Angriff kann hier sofort wieder gefährlich werden.';
			case 'drama':
				return 'Die Bedeutung dieses Spiels ist jetzt in jeder Aktion spürbar. Niemand will den entscheidenden Fehler machen.';
			case 'open_match':
				return 'Das ist inzwischen ein offenes Spiel. Beide Mannschaften finden Räume, beide wirken jederzeit gefährlich.';
			case 'midfield_battle':
				return 'Vieles spielt sich im Zentrum ab. Jeder Meter Raum ist hart umkämpft, klare Chancen bleiben selten.';
			case 'pressure_game':
				return $team->name . ' prägt gerade den Charakter dieser Partie. ' . $opponent->name . ' muss viel Arbeit gegen den Ball leisten.';
		}
		return '';
	}

	private static function _playerMemory(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer, $actionType) {
		if (!$focusPlayer || !isset($focusPlayer->id) || !isset($focusPlayer->name)) {
			return '';
		}
		$pid = (int) $focusPlayer->id;
		$m = isset($match->storyPlayerMemory[$pid]) ? $match->storyPlayerMemory[$pid] : array();
		$name = (string) $focusPlayer->name;
		if (strpos((string) $actionType, 'Pass_daneben') !== false && isset($m['passes_failed']) && (int) $m['passes_failed'] >= 3) {
			return 'Schon wieder steht ' . $name . ' im Mittelpunkt einer unsauberen Aktion. Das ist heute bereits der dritte auffällige Fehlpass.';
		}
		if ((strpos((string) $actionType, 'Zweikampf') !== false || strpos((string) $actionType, 'Duell') !== false) && isset($m['duels']) && (int) $m['duels'] >= 3) {
			return $name . ' ist in diesen Zweikämpfen inzwischen ein wiederkehrender Faktor. Genau solche Duelle bestimmen den Rhythmus dieser Partie.';
		}
		if ((strpos((string) $actionType, 'Torschuss') !== false || strpos((string) $actionType, 'Tor') !== false) && isset($m['shots']) && (int) $m['shots'] >= 2) {
			return $name . ' taucht erneut in Tornähe auf. Man merkt, dass ' . $team->name . ' ihn bewusst in diese Abschlussräume bringen will.';
		}
		return '';
	}

	private static function _tactic(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (class_exists('MatchTacticCommentaryService')) {
			$text = MatchTacticCommentaryService::buildStoryText($match, $team, $opponent);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		if ((int) $team->pressAtt >= 2 || (int) $team->pressMid >= 2) {
			return 'Das hohe Pressing von ' . $team->name . ' sorgt für Probleme im Aufbau von ' . $opponent->name . '.';
		}
		if ((string) $team->tacticAtt === 'counter' || !empty($team->counterattacks)) {
			return $team->name . ' überlässt dem Gegner phasenweise den Ball und lauert auf schnelle Umschaltmomente.';
		}
		if ((string) $team->tacticAtt === 'wings' || (string) $team->tacticMid === 'wide_play') {
			return $team->name . ' sucht immer wieder den Weg über die Außenbahnen und zieht das Spiel breit.';
		}
		if ((string) $team->tacticMid === 'short_passing') {
			return $team->name . ' lässt den Ball geduldig durch die eigenen Reihen laufen und wartet auf die Lücke.';
		}
		if (!empty($team->longPasses) || (string) $team->tacticMid === 'long_balls') {
			return $team->name . ' sucht früh den langen Ball hinter die letzte Linie.';
		}
		return $team->name . ' passt die Abstände besser an und bekommt mehr Kontrolle im Zentrum.';
	}

	private static function _weather(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (class_exists('MatchWeatherCommentaryService')) {
			$text = MatchWeatherCommentaryService::buildStoryText($match);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		if ((string) $match->weatherType === 'rain') {
			if ((int) $match->minute >= 70) {
				return 'Der Regen macht den Platz jetzt schwer bespielbar. Die Beine werden müder, jeder erste Kontakt zählt.';
			}
			return 'Der nasse Rasen verändert das Spiel. Pässe werden schneller, Ballannahmen unsauberer und zweite Bälle wichtiger.';
		}
		if ((int) $match->weatherWindKmh >= 30) {
			return 'Der Wind beeinflusst die Flugbahn sichtbar. Hohe Bälle sind in dieser Phase schwer einzuschätzen.';
		}
		return '';
	}

	private static function _stakes(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (class_exists('MatchContextCommentaryService')) {
			$text = MatchContextCommentaryService::buildStoryText($match, 'stakes', $team, $opponent);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		if (!empty($match->stakesTitleRace)) {
			return 'Mit diesem Ergebnis wäre ' . $team->name . ' im Titelrennen einen großen Schritt weiter. Jede Aktion bekommt jetzt zusätzliches Gewicht.';
		}
		if (!empty($match->stakesPromotionRace)) {
			return 'In dieser Phase geht es nicht nur um drei Punkte. ' . $team->name . ' spürt die Bedeutung im Aufstiegsrennen.';
		}
		if (!empty($match->stakesRelegationRace)) {
			return 'Der Druck im Abstiegskampf ist spürbar. Ein Gegentor könnte hier die ganze Rechnung verändern.';
		}
		if ((string) $match->cupName !== '') {
			return 'Im Pokal zählt jeder Moment doppelt. ' . $team->name . ' wirkt entschlossen, diese Chance nicht verstreichen zu lassen.';
		}
		return '';
	}

	private static function _mentality(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $focusPlayer = null) {
		if (class_exists('MatchMentalityCommentaryService')) {
			$text = MatchMentalityCommentaryService::buildStoryText($match, $actionType, $team, $opponent, $focusPlayer);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		return '';
	}

	private static function _longTermNarrative(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $focusPlayer = null) {
		if (class_exists('MatchLongTermNarrativeCommentaryService')) {
			$text = MatchLongTermNarrativeCommentaryService::buildStoryText($match, $actionType, $team, $opponent, $focusPlayer);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		return '';
	}

	private static function _matchIdentity(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $focusPlayer = null) {
		if (class_exists('MatchIdentityEngineService')) {
			$text = MatchIdentityEngineService::buildStoryText($match, $actionType, $team, $opponent, $focusPlayer);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		return '';
	}

	private static function _matchContext(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $focusPlayer = null) {
		if (class_exists('MatchContextCommentaryService')) {
			$text = MatchContextCommentaryService::buildStoryText($match, $actionType, $team, $opponent, $focusPlayer);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		return '';
	}

	private static function _dynamicNarrative(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $focusPlayer = null) {
		if (class_exists('MatchNarrativeCommentaryService')) {
			$text = MatchNarrativeCommentaryService::buildStoryText($match, $actionType, $team, $opponent, $focusPlayer);
			if (is_string($text) && trim($text) !== '') {
				return trim($text);
			}
		}
		return '';
	}

	private static function _highlightBuild(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$name = ($focusPlayer && isset($focusPlayer->name)) ? (string) $focusPlayer->name : '';
		if ($name !== '') {
			return $team->name . ' spürt die Chance. ' . $name . ' ist jetzt immer wieder im Zentrum der gefährlichen Szenen.';
		}
		return $team->name . ' erhöht den Druck. ' . $opponent->name . ' wackelt, aber fällt noch nicht.';
	}

	private static function _hasStakes(SimulationMatch $match) {
		return !empty($match->stakesTitleRace)
			|| !empty($match->stakesPromotionRace)
			|| !empty($match->stakesRelegationRace)
			|| (string) $match->cupName !== '';
	}

	private static function _opponentFor(SimulationMatch $match, SimulationTeam $team) {
		if ((int) $team->id === (int) $match->homeTeam->id) {
			return $match->guestTeam;
		}
		return $match->homeTeam;
	}
}
