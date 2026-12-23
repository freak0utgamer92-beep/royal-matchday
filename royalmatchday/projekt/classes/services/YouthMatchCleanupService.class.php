<?php

/**
 * Findet und entfernt offene Jugendspiele, die nicht zum regulären Ligaspielplan
 * gehören, den Nutzer in der Jugend-Spieleliste sehen (aktuelle Liga/Saison).
 */
class YouthMatchCleanupService {

	const CAT_FRIENDLY = 'friendly';
	const CAT_STALE_SEASON = 'stale_season';
	const CAT_ORPHAN_LEAGUE = 'orphan_league';
	const CAT_DUPLICATE_LEAGUE = 'duplicate_league';
	const CAT_NON_MEMBER = 'non_member';

	/**
	 * @return array<string,string> category => message id
	 */
	public static function getCategories() {
		return array(
			self::CAT_FRIENDLY => 'youth_match_cleanup_cat_friendly',
			self::CAT_STALE_SEASON => 'youth_match_cleanup_cat_stale_season',
			self::CAT_ORPHAN_LEAGUE => 'youth_match_cleanup_cat_orphan_league',
			self::CAT_DUPLICATE_LEAGUE => 'youth_match_cleanup_cat_duplicate_league',
			self::CAT_NON_MEMBER => 'youth_match_cleanup_cat_non_member',
		);
	}

	/**
	 * @param int $leagueFilter 0 = alle Ligen
	 * @param int $seasonFilter 0 = Kanonische Saison je Liga (nur für stale)
	 * @return array<string,int>
	 */
	public static function countByCategory(DbConnection $db, $leagueFilter = 0) {
		$out = array();
		foreach (array_keys(self::getCategories()) as $cat) {
			$out[$cat] = count(self::findMatchIds($db, $cat, $leagueFilter, 0));
		}
		return $out;
	}

	/**
	 * @param int $limit 0 = unbegrenzt
	 * @return array<int,int> match ids
	 */
	public static function findMatchIds(DbConnection $db, $category, $leagueFilter = 0, $limit = 0) {
		$category = (string) $category;
		$leagueFilter = (int) $leagueFilter;
		$limit = (int) $limit;
		$canonical = self::buildCanonicalSeasonByLeague($db);

		switch ($category) {
			case self::CAT_FRIENDLY:
				return self::fetchIds($db, self::sqlFriendly($leagueFilter), $limit);
			case self::CAT_ORPHAN_LEAGUE:
				return self::fetchIds($db, self::sqlOrphanLeague($leagueFilter), $limit);
			case self::CAT_STALE_SEASON:
				return self::findStaleSeasonIds($db, $canonical, $leagueFilter, $limit);
			case self::CAT_DUPLICATE_LEAGUE:
				return self::findDuplicateLeagueIds($db, $leagueFilter, $limit);
			case self::CAT_NON_MEMBER:
				return self::findNonMemberIds($db, $leagueFilter, $limit);
			default:
				return array();
		}
	}

	/**
	 * @param array<string> $categories
	 * @return array{deleted:int,ids:array<int>}
	 */
	public static function deleteOpenMatches(DbConnection $db, array $categories, $leagueFilter = 0) {
		$leagueFilter = (int) $leagueFilter;
		$idSet = array();
		foreach ($categories as $cat) {
			foreach (self::findMatchIds($db, $cat, $leagueFilter, 0) as $mid) {
				$idSet[(int) $mid] = true;
			}
		}
		$ids = array_keys($idSet);
		if (!count($ids)) {
			return array('deleted' => 0, 'ids' => array());
		}
		$deleted = self::deleteMatchIds($db, $ids);
		return array('deleted' => $deleted, 'ids' => $ids);
	}

