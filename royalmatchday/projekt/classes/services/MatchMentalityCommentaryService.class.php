<?php

/**
 * Emotion, psychology and match mentality layer for Match Commentary Engine V2.
 *
 * This service does not decide match results. It observes score, pressure,
 * morale, player confidence and recurring mistakes to make the commentary
 * explain how a team or player feels inside the match.
 */
class MatchMentalityCommentaryService {

	public static function track(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $focusPlayer = null) {
		self::_ensure($match);
		$opponent = self::_opponentFor($match, $activeTeam);
		if (!$opponent) {
			return;
		}
		self::_trackTeam($match, $activeTeam, $opponent, $actionType, true);
		self::_trackTeam($match, $opponent, $activeTeam, $actionType, false);
		self::_trackPlayer($match, $focusPlayer, $actionType);
	}

	public static function wantsStory(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance, $focusPlayer = null) {
		self::_ensure($match);
		$teamKey = self::_teamKey($team);
		$teamState = isset($match->storyMentalityMemory['teams'][$teamKey]) ? $match->storyMentalityMemory['teams'][$teamKey] : array();
		$minute = (int) $match->minute;
		$type = (string) $actionType;

		if (self::_isGoalAction($type)) {
			return true;
		}
		if ($minute >= 75 && abs((int) $match->homeTeam->getGoals() - (int) $match->guestTeam->getGoals()) <= 1 && self::_contextImportance($match) >= 65) {
			return SimulationHelper::getMagicNumber(1, 100) <= 42;
		}
		if (isset($teamState['state']) && in_array($teamState['state'], array('nervoes', 'frustriert', 'verzweifelt', 'euphorisch'))) {
			return SimulationHelper::getMagicNumber(1, 100) <= 34;
		}
		if ($focusPlayer && self::_playerWantsText($match, $focusPlayer, $type)) {
			return true;
		}
		if ((int) $importance >= 45 && SimulationHelper::getMagicNumber(1, 100) <= 22) {
			return true;
		}
		return false;
	}

