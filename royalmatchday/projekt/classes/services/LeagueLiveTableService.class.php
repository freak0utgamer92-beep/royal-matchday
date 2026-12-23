<?php

/**
 * Recomputes league standings from simulated matches (live table) for display when
 * verein.sa_* columns lag behind the current matchday.
 */
class LeagueLiveTableService {

	/**
	 * @param array<int,array<string,mixed>> $teams Rows from TeamsDataService::getTeamsOfLeagueOrderedByTableCriteria
	 * @return array<int,array<string,mixed>>
	 */
	public static function applyLiveStandingsToTeams(DbConnection $db, $seasonId, array $teams, $matchday = 0) {
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($seasonId < 1 || !count($teams)) {
			return $teams;
		}
		if ($matchday < 1 && class_exists('LeagueTablePresentationService')) {
			$matchday = LeagueTablePresentationService::getCurrentMatchday($db, $seasonId);
		}

		$byId = array();
		foreach ($teams as $team) {
			$tid = (int) ($team['id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$team['score'] = 0;
			$team['goals'] = 0;
			$team['goals_received'] = 0;
			$team['goals_diff'] = 0;
			$team['wins'] = 0;
			$team['defeats'] = 0;
			$team['draws'] = 0;
			$team['matches'] = 0;
			$byId[$tid] = $team;
		}
		if (!count($byId)) {
			return $teams;
		}

		$cond = "saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$params = array($seasonId);
		if ($matchday > 0) {
			$cond .= ' AND spieltag <= %d';
			$params[] = $matchday;
		}
		$r = $db->querySelect('home_verein,gast_verein,home_tore,gast_tore', 'spiel', $cond, $params);
		while ($m = $r->fetch_array()) {
			$h = (int) ($m['home_verein'] ?? 0);
			$g = (int) ($m['gast_verein'] ?? 0);
			if (!isset($byId[$h]) || !isset($byId[$g])) {
				continue;
			}
			$hg = (int) ($m['home_tore'] ?? 0);
			$gg = (int) ($m['gast_tore'] ?? 0);

			$byId[$h]['matches']++;
			$byId[$g]['matches']++;
			$byId[$h]['goals'] += $hg;
			$byId[$h]['goals_received'] += $gg;
			$byId[$g]['goals'] += $gg;
			$byId[$g]['goals_received'] += $hg;

			if ($hg > $gg) {
				$byId[$h]['score'] += 3;
				$byId[$h]['wins']++;
				$byId[$g]['defeats']++;
			} elseif ($hg < $gg) {
				$byId[$g]['score'] += 3;
				$byId[$g]['wins']++;
				$byId[$h]['defeats']++;
			} else {
				$byId[$h]['score']++;
				$byId[$g]['score']++;
				$byId[$h]['draws']++;
				$byId[$g]['draws']++;
			}
		}
		$r->free();

		foreach ($byId as $tid => $team) {
			$byId[$tid]['goals_diff'] = (int) $team['goals'] - (int) $team['goals_received'];
		}

		$out = array_values($byId);
		usort($out, function ($a, $b) {
			$cmp = ((int) $b['score']) <=> ((int) $a['score']);
			if ($cmp !== 0) {
				return $cmp;
			}
			$cmp = ((int) $b['goals_diff']) <=> ((int) $a['goals_diff']);
			if ($cmp !== 0) {
				return $cmp;
			}
			$cmp = ((int) $b['wins']) <=> ((int) $a['wins']);
			if ($cmp !== 0) {
				return $cmp;
			}
			$cmp = ((int) $b['draws']) <=> ((int) $a['draws']);
			if ($cmp !== 0) {
				return $cmp;
			}
			$cmp = ((int) $b['goals']) <=> ((int) $a['goals']);
			if ($cmp !== 0) {
				return $cmp;
			}
			return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
		});

		return $out;
	}
}
