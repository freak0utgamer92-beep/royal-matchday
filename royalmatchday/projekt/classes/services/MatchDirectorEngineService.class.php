<?php

/**
 * TV-Regie fuer Match Commentary Engine V2.
 *
 * Die Match Engine entscheidet, was passiert. Die Director Engine entscheidet,
 * wie viel Raum eine Szene im Liveticker bekommt: kurz, ruhig, zusammengefasst,
 * hektisch oder als großes Highlight.
 */
class MatchDirectorEngineService {

	public static function direct(SimulationMatch $match, $actionType, array $slots, $priority, $pipelineExcitement = 20) {
		self::_ensure($match);
		$priority = (int) $priority;
		$drama = self::_updateDramaScore($match, $actionType, $priority, $pipelineExcitement);
		$episodeText = self::_updateEpisode($match, $actionType, $priority, $drama);

		if (self::_shouldStaySilent($match, $actionType, $priority, $drama, $slots)) {
			self::_rememberSkip($match, $actionType, $priority);
			return array('emit' => false, 'slots' => $slots, 'slot_limit' => 0);
		}

		$directorText = '';
		$slotLimit = self::_slotLimit($priority, $drama);
		$mode = self::_mode($match, $actionType, $priority, $drama);

		if ($episodeText !== '') {
			$directorText = $episodeText;
		} elseif ($mode === 'cinematic') {
			$directorText = self::_cinematicText($match, $actionType);
			$slotLimit = max($slotLimit, 7);
		} elseif ($mode === 'chaos') {
			$directorText = self::_chaosText($match);
			$slotLimit = max($slotLimit, 6);
		} elseif ($mode === 'highlight') {
			$directorText = self::_highlightText($match, $actionType);
			$slotLimit = max($slotLimit, 6);
		} elseif ($mode === 'pressure') {
			$directorText = self::_pressureText($match);
			$slotLimit = max($slotLimit, 5);
		} elseif ($mode === 'calm_summary') {
			$directorText = self::_calmSummaryText($match);
			$slots = self::_summarySlots($slots, $directorText);
			$slotLimit = 1;
		} elseif ($mode === 'perspective') {
			$directorText = self::_perspectiveText($match, $actionType);
			$slotLimit = max($slotLimit, 4);
		}

		if (trim($directorText) !== '') {
			$slots['director'] = trim($directorText);
			self::_rememberGroup($match, self::_groupForMode($mode));
		}

		if ($mode === 'calm_summary') {
			self::_startSilence($match, 2);
		}

		return array(
			'emit' => true,
			'slots' => $slots,
			'slot_limit' => $slotLimit
		);
	}

	public static function directStoryText(SimulationMatch $match, $actionType, $storyText) {
		self::_ensure($match);
		$storyText = trim((string) $storyText);
		if ($storyText === '') {
			return '';
		}
		$priority = class_exists('MatchEventPipelineService') ? MatchEventPipelineService::eventPriority($actionType, $match) : 25;
		$drama = self::_drama($match);
		if ($priority < 45 && (int) $match->minute <= (int) $match->storyDirectorSilentUntilMinute) {
			return '';
		}
		if ($priority < 40 && self::_tooSoonAfterDirectorStory($match)) {
			return '';
		}
		$prefix = '';
		if ($priority >= 90 && self::_canSpeak($match, 'story_cinematic', 2)) {
			$prefix = self::_cinematicText($match, $actionType);
			self::_rememberGroup($match, 'story_cinematic');
		} elseif ($drama >= 75 && self::_canSpeak($match, 'story_tension', 5)) {
			$prefix = self::_tensionBridge($match);
			self::_rememberGroup($match, 'story_tension');
		}
		self::_rememberStoryEmission($match);
		$text = trim($prefix . ' ' . $storyText);
		if (class_exists('MatchCommentaryStyleService')) {
			$text = MatchCommentaryStyleService::refineStoryText($match, $text, $actionType, $priority);
		}
		return $text;
	}

