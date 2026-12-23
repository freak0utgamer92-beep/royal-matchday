<?php

class GenerateNewsmagazineJob extends AbstractJob {
	function execute() {
		if (!class_exists('NewsmagazineService')) {
			return;
		}
		NewsmagazineService::processAutoGeneration($this->_websoccer, $this->_db);
	}
}

?>
