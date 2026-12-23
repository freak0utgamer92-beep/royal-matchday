<?php

/**
 * Kommentatoren-Persönlichkeit für Match Commentary Engine V2.
 *
 * Diese Schicht verändert nicht die Simulation, sondern den Ton: ruhiger bei
 * Aufbauphasen, kürzer bei Kontern, emotionaler bei Highlights und variabler
 * bei wiederkehrenden Satzanfängen oder Adjektiven.
 */
class MatchCommentaryStyleService {

	private static $ADJECTIVE_VARIANTS = array(
		'stark' => array('sehenswert', 'überzeugend', 'kompromisslos'),
		'beeindruckend' => array('bemerkenswert', 'sehenswert', 'auffällig'),
		'hervorragend' => array('überragend', 'mustergültig', 'souverän'),
		'perfekt' => array('präzise', 'mustergültig', 'genau richtig'),
		'clever' => array('überlegt', 'abgezockt', 'mit gutem Timing'),
		'eiskalt' => array('überlegt', 'abgezockt', 'nervenstark'),
		'gefährlich' => array('brisant', 'heikel', 'vielversprechend'),
		'plötzlich' => array('auf einmal', 'unvermittelt', 'mit einem Mal')
	);

	private static $CALM_OPENERS = array(
		'Beide Mannschaften wählen gerade den kontrollierten Weg.',
		'Für einen Moment nimmt das Spiel etwas Tempo heraus.',
		'Die Partie sortiert sich in dieser Phase neu.'
	);

	private static $FAST_OPENERS = array(
		'Jetzt geht es schnell.',
		'Ballgewinn. Sofort der Blick nach vorne.',
		'Kaum ist der Ball erobert, zieht das Tempo an.'
	);

	private static $HIGHLIGHT_OPENERS = array(
		'Was für eine Szene.',
		'Damit war nun wirklich nicht zu rechnen.',
		'Jetzt spürt man die Spannung im ganzen Stadion.'
	);

	private static $QUESTIONS = array(
		'Kann {ma1} diesen Druck aufrechterhalten?',
		'Wie lange hält {ma2} diesem Ansturm noch stand?',
		'Findet {ma2} jetzt noch eine Antwort?'
	);

	public static function refineActionText(SimulationMatch $match, $text, $actionType, $priority, array $slots = array()) {
		self::_ensure($match);
		$text = self::_clean($text);
		if ($text === '') return '';
		$text = self::_replaceRepeatedAdjectives($match, $text);
		$text = self::_shapeByTempo($match, $text, $actionType, $priority);
		$text = self::_avoidRepeatedStarter($match, $text, $priority);
		$text = self::_maybeQuestion($match, $text, $priority);
		self::_remember($match, $text, $priority);
		return $text;
	}

	public static function refineStoryText(SimulationMatch $match, $text, $actionType, $priority) {
		self::_ensure($match);
		$text = self::_clean($text);
		if ($text === '') return '';
		$text = self::_replaceRepeatedAdjectives($match, $text);
		$text = self::_storyTone($match, $text, $actionType, $priority);
		$text = self::_avoidRepeatedStarter($match, $text, $priority);
		self::_remember($match, $text, $priority);
		return $text;
	}

	private static function _ensure(SimulationMatch $match) {
		if (!isset($match->commentaryStyleMemory) || !is_array($match->commentaryStyleMemory)) {
			$match->commentaryStyleMemory = array();
		}
		if (!isset($match->commentaryStyleMemory['recent_starters'])) $match->commentaryStyleMemory['recent_starters'] = array();
		if (!isset($match->commentaryStyleMemory['recent_adjectives'])) $match->commentaryStyleMemory['recent_adjectives'] = array();
		if (!isset($match->commentaryStyleMemory['recent_lengths'])) $match->commentaryStyleMemory['recent_lengths'] = array();
		if (!isset($match->commentaryStyleMemory['last_question_minute'])) $match->commentaryStyleMemory['last_question_minute'] = -99;
	}

	private static function _clean($text) {
		$text = trim(preg_replace('/\s+/', ' ', (string) $text));
		$text = preg_replace('/!{3,}/', '!', $text);
		$text = preg_replace('/\?{2,}/', '?', $text);
		return trim($text);
	}

	private static function _replaceRepeatedAdjectives(SimulationMatch $match, $text) {
		$recent = isset($match->commentaryStyleMemory['recent_adjectives']) ? $match->commentaryStyleMemory['recent_adjectives'] : array();
		foreach (self::$ADJECTIVE_VARIANTS as $word => $variants) {
			if (!in_array($word, $recent, true)) {
				continue;
			}
			if (stripos($text, $word) === false) {
				continue;
			}
			$replacement = $variants[array_rand($variants)];
			$text = preg_replace('/\b' . preg_quote($word, '/') . '\b/iu', $replacement, $text, 1);
		}
		return $text;
	}