	public static function rememberEmission(SimulationMatch $match, $actionType, $priority, $text, array $slots) {
		self::_ensure($match);
		$m =& $match->storyDirectorMemory;
		$m['last_emit_minute'] = (int) $match->minute;
		$m['last_emit_priority'] = (int) $priority;
		$m['emitted_total'] = isset($m['emitted_total']) ? (int) $m['emitted_total'] + 1 : 1;
		$m['last_action_type'] = (string) $actionType;
		$m['last_text_len'] = strlen((string) $text);
		unset($m['suppress_action_minute'], $m['suppress_action_type']);
		if (!isset($m['recent_priorities']) || !is_array($m['recent_priorities'])) {
			$m['recent_priorities'] = array();
		}
		$m['recent_priorities'][] = (int) $priority;
		$m['recent_priorities'] = array_slice($m['recent_priorities'], -10);
		if (!isset($m['recent_modes']) || !is_array($m['recent_modes'])) {
			$m['recent_modes'] = array();
		}
		if (isset($slots['director'])) {
			$m['recent_modes'][] = 'director';
			$m['recent_modes'] = array_slice($m['recent_modes'], -8);
		}
	}

	public static function shouldSuppressActionEmission(SimulationMatch $match, $actionType) {
		self::_ensure($match);
		return isset($match->storyDirectorMemory['suppress_action_minute'], $match->storyDirectorMemory['suppress_action_type'])
			&& (int) $match->storyDirectorMemory['suppress_action_minute'] === (int) $match->minute
			&& (string) $match->storyDirectorMemory['suppress_action_type'] === (string) $actionType;
	}

	private static function _ensure(SimulationMatch $match) {
		if (!isset($match->storyDirectorMemory) || !is_array($match->storyDirectorMemory)) {
			$match->storyDirectorMemory = array();
		}
		if (!isset($match->storyDirectorLastMinuteByGroup) || !is_array($match->storyDirectorLastMinuteByGroup)) {
			$match->storyDirectorLastMinuteByGroup = array();
		}
		if (!isset($match->storyDirectorMemory['recent_skips'])) {
			$match->storyDirectorMemory['recent_skips'] = 0;
		}
		if (!isset($match->storyDirectorMemory['recent_priorities'])) {
			$match->storyDirectorMemory['recent_priorities'] = array();
		}
		if (!isset($match->storyDirectorDramaScore)) {
			$match->storyDirectorDramaScore = 20;
		}
	}

	private static function _updateDramaScore(SimulationMatch $match, $actionType, $priority, $pipelineExcitement) {
		$score = self::_drama($match);
		$score = max(0, $score - 2);
		$score += max(0, (int) floor(((int) $priority - 20) / 8));
		$score += max(0, (int) floor(((int) $pipelineExcitement - 35) / 10));
		if ((int) $match->minute >= 75) $score += 6;
		if ((int) $match->minute >= 88) $score += 10;
		if (abs((int) $match->homeTeam->getGoals() - (int) $match->guestTeam->getGoals()) <= 1) $score += 5;
		if (self::_hasStakes($match)) $score += 7;
		if ((int) $match->storyPressureLevel >= 3) $score += 6;
		if ((int) $match->storySceneDanger >= 65) $score += 8;
		if (self::_isGoalAction($actionType)) $score += 18;
		$match->storyDirectorDramaScore = max(0, min(100, $score));
		return (int) $match->storyDirectorDramaScore;
	}

	private static function _updateEpisode(SimulationMatch $match, $actionType, $priority, $drama) {
		$newType = self::_episodeType($match, $actionType, $priority, $drama);
		if ((string) $match->storyDirectorEpisodeType === '') {
			$match->storyDirectorEpisodeType = 'opening';
		}
		if ($newType === (string) $match->storyDirectorEpisodeType) {
			return '';
		}
		if (!self::_canSpeak($match, 'episode_' . $newType, 9) && $priority < 90) {
			$match->storyDirectorEpisodeType = $newType;
			return '';
		}
		$match->storyDirectorEpisodeId = (int) $match->storyDirectorEpisodeId + 1;
		$match->storyDirectorEpisodeType = $newType;
		self::_rememberGroup($match, 'episode_' . $newType);
		switch ($newType) {
			case 'first_chances':
				return 'Die Partie bekommt jetzt ihre ersten klareren Konturen. Aus dem Abtasten entstehen die ersten gefährlichen Räume.';
			case 'pressure_phase':
				return 'Die Regie dieses Spiels verlagert sich gerade deutlich in eine Hälfte. Der Druck wächst von Angriff zu Angriff.';
			case 'turning_point':
				return 'Das ist einer dieser Momente, in denen sich ein Spiel plötzlich in eine andere Richtung drehen kann.';
			case 'late_drama':
				return 'Die Schlussphase beginnt, und jetzt bekommt jede Szene ein anderes Gewicht.';
			case 'stoppage_drama':
				return 'Nachspielzeit. Jetzt wird jeder Ballkontakt zur kleinen Entscheidung.';
			case 'after_goal':
				return 'Nach diesem Treffer muss sich das Spiel erst einmal neu sortieren.';
		}
		return '';
	}

