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
define("NAMES_DIRECTORY", BASE_FOLDER . "/admin/config/names");

/**
 * Starts a time-based scouting mission.
 */
class ScoutYouthPlayerController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig("youth_enabled") || !getConfig("youth_scouting_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();

		$clubId = $user->getClubId($this->_websoccer, $this->_db);

		if ($clubId < 1) {
			throw new Exception(getMessage("error_action_required_team"));
		}

		YouthScoutingMissionService::ensureSchema($this->_db);
		$maxActiveScouts = max(1, (int) getConfig('youth_academy_scout_max_orders', 3));
		if (YouthScoutingMissionService::countActiveMissions($this->_db, $clubId) >= $maxActiveScouts) {
			throw new Exception(getMessage("youthteam_scouting_err_active_mission"));
		}
		$now = getNowAsTimestamp();

		$country = (string) ($parameters["country"] ?? '');
		$hasNames = class_exists('YouthPlayersDataService')
			? YouthPlayersDataService::hasCountryNameFiles($country)
			: (file_exists(NAMES_DIRECTORY . "/" . $country . "/firstnames.txt") && file_exists(NAMES_DIRECTORY . "/" . $country . "/lastnames.txt"));
		if (!$hasNames) {
			throw new Exception(getMessage("youthteam_scouting_err_invalidcountry"));
		}

		$scout = YouthPlayersDataService::getScoutById($this->_websoccer, $this->_db, $this->_i18n, $parameters["scoutid"]);
		if (!YouthScoutingMissionService::isScoutInPool($this->_db, $clubId, (int) $parameters["scoutid"])) {
			throw new Exception(getMessage("youthteam_scouting_err_invalidscout"));
		}
		if (YouthScoutingMissionService::hasActiveMissionForScout($this->_db, $clubId, (int) $parameters['scoutid'])) {
			throw new Exception('Dieser Jugendscout ist bereits mit einem Auftrag unterwegs.');
		}
		$duration = YouthScoutingMissionService::normalizeDuration($parameters["duration"] ?? "medium");
		$positionGroup = YouthScoutingMissionService::normalizePositionGroup($parameters['position_group'] ?? 'random');
		$searchFocus = YouthScoutingMissionService::normalizeSearchFocus($parameters['search_focus'] ?? 'talent');

		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		$profiles = YouthScoutingMissionService::durationProfiles();
		$days = max(0, (int) ($profiles[$duration]['days'] ?? 0));
		$dailyFee = max(0, (int) ($scout["fee"] ?? 0));
		$fee = (int) ($dailyFee * $days);
		if ($team["team_budget"] < $fee) {
			throw new Exception(getMessage("youthteam_scouting_err_notenoughbudget"));
		}

		BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $clubId, $fee,
			"youthteam_scouting_fee_subject", $scout["name"]);

		$mission = YouthScoutingMissionService::createMission(
			$this->_websoccer,
			$this->_db,
			$clubId,
			$scout,
			$parameters["country"],
			$duration,
			$positionGroup,
			$searchFocus
		);

		$this->_db->queryUpdate(array("scouting_last_execution" => $now),
				"verein", "id = %d", $clubId);
		// Keep the pool available so another free scout can start a parallel
		// mission up to the configured academy limit.

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("youthteam_scouting_mission_started"),
				getMessage("youthteam_scouting_mission_started_details", getFormattedDatetime((int) $mission["due_at"]))));
		return "youth-scouting";
	}

}

?>
