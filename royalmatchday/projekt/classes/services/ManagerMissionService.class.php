<?php

/**
 * Manager-Missionen: dauerhaft, wöchentlich, saisonal + Belohnungen.
 */
class ManagerMissionService {
	const T_DEF = 'manager_mission_def';
	const T_PROGRESS = 'manager_mission_progress';
	const T_WEEKLY_PICK = 'manager_mission_weekly_pick';

	private static $_schemaEnsured = false;
	private static $_defaultsSeeded = false;

	public static function isEnabled() {
		return (int) getConfig('manager_missions_enabled', 1) === 1
			&& class_exists('ManagerActivityService') && ManagerActivityService::isEnabled();
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_DEF . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`mission_key` VARCHAR(64) NOT NULL,
				`category` VARCHAR(16) NOT NULL DEFAULT 'permanent',
				`goal_type` VARCHAR(16) NOT NULL DEFAULT 'activity',
				`period_type` VARCHAR(16) NOT NULL DEFAULT 'permanent',
				`club_tier` VARCHAR(8) NOT NULL DEFAULT 'all',
				`tier` VARCHAR(8) NOT NULL DEFAULT '',
				`title_key` VARCHAR(80) NOT NULL DEFAULT '',
				`description_key` VARCHAR(80) NOT NULL DEFAULT '',
				`metric` VARCHAR(32) NOT NULL DEFAULT '',
				`target_value` INT(10) UNSIGNED NOT NULL DEFAULT 1,
				`reward_money` INT(11) NOT NULL DEFAULT 0,
				`reward_legacy` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`reward_badge` VARCHAR(32) DEFAULT NULL,
				`icon` VARCHAR(32) NOT NULL DEFAULT 'fa-trophy',
				`enabled` TINYINT(1) NOT NULL DEFAULT 1,
				`sort_order` SMALLINT(6) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_key` (`mission_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::ensureColumn($db, 'goal_type', "VARCHAR(16) NOT NULL DEFAULT 'activity' AFTER `category`");
		self::ensureColumn($db, 'club_tier', "VARCHAR(8) NOT NULL DEFAULT 'all' AFTER `period_type`");
		self::ensureColumn($db, 'tier', "VARCHAR(8) NOT NULL DEFAULT '' AFTER `club_tier`");
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_PROGRESS . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`user_id` INT(10) UNSIGNED NOT NULL,
				`mission_id` INT(10) UNSIGNED NOT NULL,
				`period_key` VARCHAR(16) NOT NULL DEFAULT '',
				`progress` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`completed_at` INT(10) UNSIGNED DEFAULT NULL,
				`rewarded_at` INT(10) UNSIGNED DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_user_mission_period` (`user_id`,`mission_id`,`period_key`),
				KEY `idx_user` (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_WEEKLY_PICK . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`user_id` INT(10) UNSIGNED NOT NULL,
				`week_key` VARCHAR(16) NOT NULL DEFAULT '',
				`mission_id` INT(10) UNSIGNED NOT NULL,
				`pick_type` VARCHAR(8) NOT NULL DEFAULT 'random',
				`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_user_week_mission` (`user_id`,`week_key`,`mission_id`),
				KEY `idx_user_week` (`user_id`,`week_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function ensureDefaultMissions(DbConnection $db) {
		self::ensureSchema($db);
		if (self::$_defaultsSeeded) {
			return;
		}
		$defs = self::defaultMissionDefinitions();
		foreach ($defs as $d) {
			$key = $db->connection->real_escape_string((string) $d['mission_key']);
			$chk = @$db->connection->query("SELECT id FROM `" . self::T_DEF . "` WHERE mission_key = '" . $key . "' LIMIT 1");
			if ($chk && $chk->num_rows > 0) {
				if ($chk) {
					$chk->free();
				}
				continue;
			}
			if ($chk) {
				$chk->free();
			}
			$db->queryInsert($d, self::T_DEF);
		}
		self::$_defaultsSeeded = true;
	}

	/**
	 * @return array{daily:array,weekly:array,season:array,permanent:array,daily_bonus:array}
	 */
	public static function getDashboard(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId) {
		self::ensureDefaultMissions($db);
		$userId = (int) $userId;
		$out = array(
			'daily_bonus' => class_exists('ManagerDailyBonusService')
				? ManagerDailyBonusService::getSummary($db, $userId) : array(),
			'club_tier' => '',
			'club_tier_label' => '',
			'weekly_random' => array(),
			'weekly_bonus' => array(),
			'recent_completed' => array(),
			'filter_counts' => array(),
			'activity' => array(),
			'development' => array(),
			'performance' => array(),
			'event' => array(),
			'daily' => array(),
			'weekly' => array(),
			'season' => array(),
			'permanent' => array(),
		);
		if (!self::isEnabled() || $userId < 1) {
			return $out;
		}
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::getLegacyClubId($db, $userId) < 1) {
			return $out;
		}

		$clubId = class_exists('ManagerMainClubService')
			? ManagerMainClubService::getLegacyClubId($db, $userId) : 0;
		$clubTier = self::resolveClubTier($db, $clubId);
		$out['club_tier'] = $clubTier;
		$out['club_tier_label'] = self::clubTierLabel($i18n, $clubTier);

		self::syncWeeklyActivityMetrics($websoccer, $db, $userId);

		$featuredMissionIds = array();
		$weeklyPicks = self::ensureWeeklyPicks($websoccer, $db, $userId, $clubTier);
		foreach ($weeklyPicks['random'] as $def) {
			$item = self::buildMissionItem($websoccer, $db, $i18n, $userId, $def);
			$item['featured_type'] = 'random';
			$item['is_featured'] = true;
			$out['weekly_random'][] = $item;
			$featuredMissionIds[(int) ($def['id'] ?? 0)] = true;
		}
		foreach ($weeklyPicks['bonus'] as $def) {
			$item = self::buildMissionItem($websoccer, $db, $i18n, $userId, $def);
			$item['featured_type'] = 'bonus';
			$item['is_featured'] = true;
			$item['is_bonus'] = true;
			$out['weekly_bonus'][] = $item;
			$featuredMissionIds[(int) ($def['id'] ?? 0)] = true;
		}

		$res = $db->querySelect('*', self::T_DEF, 'enabled = 1 ORDER BY sort_order ASC, id ASC');
		if (!$res) {
			$out['filter_counts'] = self::buildFilterCounts($out);
			return $out;
		}
		while ($def = $res->fetch_array()) {
			if (!self::missionMatchesClubTier($def, $clubTier)) {
				continue;
			}
			$missionId = (int) ($def['id'] ?? 0);
			$periodType = (string) ($def['period_type'] ?? '');
			if (!empty($featuredMissionIds[$missionId]) && $periodType === 'weekly') {
				continue;
			}
			$item = self::buildMissionItem($websoccer, $db, $i18n, $userId, $def);
			$goalType = (string) ($def['goal_type'] ?? '');
			if ($goalType === '') {
				$goalType = (string) ($def['category'] ?? 'permanent');
			}
			$bucket = $goalType;
			if (!isset($out[$bucket])) {
				$bucket = (string) ($def['category'] ?? 'permanent');
			}
			if (!isset($out[$bucket])) {
				$out[$bucket] = array();
			}
			$out[$bucket][] = $item;
		}
		$res->free();
		$out['recent_completed'] = self::getRecentCompletions($websoccer, $db, $i18n, $userId, 5);
		$out['filter_counts'] = self::buildFilterCounts($out);
		return $out;
	}

