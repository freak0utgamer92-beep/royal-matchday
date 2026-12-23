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
 * Sidebar block on home: Profis / Reserve / Jugend — nächstes Spiel & letztes Ergebnis (nur Logos + Wettbewerb).
 */
class HomeClubMatchesBlockModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		if ($this->_websoccer->getUser()->getRole() === ROLE_GUEST) {
			return FALSE;
		}
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		return $clubId > 0;
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$proClubId = $clubId;
		$reserveClubId = 0;
		if (class_exists('ReserveTeamsDataService')) {
			try {
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
				$proClubId = (int) $linked['professional_club_id'];
				$reserveClubId = (int) $linked['reserve_club_id'];
			} catch (Exception $e) {
				$proClubId = $clubId;
				$reserveClubId = 0;
			}
		}

		$tiers = array(
			$this->_tierPro($proClubId),
			$this->_tierReserve($reserveClubId),
			$this->_tierYouth($proClubId)
		);

		return array('home_match_tiers' => $tiers);
	}

	private function _tierPro($proClubId) {
		return array(
			'id' => 'hmTierPro',
			'titleKey' => 'home_club_matches_pro',
			'is_youth' => FALSE,
			'next' => MatchesDataService::getNextSeniorSidebarMatch($this->_websoccer, $this->_db, $proClubId),
			'last' => MatchesDataService::getLastSeniorSidebarMatch($this->_websoccer, $this->_db, $proClubId),
			'unavailableKey' => null
		);
	}

	private function _tierReserve($reserveClubId) {
		if ($reserveClubId < 1) {
			return array(
				'id' => 'hmTierRes',
				'titleKey' => 'home_club_matches_reserve',
				'is_youth' => FALSE,
				'next' => null,
				'last' => null,
				'unavailableKey' => 'home_club_matches_no_reserve_team'
			);
		}
		return array(
			'id' => 'hmTierRes',
			'titleKey' => 'home_club_matches_reserve',
			'is_youth' => FALSE,
			'next' => MatchesDataService::getNextSeniorSidebarMatch($this->_websoccer, $this->_db, $reserveClubId),
			'last' => MatchesDataService::getLastSeniorSidebarMatch($this->_websoccer, $this->_db, $reserveClubId),
			'unavailableKey' => null
		);
	}

	private function _tierYouth($proClubId) {
		if (!getConfig('youth_enabled')) {
			return array(
				'id' => 'hmTierYouth',
				'titleKey' => 'home_club_matches_youth',
				'is_youth' => TRUE,
				'next' => null,
				'last' => null,
				'unavailableKey' => 'home_club_matches_youth_unavailable'
			);
		}
		$nextRow = YouthMatchesDataService::getNextYouthMatchForTeam($this->_websoccer, $this->_db, $proClubId);
		$lastRow = YouthMatchesDataService::getLastCompletedYouthMatchForTeam($this->_websoccer, $this->_db, $proClubId);
		return array(
			'id' => 'hmTierYouth',
			'titleKey' => 'home_club_matches_youth',
			'is_youth' => TRUE,
			'next' => $this->_youthCardFromRow($nextRow, FALSE),
			'last' => $this->_youthCardFromRow($lastRow, TRUE),
			'unavailableKey' => null
		);
	}

	private function _youthCardFromRow($row, $withGoals) {
		if (!$row) {
			return null;
		}
		$card = array(
			'match_id' => (int) ($row['match_id'] ?? 0),
			'timestamp' => (int) $row['date'],
			'home_picture' => trim((string) ($row['home_team_picture'] ?? '')),
			'guest_picture' => trim((string) ($row['guest_team_picture'] ?? '')),
			'competition' => getMessage('home_club_matches_matchtype_youth'),
			'home_goals' => null,
			'guest_goals' => null
		);
		if ($withGoals) {
			$card['home_goals'] = (int) ($row['home_goals'] ?? 0);
			$card['guest_goals'] = (int) ($row['guest_goals'] ?? 0);
		}
		return $card;
	}

}

?>
