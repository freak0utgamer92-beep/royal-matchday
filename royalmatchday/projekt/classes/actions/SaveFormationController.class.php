<?php
require_once __DIR__ . "/../services/TrainingPhysicalService.class.php";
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
 * Saves the formation and its setup in a DB table.
 */
class SaveFormationController implements IActionController {
	// Keep autosave name short to avoid DB truncation (some installs have small varchar).
	const AUTOSAVE_SNAPSHOT_TEMPLATE = '__autosave_last_form';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY = '__autosave_last_formation';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX = '__autosave_last_form%';
	private $_i18n;
	private $_websoccer;
	private $_db;

	private $_addedPlayers;
	/** @var array<int,bool> Starter IDs on pitch before planned subs are applied. */
	private $_startersOnPitch;
	private $_isNationalTeam;
	private $_nationalTeamType;
	private $_isU19NationalTeam;
	private $_isReserveTeam;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
		$this->_addedPlayers = array();
		$this->_startersOnPitch = array();
		$ntReq = trim((string) $websoccer->getRequestParameter('nationalteam'));
		$pageId = (string) $websoccer->getRequestParameter('page');
		$isU19FormationPage = ($pageId === 'nationalformation-u19');
		$this->_isNationalTeam = (strlen($ntReq) > 0 || $isU19FormationPage) ? TRUE : FALSE;
		$this->_nationalTeamType = ($ntReq === 'u19' || $ntReq === '2' || $isU19FormationPage) ? 'u19' : 'first';
		$this->_isU19NationalTeam = ($this->_isNationalTeam && $this->_nationalTeamType === 'u19');
		$this->_isReserveTeam = ($websoccer->getRequestParameter('reserve') || $pageId === 'reserve-formation');
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {
		FormationDataService::ensureBenchSchema($this->_db);
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			$benchKey = 'bench' . $benchNo;
			if (!isset($parameters[$benchKey])) {
				$parameters[$benchKey] = $this->_websoccer->getRequestParameter($benchKey);
			}
		}
		if (($this->_isReserveTeam || $this->_isU19NationalTeam) && !array_key_exists('trainer_control', $parameters)) {
			$parameters['trainer_control'] = $this->_websoccer->getRequestParameter('trainer_control');
		}

		$user = $this->_websoccer->getUser();
		$userClubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$reserveClubId = 0;

