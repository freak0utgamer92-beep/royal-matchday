<?php
class AiTransferNegotiationJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('negotiation', $this->_websoccer, $this->_db);
	}
}
