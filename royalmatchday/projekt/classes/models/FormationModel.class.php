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
 * Provides data for the match formation form.
 */
class FormationModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_nationalteam;
	private $_nationalteamType;
	private $_isU19NationalTeam;
	private $_isReserveTeam;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$ntReq = trim((string) $websoccer->getRequestParameter('nationalteam'));
		$pageId = (string) $websoccer->getRequestParameter('page');
		$isU19FormationPage = ($pageId === 'nationalformation-u19');
		$this->_nationalteam = (strlen($ntReq) > 0 || $isU19FormationPage) ? TRUE : FALSE;
		$this->_nationalteamType = ($ntReq === 'u19' || $ntReq === '2' || $isU19FormationPage) ? 'u19' : 'first';
		$this->_isU19NationalTeam = ($this->_nationalteam && $this->_nationalteamType === 'u19');
		$this->_isReserveTeam = ($websoccer->getRequestParameter('reserve') || $pageId === 'reserve-formation');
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

		// get team players
		$userClubId = 0;
		$allowedClubIds = array();
		if (!$this->_nationalteam) {
			$userClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($userClubId > 0) {
				$allowedClubIds[] = $userClubId;
				if (class_exists('ReserveTeamsDataService')) {
					try {
						$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $userClubId);
						if (isset($links['professional_club_id']) && (int) $links['professional_club_id'] > 0) {
							$allowedClubIds[] = (int) $links['professional_club_id'];
						}
						if (isset($links['reserve_club_id']) && (int) $links['reserve_club_id'] > 0) {
							$allowedClubIds[] = (int) $links['reserve_club_id'];
						}
					} catch (Exception $e) {
						// ignore
					}
				}
			}
			$allowedClubIds = array_values(array_unique(array_filter($allowedClubIds, function ($v) {
				return ((int) $v) > 0;
			})));
		}

		if ($this->_nationalteam) {
			$clubId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $this->_nationalteamType);
		} elseif ($this->_isReserveTeam) {
			if (!$userClubId) {
				throw new Exception(getMessage('feature_requires_team'));
			}
			$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $userClubId);
			$clubId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
		} else {
			$clubId = $userClubId;
		}
		if (!$clubId && $this->_isReserveTeam) {
			throw new Exception(getMessage('reserve_not_available'));
		}

		// next x matches
		$nextMatches = MatchesDataService::getNextMatches(
			$this->_websoccer,
			$this->_db,
			$clubId,
			getConfig('formation_max_next_matches')
		);
		// With trainer control on: persist auto lineups for all upcoming matches (keeps green status after previous games).
		if (($this->_isReserveTeam || $this->_isU19NationalTeam) && $clubId > 0 && is_array($nextMatches)
			&& class_exists('TrainerFormationAutoService')) {
			foreach ($nextMatches as $nm) {
				$midAuto = isset($nm['match_id']) ? (int) $nm['match_id'] : 0;
				if ($midAuto > 0) {
					TrainerFormationAutoService::ensureSeniorMatch(
						$this->_websoccer,
						$this->_db,
						$clubId,
						$midAuto,
						$this->_isReserveTeam,
						$this->_isU19NationalTeam,
						$this->_i18n
					);
				}
			}
		}

		// Mark dropdown entries with lineup status per match.
		if ($clubId > 0 && is_array($nextMatches)) {
			foreach ($nextMatches as $k => $nm) {
				$mid = isset($nm['match_id']) ? (int) $nm['match_id'] : 0;
				$hasLineup = false;
				$auto = false;
				if ($mid > 0) {
					$fm = FormationDataService::getFormationByTeamId($this->_websoccer, $this->_db, $clubId, $mid);
					$auto = (count($fm) && isset($fm['trainer_control']) && (int) $fm['trainer_control'] === 1);
					$hasLineup = (count($fm) && (FormationDataService::hasAnyStarter($fm) || $auto));
				}
				// Reserve/U19: if trainer-control is enabled, the lineup can be considered "set"
				// even for future matches where no match-specific formation row exists yet.
				if (!$hasLineup && ($this->_isReserveTeam || $this->_isU19NationalTeam)) {
					$auto = (FormationDataService::getLastTrainerControlForVerein($this->_db, $clubId, $mid) === 1);
					if ($auto) {
						$hasLineup = true;
					}
				}
				$nextMatches[$k]['lineup_set_for_match'] = $hasLineup;
				$nextMatches[$k]['lineup_auto_for_match'] = $auto;
			}
		}

		// currently selected match
		$matchId = $this->_websoccer->getRequestParameter('id');
		// id=0 ist der spielunabhängige Arbeitsbereich für Vorlagen und
		// Live-Eingriff-Slots. Er darf nicht auf das nächste Spiel umgebogen werden.
		$isStandaloneWorkspace = ((string) $matchId === '0');
		if ($isStandaloneWorkspace) {
			$matchinfo = array('match_id' => 0, 'match_date' => getNowAsTimestamp(), 'match_type' => 'friendly');
		} elseif (!$matchId) {
			if (!count($nextMatches)) {
				// No upcoming match available: keep formation page usable and show last saved lineup.
				$matchinfo = array(
					'match_id' => 0,
					'match_date' => getNowAsTimestamp(),
					'match_type' => 'friendly'
				);
			} else {
				$matchinfo = $nextMatches[0];
			}
		} else {
			// Prefer list entry (dropdown), but allow direct match link even if list is empty
			// (e.g. reserve friendlies close to kickoff, or different "next matches" filter).
			foreach ($nextMatches as $nextMatch) {
				if ($nextMatch['match_id'] == $matchId) {
					$matchinfo = $nextMatch;
					break;
				}
			}
			if (!isset($matchinfo)) {
				$result = $this->_db->querySelect(
					'id, datum, spieltyp, berechnet, minutes, home_verein, gast_verein',
					'spiel',
					'id = %d',
					(int) $matchId,
					1
				);
				$row = $result->fetch_array();
				$result->free();

				if (!$row) {
					throw new Exception('illegal match id');
				}
				$homeId = (int) ($row['home_verein'] ?? 0);
				$guestId = (int) ($row['gast_verein'] ?? 0);
				if (!$this->_nationalteam && count($allowedClubIds)) {
					$belongs = in_array($homeId, $allowedClubIds, true) || in_array($guestId, $allowedClubIds, true);
					if (!$belongs) {
						throw new Exception('illegal match id');
					}
					// Ensure we load the correct squad for the selected match (pro vs reserve).
					if (in_array($homeId, $allowedClubIds, true)) {
						$clubId = $homeId;
					} elseif (in_array($guestId, $allowedClubIds, true)) {
						$clubId = $guestId;
					}
				}
				if ((string) ($row['berechnet'] ?? '0') === '1') {
					throw new BusinessRuleException(getMessage('formation_err_nonextmatch'));
				}
				if ((int) ($row['minutes'] ?? 0) > 0) {
					throw new BusinessRuleException(getMessage('formation_err_nonextmatch'));
				}

				$dbType = (string) ($row['spieltyp'] ?? '');
				$matchType = 'friendly';
				if ($dbType === 'Ligaspiel') {
					$matchType = 'league';
				} elseif ($dbType === 'Pokalspiel') {
					$matchType = 'cup';
				} elseif ($dbType === 'Freundschaft') {
					$matchType = 'friendly';
				}

				$matchinfo = array(
					'match_id' => (int) $row['id'],
					'match_date' => (int) $row['datum'],
					'match_type' => $matchType
				);
			}
		}

		// Align selected team context (pro vs reserve) with selected match.
		// Important when a user can manage more than one linked team.
		if (!$this->_nationalteam && isset($matchinfo) && is_array($matchinfo) && count($matchinfo) && count($allowedClubIds)) {
			$homeId = isset($matchinfo['match_home_id']) ? (int) $matchinfo['match_home_id'] : 0;
			$guestId = isset($matchinfo['match_guest_id']) ? (int) $matchinfo['match_guest_id'] : 0;
			if (in_array($homeId, $allowedClubIds, true)) {
				$clubId = $homeId;
			} elseif (in_array($guestId, $allowedClubIds, true)) {
				$clubId = $guestId;
			}

			// Hard fallback for multi-club users:
			// If both clubs in this match are user-managed, prefer the one that has
			// a real saved lineup (for this match or as latest usable fallback).
			$candidateClubIds = array();
			if ($clubId > 0) {
				$candidateClubIds[] = (int) $clubId;
			}
			if ($homeId > 0 && in_array($homeId, $allowedClubIds, true) && !in_array($homeId, $candidateClubIds, true)) {
				$candidateClubIds[] = $homeId;
			}
			if ($guestId > 0 && in_array($guestId, $allowedClubIds, true) && !in_array($guestId, $candidateClubIds, true)) {
				$candidateClubIds[] = $guestId;
			}

			$matchIdForFallback = isset($matchinfo['match_id']) ? (int) $matchinfo['match_id'] : 0;
			if ($matchIdForFallback > 0 && count($candidateClubIds) > 1) {
				foreach ($candidateClubIds as $candidateClubId) {
					$candidateFormation = FormationDataService::getFormationByTeamId($this->_websoccer, $this->_db, (int) $candidateClubId, $matchIdForFallback);
					if (count($candidateFormation) && FormationDataService::hasAnyStarter($candidateFormation)) {
						$clubId = (int) $candidateClubId;
						break;
					}
					$lastUsable = FormationDataService::getLastUsableFormationForTeamId($this->_websoccer, $this->_db, (int) $candidateClubId, $matchIdForFallback);
					if (count($lastUsable) && FormationDataService::hasAnyStarter($lastUsable)) {
						$clubId = (int) $candidateClubId;
						break;
					}
				}
			}
		}

		$players = null;
		if ($clubId > 0) {
			if ($this->_nationalteam) {
				$players = NationalteamsDataService::getNationalPlayersOfTeamByPosition($this->_websoccer, $this->_db, $clubId);
			} else {
				$players = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db, $clubId, 'DESC', count($matchinfo) && $matchinfo['match_type'] == 'cup',
						(isset($matchinfo['match_type']) && $matchinfo['match_type'] != 'friendly'));
			}
		}

		$currentMatchId = isset($matchinfo['match_id']) ? (int) $matchinfo['match_id'] : 0;

		// load template
		if ($this->_websoccer->getRequestParameter('templateid')) {
			$formation = FormationDataService::getFormationByTemplateId($this->_websoccer, $this->_db, $clubId, $this->_websoccer->getRequestParameter('templateid'));
		} else {
			if ($currentMatchId > 0) {
				// get previously saved formation and tactic for selected match
				$formation = FormationDataService::getFormationByTeamId($this->_websoccer, $this->_db, $clubId, $currentMatchId);
				// If there is no match-specific formation (or only an empty placeholder row),
				// use the latest saved formation snapshot or the most recent usable formation.
				if (!count($formation) || !FormationDataService::hasAnyStarter($formation)) {
					$formation = FormationDataService::getAutosaveSnapshotFormationForTeamId($this->_websoccer, $this->_db, $clubId);
					if (!count($formation)) {
						$formation = FormationDataService::getLastUsableFormationForTeamId($this->_websoccer, $this->_db, $clubId, $currentMatchId);
					}
					if (!count($formation)) {
						$formation = FormationDataService::getLastFormationForTeamId($this->_websoccer, $this->_db, $clubId);
					}
				}
			} else {
				// No next match: always show the latest saved snapshot first, then a usable saved lineup.
				$formation = FormationDataService::getAutosaveSnapshotFormationForTeamId($this->_websoccer, $this->_db, $clubId);
				if (!count($formation)) {
					$formation = FormationDataService::getLastUsableFormationForTeamId($this->_websoccer, $this->_db, $clubId, 0);
				}
				if (!count($formation)) {
					$formation = FormationDataService::getLastFormationForTeamId($this->_websoccer, $this->_db, $clubId);
				}
			}
		}

		if (!isset($formation['formation_preset'])) {
			$formation['formation_preset'] = '';
		}
		// trainer_control: Reserve/U19 sollen bei fehlendem/NULL-Wert in der DB den letzten gespeicherten
		// Zustand erben (sonst wirkt der Haken nach jedem Laden „aus“ und Auto-Aufstellung greift nicht).
		$tcRaw = array_key_exists('trainer_control', $formation) ? $formation['trainer_control'] : null;
		$hasTrainerControl = ($tcRaw !== null && $tcRaw !== '');
		if (!$hasTrainerControl) {
			if ($this->_isReserveTeam || $this->_isU19NationalTeam) {
				$formation['trainer_control'] = FormationDataService::getLastTrainerControlForVerein(
					$this->_db,
					$clubId,
					$currentMatchId
				);
			} elseif ($this->_nationalteam) {
				$formation['trainer_control'] = 0;
			} elseif (!empty($formation['id'])) {
				$formation['trainer_control'] = 0;
			} else {
				$formation['trainer_control'] = FormationDataService::getLastTrainerControlForVerein(
					$this->_db,
					$clubId,
					$currentMatchId
				);
			}
		} else {
			$formation['trainer_control'] = ((int) $formation['trainer_control'] === 1) ? 1 : 0;
		}
		if (!strlen($formation['formation_preset']) && isset($formation['setup']) && strlen($formation['setup'])) {
			$fromSetup = TacticalSystemService::presetIdFromSetupString((string) $formation['setup']);
			if (strlen($fromSetup)) {
				$formation['formation_preset'] = $fromSetup;
			}
		}
		if (isset($formation['formation_preset']) && strlen((string) $formation['formation_preset']) && class_exists('TacticalSystemService')) {
			$formation['formation_preset'] = TacticalSystemService::canonicalPresetId((string) $formation['formation_preset']);
		}

		// Prune players that are no longer eligible (injured/blocked/individual training/not in squad).
		if (is_array($players)) TrainingPhysicalService::annotate($this->_db, $players, false, (int) ($matchinfo['match_date'] ?? 0));
		$playersById = array();
		if (is_array($players)) {
			foreach ($players as $pos => $posPlayers) {
				if (!is_array($posPlayers)) {
					continue;
				}
				foreach ($posPlayers as $p) {
					$pid = isset($p['id']) ? (int) $p['id'] : 0;
					if ($pid > 0) {
						$playersById[$pid] = $p;
					}
				}
			}
		}
		$lineupLoadWarnings = array();
        $hadLoadedStarters = FormationDataService::countFormationStarters($formation) > 0;
        $isIneligible = function ($pid) use ($playersById) {
			$pid = (int) $pid;
			if ($pid < 1 || !isset($playersById[$pid])) {
				return true;
			}
			$p = $playersById[$pid];
			$inj = isset($p['matches_injured']) ? (int) $p['matches_injured'] : 0;
			$blk = isset($p['matches_blocked']) ? (int) $p['matches_blocked'] : 0;
			return ($inj > 0 || $blk > 0);
		};
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$key = 'player' . $playerNo;
			if (isset($formation[$key]) && (int) $formation[$key] > 0 && $isIneligible($formation[$key])) {
				$lineupLoadWarnings[] = 'Startelfplatz ' . $playerNo . ' (Spieler #' . (int) $formation[$key] . ') ist nicht mehr verfügbar. Bitte neu besetzen.';
                $formation[$key] = '';
				$formation[$key . '_pos'] = '';
			}
		}
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			$key = 'bench' . $benchNo;
			if (isset($formation[$key]) && (int) $formation[$key] > 0 && $isIneligible($formation[$key])) {
				$lineupLoadWarnings[] = 'Bankplatz ' . $benchNo . ' (Spieler #' . (int) $formation[$key] . ') ist nicht mehr verfügbar.';
                $formation[$key] = '';
			}
		}
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$outKey = 'sub' . $subNo . '_out';
			$inKey = 'sub' . $subNo . '_in';
			if ((isset($formation[$outKey]) && (int) $formation[$outKey] > 0 && $isIneligible($formation[$outKey]))
				|| (isset($formation[$inKey]) && (int) $formation[$inKey] > 0 && $isIneligible($formation[$inKey]))) {
				$lineupLoadWarnings[] = 'Geplanter Wechsel ' . $subNo . ' enthält einen nicht verfügbaren Spieler. Bitte bearbeiten oder löschen.';
			}
		}
		foreach (array('freekickplayer','corner_left_player','corner_right_player','freekick_left_player','freekick_right_player','penalty_player') as $slotKey) {
			if (isset($formation[$slotKey]) && (int) $formation[$slotKey] > 0 && $isIneligible($formation[$slotKey])) {
				$formation[$slotKey] = '';
			}
		}

		$setupEarly = $this->getFormationSetup($formation);
		if (!$hadLoadedStarters && !$this->_websoccer->getRequestParameter('templateid') && FormationDataService::countFormationStarters($formation) < 11 && count($playersById) >= 11) {
			FormationDataService::refillFormationEmptySlotsFromSquad(
				$formation,
				$this->_websoccer,
				$this->_db,
				$clubId,
				$playersById,
				$setupEarly,
				$this->_nationalteam,
				(isset($matchinfo['match_type']) && $matchinfo['match_type'] == 'cup')
			);
		}

		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			if ($this->_websoccer->getRequestParameter('bench' . $benchNo)) {
				$formation['bench' . $benchNo] = $this->_websoccer->getRequestParameter('bench' . $benchNo);
			} else if (!isset($formation['bench' . $benchNo])) {
				$formation['bench' . $benchNo] = '';
			}
		}

		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if ($this->_websoccer->getRequestParameter('sub' . $subNo .'_out')) {
				$formation['sub' . $subNo .'_out'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_out');
				$formation['sub' . $subNo .'_in'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_in');
				$formation['sub' . $subNo .'_minute'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_minute');
				$formation['sub' . $subNo .'_condition'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_condition');
				$formation['sub' . $subNo .'_position'] = $this->_websoccer->getRequestParameter('sub' . $subNo .'_position');
			} else if (!isset($formation['sub' . $subNo .'_out'])) {
				$formation['sub' . $subNo .'_out'] = '';
				$formation['sub' . $subNo .'_in'] = '';
				$formation['sub' . $subNo .'_minute'] = '';
				$formation['sub' . $subNo .'_condition'] = '';
				$formation['sub' . $subNo .'_position'] = '';
			}
		}

		$tacticKeys = array(
				'tactic_def' => 'deep_line',
				'tactic_mid' => 'short_passing',
				'tactic_att' => 'wings');
		foreach ($tacticKeys as $tk => $defaultVal) {
			if ($this->_websoccer->getRequestParameter($tk) !== NULL && strlen($this->_websoccer->getRequestParameter($tk))) {
				$formation[$tk] = $this->_websoccer->getRequestParameter($tk);
			} else if (!isset($formation[$tk]) || !strlen((string) $formation[$tk])) {
				$formation[$tk] = $defaultVal;
			}
		}
		$formation['tactic_def'] = TacticalSystemService::normalizeDefTactic($formation['tactic_def']);
		$formation['tactic_mid'] = TacticalSystemService::normalizeMidTactic($formation['tactic_mid']);
		$formation['tactic_att'] = TacticalSystemService::normalizeAttTactic($formation['tactic_att']);

		$pressKeys = array('press_def', 'press_mid', 'press_att');
		foreach ($pressKeys as $pk) {
			if ($this->_websoccer->getRequestParameter($pk) !== NULL && strlen((string) $this->_websoccer->getRequestParameter($pk))) {
				$formation[$pk] = TacticalSystemService::normalizePressing($this->_websoccer->getRequestParameter($pk));
			} else if (!isset($formation[$pk])) {
				$formation[$pk] = 1;
			} else {
				$formation[$pk] = TacticalSystemService::normalizePressing($formation[$pk]);
			}
		}

		$behaviorKeys = array(
			'tempo' => 'normal', 'buildup_risk' => 'balanced',
			'defensive_width' => 'normal', 'attacking_width' => 'normal', 'attack_focus' => 'balanced',
			'management_lead' => 'planned', 'management_trailing_70' => 'planned', 'management_trailing_85' => 'planned'
		);
		foreach ($behaviorKeys as $key => $defaultValue) {
			if ($this->_websoccer->getRequestParameter($key) !== NULL && strlen((string) $this->_websoccer->getRequestParameter($key))) {
				$formation[$key] = $this->_websoccer->getRequestParameter($key);
			} elseif (!isset($formation[$key]) || !strlen((string) $formation[$key])) {
				$formation[$key] = $defaultValue;
			}
		}
		$formation['tempo'] = MatchBehaviorService::normalizeTempo($formation['tempo']);
		$formation['buildup_risk'] = MatchBehaviorService::normalizeBuildUpRisk($formation['buildup_risk']);
		$formation['defensive_width'] = MatchBehaviorService::normalizeWidth($formation['defensive_width']);
		$formation['attacking_width'] = MatchBehaviorService::normalizeWidth($formation['attacking_width']);
		$formation['attack_focus'] = MatchBehaviorService::normalizeAttackFocus($formation['attack_focus']);
		$formation['management_lead'] = MatchBehaviorService::normalizeLeadManagement($formation['management_lead']);
		$formation['management_trailing_70'] = MatchBehaviorService::normalizeTrailingManagement($formation['management_trailing_70']);
		$formation['management_trailing_85'] = MatchBehaviorService::normalizeTrailingManagement($formation['management_trailing_85']);

		if ($this->_websoccer->getRequestParameter('formation_preset') !== NULL && strlen($this->_websoccer->getRequestParameter('formation_preset'))) {
			$formation['formation_preset'] = $this->_websoccer->getRequestParameter('formation_preset');
		}

		$legacy = TacticalSystemService::deriveLegacyFlags($formation['tactic_mid'], $formation['tactic_att']);
		$formation['longpasses'] = $legacy['longpasses'];
		$formation['counterattacks'] = $legacy['counterattacks'];

		$setup = $this->getFormationSetup($formation);

		// select players from team by criteria
		$criteria = $this->_websoccer->getRequestParameter('preselect');
		// Live auto-refresh for reserve/U19 with trainer-control enabled:
		// keep lineup synced with squad changes without toggling checkbox.
		if (($this->_isReserveTeam || $this->_isU19NationalTeam)
			&& isset($formation['trainer_control']) && (int) $formation['trainer_control'] === 1
			&& ($criteria === NULL || !strlen((string) $criteria))) {
			$criteria = 'strongest';
		}
		if ($criteria !== NULL) {

			if ($criteria == 'strongest') {
				$sortColumn = 'w_staerke';
				$sortDirection = 'DESC';
			} elseif ($criteria == 'freshest') {
				$sortColumn = 'w_frische';
				$sortDirection = 'DESC';
			} elseif ($criteria == 'least_used') {
				$sortColumn = 'st_spiele';
				$sortDirection = 'ASC';
			} elseif ($criteria == 'most_used') {
				$sortColumn = 'st_spiele';
				$sortDirection = 'DESC';
			} else {
				$sortColumn = 'w_zufriedenheit';
				$sortDirection = 'DESC';
			}

			if (($this->_isReserveTeam || $this->_isU19NationalTeam) && (int) ($formation['trainer_control'] ?? 0) === 1) {
				FormationDataService::applyCoachAutomatedLineupToFormation(
					$formation,
					$this->_websoccer,
					$this->_db,
					$clubId,
					$playersById,
					$this->_nationalteam,
					(isset($matchinfo['match_type']) && $matchinfo['match_type'] == 'cup'),
					false
				);
			} else {
				FormationDataService::applySlotOrderedLineupToFormation(
					$formation,
					$this->_websoccer,
					$this->_db,
					$clubId,
					$playersById,
					$setup,
					$this->_nationalteam,
					(isset($matchinfo['match_type']) && $matchinfo['match_type'] == 'cup'),
					FormationDataService::getFormationProposalForTeamId(
						$this->_websoccer, $this->_db, $clubId,
						(int) ($setup['defense'] ?? 4), (int) ($setup['dm'] ?? 0),
						(int) ($setup['midfield'] ?? 0), (int) ($setup['om'] ?? 0),
						(int) ($setup['striker'] ?? 2), (int) ($setup['outsideforward'] ?? 0),
						$sortColumn, $sortDirection, $this->_nationalteam,
						(isset($matchinfo['match_type']) && $matchinfo['match_type'] == 'cup'),
						(isset($formation['formation_preset']) ? (string) $formation['formation_preset'] : '')
					)
				);
			}

			$usedIds = array();
			for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
				$pid = (int) ($formation['player' . $playerNo] ?? 0);
				if ($pid > 0) {
					$usedIds[$pid] = true;
				}
			}
			$allSelectableIds = array();
			foreach ($players as $positionPlayers) {
				if (!is_array($positionPlayers)) {
					continue;
				}
				foreach ($positionPlayers as $prow) {
					$pid = (int) ($prow['id'] ?? 0);
					if ($pid < 1) {
						continue;
					}
					$inj = (int) ($prow['matches_injured'] ?? 0);
					$blk = (int) ($prow['matches_blocked'] ?? 0);
					if ($inj > 0 || $blk > 0) {
						continue;
					}
					if (!isset($allSelectableIds[$pid])) {
						$allSelectableIds[$pid] = $pid;
					}
				}
			}

			for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
				$formation['bench' . $benchNo] = '';
			}
			$benchNo = 1;
			foreach ($allSelectableIds as $pid) {
				if ($benchNo > 9) {
					break;
				}
				if (isset($usedIds[$pid])) {
					continue;
				}
				$formation['bench' . $benchNo] = $pid;
				$usedIds[$pid] = true;
				$benchNo++;
			}
			for ($subNo = 1; $subNo <= 5; $subNo++) {
				$formation['sub' . $subNo .'_out'] = '';
				$formation['sub' . $subNo .'_in'] = '';
				$formation['sub' . $subNo .'_minute'] = '';
				$formation['sub' . $subNo .'_condition'] = '';
				$formation['sub' . $subNo .'_position'] = '';
			}
			// Reserve/U19 trainer mode: also propose planned substitutions during live auto-refresh.
			if (($this->_isReserveTeam || $this->_isU19NationalTeam)
				&& isset($formation['trainer_control']) && (int) $formation['trainer_control'] === 1) {
				$playersByIdForSubs = array();
				foreach ($players as $positionPlayers) {
					if (!is_array($positionPlayers)) {
						continue;
					}
					foreach ($positionPlayers as $prow) {
						$pid = (int) ($prow['id'] ?? 0);
						if ($pid > 0) {
							$playersByIdForSubs[$pid] = $prow;
						}
					}
				}
				FormationDataService::applyTrainerSubstitutionProposal($formation, $playersByIdForSubs, false);
			}
		}

		// free kick taker
		if ($this->_websoccer->getRequestParameter('freekickplayer')) {
			$formation['freekickplayer'] = $this->_websoccer->getRequestParameter('freekickplayer');
		} else if (!isset($formation['freekickplayer'])) {
			$formation['freekickplayer'] = '';
		}
		foreach (array('corner_left_player', 'corner_right_player', 'freekick_left_player', 'freekick_right_player', 'penalty_player') as $slotKey) {
			if ($this->_websoccer->getRequestParameter($slotKey) !== NULL) {
				$formation[$slotKey] = $this->_websoccer->getRequestParameter($slotKey);
			} elseif (!isset($formation[$slotKey])) {
				$formation[$slotKey] = '';
			}
		}

		if (class_exists('CornerTacticService')) {
			if ($this->_websoccer->getRequestParameter('corner_attack') !== NULL && strlen((string) $this->_websoccer->getRequestParameter('corner_attack'))) {
				$formation['corner_attack'] = CornerTacticService::normalizeAttack($this->_websoccer->getRequestParameter('corner_attack'));
			} elseif (!isset($formation['corner_attack']) || !strlen(trim((string) $formation['corner_attack']))) {
				$formation['corner_attack'] = CornerTacticService::normalizeAttack('');
			} else {
				$formation['corner_attack'] = CornerTacticService::normalizeAttack($formation['corner_attack']);
			}
			if ($this->_websoccer->getRequestParameter('corner_defend') !== NULL && strlen((string) $this->_websoccer->getRequestParameter('corner_defend'))) {
				$formation['corner_defend'] = CornerTacticService::normalizeDefend($this->_websoccer->getRequestParameter('corner_defend'));
			} elseif (!isset($formation['corner_defend']) || !strlen(trim((string) $formation['corner_defend']))) {
				$formation['corner_defend'] = CornerTacticService::normalizeDefend('');
			} else {
				$formation['corner_defend'] = CornerTacticService::normalizeDefend($formation['corner_defend']);
			}
		}

		// tactical options
		if ($this->_websoccer->getRequestParameter('offensive')) {
			$formation['offensive'] = $this->_websoccer->getRequestParameter('offensive');
		} else if (!isset($formation['offensive'])) {
			$formation['offensive'] = 40;
		}

		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			// set player from request
			if ($this->_websoccer->getRequestParameter('player' . $playerNo)) {
				$formation['player' . $playerNo] = $this->_websoccer->getRequestParameter('player' . $playerNo);
				$formation['player' . $playerNo . '_pos'] = $this->_websoccer->getRequestParameter('player' . $playerNo . '_pos');

				// set to 0 if no previous formation is available
			} else if (!isset($formation['player' . $playerNo])) {
				$formation['player' . $playerNo] = '';
				$formation['player' . $playerNo . '_pos'] = '';
			}
		}

		$tacticalPresets = array();
		foreach (TacticalSystemService::getPresetSetups() as $presetId => $setupStr) {
			$tacticalPresets[] = array(
				'id' => $presetId,
				'setup' => $setupStr,
				// The picker must distinguish variants with equal numeric setup, e.g.
				// 4-1-2-1-2 wide (LM/RM) from narrow (2x ZM).
				'slots' => implode(',', TacticalSystemService::getSlotPositionCodesForPreset($presetId))
			);
		}
		
		// Sort formations: first 3 DEF, then 4 DEF, then 5 DEF (matches first number in setup string).
		usort($tacticalPresets, function($a, $b) {
			$setupA = explode('-', (string) $a['setup']);
			$setupB = explode('-', (string) $b['setup']);
			$defA = isset($setupA[0]) ? (int) $setupA[0] : 0;
			$defB = isset($setupB[0]) ? (int) $setupB[0] : 0;
			
			if ($defA === $defB) {
				return strcmp((string) $a['id'], (string) $b['id']);
			}
			
			return ($defA < $defB) ? -1 : 1;
		});

		$reserveTrainer = null;
		if (($this->_isReserveTeam || $this->_isU19NationalTeam) && class_exists('StaffsDataService')) {
			$userBaseClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($this->_isU19NationalTeam) {
				$reserveTrainer = StaffsDataService::getActiveStaffForCoTrainerBonus($this->_websoccer, $this->_db, $userBaseClubId);
			}
			if (!$reserveTrainer) {
				$reserveTrainer = StaffsDataService::getActiveReserveTrainer($this->_websoccer, $this->_db, $clubId);
			}
			// Fallback: on some installations staff is attached to professional club id.
			if (!$reserveTrainer && $userClubId > 0 && $userClubId !== (int) $clubId) {
				$reserveTrainer = StaffsDataService::getActiveReserveTrainer($this->_websoccer, $this->_db, $userClubId);
			}
			if (!$reserveTrainer && $this->_isU19NationalTeam && $userBaseClubId > 0) {
				$reserveTrainer = StaffsDataService::getActiveStaffForCoTrainerBonus($this->_websoccer, $this->_db, $userBaseClubId);
			}
		}
		if ($this->_isU19NationalTeam && !$reserveTrainer) {
			// U19 should always offer trainer-control toggle in UI.
			$reserveTrainer = array('id' => 0, 'position' => 'co_trainer', 'strength' => 60, 'tactics' => 60, 'experience' => 60);
		}

		$previewOpponentAnalysis = NULL;
		if (!$this->_nationalteam && class_exists('MatchOpponentScoutingAnalysisService')) {
			$previewOpponentAnalysis = MatchOpponentScoutingAnalysisService::buildForUserMatch(
				$this->_i18n,
				$this->_websoccer,
				$this->_db,
				$matchinfo,
				array('mode' => MatchOpponentScoutingAnalysisService::MODE_FORMATION)
			);
		}

		$tacticConfidenceRecommendations = NULL;
		if (!$this->_nationalteam && $clubId > 0 && class_exists('PlayerConfidenceService')) {
			$tacticConfidenceRecommendations = PlayerConfidenceService::getTacticStaffRecommendations(
				$this->_db,
				$clubId,
				$this->_i18n
			);
		}

		// Enrich next-match block with team logos and explicit "lineup set" status for this match.
		$lineupSetForMatch = false;
		$lineupAutoForMatch = false;
		$matchIdForStatus = isset($matchinfo['match_id']) ? (int) $matchinfo['match_id'] : 0;
		if ($matchIdForStatus > 0 && $clubId > 0) {
			$explicitMatchFormation = FormationDataService::getFormationByTeamId($this->_websoccer, $this->_db, $clubId, $matchIdForStatus);
			$lineupAutoForMatch = (count($explicitMatchFormation) && isset($explicitMatchFormation['trainer_control']) && (int) $explicitMatchFormation['trainer_control'] === 1);
			$lineupSetForMatch = (count($explicitMatchFormation) && (FormationDataService::hasAnyStarter($explicitMatchFormation) || $lineupAutoForMatch));
		}
		// Same reserve/U19 fallback for the single selected match.
		if (!$lineupSetForMatch && ($this->_isReserveTeam || $this->_isU19NationalTeam) && $clubId > 0) {
			$lineupAutoForMatch = (FormationDataService::getLastTrainerControlForVerein($this->_db, $clubId, $matchIdForStatus) === 1);
			if ($lineupAutoForMatch) {
				$lineupSetForMatch = true;
			}
		}
		if (isset($matchinfo['match_home_id']) && (int) $matchinfo['match_home_id'] > 0) {
			$homeTeam = TeamsDataService::getTeamById($this->_websoccer, $this->_db, (int) $matchinfo['match_home_id']);
			$matchinfo['match_home_logo'] = isset($homeTeam['team_logo']) ? (string) $homeTeam['team_logo'] : '';
		} else {
			$matchinfo['match_home_logo'] = '';
		}
		if (isset($matchinfo['match_guest_id']) && (int) $matchinfo['match_guest_id'] > 0) {
			$guestTeam = TeamsDataService::getTeamById($this->_websoccer, $this->_db, (int) $matchinfo['match_guest_id']);
			$matchinfo['match_guest_logo'] = isset($guestTeam['team_logo']) ? (string) $guestTeam['team_logo'] : '';
		} else {
			$matchinfo['match_guest_logo'] = '';
		}
		$matchinfo['lineup_set_for_match'] = $lineupSetForMatch;
		$matchinfo['lineup_auto_for_match'] = $lineupAutoForMatch;

		if (($this->_isReserveTeam || $this->_isU19NationalTeam) && $clubId > 0
			&& (int) ($formation['trainer_control'] ?? 0) === 1
			&& FormationDataService::countFormationStarters($formation) < 11) {
			FormationDataService::applyCoachAutomatedLineupToFormation(
				$formation,
				$this->_websoccer,
				$this->_db,
				$clubId,
				$playersById,
				$this->_nationalteam,
				(isset($matchinfo['match_type']) && $matchinfo['match_type'] == 'cup'),
				false
			);
		}

		if (($this->_isReserveTeam || $this->_isU19NationalTeam) && $matchIdForStatus > 0 && $clubId > 0
			&& (int) ($formation['trainer_control'] ?? 0) === 1
			&& class_exists('TrainerFormationAutoService')) {
			TrainerFormationAutoService::ensureSeniorMatch(
				$this->_websoccer,
				$this->_db,
				$clubId,
				$matchIdForStatus,
				$this->_isReserveTeam,
				$this->_isU19NationalTeam,
				$this->_i18n,
				$formation
			);
			if (!$lineupSetForMatch) {
				$refreshed = FormationDataService::getFormationByTeamId($this->_websoccer, $this->_db, $clubId, $matchIdForStatus);
				$lineupAutoForMatch = (count($refreshed) && isset($refreshed['trainer_control']) && (int) $refreshed['trainer_control'] === 1);
				$lineupSetForMatch = (count($refreshed) && (FormationDataService::hasAnyStarter($refreshed) || $lineupAutoForMatch));
				$matchinfo['lineup_set_for_match'] = $lineupSetForMatch;
				$matchinfo['lineup_auto_for_match'] = $lineupAutoForMatch;
			}
		}

		$liveInterventionTemplates = array();
		if ($clubId > 0 && class_exists('FormationDataService')) {
			$liveInterventionTemplates = FormationDataService::listLiveInterventionTemplates($this->_db, $clubId);
		}

		$workspaceContext = $this->_websoccer->getContextParameters();
        $workspaceSaved = !empty($workspaceContext['formation_workspace_saved']);
        $lineupIsDraft = (bool) $this->_websoccer->getRequestParameter('templateid')
            || (!$workspaceSaved && empty($formation['id']))
            || ($currentMatchId > 0 && empty($matchinfo['lineup_set_for_match']))
            || ($this->_websoccer->getRequestParameter('action') === 'save-formation' && !$workspaceSaved)
            || count($lineupLoadWarnings) > 0;
        require_once __DIR__.'/../services/TacticsV2View.class.php';
        $tacticsPayload=FormationDataService::hasFormationColumn($this->_db,'tactics_v2')
            ? TacticsV2View::payload($formation,$players??array(),$this->_websoccer->getRequestParameter('tactics_v2')) : '';
        return array('tacticsPresentation'=>TacticsV2View::formationPresentation($this->_db,(int)$clubId,(bool)$this->_nationalteam,(bool)$this->_isReserveTeam),'tacticsV2Payload'=>$tacticsPayload,'lineupIsDraft' => $lineupIsDraft, 'formationSlots' => FormationWorkspaceService::getSlots($formation['formation_preset'] ?? ''), 'lineupLoadWarnings' => $lineupLoadWarnings, 'nextMatches' => $nextMatches,
				'isStandaloneWorkspace' => $isStandaloneWorkspace,
				'next_match' => $matchinfo,
				'previous_matches' => ((isset($matchinfo['match_id']) && (int) $matchinfo['match_id'] > 0)
					? MatchesDataService::getPreviousMatches($matchinfo, $this->_websoccer, $this->_db)
					: array()),
				'players' => $players,
				'formation' => $formation,
				'setup' => $setup,
				'tacticalPresets' => $tacticalPresets,
				'cornerAttackKeys' => class_exists('CornerTacticService') ? CornerTacticService::getAttackKeys() : array(),
				'cornerDefendKeys' => class_exists('CornerTacticService') ? CornerTacticService::getDefendKeys() : array(),
				'tacticDefKeys' => TacticalSystemService::getDefTacticKeys(),
				'tacticMidKeys' => TacticalSystemService::getMidTacticKeys(),
				'tacticAttKeys' => TacticalSystemService::getAttTacticKeys(),
				'isReserveFormationPage' => $this->_isReserveTeam,
				'isTrainerAutomationFormationPage' => ($this->_isReserveTeam || $this->_isU19NationalTeam),
				'reserveTrainerAvailable' => $reserveTrainer,
				'captain_id' => TeamsDataService::getTeamCaptainIdOfTeam($this->_websoccer, $this->_db, $clubId),
				'previewOpponentAnalysis' => $previewOpponentAnalysis,
				'tacticConfidenceRecommendations' => $tacticConfidenceRecommendations,
				'live_intervention_templates' => $liveInterventionTemplates);
	}

	protected function getFormationSetup($formation) {

		// default setup
		$setup = array('defense' => 4,
						'dm' => 1,
						'midfield' => 3,
						'om' => 1,
						'striker' => 1,
						'outsideforward' => 0);

		$presetReq = $this->_websoccer->getRequestParameter('formation_preset');
		if ($presetReq !== NULL && strlen($presetReq) && TacticalSystemService::isValidPreset($presetReq)) {
			$setupParts = explode('-', TacticalSystemService::setupForPreset($presetReq));
			$setup['defense'] = (int) $setupParts[0];
			$setup['dm'] = (int) $setupParts[1];
			$setup['midfield'] = (int) $setupParts[2];
			$setup['om'] = (int) $setupParts[3];
			$setup['striker'] = (int) $setupParts[4];
			$setup['outsideforward'] = isset($setupParts[5]) ? (int) $setupParts[5] : 0;

		} elseif ($this->_websoccer->getRequestParameter('formation_defense') !== NULL) {
			$setup['defense'] = (int) $this->_websoccer->getRequestParameter('formation_defense');
			$setup['dm'] = (int) $this->_websoccer->getRequestParameter('formation_defensemidfield');
			$setup['midfield'] = (int) $this->_websoccer->getRequestParameter('formation_midfield');
			$setup['om'] = (int) $this->_websoccer->getRequestParameter('formation_offensivemidfield');
			$setup['striker'] = (int) $this->_websoccer->getRequestParameter('formation_forward');
			$setup['outsideforward'] = (int) $this->_websoccer->getRequestParameter('formation_outsideforward');

			// override by request when page is re-loaded after submitting the main form
		} elseif ($this->_websoccer->getRequestParameter('setup') !== NULL) {

			$setupParts = explode('-', $this->_websoccer->getRequestParameter('setup'));

			$setup['defense'] = (int) $setupParts[0];
			$setup['dm'] = (int) $setupParts[1];
			$setup['midfield'] = (int) $setupParts[2];
			$setup['om'] = (int) $setupParts[3];
			$setup['striker'] = (int) $setupParts[4];
			$setup['outsideforward'] = (int) $setupParts[5];

			// override by previously saved formation
		} else if (isset($formation['setup']) && strlen($formation['setup'])) {
			$setupParts = explode('-', $formation['setup']);

			$setup['defense'] = (int) $setupParts[0];
			$setup['dm'] = (int) $setupParts[1];
			$setup['midfield'] = (int) $setupParts[2];
			$setup['om'] = (int) $setupParts[3];
			$setup['striker'] = (int) $setupParts[4];

			// check number of elements due to backwards compatibility
			if (count($setupParts) > 5) {
				$setup['outsideforward'] = (int) $setupParts[5];
			} else {
				$setup['outsideforward'] = 0;
			}

		} elseif (isset($formation['formation_preset']) && strlen($formation['formation_preset'])
				&& TacticalSystemService::isValidPreset($formation['formation_preset'])) {
			$setupParts = explode('-', TacticalSystemService::setupForPreset($formation['formation_preset']));
			$setup['defense'] = (int) $setupParts[0];
			$setup['dm'] = (int) $setupParts[1];
			$setup['midfield'] = (int) $setupParts[2];
			$setup['om'] = (int) $setupParts[3];
			$setup['striker'] = (int) $setupParts[4];
			$setup['outsideforward'] = isset($setupParts[5]) ? (int) $setupParts[5] : 0;
		}

		// alter setup if invalid
		$altered = FALSE;
		while (($noOfPlayers = $setup['defense'] + $setup['dm'] + $setup['midfield'] + $setup['om'] + $setup['striker'] + $setup['outsideforward']) != 10) {

			// reduce players
			if ($noOfPlayers > 10) {

				if ($setup['striker'] > 1) {
					$setup['striker'] = $setup['striker'] - 1;
				} elseif ($setup['outsideforward'] > 1) {
					$setup['outsideforward'] = 0;
				} elseif ($setup['om'] > 1) {
					$setup['om'] = $setup['om'] - 1;
				} elseif ($setup['dm'] > 1) {
					$setup['dm'] = $setup['dm'] - 1;
				} elseif ($setup['midfield'] > 2) {
					$setup['midfield'] = $setup['midfield'] - 1;
				} else {
					$setup['defense'] = $setup['defense'] - 1;
				}

				// increase
			} else {

				if ($setup['defense'] < 4) {
					$setup['defense'] = $setup['defense'] + 1;
				} else if ($setup['midfield'] < 4) {
					$setup['midfield'] = $setup['midfield'] + 1;
				} else if ($setup['dm'] < 2) {
					$setup['dm'] = $setup['dm'] + 1;
				} else if ($setup['om'] < 2) {
					$setup['om'] = $setup['om'] + 1;
				} else {
					$setup['striker'] = $setup['striker'] + 1;
				}
			}

			$altered = TRUE;
		}

		if ($altered) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
					getMessage('formation_setup_altered_warn_title'),
					getMessage('formation_setup_altered_warn_details')));
		}

		return $setup;
	}

}

?>
