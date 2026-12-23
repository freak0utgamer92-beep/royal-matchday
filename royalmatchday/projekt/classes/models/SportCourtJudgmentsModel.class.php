<?php

class SportCourtJudgmentsModel implements IModel {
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
		$isPublic = (int) getConfig('sportcourt_judgments_public');
		if ($isPublic !== 1) {
			throw new Exception(getMessage('error_page_not_found'));
		}

		SportCourtDataService::ensureSchema($this->_db);

		$seasons = $this->loadSeasons();
		$selectedSeasonId = (int) $this->_websoccer->getRequestParameter('season_cycle_id');
		if (!$this->seasonExists($seasons, $selectedSeasonId)) {
			$selectedSeasonId = $this->defaultSeasonId($seasons);
		}

		$selectedFederationId = max(0, (int) $this->_websoccer->getRequestParameter('federation_id'));
		$selectedCompetitionId = max(0, (int) $this->_websoccer->getRequestParameter('competition_id'));
		$selectedProcedure = strtolower(trim((string) $this->_websoccer->getRequestParameter('procedure')));
		$selectedSearch = trim((string) $this->_websoccer->getRequestParameter('q'));
		$page = max(1, (int) $this->_websoccer->getRequestParameter('scj_page'));
		$selectedCaseId = max(0, (int) $this->_websoccer->getRequestParameter('judgment_id'));

		$procedures = $this->procedureOptions();
		if (!isset($procedures[$selectedProcedure])) {
			$selectedProcedure = '';
		}

		$allRows = $this->decorateRows($this->loadJudgments($selectedSeasonId, $selectedFederationId, $selectedCompetitionId, $selectedSearch));
		if ($selectedProcedure !== '') {
			$allRows = array_values(array_filter($allRows, function ($row) use ($selectedProcedure) {
				return (string) ($row['procedure_key'] ?? '') === $selectedProcedure;
			}));
		}

		$stats = $this->buildStats($allRows, $selectedSeasonId, $seasons);
		$detail = $selectedCaseId > 0 ? $this->findRow($allRows, $selectedCaseId) : array();

		$perPage = 25;
		$totalRows = count($allRows);
		$totalPages = max(1, (int) ceil($totalRows / $perPage));
		if ($page > $totalPages) {
			$page = $totalPages;
		}
		$offset = ($page - 1) * $perPage;

