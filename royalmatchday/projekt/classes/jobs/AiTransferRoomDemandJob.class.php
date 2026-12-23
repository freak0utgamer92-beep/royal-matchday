<?php
class AiTransferRoomDemandJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('transferroom_demand', $this->_websoccer, $this->_db);
	}
}
