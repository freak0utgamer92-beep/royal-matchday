<?php
/******************************************************
 * Taktiksystem: vordefinierte Formationen, Linien-Taktik, Pressing, Simulationsmodifikatoren.
 ******************************************************/

class TacticalSystemService {

	/** @var array<string,string> presetId => setup string "def-dm-mid-om-striker-outside" */
	public static function getPresetSetups() {
		return array(
			'f442' => '4-0-4-0-2-0',
			'f433' => '4-0-3-0-1-2',
			'f433_2' => '4-1-2-0-1-2',
			'f433_3' => '4-0-2-1-1-2',
			'f352' => '3-0-5-0-2-0',
			'f4231' => '4-2-0-3-1-0',
			// 4-2-3-1: gleiche Zahlen wie f4231, Dreier offensiv als LM–OM–RM (nicht 3×OM)
			'f4231_2' => '4-2-0-3-1-0',
			// 4-2-3-1: Doppel-ZM statt Doppel-Sechs, darüber LM–OM–RM
			'f4231_3' => '4-0-2-3-1-0',
			'f532' => '5-0-3-0-2-0',
			'f343' => '3-0-4-0-1-2',
			// 4-1-3-1-1 (früher fälschlich als „4-1-4-1“ beschriftet); Legacy-ID f4141 → canonicalPresetId()
			'f41311' => '4-1-3-1-1-0',
			'f4321' => '4-0-3-2-1-0',
			'f3412' => '3-0-4-1-2-0',
			'f361' => '3-0-6-0-1-0',
			'f451' => '4-0-5-0-1-0',
			'f334' => '3-0-3-0-2-2',
			'f541' => '5-0-4-0-1-0',
			'f424' => '4-0-2-0-2-2',
			'f523' => '5-0-2-0-1-2',
			// Viererkette + Doppel-Sechs + Zehner + 3 Stürmer (LA/MS/RA)
			'f4213' => '4-2-0-1-1-2',
			// 4-2-1-3 mit Doppel-ZM statt Doppel-Sechs (LA/MS/RA)
			'f4213_2' => '4-0-2-1-1-2',
			// Viererkette + einzelner Sechser + zwei Zehner + LS–MS–RS
			'f4123om' => '4-1-0-2-1-2',
			'f4222' => '4-2-0-2-2-0',
			'f442_2' => '4-2-2-0-2-0',
			'f3142' => '3-1-4-0-2-0',
			'f4411' => '4-0-4-1-1-0',
			'f4312' => '4-0-3-1-2-0',
			'f41212_wide' => '4-1-2-1-2-0',
			'f41212_narrow' => '4-1-2-1-2-0',
			// Dreierkette: DM + breites Mittelfeld (LM–ZM–RM) + OM + Doppelspitze
			'f31312' => '3-1-3-1-2-0',
			// Dreierkette: ZDM + Dreier-Zentrum + Doppel-Zehn + Zielspieler
			'f31321' => '3-1-3-2-1-0',
			// Dreierkette: ZDM + LM–ZM–RM + Doppel-Zehn + Zielspieler (gleiche Zahlen wie f31321, breitere Mittelfeldreihe)
			'f31321w' => '3-1-3-2-1-0',
			// Dreierkette: ZDM + LM + 3×ZM + RM + MS (extrem zentral, variable Breite)
			'f31510' => '3-1-5-0-1-0',
			// ohne Sechser: breites MF + Doppel-Zehn + Doppelspitze
			'f303222' => '3-0-3-2-2-0',
			// ohne Sechser: Vierer-MF (LM–2×ZM–RM) + OM + Doppelspitze
			'f304122' => '3-0-4-1-2-0',
			// Dreierkette: breites MF (LM–ZM–RM) + OM + MS + Außenstürmer (LA/RA)
			'f303112' => '3-0-3-1-1-2',
			// Dreierkette: DM + breites MF (LM–ZM–RM) + MS + Außenstürmer (LA/RA)
			'f313012' => '3-1-3-0-1-2',
			// Dreierkette: DM + LM–RM + OM + MS + Außenstürmer (LA/RA)
			'f312112' => '3-1-2-1-1-2',
			// 4-1-4-1: Sechser + Vierer-Mittelfeld (LM–2×ZM–RM) + MS (nicht f4141-Legacy f41311)
			'f4141w' => '4-1-4-0-1-0',
			// Fünferkette + Sechser + LM–OM–RM + MS
			'f5131' => '5-1-3-0-1-0',
		);
	}

	public static function getPresetIds() {
		return array_keys(self::getPresetSetups());
	}

	public static function getPresetLabel($presetId) {
		$presetId = self::canonicalPresetId($presetId);
		$labels = array(
			'f442' => '4-4-2', 'f433' => '4-3-3', 'f433_2' => '4-3-3 (DM + 2 ZM)',
			'f433_3' => '4-3-3 (2 ZM + OM)', 'f352' => '3-5-2', 'f4231' => '4-2-3-1 (Doppel-DM)',
			'f4231_2' => '4-2-3-1 (breit)', 'f4231_3' => '4-2-3-1 (Doppel-ZM)', 'f532' => '5-3-2',
			'f343' => '3-4-3', 'f41311' => '4-1-3-1-1', 'f4321' => '4-3-2-1',
			'f3412' => '3-4-1-2', 'f361' => '3-6-1', 'f451' => '4-5-1', 'f334' => '3-3-4',
			'f541' => '5-4-1', 'f424' => '4-2-4', 'f523' => '5-2-3',
			'f4213' => '4-2-1-3 (Doppel-DM)', 'f4213_2' => '4-2-1-3 (Doppel-ZM)',
			'f4123om' => '4-1-2-3 (DM · 2×OM · LS/MS/RS)',
			'f4222' => '4-2-2-2', 'f442_2' => '4-4-2 (Doppel-DM)', 'f3142' => '3-1-4-2',
			'f4411' => '4-4-1-1', 'f4312' => '4-3-1-2', 'f41212_wide' => '4-1-2-1-2 (breit)',
			'f41212_narrow' => '4-1-2-1-2 (eng)', 'f31312' => '3-1-3-1-2',
			'f31321' => '3-1-3-2-1 (eng)', 'f31321w' => '3-1-3-2-1 (breit)',
			'f31510' => '3-1-5-1', 'f303222' => '3-3-2-2', 'f304122' => '3-4-1-2 (offensiv)',
			'f303112' => '3-3-1-1-2', 'f313012' => '3-1-3-3', 'f312112' => '3-1-2-1-3',
			'f4141w' => '4-1-4-1', 'f5131' => '5-1-3-1'
		);
		return isset($labels[$presetId]) ? $labels[$presetId] : (strlen((string) $presetId) ? (string) $presetId : 'Unbekannte Formation');
	}