	private static function _episodeType(SimulationMatch $match, $actionType, $priority, $drama) {
		$minute = (int) $match->minute;
		if ($minute >= 90 && $drama >= 60) return 'stoppage_drama';
		if ($minute >= 75 && ($drama >= 55 || abs((int) $match->homeTeam->getGoals() - (int) $match->guestTeam->getGoals()) <= 1)) return 'late_drama';
		if (self::_isGoalAction($actionType)) return 'after_goal';
		if ($priority >= 80 || strpos((string) $actionType, 'Karte_rot') !== false || strpos((string) $actionType, 'Elfmeter') !== false) return 'turning_point';
		if ((int) $match->storyPressureLevel >= 3 || (int) $match->storySceneDanger >= 58) return 'pressure_phase';
		if ($minute >= 12 && ($priority >= 45 || (int) $match->storyDangerHome + (int) $match->storyDangerGuest >= 35)) return 'first_chances';
		if ($minute < 18) return 'opening';
		return 'middle_phase';
	}

	private static function _mode(SimulationMatch $match, $actionType, $priority, $drama) {
		$identityHint = class_exists('MatchIdentityEngineService') ? MatchIdentityEngineService::directorHint($match) : '';
		if (self::_isCinematicMoment($match, $actionType, $priority, $drama)) return 'cinematic';
		if ($identityHint === 'chaos') return 'chaos';
		if (self::_isChaos($match, $actionType)) return 'chaos';
		if ($priority >= 85 || $drama >= 88) return 'highlight';
		if (($identityHint === 'dominance' || $identityHint === 'pressing') && ($priority >= 35 || $drama >= 55)) return 'pressure';
		if ($identityHint === 'emotion' && ($priority >= 45 || $drama >= 60)) return 'highlight';
		if ((int) $match->storyPressureLevel >= 3 || (int) $match->storySceneDanger >= 62) return 'pressure';
		if (self::_shouldSummariseCalm($match, $priority, $drama)) return 'calm_summary';
		if ($priority >= 45 && self::_canSpeak($match, 'perspective', 7) && SimulationHelper::getMagicNumber(1, 100) <= 24) return 'perspective';
		return 'normal';
	}

	private static function _shouldStaySilent(SimulationMatch $match, $actionType, $priority, $drama, array $slots) {
		if ($priority >= 45 || $drama >= 60 || self::_isGoalAction($actionType)) {
			return false;
		}
		if ((int) $match->minute <= (int) $match->storyDirectorSilentUntilMinute) {
			return true;
		}
		$last = isset($match->storyDirectorMemory['last_emit_minute']) ? (int) $match->storyDirectorMemory['last_emit_minute'] : -99;
		if (((int) $match->minute - $last) <= 0 && (int) $match->storyDirectorMemory['recent_skips'] < 2 && SimulationHelper::getMagicNumber(1, 100) <= 45) {
			return true;
		}
		return false;
	}

	private static function _shouldSummariseCalm(SimulationMatch $match, $priority, $drama) {
		if ($priority > 25 || $drama > 42 || (int) $match->minute < 20) {
			return false;
		}
		if ((int) $match->storyRunLength > 3 || (int) $match->storyPressureLevel > 0) {
			return false;
		}
		return self::_canSpeak($match, 'calm_summary', 11) && SimulationHelper::getMagicNumber(1, 100) <= 18;
	}

	private static function _summarySlots(array $slots, $summary) {
		return array('director' => trim((string) $summary));
	}

	private static function _slotLimit($priority, $drama) {
		if ($priority >= 95 || $drama >= 92) return 8;
		if ($priority >= 85 || $drama >= 82) return 7;
		if ($priority >= 65 || $drama >= 68) return 5;
		if ($priority >= 40 || $drama >= 50) return 4;
		return 2;
	}

