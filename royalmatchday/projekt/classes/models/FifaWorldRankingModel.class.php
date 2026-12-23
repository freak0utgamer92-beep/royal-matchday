<?php

/**
 * Eigenständige FIFA-Weltrangliste für A-Nationalmannschaften.
 * Die Berechnung bleibt vollständig im NationalTeamTournamentService; dieses
 * Model bereitet Ranking, Filter, Fakten und Pagination für die neue UI auf.
 */
class FifaWorldRankingModel implements IModel {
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
		NationalTeamTournamentService::ensureSchema($this->_db);
		NationalTeamTournamentService::refreshRankings($this->_db);

		$confederation = strtoupper(trim((string) $this->_websoccer->getRequestParameter('confederation')));
		$search = trim((string) $this->_websoccer->getRequestParameter('q'));
		$page = max(1, (int) $this->_websoccer->getRequestParameter('fifa_page'));
		$perPage = 25;
		$allRows = $this->_loadRankingRows();
		$streaks = $this->_loadCurrentWinningStreaks();
		$confederations = array();
		$latestUpdate = 0;

		foreach ($allRows as $index => &$row) {
			$row['display_rank'] = $index + 1;
			$row['goal_difference'] = (int) $row['gf'] - (int) $row['ga'];
			$row['rank_delta'] = (int) ($row['rank_delta'] ?? 0);
			$row['winning_streak'] = (int) ($streaks[(int) $row['team_id']] ?? 0);
			$row['confederation'] = strtoupper(trim((string) ($row['confederation'] ?? '')));
			if ($row['confederation'] !== '') $confederations[$row['confederation']] = true;
			$latestUpdate = max($latestUpdate, (int) ($row['updated_at'] ?? 0));
		}
		unset($row);
		$confederations = array_keys($confederations);
		sort($confederations, SORT_STRING);

		$filtered = array();
		foreach ($allRows as $row) {
			if ($confederation !== '' && (string) $row['confederation'] !== $confederation) continue;
			if ($search !== '') {
				$name = (string) ($row['team_name'] ?? '');
				$found = function_exists('mb_stripos') ? mb_stripos($name, $search, 0, 'UTF-8') : stripos($name, $search);
				if ($found === false) continue;
			}
			$filtered[] = $row;
		}

		$total = count($filtered);
		$pages = max(1, (int) ceil($total / $perPage));
		$page = min($page, $pages);
		$offset = ($page - 1) * $perPage;
		$rows = array_slice($filtered, $offset, $perPage);

		$ownTeamId = 0;
		$user = $this->_websoccer->getUser();
		if ($user && (int) ($user->id ?? 0) > 0 && class_exists('NationalteamsDataService')) {
			$ownTeamId = (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, 'first');
		}
		$ownTeam = null;
		$ownTeamPage = 1;
		foreach ($allRows as $index => $row) {
			if ((int) $row['team_id'] === $ownTeamId) {
				$ownTeam = $row;
				$ownTeamPage = (int) floor($index / $perPage) + 1;
				break;
			}
		}

		$facts = array('climber'=>null, 'faller'=>null, 'best_streak'=>null, 'most_goals'=>null, 'best_defense'=>null);
		foreach ($allRows as $row) {
			if ($facts['climber'] === null || (int) $row['rank_delta'] > (int) $facts['climber']['rank_delta']) $facts['climber'] = $row;
			if ($facts['faller'] === null || (int) $row['rank_delta'] < (int) $facts['faller']['rank_delta']) $facts['faller'] = $row;
			if ($facts['best_streak'] === null || (int) $row['winning_streak'] > (int) $facts['best_streak']['winning_streak']) $facts['best_streak'] = $row;
			if ($facts['most_goals'] === null || (int) $row['gf'] > (int) $facts['most_goals']['gf']) $facts['most_goals'] = $row;
			if ((int) $row['matches'] > 0 && ($facts['best_defense'] === null || (int) $row['ga'] < (int) $facts['best_defense']['ga'])) $facts['best_defense'] = $row;
		}

