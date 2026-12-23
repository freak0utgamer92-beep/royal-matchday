<?php
/******************************************************
 * Liveticker-Texte mit Bezug zu Spielerstilen (optional).
 ******************************************************/

class PlayerPlaystyleTickerService {

	private static $MESSAGE_TO_CTX = array(
		'Tor' => 'shoot_goal',
		'Tor_mit_vorlage' => 'shoot_goal',
		'Torschuss_daneben' => 'shoot_miss',
		'Torschuss_auf_Tor' => 'shoot_miss',
		'Zweikampf_gewonnen' => 'tackle_win',
		'Zweikampf_verloren' => 'tackle_lose',
		'Pass_daneben' => 'pass_fail',
		'Freistoss_treffer' => 'fk',
		'Freistoss_daneben' => 'fk',
		'Elfmeter_erfolg' => 'penalty_shoot',
		'Elfmeter_verschossen' => 'penalty_shoot',
		'Ecke' => 'corner',
	);

	/** styleId => ctx => strings mit {sp1},{sp2},… */
	private static $SPECIFIC = array(
		'iv_abraeumer' => array(
			'tackle_win' => array('{sp1} geht kompromisslos dazwischen – keine Chance für den Angreifer!'),
		),
		'om_kreativ' => array(
			'pass_fail' => array('{sp1} will den genialen Steckpass setzen – die Lücke ist heute zu eng.'),
			'shoot_goal' => array('{sp1} spielt den Ball genial durch die Gasse – und trifft!'),
		),
		'tw_reflexmonster' => array(
			'shoot_miss' => array('{sp1} pariert aus nächster Nähe – Reflexe wie eine Katze!'),
			'penalty_save' => array('{sp1} liest den Schützen – Elfmeter gehalten!'),
		),
		'tw_elfer_killer' => array(
			'shoot_miss' => array('{sp1} wehrt den Strafstoß ab – Spezialgebiet!'),
			'penalty_save' => array('{sp1} hält den Elfmeter – Elfer-Killer!'),
		),
		'dm_zerstoerer' => array(
			'tackle_win' => array('{sp1} räumt im Mittelfeld gnadenlos auf.'),
		),
		'dm_passmaschine' => array(
			'pass_fail' => array('{sp1} riskiert das Tempo-Spiel – diesmal zu ungenau.'),
		),
		'zm_taktgeber' => array(
			'pass_fail' => array('{sp1} sucht den öffnenden Pass – der Gegner steht sicher.'),
		),
		'av_flankengeber' => array(
			'corner' => array('{sp1} schwingt sich zur Standardsituation – Flankenfuchs!'),
		),
		'om_standard' => array(
			'fk' => array('{sp1} tritt an – Standards sind sein Metier!'),
		),
		'ms_knipser' => array(
			'shoot_goal' => array('{sp1} zeigt die kalte Schnauze eines echten Knipsers!'),
		),
		'ls_dribbler' => array(
			'tackle_win' => array('{sp1} tanzt aus dem Zweikampf – dribbelstark!'),
		),
	);

	private static $GENERIC = array(
		'tackle_win' => array('{sp1} setzt ein Markenzeichen – Stil: {style}!'),
		'tackle_lose' => array('{sp1} kommt zu spät – {style} reicht heute nicht.'),
		'pass_fail' => array('{sp1} verliert den Ball im Aufbau ({style}).'),
		'shoot_goal' => array('{sp1} trifft – genau das, was man von einem {style} erwartet!'),
		'shoot_miss' => array('{sp1} hat Abschlusschance – heute ziert sich der {style}.'),
		'fk' => array('{sp1} übernimmt – Profil {style}.'),
		'penalty_shoot' => array('{sp1} vom Punkt – typisch {style}!'),
		'corner' => array('{sp1} mit der Ecke – {style} macht Druck.'),
	);

	public static function messageTypeToContext($messageType) {
		$t = (string) $messageType;
		return isset(self::$MESSAGE_TO_CTX[$t]) ? self::$MESSAGE_TO_CTX[$t] : '';
	}

