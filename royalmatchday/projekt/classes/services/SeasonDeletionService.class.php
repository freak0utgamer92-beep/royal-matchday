<?php
/**
 * Complete, previewable deletion of one season and its dependent state.
 *
 * Core entities are never deleted by discovery. Their season markers are
 * reset; genuinely season-owned rows are removed.
 */
class SeasonDeletionService {
	private static $seasonColumns = array('season_id', 'saison_id', 'youth_saison_id', 'source_season_id');
	private static $protectedTables = array(
		'verein', 'spieler', 'youthplayer', 'user', 'liga', 'stadion',
		'mitarbeiter', 'konto', 'saison', 'core_season_deletion_log'
	);

	public static function getSeasonsForSelection(DbConnection $db) {
		if (self::hasColumn($db, 'saison', 'season_cycle_id') && self::hasTable($db, 'season_cycle')) {
			$sql = "SELECT MIN(S.id) AS id,C.id AS season_cycle_id,C.name,
					COUNT(S.id) AS season_count,
					SUM(CASE WHEN S.beendet='1' THEN 0 ELSE 1 END) AS open_count,
					SUM(CASE WHEN COALESCE(L.visibility_mode,'active')='background' THEN 1 ELSE 0 END) AS background_count,
					GROUP_CONCAT(L.name ORDER BY L.land,L.name SEPARATOR ', ') AS league_name
				FROM season_cycle C
				INNER JOIN saison S ON S.season_cycle_id = C.id
				LEFT JOIN liga L ON L.id = S.liga_id
				GROUP BY C.id,C.name,C.status
				ORDER BY FIELD(C.status,'active','setup','completed'), C.id DESC";
			$res = @$db->connection->query($sql);
			$rows = array();
			if ($res) {
				while ($row = $res->fetch_array()) {
					$row['beendet'] = ((int) ($row['open_count'] ?? 0) === 0) ? '1' : '0';
					$row['is_cycle'] = '1';
					$rows[] = $row;
				}
				$res->free();
			}
			return $rows;
		}
		$res = $db->querySelect(
			'S.id,S.name,S.liga_id,S.beendet,L.name AS league_name',
			'saison AS S LEFT JOIN liga AS L ON L.id = S.liga_id',
			'1 = 1 ORDER BY S.beendet ASC, S.id DESC'
		);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function getSeason(DbConnection $db, $seasonId) {
		$res = $db->querySelect(
			'S.id,S.name,S.liga_id,S.beendet,L.name AS league_name',
			'saison AS S LEFT JOIN liga AS L ON L.id = S.liga_id',
			'S.id = %d',
			(int) $seasonId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return $row ?: null;
	}

	/** Alle technischen Liga-Saisons desselben Welt-Saisonzyklus. */
	public static function getCycleSeasons(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		$season = self::getSeason($db, $seasonId);
		if (!$season) return array();
		if (!self::hasColumn($db, 'saison', 'season_cycle_id')) return array($season);
		$r = $db->querySelect('season_cycle_id', 'saison', 'id = %d', $seasonId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		$cycleId = (int) ($row['season_cycle_id'] ?? 0);
		if ($cycleId < 1) return array($season);
		$r = $db->querySelect(
			'S.id,S.name,S.liga_id,S.beendet,L.name AS league_name',
			'saison AS S LEFT JOIN liga AS L ON L.id = S.liga_id',
			'S.season_cycle_id = %d ORDER BY S.id ASC',
			$cycleId
		);
		$rows = array();
		while ($item = $r->fetch_array()) $rows[] = $item;
		$r->free();
		return count($rows) ? $rows : array($season);
	}

	public static function previewCycle(DbConnection $db, $seasonId) {
		$seasons = self::getCycleSeasons($db, $seasonId);
		if (!count($seasons)) throw new RuntimeException('Saisonzyklus nicht gefunden.');
		$actions = array();
		$finance = array('rows' => 0, 'net' => 0);
		foreach ($seasons as $season) {
			$preview = self::preview($db, (int) $season['id']);
			$finance['rows'] += (int) ($preview['finance']['rows'] ?? 0);
			$finance['net'] += (int) ($preview['finance']['net'] ?? 0);
			foreach ($preview['actions'] as $action) {
				$key = $action['table'] . '|' . $action['column'] . '|' . $action['action'];
				if (!isset($actions[$key])) $actions[$key] = $action;
				else $actions[$key]['rows'] += (int) $action['rows'];
			}
		}
		return array(
			'season' => $seasons[0],
			'seasons' => $seasons,
			'actions' => array_values($actions),
			'finance' => $finance
		);
	}

	/**
	 * Loescht den gesamten Zyklus. Damit bleiben keine Pokal-Runden oder
	 * Seitenleisten-Platzhalter einer nur einzeln geloeschten Liga-Saison uebrig.
	 */
	public static function deleteSeasonCycle(DbConnection $db, $seasonId, $adminId) {
		$seasons = self::getCycleSeasons($db, $seasonId);
		if (!count($seasons)) throw new RuntimeException('Saisonzyklus nicht gefunden.');
		$seasonIds = array_map(function($s) { return (int) $s['id']; }, $seasons);
		$cupIds = array();
		$hasCupId = self::hasColumn($db, 'spiel', 'cup_id');
		foreach ($seasonIds as $sid) {
			if ($hasCupId) {
				$r = $db->querySelect('DISTINCT cup_id', 'spiel', "saison_id = %d AND spieltyp = 'Pokalspiel' AND cup_id > 0", $sid);
				while ($row = $r->fetch_array()) $cupIds[(int) $row['cup_id']] = true;
				$r->free();
			} else {
				$r = $db->querySelect('DISTINCT pokalname', 'spiel', "saison_id = %d AND spieltyp = 'Pokalspiel' AND TRIM(pokalname) <> ''", $sid);
				while ($row = $r->fetch_array()) {
					$name = trim((string) ($row['pokalname'] ?? ''));
					$cr = $db->querySelect('id', 'cup', "TRIM(name) = '%s'", $name, 1);
					$crow = $cr ? $cr->fetch_array() : null;
					if ($cr) $cr->free();
					if ($crow) $cupIds[(int) $crow['id']] = true;
				}
				$r->free();
			}
		}

		$total = array('deleted_rows' => 0, 'reversed_finance_amount' => 0, 'details' => array(), 'seasons_deleted' => count($seasons));
		foreach ($seasonIds as $sid) {
			$result = self::deleteSeason($db, $sid, $adminId);
			$total['deleted_rows'] += (int) ($result['deleted_rows'] ?? 0);
			$total['reversed_finance_amount'] += (int) ($result['reversed_finance_amount'] ?? 0);
			$total['details'] = array_merge($total['details'], (array) ($result['details'] ?? array()));
		}

		// Die Warteschlange ist nicht saisonbezogen modelliert. Sie darf nur dann
		// geleert werden, wenn fuer den Pokal keine andere laufende Saison existiert.
		foreach (array_keys($cupIds) as $cupId) {
			$cupId = (int) $cupId;
			if ($cupId < 1) continue;
			if ($hasCupId) {
				$r = $db->querySelect('COUNT(*) AS hits', 'spiel AS M INNER JOIN saison AS S ON S.id = M.saison_id', "M.cup_id = %d AND M.spieltyp = 'Pokalspiel' AND S.beendet <> '1'", $cupId, 1);
			} else {
				$r = $db->querySelect('COUNT(*) AS hits', 'spiel AS M INNER JOIN saison AS S ON S.id = M.saison_id INNER JOIN cup AS C ON TRIM(C.name) = TRIM(M.pokalname)', "C.id = %d AND M.spieltyp = 'Pokalspiel' AND S.beendet <> '1'", $cupId, 1);
			}
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			if ((int) ($row['hits'] ?? 0) === 0) {
				$sql = 'DELETE P FROM cup_round_pending P INNER JOIN cup_round R ON R.id = P.cup_round_id WHERE R.cup_id = ' . $cupId;
				if ($db->connection->query($sql)) $total['deleted_rows'] += max(0, (int) $db->connection->affected_rows);
			}
		}

		if (self::hasColumn($db, 'saison', 'season_cycle_id')) {
			$cycleId = 0;
			// Die IDs sind bereits geloescht; verwaiste Zyklen werden generell bereinigt.
			if (@$db->connection->query("DELETE C FROM season_cycle C LEFT JOIN saison S ON S.season_cycle_id = C.id WHERE S.id IS NULL")) {
				$total['deleted_rows'] += max(0, (int) $db->connection->affected_rows);
			}
		}
		return $total;
	}

	public static function preview(DbConnection $db, $seasonId) {
		$season = self::getSeason($db, $seasonId);
		if (!$season) throw new RuntimeException('Saison nicht gefunden.');
		$actions = self::discoverActions($db, (int) $seasonId);
		$finance = array('rows' => 0, 'net' => 0);
		if (self::hasColumn($db, 'konto', 'finance_season_id')) {
			$res = $db->querySelect('COUNT(*) AS rows_count, COALESCE(SUM(betrag),0) AS net', 'konto', 'finance_season_id = %d', (int) $seasonId, 1);
			$row = $res->fetch_array();
			$res->free();
			if ($row) {
				$finance = array('rows' => (int) ($row['rows_count'] ?? 0), 'net' => (int) ($row['net'] ?? 0));
			}
		}
		return array('season' => $season, 'actions' => $actions, 'finance' => $finance);
	}

	public static function deleteSeason(DbConnection $db, $seasonId, $adminId) {
		$preview = self::preview($db, $seasonId);
		$season = $preview['season'];
		$details = array();
		$deletedRows = 0;
		$reversed = 0;
		$db->connection->begin_transaction();
		try {
			if (self::hasColumn($db, 'konto', 'finance_season_id')) {
				$res = $db->querySelect('verein_id, COALESCE(SUM(betrag),0) AS net', 'konto', 'finance_season_id = %d GROUP BY verein_id', (int) $seasonId);
				while ($row = $res->fetch_array()) {
					$net = (int) $row['net'];
					$teamId = (int) $row['verein_id'];
					if ($teamId > 0 && $net !== 0) {
						$db->connection->query('UPDATE `verein` SET `finanz_budget`=`finanz_budget`-(' . $net . ') WHERE `id`=' . $teamId);
						$reversed += abs($net);
					}
				}
				$res->free();
				$db->queryDelete('konto', 'finance_season_id = %d', (int) $seasonId);
				$deletedRows += (int) $preview['finance']['rows'];
				$details[] = array('table' => 'konto', 'action' => 'reverse_delete', 'rows' => (int) $preview['finance']['rows']);
			}

			foreach ($preview['actions'] as $action) {
				if ($action['table'] === 'konto' || $action['rows'] < 1) continue;
				$table = str_replace('`', '``', $action['table']);
				$column = str_replace('`', '``', $action['column']);
				if ($action['action'] === 'reset') {
					$sql = "UPDATE `" . $table . "` SET `" . $column . "`=0 WHERE `" . $column . "`=" . (int) $seasonId;
				} else {
					$sql = "DELETE FROM `" . $table . "` WHERE `" . $column . "`=" . (int) $seasonId;
					$deletedRows += (int) $action['rows'];
				}
				if (!$db->connection->query($sql)) {
					throw new RuntimeException($action['table'] . ': ' . $db->connection->error);
				}
				$details[] = $action;
			}
			$db->queryDelete('saison', 'id = %d', (int) $seasonId);
			$deletedRows++;
			$db->queryInsert(array(
				'season_id' => (int) $seasonId,
				'season_name' => (string) ($season['name'] ?? ''),
				'league_id' => (int) ($season['liga_id'] ?? 0),
				'admin_id' => (int) $adminId,
				'deleted_rows' => $deletedRows,
				'reversed_finance_amount' => $reversed,
				'details_json' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
				'deleted_at' => getNowAsTimestamp(),
			), 'core_season_deletion_log');
			$db->connection->commit();
		} catch (Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
		return array('deleted_rows' => $deletedRows, 'reversed_finance_amount' => $reversed, 'details' => $details);
	}

	private static function discoverActions(DbConnection $db, $seasonId) {
		$dbResult = $db->connection->query("SELECT DATABASE() AS db_name");
		$dbRow = $dbResult ? $dbResult->fetch_assoc() : array();
		if ($dbResult) $dbResult->free();
		$database = $db->connection->real_escape_string((string) ($dbRow['db_name'] ?? ''));
		if ($database === '') {
			throw new RuntimeException('Aktuelle Datenbank konnte nicht ermittelt werden.');
		}
		$list = "'" . implode("','", self::$seasonColumns) . "'";
		$sql = "SELECT TABLE_NAME,COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
			WHERE TABLE_SCHEMA='" . $database . "'
			AND (COLUMN_NAME IN (" . $list . ") OR COLUMN_NAME LIKE 'last\\_%\\_season\\_id' OR COLUMN_NAME LIKE 'current\\_%\\_season\\_id')
			ORDER BY TABLE_NAME,COLUMN_NAME";
		$res = $db->connection->query($sql);
		$actions = array();
		while ($row = $res->fetch_assoc()) {
			$table = (string) $row['TABLE_NAME'];
			$column = (string) $row['COLUMN_NAME'];
			if ($table === 'saison' || $table === 'core_season_deletion_log') continue;
			$tableEsc = str_replace('`', '``', $table);
			$columnEsc = str_replace('`', '``', $column);
			$countRes = $db->connection->query("SELECT COUNT(*) AS c FROM `" . $tableEsc . "` WHERE `" . $columnEsc . "`=" . (int) $seasonId);
			$countRow = $countRes ? $countRes->fetch_assoc() : array('c' => 0);
			if ($countRes) $countRes->free();
			$reset = in_array($table, self::$protectedTables, true)
				|| strpos($column, 'last_') === 0 || strpos($column, 'current_') === 0;
			$actions[] = array('table' => $table, 'column' => $column, 'action' => $reset ? 'reset' : 'delete', 'rows' => (int) ($countRow['c'] ?? 0));
		}
		if ($res) $res->free();
		return $actions;
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = $res && (int) $res->num_rows > 0;
		if ($res) $res->free();
		return $exists;
	}

	private static function hasTable(DbConnection $db, $table) {
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($table) . "'");
		$exists = $res && (int) $res->num_rows > 0;
		if ($res) $res->free();
		return $exists;
	}
}
?>
