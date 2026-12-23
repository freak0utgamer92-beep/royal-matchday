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
 * Backing the formation form for a concrete youth match.
 */
class YouthMatchFormationModel implements IModel {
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

		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$staffMode=(new StaffCenterService($this->_db,$this->_websoccer))->youthLineupMode((int)$clubId);
		$previewRequested=$staffMode==='recommend' && $this->_websoccer->getRequestParameter('staff_youth_preview')==='1';

		// upcoming youth matches for dropdown (same UX as professional formation page)
		YouthMatchesDataService::ensureYouthMatchTacticalSchema($this->_db);
		$nextMatches = array();
		if ($clubId > 0) {
			$limit = 5;
			try {
				$limit = (int) getConfig('formation_max_next_matches');
			} catch (Throwable $e) {
				$limit = 5;
			}
			if ($limit < 1) {
				$limit = 5;
			}
			$columns = array();
			$columns['M.id'] = 'match_id';
			$columns['M.matchdate'] = 'match_date';
			$columns['HOME.id'] = 'match_home_id';
			$columns['HOME.name'] = 'match_home_name';
			$columns['HOME.bild'] = 'match_home_logo';
			$columns['GUEST.id'] = 'match_guest_id';
			$columns['GUEST.name'] = 'match_guest_name';
			$columns['GUEST.bild'] = 'match_guest_logo';
			$columns['M.home_trainer_control'] = 'home_trainer_control';
			$columns['M.guest_trainer_control'] = 'guest_trainer_control';
			$fromTable = 'youthmatch AS M';
			$fromTable .= ' INNER JOIN verein AS HOME ON HOME.id = M.home_team_id';
			$fromTable .= ' INNER JOIN verein AS GUEST ON GUEST.id = M.guest_team_id';
			$where = "(M.home_team_id = %d OR M.guest_team_id = %d) AND M.simulated != '1' AND M.matchdate > %d ORDER BY M.matchdate ASC, M.id ASC";
			$res = $this->_db->querySelect($columns, $fromTable, $where, array((int) $clubId, (int) $clubId, (int) getNowAsTimestamp()), $limit);
			while ($row = $res->fetch_array()) {
				// Append "U19" label consistently.
				if (class_exists('YouthPlayersDataService')) {
					if (isset($row['match_home_name'])) $row['match_home_name'] = YouthPlayersDataService::appendYouthTeamLabel($row['match_home_name']);
					if (isset($row['match_guest_name'])) $row['match_guest_name'] = YouthPlayersDataService::appendYouthTeamLabel($row['match_guest_name']);
				}
				$mid = (int) ($row['match_id'] ?? 0);
				$legacyAuto=$staffMode===null && YouthMatchesDataService::getLastYouthTrainerControlForTeam($this->_db,(int)$clubId,$mid)===1;
				if ($mid > 0 && class_exists('TrainerFormationAutoService') && ($legacyAuto || $staffMode==='auto')) {
					TrainerFormationAutoService::ensureYouthMatch($this->_websoccer, $this->_db, (int) $clubId, $mid, $this->_i18n);
					$refRes = $this->_db->querySelect(
						'home_trainer_control, guest_trainer_control',
						'youthmatch',
						'id = %d',
						$mid,
						1
					);
					$refRow = $refRes->fetch_array();
					$refRes->free();
					if ($refRow) {
						$row['home_trainer_control'] = (int) ($refRow['home_trainer_control'] ?? 0);
						$row['guest_trainer_control'] = (int) ($refRow['guest_trainer_control'] ?? 0);
					}
				}
				$isHome = ((int) ($row['match_home_id'] ?? 0) === (int) $clubId);
				$tc = $isHome ? (int) ($row['home_trainer_control'] ?? 0) : (int) ($row['guest_trainer_control'] ?? 0);
				$hasLineup = false;
				$auto = ($tc === 1);
				if (!$auto) {
					$auto = $legacyAuto;
				}
				if ($auto) {
					$hasLineup = true;
				} elseif ($mid > 0) {
					// any starter row exists?
					$c = $this->_db->querySelect('COUNT(*) AS cnt', 'youthmatch_player', 'match_id = %d AND team_id = %d AND state != \'Ersatzbank\'', array($mid, (int) $clubId), 1);
					$starter = $c->fetch_array();
					$c->free();
					$hasLineup = ($starter && (int) ($starter['cnt'] ?? 0) > 0);
				}
				$row['lineup_set_for_match'] = $hasLineup;
				$row['lineup_auto_for_match'] = $auto;
				$nextMatches[] = $row;
			}
			$res->free();
		}

		// selected match
		$matchIdReq = (int) $this->_websoccer->getRequestParameter("matchid");
		if ($matchIdReq < 1 && count($nextMatches)) {
			$matchIdReq = (int) ($nextMatches[0]['match_id'] ?? 0);
		}
		$matchinfo = YouthMatchesDataService::getYouthMatchinfoById(
			$this->_websoccer,
			$this->_db,
			$this->_i18n,
			$matchIdReq
		);