	/**
	 * @param array<int> $ids
	 * @return int Anzahl gelöschter Zeilen
	 */
	public static function deleteMatchIds(DbConnection $db, array $ids) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (!count($ids)) {
			return 0;
		}
        if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($db,'202612100006')) {
            require_once __DIR__.'/RmdSpotlightService.class.php';
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $protected=array_column(RmdSpotlightService::query($db,"SELECT id FROM youthmatch WHERE id IN ($marks)
                AND international_phase IS NOT NULL",$ids),'id');
            $ids=array_values(array_diff($ids,$protected));
        }
		$deleted = 0;
		$chunks = array_chunk($ids, 200);
		foreach ($chunks as $chunk) {
			$idList = implode(',', $chunk);
			$check = @$db->connection->query(
				"SELECT COUNT(*) AS c FROM youthmatch WHERE id IN ($idList) AND simulated = '1'"
			);
			if ($check) {
				$row = $check->fetch_assoc();
				$check->free();
				if ((int) ($row['c'] ?? 0) > 0) {
					throw new Exception('Refusing to delete simulated youth matches.');
				}
			}
			if (class_exists('YouthLeagueDataService')) {
				YouthLeagueDataService::ensureSchema($db);
				@$db->connection->query('DELETE FROM `youth_league_match_log` WHERE match_id IN (' . $idList . ')');
			}
			foreach ($chunk as $mid) {
				$db->queryDelete('youthmatch', 'id = %d AND simulated != \'1\'', $mid);
				$deleted++;
			}
		}
		return $deleted;
	}

	/**
	 * Vorschau-Zeilen für Admin-Tabelle.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getPreviewRows(DbConnection $db, $category, $leagueFilter = 0, $limit = 40) {
		$ids = self::findMatchIds($db, $category, $leagueFilter, $limit);
		if (!count($ids)) {
			return array();
		}
		$idList = implode(',', array_map('intval', $ids));
		$sql = 'SELECT M.id, M.matchdate, M.home_goals, M.guest_goals, M.simulated,'
			. ' M.youth_league_match, M.youth_league_id, M.youth_saison_id, M.youth_spieltag,'
			. ' H.name AS home_name, G.name AS guest_name, YL.name AS league_name'
			. ' FROM youthmatch M'
			. ' INNER JOIN verein H ON H.id = M.home_team_id'
			. ' INNER JOIN verein G ON G.id = M.guest_team_id'
			. ' LEFT JOIN youth_league YL ON YL.id = M.youth_league_id'
			. ' WHERE M.id IN (' . $idList . ')'
			. ' ORDER BY M.matchdate ASC, M.id ASC';
		$rows = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = $row;
			}
			$res->free();
		}
		return $rows;
	}

	/**
	 * @return array<int,int> league_id => canonical season_id
	 */
	private static function buildCanonicalSeasonByLeague(DbConnection $db) {
		$map = array();
		if (!class_exists('YouthLeagueDataService')) {
			return $map;
		}
		YouthLeagueDataService::ensureSchema($db);
		$leagues = YouthLeagueDataService::getLeaguesOverview($db);
		foreach ($leagues as $L) {
			$lid = (int) ($L['id'] ?? 0);
			if ($lid < 1) {
				continue;
			}
			$land = trim((string) ($L['land'] ?? ''));
			$sid = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $lid, $land);
			if ($sid < 1) {
				$sid = (int) YouthLeagueDataService::getLatestMembershipSeasonIdForLeague($db, $lid);
			}
			if ($sid < 1) {
				$sid = (int) YouthLeagueDataService::getCurrentSeasonId($db);
			}
			if ($sid > 0) {
				$map[$lid] = $sid;
			}
		}
		return $map;
	}

	private static function sqlFriendly($leagueFilter) {
		$where = "(M.youth_league_match IS NULL OR M.youth_league_match = '0' OR M.youth_league_match = 0)"
			. " AND M.simulated != '1'";
		if ($leagueFilter > 0) {
			$where .= ' AND 1=0';
		}
		return 'SELECT M.id FROM youthmatch M WHERE ' . $where;
	}

	private static function sqlOrphanLeague($leagueFilter) {
		$where = "M.youth_league_match = '1' AND M.simulated != '1'"
			. ' AND (M.youth_league_id IS NULL OR M.youth_league_id < 1'
			. ' OR M.youth_saison_id IS NULL OR M.youth_saison_id < 1'
			. ' OR M.youth_spieltag IS NULL OR M.youth_spieltag < 1)';
		if ($leagueFilter > 0) {
			$where .= ' AND M.youth_league_id = ' . (int) $leagueFilter;
		}
		return 'SELECT M.id FROM youthmatch M WHERE ' . $where;
	}

	private static function findStaleSeasonIds(DbConnection $db, array $canonical, $leagueFilter, $limit) {
		$ids = array();
		if (!count($canonical)) {
			return $ids;
		}
		foreach ($canonical as $lid => $sid) {
			if ($leagueFilter > 0 && (int) $lid !== $leagueFilter) {
				continue;
			}
			$sql = 'SELECT M.id FROM youthmatch M WHERE M.youth_league_match = \'1\''
				. ' AND M.simulated != \'1\''
				. ' AND M.youth_league_id = ' . (int) $lid
				. ' AND M.youth_saison_id != ' . (int) $sid;
			$ids = array_merge($ids, self::fetchIds($db, $sql, 0));
		}
		$ids = array_values(array_unique($ids));
		if ($limit > 0 && count($ids) > $limit) {
			$ids = array_slice($ids, 0, $limit);
		}
		return $ids;
	}

	private static function findDuplicateLeagueIds(DbConnection $db, $leagueFilter, $limit) {
		$leagueSql = '';
		if ($leagueFilter > 0) {
			$leagueSql = ' AND youth_league_id = ' . (int) $leagueFilter;
		}
		$sql = 'SELECT MIN(id) AS keep_id, GROUP_CONCAT(id ORDER BY id ASC) AS all_ids'
			. ' FROM youthmatch'
			. ' WHERE simulated != \'1\' AND youth_league_match = \'1\''
			. ' AND youth_league_id > 0 AND youth_saison_id > 0 AND youth_spieltag > 0'
			. $leagueSql
			. ' GROUP BY youth_league_id, youth_saison_id, youth_spieltag,'
			. ' LEAST(home_team_id, guest_team_id), GREATEST(home_team_id, guest_team_id)'
			. ' HAVING COUNT(*) > 1';
		$ids = array();
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $ids;
		}
		while ($row = $res->fetch_assoc()) {
			$keep = (int) ($row['keep_id'] ?? 0);
			$parts = preg_split('/\s*,\s*/', (string) ($row['all_ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
			foreach ($parts as $pid) {
				$mid = (int) $pid;
				if ($mid > 0 && $mid !== $keep) {
					$ids[] = $mid;
				}
			}
		}
		$res->free();
		$ids = array_values(array_unique($ids));
		if ($limit > 0 && count($ids) > $limit) {
			$ids = array_slice($ids, 0, $limit);
		}
		return $ids;
	}

	private static function findNonMemberIds(DbConnection $db, $leagueFilter, $limit) {
		if (!class_exists('YouthLeagueDataService')) {
			return array();
		}
		YouthLeagueDataService::ensureSchema($db);
		$tMembership = YouthLeagueDataService::T_MEMBERSHIP;
		$leagueSql = '';
		if ($leagueFilter > 0) {
			$leagueSql = ' AND M.youth_league_id = ' . (int) $leagueFilter;
		}
		$sql = 'SELECT M.id FROM youthmatch M'
			. ' WHERE M.youth_league_match = \'1\' AND M.simulated != \'1\''
			. ' AND M.youth_league_id > 0 AND M.youth_saison_id > 0'
			. $leagueSql
			. ' AND ('
			. ' NOT EXISTS (SELECT 1 FROM `' . $tMembership . '` YM'
			. ' WHERE YM.youth_league_id = M.youth_league_id AND YM.saison_id = M.youth_saison_id AND YM.verein_id = M.home_team_id)'
			. ' OR NOT EXISTS (SELECT 1 FROM `' . $tMembership . '` YM2'
			. ' WHERE YM2.youth_league_id = M.youth_league_id AND YM2.saison_id = M.youth_saison_id AND YM2.verein_id = M.guest_team_id)'
			. ')';
		return self::fetchIds($db, $sql, $limit);
	}

	private static function fetchIds(DbConnection $db, $sql, $limit) {
		if ($limit > 0) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		$ids = array();
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $ids;
		}
		while ($row = $res->fetch_assoc()) {
			$mid = (int) ($row['id'] ?? 0);
			if ($mid > 0) {
				$ids[] = $mid;
			}
		}
		$res->free();
		return $ids;
	}
}

?>
