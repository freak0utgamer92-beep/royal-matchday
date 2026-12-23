<?php

/**
 * Event pipeline for Match Commentary Engine V2.
 *
 * It receives text slots from the existing commentary layers and decides
 * priority, length, ordering, cooldowns and repetition avoidance.
 */
class MatchEventPipelineService {

	private static $SLOT_ORDER = array(
		'action' => 5,
		'attribute' => 15,
		'playstyle' => 20,
		'tactic' => 30,
		'weather' => 40,
		'scene' => 50,
		'story' => 55,
		'narrative' => 60,
		'identity' => 65,
		'longterm' => 70,
		'emotion' => 80,
		'context' => 85,
		'director' => 90,
		'followup' => 95
	);

	private static $WATCH_WORDS = array(
		'beeindruckend' => true,
		'souverän' => true,
		'stark' => true,
		'hervorragend' => true,
		'perfekt' => true,
		'clever' => true,
		'eiskalt' => true,
		'gefährlich' => true,
		'plötzlich' => true
	);

	public static function eventPriority($actionType, ?SimulationMatch $match = null) {
		$type = (string) $actionType;
		if (strpos($type, 'Eigentor') !== false) return 99;
		if (self::_isGoalAction($type)) return 100;
		if (strpos($type, 'VAR') !== false) return 97;
		if (strpos($type, 'Elfmeter') !== false) return 98;
		if (strpos($type, 'Karte_rot') !== false) return 96;
		if (strpos($type, 'Karte_gelb_rot') !== false) return 95;
		if (strpos($type, 'Verletzung') !== false) return 94;
		if ($match && !empty($match->tickerBigChance)) return 90;
		if (strpos($type, 'Latte') !== false) return 80;
		if (strpos($type, 'Pfosten') !== false) return 75;
		if (strpos($type, 'Freistoss') !== false || strpos($type, 'Freisto') !== false) return 70;
		if (strpos($type, 'Ecke') !== false) return 60;
		if (strpos($type, 'Torschuss') !== false || strpos($type, 'Abschluss') !== false) return 50;
		if (strpos($type, 'Dribbling') !== false || strpos($type, 'dribble') !== false) return 40;
		if (strpos($type, 'pressing') !== false || strpos($type, 'Zweikampf') !== false || strpos($type, 'Duell') !== false) return 35;
		if (strpos($type, 'Pass') !== false || strpos($type, 'Langball') !== false) return 30;
		if (strpos($type, 'Seitenwechsel') !== false) return 10;
		return 20;
	}

	public static function composeActionComment(SimulationMatch $match, $actionType, array $slots) {
		$priority = self::eventPriority($actionType, $match);
		self::_prepare($match);
		self::_updateExcitement($match, $priority);
		$slots = self::_normaliseSlots($slots);
		if (!count($slots)) {
			return '';
		}
		$slots = self::_dropContradictingSlots($actionType, $slots);
		$slots = self::_filterSlots($match, $slots, $priority);
		if (!count($slots)) {
			return '';
		}
		$slots = self::_sortSlots($slots);
		$directorLimit = null;
		if (class_exists('MatchDirectorEngineService')) {
			$decision = MatchDirectorEngineService::direct($match, $actionType, $slots, $priority, self::_excitement($match));
			if (is_array($decision)) {
				if (isset($decision['emit']) && !$decision['emit']) {
					return '';
				}
				if (isset($decision['slots']) && is_array($decision['slots'])) {
					$slots = $decision['slots'];
					$slots = self::_sortSlots($slots);
				}
				if (isset($decision['slot_limit'])) {
					$directorLimit = (int) $decision['slot_limit'];
				}
			}
		}
		$slots = self::_limitSlots($slots, $priority, self::_excitement($match), $directorLimit);
		$text = trim(implode(' ', array_values($slots)));
		$text = self::_maybeTransition($match, $text, $priority);
		$text = self::_softenRepeatedStarter($match, $text, $priority);
		if (class_exists('MatchCommentaryStyleService')) {
			$text = MatchCommentaryStyleService::refineActionText($match, $text, $actionType, $priority, $slots);
		}
		self::_rememberText($match, $text, $priority, $slots);
		if (class_exists('MatchDirectorEngineService')) {
			MatchDirectorEngineService::rememberEmission($match, $actionType, $priority, $text, $slots);
		}
		return $text;
	}

