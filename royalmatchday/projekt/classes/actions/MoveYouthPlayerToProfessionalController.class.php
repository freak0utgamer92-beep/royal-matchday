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
 * Creates a professionall football player out of a youth player.
 */
class MoveYouthPlayerToProfessionalController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {
		YouthPlayersDataService::ensureSchema($this->_db);

		// check if feature is enabled
		if (!getConfig("youth_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();

		$clubId = $user->getClubId($this->_websoccer, $this->_db);

		// check if it is own player
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $parameters["id"]);
		if ($clubId != $player["team_id"]) {
			throw new Exception(getMessage("youthteam_err_notownplayer"));
		}

		// Players moved from the professional team to youth must wait 7 days
		// before they can be promoted again.
		$blockedUntilTs = isset($player["professional_to_youth_ts"]) ? (int) $player["professional_to_youth_ts"] : 0;
		if ($blockedUntilTs > 0) {
			$blockedUntilTs = $blockedUntilTs + 7 * 24 * 3600;
			if (getNowAsTimestamp() < $blockedUntilTs) {
				$remainingDays = (int) ceil(($blockedUntilTs - getNowAsTimestamp()) / (24 * 3600));
				throw new Exception(getMessage("youthteam_makeprofessional_err_locked", $remainingDays));
			}
		}

		// check if old enough
		if ($player["age"] < getConfig("youth_min_age_professional")) {
			throw new Exception(getMessage("youthteam_makeprofessional_err_tooyoung",
					getConfig("youth_min_age_professional")));
		}

		// validate main position (Feinposition aus position_main / Grobposition)
		$validPositions = YouthPlayersDataService::mainPositionOptionsForYouthPromotion($player);
		if (!in_array($parameters["mainposition"], $validPositions, true)) {
			throw new Exception(getMessage("youthteam_makeprofessional_err_invalidmainposition"));
		}

		// A reserve destination is optional and only valid when the club already
		// operates one. This action never creates a reserve team implicitly.
		$targetSquad = strtolower(trim((string) ($parameters['target_squad'] ?? 'first')));
		$targetClubId = (int) $clubId;
		if ($targetSquad === 'reserve' && class_exists('ReserveTeamsDataService')) {
			try {
				$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
				if ((int) ($links['reserve_club_id'] ?? 0) > 0) {
					$targetClubId = (int) $links['reserve_club_id'];
				} else {
					$targetSquad = 'first';
				}
			} catch (Exception $e) {
				$targetSquad = 'first';
				$targetClubId = (int) $clubId;
			}
		} else {
			$targetSquad = 'first';
		}

		// check if team can afford salary
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		if ($team["team_budget"] <= TeamsDataService::getTotalPlayersSalariesOfTeam($this->_websoccer, $this->_db, $clubId)) {
			throw new Exception(getMessage("youthteam_makeprofessional_err_budgettooless"));
		}

		$this->createPlayer($player, $parameters["mainposition"], $targetClubId, $targetSquad);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("youthteam_makeprofessional_success"),""));

		return "myteam";
	}

	private function createPlayer($player, $mainPosition, $targetClubId, $targetSquad) {

		// birthday
		$birthday = trim((string) ($player['geburtstag'] ?? ''));
		if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $birthday)) {
			$time = strtotime("-". $player["age"] . " years", getNowAsTimestamp());
			$birthday = date("Y-m-d", $time);
		}

		$youthMv = 0;
		if (isset($player["marktwert"])) {
			$youthMv = (int) $player["marktwert"];
		}
		if ($youthMv < 1) {
			$per = (int) getConfig("marketvalue_dynamic_youth_mv_per_strength");
			if ($per < 1) {
				$per = (int) getConfig("transfermarket_value_per_strength");
			}
			if ($per < 1) {
				$per = 40000;
			}
			$youthMv = max(1, (int) round((float) $player["strength"] * $per));
		}

		$groesse = isset($player["groesse"]) && $player["groesse"] > 0 ? (int) $player["groesse"] : mt_rand(165, 198);
		$starkerFuss = isset($player["starker_fuss"]) && strlen($player["starker_fuss"]) ? $player["starker_fuss"] : (mt_rand(1, 100) <= 5 ? "beidfuessig" : (mt_rand(1, 100) <= 35 ? "links" : "rechts"));
		if (class_exists('PlayerPotentialService')) {
			PlayerPotentialService::ensureSchema($this->_db);
		}
		$hasGeburtstagColumn = false;
		$colRes = @$this->_db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'geburtstag'");
		if ($colRes && $colRes->num_rows > 0) {
			$hasGeburtstagColumn = true;
		}
		if ($colRes) {
			$colRes->free();
		}
		$hasTeamTypeColumn = false;
		$teamTypeColRes = @$this->_db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'team_type'");
		if ($teamTypeColRes && $teamTypeColRes->num_rows > 0) {
			$hasTeamTypeColumn = true;
		}
		if ($teamTypeColRes) {
			$teamTypeColRes->free();
		}
		$potenzialVal = 0;
		if (isset($player["potenzial"]) && (float) $player["potenzial"] > 0) {
			$potenzialVal = (float) $player["potenzial"];
		} elseif (class_exists('PlayerPotentialService')) {
			$potenzialVal = PlayerPotentialService::generateInitialYouthPotenzial((int) $player["age"], (float) $player["strength"]);
		}
		$columns = array(
				"verein_id" => (int) $targetClubId,
				"vorname" => $player["firstname"],
				"nachname" => $player["lastname"],
				"age" => $player["age"],
				"position" => $player["position"],
				"position_main" => $mainPosition,
				"nation" => $player["nation"],
				"groesse" => $groesse,
				"starker_fuss" => $starkerFuss,
				"w_frische" => getConfig("youth_professionalmove_freshness"),
				"w_zufriedenheit" => getConfig("youth_professionalmove_satisfaction"),
				"vertrag_gehalt" => getConfig("youth_salary_per_strength") * $player["strength"],
				"vertrag_spiele" => getConfig("youth_professionalmove_matches"),
				"vertrag_torpraemie" => 0,
				"marktwert" => $youthMv,
				"status" => "1"
		);
		if ($hasGeburtstagColumn) {
			$columns["geburtstag"] = $birthday;
		}
		if ($hasTeamTypeColumn) {
			$columns["team_type"] = $targetSquad === 'reserve' ? 'reserve' : 'first';
		}
		if ($potenzialVal > 0) {
			$columns["potenzial"] = (string) min(100, max(1, $potenzialVal));
		}
		foreach (array(
			'potenzial_band_min', 'potenzial_band_max', 'potenzial_trend', 'potenzial_trait',
			'talent_factor','talent','pro_readiness','form_rating','development_rate','development_points','development_attr_points','development_phase1','last_performance_score',
		) as $pk) {
			if (isset($player[$pk]) && strlen((string) $player[$pk])) {
				$columns[$pk] = (string) $player[$pk];
			}
		}

		$anchorStrength = max(1, min(100, (float) ($player["strength"] ?? 50)));
		$phaseOne=GamePlayerDevelopmentService::installed($this->_db);
        $pa = PlayerAttributeDefinitionService::generateSlotsInCorridor($mainPosition, max(1, $anchorStrength - 6), min(99, $anchorStrength + 6));
		if ($phaseOne) {
            foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) {
                $column=PlayerGlobalAttributeService::getDbColumnForKey($key);
                if (isset($player[$column])) $columns[$column]=$player[$column];
            }
            for ($slot=1;$slot<=8;$slot++) if (isset($player['pa_'.$slot])) $pa['pa_'.$slot]=$player['pa_'.$slot];
            foreach (['standard_corner','standard_freekick','standard_penalty'] as $column) {
                if (isset($player[$column])) $columns[$column]=$player[$column];
            }
        }
		$columns = array_merge($columns, $pa);
		$drow = array_merge($columns, array("position_main" => $mainPosition));
		$leg = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($drow);
		$columns["w_staerke"] = (string) $anchorStrength;
		$columns["w_technik"] = (string) $leg["w_technik"];
		$columns["w_kondition"] = (string) ($player['w_kondition']??$leg['w_kondition']);
        if ($phaseOne && isset($player['w_frische'])) $columns['w_frische']=$player['w_frische'];

		if (!$phaseOne && class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$columns = array_merge($columns, PlayerPlayingStyleService::toDbColumns(
				PlayerPlayingStyleService::generateRandomAssignments($mainPosition, (float) $columns["w_staerke"], $columns)
			));
		}

        $newId=TrainingCenterService::atomic($this->_db,function() use ($columns,$player,$targetClubId,$targetSquad,$phaseOne) {
            $oldId=(int)$player['id'];
            $current=TrainingCenterService::rows($this->_db,"SELECT * FROM youthplayer WHERE id=$oldId FOR UPDATE")[0]??null;
            if (!$current || (int)$current['team_id']!==(int)$player['team_id']) {
                throw new ApplicationValidationException('Der Spieler wurde bereits verschoben.');
            }
            if ($phaseOne) {
                $columns=array_replace($columns,GamePlayerDevelopmentService::transferColumns($this->_db,$current,false));
                $columns['w_staerke']=$current['strength'];
            }
            $this->_db->queryInsert($columns,'spieler');
            $id=(int)$this->_db->getLastInsertedId();
            GamePlayerDevelopmentService::movePlans($this->_db,$oldId,$id,(int)$targetClubId,false,$targetSquad==='reserve'?'reserve':'pro');
            $this->_db->queryDelete('youthplayer','id = %d',$oldId);
            return $id;
        });
		if ($newId > 0) {
			if (!$phaseOne && class_exists('KopfballStaerkeService')) {
				KopfballStaerkeService::applyToPlayerId($this->_db, $newId);
			}
			if (class_exists('PlayerMarketValueHistoryService')) {
				PlayerMarketValueHistoryService::recordSeniorChange($this->_db, $newId, $youthMv, (int) $targetClubId);
			}
			YouthPlayersDataService::logYouthPromotionTransfer(
				$this->_db,
				$newId,
				(int) $player["team_id"],
				(int) $targetClubId,
				$targetSquad === 'reserve' ? 'reserve' : 'first'
			);
		}

	}

}

?>
