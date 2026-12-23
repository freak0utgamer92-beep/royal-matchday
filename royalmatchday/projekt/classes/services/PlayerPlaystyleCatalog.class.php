<?php
/******************************************************
 * Katalog Spielerstile je Hauptposition (DB-Codes).
 * Tags steuern Simulation + Liveticker-Kontexte.
 ******************************************************/

class PlayerPlaystyleCatalog {

	/** @var array<string,array<string,array{0:string,1:array}>> position => styleId => [label, tags] */
	private static $DATA = array(
		'T' => array(
			'tw_mitspielend' => array('Mitspielender Torwart', array('pass', 'buildup', 'sweep_attempt', 'progressive_distribution')),
			'tw_linien' => array('Linien-Keeper', array('line', 'reflex', 'position_hold')),
			'tw_elfer_killer' => array('Elfer-Killer', array('penalty_save', 'reflex', 'line')),
			'tw_flankenfaenger' => array('Flankenfänger', array('aerial', 'claim_cross', 'cross_claim')),
			'tw_reflexmonster' => array('Reflexmonster', array('reflex', 'close_range', 'reaction')),
			'tw_libero' => array('Libero-Torwart', array('sweep_attempt', 'buildup', 'pass', 'risk_sweep')),
			'tw_strafraumchef' => array('Strafraum-Kommandant', array('aerial', 'command', 'cross_claim')),
			'tw_risiko' => array('Risiko-Keeper', array('pass', 'buildup', 'risk_keeper', 'progressive_distribution')),
			'tw_einsgegen1' => array('1-gegen-1-Spezialist', array('one_on_one', 'sweep_attempt', 'angle_close')),
		),
		'IV' => array(
			'iv_abraeumer' => array('Abräumer', array('destroy', 'clear', 'intercept')),
			'iv_aufbau' => array('Aufbau-Verteidiger', array('pass', 'buildup', 'distribute')),
			'iv_kopfball' => array('Kopfball-Ungeheuer', array('aerial', 'header_forward', 'cross_clearance')),
			'iv_taktgeber' => array('Taktgeber Abwehr', array('organisation', 'buildup', 'distribute')),
			'iv_aggro_zweikampf' => array('Aggressiver Zweikämpfer', array('tackle', 'duel_seek', 'press', 'foul_risk')),
			'iv_antizip' => array('Antizipationsmeister', array('intercept', 'space_control', 'balance')),
			'iv_block' => array('Blockspieler', array('block_attempt', 'line_clearance', 'destroy')),
			'iv_sicher' => array('Sicherheitsverteidiger', array('safe_pass', 'clear', 'position_hold')),
			'iv_manndecker' => array('Manndecker', array('marking', 'duel_seek', 'position_hold')),
		),
		'LV' => array(
			'av_flankengeber' => array('Flankengeber', array('wing', 'cross', 'pass')),
			'av_def_anker' => array('Defensivanker', array('tackle', 'line', 'intercept')),
			'av_konterlaeufer' => array('Konterläufer', array('speed', 'counter', 'dribble')),
			'av_pressing' => array('Pressing-Spieler', array('press', 'tackle', 'intercept')),
			'av_laufwunder' => array('Laufwunder', array('stamina', 'wing', 'box2box')),
			'av_invers' => array('Inverser Außenverteidiger', array('invert', 'buildup', 'pass')),
			'av_overlap' => array('Überlappungsspieler', array('wing', 'cross', 'deep_run')),
			'av_wingback' => array('Flügelverteidiger', array('wing', 'box2box', 'speed')),
			'av_def_zerstoerer' => array('Defensiv-Zerstörer außen', array('tackle', 'destroy', 'press')),
			'av_cutback' => array('Cutback-/Grundlinienspieler', array('wing', 'byline', 'cutback', 'attempt_cross')),
		),
		'RV' => array(
			'av_flankengeber' => array('Flankengeber', array('wing', 'cross', 'pass')),
			'av_def_anker' => array('Defensivanker', array('tackle', 'line', 'intercept')),
			'av_konterlaeufer' => array('Konterläufer', array('speed', 'counter', 'dribble')),
			'av_pressing' => array('Pressing-Spieler', array('press', 'tackle', 'intercept')),
			'av_laufwunder' => array('Laufwunder', array('stamina', 'wing', 'box2box')),
			'av_invers' => array('Inverser Außenverteidiger', array('invert', 'buildup', 'pass')),
			'av_overlap' => array('Überlappungsspieler', array('wing', 'cross', 'deep_run')),
			'av_wingback' => array('Flügelverteidiger', array('wing', 'box2box', 'speed')),
			'av_def_zerstoerer' => array('Defensiv-Zerstörer außen', array('tackle', 'destroy', 'press')),
			'av_cutback' => array('Cutback-/Grundlinienspieler', array('wing', 'byline', 'cutback', 'attempt_cross')),
		),
		'DM' => array(
			'dm_zerstoerer' => array('Zerstörer', array('destroy', 'tackle', 'intercept')),
			'dm_passmaschine' => array('Passmaschine', array('pass', 'distribute', 'buildup')),
			'dm_sechser_spielmacher' => array('Sechser mit Spielmacherqualitäten', array('creative', 'pass', 'buildup')),
			'dm_anker' => array('Anker-Spieler', array('balance', 'intercept', 'tackle')),
			'dm_balljaeger' => array('Balljäger', array('press', 'intercept', 'tackle')),
			'dm_raumkontrolleur' => array('Raumkontrolleur', array('intercept', 'destroy', 'balance')),
			'dm_umschalt' => array('Umschaltspieler', array('counter', 'pass', 'through_ball')),
			'dm_tief_spielverteiler' => array('Tiefer Spielverteiler', array('distribute', 'buildup', 'long_ball')),
		),
		'ZM' => array(
			'zm_b2b' => array('Box-to-Box-Spieler', array('box2box', 'stamina', 'shoot')),
			'zm_balancierer' => array('Balancierer', array('balance', 'pass', 'intercept')),
			'zm_taktgeber' => array('Taktgeber Zentrum', array('creative', 'pass', 'distribute')),
			'zm_pressing_stratege' => array('Pressing-Strategist', array('press', 'intercept', 'tackle')),
			'zm_techniker' => array('Techniker', array('dribble', 'pass', 'creative')),
			'zm_rhythmus' => array('Rhythmusgeber', array('balance', 'pass', 'buildup')),
			'zm_lueckenfinder' => array('Lückenfinder', array('deep_run', 'through_ball', 'creative')),
			'zm_zweikampf' => array('Zweikampfspieler', array('tackle', 'press', 'physis')),
			'zm_kombi' => array('Kombinationsspieler', array('combo', 'pass', 'dribble')),
		),
		'OM' => array(
			'om_kreativ' => array('Kreativer Spielmacher', array('creative', 'through_ball', 'pass')),
			'om_torgefahr' => array('Torgefährlicher Zehner', array('shoot', 'dribble', 'combo')),
			'om_raumdeuter' => array('Raumdeuter', array('deep_run', 'shoot', 'creative')),
			'om_dribbel' => array('Dribbelkünstler', array('dribble', 'combo', 'creative')),
			'om_standard' => array('Standardspezialist', array('standard', 'fk', 'shoot')),
			'om_freigeist' => array('Freigeist', array('creative', 'invert', 'deep_run')),
			'om_steckpass' => array('Steckpass-Spezialist', array('through_ball', 'creative', 'pass')),
			'om_distanz' => array('Distanzschütze', array('long_shot', 'shoot', 'power')),
		),
		'LM' => array(
			'lm_klassisch' => array('Klassischer Flügelspieler', array('wing', 'cross', 'pass')),
			'lm_invers' => array('Inverser Außenspieler', array('invert', 'shoot', 'dribble')),
			'lm_lauf_arbeiter' => array('Laufstarker Arbeiter', array('stamina', 'press', 'wing')),
			'lm_kreativ_aussen' => array('Kreativspieler über außen', array('creative', 'pass', 'cross')),
			'lm_def_fluegel' => array('Defensivstarker Flügel', array('tackle', 'wing', 'intercept')),
			'lm_halbraum' => array('Halbraum-Spieler', array('invert', 'deep_run', 'combo')),
			'lm_tempodribbler' => array('Tempodribbler', array('speed', 'dribble', 'wing')),
			'lm_pressing' => array('Pressing-Flügel', array('press', 'tackle', 'wing')),
			'lm_flankenvariabel' => array('Flankenvariabler', array('cross', 'cross_variety', 'creative')),
			'wm_cutback' => array('Cutback-/Grundlinienspieler', array('wing', 'byline', 'cutback', 'attempt_cross')),
		),
		'RM' => array(
			'rm_klassisch_flank' => array('Klassischer Flankengeber', array('wing', 'cross', 'pass')),
			'rm_invers' => array('Inverser Flügelstürmer', array('invert', 'shoot', 'dribble')),
			'rm_umschalt' => array('Umschaltspieler', array('counter', 'speed', 'wing')),
			'rm_zweikampf' => array('Zweikampfstarker Außenspieler', array('tackle', 'press', 'wing')),
			'rm_kombi' => array('Kombinationsspieler', array('combo', 'pass', 'dribble')),
			'rm_dynamisch' => array('Dynamischer Außen', array('box2box', 'speed', 'wing')),
			'rm_regisseur' => array('Flügelregisseur', array('creative', 'cross', 'distribute')),
			'rm_konterbeschl' => array('Konterbeschleuniger', array('counter', 'speed', 'deep_run')),
			'rm_raumhalter' => array('Raumhalter außen', array('wing', 'balance', 'press')),
			'wm_cutback' => array('Cutback-/Grundlinienspieler', array('wing', 'byline', 'cutback', 'attempt_cross')),
		),
		'LS' => array(
			'ls_invers' => array('Inverser Flügelstürmer', array('invert', 'shoot', 'dribble')),
			'ls_sprint' => array('Sprintwunder', array('speed', 'counter', 'dribble')),
			'ls_dribbler' => array('Dribbler', array('dribble', 'creative', 'carry')),
			'ls_vorlage' => array('Vorlagengeber', array('cross', 'pass', 'creative')),
			'ls_knipser' => array('Knipser von außen', array('shoot', 'combo', 'invert')),
			'ls_tiefenlaeufer' => array('Tiefenläufer außen', array('deep_run', 'speed', 'counter')),
			'ls_einsgegen1' => array('Eins-gegen-eins-Spezialist', array('take_on', 'acceleration', 'dribble')),
			'ls_abschlussfluegel' => array('Abschluss-Flügel', array('shoot', 'invert', 'deep_run')),
			'ls_kombi' => array('Kombinationsflügel', array('combo', 'pass', 'wing')),
			'wf_cutback' => array('Cutback-/Grundlinienspieler', array('wing', 'byline', 'cutback', 'attempt_cross')),
		),
		'RS' => array(
			'rs_speedster' => array('Speedster', array('speed', 'counter', 'dribble')),
			'rs_schlenzer' => array('Schlenzer-Künstler', array('shoot', 'curled', 'long_shot')),
			'rs_konter' => array('Konterspieler', array('counter', 'deep_run', 'finishing')),
			'rs_taktik' => array('Taktischer Flügel', array('balance', 'pass', 'creative')),
			'rs_flankenlaeufer' => array('Flankenläufer', array('wing', 'cross', 'stamina')),
			'rs_schnittstellen' => array('Schnittstellenläufer', array('deep_run', 'invert', 'speed')),
			'rs_tempo_konter' => array('Tempo-Konterspieler', array('counter', 'speed', 'carry')),
			'rs_praezisionsflanker' => array('Präzisionsflanker', array('cross', 'creative', 'placement')),
			'rs_pressing_fluegel' => array('Pressing-Flügelstürmer', array('press', 'tackle', 'wing')),
			'wf_cutback' => array('Cutback-/Grundlinienspieler', array('wing', 'byline', 'cutback', 'attempt_cross')),
		),
		'MS' => array(
			'ms_knipser' => array('Knipser', array('finishing', 'close_range', 'positioning')),
			'ms_wand' => array('Wandspieler', array('wall', 'pass', 'combo')),
			'ms_kopf' => array('Kopfballstarker Stürmer', array('header_forward', 'aerial', 'shoot')),
			'ms_tiefe' => array('Tiefe Läufer', array('deep_run', 'speed', 'shoot')),
			'ms_pressing' => array('Pressing-Stürmer', array('press', 'tackle', 'intercept')),
			'ms_technik' => array('Technischer Stürmer', array('dribble', 'combo', 'creative')),
			'ms_strafraumraeuber' => array('Strafraumräuber', array('close_range', 'shoot', 'combo')),
			'ms_kombi' => array('Kombinationsstürmer', array('combo', 'pass', 'creative')),
			'ms_distanz' => array('Distanzstürmer', array('long_shot', 'shoot', 'power')),
			'ms_falsche9' => array('Falsche Neun', array('invert', 'creative', 'distribute')),
			'ms_chaos' => array('Chaos-Stürmer', array('dribble', 'shoot', 'press')),
			'ms_ziel' => array('Zielspieler', array('wall', 'header_forward', 'aerial')),
		),
	);

