<?php

/**
 * Turns player playstyles into visible personality inside the live commentary.
 *
 * Probability bonuses already happen in PlayerPlayingStyleService. This layer
 * makes the same style readable as behaviour, story memory and highlight text.
 */
class MatchPlaystyleCommentaryService {

	private static $CONTEXT_TO_TAGS = array(
		'pass' => array('pass', 'creative', 'distribute', 'through_ball', 'buildup', 'combo', 'wall'),
		'pass_fail' => array('pass', 'creative', 'distribute', 'through_ball', 'buildup', 'combo', 'wall'),
		'dribble' => array('dribble', 'combo', 'speed', 'invert'),
		'duel_win' => array('tackle', 'press', 'intercept', 'destroy', 'physis', 'balance', 'aerial'),
		'duel_lose' => array('tackle', 'press', 'intercept', 'destroy', 'physis', 'balance', 'aerial'),
		'shot' => array('shoot', 'close_range', 'header_forward', 'aerial', 'fk', 'standard', 'deep_run', 'invert'),
		'goal' => array('shoot', 'close_range', 'header_forward', 'aerial', 'fk', 'standard', 'deep_run', 'invert'),
		'keeper' => array('reflex', 'line', 'aerial', 'sweeper', 'cross', 'penalty_save'),
		'standard' => array('standard', 'fk', 'cross', 'aerial', 'header_forward'),
		'pressing' => array('press', 'intercept', 'tackle', 'counter'),
		'counter' => array('counter', 'speed', 'deep_run', 'press'),
	);

