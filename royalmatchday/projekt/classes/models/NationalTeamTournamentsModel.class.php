<?php

class NationalTeamTournamentsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig('nationalteams_enabled');
	}

	public function getTemplateParameters() {
		// Keep page robust on legacy hosts: avoid hard dependency loading here.
		$pageId = (string) $this->_websoccer->getRequestParameter('page');
		$isU19Page = ($pageId === 'nationalteam-tournaments-u19');
		$activeTab = trim((string) $this->_websoccer->getRequestParameter('tab'));
		if (!strlen($activeTab)) $activeTab = $isU19Page ? 'wc_u19' : 'wc';
		if (!$isU19Page && $activeTab === 'ranking') $activeTab = 'wc';
		if ($isU19Page && in_array($activeTab, array('ranking', 'wc', 'ec'), true)) {
			$activeTab = ($activeTab === 'ec') ? 'ec_u19' : 'wc_u19';
		}
		$activeCompetition = trim((string) $this->_websoccer->getRequestParameter('comp'));
		if (!in_array($activeCompetition, array('wc', 'ec', 'wc_u19', 'ec_u19'), true)) {
			$activeCompetition = $isU19Page ? 'wc_u19' : 'wc';
		}
		if ($isU19Page && in_array($activeCompetition, array('wc', 'ec'), true)) {
			$activeCompetition = ($activeCompetition === 'ec') ? 'ec_u19' : 'wc_u19';
		}
		$activeSubTab = trim((string) $this->_websoccer->getRequestParameter('subtab'));
		if (!strlen($activeSubTab)) $activeSubTab = 'table';
		$archiveSeasonId = (int) $this->_websoccer->getRequestParameter('archive_season');

		$seasonId = (int) $this->_websoccer->getRequestParameter('season');
		if ($seasonId < 1) {
			$r = $this->_db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
			$row = $r->fetch_array();
			$r->free();
			$seasonId = (int) (isset($row['id']) ? $row['id'] : 0);
		}
		if (class_exists('NationalTeamTournamentService')) {
			NationalTeamTournamentService::ensureSchema($this->_db);
		}
		$ranking = array();
		$cupName = ($activeCompetition === 'ec') ? 'Europameisterschaft'
			: (($activeCompetition === 'wc_u19') ? 'U19-Weltmeisterschaft'
			: (($activeCompetition === 'ec_u19') ? 'U19-Europameisterschaft' : 'Weltmeisterschaft'));
		$matches = array();
		$select = 'id,pokalname,pokalrunde,pokalgruppe,datum,home_verein,gast_verein,home_tore,gast_tore,berechnet';
		if (class_exists('MatchesDataService')) {
			foreach (array('winner_team_id', 'decision_type', 'home_penalty_goals', 'gast_penalty_goals') as $optionalColumn) {
				if (MatchesDataService::spielTableHasColumn($this->_db, $optionalColumn)) {
					$select .= ',' . $optionalColumn;
				}
			}
		}
		$res = $this->_db->querySelect(
			$select,
			'spiel',
			"saison_id = %d AND pokalname = '%s' ORDER BY datum ASC, id ASC",
			array((int) $seasonId, $cupName),
			5000
		);
		while ($m = $res->fetch_array()) $matches[] = $m;
		$res->free();

		$archiveRows = array();
		$archiveDetail = null;
		if (class_exists('NationalTeamTournamentService')) {
			$archiveRows = NationalTeamTournamentService::getArchiveRows($this->_db, $activeCompetition, 100);
			if ($archiveSeasonId > 0) {
				$archiveDetail = NationalTeamTournamentService::getArchiveRow($this->_db, $archiveSeasonId, $activeCompetition);
			}
		}

		// build group tables (only group stage matches)
		$groupTables = array();
		foreach ($matches as $m) {
			$rnd = (string) (isset($m['pokalrunde']) ? $m['pokalrunde'] : '');
			if (strpos($rnd, 'Gruppenphase Spieltag ') !== 0) continue;
			$group = (string) (isset($m['pokalgruppe']) ? $m['pokalgruppe'] : '');
			if (!strlen($group)) continue;
			$h = (int) (isset($m['home_verein']) ? $m['home_verein'] : 0);
			$g = (int) (isset($m['gast_verein']) ? $m['gast_verein'] : 0);
			if ($h < 1 || $g < 1) continue;
			if (!isset($groupTables[$group])) $groupTables[$group] = array();
			if (!isset($groupTables[$group][$h])) $groupTables[$group][$h] = array('team_id' => $h, 'pts' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0);
			if (!isset($groupTables[$group][$g])) $groupTables[$group][$g] = array('team_id' => $g, 'pts' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0);
			if ((string) (isset($m['berechnet']) ? $m['berechnet'] : '0') !== '1') continue;
			$ht = (int) (isset($m['home_tore']) ? $m['home_tore'] : 0);
			$gt = (int) (isset($m['gast_tore']) ? $m['gast_tore'] : 0);
			$groupTables[$group][$h]['played']++;
			$groupTables[$group][$g]['played']++;
			$groupTables[$group][$h]['gf'] += $ht; $groupTables[$group][$h]['ga'] += $gt;
			$groupTables[$group][$g]['gf'] += $gt; $groupTables[$group][$g]['ga'] += $ht;
			$groupTables[$group][$h]['gd'] += ($ht - $gt);
			$groupTables[$group][$g]['gd'] += ($gt - $ht);
			if ($ht > $gt) $groupTables[$group][$h]['pts'] += 3;
			elseif ($gt > $ht) $groupTables[$group][$g]['pts'] += 3;
			else { $groupTables[$group][$h]['pts'] += 1; $groupTables[$group][$g]['pts'] += 1; }
		}
		foreach ($groupTables as $g => $rows) {
			$rows = array_values($rows);
			usort($rows, function($a, $b) {
				if ((int) $a['pts'] !== (int) $b['pts']) return ((int) $b['pts'] - (int) $a['pts']);
				if ((int) $a['gd'] !== (int) $b['gd']) return ((int) $b['gd'] - (int) $a['gd']);
				if ((int) $a['gf'] !== (int) $b['gf']) return ((int) $b['gf'] - (int) $a['gf']);
				return ((int) $a['team_id'] - (int) $b['team_id']);
			});
			$groupTables[$g] = $rows;
		}
		if (class_exists('NationalTeamTournamentService')) {
			$groupTables = NationalTeamTournamentService::getTournamentGroupTables($this->_db, $seasonId, $cupName);
		}

		$teamMap = array();
		foreach ($matches as $m) {
			$teamMap[(int) (isset($m['home_verein']) ? $m['home_verein'] : 0)] = true;
			$teamMap[(int) (isset($m['gast_verein']) ? $m['gast_verein'] : 0)] = true;
		}
		foreach ($ranking as $r) {
			$teamMap[(int) (isset($r['team_id']) ? $r['team_id'] : 0)] = true;
		}
		foreach ($archiveRows as $a) {
			$teamMap[(int) (isset($a['winner_team_id']) ? $a['winner_team_id'] : 0)] = true;
			$teamMap[(int) (isset($a['finalist_team_id']) ? $a['finalist_team_id'] : 0)] = true;
			$teamMap[(int) (isset($a['third_place_team_id']) ? $a['third_place_team_id'] : 0)] = true;
		}
		if ($archiveDetail) {
			$teamMap[(int) (isset($archiveDetail['winner_team_id']) ? $archiveDetail['winner_team_id'] : 0)] = true;
			$teamMap[(int) (isset($archiveDetail['finalist_team_id']) ? $archiveDetail['finalist_team_id'] : 0)] = true;
			$teamMap[(int) (isset($archiveDetail['third_place_team_id']) ? $archiveDetail['third_place_team_id'] : 0)] = true;
		}
		$names = array();
		foreach (array_keys($teamMap) as $tid) {
			if ($tid < 1) continue;
			$x = $this->_db->querySelect('name', 'verein', 'id = %d', $tid, 1);
			$row = $x->fetch_array();
			$x->free();
			$names[$tid] = (string) (isset($row['name']) ? $row['name'] : ('#' . $tid));
		}

		$playerNameMap = array();
		$playerIds = array();
		foreach ($archiveRows as $a) {
			$pid = (int) (isset($a['top_scorer_player_id']) ? $a['top_scorer_player_id'] : 0); if ($pid > 0) $playerIds[$pid] = true;
			$pid = (int) (isset($a['top_assist_player_id']) ? $a['top_assist_player_id'] : 0); if ($pid > 0) $playerIds[$pid] = true;
			$pid = (int) (isset($a['best_player_id']) ? $a['best_player_id'] : 0); if ($pid > 0) $playerIds[$pid] = true;
		}
		if ($archiveDetail) {
			$pid = (int) (isset($archiveDetail['top_scorer_player_id']) ? $archiveDetail['top_scorer_player_id'] : 0); if ($pid > 0) $playerIds[$pid] = true;
			$pid = (int) (isset($archiveDetail['top_assist_player_id']) ? $archiveDetail['top_assist_player_id'] : 0); if ($pid > 0) $playerIds[$pid] = true;
			$pid = (int) (isset($archiveDetail['best_player_id']) ? $archiveDetail['best_player_id'] : 0); if ($pid > 0) $playerIds[$pid] = true;
		}
		foreach (array_keys($playerIds) as $pid) {
			$p = $this->_db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', (int) $pid, 1);
			$pr = $p->fetch_array();
			$p->free();
			$name = (string) (isset($pr['kunstname']) ? $pr['kunstname'] : '');
			if (!strlen($name)) $name = trim((string) (isset($pr['vorname']) ? $pr['vorname'] : '') . ' ' . (string) (isset($pr['nachname']) ? $pr['nachname'] : ''));
			$playerNameMap[$pid] = strlen($name) ? $name : ('#' . $pid);
		}
		return array(
			'seasonId' => $seasonId,
			'activeTab' => $activeTab,
			'isU19Page' => $isU19Page,
			'activeCompetition' => $activeCompetition,
			'activeSubTab' => $activeSubTab,
			'archiveSeasonId' => $archiveSeasonId,
			'rankingRows' => $ranking,
			'tournamentMatches' => $matches,
			'groupTables' => $groupTables,
			'competitionName' => $cupName,
			'teamNameMap' => $names,
			'archiveRows' => $archiveRows,
			'archiveDetail' => $archiveDetail,
			'playerNameMap' => $playerNameMap
		);
	}
}

?>
