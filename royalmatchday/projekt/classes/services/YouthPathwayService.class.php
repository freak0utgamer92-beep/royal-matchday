<?php

/**
 * Read-only presentation and routing helper for the club's youth pathway.
 *
 * Existing camp, academy and U19 mechanics remain the source of truth. This
 * service only makes their relationship explicit and keeps the reserve stage
 * optional for clubs that do not operate a reserve team.
 */
class YouthPathwayService {

	public static function getClubPathway(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$links = array(
			'professional_club_id' => $clubId,
			'reserve_club_id' => 0,
			'reserve_club_name' => '',
		);

		if ($clubId > 0 && class_exists('ReserveTeamsDataService')) {
			try {
				$links = array_merge($links, ReserveTeamsDataService::getLinkedClubsByClubId($db, $clubId));
			} catch (Exception $e) {
				// A missing reserve must never block the youth area.
			}
		}

		$hasReserve = (int) ($links['reserve_club_id'] ?? 0) > 0;
		$stages = array(
			array('key' => 'scouting', 'label' => 'Scouting & Jugendcamp', 'hint' => 'Talente entdecken und beobachten'),
			array('key' => 'academy', 'label' => 'Akademie', 'hint' => 'Junge oder noch nicht spielreife Talente entwickeln'),
			array('key' => 'u19', 'label' => 'U19', 'hint' => 'Spielpraxis im Jugendteam sammeln'),
		);
		if ($hasReserve) {
			$stages[] = array('key' => 'reserve', 'label' => 'Reserve (optional)', 'hint' => 'Optionaler Zwischenschritt zum Profifußball');
		}
		$stages[] = array('key' => 'professionals', 'label' => 'Profis', 'hint' => 'Profivertrag und Einsatz im ersten Team');

		return array(
			'has_reserve' => $hasReserve,
			'reserve_club_id' => (int) ($links['reserve_club_id'] ?? 0),
			'reserve_club_name' => (string) ($links['reserve_club_name'] ?? ''),
			'professional_club_id' => (int) ($links['professional_club_id'] ?? $clubId),
			'stages' => $stages,
		);
	}

	public static function decorateAcademyPlayers(array $players, array $pathway, $youthThreshold, $reserveThreshold, $minimumAge) {
		foreach ($players as &$player) {
			$age = (int) ($player['age'] ?? 0);
			$youthReadiness = (int) ($player['youth_readiness'] ?? 0);
			$reserveReadiness = (int) ($player['reserve_readiness'] ?? 0);
			$canPromote = $age >= (int) $minimumAge && $youthReadiness >= (int) $youthThreshold;

			if (!$canPromote) {
				$player['pathway_recommendation'] = $youthReadiness >= round((int) $youthThreshold * 0.66)
					? 'Erste U19-Einsätze vorbereiten'
					: 'In der Akademie weiterentwickeln';
				$player['pathway_target'] = 'academy';
			} elseif (!empty($pathway['has_reserve']) && $reserveReadiness >= (int) $reserveThreshold) {
				$player['pathway_recommendation'] = 'U19-reif · spätere Reserve-Option';
				$player['pathway_target'] = 'u19';
			} else {
				$player['pathway_recommendation'] = 'Bereit für die U19';
				$player['pathway_target'] = 'u19';
			}
			$player['can_promote_u19'] = $canPromote;
			$player['development_factors'] = self::getAcademyDevelopmentFactors($player);
		}
		unset($player);
		return $players;
	}

	public static function decorateCampOffers(array $offers) {
		foreach ($offers as &$offer) {
			$age = (int) ($offer['age'] ?? 0);
			$confidence = (int) ($offer['scouting_confidence'] ?? 0);
			$estimatedMax = (int) ($offer['estimated_potential_max'] ?? 0);
			$strength = (int) ($offer['strength'] ?? 0);

			$directU19 = $age >= 16 && $confidence >= 55 && ($strength >= 58 || $estimatedMax >= 78);
			$offer['pathway_target'] = $directU19 ? 'u19' : 'academy';
			$offer['pathway_recommendation'] = $directU19
				? 'Empfehlung: direkt in die U19'
				: 'Empfehlung: zuerst in die Akademie';
			$offer['pathway_reason'] = $directU19
				? 'Alter, Spielreife und Scouting-Sicherheit sprechen für sofortige Jugendspiele.'
				: 'Weitere Beobachtung und Entwicklung schützen das Talent vor einem zu frühen Schritt.';
		}
		unset($offer);
		return $offers;
	}

	public static function getAcademyDevelopmentFactors(array $player) {
		$talent = max(1, min(5, (int) ($player['talent'] ?? 1)));
		$stability = max(0, min(100, (int) ($player['development_stability'] ?? 0)));
		$potential = max(0, min(99, (int) ($player['potential'] ?? 0)));
		$confidence = max(0, min(100, (int) ($player['scouting_confidence'] ?? 0)));
		$readiness = max(0, min(100, (int) ($player['youth_readiness'] ?? 0)));
		return array(
			array('label' => 'Spielpraxis', 'value' => (int) getConfig('youth_academy_matches_per_week', 1) . '× pro Woche', 'hint' => 'Akademiespiele und Einsatzzeit geben einen Entwicklungsbonus.'),
			array('label' => 'Trainingsfokus', 'value' => (string) ($player['training_focus'] ?? 'balanced'), 'hint' => 'Bestimmt, welche Attribute und Positionen bevorzugt lernen.'),
			array('label' => 'Talent', 'value' => $talent . ' / 5', 'hint' => 'Steuert die Lerngeschwindigkeit.'),
			array('label' => 'Potential', 'value' => $potential . ' · Sicherheit ' . $confidence . '%', 'hint' => 'Begrenzt die Entwicklung; Beobachtung macht die Einschätzung genauer.'),
			array('label' => 'Stabilität', 'value' => $stability . '%', 'hint' => 'Bestimmt, wie verlässlich Fortschritte eintreten.'),
			array('label' => 'U19-Reife', 'value' => $readiness . '%', 'hint' => 'Entscheidet mit dem Mindestalter über den nächsten Schritt.'),
		);
	}

	public static function getDevelopmentPolicy() {
		return array(
			'matches_per_week' => max(0, (int) getConfig('youth_academy_matches_per_week', 1)),
			'trainer_weight' => max(0, (int) getConfig('youth_academy_weight_trainer', 10)),
			'training_weight' => max(0, (int) getConfig('youth_academy_weight_training', 15)),
			'match_weight' => max(0, (int) getConfig('youth_academy_weight_match', 10)),
			'random_weight' => max(0, (int) getConfig('youth_academy_weight_random', 5)),
			'minimum_u19_age' => max(14, (int) getConfig('youth_academy_min_age_youth', 15)),
			'u19_readiness' => max(0, (int) getConfig('youth_academy_readiness_youth', 60)),
		);
	}
}

?>
