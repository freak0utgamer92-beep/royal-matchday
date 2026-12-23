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
 * Lists potential players for the national team.
 *
 * @author Ingo Hofmann
 */
class FindNationalPlayersModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return getConfig("nationalteams_enabled");
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		$pageId = (string) $this->_websoccer->getRequestParameter("page");
		$isU19 = ($pageId === 'nominate-national-players-u19');
		$teamType = $isU19 ? 'u19' : 'first';
		try {
			// get team info
			$teamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $teamType);
			if (!$teamId) {
				throw new Exception(getMessage("nationalteams_user_requires_team"));
			}

			$result = $this->_db->querySelect("name","verein", "id = %d", $teamId);
			$team = $result->fetch_array();
			$result->free();
			$countryName = NationalteamsDataService::resolveNationalTeamCountryName($this->_db, $teamId);
			if (!strlen($countryName)) {
				$countryName = (string) $team["name"];
			}

			$filters = array(
				'q' => $this->_websoccer->getRequestParameter('q'),
				'position' => $this->_websoccer->getRequestParameter('position'),
				'strength_min' => $this->_websoccer->getRequestParameter('strength_min'),
				'form_min' => $this->_websoccer->getRequestParameter('form_min'),
				'injured' => $this->_websoccer->getRequestParameter('injured'),
				'club' => $this->_websoccer->getRequestParameter('club'),
				'league' => $this->_websoccer->getRequestParameter('league')
			);
			$ageFrom = $this->_websoccer->getRequestParameter('age_from');
			$ageTo = $this->_websoccer->getRequestParameter('age_to');
			if ($isU19) { $ageFrom = 16; $ageTo = 19; }
			$playersCount = NationalteamsDataService::findCoachCandidatesCount(
				$this->_websoccer, $this->_db, $countryName, $teamId, $filters,
				$isU19 ? 16 : (($ageFrom !== null && $ageFrom !== '') ? (int) $ageFrom : null),
				$isU19 ? 19 : (($ageTo !== null && $ageTo !== '') ? (int) $ageTo : null)
			);

			// setup paginator
			$eps = 20;
			$paginator = new Paginator($playersCount, $eps, $this->_websoccer);
			foreach ($filters as $key => $value) $paginator->addParameter($key, $value);
			$paginator->addParameter('age_from', $ageFrom);
			$paginator->addParameter('age_to', $ageTo);

			// get players records
			if ($playersCount > 0) {
				$players = NationalteamsDataService::findCoachCandidates(
					$this->_websoccer, $this->_db, $countryName, $teamId, $filters, $paginator->getFirstIndex(), $eps,
					($ageFrom !== null && $ageFrom !== '') ? (int) $ageFrom : null,
					($ageTo !== null && $ageTo !== '') ? (int) $ageTo : null
				);
			} else {
				$players = array();
			}
			$squad = NationalteamsDataService::getNationalPlayersOfTeamByPosition($this->_websoccer, $this->_db, $teamId);
			$dashboard = NationalteamsDataService::getCoachDashboard($this->_websoccer, $this->_db, $teamId, $squad, $isU19 ? 23 : 26);
			$options = NationalteamsDataService::getCoachFilterOptions($this->_db, $countryName);

			return array(
				"team_name" => $team["name"], "playersCount" => $playersCount, "players" => $players,
				"paginator" => $paginator, "coach_dashboard" => $dashboard, "coach_filters" => $options,
				"is_u19" => $isU19
			);
		} catch (Exception $e) {
			$eps = getConfig("entries_per_page");
			$paginator = new Paginator(0, $eps, $this->_websoccer);
			$paginator->addParameter("search", "true");
			$out = array(
				"team_name" => "U19",
				"playersCount" => 0,
				"players" => array(),
				"paginator" => $paginator
			);
			if ($isU19) {
				$out["u19_error"] = $e->getMessage();
			} else {
				$out["team_name"] = getMessage("nationalteam_navlabel");
				$out["nominate_error"] = $e->getMessage();
			}
			return $out;
		}
	}

}

?>
