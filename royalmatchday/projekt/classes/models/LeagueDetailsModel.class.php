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
 * @author Ingo Hofmann
 */
class LeagueDetailsModel implements IModel {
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
		$pageId = trim((string) $this->_websoccer->getRequestParameter("page"));
		if ($pageId === "league") {
			$redirectParts = array();
			$redirectLeagueId = (int) $this->_websoccer->getRequestParameter("id");
			if ($redirectLeagueId > 0) {
				$redirectParts[] = "id=" . $redirectLeagueId;
			}
			$redirectTab = trim((string) $this->_websoccer->getRequestParameter("tab"));
			$redirectParts[] = "tab=" . (strlen($redirectTab) ? rawurlencode($redirectTab) : "overview");
			foreach (array("seasonid", "type") as $redirectKey) {
				$redirectVal = $this->_websoccer->getRequestParameter($redirectKey);
				if ($redirectVal !== NULL && strlen((string) $redirectVal)) {
					$redirectParts[] = $redirectKey . "=" . rawurlencode((string) $redirectVal);
				}
			}
			$redirectUrl = $this->_websoccer->getInternalUrl("leagues", implode("&", $redirectParts), TRUE);
			if (!strlen($redirectTab) || $redirectTab === "overview") {
				$redirectUrl .= "#lc-table-block";
			}
			if (!headers_sent()) {
				header("Location: " . $redirectUrl, TRUE, 301);
				exit;
			}
		}

		$league = null;
		$leagueId = (int) $this->_websoccer->getRequestParameter("id");
		$activeTab = trim((string) $this->_websoccer->getRequestParameter("tab"));
		$allowedTabs = array('overview', 'table', 'schedule', 'news', 'economy', 'records', 'stats', 'profile');
		if (!in_array($activeTab, $allowedTabs, true)) {
			$activeTab = 'overview';
		}

		// pre-select user's league
		if ($leagueId == 0) {
			$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($clubId > 0) {
				$result = $this->_db->querySelect("liga_id", "verein", "id = %d", $clubId, 1);
				$club = $result->fetch_array();
				$result->free();
				$leagueId = (int) ($club["liga_id"] ?? 0);
			}
		}

