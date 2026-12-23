<?php

/**
 * Verbindet die technisch getrennten Liga-Saisons zu einer Spielwelt-Saison.
 */
class SeasonCycleService {
	const TABLE = 'season_cycle';

	public static function tableAvailable(DbConnection $db) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$ok = $r && $r->num_rows > 0;
		if ($r) $r->free();
		return $ok;
	}

	public static function getOrCreate(DbConnection $db, $name, $startTs = 0, $plannedEndTs = 0) {
		$name = trim((string) $name);
		if ($name === '' || !self::tableAvailable($db)) return 0;
		self::pruneEmptyRuntimeCycles($db);
		$escaped = $db->connection->real_escape_string($name);
		$r = @$db->connection->query("SELECT C.id FROM `" . self::TABLE . "` C WHERE C.name='" . $escaped . "' AND C.status<>'completed' AND (C.status='setup' OR EXISTS (SELECT 1 FROM saison S WHERE S.season_cycle_id=C.id)) ORDER BY C.id DESC LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		if ($row) return (int) $row['id'];
		$db->queryInsert(array(
			'name' => substr($name, 0, 64),
			'start_date' => (string) max(0, (int) $startTs),
			'planned_end_date' => (string) max(0, (int) $plannedEndTs),
			'status' => 'setup',
			'created_at' => (string) getNowAsTimestamp(),
			'completed_at' => '0'
		), self::TABLE);
		return (int) $db->getLastInsertedId();
	}

	public static function pruneEmptyRuntimeCycles(DbConnection $db) {
		if (!self::tableAvailable($db)) return 0;
		$sql = "DELETE C FROM `" . self::TABLE . "` C
			LEFT JOIN `saison` S ON S.season_cycle_id = C.id
			WHERE S.id IS NULL AND C.status <> 'setup'";
		if (!@$db->connection->query($sql)) return 0;
		return max(0, (int) $db->connection->affected_rows);
	}

	public static function assignSeason(DbConnection $db, $seasonId, $cycleId) {
		if ((int) $seasonId < 1 || (int) $cycleId < 1 || !self::tableAvailable($db)) return;
		$db->queryUpdate(array('season_cycle_id' => (string) (int) $cycleId), 'saison', 'id = %d', (int) $seasonId);
        RmdCompetitionRewards::freezeLeague($db,(int)$seasonId);
		$db->queryUpdate(array('status' => 'active'), self::TABLE, 'id = %d AND status = \'setup\'', (int) $cycleId);
	}

	public static function cycleIdForSeason(DbConnection $db, $seasonId) {
		if ((int) $seasonId < 1 || !self::tableAvailable($db)) return 0;
		$r = $db->querySelect('season_cycle_id', 'saison', 'id = %d', (int) $seasonId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return (int) ($row['season_cycle_id'] ?? 0);
	}

	public static function seasonIds(DbConnection $db, $seasonId) {
		$cycleId = self::cycleIdForSeason($db, $seasonId);
		if ($cycleId < 1) return array((int) $seasonId);
		$r = $db->querySelect('id', 'saison', 'season_cycle_id = %d ORDER BY id ASC', $cycleId);
		$ids = array();
		if ($r) {
			while ($row = $r->fetch_array()) $ids[] = (int) $row['id'];
			$r->free();
		}
		return count($ids) ? $ids : array((int) $seasonId);
	}

	public static function seasonForLeague(DbConnection $db, $seasonId, $leagueId) {
		$cycleId = self::cycleIdForSeason($db, $seasonId);
		if ($cycleId < 1) return (int) $seasonId;
		$r = $db->querySelect('id', 'saison', 'season_cycle_id = %d AND liga_id = %d ORDER BY id ASC', array($cycleId, (int) $leagueId), 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return (int) ($row['id'] ?? $seasonId);
	}

	public static function updateCompletion(DbConnection $db, $seasonId) {
		$cycleId = self::cycleIdForSeason($db, $seasonId);
		if ($cycleId < 1) return false;
		$r = $db->querySelect('COUNT(*) AS hits', 'saison', "season_cycle_id = %d AND beendet <> '1'", $cycleId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		$complete = (int) ($row['hits'] ?? 0) === 0;
		$db->queryUpdate(array(
			'status' => $complete ? 'completed' : 'active',
			'completed_at' => $complete ? (string) getNowAsTimestamp() : '0'
		), self::TABLE, 'id = %d', $cycleId);
		return $complete;
	}
}
