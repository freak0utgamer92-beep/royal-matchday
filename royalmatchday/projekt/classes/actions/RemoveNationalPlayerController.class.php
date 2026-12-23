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
 * Removes player with passed ID from user's national team.
 */
class RemoveNationalPlayerController implements IActionController {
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

		// Lock changes once the first WM/EM group match has started.
		if (class_exists('NationalteamNominationRulesService')) {
			$lockInfo = NationalteamNominationRulesService::getTournamentLockInfoForTeam($this->_db, $teamId);
			if (!empty($lockInfo['locked'])) {
				throw new Exception(getMessage('nationalteams_nomination_locked_tournament', (string) $lockInfo['competition_name']));
			}
		}

		$result = $this->_db->querySelect("nation,position", "spieler", "id = %d", $parameters["id"]);
		$player = $result->fetch_array();
		$result->free();
		if (!$player) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if ($player["nation"] != $countryName) {
			throw new Exception("Player is from different nation.");
		}
		$isGoalkeeper = ((string) ($player['position'] ?? '') === 'Torwart');
		$requiredGk = class_exists('NationalteamNominationRulesService')
			? (int) NationalteamNominationRulesService::getRequiredGoalkeepersForTeam($this->_db, $teamId, $isU19)
			: ($isU19 ? 3 : 0);
		if ($isGoalkeeper && $requiredGk > 0) {
			$currentGk = NationalteamsDataService::countGoalkeepersInNationalTeam($this->_db, $teamId);
			if (($currentGk - 1) < $requiredGk) {
				throw new Exception($isU19 ? getMessage('nationalteams_u19_goalkeeper_min') : getMessage('nationalteams_goalkeeper_min_wm_em', $requiredGk));
			}
		}

		$this->_db->queryDelete("nationalplayer", "player_id = %d AND team_id = %d", array($parameters["id"], $teamId));
		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::NATIONALTEAM_SQUAD_CHANGED_V1,
			'nationalteam',
			(int) $teamId,
			'nationalteam-squad:' . (int) $teamId . ':remove:' . (int) $parameters['id']
				. ':' . getNowAsTimestamp(),
			array(
				'team_id' => (int) $teamId,
				'player_id' => (int) $parameters['id'],
				'manager_id' => (int) $this->_websoccer->getUser()->id,
				'team_type' => $teamType,
				'change_type' => 'player_removed'
			)
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage("nationalteams_removeplayer_success"),
			""
		));

		return $isU19 ? "nationalteam-u19" : "nationalteam";
	}
}

?>
