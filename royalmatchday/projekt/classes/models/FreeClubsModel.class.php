<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it 
  and/or modify it under the terms of the 
  GNU Lesser General Public License 
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. 
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public 
  License along with OpenWebSoccer-Sim.  
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Provides teams without manager.
 */
class FreeClubsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	
	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		if (!class_exists('ClubTakeoverApplicationService')) {
			$svc = __DIR__ . '/../services/ClubTakeoverApplicationService.class.php';
			if (is_file($svc)) {
				require_once $svc;
			}
		}
		if (class_exists('ClubTakeoverApplicationService')) {
			ClubTakeoverApplicationService::ensureSchema($this->_db);
		}
		$selectedCountry = trim((string) $this->_websoccer->getRequestParameter('country'));
		$selectedLeagueId = (int) $this->_websoccer->getRequestParameter('league');
		$selectedFederation = trim((string) $this->_websoccer->getRequestParameter('federation'));
		$user = $this->_websoccer->getUser();
		$userId = ($user && isset($user->id)) ? (int) $user->id : 0;
		$maxTeamsPerUser = max(1, (int) getConfig('max_number_teams_per_user'));
		$userTeamCount = $userId > 0 ? $this->_countUserClubs($userId) : 0;

		$countries = array();
		$nationalteams = array();
		try {
			$countries = TeamsDataService::getTeamsWithoutUser($this->_websoccer, $this->_db);
			$this->_enrichFreeClubs($countries, $userId);
		} catch (Throwable $e) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, 'Freie Vereine', 'Daten konnten nicht vollständig geladen werden (Ligen).'));
		}
		try {
			$nationalteams = TeamsDataService::getNationalTeamsWithoutUser($this->_websoccer, $this->_db);
			$this->_enrichNationalTeams($nationalteams, $userId);
		} catch (Throwable $e) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, 'Freie Vereine', 'Daten konnten nicht vollständig geladen werden (Nationalteams).'));
		}
		$leagueTotals = $this->_getLeagueTeamTotals();

		$countryCards = array();
		foreach ($countries as $countryCode => $clubs) {
			$leagueMap = array();
			foreach ($clubs as $club) {
				$lid = (int) ($club['league_id'] ?? 0);
				if (!isset($leagueMap[$lid])) {
					$leagueMap[$lid] = array(
						'league_id' => $lid,
						'league_name' => (string) ($club['league_name'] ?? ''),
						'country_code' => (string) $countryCode,
						'league_logo' => (string) ($club['league_logo'] ?? ''),
						'free_count' => 0,
						'direct_count' => 0,
						'application_count' => 0,
						'locked_count' => 0,
						'total_count' => isset($leagueTotals[$lid]) ? (int) $leagueTotals[$lid] : 0
					);
				}
				$leagueMap[$lid]['free_count']++;
				$mode = (string) ($club['availability_mode'] ?? 'direct');
				if ($mode === 'application') {
					$leagueMap[$lid]['application_count']++;
				} elseif ($mode === 'locked') {
					$leagueMap[$lid]['locked_count']++;
				} else {
					$leagueMap[$lid]['direct_count']++;
				}
			}
			$leagues = array_values($leagueMap);
			usort($leagues, array($this, '_compareLeagueRowsByTierThenName'));
			foreach ($leagues as &$leagueRow) {
				$leagueRow['fill_status'] = $this->_computeFillStatus((int) $leagueRow['free_count'], (int) $leagueRow['total_count']);
			}
			unset($leagueRow);
			$countryCards[] = array(
				'country_code' => (string) $countryCode,
				'free_count' => count($clubs),
				'direct_count' => $this->_countByAvailability($clubs, 'direct'),
				'application_count' => $this->_countByAvailability($clubs, 'application'),
				'locked_count' => $this->_countByAvailability($clubs, 'locked'),
				'league_count' => count($leagues),
				'leagues' => $leagues
			);
		}

		usort($countryCards, function($a, $b) {
			return strcmp((string) $a['country_code'], (string) $b['country_code']);
		});

		$detailLeagueRows = array();
		if (strlen($selectedCountry)) {
			$clubs = isset($countries[$selectedCountry]) ? $countries[$selectedCountry] : array();
			foreach ($clubs as $club) {
				$leagueId = (int) ($club['league_id'] ?? 0);
				if ($selectedLeagueId > 0 && $leagueId !== $selectedLeagueId) {
					continue;
				}
				try {
					$club['table_rank'] = TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, (int) $club['team_id']);
				} catch (Throwable $e) {
					$club['table_rank'] = 0;
				}
				if (!isset($detailLeagueRows[$leagueId])) {
					$detailLeagueRows[$leagueId] = array(
						'league_id' => $leagueId,
						'league_name' => (string) ($club['league_name'] ?? ''),
						'country_code' => (string) $selectedCountry,
						'free_count' => 0,
						'direct_count' => 0,
						'application_count' => 0,
						'locked_count' => 0,
						'clubs' => array()
					);
				}
				$detailLeagueRows[$leagueId]['free_count']++;
				$mode = (string) ($club['availability_mode'] ?? 'direct');
				if ($mode === 'application') {
					$detailLeagueRows[$leagueId]['application_count']++;
				} elseif ($mode === 'locked') {
					$detailLeagueRows[$leagueId]['locked_count']++;
				} else {
					$detailLeagueRows[$leagueId]['direct_count']++;
				}
				$detailLeagueRows[$leagueId]['clubs'][] = $club;
			}
			$detailLeagueRows = array_values($detailLeagueRows);
			usort($detailLeagueRows, array($this, '_compareLeagueRowsByTierThenName'));
		}

		$federationCards = array();
		foreach ($nationalteams as $fedCode => $teams) {
			$federationCards[] = array(
				'code' => (string) $fedCode,
				'name' => isset($teams[0]['continental_name']) ? (string) $teams[0]['continental_name'] : (string) $fedCode,
				'free_count' => count($teams),
				'direct_count' => $this->_countByAvailability($teams, 'direct'),
				'application_count' => $this->_countByAvailability($teams, 'application'),
				'locked_count' => $this->_countByAvailability($teams, 'locked'),
			);
		}
		usort($federationCards, function($a, $b) {
			return strcmp((string) $a['name'], (string) $b['name']);
		});

		$selectedFederationTeams = array();
		if (strlen($selectedFederation) && isset($nationalteams[$selectedFederation])) {
			$selectedFederationTeams = $nationalteams[$selectedFederation];
			usort($selectedFederationTeams, function($a, $b) {
				return strcmp((string) ($a['team_name'] ?? ''), (string) ($b['team_name'] ?? ''));
			});
		}

		return array(
			"countries" => $countries,
			"nationalteams" => $nationalteams,
			"countrycards" => $countryCards,
			"selectedCountry" => $selectedCountry,
			"selectedLeagueId" => $selectedLeagueId,
			"detailLeagues" => $detailLeagueRows,
			"federationCards" => $federationCards,
			"selectedFederation" => $selectedFederation,
			"selectedFederationTeams" => $selectedFederationTeams,
			"userTeamCount" => $userTeamCount,
			"maxTeamsPerUser" => $maxTeamsPerUser,
			"canChooseFirstTeam" => $userId > 0 && $userTeamCount < 1,
			"canChooseAdditionalTeam" => $userId > 0 && $userTeamCount > 0 && $userTeamCount < $maxTeamsPerUser,
			"myApplications" => ($userId > 0 && class_exists('ClubTakeoverApplicationService')) ? ClubTakeoverApplicationService::listUserApplications($this->_db, $userId) : array()
		);
	}

	private function _countUserClubs($userId) {
		$res = $this->_db->querySelect('COUNT(*) AS cnt', 'verein', 'user_id = %d AND status = 1', (int) $userId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['cnt'] ?? 0);
	}

	private function _enrichFreeClubs(&$countries, $userId) {
		foreach ($countries as $countryCode => &$clubs) {
			foreach ($clubs as &$club) {
				$marketValue = max(0, (int) ($club['squad_marketvalue'] ?? 0));
				$budget = max(0, (int) ($club['team_budget'] ?? 0));
				$strength = max(0, (int) ($club['team_strength'] ?? 0));
				$stadium = (int) ($club['stadium_p_steh'] ?? 0) + (int) ($club['stadium_p_sitz'] ?? 0)
					+ (int) ($club['stadium_p_haupt_steh'] ?? 0) + (int) ($club['stadium_p_haupt_sitz'] ?? 0)
					+ (int) ($club['stadium_p_vip'] ?? 0);
				$fans = max(0, (int) ($club['team_total_matches'] ?? 0) * 650 + $strength * 140 + (int) floor($stadium * 0.35));
				$clubClass = $this->_calculateAttractiveness($marketValue, $strength);
				$club['club_value'] = $budget + $marketValue + ($strength * 1000000);
				$club['squad_marketvalue'] = $marketValue;
				$club['stadium_capacity'] = $stadium;
				$club['fans_estimated'] = $fans;
				$club['attractiveness'] = (int) $clubClass['stars'];
				$club['club_class_score'] = (int) $clubClass['score'];
				$club['club_class_label'] = $this->_clubClassLabel((int) $clubClass['stars']);
				$club['club_class_reason'] = 'Klassenwert ' . (int) $clubClass['score'] . '/100: Kaderstärke ' . $strength . ' (45 %) und Kader-Marktwert ' . number_format($marketValue, 0, ',', '.') . ' € (55 %).';
				$club['squad_avg_age'] = round((float) ($club['squad_avg_age'] ?? 0), 1);
				if (class_exists('ClubTakeoverApplicationService')) {
					$availability = ClubTakeoverApplicationService::getAvailability($this->_db, $club, $marketValue, $userId);
				} else {
					$availability = array('mode' => 'direct', 'is_direct' => true, 'requires_application' => false, 'is_locked' => false, 'deadline_label' => '', 'pending_by_user' => false);
				}
				$club['availability'] = $availability;
				$club['availability_mode'] = (string) ($availability['mode'] ?? 'direct');
				$club['application_deadline_label'] = (string) ($availability['deadline_label'] ?? '');
				$club['pending_by_user'] = !empty($availability['pending_by_user']);
			}
			unset($club);
		}
		unset($clubs);
	}

	private function _countByAvailability($clubs, $mode) {
		$count = 0;
		foreach ($clubs as $club) {
			if ((string) ($club['availability_mode'] ?? 'direct') === $mode) {
				$count++;
			}
		}
		return $count;
	}

	private function _enrichNationalTeams(&$nationalteams, $userId) {
		foreach ($nationalteams as &$teams) {
			foreach ($teams as &$team) {
				$team['nationalteam'] = '1';
				$availability = class_exists('ClubTakeoverApplicationService')
					? ClubTakeoverApplicationService::getAvailability($this->_db, $team, 0, $userId)
					: array('mode' => 'direct', 'deadline_label' => '', 'pending_by_user' => false);
				$team['availability'] = $availability;
				$team['availability_mode'] = (string) ($availability['mode'] ?? 'direct');
				$team['application_deadline_label'] = (string) ($availability['deadline_label'] ?? '');
				$team['pending_by_user'] = !empty($availability['pending_by_user']);
			}
			unset($team);
		}
		unset($teams);
	}

	private function _calculateAttractiveness($marketValue, $strength) {
		// Der Marktwert wird logarithmisch gewertet: Der Unterschied zwischen
		// 10 und 40 Mio. bleibt sichtbar, während sich Spitzenwerte oberhalb
		// von 250 Mio. nicht gegenseitig unverhältnismäßig überholen.
		$marketValue = max(0, (int) $marketValue);
		$strength = max(0, min(100, (int) $strength));
		$marketScore = min(100, max(0, (int) round((log(1 + ($marketValue / 1000000)) / log(251)) * 100)));
		$strengthScore = min(100, max(0, (int) round((($strength - 45) / 40) * 100)));
		$score = min(100, max(0, (int) round(($marketScore * 0.55) + ($strengthScore * 0.45))));

		if ($score >= 85) $stars = 5;
		elseif ($score >= 70) $stars = 4;
		elseif ($score >= 55) $stars = 3;
		elseif ($score >= 35) $stars = 2;
		else $stars = 1;

		return array('stars' => $stars, 'score' => $score);
	}

	private function _clubClassLabel($stars) {
		$stars = (int) $stars;
		if ($stars >= 5) return 'Weltklasse';
		if ($stars >= 4) return 'Topverein';
		if ($stars >= 3) return 'Ambitioniert';
		if ($stars >= 2) return 'Aufbauverein';
		return 'Underdog';
	}

	private function _getLeagueTeamTotals() {
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($this->_db);
		}
		$sql = "SELECT V.liga_id, COUNT(*) AS cnt FROM verein AS V INNER JOIN liga AS L ON L.id = V.liga_id WHERE V.nationalteam != '1' AND V.is_reserve != 1 AND V.status = 1";
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($this->_websoccer)) {
			$sql .= " AND " . LeagueVisibilityService::publicLeagueWhere('L');
		}
		$sql .= " GROUP BY V.liga_id";
		$res = $this->_db->executeQuery($sql);
		$out = array();
		while ($row = $res->fetch_array()) {
			$out[(int) ($row['liga_id'] ?? 0)] = (int) ($row['cnt'] ?? 0);
		}
		$res->free();
		return $out;
	}

	private function _computeFillStatus($freeCount, $totalCount) {
		$freeCount = max(0, (int) $freeCount);
		$totalCount = max(1, (int) $totalCount);
		$ratio = $freeCount / $totalCount;
		if ($ratio <= 0.10) {
			return array('key' => 'full', 'label_class' => 'success');
		}
		if ($ratio <= 0.30) {
			return array('key' => 'medium', 'label_class' => 'warning');
		}
		return array('key' => 'empty', 'label_class' => 'important');
	}

	private function _compareLeagueRowsByTierThenName($a, $b) {
		$nameA = (string) ($a['league_name'] ?? '');
		$nameB = (string) ($b['league_name'] ?? '');
		$countryA = (string) ($a['country_code'] ?? '');
		$countryB = (string) ($b['country_code'] ?? '');
		$tierA = $this->_detectLeagueTier($nameA, $countryA);
		$tierB = $this->_detectLeagueTier($nameB, $countryB);
		if ($tierA !== $tierB) {
			return ($tierA < $tierB) ? -1 : 1;
		}
		return strcmp($nameA, $nameB);
	}

	private function _detectLeagueTier($leagueName, $countryCode = '') {
		$name = trim((string) $leagueName);
		if ($name === '') {
			return 99;
		}
		$country = function_exists('mb_strtolower') ? mb_strtolower((string) $countryCode, 'UTF-8') : strtolower((string) $countryCode);
		$lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
		// Country-specific hard rules (fixes: England, Türkei)
		if ($country === 'england') {
			if (strpos($lower, 'premier league') !== false) return 1;
			if (strpos($lower, 'championship') !== false) return 2;
			if (strpos($lower, 'league one') !== false) return 3;
			if (strpos($lower, 'league two') !== false) return 4;
		}
		if ($country === 'tuerkei' || $country === 'türkei') {
			if (strpos($lower, 'super lig') !== false || strpos($lower, 'süper lig') !== false) return 1;
			if (preg_match('/^\s*1\.\s*lig\s*$/u', $lower)) return 2;
		}
		if (preg_match('/^\s*([0-9]{1,2})\s*[\.\-]/u', $name, $m)) {
			return max(1, (int) $m[1]);
		}
		// obvious second/third tier labels without leading numbers
		if (preg_match('/\b(ii|2\.?|second|segunda|serie b|ligue 2|2 lig|2\. lig|2nd)\b/u', $lower)) {
			return 2;
		}
		if (preg_match('/\b(iii|3\.?|third|tercera|serie c|liga 3|3 lig|3\. lig|3rd)\b/u', $lower)) {
			return 3;
		}
		// default: treat as top division (e.g. Premier League, Süper Lig)
		return 1;
	}
	
}

?>
