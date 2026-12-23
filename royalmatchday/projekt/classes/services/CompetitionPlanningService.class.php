<?php

/**
 * Shared read model for competition lifecycle and calendar conflicts.
 *
 * Existing league, cup, international and national-team generators remain the
 * owners of their matches. This service provides one normalized view and one
 * conflict rule for all of them.
 */
class CompetitionPlanningService {
	const TABLE = 'core_competition_cycle';
	const STATUS_DRAFT = 'draft';
	const STATUS_PLANNED = WorkflowStatus::PLANNED;
	const STATUS_ACTIVE = WorkflowStatus::ACTIVE;
	const STATUS_COMPLETED = WorkflowStatus::COMPLETED;
	const STATUS_ARCHIVED = WorkflowStatus::ARCHIVED;

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`competition_key` varchar(64) NOT NULL,
			`source_type` varchar(32) NOT NULL DEFAULT 'match_schedule',
			`source_id` int(10) unsigned NOT NULL DEFAULT 0,
			`season_id` int(10) unsigned NOT NULL DEFAULT 0,
			`competition_type` varchar(32) NOT NULL DEFAULT 'league',
			`name` varchar(190) NOT NULL DEFAULT '',
			`status` varchar(24) NOT NULL DEFAULT 'draft',
			`start_ts` int(10) unsigned NOT NULL DEFAULT 0,
			`end_ts` int(10) unsigned NOT NULL DEFAULT 0,
			`match_count` int(10) unsigned NOT NULL DEFAULT 0,
			`completed_match_count` int(10) unsigned NOT NULL DEFAULT 0,
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_core_competition_key` (`competition_key`),
			KEY `idx_core_competition_season` (`season_id`,`status`),
			KEY `idx_core_competition_type` (`competition_type`,`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Wettbewerbsregister konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function isInstalled(DbConnection $db) {
		$result = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$installed = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $installed;
	}

