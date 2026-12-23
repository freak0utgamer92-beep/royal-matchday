<?php

class ManagerOverviewModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$selectedCountry = trim((string) $this->_websoccer->getRequestParameter('country'));
		$selectedLeagueId = (int) $this->_websoccer->getRequestParameter('league_id');

		$countries = array();
		$cr = $this->_db->querySelect(
			'land AS name, COUNT(*) AS noOfLeagues',
			'liga',
			"land != '' GROUP BY land ORDER BY land ASC"
		);
		while ($row = $cr->fetch_array()) {
			$countries[] = $row;
		}
		$cr->free();

		$leagueWhere = "1=1";
		$leagueParams = array();
		if (strlen($selectedCountry)) {
			$leagueWhere .= " AND land = '%s'";
			$leagueParams[] = $selectedCountry;
		}
		$leagueWhere .= ' ORDER BY land ASC, name ASC';

		$leagues = array();
		$lr = $this->_db->querySelect('id, name, land', 'liga', $leagueWhere, $leagueParams);
		while ($league = $lr->fetch_array()) {
			$leagues[] = $league;
		}
		$lr->free();

		$where = 'V.status = 1 AND V.user_id > 0 AND COALESCE(V.is_reserve, 0) != 1';
		$params = array();
		if (strlen($selectedCountry)) {
			$where .= " AND L.land = '%s'";
			$params[] = $selectedCountry;
		}
		if ($selectedLeagueId > 0) {
			$where .= ' AND L.id = %d';
			$params[] = $selectedLeagueId;
		}
		$where .= ' ORDER BY L.land ASC, L.name ASC, V.name ASC';

		$managers = array();
		$mr = $this->_db->querySelect(
			'V.id AS club_id, V.name AS club_name, U.id AS manager_id, U.nick AS manager_nick, L.id AS league_id, L.name AS league_name, L.land AS country_name',
			'verein AS V INNER JOIN user AS U ON U.id = V.user_id LEFT JOIN liga AS L ON L.id = V.liga_id',
			$where,
			$params,
			5000
		);
		while ($row = $mr->fetch_array()) {
			$managers[] = $row;
		}
		$mr->free();

		return array(
			'countries' => $countries,
			'leagues' => $leagues,
			'selectedCountry' => $selectedCountry,
			'selectedLeagueId' => $selectedLeagueId,
			'managers' => $managers,
			'managersCount' => count($managers)
		);
	}
}

?>
