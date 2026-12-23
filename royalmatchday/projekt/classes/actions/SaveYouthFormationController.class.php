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
 * Data structure differs from normal matches, hence we need to re-implement it a bit differently.
 */
class SaveYouthFormationController implements IActionController {
	const AUTOSAVE_SNAPSHOT_TEMPLATE = '__autosave_last_form_y';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX = '__autosave_last_form_y%';
	const YOUTH_TEMPLATE_PREFIX = 'y:';
	private $_i18n;
	private $_websoccer;
	private $_db;

	private $_addedPlayers;

	private array $trainingLeave = [];
	private ?array $youthApproval = null;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
		$this->_addedPlayers = array();
	}

	public function executeAction($parameters) {
        require_once __DIR__.'/../services/TacticsV2Transaction.class.php';
        $id=(int)($parameters['matchid']??$this->_websoccer->getRequestParameter('matchid'));
        return TacticsV2Transaction::run($this->_db,'youthmatch',$id,fn()=>$this->executeTacticalCommand($parameters),true);
    }
    public function executeDelegatedLineup(array $parameters, int $teamId, bool $atKickoff): bool {
        require_once __DIR__.'/../services/TacticsV2Transaction.class.php';
        $matchId=(int)$parameters['matchid'];
        return TacticsV2Transaction::run($this->_db,'youthmatch',$matchId,
            fn()=>$this->executeTacticalCommand($parameters,$teamId,$atKickoff),true);
    }

    public function previewCoachLineup(array $formation, int $teamId, array $matchinfo): ?array {
        $trainer=StaffsDataService::getActiveYouthTrainer($this->_websoccer,$this->_db,$teamId);
        if (!$trainer) return null;
        $this->loadEligibility($teamId,$matchinfo);
        $this->applyYouthCoachFormation($formation,$teamId,$trainer);
        for ($slot=1;$slot<=11;$slot++) {
            if (empty($formation['player'.$slot])) return null;
        }
        $formation['trainer_control']=0;
        return $formation;
    }

    private function loadEligibility(int $teamId, array $matchinfo): void {
        $this->youthApproval=null;
        if (isset($matchinfo['international_phase'])) {
            require_once __DIR__.'/../services/YouthInternationalCompetition.class.php';
            $this->youthApproval=YouthInternationalCompetition::playerIds($this->_db,(int)$matchinfo['youth_saison_id'],$teamId);
        }
        $this->trainingLeave=TrainingPhysicalService::leave($this->_db,true,(int)$matchinfo['matchdate']);
    }

    private function executeTacticalCommand($parameters, int $delegatedTeam = 0, bool $atKickoff = false) {
		try {
		YouthMatchesDataService::ensureYouthMatchTacticalSchema($this->_db);
		for ($benchNo = 1; $benchNo <= 9; $benchNo++) {
			$benchKey = 'bench' . $benchNo;
			if (!isset($parameters[$benchKey])) {
				$parameters[$benchKey] = $this->_websoccer->getRequestParameter($benchKey);
			}
		}
		if (!array_key_exists('trainer_control', $parameters)) {
			$parameters['trainer_control'] = $this->_websoccer->getRequestParameter('trainer_control');
		}

		$teamId = $delegatedTeam ?: $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);

		// next match
		$matchinfo = YouthMatchesDataService::getYouthMatchinfoById($this->_websoccer, $this->_db, $this->_i18n,
				$parameters["matchid"]);

		// check if home or guest team (or else it is an invalid match)
		if ($matchinfo["home_team_id"] == $teamId) {
			$teamPrefix = "home";
		} elseif ($matchinfo["guest_team_id"] == $teamId) {
			$teamPrefix = "guest";
		} else {
			// ID has been entered manually, hence message not important
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		// check if expired
		if ((!$atKickoff && $matchinfo["matchdate"] < getNowAsTimestamp()) || $matchinfo["simulated"]) {
			throw new Exception(getMessage("youthformation_err_matchexpired"));
		}
        if ($delegatedTeam) {
            $result=$this->_db->querySelect('COUNT(DISTINCT player_id) AS starters','youthmatch_player',
                "match_id = %d AND team_id = %d AND state != 'Ersatzbank'",[(int)$parameters['matchid'],$teamId],1);
            $starters=(int)($result->fetch_array()['starters']??0);
            $result->free();
            if ($starters >= 11) return false;
        }
        $this->loadEligibility((int)$teamId,$matchinfo);
		$tcSrc = array_key_exists('trainer_control', $parameters) ? $parameters['trainer_control'] : $this->_websoccer->getRequestParameter('trainer_control');
		$trainerControl = ((int) $tcSrc === 1 || (string) $tcSrc === 'true' || $tcSrc === true) ? 1 : 0;
		if ($trainerControl && class_exists('StaffsDataService')) {
			$trainer = StaffsDataService::getActiveYouthTrainer($this->_websoccer, $this->_db, $teamId);
			if ($trainer) {
				$this->applyYouthCoachFormation($parameters, $teamId, $trainer);
			} else {
				$trainerControl = 0;
			}
		}
		$parameters['trainer_control'] = $trainerControl;
		if ($trainerControl) {
			for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
				$pid = isset($parameters['player' . $playerNo]) ? (int) $parameters['player' . $playerNo] : 0;
				if ($pid < 1) {
					throw new Exception(getMessage('formation_err_not_enough_players'));
				}
			}
		}

		// When trainer control is disabled, the user must have valid player selections.
		// Otherwise we would insert invalid/empty player ids into `youthmatch_player`.
		if (!$trainerControl) {
			for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
				$pid = $parameters['player' . $playerNo] ?? null;
				if ($pid === null || (int) $pid <= 0) {
					throw new Exception(getMessage('formation_err_not_enough_players'));
				}
			}
		}

		// get team players and check whether provided IDs are valid players (ceck for duplicate players only, for now)
		$this->validatePlayer($parameters["player1"] ?? null, $teamId);
		$this->validatePlayer($parameters["player2"] ?? null, $teamId);
		$this->validatePlayer($parameters["player3"] ?? null, $teamId);
		$this->validatePlayer($parameters["player4"] ?? null, $teamId);
		$this->validatePlayer($parameters["player5"] ?? null, $teamId);
		$this->validatePlayer($parameters["player6"] ?? null, $teamId);
		$this->validatePlayer($parameters["player7"] ?? null, $teamId);
		$this->validatePlayer($parameters["player8"] ?? null, $teamId);
		$this->validatePlayer($parameters["player9"] ?? null, $teamId);
		$this->validatePlayer($parameters["player10"] ?? null, $teamId);
		$this->validatePlayer($parameters["player11"] ?? null, $teamId);

		$this->validatePlayer($parameters["bench1"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench2"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench3"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench4"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench5"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench6"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench7"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench8"] ?? null, $teamId);
		$this->validatePlayer($parameters["bench9"] ?? null, $teamId);

		// validate substitutions
		$validSubstitutions = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$playerIn = $parameters["sub" . $subNo ."_in"];
			$playerOut = $parameters["sub" . $subNo ."_out"];
			$playerMinute = $parameters["sub" . $subNo ."_minute"];
			if ($playerIn != null && $playerIn > 0 && $playerOut != null && $playerOut > 0 && $playerMinute != null && $playerMinute > 0) {
				$this->validateSubstitution($playerIn, $playerOut, $playerMinute, $teamId);
				$validSubstitutions[] = $subNo;
			}
		}

		// save formation
		$this->saveFormation($teamId, $parameters, $validSubstitutions, $matchinfo, $teamPrefix);
        if ($delegatedTeam) return true;
		$this->saveYouthTemplatesSnapshot($teamId, $parameters, $validSubstitutions);

		// create success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("saved_message_title"),""));

		return null;
		} catch (Throwable $t) {
			// Avoid host-level 500 page for recoverable runtime differences.
			throw new Exception('Trainer-Automatik Jugend: ' . $t->getMessage());
		}
	}

	private function validatePlayer($playerId, $teamId) {
		if ($playerId == null || $playerId == 0) {
			return;
		}

        if ($this->youthApproval !== null && !isset($this->youthApproval[(int)$playerId])) {
            throw new ApplicationValidationException('Dieser Spieler ist für die UEFA Youth League dieser Saison nicht freigegeben.');
        }
		if (isset($this->trainingLeave[$playerId])) {
			throw new ApplicationValidationException('Regenerationsfreistellung bis ' . date('d.m.Y', (int) $this->trainingLeave[$playerId] - 1));
		}
		if (isset($this->_addedPlayers[$playerId])) {
			throw new Exception(getMessage("formation_err_duplicateplayer"));
		}

		if (class_exists('YouthPlayersDataService')) {
			$tid = (int) $teamId;
			$pid = (int) $playerId;
			if (YouthPlayersDataService::isYouthPlayerSuspended($this->_db, $tid, $pid)
					|| YouthPlayersDataService::isYouthPlayerInjured($this->_db, $tid, $pid)) {
				throw new Exception(getMessage('formation_err_blockedplayer'));
			}
		}

		$this->_addedPlayers[$playerId] = TRUE;
	}

	private function validateSubstitution($playerIn, $playerOut, $minute, $teamId) {

		if (!isset($this->_addedPlayers[$playerIn]) || !isset($this->_addedPlayers[$playerOut])) {
			throw new Exception(getMessage("formation_err_invalidplayer"));
		}

		if (class_exists('YouthPlayersDataService')) {
			$tid = (int) $teamId;
			if (YouthPlayersDataService::isYouthPlayerSuspended($this->_db, $tid, (int) $playerIn)
					|| YouthPlayersDataService::isYouthPlayerSuspended($this->_db, $tid, (int) $playerOut)
					|| YouthPlayersDataService::isYouthPlayerInjured($this->_db, $tid, (int) $playerIn)
					|| YouthPlayersDataService::isYouthPlayerInjured($this->_db, $tid, (int) $playerOut)) {
				throw new Exception(getMessage('formation_err_blockedplayer'));
			}
		}

		if ($minute < 1 || $minute > 90) {
			throw new Exception(getMessage("formation_err_invalidsubstitutionminute"));
		}

	}

	private function saveFormation($teamId, $parameters, $validSubstitutions, $matchinfo, $teamPrefix) {
        $modernInput=$parameters['tactics_v2']??$this->_websoccer->getRequestParameter('tactics_v2');
        $modern=$modernInput!==null && $modernInput!==''?TacticsV2Catalog::normalize($modernInput):null;
        if($modern && !FormationDataService::hasFormationColumn($this->_db,'tactics_v2'))throw new ApplicationValidationException('Bitte zuerst die Migration Taktikzentrale 2.0 ausführen.');
        if($modern)foreach($modern['slots'] as $slot=>$assignment) {
            $positionKey='player'.$slot.'_pos';
            $position=$parameters[$positionKey]??$this->_websoccer->getRequestParameter($positionKey);
            $position=strtr(explode('.',(string)$position)[0],['LA'=>'LS','RA'=>'RS']);
            if ($assignment['player_id']!==(int)($parameters['player'.$slot]??0) || $assignment['position']!==$position) {
                throw new ApplicationValidationException('Die Spieleranweisungen passen nicht zur Jugendaufstellung.');
            }
        }
		// delete old formation
		$this->_db->queryDelete("youthmatch_player", "match_id = %d AND team_id = %d",
				 array($parameters["matchid"], $teamId));

		// define mapping of player number and actual main position on field
		$setupParts = explode("-",  $parameters["setup"]);
		if (count($setupParts) < 5) {
			throw new Exception("illegal formation setup");
		}

// 		$mainPositionMapping = array(1 => "T");

// 		// defense
// 		if ($setupParts[0] == 1) {
// 			$mainPositionMapping[2] = "IV";
// 		} elseif ($setupParts[0] == 2) {
// 			$mainPositionMapping[2] = "IV";
// 			$mainPositionMapping[3] = "IV";
// 		} elseif ($setupParts[0] == 3) {
// 			$mainPositionMapping[2] = "LV";
// 			$mainPositionMapping[3] = "IV";
// 			$mainPositionMapping[4] = "RV";
// 		} else {
// 			$mainPositionMapping[2] = "LV";
// 			$mainPositionMapping[3] = "IV";
// 			$mainPositionMapping[4] = "IV";
// 			$mainPositionMapping[5] = "RV";

// 			$setupParts[0] = 4; // set a valid number in case an invalid one had been set
// 		}

// 		// defensive midfield
// 		if ($setupParts[1] == 1) {
// 			$mainPositionMapping[$setupParts[0] + 2] = "DM";
// 		} elseif ($setupParts[1] == 2) {
// 			$mainPositionMapping[$setupParts[0] + 2] = "DM";
// 			$mainPositionMapping[$setupParts[0] + 3] = "DM";
// 		} else {
// 			$setupParts[1] = 0;
// 		}

// 		// midfield
// 		if ($setupParts[2] == 1) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 2] = "ZM";
// 		} elseif ($setupParts[2] == 2) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 2] = "LM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 3] = "RM";
// 		} elseif ($setupParts[2] == 3) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 2] = "LM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 3] = "ZM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 4] = "RM";
// 		} elseif ($setupParts[2] == 4) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 2] = "LM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 3] = "ZM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 4] = "ZM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + 5] = "RM";
// 		} else {
// 			$setupParts[2] = 0;
// 		}

// 		// offensive midfield
// 		if ($setupParts[3] == 1) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + 2] = "OM";
// 		} elseif ($setupParts[3] == 2) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + 2] = "OM";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + 3] = "OM";
// 		} else {
// 			$setupParts[3] = 0;
// 		}

// 		// striker
// 		if ($setupParts[4] == 1) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + $setupParts[3] + 2] = "MS";
// 		} elseif ($setupParts[4] == 2) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + $setupParts[3] + 2] = "MS";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + $setupParts[3] + 3] = "MS";
// 		} elseif ($setupParts[4] == 3) {
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + $setupParts[3] + 2] = "LS";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + $setupParts[3] + 3] = "MS";
// 			$mainPositionMapping[$setupParts[0] + $setupParts[1] + $setupParts[2] + $setupParts[3] + 4] = "RS";
// 		}

		$positionMapping = array(
				"T" => "Torwart",
				"LV" => "Abwehr",
				"IV" => "Abwehr",
				"RV" => "Abwehr",
				"DM" => "Mittelfeld",
				"OM" => "Mittelfeld",
				"ZM" => "Mittelfeld",
				"LM" => "Mittelfeld",
				"RM" => "Mittelfeld",
				"LS" => "Sturm",
				"MS" => "Sturm",
				"RS" => "Sturm"
		);

		// create field players
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$mainPosition = $parameters["player" . $playerNo . "_pos"] ?? $this->_websoccer->getRequestParameter("player" . $playerNo . "_pos");
			$mainPosition = explode('.', trim((string) $mainPosition))[0] ?? '';
			if (!isset($positionMapping[$mainPosition])) {
				$mainPosition = 'T';
			}
			$position = $positionMapping[$mainPosition];
			$this->savePlayer($parameters["matchid"], $teamId, $parameters["player" . $playerNo], $playerNo, $position, $mainPosition, FALSE);
		}

		// create bench players
		for ($playerNo = 1; $playerNo <= 9; $playerNo++) {
			if ($parameters["bench" . $playerNo]) {
				$this->savePlayer($parameters["matchid"], $teamId, $parameters["bench" . $playerNo], $playerNo, "-", "-", TRUE);
			}
		}

		// save substitutions
		$fromTable = "youthmatch";
		$columns = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if (in_array($subNo, $validSubstitutions)) {
				$columns[$teamPrefix . "_s". $subNo . "_out"] = $parameters["sub" . $subNo ."_out"];
				$columns[$teamPrefix . "_s". $subNo . "_in"] = $parameters["sub" . $subNo ."_in"];
				$columns[$teamPrefix . "_s". $subNo . "_minute"] = $parameters["sub" . $subNo ."_minute"];
				$columns[$teamPrefix . "_s". $subNo . "_condition"] = $parameters["sub" . $subNo ."_condition"];
				$columns[$teamPrefix . "_s". $subNo . "_position"] = $this->_websoccer->getRequestParameter("sub" . $subNo ."_position");
			} else {
				$columns[$teamPrefix . "_s". $subNo . "_out"] = "";
				$columns[$teamPrefix . "_s". $subNo . "_in"] = "";
				$columns[$teamPrefix . "_s". $subNo . "_minute"] = "";
				$columns[$teamPrefix . "_s". $subNo . "_condition"] = "";
				$columns[$teamPrefix . "_s". $subNo . "_position"] = "";
			}
		}

		$preset = isset($parameters['formation_preset']) ? trim((string) $parameters['formation_preset']) : '';
		if ($preset === 'f4141') {
			$preset = 'f41311';
		}
		if (TacticalSystemService::isValidPreset($preset)) {
			$columns[$teamPrefix . '_formation_preset'] = $preset;
			$columns[$teamPrefix . '_setup'] = TacticalSystemService::setupForPreset($preset);
		} else {
			$columns[$teamPrefix . '_formation_preset'] = '';
			$columns[$teamPrefix . '_setup'] = (string) $parameters['setup'];
		}

		$tDef = TacticalSystemService::normalizeDefTactic(isset($parameters['tactic_def']) ? $parameters['tactic_def'] : 'deep_line');
		$tMid = TacticalSystemService::normalizeMidTactic(isset($parameters['tactic_mid']) ? $parameters['tactic_mid'] : 'short_passing');
		$tAtt = TacticalSystemService::normalizeAttTactic(isset($parameters['tactic_att']) ? $parameters['tactic_att'] : 'wings');
		$columns[$teamPrefix . '_tactic_def'] = $tDef;
		$columns[$teamPrefix . '_tactic_mid'] = $tMid;
		$columns[$teamPrefix . '_tactic_att'] = $tAtt;
		$columns[$teamPrefix . '_press_def'] = TacticalSystemService::normalizePressing(isset($parameters['press_def']) ? $parameters['press_def'] : 1);
		$columns[$teamPrefix . '_press_mid'] = TacticalSystemService::normalizePressing(isset($parameters['press_mid']) ? $parameters['press_mid'] : 1);
		$columns[$teamPrefix . '_press_att'] = TacticalSystemService::normalizePressing(isset($parameters['press_att']) ? $parameters['press_att'] : 1);

		$legacy = TacticalSystemService::deriveLegacyFlags($tMid, $tAtt);
		$columns[$teamPrefix . '_longpasses'] = $legacy['longpasses'];
		$columns[$teamPrefix . '_counterattacks'] = $legacy['counterattacks'];
		$columns[$teamPrefix . '_offensive'] = isset($parameters['offensive']) ? max(0, min(100, (int) $parameters['offensive'])) : 60;
		$columns[$teamPrefix . '_freekickplayer'] = isset($parameters['freekickplayer']) ? (int) $parameters['freekickplayer'] : 0;
		$columns[$teamPrefix . '_corner_left_player'] = isset($parameters['corner_left_player']) ? (int) $parameters['corner_left_player'] : 0;
		$columns[$teamPrefix . '_corner_right_player'] = isset($parameters['corner_right_player']) ? (int) $parameters['corner_right_player'] : 0;
		$columns[$teamPrefix . '_freekick_left_player'] = isset($parameters['freekick_left_player']) ? (int) $parameters['freekick_left_player'] : 0;
		$columns[$teamPrefix . '_freekick_right_player'] = isset($parameters['freekick_right_player']) ? (int) $parameters['freekick_right_player'] : 0;
		$columns[$teamPrefix . '_penalty_player'] = isset($parameters['penalty_player']) ? (int) $parameters['penalty_player'] : 0;
		$columns[$teamPrefix . '_trainer_control'] = isset($parameters['trainer_control']) ? (int) $parameters['trainer_control'] : 0;

		if($modern)$columns[$teamPrefix.'_tactics_v2']=TacticsV2Catalog::encode($modern);
		// update match table
		$this->_db->queryUpdate($columns, $fromTable, "id = %d", $parameters["matchid"]);
	}

	private function savePlayer($matchId, $teamId, $playerId, $playerNumber, $position, $mainPosition, $onBench) {
		$columns = array(
				"match_id" => $matchId,
				"team_id" => $teamId,
				"player_id" => $playerId,
				"playernumber" => $playerNumber,
				"position" => $position,
				"position_main" => $mainPosition,
				"state" => ($onBench) ? "Ersatzbank" : "1",
				"strength" => 0,
				"name" => $playerId
				);

		$this->_db->queryInsert($columns,"youthmatch_player");
	}

	private static function normalizePositionCode($value) {
		$value = trim((string) $value);
		if (!strlen($value)) {
			return '';
		}
		$short = explode('.', $value)[0];
		$short = trim($short);
		if ($short === 'LA') {
			$short = 'LS';
		} elseif ($short === 'RA') {
			$short = 'RS';
		}
		$allowed = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
		return in_array($short, $allowed, true) ? $short : '';
	}

	private function saveYouthTemplatesSnapshot($teamId, $parameters, $validSubstitutions) {
		if (!class_exists('FormationDataService')) {
			return;
		}
		FormationDataService::ensureBenchSchema($this->_db);
		$fromTable = 'aufstellung';
		$columns = array();
		$columns['verein_id'] = (int) $teamId;
        $modernInput=$parameters['tactics_v2']??$this->_websoccer->getRequestParameter('tactics_v2');
        if($modernInput!==null && $modernInput!=='')$columns['tactics_v2']=TacticsV2Catalog::encode($modernInput);
		$columns['match_id'] = NULL;
		$columns['offensive'] = isset($parameters['offensive']) ? max(0, min(100, (int) $parameters['offensive'])) : 60;
		$columns['setup'] = isset($parameters['setup']) ? (string) $parameters['setup'] : '4-4-2-0-2-0';
		$columns['longpasses'] = 0;
		$columns['counterattacks'] = 0;
		$columns['formation_preset'] = isset($parameters['formation_preset']) ? (string) $parameters['formation_preset'] : '';
		$columns['tactic_def'] = isset($parameters['tactic_def']) ? (string) $parameters['tactic_def'] : 'deep_line';
		$columns['tactic_mid'] = isset($parameters['tactic_mid']) ? (string) $parameters['tactic_mid'] : 'short_passing';
		$columns['tactic_att'] = isset($parameters['tactic_att']) ? (string) $parameters['tactic_att'] : 'wings';
		$columns['press_def'] = isset($parameters['press_def']) ? (int) $parameters['press_def'] : 1;
		$columns['press_mid'] = isset($parameters['press_mid']) ? (int) $parameters['press_mid'] : 1;
		$columns['press_att'] = isset($parameters['press_att']) ? (int) $parameters['press_att'] : 1;
		$columns['trainer_control'] = isset($parameters['trainer_control']) ? (int) $parameters['trainer_control'] : 0;
		$columns['freekickplayer'] = isset($parameters['freekickplayer']) ? (int) $parameters['freekickplayer'] : 0;
		$columns['corner_left_player'] = isset($parameters['corner_left_player']) ? (int) $parameters['corner_left_player'] : 0;
		$columns['corner_right_player'] = isset($parameters['corner_right_player']) ? (int) $parameters['corner_right_player'] : 0;
		$columns['freekick_left_player'] = isset($parameters['freekick_left_player']) ? (int) $parameters['freekick_left_player'] : 0;
		$columns['freekick_right_player'] = isset($parameters['freekick_right_player']) ? (int) $parameters['freekick_right_player'] : 0;
		$columns['penalty_player'] = isset($parameters['penalty_player']) ? (int) $parameters['penalty_player'] : 0;
		$columns['corner_attack'] = 'standard_cross';
		$columns['corner_defend'] = 'mixed';

		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$columns['spieler' . $playerNo] = isset($parameters['player' . $playerNo]) ? (int) $parameters['player' . $playerNo] : 0;
			$pos = isset($parameters['player' . $playerNo . '_pos']) ? $parameters['player' . $playerNo . '_pos'] : $this->_websoccer->getRequestParameter('player' . $playerNo . '_pos');
			$columns['spieler' . $playerNo . '_position'] = self::normalizePositionCode($pos);
		}
		for ($playerNo = 1; $playerNo <= 9; $playerNo++) {
			$columns['ersatz' . $playerNo] = isset($parameters['bench' . $playerNo]) ? (int) $parameters['bench' . $playerNo] : 0;
		}
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if (in_array($subNo, $validSubstitutions)) {
				$columns['w' . $subNo . '_raus'] = isset($parameters['sub' . $subNo . '_out']) ? (int) $parameters['sub' . $subNo . '_out'] : 0;
				$columns['w' . $subNo . '_rein'] = isset($parameters['sub' . $subNo . '_in']) ? (int) $parameters['sub' . $subNo . '_in'] : 0;
				$columns['w' . $subNo . '_minute'] = isset($parameters['sub' . $subNo . '_minute']) ? (int) $parameters['sub' . $subNo . '_minute'] : 0;
				$columns['w' . $subNo . '_condition'] = isset($parameters['sub' . $subNo . '_condition']) ? (string) $parameters['sub' . $subNo . '_condition'] : '';
				$columns['w' . $subNo . '_position'] = self::normalizePositionCode($this->_websoccer->getRequestParameter('sub' . $subNo . '_position'));
			} else {
				$columns['w' . $subNo . '_raus'] = '';
				$columns['w' . $subNo . '_rein'] = '';
				$columns['w' . $subNo . '_minute'] = '';
				$columns['w' . $subNo . '_condition'] = '';
				$columns['w' . $subNo . '_position'] = '';
			}
		}

		// Keep exactly one autosave snapshot row for youth.
		$columns['templatename'] = self::AUTOSAVE_SNAPSHOT_TEMPLATE;
		$snapRes = $this->_db->querySelect(
			'id',
			$fromTable,
			"verein_id = %d AND match_id IS NULL AND templatename LIKE '%s'",
			array((int) $teamId, self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX),
			1
		);
		$existingSnap = $snapRes->fetch_array();
		$snapRes->free();
		if (isset($existingSnap['id'])) {
			$this->_db->queryUpdate($columns, $fromTable, 'id = %d', (int) $existingSnap['id']);
		} else {
			$this->_db->queryInsert($columns, $fromTable);
		}

		$templateName = trim((string) ($parameters['templatename'] ?? ''));
		if (!strlen($templateName)) {
			return;
		}
		$result = $this->_db->querySelect(
			'COUNT(*) AS templates',
			$fromTable,
			"verein_id = %d AND templatename IS NOT NULL AND templatename LIKE '%s' AND templatename NOT LIKE '%s'",
			array((int) $teamId, self::YOUTH_TEMPLATE_PREFIX . '%', self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX)
		);
		$existingTemplates = $result->fetch_array();
		$result->free();
		if ($existingTemplates && (int) $existingTemplates['templates'] >= (int) getConfig('formation_max_templates')) {
			$this->_websoccer->addFrontMessage(new FrontMessage(
				MESSAGE_TYPE_WARNING,
				getMessage('formation_template_saving_failed_because_boundary_title', getConfig('formation_max_templates')),
				getMessage('formation_template_saving_failed_because_boundary_details')
			));
			return;
		}
		$columns['templatename'] = self::YOUTH_TEMPLATE_PREFIX . $templateName;
		$this->_db->queryInsert($columns, $fromTable);
	}

	private function applyYouthCoachFormation(&$parameters, $teamId, $trainer) {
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

		$parameters['formation_preset'] = $preset;
		$parameters['setup'] = $setup;
		$setupArray = array(
			'defense' => $def,
			'dm' => $dm,
			'midfield' => $mid,
			'om' => $om,
			'striker' => $st,
			'outsideforward' => $of,
		);

		$rows = array();
		$eligibleById = array();
		$res = $this->_db->querySelect(
			'*',
			'youthplayer',
			'team_id = %d ORDER BY strength DESC',
			(int) $teamId
		);
		while ($row = $res->fetch_array()) {
			$pid = (int) ($row['id'] ?? 0);
			if ($pid < 1 || isset($this->trainingLeave[$pid])
                || ($this->youthApproval!==null && !isset($this->youthApproval[$pid]))) {
				continue;
			}
			if (class_exists('YouthPlayersDataService')) {
				if (YouthPlayersDataService::isYouthPlayerSuspended($this->_db, (int) $teamId, $pid)
						|| YouthPlayersDataService::isYouthPlayerInjured($this->_db, (int) $teamId, $pid)) {
					continue;
				}
				YouthPlayersDataService::normalizeYouthPlayerRowForSquadUi($this->_db, $row);
			}
			$row['matches_injured'] = 0;
			$row['matches_blocked'] = 0;
			$eligibleById[$pid] = $row;
			$rows[] = $row;
		}
		$res->free();

		FormationDataService::applyCoachAutomatedLineupToFormation(
			$parameters,
			$this->_websoccer,
			$this->_db,
			$teamId,
			$eligibleById,
			false,
			false,
			true
		);

		$usedIds = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($parameters['player' . $i] ?? 0);
			if ($pid > 0) {
				$usedIds[$pid] = true;
				$parameters['player' . $i] = $pid;
			} else {
				$parameters['player' . $i] = 0;
			}
		}

		$benchIdx = 0;
		$allIds = array_keys($eligibleById);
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

		$playersByIdForSubs = $eligibleById;
		FormationDataService::applyTrainerSubstitutionProposal($parameters, $playersByIdForSubs, true);
		$parameters['offensive'] = max(25, min(80, (int) round(($strength * 0.55) + ($tactics * 0.45))));
		$parameters['tactic_def'] = ($tactics <= 35) ? 'deep_line' : 'man_marking';
		$parameters['tactic_mid'] = ($tactics >= 70) ? 'short_passing' : 'wing_play';
		$parameters['tactic_att'] = ($tactics <= 35) ? 'counter' : 'wings';
		$parameters['press_def'] = ($tactics >= 70) ? 2 : (($tactics <= 35) ? 0 : 1);
		$parameters['press_mid'] = $parameters['press_def'];
		$parameters['press_att'] = $parameters['press_def'];
		$strengthById = array();
		foreach ($rows as $r) {
			$rid = (int) ($r['id'] ?? 0);
			if ($rid > 0) {
				$strengthById[$rid] = isset($r['strength']) ? (int) $r['strength'] : 0;
			}
		}
		$freekick = 0;
		for ($i = 2; $i <= 11; $i++) {
			$pid = isset($parameters['player' . $i]) ? (int) $parameters['player' . $i] : 0;
			if ($pid <= 0) {
				continue;
			}
			$slot = isset($parameters['player' . $i . '_pos']) ? (string) $parameters['player' . $i . '_pos'] : '';
			if (in_array($slot, array('LM', 'RM', 'ZM', 'OM', 'DM', 'LS', 'MS', 'RS'), true)) {
				if ($freekick <= 0 || ($strengthById[$pid] ?? 0) > ($strengthById[$freekick] ?? 0)) {
					$freekick = $pid;
				}
			}
		}
		if ($freekick <= 0) {
			$freekick = isset($parameters['player10']) ? (int) $parameters['player10'] : 0;
		}
		if ($freekick <= 0) {
			for ($i = 2; $i <= 11; $i++) {
				$pid = isset($parameters['player' . $i]) ? (int) $parameters['player' . $i] : 0;
				if ($pid > 0) {
					$freekick = $pid;
					break;
				}
			}
		}
		$parameters['freekickplayer'] = $freekick;
		$parameters['corner_left_player'] = isset($parameters['player2']) ? (int) $parameters['player2'] : $parameters['freekickplayer'];
		$parameters['corner_right_player'] = isset($parameters['player3']) ? (int) $parameters['player3'] : $parameters['freekickplayer'];
		$parameters['freekick_left_player'] = isset($parameters['player4']) ? (int) $parameters['player4'] : $parameters['freekickplayer'];
		$parameters['freekick_right_player'] = isset($parameters['player5']) ? (int) $parameters['player5'] : $parameters['freekickplayer'];
		$parameters['penalty_player'] = isset($parameters['player1']) ? (int) $parameters['player1'] : $parameters['freekickplayer'];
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
		if (strlen($laneP) && $laneP === $needLane) return 22;
		return 0;
	}

}

?>
