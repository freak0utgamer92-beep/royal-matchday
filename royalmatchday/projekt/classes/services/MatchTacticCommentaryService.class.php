<?php

/**
 * Makes team tactics visible in the match commentary.
 *
 * TacticalSystemService and DefaultSimulationStrategy already influence
 * probabilities. This service turns those choices into readable match identity.
 */
class MatchTacticCommentaryService {

	private static $TEXTS = array(
		'pressing_high' => array(
			'normal' => array(
				'{ma1} läuft den Gegner bereits tief in dessen Hälfte an.',
				'{ma1} lässt {ma2} kaum Zeit am Ball.',
				'Der Spielaufbau von {ma2} gerät immer wieder unter Druck.'
			),
			'success' => array(
				'Das hohe Pressing von {ma1} zeigt Wirkung. {ma2} muss schon wieder hektisch lösen.',
				'Der Ballgewinn kommt sehr früh. Genau dafür ist dieses Pressing angelegt.'
			),
			'highlight' => array(
				'PRESSING-GEWINN! {ma1} erobert den Ball keine 20 Meter vor dem Tor. Jetzt wird es brandgefährlich.'
			)
		),
		'pressing_mid' => array(
			'normal' => array(
				'{ma1} wartet diszipliniert auf den richtigen Moment zum Zugriff.',
				'Die Mannschaft von {ma1} verschiebt geschlossen und hält die Abstände eng.'
			),
			'success' => array(
				'{ma1} stellt die Passwege gut zu und zwingt {ma2} in eine unruhige Aktion.'
			)
		),
		'deep_press' => array(
			'normal' => array(
				'{ma1} zieht sich weit zurück und macht den Raum zwischen den Linien extrem eng.',
				'Fast alle Spieler von {ma1} stehen inzwischen hinter dem Ball.'
			),
			'success' => array(
				'{ma1} verteidigt tief, aber kompakt. {ma2} findet kaum Platz rund um den Strafraum.'
			)
		),
		'short_passing' => array(
			'normal' => array(
				'{ma1} lässt den Ball ruhig durch die eigenen Reihen laufen.',
				'Geduldig sucht {ma1} nach einer Lücke.',
				'Bislang bestimmt {ma1} das Tempo mit vielen kurzen Pässen.'
			),
			'success' => array(
				'{ma1} kombiniert sich mit kurzen Pässen sauber durch das Zentrum.',
				'Die Passfolge von {ma1} wirkt kontrolliert, {ma2} läuft dem Ball hinterher.'
			)
		),
		'long_balls' => array(
			'normal' => array(
				'{ma1} sucht früh den Ball hinter die letzte Abwehrreihe.',
				'Immer wieder fliegen lange Bälle Richtung Strafraum.',
				'Lange Kombinationen sieht man bei {ma1} heute kaum, es geht schnell nach vorne.'
			),
			'success' => array(
				'Der lange Ball öffnet Raum hinter der Abwehr von {ma2}. Genau darauf wartet {ma1}.'
			)
		),
		'wing_play' => array(
			'normal' => array(
				'SCHON WIEDER ÜBER AUSSEN! {ma1} sucht konsequent den Weg über den Flügel.',
				'{ma1} macht das Spielfeld extrem breit.',
				'Die Außenverteidiger von {ma1} schieben permanent nach.'
			),
			'success' => array(
				'Die nächste Hereingabe entsteht über außen. {ma1} bleibt seiner Linie treu.',
				'Über die Außenseite findet {ma1} erneut Raum.'
			),
			'highlight' => array(
				'FLÜGELDRUCK! {ma1} überlädt die Seite und bringt {ma2} dort richtig ins Schwimmen.'
			)
		),
		'through_middle' => array(
			'normal' => array(
				'Fast alle Angriffe von {ma1} laufen durch das Zentrum.',
				'Mit schnellen Kombinationen versucht {ma1}, durchs Zentrum zu kommen.',
				'Die Außenbahnen werden von {ma1} heute deutlich seltener genutzt.'
			),
			'success' => array(
				'{ma1} findet im Zentrum kurz Platz und beschleunigt sofort.'
			)
		),
		'counter' => array(
			'normal' => array(
				'{ma1} wartet geduldig auf Umschaltsituationen.',
				'{ma1} überlässt phasenweise den Ball und lauert auf den Moment nach dem Ballgewinn.'
			),
			'success' => array(
				'Kaum ist der Ball gewonnen, geht es bei {ma1} blitzschnell nach vorne.',
				'{ma1} schaltet sofort um. Genau so soll dieser Konterplan aussehen.'
			),
			'highlight' => array(
				'KONTERALARM! Plötzlich hat {ma1} unglaublich viel Platz vor sich.'
			)
		),
		'possession' => array(
			'normal' => array(
				'{ma1} kontrolliert derzeit das Spiel.',
				'{ma2} läuft dem Ball in dieser Phase meist nur hinterher.'
			),
			'success' => array(
				'{ma1} bleibt geduldig und zwingt {ma2} zu langen Laufwegen.'
			)
		),
		'distance_shots' => array(
			'normal' => array(
				'{ma1} scheut heute keinen Abschluss aus der Distanz.',
				'Schon wieder wird aus der zweiten Reihe der Abschluss gesucht.'
			),
			'success' => array(
				'Da ist plötzlich Platz für einen Distanzschuss. {ma1} nutzt genau diese Räume.'
			)
		),
		'high_line' => array(
			'normal' => array(
				'Die Verteidigung von {ma1} steht mutig weit vorne.',
				'{ma1} schiebt die letzte Linie sehr hoch und will das Feld klein halten.'
			),
			'risk' => array(
				'Hinter der Abwehr von {ma1} entstehen dadurch große Räume.',
				'Diese hohe Linie ist mutig, aber jeder lange Ball kann jetzt gefährlich werden.'
			)
		),
		'deep_line' => array(
			'normal' => array(
				'{ma1} steht tief und verdichtet den Raum vor dem eigenen Strafraum.',
				'Rund um den Strafraum von {ma1} wird es unglaublich eng.'
			)
		),
		'offside_trap' => array(
			'normal' => array(
				'Die Abwehr von {ma1} rückt geschlossen heraus und setzt auf die Abseitsfalle.'
			),
			'success' => array(
				'Die Abseitsfalle von {ma1} greift perfekt. {ma2} läuft ins Leere.'
			),
			'risk' => array(
				'Diesmal wirkt die Abseitsfalle von {ma1} riskant. Ein Schritt zu spät, und {ma2} ist durch.'
			)
		),
		'man_marking' => array(
			'normal' => array(
				'{sp1} bekommt kaum Raum, weil {ma1} sehr eng mannorientiert verteidigt.',
				'{ma1} nimmt die direkten Gegenspieler konsequent auf.'
			)
		),
		'tactic_change' => array(
			'normal' => array(
				'{ma1} stellt um. Die Linien verschieben sich, und das Spiel bekommt eine neue Statik.',
				'Der Trainer von {ma1} reagiert und verändert die Ausrichtung sichtbar.'
			)
		)
	);

