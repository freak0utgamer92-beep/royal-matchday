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
class MatchDayResultsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_seasonId;
	private $_matchday;
	private $_allView;
	private $_leagueId;
	
	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}
	
	public function renderView() {
		$this->_seasonId = (int) $this->_websoccer->getRequestParameter("seasonid");
		$this->_matchday = (int) $this->_websoccer->getRequestParameter("matchday");
		$this->_leagueId = (int) $this->_websoccer->getRequestParameter("leagueid");
		$this->_allView = ((int) $this->_websoccer->getRequestParameter("all") === 1);
		if ($this->_seasonId < 1 && $this->_leagueId > 0) {
			$r = $this->_db->querySelect('id', 'saison', 'liga_id = %d AND beendet = 0 ORDER BY id DESC', $this->_leagueId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			$this->_seasonId = (int) ($row['id'] ?? 0);
		}
		if ($this->_matchday < 1 && $this->_seasonId > 0) {
			$r = $this->_db->querySelect('MAX(spieltag) AS current_matchday', 'spiel', "saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'", $this->_seasonId, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			$this->_matchday = (int) ($row['current_matchday'] ?? 0);
			if ($this->_matchday < 1) {
				$this->_matchday = 1;
			}
		}
		return ($this->_seasonId > 0 && ($this->_allView || $this->_matchday > 0));
	}
	
	public function getTemplateParameters() {
		$matches = array();
		if ($this->_allView) {
			$where = 'M.saison_id = %d AND M.spieltyp = \'Ligaspiel\' AND M.spieltag > 0';
			$params = array($this->_seasonId);
			if ($this->_leagueId > 0) {
				$where .= ' AND M.liga_id = %d';
				$params[] = $this->_leagueId;
			}
			$where .= ' ORDER BY M.spieltag DESC, M.datum ASC';
			$matches = MatchesDataService::getMatchesByCondition(
				$this->_websoccer,
				$this->_db,
				$where,
				$params,
				500
			);
		} else {
			$matches = MatchesDataService::getMatchesByMatchday($this->_websoccer, $this->_db, $this->_seasonId, $this->_matchday);
		}

		$matches = $this->decorateMatches($matches);
		$groups = $this->buildMatchdayGroups($matches);
		$hero = $this->buildHeroData($matches);
		$story = $this->buildStoryline($matches);
		$liveTable = $this->buildLiveTable($this->_seasonId, $this->_leagueId, $this->_matchday);

		return array(
			"matches" => $matches,
			"matchday_cards" => true,
			"all_view" => $this->_allView,
			"matchday_groups" => $groups,
			"matchday_hero" => $hero,
			"matchday_storyline" => $story,
			"live_table_rows" => $liveTable['rows'],
			"live_table_is_live" => $liveTable['is_live']
		);
	}

	private function decorateMatches($matches) {
		$out = array();
		$now = getNowAsTimestamp();
		foreach ($matches as $match) {
			$homeGoals = (int) ($match['home_goals'] ?? 0);
			$guestGoals = (int) ($match['guest_goals'] ?? 0);
			$minutes = (int) ($match['minutes'] ?? 0);
			$date = (int) ($match['date'] ?? 0);
			$simulated = (int) ($match['simulated'] ?? 0);
			$matchday = (int) ($match['matchday'] ?? 0);
			if ($matchday < 1) {
				$matchday = ($this->_matchday > 0) ? $this->_matchday : 1;
			}

			$status = 'upcoming';
			$statusLabel = 'Geplant';
			if ($simulated === 1) {
				$status = 'finished';
				$statusLabel = 'Beendet';
			} elseif ($minutes > 0) {
				$status = 'live';
				$statusLabel = "LIVE " . $minutes . "'";
			} elseif ($date > ($now + 86400)) {
				$statusLabel = 'Demnächst';
			} elseif ($date > $now) {
				$statusLabel = 'Heute';
			}

			$tag = '';
			$totalGoals = $homeGoals + $guestGoals;
			if ($totalGoals >= 5) {
				$tag = 'Topspiel';
			} elseif ($simulated === 1 && $totalGoals <= 1) {
				$tag = 'Taktikduell';
			} elseif ($simulated === 1 && abs($homeGoals - $guestGoals) >= 3) {
				$tag = 'Kellerduell';
			}

			$chanceHome = null;
			$chanceGuest = null;
			$possHome = null;
			$possGuest = null;
			if ($simulated === 1 || $minutes > 0) {
				$chanceHome = min(15, max(1, ($homeGoals * 3) + 3));
				$chanceGuest = min(15, max(1, ($guestGoals * 3) + 3));
				$possHome = min(68, max(32, 50 + (($homeGoals - $guestGoals) * 4)));
				$possGuest = 100 - $possHome;
			}

			$match['matchday'] = $matchday;
			$match['status'] = $status;
			$match['status_label'] = $statusLabel;
			$match['tag'] = $tag;
			$match['mini_poss_home'] = $possHome;
			$match['mini_poss_guest'] = $possGuest;
			$match['mini_chances_home'] = $chanceHome;
			$match['mini_chances_guest'] = $chanceGuest;
			$out[] = $match;
		}
		return $out;
	}

	private function buildMatchdayGroups($matches) {
		$groups = array();
		foreach ($matches as $match) {
			$md = (int) ($match['matchday'] ?? 0);
			if ($md < 1) {
				continue;
			}
			if (!isset($groups[$md])) {
				$groups[$md] = array();
			}
			$groups[$md][] = $match;
		}
		krsort($groups);
		return $groups;
	}

	private function buildHeroData($matches) {
		$hero = array(
			'matchday' => $this->_matchday,
			'date_from' => '',
			'date_to' => '',
			'top_match' => '',
			'cliffhanger' => '',
			'date_label' => ''
		);
		if (!count($matches)) {
			return $hero;
		}
		$first = $matches[0];
		$md = (int) ($first['matchday'] ?? $this->_matchday);
		$hero['matchday'] = $md;

		$minTs = PHP_INT_MAX;
		$maxTs = 0;
		$top = null;
		foreach ($matches as $m) {
			if ((int) ($m['matchday'] ?? 0) !== $md) {
				continue;
			}
			$ts = (int) ($m['date'] ?? 0);
			if ($ts > 0) {
				$minTs = min($minTs, $ts);
				$maxTs = max($maxTs, $ts);
			}
			if ($top === null) {
				$top = $m;
			} else {
				$gTop = (int) ($top['home_goals'] ?? 0) + (int) ($top['guest_goals'] ?? 0);
				$gCur = (int) ($m['home_goals'] ?? 0) + (int) ($m['guest_goals'] ?? 0);
				if ($gCur > $gTop) {
					$top = $m;
				}
			}
		}
		if ($minTs !== PHP_INT_MAX) {
			$hero['date_from'] = date('d.m.Y', $minTs);
		}
		if ($maxTs > 0) {
			$hero['date_to'] = date('d.m.Y', $maxTs);
		}
		if ($hero['date_from'] !== '' && $hero['date_to'] !== '') {
			$hero['date_label'] = ($hero['date_from'] === $hero['date_to']) ? $hero['date_from'] : ($hero['date_from'] . ' - ' . $hero['date_to']);
		} elseif ($hero['date_from'] !== '') {
			$hero['date_label'] = $hero['date_from'];
		}
		if ($top) {
			$hero['top_match'] = (string) ($top['home_team'] ?? '') . ' vs ' . (string) ($top['guest_team'] ?? '');
		}
		$hero['cliffhanger'] = 'Mehrere Teams im direkten Duell um wichtige Punkte.';
		return $hero;
	}

	private function buildStoryline($matches) {
		if (!count($matches)) {
			return '';
		}
		$m = $matches[0];
		if ((int) ($m['simulated'] ?? 0) === 1) {
			$winner = '';
			if ((int) ($m['home_goals'] ?? 0) > (int) ($m['guest_goals'] ?? 0)) {
				$winner = (string) ($m['home_team'] ?? '');
			} elseif ((int) ($m['guest_goals'] ?? 0) > (int) ($m['home_goals'] ?? 0)) {
				$winner = (string) ($m['guest_team'] ?? '');
			}
			if ($winner !== '') {
				return $winner . ' setzt ein Statement im aktuellen Spieltag.';
			}
		}
		return 'Spannung pur: enge Duelle und viel Bewegung in der Tabelle.';
	}

	private function buildLiveTable($seasonId, $leagueId, $matchday) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$matchday = (int) $matchday;
		$out = array('rows' => array(), 'is_live' => false);
		if ($seasonId < 1 || $leagueId < 1) {
			return $out;
		}

		$teams = array();
		$rTeams = $this->_db->querySelect('id,name,bild', 'verein', 'liga_id = %d AND status = \'1\' ORDER BY name ASC', $leagueId);
		while ($row = $rTeams->fetch_array()) {
			$tid = (int) ($row['id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$teams[$tid] = array(
				'team_id' => $tid,
				'name' => (string) ($row['name'] ?? ''),
				'logo' => (string) ($row['bild'] ?? ''),
				'pts' => 0,
				'gd' => 0,
				'gf' => 0
			);
		}
		$rTeams->free();

		$simCondition = "saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$params = array($seasonId);
		if ($matchday > 0) {
			$simCondition .= ' AND spieltag <= %d';
			$params[] = $matchday;
		}
		$rMatches = $this->_db->querySelect('spieltag,home_verein,gast_verein,home_tore,gast_tore', 'spiel', $simCondition, $params);
		while ($m = $rMatches->fetch_array()) {
			$h = (int) ($m['home_verein'] ?? 0);
			$g = (int) ($m['gast_verein'] ?? 0);
			if (!isset($teams[$h]) || !isset($teams[$g])) {
				continue;
			}
			$hg = (int) ($m['home_tore'] ?? 0);
			$gg = (int) ($m['gast_tore'] ?? 0);

			$teams[$h]['gf'] += $hg;
			$teams[$h]['gd'] += ($hg - $gg);
			$teams[$g]['gf'] += $gg;
			$teams[$g]['gd'] += ($gg - $hg);
			if ($hg > $gg) {
				$teams[$h]['pts'] += 3;
			} elseif ($hg < $gg) {
				$teams[$g]['pts'] += 3;
			} else {
				$teams[$h]['pts'] += 1;
				$teams[$g]['pts'] += 1;
			}
		}
		$rMatches->free();

		$current = array_values($teams);
		usort($current, function($a, $b) {
			if ((int) $a['pts'] !== (int) $b['pts']) return ((int) $b['pts']) <=> ((int) $a['pts']);
			if ((int) $a['gd'] !== (int) $b['gd']) return ((int) $b['gd']) <=> ((int) $a['gd']);
			if ((int) $a['gf'] !== (int) $b['gf']) return ((int) $b['gf']) <=> ((int) $a['gf']);
			return strcasecmp((string) $a['name'], (string) $b['name']);
		});

		$prevRanks = array();
		if ($matchday > 1) {
			$prev = $this->buildLiveTable($seasonId, $leagueId, $matchday - 1);
			foreach ((array) $prev['rows'] as $row) {
				$prevRanks[(int) ($row['team_id'] ?? 0)] = (int) ($row['position'] ?? 0);
			}
		}

		$position = 0;
		foreach ($current as $row) {
			$position++;
			$tid = (int) $row['team_id'];
			$prevPos = isset($prevRanks[$tid]) ? (int) $prevRanks[$tid] : $position;
			$delta = $prevPos - $position;
			$movement = 'same';
			if ($delta > 0) {
				$movement = 'up';
			} elseif ($delta < 0) {
				$movement = 'down';
			}
			$out['rows'][] = array(
				'team_id' => $tid,
				'position' => $position,
				'name' => (string) $row['name'],
				'logo' => (string) $row['logo'],
				'points' => (int) $row['pts'],
				'movement' => $movement
			);
		}

		if ($matchday > 0) {
			$rLive = $this->_db->querySelect(
				'COUNT(*) AS hits',
				'spiel',
				"saison_id = %d AND spieltyp = 'Ligaspiel' AND spieltag = %d AND berechnet != '1' AND minutes > 0",
				array($seasonId, $matchday),
				1
			);
			$liveRow = $rLive->fetch_array();
			$rLive->free();
			$out['is_live'] = ((int) ($liveRow['hits'] ?? 0) > 0);
		}
		return $out;
	}
}

?>