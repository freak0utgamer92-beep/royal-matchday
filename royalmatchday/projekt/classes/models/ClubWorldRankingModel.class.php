<?php

class ClubWorldRankingModel implements IModel {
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
		if ($this->_websoccer->getRequestParameter('ranking') === 'leagues') {
			require_once BASE_FOLDER.'/classes/services/LeagueReputationService.class.php';
			return ['wrMode'=>'leagues','wrLeagueRows'=>LeagueReputationService::ranking($this->_db)];
		}
		$country = trim((string) $this->_websoccer->getRequestParameter('country'));
		$search = trim((string) $this->_websoccer->getRequestParameter('q'));
		$page = max(1, (int) $this->_websoccer->getRequestParameter('wr_page'));
		$perPage = 25;
		$allRows = ClubWorldRankingService::getWorldRankingRows($this->_db, '');
		$lands = ClubWorldRankingService::getDistinctLandsForFilter($this->_db);

		$filteredRows = array();
		foreach ($allRows as $row) {
			if ($country !== '' && (string) ($row['land'] ?? '') !== $country) {
				continue;
			}
			if ($search !== '' && mb_stripos((string) ($row['club_name'] ?? ''), $search, 0, 'UTF-8') === false) {
				continue;
			}
			$filteredRows[] = $row;
		}
		$filteredCount = count($filteredRows);
		$pageCount = max(1, (int) ceil($filteredCount / $perPage));
		$page = min($page, $pageCount);
		$offset = ($page - 1) * $perPage;
		$rows = array_slice($filteredRows, $offset, $perPage);

		$visibleIds = array();
		foreach ($rows as $row) {
			$visibleIds[] = (int) ($row['club_id'] ?? 0);
		}
		$forms = ClubWorldRankingService::getRecentFormByClubIds($this->_db, $visibleIds);
		foreach ($rows as &$row) {
			$clubId = (int) ($row['club_id'] ?? 0);
			$row['form'] = $forms[$clubId] ?? array();
		}
		unset($row);

		$topThree = array_slice($allRows, 0, 3);
		$biggestClimber = null;
		$biggestFaller = null;
		$mostGoals = null;
		$bestGoalDifference = null;
		$latestUpdate = 0;
		foreach ($allRows as $row) {
			$delta = (int) ($row['rank_delta'] ?? 0);
			$goalDifference = (int) ($row['goals_for'] ?? 0) - (int) ($row['goals_against'] ?? 0);
			if ($biggestClimber === null || $delta > (int) ($biggestClimber['rank_delta'] ?? 0)) {
				$biggestClimber = $row;
			}
			if ($biggestFaller === null || $delta < (int) ($biggestFaller['rank_delta'] ?? 0)) {
				$biggestFaller = $row;
			}
			if ($mostGoals === null || (int) ($row['goals_for'] ?? 0) > (int) ($mostGoals['goals_for'] ?? 0)) {
				$mostGoals = $row;
			}
			if ($bestGoalDifference === null || $goalDifference > (int) ($bestGoalDifference['goal_difference'] ?? PHP_INT_MIN)) {
				$bestGoalDifference = $row;
				$bestGoalDifference['goal_difference'] = $goalDifference;
			}
			$latestUpdate = max($latestUpdate, (int) ($row['updated_ts'] ?? 0));
		}

		$ownClub = null;
		$ownClubPage = 1;
		$user = $this->_websoccer->getUser();
		$ownClubId = 0;
		if ($user && (int) ($user->id ?? 0) > 0) {
			$ownClubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		}
		foreach ($allRows as $index => $row) {
			if ((int) ($row['club_id'] ?? 0) === $ownClubId) {
				$ownClub = $row;
				$ownClubPage = (int) floor($index / $perPage) + 1;
				break;
			}
		}

		$pagination = array(
			'page' => $page,
			'pages' => $pageCount,
			'per_page' => $perPage,
			'total' => $filteredCount,
			'from' => $filteredCount > 0 ? $offset + 1 : 0,
			'to' => min($offset + $perPage, $filteredCount),
		);
		return array(
			'rankingRows' => $rows,
			'countryFilter' => $country,
			'searchFilter' => $search,
			'landOptions' => $lands,
			'wrTopThree' => $topThree,
			'wrTotalClubs' => count($allRows),
			'wrTotalCountries' => count($lands),
			'wrSeasonLabel' => ClubWorldRankingService::getCurrentSeasonLabel($this->_db),
			'wrLatestUpdate' => $latestUpdate,
			'wrPagination' => $pagination,
			'wrOwnClub' => $ownClub,
			'wrOwnClubId' => $ownClubId,
			'wrOwnClubPage' => $ownClubPage,
			'wrFacts' => array(
				'climber' => $biggestClimber,
				'faller' => $biggestFaller,
				'most_goals' => $mostGoals,
				'best_goal_difference' => $bestGoalDifference,
			),
		);
	}
}
