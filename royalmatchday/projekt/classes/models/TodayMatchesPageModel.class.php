<?php

/**
 * Vollliste aller Spiele am heutigen Kalendertag (Liga / Pokal / CL / EL / Freundschaft / National).
 *
 * @author Erweiterung CFM
 */
class TodayMatchesPageModel implements IModel {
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
		$type = strtolower(trim((string) $this->_websoccer->getRequestParameter('type')));
		$allowed = array('league', 'cup', 'cl', 'el', 'friendly', 'national');
		if (!in_array($type, $allowed, true)) {
			$type = 'league';
		}

		$ligaRaw = $this->_websoccer->getRequestParameter('liga');
		$leagueFilterId = 0;
		$leagueFilterYouthOnly = false;
		if ($ligaRaw === 'youth' || $ligaRaw === 'jugend') {
			$leagueFilterYouthOnly = true;
		} elseif ($ligaRaw !== null && $ligaRaw !== '' && ctype_digit((string) $ligaRaw)) {
			$leagueFilterId = (int) $ligaRaw;
		}

		$youthLeagueFilterId = 0;
		if ($leagueFilterYouthOnly) {
			$ylRaw = $this->_websoccer->getRequestParameter('youth_liga');
			if ($ylRaw !== null && $ylRaw !== '' && ctype_digit((string) $ylRaw)) {
				$youthLeagueFilterId = (int) $ylRaw;
			}
		}

		$cupFilterId = 0;
		$cupRaw = $this->_websoccer->getRequestParameter('cup');
		if ($cupRaw !== null && $cupRaw !== '' && ctype_digit((string) $cupRaw)) {
			$cupFilterId = (int) $cupRaw;
		}

