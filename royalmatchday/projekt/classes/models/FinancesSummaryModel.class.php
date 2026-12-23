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

class FinancesSummaryModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_teamId;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
	}

	public function renderView() {
		return ($this->_teamId > 0);
	}

	public function getTemplateParameters() {
		// Ensure extended finance schema exists.
		if (class_exists('FinanceCategoriesDataService')) {
			try {
				FinanceCategoriesDataService::ensureSchema($this->_db);
			} catch (Exception $e) {
				// fail open: old view still works
			}
		}

		$now = getNowAsTimestamp();
		$minDate = $now - 365 * 3600 * 24;
		$currentYear = (int) date('Y', $now);
		$prevYear = $currentYear - 1;

		// Old "major positions" breakdown (by subject string).
		$columns = array(
			'verwendung' => 'subject',
			'SUM(betrag)' => 'balance',
			'AVG(betrag)' => 'avgAmount'
		);
		$result = $this->_db->querySelect($columns, 'konto',
			'verein_id = %d AND datum > %d GROUP BY verwendung HAVING COUNT(*) > 5', array($this->_teamId, $minDate));
		$majorPositions = array();
		while ($position = $result->fetch_array()) {
			$majorPositions[] = $position;
		}
		$result->free();

		// New: category analysis (sum by finance_category).
		$categoryBalances = array();
		try {
			$columnsCat = array(
				'finance_category' => 'category',
				'SUM(betrag)' => 'netBalance',
				'SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END)' => 'income',
				'SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'
			);
			$resCat = $this->_db->querySelect($columnsCat, 'konto',
				'verein_id = %d AND datum > %d GROUP BY finance_category HAVING COUNT(*) > 3', array($this->_teamId, $minDate));
			while ($row = $resCat->fetch_array()) {
				$categoryBalances[] = $row;
			}
			$resCat->free();
		} catch (Exception $e) {
			$categoryBalances = array();
		}

		// New: cashflow by month (income/expense/net).
		$cashflowMonthly = array();
		try {
			$columnsMonth = array(
				'finance_period_year' => 'year',
				'finance_period_month' => 'month',
				'SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END)' => 'income',
				'SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense',
				'SUM(betrag)' => 'net'
			);

			$monthsBackTs = $now - 12 * 3600 * 24 * 30; // approx last ~12 months
			$resMonth = $this->_db->querySelect($columnsMonth, 'konto',
				'verein_id = %d AND datum > %d GROUP BY finance_period_year, finance_period_month ORDER BY finance_period_year ASC, finance_period_month ASC',
				array($this->_teamId, $monthsBackTs));
			while ($row = $resMonth->fetch_array()) {
				// safety normalization
				$row['year'] = (int) ($row['year'] ?? 0);
				$row['month'] = (int) ($row['month'] ?? 0);
				$cashflowMonthly[] = $row;
			}
			$resMonth->free();
		} catch (Exception $e) {
			$cashflowMonthly = array();
		}

		// New: yearly net P/L (current vs previous year).
		$yearlyPL = array('current' => 0, 'previous' => 0);
		try {
			$resYear = $this->_db->querySelect(
				array(
					'SUM(CASE WHEN finance_period_year = ' . (int) $currentYear . ' THEN betrag ELSE 0 END)' => 'cur',
					'SUM(CASE WHEN finance_period_year = ' . (int) $prevYear . ' THEN betrag ELSE 0 END)' => 'prev'
				),
				'konto',
				'verein_id = %d AND datum > %d',
				array($this->_teamId, $minDate),
				1
			);
			$rowYear = $resYear->fetch_array();
			$resYear->free();
			$yearlyPL['current'] = (int) ($rowYear['cur'] ?? 0);
			$yearlyPL['previous'] = (int) ($rowYear['prev'] ?? 0);
		} catch (Exception $e) {
			// ignore
		}

		// New: budget consumption (monitoring, not planning).
		$teamBudget = 0;
		$expenseLastYear = 0;
		try {
			$t = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $this->_teamId);
			$teamBudget = (int) ($t['team_budget'] ?? 0);
		} catch (Exception $e) {
			$teamBudget = 0;
		}
		try {
			$resExp = $this->_db->querySelect(
				array('SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'),
				'konto',
				'verein_id = %d AND datum > %d',
				array($this->_teamId, $minDate),
				1
			);
			$rowExp = $resExp->fetch_array();
			$resExp->free();
			$expenseLastYear = (int) ($rowExp['expense'] ?? 0);
		} catch (Exception $e) {
			// ignore
		}

		// New: fixed/recurring costs overview (last 7 days).
		$weekSeconds = 7 * 24 * 3600;
		$weekStart = $now - $weekSeconds;

		$proClubId = (int) $this->_teamId;
		$reserveClubId = 0;
		$youthClubId = (int) $this->_teamId; // youthplayer.team_id uses the current club id
		try {
			if (class_exists('ReserveTeamsDataService')) {
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, (int) $this->_teamId);
				$proClubId = (int) ($linked['professional_club_id'] ?? $this->_teamId);
				$reserveClubId = (int) ($linked['reserve_club_id'] ?? 0);
			}
		} catch (Exception $e) {
			$proClubId = (int) $this->_teamId;
			$reserveClubId = 0;
		}

		// Finance season totals based on pro-club season match date range.
		$clubIdsForSeasonTotals = array();
		if ($proClubId > 0) $clubIdsForSeasonTotals[] = $proClubId;
		if ($reserveClubId > 0) $clubIdsForSeasonTotals[] = $reserveClubId;
		if ($youthClubId > 0 && $youthClubId !== $proClubId && $youthClubId !== $reserveClubId) $clubIdsForSeasonTotals[] = $youthClubId;
		$clubIdsForSeasonTotals = array_values(array_unique($clubIdsForSeasonTotals));
		$clubIdsInSql = implode(',', array_map('intval', $clubIdsForSeasonTotals));

		$seasonRows = array();
		$currentSeason = null;
		try {
			// Determine current season for the pro club league (beendet = 0).
			$ligaId = (int) $this->_db->querySelect('liga_id', 'verein', 'id = %d', array((int) $proClubId), 1)->fetch_array()['liga_id'];
		} catch (\Throwable $e) {
			$ligaId = 0;
		}
		if ($ligaId > 0) {
			try {
				$resCur = $this->_db->querySelect('id,name', 'saison', 'liga_id = %d AND beendet = \'0\' ORDER BY id DESC', array((int) $ligaId), 1);
				$currentSeason = $resCur ? $resCur->fetch_array() : null;
				if ($resCur) $resCur->free();
			} catch (\Throwable $e) {
				$currentSeason = null;
			}
		}

		try {
			// Build season date ranges using pro club match dates.
			$seasonColumns = array(
				'S.id' => 'season_id',
				'S.name' => 'season_name',
				'MIN(M.datum)' => 'start_ts',
				'MAX(M.datum)' => 'end_ts'
			);
			$fromTable = 'saison AS S INNER JOIN spiel AS M ON M.saison_id = S.id';
			$whereCondition = '(M.home_verein = %d OR M.gast_verein = %d) AND M.saison_id IS NOT NULL';
			$params = array((int) $proClubId, (int) $proClubId);
			$groupOrder = 'S.id DESC';
			// querySelect doesn't support group+order in a structured way; build it into whereCondition.
			$rowsRes = $this->_db->querySelect(
				$seasonColumns,
				$fromTable,
				$whereCondition . ' GROUP BY S.id, S.name ORDER BY ' . $groupOrder,
				$params,
				0
			);
			while ($r = $rowsRes->fetch_array()) {
				$r['season_id'] = (int) ($r['season_id'] ?? 0);
				$r['start_ts'] = (int) ($r['start_ts'] ?? 0);
				$r['end_ts'] = (int) ($r['end_ts'] ?? 0);
				if ($r['season_id'] > 0 && $r['start_ts'] > 0 && $r['end_ts'] > 0) {
					$seasonRows[] = $r;
				}
			}
			if ($rowsRes) $rowsRes->free();
		} catch (\Throwable $e) {
			$seasonRows = array();
		}

		// Calculate totals per season for all related clubs.
		$seasonTotals = array();
		foreach ($seasonRows as $sRow) {
			$sid = (int) $sRow['season_id'];
			$startTs = (int) $sRow['start_ts'];
			$endTs = (int) $sRow['end_ts'];
			if ($sid < 1 || $startTs < 1 || $endTs < 1 || !strlen((string) $clubIdsInSql)) {
				continue;
			}
			try {
				$resSe = $this->_db->querySelect(
					array(
						'SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END)' => 'income',
						'SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'
					),
					'konto',
					'verein_id IN (' . $clubIdsInSql . ') AND datum >= %d AND datum <= %d',
					array((int) $startTs, (int) $endTs),
					1
				);
				$rowSe = $resSe ? $resSe->fetch_array() : null;
				if ($resSe) $resSe->free();
				$income = (int) ($rowSe['income'] ?? 0);
				$expense = (int) ($rowSe['expense'] ?? 0);
				$seasonTotals[] = array(
					'season_id' => $sid,
					'season_name' => (string) ($sRow['season_name'] ?? ''),
					'income' => $income,
					'expense' => $expense,
					'net' => $income - $expense
				);
			} catch (\Throwable $e) {
				// ignore single season
			}
		}

		// Pick current season totals from totals list if we know which season is current.
		$currentSeasonTotals = null;
		if ($currentSeason && isset($currentSeason['id'])) {
			$curId = (int) $currentSeason['id'];
			foreach ($seasonTotals as $st) {
				if ((int) $st['season_id'] === $curId) {
					$currentSeasonTotals = $st;
					break;
				}
			}
		}
		if (!$currentSeasonTotals && count($seasonTotals)) {
			// fallback: the first season row typically matches newest due to ordering
			$currentSeasonTotals = $seasonTotals[0];
		}

		// Reporting window for lists: ligabetrieb-basiert, sonst letzte 12 Monate (Spieldaten fehlen / Neuinstallation).
		$reportStartTs = 0;
		$reportEndTs = 0;
		if ($currentSeasonTotals && isset($currentSeasonTotals['season_id'])) {
			$curSid = (int) $currentSeasonTotals['season_id'];
			foreach ($seasonRows as $sr) {
				if ((int) $sr['season_id'] === $curSid) {
					$reportStartTs = (int) $sr['start_ts'];
					$reportEndTs = (int) $sr['end_ts'];
					break;
				}
			}
		}
		if ($reportStartTs < 1 || $reportEndTs < 1) {
			$reportEndTs = $now;
			$reportStartTs = $now - (365 * 24 * 3600);
		}
		if (!$currentSeasonTotals && strlen($clubIdsInSql)) {
			try {
				$resFb = $this->_db->querySelect(
					array(
						'SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END)' => 'income',
						'SUM(CASE WHEN betrag < 0 THEN (0 - betrag) ELSE 0 END)' => 'expense'
					),
					'konto',
					'verein_id IN (' . $clubIdsInSql . ') AND datum >= %d AND datum <= %d',
					array((int) $reportStartTs, (int) $reportEndTs),
					1
				);
				$rowFb = $resFb ? $resFb->fetch_array() : null;
				if ($resFb) {
					$resFb->free();
				}
				$incFb = (int) ($rowFb['income'] ?? 0);
				$expFb = (int) ($rowFb['expense'] ?? 0);
				$currentSeasonTotals = array(
					'season_id' => 0,
					'season_name' => '',
					'income' => $incFb,
					'expense' => $expFb,
					'net' => $incFb - $expFb
				);
			} catch (\Throwable $e) {
				$currentSeasonTotals = array(
					'season_id' => 0,
					'season_name' => '',
					'income' => 0,
					'expense' => 0,
					'net' => 0
				);
			}
		}

		// Fixed income overview for reporting window (ohne finance_type-Zwang: ältere Buchungen hatten evtl. "other").
		$fixedIncomeByCategory = array();
		$seasonIncomeByCategory = array();
		$seasonExpenseByCategory = array();
		if ($reportStartTs > 0 && $reportEndTs > 0 && strlen($clubIdsInSql)) {
			try {
				$fixedCats = "('sponsor_premium','sponsor_championship_bonus','season_target_reward','season_reserve_reward','stadium_environment_income','ticket_sales','merchandising','cup_awards','transfer_income','loan_income','player_auction_income','youth_transfer_income','lending_income','stadium_loan_disbursement','transfer_installments','income_other')";
				$resFix = $this->_db->querySelect(
					array('finance_category' => 'category', 'SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END)' => 'income'),
					'konto',
					'verein_id IN (' . $clubIdsInSql . ') AND datum >= %d AND datum <= %d AND betrag > 0 AND finance_category IN ' . $fixedCats . ' GROUP BY finance_category',
					array((int) $reportStartTs, (int) $reportEndTs),
					0
				);
				while ($rowFix = $resFix->fetch_array()) {
					$cat = (string) ($rowFix['category'] ?? '');
					if (!strlen($cat)) {
						continue;
					}
					$fixedIncomeByCategory[] = array('category' => $cat, 'income' => (int) ($rowFix['income'] ?? 0));
				}
				if ($resFix) {
					$resFix->free();
				}
			} catch (\Throwable $e) {
				$fixedIncomeByCategory = array();
			}

			try {
				$resIncCat = $this->_db->querySelect(
					array('finance_category' => 'category', 'SUM(betrag)' => 'sumpos'),
					'konto',
					'verein_id IN (' . $clubIdsInSql . ') AND datum >= %d AND datum <= %d AND betrag > 0 GROUP BY finance_category',
					array((int) $reportStartTs, (int) $reportEndTs),
					0
				);
				while ($r = $resIncCat->fetch_array()) {
					$cat = trim((string) ($r['category'] ?? ''));
					$amt = (int) ($r['sumpos'] ?? 0);
					if ($amt === 0) {
						continue;
					}
					$seasonIncomeByCategory[] = array('category' => $cat, 'amount' => $amt);
				}
				if ($resIncCat) {
					$resIncCat->free();
				}
			} catch (\Throwable $e) {
				$seasonIncomeByCategory = array();
			}

			try {
				$resExpCat = $this->_db->querySelect(
					array('finance_category' => 'category', 'SUM(CASE WHEN betrag < 0 THEN (0 - betrag) ELSE 0 END)' => 'expense'),
					'konto',
					'verein_id IN (' . $clubIdsInSql . ') AND datum >= %d AND datum <= %d AND betrag < 0 GROUP BY finance_category',
					array((int) $reportStartTs, (int) $reportEndTs),
					0
				);
				while ($r = $resExpCat->fetch_array()) {
					$cat = trim((string) ($r['category'] ?? ''));
					$amt = (int) ($r['expense'] ?? 0);
					if ($amt === 0) {
						continue;
					}
					$seasonExpenseByCategory[] = array('category' => $cat, 'amount' => $amt);
				}
				if ($resExpCat) {
					$resExpCat->free();
				}
			} catch (\Throwable $e) {
				$seasonExpenseByCategory = array();
			}
		}

		usort($seasonIncomeByCategory, function ($a, $b) {
			return (int) ($b['amount'] ?? 0) <=> (int) ($a['amount'] ?? 0);
		});
		usort($seasonExpenseByCategory, function ($a, $b) {
			return (int) ($b['amount'] ?? 0) <=> (int) ($a['amount'] ?? 0);
		});

		// Sort fixed categories by income desc for nicer UI.
		usort($fixedIncomeByCategory, function ($a, $b) {
			return (int) ($b['income'] ?? 0) <=> (int) ($a['income'] ?? 0);
		});
		$fixedIncomeTotal = 0;
		foreach ($fixedIncomeByCategory as $fcRow) {
			$fixedIncomeTotal += (int) ($fcRow['income'] ?? 0);
		}

		// Current contract obligations: wages + contract bonus "values" (not yet paid).
		$contractWagePro = 0;
		$contractWageReserve = 0;
		$contractWageYouth = 0;
		$contractBonusesGoal = 0;
		$contractBonusesAppearance = 0;
		$contractBonusesAssist = 0;
		$contractBonusesTitle = 0;
		$contractBonusesCleanSheet = 0;
		try {
			$contractWagePro = (int) TeamsDataService::getTotalPlayersSalariesOfTeam($this->_websoccer, $this->_db, $proClubId);
			if ($reserveClubId > 0 && $reserveClubId !== $proClubId) {
				$contractWageReserve = (int) TeamsDataService::getTotalPlayersSalariesOfTeam($this->_websoccer, $this->_db, $reserveClubId);
			}
			if ($youthClubId > 0) {
				$contractWageYouth = (int) YouthPlayersDataService::computeSalarySumOfYouthPlayersOfTeam($this->_websoccer, $this->_db, $youthClubId);
			}
		} catch (\Throwable $e) {
			$contractWagePro = 0;
			$contractWageReserve = 0;
			$contractWageYouth = 0;
		}

		try {
			// Contract bonus "values" from current squad contracts (sum of trigger values).
			// NOTE: These are not the same as already paid bonuses in konto.
			$bonusCols = array(
				'COALESCE(SUM(vertrag_torpraemie),0)' => 'goal_bonus',
				'COALESCE(SUM(vertrag_einsatzpraemie),0)' => 'appearance_bonus',
				'COALESCE(SUM(vertrag_vorlagenpraemie),0)' => 'assist_bonus',
				'COALESCE(SUM(vertrag_titelpraemie),0)' => 'title_bonus',
				'COALESCE(SUM(vertrag_zu_null_praemie),0)' => 'clean_sheet_bonus'
			);

			$resBonusPro = $this->_db->querySelect($bonusCols, 'spieler', 'verein_id = %d AND status = \'1\'', array((int) $proClubId), 1);
			$rowBonusPro = $resBonusPro ? $resBonusPro->fetch_array() : null;
			if ($resBonusPro) $resBonusPro->free();

			if (is_array($rowBonusPro)) {
				$contractBonusesGoal = (int) ($rowBonusPro['goal_bonus'] ?? 0);
				$contractBonusesAppearance = (int) ($rowBonusPro['appearance_bonus'] ?? 0);
				$contractBonusesAssist = (int) ($rowBonusPro['assist_bonus'] ?? 0);
				$contractBonusesTitle = (int) ($rowBonusPro['title_bonus'] ?? 0);
				$contractBonusesCleanSheet = (int) ($rowBonusPro['clean_sheet_bonus'] ?? 0);
			}

			if ($reserveClubId > 0 && $reserveClubId !== $proClubId) {
				$resBonusRes = $this->_db->querySelect($bonusCols, 'spieler', 'verein_id = %d AND status = \'1\'', array((int) $reserveClubId), 1);
				$rowBonusRes = $resBonusRes ? $resBonusRes->fetch_array() : null;
				if ($resBonusRes) $resBonusRes->free();

				if (is_array($rowBonusRes)) {
					$contractBonusesGoal += (int) ($rowBonusRes['goal_bonus'] ?? 0);
					$contractBonusesAppearance += (int) ($rowBonusRes['appearance_bonus'] ?? 0);
					$contractBonusesAssist += (int) ($rowBonusRes['assist_bonus'] ?? 0);
					$contractBonusesTitle += (int) ($rowBonusRes['title_bonus'] ?? 0);
					$contractBonusesCleanSheet += (int) ($rowBonusRes['clean_sheet_bonus'] ?? 0);
				}
			}
		} catch (\Throwable $e) {
			// ignore bonus failures, keep wages
		}

		$contractBonusesTotal = $contractBonusesGoal + $contractBonusesAppearance + $contractBonusesAssist + $contractBonusesTitle + $contractBonusesCleanSheet;

		$contractStaffTotal = 0;
		if (class_exists('SeasonEndSalaryPaymentsService') && SeasonEndSalaryPaymentsService::isSeasonEndSalaryMode()) {
			$contractStaffTotal = (int) SeasonEndSalaryPaymentsService::computeAnnualStaffSalaryCostForTeam($this->_db, $proClubId);
			if ($reserveClubId > 0 && $reserveClubId !== $proClubId) {
				$contractStaffTotal += (int) SeasonEndSalaryPaymentsService::computeAnnualStaffSalaryCostForTeam($this->_db, $reserveClubId);
			}
		}

		$contractWageTotal = $contractWagePro + $contractWageReserve + $contractWageYouth + $contractStaffTotal;
		$contractExpensesTotal = $contractWageTotal + $contractBonusesTotal;

		$sumExpenseBySubject = function ($clubId, $subjectKey) use ($minDate, $weekStart) {
			$clubId = (int) $clubId;
			if ($clubId < 1) return 0;
			$sum = 0;
			try {
				$res = $this->_db->querySelect(
					array('SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'),
					'konto',
					'verein_id = %d AND datum > %d AND verwendung = \'%s\'',
					array($clubId, (int) $weekStart, (string) $subjectKey),
					1
				);
				$row = $res->fetch_array();
				$res->free();
				$sum = (int) ($row['expense'] ?? 0);
			} catch (Exception $e) {
				$sum = 0;
			}
			return $sum;
		};

		$sumExpenseAllByClub = function ($clubId) use ($weekStart) {
			$clubId = (int) $clubId;
			if ($clubId < 1) return 0;
			$sum = 0;
			try {
				$res = $this->_db->querySelect(
					array('SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'),
					'konto',
					'verein_id = %d AND datum > %d',
					array($clubId, (int) $weekStart),
					1
				);
				$row = $res->fetch_array();
				$res->free();
				$sum = (int) ($row['expense'] ?? 0);
			} catch (Exception $e) {
				$sum = 0;
			}
			return $sum;
		};

		$sumExpenseByFinanceCategory = function ($clubId, $category) use ($weekStart) {
			$clubId = (int) $clubId;
			if ($clubId < 1) {
				return 0;
			}
			$cat = trim((string) $category);
			if ($cat === '') {
				return 0;
			}
			try {
				$res = $this->_db->querySelect(
					array('SUM(CASE WHEN betrag < 0 THEN (0 - betrag) ELSE 0 END)' => 'expense'),
					'konto',
					'verein_id = %d AND datum > %d AND finance_category = \'%s\'',
					array($clubId, (int) $weekStart, $cat),
					1
				);
				$row = $res->fetch_array();
				$res->free();
				return (int) ($row['expense'] ?? 0);
			} catch (Exception $e) {
				return 0;
			}
		};

		$wagePro = $sumExpenseBySubject($proClubId, 'match_salarypayment_subject');
		$wageReserve = $sumExpenseBySubject($reserveClubId, 'match_salarypayment_subject');
		$wageYouth = $sumExpenseBySubject($youthClubId, 'youthteam_salarypayment_subject');

		// Guard against accidental duplicate club IDs (should not happen, but prevents double counting).
		if ($reserveClubId === $proClubId && $reserveClubId > 0) {
			$wageReserve = 0;
		}

		if ($wagePro < 1) {
			$wagePro = $sumExpenseByFinanceCategory($proClubId, 'wages');
		}
		if ($wageReserve < 1 && $reserveClubId > 0 && $reserveClubId !== $proClubId) {
			$wageReserve = $sumExpenseByFinanceCategory($reserveClubId, 'wages');
		}
		if ($wageYouth < 1 && $youthClubId > 0 && $youthClubId !== $proClubId && $youthClubId !== $reserveClubId) {
			$wageYouth = $sumExpenseByFinanceCategory($youthClubId, 'wages');
		}

		$bonusPro = $sumExpenseBySubject($proClubId, 'match_bonuspayment_subject');
		$bonusReserve = $sumExpenseBySubject($reserveClubId, 'match_bonuspayment_subject');
		$bonusesTotal = $bonusPro + $bonusReserve;
		if ($reserveClubId === $proClubId && $reserveClubId > 0) {
			$bonusesTotal = $bonusPro;
		}
		if ($bonusesTotal < 1) {
			$bp = $sumExpenseByFinanceCategory($proClubId, 'bonuses');
			$br = ($reserveClubId > 0 && $reserveClubId !== $proClubId) ? $sumExpenseByFinanceCategory($reserveClubId, 'bonuses') : 0;
			$bonusesTotal = $bp + $br;
			if ($reserveClubId === $proClubId && $reserveClubId > 0) {
				$bonusesTotal = $bp;
			}
		}

		$staffPro = $sumExpenseBySubject($proClubId, 'staff_weekly_salary_subject');
		$staffReserve = $sumExpenseBySubject($reserveClubId, 'staff_weekly_salary_subject');
		$staffTotal = $staffPro + $staffReserve;
		if ($reserveClubId === $proClubId && $reserveClubId > 0) {
			$staffTotal = $staffPro;
		}

		$languagePro = $sumExpenseBySubject($proClubId, 'language_course_weekly_fee_subject');
		$languageReserve = $sumExpenseBySubject($reserveClubId, 'language_course_weekly_fee_subject');
		$languageYouth = $sumExpenseBySubject($youthClubId, 'language_course_weekly_fee_subject');
		// Avoid double counting when youth team shares the same club id.
		if ($youthClubId === $proClubId || $youthClubId === $reserveClubId) {
			$languageYouth = 0;
		}
		$languageTotal = $languagePro + $languageReserve + $languageYouth;

		$youthCampTotal = $sumExpenseBySubject($youthClubId, 'trainingcamp_booking_costs_subject');

		$clubIds = array();
		if ($proClubId > 0) $clubIds[] = $proClubId;
		if ($reserveClubId > 0) $clubIds[] = $reserveClubId;
		if ($youthClubId > 0) $clubIds[] = $youthClubId;
		$clubIds = array_values(array_unique($clubIds));

		$expensesTotal = 0;
		foreach ($clubIds as $cid) {
			$expensesTotal += $sumExpenseAllByClub($cid);
		}

		$includedTotal =
			$wagePro + $wageReserve + $wageYouth +
			$bonusesTotal + $staffTotal + $languageTotal +
			$youthCampTotal;

		$restTotal = max(0, $expensesTotal - $includedTotal);

		// Average fixed costs per week (last X days) to stabilize random outliers.
		$avgDays = 28;
		try {
			$avgDays = (int) getConfig('finances_fixedcosts_avg_days');
		} catch (\Throwable $e) {
			$avgDays = 28;
		}
		if ($avgDays < 7) {
			$avgDays = 28;
		}

		$avgSeconds = $avgDays * 24 * 3600;
		$avgStart = $now - $avgSeconds;
		$avgWeeksFactor = max(0.1, $avgDays / 7.0);

		$sumExpenseBySubjectAvg = function ($clubId, $subjectKey) use ($avgStart) {
			$clubId = (int) $clubId;
			if ($clubId < 1) return 0;
			$sum = 0;
			try {
				$res = $this->_db->querySelect(
					array('SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'),
					'konto',
					'verein_id = %d AND datum > %d AND verwendung = \'%s\'',
					array($clubId, (int) $avgStart, (string) $subjectKey),
					1
				);
				$row = $res->fetch_array();
				$res->free();
				$sum = (int) ($row['expense'] ?? 0);
			} catch (Exception $e) {
				$sum = 0;
			}
			return $sum;
		};

		$sumExpenseAllByClubAvg = function ($clubId) use ($avgStart) {
			$clubId = (int) $clubId;
			if ($clubId < 1) return 0;
			$sum = 0;
			try {
				$res = $this->_db->querySelect(
					array('SUM(CASE WHEN betrag < 0 THEN (0-betrag) ELSE 0 END)' => 'expense'),
					'konto',
					'verein_id = %d AND datum > %d',
					array($clubId, (int) $avgStart),
					1
				);
				$row = $res->fetch_array();
				$res->free();
				$sum = (int) ($row['expense'] ?? 0);
			} catch (Exception $e) {
				$sum = 0;
			}
			return $sum;
		};

		$avgWagePro = (int) round($sumExpenseBySubjectAvg($proClubId, 'match_salarypayment_subject') / $avgWeeksFactor);
		$avgWageReserve = (int) round($sumExpenseBySubjectAvg($reserveClubId, 'match_salarypayment_subject') / $avgWeeksFactor);
		$avgWageYouth = (int) round($sumExpenseBySubjectAvg($youthClubId, 'youthteam_salarypayment_subject') / $avgWeeksFactor);
		if ($reserveClubId === $proClubId && $reserveClubId > 0) {
			$avgWageReserve = 0;
		}

		$avgBonusesPro = (int) round($sumExpenseBySubjectAvg($proClubId, 'match_bonuspayment_subject') / $avgWeeksFactor);
		$avgBonusesReserve = (int) round($sumExpenseBySubjectAvg($reserveClubId, 'match_bonuspayment_subject') / $avgWeeksFactor);
		$avgBonusesTotal = $avgBonusesPro + $avgBonusesReserve;
		if ($reserveClubId === $proClubId && $reserveClubId > 0) {
			$avgBonusesTotal = $avgBonusesPro;
		}

		$avgStaffPro = (int) round($sumExpenseBySubjectAvg($proClubId, 'staff_weekly_salary_subject') / $avgWeeksFactor);
		$avgStaffReserve = (int) round($sumExpenseBySubjectAvg($reserveClubId, 'staff_weekly_salary_subject') / $avgWeeksFactor);
		$avgStaffTotal = $avgStaffPro + $avgStaffReserve;
		if ($reserveClubId === $proClubId && $reserveClubId > 0) {
			$avgStaffTotal = $avgStaffPro;
		}

		$avgLanguagePro = (int) round($sumExpenseBySubjectAvg($proClubId, 'language_course_weekly_fee_subject') / $avgWeeksFactor);
		$avgLanguageReserve = (int) round($sumExpenseBySubjectAvg($reserveClubId, 'language_course_weekly_fee_subject') / $avgWeeksFactor);
		$avgLanguageYouth = (int) round($sumExpenseBySubjectAvg($youthClubId, 'language_course_weekly_fee_subject') / $avgWeeksFactor);
		if ($youthClubId === $proClubId || $youthClubId === $reserveClubId) {
			$avgLanguageYouth = 0;
		}
		$avgLanguageTotal = $avgLanguagePro + $avgLanguageReserve + $avgLanguageYouth;

		$avgYouthCampTotal = (int) round($sumExpenseBySubjectAvg($youthClubId, 'trainingcamp_booking_costs_subject') / $avgWeeksFactor);

		$avgClubIds = array();
		if ($proClubId > 0) $avgClubIds[] = $proClubId;
		if ($reserveClubId > 0) $avgClubIds[] = $reserveClubId;
		if ($youthClubId > 0) $avgClubIds[] = $youthClubId;
		$avgClubIds = array_values(array_unique($avgClubIds));

		$avgExpensesTotal = 0;
		foreach ($avgClubIds as $cid) {
			$avgExpensesTotal += $sumExpenseAllByClubAvg($cid);
		}
		$avgExpensesTotal = (int) round($avgExpensesTotal / $avgWeeksFactor);

		$avgIncludedTotal =
			$avgWagePro + $avgWageReserve + $avgWageYouth +
			$avgBonusesTotal + $avgStaffTotal + $avgLanguageTotal +
			$avgYouthCampTotal;
		$avgRestTotal = max(0, $avgExpensesTotal - $avgIncludedTotal);

		$weeklyFixedCostsAvg = array(
			'wagePro' => $avgWagePro,
			'wageReserve' => $avgWageReserve,
			'wageYouth' => $avgWageYouth,
			'bonuses' => $avgBonusesTotal,
			'staff' => $avgStaffTotal,
			'languageCourses' => $avgLanguageTotal,
			'youthCamp' => $avgYouthCampTotal,
			'rest' => $avgRestTotal,
			'total' => $avgExpensesTotal,
			'included' => $avgIncludedTotal,
		);

		return array(
			'majorPositions' => $majorPositions,
			'categoryBalances' => $categoryBalances,
			'cashflowMonthly' => $cashflowMonthly,
			'yearlyPL' => $yearlyPL,
			'currentYear' => $currentYear,
			'teamBudget' => $teamBudget,
			'expenseLastYear' => $expenseLastYear,
			'weeklyFixedCostsAvg' => $weeklyFixedCostsAvg,
			'weeklyFixedCosts' => array(
				'wagePro' => $wagePro,
				'wageReserve' => $wageReserve,
				'wageYouth' => $wageYouth,
				'bonuses' => $bonusesTotal,
				'staff' => $staffTotal,
				'languageCourses' => $languageTotal,
				'youthCamp' => $youthCampTotal,
				'rest' => $restTotal,
				'total' => $expensesTotal,
				'included' => $includedTotal,
			),
			'seasonTotals' => $seasonTotals,
			'currentSeasonTotals' => $currentSeasonTotals,
			'fixedIncomeByCategory' => $fixedIncomeByCategory,
			'fixedIncomeTotal' => $fixedIncomeTotal,
			'contractWageTotals' => array(
				'wagePro' => $contractWagePro,
				'wageReserve' => $contractWageReserve,
				'wageYouth' => $contractWageYouth,
				'staff' => $contractStaffTotal,
				'total' => $contractWageTotal,
			),
			'contractBonusTotals' => array(
				'goalBonus' => $contractBonusesGoal,
				'appearanceBonus' => $contractBonusesAppearance,
				'assistBonus' => $contractBonusesAssist,
				'titleBonus' => $contractBonusesTitle,
				'cleanSheetBonus' => $contractBonusesCleanSheet,
				'total' => $contractBonusesTotal,
			),
			'contractExpensesTotal' => $contractExpensesTotal,
			'seasonIncomeByCategory' => $seasonIncomeByCategory,
			'seasonExpenseByCategory' => $seasonExpenseByCategory,
			'financeReportStartTs' => (int) $reportStartTs,
			'financeReportEndTs' => (int) $reportEndTs,
		);
	}

}

?>