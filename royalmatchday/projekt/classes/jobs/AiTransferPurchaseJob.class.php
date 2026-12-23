<?php
class AiTransferPurchaseJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('purchase', $this->_websoccer, $this->_db);
	}
}
