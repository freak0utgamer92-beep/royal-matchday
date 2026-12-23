<?php
class AiTransferRoomReviewJob extends AbstractJob {
	public function execute() {
		require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		AiTransferJobService::run('transferroom_review', $this->_websoccer, $this->_db);
	}
}
