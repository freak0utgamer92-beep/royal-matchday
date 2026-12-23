<?php

require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingPoolDataService.class.php');

class ScoutingPoolModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return (getConfig("transfermarket_enabled") == 1);
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		ScoutingPoolDataService::runDiscoveryTicks($this->_db, $clubId);
		$players = ScoutingPoolDataService::getDiscoveredPlayers($this->_db, $clubId, 150);
		$sources = ScoutingPoolDataService::getSources($this->_db, 100);
		$summary = ScoutingPoolDataService::getDiscoveredSummary($this->_db, $clubId);

		return array(
			"scouting_pool_players" => $players,
			"scouting_pool_sources" => $sources,
			"scouting_pool_summary" => $summary,
			"scouting_pool_selected" => count($players) ? $players[0] : null
		);
	}
}

?>
