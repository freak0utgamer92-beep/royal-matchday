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
 * @author Ingo Hofmann
 */
class ClubSearchModel implements IModel {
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
		
		$query = $this->_websoccer->getRequestParameter("query");
		$query = trim((string) $query);
		$teams = array();
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($this->_db);
		}
		$isAdminPreview = class_exists('LeagueVisibilityService') && LeagueVisibilityService::isAdminUser($this->_websoccer);
		$baseWhere = $isAdminPreview ? '1=1' : 'C.status = 1 AND C.is_reserve != 1';
		if (!$isAdminPreview) {
			$baseWhere .= ' AND C.user_id > 0';
		}
		$baseWhere .= ' AND ' . LeagueVisibilityService::searchLeagueWhere($this->_websoccer);
		$from = $isAdminPreview ? 'verein AS C LEFT JOIN liga AS L ON C.liga_id = L.id' : 'verein AS C INNER JOIN liga AS L ON C.liga_id = L.id';
		if (strlen($query) >= 1) {
			$result = $this->_db->querySelect(
				'C.name',
				$from,
				"UPPER(C.name) LIKE '%s%%' AND " . $baseWhere . " ORDER BY C.name ASC",
				strtoupper($query),
				15
			);
			while($team = $result->fetch_array()) {
				$teams[] = $team['name'];
			}
			$result->free();
		} else {
			// Optional full list for dropdown preload (limited for performance).
			$result = $this->_db->querySelect(
				'C.name',
				$from,
				$baseWhere . ' ORDER BY C.name ASC',
				array(),
				500
			);
			while($team = $result->fetch_array()) {
				$teams[] = $team['name'];
			}
			$result->free();
		}
		
		return array("items" => $teams);
	}
	
}

?>