	private static $STYLE_TEXTS = array(
		'tw_mitspielend' => array(
			'pass' => array('{sp1} steht weit vor seinem Tor und beteiligt sich fast wie ein zusätzlicher Feldspieler am Aufbau.'),
			'pass_fail' => array('Der riskante Aufbau von {sp1} ist mutig, aber diesmal bringt er {ma1} unter Druck.'),
			'keeper' => array('{sp1} liest die Szene früh und ist außerhalb der Linie sofort anspielbar.'),
			'highlight' => array('MIT SPIELENDEM TORWART! {sp1} kommt weit heraus und entschärft die Szene, bevor sie richtig brennt.'),
		),
		'tw_libero' => array(
			'pass' => array('Fast wie ein Libero schiebt {sp1} hoch und öffnet den nächsten Passweg.'),
			'keeper' => array('{sp1} steht mutig hoch und räumt den Raum hinter der Abwehr ab.'),
			'highlight' => array('LIBERO-TORWART {sp1}! Er erkennt den Tiefenlauf sofort und klärt weit vor dem eigenen Tor.'),
		),
		'tw_linien' => array(
			'keeper' => array('{sp1} bleibt lange stehen und macht die kurze Ecke stark zu.'),
			'highlight' => array('LINIEN-KEEPER {sp1}! Auf der Linie reagiert er stark und hält {ma1} im Spiel.'),
		),
		'tw_elfer_killer' => array(
			'keeper' => array('{sp1} bewegt sich auf der Linie und versucht, den Schützen aus dem Rhythmus zu bringen.'),
			'highlight' => array('ELFER-KILLER {sp1}! Er ahnt die Ecke und ist rechtzeitig unten.'),
		),
		'tw_flankenfaenger' => array(
			'keeper' => array('{sp1} kommt entschlossen aus dem Tor und will den hohen Ball sofort kontrollieren.'),
			'standard' => array('{sp1} übernimmt im Fünfmeterraum Verantwortung und pflückt die Hereingabe herunter.'),
			'highlight' => array('FLANKENFÄNGER {sp1}! Er steigt durch das Gewühl und nimmt die Ecke sicher aus der Luft.'),
		),
		'tw_reflexmonster' => array(
			'keeper' => array('{sp1} reagiert aus kürzester Distanz blitzschnell.'),
			'highlight' => array('REFLEXMONSTER {sp1}! Aus nächster Nähe reißt er die Hand hoch und verhindert den Einschlag.'),
		),
		'iv_abraeumer' => array(
			'duel_win' => array('{sp1} beendet den Angriff kompromisslos und räumt die Situation sauber ab.'),
			'duel_lose' => array('{sp1} will kompromisslos dazwischen, kommt diesmal aber einen Schritt zu spät.'),
			'highlight' => array('ABRÄUMER {sp1}! Kein Zögern, kein Risiko, der Angriff ist beendet.'),
		),
		'iv_aufbau' => array(
			'pass' => array('{sp1} bleibt unter Druck ruhig und eröffnet das Spiel kontrolliert durch die erste Linie.'),
			'pass_fail' => array('{sp1} sucht die saubere Eröffnung, aber der Passweg schließt sich im letzten Moment.'),
		),
		'iv_kopfball' => array(
			'standard' => array('Bei hohen Bällen ist {sp1} sofort präsent und sucht das Luftduell.'),
			'shot' => array('{sp1} steigt sichtbar höher als die Gegenspieler und bekommt Druck hinter den Kopfball.'),
			'highlight' => array('KOPFBALL-UNGEHEUER {sp1}! Er schraubt sich über alle anderen und dominiert die Luft.'),
		),
		'iv_taktgeber' => array(
			'pass' => array('{sp1} dirigiert die Abwehrreihe und schiebt seine Mitspieler in die richtige Position.'),
			'duel_win' => array('{sp1} liest die Situation früh und organisiert die Klärung, bevor es gefährlich wird.'),
		),
		'iv_aggro_zweikampf' => array(
			'duel_win' => array('{sp1} geht mit voller Wucht in den Zweikampf und setzt sofort ein Zeichen.'),
			'duel_lose' => array('{sp1} attackiert sehr aggressiv, öffnet dadurch aber kurz den Raum hinter sich.'),
		),
		'dm_zerstoerer' => array(
			'duel_win' => array('{sp1} stellt sich genau in den Passweg und zerstört den Angriff, bevor er gefährlich wird.'),
			'pressing' => array('{sp1} macht das Zentrum dicht und nimmt {ma2} den Rhythmus.'),
		),
		'dm_passmaschine' => array(
			'pass' => array('{sp1} verteilt die Bälle mit beeindruckender Ruhe und hält das Spiel im Rhythmus.'),
			'pass_fail' => array('Selbst {sp1} findet diesmal keinen sauberen Winkel durch die gegnerische Ordnung.'),
		),
		'dm_sechser_spielmacher' => array(
			'pass' => array('{sp1} hebt den Kopf und eröffnet mit einem klugen Ball in die Tiefe.'),
			'highlight' => array('SECHSER MIT IDEE! {sp1} überspielt mit einem Pass gleich zwei Linien.'),
		),
		'dm_anker' => array(
			'duel_win' => array('{sp1} bleibt vor der Abwehr und gibt seinem Team genau die Stabilität, die es braucht.'),
		),
		'dm_balljaeger' => array(
			'pressing' => array('{sp1} riecht den zweiten Ball und ist sofort wieder am Gegner dran.'),
			'duel_win' => array('{sp1} setzt energisch nach und gewinnt den Ball direkt zurück.'),
			'duel_lose' => array('{sp1} jagt dem Ball hinterher, kommt diesmal aber einen Tick zu spät.'),
			'highlight' => array('UNGLAUBLICHES NACHSETZEN! {sp1} verliert den Ball nicht aus den Augen und erobert ihn sofort wieder.'),
		),
		'zm_b2b' => array(
			'counter' => array('{sp1} taucht erst hinten auf und treibt den Ball dann sofort wieder nach vorne.'),
			'pressing' => array('{sp1} arbeitet von Strafraum zu Strafraum und hält die Intensität hoch.'),
		),
		'zm_balancierer' => array(
			'pass' => array('{sp1} hält die Mitte zusammen und verhindert, dass {ma1} die Ordnung verliert.'),
		),
		'zm_taktgeber' => array(
			'pass' => array('{sp1} bestimmt das Tempo und entscheidet, wann {ma1} beschleunigt.'),
			'highlight' => array('WAS FÜR EINE ÜBERSICHT! {sp1} sieht den Laufweg, den sonst niemand erkannt hätte.'),
		),
		'zm_pressing_stratege' => array(
			'pressing' => array('{sp1} gibt das Signal zum Anlaufen, und das ganze Mittelfeld schiebt nach.'),
		),
		'zm_techniker' => array(
			'dribble' => array('{sp1} löst die enge Situation mit einem feinen ersten Kontakt.'),
			'pass' => array('{sp1} nimmt den Ball sauber mit und findet sofort die nächste Lösung.'),
		),
		'om_kreativ' => array(
			'pass' => array('{sp1} sieht einen Passweg, den sonst kaum jemand erkannt hätte.'),
			'highlight' => array('KREATIVER MOMENT! {sp1} öffnet die Defensive mit einem Pass, der die ganze Szene verändert.'),
		),
		'om_torgefahr' => array(
			'shot' => array('{sp1} sucht sofort den Abschluss, sobald sich ein kleines Fenster öffnet.'),
			'goal' => array('{sp1} erkennt den Moment und zieht ohne jedes Zögern ab.'),
		),
		'om_raumdeuter' => array(
			'shot' => array('{sp1} verschwindet kurz aus dem Blickfeld der Verteidiger und taucht genau im freien Raum wieder auf.'),
			'pass' => array('Niemand fühlt sich in dieser Zone richtig für {sp1} zuständig.'),
			'highlight' => array('RAUMDEUTER {sp1}! Schon wieder taucht er völlig frei zwischen den Linien auf.'),
		),
		'om_dribbel' => array(
			'dribble' => array('{sp1} fordert seinen Gegenspieler direkt heraus und nimmt den Ball eng am Fuß mit.'),
			'duel_win' => array('{sp1} lässt {sp2} mit einer schnellen Bewegung stehen.'),
			'duel_lose' => array('Der Trick von {sp1} ist diesmal etwas zu verspielt.'),
			'highlight' => array('DAS STADION APPLAUDIERT! {sp1} lässt gleich zwei Gegenspieler stehen.'),
		),
		'om_standard' => array(
			'standard' => array('{sp1} legt sich den Ball mit viel Ruhe zurecht. Das sieht nach einer einstudierten Variante aus.'),
			'highlight' => array('STANDARDSPEZIALIST {sp1}! Schon der Anlauf zeigt, wie gefährlich diese Situation werden kann.'),
		),
		'lm_klassisch' => array(
			'pass' => array('{sp1} bleibt breit, zieht bis zur Grundlinie und sucht die Flanke.'),
		),
		'lm_invers' => array(
			'dribble' => array('{sp1} zieht nach innen und öffnet sich den Winkel für den Abschluss.'),
		),
		'lm_lauf_arbeiter' => array(
			'pressing' => array('{sp1} arbeitet den kompletten Flügel rauf und runter.'),
		),
		'lm_kreativ_aussen' => array(
			'pass' => array('{sp1} wartet nicht auf die Flanke, sondern sucht den cleveren Pass in den Rückraum.'),
		),
		'rm_klassisch_flank' => array(
			'pass' => array('{sp1} sucht sofort den Weg zur Grundlinie und will die Hereingabe bringen.'),
		),
		'rm_invers' => array(
			'dribble' => array('{sp1} zieht von außen nach innen und öffnet sich den Schusswinkel.'),
		),
		'rm_umschalt' => array(
			'counter' => array('{sp1} startet im Umschaltmoment sofort in den freien Raum.'),
		),
		'ls_sprint' => array(
			'counter' => array('{sp1} zündet den Turbo und gewinnt auf den ersten Metern sofort Raum.'),
			'highlight' => array('SPRINTWUNDER {sp1}! Er legt sich den Ball vorbei und ist plötzlich nicht mehr einzuholen.'),
		),
		'ls_dribbler' => array(
			'dribble' => array('{sp1} fordert {sp2} im Eins-gegen-eins heraus.'),
			'highlight' => array('{sp1} tanzt auf dem Flügel an und bringt die Defensive völlig ins Wackeln.'),
		),
		'ls_vorlage' => array(
			'pass' => array('{sp1} hebt den Kopf und spielt den Ball scharf in den gefährlichen Raum.'),
		),
		'rs_speedster' => array(
			'counter' => array('{sp1} startet mit purem Tempo in die Tiefe.'),
		),
		'rs_schlenzer' => array(
			'shot' => array('{sp1} zieht nach innen und sucht mit Gefühl das lange Eck.'),
		),
		'rs_konter' => array(
			'counter' => array('{sp1} lauert bereits hinter der Abwehr und startet im perfekten Moment.'),
		),
		'rs_flankenlaeufer' => array(
			'pass' => array('{sp1} nimmt Tempo auf und bringt die Flanke scharf in den Strafraum.'),
		),
		'ms_knipser' => array(
			'shot' => array('{sp1} lauert genau dort, wo ein Torjäger stehen muss.'),
			'goal' => array('{sp1} braucht heute nicht viele Kontakte, aber genau solche Momente.'),
			'duel_lose' => array('{sp1} steht goldrichtig, trifft den Ball diesmal aber nicht sauber.'),
			'highlight' => array('INSTINKT PUR! {sp1} reagiert schneller als alle anderen und drückt den Ball über die Linie.'),
		),
		'ms_wand' => array(
			'pass' => array('{sp1} behauptet den Ball mit dem Rücken zum Tor und legt sauber ab.'),
			'duel_win' => array('{sp1} hält gleich zwei Gegenspieler von sich fern und macht den Ball fest.'),
			'highlight' => array('GANZ STARK! {sp1} bindet die Verteidiger und öffnet dadurch Raum für {ma1}.'),
		),
		'ms_kopf' => array(
			'standard' => array('{sp1} orientiert sich sofort Richtung Fünfmeterraum. Bei hohen Bällen ist er kaum zu stoppen.'),
			'shot' => array('{sp1} steigt zwischen zwei Verteidigern hoch und bekommt Druck hinter den Kopfball.'),
		),
		'ms_tiefe' => array(
			'counter' => array('{sp1} startet genau im richtigen Moment hinter die Abwehrkette.'),
			'highlight' => array('TIEFER LAUF! {sp1} ist im Rücken der Abwehr plötzlich völlig frei.'),
		),
		'ms_pressing' => array(
			'pressing' => array('{sp1} lässt dem Spielaufbau überhaupt keine Ruhe.'),
			'duel_win' => array('Das Pressing zahlt sich aus: {sp1} erzwingt den Ballgewinn.'),
			'highlight' => array('PRESSING-STÜRMER {sp1}! Er jagt den Verteidiger an und erzwingt die hektische Klärung.'),
		),
		'ms_technik' => array(
			'pass' => array('{sp1} verarbeitet den Ball sauber und bindet sofort den nächsten Mitspieler ein.'),
			'dribble' => array('{sp1} nimmt den Ball technisch sauber mit und löst die enge Situation.'),
		),
	);

