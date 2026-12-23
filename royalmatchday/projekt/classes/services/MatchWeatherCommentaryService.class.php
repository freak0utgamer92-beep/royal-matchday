<?php

/**
 * Makes weather and pitch conditions visible in match commentary.
 *
 * MatchWeatherService and DefaultSimulationStrategy already apply gameplay
 * effects. This layer turns those conditions into atmosphere and story.
 */
class MatchWeatherCommentaryService {

	private static $TEXTS = array(
		'clear' => array(
			'normal' => array(
				'Beste Bedingungen: Der Ball läuft sauber über den Rasen.',
				'Der Platz wirkt schnell und berechenbar, saubere Kombinationen sind heute möglich.'
			),
			'story' => array(
				'Die Bedingungen sind nahezu ideal. Das Tempo dieses Spiels entsteht heute nicht durch Zufall, sondern durch die Entscheidungen der Teams.'
			)
		),
		'cloudy' => array(
			'normal' => array(
				'Der bewölkte Himmel nimmt etwas Licht aus dem Stadion, auf dem Platz bleibt das Spiel aber gut kontrollierbar.',
				'Die Bedingungen sind ruhig, der Ball läuft ohne große Überraschungen.'
			),
			'story' => array(
				'Das Wetter hält sich im Hintergrund. Die Partie wird derzeit eher taktisch als durch äußere Bedingungen geprägt.'
			)
		),
		'drizzle' => array(
			'normal' => array(
				'Leichter Regen setzt ein. Der Rasen wird spürbar schneller.',
				'Der Ball nimmt auf dem feuchten Untergrund jetzt etwas mehr Tempo auf.'
			),
			'fail' => array(
				'Der feuchte Rasen macht die Ballkontrolle schwerer, der erste Kontakt ist nicht mehr ganz sauber.',
				'Der Ball rutscht auf dem nassen Rasen einen Tick schneller weg als erwartet.'
			),
			'story' => array(
				'Der leichte Regen verändert den Rhythmus. Kleine Ungenauigkeiten können jetzt schneller gefährlich werden.'
			)
		),
		'rain' => array(
			'normal' => array(
				'Der Regen wird zunehmend stärker. Der Ball nimmt auf dem nassen Rasen deutlich Tempo auf.',
				'Der Platz ist inzwischen rutschig. Die Spieler müssen bei jedem Richtungswechsel vorsichtiger werden.',
				'Der nasse Rasen sorgt dafür, dass zweite Bälle wichtiger werden.'
			),
			'pass_fail' => array(
				'Der Pass wird durch den nassen Untergrund schneller und ist schwerer zu kontrollieren.',
				'Der Ball verspringt auf dem nassen Rasen, dadurch kippt die Szene sofort.'
			),
			'dribble' => array(
				'{sp1} verliert beim Richtungswechsel leicht den Halt. Der Regen macht solche Aktionen riskanter.',
				'Der Ball bleibt eng am Fuß kaum kontrollierbar, auf diesem Rasen ist jedes Dribbling ein Risiko.'
			),
			'shot' => array(
				'Der Ball springt unmittelbar vor dem Tor noch einmal auf. Bei diesem Regen wird jeder Abschluss unangenehm.',
				'Auf dem nassen Rasen bekommt der Schuss zusätzlich Tempo.'
			),
			'keeper' => array(
				'Der nasse Ball ist für {sp1} schwer festzuhalten.',
				'{sp1} kann den Ball auf diesem nassen Untergrund nur nach vorne abwehren.'
			),
			'standard' => array(
				'Hohe Bälle und Standards werden bei diesem Regen immer gefährlicher.',
				'Die Hereingabe ist nass und schwer einzuschätzen, im Strafraum entsteht sofort Unruhe.'
			),
			'highlight' => array(
				'REGEN-CHAOS! Der Ball rutscht durch den Strafraum, und plötzlich ist alles offen.',
				'Der Regen macht diese Szene völlig unberechenbar. Jeder Kontakt kann jetzt entscheidend sein.'
			),
			'story' => array(
				'Der Regen sorgt inzwischen für immer mehr Unsicherheiten. Kein Team kann den Ball lange kontrollieren.',
				'Bereits mehrfach ist der Ball heute auf dem nassen Rasen versprungen. Die Partie bekommt dadurch eine eigene Unruhe.'
			)
		),
		'heavy_rain' => array(
			'normal' => array(
				'Der Platz ist inzwischen tief. Flüssige Kombinationen werden immer schwieriger.',
				'Immer häufiger entscheiden zweite Bälle über den Spielverlauf.',
				'Die Zuschauer ziehen ihre Kapuzen tiefer ins Gesicht, auf dem Rasen wird es schwerer.'
			),
			'fail' => array(
				'Der tiefe Platz bremst die Aktion sichtbar aus.',
				'Der Ball bleibt kurz im Wasser hängen, und die Szene verliert ihren Rhythmus.'
			),
			'standard' => array(
				'Bei diesem tiefen Platz kann jeder ruhende Ball gefährlich werden.',
				'Die Hereingabe fällt schwer berechenbar in den Strafraum.'
			),
			'highlight' => array(
				'STARKREGEN! Im Strafraum herrscht Chaos, der Ball bleibt kaum kontrollierbar.'
			),
			'story' => array(
				'Mittlerweile steht das Wasser sichtbar auf dem Rasen. Dieses Spiel wird jetzt mehr Kampf als Kombination.'
			)
		),
		'wind' => array(
			'normal' => array(
				'Der Wind verändert die Flugbahn sichtbar.',
				'Hohe Bälle sind heute schwer einzuschätzen.',
				'Der Wind trägt die Gesänge durch das Stadion und macht lange Bälle unberechenbarer.'
			),
			'pass' => array(
				'Der Ball wird vom Wind leicht abgetragen, die Verlagerung wird dadurch schwieriger.',
				'Bei diesem Wind muss jeder lange Ball sehr genau dosiert sein.'
			),
			'standard' => array(
				'Die Hereingabe wird vom Wind deutlich abgetragen.',
				'Der Wind macht diese Standardsituation zusätzlich schwer berechenbar.'
			),
			'keeper' => array(
				'Selbst einfache Abschläge werden bei diesem Wind zum Abenteuer.',
				'{sp1} muss die Flugbahn sehr spät neu einschätzen.'
			),
			'highlight' => array(
				'WINDFAKTOR! Der Ball segelt überraschend weit und bringt die Defensive in Schwierigkeiten.'
			),
			'story' => array(
				'Der Wind ist heute mehr als Kulisse. Jede Flanke, jeder Abschlag und jeder ruhende Ball bekommt dadurch zusätzliche Spannung.'
			)
		),
		'strong_wind' => array(
			'normal' => array(
				'Der starke Wind macht selbst einfache hohe Bälle zum Risiko.',
				'Jede Flugbahn muss heute neu eingeschätzt werden.'
			),
			'standard' => array(
				'Der Ball segelt im Wind überraschend weit. Im Strafraum wird es sofort hektisch.'
			),
			'highlight' => array(
				'STARKER WIND! Die Flugbahn verändert sich spät, niemand im Strafraum wirkt wirklich sicher.'
			),
			'story' => array(
				'Der starke Wind prägt diese Partie sichtbar. Saubere Flanken und Abschläge sind heute alles andere als selbstverständlich.'
			)
		),
		'snow' => array(
			'normal' => array(
				'Der Ball bleibt immer wieder leicht im Schnee hängen.',
				'Der Platz wird zunehmend schwer bespielbar.',
				'Die Linien sind stellenweise schwerer zu erkennen, das Spiel wirkt langsamer.'
			),
			'dribble' => array(
				'Normalerweise wäre {sp1} hier schneller weg. Heute bremst ihn der tiefe Untergrund sichtbar aus.',
				'Der Schnee nimmt dem Dribbling das Tempo.'
			),
			'fail' => array(
				'Der Ball bleibt kurz im Schnee hängen und nimmt der Aktion die Präzision.',
				'Der schwere Untergrund macht den ersten Kontakt unsauber.'
			),
			'story' => array(
				'Der Schnee verändert den Charakter des Spiels. Tempoaktionen werden seltener, Zweikämpfe und zweite Bälle wichtiger.'
			)
		),
		'heat' => array(
			'normal' => array(
				'Die hohen Temperaturen machen beiden Mannschaften sichtbar zu schaffen.',
				'Viele Spieler wirken bereits früh angestrengt, die Hitze nimmt Tempo aus dem Spiel.'
			),
			'late' => array(
				'Die Temperaturen fordern ihren Tribut. Jeder Sprint kostet jetzt sichtbar Kraft.',
				'{sp1} schleppt sich inzwischen nur noch über den Platz, die Hitze setzt ihm zu.'
			),
			'story' => array(
				'Die Hitze wird zu einem Faktor. Wer jetzt noch frisch wirkt, kann in der Schlussphase große Vorteile haben.'
			)
		),
		'cold' => array(
			'normal' => array(
				'Die Kälte macht jeden ersten Kontakt etwas härter.',
				'Bei diesen Temperaturen brauchen die Spieler einen Moment, um richtig in den Rhythmus zu kommen.'
			),
			'story' => array(
				'Es ist ein rauer Fußballabend. Die Bedingungen verlangen Konzentration bei jeder Ballannahme.'
			)
		),
		'floodlight' => array(
			'normal' => array(
				'Unter Flutlicht herrscht heute eine besondere Stimmung.',
				'Das Stadion wirkt im Abendlicht noch einmal intensiver.'
			),
			'story' => array(
				'Mit der Atmosphäre unter Flutlicht bekommt diese Partie einen eigenen Klang. Die Zuschauer sind spürbar da.'
			)
		)
	);

