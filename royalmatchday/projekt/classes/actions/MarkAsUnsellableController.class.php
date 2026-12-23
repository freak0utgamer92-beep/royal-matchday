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

class MarkAsUnsellableController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {

		$user = $this->_websoccer->getUser();

		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);

		// check if it is own player (pro or linked reserve team)
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $parameters["id"]);
		$playerClubId = (int) ($player["team_id"] ?? 0);
		if (!class_exists('ReserveTeamsDataService') || !ReserveTeamsDataService::isClubInUserStructure($this->_db, $clubId, $playerClubId)) {
			throw new Exception("nice try");
		}

		$columns["unsellable"] = 1;

		$fromTable = "spieler";
		$whereCondition = "id = %d";
		$parameters = $parameters["id"];

		$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("myteam_unsellable_player_success"),""));

		return null;
	}

}

?>