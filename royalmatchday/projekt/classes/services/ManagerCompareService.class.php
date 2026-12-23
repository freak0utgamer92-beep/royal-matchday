<?php

/**
 * Side-by-side manager comparison (Phase 3d).
 */
class ManagerCompareService {

	public static function isEnabled() {
		return class_exists('ManagerLegacyService') && ManagerLegacyService::isEnabled();
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function buildComparison(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userIdA, $userIdB) {
		if (!self::isEnabled()) {
			return null;
		}
		$userIdA = (int) $userIdA;
		$userIdB = (int) $userIdB;
		if ($userIdA < 1 || $userIdB < 1) {
			return null;
		}
		if ($userIdA === $userIdB) {
			return array('error' => 'same_user');
		}

		$profileA = self::enrichProfile($websoccer, $db, $i18n, $userIdA);
		$profileB = self::enrichProfile($websoccer, $db, $i18n, $userIdB);
		if ((int) ($profileA['user_id'] ?? 0) < 1 || (int) ($profileB['user_id'] ?? 0) < 1) {
			return null;
		}

		$rows = array();
		$scoreA = 0;
		$scoreB = 0;

		foreach (self::metricDefinitions($i18n) as $metric) {
			$valA = self::metricValue($profileA, $metric['key']);
			$valB = self::metricValue($profileB, $metric['key']);
			$winner = self::resolveWinner($valA, $valB, !empty($metric['higher_better']));
			if ($winner === 'a') {
				$scoreA++;
			} elseif ($winner === 'b') {
				$scoreB++;
			}
			$rows[] = array(
				'key' => $metric['key'],
				'label' => $metric['label'],
				'value_a' => self::formatValue($metric['key'], $valA, $profileA, $i18n),
				'value_b' => self::formatValue($metric['key'], $valB, $profileB, $i18n),
				'winner' => $winner,
			);
		}

		return array(
			'user_a' => $profileA,
			'user_b' => $profileB,
			'rows' => $rows,
			'score_a' => $scoreA,
			'score_b' => $scoreB,
		);
	}

	/**
	 * @return array<int,array{id:int,nick:string}>
	 */
	public static function searchManagersByNick(DbConnection $db, $nick, $limit = 15) {
		$nick = trim((string) $nick);
		if (strlen($nick) < 2) {
			return array();
		}
		$limit = max(1, min(30, (int) $limit));
		$rows = array();
		$pattern = '%' . $nick . '%';
		$res = $db->querySelect('id, nick', 'user', 'status = 1 AND nick LIKE \'%s\' ORDER BY nick ASC', $pattern, $limit);
		if ($res) {
			while ($r = $res->fetch_array()) {
				$rows[] = array(
					'id' => (int) ($r['id'] ?? 0),
					'nick' => (string) ($r['nick'] ?? ''),
				);
			}
			$res->free();
		}
		return $rows;
	}

	public static function findUserIdByNick(DbConnection $db, $nick) {
		$nick = trim((string) $nick);
		if ($nick === '') {
			return 0;
		}
		$res = $db->querySelect('id', 'user', 'status = 1 AND nick = \'%s\'', $nick, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['id'] ?? 0) : 0;
	}

	private static function enrichProfile(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId) {
		$profile = ManagerLegacyService::getProfile($websoccer, $db, $i18n, $userId);
		if ((int) ($profile['user_id'] ?? 0) < 1) {
			return $profile;
		}
		$legacyPoints = (int) ($profile['legacy_points'] ?? 0);
		$profile['world_rank'] = $legacyPoints > 0 ? self::findWorldRank($db, $userId, $legacyPoints) : null;

		$profile['trophies_unlocked'] = 0;
		if (class_exists('ManagerAchievementService') && ManagerAchievementService::isEnabled()) {
			$cabinet = ManagerAchievementService::syncAndGetCabinet($websoccer, $db, $i18n, $userId, $profile);
			foreach ($cabinet as $t) {
				if (!empty($t['unlocked'])) {
					$profile['trophies_unlocked']++;
				}
			}
		}

		$profile['season_awards_count'] = 0;
		if (class_exists('ManagerSeasonAwardService')) {
			ManagerSeasonAwardService::ensureSchema($db);
			$res = $db->querySelect('COUNT(*) AS c', 'manager_season_award', 'user_id = %d', (int) $userId);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			$profile['season_awards_count'] = (int) ($row['c'] ?? 0);
		}

		if (class_exists('ManagerActivityService') && ManagerActivityService::isEnabled()) {
			$weekly = ManagerActivityService::getWeeklySummary($db, $userId);
			$profile['activity_week_points'] = (int) ($weekly['points'] ?? 0);
		} else {
			$profile['activity_week_points'] = 0;
		}

		return $profile;
	}

	private static function findWorldRank(DbConnection $db, $userId, $legacyPoints) {
		ManagerLegacyService::ensureSchema($db);
		$res = $db->querySelect(
			'COUNT(*) + 1 AS r',
			'manager_legacy',
			'legacy_points > %d OR (legacy_points = %d AND user_id < %d)',
			array((int) $legacyPoints, (int) $legacyPoints, (int) $userId)
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['r'] ?? 0) : null;
	}

	private static function metricDefinitions(I18n $i18n) {
		return array(
			array('key' => 'legacy_points', 'label' => $i18n->getMessage('managerworld_legacy_points'), 'higher_better' => true),
			array('key' => 'world_rank', 'label' => $i18n->getMessage('managerworld_compare_world_rank'), 'higher_better' => false),
			array('key' => 'rank_key', 'label' => $i18n->getMessage('managerworld_col_rank'), 'higher_better' => true),
			array('key' => 'matches_total', 'label' => $i18n->getMessage('managerworld_career_matches'), 'higher_better' => true),
			array('key' => 'win_rate', 'label' => $i18n->getMessage('managerworld_career_wins'), 'higher_better' => true),
			array('key' => 'goal_diff', 'label' => $i18n->getMessage('managerworld_compare_goal_diff'), 'higher_better' => true),
			array('key' => 'titles_total', 'label' => $i18n->getMessage('managerworld_col_titles'), 'higher_better' => true),
			array('key' => 'clubs_total', 'label' => $i18n->getMessage('managerworld_career_clubs'), 'higher_better' => true),
			array('key' => 'highscore', 'label' => $i18n->getMessage('highscore_score'), 'higher_better' => true),
			array('key' => 'activity_points_total', 'label' => $i18n->getMessage('managerworld_pts_activity'), 'higher_better' => true),
			array('key' => 'activity_week_points', 'label' => $i18n->getMessage('managerworld_compare_week_activity'), 'higher_better' => true),
			array('key' => 'season_awards_count', 'label' => $i18n->getMessage('managerworld_compare_season_awards'), 'higher_better' => true),
			array('key' => 'trophies_unlocked', 'label' => $i18n->getMessage('managerworld_compare_trophies'), 'higher_better' => true),
		);
	}

	private static function metricValue(array $profile, $key) {
		if ($key === 'rank_key') {
			return self::rankTierScore((string) ($profile['rank_key'] ?? 'amateur'));
		}
		if ($key === 'world_rank') {
			$r = $profile['world_rank'] ?? null;
			return $r === null ? PHP_INT_MAX : (int) $r;
		}
		return (int) ($profile[$key] ?? 0);
	}

	private static function rankTierScore($rankKey) {
		$order = array(
			'amateur' => 1,
			'youth_coach' => 2,
			'pro' => 3,
			'elite' => 4,
			'world_class' => 5,
			'club_legend' => 6,
			'hall_of_fame' => 7,
		);
		return isset($order[$rankKey]) ? $order[$rankKey] : 0;
	}

	private static function resolveWinner($valA, $valB, $higherBetter) {
		if ($valA === $valB) {
			return 'tie';
		}
		if ($higherBetter) {
			return ($valA > $valB) ? 'a' : 'b';
		}
		return ($valA < $valB) ? 'a' : 'b';
	}

	private static function formatValue($key, $value, array $profile, I18n $i18n) {
		if ($key === 'world_rank') {
			return ($profile['world_rank'] ?? null) ? ('#' . (int) $profile['world_rank']) : '—';
		}
		if ($key === 'rank_key') {
			return (string) ($profile['rank_label'] ?? '');
		}
		if ($key === 'win_rate') {
			return (int) ($profile['wins_total'] ?? 0) . ' (' . (int) ($profile['win_rate'] ?? 0) . '%)';
		}
		if ($key === 'goal_diff') {
			$gd = (int) ($profile['goal_diff'] ?? 0);
			return ($gd >= 0 ? '+' : '') . $gd;
		}
		return number_format((int) $value, 0, ',', '.');
	}
}
