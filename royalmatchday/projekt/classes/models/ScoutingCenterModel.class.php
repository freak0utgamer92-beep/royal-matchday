<?php

require_once(__DIR__ . '/../services/ScoutingWatchlistDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingPoolDataService.class.php');

class ScoutingCenterModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return (getConfig('transfermarket_enabled') == 1);
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		ScoutingPoolDataService::runDiscoveryTicks($this->_db, $clubId);
		ScoutingPoolDataService::runWebsoccerDiscoveryTicks($this->_db, $clubId);

		$orders = ScoutingSearchOrderDataService::getActive($this->_db, $clubId);
		$scoutKpis = ScoutingScoutDataService::getKpis($this->_db, $clubId);
		$poolSummary = ScoutingPoolDataService::getDiscoveredSummary($this->_db, $clubId);
		$poolPlayers = ScoutingPoolDataService::getDiscoveredPlayers($this->_db, $clubId, 6);
		$websoccerDiscoveries = ScoutingPoolDataService::getWebsoccerDiscoveries($this->_db, $clubId, 6);
		$watchlist = ScoutingWatchlistDataService::getPlayerIds($this->_db, $clubId);
		$coverage = ScoutingScoutDataService::getNetworkCoverage($this->_db, $clubId);

		$visibleProfiles = count($poolPlayers) + count($websoccerDiscoveries);
		$recent = array();
		foreach ($poolPlayers as $player) {
			$recent[] = array(
				'name' => (string) ($player['name'] ?? 'Unbekannter Spieler'),
				'meta' => trim((string) ($player['position'] ?? '-') . ' · ' . (string) ($player['club'] ?? 'Vereinslos')),
				'progress' => (int) ($player['scouting_status'] ?? 0),
				'knowledge' => (string) ($player['knowledge_label'] ?? 'Neu entdeckt')
			);
		}

		return array(
			'scouting_center_kpis' => array(
				array('label' => 'Aktive Scouts', 'value' => (int) ($scoutKpis['active'] ?? 0), 'hint' => 'im Profi-Scouting', 'icon' => 'icon-user', 'tone' => 'gold'),
				array('label' => 'Suchaufträge', 'value' => count($orders), 'hint' => 'aktive Aufträge', 'icon' => 'icon-search', 'tone' => 'green'),
				array('label' => 'Entdeckungen', 'value' => (int) ($poolSummary['players'] ?? 0) + count($websoccerDiscoveries), 'hint' => 'für Ihren Verein sichtbar', 'icon' => 'icon-binoculars', 'tone' => 'blue'),
				array('label' => 'Sichtbare Profile', 'value' => $visibleProfiles, 'hint' => 'letzte Entdeckungen', 'icon' => 'icon-file', 'tone' => 'violet'),
				array('label' => 'Abdeckung', 'value' => $coverage . '%', 'hint' => 'weltweites Netzwerk', 'icon' => 'icon-globe', 'tone' => 'gold')
			),
			'scouting_center_watchlist_count' => count($watchlist),
			'scouting_center_recent' => $recent,
			'scouting_center_pool_complete' => (int) ($poolSummary['complete'] ?? 0)
		);
	}
}

?>
