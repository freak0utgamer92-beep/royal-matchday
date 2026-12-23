<?php

/**
 * Manager milestone achievements / trophy cabinet (Phase 3c).
 */
class ManagerAchievementService {
	const T_MILESTONE = 'manager_milestone';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return class_exists('ManagerActivityService') && ManagerActivityService::isEnabled()
			&& (int) getConfig('manager_achievement_enabled', 1) === 1;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_MILESTONE . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`user_id` INT(10) UNSIGNED NOT NULL,
				`milestone_key` VARCHAR(48) NOT NULL,
				`unlocked_at` INT(10) UNSIGNED NOT NULL,
				`meta_json` VARCHAR(500) DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_user_milestone` (`user_id`,`milestone_key`),
				KEY `idx_user` (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	/**
	 * @return array<int,array{key:string,label:string,icon:string,unlocked:bool,unlocked_at:int}>
	 */
	public static function getDefinitions(I18n $i18n) {
		$keys = array(
			'career_10_matches', 'career_50_matches', 'career_200_matches',
			'first_title', 'three_titles',
			'legacy_500', 'legacy_2000', 'legacy_10000',
			'rank_pro', 'rank_legend',
			'season_award_1', 'season_award_5',
		);
		$defs = array();
		foreach ($keys as $key) {
			$defs[] = array(
				'key' => $key,
				'label' => $i18n->getMessage('manager_milestone_' . $key),
				'icon' => self::iconForKey($key),
			);
		}
		return $defs;
	}

	private static function iconForKey($key) {
		$map = array(
			'career_10_matches' => 'icon-flag',
			'career_50_matches' => 'icon-star',
			'career_200_matches' => 'icon-trophy',
			'first_title' => 'icon-certificate',
			'three_titles' => 'icon-certificate',
			'legacy_500' => 'icon-signal',
			'legacy_2000' => 'icon-signal',
			'legacy_10000' => 'icon-fire',
			'rank_pro' => 'icon-user',
			'rank_legend' => 'icon-star-empty',
			'season_award_1' => 'icon-gift',
			'season_award_5' => 'icon-gift',
		);
		return isset($map[$key]) ? $map[$key] : 'icon-ok';
	}

	/**
	 * Sync unlocks and return cabinet view for user.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function syncAndGetCabinet(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId, array $profile = array()) {
		if (!self::isEnabled()) {
			return array();
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		if ($userId < 1) {
			return array();
		}

		if (empty($profile) && class_exists('ManagerLegacyService')) {
			$profile = ManagerLegacyService::getProfile($websoccer, $db, $i18n, $userId);
		}

		$toUnlock = self::evaluateUnlocks($db, $userId, $profile);
		$now = (int) getNowAsTimestamp();
		foreach ($toUnlock as $key) {
			$exists = $db->querySelect('id', self::T_MILESTONE, 'user_id = %d AND milestone_key = \'%s\'', array($userId, $key), 1);
			$row = $exists ? $exists->fetch_array() : null;
			if ($exists) {
				$exists->free();
			}
			if (!$row) {
				$db->queryInsert(array(
					'user_id' => (string) $userId,
					'milestone_key' => $key,
					'unlocked_at' => (string) $now,
				), self::T_MILESTONE);
			}
		}

		$unlocked = array();
		$res = $db->querySelect('milestone_key, unlocked_at', self::T_MILESTONE, 'user_id = %d', $userId);
		while ($r = $res->fetch_array()) {
			$unlocked[(string) $r['milestone_key']] = (int) ($r['unlocked_at'] ?? 0);
		}
		$res->free();

		$cabinet = array();
		foreach (self::getDefinitions($i18n) as $def) {
			$key = $def['key'];
			$cabinet[] = array(
				'key' => $key,
				'label' => $def['label'],
				'icon' => $def['icon'],
				'unlocked' => isset($unlocked[$key]),
				'unlocked_at' => isset($unlocked[$key]) ? $unlocked[$key] : 0,
			);
		}
		return $cabinet;
	}

	/**
	 * @return array<int,string>
	 */
	private static function evaluateUnlocks(DbConnection $db, $userId, array $profile) {
		$keys = array();
		$matches = (int) ($profile['matches_total'] ?? 0);
		$titles = (int) ($profile['titles_total'] ?? 0);
		$legacy = (int) ($profile['legacy_points'] ?? 0);
		$rank = (string) ($profile['rank_key'] ?? 'amateur');

		if ($matches >= 10) {
			$keys[] = 'career_10_matches';
		}
		if ($matches >= 50) {
			$keys[] = 'career_50_matches';
		}
		if ($matches >= 200) {
			$keys[] = 'career_200_matches';
		}
		if ($titles >= 1) {
			$keys[] = 'first_title';
		}
		if ($titles >= 3) {
			$keys[] = 'three_titles';
		}
		if ($legacy >= 500) {
			$keys[] = 'legacy_500';
		}
		if ($legacy >= 2000) {
			$keys[] = 'legacy_2000';
		}
		if ($legacy >= 10000) {
			$keys[] = 'legacy_10000';
		}
		if (in_array($rank, array('pro', 'elite', 'world_class', 'club_legend', 'hall_of_fame'), true)) {
			$keys[] = 'rank_pro';
		}
		if (in_array($rank, array('club_legend', 'hall_of_fame'), true)) {
			$keys[] = 'rank_legend';
		}

		if (class_exists('ManagerSeasonAwardService')) {
			ManagerSeasonAwardService::ensureSchema($db);
			$cntRes = $db->querySelect('COUNT(*) AS c', 'manager_season_award', 'user_id = %d', $userId);
			$cntRow = $cntRes ? $cntRes->fetch_array() : null;
			if ($cntRes) {
				$cntRes->free();
			}
			$awardCount = (int) ($cntRow['c'] ?? 0);
			if ($awardCount >= 1) {
				$keys[] = 'season_award_1';
			}
			if ($awardCount >= 5) {
				$keys[] = 'season_award_5';
			}
		}

		return $keys;
	}
}
