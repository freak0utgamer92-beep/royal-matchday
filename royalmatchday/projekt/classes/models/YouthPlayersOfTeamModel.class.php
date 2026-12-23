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
 * Jugendkader eines Vereins (Card-Ansicht im Vereinsprofil).
 */
class YouthPlayersOfTeamModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig('youth_enabled');
	}

	public function getTemplateParameters() {
		$teamId = (int) $this->_websoccer->getRequestParameter('teamid');
		$players = array();
		if ($teamId > 0) {
			$players = YouthPlayersDataService::getYouthPlayersOfTeam($this->_websoccer, $this->_db, $teamId);
		}

		$players = PlayerNationalityService::attach($this->_db,$players,'youthplayer');
		$byLine = array(
			'goaly' => array(),
			'defense' => array(),
			'midfield' => array(),
			'striker' => array(),
		);

		foreach ($players as $idx => $player) {
			$line = $this->resolveYouthLineKey($player);
			$players[$idx]['line_key'] = $line;
			$nation = isset($player['nation']) ? (string) $player['nation'] : '';
			$players[$idx]['player_nationality_filename'] = strlen($nation)
				? PlayersDataService::getFlagFilename($nation)
				: '';
			$byLine[$line][] = $players[$idx];
		}

		$line = trim((string) $this->_websoccer->getRequestParameter('line'));
		$validLines = array('goaly', 'defense', 'midfield', 'striker');
		$pool = $players;
		if (strlen($line) && in_array($line, $validLines, true)) {
			$pool = isset($byLine[$line]) ? $byLine[$line] : array();
		}

		$searchQ = strtolower(trim((string) $this->_websoccer->getRequestParameter('sq')));
		if (strlen($searchQ)) {
			$pool = array_values(array_filter($pool, function ($p) use ($searchQ) {
				$fn = strtolower((string) ($p['firstname'] ?? ''));
				$ln = strtolower((string) ($p['lastname'] ?? ''));
				return (strpos($fn, $searchQ) !== false) || (strpos($ln, $searchQ) !== false)
					|| (strpos(trim($fn . ' ' . $ln), $searchQ) !== false);
			}));
		}

		$kpi = $this->computeYouthKpi($players);

		return array(
			'players' => $pool,
			'squad_kpi' => $kpi,
			'players_total' => count($players),
			'players_filtered_count' => count($pool),
			'squad_line' => $line,
			'squad_ajax_base' => 'teamid=' . $teamId,
			'team_id' => $teamId,
		);
	}

	private function resolveYouthLineKey(array $player) {
		$pos = isset($player['position']) ? (string) $player['position'] : '';
		if ($pos === 'Torwart' || $pos === 'goaly') {
			return 'goaly';
		}
		if ($pos === 'Abwehr' || $pos === 'defense') {
			return 'defense';
		}
		if ($pos === 'Mittelfeld' || $pos === 'midfield') {
			return 'midfield';
		}
		return 'striker';
	}

	private function computeYouthKpi(array $players) {
		$n = count($players);
		$sumStr = 0;
		$sumAge = 0;
		foreach ($players as $pl) {
			$sumStr += (int) ($pl['strength'] ?? 0);
			$sumAge += (int) ($pl['age'] ?? 0);
		}
		return array(
			'count' => $n,
			'avg_strength' => $n > 0 ? round($sumStr / $n, 1) : 0,
			'avg_age' => $n > 0 ? round($sumAge / $n, 1) : 0,
		);
	}

}

?>
