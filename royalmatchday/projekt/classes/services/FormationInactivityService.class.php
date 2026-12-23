<?php

class FormationInactivityService {
	const STREAK_DISMISS = 3;
	const SEASON_MISS_DISMISS = 5;
	const SEASON_OBSERVATION = 3;
	const SEASON_WARNING = 4;
	const TABLE_ACTIVITY = 'manager_activity';
	const TABLE_MATCH = 'manager_activity_match';
	const TABLE_HISTORY = 'manager_activity_history';
	const TABLE_RULE = 'manager_activity_rule';

	public static function getCurrentSeasonId(DbConnection $db) {
		$sid = 0;
		if (class_exists('ClubWorldRankingService')) $sid = (int) ClubWorldRankingService::getCurrentSeasonId($db);
		if ($sid < 1) {
			$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			$sid = (int) ($row['id'] ?? 0);
		}
		return $sid;
	}

	public static function buildReport(DbConnection $db, $seasonId = 0) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) $seasonId = self::getCurrentSeasonId($db);
		$scope = self::resolveSeasonScope($db, $seasonId);
		$rules = self::getRules($db);
		return array(
			'season_id' => $seasonId,
			'season_cycle_id' => (int) $scope['cycle_id'],
			'season_label' => (string) $scope['label'],
			'rules' => $rules,
			'clubs' => self::collectByScope($db, $scope, false, $rules),
			'national' => !empty($rules['national_enabled']) ? self::collectByScope($db, $scope, true, $rules) : array(),
		);
	}

	/**
	 * Processes only the two participants of one completed mandatory match.
	 * The unique team/match key makes retries harmless.
	 */
	public static function processMatch(WebSoccer $websoccer, DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) return array('processed' => 0, 'dismissed' => 0);
		$sql = "SELECT M.*,S.season_cycle_id,S.name AS season_name,
			H.name AS home_name,H.nationalteam AS home_national,H.user_id AS home_manager,H.user_id_actual AS home_actual,H.team_type AS home_type,H.is_reserve AS home_reserve,
			G.name AS guest_name,G.nationalteam AS guest_national,G.user_id AS guest_manager,G.user_id_actual AS guest_actual,G.team_type AS guest_type,G.is_reserve AS guest_reserve,
			L.name AS league_name
			FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN liga L ON L.id=M.liga_id
			INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein
			WHERE M.id=" . $matchId . " AND M.berechnet='1' LIMIT 1";
		$r = @$db->connection->query($sql);
		$match = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if (!$match || (string) ($match['spieltyp'] ?? '') === 'Freundschaft') return array('processed' => 0, 'dismissed' => 0);

		$processed = 0;
		$dismissed = 0;
		foreach (array('home', 'guest') as $side) {
			$result = self::processMatchSide($websoccer, $db, $match, $side);
			$processed += (int) ($result['processed'] ?? 0);
			$dismissed += (int) ($result['dismissed'] ?? 0);
		}
		return array('processed' => $processed, 'dismissed' => $dismissed);
	}

	public static function enforceDismissals(WebSoccer $websoccer, DbConnection $db, $seasonId = 0) {
		$report = self::buildReport($db, $seasonId);
		$clubs = 0;
		$national = 0;
		foreach (array('clubs' => false, 'national' => true) as $key => $isNational) {
			foreach ($report[$key] as $row) {
				if (empty($row['should_dismiss']) || !empty($row['exempt'])) continue;
				if (self::dismissManager($websoccer, $db, $row, $isNational)) {
					if ($isNational) $national++; else $clubs++;
				}
			}
		}
		return array('season_id' => (int) $report['season_id'], 'dismissed_clubs' => $clubs, 'dismissed_national' => $national);
	}

	/** Newest match must be first. Kept public so the rules can be tested without a database. */
	public static function calculateMetrics(array $matches, array $rules = array()) {
		$rules = self::normalizeRules($rules);
		$total = 0;
		$submitted = 0;
		$absenceAi = 0;
		$lastMissTs = 0;
		$lastMissMatchId = 0;
		foreach ($matches as $match) {
			$state = self::lineupState($match);
			if ($state === 'absence_ai') {
				$absenceAi++;
			} elseif ($state === 'emergency_ai') {
				$total++;
				if ($lastMissTs < 1) {
					$lastMissTs = (int) ($match['date'] ?? 0);
					$lastMissMatchId = (int) ($match['match_id'] ?? 0);
				}
			} else {
				$submitted++;
			}
		}

		$streak = 0;
		foreach ($matches as $match) {
			$state = self::lineupState($match);
			if ($state === 'absence_ai') continue;
			if ($state !== 'emergency_ai') break;
			$streak++;
		}
		$status = self::statusForMetrics($streak, $total, $rules);
		return array(
			'miss_streak' => $streak,
			'miss_total' => $total,
			'matches_total' => $submitted + $total,
			'lineups_submitted' => $submitted,
			'absence_ai_count' => $absenceAi,
			'last_miss_ts' => $lastMissTs,
			'last_miss_match_id' => $lastMissMatchId,
			'streak_limit' => $rules['streak_dismiss'],
			'season_limit' => $rules['season_dismiss'],
			'status' => $status,
			'should_dismiss' => $status === 'dismissed' ? 1 : 0,
		);
	}

	public static function statusForMetrics($streak, $total, array $rules = array()) {
		$rules = self::normalizeRules($rules);
		$streak = max(0, (int) $streak);
		$total = max(0, (int) $total);
		if ($streak >= $rules['streak_dismiss'] || $total >= $rules['season_dismiss']) return 'dismissed';
		if ($streak >= $rules['streak_warning'] || $total >= $rules['season_warning']) return 'critical';
		if ($total >= $rules['season_observation']) return 'warning';
		if ($streak >= 1 || $total >= 1) return 'notice';
		return 'active';
	}

	public static function getRules(DbConnection $db) {
		$rules = self::normalizeRules(array());
		if (!self::hasTable($db, self::TABLE_RULE)) return $rules;
		$r = @$db->connection->query("SELECT * FROM " . self::TABLE_RULE . " WHERE id=1 LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return self::normalizeRules($row ?: array());
	}

	public static function saveRules(DbConnection $db, array $input) {
		if (!self::hasTable($db, self::TABLE_RULE)) return false;
		$rules = self::normalizeRules($input);
		$sql = "INSERT INTO " . self::TABLE_RULE . " (id,streak_warning,streak_dismiss,season_observation,season_warning,season_dismiss,exclude_absence,national_enabled,auto_dismiss,updated_at)
			VALUES (1," . $rules['streak_warning'] . "," . $rules['streak_dismiss'] . "," . $rules['season_observation'] . "," . $rules['season_warning'] . "," . $rules['season_dismiss'] . "," . $rules['exclude_absence'] . "," . $rules['national_enabled'] . "," . $rules['auto_dismiss'] . "," . getNowAsTimestamp() . ")
			ON DUPLICATE KEY UPDATE streak_warning=VALUES(streak_warning),streak_dismiss=VALUES(streak_dismiss),season_observation=VALUES(season_observation),season_warning=VALUES(season_warning),season_dismiss=VALUES(season_dismiss),exclude_absence=VALUES(exclude_absence),national_enabled=VALUES(national_enabled),auto_dismiss=VALUES(auto_dismiss),updated_at=VALUES(updated_at)";
		return (bool) @$db->connection->query($sql);
	}

	public static function setExempt(DbConnection $db, $teamId, $cycleId, $managerType, $exempt) {
		if (!self::hasTable($db, self::TABLE_ACTIVITY)) return false;
		$team = self::loadTeam($db, (int) $teamId);
		if (!$team) return false;
		$type = $managerType === 'national' ? 'national' : 'club';
		$sql = "INSERT INTO " . self::TABLE_ACTIVITY . " (user_id,team_id,season_cycle_id,manager_type,exempt,updated_at)
			VALUES (" . (int) $team['owner_user_id'] . "," . (int) $teamId . "," . (int) $cycleId . ",'" . $type . "'," . ((int) $exempt === 1 ? 1 : 0) . "," . getNowAsTimestamp() . ")
			ON DUPLICATE KEY UPDATE exempt=VALUES(exempt),updated_at=VALUES(updated_at)";
		return (bool) @$db->connection->query($sql);
	}

	public static function getSeasonCycles(DbConnection $db) {
		$rows = array();
		if (self::hasTable($db, 'season_cycle')) {
			$r = @$db->connection->query("SELECT C.id,C.name,C.status,MIN(S.id) AS season_id FROM season_cycle C INNER JOIN saison S ON S.season_cycle_id=C.id GROUP BY C.id,C.name,C.status ORDER BY FIELD(C.status,'active','setup','completed'),C.id DESC");
			if ($r) {
				while ($row = $r->fetch_assoc()) $rows[] = $row;
				$r->free();
			}
		}
		if (!count($rows)) {
			$r = @$db->connection->query("SELECT id,id AS season_id,name,IF(beendet='1','completed','active') AS status FROM saison ORDER BY id DESC");
			if ($r) { while ($row = $r->fetch_assoc()) $rows[] = $row; $r->free(); }
		}
		return $rows;
	}

	public static function loadTeamHistory(DbConnection $db, $teamId, $seasonId, $page = 1, $perPage = 10) {
		$scope = self::resolveSeasonScope($db, (int) $seasonId);
		$team = self::loadTeam($db, (int) $teamId);
		if (!$team) return array('team' => null, 'rows' => array(), 'page' => 1, 'pages' => 1, 'total' => 0, 'per_page' => 10);
		$matches = self::loadMatchesForOneTeam($db, (int) $teamId, $scope, (string) $team['nationalteam'] === '1', (int) $team['owner_user_id']);
		$total = count($matches);
		$perPage = max(1, min(50, (int) $perPage));
		$pages = max(1, (int) ceil($total / $perPage));
		$page = max(1, min($pages, (int) $page));
		return array(
			'team' => $team,
			'rows' => array_slice($matches, ($page - 1) * $perPage, $perPage),
			'page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => $perPage,
		);
	}

	private static function collectByScope(DbConnection $db, array $scope, $national, array $rules) {
		$owner = "COALESCE(NULLIF(V.user_id_actual,0),V.user_id)";
		$where = $national
			? "V.status='1' AND V.nationalteam='1' AND " . $owner . ">0"
			: "V.status='1' AND V.nationalteam='0' AND " . $owner . ">0 AND (V.is_reserve IS NULL OR V.is_reserve=0) AND (V.team_type IS NULL OR V.team_type='' OR V.team_type='first')";
		$sql = "SELECT V.id AS team_id,V.name AS team_name,V.bild AS team_logo,V.liga_id,V.nationalteam," . $owner . " AS user_id,U.nick AS manager_name,L.name AS league_name,L.logo AS league_logo,L.land AS country
			FROM verein V LEFT JOIN user U ON U.id=" . $owner . " LEFT JOIN liga L ON L.id=V.liga_id
			WHERE " . $where . " ORDER BY V.name";
		$r = @$db->connection->query($sql);
		$teams = array();
		if ($r) { while ($row = $r->fetch_assoc()) $teams[(int) $row['team_id']] = $row; $r->free(); }
		if (!count($teams)) return array();

		$grouped = array();
		$userIds = array();
		foreach ($teams as $team) $userIds[] = (int) ($team['user_id'] ?? 0);
		$absenceRanges = self::loadAbsenceRanges($db, $userIds);
		foreach (self::loadMatchesForTeams($db, array_keys($teams), $scope, $national) as $match) {
			$teamId = (int) $match['team_id'];
			$currentUser = (int) ($teams[$teamId]['user_id'] ?? 0);
			$matchUser = (int) ($match['match_user_id'] ?? 0);
			$coveredAbsence = empty($match['activity_override']) && self::lineupState($match) === 'emergency_ai'
				&& self::timestampInRanges((int) ($match['date'] ?? 0), $absenceRanges[$currentUser] ?? array());
			if ($coveredAbsence) $match['lineup_state'] = 'absence_ai';
			if (!$coveredAbsence && $matchUser > 0 && $currentUser > 0 && $matchUser !== $currentUser) continue;
			$grouped[$teamId][] = $match;
		}

		$out = array();
		foreach ($teams as $teamId => $team) {
			$matches = $grouped[$teamId] ?? array();
			if (!count($matches)) continue;
			$metrics = self::calculateMetrics($matches, $rules);
			$last = null;
			foreach ($matches as $match) {
				if (self::lineupState($match) === 'emergency_ai') { $last = $match; break; }
			}
			$row = array_merge($team, $metrics);
			$row['team_id'] = (int) $teamId;
			$row['user_id'] = (int) ($team['user_id'] ?? 0);
			$row['manager_type'] = $national ? 'national' : 'club';
			$row['season_cycle_id'] = (int) $scope['cycle_id'];
			$row['last_opponent_name'] = (string) ($last['opponent_name'] ?? '');
			$row['last_competition'] = (string) ($last['competition'] ?? '');
			$row['exempt'] = self::activityExempt($db, $teamId, (int) $scope['cycle_id']);
			$out[] = $row;
		}
		usort($out, function($a, $b) {
			$order = array('dismissed' => 4, 'critical' => 3, 'warning' => 2, 'notice' => 1, 'active' => 0);
			$diff = ($order[$b['status']] ?? 0) - ($order[$a['status']] ?? 0);
			if ($diff !== 0) return $diff;
			if ((int) $a['miss_total'] !== (int) $b['miss_total']) return (int) $b['miss_total'] - (int) $a['miss_total'];
			return strcasecmp((string) $a['team_name'], (string) $b['team_name']);
		});
		return $out;
	}

	private static function loadMatchesForTeams(DbConnection $db, array $teamIds, array $scope, $national) {
		$teamIds = array_values(array_filter(array_map('intval', $teamIds)));
		$seasonIds = array_values(array_filter(array_map('intval', (array) $scope['season_ids'])));
		if (!count($teamIds) || !count($seasonIds)) return array();
		$teamSql = implode(',', $teamIds);
		$seasonSql = implode(',', $seasonIds);
		$nationalWhere = $national ? "(H.nationalteam='1' OR G.nationalteam='1')" : "H.nationalteam='0' AND G.nationalteam='0'";
		$hasEvents = self::hasTable($db, self::TABLE_MATCH);
		$eventSelect = $hasEvents
			? ",AH.user_id AS ah_user,AH.lineup_state AS ah_state,AG.user_id AS ag_user,AG.lineup_state AS ag_state"
			: ",0 AS ah_user,'' AS ah_state,0 AS ag_user,'' AS ag_state";
		$eventJoin = $hasEvents
			? " LEFT JOIN " . self::TABLE_MATCH . " AH ON AH.match_id=M.id AND AH.team_id=M.home_verein LEFT JOIN " . self::TABLE_MATCH . " AG ON AG.match_id=M.id AND AG.team_id=M.gast_verein"
			: '';
		$sql = "SELECT M.id,M.datum,M.home_verein,M.gast_verein,M.home_noformation,M.guest_noformation,M.home_user_id,M.gast_user_id,M.spieltyp,M.pokalname,M.pokalrunde,
			H.name AS home_name,G.name AS guest_name,L.name AS league_name" . $eventSelect . "
			FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein
			LEFT JOIN liga L ON L.id=M.liga_id" . $eventJoin . "
			WHERE M.saison_id IN (" . $seasonSql . ") AND M.berechnet='1' AND M.spieltyp<>'Freundschaft' AND " . $nationalWhere . "
			AND (M.home_verein IN (" . $teamSql . ") OR M.gast_verein IN (" . $teamSql . "))
			ORDER BY M.datum DESC,M.id DESC";
		$r = @$db->connection->query($sql);
		if (!$r) return array();
		$rows = array();
		while ($match = $r->fetch_assoc()) {
			foreach (array('home', 'guest') as $side) {
				$isHome = $side === 'home';
				$teamId = (int) ($match[$isHome ? 'home_verein' : 'gast_verein'] ?? 0);
				if (!in_array($teamId, $teamIds, true)) continue;
				$override = (string) ($match[$isHome ? 'ah_state' : 'ag_state'] ?? '');
				$miss = (int) ($match[$isHome ? 'home_noformation' : 'guest_noformation'] ?? 0) === 1;
				$rows[] = array(
					'team_id' => $teamId,
					'match_id' => (int) $match['id'],
					'date' => (int) $match['datum'],
					'lineup_state' => $override !== '' ? $override : ($miss ? 'emergency_ai' : 'submitted'),
					'activity_override' => $override !== '' ? 1 : 0,
					'match_user_id' => (int) ($override !== '' ? ($match[$isHome ? 'ah_user' : 'ag_user'] ?? 0) : ($match[$isHome ? 'home_user_id' : 'gast_user_id'] ?? 0)),
					'opponent_id' => (int) ($match[$isHome ? 'gast_verein' : 'home_verein'] ?? 0),
					'opponent_name' => (string) ($match[$isHome ? 'guest_name' : 'home_name'] ?? ''),
					'competition' => self::competitionLabel($match),
					'round' => (string) ($match['pokalrunde'] ?? ''),
				);
			}
		}
		$r->free();
		return $rows;
	}

	private static function loadMatchesForOneTeam(DbConnection $db, $teamId, array $scope, $national, $userId) {
		$out = array();
		$ranges = self::loadAbsenceRanges($db, array($userId));
		foreach (self::loadMatchesForTeams($db, array($teamId), $scope, $national) as $row) {
			$matchUser = (int) ($row['match_user_id'] ?? 0);
			$coveredAbsence = empty($row['activity_override']) && self::lineupState($row) === 'emergency_ai'
				&& self::timestampInRanges((int) ($row['date'] ?? 0), $ranges[(int) $userId] ?? array());
			if ($coveredAbsence) $row['lineup_state'] = 'absence_ai';
			if (!$coveredAbsence && $matchUser > 0 && $userId > 0 && $matchUser !== $userId) continue;
			$out[] = $row;
		}
		return $out;
	}

	private static function processMatchSide(WebSoccer $websoccer, DbConnection $db, array $match, $side) {
		$isHome = $side === 'home';
		$teamId = (int) ($match[$isHome ? 'home_verein' : 'gast_verein'] ?? 0);
		$managerId = (int) ($match[$isHome ? 'home_manager' : 'guest_manager'] ?? 0);
		$actualId = (int) ($match[$isHome ? 'home_actual' : 'guest_actual'] ?? 0);
		$userId = $actualId > 0 ? $actualId : $managerId;
		$national = (string) ($match[$isHome ? 'home_national' : 'guest_national'] ?? '0') === '1';
		$rules = self::getRules($db);
		if ($national && empty($rules['national_enabled'])) return array('processed' => 0, 'dismissed' => 0);
		$type = (string) ($match[$isHome ? 'home_type' : 'guest_type'] ?? 'first');
		$reserve = (int) ($match[$isHome ? 'home_reserve' : 'guest_reserve'] ?? 0);
		if ($teamId < 1 || $userId < 1 || (!$national && ($reserve === 1 || !in_array($type, array('', 'first'), true)))) return array('processed' => 0, 'dismissed' => 0);
		if (!self::hasTable($db, self::TABLE_MATCH)) return array('processed' => 0, 'dismissed' => 0);

		$matchTs = (int) ($match['datum'] ?? 0);
		$noFormation = (int) ($match[$isHome ? 'home_noformation' : 'guest_noformation'] ?? 0) === 1;
		$absent = $actualId > 0 || self::isAbsentAt($db, $userId, $matchTs);
		$state = $noFormation ? (($absent && !empty($rules['exclude_absence'])) ? 'absence_ai' : 'emergency_ai') : 'submitted';
		$cycleId = (int) ($match['season_cycle_id'] ?? 0);
		$opponentId = (int) ($match[$isHome ? 'gast_verein' : 'home_verein'] ?? 0);
		$competition = self::competitionLabel($match);
		$now = getNowAsTimestamp();
		$sql = "INSERT INTO " . self::TABLE_MATCH . " (match_id,user_id,team_id,season_cycle_id,manager_type,match_timestamp,competition,opponent_id,lineup_state,counts_as_miss,created_at)
			VALUES (" . (int) $match['id'] . "," . $userId . "," . $teamId . "," . $cycleId . ",'" . ($national ? 'national' : 'club') . "'," . $matchTs . ",'" . $db->connection->real_escape_string($competition) . "'," . $opponentId . ",'" . $state . "'," . ($state === 'emergency_ai' ? 1 : 0) . "," . $now . ")
			ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),season_cycle_id=VALUES(season_cycle_id),manager_type=VALUES(manager_type),match_timestamp=VALUES(match_timestamp),competition=VALUES(competition),opponent_id=VALUES(opponent_id),lineup_state=VALUES(lineup_state),counts_as_miss=VALUES(counts_as_miss)";
		if (!@$db->connection->query($sql)) return array('processed' => 0, 'dismissed' => 0);

		$scope = self::resolveSeasonScope($db, (int) ($match['saison_id'] ?? 0));
		$metrics = self::calculateMetrics(self::loadMatchesForOneTeam($db, $teamId, $scope, $national, $userId), $rules);
		$previousLevel = self::storedNotificationLevel($db, $teamId, $cycleId, $national);
		if ($state === 'emergency_ai' && (string) $metrics['status'] !== 'dismissed') self::notifyForLevel($websoccer, $db, $teamId, $userId, $metrics, $previousLevel);
		self::storeActivitySummary($db, $teamId, $userId, $cycleId, $national, $metrics, $previousLevel);

		$dismissed = 0;
		if (!empty($rules['auto_dismiss']) && !empty($metrics['should_dismiss']) && !self::activityExempt($db, $teamId, $cycleId)) {
			$row = array_merge($metrics, array('team_id' => $teamId, 'user_id' => $userId, 'team_name' => (string) ($match[$isHome ? 'home_name' : 'guest_name'] ?? ''), 'season_cycle_id' => $cycleId));
			if (self::dismissManager($websoccer, $db, $row, $national)) $dismissed = 1;
		}
		return array('processed' => 1, 'dismissed' => $dismissed);
	}

	private static function dismissManager(WebSoccer $websoccer, DbConnection $db, array $row, $national) {
		$teamId = (int) ($row['team_id'] ?? 0);
		$userId = (int) ($row['user_id'] ?? 0);
		if ($teamId < 1 || $userId < 1) return false;
		$current = self::loadTeam($db, $teamId);
		if (!$current || (int) ($current['owner_user_id'] ?? 0) !== $userId) return false;
		if ($national && class_exists('ManagerDepartureForumPublisherService')) {
			ManagerDepartureForumPublisherService::publishDismissal($db, $userId, $teamId, 'inactivity');
		}
		if ($national) {
			if (class_exists('NotificationsDataService')) {
				NotificationsDataService::createNotification($websoccer, $db, $userId, 'federation_activity_dismissed', array(
					'streak' => (int) ($row['miss_streak'] ?? 0), 'total' => (int) ($row['miss_total'] ?? 0),
				), 'activity', 'federation-activity-check', '', $teamId);
			}
			$update = array('user_id' => '0');
			if (self::hasColumn($db, 'verein', 'user_id_actual')) $update['user_id_actual'] = null;
			$db->queryUpdate($update, 'verein', 'id = %d', $teamId);
			if (class_exists('ClubTakeoverApplicationService')) ClubTakeoverApplicationService::markNationalTeamVacant($db, $teamId);
		} elseif (class_exists('BoardManagementService')) {
			BoardManagementService::fireManager($db, $teamId, $userId, 3, 'inactivity');
			if ((int) ($current['user_id_actual'] ?? 0) > 0 && self::hasColumn($db, 'verein', 'user_id_actual')) {
				$db->queryUpdate(array('user_id_actual' => null), 'verein', 'id = %d', $teamId);
			}
		} else {
			$db->queryUpdate(array('user_id' => '0'), 'verein', 'id = %d', $teamId);
		}
		if (self::hasTable($db, self::TABLE_HISTORY)) {
			$db->queryInsert(array(
				'user_id' => (string) $userId, 'team_id' => (string) $teamId,
				'season_cycle_id' => (string) (int) ($row['season_cycle_id'] ?? 0),
				'event_type' => 'dismissed',
				'reason' => (int) $row['miss_streak'] >= self::STREAK_DISMISS ? 'streak' : 'season_total',
				'match_id' => (string) (int) ($row['last_miss_match_id'] ?? 0),
				'payload' => json_encode(array('streak' => (int) $row['miss_streak'], 'total' => (int) $row['miss_total'])),
				'created_at' => (string) getNowAsTimestamp(),
			), self::TABLE_HISTORY);
		}
		return true;
	}

	private static function notifyForLevel(WebSoccer $websoccer, DbConnection $db, $teamId, $userId, array $metrics, $previousLevel) {
		$levelMap = array('active' => 0, 'notice' => 1, 'warning' => 2, 'critical' => 3, 'dismissed' => 4);
		$status = (string) $metrics['status'];
		$level = (int) ($levelMap[$status] ?? 0);
		if ($level <= (int) $previousLevel || $level < 1 || !class_exists('NotificationsDataService')) return;
		$key = $status === 'dismissed' ? 'federation_activity_dismissed' : ($status === 'critical' ? 'federation_activity_final_warning' : ($status === 'warning' ? 'federation_activity_warning' : 'federation_activity_notice'));
		NotificationsDataService::createNotification($websoccer, $db, $userId, $key, array(
			'streak' => (int) $metrics['miss_streak'], 'streak_limit' => (int) ($metrics['streak_limit'] ?? self::STREAK_DISMISS),
			'total' => (int) $metrics['miss_total'], 'total_limit' => (int) ($metrics['season_limit'] ?? self::SEASON_MISS_DISMISS),
		), 'activity', 'federation-activity-check', 'team=' . (int) $teamId, (int) $teamId);
	}

	private static function storeActivitySummary(DbConnection $db, $teamId, $userId, $cycleId, $national, array $metrics, $previousLevel) {
		if (!self::hasTable($db, self::TABLE_ACTIVITY)) return;
		$levels = array('active' => 0, 'notice' => 1, 'warning' => 2, 'critical' => 3, 'dismissed' => 4);
		$level = (int) ($levels[$metrics['status']] ?? 0);
		$sql = "INSERT INTO " . self::TABLE_ACTIVITY . " (user_id,team_id,season_cycle_id,manager_type,matches_required,lineups_submitted,absence_ai_count,misses_total,miss_streak,last_miss_match_id,last_miss_timestamp,warning_level,last_notified_level,dismissed,updated_at)
			VALUES (" . (int) $userId . "," . (int) $teamId . "," . (int) $cycleId . ",'" . ($national ? 'national' : 'club') . "'," . (int) $metrics['matches_total'] . "," . (int) $metrics['lineups_submitted'] . "," . (int) $metrics['absence_ai_count'] . "," . (int) $metrics['miss_total'] . "," . (int) $metrics['miss_streak'] . "," . (int) $metrics['last_miss_match_id'] . "," . (int) $metrics['last_miss_ts'] . ",'" . $metrics['status'] . "'," . max($level, (int) $previousLevel) . "," . ($metrics['status'] === 'dismissed' ? 1 : 0) . "," . getNowAsTimestamp() . ")
			ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),matches_required=VALUES(matches_required),lineups_submitted=VALUES(lineups_submitted),absence_ai_count=VALUES(absence_ai_count),misses_total=VALUES(misses_total),miss_streak=VALUES(miss_streak),last_miss_match_id=VALUES(last_miss_match_id),last_miss_timestamp=VALUES(last_miss_timestamp),warning_level=VALUES(warning_level),last_notified_level=GREATEST(last_notified_level,VALUES(last_notified_level)),dismissed=VALUES(dismissed),updated_at=VALUES(updated_at)";
		@$db->connection->query($sql);
	}

	private static function storedNotificationLevel(DbConnection $db, $teamId, $cycleId, $national) {
		if (!self::hasTable($db, self::TABLE_ACTIVITY)) return 0;
		$r = @$db->connection->query("SELECT last_notified_level FROM " . self::TABLE_ACTIVITY . " WHERE team_id=" . (int) $teamId . " AND season_cycle_id=" . (int) $cycleId . " AND manager_type='" . ($national ? 'national' : 'club') . "' LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return (int) ($row['last_notified_level'] ?? 0);
	}

	private static function activityExempt(DbConnection $db, $teamId, $cycleId) {
		if (!self::hasTable($db, self::TABLE_ACTIVITY)) return 0;
		$r = @$db->connection->query("SELECT exempt FROM " . self::TABLE_ACTIVITY . " WHERE team_id=" . (int) $teamId . " AND season_cycle_id=" . (int) $cycleId . " LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return (int) ($row['exempt'] ?? 0);
	}

	private static function isAbsentAt(DbConnection $db, $userId, $timestamp) {
		$r = @$db->connection->query("SELECT id FROM userabsence WHERE user_id=" . (int) $userId . " AND from_date<=" . (int) $timestamp . " AND to_date>=" . (int) $timestamp . " LIMIT 1");
		$yes = $r && $r->num_rows > 0;
		if ($r) $r->free();
		return $yes;
	}

	private static function loadAbsenceRanges(DbConnection $db, array $userIds) {
		$userIds = array_values(array_filter(array_unique(array_map('intval', $userIds))));
		$out = array();
		if (!count($userIds)) return $out;
		$r = @$db->connection->query("SELECT user_id,from_date,to_date FROM userabsence WHERE user_id IN (" . implode(',', $userIds) . ")");
		if ($r) {
			while ($row = $r->fetch_assoc()) $out[(int) $row['user_id']][] = array((int) $row['from_date'], (int) $row['to_date']);
			$r->free();
		}
		return $out;
	}

	private static function timestampInRanges($timestamp, array $ranges) {
		foreach ($ranges as $range) {
			if ($timestamp >= (int) $range[0] && $timestamp <= (int) $range[1]) return true;
		}
		return false;
	}

	private static function loadTeam(DbConnection $db, $teamId) {
		$sql = "SELECT V.*,COALESCE(NULLIF(V.user_id_actual,0),V.user_id) AS owner_user_id,U.nick AS manager_name,L.name AS league_name,L.logo AS league_logo,L.land AS country
			FROM verein V LEFT JOIN user U ON U.id=COALESCE(NULLIF(V.user_id_actual,0),V.user_id) LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=" . (int) $teamId . " LIMIT 1";
		$r = @$db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $row;
	}

	private static function resolveSeasonScope(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		$cycleId = 0;
		$label = '';
		if ($seasonId > 0) {
			$cycleJoin = self::hasTable($db, 'season_cycle') ? ' LEFT JOIN season_cycle C ON C.id=S.season_cycle_id' : '';
			$cycleSelect = self::hasTable($db, 'season_cycle') ? ',S.season_cycle_id,C.name AS cycle_name' : ",0 AS season_cycle_id,'' AS cycle_name";
			$r = @$db->connection->query("SELECT S.name" . $cycleSelect . " FROM saison S" . $cycleJoin . " WHERE S.id=" . $seasonId . " LIMIT 1");
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) $r->free();
			$cycleId = (int) ($row['season_cycle_id'] ?? 0);
			$label = (string) (($row['cycle_name'] ?? '') !== '' ? $row['cycle_name'] : ($row['name'] ?? ''));
		}
		$ids = array();
		if ($cycleId > 0) {
			$r = @$db->connection->query("SELECT id FROM saison WHERE season_cycle_id=" . $cycleId . " ORDER BY id");
			if ($r) { while ($row = $r->fetch_assoc()) $ids[] = (int) $row['id']; $r->free(); }
		}
		if (!count($ids) && $seasonId > 0) $ids[] = $seasonId;
		return array('cycle_id' => $cycleId, 'label' => $label, 'season_ids' => $ids);
	}

	private static function competitionLabel(array $match) {
		if ((string) ($match['spieltyp'] ?? '') === 'Pokalspiel' && trim((string) ($match['pokalname'] ?? '')) !== '') return (string) $match['pokalname'];
		return trim((string) ($match['league_name'] ?? '')) !== '' ? (string) $match['league_name'] : (string) ($match['spieltyp'] ?? 'Pflichtspiel');
	}

	private static function lineupState(array $match) {
		if (isset($match['lineup_state'])) return (string) $match['lineup_state'];
		return (int) ($match['missed'] ?? 0) === 1 ? 'emergency_ai' : 'submitted';
	}

	private static function normalizeRules(array $rules) {
		$streakDismiss = max(2, min(20, (int) ($rules['streak_dismiss'] ?? self::STREAK_DISMISS)));
		$seasonDismiss = max(2, min(50, (int) ($rules['season_dismiss'] ?? self::SEASON_MISS_DISMISS)));
		$seasonObservation = max(1, min($seasonDismiss - 1, (int) ($rules['season_observation'] ?? self::SEASON_OBSERVATION)));
		$seasonWarning = max($seasonObservation, min($seasonDismiss - 1, (int) ($rules['season_warning'] ?? self::SEASON_WARNING)));
		return array(
			'streak_warning' => max(1, min($streakDismiss - 1, (int) ($rules['streak_warning'] ?? 2))),
			'streak_dismiss' => $streakDismiss,
			'season_observation' => $seasonObservation,
			'season_warning' => $seasonWarning,
			'season_dismiss' => $seasonDismiss,
			'exclude_absence' => (int) ($rules['exclude_absence'] ?? 1) === 1 ? 1 : 0,
			'national_enabled' => (int) ($rules['national_enabled'] ?? 1) === 1 ? 1 : 0,
			'auto_dismiss' => (int) ($rules['auto_dismiss'] ?? 1) === 1 ? 1 : 0,
		);
	}

	private static function hasTable(DbConnection $db, $table) {
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string((string) $table) . "'");
		$ok = $res && $res->num_rows > 0;
		if ($res) $res->free();
		return $ok;
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string((string) $column) . "'");
		$ok = $res && $res->num_rows > 0;
		if ($res) $res->free();
		return $ok;
	}
}

?>
