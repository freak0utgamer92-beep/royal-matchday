<?php
class AiSquadAnalysisJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('squad_analysis', $this->_websoccer, $this->_db);
	}
}
