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

require_once dirname(__FILE__) . '/../FrontMessage.class.php';
if (!class_exists('LiveMatchPresentationService', false)) {
	require_once dirname(__FILE__) . '/../services/LiveMatchPresentationService.class.php';
}

/**
 * Saves tactic changes during a match.
 */
class SaveMatchChangesController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	private $_addedPlayers;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
		$this->_addedPlayers = array();
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {
        require_once __DIR__.'/../services/TacticsV2Transaction.class.php';
        $id=(int)($parameters['id']??$this->_websoccer->getRequestParameter('id'));
        return TacticsV2Transaction::run($this->_db,'spiel',$id,fn()=>$this->executeTacticalCommand($parameters));
    }

    private function executeTacticalCommand($parameters) {
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($this->_db);
			SimulationStateHelper::ensureLiveMatchTacticSchema($this->_db);
		}
		if (class_exists('MatchesDataService')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
		}

		$parameters['offensive'] = max(1, min(100, (int) ($parameters['offensive'] ?? 50)));
		if (class_exists('TacticalSystemService')) {
			$requestedPreset = trim((string) ($parameters['formation_preset'] ?? ''));
			$parameters['formation_preset'] = TacticalSystemService::isValidPreset($requestedPreset)
				? TacticalSystemService::canonicalPresetId($requestedPreset)
				: '';
			$parameters['tactic_def'] = TacticalSystemService::normalizeDefTactic($parameters['tactic_def'] ?? 'deep_line');
			$parameters['tactic_mid'] = TacticalSystemService::normalizeMidTactic($parameters['tactic_mid'] ?? 'short_passing');
			$parameters['tactic_att'] = TacticalSystemService::normalizeAttTactic($parameters['tactic_att'] ?? 'wings');
			$parameters['press_def'] = TacticalSystemService::normalizePressing($parameters['press_def'] ?? 1);
			$parameters['press_mid'] = TacticalSystemService::normalizePressing($parameters['press_mid'] ?? 1);
			$parameters['press_att'] = TacticalSystemService::normalizePressing($parameters['press_att'] ?? 1);
			$legacy = TacticalSystemService::deriveLegacyFlags($parameters['tactic_mid'], $parameters['tactic_att']);
			$parameters['longpasses'] = $legacy['longpasses'];
			$parameters['counterattacks'] = $legacy['counterattacks'];
		} else {
			$parameters['longpasses'] = ((string) ($parameters['longpasses'] ?? '0') === '1') ? '1' : '0';
			$parameters['counterattacks'] = ((string) ($parameters['counterattacks'] ?? '0') === '1') ? '1' : '0';
		}
		if (class_exists('MatchBehaviorService')) {
			$parameters['tempo'] = MatchBehaviorService::normalizeTempo($parameters['tempo'] ?? 'normal');
			$parameters['buildup_risk'] = MatchBehaviorService::normalizeBuildUpRisk($parameters['buildup_risk'] ?? 'balanced');
			$parameters['defensive_width'] = MatchBehaviorService::normalizeWidth($parameters['defensive_width'] ?? 'normal');
			$parameters['attacking_width'] = MatchBehaviorService::normalizeWidth($parameters['attacking_width'] ?? 'normal');
			$parameters['attack_focus'] = MatchBehaviorService::normalizeAttackFocus($parameters['attack_focus'] ?? 'balanced');
		}

		$user = $this->_websoccer->getUser();
		$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$managedTeamIds = $this->getManagedTeamIds((int) $user->id);
		$requestedTeamId = (int) $this->_websoccer->getRequestParameter('teamid');
		if ($requestedTeamId > 0 && in_array($requestedTeamId, $managedTeamIds, true)) {
			$teamId = $requestedTeamId;
		}
		$ntReq = trim((string) $this->_websoccer->getRequestParameter('nationalteam'));
		$teamType = ($ntReq === 'u19' || $ntReq === '2') ? 'u19' : 'first';
		$nationalTeamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $teamType);
		$matchId = $parameters['id'];

		// check and get match data
		$matchinfo = MatchesDataService::getMatchSubstitutionsById($this->_websoccer, $this->_db, $matchId);
		if (!isset($matchinfo['match_id'])) {
			throw new BusinessRuleException(getMessage('formation_err_nonextmatch'));
		}

		if ($matchinfo['match_home_id'] != $teamId && $matchinfo['match_guest_id'] != $teamId) {
			// Fallback for users managing multiple clubs.
			foreach ($managedTeamIds as $managedTeamId) {
				if ($matchinfo['match_home_id'] == $managedTeamId || $matchinfo['match_guest_id'] == $managedTeamId) {
					$teamId = (int) $managedTeamId;
					break;
				}
			}
		}

		// check whether user is one of the team managers
		if ($matchinfo['match_home_id'] != $teamId && $matchinfo['match_guest_id'] != $teamId
				&& $matchinfo['match_home_id'] != $nationalTeamId && $matchinfo['match_guest_id'] != $nationalTeamId) {
			throw new Exception('nice try');
		}

		// Die Engine kann fuer die zeitversetzte Live-Praesentation bereits
		// vorausberechnet sein. Eingriffe bleiben bis zum sichtbaren Abpfiff
		// erlaubt; der rohe Datenbankwert berechnet darf das nicht sperren.
		$liveMatchState = $this->_getLivePresentationMatch($matchinfo);
		if (!empty($liveMatchState['match_simulated'])) {
			throw new BusinessRuleException(getMessage('match_details_match_completed'));
		}
		$matchinfo['match_minutes'] = (int) ($liveMatchState['match_minutes'] ?? $matchinfo['match_minutes']);
		$matchinfo['match_minute_label'] = (string) ($liveMatchState['match_minute_label'] ?? $matchinfo['match_minutes']);

		// Der Simulator und Live-Eingriffe muessen dieselbe exklusive Sperre
		// verwenden. Sonst kann ein bereits laufender Simulationsschritt den
		// gerade gespeicherten Formationswechsel mit seinem alten Zustand
		// unmittelbar wieder ueberschreiben.
		$liveLockName = 'ftg_match_' . (int) $matchId;
		$liveLockAcquired = false;
		$lockResult = @$this->_db->connection->query(
			"SELECT GET_LOCK('" . $liveLockName . "',3) AS acquired"
		);
		$lockRow = $lockResult ? $lockResult->fetch_assoc() : null;
		if ($lockResult) $lockResult->free();
		$liveLockAcquired = $lockRow && (int) ($lockRow['acquired'] ?? 0) === 1;
		if (!$liveLockAcquired) {
			$this->_traceLiveIntervention($matchId, (int) $matchinfo['match_minutes'], 'live_change_lock_timeout', 'error',
				'Der Live-Eingriff konnte nicht exklusiv zwischen zwei Simulationsschritten reserviert werden.', array(
					'user_id' => (int) $user->id,
					'team_id' => (int) $teamId,
				));
			throw new BusinessRuleException('Die Match-Engine verarbeitet gerade den nächsten Spielschritt. Bitte den Eingriff erneut absenden. Es wurde nichts verändert.');
		}
		@$this->_db->connection->query(
			"UPDATE `spiel` SET `blocked`='1' WHERE `id`=" . (int) $matchId . " AND `berechnet`!='1'"
		);
		$dbForLiveUnlock = $this->_db;
		$matchIdForLiveUnlock = (int) $matchId;
		$lockNameForLiveUnlock = $liveLockName;
        $pendingAdjudicationFilter=MatchesDataService::spielTableHasColumn($this->_db,'decision_type')?" AND COALESCE(decision_type,'') <> 'abandoned'":'';
		register_shutdown_function(function () use ($dbForLiveUnlock, $matchIdForLiveUnlock, $lockNameForLiveUnlock,$pendingAdjudicationFilter) {
			if (isset($dbForLiveUnlock->connection)) {
				@$dbForLiveUnlock->connection->query(
					"UPDATE `spiel` SET `blocked`='0' WHERE `id`=" . $matchIdForLiveUnlock . " AND `blocked`='1'".$pendingAdjudicationFilter
				);
				@$dbForLiveUnlock->connection->query("SELECT RELEASE_LOCK('" . $lockNameForLiveUnlock . "')");
			}
		});
		// Nach einem moeglichen Warten nicht mit dem zuvor gelesenen Minuten- und
		// Wechselzustand weiterarbeiten.
		$matchinfo = MatchesDataService::getMatchSubstitutionsById($this->_websoccer, $this->_db, $matchId);
        if(getConfig('sim_strategy','DefaultSimulationStrategy')==='DiscreteSpatialMatchStrategy' && SpatialMatchRuntimeStore::hasCheckpoint($this->_db,$matchId)) {
            $runtime=SpatialMatchRuntimeStore::load($this->_db,$matchId);
            if($runtime->isCompleted)throw new BusinessRuleException(getMessage('match_details_match_completed'));
        }
		$liveMatchState = $this->_getLivePresentationMatch($matchinfo);
		if (!isset($matchinfo['match_id']) || !empty($liveMatchState['match_simulated'])) {
			throw new BusinessRuleException(getMessage('match_details_match_completed'));
		}
		$matchinfo['match_minutes'] = (int) ($liveMatchState['match_minutes'] ?? $matchinfo['match_minutes']);
		$matchinfo['match_minute_label'] = (string) ($liveMatchState['match_minute_label'] ?? $matchinfo['match_minutes']);

		// update match fields
		$columns = array();
		$teamPrefix = ($matchinfo['match_home_id'] == $teamId || $matchinfo['match_home_id'] == $nationalTeamId) ? 'home' : 'guest';
		$teamPrefixDb = ($matchinfo['match_home_id'] == $teamId || $matchinfo['match_home_id'] == $nationalTeamId) ? 'home' : 'gast';
		// Nach einem Platzverweis stehen regelkonform nur noch zehn (oder bei
		// mehreren Karten weniger) Spieler auf dem Feld. Die Live-Aufstellung
		// muss genau diese aktuelle Feldgröße prüfen, nicht immer starr elf.
		$expectedLiveFieldCount = 11;
		$parameters = $this->_repairSubmittedStartingEleven($parameters, $matchId, $teamId, (int) $user->id, (int) $matchinfo['match_minutes'], $expectedLiveFieldCount);
		$previousFormationPreset = $this->_resolveCurrentFormationPreset($matchinfo, $teamPrefix, $matchId, $teamId);
		$newFormationPreset = trim((string) ($parameters['formation_preset'] ?? ''));
		$formationChanged = class_exists('TacticalSystemService')
			&& TacticalSystemService::isValidPreset($newFormationPreset)
			&& TacticalSystemService::canonicalPresetId($newFormationPreset) !== $previousFormationPreset;
		if ($formationChanged) {
			$newFormationPreset = TacticalSystemService::canonicalPresetId($newFormationPreset);
			$columns[$teamPrefixDb . '_formation_preset'] = $newFormationPreset;
			$columns[$teamPrefixDb . '_setup'] = TacticalSystemService::setupForPreset($newFormationPreset);
		}
		$positionChanges = $this->_collectPositionChanges($parameters, $matchId, $teamId);
		$this->_validateSubmittedStartingEleven($parameters, $expectedLiveFieldCount);