	public static function buildWeatherText(SimulationMatch $match, $actionType, $focusPlayer = null) {
		$condition = self::primaryCondition($match);
		if ($condition === '') {
			return '';
		}
		$context = self::_contextForAction($match, (string) $actionType);
		if (!$focusPlayer instanceof SimulationPlayer && in_array($context, array('dribble', 'keeper', 'late'), true)) {
			$context = 'normal';
		}
		if (!self::_maySpeak($match, $condition, $context)) {
			return '';
		}
		self::_remember($match, $condition, $context);
		return self::_pick($match, $condition, $context);
	}

	public static function buildStoryText(SimulationMatch $match) {
		$condition = self::primaryCondition($match);
		if ($condition === '') {
			return '';
		}
		$group = 'weather_story_' . $condition;
		if (isset($match->storyWeatherLastMinuteByGroup[$group]) && ((int) $match->minute - (int) $match->storyWeatherLastMinuteByGroup[$group]) < 18) {
			return '';
		}
		if (!isset(self::$TEXTS[$condition]['story']) || !count(self::$TEXTS[$condition]['story'])) {
			return '';
		}
		$chance = self::_storyChance($match, $condition);
		if (SimulationHelper::getMagicNumber(1, 100) > $chance) {
			return '';
		}
		$match->storyWeatherLastMinuteByGroup[$group] = (int) $match->minute;
		$list = self::$TEXTS[$condition]['story'];
		return $list[array_rand($list)];
	}

