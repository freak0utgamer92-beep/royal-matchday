<?php
/******************************************************
 * Spielerprofil: Transfer- & Leihhistorie (Timeline, Karrierepfad, Summary).
 ******************************************************/

class PlayerTransferHistoryService {

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param I18n $i18n
	 * @param int $playerId
	 * @param array<int,array<string,mixed>> $transfers
	 * @param array<int,array<string,mixed>> $loanHistory
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function buildProfilePayload(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $playerId, array $transfers, array $loanHistory, array $player) {
		$currency = (string) $websoccer->getConfig('game_currency');
		$enriched = self::enrichTransfers($websoccer, $db, $playerId, $transfers);
		$timeline = self::buildTimeline($websoccer, $db, $i18n, $enriched, $loanHistory, $currency);
		$summary = self::buildSummary($timeline, $currency, $player);
		$careerPath = self::buildCareerPath($timeline, $player);

		return array(
			'has_items' => count($timeline) > 0,
			'timeline' => $timeline,
			'summary' => $summary,
			'career_path' => $careerPath,
			'currency' => $currency,
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichTransfers(WebSoccer $websoccer, DbConnection $db, $playerId, array $transfers) {
		if (!count($transfers)) {
			return array();
		}
		$playerId = (int) $playerId;
		$whereCondition = 'T.spieler_id = %d AND COALESCE(T.reversed_at,0)=0 ORDER BY T.datum DESC';
		$enriched = TransfermarketDataService::getCompletedTransfersForFeed(
			$websoccer, $db, $whereCondition, array($playerId), 0, 50
		);
		if (count($enriched)) {
			return $enriched;
		}
		return $transfers;
	}

	/**
	 * @param array<int,array<string,mixed>> $transfers
	 * @param array<int,array<string,mixed>> $loanHistory
	 * @return array<int,array<string,mixed>>
	 */
	public static function buildTimeline(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $transfers, array $loanHistory, $currency) {
		$events = array();
		$loanKeys = array();

		foreach ($transfers as $t) {
			$events[] = self::_eventFromTransfer($websoccer, $i18n, $t, $currency);
			if (self::_isLoanTransfer($t)) {
				$fromId = (int) ($t['from_id'] ?? 0);
				$toId = (int) ($t['to_id'] ?? 0);
				$ts = (int) ($t['transfer_date'] ?? 0);
				$loanKeys[self::_loanKey($fromId, $toId, $ts)] = true;
				$loanKeys[self::_loanKey($fromId, $toId, $ts - 86400)] = true;
				$loanKeys[self::_loanKey($fromId, $toId, $ts + 86400)] = true;
			}
		}

		foreach ($loanHistory as $loan) {
			$lenderId = (int) ($loan['lender_team_id'] ?? 0);
			$borrowerId = (int) ($loan['borrower_team_id'] ?? 0);
			$startTs = (int) ($loan['start_ts'] ?? 0);
			$key = self::_loanKey($lenderId, $borrowerId, $startTs);
			if (!isset($loanKeys[$key])) {
				$events[] = self::_eventFromLoanContract($websoccer, $db, $i18n, $loan, $currency, false);
			}
			$status = (string) ($loan['status'] ?? '');
			if ($status === 'returned') {
				$endTs = (int) ($loan['resolved_ts'] ?? 0);
				if ($endTs < 1) {
					$endTs = (int) ($loan['end_ts'] ?? 0);
				}
				if ($endTs > 0) {
					$events[] = self::_eventFromLoanContract($websoccer, $db, $i18n, $loan, $currency, true);
				}
			}
		}

		usort($events, function ($a, $b) {
			return (int) ($b['sort_ts'] ?? 0) - (int) ($a['sort_ts'] ?? 0);
		});

		$maxFee = 0;
		foreach ($events as $ev) {
			if (!empty($ev['is_loan']) || !empty($ev['is_youth'])) {
				continue;
			}
			$fee = (int) ($ev['fee_amount'] ?? 0);
			if ($fee > $maxFee) {
				$maxFee = $fee;
			}
		}
		foreach ($events as &$ev) {
			$fee = (int) ($ev['fee_amount'] ?? 0);
			$ev['is_record'] = ($maxFee > 0 && $fee === $maxFee && empty($ev['is_loan']) && empty($ev['is_youth']) && empty($ev['is_return']));
		}
		unset($ev);

		return $events;
	}

	/**
	 * @param array<int,array<string,mixed>> $timeline
	 * @return array<string,mixed>
	 */
	public static function buildSummary(array $timeline, $currency, array $player) {
		$totalFees = 0;
		$transferCount = 0;
		$loanCount = 0;
		$highestFee = 0;
		$highestLabel = '';
		$clubs = array();
		$countries = array();

		foreach ($timeline as $ev) {
			if (!empty($ev['is_return'])) {
				continue;
			}
			$fromId = (int) ($ev['from_id'] ?? 0);
			$toId = (int) ($ev['to_id'] ?? 0);
			if ($fromId > 0) {
				$clubs[$fromId] = $ev['from_name'] ?? '';
			}
			if ($toId > 0) {
				$clubs[$toId] = $ev['to_name'] ?? '';
			}
			$fc = trim((string) ($ev['from_country'] ?? ''));
			$tc = trim((string) ($ev['to_country'] ?? ''));
			if ($fc !== '') {
				$countries[$fc] = true;
			}
			if ($tc !== '') {
				$countries[$tc] = true;
			}
			if (!empty($ev['is_loan'])) {
				$loanCount++;
				continue;
			}
			if (!empty($ev['is_youth'])) {
				continue;
			}
			$fee = (int) ($ev['fee_amount'] ?? 0);
			$transferCount++;
			$totalFees += $fee;
			if ($fee > $highestFee) {
				$highestFee = $fee;
				$highestLabel = trim((string) ($ev['from_name'] ?? '')) . ' → ' . trim((string) ($ev['to_name'] ?? ''));
			}
		}

		$countryList = array_keys($countries);
		sort($countryList);

		return array(
			'total_fees' => $totalFees,
			'total_fees_label' => self::formatMoney($totalFees, $currency),
			'transfer_count' => $transferCount,
			'loan_count' => $loanCount,
			'highest_fee' => $highestFee,
			'highest_fee_label' => self::formatMoney($highestFee, $currency),
			'highest_transfer_label' => $highestLabel,
			'clubs_count' => count($clubs),
			'countries_count' => count($countryList),
			'countries' => $countryList,
			'has_record' => $highestFee > 0,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $timeline
	 * @return array<int,array<string,mixed>>
	 */
	public static function buildCareerPath(array $timeline, array $player) {
		$asc = $timeline;
		usort($asc, function ($a, $b) {
			return (int) ($a['sort_ts'] ?? 0) - (int) ($b['sort_ts'] ?? 0);
		});

		$nodes = array();
		$currentTeamId = (int) (isset($player['team_id']) ? $player['team_id'] : (isset($player['verein_id']) ? $player['verein_id'] : 0));

		// Erster Verein vor dem ersten Transfer (from_id des ältesten Eintrags).
		if (count($asc)) {
			$firstEv = $asc[0];
			$fromId = (int) ($firstEv['from_id'] ?? 0);
			$firstYear = (int) date('Y', (int) ($firstEv['sort_ts'] ?? 0));
			if ($fromId > 0 && $firstYear > 0) {
				$nodes[] = array(
					'team_id' => $fromId,
					'name' => (string) ($firstEv['from_name'] ?? ''),
					'logo' => (string) ($firstEv['from_logo'] ?? ''),
					'year_from' => null,
					'year_to' => $firstYear,
					'label' => '–' . $firstYear,
					'is_loan' => false,
					'is_current' => ($currentTeamId > 0 && $fromId === $currentTeamId),
				);
			}
		}

		foreach ($asc as $ev) {
			$clubId = (int) ($ev['to_id'] ?? 0);
			if ($clubId < 1) {
				continue;
			}
			$year = (int) date('Y', (int) ($ev['sort_ts'] ?? 0));
			if (count($nodes) && (int) $nodes[count($nodes) - 1]['team_id'] === $clubId && empty($ev['is_return'])) {
				continue;
			}
			if (count($nodes)) {
				$prevIdx = count($nodes) - 1;
				$nodes[$prevIdx]['year_to'] = $year;
				$yFrom = (int) $nodes[$prevIdx]['year_from'];
				$nodes[$prevIdx]['label'] = $yFrom === $year
					? (string) $yFrom
					: $yFrom . '–' . substr((string) $year, 2);
			}
			$nodes[] = array(
				'team_id' => $clubId,
				'name' => (string) ($ev['to_name'] ?? ''),
				'logo' => (string) ($ev['to_logo'] ?? ''),
				'year_from' => $year,
				'year_to' => null,
				'label' => (string) $year,
				'is_loan' => !empty($ev['is_loan']) && empty($ev['is_return']),
				'is_current' => false,
			);
		}

		if (count($nodes)) {
			$lastIdx = count($nodes) - 1;
			$nodes[$lastIdx]['label'] = $nodes[$lastIdx]['year_from'] . '–heute';
			$nodes[$lastIdx]['is_current'] = ($currentTeamId > 0 && (int) $nodes[$lastIdx]['team_id'] === $currentTeamId);
		}

		return $nodes;
	}

	private static function _eventFromTransfer(WebSoccer $websoccer, I18n $i18n, array $t, $currency) {
		$ts = (int) ($t['transfer_date'] ?? 0);
		$isLoan = self::_isLoanTransfer($t);
		$isYouth = strlen(trim((string) ($t['transfer_youth_promotion'] ?? ''))) > 0;
		$fee = self::_transferFeeAmount($t, $isLoan);

		$type = 'transfer';
		$typeLabel = 'Transfer';
		if ($isLoan) {
			$type = 'loan';
			$typeLabel = $i18n->getMessage('transfer_list_badge_loan');
		} elseif ($isYouth) {
			$type = 'youth';
			$typeLabel = $i18n->getMessage('transfer_youth_badge_pro');
		} elseif ($fee < 1) {
			$type = 'free';
			$typeLabel = 'Ablösefrei';
		}

		$contractMatches = (int) ($t['contract_matches'] ?? 0);
		$contractLabel = $contractMatches > 0
			? $contractMatches . ' ' . ($contractMatches === 1 ? 'Saison' : 'Saisons')
			: '—';

		return self::_packEvent(array(
			'id' => 't-' . (int) ($t['transfer_id'] ?? 0),
			'sort_ts' => $ts,
			'date_label' => $ts > 0 ? $websoccer->getFormattedDate($ts) : '—',
			'season_label' => self::seasonLabelFromTs($ts),
			'type' => $type,
			'type_label' => $typeLabel,
			'accent_class' => self::_accentClass($type, $fee),
			'from_id' => (int) ($t['from_id'] ?? 0),
			'from_name' => (string) ($t['from_name'] ?? '—'),
			'from_logo' => (string) ($t['from_picture'] ?? ''),
			'from_league' => (string) ($t['from_league_name'] ?? ''),
			'from_country' => (string) ($t['from_league_land'] ?? ''),
			'to_id' => (int) ($t['to_id'] ?? 0),
			'to_name' => (string) ($t['to_name'] ?? '—'),
			'to_logo' => (string) ($t['to_picture'] ?? ''),
			'to_league' => (string) ($t['to_league_name'] ?? ''),
			'to_country' => (string) ($t['to_league_land'] ?? ''),
			'fee_amount' => $fee,
			'fee_label' => self::formatFeeLabel($t, $fee, $isLoan, $currency, $i18n),
			'contract_label' => $contractLabel,
			'market_value_label' => MarketValuePresentationService::format((int) ($t['player_marketvalue'] ?? 0), $currency),
			'is_loan' => $isLoan,
			'is_youth' => $isYouth,
			'is_return' => false,
			'is_free' => (!$isLoan && !$isYouth && $fee < 1),
			'meta_html' => self::_transferMetaHtml($t, $i18n, $currency),
		));
	}

	private static function _eventFromLoanContract(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $loan, $currency, $isReturn) {
		$lenderId = (int) ($loan['lender_team_id'] ?? 0);
		$borrowerId = (int) ($loan['borrower_team_id'] ?? 0);
		$meta = self::_teamMeta($db, $lenderId, (string) ($loan['lender_name'] ?? ''));
		$borrower = self::_teamMeta($db, $borrowerId, (string) ($loan['borrower_name'] ?? ''));

		if ($isReturn) {
			$ts = (int) ($loan['resolved_ts'] ?? 0);
			if ($ts < 1) {
				$ts = (int) ($loan['end_ts'] ?? 0);
			}
			return self::_packEvent(array(
				'id' => 'lr-' . (int) ($loan['id'] ?? 0),
				'sort_ts' => $ts,
				'date_label' => $ts > 0 ? $websoccer->getFormattedDate($ts) : '—',
				'season_label' => self::seasonLabelFromTs($ts),
				'type' => 'loan_return',
				'type_label' => 'Leihe (Rückkehr)',
				'accent_class' => 'is-loan-return',
				'from_id' => $borrowerId,
				'from_name' => $borrower['name'],
				'from_logo' => $borrower['logo'],
				'from_league' => $borrower['league'],
				'from_country' => $borrower['country'],
				'to_id' => $lenderId,
				'to_name' => $meta['name'],
				'to_logo' => $meta['logo'],
				'to_league' => $meta['league'],
				'to_country' => $meta['country'],
				'fee_amount' => 0,
				'fee_label' => '—',
				'contract_label' => '—',
				'market_value_label' => '—',
				'is_loan' => true,
				'is_youth' => false,
				'is_return' => true,
				'is_free' => false,
				'meta_html' => '',
			));
		}

		$ts = (int) ($loan['start_ts'] ?? 0);
		$fee = (int) ($loan['loan_fee'] ?? 0);
		$seasons = max(1, (int) ($loan['loan_seasons'] ?? 1));

		return self::_packEvent(array(
			'id' => 'l-' . (int) ($loan['id'] ?? 0),
			'sort_ts' => $ts,
			'date_label' => $ts > 0 ? $websoccer->getFormattedDate($ts) : '—',
			'season_label' => self::seasonLabelFromTs($ts),
			'type' => 'loan',
			'type_label' => $i18n->getMessage('transfer_list_badge_loan'),
			'accent_class' => 'is-loan',
			'from_id' => $lenderId,
			'from_name' => $meta['name'],
			'from_logo' => $meta['logo'],
			'from_league' => $meta['league'],
			'from_country' => $meta['country'],
			'to_id' => $borrowerId,
			'to_name' => $borrower['name'],
			'to_logo' => $borrower['logo'],
			'to_league' => $borrower['league'],
			'to_country' => $borrower['country'],
			'fee_amount' => $fee,
			'fee_label' => $fee > 0 ? self::formatMoney($fee, $currency) : '—',
			'contract_label' => $seasons . ' ' . ($seasons === 1 ? 'Saison' : 'Saisons'),
			'market_value_label' => '—',
			'is_loan' => true,
			'is_youth' => false,
			'is_return' => false,
			'is_free' => false,
			'meta_html' => self::_loanMetaHtml($loan, $i18n, $currency),
		));
	}

	private static function _packEvent(array $data) {
		$data['is_record'] = false;
		return $data;
	}

	private static function _teamMeta(DbConnection $db, $teamId, $fallbackName) {
		$teamId = (int) $teamId;
		$out = array(
			'name' => $fallbackName,
			'logo' => '',
			'league' => '',
			'country' => '',
		);
		if ($teamId < 1 || !$db) {
			return $out;
		}
		$res = @$db->querySelect(
			'V.name, V.bild, L.name AS league_name, L.land',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$teamId,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if ($row) {
			$out['name'] = (string) ($row['name'] ?? $fallbackName);
			$out['logo'] = (string) ($row['bild'] ?? '');
			$out['league'] = (string) ($row['league_name'] ?? '');
			$out['country'] = (string) ($row['land'] ?? '');
		}
		return $out;
	}

	private static function _isLoanTransfer(array $t) {
		return ((string) ($t['directtransfer_is_loan'] ?? '0') === '1' || (int) ($t['directtransfer_is_loan'] ?? 0) === 1);
	}

	private static function _transferFeeAmount(array $t, $isLoan) {
		if ($isLoan) {
			$loanFee = (int) ($t['directtransfer_loan_fee'] ?? 0);
			if ($loanFee > 0) {
				return $loanFee;
			}
		}
		$amt = (int) ($t['directtransfer_amount'] ?? 0);
		if ($amt > 0) {
			return $amt;
		}
		return (int) ($t['amount'] ?? 0);
	}

	private static function formatFeeLabel(array $t, $fee, $isLoan, $currency, I18n $i18n) {
		if (strlen(trim((string) ($t['transfer_youth_promotion'] ?? ''))) > 0) {
			return $i18n->getMessage('transfer_youth_promotion_amount');
		}
		if ($isLoan && $fee < 1) {
			return $i18n->getMessage('transfer_list_badge_loan');
		}
		if ($fee < 1) {
			return 'Ablösefrei';
		}
		return self::formatMoney($fee, $currency);
	}

	private static function formatMoney($amount, $currency) {
		$amount = (int) $amount;
		if ($amount < 1) {
			return '—';
		}
		return number_format($amount, 0, ',', ' ') . ' ' . $currency;
	}

	private static function _accentClass($type, $fee) {
		if ($type === 'loan' || $type === 'loan_return') {
			return 'is-loan';
		}
		if ($type === 'youth' || $type === 'free') {
			return 'is-free';
		}
		if ($fee > 15000000) {
			return 'is-record';
		}
		return 'is-buy';
	}

	public static function seasonLabelFromTs($ts) {
		$ts = (int) $ts;
		if ($ts < 1) {
			return '';
		}
		$y = (int) date('Y', $ts);
		$m = (int) date('n', $ts);
		if ($m >= 7) {
			return 'Saison ' . $y . '/' . substr((string) ($y + 1), 2);
		}
		return 'Saison ' . ($y - 1) . '/' . substr((string) $y, 2);
	}

	private static function _loanKey($lenderId, $borrowerId, $ts) {
		return (int) $lenderId . '-' . (int) $borrowerId . '-' . (int) $ts;
	}

	private static function _transferMetaHtml(array $t, I18n $i18n, $currency) {
		$parts = array();
		if ((int) ($t['installment_seasons'] ?? 1) > 1) {
			$parts[] = $i18n->getMessage('transfer_advanced_installment_seasons') . ': ' . (int) $t['installment_seasons'];
		}
		if ((int) ($t['transfer_youth_solidarity_amount'] ?? 0) > 0) {
			$parts[] = $i18n->getMessage('transfer_youth_solidarity_amount') . ': ' . self::formatMoney((int) $t['transfer_youth_solidarity_amount'], $currency);
		}
		return implode('<br>', $parts);
	}

	private static function _loanMetaHtml(array $loan, I18n $i18n, $currency) {
		$parts = array();
		if ((int) ($loan['buy_option_price'] ?? 0) > 0) {
			$parts[] = 'Kaufoption: ' . self::formatMoney((int) $loan['buy_option_price'], $currency);
		}
		if ((string) ($loan['buy_obligation'] ?? '0') === '1' && (int) ($loan['buy_obligation_price'] ?? 0) > 0) {
			$parts[] = 'Kaufpflicht: ' . self::formatMoney((int) $loan['buy_obligation_price'], $currency);
		}
		$status = (string) ($loan['status'] ?? '');
		if ($status === 'active') {
			$parts[] = 'Status: Aktiv';
		} elseif ($status === 'completed_buy_option') {
			$parts[] = 'Kaufoption gezogen';
		} elseif ($status === 'returned') {
			$parts[] = 'Zurück zum Stammverein';
		}
		return implode('<br>', $parts);
	}

	public static function landToFlagFile($land) {
		$land = trim((string) $land);
		if ($land === '') {
			return '';
		}
		return preg_replace('/\s+/', '', str_replace(
			array('ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß'),
			array('a', 'o', 'u', 'A', 'O', 'U', 'ss'),
			$land
		));
	}
}