$modernEncoded=null;
        $modernChanged=false;
		$modernInput=$parameters['tactics_v2']??$this->_websoccer->getRequestParameter('tactics_v2');
        if($modernInput!==null && $modernInput!=='') {
            $modern=TacticsV2Catalog::normalize($modernInput);
            if(!FormationDataService::hasFormationColumn($this->_db,'tactics_v2'))throw new ApplicationValidationException('Bitte zuerst die Migration Taktikzentrale 2.0 ausführen.');
            foreach($modern['slots'] as $slot=>$assignment) {
                if($assignment['player_id']!==(int)($parameters['player'.$slot]??0) || $assignment['position']!==strtr(explode('.',(string)($parameters['player'.$slot.'_pos']??''))[0],array('LA'=>'LS','RA'=>'RS')))throw new ApplicationValidationException('Die Spieleranweisungen gehören nicht zur aktuellen Live-Aufstellung.');
            }
            $modernEncoded=TacticsV2Catalog::encode($modern);
            $modernChanged=TacticsV2Catalog::behaviorChanged($matchinfo['match_'.$teamPrefix.'_tactics_v2']??null,$modern);
        }

		// consider already executed subs
		$occupiedSubPos = array();
		$existingFutureSubs = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$existingMinute = (int) $matchinfo[$teamPrefix . '_sub'. $subNo . '_minute'];

			if ($existingMinute > 0 && $existingMinute <= $matchinfo['match_minutes']) {
				$occupiedSubPos[$subNo] = TRUE;
			} elseif ($existingMinute > 0) {
				$existingFutureSubs[$matchinfo[$teamPrefix . '_sub'. $subNo . '_out']] = array(
						'minute' => $matchinfo[$teamPrefix . '_sub'. $subNo . '_minute'],
						'in' => $matchinfo[$teamPrefix . '_sub'. $subNo . '_in'],
						'condition' => $matchinfo[$teamPrefix . '_sub'. $subNo . '_condition'],
						'position' => $matchinfo[$teamPrefix . '_sub'. $subNo . '_position'],
						'slot' => $subNo
						);
			}

		}

		// save subs (form slot sub1..sub5 maps to spiel w-slot 1..5 — not "first free slot")
		// Live Match 2.0: Ein vorbereiteter Wechsel wartet nur bis zum nächsten
		// Engine-Schritt/geeigneten Stopp, nicht bis zum Ende des alten Simulationsblocks.
		$nextPossibleMinute = (int) $matchinfo['match_minutes'] + 1;
		$subColumns = array();

		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if (isset($occupiedSubPos[$subNo])) {
				continue;
			}

			$newOut = (int) $parameters['sub' . $subNo . '_out'];
			$newIn = (int) $parameters['sub' . $subNo . '_in'];
			$newMinute = (int) $parameters['sub' . $subNo . '_minute'];
			$newCondition = (string) ($parameters['sub' . $subNo . '_condition'] ?? 'none');
			$newPosition = (string) ($parameters['sub' . $subNo . '_position'] ?? '');

			if ($newOut < 1 || $newIn < 1 || $newMinute < 1) {
				$cleared = self::_emptyLiveSubSlotColumns($teamPrefixDb, $subNo);
				foreach ($cleared as $k => $v) {
					$subColumns[$k] = $v;
					$columns[$k] = $v;
				}
				if ($newIn > 0 || $newOut > 0 || $newMinute > 0) {
					$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
						'',
						getMessage('match_live_sub_incomplete_cleared', $subNo)));
				}
				continue;
			}

			$saveSub = true;
			if (isset($existingFutureSubs[$newOut]) && (int) $existingFutureSubs[$newOut]['slot'] === $subNo
					&& $newIn == (int) $existingFutureSubs[$newOut]['in']
					&& $newCondition == (string) $existingFutureSubs[$newOut]['condition']
					&& $newMinute == (int) $existingFutureSubs[$newOut]['minute']
					&& $newPosition == (string) $existingFutureSubs[$newOut]['position']) {
				$saveSub = false;
			}

			if ($saveSub && $newMinute < $nextPossibleMinute) {
				$newMinute = $nextPossibleMinute;
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
						'',
						getMessage('match_details_changes_too_late_altered', $subNo)));
			}

			$subColumns[$teamPrefixDb . '_w' . $subNo . '_raus'] = (string) $newOut;
			$subColumns[$teamPrefixDb . '_w' . $subNo . '_rein'] = (string) $newIn;
			$subColumns[$teamPrefixDb . '_w' . $subNo . '_minute'] = (string) $newMinute;
			$subColumns[$teamPrefixDb . '_w' . $subNo . '_condition'] = $newCondition;
			$subColumns[$teamPrefixDb . '_w' . $subNo . '_position'] = $newPosition;
			$columns[$teamPrefixDb . '_w' . $subNo . '_raus'] = (string) $newOut;
			$columns[$teamPrefixDb . '_w' . $subNo . '_rein'] = (string) $newIn;
			$columns[$teamPrefixDb . '_w' . $subNo . '_minute'] = (string) $newMinute;
			$columns[$teamPrefixDb . '_w' . $subNo . '_condition'] = $newCondition;
			$columns[$teamPrefixDb . '_w' . $subNo . '_position'] = $newPosition;
		}

		if (count($subColumns) && class_exists('MatchesDataService')) {
			$subFiltered = MatchesDataService::filterSpielUpdateColumns($this->_db, $subColumns);
			if (count($subFiltered)) {
				$this->_db->queryUpdate($subFiltered, 'spiel', 'id = %d', $matchId);
			}
		}

		// update tactics
		$prevOffensive = (string) $matchinfo['match_'. $teamPrefix .'_offensive'];
		$prevLongpasses = (string) ($matchinfo['match_'. $teamPrefix .'_longpasses'] ?: '0');
		$prevCounterattacks = (string) ($matchinfo['match_'. $teamPrefix .'_counterattacks'] ?: '0');
		$prevTacticDef = trim((string) ($matchinfo['match_' . $teamPrefix . '_tactic_def'] ?? ''));
		$prevTacticMid = trim((string) ($matchinfo['match_' . $teamPrefix . '_tactic_mid'] ?? ''));
		$prevTacticAtt = trim((string) ($matchinfo['match_' . $teamPrefix . '_tactic_att'] ?? ''));
		$prevPressDef = (int) ($matchinfo['match_' . $teamPrefix . '_press_def'] ?? 1);
		$prevPressMid = (int) ($matchinfo['match_' . $teamPrefix . '_press_mid'] ?? 1);
		$prevPressAtt = (int) ($matchinfo['match_' . $teamPrefix . '_press_att'] ?? 1);
		$prevTempo = (string) ($matchinfo['match_' . $teamPrefix . '_tempo'] ?? 'normal');
		$prevBuildUpRisk = (string) ($matchinfo['match_' . $teamPrefix . '_buildup_risk'] ?? 'balanced');
		$prevDefensiveWidth = (string) ($matchinfo['match_' . $teamPrefix . '_defensive_width'] ?? 'normal');
		$prevAttackingWidth = (string) ($matchinfo['match_' . $teamPrefix . '_attacking_width'] ?? 'normal');
		$prevAttackFocus = (string) ($matchinfo['match_' . $teamPrefix . '_attack_focus'] ?? 'balanced');

		$newTacticDef = trim((string) ($parameters['tactic_def'] ?? $prevTacticDef));
		$newTacticMid = trim((string) ($parameters['tactic_mid'] ?? $prevTacticMid));
		$newTacticAtt = trim((string) ($parameters['tactic_att'] ?? $prevTacticAtt));
		$newPressDef = (int) ($parameters['press_def'] ?? $prevPressDef);
		$newPressMid = (int) ($parameters['press_mid'] ?? $prevPressMid);
		$newPressAtt = (int) ($parameters['press_att'] ?? $prevPressAtt);
		$newTempo = (string) ($parameters['tempo'] ?? $prevTempo);
		$newBuildUpRisk = (string) ($parameters['buildup_risk'] ?? $prevBuildUpRisk);
		$newDefensiveWidth = (string) ($parameters['defensive_width'] ?? $prevDefensiveWidth);
		$newAttackingWidth = (string) ($parameters['attacking_width'] ?? $prevAttackingWidth);
		$newAttackFocus = (string) ($parameters['attack_focus'] ?? $prevAttackFocus);

		$tacticalSettingsChanged = ((string) $prevOffensive !== (string) $parameters['offensive'])
				|| $prevLongpasses !== (string) $parameters['longpasses']
				|| $prevCounterattacks !== (string) $parameters['counterattacks']
				|| ($prevTacticDef !== '' && $prevTacticDef !== $newTacticDef)
				|| ($prevTacticMid !== '' && $prevTacticMid !== $newTacticMid)
				|| ($prevTacticAtt !== '' && $prevTacticAtt !== $newTacticAtt)
				|| $prevPressDef !== $newPressDef
				|| $prevPressMid !== $newPressMid
				|| $prevPressAtt !== $newPressAtt
				|| $prevTempo !== $newTempo
				|| $prevBuildUpRisk !== $newBuildUpRisk
				|| $prevDefensiveWidth !== $newDefensiveWidth
				|| $prevAttackingWidth !== $newAttackingWidth
				|| $prevAttackFocus !== $newAttackFocus
				|| ($prevTacticDef === '' && $newTacticDef !== '');

		$tacticsChanged = $tacticalSettingsChanged || $formationChanged || count($positionChanges) > 0 || $modernChanged;

		if ($tacticsChanged) {

			$alreadyChanged = $matchinfo['match_'. $teamPrefix .'_offensive_changed'];
			if ($alreadyChanged >= getConfig('sim_allow_offensivechanges')) {
				throw new BusinessRuleException(getMessage('match_details_changes_too_often',
						getConfig('sim_allow_offensivechanges')));
			}

			$newOff = max(1, min(100, (int) $parameters['offensive']));
			if ($tacticalSettingsChanged) {
				$columns[$teamPrefixDb .'_offensive'] = $newOff;
				$columns[$teamPrefixDb .'_longpasses'] = $parameters['longpasses'];
				$columns[$teamPrefixDb .'_counterattacks'] = $parameters['counterattacks'];
				$columns[$teamPrefixDb .'_tactic_def'] = $newTacticDef;
				$columns[$teamPrefixDb .'_tactic_mid'] = $newTacticMid;
				$columns[$teamPrefixDb .'_tactic_att'] = $newTacticAtt;
				$columns[$teamPrefixDb .'_press_def'] = $newPressDef;
				$columns[$teamPrefixDb .'_press_mid'] = $newPressMid;
				$columns[$teamPrefixDb .'_press_att'] = $newPressAtt;
				$columns[$teamPrefixDb .'_tempo'] = $newTempo;
				$columns[$teamPrefixDb .'_buildup_risk'] = $newBuildUpRisk;
				$columns[$teamPrefixDb .'_defensive_width'] = $newDefensiveWidth;
				$columns[$teamPrefixDb .'_attacking_width'] = $newAttackingWidth;
				$columns[$teamPrefixDb .'_attack_focus'] = $newAttackFocus;
			}
			$columns[$teamPrefixDb .'_offensive_changed'] = $alreadyChanged + 1;
			$parameters['offensive'] = (string) $newOff;
		}

        if($modernEncoded!==null) {
            $columns[$teamPrefixDb.'_tactics_v2']=$modernEncoded;
            $parameters['tactics_v2']=$modernEncoded;
        }
        $tacticsReportPending = false;
		if ($tacticsChanged) {
			$tacticsReportPending = true;
		}

		// free kick taker
		$prevFreekickPlayer = $matchinfo['match_'. $teamPrefix .'_freekickplayer'];
		if ($parameters['freekickplayer'] && $parameters['freekickplayer'] != $prevFreekickPlayer) {
			$columns[$teamPrefixDb .'_freekickplayer'] = $parameters['freekickplayer'];
		}
		foreach (array('corner_left_player','corner_right_player','freekick_left_player','freekick_right_player','penalty_player') as $slotKey) {
			$prev = $matchinfo['match_' . $teamPrefix . '_' . $slotKey];
			if (isset($parameters[$slotKey]) && $parameters[$slotKey] && $parameters[$slotKey] != $prev) {
				$columns[$teamPrefixDb . '_' . $slotKey] = (int) $parameters[$slotKey];
			}
		}

		// execute update
		$spielSaved = false;
		if (count($columns)) {
			$fromTable = 'spiel';
			$whereCondition = 'id = %d';
			if (class_exists('MatchesDataService')) {
				$columns = MatchesDataService::filterSpielUpdateColumns($this->_db, $columns);
			}
			if (count($columns)) {
				$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $matchId);
				$spielSaved = true;
			}

			$formationTacticCols = array();
			$spielToFormation = array(
				'formation_preset' => 'formation_preset',
				'setup' => 'setup',
				'tactic_def' => 'tactic_def',
				'tactic_mid' => 'tactic_mid',
				'tactic_att' => 'tactic_att',
				'press_def' => 'press_def',
				'press_mid' => 'press_mid',
				'press_att' => 'press_att',
				'offensive' => 'offensive',
				'longpasses' => 'longpasses',
				'counterattacks' => 'counterattacks',
				'tempo' => 'tempo',
				'buildup_risk' => 'buildup_risk',
				'defensive_width' => 'defensive_width',
				'attacking_width' => 'attacking_width',
				'attack_focus' => 'attack_focus',
			);
			foreach ($spielToFormation as $spielKey => $formKey) {
				$dbKey = $teamPrefixDb . '_' . $spielKey;
				if (isset($columns[$dbKey])) {
					$formationTacticCols[$formKey] = $columns[$dbKey];
				}
			}
			if (count($formationTacticCols)) {
				if (class_exists('FormationDataService')) {
					foreach (array_keys($formationTacticCols) as $formationKey) {
						if (!FormationDataService::hasFormationColumn($this->_db, $formationKey)) {
							unset($formationTacticCols[$formationKey]);
						}
					}
				}
				if (count($formationTacticCols)) {
				$this->_db->queryUpdate($formationTacticCols, 'aufstellung', 'match_id = %d AND verein_id = %d', array($matchId, $teamId));
				}
			}

			if (class_exists('ManagerActivityService') && isset($user) && $user->id) {
				$hasSub = false;
				for ($sn = 1; $sn <= 5; $sn++) {
					if (!empty($parameters['sub' . $sn . '_in']) || !empty($parameters['sub' . $sn . '_out'])) {
						$hasSub = true;
						break;
					}
				}
				ManagerActivityService::record($this->_websoccer, $this->_db, (int) $user->id, 'live_change', array(
					'match_id' => (int) $matchId,
					'minute' => (int) ($matchinfo['match_minutes'] ?? 0),
					'substitution' => $hasSub ? 1 : 0,
				));
			}
		}

		if ($tacticsReportPending && $spielSaved) {
			$this->_ensureLiveChangeLogSchema();
			$prevOffensive = (int) ($matchinfo['match_' . $teamPrefix . '_offensive'] ?? 50);
			$newOff = (int) ($parameters['offensive'] ?? $prevOffensive);
			$prevLongpasses = (string) ($matchinfo['match_' . $teamPrefix . '_longpasses'] ?: '0');
			$prevCounterattacks = (string) ($matchinfo['match_' . $teamPrefix . '_counterattacks'] ?: '0');
			$this->_logLiveChange(
				$matchId,
				(int) $matchinfo['match_minutes'],
				($teamPrefix === 'home'),
				(int) $user->id,
				$prevOffensive,
				$newOff,
				($prevLongpasses === '1'),
				((string) ($parameters['longpasses'] ?? '0') === '1'),
				($prevCounterattacks === '1'),
				((string) ($parameters['counterattacks'] ?? '0') === '1')
			);
			// One recorded decision, one controlled V2 output. Only columns that
			// survived schema filtering and were saved count as actual changes.
			$before = array('formation_preset' => $previousFormationPreset);
			$after = $before;
			foreach (array('offensive','longpasses','counterattacks','tactic_def','tactic_mid','tactic_att',
					'press_def','press_mid','press_att','tempo','buildup_risk','defensive_width','attacking_width','attack_focus') as $field) {
				$before[$field] = $matchinfo['match_' . $teamPrefix . '_' . $field] ?? null;
				$after[$field] = $columns[$teamPrefixDb . '_' . $field] ?? $before[$field];
			}
			$after['formation_preset'] = $columns[$teamPrefixDb . '_formation_preset'] ?? $before['formation_preset'];
			$decision = TickerV2ManagerDecisionService::change($before, $after, $positionChanges);
			$decisionRecord = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, false);
			$decisionRecord = $this->_getLivePresentationMatch($decisionRecord);
			TickerV2ManagerDecisionService::publish($this->_db, $decisionRecord,
				(int) $matchinfo['match_' . $teamPrefix . '_id'], $decision);
			if ($tacticalSettingsChanged) {
				$this->_addLiveTacticalImpactHint($matchinfo, $teamPrefix, $prevOffensive, $parameters);
			}
		} elseif ($tacticsReportPending && !$spielSaved) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
					getMessage('saved_message_title'),
					getMessage('formation_err_nonextmatch')));
		}

		if (class_exists('SimulationStateHelper')) {
			for ($subNo = 1; $subNo <= 5; $subNo++) {
				$benchIn = (int) ($parameters['sub' . $subNo . '_in'] ?? 0);
				if ($benchIn > 0) {
					try {
						SimulationStateHelper::ensureBenchPlayerForLiveSubstitution(
							$this->_websoccer,
							$this->_db,
							$matchId,
							$teamId,
							$benchIn
						);
					} catch (Throwable $e) {
						$logDir = defined('BASE_FOLDER') ? (BASE_FOLDER . '/generated') : (dirname(__FILE__) . '/../generated');
						@file_put_contents(
							$logDir . '/live_page_errors.log',
							date('Y-m-d H:i:s') . ' [save-live-formation-bench] match=' . (int) $matchId
								. ' ' . get_class($e) . ': ' . $e->getMessage()
								. ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n",
							FILE_APPEND | LOCK_EX
						);
					}
				}
			}
		}

		$this->_updatePlayerPosition($parameters, $matchId, $teamId);
		try {
			$this->_syncFormationSlotsFromLiveChanges($parameters, $matchId, $teamId);
			$this->_syncFormationSubsFromLiveChanges($parameters, $matchId, $teamId);
			$this->_traceLiveIntervention($matchId, (int) $matchinfo['match_minutes'], 'live_change_applied', 'triggered',
				'Der Live-Eingriff wurde exklusiv in Spiel- und Aufstellungszustand gespeichert.', array(
					'team_id' => (int) $teamId,
					'user_id' => (int) $user->id,
					'formation_before' => (string) $previousFormationPreset,
					'formation_after' => (string) $newFormationPreset,
					'formation_changed' => $formationChanged ? 1 : 0,
					'position_changes' => count($positionChanges),
					'spiel_saved' => $spielSaved ? 1 : 0,
				));
		} catch (Throwable $e) {
			$this->_traceLiveIntervention($matchId, (int) $matchinfo['match_minutes'], 'formation_sync_failed', 'error',
				'Aufstellungssynchronisierung nach Live-Eingriff fehlgeschlagen.', array(
					'team_id' => $teamId,
					'user_id' => (int) $user->id,
					'exception' => get_class($e),
					'message' => $e->getMessage(),
				));
			if (class_exists('ErrorHandlingService')) {
				ErrorHandlingService::capture($this->_db, $e, array(
					'component' => 'action',
					'operation' => 'save-live-formation-sync',
					'match_id' => (int) $matchId,
					'team_id' => (int) $teamId,
				));
			}
		}

		// create success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('saved_message_title'),''));

		return $this->_redirectAfterLiveSave((int) $matchId, (int) $requestedTeamId, $ntReq);
	}

	/**
	 * POST-Redirect-GET: verhindert erneutes Absenden und WSOD durch POST+Render in einem Request.
	 */
	/**
	 * Returns the state currently shown to the manager. The raw `spiel`
	 * record may already contain the final engine result while a live match is
	 * deliberately being presented minute by minute.
	 *
	 * @param array<string,mixed> $match
	 * @return array<string,mixed>
	 */
	private function _getLivePresentationMatch(array $match) {
		if (class_exists('LiveMatchPresentationService')) {
			return LiveMatchPresentationService::applyToMatchRecord($this->_db, $match);
		}
		return $match;
	}

	private function _redirectAfterLiveSave($matchId, $requestedTeamId, $ntReq) {
		$matchId = (int) $matchId;
		if (class_exists('PageDiagnosticsHelper')) {
			PageDiagnosticsHelper::stashFrontMessagesForRedirect($this->_websoccer);
		}
		$qs = 'id=' . $matchId;
		if ($requestedTeamId > 0) {
			$qs .= '&teamid=' . (int) $requestedTeamId;
		}
		if (strlen((string) $ntReq)) {
			$qs .= '&nationalteam=' . rawurlencode((string) $ntReq);
		}
		$qs .= '&saved=1';
		$url = $this->_websoccer->getInternalUrl('match-live-changes', $qs);
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		if (!headers_sent()) {
			header('Location: ' . $url, true, 303);
			exit;
		}
		$this->_websoccer->addContextParameter('id', $matchId);
		return 'match-live-changes';
	}

	private function _addLiveTacticalImpactHint($matchinfo, $teamPrefix, $prevOffensive, $parameters) {
		$homeGoals = (int) ($matchinfo['match_home_goals'] ?? $matchinfo['home_goals'] ?? 0);
		$guestGoals = (int) ($matchinfo['match_guest_goals'] ?? $matchinfo['guest_goals'] ?? 0);
		$isHome = ($teamPrefix === 'home');
		$myGoals = $isHome ? $homeGoals : $guestGoals;
		$oppGoals = $isHome ? $guestGoals : $homeGoals;

		$newOff = (int) ($parameters['offensive'] ?? $prevOffensive);
		$oldOff = (int) $prevOffensive;
		$longpasses = ((string) ($parameters['longpasses'] ?? '0') === '1');
		$counter = ((string) ($parameters['counterattacks'] ?? '0') === '1');

		$key = '';
		$type = MESSAGE_TYPE_INFO;
		if ($myGoals < $oppGoals) {
			if ($newOff > $oldOff || $longpasses) {
				$key = 'match_live_impact_positive_chasing';
				$type = MESSAGE_TYPE_SUCCESS;
			} else {
				$key = 'match_live_impact_risky_chasing';
				$type = MESSAGE_TYPE_WARNING;
			}
		} elseif ($myGoals > $oppGoals) {
			if ($counter || $newOff < $oldOff) {
				$key = 'match_live_impact_positive_leading';
				$type = MESSAGE_TYPE_SUCCESS;
			} else {
				$key = 'match_live_impact_risky_leading';
				$type = MESSAGE_TYPE_WARNING;
			}
		} else {
			if ($newOff > $oldOff) {
				$key = 'match_live_impact_neutral_more_risk';
			} elseif ($newOff < $oldOff || $counter) {
				$key = 'match_live_impact_neutral_more_control';
			} else {
				$key = 'match_live_impact_neutral_balanced';
			}
		}

		if ($key !== '' && hasMessage($key)) {
			$this->_websoccer->addFrontMessage(new FrontMessage($type, '', getMessage($key)));
		}
	}

	private function _ensureLiveChangeLogSchema() {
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
	}

	private function _logLiveChange($matchId, $minute, $activeHome, $managerUserId, $offBefore, $offAfter, $lpBefore, $lpAfter, $ctrBefore, $ctrAfter) {
		$this->_db->queryInsert(
			array(
				'match_id' => (int) $matchId,
				'minute' => (int) $minute,
				'active_home' => $activeHome ? '1' : '0',
				'manager_user_id' => (int) $managerUserId,
				'offensive_before' => (int) $offBefore,
				'offensive_after' => (int) $offAfter,
				'longpasses_before' => $lpBefore ? '1' : '0',
				'longpasses_after' => $lpAfter ? '1' : '0',
				'counter_before' => $ctrBefore ? '1' : '0',
				'counter_after' => $ctrAfter ? '1' : '0',
				'created_ts' => (int) $this->_websoccer->getNowAsTimestamp()
			),
			'match_live_change_log'
		);
	}

	private function getManagedTeamIds($userId) {
		$userId = (int) $userId;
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

	/**
	 * Hält aufstellung.spielerN / spielerN_position mit Live-Eingriff synchron (wie Aufstellungsseite).
	 */
	/**
	 * @return array<string,string>
	 */
	private static function _emptyLiveSubSlotColumns($teamPrefixDb, $subNo) {
		$subNo = (int) $subNo;
		$p = (string) $teamPrefixDb;
		return array(
			$p . '_w' . $subNo . '_raus' => '0',
			$p . '_w' . $subNo . '_rein' => '0',
			$p . '_w' . $subNo . '_minute' => '0',
			$p . '_w' . $subNo . '_condition' => 'none',
			$p . '_w' . $subNo . '_position' => '',
		);
	}

	private function _syncFormationSlotsFromLiveChanges($parameters, $matchId, $teamId) {
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		if ($matchId < 1 || $teamId < 1) {
			return;
		}
		$columns = array();
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$playerId = (int) ($parameters['player' . $playerNo] ?? 0);
			if ($playerId < 1) {
				// Ein leerer Slot ist nach einem Platzverweis korrekt. Alte IDs dürfen
				// nicht in aufstellung zurückbleiben und beim nächsten Eingriff wieder
				// als elfter Feldspieler auftauchen.
				$columns['spieler' . $playerNo] = '0';
				$columns['spieler' . $playerNo . '_position'] = '';
				continue;
			}
			$playerPos = trim((string) ($parameters['player' . $playerNo . '_pos'] ?? ''));
			if (class_exists('FormationDataService')) {
				$playerPos = FormationDataService::normalizeCoachSlotCode($playerPos);
			} elseif ($playerPos === 'LA') {
				$playerPos = 'LS';
			} elseif ($playerPos === 'RA') {
				$playerPos = 'RS';
			}
			$columns['spieler' . $playerNo] = (string) $playerId;
			if ($playerPos !== '') {
				$columns['spieler' . $playerNo . '_position'] = $playerPos;
			}
		}
if(isset($parameters['tactics_v2']) && FormationDataService::hasFormationColumn($this->_db,'tactics_v2'))$columns['tactics_v2']=$parameters['tactics_v2'];
		$presetId = trim((string) ($parameters['formation_preset'] ?? ''));
		if ($presetId !== '' && class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($presetId)) {
			$columns['formation_preset'] = TacticalSystemService::canonicalPresetId($presetId);
			$columns['setup'] = TacticalSystemService::setupForPreset($presetId);
		}
		if (!count($columns)) {
			return;
		}
		$existing = $this->_db->querySelect('id', 'aufstellung', 'match_id = %d AND verein_id = %d', array($matchId, $teamId), 1);
		$row = $existing ? $existing->fetch_array() : null;
		if ($existing) {
			$existing->free();
		}
		if ($row && isset($row['id'])) {
			$this->_db->queryUpdate($columns, 'aufstellung', 'id = %d', array((int) $row['id']));
		}
	}

	private function _validateSubmittedStartingEleven(array $parameters, $expectedFieldCount = 11) {
		$expectedFieldCount = max(1, min(11, (int) $expectedFieldCount));
		$used = array();
		$submitted = 0;
		for ($slot = 1; $slot <= 11; $slot++) {
			$pid = (int) ($parameters['player' . $slot] ?? 0);
			if ($pid < 1) {
				continue;
			}
			$submitted++;
			if (isset($used[$pid])) {
				throw new ApplicationValidationException(getMessage('formation_err_duplicateplayer'));
			}
			$used[$pid] = true;
		}
		if ($submitted > 0 && count($used) !== $expectedFieldCount) {
			throw new ApplicationValidationException(getMessage('formation_err_not_enough_players'));
		}
	}

	/**
	 * Repariert nur technisch inkonsistente Live-POSTs. Eine gültige, bewusst
	 * getauschte Elf bleibt unverändert.
	 */
	private function _repairSubmittedStartingEleven(array $parameters, $matchId, $teamId, $userId, $minute, &$expectedFieldCount = null) {
		$players = MatchesDataService::getMatchPlayerRecordsByField($this->_websoccer, $this->_db, (int) $matchId, (int) $teamId);
		$fieldById = array();
		$fieldOrder = array();
		foreach ((array) ($players['field'] ?? array()) as $player) {
			$pid = (int) ($player['id'] ?? 0);
			if ($pid > 0 && !isset($fieldById[$pid])) {
				$fieldById[$pid] = $player;
				$fieldOrder[] = $pid;
			}
		}
		$fieldCount = count($fieldOrder);
		if ($expectedFieldCount !== null) {
			$expectedFieldCount = $fieldCount;
		}
		if ($fieldCount < 7 || $fieldCount > 11) {
			$this->_traceLiveIntervention($matchId, $minute, 'invalid_live_field_count', 'error',
				'Der gespeicherte Live-Zustand enthält keine spielbare Anzahl von Feldspielern.', array(
					'team_id' => (int) $teamId,
					'user_id' => (int) $userId,
					'field_player_ids' => $fieldOrder,
					'field_count' => $fieldCount,
				));
			return $parameters;
		}

		$submittedBefore = array();
		$used = array();
		$repairSlots = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$pid = (int) ($parameters['player' . $slot] ?? 0);
			$submittedBefore[$slot] = $pid;
			if ($pid < 1 || !isset($fieldById[$pid]) || isset($used[$pid])) {
				$repairSlots[] = $slot;
				continue;
			}
			$used[$pid] = true;
		}
		if (!count($repairSlots)) {
			return $parameters;
		}

		$remaining = array_values(array_filter($fieldOrder, function ($pid) use ($used) {
			return !isset($used[$pid]);
		}));
		foreach ($repairSlots as $slot) {
			if (!count($remaining)) {
				// Nach einer roten Karte bleibt der letzte freie Taktikslot leer.
				$parameters['player' . $slot] = 0;
				$parameters['player' . $slot . '_pos'] = '';
				continue;
			}
			$pid = (int) array_shift($remaining);
			$parameters['player' . $slot] = $pid;
			// A repaired ID must never inherit the previous player's slot.  That
			// stale position was the source of phantom live position changes and
			// consumed a tactical intervention although the manager changed nothing.
			$parameters['player' . $slot . '_pos'] = (string) ($fieldById[$pid]['match_position_main'] ?? '');
		}
		$submittedAfter = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$submittedAfter[$slot] = (int) ($parameters['player' . $slot] ?? 0);
		}
		$this->_traceLiveIntervention($matchId, $minute, 'starting_eleven_reconciled', 'replaced',
			'Inkonsistente Live-Slots wurden mit den tatsächlich auf dem Feld stehenden Spielern abgeglichen.', array(
				'team_id' => (int) $teamId,
				'user_id' => (int) $userId,
				'repaired_slots' => $repairSlots,
				'submitted_before' => $submittedBefore,
				'submitted_after' => $submittedAfter,
				'field_player_ids' => $fieldOrder,
			));
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_INFO, '',
			'Nach einem bereits ausgeführten Wechsel wurde die Vorschau mit den aktuell auf dem Feld stehenden Spielern abgeglichen. Deine Formation und Taktik bleiben dabei unverändert.'));
		return $parameters;
	}

	private function _traceLiveIntervention($matchId, $minute, $decision, $status, $reason, array $payload) {
		if (class_exists('MatchSimulationTraceService') && method_exists('MatchSimulationTraceService', 'recordDiagnostic')) {
			MatchSimulationTraceService::recordDiagnostic(
				$this->_db,
				(int) $matchId,
				(int) $minute,
				'live_intervention',
				(string) $decision,
				(string) $status,
				(string) $reason,
				$payload
			);
		}
	}

	/**
	 * Geplante Wechsel auch in aufstellung.w* halten (Simulation liest spiel + aufstellung).
	 */
	private function _syncFormationSubsFromLiveChanges($parameters, $matchId, $teamId) {
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		if ($matchId < 1 || $teamId < 1) {
			return;
		}
		$columns = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$out = (int) ($parameters['sub' . $subNo . '_out'] ?? 0);
			$in = (int) ($parameters['sub' . $subNo . '_in'] ?? 0);
			$minute = (int) ($parameters['sub' . $subNo . '_minute'] ?? 0);
			if ($out < 1 || $in < 1 || $minute < 1) {
				$columns['w' . $subNo . '_raus'] = '0';
				$columns['w' . $subNo . '_rein'] = '0';
				$columns['w' . $subNo . '_minute'] = '0';
				$columns['w' . $subNo . '_condition'] = 'none';
				$columns['w' . $subNo . '_position'] = '';
				continue;
			}
			$columns['w' . $subNo . '_raus'] = (string) $out;
			$columns['w' . $subNo . '_rein'] = (string) $in;
			$columns['w' . $subNo . '_minute'] = (string) $minute;
			$columns['w' . $subNo . '_condition'] = (string) ($parameters['sub' . $subNo . '_condition'] ?? 'none');
			$columns['w' . $subNo . '_position'] = (string) ($parameters['sub' . $subNo . '_position'] ?? '');
		}
		if (!count($columns)) {
			return;
		}
		$existing = $this->_db->querySelect('id', 'aufstellung', 'match_id = %d AND verein_id = %d', array($matchId, $teamId), 1);
		$row = $existing ? $existing->fetch_array() : null;
		if ($existing) {
			$existing->free();
		}
		if ($row && isset($row['id'])) {
			$this->_db->queryUpdate($columns, 'aufstellung', 'id = %d', array((int) $row['id']));
		}
	}

	private function _updatePlayerPosition($parameters, $matchId, $teamId) {

		$players = MatchesDataService::getMatchPlayerRecordsByField($this->_websoccer, $this->_db, $matchId, $teamId);
		$playersOnField = $players['field'];

		// read submitted player positions
		$submittedPositions = array();
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$playerId = (int) ($parameters['player' . $playerNo] ?? 0);
			$playerPos = trim((string) ($parameters['player' . $playerNo . '_pos'] ?? ''));
			if (class_exists('FormationDataService')) {
				$playerPos = FormationDataService::normalizeCoachSlotCode($playerPos);
			} elseif ($playerPos === 'LA') {
				$playerPos = 'LS';
			} elseif ($playerPos === 'RA') {
				$playerPos = 'RS';
			}
			if ($playerId > 0 && $playerPos !== '') {
				$submittedPositions[$playerId] = $playerPos;
			}
		}

		$updateTable = 'spiel_berechnung';
		$whereCondition = 'id = %d';

		$setupMainMapping = SimulationHelper::getPositionsMapping();

		foreach ($playersOnField as $player) {
			if (isset($submittedPositions[$player['id']])) {

				$newPos = $submittedPositions[$player['id']];
				$oldPos = $player['match_position_main'];

				if ($newPos != $oldPos) {
					$position = $setupMainMapping[$newPos];

					// recompute strength
					$strength = $player['strength'];
					$isMainPosition = SimulationHelper::arePositionsEquivalent($player['position_main'], $newPos);
					$isSecondaryPosition = SimulationHelper::arePositionsEquivalent($player['position_second'], $newPos)
						|| SimulationHelper::arePositionsEquivalent($player['position_third'], $newPos);

					$positionReduction = SimulationHelper::getPositionStrengthReduction($newPos, $player['position_main'], $player['position_second'], $player['position_third']);
					if ($positionReduction > 0) $strength = round($strength * (1 - $positionReduction / 100));

					$this->_db->queryUpdate(array('position_main' => $newPos, 'position' => $position, 'w_staerke' => $strength),
							$updateTable, $whereCondition, $player['match_record_id']);
				}
			}
		}

	}

	private function _resolveCurrentFormationPreset(array $matchinfo, $teamPrefix, $matchId, $teamId) {
		$preset = trim((string) ($matchinfo['match_' . $teamPrefix . '_formation_preset'] ?? ''));
		$setup = trim((string) ($matchinfo['match_' . $teamPrefix . '_setup'] ?? ''));
		if (($preset === '' || !TacticalSystemService::isValidPreset($preset)) && $setup !== '') {
			$preset = TacticalSystemService::presetIdFromSetupString($setup);
		}
		if ($preset === '' || !TacticalSystemService::isValidPreset($preset)) {
			$result = $this->_db->querySelect(
				array('formation_preset' => 'formation_preset', 'setup' => 'setup'),
				'aufstellung',
				'match_id = %d AND verein_id = %d',
				array((int) $matchId, (int) $teamId),
				1
			);
			$row = $result ? $result->fetch_array() : null;
			if ($result) {
				$result->free();
			}
			$preset = trim((string) ($row['formation_preset'] ?? ''));
			if (($preset === '' || !TacticalSystemService::isValidPreset($preset)) && !empty($row['setup'])) {
				$preset = TacticalSystemService::presetIdFromSetupString((string) $row['setup']);
			}
		}
		return TacticalSystemService::isValidPreset($preset)
			? TacticalSystemService::canonicalPresetId($preset)
			: 'f442';
	}

	private function _collectPositionChanges(array $parameters, $matchId, $teamId) {
		$players = MatchesDataService::getMatchPlayerRecordsByField($this->_websoccer, $this->_db, $matchId, $teamId);
		$currentById = array();
		foreach (($players['field'] ?? array()) as $player) {
			$currentById[(int) $player['id']] = $player;
		}
		$changes = array();
		for ($slot = 1; $slot <= 11; $slot++) {
			$playerId = (int) ($parameters['player' . $slot] ?? 0);
			$newPosition = trim((string) ($parameters['player' . $slot . '_pos'] ?? ''));
			if ($playerId < 1 || $newPosition === '' || !isset($currentById[$playerId])) {
				continue;
			}
			if (class_exists('FormationDataService')) {
				$newPosition = FormationDataService::normalizeCoachSlotCode($newPosition);
			}
			$oldPosition = trim((string) ($currentById[$playerId]['match_position_main'] ?? ''));
			if ($oldPosition === $newPosition) {
				continue;
			}
			$changes[] = array(
				'player' => trim((string) ($currentById[$playerId]['display_name'] ?? $currentById[$playerId]['name'] ?? 'Spieler')),
				'old' => $oldPosition,
				'new' => $newPosition,
			);
		}
		return $changes;
	}




}

?>