	private static function _cinematicText(SimulationMatch $match, $actionType) {
		if (self::_isGoalAction($actionType)) {
			if ((int) $match->minute >= 88) {
				return 'Was für ein TV-Moment. Kurz vor Schluss hält das Stadion den Atem an, dann bricht die Szene plötzlich auf.';
			}
			if (self::_hasStakes($match)) {
				return 'Das ist mehr als nur eine Torchance. In einem Spiel mit dieser Bedeutung kann genau so ein Moment Geschichte schreiben.';
			}
			return 'Die Kamera wäre jetzt ganz nah dran: Die Szene baut sich auf, die Zuschauer springen bereits von den Sitzen.';
		}
		if (strpos((string) $actionType, 'Elfmeter') !== false) {
			return 'Jetzt wird es still. Der Ball liegt bereit, alle Blicke richten sich auf diesen einen Moment.';
		}
		if (strpos((string) $actionType, 'Karte_rot') !== false) {
			return 'Plötzlich kippt die Stimmung. Spieler, Bank und Publikum spüren sofort, dass diese Szene das Spiel verändern kann.';
		}
		return 'Die Regie geht jetzt in den Highlight-Modus. Alles in dieser Szene wirkt eine Spur schneller und lauter.';
	}

	private static function _highlightText(SimulationMatch $match, $actionType) {
		if ((int) $match->minute >= 85) {
			return 'Jetzt wird jede Aktion groß. Die Spannung ist kaum noch auszuhalten.';
		}
		if ((int) $match->storySceneDanger >= 70) {
			return 'Die Szene hat sich über mehrere Stationen aufgebaut. Jetzt steht das Spiel plötzlich am Rand einer Großchance.';
		}
		return 'Für einen Moment zieht das Tempo deutlich an. Genau solche Szenen können ein Spiel öffnen.';
	}

	private static function _pressureText(SimulationMatch $match) {
		$team = self::_pressureTeam($match);
		$opponent = self::_opponentFor($match, $team);
		if ($team && $opponent) {
			return 'Seit einigen Minuten zeigt die Regie fast nur noch Angriffe von ' . $team->name . '. ' . $opponent->name . ' kommt kaum noch zur Entlastung.';
		}
		return 'Der Druck ist jetzt deutlich sichtbar. Immer wieder rollt der nächste Angriff an.';
	}

	private static function _calmSummaryText(SimulationMatch $match) {
		if ((int) $match->minute >= 60) {
			return 'Das Spiel nimmt sich gerade eine ruhigere Phase. Beide Mannschaften sortieren sich neu, klare Abschlüsse bleiben in diesen Minuten aus.';
		}
		return 'In den vergangenen Minuten passiert wenig Zwingendes. Der Ball läuft, aber beide Teams halten die Ordnung.';
	}

	private static function _chaosText(SimulationMatch $match) {
		if ((int) $match->storySceneDanger >= 80) {
			return 'Was ist denn jetzt los? Innerhalb weniger Sekunden überschlagen sich die Ereignisse, der Ball will einfach nicht aus der Gefahrenzone.';
		}
		return 'Die Szene wird unübersichtlich. Block, zweiter Ball, nächster Versuch - hier ist plötzlich Hektik im Strafraum.';
	}

	private static function _perspectiveText(SimulationMatch $match, $actionType) {
		$roll = SimulationHelper::getMagicNumber(1, 4);
		if ($roll === 1) {
			return 'An der Seitenlinie wird sofort reagiert. Der Trainer verfolgt jede Bewegung in dieser Szene ganz genau.';
		}
		if ($roll === 2) {
			return 'Im Stadion wird es lauter. Die Zuschauer spüren, dass diese Phase kippen könnte.';
		}
		if ($roll === 3 && strpos((string) $actionType, 'Torschuss') !== false) {
			return 'Der Fokus liegt jetzt auf dem Torwart. Er dirigiert seine Vorderleute lautstark und macht sich bereit.';
		}
		return 'Aus der Totalen sieht man, wie eng die Abstände inzwischen geworden sind.';
	}

	private static function _tensionBridge(SimulationMatch $match) {
		if ((int) $match->minute >= 85) {
			return 'Die letzten Minuten fühlen sich jetzt wie ein einziger langer Spannungsbogen an.';
		}
		if ((int) $match->storyPressureLevel >= 3) {
			return 'Der Druck hat sich über mehrere Szenen aufgebaut.';
		}
		return 'Langsam bekommt diese Partie eine neue Dynamik.';
	}

	private static function _isCinematicMoment(SimulationMatch $match, $actionType, $priority, $drama) {
		if ($priority >= 98) return true;
		if (self::_isGoalAction($actionType) && ((int) $match->minute >= 85 || self::_hasStakes($match) || $drama >= 80)) return true;
		if (strpos((string) $actionType, 'Elfmeter') !== false && ((int) $match->minute >= 70 || self::_hasStakes($match))) return true;
		if (strpos((string) $actionType, 'Karte_rot') !== false && ((int) $match->minute >= 55 || self::_hasStakes($match))) return true;
		return false;
	}