	private static function _shapeByTempo(SimulationMatch $match, $text, $actionType, $priority) {
		$type = (string) $actionType;
		$isCounter = strpos($type, 'counter') !== false || (isset($match->storySceneAttackType) && (string) $match->storySceneAttackType === 'counter');
		if ($isCounter && (int) $priority >= 35 && self::_canOpen($match, 'fast', 6)) {
			self::_markOpen($match, 'fast');
			return self::$FAST_OPENERS[array_rand(self::$FAST_OPENERS)] . ' ' . $text;
		}
		if ((int) $priority >= 90 && self::_canOpen($match, 'highlight', 4)) {
			self::_markOpen($match, 'highlight');
			return self::$HIGHLIGHT_OPENERS[array_rand(self::$HIGHLIGHT_OPENERS)] . ' ' . $text;
		}
		if ((int) $priority <= 20 && (int) $match->minute >= 20 && self::_canOpen($match, 'calm', 10) && SimulationHelper::getMagicNumber(1, 100) <= 14) {
			self::_markOpen($match, 'calm');
			return self::$CALM_OPENERS[array_rand(self::$CALM_OPENERS)] . ' ' . $text;
		}
		return $text;
	}

	private static function _storyTone(SimulationMatch $match, $text, $actionType, $priority) {
		if ((int) $priority >= 90 && self::_canOpen($match, 'story_highlight', 3)) {
			self::_markOpen($match, 'story_highlight');
			return self::$HIGHLIGHT_OPENERS[array_rand(self::$HIGHLIGHT_OPENERS)] . ' ' . $text;
		}
		if ((int) $match->minute >= 82 && (int) $priority >= 45 && self::_canOpen($match, 'late_tension', 5)) {
			self::_markOpen($match, 'late_tension');
			return 'Jetzt bekommt jeder Satz ein anderes Gewicht. ' . $text;
		}
		return $text;
	}

	private static function _avoidRepeatedStarter(SimulationMatch $match, $text, $priority) {
		$starter = self::_starter($text);
		if ($starter === '' || (int) $priority >= 90) {
			return $text;
		}
		$recent = isset($match->commentaryStyleMemory['recent_starters']) ? $match->commentaryStyleMemory['recent_starters'] : array();
		if (!in_array($starter, $recent, true)) {
			return $text;
		}
		$options = array('Erneut', 'Kurz darauf', 'Mit einem Mal', 'In dieser Phase');
		return $options[array_rand($options)] . ': ' . lcfirst($text);
	}

	private static function _maybeQuestion(SimulationMatch $match, $text, $priority) {
		if ((int) $priority < 45 || (int) $match->minute < 55) {
			return $text;
		}
		if (((int) $match->minute - (int) $match->commentaryStyleMemory['last_question_minute']) < 18) {
			return $text;
		}
		if (SimulationHelper::getMagicNumber(1, 100) > 9) {
			return $text;
		}
		$q = self::$QUESTIONS[array_rand(self::$QUESTIONS)];
		$q = str_replace('{ma1}', $match->homeTeam->name, $q);
		$q = str_replace('{ma2}', $match->guestTeam->name, $q);
		$match->commentaryStyleMemory['last_question_minute'] = (int) $match->minute;
		return $text . ' ' . $q;
	}

	private static function _remember(SimulationMatch $match, $text, $priority) {
		$starter = self::_starter($text);
		if ($starter !== '') {
			$match->commentaryStyleMemory['recent_starters'][] = $starter;
			$match->commentaryStyleMemory['recent_starters'] = array_slice($match->commentaryStyleMemory['recent_starters'], -8);
		}
		foreach (array_keys(self::$ADJECTIVE_VARIANTS) as $word) {
			if (stripos($text, $word) !== false) {
				$match->commentaryStyleMemory['recent_adjectives'][] = $word;
			}
		}
		$match->commentaryStyleMemory['recent_adjectives'] = array_slice(array_values(array_unique($match->commentaryStyleMemory['recent_adjectives'])), -10);
		$match->commentaryStyleMemory['recent_lengths'][] = strlen((string) $text);
		$match->commentaryStyleMemory['recent_lengths'] = array_slice($match->commentaryStyleMemory['recent_lengths'], -8);
		$match->commentaryStyleMemory['last_priority'] = (int) $priority;
	}

	private static function _starter($text) {
		$text = trim((string) $text);
		if ($text === '') return '';
		$parts = preg_split('/\s+/', $text);
		return function_exists('mb_strtolower') ? mb_strtolower((string) $parts[0], 'UTF-8') : strtolower((string) $parts[0]);
	}

	private static function _canOpen(SimulationMatch $match, $group, $gap) {
		$key = 'last_open_' . (string) $group;
		$last = isset($match->commentaryStyleMemory[$key]) ? (int) $match->commentaryStyleMemory[$key] : -99;
		return ((int) $match->minute - $last) >= (int) $gap;
	}

	private static function _markOpen(SimulationMatch $match, $group) {
		$match->commentaryStyleMemory['last_open_' . (string) $group] = (int) $match->minute;
	}
}

?>
