<?php

/**
 * Zentrale Ergebnis- und Spielplanansicht.
 *
 * Die bisherige Auswahl aus Liga-Akkordeons wird hier bewusst durch einen
 * gemeinsamen Match-Hub ersetzt. Alle Profispiele verwenden dieselbe
 * Datenstruktur und damit dieselbe Matchcard.
 */
class LeaguesListModel implements IModel {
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
		$now = (int) $this->_websoccer->getNowAsTimestamp();
		$clubId = 0;
		if ($this->_websoccer->getUser()->getRole() !== ROLE_GUEST) {
			$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		}

		$tab = strtolower(trim((string) $this->_websoccer->getRequestParameter('hub')));
		if (!in_array($tab, array('leagues', 'cup', 'today', 'friendly', 'schedule', 'statistics'), TRUE)) {
			$tab = 'today';
		}
		$status = strtolower(trim((string) $this->_websoccer->getRequestParameter('status')));
		if (!in_array($status, array('all', 'mine', 'live', 'finished', 'scheduled'), TRUE)) {
			$status = 'all';
		}
		$preset = strtolower(trim((string) $this->_websoccer->getRequestParameter('period')));
		if (!in_array($preset, array('today', 'yesterday', 'week', 'all'), TRUE)) {
			$preset = ($tab === 'today') ? 'today' : 'all';
		}
		$country = trim((string) $this->_websoccer->getRequestParameter('country'));
		$leagueId = max(0, (int) $this->_websoccer->getRequestParameter('leagueid'));
		$exactDate = trim((string) $this->_websoccer->getRequestParameter('date'));
		$page = max(1, (int) $this->_websoccer->getRequestParameter('p'));
		$perPage = 12;

		list($fromTs, $toTs) = $this->resolveWindow($tab, $preset, $exactDate, $now);
		$rows = $this->loadMatches($fromTs, $toTs);
		$leagueOptions = $this->loadLeagueOptions();
		$countries = array();
		foreach ($leagueOptions as $option) {
			$land = trim((string) ($option['country'] ?? ''));
			if ($land !== '' && !in_array($land, $countries, TRUE)) {
				$countries[] = $land;
			}
		}
		sort($countries, SORT_NATURAL | SORT_FLAG_CASE);

		$tabRows = array();
		foreach ($rows as $row) {
			$mapped = $this->mapMatch($row, $now, $clubId);
			if (!$this->matchesTab($mapped, $tab)) {
				continue;
			}
			if ($country !== '' && strcasecmp((string) $mapped['country'], $country) !== 0) {
				continue;
			}
			if ($leagueId > 0 && (int) $mapped['league_id'] !== $leagueId) {
				continue;
			}
			$tabRows[] = $mapped;
		}

		$counts = array('all' => count($tabRows), 'mine' => 0, 'live' => 0, 'finished' => 0, 'scheduled' => 0);
		$stats = array('matches' => count($tabRows), 'goals' => 0, 'finished' => 0, 'live' => 0, 'scheduled' => 0);
		foreach ($tabRows as $match) {
			if (!empty($match['is_mine'])) {
				$counts['mine']++;
			}
			$counts[$match['status']]++;
			$stats[$match['status']]++;
			if ($match['status'] === 'finished' || $match['status'] === 'live') {
				$stats['goals'] += (int) $match['home_goals'] + (int) $match['guest_goals'];
			}
		}

		$filtered = array();
		foreach ($tabRows as $match) {
			if ($status === 'mine' && empty($match['is_mine'])) {
				continue;
			}
			if (!in_array($status, array('all', 'mine'), TRUE) && $match['status'] !== $status) {
				continue;
			}
			$filtered[] = $match;
		}

		usort($filtered, function ($a, $b) use ($tab) {
			$cmp = ((int) $a['date']) <=> ((int) $b['date']);
			if ($tab === 'leagues' || $tab === 'cup' || $tab === 'statistics') {
				return -$cmp;
			}
			return $cmp;
		});

