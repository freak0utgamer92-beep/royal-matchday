<?php
/******************************************************
 * Systemischer Scoutbericht-Generator (Jugend-Scouting).
 * - Potenzial-Kategorie aus echtem pot_max
 * - Anzeige-Range: Scout-Level → Genauigkeit + seed-stabile Varianz
 * - Form (Skala ~4–9) & Trend (numerisch) → Textbausteine
 * - Niedrige Scout-Werte: Tendenz-/Range-Fehler möglich
 ******************************************************/

class YouthScoutReportGenerator {

	/**
	 * Synthetische Form (4.5–8.7) und Trend (−2.5 … +2.8) aus Archetyp – deterministisch pro Seed.
	 */
	public static function syntheticFormAndTrend($archetype, $seed, $age = 17) {
		$archetype = strtolower(trim((string) $archetype));
		$age = max(14, min(20, (int) $age));
		$ageBump = ($age <= 17) ? 0.25 : 0.0;
		switch ($archetype) {
			case 'wundertalent':
				$form = 6.8 + self::_rngFloat($seed, 'sf1', 0, 1.2) + $ageBump;
				$trend = 1.4 + self::_rngFloat($seed, 'st1', 0, 1.3);
				break;
			case 'soforthilfe':
				$form = 6.2 + self::_rngFloat($seed, 'sf2', 0, 0.9);
				$trend = 0.2 + self::_rngFloat($seed, 'st2', 0, 0.6);
				break;
			case 'fehleinschaetzung':
				$form = 5.2 + self::_rngFloat($seed, 'sf3', 0, 1.4);
				$trend = -1.2 + self::_rngFloat($seed, 'st3', 0, 2.4);
				break;
			case 'rohdiamant':
			default:
				$form = 5.8 + self::_rngFloat($seed, 'sf4', 0, 1.3) + $ageBump * 0.5;
				$trend = 0.6 + self::_rngFloat($seed, 'st4', 0, 1.5);
				break;
		}
		$form = max(4.2, min(9.2, round($form, 2)));
		$trend = max(-2.8, min(2.8, round($trend, 2)));
		return array($form, $trend);
	}