	/**
	 * Resolves the exact display label written into Formation_Geaendert events.
	 * This keeps the live pitch on the formation that has actually been presented.
	 */
	public static function presetIdFromLabel($label) {
		$label = trim((string) $label);
		if ($label === '') {
			return '';
		}
		if (self::isValidPreset($label)) {
			return self::canonicalPresetId($label);
		}
		$normalize = static function ($value) {
			$value = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
			$value = preg_replace('/\s+/u', ' ', trim($value));
			return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
		};
		$needle = $normalize($label);
		foreach (self::getPresetIds() as $presetId) {
			if ($normalize(self::getPresetLabel($presetId)) === $needle) {
				return self::canonicalPresetId($presetId);
			}
		}
		return '';
	}

	public static function getTacticLabel($key) {
		$labels = array(
			'deep_line' => 'Tiefe Abwehrlinie', 'high_line' => 'Hohe Abwehrlinie',
			'offside_trap' => 'Abseitsfalle', 'man_marking' => 'Manndeckung',
			'short_passing' => 'Kurzpassspiel', 'long_balls' => 'Lange Bälle',
			'overload' => 'Überladung', 'wing_play' => 'Flügelspiel',
			'wide_play' => 'Spiel breit machen', 'center_play' => 'Spiel durch die Mitte',
			'wings' => 'Angriff über die Flügel', 'center' => 'Angriff durch das Zentrum',
			'counter' => 'Konterspiel', 'long_shots' => 'Distanzschüsse'
		);
		$key = trim((string) $key);
		return isset($labels[$key]) ? $labels[$key] : $key;
	}

	public static function setupForPreset($presetId) {
		$presetId = self::canonicalPresetId($presetId);
		$all = self::getPresetSetups();
		return isset($all[$presetId]) ? $all[$presetId] : '4-0-4-0-2-0';
	}

	public static function isValidPreset($presetId) {
		$presetId = self::canonicalPresetId($presetId);
		return isset(self::getPresetSetups()[$presetId]);
	}

	/**
	 * Alte Saves/Links mit f4141 (gleiches Setup wie f41311).
	 *
	 * @param string $presetId
	 * @return string
	 */
	public static function canonicalPresetId($presetId) {
		$presetId = trim((string) $presetId);
		if ($presetId === 'f4141') {
			return 'f41311';
		}
		return $presetId;
	}

	/**
	 * Umkehrung von setupForPreset(): gespeichertes Linien-Setup (z. B. in spiel.home_setup) → erstes passendes Preset.
	 * Bei mehreren Presets mit gleichem Setup gewinnt die Reihenfolge in getPresetSetups().
	 *
	 * @param string $setupString z. B. "4-2-0-1-1-2"
	 * @return string Preset-ID oder leer
	 */
	/**
	 * Alle Preset-IDs mit identischem Setup-String (z. B. f4213_2 und f433_3 → „4-0-2-1-1-2“).
	 *
	 * @param string $setupString
	 * @return array<int,string>
	 */
	public static function presetIdsForSetupString($setupString) {
		$setupString = trim((string) $setupString);
		if ($setupString === '') {
			return array();
		}
		$hits = array();
		foreach (self::getPresetSetups() as $presetId => $setup) {
			if ((string) $setup === $setupString) {
				$hits[] = (string) self::canonicalPresetId((string) $presetId);
			}
		}
		return $hits;
	}

	/**
	 * @param string $setupString
	 * @return bool
	 */
	public static function isAmbiguousSetupString($setupString) {
		return count(self::presetIdsForSetupString($setupString)) > 1;
	}

	public static function presetIdFromSetupString($setupString) {
		$hits = self::presetIdsForSetupString($setupString);
		if (!count($hits)) {
			return '';
		}
		if (count($hits) === 1) {
			return $hits[0];
		}
		// Mehrere Preset-IDs mit gleicher Zahlenreihe: nur bei eindeutiger Präferenz wählen (sonst leer).
		$preferOrder = array('f4231', 'f41212_wide', 'f41311', 'f31321w', 'f31321');
		foreach ($preferOrder as $p) {
			if (in_array($p, $hits, true)) {
				return $p;
			}
		}
		return '';
	}

