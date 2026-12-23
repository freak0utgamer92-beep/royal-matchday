<?php

/**
 * Visuelle Aufstellung (Spielfeld-Nodes) für Spielbericht Profi + Jugend.
 */
class MatchPitchReportService {

	/**
	 * Jugend: Slot-Reihenfolge = playernumber (1–11).
	 *
	 * @param array $lineupPlayers
	 * @return array
	 */
	public static function orderYouthLineupByPlayernumber(array $lineupPlayers) {
		$lineupPlayers = array_values($lineupPlayers);
		usort($lineupPlayers, function ($a, $b) {
			$na = isset($a['playernumber']) ? (int) $a['playernumber'] : 99;
			$nb = isset($b['playernumber']) ? (int) $b['playernumber'] : 99;
			if ($na !== $nb) {
				return $na - $nb;
			}
			return (int) $a['id'] - (int) $b['id'];
		});
		return $lineupPlayers;
	}

	/**
	 * @param array $formation Zeile aus `aufstellung` oder leer
	 * @param array $lineupPlayers Startelf (max. 11)
	 * @return array
	 */
	public static function orderLineupFromFormationTable(array $formation, array $lineupPlayers, $strictStartingEleven = false, $presetId = '') {
		$byId = array();
		foreach ($lineupPlayers as $p) {
			$byId[(int) $p['id']] = $p;
		}
		$ordered = array();
		if (count($formation)) {
			for ($i = 1; $i <= 11; $i++) {
				$pid = self::formationIntAt($formation, 'spieler' . $i);
				if ($pid < 1) {
					$pid = self::formationIntAt($formation, 'player' . $i);
				}
				if ($pid > 0 && isset($byId[$pid])) {
					$ordered[] = $byId[$pid];
					unset($byId[$pid]);
				}
			}
		}
		if (!$strictStartingEleven && count($byId)) {
			$rest = array_values($byId);
			$rest = self::fallbackLineupOrder($rest);
			foreach ($rest as $p) {
				$ordered[] = $p;
			}
		}
		$presetId = trim((string) $presetId);
		if (!strlen($presetId)) {
			$presetId = self::extractPresetFromFormation($formation);
		}
		// Spielbericht: strikt spieler1..11 — keine Neuverteilung nach Positionscodes (verursacht LA/ST-Vertauschung).
		if ($strictStartingEleven) {
			return $ordered;
		}
		if (count($ordered) > 0 && strlen($presetId) && class_exists('TacticalSystemService')
				&& TacticalSystemService::isValidPreset($presetId)) {
			$aligned = self::alignOrderedLineupToPresetSlotPositions($formation, $ordered, $presetId);
			if (count($aligned) === count($ordered)) {
				return $aligned;
			}
		}
		return $ordered;
	}

