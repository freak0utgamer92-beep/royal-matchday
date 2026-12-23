<?php

class DatacenterModel implements IModel {

	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$tab = $this->param('tab', 'players');
		$allowedTabs = array('players', 'clubs', 'managers', 'nationalteams', 'competitions', 'records', 'history');
		if (!in_array($tab, $allowedTabs)) {
			$tab = 'players';
		}

		$filter = array(
			'tab' => $tab,
			'category' => $this->param('category', 'goals'),
			'period' => $this->param('period', 'all'),
			'top' => max(10, min(100, (int) $this->param('top', 50))),
			'league' => (int) $this->param('league', 0),
			'country' => $this->param('country', '')
		);

		return DatacenterDataService::buildOverview($this->_db, $filter);
	}

	private function param($key, $default) {
		if (isset($_REQUEST[$key])) {
			$value = trim((string) $_REQUEST[$key]);
			return $value !== '' ? $value : $default;
		}
		return $default;
	}
}

?>
