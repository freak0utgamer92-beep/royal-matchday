<?php
/******************************************************
 * Annual salary & performance bonuses at league season end.
 * When finance_salaries_at_season_end is enabled, match-level salary
 * debits are skipped; this service runs from admin season-complete.
 ******************************************************/

class SeasonEndSalaryPaymentsService {

	public static function isSeasonEndSalaryMode() {
		return (int) getConfig('finance_salaries_at_season_end', 1) === 1;
	}

	/**
	 * Pay all player / youth / staff compensation for clubs in the league whose season is being completed.
	 * Must run before season player stat reset (sa_tore, sa_spiele, …).
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $ligaId
	 */
	public static function processLeagueSeasonEnd(WebSoccer $websoccer, DbConnection $db, $ligaId, int $seasonId) {
		if (!self::isSeasonEndSalaryMode()) {
			return;
		}
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return;
		}

		$sender = 'match_salarypayment_sender';

		try {
			$res = $db->querySelect('id', 'verein', 'liga_id = %d', $ligaId, 500);
		} catch (Exception $e) {
			return;
		}
		$teamIds = array();
		while ($row = $res->fetch_array()) {
			$tid = (int) ($row['id'] ?? 0);
			if ($tid > 0) {
				$teamIds[] = $tid;
			}
		}
		$res->free();
		$teamIds = array_values(array_unique($teamIds));
		if (!count($teamIds)) {
			return;
		}

