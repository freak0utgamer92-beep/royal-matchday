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
class HighscoreModel implements IModel {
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

		$count = UsersDataService::countActiveUsersWithHighscore($this->_websoccer, $this->_db);
		$eps = getConfig("entries_per_page");
		$paginator = new Paginator($count, $eps, $this->_websoccer);

		if ($count > 0) {
			$users = UsersDataService::getActiveUsersWithHighscore($this->_websoccer, $this->_db,
					$paginator->getFirstIndex(), $eps);
		} else {
			$users = array();
		}

		$showLegacy = class_exists('ManagerActivityService') && ManagerActivityService::isEnabled()
			&& class_exists('ManagerLegacyService');
		if ($showLegacy && count($users) > 0) {
			ManagerLegacyService::ensureSchema($this->_db);
			foreach ($users as &$u) {
				$row = $this->_db->querySelect(
					'legacy_points',
					'manager_legacy',
					'user_id = %d',
					(int) ($u['id'] ?? 0),
					1
				);
				$legacyRow = $row ? $row->fetch_array() : null;
				if ($row) {
					$row->free();
				}
				$u['legacy_points'] = $legacyRow ? (int) ($legacyRow['legacy_points'] ?? 0) : 0;
			}
			unset($u);
		}

		return array(
			'users' => $users,
			'paginator' => $paginator,
			'highscore_show_legacy' => $showLegacy,
		);
	}

}

?>