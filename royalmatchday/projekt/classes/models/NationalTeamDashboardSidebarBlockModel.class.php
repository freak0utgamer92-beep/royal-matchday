<?php

class NationalTeamDashboardSidebarBlockModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() { return TRUE; }

	public function getTemplateParameters() {
		try {
			$page = (string) $this->_websoccer->getRequestParameter('page');
			return NationalTeamMatchCenterService::build($this->_websoccer, $this->_db, strpos($page, 'u19') !== false ? 'u19' : 'first', false);
		} catch (Throwable $e) {
			return array('national_mc_team' => null);
		}
	}
}

?>
