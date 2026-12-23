<?php
class SynchronizeAbsencesJob extends AbstractJob {
	public function execute() {
		AbsencesDataService::synchronize($this->_websoccer, $this->_db);
	}
}
?>
