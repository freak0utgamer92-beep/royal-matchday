<?php
/******************************************************
 * Verbindung Positionsattribute ↔ Spielsimulation (Zweikämpfe).
 * Positionsattribute ergänzen ältere Profile ohne globale Fähigkeitswerte.
 ******************************************************/

class PlayerAttributeSimulationBridge {

	/**
	 * Modifikator für Ballbesitz nach Zweikampf: ca. −12 … +12.
	 */
	public static function tackleDuelModifier(SimulationPlayer $playerWithBall, SimulationPlayer $defender) {
		if (($playerWithBall->globalAttributes['ga_dribbling']??0)>0 && ($playerWithBall->globalAttributes['ga_technik']??0)>0
			&& ($defender->globalAttributes['ga_zweikampf']??0)>0 && ($defender->globalAttributes['ga_tackling']??0)>0) {
			return 0;
		}
		if (!is_array($playerWithBall->paSlots) || count($playerWithBall->paSlots) !== 8) {
			return 0;
		}
		if (!is_array($defender->paSlots) || count($defender->paSlots) !== 8) {
			return 0;
		}
		$oi = PlayerAttributeDefinitionService::getOffenseDuelSlotIndex($playerWithBall->mainPosition);
		$di = PlayerAttributeDefinitionService::getDefenseDuelSlotIndex($defender->mainPosition);
		$off = self::weightedDuelScore($playerWithBall, true, $oi);
		$def = self::weightedDuelScore($defender, false, $di);
		return (int) max(-12, min(12, round(($off - $def) / 6)));
	}

	public static function goalkeeperSkill(SimulationPlayer $keeper,string $skill,int $fallback): int {
		if (PlayerRatingService::position($keeper->mainPosition)!=='T') return $fallback;
		foreach (PlayerAttributeDefinitionService::getSlotDefinitions('T') as $index=>$definition) {
			if ($definition['key']!==$skill) continue;
			$value=(int)($keeper->paSlots[$index]??0);
			return $value>=1 && $value<=100?$value:$fallback;
		}
		return $fallback;
	}

	private static function weightedDuelScore(SimulationPlayer $player, $offensive, $primaryIdx) {
		$slots = is_array($player->paSlots) ? array_values($player->paSlots) : array();
		if (count($slots) !== 8) {
			return 50;
		}
		$main = PlayerAttributeDefinitionService::normalizeMainPosition($player->mainPosition);
		$defs = PlayerAttributeDefinitionService::getSlotDefinitions($main);
		$primaryIdx = max(0, min(7, (int) $primaryIdx));
		$sum = 0.0;
		$weight = 0.0;
		for ($i = 0; $i < 8; $i++) {
			$key = isset($defs[$i]['key']) ? (string) $defs[$i]['key'] : '';
			$w = 0.045;
			if ($i === $primaryIdx) {
				$w = 0.42;
			} elseif ($offensive) {
				if (in_array($key, array('dribbling','tempo','technik','ballkontrolle','antritt','beweglichkeit','spielwitz','kreativitaet','uebersicht','abschluss','positionierung','flanken_hineinziehen','flanken_schuss_distanz'), true)) {
					$w = 0.115;
				}
			} else {
				if (in_array($key, array('zweikampf','tackling','balleroberung','stellungsspiel','antizipation','robustheit','konzentration','defensivverhalten','rueckwaertsarbeit','ausdauer'), true)) {
					$w = 0.115;
				}
			}
			$sum += max(1, min(99, (int) $slots[$i])) * $w;
			$weight += $w;
		}
		if ($weight <= 0.0) {
			return 50;
		}
		return (int) max(1, min(99, round($sum / $weight)));
	}
}

?>
