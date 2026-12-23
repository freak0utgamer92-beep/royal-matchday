<?php

class YouthLeaguesOverviewModel implements IModel {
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
		$rows = YouthLeagueDataService::getLeaguesOverview($this->_db);
		$userId = ($this->_websoccer->getUser() !== null) ? (int) $this->_websoccer->getUser()->id : 0;
		$youthLeagues = YouthLeagueDataService::enrichLeaguesOverviewRows($this->_db, $rows, $userId);
		$youthLeaguesSummary = YouthLeagueDataService::buildLeaguesOverviewSummary($youthLeagues);
		$youthLeaguesTop = YouthLeagueDataService::pickShowcaseLeagues($youthLeagues, 5);
		$landsSorted = array();
		foreach ($youthLeagues as $r) {
			$l = trim((string) ($r['land'] ?? ''));
			if ($l !== '') {
				$landsSorted[$l] = true;
			}
		}
		$landsSorted = array_keys($landsSorted);
		sort($landsSorted, SORT_LOCALE_STRING);
		$landsMeta = array();
		foreach ($landsSorted as $l) {
			$iso = YouthLeagueDataService::resolveLandToIso2($l);
			$landsMeta[] = array(
				'land' => $l,
				'flag' => YouthLeagueDataService::getLandFlagUnicode($l),
				'flag_url' => YouthLeagueDataService::getLandFlagImgUrl($iso),
				'iso2' => $iso,
			);
		}
		$userClubId = 0;
		$userClub = array();
		$userYouthLeague = array();
		$nextYouthMatch = null;
		$lastYouthMatch = null;
		$user = $this->_websoccer->getUser();
		if ($user !== null) {
			$userClubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		}
		if ($userClubId > 0) {
			$clubResult = $this->_db->querySelect('id,name,bild', 'verein', 'id = %d AND status = \'1\'', $userClubId, 1);
			$userClub = $clubResult->fetch_array();
			$clubResult->free();
			foreach ($youthLeagues as $leagueRow) {
				foreach (($leagueRow['my_clubs'] ?? array()) as $memberClub) {
					if ((int) ($memberClub['id'] ?? 0) === $userClubId) {
						$userYouthLeague = $leagueRow;
						break 2;
					}
				}
			}
			if (class_exists('YouthMatchesDataService')) {
				$nextYouthMatch = YouthMatchesDataService::getNextYouthMatchForTeam($this->_websoccer, $this->_db, $userClubId);
				$lastYouthMatch = YouthMatchesDataService::getLastCompletedYouthMatchForTeam($this->_websoccer, $this->_db, $userClubId);
			}
		}
		return array(
			'youthLeagues' => $youthLeagues,
			'youthLeaguesSummary' => $youthLeaguesSummary,
			'youthLeaguesTop' => $youthLeaguesTop,
			'youthLeaguesCountries' => $landsMeta,
			'youthLeaguesUserContext' => array(
				'club' => $userClub ?: array(),
				'league' => $userYouthLeague,
				'next_match' => $nextYouthMatch,
				'last_match' => $lastYouthMatch,
			),
		);
	}
}
