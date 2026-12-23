<?php
/******************************************************
 *
 * Moves a professional player into the youth team.
 *
 ******************************************************/
class MoveProfessionalPlayerToYouthController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig("youth_enabled")) {
			return NULL;
		}

		YouthPlayersDataService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		if (!$clubId) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$playerId = isset($parameters['id']) ? (int) $parameters['id'] : 0;
		if ($playerId < 1) {
			throw new Exception(getMessage("youthteam_movefromprofessional_err_illegalplayer"));
		}

		$ageMin = (int) getConfig("youth_min_age_professional");
		$ageMax = $ageMin + 2;

		$result = $this->_db->querySelect('*', 'spieler', 'id = %d', $playerId, 1);
		$player = $result->fetch_array();
		$result->free();

		if (!$player || (int) $player['status'] !== 1) {
			throw new Exception(getMessage("youthteam_movefromprofessional_err_illegalplayer"));
		}
		if ((int) $player['verein_id'] !== (int) $clubId || (string) $player['team_type'] !== 'first') {
			throw new Exception(getMessage("youthteam_err_notownplayer"));
		}
		if ((int) $player['transfermarkt'] === 1 || (int) $player['lending_owner_id'] > 0) {
			throw new Exception(getMessage("youthteam_movefromprofessional_err_notavailable"));
		}

		$playerAge = (int) $player['age'];
		if ($playerAge < $ageMin || $playerAge > $ageMax) {
			throw new Exception(getMessage("youthteam_movefromprofessional_err_age", $ageMin, $ageMax));
		}

		$youthStrength = max(1, min(100, (float) $player['w_staerke']));

		$columns = array(
			'team_id' => (int) $clubId,
			'firstname' => $player['vorname'],
			'lastname' => $player['nachname'],
			'age' => (int) $playerAge,
			'position' => $player['position'],
			'nation' => $player['nation'],
			'groesse' => isset($player['groesse']) && (int) $player['groesse'] > 0 ? (int) $player['groesse'] : null,
			'starker_fuss' => isset($player['starker_fuss']) ? $player['starker_fuss'] : null,
			'strength' => $youthStrength,
			'strength_last_change' => 0,
			'st_goals' => (int) $player['st_tore'],
			'st_matches' => (int) $player['st_spiele'],
			'st_assists' => (int) $player['st_assists'],
			'st_cards_yellow' => (int) $player['st_karten_gelb'],
			'st_cards_yellow_red' => (int) $player['st_karten_gelb_rot'],
			'st_cards_red' => (int) $player['st_karten_rot'],
			'transfer_fee' => 0,
			'marktwert' => (int) $player['marktwert'],
			'professional_to_youth_ts' => getNowAsTimestamp(),
		);

		foreach (array('position_main', 'position_second', 'position_third') as $posField) {
			if (isset($player[$posField]) && strlen(trim((string) $player[$posField]))) {
				$columns[$posField] = trim((string) $player[$posField]);
			}
		}

		YouthPlayersDataService::ensureYouthPlayerSkillColumns($this->_db);
		for ($pi = 1; $pi <= 8; $pi++) {
			$k = 'pa_' . $pi;
			if (isset($player[$k])) {
				$columns[$k] = $player[$k];
			}
		}
		foreach (array('ps_1', 'ps_2', 'ps_3') as $psk) {
			if (isset($player[$psk])) {
				$columns[$psk] = $player[$psk];
			}
		}

		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureYouthplayerSchema($this->_db);
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gak) {
				$c = PlayerGlobalAttributeService::getDbColumnForKey($gak);
				if (array_key_exists($c, $player)) {
					$columns[$c] = $player[$c];
				}
			}
		}

        $phaseOne=GamePlayerDevelopmentService::installed($this->_db);
        $newYid=TrainingCenterService::atomic($this->_db,function() use ($playerId,$clubId,$columns,$player,$phaseOne) {
            $current=TrainingCenterService::rows($this->_db,'SELECT * FROM spieler WHERE id='.(int)$playerId.' FOR UPDATE')[0]??null;
            if (!$current || (int)$current['verein_id']!==(int)$player['verein_id']) {
                throw new ApplicationValidationException('Der Spieler wurde bereits verschoben.');
            }
            if ($phaseOne) {
                $columns=array_replace($columns,GamePlayerDevelopmentService::transferColumns($this->_db,$current,true));
                $columns['strength']=$current['w_staerke'];
            }
            $this->_db->queryInsert($columns,'youthplayer');
            $id=(int)$this->_db->getLastInsertedId();
            GamePlayerDevelopmentService::movePlans($this->_db,(int)$playerId,$id,(int)$clubId,true,'youth');
            $this->_db->queryDelete('spieler','id = %d',$playerId);
            return $id;
        });
		if ($newYid > 0 && !$phaseOne) {
			YouthPlayersDataService::fillYouthPlayerPaAndPlaystyles($this->_db, $newYid, array(
				'force_pa_ps' => !isset($columns['pa_1']),
			));
		}

        if ($newYid>0) RmdYouthCompetitionPlan::noticeSquad($this->_db,(int)$clubId,RmdTestSeasonCenter::seasonTimestamp($this->_db));
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("youthteam_movefromprofessional_success"), ""));

		return 'myteam';
	}
}

?>

