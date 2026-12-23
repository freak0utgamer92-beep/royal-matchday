<?php

/**
 * Competition and match-importance layer for Match Commentary Engine V2.
 *
 * The service does not change match results. It interprets the available match
 * metadata and turns stakes, knockout pressure, live score and late phases into
 * commentary context.
 */
class MatchContextCommentaryService {

	public static function buildContext(SimulationMatch $match) {
		$cupName = trim((string) $match->cupName);
		$roundName = trim((string) $match->cupRoundName);
		$type = strtolower(trim((string) $match->type));
		$isCup = ($cupName !== '');
		$isFriendly = (!$isCup && ($type === 'friendly' || $type === 'freundschaft' || strpos($type, 'friendly') !== false));
		$isFinal = self::_contains($roundName, array('finale', 'final'));
		$isSemi = self::_contains($roundName, array('halbfinale', 'semi'));
		$isKnockout = $isCup || $isFinal || $isSemi;
		$isInternational = self::_contains($cupName, array('champions', 'europa', 'conference', 'international'));
		$isFirstLeg = self::_contains($roundName . ' ' . (string) $match->cupRoundGroup, array('hinspiel', 'first leg'));
		$isSecondLeg = self::_contains($roundName . ' ' . (string) $match->cupRoundGroup, array('rückspiel', 'rueckspiel', 'second leg'));
		$isDerby = !empty($match->isDerby) || !empty($match->stakesDerby) || !empty($match->rivalryMatch);
		$isRivalry = $isDerby || !empty($match->isRivalry) || !empty($match->stakesRivalry);
		$importance = self::importanceScore($match);
		$ctx = array(
			'ready' => true,
			'competition' => $isCup ? $cupName : ($isFriendly ? 'Testspiel' : 'Ligaspiel'),
			'round' => $roundName,
			'is_cup' => $isCup,
			'is_friendly' => $isFriendly,
			'is_final' => $isFinal,
			'is_semifinal' => $isSemi,
			'is_knockout' => $isKnockout,
			'is_international' => $isInternational,
			'is_first_leg' => $isFirstLeg,
			'is_second_leg' => $isSecondLeg,
			'is_derby' => $isDerby,
			'is_rivalry' => $isRivalry,
			'title_race' => !empty($match->stakesTitleRace),
			'promotion_race' => !empty($match->stakesPromotionRace),
			'relegation_fight' => !empty($match->stakesRelegationRace),
			'simultaneous_matchday' => !empty($match->stakesSimultaneousMatchday),
			'extra_time_possible' => !empty($match->penaltyShootingEnabled) || $isKnockout,
			'penalty_possible' => !empty($match->penaltyShootingEnabled),
			'matchday' => isset($match->matchday) ? (int) $match->matchday : 0,
			'importance' => $importance,
			'narrative' => self::narrative($match, $importance)
		);
		$match->storyMatchContext = $ctx;
		return $ctx;
	}

	public static function importanceScore(SimulationMatch $match) {
		$score = 40;
		$type = strtolower(trim((string) $match->type));
		if ($type === 'friendly' || $type === 'freundschaft' || strpos($type, 'friendly') !== false) {
			$score = 10;
		}
		if (trim((string) $match->cupName) !== '') {
			$score = max($score, 62);
		}
		$round = trim((string) $match->cupRoundName);
		if (self::_contains($round, array('achtelfinale', 'viertelfinale', 'quarter', 'round of'))) {
			$score = max($score, 74);
		}
		if (self::_contains($round, array('halbfinale', 'semi'))) {
			$score = max($score, 85);
		}
		if (self::_contains($round, array('finale', 'final'))) {
			$score = 100;
		}
		if (!empty($match->stakesTitleRace)) $score = max($score, 88);
		if (!empty($match->stakesPromotionRace)) $score = max($score, 82);
		if (!empty($match->stakesRelegationRace)) $score = max($score, 78);
		if (!empty($match->isDerby) || !empty($match->stakesDerby) || !empty($match->rivalryMatch)) $score = max($score, 72);
		if (!empty($match->penaltyShootingEnabled)) $score = max($score, 76);
		if ((int) $match->minute >= 80) $score += 8;
		return max(0, min(100, $score));
	}