        [$from,$to]=self::window($db,$seasonId);
		foreach ($teamIds as $teamId) {
            $fraction=ClubProtectionService::managedFraction($db,$teamId,$from,$to);
            if ($fraction===0.0 && !ClubProtectionService::ready($db)) continue;
			$senior = self::seniorSeasonCompensation($db,$teamId);
			$youth = class_exists('YouthPlayersDataService') ? (int) YouthPlayersDataService::computeSalarySumOfYouthPlayersOfTeam($websoccer,$db,$teamId) : 0;
			$staff = self::computeAnnualStaffSalaryCostForTeam($db,$teamId);
            $managed=$fraction<1 ? self::seniorSeasonCompensation($db,$teamId,$fraction,$from,$to) : $senior;
            $managedYouth=(int)round($youth*$fraction);
            $managedStaff=(int)round($staff*$fraction);
			FinanceSeasonSettlementService::once($db, 'payroll', $seasonId, $teamId,
                static function()use($websoccer,$db,$teamId,$sender,$seasonId,$senior,$youth,$staff,$managed,$managedYouth,$managedStaff,$from,$to): void {
                    foreach (['match_salarypayment_subject'=>max(0,$senior['total']-$managed['total']),
                        'youthteam_salarypayment_subject'=>$youth-$managedYouth,'staff_weekly_salary_subject'=>$staff-$managedStaff] as $subject=>$amount) {
                        if ($amount>0) ClubProtectionService::suspend($db,$teamId,$amount,$subject,['season_id'=>$seasonId,'period_from'=>$from,'period_to'=>$to,
                            'idempotency_key'=>'payroll-suspended:'.$seasonId.':'.$teamId.':'.$subject]);
                    }
                    if ($managed['total'] || $managedYouth || $managedStaff) {
                        self::settleTeam($websoccer,$db,$teamId,$sender,$seasonId,$managed,$managedYouth,$managedStaff);
                    }
                });
		}
	}


    public static function window(DbConnection $db,int $season): array
    {
        $row=RmdSpotlightService::query($db,"SELECT C.start_date,C.planned_end_date,MIN(M.datum) AS kickoff
            FROM saison S LEFT JOIN season_cycle C ON C.id=S.season_cycle_id
            LEFT JOIN spiel M ON M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.datum>0
            WHERE S.id=? GROUP BY C.start_date,C.planned_end_date",[$season])[0]??[];
        $now=(int)getNowAsTimestamp();
        $from=(int)(($row['start_date']??0)?:($row['kickoff']??0));
        $end=(int)($row['planned_end_date']??0);
        return [$from?:$now,$end>$from?$end:$now];
    }

	private static function _getActiveLoanContract(DbConnection $db, $playerId, $borrowerTeamId) {
		$result = $db->querySelect('*', 'player_loan_contract',
			'player_id = %d AND borrower_team_id = %d AND status = \'active\'',
			array((int) $playerId, (int) $borrowerTeamId), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return is_array($row) ? $row : null;
	}

	/**
	 * One debit for base salary + performance bonuses from season counters (excludes title bonus; champion title bonus stays in season-complete).
	 */
	public static function seniorSeasonCompensation(DbConnection $db,$teamId,float $fraction=1,int $from=0,int $to=0): array {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return ['total' => 0, 'lenderShares' => []];
		}

		$cols = array(
			'id', 'vertrag_gehalt', 'vertrag_torpraemie', 'vertrag_einsatzpraemie', 'vertrag_vorlagenpraemie',
			'sa_tore', 'sa_assists', 'sa_spiele'
		);
		try {
			$res = $db->querySelect(implode(',', $cols), 'spieler', 'verein_id = %d AND status = \'1\'', $teamId, 500);
		} catch (Exception $e) {
			return ['total' => 0, 'lenderShares' => []];
		}

        $managedPerformance=[];
        if ($fraction>0 && $fraction<1) {
            $root=(int)(ClubProtectionService::status($db,$teamId)['root_id']??$teamId);
            $managedPerformance=array_column(RmdSpotlightService::query($db,"SELECT B.spieler_id AS id,COUNT(*) AS apps,
                SUM(B.tore) AS goals,SUM(B.assists) AS assists FROM spiel_berechnung B JOIN spiel M ON M.id=B.spiel_id
                WHERE B.team_id=? AND B.minuten_gespielt>=? AND M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
                AND M.datum>=? AND M.datum<? AND NOT EXISTS (SELECT 1 FROM rmd_club_protection_period R
                    WHERE R.club_id=? AND R.started_at<=M.datum AND (R.ended_at IS NULL OR R.ended_at>M.datum))
                GROUP BY B.spieler_id",[$teamId,(int)getConfig('sim_played_min_minutes',1),$from,$to,$root]),null,'id');
        }
		$loanShareByLender = array();
		$total = 0;

		while ($p = $res->fetch_array()) {
			$pid = (int) ($p['id'] ?? 0);
			$base = (int)round((int)($p['vertrag_gehalt']??0)*$fraction);
			$borrowerBase = $base;

			$loan = self::_getActiveLoanContract($db, $pid, $teamId);
			if ($loan) {
				$pct = isset($loan['salary_share_lender_pct']) ? (int) $loan['salary_share_lender_pct'] : 0;
				if ($pct > 0) {
					$shareAmount = (int) round($base * $pct / 100);
					if ($shareAmount > 0) {
						$borrowerBase -= $shareAmount;
						$lid = (int) $loan['lender_team_id'];
						if ($lid > 0) {
							if (!isset($loanShareByLender[$lid])) {
								$loanShareByLender[$lid] = 0;
							}
							$loanShareByLender[$lid] += $shareAmount;
						}
					}
				}
			}

            $goals=(int)($fraction>=1?($p['sa_tore']??0):($managedPerformance[$pid]['goals']??0));
            $assists=(int)($fraction>=1?($p['sa_assists']??0):($managedPerformance[$pid]['assists']??0));
            $apps=(int)($fraction>=1?($p['sa_spiele']??0):($managedPerformance[$pid]['apps']??0));

			$perf = $goals * (int) ($p['vertrag_torpraemie'] ?? 0)
				+ $assists * (int) ($p['vertrag_vorlagenpraemie'] ?? 0)
				+ $apps * (int) ($p['vertrag_einsatzpraemie'] ?? 0);

			$total += $borrowerBase + $perf;
		}
		$res->free();

		return ['total' => $total, 'lenderShares' => $loanShareByLender];
	}

	private static function settleTeam(WebSoccer $websoccer, DbConnection $db, int $teamId, string $sender, int $seasonId, array $senior, int $youth, int $staff): void {
		$meta = ['source_system'=>'payroll','season_id'=>$seasonId,'managed_obligation'=>true];
		BankAccountDataService::bookDebit($websoccer, $db, $teamId, $senior['total'], 'match_salarypayment_subject', $sender, $meta, true);
		BankAccountDataService::bookDebit($websoccer, $db, $teamId, $youth, 'youthteam_salarypayment_subject', $sender, $meta, true);
		BankAccountDataService::bookDebit($websoccer, $db, $teamId, $staff, 'staff_weekly_salary_subject', (string) getConfig('projectname'), $meta, true);
		foreach ($senior['lenderShares'] as $lenderId => $share) {
			$lender = TeamsDataService::getTeamSummaryById($websoccer, $db, $lenderId);
			$borrower = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
			if (!BankAccountDataService::bookDebit($websoccer, $db, $lenderId, $share, 'transfer_loan_salary_share_subject', $borrower['team_name'] ?? '', ['source_system'=>'payroll','season_id'=>$seasonId], true)) continue;
			BankAccountDataService::bookCredit($websoccer, $db, $teamId, $share, 'transfer_loan_salary_share_subject', $lender['team_name'] ?? '', $meta, true);
		}
		if (class_exists('StaffsDataService') && StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			$db->queryUpdate(['last_salary_week'=>StaffsDataService::getCurrentSalaryWeekBucket()], 'staff_member', "status = 'active' AND team_id = %d", [$teamId]);
		}
	}

	/** Fixed salary costs for the configured game season. */
	public static function computeAnnualStaffSalaryCostForTeam(DbConnection $db, $teamId) {
		if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return 0;
		}
		StaffsDataService::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$total = 0;
		try {
			$res = $db->querySelect('*', 'staff_member', "status = 'active' AND team_id = %d", $teamId, 100);
			while ($row = $res->fetch_array()) {
				$total += (int) StaffsDataService::getFinalSeasonSalary(WebSoccer::getInstance(), $db, $row);
			}
			$res->free();
		} catch (Exception $e) {
			return 0;
		}
		return (int) $total;
	}
}