	public static function buildPlaystyleText(SimulationMatch $match, $actionType, $focusPlayer = null, $secondaryPlayer = null) {
		if (!$focusPlayer instanceof SimulationPlayer || !is_array($focusPlayer->playstyleIds) || !count($focusPlayer->playstyleIds)) {
			return '';
		}
		if (class_exists('PlayerPlayingStyleService') && !PlayerPlayingStyleService::isEnabled()) {
			return '';
		}
		$context = self::_contextForAction($match, (string) $actionType);
		if ($context === '') {
			return '';
		}
		$styleId = self::_bestStyleForContext($focusPlayer, $context);
		if ($styleId === '') {
			return '';
		}
		if (!self::_maySpeak($match, $focusPlayer, $styleId, $context)) {
			return '';
		}
		self::_remember($match, $focusPlayer, $styleId, $context);
		return self::_textFor($match, $focusPlayer, $styleId, $context);
	}

	public static function buildPairingText(SimulationMatch $match, $actionType, $focusPlayer = null, $secondaryPlayer = null) {
		if (!$focusPlayer instanceof SimulationPlayer || !$secondaryPlayer instanceof SimulationPlayer) {
			return '';
		}
		$styleA = self::_firstStyle($focusPlayer);
		$styleB = self::_firstStyle($secondaryPlayer);
		if ($styleA === '' || $styleB === '') {
			return '';
		}
		$key = self::_pairKey($styleA, $styleB);
		$minuteKey = 'pair_' . $key;
		if (isset($match->storyPlaystyleLastMinuteByGroup[$minuteKey]) && ((int) $match->minute - (int) $match->storyPlaystyleLastMinuteByGroup[$minuteKey]) < 18) {
			return '';
		}
		$text = self::_pairingTemplate($styleA, $styleB);
		if ($text === '') {
			return '';
		}
		$match->storyPlaystyleLastMinuteByGroup[$minuteKey] = (int) $match->minute;
		return $text;
	}