	/**
	 * Mappt erweiterte Liveticker-Aktionen auf Spielstil-Kontexte.
	 *
	 * @param string $messageType
	 * @return string Kontext oder leer
	 */
	public static function inferContextForVariant($messageType) {
		$t = (string) $messageType;
		if (strncmp($t, 'Torschuss', 9) === 0) {
			return 'shoot_miss';
		}
		if (strncmp($t, 'Tor', 3) === 0) {
			return 'shoot_goal';
		}
		if (strncmp($t, 'Pass_daneben', 12) === 0) {
			return 'pass_fail';
		}
		if (strncmp($t, 'Freistoss', 9) === 0 || strncmp($t, 'Freisto', 7) === 0) {
			return 'fk';
		}
		if (strncmp($t, 'Elfmeter', 8) === 0) {
			return 'penalty_shoot';
		}
		if (strncmp($t, 'Ecke', 4) === 0) {
			return 'corner';
		}
		if (strncmp($t, 'Zweikampf_gewonnen', 18) === 0) {
			return 'tackle_win';
		}
		if (strncmp($t, 'Zweikampf_verloren', 18) === 0) {
			return 'tackle_lose';
		}
		return '';
	}

	/**
	 * @param string $messageType Original spiel_text-Aktion-Name
	 * @param SimulationPlayer|null $focus
	 * @param array $playerNames gleiche Reihenfolge wie Observer
	 * @return string|null fertiger Text mit {sp1} ersetzt oder null
	 */
	public static function maybeCustomText($messageType, $focus, array $playerNames) {
		// Disabled by project decision: keep liveticker strictly template-based.
		return null;
		if (!PlayerPlayingStyleService::isEnabled()) {
			return null;
		}
		$chance = (int) getConfig('playstyle_ticker_chance_pct');
		if ($chance < 1) {
			$chance = 30;
		}
		if (mt_rand(1, 100) > $chance) {
			return null;
		}
		if (!($focus instanceof SimulationPlayer) || !is_array($focus->playstyleIds) || !count($focus->playstyleIds)) {
			return null;
		}
		$ctx = self::messageTypeToContext($messageType);
		if (!strlen($ctx)) {
			$ctx = self::inferContextForVariant($messageType);
		}
		if (!strlen($ctx)) {
			return null;
		}
		$weights = array();
		foreach ($focus->playstyleIds as $sid) {
			$w = PlayerPlayingStyleService::tickerRelevanceScore($sid, $ctx);
			if ($w > 0) {
				$weights[$sid] = $w;
			}
		}
		if (!count($weights)) {
			$sid = $focus->playstyleIds[array_rand($focus->playstyleIds)];
			$weights[$sid] = 1;
		}
		$sum = array_sum($weights);
		$r = mt_rand(1, max(1, $sum));
		$cum = 0;
		$pick = $focus->playstyleIds[0];
		foreach ($weights as $sid => $w) {
			$cum += $w;
			if ($r <= $cum) {
				$pick = $sid;
				break;
			}
		}
		$tpl = null;
		if (isset(self::$SPECIFIC[$pick][$ctx]) && count(self::$SPECIFIC[$pick][$ctx])) {
			$arr = self::$SPECIFIC[$pick][$ctx];
			$tpl = $arr[array_rand($arr)];
		} elseif (isset(self::$GENERIC[$ctx]) && count(self::$GENERIC[$ctx])) {
			$tpl = self::$GENERIC[$ctx][array_rand(self::$GENERIC[$ctx])];
			$tpl = str_replace('{style}', PlayerPlaystyleCatalog::getLabel($pick), $tpl);
		}
		if ($tpl === null || !strlen($tpl)) {
			return null;
		}
		for ($i = 0; $i < count($playerNames); $i++) {
			$tpl = str_replace('{sp' . ($i + 1) . '}', $playerNames[$i], $tpl);
		}
		return $tpl;
	}

	public static function looksLikePlaystyleTickerText($text) {
		$t = trim((string) $text);
		if ($t === '') {
			return false;
		}
		$patterns = array(
			'reicht heute nicht',
			'verliert den Ball im Aufbau',
			'ziert sich der',
			'mit der Ecke -',
			'mit der Ecke –'
		);
		$lt = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
		foreach ($patterns as $p) {
			$lp = function_exists('mb_strtolower') ? mb_strtolower($p, 'UTF-8') : strtolower($p);
			if (strpos($lt, $lp) !== false) {
				return true;
			}
		}
		return false;
	}
}

?>
