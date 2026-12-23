<?php

class ClubCountryRankingModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return ClubWorldRankingService::isEnabled();
	}

	public function getTemplateParameters() {
		if (class_exists('ClubWorldRankingService')) {
			ClubWorldRankingService::ensureSchema($this->_db);
		}
		$seasons = array();
		$sql = "SELECT MAX(S.id) AS id, S.name AS name,
				CASE WHEN MIN(CASE WHEN S.beendet = '1' THEN 1 ELSE 0 END) = 1 THEN '1' ELSE '0' END AS beendet
			FROM saison AS S
			INNER JOIN liga AS L ON L.id = S.liga_id
			WHERE COALESCE(L.is_reserve,0) = 0
			GROUP BY S.name
			ORDER BY MAX(S.id) DESC";
		$res = @$this->_db->connection->query($sql);
		while ($res && ($row = $res->fetch_array())) {
			$seasons[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'name' => (string) ($row['name'] ?? ''),
				'beendet' => (string) ($row['beendet'] ?? '0')
			);
		}
		if ($res) {
			$res->free();
		}
		$seasonId = (int) $this->_websoccer->getRequestParameter('season_id');
		if ($seasonId < 1 && count($seasons)) {
			$seasonId = (int) $seasons[0]['id'];
		}
		$selectedSeasonName = '';
		foreach ($seasons as $s) {
			if ((int) $s['id'] === $seasonId) {
				$selectedSeasonName = (string) ($s['name'] ?? '');
				break;
			}
		}
		if ($selectedSeasonName === '' && count($seasons)) {
			$selectedSeasonName = (string) ($seasons[0]['name'] ?? '');
			$seasonId = (int) ($seasons[0]['id'] ?? 0);
		}
		$allRows = ClubWorldRankingService::getCountryRankingRowsBySeasonName($this->_db, $selectedSeasonName);

		$selectedIndex = null;
		foreach ($seasons as $index => $season) {
			if ((int) $season['id'] === $seasonId) {
				$selectedIndex = $index;
				break;
			}
		}
		$previousRows = array();
		$previousSeasonName = '';
		if ($selectedIndex !== null && isset($seasons[$selectedIndex + 1])) {
			$previousSeasonName = (string) ($seasons[$selectedIndex + 1]['name'] ?? '');
			$previousRows = ClubWorldRankingService::getCountryRankingRowsBySeasonName($this->_db, $previousSeasonName);
		}
		$previousRanks = array();
		foreach ($previousRows as $previousRow) {
			$previousRanks[(string) ($previousRow['land'] ?? '')] = (int) ($previousRow['display_rank'] ?? 0);
		}
		$showTrend = count($previousRanks) > 0;
		foreach ($allRows as &$row) {
			$land = (string) ($row['land'] ?? '');
			$currentRank = (int) ($row['display_rank'] ?? 0);
			$row['rank_delta'] = ($showTrend && isset($previousRanks[$land])) ? $previousRanks[$land] - $currentRank : 0;
			$row['had_previous_rank'] = $showTrend && isset($previousRanks[$land]);
		}
		unset($row);

		$page = max(1, (int) $this->_websoccer->getRequestParameter('cc_page'));
		$perPage = 25;
		$total = count($allRows);
		$pageCount = max(1, (int) ceil($total / $perPage));
		$page = min($page, $pageCount);
		$offset = ($page - 1) * $perPage;
		$rows = array_slice($allRows, $offset, $perPage);

		$topThree = array_slice($allRows, 0, 3);
		$leader = $allRows[0] ?? null;
		$mostWins = null;
		$bestAverage = null;
		$mostGames = null;
		$biggestClimber = null;
		$biggestFaller = null;
		foreach ($allRows as $row) {
			if ($mostWins === null || (int) $row['sum_wins'] > (int) $mostWins['sum_wins']) { $mostWins = $row; }
			if ($bestAverage === null || (float) $row['avg_pts_per_club'] > (float) $bestAverage['avg_pts_per_club']) { $bestAverage = $row; }
			if ($mostGames === null || (int) $row['sum_played'] > (int) $mostGames['sum_played']) { $mostGames = $row; }
			if (!empty($row['had_previous_rank']) && ((int) $row['rank_delta'] > 0) && ($biggestClimber === null || (int) $row['rank_delta'] > (int) $biggestClimber['rank_delta'])) { $biggestClimber = $row; }
			if (!empty($row['had_previous_rank']) && ((int) $row['rank_delta'] < 0) && ($biggestFaller === null || (int) $row['rank_delta'] < (int) $biggestFaller['rank_delta'])) { $biggestFaller = $row; }
		}

		$ownLand = '';
		$user = $this->_websoccer->getUser();
		if ($user && (int) ($user->id ?? 0) > 0) {
			$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
			if ($clubId > 0) {
				$res = @$this->_db->connection->query('SELECT L.land FROM verein AS V INNER JOIN liga AS L ON L.id = V.liga_id WHERE V.id = ' . $clubId . ' LIMIT 1');
				if ($res && ($ownRow = $res->fetch_array())) { $ownLand = (string) ($ownRow['land'] ?? ''); }
				if ($res) { $res->free(); }
			}
		}
		$ownCountry = null;
		$ownCountryPage = 1;
		foreach ($allRows as $index => $row) {
			if ($ownLand !== '' && (string) ($row['land'] ?? '') === $ownLand) {
				$ownCountry = $row;
				$ownCountryPage = (int) floor($index / $perPage) + 1;
				break;
			}
		}

		$seasonFinished = '0';
		foreach ($seasons as $season) {
			if ((int) $season['id'] === $seasonId) { $seasonFinished = (string) ($season['beendet'] ?? '0'); break; }
		}
		$seasonLabel = preg_replace('/^Saison\s+/i', '', trim($selectedSeasonName));
		return array(
			'countryRows' => $rows,
			'countryAllRows' => $allRows,
			'countryTopThree' => $topThree,
			'countryLeader' => $leader,
			'countryTotal' => $total,
			'countryCompetitionCount' => ClubWorldRankingService::getInternationalCompetitionCountBySeasonName($this->_db, $selectedSeasonName),
			'countryShowTrend' => $showTrend,
			'countryPreviousSeasonName' => $previousSeasonName,
			'countryOwn' => $ownCountry,
			'countryOwnLand' => $ownLand,
			'countryOwnPage' => $ownCountryPage,
			'countryFacts' => array('leader' => $leader, 'most_wins' => $mostWins, 'best_average' => $bestAverage, 'most_games' => $mostGames, 'climber' => $biggestClimber, 'faller' => $biggestFaller),
			'countryPagination' => array('page' => $page, 'pages' => $pageCount, 'per_page' => $perPage, 'total' => $total, 'from' => $total > 0 ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total)),
			'seasonId' => $seasonId,
			'seasonName' => $selectedSeasonName,
			'seasonLabel' => $seasonLabel,
			'seasonFinished' => $seasonFinished,
			'seasons' => $seasons,
		);
	}
}