		// logos for next-match card
		if (isset($matchinfo['home_team_id']) && (int) $matchinfo['home_team_id'] > 0) {
			$home = TeamsDataService::getTeamById($this->_websoccer, $this->_db, (int) $matchinfo['home_team_id']);
			$matchinfo['match_home_logo'] = isset($home['team_logo']) ? (string) $home['team_logo'] : '';
		} else {
			$matchinfo['match_home_logo'] = '';
		}
		if (isset($matchinfo['guest_team_id']) && (int) $matchinfo['guest_team_id'] > 0) {
			$guest = TeamsDataService::getTeamById($this->_websoccer, $this->_db, (int) $matchinfo['guest_team_id']);
			$matchinfo['match_guest_logo'] = isset($guest['team_logo']) ? (string) $guest['team_logo'] : '';
		} else {
			$matchinfo['match_guest_logo'] = '';
		}

		// lineup status for selected match (manual XI or auto coach)
		$isHomeTeam = ((int) ($matchinfo["home_team_id"] ?? 0) === (int) $clubId);
		$tcNow = $isHomeTeam ? (int) ($matchinfo['home_trainer_control'] ?? 0) : (int) ($matchinfo['guest_trainer_control'] ?? 0);
		$autoNow = ($tcNow === 1);
		if (!$autoNow && $staffMode===null) {
			$autoNow = (YouthMatchesDataService::getLastYouthTrainerControlForTeam($this->_db, (int) $clubId, (int) $matchIdReq) === 1);
		}
		$hasLineupNow = $autoNow;
		if (!$hasLineupNow && $matchIdReq > 0) {
			$c = $this->_db->querySelect('COUNT(*) AS cnt', 'youthmatch_player', 'match_id = %d AND team_id = %d AND state != \'Ersatzbank\'', array((int) $matchIdReq, (int) $clubId), 1);
			$starter = $c->fetch_array();
			$c->free();
			$hasLineupNow = ($starter && (int) ($starter['cnt'] ?? 0) > 0);
		}
		$matchinfo['lineup_set_for_match'] = $hasLineupNow;
		$matchinfo['lineup_auto_for_match'] = $autoNow;

