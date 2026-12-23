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
 * Jugendspielbericht mit Matchcenter (Parität zu MatchDetailsModel).
 */
class YouthMatchReportModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig('youth_enabled');
	}

	public function getTemplateParameters() {

		$matchId = (int) $this->_websoccer->getRequestParameter('id');
		if ($matchId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$match = YouthMatchesDataService::getYouthMatchForDetailsView($this->_websoccer, $this->_db, $this->_i18n, $matchId);

		$matchday = null;
		if (empty($match['match_simulated']) && empty($match['match_minutes'])) {
			$match['match_date'] = (int)($match['match_date'] ?? $match['matchdate'] ?? $match['date'] ?? 0);
			if (!$match['match_date']) {
				$match['match_date'] = (int)(RmdSpotlightService::query($this->_db,
					'SELECT matchdate FROM youthmatch WHERE id=?',[$matchId])[0]['matchdate'] ?? 0);
			}
			$matchday = MatchdayPreviewService::build($this->_websoccer,$this->_db,$match,true);
		}
		$motm = null;
		if (!empty($match['match_simulated']) && class_exists('MatchAwardsService')) {
			MatchAwardsService::ensureYouthMatchMotmSchema($this->_db);
			$mid = (int) $match['match_id'];
			$pid = isset($match['match_motm_player_id']) ? (int) $match['match_motm_player_id'] : 0;
			if ($pid < 1 && $mid > 0) {
				$pid = (int) MatchAwardsService::assignMotmForYouthMatch($this->_db, $mid);
			}
			if ($pid > 0) {
				$mr = $this->_db->querySelect('firstname,lastname', 'youthplayer', 'id = %d', $pid, 1);
				$mrow = $mr ? $mr->fetch_array() : null;
				if ($mr) {
					$mr->free();
				}
				if ($mrow) {
					$motm = array(
						'player_id' => $pid,
						'name' => trim((string) ($mrow['firstname'] ?? '') . ' ' . (string) ($mrow['lastname'] ?? '')),
						'picture' => '',
					);
					$match['match_motm_player_id'] = $pid;
				}
			}
		}

		YouthMatchesDataService::ensureYouthMatchReportTable($this->_db);
		YouthMatchesDataService::ensureYouthMatchPlayerExtendedStatsSchema($this->_db);

		$reportmessages = array();
		if ($match['match_minutes'] > 0) {
			$reportmessages = YouthMatchesDataService::getMatchReportItems($this->_websoccer, $this->_db, $this->_i18n, $matchId);
		}

		$allowTacticChanges = false;
		if (!$match['match_simulated'] && getConfig('sim_allow_livechanges')) {
			$userTeamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($userTeamId && ($match['match_home_id'] == $userTeamId || $match['match_guest_id'] == $userTeamId)) {
				$allowTacticChanges = true;
			}
		}

		$goalEvents = $this->extractGoalEvents($reportmessages, $match);
		$this->syncScoreboardGoalsFromTicker($match, $goalEvents);

		$otherLeagueMatches = array();
		$liveLeagueTable = array();
		if (!empty($match['youth_league_match']) && (int) ($match['match_league_id'] ?? 0) > 0) {
			$otherLeagueMatches = $this->getOtherYouthLeagueMatches($match);
			$liveLeagueTable = $this->getLiveYouthLeagueTable($match);
		}

		$matchCenter = array();
		if ($match['match_minutes'] > 0) {
			require_once dirname(__FILE__) . '/../services/YouthMatchCenterDataService.class.php';
			$matchCenter = YouthMatchCenterDataService::buildForMatch(
				$this->_websoccer,
				$this->_db,
				$this->_i18n,
				$match,
				$matchId,
				$reportmessages
			);
		}

		require_once dirname(__FILE__) . '/../services/YouthMatchOverviewDataService.class.php';
		$mcOverview = YouthMatchOverviewDataService::build(
			$this->_websoccer,
			$this->_db,
			$this->_i18n,
			$match,
			$goalEvents,
			$otherLeagueMatches,
			$liveLeagueTable
		);

		return array(
			'matchday' => $matchday,
			'match' => $match,
			'competitionLogo' => null,
			'reportmessages' => $reportmessages,
			'displayPenaltyMsg' => 0,
			'allowTacticChanges' => $allowTacticChanges,
			'motm' => $motm,
			'goalEvents' => $goalEvents,
			'otherLeagueMatches' => $otherLeagueMatches,
			'liveLeagueTable' => $liveLeagueTable,
			'mc_overview' => $mcOverview,
			'mc_quick_stats' => isset($matchCenter['quick_stats']) ? $matchCenter['quick_stats'] : array(),
			'mc_momentum' => isset($matchCenter['momentum']) ? $matchCenter['momentum'] : array(),
			'mc_highlights' => isset($matchCenter['highlights']) ? $matchCenter['highlights'] : array(),
			'mc_timeline_messages' => isset($matchCenter['timeline_messages']) ? $matchCenter['timeline_messages'] : $reportmessages,
			'mc_sidebar_stats' => isset($matchCenter['sidebar_stats']) ? $matchCenter['sidebar_stats'] : array(),
			'mc_page' => 'youth-match',
			'mc_player_page' => 'youthplayer',
			'mc_player_uploads' => 'youthplayer',
			'mc_all_matches_page' => 'youth-matches',
			'mc_players_block' => 'youth-match-result-players',
			'mc_stats_block' => 'youth-match-statistics',
			'mc_formation_page' => 'youth-formation',
			'mc_formation_query' => 'matchid',
			'mc_league_table_page' => 'youth-league-table',
		);
	}

	private function syncScoreboardGoalsFromTicker(array &$match, array $goalEvents) {
		// Auch bei Jugendspielen bleibt das gespeicherte Simulationsergebnis
		// maßgeblich; Tickertexte dürfen es nicht überschreiben.
	}

	private function extractGoalEvents(array $reportmessages, array $match = array()) {
		$candidates = array();
		foreach ($reportmessages as $rm) {
			$type = (string) ($rm['type'] ?? '');
			if (!$this->isGoalReportRow($rm)) {
				continue;
			}
			$minute = (int) ($rm['minute'] ?? 0);
			$playerNames = trim((string) (($rm['playerNames'] ?? $rm['playernames'] ?? '')));
			$scorer = '';
			$assist = '';
			if ($playerNames !== '') {
				$parts = explode(';', $playerNames);
				$scorer = trim((string) ($parts[0] ?? ''));
			}
			if (class_exists('MatchTickerViewHelper')) {
				$assist = trim((string) ($rm['ticker_assist_name'] ?? ''));
				if ($assist === '') {
					$assist = MatchTickerViewHelper::extractAssistPlayerName($type, $playerNames);
				}
			}
			$candidates[] = array(
				'minute' => $minute,
				'report_id' => (int) ($rm['report_id'] ?? 0),
				'scorer' => $scorer,
				'assist' => $assist,
				'is_home' => ((string) ($rm['active_home'] ?? '0') === '1'),
			);
		}
		usort($candidates, function ($a, $b) {
			$ma = (int) ($a['minute'] ?? 0);
			$mb = (int) ($b['minute'] ?? 0);
			if ($ma !== $mb) {
				return ($ma < $mb) ? -1 : 1;
			}
			$ra = (int) ($a['report_id'] ?? 0);
			$rb = (int) ($b['report_id'] ?? 0);
			if ($ra !== $rb) {
				return ($ra < $rb) ? -1 : 1;
			}
			return 0;
		});

		$home = 0;
		$guest = 0;
		$out = array();
		foreach ($candidates as $c) {
			if (!empty($c['is_home'])) {
				$home++;
			} else {
				$guest++;
			}
			$out[] = array(
				'minute' => (int) $c['minute'],
				'scorer' => (string) $c['scorer'],
				'assist' => (string) ($c['assist'] ?? ''),
				'score' => $home . ':' . $guest,
				'is_home' => (bool) $c['is_home'],
			);
		}
		return $out;
	}

	private function isGoalReportRow(array $row) {
		$eventType = strtolower(trim((string) ($row['event_type'] ?? '')));
		if ($eventType !== '') {
			if ($eventType === 'goal') {
				return true;
			}
			if ($eventType === 'free_kick' || $eventType === 'penalty') {
				$context = json_decode((string) ($row['event_context'] ?? ''), true);
				return is_array($context) && strtolower((string) ($context['outcome'] ?? '')) === 'goal';
			}
			return false;
		}
		$type = (string) ($row['type'] ?? '');
		return $this->isGoalType($type)
			|| (class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventTypeRelaxed($type));
	}

	private function getOtherYouthLeagueMatches(array $match) {
		$leagueId = (int) ($match['match_league_id'] ?? 0);
		$seasonId = (int) ($match['match_season_id'] ?? 0);
		$matchday = (int) ($match['match_matchday'] ?? 0);
		$currentMatchId = (int) ($match['match_id'] ?? 0);
		if ($leagueId < 1 || $seasonId < 1 || $matchday < 1) {
			return array();
		}

		$fromTable = 'youthmatch AS M'
			. ' INNER JOIN verein AS HOME ON HOME.id = M.home_team_id'
			. ' INNER JOIN verein AS GUEST ON GUEST.id = M.guest_team_id';
		$columns = array(
			'M.id' => 'id',
			'HOME.name' => 'home_team',
			'GUEST.name' => 'guest_team',
			'HOME.bild' => 'home_team_picture',
			'GUEST.bild' => 'guest_team_picture',
			'M.home_goals' => 'home_goals',
			'M.guest_goals' => 'guest_goals',
			'M.simulated' => 'simulated',
		);
		$where = 'M.youth_league_match = 1 AND M.youth_league_id = %d AND M.youth_saison_id = %d AND M.youth_spieltag = %d ORDER BY M.matchdate ASC';
		$result = $this->_db->querySelect($columns, $fromTable, $where, array($leagueId, $seasonId, $matchday), 500);
		$rows = array();
		while ($result && ($row = $result->fetch_array())) {
			$row['minutes'] = (!empty($row['simulated']) && (string) $row['simulated'] !== '0') ? 90 : 0;
			if (class_exists('YouthPlayersDataService')) {
				foreach (array('home_team', 'guest_team') as $tk) {
					if (isset($row[$tk]) && strlen((string) $row[$tk])) {
						$row[$tk] = YouthPlayersDataService::appendYouthTeamLabel($row[$tk]);
					}
				}
			}
			$rows[] = $row;
		}
		if ($result) {
			$result->free();
		}

		$currentRow = null;
		$rest = array();
		foreach ($rows as $row) {
			$rid = (int) ($row['id'] ?? 0);
			if ($currentMatchId > 0 && $rid === $currentMatchId) {
				$currentRow = $row;
				continue;
			}
			$rest[] = $row;
		}
		$ordered = array();
		if ($currentRow !== null) {
			$ordered[] = $currentRow;
		}
		foreach ($rest as $row) {
			$ordered[] = $row;
		}
		return $ordered;
	}

	private function getLiveYouthLeagueTable(array $match) {
		$leagueId = (int) ($match['match_league_id'] ?? 0);
		$seasonId = (int) ($match['match_season_id'] ?? 0);
		if ($leagueId < 1 || $seasonId < 1 || !class_exists('YouthLeagueDataService')) {
			return array();
		}
		YouthLeagueDataService::ensureSchema($this->_db);
		$standings = YouthLeagueDataService::getStandingsRows($this->_db, $leagueId, $seasonId);
		$homeTeamId = (int) ($match['match_home_id'] ?? 0);
		$guestTeamId = (int) ($match['match_guest_id'] ?? 0);
		$out = array();
		foreach ($standings as $row) {
			$tid = (int) ($row['verein_id'] ?? 0);
			$out[] = array(
				'id' => $tid,
				'name' => (string) ($row['club_name'] ?? ''),
				'picture' => (string) ($row['club_picture'] ?? ''),
				'score' => (int) ($row['points'] ?? 0),
				'goals' => (int) ($row['goals_for'] ?? 0),
				'goals_received' => (int) ($row['goals_against'] ?? 0),
				'played' => (int) ($row['played'] ?? 0),
				'goals_diff' => (int) ($row['goal_diff'] ?? 0),
				'is_match_home' => ($tid > 0 && $tid === $homeTeamId),
				'is_match_guest' => ($tid > 0 && $tid === $guestTeamId),
			);
		}
		return $out;
	}

	private function isGoalType($type) {
		return class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventType($type);
	}

}

?>
