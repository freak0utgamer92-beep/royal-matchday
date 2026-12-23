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

if (!class_exists('MatchPitchReportService', false)) {
	require_once dirname(__FILE__) . '/../services/MatchPitchReportService.class.php';
}
if (!class_exists('LiveMatchPresentationService', false)) {
	require_once dirname(__FILE__) . '/../services/LiveMatchPresentationService.class.php';
}

/**
 * Provides data for changing tactics during a live match.
 */
class MatchChangesModel extends FormationModel {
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
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		try {
			return $this->_getTemplateParametersInner();
		} catch (Throwable $e) {
			$isExpectedPageState = $e instanceof BusinessRuleException
				|| $e instanceof ApplicationValidationException;
			if (!$isExpectedPageState && class_exists('PageDiagnosticsHelper')) {
				PageDiagnosticsHelper::recordPageError($e, 'match-live-changes');
			}
			return $this->_buildLiveChangesErrorFallback(
				(int) $this->_websoccer->getRequestParameter('id'),
				$e,
				!$isExpectedPageState
			);
		}
	}

	/**
	 * Minimale Seite statt WSOD, wenn das Laden fehlschlägt (Speichern kann trotzdem geklappt haben).
	 *
	 * @return array<string,mixed>
	 */
	private function _buildLiveChangesErrorFallback($matchId, Throwable $e, $recordTechnicalError = TRUE) {
		$matchId = (int) $matchId;
		$pageError = $recordTechnicalError ? null : array(
			'code' => 'HINWEIS',
			'title' => function_exists('getMessage') ? getMessage('errorpage_title') : 'Hinweis',
			'message' => $e->getMessage(),
			'detail' => '',
			'page' => 'match-live-changes',
		);
		if ($recordTechnicalError && class_exists('PageDiagnosticsHelper')) {
			$pageError = PageDiagnosticsHelper::consumePageError();
			if ($pageError === null) {
				PageDiagnosticsHelper::recordPageError($e, 'match-live-changes');
				$pageError = PageDiagnosticsHelper::consumePageError();
			}
		}
		$formation = array();
		for ($i = 1; $i <= 11; $i++) {
			$formation['player' . $i] = '';
			$formation['player' . $i . '_pos'] = '';
		}
		for ($sn = 1; $sn <= 5; $sn++) {
			$formation['sub' . $sn . '_out'] = '';
			$formation['sub' . $sn . '_in'] = '';
			$formation['sub' . $sn . '_minute'] = '';
			$formation['sub' . $sn . '_condition'] = 'none';
			$formation['sub' . $sn . '_position'] = '';
		}
		return array(
			'page_error' => $pageError,
			'setup' => array(),
			'players' => array('field' => array(), 'bench' => array()),
			'formation' => $formation,
			'minute' => 0,
			'previewOpponentAnalysis' => null,
			'changes_used' => 0,
			'changes_max' => 8,
			'changes_left' => 8,
			'recent_change_log' => array(),
			'live_intervention_templates' => array(),
			'named_formation_templates' => array(),
			'match' => array('match_id' => $matchId),
			'is_home' => true,
			'my_goals' => 0,
			'opp_goals' => 0,
			'my_team_name' => '',
			'opp_team_name' => '',
			'my_team_logo' => '',
			'opp_team_logo' => '',
			'quick_stats' => array(),
			'shots_on_target' => array('home' => 0, 'guest' => 0),
			'momentum' => array(),
			'pitch_nodes' => array(),
			'formation_presets' => array(),
			'formation_preset_id' => 'f442',
			'formation_preset_label' => '',
			'recommended_subs' => array(),
			'match_timeline' => array(),
			'last_action' => null,
			'team_mood' => null,
			'coach_hints' => array(),
			'press_level' => 0,
			'match_tactics' => array(),
			'players_by_id' => array(),
			'team_prefix' => 'home',
			'tacticDefKeys' => array(),
			'tacticMidKeys' => array(),
			'tacticAttKeys' => array(),
			'subs_used' => 0,
			'subs_max' => 5,
			'subs_left' => 5,
			'cooldown_minutes' => 0,
			'live_phase' => array('label' => 'Ausgeglichen', 'key' => 'neutral'),
			'live_momentum' => array('label' => 'Ausgeglichen', 'direction' => 'neutral'),
			'live_coach_cards' => array(),
			'match_info' => array(),
			'is_halftime_pause' => false,
			'halftime_seconds_left' => 0,
		);
	}

	private function _getTemplateParametersInner() {
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($this->_db);
			SimulationStateHelper::ensureLiveMatchTacticSchema($this->_db);
		}
		if (class_exists('FormationDataService')) {
			FormationDataService::ensureBenchSchema($this->_db);
		}

		$matchId = (int) $this->_websoccer->getRequestParameter('id');
		if ($matchId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$match = MatchesDataService::getMatchSubstitutionsById($this->_websoccer, $this->_db, $matchId);
		// Bei zeitversetzter Live-Praesentation kann die Engine den kompletten
		// Ablauf bereits berechnet haben. Fuer die Bedienung gilt der sichtbare
		// Matchzustand; dieser bleibt bis zum echten Abpfiff offen.
		if (class_exists('LiveMatchPresentationService')) {
			$match = LiveMatchPresentationService::applyToMatchRecord($this->_db, $match);
		}

		if (!empty($match['match_simulated'])) {
			throw new BusinessRuleException(getMessage('match_details_match_completed'));
		}

		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$managedTeamIds = $this->getManagedTeamIds();
		$requestedTeamId = (int) $this->_websoccer->getRequestParameter('teamid');
		if ($requestedTeamId > 0 && in_array($requestedTeamId, $managedTeamIds, true)) {
			$teamId = $requestedTeamId;
		}
		$matchHomeId = isset($match['match_home_id']) ? (int) $match['match_home_id'] : 0;
		$matchGuestId = isset($match['match_guest_id']) ? (int) $match['match_guest_id'] : 0;

		if ($matchHomeId !== $teamId && $matchGuestId !== $teamId) {
			// Fallback for multi-club users: if active club is not one of the match teams,
			// pick the first managed club that participates in the match.
			foreach ($managedTeamIds as $managedTeamId) {
				if ($matchHomeId === (int) $managedTeamId || $matchGuestId === (int) $managedTeamId) {
					$teamId = (int) $managedTeamId;
					break;
				}
			}
		}
		if ($matchHomeId !== $teamId && $matchGuestId !== $teamId) {
			$ntReq = trim((string) $this->_websoccer->getRequestParameter('nationalteam'));
			$teamType = ($ntReq === 'u19' || $ntReq === '2') ? 'u19' : 'first';
			$teamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $teamType);
		}

		if ($teamId !== $matchHomeId  && $matchGuestId !== $teamId) {
			throw new Exception('illegal match');
		}
		$teamPrefix = ($teamId === $matchHomeId) ? 'home' : 'guest';

		$players = MatchesDataService::getMatchPlayerRecordsByField($this->_websoccer, $this->_db, $matchId, $teamId);
		$playersOnField = $players['field'];
		$playersOnBench = (isset($players['bench'])) ? $players['bench'] : array();

		$formation = array();

		if ($this->_websoccer->getRequestParameter('freekickplayer')) {
			$formation['freekickplayer'] = $this->_websoccer->getRequestParameter('freekickplayer');
		} else {
			$formation['freekickplayer'] = $match['match_' . $teamPrefix . '_freekickplayer'];
		}
		foreach (array('corner_left_player','corner_right_player','freekick_left_player','freekick_right_player','penalty_player') as $slotKey) {
			if ($this->_websoccer->getRequestParameter($slotKey) !== null) {
				$formation[$slotKey] = $this->_websoccer->getRequestParameter($slotKey);
			} else {
				$formation[$slotKey] = $match['match_' . $teamPrefix . '_' . $slotKey];
			}
		}

		if ($this->_websoccer->getRequestParameter('offensive')) {
			$formation['offensive'] = $this->_websoccer->getRequestParameter('offensive');
		} else {
			$formation['offensive'] = $match['match_' . $teamPrefix . '_offensive'];
		}

		if ($this->_websoccer->getRequestParameter('longpasses')) {
			$formation['longpasses'] = $this->_websoccer->getRequestParameter('longpasses');
		} else {
			$formation['longpasses'] = $match['match_' . $teamPrefix . '_longpasses'];
		}

		if ($this->_websoccer->getRequestParameter('counterattacks')) {
			$formation['counterattacks'] = $this->_websoccer->getRequestParameter('counterattacks');
		} else {
			$formation['counterattacks'] = $match['match_' . $teamPrefix . '_counterattacks'];
		}

		$formationRow = MatchesDataService::getMatchFormationRow($this->_db, $matchId, $teamId);
		$formation = $this->_mergeFormationFromMatchRow($formation, $formationRow, $playersOnField, $match, $teamPrefix);
		$formation = $this->_reconcileLiveFormationSlots($formation, $playersOnField);
		$formation = $this->_mirrorFormationSlotPositions($formation);
		$formation = $this->_mergeTacticsIntoFormation($formation, $formationRow, $match, $teamPrefix);

		// set setup
		$setup = array('defense' => 6,
				'dm' => 3,
				'midfield' => 4,
				'om' => 3,
				'striker' => 2,
				'outsideforward' => 2);
		$setupMainMapping = array('LV' => 'defense',
				'RV' => 'defense',
				'IV' => 'defense',
				'DM' => 'dm',
				'LM' => 'midfield',
				'ZM' => 'midfield',
				'RM' => 'midfield',
				'OM' => 'om',
				'LS' => 'outsideforward',
				'MS' => 'striker',
				'RS' => 'outsideforward');
		$setupPosMapping = array('Abwehr' => 'defense',
				'Mittelfeld' => 'midfield',
				'Sturm' => 'striker');

		// override formation by user input and count setup
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			if ($this->_websoccer->getRequestParameter('player' . $playerNo) > 0) {
				$formation['player' . $playerNo] = $this->_websoccer->getRequestParameter('player' . $playerNo);
				$formation['player' . $playerNo . '_pos'] = $this->_normalizeSlotCode(
					$this->_websoccer->getRequestParameter('player' . $playerNo . '_pos')
				);
			}
		}

		// bench
		$benchNo = 0;
		foreach ($playersOnBench as $player) {
			$benchNo++;
			if ($benchNo > 9) {
				break;
			}
			$formation['bench' . $benchNo] = $player['id'];
		}
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			if ($this->_websoccer->getRequestParameter('bench' . $benchNo)) {
				$formation['bench' . $benchNo] = $this->_websoccer->getRequestParameter('bench' . $benchNo);
			} else if (isset($formationRow['ersatz' . $benchNo]) && (int) $formationRow['ersatz' . $benchNo] > 0) {
				$formation['bench' . $benchNo] = (int) $formationRow['ersatz' . $benchNo];
			} else if (!isset($formation['bench' . $benchNo])) {
				$formation['bench' . $benchNo] = '';
			}
		}

		// subs: nur bei Speichern aus POST lesen (GET leert sonst Wechsel vor dem Merge)
		$postedAction = trim((string) $this->_websoccer->getRequestParameter('action'));
		$isLiveSavePost = ($postedAction === 'save-live-formation');
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if ($isLiveSavePost && $this->_websoccer->getRequestParameter('sub' . $subNo .'_out')) {
				$formation['sub' . $subNo .'_out'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_out');
				$formation['sub' . $subNo .'_in'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_in');
				$formation['sub' . $subNo .'_minute'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_minute');
				$formation['sub' . $subNo .'_condition'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_condition');
				$formation['sub' . $subNo .'_position'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_position');
			}
		}
		$this->_mergePlannedSubsFromMatchAndFormation($formation, $formationRow, $match, $teamPrefix);
		$this->_normalizeSubConditions($formation);

		$liveInterventionTemplates = array();
		$namedFormationTemplates = array();
		if ($teamId > 0 && class_exists('FormationDataService')) {
			$liveInterventionTemplates = FormationDataService::listLiveInterventionTemplates($this->_db, $teamId);
			$namedFormationTemplates = FormationDataService::listNamedFormationTemplates($this->_db, $teamId);
		}

		$liveTemplateId = (int) $this->_websoccer->getRequestParameter('live_template_id');
		// A requested intervention slot is an explicit manager decision. Keep its
		// preset for the preview instead of later falling back to the formation
		// currently stored on the match record.
		$loadedTemplatePreset = '';
		if ($liveTemplateId > 0 && !$isLiveSavePost && $teamId > 0 && class_exists('FormationDataService')) {
			$tplMeta = $this->_db->querySelect('templatename', 'aufstellung', 'id = %d AND verein_id = %d AND ' . FormationDataService::sqlGlobalTemplateMatchCondition(), array($liveTemplateId, $teamId), 1);
			$tplMetaRow = $tplMeta->fetch_array();
			$tplMeta->free();
			$tplName = ($tplMetaRow && isset($tplMetaRow['templatename'])) ? (string) $tplMetaRow['templatename'] : '';
			if ($tplName !== '') {
				$tplFormation = FormationDataService::getFormationByTemplateId($this->_websoccer, $this->_db, $teamId, $liveTemplateId);
				if (count($tplFormation)) {
					$allowedPlayerIds = array();
					foreach (array_merge($playersOnField, $playersOnBench) as $player) {
						$pid = isset($player['id']) ? (int) $player['id'] : 0;
						if ($pid > 0) {
							$allowedPlayerIds[$pid] = true;
						}
					}
					FormationDataService::applyFormationTemplateToLiveFormation($formation, $tplFormation, $allowedPlayerIds, $tplName);
					$loadedTemplatePreset = trim((string) ($formation['formation_preset'] ?? ''));
				}
			}
		}

		$previewOpponentAnalysis = NULL;
		if (class_exists('MatchOpponentScoutingAnalysisService')) {
			try {
			$full = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, FALSE, FALSE);
			$previewOpponentAnalysis = MatchOpponentScoutingAnalysisService::buildForUserMatch(
				$this->_i18n,
				$this->_websoccer,
				$this->_db,
				$full,
				array('mode' => MatchOpponentScoutingAnalysisService::MODE_LIVE_HALFTIME)
			);
			} catch (Throwable $e) {
				$previewOpponentAnalysis = NULL;
			}
		}

		$changesUsed = (int) ($match['match_' . $teamPrefix . '_offensive_changed'] ?? 0);
		$changesMax = max(0, (int) getConfig('sim_allow_offensivechanges'));
		if ($changesMax < 1) {
			$changesMax = 8;
		}
		$changesLeft = max(0, $changesMax - $changesUsed);

		$fullMatch = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, FALSE, TRUE);
		if (class_exists('LiveMatchPresentationService')) {
			$fullMatch = LiveMatchPresentationService::applyToMatchRecord($this->_db, $fullMatch);
		} else {
			$liveScore = MatchesDataService::getMatchLiveScoreUncached($this->_db, $matchId);
			if (count($liveScore)) {
				$fullMatch['match_goals_home'] = (int) $liveScore['home_goals'];
				$fullMatch['match_goals_guest'] = (int) $liveScore['guest_goals'];
				$fullMatch['match_minutes'] = (int) $liveScore['minutes'];
			}
		}
		$match['match_minutes'] = (int) ($fullMatch['match_minutes'] ?? 0);
		$match['match_minute_label'] = (string) ($fullMatch['match_minute_label'] ?? $match['match_minutes']);
		$isHome = ($teamId === $matchHomeId);
		$myGoals = $isHome ? (int) ($fullMatch['match_goals_home'] ?? 0) : (int) ($fullMatch['match_goals_guest'] ?? 0);
		$oppGoals = $isHome ? (int) ($fullMatch['match_goals_guest'] ?? 0) : (int) ($fullMatch['match_goals_home'] ?? 0);
		$myTeamName = $isHome ? (string) ($fullMatch['match_home_name'] ?? '') : (string) ($fullMatch['match_guest_name'] ?? '');
		$oppTeamName = $isHome ? (string) ($fullMatch['match_guest_name'] ?? '') : (string) ($fullMatch['match_home_name'] ?? '');
		$myTeamLogo = $isHome ? (string) ($fullMatch['match_home_picture'] ?? '') : (string) ($fullMatch['match_guest_picture'] ?? '');
		$oppTeamLogo = $isHome ? (string) ($fullMatch['match_guest_picture'] ?? '') : (string) ($fullMatch['match_home_picture'] ?? '');

		$reportMessages = MatchesDataService::getMatchReportMessages($this->_websoccer, $this->_db, $this->_i18n, $matchId);
		$centerData = array('quick_stats' => array(), 'momentum' => array(), 'timeline_messages' => array());
		if (class_exists('MatchCenterDataService')) {
			try {
				$centerData = MatchCenterDataService::buildForMatch($this->_websoccer, $this->_db, $this->_i18n, $fullMatch, $matchId, $reportMessages);
			} catch (Throwable $e) {
				$centerData = array('quick_stats' => array(), 'momentum' => array(), 'timeline_messages' => array());
			}
		}
		$quickStats = isset($centerData['quick_stats']) ? $centerData['quick_stats'] : array();
		$shotsOnTarget = $this->_fetchShotsOnTarget($matchId, $matchHomeId, $matchGuestId);

		$presetId = '';
		if (class_exists('MatchPitchReportService')) {
			$presetId = $loadedTemplatePreset;
			// Die gespeicherte Preset-ID ist bei Formationen mit identischem
			// Zahlen-Setup (z. B. breite/enge Raute) die einzige eindeutige Quelle.
			// Ein aus dem Präsentationstext abgeleitetes Preset darf sie nicht
			// überschreiben, sonst wird „eng“ beim Laden wieder zu „breit“.
			if ($presetId === '') {
				$livePreset = $isHome
					? (string) ($fullMatch['match_home_formation_preset'] ?? '')
					: (string) ($fullMatch['match_guest_formation_preset'] ?? '');
				$presetId = trim($livePreset);
			}
			if ($presetId === '') {
				$presentedFormation = trim((string) ($centerData['tactics'][$isHome ? 'home' : 'guest']['formation'] ?? ''));
				if ($presentedFormation !== '' && class_exists('TacticalSystemService')) {
					$presetId = TacticalSystemService::presetIdFromLabel($presentedFormation);
				}
			}
			if ($presetId === '') {
				$presetId = MatchPitchReportService::extractPresetFromFormation($formation);
			}
			if ($presetId === '' && count($formationRow)) {
				$presetId = MatchPitchReportService::extractPresetFromFormation($formationRow);
			}
		}
		if (class_exists('TacticalSystemService')) {
			$presetId = TacticalSystemService::isValidPreset($presetId)
				? TacticalSystemService::canonicalPresetId($presetId)
				: 'f442';
		}
		$formation['formation_preset'] = $presetId;
		// Older lineups can carry the playerN_pos labels of their previous
		// formation.  The live coach must always render the slots of the active
		// preset (otherwise a 5-4-1 may show five midfielders or a ZM on a wing).
		$this->_alignFormationSlotPositionsToPreset($formation, $presetId);
		$yellowCards = $this->_fetchYellowCardsByPlayer($matchId, $teamId);
		$enrichedField = $this->_enrichPlayers($playersOnField, $formation, $yellowCards);
		$enrichedBench = $this->_enrichPlayers($playersOnBench, array(), $yellowCards, false);
		$players['field'] = $enrichedField;
		$players['bench'] = $this->_buildBenchPlayersForSubs($enrichedBench, $formationRow, $formation, $teamId);

		$pitchNodes = array();
		if (class_exists('MatchPitchReportService')) {
			try {
				$orderedLineup = array();
				for ($slotNo = 1; $slotNo <= 11; $slotNo++) {
					$pid = isset($formation['player' . $slotNo]) ? (int) $formation['player' . $slotNo] : 0;
					if ($pid < 1) {
						continue;
					}
					foreach ($enrichedField as $pl) {
						if ((int) ($pl['id'] ?? 0) === $pid) {
							$orderedLineup[] = $pl;
							break;
						}
					}
				}
				if (!count($orderedLineup)) {
					$orderedLineup = $enrichedField;
				}
				$pitchSide = $isHome ? 'home' : 'guest';
				$pitchNodes = MatchPitchReportService::buildSlotNodes($orderedLineup, $pitchSide, $presetId, $formation, true);
			} catch (Throwable $e) {
				$pitchNodes = array();
				if (class_exists('MatchSimulationTraceService') && method_exists('MatchSimulationTraceService', 'recordDiagnostic')) {
					MatchSimulationTraceService::recordDiagnostic($this->_db, $matchId, (int) ($match['match_minutes'] ?? 0),
						'live_intervention', 'pitch_render_failed', 'error',
						'Die Live-Aufstellung konnte nicht in Spielfeld-Slots aufgelöst werden.', array(
							'team_id' => (int) $teamId,
							'exception' => get_class($e),
							'message' => $e->getMessage(),
						));
				}
				if (class_exists('ErrorHandlingService')) {
					ErrorHandlingService::capture($this->_db, $e, array(
						'component' => 'page',
						'operation' => 'match-live-pitch',
						'match_id' => (int) $matchId,
						'team_id' => (int) $teamId,
					));
				}
			}
		}

		$recommendedSubs = $this->_buildRecommendedSubs($enrichedField, $enrichedBench, $yellowCards);
		$currentMinute = (int) $match['match_minutes'];
		$visibleReportMessages = !empty($centerData['timeline_messages'])
			? (array) $centerData['timeline_messages']
			: $reportMessages;
		$timelineMatch = array_merge($match, $fullMatch);
		$matchTimeline = $this->_buildMatchTimeline($visibleReportMessages, $timelineMatch, $teamPrefix, $currentMinute);
		$lastAction = $this->_extractLastAction($visibleReportMessages, $currentMinute);
		$teamMood = $this->_buildTeamMood($myGoals, $oppGoals, $quickStats, $isHome);
		$coachHints = $this->_buildCoachHints($previewOpponentAnalysis, $quickStats, $isHome, $myGoals, $oppGoals);
		$formationPresetLabel = '';
		if ($presetId !== '' && class_exists('MatchPitchReportService')) {
			$formationPresetLabel = MatchPitchReportService::formationLabelFromPresetI18n($presetId);
		}
		$pressLevel = $this->_averagePressLevel($formationRow);
		$matchTactics = $this->_buildMatchTacticsView($formation, $formationRow);
		$playersById = array();
		foreach (array_merge($enrichedField, $enrichedBench) as $pl) {
			$playersById[(int) ($pl['id'] ?? 0)] = $pl;
		}

		$recentChangeLog = array();
		$sideFlag = ($teamPrefix === 'home') ? '1' : '0';
		$logSql = "SELECT R.minute, R.playernames
			FROM matchreport R
			INNER JOIN spiel_text T ON T.id = R.message_id
			WHERE R.match_id = " . (int) $matchId . "
				AND T.aktion = 'Taktikaenderung'
				AND R.active_home = '" . $sideFlag . "'
			ORDER BY R.minute DESC, R.id DESC
			LIMIT 5";
		$logRes = @$this->_db->connection->query($logSql);
		if ($logRes) {
			while ($row = $logRes->fetch_assoc()) {
				$recentChangeLog[] = array(
					'minute' => (int) ($row['minute'] ?? 0),
					'actor' => (string) ($row['playernames'] ?? ''),
				);
			}
			$logRes->free();
		}

		$formationPresets = $this->_buildFormationPresets();
		$subsUsed = $this->_countExecutedSubs($match, $teamPrefix, (int) ($match['match_minutes'] ?? 0));
		$subsMax = 5;
		$subsLeft = max(0, $subsMax - $subsUsed);
		$cooldownMinutes = $this->_calculateTacticalCooldown($recentChangeLog, (int) ($match['match_minutes'] ?? 0));
		$livePhase = $this->_buildLivePhase((array) ($centerData['timeline_messages'] ?? array()), (int) ($match['match_minutes'] ?? 0));
		$liveMomentum = $this->_buildLiveMomentum((array) ($centerData['momentum'] ?? array()), $isHome, $myTeamName, $oppTeamName);
		$liveCoachCards = $this->_buildLiveCoachCards($quickStats, $isHome, $enrichedField, $pressLevel, $myGoals, $oppGoals, (int) ($match['match_minutes'] ?? 0), $formation);
		$pauseUntil = (int) ($fullMatch['match_live_pause_until'] ?? 0);
		$isHalftimePause = $pauseUntil > time() && (int) ($fullMatch['match_minutes'] ?? 0) >= 45 && (int) ($fullMatch['match_minutes'] ?? 0) < 60;

		$tacticKeys = array();
		if (class_exists('TacticalSystemService')) {
			$tacticKeys = array(
				'tacticDefKeys' => TacticalSystemService::getDefTacticKeys(),
				'tacticMidKeys' => TacticalSystemService::getMidTacticKeys(),
				'tacticAttKeys' => TacticalSystemService::getAttTacticKeys(),
			);
		}

		$pageError = class_exists('PageDiagnosticsHelper') ? PageDiagnosticsHelper::consumePageError() : null;

		require_once __DIR__.'/../services/TacticsV2View.class.php';
        $formation['tactics_v2']=$match['match_'.$teamPrefix.'_tactics_v2']??($formation['tactics_v2']??null);
        $tacticsPayload=FormationDataService::hasFormationColumn($this->_db,'tactics_v2')?TacticsV2View::payload($formation,$players,$this->_websoccer->getRequestParameter('tactics_v2')):'';
        return array_merge($tacticKeys, array('tacticsV2Payload'=>$tacticsPayload,
			'suppress_global_sidebar' => true,
			'page_error' => $pageError,
			'setup' => $setup,
			'players' => $players,
			'formation' => $formation,
			'minute' => (int) ($match['match_minutes'] ?? 0),
			'minute_label' => (string) ($match['match_minute_label'] ?? $match['match_minutes'] ?? 0),
			'previewOpponentAnalysis' => $previewOpponentAnalysis,
			'changes_used' => $changesUsed,
			'changes_max' => $changesMax,
			'changes_left' => $changesLeft,
			'recent_change_log' => $recentChangeLog,
			'live_intervention_templates' => $liveInterventionTemplates,
			'named_formation_templates' => $namedFormationTemplates,
			'match' => $fullMatch,
			'is_home' => $isHome,
			'my_goals' => $myGoals,
			'opp_goals' => $oppGoals,
			'my_team_name' => $myTeamName,
			'opp_team_name' => $oppTeamName,
			'my_team_logo' => $myTeamLogo,
			'opp_team_logo' => $oppTeamLogo,
			'quick_stats' => $quickStats,
			'shots_on_target' => $shotsOnTarget,
			'momentum' => isset($centerData['momentum']) ? $centerData['momentum'] : array(),
			'pitch_nodes' => $pitchNodes,
			'formation_presets' => $formationPresets,
			'formation_preset_id' => $presetId,
			'formation_preset_label' => $formationPresetLabel,
			'recommended_subs' => $recommendedSubs,
			'match_timeline' => $matchTimeline,
			'last_action' => $lastAction,
			'team_mood' => $teamMood,
			'coach_hints' => $coachHints,
			'press_level' => $pressLevel,
			'match_tactics' => $matchTactics,
			'players_by_id' => $playersById,
			'team_prefix' => $teamPrefix,
			'subs_used' => $subsUsed,
			'subs_max' => $subsMax,
			'subs_left' => $subsLeft,
			'cooldown_minutes' => $cooldownMinutes,
			'live_phase' => $livePhase,
			'live_momentum' => $liveMomentum,
			'live_coach_cards' => $liveCoachCards,
			'match_info' => (array) ($centerData['match_info'] ?? array()),
			'is_halftime_pause' => $isHalftimePause,
			'halftime_seconds_left' => $isHalftimePause ? max(0, $pauseUntil - time()) : 0,
		));
	}

	private function _buildFormationPresets() {
		$out = array();
		if (!class_exists('TacticalSystemService')) {
			return $out;
		}
		foreach (TacticalSystemService::getPresetIds() as $presetId) {
			$codes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
			$out[] = array(
				'id' => (string) $presetId,
				'label' => TacticalSystemService::getPresetLabel($presetId),
				'setup' => TacticalSystemService::setupForPreset($presetId),
				'structure' => implode(' – ', $codes),
				'codes' => implode(',', $codes),
				'slots' => $this->_formationPreviewSlots($codes),
			);
		}
		return $out;
	}

	private function _formationPreviewSlots(array $codes) {
		$rows = array('T' => array(), 'DEF' => array(), 'DM' => array(), 'MID' => array(), 'OM' => array(), 'ATT' => array());
		foreach (array_values($codes) as $index => $rawCode) {
			$code = $this->_normalizeSlotCode($rawCode);
			if ($code === 'T') {
				$row = 'T';
			} elseif (in_array($code, array('LV', 'IV', 'RV'), true)) {
				$row = 'DEF';
			} elseif ($code === 'DM') {
				$row = 'DM';
			} elseif (in_array($code, array('LM', 'ZM', 'RM'), true)) {
				$row = 'MID';
			} elseif ($code === 'OM') {
				$row = 'OM';
			} else {
				$row = 'ATT';
			}
			$rows[$row][] = array('slot' => $index + 1, 'code' => $code);
		}
		$yByRow = array('T' => 91, 'DEF' => 76, 'DM' => 62, 'MID' => 48, 'OM' => 33, 'ATT' => 16);
		$slots = array();
		foreach ($rows as $row => $items) {
			$count = count($items);
			foreach ($items as $idx => $item) {
				$x = ($count <= 1) ? 50 : 10 + (80 * $idx / ($count - 1));
				$item['x'] = round($x, 2);
				$item['y'] = $yByRow[$row];
				$slots[] = $item;
			}
		}
		usort($slots, function ($a, $b) { return $a['slot'] <=> $b['slot']; });
		return $slots;
	}

	/** Keep the displayed and submitted playerN_pos values in the active preset's order. */
	private function _alignFormationSlotPositionsToPreset(array &$formation, $presetId) {
		if (!class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($presetId)) {
			return;
		}
		$codes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		for ($slot = 1; $slot <= 11; $slot++) {
			if ((int) ($formation['player' . $slot] ?? 0) < 1 || !isset($codes[$slot - 1])) {
				continue;
			}
			$code = $this->_normalizeSlotCode($codes[$slot - 1]);
			$formation['player' . $slot . '_pos'] = $code;
			$formation['spieler' . $slot . '_position'] = $code;
		}
	}

	private function _countExecutedSubs(array $match, $teamPrefix, $minute) {
		$count = 0;
		for ($i = 1; $i <= 5; $i++) {
			$subMinute = (int) ($match[$teamPrefix . '_sub' . $i . '_minute'] ?? 0);
			if ($subMinute > 0 && $subMinute <= (int) $minute
					&& (int) ($match[$teamPrefix . '_sub' . $i . '_out'] ?? 0) > 0
					&& (int) ($match[$teamPrefix . '_sub' . $i . '_in'] ?? 0) > 0) {
				$count++;
			}
		}
		return $count;
	}

	private function _calculateTacticalCooldown(array $recentChangeLog, $minute) {
		if (!count($recentChangeLog)) {
			return 0;
		}
		$lastMinute = (int) ($recentChangeLog[0]['minute'] ?? 0);
		return max(0, ($lastMinute + 3) - (int) $minute);
	}

	private function _buildLivePhase(array $timelineMessages, $currentMinute) {
		$best = null;
		foreach ($timelineMessages as $message) {
			$minute = (int) ($message['minute'] ?? 0);
			$type = (string) ($message['type'] ?? '');
			$kind = (string) ($message['mc_kind'] ?? '');
			if ($minute > (int) $currentMinute || ($kind !== 'phase' && stripos($type, 'Spielphase_') !== 0)) {
				continue;
			}
			if ($best === null || $minute > (int) $best['minute']) {
				$best = array('minute' => $minute, 'type' => $type);
			}
		}
		$type = (string) ($best['type'] ?? '');
		$map = array(
			'Spielphase_ruhig' => array('Ruhige Spielphase', 'calm'),
			'Spielphase_abtasten' => array('Abtastphase', 'calm'),
			'Spielphase_dominanz' => array('Dominanzphase', 'pressure'),
			'Spielphase_druck' => array('Druckphase', 'pressure'),
			'Spielphase_wild' => array('Offener Schlagabtausch', 'wild'),
			'Spielphase_hektisch' => array('Hektische Phase', 'wild'),
			'Spielphase_schlussdruck' => array('Schlussdruck', 'pressure'),
			'Spielphase_verwaltung' => array('Spielkontrolle', 'control'),
		);
		foreach ($map as $prefix => $view) {
			if (stripos($type, $prefix) === 0) {
				return array('label' => $view[0], 'key' => $view[1]);
			}
		}
		return array('label' => 'Ausgeglichen', 'key' => 'neutral');
	}

	private function _buildLiveMomentum(array $momentum, $isHome, $myTeamName, $oppTeamName) {
		$bars = array_slice($momentum, -5);
		$home = 0;
		$guest = 0;
		foreach ($bars as $bar) {
			$home += (int) ($bar['home_pct'] ?? 50);
			$guest += (int) ($bar['guest_pct'] ?? 50);
		}
		$my = $isHome ? $home : $guest;
		$opp = $isHome ? $guest : $home;
		if ($my >= $opp + 35) {
			return array('label' => $myTeamName, 'direction' => 'up');
		}
		if ($opp >= $my + 35) {
			return array('label' => $oppTeamName, 'direction' => 'down');
		}
		return array('label' => 'Ausgeglichen', 'direction' => 'neutral');
	}

	private function _buildLiveCoachCards(array $quickStats, $isHome, array $players, $pressLevel, $myGoals, $oppGoals, $minute = 0, array $tactics = array()) {
		$myShots = (int) ($quickStats[$isHome ? 'shots_home' : 'shots_guest'] ?? 0);
		$oppShots = (int) ($quickStats[$isHome ? 'shots_guest' : 'shots_home'] ?? 0);
		$myPoss = (int) ($quickStats[$isHome ? 'possession_home' : 'possession_guest'] ?? 50);
		$myDuels = (int) ($quickStats[$isHome ? 'duels_home' : 'duels_guest'] ?? 0);
		$oppDuels = (int) ($quickStats[$isHome ? 'duels_guest' : 'duels_home'] ?? 0);
		$cards = array();
		if ($oppShots >= $myShots + 3) {
			$cards[] = array('level' => 'danger', 'title' => 'Gegnerischer Druck', 'text' => 'Der Gegner kommt derzeit deutlich häufiger zum Abschluss (' . $oppShots . ':' . $myShots . ').');
		} elseif ($myShots >= $oppShots + 3) {
			$cards[] = array('level' => 'good', 'title' => 'Chancenkreation funktioniert', 'text' => 'Deine Mannschaft führt bei den Abschlüssen mit ' . $myShots . ':' . $oppShots . '.');
		}
		if ((int) $pressLevel >= 2 && $myDuels >= $oppDuels) {
			$cards[] = array('level' => 'good', 'title' => 'Pressing zeigt Wirkung', 'text' => 'Die hohe Pressingausrichtung wird durch die aktuelle Zweikampfbilanz gestützt.');
		} elseif ($myPoss < 43) {
			$cards[] = array('level' => 'warn', 'title' => 'Wenig Ballkontrolle', 'text' => 'Deine Mannschaft hält derzeit nur ' . $myPoss . ' % Ballbesitz.');
		}
		$lowFitness = array();
		foreach ($players as $player) {
			if ((int) ($player['fitness'] ?? 100) < 70) {
				$lowFitness[] = (string) ($player['display_name'] ?? 'Spieler');
			}
		}
		if (count($lowFitness)) {
			$cards[] = array('level' => 'danger', 'title' => 'Frischeproblem', 'text' => implode(', ', array_slice($lowFitness, 0, 2)) . ' zeigen deutlichen Energieverlust.');
		}
		if ($myGoals < $oppGoals) {
			$cards[] = array('level' => 'warn', 'title' => 'Rückstand', 'text' => 'Der Matchplan muss nun zwischen mehr Risiko und stabiler Restverteidigung abwägen.');
			if ((int) $minute >= 70 && (string) ($tactics['tempo'] ?? 'normal') !== 'high') {
				$cards[] = array('level' => 'warn', 'title' => 'Mehr Risiko erforderlich', 'text' => 'Dein Team liegt zurück. Höheres Tempo und mehr Aufbaurisiko können zusätzliche Situationen erzeugen – mit offenem Konterrisiko.');
			}
		}
		if ($myGoals > $oppGoals && (int) $minute >= 70 && (string) ($tactics['buildup_risk'] ?? 'balanced') === 'risky') {
			$cards[] = array('level' => 'info', 'title' => 'Führung kontrollieren?', 'text' => 'Du führst. Ein sicherer Aufbau und geringeres Tempo können die Ballkontrolle erhöhen, ohne die Konteroption komplett aufzugeben.');
		}
		if ((string) ($tactics['buildup_risk'] ?? 'balanced') === 'risky' && $oppDuels > $myDuels) {
			$cards[] = array('level' => 'danger', 'title' => 'Zu riskanter Spielaufbau', 'text' => 'Der Gegner gewinnt viele Duelle. Ein geringeres Aufbaurisiko kann gefährliche Ballverluste reduzieren.');
		}
		$attackFocus = (string) ($tactics['attack_focus'] ?? 'balanced');
		if (($attackFocus === 'left' || $attackFocus === 'right') && $myShots === 0 && (int) $minute >= 20) {
			$side = $attackFocus === 'left' ? 'linke' : 'rechte';
			$cards[] = array('level' => 'warn', 'title' => ucfirst($side) . ' Seite festgelaufen', 'text' => 'Dein Angriffsfokus liegt auf der ' . $side . 'n Seite, bisher ohne Abschluss. Eine ausgeglichenere Verteilung kann den Angriff weniger berechenbar machen.');
		} elseif ($attackFocus === 'balanced' && $myShots < $oppShots && (int) $minute >= 25) {
			$cards[] = array('level' => 'info', 'title' => 'Angriffsfokus prüfen', 'text' => 'Der Angriff erzeugt bisher wenig. Nutze die Duell- und Zonenanalyse, um eine gegnerische Seite gezielt häufiger anzuspielen.');
		}
		if (!count($cards)) {
			$cards[] = array('level' => 'info', 'title' => 'Matchplan stabil', 'text' => 'Aktuell zeigt kein gemessener Bereich einen klaren akuten Ausschlag.');
		}
		return array_slice($cards, 0, 5);
	}

	private function _normalizeSlotCode($code) {
		if (class_exists('FormationDataService')) {
			return FormationDataService::normalizeCoachSlotCode($code);
		}
		$code = trim((string) $code);
		if ($code === 'LA') {
			return 'LS';
		}
		if ($code === 'RA') {
			return 'RS';
		}
		return $code;
	}

	/**
	 * @param array<string,mixed> $formation
	 * @param array<string,mixed> $formationRow
	 * @param array<int,array<string,mixed>> $playersOnField
	 * @return array<string,mixed>
	 */
	private function _mergeFormationFromMatchRow(array $formation, array $formationRow, array $playersOnField, array $match, $teamPrefix) {
		$byId = array();
		foreach ($playersOnField as $player) {
			$pid = (int) ($player['id'] ?? 0);
			if ($pid > 0) {
				$byId[$pid] = $player;
			}
		}
		if (count($formationRow)) {
			for ($slot = 1; $slot <= 11; $slot++) {
				$pid = 0;
				if (isset($formationRow['spieler' . $slot])) {
					$pid = (int) $formationRow['spieler' . $slot];
				} elseif (isset($formationRow['player' . $slot])) {
					$pid = (int) $formationRow['player' . $slot];
				}
				if ($pid < 1 || !isset($byId[$pid])) {
					continue;
				}
				$pos = '';
				if (isset($formationRow['spieler' . $slot . '_position'])) {
					$pos = (string) $formationRow['spieler' . $slot . '_position'];
				} elseif (isset($formationRow['player' . $slot . '_pos'])) {
					$pos = (string) $formationRow['player' . $slot . '_pos'];
				}
				// Nur Fallback: Slot-Position aus Aufstellung hat Vorrang vor Spieler-Hauptposition im Match.
				if ($pos === '' && isset($byId[$pid]['match_position_main'])) {
					$pos = (string) $byId[$pid]['match_position_main'];
				}
				$formation['player' . $slot] = $pid;
				$formation['spieler' . $slot] = $pid;
				$formation['player' . $slot . '_pos'] = $this->_normalizeSlotCode($pos);
				if ($pos !== '') {
					$formation['spieler' . $slot . '_position'] = $formation['player' . $slot . '_pos'];
				}
			}
			$liveChangesUsed = (int) ($match['match_' . $teamPrefix . '_offensive_changed'] ?? 0);
			if ($liveChangesUsed < 1) {
				if (isset($formationRow['offensive']) && (int) $formationRow['offensive'] > 0
						&& !$this->_websoccer->getRequestParameter('offensive')) {
					$formation['offensive'] = (int) $formationRow['offensive'];
				}
				if (!$this->_websoccer->getRequestParameter('longpasses') && isset($formationRow['longpasses'])) {
					$formation['longpasses'] = $formationRow['longpasses'];
				}
				if (!$this->_websoccer->getRequestParameter('counterattacks') && isset($formationRow['counterattacks'])) {
					$formation['counterattacks'] = $formationRow['counterattacks'];
				}
			}
		} else {
			$playerNo = 0;
			foreach ($playersOnField as $player) {
				$playerNo++;
				$formation['player' . $playerNo] = $player['id'];
				$formation['player' . $playerNo . '_pos'] = $this->_normalizeSlotCode($player['match_position_main'] ?? '');
			}
		}
		return $formation;
	}

	/**
	 * Hält jeden sichtbaren Slot an genau einen tatsächlich auf dem Feld stehenden Spieler gebunden.
	 * Nach ausgeführten Wechseln kann aufstellung noch kurz die alte Startelf enthalten.
	 */
	private function _reconcileLiveFormationSlots(array $formation, array $playersOnField) {
		$byId = array();
		$fieldOrder = array();
		foreach ($playersOnField as $player) {
			$pid = (int) ($player['id'] ?? 0);
			if ($pid > 0 && !isset($byId[$pid])) {
				$byId[$pid] = $player;
				$fieldOrder[] = $pid;
			}
		}
		if (!count($fieldOrder)) {
			return $formation;
		}

		$used = array();
		$missingSlots = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$pid = (int) ($formation['player' . $slot] ?? $formation['spieler' . $slot] ?? 0);
			if ($pid < 1 || !isset($byId[$pid]) || isset($used[$pid])) {
				$missingSlots[] = $slot;
				$formation['player' . $slot] = 0;
				$formation['spieler' . $slot] = 0;
				continue;
			}
			$used[$pid] = true;
		}

		$remaining = array_values(array_filter($fieldOrder, function ($pid) use ($used) {
			return !isset($used[$pid]);
		}));
		foreach ($missingSlots as $slot) {
			if (!count($remaining)) {
				break;
			}
			$pid = (int) array_shift($remaining);
			$player = $byId[$pid];
			$position = $this->_normalizeSlotCode((string) ($player['match_position_main'] ?? $player['position_main'] ?? ''));
			$formation['player' . $slot] = $pid;
			$formation['spieler' . $slot] = $pid;
			if ($position !== '') {
				$formation['player' . $slot . '_pos'] = $position;
				$formation['spieler' . $slot . '_position'] = $position;
			}
			$used[$pid] = true;
		}
		return $formation;
	}

	/**
	 * Live-Seite nutzt playerN_pos; Pitch-Service liest spielerN_position zuerst.
	 */
	private function _mirrorFormationSlotPositions(array $formation) {
		for ($slot = 1; $slot <= 11; $slot++) {
			$pos = '';
			if (isset($formation['player' . $slot . '_pos'])) {
				$pos = trim((string) $formation['player' . $slot . '_pos']);
			}
			if ($pos === '' && isset($formation['spieler' . $slot . '_position'])) {
				$pos = trim((string) $formation['spieler' . $slot . '_position']);
				$formation['player' . $slot . '_pos'] = $this->_normalizeSlotCode($pos);
			} elseif ($pos !== '') {
				$formation['spieler' . $slot . '_position'] = $this->_normalizeSlotCode($pos);
				$formation['player' . $slot . '_pos'] = $formation['spieler' . $slot . '_position'];
			}
		}
		return $formation;
	}

	private function _buildMatchTacticsView(array $formation, array $formationRow) {
		$out = array(
			'offensive' => (int) ($formation['offensive'] ?? 50),
			'tactic_def' => (string) ($formation['tactic_def'] ?? $formationRow['tactic_def'] ?? 'deep_line'),
			'tactic_mid' => (string) ($formation['tactic_mid'] ?? $formationRow['tactic_mid'] ?? 'short_passing'),
			'tactic_att' => (string) ($formation['tactic_att'] ?? $formationRow['tactic_att'] ?? 'wings'),
			'press_def' => (int) ($formation['press_def'] ?? $formationRow['press_def'] ?? 1),
			'press_mid' => (int) ($formation['press_mid'] ?? $formationRow['press_mid'] ?? 1),
			'press_att' => (int) ($formation['press_att'] ?? $formationRow['press_att'] ?? 1),
			'tempo' => (string) ($formation['tempo'] ?? $formationRow['tempo'] ?? 'normal'),
			'buildup_risk' => (string) ($formation['buildup_risk'] ?? $formationRow['buildup_risk'] ?? 'balanced'),
			'defensive_width' => (string) ($formation['defensive_width'] ?? $formationRow['defensive_width'] ?? 'normal'),
			'attacking_width' => (string) ($formation['attacking_width'] ?? $formationRow['attacking_width'] ?? 'normal'),
			'attack_focus' => (string) ($formation['attack_focus'] ?? $formationRow['attack_focus'] ?? 'balanced'),
		);
		if (class_exists('TacticalSystemService')) {
			$out['tactic_def'] = TacticalSystemService::normalizeDefTactic($out['tactic_def']);
			$out['tactic_mid'] = TacticalSystemService::normalizeMidTactic($out['tactic_mid']);
			$out['tactic_att'] = TacticalSystemService::normalizeAttTactic($out['tactic_att']);
			$out['press_def'] = TacticalSystemService::normalizePressing($out['press_def']);
			$out['press_mid'] = TacticalSystemService::normalizePressing($out['press_mid']);
			$out['press_att'] = TacticalSystemService::normalizePressing($out['press_att']);
		}
		if (class_exists('MatchBehaviorService')) {
			$out['tempo'] = MatchBehaviorService::normalizeTempo($out['tempo']);
			$out['buildup_risk'] = MatchBehaviorService::normalizeBuildUpRisk($out['buildup_risk']);
			$out['defensive_width'] = MatchBehaviorService::normalizeWidth($out['defensive_width']);
			$out['attacking_width'] = MatchBehaviorService::normalizeWidth($out['attacking_width']);
			$out['attack_focus'] = MatchBehaviorService::normalizeAttackFocus($out['attack_focus']);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $formation
	 * @param array<string,mixed> $formationRow
	 * @param array<string,mixed> $match
	 * @return array<string,mixed>
	 */
	private function _mergeTacticsIntoFormation(array $formation, array $formationRow, array $match, $teamPrefix) {
		$liveChangesUsed = (int) ($match['match_' . $teamPrefix . '_offensive_changed'] ?? 0);
		$fromSpiel = ($liveChangesUsed > 0);
		$keys = array('tactic_def', 'tactic_mid', 'tactic_att', 'press_def', 'press_mid', 'press_att', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus');
		foreach ($keys as $key) {
			if ($this->_websoccer->getRequestParameter($key) !== null && $this->_websoccer->getRequestParameter($key) !== '') {
				$formation[$key] = $this->_websoccer->getRequestParameter($key);
				continue;
			}
			if ($fromSpiel && isset($match['match_' . $teamPrefix . '_' . $key])) {
				$formation[$key] = $match['match_' . $teamPrefix . '_' . $key];
			} elseif (isset($formationRow[$key])) {
				$formation[$key] = $formationRow[$key];
			}
		}
		if (class_exists('TacticalSystemService')) {
			if (isset($formation['tactic_def'])) {
				$formation['tactic_def'] = TacticalSystemService::normalizeDefTactic($formation['tactic_def']);
			}
			if (isset($formation['tactic_mid'])) {
				$formation['tactic_mid'] = TacticalSystemService::normalizeMidTactic($formation['tactic_mid']);
			}
			if (isset($formation['tactic_att'])) {
				$formation['tactic_att'] = TacticalSystemService::normalizeAttTactic($formation['tactic_att']);
			}
			foreach (array('press_def', 'press_mid', 'press_att') as $pk) {
				if (isset($formation[$pk])) {
					$formation[$pk] = TacticalSystemService::normalizePressing($formation[$pk]);
				}
			}
			if (class_exists('MatchBehaviorService')) {
				$formation['tempo'] = MatchBehaviorService::normalizeTempo($formation['tempo'] ?? 'normal');
				$formation['buildup_risk'] = MatchBehaviorService::normalizeBuildUpRisk($formation['buildup_risk'] ?? 'balanced');
				$formation['defensive_width'] = MatchBehaviorService::normalizeWidth($formation['defensive_width'] ?? 'normal');
				$formation['attacking_width'] = MatchBehaviorService::normalizeWidth($formation['attacking_width'] ?? 'normal');
				$formation['attack_focus'] = MatchBehaviorService::normalizeAttackFocus($formation['attack_focus'] ?? 'balanced');
			}
			if (isset($formation['tactic_mid'], $formation['tactic_att'])) {
				$legacy = TacticalSystemService::deriveLegacyFlags($formation['tactic_mid'], $formation['tactic_att']);
				$formation['longpasses'] = $legacy['longpasses'];
				$formation['counterattacks'] = $legacy['counterattacks'];
			}
		}
		return $formation;
	}

	/**
	 * Planned subs live on aufstellung (w1_*); simulation reads spiel (home_w1_*).
	 *
	 * @param array<string,mixed> $formation
	 * @param array<string,mixed> $formationRow
	 * @param array<string,mixed> $match
	 */
	private function _mergePlannedSubsFromMatchAndFormation(array &$formation, array $formationRow, array $match, $teamPrefix) {
		$matchMinutes = (int) ($match['match_minutes'] ?? 0);
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$spielOut = (int) ($match[$teamPrefix . '_sub' . $subNo . '_out'] ?? 0);
			$spielIn = (int) ($match[$teamPrefix . '_sub' . $subNo . '_in'] ?? 0);
			$spielMin = (int) ($match[$teamPrefix . '_sub' . $subNo . '_minute'] ?? 0);
			$spielComplete = ($spielOut > 0 && $spielIn > 0 && $spielMin > 0);
			$spielCleared = ($spielOut < 1 && $spielIn < 1 && $spielMin < 1);

			if ($matchMinutes > 0) {
				if ($spielComplete) {
					$formation['sub' . $subNo . '_out'] = $spielOut;
					$formation['sub' . $subNo . '_in'] = $spielIn;
					$formation['sub' . $subNo . '_minute'] = $spielMin;
					if (isset($match[$teamPrefix . '_sub' . $subNo . '_condition'])) {
						$formation['sub' . $subNo . '_condition'] = (string) $match[$teamPrefix . '_sub' . $subNo . '_condition'];
					}
					if (isset($match[$teamPrefix . '_sub' . $subNo . '_position'])) {
						$formation['sub' . $subNo . '_position'] = (string) $match[$teamPrefix . '_sub' . $subNo . '_position'];
					}
				} elseif ($spielCleared) {
					$formation['sub' . $subNo . '_out'] = '';
					$formation['sub' . $subNo . '_in'] = '';
					$formation['sub' . $subNo . '_minute'] = '';
					$formation['sub' . $subNo . '_condition'] = 'none';
					$formation['sub' . $subNo . '_position'] = '';
				}
				continue;
			}

			$fOut = (int) ($formationRow['w' . $subNo . '_raus'] ?? 0);
			$fIn = (int) ($formationRow['w' . $subNo . '_rein'] ?? 0);
			$fMin = (int) ($formationRow['w' . $subNo . '_minute'] ?? 0);
			if ($fOut > 0 && $fIn > 0 && $fMin > 0) {
				$formation['sub' . $subNo . '_out'] = $fOut;
				$formation['sub' . $subNo . '_in'] = $fIn;
				$formation['sub' . $subNo . '_minute'] = $fMin;
				if (isset($formationRow['w' . $subNo . '_condition'])) {
					$formation['sub' . $subNo . '_condition'] = (string) $formationRow['w' . $subNo . '_condition'];
				}
				if (isset($formationRow['w' . $subNo . '_position'])) {
					$formation['sub' . $subNo . '_position'] = (string) $formationRow['w' . $subNo . '_position'];
				}
			}
		}
	}

	/**
	 * @param array<string,mixed> $formation
	 */
	private function _normalizeSubConditions(array &$formation) {
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$key = 'sub' . $subNo . '_condition';
			if (!isset($formation[$key])) {
				continue;
			}
			$val = trim((string) $formation[$key]);
			if ($val === '' || strtolower($val) === 'none') {
				$formation[$key] = 'none';
			}
		}
	}

	/**
	 * Kopiert geplante Wechsel aus aufstellung nach spiel, falls dort noch leer (ältere Saves).
	 */
	private function _ensurePlannedSubsOnSpiel($matchId, $teamId, array $formationRow, $teamPrefix) {
		if ($matchId < 1 || $teamId < 1 || !count($formationRow)) {
			return;
		}
		$mRes = $this->_db->querySelect('home_verein, gast_verein', 'spiel', 'id = %d', (int) $matchId, 1);
		if (!$mRes) {
			return;
		}
		$mRow = $mRes->fetch_array();
		$mRes->free();
		if (!$mRow) {
			return;
		}
		$homeId = (int) ($mRow['home_verein'] ?? 0);
		$dbPrefix = ($teamId === $homeId) ? 'home' : 'gast';
		$match = MatchesDataService::getMatchSubstitutionsById($this->_websoccer, $this->_db, (int) $matchId);
		$upd = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$spielIn = (int) ($match[$teamPrefix . '_sub' . $subNo . '_in'] ?? 0);
			$fIn = (int) ($formationRow['w' . $subNo . '_rein'] ?? 0);
			$fOut = (int) ($formationRow['w' . $subNo . '_raus'] ?? 0);
			if ($fIn < 1) {
				continue;
			}
			if ($spielIn > 0 && $spielIn === $fIn) {
				continue;
			}
			if ($fOut > 0) {
				$upd[$dbPrefix . '_w' . $subNo . '_raus'] = $fOut;
			}
			$upd[$dbPrefix . '_w' . $subNo . '_rein'] = $fIn;
			if (isset($formationRow['w' . $subNo . '_minute']) && (int) $formationRow['w' . $subNo . '_minute'] > 0) {
				$upd[$dbPrefix . '_w' . $subNo . '_minute'] = (int) $formationRow['w' . $subNo . '_minute'];
			}
			if (isset($formationRow['w' . $subNo . '_condition'])) {
				$upd[$dbPrefix . '_w' . $subNo . '_condition'] = $formationRow['w' . $subNo . '_condition'];
			}
			if (isset($formationRow['w' . $subNo . '_position'])) {
				$upd[$dbPrefix . '_w' . $subNo . '_position'] = $formationRow['w' . $subNo . '_position'];
			}
		}
		if (count($upd)) {
			if (class_exists('MatchesDataService')) {
				$upd = MatchesDataService::filterSpielUpdateColumns($this->_db, $upd);
			}
			if (count($upd)) {
				try {
					$this->_db->queryUpdate($upd, 'spiel', 'id = %d', (int) $matchId);
				} catch (Throwable $e) {
					// Nur interne Sync-Hilfe — Seitenaufruf darf nicht abbrechen.
				}
			}
		}
	}

	/**
	 * @param array<int,array<string,mixed>> $benchPlayers
	 * @param array<string,mixed> $formationRow
	 * @param array<string,mixed> $formation
	 * @return array<int,array<string,mixed>>
	 */
	private function _buildBenchPlayersForSubs(array $benchPlayers, array $formationRow, array $formation, $teamId) {
		$byId = array();
		foreach ($benchPlayers as $player) {
			$pid = (int) ($player['id'] ?? 0);
			if ($pid > 0) {
				$byId[$pid] = $player;
			}
		}
		$needIds = array();
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			$pid = 0;
			if (isset($formation['bench' . $benchNo])) {
				$pid = (int) $formation['bench' . $benchNo];
			} elseif (isset($formationRow['ersatz' . $benchNo])) {
				$pid = (int) $formationRow['ersatz' . $benchNo];
			}
			if ($pid > 0 && !isset($byId[$pid])) {
				$needIds[$pid] = $pid;
			}
		}
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			foreach (array('out', 'in') as $part) {
				$pid = (int) ($formation['sub' . $subNo . '_' . $part] ?? 0);
				if ($pid > 0 && !isset($byId[$pid])) {
					$needIds[$pid] = $pid;
				}
			}
		}
		if (count($needIds)) {
			$loaded = $this->_loadPlayersByIdsForTeam($needIds, $teamId);
			foreach ($loaded as $pid => $player) {
				$byId[$pid] = $player;
			}
		}
		$out = array_values($byId);
		$out = $this->_enrichPlayers($out, array(), array(), false);
		usort($out, function ($a, $b) {
			$na = (string) ($a['display_name'] ?? $a['lastname'] ?? '');
			$nb = (string) ($b['display_name'] ?? $b['lastname'] ?? '');
			return strcasecmp($na, $nb);
		});
		return $out;
	}

	/**
	 * @param array<int,int> $playerIds
	 * @return array<int,array<string,mixed>>
	 */
	private function _loadPlayersByIdsForTeam(array $playerIds, $teamId) {
		$playerIds = array_values(array_filter(array_map('intval', $playerIds)));
		if (!count($playerIds)) {
			return array();
		}
		$inList = implode(',', $playerIds);
		$columns = array(
			'id' => 'id',
			'vorname' => 'firstname',
			'nachname' => 'lastname',
			'kunstname' => 'pseudonym',
			'position_main' => 'position_main',
			'position_second' => 'position_second',
			'position_third' => 'position_third',
			'w_staerke' => 'strength',
			'w_frische' => 'strength_freshness',
		);
		$result = $this->_db->querySelect($columns, 'spieler', 'id IN (' . $inList . ') AND verein_id = %d', array((int) $teamId));
		$out = array();
		if ($result) {
			while ($row = $result->fetch_array()) {
				$pid = (int) ($row['id'] ?? 0);
				if ($pid < 1) {
					continue;
				}
				$row['display_name'] = $this->_playerDisplayName($row);
				$row['fitness'] = (int) ($row['strength_freshness'] ?? 100);
				$out[$pid] = $row;
			}
			$result->free();
		}
		return $out;
	}

	private function _fetchYellowCardsByPlayer($matchId, $teamId) {
		$map = array();
		$res = $this->_db->querySelect(
			'spieler_id, karte_gelb',
			'spiel_berechnung',
			'spiel_id = %d AND team_id = %d AND karte_gelb > 0',
			array((int) $matchId, (int) $teamId)
		);
		if ($res) {
			while ($row = $res->fetch_array()) {
				$pid = (int) ($row['spieler_id'] ?? 0);
				if ($pid > 0) {
					$map[$pid] = (int) ($row['karte_gelb'] ?? 1);
				}
			}
			$res->free();
		}
		return $map;
	}

	private function _fetchShotsOnTarget($matchId, $homeId, $guestId) {
		$out = array('home' => 0, 'guest' => 0);
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureExtendedStatsSchema($this->_db);
		}
		try {
			$cols = array('SUM(COALESCE(shots_on_target,0))' => 'sot');
			foreach (array('home' => (int) $homeId, 'guest' => (int) $guestId) as $key => $tid) {
				if ($tid < 1) {
					continue;
				}
				$res = $this->_db->querySelect($cols, 'spiel_berechnung', 'spiel_id = %d AND team_id = %d', array((int) $matchId, $tid));
				$row = $res ? $res->fetch_array() : null;
				if ($res) {
					$res->free();
				}
				$out[$key] = (int) ($row['sot'] ?? 0);
			}
		} catch (Throwable $e) {
			// Spalte shots_on_target fehlt auf älteren Installationen — Seite darf nicht abstürzen.
		}
		return $out;
	}

	private function _enrichPlayers(array $players, array $formation, array $yellowCards, $onField = true) {
		$out = array();
		$slotByPlayer = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($formation['player' . $i] ?? 0);
			if ($pid > 0) {
				$slotByPlayer[$pid] = $i;
			}
		}
		foreach ($players as $player) {
			$pid = (int) ($player['id'] ?? 0);
			$chosenPos = '';
			if ($onField && isset($slotByPlayer[$pid])) {
				$slotNo = (int) $slotByPlayer[$pid];
				$chosenPos = (string) ($formation['player' . $slotNo . '_pos'] ?? '');
			}
			if ($chosenPos === '') {
				$chosenPos = (string) ($player['match_position_main'] ?? $player['position_main'] ?? '');
			}
			$chosenPos = $this->_normalizeSlotCode($chosenPos);
			$baseStrength = (float) ($player['strength'] ?? 0);
			$effStrength = $baseStrength;
			$positionReduction = SimulationHelper::getPositionStrengthReduction($chosenPos, $player['position_main'] ?? '', $player['position_second'] ?? '', $player['position_third'] ?? '');
			if ($positionReduction > 0) $effStrength = (int) round($baseStrength * (1 - $positionReduction / 100));
			$fitness = (int) ($player['strength_freshness'] ?? 100);
			$grade = (float) ($player['grade'] ?? 0);
			$status = 'ok';
			if ($fitness < 50 || ($grade >= 5.0 && $grade > 0)) {
				$status = 'danger';
			} elseif (isset($yellowCards[$pid]) || $fitness < 75) {
				$status = 'warn';
			} elseif ($grade > 0 && $grade <= 3.0) {
				$status = 'good';
			}
			$player['chosen_pos'] = $chosenPos;
			$player['eff_strength'] = $effStrength;
			$player['fitness'] = $fitness;
			$player['status'] = $status;
			$player['has_yellow'] = isset($yellowCards[$pid]);
			$player['display_name'] = $this->_playerDisplayName($player);
			$player['positions_label'] = $this->_formatPlayerPositionsLabel($player);
			$out[] = $player;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private function _formatPlayerPositionsLabel(array $player) {
		$parts = array();
		foreach (array('position_main', 'position_second', 'position_third') as $key) {
			$pos = trim((string) ($player[$key] ?? ''));
			if ($pos !== '' && !in_array($pos, $parts, true)) {
				$parts[] = $pos;
			}
		}
		return implode('/', $parts);
	}

	private function _playerDisplayName(array $player) {
		if (!empty($player['pseudonym'])) {
			return (string) $player['pseudonym'];
		}
		$fn = isset($player['firstname']) ? (string) $player['firstname'] : '';
		$ln = isset($player['lastname']) ? (string) $player['lastname'] : '';
		if ($fn !== '' && $ln !== '') {
			return mb_substr($fn, 0, 1, 'UTF-8') . '. ' . $ln;
		}
		return trim($fn . ' ' . $ln);
	}

	private function _buildRecommendedSubs(array $field, array $bench, array $yellowCards) {
		$items = array();
		if (!count($bench)) {
			return $items;
		}
		foreach ($field as $outPlayer) {
			$reasonKey = '';
			$pid = (int) ($outPlayer['id'] ?? 0);
			$fitness = (int) ($outPlayer['fitness'] ?? 100);
			$grade = (float) ($outPlayer['grade'] ?? 0);
			if ($fitness < 50) {
				$reasonKey = 'match_live_rec_reason_fitness';
			} elseif (isset($yellowCards[$pid])) {
				$reasonKey = 'match_live_rec_reason_yellow';
			} elseif ($grade >= 5.0 && $grade > 0) {
				$reasonKey = 'match_live_rec_reason_performance';
			} else {
				continue;
			}
			$bestIn = null;
			$bestScore = -1;
			$mainPos = (string) ($outPlayer['chosen_pos'] ?? $outPlayer['position_main'] ?? '');
			foreach ($bench as $inPlayer) {
				$inId = (int) ($inPlayer['id'] ?? 0);
				if ($inId < 1) {
					continue;
				}
				$score = (int) ($inPlayer['strength_freshness'] ?? 0) + (float) ($inPlayer['strength'] ?? 0);
				if ($mainPos !== '' && (($inPlayer['position_main'] ?? '') === $mainPos || ($inPlayer['position_second'] ?? '') === $mainPos)) {
					$score += 40;
				}
				if ($score > $bestScore) {
					$bestScore = $score;
					$bestIn = $inPlayer;
				}
			}
			if ($bestIn === null) {
				continue;
			}
			$items[] = array(
				'out' => $outPlayer,
				'in' => $bestIn,
				'reason_key' => $reasonKey,
			);
			if (count($items) >= 3) {
				break;
			}
		}
		return $items;
	}

	private function _buildMatchTimeline(array $reportMessages, array $match, $teamPrefix, $currentMinute) {
		$events = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$min = (int) ($match[$teamPrefix . '_sub' . $subNo . '_minute'] ?? 0);
			$outId = (int) ($match[$teamPrefix . '_sub' . $subNo . '_out'] ?? 0);
			$inId = (int) ($match[$teamPrefix . '_sub' . $subNo . '_in'] ?? 0);
			if ($min > 0 && $min <= $currentMinute && $outId > 0 && $inId > 0) {
				$events[] = array(
					'minute' => $min,
					'minute_label' => $this->_liveMinuteLabel($min, $match),
					'kind' => 'sub',
					'out_id' => $outId,
					'in_id' => $inId,
				);
			}
		}
		foreach ($reportMessages as $rm) {
			$minute = (int) ($rm['minute'] ?? 0);
			if ($minute < 1 || $minute > $currentMinute) {
				continue;
			}
			$type = (string) ($rm['type'] ?? '');
			$canonicalKind = strtolower((string) ($rm['mc_kind'] ?? ''));
			$kind = '';
			$eventType = strtolower((string) ($rm['mc_event_type'] ?? ''));
			$goalExcluded = stripos($type, 'Torwart') === 0 || stripos($type, 'kein_Tor') !== false
				|| strpos($eventType, 'goalkeeper') !== false;
			$isGoal = !$goalExcluded && !empty($rm['mc_is_goal']);
			if ($isGoal) {
				$kind = 'goal';
			} elseif (stripos($type, 'Gelb-Rot') !== false || stripos($type, 'Gelb_Rot') !== false
					|| stripos($type, 'Rot') !== false || stripos($type, 'Red') !== false) {
				$kind = 'card_red';
			} elseif ($canonicalKind === 'card' || stripos($type, 'Gelb') !== false || stripos($type, 'Yellow') !== false) {
				$kind = 'card_yellow';
			} elseif (stripos($type, 'Auswechslung') !== false || stripos($type, 'Substitution') !== false) {
				$kind = 'sub';
			}
			if ($kind === '') {
				continue;
			}
			$label = '';
			if (!empty($rm['playerNames'])) {
				$parts = explode(';', (string) $rm['playerNames']);
				$label = trim($parts[0]);
			}
			$events[] = array(
				'minute' => $minute,
				'minute_label' => $this->_liveMinuteLabel($minute, $match),
				'kind' => $kind,
				'label' => $label,
				'score' => (string) ($rm['goals'] ?? ''),
			);
		}
		usort($events, function ($a, $b) {
			if ($a['minute'] === $b['minute']) {
				return 0;
			}
			return ($a['minute'] > $b['minute']) ? -1 : 1;
		});
		return array_slice($events, 0, 18);
	}

	private function _liveMinuteLabel($minute, array $match) {
		if (class_exists('LiveMatchPresentationService')) {
			return LiveMatchPresentationService::minuteLabel($minute, $match);
		}
		return (string) max(0, (int) $minute);
	}

	private function _extractLastAction(array $reportMessages, $currentMinute) {
		foreach ($reportMessages as $rm) {
			$minute = (int) ($rm['minute'] ?? 0);
			if ($minute < 1 || $minute > $currentMinute) {
				continue;
			}
			$type = (string) ($rm['type'] ?? '');
			if (stripos($type, 'Taktik') !== false) {
				continue;
			}
			$label = '';
			if (!empty($rm['playerNames'])) {
				$parts = explode(';', (string) $rm['playerNames']);
				$label = trim($parts[0]);
			}
			if ($label === '' && !empty($rm['message'])) {
				$label = strip_tags((string) $rm['message']);
			}
			if ($label !== '') {
				return array('minute' => $minute, 'label' => $label);
			}
		}
		return null;
	}

	private function _buildTeamMood($myGoals, $oppGoals, array $quickStats, $isHome) {
		$poss = $isHome ? (int) ($quickStats['possession_home'] ?? 50) : (int) ($quickStats['possession_guest'] ?? 50);
		if ($myGoals > $oppGoals) {
			return array('key' => 'match_live_mood_motivated', 'level' => 'good');
		}
		if ($myGoals < $oppGoals) {
			return array('key' => 'match_live_mood_nervous', 'level' => 'warn');
		}
		if ($poss >= 58) {
			return array('key' => 'match_live_mood_dominant', 'level' => 'good');
		}
		return array('key' => 'match_live_mood_neutral', 'level' => 'neutral');
	}

	private function _buildCoachHints($previewOpponentAnalysis, array $quickStats, $isHome, $myGoals, $oppGoals) {
		$hints = array();
		if (is_array($previewOpponentAnalysis)) {
			$reco = trim((string) ($previewOpponentAnalysis['recommendation'] ?? ''));
			if ($reco !== '') {
				$hints[] = array('text' => $reco, 'level' => 'info');
			}
			$halftime = trim((string) ($previewOpponentAnalysis['halftime_note'] ?? ''));
			if ($halftime !== '' && count($hints) < 3) {
				$hints[] = array('text' => $halftime, 'level' => 'info');
			}
		}
		$poss = $isHome ? (int) ($quickStats['possession_home'] ?? 50) : (int) ($quickStats['possession_guest'] ?? 50);
		$shots = $isHome ? (int) ($quickStats['shots_home'] ?? 0) : (int) ($quickStats['shots_guest'] ?? 0);
		$oppShots = $isHome ? (int) ($quickStats['shots_guest'] ?? 0) : (int) ($quickStats['shots_home'] ?? 0);
		if (count($hints) < 3 && $poss < 42) {
			$hints[] = array('text' => getMessage('match_live_hint_low_possession'), 'level' => 'warn');
		}
		if (count($hints) < 3 && $oppShots >= $shots + 4) {
			$hints[] = array('text' => getMessage('match_live_hint_opponent_shots'), 'level' => 'danger');
		}
		if (count($hints) < 3 && $myGoals < $oppGoals) {
			$hints[] = array('text' => getMessage('match_live_hint_trailing'), 'level' => 'warn');
		}
		return $hints;
	}

	private function _averagePressLevel(array $formationRow) {
		if (!count($formationRow)) {
			return 1;
		}
		$sum = 0;
		$n = 0;
		foreach (array('press_def', 'press_mid', 'press_att') as $col) {
			if (isset($formationRow[$col])) {
				$sum += (int) $formationRow[$col];
				$n++;
			}
		}
		return $n > 0 ? (int) round($sum / $n) : 1;
	}

	private function getManagedTeamIds() {
		$userId = (int) $this->_websoccer->getUser()->id;
		if ($userId < 1) {
			return array();
		}
		$result = $this->_db->querySelect('id', 'verein', 'user_id = %d AND status = 1', $userId, 100);
		$ids = array();
		while ($row = $result->fetch_array()) {
			$id = isset($row['id']) ? (int) $row['id'] : 0;
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		$result->free();
		return array_values(array_unique($ids));
	}

}

?>
