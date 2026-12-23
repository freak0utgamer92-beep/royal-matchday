<?php

/**
 * Manager legacy points, ranks and career aggregates (Phase 2).
 */
class ManagerLegacyService {
	const T_LEGACY = 'manager_legacy';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return class_exists('ManagerActivityService') && ManagerActivityService::isEnabled();
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_LEGACY . "` (
				`user_id` INT(10) UNSIGNED NOT NULL,
				`legacy_points` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`rank_key` VARCHAR(32) NOT NULL DEFAULT 'amateur',
				`matches_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`wins_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`goals_for_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`goals_against_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`titles_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`clubs_total` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`activity_points_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`title_points_total` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`highscore_contrib` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`stats_json` MEDIUMTEXT,
				`computed_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`user_id`),
				KEY `idx_legacy_points` (`legacy_points` DESC)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function getRankTiers() {
		return array(
			array('key' => 'hall_of_fame', 'min' => (int) getConfig('manager_legacy_rank_hof', 25000)),
			array('key' => 'club_legend', 'min' => (int) getConfig('manager_legacy_rank_legend', 15000)),
			array('key' => 'world_class', 'min' => (int) getConfig('manager_legacy_rank_world', 10000)),
			array('key' => 'elite', 'min' => (int) getConfig('manager_legacy_rank_elite', 5000)),
			array('key' => 'pro', 'min' => (int) getConfig('manager_legacy_rank_pro', 2000)),
			array('key' => 'youth_coach', 'min' => (int) getConfig('manager_legacy_rank_youth', 500)),
			array('key' => 'amateur', 'min' => 0),
		);
	}

	public static function resolveRankKey($legacyPoints) {
		$legacyPoints = (int) $legacyPoints;
		foreach (self::getRankTiers() as $tier) {
			if ($legacyPoints >= (int) $tier['min']) {
				return (string) $tier['key'];
			}
		}
		return 'amateur';
	}

	public static function getProfile(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId, $forceRefresh = false) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return self::emptyProfile();
		}
		self::ensureSchema($db);
		if ($forceRefresh || self::isStale($db, $userId)) {
			self::recomputeUser($websoccer, $db, $userId);
		}
		$row = self::getCachedRow($db, $userId);
		if (!$row) {
			self::recomputeUser($websoccer, $db, $userId);
			$row = self::getCachedRow($db, $userId);
		}
		if (!$row) {
			return self::emptyProfile();
		}

		$user = UsersDataService::getUserById($websoccer, $db, $userId);
		$stats = array();
		if (!empty($row['stats_json'])) {
			$decoded = json_decode((string) $row['stats_json'], true);
			if (is_array($decoded)) {
				$stats = $decoded;
			}
		}

		$matches = (int) ($row['matches_total'] ?? 0);
		$wins = (int) ($row['wins_total'] ?? 0);
		$gf = (int) ($row['goals_for_total'] ?? 0);
		$ga = (int) ($row['goals_against_total'] ?? 0);
		$legacyPoints = (int) ($row['legacy_points'] ?? 0);
		$rankKey = (string) ($row['rank_key'] ?? 'amateur');

		$legacyClub = class_exists('ManagerMainClubService')
			? ManagerMainClubService::getLegacyClubProfile($db, $userId) : array();
		$clubId = (int) ($legacyClub['club_id'] ?? 0);
		$clubName = (string) ($legacyClub['club_name'] ?? '');
		$needsMainClub = class_exists('ManagerMainClubService') && ManagerMainClubService::needsSelection($db, $userId);

		return array(
			'user_id' => $userId,
			'nick' => $user ? (string) ($user['nick'] ?? '') : '',
			'picture' => $user ? (string) ($user['picture'] ?? '') : '',
			'registration_date' => $user ? (int) ($user['registration_date'] ?? 0) : 0,
			'highscore' => $user ? (int) ($user['highscore'] ?? 0) : 0,
			'club_id' => $clubId,
			'club_name' => $clubName,
			'legacy_club_league' => (string) ($legacyClub['league_name'] ?? ''),
			'needs_main_club' => $needsMainClub,
			'legacy_points' => $legacyPoints,
			'rank_key' => $rankKey,
			'rank_label' => $i18n->getMessage('manager_legacy_rank_' . $rankKey),
			'matches_total' => $matches,
			'wins_total' => $wins,
			'win_rate' => $matches > 0 ? (int) round(100 * $wins / $matches) : 0,
			'goals_for' => $gf,
			'goals_against' => $ga,
			'goal_diff' => $gf - $ga,
			'titles_total' => (int) ($row['titles_total'] ?? 0),
			'clubs_total' => (int) ($row['clubs_total'] ?? 0),
			'activity_points_total' => (int) ($row['activity_points_total'] ?? 0),
			'title_points_total' => (int) ($row['title_points_total'] ?? 0),
			'highscore_contrib' => (int) ($row['highscore_contrib'] ?? 0),
			'season_award_bonus' => class_exists('ManagerSeasonAwardService')
				? ManagerSeasonAwardService::sumLegacyBonusForUser($db, $userId) : 0,
			'career_clubs' => isset($stats['career_clubs']) ? $stats['career_clubs'] : array(),
			'title_badges' => isset($stats['title_badges']) ? $stats['title_badges'] : array(),
			'records' => isset($stats['records']) ? $stats['records'] : array(),
			'computed_at' => (int) ($row['computed_at'] ?? 0),
		);
	}

	public static function getWorldRanking(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $firstIndex, $limit) {
		self::ensureSchema($db);
		$firstIndex = max(0, (int) $firstIndex);
		$limit = max(1, min(100, (int) $limit));

		$rows = array();
		$columns = array(
			'L.user_id' => 'user_id',
			'L.legacy_points' => 'legacy_points',
			'L.rank_key' => 'rank_key',
			'L.matches_total' => 'matches_total',
			'L.wins_total' => 'wins_total',
			'L.titles_total' => 'titles_total',
			'U.nick' => 'nick',
			'U.highscore' => 'highscore',
			'U.datum_anmeldung' => 'registration_date',
			'U.picture' => 'picture',
			'V.id' => 'team_id',
			'V.name' => 'team_name',
			'V.bild' => 'team_picture',
		);
		$from = self::T_LEGACY . ' AS L'
			. ' INNER JOIN user AS U ON U.id = L.user_id AND U.status = 1';
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::isEnabled()) {
			$from .= ' INNER JOIN manager_main_club AS MC ON MC.user_id = L.user_id'
				. ' LEFT JOIN verein AS V ON V.id = MC.club_id AND V.status = 1';
		} else {
			$from .= ' LEFT JOIN verein AS V ON V.user_id = U.id AND V.status = 1 AND V.nationalteam = \'0\'';
		}
		$where = 'L.legacy_points > 0 GROUP BY L.user_id ORDER BY L.legacy_points DESC, L.wins_total DESC, U.nick ASC';
		$res = $db->querySelect($columns, $from, $where, null, $firstIndex . ',' . $limit);
		$rank = $firstIndex + 1;
		while ($r = $res->fetch_array()) {
			$r['rank'] = $rank++;
			$r['rank_label'] = $i18n->getMessage('manager_legacy_rank_' . ($r['rank_key'] ?? 'amateur'));
			$rows[] = $r;
		}
		$res->free();
		return $rows;
	}

	public static function countRankedUsers(DbConnection $db) {
		self::ensureSchema($db);
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::isEnabled()) {
			ManagerMainClubService::ensureSchema($db);
			$sql = 'SELECT COUNT(*) AS c FROM `' . self::T_LEGACY . '` AS L'
				. ' INNER JOIN `manager_main_club` AS MC ON MC.user_id = L.user_id'
				. ' WHERE L.legacy_points > 0';
			$r = @$db->connection->query($sql);
			if ($r) {
				$row = $r->fetch_assoc();
				$r->free();
				return (int) ($row['c'] ?? 0);
			}
		}
		$res = $db->querySelect('COUNT(*) AS c', self::T_LEGACY, 'legacy_points > 0');
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return (int) ($row['c'] ?? 0);
	}

	/**
	 * Recompute legacy cache for all users with an active club (admin / initial fill).
	 *
	 * @return array{processed:int, errors:int}
	 */
	public static function getHallOfFameManagers(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $limit = 50) {
		self::ensureSchema($db);
		$limit = max(1, min(100, (int) $limit));
		$rows = array();
		$columns = array(
			'L.user_id' => 'user_id',
			'L.legacy_points' => 'legacy_points',
			'L.rank_key' => 'rank_key',
			'L.titles_total' => 'titles_total',
			'U.nick' => 'nick',
			'V.id' => 'team_id',
			'V.name' => 'team_name',
		);
		$from = self::T_LEGACY . ' AS L'
			. ' INNER JOIN user AS U ON U.id = L.user_id AND U.status = 1'
			. ' LEFT JOIN verein AS V ON V.user_id = U.id AND V.status = 1 AND V.nationalteam = \'0\'';
		$where = "L.rank_key IN ('hall_of_fame','club_legend') GROUP BY L.user_id ORDER BY L.legacy_points DESC, L.titles_total DESC LIMIT {$limit}";
		$res = $db->querySelect($columns, $from, $where);
		while ($r = $res->fetch_array()) {
			$r['rank_label'] = $i18n->getMessage('manager_legacy_rank_' . ($r['rank_key'] ?? 'amateur'));
			$rows[] = $r;
		}
		$res->free();
		return $rows;
	}

	public static function recomputeAllActiveManagers(WebSoccer $websoccer, DbConnection $db, $limit = 500) {
		self::ensureSchema($db);
		$limit = max(1, min(5000, (int) $limit));
		$processed = 0;
		$errors = 0;

		$sql = 'SELECT DISTINCT U.id AS user_id FROM user AS U'
			. ' INNER JOIN verein AS V ON V.user_id = U.id AND V.status = 1 AND V.nationalteam = \'0\''
			. ' WHERE U.status = 1 ORDER BY U.id ASC LIMIT ' . $limit;
		$r = @$db->connection->query($sql);
		if (!$r) {
			return array('processed' => 0, 'errors' => 0);
		}
		while ($row = $r->fetch_assoc()) {
			$userId = (int) ($row['user_id'] ?? 0);
			if ($userId < 1) {
				continue;
			}
			try {
				self::recomputeUser($websoccer, $db, $userId);
				$processed++;
			} catch (Exception $e) {
				$errors++;
			}
		}
		$r->free();
		return array('processed' => $processed, 'errors' => $errors);
	}

	public static function recomputeUser(WebSoccer $websoccer, DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		self::ensureSchema($db);
		if (class_exists('UserCareerDataService')) {
			UserCareerDataService::ensureUserCareer($db, $userId);
		}

		$aggregated = self::aggregateCareerAndTitles($websoccer, $db, $userId);
		$activityTotal = self::sumActivityPoints($db, $userId);
		$user = UsersDataService::getUserById($websoccer, $db, $userId);
		$highscore = $user ? (int) ($user['highscore'] ?? 0) : 0;
		$hsFactor = (float) getConfig('manager_legacy_highscore_factor', 0.5);
		$highscoreContrib = (int) max(0, round($highscore * $hsFactor));
		$activityFactor = (float) getConfig('manager_legacy_activity_factor', 1.0);
		$activityContrib = (int) max(0, round($activityTotal * $activityFactor));

		$seasonAwardBonus = class_exists('ManagerSeasonAwardService')
			? ManagerSeasonAwardService::sumLegacyBonusForUser($db, $userId) : 0;
		$missionLegacy = class_exists('ManagerMissionService')
			? ManagerMissionService::sumLegacyBonusForUser($db, $userId) : 0;
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::isEnabled()
			&& ManagerMainClubService::getLegacyClubId($db, $userId) < 1) {
			$aggregated = self::emptyAggregated();
			$activityContrib = 0;
			$highscoreContrib = 0;
			$seasonAwardBonus = 0;
			$missionLegacy = 0;
		}
		$loyaltyMult = (class_exists('ManagerLoyaltyService') && ManagerLoyaltyService::isEnabled())
			? ManagerLoyaltyService::getLegacyMultiplier($db, $userId) : 1.0;
		$titlePoints = (int) ($aggregated['title_points_total'] ?? 0);
		if ($loyaltyMult > 1.0) {
			$titlePoints = (int) round($titlePoints * $loyaltyMult);
		}
		$legacyPoints = $titlePoints + $activityContrib + $highscoreContrib + $seasonAwardBonus + $missionLegacy;
		$rankKey = self::resolveRankKey($legacyPoints);
		$now = (int) getNowAsTimestamp();

		$statsJson = json_encode(array(
			'career_clubs' => $aggregated['career_clubs'],
			'title_badges' => $aggregated['title_badges'],
			'records' => $aggregated['records'],
		));

		$data = array(
			'user_id' => (string) $userId,
			'legacy_points' => (string) $legacyPoints,
			'rank_key' => $rankKey,
			'matches_total' => (string) (int) ($aggregated['matches_total'] ?? 0),
			'wins_total' => (string) (int) ($aggregated['wins_total'] ?? 0),
			'goals_for_total' => (string) (int) ($aggregated['goals_for_total'] ?? 0),
			'goals_against_total' => (string) (int) ($aggregated['goals_against_total'] ?? 0),
			'titles_total' => (string) (int) ($aggregated['titles_count'] ?? 0),
			'clubs_total' => (string) (int) count($aggregated['career_clubs']),
			'activity_points_total' => (string) $activityTotal,
			'title_points_total' => (string) (int) ($aggregated['title_points_total'] ?? 0),
			'highscore_contrib' => (string) $highscoreContrib,
			'stats_json' => $statsJson,
			'computed_at' => (string) $now,
		);

		$existing = self::getCachedRow($db, $userId);
		if ($existing) {
			unset($data['user_id']);
			$db->queryUpdate($data, self::T_LEGACY, 'user_id = %d', $userId);
		} else {
			$db->queryInsert($data, self::T_LEGACY);
		}
	}

	private static function emptyAggregated() {
		return array(
			'career_clubs' => array(),
			'title_badges' => array(),
			'matches_total' => 0,
			'wins_total' => 0,
			'goals_for_total' => 0,
			'goals_against_total' => 0,
			'title_points_total' => 0,
			'titles_count' => 0,
			'records' => array(),
		);
	}

	private static function aggregateCareerAndTitles(WebSoccer $websoccer, DbConnection $db, $userId) {
		$legacyClubId = 0;
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::isEnabled()) {
			$legacyClubId = ManagerMainClubService::getLegacyClubId($db, $userId);
			if ($legacyClubId < 1) {
				return self::emptyAggregated();
			}
		}

		$careerClubs = array();
		$titleBadges = array();
		$matchesTotal = 0;
		$winsTotal = 0;
		$gfTotal = 0;
		$gaTotal = 0;
		$titlePointsTotal = 0;
		$titlesCount = 0;
		$biggestWin = null;
		$maxWinStreak = 0;

		$entries = class_exists('UserCareerDataService')
			? UserCareerDataService::getEntriesForUser($db, $userId) : array();

		foreach ($entries as $entry) {
			$teamId = (int) ($entry['team_id'] ?? 0);
			$dateFrom = (int) ($entry['date_from'] ?? 0);
			$dateTo = !empty($entry['date_to']) ? (int) $entry['date_to'] : null;
			if ($teamId < 1 || $dateFrom < 1) {
				continue;
			}
			if ($legacyClubId > 0 && $teamId !== $legacyClubId) {
				continue;
			}
			$stats = self::queryPeriodMatchStats($db, $teamId, $dateFrom, $dateTo);
			$ach = self::queryPeriodAchievements($db, $userId, $teamId, $dateFrom, $dateTo);
			$mult = self::getClubStrengthMultiplier($db, $teamId);

			$matchesTotal += (int) $stats['matches'];
			$winsTotal += (int) $stats['wins'];
			$gfTotal += (int) $stats['goals_for'];
			$gaTotal += (int) $stats['goals_against'];

			$careerClubs[] = array(
				'team_id' => $teamId,
				'team_name' => (string) ($entry['team_name'] ?? ''),
				'is_nationalteam' => (int) ($entry['is_nationalteam'] ?? 0),
				'date_from' => $dateFrom,
				'date_to' => $dateTo,
				'matches' => (int) $stats['matches'],
				'wins' => (int) $stats['wins'],
				'win_rate' => ((int) $stats['matches'] > 0) ? (int) round(100 * (int) $stats['wins'] / (int) $stats['matches']) : 0,
				'titles' => (int) ($ach['league_titles'] ?? 0) + (int) ($ach['cup_titles'] ?? 0) + (int) ($ach['intl_titles'] ?? 0),
			);

			$leagueTitles = (int) ($ach['league_titles'] ?? 0);
			if ($leagueTitles > 0) {
				$pts = (int) round((int) getConfig('manager_legacy_points_league_title', 120) * $mult);
				$titlePointsTotal += $pts * $leagueTitles;
				$titlesCount += $leagueTitles;
				$titleBadges[] = array(
					'type' => 'league',
					'label' => (string) ($entry['team_name'] ?? '') . ' · Meisterschaft',
					'points' => $pts,
					'count' => $leagueTitles,
				);
			}
			$cupTitles = (int) ($ach['cup_titles'] ?? 0);
			if ($cupTitles > 0) {
				$pts = (int) round((int) getConfig('manager_legacy_points_cup_title', 200) * $mult);
				$titlePointsTotal += $pts * $cupTitles;
				$titlesCount += $cupTitles;
				$titleBadges[] = array(
					'type' => 'cup',
					'label' => (string) ($ach['cup_label'] ?? 'Pokalsieg'),
					'points' => $pts,
					'count' => $cupTitles,
				);
			}
			$intlTitles = (int) ($ach['intl_titles'] ?? 0);
			if ($intlTitles > 0) {
				$pts = (int) round((int) getConfig('manager_legacy_points_cl_title', 350) * $mult);
				$titlePointsTotal += $pts * $intlTitles;
				$titlesCount += $intlTitles;
				$titleBadges[] = array(
					'type' => 'intl',
					'label' => (string) ($ach['intl_label'] ?? 'International'),
					'points' => $pts,
					'count' => $intlTitles,
				);
			}

			$bw = self::queryBiggestWin($db, $teamId, $dateFrom, $dateTo);
			if ($bw && ($biggestWin === null || (int) $bw['margin'] > (int) $biggestWin['margin'])) {
				$biggestWin = $bw;
			}
			$maxWinStreak = max($maxWinStreak, self::queryMaxWinStreak($db, $teamId, $dateFrom, $dateTo));
		}

		$records = array();
		if ($biggestWin) {
			$records[] = array('key' => 'biggest_win', 'value' => $biggestWin['score']);
		}
		if ($maxWinStreak > 0) {
			$records[] = array('key' => 'win_streak', 'value' => (string) $maxWinStreak);
		}

		return array(
			'career_clubs' => $careerClubs,
			'title_badges' => $titleBadges,
			'matches_total' => $matchesTotal,
			'wins_total' => $winsTotal,
			'goals_for_total' => $gfTotal,
			'goals_against_total' => $gaTotal,
			'title_points_total' => $titlePointsTotal,
			'titles_count' => $titlesCount,
			'records' => $records,
		);
	}

	private static function queryPeriodMatchStats(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$whereTime = 'M.datum >= ' . (int) $dateFrom;
		if ($dateTo) {
			$whereTime .= ' AND M.datum <= ' . (int) $dateTo;
		}
		$sql = "SELECT COUNT(*) AS matches,
			SUM(CASE WHEN (M.home_verein = {$teamId} AND M.home_tore > M.gast_tore) OR (M.gast_verein = {$teamId} AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END) AS wins,
			SUM(CASE WHEN M.home_verein = {$teamId} THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS goals_for,
			SUM(CASE WHEN M.home_verein = {$teamId} THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS goals_against
			FROM spiel AS M
			WHERE M.berechnet = '1' AND (M.home_verein = {$teamId} OR M.gast_verein = {$teamId})
			AND M.spieltyp <> 'Freundschaft' AND {$whereTime}";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : array();
		if ($r) {
			$r->free();
		}
		return array(
			'matches' => (int) ($row['matches'] ?? 0),
			'wins' => (int) ($row['wins'] ?? 0),
			'goals_for' => (int) ($row['goals_for'] ?? 0),
			'goals_against' => (int) ($row['goals_against'] ?? 0),
		);
	}

	private static function queryPeriodAchievements(DbConnection $db, $userId, $teamId, $dateFrom, $dateTo) {
		$userId = (int) $userId;
		$teamId = (int) $teamId;
		$clName = $db->connection->real_escape_string((string) getConfig('intcomp_cl_name', 'Champions League'));
		$elName = $db->connection->real_escape_string((string) getConfig('intcomp_el_name', 'Europa League'));
		$scName = $db->connection->real_escape_string((string) getConfig('intcomp_supercup_name', 'Super Cup'));
		$where = "A.user_id = {$userId} AND A.team_id = {$teamId} AND A.date_recorded >= " . (int) $dateFrom;
		if ($dateTo) {
			$where .= ' AND A.date_recorded <= ' . (int) $dateTo;
		}

		$leagueSql = "SELECT SUM(CASE WHEN A.rank = 1 THEN 1 ELSE 0 END) AS league_titles FROM achievement AS A WHERE {$where} AND A.season_id IS NOT NULL";
		$lr = @$db->connection->query($leagueSql);
		$lrow = $lr ? $lr->fetch_assoc() : array();
		if ($lr) {
			$lr->free();
		}

		$cupSql = "SELECT COUNT(*) AS cup_titles, MAX(C.name) AS cup_name
			FROM achievement AS A
			INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id
			INNER JOIN cup AS C ON C.id = CR.cup_id
			WHERE {$where} AND CR.finalround = '1'
			AND C.name NOT IN ('{$clName}','{$elName}','{$scName}')";
		$cr = @$db->connection->query($cupSql);
		$crow = $cr ? $cr->fetch_assoc() : array();
		if ($cr) {
			$cr->free();
		}

		$intlSql = "SELECT COUNT(*) AS intl_titles, MAX(C.name) AS intl_name
			FROM achievement AS A
			INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id AND CR.finalround = '1'
			INNER JOIN cup AS C ON C.id = CR.cup_id
			WHERE {$where} AND C.name IN ('{$clName}','{$elName}','{$scName}')";
		$ir = @$db->connection->query($intlSql);
		$irow = $ir ? $ir->fetch_assoc() : array();
		if ($ir) {
			$ir->free();
		}

		return array(
			'league_titles' => (int) ($lrow['league_titles'] ?? 0),
			'cup_titles' => (int) ($crow['cup_titles'] ?? 0),
			'cup_label' => trim((string) ($crow['cup_name'] ?? '')),
			'intl_titles' => (int) ($irow['intl_titles'] ?? 0),
			'intl_label' => trim((string) ($irow['intl_name'] ?? '')),
		);
	}

	private static function queryBiggestWin(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$whereTime = 'M.datum >= ' . (int) $dateFrom;
		if ($dateTo) {
			$whereTime .= ' AND M.datum <= ' . (int) $dateTo;
		}
		$sql = "SELECT M.home_tore, M.gast_tore, M.home_verein FROM spiel AS M
			WHERE M.berechnet = '1' AND (M.home_verein = {$teamId} OR M.gast_verein = {$teamId})
			AND M.spieltyp <> 'Freundschaft' AND {$whereTime}
			HAVING ((M.home_verein = {$teamId} AND M.home_tore > M.gast_tore) OR (M.home_verein <> {$teamId} AND M.gast_tore > M.home_tore))
			ORDER BY ABS(
				CASE WHEN M.home_verein = {$teamId} THEN M.home_tore - M.gast_tore ELSE M.gast_tore - M.home_tore END
			) DESC LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$home = (int) ($row['home_tore'] ?? 0);
		$guest = (int) ($row['gast_tore'] ?? 0);
		$margin = ((int) $row['home_verein'] === $teamId) ? ($home - $guest) : ($guest - $home);
		return array('score' => $home . ':' . $guest, 'margin' => $margin);
	}

	private static function queryMaxWinStreak(DbConnection $db, $teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$whereTime = 'M.datum >= ' . (int) $dateFrom;
		if ($dateTo) {
			$whereTime .= ' AND M.datum <= ' . (int) $dateTo;
		}
		$sql = "SELECT M.datum,
			CASE WHEN (M.home_verein = {$teamId} AND M.home_tore > M.gast_tore) OR (M.gast_verein = {$teamId} AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END AS is_win
			FROM spiel AS M
			WHERE M.berechnet = '1' AND (M.home_verein = {$teamId} OR M.gast_verein = {$teamId})
			AND M.spieltyp <> 'Freundschaft' AND {$whereTime}
			ORDER BY M.datum ASC";
		$r = @$db->connection->query($sql);
		$max = 0;
		$cur = 0;
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				if ((int) ($row['is_win'] ?? 0) === 1) {
					$cur++;
					$max = max($max, $cur);
				} else {
					$cur = 0;
				}
			}
			$r->free();
		}
		return $max;
	}

	private static function getClubStrengthMultiplier(DbConnection $db, $teamId) {
		$res = $db->querySelect('strength', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$strength = (int) ($row['strength'] ?? 50);
		$weak = (int) getConfig('manager_legacy_mult_weak_below', 45);
		$mid = (int) getConfig('manager_legacy_mult_mid_below', 60);
		$strong = (int) getConfig('manager_legacy_mult_strong_below', 75);
		if ($strength < $weak) {
			return (float) getConfig('manager_legacy_mult_weak', 3.0);
		}
		if ($strength < $mid) {
			return (float) getConfig('manager_legacy_mult_mid', 2.0);
		}
		if ($strength < $strong) {
			return (float) getConfig('manager_legacy_mult_strong', 1.5);
		}
		return (float) getConfig('manager_legacy_mult_top', 1.0);
	}

	private static function sumActivityPoints(DbConnection $db, $userId) {
		if (!class_exists('ManagerActivityService')) {
			return 0;
		}
		ManagerActivityService::ensureSchema($db);
		$res = $db->querySelect('COALESCE(SUM(points_awarded),0) AS s', 'manager_activity_event', 'user_id = %d', (int) $userId);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return (int) ($row['s'] ?? 0);
	}

	private static function isStale(DbConnection $db, $userId) {
		$row = self::getCachedRow($db, $userId);
		if (!$row) {
			return true;
		}
		$maxAge = max(300, (int) getConfig('manager_legacy_cache_seconds', 3600));
		return ((int) getNowAsTimestamp() - (int) ($row['computed_at'] ?? 0)) > $maxAge;
	}

	private static function getCachedRow(DbConnection $db, $userId) {
		$res = $db->querySelect('*', self::T_LEGACY, 'user_id = %d', (int) $userId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row;
	}

	private static function emptyProfile() {
		return array(
			'user_id' => 0,
			'nick' => '',
			'legacy_points' => 0,
			'rank_key' => 'amateur',
			'rank_label' => '',
			'career_clubs' => array(),
			'title_badges' => array(),
			'records' => array(),
		);
	}
}