	public static function buildStoryText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		self::_ensure($match);
		$type = (string) $actionType;
		$group = self::_storyGroup($match, $type, $team, $opponent, $focusPlayer);
		if ($group === '' || !self::_canSpeak($match, 'story_' . $group, self::_cooldown($group))) {
			return '';
		}
		$text = self::_textForGroup($match, $type, $team, $opponent, $focusPlayer, $group);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'story_' . $group);
		return trim($text);
	}

	public static function buildActionText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		self::_ensure($match);
		$type = (string) $actionType;
		$group = self::_actionGroup($match, $type, $team, $opponent, $focusPlayer);
		if ($group === '' || !self::_canSpeak($match, 'action_' . $group, self::_cooldown($group) + 3)) {
			return '';
		}
		$chance = self::_actionChance($match, $type, $group, $focusPlayer);
		if (SimulationHelper::getMagicNumber(1, 100) > $chance) {
			return '';
		}
		$text = self::_textForGroup($match, $type, $team, $opponent, $focusPlayer, $group);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'action_' . $group);
		return trim($text);
	}

	private static function _ensure(SimulationMatch $match) {
		if (!isset($match->storyMentalityMemory) || !is_array($match->storyMentalityMemory)) {
			$match->storyMentalityMemory = array();
		}
		if (!isset($match->storyMentalityMemory['teams']) || !is_array($match->storyMentalityMemory['teams'])) {
			$match->storyMentalityMemory['teams'] = array();
		}
		if (!isset($match->storyMentalityMemory['players']) || !is_array($match->storyMentalityMemory['players'])) {
			$match->storyMentalityMemory['players'] = array();
		}
		if (!isset($match->storyMentalityLastMinuteByGroup) || !is_array($match->storyMentalityLastMinuteByGroup)) {
			$match->storyMentalityLastMinuteByGroup = array();
		}
	}

	private static function _trackTeam(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType, $isActive) {
		$key = self::_teamKey($team);
		if (!isset($match->storyMentalityMemory['teams'][$key]) || !is_array($match->storyMentalityMemory['teams'][$key])) {
			$match->storyMentalityMemory['teams'][$key] = array(
				'name' => (string) $team->name,
				'state' => 'konzentriert',
				'belief' => 50,
				'nervousness' => 20,
				'frustration' => 0,
				'euphoria' => 0,
				'actions' => 0,
				'shots' => 0,
				'failed' => 0,
				'goals_for' => (int) $team->getGoals(),
				'goals_against' => (int) $opponent->getGoals(),
				'max_deficit' => 0,
				'last_goal_for_minute' => 0,
				'last_goal_against_minute' => 0
			);
		}
		$m = $match->storyMentalityMemory['teams'][$key];
		$type = (string) $actionType;
		$goalsFor = (int) $team->getGoals();
		$goalsAgainst = (int) $opponent->getGoals();
		$diff = $goalsFor - $goalsAgainst;
		$m['actions'] = (int) $m['actions'] + ($isActive ? 1 : 0);
		$m['max_deficit'] = max((int) $m['max_deficit'], max(0, 0 - $diff));

		if ($isActive && (strpos($type, 'Torschuss') !== false || self::_isGoalAction($type))) {
			$m['shots'] = (int) $m['shots'] + 1;
		}
		if ($isActive && (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false || strpos($type, 'Fehler') !== false)) {
			$m['failed'] = (int) $m['failed'] + 1;
			$m['frustration'] = min(100, (int) $m['frustration'] + 6);
			$m['nervousness'] = min(100, (int) $m['nervousness'] + 3);
		}
		if ($goalsFor > (int) $m['goals_for']) {
			$m['last_goal_for_minute'] = (int) $match->minute;
			$m['euphoria'] = min(100, (int) $m['euphoria'] + 32);
			$m['belief'] = min(100, (int) $m['belief'] + 24);
			$m['frustration'] = max(0, (int) $m['frustration'] - 18);
		}
		if ($goalsAgainst > (int) $m['goals_against']) {
			$m['last_goal_against_minute'] = (int) $match->minute;
			$m['nervousness'] = min(100, (int) $m['nervousness'] + 20);
			$m['frustration'] = min(100, (int) $m['frustration'] + 14);
			$m['belief'] = max(0, (int) $m['belief'] - 14);
		}

		$m['goals_for'] = $goalsFor;
		$m['goals_against'] = $goalsAgainst;
		$m['belief'] = self::_teamBelief($match, $team, $m, $diff);
		$m['state'] = self::_mentalState($match, $team, $m, $diff);
		$m['last_minute'] = (int) $match->minute;
		$match->storyMentalityMemory['teams'][$key] = $m;
	}

	private static function _trackPlayer(SimulationMatch $match, $player, $actionType) {
		if (!$player || !isset($player->id)) {
			return;
		}
		$key = (int) $player->id;
		if (!isset($match->storyMentalityMemory['players'][$key]) || !is_array($match->storyMentalityMemory['players'][$key])) {
			$match->storyMentalityMemory['players'][$key] = array(
				'name' => isset($player->name) ? (string) $player->name : '',
				'confidence' => isset($player->confidenceEffective) ? (int) $player->confidenceEffective : 50,
				'nerves' => isset($player->nervesStrength) ? (int) $player->nervesStrength : 50,
				'satisfaction' => isset($player->strengthSatisfaction) ? (int) $player->strengthSatisfaction : 50,
				'actions' => 0,
				'failed' => 0,
				'shots' => 0,
				'goals' => 0,
				'big_chances' => 0,
				'frustration' => 0,
				'presence' => 0,
				'last_minute' => 0
			);
		}
		$m = $match->storyMentalityMemory['players'][$key];
		$type = (string) $actionType;
		$m['actions'] = (int) $m['actions'] + 1;
		$m['last_minute'] = (int) $match->minute;
		if (self::_isGoalAction($type)) {
			$m['goals'] = (int) $m['goals'] + 1;
			$m['presence'] = min(100, (int) $m['presence'] + 24);
			$m['frustration'] = max(0, (int) $m['frustration'] - 22);
		}
		if (strpos($type, 'Torschuss') !== false) {
			$m['shots'] = (int) $m['shots'] + 1;
			$m['presence'] = min(100, (int) $m['presence'] + 8);
			if (!self::_isGoalAction($type)) {
				$m['frustration'] = min(100, (int) $m['frustration'] + 8);
			}
		}
		if (!empty($match->tickerBigChance)) {
			$m['big_chances'] = (int) $m['big_chances'] + 1;
			if (!self::_isGoalAction($type)) {
				$m['frustration'] = min(100, (int) $m['frustration'] + 14);
			}
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false || strpos($type, 'Fehler') !== false) {
			$m['failed'] = (int) $m['failed'] + 1;
			$m['frustration'] = min(100, (int) $m['frustration'] + 7);
		}
		$match->storyMentalityMemory['players'][$key] = $m;
	}

	private static function _teamBelief(SimulationMatch $match, SimulationTeam $team, array $m, $diff) {
		$belief = 48 + (int) round(((int) $team->morale) / 4) + (int) round(((int) $team->momentum) / 3);
		$belief += max(-28, min(28, (int) $diff * 13));
		if ((int) $match->storyPressureTeamId === (int) $team->id) {
			$belief += min(16, (int) $match->storyPressureLevel * 3);
		}
		if ((int) $m['euphoria'] > 40) {
			$belief += 8;
		}
		if ((int) $m['frustration'] > 55) {
			$belief -= 10;
		}
		return max(0, min(100, $belief));
	}

	private static function _mentalState(SimulationMatch $match, SimulationTeam $team, array $m, $diff) {
		$minute = (int) $match->minute;
		$belief = (int) $m['belief'];
		$frustration = (int) $m['frustration'];
		$nervousness = (int) $m['nervousness'];
		if ((int) $m['last_goal_for_minute'] > 0 && ($minute - (int) $m['last_goal_for_minute']) <= 4) {
			return ($minute >= 80 || self::_contextImportance($match) >= 70) ? 'euphorisch' : 'selbstbewusst';
		}
		if ($diff < 0 && $minute >= 75 && self::_hasStakes($match)) {
			return ((int) $team->morale >= 65 || $belief >= 48) ? 'entschlossen' : 'verzweifelt';
		}
		if ($diff < 0 && ($frustration >= 55 || $nervousness >= 58)) {
			return 'frustriert';
		}
		if ($diff > 0 && $minute >= 78 && self::_contextImportance($match) >= 65) {
			return ($nervousness >= 50) ? 'nervoes' : 'konzentriert';
		}
		if ($belief >= 78) {
			return 'selbstbewusst';
		}
		if ($belief >= 62 && $diff >= 0) {
			return 'mutig';
		}
		if ($nervousness >= 62) {
			return 'nervoes';
		}
		if ($frustration >= 68) {
			return 'frustriert';
		}
		if ($belief <= 32) {
			return 'unsicher';
		}
		return 'konzentriert';
	}

	private static function _storyGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$type = (string) $actionType;
		if (self::_isGoalAction($type)) {
			return 'goal_emotion';
		}
		if ($focusPlayer && self::_playerWantsText($match, $focusPlayer, $type)) {
			return 'player_mind';
		}
		$state = self::_teamState($match, $team);
		if ((int) $match->minute >= 76 && self::_hasStakes($match)) {
			return 'pressure_mind';
		}
		if ($state !== '') {
			return 'state_' . $state;
		}
		return '';
	}

	private static function _actionGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$type = (string) $actionType;
		if ($focusPlayer && self::_playerWantsText($match, $focusPlayer, $type)) {
			return 'player_mind';
		}
		$state = self::_teamState($match, $team);
		if (self::_isGoalAction($type)) {
			return 'goal_emotion';
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'Fehler') !== false) {
			return ($state === 'nervoes' || $state === 'unsicher') ? 'nervous_error' : 'frustration';
		}
		if ((strpos($type, 'Torschuss') !== false || !empty($match->tickerBigChance)) && ((int) $match->minute >= 70 || self::_contextImportance($match) >= 70)) {
			return 'pressure_mind';
		}
		if ($state === 'selbstbewusst' || $state === 'mutig' || $state === 'euphorisch') {
			return 'belief';
		}
		return '';
	}

	private static function _textForGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer, $group) {
		$teamName = (string) $team->name;
		$opponentName = (string) $opponent->name;
		switch ($group) {
			case 'goal_emotion':
				if ((int) $match->minute >= 84 && self::_hasStakes($match)) {
					return 'Jetzt bricht die Emotion aus. ' . $teamName . ' spürt, dass dieser Treffer weit mehr sein kann als nur ein Tor in diesem Spiel.';
				}
				return 'Die Körpersprache verändert sich sofort. ' . $teamName . ' wirkt mit einem Schlag gelöster, während ' . $opponentName . ' diesen Rückschlag erst einmal verdauen muss.';
			case 'player_mind':
				return self::_playerText($match, $focusPlayer, $actionType);
			case 'pressure_mind':
				if ((int) $team->getGoals() < (int) $opponent->getGoals()) {
					return 'Der Druck ist jetzt in jeder Bewegung zu sehen. ' . $teamName . ' muss mehr riskieren, ohne dabei die Kontrolle komplett zu verlieren.';
				}
				return 'Jeder Ballkontakt wiegt nun schwer. ' . $teamName . ' versucht, die Nerven zu behalten, während ' . $opponentName . ' auf den einen Fehler wartet.';
			case 'nervous_error':
				return 'Die Unsicherheit ist spürbar. Bei ' . $teamName . ' wirkt die nächste Aktion etwas zu hektisch, und genau daraus schöpft ' . $opponentName . ' neuen Mut.';
			case 'frustration':
				return 'Langsam verrät die Körpersprache Frust. ' . $teamName . ' bekommt die guten Ansätze im Moment nicht sauber zu Ende gespielt.';
			case 'belief':
				return 'Mit jeder gelungenen Aktion wirkt ' . $teamName . ' selbstbewusster. Die Mannschaft traut sich jetzt deutlich mehr zu.';
			case 'state_unsicher':
				return 'Von der gewohnten Sicherheit ist bei ' . $teamName . ' momentan wenig zu sehen. Selbst einfache Aktionen wirken gerade nicht selbstverständlich.';
			case 'state_nervoes':
				return 'Die Nervosität ist bei ' . $teamName . ' inzwischen greifbar. ' . $opponentName . ' merkt das und bleibt sofort dran.';
			case 'state_mutig':
				return $teamName . ' glaubt jetzt spürbar an die eigene Chance. Die Mannschaft tritt mit jedem gewonnenen Ball mutiger auf.';
			case 'state_selbstbewusst':
				return $teamName . ' wirkt mittlerweile richtig selbstbewusst. Die Spieler fordern die Bälle und suchen aktiv den nächsten Weg nach vorne.';
			case 'state_frustriert':
				return 'Bei ' . $teamName . ' macht sich Frust breit. Mehrere Szenen liefen zuletzt nicht so, wie sie geplant waren.';
			case 'state_verzweifelt':
				return $teamName . ' wirft jetzt vieles nach vorne, aber die Aktionen wirken zunehmend verzweifelt. Die Ordnung darf dabei nicht komplett verloren gehen.';
			case 'state_euphorisch':
				return 'Jetzt glaubt bei ' . $teamName . ' plötzlich fast jeder an den nächsten großen Moment. Die Energie im Spiel hat sich deutlich verändert.';
			case 'state_entschlossen':
				return 'Trotz der Situation bleibt ' . $teamName . ' entschlossen. Niemand wirkt bereit, dieses Spiel einfach aus der Hand zu geben.';
			case 'state_konzentriert':
				return $teamName . ' bleibt auch in dieser Phase erstaunlich ruhig. Die Mannschaft versucht, den emotionalen Pegel unter Kontrolle zu halten.';
		}
		return '';
	}

	private static function _playerText(SimulationMatch $match, $player, $actionType) {
		if (!$player || !isset($player->id)) {
			return '';
		}
		$key = (int) $player->id;
		$m = isset($match->storyMentalityMemory['players'][$key]) ? $match->storyMentalityMemory['players'][$key] : array();
		$name = isset($player->name) ? (string) $player->name : 'Der Spieler';
		$confidence = isset($m['confidence']) ? (int) $m['confidence'] : (isset($player->confidenceEffective) ? (int) $player->confidenceEffective : 50);
		$nerves = isset($m['nerves']) ? (int) $m['nerves'] : (isset($player->nervesStrength) ? (int) $player->nervesStrength : 50);
		$frustration = isset($m['frustration']) ? (int) $m['frustration'] : 0;
		$type = (string) $actionType;
		if ($frustration >= 45 && (strpos($type, 'Torschuss') !== false || !empty($match->tickerBigChance))) {
			return $name . ' schüttelt nur noch den Kopf. Heute scheint ihm in den entscheidenden Momenten immer wieder eine Kleinigkeit zu fehlen.';
		}
		if ((int) $match->minute >= 75 && $nerves >= 75) {
			return $name . ' bleibt trotz des Drucks erstaunlich ruhig. Genau solche Momente zeigen, wie nervenstark er ist.';
		}
		if ((int) $match->minute >= 75 && $nerves <= 35) {
			return $name . ' wirkt in dieser Phase angespannt. Jeder Ballkontakt wiegt jetzt sichtbar schwer.';
		}
		if ($confidence >= 78) {
			return $name . ' fordert sofort wieder den Ball. Er wirkt heute extrem präsent und traut sich auch schwierige Lösungen zu.';
		}
		if ($confidence <= 35 || $frustration >= 35) {
			return $name . ' entscheidet sich erneut für die sichere Lösung. Momentan fehlt ihm ein wenig der Mut für das Risiko.';
		}
		return '';
	}

	private static function _playerWantsText(SimulationMatch $match, $player, $actionType) {
		if (!$player || !isset($player->id)) {
			return false;
		}
		$key = (int) $player->id;
		if (!isset($match->storyMentalityMemory['players'][$key]) || !is_array($match->storyMentalityMemory['players'][$key])) {
			return false;
		}
		$m = $match->storyMentalityMemory['players'][$key];
		$type = (string) $actionType;
		if ((int) $m['frustration'] >= 42 && (strpos($type, 'Torschuss') !== false || strpos($type, 'Pass_daneben') !== false || !empty($match->tickerBigChance))) {
			return SimulationHelper::getMagicNumber(1, 100) <= 58;
		}
		if ((int) $match->minute >= 75 && ((int) $m['nerves'] >= 75 || (int) $m['nerves'] <= 35)) {
			return SimulationHelper::getMagicNumber(1, 100) <= 45;
		}
		if ((int) $m['confidence'] >= 82 && (int) $m['actions'] >= 3) {
			return SimulationHelper::getMagicNumber(1, 100) <= 25;
		}
		return false;
	}

	private static function _teamState(SimulationMatch $match, SimulationTeam $team) {
		$key = self::_teamKey($team);
		if (!isset($match->storyMentalityMemory['teams'][$key]['state'])) {
			return '';
		}
		return (string) $match->storyMentalityMemory['teams'][$key]['state'];
	}

	private static function _actionChance(SimulationMatch $match, $actionType, $group, $focusPlayer = null) {
		$chance = 18;
		if ($group === 'player_mind') $chance += 24;
		if ($group === 'goal_emotion') $chance += 52;
		if ($group === 'pressure_mind') $chance += 22;
		if ((int) $match->minute >= 75) $chance += 12;
		if (self::_contextImportance($match) >= 70) $chance += 10;
		return max(8, min(72, $chance));
	}

	private static function _canSpeak(SimulationMatch $match, $group, $cooldown) {
		$minute = (int) $match->minute;
		$last = isset($match->storyMentalityLastMinuteByGroup[$group]) ? (int) $match->storyMentalityLastMinuteByGroup[$group] : -99;
		return (($minute - $last) >= (int) $cooldown);
	}

	private static function _remember(SimulationMatch $match, $group) {
		$match->storyMentalityLastMinuteByGroup[$group] = (int) $match->minute;
	}

	private static function _cooldown($group) {
		if ($group === 'goal_emotion') return 1;
		if ($group === 'player_mind') return 10;
		if ($group === 'pressure_mind') return 7;
		return 12;
	}

	private static function _teamKey(SimulationTeam $team) {
		return 'team_' . (int) $team->id;
	}

	private static function _opponentFor(SimulationMatch $match, SimulationTeam $team) {
		if ((int) $team->id === (int) $match->homeTeam->id) {
			return $match->guestTeam;
		}
		if ((int) $team->id === (int) $match->guestTeam->id) {
			return $match->homeTeam;
		}
		return null;
	}

	private static function _contextImportance(SimulationMatch $match) {
		if (class_exists('MatchContextCommentaryService')) {
			return MatchContextCommentaryService::importanceScore($match);
		}
		return self::_hasStakes($match) ? 75 : 40;
	}

	private static function _hasStakes(SimulationMatch $match) {
		return !empty($match->stakesTitleRace)
			|| !empty($match->stakesPromotionRace)
			|| !empty($match->stakesRelegationRace)
			|| !empty($match->isDerby)
			|| trim((string) $match->cupName) !== '';
	}

	private static function _isGoalAction($actionType) {
		$type = (string) $actionType;
		return $type === 'Tor'
			|| strpos($type, 'Tor_') === 0
			|| strpos($type, 'Eigentor') !== false
			|| $type === 'Elfmeter_erfolg'
			|| $type === 'Freistoss_treffer';
	}
}
