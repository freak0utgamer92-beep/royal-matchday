<?php
/******************************************************
 * Kopfballstärke: fester Wert 1–100 (1 schlechteste, 100 beste).
 * Nur aus Körpergröße (150–220 cm) und Hauptposition — beides fließt
 * multiplikativ in eine volle Skala ein (klein + unwichtige Rolle → unten,
 * groß + IV/Sturm → oben). Höhe nicht linear über 150–220 (sonst wirken
 * 195 cm IV unrealistisch niedrig); stattdessen stärkerer Anstieg im
 * Profi-Bereich ab ~175 cm. Kleiner ID-Jitter (±2), kein Marktwert.
 *
 * Der zugehörige Positions-Slot pa_N (kopfballspiel) wird synchron gesetzt.
 ******************************************************/

class KopfballStaerkeService {

	const HEIGHT_MIN_CM = 150;
	const HEIGHT_MAX_CM = 220;

	/**
	 * @param int $heightCm Körpergröße in cm (150–220)
	 * @param string $positionMain Kurzcode T, IV, MS, …
	 * @param string $positionGroup Torwart|Abwehr|Mittelfeld|Sturm
	 * @param int $playerId kleine feste Streuung
	 * @return int 1–100
	 */
	public static function compute($heightCm, $positionMain, $positionGroup, $playerId) {
		$h = (int) $heightCm;
		if ($h < 1) {
			$h = 175;
		}
		if ($h < self::HEIGHT_MIN_CM) {
			$h = self::HEIGHT_MIN_CM;
		} elseif ($h > self::HEIGHT_MAX_CM) {
			$h = self::HEIGHT_MAX_CM;
		}

		$pm = '';
		if (class_exists('PlayerAttributeDefinitionService')) {
			$pm = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
			if (!strlen($pm)) {
				$pg = strlen((string) $positionGroup) ? (string) $positionGroup : 'Mittelfeld';
				$pm = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($pg);
			}
		} else {
			$pm = trim((string) $positionMain);
		}

		// Normierte „Kopfball-Höhe“ 0–1: Profi-Längen (175–195 cm) nutzen den Großteil
		// der Skala, damit große IV/Stürmer nicht fälschlich in den 50–65er-Bereich rutschen.
		$nh = self::aerialHeightNorm01($h);

		// Positions-Faktor 0–1: wie stark die Rolle typischerweise Kopfball verlangt
		$pf = self::positionFactor01($pm);

		// Kombination: Größe UND Position — beides nötig für hohe Werte.
		// inner liegt in [0.05, 1.0]: kleine Spieler (nh→0) landen unten; große Flügel (pf niedrig) nie bei 100.
		$inner = 0.05 + 0.95 * $pf;
		$combined = $nh * $inner;
		if ($combined < 0) {
			$combined = 0.0;
		} elseif ($combined > 1) {
			$combined = 1.0;
		}

		$pid = (int) $playerId;
		if ($pid < 1) {
			$pid = 1;
		}
		$noiseSeed = (($pid * 37) + ($h * 11) + (strlen($pm) * 17)) % 15;
		$noise = $noiseSeed - 7;

		$score = (int) round(1.0 + 99.0 * $combined) + $noise;
		if ($score < 1) {
			$score = 1;
		} elseif ($score > 100) {
			$score = 100;
		}
		return $score;
	}

	/**
	 * 0 = sehr klein / kaum Luftdominanz, 1 = sehr groß (Elite-Bereich ab ~195 cm).
	 * Nicht linear über 150–220, sonst sind z. B. 195 cm nur ~64 % „Höhe“.
	 *
	 * @param int $h cm, bereits auf [HEIGHT_MIN_CM, HEIGHT_MAX_CM] begrenzt
	 * @return float 0..1
	 */
	private static function aerialHeightNorm01($h) {
		$h = (int) $h;
		if ($h <= self::HEIGHT_MIN_CM) {
			return 0.0;
		}
		if ($h >= self::HEIGHT_MAX_CM) {
			return 1.0;
		}
		// 150–175: von 0 bis ~0,52 (kurze Spieler unten)
		if ($h < 175) {
			return (($h - self::HEIGHT_MIN_CM) / 25.0) * 0.52;
		}
		// 175–195: Hauptbereich Profi (IV/Sturm) — steiler Anstieg bis ~0,95
		if ($h <= 195) {
			return 0.52 + (($h - 175) / 20.0) * 0.43;
		}
		// 195–210: sehr groß
		if ($h <= 210) {
			return 0.95 + (($h - 195) / 15.0) * 0.03;
		}
		// 210–220
		return 0.98 + (($h - 210) / 10.0) * 0.02;
	}