		if ($leagueId > 0) {
			if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::canUserSeeLeague($this->_db, $leagueId, $this->_websoccer)) {
				$leagueId = 0;
			}
		}

		if ($leagueId > 0) {
			$league = LeagueDataService::getLeagueById($this->_websoccer, $this->_db, $leagueId);
			if (!isset($league["league_id"])) {
				throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
			}
		}

		$leagues = LeagueDataService::getLeaguesSortedByCountry($this->_websoccer, $this->_db);
		$filteredLeagues = array();
		foreach ($leagues as $leagueItem) {
			$name = strtolower(trim((string) ($leagueItem["league_name"] ?? "")));
			$short = strtolower(trim((string) ($leagueItem["league_short"] ?? "")));
			if (strpos($name, "weltmeisterschaft") !== false || strpos($name, "europameisterschaft") !== false || $short === "wc" || $short === "ec") {
				continue;
			}
			$filteredLeagues[] = $leagueItem;
		}

		$central = array();
		if ($leagueId > 0) {
			$context = $this->buildLeagueContext($leagueId);
			$standings = $this->getStandings($leagueId);
			$formRows = $this->getFormRows($leagueId, (int) ($context['season_id'] ?? 0), 5);
			$standings = $this->decorateStandingsForHub($leagueId, $standings, $formRows);
			$topScorers = $this->getTopScorers($leagueId, (int) ($context['season_id'] ?? 0), 5);
			$topAssists = $this->getTopAssists($leagueId, (int) ($context['season_id'] ?? 0), 5);
			$topKeepers = $this->getTopKeepers($leagueId, (int) ($context['season_id'] ?? 0), 5);
			$news = $this->getSystemLeagueNews(
				$leagueId,
				$context,
				$standings,
				$formRows,
				$topScorers,
				$topAssists,
				$topKeepers,
				6
			);
			$news = $this->decorateNewsVisuals($news, $standings);
			$economy = $this->buildEconomyData($leagueId, $context, $standings);
			$records = $this->buildRecordData($leagueId);
			$stats = $this->buildLeagueStats($leagueId, $context);
			$profile = $this->buildLeagueProfile($leagueId, $context, $stats);
			$schedule = $this->buildLeagueSchedule($leagueId, (int) ($context['season_id'] ?? 0));

			$hub = $this->buildOverviewHub($leagueId, $context, $standings, $formRows, $topScorers, $topAssists, $topKeepers);
			$sidebar = $this->buildLeagueSidebar($leagueId, $context, $standings, $formRows, $topScorers, $hub);

			$central = array(
				'context' => $context,
				'standings' => $standings,
				'hub_hero' => $hub['hero'],
				'hub_top5' => $hub['top5'],
				'hub_legend' => $hub['legend'],
				'top5' => array_slice($standings, 0, 5),
				'flop5' => (count($standings) > 5) ? array_slice(array_reverse($standings), 0, 5) : array(),
				'formteams' => array_slice($formRows, 0, 5),
				'weakFormTeams' => self::buildWeakFormTeams($formRows, 3),
				'topScorers' => $topScorers,
				'topAssists' => $topAssists,
				'topKeepers' => $topKeepers,
				'news' => $news,
				'economy' => $economy,
				'records' => $records,
				'stats' => $stats,
				'profile' => $profile,
				'schedule' => $schedule,
				'sidebar' => $sidebar,
			);
		}

		return array(
			"league" => $league,
			"leagues" => $filteredLeagues,
			"league_central" => $central,
			"league_active_tab" => $activeTab,
			"league_competition_links" => $this->getInternationalCompetitionLinks()
		);
	}

	private function hasCurrentLeagueSchedule($leagueId) {
		$r = $this->_db->querySelect(
			'M.id',
			'saison AS S INNER JOIN spiel AS M ON M.saison_id = S.id',
			"S.liga_id = %d AND S.beendet = '0' AND M.liga_id = %d AND M.spieltyp = 'Ligaspiel'",
			array((int) $leagueId, (int) $leagueId),
			1
		);
		$found = $r ? (bool) $r->fetch_array() : false;
		if ($r) $r->free();
		return $found;
	}

	private function getInternationalCompetitionLinks() {
		$items = array(
			array('label' => (string) getConfig('intcomp_cl_name', 'Champions League'), 'url' => $this->_websoccer->getInternalUrl('champions-league')),
			array('label' => (string) getConfig('intcomp_el_name', 'Europa League'), 'url' => $this->_websoccer->getInternalUrl('europa-league')),
		);
		if (SeasonSchedulerService::conferenceLeagueEnabled($this->_db)) {
			$items[] = array('label' => (string) getConfig('intcomp_ecl_name', 'Conference League'), 'url' => $this->_websoccer->getInternalUrl('conference-league'));
		}
		return $items;
	}

	private function buildLeagueContext($leagueId) {
		$leagueId = (int) $leagueId;
		$out = array(
			'season_id' => 0,
			'season_name' => '',
			'country_code' => '',
			'country_name' => '',
			'founded_year' => 0,
			'teams_count' => 0,
			'promote_count' => 0,
			'relegate_count' => 0,
		);

		$r = $this->_db->querySelect(
			'S.id,S.name,S.beendet',
			'saison AS S',
			"S.liga_id = %d AND S.beendet = '0' AND EXISTS (SELECT 1 FROM spiel M WHERE M.saison_id = S.id AND M.liga_id = S.liga_id AND M.spieltyp = 'Ligaspiel') ORDER BY S.id DESC",
			$leagueId,
			1
		);
		$s = $r->fetch_array();
		$r->free();
		if ($s) {
			$out['season_id'] = (int) ($s['id'] ?? 0);
			$out['season_name'] = (string) ($s['name'] ?? '');
		}

		$lr = null;
		if (class_exists('LeagueDataService')) {
			try {
				LeagueDataService::ensureLeagueLogoColumn($this->_db, 'liga');
				LeagueDataService::ensureLeagueStructureColumns($this->_db, 'liga');
			} catch (Exception $e) {
				// ignore
			}
		}
		try {
			$l = $this->_db->querySelect('country_code,land,promote_count,relegate_count,founded_year', 'liga', 'id = %d', $leagueId, 1);
			$lr = $l->fetch_array();
			$l->free();
		} catch (Exception $e) {
			try {
				$l2 = $this->_db->querySelect('country_code,land,founded_year', 'liga', 'id = %d', $leagueId, 1);
				$lr = $l2->fetch_array();
				$l2->free();
			} catch (Exception $e2) {
				$lr = null;
			}
		}
		if ($lr) {
			$out['country_code'] = strtoupper(trim((string) ($lr['country_code'] ?? '')));
			$out['country_name'] = (string) ($lr['land'] ?? '');
			$out['founded_year'] = (int) ($lr['founded_year'] ?? 0);
			$out['promote_count'] = (int) ($lr['promote_count'] ?? 0);
			$out['relegate_count'] = (int) ($lr['relegate_count'] ?? 0);
		}

		$c = $this->_db->querySelect('COUNT(*) AS hits', 'verein', "liga_id = %d AND status = '1' AND nationalteam = '0'", $leagueId, 1);
		$cr = $c->fetch_array();
		$c->free();
		$out['teams_count'] = (int) ($cr['hits'] ?? 0);
		return $out;
	}

	private function buildLeagueSchedule($leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$out = array(
			'matchdays' => array(),
			'selected_matchday' => 0,
			'show_all' => false,
			'matches' => array(),
		);
		if ($leagueId < 1 || $seasonId < 1) {
			return $out;
		}

		$sql = "SELECT M.id, M.datum, M.spieltag, M.berechnet, M.minutes,
				M.home_tore, M.gast_tore, M.home_verein, M.gast_verein,
				H.name AS home_name, H.bild AS home_logo,
				G.name AS guest_name, G.bild AS guest_logo
			FROM spiel M
			INNER JOIN verein H ON H.id = M.home_verein
			INNER JOIN verein G ON G.id = M.gast_verein
			WHERE M.liga_id = " . $leagueId . "
				AND M.saison_id = " . $seasonId . "
				AND M.spieltyp = 'Ligaspiel'
			ORDER BY M.spieltag ASC, M.datum ASC, M.id ASC";
		$res = @$this->_db->connection->query($sql);
		if (!$res) {
			return $out;
		}

		$allMatches = array();
		$matchdays = array();
		$firstOpenMatchday = 0;
		$lastPlayedMatchday = 0;
		while ($row = $res->fetch_assoc()) {
			$matchday = max(0, (int) ($row['spieltag'] ?? 0));
			if ($matchday > 0) {
				$matchdays[$matchday] = $matchday;
			}
			$isFinished = ((string) ($row['berechnet'] ?? '0') === '1');
			$minutes = max(0, (int) ($row['minutes'] ?? 0));
			if (!$isFinished && $firstOpenMatchday < 1 && $matchday > 0) {
				$firstOpenMatchday = $matchday;
			}
			if ($isFinished && $matchday > $lastPlayedMatchday) {
				$lastPlayedMatchday = $matchday;
			}
			$status = $isFinished ? 'finished' : ($minutes > 0 ? 'live' : 'scheduled');
			$timestamp = (int) ($row['datum'] ?? 0);
			$allMatches[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'matchday' => $matchday,
				'date' => $timestamp,
				'date_label' => $timestamp > 0 ? date('d.m.Y', $timestamp) : '',
				'time_label' => $timestamp > 0 ? date('H:i', $timestamp) : '',
				'status' => $status,
				'status_label' => $status === 'finished' ? 'Beendet' : ($status === 'live' ? ($minutes > 0 ? $minutes . '. Minute' : 'Live') : 'Geplant'),
				'home_id' => (int) ($row['home_verein'] ?? 0),
				'home_name' => (string) ($row['home_name'] ?? ''),
				'home_logo' => (string) ($row['home_logo'] ?? ''),
				'guest_id' => (int) ($row['gast_verein'] ?? 0),
				'guest_name' => (string) ($row['guest_name'] ?? ''),
				'guest_logo' => (string) ($row['guest_logo'] ?? ''),
				'home_goals' => (int) ($row['home_tore'] ?? 0),
				'guest_goals' => (int) ($row['gast_tore'] ?? 0),
			);
		}
		$res->free();
		ksort($matchdays, SORT_NUMERIC);

		$requested = trim((string) $this->_websoccer->getRequestParameter('schedule_matchday'));
		$showAll = ($requested === 'all');
		$selected = $showAll ? 0 : (int) $requested;
		if (!$showAll && ($selected < 1 || !isset($matchdays[$selected]))) {
			$selected = $firstOpenMatchday > 0 ? $firstOpenMatchday : $lastPlayedMatchday;
			if ($selected < 1 && count($matchdays)) {
				$selected = (int) reset($matchdays);
			}
		}

		$visibleMatches = array();
		foreach ($allMatches as $match) {
			if ($showAll || (int) $match['matchday'] === $selected) {
				$visibleMatches[] = $match;
			}
		}

		$out['matchdays'] = array_values($matchdays);
		$out['selected_matchday'] = $selected;
		$out['show_all'] = $showAll;
		$out['matches'] = $visibleMatches;
		return $out;
	}

	private function getStandings($leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return array();
		}

		if (class_exists('LeagueLiveTableService') && class_exists('LeagueTablePresentationService')) {
			$teams = TeamsDataService::getTeamsOfLeagueOrderedByTableCriteria($this->_websoccer, $this->_db, $leagueId);
			$season = LeagueTablePresentationService::getCurrentSeasonRow($this->_db, $leagueId);
			$seasonId = (int) ($season['id'] ?? 0);
			if ($seasonId > 0 && count($teams)) {
				$matchday = LeagueTablePresentationService::getCurrentMatchday($this->_db, $seasonId);
				if (class_exists('MatchScoreReconciliationService')) {
					MatchScoreReconciliationService::reconcileSeasonLeagueMatches(
						$this->_db,
						$seasonId,
						$leagueId
					);
				}
				$teams = LeagueLiveTableService::applyLiveStandingsToTeams($this->_db, $seasonId, $teams, $matchday);
			}

			$rows = array();
			$rank = 1;
			foreach ($teams as $team) {
				$rows[] = array(
					'id' => (int) ($team['id'] ?? 0),
					'name' => (string) ($team['name'] ?? ''),
					'bild' => (string) ($team['picture'] ?? ''),
					'sa_spiele' => (int) ($team['matches'] ?? 0),
					'sa_siege' => (int) ($team['wins'] ?? 0),
					'sa_unentschieden' => (int) ($team['draws'] ?? 0),
					'sa_niederlagen' => (int) ($team['defeats'] ?? 0),
					'sa_tore' => (int) ($team['goals'] ?? 0),
					'sa_gegentore' => (int) ($team['goals_received'] ?? 0),
					'sa_punkte' => (int) ($team['score'] ?? 0),
					'manager_name' => (string) ($team['user_name'] ?? ''),
					'rank' => $rank++,
					'goal_diff' => (int) ($team['goals_diff'] ?? 0),
				);
			}
			return $rows;
		}

		$rows = array();
		$r = $this->_db->querySelect(
			'V.id, V.name, V.bild, V.sa_spiele, V.sa_siege, V.sa_unentschieden, V.sa_niederlagen, V.sa_tore, V.sa_gegentore, V.sa_punkte, IFNULL(U.nick, \'\') AS manager_name',
			'verein AS V LEFT JOIN user AS U ON U.id = V.user_id',
			"V.liga_id = %d AND V.status = '1' AND V.nationalteam = '0' ORDER BY V.sa_punkte DESC, (V.sa_tore-V.sa_gegentore) DESC, V.sa_tore DESC, V.name ASC",
			$leagueId
		);
		$rank = 1;
		while ($row = $r->fetch_array()) {
			$row['rank'] = $rank++;
			$row['goal_diff'] = ((int) ($row['sa_tore'] ?? 0)) - ((int) ($row['sa_gegentore'] ?? 0));
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	private function loadTableMarkers($leagueId, $teamCount = 0) {
		if (class_exists('LeagueTablePresentationService') && (int) $teamCount > 0) {
			return LeagueTablePresentationService::buildSystemMarkers($this->_db, $leagueId, $teamCount);
		}
		$markers = array();
		$columns = array(
			'bezeichnung' => 'name',
			'farbe' => 'color',
			'platz_von' => 'place_from',
			'platz_bis' => 'place_to',
		);
		$r = $this->_db->querySelect($columns, 'tabelle_markierung', 'liga_id = %d ORDER BY platz_von ASC', (int) $leagueId);
		while ($row = $r->fetch_array()) {
			$markers[] = $row;
		}
		$r->free();
		return $markers;
	}

	private function decorateStandingsForHub($leagueId, array $standings, array $formRows) {
		$markers = $this->loadTableMarkers($leagueId, count($standings));
		$formByTeam = array();
		foreach ($formRows as $fr) {
			$formByTeam[(int) ($fr['team_id'] ?? 0)] = array_values($fr['results'] ?? array());
		}

		foreach ($standings as &$row) {
			$place = (int) ($row['rank'] ?? 0);
			$teamId = (int) ($row['id'] ?? 0);
			$zone = 'mid';
			$accent = 'transparent';
			if (class_exists('LeagueTablePresentationService')) {
				$zone = LeagueTablePresentationService::zoneForPlace($place, $markers);
				$marker = LeagueTablePresentationService::markerForPlace($place, $markers);
				$accent = LeagueTablePresentationService::zoneAccentColor($zone, (string) ($marker['color'] ?? ''));
				$row['marker_label'] = (string) ($marker['label'] ?? '');
				$row['zone_tag'] = (string) ($marker['tag'] ?? '');
			}
			$row['row_zone'] = $zone;
			$row['zone_accent'] = $accent;
			$row['form_letters'] = isset($formByTeam[$teamId]) ? $formByTeam[$teamId] : array();
			$row['goal_diff_label'] = ((int) ($row['goal_diff'] ?? 0)) > 0 ? '+' . (int) ($row['goal_diff'] ?? 0) : (string) (int) ($row['goal_diff'] ?? 0);
			$row['manager_name'] = trim((string) ($row['manager_name'] ?? ''));
		}
		unset($row);

		return $standings;
	}

	/**
	 * @param array<int,array> $standings
	 * @param array<int,array> $formRows
	 * @return array<string,mixed>
	 */
	private function buildOverviewHub($leagueId, array $context, array $standings, array $formRows, array $topScorers, array $topAssists, array $topKeepers) {
		$seasonId = (int) ($context['season_id'] ?? 0);
		$markers = $this->loadTableMarkers($leagueId, count($standings));
		$formByTeam = array();
		foreach ($formRows as $fr) {
			$formByTeam[(int) ($fr['team_id'] ?? 0)] = array_values($fr['results'] ?? array());
		}

		$top5 = array();
		foreach (array_slice($standings, 0, 5) as $row) {
			$place = (int) ($row['rank'] ?? 0);
			$tid = (int) ($row['id'] ?? 0);
			$zone = 'mid';
			$accent = 'transparent';
			if (class_exists('LeagueTablePresentationService')) {
				$zone = LeagueTablePresentationService::zoneForPlace($place, $markers);
				$marker = LeagueTablePresentationService::markerForPlace($place, $markers);
				$accent = LeagueTablePresentationService::zoneAccentColor($zone, (string) ($marker['color'] ?? ''));
				$row['marker_label'] = (string) ($marker['label'] ?? '');
				$row['zone_tag'] = (string) ($marker['tag'] ?? '');
			}
			$row['row_zone'] = $zone;
			$row['zone_accent'] = $accent;
			$row['form_letters'] = isset($formByTeam[$tid]) ? $formByTeam[$tid] : array();
			$row['manager_name'] = trim((string) ($row['manager_name'] ?? ''));
			$top5[] = $row;
		}

		$leader = isset($standings[0]) ? $standings[0] : array();
		$bestOffense = null;
		$bestDefense = null;
		$maxGf = -1;
		$minGa = PHP_INT_MAX;
		foreach ($standings as $t) {
			$gf = (int) ($t['sa_tore'] ?? 0);
			$ga = (int) ($t['sa_gegentore'] ?? 0);
			if ($gf > $maxGf) {
				$maxGf = $gf;
				$bestOffense = $t;
			}
			if ($ga < $minGa) {
				$minGa = $ga;
				$bestDefense = $t;
			}
		}

		$ts = isset($topScorers[0]) ? $topScorers[0] : array();
		$matchday = 0;
		$liveCount = 0;
		if (class_exists('LeagueTablePresentationService') && $seasonId > 0) {
			$matchday = LeagueTablePresentationService::getCurrentMatchday($this->_db, $seasonId);
			$liveCount = LeagueTablePresentationService::countLiveLeagueMatches($this->_db, $seasonId);
		}

		$legend = array();
		if (class_exists('LeagueTablePresentationService')) {
			$legend = LeagueTablePresentationService::buildLegendEntries($markers);
		}

		return array(
			'top5' => $top5,
			'legend' => $legend,
			'hero' => array(
				'season_name' => (string) ($context['season_name'] ?? ''),
				'country_name' => (string) ($context['country_name'] ?? ''),
				'matchday' => $matchday,
				'live_count' => $liveCount,
				'leader_name' => (string) ($leader['name'] ?? ''),
				'leader_logo' => (string) ($leader['bild'] ?? ''),
				'leader_points' => (int) ($leader['sa_punkte'] ?? 0),
				'leader_id' => (int) ($leader['id'] ?? 0),
				'top_scorer_name' => (string) ($ts['display_name'] ?? ''),
				'top_scorer_goals' => (int) ($ts['goals'] ?? 0),
				'top_scorer_id' => (int) ($ts['player_id'] ?? 0),
				'top_scorer_picture' => (string) ($ts['picture'] ?? ''),
				'best_offense_name' => (string) ($bestOffense['name'] ?? ''),
				'best_offense_goals' => $maxGf > 0 ? $maxGf : 0,
				'best_offense_logo' => (string) ($bestOffense['bild'] ?? ''),
				'best_defense_name' => (string) ($bestDefense['name'] ?? ''),
				'best_defense_goals' => $minGa < PHP_INT_MAX ? $minGa : 0,
				'best_defense_logo' => (string) ($bestDefense['bild'] ?? ''),
			),
		);
	}

	private function buildLeagueSidebar($leagueId, array $context, array $standings, array $formRows, array $topScorers, array $hub) {
		$hero = isset($hub['hero']) && is_array($hub['hero']) ? $hub['hero'] : array();
		$attendance = $this->getLeagueAttendanceStats($leagueId, (int) ($context['season_id'] ?? 0));
		$strong = isset($formRows[0]) ? $formRows[0] : array();
		$weakRows = self::buildWeakFormTeams($formRows, 1);
		$weak = isset($weakRows[0]) ? $weakRows[0] : array();
		$topScorer = isset($topScorers[0]) ? $topScorers[0] : array();
		$topMatch = $this->getNextLeagueTopMatch($leagueId, (int) ($context['season_id'] ?? 0), $standings);

		$highlights = array();
		if (!empty($standings[0])) {
			$highlights[] = array(
				'label' => 'Spitzenreiter',
				'title' => (string) ($standings[0]['name'] ?? ''),
				'text' => 'führt die Liga mit ' . (int) ($standings[0]['sa_punkte'] ?? 0) . ' Punkten an.',
				'logo' => (string) ($standings[0]['bild'] ?? ''),
				'team_id' => (int) ($standings[0]['id'] ?? 0),
			);
		}
		if (!empty($strong)) {
			$highlights[] = array(
				'label' => 'Formteam',
				'title' => (string) ($strong['team_name'] ?? ''),
				'text' => 'kommt mit der besten aktuellen Serie in den nächsten Spieltag.',
				'logo' => (string) ($strong['team_logo'] ?? ''),
				'team_id' => (int) ($strong['team_id'] ?? 0),
			);
		}

		return array(
			'glance' => array(
				'leader' => array(
					'name' => (string) ($hero['leader_name'] ?? ''),
					'logo' => (string) ($hero['leader_logo'] ?? ''),
					'value' => (int) ($hero['leader_points'] ?? 0) . ' Pkt',
					'id' => (int) ($hero['leader_id'] ?? 0),
				),
				'top_scorer' => array(
					'name' => (string) ($topScorer['display_name'] ?? ($hero['top_scorer_name'] ?? '')),
					'logo' => (string) ($topScorer['picture'] ?? ''),
					'value' => (int) ($topScorer['goals'] ?? ($hero['top_scorer_goals'] ?? 0)) . ' Tore',
					'id' => (int) ($topScorer['player_id'] ?? ($hero['top_scorer_id'] ?? 0)),
					'type' => 'player',
				),
				'best_offense' => array(
					'name' => (string) ($hero['best_offense_name'] ?? ''),
					'logo' => (string) ($hero['best_offense_logo'] ?? ''),
					'value' => (int) ($hero['best_offense_goals'] ?? 0) . ' Tore',
				),
				'best_defense' => array(
					'name' => (string) ($hero['best_defense_name'] ?? ''),
					'logo' => (string) ($hero['best_defense_logo'] ?? ''),
					'value' => (int) ($hero['best_defense_goals'] ?? 0) . ' Gegentore',
				),
				'attendance' => array(
					'name' => 'Zuschauer gesamt',
					'value' => number_format((int) ($attendance['total'] ?? 0), 0, ',', '.'),
				),
				'form_strong' => array(
					'name' => (string) ($strong['team_name'] ?? ''),
					'logo' => (string) ($strong['team_logo'] ?? ''),
					'value' => (int) ($strong['points'] ?? 0) . ' Formpunkte',
					'id' => (int) ($strong['team_id'] ?? 0),
				),
				'form_weak' => array(
					'name' => (string) ($weak['team_name'] ?? ''),
					'logo' => (string) ($weak['team_logo'] ?? ''),
					'value' => (int) ($weak['points'] ?? 0) . ' Formpunkte',
					'id' => (int) ($weak['team_id'] ?? 0),
				),
			),
			'attendance' => $attendance,
			'top_match' => $topMatch,
			'highlights' => array_slice($highlights, 0, 2),
		);
	}

	private function getLeagueAttendanceStats($leagueId, $seasonId) {
		$out = array('total' => 0, 'average' => 0, 'matches' => 0);
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return $out;
		}

		$sql = "SELECT COUNT(*) AS matches, COALESCE(SUM(COALESCE(zuschauer, 0)), 0) AS total
			FROM spiel
			WHERE liga_id = " . $leagueId . " AND saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$res = @$this->_db->connection->query($sql);
		if (!$res) {
			return $out;
		}
		$row = $res->fetch_assoc();
		$res->free();
		$out['matches'] = (int) ($row['matches'] ?? 0);
		$out['total'] = (int) ($row['total'] ?? 0);
		$out['average'] = $out['matches'] > 0 ? (int) round($out['total'] / $out['matches']) : 0;
		return $out;
	}

	private function getNextLeagueTopMatch($leagueId, $seasonId, array $standings) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return array();
		}

		$rankMap = array();
		foreach ($standings as $row) {
			$tid = (int) ($row['id'] ?? 0);
			if ($tid > 0) {
				$rankMap[$tid] = (int) ($row['rank'] ?? 999);
			}
		}

		$sql = "SELECT
				M.id,
				M.datum,
				M.spieltag,
				M.home_verein,
				M.gast_verein,
				H.name AS home_name,
				H.bild AS home_logo,
				G.name AS guest_name,
				G.bild AS guest_logo,
				ST.name AS stadium_name
			FROM spiel M
			INNER JOIN verein H ON H.id = M.home_verein
			INNER JOIN verein G ON G.id = M.gast_verein
			LEFT JOIN stadion ST ON ST.id = H.stadion_id
			WHERE M.liga_id = " . $leagueId . "
				AND M.saison_id = " . $seasonId . "
				AND M.spieltyp = 'Ligaspiel'
				AND M.berechnet = '0'
				AND M.datum >= " . time() . "
			ORDER BY M.datum ASC, M.id ASC
			LIMIT 20";
		$res = @$this->_db->connection->query($sql);
		if (!$res) {
			return array();
		}

		$best = null;
		$bestScore = PHP_INT_MAX;
		while ($row = $res->fetch_assoc()) {
			$homeId = (int) ($row['home_verein'] ?? 0);
			$guestId = (int) ($row['gast_verein'] ?? 0);
			$score = (int) ($rankMap[$homeId] ?? 999) + (int) ($rankMap[$guestId] ?? 999);
			if ($best === null || $score < $bestScore) {
				$best = $row;
				$bestScore = $score;
			}
		}
		$res->free();

		if (!$best) {
			return array();
		}

		return array(
			'id' => (int) ($best['id'] ?? 0),
			'date' => (int) ($best['datum'] ?? 0),
			'matchday' => (int) ($best['spieltag'] ?? 0),
			'home_id' => (int) ($best['home_verein'] ?? 0),
			'guest_id' => (int) ($best['gast_verein'] ?? 0),
			'home_name' => (string) ($best['home_name'] ?? ''),
			'guest_name' => (string) ($best['guest_name'] ?? ''),
			'home_logo' => (string) ($best['home_logo'] ?? ''),
			'guest_logo' => (string) ($best['guest_logo'] ?? ''),
			'stadium_name' => (string) ($best['stadium_name'] ?? ''),
		);
	}

	private function getTopScorers($leagueId, $seasonId, $limit) {
		if ((int) $seasonId < 1) return array();
		$sql = "SELECT P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture, V.name AS team_name, V.bild AS team_logo, SUM(COALESCE(B.tore,0)) AS goals
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.name, V.bild
			HAVING goals > 0
			ORDER BY goals DESC, P.id ASC
			LIMIT " . max(1, (int) $limit);
		$res = @$this->_db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row['display_name'] = $this->playerDisplayName($row);
				$out[] = $row;
			}
			$res->free();
		}
		return $out;
	}

	private function getTopAssists($leagueId, $seasonId, $limit) {
		if ((int) $seasonId < 1) return array();
		$sql = "SELECT P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture, V.name AS team_name, V.bild AS team_logo, SUM(COALESCE(B.assists,0)) AS assists
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . (int) $seasonId . " AND M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.name, V.bild
			HAVING assists > 0
			ORDER BY assists DESC, P.id ASC
			LIMIT " . max(1, (int) $limit);
		$res = @$this->_db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row['display_name'] = $this->playerDisplayName($row);
				$out[] = $row;
			}
			$res->free();
		}
		return $out;
	}

	private function getTopKeepers($leagueId, $seasonId, $limit) {
		if ((int) $seasonId < 1) {
			return array();
		}
		$sql = "SELECT
				P.id AS player_id,
				P.vorname,
				P.nachname,
				P.kunstname,
				P.picture,
				V.name AS team_name,
				V.bild AS team_logo,
				AVG(CASE WHEN B.note > 0 THEN B.note ELSE NULL END) AS grade_avg,
				SUM(CASE WHEN IF(B.team_id = M.home_verein, M.gast_tore, M.home_tore) = 0 THEN 1 ELSE 0 END) AS clean_sheets,
				COUNT(*) AS matches
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . (int) $seasonId . "
				AND M.spieltyp = 'Ligaspiel'
				AND M.berechnet = '1'
				AND B.position_main = 'T'
				AND B.minuten_gespielt > 0
				AND V.liga_id = " . (int) $leagueId . "
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.name, V.bild
			HAVING matches >= 1
			ORDER BY grade_avg ASC, clean_sheets DESC, matches DESC
			LIMIT " . max(1, (int) $limit);
		$res = @$this->_db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row['display_name'] = $this->playerDisplayName($row);
				$out[] = $row;
			}
			$res->free();
		}
		if (!count($out)) {
			$out = $this->getTopKeepersFallback($leagueId, $seasonId, $limit);
		}
		return $out;
	}

	private function getTopKeepersFallback($leagueId, $seasonId, $limit) {
		$sql = "SELECT
				P.id AS player_id,
				P.vorname,
				P.nachname,
				P.kunstname,
				P.picture,
				V.name AS team_name,
				V.bild AS team_logo,
				AVG(CASE WHEN B.note > 0 THEN B.note ELSE NULL END) AS grade_avg,
				SUM(CASE WHEN IF(B.team_id = M.home_verein, M.gast_tore, M.home_tore) = 0 THEN 1 ELSE 0 END) AS clean_sheets,
				COUNT(*) AS matches
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . (int) $seasonId . "
				AND M.spieltyp = 'Ligaspiel'
				AND M.berechnet = '1'
				AND P.position_main = 'T'
				AND B.minuten_gespielt > 0
				AND V.liga_id = " . (int) $leagueId . "
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.name, V.bild
			HAVING matches >= 1
			ORDER BY grade_avg ASC, clean_sheets DESC, matches DESC
			LIMIT " . max(1, (int) $limit);
		$res = @$this->_db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row['display_name'] = $this->playerDisplayName($row);
				$out[] = $row;
			}
			$res->free();
		}
		return $out;
	}

	/**
	 * @param array<int,array> $formRows
	 * @return array<int,array>
	 */
	private static function buildWeakFormTeams(array $formRows, $limit = 3) {
		if (!count($formRows)) {
			return array();
		}
		$rows = $formRows;
		usort($rows, function($a, $b) {
			if ((int) $a['points'] !== (int) $b['points']) {
				return ((int) $a['points'] < (int) $b['points']) ? -1 : 1;
			}
			$ad = ((int) $a['goals_for']) - ((int) $a['goals_against']);
			$bd = ((int) $b['goals_for']) - ((int) $b['goals_against']);
			if ($ad !== $bd) {
				return ($ad < $bd) ? -1 : 1;
			}
			return strcmp((string) $a['team_name'], (string) $b['team_name']);
		});
		$out = array();
		foreach ($rows as $row) {
			if (count($row['results'] ?? array()) < 1) {
				continue;
			}
			$out[] = $row;
			if (count($out) >= (int) $limit) {
				break;
			}
		}
		return $out;
	}

	private function getFormRows($leagueId, $seasonId, $window) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return array();
		}
		$window = max(3, min(8, (int) $window));
		$teams = array();
		$r = $this->_db->querySelect('id,name,bild', 'verein', "liga_id = %d AND status = '1' AND nationalteam = '0'", (int) $leagueId);
		while ($row = $r->fetch_array()) {
			$teams[(int) $row['id']] = array(
				'team_id' => (int) $row['id'],
				'team_name' => (string) ($row['name'] ?? ''),
				'team_logo' => (string) ($row['bild'] ?? ''),
				'points' => 0,
				'goals_for' => 0,
				'goals_against' => 0,
				'results' => array(),
			);
		}
		$r->free();
		if (!count($teams)) {
			return array();
		}

		$sql = "SELECT id, home_verein, gast_verein, home_tore, gast_tore
			FROM spiel
			WHERE saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'
			ORDER BY spieltag DESC, id DESC";
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($m = $res->fetch_assoc()) {
				$hid = (int) ($m['home_verein'] ?? 0);
				$gid = (int) ($m['gast_verein'] ?? 0);
				if (!isset($teams[$hid]) || !isset($teams[$gid])) {
					continue;
				}
				$ht = (int) ($m['home_tore'] ?? 0);
				$gt = (int) ($m['gast_tore'] ?? 0);
				$this->pushFormMatch($teams[$hid], $window, $ht, $gt);
				$this->pushFormMatch($teams[$gid], $window, $gt, $ht);
			}
			$res->free();
		}
		$out = array_values($teams);
		usort($out, function($a, $b) {
			if ((int) $a['points'] !== (int) $b['points']) {
				return ((int) $a['points'] > (int) $b['points']) ? -1 : 1;
			}
			$ad = ((int) $a['goals_for']) - ((int) $a['goals_against']);
			$bd = ((int) $b['goals_for']) - ((int) $b['goals_against']);
			if ($ad !== $bd) {
				return ($ad > $bd) ? -1 : 1;
			}
			return strcmp((string) $a['team_name'], (string) $b['team_name']);
		});
		return $out;
	}

	private function pushFormMatch(array &$teamRow, $window, $gf, $ga) {
		if (count($teamRow['results']) >= (int) $window) {
			return;
		}
		$gf = (int) $gf;
		$ga = (int) $ga;
		$teamRow['goals_for'] += $gf;
		$teamRow['goals_against'] += $ga;
		if ($gf > $ga) {
			$teamRow['points'] += 3;
			$teamRow['results'][] = 'W';
		} elseif ($gf === $ga) {
			$teamRow['points'] += 1;
			$teamRow['results'][] = 'D';
		} else {
			$teamRow['results'][] = 'L';
		}
	}

	private function getLeagueNews($leagueId, $limit) {
		if (!class_exists('LeagueNewsDataService')) {
			return array();
		}
		try {
			LeagueNewsDataService::ensureSchema($this->_db);
			return LeagueNewsDataService::getNewsForLeague($this->_db, (int) $leagueId, max(3, (int) $limit), 0);
		} catch (Exception $e) {
			return array();
		}
	}

	/**
	 * System-generierte Liga-News für den Liga-Zentrale-"News"-Tab.
	 * Wichtig: Keine DB-Artikel für Details/Modul, sondern nur UI-Futter (ohne externe Links).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function getSystemLeagueNews(
		$leagueId,
		array $context,
		array $standings,
		array $formRows,
		array $topScorers,
		array $topAssists,
		array $topKeepers,
		$limit = 6
	) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return array();
		}

		// Stabilität: Wenn pro Spieltag bereits System-News gespeichert wurden,
		// immer diese laden. Dadurch "fix pro Spieltag" auch bei Reloads.
		$seasonId = (int) ($context['season_id'] ?? 0);
		if ($seasonId > 0 && class_exists('LeagueCentralNewsService')) {
			try {
				$mdRes = $this->_db->querySelect(
					'MAX(spieltag) AS md',
					'spiel',
					"liga_id = %d AND saison_id = %d AND spieltyp = 'Ligaspiel' AND COALESCE(berechnet,'0') = '1'",
					array($leagueId, $seasonId),
					1
				);
				$mdRow = $mdRes ? $mdRes->fetch_array() : null;
				if ($mdRes) $mdRes->free();

				$latestMd = (int) ($mdRow['md'] ?? 0);
				if ($latestMd > 0) {
					$stored = LeagueCentralNewsService::getItemsForMatchday($this->_db, $leagueId, $seasonId, $latestMd);
					if (count($stored) > 0) {
						// Trigger PRO Event actions (forum/stocks) auch für bereits gespeicherte Spieltage.
						try {
							LeagueCentralNewsService::maybeTriggerActionsForMatchday(
								$this->_websoccer,
								$this->_db,
								$leagueId,
								$seasonId,
								$latestMd
							);
						} catch (Exception $ignored) {}
						return array_slice($stored, 0, max(1, (int) $limit));
					}
				}
			} catch (Exception $e) {
				// Fallback: deterministisch generieren.
			}
		}

		$top = array_slice($standings, 0, 5);
		$flop = (count($standings) > 5) ? array_slice(array_reverse($standings), 0, 5) : array();
		$form = array_slice($formRows, 0, 5);

		$timeLabels = array('vor 30 Min.', 'vor 1 Std.', 'vor 2 Std.', 'vor 3 Std.', 'vor 5 Std.', 'vor 1 Tag.');
		$mkTimeLabel = function ($idx) use ($timeLabels) {
			return isset($timeLabels[(int) $idx]) ? (string) $timeLabels[(int) $idx] : ('vor ' . ((int) ($idx + 1) * 30) . ' Min.');
		};

		$ligaCountry = (string) ($context['country_name'] ?? '');
		$items = array();

		$teamFromRow = function (array $row) {
			return $this->normalizeTeamRow($row);
		};

		$pickHeroPlayer = function ($teamId) {
			return $this->pickBestPlayerForTeam((int) $teamId);
		};

		// 1) Titelrennen
		$team1 = isset($top[0]) ? $teamFromRow($top[0]) : array('id' => 0, 'name' => '', 'logo' => '');
		$team2 = isset($top[1]) ? $teamFromRow($top[1]) : $team1;
		$hero1 = ($team1['id'] > 0) ? $pickHeroPlayer($team1['id']) : null;
		if ($hero1 === null && isset($topScorers[0])) {
			$hero1 = array('picture' => (string) ($topScorers[0]['picture'] ?? ''), 'display_name' => (string) ($topScorers[0]['display_name'] ?? ''));
		}

		$p1 = (int) ($top[0]['sa_punkte'] ?? 0);
		$p2 = (int) ($top[1]['sa_punkte'] ?? 0);
		$diff = abs($p1 - $p2);
		$diffTxt = ($diff > 0) ? (' nur ' . $diff . ' Punkte auseinander') : ' enger denn je';

		$items[] = array(
			'is_system' => 1,
			'category' => 'titelkampf',
			'title' => 'Titelrennen spitzt sich zu',
			'excerpt' => trim('In ' . ($ligaCountry !== '' ? $ligaCountry : 'der Liga') . ' bleibt die Spitze heiß: ' . ($team1['name'] ?? 'Team') . ' und ' . ($team2['name'] ?? 'Team') . $diffTxt . '.'),
			'time_label' => $mkTimeLabel(0),
			'hero_player_picture' => (string) ($hero1['picture'] ?? ''),
			'hero_team_logo' => (string) ($team1['logo'] ?? ''),
			'hero_player_name' => (string) ($hero1['display_name'] ?? ''),
		);

		// 2) Revierderby (aus Top 4)
		$teamA = isset($top[2]) ? $teamFromRow($top[2]) : (isset($top[0]) ? $teamFromRow($top[0]) : array('id' => 0, 'name' => '', 'logo' => ''));
		$teamB = isset($top[3]) ? $teamFromRow($top[3]) : (isset($top[1]) ? $teamFromRow($top[1]) : $teamA);
		$hero2 = ($teamA['id'] > 0) ? $pickHeroPlayer($teamA['id']) : null;
		if ($hero2 === null && isset($topAssists[0])) {
			$hero2 = array('picture' => (string) ($topAssists[0]['picture'] ?? ''), 'display_name' => (string) ($topAssists[0]['display_name'] ?? ''));
		}
		$items[] = array(
			'is_system' => 1,
			'category' => 'spieltag_zusammenfassung',
			'title' => 'Hitziges Revierderby entfacht Stimmung',
			'excerpt' => trim('Vor dem Duell zwischen ' . ($teamA['name'] ?? 'Team') . ' und ' . ($teamB['name'] ?? 'Team') . ' steigt der Druck: Beide Seiten wollen ihre Position festigen und im Rhythmus bleiben.'),
			'time_label' => $mkTimeLabel(1),
			'hero_player_picture' => (string) ($hero2['picture'] ?? ''),
			'hero_team_logo' => (string) ($teamA['logo'] ?? ''),
			'hero_player_name' => (string) ($hero2['display_name'] ?? ''),
		);

		// 3) Krise (Bottom-Team)
		$crisisTeam = isset($flop[0]) ? $teamFromRow($flop[0]) : (isset($standings[count($standings) - 1]) ? $teamFromRow($standings[count($standings) - 1]) : array('id' => 0, 'name' => '', 'logo' => ''));
		$hero3 = ($crisisTeam['id'] > 0) ? $pickHeroPlayer($crisisTeam['id']) : null;
		if ($hero3 === null && isset($topKeepers[0])) {
			$hero3 = array('picture' => (string) ($topKeepers[0]['picture'] ?? ''), 'display_name' => (string) ($topKeepers[0]['display_name'] ?? ''));
		}
		$items[] = array(
			'is_system' => 1,
			'category' => 'krise',
			'title' => 'Krisenstimmung in ' . ($crisisTeam['name'] ?? 'Team'),
			'excerpt' => trim('Die letzten Leistungen lassen Fragen offen: ' . ($crisisTeam['name'] ?? 'Team') . ' steckt fest, die Erwartung wächst und die nächsten Punkte werden zum Prüfstein.'),
			'time_label' => $mkTimeLabel(2),
			'hero_player_picture' => (string) ($hero3['picture'] ?? ''),
			'hero_team_logo' => (string) ($crisisTeam['logo'] ?? ''),
			'hero_player_name' => (string) ($hero3['display_name'] ?? ''),
		);

		// 4) Trainer unter Druck (zweites Krisenteam)
		$trainerTeam = isset($flop[1]) ? $teamFromRow($flop[1]) : $crisisTeam;
		$hero4 = ($trainerTeam['id'] > 0) ? $pickHeroPlayer($trainerTeam['id']) : $hero3;
		if ($hero4 === null && isset($topAssists[0])) {
			$hero4 = array('picture' => (string) ($topAssists[0]['picture'] ?? ''), 'display_name' => (string) ($topAssists[0]['display_name'] ?? ''));
		}
		$items[] = array(
			'is_system' => 1,
			'category' => 'trainer_unter_druck',
			'title' => 'Trainer und Druck: ' . ($trainerTeam['name'] ?? 'Team'),
			'excerpt' => trim('Nach einer Serie ohne stabile Ergebnisse wächst der Druck auf ' . ($trainerTeam['name'] ?? 'den Trainerstab') . '. Medien und Fans erwarten endlich eine Reaktion – und die nächste Partie ist entscheidend.'),
			'time_label' => $mkTimeLabel(3),
			'hero_player_picture' => (string) ($hero4['picture'] ?? ''),
			'hero_team_logo' => (string) ($trainerTeam['logo'] ?? ''),
			'hero_player_name' => (string) ($hero4['display_name'] ?? ''),
		);

		// 5) Überraschungsteam (Formteam)
		$surpriseTeam = isset($form[0]) ? $teamFromRow($form[0]) : (isset($top[4]) ? $teamFromRow($top[4]) : array('id' => 0, 'name' => '', 'logo' => ''));
		$hero5 = ($surpriseTeam['id'] > 0) ? $pickHeroPlayer($surpriseTeam['id']) : null;
		if ($hero5 === null && isset($topScorers[1])) {
			$hero5 = array('picture' => (string) ($topScorers[1]['picture'] ?? ''), 'display_name' => (string) ($topScorers[1]['display_name'] ?? ''));
		}
		$items[] = array(
			'is_system' => 1,
			'category' => 'ueberraschungsteam',
			'title' => 'Überraschungsteam setzt Zeichen',
			'excerpt' => trim('Mit stabilen Auftritten überrascht ' . ($surpriseTeam['name'] ?? 'das Team') . '. Die Form zeigt Wirkung – und genau jetzt kann die Entwicklung den Unterschied machen.'),
			'time_label' => $mkTimeLabel(4),
			'hero_player_picture' => (string) ($hero5['picture'] ?? ''),
			'hero_team_logo' => (string) ($surpriseTeam['logo'] ?? ''),
			'hero_player_name' => (string) ($hero5['display_name'] ?? ''),
		);

		// 6) Spieler im Fokus (aus Top-Scorern/Assists)
		$focus = isset($topAssists[0]) ? $topAssists[0] : (isset($topScorers[0]) ? $topScorers[0] : (isset($topKeepers[0]) ? $topKeepers[0] : null));
		$focusTeamLogo = (string) ($focus['team_logo'] ?? ($focus['bild'] ?? ''));
		$items[] = array(
			'is_system' => 1,
			'category' => 'spieler_im_fokus',
			'title' => 'Spieler im Fokus: ' . (string) ($focus['display_name'] ?? $focus['kunstname'] ?? $focus['player_name'] ?? 'Star'),
			'excerpt' => 'Ein auffälliger Einfluss im Ligageschehen: Gerade in engen Momenten zeigt ' . (string) ($focus['display_name'] ?? 'der Spieler') . ' die Wirkung. Die Diskussion dreht sich um Einsatz, Timing und die nächste Beteiligung.',
			'time_label' => $mkTimeLabel(5),
			'hero_player_picture' => (string) ($focus['picture'] ?? ''),
			'hero_team_logo' => $focusTeamLogo,
			'hero_player_name' => (string) ($focus['display_name'] ?? ''),
		);

		$limit = max(1, min(20, (int) $limit));
		return array_slice($items, 0, $limit);
	}

	/**
	 * Normalisiert Team-Row (Standings/Form) auf id/name/logo.
	 *
	 * @return array{id:int,name:string,logo:string}
	 */
	private function normalizeTeamRow(array $row) {
		$id = 0;
		if (isset($row['id'])) $id = (int) $row['id'];
		elseif (isset($row['team_id'])) $id = (int) $row['team_id'];
		elseif (isset($row['verein_id'])) $id = (int) $row['verein_id'];
		elseif (isset($row['teamId'])) $id = (int) $row['teamId'];

		$name = '';
		if (isset($row['name'])) $name = (string) $row['name'];
		elseif (isset($row['team_name'])) $name = (string) $row['team_name'];
		elseif (isset($row['team'])) $name = (string) $row['team'];

		$logo = '';
		if (isset($row['bild'])) $logo = (string) $row['bild'];
		elseif (isset($row['team_logo'])) $logo = (string) $row['team_logo'];
		elseif (isset($row['logo'])) $logo = (string) $row['logo'];

		return array('id' => $id, 'name' => $name, 'logo' => $logo);
	}

	/**
	 * Adds multi-club logo hints for news thumbnails (e.g. title race/derby).
	 */
	private function decorateNewsVisuals(array $items, array $standings) {
		$top1 = isset($standings[0]) ? $this->normalizeTeamRow($standings[0]) : array('logo' => '');
		$top2 = isset($standings[1]) ? $this->normalizeTeamRow($standings[1]) : array('logo' => '');
		$top3 = isset($standings[2]) ? $this->normalizeTeamRow($standings[2]) : array('logo' => '');
		$top4 = isset($standings[3]) ? $this->normalizeTeamRow($standings[3]) : array('logo' => '');
		$newsBgPools = array(
			'titel' => $this->loadStorylineImagePool('news_titel_'),
			'derby' => $this->loadStorylineImagePool('news_derby_'),
			'krise' => $this->loadStorylineImagePool('news_krise_'),
			'trainer' => $this->loadStorylineImagePool('news_trainer_'),
			'ueberraschung' => $this->loadStorylineImagePool('news_ueberraschung_'),
			'spieler' => $this->loadStorylineImagePool('news_spieler_'),
			'fallback' => $this->loadStorylineImagePool('news_all_'),
		);
		$legacyPool = $this->loadStorylineImagePool('liga_news_custom_');
		if (!count($newsBgPools['fallback']) && count($legacyPool)) {
			$newsBgPools['fallback'] = $legacyPool;
		}

		foreach ($items as $idx => $it) {
			if (!is_array($it)) {
				continue;
			}
			$title = mb_strtolower((string) ($it['title'] ?? ''), 'UTF-8');
			$l1 = (string) ($it['hero_team_logo'] ?? '');
			$l2 = (string) ($it['hero_team_logo_2'] ?? '');

			if (($l1 === '' || $l2 === '') && strpos($title, 'titelrennen') !== false) {
				if ($l1 === '') $l1 = (string) ($top1['logo'] ?? '');
				if ($l2 === '') $l2 = (string) ($top2['logo'] ?? '');
			}
			if (($l1 === '' || $l2 === '') && (strpos($title, 'derby') !== false || strpos($title, 'duell') !== false)) {
				if ($l1 === '') $l1 = (string) ($top3['logo'] ?? $top1['logo'] ?? '');
				if ($l2 === '') $l2 = (string) ($top4['logo'] ?? $top2['logo'] ?? '');
			}

			$logos = array();
			if ($l1 !== '') $logos[] = $l1;
			if ($l2 !== '' && !in_array($l2, $logos, true)) $logos[] = $l2;

			$items[$idx]['hero_team_logo'] = $l1;
			$items[$idx]['hero_team_logo_2'] = $l2;
			$items[$idx]['hero_team_logos'] = $logos;
			$seedBase = (string) (($it['title'] ?? '') . '|' . $idx . '|' . ($it['category'] ?? ''));
			$titleKey = mb_strtolower((string) ($it['title'] ?? ''), 'UTF-8');
			$categoryKey = mb_strtolower(trim((string) ($it['category'] ?? '')), 'UTF-8');
			$pool = $newsBgPools['fallback'];
			if (in_array($categoryKey, array('titelkampf', 'titel', 'title_race'), true)) {
				$pool = count($newsBgPools['titel']) ? $newsBgPools['titel'] : $pool;
			} elseif (in_array($categoryKey, array('derby', 'duell', 'rivalry'), true)) {
				$pool = count($newsBgPools['derby']) ? $newsBgPools['derby'] : $pool;
			} elseif (in_array($categoryKey, array('krise', 'crisis'), true)) {
				$pool = count($newsBgPools['krise']) ? $newsBgPools['krise'] : $pool;
			} elseif (in_array($categoryKey, array('trainer_unter_druck', 'trainer', 'coach_pressure'), true)) {
				$pool = count($newsBgPools['trainer']) ? $newsBgPools['trainer'] : $pool;
			} elseif (in_array($categoryKey, array('ueberraschungsteam', 'überraschungsteam', 'surprise'), true)) {
				$pool = count($newsBgPools['ueberraschung']) ? $newsBgPools['ueberraschung'] : $pool;
			} elseif (in_array($categoryKey, array('spieler_im_fokus', 'spieler', 'player_focus'), true)) {
				$pool = count($newsBgPools['spieler']) ? $newsBgPools['spieler'] : $pool;
			} elseif (strpos($titleKey, 'titelrennen') !== false || strpos($titleKey, 'spitze') !== false) {
				$pool = count($newsBgPools['titel']) ? $newsBgPools['titel'] : $pool;
			} elseif (strpos($titleKey, 'derby') !== false || strpos($titleKey, 'duell') !== false || strpos($titleKey, 'revierderby') !== false) {
				$pool = count($newsBgPools['derby']) ? $newsBgPools['derby'] : $pool;
			} elseif (strpos($titleKey, 'krise') !== false) {
				$pool = count($newsBgPools['krise']) ? $newsBgPools['krise'] : $pool;
			} elseif (strpos($titleKey, 'trainer') !== false || strpos($titleKey, 'druck') !== false) {
				$pool = count($newsBgPools['trainer']) ? $newsBgPools['trainer'] : $pool;
			} elseif (strpos($titleKey, 'überraschung') !== false || strpos($titleKey, 'ueberraschung') !== false) {
				$pool = count($newsBgPools['ueberraschung']) ? $newsBgPools['ueberraschung'] : $pool;
			} elseif (strpos($titleKey, 'spieler') !== false || strpos($titleKey, 'fokus') !== false) {
				$pool = count($newsBgPools['spieler']) ? $newsBgPools['spieler'] : $pool;
			}
			$items[$idx]['bg_news_thumb'] = $this->pickPoolImageByIndex($pool, $seedBase . '|thumb', $idx);
			$heroOffset = count($pool) > 1 ? ($idx + 1) : $idx;
			$items[$idx]['bg_news_hero'] = $this->pickPoolImageByIndex($pool, $seedBase . '|hero', $heroOffset);
		}
		return $items;
	}

	/**
	 * @return array<int,string>
	 */
	private function loadStorylineImagePool($prefix) {
		$prefix = trim((string) $prefix);
		if ($prefix === '') {
			return array();
		}
		$dir = __DIR__ . '/../../img/storylines';
		if (!is_dir($dir)) {
			return array();
		}
		$files = @scandir($dir);
		if (!is_array($files)) {
			return array();
		}
		$pool = array();
		$regex = '/^' . preg_quote($prefix, '/') . '([0-9]+)\.(png|jpg|jpeg|webp)$/i';
		foreach ($files as $file) {
			if (!is_string($file)) {
				continue;
			}
			if (preg_match($regex, $file, $m)) {
				$pool[(int) $m[1]] = $file;
			}
		}
		if (!count($pool)) {
			return array();
		}
		ksort($pool, SORT_NUMERIC);
		return array_values($pool);
	}

	private function pickPoolImage(array $pool, $seed) {
		if (!count($pool)) {
			return '';
		}
		$idx = abs((int) crc32((string) $seed)) % count($pool);
		return (string) ($pool[$idx] ?? '');
	}

	private function pickPoolImageByIndex(array $pool, $seed, $offset) {
		if (!count($pool)) {
			return '';
		}
		$base = abs((int) crc32((string) $seed));
		$idx = ($base + max(0, (int) $offset)) % count($pool);
		return (string) ($pool[$idx] ?? '');
	}

	/**
	 * Pickt den spielstärksten/gefährlichsten Spieler für einen Verein (Hero-Thumb).
	 *
	 * @return array{player_id:int,picture:string,display_name:string}|null
	 */
	private function pickBestPlayerForTeam($teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return null;

		$sql = "SELECT
				P.id,
				P.vorname,
				P.nachname,
				P.kunstname,
				P.picture,
				P.w_staerke,
				P.st_tore,
				P.st_assists
			FROM spieler P
			WHERE P.verein_id = " . $teamId . " AND P.status = '1'
			ORDER BY P.w_staerke DESC, P.st_tore DESC, P.st_assists DESC, P.id ASC
			LIMIT 1";

		$res = @$this->_db->connection->query($sql);
		if (!$res) {
			return null;
		}
		$row = $res->fetch_assoc();
		$res->free();
		if (!$row) {
			return null;
		}

		return array(
			'player_id' => (int) ($row['id'] ?? 0),
			'picture' => (string) ($row['picture'] ?? ''),
			'display_name' => $this->playerDisplayName($row),
		);
	}

	private function buildEconomyData($leagueId, array $context, array $standings) {
		$seasonName = (string) ($context['season_name'] ?? '');
		$seasonId = (int) ($context['season_id'] ?? 0);
		$countryCode = strtoupper((string) ($context['country_code'] ?? ''));
		$tvSummary = array();
		if (class_exists('TvRightsService')) {
			try {
				TvRightsService::ensureSchema($this->_db);
				$tvSummary = TvRightsService::getCountryPayoutSummary($this->_db, $seasonName, $countryCode);
			} catch (Exception $e) {
				$tvSummary = array();
			}
		}
		$tvRows = array();
		if (class_exists('TvRightsService')) {
			try {
				$tvRows = TvRightsService::getClubPayoutDetailsForSeason($this->_db, $seasonName, $countryCode, 5);
			} catch (Exception $e) {
				$tvRows = array();
			}
		}
		$prizeRows = array();
		if (class_exists('LeaguePrizeMoneyService')) {
			try {
				LeaguePrizeMoneyService::ensureSchema($this->_db);
				LeaguePrizeMoneyService::ensureDefaultsForLeague($this->_db, (int) $leagueId, max(12, count($standings)));
			} catch (Exception $e) {
				// ignore
			}
		}
		foreach ($standings as $row) {
			$rank = (int) ($row['rank'] ?? 0);
			$amount = class_exists('LeaguePrizeMoneyService')
				? (int) LeaguePrizeMoneyService::getAmountForLeagueAndRank($this->_db,(int)$leagueId,$rank,$seasonId)
				: 0;
			$prizeRows[] = array(
				'rank' => $rank,
				'team_id' => (int) ($row['id'] ?? ($row['verein_id'] ?? 0)),
				'team_name' => (string) ($row['name'] ?? ''),
				'team_logo' => (string) ($row['bild'] ?? ''),
				'amount' => $amount,
			);
		}
		$s = $this->_db->querySelect(
			'AVG(S.b_spiel + S.b_heimzuschlag + S.b_sieg) AS avg_level, SUM(S.b_spiel + S.b_heimzuschlag + S.b_sieg) AS sum_level',
			'verein V INNER JOIN sponsor S ON S.id = V.sponsor_id',
			"V.liga_id = %d AND V.status = '1' AND V.nationalteam = '0'",
			(int) $leagueId,
			1
		);
		$sr = $s->fetch_array();
		$s->free();

		$sponsorMarket = array();
		$sqlSponsorMarket = "SELECT S.name AS sponsor_name, COUNT(*) AS club_count
			FROM verein V
			INNER JOIN sponsor S ON S.id = V.sponsor_id
			WHERE V.liga_id = " . (int) $leagueId . " AND V.status = '1' AND V.nationalteam = '0' AND V.sponsor_id IS NOT NULL AND V.sponsor_id > 0
			GROUP BY S.id, S.name
			ORDER BY club_count DESC, S.name ASC
			LIMIT 5";
		$sm = @$this->_db->connection->query($sqlSponsorMarket);
		if ($sm) {
			while ($row = $sm->fetch_assoc()) {
				$sponsorMarket[] = array(
					'sponsor_name' => (string) ($row['sponsor_name'] ?? ''),
					'club_count' => (int) ($row['club_count'] ?? 0),
				);
			}
			$sm->free();
		}

		// Wirtschafts-Highlight: Persistiert (kein Reload-Reroll), nur bei Trigger-Momenten neu.
		$latestMd = 1;
		if ($seasonId > 0) {
			try {
				$mdRes = $this->_db->querySelect(
					'MAX(spieltag) AS md',
					'spiel',
					"liga_id = %d AND saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'",
					array((int) $leagueId, (int) $seasonId),
					1
				);
				$mdRow = $mdRes ? $mdRes->fetch_array() : null;
				if ($mdRes) $mdRes->free();
				$latestMd = max(1, (int) ($mdRow['md'] ?? 1));
			} catch (Exception $e) {
				$latestMd = 1;
			}
		}

		$topPrize = isset($prizeRows[0]) ? $prizeRows[0] : array();
		$bottomPrize = (count($prizeRows) > 0) ? $prizeRows[count($prizeRows) - 1] : array();
		$topClubName = (string) ($topPrize['team_name'] ?? '');
		$bottomClubName = (string) ($bottomPrize['team_name'] ?? '');
		$bottomAmount = (int) ($bottomPrize['amount'] ?? 0);
		$topAmount = (int) ($topPrize['amount'] ?? 0);

		$contractAnnual = (int) ($tvSummary['contract_annual_total'] ?? 0);
		if ($contractAnnual < 1) {
			$contractAnnual = (int) ($tvSummary['clubs_total'] ?? 0) + (int) ($tvSummary['federation_total'] ?? 0);
			if ($contractAnnual > 0) {
				$tvSummary['contract_annual_total'] = $contractAnnual;
			}
		}
		$tvRows = $this->normalizeTvRows($tvRows, $standings, $tvSummary, $contractAnnual);
		$topSponsorName = isset($sponsorMarket[0]['sponsor_name']) ? (string) $sponsorMarket[0]['sponsor_name'] : '';
		$topSponsorClubs = isset($sponsorMarket[0]['club_count']) ? (int) $sponsorMarket[0]['club_count'] : 0;

		$leagueName = '';
		try {
			if (class_exists('LeagueDataService')) {
				$leagueInfo = LeagueDataService::getLeagueById($this->_websoccer, $this->_db, (int) $leagueId);
				$leagueName = (string) ($leagueInfo['league_name'] ?? ($leagueInfo['name'] ?? ''));
			}
		} catch (Exception $e) {
			$leagueName = '';
		}

		$baseVars = array(
			'contractAnnual' => $contractAnnual,
			'country_code' => $countryCode,
			'season_name' => $seasonName,
			'topAmount' => $topAmount,
			'bottomAmount' => $bottomAmount,
			'topClubName' => $topClubName,
			'bottomClubName' => $bottomClubName,
			'topSponsorName' => $topSponsorName,
			'topSponsorClubs' => $topSponsorClubs,
		);

		$highlight = array();
		if (class_exists('LeagueEconomyNewsService')) {
			try {
				$highlight = LeagueEconomyNewsService::getEconomyHighlightForMatchday(
					$this->_db,
					$leagueId,
					$seasonId,
					$latestMd,
					$baseVars,
					$leagueName
				);
			} catch (Exception $e) {
				$highlight = array();
			}
		}

		$trendPills = array();
		$trendPills[] = array(
			'label' => 'Saison',
			'value' => (strlen($seasonName) ? $seasonName : '—')
		);
		$trendPills[] = array(
			'label' => 'TV-Volumen',
			'value' => number_format(max(0, (int) $contractAnnual), 0, ',', '.') . ' €'
		);
		if (strlen($topSponsorName) && $topSponsorClubs > 0) {
			$trendPills[] = array(
				'label' => 'Top-Sponsor',
				'value' => $topSponsorName . ' → ' . $topSponsorClubs . ' Clubs'
			);
		} else {
			$trendPills[] = array(
				'label' => 'Sponsoren',
				'value' => 'Markt noch ohne Dominanz'
			);
		}

		if (!is_array($highlight) || empty($highlight)) {
			$leagueLabel = strlen($leagueName) ? $leagueName : 'Die Liga';
			$tvLabel = number_format(max(0, (int) $contractAnnual), 0, ',', '.') . ' €';
			$txtParts = array();
			$txtParts[] = $leagueLabel . (strlen($seasonName) ? (' in ' . $seasonName) : '') . ':';
			$txtParts[] = 'TV-Gesamtvolumen aktuell ' . $tvLabel . '.';
			if (strlen($topClubName) && $topAmount > 0) {
				$txtParts[] = 'An der Spitze der Ausschüttung steht ' . $topClubName . ' (' . number_format($topAmount, 0, ',', '.') . ' €).';
			}
			if (strlen($topSponsorName) && $topSponsorClubs > 0) {
				$txtParts[] = 'Im Sponsor-Markt ist ' . $topSponsorName . ' mit ' . $topSponsorClubs . ' Clubs derzeit am stärksten vertreten.';
			} else {
				$txtParts[] = 'Der Sponsor-Markt wirkt aktuell noch breit verteilt.';
			}
			$highlight = array(
				'event_key' => '',
				'title' => 'Finanz News: Überblick',
				'text' => implode(' ', $txtParts),
				'mood_class' => ($contractAnnual > 0 ? 'lc-fin-pos' : 'lc-fin-gold'),
				'badge' => ($contractAnnual > 0 ? 'TV' : 'INFO'),
				'spieltag' => $latestMd,
			);
		}

		return array(
			'prize_rows' => $prizeRows,
			'prize_total' => array_sum(array_map(function($row) {
				return (int) ($row['amount'] ?? 0);
			}, $prizeRows)),
			'tv' => $tvSummary,
			'tv_rows' => $tvRows,
			'sponsor_avg' => (int) ($sr['avg_level'] ?? 0),
			'sponsor_sum' => (int) ($sr['sum_level'] ?? 0),
			'sponsor_market' => $sponsorMarket,
			'highlight' => $highlight,
			'trend_pills' => $trendPills,
		);
	}

	private function normalizeTvRows(array $tvRows, array $standings, array &$tvSummary, $contractAnnual) {
		$out = array();
		foreach ($tvRows as $idx => $row) {
			$amount = (int) ($row['total_amount'] ?? ($row['amount'] ?? 0));
			if ($amount < 1) {
				continue;
			}
			$out[] = array(
				'rank' => $idx + 1,
				'team_id' => (int) ($row['team_id'] ?? 0),
				'team_name' => (string) ($row['team_name'] ?? ''),
				'team_logo' => (string) ($row['team_logo'] ?? ($row['bild'] ?? '')),
				'amount' => $amount,
			);
		}
		if (count($out)) {
			if ((int) ($tvSummary['clubs_total'] ?? 0) < 1) {
				$tvSummary['clubs_total'] = array_sum(array_map(function($row) {
					return (int) ($row['amount'] ?? 0);
				}, $out));
			}
			return $out;
		}
		$teamCount = max(1, count($standings));
		$clubsPool = (int) ($tvSummary['clubs_total'] ?? 0);
		if ($clubsPool < 1 && (int) $contractAnnual > 0) {
			$clubsPool = (int) floor(((int) $contractAnnual) * 0.85);
			$tvSummary['clubs_total'] = $clubsPool;
		}
		if ($clubsPool < 1) {
			return array();
		}
		$baseAmount = (int) floor($clubsPool / $teamCount);
		foreach (array_slice($standings, 0, 5) as $idx => $row) {
			$out[] = array(
				'rank' => $idx + 1,
				'team_id' => (int) ($row['id'] ?? ($row['verein_id'] ?? 0)),
				'team_name' => (string) ($row['name'] ?? ''),
				'team_logo' => (string) ($row['bild'] ?? ''),
				'amount' => $baseAmount,
			);
		}
		return $out;
	}

	private function buildRecordData($leagueId) {
		$out = array(
			'record_champion' => null,
			'last_champions' => array(),
			'highest_win' => null,
			'highest_scoring_match' => null,
			'worst_season' => null,
			'most_goals_player' => null,
			'most_assists_player' => null,
			'most_appearances_player' => null,
			'most_goals_single_match_player' => null,
			'best_keeper' => null,
			'most_motm_player' => null,
			'most_totd_player' => null,
			'most_wins_team' => null,
			'most_losses_team' => null,
			'top_joker_player' => null,
			'most_subbed_in_player' => null,
			'most_subbed_out_player' => null,
			'most_titles_manager' => null,
		);

		// Rekordmeister + letzte Meister via finaler Ligatabelle pro Saison.
		$sqlRecordChampion = "SELECT
				H.team_id,
				V.name AS team_name,
				V.bild AS team_logo,
				COUNT(*) AS titles,
				MIN(S.id) AS first_season_id,
				MAX(S.id) AS last_season_id
			FROM leaguehistory H
			INNER JOIN saison S ON S.id = H.season_id
			INNER JOIN (
				SELECT LH.season_id, MAX(LH.matchday) AS final_md
				FROM leaguehistory LH
				INNER JOIN saison SS ON SS.id = LH.season_id
				WHERE SS.liga_id = " . (int) $leagueId . "
				GROUP BY LH.season_id
			) F ON F.season_id = H.season_id AND F.final_md = H.matchday
			INNER JOIN verein V ON V.id = H.team_id
			WHERE S.liga_id = " . (int) $leagueId . " AND H.rank = 1
			GROUP BY H.team_id, V.name, V.bild
			ORDER BY titles DESC, last_season_id DESC, V.name ASC
			LIMIT 1";
		$rrc = @$this->_db->connection->query($sqlRecordChampion);
		$rowRC = $rrc ? $rrc->fetch_assoc() : null;
		if ($rrc) { $rrc->free(); }
		if ($rowRC) {
			$out['record_champion'] = $rowRC;
		}

		$sqlLastChampions = "SELECT
				S.id AS season_id,
				S.name AS season_name,
				H.team_id,
				V.name AS team_name,
				V.bild AS team_logo,
				U.id AS user_id,
				U.nick AS manager_name
			FROM leaguehistory H
			INNER JOIN saison S ON S.id = H.season_id
			INNER JOIN (
				SELECT LH.season_id, MAX(LH.matchday) AS final_md
				FROM leaguehistory LH
				INNER JOIN saison SS ON SS.id = LH.season_id
				WHERE SS.liga_id = " . (int) $leagueId . "
				GROUP BY LH.season_id
			) F ON F.season_id = H.season_id AND F.final_md = H.matchday
			INNER JOIN verein V ON V.id = H.team_id
			LEFT JOIN user U ON U.id = H.user_id
			WHERE S.liga_id = " . (int) $leagueId . " AND H.rank = 1
			ORDER BY S.id DESC
			LIMIT 5";
		$rlc = @$this->_db->connection->query($sqlLastChampions);
		if ($rlc) {
			while ($row = $rlc->fetch_assoc()) {
				$out['last_champions'][] = $row;
			}
			$rlc->free();
		}

		$sqlWin = "SELECT
				M.home_tore, M.gast_tore,
				H.name AS home_name, H.bild AS home_logo,
				G.name AS guest_name, G.bild AS guest_logo,
				S.name AS season_name
			FROM spiel M
			INNER JOIN verein H ON H.id = M.home_verein
			INNER JOIN verein G ON G.id = M.gast_verein
			LEFT JOIN saison S ON S.id = M.saison_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			ORDER BY ABS(M.home_tore - M.gast_tore) DESC, (M.home_tore + M.gast_tore) DESC, M.id ASC
			LIMIT 1";
		$rw = @$this->_db->connection->query($sqlWin);
		$rowW = $rw ? $rw->fetch_assoc() : null;
		if ($rw) { $rw->free(); }
		if ($rowW) {
			$out['highest_win'] = $rowW;
		}

		$sqlHighScoringMatch = "SELECT
				M.home_tore, M.gast_tore, H.name AS home_name, G.name AS guest_name, S.name AS season_name,
				(M.home_tore + M.gast_tore) AS total_goals
			FROM spiel M
			INNER JOIN verein H ON H.id = M.home_verein
			INNER JOIN verein G ON G.id = M.gast_verein
			LEFT JOIN saison S ON S.id = M.saison_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			ORDER BY total_goals DESC, ABS(M.home_tore - M.gast_tore) ASC, M.id ASC
			LIMIT 1";
		$rhsm = @$this->_db->connection->query($sqlHighScoringMatch);
		$rowHsm = $rhsm ? $rhsm->fetch_assoc() : null;
		if ($rhsm) { $rhsm->free(); }
		if ($rowHsm) {
			$out['highest_scoring_match'] = $rowHsm;
		}

		$sqlWorstSeason = "SELECT
				S.id AS season_id,
				S.name AS season_name,
				V.id AS team_id,
				V.name AS team_name,
				V.bild AS team_logo,
				H.rank,
				T.total_points,
				T.total_goals,
				T.total_goalsreceived,
				T.total_goalsdiff,
				T.total_losses
			FROM team_league_statistics T
			INNER JOIN saison S ON S.id = T.season_id
			INNER JOIN verein V ON V.id = T.team_id
			INNER JOIN (
				SELECT LH.team_id, LH.season_id, LH.rank
				FROM leaguehistory LH
				INNER JOIN (
					SELECT season_id, MAX(matchday) AS final_md
					FROM leaguehistory
					GROUP BY season_id
				) F ON F.season_id = LH.season_id AND F.final_md = LH.matchday
			) H ON H.team_id = T.team_id AND H.season_id = T.season_id
			WHERE S.liga_id = " . (int) $leagueId . " AND S.beendet = '1'
			ORDER BY T.total_points ASC, T.total_goalsdiff ASC, T.total_losses DESC, H.rank DESC, S.id DESC
			LIMIT 1";
		$rws = @$this->_db->connection->query($sqlWorstSeason);
		$rowWs = $rws ? $rws->fetch_assoc() : null;
		if ($rws) { $rws->free(); }
		if ($rowWs) {
			$out['worst_season'] = $rowWs;
		}

		$sqlGoals = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				SUM(COALESCE(B.tore,0)) AS goals,
				COUNT(DISTINCT M.id) AS matches
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.id, V.name, V.bild
			ORDER BY goals DESC, matches ASC, P.id ASC
			LIMIT 1";
		$rg = @$this->_db->connection->query($sqlGoals);
		$rowG = $rg ? $rg->fetch_assoc() : null;
		if ($rg) { $rg->free(); }
		if ($rowG) {
			$rowG['display_name'] = $this->playerDisplayName($rowG);
			$out['most_goals_player'] = $rowG;
		}

		$sqlAssists = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				SUM(COALESCE(B.assists,0)) AS assists,
				COUNT(DISTINCT M.id) AS matches
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture
			ORDER BY assists DESC, matches ASC, P.id ASC
			LIMIT 1";
		$ra = @$this->_db->connection->query($sqlAssists);
		$rowA = $ra ? $ra->fetch_assoc() : null;
		if ($ra) { $ra->free(); }
		if ($rowA) {
			$rowA['display_name'] = $this->playerDisplayName($rowA);
			$out['most_assists_player'] = $rowA;
		}

		$sqlApps = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				COUNT(DISTINCT M.id) AS matches
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND COALESCE(B.minuten_gespielt,0) > 0
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture
			ORDER BY matches DESC, P.id ASC
			LIMIT 1";
		$rap = @$this->_db->connection->query($sqlApps);
		$rowAp = $rap ? $rap->fetch_assoc() : null;
		if ($rap) { $rap->free(); }
		if ($rowAp) {
			$rowAp['display_name'] = $this->playerDisplayName($rowAp);
			$out['most_appearances_player'] = $rowAp;
		}

		$sqlSingleMatchGoals = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				V.name AS team_name, S.name AS season_name,
				MAX(COALESCE(B.tore,0)) AS goals_in_match
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			LEFT JOIN saison S ON S.id = M.saison_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.name, S.name
			ORDER BY goals_in_match DESC, P.id ASC
			LIMIT 1";
		$rsmg = @$this->_db->connection->query($sqlSingleMatchGoals);
		$rowSmg = $rsmg ? $rsmg->fetch_assoc() : null;
		if ($rsmg) { $rsmg->free(); }
		if ($rowSmg) {
			$rowSmg['display_name'] = $this->playerDisplayName($rowSmg);
			$out['most_goals_single_match_player'] = $rowSmg;
		}

		$sqlK = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				SUM(CASE WHEN IF(B.team_id = M.home_verein, M.gast_tore, M.home_tore) = 0 THEN 1 ELSE 0 END) AS clean_sheets
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND B.position_main = 'T'
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.id, V.name, V.bild
			ORDER BY clean_sheets DESC, P.id ASC
			LIMIT 1";
		$rk = @$this->_db->connection->query($sqlK);
		$rowK = $rk ? $rk->fetch_assoc() : null;
		if ($rk) { $rk->free(); }
		if (!$rowK) {
			$sqlK = "SELECT
					P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
					V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
					SUM(CASE WHEN IF(B.team_id = M.home_verein, M.gast_tore, M.home_tore) = 0 THEN 1 ELSE 0 END) AS clean_sheets
				FROM spiel_berechnung B
				INNER JOIN spiel M ON M.id = B.spiel_id
				INNER JOIN spieler P ON P.id = B.spieler_id
				INNER JOIN verein V ON V.id = B.team_id
				WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND P.position_main = 'T'
				GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.id, V.name, V.bild
				ORDER BY clean_sheets DESC, P.id ASC
				LIMIT 1";
			$rk = @$this->_db->connection->query($sqlK);
			$rowK = $rk ? $rk->fetch_assoc() : null;
			if ($rk) { $rk->free(); }
		}
		if (!$rowK) {
			$sqlK = "SELECT
					P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
					V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
					0 AS clean_sheets
				FROM spieler P
				INNER JOIN verein V ON V.id = P.verein_id
				WHERE V.liga_id = " . (int) $leagueId . " AND P.status = '1' AND P.position_main = 'T'
				ORDER BY P.w_staerke DESC, P.id ASC
				LIMIT 1";
			$rk = @$this->_db->connection->query($sqlK);
			$rowK = $rk ? $rk->fetch_assoc() : null;
			if ($rk) { $rk->free(); }
		}
		if ($rowK) {
			$rowK['display_name'] = $this->playerDisplayName($rowK);
			$out['best_keeper'] = $rowK;
		}

		$motmSchemaOk = class_exists('MatchAwardsService') ? MatchAwardsService::ensureSchema($this->_db) : false;
		if ($motmSchemaOk) {
			$sqlMotm = "SELECT
					P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
					COUNT(*) AS motm_count
				FROM spiel M
				INNER JOIN spieler P ON P.id = M.motm_player_id
				WHERE M.liga_id = " . (int) $leagueId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND M.motm_player_id IS NOT NULL
				GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture
				ORDER BY motm_count DESC, P.id ASC
				LIMIT 1";
			$rm = @$this->_db->connection->query($sqlMotm);
			$rowM = $rm ? $rm->fetch_assoc() : null;
			if ($rm) { $rm->free(); }
			if ($rowM) {
				$rowM['display_name'] = $this->playerDisplayName($rowM);
				$out['most_motm_player'] = $rowM;
			}
		}

		$sqlTotd = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				COUNT(*) AS totd_count
			FROM teamoftheday T
			INNER JOIN saison S ON S.id = T.season_id
			INNER JOIN spieler P ON P.id = T.player_id
			WHERE S.liga_id = " . (int) $leagueId . "
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture
			ORDER BY totd_count DESC, P.id ASC
			LIMIT 1";
		$rt = @$this->_db->connection->query($sqlTotd);
		$rowT = $rt ? $rt->fetch_assoc() : null;
		if ($rt) { $rt->free(); }
		if ($rowT) {
			$rowT['display_name'] = $this->playerDisplayName($rowT);
			$out['most_totd_player'] = $rowT;
		}

		$sqlWinsTeam = "SELECT
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				SUM(T.total_wins) AS wins
			FROM team_league_statistics T
			INNER JOIN saison S ON S.id = T.season_id
			INNER JOIN verein V ON V.id = T.team_id
			WHERE S.liga_id = " . (int) $leagueId . "
			GROUP BY V.id, V.name, V.bild
			ORDER BY wins DESC, V.name ASC
			LIMIT 1";
		$rwt = @$this->_db->connection->query($sqlWinsTeam);
		$rowWt = $rwt ? $rwt->fetch_assoc() : null;
		if ($rwt) { $rwt->free(); }
		if ($rowWt) {
			$out['most_wins_team'] = $rowWt;
		}

		$sqlLossesTeam = "SELECT
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				SUM(T.total_losses) AS losses
			FROM team_league_statistics T
			INNER JOIN saison S ON S.id = T.season_id
			INNER JOIN verein V ON V.id = T.team_id
			WHERE S.liga_id = " . (int) $leagueId . "
			GROUP BY V.id, V.name, V.bild
			ORDER BY losses DESC, V.name ASC
			LIMIT 1";
		$rlt = @$this->_db->connection->query($sqlLossesTeam);
		$rowLt = $rlt ? $rlt->fetch_assoc() : null;
		if ($rlt) { $rlt->free(); }
		if ($rowLt) {
			$out['most_losses_team'] = $rowLt;
		}

		$sqlTopJoker = "SELECT
				J.player_id,
				P.vorname, P.nachname, P.kunstname, P.picture,
				SUM(COALESCE(B.tore,0)) AS joker_goals
			FROM (
				SELECT id AS spiel_id, home_w1_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w1_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, home_w2_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w2_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, home_w3_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w3_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, home_w4_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w4_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, home_w5_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w5_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, gast_w1_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w1_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, gast_w2_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w2_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, gast_w3_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w3_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, gast_w4_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w4_rein IS NOT NULL
				UNION ALL SELECT id AS spiel_id, gast_w5_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w5_rein IS NOT NULL
			) J
			INNER JOIN spiel_berechnung B ON B.spiel_id = J.spiel_id AND B.spieler_id = J.player_id
			INNER JOIN spieler P ON P.id = J.player_id
			GROUP BY J.player_id, P.vorname, P.nachname, P.kunstname, P.picture
			ORDER BY joker_goals DESC, J.player_id ASC
			LIMIT 1";
		$rtj = @$this->_db->connection->query($sqlTopJoker);
		$rowTj = $rtj ? $rtj->fetch_assoc() : null;
		if ($rtj) { $rtj->free(); }
		if ($rowTj) {
			$rowTj['display_name'] = $this->playerDisplayName($rowTj);
			$out['top_joker_player'] = $rowTj;
		}

		$sqlSubIn = "SELECT
				X.player_id,
				P.vorname, P.nachname, P.kunstname, P.picture,
				COUNT(*) AS sub_in_count
			FROM (
				SELECT home_w1_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w1_rein IS NOT NULL
				UNION ALL SELECT home_w2_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w2_rein IS NOT NULL
				UNION ALL SELECT home_w3_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w3_rein IS NOT NULL
				UNION ALL SELECT home_w4_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w4_rein IS NOT NULL
				UNION ALL SELECT home_w5_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w5_rein IS NOT NULL
				UNION ALL SELECT gast_w1_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w1_rein IS NOT NULL
				UNION ALL SELECT gast_w2_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w2_rein IS NOT NULL
				UNION ALL SELECT gast_w3_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w3_rein IS NOT NULL
				UNION ALL SELECT gast_w4_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w4_rein IS NOT NULL
				UNION ALL SELECT gast_w5_rein AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w5_rein IS NOT NULL
			) X
			INNER JOIN spieler P ON P.id = X.player_id
			GROUP BY X.player_id, P.vorname, P.nachname, P.kunstname, P.picture
			ORDER BY sub_in_count DESC, X.player_id ASC
			LIMIT 1";
		$rsi = @$this->_db->connection->query($sqlSubIn);
		$rowSi = $rsi ? $rsi->fetch_assoc() : null;
		if ($rsi) { $rsi->free(); }
		if ($rowSi) {
			$rowSi['display_name'] = $this->playerDisplayName($rowSi);
			$out['most_subbed_in_player'] = $rowSi;
		}

		$sqlSubOut = "SELECT
				X.player_id,
				P.vorname, P.nachname, P.kunstname, P.picture,
				COUNT(*) AS sub_out_count
			FROM (
				SELECT home_w1_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w1_raus IS NOT NULL
				UNION ALL SELECT home_w2_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w2_raus IS NOT NULL
				UNION ALL SELECT home_w3_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w3_raus IS NOT NULL
				UNION ALL SELECT home_w4_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w4_raus IS NOT NULL
				UNION ALL SELECT home_w5_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND home_w5_raus IS NOT NULL
				UNION ALL SELECT gast_w1_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w1_raus IS NOT NULL
				UNION ALL SELECT gast_w2_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w2_raus IS NOT NULL
				UNION ALL SELECT gast_w3_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w3_raus IS NOT NULL
				UNION ALL SELECT gast_w4_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w4_raus IS NOT NULL
				UNION ALL SELECT gast_w5_raus AS player_id FROM spiel WHERE liga_id = " . (int) $leagueId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1' AND gast_w5_raus IS NOT NULL
			) X
			INNER JOIN spieler P ON P.id = X.player_id
			GROUP BY X.player_id, P.vorname, P.nachname, P.kunstname, P.picture
			ORDER BY sub_out_count DESC, X.player_id ASC
			LIMIT 1";
		$rso = @$this->_db->connection->query($sqlSubOut);
		$rowSo = $rso ? $rso->fetch_assoc() : null;
		if ($rso) { $rso->free(); }
		if ($rowSo) {
			$rowSo['display_name'] = $this->playerDisplayName($rowSo);
			$out['most_subbed_out_player'] = $rowSo;
		}

		$sqlManagerTitles = "SELECT
				U.id AS user_id,
				U.nick AS manager_name,
				COUNT(*) AS titles
			FROM leaguehistory H
			INNER JOIN saison S ON S.id = H.season_id
			INNER JOIN (
				SELECT LH.season_id, MAX(LH.matchday) AS final_md
				FROM leaguehistory LH
				INNER JOIN saison SS ON SS.id = LH.season_id
				WHERE SS.liga_id = " . (int) $leagueId . "
				GROUP BY LH.season_id
			) F ON F.season_id = H.season_id AND F.final_md = H.matchday
			INNER JOIN user U ON U.id = H.user_id
			WHERE S.liga_id = " . (int) $leagueId . " AND H.rank = 1 AND H.user_id IS NOT NULL
			GROUP BY U.id, U.nick
			ORDER BY titles DESC, U.nick ASC
			LIMIT 1";
		$rmt = @$this->_db->connection->query($sqlManagerTitles);
		$rowMT = $rmt ? $rmt->fetch_assoc() : null;
		if ($rmt) { $rmt->free(); }
		if ($rowMT) {
			$out['most_titles_manager'] = $rowMT;
		}

		return $out;
	}

	private function buildLeagueStats($leagueId, array $context) {
		$sqlP = "SELECT
				AVG(P.age) AS avg_age,
				AVG(P.w_staerke) AS avg_strength,
				SUM(P.marktwert) AS total_market_value
			FROM spieler P
			INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . (int) $leagueId . " AND V.status = '1' AND V.nationalteam = '0' AND P.status = '1'";
		$rp = @$this->_db->connection->query($sqlP);
		$prow = $rp ? $rp->fetch_assoc() : null;
		if ($rp) { $rp->free(); }

		$seasonId = (int) ($context['season_id'] ?? 0);
		$sqlM = "SELECT
				COUNT(*) AS matches,
				SUM(home_tore + gast_tore) AS goals_total
			FROM spiel
			WHERE saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$rm = @$this->_db->connection->query($sqlM);
		$mrow = $rm ? $rm->fetch_assoc() : null;
		if ($rm) { $rm->free(); }

		$sqlC = "SELECT SUM(COALESCE(B.karte_gelb,0) + COALESCE(B.karte_rot,0)) AS cards
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			WHERE M.saison_id = " . $seasonId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'";
		$rc = @$this->_db->connection->query($sqlC);
		$crow = $rc ? $rc->fetch_assoc() : null;
		if ($rc) { $rc->free(); }

		$matches = (int) ($mrow['matches'] ?? 0);
		$goals = (int) ($mrow['goals_total'] ?? 0);
		$cards = (int) ($crow['cards'] ?? 0);
		$goalsPerMatch = ($matches > 0) ? ((float) $goals / $matches) : 0.0;
		$cardsPerMatch = ($matches > 0) ? ((float) $cards / $matches) : 0.0;

		$topPlayers = array();
		$sqlTopPlayers = "SELECT
				P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				P.marktwert, P.age, V.name AS team_name, V.bild AS team_logo
			FROM spieler P
			INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . (int) $leagueId . " AND V.status = '1' AND V.nationalteam = '0' AND P.status = '1'
			ORDER BY P.marktwert DESC, P.w_staerke DESC, P.id ASC
			LIMIT 3";
		$rtp = @$this->_db->connection->query($sqlTopPlayers);
		if ($rtp) {
			while ($row = $rtp->fetch_assoc()) {
				$row['display_name'] = $this->playerDisplayName($row);
				$topPlayers[] = $row;
			}
			$rtp->free();
		}

		$teamComparisons = array(
			'best_attack' => null,
			'best_defense' => null,
			'most_valuable' => null,
			'fair_play' => null,
		);

		$sqlAttackDefense = "SELECT
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				COALESCE(T.total_goals,0) AS goals_for,
				COALESCE(T.total_goalsreceived,0) AS goals_against
			FROM team_league_statistics T
			INNER JOIN saison S ON S.id = T.season_id
			INNER JOIN verein V ON V.id = T.team_id
			WHERE S.id = " . $seasonId;
		$rtd = @$this->_db->connection->query($sqlAttackDefense);
		$teamRows = array();
		if ($rtd) {
			while ($row = $rtd->fetch_assoc()) {
				$teamRows[] = $row;
			}
			$rtd->free();
		}
		if (count($teamRows)) {
			$attack = $teamRows;
			usort($attack, function ($a, $b) {
				$ad = (int) ($a['goals_for'] ?? 0);
				$bd = (int) ($b['goals_for'] ?? 0);
				if ($ad === $bd) {
					return strcmp((string) ($a['team_name'] ?? ''), (string) ($b['team_name'] ?? ''));
				}
				return ($ad > $bd) ? -1 : 1;
			});
			$teamComparisons['best_attack'] = $attack[0];

			$defense = $teamRows;
			usort($defense, function ($a, $b) {
				$ad = (int) ($a['goals_against'] ?? 0);
				$bd = (int) ($b['goals_against'] ?? 0);
				if ($ad === $bd) {
					return strcmp((string) ($a['team_name'] ?? ''), (string) ($b['team_name'] ?? ''));
				}
				return ($ad < $bd) ? -1 : 1;
			});
			$teamComparisons['best_defense'] = $defense[0];
		}

		$sqlValuableTeam = "SELECT
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				SUM(P.marktwert) AS market_value
			FROM verein V
			INNER JOIN spieler P ON P.verein_id = V.id
			WHERE V.liga_id = " . (int) $leagueId . " AND V.status = '1' AND V.nationalteam = '0' AND P.status = '1'
			GROUP BY V.id, V.name, V.bild
			ORDER BY market_value DESC, V.name ASC
			LIMIT 1";
		$rvt = @$this->_db->connection->query($sqlValuableTeam);
		$rowVt = $rvt ? $rvt->fetch_assoc() : null;
		if ($rvt) { $rvt->free(); }
		if ($rowVt) {
			$teamComparisons['most_valuable'] = $rowVt;
		}

		$sqlFair = "SELECT
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				SUM(COALESCE(B.karte_gelb,0) + COALESCE(B.karte_rot,0)) AS cards
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . $seasonId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
			GROUP BY V.id, V.name, V.bild
			ORDER BY cards ASC, V.name ASC
			LIMIT 1";
		$rfp = @$this->_db->connection->query($sqlFair);
		$rowFp = $rfp ? $rfp->fetch_assoc() : null;
		if ($rfp) { $rfp->free(); }
		if ($rowFp) {
			$teamComparisons['fair_play'] = $rowFp;
		}

		$prevSeasonId = 0;
		$sqlPrevSeason = "SELECT id FROM saison
			WHERE liga_id = " . (int) $leagueId . " AND id < " . $seasonId . "
			ORDER BY id DESC
			LIMIT 1";
		$rps = @$this->_db->connection->query($sqlPrevSeason);
		$rowPs = $rps ? $rps->fetch_assoc() : null;
		if ($rps) { $rps->free(); }
		if ($rowPs) {
			$prevSeasonId = (int) ($rowPs['id'] ?? 0);
		}

		$prevGoalsPerMatch = 0.0;
		$prevCardsPerMatch = 0.0;
		if ($prevSeasonId > 0) {
			$sqlPrevM = "SELECT COUNT(*) AS matches, SUM(home_tore + gast_tore) AS goals_total
				FROM spiel
				WHERE saison_id = " . $prevSeasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
			$rpm = @$this->_db->connection->query($sqlPrevM);
			$rowPm = $rpm ? $rpm->fetch_assoc() : null;
			if ($rpm) { $rpm->free(); }
			$sqlPrevC = "SELECT SUM(COALESCE(B.karte_gelb,0) + COALESCE(B.karte_rot,0)) AS cards
				FROM spiel_berechnung B
				INNER JOIN spiel M ON M.id = B.spiel_id
				WHERE M.saison_id = " . $prevSeasonId . " AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'";
			$rpc = @$this->_db->connection->query($sqlPrevC);
			$rowPc = $rpc ? $rpc->fetch_assoc() : null;
			if ($rpc) { $rpc->free(); }
			$prevMatches = (int) ($rowPm['matches'] ?? 0);
			$prevGoals = (int) ($rowPm['goals_total'] ?? 0);
			$prevCards = (int) ($rowPc['cards'] ?? 0);
			$prevGoalsPerMatch = ($prevMatches > 0) ? ((float) $prevGoals / $prevMatches) : 0.0;
			$prevCardsPerMatch = ($prevMatches > 0) ? ((float) $prevCards / $prevMatches) : 0.0;
		}

		$trends = array();
		if ($prevGoalsPerMatch > 0) {
			$goalDeltaPct = (($goalsPerMatch - $prevGoalsPerMatch) / $prevGoalsPerMatch) * 100.0;
			$trends[] = array(
				'label' => ($goalDeltaPct >= 0 ? 'Tore steigen' : 'Tore sinken'),
				'value' => sprintf('%+.0f%%', $goalDeltaPct),
			);
		} else {
			$trends[] = array('label' => 'Torquote der Liga', 'value' => number_format($goalsPerMatch, 2, ',', '.') . ' pro Spiel');
		}
		if ($prevCardsPerMatch > 0) {
			$cardDeltaPct = (($cardsPerMatch - $prevCardsPerMatch) / $prevCardsPerMatch) * 100.0;
			$trends[] = array(
				'label' => ($cardDeltaPct >= 0 ? 'Karten nehmen zu' : 'Karten sinken'),
				'value' => sprintf('%+.0f%%', $cardDeltaPct),
			);
		} else {
			$trends[] = array('label' => 'Karten pro Spiel', 'value' => number_format($cardsPerMatch, 2, ',', '.'));
		}
		if ($goalsPerMatch >= 3.0) {
			$trends[] = array('label' => 'Spielstil', 'value' => 'Die Liga wirkt aktuell deutlich offensiver.');
		} else {
			$trends[] = array('label' => 'Spielstil', 'value' => 'Viele Partien bleiben taktisch und eng.');
		}
		if ($teamComparisons['best_attack']) {
			$trends[] = array(
				'label' => 'Bestes Angriffsteam',
				'value' => (string) ($teamComparisons['best_attack']['team_name'] ?? ''),
			);
		}

		$analysisParts = array();
		if ($goalsPerMatch >= 3.0) {
			$analysisParts[] = 'Die Liga entwickelt sich aktuell deutlich offensiver.';
		} else {
			$analysisParts[] = 'Die Liga ist derzeit eher von engen und disziplinierten Spielen geprägt.';
		}
		if ($teamComparisons['best_attack']) {
			$analysisParts[] = (string) ($teamComparisons['best_attack']['team_name'] ?? 'Ein Team') . ' setzt offensiv die stärksten Akzente.';
		}
		if ($teamComparisons['best_defense']) {
			$analysisParts[] = (string) ($teamComparisons['best_defense']['team_name'] ?? 'Ein Team') . ' präsentiert sich defensiv besonders stabil.';
		}
		if ($teamComparisons['most_valuable']) {
			$analysisParts[] = 'Der wertvollste Kader der Liga steht aktuell bei ' . (string) ($teamComparisons['most_valuable']['team_name'] ?? 'einem Club') . '.';
		}

		return array(
			'avg_age' => isset($prow['avg_age']) ? (float) $prow['avg_age'] : 0.0,
			'avg_strength' => isset($prow['avg_strength']) ? (float) $prow['avg_strength'] : 0.0,
			'total_market_value' => (int) ($prow['total_market_value'] ?? 0),
			'goals_per_match' => $goalsPerMatch,
			'cards_per_match' => $cardsPerMatch,
			'top_players' => $topPlayers,
			'team_comparisons' => $teamComparisons,
			'trends' => $trends,
			'analysis' => implode(' ', $analysisParts),
		);
	}

	private function buildLeagueProfile($leagueId, array $context, array $stats) {
		$mode = 'Hin- und Rückrunde';
		$intPlaces = max(0, (int) ($context['promote_count'] ?? 0));
		$slots = array();
		if ($intPlaces >= 1) $slots[] = array('label' => 'Champions League', 'positions' => '1. - ' . min(4, $intPlaces) . '. Platz');
		if ($intPlaces >= 5) $slots[] = array('label' => 'UEFA Europa League', 'positions' => '5. Platz');
		if ($intPlaces >= 6) $slots[] = array('label' => 'UEFA Conference League', 'positions' => '6. Platz');
		if ($intPlaces >= 7) $slots[] = array('label' => 'Qualifikation', 'positions' => 'ab 7. Platz');

		$gpm = (float) ($stats['goals_per_match'] ?? 0.0);
		$avgAge = (float) ($stats['avg_age'] ?? 0.0);
		$p1 = ($gpm >= 3.0) ? 'offensivstark' : 'taktisch geprägt';
		$p2 = ($avgAge > 0 && $avgAge <= 24.5) ? 'und entwickelt viele junge Talente' : 'und setzt auf Erfahrung';
		$shortPitch = "Die Liga gilt als {$p1} {$p2}.";
		return array(
			'country' => (string) ($context['country_name'] ?? ''),
			'founded_year' => (int) ($context['founded_year'] ?? 0),
			'teams_count' => (int) ($context['teams_count'] ?? 0),
			'mode' => $mode,
			'international_places' => $intPlaces,
			'international_slots' => $slots,
			'short_pitch' => $shortPitch,
		);
	}

	private function buildStorylines(array $standings, array $formRows, array $topScorers, array $topAssists = array(), array $topKeepers = array()) {
		$out = array();
		$abstiegPool = $this->loadStorylineImagePool('abstieg_custom_');
		$goldenPool = $this->loadStorylineImagePool('golden_custom_');
		$titelPool = $this->loadStorylineImagePool('titel_custom_');
		$umbruchPool = $this->loadStorylineImagePool('umbruch_custom_');
		$normTeam = function($t) {
			if (!is_array($t)) {
				return null;
			}
			return array(
				'team_id' => (int) ($t['team_id'] ?? $t['id'] ?? 0),
				'team_name' => (string) ($t['team_name'] ?? $t['name'] ?? ''),
				'team_logo' => (string) ($t['team_logo'] ?? $t['bild'] ?? ''),
			);
		};
		$add = function($title, $teaser, array $teams = array(), $heroPicture = '') use (&$out, $normTeam, $abstiegPool, $goldenPool, $titelPool, $umbruchPool) {
			$title = trim((string) $title);
			$teaser = trim((string) $teaser);
			if ($title === '') {
				return;
			}
			$line = $teaser !== '' ? ($title . ': ' . $teaser) : $title;
			$teamRows = array();
			foreach ($teams as $t) {
				$nt = $normTeam($t);
				if ($nt && ($nt['team_id'] > 0 || $nt['team_logo'] !== '') && $nt['team_name'] !== '') {
					$teamRows[] = $nt;
				}
			}
			$teamRows = array_values(array_filter($teamRows, function($t) {
				return ((int) ($t['team_id'] ?? 0) > 0) || (strlen((string) ($t['team_logo'] ?? '')) > 0);
			}));
			$teamRows = array_slice($teamRows, 0, 6);
			$heroPicture = trim((string) $heroPicture);
			if ($heroPicture === '') {
				foreach ($teamRows as $tr) {
					$tid = (int) ($tr['team_id'] ?? 0);
					if ($tid > 0) {
						$hero = $this->pickBestPlayerForTeam($tid);
						$heroPicture = (string) ($hero['picture'] ?? '');
						if ($heroPicture !== '') {
							break;
						}
					}
				}
			}

			$key = $line;
			foreach ($out as $existing) {
				if (is_array($existing) && (string) ($existing['line'] ?? '') === $key) {
					return;
				}
				if (is_string($existing) && $existing === $key) {
					return;
				}
			}
			$titleLower = mb_strtolower($title, 'UTF-8');
			$bgStory = '';
			if (strpos($titleLower, 'golden generation') !== false) {
				$bgStory = $this->pickPoolImage($goldenPool, $line . '|golden');
			} elseif (strpos($titleLower, 'abstieg') !== false || strpos($titleLower, 'klassenerhalt') !== false || strpos($titleLower, 'keller') !== false) {
				$bgStory = $this->pickPoolImage($abstiegPool, $line . '|abstieg');
			} elseif (strpos($titleLower, 'titel') !== false || strpos($titleLower, 'spitze') !== false) {
				$bgStory = $this->pickPoolImage($titelPool, $line . '|titel');
			} elseif (strpos($titleLower, 'umbruch') !== false || strpos($titleLower, 'trainer') !== false) {
				$bgStory = $this->pickPoolImage($umbruchPool, $line . '|umbruch');
			}

			$out[] = array(
				'title' => $title,
				'teaser' => $teaser,
				'line' => $line,
				'teams' => $teamRows,
				'hero_player_picture' => $heroPicture,
				'bg_story_image' => $bgStory,
			);
		};

		$standingsCount = count($standings);
		if ($standingsCount >= 2) {
			$leader = (string) ($standings[0]['name'] ?? 'Ein Team');
			$p1 = (int) ($standings[0]['sa_punkte'] ?? 0);
			$p2 = (int) ($standings[1]['sa_punkte'] ?? 0);
			$gap = abs($p1 - $p2);
			if ($gap <= 3) {
				$add('Titelrennen spitzt sich zu', 'Die Spitze liegt nur ' . $gap . ' Punkte auseinander.', array($standings[0], $standings[1]));
			} elseif ($gap >= 7 && strlen($leader)) {
				$add('Dominanz an der Spitze', $leader . ' setzt sich früh ab und erhöht den Druck auf die Verfolger.', array($standings[0]));
			} else {
				$add('Spannung an der Spitze', 'Die ersten Plätze bleiben hart umkämpft – jedes Spiel kann alles drehen.', array($standings[0], $standings[1]));
			}
		}

		if ($standingsCount >= 6) {
			$p3 = (int) ($standings[2]['sa_punkte'] ?? 0);
			$p6 = (int) ($standings[5]['sa_punkte'] ?? 0);
			if (abs($p3 - $p6) <= 3) {
				$add('Europa-Rennen', 'Zwischen Platz 3 und 6 ist alles offen – ein Sieg kann mehrere Plätze bedeuten.', array($standings[2], $standings[3], $standings[4], $standings[5]));
			}
		}

		if ($standingsCount >= 4) {
			$last = $standingsCount - 1;
			$pSafe = (int) ($standings[max(0, $last - 2)]['sa_punkte'] ?? 0);
			$pLast = (int) ($standings[$last]['sa_punkte'] ?? 0);
			if (abs($pSafe - $pLast) <= 4) {
				$pick = array();
				for ($i = max(0, $standingsCount - 4); $i < $standingsCount; $i++) {
					$pick[] = $standings[$i];
				}
				$add('Abstiegskrimi', 'Mehrere Teams kämpfen eng um den Klassenerhalt – jeder Punkt zählt.', $pick);
			} else {
				$pick = array();
				for ($i = max(0, $standingsCount - 3); $i < $standingsCount; $i++) {
					$pick[] = $standings[$i];
				}
				$add('Keller unter Spannung', 'Unten wird jeder Fehler bestraft – die Abstiegszone rückt näher.', $pick);
			}
		}

		if (count($formRows)) {
			$f = $formRows[0];
			$team = (string) ($f['team_name'] ?? 'Ein Team');
			$pts = (int) ($f['points'] ?? 0);
			if ($pts >= 10) {
				$add('Formhoch', $team . ' sammelt in den letzten Spielen konstant Punkte und wird zum echten Faktor.', array($f));
			} elseif ($pts >= 7) {
				$add('Trendwende', $team . ' findet zurück in die Spur – die nächsten Partien werden richtungsweisend.', array($f));
			}
		}

		if (count($topScorers)) {
			$s = $topScorers[0];
			$goals = (int) ($s['goals'] ?? 0);
			if ($goals > 0) {
				$add('Offensiv-Star', (string) ($s['display_name'] ?? 'Ein Spieler') . ' führt die Torjägerliste an.', array(
					array('team_id' => 0, 'team_name' => (string) ($s['team_name'] ?? ''), 'team_logo' => (string) ($s['team_logo'] ?? ''))
				), (string) ($s['picture'] ?? ''));
			}
		}

		// "Golden Generation" als WOW-Story (deterministisch aus Standings gewählt)
		if ($standingsCount >= 1) {
			$seedName = (string) (($standings[0]['name'] ?? '') . '|' . ($standings[$standingsCount - 1]['name'] ?? ''));
			$idx = $standingsCount > 0 ? (abs((int) crc32($seedName)) % $standingsCount) : 0;
			$t = (string) ($standings[$idx]['name'] ?? '');
			if (strlen($t)) {
				$add('Golden Generation bei ' . $t, 'Ein junges Dreigestirn sorgt für Aufsehen – die Liga schaut genau hin.', array($standings[$idx]));
			}
		}

		// Allgemeine, aber passende "Liga-Story" als Fallback/Variante
		$umbruchHero = '';
		if (isset($topAssists[0]['picture'])) {
			$umbruchHero = (string) ($topAssists[0]['picture'] ?? '');
		} elseif (isset($topKeepers[0]['picture'])) {
			$umbruchHero = (string) ($topKeepers[0]['picture'] ?? '');
		}
		$add('Liga im Umbruch', 'Neue Impulse und Trainerideen verändern das Gesicht der Liga – vieles ist in Bewegung.', array_slice($standings, 0, min(3, $standingsCount)), $umbruchHero);

		// Cap: nicht zu viele, aber immer genug für Cards
		if (count($out) > 8) {
			$out = array_slice($out, 0, 8);
		}
		return $out;
	}

	private function buildOverviewTeaser(array $standings, array $formRows, array $topScorers) {
		$lead = count($standings) ? (string) ($standings[0]['name'] ?? 'Ein Team') : 'Die Liga';
		$form = count($formRows) ? (string) ($formRows[0]['team_name'] ?? '') : '';
		$scorer = count($topScorers) ? (string) ($topScorers[0]['display_name'] ?? '') : '';
		$parts = array();
		$parts[] = "Die Liga wird aktuell von einem intensiven Titelkampf geprägt.";
		if (strlen($lead)) {
			$parts[] = $lead . " setzt derzeit die Spitze unter Druck.";
		}
		if (strlen($form)) {
			$parts[] = "In Bestform präsentiert sich zuletzt " . $form . ".";
		}
		if (strlen($scorer)) {
			$parts[] = "Offensiv sorgt besonders " . $scorer . " für Aufsehen.";
		}
		return implode(' ', $parts);
	}

	private function playerDisplayName(array $row) {
		$pseudo = trim((string) ($row['kunstname'] ?? ''));
		if (strlen($pseudo)) {
			return $pseudo;
		}
		return trim(((string) ($row['vorname'] ?? '')) . ' ' . ((string) ($row['nachname'] ?? '')));
	}
}

?>
