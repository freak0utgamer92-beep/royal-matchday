<?php

class AlltimeTablePageModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		return AlltimeTableDataService::getPageData($this->_websoccer, $this->_db);
	}
}

?>