	/**
	 * Kern-API — gleiche Logik wie JSON-Spezifikation.
	 *
	 * @param array $in Keys: sp1, st, pot_min, pot_max, form, trend, age, scout_level, pos
	 * @param string $seed Wiederholbarkeit (z. B. Name|Land|Mission)
	 * @return array headline, report, summary, mini_insight, shown_min, shown_max, …
	 */
	public static function generate(array $in, $seed = '') {
		$sp1 = trim((string) ($in['sp1'] ?? ''));
		$pos = trim((string) ($in['pos'] ?? 'Mittelfeld'));
		$st = max(1, min(99, (int) ($in['st'] ?? 50)));
		$potMin = max(1, min(99, (int) ($in['pot_min'] ?? 60)));
		$potMax = max($potMin + 1, min(99, (int) ($in['pot_max'] ?? 75)));
		$form = (float) ($in['form'] ?? 6.0);
		$trend = (float) ($in['trend'] ?? 0.0);
		$age = max(14, min(22, (int) ($in['age'] ?? 17)));
		$scoutLevel = max(0, min(100, (int) ($in['scout_level'] ?? 50)));
		$archetype = strtolower(trim((string) ($in['archetype'] ?? '')));

		$seed = (string) $seed;
		if ($sp1 !== '') {
			$seed = $seed . '|' . $sp1;
		}
		$seed = $seed . '|age' . $age . '|sl' . $scoutLevel;

		$potCat = self::_potentialCategory($potMax);
		$trendCat = self::_trendCategory($trend);
		$formCat = self::_formCategory($form);

		$accuracy = $scoutLevel / 100.0;
		$spreadFactor = self::_rngInt($seed, 'sprf', 2, 10);
		$spreadNoise = (int) round((1.0 - $accuracy) * $spreadFactor);
		$dmin = self::_rngInt($seed, 'dmin', -$spreadNoise, $spreadNoise);
		$dmax = self::_rngInt($seed, 'dmax', -$spreadNoise, $spreadNoise);
		$shownMin = max(1, min(98, $potMin + $dmin));
		$shownMax = max($shownMin + 1, min(99, $potMax + $dmax));
		if ($shownMax - $shownMin < 3) {
			$shownMax = min(99, $shownMin + 3);
		}

		$potWrong = false;
		$trendWrong = false;
		if ($scoutLevel < 30 && self::_rngInt($seed, 'potw', 1, 100) <= 10) {
			$potWrong = true;
			$shownMin = max(1, min(94, $shownMin + self::_rngInt($seed, 'pwm1', -14, 10)));
			$shownMax = max($shownMin + 2, min(99, $shownMax + self::_rngInt($seed, 'pwm2', -8, 16)));
		}
		if ($scoutLevel < 40 && self::_rngInt($seed, 'trw', 1, 100) <= 20) {
			$trendWrong = true;
		}

		$headlineTitle = '🧾 Scoutbericht – ' . $sp1;
		$potText = self::_pickFromPool(self::_potTexts($potCat), $seed, 'ptxt');
		$formText = self::_pickFromPool(self::_formTexts($formCat), $seed, 'ftxt');
		$trendCatForText = $trendCat;
		if ($trendWrong) {
			$trendCatForText = self::_shiftTrendCategory($trendCat, $seed);
		}
		$trendText = self::_pickFromPool(self::_trendTexts($trendCatForText), $seed, 'ttxt');
		$riskText = self::_pickRisk($seed, $scoutLevel, $potWrong, $trendWrong);
		$finalTier = self::_finalTier($potCat, $formCat, $trendCat, $potWrong);
		$finalText = self::_pickFromPool(self::_finalTexts($finalTier), $seed, 'ftier');

		$miniInsight = self::_miniInsight($archetype, $formCat, $trendCat, $seed);

		$summary = self::_pickFromPool(self::_summaryLines($pos, $sp1, $seed), $seed, 'sum');

		$tone = trim((string) ($in['narrative_tone'] ?? ''));
		$style = trim((string) ($in['narrative_style'] ?? ''));
		$strengthFocus = trim((string) ($in['narrative_strength_focus'] ?? ''));
		$narrative = '';
		if ($tone !== '' && $style !== '' && $strengthFocus !== '' && $sp1 !== '') {
			$narrative = $sp1 . ' zeigt einen ' . $tone . ' Ansatz mit ' . $style . '; besonders fällt ' . $strengthFocus . ' auf.';
		} elseif ($strengthFocus !== '' && $sp1 !== '') {
			$narrative = $sp1 . ' fällt besonders durch ' . $strengthFocus . ' auf.';
		}

		list($trendMain, $trendEmojiLine) = self::_splitTrendVisual($trendText);

		$report = $headlineTitle . "\n\n";
		$report .= $sp1 . ' bringt aktuell eine Stärke von ' . $st . ' % auf den Platz und agiert überwiegend als ' . $pos . '.';
		if ($narrative !== '') {
			$report .= "\n" . $narrative;
		}
		$report .= "\n\n📈 Potenzial:\n";
		$report .= 'Der Spieler wird derzeit im Bereich von ' . $shownMin . '–' . $shownMax . " % eingeschätzt.\n";
		if ($potWrong && $scoutLevel < 30) {
			$report .= "(Hinweis: Einschätzung durch niedrige Scout-Qualität verzerrt.)\n";
		}
		$report .= $potText . "\n\n📊 Entwicklung:\n";
		$report .= 'Zuletzt zeigte ' . $sp1 . ' ' . $formText . ".\n";
		$report .= 'Die Entwicklung ist aktuell ' . $trendMain;
		if ($trendEmojiLine !== '') {
			$report .= "\n" . $trendEmojiLine;
		} else {
			$report .= '.';
		}
		$report .= "\n\n🧠 Einschätzung:\n";
		$report .= $riskText . "\n\n🔍 Fazit des Scouts:\n";
		$report .= $finalText;

		return array(
			'headline' => $headlineTitle,
			'report' => $report,
			'summary' => $summary,
			'mini_insight' => $miniInsight,
			'shown_min' => $shownMin,
			'shown_max' => $shownMax,
			'pot_category' => $potCat,
			'form_category' => $formCat,
			'trend_category' => $trendCat,
			'spread_noise' => $spreadNoise,
			'pot_display_unreliable' => $potWrong,
			'trend_display_unreliable' => $trendWrong,
		);
	}

