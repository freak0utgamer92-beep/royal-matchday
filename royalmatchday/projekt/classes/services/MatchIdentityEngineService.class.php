<?php

/**
 * Match Identity Engine fuer Match Commentary Engine V2.
 *
 * Diese Ebene erkennt, welche Art von Spiel gerade entsteht: Pressingduell,
 * Abwehrschlacht, Chaosspiel, Ballbesitzpartie, Konterspiel, Derbykrimi usw.
 * Sie liefert damit Sprache fuer Kommentator, Director und spaetere Analyse.
 */
class MatchIdentityEngineService {

	public static function track(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $focusPlayer = null) {
		self::_ensure($match);
		$type = (string) $actionType;
		$m =& $match->storyMatchIdentityMemory;
		$m['actions_total']++;
		self::_bump($m, 'team_actions_' . (int) $activeTeam->id, 1);

		if (self::_isGoalAction($type)) self::_bump($m, 'goals', 1);
		if (strpos($type, 'Torschuss') !== false || strpos($type, 'Abschluss') !== false) self::_bump($m, 'shots', 1);
		if (!empty($match->tickerBigChance) || strpos($type, 'Duell_vor_Abschluss') !== false) self::_bump($m, 'big_chances', 1);
		if (strpos($type, 'Pass') !== false || strpos($type, 'implied_pass') !== false || strpos($type, 'Seitenwechsel') !== false) self::_bump($m, 'passes', 1);
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'turnover') !== false) self::_bump($m, 'turnovers', 1);
		if (strpos($type, 'pressing') !== false) self::_bump($m, 'pressing', 1);
		if (strpos($type, 'Zweikampf') !== false || strpos($type, 'Duell') !== false || strpos($type, 'micro_duel') !== false) self::_bump($m, 'duels', 1);
		if (strpos($type, 'Karte') !== false) self::_bump($m, 'cards', 1);
		if (strpos($type, 'Verletzung') !== false) self::_bump($m, 'injuries', 1);
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Elfmeter') !== false) self::_bump($m, 'standards', 1);
		if (strpos($type, 'Pfosten') !== false || strpos($type, 'Latte') !== false || strpos($type, 'Aluminium') !== false) self::_bump($m, 'aluminium', 1);
		if (strpos($type, 'TW_haelt') !== false || strpos($type, 'Parade') !== false) self::_bump($m, 'saves', 1);
		if (!empty($match->tickerZoneSwitch) || (isset($match->storySceneAttackType) && (string) $match->storySceneAttackType === 'wing')) self::_bump($m, 'wing_actions', 1);
		if (isset($match->storySceneAttackType) && (string) $match->storySceneAttackType === 'counter') self::_bump($m, 'counter_actions', 1);
		if (isset($match->storySceneAttackType) && (string) $match->storySceneAttackType === 'controlled') self::_bump($m, 'controlled_actions', 1);
		if (isset($match->weatherType) && (string) $match->weatherType === 'rain') self::_bump($m, 'weather_chaos', 1);

		self::_detectTwists($match, $activeTeam, $type);
		self::_recalculate($match);
	}

	public static function wantsStory(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance, $focusPlayer = null) {
		self::_ensure($match);
		if ((int) $match->minute < 18) {
			return false;
		}
		if ((int) $importance >= 85) {
			return true;
		}
		$identity = self::identity($match);
		$gap = self::_commentGap($identity);
		$group = self::_primaryGroup($identity);
		if (!self::_canSpeak($match, $group, $gap)) {
			return false;
		}
		if ((int) $match->minute >= 70 && self::_hasTwist($match)) {
			return SimulationHelper::getMagicNumber(1, 100) <= 55;
		}
		if ((int) ($identity['chaos_score'] ?? 0) >= 65 || (int) ($identity['intensity_score'] ?? 0) >= 70) {
			return SimulationHelper::getMagicNumber(1, 100) <= 35;
		}
		if ((int) ($identity['dominance_score'] ?? 0) >= 68 || (string) ($identity['match_style'] ?? '') !== 'ausgeglichen') {
			return SimulationHelper::getMagicNumber(1, 100) <= 24;
		}
		return SimulationHelper::getMagicNumber(1, 100) <= 12;
	}

	public static function buildStoryText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		self::_ensure($match);
		$identity = self::identity($match);
		$group = self::_primaryGroup($identity);
		self::_rememberGroup($match, $group);
		$twist = self::_twistText($match, $team, $opponent);
		if ($twist !== '') {
			return $twist;
		}
		if ((int) ($identity['chaos_score'] ?? 0) >= 72) {
			return 'Diese Partie hat inzwischen eine klare Identität: Sie wirkt völlig unberechenbar. Abpraller, zweite Bälle und hektische Strafraumszenen prägen den Rhythmus.';
		}
		if ((int) ($identity['intensity_score'] ?? 0) >= 74) {
			return 'Das entwickelt sich zu einem echten Abnutzungskampf. Jeder Zweikampf wird mit maximaler Intensität geführt.';
		}
		if ((int) ($identity['dominance_score'] ?? 0) >= 70) {
			$dominant = self::_dominantTeam($match);
			$other = self::_opponentFor($match, $dominant);
			if ($dominant && $other) {
				return $dominant->name . ' bestimmt dieses Spiel inzwischen klar. Es geht nicht nur um Ballbesitz, sondern um die gefährlicheren Aktionen.';
			}
		}
		switch ((string) ($identity['match_style'] ?? 'ausgeglichen')) {
			case 'pressing':
				return 'Dieses Spiel liest sich immer stärker wie ein Pressingduell. Beide Mannschaften schenken sich im Zentrum kaum einen Meter.';
			case 'counter':
				return 'Die Identität dieser Partie ist klar: Kaum ist der Ball gewonnen, geht es sofort wieder nach vorne.';
			case 'wing':
				return 'Der Charakter des Spiels entsteht über die Außenbahnen. Immer wieder wird das Feld breit gemacht und die Flanke gesucht.';
			case 'possession':
				return 'Das Spiel bekommt einen kontrollierten Ballbesitzcharakter. Geduldig wird auf die nächste Lücke gewartet.';
			case 'standard':
				return 'Ruhende Bälle werden langsam zum prägenden Thema dieser Partie. Jede Ecke und jeder Freistoß trägt Gefahr in sich.';
			case 'direct':
				return 'Dieses Spiel wird erstaunlich direkt geführt. Lange Aufbauphasen gibt es kaum, der Blick geht fast immer sofort nach vorne.';
			case 'physical':
				return 'Das entwickelt sich zu einer körperbetonten Partie. Im Zentrum wird um jeden Meter gerungen.';
			case 'technical':
				return 'Technisch hat diese Partie eine klare Handschrift. Viele Aktionen entstehen aus sauberem ersten Kontakt und engen Kombinationen.';
			case 'defensive':
				return 'Das Spiel nimmt den Charakter einer Abwehrschlacht an. Räume sind knapp, klare Chancen bleiben hart erarbeitet.';
			case 'offensive':
				return 'Diese Partie lebt von offensiven Momenten. Beide Teams finden immer wieder Wege in gefährliche Zonen.';
		}
		return self::_dnaText($identity);
	}

	public static function buildActionText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		self::_ensure($match);
		if ((int) $match->minute < 20 || !self::_canSpeak($match, 'action_identity', 10)) {
			return '';
		}
		$identity = self::identity($match);
		$text = '';
		if ((string) ($identity['match_rhythm'] ?? '') === 'wild') {
			$text = 'Das Spiel kennt momentan kaum Pausen.';
		} elseif ((string) ($identity['match_rhythm'] ?? '') === 'controlled') {
			$text = 'Beide Mannschaften legen viel Wert auf einen sauberen Spielaufbau.';
		} elseif ((string) ($identity['match_emotion'] ?? '') === 'heated') {
			$text = 'Die Emotionen kochen inzwischen auf beiden Seiten sichtbar hoch.';
		} elseif ((string) ($identity['match_chaos'] ?? '') === 'chaotic') {
			$text = 'Momentan wirkt die Partie völlig unberechenbar.';
		}
		if ($text !== '') {
			self::_rememberGroup($match, 'action_identity');
			return $text;
		}
		return '';
	}

	public static function identity(SimulationMatch $match) {
		self::_ensure($match);
		if (!isset($match->storyMatchIdentity) || !is_array($match->storyMatchIdentity)) {
			self::_recalculate($match);
		}
		return $match->storyMatchIdentity;
	}

	public static function directorHint(SimulationMatch $match) {
		$identity = self::identity($match);
		if ((string) ($identity['match_chaos'] ?? '') === 'chaotic') return 'chaos';
		if ((string) ($identity['match_intensity'] ?? '') === 'extreme') return 'intensity';
		if ((string) ($identity['match_emotion'] ?? '') === 'heated') return 'emotion';
		if ((int) ($identity['dominance_score'] ?? 0) >= 70) return 'dominance';
		return (string) ($identity['match_style'] ?? 'balanced');
	}

	private static function _ensure(SimulationMatch $match) {
		if (!isset($match->storyMatchIdentityMemory) || !is_array($match->storyMatchIdentityMemory)) {
			$match->storyMatchIdentityMemory = array();
		}
		if (!isset($match->storyMatchIdentityLastMinuteByGroup) || !is_array($match->storyMatchIdentityLastMinuteByGroup)) {
			$match->storyMatchIdentityLastMinuteByGroup = array();
		}
		if (!isset($match->storyMatchIdentity) || !is_array($match->storyMatchIdentity)) {
			$match->storyMatchIdentity = array();
		}
		$defaults = array(
			'actions_total' => 0, 'goals' => 0, 'shots' => 0, 'big_chances' => 0, 'passes' => 0,
			'turnovers' => 0, 'pressing' => 0, 'duels' => 0, 'cards' => 0, 'injuries' => 0,
			'standards' => 0, 'aluminium' => 0, 'saves' => 0, 'wing_actions' => 0,
			'counter_actions' => 0, 'controlled_actions' => 0, 'weather_chaos' => 0,
			'twists' => array()
		);
		foreach ($defaults as $key => $value) {
			if (!isset($match->storyMatchIdentityMemory[$key])) {
				$match->storyMatchIdentityMemory[$key] = $value;
			}
		}
	}

	private static function _recalculate(SimulationMatch $match) {
		$m = $match->storyMatchIdentityMemory;
		$total = max(1, (int) $m['actions_total']);
		$style = self::_style($match, $m, $total);
		$rhythmScore = min(100, (int) floor(($m['passes'] + $m['turnovers'] * 2 + $m['counter_actions'] * 3 + $m['shots'] * 4) / max(1, (int) $match->minute) * 18));
		$intensityScore = min(100, (int) ($m['duels'] * 5 + $m['pressing'] * 7 + $m['cards'] * 14 + $m['injuries'] * 12));
		$emotionScore = min(100, (int) ($intensityScore * 0.45 + self::_stakesScore($match) + $m['goals'] * 7 + $m['cards'] * 8));
		$chaosScore = min(100, (int) ($m['turnovers'] * 5 + $m['standards'] * 5 + $m['aluminium'] * 18 + $m['saves'] * 6 + $m['weather_chaos'] * 2 + (!empty($match->tickerBigChance) ? 10 : 0)));
		$dominanceScore = self::_dominanceScore($match);
		$match->storyMatchIdentity = array(
			'match_style' => $style,
			'match_rhythm' => self::_rhythm($rhythmScore, $chaosScore),
			'match_intensity' => self::_intensity($intensityScore),
			'match_emotion' => self::_emotion($emotionScore),
			'match_dominance' => self::_dominanceLabel($dominanceScore),
			'match_chaos' => self::_chaosLabel($chaosScore),
			'match_dna' => self::_dna($style, $rhythmScore, $intensityScore, $emotionScore, $chaosScore, $dominanceScore),
			'match_flow' => self::_flow($match),
			'rhythm_score' => $rhythmScore,
			'intensity_score' => $intensityScore,
			'emotion_score' => $emotionScore,
			'chaos_score' => $chaosScore,
			'dominance_score' => $dominanceScore,
			'twists' => isset($m['twists']) ? $m['twists'] : array()
		);
	}

	private static function _style(SimulationMatch $match, array $m, $total) {
		if ((int) $m['standards'] >= 5 && ((int) $m['standards'] / $total) >= 0.16) return 'standard';
		if ((int) $m['pressing'] >= 4 || (int) $match->storyPressureLevel >= 3) return 'pressing';
		if ((int) $m['counter_actions'] >= 3) return 'counter';
		if ((int) $m['wing_actions'] >= 4) return 'wing';
		if ((int) $m['controlled_actions'] >= 4 || ((int) $m['passes'] / $total) >= 0.42) return 'possession';
		if ((int) $m['duels'] >= 6 || (int) $m['cards'] >= 2) return 'physical';
		if ((int) $m['shots'] >= 8 || (int) $m['big_chances'] >= 3) return 'offensive';
		if ((int) $m['shots'] <= 2 && (int) $match->minute >= 30) return 'defensive';
		if ((int) $m['turnovers'] >= 5) return 'direct';
		return 'ausgeglichen';
	}

	private static function _rhythm($score, $chaosScore) {
		if ($chaosScore >= 72) return 'wild';
		if ($score >= 80) return 'very_fast';
		if ($score >= 60) return 'fast';
		if ($score >= 38) return 'normal';
		if ($score >= 20) return 'controlled';
		return 'slow';
	}

	private static function _intensity($score) {
		if ($score >= 80) return 'extreme';
		if ($score >= 58) return 'high';
		if ($score >= 30) return 'normal';
		return 'low';
	}

	private static function _emotion($score) {
		if ($score >= 78) return 'heated';
		if ($score >= 52) return 'emotional';
		if ($score >= 28) return 'present';
		return 'calm';
	}

	private static function _chaosLabel($score) {
		if ($score >= 72) return 'chaotic';
		if ($score >= 45) return 'unstable';
		return 'clean';
	}

	private static function _dominanceLabel($score) {
		if ($score >= 70) return 'clear';
		if ($score >= 55) return 'slight';
		return 'balanced';
	}

	private static function _dominanceScore(SimulationMatch $match) {
		$home = (int) $match->storyControlHome + (int) $match->storyDangerHome * 2;
		$guest = (int) $match->storyControlGuest + (int) $match->storyDangerGuest * 2;
		return max(0, min(100, abs($home - $guest)));
	}

	private static function _dna($style, $rhythmScore, $intensityScore, $emotionScore, $chaosScore, $dominanceScore) {
		$dna = array();
		if ($style === 'possession' || $style === 'technical') $dna[] = 'technisch';
		if ($style === 'physical' || $intensityScore >= 58) $dna[] = 'physisch';
		if ($emotionScore >= 52) $dna[] = 'emotional';
		if ($style === 'defensive') $dna[] = 'defensiv';
		if ($style === 'offensive' || $rhythmScore >= 60) $dna[] = 'offensiv';
		if ($chaosScore >= 60) $dna[] = 'chaos';
		if ($dominanceScore >= 70) $dna[] = 'dominant';
		if (!count($dna)) $dna[] = 'ausgeglichen';
		return $dna;
	}

	private static function _flow(SimulationMatch $match) {
		if ((int) $match->minute < 20) return 'abtasten';
		if ((int) $match->storyPressureLevel >= 3) return 'druckphase';
		if (self::_hasTwist($match)) return 'wendung';
		if ((int) $match->minute >= 75) return 'schlussphase';
		if ((int) $match->storyDirectorDramaScore >= 75) return 'drama';
		return 'spielphase';
	}

	private static function _detectTwists(SimulationMatch $match, SimulationTeam $activeTeam, $actionType) {
		$m =& $match->storyMatchIdentityMemory;
		if (!isset($m['twists']) || !is_array($m['twists'])) $m['twists'] = array();
		$score = (int) $match->homeTeam->getGoals() . ':' . (int) $match->guestTeam->getGoals();
		$lastScore = isset($m['last_score']) ? (string) $m['last_score'] : $score;
		if ($score !== $lastScore && self::_isGoalAction($actionType)) {
			$homeGoals = (int) $match->homeTeam->getGoals();
			$guestGoals = (int) $match->guestTeam->getGoals();
			if (abs($homeGoals - $guestGoals) === 0 && (int) $match->minute >= 60) self::_addTwist($m, 'late_equalizer', $match);
			if ((int) $match->minute >= 88) self::_addTwist($m, 'last_minute_goal', $match);
			if (($homeGoals >= 3 || $guestGoals >= 3) && abs($homeGoals - $guestGoals) <= 1) self::_addTwist($m, 'shootout', $match);
		}
		if (strpos((string) $actionType, 'Karte_rot') !== false) self::_addTwist($m, 'red_card_twist', $match);
		if ((int) $match->storyDirectorDramaScore >= 85 && (int) $match->minute >= 80) self::_addTwist($m, 'late_drama', $match);
		$m['last_score'] = $score;
	}

	private static function _addTwist(array &$memory, $twist, SimulationMatch $match) {
		if (!isset($memory['twists']) || !is_array($memory['twists'])) $memory['twists'] = array();
		if (isset($memory['twists'][$twist])) return;
		$memory['twists'][$twist] = array('minute' => (int) $match->minute, 'type' => (string) $twist);
	}

	private static function _twistText(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (!self::_hasTwist($match)) return '';
		$twists = $match->storyMatchIdentityMemory['twists'];
		if (isset($twists['last_minute_goal'])) return 'Diese Partie bekommt jetzt ihre große Signatur: Last-Minute-Drama. Alles, was vorher passiert ist, läuft auf diese Schlussphase hinaus.';
		if (isset($twists['late_equalizer'])) return 'Aus der bisherigen Spielidentität entsteht plötzlich eine neue Geschichte. Der späte Ausgleich macht aus Kontrolle wieder komplettes Drama.';
		if (isset($twists['red_card_twist'])) return 'Die Partie hat mit dem Platzverweis eine neue Identität bekommen. Aus dem bisherigen Spiel wird jetzt ein Unterzahlkampf.';
		if (isset($twists['shootout'])) return 'Das entwickelt sich zu einem offenen Schlagabtausch. Defensiv wirkt keine Mannschaft mehr wirklich sicher.';
		if (isset($twists['late_drama'])) return 'Die Partie ist jetzt endgültig im Krimi-Modus. Jeder Fehler kann die Geschichte dieses Spiels entscheiden.';
		return '';
	}

	private static function _dnaText(array $identity) {
		$dna = isset($identity['match_dna']) && is_array($identity['match_dna']) ? $identity['match_dna'] : array('ausgeglichen');
		if (in_array('chaos', $dna, true) && in_array('emotional', $dna, true)) {
			return 'Dieses Spiel bekommt eine wilde DNA: emotional, unruhig und jederzeit bereit für die nächste Wendung.';
		}
		if (in_array('technisch', $dna, true) && in_array('dominant', $dna, true)) {
			return 'Die Partie wirkt technisch sauber und klar kontrolliert. Es ist ein Spiel, das über Geduld und Präzision entschieden wird.';
		}
		if (in_array('physisch', $dna, true)) {
			return 'Die DNA dieser Partie ist körperlich. Viele Szenen entstehen aus direkten Duellen und zweiten Bällen.';
		}
		return 'Dieses Spiel hat inzwischen seinen eigenen Charakter gefunden. Es fühlt sich deutlich anders an als eine gewöhnliche Partie.';
	}

	private static function _primaryGroup(array $identity) {
		return 'identity_' . (string) ($identity['match_style'] ?? 'balanced') . '_' . (string) ($identity['match_flow'] ?? 'flow');
	}

	private static function _commentGap(array $identity) {
		if ((string) ($identity['match_chaos'] ?? '') === 'chaotic') return 8;
		if ((string) ($identity['match_emotion'] ?? '') === 'heated') return 9;
		return 13;
	}

	private static function _canSpeak(SimulationMatch $match, $group, $gap) {
		$last = isset($match->storyMatchIdentityLastMinuteByGroup[$group]) ? (int) $match->storyMatchIdentityLastMinuteByGroup[$group] : -99;
		return ((int) $match->minute - $last) >= (int) $gap;
	}

	private static function _rememberGroup(SimulationMatch $match, $group) {
		$match->storyMatchIdentityLastMinuteByGroup[(string) $group] = (int) $match->minute;
	}

	private static function _bump(array &$memory, $key, $amount) {
		if (!isset($memory[$key])) $memory[$key] = 0;
		$memory[$key] = (int) $memory[$key] + (int) $amount;
	}

	private static function _hasTwist(SimulationMatch $match) {
		return isset($match->storyMatchIdentityMemory['twists']) && is_array($match->storyMatchIdentityMemory['twists']) && count($match->storyMatchIdentityMemory['twists']) > 0;
	}

	private static function _dominantTeam(SimulationMatch $match) {
		$home = (int) $match->storyControlHome + (int) $match->storyDangerHome * 2;
		$guest = (int) $match->storyControlGuest + (int) $match->storyDangerGuest * 2;
		return ($home >= $guest) ? $match->homeTeam : $match->guestTeam;
	}

	private static function _opponentFor(SimulationMatch $match, $team) {
		if (!$team) return null;
		return ((int) $team->id === (int) $match->homeTeam->id) ? $match->guestTeam : $match->homeTeam;
	}

	private static function _stakesScore(SimulationMatch $match) {
		$score = 0;
		if (!empty($match->stakesTitleRace)) $score += 24;
		if (!empty($match->stakesPromotionRace)) $score += 18;
		if (!empty($match->stakesRelegationRace)) $score += 20;
		if (isset($match->cupName) && (string) $match->cupName !== '') $score += 14;
		return $score;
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
