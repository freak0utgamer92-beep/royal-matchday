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
 * Provides all youth matches of the user's team.
 */
class YouthMatchesModel implements IModel {

	/** @var string GET-Wert für Jugendligen ohne Land in der DB */
	const LAND_SENTINEL_EMPTY = '__YL_EMPTY__';

	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig("youth_enabled");
	}

	/**
	 * Vereine einer Jugendliga/Saison (Mitgliedschaft, sonst aus Spielplan).
	 *
	 * @return array<int,int> verein_id
	 */
	private function _getYouthLeagueTeamIdsForSeason($leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return array();
		}
		$ids = YouthLeagueDataService::getLeagueTeamIds($this->_db, $leagueId, $seasonId);
		if (count($ids) > 0) {
			return $ids;
		}
		$tset = array();
		$where = 'youth_league_match = 1 AND youth_league_id = ' . $leagueId . ' AND youth_saison_id = ' . $seasonId;
		$r = $this->_db->querySelect('DISTINCT home_team_id AS tid', 'youthmatch', $where, array(), 500);
		while ($r && ($row = $r->fetch_array())) {
			$tset[(int) ($row['tid'] ?? 0)] = TRUE;
		}
		if ($r) {
			$r->free();
		}
		$r = $this->_db->querySelect('DISTINCT guest_team_id AS tid', 'youthmatch', $where, array(), 500);
		while ($r && ($row = $r->fetch_array())) {
			$tset[(int) ($row['tid'] ?? 0)] = TRUE;
		}
		if ($r) {
			$r->free();
		}
		unset($tset[0]);
		return array_keys($tset);
	}

	/**
	 * @param array<int,array<string,mixed>> $allLeagues
	 * @return array<int,array{id:int,name:string,land:string}>
	 */
	private function _leaguesForLand(array $allLeagues, $landKey) {
		$out = array();
		foreach ($allLeagues as $L) {
			$lLand = isset($L['land_key']) ? (string) $L['land_key'] : '';
			if ($lLand === (string) $landKey) {
				$out[] = $L;
			}
		}
		return $out;
	}

	public function getTemplateParameters() {

		$userClubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$leagueOnly = ((int) $this->_websoccer->getRequestParameter('league_only') === 1);
		$seasonId = (int) $this->_websoccer->getRequestParameter('season_id');
		$currentOnly = ($this->_websoccer->getRequestParameter('current_only') === NULL)
			? 1
			: (int) $this->_websoccer->getRequestParameter('current_only');

		$matchFilter = strtolower(trim((string) $this->_websoccer->getRequestParameter('match_filter')));
		$venueFilter = strtolower(trim((string) $this->_websoccer->getRequestParameter('venue_filter')));
		if ($matchFilter === 'home' || $matchFilter === 'away') {
			$venueFilter = $matchFilter;
			$matchFilter = 'all';
		}
		$allowedFilter = array('all', 'league', 'friendly');
		if (!in_array($matchFilter, $allowedFilter, TRUE)) {
			$matchFilter = 'all';
		}
		if (!in_array($venueFilter, array('all', 'home', 'away'), TRUE)) {
			$venueFilter = 'all';
		}
		if ($leagueOnly) {
			$matchFilter = 'league';
		}

		// Default: show only current youth season (prevents "50+ matches" confusion across multiple seasons).
		if ($currentOnly === 1 && $seasonId < 1) {
			$r = $this->_db->querySelect(
				'MAX(youth_saison_id) AS sid',
				'youthmatch',
				'(home_team_id = %d OR guest_team_id = %d) AND youth_league_match = 1',
				array($userClubId, $userClubId),
				1
			);
			$row = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			$seasonId = (int) ($row['sid'] ?? 0);
		}

		$allLeagues = array();
		$rAll = $this->_db->querySelect('id, land, name', 'youth_league', '1 = 1 ORDER BY land ASC, name ASC', array(), 800);
		while ($rAll && ($lr = $rAll->fetch_array())) {
			$rawLand = isset($lr['land']) ? trim((string) $lr['land']) : '';
			$allLeagues[] = array(
				'id' => (int) ($lr['id'] ?? 0),
				'name' => (string) ($lr['name'] ?? ''),
				'land_key' => ($rawLand === '') ? self::LAND_SENTINEL_EMPTY : $rawLand,
			);
		}
		if ($rAll) {
			$rAll->free();
		}

		$countryKeys = array();
		foreach ($allLeagues as $L) {
			$countryKeys[$L['land_key']] = TRUE;
		}
		$countryList = array_keys($countryKeys);
		$hasEmptyLand = in_array(self::LAND_SENTINEL_EMPTY, $countryList, TRUE);
		$countryList = array_values(array_filter($countryList, function ($c) {
			return $c !== self::LAND_SENTINEL_EMPTY;
		}));
		sort($countryList, SORT_STRING);
		if ($hasEmptyLand) {
			$countryList[] = self::LAND_SENTINEL_EMPTY;
		}

		$primaryCtx = YouthMatchesDataService::getPrimaryYouthLeagueSeasonContext($this->_db, $userClubId);

		$defaultLeagueId = (int) ($primaryCtx['league_id'] ?? 0);
		if ($defaultLeagueId < 1 && count($allLeagues) > 0) {
			$rx = $this->_db->querySelect(
				'youth_league_id AS lid',
				'youthmatch',
				'(home_team_id = %d OR guest_team_id = %d) AND youth_league_match = 1 ORDER BY youth_saison_id DESC, matchdate DESC',
				array($userClubId, $userClubId),
				1
			);
			$xr = $rx ? $rx->fetch_array() : null;
			if ($rx) {
				$rx->free();
			}
			$defaultLeagueId = (int) ($xr['lid'] ?? 0);
		}
		if ($defaultLeagueId < 1 && count($allLeagues) > 0) {
			$defaultLeagueId = (int) ($allLeagues[0]['id'] ?? 0);
		}

		$defaultLandKey = self::LAND_SENTINEL_EMPTY;
		foreach ($allLeagues as $L) {
			if ((int) ($L['id'] ?? 0) === $defaultLeagueId) {
				$defaultLandKey = (string) $L['land_key'];
				break;
			}
		}

		$reqLand = trim((string) $this->_websoccer->getRequestParameter('youth_land'));
		if ($reqLand === '' || !in_array($reqLand, $countryList, TRUE)) {
			$reqLand = $defaultLandKey;
			if ($reqLand === '' || !in_array($reqLand, $countryList, TRUE)) {
				$reqLand = count($countryList) ? $countryList[0] : self::LAND_SENTINEL_EMPTY;
			}
		}

		$leaguesInLand = $this->_leaguesForLand($allLeagues, $reqLand);
		if (count($leaguesInLand) < 1 && count($allLeagues) > 0) {
			$reqLand = (string) $allLeagues[0]['land_key'];
			$leaguesInLand = $this->_leaguesForLand($allLeagues, $reqLand);
		}

		$reqLeagueId = (int) $this->_websoccer->getRequestParameter('youth_league_id');
		$validLeagueIds = array();
		foreach ($leaguesInLand as $L) {
			$validLeagueIds[(int) $L['id']] = TRUE;
		}
		if ($reqLeagueId < 1 || !isset($validLeagueIds[$reqLeagueId])) {
			if ($defaultLeagueId > 0 && isset($validLeagueIds[$defaultLeagueId])) {
				$reqLeagueId = $defaultLeagueId;
			} elseif (count($leaguesInLand) > 0) {
				$reqLeagueId = (int) $leaguesInLand[0]['id'];
			} else {
				$reqLeagueId = $defaultLeagueId;
			}
		}
		if ($reqLeagueId < 1 || !isset($validLeagueIds[$reqLeagueId])) {
			$reqLeagueId = $defaultLeagueId;
		}

		$youthLeagueId = $reqLeagueId;
		foreach ($allLeagues as $L) {
			if ((int) ($L['id'] ?? 0) === $youthLeagueId && $youthLeagueId > 0) {
				$reqLand = (string) $L['land_key'];
				$leaguesInLand = $this->_leaguesForLand($allLeagues, $reqLand);
				break;
			}
		}

		$teamIds = $this->_getYouthLeagueTeamIdsForSeason($youthLeagueId, $seasonId);
		if (count($teamIds) < 1 && $userClubId > 0) {
			$teamIds = array($userClubId);
		}
		$clubNamesById = array();
		if (count($teamIds) > 0) {
			$inList = implode(',', array_map('intval', $teamIds));
			$rn = @$this->_db->connection->query('SELECT id, name FROM verein WHERE id IN (' . $inList . ') ORDER BY name ASC');
			if ($rn) {
				while ($row = $rn->fetch_assoc()) {
					$clubNamesById[(int) $row['id']] = (string) $row['name'];
				}
				$rn->free();
			}
		}
		$clubOptions = array();
		foreach ($teamIds as $tid) {
			$tid = (int) $tid;
			if ($tid < 1) {
				continue;
			}
			$clubOptions[] = array(
				'id' => $tid,
				'name' => isset($clubNamesById[$tid]) ? $clubNamesById[$tid] : ('#' . $tid),
			);
		}
		usort($clubOptions, function ($a, $b) {
			return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
		});
		if ($userClubId > 0) {
			$pickIdx = null;
			foreach ($clubOptions as $i => $co) {
				if ((int) ($co['id'] ?? 0) === $userClubId) {
					$pickIdx = $i;
					break;
				}
			}
			if ($pickIdx !== null) {
				$mine = array_splice($clubOptions, $pickIdx, 1);
				array_unshift($clubOptions, $mine[0]);
			}
		}

		$reqClubId = (int) $this->_websoccer->getRequestParameter('youth_mc_club_id');
		$clubIdSet = array();
		foreach ($clubOptions as $co) {
			$clubIdSet[(int) $co['id']] = TRUE;
		}
		if ($reqClubId < 1 || !isset($clubIdSet[$reqClubId])) {
			if (isset($clubIdSet[$userClubId])) {
				$reqClubId = $userClubId;
			} elseif (count($clubOptions) > 0) {
				$reqClubId = (int) $clubOptions[0]['id'];
			} else {
				$reqClubId = $userClubId;
			}
		}
		$listClubId = $reqClubId;

		$countryOptions = array();
		foreach ($countryList as $ck) {
			$countryOptions[] = array(
				'key' => (string) $ck,
				'label' => ($ck === self::LAND_SENTINEL_EMPTY)
					? $this->_i18n->getMessage('youth_mc_land_unknown')
					: (string) $ck,
			);
		}

		$seasonOptions = array();
		$rs = $this->_db->querySelect(
			'DISTINCT youth_saison_id AS sid',
			'youthmatch',
			'(home_team_id = %d OR guest_team_id = %d) AND youth_saison_id > 0 ORDER BY youth_saison_id DESC',
			array($listClubId, $listClubId),
			50
		);
		while ($rs && ($srow = $rs->fetch_array())) {
			$sid = (int) ($srow['sid'] ?? 0);
			if ($sid > 0) {
				$seasonOptions[] = array(
					'id' => $sid,
					'label' => YouthLeagueDataService::getSaisonDisplayLabel($this->_db, $sid),
				);
			}
		}
		if ($rs) {
			$rs->free();
		}

		$selectedClub = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $listClubId);
		if (is_array($selectedClub) && count($selectedClub)) {
			$selectedClub = ClubNewsDataService::enrichClubForView($this->_websoccer, $this->_db, $selectedClub);
		}
		$selectedStadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $listClubId);

		$count = YouthMatchesDataService::countMatchesOfTeam($this->_websoccer, $this->_db, $listClubId, $leagueOnly, $seasonId, $youthLeagueId, $matchFilter, $venueFilter);
		$eps = getConfig("entries_per_page");
		$paginator = new Paginator($count, $eps, $this->_websoccer);
		if ($seasonId > 0) {
			$paginator->addParameter("season_id", (string) $seasonId);
		}
		if ($youthLeagueId > 0) {
			$paginator->addParameter("youth_league_id", (string) $youthLeagueId);
		}
		if (count($countryList) > 0) {
			$paginator->addParameter("youth_land", (string) $reqLand);
			$paginator->addParameter("youth_mc_club_id", (string) $listClubId);
		}
		if ($leagueOnly) {
			$paginator->addParameter("league_only", "1");
		}
		if ($currentOnly === 1) {
			$paginator->addParameter("current_only", "1");
		}
		if ($matchFilter !== "all") {
			$paginator->addParameter("match_filter", $matchFilter);
		}
		if ($venueFilter !== "all") {
			$paginator->addParameter("venue_filter", $venueFilter);
		}

		$matches = YouthMatchesDataService::getMatchesOfTeam($this->_websoccer, $this->_db, $listClubId, $paginator->getFirstIndex(), $eps, $leagueOnly, $seasonId, $youthLeagueId, $matchFilter, $venueFilter);

		$formSeason = ($seasonId > 0) ? $seasonId : (int) ($primaryCtx['season_id'] ?? 0);

		$standingsFull = array();
		if ($youthLeagueId > 0 && $seasonId > 0) {
			$standingsFull = YouthLeagueDataService::getStandingsRows($this->_db, $youthLeagueId, $seasonId);
		}
		$miniStandings = array_slice($standingsFull, 0, 5);
		$rankByTeam = array();
		$myStanding = null;
		foreach ($standingsFull as $srow) {
			$vid = (int) ($srow['verein_id'] ?? 0);
			if ($vid > 0) {
				$rankByTeam[$vid] = (int) ($srow['rank'] ?? 0);
			}
			if ($vid === $listClubId) {
				$myStanding = $srow;
			}
		}

		$headerForm = YouthMatchesDataService::getLastFiveYouthLeagueFormLetters($this->_db, $listClubId, $formSeason);
		$nextMatchHeader = YouthMatchesDataService::getNextYouthMatchForTeam($this->_websoccer, $this->_db, $listClubId);

		$topTalents = array();
		$rt = $this->_db->querySelect(
			'YP.id, YP.firstname, YP.lastname, YP.position_main, YP.age, YP.strength, YP.potenzial, YP.nation, V.name AS club_name',
			'youthplayer AS YP INNER JOIN verein AS V ON V.id = YP.team_id',
			'YP.team_id = %d ORDER BY YP.strength DESC, YP.potenzial DESC',
			$listClubId,
			5
		);
		while ($rt && ($trow = $rt->fetch_array())) {
			$topTalents[] = $trow;
		}
		if ($rt) {
			$rt->free();
		}

		$devTrends = array();
		$rd = $this->_db->querySelect(
			'firstname, lastname, strength_last_change',
			'youthplayer',
			'team_id = %d AND strength_last_change != 0 ORDER BY ABS(strength_last_change) DESC',
			$listClubId,
			5
		);
		while ($rd && ($drow = $rd->fetch_array())) {
			$devTrends[] = $drow;
		}
		if ($rd) {
			$rd->free();
		}

		$bestSquadPlayer = null;
		$rb = $this->_db->querySelect('firstname, lastname, strength', 'youthplayer', 'team_id = %d ORDER BY strength DESC', $listClubId, 1);
		if ($rb) {
			$bestSquadPlayer = $rb->fetch_array();
			$rb->free();
		}

		$teamIdsOnPage = array();
		foreach ($matches as $m) {
			$teamIdsOnPage[(int) $m['home_id']] = TRUE;
			$teamIdsOnPage[(int) $m['guest_id']] = TRUE;
		}
		$formCache = array();
		foreach (array_keys($teamIdsOnPage) as $tid) {
			if ($tid < 1) {
				continue;
			}
			$formCache[$tid] = YouthMatchesDataService::getLastFiveYouthLeagueFormLetters($this->_db, $tid, $formSeason);
		}

		$lineupByMatch = array();
		foreach ($matches as $m) {
			$mid = (int) ($m['match_id'] ?? 0);
			if ($mid < 1) {
				continue;
			}
			$rc = $this->_db->querySelect(
				'COUNT(*) AS cnt',
				'youthmatch_player',
				'match_id = %d AND team_id = %d AND state != \'Ersatzbank\'',
				array($mid, $listClubId),
				1
			);
			$crow = $rc ? $rc->fetch_array() : null;
			if ($rc) {
				$rc->free();
			}
			$lineupByMatch[$mid] = (int) ($crow['cnt'] ?? 0);
		}

		$now = time();
		$todayStart = strtotime('today', $now);
		$tomorrowStart = strtotime('tomorrow', $now);
		$dayAfterTomorrow = $tomorrowStart + 86400;
		$needStarters = 11;
		$stadiumName = trim((string) ($selectedStadium['name'] ?? ''));

		foreach ($matches as &$m) {
			$mid = (int) ($m['match_id'] ?? 0);
			$kick = (int) ($m['date'] ?? 0);
			$sim = (string) ($m['simulated'] ?? '0');
			$hid = (int) ($m['home_id'] ?? 0);
			$gid = (int) ($m['guest_id'] ?? 0);

			$m['mc_home_form'] = isset($formCache[$hid]) ? $formCache[$hid] : array();
			$m['mc_guest_form'] = isset($formCache[$gid]) ? $formCache[$gid] : array();

			$rh = isset($rankByTeam[$hid]) ? $rankByTeam[$hid] : 99;
			$rg = isset($rankByTeam[$gid]) ? $rankByTeam[$gid] : 99;
			$m['mc_is_top_match'] = ((int) ($m['is_league_match'] ?? 0) === 1) && $rh > 0 && $rg > 0 && $rh <= 3 && $rg <= 3;

			$cnt = isset($lineupByMatch[$mid]) ? $lineupByMatch[$mid] : 0;
			$m['mc_user_lineup_count'] = $cnt;
			$m['mc_lineup_ready'] = ($cnt >= $needStarters);
			$m['mc_competition_key'] = ((int) ($m['is_league_match'] ?? 0) === 1) ? 'league' : 'friendly';
			$m['mc_competition_label'] = ((int) ($m['is_league_match'] ?? 0) === 1)
				? (trim((string) ($m['youth_league_name'] ?? '')) ?: $this->_i18n->getMessage('youthmatches_type_league'))
				: $this->_i18n->getMessage('youthmatches_type_friendly');
			$m['mc_venue'] = ($hid === $listClubId && $stadiumName !== '')
				? $stadiumName
				: (($hid === $listClubId) ? $this->_i18n->getMessage('youth_mc_venue_home') : $this->_i18n->getMessage('youth_mc_filter_away'));
			$m['mc_result'] = '';
			if ($sim === '1') {
				$ownGoals = ($hid === $listClubId) ? (int) $m['home_goals'] : (int) $m['guest_goals'];
				$otherGoals = ($hid === $listClubId) ? (int) $m['guest_goals'] : (int) $m['home_goals'];
				$m['mc_result'] = ($ownGoals > $otherGoals) ? 'win' : (($ownGoals < $otherGoals) ? 'loss' : 'draw');
			}

			if ($sim === '1') {
				$m['mc_status'] = 'finished';
			} elseif ($kick >= $todayStart && $kick < $tomorrowStart) {
				$m['mc_status'] = 'today';
			} elseif ($kick >= $tomorrowStart && $kick < $dayAfterTomorrow) {
				$m['mc_status'] = 'tomorrow';
			} elseif ($cnt < $needStarters) {
				$m['mc_status'] = 'lineup_missing';
			} else {
				$m['mc_status'] = 'upcoming';
			}

			if ($bestSquadPlayer) {
				$m['mc_top_player_label'] = trim((string) ($bestSquadPlayer['firstname'] ?? '') . ' ' . (string) ($bestSquadPlayer['lastname'] ?? ''));
				$m['mc_top_player_strength'] = (int) ($bestSquadPlayer['strength'] ?? 0);
			} else {
				$m['mc_top_player_label'] = '';
				$m['mc_top_player_strength'] = 0;
			}
		}
		unset($m);

		$seasonStats = array(
			'played' => (int) ($myStanding['played'] ?? 0),
			'wins' => (int) ($myStanding['wins'] ?? 0),
			'draws' => (int) ($myStanding['draws'] ?? 0),
			'losses' => (int) ($myStanding['losses'] ?? 0),
			'goals_for' => (int) ($myStanding['goals_for'] ?? 0),
			'goals_against' => (int) ($myStanding['goals_against'] ?? 0),
			'points_average' => ((int) ($myStanding['played'] ?? 0) > 0)
				? number_format(((int) ($myStanding['points'] ?? 0)) / (int) $myStanding['played'], 2, ',', '.')
				: '0,00',
			'has_data' => ((int) ($myStanding['played'] ?? 0) > 0),
		);
		$seasonLabel = ($seasonId > 0) ? YouthLeagueDataService::getSaisonDisplayLabel($this->_db, $seasonId) : '';
		$nextLineupCount = 0;
		if ($nextMatchHeader) {
			$nextId = (int) ($nextMatchHeader['match_id'] ?? 0);
			if (isset($lineupByMatch[$nextId])) {
				$nextLineupCount = (int) $lineupByMatch[$nextId];
			} elseif ($nextId > 0) {
				$rn = $this->_db->querySelect('COUNT(*) AS cnt', 'youthmatch_player', 'match_id = %d AND team_id = %d AND state != \'Ersatzbank\'', array($nextId, $listClubId), 1);
				$nrow = $rn ? $rn->fetch_array() : null;
				if ($rn) {
					$rn->free();
				}
				$nextLineupCount = (int) ($nrow['cnt'] ?? 0);
			}
			$nextMatchHeader['mc_lineup_ready'] = ($nextLineupCount >= $needStarters);
			$nextMatchHeader['mc_venue'] = ((int) ($nextMatchHeader['home_id'] ?? 0) === $listClubId && $stadiumName !== '') ? $stadiumName : $this->_i18n->getMessage('youth_mc_filter_away');
		}

		return array(
			"matches" => $matches,
			"paginator" => $paginator,
			"league_only" => $leagueOnly,
			"season_id" => $seasonId,
			"current_only" => ($currentOnly === 1),
			"youth_league_id" => $youthLeagueId,
			"match_filter" => $matchFilter,
			"venue_filter" => $venueFilter,
			"youth_mc_primary_league_id" => (int) $primaryCtx['league_id'],
			"youth_mc_primary_season_id" => (int) $primaryCtx['season_id'],
			"youth_mc_mini_standings" => $miniStandings,
			"youth_mc_my_standing" => $myStanding,
			"youth_mc_header_form" => $headerForm,
			"youth_mc_next_match" => $nextMatchHeader,
			"youth_mc_season_stats" => $seasonStats,
			"youth_mc_season_label" => $seasonLabel,
			"youth_mc_seasons" => $seasonOptions,
			"youth_mc_team_count" => count($standingsFull),
			"youth_mc_club" => $selectedClub,
			"youth_mc_stadium_name" => $stadiumName,
			"youth_mc_top_talents" => $topTalents,
			"youth_mc_dev_trends" => $devTrends,
			"youth_mc_country_list" => $countryList,
			"youth_mc_country_options" => $countryOptions,
			"youth_mc_selected_land" => $reqLand,
			"youth_mc_leagues_in_land" => $leaguesInLand,
			"youth_mc_club_options" => $clubOptions,
			"youth_mc_club_id" => $listClubId,
			"youth_mc_user_club_id" => $userClubId,
		);
	}

}

?>