	/**
	 * Short position codes for hidden playerN_pos fields — must match CSS classes on the pitch in formation_base.twig.
	 * formationws4.js uses $(".position." + code + ".freePosition") (e.g. f433 has no LM/RM nodes, only three ZM cells).
	 *
	 * @param string $presetId preset key (e.g. f433)
	 * @return array int-indexed list of 11 codes (T …)
	 */
	public static function getSlotPositionCodesForPreset($presetId) {
		$presetId = self::canonicalPresetId($presetId);
		$setup = self::setupForPreset($presetId);
		$parts = array_map('intval', explode('-', $setup));
		$def = isset($parts[0]) ? $parts[0] : 4;
		$dm = isset($parts[1]) ? $parts[1] : 0;
		$mid = isset($parts[2]) ? $parts[2] : 0;
		$om = isset($parts[3]) ? $parts[3] : 0;
		$st = isset($parts[4]) ? $parts[4] : 0;
		$of = isset($parts[5]) ? $parts[5] : 0;

		$slotOrder = array('T');
		if ($def <= 3) {
			for ($i = 0; $i < $def; $i++) {
				$slotOrder[] = 'IV';
			}
		} else {
			$slotOrder[] = 'LV';
			for ($i = 0; $i < max(1, $def - 2); $i++) {
				$slotOrder[] = 'IV';
			}
			$slotOrder[] = 'RV';
		}
		for ($i = 0; $i < $dm; $i++) {
			$slotOrder[] = 'DM';
		}
		if ($mid == 1) {
			$slotOrder[] = 'ZM';
		} elseif ($mid == 2) {
			if (in_array($presetId, array('f4231_3', 'f4213_2', 'f433_2', 'f433_3', 'f41212_narrow', 'f424', 'f523'), true)) {
				$slotOrder[] = 'ZM';
				$slotOrder[] = 'ZM';
			} else {
				$slotOrder[] = 'LM';
				$slotOrder[] = 'RM';
			}
		} elseif ($mid >= 3) {
			if ($presetId === 'f433' || $presetId === 'f4231' || $presetId === 'f31321') {
				$slotOrder[] = 'ZM';
				$slotOrder[] = 'ZM';
				$slotOrder[] = 'ZM';
			} elseif ($presetId === 'f5131' && $mid === 3) {
				$slotOrder[] = 'LM';
				$slotOrder[] = 'OM';
				$slotOrder[] = 'RM';
			} else {
				$slotOrder[] = 'LM';
				for ($i = 0; $i < max(1, $mid - 2); $i++) {
					$slotOrder[] = 'ZM';
				}
				$slotOrder[] = 'RM';
			}
		}
		if ($om > 0) {
			if ($presetId === 'f4231_2' && $om === 3) {
				$slotOrder[] = 'LM';
				$slotOrder[] = 'OM';
				$slotOrder[] = 'RM';
			} elseif ($presetId === 'f4231_3' && $om === 3) {
				$slotOrder[] = 'LM';
				$slotOrder[] = 'OM';
				$slotOrder[] = 'RM';
			} else {
				for ($i = 0; $i < $om; $i++) {
					$slotOrder[] = 'OM';
				}
			}
		}
		for ($i = 0; $i < $st; $i++) {
			$slotOrder[] = 'MS';
		}
		for ($i = 0; $i < $of; $i++) {
			$slotOrder[] = ($i % 2 === 0) ? 'LS' : 'RS';
		}
		while (count($slotOrder) < 11) {
			$slotOrder[] = 'ZM';
		}
		if (count($slotOrder) > 11) {
			$slotOrder = array_slice($slotOrder, 0, 11);
		}
		return $slotOrder;
	}

	public static function getDefTacticKeys() {
		return array('deep_line', 'high_line', 'offside_trap', 'man_marking');
	}

	public static function getMidTacticKeys() {
		return array('short_passing', 'long_balls', 'overload', 'wing_play', 'wide_play', 'center_play');
	}

	public static function getAttTacticKeys() {
		return array('wings', 'center', 'counter', 'long_shots');
	}

	public static function normalizeDefTactic($key) {
		return in_array($key, self::getDefTacticKeys(), true) ? $key : 'deep_line';
	}

	public static function normalizeMidTactic($key) {
		return in_array($key, self::getMidTacticKeys(), true) ? $key : 'short_passing';
	}

	public static function normalizeAttTactic($key) {
		return in_array($key, self::getAttTacticKeys(), true) ? $key : 'wings';
	}

	public static function normalizePressing($v) {
		$v = (int) $v;
		if ($v < 0) {
			return 0;
		}
		if ($v > 2) {
			return 2;
		}
		return $v;
	}

	/**
	 * Übernimmt alte DB-Felder longpasses / counterattacks aus Linien-Taktik (Kompatibilität zur Simulation).
	 */
	public static function deriveLegacyFlags($tacticMid, $tacticAtt) {
		$longpasses = ($tacticMid === 'long_balls') ? '1' : '0';
		$counterattacks = ($tacticAtt === 'counter') ? '1' : '0';
		return array('longpasses' => $longpasses, 'counterattacks' => $counterattacks);
	}

	/**
	 * Passt Offensivwert (Slider) grob an Taktik an, falls gewünscht als Startwert.
	 */
	public static function suggestOffensive($tacticDef, $tacticMid, $tacticAtt) {
		$v = 48;
		if ($tacticDef === 'high_line') {
			$v += 12;
		}
		if ($tacticDef === 'deep_line') {
			$v -= 8;
		}
		if ($tacticAtt === 'counter' || $tacticAtt === 'long_shots') {
			$v -= 5;
		}
		if ($tacticAtt === 'center' || $tacticMid === 'short_passing') {
			$v += 6;
		}
		return max(15, min(95, $v));
	}

	private static function _setupParts($setup) {
		$p = explode('-', (string) $setup);
		while (count($p) < 6) {
			$p[] = '0';
		}
		return array_map('intval', array_slice($p, 0, 6));
	}

	private static function _presetBySetup($setup) {
		$setup = (string) $setup;
		foreach (self::getPresetSetups() as $presetId => $setupStr) {
			if ($setupStr === $setup) {
				return self::canonicalPresetId((string) $presetId);
			}
		}
		return '';
	}

	private static function _teamPresetId(SimulationTeam $team) {
		if (isset($team->formationPreset) && strlen((string) $team->formationPreset)) {
			return self::canonicalPresetId((string) $team->formationPreset);
		}
		return self::_presetBySetup($team->setup);
	}