	/**
	 * Mirrors existing match schedules into normalized lifecycle states.
	 * No match is created, moved or deleted here.
	 */
	public static function syncRegistry(DbConnection $db) {
		if (!self::isInstalled($db)) return 0;
		$sql = "SELECT
				COALESCE(M.saison_id,0) AS season_id,
				M.spieltyp,
				COALESCE(M.liga_id,0) AS league_id,
				COALESCE(NULLIF(TRIM(M.pokalname),''),NULLIF(TRIM(L.name),''),CONCAT('Liga #',COALESCE(M.liga_id,0))) AS competition_name,
				MIN(M.datum) AS start_ts,
				MAX(M.datum) AS end_ts,
				COUNT(*) AS match_count,
				SUM(CASE WHEN M.berechnet = '1' THEN 1 ELSE 0 END) AS completed_match_count,
				MAX(CASE WHEN S.beendet = '1' THEN 1 ELSE 0 END) AS season_completed
			FROM spiel M
			LEFT JOIN liga L ON L.id = M.liga_id
			LEFT JOIN saison S ON S.id = M.saison_id
			WHERE M.spieltyp <> 'Freundschaft'
			GROUP BY COALESCE(M.saison_id,0),M.spieltyp,COALESCE(M.liga_id,0),
				COALESCE(NULLIF(TRIM(M.pokalname),''),NULLIF(TRIM(L.name),''),CONCAT('Liga #',COALESCE(M.liga_id,0)))";
		$result = @$db->connection->query($sql);
		if (!$result) return 0;
		$now = (int) getNowAsTimestamp();
		$synced = 0;
		$currentKeys = array();
		while ($row = $result->fetch_assoc()) {
			$seasonId = (int) ($row['season_id'] ?? 0);
			$leagueId = (int) ($row['league_id'] ?? 0);
			$name = trim((string) ($row['competition_name'] ?? 'Wettbewerb'));
			$type = self::normalizeType((string) ($row['spieltyp'] ?? ''), $name);
			$start = (int) ($row['start_ts'] ?? 0);
			$end = (int) ($row['end_ts'] ?? 0);
			$count = (int) ($row['match_count'] ?? 0);
			$completed = (int) ($row['completed_match_count'] ?? 0);
			$status = ((int) ($row['season_completed'] ?? 0) === 1)
				? self::STATUS_COMPLETED
				: self::deriveStatus($start, $count, $completed, $now);
			$key = hash('sha256', implode('|', array($seasonId, $type, $leagueId, strtolower($name))));
			$currentKeys[] = $key;
			$insert = "INSERT INTO `" . self::TABLE . "`
				(`competition_key`,`source_type`,`source_id`,`season_id`,`competition_type`,`name`,`status`,
				 `start_ts`,`end_ts`,`match_count`,`completed_match_count`,`updated_at`)
				VALUES ('" . $db->connection->real_escape_string($key) . "','match_schedule'," . $leagueId . "," . $seasonId
				. ",'" . $db->connection->real_escape_string($type) . "','" . $db->connection->real_escape_string(substr($name, 0, 190))
				. "','" . $db->connection->real_escape_string($status) . "'," . $start . "," . $end . "," . $count . "," . $completed . "," . $now . ")
				ON DUPLICATE KEY UPDATE source_id=VALUES(source_id),season_id=VALUES(season_id),
					competition_type=VALUES(competition_type),name=VALUES(name),
					status=IF(status='archived','archived',VALUES(status)),
					start_ts=VALUES(start_ts),end_ts=VALUES(end_ts),match_count=VALUES(match_count),
					completed_match_count=VALUES(completed_match_count),updated_at=VALUES(updated_at)";
			if ($db->connection->query($insert)) $synced++;
		}
		$result->free();

		// Das Register ist nur ein Spiegel der echten Spielpläne. Wurde eine
		// Saison über "Saison sicher löschen" entfernt, darf ihr alter
		// Registereintrag nicht dauerhaft als aktiver Wettbewerb stehen bleiben.
		if (count($currentKeys)) {
			$escapedKeys = array();
			foreach ($currentKeys as $currentKey) {
				$escapedKeys[] = "'" . $db->connection->real_escape_string($currentKey) . "'";
			}
			@$db->connection->query("DELETE FROM `" . self::TABLE . "`"
				. " WHERE source_type='match_schedule' AND competition_key NOT IN (" . implode(',', $escapedKeys) . ")");
		} else {
			@$db->connection->query("DELETE FROM `" . self::TABLE . "` WHERE source_type='match_schedule'");
		}
		return $synced;
	}

	public static function getRegistry(DbConnection $db, $limit = 100) {
		if (!self::isInstalled($db)) return array();
		$limit = max(1, min(500, (int) $limit));
		$result = $db->querySelect(
			'*',
			self::TABLE,
			"1=1 ORDER BY FIELD(status,'active','planned','draft','completed','archived'), start_ts ASC",
			array(),
			$limit
		);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$row['status_label'] = self::statusLabel((string) $row['status']);
			$row['type_label'] = self::typeLabel((string) $row['competition_type']);
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	public static function getStatusCounts(DbConnection $db) {
		$counts = array('draft' => 0, 'planned' => 0, 'active' => 0, 'completed' => 0, 'archived' => 0);
		if (!self::isInstalled($db)) return $counts;
		$result = $db->querySelect('status,COUNT(*) AS hits', self::TABLE, '1=1 GROUP BY status');
		while ($row = $result->fetch_array()) {
			$status = (string) ($row['status'] ?? '');
			if (isset($counts[$status])) $counts[$status] = (int) ($row['hits'] ?? 0);
		}
		$result->free();
		return $counts;
	}

	public static function setArchived(DbConnection $db, $registryId, $archived) {
		$registryId = (int) $registryId;
		if ($registryId < 1 || !self::isInstalled($db)) return false;
		$status = $archived ? self::STATUS_ARCHIVED : self::STATUS_PLANNED;
		$db->queryUpdate(
			array('status' => $status, 'updated_at' => (string) getNowAsTimestamp()),
			self::TABLE,
			'id = %d',
			$registryId
		);
		if (!$archived) self::syncRegistry($db);
		return true;
	}

	public static function getFriendlyBufferMinutes() {
		return max(0, min(240, (int) getConfig('friendly_match_competition_buffer_minutes', 30)));
	}

	/** Returns the competitive match that globally blocks a friendly slot. */
	public static function findBlockingCompetitionMatch(DbConnection $db, $clubId, $friendlyTs) {
		$friendlyTs = (int) $friendlyTs;
		$buffer = self::getFriendlyBufferMinutes() * 60;
		if ($friendlyTs < 1 || $buffer < 1) return null;
		$result = $db->querySelect(
			'M.id,M.datum,M.spieltyp,M.pokalname,M.pokalrunde,M.liga_id,L.name AS league_name',
			'spiel AS M LEFT JOIN liga AS L ON L.id=M.liga_id',
			"M.spieltyp <> 'Freundschaft' AND M.datum BETWEEN %d AND %d ORDER BY ABS(M.datum-%d) ASC",
			array($friendlyTs - $buffer, $friendlyTs + $buffer, $friendlyTs),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) return null;
		$name = trim((string) ($row['pokalname'] ?? ''));
		if ($name === '') $name = trim((string) ($row['league_name'] ?? 'Ligaspiel'));
		$row['competition_name'] = $name !== '' ? $name : (string) ($row['spieltyp'] ?? 'Pflichtspiel');
		return $row;
	}

	/** Finds existing friendly/competition collisions in the upcoming calendar. */
	public static function getCalendarDiagnostics(DbConnection $db, $days = 365, $limit = 50) {
		$now = (int) getNowAsTimestamp();
		$until = $now + (max(30, min(730, (int) $days)) * 86400);
		$buffer = self::getFriendlyBufferMinutes() * 60;
		$sql = "SELECT id,datum,spieltyp,home_verein,gast_verein,pokalname,liga_id
			FROM spiel WHERE datum BETWEEN " . $now . " AND " . $until . "
			ORDER BY datum ASC LIMIT 20000";
		$result = @$db->connection->query($sql);
		$competitionEvents = array();
		$friendlyEvents = array();
		$competitionMatches = 0;
		$friendlyMatches = 0;
		$conflicts = array();
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$isFriendly = ((string) ($row['spieltyp'] ?? '') === 'Freundschaft');
				if ($isFriendly) {
					$friendlyMatches++;
					$friendlyEvents[] = $row;
				} else {
					$competitionMatches++;
					$competitionEvents[] = $row;
				}
			}
			$result->free();
		}
		$competitionIndex = 0;
		$competitionCount = count($competitionEvents);
		foreach ($friendlyEvents as $friendly) {
			$friendlyTs = (int) $friendly['datum'];
			while ($competitionIndex < $competitionCount
				&& (int) $competitionEvents[$competitionIndex]['datum'] < $friendlyTs - $buffer) {
				$competitionIndex++;
			}
			for ($i = $competitionIndex; $i < $competitionCount; $i++) {
				$competition = $competitionEvents[$i];
				$competitionTs = (int) $competition['datum'];
				if ($competitionTs > $friendlyTs + $buffer) break;
				$distance = abs($friendlyTs - $competitionTs);
				$conflicts[] = array(
					'club_id' => 0,
					'first_match_id' => (int) $competition['id'],
					'second_match_id' => (int) $friendly['id'],
					'first_ts' => $competitionTs,
					'second_ts' => $friendlyTs,
					'distance_minutes' => (int) floor($distance / 60)
				);
				break;
			}
			if (count($conflicts) >= max(1, (int) $limit)) break;
		}
		return array(
			'competition_matches' => $competitionMatches,
			'friendly_matches' => $friendlyMatches,
			'buffer_minutes' => (int) floor($buffer / 60),
			'conflicts' => $conflicts
		);
	}

