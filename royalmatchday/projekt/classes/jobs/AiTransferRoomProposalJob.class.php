<?php
class AiTransferRoomProposalJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('transferroom_proposal', $this->_websoccer, $this->_db);
	}
}