	public static function getDataForPosition($main) {
		$m = class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::normalizeMainPosition($main)
			: (string) $main;
		if (isset(self::$DATA[$m])) {
			// Links und rechts beschreiben nur die Einsatzseite. Beide Seiten
			// erhalten deshalb denselben Typenkatalog und können keine künstliche
			// statistische Bevorzugung mehr erzeugen.
			if ($m === 'LM' || $m === 'RM') {
				return array_merge(self::$DATA['LM'], self::$DATA['RM']);
			}
			if ($m === 'LS' || $m === 'RS') {
				return array_merge(self::$DATA['LS'], self::$DATA['RS']);
			}
			return self::$DATA[$m];
		}
		return self::$DATA['ZM'];
	}

	public static function getAllowedIds($main) {
		return array_keys(self::getDataForPosition($main));
	}

	public static function getLabel($styleId) {
		foreach (self::$DATA as $styles) {
			if (isset($styles[$styleId])) {
				return $styles[$styleId][0];
			}
		}
		return $styleId;
	}

	public static function getTags($styleId) {
		foreach (self::$DATA as $styles) {
			if (isset($styles[$styleId])) {
				return $styles[$styleId][1];
			}
		}
		return array();
	}

	public static function isValidForPosition($styleId, $main) {
		$allowed = self::getAllowedIds($main);
		return in_array($styleId, $allowed, true);
	}
}

?>
