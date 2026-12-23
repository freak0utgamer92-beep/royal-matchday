<?php

/**
 * Builds the cross-league all-time table from the existing season statistics.
 * Only league statistics are used; cup and international matches are deliberately
 * kept out of this ranking.
 */
class AlltimeTableDataService {
	const MINIMUM_AVERAGE_MATCHES = 50;
	const PER_PAGE = 25;

	public static function getFilters(WebSoccer $websoccer) {
		$period = strtolower(trim((string) $websoccer->getRequestParameter('period')));
		if (!in_array($period, array('all', 'current', 'last5', 'season'), true)) {
			$period = 'all';
		}

		$status = strtolower(trim((string) $websoccer->getRequestParameter('status')));
		if (!in_array($status, array('all', 'active', 'former'), true)) {
			$status = 'all';
		}

		$type = strtolower(trim((string) $websoccer->getRequestParameter('type')));
		if (!in_array($type, array('classic', 'average', 'wins', 'goals', 'home', 'away'), true)) {
			$type = 'classic';
		}

		return array(
			'country' => self::limitText($websoccer->getRequestParameter('country'), 80),
			'period' => $period,
			'season' => self::limitText($websoccer->getRequestParameter('season'), 64),
			'status' => $status,
			'q' => self::limitText($websoccer->getRequestParameter('q'), 80),
			'type' => $type,
			'page' => max(1, (int) $websoccer->getRequestParameter('at_page'))
		);
	}

