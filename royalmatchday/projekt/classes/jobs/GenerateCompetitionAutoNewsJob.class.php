<?php

class GenerateCompetitionAutoNewsJob extends AbstractJob {
	function execute() {
		if (!class_exists('CompetitionAutoNewsService')) {
			return;
		}
		CompetitionAutoNewsService::processAutoGeneration($this->_websoccer, $this->_db);
	}
}

?>

