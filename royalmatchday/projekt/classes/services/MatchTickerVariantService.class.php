<?php
/******************************************************
 * Gewichtete Liveticker-Aktionen (spiel_text.aktion).
 * Nur Typen mit mindestens einem DB-Eintrag werden vom Observer genutzt.
 * Admin kann beliebige weitere Schlüssel anlegen (bis 191 Zeichen in spiel_text.aktion).
 ******************************************************/

class MatchTickerVariantService {
	private static $_ensuredTexts = false;

	private static function _actionFallbackMap() {
		return array(
			'Ecke' => array('Ecke_kein_Tor'),
			'Elfmeter_Aluminium' => array('Elfmeter_verschossen'),
			'Elfmeter_TW_haelt' => array('Elfmeter_verschossen'),
			'Elfmeter_daneben' => array('Elfmeter_verschossen'),
			'Freistoss_Tor_per_Direkt' => array('Freistoss_treffer'),
			'Freistoss_Tor_Mauer_um' => array('Freistoss_treffer'),
			'Freistoss_daneben_neben_Tor' => array('Freistoss_daneben'),
			'Freistoss_daneben_ueber_Tor' => array('Freistoss_daneben'),
			'Freistoss_daneben_Aluminium' => array('Freistoss_daneben'),
			'Karte_gelb_Abstand' => array('Karte_gelb_Taktikfoul', 'Karte_gelb'),
			'Karte_rot_schwere_Taetlichkeit' => array('Karte_rot_Taetlichkeit', 'Karte_rot'),
			'Pass_daneben_Dribbling' => array('Pass_daneben_Kombination', 'Pass_daneben'),
			'Pass_daneben_Langball' => array('Pass_daneben_Kombination', 'Pass_daneben'),
			'pressing_interception' => array('Angriff_Ballgewinn_Eingeleitet', 'Zweikampf_gewonnen'),
			'Verletzung_hart' => array('Verletzung'),
			'Torschuss_kein_Tor_Aluminium' => array('Torschuss_auf_Tor'),
			'Torschuss_kein_Tor_TW_haelt' => array('Torschuss_auf_Tor'),
			'Torschuss_auf_Tor_VAR_kein_Tor' => array('Torschuss_auf_Tor'),
			'Torschuss_daneben_Abpraller' => array('Torschuss_daneben_nach_Abpraller', 'Torschuss_daneben'),
			'Torschuss_daneben_nach_TW_Abwehr_Fehler' => array('Torschuss_daneben_nach_Fehler_TW_Abwehr', 'Torschuss_auf_Tor'),
			'Torschuss_daneben_neben_Tor' => array('Torschuss_daneben'),
			'Torschuss_daneben_NoLook' => array('Torschuss_daneben_Spezialabschluss', 'Torschuss_daneben'),
			'Torschuss_daneben_Aussenriss' => array('Torschuss_daneben_Spezialabschluss', 'Torschuss_daneben'),
			'Tor_Kopfball' => array('Tor'),
			'Tor_FK_nach_Vorteil' => array('Freistoss_Tor_nach_Vorteil', 'Tor_nach_Vorteil', 'Tor'),
			'Tor_Elfmeter_nach_Vorteil' => array('Elfmeter_erfolg_nach_Vorteil', 'Tor_nach_Vorteil', 'Tor'),
			'Tor_nach_VAR_Elfmeter' => array('Elfmeter_erfolg_VAR', 'Tor_VAR', 'Tor'),
			'Tor_Elfmeter_VAR_Hand' => array('Elfmeter_erfolg_VAR_Hand', 'Tor_VAR', 'Tor'),
			'Tor_VAR_kein_Abseits' => array('Tor_VAR', 'Tor'),
			'Tor_VAR_kein_Foul' => array('Tor_VAR', 'Tor'),
			'Tor_Fallrueckzieher' => array('Tor_Trick', 'Tor_Spielsituation', 'Tor'),
			'Tor_Hackentrick' => array('Tor_Trick', 'Tor_Spielsituation', 'Tor'),
			'Tor_Koerperteil' => array('Tor_Spielsituation', 'Tor'),
			'Tor_Seitfallzieher' => array('Tor_Trick', 'Tor_Spielsituation', 'Tor'),
			'Tor_NoLook' => array('Tor_Trick', 'Tor_Spielsituation', 'Tor'),
			'Tor_Flatterball' => array('Tor_Spielsituation', 'Tor'),
			'Tor_Vollspann' => array('Tor_Spielsituation', 'Tor'),
			'Tor_Aussenriss' => array('Tor_Trick', 'Tor_Spielsituation', 'Tor'),
			'Tor_Tunnel_TW' => array('Tor_Trick', 'Tor_Spielsituation', 'Tor'),
			'Tor_Ballverlagerung' => array('Tor_Spielsituation', 'Tor'),
			'Tor_Freistoss_Idee' => array('Freistoss_treffer', 'Tor'),
			'Tor_TW_Stellungsfehler' => array('Tor_TW_Fehler', 'Tor'),
			'Tor_mit_vorlage_NoLook' => array('Tor_mit_vorlage_Trick', 'Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Flatterball' => array('Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Picke' => array('Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_angeschnitten' => array('Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Vollspann' => array('Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Aussenriss' => array('Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Tunnel_TW' => array('Tor_mit_vorlage_Trick', 'Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Cruyff_Rabona' => array('Tor_mit_vorlage_Trick', 'Tor_mit_vorlage_Spezialabschluss', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_VAR_kein_Abseits' => array('Tor_mit_vorlage_VAR', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_VAR_kein_Foul' => array('Tor_mit_vorlage_VAR', 'Tor_mit_vorlage'),
			'Tor_mit_vorlage_Torlinientechnik' => array('Tor_mit_vorlage'),
			'Tor_mit_vorlage_Indirekter_FK' => array('Tor nach Vorlage Freistoß', 'Tor_mit_vorlage'),
		);
	}

	public static function fallbackActionTypes($action) {
		$action = trim((string) $action);
		$map = self::_actionFallbackMap();
		$fallbacks = isset($map[$action]) ? $map[$action] : array();
		if (strpos($action, 'Tor_mit_vorlage_') === 0) {
			$fallbacks[] = 'Tor_mit_vorlage';
			$fallbacks[] = 'Tor';
		} else if (strpos($action, 'Tor_') === 0) {
			$fallbacks[] = 'Tor';
		}
		$out = array();
		$seen = array($action => true);
		foreach ($fallbacks as $fallback) {
			$fallback = trim((string) $fallback);
			if ($fallback === '' || isset($seen[$fallback])) {
				continue;
			}
			$seen[$fallback] = true;
			$out[] = $fallback;
		}
		return $out;
	}

	private static function _boostWeight(array $weights, $key, $delta) {
		$k = (string) $key;
		$d = (int) $delta;
		// Never introduce new action codes into a context.
		// We only rebalance keys that are already part of that event type.
		if (!isset($weights[$k])) {
			return $weights;
		}
		$base = max(1, (int) $weights[$k]);
		$newVal = $base + $d;
		// Keep tactic-bias subtle: at most ~45% above base weight.
		if ($d > 0) {
			$cap = max($base + 1, (int) round($base * 1.45));
			$newVal = min($newVal, $cap);
		}
		$weights[$k] = max(1, (int) $newVal);
		return $weights;
	}

	private static function _applyTeamTacticBias(array $weights, $team, $context) {
		if (!($team instanceof SimulationTeam)) {
			return $weights;
		}
		// Tactical flavor should be visible, but not dominate every single message.
		// In most events we keep the original pool untouched to preserve variety/custom texts.
		if (class_exists('SimulationHelper')) {
			if (SimulationHelper::getMagicNumber(1, 100) > 38) {
				return $weights;
			}
		}

		$att = (string) $team->tacticAtt;
		$mid = (string) $team->tacticMid;
		$def = (string) $team->tacticDef;
		$avgPress = ((int) $team->pressDef + (int) $team->pressMid + (int) $team->pressAtt) / 3.0;
		$ctx = (string) $context;

		if ($att === 'counter') {
			$weights = self::_boostWeight($weights, 'Tor_Konter', 4);
			$weights = self::_boostWeight($weights, 'Tor_mit_vorlage_Konter', 4);
			$weights = self::_boostWeight($weights, 'Torschuss_geblockt_Konter', 3);
			$weights = self::_boostWeight($weights, 'Pass_daneben_Langball', 2);
		}

		if ($att === 'wings' || $mid === 'wing_play' || $mid === 'wide_play') {
			$weights = self::_boostWeight($weights, 'Tor_mit_vorlage_Flanke', 3);
			$weights = self::_boostWeight($weights, 'Ecke', 3);
			$weights = self::_boostWeight($weights, 'Ecke_kein_Tor', 2);
			$weights = self::_boostWeight($weights, 'Seitenwechsel', 3);
		}

		if ($att === 'long_shots') {
			$weights = self::_boostWeight($weights, 'Tor_Distanz_unhaltbar', 3);
			$weights = self::_boostWeight($weights, 'Tor_Distanz_haltbar', 3);
			$weights = self::_boostWeight($weights, 'Torschuss_daneben_Aluminium', 3);
			$weights = self::_boostWeight($weights, 'Torschuss_kein_Tor_Aluminium', 3);
			$weights = self::_boostWeight($weights, 'Torschuss_auf_Tor', 2);
		}

		if ($att === 'center' || $mid === 'center_play' || $mid === 'overload') {
			$weights = self::_boostWeight($weights, 'Tor', 3);
			$weights = self::_boostWeight($weights, 'Tor_mit_vorlage', 3);
			$weights = self::_boostWeight($weights, 'Duell_vor_Abschluss_gewonnen', 2);
			$weights = self::_boostWeight($weights, 'Duell_vor_Abschluss_verloren', 2);
		}

		if ($mid === 'short_passing') {
			$weights = self::_boostWeight($weights, 'Tor_mit_vorlage', 3);
			$weights = self::_boostWeight($weights, 'Pass_daneben_Kombination', 3);
			$weights = self::_boostWeight($weights, 'Pass_daneben', 1);
		}

		if ($mid === 'long_balls') {
			$weights = self::_boostWeight($weights, 'Pass_daneben_Langball', 4);
			$weights = self::_boostWeight($weights, 'Tor_Ballverlagerung', 2);
			$weights = self::_boostWeight($weights, 'Seitenwechsel', 2);
		}

		if ($avgPress >= 1.6) {
			$weights = self::_boostWeight($weights, 'Zweikampf_gewonnen', 3);
			$weights = self::_boostWeight($weights, 'Zweikampf_verloren', 3);
			$weights = self::_boostWeight($weights, 'Karte_gelb_Taktikfoul', 1);
			$weights = self::_boostWeight($weights, 'Torschuss_kein_Tor_Block', 2);
		}

		if ($def === 'deep_line') {
			$weights = self::_boostWeight($weights, 'Torschuss_kein_Tor_Block', 2);
			$weights = self::_boostWeight($weights, 'Tor_Konter', 2);
		} else if ($def === 'high_line' || $def === 'offside_trap') {
			$weights = self::_boostWeight($weights, 'Tor_mit_vorlage_Konter', 2);
			$weights = self::_boostWeight($weights, 'Karte_gelb', 1);
		}

		// Keep the base/fallback code visible often enough even with tactic bias.
		if ($ctx === 'goal_assist') {
			$weights = self::_boostWeight($weights, 'Tor_mit_vorlage', 1);
		} else if ($ctx === 'goal_plain') {
			$weights = self::_boostWeight($weights, 'Tor', 1);
		}

		return $weights;
	}

	public static function ensureCoreCustomActionTexts(DbConnection $db) {
		if (self::$_ensuredTexts) {
			return;
		}
		self::$_ensuredTexts = true;
		if (class_exists('LivetickerBundledTextSeeder')) {
			LivetickerBundledTextSeeder::ensureBundledTexts($db);
			return;
		}
		$rows = array(
			'Seitenwechsel' => 'Seitenwechsel von {sp1}, das Spiel wird nun über die andere Seite aufgebaut.',
			'Duell_vor_Abschluss_gewonnen' => '{sp1} setzt sich im direkten Duell gegen {sp2} durch und kommt zum Abschluss.',
			'Duell_vor_Abschluss_verloren' => '{sp1} verliert das direkte Duell gegen {sp2}, die Chance ist dahin.',
			'Torschuss_geblockt_Konter' => 'Schuss von {sp1} geblockt, sofortige Umschaltbewegung von {ma2}!',
			'Tor_mit_vorlage_Koerperteil' => 'Tor für {sp1}! {sp2} bringt den Ball rein, {sp1} drückt mit dem Körper über die Linie – die Vorarbeit zählt.',
			'Torwart bei Standard vorne' => 'Der Torwart {sp1} ist bei der Standardsituation mit nach vorne gerückt.',
			'Torwarttor bei Standard vorne' => 'Torwarttor! {sp1} trifft nach aufgerückter Standardsituation.',
			'Gegentor bei Torwartstandard vorne' => 'Leeres Tor und Gegentreffer nach aufgerücktem Torwart.',
			'Tor nach Vorlage Freistoß' => 'Tor nach Vorlage Freistoß: {sp1} trifft nach Vorarbeit von {sp2}.',
			'Spätes Entscheidungstor' => 'Spätes Tor in der Schlussphase — das kann spielentscheidend sein.',
			'Schlusspfiff nach Entscheidungstor' => 'Direkt danach ertönt der Schlusspfiff.',
		);
		foreach ($rows as $aktion => $nachricht) {
			$check = $db->querySelect('id', 'spiel_text', "aktion = '%s'", $aktion, 1);
			$hit = $check->fetch_array();
			$check->free();
			if ($hit) {
				continue;
			}
			$db->queryInsert(array(
				'aktion' => $aktion,
				'nachricht' => $nachricht,
				'competition_type' => 'all',
				'competition_phase' => 'all',
			), 'spiel_text');
		}
	}

	/**
	 * @param SimulationMatch $match
	 * @param bool $withAssist
	 * @return array<string,int> aktion => Gewicht
	 */
	public static function weightsForGoal(SimulationMatch $match, $withAssist, $team = null) {
		// A normal goal may only use neutral prose. Special categories are
		// selected later from an explicit simulated event/finish context.
		$w = $withAssist ? array('Tor_mit_vorlage' => 100) : array('Tor' => 100);
		$ctx = $withAssist ? 'goal_assist' : 'goal_plain';
		return self::_applyTeamTacticBias($w, $team, $ctx);
	}

	public static function weightsForGoalFlavor($flavor, $withAssist) {
		$flavor = (string) $flavor;
		$map = array(
			'counter' => $withAssist ? 'Tor_mit_vorlage_Konter' : 'Tor_Konter',
			'zone_switch' => $withAssist ? 'Tor_mit_vorlage_Ballverlagerung' : 'Tor_Ballverlagerung',
			'defensive_pass_error' => 'Tor_Fehlpass_Abwehr',
			'keeper_error' => 'Tor_TW_Fehler',
			'keeper_positioning' => 'Tor_TW_Stellungsfehler',
			'rebound' => 'Tor_Abpraller',
			'own_goal' => 'Tor_Eigentor',
			'own_half' => 'Tor_eigene_Haelfte',
			'advantage' => 'Tor_nach_Vorteil',
			'goal_line_technology' => $withAssist ? 'Tor_mit_vorlage_Torlinientechnik' : 'Tor_Torlinientechnik',
			'distance_haltable' => 'Tor_Distanz_haltbar',
			'trick' => $withAssist ? 'Tor_mit_vorlage_Trick' : 'Tor_Trick',
			'game_situation' => $withAssist ? 'Tor_mit_vorlage_Spielsituation' : 'Tor_Spielsituation',
			'one_vs_one' => 'Tor_1gegen1',
		);
		return isset($map[$flavor]) ? array($map[$flavor] => 100) : array();
	}

	/**
	 * VAR categories are only eligible after a real goal review.
	 *
	 * @return array<string,int>
	 */
	public static function weightsForConfirmedGoalVar($withAssist, $reason = '') {
		$reason = (string) $reason;
		if ($withAssist) {
			if ($reason === 'offside') {
				return array('Tor_mit_vorlage_VAR_kein_Abseits' => 100);
			}
			if ($reason === 'foul') {
				return array('Tor_mit_vorlage_VAR_kein_Foul' => 100);
			}
			return array('Tor_mit_vorlage_VAR' => 100);
		}
		if ($reason === 'offside') {
			return array('Tor_VAR_kein_Abseits' => 100);
		}
		if ($reason === 'foul') {
			return array('Tor_VAR_kein_Foul' => 100);
		}
		return array('Tor_VAR' => 100);
	}

	/**
	 * Diese Kategorie darf nur nach einer echten Prüfung einer unklaren
	 * Tor-/Regelsituation erscheinen, nie im normalen Schusspool.
	 *
	 * @return array<string,int>
	 */
	public static function weightsForNoGoalVar() {
		return array('Torschuss_auf_Tor_VAR_kein_Tor' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForShootMiss(SimulationMatch $match, $isOnTargetBranch, $team = null) {
		if ($isOnTargetBranch) {
			$w = array('Torschuss_auf_Tor' => 100);
			return self::_applyTeamTacticBias($w, $team, 'shoot_on_target');
		}
		$w = array('Torschuss_daneben' => 100);
		return self::_applyTeamTacticBias($w, $team, 'shoot_off_target');
	}

	public static function weightsForShootOutcome($outcome) {
		$map = array(
			'saved' => 'Torschuss_kein_Tor_TW_haelt',
			'post_on_target' => 'Torschuss_kein_Tor_Aluminium',
			'post_off_target' => 'Torschuss_daneben_Aluminium',
			'goal_line_clearance' => 'Torschuss_auf_Tor_Linie_geklaert',
			'goal_line_technology_no_goal' => 'Torschuss_kein_Tor_Torlinientechnik',
			'var_disallowed_goal' => 'Torschuss_auf_Tor_VAR_kein_Tor',
			'wide' => 'Torschuss_daneben_neben_Tor',
		);
		$outcome = (string) $outcome;
		return isset($map[$outcome]) ? array($map[$outcome] => 100) : array();
	}

	public static function weightsForShootContext(array $flags) {
		$outcome = (string) ($flags['shot_outcome'] ?? '');
		if (!in_array($outcome, array('wide', 'over'), true)) {
			return array();
		}
		if ((string) ($flags['rebound_origin'] ?? '') !== '') {
			return array('Torschuss_daneben_Abpraller' => 100);
		}
		if (!empty($flags['zone_switch'])) {
			return array('Torschuss_daneben_nach_Ballverlagerung' => 100);
		}
		if (!empty($flags['after_trick'])) {
			return array('Torschuss_daneben_nach_Trick' => 100);
		}
		if ((int) ($flags['combination_passes'] ?? 0) >= 3) {
			return array('Torschuss_daneben_Kombinationsfussball' => 100);
		}
		$map = array(
			'no_look' => 'Torschuss_daneben_NoLook',
			'outside_foot' => 'Torschuss_daneben_Aussenriss',
			'trick' => 'Torschuss_daneben_Trick',
			'bicycle_kick' => 'Torschuss_daneben_Spezialabschluss',
			'side_volley' => 'Torschuss_daneben_Spezialabschluss',
			'backheel' => 'Torschuss_daneben_Spezialabschluss',
			'knuckleball' => 'Torschuss_daneben_Spezialabschluss',
			'body_finish' => 'Torschuss_daneben_Spezialabschluss',
			'toe_poke' => 'Torschuss_daneben_Spezialabschluss',
			'rabona' => 'Torschuss_daneben_Spezialabschluss',
			'special_finish' => 'Torschuss_daneben_Spezialabschluss',
		);
		$finish = (string) ($flags['finish_type'] ?? '');
		return isset($map[$finish]) ? array($map[$finish] => 100) : array();
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForPassFail(SimulationMatch $match, $team = null) {
		$flavor = (string) ($match->tickerPassFlavor ?? '');
		if (!empty($match->tickerPassLongBall) || $flavor === 'long_ball') {
			$w = array('Pass_daneben_Langball' => 100);
		} elseif ($flavor === 'combination') {
			$w = array('Pass_daneben_Kombination' => 100);
		} elseif ($flavor === 'dribbling') {
			$w = array('Pass_daneben_Dribbling' => 100);
		} elseif ($flavor === 'trick') {
			$w = array('Pass_daneben_Trick' => 100);
		} else {
			$w = array('Pass_daneben' => 100);
		}
		return self::_applyTeamTacticBias($w, $team, 'pass_fail');
	}

	public static function weightsForZoneSwitch($team = null) {
		$w = array(
			'Seitenwechsel' => 20,
		);
		return self::_applyTeamTacticBias($w, $team, 'zone_switch');
	}

	public static function weightsForPreShotDuel($won, $team = null) {
		if ($won) {
			$w = array(
				'Duell_vor_Abschluss_gewonnen' => 22,
			);
			return self::_applyTeamTacticBias($w, $team, 'duel_won');
		}
		$w = array(
			'Duell_vor_Abschluss_verloren' => 22,
		);
		return self::_applyTeamTacticBias($w, $team, 'duel_lost');
	}

	public static function weightsForPressingInterception($team = null) {
		$w = array(
			'pressing_interception' => 18,
			'Zweikampf_gewonnen' => 6,
		);
		return self::_applyTeamTacticBias($w, $team, 'pressing_interception');
	}

	public static function weightsForBlockedShotCounter() {
		return array(
			'Torschuss_geblockt_Konter' => 20,
		);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForFreeKickGoal($outcome = 'direct') {
		return array($outcome === 'wall_bypass' ? 'Freistoss_Tor_Mauer_um' : 'Freistoss_Tor_per_Direkt' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForFreeKickMiss($outcome = '') {
		$map = array(
			'wall' => 'Freistoss_daneben_Mauer',
			'saved' => 'Freistoss_daneben_TW_haelt',
			'wide' => 'Freistoss_daneben_neben_Tor',
			'over' => 'Freistoss_daneben_ueber_Tor',
			'post' => 'Freistoss_daneben_Aluminium',
			'nach_vorteil' => 'Freistoss_kein_Tor_nach_Vorteil',
		);
		$outcome = (string) $outcome;
		return array(isset($map[$outcome]) ? $map[$outcome] : 'Freistoss_daneben' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForPenaltyHit() {
		return array(
			'Elfmeter_erfolg' => 100,
		);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForPenaltyMiss() {
		return array(
			'Elfmeter_verschossen' => 100,
		);
	}

	/** @return array<string,int> */
	public static function weightsForPenaltyVar($successful, $handball) {
		if ($successful) {
			return array($handball ? 'Tor_Elfmeter_VAR_Hand' : 'Tor_nach_VAR_Elfmeter' => 100);
		}
		return array($handball ? 'Elfmeter_kein_Tor_VAR_Hand' : 'Elfmeter_VAR_kein_Tor' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForCorner($team = null) {
		$w = array(
			'Ecke_kein_Tor' => 14,
		);
		return self::_applyTeamTacticBias($w, $team, 'corner');
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForYellowFirst() {
		return array('Karte_gelb' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForYellowRed() {
		return array('Karte_gelb_rot' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForRed() {
		return array('Karte_rot' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForInjury() {
		return array('Verletzung' => 100);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForTackleWin() {
		return array(
			'Zweikampf_gewonnen' => 30,
		);
	}

	/**
	 * @return array<string,int>
	 */
	public static function weightsForTackleLose() {
		return array(
			'Zweikampf_verloren' => 30,
		);
	}

	/**
	 * Nur Gewichte, deren Schlüssel eine echte VAR-Entscheidung beschreiben.
	 *
	 * @param array<string,int> $weights
	 * @return array<string,int>
	 */
	public static function filterWeightsVideoReviewKeys(array $weights) {
		$out = array();
		foreach ($weights as $k => $v) {
			if (self::isVideoAssistantReviewKey((string) $k)) {
				$out[$k] = $v;
			}
		}
		return $out;
	}

	/**
	 * @param string $key aktion-Schlüssel
	 */
	public static function isVideoAssistantReviewKey($key) {
		$k = (string) $key;
		return (bool) preg_match(
			'/^(?:VAR_(?:Elfmeter_zurueckgenommen|Handspiel_|Foul_)|Tor(?:_mit_vorlage)?_VAR(?:_|$)|Tor_nach_VAR_Elfmeter$|Tor_Elfmeter_VAR_Hand$|Torschuss_auf_Tor_VAR_kein_Tor$|Elfmeter_.*VAR|Karte_rot_VAR$)/i',
			$k
		);
	}

	/**
	 * Alle bekannten Liveticker-Aktionsschlüssel für Admin-Dropdown (Reihenfolge: häufige zuerst, dann alphabetisch).
	 *
	 * @return array<int,string>
	 */
	public static function getAllActionCodesForAdmin() {
		static $cached = null;
		if ($cached !== null) {
			return $cached;
		}
		// SimulationTeam::__construct nutzt PLAYER_POSITION_*; die stehen in ISimulationStrategy (Admin lädt die sonst oft nicht).
		if (!defined('PLAYER_POSITION_GOALY')) {
			interface_exists('ISimulationStrategy', true);
		}
		$home = new SimulationTeam(1, 50);
		$guest = new SimulationTeam(2, 50);
		$match = new SimulationMatch(1, $home, $guest, 1, null, null);
		$keySet = array();
		// Das Admin-Dropdown muss auch Textfamilien kennen, die nicht direkt
		// in einer klassischen Gewichtstabelle der Match-Engine vorkommen.
		// Deshalb die Kategorien des ausgelieferten Textpakets mit aufnehmen.
		$root = dirname(dirname(__DIR__));
		foreach (array(
			$root . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'data'
				. DIRECTORY_SEPARATOR . 'liveticker_blueprint_v20_20261002.php',
		) as $textPackFile) {
			if (!is_file($textPackFile)) {
				$fallbackFile = $root . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'services'
					. DIRECTORY_SEPARATOR . basename($textPackFile);
				if (is_file($fallbackFile)) {
					$textPackFile = $fallbackFile;
				}
			}
			if (!is_file($textPackFile)) {
				continue;
			}
			$textPackRows = include $textPackFile;
			if (!is_array($textPackRows)) {
				continue;
			}
			foreach ($textPackRows as $textPackRow) {
				$textPackCode = isset($textPackRow['aktion'])
					? trim((string) $textPackRow['aktion'])
					: '';
				if ($textPackCode !== '') {
					$keySet[$textPackCode] = true;
				}
			}
		}
		$add = function (array $weights) use (&$keySet) {
			foreach (array_keys($weights) as $k) {
				$keySet[$k] = true;
			}
		};
		$add(self::weightsForGoal($match, true));
		$add(self::weightsForGoal($match, false));
		$add(self::weightsForShootMiss($match, true));
		$add(self::weightsForShootMiss($match, false));
		$add(self::weightsForPassFail($match));
		$add(self::weightsForZoneSwitch());
		$add(self::weightsForPreShotDuel(true));
		$add(self::weightsForPreShotDuel(false));
		$add(self::weightsForPressingInterception());
		$add(self::weightsForBlockedShotCounter());
		$add(self::weightsForFreeKickGoal());
		$add(self::weightsForFreeKickMiss());
		$add(self::weightsForPenaltyHit());
		$add(self::weightsForPenaltyMiss());
		$add(self::weightsForCorner());
		$add(self::weightsForYellowFirst());
		$add(self::weightsForYellowRed());
		$add(self::weightsForRed());
		$add(self::weightsForInjury());
		$add(self::weightsForTackleWin());
		$add(self::weightsForTackleLose());
		$keySet['Auswechslung'] = true;
		$keySet['Taktikaenderung'] = true;
		$keySet['Behandlungspause'] = true;
		$keySet['Freistoss_Schnell_Ausgefuehrt'] = true;
		$all = array_keys($keySet);
		sort($all, SORT_STRING);
		$cached = $all;
		return $cached;
	}
}

?>