	private static function _potentialCategory($potMax) {
		$potMax = (int) $potMax;
		if ($potMax >= 85) {
			return 'ELITE';
		}
		if ($potMax >= 78) {
			return 'HIGH';
		}
		if ($potMax >= 70) {
			return 'SOLID';
		}
		return 'LOW';
	}

	private static function _trendCategory($trend) {
		$t = (float) $trend;
		if ($t > 2.0) {
			return 'STARK_STEIGEND';
		}
		if ($t > 0.5) {
			return 'STEIGEND';
		}
		if ($t > -0.5) {
			return 'STABIL';
		}
		if ($t > -2.0) {
			return 'FALLEND';
		}
		return 'KRITISCH';
	}

	private static function _formCategory($form) {
		$f = (float) $form;
		if ($f >= 7.5) {
			return 'TOP';
		}
		if ($f >= 6.8) {
			return 'GUT';
		}
		if ($f >= 6.0) {
			return 'OK';
		}
		return 'SCHLECHT';
	}

	private static function _shiftTrendCategory($cat, $seed) {
		$order = array('KRITISCH', 'FALLEND', 'STABIL', 'STEIGEND', 'STARK_STEIGEND');
		$idx = array_search($cat, $order, true);
		if ($idx === false) {
			$idx = 2;
		}
		$delta = (self::_rngInt($seed, 'tsh', 0, 1) === 1) ? 2 : -2;
		$nidx = max(0, min(count($order) - 1, $idx + $delta));
		return $order[$nidx];
	}

	private static function _finalTier($potCat, $formCat, $trendCat, $potWrong) {
		if ($potWrong) {
			return 'MID';
		}
		if ($potCat === 'ELITE' || ($potCat === 'HIGH' && $formCat !== 'SCHLECHT' && $trendCat !== 'KRITISCH')) {
			return 'TOP';
		}
		if ($potCat === 'LOW' || $formCat === 'SCHLECHT' || $trendCat === 'KRITISCH') {
			return 'LOW';
		}
		return 'MID';
	}

	/**
	 * Trend-Satz für UI: Wortteil und Symbolzeile trennen (z. B. „leicht steigend“ / „⬆️.“).
	 */
	private static function _splitTrendVisual($trendText) {
		$t = trim((string) $trendText);
		if ($t === '') {
			return array('', '');
		}
		if (preg_match('/^(.+?)\s+(\S+)\s*$/u', $t, $m)) {
			$candidate = $m[2];
			if (preg_match('/[🔼🔻⬆️⬇️➖▲▼]/u', $candidate)) {
				$main = trim($m[1]);
				$suffix = $candidate;
				if (mb_substr($suffix, -1, 1, 'UTF-8') !== '.') {
					$suffix .= '.';
				}
				return array($main, $suffix);
			}
		}
		return array($t, '');
	}

	private static function _summaryLines($pos, $sp1, $seed) {
		$fn = strlen(trim((string) $sp1)) ? trim((string) $sp1) : 'Talent';
		return array(
			'Fokus ' . $pos . ': Beobachtung zu ' . $fn,
			'Einschätzung mit Positionsbezug (' . $pos . ')',
			'Kurzbericht: ' . $fn,
		);
	}

