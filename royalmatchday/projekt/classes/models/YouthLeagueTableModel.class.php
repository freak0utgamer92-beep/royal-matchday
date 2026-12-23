<?php

class YouthLeagueTableModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return YouthLeagueDataService::isEnabled() && (int) getConfig('youth_enabled', 1) === 1;
	}

	public function getTemplateParameters() {
		YouthLeagueDataService::ensureSchema($this->_db);
		$leagueId = (int) $this->_websoccer->getRequestParameter('id');
		$seasonParam = $this->_websoccer->getRequestParameter('season');
		$seasonId = (int) $seasonParam;
		$league = YouthLeagueDataService::getLeagueById($this->_db, $leagueId);
		if ($seasonId < 1 && $league) {
			$seasonId = YouthLeagueDataService::getPreferredSeasonIdForLeague($this->_db, $leagueId, (string) ($league['land'] ?? ''));
		}
		if ($seasonId < 1) {
			$seasonId = YouthLeagueDataService::getCurrentSeasonId($this->_db);
		}
		if ($seasonId < 1) {
			$seasonId = YouthLeagueDataService::getLatestSeasonId($this->_db);
		}

		$standings = array();
		if ($league && $seasonId > 0) {
			$standings = YouthLeagueDataService::getStandingsRows($this->_db, $leagueId, $seasonId);
		}
		$leagueProgress = array('total' => 0, 'played' => 0, 'last_matchday' => 0);
		if ($league && $seasonId > 0) {
			$leagueProgress = YouthLeagueDataService::getLeagueSeasonMatchProgress($this->_db, $leagueId, $seasonId);
		}

		$markers = array();
		if ($league) {
			$land = trim((string) ($league['land'] ?? ''));
			$iso = YouthLeagueDataService::resolveLandToIso2($land);
			$league['land_iso2'] = $iso;
			$league['land_flag_url'] = YouthLeagueDataService::getLandFlagImgUrl($iso);
			$league['league_display_name'] = YouthLeagueDataService::formatYouthLeagueListTitle((string) ($league['name'] ?? ''), $iso);
			$league['land_flag_emoji'] = YouthLeagueDataService::getLandFlagEmoji($land);
			$markers = YouthLeagueDataService::getYouthLeagueTableMarkers($this->_db,$leagueId,$standings?count($standings):null);
		}

		$leagueLevel = $league ? (int) ($league['level'] ?? 1) : 1;
		if (count($standings) && $league) {
			$standings = YouthLeagueDataService::enrichYouthLeagueStandingsForPresentation(
				$this->_db,
				$leagueId,
				$seasonId,
				$standings,
				$markers,
				$leagueLevel
			);
		}

		$tableLegendEntries = array();
		if (count($standings) && count($markers)) {
			$tableLegendEntries = YouthLeagueDataService::buildYouthLeagueTableLegendRows($markers, $standings);
		}

		$tableSpotlights = array();
		if ($league && $seasonId > 0 && count($standings)) {
			$tableSpotlights = YouthLeagueDataService::buildYouthLeagueTableSpotlights($this->_db, $leagueId, $seasonId, $standings);
		}

		$leagueSquadTotals = array('avg_strength' => 0.0, 'total_mv' => 0, 'player_count' => 0);
		$seasonLabel = '';
		$maxMatchday = 0;
		if ($league && $seasonId > 0) {
			$leagueSquadTotals = YouthLeagueDataService::getYouthLeagueSquadTotals($this->_db, $leagueId, $seasonId);
			$seasonLabel = YouthLeagueDataService::getSaisonDisplayLabel($this->_db, $seasonId);
			$maxMatchday = YouthLeagueDataService::getYouthLeagueMaxMatchday($this->_db, $leagueId, $seasonId);
		}
		$leagueSquadTotals['total_mv_fmt'] = YouthLeagueDataService::formatYouthMarktwertShort((int) ($leagueSquadTotals['total_mv'] ?? 0));
		$leaderRow = (count($standings) > 0) ? $standings[0] : null;

		return array(
			'league' => $league,
			'leagueId' => $leagueId,
			'seasonId' => $seasonId,
			'seasonLabel' => $seasonLabel,
			'maxMatchday' => $maxMatchday,
			'standingsRows' => $standings,
			'tableMarkers' => $markers,
			'tableLegendEntries' => $tableLegendEntries,
			'leagueProgress' => $leagueProgress,
			'leagueTeamCount' => count($standings),
			'tableSpotlights' => $tableSpotlights,
			'leagueSquadTotals' => $leagueSquadTotals,
			'leaderRow' => $leaderRow,
		);
	}
}