	public static function getFilterOptions(DbConnection $db) {
		self::prepareLeagueSchema($db);
		$countries = array();
		$sql = "SELECT COALESCE(NULLIF(LC.land,''),LH.land) AS country,
			COALESCE(NULLIF(LC.country_code,''),LH.country_code,'') AS country_code
			FROM team_league_statistics S
			INNER JOIN verein C ON C.id=S.team_id
			INNER JOIN saison SE ON SE.id=S.season_id
			INNER JOIN liga LH ON LH.id=SE.liga_id
			LEFT JOIN liga LC ON LC.id=C.liga_id
			WHERE (C.nationalteam IS NULL OR C.nationalteam='0')
			AND (C.is_reserve IS NULL OR C.is_reserve=0)
			AND (LH.is_reserve IS NULL OR LH.is_reserve=0)
			AND " . LeagueVisibilityService::publicLeagueWhere('LH') . "
			GROUP BY country,country_code HAVING country<>'' ORDER BY country ASC";
		$result = @$db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$countries[] = array('name' => (string) $row['country'], 'code' => (string) $row['country_code']);
			}
			$result->free();
		}

		$seasons = array();
		$sql = "SELECT SE.name,MAX(SE.id) AS newest_id,
			MIN(CASE WHEN SE.beendet='1' THEN 1 ELSE 0 END) AS completed
			FROM saison SE
			INNER JOIN liga L ON L.id=SE.liga_id
			WHERE SE.name<>'' AND (L.is_reserve IS NULL OR L.is_reserve=0)
			AND " . LeagueVisibilityService::publicLeagueWhere('L') . "
			AND EXISTS (SELECT 1 FROM team_league_statistics TS WHERE TS.season_id=SE.id)
			GROUP BY SE.name ORDER BY newest_id DESC";
		$result = @$db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$seasons[] = array('name' => (string) $row['name'], 'completed' => (int) $row['completed']);
			}
			$result->free();
		}

		return array('countries' => $countries, 'seasons' => $seasons);
	}

	public static function getPageData(WebSoccer $websoccer, DbConnection $db) {
		$filters = self::getFilters($websoccer);
		$options = self::getFilterOptions($db);
		return array(
			'alltimeFilters' => $filters,
			'alltimeCountries' => $options['countries'],
			'alltimeSeasons' => $options['seasons'],
			'alltimeMinimumMatches' => self::MINIMUM_AVERAGE_MATCHES
		);
	}

	public static function getTableData(WebSoccer $websoccer, DbConnection $db) {
		self::prepareLeagueSchema($db);
		$filters = self::getFilters($websoccer);
		$options = self::getFilterOptions($db);
		$totalRows = self::queryRows($db, $filters, 'total');
		$records = self::buildRecords($totalRows);

		if ($filters['type'] === 'home') {
			$rows = self::queryRows($db, $filters, 'home');
		} elseif ($filters['type'] === 'away') {
			$rows = self::queryRows($db, $filters, 'guest');
		} else {
			$rows = $totalRows;
		}
		$rows = self::sortRows($rows, $filters['type']);

		if ($filters['type'] === 'average') {
			$rows = array_values(array_filter($rows, function ($row) {
				return (int) $row['matches'] >= self::MINIMUM_AVERAGE_MATCHES;
			}));
		}

		foreach ($rows as $index => &$row) {
			$row['display_rank'] = $index + 1;
		}
		unset($row);

		$total = count($rows);
		$pageCount = max(1, (int) ceil($total / self::PER_PAGE));
		$page = min($filters['page'], $pageCount);
		$offset = ($page - 1) * self::PER_PAGE;
		$visibleRows = array_slice($rows, $offset, self::PER_PAGE);

		$queryBase = self::buildQuery($filters, array('type', 'at_page'));
		$typeLinks = array();
		foreach (array('classic', 'average', 'wins', 'goals', 'home', 'away') as $type) {
			$typeLinks[$type] = self::appendQuery($queryBase, 'type=' . rawurlencode($type));
		}

		return array(
			'alltimeRows' => $visibleRows,
			'alltimeRecords' => $records,
			'alltimeFilters' => $filters,
			'alltimeCountries' => $options['countries'],
			'alltimeSeasons' => $options['seasons'],
			'alltimeTypeLinks' => $typeLinks,
			'alltimePagination' => array(
				'page' => $page,
				'pages' => $pageCount,
				'total' => $total,
				'from' => $total ? $offset + 1 : 0,
				'to' => min($offset + self::PER_PAGE, $total),
				'items' => self::paginationItems($page, $pageCount),
				'query' => self::buildQuery($filters, array('at_page'))
			),
			'alltimeMinimumMatches' => self::MINIMUM_AVERAGE_MATCHES
		);
	}

	private static function queryRows(DbConnection $db, array $filters, $prefix) {
		$prefix = in_array($prefix, array('total', 'home', 'guest'), true) ? $prefix : 'total';
		$where = array(
			"(C.nationalteam IS NULL OR C.nationalteam='0')",
			"(C.is_reserve IS NULL OR C.is_reserve=0)",
			"(LH.is_reserve IS NULL OR LH.is_reserve=0)",
			LeagueVisibilityService::publicLeagueWhere('LH')
		);

		if ($filters['country'] !== '') {
			$where[] = "COALESCE(NULLIF(LC.land,''),LH.land)='" . self::escape($db, $filters['country']) . "'";
		}
		if ($filters['status'] === 'active') {
			$where[] = "C.status='1'";
		} elseif ($filters['status'] === 'former') {
			$where[] = "(C.status IS NULL OR C.status<>'1')";
		}
		if ($filters['q'] !== '') {
			$where[] = "C.name LIKE '%" . self::escapeLike($db, $filters['q']) . "%'";
		}
		if ($filters['period'] === 'current') {
			$where[] = "SE.beendet='0'";
		} elseif ($filters['period'] === 'season' && $filters['season'] !== '') {
			$where[] = "SE.name='" . self::escape($db, $filters['season']) . "'";
		} elseif ($filters['period'] === 'last5') {
			$seasonNames = self::latestSeasonNames($db, 5);
			if ($seasonNames) {
				$quoted = array();
				foreach ($seasonNames as $seasonName) {
					$quoted[] = "'" . self::escape($db, $seasonName) . "'";
				}
				$where[] = 'SE.name IN (' . implode(',', $quoted) . ')';
			}
		}

		$sql = "SELECT C.id,C.name,C.bild AS picture,C.status,
			COALESCE(NULLIF(LC.name,''),'') AS current_league,
			COALESCE(NULLIF(LC.land,''),MIN(LH.land),'') AS country,
			COALESCE(NULLIF(LC.country_code,''),MIN(LH.country_code),'') AS country_code,
			SUM(S.{$prefix}_points) AS score,
			SUM(S.{$prefix}_goals) AS goals,
			SUM(S.{$prefix}_goalsreceived) AS goals_received,
			SUM(S.{$prefix}_goalsdiff) AS goals_diff,
			SUM(S.{$prefix}_wins) AS wins,
			SUM(S.{$prefix}_draws) AS draws,
			SUM(S.{$prefix}_losses) AS defeats,
			SUM(S.{$prefix}_wins+S.{$prefix}_draws+S.{$prefix}_losses) AS matches
			FROM team_league_statistics S
			INNER JOIN verein C ON C.id=S.team_id
			INNER JOIN saison SE ON SE.id=S.season_id
			INNER JOIN liga LH ON LH.id=SE.liga_id
			LEFT JOIN liga LC ON LC.id=C.liga_id
			WHERE " . implode(' AND ', $where) . "
			GROUP BY C.id,C.name,C.bild,C.status,LC.name,LC.land,LC.country_code
			HAVING matches>0";

		$rows = array();
		$result = @$db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				foreach (array('id', 'status', 'score', 'goals', 'goals_received', 'goals_diff', 'wins', 'draws', 'defeats', 'matches') as $key) {
					$row[$key] = (int) $row[$key];
				}
				$row['points_average'] = $row['matches'] > 0 ? $row['score'] / $row['matches'] : 0;
				$rows[] = $row;
			}
			$result->free();
		}
		return $rows;
	}

	private static function sortRows(array $rows, $type) {
		usort($rows, function ($a, $b) use ($type) {
			if ($type === 'average') {
				$keys = array('points_average', 'score', 'wins', 'goals_diff', 'goals');
			} elseif ($type === 'wins') {
				$keys = array('wins', 'score', 'goals_diff', 'goals');
			} elseif ($type === 'goals') {
				$keys = array('goals', 'score', 'goals_diff', 'wins');
			} else {
				$keys = array('score', 'goals_diff', 'wins', 'goals');
			}
			foreach ($keys as $key) {
				$av = (float) ($a[$key] ?? 0);
				$bv = (float) ($b[$key] ?? 0);
				if ($av !== $bv) return $av < $bv ? 1 : -1;
			}
			return strcasecmp((string) $a['name'], (string) $b['name']);
		});
		return $rows;
	}

	private static function buildRecords(array $rows) {
		$classic = self::sortRows($rows, 'classic');
		$mostGoals = null;
		$bestAverage = null;
		$mostMatches = null;
		foreach ($rows as $row) {
			if ($mostGoals === null || $row['goals'] > $mostGoals['goals']) $mostGoals = $row;
			if ($row['matches'] >= self::MINIMUM_AVERAGE_MATCHES && ($bestAverage === null || $row['points_average'] > $bestAverage['points_average'])) $bestAverage = $row;
			if ($mostMatches === null || $row['matches'] > $mostMatches['matches']) $mostMatches = $row;
		}
		return array(
			'leader' => $classic ? $classic[0] : null,
			'most_goals' => $mostGoals,
			'best_average' => $bestAverage,
			'most_matches' => $mostMatches
		);
	}

	private static function latestSeasonNames(DbConnection $db, $limit) {
		$names = array();
		$sql = "SELECT SE.name,MAX(SE.id) newest_id FROM saison SE INNER JOIN liga L ON L.id=SE.liga_id
			WHERE SE.name<>'' AND (L.is_reserve IS NULL OR L.is_reserve=0) AND " . LeagueVisibilityService::publicLeagueWhere('L') . "
			GROUP BY SE.name ORDER BY newest_id DESC LIMIT " . max(1, (int) $limit);
		$result = @$db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) $names[] = (string) $row['name'];
			$result->free();
		}
		return $names;
	}

	private static function prepareLeagueSchema(DbConnection $db) {
		if (class_exists('LeagueVisibilityService')) LeagueVisibilityService::ensureSchema($db);
	}

	private static function buildQuery(array $filters, array $exclude) {
		$params = array(
			'country' => $filters['country'], 'period' => $filters['period'], 'season' => $filters['season'],
			'status' => $filters['status'], 'q' => $filters['q'], 'type' => $filters['type'], 'at_page' => $filters['page']
		);
		foreach ($exclude as $key) unset($params[$key]);
		foreach ($params as $key => $value) if ($value === '' || ($key === 'at_page' && (int) $value === 1)) unset($params[$key]);
		return http_build_query($params, '', '&');
	}

	private static function appendQuery($query, $part) {
		return strlen($query) ? $query . '&' . $part : $part;
	}

	private static function paginationItems($page, $pages) {
		$numbers = array(1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2);
		$numbers = array_values(array_unique(array_filter($numbers, function ($number) use ($pages) { return $number >= 1 && $number <= $pages; })));
		sort($numbers);
		$items = array();
		$previous = 0;
		foreach ($numbers as $number) {
			if ($previous && $number > $previous + 1) $items[] = array('gap' => true);
			$items[] = array('page' => $number, 'active' => $number === $page);
			$previous = $number;
		}
		return $items;
	}

	private static function limitText($value, $length) {
		$value = trim((string) $value);
		return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
	}

	private static function escape(DbConnection $db, $value) {
		return $db->connection->real_escape_string((string) $value);
	}

	private static function escapeLike(DbConnection $db, $value) {
		return str_replace(array('%', '_'), array('\\%', '\\_'), self::escape($db, $value));
	}
}

?>
