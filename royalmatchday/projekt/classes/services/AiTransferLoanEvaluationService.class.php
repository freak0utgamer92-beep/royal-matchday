<?php
/**
 * Bewertet Leihanfragen aus Sicht des abgebenden KI-Vereins.
 *
 * Entscheidend ist nicht die Größe des Zielvereins, sondern ob der Spieler dort
 * realistisch mehr Spielzeit erhält, sportlich passend eingesetzt werden kann
 * und beim Stammverein entbehrlich ist.
 */
class AiTransferLoanEvaluationService {

	public static function evaluate(DbConnection $db, $lenderClubId, $borrowerClubId, array $player, array $offer, array $profile) {
		$group = AiTransferSquadAnalysisService::positionGroupForMain((string) ($player['position_main'] ?? ''));
		$analysis = AiTransferSquadAnalysisService::analyzeClub($db, (int) $lenderClubId);
		foreach ((array) ($analysis['needs'] ?? array()) as $need) {
			if ((string) ($need['group'] ?? '') === $group && (int) ($need['priority_score'] ?? 0) >= 75) {
				return self::result(false, 'loan_needed_by_parent', 0,
					'Der Stammverein benötigt den Spieler wegen einer dringenden Kaderlücke selbst.');
			}
		}

		$strength = (int) ($player['w_staerke'] ?? 0);
		$age = (int) ($player['age'] ?? 25);
		$competition = self::borrowerCompetition($db, (int) $borrowerClubId, $group, $strength);
		$promised = max(0, min(100, (int) ($offer['loan_min_play_pct'] ?? 0)));
		$chance = 72 - ($competition['stronger'] * 18) - ($competition['similar'] * 7);
		if ($competition['coverage'] < 2.0) {
			$chance += 18;
		}
		if ($promised > 0) {
			$chance = (int) round(($chance * 0.7) + ($promised * 0.3));
		}
		$chance = max(5, min(95, $chance));

		$minimum = method_exists('AiTransferConfigService', 'loanMinimumPlayingChance')
			? AiTransferConfigService::loanMinimumPlayingChance()
			: 60;
		if ($age >= 24) {
			$minimum = max(45, $minimum - 10);
		}
		if ($chance < $minimum) {
			return self::result(false, 'loan_playtime_too_low', $chance,
				'Die erwartete Einsatzchance beim Leihverein beträgt nur ' . $chance . ' %.');
		}

		$marketValue = max(1, (int) ($player['marktwert'] ?? 0));
		$option = max(0, (int) ($offer['loan_buy_option_price'] ?? 0));
		$obligation = max(0, (int) ($offer['loan_buy_obligation_price'] ?? 0));
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ($age <= 23 && ($philosophy === 'talent' || $strength >= 65)) {
			$effectiveOption = $obligation > 0 ? $obligation : $option;
			if ($effectiveOption > 0 && $effectiveOption < (int) round($marketValue * 1.15)) {
				return self::result(false, 'loan_option_too_low', $chance,
					'Für den jungen Spieler ist die Kaufoption aus Sicht des Stammvereins zu niedrig.');
			}
		}

		$salaryShare = max(0, min(100, (int) ($offer['loan_salary_share_pct'] ?? 0)));
		if ($age >= 24 && $salaryShare < 35 && (string) ($profile['philosophy'] ?? '') === 'budget') {
			return self::result(false, 'loan_salary_share_too_low', $chance,
				'Die Gehaltsübernahme ist für den wirtschaftlich handelnden Stammverein zu niedrig.');
		}

		return self::result(true, 'loan_development_fit', $chance,
			'Die erwartete Einsatzchance beträgt ' . $chance . ' % und verbessert die Spielpraxis voraussichtlich.');
	}

	private static function borrowerCompetition(DbConnection $db, $clubId, $group, $strength) {
		$coverage = 0.0;
		$stronger = 0;
		$similar = 0;
		$q = @$db->connection->query(
			"SELECT position_main,position_second,position_third,w_staerke FROM spieler"
			. " WHERE status='1' AND verein_id=" . (int) $clubId
		);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$weight = 0.0;
				if (AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_main'] ?? '')) === $group) {
					$weight = 1.0;
				} elseif (AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_second'] ?? '')) === $group) {
					$weight = 0.55;
				} elseif (AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_third'] ?? '')) === $group) {
					$weight = 0.35;
				}
				if ($weight <= 0) {
					continue;
				}
				$coverage += $weight;
				$otherStrength = (int) ($row['w_staerke'] ?? 0);
				if ($otherStrength > $strength + 3) {
					$stronger++;
				} elseif ($otherStrength >= $strength - 4) {
					$similar++;
				}
			}
			$q->free();
		}
		return array('coverage' => $coverage, 'stronger' => $stronger, 'similar' => $similar);
	}

	private static function result($accepted, $code, $chance, $explanation) {
		return array(
			'accepted' => (bool) $accepted,
			'code' => (string) $code,
			'playing_chance' => (int) $chance,
			'explanation' => (string) $explanation,
		);
	}
}
?>
