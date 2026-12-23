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
 * Provides general statistics about this website/project.
 */
class ProjectStatisticsModel implements IModel {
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
		$usersOnline = 0;
		$usersTotal = 0;
		$numberOfFreeTeams = 0;
		$numberOfLeagues = 0;
		$numberOfClubTeams = 0;
		$numberOfNationalTeams = 0;
		$activeHomePolls = array();
		$homePollUserId = 0;

		try { $usersOnline = (int) UsersDataService::countOnlineUsers($this->_websoccer, $this->_db); } catch (Exception $e) { $usersOnline = 0; }
		try { $usersTotal = (int) UsersDataService::countTotalUsers($this->_websoccer, $this->_db); } catch (Exception $e) { $usersTotal = 0; }
		try { $numberOfFreeTeams = (int) TeamsDataService::countTeamsWithoutManager($this->_websoccer, $this->_db); } catch (Exception $e) { $numberOfFreeTeams = 0; }

		$stats = $this->loadClubLeagueStats();
		$numberOfLeagues = (int) $stats['active_leagues'];
		$numberOfClubTeams = (int) $stats['club_teams'];
		$numberOfNationalTeams = (int) $stats['national_teams'];
		
		try {
			$homePollUserId = (int) $this->_websoccer->getUser()->id;
			$activeHomePolls = HomePollService::getActivePolls($this->_db, $homePollUserId, 3);
			for ($i = 0; $i < count($activeHomePolls); $i++) {
				$pollId = isset($activeHomePolls[$i]['id']) ? (int) $activeHomePolls[$i]['id'] : 0;
				if ($pollId < 1) {
					$activeHomePolls[$i]['comments'] = array();
					$activeHomePolls[$i]['comments_count'] = 0;
					continue;
				}
				$activeHomePolls[$i]['comments'] = HomePollService::getPollComments($this->_db, $pollId, 5, 0);
				$activeHomePolls[$i]['comments_count'] = HomePollService::countPollComments($this->_db, $pollId);
			}
		} catch (Exception $e) {
			$activeHomePolls = array();
		}

		return array(
			"usersOnline" => $usersOnline,
			"usersTotal" => $usersTotal,
			"numberOfLeagues" => $numberOfLeagues,
			"numberOfClubTeams" => $numberOfClubTeams,
			"numberOfNationalTeams" => $numberOfNationalTeams,
			"numberOfFreeTeams" => $numberOfFreeTeams,
			"activeHomePolls" => $activeHomePolls,
			"homePollUserId" => $homePollUserId
		);
	}

	private function loadClubLeagueStats() {
		$hasIsReserve = $this->hasColumn('verein', 'is_reserve');
		$hasTeamType = $this->hasColumn('verein', 'team_type');
		$clubParts = array("V.status = 1", "V.nationalteam <> '1'");
		if ($hasIsReserve) {
			$clubParts[] = "(V.is_reserve IS NULL OR V.is_reserve = 0)";
		}
		if ($hasTeamType) {
			$clubParts[] = "(V.team_type IS NULL OR V.team_type = '' OR V.team_type = 'first')";
		}
		$clubWhere = implode(' AND ', $clubParts);
		$sql = "SELECT
			COUNT(DISTINCT CASE WHEN " . $clubWhere . " THEN V.liga_id END) AS active_leagues,
			SUM(CASE WHEN " . $clubWhere . " THEN 1 ELSE 0 END) AS club_teams,
			SUM(CASE WHEN V.status = 1 AND V.nationalteam = '1' THEN 1 ELSE 0 END) AS national_teams
		FROM verein AS V";
		$res = @$this->_db->connection->query($sql);
		if (!$res) {
			return array(
				'active_leagues' => 0,
				'club_teams' => 0,
				'national_teams' => 0
			);
		}
		$row = $res->fetch_assoc();
		$res->free();
		return array(
			'active_leagues' => isset($row['active_leagues']) ? (int) $row['active_leagues'] : 0,
			'club_teams' => isset($row['club_teams']) ? (int) $row['club_teams'] : 0,
			'national_teams' => isset($row['national_teams']) ? (int) $row['national_teams'] : 0
		);
	}

	private function hasColumn($table, $column) {
		if (!$this->_db || !isset($this->_db->connection)) {
			return false;
		}
		$table = (string) $table;
		$column = (string) $column;
		$esc = method_exists($this->_db->connection, 'real_escape_string') ? $this->_db->connection->real_escape_string($column) : addslashes($column);
		$r = @$this->_db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $esc . "'");
		if (!$r) {
			return false;
		}
		$ok = ((int) $r->num_rows > 0);
		$r->free();
		return $ok;
	}
	
}

?>