	public static function getFormationRatingsByPreset($presetId) {
		$presetId = self::canonicalPresetId($presetId);
		$map = array(
			'f442' => array('offense' => 7, 'defense' => 7, 'control' => 6, 'risk' => 5),
			'f433' => array('offense' => 7, 'defense' => 6, 'control' => 8, 'risk' => 6),
			'f433_2' => array('offense' => 6, 'defense' => 8, 'control' => 7, 'risk' => 4),
			'f433_3' => array('offense' => 8, 'defense' => 5, 'control' => 8, 'risk' => 8),
			'f352' => array('offense' => 7, 'defense' => 7, 'control' => 7, 'risk' => 6),
			'f4231' => array('offense' => 7, 'defense' => 7, 'control' => 7, 'risk' => 5),
			'f4231_2' => array('offense' => 7, 'defense' => 7, 'control' => 7, 'risk' => 5),
			'f4231_3' => array('offense' => 8, 'defense' => 6, 'control' => 7, 'risk' => 6),
			'f532' => array('offense' => 5, 'defense' => 9, 'control' => 6, 'risk' => 3),
			'f343' => array('offense' => 8, 'defense' => 6, 'control' => 6, 'risk' => 8),
			'f41311' => array('offense' => 5, 'defense' => 8, 'control' => 7, 'risk' => 4),
			'f4321' => array('offense' => 6, 'defense' => 7, 'control' => 8, 'risk' => 4),
			'f3412' => array('offense' => 8, 'defense' => 6, 'control' => 7, 'risk' => 7),
			'f361' => array('offense' => 5, 'defense' => 7, 'control' => 9, 'risk' => 5),
			'f451' => array('offense' => 4, 'defense' => 8, 'control' => 8, 'risk' => 3),
			'f334' => array('offense' => 9, 'defense' => 3, 'control' => 6, 'risk' => 9),
			'f541' => array('offense' => 3, 'defense' => 9, 'control' => 6, 'risk' => 2),
			'f424' => array('offense' => 9, 'defense' => 4, 'control' => 5, 'risk' => 9),
			'f523' => array('offense' => 6, 'defense' => 8, 'control' => 6, 'risk' => 4),
			'f4213' => array('offense' => 8, 'defense' => 7, 'control' => 7, 'risk' => 7),
			'f4213_2' => array('offense' => 8, 'defense' => 5, 'control' => 7, 'risk' => 8),
			'f4123om' => array('offense' => 9, 'defense' => 5, 'control' => 8, 'risk' => 8),
			'f4222' => array('offense' => 7, 'defense' => 7, 'control' => 6, 'risk' => 5),
			'f442_2' => array('offense' => 6, 'defense' => 8, 'control' => 7, 'risk' => 3),
			'f3142' => array('offense' => 7, 'defense' => 6, 'control' => 7, 'risk' => 7),
			'f4411' => array('offense' => 6, 'defense' => 7, 'control' => 7, 'risk' => 4),
			'f4312' => array('offense' => 8, 'defense' => 6, 'control' => 8, 'risk' => 6),
			'f41212_wide' => array('offense' => 8, 'defense' => 6, 'control' => 7, 'risk' => 6),
			'f41212_narrow' => array('offense' => 8, 'defense' => 6, 'control' => 9, 'risk' => 7),
			'f31312' => array('offense' => 7, 'defense' => 7, 'control' => 8, 'risk' => 6),
			'f31321' => array('offense' => 8, 'defense' => 6, 'control' => 8, 'risk' => 7),
			'f31321w' => array('offense' => 8, 'defense' => 6, 'control' => 7, 'risk' => 7),
			'f31510' => array('offense' => 6, 'defense' => 6, 'control' => 9, 'risk' => 6),
			'f303222' => array('offense' => 9, 'defense' => 4, 'control' => 7, 'risk' => 8),
			'f304122' => array('offense' => 8, 'defense' => 5, 'control' => 8, 'risk' => 7),
			'f303112' => array('offense' => 9, 'defense' => 4, 'control' => 7, 'risk' => 8),
			'f313012' => array('offense' => 7, 'defense' => 7, 'control' => 8, 'risk' => 6),
			'f312112' => array('offense' => 8, 'defense' => 6, 'control' => 8, 'risk' => 7),
			'f4141w' => array('offense' => 5, 'defense' => 8, 'control' => 8, 'risk' => 4),
			'f5131' => array('offense' => 5, 'defense' => 9, 'control' => 6, 'risk' => 3),
		);
		return isset($map[$presetId]) ? $map[$presetId] : array('offense' => 6, 'defense' => 6, 'control' => 6, 'risk' => 5);
	}

	public static function getTeamFormationRatings(SimulationTeam $team) {
		return self::getFormationRatingsByPreset(self::_teamPresetId($team));
	}

	/**
	 * Räumliche Formationseigenschaften. Sie beschreiben keine pauschale Stärke,
	 * sondern die natürliche Besetzung von Räumen und Aufgaben (1..10).
	 */
	public static function getFormationStructureByPreset($presetId) {
		$presetId = self::canonicalPresetId($presetId);
		$map = array(
			'f442'=>array(8,6,8,7,8,7,7,8), 'f433'=>array(9,8,8,6,8,9,8,6),
			'f433_2'=>array(8,8,7,9,7,8,9,7), 'f433_3'=>array(8,9,8,4,7,8,8,5),
			'f352'=>array(8,9,8,8,8,8,8,6), 'f4231'=>array(7,9,7,9,7,8,9,8),
			'f4231_2'=>array(9,8,7,8,8,8,8,9), 'f4231_3'=>array(9,8,8,6,8,8,8,7),
			'f532'=>array(7,8,7,10,9,6,7,8), 'f343'=>array(10,6,9,4,9,9,6,5),
			'f41311'=>array(8,8,6,9,6,7,9,8), 'f4321'=>array(4,10,7,8,6,8,9,4),
			'f3412'=>array(8,8,9,6,8,8,7,6), 'f361'=>array(7,10,5,8,4,9,10,7),
			'f451'=>array(8,9,4,9,5,7,9,9), 'f334'=>array(10,5,10,2,9,7,4,3),
			'f541'=>array(8,8,4,10,6,5,6,10), 'f424'=>array(10,4,10,2,9,6,4,4),
			'f523'=>array(8,5,8,9,10,7,6,7), 'f4213'=>array(9,8,9,8,8,8,8,7),
			'f4213_2'=>array(9,8,9,5,9,8,7,6), 'f4222'=>array(5,9,9,8,7,8,8,5),
			'f4123om'=>array(9,9,10,5,10,8,7,5),
			'f442_2'=>array(8,8,7,9,7,7,8,9), 'f3142'=>array(9,9,8,8,8,8,8,7),
			'f4411'=>array(8,7,6,8,8,7,8,9), 'f4312'=>array(4,10,9,7,7,8,9,3),
			'f41212_wide'=>array(8,8,8,8,7,7,8,8), 'f41212_narrow'=>array(3,10,9,8,7,8,9,2),
			'f31312'=>array(8,8,9,8,8,8,8,7), 'f31321'=>array(5,10,8,8,6,9,9,4),
			'f31321w'=>array(8,8,8,8,7,8,8,7), 'f31510'=>array(8,10,5,8,5,9,10,7),
			'f303222'=>array(6,8,10,3,9,8,6,3), 'f304122'=>array(8,7,9,4,8,8,7,6),
			'f303112'=>array(9,6,10,3,10,8,5,4), 'f313012'=>array(10,7,9,7,9,9,7,6),
			'f312112'=>array(9,7,10,6,9,9,7,5), 'f4141w'=>array(9,9,5,9,6,8,10,9),
			'f5131'=>array(8,9,5,10,6,7,8,9)
		);
		$keys = array('width','central_density','box_occupation','rest_defense','counter_potential','pressing_structure','buildup_stability','wing_protection');
		$values = isset($map[$presetId]) ? $map[$presetId] : array(6,6,6,6,6,6,6,6);
		return array_combine($keys, $values);
	}

