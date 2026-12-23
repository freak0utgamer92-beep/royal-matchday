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
 * Provides names of cups and their rounds.
 */
class CupsListModel implements IModel {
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
		return TRUE;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		$cups = MatchesDataService::getCupRoundsByCupname($this->_websoccer, $this->_db);
		$nationalCupName = '';
		$nationalCupNames = array();
		$leagueId = 0;
		$seasonId = 0;
		$countryName = '';
		
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId > 0) {
			$vr = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
			$vrow = $vr ? $vr->fetch_array() : null;
			if ($vr) {
				$vr->free();
			}
			$leagueId = (int) ($vrow['liga_id'] ?? 0);
		}

		if ($leagueId > 0) {
			$lr = $this->_db->querySelect('land', 'liga', 'id = %d', $leagueId, 1);
			$lrow = $lr ? $lr->fetch_array() : null;
			if ($lr) {
				$lr->free();
			}
			$countryName = trim((string) ($lrow['land'] ?? ''));

			$sr = $this->_db->querySelect('id,name', 'saison', 'liga_id = %d AND beendet = 0 ORDER BY id DESC', $leagueId, 1);
			$srow = $sr ? $sr->fetch_array() : null;
			if ($sr) {
				$sr->free();
			}
			$seasonId = (int) ($srow['id'] ?? 0);
			$seasonName = trim((string) ($srow['name'] ?? ''));

			if (class_exists('NationalCupService') && $seasonName !== '') {
				$nationalCupName = (string) NationalCupService::getCupNameForLeagueSeason($this->_db, $leagueId, $seasonName);
				if ($nationalCupName !== '') {
					$nationalCupNames[] = $nationalCupName;
				}
			}
		}

		if ($seasonId > 0 && $countryName !== '') {
			$q = $this->_db->querySelect(
				'DISTINCT S.pokalname AS cup_name',
				'spiel AS S INNER JOIN verein AS V ON V.id = S.home_verein INNER JOIN liga AS L ON L.id = V.liga_id',
				"S.saison_id = %d AND S.spieltyp = 'Pokalspiel' AND UPPER(L.land) = '%s' AND COALESCE(S.pokalname, '') <> '' ORDER BY S.pokalname ASC",
				array($seasonId, strtoupper($countryName))
			);
			while ($row = $q->fetch_array()) {
				$n = trim((string) ($row['cup_name'] ?? ''));
				if ($n !== '') {
					$nationalCupNames[] = $n;
				}
			}
			$q->free();
		}
		$nationalCupNames = array_values(array_unique($nationalCupNames));
		
		return array(
			'cups' => $cups,
			'nationalCupName' => $nationalCupName,
			'nationalCupNames' => $nationalCupNames
		);
	}
	
}

?>