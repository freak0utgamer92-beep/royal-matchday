<?php

/**
 * Chapter 10: dynamic attack chains and match scenes.
 *
 * This layer turns the existing action stream into persistent scene records:
 * phase chain, player chain, attack type, danger, outcome and goal cause.
 */
class MatchSceneCommentaryService {

	public static function track(SimulationMatch $match, SimulationTeam $team, $actionType, $focusPlayer = null) {
		self::_prepare($match);
		$scene = self::_current($match, $team);
		$type = (string) $actionType;
		$minute = (int) $match->minute;
		$phase = self::_phaseFor($type, $match);

		$scene['end_minute'] = $minute;
		$scene['end_zone'] = self::_zone($match);
		$scene['danger_score'] = max((int) $scene['danger_score'], (int) $match->storySceneDanger);
		$scene['attack_type'] = self::_attackType($match, $team, $type, $scene);
		$scene['outcome'] = self::_outcome($type);
		$scene['actions'][] = $type;
		$scene['phases'][] = $phase;
		$scene['phases'] = array_values(array_unique($scene['phases']));
		$scene['player_chain'] = self::_appendPlayer($scene['player_chain'], $focusPlayer, $type, $phase, $minute);
		$scene['highlight'] = self::_isHighlight($scene, $type, $match);

		if ($scene['outcome'] === 'goal') {
			$scene['goal_cause'] = self::_goalCause($scene, $type);
			$match->storyLastGoalCause = array(
				'scene_id' => (int) $scene['scene_id'],
				'minute' => $minute,
				'team_id' => (int) $team->id,
				'team_name' => (string) $team->name,
				'cause' => (string) $scene['goal_cause'],
				'attack_type' => (string) $scene['attack_type'],
				'players' => self::_playerNames($scene),
				'summary' => self::_goalSummary($scene, $team)
			);
		}

		if (count($scene['actions']) > 24) {
			$scene['actions'] = array_slice($scene['actions'], -24);
		}
		if (count($scene['player_chain']) > 16) {
			$scene['player_chain'] = array_slice($scene['player_chain'], -16);
		}
		$match->storyCurrentScene = $scene;

		if (self::_shouldArchive($scene)) {
			self::_archive($match, $scene);
		}
	}

	public static function wantsStory(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance, $focusPlayer = null) {
		if (!isset($match->storyCurrentScene) || !is_array($match->storyCurrentScene) || !count($match->storyCurrentScene)) {
			return false;
		}
		$scene = $match->storyCurrentScene;
		$type = (string) $actionType;
		$actions = isset($scene['actions']) && is_array($scene['actions']) ? count($scene['actions']) : 0;
		$danger = isset($scene['danger_score']) ? (int) $scene['danger_score'] : 0;
		if (self::_isGoal($type) || ((int) $importance >= 80 && $actions >= 3)) {
			return true;
		}
		if ($actions >= 6 && $danger >= 35) {
			return self::_canSpeak($match, 'long_scene', 6);
		}
		if ($danger >= 60 && $actions >= 4) {
			return self::_canSpeak($match, 'danger_scene', 4);
		}
		if (self::_phaseFor($type, $match) === 'followup' && $actions >= 4) {
			return self::_canSpeak($match, 'followup_scene', 5);
		}
		return false;
	}

	public static function buildStoryText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$scene = isset($match->storyCurrentScene) && is_array($match->storyCurrentScene) ? $match->storyCurrentScene : array();
		if (!count($scene)) {
			return '';
		}
		if (self::_isGoal($actionType)) {
			return self::buildGoalStoryText($match, $team, $opponent);
		}
		$type = isset($scene['attack_type']) ? (string) $scene['attack_type'] : 'build_up';
		$players = self::_playerNames($scene);
		$main = count($players) ? $players[0] : (($focusPlayer && isset($focusPlayer->name)) ? (string) $focusPlayer->name : '');
		$second = count($players) > 1 ? $players[1] : '';
		$danger = isset($scene['danger_score']) ? (int) $scene['danger_score'] : 0;