	private static function _potTexts($cat) {
		$map = array(
			'ELITE' => array(
				'Er kann sich zu einem absoluten Topspieler entwickeln.',
				'Das obere Limit ist außergewöhnlich hoch.',
				'Spieler mit klar erkennbarem Starpotenzial.',
				'Hier sehen wir mögliches Weltklasse-Niveau.',
				'Langfristig ein dominanter Spieler denkbar.',
				'Die Spitze des Bands spricht für Elite-Perspektive.',
				'Mit Führungsrolle ist langfristig zu rechnen.',
			),
			'HIGH' => array(
				'Klar überdurchschnittliches Entwicklungspotenzial.',
				'Könnte sich zu einem Führungsspieler entwickeln.',
				'Sehr interessante Obergrenze.',
				'Mit richtiger Entwicklung ein Schlüsselspieler.',
				'Hohe Qualität in der Spitze möglich.',
				'Attraktives Upside im oberen Bereich.',
			),
			'SOLID' => array(
				'Solide Entwicklung möglich.',
				'Stabiler Spieler mit klar definiertem Limit.',
				'Kein Superstar, aber verlässlich.',
				'Gute Ergänzung für ambitionierte Teams.',
				'Begrenztes, aber brauchbares Potenzial.',
				'Erwartbar solide Karriereperspektive.',
			),
			'LOW' => array(
				'Nur begrenztes Entwicklungspotenzial.',
				'Wird vermutlich kein Topniveau erreichen.',
				'Eher ein Kaderspieler.',
				'Kaum Entwicklungsspielraum erkennbar.',
				'Stagnation wahrscheinlich.',
				'Fokus sollte auf kurzfristiger Nutzbarkeit liegen.',
			),
		);
		return isset($map[$cat]) ? $map[$cat] : $map['SOLID'];
	}

	private static function _formTexts($cat) {
		$map = array(
			'TOP' => array(
				'überragende Leistungen zuletzt',
				'konstant auf hohem Niveau',
				'in bestechender Form',
				'dominiert aktuell Spiele',
				'kaum Schwächen erkennbar',
				'sehr überzeugende Eindrücke',
			),
			'GUT' => array(
				'solide Leistungen',
				'meist zuverlässig',
				'ordentliche Auftritte',
				'stabil im Spiel',
				'konstant präsent',
				'überwiegend positive Signale',
			),
			'OK' => array(
				'durchschnittliche Leistungen',
				'wechselhafte Auftritte',
				'ohne klare Highlights',
				'solide, aber unscheinbar',
				'mit Luft nach oben',
			),
			'SCHLECHT' => array(
				'schwache Formphase',
				'unter den Erwartungen',
				'instabile Leistungen',
				'kaum Einfluss aufs Spiel',
				'deutlich abgebaut',
			),
		);
		return isset($map[$cat]) ? $map[$cat] : $map['OK'];
	}

	private static function _trendTexts($cat) {
		$map = array(
			'STARK_STEIGEND' => array(
				'stark steigend 🔼',
				'klar im Aufwind 🔼',
				'sehr dynamische Entwicklung 🔼',
				'explosiver Aufwärtstrend 🔼',
			),
			'STEIGEND' => array(
				'positive Entwicklung ⬆️',
				'leicht verbessert ⬆️',
				'auf gutem Weg ⬆️',
				'tendenzielle Verbesserung ⬆️',
			),
			'STABIL' => array(
				'stabil ➖',
				'ohne Veränderung ➖',
				'gleichbleibend ➖',
				'kein klarer Auf- oder Abwärtsdrift ➖',
			),
			'FALLEND' => array(
				'leicht rückläufig ⬇️',
				'deutlich fallend ⬇️',
				'negativer Verlauf ⬇️',
				'Tendenz nach unten ⬇️',
			),
			'KRITISCH' => array(
				'kritische Entwicklung 🔻',
				'Alarmzeichen in der Kurve 🔻',
				'starker Leistungsabfall 🔻',
			),
		);
		return isset($map[$cat]) ? $map[$cat] : $map['STABIL'];
	}

	private static function _riskPoolPrecise() {
		return array(
			'Prognose belastbar innerhalb der genannten Spanne.',
			'Datenlage erlaubt eine klare Einordnung.',
			'Entwicklung gut nachvollziehbar.',
		);
	}

	private static function _riskPoolSolid() {
		return array(
			'Entwicklung stark formabhängig.',
			'Könnte sich noch deutlich verändern.',
			'Prognose mit üblicher Unsicherheit behaftet.',
			'Schwankungen möglich.',
		);
	}