		// check if home or guest team (or else it is an invalid match)
		if ($matchinfo["home_team_id"] == $clubId) {
			$teamPrefix = "home";
		} elseif ($matchinfo["guest_team_id"] == $clubId) {
			$teamPrefix = "guest";
		} else {
			// ID has been entered manually, hence message not important
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		// check if expired
		if ($matchinfo["matchdate"] <= getNowAsTimestamp() || $matchinfo["simulated"]) {
			throw new Exception(getMessage("youthformation_err_matchexpired"));
		}

		// get team players
		$players = null;
		if ($clubId > 0) {
			$players = YouthPlayersDataService::getYouthPlayersOfTeamByPosition($this->_websoccer, $this->_db, $clubId, "DESC");
            if (isset($matchinfo['international_phase'])) {
                require_once __DIR__.'/../services/YouthInternationalCompetition.class.php';
                $approved=YouthInternationalCompetition::playerIds($this->_db,(int)$matchinfo['youth_saison_id'],(int)$clubId);
                $players=array_values(array_filter($players,static fn($player)=>isset($approved[(int)$player['id']])));
            }
			TrainingPhysicalService::annotate($this->_db, $players, true, (int) ($matchinfo["matchdate"] ?? 0));
		}

		// get previously saved formation and tactic
		$formation = $this->_getFormation($teamPrefix, $matchinfo);
		$templateId = (int) $this->_websoccer->getRequestParameter('templateid');
		if ($templateId > 0 && class_exists('FormationDataService')) {
			// Only allow youth templates on youth page.
			$templateMetaRes = $this->_db->querySelect('templatename', 'aufstellung', 'id = %d AND verein_id = %d', array($templateId, (int) $clubId), 1);
			$templateMeta = $templateMetaRes->fetch_array();
			$templateMetaRes->free();
			$tname = isset($templateMeta['templatename']) ? (string) $templateMeta['templatename'] : '';
			if (strpos($tname, 'y:') === 0) {
				$templateFormation = FormationDataService::getFormationByTemplateId($this->_websoccer, $this->_db, (int) $clubId, $templateId);
				if (count($templateFormation)) {
					$formation = array_merge($formation, $templateFormation);
				}
			}
		}

		$eligibleById = array();
		if (is_array($players)) {
			foreach ($players as $posPlayers) {
				if (!is_array($posPlayers)) {
					continue;
				}
				foreach ($posPlayers as $p) {
					$pid = (int) ($p['id'] ?? 0);
					if ($pid < 1) {
						continue;
					}
					if (class_exists('YouthPlayersDataService')) {
						YouthPlayersDataService::normalizeYouthPlayerRowForSquadUi($this->_db, $p);
					}
					$inj = (int) ($p['verletzt'] ?? $p['matches_injured'] ?? 0);
					$blk = (int) ($p['gesperrt'] ?? $p['matches_blocked'] ?? 0);
					$p['matches_injured'] = $inj;
					$p['matches_blocked'] = $blk;
					if ($inj > 0 || $blk > 0) {
						continue;
					}
					if (!isset($p['strength']) && isset($p['w_staerke'])) {
						$p['strength'] = (int) $p['w_staerke'];
					}
					$eligibleById[$pid] = $p;
				}
			}
		}
		$isIneligible = function ($pid) use ($eligibleById) {
			$pid = (int) $pid;
			return ($pid < 1 || !isset($eligibleById[$pid]));
		};
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$key = 'player' . $playerNo;
			if (isset($formation[$key]) && (int) $formation[$key] > 0 && $isIneligible($formation[$key])) {
				$formation[$key] = '';
				$formation[$key . '_pos'] = '';
			}
		}
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			$key = 'bench' . $benchNo;
			if (isset($formation[$key]) && (int) $formation[$key] > 0 && $isIneligible($formation[$key])) {
				$formation[$key] = '';
			}
		}
		$setupEarly = $this->getFormationSetup($formation);
		if (FormationDataService::countFormationStarters($formation) < 11 && count($eligibleById) >= 11) {
			FormationDataService::refillFormationEmptySlotsFromSquad(
				$formation,
				$this->_websoccer,
				$this->_db,
				$clubId,
				$eligibleById,
				$setupEarly,
				false,
				false
			);
		}

		// if trainer control is active and no manual lineup exists yet, let the youth coach prefill a formation
		if (isset($formation['trainer_control']) && (int) $formation['trainer_control'] === 1) {
			$starterCount = 0;
			for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
				if (!empty($formation['player' . $playerNo])) {
					$starterCount++;
				}
			}
			if ($starterCount < 11) {
				$this->applyYouthCoachFormationToRequest($formation, $clubId, $matchinfo);
			}
		}

		$matchIdAuto = (int) ($matchinfo['id'] ?? $matchinfo['match_id'] ?? 0);
		if ($matchIdAuto > 0 && (int) ($formation['trainer_control'] ?? 0) === 1 && class_exists('TrainerFormationAutoService')) {
			TrainerFormationAutoService::ensureYouthMatch($this->_websoccer, $this->_db, (int) $clubId, $matchIdAuto, $this->_i18n, $formation);
		}

		// override by request parameters
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			if ($this->_websoccer->getRequestParameter("bench" . $benchNo)) {
				$formation["bench" . $benchNo] = $this->_websoccer->getRequestParameter("bench" . $benchNo);
			} else if (!isset($formation["bench" . $benchNo])) {
				$formation["bench" . $benchNo] = "";
			}
		}

		$staffPreview=false;
		if ($previewRequested) {
			$controller=new SaveYouthFormationController($this->_i18n,$this->_websoccer,$this->_db);
			$proposal=$controller->previewCoachLineup($formation,(int)$clubId,$matchinfo);
			if ($proposal!==null) {
				$formation=$proposal;
				$staffPreview=true;
			}
		}
		$setup = $this->getFormationSetup($formation);

		$tacticKeys = array(
			'tactic_def' => 'deep_line',
			'tactic_mid' => 'short_passing',
			'tactic_att' => 'wings'
		);
		foreach ($tacticKeys as $tk => $defaultVal) {
			if ($this->_websoccer->getRequestParameter($tk) !== NULL && strlen((string) $this->_websoccer->getRequestParameter($tk))) {
				$formation[$tk] = $this->_websoccer->getRequestParameter($tk);
			} elseif (!isset($formation[$tk]) || !strlen((string) $formation[$tk])) {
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
			} elseif (!isset($formation[$pk])) {
				$formation[$pk] = 1;
			} else {
				$formation[$pk] = TacticalSystemService::normalizePressing($formation[$pk]);
			}
		}

		if ($this->_websoccer->getRequestParameter('offensive') !== NULL && strlen((string) $this->_websoccer->getRequestParameter('offensive'))) {
			$formation['offensive'] = (int) $this->_websoccer->getRequestParameter('offensive');
		} elseif (!isset($formation['offensive'])) {
			$formation['offensive'] = 60;
		}

		if ($this->_websoccer->getRequestParameter('freekickplayer') !== NULL) {
			$formation['freekickplayer'] = $this->_websoccer->getRequestParameter('freekickplayer');
		} elseif (!isset($formation['freekickplayer'])) {
			$formation['freekickplayer'] = '';
		}

		if (!isset($formation['formation_preset'])) {
			$formation['formation_preset'] = '';
		}
		if ($this->_websoccer->getRequestParameter('formation_preset') !== NULL && strlen((string) $this->_websoccer->getRequestParameter('formation_preset'))) {
			$formation['formation_preset'] = $this->_websoccer->getRequestParameter('formation_preset');
		}
		$legacy = TacticalSystemService::deriveLegacyFlags($formation['tactic_mid'], $formation['tactic_att']);
		$formation['longpasses'] = $legacy['longpasses'];
		$formation['counterattacks'] = $legacy['counterattacks'];

		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			// set player from request
			if ($this->_websoccer->getRequestParameter("player" . $playerNo)) {
				$formation["player" . $playerNo] = $this->_websoccer->getRequestParameter("player" . $playerNo);
				$formation["player" . $playerNo . "_pos"] = $this->_websoccer->getRequestParameter("player" . $playerNo . "_pos");

				// set to 0 if no previous formation is available
			} else if (!isset($formation["player" . $playerNo])) {
				$formation["player" . $playerNo] = "";
				$formation["player" . $playerNo . "_pos"] = "";
			}
		}

		// Preselect (same UX as professional formation). Youth has no freshness/satisfaction attributes,
		// so all criteria map to "strongest" by strength.
		$criteria = $this->_websoccer->getRequestParameter('preselect');
		if ($criteria !== NULL && strlen((string) $criteria)) {
			if ((int) ($formation['trainer_control'] ?? 0) === 1 && count($eligibleById) >= 11) {
				FormationDataService::applyCoachAutomatedLineupToFormation(
					$formation,
					$this->_websoccer,
					$this->_db,
					$clubId,
					$eligibleById,
					false,
					false,
					true
				);
			} else {
				$proposedPlayers = $this->getYouthFormationProposalForTeamId(
					$clubId,
					$setup['defense'],
					$setup['dm'],
					$setup['midfield'],
					$setup['om'],
					$setup['striker'],
					$setup['outsideforward'],
					'strength',
					'DESC'
				);
				for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
					$idx = $playerNo - 1;
					if (isset($proposedPlayers[$idx])) {
						$formation['player' . $playerNo] = $proposedPlayers[$idx]['id'];
						$formation['player' . $playerNo . '_pos'] = $proposedPlayers[$idx]['position'];
					}
				}
			}
			$usedIds = array();
			for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
				$pid = (int) ($formation['player' . $playerNo] ?? 0);
				if ($pid > 0) {
					$usedIds[$pid] = true;
				}
			}
			$benchCandidates = array();
			foreach ($eligibleById as $pid => $prow) {
				$benchCandidates[] = array(
					'id' => (int) $pid,
					'strength' => (int) ($prow['strength'] ?? $prow['w_staerke'] ?? 0),
				);
			}
			usort($benchCandidates, function ($a, $b) {
				return ((int) $b['strength']) <=> ((int) $a['strength']);
			});
			for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
				$formation['bench' . $benchNo] = '';
			}
			$benchNo = 1;
			foreach ($benchCandidates as $cand) {
				if ($benchNo > 9) {
					break;
				}
				$pid = (int) $cand['id'];
				if ($pid < 1 || isset($usedIds[$pid])) {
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
		}

		$tacticalPresets = array();
		foreach (TacticalSystemService::getPresetSetups() as $presetId => $setupStr) {
			$tacticalPresets[] = array(
				'id' => $presetId,
				'setup' => $setupStr,
				'slots' => implode(',', TacticalSystemService::getSlotPositionCodesForPreset($presetId))
			);
		}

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

        require_once __DIR__.'/../services/TacticsV2View.class.php';
        $formation['tactics_v2']=$staffPreview ? null : ($matchinfo[$teamPrefix.'_tactics_v2']??($formation['tactics_v2']??null));
        $tacticsPayload=FormationDataService::hasFormationColumn($this->_db,'tactics_v2')?TacticsV2View::payload($formation,$players,$this->_websoccer->getRequestParameter('tactics_v2')):'';
		return array('tacticsV2Payload'=>$tacticsPayload,
		    'staffYouthPreview'=>$staffPreview,'staffYouthPreviewRequested'=>$previewRequested,
		    'lineupIsDraft'=>$staffPreview,
			'formationSlots'=>FormationWorkspaceService::getSlots($formation['formation_preset']??''),
			"matchinfo"  => $matchinfo,
			"nextMatches" => $nextMatches,
			"next_match" => $matchinfo + [
				'match_id'=>(int)$matchinfo['id'],
				'match_date'=>$matchinfo['matchdate'],
				'match_home_id'=>$matchinfo['home_team_id'],
				'match_guest_id'=>$matchinfo['guest_team_id'],
				'match_home_name'=>$matchinfo['home_team_name'],
				'match_guest_name'=>$matchinfo['guest_team_name'],
			],
			"players" => $players,
			"formation" => $formation,
			"setup" => $setup,
			"tacticalPresets" => $tacticalPresets,
			"tacticDefKeys" => TacticalSystemService::getDefTacticKeys(),
			"tacticMidKeys" => TacticalSystemService::getMidTacticKeys(),
			"tacticAttKeys" => TacticalSystemService::getAttTacticKeys(),
			"isYouthFormationPage" => TRUE,
			"youthTrainerAvailable" => (class_exists('StaffsDataService') && StaffsDataService::getActiveYouthTrainer($this->_websoccer, $this->_db, $clubId)),
			"youthFormation" => TRUE
		);
	}

	private function getFormationSetup($formation) {

		// default setup
		$setup = array("defense" => 4,
						"dm" => 1,
						"midfield" => 3,
						"om" => 1,
						"striker" => 1,
						"outsideforward" => 0);

		$presetReq = $this->_websoccer->getRequestParameter('formation_preset');
		if ($presetReq !== NULL && strlen((string) $presetReq) && TacticalSystemService::isValidPreset($presetReq)) {
			$setupParts = explode("-", TacticalSystemService::setupForPreset($presetReq));
			$setup["defense"] = (int) $setupParts[0];
			$setup["dm"] = (int) $setupParts[1];
			$setup["midfield"] = (int) $setupParts[2];
			$setup["om"] = (int) $setupParts[3];
			$setup["striker"] = (int) $setupParts[4];
			$setup["outsideforward"] = isset($setupParts[5]) ? (int) $setupParts[5] : 0;
			return $setup;
		}

		// override by user input
		if ($this->_websoccer->getRequestParameter("formation_defense") !== NULL) {
			$setup["defense"] = (int) $this->_websoccer->getRequestParameter("formation_defense");
			$setup["dm"] = (int) $this->_websoccer->getRequestParameter("formation_defensemidfield");
			$setup["midfield"] = (int) $this->_websoccer->getRequestParameter("formation_midfield");
			$setup["om"] = (int) $this->_websoccer->getRequestParameter("formation_offensivemidfield");
			$setup["striker"] = (int) $this->_websoccer->getRequestParameter("formation_forward");
			$setup["outsideforward"] = (int) $this->_websoccer->getRequestParameter("formation_outsideforward");

			// override by request when page is re-loaded after submitting the main form
		} elseif ($this->_websoccer->getRequestParameter("setup") !== NULL) {

			$setupParts = explode("-", $this->_websoccer->getRequestParameter("setup"));

			$setup["defense"] = (int) $setupParts[0];
			$setup["dm"] = (int) $setupParts[1];
			$setup["midfield"] = (int) $setupParts[2];
			$setup["om"] = (int) $setupParts[3];
			$setup["striker"] = (int) $setupParts[4];
			$setup["outsideforward"] = isset($setupParts[5]) ? (int) $setupParts[5] : 0;

			// override by previously saved formation
		} else if (isset($formation["setup"]) && strlen($formation["setup"])) {
			$setupParts = explode("-", $formation["setup"]);

			$setup["defense"] = (int) $setupParts[0];
			$setup["dm"] = (int) $setupParts[1];
			$setup["midfield"] = (int) $setupParts[2];
			$setup["om"] = (int) $setupParts[3];
			$setup["striker"] = (int) $setupParts[4];
			$setup["outsideforward"] = isset($setupParts[5]) ? (int) $setupParts[5] : 0;
		}

		// alter setup if invalid
		$altered = FALSE;
		while (($noOfPlayers = $setup["defense"] + $setup["dm"] + $setup["midfield"] + $setup["om"] + $setup["striker"] + $setup["outsideforward"]) != 10) {

			// reduce players
			if ($noOfPlayers > 10) {

				if ($setup["striker"] > 1) {
					$setup["striker"] = $setup["striker"] - 1;
				} elseif ($setup["outsideforward"] > 1) {
					$setup["outsideforward"] = 0;
				} elseif ($setup["om"] > 1) {
					$setup["om"] = $setup["om"] - 1;
				} elseif ($setup["dm"] > 1) {
					$setup["dm"] = $setup["dm"] - 1;
				} elseif ($setup["midfield"] > 2) {
					$setup["midfield"] = $setup["midfield"] - 1;
				} else {
					$setup["defense"] = $setup["defense"] - 1;
				}

				// increase
			} else {

				if ($setup["defense"] < 4) {
					$setup["defense"] = $setup["defense"] + 1;
				} else if ($setup["midfield"] < 4) {
					$setup["midfield"] = $setup["midfield"] + 1;
				} else if ($setup["dm"] < 2) {
					$setup["dm"] = $setup["dm"] + 1;
				} else if ($setup["om"] < 2) {
					$setup["om"] = $setup["om"] + 1;
				} else {
					$setup["striker"] = $setup["striker"] + 1;
				}
			}

			$altered = TRUE;
		}

		if ($altered) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
					getMessage("formation_setup_altered_warn_title"),
					getMessage("formation_setup_altered_warn_details")));
		}

		return $setup;
	}

	private function applyYouthCoachFormationToRequest(array &$formation, $teamId, $matchinfo) {
		$trainingLeave = TrainingPhysicalService::leave($this->_db, true, (int) ($matchinfo['matchdate'] ?? 0));
		if (!class_exists('StaffsDataService')) {
			return;
		}

		$trainer = StaffsDataService::getActiveYouthTrainer($this->_websoccer, $this->_db, $teamId);
		if (!$trainer) {
			return;
		}

		$tactics = isset($trainer['tactics']) ? (int) $trainer['tactics'] : 50;
		$strength = isset($trainer['strength']) ? (int) $trainer['strength'] : 50;
		$preset = ($tactics >= 70) ? 'f433' : (($tactics <= 35) ? 'f541' : 'f442');
		if ($strength < 45 && mt_rand(1, 100) <= 25) {
			$preset = 'f361';
		}
		$setup = TacticalSystemService::setupForPreset($preset);
		$parts = array_map('intval', explode('-', $setup));
		$def = isset($parts[0]) ? $parts[0] : 4;
		$dm = isset($parts[1]) ? $parts[1] : 0;
		$mid = isset($parts[2]) ? $parts[2] : 0;
		$om = isset($parts[3]) ? $parts[3] : 0;
		$st = isset($parts[4]) ? $parts[4] : 0;
		$of = isset($parts[5]) ? $parts[5] : 0;

		$formation['formation_preset'] = $preset;
		$formation['setup'] = $setup;
		$setupArray = array(
			'defense' => $def,
			'dm' => $dm,
			'midfield' => $mid,
			'om' => $om,
			'striker' => $st,
			'outsideforward' => $of,
		);

		$rows = array();
		$res = $this->_db->querySelect(
			'*',
			'youthplayer',
			'team_id = %d ORDER BY strength DESC',
			(int) $teamId
		);
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();

		$eligibleById = array();
		$usedIds = array();
		foreach ($rows as $r) {
			$pid = (int) ($r['id'] ?? 0);
			if ($pid < 1) {
				continue;
			}
			if (class_exists('YouthPlayersDataService')) {
				YouthPlayersDataService::normalizeYouthPlayerRowForSquadUi($this->_db, $r);
			}
			$inj = (int) ($r['verletzt'] ?? $r['matches_injured'] ?? 0);
			$blk = isset($trainingLeave[$pid]) ? 1 : (int) ($r['gesperrt'] ?? $r['matches_blocked'] ?? 0);
			$r['matches_injured'] = $inj;
			$r['matches_blocked'] = $blk;
			if ($inj > 0 || $blk > 0) {
				continue;
			}
			if (!isset($r['strength']) && isset($r['w_staerke'])) {
				$r['strength'] = (int) $r['w_staerke'];
			}
			$eligibleById[$pid] = $r;
		}

		FormationDataService::applyCoachAutomatedLineupToFormation(
			$formation,
			$this->_websoccer,
			$this->_db,
			$teamId,
			$eligibleById,
			false,
			false,
			true
		);

		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($formation['player' . $i] ?? 0);
			if ($pid > 0) {
				$usedIds[$pid] = true;
			}
		}

		$benchIdx = 0;
		$allIds = array_keys($eligibleById);
		for ($b = 1; $b <= 9; $b++) {
			$formation['bench' . $b] = '';
			while ($benchIdx < count($allIds)) {
				$cand = (int) $allIds[$benchIdx++];
				if (!isset($usedIds[$cand])) {
					$formation['bench' . $b] = $cand;
					$usedIds[$cand] = true;
					break;
				}
			}
		}

		$playersByIdForSubs = array();
		foreach ($rows as $r) {
			$rid = (int) ($r['id'] ?? 0);
			if ($rid > 0) {
				$playersByIdForSubs[$rid] = $r;
			}
		}
		FormationDataService::applyTrainerSubstitutionProposal($formation, $playersByIdForSubs, true);
		$formation['formation_preset'] = $preset;
		$formation['setup'] = $setup;
		$formation['offensive'] = max(25, min(80, (int) round(($strength * 0.55) + ($tactics * 0.45))));
		$formation['tactic_def'] = ($tactics <= 35) ? 'deep_line' : 'man_marking';
		$formation['tactic_mid'] = ($tactics >= 70) ? 'short_passing' : 'wing_play';
		$formation['tactic_att'] = ($tactics <= 35) ? 'counter' : 'wings';
		$press = ($tactics >= 70) ? 2 : (($tactics <= 35) ? 0 : 1);
		$formation['press_def'] = $press;
		$formation['press_mid'] = $press;
		$formation['press_att'] = $press;

		$strengthById = array();
		foreach ($rows as $r) {
			$rid = (int) ($r['id'] ?? 0);
			if ($rid > 0) {
				$strengthById[$rid] = isset($r['strength']) ? (int) $r['strength'] : 0;
			}
		}
		$freekick = 0;
		for ($i = 2; $i <= 11; $i++) {
			$pid = isset($formation['player' . $i]) ? (int) $formation['player' . $i] : 0;
			if ($pid <= 0) {
				continue;
			}
			$slot = isset($formation['player' . $i . '_pos']) ? (string) $formation['player' . $i . '_pos'] : '';
			if (in_array($slot, array('LM', 'RM', 'ZM', 'OM', 'DM', 'LS', 'MS', 'RS'), true)) {
				if ($freekick <= 0 || ($strengthById[$pid] ?? 0) > ($strengthById[$freekick] ?? 0)) {
					$freekick = $pid;
				}
			}
		}
		if ($freekick <= 0) {
			$freekick = isset($formation['player10']) ? (int) $formation['player10'] : 0;
		}
		if ($freekick <= 0) {
			for ($i = 2; $i <= 11; $i++) {
				$pid = isset($formation['player' . $i]) ? (int) $formation['player' . $i] : 0;
				if ($pid > 0) {
					$freekick = $pid;
					break;
				}
			}
		}
		$formation['freekickplayer'] = $freekick;
		$formation['corner_left_player'] = isset($formation['player2']) ? (int) $formation['player2'] : $formation['freekickplayer'];
		$formation['corner_right_player'] = isset($formation['player3']) ? (int) $formation['player3'] : $formation['freekickplayer'];
		$formation['freekick_left_player'] = isset($formation['player4']) ? (int) $formation['player4'] : $formation['freekickplayer'];
		$formation['freekick_right_player'] = isset($formation['player5']) ? (int) $formation['player5'] : $formation['freekickplayer'];
		$formation['penalty_player'] = isset($formation['player1']) ? (int) $formation['player1'] : $formation['freekickplayer'];
	}

	private function _getFormation($teamPrefix, $matchinfo) {
		$formation = array();

		// substitutions
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if ($this->_websoccer->getRequestParameter("sub" . $subNo ."_out")) {
				$formation["sub" . $subNo ."_out"] = $this->_websoccer->getRequestParameter("sub" . $subNo ."_out");
				$formation["sub" . $subNo ."_in"] = $this->_websoccer->getRequestParameter("sub" . $subNo ."_in");
				$formation["sub" . $subNo ."_minute"] = $this->_websoccer->getRequestParameter("sub" . $subNo ."_minute");
				$formation["sub" . $subNo ."_condition"] = $this->_websoccer->getRequestParameter("sub" . $subNo ."_condition");
				$formation["sub" . $subNo ."_position"] = $this->_websoccer->getRequestParameter("sub" . $subNo ."_position");
			} else {
				$formation["sub" . $subNo ."_out"] = $matchinfo[$teamPrefix . "_s" . $subNo ."_out"];
				$formation["sub" . $subNo ."_in"] = $matchinfo[$teamPrefix . "_s" . $subNo ."_in"];
				$formation["sub" . $subNo ."_minute"] = $matchinfo[$teamPrefix . "_s" . $subNo ."_minute"];
				$formation["sub" . $subNo ."_condition"] = $matchinfo[$teamPrefix . "_s" . $subNo ."_condition"];
				$formation["sub" . $subNo ."_position"] = $matchinfo[$teamPrefix . "_s" . $subNo ."_position"];
			}
		}

		// query already set players and count them for setup
		$setup = array("defense" => 0,
				"dm" => 0,
				"midfield" => 0,
				"om" => 0,
				"striker" => 0,
				"outsideforward" => 0);
		$result = $this->_db->querySelect("*","youthmatch_player",
				"match_id = %d AND team_id = %d", array($matchinfo["id"], $matchinfo[$teamPrefix . "_team_id"]));
		while ($player = $result->fetch_array()) {
			if ($player["state"] == "Ersatzbank") {
				$formation["bench" . $player["playernumber"]] = $player["player_id"];
			} else {
				$formation["player" . $player["playernumber"]] = $player["player_id"];
				$formation["player" . $player["playernumber"] . "_pos"] = $player["position_main"];

				// increase setup
				$mainPosition = $player["position_main"];
				$position = $player["position"];

				if ($position == "Abwehr") {
					$setup["defense"] = $setup["defense"] + 1;
				} elseif ($position == "Sturm") {
					$setup["striker"] = $setup["striker"] + 1;
				} elseif ($position == "Mittelfeld") {
					if ($mainPosition == "DM") {
						$setup["dm"] = $setup["dm"] + 1;
					} elseif ($mainPosition == "OM") {
						$setup["om"] = $setup["om"] + 1;
					} else {
						$setup["midfield"] = $setup["midfield"] + 1;
					}
				}
			}

		}
		$result->free();

		$setPlayers = $setup["defense"] + $setup["striker"] + $setup["dm"] + $setup["om"] + $setup["midfield"] + $setup["outsideforward"];
		if ($setPlayers > 0) {
			$formation["setup"] = $setup["defense"] . "-" . $setup["dm"] . "-" . $setup["midfield"] . "-" . $setup["om"] . "-" . $setup["striker"] . "-" . $setup["outsideforward"];
		}

		$formation['formation_preset'] = isset($matchinfo[$teamPrefix . '_formation_preset']) ? (string) $matchinfo[$teamPrefix . '_formation_preset'] : '';
		if (strlen($formation['formation_preset']) && class_exists('TacticalSystemService')) {
			$formation['formation_preset'] = TacticalSystemService::canonicalPresetId($formation['formation_preset']);
		}
		$formation['offensive'] = isset($matchinfo[$teamPrefix . '_offensive']) ? (int) $matchinfo[$teamPrefix . '_offensive'] : 60;
		$formation['freekickplayer'] = isset($matchinfo[$teamPrefix . '_freekickplayer']) ? (string) $matchinfo[$teamPrefix . '_freekickplayer'] : '';
		$formation['corner_left_player'] = isset($matchinfo[$teamPrefix . '_corner_left_player']) ? (string) $matchinfo[$teamPrefix . '_corner_left_player'] : '';
		$formation['corner_right_player'] = isset($matchinfo[$teamPrefix . '_corner_right_player']) ? (string) $matchinfo[$teamPrefix . '_corner_right_player'] : '';
		$formation['freekick_left_player'] = isset($matchinfo[$teamPrefix . '_freekick_left_player']) ? (string) $matchinfo[$teamPrefix . '_freekick_left_player'] : '';
		$formation['freekick_right_player'] = isset($matchinfo[$teamPrefix . '_freekick_right_player']) ? (string) $matchinfo[$teamPrefix . '_freekick_right_player'] : '';
		$formation['penalty_player'] = isset($matchinfo[$teamPrefix . '_penalty_player']) ? (string) $matchinfo[$teamPrefix . '_penalty_player'] : '';
		$formation['tactic_def'] = isset($matchinfo[$teamPrefix . '_tactic_def']) ? (string) $matchinfo[$teamPrefix . '_tactic_def'] : 'deep_line';
		$formation['tactic_mid'] = isset($matchinfo[$teamPrefix . '_tactic_mid']) ? (string) $matchinfo[$teamPrefix . '_tactic_mid'] : 'short_passing';
		$formation['tactic_att'] = isset($matchinfo[$teamPrefix . '_tactic_att']) ? (string) $matchinfo[$teamPrefix . '_tactic_att'] : 'wings';
		$formation['press_def'] = isset($matchinfo[$teamPrefix . '_press_def']) ? (int) $matchinfo[$teamPrefix . '_press_def'] : 1;
		$formation['press_mid'] = isset($matchinfo[$teamPrefix . '_press_mid']) ? (int) $matchinfo[$teamPrefix . '_press_mid'] : 1;
		$formation['press_att'] = isset($matchinfo[$teamPrefix . '_press_att']) ? (int) $matchinfo[$teamPrefix . '_press_att'] : 1;
		$tcKey = $teamPrefix . '_trainer_control';
		$tcRaw = array_key_exists($tcKey, $matchinfo) ? $matchinfo[$tcKey] : null;
		if ($setPlayers > 0) {
			if ($tcRaw !== null && $tcRaw !== '') {
				if ((int) $tcRaw === 1) {
					$formation['trainer_control'] = 1;
				} else {
					$formation['trainer_control'] = 0;
				}
			} else {
				$formation['trainer_control'] = YouthMatchesDataService::getLastYouthTrainerControlForTeam(
					$this->_db,
					(int) ($matchinfo[$teamPrefix . '_team_id'] ?? 0),
					(int) ($matchinfo['id'] ?? 0)
				);
			}
		} else {
			$formation['trainer_control'] = YouthMatchesDataService::getLastYouthTrainerControlForTeam(
				$this->_db,
				(int) ($matchinfo[$teamPrefix . '_team_id'] ?? 0),
				(int) ($matchinfo['id'] ?? 0)
			);
		}

		return $formation;
	}

	private function getYouthFormationProposalForTeamId($teamId, $setupDefense, $setupDM, $setupMidfield, $setupOM, $setupStriker, $setupOutsideforward, $sortColumn, $sortDirection = 'DESC') {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}

		$sortColumn = trim((string) $sortColumn);
		if (!in_array($sortColumn, array('strength', 'age', 'st_matches', 'st_goals', 'st_assists'), true)) {
			$sortColumn = 'strength';
		}
		$sortDirection = strtoupper(trim((string) $sortDirection)) === 'ASC' ? 'ASC' : 'DESC';

		$res = $this->_db->querySelect(
			'id, position, strength',
			'youthplayer',
			'team_id = %d ORDER BY ' . $sortColumn . ' ' . $sortDirection . ', lastname ASC, firstname ASC',
			array($teamId),
			0
		);

		// Determine open positions (same logic as FormationDataService proposal).
		$open = array();
		$open['T'] = 1;
		if ((int) $setupDefense < 4) {
			$open['IV'] = (int) $setupDefense;
			$open['LV'] = 0;
			$open['RV'] = 0;
		} else {
			$open['LV'] = 1;
			$open['RV'] = 1;
			$open['IV'] = max(0, (int) $setupDefense - 2);
		}
		$open['DM'] = (int) $setupDM;
		$open['OM'] = (int) $setupOM;
		$setupMidfield = (int) $setupMidfield;
		if ($setupMidfield == 1) {
			$open['ZM'] = 1;
			$open['LM'] = 0;
			$open['RM'] = 0;
		} else if ($setupMidfield == 2) {
			$open['LM'] = 1;
			$open['RM'] = 1;
			$open['ZM'] = 0;
		} else if ($setupMidfield == 3) {
			$open['LM'] = 1;
			$open['ZM'] = 1;
			$open['RM'] = 1;
		} else if ($setupMidfield >= 4) {
			$open['LM'] = 1;
			$open['ZM'] = max(0, $setupMidfield - 2);
			$open['RM'] = 1;
		} else {
			$open['LM'] = 0;
			$open['ZM'] = 0;
			$open['RM'] = 0;
		}
		$open['MS'] = (int) $setupStriker;
		$open['LS'] = (int) ceil((int) $setupOutsideforward / 2);
		$open['RS'] = (int) floor((int) $setupOutsideforward / 2);

		$players = array();
		$unusedIds = array();
		while ($p = $res->fetch_array()) {
			$added = FALSE;
			$group = (string) ($p['position'] ?? '');
			if ($group === 'Torwart') {
				$possible = array('T');
			} elseif ($group === 'Abwehr') {
				$possible = array('LV', 'IV', 'RV');
			} elseif ($group === 'Mittelfeld') {
				$possible = array('RM', 'ZM', 'LM', 'DM', 'OM');
			} else {
				$possible = array('LS', 'MS', 'RS');
			}

			foreach ($possible as $pos) {
				if (isset($open[$pos]) && (int) $open[$pos] > 0) {
					$open[$pos] = (int) $open[$pos] - 1;
					$players[] = array('id' => (int) $p['id'], 'position' => (string) $pos);
					$added = TRUE;
					break;
				}
			}
			if (!$added) {
				$unusedIds[] = (int) $p['id'];
			}
			if (count($players) >= 11) {
				break;
			}
		}
		$res->free();

		// Fill remaining slots with strongest unused (best-effort).
		if (count($players) < 11 && count($unusedIds)) {
			foreach ($open as $pos => $cnt) {
				for ($i = 0; $i < (int) $cnt; $i++) {
					if (!count($unusedIds)) {
						break 2;
					}
					$pid = array_shift($unusedIds);
					$players[] = array('id' => (int) $pid, 'position' => (string) $pos);
					if (count($players) >= 11) {
						break 2;
					}
				}
			}
		}

		return $players;
	}

	private static function coachCoarseLaneForSlot($slotCode) {
		$slotCode = (string) $slotCode;
		if ($slotCode === 'T') return 'goalkeeper';
		if ($slotCode === 'LV' || $slotCode === 'IV' || $slotCode === 'RV') return 'defense';
		if ($slotCode === 'LM' || $slotCode === 'ZM' || $slotCode === 'RM' || $slotCode === 'DM' || $slotCode === 'OM') return 'midfield';
		return 'striker';
	}

	private static function normalizeCoachLanePosition($lane) {
		$lane = strtolower(trim((string) $lane));
		if ($lane === 'torwart' || $lane === 'goaly' || $lane === 'goalkeeper') return 'goalkeeper';
		if ($lane === 'abwehr' || $lane === 'defense' || $lane === 'verteidigung') return 'defense';
		if ($lane === 'mittelfeld' || $lane === 'midfield') return 'midfield';
		if ($lane === 'sturm' || $lane === 'striker' || $lane === 'angriff') return 'striker';
		return '';
	}

	private static function coachSlotFitnessScore($slotCode, array $pdata) {
		$slotCode = (string) $slotCode;
		$m = isset($pdata['position_main']) ? trim((string) $pdata['position_main']) : '';
		$s = isset($pdata['position_second']) ? trim((string) $pdata['position_second']) : '';
		$t = isset($pdata['position_third']) ? trim((string) $pdata['position_third']) : '';
		foreach (array(array($m, 100), array($s, 78), array($t, 58)) as $pair) {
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

}

?>
