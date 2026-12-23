<?php

class FederationActivityCheckModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() { return true; }

	public function getTemplateParameters() {
		$seasonId = max(0, (int) $this->_websoccer->getRequestParameter('season'));
		$managerType = strtolower(trim((string) $this->_websoccer->getRequestParameter('manager_type')));
		if (!in_array($managerType, array('club', 'national'), true)) $managerType = 'club';
		$country = trim((string) $this->_websoccer->getRequestParameter('country'));
		$league = trim((string) $this->_websoccer->getRequestParameter('league'));
		$status = strtolower(trim((string) $this->_websoccer->getRequestParameter('status')));
		if (!in_array($status, array('', 'active', 'notice', 'warning', 'critical', 'dismissed'), true)) $status = '';
		$showAll = (int) $this->_websoccer->getRequestParameter('show_all') === 1;

		$report = FormationInactivityService::buildReport($this->_db, $seasonId);
		$allRows = array_merge($report['clubs'], $report['national']);
		$sourceRows = $managerType === 'national' ? $report['national'] : $report['clubs'];
		$countries = array();
		$leagues = array();
		foreach ($allRows as $row) {
			if (trim((string) ($row['country'] ?? '')) !== '') $countries[(string) $row['country']] = (string) $row['country'];
			if (trim((string) ($row['league_name'] ?? '')) !== '') $leagues[(string) $row['league_name']] = (string) $row['league_name'];
		}
		natcasesort($countries);
		natcasesort($leagues);

		$summary = array('monitored' => count($sourceRows), 'clean' => 0, 'observation' => 0, 'critical' => 0);
		foreach ($sourceRows as $row) {
			$s = (string) ($row['status'] ?? 'active');
			if ($s === 'active') $summary['clean']++;
			elseif (in_array($s, array('notice', 'warning'), true)) $summary['observation']++;
			else $summary['critical']++;
		}

		$filtered = array();
		foreach ($sourceRows as $row) {
			if (!$showAll && (string) ($row['status'] ?? 'active') === 'active') continue;
			if ($country !== '' && (string) ($row['country'] ?? '') !== $country) continue;
			if ($league !== '' && (string) ($row['league_name'] ?? '') !== $league) continue;
			if ($status !== '' && (string) ($row['status'] ?? '') !== $status) continue;
			$filtered[] = $this->decorateRow($row);
		}

		$perPage = 20;
		$total = count($filtered);
		$pages = max(1, (int) ceil($total / $perPage));
		$page = max(1, min($pages, (int) $this->_websoccer->getRequestParameter('p')));
		$offset = ($page - 1) * $perPage;
		$rows = array_slice($filtered, $offset, $perPage);
		$pagination = array(
			'page' => $page, 'pages' => $pages, 'total' => $total,
			'first' => $total > 0 ? $offset + 1 : 0, 'last' => min($offset + $perPage, $total),
			'items' => $this->paginationItems($page, $pages),
		);

		$detail = null;
		$detailTeamId = max(0, (int) $this->_websoccer->getRequestParameter('team'));
		if ($detailTeamId > 0) {
			$historyPage = max(1, (int) $this->_websoccer->getRequestParameter('history_page'));
			$detail = FormationInactivityService::loadTeamHistory($this->_db, $detailTeamId, (int) $report['season_id'], $historyPage, 10);
			if (!empty($detail['team'])) {
				$detail['team']['logo_url'] = $this->clubLogo($detail['team']['bild'] ?? '');
				$detail['team']['league_logo_url'] = $this->leagueLogo($detail['team']['league_logo'] ?? '');
			}
			foreach ($detail['rows'] as &$historyRow) $historyRow = $this->decorateHistoryRow($historyRow);
			unset($historyRow);
			$detail['items'] = $this->paginationItems((int) $detail['page'], (int) $detail['pages']);
		}

		$cycles = FormationInactivityService::getSeasonCycles($this->_db);
		return array(
			'activitySeasonId' => (int) $report['season_id'],
			'activitySeasonCycleId' => (int) $report['season_cycle_id'],
			'activitySeasonLabel' => (string) $report['season_label'],
			'activityCycles' => $cycles,
			'activityRows' => $rows,
			'activitySummary' => $summary,
			'activityPagination' => $pagination,
			'activityCountries' => array_values($countries),
			'activityLeagues' => array_values($leagues),
			'activityFilter' => array(
				'manager_type' => $managerType, 'country' => $country, 'league' => $league,
				'status' => $status, 'show_all' => $showAll ? 1 : 0,
			),
			'activityDetail' => $detail,
			'streakDismiss' => (int) ($report['rules']['streak_dismiss'] ?? FormationInactivityService::STREAK_DISMISS),
			'seasonDismiss' => (int) ($report['rules']['season_dismiss'] ?? FormationInactivityService::SEASON_MISS_DISMISS),
		);
	}

	private function decorateRow(array $row) {
		$row['team_logo_url'] = $this->clubLogo($row['team_logo'] ?? '');
		$row['league_logo_url'] = $this->leagueLogo($row['league_logo'] ?? '');
		$row['last_miss_label'] = (int) ($row['last_miss_ts'] ?? 0) > 0 ? date('d.m.Y', (int) $row['last_miss_ts']) : '-';
		$row['submission_rate'] = (int) ($row['matches_total'] ?? 0) > 0
			? (int) round(100 * (int) ($row['lineups_submitted'] ?? 0) / (int) $row['matches_total']) : 100;
		return $row;
	}

	private function decorateHistoryRow(array $row) {
		$row['date_label'] = (int) ($row['date'] ?? 0) > 0 ? date('d.m.Y', (int) $row['date']) : '-';
		$state = (string) ($row['lineup_state'] ?? 'submitted');
		$labels = array('submitted' => 'Abgegeben', 'absence_ai' => 'Abwesenheits-KI', 'emergency_ai' => 'Nichtabgabe', 'manual_cancelled' => 'Storniert');
		$row['state_label'] = $labels[$state] ?? $state;
		return $row;
	}

	private function clubLogo($file) {
		$file = trim((string) $file);
		return $file === '' ? '' : rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/club/' . $file;
	}

	private function leagueLogo($file) {
		$file = trim((string) $file);
		return $file === '' ? '' : rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/league/' . $file;
	}

	private function paginationItems($page, $pages) {
		if ($pages <= 7) return range(1, $pages);
		$items = array(1);
		if ($page > 4) $items[] = 0;
		for ($i = max(2, $page - 1); $i <= min($pages - 1, $page + 1); $i++) $items[] = $i;
		if ($page < $pages - 3) $items[] = 0;
		$items[] = $pages;
		return $items;
	}
}

?>
