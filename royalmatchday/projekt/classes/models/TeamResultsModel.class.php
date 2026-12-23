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
class TeamResultsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_teamId;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$this->_teamId = (int) $this->_websoccer->getRequestParameter("teamid");
		return $this->_teamId > 0;
	}

	public function getTemplateParameters() {
		$teamId = $this->_teamId;
		$matches = MatchesDataService::getLatestMatchesByTeamExtended($this->_websoccer, $this->_db, $teamId, 200);
		if (!count($matches)) {
			return array("matches" => array(), "result_groups" => array(), "last_match" => null, "view_team_id" => $teamId);
		}

		$groupsMap = array();
		foreach ($matches as $m) {
			$key = $this->_competitionGroupKey($m);
			$m['competition_label'] = $this->_competitionLabel($m);
			$m['team_result'] = $this->_resultForTeam($m, $teamId);
			if (!isset($groupsMap[$key])) {
				$groupsMap[$key] = array(
					'key' => $key,
					'matches' => array(),
					'latest_ts' => 0,
					'accent' => $this->_accentForMatch($m),
					'title' => $this->_groupTitle($key),
					'logo' => $this->_groupLogo($m),
					'status_suffix' => '',
				);
			}
			$ts = (int) $m['date'];
			if ($ts > $groupsMap[$key]['latest_ts']) {
				$groupsMap[$key]['latest_ts'] = $ts;
			}
			$groupsMap[$key]['matches'][] = $m;
		}

		$resultGroups = array();
		foreach ($groupsMap as $key => $g) {
			$g['status_suffix'] = '· ' . count($g['matches']) . ' Spiele';
			$g['form'] = $this->_computeForm($g['matches'], $teamId);
			$resultGroups[] = $g;
		}

		usort($resultGroups, function ($a, $b) {
			$order = array('friendly' => 0, 'league' => 1, 'cup_domestic' => 2, 'cup_intl' => 3);
			$oa = isset($order[$a['accent']]) ? $order[$a['accent']] : 9;
			$ob = isset($order[$b['accent']]) ? $order[$b['accent']] : 9;
			if ($oa !== $ob) {
				return $oa - $ob;
			}
			return (int) $b['latest_ts'] - (int) $a['latest_ts'];
		});

		$last = $matches[0];
		$lastMatch = array(
			'id' => (int) $last['id'],
			'home_team' => $last['home_team'],
			'guest_team' => $last['guest_team'],
			'home_id' => (int) $last['home_id'],
			'guest_id' => (int) $last['guest_id'],
			'home_team_picture' => $last['home_team_picture'],
			'guest_team_picture' => $last['guest_team_picture'],
			'home_goals' => (int) $last['home_goals'],
			'guest_goals' => (int) $last['guest_goals'],
			'date_full' => $last['date_full'],
			'simulated' => $last['simulated'],
			'minutes' => $last['minutes'],
		);

		return array(
			'matches' => $matches,
			'result_groups' => $resultGroups,
			'last_match' => $lastMatch,
			'view_team_id' => $teamId,
		);
	}

	private function _competitionGroupKey($m) {
		return $this->_accentForMatch($m);
	}

	private function _isInternationalCup($m) {
		$name = strtolower((string) ($m['cup_name'] ?? ''));
		$markers = array('champions', 'europa', 'conference', 'world cup', 'club world', 'weltpokal', 'klub-wm', 'wm ', 'wm-', 'ucl', 'uel', 'uefa', 'libertadores', 'super cup', 'supercup');
		$configured = array(
			(string) getConfig('intcomp_cl_name', 'Champions League'),
			(string) getConfig('intcomp_el_name', 'Europa League'),
			(string) getConfig('intcomp_supercup_name', 'Super Cup'),
		);
		foreach ($configured as $competitionName) {
			if ($competitionName !== '' && $name === strtolower(trim($competitionName))) {
				return true;
			}
		}
		foreach ($markers as $needle) {
			if ($needle !== '' && strpos($name, $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	private function _accentForMatch($m) {
		$type = isset($m['type']) ? (string) $m['type'] : '';
		if ($type === 'Freundschaft') {
			return 'friendly';
		}
		if ($type === 'Ligaspiel') {
			return 'league';
		}
		if ($type === 'Pokalspiel') {
			return $this->_isInternationalCup($m) ? 'cup_intl' : 'cup_domestic';
		}
		return 'friendly';
	}

	private function _groupTitle($key) {
		$titles = array(
			'friendly' => 'Freundschaftsspiele',
			'league' => 'Ligaspiele',
			'cup_domestic' => 'Pokalspiele',
			'cup_intl' => 'Internationale Spiele',
		);
		return isset($titles[$key]) ? $titles[$key] : 'Weitere Spiele';
	}

	private function _competitionLabel($m) {
		$type = isset($m['type']) ? (string) $m['type'] : '';
		if ($type === 'Freundschaft') {
			return 'Freundschaftsspiel';
		}
		if ($type === 'Ligaspiel') {
			$name = trim((string) ($m['league_name'] ?? ''));
			$matchday = (int) ($m['matchday'] ?? 0);
			return ($name !== '' ? $name : 'Liga') . ($matchday > 0 ? ' · ' . $matchday . '. Spieltag' : '');
		}
		$name = trim((string) ($m['cup_name'] ?? ''));
		$round = trim((string) ($m['cup_round'] ?? ''));
		$group = trim((string) ($m['cup_group'] ?? ''));
		$parts = array($name !== '' ? $name : ($this->_isInternationalCup($m) ? 'International' : 'Pokal'));
		if ($round !== '') $parts[] = $round;
		if ($group !== '') $parts[] = $group;
		return implode(' · ', $parts);
	}

	private function _groupLogo($m) {
		$type = isset($m['type']) ? (string) $m['type'] : '';
		if ($type !== 'Ligaspiel') {
			return '';
		}
		return trim((string) ($m['league_logo'] ?? ''));
	}

	private function _statusSuffix($newestMatch, $groupMatches, $currentLeagueId, $tableRank, $seasonPoints) {
		$type = isset($newestMatch['type']) ? (string) $newestMatch['type'] : '';
		if ($type === 'Freundschaft') {
			return '';
		}
		if ($type === 'Ligaspiel') {
			$lid = isset($newestMatch['match_liga_id']) ? (int) $newestMatch['match_liga_id'] : 0;
			if ($currentLeagueId > 0 && $lid === $currentLeagueId && $tableRank > 0) {
				return $this->_i18n->getMessage('team_results_suffix_league', array($tableRank, $seasonPoints));
			}
			return '';
		}
		$round = trim((string) ($newestMatch['cup_round'] ?? ''));
		$grp = trim((string) ($newestMatch['cup_group'] ?? ''));
		if (strlen($grp) && strlen($round)) {
			return $this->_i18n->getMessage('team_results_suffix_cup_round_group', array($round, $grp));
		}
		if (strlen($grp)) {
			return $this->_i18n->getMessage('team_results_suffix_cup_group', array($grp));
		}
		if (strlen($round)) {
			return $this->_i18n->getMessage('team_results_suffix_cup_round', array($round));
		}
		return '';
	}

	private function _resultForTeam($m, $teamId) {
		$hg = (int) $m['home_goals'];
		$gg = (int) $m['guest_goals'];
		$isHome = ((int) $m['home_id'] === $teamId);
		if ($isHome) {
			if ($hg > $gg) {
				return 'W';
			}
			if ($hg < $gg) {
				return 'L';
			}
			return 'D';
		}
		if ($gg > $hg) {
			return 'W';
		}
		if ($gg < $hg) {
			return 'L';
		}
		return 'D';
	}

	private function _computeForm($matchesNewestFirst, $teamId) {
		$slice = array_slice($matchesNewestFirst, 0, 5);
		$slice = array_reverse($slice);
		$form = array();
		foreach ($slice as $m) {
			$form[] = $this->_resultForTeam($m, $teamId);
		}
		return $form;
	}

}

?>