	public static function getTeamFormationStructure(SimulationTeam $team) {
		return self::getFormationStructureByPreset(self::_teamPresetId($team));
	}

	private static function weightedChoice(array $weights, $fallback) {
		$total = 0.0;
		foreach ($weights as $weight) $total += max(0.0, (float) $weight);
		if ($total <= 0.0) return $fallback;
		$roll = (SimulationHelper::getMagicNumber(1, 100000) / 100000.0) * $total;
		$cursor = 0.0;
		foreach ($weights as $key => $weight) {
			$cursor += max(0.0, (float) $weight);
			if ($roll <= $cursor) return $key;
		}
		return $fallback;
	}

	/** Kader- und formationsabhängiges Profil für automatisch aufgestellte KI-Teams. */
	public static function suggestAiProfile($presetId, array $candidates) {
		$structure = self::getFormationStructureByPreset($presetId);
		$count = max(1, count($candidates));
		$tech = $stamina = $fresh = $strength = 0.0;
		foreach ($candidates as $player) {
			$tech += (float) ($player['technique'] ?? $player['strength'] ?? 50);
			$stamina += (float) ($player['stamina'] ?? 50);
			$fresh += (float) ($player['freshness'] ?? 50);
			$strength += (float) ($player['strength'] ?? 50);
		}
		$tech /= $count; $stamina /= $count; $fresh /= $count; $strength /= $count;
		$def = self::weightedChoice(array(
			'deep_line' => 4 + $structure['rest_defense'] * 0.7 + max(0, 58 - $fresh) * 0.08,
			'high_line' => 2 + $structure['pressing_structure'] * 0.8 + max(0, $fresh - 55) * 0.08,
			'offside_trap' => 1 + $structure['pressing_structure'] * 0.55 + max(0, $tech - 55) * 0.05,
			'man_marking' => 2 + $structure['central_density'] * 0.5 + max(0, $strength - 55) * 0.04,
		), 'deep_line');
		$mid = self::weightedChoice(array(
			'short_passing' => 2 + $structure['buildup_stability'] * 0.8 + max(0, $tech - 50) * 0.10,
			'long_balls' => 2 + $structure['counter_potential'] * 0.55 + $structure['box_occupation'] * 0.35,
			'overload' => 1 + $structure['central_density'] * 0.55 + $structure['box_occupation'] * 0.35,
			'wing_play' => 1 + $structure['width'] * 0.8 + $structure['box_occupation'] * 0.35,
			'wide_play' => 1 + $structure['width'] * 0.75 + $structure['buildup_stability'] * 0.35,
			'center_play' => 1 + $structure['central_density'] * 0.8 + $structure['buildup_stability'] * 0.35,
		), 'short_passing');
		$att = self::weightedChoice(array(
			'wings' => 2 + $structure['width'] * 0.9,
			'center' => 2 + $structure['central_density'] * 0.65 + $structure['box_occupation'] * 0.35,
			'counter' => 1 + $structure['counter_potential'] * 0.9 + $structure['rest_defense'] * 0.3,
			'long_shots' => 1 + max(0, $tech - 45) * 0.10 + (10 - $structure['box_occupation']) * 0.4,
		), 'wings');
		$pressBase = ($structure['pressing_structure'] + max(1, min(10, ($fresh + $stamina) / 20.0))) / 2.0;
		$pressMid = $pressBase >= 7.5 ? 2 : ($pressBase >= 4.5 ? 1 : 0);
		$pressAtt = ($pressBase >= 8.2 && $structure['box_occupation'] >= 7) ? 2 : ($pressBase >= 5.0 ? 1 : 0);
		$pressDef = ($def === 'high_line' || $def === 'offside_trap') ? min(2, max(1, $pressMid)) : ($pressBase >= 7.8 ? 1 : 0);
		return array('def'=>$def, 'mid'=>$mid, 'att'=>$att, 'press_def'=>$pressDef, 'press_mid'=>$pressMid, 'press_att'=>$pressAtt);
	}

	/** Grobe Angriffs-/Verteidigungslast aus Setup (für Match-Up). */
	public static function offensiveLoad($setup) {
		$p = self::_setupParts($setup);
		return $p[2] + $p[3] + $p[4] + $p[5] * 1.1;
	}