		$allowedTeamIds = array();
		$formationMailClubIds = array();
		if (!$this->_isNationalTeam) {
			if ($userClubId > 0) {
				$allowedTeamIds[] = $userClubId;
				if (class_exists('ReserveTeamsDataService')) {
					try {
						$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $userClubId);
						if (isset($links['professional_club_id']) && (int) $links['professional_club_id'] > 0) {
							$allowedTeamIds[] = (int) $links['professional_club_id'];
						}
						if (isset($links['reserve_club_id']) && (int) $links['reserve_club_id'] > 0) {
							$allowedTeamIds[] = (int) $links['reserve_club_id'];
						}
					} catch (Exception $e) {
						// ignore
					}
				}
			}
			$allowedTeamIds = array_values(array_unique(array_filter($allowedTeamIds, function ($v) {
				return ((int) $v) > 0;
			})));
			$formationMailClubIds = $allowedTeamIds;
		}

		if ($this->_isNationalTeam) {
			$teamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $this->_nationalTeamType);
		} elseif ($this->_isReserveTeam) {
			if (!$userClubId) {
				throw new Exception(getMessage('feature_requires_team'));
			}
			$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $userClubId);
			$reserveClubId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
			$teamId = $reserveClubId;
		} else {
			$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		}
		if (!$teamId && $this->_isReserveTeam) {
			throw new Exception(getMessage('reserve_not_available'));
		}
		$tcSrc = array_key_exists('trainer_control', $parameters) ? $parameters['trainer_control'] : $this->_websoccer->getRequestParameter('trainer_control');
		$trainerControl = ((int) $tcSrc === 1 || (string) $tcSrc === 'true' || $tcSrc === true) ? 1 : 0;

		// Neben einer spielbezogenen Aufstellung kann ein Manager seinen Plan auch
		// ohne anstehendes Spiel als normale Vorlage oder Live-Eingriff-Slot sichern.
		// Diese Datensätze erhalten bewusst keine Match-ID.
		$matchId = (int) ($parameters['id'] ?? 0);
		$templateName = trim((string) ($parameters['templatename'] ?? $this->_websoccer->getRequestParameter('templatename') ?? ''));
		$liveSlot = (int) ($parameters['live_intervention_slot'] ?? $this->_websoccer->getRequestParameter('live_intervention_slot') ?? 0);
		$standaloneSave = ($matchId < 1 && ($templateName !== '' || ($liveSlot >= 1 && $liveSlot <= 3)));
		if ($matchId < 1 && !$standaloneSave) {
			throw new ApplicationValidationException('Bitte wähle ein Spiel oder speichere die Aufstellung als Vorlage bzw. Live-Eingriff-Slot.');
		}
		if ($standaloneSave) {
			$matchinfo = array('match_id' => 0, 'match_type' => 'friendly');
		}
		if (!$standaloneSave) {
		$mRes = $this->_db->querySelect(
			'id, spieltyp, home_verein, gast_verein, berechnet, minutes',
			'spiel',
			'id = %d',
			$matchId,
			1
		);
		$mRow = $mRes->fetch_array();
		$mRes->free();
		if (!$mRow) {
			throw new ApplicationValidationException('Die Aufstellung konnte nicht gespeichert werden: Das ausgewählte Spiel #' . $matchId . ' existiert nicht mehr.');
		}
		if ((string) ($mRow['berechnet'] ?? '0') === '1' || (int) ($mRow['minutes'] ?? 0) > 0) {
			throw new BusinessRuleException(getMessage('formation_err_nonextmatch'));
		}
		$homeId = (int) ($mRow['home_verein'] ?? 0);
		$guestId = (int) ($mRow['gast_verein'] ?? 0);
		if (!$this->_isNationalTeam && count($allowedTeamIds)) {
			$belongs = in_array($homeId, $allowedTeamIds, true) || in_array($guestId, $allowedTeamIds, true);
			if (!$belongs) {
				throw new ApplicationValidationException('Die Aufstellung konnte nicht gespeichert werden: Spiel #' . $matchId . ' gehört zu keinem aktuell verwalteten Team.');
			}
			// Align the squad we validate against (pro vs reserve) with the selected match.
			if ($this->_isReserveTeam && $reserveClubId > 0) {
				// Reserve page must always keep reserve team context if this team is part of the match.
				if ($homeId === $reserveClubId || $guestId === $reserveClubId) {
					$teamId = $reserveClubId;
				}
			} else {
				if (in_array($homeId, $allowedTeamIds, true)) {
					$teamId = $homeId;
				} elseif (in_array($guestId, $allowedTeamIds, true)) {
					$teamId = $guestId;
				}
			}
		}
		$dbType = (string) ($mRow['spieltyp'] ?? '');
		$matchType = ($dbType === 'Pokalspiel') ? 'cup' : (($dbType === 'Ligaspiel') ? 'league' : 'friendly');
		$matchinfo = array('match_id' => $matchId, 'match_type' => $matchType);
		}

		// get team players and check whether provided IDs are valid players (in team and not blocked)
		$players = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $teamId, $this->_isNationalTeam, $matchinfo['match_type'] == 'cup', $matchinfo['match_type'] != 'friendly');
		$playerGroups = [&$players];
		TrainingPhysicalService::annotate($this->_db, $playerGroups, false, TrainingPhysicalService::matchTime($this->_db, false, $matchId));
		if (($this->_isReserveTeam || $this->_isU19NationalTeam) && $trainerControl && class_exists('StaffsDataService')) {
			$trainer = NULL;
			if ($this->_isU19NationalTeam && $userClubId > 0) {
				$trainer = StaffsDataService::getActiveStaffForCoTrainerBonus($this->_websoccer, $this->_db, $userClubId);
			}
			if (!$trainer) {
				$trainer = StaffsDataService::getActiveReserveTrainer($this->_websoccer, $this->_db, $teamId);
			}
			// Fallback for installations where staff is stored on professional team id.
			if (!$trainer && isset($userClubId) && (int) $userClubId > 0 && (int) $userClubId !== (int) $teamId) {
				$trainer = StaffsDataService::getActiveReserveTrainer($this->_websoccer, $this->_db, (int) $userClubId);
			}
			if (!$trainer && $this->_isU19NationalTeam && $userClubId > 0) {
				$trainer = StaffsDataService::getActiveStaffForCoTrainerBonus($this->_websoccer, $this->_db, $userClubId);
			}
			if (!$trainer && $this->_isU19NationalTeam) {
				// Keep U19 trainer-control always functional, even without stored co-trainer.
				$trainer = array('id' => 0, 'position' => 'co_trainer', 'strength' => 60, 'tactics' => 60, 'experience' => 60);
			}
			if ($trainer) {
				$this->applyAutoCoachFormation($parameters, $teamId, $trainer, $players, ($matchinfo['match_type'] == 'cup'));
			} else {
				$trainerControl = 0;
			}
		}
		if ($trainerControl) {
			for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
				$pid = isset($parameters['player' . $playerNo]) ? (int) $parameters['player' . $playerNo] : 0;
				if ($pid < 1) {
					throw new Exception(getMessage('formation_err_not_enough_players'));
				}
			}
		}
		FormationWorkspaceValidationService::validate($parameters);
        $this->sanitizeFormationPlayerIds($parameters);
		$starterIds = array();
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$pid = (int) ($parameters['player' . $playerNo] ?? 0);
			if ($pid > 0) {
				$starterIds[$pid] = true;
			}
		}
		if (count($starterIds) !== 11) {
			throw new ApplicationValidationException(getMessage('formation_err_not_enough_players'));
		}
		$this->validatePlayer($parameters['player1'], $players);
		$this->validatePlayer($parameters['player2'], $players);
		$this->validatePlayer($parameters['player3'], $players);
		$this->validatePlayer($parameters['player4'], $players);
		$this->validatePlayer($parameters['player5'], $players);
		$this->validatePlayer($parameters['player6'], $players);
		$this->validatePlayer($parameters['player7'], $players);
		$this->validatePlayer($parameters['player8'], $players);
		$this->validatePlayer($parameters['player9'], $players);
		$this->validatePlayer($parameters['player10'], $players);
		$this->validatePlayer($parameters['player11'], $players);

		$this->validatePlayer($parameters['bench1'], $players, TRUE);
		$this->validatePlayer($parameters['bench2'], $players, TRUE);
		$this->validatePlayer($parameters['bench3'], $players, TRUE);
		$this->validatePlayer($parameters['bench4'], $players, TRUE);
		$this->validatePlayer($parameters['bench5'], $players, TRUE);
		$this->validatePlayer($parameters['bench6'], $players, TRUE);
		$this->validatePlayer($parameters['bench7'], $players, TRUE);
		$this->validatePlayer($parameters['bench8'], $players, TRUE);
		$this->validatePlayer($parameters['bench9'], $players, TRUE);

		// validate substitutions (minute order; supports chain subs after earlier bench entries)
		$plannedSubs = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$playerIn = $parameters['sub' . $subNo .'_in'];
			$playerOut = $parameters['sub' . $subNo .'_out'];
			$playerMinute = $parameters['sub' . $subNo .'_minute'];
			if ($playerIn != null && $playerIn > 0 && $playerOut != null && $playerOut > 0 && $playerMinute != null && $playerMinute > 0) {
				if ((int) $playerIn === (int) $playerOut) {
					throw new Exception(getMessage('formation_err_duplicateplayer'));
				}
				$plannedSubs[] = array(
					'subNo' => $subNo,
					'playerIn' => (int) $playerIn,
					'playerOut' => (int) $playerOut,
					'minute' => (int) $playerMinute,
				);
			}
		}
		$validSubstitutions = $this->validateSubstitutionsChain($plannedSubs, $players);

		// Nicht neu sortieren: spieler1..11 bleiben wie im UI (Slot = Feldposition).
		// reorderFormationPlayersToPresetSlots vertauschte z. B. LM/ZM zwischen Slots und Live-Eingriff.

		// save formation
		$this->saveFormation($teamId, $matchinfo['match_id'], $parameters, $validSubstitutions);
        $this->_websoccer->addContextParameter('formation_workspace_saved', true);

		// Keep the forum dashboard current as soon as a manager submits the lineup.
		if (class_exists('ForumLineupOpenService')) { ForumLineupOpenService::sync($this->_db); }

		if (!$this->_isNationalTeam && class_exists('SquadPlannerContractNoticeService')) {
			SquadPlannerContractNoticeService::notifyExpiringContractsAfterFormationSave(
				$this->_db,
				(int) $user->id,
				$formationMailClubIds
			);
		}

		// create success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('saved_message_title'),''));

		if (class_exists('ManagerActivityService') && isset($user) && $user->id) {
			$hasEleven = false;
			for ($pi = 1; $pi <= 11; $pi++) {
				$key = 'player' . $pi;
				if (!empty($parameters[$key]) && (int) $parameters[$key] > 0) {
					$hasEleven = true;
					break;
				}
			}
			ManagerActivityService::record($this->_websoccer, $this->_db, (int) $user->id, 'formation', array(
				'team_id' => (int) $teamId,
				'match_id' => isset($matchinfo['match_id']) ? (int) $matchinfo['match_id'] : 0,
				'has_eleven' => $hasEleven ? 1 : 0,
			));
		}

		return null;
	}

	/**
	 * Prüft doppelte Spieler-IDs; geplante Einwechslungen behalten ihren Bankplatz.
	 *
	 * @param array<string,mixed> $parameters
	 */
	private function sanitizeFormationPlayerIds(array &$parameters) {
		$seenStarter = array();
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$key = 'player' . $playerNo;
			$pid = isset($parameters[$key]) ? (int) $parameters[$key] : 0;
			if ($pid < 1) {
				continue;
			}
			if (isset($seenStarter[$pid])) {
				throw new ApplicationValidationException(getMessage('formation_err_duplicateplayer'));
			} else {
				$seenStarter[$pid] = true;
			}
		}
	}

	private function validatePlayer($playerId, $players, $bench = FALSE) {
		if ($playerId == null || $playerId == 0) {
			return;
		}

		if (!isset($players[$playerId])) {
			throw new Exception(getMessage('formation_err_invalidplayer'));
		}

		if (isset($players[$playerId]['training_leave_until'])) {
			throw new ApplicationValidationException('Regenerationsfreistellung bis ' . $players[$playerId]['training_leave_until']);
		}
		$position = $players[$playerId]['position'];

		if (isset($this->_addedPlayers[$position][$playerId])) {
			throw new Exception(getMessage('formation_err_duplicateplayer'));
		}

		if ($players[$playerId]['matches_injured'] > 0 || $players[$playerId]['matches_blocked'] > 0) {
			throw new Exception(getMessage('formation_err_blockedplayer'));
		}

		$this->_addedPlayers[$position][$playerId] = TRUE;
		if (!$bench) {
			$this->_startersOnPitch[(int) $playerId] = TRUE;
		}
	}

	/**
	 * @param array<int,array{subNo:int,playerIn:int,playerOut:int,minute:int}> $plannedSubs
	 * @param array<int,array<string,mixed>> $players
	 * @return array<int,int> Valid sub slot numbers
	 */
	private function validateSubstitutionsChain(array $plannedSubs, array $players) {
		if (!count($plannedSubs)) {
			return array();
		}

		usort($plannedSubs, function ($a, $b) {
			$minuteCmp = (int) $a['minute'] - (int) $b['minute'];
			if ($minuteCmp !== 0) {
				return $minuteCmp;
			}
			return (int) $a['subNo'] - (int) $b['subNo'];
		});

		$onPitch = $this->_startersOnPitch;
		$validSubstitutions = array();

		foreach ($plannedSubs as $sub) {
			$playerIn = (int) $sub['playerIn'];
			$playerOut = (int) $sub['playerOut'];
			$minute = (int) $sub['minute'];
			$subNo = (int) $sub['subNo'];

			if (!isset($players[$playerIn]) || !isset($players[$playerOut])) {
				throw new Exception(getMessage('formation_err_invalidplayer'));
			}
			if ((int) ($players[$playerIn]['matches_injured'] ?? 0) > 0 || (int) ($players[$playerIn]['matches_blocked'] ?? 0) > 0) {
				throw new Exception(getMessage('formation_err_blockedplayer'));
			}
			if ($minute < 2 || $minute > 90) {
				throw new Exception(getMessage('formation_err_invalidsubstitutionminute'));
			}
			if (isset($onPitch[$playerIn])) {
				throw new ApplicationValidationException(getMessage('formation_err_substitution_in_already_on_pitch', array(
					$this->formatPlayerName($players[$playerIn]),
					$minute,
				)));
			}
			if (!isset($onPitch[$playerOut])) {
				throw new Exception(getMessage('formation_err_substitution_out_not_on_pitch', array(
					$this->formatPlayerName($players[$playerOut]),
					$minute,
				)));
			}

			unset($onPitch[$playerOut]);
			$onPitch[$playerIn] = TRUE;

			$inPos = $players[$playerIn]['position'];
			if (!isset($this->_addedPlayers[$inPos][$playerIn])) {
				$this->_addedPlayers[$inPos][$playerIn] = TRUE;
			}

			$validSubstitutions[] = $subNo;
		}

		return $validSubstitutions;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private function formatPlayerName(array $player) {
		if (!empty($player['pseudonym'])) {
			return trim((string) $player['pseudonym']);
		}
		$first = isset($player['firstname']) ? trim((string) $player['firstname']) : '';
		$last = isset($player['lastname']) ? trim((string) $player['lastname']) : '';
		return trim($first . ' ' . $last);
	}

	private function saveFormation($teamId, $matchId, $parameters, $validSubstitutions) {
        require_once __DIR__.'/../services/TacticsV2Transaction.class.php';
        return TacticsV2Transaction::run($this->_db,'spiel',(int)$matchId,
            fn()=>$this->saveFormationData($teamId,$matchId,$parameters,$validSubstitutions),true);
    }

    private function saveFormationData($teamId, $matchId, $parameters, $validSubstitutions) {
		$nominated = [];
		foreach ($parameters as $key => $value) {
			if (preg_match('/^(?:(?:player|bench)\d+|sub[1-5]_in)\z/', (string) $key) && (int) $value > 0) $nominated[] = (int) $value;
		}
		if ($nominated && TrainingPhysicalService::leave($this->_db, false, TrainingPhysicalService::matchTime($this->_db, false, (int) $matchId), $nominated)) {
			throw new ApplicationValidationException('Mindestens ein nominierter Spieler ist für dieses Spiel zur Regeneration freigestellt.');
		}
		$fromTable = 'aufstellung';
        $tacticsInput=$parameters['tactics_v2']??$this->_websoccer->getRequestParameter('tactics_v2');
        if($tacticsInput!==null && $tacticsInput!=='') {
            $document=TacticsV2Catalog::normalize($tacticsInput);
            if(!FormationDataService::hasFormationColumn($this->_db,'tactics_v2'))throw new ApplicationValidationException('Bitte zuerst die Migration Taktikzentrale 2.0 ausführen.');
            foreach($document['slots'] as $slot=>$assignment) {
                if($assignment['player_id']!==(int)($parameters['player'.$slot]??0) || $assignment['position']!==strtr(explode('.',(string)($parameters['player'.$slot.'_pos']??''))[0],array('LA'=>'LS','RA'=>'RS')))throw new ApplicationValidationException('Spieleranweisungen und Aufstellung stimmen nicht überein.');
            }
            $columns['tactics_v2']=TacticsV2Catalog::encode($document);
        }

		$preset = isset($parameters['formation_preset']) ? trim((string) $parameters['formation_preset']) : '';
		if ($preset === 'f4141') {
			$preset = 'f41311';
		}
		if (TacticalSystemService::isValidPreset($preset)) {
			$columns['formation_preset'] = $preset;
			$columns['setup'] = TacticalSystemService::setupForPreset($preset);
		} else {
			$columns['formation_preset'] = '';
			$columns['setup'] = $parameters['setup'];
		}

		$tDef = TacticalSystemService::normalizeDefTactic(isset($parameters['tactic_def']) ? $parameters['tactic_def'] : 'deep_line');
		$tMid = TacticalSystemService::normalizeMidTactic(isset($parameters['tactic_mid']) ? $parameters['tactic_mid'] : 'short_passing');
		$tAtt = TacticalSystemService::normalizeAttTactic(isset($parameters['tactic_att']) ? $parameters['tactic_att'] : 'wings');
		$columns['tactic_def'] = $tDef;
		$columns['tactic_mid'] = $tMid;
		$columns['tactic_att'] = $tAtt;
		$columns['press_def'] = TacticalSystemService::normalizePressing(isset($parameters['press_def']) ? $parameters['press_def'] : 1);
		$columns['press_mid'] = TacticalSystemService::normalizePressing(isset($parameters['press_mid']) ? $parameters['press_mid'] : 1);
		$columns['press_att'] = TacticalSystemService::normalizePressing(isset($parameters['press_att']) ? $parameters['press_att'] : 1);
		$columns['tempo'] = MatchBehaviorService::normalizeTempo(isset($parameters['tempo']) ? $parameters['tempo'] : 'normal');
		$columns['buildup_risk'] = MatchBehaviorService::normalizeBuildUpRisk(isset($parameters['buildup_risk']) ? $parameters['buildup_risk'] : 'balanced');
		$columns['defensive_width'] = MatchBehaviorService::normalizeWidth(isset($parameters['defensive_width']) ? $parameters['defensive_width'] : 'normal');
		$columns['attacking_width'] = MatchBehaviorService::normalizeWidth(isset($parameters['attacking_width']) ? $parameters['attacking_width'] : 'normal');
		$columns['attack_focus'] = MatchBehaviorService::normalizeAttackFocus(isset($parameters['attack_focus']) ? $parameters['attack_focus'] : 'balanced');
		$columns['management_lead'] = MatchBehaviorService::normalizeLeadManagement(isset($parameters['management_lead']) ? $parameters['management_lead'] : 'planned');
		$columns['management_trailing_70'] = MatchBehaviorService::normalizeTrailingManagement(isset($parameters['management_trailing_70']) ? $parameters['management_trailing_70'] : 'planned');
		$columns['management_trailing_85'] = MatchBehaviorService::normalizeTrailingManagement(isset($parameters['management_trailing_85']) ? $parameters['management_trailing_85'] : 'planned');
		$columns['trainer_control'] = isset($parameters['trainer_control']) ? (int) $parameters['trainer_control'] : (int) ($this->_websoccer->getRequestParameter('trainer_control') ? 1 : 0);

		$legacy = TacticalSystemService::deriveLegacyFlags($tMid, $tAtt);
		$columns['longpasses'] = $legacy['longpasses'];
		$columns['counterattacks'] = $legacy['counterattacks'];

		$columns['verein_id'] = $teamId;
		$columns['datum'] = getNowAsTimestamp();
		$columns['offensive'] = max(1, min(100, (int) $parameters['offensive']));
		$columns['freekickplayer'] = $parameters['freekickplayer'];
		$columns['corner_left_player'] = isset($parameters['corner_left_player']) ? (int) $parameters['corner_left_player'] : 0;
		$columns['corner_right_player'] = isset($parameters['corner_right_player']) ? (int) $parameters['corner_right_player'] : 0;
		$columns['freekick_left_player'] = isset($parameters['freekick_left_player']) ? (int) $parameters['freekick_left_player'] : 0;
		$columns['freekick_right_player'] = isset($parameters['freekick_right_player']) ? (int) $parameters['freekick_right_player'] : 0;
		$columns['penalty_player'] = isset($parameters['penalty_player']) ? (int) $parameters['penalty_player'] : 0;
		if (class_exists('CornerTacticService')) {
			$columns['corner_attack'] = CornerTacticService::normalizeAttack(isset($parameters['corner_attack']) ? $parameters['corner_attack'] : '');
			$columns['corner_defend'] = CornerTacticService::normalizeDefend(isset($parameters['corner_defend']) ? $parameters['corner_defend'] : '');
		}

		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$columns['spieler' . $playerNo] = $parameters['player' . $playerNo];
			$columns['spieler' . $playerNo . '_position'] = self::normalizePositionCode($parameters['player' . $playerNo . '_pos']);
		}

		for ($playerNo = 1; $playerNo <= 9; $playerNo++) {
			$columns['ersatz' . $playerNo] = $parameters['bench' . $playerNo];
		}

		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if (in_array($subNo, $validSubstitutions)) {
				$columns['w'. $subNo . '_raus'] = $parameters['sub' . $subNo .'_out'];
				$columns['w'. $subNo . '_rein'] = $parameters['sub' . $subNo .'_in'];
				$columns['w'. $subNo . '_minute'] = $parameters['sub' . $subNo .'_minute'];
				$columns['w'. $subNo . '_condition'] = $parameters['sub' . $subNo .'_condition'];
				$columns['w'. $subNo . '_position'] = self::normalizePositionCode($parameters['sub' . $subNo .'_position']);
			} else {
				$columns['w'. $subNo . '_raus'] = '';
				$columns['w'. $subNo . '_rein'] = '';
				$columns['w'. $subNo . '_minute'] = '';
				$columns['w'. $subNo . '_condition'] = '';
				$columns['w'. $subNo . '_position'] = '';
			}
		}

		// Keep formation saving usable on installations where schema migrations are
		// applied centrally and runtime DDL is deliberately disabled.
		foreach (array('tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorColumn) {
			if (!FormationDataService::hasFormationColumn($this->_db, $behaviorColumn)) {
				unset($columns[$behaviorColumn]);
			}
		}

		$columnsForLiveIntervention = $columns;

		// update or insert only for a concrete match. Templates and intervention
		// slots intentionally remain independent from a scheduled fixture.
		if ($matchId > 0) {
			$result = $this->_db->querySelect('id', $fromTable, 'verein_id = %d AND match_id = %d', array($teamId, $matchId));
			$existingFormation = $result->fetch_array();
			$result->free();

			if (isset($existingFormation['id'])) {
				$this->_db->queryUpdate($columns, $fromTable, 'id = %d', $existingFormation['id']);
			} else {
				$columns['match_id'] = $matchId;
				$this->_db->queryInsert($columns, $fromTable);
			}

			$this->_syncPlannedSubsAndTacticsToSpiel($matchId, $teamId, $columns, $validSubstitutions);
		}

		// Persist a "last formation snapshot" per team independent of match.
		// This prevents empty formations when there is no next match or when old match formations get deleted.
		// IMPORTANT: use match_id = NULL to stay compatible with FK aufstellung.match_id -> spiel.id.
		$snapshotColumns = $columns;
		$snapshotColumns['match_id'] = NULL;
		$snapshotColumns['templatename'] = self::AUTOSAVE_SNAPSHOT_TEMPLATE;
		$snapRes = $this->_db->querySelect(
			'id',
			$fromTable,
			"verein_id = %d AND match_id IS NULL AND (templatename = '%s' OR templatename = '%s' OR templatename LIKE '%s')",
			array($teamId, self::AUTOSAVE_SNAPSHOT_TEMPLATE, self::AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY, self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX),
			1
		);
		$existingSnap = $snapRes->fetch_array();
		$snapRes->free();
		if (isset($existingSnap['id'])) {
			$this->_db->queryUpdate($snapshotColumns, $fromTable, 'id = %d', (int) $existingSnap['id']);
		} else {
			$this->_db->queryInsert($snapshotColumns, $fromTable);
		}

		// Save named templates independently from the match-specific lineup.  Read the
		// request as a fallback as well, so the value remains available with every
		// valid form submission path.
		$templateName = trim((string) ($parameters['templatename'] ?? $this->_websoccer->getRequestParameter('templatename') ?? ''));
		if (strlen($templateName)) {
			$templateColumns = $columnsForLiveIntervention;
			$templateColumns['match_id'] = NULL;
			$templateColumns['templatename'] = $templateName;

			// A manager may deliberately save an improved version under the same name.
			// Update it in place instead of creating duplicates or hitting the limit.
			$existingResult = $this->_db->querySelect(
				'id',
				$fromTable,
				"verein_id = %d AND " . FormationDataService::sqlGlobalTemplateMatchCondition() . " AND templatename = '%s'",
				array($teamId, $templateName),
				1
			);
			$existingTemplate = $existingResult->fetch_array();
			$existingResult->free();

			if (isset($existingTemplate['id'])) {
				$this->_db->queryUpdate($templateColumns, $fromTable, 'id = %d', (int) $existingTemplate['id']);
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
					getMessage('formation_template_saved_title'),
					getMessage('formation_template_updated_details', $templateName)));
			} else {
				// Count only before a new named template is created.
				$result = $this->_db->querySelect(
					'COUNT(*) AS templates',
					$fromTable,
					"verein_id = %d AND " . FormationDataService::sqlGlobalTemplateMatchCondition()
						. " AND templatename IS NOT NULL AND templatename != '%s' AND templatename != '%s' AND templatename NOT LIKE '%s'"
						. " AND templatename NOT LIKE 'L1:%%' AND templatename NOT LIKE 'L2:%%' AND templatename NOT LIKE 'L3:%%'",
					array($teamId, self::AUTOSAVE_SNAPSHOT_TEMPLATE, self::AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY, self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX)
				);
				$existingTemplates = $result->fetch_array();
				$result->free();

				if ($existingTemplates && $existingTemplates['templates'] >= getConfig('formation_max_templates')) {
					$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
						getMessage('formation_template_saving_failed_because_boundary_title',getConfig('formation_max_templates')),
						getMessage('formation_template_saving_failed_because_boundary_details')));
				} else {
					$this->_db->queryInsert($templateColumns, $fromTable);
					$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
						getMessage('formation_template_saved_title'),
						getMessage('formation_template_saved_details', $templateName)));
				}
			}
		}

		$this->_saveLiveInterventionTemplateIfRequested($teamId, $columnsForLiveIntervention);
	}

	/**
	 * Eingriff-Vorlage (Slot 1–3): eigene <code>aufstellung</code>-Zeile mit <code>templatename</code> L1:… / L2:… / L3:…
	 * — getrennt von normalen Vorlagen und ohne Limit <code>formation_max_templates</code>.
	 */
	private function _saveLiveInterventionTemplateIfRequested($teamId, array $sourceColumns) {
		$slot = (int) $this->_websoccer->getRequestParameter('live_intervention_slot');
		if ($slot < 1 || $slot > 3) {
			return;
		}
		if (!class_exists('FormationDataService')) {
			return;
		}
		$fromTable = 'aufstellung';
		$label = trim((string) $this->_websoccer->getRequestParameter('live_intervention_name'));
		$templatename = FormationDataService::liveInterventionTemplateLabel($slot, $label);
		$like = 'L' . $slot . ':%';
		$this->_db->queryDelete($fromTable, 'verein_id = %d AND ' . FormationDataService::sqlGlobalTemplateMatchCondition() . " AND templatename LIKE '%s'", array($teamId, $like));
		$ins = $sourceColumns;
		if (isset($ins['id'])) {
			unset($ins['id']);
		}
		$ins['match_id'] = NULL;
		$ins['templatename'] = $templatename;
		$this->_db->queryInsert($ins, $fromTable);
	}

	/**
	 * spieler1..11 an Preset-Slot-Reihenfolge (T, LV, …, MS, LS, RS) — verhindert vertauschte Stürmer
	 * wenn die UI Spieler auf dem falschen Hidden-Feld landen ließ.
	 *
	 * @param array $parameters
	 */
	/**
	 * Copy planned subs and line tactics from aufstellung to spiel so live simulation/UI can read them.
	 *
	 * @param int $matchId
	 * @param int $teamId
	 * @param array<string,mixed> $columns
	 * @param array<int,int> $validSubstitutions
	 */
	private function _syncPlannedSubsAndTacticsToSpiel($matchId, $teamId, array $columns, array $validSubstitutions) {
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		if ($matchId < 1 || $teamId < 1) {
			return;
		}
		$mRes = $this->_db->querySelect(
			'home_verein, gast_verein, berechnet, minutes',
			'spiel',
			'id = %d',
			$matchId,
			1
		);
		if (!$mRes) {
			return;
		}
		$mRow = $mRes->fetch_array();
		$mRes->free();
		if (!$mRow || (string) ($mRow['berechnet'] ?? '0') === '1' || (int) ($mRow['minutes'] ?? 0) > 0) {
			return;
		}
		$homeId = (int) ($mRow['home_verein'] ?? 0);
		$guestId = (int) ($mRow['gast_verein'] ?? 0);
		if ($teamId !== $homeId && $teamId !== $guestId) {
			return;
		}
		$teamPrefixDb = ($teamId === $homeId) ? 'home' : 'gast';
		$upd = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if (in_array($subNo, $validSubstitutions, true)) {
				$upd[$teamPrefixDb . '_w' . $subNo . '_raus'] = $columns['w' . $subNo . '_raus'];
				$upd[$teamPrefixDb . '_w' . $subNo . '_rein'] = $columns['w' . $subNo . '_rein'];
				$upd[$teamPrefixDb . '_w' . $subNo . '_minute'] = $columns['w' . $subNo . '_minute'];
				$upd[$teamPrefixDb . '_w' . $subNo . '_condition'] = $columns['w' . $subNo . '_condition'];
				$upd[$teamPrefixDb . '_w' . $subNo . '_position'] = $columns['w' . $subNo . '_position'];
			}
		}
		foreach (array('tactics_v2', 'tactic_def', 'tactic_mid', 'tactic_att', 'press_def', 'press_mid', 'press_att', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85', 'offensive', 'longpasses', 'counterattacks') as $key) {
			if (isset($columns[$key])) {
				$upd[$teamPrefixDb . '_' . $key] = $columns[$key];
			}
		}
		if (count($upd)) {
			if (class_exists('MatchesDataService')) {
				$upd = MatchesDataService::filterSpielUpdateColumns($this->_db, $upd);
			}
			if (count($upd)) {
				$this->_db->queryUpdate($upd, 'spiel', 'id = %d', $matchId);
			}
		}
	}

	private function reorderFormationPlayersToPresetSlots(array &$parameters) {
		$preset = isset($parameters['formation_preset']) ? trim((string) $parameters['formation_preset']) : '';
		if ($preset === 'f4141') {
			$preset = 'f41311';
		}
		if (!class_exists('TacticalSystemService') || !TacticalSystemService::isValidPreset($preset)) {
			return;
		}
		$preset = TacticalSystemService::canonicalPresetId($preset);
		$slotOrder = TacticalSystemService::getSlotPositionCodesForPreset($preset);
		$pool = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = isset($parameters['player' . $i]) ? (int) $parameters['player' . $i] : 0;
			if ($pid < 1) {
				continue;
			}
			$pos = isset($parameters['player' . $i . '_pos']) ? self::normalizePositionCode($parameters['player' . $i . '_pos']) : '';
			$pool[] = array('pid' => $pid, 'pos' => $pos);
		}
		if (!count($pool)) {
			return;
		}
		for ($slot = 1; $slot <= 11; $slot++) {
			$parameters['player' . $slot] = 0;
			$parameters['player' . $slot . '_pos'] = '';
		}
		$used = array();
		foreach ($slotOrder as $idx => $expected) {
			$slot = $idx + 1;
			if ($slot > 11) {
				break;
			}
			$expected = self::normalizePositionCode($expected);
			$pick = -1;
			for ($j = 0; $j < count($pool); $j++) {
				if (isset($used[$j])) {
					continue;
				}
				if (strlen($expected) && $pool[$j]['pos'] === $expected) {
					$pick = $j;
					break;
				}
			}
			if ($pick < 0) {
				for ($j = 0; $j < count($pool); $j++) {
					if (!isset($used[$j])) {
						$pick = $j;
						break;
					}
				}
			}
			if ($pick < 0) {
				continue;
			}
			$used[$pick] = true;
			$parameters['player' . $slot] = $pool[$pick]['pid'];
			$parameters['player' . $slot . '_pos'] = strlen($pool[$pick]['pos']) ? $pool[$pick]['pos'] : $expected;
		}
	}

	/**
	 * The formation UI may send extended position codes like "IV.leftPos".
	 * The DB columns (spielerX_position, wX_position) expect short codes (varchar(4)).
	 */
	private static function normalizePositionCode($value) {
		$value = trim((string) $value);
		if (!strlen($value)) {
			return '';
		}

		$short = explode('.', $value)[0];
		$short = trim($short);
		// UI / presets sometimes use LA/RA (same as LS/RS on the pitch DOM).
		if ($short === 'LA') {
			$short = 'LS';
		} elseif ($short === 'RA') {
			$short = 'RS';
		}

		$allowed = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
		return in_array($short, $allowed, true) ? $short : '';
	}

	private function applyAutoCoachFormation(&$parameters, $teamId, $trainer, $eligiblePlayersById = array(), $isCupMatch = FALSE) {
		$isSelectable = function($pdata) {
			$injured = (int) ($pdata['matches_injured'] ?? 0);
			$blocked = (int) ($pdata['matches_blocked'] ?? 0);
			return ($injured <= 0 && $blocked <= 0);
		};
		$tactics = isset($trainer['tactics']) ? (int) $trainer['tactics'] : 50;
		$strength = isset($trainer['strength']) ? (int) $trainer['strength'] : 50;
		$experience = isset($trainer['experience']) ? (int) $trainer['experience'] : 50;
		$userPreset = isset($parameters['formation_preset']) ? trim((string) $parameters['formation_preset']) : '';
		if ($userPreset === 'f4141') {
			$userPreset = 'f41311';
		}
		if (TacticalSystemService::isValidPreset($userPreset)) {
			$preset = $userPreset;
		} else {
			$preset = 'f442';
			if ($tactics >= 70) {
				$preset = (mt_rand(0, 1) === 1) ? 'f433' : 'f4231';
			} elseif ($tactics <= 35) {
				$preset = (mt_rand(0, 1) === 1) ? 'f541' : 'f532';
			} elseif ($strength >= 75) {
				$preset = (mt_rand(0, 1) === 1) ? 'f343' : 'f334';
			}
			if ($strength < 45 && mt_rand(1, 100) <= 25) {
				$bad = array('f541', 'f361', 'f424');
				$preset = $bad[array_rand($bad)];
			}
		}
		$parameters['formation_preset'] = $preset;
		$parameters['setup'] = $setup;

		$eligibleById = array();
		if (is_array($eligiblePlayersById) && count($eligiblePlayersById)) {
			foreach ($eligiblePlayersById as $pid => $pdata) {
				$pid = (int) $pid;
				if ($pid < 1 || !is_array($pdata) || !$isSelectable($pdata)) {
					continue;
				}
				$eligibleById[$pid] = $pdata;
			}
		}
		if (!count($eligibleById) && !$eligiblePlayersById) {
			$blockedColumn = $isCupMatch ? 'gesperrt_cups' : 'gesperrt';
			$allPlayersRes = $this->_db->querySelect(
				'id, w_staerke, position_main, position_second, position_third, verletzt, ' . $blockedColumn,
				'spieler',
				'verein_id = %d AND status = 1 ORDER BY w_staerke DESC',
				(int) $teamId
			);
			while ($r = $allPlayersRes->fetch_array()) {
				$pid = (int) ($r['id'] ?? 0);
				if ($pid < 1) {
					continue;
				}
				$r['strength'] = (int) ($r['w_staerke'] ?? 0);
				$r['matches_injured'] = (int) ($r['verletzt'] ?? 0);
				$r['matches_blocked'] = (int) ($r[$blockedColumn] ?? 0);
				if ($isSelectable($r)) {
					$eligibleById[$pid] = $r;
				}
			}
			$allPlayersRes->free();
		}

		FormationDataService::applyCoachAutomatedLineupToFormation(
			$parameters,
			$this->_websoccer,
			$this->_db,
			(int) $teamId,
			$eligibleById,
			FALSE,
			(bool) $isCupMatch,
			FALSE
		);

		$usedIds = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($parameters['player' . $i] ?? 0);
			if ($pid > 0) {
				$usedIds[$pid] = true;
			}
		}
		$allIds = array_keys($eligibleById);
		usort($allIds, function ($a, $b) use ($eligibleById) {
			$sa = FormationDataService::getCoachPlayerSelectionScore(isset($eligibleById[$a]) ? $eligibleById[$a] : array(), FALSE);
			$sb = FormationDataService::getCoachPlayerSelectionScore(isset($eligibleById[$b]) ? $eligibleById[$b] : array(), FALSE);
			if ($sa === $sb) {
				return $a <=> $b;
			}
			return ($sa > $sb) ? -1 : 1;
		});

		$benchIdx = 0;
		for ($b = 1; $b <= 9; $b++) {
			$parameters['bench' . $b] = '';
			while ($benchIdx < count($allIds)) {
				$cand = (int) $allIds[$benchIdx++];
				if (!isset($usedIds[$cand])) {
					$parameters['bench' . $b] = $cand;
					$usedIds[$cand] = true;
					break;
				}
			}
		}
		$subsPlayersById = $eligiblePlayersById;
		if (is_array($subsPlayersById) && count($subsPlayersById)) {
			foreach ($subsPlayersById as $spid => $spdata) {
				if (!$isSelectable($spdata)) {
					unset($subsPlayersById[$spid]);
				}
			}
		}
		if (!is_array($subsPlayersById) || !count($subsPlayersById)) {
			$subsPlayersById = array();
			$blockedColumn = $isCupMatch ? 'gesperrt_cups' : 'gesperrt';
			$subsRes = $this->_db->querySelect(
				'id, w_staerke, position_main',
				'spieler',
				'verein_id = %d AND ' . $blockedColumn . ' = 0 AND verletzt = 0 AND status = 1',
				(int) $teamId,
				0
			);
			while ($sr = $subsRes->fetch_array()) {
				$subsPlayersById[(int) $sr['id']] = $sr;
			}
			$subsRes->free();
		}
		FormationDataService::applyTrainerSubstitutionProposal($parameters, $subsPlayersById, false);
		$parameters['formation_preset'] = $preset;
		$parameters['setup'] = $setup;
		$parameters['offensive'] = max(20, min(85, (int) round(($strength * 0.6) + ($tactics * 0.4))));
		$parameters['tactic_def'] = ($tactics <= 35) ? 'deep_line' : (($tactics >= 75) ? 'high_line' : 'man_marking');
		$parameters['tactic_mid'] = ($tactics >= 70) ? 'short_passing' : (($tactics <= 35) ? 'long_balls' : 'wing_play');
		$parameters['tactic_att'] = ($tactics >= 65) ? 'wings' : (($tactics <= 35) ? 'counter' : 'center');
		$press = ($tactics >= 70) ? 2 : (($tactics <= 35) ? 0 : 1);
		if ($experience < 40 && mt_rand(1, 100) <= 20) $press = max(0, min(2, $press + (mt_rand(0,1) ? -1 : 1)));
		$parameters['press_def'] = $press;
		$parameters['press_mid'] = $press;
		$parameters['press_att'] = $press;
		$parameters['freekickplayer'] = isset($parameters['player10']) ? (int) $parameters['player10'] : (isset($parameters['player1']) ? (int) $parameters['player1'] : 0);
		$parameters['corner_left_player'] = isset($parameters['player2']) ? (int) $parameters['player2'] : $parameters['freekickplayer'];
		$parameters['corner_right_player'] = isset($parameters['player3']) ? (int) $parameters['player3'] : $parameters['freekickplayer'];
		$parameters['freekick_left_player'] = isset($parameters['player4']) ? (int) $parameters['player4'] : $parameters['freekickplayer'];
		$parameters['freekick_right_player'] = isset($parameters['player5']) ? (int) $parameters['player5'] : $parameters['freekickplayer'];
		$parameters['penalty_player'] = isset($parameters['player1']) ? (int) $parameters['player1'] : $parameters['freekickplayer'];
		$parameters['trainer_control'] = 1;
	}

	/**
	 * Grobe Großraumfarbe für Platzhalter (Tor/Abwehr/Mittelfeld/Sturm).
	 */
	private static function coachCoarseLaneForSlot($slotCode) {
		$slotCode = (string) $slotCode;
		if ($slotCode === 'T') {
			return 'goalkeeper';
		}
		if ($slotCode === 'LV' || $slotCode === 'IV' || $slotCode === 'RV') {
			return 'defense';
		}
		if ($slotCode === 'LM' || $slotCode === 'ZM' || $slotCode === 'RM' || $slotCode === 'DM' || $slotCode === 'OM') {
			return 'midfield';
		}
		return 'striker';
	}

	/**
	 * Bewertung, wie gut ein Spieler auf einen konkreten Startplatz passt (Haupt-/Neben-/3. Posi, sonst Großraum).
	 *
	 * @param string $slotCode Short code (LV, DM, ...)
	 * @param array $pdata Zeile wie getPlayersOfTeamById
	 */
	private static function coachSlotFitnessScore($slotCode, array $pdata) {
		$slotCode = (string) $slotCode;
		$m = isset($pdata['position_main']) ? trim((string) $pdata['position_main']) : '';
		$s = isset($pdata['position_second']) ? trim((string) $pdata['position_second']) : '';
		$t = isset($pdata['position_third']) ? trim((string) $pdata['position_third']) : '';
		$triple = array(
			array($m, 100),
			array($s, 78),
			array($t, 58),
		);
		foreach ($triple as $pair) {
			if (strlen($pair[0]) && $pair[0] === $slotCode) {
				return (int) $pair[1];
			}
		}
		$needLane = self::coachCoarseLaneForSlot($slotCode);
		$laneP = self::normalizeCoachLanePosition(isset($pdata['position']) ? (string) $pdata['position'] : '');
		if (strlen($laneP) && $laneP === $needLane) {
			return 22;
		}
		return 0;
	}

	private static function normalizeCoachLanePosition($lane) {
		$lane = strtolower(trim((string) $lane));
		if ($lane === 'torwart' || $lane === 'goaly' || $lane === 'goalkeeper') {
			return 'goalkeeper';
		}
		if ($lane === 'abwehr' || $lane === 'defense' || $lane === 'verteidigung') {
			return 'defense';
		}
		if ($lane === 'mittelfeld' || $lane === 'midfield') {
			return 'midfield';
		}
		if ($lane === 'sturm' || $lane === 'striker' || $lane === 'angriff') {
			return 'striker';
		}
		return '';
	}

}

?>