	private static function _isChaos(SimulationMatch $match, $actionType) {
		if ((int) $match->storySceneDanger < 62) {
			return false;
		}
		$actions = isset($match->storySceneActions) && is_array($match->storySceneActions) ? $match->storySceneActions : array();
		$hits = 0;
		foreach ($actions as $a) {
			$a = (string) $a;
			if (strpos($a, 'Torschuss') !== false || strpos($a, 'Ecke') !== false || strpos($a, 'Pfosten') !== false || strpos($a, 'Latte') !== false || strpos($a, 'TW_haelt') !== false) {
				$hits++;
			}
		}
		return ($hits >= 3 && SimulationHelper::getMagicNumber(1, 100) <= 45);
	}

	private static function _rememberSkip(SimulationMatch $match, $actionType, $priority) {
		self::_ensure($match);
		$match->storyDirectorMemory['recent_skips'] = min(4, (int) $match->storyDirectorMemory['recent_skips'] + 1);
		$match->storyDirectorMemory['last_skip_minute'] = (int) $match->minute;
		$match->storyDirectorMemory['last_skip_action'] = (string) $actionType;
		$match->storyDirectorMemory['suppress_action_minute'] = (int) $match->minute;
		$match->storyDirectorMemory['suppress_action_type'] = (string) $actionType;
	}

	private static function _rememberStoryEmission(SimulationMatch $match) {
		$match->storyDirectorMemory['last_story_emit_minute'] = (int) $match->minute;
		$match->storyDirectorMemory['recent_skips'] = 0;
	}

	private static function _startSilence(SimulationMatch $match, $minutes) {
		$match->storyDirectorSilentUntilMinute = max((int) $match->storyDirectorSilentUntilMinute, (int) $match->minute + (int) $minutes);
	}

	private static function _rememberGroup(SimulationMatch $match, $group) {
		if (!isset($match->storyDirectorLastMinuteByGroup) || !is_array($match->storyDirectorLastMinuteByGroup)) {
			$match->storyDirectorLastMinuteByGroup = array();
		}
		$match->storyDirectorLastMinuteByGroup[(string) $group] = (int) $match->minute;
		$match->storyDirectorMemory['recent_skips'] = 0;
	}

	private static function _canSpeak(SimulationMatch $match, $group, $gap) {
		if (!isset($match->storyDirectorLastMinuteByGroup) || !is_array($match->storyDirectorLastMinuteByGroup)) {
			$match->storyDirectorLastMinuteByGroup = array();
		}
		$last = isset($match->storyDirectorLastMinuteByGroup[(string) $group]) ? (int) $match->storyDirectorLastMinuteByGroup[(string) $group] : -99;
		return ((int) $match->minute - $last) >= (int) $gap;
	}

	private static function _tooSoonAfterDirectorStory(SimulationMatch $match) {
		$last = isset($match->storyDirectorMemory['last_story_emit_minute']) ? (int) $match->storyDirectorMemory['last_story_emit_minute'] : -99;
		return ((int) $match->minute - $last) < 5;
	}

	private static function _groupForMode($mode) {
		$mode = trim((string) $mode);
		return $mode === '' ? 'normal' : $mode;
	}

	private static function _pressureTeam(SimulationMatch $match) {
		if ((int) $match->storyPressureTeamId === (int) $match->homeTeam->id) return $match->homeTeam;
		if ((int) $match->storyPressureTeamId === (int) $match->guestTeam->id) return $match->guestTeam;
		return null;
	}

	private static function _opponentFor(SimulationMatch $match, $team) {
		if (!$team) return null;
		if ((int) $team->id === (int) $match->homeTeam->id) return $match->guestTeam;
		return $match->homeTeam;
	}

	private static function _drama(SimulationMatch $match) {
		return isset($match->storyDirectorDramaScore) ? (int) $match->storyDirectorDramaScore : 20;
	}

	private static function _hasStakes(SimulationMatch $match) {
		return !empty($match->stakesTitleRace)
			|| !empty($match->stakesPromotionRace)
			|| !empty($match->stakesRelegationRace)
			|| (isset($match->cupName) && (string) $match->cupName !== '');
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

?>
