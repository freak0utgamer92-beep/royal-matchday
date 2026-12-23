<?php
/**
 * Kompatibler Sammel-Cron. Intern laufen alle Aufgaben als getrennte,
 * gesperrte und protokollierte Phasen.
 */
class ProcessAiTransferMarketJob extends AbstractJob {

	public function execute() {
		if (!class_exists('AiTransferJobService')) {
			require_once __DIR__ . '/../services/AiTransferJobService.class.php';
		}
		AiTransferJobService::runPipeline($this->_websoccer, $this->_db);
	}
}