		return array(
			'judgments' => array_slice($allRows, $offset, $perPage),
			'judgmentDetail' => $detail,
			'judgmentStats' => $stats,
			'judgmentSeasons' => $seasons,
			'judgmentSeason' => $this->findSeason($seasons, $selectedSeasonId),
			'federations' => $this->loadFederations(),
			'competitions' => $this->loadCompetitions(),
			'procedures' => $procedures,
			'selectedSeasonId' => $selectedSeasonId,
			'selectedFederationId' => $selectedFederationId,
			'selectedCompetitionId' => $selectedCompetitionId,
			'selectedProcedure' => $selectedProcedure,
			'selectedSearch' => $selectedSearch,
			'selectedCaseId' => $selectedCaseId,
			'scjPage' => $page,
			'scjPerPage' => $perPage,
			'scjTotalRows' => $totalRows,
			'scjTotalPages' => $totalPages,
			'scjFrom' => $totalRows > 0 ? ($offset + 1) : 0,
			'scjTo' => min($offset + $perPage, $totalRows),
			'scjBaseQuery' => $this->baseQuery($selectedSeasonId, $selectedFederationId, $selectedCompetitionId, $selectedProcedure, $selectedSearch)
		);
	}

	private function loadJudgments($seasonId, $federationId, $competitionId, $search) {
		$rows = array();
		$where = array("(C.`status` = 'entscheidung' OR C.`status` = 'abgeschlossen')");
		if (SportCourtDataService::hasCaseSeasonColumn($this->_db)) {
			$where[] = 'C.`season_cycle_id` = ' . (int) $seasonId;
		} elseif ((int) $seasonId !== 0) {
			return $rows;
		}
		if ((int) $federationId > 0) {
			$where[] = 'C.`federation_id` = ' . (int) $federationId;
		}
		if ((int) $competitionId > 0) {
			$where[] = 'C.`league_id` = ' . (int) $competitionId;
		}
		if (strlen((string) $search) > 0) {
			$needle = $this->_db->connection->real_escape_string('%' . $search . '%');
			$where[] = "(AT.`name` LIKE '" . $needle . "' OR CT.`name` LIKE '" . $needle . "' OR C.`subject` LIKE '" . $needle . "')";
		}

		$sql = "SELECT C.*,
				AT.`name` AS accused_team_name,
				CT.`name` AS complainant_team_name,
				F.`name` AS federation_name,
				L.`name` AS league_name,
				D.`id` AS decision_id,
				D.`decision_text`,
				D.`created_at` AS decision_ts,
				D.`sanction_warning`,
				D.`sanction_fine_eur`,
				D.`sanction_points`,
				D.`sanction_transfer_block_days`,
				D.`sanction_manager_ban_days`,
				D.`sanction_competition_exclusion`,
				D.`sanction_player_remove_id`,
				D.`sanction_transfer_annul_offer_id`,
				D.`sanction_transfer_annul_transfer_ids`
			FROM `sport_court_case` AS C
			INNER JOIN `sport_court_decision` AS D ON D.`case_id` = C.`id`
			LEFT JOIN `verein` AS AT ON AT.`id` = C.`accused_team_id`
			LEFT JOIN `verein` AS CT ON CT.`id` = C.`complainant_team_id`
			LEFT JOIN `federation` AS F ON F.`id` = C.`federation_id`
			LEFT JOIN `liga` AS L ON L.`id` = C.`league_id`
			WHERE " . implode(' AND ', $where) . "
			ORDER BY D.`created_at` DESC, D.`id` DESC";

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
			$procedure = $this->classifyProcedure($row);
			$decision = $this->decisionLabel($row);
			$caseYear = date('Y', (int) ($row['filed_ts'] ?? getNowAsTimestamp()));
			$row['case_id'] = (int) ($row['id'] ?? 0);
			$row['case_number'] = '#SC-' . $caseYear . '-' . str_pad((string) (int) ($row['id'] ?? 0), 5, '0', STR_PAD_LEFT);
			$row['date_label'] = $this->dateLabel((int) ($row['decision_ts'] ?? 0), true);
			$row['filed_label'] = $this->dateLabel((int) ($row['filed_ts'] ?? 0), true);
			$row['procedure_key'] = $procedure['key'];
			$row['procedure_label'] = $procedure['label'];
			$row['procedure_icon'] = $procedure['icon'];
			$row['decision_label'] = $decision['label'];
			$row['decision_tone'] = $decision['tone'];
			$row['affected_name'] = trim((string) ($row['accused_team_name'] ?? '')) ?: 'Unbekannter Verein';
			$row['opponent_name'] = trim((string) ($row['complainant_team_name'] ?? '')) ?: ('Sportgericht' . (strlen((string) ($row['federation_name'] ?? '')) ? ' des ' . $row['federation_name'] : ''));
			$row['competition_label'] = trim((string) ($row['league_name'] ?? '')) ?: (trim((string) ($row['federation_name'] ?? '')) ?: 'Sportgericht');
			$row['status_label'] = 'Rechtskräftig';
			$row['status_tone'] = 'green';
			$row['appeal_deadline_label'] = $this->dateLabel(((int) ($row['decision_ts'] ?? 0)) + (3 * 86400), true);
			$row['sanction_label'] = $this->sanctionLabel($row);
			$row['sanctions'] = $this->sanctionCards($row);
			$row['reasoning_text'] = trim((string) ($row['decision_text'] ?? ''));
			$row['facts_text'] = trim((string) ($row['description'] ?? ''));
			$row['investigation_text'] = trim((string) ($row['description'] ?? ''));
			$row['history'] = $this->history($row);
			$out[] = $row;
		}
		return $out;
	}

	private function buildStats(array $rows, $seasonId, array $seasons) {
		$todayStart = strtotime(date('Y-m-d 00:00:00', getNowAsTimestamp()));
		$stats = array(
			'total' => count($rows),
			'fines' => 0,
			'fine_amount' => 0,
			'bans' => 0,
			'player_bans' => 0,
			'manager_bans' => 0,
			'match_ratings' => 0,
			'today' => 0,
			'procedures' => array(),
			'sanctions' => array(
				'fine' => array('icon' => '€', 'label' => 'Geldstrafe', 'count' => 0),
				'player_ban' => array('icon' => '■', 'label' => 'Spielersperre', 'count' => 0),
				'warning' => array('icon' => '!', 'label' => 'Verwarnung', 'count' => 0),
				'stadium_ban' => array('icon' => '⌂', 'label' => 'Stadionsperre', 'count' => 0),
				'points' => array('icon' => '-', 'label' => 'Punktabzug', 'count' => 0)
			),
			'important' => array()
		);
		foreach ($this->procedureSidebarOptions() as $key => $label) {
			$stats['procedures'][$key] = array('label' => $label, 'count' => 0);
		}
		foreach ($rows as $row) {
			$key = (string) ($row['procedure_key'] ?? 'sonstiges');
			if (!isset($stats['procedures'][$key])) {
				$key = 'sonstiges';
			}
			$stats['procedures'][$key]['count']++;
			if ((int) ($row['decision_ts'] ?? 0) >= $todayStart) {
				$stats['today']++;
			}
			if ((int) ($row['sanction_fine_eur'] ?? 0) > 0) {
				$stats['fines']++;
				$stats['fine_amount'] += (int) $row['sanction_fine_eur'];
				$stats['sanctions']['fine']['count']++;
			}
			if ((int) ($row['sanction_transfer_block_days'] ?? 0) > 0 || (int) ($row['sanction_player_remove_id'] ?? 0) > 0) {
				$stats['bans']++;
				$stats['player_bans']++;
				$stats['sanctions']['player_ban']['count']++;
			}
			if ((int) ($row['sanction_manager_ban_days'] ?? 0) > 0) {
				$stats['bans']++;
				$stats['manager_bans']++;
			}
			if (!empty($row['sanction_warning'])) {
				$stats['sanctions']['warning']['count']++;
			}
			if ((int) ($row['sanction_points'] ?? 0) > 0) {
				$stats['sanctions']['points']['count']++;
			}
			if ((string) ($row['procedure_key'] ?? '') === 'spielwertung') {
				$stats['match_ratings']++;
			}
			if (count($stats['important']) < 3) {
				$stats['important'][] = $row;
			}
		}
		$season = $this->findSeason($seasons, $seasonId);
		$stats['season_label'] = (string) ($season['label'] ?? 'Saison');
		$stats['fine_amount_label'] = $this->moneyShort($stats['fine_amount']);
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
		if (empty($seasons)) {
			$seasons[] = array('id' => 0, 'label' => 'Archiv', 'status' => 'archive', 'season_count' => 0);
		}
		return $seasons;
	}

	private function loadFederations() {
		$rows = array();
		$res = @$this->_db->connection->query("SELECT `id`,`name` FROM `federation` ORDER BY `name` ASC");
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = $row;
			}
			$res->free();
		}
		return $rows;
	}

	private function loadCompetitions() {
		$rows = array();
		$res = @$this->_db->connection->query("SELECT `id`,`name` FROM `liga` ORDER BY `name` ASC");
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = $row;
			}
			$res->free();
		}
		return $rows;
	}

	private function procedureOptions() {
		return array(
			'' => 'Alle Verfahrensarten',
			'disziplin' => 'Disziplinarverfahren',
			'beschwerde' => 'Beschwerde',
			'berufung' => 'Berufungsverfahren',
			'spielwertung' => 'Spielwertung',
			'geldstrafe' => 'Geldstrafe',
			'sperre' => 'Sperrverfahren',
			'wettbewerb' => 'Wettbewerbsverstoß',
			'sonstiges' => 'Sonstiges'
		);
	}

	private function procedureSidebarOptions() {
		return array(
			'disziplin' => 'Disziplinarverfahren',
			'beschwerde' => 'Beschwerden',
			'berufung' => 'Berufungsverfahren',
			'spielwertung' => 'Spielwertungen',
			'sonstiges' => 'Sonstige'
		);
	}

	private function classifyProcedure(array $row) {
		$text = strtolower((string) ($row['subject'] ?? '') . ' ' . (string) ($row['description'] ?? '') . ' ' . (string) ($row['decision_text'] ?? ''));
		if (strpos($text, 'beruf') !== false || strpos($text, 'einspruch') !== false) {
			return array('key' => 'berufung', 'label' => 'Berufungsverfahren', 'icon' => '↩');
		}
		if (strpos($text, 'spielwertung') !== false || strpos($text, 'wertung') !== false || strpos($text, 'nicht spielberechtigt') !== false || strpos($text, 'nichtantreten') !== false) {
			return array('key' => 'spielwertung', 'label' => 'Spielwertung', 'icon' => '🏆');
		}
		if (strpos($text, 'geldstrafe') !== false || (int) ($row['sanction_fine_eur'] ?? 0) > 0) {
			return array('key' => 'geldstrafe', 'label' => 'Geldstrafe', 'icon' => '€');
		}
		if (strpos($text, 'sperr') !== false || (int) ($row['sanction_transfer_block_days'] ?? 0) > 0 || (int) ($row['sanction_manager_ban_days'] ?? 0) > 0) {
			return array('key' => 'sperre', 'label' => 'Sperrverfahren', 'icon' => '■');
		}
		if (strpos($text, 'wettbewerb') !== false || strpos($text, 'pokal') !== false) {
			return array('key' => 'wettbewerb', 'label' => 'Wettbewerbsverstoß', 'icon' => '⚑');
		}
		if ((int) ($row['complainant_team_id'] ?? 0) > 0) {
			return array('key' => 'beschwerde', 'label' => 'Beschwerde', 'icon' => '↔');
		}
		return array('key' => 'disziplin', 'label' => 'Disziplinarverfahren', 'icon' => '⚖');
	}

	private function decisionLabel(array $row) {
		$text = strtolower((string) ($row['decision_text'] ?? ''));
		if (strpos($text, 'teilweise') !== false) return array('label' => 'Teilweise stattgegeben', 'tone' => 'gold');
		if (strpos($text, 'abgewiesen') !== false || strpos($text, 'abgelehnt') !== false) return array('label' => 'Beschwerde abgewiesen', 'tone' => 'red');
		if (strpos($text, 'aufgehoben') !== false) return array('label' => 'Urteil aufgehoben', 'tone' => 'gold');
		if (strpos($text, 'geändert') !== false || strpos($text, 'geaendert') !== false) return array('label' => 'Urteil geändert', 'tone' => 'gold');
		if (strpos($text, 'eingestellt') !== false) return array('label' => 'Verfahren eingestellt', 'tone' => 'blue');
		if (strpos($text, 'stattgegeben') !== false) return array('label' => 'Beschwerde stattgegeben', 'tone' => 'green');
		if (strpos($text, 'bestätigt') !== false || strpos($text, 'bestaetigt') !== false) return array('label' => 'Wertung bestätigt', 'tone' => 'green');
		return array('label' => 'Schuldig', 'tone' => 'green');
	}

	private function sanctionCards(array $row) {
		$cards = array();
		if ((int) ($row['sanction_fine_eur'] ?? 0) > 0) {
			$cards[] = array('icon' => '€', 'label' => 'Geldstrafe', 'value' => number_format((int) $row['sanction_fine_eur'], 0, ',', '.') . ' €');
		}
		if ((int) ($row['sanction_transfer_block_days'] ?? 0) > 0) {
			$cards[] = array('icon' => '■', 'label' => 'Spieler-/Transfersperre', 'value' => (int) $row['sanction_transfer_block_days'] . ' Tage');
		}
		if ((int) ($row['sanction_manager_ban_days'] ?? 0) > 0) {
			$cards[] = array('icon' => '■', 'label' => 'Managersperre', 'value' => (int) $row['sanction_manager_ban_days'] . ' Tage');
		}
		if ((int) ($row['sanction_points'] ?? 0) > 0) {
			$cards[] = array('icon' => '-', 'label' => 'Punktabzug', 'value' => '-' . (int) $row['sanction_points'] . ' Punkte');
		}
		if (!empty($row['sanction_competition_exclusion'])) {
			$cards[] = array('icon' => '⚑', 'label' => 'Wettbewerbsausschluss', 'value' => 'verhängt');
		}
		if (!empty($row['sanction_warning'])) {
			$cards[] = array('icon' => '!', 'label' => 'Verwarnung', 'value' => '1 Verwarnung');
		}
		if (empty($cards)) {
			$cards[] = array('icon' => '✓', 'label' => 'Sanktion', 'value' => 'Keine');
		}
		return $cards;
	}

	private function sanctionLabel(array $row) {
		$parts = array();
		foreach ($this->sanctionCards($row) as $card) {
			if ($card['value'] === 'Keine') {
				continue;
			}
			$parts[] = $card['label'] . ' ' . $card['value'];
		}
		return empty($parts) ? 'Keine' : implode(' · ', $parts);
	}

	private function history(array $row) {
		$filed = (int) ($row['filed_ts'] ?? 0);
		$decision = (int) ($row['decision_ts'] ?? 0);
		$history = array();
		if ($filed > 0) {
			$history[] = array('date' => $this->dateLabel($filed, true), 'label' => 'Verfahren registriert');
			$history[] = array('date' => $this->dateLabel($filed + 3600, true), 'label' => 'Prüfung eröffnet');
		}
		if ((int) ($row['response_deadline_ts'] ?? 0) > 0) {
			$history[] = array('date' => $this->dateLabel((int) $row['response_deadline_ts'], true), 'label' => 'Stellungnahmefrist');
		}
		if ($decision > 0) {
			$history[] = array('date' => $this->dateLabel($decision, true), 'label' => 'Urteil gefällt');
			$history[] = array('date' => $this->dateLabel($decision + (3 * 86400), true), 'label' => 'Urteil rechtskräftig');
		}
		return $history;
	}

	private function findRow(array $rows, $caseId) {
		foreach ($rows as $row) {
			if ((int) ($row['case_id'] ?? 0) === (int) $caseId) {
				return $row;
			}
		}
		return array();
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

	private function dateLabel($ts, $withTime) {
		$ts = (int) $ts;
		if ($ts < 1) {
			return '-';
		}
		return $withTime ? date('d.m.Y H:i', $ts) : date('d.m.Y', $ts);
	}

	private function moneyShort($amount) {
		$amount = (int) $amount;
		if ($amount >= 1000000) {
			return number_format($amount / 1000000, 2, ',', '.') . ' Mio. €';
		}
		return number_format($amount, 0, ',', '.') . ' €';
	}

	private function baseQuery($seasonId, $federationId, $competitionId, $procedure, $search) {
		$q = 'season_cycle_id=' . (int) $seasonId;
		if ((int) $federationId > 0) {
			$q .= '&federation_id=' . (int) $federationId;
		}
		if ((int) $competitionId > 0) {
			$q .= '&competition_id=' . (int) $competitionId;
		}
		if (strlen((string) $procedure)) {
			$q .= '&procedure=' . urlencode((string) $procedure);
		}
		if (strlen((string) $search)) {
			$q .= '&q=' . urlencode((string) $search);
		}
		return $q;
	}
}

?>
