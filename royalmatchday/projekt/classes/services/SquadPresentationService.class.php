<?php
/******************************************************
 * Kader-Seite: Karten-UI (Stats, Kreis-Stufen, Form, Vertrag, Filter-Hilfen).
 ******************************************************/

class SquadPresentationService {

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function normalizeStrengthKeys(array $player) {
		if (isset($player['strength_technic']) && !isset($player['strength_technique'])) {
			$player['strength_technique'] = $player['strength_technic'];
		}
		return $player;
	}

	/**
	 * Farbstufe für Stärke-Kreis (rot … gold).
	 *
	 * @return string weak|average|good|star|worldclass
	 */
	public static function computeCircleTier(array $player) {
		$s = (float) (isset($player['strength']) ? $player['strength'] : 0);
		if ($s >= 84) {
			return 'worldclass';
		}
		if ($s >= 78) {
			return 'star';
		}
		if ($s >= 65) {
			return 'good';
		}
		if ($s >= 55) {
			return 'average';
		}
		return 'weak';
	}

	/**
	 * @return string One of ContractStatus::* presentation states.
	 */
	public static function computeContractStatus(array $player) {
		if ((int) (isset($player['lending_matches']) ? $player['lending_matches'] : 0) > 0) {
			return ContractStatus::ON_LOAN;
		}
		$m = (int) (isset($player['contract_matches']) ? $player['contract_matches'] : 0);
		$warn = (int) getConfig('contract_max_number_of_remaining_matches');
		if ($warn < 1) {
			$warn = 1;
		}
		if ($m <= 0) {
			return ContractStatus::EXPIRED;
		}
		if ($m <= 1) {
			return ContractStatus::ENDING;
		}
		if ($m <= max(2, $warn + 1)) {
			return ContractStatus::SHORT;
		}
		return ContractStatus::LONG;
	}

	/**
	 * @return array{dots: array<int,string>, rating: float|null}
	 */
	public static function computeFormPresentation(array $player) {
		$nl = (float) (isset($player['note_last']) ? $player['note_last'] : 0);
		$fr = (int) (isset($player['strength_freshness']) ? $player['strength_freshness'] : 0);
		$zuf = (int) (isset($player['strength_satisfaction']) ? $player['strength_satisfaction'] : 0);
		$kon = (int) (isset($player['strength_stamina']) ? $player['strength_stamina'] : 0);

		$dots = array();
		$dots[] = self::_dotFromMatchNote($nl);
		$dots[] = self::_dotFromPercent($fr);
		$dots[] = self::_dotFromPercent($zuf);
		$dots[] = self::_dotFromPercent($kon);

		$rating = ($nl > 0.05) ? $nl : null;
		return array('dots' => $dots, 'rating' => $rating);
	}

	/**
	 * @return string up|down|flat
	 */
	public static function computeMarketValueTrend(array $player) {
		$nl = (float) (isset($player['note_last']) ? $player['note_last'] : 0);
		$ns = (float) (isset($player['note_average']) ? $player['note_average'] : 0);
		if ($nl < 0.05 && $ns < 0.05) {
			return 'flat';
		}
		if ($nl >= $ns + 0.25) {
			return 'up';
		}
		if ($nl <= $ns - 0.25 && $nl > 0.05) {
			return 'down';
		}
		return 'flat';
	}

