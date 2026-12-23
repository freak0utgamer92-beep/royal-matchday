<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * @author Ingo Hofmann
 */
class FinancesModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$managedId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($managedId < 1) throw new Exception(getMessage('feature_requires_team'));
		$clubs = $this->getLinkedClubIds($managedId);
		$teamId = $managedId;
		if (class_exists('ReserveTeamsDataService')) {
			$link = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $managedId);
			$teamId = (int) ($link['professional_club_id'] ?? $managedId);
		}
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $teamId);
		if (!$team) throw new Exception(getMessage('feature_requires_team'));
		$team['team_picture'] = rawurlencode(basename((string) ($team['team_picture'] ?? '')));
		$stadiumResult = $this->_db->querySelect('S.picture', 'stadion S INNER JOIN verein V ON V.stadion_id=S.id', 'V.id=%d', [$teamId], 1);
		$stadium = $stadiumResult->fetch_assoc();
		$stadiumResult->free();
		$stadiumImage = rawurlencode(basename((string) ($stadium['picture'] ?? '')));
		$now = (int) $this->_websoccer->getNowAsTimestamp();
		$service = new FinanceSeasonViewService($this->_db, $this->_websoccer, $this->_i18n);
		$seasons = $service->seasons($teamId, (int) $team['team_league_id']);
		$selection = $this->choice('season');
		$season = [];
		$current = [];
		foreach ($seasons as $item) {
			if (!$current && $item['current']) $current = $item;
			if ((string) $item['id'] === $selection) $season = $item;
		}
		if (!$season && $selection !== 'all') $season = $current ?: ($seasons[0] ?? []);
		$isCurrent = $current && $current['id'] === ($season['id'] ?? 0);
		$selection = (string) ($season['id'] ?? 'all');
		$tab = $this->choice('tab');
		if (!in_array($tab, ['gesamt','einnahmen','ausgaben','journal','prognose','ffp','klauseln','kredite'], true)) $tab = 'gesamt';
		$filters = $service->filters();
		$ledgerSeason = $tab === 'journal' && $filters['range'] === 'all' ? [] : $season;
		$scope = $service->scope($ledgerSeason, $clubs);
		$anchor = $season ? ($season['end'] ? min($now, $season['end'] - 1) : $now) : $now;
		$label = function ($code, $direction) {
			$translated = $this->mapCategoryCodeToGerman($code);
			return $translated !== $code ? $translated : ($direction === 'income' ? 'Sonstige Einnahmen' : 'Sonstige Ausgaben');
		};
		if ($tab === 'journal' && $this->choice('export') === 'csv') {
			header('Content-Type: text/csv; charset=UTF-8');
			header('Content-Disposition: attachment; filename="finanzjournal.csv"');
			header('Cache-Control: private, no-store');
			$output = fopen('php://output', 'wb');
			fwrite($output, "\xEF\xBB\xBF");
			fputcsv($output, ['Datum','Buchungsnummer','Buchung','Kategorie','Gegenpartei','Betrag'], ';', '"', '');
			$service->entries($scope, $filters, $label, !$ledgerSeason ? $now : $anchor, true, $output);
			fclose($output);
			exit;
		}
		$ledger = $service->entries($scope, $filters, $label, !$ledgerSeason ? $now : $anchor, $tab === 'journal');
		$budget = (int) $team['team_budget'];
		$ffp = $season && in_array($tab, ['gesamt','ffp'], true)
			? FederationFFPService::getSeasonView($this->_db, $teamId, $season, $service->scope($season, [$teamId]), $budget) : [];
		$forecast = [];
		$credit = $offers = $creditHistory = $plans = $personnel = $clauses = [];
		if ($isCurrent && in_array($tab, ['gesamt','einnahmen','ausgaben','prognose','kredite'], true)) {
			$credit = CreditDataService::getContractWithBank($this->_db, $teamId) ?: [];
			$plans = FinanceSeasonSettlementService::openPlans($this->_db, $clubs);
			$cash = $this->_db->querySelect('COALESCE(SUM(finanz_budget),0) AS balance', 'verein',
				'id IN (' . implode(',', array_map('intval', $clubs)) . ')');
			$planningBalance = (int) $cash->fetch_assoc()['balance'];
			$cash->free();
			$forecast = $this->seasonForecast($teamId, $clubs, $season, $planningBalance, $plans, $credit, $now);
			$personnel = $forecast['personnel'];
			if ($tab === 'kredite' && !$credit && $teamId === $managedId) {
				$offers = CreditDataService::getOrCreateBankOffers($this->_websoccer, $this->_db, $teamId);
			}
		}
		if ($tab === 'klauseln') {
			$data = $this->getClauseOverview($clubs);
			foreach (array_merge($data['incomingRows'], $data['outgoingRows']) as $row) {
				$date = (int) $row['clause_display_ts'];
				if (!$season || ($isCurrent && !$row['clause_is_fulfilled']) || ($date >= $season['start'] && $date < $season['end'])) $clauses[] = $row;
			}
		}
		if ($tab === 'kredite') {
			$ids = $season ? implode(',', SeasonCycleService::seasonIds($this->_db, $season['id'])) : '';
			$result = $this->_db->querySelect('event_type,amount,created_at,contract_id', CreditDataService::T_HISTORY,
				'team_id=%d' . ($ids ? " AND season_id IN ($ids)" : '') . ' ORDER BY id DESC', [$teamId]);
			$creditHistory = $result->fetch_all(MYSQLI_ASSOC);
			$result->free();
		}
		$comparison = [];
		if (in_array($tab, ['gesamt','einnahmen','ausgaben'], true)) {
			$index = array_search((int) ($season['id'] ?? 0), array_column($seasons, 'id'), true);
			if ($index !== false && isset($seasons[$index + 1])) {
				$previous = $seasons[$index + 1];
				$comparison = $service->entries($service->scope($previous, $clubs), $filters, $label, $anchor, false);
				$comparison['name'] = $previous['name'];
			}
		}
		$chart = $tab !== 'gesamt' ? [] : $this->chartMonths($ledger['months'], $season, $anchor, $this->choice('chart'), $budget, (bool) $isCurrent, $service, $teamId, $clubs);
		$financeToken = $isCurrent && in_array($tab, ['klauseln','kredite'], true) ? FinanceSeasonViewService::actionToken() : '';
		return ['finance'=>compact('financeToken','team','stadiumImage','now','anchor','tab','selection','season','seasons','isCurrent','filters','ledger','budget',
			'ffp','forecast','credit','offers','creditHistory','personnel','clauses','chart','plans','comparison','managedId','teamId')];
	}

	private function choice(string $name): string {
		$value = $this->_websoccer->getRequestParameter($name);
		return is_scalar($value) ? (string) $value : '';
	}

	private function chartMonths(array $months, array $season, int $anchor, string $range, int $budget, bool $current, FinanceSeasonViewService $service, int $teamId, array $clubs): array {
		$steps = ['3'=>3, '6'=>6, '12'=>12];
		$start = $season['start'] ?? 0;
		if (!$start && $months) $start = strtotime(array_key_first($months) . '-01');
		if (isset($steps[$range])) $start = max($start, strtotime('first day of this month midnight -' . ($steps[$range] - 1) . ' months', $anchor));
		if ($range === '30') {
			$start = max($start, strtotime('-29 days midnight', $anchor));
			$months = [];
			$result = $this->_db->querySelect('datum,betrag', 'konto', $service->scope($season, $clubs) . ' AND datum >= %d AND datum <= %d', [$start,$anchor]);
			foreach ($result as $row) {
				$when = (int) $row['datum'];
				$key = date('Y-m', $when);
				$amount = (int) $row['betrag'];
				$months[$key] ??= ['label'=>FinanceSeasonViewService::monthLabel($when),'income'=>0,'expense'=>0,'net'=>0];
				$months[$key]['income'] += max(0,$amount);
				$months[$key]['expense'] += max(0,-$amount);
				$months[$key]['net'] += $amount;
			}
			$result->free();
		}
		if (!$start || $start > $anchor) return [];
		$balance = $budget;
		$balanceMonths = [];
		if ($current) {
			$result = $this->_db->querySelect('datum,betrag', 'konto',
				$service->scope([], [$teamId]) . ' AND datum >= %d ORDER BY datum DESC', [strtotime('first day of this month midnight', $start)]);
			foreach ($result as $row) {
				$key = date('Y-m', (int) $row['datum']);
				$balanceMonths[$key] = ($balanceMonths[$key] ?? 0) + (int) $row['betrag'];
			}
			$result->free();
		}
		$rows = [];
		$month = strtotime('first day of this month midnight', $anchor);
		$first = strtotime('first day of this month midnight', $start);
		while ($month >= $first && count($rows) < 240) {
			$key = date('Y-m', $month);
			$rows[] = ($months[$key] ?? ['income'=>0, 'expense'=>0, 'net'=>0, 'label'=>FinanceSeasonViewService::monthLabel($month)]) + ['balance'=>$current ? $balance : null];
			$balance -= $balanceMonths[$key] ?? 0;
			$month = strtotime('-1 month', $month);
		}
		return array_reverse($rows);
	}

	private function seasonForecast(int $teamId, array $clubs, array $season, int $budget, array $plans, array $credit, int $now): array {
		$payments = [];
		$personnel = [];
		$seasonEnd = $season['scheduledEnd'] > max($season['start'], $now) ? $season['scheduledEnd'] - 1 : 0;
		$add = static function (string $label, int $amount, int $date, string $timing) use (&$payments) {
			if ($amount !== 0) $payments[] = compact('label','amount','date','timing');
		};
		$leaguePeriods = [];
		$seasonIds = implode(',', SeasonCycleService::seasonIds($this->_db, $season['id']));
		$seasonResult = $this->_db->querySelect('id,liga_id', 'saison', "id IN ($seasonIds) AND beendet='0' ORDER BY id DESC");
		foreach ($seasonResult as $row) $leaguePeriods[(int) $row['liga_id']] ??= (int) $row['id'];
		$seasonResult->free();
		$receipts = [];
		$receiptResult = $this->_db->querySelect('kind,season_id,reference_id', 'finance_season_settlement', "season_id IN ($seasonIds)");
		foreach ($receiptResult as $row) $receipts[$row['kind']][(int) $row['season_id']][(int) $row['reference_id']] = true;
		$receiptResult->free();
		$clubPeriods = [];
		$clubResult = $this->_db->querySelect('id,liga_id', 'verein', 'id IN (' . implode(',', array_map('intval', $clubs)) . ')');
		foreach ($clubResult as $row) $clubPeriods[(int) $row['id']] = $leaguePeriods[(int) $row['liga_id']] ?? 0;
		$clubResult->free();
        $dividend = StockMarketService::forecastDividend($this->_db,$teamId,$clubPeriods[$teamId]??0);
        $add('Dividende der Vereinsbörse',-$dividend,0,'Geschätzt mit dem aktuellen Kurs und der verfügbaren Liquidität');
		$endMode = SeasonEndSalaryPaymentsService::isSeasonEndSalaryMode();
		if ($endMode) {
			foreach ($clubs as $id) {
				$payrollPeriod = $clubPeriods[$id] ?? 0;
				if (!$payrollPeriod || isset($receipts['payroll'][$payrollPeriod][$id])) continue;
				$comp = SeasonEndSalaryPaymentsService::seniorSeasonCompensation($this->_db, $id);
				$label = $id === $teamId ? 'Profimannschaft' : 'Reserve';
				$personnel[$label] = ($personnel[$label] ?? 0) + $comp['total'];
				$add('Gehälter und aufgelaufene Prämien · ' . $label, -$comp['total'], 0, 'Beim Abschluss der jeweiligen Liga-Saison');
				$youth = (int) YouthPlayersDataService::computeSalarySumOfYouthPlayersOfTeam($this->_websoccer, $this->_db, $id);
				$staff = (int) SeasonEndSalaryPaymentsService::computeAnnualStaffSalaryCostForTeam($this->_db, $id);
				$personnel['Jugend'] = ($personnel['Jugend'] ?? 0) + $youth;
				$personnel['Mitarbeiter'] = ($personnel['Mitarbeiter'] ?? 0) + $staff;
				$add('Jugendgehälter · ' . $label, -$youth, 0, 'Beim Abschluss der jeweiligen Liga-Saison');
				$add('Mitarbeitergehälter · ' . $label, -$staff, 0, 'Beim Abschluss der jeweiligen Liga-Saison');
				$add('Erstattung von Leihgehältern · ' . $label, array_sum($comp['lenderShares']), 0, 'Beim Abschluss der jeweiligen Liga-Saison');
				foreach ($comp['lenderShares'] as $lender => $share) {
					if (in_array((int) $lender, $clubs, true)) $add('Übernahme von Leihgehältern', -$share, 0, 'Beim Abschluss der jeweiligen Liga-Saison');
				}
			}
		}
		foreach ($plans as $row) {
			$buyerPeriod = $leaguePeriods[(int) $row['buyer_league']] ?? 0;
			$kind = $row['youth'] ? 'youth_installment' : 'installment';
			if (!$buyerPeriod || isset($receipts[$kind][$buyerPeriod][(int) $row['id']])) continue;
			$buyer = in_array((int) $row['buyer_club_id'], $clubs, true);
			$seller = in_array((int) $row['seller_club_id'], $clubs, true);
			if ($buyer === $seller) continue;
			$amount = FinanceSeasonSettlementService::nextInstallment($row);
			$add(($row['youth'] ? 'Jugend-Transferrate · ' : 'Transferrate · ') . ($buyer ? $row['seller_name'] : $row['buyer_name']), $buyer ? -$amount : $amount, 0, 'Beim Saisonwechsel der Käuferliga');
		}
		$fixtures = $this->_db->querySelect('home_verein,datum,spieltag,berechnet', 'spiel',
			"saison_id=%d AND spieltyp='Ligaspiel' AND (home_verein=%d OR gast_verein=%d) ORDER BY spieltag,datum",
			[$season['id'], $teamId, $teamId]);
		$playedHome = $remainingHome = 0;
		$matchdays = [];
		$homeMatchdays = [];
		foreach ($fixtures as $row) {
			if ((int) $row['berechnet']) {
				if ((int) $row['home_verein'] === $teamId) $playedHome++;
			} else {
				$matchdays[(int) $row['spieltag']] = (int) $row['datum'];
				if ((int) $row['home_verein'] === $teamId) {
					$remainingHome++;
					$homeMatchdays[(int) $row['spieltag']] = true;
				}
			}
		}
		$fixtures->free();
		$remainingMatches = count($matchdays);
		if ($remainingMatches && class_exists('SponsorsDataService')) {
			$contracts = SponsorsDataService::getActiveContractsByClubId($this->_websoccer, $this->_db, $teamId);
			foreach ($matchdays as $day => $date) {
				$amount = 0;
				foreach ($contracts as $contract) {
					$amount += max(0, (int) $contract['b_spiel']);
					if (isset($homeMatchdays[$day])) $amount += max(0, (int) $contract['b_heimzuschlag']);
				}
				$add('Feste Sponsorenprämien · Spieltag ' . $day, $amount, $date >= $now ? $date : 0, 'Bei Austragung des vorgesehenen Spieltags');
			}
		}
		foreach ($clubs as $id) {
			if (empty($clubPeriods[$id])) continue;
			$project = StadiumExpansionDataService::getActiveProject($this->_db, $id);
			if ($project) $add('Stadionfinanzierung', -StadiumExpansionDataService::nextSeasonPayment($project), 0, 'Beim Abschluss der jeweiligen Liga-Saison');
		}
		$left = (int) ($credit['remaining_matchdays'] ?? 0);
		if ($left > 0 && $left <= count($matchdays)) {
			$date = array_values($matchdays)[$left-1];
			$add('Kreditrückzahlung · ' . ($credit['bank_name'] ?? 'Bank'), -(int) $credit['remaining_to_repay'], $date >= $now ? $date : 0, 'Bei Abschluss des vorgesehenen Spieltags');
		}
		usort($payments, static fn($a,$b) => ($a['date'] ?: PHP_INT_MAX) <=> ($b['date'] ?: PHP_INT_MAX));
		$income = $expense = 0;
		foreach ($payments as $payment) {
			if ($payment['amount'] > 0) $income += $payment['amount'];
			else $expense -= $payment['amount'];
		}
		// Use actual ticket receipts per played home league match only if journal
		// references identify the fixture. Unassignable entries are left out.
		$tickets = $this->_db->querySelect('COUNT(*) AS games, MIN(T.total) AS low, AVG(T.total) AS avg, MAX(T.total) AS high',
			"(SELECT K.finance_reference_id, SUM(K.betrag) AS total FROM konto K INNER JOIN spiel M ON M.id=K.finance_reference_id
			WHERE K.verein_id=$teamId AND K.finance_reference_type='match' AND K.finance_category='ticket_sales'
			AND M.saison_id=" . (int) $season['id'] . " AND M.spieltyp='Ligaspiel' AND M.home_verein=$teamId GROUP BY K.finance_reference_id) T", '1=1', [], 1);
		$sample = $tickets->fetch_assoc();
		$tickets->free();
		$base = $budget + $income - $expense;
        $ticketPlan=null;
        if (SeasonTicketsService::ready($this->_db) && SeasonTicketsService::read($this->_db,$teamId,(int)$season['id'])) {
            $ticketing=new TicketingDashboardService($this->_db,$this->_websoccer,$this->_i18n);
            $view=SeasonTicketsService::readModel($this->_websoccer,$this->_db,$teamId,(int)$season['id'],$ticketing->input($teamId,'league'));
            $ticketStats=$ticketing->season($teamId,$season,$ticketing->fixtures($teamId,$season));
            $leagueFixtures=array_values(array_filter($ticketStats['open'],static fn($fixture)=>
                $fixture['context']==='league' && (int)$fixture['datum']>$now));
            $ticketForecast=$ticketing->forecast($teamId,$leagueFixtures,0,TicketingService::preferences($this->_db,$teamId),$view);
            $ticketPlan=['secured'=>$ticketStats['passLedger']['advance'],'expectedPrepay'=>$ticketForecast['expectedPrepay'],
                'day'=>$ticketForecast['remaining']['middle'],'hospitality'=>$ticketForecast['expectedHospitality'],
                'scenarios'=>$ticketForecast['end']];
        }
		$scenarios = [];
		if ($seasonEnd) {
			if ($ticketPlan!==null) {
                $scenarios=['Optimistisch'=>$base+$ticketPlan['scenarios']['high'],'Realistisch'=>$base+$ticketPlan['scenarios']['middle'],
                    'Pessimistisch'=>$base+$ticketPlan['scenarios']['low']];
            } elseif ($remainingHome && (int) $sample['games'] > 0) {
				$scenarios = [
					'Optimistisch'=>$base + (int) round((float) $sample['high'] * $remainingHome),
					'Realistisch'=>$base + (int) round((float) $sample['avg'] * $remainingHome),
					'Pessimistisch'=>$base + (int) round((float) $sample['low'] * $remainingHome)
				];
			} else {
				$scenarios = ['Bekannte Zahlungen'=>$base];
			}
		}
		$timeline = [];
		foreach ($scenarios as $label => $closingBalance) {
			$running = $budget;
			$points = [['date'=>$now, 'balance'=>$running]];
			foreach ($payments as $payment) {
				if (!$payment['date'] || $payment['date'] <= $now || $payment['date'] >= $seasonEnd) continue;
				$running += $payment['amount'];
				$points[] = ['date'=>$payment['date'], 'balance'=>$running];
			}
			$points[] = ['date'=>$seasonEnd, 'balance'=>$closingBalance];
			$timeline[$label] = $points;
		}
		return compact('payments','personnel','income','expense','base','scenarios','seasonEnd','remainingHome','playedHome','endMode','sample','timeline','ticketPlan') + ['startingBalance'=>$budget];
	}


	private function getLinkedClubIds($teamId) {
		$clubIds = array((int) $teamId);
		if (class_exists('ReserveTeamsDataService')) {
			try {
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, (int) $teamId);
				$proId = (int) ($linked['professional_club_id'] ?? 0);
				$resId = (int) ($linked['reserve_club_id'] ?? 0);
				if ($proId > 0) $clubIds[] = $proId;
				if ($resId > 0) $clubIds[] = $resId;
			} catch (\Throwable $e) {
				// ignore
			}
		}
		$clubIds = array_values(array_unique(array_map('intval', $clubIds)));
		return array_filter($clubIds, function ($id) { return $id > 0; });
	}

	private function mapCategoryCodeToGerman($categoryCode) {
		$labels = array(
			'ticket_sales' => 'Ticketverkäufe',
			'bank_disbursement' => 'Kreditauszahlung',
			'bank_repayment' => 'Kreditrückzahlung',
			'sponsor_base' => 'Sponsoren-Grundzahlung',
			'sponsor_premium' => 'Sponsorvertrag',
			'merchandising' => 'Fanshop',
			'merchandising_costs' => 'Fanshop-Kosten',
			'transfer_income' => 'Transfer-Einnahmen',
			'transfer_expense' => 'Transfer-Ausgaben',
			'transfer_installments' => 'Transferraten',
			'transfer_handmoney' => 'Transfer-Handgeld',
			'cup_awards' => 'Pokalprämien',
			'season_target_reward' => 'Saisonziel-Prämie',
			'season_target_penalty' => 'Saisonziel-Strafe',
			'season_reserve_reward' => 'Reserve-Prämie',
			'wages' => 'Gehälter',
			'bonuses' => 'Prämien',
			'language_courses' => 'Sprachkurse',
			'youth_camp_setup' => 'Jugendcamp Aufbau',
			'youth_camp_maintenance' => 'Jugendcamp Unterhalt',
			'loan_income' => 'Leih-Einnahmen',
			'loan_expense' => 'Leih-Ausgaben',
			'lending_income' => 'Leihgabeinnahmen',
			'lending_fee_expense' => 'Leihgebühr',
			'youth_transfer_income' => 'Jugend-Transfer Einnahmen',
			'youth_transfer_expense' => 'Jugend-Transfer Ausgaben',
			'stadium_environment_income' => 'Vereinsgelände',
			'stadium_environment_costs' => 'Vereinsgelände Kosten',
			'stadium_loan_payment' => 'Stadion-Darlehen',
			'stadium_loan_disbursement' => 'Stadion-/TV-Auszahlung',
			'staff_dismissal' => 'Personal-Abfindung',
			'loan_minplay_penalty' => 'Leih-Mindeleinsatz Strafe',
			'loan_payments' => 'Leihzahlungen',
			'player_auction_income' => 'Spieler-Auktion',
			'player_auction_escrow_debit' => 'Spieler-Auktion (Belastung)',
			'stockmarket_ipo_income' => 'Börsengang',
			'stockmarket_admin_injection' => 'Börse (Admin Kapitalzufuhr)',
			'stockmarket_buyback_expense' => 'Aktienrückkauf',
            'stockmarket_fee_expense' => 'Börsengebühren',
			'stockmarket_dividend_expense' => 'Dividende an Aktionäre',
			'license_fee' => 'Lizenzgebühr',
			'license_fee_refund' => 'Lizenzgebühr-Erstattung',
			'sanction_fine' => 'Geldstrafe',
			'sanction_refund' => 'Strafenerstattung',
			'income_other' => 'Sonstige Einnahmen',
			'expense_other' => 'Sonstige Ausgaben',
			'uncategorized' => 'Ohne Kategorie',
			'sponsor_championship_bonus' => 'Sponsor-Meisterbonus',
		);
		$code = trim((string) $categoryCode);
		return isset($labels[$code]) ? $labels[$code] : $code;
	}

	private function mapClauseTypeToGerman($clauseType) {
		$type = trim((string) $clauseType);
		$map = array(
			'release' => 'Ausstiegsklausel',
			'resale' => 'Weiterverkaufsbeteiligung',
			'performance' => 'Leistungsklausel'
		);
		return isset($map[$type]) ? $map[$type] : $type;
	}

	private function clauseMetricLabel($metric) {
		$m = trim((string) $metric);
		if ($m === 'goals') {
			return getMessage('finances_clause_metric_goals');
		}
		if ($m === 'assists') {
			return getMessage('finances_clause_metric_assists');
		}
		if ($m === 'matches') {
			return getMessage('finances_clause_metric_matches');
		}
		return $m;
	}

	private function buildClauseExpectationText(array $row, $incoming) {
		$type = (string) ($row['clause_type'] ?? '');
		$currency = (string) getConfig('game_currency');
		$otherClub = trim((string) ($row['source_club_name'] ?? ''));

		if ($type === 'resale') {
			$pct = (int) ($row['value_percent'] ?? 0);
			if ($pct > 0) {
				return getMessage($incoming ? 'finances_clause_expect_resale_in' : 'finances_clause_expect_resale_out',
					array($pct, strlen($otherClub) ? $otherClub : getMessage('finances_clause_party_unknown')));
			}
		}
		if ($type === 'performance') {
			$m = $this->clauseMetricLabel($row['metric'] ?? '');
			$tv = (int) ($row['target_value'] ?? 0);
			$amt = (int) ($row['value_amount'] ?? 0);
			if ($tv > 0 && $amt > 0 && strlen($m)) {
				$fmt = number_format($amt, 0, ',', ' ');
				if ($incoming) {
					return getMessage('finances_clause_expect_perf_in', array($tv, $m, $fmt, $currency));
				}
				$counterparty = strlen($otherClub) ? $otherClub : getMessage('finances_clause_party_unknown');
				return getMessage('finances_clause_expect_perf_out', array($tv, $m, $fmt, $currency, $counterparty));
			}
		}
		if ($type === 'release') {
			$amt = (int) ($row['value_amount'] ?? 0);
			if ($amt > 0) {
				return getMessage('finances_clause_expect_release', array(number_format($amt, 0, ',', ' '), $currency));
			}
		}
		return '';
	}

	private function decorateClauseRow(array $row, $incoming) {
		$row['clause_type_label'] = $this->mapClauseTypeToGerman($row['clause_type'] ?? '');
		$row['clause_kind'] = isset($row['youthplayer_id']) ? 'youth' : 'pro';
		$st = strtolower(trim((string) ($row['clause_row_status'] ?? '')));
		$tr = (string) ($row['triggered'] ?? '0');
		$row['clause_is_fulfilled'] = ($st === 'triggered' || $tr === '1');
		$created = (int) ($row['created_ts'] ?? 0);
		$triggeredTs = (int) ($row['triggered_ts'] ?? 0);
		$row['clause_display_ts'] = ($row['clause_is_fulfilled'] && $triggeredTs > 0) ? $triggeredTs : $created;
		$row['clause_expectation'] = $this->buildClauseExpectationText($row, $incoming);
		$row['clause_flow'] = $incoming ? 'incoming' : 'outgoing';
		$metric = $row['metric'] ?? '';
		$goal = (int) ($row['target_value'] ?? 0);
		$row['progress'] = $goal > 0 && in_array($metric, ['goals','assists','matches'], true) && isset($row[$metric])
			? ($row['clause_is_fulfilled'] ? $goal : (int) $row[$metric]) : null;
		foreach (['player_picture','current_team_picture','source_club_picture'] as $image) {
			$row[$image] = rawurlencode(basename((string) ($row[$image] ?? '')));
		}
		if (!isset($row['player_id'])) {
			$row['player_id'] = 0;
		}
		return $row;
	}

	/**
	 * Open (pending) clauses first, then fulfilled; newest relevant timestamp first within each group.
	 */
	private function sortClauseRowsByStatusAndDate(array &$rows) {
		usort($rows, function ($a, $b) {
			$af = !empty($a['clause_is_fulfilled']) ? 1 : 0;
			$bf = !empty($b['clause_is_fulfilled']) ? 1 : 0;
			if ($af !== $bf) {
				return $af <=> $bf;
			}
			$ats = !empty($a['clause_is_fulfilled'])
				? (int) ($a['triggered_ts'] ?? 0)
				: (int) ($a['created_ts'] ?? 0);
			$bts = !empty($b['clause_is_fulfilled'])
				? (int) ($b['triggered_ts'] ?? 0)
				: (int) ($b['created_ts'] ?? 0);
			return $bts <=> $ats;
		});
	}

	private function getClauseOverview(array $clubIds) {
		$data = array(
			'incomingExpectedTotal' => 0,
			'outgoingExpectedTotal' => 0,
			'incomingRows' => array(),
			'outgoingRows' => array()
		);
		if (!count($clubIds)) {
			return $data;
		}

		$clubSql = implode(',', array_map('intval', $clubIds));
		$clauseOpenOrFulfilled = 'C.status <> \'inactive\' AND ((C.status = \'active\' AND C.triggered = \'0\') OR C.status = \'triggered\' OR C.triggered = \'1\')';
		try {
			$columns = array(
				'C.id' => 'id',
				'C.player_id' => 'player_id',
				'P.picture' => 'player_picture',
				'P.st_tore' => 'goals',
				'P.st_assists' => 'assists',
				'P.st_spiele' => 'matches',
				'CASE WHEN P.kunstname IS NOT NULL AND LENGTH(TRIM(P.kunstname)) > 0 THEN P.kunstname ELSE TRIM(CONCAT(IFNULL(P.vorname,\'\'), \' \', IFNULL(P.nachname,\'\'))) END' => 'player_name',
				'C.clause_type' => 'clause_type',
				'C.value_amount' => 'value_amount',
				'C.value_percent' => 'value_percent',
				'C.metric' => 'metric',
				'C.target_value' => 'target_value',
				'C.created_ts' => 'created_ts',
				'C.triggered' => 'triggered',
				'C.status' => 'clause_row_status',
				'C.triggered_ts' => 'triggered_ts',
				'T.name' => 'current_team_name',
				'T.bild' => 'current_team_picture',
				'VS.bild' => 'source_club_picture',
				'VS.name' => 'source_club_name',
			);
			$from = 'transfer_player_clause AS C LEFT JOIN spieler AS P ON P.id = C.player_id '
				. 'LEFT JOIN verein AS T ON T.id = P.verein_id LEFT JOIN verein AS VS ON VS.id = C.source_team_id';

			$incomingRes = $this->_db->querySelect(
				$columns,
				$from,
				'C.source_team_id IS NOT NULL AND C.source_team_id IN (' . $clubSql . ') AND ' . $clauseOpenOrFulfilled . ' ORDER BY C.created_ts DESC',
				array()
			);
			while ($row = $incomingRes->fetch_array()) {
				$row = $this->decorateClauseRow($row, true);
				$data['incomingRows'][] = $row;
				if (empty($row['clause_is_fulfilled'])) {
					$data['incomingExpectedTotal'] += max(0, (int) ($row['value_amount'] ?? 0));
				}
			}
			$incomingRes->free();

			$outgoingRes = $this->_db->querySelect(
				$columns,
				$from,
				'P.verein_id IN (' . $clubSql . ') AND C.source_team_id IS NOT NULL AND C.source_team_id NOT IN (' . $clubSql . ') AND ' . $clauseOpenOrFulfilled . ' ORDER BY C.created_ts DESC',
				array()
			);
			while ($row = $outgoingRes->fetch_array()) {
				$row = $this->decorateClauseRow($row, false);
				$data['outgoingRows'][] = $row;
				if (empty($row['clause_is_fulfilled'])) {
					$data['outgoingExpectedTotal'] += max(0, (int) ($row['value_amount'] ?? 0));
				}
			}
			$outgoingRes->free();
		} catch (\Throwable $e) {
			return $data;
		}

		if (class_exists('YouthAdvancedTransferDataService')) {
			try {
				YouthAdvancedTransferDataService::ensureSchema($this->_db);
				$yCols = array(
					'C.id' => 'id',
					'C.youthplayer_id' => 'youthplayer_id',
					'C.clause_type' => 'clause_type',
					'C.value_amount' => 'value_amount',
					'C.value_percent' => 'value_percent',
					'C.metric' => 'metric',
					'C.target_value' => 'target_value',
					'C.created_ts' => 'created_ts',
					'C.triggered' => 'triggered',
					'C.status' => 'clause_row_status',
					'C.triggered_ts' => 'triggered_ts',
					'Y.firstname' => 'yf',
					'Y.lastname' => 'yl',
					'T.name' => 'current_team_name',
				'T.bild' => 'current_team_picture',
				'VS.bild' => 'source_club_picture',
					'VS.name' => 'source_club_name',
				);
				$yFrom = 'youth_transfer_player_clause AS C LEFT JOIN youthplayer AS Y ON Y.id = C.youthplayer_id '
					. 'LEFT JOIN verein AS T ON T.id = Y.team_id LEFT JOIN verein AS VS ON VS.id = C.source_team_id';

				$yIn = $this->_db->querySelect(
					$yCols,
					$yFrom,
					'C.source_team_id IS NOT NULL AND C.source_team_id IN (' . $clubSql . ') AND ' . $clauseOpenOrFulfilled . ' ORDER BY C.created_ts DESC',
					array()
				);
				while ($row = $yIn->fetch_array()) {
					$row['player_id'] = 0;
					$row['player_name'] = trim((string) (($row['yf'] ?? '') . ' ' . ($row['yl'] ?? '')));
					unset($row['yf'], $row['yl']);
					$row = $this->decorateClauseRow($row, true);
					$data['incomingRows'][] = $row;
					if (empty($row['clause_is_fulfilled'])) {
						$data['incomingExpectedTotal'] += max(0, (int) ($row['value_amount'] ?? 0));
					}
				}
				$yIn->free();

				$yOut = $this->_db->querySelect(
					$yCols,
					$yFrom,
					'Y.team_id IN (' . $clubSql . ') AND C.source_team_id IS NOT NULL AND C.source_team_id NOT IN (' . $clubSql . ') AND ' . $clauseOpenOrFulfilled . ' ORDER BY C.created_ts DESC',
					array()
				);
				while ($row = $yOut->fetch_array()) {
					$row['player_id'] = 0;
					$row['player_name'] = trim((string) (($row['yf'] ?? '') . ' ' . ($row['yl'] ?? '')));
					unset($row['yf'], $row['yl']);
					$row = $this->decorateClauseRow($row, false);
					$data['outgoingRows'][] = $row;
					if (empty($row['clause_is_fulfilled'])) {
						$data['outgoingExpectedTotal'] += max(0, (int) ($row['value_amount'] ?? 0));
					}
				}
				$yOut->free();
			} catch (\Throwable $e) {
				// ignore youth clauses if schema missing
			}
		}

		$this->sortClauseRowsByStatusAndDate($data['incomingRows']);
		$this->sortClauseRowsByStatusAndDate($data['outgoingRows']);

		$this->flagClauseDismissFirstRow($data['incomingRows']);
		$this->flagClauseDismissFirstRow($data['outgoingRows']);

		return $data;
	}

	/**
	 * First row per player gets a dismiss button; further rows of the same player do not.
	 */
	private function flagClauseDismissFirstRow(&$rows) {
		$seen = array();
		foreach ($rows as &$row) {
			if (isset($row['clause_kind']) && $row['clause_kind'] === 'youth') {
				$key = 'y_' . (int) ($row['youthplayer_id'] ?? 0);
			} else {
				$key = 'p_' . (int) ($row['player_id'] ?? 0);
			}
			$pending = empty($row['clause_is_fulfilled']);
			$row['clause_show_dismiss_player'] = $pending && !isset($seen[$key]);
			if ($pending && $row['clause_show_dismiss_player']) {
				$seen[$key] = true;
			}
		}
		unset($row);
	}
}

?>
