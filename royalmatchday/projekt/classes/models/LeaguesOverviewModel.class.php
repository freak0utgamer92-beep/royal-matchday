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
class LeaguesOverviewModel implements IModel {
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

		// get table markers
		$fromTable = "liga";
		$whereCondition = "(visibility_mode IS NULL OR visibility_mode = '' OR visibility_mode = 'active')"
			. " AND EXISTS (SELECT 1 FROM saison S INNER JOIN spiel M ON M.saison_id = S.id AND M.liga_id = liga.id AND M.spieltyp = 'Ligaspiel' WHERE S.liga_id = liga.id AND S.beendet = '0') GROUP BY land ORDER BY land ASC";

		$columns["land"] = "name";
		$columns["COUNT(*)"] = "noOfLeagues";

		$countries = array();

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition);
		while ($country = $result->fetch_array()) {
			$countries[] = $country;
		}
		$result->free();

		return array("countries" => $countries);
	}


}

?>
