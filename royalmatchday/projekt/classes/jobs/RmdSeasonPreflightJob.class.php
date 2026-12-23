<?php
require_once __DIR__.'/../services/RmdSeasonCloseChecks.class.php';
require_once __DIR__.'/../services/RmdSeasonExecution.class.php';
require_once __DIR__.'/../services/RmdEditorial.class.php';

final class RmdSeasonPreflightJob extends AbstractJob {
    public function execute() {
        if (!SeasonMaintenanceService::active($this->_db)) {
            if (ClubProtectionService::ready($this->_db)) ClubProtectionService::reconcileChanges($this->_db,(int)getNowAsTimestamp());
            RmdSeasonCloseChecks::monitor($this->_db);
            $missing=RefereeDataService::appointUpcoming($this->_websoccer,$this->_db);
            if ($missing) error_log('Schiedsrichteransetzung fehlt für Begegnungen '.implode(', ',$missing));
            RmdEditorial::createDueTasks($this->_db,time());
        }
        RmdSeasonExecution::run($this->_websoccer,$this->_db,$this->_i18n);
    }
}
