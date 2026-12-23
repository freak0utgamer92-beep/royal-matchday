<?php

/**
 * Read model for the public manager profile. All career statistics are limited
 * to the manager's recorded career stations, so later club results do not leak
 * into a former manager's profile.
 */
class ManagerProfileDataService {
	public static function build(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId, array $user) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return array();
		}

		if (class_exists('UserCareerDataService')) {
			UserCareerDataService::ensureUserCareer($db, $userId);
		}
		$entries = class_exists('UserCareerDataService')
			? UserCareerDataService::getEntriesForUser($db, $userId) : array();
		$currentTeam = self::getCurrentTeam($db, $userId);
		$career = array();
		$summary = self::emptyStats();
		$competitions = array();
		$clubs = array();

		foreach ($entries as $entry) {
			$teamId = (int) ($entry['team_id'] ?? 0);
			$dateFrom = (int) ($entry['date_from'] ?? 0);
			$dateTo = !empty($entry['date_to']) ? (int) $entry['date_to'] : null;
			if ($teamId < 1 || $dateFrom < 1) {
				continue;
			}
			$stats = self::queryPeriodStats($db, $teamId, $dateFrom, $dateTo);
			$details = self::queryCompetitionStats($db, $teamId, $dateFrom, $dateTo);
			$achievements = self::queryPeriodAchievements($db, $userId, $teamId, $dateFrom, $dateTo);
			$team = self::getTeam($db, $teamId);
			$item = array_merge($entry, $team, $stats, $achievements, array(
				'competition_details' => $details,
				'win_rate' => $stats['matches'] > 0 ? round(100 * $stats['wins'] / $stats['matches'], 1) : 0,
			));
			$career[] = $item;
			self::addStats($summary, $stats);

			if (!isset($clubs[$teamId])) {
				$clubs[$teamId] = array_merge($team, self::emptyStats(), array('team_id' => $teamId, 'titles' => 0));
			}
			self::addStats($clubs[$teamId], $stats);
			$clubs[$teamId]['titles'] += (int) $achievements['titles_count'];

			foreach ($details as $detail) {
				$key = (string) $detail['comp_name'];
				if (!isset($competitions[$key])) {
					$competitions[$key] = array_merge(array(
						'comp_name' => $key,
						'logo_path' => (string) ($detail['logo_path'] ?? '')
					), self::emptyStats());
				}
				if ($competitions[$key]['logo_path'] === '' && !empty($detail['logo_path'])) {
					$competitions[$key]['logo_path'] = (string) $detail['logo_path'];
				}
				self::addStats($competitions[$key], $detail);
			}
		}

		$summary['win_rate'] = $summary['matches'] > 0 ? round(100 * $summary['wins'] / $summary['matches'], 1) : 0;
		$summary['points_per_match'] = $summary['matches'] > 0
			? round((3 * $summary['wins'] + $summary['draws']) / $summary['matches'], 2) : 0;
		foreach ($competitions as &$competition) {
			$competition['win_rate'] = $competition['matches'] > 0
				? round(100 * $competition['wins'] / $competition['matches'], 1) : 0;
		}
		unset($competition);
		foreach ($clubs as &$club) {
			$club['win_rate'] = $club['matches'] > 0 ? round(100 * $club['wins'] / $club['matches'], 1) : 0;
		}
		unset($club);

		$titles = self::getTitles($db, $userId, $career);
		$summary['titles'] = 0;
		foreach ($titles as $title) {
			$summary['titles'] += (int) $title['count'];
		}

		$legacy = class_exists('ManagerLegacyService')
			? ManagerLegacyService::getProfile($websoccer, $db, $i18n, $userId) : array();
		$loyalty = (class_exists('ManagerLoyaltyService') && ManagerLoyaltyService::isEnabled())
			? ManagerLoyaltyService::getProfile($db, $i18n, $userId) : array();
		$reputation = class_exists('ManagerReputationService')
			? ManagerReputationService::build($db, $userId, array_merge($legacy, array(
				'matches_total' => $summary['matches'], 'wins_total' => $summary['wins'],
				'win_rate' => (int) round($summary['win_rate']), 'titles_total' => $summary['titles'],
				'clubs_total' => count($clubs),
			)), $loyalty) : array();

		$repScore = 0;
		$dimensions = (array) ($reputation['dimensions'] ?? array());
		foreach ($dimensions as $dimension) {
			$repScore += (int) ($dimension['score'] ?? 0);
		}
		$repScore = count($dimensions) ? (int) round($repScore / count($dimensions)) : 0;
		require_once __DIR__.'/RmdAwardPrestige.class.php';
		$repScore = min(100,$repScore+RmdAwardPrestige::bonus($db,'reputation_points',(int)$userId,time()));
		$legacyPoints = (int) ($legacy['legacy_points'] ?? 0);
		$rank = self::getWorldRank($db, $userId, $legacyPoints);
		$boardTrust = 100;
		if ((int) ($currentTeam['team_id'] ?? 0) > 0 && class_exists('BoardManagementService')) {
			$resolvedTrust = BoardManagementService::getBoardTrustPercent(
				$websoccer, $db, (int) $currentTeam['team_id'], $userId
			);
			if ($resolvedTrust !== null) {
				$boardTrust = (int) $resolvedTrust;
			}
		}

		$registration = (int) ($user['registration_date'] ?? 0);
		$careerStart = 0;
		foreach ($career as $station) {
			$stationStart = (int) ($station['date_from'] ?? 0);
			if ($stationStart > 0 && ($careerStart < 1 || $stationStart < $careerStart)) {
				$careerStart = $stationStart;
			}
		}
		// Imported legacy users can have datum_anmeldung = 0. Their first persisted
		// career station is the reliable start of the visible manager career.
		if ($registration < 946684800 && $careerStart > 0) {
			$registration = $careerStart;
		}
		$careerDays = $registration > 0 ? max(1, (int) floor((getNowAsTimestamp() - $registration) / 86400) + 1) : 0;
		$level = max(1, (int) ($user['highscore'] ?? 0));
		$reputationPoints = max($legacyPoints, $repScore * 100);
		$levelTarget = 10000;
		$levelProgress = min(100, (int) round(100 * $reputationPoints / $levelTarget));
		$awards = (class_exists('ManagerSeasonAwardService') && ManagerSeasonAwardService::isEnabled())
			? self::aggregateAwards(ManagerSeasonAwardService::getUserAwards($db, $i18n, $userId, 50)) : array();
		$milestones = (class_exists('ManagerAchievementService') && ManagerAchievementService::isEnabled())
			? ManagerAchievementService::syncAndGetCabinet($websoccer, $db, $i18n, $userId, array_merge($legacy, array(
				'matches_total' => $summary['matches'], 'titles_total' => $summary['titles']
			))) : array();
		$currentTeamId = (int) ($currentTeam['team_id'] ?? 0);
		$fanProfile = ($currentTeamId > 0 && class_exists('FanEcosystemService'))
			? FanEcosystemService::getProfileForClub($websoccer, $db, $currentTeamId) : array();
		$currentTeam['fans'] = (int) ($fanProfile['fans_total'] ?? ($currentTeam['fans_estimate'] ?? 0));
		$currentTeam['club_value'] = (int) ($currentTeam['finanz_budget'] ?? 0) + ((int) ($currentTeam['strength'] ?? 0) * 1000000);
		$currentTeam['team_chemistry'] = max(40, min(100, (int) round(55 + ((int) ($currentTeam['strength'] ?? 50) / 2))));
		$history = self::getHistoryEvents($db, $userId, $career, $awards, $milestones);

		return array(
			'current_team' => $currentTeam,
			'career' => $career,
			'summary' => $summary,
			'competitions' => array_values($competitions),
			'clubs' => array_values($clubs),
			'titles' => $titles,
			'seasons' => self::getSeasonHistory($db, $userId),
			'awards' => $awards,
			'milestones' => $milestones,
			'reputation' => $reputation,
			'reputation_score' => $repScore,
			'legacy_points' => $legacyPoints,
			'reputation_points' => $reputationPoints,
			'level_target' => $levelTarget,
			'world_rank' => $rank,
			'level' => $level,
			'level_progress' => $levelProgress,
			'registration_date' => $registration,
			'career_days' => $careerDays,
			'board_trust' => max(0, min(100, $boardTrust)),
			'fan_popularity' => max(0, min(100, (int) ($user['popularity'] ?? 0))),
			'job_security' => self::jobSecurity(max(0, min(100, $boardTrust))),
			'form' => self::getRecentForm($db, $currentTeamId),
			'recent_matches' => self::getRecentMatches($db, $currentTeamId, 5),
			'next_match' => ($currentTeamId > 0 && class_exists('MatchesDataService'))
				? MatchesDataService::getNextSeniorSidebarMatch($websoccer, $db, $currentTeamId) : null,
			'season_stats' => self::getSeasonStatistics($db, $career),
			'venue_stats' => self::getVenueStatistics($db, $career),
			'result_distribution' => self::getResultDistribution($db, $career),
			'history_events' => $history,
			'history_summary' => self::summarizeHistory($history, count($career), $summary['matches'], $careerDays),
			'records' => self::getRecords($db, $career),
		);
	}

	private static function emptyStats() {
		return array('matches' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'goals_for' => 0, 'goals_against' => 0);
	}

	private static function addStats(array &$target, array $source) {
		foreach (array('matches','wins','draws','losses','goals_for','goals_against') as $key) {
			$target[$key] = (int) ($target[$key] ?? 0) + (int) ($source[$key] ?? 0);
		}
	}

	private static function getCurrentTeam(DbConnection $db, $userId) {
		$sql = "SELECT V.id AS team_id,V.name AS team_name,V.bild AS team_logo,V.color_primary,V.color_secondary,"
			. "V.finanz_budget,V.strength,V.st_spiele,L.name AS league_name,S.name AS stadium_name,S.picture AS stadium_picture "
			. "FROM verein V LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON S.id=V.stadion_id "
			. "WHERE V.user_id=" . (int) $userId . " AND V.status='1' AND V.nationalteam='0' "
			. "ORDER BY V.is_reserve ASC,V.id ASC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : array();
		if ($r) { $r->free(); }
		$row = is_array($row) ? $row : array();
		$row['color_primary'] = self::safeColor($row['color_primary'] ?? '', '#d5aa48');
		$row['color_secondary'] = self::safeColor($row['color_secondary'] ?? '', '#274b84');
		return $row;
	}

	private static function aggregateAwards(array $rows) {
		$grouped = array();
		foreach ($rows as $row) {
			$key = (string) ($row['award_key'] ?? $row['award_label'] ?? 'award');
			if (!isset($grouped[$key])) {
				$grouped[$key] = array_merge($row, array('count' => 0, 'years' => array(), 'teams' => array()));
			}
			$grouped[$key]['count']++;
			$season = trim((string) ($row['season_name'] ?? ''));
			$team = trim((string) ($row['team_name'] ?? ''));
			if ($season !== '') { $grouped[$key]['years'][$season] = $season; }
			if ($team !== '') { $grouped[$key]['teams'][$team] = $team; }
		}
		$out = array_values($grouped);
		foreach ($out as &$row) {
			$row['year_labels'] = implode(' · ', array_values($row['years']));
			$row['team_labels'] = implode(' · ', array_values($row['teams']));
			unset($row['years'], $row['teams']);
		}
		unset($row);
		return $out;
	}

	private static function getTeam(DbConnection $db, $teamId) {
		$res = $db->querySelect('V.id AS team_id,V.name AS team_name,V.bild AS team_logo,L.name AS league_name',
			'verein V LEFT JOIN liga L ON L.id=V.liga_id', 'V.id=%d', (int) $teamId, 1);
		$row = $res ? $res->fetch_array() : array();
		if ($res) { $res->free(); }
		return is_array($row) ? $row : array();
	}

	private static function safeColor($value, $fallback) {
		$value = trim((string) $value);
		return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;
	}

	private static function periodWhere($teamId, $dateFrom, $dateTo) {
		$where = "M.berechnet='1' AND M.spieltyp<>'Freundschaft' AND (M.home_verein=" . (int) $teamId
			. " OR M.gast_verein=" . (int) $teamId . ") AND M.datum >= " . (int) $dateFrom;
		if ($dateTo) { $where .= ' AND M.datum <= ' . (int) $dateTo; }
		return $where;
	}

	private static function queryPeriodStats(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		$t = (int) $teamId;
		$sql = "SELECT COUNT(*) matches,"
			. "SUM(CASE WHEN (M.home_verein={$t} AND M.home_tore>M.gast_tore) OR (M.gast_verein={$t} AND M.gast_tore>M.home_tore) THEN 1 ELSE 0 END) wins,"
			. "SUM(CASE WHEN M.home_tore=M.gast_tore THEN 1 ELSE 0 END) draws,"
			. "SUM(CASE WHEN (M.home_verein={$t} AND M.home_tore<M.gast_tore) OR (M.gast_verein={$t} AND M.gast_tore<M.home_tore) THEN 1 ELSE 0 END) losses,"
			. "SUM(CASE WHEN M.home_verein={$t} THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) goals_for,"
			. "SUM(CASE WHEN M.home_verein={$t} THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) goals_against "
			. "FROM spiel M WHERE " . self::periodWhere($t, $dateFrom, $dateTo);
		$r = @$db->connection->query($sql); $row = $r ? $r->fetch_assoc() : array(); if ($r) { $r->free(); }
		return array_map('intval', array_merge(self::emptyStats(), is_array($row) ? $row : array()));
	}

	private static function queryCompetitionStats(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		$t = (int) $teamId;
		$sql = "SELECT CASE WHEN M.spieltyp='Ligaspiel' THEN COALESCE(L.name,'Liga') ELSE COALESCE(M.pokalname,'Pokal') END comp_name,"
			. "MAX(CASE WHEN M.spieltyp='Ligaspiel' THEN L.logo ELSE '' END) league_logo,"
			. "COUNT(*) matches,SUM(CASE WHEN (M.home_verein={$t} AND M.home_tore>M.gast_tore) OR (M.gast_verein={$t} AND M.gast_tore>M.home_tore) THEN 1 ELSE 0 END) wins,"
			. "SUM(CASE WHEN M.home_tore=M.gast_tore THEN 1 ELSE 0 END) draws,"
			. "SUM(CASE WHEN (M.home_verein={$t} AND M.home_tore<M.gast_tore) OR (M.gast_verein={$t} AND M.gast_tore<M.home_tore) THEN 1 ELSE 0 END) losses,"
			. "SUM(CASE WHEN M.home_verein={$t} THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) goals_for,"
			. "SUM(CASE WHEN M.home_verein={$t} THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) goals_against "
			. "FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id WHERE " . self::periodWhere($t, $dateFrom, $dateTo)
			. " GROUP BY comp_name ORDER BY matches DESC";
		$grouped = array(); $r = @$db->connection->query($sql);
		if ($r) { while ($row = $r->fetch_assoc()) {
			$name = self::normalizeCompetitionName($row['comp_name'] ?? '');
			if (!isset($grouped[$name])) {
				$grouped[$name] = array_merge(self::emptyStats(), array(
					'comp_name' => $name,
					'logo_path' => self::competitionLogoPath($db, $name, (string) ($row['league_logo'] ?? ''))
				));
			}
			self::addStats($grouped[$name], $row);
		} $r->free(); }
		return array_values($grouped);
	}

	private static function queryPeriodAchievements(DbConnection $db, $userId, $teamId, $dateFrom, $dateTo) {
		$where = 'A.user_id='.(int)$userId.' AND A.team_id='.(int)$teamId.' AND A.date_recorded>='.(int)$dateFrom;
		if ($dateTo) { $where .= ' AND A.date_recorded<='.(int)$dateTo; }
		$sql = "SELECT SUM(CASE WHEN A.season_id IS NOT NULL AND A.rank=1 THEN 1 ELSE 0 END) league_titles,"
			. "GROUP_CONCAT(DISTINCT CASE WHEN A.season_id IS NOT NULL THEN A.rank END ORDER BY A.rank) league_ranks,"
			. "MAX(CR.name) cup_round FROM achievement A LEFT JOIN cup_round CR ON CR.id=A.cup_round_id WHERE {$where}";
		$r=@$db->connection->query($sql); $row=$r?$r->fetch_assoc():array(); if($r){$r->free();}
		$league=(int)($row['league_titles']??0); $cup=self::countPeriodCupWins($db, $teamId, $dateFrom, $dateTo);
		return array('league_ranks'=>(string)($row['league_ranks']??''),'cup_round'=>(string)($row['cup_round']??''),
			'league_titles'=>$league,'cup_titles'=>$cup,'titles_count'=>$league+$cup);
	}

	private static function getTitles(DbConnection $db, $userId, array $career) {
		$rows = array();
		$sql = "SELECT L.name title_name,L.id league_id,L.logo league_logo,S.name season_name,A.team_id "
			. "FROM achievement A INNER JOIN saison S ON S.id=A.season_id INNER JOIN liga L ON L.id=S.liga_id "
			. "WHERE A.user_id=".(int)$userId." AND A.rank=1 ORDER BY A.date_recorded";
		$r=@$db->connection->query($sql);
		if($r){while($row=$r->fetch_assoc()){$row['title_type']='league';$rows[]=$row;}$r->free();}

		$seenMatches = array();
		foreach ($career as $station) {
			foreach (self::queryPeriodCupWins($db, (int)$station['team_id'], (int)$station['date_from'], !empty($station['date_to'])?(int)$station['date_to']:null) as $row) {
				$matchId = (int) ($row['match_id'] ?? 0);
				if ($matchId > 0 && isset($seenMatches[$matchId])) { continue; }
				if ($matchId > 0) { $seenMatches[$matchId] = true; }
				$rows[] = $row;
			}
		}

		$grouped = array();
		foreach ($rows as $row) {
			$name = self::normalizeCompetitionName($row['title_name'] ?? 'Titel');
			$type = (string) ($row['title_type'] ?? 'cup');
			$key = $type . '|' . mb_strtolower($name, 'UTF-8');
			if (!isset($grouped[$key])) {
				$leagueId = (int) ($row['league_id'] ?? 0);
				$grouped[$key] = array(
					'title_name'=>$name,'title_type'=>$type,'count'=>0,'year_values'=>array(),
					'trophy_url'=>self::titleTrophyUrl($db, $name, $type, $leagueId),
					'logo_path'=>self::competitionLogoPath($db, $name, (string)($row['league_logo'] ?? ''))
				);
			}
			$grouped[$key]['count']++;
			$year = trim((string) ($row['season_name'] ?? ''));
			if ($year !== '') { $grouped[$key]['year_values'][$year] = $year; }
		}
		$out = array_values($grouped);
		foreach ($out as &$row) { $row['years'] = implode(' · ', array_values($row['year_values'])); unset($row['year_values']); }
		unset($row);
		usort($out,function($a,$b){return $b['count'] <=> $a['count'] ?: strcmp($a['title_name'],$b['title_name']);});
		return $out;
	}

	private static function getSeasonHistory(DbConnection $db, $userId) {
		$sql="SELECT A.season_id,S.name season_name,V.id team_id,V.name team_name,V.bild team_logo,L.name league_name,L.logo league_logo,A.rank,"
			."C.name cup_name,C.logo cup_logo,C.winner_id cup_winner_id,CR.name cup_round_name,A.date_recorded FROM achievement A INNER JOIN verein V ON V.id=A.team_id "
			."LEFT JOIN saison S ON S.id=A.season_id LEFT JOIN liga L ON L.id=S.liga_id LEFT JOIN cup_round CR ON CR.id=A.cup_round_id "
			."LEFT JOIN cup C ON C.id=CR.cup_id WHERE A.user_id=".(int)$userId." ORDER BY A.date_recorded DESC";
		$grouped=array();$r=@$db->connection->query($sql);
		if($r){while($row=$r->fetch_assoc()){$key=($row['season_name']?:date('Y',(int)$row['date_recorded'])).'-'.$row['team_id'];
			if(!isset($grouped[$key])){$grouped[$key]=array('season_name'=>$row['season_name']?:date('Y',(int)$row['date_recorded']),'team_id'=>(int)$row['team_id'],'team_name'=>$row['team_name'],'team_logo'=>$row['team_logo'],'competitions'=>array(),'titles'=>0);}
			if($row['league_name']){$name=self::normalizeCompetitionName($row['league_name']);$label=(int)$row['rank']===1?'Meister':'Platz '.(int)$row['rank'];$grouped[$key]['competitions'][$name]=array('name'=>$name,'result'=>$label,'logo_path'=>self::competitionLogoPath($db,$name,(string)$row['league_logo']));if((int)$row['rank']===1){$grouped[$key]['titles']++;}}
			elseif($row['cup_name']){$name=self::normalizeCompetitionName($row['cup_name']);$isWinner=(int)$row['cup_winner_id']===(int)$row['team_id'];$result=$isWinner?'Sieger':(string)$row['cup_round_name'];$grouped[$key]['competitions'][$name]=array('name'=>$name,'result'=>$result,'logo_path'=>self::competitionLogoPath($db,$name,''));if($isWinner){$grouped[$key]['titles']++;}}
		} $r->free();}
		foreach($grouped as &$season){$season['competitions']=array_values($season['competitions']);}unset($season);
		return array_values($grouped);
	}

	private static function getRecentMatches(DbConnection $db, $teamId, $limit = 5) {
		$teamId = (int) $teamId;
		$limit = max(1, min(10, (int) $limit));
		if ($teamId < 1) { return array(); }
		$sql = "SELECT M.id,M.datum,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.spieltyp,M.pokalname,"
			. "L.name league_name,H.name home_name,H.bild home_logo,G.name guest_name,G.bild guest_logo "
			. "FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id LEFT JOIN verein H ON H.id=M.home_verein "
			. "LEFT JOIN verein G ON G.id=M.gast_verein WHERE M.berechnet='1' AND M.spieltyp<>'Freundschaft' "
			. "AND (M.home_verein={$teamId} OR M.gast_verein={$teamId}) ORDER BY M.datum DESC LIMIT {$limit}";
		$out = array(); $r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$isHome = (int) $row['home_verein'] === $teamId;
				$gf = $isHome ? (int) $row['home_tore'] : (int) $row['gast_tore'];
				$ga = $isHome ? (int) $row['gast_tore'] : (int) $row['home_tore'];
				$row['side'] = $isHome ? 'H' : 'A';
				$row['goals_for'] = $gf;
				$row['goals_against'] = $ga;
				$row['result'] = $gf > $ga ? 'win' : ($gf === $ga ? 'draw' : 'loss');
				$row['opponent_name'] = $isHome ? $row['guest_name'] : $row['home_name'];
				$row['opponent_logo'] = $isHome ? $row['guest_logo'] : $row['home_logo'];
				$row['competition'] = self::normalizeCompetitionName(
					$row['spieltyp'] === 'Ligaspiel' ? $row['league_name'] : $row['pokalname']
				);
				$out[] = $row;
			}
			$r->free();
		}
		return $out;
	}

	private static function getSeasonStatistics(DbConnection $db, array $career) {
		$seasons = array();
		foreach ($career as $station) {
			$t = (int) ($station['team_id'] ?? 0);
			if ($t < 1) { continue; }
			$where = self::periodWhere($t, (int) $station['date_from'], !empty($station['date_to']) ? (int) $station['date_to'] : null);
			$sql = "SELECT COALESCE(S.name,YEAR(FROM_UNIXTIME(M.datum))) season_name,COUNT(*) matches,"
				. "SUM(CASE WHEN (M.home_verein={$t} AND M.home_tore>M.gast_tore) OR (M.gast_verein={$t} AND M.gast_tore>M.home_tore) THEN 1 ELSE 0 END) wins,"
				. "SUM(CASE WHEN M.home_tore=M.gast_tore THEN 1 ELSE 0 END) draws,"
				. "SUM(CASE WHEN M.home_verein={$t} THEN M.home_tore ELSE M.gast_tore END) goals_for,"
				. "SUM(CASE WHEN M.home_verein={$t} THEN M.gast_tore ELSE M.home_tore END) goals_against "
				. "FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id WHERE {$where} GROUP BY season_name ORDER BY MIN(M.datum)";
			$r = @$db->connection->query($sql);
			if ($r) {
				while ($row = $r->fetch_assoc()) {
					$key = (string) $row['season_name'];
					if (!isset($seasons[$key])) { $seasons[$key] = array_merge(array('season_name' => $key), self::emptyStats()); }
					$row['losses'] = (int) $row['matches'] - (int) $row['wins'] - (int) $row['draws'];
					self::addStats($seasons[$key], $row);
				}
				$r->free();
			}
		}
		foreach ($seasons as &$row) {
			$row['win_rate'] = $row['matches'] > 0 ? round(100 * $row['wins'] / $row['matches'], 1) : 0;
			$row['points_per_match'] = $row['matches'] > 0 ? round((3 * $row['wins'] + $row['draws']) / $row['matches'], 2) : 0;
		}
		unset($row);
		return array_values($seasons);
	}

	private static function getVenueStatistics(DbConnection $db, array $career) {
		$out = array('home' => self::emptyStats(), 'away' => self::emptyStats());
		foreach ($career as $station) {
			$t = (int) ($station['team_id'] ?? 0);
			if ($t < 1) { continue; }
			$where = self::periodWhere($t, (int) $station['date_from'], !empty($station['date_to']) ? (int) $station['date_to'] : null);
			$sql = "SELECT M.home_verein,M.home_tore,M.gast_tore FROM spiel M WHERE {$where}";
			$r = @$db->connection->query($sql);
			if ($r) {
				while ($row = $r->fetch_assoc()) {
					$key = (int) $row['home_verein'] === $t ? 'home' : 'away';
					$gf = $key === 'home' ? (int) $row['home_tore'] : (int) $row['gast_tore'];
					$ga = $key === 'home' ? (int) $row['gast_tore'] : (int) $row['home_tore'];
					$out[$key]['matches']++;
					$out[$key][$gf > $ga ? 'wins' : ($gf === $ga ? 'draws' : 'losses')]++;
					$out[$key]['goals_for'] += $gf;
					$out[$key]['goals_against'] += $ga;
				}
				$r->free();
			}
		}
		foreach ($out as &$row) { $row['win_rate'] = $row['matches'] > 0 ? round(100 * $row['wins'] / $row['matches'], 1) : 0; }
		unset($row);
		return $out;
	}

	private static function getResultDistribution(DbConnection $db, array $career) {
		$counts = array();
		foreach ($career as $station) {
			$t = (int) ($station['team_id'] ?? 0);
			if ($t < 1) { continue; }
			$where = self::periodWhere($t, (int) $station['date_from'], !empty($station['date_to']) ? (int) $station['date_to'] : null);
			$r = @$db->connection->query("SELECT M.home_verein,M.home_tore,M.gast_tore FROM spiel M WHERE {$where}");
			if ($r) {
				while ($row = $r->fetch_assoc()) {
					$gf = (int) $row['home_verein'] === $t ? (int) $row['home_tore'] : (int) $row['gast_tore'];
					$ga = (int) $row['home_verein'] === $t ? (int) $row['gast_tore'] : (int) $row['home_tore'];
					$key = $gf . ':' . $ga;
					if (!isset($counts[$key])) { $counts[$key] = array('score' => $key, 'count' => 0, 'result' => $gf > $ga ? 'win' : ($gf === $ga ? 'draw' : 'loss')); }
					$counts[$key]['count']++;
				}
				$r->free();
			}
		}
		usort($counts, function($a, $b) { return $b['count'] <=> $a['count'] ?: strcmp($a['score'], $b['score']); });
		return array_slice($counts, 0, 10);
	}

	private static function getHistoryEvents(DbConnection $db, $userId, array $career, array $awards, array $milestones) {
		$events = array();
		foreach ($career as $station) {
			$events[] = array('date' => (int) $station['date_from'], 'type' => 'club', 'icon' => 'icon-exchange',
				'label' => 'Vereinswechsel', 'title' => 'Übernahme bei ' . (string) $station['team_name'],
				'detail' => 'Beginn der Amtszeit', 'team_name' => (string) $station['team_name'], 'team_logo' => (string) ($station['team_logo'] ?? ''));
		}
		$sql = "SELECT A.date_recorded,S.name season_name,L.name competition,V.name team_name,V.bild team_logo "
			. "FROM achievement A INNER JOIN saison S ON S.id=A.season_id INNER JOIN liga L ON L.id=S.liga_id "
			. "INNER JOIN verein V ON V.id=A.team_id WHERE A.user_id=" . (int) $userId . " AND A.rank=1";
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$events[] = array('date' => (int) $row['date_recorded'], 'type' => 'success', 'icon' => 'icon-trophy',
					'label' => 'Titel & Erfolg', 'title' => self::normalizeCompetitionName($row['competition']) . ' gewonnen',
					'detail' => (string) $row['season_name'], 'team_name' => (string) $row['team_name'], 'team_logo' => (string) $row['team_logo']);
			}
			$r->free();
		}
		foreach ($career as $station) {
			foreach (self::queryPeriodCupWins($db, (int) $station['team_id'], (int) $station['date_from'], !empty($station['date_to']) ? (int) $station['date_to'] : null) as $row) {
				$events[] = array('date' => (int) ($row['event_date'] ?? 0), 'type' => 'success', 'icon' => 'icon-trophy',
					'label' => 'Titel & Erfolg', 'title' => self::normalizeCompetitionName($row['title_name']) . ' gewonnen',
					'detail' => (string) ($row['season_name'] ?? ''), 'team_name' => (string) ($station['team_name'] ?? ''), 'team_logo' => (string) ($station['team_logo'] ?? ''));
			}
		}
		foreach ($awards as $award) {
			$events[] = array('date' => (int) ($award['created_at'] ?? 0), 'type' => 'award', 'icon' => 'icon-star',
				'label' => 'Auszeichnung', 'title' => (string) ($award['award_label'] ?? 'Manager-Auszeichnung'),
				'detail' => (string) ($award['year_labels'] ?? ''), 'team_name' => (string) ($award['team_labels'] ?? ''), 'team_logo' => '');
		}
		foreach ($milestones as $milestone) {
			if (empty($milestone['unlocked']) || empty($milestone['unlocked_at'])) { continue; }
			$events[] = array('date' => (int) $milestone['unlocked_at'], 'type' => 'milestone', 'icon' => (string) $milestone['icon'],
				'label' => 'Meilenstein', 'title' => (string) $milestone['label'], 'detail' => '', 'team_name' => '', 'team_logo' => '');
		}
		$events = array_values(array_filter($events, function($row) { return (int) ($row['date'] ?? 0) > 0; }));
		usort($events, function($a, $b) { return (int) $b['date'] <=> (int) $a['date']; });
		return $events;
	}

	private static function summarizeHistory(array $events, $clubs, $matches, $careerDays) {
		$summary = array('club' => (int) $clubs, 'success' => 0, 'award' => 0, 'milestone' => 0, 'matches' => (int) $matches, 'days' => (int) $careerDays);
		foreach ($events as $event) {
			$type = (string) ($event['type'] ?? '');
			if (isset($summary[$type]) && $type !== 'club') { $summary[$type]++; }
		}
		return $summary;
	}

	private static function getRecentForm(DbConnection $db, $teamId) {
		if($teamId<1){return array();}$sql="SELECT home_verein,home_tore,gast_tore FROM spiel WHERE berechnet='1' AND spieltyp<>'Freundschaft' AND (home_verein={$teamId} OR gast_verein={$teamId}) ORDER BY datum DESC LIMIT 5";
		$out=array();$r=@$db->connection->query($sql);if($r){while($row=$r->fetch_assoc()){$gf=(int)$row['home_verein']===$teamId?(int)$row['home_tore']:(int)$row['gast_tore'];$ga=(int)$row['home_verein']===$teamId?(int)$row['gast_tore']:(int)$row['home_tore'];$out[]=$gf>$ga?'win':($gf===$ga?'draw':'loss');}$r->free();}return $out;
	}

	private static function getRecords(DbConnection $db, array $career) {
		$best=null;$worst=null;$maxWin=0;$maxUnbeaten=0;
		foreach($career as $station){$t=(int)$station['team_id'];$where=self::periodWhere($t,(int)$station['date_from'],!empty($station['date_to'])?(int)$station['date_to']:null);
			$sql="SELECT M.home_verein,M.home_tore,M.gast_tore,H.name home_name,H.bild home_logo,G.name guest_name,G.bild guest_logo FROM spiel M LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein G ON G.id=M.gast_verein WHERE {$where} ORDER BY M.datum";
			$r=@$db->connection->query($sql);$win=0;$unbeaten=0;if($r){while($row=$r->fetch_assoc()){$gf=(int)$row['home_verein']===$t?(int)$row['home_tore']:(int)$row['gast_tore'];$ga=(int)$row['home_verein']===$t?(int)$row['gast_tore']:(int)$row['home_tore'];$margin=$gf-$ga;$match=array('margin'=>$margin,'home_name'=>$row['home_name'],'home_logo'=>$row['home_logo'],'home_goals'=>(int)$row['home_tore'],'guest_name'=>$row['guest_name'],'guest_logo'=>$row['guest_logo'],'guest_goals'=>(int)$row['gast_tore']);if($margin>0&&(!$best||$margin>$best['margin'])){$best=$match;}if($margin<0&&(!$worst||$margin<$worst['margin'])){$worst=$match;}$win=$margin>0?$win+1:0;$unbeaten=$margin>=0?$unbeaten+1:0;$maxWin=max($maxWin,$win);$maxUnbeaten=max($maxUnbeaten,$unbeaten);} $r->free();}}
		return array('biggest_win'=>$best?:array(),'biggest_loss'=>$worst?:array(),'win_streak'=>$maxWin,'unbeaten_streak'=>$maxUnbeaten);
	}

	private static function countPeriodCupWins(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		return count(self::queryPeriodCupWins($db, $teamId, $dateFrom, $dateTo));
	}

	private static function queryPeriodCupWins(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		$t=(int)$teamId;$where=self::periodWhere($t,$dateFrom,$dateTo);
		$sql="SELECT M.id match_id,M.datum event_date,M.pokalname title_name,S.name season_name,V.liga_id,"
			."CASE WHEN ".self::cupKindSql('M.pokalname')."='international' THEN 'international' ELSE 'cup' END title_type "
			."FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN verein V ON V.id={$t} WHERE {$where} "
			."AND M.spieltyp='Pokalspiel' AND M.pokalrunde='Finale' AND ((M.home_verein={$t} AND M.home_tore>M.gast_tore) OR (M.gast_verein={$t} AND M.gast_tore>M.home_tore))";
		$out=array();$r=@$db->connection->query($sql);if($r){while($row=$r->fetch_assoc()){$out[]=$row;}$r->free();}return $out;
	}

	private static function cupKindSql($field) {
		$cl=addslashes((string)getConfig('intcomp_cl_name','Champions League'));
		$el=addslashes((string)getConfig('intcomp_el_name','Europa League'));
		return "CASE WHEN {$field} IN ('{$cl}','{$el}') OR {$field} LIKE '%Champions%League%' OR {$field} LIKE '%Europa%League%' OR {$field} LIKE '%Conference%League%' THEN 'international' ELSE 'cup' END";
	}

	private static function normalizeCompetitionName($name) {
		$name=trim(preg_replace('/\s+/u',' ',(string)$name));
		$name=preg_replace('/\s+(?:Saison\s+)?(?:19|20)\d{2}(?:\s*\/\s*\d{2,4})?$/iu','',$name);
		return trim($name)!==''?trim($name):'Wettbewerb';
	}

	private static function competitionLogoPath(DbConnection $db, $name, $leagueLogo='') {
		$leagueLogo=trim((string)$leagueLogo);if($leagueLogo!==''){return 'uploads/league/'.$leagueLogo;}
		$original=trim((string)$name);$base=self::normalizeCompetitionName($original);$candidates=array_unique(array($original,$base));
		foreach($candidates as $candidate){$esc=$db->connection->real_escape_string($candidate);$r=@$db->connection->query("SELECT logo FROM cup WHERE name='".$esc."' OR name LIKE '".$esc." %' ORDER BY (name='".$esc."') DESC,CHAR_LENGTH(name) LIMIT 1");if($r){$row=$r->fetch_assoc();$r->free();if(!empty($row['logo'])){return 'uploads/cup/'.trim((string)$row['logo']);}}}
		return '';
	}

	private static function titleTrophyUrl(DbConnection $db, $name, $type, $leagueId) {
		if(!class_exists('TeamTitlesService')){return '';}
		if($type==='league'){return TeamTitlesService::resolveMeisterIconWebPath($db,(int)$leagueId);}
		$kind=TeamTitlesService::classifyPokalname($name);
		if($kind==='national'){return TeamTitlesService::resolveLandespokalIconWebPath($db,(int)$leagueId);}
		$asset=$kind==='sc'?'supercup':$kind;
		return TeamTitlesService::resolveVereinTitelAssetWebPath($asset);
	}

	private static function getWorldRank(DbConnection $db, $userId, $points) {
		if($points<1||!class_exists('ManagerLegacyService')){return 0;} ManagerLegacyService::ensureSchema($db);
		$r=$db->querySelect('COUNT(*)+1 AS rank_no','manager_legacy','legacy_points>%d OR (legacy_points=%d AND user_id<%d)',array((int)$points,(int)$points,(int)$userId),1);$row=$r?$r->fetch_array():array();if($r){$r->free();}return (int)($row['rank_no']??0);
	}

	private static function jobSecurity($trust) {
		if($trust>=85){return array('key'=>'safe','label'=>'Sehr sicher');}if($trust>=65){return array('key'=>'stable','label'=>'Stabil');}if($trust>=40){return array('key'=>'watch','label'=>'Unter Beobachtung');}return array('key'=>'danger','label'=>'Gefährdet');
	}
}

?>
