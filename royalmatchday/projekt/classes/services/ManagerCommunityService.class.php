<?php

/**
 * Aggregates existing community destinations without duplicating their logic.
 */
class ManagerCommunityService {

	public static function buildOverview(WebSoccer $websoccer, DbConnection $db, I18n $i18n) {
		return array(
			'top_managers' => class_exists('ManagerLegacyService')
				? ManagerLegacyService::getWorldRanking($websoccer, $db, $i18n, 0, 6)
				: array(),
			'recent_activity' => self::getRecentPublicActivity($db, 12),
			'free_clubs' => self::countFreeTeams($db, false),
			'free_nationalteams' => self::countFreeTeams($db, true),
		);
	}

	private static function getRecentPublicActivity(DbConnection $db, $limit) {
		if (!class_exists('ManagerActivityService')) {
			return array();
		}
		ManagerActivityService::ensureSchema($db);
		$limit = max(1, min(30, (int) $limit));
		$sql = 'SELECT E.user_id,E.event_type,E.points_awarded,E.created_at,U.nick'
			. ' FROM `' . ManagerActivityService::T_EVENT . '` AS E'
			. ' INNER JOIN `user` AS U ON U.id = E.user_id AND U.status = 1'
			. " WHERE E.event_type <> 'login'"
			. ' ORDER BY E.id DESC LIMIT ' . $limit;
		$result = @$db->connection->query($sql);
		$rows = array();
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$rows[] = $row;
			}
			$result->free();
		}
		return $rows;
	}

	private static function countFreeTeams(DbConnection $db, $nationalteam) {
		$where = "status = '1' AND nationalteam = '" . ($nationalteam ? '1' : '0')
			. "' AND (user_id = 0 OR user_id IS NULL)";
		$result = $db->querySelect('COUNT(*) AS c', 'verein', $where);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return $row ? (int) ($row['c'] ?? 0) : 0;
	}
}

