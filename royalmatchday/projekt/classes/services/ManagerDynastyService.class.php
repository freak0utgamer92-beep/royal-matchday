<?php

/**
 * Manager career dynasties — timeline chapters per club stint (Phase 3e).
 */
class ManagerDynastyService {

	public static function isEnabled() {
		return class_exists('ManagerLegacyService') && ManagerLegacyService::isEnabled()
			&& (int) getConfig('manager_dynasty_enabled', 1) === 1;
	}

	/**
	 * @return array{summary:array,chapters:array,nick:string}
	 */
	public static function getDynastiesForUser(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId) {
		$empty = array(
			'nick' => '',
			'summary' => array(
				'clubs' => 0,
				'titles' => 0,
				'matches' => 0,
				'years' => 0,
				'story_key' => 'empty',
				'story_label' => $i18n->getMessage('manager_dynasty_story_empty'),
			),
			'chapters' => array(),
		);
		if (!self::isEnabled()) {
			return $empty;
		}
		$userId = (int) $userId;
		if ($userId < 1) {
			return $empty;
		}

		if (class_exists('UserCareerDataService')) {
			UserCareerDataService::ensureUserCareer($db, $userId);
		}

		$profile = ManagerLegacyService::getProfile($websoccer, $db, $i18n, $userId);
		$clubs = isset($profile['career_clubs']) ? $profile['career_clubs'] : array();
		if (!is_array($clubs) || count($clubs) === 0) {
			$empty['nick'] = (string) ($profile['nick'] ?? '');
			return $empty;
		}

		usort($clubs, function ($a, $b) {
			return (int) ($a['date_from'] ?? 0) - (int) ($b['date_from'] ?? 0);
		});

		$now = (int) getNowAsTimestamp();
		$chapters = array();
		$idx = 0;
		$totalClubs = 0;
		$firstFrom = null;
		$lastTo = 0;

		foreach ($clubs as $club) {
			if (!empty($club['is_nationalteam'])) {
				continue;
			}
			$teamId = (int) ($club['team_id'] ?? 0);
			$dateFrom = (int) ($club['date_from'] ?? 0);
			if ($teamId < 1 || $dateFrom < 1) {
				continue;
			}
			$dateTo = !empty($club['date_to']) ? (int) $club['date_to'] : null;
			$isCurrent = ($dateTo === null);
			$endTs = $isCurrent ? $now : $dateTo;
			if ($firstFrom === null) {
				$firstFrom = $dateFrom;
			}
			$lastTo = max($lastTo, $endTs);

			$meta = self::getTeamMeta($db, $teamId);
			$matches = (int) ($club['matches'] ?? 0);
			$wins = (int) ($club['wins'] ?? 0);
			$winRate = (int) ($club['win_rate'] ?? 0);
			$titles = (int) ($club['titles'] ?? 0);
			$durationDays = max(1, (int) floor(($endTs - $dateFrom) / 86400));

			$storyKey = self::resolveStoryKey($idx, $isCurrent, $matches, $winRate, $titles, count($clubs));
			$chapters[] = array(
				'index' => $idx,
				'team_id' => $teamId,
				'team_name' => (string) ($club['team_name'] ?? ''),
				'league_name' => (string) ($meta['league_name'] ?? ''),
				'club_strength' => (float) ($meta['strength'] ?? 0),
				'date_from' => $dateFrom,
				'date_to' => $dateTo,
				'is_current' => $isCurrent,
				'duration_days' => $durationDays,
				'duration_label' => self::formatDuration($i18n, $durationDays),
				'matches' => $matches,
				'wins' => $wins,
				'win_rate' => $winRate,
				'titles' => $titles,
				'story_key' => $storyKey,
				'story_label' => $i18n->getMessage('manager_dynasty_story_' . $storyKey),
				'story_text' => $i18n->getMessage('manager_dynasty_text_' . $storyKey),
			);
			$idx++;
			$totalClubs++;
		}

		$years = 0;
		if ($firstFrom !== null && $lastTo > $firstFrom) {
			$years = max(1, (int) round(($lastTo - $firstFrom) / (86400 * 365.25)));
		}

		$careerStoryKey = self::resolveCareerStoryKey($totalClubs, (int) ($profile['titles_total'] ?? 0), $chapters);
		$summary = array(
			'clubs' => $totalClubs,
			'titles' => (int) ($profile['titles_total'] ?? 0),
			'matches' => (int) ($profile['matches_total'] ?? 0),
			'years' => $years,
			'story_key' => $careerStoryKey,
			'story_label' => $i18n->getMessage('manager_dynasty_career_' . $careerStoryKey),
		);

		return array(
			'nick' => (string) ($profile['nick'] ?? ''),
			'summary' => $summary,
			'chapters' => array_reverse($chapters),
		);
	}

	private static function getTeamMeta(DbConnection $db, $teamId) {
		$res = $db->querySelect(
			'V.strength, L.name AS league_name',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			(int) $teamId,
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? $row : array('strength' => 0, 'league_name' => '');
	}

	private static function resolveStoryKey($index, $isCurrent, $matches, $winRate, $titles, $totalEntries) {
		if ($isCurrent) {
			return 'current';
		}
		if ($titles >= 2) {
			return 'dynasty';
		}
		if ($titles >= 1) {
			return 'champion';
		}
		if ($matches >= 20 && $winRate >= 55) {
			return 'golden_era';
		}
		if ($index === 0) {
			return 'debut';
		}
		if ($matches >= 12 && $winRate < 38) {
			return 'rebuild';
		}
		if ($totalEntries >= 4 && $matches < 25) {
			return 'journeyman';
		}
		return 'chapter';
	}

	private static function resolveCareerStoryKey($clubs, $titles, array $chapters) {
		if ($clubs < 1) {
			return 'empty';
		}
		if ($titles >= 5) {
			return 'legend';
		}
		if ($titles >= 2) {
			return 'winner';
		}
		if ($clubs >= 5) {
			return 'wanderer';
		}
		$hasCurrent = false;
		foreach ($chapters as $c) {
			if (!empty($c['is_current'])) {
				$hasCurrent = true;
				break;
			}
		}
		if ($hasCurrent && $clubs <= 2) {
			return 'loyalist';
		}
		return 'journeyman';
	}

	private static function formatDuration(I18n $i18n, $days) {
		if ($days < 45) {
			return $i18n->getMessage('manager_dynasty_duration_days', $days);
		}
		if ($days < 400) {
			$months = max(1, (int) round($days / 30));
			return $i18n->getMessage('manager_dynasty_duration_months', $months);
		}
		$years = max(1, (int) round($days / 365));
		return $i18n->getMessage('manager_dynasty_duration_years', $years);
	}
}
