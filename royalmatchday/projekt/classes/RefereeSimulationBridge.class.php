<?php
/******************************************************
 * Schiedsrichter-Einfluss auf Zweikampf-Karten und Elfmeter nach Fouls.
 ******************************************************/

class RefereeSimulationBridge {

	/**
	 * @param array<string,int> $pTackle keys yellow, red, fair
	 * @param SimulationPlayer|null $cardedPlayer Spieler, der die Karte riskiert (Verteidiger / Gegenspieler).
	 */
	public static function adjustTackleCardProbabilities(array &$pTackle, SimulationMatch $match, $cardedPlayer = null) {
		if (empty($match->refereeProfile) || !is_array($match->refereeProfile)) {
			return;
		}
		$before = $pTackle;
		$p = $match->refereeProfile;

		$st = isset($p['attr_strenge']) ? (int) $p['attr_strenge'] : 50;
		$ku = isset($p['attr_kulanz']) ? (int) $p['attr_kulanz'] : 50;
		$auth = isset($p['attr_autoritaet']) ? (int) $p['attr_autoritaet'] : 50;
		$stress = isset($p['attr_stressresistenz']) ? (int) $p['attr_stressresistenz'] : 50;

		$factor = 0.55 + ($st / 100) * 0.95 - ($ku / 100) * 0.35;
		if (!empty($p['tend_quick_yellow'])) {
			$factor *= 1.28;
		}
		if (!empty($p['tend_few_fouls'])) {
			$factor *= 0.72;
		}
		if (!empty($p['tend_advantage'])) {
			$factor *= 0.86;
		}
		if (!empty($p['tend_physical']) || !empty($p['tend_rustic'])) {
			$factor *= 0.88;
		}
		if (!empty($p['tend_body_contact_fast'])) {
			$factor *= 1.12;
		}
		if (!empty($p['tend_stops_often'])) {
			$factor *= 1.1;
		}

		$imp = 1;
		if (class_exists('RefereeDataService')) {
			$imp = RefereeDataService::matchImportance(array(
				'type' => $match->type,
				'cup_name' => $match->cupName,
				'cup_roundname' => $match->cupRoundName,
			));
		}
		if ($imp >= 65 && !empty($p['tend_nervous_big_games'])) {
			$factor *= 1.15;
		}
		if ($imp >= 65) {
			$factor *= 1.0 + max(0, (50 - $stress)) / 250;
		}

		$redFactor = 1.0 - ($auth / 100) * 0.12;

		$y = max(1, (int) round($pTackle['yellow'] * $factor));
		$r = max(1, (int) round($pTackle['red'] * $redFactor));

		if ($cardedPlayer !== null && !empty($p['tend_home_friendly']) && $cardedPlayer->team && $match->homeTeam) {
			if ($cardedPlayer->team->id == $match->homeTeam->id) {
				$y = max(1, (int) round($y * 0.82));
			}
		}

		if ($y + $r > 96) {
			$scale = 96 / ($y + $r);
			$y = max(1, (int) round($y * $scale));
			$r = max(1, (int) round($r * $scale));
		}
		$pTackle['yellow'] = $y;
		$pTackle['red'] = $r;
		$pTackle['fair'] = max(1, 100 - $y - $r);
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::probabilityAdjustment($match, 'referee', 'card_probability', $before, $pTackle,
				'Strenge, Kulanz, Autoritaet und Tendenzen des Schiedsrichters wurden angewendet.');
		}
	}

	/**
	 * @param array<string,int> $pPenalty
	 */
	public static function adjustPenaltyAfterCardFoul(array &$pPenalty, SimulationMatch $match) {
		if (empty($match->refereeProfile) || !is_array($match->refereeProfile)) {
			return;
		}
		$before = $pPenalty;
		$p = $match->refereeProfile;
		$st = isset($p['attr_strenge']) ? (int) $p['attr_strenge'] : 50;
		$varc = isset($p['attr_var_kompetenz']) ? (int) $p['attr_var_kompetenz'] : 50;

		$bonus = (int) round(($st - 50) / 5 + ($varc - 50) / 10);
		$t = max(1, min(45, (int) $pPenalty[TRUE] + $bonus));
		$pPenalty[TRUE] = $t;
		$pPenalty[FALSE] = max(1, 100 - $t);
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::probabilityAdjustment($match, 'referee', 'penalty_probability', $before, $pPenalty,
				'Strenge und VAR-Kompetenz des Schiedsrichters wurden angewendet.');
		}
	}
}
