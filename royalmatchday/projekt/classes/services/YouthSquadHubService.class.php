<?php

/**
 * Read-only presentation logic for the U19 squad hub.
 *
 * Recommendations are deterministic and use only existing youth data. They
 * are guidance, not an automatic promotion decision.
 */
class YouthSquadHubService {

	public static function build(DbConnection $db, array $players, array $pathway) {
		$total = count($players);
		$sumStrength = 0;
		$sumAge = 0;
		$sumDevelopment = 0;
		$recommendations = array('professional' => 0, 'reserve' => 0, 'youth' => 0, 'observe' => 0);
		$development = array('improved' => 0, 'stable' => 0, 'declined' => 0);
		$potentialGroups = array('top' => 0, 'good' => 0, 'open' => 0, 'observe' => 0);

		$avgStrength = 0;
		foreach ($players as $player) {
			$sumStrength += (float) ($player['strength'] ?? 0);
		}
		if ($total > 0) {
			$avgStrength = $sumStrength / $total;
		}

		$decorated = array();
		foreach ($players as $player) {
			$player = self::decoratePlayer($player, $avgStrength, !empty($pathway['has_reserve']));
			$decorated[] = $player;
			$sumAge += (int) $player['age'];
			$sumDevelopment += (float) $player['youth_development_percent'];
			$recommendations[$player['youth_recommendation_key']]++;
			$development[$player['youth_development_group']]++;
			$potentialGroups[$player['youth_potential_group']]++;
		}

		$topTalent = null;
		if (count($decorated)) {
			$ranking = $decorated;
			usort($ranking, function ($a, $b) {
				$scoreA = ((int) $a['youth_potential']) * 1000 + ((float) $a['strength']) * 10 + (int) $a['youth_development_score'];
				$scoreB = ((int) $b['youth_potential']) * 1000 + ((float) $b['strength']) * 10 + (int) $b['youth_development_score'];
				return $scoreA === $scoreB ? 0 : ($scoreA > $scoreB ? -1 : 1);
			});
			$topTalent = $ranking[0];
		}

		$academy = array('level' => 1, 'training_quality' => 55, 'last_development_ts' => 0);
		if (class_exists('YouthAcademyDataService')) {
			try {
				$clubId = count($players) ? (int) ($players[0]['team_id'] ?? 0) : (int) ($pathway['professional_club_id'] ?? 0);
				if ($clubId > 0) {
					$academy = array_merge($academy, (array) YouthAcademyDataService::getAcademy($db, $clubId));
				}
			} catch (Throwable $e) {
				// The U19 overview must remain usable when the optional academy is not installed yet.
			}
		}

		$cycleDays = max(1, (int) floor(7 / max(1, (int) getConfig('youth_academy_matches_per_week', 1))));
		$lastAssessment = (int) ($academy['last_development_ts'] ?? 0);
		$nextAssessment = $lastAssessment > 0 ? $lastAssessment + $cycleDays * 86400 : getNowAsTimestamp() + $cycleDays * 86400;
		$daysUntil = max(0, (int) ceil(($nextAssessment - getNowAsTimestamp()) / 86400));

		return array(
			'players' => $decorated,
			'kpi' => array(
				'count' => $total,
				'avg_strength' => $total ? PlayerRatingService::precise($sumStrength / $total) : 0,
				'avg_age' => $total ? round($sumAge / $total, 1) : 0,
				'top_talents' => (int) $potentialGroups['top'],
				'recommendations' => (int) ($recommendations['professional'] + $recommendations['reserve']),
			),
			'academy' => array(
				'level' => max(1, (int) ($academy['level'] ?? 1)),
				'training_quality' => max(0, min(100, (int) ($academy['training_quality'] ?? 55))),
				'next_assessment_ts' => $nextAssessment,
				'days_until_assessment' => $daysUntil,
				'development_percent' => $total ? round($sumDevelopment / $total, 1) : 0,
			),
			'recommendations' => $recommendations,
			'development' => $development,
			'potential_groups' => $potentialGroups,
			'top_talent' => $topTalent,
		);
	}