	/**
	 * Fehlende Startelf-Slots aus Teilnehmern auffüllen (häufig bei neuen Formationen / unvollständiger aufstellung).
	 *
	 * @param array<int,array<string,mixed>> $ordered
	 * @param array<int,array<string,mixed>> $pool
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Fehlende spieler1..11 in der Aufstellungszeile füllen (Slots bleiben erhalten).
	 *
	 * @param array<string,mixed> $formation
	 * @param array<int,array<string,mixed>> $pool
	 * @return array<string,mixed>
	 */
	public static function fillFormationStartingSlots(array $formation, array $pool) {
		$byId = array();
		foreach ($pool as $p) {
			$id = (int) ($p['id'] ?? 0);
			if ($id > 0) {
				$byId[$id] = $p;
			}
		}
		$used = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$key = 'spieler' . $slot;
			$pid = self::formationIntAt($formation, $key);
			if ($pid < 1) {
				$pid = self::formationIntAt($formation, 'player' . $slot);
			}
			if ($pid > 0 && isset($byId[$pid])) {
				$used[$pid] = true;
				$formation[$key] = (string) $pid;
				continue;
			}
			$best = null;
			$bestMin = -1;
			foreach ($pool as $p) {
				$id = (int) ($p['id'] ?? 0);
				if ($id < 1 || isset($used[$id])) {
					continue;
				}
				$status = (string) ($p['playstatus'] ?? $p['feld'] ?? '');
				if ($status === 'Ersatzbank') {
					continue;
				}
				$mp = (int) ($p['minutesPlayed'] ?? $p['minuten_gespielt'] ?? 0);
				if ($best === null || $mp > $bestMin) {
					$best = $p;
					$bestMin = $mp;
				}
			}
			if ($best !== null) {
				$bid = (int) ($best['id'] ?? 0);
				$formation[$key] = (string) $bid;
				$used[$bid] = true;
			}
		}
		return $formation;
	}

	/**
	 * @param array<string,mixed> $formation
	 * @param array<int,array<string,mixed>> $pool
	 * @return array<int,array<string,mixed>>
	 */
	public static function orderLineupByFormationSlots(array $formation, array $pool) {
		$byId = array();
		foreach ($pool as $p) {
			$id = (int) ($p['id'] ?? 0);
			if ($id > 0) {
				$byId[$id] = $p;
			}
		}
		$ordered = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$pid = self::formationIntAt($formation, 'spieler' . $slot);
			if ($pid < 1) {
				$pid = self::formationIntAt($formation, 'player' . $slot);
			}
			if ($pid > 0 && isset($byId[$pid])) {
				$ordered[] = $byId[$pid];
			}
		}
		return $ordered;
	}

	/**
	 * Plausible Laufdistanz für Anzeige/Speicherung (m), abhängig von Spielminuten.
	 */
	public static function sanitizeRunDistanceMeters($runDistanceM, $minutesPlayed) {
		$m = max(0, (int) $runDistanceM);
		$min = max(0, (int) $minutesPlayed);
		if ($min < 1) {
			return 0;
		}
		$cap = max(1800, min(13500, (int) round($min * 150)));
		if ($m > $cap) {
			$est = (int) round($min * 108);
			return max(0, min($cap, $est));
		}
		return $m;
	}

	/**
	 * Startelf für Spielbericht: Spieler an Preset-Slot (MS, LS, RS …) über spielerN_position,
	 * nicht nur spieler1..11 — behebt vertauschte Stürmer in alten/fehlerhaften Aufstellungen.
	 *
	 * @param array $formation
	 * @param array $orderedLineup bereits aus spieler1..11
	 * @param string $presetId
	 * @return array
	 */
	public static function alignOrderedLineupToPresetSlotPositions(array $formation, array $orderedLineup, $presetId) {
		$presetId = TacticalSystemService::canonicalPresetId(trim((string) $presetId));
		$slotOrder = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		$pool = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = self::formationIntAt($formation, 'spieler' . $i);
			if ($pid < 1) {
				$pid = self::formationIntAt($formation, 'player' . $i);
			}
			if ($pid < 1) {
				continue;
			}
			$player = null;
			foreach ($orderedLineup as $p) {
				if ((int) $p['id'] === $pid) {
					$player = $p;
					break;
				}
			}
			if (!$player) {
				continue;
			}
			$pos = self::normalizeSlotPositionForPitch(self::formationPositionAt($formation, $i));
			$pool[] = array('player' => $player, 'pos' => $pos);
		}
		if (!count($pool)) {
			return $orderedLineup;
		}
		$aligned = array();
		$used = array();
		foreach ($slotOrder as $expected) {
			$expected = self::normalizeSlotPositionForPitch($expected);
			$pick = -1;
			for ($j = 0; $j < count($pool); $j++) {
				if (isset($used[$j])) {
					continue;
				}
				if (strlen($expected) && $pool[$j]['pos'] === $expected) {
					$pick = $j;
					break;
				}
			}
			if ($pick < 0) {
				for ($j = 0; $j < count($pool); $j++) {
					if (!isset($used[$j])) {
						$pick = $j;
						break;
					}
				}
			}
			if ($pick < 0) {
				continue;
			}
			$used[$pick] = true;
			$aligned[] = $pool[$pick]['player'];
		}
		return count($aligned) === count($orderedLineup) ? $aligned : $orderedLineup;
	}

	/**
	 * Nur Ersatzspieler, die nicht eingewechselt wurden (ganzes Spiel auf der Bank).
	 *
	 * @param array $benchPlayers Reihenfolge wie Aufstellung (ersatz1..9)
	 * @param array $substitutionTimeline buildSubstitutionTimeline()
	 * @return array
	 */
	public static function filterBenchPlayersNotSubstitutedIn(array $benchPlayers, array $substitutionTimeline) {
		$subInIds = array();
		foreach ($substitutionTimeline as $ev) {
			$inId = isset($ev['in_id']) ? (int) $ev['in_id'] : 0;
			if ($inId > 0) {
				$subInIds[$inId] = true;
			}
		}
		$out = array();
		foreach ($benchPlayers as $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id < 1 || isset($subInIds[$id])) {
				continue;
			}
			if (!empty($p['isSubstituteIn'])) {
				continue;
			}
			$mp = isset($p['minutesPlayed']) ? (int) $p['minutesPlayed'] : 0;
			if ($mp > 0) {
				continue;
			}
			$out[] = $p;
		}
		return $out;
	}

	/**
	 * Spielbericht: Startelf-Slots aus gespeicherter Aufstellung, keine Preset-Neuverteilung.
	 *
	 * @param array $orderedLineup genau spieler1..11 (strikt)
	 * @param string $side home|guest
	 * @param string $preset
	 * @param array $formation Zeile aus aufstellung
	 * @return array
	 */
	public static function buildSlotNodesForMatchReport(array $orderedLineup, $side, $preset, array $formation) {
		$preset = trim((string) $preset);
		$presetForLayout = self::extractPresetFromFormation($formation);
		if ($presetForLayout === '' && strlen($preset)) {
			$presetForLayout = $preset;
		}
		$effectivePreset = $presetForLayout !== '' ? $presetForLayout : $preset;
		if (strlen($effectivePreset) && class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($effectivePreset)) {
			$effectivePreset = TacticalSystemService::canonicalPresetId($effectivePreset);
		}
		return self::buildSlotNodesFromFormationSlotsByPlayerSlot(
			$orderedLineup,
			$formation,
			$effectivePreset !== '' ? $effectivePreset : 'f442'
		);
	}

	/**
	 * Spielbericht: Spieler strikt pro Slot (spieler1..11), Koordinaten aus spielerN_position.
	 * Verhindert LA/MS-Vertauschung, wenn orderedLineup nicht dem Slot-Index entspricht.
	 *
	 * @param array $orderedLineup
	 * @param array $formation
	 * @param string $presetId
	 * @return array<int, array{player:array, x:float, y:float, code:string, slot:int}>
	 */
	private static function buildSlotNodesFromFormationSlotsByPlayerSlot(array $orderedLineup, array $formation, $presetId) {
		$byId = array();
		foreach ($orderedLineup as $p) {
			if (!is_array($p)) {
				continue;
			}
			$id = (int) ($p['id'] ?? 0);
			if ($id > 0) {
				$byId[$id] = $p;
			}
		}
		$codes = self::resolvePitchCodesForMatchReport($orderedLineup, $formation, $presetId);
		$coords = self::coordsForCodes($codes, false);
		$out = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$idx = $slot - 1;
			$pid = self::formationIntAt($formation, 'spieler' . $slot);
			if ($pid < 1) {
				$pid = self::formationIntAt($formation, 'player' . $slot);
			}
			if ($pid < 1 || !isset($byId[$pid])) {
				if (isset($orderedLineup[$idx]) && is_array($orderedLineup[$idx])) {
					$player = $orderedLineup[$idx];
				} else {
					continue;
				}
			} else {
				$player = $byId[$pid];
			}
			$code = isset($codes[$idx]) ? (string) $codes[$idx] : 'ZM';
			$xy = isset($coords[$idx]) ? $coords[$idx] : array(50.0, 50.0);
			$player['calculation_position_main'] = isset($player['position_main'])
				? (string) $player['position_main']
				: '';
			$player['match_position_main'] = $code;
			$player['position_main'] = $code;
			$out[] = array(
				'player' => $player,
				'x' => (float) $xy[0],
				'y' => (float) $xy[1],
				'code' => $code,
				'slot' => $slot,
			);
		}
		return $out;
	}

	/**
	 * Spielbericht: Koordinaten strikt nach Preset-Slot (spieler1..11), wie formation_base.twig —
	 * nicht aus spielerN_position (alte/fehlerhafte Werte vertauschen sonst LS/MS/RS im Sturm).
	 *
	 * @param array $orderedLineup
	 * @param array $formation
	 * @param string $presetId
	 * @return array<int, array{player:array, x:float, y:float, code:string, slot:int}>
	 */
	private static function buildSlotNodesFromPresetFormationSlots(array $orderedLineup, array $formation, $presetId) {
		$presetId = trim((string) $presetId);
		if (!strlen($presetId) || !class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($presetId)) {
			return self::buildSlotNodesFromFormationSlots($orderedLineup, $formation, $presetId);
		}
		$presetId = TacticalSystemService::canonicalPresetId($presetId);
		$slotKeys = self::getMainPositionKeysForPreset($presetId);
		if (count($slotKeys) !== 11) {
			return self::buildSlotNodesFromFormationSlots($orderedLineup, $formation, $presetId);
		}
		$byId = array();
		foreach ($orderedLineup as $p) {
			$id = (int) ($p['id'] ?? 0);
			if ($id > 0) {
				$byId[$id] = $p;
			}
		}
		$labelCodes = self::resolvePositionCodesForLineup($orderedLineup, $presetId, $formation);
		$out = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$idx = $slot - 1;
			$player = null;
			if (isset($orderedLineup[$idx]) && is_array($orderedLineup[$idx])) {
				$player = $orderedLineup[$idx];
			} else {
				$pid = self::formationIntAt($formation, 'spieler' . $slot);
				if ($pid < 1) {
					$pid = self::formationIntAt($formation, 'player' . $slot);
				}
				if ($pid > 0 && isset($byId[$pid])) {
					$player = $byId[$pid];
				}
			}
			if (!$player) {
				continue;
			}
			$mainKey = isset($slotKeys[$idx]) ? (string) $slotKeys[$idx] : 'ZM';
			$xy = self::coordsFromMainPositionKey($mainKey);
			$short = strtoupper(trim(explode('.', $mainKey)[0]));
			$code = isset($labelCodes[$idx]) && strlen((string) $labelCodes[$idx]) ? (string) $labelCodes[$idx] : $short;
			$out[] = array(
				'player' => $player,
				'x' => (float) $xy[0],
				'y' => (float) $xy[1],
				'code' => $code,
				'slot' => $slot,
			);
		}
		return $out;
	}

	/**
	 * Ersatzbank in Aufstellungs-Reihenfolge (ersatz1..9 / bench1..9).
	 *
	 * @param array $formation
	 * @param array $players alle Teilnehmer (Startelf + Bank + eingewechselt)
	 * @return array
	 */
	public static function orderBenchFromFormationTable(array $formation, array $players) {
		$byId = array();
		foreach ($players as $p) {
			$byId[(int) $p['id']] = $p;
		}
		$ordered = array();
		if (count($formation)) {
			for ($i = 1; $i <= 9; $i++) {
				$pid = self::formationIntAt($formation, 'ersatz' . $i);
				if ($pid < 1) {
					$pid = self::formationIntAt($formation, 'bench' . $i);
				}
				if ($pid > 0 && isset($byId[$pid])) {
					$ordered[] = $byId[$pid];
					unset($byId[$pid]);
				}
			}
		}
		if (count($byId)) {
			$rest = self::fallbackLineupOrder(array_values($byId));
			foreach ($rest as $p) {
				$ordered[] = $p;
			}
		}
		return $ordered;
	}

	/**
	 * Bank aus Aufstellung mit Spielbericht-Daten zusammenführen (volle Bank wie auf Aufstellungsseite).
	 *
	 * @param array $formation
	 * @param array $benchFromReport aus spiel_berechnung (feld = Ersatzbank + eingewechselt)
	 * @param array $allPlayers Startelf + Bank + eingewechselt
	 * @return array
	 */
	public static function mergeReportBenchWithFormation(array $formation, array $benchFromReport, array $allPlayers) {
		$fromFormation = self::orderBenchFromFormationTable($formation, $allPlayers);
		if (!count($fromFormation)) {
			return $benchFromReport;
		}
		$seen = array();
		$out = array();
		foreach ($fromFormation as $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id < 1 || isset($seen[$id])) {
				continue;
			}
			$out[] = $p;
			$seen[$id] = true;
		}
		foreach ($benchFromReport as $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id < 1 || isset($seen[$id])) {
				continue;
			}
			$out[] = $p;
			$seen[$id] = true;
		}
		return $out;
	}

	/**
	 * Wechsel-Metadaten (Minute, Gegenpart) an Spielerzeilen hängen.
	 *
	 * @param array $players Liste von Spieler-Arrays (wird in-place angereichert)
	 * @param array $timeline buildSubstitutionTimeline()
	 */
	public static function enrichPlayersWithSubstitutionTimeline(array &$players, array $timeline) {
		if (!count($players) || !count($timeline)) {
			return;
		}
		$byId = array();
		foreach ($players as $idx => $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id > 0) {
				$byId[$id] = $idx;
			}
		}
		foreach ($timeline as $ev) {
			$oid = isset($ev['out_id']) ? (int) $ev['out_id'] : 0;
			$iid = isset($ev['in_id']) ? (int) $ev['in_id'] : 0;
			$minute = isset($ev['minute']) ? (int) $ev['minute'] : 0;
			if ($minute < 1 || $oid < 1 || $iid < 1) {
				continue;
			}
			$outName = isset($ev['out_name']) ? (string) $ev['out_name'] : '';
			$inName = isset($ev['in_name']) ? (string) $ev['in_name'] : '';
			if (isset($byId[$oid])) {
				$idx = $byId[$oid];
				$players[$idx]['substituteOutMinute'] = $minute;
				$players[$idx]['substituteOutForId'] = $iid;
				$players[$idx]['substituteOutForName'] = strlen($inName) ? $inName : ('#' . $iid);
				if (isset($ev['in_player']['grade'])) {
					$players[$idx]['substituteOutForGrade'] = (float) $ev['in_player']['grade'];
				} elseif (isset($byId[$iid]) && isset($players[$byId[$iid]]['grade'])) {
					$players[$idx]['substituteOutForGrade'] = (float) $players[$byId[$iid]]['grade'];
				}
			}
			if (isset($byId[$iid])) {
				$idx = $byId[$iid];
				$players[$idx]['isSubstituteIn'] = true;
				$players[$idx]['substituteInMinute'] = $minute;
				$players[$idx]['substituteInForId'] = $oid;
				$players[$idx]['substituteInForName'] = strlen($outName) ? $outName : ('#' . $oid);
				if (isset($ev['out_player']['grade'])) {
					$players[$idx]['substituteInForGrade'] = (float) $ev['out_player']['grade'];
				} elseif (isset($byId[$oid]) && isset($players[$byId[$oid]]['grade'])) {
					$players[$idx]['substituteInForGrade'] = (float) $players[$byId[$oid]]['grade'];
				}
			}
		}
	}

	/**
	 * @param array $timeline
	 * @param array $players
	 * @return array
	 */
	/**
	 * Entfernt unmögliche Wechselzeilen (z. B. gleicher Einwechselspieler zweimal, weil ein
	 * geplanter Wechsel in der DB blieb, obwohl der Spieler schon früher kam).
	 *
	 * @param array $timeline buildSubstitutionTimeline()
	 * @return array
	 */
	public static function sanitizeExecutedSubstitutionTimeline(array $timeline) {
		if (!count($timeline)) {
			return $timeline;
		}
		$usedOut = array();
		$usedIn = array();
		$out = array();
		foreach ($timeline as $ev) {
			$oid = isset($ev['out_id']) ? (int) $ev['out_id'] : 0;
			$iid = isset($ev['in_id']) ? (int) $ev['in_id'] : 0;
			$minute = isset($ev['minute']) ? (int) $ev['minute'] : 0;
			if ($oid < 1 || $iid < 1 || $minute < 1 || $minute > 125) {
				continue;
			}
			if (isset($usedOut[$oid]) || isset($usedIn[$iid])) {
				continue;
			}
			$usedOut[$oid] = true;
			$usedIn[$iid] = true;
			$out[] = $ev;
		}
		return $out;
	}

	public static function attachPlayersToSubstitutionTimeline(array $timeline, array $players) {
		if (!count($timeline)) {
			return $timeline;
		}
		$byId = array();
		foreach ($players as $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id > 0) {
				$byId[$id] = $p;
			}
		}
		foreach ($timeline as $i => $ev) {
			$oid = isset($ev['out_id']) ? (int) $ev['out_id'] : 0;
			$iid = isset($ev['in_id']) ? (int) $ev['in_id'] : 0;
			if ($oid > 0 && isset($byId[$oid])) {
				$timeline[$i]['out_player'] = $byId[$oid];
			}
			if ($iid > 0 && isset($byId[$iid])) {
				$timeline[$i]['in_player'] = $byId[$iid];
			}
		}
		return $timeline;
	}

	/**
	 * @param array $formation Profi aufstellung
	 * @param string $setupFallback z. B. Wert aus spiel.home_setup / gast_setup (Setup-Zeichenkette wie bei SimulationStateHelper)
	 * @return string gültiges Preset oder '' (reine Slot-Positionen) oder Fallback f442
	 */
	public static function resolvePresetForProSide(array $formation, $setupFallback = '') {
		$p = '';
		foreach (array('formation_preset', 'FORMATION_PRESET', 'Formation_Preset') as $k) {
			if (isset($formation[$k])) {
				$p = trim((string) $formation[$k]);
				if (strlen($p)) {
					break;
				}
			}
		}
		if (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($p)) {
			return TacticalSystemService::canonicalPresetId($p);
		}
		$inferred = self::inferPresetFromFormationSlotPositions($formation, $setupFallback);
		if ($inferred !== '') {
			return $inferred;
		}
		// Gespeichertes Spiel: Setup in spiel.home_setup/gast_setup (nicht Preset-ID!)
		if (class_exists('TacticalSystemService')) {
			$fromSetup = TacticalSystemService::presetIdFromSetupString($setupFallback);
			if ($fromSetup !== '' && TacticalSystemService::isValidPreset($fromSetup)) {
				return TacticalSystemService::canonicalPresetId($fromSetup);
			}
		}
		return 'f442';
	}

	/**
	 * Bei gleicher Setup-Zeichenkette (z. B. 4-2-0-3-1-0): f4231 vs f4231_2 anhand gespeicherter Slot-Positionen.
	 */
	public static function inferPresetFromFormationSlotPositions(array $formation, $setupFallback = '') {
		if (!class_exists('TacticalSystemService')) {
			return '';
		}
		$setup = trim((string) $setupFallback);
		if ($setup === '' && isset($formation['setup'])) {
			$setup = trim((string) $formation['setup']);
		}
		$candidates = ($setup !== '') ? TacticalSystemService::presetIdsForSetupString($setup) : array();
		if (count($candidates) < 2) {
			return '';
		}
		$codes = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$c = self::normalizeSlotPositionForPitch(self::formationPositionAt($formation, $slot));
			if ($c !== '') {
				$codes[] = $c;
			}
		}
		if (!count($codes)) {
			return '';
		}
		$hasWideAm = in_array('LM', $codes, true) || in_array('RM', $codes, true);
		$hasTripleZm = 0;
		foreach ($codes as $c) {
			if ($c === 'ZM') {
				$hasTripleZm++;
			}
		}
		$prefer = array();
		if ($hasWideAm) {
			$prefer = array('f4231_2', 'f4231_3', 'f4213_2', 'f433_2', 'f433_3');
		} elseif ($hasTripleZm >= 3) {
			$prefer = array('f4231', 'f433', 'f31321');
		}
		foreach ($prefer as $pid) {
			if (in_array($pid, $candidates, true) && TacticalSystemService::isValidPreset($pid)) {
				return TacticalSystemService::canonicalPresetId($pid);
			}
		}
		return '';
	}

	/**
	 * Fehlendes oder mehrdeutiges formation_preset aus Vereins-Snapshot der Aufstellungsseite ergänzen.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param array $formation
	 * @param int $teamId
	 * @param string $setupFallback z. B. match_home_setup
	 * @return array
	 */
	public static function enrichFormationPresetFromClubFallback(WebSoccer $websoccer, DbConnection $db, array $formation, $teamId, $setupFallback = '') {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !class_exists('FormationDataService') || !class_exists('TacticalSystemService')) {
			return $formation;
		}
		$stored = self::extractPresetFromFormation($formation);
		$setup = trim((string) $setupFallback);
		if ($setup === '' && isset($formation['setup'])) {
			$setup = trim((string) $formation['setup']);
		}
		$ambiguousSetup = ($setup !== '' && TacticalSystemService::isAmbiguousSetupString($setup));
		$needsFallback = ($stored === '');
		if (!$needsFallback && $ambiguousSetup && strlen($stored) && TacticalSystemService::isValidPreset($stored)) {
			$needsFallback = true;
		}
		if (!$needsFallback) {
			return $formation;
		}
		$snap = FormationDataService::getAutosaveSnapshotFormationForTeamId($websoccer, $db, $teamId);
		$tplPreset = self::extractPresetFromFormation($snap);
		if (strlen($tplPreset) && TacticalSystemService::isValidPreset($tplPreset)) {
			$tplPreset = TacticalSystemService::canonicalPresetId($tplPreset);
			if ($stored === '' || $tplPreset !== TacticalSystemService::canonicalPresetId($stored)) {
				$formation['formation_preset'] = $tplPreset;
			}
			return $formation;
		}
		$last = FormationDataService::getLastUsableFormationForTeamId($websoccer, $db, $teamId);
		$lastPreset = self::extractPresetFromFormation($last);
		if (strlen($lastPreset) && TacticalSystemService::isValidPreset($lastPreset)) {
			$formation['formation_preset'] = TacticalSystemService::canonicalPresetId($lastPreset);
		}
		return $formation;
	}

	/**
	 * True, wenn die Aufstellungszeile keine Startelf-Spieler-IDs enthält (z. B. Zeile fehlt nach Spielende).
	 *
	 * @param array $formation
	 * @return bool
	 */
	public static function needsPitchFormationSnapshot(array $formation) {
		if (!is_array($formation) || !count($formation)) {
			return true;
		}
		for ($i = 1; $i <= 11; $i++) {
			if (self::formationIntAt($formation, 'spieler' . $i) > 0) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Snapshot im Format `aufstellung` aus der (bereits sortierten) Startelf für den Spielbericht.
	 * Wichtig: NICHT aus position_main „Positionen raten“ — das verfälscht nahezu alle Formationen.
	 * Stattdessen: nur Slots + Preset sichern, damit das Raster korrekt bleibt.
	 *
	 * @param array $orderedLineup bis zu 11 Spieler-Zeilen (id, position_main, …)
	 * @param string $presetId optionales Formation-Preset (z. B. f4213)
	 * @return array
	 */
	public static function buildFormationSnapshotFromOrderedLineup(array $orderedLineup, $presetId = '') {
		$formation = array();
		$orderedLineup = array_values($orderedLineup);
		for ($idx = 0; $idx < 11 && $idx < count($orderedLineup); $idx++) {
			$pl = $orderedLineup[$idx];
			$slot = $idx + 1;
			$formation['spieler' . $slot] = isset($pl['id']) ? (int) $pl['id'] : 0;
		}
		$presetId = trim((string) $presetId);
		if (class_exists('TacticalSystemService')) {
			$presetId = TacticalSystemService::canonicalPresetId($presetId);
		}
		$formation['formation_preset'] = (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($presetId))
			? $presetId
			: '';
		return $formation;
	}

	/**
	 * @param array $formation
	 * @return bool
	 */
	private static function formationHasSlotPositionData(array $formation) {
		for ($slot = 1; $slot <= 11; $slot++) {
			if (self::formationPositionAt($formation, $slot) !== '') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lesbare Formation aus Preset (z. B. f442 → „4-4-2“, f4231 → „4-2-3-1“).
	 *
	 * @param string $presetId
	 * @return string
	 */
	public static function formationDisplayLabelFromPreset($presetId) {
		$presetId = trim((string) $presetId);
		if (!class_exists('TacticalSystemService')) {
			return '';
		}
		$presetId = TacticalSystemService::canonicalPresetId($presetId);
		if (!TacticalSystemService::isValidPreset($presetId)) {
			$presetId = 'f442';
		}
		$setup = TacticalSystemService::setupForPreset($presetId);
		$parts = array_map('intval', explode('-', $setup));
		$out = array();
		foreach ($parts as $n) {
			if ($n > 0) {
				$out[] = (string) $n;
			}
		}
		return count($out) ? implode('-', $out) : '';
	}

	/**
	 * Öffentliche Positionscodes fürs Spielfeld / Label (11 Slots, Reihenfolge = Aufstellung spieler1..11 bzw. Jugend-Trikotnr.).
	 *
	 * @param array $orderedLineup
	 * @param string $preset
	 * @param array $formation
	 * @return array
	 */
	public static function getPitchPositionCodes(array $orderedLineup, $preset, array $formation = array()) {
		return self::resolvePositionCodesForLineup($orderedLineup, $preset, $formation);
	}

	/**
	 * Lesbare Formation aus den effektiven Positionscodes (spielberechnung / spielerN_position).
	 * Fallback: leer, wenn sich die Summe nicht schließen lässt.
	 *
	 * @param array $codes 11 Kurzcodes (T, LV, …)
	 * @return string z. B. „4-3-3“, „4-1-4-1“
	 */
	public static function formationDisplayLabelFromPositionCodes(array $codes) {
		$d = 0;
		$dm = 0;
		$m = 0;
		$o = 0;
		$f = 0;
		foreach ($codes as $c) {
			$c = (string) $c;
			if ($c === 'T') {
				continue;
			}
			if (in_array($c, array('LV', 'IV', 'RV', 'LAV', 'RAV', 'LIB', 'AV'), true)) {
				$d++;
			} elseif ($c === 'DM' || $c === 'ZDM') {
				$dm++;
			} elseif (in_array($c, array('LM', 'ZM', 'RM', 'MF'), true)) {
				$m++;
			} elseif ($c === 'OM' || $c === 'ZOM') {
				$o++;
			} elseif (in_array($c, array('LS', 'MS', 'RS', 'LA', 'RA', 'HS', 'ST'), true)) {
				$f++;
			}
		}
		if ($d + $dm + $m + $o + $f !== 10) {
			return '';
		}
		$midSum = $dm + $m + $o;
		// 3-1-4-2 (drei IV, Sechser, Viererreihe MF, Doppelspitze)
		if ($d === 3 && $dm === 1 && $m === 4 && $o === 0 && $f === 2) {
			return '3-1-4-2';
		}
		// 4-1-3-1-1
		if ($d === 4 && $dm === 1 && $m === 3 && $o === 1 && $f === 1) {
			return '4-1-3-1-1';
		}
		// 4-2-1-3 ist in vielen Setups ein eigener Standard (nicht als 4-3-3 „zusammenklappen“).
		if ($d === 4 && $dm === 2 && $o === 1 && $m === 0 && $f === 3) {
			return '4-2-1-3';
		}
		if ($d === 4 && $dm === 2 && ($m + $o) === 3 && $f === 1) {
			return '4-2-3-1';
		}
		if ($d === 4 && $dm === 1 && ($m + $o) === 4 && $f === 1) {
			return '4-1-4-1';
		}
		// 4-2-1-3 (2): 2×ZM + 1×OM + 3 Stürmer — nicht als 4-3-3 zusammenfassen
		if ($d === 4 && $dm === 0 && $m === 2 && $o === 1 && $f === 3) {
			return '4-2-1-3';
		}
		if ($d === 4 && $midSum === 3 && $f === 3 && $o === 0) {
			return '4-3-3';
		}
		if ($d === 4 && $midSum === 3 && $f === 3 && $o >= 1) {
			return '4-2-1-3';
		}
		if ($d === 4 && $midSum === 4 && $f === 2) {
			return '4-4-2';
		}
		if ($d === 4 && $dm === 0 && $m === 4 && $o === 1 && $f === 1) {
			return '4-4-1-1';
		}
		if ($d === 4 && $midSum === 5 && $f === 1) {
			return '4-5-1';
		}
		if ($d === 3 && $midSum === 5 && $f === 2) {
			return '3-5-2';
		}
		if ($d === 5 && $midSum === 3 && $f === 2) {
			return '5-3-2';
		}
		if ($d === 5 && $midSum === 4 && $f === 1) {
			return '5-4-1';
		}
		if ($d === 3 && $midSum === 4 && $f === 3) {
			return '3-4-3';
		}
		if ($d === 3 && $midSum === 4 && $o >= 1 && $f === 2) {
			return '3-4-1-2';
		}
		if ($d === 4 && $midSum === 3 && $f === 2) {
			return '4-3-2-1';
		}
		if ($d >= 3 && $d <= 5 && $midSum >= 1 && $f >= 1 && ($d + $midSum + $f) === 10) {
			return (string) $d . '-' . (string) $midSum . '-' . (string) $f;
		}
		return '';
	}

	/**
	 * Formationstext: zuerst aus effektiven Positionen, sonst Preset-String.
	 *
	 * @param array $orderedLineup
	 * @param string $preset
	 * @param array $formation
	 * @return string
	 */
	public static function formationDisplayLabelFromLineup(array $orderedLineup, $preset, array $formation = array()) {
		$presetFromRow = self::extractPresetFromFormation($formation);
		$effectivePreset = strlen($presetFromRow) ? $presetFromRow : trim((string) $preset);
		if (strlen($effectivePreset) && class_exists('TacticalSystemService')) {
			$pid = TacticalSystemService::canonicalPresetId($effectivePreset);
			if (TacticalSystemService::isValidPreset($pid)) {
				$fromI18n = self::formationLabelFromPresetI18n($pid);
				if ($fromI18n !== '') {
					return $fromI18n;
				}
			}
		}
		$codes = self::resolvePositionCodesForLineup($orderedLineup, $effectivePreset, $formation);
		$fromCodes = self::formationDisplayLabelFromPositionCodes($codes);
		if (strlen($fromCodes)) {
			return $fromCodes;
		}
		return self::formationDisplayLabelFromPreset($effectivePreset);
	}

	/**
	 * @param array $formation
	 * @return string
	 */
	public static function extractPresetFromFormation(array $formation) {
		foreach (array('formation_preset', 'FORMATION_PRESET', 'Formation_Preset') as $k) {
			if (isset($formation[$k])) {
				$p = trim((string) $formation[$k]);
				if (strlen($p)) {
					return $p;
				}
			}
		}
		return '';
	}

	/**
	 * Gleicher Name wie auf der Aufstellungsseite (formation_preset_*_label).
	 *
	 * @param string $presetId
	 * @return string
	 */
	public static function formationLabelFromPresetI18n($presetId) {
		$presetId = trim((string) $presetId);
		if (!strlen($presetId) || !class_exists('TacticalSystemService')) {
			return '';
		}
		$presetId = TacticalSystemService::canonicalPresetId($presetId);
		if (!function_exists('getMessage')) {
			return '';
		}
		$key = 'formation_preset_' . $presetId . '_label';
		$msg = trim(getMessage($key));
		if ($msg === '' || $msg === $key) {
			return '';
		}
		return $msg;
	}

	/**
	 * 11 Slot-Keys wie formation_base.twig data-mainposition (Reihenfolge spieler1..11).
	 *
	 * @param string $presetId
	 * @return array<int,string>
	 */
	public static function getMainPositionKeysForPreset($presetId) {
		$presetId = trim((string) $presetId);
		if (!strlen($presetId) || !class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($presetId)) {
			return array();
		}
		$presetId = TacticalSystemService::canonicalPresetId($presetId);
		// Dieselbe Slot-Reihenfolge wie Aufstellungsseite (#pitch DOM) — nicht die ältere TacticalSystemService-Variante.
		$codes = array();
		if (class_exists('FormationDataService')) {
			$setupStr = TacticalSystemService::setupForPreset($presetId);
			$parts = array_map('intval', explode('-', $setupStr));
			$setupArr = array(
				'defense' => isset($parts[0]) ? $parts[0] : 4,
				'dm' => isset($parts[1]) ? $parts[1] : 0,
				'midfield' => isset($parts[2]) ? $parts[2] : 0,
				'om' => isset($parts[3]) ? $parts[3] : 0,
				'striker' => isset($parts[4]) ? $parts[4] : 1,
				'outsideforward' => isset($parts[5]) ? $parts[5] : 0,
			);
			$codes = FormationDataService::getPitchDomSlotShortCodes($setupArr, $presetId);
		}
		if (count($codes) !== 11) {
			$codes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		}
		$keys = self::expandShortCodesToMainPositionKeys($codes, $presetId);
		if (count($keys) === 11) {
			return $keys;
		}
		return array();
	}

	/**
	 * @param array $codes
	 * @param string $presetId
	 * @return array<int,string>
	 */
	private static function expandShortCodesToMainPositionKeys(array $codes, $presetId) {
		$seen = array();
		$out = array();
		foreach ($codes as $c) {
			$c = (string) $c;
			$n = isset($seen[$c]) ? (int) $seen[$c] : 0;
			$seen[$c] = $n + 1;
			$out[] = self::mainPositionKeyVariant($c, $n);
		}
		return $out;
	}

	/**
	 * @param string $code
	 * @param int $index 0-based duplicate index
	 * @return string
	 */
	private static function mainPositionKeyVariant($code, $index) {
		$code = strtoupper(trim($code));
		if ($code === 'LA') {
			$code = 'LS';
		} elseif ($code === 'RA') {
			$code = 'RS';
		}
		if ($index === 0) {
			if ($code === 'IV') {
				return 'IV.leftPos';
			}
			if ($code === 'DM') {
				return 'DM.leftPos';
			}
			if ($code === 'ZM') {
				return 'ZM.leftPos';
			}
			if ($code === 'OM') {
				return 'OM';
			}
			if ($code === 'MS') {
				return 'MS';
			}
			if ($code === 'LS') {
				return 'LS';
			}
			if ($code === 'RS') {
				return 'RS';
			}
			return $code;
		}
		if ($index === 1) {
			if ($code === 'IV') {
				return 'IV.rightPos';
			}
			if ($code === 'DM') {
				return 'DM.rightPos';
			}
			if ($code === 'ZM') {
				return 'ZM.rightPos';
			}
			if ($code === 'MS') {
				return 'MS.rightPos';
			}
			if ($code === 'LS') {
				return 'RS';
			}
			if ($code === 'RS') {
				return 'LS';
			}
		}
		if ($index === 2 && $code === 'ZM') {
			return 'ZM';
		}
		return $code;
	}

	/**
	 * Koordinaten aus formation.css (Portrait, TW unten) — left%, top%.
	 *
	 * @param string $mainPositionKey
	 * @return array{0:float,1:float}
	 */
	public static function coordsFromMainPositionKey($mainPositionKey) {
		$key = trim((string) $mainPositionKey);
		if ($key === 'LA') {
			$key = 'LS';
		} elseif ($key === 'RA') {
			$key = 'RS';
		}
		// formation.css: bottom-% → top% = 100 - bottom; left aus calc(50% ± px) ≈ Referenzbreite 620px
		static $map = array(
			'T' => array(50, 94),
			'LV' => array(6, 78),
			'RV' => array(84, 78),
			'IV' => array(50, 78),
			'IV.leftPos' => array(34, 78),
			'IV.rightPos' => array(66, 78),
			'IV.leftWing' => array(6, 78),
			'IV.centre' => array(50, 78),
			'IV.rightWing' => array(84, 78),
			'DM' => array(50, 64),
			'DM.leftPos' => array(34, 64),
			'DM.rightPos' => array(66, 64),
			'DM.leftOuterPos' => array(6, 64),
			'DM.rightOuterPos' => array(84, 64),
			'LM' => array(6, 50),
			'RM' => array(84, 50),
			'ZM' => array(50, 50),
			'ZM.leftPos' => array(28, 50),
			'ZM.rightPos' => array(72, 50),
			'ZM.leftOuterPos' => array(18, 50),
			'ZM.rightOuterPos' => array(82, 50),
			'OM' => array(50, 36),
			'OM.leftPos' => array(32, 36),
			'OM.rightPos' => array(68, 36),
			'OM.leftOuterPos' => array(6, 36),
			'OM.rightOuterPos' => array(84, 36),
			'LS' => array(6, 22),
			'MS' => array(50, 22),
			'RS' => array(84, 22),
			'MS.leftPos' => array(36, 22),
			'MS.rightPos' => array(64, 22),
		);
		if (isset($map[$key])) {
			return $map[$key];
		}
		$short = explode('.', $key);
		$short = $short[0];
		if (isset($map[$short])) {
			return $map[$short];
		}
		return array(50, 50);
	}

	/**
	 * Preset aus Freitext (Legacy/Fallback).
	 *
	 * @param string $value
	 * @return string
	 */
	public static function resolvePresetFromString($value) {
		$p = trim((string) $value);
		if (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($p)) {
			return TacticalSystemService::canonicalPresetId($p);
		}
		return 'f442';
	}

	/**
	 * Jugend-Spielbericht: Preset aus youthmatch.home_formation_preset / home_setup (nur für Legacy-Hilfen).
	 *
	 * @param string $presetColumn z. B. home_formation_preset
	 * @param string $setupFallback z. B. home_setup
	 * @return string Preset-ID oder ''
	 */
	public static function resolvePresetForYouthMatch($presetColumn, $setupFallback = '') {
		$p = trim((string) $presetColumn);
		if (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($p)) {
			return TacticalSystemService::canonicalPresetId($p);
		}
		$setupFallback = trim((string) $setupFallback);
		if ($setupFallback !== '' && class_exists('TacticalSystemService')) {
			$fromSetup = TacticalSystemService::presetIdFromSetupString($setupFallback);
			if ($fromSetup !== '' && TacticalSystemService::isValidPreset($fromSetup)) {
				return TacticalSystemService::canonicalPresetId($fromSetup);
			}
		}
		return '';
	}

	/**
	 * Fehlende spielerN_position aus Formation-Preset-Raster ergänzen (Slot 1..11 = Preset-Slot).
	 * Kein Raten aus position_main — das erzeugt z. B. 4× IV oder ZOM statt OM bei alten Spielen.
	 *
	 * @param array $formation Zeile aus `aufstellung` (kann leer sein)
	 * @param array $orderedLineup Spieler in Slot-Reihenfolge spieler1..11
	 * @param string $presetId gültiges Preset (z. B. f4213_2)
	 * @return array
	 */
	public static function injectSlotPositionsFromOrderedLineup(array $formation, array $orderedLineup, $presetId = '') {
		$formation = is_array($formation) ? $formation : array();
		return self::fillMissingSlotPositionsFromPreset($formation, $presetId);
	}

	/**
	 * Leere spielerN_position mit Preset-Slot-Codes füllen (Reihenfolge wie SaveFormation / Autocoach).
	 *
	 * @param array $formation
	 * @param string $presetId
	 * @return array
	 */
	public static function fillMissingSlotPositionsFromPreset(array $formation, $presetId) {
		$formation = is_array($formation) ? $formation : array();
		$presetId = trim((string) $presetId);
		if (!strlen($presetId) || !class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($presetId)) {
			return $formation;
		}
		$presetId = TacticalSystemService::canonicalPresetId($presetId);
		$presetCodes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		for ($slot = 1; $slot <= 11; $slot++) {
			if (self::formationPositionAt($formation, $slot) !== '') {
				continue;
			}
			$idx = $slot - 1;
			if (isset($presetCodes[$idx]) && strlen((string) $presetCodes[$idx])) {
				$formation['spieler' . $slot . '_position'] = (string) $presetCodes[$idx];
			}
		}
		return $formation;
	}

	/**
	 * Nur Positions-Spalten (ohne Spieler-IDs) für Jugend: Reihenfolge = Trikotnr. 1–11.
	 *
	 * @param array $orderedLineup bis zu 11 Spieler-Zeilen
	 * @return array Keys spieler1_position …
	 */
	public static function buildFormationPositionOnlyFromOrderedLineup(array $orderedLineup) {
		$formation = array();
		$orderedLineup = array_values($orderedLineup);
		for ($i = 0; $i < 11 && $i < count($orderedLineup); $i++) {
			$slot = $i + 1;
			$pl = $orderedLineup[$i];
			$pos = isset($pl['position_main']) ? trim((string) $pl['position_main']) : '';
			if ($pos === '' && isset($pl['position'])) {
				$pos = trim((string) $pl['position']);
			}
			$norm = self::normalizeSlotPositionForPitch($pos);
			if ($norm !== '') {
				$formation['spieler' . $slot . '_position'] = $norm;
			}
		}
		return $formation;
	}

	/**
	 * @param array $formation
	 * @return int Anzahl Slots 1..11 mit gesetztem Positionscode
	 */
	public static function countFilledFormationSlotPositions(array $formation) {
		if (!is_array($formation) || !count($formation)) {
			return 0;
		}
		$n = 0;
		for ($slot = 1; $slot <= 11; $slot++) {
			if (self::formationPositionAt($formation, $slot) !== '') {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * @param string $preset
	 * @param array $orderedLineup Spieler in Slot-Reihenfolge (spieler1..11)
	 * @param string $side home|guest
	 * @param array $formation Zeile aus `aufstellung` (optional): spielerN_position bestimmt das Raster
	 * @return array<int, array{player:array, x:float, y:float, code:string, slot:int}>
	 */
	public static function buildSlotNodes(array $orderedLineup, $side, $preset, array $formation = array(), $forceFormationSlots = false) {
		$side = ($side === 'guest') ? 'guest' : 'home';
		$preset = trim((string) $preset);
		$presetForLayout = self::extractPresetFromFormation($formation);
		if ($presetForLayout === '' && strlen($preset)) {
			$presetForLayout = $preset;
		}
		$effectivePreset = $presetForLayout !== '' ? $presetForLayout : $preset;
		if ($forceFormationSlots) {
			return self::buildSlotNodesFromFormationSlotsByPlayerSlot(
				$orderedLineup,
				$formation,
				$effectivePreset !== '' ? $effectivePreset : 'f442'
			);
		}
		if (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($effectivePreset)
				&& count(self::getMainPositionKeysForPreset($effectivePreset)) === 11
				&& count($orderedLineup) > 0) {
			if (!self::shouldUsePresetPlayerMatching($formation, $effectivePreset)) {
				return self::buildSlotNodesFromFormationSlots($orderedLineup, $formation, $effectivePreset);
			}
			return self::buildSlotNodesByPresetMatching($orderedLineup, $effectivePreset);
		}
		return self::buildSlotNodesFromFormationSlots(
			$orderedLineup,
			$formation,
			$effectivePreset !== '' ? $effectivePreset : 'f442'
		);
	}

	/**
	 * Spieler bleiben in spieler1..11; Koordinaten aus spielerN_position (wie Aufstellungsseite).
	 *
	 * @param array $orderedLineup
	 * @param array $formation
	 * @param string $presetId
	 * @return array<int, array{player:array, x:float, y:float, code:string, slot:int}>
	 */
	private static function buildSlotNodesFromFormationSlots(array $orderedLineup, array $formation, $presetId) {
		$codes = self::resolvePositionCodesForLineup($orderedLineup, $presetId, $formation);
		$coords = self::coordsFromSlotPositionCodes($codes);
		$out = array();
		$n = min(11, max(count($orderedLineup), count($codes)));
		for ($i = 0; $i < $n; $i++) {
			if (!isset($orderedLineup[$i])) {
				continue;
			}
			$code = isset($codes[$i]) ? (string) $codes[$i] : 'ZM';
			$xy = isset($coords[$i]) ? $coords[$i] : array(50.0, 50.0);
			$out[] = array(
				'player' => $orderedLineup[$i],
				'x' => (float) $xy[0],
				'y' => (float) $xy[1],
				'code' => $code,
				'slot' => $i + 1,
			);
		}
		return $out;
	}

	/**
	 * Nur bei fehlenden/kaputten Slot-Positionen Spieler per Hauptposition auf Preset legen.
	 *
	 * @param array $formation
	 * @param string $presetId
	 * @return bool
	 */
	private static function shouldUsePresetPlayerMatching(array $formation, $presetId) {
		if (!class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($presetId)) {
			return true;
		}
		if (self::countFilledFormationSlotPositions($formation) < 11) {
			return true;
		}
		$presetCodes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		if (count($presetCodes) !== 11) {
			return true;
		}
		$stored = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$c = self::normalizeSlotPositionForPitch(self::formationPositionAt($formation, $slot));
			if ($c === '') {
				return true;
			}
			$stored[] = $c;
		}
		$presetNorm = array();
		foreach ($presetCodes as $c) {
			$presetNorm[] = self::normalizeSlotPositionForPitch((string) $c);
		}
		$storedSorted = $stored;
		$presetSorted = $presetNorm;
		sort($storedSorted);
		sort($presetSorted);
		return $storedSorted !== $presetSorted;
	}

	/**
	 * Spieler auf Preset-Raster legen (formation.css-Koordinaten), Zuordnung per Hauptposition.
	 * Behebt falsche Abstände bei alten Spielen mit fehlerhaften spielerN_position (z. B. f4213_2 als 4-3-3).
	 *
	 * @param array $orderedLineup
	 * @param string $presetId
	 * @return array<int, array{player:array, x:float, y:float, code:string, slot:int}>
	 */
	private static function buildSlotNodesByPresetMatching(array $orderedLineup, $presetId) {
		$presetId = TacticalSystemService::canonicalPresetId($presetId);
		$slotCodes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		$slotKeys = self::getMainPositionKeysForPreset($presetId);
		$pool = array_values($orderedLineup);
		$used = array();
		$out = array();
		for ($i = 0; $i < 11; $i++) {
			$slotCode = isset($slotCodes[$i]) ? (string) $slotCodes[$i] : 'ZM';
			$mainKey = isset($slotKeys[$i]) ? (string) $slotKeys[$i] : $slotCode;
			$xy = self::coordsFromMainPositionKey($mainKey);
			$bestIdx = -1;
			$bestScore = -1;
			foreach ($pool as $idx => $pl) {
				$pid = isset($pl['id']) ? (int) $pl['id'] : 0;
				if ($pid < 1 || isset($used[$pid])) {
					continue;
				}
				$score = self::fitnessScoreForPresetSlot($slotCode, $pl);
				if ($score > $bestScore) {
					$bestScore = $score;
					$bestIdx = (int) $idx;
				}
			}
			if ($bestIdx < 0) {
				foreach ($pool as $idx => $pl) {
					$pid = isset($pl['id']) ? (int) $pl['id'] : 0;
					if ($pid < 1 || isset($used[$pid])) {
						continue;
					}
					$bestIdx = (int) $idx;
					break;
				}
			}
			if ($bestIdx < 0) {
				continue;
			}
			$pl = $pool[$bestIdx];
			$pid = isset($pl['id']) ? (int) $pl['id'] : 0;
			if ($pid > 0) {
				$used[$pid] = true;
			}
			$out[] = array(
				'player' => $pl,
				'x' => (float) $xy[0],
				'y' => (float) $xy[1],
				'code' => $slotCode,
				'slot' => $i + 1,
			);
		}
		return $out;
	}

	/**
	 * @param string $slotCode Preset-Slot (T, LV, ZM, OM, …)
	 * @param array $player
	 * @return int
	 */
	private static function fitnessScoreForPresetSlot($slotCode, array $player) {
		$slotCode = strtoupper(trim((string) $slotCode));
		$mainRaw = '';
		if (isset($player['match_position_main']) && strlen(trim((string) $player['match_position_main']))) {
			$mainRaw = (string) $player['match_position_main'];
		} elseif (isset($player['chosen_pos']) && strlen(trim((string) $player['chosen_pos']))) {
			$mainRaw = (string) $player['chosen_pos'];
		} elseif (isset($player['position_main'])) {
			$mainRaw = (string) $player['position_main'];
		}
		$main = self::normalizeSlotPositionForPitch($mainRaw);
		$pos = self::normalizeSlotPositionForPitch(isset($player['match_position']) ? $player['match_position'] : (isset($player['position']) ? $player['position'] : ''));
		if ($main === $slotCode) {
			return 100000;
		}
		if ($pos === $slotCode) {
			return 95000;
		}
		$related = array(
			'T' => array('T'),
			'LV' => array('LV', 'IV'),
			'RV' => array('RV', 'IV'),
			'IV' => array('IV', 'LV', 'RV'),
			'DM' => array('DM', 'ZM'),
			'ZM' => array('ZM', 'DM', 'OM'),
			'OM' => array('OM', 'ZM', 'MS'),
			'LM' => array('LM', 'ZM', 'LS'),
			'RM' => array('RM', 'ZM', 'RS'),
			'LS' => array('LS', 'LM', 'MS'),
			'RS' => array('RS', 'RM', 'MS'),
			'MS' => array('MS', 'OM', 'LS', 'RS'),
		);
		$score = 0;
		if ($main !== '' && isset($related[$slotCode]) && in_array($main, $related[$slotCode], true)) {
			$score = 70000;
		} elseif ($pos !== '' && isset($related[$slotCode]) && in_array($pos, $related[$slotCode], true)) {
			$score = 65000;
		}
		$str = isset($player['strength']) ? (int) $player['strength'] : 0;
		if (isset($player['w_staerke'])) {
			$str = max($str, (int) $player['w_staerke']);
		}
		return $score + max(0, min(99, $str));
	}

	/**
	 * Positionscodes je Slot: zuerst `spielerN_position` aus aufstellung, sonst Preset-Raster (LV/IV/RV …),
	 * sonst position_main der Spielzeile. Ohne Preset-Fallback entstehen z. B. vier× IV und eine vertikale „Säule“.
	 *
	 * @param array $orderedLineup
	 * @param string $preset
	 * @param array $formation
	 * @return array
	 */
	private static function resolvePositionCodesForLineup(array $orderedLineup, $preset, array $formation) {
		$presetCodes = array();
		if (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($preset)) {
			$presetCodes = TacticalSystemService::getSlotPositionCodesForPreset($preset);
		}
		$codes = array();
		for ($i = 0; $i < 11; $i++) {
			$fromForm = self::normalizeSlotPositionForPitch(self::formationPositionAt($formation, $i + 1));
			if ($fromForm !== '') {
				$codes[] = $fromForm;
				continue;
			}
			if (isset($presetCodes[$i]) && strlen((string) $presetCodes[$i])) {
				$codes[] = (string) $presetCodes[$i];
				continue;
			}
			$norm = '';
			if (isset($orderedLineup[$i])) {
				$pl = $orderedLineup[$i];
				$norm = self::normalizeSlotPositionForPitch(isset($pl['position_main']) ? $pl['position_main'] : '');
			}
			$codes[] = $norm !== '' ? $norm : 'ZM';
		}
		return $codes;
	}

	/**
	 * spielerN_position aus Aufstellungszeile (verschiedene DB-Schreibweisen).
	 *
	 * @param array $formation
	 * @param int $slot 1..11
	 * @return string
	 */
	private static function formationPositionAt(array $formation, $slot) {
		$slot = (int) $slot;
		if ($slot < 1 || $slot > 11) {
			return '';
		}
		$candidates = array(
			'spieler' . $slot . '_position',
			'player' . $slot . '_pos',
			'SPIELER' . $slot . '_POSITION',
			'Spieler' . $slot . '_Position',
			'spieler' . $slot . '_pos',
			'player' . $slot . '_position',
			'SPIELER' . $slot . '_POS',
			'PLAYER' . $slot . '_POSITION',
		);
		foreach ($candidates as $key) {
			if (isset($formation[$key])) {
				$v = trim((string) $formation[$key]);
				if (strlen($v)) {
					return $v;
				}
			}
		}
		$want = 'spieler' . $slot . '_position';
		foreach ($formation as $key => $val) {
			if (is_string($key) && strcasecmp($key, $want) === 0) {
				$v = trim((string) $val);
				if (strlen($v)) {
					return $v;
				}
			}
		}
		return '';
	}

	/**
	 * Portrait-Koordinaten pro Aufstellungsslot aus den effektiven Positionscodes (spielerN_position).
	 *
	 * @param array $codes 11 Kurzcodes
	 * @return array<int, array{0:float,1:float}>
	 */
	private static function coordsFromSlotPositionCodes(array $codes) {
		$coords = array();
		for ($i = 0; $i < 11; $i++) {
			$code = isset($codes[$i]) ? (string) $codes[$i] : '';
			if ($code === '') {
				$code = 'ZM';
			}
			$coords[$i] = self::coordsFromMainPositionKey(self::mainPositionKeyForSlot($codes, $i, $code));
		}
		return $coords;
	}

	/**
	 * Match report pitch codes with strict slot precedence:
	 * saved slot position, then preset slot, then played position as a legacy fallback.
	 * position_main describes the player's role in the calculation row and can differ from
	 * the slot selected by the manager. It must not move players to another pitch row.
	 *
	 * @param array<int,array<string,mixed>> $orderedLineup
	 * @param array<string,mixed> $formation
	 * @param string $presetId
	 * @return array<int,string>
	 */
	private static function resolvePitchCodesForMatchReport(array $orderedLineup, array $formation, $presetId) {
		$presetCodes = self::presetShortCodesForPitch($presetId);
		$playersById = array();
		foreach ($orderedLineup as $player) {
			if (!is_array($player)) {
				continue;
			}
			$playerId = (int) ($player['id'] ?? 0);
			if ($playerId > 0) {
				$playersById[$playerId] = $player;
			}
		}
		$codes = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$idx = $slot - 1;
			$code = self::normalizeSlotPositionForPitch(self::formationPositionAt($formation, $slot));
			if ($code === '' && isset($presetCodes[$idx])) {
				$code = self::normalizeSlotPositionForPitch((string) $presetCodes[$idx]);
			}
			if ($code === '') {
				$slotPlayer = null;
				$playerId = self::formationIntAt($formation, 'spieler' . $slot);
				if ($playerId < 1) {
					$playerId = self::formationIntAt($formation, 'player' . $slot);
				}
				if ($playerId > 0 && isset($playersById[$playerId])) {
					$slotPlayer = $playersById[$playerId];
				} elseif (isset($orderedLineup[$idx]) && is_array($orderedLineup[$idx])) {
					$slotPlayer = $orderedLineup[$idx];
				}
				if (is_array($slotPlayer)) {
					$code = self::playedPositionCodeFromPlayer($slotPlayer);
				}
			}
			$codes[] = $code !== '' ? $code : 'ZM';
		}
		return self::spreadVisualDuplicateAttackCodes($codes);
	}

	/**
	 * @param string $presetId
	 * @return array<int,string>
	 */
	private static function presetShortCodesForPitch($presetId) {
		$presetId = trim((string) $presetId);
		if ($presetId === '' || !class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($presetId)) {
			return array();
		}
		$keys = self::getMainPositionKeysForPreset($presetId);
		$codes = array();
		foreach ($keys as $key) {
			$codes[] = self::normalizeSlotPositionForPitch((string) $key);
		}
		if (count($codes) === 11) {
			return $codes;
		}
		return TacticalSystemService::getSlotPositionCodesForPreset(TacticalSystemService::canonicalPresetId($presetId));
	}

	/**
	 * @param array<string,mixed> $player
	 * @return string
	 */
	private static function playedPositionCodeFromPlayer(array $player) {
		foreach (array('match_position_main', 'chosen_pos', 'position_main', 'match_position') as $key) {
			if (!isset($player[$key]) || !strlen(trim((string) $player[$key]))) {
				continue;
			}
			$code = self::normalizeSlotPositionForPitch((string) $player[$key]);
			if ($code !== '') {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Spielbericht: Die Tabellenposition aus spiel_berechnung ist bei alten Spiel-Snapshots
	 * oft verlässlicher als ein generischer oder fehlender Slotcode aus der Aufstellung.
	 *
	 * @param array<int,string> $codes
	 * @param array<int,array<string,mixed>> $orderedLineup
	 * @return array<int,string>
	 */
	private static function refinePitchCodesFromPlayers(array $codes, array $orderedLineup) {
		for ($i = 0; $i < 11; $i++) {
			if (!isset($orderedLineup[$i]) || !is_array($orderedLineup[$i])) {
				continue;
			}
			$p = $orderedLineup[$i];
			$current = isset($codes[$i]) ? self::normalizeSlotPositionForPitch((string) $codes[$i]) : '';
			if ($current !== '' && $current !== 'ZM') {
				continue;
			}
			$playerCode = self::playedPositionCodeFromPlayer($p);
			if ($playerCode !== '' && ($current === '' || $current === 'ZM')) {
				$codes[$i] = $playerCode;
			}
		}
		return self::spreadVisualDuplicateAttackCodes($codes);
	}

	/**
	 * Nur fürs Spielfeld: zentrale Dreierlinien sichtbar auffächern, ohne Tabellenpositionen zu ändern.
	 *
	 * @param array<int,string> $codes
	 * @return array<int,string>
	 */
	private static function spreadVisualDuplicateAttackCodes(array $codes) {
		$msIdx = array();
		$hasWideForward = false;
		foreach ($codes as $i => $c) {
			$c = self::normalizeSlotPositionForPitch((string) $c);
			$codes[$i] = $c !== '' ? $c : 'ZM';
			if ($codes[$i] === 'MS') {
				$msIdx[] = (int) $i;
			} elseif ($codes[$i] === 'LS' || $codes[$i] === 'RS') {
				$hasWideForward = true;
			}
		}
		if (!$hasWideForward && count($msIdx) === 3) {
			$codes[$msIdx[0]] = 'LS';
			$codes[$msIdx[1]] = 'MS';
			$codes[$msIdx[2]] = 'RS';
		}
		return $codes;
	}

	/**
	 * Voller Positions-Schlüssel für einen Slot (IV links/rechts nur zwischen LV+RV, etc.).
	 *
	 * @param array $codes 11 Kurzcodes
	 * @param int $slotIndex 0..10
	 * @param string $code Kurzcode dieses Slots
	 * @return string
	 */
	private static function mainPositionKeyForSlot(array $codes, $slotIndex, $code) {
		$code = strtoupper(trim((string) $code));
		$occurrence = 0;
		for ($j = 0; $j <= (int) $slotIndex && $j < count($codes); $j++) {
			$cj = strtoupper(trim((string) $codes[$j]));
			if ($cj === $code) {
				$occurrence++;
			}
		}
		$occurrence = max(0, $occurrence - 1);

		if ($code === 'IV') {
			$ivTotal = 0;
			$hasLv = false;
			$hasRv = false;
			foreach ($codes as $c) {
				$c = strtoupper(trim((string) $c));
				if ($c === 'IV') {
					$ivTotal++;
				} elseif ($c === 'LV') {
					$hasLv = true;
				} elseif ($c === 'RV') {
					$hasRv = true;
				}
			}
			if ($ivTotal === 2 && $hasLv && $hasRv) {
				return ($occurrence === 0) ? 'IV.leftPos' : 'IV.rightPos';
			}
		}

		return self::mainPositionKeyVariant($code, $occurrence);
	}

	/**
	 * Wie SaveFormationController::normalizePositionCode — für Raster-Buckets.
	 *
	 * @param string $value
	 * @return string Kurzcode oder ''
	 */
	/**
	 * @param string $value
	 * @return string
	 */
	public static function normalizeSlotPositionCode($value) {
		return self::normalizeSlotPositionForPitch($value);
	}

	private static function normalizeSlotPositionForPitch($value) {
		$value = trim((string) $value);
		if (!strlen($value)) {
			return '';
		}
		$short = explode('.', $value);
		$short = trim($short[0]);
		// "LS/LM" oder "MS/OM" aus Formation-UI: erster gültiger Kurzcode gewinnt
		if (strpos($short, '/') !== false) {
			$allowed = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
			foreach (array_map('trim', explode('/', $short)) as $part) {
				if ($part === 'LA') {
					$part = 'LS';
				} elseif ($part === 'RA') {
					$part = 'RS';
				} elseif ($part === 'TO') {
					$part = 'T';
				}
				if (in_array($part, $allowed, true)) {
					return $part;
				}
			}
		}
		if ($short === 'LA') {
			$short = 'LS';
		} elseif ($short === 'RA') {
			$short = 'RS';
		} elseif ($short === 'TO') {
			$short = 'T';
		} elseif ($short === 'ST') {
			$short = 'MS';
		}
		$allowed = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
		return in_array($short, $allowed, true) ? $short : '';
	}

	/**
	 * Portrait pitch (wie Aufstellungsseite): x = Breite, y = Tiefe (oben Angriff, unten Torwart).
	 * Ausrichtung aus formation.css (bottom-% → top-%), nicht horizontal gestapelt.
	 *
	 * @param array $codes 11 Positionscodes
	 * @param bool $isGuest ungenutzt — beide Teams gleiche TV-Perspektive
	 * @return array<int, array{0:float,1:float}> Index => x,y in Prozent
	 */
	private static function coordsForCodes(array $codes, $isGuest) {
		$rows = array(
			'gk' => array(),
			'def' => array(),
			'dm' => array(),
			'mid' => array(),
			'am' => array(),
			'fwd' => array(),
		);
		$normalized = array();
		$hasOm = false;
		$hasForward = false;

		for ($i = 0; $i < count($codes); $i++) {
			$code = self::normalizeSlotPositionForPitch(isset($codes[$i]) ? (string) $codes[$i] : '');
			if ($code === '') {
				$code = 'ZM';
			}
			$normalized[$i] = $code;
			if ($code === 'OM') {
				$hasOm = true;
			}
			if ($code === 'LS' || $code === 'MS' || $code === 'RS') {
				$hasForward = true;
			}
		}

		foreach ($normalized as $i => $code) {
			$row = self::pitchRowForCode($code, $hasOm, $hasForward);
			$rows[$row][] = (int) $i;
		}

		$yByRow = array(
			'fwd' => 17.0,
			'am' => 33.0,
			'mid' => 49.0,
			'dm' => 64.0,
			'def' => 79.0,
			'gk' => 93.0,
		);

		$coords = array();
		foreach ($rows as $row => $indices) {
			if (!count($indices)) {
				continue;
			}
			usort($indices, function ($a, $b) use ($normalized, $row) {
				$pa = self::pitchCodeSortValue(isset($normalized[$a]) ? $normalized[$a] : 'ZM', $row, $a);
				$pb = self::pitchCodeSortValue(isset($normalized[$b]) ? $normalized[$b] : 'ZM', $row, $b);
				if ($pa === $pb) {
					return (int) $a - (int) $b;
				}
				return ($pa < $pb) ? -1 : 1;
			});
			$lanes = self::pitchRowLanes($row, count($indices));
			foreach ($indices as $pos => $slotIndex) {
				$x = isset($lanes[$pos]) ? (float) $lanes[$pos] : 50.0;
				$coords[$slotIndex] = array($x, (float) $yByRow[$row]);
			}
		}

		for ($i = 0; $i < count($codes); $i++) {
			if (!isset($coords[$i])) {
				$coords[$i] = array(50.0, 49.0);
			}
		}
		ksort($coords);
		return $coords;
	}

	/**
	 * @param string $code
	 * @param bool $hasOm
	 * @param bool $hasForward
	 * @return string
	 */
	private static function pitchRowForCode($code, $hasOm, $hasForward) {
		$code = self::normalizeSlotPositionForPitch($code);
		if ($code === 'T') {
			return 'gk';
		}
		if ($code === 'LV' || $code === 'IV' || $code === 'RV') {
			return 'def';
		}
		if ($code === 'DM') {
			return 'dm';
		}
		if ($code === 'LS' || $code === 'MS' || $code === 'RS') {
			return 'fwd';
		}
		if ($code === 'OM') {
			return 'am';
		}
		if (($code === 'LM' || $code === 'RM') && $hasOm && $hasForward) {
			return 'am';
		}
		return 'mid';
	}

	/**
	 * @param string $row
	 * @param int $count
	 * @return array<int,float>
	 */
	private static function pitchRowLanes($row, $count) {
		$count = max(1, (int) $count);
		if ($row === 'gk') {
			return array(50.0);
		}
		if ($row === 'def') {
			if ($count === 2) {
				return array(38.0, 62.0);
			}
			if ($count === 3) {
				return array(24.0, 50.0, 76.0);
			}
			if ($count === 4) {
				return array(12.0, 36.0, 64.0, 88.0);
			}
			if ($count === 5) {
				return array(9.0, 29.0, 50.0, 71.0, 91.0);
			}
		}
		if ($row === 'fwd') {
			if ($count === 2) {
				return array(36.0, 64.0);
			}
			if ($count === 3) {
				return array(20.0, 50.0, 80.0);
			}
		}
		if ($row === 'am') {
			if ($count === 2) {
				return array(36.0, 64.0);
			}
			if ($count === 3) {
				return array(22.0, 50.0, 78.0);
			}
			if ($count === 4) {
				return array(12.0, 38.0, 62.0, 88.0);
			}
		}
		if ($row === 'dm') {
			if ($count === 2) {
				return array(38.0, 62.0);
			}
			if ($count === 3) {
				return array(26.0, 50.0, 74.0);
			}
		}
		if ($row === 'mid') {
			if ($count === 2) {
				return array(36.0, 64.0);
			}
			if ($count === 3) {
				return array(24.0, 50.0, 76.0);
			}
			if ($count === 4) {
				return array(12.0, 37.0, 63.0, 88.0);
			}
			if ($count === 5) {
				return array(9.0, 29.0, 50.0, 71.0, 91.0);
			}
		}
		return self::spreadLanesForCount($count, 10.0, 90.0);
	}

	/**
	 * @param int $count
	 * @param float $min
	 * @param float $max
	 * @return array<int,float>
	 */
	private static function spreadLanesForCount($count, $min, $max) {
		$count = max(1, (int) $count);
		if ($count === 1) {
			return array(50.0);
		}
		$out = array();
		for ($i = 0; $i < $count; $i++) {
			$t = $i / ($count - 1);
			$out[] = (float) $min + $t * ((float) $max - (float) $min);
		}
		return $out;
	}

	/**
	 * @param string $code
	 * @param string $row
	 * @param int $slotIndex
	 * @return float
	 */
	private static function pitchCodeSortValue($code, $row, $slotIndex) {
		$code = self::normalizeSlotPositionForPitch($code);
		$slotIndex = (int) $slotIndex;
		$base = array(
			'LV' => 10, 'LS' => 10, 'LM' => 10,
			'IV' => 50, 'DM' => 50, 'ZM' => 50, 'OM' => 50, 'MS' => 50, 'T' => 50,
			'RV' => 90, 'RS' => 90, 'RM' => 90,
		);
		$value = isset($base[$code]) ? (float) $base[$code] : 50.0;
		if ($row === 'def' && $code === 'IV') {
			$value += ($slotIndex * 0.01);
		} elseif (($row === 'dm' || $row === 'mid' || $row === 'am' || $row === 'fwd') && ($code === 'DM' || $code === 'ZM' || $code === 'OM' || $code === 'MS')) {
			$value += ($slotIndex * 0.01);
		}
		return $value;
	}

	/**
	 * Ensures minimum spacing between nodes to avoid visual overlaps.
	 *
	 * @param array<int, array{0:float,1:float}> $coords
	 * @param array $codes
	 */
	private static function resolvePitchCollisions(array &$coords, array $codes, $xMin, $xMax) {
		$xMin = (float) $xMin;
		$xMax = (float) $xMax;
		$yMin = 6.0;
		$yMax = 94.0;

		$minDx = 11.0;
		$minDy = 7.0;
		$maxIter = 18;

		for ($iter = 0; $iter < $maxIter; $iter++) {
			$moved = false;
			$n = count($coords);
			for ($i = 0; $i < $n; $i++) {
				if (!isset($coords[$i])) {
					continue;
				}
				for ($j = $i + 1; $j < $n; $j++) {
					if (!isset($coords[$j])) {
						continue;
					}
					$dx = (float) $coords[$i][0] - (float) $coords[$j][0];
					$dy = (float) $coords[$i][1] - (float) $coords[$j][1];

					if (abs($dx) >= $minDx && abs($dy) >= $minDy) {
						continue;
					}

					$ci = isset($codes[$i]) ? (string) $codes[$i] : '';
					$cj = isset($codes[$j]) ? (string) $codes[$j] : '';
					$k = ($ci !== '' && $ci === $cj) ? 1.25 : 1.0;

					if (abs($dx) < $minDx) {
						$need = ($minDx - abs($dx)) * 0.55 * $k;
						$xpush = ($dx >= 0) ? $need : -$need;
						$coords[$i][0] = max($xMin, min($xMax, (float) $coords[$i][0] + $xpush));
						$coords[$j][0] = max($xMin, min($xMax, (float) $coords[$j][0] - $xpush));
						$moved = true;
					}

					$dx2 = (float) $coords[$i][0] - (float) $coords[$j][0];
					$dy2 = (float) $coords[$i][1] - (float) $coords[$j][1];
					if (abs($dy2) < $minDy && abs($dx2) < ($minDx - 1.0)) {
						$need = ($minDy - abs($dy2)) * 0.5 * $k;
						$ypush = ($dy2 >= 0) ? $need : -$need;
						$coords[$i][1] = max($yMin, min($yMax, (float) $coords[$i][1] + $ypush));
						$coords[$j][1] = max($yMin, min($yMax, (float) $coords[$j][1] - $ypush));
						$moved = true;
					}
				}
			}
			if (!$moved) {
				break;
			}
		}

		foreach ($coords as $i => $xy) {
			$coords[$i][0] = max($xMin, min($xMax, (float) $xy[0]));
			$coords[$i][1] = max($yMin, min($yMax, (float) $xy[1]));
		}
	}

	/**
	 * @param int[] $indices
	 * @param float $x
	 * @param array<int, array{0:float,1:float}> $coords
	 * @param float $y
	 */
	private static function assignIndicesFixedY(array $indices, $x, array &$coords, $y, $yMin, $yMax) {
		$n = count($indices);
		if ($n < 1) {
			return;
		}
		$yy = max((float) $yMin, min((float) $yMax, (float) $y));
		if ($n === 1) {
			$coords[$indices[0]] = array((float) $x, $yy);
			return;
		}
		// mehrere Spieler auf gleicher „Seite“ (selten): leicht auffächern
		$yLow = max((float) $yMin, $yy - 6.0);
		$yHigh = min((float) $yMax, $yy + 6.0);
		for ($j = 0; $j < $n; $j++) {
			$t = $j / ($n - 1);
			$coords[$indices[$j]] = array((float) $x, $yLow + $t * ($yHigh - $yLow));
		}
	}

	/**
	 * @param int[] $indices
	 * @param float $x
	 * @param array<int, array{0:float,1:float}> $coords
	 * @param float $yLow
	 * @param float $yHigh
	 */
	private static function assignIndicesBand(array $indices, $x, array &$coords, $yLow, $yHigh, $yMin, $yMax) {
		$n = count($indices);
		if ($n < 1) {
			return;
		}
		$lo = max((float) $yMin, min((float) $yMax, (float) $yLow));
		$hi = max((float) $yMin, min((float) $yMax, (float) $yHigh));
		if ($hi < $lo) {
			$tmp = $lo;
			$lo = $hi;
			$hi = $tmp;
		}
		if ($n === 1) {
			$coords[$indices[0]] = array((float) $x, ($lo + $hi) / 2.0);
			return;
		}
		for ($j = 0; $j < $n; $j++) {
			$t = $j / ($n - 1);
			$coords[$indices[$j]] = array((float) $x, $lo + $t * ($hi - $lo));
		}
	}

	/**
	 * @param array $formation
	 * @param string $baseKey z.B. spieler3
	 * @return int
	 */
	private static function formationIntAt(array $formation, $baseKey) {
		$baseKey = (string) $baseKey;
		foreach ($formation as $k => $v) {
			if (is_string($k) && strcasecmp($k, $baseKey) === 0) {
				return (int) $v;
			}
		}
		return 0;
	}

	/**
	 * @param array $players
	 * @return array
	 */
	private static function fallbackLineupOrder(array $players) {
		$order = array(
			'T' => 1, 'LV' => 2, 'IV' => 3, 'RV' => 4, 'DM' => 5,
			'LM' => 6, 'ZM' => 7, 'RM' => 8, 'OM' => 9, 'LS' => 10, 'MS' => 11, 'RS' => 12,
		);
		usort($players, function ($a, $b) use ($order) {
			$pa = isset($a['position_main']) ? trim((string) $a['position_main']) : '';
			$pb = isset($b['position_main']) ? trim((string) $b['position_main']) : '';
			$oa = isset($order[$pa]) ? (int) $order[$pa] : 99;
			$ob = isset($order[$pb]) ? (int) $order[$pb] : 99;
			if ($oa !== $ob) {
				return $oa - $ob;
			}
			return (int) $a['id'] - (int) $b['id'];
		});
		return $players;
	}
}