	/**
	 * Stützung für Dreierkette: LM/RM als Außenverteidigung, Sechser, 5er-Mittelfeld (3-5-2).
	 * Rückgabe 0 wenn keine Dreierkette; sonst ca. 0.45–1.15.
	 */
	public static function backThreeStructuralSupport($setup) {
		$p = self::_setupParts($setup);
		if ((int) $p[0] !== 3) {
			return 0.0;
		}
		$dm = (int) $p[1];
		$mid = (int) $p[2];
		if ($mid >= 5) {
			return 1.15;
		}
		if ($mid >= 4) {
			return 0.95;
		}
		if ($dm >= 1 && $mid >= 2) {
			return 0.85;
		}
		if ($dm >= 1) {
			return 0.75;
		}
		if ($mid >= 3) {
			return 0.65;
		}
		return 0.45;
	}

	/** Effektive Abwehrkette (3er-Kette + strukturelle Stütze, sonst IV-Anzahl). */
	public static function effectiveDefensiveBackCount($setup) {
		$p = self::_setupParts($setup);
		$back = (int) $p[0];
		if ($back === 3) {
			$back += self::backThreeStructuralSupport($setup);
		}
		return $back;
	}

	public static function defensiveLoad($setup) {
		$p = self::_setupParts($setup);
		return self::effectiveDefensiveBackCount($setup) + $p[1] * 1.2;
	}

	/**
	 * Mittelfeld-Stärke aus Setup (DM + ZM/ZM-Flügel + OM).
	 * Weniger Mittelfeldspieler = „offenes Mittelfeld“ bei Gegnern mit mehr MF.
	 */
	public static function midfieldCount($setup) {
		$p = self::_setupParts($setup);
		return $p[1] + $p[2] + $p[3];
	}

	/**
	 * Mittelfeld-Matchup: positiv wenn eigene Mannschaft mehr MF hat, negativ wenn Gegner.
	 * Einheit: ungefähr „Punkte“ für Zweikampf-/Passmodifikator.
	 */
	public static function midfieldMatchupDelta(SimulationTeam $self, SimulationTeam $opponent) {
		$own = self::midfieldCount($self->setup);
		$opp = self::midfieldCount($opponent->setup);
		return $own - $opp;
	}

	/**
	 * Bonus für den tackelnden Gegner, wenn die ballbesitzende Mannschaft weniger Mittelfeldspieler hat.
	 * Rückgabe: Wert, der von der Zweikampf-Stärke des Ballbesitzers abgezogen wird (0..10).
	 */
	public static function getMidfieldTackleBonus(SimulationTeam $teamWithBall, SimulationTeam $opponent) {
		$delta = self::midfieldMatchupDelta($teamWithBall, $opponent);
		if ($delta >= 0) {
			return 0;
		}
		return min(10, (int) (-$delta * 2.5));
	}

	/**
	 * Zusätzliche Passfehler-Wahrscheinlichkeit in %, wenn weniger Mittelfeldspieler als Gegner.
	 */
	public static function getMidfieldPassFailBonus(SimulationTeam $teamWithBall, SimulationTeam $opponent) {
		$delta = self::midfieldMatchupDelta($teamWithBall, $opponent);
		if ($delta >= 0) {
			return 0;
		}
		return min(12, (int) (-$delta * 2));
	}

	/**
	 * Zusätzliche Tackle-Wahrscheinlichkeit in %, wenn Gegner weniger Mittelfeldspieler hat.
	 */
	public static function getMidfieldTackleProbBonus(SimulationTeam $teamWithBall, SimulationTeam $opponent) {
		$delta = self::midfieldMatchupDelta($teamWithBall, $opponent);
		if ($delta >= 0) {
			return 0;
		}
		return min(15, (int) (-$delta * 3));
	}

	/**
	 * Pressing-Synergie: starkes Pressing + tiefe Kette = ineffektiv.
	 */
	public static function pressingSynergyScore(SimulationTeam $team) {
		$avgPress = ($team->pressDef + $team->pressMid + $team->pressAtt) / 3.0;
		$score = 0;
		$ratings = self::getTeamFormationRatings($team);
		$structure = self::getTeamFormationStructure($team);
		if ($avgPress >= 1.6 && $team->tacticDef === 'deep_line') {
			$score -= 8;
		}
		if ($team->tacticDef === 'high_line' && $avgPress >= 1.6) {
			$score += 4;
		}
		$p = self::_setupParts($team->setup);
		if ((int) $p[0] === 3 && $team->tacticDef === 'high_line' && $avgPress >= 1.4) {
			$score += 3;
		}
		$score += ((int) $structure['pressing_structure'] - 6) * 0.8;
		$freshSum = 0.0; $freshCount = 0;
		foreach ($team->positionsAndPlayers as $players) {
			foreach ($players as $player) { $freshSum += (float) $player->strengthFreshness; $freshCount++; }
		}
		$avgFresh = $freshCount ? $freshSum / $freshCount : 70.0;
		if ($avgPress >= 1.6 && $avgFresh < 60) $score -= min(5, (60 - $avgFresh) / 5.0);
		$strikers = isset($team->positionsAndPlayers[PLAYER_POSITION_STRIKER]) ? count($team->positionsAndPlayers[PLAYER_POSITION_STRIKER]) : max(0, (int) $p[2]);
		if ($avgPress <= 0.35 && $strikers >= 3) {
			$score -= 6;
		}
		$score += max(-2, min(2, (int) $ratings['control'] - 6));
		return max(-10, min(10, $score));
	}