		$nextMatchTs = $this->_getNextNationalMatchTimestamp();
		return array(
			'fifaRows' => $rows,
			'fifaTopThree' => array_slice($allRows, 0, 3),
			'fifaTotalTeams' => count($allRows),
			'fifaConfederations' => $confederations,
			'fifaConfederationFilter' => $confederation,
			'fifaSearchFilter' => $search,
			'fifaLatestUpdate' => $latestUpdate,
			'fifaLatestUpdateLabel' => $latestUpdate > 0 ? date('d.m.Y, H:i', $latestUpdate) : 'Noch keine Wertung',
			'fifaNextUpdateLabel' => $nextMatchTs > 0 ? date('d.m.Y, H:i', $nextMatchTs) : 'Nach nächstem Spiel',
			'fifaPagination' => array(
				'page'=>$page, 'pages'=>$pages, 'per_page'=>$perPage, 'total'=>$total,
				'from'=>$total > 0 ? $offset + 1 : 0, 'to'=>min($offset + $perPage, $total)
			),
			'fifaOwnTeam' => $ownTeam,
			'fifaOwnTeamId' => $ownTeamId,
			'fifaOwnTeamPage' => $ownTeamPage,
			'fifaFacts' => $facts
		);
	}

	private function _loadRankingRows() {
		$hasFederations = $this->_tableExists('nationalteam_country') && $this->_tableExists('federation_country') && $this->_tableExists('federation');
		$joins = '';
		$countryFields = "V.name AS country_name,'' AS confederation";
		if ($hasFederations) {
			$joins = " LEFT JOIN nationalteam_country AS NC ON NC.team_id=R.team_id AND NC.age_category='senior'"
				. " LEFT JOIN federation_country AS FC ON FC.id=NC.country_id"
				. " LEFT JOIN federation AS CF ON CF.id=FC.continental_federation_id";
			$countryFields = "COALESCE(FC.name,V.name) AS country_name,COALESCE(CF.code,'') AS confederation";
		}
		$sql = "SELECT R.team_id,R.points,R.matches,R.wins,R.draws,R.losses,R.gf,R.ga,R.updated_at,"
			. "V.name AS team_name,COALESCE(V.kurz,'') AS country_code,COALESCE(V.bild,'') AS team_picture,"
			. $countryFields . ",COALESCE((SELECT (H.old_rank-H.new_rank) FROM nationalteam_ranking_history H "
			. "WHERE H.team_id=R.team_id AND H.old_rank>0 AND H.new_rank>0 ORDER BY H.created_at DESC,H.id DESC LIMIT 1),0) AS rank_delta "
			. "FROM nationalteam_ranking R INNER JOIN verein V ON V.id=R.team_id" . $joins
			. " WHERE V.nationalteam='1' AND V.status='1' AND V.name NOT LIKE '% U19'"
			. " ORDER BY R.points DESC,(R.gf-R.ga) DESC,R.gf DESC,V.name ASC";
		$result = @$this->_db->connection->query($sql);
		$rows = array();
		if ($result) {
			while ($row = $result->fetch_assoc()) $rows[] = $row;
			$result->free();
		}
		return $rows;
	}

	private function _loadCurrentWinningStreaks() {
		$sql = "SELECT M.id,M.datum,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.winner_team_id "
			. "FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein "
			. "WHERE M.berechnet='1' AND H.nationalteam='1' AND G.nationalteam='1' "
			. "AND H.name NOT LIKE '% U19' AND G.name NOT LIKE '% U19' ORDER BY M.datum DESC,M.id DESC LIMIT 100000";
		$result = @$this->_db->connection->query($sql);
		$streaks = array();
		$active = array();
		if (!$result) return $streaks;
		while ($match = $result->fetch_assoc()) {
			$home = (int) $match['home_verein']; $away = (int) $match['gast_verein'];
			$winner = (int) ($match['winner_team_id'] ?? 0);
			if ($winner < 1) {
				if ((int) $match['home_tore'] > (int) $match['gast_tore']) $winner = $home;
				elseif ((int) $match['gast_tore'] > (int) $match['home_tore']) $winner = $away;
			}
			foreach (array($home,$away) as $teamId) {
				if (!array_key_exists($teamId, $active)) $active[$teamId] = true;
				if (!$active[$teamId]) continue;
				if ($winner === $teamId) $streaks[$teamId] = (int) ($streaks[$teamId] ?? 0) + 1;
				else $active[$teamId] = false;
			}
		}
		$result->free();
		return $streaks;
	}

	private function _getNextNationalMatchTimestamp() {
		$now = (int) getNowAsTimestamp();
		$sql = "SELECT MIN(M.datum) AS next_ts FROM spiel M INNER JOIN verein H ON H.id=M.home_verein "
			. "INNER JOIN verein G ON G.id=M.gast_verein WHERE M.berechnet!='1' AND M.datum>" . $now
			. " AND H.nationalteam='1' AND G.nationalteam='1' AND H.name NOT LIKE '% U19' AND G.name NOT LIKE '% U19'";
		$result = @$this->_db->connection->query($sql);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		return (int) ($row['next_ts'] ?? 0);
	}

	private function _tableExists($table) {
		$table = preg_replace('/[^a-zA-Z0-9_]+/', '', (string) $table);
		$result = @$this->_db->connection->query("SHOW TABLES LIKE '" . $this->_db->connection->escape_string($table) . "'");
		$exists = ($result && (int) $result->num_rows > 0);
		if ($result) $result->free();
		return $exists;
	}
}

?>
