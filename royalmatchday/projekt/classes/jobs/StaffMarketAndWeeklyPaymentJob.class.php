<?php

/**
 * Staff market refresh + season salary payments.
 */
class StaffMarketAndWeeklyPaymentJob extends AbstractJob {

	public function execute() {
		if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return;
		}

		if (StaffCenterService::installed($this->_db)) {
			StaffCenterJobs::run(new StaffCenterService($this->_db,$this->_websoccer),$this->_websoccer,$this->_db);
			return;
		}
		StaffsDataService::ensureSchema($this->_db);

		// Use shared generation logic (names + market refresh timing).
		StaffsDataService::refreshMarketIfNeeded($this->_websoccer, $this->_db);
		$this->_processSeasonPayments();
	}

	private function _processSeasonPayments() {
		if (class_exists('SeasonEndSalaryPaymentsService') && SeasonEndSalaryPaymentsService::isSeasonEndSalaryMode()) {
			return;
		}

		$result = $this->_db->querySelect('*', 'staff_member',
			"status = 'active' AND team_id > 0");

		while ($staff = $result->fetch_array()) {
			$teamId = (int) $staff['team_id'];
			if ($teamId < 1) {
				continue;
			}
			$currentSeasonId = (int) StaffsDataService::getCurrentSeasonIdForTeam($this->_db, $teamId);
			if ($currentSeasonId < 1) {
				continue;
			}
			$lastPaidSeason = (int) ($staff['last_salary_week'] ?? 0);
			if ($lastPaidSeason >= $currentSeasonId) {
				continue;
			}

			$seasonSalary = (int) StaffsDataService::getFinalSeasonSalary($this->_websoccer, $this->_db, $staff);
			if ($seasonSalary <= 0) {
				continue;
			}

            if (LeagueVisibilityService::clubUnderProtection($this->_db,$teamId)) {
                ClubProtectionService::suspend($this->_db,$teamId,$seasonSalary,'staff_weekly_salary_subject',
                    ['season_id'=>$currentSeasonId,'idempotency_key'=>'staff-pay:'.$staff['id'].':'.$currentSeasonId]);
                continue;
            }
            [$from,$to]=SeasonEndSalaryPaymentsService::window($this->_db,$currentSeasonId);
            $seasonSalary=(int)round($seasonSalary*ClubProtectionService::managedFraction($this->_db,$teamId,$from,$to));
            if ($seasonSalary>0) BankAccountDataService::bookDebit($this->_websoccer,$this->_db,$teamId,$seasonSalary,
                'staff_weekly_salary_subject',StaffsDataService::getConfigOrDefault('projectname','owspro'),
                ['source_system'=>'payroll','season_id'=>$currentSeasonId,'idempotency_key'=>'staff-pay:'.$staff['id'].':'.$currentSeasonId]);

			// Reuse existing column as "last paid season id" for backwards compatibility.
			$this->_db->queryUpdate(array('last_salary_week' => (string) $currentSeasonId), 'staff_member', 'id = %d', (int) $staff['id']);
		}

		$result->free();
	}
}

?>
