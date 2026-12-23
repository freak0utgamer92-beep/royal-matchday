<?php

require_once __DIR__.'/../services/RmdCourtAppeals.class.php';

class SportCourtModel implements IModel {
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
		SportCourtDataService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		$userId = (int) $user->id;
		$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$seasons = $this->loadSeasons();
		$selectedSeasonId = (int) $this->_websoccer->getRequestParameter('season_cycle_id');
		if (!$this->seasonExists($seasons, $selectedSeasonId)) {
			$selectedSeasonId = $this->defaultSeasonId($seasons);
		}

		$tab = trim((string) $this->_websoccer->getRequestParameter('tab'));
		if ($tab === 'mine') {
			$tab = 'open';
		} elseif ($tab === 'decisions') {
			$tab = 'closed';
		}
		if (!in_array($tab, array('open', 'incoming', 'closed', 'archive'), true)) {
			$tab = 'open';
		}

		$selectedTeam = max(0, (int) $this->_websoccer->getRequestParameter('team_id'));
		$selectedProcedure = strtolower(trim((string) $this->_websoccer->getRequestParameter('procedure')));
		$selectedPeriod = strtolower(trim((string) $this->_websoccer->getRequestParameter('period')));
		if (!in_array($selectedPeriod, array('season', 'month', '30days'), true)) {
			$selectedPeriod = 'season';
		}

		$allRows = $this->decorateRows($this->loadCases($selectedSeasonId, $userId, $teamId, $selectedPeriod, $selectedTeam));
		$procedureOptions = $this->procedureOptions();
		if (!isset($procedureOptions[$selectedProcedure])) {
			$selectedProcedure = '';
		}
		if ($selectedProcedure !== '') {
			$allRows = array_values(array_filter($allRows, function ($row) use ($selectedProcedure) {
				return (string) ($row['procedure_key'] ?? '') === $selectedProcedure;
			}));
		}

		$stats = $this->buildStats($allRows, $selectedSeasonId, $seasons);
		$tabRows = $this->filterTabRows($allRows, $tab);
		if ($tab === 'incoming') {
			foreach ($tabRows as $idx => $row) {
				$caseId = (int) ($row['id'] ?? 0);
				$tabRows[$idx]['statements'] = $caseId > 0 ? SportCourtDataService::getStatementsByCaseId($this->_db, $caseId) : array();
			}
		}

		$perPage = 25;
		$totalRows = count($tabRows);
		$totalPages = max(1, (int) ceil($totalRows / $perPage));
		$page = max(1, (int) $this->_websoccer->getRequestParameter('sc_page'));
		if ($page > $totalPages) {
			$page = $totalPages;
		}
		$offset = ($page - 1) * $perPage;
		$pagedRows = array_slice($tabRows, $offset, $perPage);
		$appeals = RmdCourtAppeals::visible($this->_db,$userId,array_map('intval',array_column($pagedRows,'id')));
		if ($appeals) $_SESSION['rmd_court_appeal_csrf'] ??= bin2hex(random_bytes(32));