	/**
	 * Formation Match-Up: eigener Angriffsdruck vs. gegnerische Defensive.
	 * Berücksichtigt auch Mittelfeld-Dichte: offenes Mittelfeld (z. B. 4-2-4 vs 4-5-1) = Nachteil.
	 */
	public static function formationMatchupModifier(SimulationTeam $self, SimulationTeam $opponent) {
		$diff = self::offensiveLoad($self->setup) - self::defensiveLoad($opponent->setup);
		$selfRatings = self::getTeamFormationRatings($self);
		$oppRatings = self::getTeamFormationRatings($opponent);
		$ratingDelta = (($selfRatings['offense'] + $selfRatings['control']) - ($oppRatings['defense'] + (11 - $oppRatings['risk']))) * 0.7;
		$midfieldDelta = self::midfieldMatchupDelta($self, $opponent);
		$midfieldBonus = $midfieldDelta * 1.5;
		$selfStructure = self::getTeamFormationStructure($self);
		$oppStructure = self::getTeamFormationStructure($opponent);
		$widthEdge = ($selfStructure['width'] - $oppStructure['wing_protection']) * 0.55;
		$centerEdge = ($selfStructure['central_density'] - $oppStructure['central_density']) * 0.45;
		$boxEdge = ($selfStructure['box_occupation'] - $oppStructure['rest_defense']) * 0.45;
		$buildPressEdge = ($selfStructure['buildup_stability'] - $oppStructure['pressing_structure']) * 0.35;
		$counterEdge = 0.0;
		if ($self->tacticAtt === 'counter') {
			$counterEdge = ($selfStructure['counter_potential'] + $oppRatings['risk'] - $oppStructure['rest_defense'] - 5) * 0.55;
		}
		return max(-12, min(12, $diff * 0.8 + $ratingDelta + $midfieldBonus * 0.65
			+ $widthEdge + $centerEdge + $boxEdge + $buildPressEdge + $counterEdge));
	}

	private static function playerPaAverage(SimulationPlayer $player, array $keys, $fallback) {
		if (!class_exists('PlayerAttributeDefinitionService') || !is_array($player->paSlots)) {
			return (float) $fallback;
		}
		$defs = PlayerAttributeDefinitionService::getSlotDefinitions($player->mainPosition);
		$sum = 0.0;
		$count = 0;
		foreach ($defs as $idx => $def) {
			$key = isset($def['key']) ? (string) $def['key'] : '';
			if (in_array($key, $keys, true) && isset($player->paSlots[$idx])) {
				$sum += (float) $player->paSlots[$idx];
				$count++;
			}
		}
		return $count > 0 ? $sum / $count : (float) $fallback;
	}

	private static function fitBonusFromAverage($avg, $weight) {
		return max(-$weight, min($weight, (((float) $avg - 50.0) / 50.0) * $weight));
	}

