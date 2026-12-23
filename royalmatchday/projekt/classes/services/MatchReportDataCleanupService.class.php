<?php

/**
 * Einmalige Bereinigung alter Profi-Liveticker-Zeilen (Pokal / Elfmeterschiessen, Verlängerung):
 * - „Spätes Entscheidungstor…“-Zeilen (nur Flavor, kein echtes Tor)
 * - irreführende „Schlusspfiff nach Entscheidungstor“ in Min. 91–120
 * - Abgleich spiel.minutes mit MAX(matchreport.minute) nur für betroffene Spiele
 *
 * Nur Tabellen matchreport + spiel. Kein Jugend-Liveticker (youth_matchreport).
 * Läuft einmal pro Installation (ows_data_patch_log), ausgelöst beim Laden eines Profi-Spielberichts.
 */
class MatchReportDataCleanupService {

	/** Neuer Patch: Vorgänger-Version scannte die ganze matchreport-Tabelle und konnte den Request blockieren. */
	const PATCH_ID = 'matchreport_pokal_et_cleanup_20260514';

	/**
	 * @var bool
	 */
	private static $_skipFurtherThisRequest = false;

	/**
	 * Idempotent: höchstens einmal pro Installation (ows_data_patch_log); pro Request nur ein Lauf
	 * der Migration, falls noch nicht protokolliert.
	 */
	public static function runIfNeeded(DbConnection $db) {
		if (!$db || !isset($db->connection) || self::$_skipFurtherThisRequest) {
			return;
		}

		self::_ensurePatchLogTable($db);

		$chk = @$db->connection->query(
			"SELECT 1 FROM `ows_data_patch_log` WHERE `patch_id` = '" . self::_e($db, self::PATCH_ID) . "' LIMIT 1"
		);
		if ($chk && $chk->num_rows > 0) {
			$chk->free();
			self::$_skipFurtherThisRequest = true;
			return;
		}
		if ($chk) {
			$chk->free();
		}

		self::$_skipFurtherThisRequest = true;

		self::_deleteLateDeciderFlavorRowsProCup($db);
		self::_deleteMisleadingEtWhistleRows($db);
		self::_syncSpielMinutesFromReportsProCup($db);

		$ts = (int) getNowAsTimestamp();
		@$db->connection->query(
			"INSERT IGNORE INTO `ows_data_patch_log` (`patch_id`, `applied_ts`) VALUES ('"
			. self::_e($db, self::PATCH_ID) . "', " . $ts . ")"
		);
	}

	private static function _e(DbConnection $db, $s) {
		$s = (string) $s;
		if (method_exists($db->connection, 'real_escape_string')) {
			return $db->connection->real_escape_string($s);
		}
		return addslashes($s);
	}

	private static function _ensurePatchLogTable(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `ows_data_patch_log` (
				`patch_id` varchar(80) NOT NULL,
				`applied_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`patch_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
	}

	private static function _tableExists(DbConnection $db, $table) {
		$table = self::_e($db, $table);
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if (!$res) {
			return false;
		}
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}

	/**
	 * Nur berechnete Profi-Pokal- bzw. Elfmeter-Spiele (kein Vollscan aller Vereinsfreundschaften etc.).
	 */
	private static function _deleteLateDeciderFlavorRowsProCup(DbConnection $db) {
		if (!self::_tableExists($db, 'matchreport') || !self::_tableExists($db, 'spiel')) {
			return;
		}
		$sql = 'DELETE R FROM `matchreport` AS R '
			. 'INNER JOIN `spiel_text` AS T ON T.id = R.message_id '
			. 'INNER JOIN `spiel` AS S ON S.id = R.match_id '
			. "WHERE S.berechnet = '1' AND (S.spieltyp = 'Pokalspiel' OR S.elfmeter = '1') "
			. "AND LOWER(TRIM(T.aktion)) LIKE 'spätes entscheidungstor%'";
		@$db->connection->query($sql);
	}

	private static function _deleteMisleadingEtWhistleRows(DbConnection $db) {
		if (!self::_tableExists($db, 'matchreport') || !self::_tableExists($db, 'spiel')) {
			return;
		}
		$sql = 'DELETE R FROM `matchreport` AS R '
			. 'INNER JOIN `spiel_text` AS T ON T.id = R.message_id '
			. 'INNER JOIN `spiel` AS S ON S.id = R.match_id '
			. "WHERE S.berechnet = '1' AND (S.spieltyp = 'Pokalspiel' OR S.elfmeter = '1') "
			. 'AND R.minute > 90 AND R.minute < 121 '
			. "AND (TRIM(T.aktion) = 'Schlusspfiff nach Entscheidungstor' "
			. "OR T.aktion LIKE 'Schlusspfiff nach Entscheidungstor%')";
		@$db->connection->query($sql);
	}

	private static function _syncSpielMinutesFromReportsProCup(DbConnection $db) {
		if (!self::_tableExists($db, 'matchreport') || !self::_tableExists($db, 'spiel')) {
			return;
		}
		$sql = 'UPDATE `spiel` AS S '
			. 'INNER JOIN ('
			. 'SELECT R.match_id AS mid, MAX(R.minute) AS mx FROM `matchreport` AS R '
			. 'INNER JOIN `spiel` AS Sp ON Sp.id = R.match_id '
			. "WHERE Sp.berechnet = '1' AND (Sp.spieltyp = 'Pokalspiel' OR Sp.elfmeter = '1') "
			. 'GROUP BY R.match_id'
			. ') AS X ON X.mid = S.id '
			. "SET S.minutes = LEAST(127, GREATEST(COALESCE(S.minutes, 0), X.mx)) "
			. "WHERE S.berechnet = '1' AND (S.spieltyp = 'Pokalspiel' OR S.elfmeter = '1') "
			. 'AND X.mx >= 91 AND (S.minutes IS NULL OR S.minutes < X.mx)';
		@$db->connection->query($sql);
	}
}
