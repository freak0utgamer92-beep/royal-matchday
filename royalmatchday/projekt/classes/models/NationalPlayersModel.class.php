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
 * Provides name and players of national team which current user is managing.
 *
 * @author Ingo Hofmann
 */
class NationalPlayersModel implements IModel {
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
		$isU19 = ($pageId === 'nationalteam-u19');
		$teamType = $isU19 ? 'u19' : 'first';

		try {
			// get team info
			$teamId = NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, $teamType);
			if (!$teamId) {
				throw new Exception(getMessage("nationalteams_user_requires_team"));
			}

			if ($isU19) {
				$hasBirthday = false;
				$colRes = @$this->_db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'geburtstag'");
				if ($colRes && $colRes->num_rows > 0) {
					$hasBirthday = true;
				}
				if ($colRes) { $colRes->free(); }
				$ageSql = ((getConfig('players_aging') == 'birthday') && $hasBirthday) ? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())' : 'P.age';
				$cleanupSql = "DELETE NP FROM nationalplayer AS NP
					INNER JOIN spieler AS P ON P.id = NP.player_id
					WHERE NP.team_id = " . (int) $teamId . " AND (" . $ageSql . ") > 19";
				@$this->_db->connection->query($cleanupSql);
			}

			$result = $this->_db->querySelect("name","verein", "id = %d", $teamId);
			$team = $result->fetch_array();
			$result->free();
			$players = NationalteamsDataService::getNationalPlayersOfTeamByPosition($this->_websoccer, $this->_db, $teamId);
			$maxSquad = $isU19 ? 23 : 26;
			$dashboard = NationalteamsDataService::getCoachDashboard($this->_websoccer, $this->_db, $teamId, $players, $maxSquad);
			$section = strtolower(trim((string) $this->_websoccer->getRequestParameter('section')));
			if (!in_array($section, array('kader','vergleich','statistiken','historie'))) $section = 'kader';
			$flatPlayers = array();
			foreach ($players as $rows) foreach ($rows as $player) $flatPlayers[] = $player;
			$compareA = (int) $this->_websoccer->getRequestParameter('compare_a');
			$compareB = (int) $this->_websoccer->getRequestParameter('compare_b');
			$comparison = array('a' => null, 'b' => null);
			foreach ($flatPlayers as $player) {
				if ($player['id'] == $compareA) $comparison['a'] = $player;
				if ($player['id'] == $compareB) $comparison['b'] = $player;
			}
			if (!$comparison['a'] && isset($flatPlayers[0])) $comparison['a'] = $flatPlayers[0];
			if (!$comparison['b'] && isset($flatPlayers[1])) $comparison['b'] = $flatPlayers[1];
			$history = array();
			$historyResult = @$this->_db->connection->query(
				"SELECT T.id,T.name,T.competition_type,T.status,T.start_ts,T.completed_at,P.group_name,P.world_rank,P.pot_number "
				. "FROM nationalteam_tournament_participant P INNER JOIN nationalteam_tournament T ON T.id=P.tournament_id "
				. "WHERE P.team_id=" . (int) $teamId . " AND T.age_category='" . ($isU19 ? "u19" : "senior") . "' "
				. "ORDER BY T.start_ts DESC,T.id DESC LIMIT 20"
			);
			if ($historyResult) {
				while ($historyRow = $historyResult->fetch_assoc()) $history[] = $historyRow;
				$historyResult->free();
			}

			return array(
				"team_name" => $team["name"],
				"players" => $players,
				"all_players" => $flatPlayers,
				"coach_dashboard" => $dashboard,
				"coach_section" => $section,
				"coach_comparison" => $comparison,
				"coach_history" => $history,
				"is_u19" => $isU19
			);
		} catch (Exception $e) {
			if (!$isU19) {
				throw $e;
			}
			return array(
				"team_name" => "U19",
				"players" => array(),
				"u19_error" => $e->getMessage()
			);
		}
	}

}

?>
