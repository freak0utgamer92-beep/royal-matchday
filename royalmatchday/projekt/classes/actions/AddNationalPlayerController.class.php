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
 * Adds player with passed ID to user's national team.
 */
class AddNationalPlayerController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig("nationalteams_enabled")) {
			return NULL;
		}
		$pageId = (string) $this->_websoccer->getRequestParameter("page");
		$isU19 = ($pageId === 'nominate-national-players-u19' || $pageId === 'nationalteam-u19');
		$teamType = $isU19 ? 'u19' : 'first';

		$teamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $teamType);
		if (!$teamId) {
			throw new Exception(getMessage("nationalteams_user_requires_team"));
		}
		$result = $this->_db->querySelect("name", "verein", "id = %d", $teamId);
		$team = $result->fetch_array();
		$result->free();
		$countryName = NationalteamsDataService::resolveNationalTeamCountryName($this->_db, $teamId);
		if (!strlen($countryName)) {
			$countryName = (string) $team["name"];
		}

		// Lock nominations once the first WM/EM group match has started.
		if (class_exists('NationalteamNominationRulesService')) {
			$lockInfo = NationalteamNominationRulesService::getTournamentLockInfoForTeam($this->_db, $teamId);
			if (!empty($lockInfo['locked'])) {
				throw new Exception(getMessage('nationalteams_nomination_locked_tournament', (string) $lockInfo['competition_name']));
			}
		}

		// get player info
		$result = $this->_db->querySelect("nation,position,age,geburtstag", "spieler", "id = %d", $parameters["id"]);
		$player = $result->fetch_array();
		$result->free();
		if (!$player) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		// must be same nation
		if ($player["nation"] != $countryName) {
			throw new Exception("Player is from different nation.");
		}
		if ($isU19) {
			$age = isset($player['age']) ? (int) $player['age'] : 0;
			$hasBirthday = false;
			$colRes = @$this->_db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'geburtstag'");
			if ($colRes && $colRes->num_rows > 0) { $hasBirthday = true; }
			if ($colRes) { $colRes->free(); }
			if (getConfig('players_aging') == 'birthday' && $hasBirthday && !empty($player['geburtstag'])) {
				$age = (int) floor((time() - strtotime((string) $player['geburtstag'])) / (365.25 * 86400));
			}
			if ($age < 16 || $age > 19) {
				throw new Exception(getMessage('nationalteams_u19_age_error'));
			}
		}

		// already nominated?
		$result = $this->_db->querySelect("COUNT(*) AS hits", "nationalplayer", "player_id = %d", $parameters["id"]);
		$players = $result->fetch_array();
		$result->free();
		if ($players && $players["hits"]) {
			throw new Exception(getMessage("nationalteams_addplayer_err_alreadyinteam"));
		}

		// max squad size
		$result = $this->_db->querySelect("COUNT(*) AS hits", "nationalplayer", "team_id = %d", $teamId);
		$existingplayers = $result->fetch_array();
		$result->free();
		$max = $isU19 ? 23 : (class_exists('NationalteamNominationRulesService')
			? (int) NationalteamNominationRulesService::getMaxSquadSizeForTeam($this->_db, $teamId)
			: 26);
		if ($max < 1) $max = $isU19 ? 23 : 26;
		$existingHits = isset($existingplayers["hits"]) ? (int) $existingplayers["hits"] : 0;
		if ($existingHits >= $max) {
			throw new Exception(getMessage("nationalteams_addplayer_err_toomanyplayer", $max));
		}
		$currentGk = NationalteamsDataService::countGoalkeepersInNationalTeam($this->_db, $teamId);
		$isGk = ((string) (isset($player['position']) ? $player['position'] : '') === 'Torwart');
		$requiredGk = class_exists('NationalteamNominationRulesService')
			? (int) NationalteamNominationRulesService::getRequiredGoalkeepersForTeam($this->_db, $teamId, $isU19)
			: ($isU19 ? 3 : 0);
		$slotsLeftAfter = $max - ($existingHits + 1);
		$gkAfter = $currentGk + ($isGk ? 1 : 0);
		if ($requiredGk > 0 && ($gkAfter + $slotsLeftAfter < $requiredGk)) {
			throw new Exception($isU19 ? getMessage('nationalteams_u19_goalkeeper_min') : getMessage('nationalteams_goalkeeper_min_wm_em', $requiredGk));
		}

		// add
		$this->_db->queryInsert(array(
			"team_id" => $teamId,
			"player_id" => $parameters["id"]
		), "nationalplayer");
		$eventKey = 'nationalteam-squad:' . (int) $teamId . ':add:' . (int) $parameters['id']
			. ':' . getNowAsTimestamp();
		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::NATIONALTEAM_SQUAD_CHANGED_V1,
			'nationalteam',
			(int) $teamId,
			$eventKey,
			array(
				'team_id' => (int) $teamId,
				'player_id' => (int) $parameters['id'],
				'manager_id' => (int) $this->_websoccer->getUser()->id,
				'team_type' => $teamType,
				'change_type' => 'player_added',
				'squad_size' => $existingHits + 1
			)
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage("nationalteams_addplayer_success"),
			""
		));

		// stay on nomination page; filters are preserved via query string
		return $isU19 ? "nominate-national-players-u19" : "nominate-national-players";
	}
}

?>
