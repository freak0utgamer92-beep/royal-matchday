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
 * Lists achievements of team.
 */
class TeamHistoryModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_teamId;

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
		$this->_teamId = (int) $this->_websoccer->getRequestParameter("teamid");
		return $this->_teamId > 0;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		$vr = $this->_db->querySelect('nationalteam, liga_id', 'verein', 'id = %d', $this->_teamId, 1);
		$vrow = $vr->fetch_array();
		$vr->free();
		$isNt = $vrow && !empty($vrow['nationalteam']) && (string) $vrow['nationalteam'] !== '0';
		$ligaId = $vrow ? (int) ($vrow['liga_id'] ?? 0) : 0;
		$titles = class_exists('TeamTitlesService')
			? TeamTitlesService::getTitlesPresentation($this->_db, $this->_teamId, $isNt, $ligaId)
			: array('has_any' => false);
		return array('titles' => $titles);
	}

}

?>