	public static function canEmitStoryGroup(SimulationMatch $match, $group, $importance) {
		$priority = max((int) $importance, isset($match->commentaryPipelineMemory['last_priority']) ? (int) $match->commentaryPipelineMemory['last_priority'] : 0);
		if ($priority >= 90) {
			return true;
		}
		$key = 'story_group_' . (string) $group;
		if (!isset($match->commentaryPipelineLastMinuteByGroup) || !is_array($match->commentaryPipelineLastMinuteByGroup)) {
			$match->commentaryPipelineLastMinuteByGroup = array();
		}
		$last = isset($match->commentaryPipelineLastMinuteByGroup[$key]) ? (int) $match->commentaryPipelineLastMinuteByGroup[$key] : -99;
		if (((int) $match->minute - $last) < 6 && $priority < 60) {
			return false;
		}
		$match->commentaryPipelineLastMinuteByGroup[$key] = (int) $match->minute;
		return true;
	}

	private static function _prepare(SimulationMatch $match) {
		if (!isset($match->commentaryPipelineMemory) || !is_array($match->commentaryPipelineMemory)) {
			$match->commentaryPipelineMemory = array();
		}
		if (!isset($match->commentaryPipelineMemory['recent_hashes'])) $match->commentaryPipelineMemory['recent_hashes'] = array();
		if (!isset($match->commentaryPipelineMemory['recent_starters'])) $match->commentaryPipelineMemory['recent_starters'] = array();
		if (!isset($match->commentaryPipelineMemory['recent_words'])) $match->commentaryPipelineMemory['recent_words'] = array();
		if (!isset($match->commentaryPipelineMemory['excitement'])) $match->commentaryPipelineMemory['excitement'] = 20;
	}

	private static function _normaliseSlots(array $slots) {
		$out = array();
		foreach ($slots as $slot => $text) {
			$text = trim((string) $text);
			if ($text === '') continue;
			$out[(string) $slot] = $text;
		}
		return $out;
	}

	private static function _filterSlots(SimulationMatch $match, array $slots, $priority) {
		$out = array();
		foreach ($slots as $slot => $text) {
			if ($slot !== 'action' && self::_slotRepeatsAction($slots, $slot, $text)) {
				continue;
			}
			if ($slot !== 'action' && $priority < 60 && self::_hasRepeatedWatchWord($match, $text)) {
				continue;
			}
			if ($slot !== 'action' && self::_textWasRecentlyUsed($match, $text) && $priority < 90) {
				continue;
			}
			$out[$slot] = $text;
		}
		if (!isset($out['action']) && isset($slots['action'])) {
			$out['action'] = $slots['action'];
		}
		return $out;
	}

	private static function _dropContradictingSlots($actionType, array $slots) {
		$type = (string) $actionType;
		$isGoal = self::_isGoalAction($type);
		$isMiss = strpos($type, 'daneben') !== false
			|| strpos($type, 'kein_Tor') !== false
			|| strpos($type, 'verschossen') !== false
			|| strpos($type, 'verloren') !== false;
		$isShotNoGoal = !$isGoal && (strpos($type, 'Torschuss') !== false || strpos($type, 'Abschluss') !== false || $isMiss);
		if ($isGoal) {
			foreach (array('story', 'weather', 'scene', 'narrative', 'identity', 'longterm') as $slot) {
				unset($slots[$slot]);
			}
			if (isset($slots['attribute']) && self::_soundsLikeFailure((string) $slots['attribute'])) {
				unset($slots['attribute']);
			}
			if (isset($slots['playstyle']) && self::_soundsLikeFailure((string) $slots['playstyle'])) {
				unset($slots['playstyle']);
			}
		}
		if (!$isGoal) {
			foreach (array('context', 'emotion', 'followup', 'director') as $slot) {
				if (!isset($slots[$slot])) {
					continue;
				}
				$text = (string) $slots[$slot];
				if (preg_match('/\b(Treffer|Tor|Jubel|Titelgewinn|Geschichte schreiben)\b/u', $text)) {
					unset($slots[$slot]);
				}
			}
		}
		if ($isShotNoGoal) {
			foreach (array('playstyle', 'context', 'emotion', 'followup', 'director') as $slot) {
				if (!isset($slots[$slot])) {
					continue;
				}
				$text = (string) $slots[$slot];
				if (self::_soundsLikeGoal($text)) {
					unset($slots[$slot]);
				}
			}
		}
		if (strpos($type, 'Pass') !== false || strpos($type, 'Langball') !== false) {
			unset($slots['attribute']);
		}
		if (strpos($type, 'Torschuss') !== false && !self::_isGoalAction($type)) {
			if (isset($slots['attribute']) && preg_match('/(Abschluss|mehr drin|nicht sauber|verzieht|Druck)/u', (string) $slots['attribute'])) {
				unset($slots['attribute']);
			}
		}
		return $slots;
	}

