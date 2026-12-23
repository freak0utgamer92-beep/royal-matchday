<?php
/**
 * Heutige Spiele für die Startseite (flache Liste + Gruppen).
 */
class HomeTodayMatchesService {

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $maxTotal
	 * @return array<int,array<string,mixed>>
	 */
	public static function getFlatTodayMatches(WebSoccer $websoccer, DbConnection $db, $maxTotal = 40) {
		$groups = self::getTodayMatchGroups($websoccer, $db);
		$flat = array();
		foreach ($groups as $group) {
			$key = isset($group['key']) ? (string) $group['key'] : '';
			foreach ($group['matches'] ?? array() as $m) {
				$m['filter_competition'] = $key;
				$flat[] = $m;
			}
		}
		usort($flat, function ($a, $b) {
			$ta = (int) ($a['sort_ts'] ?? 0);
			$tb = (int) ($b['sort_ts'] ?? 0);
			if ($ta === $tb) {
				return ((int) ($a['match_id'] ?? 0)) <=> ((int) ($b['match_id'] ?? 0));
			}
			return $ta <=> $tb;
		});
		$maxTotal = max(1, min(80, (int) $maxTotal));
		return array_slice($flat, 0, $maxTotal);
	}

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @return array<int,array<string,mixed>>
	 */
	public static function getTodayMatchGroups(WebSoccer $websoccer, DbConnection $db) {
		if (class_exists('ReserveTeamsDataService')) {
			ReserveTeamsDataService::ensureSchema($db);
		}
		if (class_exists('YouthLeagueDataService')) {
			YouthLeagueDataService::ensureSchema($db);
		}
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($db);
		}

		$now = $websoccer->getNowAsTimestamp();
		$dayEnd = strtotime(date('Y-m-d 23:59:59', $now));
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');