	public static function primaryCondition(SimulationMatch $match) {
		$type = strtolower(trim((string) $match->weatherType));
		$wind = isset($match->weatherWindKmh) ? (int) $match->weatherWindKmh : 0;
		$temp = isset($match->weatherTempC) ? (int) $match->weatherTempC : 20;
		if ($type === 'rain') {
			if (!empty($match->weatherLiveEventDone) && (int) $match->minute >= 45) {
				return 'heavy_rain';
			}
			return ((int) $match->minute <= 20) ? 'drizzle' : 'rain';
		}
		if ($type === 'snow') {
			return 'snow';
		}
		if ($wind >= 45) {
			return 'strong_wind';
		}
		if ($wind >= 30) {
			return 'wind';
		}
		if ($temp >= 31) {
			return 'heat';
		}
		if ($temp <= 2) {
			return 'cold';
		}
		if ($type === 'cloudy') {
			return 'cloudy';
		}
		if ((int) $match->minute >= 70 && SimulationHelper::getMagicNumber(1, 100) <= 8) {
			return 'floodlight';
		}
		if ($type === 'sunny') {
			return 'clear';
		}
		return '';
	}

	private static function _contextForAction(SimulationMatch $match, $actionType) {
		$type = (string) $actionType;
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'turnover_error') !== false) {
			return 'pass_fail';
		}
		if (strpos($type, 'Dribbling') !== false || strpos($type, 'dribble') !== false) {
			return 'dribble';
		}
		if (strpos($type, 'Torschuss') !== false || strpos($type, 'Tor') !== false || strpos($type, 'Abschluss') !== false) {
			return !empty($match->tickerBigChance) ? 'highlight' : 'shot';
		}
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Freisto') !== false || strpos($type, 'Elfmeter') !== false) {
			return 'standard';
		}
		if (strpos($type, 'Parade') !== false || strpos($type, 'TW_haelt') !== false || strpos($type, 'Torwart') !== false) {
			return 'keeper';
		}
		if (strpos($type, 'Seitenwechsel') !== false || strpos($type, 'Langball') !== false) {
			return 'pass';
		}
		if ((int) $match->minute >= 75) {
			return 'late';
		}
		if (strpos($type, 'daneben') !== false || strpos($type, 'verloren') !== false) {
			return 'fail';
		}
		return 'normal';
	}

	private static function _maySpeak(SimulationMatch $match, $condition, $context) {
		if ($condition === 'clear' || $condition === 'cloudy' || $condition === 'floodlight') {
			$base = 8;
		} else {
			$base = 22;
		}
		if ($context === 'highlight') $base += 42;
		if ($context === 'standard' || $context === 'keeper') $base += 22;
		if ($context === 'pass_fail' || $context === 'dribble' || $context === 'shot') $base += 14;
		if ($context === 'late') $base += 12;
		if ((int) $match->minute <= 12) $base += 8;
		if ((int) $match->minute >= 82) $base += 8;
		$count = self::_memoryCount($match, $condition);
		$base += min(12, $count * 3);

		$group = 'weather_' . $condition . '_' . $context;
		if (isset($match->storyWeatherLastMinuteByGroup[$group]) && ((int) $match->minute - (int) $match->storyWeatherLastMinuteByGroup[$group]) < 10) {
			return false;
		}
		return SimulationHelper::getMagicNumber(1, 100) <= max(6, min(80, $base));
	}

	private static function _remember(SimulationMatch $match, $condition, $context) {
		if (!isset($match->storyWeatherMemory[$condition])) {
			$match->storyWeatherMemory[$condition] = 0;
		}
		$match->storyWeatherMemory[$condition] = (int) $match->storyWeatherMemory[$condition] + 1;
		$match->storyWeatherMemory['last_condition'] = (string) $condition;
		$match->storyWeatherMemory['last_context'] = (string) $context;
		$match->storyWeatherMemory['last_minute'] = (int) $match->minute;
		$match->storyWeatherLastMinuteByGroup['weather_' . $condition . '_' . $context] = (int) $match->minute;
	}

	private static function _pick(SimulationMatch $match, $condition, $context) {
		$list = array();
		if (isset(self::$TEXTS[$condition][$context])) {
			$list = self::$TEXTS[$condition][$context];
		} elseif (($context === 'pass_fail' || $context === 'dribble') && isset(self::$TEXTS[$condition]['fail'])) {
			$list = self::$TEXTS[$condition]['fail'];
		} elseif (isset(self::$TEXTS[$condition]['normal'])) {
			$list = self::$TEXTS[$condition]['normal'];
		}
		if (!count($list)) {
			return '';
		}
		$text = $list[array_rand($list)];
		$count = self::_memoryCount($match, $condition);
		if ($count >= 3 && SimulationHelper::getMagicNumber(1, 100) <= 30) {
			if ($condition === 'rain' || $condition === 'heavy_rain') {
				$text = 'Auch diesmal spielt der Regen eine Rolle. ' . $text;
			} elseif ($condition === 'wind' || $condition === 'strong_wind') {
				$text = 'Schon wieder greift der Wind ins Spiel ein. ' . $text;
			} elseif ($condition === 'snow') {
				$text = 'Erneut macht der Schnee die Szene schwer. ' . $text;
			}
		}
		return $text;
	}

	private static function _storyChance(SimulationMatch $match, $condition) {
		$chance = 18;
		if ($condition === 'rain' || $condition === 'heavy_rain' || $condition === 'snow' || $condition === 'strong_wind') {
			$chance = 42;
		} elseif ($condition === 'wind' || $condition === 'heat') {
			$chance = 30;
		}
		if ((int) $match->minute >= 75) {
			$chance += 12;
		}
		if (!empty($match->tickerBigChance)) {
			$chance += 10;
		}
		return max(8, min(70, $chance));
	}

	private static function _memoryCount(SimulationMatch $match, $condition) {
		if (!isset($match->storyWeatherMemory[$condition])) {
			return 0;
		}
		return (int) $match->storyWeatherMemory[$condition];
	}
}

?>