	/**
	 * @param array<string,mixed> $player
	 */
	public static function hasPositionAdjustSwapOption(array $player) {
		if (class_exists('SquadRosterViewHelper')) {
			return count(SquadRosterViewHelper::getPositionAdjustDirections($player)) > 0;
		}
		$codes = array(
			isset($player['position_main']) ? (string) $player['position_main'] : '',
			isset($player['position_second']) ? (string) $player['position_second'] : '',
			isset($player['position_third']) ? (string) $player['position_third'] : '',
		);
		$pairs = array(array('LV', 'LM'), array('RV', 'RM'));
		foreach ($pairs as $pair) {
			if (in_array($pair[0], $codes, true) && in_array($pair[1], $codes, true)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Positionsanpassung-Hinweis nur wenn Tausch möglich und noch freie Wechsel.
	 *
	 * @param array<string,mixed> $player
	 */
	public static function shouldShowPositionAdjustUsage(array $player) {
		return false;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function enrichSquadPlayer(array $player) {
		$p = self::normalizeStrengthKeys($player);
		if (class_exists('TransfermarketPresentationService')) {
			$p['card_stats'] = TransfermarketPresentationService::computeCardStats($p);
		} else {
			$s = (float) (isset($p['strength']) ? $p['strength'] : 0);
			$p['card_stats'] = array(
				'ges' => max(1, min(100, $s)),
				'off' => $s, 'def' => $s, 'pas' => $s, 'tem' => $s, 'phy' => $s, 'for' => $s,
			);
		}
		$p['squad_circle_tier'] = self::computeCircleTier($p);
		$p['squad_contract_status'] = self::computeContractStatus($p);
		$p['squad_form'] = self::computeFormPresentation($p);
		$p['squad_mv_trend'] = self::computeMarketValueTrend($p);
		$p['squad_show_position_adjust_usage'] = self::shouldShowPositionAdjustUsage($p);
		$p['squad_form_trend'] = self::computeFormTrendKey($p);
		$p['squad_has_training_boost'] = isset($p['einzeltraining']) && (string) $p['einzeltraining'] === '1';
		$p['squad_development_delta'] = self::computeDevelopmentDelta($p);
		return $p;
	}

	/**
	 * @param array<int,array<string,mixed>> $players
	 * @return array<string,mixed>
	 */
	public static function buildSidebarAggregates(array $players) {
		$byMain = array();
		$injured = 0;
		$cLong = 0;
		$cShort = 0;
		$cEnding = 0;
		$cExpired = 0;
		$cLoan = 0;

		foreach ($players as $pl) {
			$pm = isset($pl['position_main']) ? trim((string) $pl['position_main']) : '';
			if ($pm !== '') {
				if (!isset($byMain[$pm])) {
					$byMain[$pm] = 0;
				}
				$byMain[$pm]++;
			}
			if ((int) (isset($pl['matches_injured']) ? $pl['matches_injured'] : 0) > 0) {
				$injured++;
			}
			$st = self::computeContractStatus($pl);
			if ($st === ContractStatus::ON_LOAN) {
				$cLoan++;
			} elseif ($st === ContractStatus::LONG) {
				$cLong++;
			} elseif ($st === ContractStatus::SHORT) {
				$cShort++;
			} elseif ($st === ContractStatus::ENDING) {
				$cEnding++;
			} elseif ($st === ContractStatus::EXPIRED) {
				$cExpired++;
			}
		}

		$top = $players;
		usort($top, function ($a, $b) {
			$na = (float) (isset($a['note_last']) ? $a['note_last'] : 0);
			$nb = (float) (isset($b['note_last']) ? $b['note_last'] : 0);
			if ($na === $nb) {
				return 0;
			}
			return ($na < $nb) ? 1 : -1;
		});
		$top3 = array();
		foreach ($top as $row) {
			$nl = (float) (isset($row['note_last']) ? $row['note_last'] : 0);
			if ($nl < 5.5) {
				continue;
			}
			$top3[] = self::enrichSquadPlayer($row);
			if (count($top3) >= 3) {
				break;
			}
		}

		return array(
			'counts_by_main' => $byMain,
			'injured_count' => $injured,
			'contract_long' => $cLong,
			'contract_short' => $cShort,
			'contract_ending' => $cEnding,
			'contract_expired' => $cExpired,
			'contract_on_loan' => $cLoan,
			'top_form' => $top3,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $players
	 * @return array<string,mixed>
	 */
	public static function computeSquadKpis(array $players) {
		$n = count($players);
		$sumStr = 0;
		$sumAge = 0;
		$sumSal = 0;
		foreach ($players as $pl) {
			$sumStr += (float) (isset($pl['strength']) ? $pl['strength'] : 0);
			$sumAge += (int) (isset($pl['age']) ? $pl['age'] : 0);
			$sumSal += (int) (isset($pl['contract_salary']) ? $pl['contract_salary'] : 0);
		}
		return array(
			'count' => $n,
			'avg_strength' => $n > 0 ? PlayerRatingService::precise($sumStr / $n) : 0,
			'avg_age' => $n > 0 ? round($sumAge / $n, 1) : 0,
			'salary_season_total' => $sumSal,
		);
	}

	private static function _dotFromMatchNote($v) {
		if ($v < 0.1) {
			return 'neutral';
		}
		if ($v >= 7.5) {
			return 'good';
		}
		if ($v >= 6.2) {
			return 'mid';
		}
		return 'bad';
	}

	private static function _dotFromPercent($v) {
		if ($v >= 88) {
			return 'good';
		}
		if ($v >= 68) {
			return 'mid';
		}
		return 'bad';
	}

	/**
	 * @return string up|down|flat
	 */
	public static function computeFormTrendKey(array $player) {
		$nl = (float) (isset($player['note_last']) ? $player['note_last'] : 0);
		$ns = (float) (isset($player['note_average']) ? $player['note_average'] : 0);
		if ($nl < 0.1 && $ns < 0.1) {
			return 'flat';
		}
		if ($nl >= $ns + 0.35) {
			return 'up';
		}
		if ($nl <= $ns - 0.35 && $nl > 0.05) {
			return 'down';
		}
		return 'flat';
	}

	/**
	 * Heuristisches „Entwicklung“-Plus aus Potenzial vs. aktuelle Stärke (Orientierung, keine Historie).
	 *
	 * @return int|null
	 */
	public static function computeDevelopmentDelta(array $player) {
		$pot = (int) (isset($player['potential']) ? $player['potential'] : 0);
		$s = (float) (isset($player['strength']) ? $player['strength'] : 0);
		if ($pot < 1 || $pot <= $s + 2) {
			return null;
		}
		$gap = $pot - $s;
		return max(1, min(5, (int) round($gap / 7)));
	}
}