	public static function onDailyLogin(WebSoccer $websoccer, DbConnection $db, $userId, $streak) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureDefaultMissions($db);
		$userId = (int) $userId;
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::getLegacyClubId($db, $userId) < 1) {
			return;
		}
		$loginDays = class_exists('ManagerDailyBonusService')
			? (int) ManagerDailyBonusService::getSummary($db, $userId)['login_days_total'] : (int) $streak;
		self::setProgressForMetric($websoccer, $db, $userId, 'login_days', $loginDays);
		self::setProgressForMetric($websoccer, $db, $userId, 'login_streak', (int) $streak);
	}

	public static function onMatchCompleted(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		if (!self::isEnabled()) {
			return;
		}
		if ($match->type === 'Freundschaft') {
			self::onFriendlyMatchCompleted($websoccer, $db, $match);
			return;
		}
		if ($match->type !== 'Ligaspiel') {
			return;
		}
		self::ensureDefaultMissions($db);
		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			if (!$team || !empty($team->isNationalTeam)) {
				continue;
			}
			$userId = self::resolveUserIdForTeam($db, (int) $team->id);
			if ($userId < 1) {
				continue;
			}
			$legacyClub = class_exists('ManagerMainClubService')
				? ManagerMainClubService::getLegacyClubId($db, $userId) : (int) $team->id;
			if ($legacyClub !== (int) $team->id) {
				continue;
			}
			$won = $team->getGoals() > (($team === $match->homeTeam) ? $match->guestTeam->getGoals() : $match->homeTeam->getGoals());
			$goals = (int) $team->getGoals();
			$conceded = ($team === $match->homeTeam) ? (int) $match->guestTeam->getGoals() : (int) $match->homeTeam->getGoals();
			$cleanSheet = $conceded === 0 && $goals > 0;

			$isDraw = $team->getGoals() === (($team === $match->homeTeam) ? $match->guestTeam->getGoals() : $match->homeTeam->getGoals());
			$points = $won ? 3 : ($isDraw ? 1 : 0);
			if ($points > 0) {
				self::incrementMetric($websoccer, $db, $userId, 'league_points_week', $points);
			}

			if ($won) {
				self::incrementMetric($websoccer, $db, $userId, 'wins_week', 1);
				if ($team === $match->homeTeam) {
					self::incrementMetric($websoccer, $db, $userId, 'home_wins_week', 1);
				} else {
					self::incrementMetric($websoccer, $db, $userId, 'away_wins_week', 1);
				}
				$streak = self::queryCurrentWinStreak($db, (int) $team->id);
				self::setProgressForMetric($websoccer, $db, $userId, 'win_streak', $streak);
				$oppId = ($team === $match->homeTeam) ? (int) $match->guestTeam->id : (int) $match->homeTeam->id;
				if (self::isUpsetWin($db, (int) $team->id, $oppId)) {
					self::incrementMetric($websoccer, $db, $userId, 'upset_wins_week', 1);
				}
			} else {
				self::setProgressForMetric($websoccer, $db, $userId, 'win_streak', 0);
			}
			if ($goals > 0) {
				self::incrementMetric($websoccer, $db, $userId, 'goals_week', $goals);
				self::bumpWeeklyMaxMetric($websoccer, $db, $userId, 'goals_single_match_week', $goals);
			}
			if ($cleanSheet) {
				self::incrementMetric($websoccer, $db, $userId, 'clean_sheets_week', 1);
			}
			$lost = !$won && $team->getGoals() < (($team === $match->homeTeam) ? $match->guestTeam->getGoals() : $match->homeTeam->getGoals());
			if ($lost) {
				self::setProgressForMetric($websoccer, $db, $userId, 'unbeaten_week', 0);
			} else {
				self::incrementMetric($websoccer, $db, $userId, 'unbeaten_week', 1);
			}
		}
	}

	/**
	 * Nach Liga-Saisonabschluss (season-complete): Meister, Aufstieg, Klassenerhalt, Pokal.
	 */
	public static function onLeagueSeasonEndForTeam(
		WebSoccer $websoccer,
		DbConnection $db,
		$seasonId,
		$leagueId,
		array $team,
		$rank,
		array $moveConfigs
	) {
		if (!self::isEnabled()) {
			return;
		}
		$userId = (int) ($team['user_id'] ?? 0);
		$teamId = (int) ($team['id'] ?? 0);
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$rank = (int) $rank;
		if ($userId < 1 || $teamId < 1 || $seasonId < 1) {
			return;
		}
		self::ensureDefaultMissions($db);
		if (class_exists('ManagerMainClubService')
			&& ManagerMainClubService::getLegacyClubId($db, $userId) !== $teamId) {
			return;
		}

		if ($rank === 1) {
			self::completeSeasonMetric($websoccer, $db, $userId, 'season_champion', $seasonId);
		}

		$promoteTarget = 0;
		$relegTarget = 0;
		$metaRes = $db->querySelect(
			'promote_target_league_id,relegate_target_league_id',
			'liga',
			'id = %d',
			$leagueId,
			1
		);
		$meta = $metaRes ? $metaRes->fetch_array() : null;
		if ($metaRes) {
			$metaRes->free();
		}
		if ($meta) {
			$promoteTarget = (int) ($meta['promote_target_league_id'] ?? 0);
			$relegTarget = (int) ($meta['relegate_target_league_id'] ?? 0);
		}

		$promoted = false;
		$relegated = false;
		foreach ($moveConfigs as $moveConfig) {
			$from = (int) ($moveConfig['rank_from'] ?? 0);
			$to = (int) ($moveConfig['rank_to'] ?? 0);
			if ($rank < $from || $rank > $to) {
				continue;
			}
			$targetLeague = (int) ($moveConfig['target_league_id'] ?? 0);
			if ($promoteTarget > 0 && $targetLeague === $promoteTarget) {
				$promoted = true;
			}
			if ($relegTarget > 0 && $targetLeague === $relegTarget) {
				$relegated = true;
			}
		}
		if ($promoted) {
			self::completeSeasonMetric($websoccer, $db, $userId, 'season_promoted', $seasonId);
		}
		if (!$relegated) {
			self::completeSeasonMetric($websoccer, $db, $userId, 'season_survival', $seasonId);
		}

		if (self::teamWonCupFinalInSeason($db, $teamId, $seasonId)) {
			self::completeSeasonMetric($websoccer, $db, $userId, 'season_cup_win', $seasonId);
		}
		if (self::teamWonIntlFinalInSeason($db, $teamId, $seasonId)) {
			self::completeSeasonMetric($websoccer, $db, $userId, 'season_intl_win', $seasonId);
		}

		$minTarget = (int) ($team['min_target_rank'] ?? 0);
		if ($minTarget > 0 && $rank <= $minTarget) {
			self::completeSeasonMetric($websoccer, $db, $userId, 'season_table_goal', $seasonId);
		}

		if (class_exists('ManagerLoyaltyService')) {
			ManagerLoyaltyService::onLeagueSeasonEnd($db, $userId, $teamId, $seasonId);
		}
	}

	public static function onPlayerSold(WebSoccer $websoccer, DbConnection $db, $userId, $clubId, $amount) {
		if (!self::isEnabled()) {
			return;
		}
		$userId = (int) $userId;
		$clubId = (int) $clubId;
		$amount = (int) $amount;
		if ($userId < 1 || $clubId < 1 || $amount < 1) {
			return;
		}
		if (class_exists('ManagerMainClubService')
			&& ManagerMainClubService::getLegacyClubId($db, $userId) !== $clubId) {
			return;
		}
		self::ensureDefaultMissions($db);
		self::incrementMetric($websoccer, $db, $userId, 'transfer_sales_total', $amount);
	}

	public static function onYouthPromoted(WebSoccer $websoccer, DbConnection $db, $userId, $clubId) {
		if (!self::isEnabled()) {
			return;
		}
		$userId = (int) $userId;
		$clubId = (int) $clubId;
		if ($userId < 1 || $clubId < 1) {
			return;
		}
		if (class_exists('ManagerMainClubService')
			&& ManagerMainClubService::getLegacyClubId($db, $userId) !== $clubId) {
			return;
		}
		self::ensureDefaultMissions($db);
		self::incrementMetric($websoccer, $db, $userId, 'youth_promotions', 1);
		self::incrementMetric($websoccer, $db, $userId, 'youth_promotions_week', 1);
	}

	public static function completeByKey(WebSoccer $websoccer, DbConnection $db, $userId, $missionKey) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureDefaultMissions($db);
		$res = $db->querySelect('*', self::T_DEF, 'mission_key = \'%s\' AND enabled = 1', (string) $missionKey, 1);
		$def = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$def) {
			return;
		}
		$pk = self::periodKeyForDef($def);
		$target = max(1, (int) ($def['target_value'] ?? 1));
		self::tryComplete($websoccer, $db, (int) $userId, $def, $pk, $target);
	}

	/**
	 * @return array<int, array>
	 */
	public static function getDefinitionsForAdmin(DbConnection $db) {
		self::ensureDefaultMissions($db);
		$rows = array();
		$res = $db->querySelect('*', self::T_DEF, '1=1 ORDER BY category ASC, sort_order ASC, id ASC');
		if (!$res) {
			return $rows;
		}
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function updateDefinitionFromAdmin(DbConnection $db, $missionId, array $data) {
		self::ensureSchema($db);
		$missionId = (int) $missionId;
		if ($missionId < 1) {
			return false;
		}
		$allowed = array('enabled', 'target_value', 'reward_money', 'reward_legacy', 'sort_order', 'club_tier', 'tier');
		$update = array();
		foreach ($allowed as $key) {
			if (!array_key_exists($key, $data)) {
				continue;
			}
			if ($key === 'club_tier' || $key === 'tier') {
				$update[$key] = substr((string) $data[$key], 0, 8);
			} else {
				$update[$key] = (string) (int) $data[$key];
			}
		}
		if (!count($update)) {
			return false;
		}
		$db->queryUpdate($update, self::T_DEF, 'id = %d', $missionId);
		return true;
	}

	public static function onActivityRecorded(WebSoccer $websoccer, DbConnection $db, $userId, $eventType) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureDefaultMissions($db);
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		if (class_exists('ManagerMainClubService') && ManagerMainClubService::getLegacyClubId($db, $userId) < 1) {
			return;
		}

		$eventType = (string) $eventType;
		if ($eventType === 'shoutbox_post') {
			self::incrementMetric($websoccer, $db, $userId, 'shoutbox_posts', 1);
			self::incrementMetric($websoccer, $db, $userId, 'shoutbox_posts_week', 1);
		}
		if ($eventType === 'login') {
			$days = class_exists('ManagerDailyBonusService')
				? (int) ManagerDailyBonusService::getSummary($db, $userId)['login_days_total'] : 0;
			self::setProgressForMetric($websoccer, $db, $userId, 'login_days', $days);
			self::syncWeeklyActivityMetrics($websoccer, $db, $userId);
		}
		if ($eventType === 'formation') {
			self::incrementMetric($websoccer, $db, $userId, 'formation_saves_week', 1);
		}
		if ($eventType === 'training') {
			self::incrementMetric($websoccer, $db, $userId, 'training_week', 1);
		}
		if ($eventType === 'transfer_accept') {
			self::incrementMetric($websoccer, $db, $userId, 'transfers_week', 1);
		}
		if ($eventType === 'transfer_offer') {
			self::incrementMetric($websoccer, $db, $userId, 'transfer_offers_week', 1);
		}
		if ($eventType === 'message_send') {
			self::incrementMetric($websoccer, $db, $userId, 'messages_week', 1);
		}
		if ($eventType === 'transfermarket_view' || $eventType === 'transfer_bid') {
			self::incrementMetric($websoccer, $db, $userId, 'tm_views_week', 1);
		}
		if (strpos($eventType, 'forum_') === 0) {
			self::incrementMetric($websoccer, $db, $userId, 'forum_posts', 1);
			self::incrementMetric($websoccer, $db, $userId, 'forum_posts_week', 1);
		}
	}

	public static function onClubNewsPublished(WebSoccer $websoccer, DbConnection $db, $userId) {
		if (!self::isEnabled()) {
			return;
		}
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		self::ensureDefaultMissions($db);
		self::incrementMetric($websoccer, $db, $userId, 'club_news_week', 1);
	}

	private static function onFriendlyMatchCompleted(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		self::ensureDefaultMissions($db);
		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			if (!$team || !empty($team->isNationalTeam)) {
				continue;
			}
			$userId = self::resolveUserIdForTeam($db, (int) $team->id);
			if ($userId < 1) {
				continue;
			}
			if (class_exists('ManagerMainClubService')
				&& ManagerMainClubService::getLegacyClubId($db, $userId) !== (int) $team->id) {
				continue;
			}
			self::incrementMetric($websoccer, $db, $userId, 'friendlies_week', 1);
		}
	}

	private static function bumpWeeklyMaxMetric(WebSoccer $websoccer, DbConnection $db, $userId, $metric, $value) {
		$value = (int) $value;
		if ($value < 1) {
			return;
		}
		$res = $db->querySelect('id, metric, target_value, category, period_type', self::T_DEF, 'enabled = 1 AND metric = \'%s\'', $metric);
		if (!$res) {
			return;
		}
		while ($def = $res->fetch_array()) {
			$pk = self::periodKeyForDef($def);
			$row = self::getProgressRow($db, $userId, (int) $def['id'], $pk);
			if (!empty($row['completed_at'])) {
				continue;
			}
			$cur = (int) ($row['progress'] ?? 0);
			if ($value <= $cur) {
				continue;
			}
			self::saveProgress($db, $userId, (int) $def['id'], $pk, $value);
			self::tryComplete($websoccer, $db, $userId, $def, $pk, $value);
		}
		$res->free();
	}

	public static function sumLegacyBonusForUser(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		$sql = 'SELECT D.reward_legacy, D.reward_money, D.tier FROM `' . self::T_PROGRESS . '` AS P'
			. ' INNER JOIN `' . self::T_DEF . '` AS D ON D.id = P.mission_id'
			. ' WHERE P.user_id = ' . $userId . ' AND P.completed_at IS NOT NULL AND P.completed_at > 0';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0;
		}
		$sum = 0;
		while ($row = $r->fetch_assoc()) {
			$eff = self::effectiveRewardsFromDef($row);
			$sum += (int) $eff['legacy'];
		}
		$r->free();
		return $sum;
	}

	private static function buildMissionItem(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId, array $def) {
		$missionId = (int) ($def['id'] ?? 0);
		$periodKey = self::periodKeyForDef($def);
		$progress = self::getProgressRow($db, $userId, $missionId, $periodKey);
		$current = (int) ($progress['progress'] ?? 0);
		$target = max(1, (int) ($def['target_value'] ?? 1));
		$completed = !empty($progress['completed_at']);
		$titleKey = (string) ($def['title_key'] ?? '');
		$descKey = (string) ($def['description_key'] ?? '');
		$tier = (string) ($def['tier'] ?? '');
		$eff = self::effectiveRewardsFromDef($def);
		return array(
			'id' => $missionId,
			'mission_key' => (string) ($def['mission_key'] ?? ''),
			'title' => self::resolveMissionText($i18n, $titleKey, $def, 'title'),
			'description' => self::resolveMissionText($i18n, $descKey, $def, 'description'),
			'goal_type' => (string) ($def['goal_type'] ?? $def['category'] ?? ''),
			'tier' => $tier,
			'tier_label' => self::tierLabel($i18n, $tier),
			'club_tier' => (string) ($def['club_tier'] ?? 'all'),
			'icon' => (string) ($def['icon'] ?? 'fa-trophy'),
			'progress' => min($current, $target),
			'target' => $target,
			'percent' => (int) min(100, round(100 * $current / $target)),
			'completed' => $completed,
			'reward_money' => (int) $eff['money'],
			'reward_legacy' => (int) $eff['legacy'],
			'reward_badge' => (string) ($def['reward_badge'] ?? ''),
			'period_key' => $periodKey,
			'is_featured' => false,
			'is_bonus' => false,
			'featured_type' => '',
		);
	}

	private static function incrementMetric(WebSoccer $websoccer, DbConnection $db, $userId, $metric, $delta) {
		$res = $db->querySelect('id, metric, target_value, category, period_type', self::T_DEF, 'enabled = 1 AND metric = \'%s\'', $metric);
		if (!$res) {
			return;
		}
		while ($def = $res->fetch_array()) {
			$pk = self::periodKeyForDef($def);
			$row = self::getProgressRow($db, $userId, (int) $def['id'], $pk);
			if (!empty($row['completed_at'])) {
				continue;
			}
			$newVal = (int) ($row['progress'] ?? 0) + (int) $delta;
			self::saveProgress($db, $userId, (int) $def['id'], $pk, $newVal);
			self::tryComplete($websoccer, $db, $userId, $def, $pk, $newVal);
		}
		$res->free();
	}

	private static function completeByMetric(WebSoccer $websoccer, DbConnection $db, $userId, $metric, $value) {
		self::setProgressForMetric($websoccer, $db, $userId, $metric, (int) $value);
	}

	private static function completeSeasonMetric(WebSoccer $websoccer, DbConnection $db, $userId, $metric, $seasonId) {
		$periodKey = 's' . (int) $seasonId;
		$res = $db->querySelect('*', self::T_DEF, 'enabled = 1 AND metric = \'%s\' AND period_type = \'season\'', $metric);
		if (!$res) {
			return;
		}
		while ($def = $res->fetch_array()) {
			$target = max(1, (int) ($def['target_value'] ?? 1));
			self::tryComplete($websoccer, $db, (int) $userId, $def, $periodKey, $target);
		}
		$res->free();
	}

	private static function teamWonIntlFinalInSeason(DbConnection $db, $teamId, $seasonId) {
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		if ($teamId < 1 || $seasonId < 1) {
			return false;
		}
		$clName = $db->connection->real_escape_string((string) getConfig('intcomp_cl_name', 'Champions League'));
		$elName = $db->connection->real_escape_string((string) getConfig('intcomp_el_name', 'Europa League'));
		$scName = $db->connection->real_escape_string((string) getConfig('intcomp_supercup_name', 'Super Cup'));
		$sql = 'SELECT COUNT(*) AS c FROM achievement AS A'
			. ' INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id AND CR.finalround = \'1\''
			. ' INNER JOIN cup AS C ON C.id = CR.cup_id'
			. ' WHERE A.team_id = ' . $teamId . ' AND A.season_id = ' . $seasonId
			. ' AND A.rank = 1 AND C.name IN (\'' . $clName . '\',\'' . $elName . '\',\'' . $scName . '\')';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return false;
		}
		$row = $r->fetch_assoc();
		$r->free();
		return (int) ($row['c'] ?? 0) > 0;
	}

	private static function teamWonCupFinalInSeason(DbConnection $db, $teamId, $seasonId) {
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		if ($teamId < 1 || $seasonId < 1) {
			return false;
		}
		$clName = $db->connection->real_escape_string((string) getConfig('intcomp_cl_name', 'Champions League'));
		$elName = $db->connection->real_escape_string((string) getConfig('intcomp_el_name', 'Europa League'));
		$scName = $db->connection->real_escape_string((string) getConfig('intcomp_supercup_name', 'Super Cup'));
		$sql = 'SELECT COUNT(*) AS c FROM achievement AS A'
			. ' INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id AND CR.finalround = \'1\''
			. ' INNER JOIN cup AS C ON C.id = CR.cup_id'
			. ' WHERE A.team_id = ' . $teamId . ' AND A.season_id = ' . $seasonId
			. ' AND A.rank = 1 AND C.name NOT IN (\'' . $clName . '\',\'' . $elName . '\',\'' . $scName . '\')';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return false;
		}
		$row = $r->fetch_assoc();
		$r->free();
		return (int) ($row['c'] ?? 0) > 0;
	}

	private static function setProgressForMetric(WebSoccer $websoccer, DbConnection $db, $userId, $metric, $value) {
		$value = (int) $value;
		$res = $db->querySelect('*', self::T_DEF, 'enabled = 1 AND metric = \'%s\'', $metric);
		if (!$res) {
			return;
		}
		while ($def = $res->fetch_array()) {
			$pk = self::periodKeyForDef($def);
			$row = self::getProgressRow($db, $userId, (int) $def['id'], $pk);
			if (!empty($row['completed_at'])) {
				continue;
			}
			if ((int) ($row['progress'] ?? 0) >= $value) {
				continue;
			}
			self::saveProgress($db, $userId, (int) $def['id'], $pk, $value);
			self::tryComplete($websoccer, $db, $userId, $def, $pk, $value);
		}
		$res->free();
	}

	private static function tryComplete(WebSoccer $websoccer, DbConnection $db, $userId, array $def, $periodKey, $progress) {
		$target = max(1, (int) ($def['target_value'] ?? 1));
		if ((int) $progress < $target) {
			return;
		}
		$missionId = (int) ($def['id'] ?? 0);
		$row = self::getProgressRow($db, $userId, $missionId, $periodKey);
		if (!empty($row['completed_at'])) {
			return;
		}
		$now = (int) getNowAsTimestamp();
		self::saveProgress($db, $userId, $missionId, $periodKey, (int) $progress, $now);
		self::grantRewards($websoccer, $db, $userId, $def);
		if (class_exists('ManagerLegacyService')) {
			ManagerLegacyService::recomputeUser($websoccer, $db, $userId);
		}
		if (class_exists('NotificationsDataService')) {
			$goalType = (string) ($def['goal_type'] ?? $def['category'] ?? 'all');
			if ($goalType === '') {
				$goalType = 'all';
			}
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$userId,
				'manager_mission_completed_notify',
				array(
					'details' => self::buildMissionCompletedNotifyDetails($def),
				),
				null,
				'managerworld',
				'mw_tab=missions&mw_mcat=' . rawurlencode($goalType)
			);
		}
	}

	private static function grantRewards(WebSoccer $websoccer, DbConnection $db, $userId, array $def) {
		$eff = self::effectiveRewardsFromDef($def);
		$money = (int) $eff['money'];
		if ($money > 0) {
			$clubId = class_exists('ManagerMainClubService')
				? ManagerMainClubService::getLegacyClubId($db, $userId) : 0;
			if ($clubId > 0) {
				try {
					BankAccountDataService::creditAmount($websoccer, $db, $clubId, $money, 'manager_mission_reward', 'Mission');
				} catch (Exception $e) {
					// ignore
				}
			}
		}
	}

	private static function getProgressRow(DbConnection $db, $userId, $missionId, $periodKey) {
		$res = $db->querySelect(
			'*',
			self::T_PROGRESS,
			'user_id = %d AND mission_id = %d AND period_key = \'%s\'',
			array((int) $userId, (int) $missionId, (string) $periodKey),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? $row : array();
	}

	private static function saveProgress(DbConnection $db, $userId, $missionId, $periodKey, $progress, $completedAt = null) {
		$row = self::getProgressRow($db, $userId, $missionId, $periodKey);
		$data = array('progress' => (string) (int) $progress);
		if ($completedAt !== null) {
			$data['completed_at'] = (string) (int) $completedAt;
			$data['rewarded_at'] = (string) (int) $completedAt;
		}
		if (!empty($row['id'])) {
			$db->queryUpdate($data, self::T_PROGRESS, 'id = %d', (int) $row['id']);
		} else {
			$data['user_id'] = (string) (int) $userId;
			$data['mission_id'] = (string) (int) $missionId;
			$data['period_key'] = (string) $periodKey;
			$db->queryInsert($data, self::T_PROGRESS);
		}
	}

	private static function periodKeyForDef(array $def) {
		$type = (string) ($def['period_type'] ?? 'permanent');
		if ($type === 'weekly') {
			return class_exists('ManagerActivityService')
				? ManagerActivityService::getWeekKey() : date('o-\WW');
		}
		if ($type === 'season') {
			return 's' . (int) getConfig('season_id', 0);
		}
		return '';
	}

	private static function resolveUserIdForTeam(DbConnection $db, $teamId) {
		$res = $db->querySelect('user_id', 'verein', 'id = %d AND status = 1', (int) $teamId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['user_id'] ?? 0) : 0;
	}

	private static function queryCurrentWinStreak(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$sql = "SELECT M.home_verein, M.gast_verein, M.home_tore, M.gast_tore FROM spiel AS M"
			. " WHERE M.berechnet = '1' AND (M.home_verein = {$teamId} OR M.gast_verein = {$teamId})"
			. " AND M.spieltyp <> 'Freundschaft' ORDER BY M.datum DESC, M.id DESC LIMIT 30";
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0;
		}
		$streak = 0;
		while ($row = $r->fetch_assoc()) {
			$home = (int) ($row['home_verein'] ?? 0);
			$guest = (int) ($row['gast_verein'] ?? 0);
			$hg = (int) ($row['home_tore'] ?? 0);
			$gg = (int) ($row['guest_tore'] ?? 0);
			$won = ($home === $teamId && $hg > $gg) || ($guest === $teamId && $gg > $hg);
			if ($won) {
				$streak++;
			} else {
				break;
			}
		}
		$r->free();
		return $streak;
	}

	private static function defaultMissionDefinitions() {
		if (class_exists('ManagerMissionCatalog')) {
			return ManagerMissionCatalog::allDefinitions();
		}
		return array();
	}

	private static function ensureColumn(DbConnection $db, $column, $definitionSql) {
		if (!$db || !isset($db->connection)) {
			return;
		}
		$col = $db->connection->real_escape_string((string) $column);
		$table = self::T_DEF;
		$chk = @$db->connection->query("SHOW COLUMNS FROM `{$table}` LIKE '{$col}'");
		if ($chk && $chk->num_rows > 0) {
			if ($chk) {
				$chk->free();
			}
			return;
		}
		if ($chk) {
			$chk->free();
		}
		@$db->connection->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$definitionSql}");
	}

	public static function resolveClubTier(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return 'mid';
		}
		$avg = 0;
		$res = $db->querySelect(
			'AVG(w_staerke) AS avg_strength',
			'spieler',
			'verein_id = %d AND status = \'1\'',
			$clubId,
			1
		);
		if ($res) {
			$row = $res->fetch_array();
			$res->free();
			$avg = (float) ($row['avg_strength'] ?? 0);
		}
		if ($avg < 1) {
			return 'mid';
		}
		if ($avg < 62) {
			return 'small';
		}
		if ($avg < 72) {
			return 'mid';
		}
		if ($avg < 80) {
			return 'strong';
		}
		return 'top';
	}

	private static function missionMatchesClubTier(array $def, $clubTier) {
		$need = (string) ($def['club_tier'] ?? 'all');
		if ($need === '' || $need === 'all') {
			return true;
		}
		$clubTier = (string) $clubTier;
		if ($need === $clubTier) {
			return true;
		}
		// Mittlere Vereine dürfen auch „small“-Entwicklungsziele sehen.
		if ($need === 'small' && in_array($clubTier, array('small', 'mid'), true)) {
			return true;
		}
		if ($need === 'mid' && in_array($clubTier, array('mid', 'strong'), true)) {
			return true;
		}
		return false;
	}

	private static function clubTierLabel(I18n $i18n, $tier) {
		$key = 'manager_mission_club_tier_' . (string) $tier;
		$txt = $i18n->getMessage($key);
		if (is_string($txt) && $txt !== '' && strpos($txt, '???') !== 0) {
			return $txt;
		}
		return (string) $tier;
	}

	private static function tierLabel(I18n $i18n, $tier) {
		$tier = (string) $tier;
		if ($tier === '') {
			return '';
		}
		$key = 'manager_mission_tier_' . $tier;
		$txt = $i18n->getMessage($key);
		if (is_string($txt) && $txt !== '' && strpos($txt, '???') !== 0) {
			return $txt;
		}
		return ucfirst($tier);
	}

	/**
	 * @return array<int,array{title:string,reward:string,completed_at:int,goal_type:string}>
	 */
	private static function getRecentCompletions(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId, $limit = 5) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		$limit = max(1, min(10, (int) $limit));
		$sql = 'SELECT P.completed_at, D.* FROM `' . self::T_PROGRESS . '` AS P'
			. ' INNER JOIN `' . self::T_DEF . '` AS D ON D.id = P.mission_id'
			. ' WHERE P.user_id = ' . $userId . ' AND P.completed_at IS NOT NULL AND P.completed_at > 0'
			. ' ORDER BY P.completed_at DESC LIMIT ' . $limit;
		$r = @$db->connection->query($sql);
		if (!$r) {
			return array();
		}
		$items = array();
		while ($def = $r->fetch_assoc()) {
			$goalType = (string) ($def['goal_type'] ?? $def['category'] ?? 'all');
			if ($goalType === '') {
				$goalType = 'all';
			}
			$items[] = array(
				'title' => self::resolveMissionText($i18n, (string) ($def['title_key'] ?? ''), $def, 'title'),
				'reward' => self::formatMissionRewardSummary($def),
				'completed_at' => (int) ($def['completed_at'] ?? 0),
				'goal_type' => $goalType,
			);
		}
		$r->free();
		return $items;
	}

	public static function resolveMissionTitleForNotifyPublic(array $def) {
		return self::resolveMissionTitleForNotify($def);
	}

	public static function formatMissionRewardByMissionKey($missionKey) {
		$missionKey = (string) $missionKey;
		if ($missionKey === '' || !class_exists('ManagerMissionCatalog')) {
			return '—';
		}
		foreach (ManagerMissionCatalog::allDefinitions() as $def) {
			if ((string) ($def['mission_key'] ?? '') === $missionKey) {
				return self::formatMissionRewardSummary($def);
			}
		}
		return '—';
	}

	private static function resolveMissionTitleForNotify(array $def) {
		$mk = (string) ($def['mission_key'] ?? '');
		if ($mk !== '' && class_exists('ManagerMissionCatalogTexts')) {
			$lang = self::resolveNotifyLanguage();
			$fromCatalog = ManagerMissionCatalogTexts::get($mk, 'title', $lang);
			if ($fromCatalog !== '') {
				return $fromCatalog;
			}
		}
		$titleKey = (string) ($def['title_key'] ?? '');
		if ($titleKey !== '' && function_exists('getMessage') && function_exists('hasMessage') && hasMessage($titleKey)) {
			$txt = getMessage($titleKey);
			if (is_string($txt) && $txt !== '' && strpos($txt, '???') === false && $txt !== $titleKey) {
				return $txt;
			}
		}
		return $mk !== '' ? str_replace('_', ' ', $mk) : 'Mission';
	}

	private static function resolveNotifyLanguage() {
		if (isset($_SESSION['lang']) && $_SESSION['lang'] === 'en') {
			return 'en';
		}
		return 'de';
	}

	private static function buildMissionCompletedNotifyDetails(array $def) {
		$title = self::resolveMissionTitleForNotify($def);
		$reward = self::formatMissionRewardSummary($def);
		if (self::resolveNotifyLanguage() === 'en') {
			return 'Mission "' . $title . '" completed. Reward: ' . $reward . '.';
		}
		return 'Mission „' . $title . '" abgeschlossen. Belohnung: ' . $reward . '.';
	}

	private static function formatMissionRewardSummary(array $def) {
		$eff = self::effectiveRewardsFromDef($def);
		$parts = array();
		if ((int) $eff['money'] > 0) {
			$parts[] = number_format((int) $eff['money'], 0, ',', '.') . ' €';
		}
		if ((int) $eff['legacy'] > 0) {
			$parts[] = '+' . (int) $eff['legacy'] . ' LP';
		}
		if (count($parts)) {
			return implode(' · ', $parts);
		}
		if (function_exists('getMessage')) {
			$none = getMessage('manager_mission_completed_no_reward');
			if (is_string($none) && $none !== '' && strpos($none, '???') !== 0) {
				return $none;
			}
		}
		return '—';
	}

	private static function resolveMissionText(I18n $i18n, $key, array $def, $field) {
		$key = (string) $key;
		if ($key !== '') {
			$txt = $i18n->getMessage($key);
			if (is_string($txt) && $txt !== '' && strpos($txt, '???') !== 0) {
				return $txt;
			}
		}
		$mk = (string) ($def['mission_key'] ?? '');
		if ($mk !== '' && class_exists('ManagerMissionCatalogTexts')) {
			$lang = 'de';
			if (isset($_SESSION['lang']) && $_SESSION['lang'] === 'en') {
				$lang = 'en';
			}
			$fromCatalog = ManagerMissionCatalogTexts::get($mk, $field, $lang);
			if ($fromCatalog !== '') {
				return $fromCatalog;
			}
		}
		$target = (int) ($def['target_value'] ?? 1);
		$metric = (string) ($def['metric'] ?? '');
		if ($field === 'description') {
			return $mk . ' (' . $metric . ' ≥ ' . $target . ')';
		}
		return str_replace('_', ' ', $mk);
	}

	public static function syncWeeklyActivityMetrics(WebSoccer $websoccer, DbConnection $db, $userId) {
		if (!self::isEnabled() || !class_exists('ManagerActivityService')) {
			return;
		}
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		$weekKey = ManagerActivityService::getWeekKey();
		$map = array(
			'login_days_week' => 'login',
			'formation_saves_week' => 'formation',
			'shoutbox_posts_week' => 'shoutbox_post',
			'training_week' => 'training',
			'messages_week' => 'message_send',
			'transfers_week' => 'transfer_accept',
		);
		foreach ($map as $metric => $eventType) {
			$cnt = self::countActivityEventsForWeek($db, $userId, $weekKey, $eventType);
			if ($cnt > 0) {
				self::setProgressForMetric($websoccer, $db, $userId, $metric, $cnt);
			}
		}
		$catCnt = self::countActivityCategoriesForWeek($db, $userId, $weekKey);
		if ($catCnt > 0) {
			self::setProgressForMetric($websoccer, $db, $userId, 'activity_categories_week', $catCnt);
		}
	}

	private static function countActivityCategoriesForWeek(DbConnection $db, $userId, $weekKey) {
		if (!class_exists('ManagerActivityService') || !isset($db->connection)) {
			return 0;
		}
		$userId = (int) $userId;
		$range = ManagerActivityService::getWeekRangeForKey((string) $weekKey);
		$start = (int) ($range['start'] ?? 0);
		$end = (int) ($range['end'] ?? 0);
		if ($start < 1 || $end < $start) {
			return 0;
		}
		$sql = "SELECT COUNT(DISTINCT category) AS c FROM `" . ManagerActivityService::T_EVENT . "`"
			. " WHERE user_id = {$userId} AND created_at >= {$start} AND created_at <= {$end}";
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0;
		}
		$row = $r->fetch_assoc();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function countActivityEventsForWeek(DbConnection $db, $userId, $weekKey, $eventType) {
		if (!class_exists('ManagerActivityService') || !isset($db->connection)) {
			return 0;
		}
		$userId = (int) $userId;
		$eventType = $db->connection->real_escape_string((string) $eventType);
		$range = ManagerActivityService::getWeekRangeForKey((string) $weekKey);
		$start = (int) ($range['start'] ?? 0);
		$end = (int) ($range['end'] ?? 0);
		if ($start < 1 || $end < $start) {
			return 0;
		}
		$sql = "SELECT COUNT(DISTINCT DATE_FORMAT(FROM_UNIXTIME(created_at), '%Y%m%d')) AS c"
			. " FROM `" . ManagerActivityService::T_EVENT . "`"
			. " WHERE user_id = {$userId} AND event_type = '{$eventType}'"
			. " AND created_at >= {$start} AND created_at <= {$end}";
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0;
		}
		$row = $r->fetch_assoc();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function isUpsetWin(DbConnection $db, $teamId, $oppId) {
		$teamId = (int) $teamId;
		$oppId = (int) $oppId;
		if ($teamId < 1 || $oppId < 1) {
			return false;
		}
		$own = self::avgSquadStrength($db, $teamId);
		$opp = self::avgSquadStrength($db, $oppId);
		return $opp >= $own + 3;
	}

	/**
	 * @return array{money:int,legacy:int}
	 */
	public static function effectiveRewardsFromDef(array $def) {
		$money = max(0, (int) ($def['reward_money'] ?? 0));
		$legacy = max(0, (int) ($def['reward_legacy'] ?? 0));
		$tier = (string) ($def['tier'] ?? '');
		$lpMult = 1.0;
		$moneyMult = 1.0;
		if ($tier === 'bronze') {
			$lpMult = (float) getConfig('manager_mission_lp_mult_bronze', 1);
			$moneyMult = (float) getConfig('manager_mission_money_mult_bronze', 1);
		} elseif ($tier === 'silver') {
			$lpMult = (float) getConfig('manager_mission_lp_mult_silver', 1.5);
			$moneyMult = (float) getConfig('manager_mission_money_mult_silver', 1.2);
		} elseif ($tier === 'gold') {
			$lpMult = (float) getConfig('manager_mission_lp_mult_gold', 2.5);
			$moneyMult = (float) getConfig('manager_mission_money_mult_gold', 1.5);
		}
		return array(
			'money' => max(0, (int) round($money * $moneyMult)),
			'legacy' => max(0, (int) round($legacy * $lpMult)),
		);
	}

	/**
	 * @return array{random:array<int,array>,bonus:array<int,array>}
	 */
	private static function ensureWeeklyPicks(WebSoccer $websoccer, DbConnection $db, $userId, $clubTier) {
		$out = array('random' => array(), 'bonus' => array());
		$userId = (int) $userId;
		if ($userId < 1) {
			return $out;
		}
		self::ensureSchema($db);
		$weekKey = class_exists('ManagerActivityService')
			? ManagerActivityService::getWeekKey() : date('o-\WW');
		$randomNeed = max(1, min(5, (int) getConfig('manager_mission_random_weekly_count', 3)));
		$bonusNeed = max(0, min(2, (int) getConfig('manager_mission_bonus_weekly_count', 1)));

		$loaded = self::loadWeeklyPickDefinitions($db, $userId, $weekKey);
		if (count($loaded['random']) >= $randomNeed && (!$bonusNeed || count($loaded['bonus']) >= $bonusNeed)) {
			return $loaded;
		}

		$pool = self::loadWeeklyRandomPool($db, $clubTier);
		if (!count($pool)) {
			return $loaded;
		}
		$alreadyIds = array();
		foreach ($loaded['random'] as $d) {
			$alreadyIds[(int) ($d['id'] ?? 0)] = true;
		}
		foreach ($loaded['bonus'] as $d) {
			$alreadyIds[(int) ($d['id'] ?? 0)] = true;
		}
		$available = array();
		foreach ($pool as $def) {
			$mid = (int) ($def['id'] ?? 0);
			if ($mid < 1 || !empty($alreadyIds[$mid])) {
				continue;
			}
			$available[] = $def;
		}
		if (!count($available)) {
			return $loaded;
		}

		$seed = abs((int) sprintf('%u', crc32($userId . '|' . $weekKey . '|' . (string) getConfig('season_id', '0'))));
		$available = self::seededShuffleArray($available, $seed);

		$now = (int) getNowAsTimestamp();
		$pickedRandom = $loaded['random'];
		$pickIds = array();
		foreach ($pickedRandom as $d) {
			$pickIds[(int) ($d['id'] ?? 0)] = true;
		}
		foreach ($available as $def) {
			if (count($pickedRandom) >= $randomNeed) {
				break;
			}
			$mid = (int) ($def['id'] ?? 0);
			if ($mid < 1 || !empty($pickIds[$mid])) {
				continue;
			}
			self::insertWeeklyPick($db, $userId, $weekKey, $mid, 'random', $now);
			$pickedRandom[] = $def;
			$pickIds[$mid] = true;
		}

		$pickedBonus = $loaded['bonus'];
		if ($bonusNeed > 0 && count($pickedBonus) < $bonusNeed) {
			$bonusCandidates = array();
			foreach ($available as $def) {
				$mid = (int) ($def['id'] ?? 0);
				if ($mid < 1 || !empty($pickIds[$mid])) {
					continue;
				}
				$bonusCandidates[] = $def;
			}
			usort($bonusCandidates, function($a, $b) {
				$ea = self::effectiveRewardsFromDef($a);
				$eb = self::effectiveRewardsFromDef($b);
				if ($ea['legacy'] === $eb['legacy']) {
					return $eb['money'] - $ea['money'];
				}
				return $eb['legacy'] - $ea['legacy'];
			});
			if (isset($bonusCandidates[0])) {
				$def = $bonusCandidates[0];
				$mid = (int) ($def['id'] ?? 0);
				self::insertWeeklyPick($db, $userId, $weekKey, $mid, 'bonus', $now);
				$pickedBonus[] = $def;
			}
		}

		return array(
			'random' => $pickedRandom,
			'bonus' => $pickedBonus,
		);
	}

	/**
	 * @return array{random:array<int,array>,bonus:array<int,array>}
	 */
	private static function loadWeeklyPickDefinitions(DbConnection $db, $userId, $weekKey) {
		$out = array('random' => array(), 'bonus' => array());
		$userId = (int) $userId;
		$weekKey = $db->connection->real_escape_string((string) $weekKey);
		$sql = 'SELECT P.pick_type, D.* FROM `' . self::T_WEEKLY_PICK . '` AS P'
			. ' INNER JOIN `' . self::T_DEF . '` AS D ON D.id = P.mission_id AND D.enabled = 1'
			. ' WHERE P.user_id = ' . $userId . " AND P.week_key = '" . $weekKey . "'"
			. ' ORDER BY P.id ASC';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return $out;
		}
		while ($row = $r->fetch_assoc()) {
			$type = (string) ($row['pick_type'] ?? 'random');
			if ($type === 'bonus') {
				$out['bonus'][] = $row;
			} else {
				$out['random'][] = $row;
			}
		}
		$r->free();
		return $out;
	}

	/**
	 * @return array<int,array>
	 */
	private static function loadWeeklyRandomPool(DbConnection $db, $clubTier) {
		$pool = array();
		$res = $db->querySelect(
			'*',
			self::T_DEF,
			"enabled = 1 AND period_type = 'weekly' AND goal_type IN ('development','performance','weekly','event') ORDER BY sort_order ASC, id ASC"
		);
		if (!$res) {
			return $pool;
		}
		while ($def = $res->fetch_array()) {
			if (self::missionMatchesClubTier($def, $clubTier)) {
				$pool[] = $def;
			}
		}
		$res->free();
		return $pool;
	}

	private static function insertWeeklyPick(DbConnection $db, $userId, $weekKey, $missionId, $pickType, $createdAt) {
		$userId = (int) $userId;
		$missionId = (int) $missionId;
		$pickType = ($pickType === 'bonus') ? 'bonus' : 'random';
		$chk = $db->querySelect(
			'id',
			self::T_WEEKLY_PICK,
			'user_id = %d AND week_key = \'%s\' AND mission_id = %d',
			array($userId, (string) $weekKey, $missionId),
			1
		);
		$exists = $chk && $chk->fetch_array();
		if ($chk) {
			$chk->free();
		}
		if ($exists) {
			return;
		}
		$db->queryInsert(array(
			'user_id' => (string) $userId,
			'week_key' => (string) $weekKey,
			'mission_id' => (string) $missionId,
			'pick_type' => $pickType,
			'created_at' => (string) (int) $createdAt,
		), self::T_WEEKLY_PICK);
	}

	/**
	 * @param array<int,array> $items
	 * @return array<int,array>
	 */
	private static function seededShuffleArray(array $items, $seed) {
		if (count($items) < 2) {
			return $items;
		}
		$seed = (int) $seed;
		for ($i = count($items) - 1; $i > 0; $i--) {
			$seed = (int) (($seed * 1103515245 + 12345) & 0x7fffffff);
			$j = $seed % ($i + 1);
			$tmp = $items[$i];
			$items[$i] = $items[$j];
			$items[$j] = $tmp;
		}
		return $items;
	}

	private static function buildFilterCounts(array $out) {
		$featured = count($out['weekly_random'] ?? array()) + count($out['weekly_bonus'] ?? array());
		return array(
			'featured' => $featured,
			'activity' => count($out['activity'] ?? array()),
			'development' => count($out['development'] ?? array()),
			'performance' => count($out['performance'] ?? array()),
			'event' => count($out['event'] ?? array()),
			'weekly' => count($out['weekly'] ?? array()),
			'season' => count($out['season'] ?? array()),
			'permanent' => count($out['permanent'] ?? array()),
			'all' => $featured
				+ count($out['activity'] ?? array())
				+ count($out['development'] ?? array())
				+ count($out['performance'] ?? array())
				+ count($out['event'] ?? array())
				+ count($out['weekly'] ?? array())
				+ count($out['season'] ?? array())
				+ count($out['permanent'] ?? array()),
		);
	}

	private static function avgSquadStrength(DbConnection $db, $teamId) {
		$res = $db->querySelect(
			'AVG(w_staerke) AS s',
			'spieler',
			'verein_id = %d AND status = \'1\'',
			(int) $teamId,
			1
		);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_array();
		$res->free();
		return (float) ($row['s'] ?? 0);
	}
}