	public static function statusLabel($status) {
		$labels = array('draft' => 'Entwurf', 'planned' => 'Geplant', 'active' => 'Aktiv', 'completed' => 'Abgeschlossen', 'archived' => 'Archiviert');
		return $labels[$status] ?? ucfirst((string) $status);
	}

	private static function deriveStatus($start, $count, $completed, $now) {
		if ((int) $count < 1) return self::STATUS_DRAFT;
		if ((int) $completed >= (int) $count) return self::STATUS_COMPLETED;
		if ((int) $start > (int) $now) return self::STATUS_PLANNED;
		return self::STATUS_ACTIVE;
	}

	private static function normalizeType($matchType, $name) {
		if ($matchType === 'Ligaspiel') return 'league';
		$lower = strtolower((string) $name);
		$internationalNames = array(
			strtolower((string) getConfig('intcomp_cl_name', 'Champions League')),
			strtolower((string) getConfig('intcomp_el_name', 'Europa League')),
			strtolower((string) getConfig('intcomp_ecl_name', 'Conference League')),
			strtolower((string) getConfig('intcomp_supercup_name', 'Super Cup'))
		);
		if (in_array($lower, $internationalNames, true)) return 'international';
		if (preg_match('/\b(wm|em|world cup|europameister|weltmeister|national)\b/u', $lower)) return 'nationalteam';
		return 'cup';
	}

	private static function typeLabel($type) {
		$labels = array('league' => 'Liga', 'cup' => 'Nationaler Pokal', 'international' => 'International', 'nationalteam' => 'Nationalmannschaft');
		return $labels[$type] ?? ucfirst((string) $type);
	}
}

?>