	private static function _soundsLikeGoal($text) {
		return (bool) preg_match('/\b(TOR|Tor|Torjäger|Treffer|Jubel|trifft|vollendet|drückt den Ball|über die Linie|eiskalt|Instinkt pur|einschlägt|schlägt .* ein)\b/iu', (string) $text);
	}

	private static function _soundsLikeFailure($text) {
		return (bool) preg_match('/(mehr drin|nicht sauber|verzieht|vorbei|ungenau|zu leicht|zu spät|Fehler|misslingt|verpufft|kommt nicht|bekommt .* nicht|landet beim Gegner)/iu', (string) $text);
	}

	private static function _sortSlots(array $slots) {
		$order = self::$SLOT_ORDER;
		uksort($slots, function($a, $b) use ($order) {
			$pa = isset($order[$a]) ? $order[$a] : 99;
			$pb = isset($order[$b]) ? $order[$b] : 99;
			if ($pa === $pb) return 0;
			return ($pa < $pb) ? -1 : 1;
		});
		return $slots;
	}

	private static function _limitSlots(array $slots, $priority, $excitement, $overrideLimit = null) {
		$limit = 1;
		if ($priority >= 95) {
			$limit = 4;
		} elseif ($priority >= 80 || $excitement >= 82) {
			$limit = 3;
		} elseif ($priority >= 45 || $excitement >= 55) {
			$limit = 2;
		}
		if ($overrideLimit !== null && (int) $overrideLimit > 0) {
			$limit = max(1, min($limit, (int) $overrideLimit));
		}
		$out = array();
		foreach ($slots as $slot => $text) {
			if (count($out) >= $limit && $slot !== 'action') {
				continue;
			}
			$out[$slot] = $text;
		}
		return $out;
	}

	private static function _slotRepeatsAction(array $slots, $slot, $text) {
		if ($slot === 'action' || !isset($slots['action'])) {
			return false;
		}
		$action = self::_normalText($slots['action']);
		$candidate = self::_normalText($text);
		$pairs = array(
			array('pass', 'ungenau'),
			array('abschluss', 'nicht sauber'),
			array('zweikampf', 'duell'),
			array('regen', 'rutsch'),
			array('fluegel', 'aussen'),
			array('stellt um', 'linien'),
			array('taktik', 'stellt um')
		);
		if ($action !== '' && $candidate !== '') {
			if ($action === $candidate || strpos($action, $candidate) !== false || strpos($candidate, $action) !== false) {
				return true;
			}
			$actionTactic = (strpos($action, 'stellt um') !== false || strpos($action, 'taktik') !== false || strpos($action, 'linien') !== false);
			$candidateTactic = (strpos($candidate, 'stellt um') !== false || strpos($candidate, 'taktik') !== false || strpos($candidate, 'linien') !== false);
			if ($actionTactic && $candidateTactic) {
				return true;
			}
		}
		foreach ($pairs as $pair) {
			if (strpos($action, $pair[0]) !== false && strpos($candidate, $pair[1]) !== false) {
				return true;
			}
			if (strpos($action, $pair[1]) !== false && strpos($candidate, $pair[0]) !== false) {
				return true;
			}
		}
		return false;
	}

	private static function _maybeTransition(SimulationMatch $match, $text, $priority) {
		if ($priority >= 90 || (int) $match->storyAttackStep < 3) {
			return $text;
		}
		if (SimulationHelper::getMagicNumber(1, 100) > 22) {
			return $text;
		}
		$options = array(
			'Die Szene ist noch nicht vorbei.',
			'Der Druck hält an.',
			'Nur wenige Sekunden später geht es weiter.',
			'Doch damit nicht genug.'
		);
		return $options[array_rand($options)] . ' ' . $text;
	}