		if ($danger >= 70) {
			return $team->name . ' baut hier eine richtig gefährliche Szene auf. Der Ball bleibt heiß, ' . $opponent->name . ' bekommt die Situation nicht sauber beruhigt.';
		}
		if ($type === 'counter') {
			return 'Kaum ist der Ball gewonnen, schaltet ' . $team->name . ' blitzschnell um. ' . ($main !== '' ? $main . ' treibt die Szene sofort nach vorne.' : 'Der Blick geht sofort in die Tiefe.');
		}
		if ($type === 'wing') {
			return 'Erneut sucht ' . $team->name . ' den Weg über den Flügel. ' . ($main !== '' ? $main . ' gibt der Szene Breite und Tempo.' : 'Die Außenbahn wird jetzt zur gefährlichen Zone.');
		}
		if ($type === 'center') {
			return $team->name . ' kombiniert sich mit kurzen Pässen durch das Zentrum. ' . ($second !== '' ? 'Über ' . $main . ' und ' . $second . ' entsteht Raum zwischen den Linien.' : 'Die Abwehr muss eng verschieben.');
		}
		if ($type === 'set_piece') {
			return 'Ruhende Bälle bleiben in dieser Phase gefährlich. ' . $team->name . ' bringt wieder viele Spieler in die entscheidenden Räume.';
		}
		if ($type === 'distance') {
			return 'Da öffnet sich kurz eine Lücke für den Abschluss. ' . $opponent->name . ' steht tief, aber der zweite Ball bleibt gefährlich.';
		}
		return $team->name . ' lässt den Angriff über mehrere Stationen wachsen. ' . ($main !== '' ? $main . ' ist dabei ein wichtiger Fixpunkt in der Szene.' : 'Der Ball läuft geduldig durch die eigenen Reihen.');
	}

	public static function buildActionText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$scene = isset($match->storyCurrentScene) && is_array($match->storyCurrentScene) ? $match->storyCurrentScene : array();
		if (!count($scene)) {
			return '';
		}
		$actions = isset($scene['actions']) && is_array($scene['actions']) ? count($scene['actions']) : 0;
		$danger = isset($scene['danger_score']) ? (int) $scene['danger_score'] : 0;
		$type = (string) $actionType;
		if (self::_isGoal($type)) {
			return self::buildGoalStoryText($match, $team, $opponent);
		}
		if ($actions >= 5 && $danger >= 45 && self::_canSpeak($match, 'action_chain', 4)) {
			return 'Diese Szene hat inzwischen eine klare Richtung: ' . $team->name . ' gewinnt Meter um Meter, ' . $opponent->name . ' muss immer tiefer verteidigen.';
		}
		if (self::_phaseFor($type, $match) === 'followup' && self::_canSpeak($match, 'action_followup', 3)) {
			return 'Doch die Szene ist noch längst nicht vorbei. Der zweite Ball bleibt in einer gefährlichen Zone.';
		}
		return '';
	}

	public static function buildGoalStoryText(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (isset($match->storyLastGoalCause['summary']) && trim((string) $match->storyLastGoalCause['summary']) !== '') {
			$summary = (string) $match->storyLastGoalCause['summary'];
			return $summary . ' Der Treffer wirkt deshalb nicht zufällig, sondern wie das Ende einer echten Angriffskette.';
		}
		$scene = isset($match->storyCurrentScene) && is_array($match->storyCurrentScene) ? $match->storyCurrentScene : array();
		if (count($scene)) {
			return self::_goalSummary($scene, $team) . ' ' . $opponent->name . ' bekommt die Szene nicht mehr verteidigt.';
		}
		return '';
	}

	private static function _prepare(SimulationMatch $match) {
		if (!isset($match->storyCurrentScene) || !is_array($match->storyCurrentScene)) {
			$match->storyCurrentScene = array();
		}
		if (!isset($match->storySceneArchive) || !is_array($match->storySceneArchive)) {
			$match->storySceneArchive = array();
		}
		if (!isset($match->storyLastGoalCause) || !is_array($match->storyLastGoalCause)) {
			$match->storyLastGoalCause = array();
		}
		if (!isset($match->storySceneLastMinuteByGroup) || !is_array($match->storySceneLastMinuteByGroup)) {
			$match->storySceneLastMinuteByGroup = array();
		}
	}

	private static function _current(SimulationMatch $match, SimulationTeam $team) {
		$sceneId = (int) $match->storySceneId;
		$current = isset($match->storyCurrentScene) && is_array($match->storyCurrentScene) ? $match->storyCurrentScene : array();
		if (!count($current) || !isset($current['scene_id']) || (int) $current['scene_id'] !== $sceneId) {
			$current = array(
				'scene_id' => $sceneId,
				'team_id' => (int) $team->id,
				'team_name' => (string) $team->name,
				'start_minute' => (int) $match->storySceneStartMinute,
				'end_minute' => (int) $match->storySceneEndMinute,
				'start_zone' => self::_zone($match, true),
				'end_zone' => self::_zone($match),
				'danger_score' => (int) $match->storySceneDanger,
				'attack_type' => (string) $match->storySceneAttackType,
				'outcome' => (string) $match->storySceneResult,
				'actions' => array(),
				'phases' => array(),
				'player_chain' => array(),
				'goal_cause' => '',
				'highlight' => false
			);
		}
		return $current;
	}

	private static function _appendPlayer(array $chain, $player, $actionType, $phase, $minute) {
		if (!$player || !isset($player->id) || !isset($player->name)) {
			return $chain;
		}
		$last = count($chain) ? $chain[count($chain) - 1] : null;
		if (is_array($last) && isset($last['id']) && (int) $last['id'] === (int) $player->id && isset($last['phase']) && (string) $last['phase'] === (string) $phase) {
			$chain[count($chain) - 1]['action'] = (string) $actionType;
			$chain[count($chain) - 1]['minute'] = (int) $minute;
			return $chain;
		}
		$chain[] = array(
			'id' => (int) $player->id,
			'name' => (string) $player->name,
			'action' => (string) $actionType,
			'phase' => (string) $phase,
			'minute' => (int) $minute
		);
		return $chain;
	}

	private static function _phaseFor($actionType, SimulationMatch $match) {
		$type = (string) $actionType;
		if (strpos($type, 'pressing') !== false || strpos($type, 'turnover') !== false || strpos($type, 'abgefangen') !== false || strpos($type, 'Zweikampf') !== false) {
			return 'ball_recovery';
		}
		if (strpos($type, 'Seitenwechsel') !== false || strpos($type, 'Langball') !== false) {
			return 'transition';
		}
		if (strpos($type, 'Pass') !== false && (int) $match->storySceneDanger < 35) {
			return 'progression';
		}
		if ((int) $match->storySceneDanger >= 40 && strpos($type, 'Torschuss') === false && !self::_isGoal($type)) {
			return 'danger_zone';
		}
		if (strpos($type, 'Dribbling') !== false || strpos($type, 'Flanke') !== false || strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Duell_vor_Abschluss') !== false) {
			return 'key_moment';
		}
		if (strpos($type, 'Torschuss') !== false || self::_isGoal($type)) {
			return 'finish';
		}
		if (strpos($type, 'Ecke_kein_Tor') !== false || strpos($type, 'Abpraller') !== false || strpos($type, 'Nachschuss') !== false) {
			return 'followup';
		}
		return 'build_up';
	}

	private static function _attackType(SimulationMatch $match, SimulationTeam $team, $actionType, array $scene) {
		$type = (string) $actionType;
		$actions = isset($scene['actions']) && is_array($scene['actions']) ? $scene['actions'] : array();
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Elfmeter') !== false) {
			return 'set_piece';
		}
		if (strpos($type, 'Flanke') !== false || strpos($type, 'Seitenwechsel') !== false || !empty($match->tickerZoneSwitch) || (string) $team->tacticAtt === 'wings') {
			return 'wing';
		}
		if ((string) $team->tacticAtt === 'counter' || strpos($type, 'pressing') !== false || strpos($type, 'turnover') !== false) {
			return 'counter';
		}
		if (strpos($type, 'Torschuss') !== false && count($actions) <= 3) {
			return 'distance';
		}
		if ((string) $team->tacticAtt === 'center') {
			return 'center';
		}
		if (count($actions) >= 5 || (string) $team->tacticMid === 'short_passing') {
			return 'controlled';
		}
		return isset($scene['attack_type']) ? (string) $scene['attack_type'] : 'build_up';
	}

	private static function _outcome($actionType) {
		$type = (string) $actionType;
		if (self::_isGoal($type)) {
			return 'goal';
		}
		if (strpos($type, 'Torschuss') !== false) {
			return 'shot';
		}
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false) {
			return 'set_piece';
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false) {
			return 'turnover';
		}
		return 'open';
	}

	private static function _goalCause(array $scene, $actionType) {
		$type = (string) $actionType;
		if (strpos($type, 'Ecke') !== false || (isset($scene['attack_type']) && $scene['attack_type'] === 'set_piece')) return 'standard';
		if (strpos($type, 'Flanke') !== false || (isset($scene['attack_type']) && $scene['attack_type'] === 'wing')) return 'flanke';
		if (isset($scene['attack_type']) && $scene['attack_type'] === 'counter') return 'konter';
		if (isset($scene['attack_type']) && $scene['attack_type'] === 'distance') return 'distanz';
		if (self::_hasAction($scene, 'pressing') || self::_hasAction($scene, 'turnover')) return 'pressing_ballgewinn';
		if (self::_hasAction($scene, 'Seitenwechsel')) return 'spielverlagerung';
		return 'kombination';
	}

	private static function _goalSummary(array $scene, SimulationTeam $team) {
		$players = self::_playerNames($scene);
		$cause = isset($scene['goal_cause']) && (string) $scene['goal_cause'] !== '' ? (string) $scene['goal_cause'] : self::_goalCause($scene, '');
		if ($cause === 'konter') {
			return 'Dem Treffer geht ein schneller Umschaltmoment von ' . $team->name . ' voraus' . self::_viaPlayers($players) . '.';
		}
		if ($cause === 'flanke') {
			return 'Der Treffer entsteht über den Flügel' . self::_viaPlayers($players) . ', bevor der Ball entscheidend in den Strafraum kommt.';
		}
		if ($cause === 'standard') {
			return 'Der Treffer fällt nach einem ruhenden Ball, bei dem ' . $team->name . ' die entscheidenden Räume besser besetzt.';
		}
		if ($cause === 'pressing_ballgewinn') {
			return 'Ausgangspunkt ist ein früher Ballgewinn von ' . $team->name . self::_viaPlayers($players) . '.';
		}
		if ($cause === 'spielverlagerung') {
			return 'Vor dem Tor zieht ' . $team->name . ' das Spiel klug auseinander' . self::_viaPlayers($players) . '.';
		}
		return $team->name . ' arbeitet sich über mehrere Stationen nach vorne' . self::_viaPlayers($players) . '.';
	}

	private static function _viaPlayers(array $players) {
		if (!count($players)) {
			return '';
		}
		if (count($players) === 1) {
			return ' über ' . $players[0];
		}
		return ' über ' . implode(', ', array_slice($players, 0, min(3, count($players))));
	}

	private static function _playerNames(array $scene) {
		$out = array();
		$chain = isset($scene['player_chain']) && is_array($scene['player_chain']) ? $scene['player_chain'] : array();
		foreach ($chain as $row) {
			if (!is_array($row) || empty($row['name'])) {
				continue;
			}
			$name = (string) $row['name'];
			if (!in_array($name, $out, true)) {
				$out[] = $name;
			}
		}
		return $out;
	}

	private static function _isHighlight(array $scene, $actionType, SimulationMatch $match) {
		$actions = isset($scene['actions']) && is_array($scene['actions']) ? count($scene['actions']) : 0;
		$danger = isset($scene['danger_score']) ? (int) $scene['danger_score'] : 0;
		return self::_isGoal($actionType) || $danger >= 80 || $actions >= 10 || !empty($match->tickerBigChance);
	}

	private static function _shouldArchive(array $scene) {
		$outcome = isset($scene['outcome']) ? (string) $scene['outcome'] : 'open';
		$actions = isset($scene['actions']) && is_array($scene['actions']) ? count($scene['actions']) : 0;
		$danger = isset($scene['danger_score']) ? (int) $scene['danger_score'] : 0;
		return $outcome === 'goal' || !empty($scene['highlight']) || ($danger >= 65 && $actions >= 4) || $actions >= 9;
	}

	private static function _archive(SimulationMatch $match, array $scene) {
		$key = (int) $scene['scene_id'];
		foreach ($match->storySceneArchive as $old) {
			if (is_array($old) && isset($old['scene_id']) && (int) $old['scene_id'] === $key) {
				return;
			}
		}
		$match->storySceneArchive[] = $scene;
		if (count($match->storySceneArchive) > 30) {
			$match->storySceneArchive = array_slice($match->storySceneArchive, -30);
		}
	}

	private static function _hasAction(array $scene, $needle) {
		$actions = isset($scene['actions']) && is_array($scene['actions']) ? $scene['actions'] : array();
		foreach ($actions as $action) {
			if (strpos((string) $action, (string) $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	private static function _zone(SimulationMatch $match, $previous = false) {
		$zone = $previous && isset($match->previousZone) ? (string) $match->previousZone : (isset($match->zone) ? (string) $match->zone : 'MM');
		$zone = strtoupper(str_replace('-', '', $zone));
		if (strlen($zone) === 2) {
			return substr($zone, 0, 1) . '-' . substr($zone, 1, 1);
		}
		return $zone !== '' ? $zone : 'M-M';
	}

	private static function _isGoal($actionType) {
		$type = (string) $actionType;
		return $type === 'Tor'
			|| strpos($type, 'Tor_') === 0
			|| strpos($type, 'Eigentor') !== false
			|| $type === 'Elfmeter_erfolg'
			|| $type === 'Freistoss_treffer';
	}

	private static function _canSpeak(SimulationMatch $match, $group, $gap) {
		self::_prepare($match);
		$minute = (int) $match->minute;
		$last = isset($match->storySceneLastMinuteByGroup[$group]) ? (int) $match->storySceneLastMinuteByGroup[$group] : -99;
		if (($minute - $last) < (int) $gap) {
			return false;
		}
		$match->storySceneLastMinuteByGroup[$group] = $minute;
		return true;
	}
}