	private static function decoratePlayer(array $player, $avgStrength, $hasReserve) {
		$strength = max(0, min(99, (float) ($player['strength'] ?? 0)));
		$age = max(14, min(21, (int) ($player['age'] ?? 16)));
		$potential = max(
			$strength,
			(int) ($player['potenzial'] ?? 0),
			(int) ($player['potenzial_band_max'] ?? 0)
		);
		if ($potential < 1) {
			$potential = min(99, $strength + 10);
		}
		$stars = self::potentialStars($potential);
		$trend = (int) ($player['potenzial_trend'] ?? 0);
		$lastChange = (int) ($player['strength_last_change'] ?? 0);
		$developmentRate = (int) ($player['development_rate'] ?? 100);
		if ($developmentRate < 1) {
			$developmentRate = 100;
		}
		$developmentScore = ($lastChange * 18) + ($trend * 14) + ($developmentRate - 100);
		$developmentPercent = round(($developmentRate - 100) / 10 + $lastChange, 1);
		$matches = max(0, (int) ($player['st_matches'] ?? 0));
		$goals = max(0, (int) ($player['st_goals'] ?? 0));
		$assists = max(0, (int) ($player['st_assists'] ?? 0));
		$gap = max(0, $potential - $strength);

		if ($developmentScore >= 25) {
			$developmentLabel = 'Explodiert';
			$developmentGroup = 'improved';
			$developmentIcon = '▲';
		} elseif ($developmentScore >= 7) {
			$developmentLabel = 'Gute Entwicklung';
			$developmentGroup = 'improved';
			$developmentIcon = '▲';
		} elseif ($developmentScore <= -12) {
			$developmentLabel = 'Rückschritt';
			$developmentGroup = 'declined';
			$developmentIcon = '▼';
		} elseif ($developmentScore < 0) {
			$developmentLabel = 'Stagnation';
			$developmentGroup = 'stable';
			$developmentIcon = '▼';
		} else {
			$developmentLabel = 'Stabil';
			$developmentGroup = 'stable';
			$developmentIcon = '►';
		}

		$proScore = 0;
		$proScore += max(0, $strength - max(58, (int) round($avgStrength))) * 4;
		$proScore += $age >= 18 ? 20 : ($age === 17 ? 9 : 0);
		$proScore += $matches >= 12 ? 14 : ($matches >= 6 ? 7 : 0);
		$proScore += $gap <= 9 ? 15 : 0;
		$proScore += max(-10, min(20, $developmentScore));
		$reserveScore = ($strength - max(48, (int) round($avgStrength - 5))) * 3 + ($age >= 17 ? 14 : 0) + min(12, $matches);

		$reasons = array();
		if ($strength >= max(62, $avgStrength + 7) && $age >= 17 && $proScore >= 45) {
			$key = 'professional';
			$label = 'Zu Profis hochziehen';
			$hint = 'Bereit für den Profikader';
			$reasons[] = 'Stärke deutlich über dem Jugendniveau';
			$reasons[] = $gap <= 9 ? 'Potential bereits weit ausgeschöpft' : 'Leistung und Reife sprechen für höhere Aufgaben';
		} elseif ($hasReserve && $strength >= 52 && $age >= 16 && $reserveScore >= 20) {
			$key = 'reserve';
			$label = 'Zu Reserve hochziehen';
			$hint = 'Im Erwachsenenfußball weiterentwickeln';
			$reasons[] = 'Stärke für den nächsten Entwicklungsschritt ausreichend';
			$reasons[] = 'Profikader ist aktuell noch ein zu großer Sprung';
		} elseif (($stars >= 4 && $gap >= 18 && $matches < 5) || $developmentScore <= -12) {
			$key = 'observe';
			$label = 'Weiter beobachten';
			$hint = 'Entwicklung genauer verfolgen';
			$reasons[] = $developmentScore <= -12 ? 'Entwicklung zuletzt unter Erwartung' : 'Hohes Potential, aber noch wenig belastbare Spielpraxis';
			$reasons[] = 'Vor dem nächsten Schritt weitere Daten sammeln';
		} else {
			$key = 'youth';
			$label = 'In Jugend lassen';
			$hint = $age <= 16 ? 'Regelmäßige Jugendspiele sichern' : 'Entwicklung in der U19 fortsetzen';
			$reasons[] = $age <= 16 ? 'Alter spricht für weitere behutsame Entwicklung' : 'Regelmäßige Einsätze sind aktuell wertvoller';
			$reasons[] = $gap >= 12 ? 'Noch deutliches Entwicklungspotential vorhanden' : 'Leistungsniveau weiter stabilisieren';
		}

		$player['youth_potential'] = $potential;
		$player['youth_potential_stars'] = $stars;
		$player['youth_potential_group'] = $stars >= 5 ? 'top' : ($stars >= 4 ? 'good' : ($key === 'observe' ? 'observe' : 'open'));
		$player['youth_development_score'] = $developmentScore;
		$player['youth_development_percent'] = $developmentPercent;
		$player['youth_development_label'] = $developmentLabel;
		$player['youth_development_group'] = $developmentGroup;
		$player['youth_development_icon'] = $developmentIcon;
		$player['youth_recommendation_key'] = $key;
		$player['youth_recommendation_label'] = $label;
		$player['youth_recommendation_hint'] = $hint;
		$player['youth_recommendation_reasons'] = $reasons;
		$player['youth_personality'] = self::personality($player, $developmentRate, $matches, $gap);
		$player['youth_coach_opinion'] = self::coachOpinion($key, $developmentLabel, $stars);
		$player['youth_stats'] = array('matches' => $matches, 'goals' => $goals, 'assists' => $assists);
		return $player;
	}

	public static function potentialStars($potential) {
		if ($potential >= 85) return 5;
		if ($potential >= 72) return 4;
		if ($potential >= 58) return 3;
		if ($potential >= 45) return 2;
		return 1;
	}

	private static function personality(array $player, $developmentRate, $matches, $gap) {
		if ($developmentRate >= 120) return 'Ehrgeizig';
		if ($matches >= 10) return 'Konsequent';
		if ($gap >= 20) return 'Lernwillig';
		$position = strtoupper((string) ($player['position_main'] ?? ''));
		if (in_array($position, array('T', 'LV', 'IV', 'RV', 'DM'), true)) return 'Diszipliniert';
		if (in_array($position, array('OM', 'LM', 'RM', 'LS', 'MS', 'RS'), true)) return 'Kreativ';
		return 'Ausgeglichen';
	}

	private static function coachOpinion($key, $developmentLabel, $stars) {
		if ($key === 'professional') return 'Ist bereit für höhere Aufgaben und sollte an den Profikader herangeführt werden.';
		if ($key === 'reserve') return 'Der nächste sinnvolle Schritt ist regelmäßige Spielpraxis in der Reserve.';
		if ($key === 'observe') return 'Das Talent ist erkennbar, die Entwicklung muss aber noch genauer beobachtet werden.';
		if ($developmentLabel === 'Explodiert') return 'Entwickelt sich außergewöhnlich schnell. Regelmäßige Einsätze beibehalten.';
		if ($stars >= 4) return 'Großes Potential, aber ein behutsamer Aufbau ist derzeit die beste Entscheidung.';
		return 'Noch mindestens eine Entwicklungsphase in der Jugend einplanen.';
	}
}

?>