	public static function narrative(SimulationMatch $match, $importance = null) {
		$importance = ($importance === null) ? self::importanceScore($match) : (int) $importance;
		$homeGoals = (int) $match->homeTeam->getGoals();
		$guestGoals = (int) $match->guestTeam->getGoals();
		$goalDiff = abs($homeGoals - $guestGoals);
		if ((int) $match->minute >= 90 && !empty($match->penaltyShootingEnabled) && $homeGoals === $guestGoals) {
			return 'elfmeterschießen_droht';
		}
		if ((int) $match->minute > 90) {
			return 'verlaengerungskrimi';
		}
		if ((int) $match->minute >= 84 && $goalDiff <= 1 && $importance >= 70) {
			return 'last_minute_krimi';
		}
		if (!empty($match->isDerby) || !empty($match->stakesDerby) || !empty($match->rivalryMatch)) {
			return 'derby';
		}
		if (trim((string) $match->cupName) !== '' && $importance >= 75) {
			return 'pokaldrama';
		}
		if (!empty($match->stakesRelegationRace)) {
			return 'abstiegskrimi';
		}
		if (!empty($match->stakesTitleRace)) {
			return 'titelrennen';
		}
		if ($homeGoals + $guestGoals >= 5) {
			return 'torfestival';
		}
		if ((string) $match->storyMatchCharacter !== '') {
			return (string) $match->storyMatchCharacter;
		}
		return ($importance >= 70) ? 'bedeutendes_spiel' : 'ligarhythmus';
	}

	public static function wantsStory(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance) {
		$ctx = self::buildContext($match);
		if ((int) $ctx['importance'] < 55 && (int) $match->minute < 70) {
			return false;
		}
		if (self::_isMajorAction($actionType)) {
			return true;
		}
		if ((int) $match->minute >= 84 && (int) $ctx['importance'] >= 70) {
			return SimulationHelper::getMagicNumber(1, 100) <= 45;
		}
		if (!empty($ctx['is_derby']) && (strpos((string) $actionType, 'Karte') !== false || strpos((string) $actionType, 'Zweikampf') !== false)) {
			return SimulationHelper::getMagicNumber(1, 100) <= 45;
		}
		if ((int) $ctx['importance'] >= 80 && (int) $importance >= 30) {
			return SimulationHelper::getMagicNumber(1, 100) <= 50;
		}
		return SimulationHelper::getMagicNumber(1, 100) <= 14;
	}