	public static function buildTacticText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		$tag = self::primaryTag($team, (string) $actionType, $match);
		if ($tag === '') {
			return '';
		}
		$result = self::_resultBucket($match, (string) $actionType, $tag);
		if (!self::_maySpeak($match, $team, $tag, $result)) {
			return '';
		}
		self::_remember($match, $team, $tag, $result);
		return self::_pick($tag, $result, $match, $team);
	}

	public static function buildStoryText(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$profile = self::teamProfile($team);
		$tag = isset($profile[0]) ? $profile[0] : '';
		if ($tag === '') {
			return '';
		}
		$group = 'story_' . $team->id . '_' . $tag;
		if (isset($match->storyTacticLastMinuteByGroup[$group]) && ((int) $match->minute - (int) $match->storyTacticLastMinuteByGroup[$group]) < 14) {
			return '';
		}
		$match->storyTacticLastMinuteByGroup[$group] = (int) $match->minute;
		switch ($tag) {
			case 'pressing_high':
				return 'Das Pressing von ' . $team->name . ' prägt diese Phase. ' . $opponent->name . ' bekommt kaum einen sauberen Aufbau hin.';
			case 'deep_line':
			case 'deep_press':
				return $team->name . ' steht tief, verteidigt kompakt und nimmt dem Gegner die Räume im Zentrum.';
			case 'counter':
				return $team->name . ' wirkt geduldig ohne Ball. Jeder Gewinn kann sofort in einen Konter kippen.';
			case 'wing_play':
				return 'Das Spiel von ' . $team->name . ' wird heute auffällig oft über die Außen entschieden.';
			case 'short_passing':
			case 'possession':
				return $team->name . ' kontrolliert den Rhythmus über viele kurze Pässe.';
			case 'long_balls':
				return $team->name . ' sucht immer wieder den frühen Ball hinter die letzte Linie.';
			case 'high_line':
				return $team->name . ' hält die Abwehr sehr hoch. Das hilft beim Druck, öffnet aber Raum im Rücken.';
			case 'offside_trap':
				return $team->name . ' verteidigt mit mutiger Abseitsfalle. Timing wird hier zum Schlüssel.';
		}
		return '';
	}

	public static function primaryTag(SimulationTeam $team, $actionType = '', ?SimulationMatch $match = null) {
		$type = (string) $actionType;
		if ($type === 'Taktikaenderung') {
			return 'tactic_change';
		}
		if (self::_pressScore($team) >= 5 || $type === 'pressing_interception') {
			return 'pressing_high';
		}
		if ((int) $team->pressAtt <= 0 && (int) $team->pressMid <= 0 && (string) $team->tacticDef === 'deep_line') {
			return 'deep_press';
		}
		if (strpos($type, 'Konter') !== false || !empty($team->counterattacks) || (string) $team->tacticAtt === 'counter') {
			return 'counter';
		}
		if (!empty($team->longPasses) || (string) $team->tacticMid === 'long_balls' || strpos($type, 'Langball') !== false) {
			return 'long_balls';
		}
		if ((string) $team->tacticAtt === 'wings' || (string) $team->tacticMid === 'wide_play' || (string) $team->tacticMid === 'wing_play') {
			return 'wing_play';
		}
		if ((string) $team->tacticAtt === 'center') {
			return 'through_middle';
		}
		if ((string) $team->tacticAtt === 'long_shots' || strpos($type, 'Distanz') !== false) {
			return 'distance_shots';
		}
		if ((string) $team->tacticDef === 'high_line') {
			return 'high_line';
		}
		if ((string) $team->tacticDef === 'offside_trap') {
			return 'offside_trap';
		}
		if ((string) $team->tacticDef === 'man_marking') {
			return 'man_marking';
		}
		if ((string) $team->tacticDef === 'deep_line') {
			return 'deep_line';
		}
		if ((string) $team->tacticMid === 'short_passing') {
			return 'short_passing';
		}
		if (isset($team->offensive) && (int) $team->offensive < 35) {
			return 'deep_line';
		}
		if (isset($team->offensive) && (int) $team->offensive > 70) {
			return 'pressing_mid';
		}
		return 'possession';
	}

	public static function teamProfile(SimulationTeam $team) {
		$tags = array();
		$primary = self::primaryTag($team);
		if ($primary !== '') {
			$tags[] = $primary;
		}
		if ((string) $team->tacticDef === 'high_line') $tags[] = 'high_line';
		if ((string) $team->tacticDef === 'offside_trap') $tags[] = 'offside_trap';
		if ((string) $team->tacticDef === 'man_marking') $tags[] = 'man_marking';
		if ((string) $team->tacticMid === 'short_passing') $tags[] = 'short_passing';
		if (!empty($team->longPasses) || (string) $team->tacticMid === 'long_balls') $tags[] = 'long_balls';
		if ((string) $team->tacticAtt === 'wings' || (string) $team->tacticMid === 'wide_play') $tags[] = 'wing_play';
		if ((string) $team->tacticAtt === 'counter' || !empty($team->counterattacks)) $tags[] = 'counter';
		return array_values(array_unique($tags));
	}

	private static function _resultBucket(SimulationMatch $match, $actionType, $tag) {
		$type = (string) $actionType;
		if (strpos($type, 'Tor') !== false || !empty($match->tickerBigChance)) {
			return 'highlight';
		}
		if (strpos($type, 'gewonnen') !== false || strpos($type, 'pressing') !== false || strpos($type, 'Seitenwechsel') !== false) {
			return 'success';
		}
		if (($tag === 'high_line' || $tag === 'offside_trap') && (strpos($type, 'Pass_daneben') !== false || strpos($type, 'Konter') !== false)) {
			return 'risk';
		}
		return 'normal';
	}

	private static function _maySpeak(SimulationMatch $match, SimulationTeam $team, $tag, $result) {
		$group = 'tactic_' . (int) $team->id . '_' . $tag . '_' . $result;
		if (isset($match->storyTacticLastMinuteByGroup[$group]) && ((int) $match->minute - (int) $match->storyTacticLastMinuteByGroup[$group]) < 11) {
			return false;
		}
		$base = ($result === 'highlight') ? 74 : (($result === 'success' || $result === 'risk') ? 44 : 22);
		if ((int) $match->storyPressureLevel >= 2) {
			$base += 10;
		}
		if ((int) $match->minute <= 15 || (int) $match->minute >= 72) {
			$base += 6;
		}
		$count = self::_memoryCount($match, $team, $tag);
		$base += min(14, $count * 3);
		return SimulationHelper::getMagicNumber(1, 100) <= max(12, min(82, $base));
	}

	private static function _remember(SimulationMatch $match, SimulationTeam $team, $tag, $result) {
		$tid = (int) $team->id;
		if (!isset($match->storyTacticMemory[$tid])) {
			$match->storyTacticMemory[$tid] = array();
		}
		if (!isset($match->storyTacticMemory[$tid][$tag])) {
			$match->storyTacticMemory[$tid][$tag] = 0;
		}
		$match->storyTacticMemory[$tid][$tag] = (int) $match->storyTacticMemory[$tid][$tag] + 1;
		$match->storyTacticMemory[$tid]['last_tag'] = (string) $tag;
		$match->storyTacticMemory[$tid]['last_result'] = (string) $result;
		$match->storyTacticMemory[$tid]['last_minute'] = (int) $match->minute;
		$match->storyTacticLastMinuteByGroup['tactic_' . $tid . '_' . $tag . '_' . $result] = (int) $match->minute;
	}

	private static function _pick($tag, $result, SimulationMatch $match, SimulationTeam $team) {
		$list = array();
		if (isset(self::$TEXTS[$tag][$result])) {
			$list = self::$TEXTS[$tag][$result];
		} elseif (isset(self::$TEXTS[$tag]['normal'])) {
			$list = self::$TEXTS[$tag]['normal'];
		}
		if (!count($list)) {
			return '';
		}
		$text = $list[array_rand($list)];
		$count = self::_memoryCount($match, $team, $tag);
		if ($count >= 3 && SimulationHelper::getMagicNumber(1, 100) <= 30) {
			$text = 'Das Muster ist inzwischen klar: ' . $text;
		}
		return $text;
	}

	private static function _memoryCount(SimulationMatch $match, SimulationTeam $team, $tag) {
		$tid = (int) $team->id;
		if (!isset($match->storyTacticMemory[$tid]) || !isset($match->storyTacticMemory[$tid][(string) $tag])) {
			return 0;
		}
		return (int) $match->storyTacticMemory[$tid][(string) $tag];
	}

	private static function _pressScore(SimulationTeam $team) {
		return (int) $team->pressDef + (int) $team->pressMid + (int) $team->pressAtt;
	}
}

?>
