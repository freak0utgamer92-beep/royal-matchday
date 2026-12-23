<?php
/******************************************************
 * Positionsbasierte Spielerattribute (8 Slots pro Spieler).
 * DB-Spalten: pa_1 … pa_8 (1–99). position_main bestimmt Semantik.
 ******************************************************/

class PlayerAttributeDefinitionService {

	/** Kategorien für Ableitung Legacy-Stärken: tech, stam, phy, men, def, off, gk */
	const CAT_TECH = 'tech';
	const CAT_STAM = 'stam';
	const CAT_PHY = 'phy';
	const CAT_MEN = 'men';
	const CAT_DEF = 'def';
	const CAT_OFF = 'off';
	const CAT_GK = 'gk';

	/**
	 * @var array<string,array<int,array{key:string,cat:string}>>
	 */
	private static $SLOTS = array(
		'T' => array(
			array('key' => 'reflexe', 'cat' => self::CAT_GK),
			array('key' => 'stellungsspiel', 'cat' => self::CAT_GK),
			array('key' => 'eins_gegen_eins', 'cat' => self::CAT_GK),
			array('key' => 'fangtechnik', 'cat' => self::CAT_GK),
			array('key' => 'abschlaege', 'cat' => self::CAT_GK),
			array('key' => 'sprungkraft', 'cat' => self::CAT_PHY),
			array('key' => 'kommunikation', 'cat' => self::CAT_MEN),
			array('key' => 'strafraumbeherrschung', 'cat' => self::CAT_GK),
		),
		'IV' => array(
			array('key' => 'zweikampf', 'cat' => self::CAT_DEF),
			array('key' => 'stellungsspiel', 'cat' => self::CAT_DEF),
			array('key' => 'kopfballspiel', 'cat' => self::CAT_DEF),
			array('key' => 'tackling', 'cat' => self::CAT_DEF),
			array('key' => 'antizipation', 'cat' => self::CAT_MEN),
			array('key' => 'robustheit', 'cat' => self::CAT_PHY),
			array('key' => 'passspiel_kurz', 'cat' => self::CAT_TECH),
			array('key' => 'konzentration', 'cat' => self::CAT_MEN),
		),
		'LV' => array(
			array('key' => 'antritt', 'cat' => self::CAT_PHY),
			array('key' => 'ausdauer', 'cat' => self::CAT_STAM),
			array('key' => 'tackling', 'cat' => self::CAT_DEF),
			array('key' => 'flanken', 'cat' => self::CAT_OFF),
			array('key' => 'zweikampf', 'cat' => self::CAT_DEF),
			array('key' => 'schnelligkeit', 'cat' => self::CAT_PHY),
			array('key' => 'passspiel', 'cat' => self::CAT_TECH),
			array('key' => 'stellungsspiel', 'cat' => self::CAT_DEF),
		),
		'RV' => array(
			array('key' => 'antritt', 'cat' => self::CAT_PHY),
			array('key' => 'ausdauer', 'cat' => self::CAT_STAM),
			array('key' => 'tackling', 'cat' => self::CAT_DEF),
			array('key' => 'flanken', 'cat' => self::CAT_OFF),
			array('key' => 'zweikampf', 'cat' => self::CAT_DEF),
			array('key' => 'schnelligkeit', 'cat' => self::CAT_PHY),
			array('key' => 'passspiel', 'cat' => self::CAT_TECH),
			array('key' => 'stellungsspiel', 'cat' => self::CAT_DEF),
		),
		'DM' => array(
			array('key' => 'balleroberung', 'cat' => self::CAT_DEF),
			array('key' => 'stellungsspiel', 'cat' => self::CAT_DEF),
			array('key' => 'passspiel_sicher', 'cat' => self::CAT_TECH),
			array('key' => 'antizipation', 'cat' => self::CAT_MEN),
			array('key' => 'ausdauer', 'cat' => self::CAT_STAM),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
			array('key' => 'zweikampf', 'cat' => self::CAT_DEF),
			array('key' => 'spielintelligenz', 'cat' => self::CAT_MEN),
		),
		'ZM' => array(
			array('key' => 'passspiel_lang', 'cat' => self::CAT_TECH),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'stellungsspiel', 'cat' => self::CAT_DEF),
			array('key' => 'laufstaerke', 'cat' => self::CAT_STAM),
			array('key' => 'entscheidungsfreude', 'cat' => self::CAT_MEN),
			array('key' => 'defensivverhalten', 'cat' => self::CAT_DEF),
			array('key' => 'schusskraft', 'cat' => self::CAT_OFF),
		),
		'OM' => array(
			array('key' => 'kreativitaet', 'cat' => self::CAT_OFF),
			array('key' => 'steilpaesse', 'cat' => self::CAT_TECH),
			array('key' => 'dribbling', 'cat' => self::CAT_TECH),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'abschluss_distanz', 'cat' => self::CAT_OFF),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
			array('key' => 'spielintelligenz', 'cat' => self::CAT_MEN),
			array('key' => 'freistoesse', 'cat' => self::CAT_OFF),
		),
		'LM' => array(
			array('key' => 'flanken', 'cat' => self::CAT_OFF),
			array('key' => 'schnelligkeit', 'cat' => self::CAT_PHY),
			array('key' => 'dribbling', 'cat' => self::CAT_TECH),
			array('key' => 'ausdauer', 'cat' => self::CAT_STAM),
			array('key' => 'passspiel', 'cat' => self::CAT_TECH),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'rueckwaertsarbeit', 'cat' => self::CAT_DEF),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
		),
		'RM' => array(
			array('key' => 'flanken', 'cat' => self::CAT_OFF),
			array('key' => 'schnelligkeit', 'cat' => self::CAT_PHY),
			array('key' => 'dribbling', 'cat' => self::CAT_TECH),
			array('key' => 'ausdauer', 'cat' => self::CAT_STAM),
			array('key' => 'passspiel', 'cat' => self::CAT_TECH),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'rueckwaertsarbeit', 'cat' => self::CAT_DEF),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
		),
		'LS' => array(
			array('key' => 'tempo', 'cat' => self::CAT_PHY),
			array('key' => 'dribbling', 'cat' => self::CAT_TECH),
			array('key' => 'flanken_hineinziehen', 'cat' => self::CAT_OFF),
			array('key' => 'abschluss', 'cat' => self::CAT_OFF),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
			array('key' => 'spielwitz', 'cat' => self::CAT_MEN),
			array('key' => 'ballkontrolle', 'cat' => self::CAT_TECH),
		),
		'RS' => array(
			array('key' => 'tempo', 'cat' => self::CAT_PHY),
			array('key' => 'dribbling', 'cat' => self::CAT_TECH),
			array('key' => 'flanken_schuss_distanz', 'cat' => self::CAT_OFF),
			array('key' => 'abschluss', 'cat' => self::CAT_OFF),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'uebersicht', 'cat' => self::CAT_MEN),
			array('key' => 'ballkontrolle', 'cat' => self::CAT_TECH),
			array('key' => 'spielwitz', 'cat' => self::CAT_MEN),
		),
		'MS' => array(
			array('key' => 'abschluss', 'cat' => self::CAT_OFF),
			array('key' => 'kopfballspiel', 'cat' => self::CAT_OFF),
			array('key' => 'positionierung', 'cat' => self::CAT_OFF),
			array('key' => 'technik', 'cat' => self::CAT_TECH),
			array('key' => 'antritt', 'cat' => self::CAT_PHY),
			array('key' => 'ballannahme', 'cat' => self::CAT_TECH),
			array('key' => 'kaltschnaeuzigkeit', 'cat' => self::CAT_MEN),
			array('key' => 'beweglichkeit', 'cat' => self::CAT_PHY),
		),
	);

	/** Gewichtung Gesamtstärke (Summe 1.0) pro Position, 8 Werte */
	private static $WEIGHTS = array(
		'T' => array(0.16, 0.14, 0.14, 0.14, 0.10, 0.12, 0.08, 0.12),
		'IV' => array(0.14, 0.12, 0.12, 0.14, 0.12, 0.12, 0.10, 0.14),
		'LV' => array(0.12, 0.12, 0.13, 0.13, 0.12, 0.13, 0.12, 0.13),
		'RV' => array(0.12, 0.12, 0.13, 0.13, 0.12, 0.13, 0.12, 0.13),
		'DM' => array(0.13, 0.12, 0.12, 0.13, 0.12, 0.12, 0.13, 0.13),
		'ZM' => array(0.13, 0.13, 0.13, 0.11, 0.12, 0.12, 0.12, 0.14),
		'OM' => array(0.13, 0.11, 0.14, 0.13, 0.12, 0.12, 0.12, 0.13),
		'LM' => array(0.13, 0.13, 0.14, 0.12, 0.12, 0.13, 0.12, 0.11),
		'RM' => array(0.13, 0.13, 0.14, 0.12, 0.12, 0.13, 0.12, 0.11),
		'LS' => array(0.13, 0.13, 0.12, 0.14, 0.13, 0.12, 0.11, 0.12),
		'RS' => array(0.13, 0.13, 0.12, 0.14, 0.13, 0.12, 0.12, 0.11),
		'MS' => array(0.15, 0.12, 0.12, 0.13, 0.12, 0.12, 0.12, 0.12),
	);

	public static function normalizeMainPosition($main) {
		$m = strtoupper(trim((string) $main));
		if ($m === '') {
			$m = 'ZM';
		}
		$aliases = array(
			'TW' => 'T',
			'GK' => 'T',
			'GOALY' => 'T',
			'GOALIE' => 'T',
			'LF' => 'LS',
			'LW' => 'LS',
			'RF' => 'RS',
			'RW' => 'RS',
			'ST' => 'MS',
			'CF' => 'MS',
		);
		if (isset($aliases[$m])) {
			$m = $aliases[$m];
		}
		if (isset(self::$SLOTS[$m])) {
			return $m;
		}
		return 'ZM';
	}

	public static function getSlotDefinitions($main) {
		$m = self::normalizeMainPosition($main);
		return self::$SLOTS[$m];
	}

	/**
	 * Index des Positions-Slots mit Schlüssel kopfballspiel (pa_1 … pa_8), oder null.
	 *
	 * @return int|null 1–8
	 */
	public static function getKopfballPaSlotNumber($main) {
		$defs = self::getSlotDefinitions($main);
		foreach ($defs as $idx => $d) {
			if (isset($d['key']) && $d['key'] === 'kopfballspiel') {
				return $idx + 1;
			}
		}
		return null;
	}

	public static function getWeights($main) {
		$m = self::normalizeMainPosition($main);
		return self::$WEIGHTS[$m];
	}

	public static function getSlotsFromRow(array $row) {
		$out = array();
		for ($i = 1; $i <= 8; $i++) {
			$k = 'pa_' . $i;
			$out[$i] = isset($row[$k]) ? (int) $row[$k] : 50;
			if ($out[$i] < 1) {
				$out[$i] = 1;
			}
			if ($out[$i] > 99) {
				$out[$i] = 99;
			}
		}
		return $out;
	}

	/**
	 * Gewichtete Gesamtstärke (1–99) aus den 8 Slots.
	 */
	public static function computeOverallStrength(array $row) {
		$main = self::normalizeMainPosition(isset($row['position_main']) ? $row['position_main'] : 'ZM');
		$slots = self::getSlotsFromRow($row);
		$w = self::getWeights($main);
		$sum = 0.0;
		for ($i = 1; $i <= 8; $i++) {
			$sum += $slots[$i] * $w[$i - 1];
		}
		return (int) max(1, min(99, round($sum)));
	}

	/**
	 * Legacy w_technik / w_kondition aus Slots (Durchschnitt je Kategorie).
	 */
	public static function deriveLegacyStrengthsFromPaRow(array $row) {
		$main = self::normalizeMainPosition(isset($row['position_main']) ? $row['position_main'] : 'ZM');
		$defs = self::getSlotDefinitions($main);
		$slots = self::getSlotsFromRow($row);
		$tech = array();
		$stam = array();
		$phy = array();
		for ($i = 0; $i < 8; $i++) {
			$cat = $defs[$i]['cat'];
			$v = (float) $slots[$i + 1];
			if ($cat === self::CAT_TECH || $cat === self::CAT_OFF) {
				$tech[] = $v;
			}
			if ($cat === self::CAT_STAM) {
				$stam[] = $v;
			}
			if ($cat === self::CAT_PHY) {
				$phy[] = $v;
			}
		}
		if (!count($tech)) {
			$tech = array_values($slots);
		}
		if (!count($stam)) {
			$stam = $phy;
		}
		if (!count($stam)) {
			$stam = array_values($slots);
		}
		$wStaerke = self::computeOverallStrength($row);
		$wTech = (int) round(array_sum($tech) / count($tech));
		$wKond = (int) round(array_sum($stam) / count($stam));
		return array(
			'w_staerke' => $wStaerke,
			'w_technik' => max(1, min(99, $wTech)),
			'w_kondition' => max(1, min(99, $wKond)),
		);
	}

	/**
	 * @param bool $syncStamina false nach Ligaspiel: w_kondition bleibt Match-Fatigue aus der Simulation
	 */
	public static function syncLegacyColumnsInDb(DbConnection $db, array $row, $syncStamina = true) {
		$d = self::deriveLegacyStrengthsFromPaRow($row);
		$cols = array(
			'w_staerke' => (string) $d['w_staerke'],
			'w_technik' => (string) $d['w_technik'],
		);
		if ($syncStamina) {
			$cols['w_kondition'] = (string) $d['w_kondition'];
		}
		$db->queryUpdate($cols, 'spieler', 'id = %d', (int) $row['id']);
	}

	/**
	 * Slots aus Marktwert-Korridor füllen (Import / Generierung).
	 *
	 * @param int $minAttr Korridor untere Grenze
	 * @param int $maxAttr Korridor obere Grenze
	 */
	public static function generateSlotsInCorridor($main, $minAttr, $maxAttr, $seedBias = 0.0) {
		$main = self::normalizeMainPosition($main);
		$defs = self::getSlotDefinitions($main);
		$minAttr = max(1, min(99, (int) $minAttr));
		$maxAttr = max($minAttr, min(99, (int) $maxAttr));
		$out = array();
		for ($i = 0; $i < 8; $i++) {
			$bias = 0.0;
			if ($defs[$i]['cat'] === self::CAT_GK || $defs[$i]['key'] === 'tackling' || $defs[$i]['key'] === 'reflexe') {
				$bias = $seedBias + 0.08;
			}
			if ($defs[$i]['key'] === 'dribbling' || $defs[$i]['key'] === 'kreativitaet') {
				$bias = $seedBias + 0.05;
			}
			$t = (mt_rand(0, 1000) / 1000.0) + $bias;
			if ($t > 1) {
				$t = 1;
			}
			if ($t < 0) {
				$t = 0;
			}
			$v = (int) round($minAttr + $t * ($maxAttr - $minAttr));
			$out['pa_' . ($i + 1)] = (string) max($minAttr, min($maxAttr, $v));
		}
		return $out;
	}

	/**
	 * Index 0..7 für Dribbling / Offensivbewegung (für Zweikämpfe).
	 */
	public static function getOffenseDuelSlotIndex($main) {
		$main = self::normalizeMainPosition($main);
		$defs = self::getSlotDefinitions($main);
		foreach ($defs as $idx => $d) {
			if ($d['key'] === 'dribbling' || $d['key'] === 'kreativitaet' || $d['key'] === 'tempo') {
				return $idx;
			}
		}
		return 2;
	}

	/**
	 * Index für defensives Tackling / Zweikampf.
	 */
	public static function getDefenseDuelSlotIndex($main) {
		$main = self::normalizeMainPosition($main);
		$defs = self::getSlotDefinitions($main);
		foreach ($defs as $idx => $d) {
			if ($d['key'] === 'tackling' || $d['key'] === 'zweikampf' || $d['key'] === 'balleroberung') {
				return $idx;
			}
		}
		return 3;
	}

	/**
	 * Feste UI-Beschriftungen (Admin + Spielerprofil), Reihenfolge = pa_1 … pa_8.
	 * Codes: T=TW, LS=LF, RS=RF, MS=ST (wie im Spiel).
	 *
	 * @var array<string,array<int,string>>
	 */
	private static $ADMIN_FORM_LABELS = array(
		'T' => array(
			'Reflexe',
			'Stellungsspiel',
			'Eins gegen eins',
			'Fangtechnik',
			'Abschläge',
			'Sprungkraft',
			'Kommunikation',
			'Strafraumbeherrschung',
		),
		'IV' => array(
			'Zweikampf',
			'Stellungsspiel',
			'Kopfballstärke',
			'Tackling',
			'Antizipation',
			'Robustheit',
			'Passspiel kurz',
			'Konzentration',
		),
		'LV' => array(
			'Antritt',
			'Kondition',
			'Tackling',
			'Flanken',
			'Zweikampf',
			'Schnelligkeit',
			'Passspiel',
			'Stellungsspiel',
		),
		'RV' => array(
			'Antritt',
			'Kondition',
			'Tackling',
			'Flanken',
			'Zweikampf',
			'Schnelligkeit',
			'Passspiel',
			'Stellungsspiel',
		),
		'DM' => array(
			'Balleroberung',
			'Stellungsspiel',
			'Passspiel sicher',
			'Antizipation',
			'Kondition',
			'Übersicht',
			'Zweikampf',
			'Spielintelligenz',
		),
		'ZM' => array(
			'Passspiel lang',
			'Übersicht',
			'Technik',
			'Stellungsspiel',
			'Laufstärke',
			'Entscheidungsfreude',
			'Defensivverhalten',
			'Schusskraft',
		),
		'OM' => array(
			'Kreativität',
			'Steilpässe',
			'Dribbling',
			'Technik',
			'Abschluss Distanz',
			'Übersicht',
			'Spielintelligenz',
			'Freistöße',
		),
		'LM' => array(
			'Flanken',
			'Schnelligkeit',
			'Dribbling',
			'Kondition',
			'Passspiel',
			'Technik',
			'Rückwärtsarbeit',
			'Übersicht',
		),
		'RM' => array(
			'Flanken',
			'Schnelligkeit',
			'Dribbling',
			'Kondition',
			'Passspiel',
			'Technik',
			'Rückwärtsarbeit',
			'Übersicht',
		),
		'LS' => array(
			'Tempo',
			'Dribbling',
			'Flanken / Hereinziehen',
			'Abschluss',
			'Technik',
			'Übersicht',
			'Spielwitz',
			'Ballkontrolle',
		),
		'RS' => array(
			'Tempo',
			'Dribbling',
			'Flanke / Schuss (Distanz)',
			'Abschluss',
			'Technik',
			'Übersicht',
			'Ballkontrolle',
			'Spielwitz',
		),
		'MS' => array(
			'Abschluss',
			'Kopfballstärke',
			'Positionierung',
			'Technik',
			'Antritt',
			'Ballannahme',
			'Kaltschnäuzigkeit',
			'Beweglichkeit',
		),
	);

	/**
	 * @param string $positionMain T, IV, … oder leer
	 * @param string $positionGroup Torwart, Abwehr, Mittelfeld, Sturm
	 * @return array<int,string> genau 8 Einträge, Index 0 = pa_1
	 */
	public static function getAdminFormLabelsForMain($positionMain, $positionGroup = '') {
		$m = strlen(trim((string) $positionMain)) ? self::normalizeMainPosition($positionMain) : self::defaultMainPositionFromGroup($positionGroup);
		if (isset(self::$ADMIN_FORM_LABELS[$m])) {
			return self::$ADMIN_FORM_LABELS[$m];
		}
		return self::$ADMIN_FORM_LABELS['ZM'];
	}

	/**
	 * Für JavaScript: Hauptposition → 8 Labels (JSON).
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function getAdminFormLabelsMapForJson() {
		return self::$ADMIN_FORM_LABELS;
	}

	/**
	 * JSON für Admin-JS (Position ohne Hauptposition → Default-Hauptposition).
	 *
	 * @return string JSON object Spielpositionsgruppe → Default-Code
	 */
	public static function getDefaultMainPositionJsonForAdmin() {
		return json_encode(array(
			'Torwart' => 'T',
			'Abwehr' => 'IV',
			'Mittelfeld' => 'ZM',
			'Sturm' => 'MS',
		));
	}

	private static $ATTRIBUTE_LABELS_DE = array(
		'reflexe' => 'Reflexe',
		'stellungsspiel' => 'Stellungsspiel',
		'eins_gegen_eins' => 'Eins-gegen-eins',
		'fangtechnik' => 'Fangtechnik',
		'abschlaege' => 'Abstöße',
		'sprungkraft' => 'Sprungkraft',
		'kommunikation' => 'Kommunikation',
		'strafraumbeherrschung' => 'Strafraumbeherrschung',
		'zweikampf' => 'Zweikampf',
		'kopfballspiel' => 'Kopfballstärke',
		'tackling' => 'Tackling',
		'antizipation' => 'Antizipation',
		'robustheit' => 'Robustheit',
		'passspiel_kurz' => 'Passspiel (kurz)',
		'konzentration' => 'Konzentration',
		'antritt' => 'Antritt',
		'ausdauer' => 'Kondition',
		'flanken' => 'Flanken',
		'schnelligkeit' => 'Schnelligkeit',
		'passspiel' => 'Passspiel',
		'balleroberung' => 'Balleroberung',
		'passspiel_sicher' => 'Passspiel (sicher)',
		'uebersicht' => 'Übersicht',
		'spielintelligenz' => 'Spielintelligenz',
		'passspiel_lang' => 'Passspiel (lang)',
		'technik' => 'Technik',
		'laufstaerke' => 'Laufstärke',
		'entscheidungsfreude' => 'Entscheidungsfreude',
		'defensivverhalten' => 'Defensivverhalten',
		'schusskraft' => 'Schusskraft',
		'kreativitaet' => 'Kreativität',
		'steilpaesse' => 'Steilpässe',
		'dribbling' => 'Dribbling',
		'abschluss_distanz' => 'Abschluss (Distanz)',
		'freistoesse' => 'Freistöße',
		'rueckwaertsarbeit' => 'Rückwärtsarbeit',
		'tempo' => 'Tempo',
		'flanken_hineinziehen' => 'Flanken / Hereinziehen',
		'abschluss' => 'Abschluss',
		'spielwitz' => 'Spielwitz',
		'ballkontrolle' => 'Ballkontrolle',
		'flanken_schuss_distanz' => 'Flanke / Schuss (Distanz)',
		'positionierung' => 'Positionierung',
		'ballannahme' => 'Ballannahme',
		'kaltschnaeuzigkeit' => 'Kaltschnäuzigkeit',
		'beweglichkeit' => 'Beweglichkeit',
	);

	public static function getAttributeLabelDe($key) {
		if (isset(self::$ATTRIBUTE_LABELS_DE[$key])) {
			return self::$ATTRIBUTE_LABELS_DE[$key];
		}
		return ucfirst(str_replace('_', ' ', (string) $key));
	}

	/**
	 * @return array<int,array{key:string,label:string,value:int}>
	 */
	public static function getAttributeSlotDisplayRows(array $row) {
		$mainRaw = '';
		if (isset($row['position_main'])) {
			$mainRaw = $row['position_main'];
		} elseif (isset($row['player_position_main'])) {
			$mainRaw = $row['player_position_main'];
		}
		$posG = '';
		if (isset($row['position'])) {
			$posG = $row['position'];
		} elseif (isset($row['player_position'])) {
			$posG = $row['player_position'];
		}
		$mainNorm = strlen(trim((string) $mainRaw)) ? self::normalizeMainPosition($mainRaw) : self::defaultMainPositionFromGroup($posG);
		$defs = self::getSlotDefinitions($mainNorm);
		$slots = self::getSlotsFromRow($row);
		$labels = self::getAdminFormLabelsForMain($mainRaw, $posG);
		$out = array();
		for ($i = 0; $i < 8; $i++) {
			$k = $defs[$i]['key'];
			$lab = isset($labels[$i]) ? $labels[$i] : self::getAttributeLabelDe($k);
			$out[] = array(
				'key' => $k,
				'label' => $lab,
				'value' => (int) $slots[$i + 1],
			);
		}
		return $out;
	}

	public static function defaultMainPositionFromGroup($positionGroup) {
		$g = (string) $positionGroup;
		if ($g === 'Torwart' || $g === 'goaly') {
			return 'T';
		}
		if ($g === 'Abwehr' || $g === 'defense') {
			return 'IV';
		}
		if ($g === 'Mittelfeld' || $g === 'midfield') {
			return 'ZM';
		}
		if ($g === 'Sturm' || $g === 'striker') {
			return 'MS';
		}
		return 'ZM';
	}
}

?>
