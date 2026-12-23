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
 * Provides players of team with passed ID (modern card squad view).
 */
class TeamPlayersModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_teamid;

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
		$this->_teamid = (int) $this->_websoccer->getRequestParameter('teamid');
		return ($this->_teamid > 0);
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		$isNationalTeam = ($this->_websoccer->getRequestParameter('nationalteam')) ? TRUE : FALSE;
		$players = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $this->_teamid, $isNationalTeam);
		$players = $this->enrichRosterDisplayData($players, $isNationalTeam);
		$players = PlayerNationalityService::attach($this->_db,$players,'player');
		$squadByLine = PlayersDataService::groupTeamPlayersByMainPositionLine($players);

		$line = trim((string) $this->_websoccer->getRequestParameter('line'));
		$marketOnly = ((string) $this->_websoccer->getRequestParameter('market') === '1');
		$validLines = array('goaly', 'defense', 'midfield', 'striker');
		$playersPool = $players;
		if (strlen($line) && in_array($line, $validLines, true) && isset($squadByLine[$line])) {
			$playersPool = $squadByLine[$line];
		}
		if ($marketOnly) {
			$playersPool = array_filter($playersPool, function ($player) {
				return (int) ($player['transfermarket'] ?? 0) === 1;
			});
		}

		list($filtered, $pmOut) = array($playersPool, null);
		if (class_exists('SquadRosterViewHelper')) {
			list($filtered, $pmOut) = SquadRosterViewHelper::applyPmAndSearchFilters($this->_websoccer, $playersPool);
		}

		$squadCanManage = $this->resolveSquadCanManage($isNationalTeam);

		$playersOut = class_exists('SquadRosterViewHelper')
			? SquadRosterViewHelper::enrichForCards($filtered)
			: $filtered;

		if (!$squadCanManage) {
			foreach ($playersOut as $idx => $pl) {
				$playersOut[$idx]['squad_show_position_adjust_usage'] = false;
			}
		}

		$pres = class_exists('SquadRosterViewHelper')
			? SquadRosterViewHelper::computeKpiAndSidebar($players)
			: array('squad_kpi' => array(), 'squad_sidebar' => array(), 'players_total' => count($players));

		$sumMv = 0;
		foreach ($players as $pl) {
			$sumMv += (int) (isset($pl['marketvalue']) ? $pl['marketvalue'] : 0);
		}
		$pres['squad_kpi']['sum_market_value'] = $sumMv;
		$transferListCount = 0;
		foreach ($players as $pl) {
			if ((int) ($pl['transfermarket'] ?? 0) === 1) $transferListCount++;
		}

		$teamSeason = $this->loadTeamSeasonRow();
		$extendedStats = $this->buildExtendedTeamStats($players, $pres, $teamSeason);

		$ajaxBase = 'teamid=' . $this->_teamid;
		if ($isNationalTeam) {
			$ajaxBase .= '&nationalteam=1';
		}
		$captain = (int) $this->_websoccer->getRequestParameter('captain');
		if ($captain > 0) {
			$ajaxBase .= '&captain=' . $captain;
		}

		return array(
			'players' => $playersOut,
			'squad_by_line' => $squadByLine,
			'squad_kpi' => $pres['squad_kpi'],
			'squad_sidebar' => $pres['squad_sidebar'],
			'players_total' => $pres['players_total'],
			'players_filtered_count' => count($playersOut),
			'squad_line' => $line,
			'squad_market_only' => $marketOnly,
			'squad_transfer_list_count' => $transferListCount,
			'squad_pm' => $pmOut,
			'squad_ajax_base' => $ajaxBase,
			'team_id' => $this->_teamid,
			'is_nationalteam' => $isNationalTeam,
			'squad_can_manage' => $squadCanManage,
			'team_extended_stats' => $extendedStats,
		);
	}

	/**
	 * Uses the same authoritative position and squad-number sources as the
	 * player profile. No import data is changed here.
	 */
	private function enrichRosterDisplayData(array $players, $isNationalTeam) {
		foreach ($players as $key => $player) {
			$mainPosition = isset($player['position_main']) ? trim((string) $player['position_main']) : '';
			if ($mainPosition === '') $mainPosition = isset($player['position']) ? trim((string) $player['position']) : '';
			$players[$key]['squad_display_position'] = $mainPosition;
		}

		if ($isNationalTeam || !$players) return $players;

		$result = $this->_db->querySelect(
			'id, position_main, position_second, position_third',
			'spieler',
			'status = 1 AND verein_id = %d',
			$this->_teamid,
			500
		);
		$positionsByPlayer = array();
		if ($result) {
			while ($row = $result->fetch_array()) $positionsByPlayer[(int) $row['id']] = $row;
			$result->free();
		}
		foreach ($players as $key => $player) {
			$playerId = isset($player['id']) ? (int) $player['id'] : 0;
			if ($playerId < 1 || !isset($positionsByPlayer[$playerId])) continue;
			$positionRow = $positionsByPlayer[$playerId];
			$mainPosition = trim((string) $positionRow['position_main']);
			if ($mainPosition !== '') {
				$players[$key]['position_main'] = $mainPosition;
				$players[$key]['squad_display_position'] = $mainPosition;
			}
			$players[$key]['position_second'] = (string) $positionRow['position_second'];
			$players[$key]['position_third'] = (string) $positionRow['position_third'];
		}

		if (class_exists('SquadNumberService')) {
			try {
				$players = SquadNumberService::enrichProfessionalRoster($this->_db, $this->_teamid, $players);
			} catch (Throwable $e) {
				// Optional squad-number schema must never break the public team page.
			}
		}
		return $players;
	}

	private function loadTeamSeasonRow() {
		if ($this->_teamid < 1) {
			return array();
		}
		$res = $this->_db->querySelect(
			'sa_tore, sa_gegentore, sa_punkte, sa_spiele, sa_siege, sa_niederlagen, sa_unentschieden, liga_id',
			'verein',
			'id = %d',
			$this->_teamid,
			1
		);
		$row = $res ? $res->fetch_array() : array();
		if ($res) {
			$res->free();
		}
		return $row ? $row : array();
	}

	private function buildExtendedTeamStats(array $playersAll, array $pres, array $teamSeason) {
		$side = isset($pres['squad_sidebar']) ? $pres['squad_sidebar'] : array();
		$kpi = isset($pres['squad_kpi']) ? $pres['squad_kpi'] : array();

		$nations = array();
		foreach ($playersAll as $pl) {
			$n = trim((string) (isset($pl['player_nationality']) ? $pl['player_nationality'] : (isset($pl['nation']) ? $pl['nation'] : '')));
			if ($n !== '') {
				$nations[$n] = true;
			}
		}

		$formDots = array();
		$leagueId = (int) ($teamSeason['liga_id'] ?? 0);
		if ($leagueId > 0 && class_exists('LeagueTablePresentationService')) {
			$seasonId = 0;
			if (class_exists('ClubWorldRankingService')) {
				$seasonId = (int) ClubWorldRankingService::getCurrentSeasonId($this->_db);
			}
			if ($seasonId < 1) {
				$r = $this->_db->querySelect('MAX(id) AS sid', 'saison', '1=1');
				$sr = $r ? $r->fetch_array() : null;
				if ($r) {
					$r->free();
				}
				$seasonId = max(1, (int) ($sr['sid'] ?? 1));
			}
			$formMap = LeagueTablePresentationService::getFormByTeamId($this->_db, $leagueId, $seasonId, 5);
			if (isset($formMap[$this->_teamid]['results'])) {
				$formDots = array_values($formMap[$this->_teamid]['results']);
			}
		}

		$formW = 0;
		$formD = 0;
		$formL = 0;
		foreach ($formDots as $letter) {
			if ($letter === 'W') {
				$formW++;
			} elseif ($letter === 'D') {
				$formD++;
			} else {
				$formL++;
			}
		}

		$gf = (int) ($teamSeason['sa_tore'] ?? 0);
		$ga = (int) ($teamSeason['sa_gegentore'] ?? 0);

		return array(
			'goals_for' => $gf,
			'goals_against' => $ga,
			'goal_diff' => $gf - $ga,
			'points' => (int) ($teamSeason['sa_punkte'] ?? 0),
			'matches' => (int) ($teamSeason['sa_spiele'] ?? 0),
			'wins' => (int) ($teamSeason['sa_siege'] ?? 0),
			'draws' => (int) ($teamSeason['sa_unentschieden'] ?? 0),
			'losses' => (int) ($teamSeason['sa_niederlagen'] ?? 0),
			'nationalities' => count($nations),
			'injured' => (int) ($side['injured_count'] ?? 0),
			'contract_ending' => (int) ($side['contract_ending'] ?? 0),
			'avg_strength' => isset($kpi['avg_strength']) ? $kpi['avg_strength'] : 0,
			'avg_age' => isset($kpi['avg_age']) ? $kpi['avg_age'] : 0,
			'sum_market_value' => isset($kpi['sum_market_value']) ? (int) $kpi['sum_market_value'] : 0,
			'salary_season_total' => isset($kpi['salary_season_total']) ? (int) $kpi['salary_season_total'] : 0,
			'form_w' => $formW,
			'form_d' => $formD,
			'form_l' => $formL,
		);
	}

	/**
	 * Verwaltungsaktionen nur auf dem eigenen Verein (inkl. Reserve).
	 *
	 * @param bool $isNationalTeam
	 * @return bool
	 */
	private function resolveSquadCanManage($isNationalTeam) {
		if ($isNationalTeam) {
			return false;
		}
		$user = $this->_websoccer->getUser();
		if (!$user || !(int) $user->id) {
			return false;
		}
		// A public club profile must use the effective manager assignment of the
		// displayed club. The session club can be stale or point at another club.
		$managerResult = $this->_db->querySelect(
			'id',
			'verein',
			'id = %d AND (user_id = %d OR user_id_actual = %d)',
			array($this->_teamid, (int) $user->id, (int) $user->id),
			1
		);
		$isDirectManager = $managerResult && $managerResult->fetch_array();
		if ($managerResult) $managerResult->free();
		if ($isDirectManager) {
			return true;
		}
		$userClubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($userClubId < 1) {
			return false;
		}
		if ($userClubId === $this->_teamid) {
			return true;
		}
		if (class_exists('ReserveTeamsDataService')) {
			$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $userClubId);
			$reserveId = (int) (isset($links['reserve_club_id']) ? $links['reserve_club_id'] : 0);
			if ($reserveId > 0 && $reserveId === $this->_teamid) {
				return true;
			}
		}
		return false;
	}

}

?>