	/**
	 * Einfache Positions-Taktik-Passung (0..1).
	 */
	public static function playerTacticFit(SimulationPlayer $player) {
		$team = $player->team;
		$score = 0.5;

		if ($player->position === PLAYER_POSITION_DEFENCE) {
			if ($team->tacticDef === 'high_line' || $team->tacticDef === 'offside_trap') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('schnelligkeit', 'tempo', 'stellungsspiel', 'antizipation', 'uebersicht', 'spielintelligenz'), ($player->strengthStamina + $player->strengthTech) / 2), 0.14);
			}
			if ($team->tacticDef === 'man_marking') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('zweikampf', 'tackling', 'stellungsspiel', 'konzentration', 'robustheit'), $player->strength), 0.11);
			}
		} elseif ($player->position === PLAYER_POSITION_MIDFIELD) {
			if ($team->tacticMid === 'short_passing' || $team->tacticMid === 'center_play') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('technik', 'passspiel', 'passspiel_kurz', 'passspiel_sicher', 'ballkontrolle', 'kreativitaet', 'uebersicht', 'spielintelligenz', 'steilpaesse'), $player->strengthTech), 0.15);
			}
			if ($team->tacticMid === 'long_balls') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('passspiel_lang', 'uebersicht', 'kopfballspiel', 'ballannahme'), ($player->strength + $player->strengthTech) / 2), 0.11);
			}
			if ($team->tacticMid === 'wing_play' || $team->tacticMid === 'wide_play') {
				if (in_array($player->mainPosition, array('LM', 'RM', 'LS', 'RS'), true)) {
					$score += 0.12;
				}
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('schnelligkeit', 'tempo', 'flanken', 'dribbling', 'ausdauer', 'rueckwaertsarbeit'), ($player->strengthStamina + $player->strengthTech) / 2), 0.10);
			}
			if ($team->tacticMid === 'overload') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('ausdauer', 'laufstaerke', 'entscheidungsfreude', 'technik', 'passspiel'), ($player->strengthStamina + $player->strengthTech) / 2), 0.09);
			}
		} elseif ($player->position === PLAYER_POSITION_STRIKER) {
			if ($team->tacticAtt === 'counter') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('tempo', 'schnelligkeit', 'antritt', 'beweglichkeit', 'abschluss', 'ballkontrolle'), ($player->strengthStamina + $player->strengthTech) / 2), 0.12);
			}
			if ($team->tacticAtt === 'long_shots') {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('abschluss_distanz', 'schusskraft', 'technik', 'abschluss'), $player->strengthTech), 0.10);
			}
			if ($team->tacticAtt === 'wings') {
				if (in_array($player->mainPosition, array('LS', 'RS', 'LM', 'RM'), true)) {
					$score += 0.1;
				}
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('tempo', 'schnelligkeit', 'flanken', 'flanken_hineinziehen', 'flanken_schuss_distanz', 'dribbling'), ($player->strengthStamina + $player->strengthTech) / 2), 0.10);
			}
			// Attack tactics use "center"; "center_play" belongs to midfield.
			// Accept the old value as well so historic saved tactics retain their fit.
			if (in_array((string) $team->tacticAtt, array('center', 'center_play'), true)) {
				$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('technik', 'ballannahme', 'positionierung', 'spielwitz', 'uebersicht', 'abschluss'), $player->strengthTech), 0.10);
			}
		}

		$avgPress = ($team->pressDef + $team->pressMid + $team->pressAtt) / 3.0;
		$goaliePos = defined('PLAYER_POSITION_GOALY') ? PLAYER_POSITION_GOALY : 'Torwart';
		if ($avgPress >= 1.6 && $player->position !== $goaliePos) {
			$score += self::fitBonusFromAverage(self::playerPaAverage($player, array('ausdauer', 'antritt', 'tempo', 'schnelligkeit', 'balleroberung', 'zweikampf', 'rueckwaertsarbeit', 'laufstaerke'), $player->strengthStamina), 0.12);
		}

		return max(0.15, min(0.95, $score));
	}

	/**
	 * Multiplikator für Gesamtstärke eines Spielers (Gewichtung wie spezifiziert, vereinfacht).
	 */
	public static function getPlayerStrengthMultiplier(SimulationPlayer $player, SimulationMatch $match) {
		if ($player->team->noFormationSet) {
			return 1.0;
		}
		$opponent = ($player->team->id === $match->homeTeam->id) ? $match->guestTeam : $match->homeTeam;

		$fit = self::playerTacticFit($player);
		$formationBonus = self::formationMatchupModifier($player->team, $opponent) / 100.0 * 0.25;
		$pressingBonus = self::pressingSynergyScore($player->team) / 100.0 * 0.20;
		$moraleBonus = ($player->team->morale > 0) ? ($player->team->morale / 100.0) * 0.10 * 0.5 : 0;
		$ratings = self::getTeamFormationRatings($player->team);
		$opponentRatings = self::getTeamFormationRatings($opponent);
		$controlEdge = ((int) $ratings['control'] - (int) $opponentRatings['control']) / 100.0;
		$riskEdge = ((int) $ratings['risk'] - (int) $opponentRatings['risk']) / 100.0;
		$styleBonus = $controlEdge * 0.06 - $riskEdge * 0.04;
		if ($player->position === PLAYER_POSITION_STRIKER) {
			$styleBonus += ((int) $ratings['offense'] - 6) / 100.0 * 0.06;
		} elseif ($player->position === PLAYER_POSITION_DEFENCE) {
			$styleBonus += ((int) $ratings['defense'] - 6) / 100.0 * 0.06;
			$btSupport = self::backThreeStructuralSupport($player->team->setup);
			if ($btSupport > 0) {
				$styleBonus += min(0.04, $btSupport * 0.028);
			}
		} elseif ($player->position === PLAYER_POSITION_MIDFIELD) {
			$styleBonus += ((int) $ratings['control'] - 6) / 100.0 * 0.05;
			$btSupport = self::backThreeStructuralSupport($player->team->setup);
			if ($btSupport >= 0.75 && in_array($player->mainPosition, array('LM', 'RM', 'DM'), true)) {
				$styleBonus += min(0.03, $btSupport * 0.02);
			}
		}

		$attrPart = ($fit - 0.5) * 0.70;
		$analystBonusPct = isset($player->team->analystBonusPct) ? (float) $player->team->analystBonusPct : 0.0;
		// Staff analyst provides a small match-performance edge.
		$analystBonus = ($analystBonusPct / 100.0) * 0.15;
		$trainBonus = 0.0;
		$offBonus = isset($player->team->trainingAttackStrengthBonus) ? (float) $player->team->trainingAttackStrengthBonus : 0.0;
		$defBonus = isset($player->team->trainingDefenseStrengthBonus) ? (float) $player->team->trainingDefenseStrengthBonus : 0.0;
		$midBonus = isset($player->team->trainingMidStrengthBonus) ? (float) $player->team->trainingMidStrengthBonus : 0.0;
		if ($player->position === PLAYER_POSITION_STRIKER) {
			$trainBonus += $offBonus / 100.0;
			$trainBonus += ($midBonus / 100.0) * 0.5;
		} elseif ($player->position === PLAYER_POSITION_DEFENCE) {
			$trainBonus += $defBonus / 100.0;
			$trainBonus += ($midBonus / 100.0) * 0.4;
		} elseif ($player->position === PLAYER_POSITION_MIDFIELD) {
			$trainBonus += ($midBonus / 100.0);
			$trainBonus += ($offBonus / 100.0) * 0.2;
			$trainBonus += ($defBonus / 100.0) * 0.2;
		} else {
			$trainBonus += ($midBonus / 100.0) * 0.35;
		}

		$freshDelta = isset($player->team->trainingFreshnessDelta) ? (float) $player->team->trainingFreshnessDelta : 0.0;
		$fitDelta = isset($player->team->trainingFitnessDelta) ? (float) $player->team->trainingFitnessDelta : 0.0;
		$effectiveFreshness = max(0.0, min(100.0, (float) $player->strengthFreshness + $freshDelta));
		$freshMod = 1.0;
		if ($effectiveFreshness < 30.0) {
			$freshMod = 0.75;
		} elseif ($effectiveFreshness < 50.0) {
			$freshMod = 0.85;
		} elseif ($effectiveFreshness < 70.0) {
			$freshMod = 0.93;
		} elseif ($effectiveFreshness < 90.0) {
			$freshMod = 0.97;
		}

		$fitMod = 1.0;
		if ((int) $match->minute >= 46) {
			$effectiveStamina = max(0.0, min(100.0, (float) $player->strengthStamina + $fitDelta));
			if ($effectiveStamina < 40.0) {
				$fitMod = 0.85;
			} elseif ($effectiveStamina < 60.0) {
				$fitMod = 0.92;
			} elseif ($effectiveStamina <= 80.0) {
				$fitMod = 0.97;
			}
		}
		$announcerBonus = 0.0;
		if ($player->team->id === $match->homeTeam->id) {
			$announcerBonusPct = isset($player->team->announcerHomeBonusPct) ? (float) $player->team->announcerHomeBonusPct : 0.0;
			$announcerBonus = ($announcerBonusPct / 100.0) * 0.12;
		}
		$combined = 1.0 + 0.35 * $attrPart + $formationBonus + $pressingBonus + $moraleBonus + $styleBonus + $analystBonus + $announcerBonus + $trainBonus;
		$combined *= $freshMod;
		$combined *= $fitMod;
		$noise = (SimulationHelper::getMagicNumber(-100, 100) / 100.0) * 0.05;

		return max(0.88, min(1.12, $combined + $noise));
	}
}