	private static function _softenRepeatedStarter(SimulationMatch $match, $text, $priority) {
		$starter = self::_starter($text);
		if ($starter === '' || $priority >= 90) {
			return $text;
		}
		$recent = isset($match->commentaryPipelineMemory['recent_starters']) ? $match->commentaryPipelineMemory['recent_starters'] : array();
		if (in_array($starter, $recent, true)) {
			$prefixes = array('Jetzt', 'Erneut', 'Kaum danach', 'Nach einem kurzen Moment');
			return $prefixes[array_rand($prefixes)] . ': ' . lcfirst($text);
		}
		return $text;
	}

	private static function _updateExcitement(SimulationMatch $match, $priority) {
		$current = self::_excitement($match);
		$current = max(0, $current - 2);
		if ($priority >= 90) $current += 22;
		elseif ($priority >= 70) $current += 14;
		elseif ($priority >= 50) $current += 8;
		elseif ((int) $match->storyPressureLevel >= 3) $current += 5;
		$match->commentaryPipelineMemory['excitement'] = max(0, min(100, $current));
		$match->commentaryPipelineMemory['last_priority'] = (int) $priority;
	}

	private static function _excitement(SimulationMatch $match) {
		return isset($match->commentaryPipelineMemory['excitement']) ? (int) $match->commentaryPipelineMemory['excitement'] : 20;
	}

	private static function _rememberText(SimulationMatch $match, $text, $priority, array $slots) {
		$hash = md5(self::_normalText($text));
		$match->commentaryPipelineMemory['recent_hashes'][] = $hash;
		$match->commentaryPipelineMemory['recent_hashes'] = array_slice($match->commentaryPipelineMemory['recent_hashes'], -12);
		$starter = self::_starter($text);
		if ($starter !== '') {
			$match->commentaryPipelineMemory['recent_starters'][] = $starter;
			$match->commentaryPipelineMemory['recent_starters'] = array_slice($match->commentaryPipelineMemory['recent_starters'], -5);
		}
		foreach (self::_watchWordsIn($text) as $word) {
			$match->commentaryPipelineMemory['recent_words'][] = $word;
		}
		$match->commentaryPipelineMemory['recent_words'] = array_slice(array_values(array_unique($match->commentaryPipelineMemory['recent_words'])), -8);
		$match->commentaryPipelineMemory['last_slots'] = array_keys($slots);
		$match->commentaryPipelineMemory['last_priority'] = (int) $priority;
		$match->commentaryPipelineMemory['last_minute'] = (int) $match->minute;
	}

	private static function _textWasRecentlyUsed(SimulationMatch $match, $text) {
		$hash = md5(self::_normalText($text));
		$recent = isset($match->commentaryPipelineMemory['recent_hashes']) ? $match->commentaryPipelineMemory['recent_hashes'] : array();
		return in_array($hash, $recent, true);
	}

	private static function _hasRepeatedWatchWord(SimulationMatch $match, $text) {
		$recent = isset($match->commentaryPipelineMemory['recent_words']) ? $match->commentaryPipelineMemory['recent_words'] : array();
		foreach (self::_watchWordsIn($text) as $word) {
			if (in_array($word, $recent, true)) {
				return true;
			}
		}
		return false;
	}

	private static function _watchWordsIn($text) {
		$out = array();
		$lower = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
		foreach (self::$WATCH_WORDS as $word => $flag) {
			if (strpos($lower, $word) !== false) {
				$out[] = $word;
			}
		}
		return $out;
	}

	private static function _starter($text) {
		$clean = trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)));
		if ($clean === '') return '';
		$parts = preg_split('/\s+/', $clean);
		return function_exists('mb_strtolower')
			? mb_strtolower(implode(' ', array_slice($parts, 0, min(2, count($parts)))), 'UTF-8')
			: strtolower(implode(' ', array_slice($parts, 0, min(2, count($parts)))));
	}

	private static function _normalText($text) {
		$text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
		return trim(preg_replace('/\s+/', ' ', $text));
	}

	private static function _isGoalAction($actionType) {
		$type = (string) $actionType;
		return $type === 'Tor'
			|| strpos($type, 'Tor_') === 0
			|| preg_match('/^Tor(?:\s|$)/u', $type)
			|| preg_match('/^Torwarttor\b/u', $type)
			|| strpos($type, 'Eigentor') !== false
			|| $type === 'Elfmeter_erfolg'
			|| $type === 'Elfmeter_getroffen'
			|| strpos($type, 'Elfmeter_erfolg_') === 0
			|| $type === 'Freistoss_treffer';
	}
}

?>
