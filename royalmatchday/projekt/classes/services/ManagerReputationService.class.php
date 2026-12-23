<?php

/**
 * Builds one read-only manager reputation from existing career, activity,
 * loyalty and mission data. No competing score is persisted.
 */
class ManagerReputationService {

	public static function build(DbConnection $db, $userId, array $legacy, array $loyalty = array()) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return array('primary_key' => '', 'dimensions' => array());
		}

		$events = self::getActivityCounts($db, $userId);
		$missions = self::getCompletedMissionCounts($db, $userId);
		$matches = (int) ($legacy['matches_total'] ?? 0);
		$winRate = (int) ($legacy['win_rate'] ?? 0);
		$titles = (int) ($legacy['titles_total'] ?? 0);
		$clubs = max(1, (int) ($legacy['clubs_total'] ?? 1));
		$seasons = (int) ($loyalty['seasons'] ?? 0);

		$dimensions = array(
			'tactician' => self::dimension(
				'tactician',
				(int) round(
					($winRate * 0.65)
					+ min(22, (int) ($events['formation'] ?? 0) * 2)
					+ min(13, (int) ($events['live_change'] ?? 0) * 3)
				),
				$winRate . '% ' . getMessage('manager_reputation_fact_win_rate')
			),
			'talent_developer' => self::dimension(
				'talent_developer',
				min(100,
					min(45, (int) ($events['training'] ?? 0) * 3)
					+ min(45, (int) ($missions['development'] ?? 0) * 15)
					+ min(10, (int) floor($matches / 25))
				),
				(int) ($missions['development'] ?? 0) . ' ' . getMessage('manager_reputation_fact_development')
			),
			'club_builder' => self::dimension(
				'club_builder',
				min(100,
					min(60, $seasons * 12)
					+ min(25, (int) floor($matches / 20))
					+ min(15, max(0, 6 - $clubs) * 3)
				),
				$seasons . ' ' . getMessage('manager_reputation_fact_loyalty')
			),
			'title_winner' => self::dimension(
				'title_winner',
				min(100,
					min(80, $titles * 16)
					+ min(20, (int) ($missions['performance'] ?? 0) * 5)
				),
				$titles . ' ' . getMessage('manager_reputation_fact_titles')
			),
			'transfer_expert' => self::dimension(
				'transfer_expert',
				min(100,
					min(45, (int) ($events['transfer_offer'] ?? 0) * 2)
					+ min(45, (int) ($events['transfer_accept'] ?? 0) * 5)
					+ min(10, (int) ($missions['event'] ?? 0) * 2)
				),
				(int) ($events['transfer_accept'] ?? 0) . ' ' . getMessage('manager_reputation_fact_transfers')
			),
		);

		$primaryKey = '';
		$primaryScore = -1;
		foreach ($dimensions as $key => $dimension) {
			if ((int) $dimension['score'] > $primaryScore) {
				$primaryKey = $key;
				$primaryScore = (int) $dimension['score'];
			}
		}

		return array(
			'primary_key' => $primaryKey,
			'primary_label' => $primaryKey !== '' ? getMessage('manager_reputation_' . $primaryKey) : '',
			'dimensions' => array_values($dimensions),
		);
	}

	private static function dimension($key, $score, $fact) {
		$score = max(0, min(100, (int) $score));
		$level = $score >= 85 ? 'elite' : ($score >= 65 ? 'strong' : ($score >= 40 ? 'solid' : 'developing'));
		return array(
			'key' => $key,
			'label' => getMessage('manager_reputation_' . $key),
			'score' => $score,
			'level_key' => $level,
			'level_label' => getMessage('manager_reputation_level_' . $level),
			'fact' => $fact,
		);
	}

	private static function getActivityCounts(DbConnection $db, $userId) {
		$counts = array();
		if (!class_exists('ManagerActivityService')) {
			return $counts;
		}
		ManagerActivityService::ensureSchema($db);
		$result = $db->querySelect(
			'event_type, COUNT(*) AS c',
			ManagerActivityService::T_EVENT,
			'user_id = %d GROUP BY event_type',
			(int) $userId
		);
		while ($row = $result->fetch_array()) {
			$counts[(string) $row['event_type']] = (int) $row['c'];
		}
		$result->free();
		return $counts;
	}

	private static function getCompletedMissionCounts(DbConnection $db, $userId) {
		$counts = array();
		if (!class_exists('ManagerMissionService')) {
			return $counts;
		}
		ManagerMissionService::ensureSchema($db);
		$sql = 'SELECT D.goal_type, COUNT(*) AS c'
			. ' FROM `' . ManagerMissionService::T_PROGRESS . '` AS P'
			. ' INNER JOIN `' . ManagerMissionService::T_DEF . '` AS D ON D.id = P.mission_id'
			. ' WHERE P.user_id = ' . (int) $userId . ' AND P.completed_at IS NOT NULL'
			. ' GROUP BY D.goal_type';
		$result = @$db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$counts[(string) $row['goal_type']] = (int) $row['c'];
			}
			$result->free();
		}
		return $counts;
	}
}

