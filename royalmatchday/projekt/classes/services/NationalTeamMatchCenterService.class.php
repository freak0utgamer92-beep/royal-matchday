<?php

class NationalTeamMatchCenterService {
	public static function build(WebSoccer $websoccer, DbConnection $db, $teamType = 'first', $applyFilters = true) {
		$isU19 = ($teamType === 'u19');
		$teamId = (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($websoccer, $db, $teamType);
		if ($teamId < 1) {
			throw new Exception(getMessage('nationalteams_user_requires_team'));
		}

		$team = TeamsDataService::getTeamById($websoccer, $db, $teamId);
		$players = NationalteamsDataService::getNationalPlayersOfTeamByPosition($websoccer, $db, $teamId);
		$dashboard = NationalteamsDataService::getCoachDashboard($websoccer, $db, $teamId, $players, $isU19 ? 23 : 26);
		$flatPlayers = array();
		foreach ($players as $rows) foreach ($rows as $player) $flatPlayers[] = $player;
		$ageSum = 0;
		foreach ($flatPlayers as $player) $ageSum += (int) ($player['age'] ?? 0);
		$dashboard['avg_age'] = count($flatPlayers) ? round($ageSum / count($flatPlayers), 1) : 0;
		$dashboard['chemistry'] = max(0, min(100, (int) round(((int) $dashboard['avg_form'] + (int) $dashboard['avg_fitness']) / 2)));

		$ranking = self::ranking($db, $teamId, $isU19);
		$allMatches = self::matches($websoccer, $db, $teamId);
		$dashboard['trust'] = self::trainerTrust($allMatches, $teamId);
		$filters = self::filters($websoccer, $allMatches, $applyFilters);
		$matches = array();
		foreach ($allMatches as $match) {
			if ($applyFilters && !self::matchesFilter($match, $filters, $teamId)) continue;
			$matches[] = self::decorateMatch($match, $teamId, $isU19);
		}

		$nextMatch = null;
		foreach ($allMatches as $match) {
			if ((int) $match['simulated'] !== 1 && (int) $match['date'] >= time()) {
				$nextMatch = self::decorateMatch($match, $teamId, $isU19);
				break;
			}
		}

		return array(
			'national_mc_team' => $team,
			'national_mc_team_id' => $teamId,
			'national_mc_is_u19' => $isU19,
			'national_mc_dashboard' => $dashboard,
			'national_mc_ranking' => $ranking,
			'national_mc_matches' => $matches,
			'national_mc_next_match' => $nextMatch,
			'national_mc_filters' => $filters,
			'national_mc_competition' => self::currentCompetition($db, $teamId, $isU19),
		);
	}

	private static function matches(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$where = "(M.home_verein = %d OR M.gast_verein = %d) AND HOME.nationalteam = '1' AND GUEST.nationalteam = '1' ORDER BY M.datum DESC, M.id DESC";
		$matches = MatchesDataService::getMatchesByCondition($websoccer, $db, $where, array($teamId, $teamId), '250');
		$meta = self::matchMeta($db, $matches);
		foreach ($matches as &$match) {
			$id = (int) $match['id'];
			if (isset($meta[$id])) $match = array_merge($match, $meta[$id]);
			$match['competition_key'] = self::competitionKey($match);
			$match['competition_label'] = self::competitionLabel($match);
		}
		unset($match);
		usort($matches, function($a, $b) {
			$aUpcoming = ((int) $a['simulated'] !== 1 && (int) $a['date'] >= time());
			$bUpcoming = ((int) $b['simulated'] !== 1 && (int) $b['date'] >= time());
			if ($aUpcoming !== $bUpcoming) return $aUpcoming ? -1 : 1;
			if ($aUpcoming) return (int) $a['date'] - (int) $b['date'];
			return (int) $b['date'] - (int) $a['date'];
		});
		return $matches;
	}

	private static function matchMeta(DbConnection $db, array $matches) {
		$ids = array();
		foreach ($matches as $match) $ids[] = (int) $match['id'];
		if (!count($ids)) return array();
		$columns = array('id' => 'id');
		foreach (array('saison_id','stadion_id','neutral_venue','pokalgruppe') as $column) {
			if (MatchesDataService::spielTableHasColumn($db, $column)) $columns[$column] = $column;
		}
		$result = $db->querySelect($columns, 'spiel', 'id IN (' . implode(',', $ids) . ')', array(), count($ids));
		$rows = array(); $stadiumIds = array();
		while ($row = $result->fetch_array()) {
			$rows[(int) $row['id']] = $row;
			if (!empty($row['stadion_id'])) $stadiumIds[] = (int) $row['stadion_id'];
		}
		$result->free();
		$stadiums = array();
		if (count($stadiumIds)) {
			$stadiumIds = array_values(array_unique($stadiumIds));
			$r = $db->querySelect('id,name,stadt', 'stadion', 'id IN (' . implode(',', $stadiumIds) . ')', array(), count($stadiumIds));
			while ($s = $r->fetch_array()) $stadiums[(int) $s['id']] = trim((string) $s['name'] . (strlen((string) ($s['stadt'] ?? '')) ? ', ' . $s['stadt'] : ''));
			$r->free();
		}
		foreach ($rows as &$row) $row['stadium'] = isset($stadiums[(int) ($row['stadion_id'] ?? 0)]) ? $stadiums[(int) $row['stadion_id']] : '';
		unset($row);
		return $rows;
	}

	private static function decorateMatch(array $match, $teamId, $isU19) {
		$isHome = ((int) $match['home_id'] === (int) $teamId);
		$match['is_home'] = $isHome;
		$match['venue'] = !empty($match['neutral_venue']) ? 'neutral' : ($isHome ? 'home' : 'away');
		$match['formation_missing'] = $isHome ? (int) $match['home_noformation'] : (int) $match['guest_noformation'];
		$match['formation_page'] = $isU19 ? 'nationalformation-u19' : 'formation';
		$match['formation_query'] = ($isU19 ? 'nationalteam=u19&id=' : 'nationalteam=1&id=') . (int) $match['id'];
		$match['result_status'] = '';
		if ((int) $match['simulated'] === 1) {
			$own = $isHome ? (int) $match['home_goals'] : (int) $match['guest_goals'];
			$other = $isHome ? (int) $match['guest_goals'] : (int) $match['home_goals'];
			$match['result_status'] = $own > $other ? 'win' : ($own < $other ? 'loss' : 'draw');
		}
		return $match;
	}

	private static function filters(WebSoccer $websoccer, array $matches, $applyFilters) {
		$competition = $applyFilters ? strtolower(trim((string) $websoccer->getRequestParameter('competition'))) : 'all';
		$venue = $applyFilters ? strtolower(trim((string) $websoccer->getRequestParameter('venue'))) : 'all';
		$season = $applyFilters ? (int) $websoccer->getRequestParameter('season') : 0;
		if (!in_array($competition, array('all','world-cup','euro','nations','qualification','friendly'), true)) $competition = 'all';
		if (!in_array($venue, array('all','home','away','neutral'), true)) $venue = 'all';
		$seasons = array();
		foreach ($matches as $match) if (!empty($match['saison_id'])) $seasons[(int) $match['saison_id']] = date('Y', (int) $match['date']);
		krsort($seasons);
		return array('competition' => $competition, 'venue' => $venue, 'season' => $season, 'seasons' => $seasons);
	}

	private static function matchesFilter(array $match, array $filters, $teamId) {
		if ($filters['competition'] !== 'all' && $match['competition_key'] !== $filters['competition']) return false;
		if ($filters['season'] > 0 && (int) ($match['saison_id'] ?? 0) !== (int) $filters['season']) return false;
		$venue = !empty($match['neutral_venue']) ? 'neutral' : (((int) $match['home_id'] === (int) $teamId) ? 'home' : 'away');
		return $filters['venue'] === 'all' || $filters['venue'] === $venue;
	}

	private static function competitionKey(array $match) {
		$text = self::lower(trim((string) ($match['cup_name'] ?? '') . ' ' . (string) ($match['cup_round'] ?? '') . ' ' . (string) ($match['type'] ?? '')));
		if (strpos($text, 'freund') !== false || strpos($text, 'friendly') !== false) return 'friendly';
		if (strpos($text, 'nations') !== false) return 'nations';
		if (strpos($text, 'quali') !== false) return 'qualification';
		if (strpos($text, 'weltmeister') !== false || preg_match('/(^|\s)wm(\s|$)/', $text)) return 'world-cup';
		if (strpos($text, 'europameister') !== false || preg_match('/(^|\s)em(\s|$)/', $text)) return 'euro';
		return (strpos($text, 'pokal') !== false || strpos($text, 'cup') !== false) ? 'qualification' : 'friendly';
	}

	private static function competitionLabel(array $match) {
		$name = trim((string) ($match['cup_name'] ?? ''));
		if (strlen($name)) return $name;
		$key = self::competitionKey($match);
		$labels = array('world-cup'=>'Weltmeisterschaft','euro'=>'Europameisterschaft','nations'=>'Nations League','qualification'=>'Qualifikation','friendly'=>'Freundschaft');
		return $labels[$key];
	}

	private static function ranking(DbConnection $db, $teamId, $isU19) {
		if ($isU19) return array('rank' => 0, 'delta' => 0, 'points' => 0);
		$sql = "SELECT R.points,(SELECT COUNT(*)+1 FROM nationalteam_ranking X WHERE X.points>R.points) AS current_rank," .
			"COALESCE((SELECT H.old_rank-H.new_rank FROM nationalteam_ranking_history H WHERE H.team_id=R.team_id AND H.old_rank>0 AND H.new_rank>0 ORDER BY H.created_at DESC,H.id DESC LIMIT 1),0) AS rank_delta FROM nationalteam_ranking R WHERE R.team_id=" . (int) $teamId . " LIMIT 1";
		$result = @$db->connection->query($sql);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		return array('rank'=>(int) ($row['current_rank'] ?? 0),'delta'=>(int) ($row['rank_delta'] ?? 0),'points'=>(float) ($row['points'] ?? 0));
	}

	private static function trainerTrust(array $matches, $teamId) {
		$score = 72; $seen = 0;
		foreach ($matches as $match) {
			if ((int) $match['simulated'] !== 1) continue;
			$isHome = ((int) $match['home_id'] === (int) $teamId);
			$own = $isHome ? (int) $match['home_goals'] : (int) $match['guest_goals'];
			$other = $isHome ? (int) $match['guest_goals'] : (int) $match['home_goals'];
			$score += $own > $other ? 5 : ($own < $other ? -5 : 1);
			if (++$seen >= 8) break;
		}
		return max(0, min(100, $score));
	}

	private static function currentCompetition(DbConnection $db, $teamId, $isU19) {
		$age = $isU19 ? 'u19' : 'senior';
		$sql = "SELECT T.id,T.name,T.status,T.competition_type,P.group_name FROM nationalteam_tournament_participant P INNER JOIN nationalteam_tournament T ON T.id=P.tournament_id WHERE P.team_id=" . (int) $teamId . " AND T.age_category='" . $age . "' ORDER BY (T.status='active') DESC,T.start_ts DESC,T.id DESC LIMIT 1";
		$result = @$db->connection->query($sql);
		$competition = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		if (!$competition) return null;
		$competition['standings'] = self::competitionStandings($db, (int) $competition['id'], (string) $competition['group_name'], $teamId);
		return $competition;
	}

	private static function competitionStandings(DbConnection $db, $tournamentId, $group, $ownTeamId) {
		if (!strlen($group)) return array();
		$sql = "SELECT P.team_id,V.name,V.bild FROM nationalteam_tournament_participant P INNER JOIN verein V ON V.id=P.team_id WHERE P.tournament_id=" . (int) $tournamentId . " AND P.group_name='" . $db->connection->real_escape_string($group) . "' ORDER BY V.name ASC";
		$result = @$db->connection->query($sql); $table = array();
		if (!$result) return array();
		while ($row = $result->fetch_assoc()) $table[(int) $row['team_id']] = array('team_id'=>(int) $row['team_id'],'name'=>$row['name'],'picture'=>$row['bild'],'played'=>0,'gf'=>0,'ga'=>0,'points'=>0,'own'=>(int) $row['team_id']===(int) $ownTeamId);
		$result->free();
		if (!count($table)) return array();
		$ids = implode(',', array_keys($table));
		$q = "SELECT home_verein,gast_verein,home_tore,gast_tore FROM spiel WHERE nationalteam_tournament_id=" . (int) $tournamentId . " AND berechnet='1' AND home_verein IN (" . $ids . ") AND gast_verein IN (" . $ids . ")";
		$r = @$db->connection->query($q);
		if ($r) while ($m = $r->fetch_assoc()) {
			$h=(int)$m['home_verein'];$g=(int)$m['gast_verein'];$hg=(int)$m['home_tore'];$gg=(int)$m['gast_tore'];
			$table[$h]['played']++;$table[$g]['played']++;$table[$h]['gf']+=$hg;$table[$h]['ga']+=$gg;$table[$g]['gf']+=$gg;$table[$g]['ga']+=$hg;
			if($hg>$gg)$table[$h]['points']+=3;elseif($gg>$hg)$table[$g]['points']+=3;else{$table[$h]['points']++;$table[$g]['points']++;}
		}
		if ($r) $r->free();
		$table = array_values($table);
		usort($table,function($a,$b){if($a['points']!==$b['points'])return $b['points']-$a['points'];$agd=$a['gf']-$a['ga'];$bgd=$b['gf']-$b['ga'];if($agd!==$bgd)return $bgd-$agd;return $b['gf']-$a['gf'];});
		foreach ($table as $i => &$row) $row['rank']=$i+1;
		return array_slice($table,0,5);
	}

	private static function lower($text) {
		return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
	}
}

?>
