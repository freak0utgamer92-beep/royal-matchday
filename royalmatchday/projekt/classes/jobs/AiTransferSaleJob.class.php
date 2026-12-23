<?php
class AiTransferSaleJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('sale', $this->_websoccer, $this->_db);
	}
}
