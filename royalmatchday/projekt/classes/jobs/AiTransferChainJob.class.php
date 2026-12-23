<?php
class AiTransferChainJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('chain', $this->_websoccer, $this->_db);
	}
}