	private static function _riskPoolVague() {
		return array(
			'Bewertung basiert auf begrenzten Daten.',
			'Prognose mit Unsicherheit behaftet.',
			'Entwicklung nicht garantiert.',
			'Risiko eines Leistungsabfalls vorhanden.',
		);
	}

	private static function _riskPoolChaos() {
		return array(
			'Daten widersprechen sich teilweise — vorsichtig interpretieren.',
			'Mehrfachbeobachtung dringend empfohlen.',
			'Scout-Noise: Einschätzung nur grob belastbar.',
			'Hohe Varianz — Entscheidung mit Risiko.',
		);
	}

	private static function _pickRisk($seed, $scoutLevel, $potWrong, $trendWrong) {
		if ($potWrong || $trendWrong) {
			return self::_pickFromPool(self::_riskPoolChaos(), $seed, 'rskc');
		}
		if ($scoutLevel >= 80) {
			return self::_pickFromPool(self::_riskPoolPrecise(), $seed, 'rskp');
		}
		if ($scoutLevel >= 60) {
			return self::_pickFromPool(self::_riskPoolSolid(), $seed, 'rsks');
		}
		if ($scoutLevel >= 40) {
			return self::_pickFromPool(self::_riskPoolVague(), $seed, 'rskv');
		}
		return self::_pickFromPool(self::_riskPoolChaos(), $seed, 'rskx');
	}

	private static function _finalTexts($tier) {
		$map = array(
			'TOP' => array(
				'Unbedingt weiter beobachten.',
				'Sehr interessante Option.',
				'Könnte ein Schlüsselspieler werden.',
				'Priorität: nähere Verfolgung.',
			),
			'MID' => array(
				'Solide Option.',
				'Für die Breite interessant.',
				'Situationsabhängig sinnvoll.',
				'Kann Sinn ergeben, wenn der Kader passt.',
			),
			'LOW' => array(
				'Kein prioritäres Ziel.',
				'Aktuell nicht überzeugend.',
				'Begrenzter Nutzen.',
				'Nur bei klarer Lücke relevant.',
			),
		);
		return isset($map[$tier]) ? $map[$tier] : $map['MID'];
	}

	private static function _miniInsight($archetype, $formCat, $trendCat, $seed) {
		if ($archetype === 'wundertalent') {
			return '🔥 Überperformt aktuell';
		}
		if ($archetype === 'fehleinschaetzung') {
			return '🧩 schwer einzuschätzen';
		}
		if ($archetype === 'rohdiamant') {
			return '💎 verstecktes Potenzial';
		}
		if ($archetype === 'soforthilfe') {
			return '⚠️ Entwicklung stagniert';
		}
		if ($formCat === 'TOP' && ($trendCat === 'STEIGEND' || $trendCat === 'STARK_STEIGEND')) {
			return '🔼 Formanstieg erkannt';
		}
		if ($trendCat === 'STABIL' || $trendCat === 'FALLEND') {
			return self::_pickFromPool(array('⚠️ Entwicklung stagniert', '📉 Trend vorsichtig beobachten'), $seed, 'mi');
		}
		return self::_pickFromPool(array('🔼 Formanstieg erkannt', '🧩 Profil gemischt'), $seed, 'mi2');
	}

	private static function _pickFromPool(array $lines, $seed, $salt) {
		if (!count($lines)) {
			return '';
		}
		$i = abs((int) crc32((string) $seed . '|' . (string) $salt)) % count($lines);
		return (string) $lines[$i];
	}

	private static function _rngInt($seed, $salt, $min, $max) {
		$min = (int) $min;
		$max = (int) $max;
		if ($max < $min) {
			$t = $max;
			$max = $min;
			$min = $t;
		}
		$range = $max - $min + 1;
		$h = abs((int) crc32((string) $seed . '|' . (string) $salt));
		return $min + ($h % $range);
	}

	private static function _rngFloat($seed, $salt, $min, $max) {
		$min = (float) $min;
		$max = (float) $max;
		if ($max < $min) {
			$t = $max;
			$max = $min;
			$min = $t;
		}
		$u = (abs((int) crc32((string) $seed . '|' . (string) $salt . '|f')) % 10000) / 10000.0;
		return $min + ($max - $min) * $u;
	}
}