		if (class_exists('ReserveTeamsDataService')) {
			ReserveTeamsDataService::ensureSchema($this->_db);
		}
		if (class_exists('YouthLeagueDataService')) {
			YouthLeagueDataService::ensureSchema($this->_db);
		}
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($this->_db);
		}
		if (!class_exists('MatchesDataService', false)) {
			$matchesDataServiceFile = dirname(__FILE__) . '/../services/MatchesDataService.class.php';
			if (is_file($matchesDataServiceFile)) {
				require_once $matchesDataServiceFile;
			}
		}

		$now = (int) $this->_websoccer->getNowAsTimestamp();
		$dayStart = (int) strtotime(date('Y-m-d 00:00:00', $now));
		$dayEnd = (int) strtotime(date('Y-m-d 23:59:59', $now));
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');

		$matches = array();
		$seniorOptionalColumns = '';
		if (class_exists('MatchesDataService')) {
			$optionalColumns = array(
				'decision_type' => 'decision_type',
				'home_penalty_goals' => 'home_penalty_goals',
				'gast_penalty_goals' => 'guest_penalty_goals',
				'home_goals_after_90' => 'home_goals_after_90',
				'gast_goals_after_90' => 'guest_goals_after_90',
				'home_goals_after_120' => 'home_goals_after_120',
				'gast_goals_after_120' => 'guest_goals_after_120',
			);
			foreach ($optionalColumns as $column => $alias) {
				if (MatchesDataService::spielTableHasColumn($this->_db, $column)) {
					$seniorOptionalColumns .= ', M.' . $column . ' AS ' . $alias;
				}
			}
		}

		$sql = 'SELECT M.id, M.datum, M.spieltyp, IFNULL(M.pokalname, \'\') AS pokalname, IFNULL(M.pokalrunde, \'\') AS pokalrunde,'
			. ' M.home_tore, M.gast_tore, M.berechnet, M.minutes' . $seniorOptionalColumns . ','
			. ' IFNULL(NULLIF(M.liga_id, 0), IFNULL(H.liga_id, 0)) AS effective_liga_id,'
			. ' IFNULL(H.is_reserve, 0) AS home_is_reserve, IFNULL(G.is_reserve, 0) AS guest_is_reserve,'
			. ' H.id AS home_id, H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture, IFNULL(H.nationalteam, 0) AS home_national,'
			. ' G.id AS guest_id, G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture, IFNULL(G.nationalteam, 0) AS guest_national,'
			. ' IFNULL(L.name, \'\') AS league_name, IFNULL(L.logo, \'\') AS league_logo,'
			. ' IFNULL(C.logo, \'\') AS cup_logo, IFNULL(C.id, 0) AS cup_table_id'
			. ' FROM spiel AS M'
			. ' INNER JOIN verein AS H ON H.id = M.home_verein'
			. ' INNER JOIN verein AS G ON G.id = M.gast_verein'
			. ' LEFT JOIN liga AS L ON L.id = IFNULL(NULLIF(M.liga_id, 0), H.liga_id)'
			. ' LEFT JOIN cup AS C ON C.name = M.pokalname'
			. ' WHERE M.datum >= ' . $dayStart . ' AND M.datum <= ' . $dayEnd;
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($this->_websoccer)) {
			$sql .= ' AND '.LeagueVisibilityService::publicFixtureWhere($this->_db);
		}
		$sql .= ' ORDER BY M.datum ASC, M.id ASC';

		$res = $this->_db->executeQuery($sql);
		while ($row = $res->fetch_array()) {
			$bucket = $this->_bucketForRow($row, $clName, $elName);
			if ($bucket === '' || $bucket !== $type) {
				continue;
			}
			if ($type === 'league') {
				if ($leagueFilterYouthOnly) {
					continue;
				}
				if ($leagueFilterId > 0 && $bucket === 'league') {
					$lid = (int) ($row['effective_liga_id'] ?? 0);
					if ($lid !== $leagueFilterId) {
						continue;
					}
				}
			}
			if ($type === 'cup' && $cupFilterId > 0) {
				$cid = (int) ($row['cup_table_id'] ?? 0);
				if ($cid !== $cupFilterId) {
					continue;
				}
			}
			$matches[] = $this->_mapSeniorRow($row, $now);
		}
		$res->free();

		if (getConfig('youth_enabled')) {
			$youthSql = 'SELECT M.id, M.matchdate, IFNULL(M.youth_league_match, 0) AS youth_league_match,'
				. ' IFNULL(M.youth_league_id, 0) AS youth_league_id, IFNULL(YL.name, \'\') AS youth_league_name,'
				. ' M.home_goals, M.guest_goals, M.simulated,'
				. ' H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture,'
				. ' G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture'
				. ' FROM youthmatch AS M'
				. ' INNER JOIN verein AS H ON H.id = M.home_team_id'
				. ' INNER JOIN verein AS G ON G.id = M.guest_team_id'
				. ' LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id'
				. ' WHERE M.matchdate >= ' . $dayStart . ' AND M.matchdate <= ' . $dayEnd
				. ' ORDER BY M.matchdate ASC, M.id ASC';
			$yRes = $this->_db->executeQuery($youthSql);
			while ($yRow = $yRes->fetch_array()) {
				$youthBucket = ((int) ($yRow['youth_league_match'] ?? 0) === 1) ? 'league' : 'friendly';
				if ($youthBucket !== $type) {
					continue;
				}
				if ($type === 'league') {
					if ($leagueFilterId > 0 && !$leagueFilterYouthOnly) {
						continue;
					}
					if ($leagueFilterYouthOnly && $youthLeagueFilterId > 0) {
						$ylid = (int) ($yRow['youth_league_id'] ?? 0);
						if ($ylid !== $youthLeagueFilterId) {
							continue;
						}
					}
				}
				$matches[] = $this->_mapYouthRow($yRow, $now);
			}
			$yRes->free();
		}

		usort($matches, function ($a, $b) {
			$ta = (int) ($a['sort_ts'] ?? 0);
			$tb = (int) ($b['sort_ts'] ?? 0);
			if ($ta !== $tb) {
				return $ta <=> $tb;
			}
			$ca = (string) ($a['competition_sort'] ?? '');
			$cb = (string) ($b['competition_sort'] ?? '');
			if ($ca !== $cb) {
				return strcmp($ca, $cb);
			}
			return ((int) ($a['match_id'] ?? 0)) <=> ((int) ($b['match_id'] ?? 0));
		});

		$hasLive = FALSE;
		foreach ($matches as $m) {
			if (($m['state'] ?? '') === MatchStatus::LIVE) {
				$hasLive = TRUE;
				break;
			}
		}
		$summary = $this->_buildDaySummary($matches);
		$groups = $this->_buildCompetitionGroups($matches, $type, $leagueFilterId, $leagueFilterYouthOnly, $cupFilterId);

		$titleKeys = array(
			'league' => 'today_matches_page_title_league',
			'cup' => 'today_matches_page_title_cup',
			'cl' => 'today_matches_page_title_cl',
			'el' => 'today_matches_page_title_el',
			'friendly' => 'today_matches_page_title_friendly',
			'national' => 'today_matches_page_title_national',
		);

		$leagueFilterOptions = array();
		$youthLeagueFilterOptions = array();
		$ligaQueryString = '';
		if ($type === 'league') {
			$leagueFilterOptions = $this->_buildLeagueFilterOptions($dayStart, $dayEnd);
			if ($leagueFilterYouthOnly) {
				$ligaQueryString = 'liga=youth';
				if ($youthLeagueFilterId > 0) {
					$ligaQueryString .= '&youth_liga=' . $youthLeagueFilterId;
				}
				$youthLeagueFilterOptions = $this->_buildYouthLeagueFilterOptions($dayStart, $dayEnd);
			} elseif ($leagueFilterId > 0) {
				$ligaQueryString = 'liga=' . $leagueFilterId;
			}
		}

		$cupFilterOptions = array();
		$cupQueryString = '';
		if ($type === 'cup') {
			$cupFilterOptions = $this->_buildCupFilterOptions($dayStart, $dayEnd, $clName, $elName);
			if ($cupFilterId > 0) {
				$cupQueryString = 'cup=' . $cupFilterId;
			}
		}

		return array(
			'today_matches_filter' => $type,
			'today_matches_title_key' => $titleKeys[$type],
			'today_matches_date_label' => date('d.m.Y', $now),
			'today_matches_rows' => $matches,
			'today_matches_summary' => $summary,
			'today_matches_groups' => $groups,
			'today_matches_has_live' => $hasLive,
			'today_matches_refresh_ms' => (int) max(15000, min(120000, (int) getConfig('today_matches_refresh_ms', 60000))),
			'today_matches_league_filter_options' => $leagueFilterOptions,
			'today_matches_league_filter_selected' => $leagueFilterYouthOnly ? 'youth' : ($leagueFilterId > 0 ? (string) $leagueFilterId : ''),
			'today_matches_liga_query' => $ligaQueryString,
			'today_matches_youth_league_filter_options' => $youthLeagueFilterOptions,
			'today_matches_youth_league_filter_selected' => $leagueFilterYouthOnly ? (string) $youthLeagueFilterId : '',
			'today_matches_cup_filter_options' => $cupFilterOptions,
			'today_matches_cup_filter_selected' => $cupFilterId > 0 ? (string) $cupFilterId : '',
			'today_matches_cup_query' => $cupQueryString,
		);
	}

	private function _buildDaySummary(array $matches) {
		$summary = array(
			'total' => count($matches),
			'finished' => 0,
			'live' => 0,
			'scheduled' => 0,
		);
		foreach ($matches as $match) {
			$state = (string) ($match['state'] ?? '');
			if ($state === MatchStatus::FINISHED) {
				$summary['finished']++;
			} elseif ($state === MatchStatus::LIVE) {
				$summary['live']++;
			} else {
				$summary['scheduled']++;
			}
		}
		return $summary;
	}

	private function _buildCompetitionGroups(array $matches, $type, $leagueFilterId, $leagueFilterYouthOnly, $cupFilterId) {
		$groups = array();
		foreach ($matches as $match) {
			$key = trim((string) ($match['competition_sort'] ?? $match['competition_label'] ?? ''));
			if ($key === '') {
				$key = $this->_i18n->getMessage('home_live_matches_comp_unknown');
			}
			if (!isset($groups[$key])) {
				$groups[$key] = array(
					'label' => $key,
					'logo' => (string) ($match['league_logo'] ?? ''),
					'cup_logo' => (string) ($match['cup_logo'] ?? ''),
					'matches' => array(),
				);
			}
			if ($groups[$key]['logo'] === '' && (string) ($match['league_logo'] ?? '') !== '') {
				$groups[$key]['logo'] = (string) $match['league_logo'];
			}
			if ($groups[$key]['cup_logo'] === '' && (string) ($match['cup_logo'] ?? '') !== '') {
				$groups[$key]['cup_logo'] = (string) $match['cup_logo'];
			}
			$groups[$key]['matches'][] = $match;
		}
		$out = array_values($groups);
		usort($out, function ($a, $b) {
			$firstA = $a['matches'][0]['sort_ts'] ?? 0;
			$firstB = $b['matches'][0]['sort_ts'] ?? 0;
			if ((int) $firstA !== (int) $firstB) {
				return ((int) $firstA) <=> ((int) $firstB);
			}
			return strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
		});
		return $out;
	}

	/**
	 * Distinkte Ligen des Tages (Profiliga) + optional Jugend.
	 *
	 * @return array<int,array{id:string,label:string}>
	 */
	private function _buildLeagueFilterOptions($dayStart, $dayEnd) {
		$out = array();
		$out[] = array('id' => '', 'label' => $this->_i18n->getMessage('today_matches_filter_all'));

		$sql = 'SELECT DISTINCT IFNULL(NULLIF(M.liga_id, 0), IFNULL(H.liga_id, 0)) AS lid, IFNULL(L.name, \'\') AS lname'
			. ' FROM spiel AS M'
			. ' INNER JOIN verein AS H ON H.id = M.home_verein'
			. ' INNER JOIN verein AS G ON G.id = M.gast_verein'
			. ' LEFT JOIN liga AS L ON L.id = IFNULL(NULLIF(M.liga_id, 0), H.liga_id)'
			. ' WHERE M.datum >= ' . (int) $dayStart . ' AND M.datum <= ' . (int) $dayEnd
			. ' AND M.spieltyp = \'Ligaspiel\'';
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($this->_websoccer)) {
			$sql .= ' AND ' . LeagueVisibilityService::publicLeagueWhere('L');
		}
		$sql .= ' HAVING lid > 0'
			. ' ORDER BY lname ASC';
		$r = $this->_db->executeQuery($sql);
		while ($row = $r->fetch_array()) {
			$lid = (int) ($row['lid'] ?? 0);
			$ln = trim((string) ($row['lname'] ?? ''));
			if ($lid < 1) {
				continue;
			}
			if ($ln === '') {
				$ln = '#' . $lid;
			}
			$out[] = array('id' => (string) $lid, 'label' => $ln);
		}
		$r->free();

		if (getConfig('youth_enabled')) {
			$cRes = $this->_db->querySelect('COUNT(*) AS c', 'youthmatch',
				'youth_league_match = \'1\' AND matchdate >= %d AND matchdate <= %d',
				array((int) $dayStart, (int) $dayEnd), 1);
			$cRow = $cRes->fetch_array();
			$cRes->free();
			if ($cRow && (int) ($cRow['c'] ?? 0) > 0) {
				$out[] = array('id' => 'youth', 'label' => $this->_i18n->getMessage('today_matches_filter_youth'));
			}
		}

		return $out;
	}

	/**
	 * Jugendligen mit Spielen am Kalendertag (nur wenn Jugendliga-Filter aktiv).
	 *
	 * @return array<int,array{id:string,label:string}>
	 */
	private function _buildYouthLeagueFilterOptions($dayStart, $dayEnd) {
		$out = array();
		$out[] = array('id' => '', 'label' => $this->_i18n->getMessage('today_matches_filter_all'));

		if (!getConfig('youth_enabled')) {
			return $out;
		}

		$sql = 'SELECT DISTINCT IFNULL(M.youth_league_id, 0) AS ylid, IFNULL(YL.name, \'\') AS ylname'
			. ' FROM youthmatch AS M'
			. ' LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id'
			. ' WHERE M.matchdate >= ' . (int) $dayStart . ' AND M.matchdate <= ' . (int) $dayEnd
			. ' AND M.youth_league_match = \'1\''
			. ' HAVING ylid > 0'
			. ' ORDER BY ylname ASC';
		$r = $this->_db->executeQuery($sql);
		while ($row = $r->fetch_array()) {
			$ylid = (int) ($row['ylid'] ?? 0);
			$n = trim((string) ($row['ylname'] ?? ''));
			if ($ylid < 1) {
				continue;
			}
			if ($n === '') {
				$n = '#' . $ylid;
			}
			$out[] = array('id' => (string) $ylid, 'label' => $n);
		}
		$r->free();

		return $out;
	}

	/**
	 * Inlands-Pokalwettbewerbe am Kalendertag (ohne CL/EL).
	 *
	 * @return array<int,array{id:string,label:string}>
	 */
	private function _buildCupFilterOptions($dayStart, $dayEnd, $clName, $elName) {
		$out = array();
		$out[] = array('id' => '', 'label' => $this->_i18n->getMessage('today_matches_filter_all_cups'));

		$sql = 'SELECT DISTINCT IFNULL(C.id, 0) AS cid, TRIM(IFNULL(M.pokalname, \'\')) AS pname'
			. ' FROM spiel AS M'
			. ' LEFT JOIN cup AS C ON C.name = M.pokalname'
			. ' WHERE M.datum >= ' . (int) $dayStart . ' AND M.datum <= ' . (int) $dayEnd
			. ' AND M.spieltyp = \'Pokalspiel\''
			. ' HAVING LENGTH(pname) > 0';
		$r = $this->_db->executeQuery($sql);
		$seen = array();
		while ($row = $r->fetch_array()) {
			$pname = trim((string) ($row['pname'] ?? ''));
			if ($pname === '') {
				continue;
			}
			$synth = array(
				'spieltyp' => 'Pokalspiel',
				'pokalname' => $pname,
				'home_national' => 0,
				'guest_national' => 0,
			);
			if ($this->_bucketForRow($synth, $clName, $elName) !== 'cup') {
				continue;
			}
			$cid = (int) ($row['cid'] ?? 0);
			if ($cid < 1) {
				continue;
			}
			$key = 'id:' . $cid;
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = TRUE;
			$out[] = array('id' => (string) $cid, 'label' => $pname);
		}
		$r->free();

		usort($out, function ($a, $b) {
			if (($a['id'] ?? '') === '') {
				return -1;
			}
			if (($b['id'] ?? '') === '') {
				return 1;
			}
			return strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
		});

		return $out;
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function _bucketForRow(array $row, $clName, $elName) {
		$t = (string) ($row['spieltyp'] ?? '');
		$pokal = (string) ($row['pokalname'] ?? '');
		$homeNational = ((int) ($row['home_national'] ?? 0) === 1);
		$guestNational = ((int) ($row['guest_national'] ?? 0) === 1);

		if ($homeNational || $guestNational) {
			return 'national';
		}
		if ($t === 'Freundschaft') {
			return 'friendly';
		}
		if ($t === 'Ligaspiel') {
			return 'league';
		}
		if ($t === 'Pokalspiel') {
			$isCl = (strlen($clName) && stripos($pokal, $clName) !== false) || stripos($pokal, 'champions') !== false;
			$isEl = (strlen($elName) && stripos($pokal, $elName) !== false) || stripos($pokal, 'europa') !== false;
			if ($isCl) {
				return 'cl';
			}
			if ($isEl) {
				return 'el';
			}
			return 'cup';
		}
		return '';
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function _mapSeniorRow(array $row, $now) {
		$kick = (int) ($row['datum'] ?? 0);
		$sim = ((string) ($row['berechnet'] ?? '') === '1');
		$min = max(0, (int) ($row['minutes'] ?? 0));
		$hg = (int) ($row['home_tore'] ?? 0);
		$gg = (int) ($row['gast_tore'] ?? 0);
		$decisionType = (string) ($row['decision_type'] ?? '');

		$state = MatchStatus::SCHEDULED;
		if ($sim) {
			$state = MatchStatus::FINISHED;
		} elseif ($min > 0 || ($kick <= $now && !$sim)) {
			$state = MatchStatus::LIVE;
		}

		$homeR = ((int) ($row['home_is_reserve'] ?? 0) === 1);
		$guestR = ((int) ($row['guest_is_reserve'] ?? 0) === 1);
		$tierKey = '';
		if ($homeR && $guestR) {
			$tierKey = 'home_club_matches_reserve';
		} elseif (!$homeR && !$guestR) {
			$tierKey = 'home_club_matches_pro';
		} else {
			$tierKey = 'home_today_match_squad_mixed';
		}

		$type = (string) ($row['spieltyp'] ?? '');
		$compLabel = '';
		if ($type === 'Ligaspiel') {
			$compLabel = trim((string) ($row['league_name'] ?? ''));
		} elseif ($type === 'Pokalspiel') {
			$compLabel = trim((string) ($row['pokalname'] ?? ''));
			$pr = trim((string) ($row['pokalrunde'] ?? ''));
			if (strlen($pr)) {
				$compLabel .= ' · ' . $pr;
			}
		} else {
			$compLabel = trim((string) ($row['pokalname'] ?? ''));
		}
		if ($compLabel === '') {
			$compLabel = $this->_i18n->getMessage('home_live_matches_comp_unknown');
		}

		return array(
			'is_youth' => FALSE,
			'liga_id' => (int) ($row['effective_liga_id'] ?? 0),
			'match_id' => (int) ($row['id'] ?? 0),
			'sort_ts' => $kick,
			'state' => $state,
			'kickoff_ts' => $kick,
			'time_label' => date('H:i', $kick),
			'minutes' => $min,
			'home_goals' => $hg,
			'guest_goals' => $gg,
			'decision_type' => $decisionType,
			'home_penalty_goals' => (int) ($row['home_penalty_goals'] ?? 0),
			'guest_penalty_goals' => (int) ($row['guest_penalty_goals'] ?? 0),
			'home_goals_after_90' => (int) ($row['home_goals_after_90'] ?? $hg),
			'guest_goals_after_90' => (int) ($row['guest_goals_after_90'] ?? $gg),
			'home_goals_after_120' => (int) ($row['home_goals_after_120'] ?? $hg),
			'guest_goals_after_120' => (int) ($row['guest_goals_after_120'] ?? $gg),
			'home_name' => (string) ($row['home_name'] ?? ''),
			'guest_name' => (string) ($row['guest_name'] ?? ''),
			'home_picture' => (string) ($row['home_picture'] ?? ''),
			'guest_picture' => (string) ($row['guest_picture'] ?? ''),
			'competition_label' => $compLabel,
			'competition_sort' => $compLabel,
			'squad_tier_key' => $tierKey,
			'league_logo' => (string) ($row['league_logo'] ?? ''),
			'cup_logo' => (string) ($row['cup_logo'] ?? ''),
			'spieltyp' => $type,
		);
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function _mapYouthRow(array $row, $now) {
		$kick = (int) ($row['matchdate'] ?? 0);
		$sim = ((string) ($row['simulated'] ?? '') === '1');
		$hg = (int) ($row['home_goals'] ?? 0);
		$gg = (int) ($row['guest_goals'] ?? 0);

		$state = MatchStatus::SCHEDULED;
		if ($sim) {
			$state = MatchStatus::FINISHED;
		} elseif ($kick <= $now && !$sim) {
			$state = MatchStatus::LIVE;
		}

		$hn = (string) ($row['home_name'] ?? '');
		$gn = (string) ($row['guest_name'] ?? '');
		if (class_exists('YouthPlayersDataService')) {
			$hn = YouthPlayersDataService::appendYouthTeamLabel($hn);
			$gn = YouthPlayersDataService::appendYouthTeamLabel($gn);
		}

		$ylName = trim((string) ($row['youth_league_name'] ?? ''));
		if ($ylName !== '') {
			$compLabel = $ylName;
		} else {
			$compLabel = $this->_i18n->getMessage('home_club_matches_youth');
		}
		$tierKey = ($ylName !== '') ? '' : 'home_club_matches_youth';

		return array(
			'is_youth' => TRUE,
			'liga_id' => (int) ($row['youth_league_id'] ?? 0),
			'match_id' => (int) ($row['id'] ?? 0),
			'sort_ts' => $kick,
			'state' => $state,
			'kickoff_ts' => $kick,
			'time_label' => date('H:i', $kick),
			'minutes' => 0,
			'home_goals' => $hg,
			'guest_goals' => $gg,
			'decision_type' => '',
			'home_penalty_goals' => 0,
			'guest_penalty_goals' => 0,
			'home_goals_after_90' => $hg,
			'guest_goals_after_90' => $gg,
			'home_goals_after_120' => $hg,
			'guest_goals_after_120' => $gg,
			'home_name' => $hn,
			'guest_name' => $gn,
			'home_picture' => (string) ($row['home_picture'] ?? ''),
			'guest_picture' => (string) ($row['guest_picture'] ?? ''),
			'competition_label' => $compLabel,
			'competition_sort' => $compLabel,
			'squad_tier_key' => $tierKey,
			'league_logo' => '',
			'cup_logo' => '',
			'spieltyp' => 'youth',
		);
	}
}
