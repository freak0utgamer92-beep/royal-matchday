<?php

/**
 * Dynamic commentator brain for Match Commentary Engine V2.
 *
 * This layer turns accumulated match memory into expectation, pattern
 * recognition, player judgement and quiet phases. It deliberately speaks only
 * sometimes, so highlights keep their weight.
 */
class MatchNarrativeCommentaryService {

	public static function track(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $focusPlayer = null) {
		if (!isset($match->storyNarrativeMemory) || !is_array($match->storyNarrativeMemory)) {
			$match->storyNarrativeMemory = array();
		}
		$type = (string) $actionType;
		$tid = (int) $activeTeam->id;
		$key = 'team_' . $tid;
		if (!isset($match->storyNarrativeMemory[$key]) || !is_array($match->storyNarrativeMemory[$key])) {
			$match->storyNarrativeMemory[$key] = array(
				'actions' => 0,
				'shots' => 0,
				'big_chances' => 0,
				'standards' => 0,
				'cards' => 0,
				'turnovers' => 0,
				'left' => 0,
				'right' => 0,
				'center' => 0,
				'last_danger_minute' => 0
			);
		}
		$match->storyNarrativeMemory[$key]['actions']++;
		if (strpos($type, 'Torschuss') !== false || strpos($type, 'Tor') !== false || $type === 'Elfmeter_erfolg' || $type === 'Freistoss_treffer') {
			$match->storyNarrativeMemory[$key]['shots']++;
			$match->storyNarrativeMemory[$key]['last_danger_minute'] = (int) $match->minute;
		}
		if (!empty($match->tickerBigChance) || strpos($type, 'Duell_vor_Abschluss') !== false) {
			$match->storyNarrativeMemory[$key]['big_chances']++;
			$match->storyNarrativeMemory[$key]['last_danger_minute'] = (int) $match->minute;
		}
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Elfmeter') !== false) {
			$match->storyNarrativeMemory[$key]['standards']++;
		}
		if (strpos($type, 'Karte') !== false) {
			$match->storyNarrativeMemory[$key]['cards']++;
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false || $type === 'turnover_error') {
			$match->storyNarrativeMemory[$key]['turnovers']++;
		}
		self::_trackSide($match, $key, $activeTeam);
		self::_trackPlayerJudgement($match, $focusPlayer, $type);
		self::_trackNarrative($match);
	}

	public static function wantsStory(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance, $focusPlayer = null) {
		$group = self::_bestGroup($match, $actionType, $team, $opponent, $importance, $focusPlayer);
		if ($group === '') {
			return false;
		}
		$gap = self::_gap($group);
		if (!self::_canSpeak($match, $group, $gap)) {
			return false;
		}
		$chance = self::_chance($match, $group, $importance);
		return SimulationHelper::getMagicNumber(1, 100) <= $chance;
	}

	public static function buildStoryText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$importance = self::_localImportance($match, $actionType);
		$group = self::_bestGroup($match, $actionType, $team, $opponent, $importance, $focusPlayer);
		if ($group === '') {
			return '';
		}
		if (!self::_canSpeak($match, $group, self::_gap($group))) {
			return '';
		}
		$text = self::_text($match, $actionType, $team, $opponent, $group, $focusPlayer);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, $group);
		return $text;
	}

	public static function buildActionText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$importance = self::_localImportance($match, $actionType);
		$group = self::_bestGroup($match, $actionType, $team, $opponent, $importance, $focusPlayer);
		if ($group === '' || !in_array($group, array('premonition', 'hero', 'crisis', 'duel_pattern', 'side_pattern'), true)) {
			return '';
		}
		if (!self::_canSpeak($match, 'action_' . $group, self::_gap($group) + 4)) {
			return '';
		}
		if (SimulationHelper::getMagicNumber(1, 100) > self::_chance($match, $group, $importance)) {
			return '';
		}
		$text = self::_text($match, $actionType, $team, $opponent, $group, $focusPlayer);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'action_' . $group);
		return $text;
	}

	private static function _trackSide(SimulationMatch $match, $teamKey, SimulationTeam $activeTeam) {
		$side = 'center';
		$zone = strtoupper((string) $match->zone);
		if (strpos($zone, 'L') !== false) {
			$side = 'left';
		} elseif (strpos($zone, 'R') !== false) {
			$side = 'right';
		} elseif (!empty($match->tickerZoneSwitch) || (string) $activeTeam->tacticAtt === 'wings' || (string) $activeTeam->tacticMid === 'wide_play') {
			$side = (SimulationHelper::getMagicNumber(1, 100) <= 50) ? 'left' : 'right';
		}
		$match->storyNarrativeMemory[$teamKey][$side]++;
	}

	private static function _trackPlayerJudgement(SimulationMatch $match, $focusPlayer, $actionType) {
		if (!$focusPlayer || !isset($focusPlayer->id) || !isset($focusPlayer->name)) {
			return;
		}
		$pid = (int) $focusPlayer->id;
		$key = 'player_' . $pid;
		if (!isset($match->storyNarrativeMemory[$key]) || !is_array($match->storyNarrativeMemory[$key])) {
			$match->storyNarrativeMemory[$key] = array(
				'name' => (string) $focusPlayer->name,
				'actions' => 0,
				'positive' => 0,
				'negative' => 0,
				'shots' => 0,
				'big_chances' => 0,
				'duels' => 0,
				'last_minute' => 0
			);
		}
		$match->storyNarrativeMemory[$key]['actions']++;
		$match->storyNarrativeMemory[$key]['last_minute'] = (int) $match->minute;
		$type = (string) $actionType;
		if (strpos($type, 'Tor') !== false || strpos($type, 'gewonnen') !== false || strpos($type, 'Interception') !== false || $type === 'pressing_interception') {
			$match->storyNarrativeMemory[$key]['positive'] += 2;
		}
		if (strpos($type, 'Torschuss') !== false || strpos($type, 'Tor') !== false) {
			$match->storyNarrativeMemory[$key]['shots']++;
		}
		if (!empty($match->tickerBigChance)) {
			$match->storyNarrativeMemory[$key]['big_chances']++;
		}
		if (strpos($type, 'Zweikampf') !== false || strpos($type, 'Duell') !== false) {
			$match->storyNarrativeMemory[$key]['duels']++;
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false || strpos($type, 'daneben') !== false) {
			$match->storyNarrativeMemory[$key]['negative']++;
		}
	}

	private static function _trackNarrative(SimulationMatch $match) {
		$homeKey = 'team_' . (int) $match->homeTeam->id;
		$guestKey = 'team_' . (int) $match->guestTeam->id;
		$home = isset($match->storyNarrativeMemory[$homeKey]) ? $match->storyNarrativeMemory[$homeKey] : array();
		$guest = isset($match->storyNarrativeMemory[$guestKey]) ? $match->storyNarrativeMemory[$guestKey] : array();
		$homeShots = isset($home['shots']) ? (int) $home['shots'] : 0;
		$guestShots = isset($guest['shots']) ? (int) $guest['shots'] : 0;
		$homeBig = isset($home['big_chances']) ? (int) $home['big_chances'] : 0;
		$guestBig = isset($guest['big_chances']) ? (int) $guest['big_chances'] : 0;
		if ($homeShots + $guestShots >= 10 && abs($homeShots - $guestShots) <= 2) {
			$match->storyNarrativeMemory['narrative'] = 'offener_schlagabtausch';
		} elseif ($homeBig + $guestBig <= 1 && (int) $match->minute >= 35) {
			$match->storyNarrativeMemory['narrative'] = 'abwehrschlacht';
		} elseif (abs($homeShots - $guestShots) >= 5) {
			$match->storyNarrativeMemory['narrative'] = 'favorit_druck';
		}
	}

	private static function _bestGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance, $focusPlayer = null) {
		if ((int) $match->storyPressureLevel >= 4 && (int) $match->storyPressureTeamId === (int) $team->id && (int) $match->storySceneDanger >= 45) {
			return 'premonition';
		}
		if (self::_playerCrisis($match, $focusPlayer)) {
			return 'crisis';
		}
		if (self::_playerHero($match, $focusPlayer)) {
			return 'hero';
		}
		if (self::_duelPattern($match) !== null) {
			return 'duel_pattern';
		}
		if (self::_sidePattern($match, $team) !== '') {
			return 'side_pattern';
		}
		if (abs((int) $match->storyControlHome - (int) $match->storyControlGuest) >= 32) {
			return 'expectation';
		}
		if (isset($match->storyNarrativeMemory['narrative']) && (int) $match->minute >= 35) {
			return 'match_read';
		}
		if ((int) $match->minute >= 30 && (int) $importance <= 8 && (int) $match->storyRunLength <= 2) {
			return 'pause';
		}
		return '';
	}

	private static function _text(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $group, $focusPlayer = null) {
		switch ($group) {
			case 'premonition':
				if ((int) $match->storySceneDanger >= 70) {
					return $team->name . ' baut diese Szene fast wie eine Warnung auf. Die Zuschauer spüren, dass sich hier etwas Großes anbahnt.';
				}
				return $team->name . ' erhöht den Druck jetzt immer weiter. ' . $opponent->name . ' kommt kaum noch aus der eigenen Hälfte.';
			case 'expectation':
				$controlTeam = ((int) $match->storyControlHome >= (int) $match->storyControlGuest) ? $match->homeTeam : $match->guestTeam;
				$other = ((int) $controlTeam->id === (int) $match->homeTeam->id) ? $match->guestTeam : $match->homeTeam;
				return $controlTeam->name . ' wirkt im Moment deutlich klarer. Das nächste gefährliche Momentum scheint eher auf dieser Seite zu entstehen.';
			case 'side_pattern':
				$side = self::_sidePattern($match, $team);
				$label = ($side === 'left') ? 'linke Seite' : (($side === 'right') ? 'rechte Seite' : 'Zentrum');
				return 'Fast alle gefährlichen Aktionen von ' . $team->name . ' laufen heute über die ' . $label . '. ' . $opponent->name . ' muss dort dringend besser schließen.';
			case 'duel_pattern':
				$duel = self::_duelPattern($match);
				return 'Diese beiden schenken sich heute überhaupt nichts. ' . $duel['player'] . ' und ' . $duel['opponent'] . ' treffen immer wieder direkt aufeinander.';
			case 'hero':
				$name = ($focusPlayer && isset($focusPlayer->name)) ? (string) $focusPlayer->name : self::_bestPlayerName($match, true);
				return $name . ' prägt diese Partie inzwischen sichtbar. Immer wieder landet die Szene bei ihm, immer wieder wird es dadurch gefährlich.';
			case 'crisis':
				$name = ($focusPlayer && isset($focusPlayer->name)) ? (string) $focusPlayer->name : self::_bestPlayerName($match, false);
				return $name . ' findet heute überhaupt keinen sauberen Rhythmus. Der Kommentator merkt sich diese Unsicherheiten längst.';
			case 'match_read':
				$n = isset($match->storyNarrativeMemory['narrative']) ? (string) $match->storyNarrativeMemory['narrative'] : '';
				if ($n === 'offener_schlagabtausch') return 'Das Spiel ist inzwischen ein offener Schlagabtausch. Beide Mannschaften suchen sofort wieder den Weg nach vorne.';
				if ($n === 'abwehrschlacht') return 'Torchancen bleiben bislang absolute Mangelware. Im Zentrum wird um jeden Meter gekämpft.';
				if ($n === 'favorit_druck') return 'Eine Mannschaft bestimmt das Bild deutlich, aber noch ist aus dieser Kontrolle nicht genug Kapital entstanden.';
				return '';
			case 'pause':
				return 'Das Spiel beruhigt sich momentan etwas. Beide Mannschaften sortieren sich neu, und genau dadurch wirken die nächsten Tempowechsel gefährlicher.';
		}
		return '';
	}

	private static function _playerHero(SimulationMatch $match, $focusPlayer) {
		if (!$focusPlayer || !isset($focusPlayer->id)) return false;
		$m = self::_playerMemory($match, (int) $focusPlayer->id);
		return isset($m['positive'], $m['actions']) && (int) $m['actions'] >= 5 && (int) $m['positive'] >= 5;
	}

	private static function _playerCrisis(SimulationMatch $match, $focusPlayer) {
		if (!$focusPlayer || !isset($focusPlayer->id)) return false;
		$m = self::_playerMemory($match, (int) $focusPlayer->id);
		return isset($m['negative'], $m['actions']) && (int) $m['actions'] >= 5 && (int) $m['negative'] >= 4;
	}

	private static function _playerMemory(SimulationMatch $match, $pid) {
		$key = 'player_' . (int) $pid;
		return (isset($match->storyNarrativeMemory[$key]) && is_array($match->storyNarrativeMemory[$key])) ? $match->storyNarrativeMemory[$key] : array();
	}

	private static function _duelPattern(SimulationMatch $match) {
		if (!isset($match->storyDuelMemory) || !is_array($match->storyDuelMemory)) return null;
		foreach ($match->storyDuelMemory as $duel) {
			if (isset($duel['count'], $duel['player'], $duel['opponent']) && (int) $duel['count'] >= 6) {
				return $duel;
			}
		}
		return null;
	}

	private static function _sidePattern(SimulationMatch $match, SimulationTeam $team) {
		$key = 'team_' . (int) $team->id;
		if (!isset($match->storyNarrativeMemory[$key]) || !is_array($match->storyNarrativeMemory[$key])) return '';
		$m = $match->storyNarrativeMemory[$key];
		$left = isset($m['left']) ? (int) $m['left'] : 0;
		$right = isset($m['right']) ? (int) $m['right'] : 0;
		$center = isset($m['center']) ? (int) $m['center'] : 0;
		$total = $left + $right + $center;
		if ($total < 7) return '';
		if ($left >= 5 && $left >= $right + 2 && $left >= $center + 2) return 'left';
		if ($right >= 5 && $right >= $left + 2 && $right >= $center + 2) return 'right';
		if ($center >= 5 && $center >= $left + 2 && $center >= $right + 2) return 'center';
		return '';
	}

	private static function _bestPlayerName(SimulationMatch $match, $positive) {
		$bestName = 'Dieser Spieler';
		$bestScore = -99;
		foreach ($match->storyNarrativeMemory as $key => $m) {
			if (strpos((string) $key, 'player_') !== 0 || !is_array($m)) continue;
			$score = $positive ? ((int) ($m['positive'] ?? 0) - (int) ($m['negative'] ?? 0)) : ((int) ($m['negative'] ?? 0) - (int) ($m['positive'] ?? 0));
			if ($score > $bestScore && !empty($m['name'])) {
				$bestScore = $score;
				$bestName = (string) $m['name'];
			}
		}
		return $bestName;
	}

	private static function _localImportance(SimulationMatch $match, $actionType) {
		$type = (string) $actionType;
		$importance = 5;
		if (strpos($type, 'Tor') !== false) $importance += 55;
		if (strpos($type, 'Torschuss') !== false || !empty($match->tickerBigChance)) $importance += 25;
		if ((int) $match->minute >= 75) $importance += 12;
		return max(0, min(100, $importance));
	}

	private static function _chance(SimulationMatch $match, $group, $importance) {
		$chance = 20 + (int) floor((int) $importance / 4);
		if ($group === 'premonition') $chance += 22;
		if ($group === 'pause') $chance = 12;
		if ($group === 'hero' || $group === 'crisis') $chance += 10;
		return max(6, min(72, $chance));
	}

	private static function _gap($group) {
		if ($group === 'premonition') return 6;
		if ($group === 'pause') return 18;
		if ($group === 'hero' || $group === 'crisis') return 16;
		if ($group === 'side_pattern' || $group === 'duel_pattern') return 18;
		return 12;
	}

	private static function _canSpeak(SimulationMatch $match, $group, $gap) {
		if (!isset($match->storyNarrativeLastMinuteByGroup) || !is_array($match->storyNarrativeLastMinuteByGroup)) {
			$match->storyNarrativeLastMinuteByGroup = array();
		}
		$last = isset($match->storyNarrativeLastMinuteByGroup[$group]) ? (int) $match->storyNarrativeLastMinuteByGroup[$group] : -99;
		return ((int) $match->minute - $last) >= (int) $gap;
	}

	private static function _remember(SimulationMatch $match, $group) {
		if (!isset($match->storyNarrativeLastMinuteByGroup) || !is_array($match->storyNarrativeLastMinuteByGroup)) {
			$match->storyNarrativeLastMinuteByGroup = array();
		}
		$match->storyNarrativeLastMinuteByGroup[$group] = (int) $match->minute;
		$match->storyNarrativeMemory['last_comment_group'] = (string) $group;
		$match->storyNarrativeMemory['last_comment_minute'] = (int) $match->minute;
	}
}

?>