		return array(
			'activeTab' => $tab,
			'sportCourtRows' => $pagedRows,
			'sportCourtAppeals' => $appeals,
			'sportCourtAppealToken' => $_SESSION['rmd_court_appeal_csrf'] ?? '',
			'sportCourtAllRows' => $allRows,
			'sportCourtStats' => $stats,
			'sportCourtSeasons' => $seasons,
			'sportCourtSeason' => $this->findSeason($seasons, $selectedSeasonId),
			'selectedSeasonId' => $selectedSeasonId,
			'selectedTeam' => $selectedTeam,
			'selectedProcedure' => $selectedProcedure,
			'selectedPeriod' => $selectedPeriod,
			'sportCourtProcedures' => $procedureOptions,
			'accusedTeams' => $this->loadTeams($teamId),
			'sportCourtPage' => $page,
			'sportCourtPerPage' => $perPage,
			'sportCourtTotalRows' => $totalRows,
			'sportCourtTotalPages' => $totalPages,
			'sportCourtFrom' => $totalRows > 0 ? ($offset + 1) : 0,
			'sportCourtTo' => min($offset + $perPage, $totalRows),
			'sportCourtBaseQuery' => $this->baseQuery($selectedSeasonId, $selectedTeam, $selectedProcedure, $selectedPeriod)
		);
	}

	private function loadCases($seasonId, $userId, $teamId, $period, $filterTeamId) {
		$rows = array();
		$seasonId = (int) $seasonId;
		$hasSeasonColumn = SportCourtDataService::hasCaseSeasonColumn($this->_db);
		if (!$hasSeasonColumn && $seasonId !== 0) {
			return $rows;
		}
		$where = array();
		if ($hasSeasonColumn) {
			$where[] = 'C.`season_cycle_id` = ' . $seasonId;
		}
		$where[] = '(C.`complainant_user_id` = ' . (int) $userId
			. ' OR C.`accused_user_id` = ' . (int) $userId
			. ' OR C.`complainant_team_id` = ' . (int) $teamId
			. ' OR C.`accused_team_id` = ' . (int) $teamId . ')';

		if ((int) $filterTeamId > 0) {
			$where[] = '(C.`complainant_team_id` = ' . (int) $filterTeamId . ' OR C.`accused_team_id` = ' . (int) $filterTeamId . ')';
		}
		if ($period === 'month') {
			$where[] = 'C.`filed_ts` >= ' . (int) strtotime(date('Y-m-01 00:00:00', getNowAsTimestamp()));
		} elseif ($period === '30days') {
			$where[] = 'C.`filed_ts` >= ' . (int) (getNowAsTimestamp() - (30 * 86400));
		}

		$sql = "SELECT C.*,
				AT.`name` AS accused_team_name,
				CT.`name` AS complainant_team_name,
				F.`name` AS federation_name,
				L.`name` AS league_name,
				D.`decision_text`,
				D.`created_at` AS decision_ts,
				D.`sanction_warning`,
				D.`sanction_fine_eur`,
				D.`sanction_points`,
				D.`sanction_transfer_block_days`,
				D.`sanction_manager_ban_days`,
				D.`sanction_competition_exclusion`
			FROM `sport_court_case` AS C
			LEFT JOIN `verein` AS AT ON AT.`id` = C.`accused_team_id`
			LEFT JOIN `verein` AS CT ON CT.`id` = C.`complainant_team_id`
			LEFT JOIN `federation` AS F ON F.`id` = C.`federation_id`
			LEFT JOIN `liga` AS L ON L.`id` = C.`league_id`
			LEFT JOIN `sport_court_decision` AS D ON D.`case_id` = C.`id`
			WHERE " . implode(' AND ', $where) . "
			ORDER BY C.`id` DESC";

		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = $row;
			}
			$res->free();
		}
		return $rows;
	}

	private function decorateRows(array $rows) {
		$out = array();
		foreach ($rows as $row) {
			$status = strtolower(trim((string) ($row['status'] ?? 'eingegangen')));
			$procedure = $this->classifyProcedure($row);
			$row['filed_label'] = $this->dateLabel((int) ($row['filed_ts'] ?? 0), true);
			$row['incident_label'] = $this->dateLabel((int) ($row['incident_ts'] ?? 0), false);
			$row['deadline_label'] = $this->dateLabel((int) ($row['expected_decision_ts'] ?? 0), false);
			$row['status_label'] = $this->mapStatus($status);
			$row['status_tone'] = $this->statusTone($status);
			$row['procedure_key'] = $procedure['key'];
			$row['procedure_label'] = $procedure['label'];
			$row['procedure_icon'] = $procedure['icon'];
			$row['case_title'] = 'Fall #SC-' . date('Y', (int) ($row['filed_ts'] ?? getNowAsTimestamp())) . '-' . str_pad((string) (int) ($row['id'] ?? 0), 5, '0', STR_PAD_LEFT);
			$row['affected_name'] = trim((string) ($row['accused_team_name'] ?? '')) ?: 'Unbekannter Verein';
			$row['initiator_name'] = trim((string) ($row['complainant_team_name'] ?? '')) ?: 'System / Verband';
			$row['competition_label'] = trim((string) ($row['league_name'] ?? '')) ?: (trim((string) ($row['federation_name'] ?? '')) ?: 'Sportgericht');
			$row['progress_pct'] = $this->progressPct($status);
			$row['is_closed'] = in_array($status, array('entscheidung', 'abgelehnt', 'abgeschlossen'), true) ? 1 : 0;
			$row['is_incoming'] = ((int) ($row['accused_team_id'] ?? 0) > 0 && trim((string) ($row['complainant_team_name'] ?? '')) !== '') ? 1 : 0;
			$row['urgent'] = $this->isUrgent($row) ? 1 : 0;
			$row['sanction_label'] = $this->sanctionLabel($row);
			$out[] = $row;
		}
		return $out;
	}

	private function filterTabRows(array $rows, $tab) {
		return array_values(array_filter($rows, function ($row) use ($tab) {
			$closed = !empty($row['is_closed']);
			if ($tab === 'closed' || $tab === 'archive') {
				return $closed;
			}
			if ($tab === 'incoming') {
				return !$closed && !empty($row['is_incoming']);
			}
			return !$closed;
		}));
	}

	private function buildStats(array $rows, $seasonId, array $seasons) {
		$todayStart = strtotime(date('Y-m-d 00:00:00', getNowAsTimestamp()));
		$stats = array(
			'open' => 0,
			'closed' => 0,
			'today' => 0,
			'total' => count($rows),
			'urgent' => 0,
			'procedures' => array(),
			'important' => array()
		);
		foreach ($this->procedureOptions() as $key => $label) {
			if ($key === '') continue;
			$stats['procedures'][$key] = array('label' => $label, 'count' => 0);
		}
		foreach ($rows as $row) {
			if (!empty($row['is_closed'])) {
				$stats['closed']++;
			} else {
				$stats['open']++;
			}
			if ((int) ($row['decision_ts'] ?? 0) >= $todayStart) {
				$stats['today']++;
			}
			if (!empty($row['urgent'])) {
				$stats['urgent']++;
			}
			$key = (string) ($row['procedure_key'] ?? 'sonstiges');
			if (isset($stats['procedures'][$key])) {
				$stats['procedures'][$key]['count']++;
			}
			if (!empty($row['urgent']) || !empty($row['decision_text'])) {
				$stats['important'][] = $row;
			}
		}
		$season = $this->findSeason($seasons, $seasonId);
		$stats['season_label'] = (string) ($season['label'] ?? 'Saison');
		return $stats;
	}

	private function loadSeasons() {
		$seasons = array();
		$res = @$this->_db->connection->query(
			"SELECT C.`id`, C.`name`, C.`status`, COUNT(S.`id`) AS season_count
			 FROM `season_cycle` AS C
			 LEFT JOIN `saison` AS S ON S.`season_cycle_id` = C.`id`
			 GROUP BY C.`id`, C.`name`, C.`status`
			 ORDER BY FIELD(C.`status`, 'active', 'setup', 'completed'), C.`id` DESC"
		);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$id = (int) ($row['id'] ?? 0);
				$name = trim((string) ($row['name'] ?? ''));
				$status = trim((string) ($row['status'] ?? ''));
				$label = strlen($name) ? $name : ('Saison ' . $id);
				if ($status === 'active') {
					$label .= ' · aktuell';
				} elseif ($status === 'completed') {
					$label .= ' · beendet';
				}
				$seasons[] = array('id' => $id, 'label' => $label, 'status' => $status, 'season_count' => (int) ($row['season_count'] ?? 0));
			}
			$res->free();
		}

		$archiveCount = 0;
		$archiveSql = SportCourtDataService::hasCaseSeasonColumn($this->_db)
			? "SELECT COUNT(*) AS c FROM `sport_court_case` WHERE `season_cycle_id` = 0"
			: "SELECT COUNT(*) AS c FROM `sport_court_case`";
		$archive = @$this->_db->connection->query($archiveSql);
		if ($archive) {
			$row = $archive->fetch_assoc();
			$archive->free();
			$archiveCount = (int) ($row['c'] ?? 0);
		}
		if ($archiveCount > 0) {
			$seasons[] = array('id' => 0, 'label' => 'Archiv (vor Saisonzuordnung)', 'status' => 'archive', 'season_count' => 0);
		}
		if (empty($seasons)) {
			$seasons[] = array('id' => 0, 'label' => 'Archiv (vor Saisonzuordnung)', 'status' => 'archive', 'season_count' => 0);
		}
		return $seasons;
	}

	private function loadTeams($currentTeamId) {
		$teams = array();
		$res = $this->_db->querySelect('id,name', 'verein', 'status = 1 ORDER BY name ASC');
		while ($row = $res->fetch_array()) {
			if ((int) ($row['id'] ?? 0) === (int) $currentTeamId) continue;
			$teams[] = $row;
		}
		$res->free();
		return $teams;
	}

	private function defaultSeasonId(array $seasons) {
		foreach ($seasons as $season) {
			if ((string) ($season['status'] ?? '') === 'active') {
				return (int) ($season['id'] ?? 0);
			}
		}
		return (int) ($seasons[0]['id'] ?? 0);
	}

	private function seasonExists(array $seasons, $id) {
		foreach ($seasons as $season) {
			if ((int) ($season['id'] ?? -1) === (int) $id) {
				return true;
			}
		}
		return false;
	}

	private function findSeason(array $seasons, $id) {
		foreach ($seasons as $season) {
			if ((int) ($season['id'] ?? -1) === (int) $id) {
				return $season;
			}
		}
		return !empty($seasons[0]) ? $seasons[0] : array('id' => 0, 'label' => 'Archiv', 'status' => 'archive');
	}

	private function procedureOptions() {
		return array(
			'' => 'Alle Verfahrensarten',
			'disziplin' => 'Disziplinarverfahren',
			'beschwerde' => 'Beschwerde',
			'berufung' => 'Berufungsverfahren',
			'geldstrafe' => 'Geldstrafe',
			'sperre' => 'Sperrverfahren',
			'spielwertung' => 'Spielwertung',
			'wettbewerb' => 'Wettbewerbsverstoß',
			'sonstiges' => 'Sonstiges'
		);
	}

	private function classifyProcedure(array $row) {
		$text = strtolower((string) ($row['subject'] ?? '') . ' ' . (string) ($row['description'] ?? '') . ' ' . (string) ($row['decision_text'] ?? ''));
		if (strpos($text, 'beruf') !== false || strpos($text, 'einspruch') !== false) {
			return array('key' => 'berufung', 'label' => 'Berufungsverfahren', 'icon' => '↩');
		}
		if (strpos($text, 'geldstrafe') !== false || strpos($text, 'finanz') !== false || strpos($text, 'transfer') !== false) {
			return array('key' => 'geldstrafe', 'label' => 'Geldstrafe', 'icon' => '€');
		}
		if (strpos($text, 'sperr') !== false || strpos($text, 'rote karte') !== false || strpos($text, 'tätlichkeit') !== false) {
			return array('key' => 'sperre', 'label' => 'Sperrverfahren', 'icon' => '▦');
		}
		if (strpos($text, 'spielwertung') !== false || strpos($text, 'wertung') !== false || strpos($text, 'nichtantreten') !== false) {
			return array('key' => 'spielwertung', 'label' => 'Spielwertung', 'icon' => '⚑');
		}
		if (strpos($text, 'wettbewerb') !== false || strpos($text, 'pokal') !== false || strpos($text, 'liga') !== false) {
			return array('key' => 'wettbewerb', 'label' => 'Wettbewerbsverstoß', 'icon' => '🏆');
		}
		if ((int) ($row['complainant_user_id'] ?? 0) > 0) {
			return array('key' => 'beschwerde', 'label' => 'Beschwerde', 'icon' => '📄');
		}
		return array('key' => 'disziplin', 'label' => 'Disziplinarverfahren', 'icon' => '⚖');
	}

	private function mapStatus($status) {
		$s = strtolower(trim((string) $status));
		$map = array(
			'eingegangen' => 'Eingegangen',
			'in_pruefung' => 'In Prüfung',
			'stellungnahme' => 'Stellungnahme',
			'entscheidung' => 'Entscheidung ergangen',
			'abgelehnt' => 'Abgewiesen',
			'abgeschlossen' => 'Abgeschlossen'
		);
		return isset($map[$s]) ? $map[$s] : ucfirst($s);
	}

	private function statusTone($status) {
		if (in_array($status, array('entscheidung', 'abgeschlossen'), true)) return 'green';
		if ($status === 'abgelehnt') return 'red';
		if ($status === 'stellungnahme') return 'gold';
		return 'blue';
	}

	private function progressPct($status) {
		if ($status === 'eingegangen') return 22;
		if ($status === 'in_pruefung') return 45;
		if ($status === 'stellungnahme') return 62;
		if ($status === 'abgelehnt' || $status === 'entscheidung' || $status === 'abgeschlossen') return 100;
		return 35;
	}

	private function isUrgent(array $row) {
		$deadline = (int) ($row['expected_decision_ts'] ?? 0);
		return empty($row['is_closed']) && $deadline > 0 && $deadline <= (getNowAsTimestamp() + (3 * 86400));
	}

	private function sanctionLabel(array $row) {
		if ((int) ($row['sanction_fine_eur'] ?? 0) > 0) {
			return 'Geldstrafe ' . number_format((int) $row['sanction_fine_eur'], 0, ',', '.') . ' €';
		}
		if ((int) ($row['sanction_transfer_block_days'] ?? 0) > 0) {
			return 'Transfersperre ' . (int) $row['sanction_transfer_block_days'] . ' Tage';
		}
		if ((int) ($row['sanction_manager_ban_days'] ?? 0) > 0) {
			return 'Managersperre ' . (int) $row['sanction_manager_ban_days'] . ' Tage';
		}
		if ((int) ($row['sanction_points'] ?? 0) > 0) {
			return 'Punktabzug ' . (int) $row['sanction_points'];
		}
		if (!empty($row['sanction_competition_exclusion'])) {
			return 'Wettbewerbsausschluss';
		}
		if (!empty($row['sanction_warning'])) {
			return 'Verwarnung';
		}
		return '–';
	}

	private function dateLabel($ts, $withTime) {
		$ts = (int) $ts;
		if ($ts < 1) {
			return '–';
		}
		return $withTime ? date('d.m.Y H:i', $ts) : date('d.m.Y', $ts);
	}

	private function baseQuery($seasonId, $teamId, $procedure, $period) {
		$q = 'season_cycle_id=' . (int) $seasonId . '&period=' . urlencode((string) $period);
		if ((int) $teamId > 0) {
			$q .= '&team_id=' . (int) $teamId;
		}
		if (strlen((string) $procedure)) {
			$q .= '&procedure=' . urlencode((string) $procedure);
		}
		return $q;
	}
}

?>