	public static function buildStoryText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$ctx = self::buildContext($match);
		$group = self::_group($match, $actionType, $ctx);
		if (!self::_canSpeak($match, 'context_story_' . $group, self::_cooldown($group))) {
			return '';
		}
		$text = self::_textForGroup($match, $actionType, $team, $opponent, $ctx, $group, $focusPlayer);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'context_story_' . $group);
		return $text;
	}

	public static function buildActionText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$ctx = self::buildContext($match);
		if ((int) $ctx['importance'] < 70 && !self::_isMajorAction($actionType)) {
			return '';
		}
		$group = self::_group($match, $actionType, $ctx);
		if (!self::_canSpeak($match, 'context_action_' . $group, self::_cooldown($group) + 3)) {
			return '';
		}
		$chance = 16 + (int) floor(((int) $ctx['importance'] - 50) / 2);
		if (self::_isMajorAction($actionType)) $chance += 22;
		if ((int) $match->minute >= 84) $chance += 14;
		if (SimulationHelper::getMagicNumber(1, 100) > max(6, min(78, $chance))) {
			return '';
		}
		$text = self::_textForGroup($match, $actionType, $team, $opponent, $ctx, $group, $focusPlayer);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'context_action_' . $group);
		return $text;
	}

	private static function _group(SimulationMatch $match, $actionType, array $ctx) {
		$type = (string) $actionType;
		if ((int) $match->minute > 90) return 'extra_time';
		if (!empty($ctx['penalty_possible']) && (int) $match->minute >= 89 && (int) $match->homeTeam->getGoals() === (int) $match->guestTeam->getGoals()) return 'penalty_pressure';
		if (strpos($type, 'Tor') !== false || $type === 'Elfmeter_erfolg' || $type === 'Freistoss_treffer') return 'goal';
		if (strpos($type, 'Karte') !== false) return !empty($ctx['is_derby']) ? 'derby_heat' : 'discipline';
		if (strpos($type, 'Elfmeter') !== false) return 'penalty';
		if ((int) $match->minute >= 84) return 'late';
		if (!empty($ctx['is_final'])) return 'final';
		if (!empty($ctx['is_derby'])) return 'derby';
		if (!empty($ctx['relegation_fight'])) return 'relegation';
		if (!empty($ctx['promotion_race'])) return 'promotion';
		if (!empty($ctx['title_race'])) return 'title';
		if (!empty($ctx['is_cup'])) return 'cup';
		return 'importance';
	}

	private static function _textForGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, array $ctx, $group, $focusPlayer = null) {
		$teamName = (string) $team->name;
		$opponentName = (string) $opponent->name;
		$score = (int) $match->homeTeam->getGoals() . ':' . (int) $match->guestTeam->getGoals();
		switch ($group) {
			case 'goal':
				if (!empty($ctx['is_final'])) return 'Dieses Tor könnte Geschichte schreiben. Beim Stand von ' . $score . ' explodiert die Bedeutung dieses Finales.';
				if (!empty($ctx['is_derby'])) return 'Der Jubel kennt keine Grenzen. In einem Derby fühlt sich jeder Treffer doppelt groß an.';
				if (!empty($ctx['title_race'])) return 'Mit diesem Treffer rückt ' . $teamName . ' dem großen Ziel im Titelrennen ein Stück näher.';
				if (!empty($ctx['promotion_race'])) return 'Mit diesem Tor ist ' . $teamName . ' aktuell klar auf Aufstiegskurs.';
				if (!empty($ctx['relegation_fight'])) return 'Dieser Treffer kann im Abstiegskampf Gold wert sein. ' . $opponentName . ' steht jetzt enorm unter Druck.';
				if (!empty($ctx['is_cup'])) return 'Im Pokal kann genau so ein Moment eine ganze Runde entscheiden.';
				return 'Dieser Treffer verändert die Geschichte dieses Spiels sofort.';
			case 'late':
				return 'Die Spannung im Stadion ist kaum noch auszuhalten. Jeder Ballkontakt kann jetzt spielentscheidend sein.';
			case 'extra_time':
				return '90 Minuten haben nicht gereicht. Jetzt zählt jede Kraftreserve, und jeder Fehler kann sofort das Ende bedeuten.';
			case 'penalty_pressure':
				return 'Nur noch wenige Augenblicke trennen beide Mannschaften von einer möglichen Entscheidung vom Punkt. Jetzt entscheidet auch die Nervenstärke.';
			case 'final':
				return 'Beide Mannschaften spüren, dass heute der wichtigste Abend der Saison laufen könnte. Niemand will den entscheidenden Fehler machen.';
			case 'derby':
				return 'Die ersten Szenen zeigen es deutlich: In diesem Derby wird kein Zweikampf verschenkt.';
			case 'derby_heat':
				return 'Das Derby wird zunehmend hitziger. Die Emotionen kochen jetzt spürbar hoch.';
			case 'discipline':
				return 'Diese Szene verändert den Ton der Partie. Ab jetzt muss ' . $teamName . ' in den Zweikämpfen noch genauer aufpassen.';
			case 'penalty':
				return 'Plötzlich steht dieses Spiel an einem Kipppunkt. Ein Elfmeter kann die komplette Dramaturgie verändern.';
			case 'title':
				return 'Mit diesem Ergebnis wäre ' . $teamName . ' im Titelrennen einen großen Schritt weiter. Jede Aktion bekommt zusätzliches Gewicht.';
			case 'promotion':
				return 'In dieser Phase geht es nicht nur um drei Punkte. ' . $teamName . ' spürt die Bedeutung im Aufstiegsrennen.';
			case 'relegation':
				return 'Für ' . $teamName . ' zählt heute jeder Meter. Im Abstiegskampf kann ein einziger Fehler die ganze Rechnung verändern.';
			case 'cup':
				return 'Heute gibt es im Pokal keine zweite Chance. Der Verlierer muss den Wettbewerb verlassen.';
		}
		if ((int) $ctx['importance'] >= 80) {
			return 'Das ist kein gewöhnliches Spiel. Die Bedeutung ist in jeder Aktion spürbar.';
		}
		return '';
	}

	private static function _isMajorAction($actionType) {
		$type = (string) $actionType;
		return strpos($type, 'Tor') !== false
			|| strpos($type, 'Elfmeter') !== false
			|| strpos($type, 'Karte_rot') !== false
			|| strpos($type, 'Verletzung') !== false
			|| strpos($type, 'Torschuss') !== false;
	}

	private static function _cooldown($group) {
		if ($group === 'goal') return 1;
		if ($group === 'late' || $group === 'penalty_pressure') return 8;
		if ($group === 'derby_heat' || $group === 'discipline') return 12;
		return 16;
	}

	private static function _canSpeak(SimulationMatch $match, $group, $gap) {
		if (!isset($match->storyContextLastMinuteByGroup) || !is_array($match->storyContextLastMinuteByGroup)) {
			$match->storyContextLastMinuteByGroup = array();
		}
		$last = isset($match->storyContextLastMinuteByGroup[$group]) ? (int) $match->storyContextLastMinuteByGroup[$group] : -99;
		return ((int) $match->minute - $last) >= (int) $gap;
	}

	private static function _remember(SimulationMatch $match, $group) {
		if (!isset($match->storyContextLastMinuteByGroup) || !is_array($match->storyContextLastMinuteByGroup)) {
			$match->storyContextLastMinuteByGroup = array();
		}
		if (!isset($match->storyContextMemory) || !is_array($match->storyContextMemory)) {
			$match->storyContextMemory = array();
		}
		$match->storyContextLastMinuteByGroup[$group] = (int) $match->minute;
		$match->storyContextMemory['last_group'] = (string) $group;
		$match->storyContextMemory['last_minute'] = (int) $match->minute;
	}

	private static function _contains($haystack, array $needles) {
		$haystack = strtolower((string) $haystack);
		foreach ($needles as $needle) {
			if ($needle !== '' && strpos($haystack, strtolower((string) $needle)) !== false) {
				return true;
			}
		}
		return false;
	}
}

?>
