<?php

class MatchTraceRetentionJob extends AbstractJob {
    public function execute() {
        MatchSimulationTraceService::cleanupExpired($this->_db);
        $runtime = DataRetentionService::cleanupExpiredRuntime($this->_db);
        MatchStorageMaintenanceService::maintain($this->_db, $runtime['completed_runtime']);
    }
}