		$sql = 'SELECT M.id, M.datum, M.spieltyp, IFNULL(M.pokalname, \'\') AS pokalname, IFNULL(M.pokalrunde, \'\') AS pokalrunde,'
			. ' H.id AS home_id, H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture, IFNULL(H.nationalteam, 0) AS home_national,'
			. ' G.id AS guest_id, G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture, IFNULL(G.nationalteam, 0) AS guest_national,'
			. ' IFNULL(L.name, \'\') AS league_name, IFNULL(L.logo, \'\') AS league_logo,'
			. ' IFNULL(C.logo, \'\') AS cup_logo,'
			. ' IFNULL(H.is_reserve, 0) AS home_is_reserve, IFNULL(G.is_reserve, 0) AS guest_is_reserve'
			. ' FROM spiel AS M'
			. ' INNER JOIN verein AS H ON H.id = M.home_verein'
			. ' INNER JOIN verein AS G ON G.id = M.gast_verein'
			. ' LEFT JOIN liga AS L ON L.id = IFNULL(NULLIF(M.liga_id, 0), H.liga_id)'
			. ' LEFT JOIN cup AS C ON C.name = M.pokalname'
			. ' WHERE M.datum >= ' . (int) $now . ' AND M.datum <= ' . (int) $dayEnd;
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::isAdminUser($websoccer)) {
			$sql .= " AND (M.spieltyp != 'Ligaspiel' OR " . LeagueVisibilityService::publicLeagueWhere('L') . ')';
		}
		$sql .= ' ORDER BY M.datum ASC, M.id ASC';
		$res = $db->executeQuery($sql);

		$groups = array(
			'league' => array('key' => 'league', 'title_key' => 'home_today_matches_league', 'view_all_type' => 'league', 'matches' => array()),
			'cup' => array('key' => 'cup', 'title_key' => 'home_today_matches_cup', 'view_all_type' => 'cup', 'matches' => array()),
			'cl' => array('key' => 'cl', 'title_key' => 'home_today_matches_cl', 'view_all_type' => 'cl', 'matches' => array()),
			'el' => array('key' => 'el', 'title_key' => 'home_today_matches_el', 'view_all_type' => 'el', 'matches' => array()),
			'friendly' => array('key' => 'friendly', 'title_key' => 'home_today_matches_friendly', 'view_all_type' => 'friendly', 'matches' => array()),
			'national' => array('key' => 'national', 'title_key' => 'home_today_matches_national', 'view_all_type' => 'national', 'matches' => array()),
		);

		while ($row = $res->fetch_array()) {
			$type = (string) ($row['spieltyp'] ?? '');
			$pokal = (string) ($row['pokalname'] ?? '');
			$homeNational = (int) ($row['home_national'] ?? 0) === 1;
			$guestNational = (int) ($row['guest_national'] ?? 0) === 1;
			$bucket = '';

			if ($homeNational || $guestNational) {
				$bucket = 'national';
			} elseif ($type === 'Freundschaft') {
				$bucket = 'friendly';
			} elseif ($type === 'Ligaspiel') {
				$bucket = 'league';
			} elseif ($type === 'Pokalspiel') {
				$isCl = (strlen($clName) && stripos($pokal, $clName) !== false) || stripos($pokal, 'champions') !== false;
				$isEl = (strlen($elName) && stripos($pokal, $elName) !== false) || stripos($pokal, 'europa') !== false;
				if ($isCl) {
					$bucket = 'cl';
				} elseif ($isEl) {
					$bucket = 'el';
				} else {
					$bucket = 'cup';
				}
			}
			if ($bucket === '' || !isset($groups[$bucket])) {
				continue;
			}
			$maxInBucket = ($bucket === 'friendly') ? 32 : 12;
			if (count($groups[$bucket]['matches']) >= $maxInBucket) {
				continue;
			}
			$homeR = (int) ($row['home_is_reserve'] ?? 0) === 1;
			$guestR = (int) ($row['guest_is_reserve'] ?? 0) === 1;
			$squadTierKey = '';
			if ($homeR && $guestR) {
				$squadTierKey = 'home_club_matches_reserve';
			} elseif (!$homeR && !$guestR) {
				$squadTierKey = 'home_club_matches_pro';
			} else {
				$squadTierKey = 'home_today_match_squad_mixed';
			}
			$compMeta = self::_resolveSeniorCompetitionMeta($row, $bucket, $type);
			$groups[$bucket]['matches'][] = array(
				'match_id' => (int) ($row['id'] ?? 0),
				'sort_ts' => (int) ($row['datum'] ?? 0),
				'time_label' => date('H:i', (int) ($row['datum'] ?? 0)),
				'competition_label' => $compMeta['competition_label'],
				'competition_logo' => $compMeta['competition_logo'],
				'competition_logo_type' => $compMeta['competition_logo_type'],
				'home_name' => (string) ($row['home_name'] ?? ''),
				'home_picture' => (string) ($row['home_picture'] ?? ''),
				'guest_name' => (string) ($row['guest_name'] ?? ''),
				'guest_picture' => (string) ($row['guest_picture'] ?? ''),
				'is_youth' => false,
				'squad_tier_key' => $squadTierKey,
			);
		}
		$res->free();

		if (getConfig('youth_enabled')) {
			$youthSql = 'SELECT M.id, M.matchdate, IFNULL(M.youth_league_match, 0) AS youth_league_match,'
				. ' IFNULL(M.youth_league_id, 0) AS youth_league_id, IFNULL(YL.name, \'\') AS youth_league_name,'
				. ' H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture,'
				. ' G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture'
				. ' FROM youthmatch AS M'
				. ' INNER JOIN verein AS H ON H.id = M.home_team_id'
				. ' INNER JOIN verein AS G ON G.id = M.guest_team_id'
				. ' LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id'
				. ' WHERE M.simulated != \'1\' AND M.matchdate >= ' . (int) $now . ' AND M.matchdate <= ' . (int) $dayEnd
				. ' ORDER BY M.matchdate ASC, M.id ASC';
			$yRes = $db->executeQuery($youthSql);
			while ($yRow = $yRes->fetch_array()) {
				$homeN = (string) ($yRow['home_name'] ?? '');
				$guestN = (string) ($yRow['guest_name'] ?? '');
				if (class_exists('YouthPlayersDataService')) {
					$homeN = YouthPlayersDataService::appendYouthTeamLabel($homeN);
					$guestN = YouthPlayersDataService::appendYouthTeamLabel($guestN);
				}
				$ts = (int) ($yRow['matchdate'] ?? 0);
				$youthBucket = ((int) ($yRow['youth_league_match'] ?? 0) === 1) ? 'league' : 'friendly';
				$youthCompLabel = self::_resolveYouthCompetitionLabel($yRow, $youthBucket);
				$groups[$youthBucket]['matches'][] = array(
					'match_id' => (int) ($yRow['id'] ?? 0),
					'sort_ts' => $ts,
					'time_label' => date('H:i', $ts),
					'competition_label' => $youthCompLabel,
					'competition_logo' => '',
					'competition_logo_type' => '',
					'home_name' => $homeN,
					'home_picture' => (string) ($yRow['home_picture'] ?? ''),
					'guest_name' => $guestN,
					'guest_picture' => (string) ($yRow['guest_picture'] ?? ''),
					'is_youth' => true,
					'squad_tier_key' => 'home_club_matches_youth',
				);
			}
			$yRes->free();
		}

		foreach ($groups as $groupKey => &$groupData) {
			if (!isset($groupData['matches']) || !count($groupData['matches'])) {
				continue;
			}
			usort($groupData['matches'], function ($a, $b) {
				$ta = isset($a['sort_ts']) ? (int) $a['sort_ts'] : 0;
				$tb = isset($b['sort_ts']) ? (int) $b['sort_ts'] : 0;
				if ($ta === $tb) {
					return ((int) ($a['match_id'] ?? 0)) <=> ((int) ($b['match_id'] ?? 0));
				}
				return $ta <=> $tb;
			});
		}
		unset($groupData);

		return array_values($groups);
	}

	/**
	 * @param I18n $i18n
	 * @param array<int,array<string,mixed>> $flatMatches
	 * @return array<int,array{id:string,label:string}>
	 */
	public static function buildCompetitionFilterOptions(I18n $i18n, array $flatMatches) {
		$seen = array();
		$options = array();
		foreach ($flatMatches as $m) {
			$key = (string) ($m['filter_competition'] ?? '');
			if ($key === '' || isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$titleKey = 'home_today_matches_' . $key;
			$label = $i18n->getMessage($titleKey);
			if ($label === $titleKey) {
				$label = ucfirst($key);
			}
			$options[] = array('id' => $key, 'label' => $label);
		}
		usort($options, function ($a, $b) {
			return strcmp((string) $a['label'], (string) $b['label']);
		});
		return $options;
	}

	/**
	 * Gruppiert die flache Liste nach Wettbewerb (ein Liganame-Block pro Liga/Pokal).
	 *
	 * @param array<int,array<string,mixed>> $flatMatches
	 * @return array<int,array{competition_label:string,competition_logo:string,competition_logo_type:string,filter_competition:string,sort_ts:int,games:array<int,array<string,mixed>>}>
	 */
	public static function groupMatchesByCompetition(array $flatMatches) {
		if (!count($flatMatches)) {
			return array();
		}

		$buckets = array();
		foreach ($flatMatches as $m) {
			$key = self::_competitionGroupKey($m);
			if (!isset($buckets[$key])) {
				$buckets[$key] = array(
					'competition_label' => (string) ($m['competition_label'] ?? ''),
					'competition_logo' => (string) ($m['competition_logo'] ?? ''),
					'competition_logo_type' => (string) ($m['competition_logo_type'] ?? ''),
					'filter_competition' => (string) ($m['filter_competition'] ?? ''),
					'sort_ts' => (int) ($m['sort_ts'] ?? 0),
					'games' => array(),
				);
			}
			$kick = (int) ($m['sort_ts'] ?? 0);
			if ($kick > 0 && ($buckets[$key]['sort_ts'] < 1 || $kick < $buckets[$key]['sort_ts'])) {
				$buckets[$key]['sort_ts'] = $kick;
			}
			$buckets[$key]['games'][] = $m;
		}

		$sections = array_values($buckets);
		usort($sections, function ($a, $b) {
			$ta = (int) ($a['sort_ts'] ?? 0);
			$tb = (int) ($b['sort_ts'] ?? 0);
			if ($ta === $tb) {
				return strcmp((string) ($a['competition_label'] ?? ''), (string) ($b['competition_label'] ?? ''));
			}
			return $ta <=> $tb;
		});

		foreach ($sections as &$section) {
			usort($section['games'], function ($a, $b) {
				$ta = (int) ($a['sort_ts'] ?? 0);
				$tb = (int) ($b['sort_ts'] ?? 0);
				if ($ta === $tb) {
					return ((int) ($a['match_id'] ?? 0)) <=> ((int) ($b['match_id'] ?? 0));
				}
				return $ta <=> $tb;
			});
		}
		unset($section);

		return $sections;
	}

	/**
	 * @param array<string,mixed> $match
	 */
	private static function _competitionGroupKey(array $match) {
		return md5(
			(string) ($match['competition_label'] ?? '') . "\0"
			. (string) ($match['competition_logo'] ?? '') . "\0"
			. (string) ($match['competition_logo_type'] ?? '') . "\0"
			. (!empty($match['is_youth']) ? '1' : '0')
		);
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{competition_label:string,competition_logo:string,competition_logo_type:string}
	 */
	private static function _resolveSeniorCompetitionMeta(array $row, $bucket, $type) {
		$pokal = trim((string) ($row['pokalname'] ?? ''));
		$competitionLabel = $pokal;
		$competitionLogo = '';
		$competitionLogoType = '';

		if ($bucket === 'national') {
			$competitionLabel = strlen($pokal) ? $pokal : (string) getMessage('home_live_matches_national_default_comp');
		} elseif ($bucket === 'friendly') {
			$competitionLabel = strlen($pokal) ? $pokal : (string) getMessage('home_live_matches_friendly_default_comp');
		} elseif ($bucket === 'league') {
			$competitionLabel = trim((string) ($row['league_name'] ?? ''));
			$competitionLogo = (string) ($row['league_logo'] ?? '');
			$competitionLogoType = 'league';
		} elseif ($bucket === 'cup' || $bucket === 'cl' || $bucket === 'el') {
			$competitionLogo = (string) ($row['cup_logo'] ?? '');
			$competitionLogoType = 'cup';
			if ($type === 'Pokalspiel') {
				$pr = trim((string) ($row['pokalrunde'] ?? ''));
				if (strlen($pr)) {
					$competitionLabel .= ' · ' . $pr;
				}
			}
		}

		if ($competitionLabel === '') {
			$competitionLabel = (string) getMessage('home_live_matches_comp_unknown');
		}

		return array(
			'competition_label' => $competitionLabel,
			'competition_logo' => $competitionLogo,
			'competition_logo_type' => $competitionLogoType,
		);
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private static function _resolveYouthCompetitionLabel(array $row, $bucket) {
		$ylName = trim((string) ($row['youth_league_name'] ?? ''));
		if ($ylName !== '') {
			return $ylName;
		}
		if ($bucket === 'league') {
			return (string) getMessage('home_club_matches_youth');
		}
		return (string) getMessage('home_live_matches_friendly_default_comp') . ' · ' . (string) getMessage('home_club_matches_youth');
	}
}
