<?php
class AiTransferCleanupJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('cleanup', $this->_websoccer, $this->_db);
	}
}
