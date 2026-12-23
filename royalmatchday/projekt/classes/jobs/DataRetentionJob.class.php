<?php

class DataRetentionJob extends AbstractJob {
	public function execute() {
		NativeMatchArchiveService::archiveExpired($this->_db);
		DataRetentionService::cleanupExpiredFriendlies($this->_db);
		DataRetentionService::cleanupExpiredRuntime($this->_db);
		DataRetentionService::cleanupHistoricalMatchCalculations($this->_db);
		DataRetentionService::cleanupTechnicalActivity($this->_db);
		DataRetentionService::cleanupVolatileDiagnostics($this->_db);
		try {
			TemplateEngine::pruneCacheGenerations();
		} catch (RuntimeException $error) {
			error_log('Aufräumen des Vorlagen-Caches: '.$error->getMessage());
		}
	}
}

?>
