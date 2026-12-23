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
class MatchDetailsModel implements IModel {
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

		$matchId = (int) $this->_websoccer->getRequestParameter('id');
		if ($matchId < 1) {
			throw new Exception(
				'Spieldetails benötigen ein konkretes Spiel. Bitte öffnen Sie die Detailseite über „Ergebnisse und Spielplan“.'
			);
		}
        if (!LeagueVisibilityService::canUserSeeFixture($this->_db,$matchId,$this->_websoccer)) {
            throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
        }
		$runtimeFile = dirname(__FILE__) . '/../services/LiveMatchRuntimeService.class.php';
		if (!class_exists('LiveMatchRuntimeService', false) && is_file($runtimeFile)) {
			require_once $runtimeFile;
		}
		$runtimeWarning = null;
		if (class_exists('LiveMatchRuntimeService', false)) {
			// Viewing a match must not start an engine chunk or append reports.
			// The scheduler owns simulation; retain only the viewer heartbeat.
			$runtimeWarning = LiveMatchRuntimeService::heartbeatForView($this->_websoccer, $this->_db, $matchId);
		}

		$match = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, TRUE, TRUE);

		if (!isset($match['match_id'])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (class_exists('MatchScoreReconciliationService')) {
			$seasonId = (int) ($match['match_season_id'] ?? 0);
			$matchday = (int) ($match['match_matchday'] ?? 0);
			$leagueId = (int) ($match['match_league_id'] ?? 0);
			if ($seasonId > 0 && $matchday > 0 && (string) ($match['match_type'] ?? '') === 'league') {
				MatchScoreReconciliationService::reconcileMatchdayLeagueMatches(
					$this->_db,
					$seasonId,
					$matchday,
					$leagueId
				);
			} else {
				MatchScoreReconciliationService::reconcileFinishedMatch($this->_db, $matchId, true);
			}
			$match = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, TRUE, TRUE);
		}
		$kickoff = (int) ($match['match_date'] ?? 0);
		$match['match_started'] = $kickoff > 0 && $kickoff <= (int) $this->_websoccer->getNowAsTimestamp() ? 1 : 0;
		// Ensure home/guest logos are available for timeline/highlights rendering.
		if (!isset($match['match_home_logo']) || !isset($match['match_guest_logo'])) {
			$hid = (int) ($match['match_home_id'] ?? 0);
			$gid = (int) ($match['match_guest_id'] ?? 0);
			if ($hid > 0 || $gid > 0) {
				$homeTeam = $hid > 0 ? TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $hid) : null;
				$guestTeam = $gid > 0 ? TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $gid) : null;
				$match['match_home_logo'] = (is_array($homeTeam) && isset($homeTeam['team_logo'])) ? (string) $homeTeam['team_logo'] : '';
				$match['match_guest_logo'] = (is_array($guestTeam) && isset($guestTeam['team_logo'])) ? (string) $guestTeam['team_logo'] : '';
			} else {
				$match['match_home_logo'] = '';
				$match['match_guest_logo'] = '';
			}
		}

		$competitionLogo = NULL;
		if (isset($match['match_type']) && $match['match_type'] == 'league' && !empty($match['match_league_id'])) {
			$logoResult = $this->_db->querySelect('logo', 'liga', 'id = %d', (int) $match['match_league_id'], 1);
			$logoRow = $logoResult->fetch_array();
			$logoResult->free();
			if (!empty($logoRow['logo'])) {
				$competitionLogo = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/league/' . $logoRow['logo'];
			}
		} elseif (isset($match['match_type']) && $match['match_type'] == 'cup' && !empty($match['match_cup_name'])) {
			$cupResult = $this->_db->querySelect('logo', 'cup', 'name = \'%s\'', (string) $match['match_cup_name'], 1);
			$cupRow = $cupResult->fetch_array();
			$cupResult->free();
			if (!empty($cupRow['logo'])) {
				$competitionLogo = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/cup/' . $cupRow['logo'];
			}
		} elseif (isset($match['match_type']) && strlen((string) $match['match_type'])) {
			// Future-proof: allow uploaded logos per match type (cl/el/wm/em/...)
			try {
				if (class_exists('CompetitionLogoService')) {
					CompetitionLogoService::ensureSchema($this->_db);
				}
				$type = (string) $match['match_type'];
				$res = $this->_db->querySelect('logo', 'competition_logo', 'match_type = \'%s\'', $type, 1);
				$row = $res->fetch_array();
				$res->free();
				if (!empty($row['logo'])) {
					$competitionLogo = rtrim((string) $this->_websoccer->getConfig('context_root'), '/') . '/uploads/competitionlogo/' . $row['logo'];
				}
			} catch (\Throwable $e) {
				// ignore
			}
		}

		$allowTacticChanges = FALSE;
		if (class_exists('LiveMatchPresentationService')) {
			$match = LiveMatchPresentationService::applyToMatchRecord($this->_db, $match);
		}

		$reportmessages = array();
		if ($match['match_minutes'] > 0) {
			$reportmessages = MatchesDataService::getMatchReportMessages($this->_websoccer, $this->_db, $this->_i18n, $matchId);
			$this->syncPenaltyShootoutFromTicker($match, $reportmessages);

			$userTeamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			$userNationalTeamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db);
			// Die Match-Engine darf fuer die Live-Praesentation bereits bis zum
			// Spielende vorausberechnet sein. Massgeblich fuer den Eingriff ist
			// deshalb ausschliesslich der sichtbare Praesentationsstatus, nicht
			// match_engine_simulated. Andernfalls verschwindet der Tab ab der
			// zweiten Halbzeit, obwohl das Match fuer den Manager noch live ist.
			$presentationFinished = !empty($match['match_simulated']);
			if (!$presentationFinished && getConfig('sim_allow_livechanges')
					&& ($match['match_home_id'] == $userTeamId || $match['match_guest_id'] == $userTeamId
							|| $match['match_home_id'] == $userNationalTeamId || $match['match_guest_id'] == $userNationalTeamId)) {
				$allowTacticChanges = TRUE;
			}
		}
		$goalEvents = $this->extractGoalEvents($reportmessages, $match);
		$this->syncScoreboardGoalsFromTicker($match, $goalEvents);
		$this->syncPenaltyShootoutFromTicker($match, $reportmessages);

		$liveImpactRows = array();
		if (!empty($match['match_simulated']) && count($reportmessages)) {
			$liveImpactRows = $this->buildLiveImpactRows($match, $reportmessages, (int) $this->_websoccer->getUser()->id);
		}
		$otherLeagueMatches = array();
		$liveLeagueTable = array();
		$liveLeagueTableBaseline = array();
		if ((string) ($match['match_type'] ?? '') === 'league' && (int) ($match['match_league_id'] ?? 0) > 0) {
			$otherLeagueMatches = $this->getOtherLeagueMatches($match);
			$liveLeagueTable = $this->getLiveLeagueTable($match, true);
			$liveLeagueTableBaseline = $this->getLiveLeagueTable($match, false);
		} elseif (strlen(trim((string) ($match['match_cup_name'] ?? '')))
				&& (((string) ($match['match_type'] ?? '') === 'cup')
					|| ((string) ($match['match_spieltyp_raw'] ?? '') === 'Pokalspiel'))) {
			// Pokal inkl. internationale Wettbewerbe (CL/EL/etc.), solange pokalname gesetzt ist
			$otherLeagueMatches = $this->getOtherCupMatches($match);
		}
		$conferenceMatches = $this->getConcurrentConferenceMatches($match, $otherLeagueMatches);

		$motm = null;
		if (!empty($match['match_simulated']) && class_exists('MatchAwardsService')) {
			try {
				$pid = isset($match['match_motm_player_id']) ? (int) $match['match_motm_player_id'] : 0;
				if ($pid < 1) {
					$pid = (int) MatchAwardsService::assignMotmForMatch($this->_db, $matchId);
					$match = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, TRUE, TRUE);
				}
				$pid = isset($match['match_motm_player_id']) ? (int) $match['match_motm_player_id'] : $pid;
				if ($pid > 0) {
					$first = isset($match['match_motm_firstname']) ? (string) $match['match_motm_firstname'] : '';
					$last = isset($match['match_motm_lastname']) ? (string) $match['match_motm_lastname'] : '';
					$pseudo = isset($match['match_motm_pseudonym']) ? (string) $match['match_motm_pseudonym'] : '';
					$name = strlen(trim($pseudo)) ? trim($pseudo) : trim($first . ' ' . $last);
					$motmGrade = $this->getMotmGrade($matchId, $pid);
					$motmStats = array('goals' => 0, 'assists' => 0, 'shoots' => 0, 'passes' => 0, 'tackles' => 0, 'pos' => '');
					try {
						$msRes = $this->_db->querySelect('tore, assists, shoots, passes_successed, wontackles, position_main', 'spiel_berechnung', 'spiel_id = %d AND spieler_id = %d', array($matchId, $pid), 1);
						if ($msRes && ($msRow = $msRes->fetch_assoc())) {
							$motmStats['goals'] = (int) ($msRow['tore'] ?? 0);
							$motmStats['assists'] = (int) ($msRow['assists'] ?? 0);
							$motmStats['shoots'] = (int) ($msRow['shoots'] ?? 0);
							$motmStats['passes'] = (int) ($msRow['passes_successed'] ?? 0);
							$motmStats['tackles'] = (int) ($msRow['wontackles'] ?? 0);
							$motmStats['pos'] = (string) ($msRow['position_main'] ?? '');
						}
						if ($msRes) $msRes->free();
					} catch (\Throwable $e) {}
					$reasonParts = array();
					if ($motmStats['goals'] > 0) $reasonParts[] = $motmStats['goals'] . ' ' . ($motmStats['goals'] === 1 ? 'Tor' : 'Tore');
					if ($motmStats['assists'] > 0) $reasonParts[] = $motmStats['assists'] . ' ' . ($motmStats['assists'] === 1 ? 'Vorlage' : 'Vorlagen');
					if ($motmStats['shoots'] > 0) $reasonParts[] = $motmStats['shoots'] . ' Abschlüsse';
					if ($motmStats['passes'] > 0) $reasonParts[] = $motmStats['passes'] . ' angekommene Pässe';
					if ($motmStats['tackles'] > 0) $reasonParts[] = $motmStats['tackles'] . ' gewonnene Zweikämpfe';
					$motmReason = $reasonParts ? implode(' · ', $reasonParts) : 'Überzeugte über die gesamte Spielzeit mit starker Präsenz';
					$motm = array(
						'player_id' => $pid,
						'name' => $name,
						'picture' => isset($match['match_motm_picture']) ? (string) $match['match_motm_picture'] : '',
						'grade' => $motmGrade,
						'grade_label' => $motmGrade > 0 ? number_format($motmGrade, 1, ',', '') : '',
						'goals' => $motmStats['goals'],
						'assists' => $motmStats['assists'],
						'reason' => $motmReason,
					);
				}
			} catch (\Throwable $e) {
				$motm = null;
			}
		}
		$this->syncScoreboardGoalsFromTicker($match, $goalEvents);
		$this->syncPenaltyShootoutFromTicker($match, $reportmessages);

		// collect strikers
		$homeStrikerMessages = array();
		$guestStrikerMessages = array();
		foreach ($reportmessages as $reportMessage) {
			if ($this->isGoalReportRow($reportMessage)) {
				if ($reportMessage['active_home']) {
					array_unshift($homeStrikerMessages, $reportMessage);
				} else {
					array_unshift($guestStrikerMessages, $reportMessage);
				}
			}
		}

		require_once dirname(__FILE__) . '/../services/MatchCenterDataService.class.php';
		$matchCenter = array();
		$analysisRange = null;
		$rangeFrom = $this->_websoccer->getRequestParameter('analysis_from');
		$rangeTo = $this->_websoccer->getRequestParameter('analysis_to');
		if (is_scalar($rangeFrom) && is_scalar($rangeTo) && ctype_digit((string)$rangeFrom) && ctype_digit((string)$rangeTo)) {
			$analysisRange = array((int)$rangeFrom, (int)$rangeTo);
		}
		if ($match['match_minutes'] > 0) {
			$matchCenter = MatchCenterDataService::buildForMatch(
				$this->_websoccer,
				$this->_db,
				$this->_i18n,
				$match,
				$matchId,
				$reportmessages,
				array_map('intval', array($userTeamId ?? 0, $userNationalTeamId ?? 0)),
				$analysisRange
			);
		}

		require_once dirname(__FILE__) . '/../services/MatchOverviewDataService.class.php';
		$mcOverview = MatchOverviewDataService::build(
			$this->_websoccer,
			$this->_db,
			$this->_i18n,
			$match,
			$goalEvents,
			$conferenceMatches,
			$liveLeagueTable,
			isset($liveLeagueTableBaseline) ? $liveLeagueTableBaseline : array(),
			$reportmessages
		);

		$stadiumPayload = MatchCenterDataService::buildStadiumPresentation($match, (array) $matchCenter);
		$playerAnalysis = '';
		if (($_SERVER['HTTP_X_MATCH_PLAYER_ANALYSIS'] ?? '') === '1') {
			require_once __DIR__ . '/../services/MatchPlayerAnalysisService.class.php';
			$playerAnalysis = json_encode(MatchPlayerAnalysisService::build(
				$this->_websoccer, $this->_db, $match, $matchCenter, $stadiumPayload['mc_timeline_messages']
			), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
		}
		$kickoffLabel = '';
		if ($kickoff > 0) {
			$hour = (int) date('G', $kickoff);
			$kickoffLabel = $hour >= 18 ? 'Abendspiel' : ($hour >= 12 ? 'Nachmittagsspiel' : '');
		}
		return $stadiumPayload + array(
			'mc_player_analysis_json' => $playerAnalysis,
			'related_media_articles' => ($_SERVER['HTTP_X_LIVE_MATCH_POLL'] ?? '') === '1' ? [] : MediaCenterDataService::getProfileArticles($this->_db, 'match', (int)$match['match_id']),
			'mc_live_fragment' => ($_SERVER['HTTP_X_LIVE_MATCH_POLL'] ?? '') === '1',
			'mc_kickoff_label' => $kickoffLabel,
			'mc_clock_label' => class_exists('LiveMatchPresentationService')
				? LiveMatchPresentationService::minuteLabel((int) ($match['match_minutes'] ?? 0), $match)
				: (string) ($match['match_minutes'] ?? 0),
			'match' => $match, 'runtime_warning' => $runtimeWarning, 'competitionLogo' => $competitionLogo, 'reportmessages' => $reportmessages, 'allowTacticChanges' => $allowTacticChanges,
				'homeStrikerMessages' => $homeStrikerMessages, 'guestStrikerMessages' => $guestStrikerMessages, 'motm' => $motm, 'liveImpactRows' => $liveImpactRows,
				'goalEvents' => $goalEvents, 'otherLeagueMatches' => $otherLeagueMatches, 'liveLeagueTable' => $liveLeagueTable,
				'mc_overview' => $mcOverview,
				'mc_form' => $this->buildMatchForm($match),
				'mc_quick_stats' => isset($matchCenter['quick_stats']) ? $matchCenter['quick_stats'] : array(),
				'mc_momentum' => isset($matchCenter['momentum']) ? $matchCenter['momentum'] : array(),
				'mc_highlights' => isset($matchCenter['highlights']) ? $matchCenter['highlights'] : array(),
				'mc_timeline_messages' => isset($matchCenter['timeline_messages']) ? $matchCenter['timeline_messages'] : $reportmessages,
				'mc_sidebar_stats' => isset($matchCenter['sidebar_stats']) ? $matchCenter['sidebar_stats'] : array(),
				'mc_analysis' => isset($matchCenter['analysis']) ? $matchCenter['analysis'] : array(),
				'mc_tactics' => isset($matchCenter['tactics']) ? $matchCenter['tactics'] : array(),
				'mc_zone_control' => isset($matchCenter['zone_control']) ? $matchCenter['zone_control'] : array(),
				'mc_attack_zones' => isset($matchCenter['attack_zones']) ? $matchCenter['attack_zones'] : array(),
				'mc_recent_events' => isset($matchCenter['recent_events']) ? $matchCenter['recent_events'] : array(),
				'mc_match_info' => $matchCenter['match_info'] ?? MatchCenterDataService::buildMatchInfo($match, $this->_i18n));
	}

	private function syncPenaltyShootoutFromTicker(array &$match, array $reportmessages) {
		$shootoutRows = array();
		foreach ($reportmessages as $row) {
			$type = (string) ($row['type'] ?? '');
			if ($type === 'Elfmeterschiessen_Treffer' || $type === 'Elfmeterschiessen_Verschossen') {
				$shootoutRows[] = $row;
			}
		}
		if (!count($shootoutRows)) {
			return;
		}
		usort($shootoutRows, function ($a, $b) {
			$minuteCmp = ((int) ($a['minute'] ?? 0)) <=> ((int) ($b['minute'] ?? 0));
			if ($minuteCmp !== 0) return $minuteCmp;
			return ((int) ($a['report_id'] ?? 0)) <=> ((int) ($b['report_id'] ?? 0));
		});
		$home = 0;
		$guest = 0;
		foreach ($shootoutRows as $row) {
			if ((string) ($row['type'] ?? '') !== 'Elfmeterschiessen_Treffer') continue;
			if (!empty($row['active_home'])) $home++; else $guest++;
		}
		foreach (array('match_penalty_goals_home', 'match_home_penalty_goals', 'home_penalty_goals') as $key) {
			$match[$key] = $home;
		}
		foreach (array('match_penalty_goals_guest', 'match_guest_penalty_goals', 'guest_penalty_goals', 'gast_penalty_goals') as $key) {
			$match[$key] = $guest;
		}
		$match['match_decision_type'] = 'penalties';
		$match['decision_type'] = 'penalties';
	}

	private function buildMatchForm(array $match) {
		return array(
			'home' => $this->getTeamFormLetters((int) ($match['match_home_id'] ?? 0), $match),
			'guest' => $this->getTeamFormLetters((int) ($match['match_guest_id'] ?? 0), $match),
		);
	}

	private function getTeamFormLetters($teamId, array $match) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$matchType = strtolower(trim((string) ($match['match_type'] ?? '')));
		$rawType = strtolower(trim((string) ($match['match_spieltyp_raw'] ?? '')));
		$cupName = trim((string) ($match['match_cup_name'] ?? ''));
		if ($matchType === 'friendly' || strpos($matchType, 'freund') !== false || strpos($rawType, 'freund') !== false) {
			return array();
		}
		$where = "M.berechnet = '1' AND (M.home_verein = %d OR M.gast_verein = %d)";
		$params = array($teamId, $teamId);
		if ($matchType === 'league' || $rawType === 'ligaspiel') {
			$where .= " AND M.spieltyp = 'Ligaspiel'";
			$leagueId = (int) ($match['match_league_id'] ?? 0);
			if ($leagueId > 0) {
				$where .= ' AND M.liga_id = %d';
				$params[] = $leagueId;
			}
		} elseif ($cupName !== '' || $matchType === 'cup' || $rawType === 'pokalspiel') {
			if ($cupName === '') {
				return array();
			}
			$where .= " AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '%s'";
			$params[] = $cupName;
		} else {
			return array();
		}
		$seasonId = (int) ($match['match_season_id'] ?? $match['match_saison_id'] ?? 0);
		if ($seasonId > 0) {
			$where .= ' AND M.saison_id = %d';
			$params[] = $seasonId;
		}
		$currentDate = (int) ($match['match_date'] ?? 0);
		if ($currentDate > 0) {
			$where .= ' AND M.datum < %d';
			$params[] = $currentDate;
		}
		$where .= ' ORDER BY M.datum DESC, M.id DESC';
		$res = $this->_db->querySelect('M.home_verein,M.gast_verein,M.home_tore,M.gast_tore', 'spiel AS M', $where, $params, 5);
		$out = array();
		while ($row = $res->fetch_array()) {
			$isHome = ((int) ($row['home_verein'] ?? 0) === $teamId);
			$for = $isHome ? (int) ($row['home_tore'] ?? 0) : (int) ($row['gast_tore'] ?? 0);
			$against = $isHome ? (int) ($row['gast_tore'] ?? 0) : (int) ($row['home_tore'] ?? 0);
			if ($for > $against) {
				$out[] = 'S';
			} elseif ($for < $against) {
				$out[] = 'N';
			} else {
				$out[] = 'U';
			}
		}
		$res->free();
		return array_reverse($out);
	}

	private function getMotmGrade($matchId, $playerId) {
		$matchId = (int) $matchId;
		$playerId = (int) $playerId;
		if ($matchId < 1 || $playerId < 1) {
			return 0.0;
		}
		try {
			$res = $this->_db->querySelect('note', 'spiel_berechnung', 'spiel_id = %d AND spieler_id = %d', array($matchId, $playerId), 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			return $row && isset($row['note']) ? (float) $row['note'] : 0.0;
		} catch (\Throwable $e) {
			return 0.0;
		}
	}

	/**
	 * Scoreboard nutzt DB-Felder (home_tore/gast_tore); die Übersicht zählt Tore aus dem Liveticker.
	 * Nach Pokal/Verlängerung können die Werte auseinanderlaufen — Anzeige an den Ticker angleichen.
	 *
	 * @param array $match Referenz (match_goals_home / match_goals_guest)
	 * @param array $goalEvents Ergebnis von extractGoalEvents()
	 */
	private function syncScoreboardGoalsFromTicker(array &$match, array $goalEvents) {
		// Das gespeicherte Simulationsergebnis ist autoritativ. Der Ticker ist
		// reine Ausgabe und darf den Spielstand nicht aus Texttypen rekonstruieren.
	}

	public function extractGoalEvents(array $reportmessages, array $match = array()) {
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
				$scorer = class_exists('MatchTickerViewHelper')
					? trim(MatchTickerViewHelper::extractScorerPlayerName($type, $playerNames, (string) ($rm['message'] ?? '')))
					: '';
				if ($scorer === '') {
					$parts = explode(';', $playerNames);
					$scorer = trim((string) ($parts[0] ?? ''));
				}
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
		if (array_key_exists('match_goals_home', $match) && array_key_exists('match_goals_guest', $match)) {
			$remainingHome = max(0, (int) $match['match_goals_home']);
			$remainingGuest = max(0, (int) $match['match_goals_guest']);
			$verified = array();
			foreach ($candidates as $candidate) {
				if (!empty($candidate['is_home'])) {
					if ($remainingHome < 1) { continue; }
					$remainingHome--;
				} else {
					if ($remainingGuest < 1) { continue; }
					$remainingGuest--;
				}
				$verified[] = $candidate;
			}
			$candidates = $verified;
		}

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
				'report_id' => (int) ($c['report_id'] ?? 0),
				'scorer' => (string) $c['scorer'],
				'assist' => (string) ($c['assist'] ?? ''),
				'score' => $home . ':' . $guest,
				'is_home' => (bool) $c['is_home'],
			);
		}

		$expectedTotal = (int) ($match['match_goals_home'] ?? 0) + (int) ($match['match_goals_guest'] ?? 0);
		if ($expectedTotal > count($out) && !empty($match['match_simulated'])) {
			$out = $this->appendRelaxedGoalEvents($out, $reportmessages);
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

	/**
	 * Fehlende Tore aus Liveticker ergänzen, wenn Spielstand mehr Tore hat als erkannte Tor-Events.
	 */
	private function appendRelaxedGoalEvents(array $goalEvents, array $reportmessages) {
		$seen = array();
		foreach ($goalEvents as $g) {
			$key = (int) ($g['minute'] ?? 0) . '|' . (!empty($g['is_home']) ? '1' : '0') . '|' . strtolower(trim((string) ($g['scorer'] ?? '')));
			$seen[$key] = true;
		}
		$extra = array();
		foreach ($reportmessages as $rm) {
			// Strukturierte Ereignisse wurden bereits eindeutig klassifiziert;
			// die unscharfe Legacy-Erkennung darf sie nicht erneut als Tor aufnehmen.
			if (trim((string) ($rm['event_type'] ?? '')) !== '') {
				continue;
			}
			$type = (string) ($rm['type'] ?? '');
			if ($this->isGoalType($type)) {
				continue;
			}
			if (!class_exists('MatchTickerViewHelper') || !MatchTickerViewHelper::isGoalEventTypeRelaxed($type)) {
				continue;
			}
			$minute = (int) ($rm['minute'] ?? 0);
			$playerNames = trim((string) (($rm['playerNames'] ?? $rm['playernames'] ?? '')));
			$scorer = '';
			if ($playerNames !== '') {
				$scorer = class_exists('MatchTickerViewHelper')
					? trim(MatchTickerViewHelper::extractScorerPlayerName($type, $playerNames, (string) ($rm['message'] ?? '')))
					: '';
				if ($scorer === '') {
					$parts = explode(';', $playerNames);
					$scorer = trim((string) ($parts[0] ?? ''));
				}
			}
			$isHome = ((string) ($rm['active_home'] ?? '0') === '1');
			$key = $minute . '|' . ($isHome ? '1' : '0') . '|' . strtolower($scorer);
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$assist = '';
			if (class_exists('MatchTickerViewHelper')) {
				$assist = trim((string) ($rm['ticker_assist_name'] ?? ''));
				if ($assist === '') {
					$assist = MatchTickerViewHelper::extractAssistPlayerName($type, $playerNames);
				}
			}
			$extra[] = array(
				'minute' => $minute,
				'report_id' => (int) ($rm['report_id'] ?? 0),
				'scorer' => $scorer,
				'assist' => $assist,
				'is_home' => $isHome,
			);
		}
		if (!count($extra)) {
			return $goalEvents;
		}
		$merged = array();
		foreach ($goalEvents as $g) {
			$merged[] = array(
				'minute' => (int) ($g['minute'] ?? 0),
				'report_id' => 0,
				'scorer' => (string) ($g['scorer'] ?? ''),
				'assist' => (string) ($g['assist'] ?? ''),
				'is_home' => !empty($g['is_home']),
			);
		}
		foreach ($extra as $e) {
			$merged[] = $e;
		}
		usort($merged, function ($a, $b) {
			$ma = (int) ($a['minute'] ?? 0);
			$mb = (int) ($b['minute'] ?? 0);
			if ($ma !== $mb) {
				return ($ma < $mb) ? -1 : 1;
			}
			return ((int) ($a['report_id'] ?? 0) < (int) ($b['report_id'] ?? 0)) ? -1 : 1;
		});
		$home = 0;
		$guest = 0;
		$out = array();
		foreach ($merged as $c) {
			if (!empty($c['is_home'])) {
				$home++;
			} else {
				$guest++;
			}
			$out[] = array(
				'minute' => (int) $c['minute'],
				'report_id' => (int) ($c['report_id'] ?? 0),
				'scorer' => (string) $c['scorer'],
				'assist' => (string) ($c['assist'] ?? ''),
				'score' => $home . ':' . $guest,
				'is_home' => (bool) $c['is_home'],
			);
		}
		return $out;
	}

	private function getOtherLeagueMatches(array $match) {
		$seasonId = (int) ($match['match_season_id'] ?? 0);
		$matchday = (int) ($match['match_matchday'] ?? 0);
		$currentMatchId = (int) ($match['match_id'] ?? 0);
		if ($seasonId < 1 || $matchday < 1) {
			return array();
		}
		$leagueId = (int) ($match['match_league_id'] ?? 0);
		if ($leagueId > 0) {
			$whereCondition = 'M.saison_id = %d AND M.spieltag = %d AND M.spieltyp = \'Ligaspiel\' AND M.liga_id = %d ORDER BY M.datum ASC';
			$rows = MatchesDataService::getMatchesByCondition($this->_websoccer, $this->_db, $whereCondition, array($seasonId, $matchday, $leagueId), 500);
		} else {
			$rows = MatchesDataService::getMatchesByMatchday($this->_websoccer, $this->_db, $seasonId, $matchday);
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

	/**
	 * Parallel Pokal-Partien desselben Wettbewerbs (Saison, Pokalname, optional Runde/Gruppe).
	 *
	 * @param array $match Zeilen aus MatchesDataService::getMatchById
	 * @return array<int,array<string,mixed>>
	 */
	private function getOtherCupMatches(array $match) {
		$cupName = trim((string) ($match['match_cup_name'] ?? ''));
		if ($cupName === '') {
			return array();
		}
		$seasonId = (int) ($match['match_season_id'] ?? 0);
		$round = trim((string) ($match['match_cup_round'] ?? ''));
		$group = trim((string) ($match['match_cup_group'] ?? ''));
		$currentMatchId = (int) ($match['match_id'] ?? 0);

		$whereCondition = "M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '%s'";
		$parameters = array($cupName);
		if ($seasonId > 0) {
			if (class_exists('MatchesDataService')) {
				$seg = MatchesDataService::pokalSeasonUnionWhereSql($this->_db, $cupName, $seasonId, 0, 'M.saison_id');
				if ($seg !== '') {
					$whereCondition .= ' AND ' . $seg;
				} else {
					$whereCondition .= ' AND M.saison_id = %d';
					$parameters[] = $seasonId;
				}
			} else {
				$whereCondition .= ' AND M.saison_id = %d';
				$parameters[] = $seasonId;
			}
		}
		if (strlen($round)) {
			$whereCondition .= ' AND M.pokalrunde = \'%s\'';
			$parameters[] = $round;
		} else {
			$whereCondition .= ' AND COALESCE(M.pokalrunde, \'\') = \'\'';
		}
		if (strlen($group)) {
			$whereCondition .= ' AND M.pokalgruppe = \'%s\'';
			$parameters[] = $group;
		}

		$whereCondition .= ' ORDER BY M.datum ASC';

		$rows = MatchesDataService::getMatchesByCondition($this->_websoccer, $this->_db, $whereCondition, $parameters, 500);
		if (class_exists('MatchesDataService')) {
			$rows = MatchesDataService::sanitizePokalRoundMatchesForDisplay($this->_db, $cupName, $seasonId, $round, $rows);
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

	/**
	 * Liefert für die normale Konferenz weiterhin den kompletten Wettbewerb/
	 * Spieltag, ergänzt für "Meine Konferenz" aber alle zeitgleich laufenden
	 * Partien. Dadurch funktionieren Freundschaftsspiele ebenso wie eine eigene
	 * Auswahl aus DFB-Pokal, FA Cup und weiteren Wettbewerben.
	 *
	 * @param array<string,mixed> $match
	 * @param array<int,array<string,mixed>> $competitionMatches
	 * @return array<int,array<string,mixed>>
	 */
	private function getConcurrentConferenceMatches(array $match, array $competitionMatches) {
		$currentId = (int) ($match['match_id'] ?? 0);
		$now = (int) $this->_websoccer->getNowAsTimestamp();
		$where = "M.minutes > 0 AND M.blocked != '1' AND M.datum <= %d AND M.datum >= %d";
		$params = array($now + 300, $now - 21600);
		if (class_exists('MatchesDataService')
				&& MatchesDataService::spielTableHasColumn($this->_db, 'live_presentation_finished')) {
			$where .= " AND (M.berechnet != '1' OR M.live_presentation_finished != 1)";
		} else {
			$where .= " AND M.berechnet != '1'";
		}
		$where .= ' ORDER BY M.datum ASC, M.id ASC';

		$liveMatches = MatchesDataService::getMatchesByCondition(
			$this->_websoccer,
			$this->_db,
			$where,
			$params,
			200
		);
		$byId = array();
		foreach (array_merge($competitionMatches, $liveMatches) as $row) {
			$id = (int) ($row['id'] ?? 0);
			if ($id > 0) {
				$byId[$id] = $row;
			}
		}
		if ($currentId > 0 && !isset($byId[$currentId])) {
			$byId[$currentId] = array(
				'id' => $currentId,
				'home_id' => (int) ($match['match_home_id'] ?? 0),
				'guest_id' => (int) ($match['match_guest_id'] ?? 0),
				'home_team' => (string) ($match['match_home_name'] ?? ''),
				'guest_team' => (string) ($match['match_guest_name'] ?? ''),
				'home_team_picture' => (string) ($match['match_home_picture'] ?? ''),
				'guest_team_picture' => (string) ($match['match_guest_picture'] ?? ''),
				'home_goals' => (int) ($match['match_goals_home'] ?? 0),
				'guest_goals' => (int) ($match['match_goals_guest'] ?? 0),
				'minutes' => (int) ($match['match_minutes'] ?? 0),
				'simulated' => (int) ($match['match_simulated'] ?? 0),
				'date' => (int) ($match['match_date'] ?? 0),
			);
		}
		$rows = array_values($byId);
		usort($rows, function ($a, $b) use ($currentId) {
			$aid = (int) ($a['id'] ?? 0);
			$bid = (int) ($b['id'] ?? 0);
			if ($aid === $currentId) return -1;
			if ($bid === $currentId) return 1;
			$ad = (int) ($a['date'] ?? 0);
			$bd = (int) ($b['date'] ?? 0);
			return $ad === $bd ? ($aid <=> $bid) : ($ad <=> $bd);
		});
		return $rows;
	}

	private function getLiveLeagueTable(array $match, $includeLiveMatches = true) {
		$leagueId = (int) ($match['match_league_id'] ?? 0);
		$seasonId = (int) ($match['match_season_id'] ?? 0);
		$matchday = (int) ($match['match_matchday'] ?? 0);
		if ($leagueId < 1 || $seasonId < 1) {
			return array();
		}

		$teams = array();
		$rTeams = $this->_db->querySelect('id,name,bild', 'verein', 'liga_id = %d AND status = \'1\' ORDER BY name ASC', $leagueId);
		while ($row = $rTeams->fetch_array()) {
			$tid = (int) ($row['id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$teams[$tid] = array(
				'id' => $tid,
				'name' => (string) ($row['name'] ?? ''),
				'picture' => (string) ($row['bild'] ?? ''),
				'score' => 0,
				'goals' => 0,
				'goals_received' => 0,
				'played' => 0,
			);
		}
		$rTeams->free();

		$simCondition = "saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$params = array($seasonId, $leagueId);
		if ($matchday > 0) {
			$simCondition .= ' AND spieltag <= %d';
			$params[] = $matchday;
		}
		$rMatches = $this->_db->querySelect('home_verein,gast_verein,home_tore,gast_tore', 'spiel', $simCondition, $params);
		while ($m = $rMatches->fetch_array()) {
			$this->accumulateLeagueTableMatch(
				$teams,
				(int) ($m['home_verein'] ?? 0),
				(int) ($m['gast_verein'] ?? 0),
				(int) ($m['home_tore'] ?? 0),
				(int) ($m['gast_tore'] ?? 0)
			);
		}
		$rMatches->free();

		if ($includeLiveMatches && $matchday > 0) {
			$rLive = $this->_db->querySelect(
				'home_verein,gast_verein,home_tore,gast_tore',
				'spiel',
				"saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel' AND spieltag = %d AND berechnet != '1' AND minutes > 0",
				array($seasonId, $leagueId, $matchday),
				0
			);
			while ($m = $rLive->fetch_array()) {
				$this->accumulateLeagueTableMatch(
					$teams,
					(int) ($m['home_verein'] ?? 0),
					(int) ($m['gast_verein'] ?? 0),
					(int) ($m['home_tore'] ?? 0),
					(int) ($m['gast_tore'] ?? 0)
				);
			}
			$rLive->free();
		}

		$current = array_values($teams);
		usort($current, function ($a, $b) {
			if ((int) $a['score'] !== (int) $b['score']) {
				return ((int) $b['score']) <=> ((int) $a['score']);
			}
			$gda = (int) $a['goals'] - (int) $a['goals_received'];
			$gdb = (int) $b['goals'] - (int) $b['goals_received'];
			if ($gda !== $gdb) {
				return $gdb <=> $gda;
			}
			if ((int) $a['goals'] !== (int) $b['goals']) {
				return ((int) $b['goals']) <=> ((int) $a['goals']);
			}
			return strcasecmp((string) $a['name'], (string) $b['name']);
		});

		$homeTeamId = (int) ($match['match_home_id'] ?? 0);
		$guestTeamId = (int) ($match['match_guest_id'] ?? 0);
		foreach ($current as &$row) {
			$row['goals_diff'] = (int) $row['goals'] - (int) $row['goals_received'];
			$tid = (int) ($row['id'] ?? 0);
			$row['is_match_home'] = ($tid > 0 && $tid === $homeTeamId);
			$row['is_match_guest'] = ($tid > 0 && $tid === $guestTeamId);
		}
		unset($row);

		return $current;
	}

	private function accumulateLeagueTableMatch(array &$teams, $homeId, $guestId, $homeGoals, $guestGoals) {
		$h = (int) $homeId;
		$g = (int) $guestId;
		if (!isset($teams[$h]) || !isset($teams[$g])) {
			return;
		}
		$hg = (int) $homeGoals;
		$gg = (int) $guestGoals;
		$teams[$h]['goals'] += $hg;
		$teams[$h]['goals_received'] += $gg;
		$teams[$g]['goals'] += $gg;
		$teams[$g]['goals_received'] += $hg;
		$teams[$h]['played']++;
		$teams[$g]['played']++;
		if ($hg > $gg) {
			$teams[$h]['score'] += 3;
		} elseif ($hg < $gg) {
			$teams[$g]['score'] += 3;
		} else {
			$teams[$h]['score'] += 1;
			$teams[$g]['score'] += 1;
		}
	}

	private function buildLiveImpactRows($match, array $reportmessages, $viewerUserId) {
		$this->ensureLiveChangeLogSchema();
		$viewerUserId = (int) $viewerUserId;
		$matchId = (int) ($match['match_id'] ?? 0);
		if ($matchId < 1) {
			return array();
		}

		$res = $this->_db->querySelect(
			'id, minute, active_home, manager_user_id, offensive_before, offensive_after, longpasses_before, longpasses_after, counter_before, counter_after',
			'match_live_change_log',
			'match_id = %d ORDER BY minute ASC, id ASC',
			$matchId,
			200
		);
		$logs = array();
		while ($row = $res->fetch_array()) {
			$logs[] = $row;
		}
		$res->free();
		if (!count($logs)) {
			return array();
		}

		$rows = array();
		$finalHome = (int) ($match['match_goals_home'] ?? 0);
		$finalGuest = (int) ($match['match_goals_guest'] ?? 0);
		foreach ($logs as $log) {
			$ownerId = (int) (isset($log['manager_user_id']) ? $log['manager_user_id'] : 0);
			// Nur der User, der den Live-Eingriff gespeichert hat, sieht die Impact-Auswertung (keine Fremdeinsicht).
			if ($viewerUserId < 1 || $ownerId < 1 || $ownerId !== $viewerUserId) {
				continue;
			}
			$isHome = ((string) ($log['active_home'] ?? '1') === '1');
			$minute = (int) ($log['minute'] ?? 0);
			$scoreAtChange = $this->scoreAtMinute($reportmessages, $minute);
			$myAt = $isHome ? $scoreAtChange['home'] : $scoreAtChange['guest'];
			$oppAt = $isHome ? $scoreAtChange['guest'] : $scoreAtChange['home'];
			$myFinal = $isHome ? $finalHome : $finalGuest;
			$oppFinal = $isHome ? $finalGuest : $finalHome;
			$goalsForAfter = max(0, $myFinal - $myAt);
			$goalsAgainstAfter = max(0, $oppFinal - $oppAt);

			$chFor = 0;
			$chAgainst = 0;
			foreach ($reportmessages as $rm) {
				$rmMinute = (int) ($rm['minute'] ?? 0);
				if ($rmMinute <= $minute) {
					continue;
				}
				$type = (string) ($rm['type'] ?? '');
				if (!$this->isChanceType($type)) {
					continue;
				}
				$activeHome = ((string) ($rm['active_home'] ?? '0') === '1');
				if ($activeHome === $isHome) {
					$chFor++;
				} else {
					$chAgainst++;
				}
			}

			$offBefore = (int) ($log['offensive_before'] ?? 0);
			$offAfter = (int) ($log['offensive_after'] ?? 0);
			$offDelta = $offAfter - $offBefore;
			$lpBefore = ((string) ($log['longpasses_before'] ?? '0') === '1');
			$lpAfter = ((string) ($log['longpasses_after'] ?? '0') === '1');
			$ctrBefore = ((string) ($log['counter_before'] ?? '0') === '1');
			$ctrAfter = ((string) ($log['counter_after'] ?? '0') === '1');

			$assessmentKey = $this->pickImpactAssessmentKey($goalsForAfter, $goalsAgainstAfter, $chFor, $chAgainst);
			$rows[] = array(
				'minute' => $minute,
				'is_home' => $isHome,
				'team_name' => $isHome ? (string) ($match['match_home_name'] ?? '') : (string) ($match['match_guest_name'] ?? ''),
				'offensive_before' => $offBefore,
				'offensive_after' => $offAfter,
				'offensive_delta' => $offDelta,
				'longpasses_changed' => ($lpBefore !== $lpAfter),
				'longpasses_after' => $lpAfter,
				'counter_changed' => ($ctrBefore !== $ctrAfter),
				'counter_after' => $ctrAfter,
				'score_before' => $myAt . ':' . $oppAt,
				'score_after' => $myFinal . ':' . $oppFinal,
				'goals_for_after' => $goalsForAfter,
				'goals_against_after' => $goalsAgainstAfter,
				'chances_for_after' => $chFor,
				'chances_against_after' => $chAgainst,
				'assessment_key' => $assessmentKey
			);
		}
		return $rows;
	}

	private function ensureLiveChangeLogSchema() {
		if (class_exists('DatabaseMigrationService') && isset($this->_db) && DatabaseMigrationService::shouldBlockRuntimeDdl($this->_db)) { return true; }
		@$this->_db->connection->query(
			"CREATE TABLE IF NOT EXISTS `match_live_change_log` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`match_id` int(10) NOT NULL,
				`minute` smallint(4) NOT NULL DEFAULT 0,
				`active_home` enum('0','1') NOT NULL DEFAULT '1',
				`manager_user_id` int(10) NOT NULL DEFAULT 0,
				`offensive_before` tinyint(4) NOT NULL DEFAULT 0,
				`offensive_after` tinyint(4) NOT NULL DEFAULT 0,
				`longpasses_before` enum('0','1') NOT NULL DEFAULT '0',
				`longpasses_after` enum('0','1') NOT NULL DEFAULT '0',
				`counter_before` enum('0','1') NOT NULL DEFAULT '0',
				`counter_after` enum('0','1') NOT NULL DEFAULT '0',
				`created_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_match_live_change_lookup` (`match_id`,`active_home`,`minute`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		$chk = @$this->_db->connection->query("SHOW COLUMNS FROM `match_live_change_log` LIKE 'manager_user_id'");
		if ($chk && $chk->num_rows < 1) {
			@$this->_db->connection->query(
				"ALTER TABLE `match_live_change_log` ADD COLUMN `manager_user_id` INT(10) NOT NULL DEFAULT 0 AFTER `active_home`"
			);
		}
		if ($chk) {
			$chk->free();
		}
	}

	private function scoreAtMinute(array $reportmessages, $minuteLimit) {
		$home = 0;
		$guest = 0;
		foreach ($reportmessages as $rm) {
			$rmMinute = (int) ($rm['minute'] ?? 0);
			if ($rmMinute > (int) $minuteLimit) {
				continue;
			}
			if (!$this->isGoalReportRow($rm)) {
				continue;
			}
			$isHome = ((string) ($rm['active_home'] ?? '0') === '1');
			if ($isHome) {
				$home++;
			} else {
				$guest++;
			}
		}
		return array('home' => $home, 'guest' => $guest);
	}

	private function isGoalType($type) {
		return class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventType($type);
	}

	private function isChanceType($type) {
		$t = (string) $type;
		return (strpos($t, 'Torschuss_') === 0 || strpos($t, 'Tor') === 0 || strpos($t, 'Ecke') === 0 || strpos($t, 'Freistoss') === 0 || strpos($t, 'Elfmeter') === 0);
	}

	private function pickImpactAssessmentKey($goalsForAfter, $goalsAgainstAfter, $chForAfter, $chAgainstAfter) {
		$goalDiff = (int) $goalsForAfter - (int) $goalsAgainstAfter;
		if ($goalDiff >= 2) {
			return 'match_live_impact_eval_very_good';
		}
		if ($goalDiff === 1) {
			return 'match_live_impact_eval_good';
		}
		if ($goalDiff <= -2) {
			return 'match_live_impact_eval_very_bad';
		}
		if ($goalDiff === -1) {
			return 'match_live_impact_eval_bad';
		}
		$chanceDiff = (int) $chForAfter - (int) $chAgainstAfter;
		if ($chanceDiff >= 2) {
			return 'match_live_impact_eval_light_good';
		}
		if ($chanceDiff <= -2) {
			return 'match_live_impact_eval_light_bad';
		}
		return 'match_live_impact_eval_neutral';
	}

}

?>