	/**
	 * 0 = wenig Kopfball-Relevanz (Außen), 1 = maximale (Innenverteidiger).
	 *
	 * @param string $mainNormalized
	 * @return float 0..1
	 */
	private static function positionFactor01($mainNormalized) {
		$m = (string) $mainNormalized;
		$map = array(
			'IV' => 1.0,
			'MS' => 0.98,
			'T' => 0.74,
			'DM' => 0.66,
			'LS' => 0.56,
			'RS' => 0.56,
			'LV' => 0.46,
			'RV' => 0.46,
			'OM' => 0.44,
			'ZM' => 0.42,
			'LM' => 0.26,
			'RM' => 0.26,
		);
		if (isset($map[$m])) {
			return (float) $map[$m];
		}
		return 0.36;
	}

	public static function applyToPlayerRow(DbConnection $db, array $row) {
		if (!isset($row['id']) || (int) $row['id'] < 1) {
			return;
		}
		if (isset($row['fminside_attributes_json']) && strlen(trim((string) $row['fminside_attributes_json']))) {
			return;
		}
		PlayerGlobalAttributeService::ensureSchema($db);
		$col = PlayerGlobalAttributeService::getDbColumnForKey('kopfballspiel');
		$groesse = isset($row['groesse']) ? (int) $row['groesse'] : 0;
		$pm = isset($row['position_main']) ? (string) $row['position_main'] : '';
		$pg = isset($row['position']) ? (string) $row['position'] : 'Mittelfeld';
		$val = self::compute($groesse, $pm, $pg, (int) $row['id']);
		$updates = array($col => (string) $val);
		if (class_exists('PlayerAttributeDefinitionService')) {
			$normPm = PlayerAttributeDefinitionService::normalizeMainPosition($pm);
			if (!strlen($normPm)) {
				$normPm = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($pg);
			}
			$paNum = PlayerAttributeDefinitionService::getKopfballPaSlotNumber($normPm);
			if ($paNum !== null && $paNum >= 1 && $paNum <= 8) {
				$updates['pa_' . $paNum] = (string) $val;
			}
		}
		$db->queryUpdate($updates, 'spieler', 'id = %d', (int) $row['id']);
	}

	public static function applyToPlayerId(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return;
		}
		$cols = 'id, groesse, position_main, position';
		if (self::playerHasColumn($db, 'fminside_attributes_json')) {
			$cols .= ', fminside_attributes_json';
		}
		$res = $db->querySelect($cols, 'spieler', 'id = %d', $playerId, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			self::applyToPlayerRow($db, $row);
		}
	}

	private static function playerHasColumn(DbConnection $db, $column) {
		$column = (string) $column;
		if ($column === '') {
			return false;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE '" . $db->connection->real_escape_string($column) . "'");
		if (!$res) {
			return false;
		}
		$exists = $res->num_rows > 0;
		$res->free();
		return $exists;
	}

	public static function valueForSimulationPlayer(SimulationPlayer $player) {
		$main = class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::normalizeMainPosition($player->mainPosition)
			: (string) $player->mainPosition;
		$height = isset($player->heightCm) ? (int) $player->heightCm : 0;
		if ($height > 0) {
			return self::compute($height, $main, isset($player->position) ? $player->position : '', isset($player->id) ? (int) $player->id : 0);
		}
		if (is_array($player->paSlots)) {
			$slot = PlayerAttributeDefinitionService::getKopfballPaSlotNumber($main);
			if ($slot !== null) {
				$idx = (int) $slot - 1;
				if (isset($player->paSlots[$idx]) && (int) $player->paSlots[$idx] > 0) {
					return max(1, min(100, (int) $player->paSlots[$idx]));
				}
			}
		}
		return self::compute($height, $main, isset($player->position) ? $player->position : '', isset($player->id) ? (int) $player->id : 0);
	}
}