	private static function _contextForAction(SimulationMatch $match, $actionType) {
		$type = (string) $actionType;
		if (strpos($type, 'Tor') !== false) {
			return 'goal';
		}
		if (strpos($type, 'Torschuss') !== false || strpos($type, 'Abschluss') !== false) {
			return 'shot';
		}
		if (strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false || strpos($type, 'Freisto') !== false || strpos($type, 'Elfmeter') !== false) {
			return 'standard';
		}
		if (strpos($type, 'Dribbling') !== false || strpos($type, 'dribble') !== false) {
			return 'dribble';
		}
		if (strpos($type, 'Zweikampf_gewonnen') !== false || strpos($type, 'Duell_vor_Abschluss_gewonnen') !== false || strpos($type, 'pressing_interception') !== false) {
			return 'duel_win';
		}
		if (strpos($type, 'Zweikampf_verloren') !== false || strpos($type, 'Duell_vor_Abschluss_verloren') !== false) {
			return 'duel_lose';
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'turnover_error') !== false) {
			return 'pass_fail';
		}
		if (!empty($match->tickerShotCounter) || strpos($type, 'Konter') !== false) {
			return 'counter';
		}
		if (strpos($type, 'Pass') !== false || strpos($type, 'Seitenwechsel') !== false || strpos($type, 'implied_pass') !== false) {
			return 'pass';
		}
		if (strpos($type, 'Parade') !== false || strpos($type, 'Torwart') !== false) {
			return 'keeper';
		}
		return '';
	}

	private static function _bestStyleForContext(SimulationPlayer $player, $context) {
		$ids = array_values((array) $player->playstyleIds);
		$tagsWanted = isset(self::$CONTEXT_TO_TAGS[$context]) ? self::$CONTEXT_TO_TAGS[$context] : array();
		$bestId = '';
		$bestScore = 0;
		foreach ($ids as $idx => $sid) {
			$sid = (string) $sid;
			if ($sid === '') {
				continue;
			}
			$tags = class_exists('PlayerPlaystyleCatalog') ? PlayerPlaystyleCatalog::getTags($sid) : array();
			$score = max(0, 4 - (int) $idx);
			foreach ($tags as $tag) {
				if (in_array($tag, $tagsWanted, true)) {
					$score += 3;
				}
			}
			if (isset(self::$STYLE_TEXTS[$sid][$context])) {
				$score += 5;
			}
			if ($score > $bestScore) {
				$bestScore = $score;
				$bestId = $sid;
			}
		}
		return ($bestScore >= 5) ? $bestId : '';
	}

	private static function _maySpeak(SimulationMatch $match, SimulationPlayer $player, $styleId, $context) {
		$group = 'style_' . $styleId . '_' . $context;
		if (isset($match->storyPlaystyleLastMinuteByGroup[$group]) && ((int) $match->minute - (int) $match->storyPlaystyleLastMinuteByGroup[$group]) < 10) {
			return false;
		}
		$importance = self::_importance($match, $context);
		$memoryCount = self::_memoryCount($match, $player, $styleId);
		$chance = 18 + (int) floor($importance / 3) + min(18, $memoryCount * 4);
		if ($context === 'goal' || $context === 'standard') {
			$chance += 18;
		}
		return SimulationHelper::getMagicNumber(1, 100) <= max(10, min(76, $chance));
	}

	private static function _remember(SimulationMatch $match, SimulationPlayer $player, $styleId, $context) {
		$pid = (int) $player->id;
		if (!isset($match->storyPlaystyleMemory[$pid])) {
			$match->storyPlaystyleMemory[$pid] = array();
		}
		$key = (string) $styleId;
		if (!isset($match->storyPlaystyleMemory[$pid][$key])) {
			$match->storyPlaystyleMemory[$pid][$key] = 0;
		}
		$match->storyPlaystyleMemory[$pid][$key] = (int) $match->storyPlaystyleMemory[$pid][$key] + 1;
		$match->storyPlaystyleMemory[$pid]['last_context'] = (string) $context;
		$match->storyPlaystyleMemory[$pid]['last_minute'] = (int) $match->minute;
		$match->storyPlaystyleLastMinuteByGroup['style_' . $styleId . '_' . $context] = (int) $match->minute;
	}

	private static function _textFor(SimulationMatch $match, SimulationPlayer $player, $styleId, $context) {
		$importance = self::_importance($match, $context);
		$bucket = ($importance >= 74 && isset(self::$STYLE_TEXTS[$styleId]['highlight'])) ? 'highlight' : $context;
		$texts = array();
		if (isset(self::$STYLE_TEXTS[$styleId][$bucket])) {
			$texts = self::$STYLE_TEXTS[$styleId][$bucket];
		} elseif (isset(self::$STYLE_TEXTS[$styleId][$context])) {
			$texts = self::$STYLE_TEXTS[$styleId][$context];
		}
		if (!count($texts)) {
			return self::_genericText($styleId, $context);
		}
		$text = $texts[array_rand($texts)];
		$count = self::_memoryCount($match, $player, $styleId);
		if ($count >= 3 && SimulationHelper::getMagicNumber(1, 100) <= 35) {
			$text = 'Schon wieder zeigt {sp1} genau diesen Stil. ' . $text;
		}
		return $text;
	}

	private static function _genericText($styleId, $context) {
		$label = class_exists('PlayerPlaystyleCatalog') ? PlayerPlaystyleCatalog::getLabel($styleId) : $styleId;
		switch ((string) $context) {
			case 'goal':
			case 'shot':
				return '{sp1} bringt hier seine Rolle als ' . $label . ' sichtbar in die Szene ein.';
			case 'duel_win':
			case 'pressing':
				return '{sp1} setzt mit seinem Profil als ' . $label . ' sofort nach.';
			case 'pass':
				return '{sp1} prägt den Angriff mit seinem Stil als ' . $label . '.';
			case 'pass_fail':
			case 'duel_lose':
				return 'Diesmal reicht der typische ' . $label . '-Ansatz von {sp1} nicht ganz.';
		}
		return '{sp1} zeigt in dieser Szene klar seine Spielweise als ' . $label . '.';
	}

	private static function _pairingTemplate($styleA, $styleB) {
		$tagsA = class_exists('PlayerPlaystyleCatalog') ? PlayerPlaystyleCatalog::getTags($styleA) : array();
		$tagsB = class_exists('PlayerPlaystyleCatalog') ? PlayerPlaystyleCatalog::getTags($styleB) : array();
		if (in_array('pass', $tagsA, true) && in_array('deep_run', $tagsB, true)) {
			return '{sp1} erkennt den Laufweg sofort, während {sp2} genau im richtigen Moment zwischen den Verteidigern auftaucht.';
		}
		if (in_array('cross', $tagsA, true) && (in_array('aerial', $tagsB, true) || in_array('header_forward', $tagsB, true))) {
			return '{sp1} sucht die Flanke, und {sp2} orientiert sich sofort dorthin, wo hohe Bälle gefährlich werden.';
		}
		if (in_array('press', $tagsA, true) && in_array('counter', $tagsB, true)) {
			return '{sp1} jagt sofort nach, und {sp2} lauert bereits auf den freien Raum nach dem Ballgewinn.';
		}
		if (in_array('dribble', $tagsA, true) && in_array('tackle', $tagsB, true)) {
			return 'Schon mehrfach prallen heute {sp1} und {sp2} direkt aufeinander. Dieses Duell bekommt eine eigene Geschichte.';
		}
		if ((in_array('aerial', $tagsA, true) || in_array('header_forward', $tagsA, true)) && (in_array('destroy', $tagsB, true) || in_array('tackle', $tagsB, true))) {
			return 'Im direkten Duell schenken sich {sp1} und {sp2} heute überhaupt nichts.';
		}
		return '';
	}

	private static function _firstStyle(SimulationPlayer $player) {
		if (!is_array($player->playstyleIds) || !count($player->playstyleIds)) {
			return '';
		}
		return (string) $player->playstyleIds[0];
	}

	private static function _pairKey($a, $b) {
		$pair = array((string) $a, (string) $b);
		sort($pair);
		return implode('_', $pair);
	}

	private static function _memoryCount(SimulationMatch $match, SimulationPlayer $player, $styleId) {
		$pid = (int) $player->id;
		if (!isset($match->storyPlaystyleMemory[$pid]) || !isset($match->storyPlaystyleMemory[$pid][(string) $styleId])) {
			return 0;
		}
		return (int) $match->storyPlaystyleMemory[$pid][(string) $styleId];
	}

	private static function _importance(SimulationMatch $match, $context) {
		$importance = 14;
		if ($context === 'goal') $importance += 70;
		if ($context === 'shot') $importance += 35;
		if ($context === 'standard') $importance += 25;
		if ($context === 'counter') $importance += 18;
		if (!empty($match->tickerBigChance)) $importance += 28;
		if ((int) $match->minute >= 75) $importance += 10;
		if ((int) $match->storyPressureLevel >= 2) $importance += 8;
		return max(0, min(100, $importance));
	}
}

?>
