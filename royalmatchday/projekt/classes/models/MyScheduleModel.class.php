<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or (at your option) any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Saison-Spielplanzentrum: Filter, Kennzahlen, Matchcards (Profimannschaft).
 */
class MyScheduleModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	/** @var array<int,array<int,string>> */
	private $_formCache = array();
	/** @var array<int,int> */
	private $_youthStrengthCache = array();

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$filter = $this->_normalizeFilter($this->_websoccer->getRequestParameter('sf'));
		$smdRaw = (int) $this->_websoccer->getRequestParameter('smd');
		$scheduleMatchday = ($filter === 'all' || $filter === 'league') ? max(0, min(50, $smdRaw)) : 0;

		if ($clubId < 1) {
			return array(
				'matches' => array(),
				'paginator' => null,
				'schedule_hub' => null,
				'schedule_filter' => $filter,
				'schedule_matchday' => 0,
			);
		}

		if ($filter === 'youth') {
			return $this->_getYouthScheduleParameters($clubId);
		}

		$scheduleClubId = $this->_scheduleClubId($clubId, $filter);
		if ($scheduleClubId < 1) {
			return array(
				'matches' => array(),
				'paginator' => null,
				'schedule_hub' => $this->_hubEmptyState($clubId, $filter),
				'schedule_filter' => $filter,
				'schedule_matchday' => 0,
			);
		}

		$baseWhere = '(HOME.id = %d OR GUEST.id = %d) AND M.berechnet != \'1\'';
		$params = array($scheduleClubId, $scheduleClubId);
		$filterSql = $this->_filterSql($filter);
		$whereForCount = $baseWhere . $filterSql;
		$this->_appendFocusMatchday($filter, $scheduleMatchday, $whereForCount, $params);

		$result = $this->_db->querySelect('COUNT(*) AS hits', MatchesDataService::getMatchListFromClauseWithSpielCupJoin($this->_db), $whereForCount, $params);
		$row = $result->fetch_array();
		$result->free();
		$count = $row ? (int) $row['hits'] : 0;

		$matches = array();
		$paginator = null;
		if ($count > 0) {
			// Der Spielplan bleibt bewusst kompakt: unabhängig von der globalen
			// Listeneinstellung werden höchstens zehn Begegnungen je Seite gezeigt.
			$eps = 10;
			$paginator = new Paginator($count, $eps, $this->_websoccer);
			if ($filter !== 'all') {
				$paginator->addParameter('sf', $filter);
			}
			if ($scheduleMatchday > 0) {
				$paginator->addParameter('smd', (string) $scheduleMatchday);
			}
			$whereList = $whereForCount . ' ORDER BY M.datum ASC, M.id ASC';
			$matches = $this->_fetchScheduleRows($whereList, $params, $paginator->getFirstIndex() . ',' . $eps);
		}

		$hub = $this->_buildHub($scheduleClubId, $filter, $matches);

		return array(
			'matches' => $matches,
			'paginator' => $paginator,
			'schedule_hub' => $hub,
			'schedule_filter' => $filter,
			'schedule_matchday' => $scheduleMatchday,
		);
	}

	/**
	 * Liefert bei „Reserve“ die echte verknüpfte zweite Mannschaft.
	 */
	private function _scheduleClubId($clubId, $filter) {
		$clubId = (int) $clubId;
		if ($filter !== 'reserve') {
			return $clubId;
		}
		$res = $this->_db->querySelect('id', 'verein', 'is_reserve = 1 AND parent_club_id = %d AND status = 1', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? (int) $row['id'] : 0;
	}

	/**
	 * U19-Spiele aus youthmatch auf dasselbe Kartenformat wie Profi/Reserve abbilden.
	 */
	private function _getYouthScheduleParameters($clubId) {
		$clubId = (int) $clubId;
		$where = '(M.home_team_id = %d OR M.guest_team_id = %d) AND M.simulated != \'1\'';
		$params = array($clubId, $clubId);
		$countRes = $this->_db->querySelect('COUNT(*) AS hits', 'youthmatch AS M', $where, $params, 1);
		$countRow = $countRes->fetch_array();
		$countRes->free();
		$count = $countRow ? (int) $countRow['hits'] : 0;
		$matches = array();
		$paginator = null;
		if ($count > 0) {
			$eps = 10;
			$paginator = new Paginator($count, $eps, $this->_websoccer);
			$paginator->addParameter('sf', 'youth');
			$columns = array(
				'M.id' => 'id', 'M.matchdate' => 'date', 'M.simulated' => 'simulated',
				'M.youth_spieltag' => 'matchday', 'M.youth_league_match' => 'is_league_match',
				'M.youth_saison_id' => 'youth_saison_id', 'M.youth_league_id' => 'youth_league_id',
				'YL.name' => 'youth_league_name',
				'HOME.id' => 'home_id', 'HOME.name' => 'home_team', 'HOME.bild' => 'home_team_picture',
				'GUEST.id' => 'guest_id', 'GUEST.name' => 'guest_team', 'GUEST.bild' => 'guest_team_picture'
			);
			$from = 'youthmatch AS M INNER JOIN verein AS HOME ON HOME.id = M.home_team_id'
				. ' INNER JOIN verein AS GUEST ON GUEST.id = M.guest_team_id'
				. ' LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id';
			$res = $this->_db->querySelect($columns, $from, $where . ' ORDER BY M.matchdate ASC, M.id ASC', $params, $paginator->getFirstIndex() . ',' . $eps);
			while ($row = $res->fetch_array()) {
				$matches[] = $this->_enrichYouthScheduleRow($row, $clubId);
			}
			$res->free();
		}
		$hub = $this->_buildYouthHub($clubId, $matches);
		return array(
			'matches' => $matches,
			'paginator' => $paginator,
			'schedule_hub' => $hub,
			'schedule_filter' => 'youth',
			'schedule_matchday' => 0,
		);
	}

	private function _enrichYouthScheduleRow(array $m, $clubId) {
		$ts = (int) ($m['date'] ?? 0);
		$isHome = ((int) ($m['home_id'] ?? 0) === (int) $clubId);
		$m['date_full'] = date('d.m.Y', $ts);
		$m['time_short'] = date('H:i', $ts);
		$m['weekday_short'] = $this->_weekdayShort($ts);
		$m['is_today'] = (date('Y-m-d', $ts) === date('Y-m-d', getNowAsTimestamp()));
		$m['user_is_home'] = $isHome;
		$m['home_team'] = trim((string) $m['home_team']) . ' U19';
		$m['guest_team'] = trim((string) $m['guest_team']) . ' U19';
		$m['user_strength'] = $this->_youthTeamStrength((int) $clubId);
		$m['oppo_strength'] = $this->_youthTeamStrength($isHome ? (int) $m['guest_id'] : (int) $m['home_id']);
		$m['user_table_rank'] = 0;
		$m['opponent_table_rank'] = 0;
		$m['user_form_dots'] = array();
		$m['opponent_form_dots'] = array();
		$m['schedule_competition_class'] = !empty($m['is_league_match']) ? 'sched-comp-league' : 'sched-comp-friendly';
		$m['schedule_competition_label'] = !empty($m['is_league_match'])
			? (trim((string) ($m['youth_league_name'] ?? '')) ?: 'U19-Liga') : 'U19-Freundschaftsspiel';
		$m['schedule_md_label'] = (int) ($m['matchday'] ?? 0) > 0 ? ((int) $m['matchday'] . '. Spieltag') : '';
		$m['importance_tags'] = array();
		$m['formation_url'] = $this->_websoccer->getInternalUrl('youth-formation', 'matchid=' . (int) $m['id']);
		$m['match_details_url'] = $this->_websoccer->getInternalUrl('youth-match', 'id=' . (int) $m['id']);
		$m['training_url'] = $this->_websoccer->getInternalUrl('youth-team');
		$m['stadium_name'] = '';
		$m['crowd_label'] = '';
		$m['load_pct'] = $this->_youthMatchLoadPercent($clubId, $ts);
		$m['load_warning'] = ($m['load_pct'] >= 78);
		return $m;
	}

	private function _youthTeamStrength($clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return 0;
		}
		if (isset($this->_youthStrengthCache[$clubId])) {
			return $this->_youthStrengthCache[$clubId];
		}
		$sql = 'SELECT AVG(x.strength) AS s FROM (SELECT strength FROM youthplayer WHERE team_id = '
			. $clubId . ' ORDER BY strength DESC LIMIT 11) x';
		$res = @$this->_db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) {
			$res->free();
		}
		$this->_youthStrengthCache[$clubId] = $row ? (int) round((float) $row['s']) : 0;
		return $this->_youthStrengthCache[$clubId];
	}

	private function _youthMatchLoadPercent($clubId, $ts) {
		$from = (int) $ts - 4 * 86400;
		$to = (int) $ts + 2 * 86400;
		$res = $this->_db->querySelect('COUNT(*) AS c', 'youthmatch',
			"simulated != '1' AND (home_team_id = %d OR guest_team_id = %d) AND matchdate >= %d AND matchdate <= %d",
			array((int) $clubId, (int) $clubId, $from, $to), 1);
		$row = $res->fetch_array();
		$res->free();
		return min(100, (int) round(34 + ($row ? (int) $row['c'] : 0) * 18));
	}

	private function _buildYouthHub($clubId, array $matches) {
		$summary = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $clubId);
		$next7 = 0;
		$now = getNowAsTimestamp();
		$until = $now + 7 * 86400;
		$strip = array();
		foreach ($matches as $m) {
			$ts = (int) ($m['date'] ?? 0);
			if ($ts > $now && $ts <= $until) {
				$next7++;
			}
			if (count($strip) < 9) {
				$strip[] = array(
					'matchday_label' => (int) ($m['matchday'] ?? 0) > 0 ? ('SP ' . (int) $m['matchday']) : 'U19',
					'opponent_picture' => !empty($m['user_is_home']) ? $m['guest_team_picture'] : $m['home_team_picture'],
					'played' => '0', 'is_today' => !empty($m['is_today']) ? '1' : '0', 'outcome' => '', 'date' => $ts,
				);
			}
		}
		return array(
			'club_name' => (string) ($summary['team_name'] ?? '') . ' U19',
			'season_label' => '', 'league_label' => 'U19', 'table_rank' => 0,
			'form_dots' => array(), 'matches_next7' => $next7,
			'load_level' => $next7 >= 3 ? 'high' : ($next7 === 2 ? 'med' : 'low'),
			'load_label_key' => $next7 >= 3 ? 'myschedule_hub_load_high' : ($next7 === 2 ? 'myschedule_hub_load_med' : 'myschedule_hub_load_low'),
			'team_freshness_pct' => 100, 'active_competitions' => count($matches) ? 1 : 0,
			'next_match' => count($matches) ? $matches[0] : null, 'strip' => $strip,
			'reserved_slots' => array(), 'warnings' => array(), 'youth_only' => false,
			'filter' => 'youth', 'league_jump_matchdays' => array(),
		);
	}

	/**
	 * Liga-Spieltag fokussieren (nur Übersicht/Liga): andere Wettbewerbe bei „alle“ unverändert.
	 *
	 * @param string $filter
	 * @param int $md
	 * @param string $whereForCount
	 * @param array<int,int> $params
	 */
	private function _appendFocusMatchday($filter, $md, &$whereForCount, array &$params) {
		$md = (int) $md;
		if ($md < 1) {
			return;
		}
		if ($filter === 'league') {
			$whereForCount .= ' AND M.spieltag = %d ';
			$params[] = $md;
			return;
		}
		if ($filter === 'all') {
			$whereForCount .= ' AND (M.spieltyp != \'Ligaspiel\' OR M.spieltag = %d) ';
			$params[] = $md;
		}
	}

	/**
	 * Anstehende Liga-Spieltage für Sprungliste (distinct).
	 *
	 * @return array<int,int>
	 */
	private function _leagueJumpMatchdays($clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		$from = MatchesDataService::getMatchListFromClause();
		$where = '(HOME.id = %d OR GUEST.id = %d) AND M.berechnet != \'1\' AND M.spieltyp = \'Ligaspiel\' ORDER BY M.spieltag ASC';
		$res = $this->_db->querySelect('DISTINCT M.spieltag AS md', $from, $where, array($clubId, $clubId));
		$out = array();
		while ($row = $res->fetch_array()) {
			$d = (int) ($row['md'] ?? 0);
			if ($d > 0) {
				$out[] = $d;
			}
		}
		$res->free();
		$out = array_values(array_unique($out));
		if (!count($out)) {
			for ($i = 1; $i <= 34; $i++) {
				$out[] = $i;
			}
		}
		return $out;
	}

	private function _normalizeFilter($raw) {
		$allowed = array('all', 'league', 'cup', 'international', 'friendly', 'reserve', 'youth');
		$f = strtolower(trim((string) $raw));
		return in_array($f, $allowed, true) ? $f : 'all';
	}

	private function _filterSql($filter) {
		switch ($filter) {
			case 'league':
				return " AND M.spieltyp = 'Ligaspiel' ";
			case 'cup':
				return " AND M.spieltyp = 'Pokalspiel' AND NOT (" . $this->_internationalCupPredicate('M') . ") ";
			case 'international':
				return " AND M.spieltyp = 'Pokalspiel' AND (" . $this->_internationalCupPredicate('M') . ") ";
			case 'friendly':
				return " AND M.spieltyp = 'Freundschaft' ";
			case 'reserve':
				return " AND (HOME.is_reserve = '1' OR GUEST.is_reserve = '1') ";
			default:
				return '';
		}
	}

	private function _internationalCupPredicate($alias) {
		// LIKE nutzt % — DbConnection::buildWherePart arbeitet mit vsprintf: %% = ein SQL-%.
		if (MatchesDataService::spielMatchListHasSelectableColumn($this->_db, 'cup_id')) {
			$c = 'COALESCE(WSDCUP.name,\'\')';
			return '('
				. "LOWER($c) LIKE '%%champions%%'"
				. " OR LOWER($c) LIKE '%%europa%%'"
				. " OR LOWER($c) LIKE '%%conference%%'"
				. " OR LOWER($c) LIKE '%%konferenz%%'"
				. " OR LOWER($c) LIKE '%%international%%'"
				. " OR LOWER($c) LIKE '%%world cup%%'"
				. " OR LOWER($c) LIKE '%%wm %%'"
				. ')';
		}
		if (MatchesDataService::spielMatchListHasSelectableColumn($this->_db, 'pokalname')) {
			// SQL-Alias case-sensitiv (Linux): nicht strtolower — „M“ aus FROM spiel AS M beibehalten.
			$p = trim((string) $alias);
			if ($p === '') {
				$p = 'M';
			}
			$c = $p . '.pokalname';
			return '('
				. "LOWER(COALESCE($c,'')) LIKE '%%champions%%'"
				. " OR LOWER(COALESCE($c,'')) LIKE '%%europa%%'"
				. " OR LOWER(COALESCE($c,'')) LIKE '%%conference%%'"
				. " OR LOWER(COALESCE($c,'')) LIKE '%%konferenz%%'"
				. " OR LOWER(COALESCE($c,'')) LIKE '%%international%%'"
				. " OR LOWER(COALESCE($c,'')) LIKE '%%world cup%%'"
				. " OR LOWER(COALESCE($c,'')) LIKE '%%wm %%'"
				. ')';
		}
		return '0';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function _fetchScheduleRows($whereCondition, array $parameters, $limit) {
		$from = MatchesDataService::getMatchListFromClauseWithSpielCupJoin($this->_db);
		$from .= ' LEFT JOIN saison AS SEASON ON SEASON.id = M.saison_id';
		$from .= ' LEFT JOIN liga AS LEAGUE ON LEAGUE.id = M.liga_id';
		$from .= ' LEFT JOIN stadion AS ST ON ST.id = M.stadion_id';
		$from .= ' LEFT JOIN verein AS OH ON OH.id = CASE WHEN M.home_verein = ' . (int) $parameters[0] . ' THEN M.gast_verein ELSE M.home_verein END';

		$columns = array();
		MatchesDataService::appendSpielCupSelectColumns($this->_db, $columns);
		$columns['M.id'] = 'id';
		$columns['M.spieltyp'] = 'type';
		$columns['M.home_noformation'] = 'home_noformation';
		$columns['M.guest_noformation'] = 'guest_noformation';
		$columns['HOME.name'] = 'home_team';
		$columns['HOME.bild'] = 'home_team_picture';
		$columns['HOME.id'] = 'home_id';
		$columns['HOME.strength'] = 'home_strength';
		$columns['HOMEUSER.id'] = 'home_user_id';
		$columns['HOMEUSER.nick'] = 'home_user_nick';
		$columns['HOMEUSER.email'] = 'home_user_email';
		$columns['HOMEUSER.picture'] = 'home_user_picture';
		$columns['GUEST.name'] = 'guest_team';
		$columns['GUEST.bild'] = 'guest_team_picture';
		$columns['GUEST.id'] = 'guest_id';
		$columns['GUEST.strength'] = 'guest_strength';
		$columns['GUESTUSER.id'] = 'guest_user_id';
		$columns['GUESTUSER.nick'] = 'guest_user_nick';
		$columns['GUESTUSER.email'] = 'guest_user_email';
		$columns['GUESTUSER.picture'] = 'guest_user_picture';
		$columns['M.home_tore'] = 'home_goals';
		$columns['M.gast_tore'] = 'guest_goals';
		$columns['M.berechnet'] = 'simulated';
		$columns['M.minutes'] = 'minutes';
		$columns['M.datum'] = 'date';
		$columns['M.spieltag'] = 'matchday';
		$columns['M.liga_id'] = 'match_liga_id';
		$columns['M.saison_id'] = 'match_saison_id';
		$columns['SEASON.name'] = 'season_name';
		$columns['LEAGUE.name'] = 'league_name';
		$columns['ST.name'] = 'stadium_name';
		$columns['(COALESCE(ST.p_steh,0)+COALESCE(ST.p_sitz,0)+COALESCE(ST.p_haupt_steh,0)+COALESCE(ST.p_haupt_sitz,0)+COALESCE(ST.p_vip,0))'] = 'stadium_capacity';
		$columns['OH.strength'] = 'opponent_strength';

		$out = array();
		$res = $this->_db->querySelect($columns, $from, $whereCondition, $parameters, $limit);
		while ($m = $res->fetch_array()) {
			$m['home_user_picture'] = UsersDataService::getUserProfilePicture($this->_websoccer, $m['home_user_picture'], $m['home_user_email']);
			$m['guest_user_picture'] = UsersDataService::getUserProfilePicture($this->_websoccer, $m['guest_user_picture'], $m['guest_user_email']);
			$out[] = $m;
		}
		$res->free();

		$clubId = (int) $parameters[0];
		foreach ($out as $k => $m) {
			$out[$k] = $this->_enrichMatchRow($m, $clubId);
		}
		return $out;
	}

	private function _enrichMatchRow(array $m, $clubId) {
		$clubId = (int) $clubId;
		$ts = (int) $m['date'];
		$m['date_short'] = date('d.m.', $ts);
		$m['date_full'] = date('d.m.Y', $ts);
		$m['time_short'] = date('H:i', $ts);
		$m['weekday_short'] = $this->_weekdayShort($ts);
		$m['is_today'] = (date('Y-m-d', $ts) === date('Y-m-d', getNowAsTimestamp()));

		$isHome = ((int) $m['home_id'] === $clubId);
		$m['user_is_home'] = $isHome;
		$oppoId = $isHome ? (int) $m['guest_id'] : (int) $m['home_id'];
		$m['opponent_id'] = $oppoId;
		$m['opponent_name'] = $isHome ? $m['guest_team'] : $m['home_team'];
		$m['opponent_picture'] = $isHome ? $m['guest_team_picture'] : $m['home_team_picture'];
		$m['user_strength'] = $isHome ? (int) $m['home_strength'] : (int) $m['guest_strength'];
		$m['oppo_strength'] = (int) ($m['opponent_strength'] ?? 0);

		$m['schedule_competition_class'] = $this->_competitionCssClass($m);
		$m['schedule_competition_label'] = $this->_competitionLabel($m);
		$m['schedule_md_label'] = $this->_matchdayLabel($m);

		$rankUser = 0;
		$rankOppo = 0;
		if ($m['type'] === 'Ligaspiel' && (int) $m['match_liga_id'] > 0) {
			$rankUser = TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, $clubId);
			if ($oppoId > 0) {
				$or = TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, $oppoId);
				$vr = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $oppoId, 1);
				$vrw = $vr->fetch_array();
				$vr->free();
				if ($vrw && (int) $vrw['liga_id'] === (int) $m['match_liga_id']) {
					$rankOppo = $or;
				}
			}
		}
		$m['user_table_rank'] = $rankUser;
		$m['opponent_table_rank'] = $rankOppo;

		$userForm = $this->_formSequence($clubId);
		$oppoForm = $oppoId > 0 ? $this->_formSequence($oppoId) : array();
		$m['user_form_dots'] = $userForm;
		$m['opponent_form_dots'] = $oppoForm;

		$m['importance_tags'] = $this->_importanceTags($m, $clubId, $rankUser, $rankOppo);

		$formationPage = $this->_formationPageId($clubId);
		$m['formation_url'] = $this->_websoccer->getInternalUrl($formationPage, 'matchid=' . (int) $m['id']);
		$m['match_details_url'] = $this->_websoccer->getInternalUrl('match', 'id=' . (int) $m['id']);
		$m['tactics_url'] = $this->_websoccer->getInternalUrl('match-live-changes', 'id=' . (int) $m['id']);
		$m['training_url'] = $this->_websoccer->getInternalUrl('training');

		$cap = (int) ($m['stadium_capacity'] ?? 0);
		$m['expected_crowd'] = $cap > 0 ? (int) round($cap * 0.92) : 0;
		$m['crowd_label'] = '';
		if ($m['expected_crowd'] > 0) {
			$m['crowd_label'] = getMessage('myschedule_hub_crowd', number_format($m['expected_crowd'], 0, ',', '.'));
		}

		$m['load_pct'] = $this->_matchLoadPercent($m, $clubId);
		$m['load_warning'] = ($m['load_pct'] >= 78);

		return $m;
	}

	private function _weekdayShort($ts) {
		$w = (int) date('N', $ts);
		$key = 'myschedule_hub_weekday_' . $w;
		$msg = getMessage($key);
		return (strlen($msg) && $msg !== $key) ? $msg : date('D', $ts);
	}

	private function _formationPageId($clubId) {
		$res = $this->_db->querySelect('is_reserve', 'verein', 'id = %d', (int) $clubId, 1);
		$r = $res->fetch_array();
		$res->free();
		if ($r && isset($r['is_reserve']) && (string) $r['is_reserve'] === '1') {
			return 'reserve-formation';
		}
		return 'formation';
	}

	private function _competitionCssClass(array $m) {
		$t = isset($m['type']) ? (string) $m['type'] : '';
		if ($t === 'Freundschaft') {
			return 'sched-comp-friendly';
		}
		if ($t === 'Pokalspiel') {
			$pn = strtolower((string) ($m['cup_name'] ?? ''));
			if (strpos($pn, 'champions') !== false || strpos($pn, 'europa') !== false
				|| strpos($pn, 'conference') !== false || strpos($pn, 'konferenz') !== false) {
				return 'sched-comp-intl';
			}
			return 'sched-comp-cup';
		}
		return 'sched-comp-league';
	}

	private function _competitionLabel(array $m) {
		$t = isset($m['type']) ? (string) $m['type'] : '';
		if ($t === 'Freundschaft') {
			return getMessage('matchtype_friendly');
		}
		if ($t === 'Pokalspiel') {
			$cn = trim((string) ($m['cup_name'] ?? ''));
			$cr = trim((string) ($m['cup_round'] ?? ''));
			if (strlen($cn) && strlen($cr)) {
				return $cn . ' · ' . $cr;
			}
			if (strlen($cn)) {
				return $cn;
			}
			return getMessage('matchtype_cup');
		}
		$ln = trim((string) ($m['league_name'] ?? ''));
		return strlen($ln) ? $ln : getMessage('matchtype_league');
	}

	private function _matchdayLabel(array $m) {
		$t = isset($m['type']) ? (string) $m['type'] : '';
		if ($t === 'Ligaspiel') {
			$md = (int) ($m['matchday'] ?? 0);
			if ($md > 0) {
				return getMessage('match_details_matchday', $md);
			}
		}
		if ($t === 'Pokalspiel') {
			$cr = trim((string) ($m['cup_round'] ?? ''));
			return strlen($cr) ? $cr : getMessage('matchtype_cup');
		}
		return '';
	}

	/**
	 * @return array<int,string> W, D, L codes
	 */
	private function _formSequence($teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		if (isset($this->_formCache[$teamId])) {
			return $this->_formCache[$teamId];
		}
		$list = MatchesDataService::getLatestMatchesByTeam($this->_websoccer, $this->_db, $teamId);
		$dots = array();
		$n = 0;
		foreach ($list as $row) {
			if ($n >= 5) {
				break;
			}
			$hid = (int) $row['home_id'];
			$gid = (int) $row['guest_id'];
			$hg = (int) $row['home_goals'];
			$gg = (int) $row['guest_goals'];
			if ($hid === $teamId) {
				$dots[] = ($hg > $gg) ? 'W' : (($hg < $gg) ? 'L' : 'D');
			} elseif ($gid === $teamId) {
				$dots[] = ($gg > $hg) ? 'W' : (($gg < $hg) ? 'L' : 'D');
			}
			$n++;
		}
		$this->_formCache[$teamId] = $dots;
		return $dots;
	}

	private function _importanceTags(array $m, $clubId, $rankUser, $rankOppo) {
		$tags = array();
		$t = isset($m['type']) ? (string) $m['type'] : '';
		$round = strtolower((string) ($m['cup_round'] ?? ''));
		if ($t === 'Pokalspiel' && (strpos($round, 'finale') !== false || strpos($round, 'final') !== false)) {
			$tags[] = 'finale';
		}
		$us = (int) $m['user_strength'];
		$os = (int) $m['oppo_strength'];
		if ($t === 'Ligaspiel' && $us > 0 && $os > 0 && $us >= 78 && $os >= 78) {
			$tags[] = 'top';
		}
		if ($t === 'Ligaspiel' && $rankUser > 0 && $rankOppo > 0) {
			if ($rankUser <= 4 && $rankOppo <= 4) {
				$tags[] = 'top';
			}
			if ($rankUser >= 14 && $rankOppo >= 14) {
				$tags[] = 'relegation';
			}
		}
		return array_values(array_unique($tags));
	}

	private function _matchLoadPercent(array $m, $clubId) {
		$clubId = (int) $clubId;
		$ts = (int) $m['date'];
		$from = $ts - 4 * 86400;
		$to = $ts + 2 * 86400;
		$where = 'M.berechnet != \'1\' AND (HOME.id = %d OR GUEST.id = %d) AND M.datum >= %d AND M.datum <= %d';
		$res = $this->_db->querySelect('COUNT(*) AS c', MatchesDataService::getMatchListFromClause(), $where, array($clubId, $clubId, $from, $to), 1);
		$r = $res->fetch_array();
		$res->free();
		$c = $r ? (int) $r['c'] : 0;
		return min(100, (int) round(38 + $c * 18));
	}

	private function _hubEmptyState($clubId, $filter) {
		$summary = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		return array(
			'club_name' => isset($summary['team_name']) ? $summary['team_name'] : '',
			'season_label' => '',
			'league_label' => isset($summary['team_league_name']) ? $summary['team_league_name'] : '',
			'table_rank' => TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, $clubId),
			'form_dots' => $this->_formSequence($clubId),
			'matches_next7' => 0,
			'load_level' => 'low',
			'load_label_key' => 'myschedule_hub_load_low',
			'team_freshness_pct' => $this->_avgTeamFreshness($clubId),
			'active_competitions' => 0,
			'next_match' => null,
			'strip' => $this->_buildStrip($clubId),
			'reserved_slots' => $this->_reservedCompetitionSlots($clubId, $filter),
			'warnings' => array(),
			'youth_only' => ($filter === 'youth'),
			'filter' => $filter,
			'league_jump_matchdays' => $this->_leagueJumpMatchdays($clubId),
		);
	}

	private function _nextMatchRowUnfiltered($clubId) {
		$clubId = (int) $clubId;
		$where = '(HOME.id = %d OR GUEST.id = %d) AND M.berechnet != \'1\' ORDER BY M.datum ASC, M.id ASC';
		$rows = $this->_fetchScheduleRows($where, array($clubId, $clubId), '1');
		return count($rows) ? $rows[0] : null;
	}

	private function _buildHub($clubId, $filter, array $matches) {
		$clubId = (int) $clubId;
		$summary = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		$rank = TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, $clubId);
		$form = $this->_formSequence($clubId);

		$now = getNowAsTimestamp();
		$until = $now + 7 * 86400;
		$w7 = '(HOME.id = %d OR GUEST.id = %d) AND M.berechnet != \'1\' AND M.datum > %d AND M.datum <= %d';
		$res = $this->_db->querySelect('COUNT(*) AS c', MatchesDataService::getMatchListFromClause(), $w7, array($clubId, $clubId, $now, $until), 1);
		$r = $res->fetch_array();
		$res->free();
		$matchesNext7 = $r ? (int) $r['c'] : 0;

		$fresh = $this->_avgTeamFreshness($clubId);

		$activeComp = $this->_countActiveCompetitionBuckets($clubId);

		$seasonLabel = '';
		foreach ($matches as $mm) {
			if (strlen(trim((string) ($mm['season_name'] ?? '')))) {
				$seasonLabel = trim((string) $mm['season_name']);
				break;
			}
		}

		$next = $this->_nextMatchRowUnfiltered($clubId);
		$strip = $this->_buildStrip($clubId);

		$loadLevel = 'low';
		$loadKey = 'myschedule_hub_load_low';
		if ($matchesNext7 >= 3 || $fresh < 55) {
			$loadLevel = 'high';
			$loadKey = 'myschedule_hub_load_high';
		} elseif ($matchesNext7 === 2 || $fresh < 68) {
			$loadLevel = 'med';
			$loadKey = 'myschedule_hub_load_med';
		}

		$warnings = array();
		if ($matchesNext7 >= 3) {
			$warnings[] = array('level' => 'danger', 'msg' => getMessage('myschedule_hub_warn_dense_week', $matchesNext7));
		}
		if ($fresh < 62) {
			$warnings[] = array('level' => 'warning', 'msg' => getMessage('myschedule_hub_warn_rotation'));
		}
		if ($fresh >= 62 && $matchesNext7 < 2 && $loadLevel === 'low') {
			$warnings[] = array('level' => 'info', 'msg' => getMessage('myschedule_hub_warn_ok'));
		}

		return array(
			'club_name' => isset($summary['team_name']) ? $summary['team_name'] : '',
			'season_label' => $seasonLabel,
			'league_label' => isset($summary['team_league_name']) ? $summary['team_league_name'] : '',
			'table_rank' => $rank,
			'form_dots' => $form,
			'matches_next7' => $matchesNext7,
			'load_level' => $loadLevel,
			'load_label_key' => $loadKey,
			'team_freshness_pct' => $fresh,
			'active_competitions' => $activeComp,
			'next_match' => $next,
			'strip' => $strip,
			'reserved_slots' => $this->_reservedCompetitionSlots($clubId, $filter),
			'warnings' => $warnings,
			'youth_only' => false,
			'filter' => $filter,
			'league_jump_matchdays' => $this->_leagueJumpMatchdays($clubId),
		);
	}

	private function _avgTeamFreshness($clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return 0;
		}
		$columns['AVG(w_frische)'] = 'avgf';
		$columns['COUNT(*)'] = 'cnt';
		$res = $this->_db->querySelect($columns, 'spieler', 'verein_id = %d AND status = \'1\' AND team_type = \'first\'', $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row || !(int) $row['cnt']) {
			return 72;
		}
		return max(0, min(100, (int) round((float) $row['avgf'])));
	}

	private function _countActiveCompetitionBuckets($clubId) {
		$clubId = (int) $clubId;
		$where = '(HOME.id = %d OR GUEST.id = %d) AND M.berechnet != \'1\'';
		$from = MatchesDataService::getMatchListFromClauseWithSpielCupJoin($this->_db);
		$res = $this->_db->querySelect(array(
			'SUM(CASE WHEN M.spieltyp = \'Ligaspiel\' THEN 1 ELSE 0 END)' => 'has_league',
			'SUM(CASE WHEN M.spieltyp = \'Pokalspiel\' AND NOT (' . $this->_internationalCupPredicate('M') . ') THEN 1 ELSE 0 END)' => 'has_cup',
			'SUM(CASE WHEN M.spieltyp = \'Pokalspiel\' AND (' . $this->_internationalCupPredicate('M') . ') THEN 1 ELSE 0 END)' => 'has_intl',
			'SUM(CASE WHEN M.spieltyp = \'Freundschaft\' THEN 1 ELSE 0 END)' => 'has_friendly',
		), $from, $where, array($clubId, $clubId), 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return 0;
		}
		$n = 0;
		foreach (array('has_league', 'has_cup', 'has_intl', 'has_friendly') as $k) {
			if ((int) ($row[$k] ?? 0) > 0) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Wettbewerbstermine ohne feststehende Paarung. Sie reservieren den Kalendertag,
	 * erzeugen aber bewusst noch kein Spiel und keinen Gegner.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function _reservedCompetitionSlots($clubId, $filter) {
		$clubId = (int) $clubId;
		if ($clubId < 1 || !in_array($filter, array('all', 'cup', 'international'), true)) {
			return array();
		}

		$season = $this->_activeSeasonContext($clubId);
		if (!$season) {
			return array();
		}
		$seasonIds = $this->_seasonIdsByName((string) $season['season_name']);
		if (!count($seasonIds)) {
			return array();
		}

		$now = getNowAsTimestamp();
		$actualDates = array();
		$res = $this->_db->querySelect(
			'datum',
			'spiel',
			"saison_id IN (" . implode(',', $seasonIds) . ") AND (home_verein = %d OR gast_verein = %d) AND datum >= %d",
			array($clubId, $clubId, $now),
			5000
		);
		while ($row = $res->fetch_array()) {
			$ts = (int) ($row['datum'] ?? 0);
			if ($ts > 0) {
				$actualDates[date('Y-m-d', $ts)] = true;
			}
		}
		$res->free();

		$slots = array();
		if ($filter === 'all' || $filter === 'cup') {
			$cupName = class_exists('NationalCupService')
				? trim((string) NationalCupService::getCupNameForLeagueSeason(
					$this->_db,
					(int) $season['liga_id'],
					(string) $season['season_name']
				))
				: '';
			if ($cupName !== '') {
				$res = $this->_db->querySelect(
					'R.name AS round_name, R.firstround_date, C.name AS cup_name',
					'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
					"C.name = '%s' AND R.firstround_date >= %d ORDER BY R.firstround_date ASC, R.id ASC",
					array($cupName, $now),
					100
				);
				while ($row = $res->fetch_array()) {
					$ts = (int) ($row['firstround_date'] ?? 0);
					$dateKey = $ts > 0 ? date('Y-m-d', $ts) : '';
					if ($ts > 0 && empty($actualDates[$dateKey])) {
						$roundName = (string) ($row['round_name'] ?? '');
						$slots[$dateKey . '-cup'] = $this->_reservedSlotRow(
							$ts,
							'cup',
							(string) ($row['cup_name'] ?? $cupName),
							$roundName,
							$this->_clubWaitsForCupRound($clubId, $cupName, $roundName)
						);
					}
				}
				$res->free();
			}
		}

		if (($filter === 'all' || $filter === 'international')
			&& MatchesDataService::spielTableHasColumn($this->_db, 'pokalname')) {
			$competitionNames = array();
			$res = $this->_db->querySelect(
				'DISTINCT M.pokalname AS cup_name',
				'spiel AS M',
				"M.saison_id IN (" . implode(',', $seasonIds) . ")"
					. " AND (M.home_verein = %d OR M.gast_verein = %d)"
					. " AND M.spieltyp = 'Pokalspiel' AND (" . $this->_internationalCupPredicate('M') . ")",
				array($clubId, $clubId),
				100
			);
			while ($row = $res->fetch_array()) {
				$name = trim((string) ($row['cup_name'] ?? ''));
				if ($name !== '') {
					$competitionNames[] = $name;
				}
			}
			$res->free();

			foreach (array_values(array_unique($competitionNames)) as $competitionName) {
				$res = $this->_db->querySelect(
					'DISTINCT datum, pokalrunde',
					'spiel',
					"saison_id IN (" . implode(',', $seasonIds) . ")"
						. " AND pokalname = '%s' AND spieltyp = 'Pokalspiel'"
						. " AND datum >= %d ORDER BY datum ASC",
					array($competitionName, $now),
					1000
				);
				while ($row = $res->fetch_array()) {
					$ts = (int) ($row['datum'] ?? 0);
					$dateKey = $ts > 0 ? date('Y-m-d', $ts) : '';
					if ($ts > 0 && empty($actualDates[$dateKey])) {
						$slots[$dateKey . '-intl-' . md5($competitionName)] = $this->_reservedSlotRow(
							$ts,
							'international',
							$competitionName,
							(string) ($row['pokalrunde'] ?? '')
						);
					}
				}
				$res->free();
			}
		}

		$slots = array_values($slots);
		usort($slots, function($a, $b) {
			return (int) ($a['date'] ?? 0) - (int) ($b['date'] ?? 0);
		});
		return array_slice($slots, 0, 16);
	}

	private function _reservedSlotRow($ts, $kind, $competition, $round, $waitingForOpponent = false) {
		$ts = (int) $ts;
		return array(
			'date' => $ts,
			'date_full' => date('d.m.Y', $ts),
			'time_short' => date('H:i', $ts),
			'weekday_short' => $this->_weekdayShort($ts),
			'kind' => (string) $kind,
			'competition' => trim((string) $competition),
			'round' => trim((string) $round),
			'waiting_for_opponent' => (bool) $waitingForOpponent,
		);
	}

	/**
	 * Kennzeichnet ein echtes Freilos bzw. ein Team, das in der Runde bereits
	 * auf seinen noch unbekannten Gegner wartet.
	 */
	private function _clubWaitsForCupRound($clubId, $cupName, $roundName) {
		$clubId = (int) $clubId;
		$cupName = trim((string) $cupName);
		$roundName = trim((string) $roundName);
		if ($clubId < 1 || $cupName === '' || $roundName === '') {
			return false;
		}
		$res = $this->_db->querySelect(
			'P.team_id',
			'cup_round_pending AS P INNER JOIN cup_round AS R ON R.id = P.cup_round_id INNER JOIN cup AS C ON C.id = R.cup_id',
			"P.team_id = %d AND C.name = '%s' AND R.name = '%s'",
			array($clubId, $cupName, $roundName),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return (bool) $row;
	}

	private function _activeSeasonContext($clubId) {
		$res = $this->_db->querySelect(
			'S.id AS season_id, S.name AS season_name, T.liga_id',
			'verein AS T INNER JOIN saison AS S ON S.liga_id = T.liga_id',
			"T.id = %d AND (S.beendet IS NULL OR S.beendet <> '1') ORDER BY S.id DESC",
			(int) $clubId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return $row ?: null;
	}

	private function _seasonIdsByName($seasonName) {
		$seasonName = trim((string) $seasonName);
		if ($seasonName === '') {
			return array();
		}
		$res = $this->_db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
		$ids = array();
		while ($row = $res->fetch_array()) {
			$id = (int) ($row['id'] ?? 0);
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		$res->free();
		return array_values(array_unique($ids));
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function _buildStrip($clubId) {
		$clubId = (int) $clubId;
		$from = MatchesDataService::getMatchListFromClauseWithSpielCupJoin($this->_db);
		$baseCols = array(
			'M.id' => 'id',
			'M.datum' => 'date',
			'M.spieltag' => 'matchday',
			'M.spieltyp' => 'type',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals',
			'HOME.id' => 'home_id',
			'GUEST.id' => 'guest_id',
			'HOME.bild' => 'home_team_picture',
			'GUEST.bild' => 'guest_team_picture',
		);
		$past = array();
		$colsPast = $baseCols;
		MatchesDataService::appendSpielCupSelectColumns($this->_db, $colsPast, 'cup_name', 'cup_round');
		$res = $this->_db->querySelect(
			$colsPast,
			$from,
			'(HOME.id = %d OR GUEST.id = %d) AND M.berechnet = \'1\' ORDER BY M.datum DESC, M.id DESC',
			array($clubId, $clubId),
			5
		);
		while ($row = $res->fetch_array()) {
			array_unshift($past, $this->_stripDot($row, $clubId, true));
		}
		$res->free();

		$future = array();
		$colsFut = $baseCols;
		MatchesDataService::appendSpielCupSelectColumns($this->_db, $colsFut, 'cup_name', 'cup_round');
		$res = $this->_db->querySelect(
			$colsFut,
			$from,
			'(HOME.id = %d OR GUEST.id = %d) AND M.berechnet != \'1\' ORDER BY M.datum ASC, M.id ASC',
			array($clubId, $clubId),
			9
		);
		while ($row = $res->fetch_array()) {
			$future[] = $this->_stripDot($row, $clubId, false);
		}
		$res->free();

		return array_merge($past, $future);
	}

	private function _stripDot(array $row, $clubId, $played) {
		$clubId = (int) $clubId;
		$isHome = ((int) $row['home_id'] === $clubId);
		$oppoPic = $isHome ? $row['guest_team_picture'] : $row['home_team_picture'];
		$ts = (int) $row['date'];
		$outcome = '';
		if ($played) {
			$hg = (int) $row['home_goals'];
			$gg = (int) $row['guest_goals'];
			if ($isHome) {
				$outcome = ($hg > $gg) ? 'W' : (($hg < $gg) ? 'L' : 'D');
			} else {
				$outcome = ($gg > $hg) ? 'W' : (($gg < $hg) ? 'L' : 'D');
			}
		}
		$label = $this->_stripMatchdayLabel($row);
		$now = getNowAsTimestamp();
		$isToday = (!$played && date('Y-m-d', $ts) === date('Y-m-d', $now));

		return array(
			'id' => (int) $row['id'],
			'date' => $ts,
			'matchday_label' => $label,
			'opponent_picture' => $oppoPic,
			'played' => $played ? '1' : '0',
			'outcome' => $outcome,
			'is_today' => $isToday ? '1' : '0',
		);
	}

	/**
	 * Kurzlabel für die Spieltag-Leiste (keine rohen Spiel-IDs).
	 */
	private function _stripMatchdayLabel(array $row) {
		$type = (string) ($row['type'] ?? '');
		$md = (int) ($row['matchday'] ?? 0);
		if ($type === 'Ligaspiel' && $md > 0) {
			return getMessage('myschedule_hub_strip_sp', $md);
		}
		if ($type === 'Pokalspiel') {
			$round = trim((string) ($row['cup_round'] ?? ''));
			if ($round !== '') {
				if (function_exists('mb_strlen') && mb_strlen($round, 'UTF-8') > 14) {
					return rtrim(mb_substr($round, 0, 13, 'UTF-8'), " \t\n\r\0\x0B") . '…';
				}
				if (!function_exists('mb_strlen') && strlen($round) > 14) {
					return substr($round, 0, 13) . '…';
				}
				return $round;
			}
			return getMessage('myschedule_hub_strip_cup');
		}
		if ($type === 'Freundschaft') {
			return getMessage('myschedule_hub_strip_friendly');
		}
		return sprintf('#%d', (int) ($row['id'] ?? 0));
	}
}