		$total = count($filtered);
		$totalPages = max(1, (int) ceil($total / $perPage));
		if ($page > $totalPages) {
			$page = $totalPages;
		}
		$visible = array_slice($filtered, ($page - 1) * $perPage, $perPage);
		$groups = array();
		foreach ($visible as $match) {
			$key = date('Y-m-d', (int) $match['date']);
			if (!isset($groups[$key])) {
				$groups[$key] = array('label' => $this->germanDate((int) $match['date']), 'matches' => array());
			}
			$groups[$key]['matches'][] = $match;
		}

		return array(
			'hub_tab' => $tab,
			'hub_status' => $status,
			'hub_period' => $preset,
			'hub_country' => $country,
			'hub_league_id' => $leagueId,
			'hub_date' => $exactDate,
			'hub_counts' => $counts,
			'hub_stats' => $stats,
			'hub_groups' => $groups,
			'hub_countries' => $countries,
			'hub_leagues' => $leagueOptions,
			'hub_page' => $page,
			'hub_pages' => $totalPages,
			'hub_total' => $total,
			'hub_has_club' => ($clubId > 0),
			'hub_filter_tail' => $this->buildFilterTail($preset, $country, $leagueId, $exactDate),
		);
	}

	private function buildFilterTail($preset, $country, $leagueId, $exactDate) {
		$tail = '&period=' . rawurlencode((string) $preset);
		if ((string) $country !== '') {
			$tail .= '&country=' . rawurlencode((string) $country);
		}
		if ((int) $leagueId > 0) {
			$tail .= '&leagueid=' . (int) $leagueId;
		}
		if ((string) $exactDate !== '') {
			$tail .= '&date=' . rawurlencode((string) $exactDate);
		}
		return $tail;
	}

	private function resolveWindow($tab, $preset, $exactDate, $now) {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $exactDate)) {
			$from = (int) strtotime($exactDate . ' 00:00:00');
			return array($from, $from + 86399);
		}
		$today = (int) strtotime(date('Y-m-d 00:00:00', $now));
		if ($preset === 'today') {
			return array($today, $today + 86399);
		}
		if ($preset === 'yesterday') {
			return array($today - 86400, $today - 1);
		}
		if ($preset === 'week') {
			return array($today - (3 * 86400), $today + (4 * 86400) - 1);
		}
		if ($tab === 'schedule') {
			return array($today, $today + (120 * 86400));
		}
		return array($today - (120 * 86400), $today + (60 * 86400));
	}

	private function loadMatches($fromTs, $toTs) {
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($this->_db);
		}
		$from = MatchesDataService::getMatchListFromClauseWithSpielCupJoin($this->_db);
		$from .= ' LEFT JOIN liga AS HUB_L ON HUB_L.id = IFNULL(NULLIF(M.liga_id, 0), HOME.liga_id)';
		$columns = array(
			'M.id' => 'id', 'M.datum' => 'date', 'M.spieltyp' => 'type',
			'M.home_tore' => 'home_goals', 'M.gast_tore' => 'guest_goals',
			'M.berechnet' => 'simulated', 'M.minutes' => 'minutes',
			'M.spieltag' => 'matchday', 'M.liga_id' => 'match_league_id',
			'HOME.id' => 'home_id', 'HOME.name' => 'home_name', 'HOME.bild' => 'home_picture',
			'GUEST.id' => 'guest_id', 'GUEST.name' => 'guest_name', 'GUEST.bild' => 'guest_picture',
			'IFNULL(NULLIF(M.liga_id, 0), HOME.liga_id)' => 'league_id',
			'IFNULL(HUB_L.name, \'\')' => 'league_name', 'IFNULL(HUB_L.land, \'\')' => 'country',
		);
		MatchesDataService::appendSpielCupSelectColumns($this->_db, $columns, 'cup_name', 'cup_round');
		$where = 'M.datum >= %d AND M.datum <= %d';
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($this->_websoccer)) {
			$where .= ' AND (M.spieltyp != \'Ligaspiel\' OR ' . LeagueVisibilityService::publicLeagueWhere('HUB_L') . ')';
		}
		$where .= ' ORDER BY M.datum ASC, M.id ASC';
		$result = $this->_db->querySelect($columns, $from,
			$where,
			array((int) $fromTs, (int) $toTs), 2500);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	private function loadLeagueOptions() {
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($this->_db);
		}
		$options = array();
		$where = '1=1';
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($this->_websoccer)) {
			$where .= ' AND ' . LeagueVisibilityService::publicLeagueWhere('L');
		}
		$where .= ' ORDER BY land ASC, name ASC';
		$result = $this->_db->querySelect('L.id, L.name, L.land AS country', 'liga AS L', $where, array());
		while ($row = $result->fetch_array()) {
			$options[] = $row;
		}
		$result->free();
		return $options;
	}

	private function mapMatch(array $row, $now, $clubId) {
		$simulated = ((string) ($row['simulated'] ?? '') === '1');
		$minutes = max(0, (int) ($row['minutes'] ?? 0));
		$status = $simulated ? 'finished' : ($minutes > 0 ? 'live' : 'scheduled');
		$type = (string) ($row['type'] ?? '');
		$competition = trim((string) ($row['league_name'] ?? ''));
		$round = '';
		if ($type === 'Pokalspiel') {
			$competition = trim((string) ($row['cup_name'] ?? ''));
			$round = trim((string) ($row['cup_round'] ?? ''));
		} elseif ($type === 'Freundschaft') {
			$competition = 'Freundschaftsspiel';
		}
		if ($competition === '') {
			$competition = ($type === 'Ligaspiel') ? 'Liga' : 'Wettbewerb';
		}
		$matchday = (int) ($row['matchday'] ?? 0);
		if ($matchday > 0 && $type === 'Ligaspiel') {
			$round = $matchday . '. Spieltag';
		}
		$homeId = (int) ($row['home_id'] ?? 0);
		$guestId = (int) ($row['guest_id'] ?? 0);
		return array(
			'id' => (int) ($row['id'] ?? 0), 'date' => (int) ($row['date'] ?? 0),
			'time' => date('H:i', (int) ($row['date'] ?? 0)), 'status' => $status,
			'status_label' => $status === 'live' ? (($minutes > 0 ? $minutes . "' · " : '') . 'Live') : ($status === 'finished' ? 'Fertig' : 'Geplant'),
			'minutes' => $minutes, 'type' => $type, 'competition' => $competition,
			'round' => $round, 'country' => (string) ($row['country'] ?? ''),
			'league_id' => (int) ($row['league_id'] ?? 0),
			'home_id' => $homeId, 'home_name' => (string) ($row['home_name'] ?? ''),
			'home_picture' => (string) ($row['home_picture'] ?? ''),
			'guest_id' => $guestId, 'guest_name' => (string) ($row['guest_name'] ?? ''),
			'guest_picture' => (string) ($row['guest_picture'] ?? ''),
			'home_goals' => (int) ($row['home_goals'] ?? 0), 'guest_goals' => (int) ($row['guest_goals'] ?? 0),
			'is_mine' => ($clubId > 0 && ($homeId === $clubId || $guestId === $clubId)),
		);
	}

	private function matchesTab(array $match, $tab) {
		if ($tab === 'today' || $tab === 'statistics') return TRUE;
		if ($tab === 'leagues') return $match['type'] === 'Ligaspiel';
		if ($tab === 'cup') return $match['type'] === 'Pokalspiel';
		if ($tab === 'friendly') return $match['type'] === 'Freundschaft';
		if ($tab === 'schedule') return $match['status'] === 'scheduled';
		return TRUE;
	}

	private function germanDate($timestamp) {
		$days = array('Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag');
		return $days[(int) date('w', $timestamp)] . ', ' . date('d.m.Y', $timestamp);
	}
}

?>
