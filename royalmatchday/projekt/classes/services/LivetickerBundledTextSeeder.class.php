<?php
/******************************************************
 * Standard-Liveticker (spiel_text): beim ersten Simulationslauf / Observer-Aufbau
 * fehlende Aktionstypen auffüllen, gebündelte Varianten einspielen,
 * optional install/data/liveticker_custom_overrides.php
 ******************************************************/

class LivetickerBundledTextSeeder {

	private static $_ran = false;
	// core_database_migration.migration_id is VARCHAR(32).
	const TEXT_PACK_MIGRATION_ID = '20261002_liveticker_v20';
	const EXPECTED_CATEGORY_COUNT = 391;
	const EXPECTED_TEXT_COUNT = 20323;

	/**
	 * Verbindlicher Einstieg für DatabaseMigrationService. Ein früherer,
	 * unvollständiger Laufzeitversuch darf diese Migration nicht überspringen.
	 * Rückgabe ist die exakt bestätigte Zahl der gelieferten Paketzeilen.
	 */
	public static function migrateBundledTexts(DbConnection $db, bool $preserveExisting = false) {
		if (!$db || !$db->connection) {
			throw new InvalidArgumentException('Database connection is required.');
		}
		self::_ensureActiveColumn($db);
		$rows = self::_currentPackRows();
		$categories = array();
		foreach ($rows as $row) {
			if (!empty($row['aktion'])) {
				$categories[(string) $row['aktion']] = true;
			}
		}
		if (count($categories) !== self::EXPECTED_CATEGORY_COUNT || count($rows) !== self::EXPECTED_TEXT_COUNT) {
			throw new RuntimeException(
				'Das Liveticker-Textpaket ist unvollständig: erwartet '
				. self::EXPECTED_CATEGORY_COUNT . ' Kategorien mit ' . self::EXPECTED_TEXT_COUNT
				. ' Texten, Datei enthält '
				. count($categories) . ' Kategorien mit ' . count($rows) . ' Texten.'
			);
		}
		if (!$preserveExisting && self::_migrationRepositoryAvailable($db)) {
			$id = $db->connection->real_escape_string(self::TEXT_PACK_MIGRATION_ID);
			@$db->connection->query(
				"DELETE FROM `core_database_migration` WHERE `migration_id`='" . $id . "'"
			);
		}

		$known = array();
		$result = $db->connection->query('SELECT `id`,`aktion`,`nachricht` FROM `spiel_text` ORDER BY `id` ASC');
		while ($result && ($existing = $result->fetch_array())) {
			$key = self::_messageKey($existing['aktion'], $existing['nachricht']);
			if (!isset($known[$key])) {
				$known[$key] = (int) $existing['id'];
			}
		}
		if ($result) {
			$result->free();
		}
		$packActionSql = array();
		foreach (array_keys($categories) as $action) {
			$packActionSql[] = "'" . $db->connection->real_escape_string($action) . "'";
		}
		$stmt = $db->connection->prepare(
			"INSERT INTO `spiel_text` "
			. "(`aktion`,`nachricht`,`competition_type`,`competition_phase`,`active`) VALUES (?,?,'all','all',1)"
		);
		if (!$stmt) {
			throw new RuntimeException(
				'Liveticker-Import konnte nicht vorbereitet werden: ' . $db->connection->error
			);
		}
		$aktion = '';
		$nachricht = '';
		$stmt->bind_param('ss', $aktion, $nachricht);
		$hasContextSchema = class_exists('LivetickerTextContextService')
			&& LivetickerTextContextService::schemaAvailable($db);
		$inserted = 0;
		$currentIndex = -1;
		$currentAction = '';
		$db->connection->begin_transaction();
		$metadataStmt = null;
		try {
			if ($hasContextSchema) {
				$metadataStmt = $db->connection->prepare(
					"UPDATE `spiel_text` SET `context_hard`=?,`context_soft`=?,`variant_group`=?,"
					. "`length_type`=?,`intensity`=?,`selection_weight`=?,`context_version`=? WHERE `id`=?"
				);
				if (!$metadataStmt) {
					throw new RuntimeException($db->connection->error);
				}
				$contextHard = '';
				$contextSoft = '';
				$variantGroup = '';
				$lengthType = 'medium';
				$intensity = 'normal';
				$selectionWeight = 100;
				$contextVersion = 1;
				$metadataId = 0;
				$metadataStmt->bind_param(
					'sssssiii',
					$contextHard,
					$contextSoft,
					$variantGroup,
					$lengthType,
					$intensity,
					$selectionWeight,
					$contextVersion,
					$metadataId
				);
			}
			// V20 replaces only its 391 categories. Local extensions and categories
			// outside the delivered package deliberately stay active.
			foreach ($preserveExisting ? [] : array_chunk($packActionSql, 250) as $actionChunk) {
				if (!$db->connection->query(
					"UPDATE `spiel_text` SET `active`=0 WHERE `aktion` IN (" . implode(',', $actionChunk) . ")"
				)) {
					throw new RuntimeException($db->connection->error);
				}
			}
			$activateIds = array();
			foreach ($rows as $index => $row) {
				$currentIndex = (int) $index;
				$currentAction = isset($row['aktion']) ? (string) $row['aktion'] : '';
				$aktion = substr($currentAction, 0, 191);
				$nachricht = isset($row['nachricht']) ? self::_normalizeMessageText($row['nachricht']) : '';
				$key = self::_messageKey($aktion, $nachricht);
				if (isset($known[$key])) {
					$metadataId = (int) $known[$key];
					$activateIds[] = $metadataId;
				} else {
					if (!$stmt->execute()) {
						throw new RuntimeException($stmt->error);
					}
					$metadataId = (int) $stmt->insert_id;
					$known[$key] = $metadataId;
					$inserted++;
				}
				if ($metadataStmt) {
					$contextHard = LivetickerTextContextService::normalizeContextJson($row['context_hard'] ?? '');
					$contextSoft = LivetickerTextContextService::normalizeContextJson($row['context_soft'] ?? '');
					$variantGroup = substr(preg_replace('/[^a-z0-9_\-]/i', '', (string) ($row['variant_group'] ?? '')), 0, 80);
					$lengthType = in_array(($row['length_type'] ?? ''), array('short', 'medium', 'long'), true)
						? (string) $row['length_type'] : 'medium';
					$intensity = in_array(($row['intensity'] ?? ''), array('normal', 'important', 'dramatic', 'exceptional'), true)
						? (string) $row['intensity'] : 'normal';
					$selectionWeight = max(1, min(1000, (int) ($row['selection_weight'] ?? 100)));
					$contextVersion = max(1, min(255, (int) ($row['context_version'] ?? 1)));
					if (!$metadataStmt->execute()) {
						throw new RuntimeException($metadataStmt->error);
					}
				}
			}
			if ($metadataStmt) {
				$metadataStmt->close();
				$metadataStmt = null;
			}
			foreach (array_chunk(array_values(array_unique($activateIds)), 500) as $idChunk) {
				if (count($idChunk) && !$db->connection->query(
					"UPDATE `spiel_text` SET `active`=1 WHERE `id` IN (" . implode(',', array_map('intval', $idChunk)) . ")"
				)) {
					throw new RuntimeException($db->connection->error);
				}
			}
			$db->connection->commit();
		} catch (Throwable $e) {
			$db->connection->rollback();
			if ($metadataStmt) {
				$metadataStmt->close();
			}
			$stmt->close();
			throw new RuntimeException(
				'Liveticker-Import fehlgeschlagen bei Paketzeile ' . ($currentIndex + 1)
				. ' (' . $currentAction . '): ' . $e->getMessage(),
				0,
				$e
			);
		}
		$stmt->close();

		$missing = self::_missingCurrentPackRows($db, true);
		if (count($missing)) {
			$examples = array();
			foreach (array_slice($missing, 0, 5) as $item) {
				$examples[] = '#' . ($item['index'] + 1) . ' ' . $item['aktion'];
			}
			throw new RuntimeException(
				'Liveticker-Import nach Speicherung unvollständig: '
				. count($missing) . ' Paketzeilen fehlen noch. Beispiele: '
				. implode(', ', $examples) . '. Neu eingefügt: ' . $inserted . '.'
			);
		}
		self::_markCurrentTextPackInstalledIfComplete($db);
		if (self::_migrationRepositoryAvailable($db) && !self::_isCurrentTextPackInstalled($db)) {
			throw new RuntimeException(
				'Das Liveticker-Textpaket wurde importiert, aber sein Versionsmarker konnte nicht bestätigt werden.'
			);
		}
		return count($rows);
	}

	/**
	 * Prüft die tatsächlich verwendbaren Paketzeilen statt die rohe Zahl der
	 * Datenbankzeilen. Mehrere Paketquellen enthalten absichtlich identische
	 * Aktion/Text-Paare, die beim Import nur einmal gespeichert werden.
	 */
	public static function getCurrentPackIntegrity(DbConnection $db) {
		try {
			$rows = self::_currentPackRows();
			$categories = array();
			foreach ($rows as $row) {
				if (!empty($row['aktion'])) {
					$categories[(string) $row['aktion']] = true;
				}
			}
			$missing = self::_missingCurrentPackRows($db, true);
			return array(
				'complete' => count($rows) === self::EXPECTED_TEXT_COUNT
					&& count($categories) === self::EXPECTED_CATEGORY_COUNT
					&& count($missing) === 0,
				'expected_rows' => count($rows),
				'expected_categories' => count($categories),
				'missing_active_rows' => count($missing),
				'error' => ''
			);
		} catch (Throwable $e) {
			return array(
				'complete' => false,
				'expected_rows' => self::EXPECTED_TEXT_COUNT,
				'expected_categories' => self::EXPECTED_CATEGORY_COUNT,
				'missing_active_rows' => -1,
				'error' => $e->getMessage()
			);
		}
	}

	public static function repairDirectionalContext(DbConnection $db) {
		if (!$db || !$db->connection || !class_exists('LivetickerTextContextService')
				|| !LivetickerTextContextService::schemaAvailable($db)) {
			return 0;
		}
		$result = $db->connection->query(
			"SELECT `id`,`aktion`,`nachricht`,`context_hard`,`context_soft` "
			. "FROM `spiel_text` WHERE `active`=1 ORDER BY `id` ASC"
		);
		if (!$result) {
			throw new RuntimeException('Seitenkontexte konnten nicht gelesen werden: ' . $db->connection->error);
		}
		$stmt = $db->connection->prepare("UPDATE `spiel_text` SET `context_hard`=? WHERE `id`=?");
		if (!$stmt) {
			$result->free();
			throw new RuntimeException('Seitenkontexte konnten nicht vorbereitet werden: ' . $db->connection->error);
		}
		$contextHard = '';
		$id = 0;
		$stmt->bind_param('si', $contextHard, $id);
		$updated = 0;
		while ($row = $result->fetch_array(MYSQLI_ASSOC)) {
			$oldHard = (string) ($row['context_hard'] ?? '');
			$repaired = self::_ensureDirectionalContext($row);
			$newHard = (string) ($repaired['context_hard'] ?? '');
			if ($newHard === $oldHard || trim($newHard) === '') {
				continue;
			}
			$contextHard = LivetickerTextContextService::normalizeContextJson($newHard);
			$id = (int) $row['id'];
			if (!$stmt->execute()) {
				$stmt->close();
				$result->free();
				throw new RuntimeException('Seitenkontext konnte nicht aktualisiert werden: ' . $stmt->error);
			}
			$updated++;
		}
		$stmt->close();
		$result->free();
		return $updated;
	}

	public static function migrateSceneEventTexts(DbConnection $db) {
		if (!$db || !$db->connection) {
			throw new InvalidArgumentException('Database connection is required.');
		}
		$rows = self::_sceneEventRows();
		$known = self::_fetchMessageKeys($db);
		$pending = array();
		foreach ($rows as $row) {
			$key = self::_messageKey($row['aktion'], $row['nachricht']);
			if (isset($known[$key])) {
				continue;
			}
			$pending[] = $row;
			$known[$key] = true;
		}
		self::_insertRows($db, $pending);
		$missing = array();
		foreach ($rows as $row) {
			if (!self::_messageExists($db, $row['aktion'], $row['nachricht'])) {
				$missing[] = $row['aktion'];
			}
		}
		if (count($missing)) {
			throw new RuntimeException(
				'Neue Torwart-/Einwurftexte unvollständig: ' . count($missing)
				. ' Zeilen fehlen. Beispiele: ' . implode(', ', array_slice($missing, 0, 5))
			);
		}
		return count($rows);
	}

	/**
	 * Removes leftovers from the faulty legacy import without discarding unique
	 * admin-authored prose. Only rows duplicated under another action, plus exact
	 * duplicates inside the overloaded action itself, are removed.
	 */
	public static function repairLegacyAbprallerDistribution(DbConnection $db) {
		if (!$db || !$db->connection) {
			throw new InvalidArgumentException('Database connection is required.');
		}
		self::_normalizeLegacyActionAliases($db);
		$action = $db->connection->real_escape_string('Torschuss_daneben_nach_Abpraller');
		$quarantined = 0;
		$removedDuplicates = 0;

		$countResult = $db->connection->query(
			"SELECT COUNT(*) AS amount FROM `spiel_text` WHERE BINARY `aktion`='" . $action . "'"
		);
		$countRow = $countResult ? $countResult->fetch_array() : null;
		if ($countResult) {
			$countResult->free();
		}
		$pollutedCount = $countRow ? (int) $countRow['amount'] : 0;
		if ($pollutedCount > 500) {
			$archiveSql = "CREATE TABLE IF NOT EXISTS `spiel_text_repair_quarantine` ("
				. "`source_id` BIGINT UNSIGNED NOT NULL,"
				. "`aktion` VARCHAR(191) NULL,"
				. "`nachricht` MEDIUMTEXT NULL,"
				. "`competition_type` VARCHAR(16) NOT NULL DEFAULT 'all',"
				. "`competition_phase` VARCHAR(16) NOT NULL DEFAULT 'all',"
				. "`repair_reason` VARCHAR(80) NOT NULL DEFAULT '',"
				. "`archived_at` INT UNSIGNED NOT NULL DEFAULT 0,"
				. "PRIMARY KEY (`source_id`)"
				. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
			if (!$db->connection->query($archiveSql)) {
				throw new RuntimeException('Text-Quarantaene konnte nicht angelegt werden: ' . $db->connection->error);
			}

			$allowed = array();
			foreach (array_merge(self::_currentPackRows(), self::_loadCustomOverridesFile()) as $row) {
				if (isset($row['aktion'], $row['nachricht'])
						&& (string) $row['aktion'] === 'Torschuss_daneben_nach_Abpraller') {
					$allowed[self::_messageKey($row['aktion'], $row['nachricht'])] = true;
				}
			}
			$ids = array();
			$seenAllowed = array();
			$result = $db->connection->query(
				"SELECT `id`,`aktion`,`nachricht` FROM `spiel_text` "
				. "WHERE BINARY `aktion`='" . $action . "' ORDER BY `id` ASC"
			);
			while ($result && ($row = $result->fetch_array())) {
				$key = self::_messageKey($row['aktion'], $row['nachricht']);
				if (isset($allowed[$key]) && !isset($seenAllowed[$key])) {
					$seenAllowed[$key] = true;
					continue;
				}
				$ids[] = (int) $row['id'];
			}
			if ($result) {
				$result->free();
			}
			foreach (array_chunk($ids, 500) as $idChunk) {
				$idList = implode(',', array_map('intval', $idChunk));
				$now = time();
				$insertSql = "INSERT IGNORE INTO `spiel_text_repair_quarantine` "
					. "(`source_id`,`aktion`,`nachricht`,`competition_type`,`competition_phase`,`repair_reason`,`archived_at`) "
					. "SELECT `id`,`aktion`,`nachricht`,COALESCE(`competition_type`,'all'),"
					. "COALESCE(`competition_phase`,'all'),'legacy_abpraller_import'," . $now . " "
					. "FROM `spiel_text` WHERE `id` IN (" . $idList . ")";
				if (!$db->connection->query($insertSql)) {
					throw new RuntimeException('Fehlzugeordnete Texte konnten nicht gesichert werden: ' . $db->connection->error);
				}
				if (!$db->connection->query("DELETE FROM `spiel_text` WHERE `id` IN (" . $idList . ")")) {
					throw new RuntimeException('Gesicherte Fehltexte konnten nicht deaktiviert werden: ' . $db->connection->error);
				}
				$quarantined += max(0, (int) $db->connection->affected_rows);
			}
		}

		$sql = "DELETE DUP FROM `spiel_text` DUP INNER JOIN ("
            . "SELECT MIN(`id`) AS `keep_id`, `nachricht` FROM `spiel_text` "
            . "WHERE BINARY `aktion`='" . $action . "' AND `nachricht` IS NOT NULL GROUP BY `nachricht` HAVING COUNT(*) > 1"
            . ") KEEP ON KEEP.`nachricht`=DUP.`nachricht` AND DUP.`id`>KEEP.`keep_id` "
            . "WHERE BINARY DUP.`aktion`='" . $action . "'";
        if (!$db->connection->query($sql)) {
			throw new RuntimeException('Doppelte Abpraller-Texte konnten nicht bereinigt werden: ' . $db->connection->error);
		}
		$removedDuplicates = max(0, (int) $db->connection->affected_rows);

		self::migrateBundledTexts($db);
		return array(
			'quarantined' => $quarantined,
			'removed_duplicates' => $removedDuplicates
		);
	}

	/**
	 * Idempotent: erweitert Tabellen-Spalten, legt fehlende aktion-Zeilen an.
	 */
	public static function ensureBundledTexts(DbConnection $db) {
		if (!$db || !$db->connection || self::$_ran) {
			return;
		}
		self::$_ran = true;
		self::_ensureActiveColumn($db);
		if (self::_isCurrentTextPackInstalled($db)) {
			return;
		}
		self::migrateBundledTexts($db);
	}

	public static function repairTraceSpecificTexts(DbConnection $db) {
		if (!$db || !$db->connection) {
			return;
		}
		self::_ensureActiveColumn($db);
		self::_replaceMessageFragment($db, '{team1}', '{ma1}');
		self::_replaceMessageFragment(
			$db,
			'Eine hohe Hereingabe erreicht den Strafraum.',
			'Nach einer nicht sauber geklärten hohen Hereingabe entsteht Gefahr im Strafraum.'
		);
		self::_replaceMessageFragment(
			$db,
			'Tor nach VAR, wobei {sp1} das Tor erzielt. In jedem Text wird die Überprüfung des VAR beschrieben, die zu dem Ergebnis',
			'Der Treffer von {sp1} wird per VAR überprüft. Nach der Videoanalyse bleibt die Entscheidung bestehen: kein Abseits, kein Foul im Aufbau - das Tor zählt.'
		);
		$result = $db->connection->query(
			"SELECT `id`,`aktion`,`nachricht` FROM `spiel_text` WHERE `active`=1"
		);
		while ($result && ($row = $result->fetch_array())) {
		$message = self::_repairTraceSpecificMessageText(
			(string) $row['aktion'],
			(string) $row['nachricht'],
			(int) $row['id']
		);
			if ($message === trim((string) $row['nachricht'])) {
				continue;
			}
			$db->queryUpdate(
				array('nachricht' => $message),
				'spiel_text',
				'id = %d',
				array((int) $row['id'])
			);
		}
		if ($result) {
			$result->free();
		}
	}

	public static function repairEditorialFillerTexts(DbConnection $db) {
		if (!$db || !$db->connection) {
			return;
		}
		self::_ensureActiveColumn($db);
		$result = $db->connection->query(
			"SELECT `id`,`aktion`,`nachricht` FROM `spiel_text` WHERE `active`=1"
		);
		while ($result && ($row = $result->fetch_array())) {
			$message = self::_removeEditorialFiller(
				(string) $row['aktion'],
				(string) $row['nachricht']
			);
			if ($message === trim((string) $row['nachricht'])) {
				continue;
			}
			$db->queryUpdate(
				array('nachricht' => $message),
				'spiel_text',
				'id = %d',
				array((int) $row['id'])
			);
		}
		if ($result) {
			$result->free();
		}
	}

	public static function repairSelectionQualityTexts(DbConnection $db) {
		if (!$db || !$db->connection) {
			return;
		}
		$obsolete = array(
			'{sp1} stößt den Angriff an, {sp2} übernimmt die nächste Aktion und bringt die Mannschaft weiter nach vorne.',
			'Über {sp1} und {sp2} wird der Angriff sauber aufgebaut.',
		);
		$actions = array(
			'Angriff_Abschluss_Daneben', 'Angriff_Abschluss_Gehalten',
			'Angriff_Abschluss_Geblockt', 'Angriff_Ballgewinn_Eingeleitet',
		);
		$actionSql = array();
		foreach ($actions as $action) {
			$actionSql[] = "'" . $db->connection->real_escape_string($action) . "'";
		}
		foreach ($obsolete as $message) {
			$messageSql = $db->connection->real_escape_string($message);
			$db->connection->query(
				"UPDATE `spiel_text` SET `active`=0 WHERE `aktion` IN (" . implode(',', $actionSql)
				. ") AND `nachricht`='" . $messageSql . "'"
			);
		}

		// Mehrere historische IDs können wortgleich sein. Nur die älteste aktive
		// Zeile bleibt auswählbar; Statistiken und alte Spielberichte bleiben erhalten.
		$db->connection->query(
			"UPDATE `spiel_text` newer INNER JOIN `spiel_text` older "
			. "ON older.`aktion`=newer.`aktion` AND older.`nachricht`=newer.`nachricht` "
			. "AND older.`competition_type`=newer.`competition_type` "
			. "AND older.`competition_phase`=newer.`competition_phase` "
			. "AND COALESCE(older.`context_hard`,'')=COALESCE(newer.`context_hard`,'') "
			. "AND COALESCE(older.`context_soft`,'')=COALESCE(newer.`context_soft`,'') "
			. "AND older.`active`=1 AND older.`id`<newer.`id` SET newer.`active`=0 "
			. "WHERE newer.`active`=1"
		);
	}

	private static function _replaceMessageFragment(DbConnection $db, $search, $replace) {
		$searchSql = $db->connection->real_escape_string((string) $search);
		$replaceSql = $db->connection->real_escape_string((string) $replace);
		$db->connection->query(
			"UPDATE `spiel_text` SET `nachricht`=REPLACE(`nachricht`,'" . $searchSql . "','" . $replaceSql . "') "
			. "WHERE `active`=1 AND `nachricht` LIKE '%" . $searchSql . "%'"
		);
	}

	private static function _preservedLegacyActions() {
		return array(
			'Taktikaenderung', 'Torschuss_daneben',
			'Einwurf_Zweikampf_gewonnen', 'Einwurf_Sicher', 'Einwurf_Zweikampf_verloren',
			'Einwurf_Lang', 'Einwurf_Schnell', 'Einwurf_schnell', 'Einwurf_Ballverlust',
			'Angriff_Tor_Kombination', 'Angriff_Ballgewinn_Eingeleitet',
			'Torwart_Ball_abgelaufen', 'Wetter', 'Angriff_Abschluss_Daneben',
			'Angriff_Abschluss_Gehalten', 'Tor_Einwurf', 'Torwart_Klaerung',
			'pressing_interception', 'Torwart_Auslaufen',
			'Elfmeterschiessen_Treffer', 'Elfmeterschiessen_Verschossen'
		);
	}

	public static function ensureActiveColumn(DbConnection $db) {
		self::_ensureActiveColumn($db);
	}

	private static function _ensureActiveColumn(DbConnection $db) {
		$result = @$db->connection->query("SHOW COLUMNS FROM `spiel_text` LIKE 'active'");
		$exists = $result && $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		if (!$exists && !$db->connection->query(
			"ALTER TABLE `spiel_text` ADD COLUMN `active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `competition_phase`"
		)) {
			throw new RuntimeException('Liveticker-Aktivspalte konnte nicht angelegt werden: ' . $db->connection->error);
		}

		$indexResult = $db->connection->query(
			"SHOW INDEX FROM `spiel_text` WHERE `Key_name` = 'idx_spiel_text_active_aktion'"
		);
		$indexExists = $indexResult && $indexResult->num_rows > 0;
		if ($indexResult) {
			$indexResult->free();
		}
		if ($indexExists) {
			return;
		}

		try {
			$indexCreated = $db->connection->query(
				"ALTER TABLE `spiel_text` ADD KEY `idx_spiel_text_active_aktion` (`active`,`aktion`)"
			);
		} catch (Throwable $error) {
			if ((int) $error->getCode() === 1061
					|| stripos($error->getMessage(), 'Duplicate key name') !== false) {
				return;
			}
			throw $error;
		}
		if (!$indexCreated) {
			throw new RuntimeException('Liveticker-Aktionsindex konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}

	private static function _insertCustomOverrideRows(DbConnection $db) {
		$knownMessages = self::_fetchMessageKeys($db);
		$pendingRows = array();
		foreach (self::_loadCustomOverridesFile() as $row) {
			if (empty($row['aktion']) || !isset($row['nachricht'])) {
				continue;
			}
			$messageKey = self::_messageKey($row['aktion'], $row['nachricht']);
			if (isset($knownMessages[$messageKey])) {
				continue;
			}
			$pendingRows[] = $row;
			$knownMessages[$messageKey] = true;
		}
		self::_insertRows($db, $pendingRows);
	}

	/**
	 * Korrigiert bekannte Aktionsnamen früherer Dateiimporte. Diese Aliase
	 * waren syntaktisch gültig, werden vom Simulator aber nie angefordert.
	 * Die Bereinigung ist idempotent und bewahrt Nachricht sowie ID.
	 */
	private static function _normalizeLegacyActionAliases(DbConnection $db) {
		$aliases = array(
			'Elfmeter_getroffen' => 'Elfmeter_erfolg',
			'Tor_nach_Einwurf' => 'Tor_Einwurf',
			'Tor_abwehrfehler' => 'Tor_Fehlpass_Abwehr',
			'Tor_konter' => 'Tor_Konter',
			'Tor_torwartfehler' => 'Tor_TW_Fehler',
			'Tor_eigene_hälfte' => 'Tor_eigene_Haelfte',
			'Tor_distanz_haltbar' => 'Tor_Distanz_haltbar',
			'Tor_distanz_unhaltbar' => 'Tor_Distanz_unhaltbar',
			'Tor_elfmeter_var' => 'Elfmeter_erfolg_VAR',
			'Tor_elfmeter_vorteil' => 'Elfmeter_erfolg_nach_Vorteil',
			'Tor_freistoss_vorteil' => 'Freistoss_Tor_nach_Vorteil',
			'Tor_nach_Abpraller' => 'Tor_Abpraller',
			'Tor_nach_Lupfer' => 'Tor_Lupfer',
			'Tor_nach_Spielsituation' => 'Tor_Spielsituation',
			'Tor_nach_Trick' => 'Tor_Trick',
			'Tor_nach_VAR' => 'Tor_VAR',
			'Tor_Torlinie' => 'Tor_Torlinientechnik',
			'Torschuss_auf_Tor_geklärt' => 'Torschuss_auf_Tor_Linie_geklaert',
			'Torschuss_geblockt_Aluminium' => 'Torschuss_kein_Tor_Block',
			'Torschuss_torlinie_kein_Tor' => 'Torschuss_kein_Tor_Torlinientechnik',
			'Torschuss_daneben_nach_Abpraller' => 'Torschuss_daneben_Abpraller',
			'Torschuss_daneben_Elfmeter' => 'Elfmeter_verschossen_Anlauf',
			'Torschuss_daneben_nolook' => 'Torschuss_daneben_Spezialabschluss',
			'Torschuss_daneben_Fehler' => 'Torschuss_daneben_nach_Fehler_TW_Abwehr',
			'Pass_daneben_kombi' => 'Pass_daneben_Kombination',
			'Pass_daneben_trick' => 'Pass_daneben_Trick',
			'Kein_Tor_Elfmeter_Vorteil' => 'Elfmeter_kein_Tor_nach_Vorteil',
			'Kein_Tor_Freistoss_Vorteil' => 'Freistoss_kein_Tor_nach_Vorteil',
			'Kein_Tor_Ballverlagerung' => 'Torschuss_daneben_nach_Ballverlagerung',
			'Kein_Tor_Elfmeter_VAR' => 'Elfmeter_VAR_kein_Tor',
			'Kein_Tor_Elfeter_VAR_Handspiel' => 'Elfmeter_kein_Tor_VAR_Hand',
			'Kein_Tor_Kombination' => 'Torschuss_daneben_Kombinationsfussball'
		);
		foreach ($aliases as $legacy => $canonical) {
			$legacySql = $db->connection->real_escape_string($legacy);
			$canonicalSql = $db->connection->real_escape_string($canonical);
			$db->connection->query(
				"UPDATE `spiel_text` SET `aktion`='" . $canonicalSql
				. "' WHERE BINARY `aktion`='" . $legacySql . "'"
			);
		}
	}

	private static function _removePollutedShootoutTexts(DbConnection $db) {
		$actions = array('Elfmeterschiessen_Treffer', 'Elfmeterschiessen_Verschossen');
		$needles = array(
			'VAR',
			'{team1}',
			'Vorlage',
			'Elfmeter für',
			'Handspiel',
			'Foul',
			'Schiedsrichter zeigt auf den Punkt'
		);
		foreach ($actions as $action) {
			foreach ($needles as $needle) {
				$actionSql = $db->connection->real_escape_string($action);
				$needleSql = $db->connection->real_escape_string('%' . $needle . '%');
				$db->connection->query(
					"DELETE FROM `spiel_text` WHERE BINARY `aktion`='" . $actionSql
					. "' AND `nachricht` LIKE '" . $needleSql . "'"
				);
			}
		}
	}

	private static function _copyFallbackRowsForMissingWeightedActions(DbConnection $db) {
		$serviceFile = __DIR__ . DIRECTORY_SEPARATOR . 'MatchTickerVariantService.class.php';
		if (!class_exists('MatchTickerVariantService', false) && is_file($serviceFile)) {
			require_once $serviceFile;
		}
		if (!class_exists('MatchTickerVariantService')) {
			return;
		}
		if (class_exists('CompetitionContextService')) {
			CompetitionContextService::ensureSpielTextContextColumns($db);
		}
		self::_widenSpielTextColumns($db);
		$counts = self::_fetchAktionCounts($db);
		$knownMessages = self::_fetchMessageKeys($db);
		$pendingRows = array();
		foreach (MatchTickerVariantService::getAllActionCodesForAdmin() as $code) {
			$code = trim((string) $code);
			if ($code === '' || !empty($counts[$code])) {
				continue;
			}
			$sourceRows = array();
			foreach (MatchTickerVariantService::fallbackActionTypes($code) as $fallbackCode) {
				$fallbackCode = trim((string) $fallbackCode);
				if ($fallbackCode === '' || empty($counts[$fallbackCode])) {
					continue;
				}
				$sourceRows = self::_fetchRowsForAction($db, $fallbackCode);
				if (count($sourceRows)) {
					break;
				}
			}
			if (!count($sourceRows)) {
				$sourceRows = array(array('nachricht' => self::_genericNachrichtForCode($code)));
			}
			foreach ($sourceRows as $sourceRow) {
				$message = isset($sourceRow['nachricht']) ? (string) $sourceRow['nachricht'] : '';
				if ($message === '') {
					continue;
				}
				$messageKey = self::_messageKey($code, $message);
				if (isset($knownMessages[$messageKey])) {
					continue;
				}
				$pendingRows[] = array('aktion' => $code, 'nachricht' => $message);
				$knownMessages[$messageKey] = true;
			}
			if (count($sourceRows)) {
				$counts[$code] = count($sourceRows);
			}
		}
		self::_insertRows($db, $pendingRows);
	}

	/**
	 * Ein Eintrag im vorhandenen Migrationsjournal ist der belastbare
	 * Versionsmarker. Drei einzelne Beispieltexte waren dafür zu schwach:
	 * Teilimporte konnten dadurch fälschlich als vollständiges Paket gelten.
	 */
	private static function _isCurrentTextPackInstalled(DbConnection $db) {
		if (self::_migrationRepositoryAvailable($db)) {
			$id = $db->connection->real_escape_string(self::TEXT_PACK_MIGRATION_ID);
			$result = @$db->connection->query(
				"SELECT `migration_id` FROM `core_database_migration` "
				. "WHERE `migration_id`='" . $id . "' AND `status`='applied' LIMIT 1"
			);
			$installed = $result && $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			return $installed;
		}
		// Kompatibilitätsfallback für ältere Installationen ohne Journal:
		// Nur die vollständige Abdeckung aller Paketzeilen gilt als installiert.
		return self::_allCurrentPackRowsExist($db);
	}

	private static function _migrationRepositoryAvailable(DbConnection $db) {
		$result = @$db->connection->query("SHOW TABLES LIKE 'core_database_migration'");
		$available = $result && $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		return $available;
	}

	private static function _currentPackRows() {
		// V20 is the single canonical source. Do not merge the superseded
		// partial packs; their flat structure is already unified in V20.
		return self::_loadDataRows('liveticker_blueprint_v20_20261002.php');
	}

	private static function _adaptEditorialRows(array $rows) {
		foreach ($rows as $index => &$row) {
			$variantGroup = (string) ($row['variant_group'] ?? '');
			if (strpos($variantGroup, '_topup_') !== false) {
				$row['nachricht'] = self::_editorialObservationText(
					(string) ($row['aktion'] ?? ''),
					$variantGroup,
					(string) ($row['nachricht'] ?? '')
				);
				$row['selection_weight'] = min(8, max(1, (int) ($row['selection_weight'] ?? 100)));
			}
			$row['nachricht'] = self::_removeEditorialFiller(
				(string) ($row['aktion'] ?? ''),
				(string) ($row['nachricht'] ?? '')
			);
			$row['nachricht'] = self::_repairTraceSpecificMessageText(
				(string) ($row['aktion'] ?? ''),
				(string) ($row['nachricht'] ?? ''),
				(int) $index
			);
		}
		unset($row);
		return $rows;
	}

	private static function _loadDataRows($filename) {
		$files = array();
		if (defined('BASE_FOLDER')) {
			$files[] = rtrim((string) BASE_FOLDER, '/\\') . DIRECTORY_SEPARATOR
				. 'install' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . $filename;
		}
		$root = dirname(dirname(__DIR__));
		$files[] = $root . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'data'
			. DIRECTORY_SEPARATOR . $filename;
		// Deployment-Fallback direkt neben dem Seeder. Dadurch bleibt das
		// Paket auch erreichbar, wenn BASE_FOLDER auf ein übergeordnetes
		// Verzeichnis zeigt oder der Installationsordner separat behandelt wird.
		$files[] = __DIR__ . DIRECTORY_SEPARATOR . $filename;

		foreach (array_values(array_unique($files)) as $file) {
			if (!is_file($file) || !is_readable($file)) {
				continue;
			}
			$rows = include $file;
			if (is_array($rows) && count($rows)) {
				return $rows;
			}
		}
		return array();
	}

	private static function _adaptSceneRows(array $rows) {
		$prefix = 'Die Szene entwickelt sich zunächst kontrolliert. ';
		$oldTails = array(
			'Danach kann sich das Spiel neu ordnen.',
			'Am Spielstand ändert sich dadurch zunächst nichts.',
			'Die nächste Aktion muss nun aus dieser Situation entstehen.',
			'Beide Teams reagieren sofort auf den Ausgang der Szene.',
			'Der Liveticker hält damit genau den tatsächlichen Ablauf fest.',
			'Die Partie läuft anschließend ohne künstlich erzwungene Folgeaktion weiter.',
			'So bleibt die Szene logisch an den vorherigen Spielzug gebunden.',
			'Die Mannschaften passen ihre Positionen unmittelbar an.',
			'Aus dieser Aktion kann nun eine neue Phase entstehen.',
			'Der Ablauf bleibt damit klar und nachvollziehbar.',
		);
		foreach ($rows as &$row) {
			$action = (string) ($row['aktion'] ?? '');
			$message = isset($row['nachricht']) ? trim((string) $row['nachricht']) : '';
			if (strpos($message, $prefix) === 0) {
				$message = substr($message, strlen($prefix));
			}
			foreach ($oldTails as $oldTail) {
				$tailOffset = strlen($message) - strlen($oldTail);
				if ($tailOffset >= 0 && substr($message, $tailOffset) === $oldTail) {
					$message = rtrim(substr($message, 0, $tailOffset));
					break;
				}
			}
			// Im gelieferten Szenenpaket wurde sp2 teils gleichzeitig als
			// Zielspieler, Verteidiger und Keeper benutzt. Die Engine liefert
			// diese Rollen stabil als sp2 (Ziel), sp3 (Verteidiger), sp4 (TW).
			if (in_array($action, array(
				'Ecke_Gefangen', 'Ecke_Herausgefaustet',
				'Freistoss_Hereingabe_Gefangen', 'Freistoss_Hereingabe_Herausgefaustet',
				'Flanke_Gefangen', 'Flanke_Herausgefaustet',
			), true)) {
				$message = str_replace('{sp2}', '{sp4}', $message);
			} elseif (in_array($action, array(
				'Ecke_Geklaert', 'Ecke_Abgefangen',
				'Freistoss_Hereingabe_Geklaert', 'Freistoss_Hereingabe_Abgefangen',
				'Flanke_Geklaert', 'Flanke_Abgefangen',
			), true)) {
				$message = str_replace('{sp2}', '{sp3}', $message);
			}
			$message = str_replace('. Der stand ', '. Er stand ', $message);
			$row['nachricht'] = self::_removeEditorialFiller($action, $message);
		}
		unset($row);

		return $rows;
	}

	private static function _treatmentRows() {
		$definitions = array(
			'foul' => array(
				'{sp1} bleibt nach dem Zweikampf kurz liegen. Die Betreuer kommen auf den Platz, nach einer kurzen Behandlung kann der Spieler aber weitermachen.',
				'Der Kontakt hat {sp1} sichtbar zugesetzt. Das Spiel ist kurz unterbrochen, anschließend steht der Spieler wieder bereit.',
				'{sp1} muss nach dem Foul behandelt werden. Es sieht zunächst schmerzhaft aus, ein Wechsel ist jedoch nicht nötig.',
				'Kurze Sorge um {sp1}: Nach dem Zusammenprall braucht der Spieler medizinische Hilfe, kehrt danach aber ins Spiel zurück.',
				'Die Partie ruht, weil {sp1} nach dem Zweikampf behandelt wird. Wenig später gibt der Spieler Entwarnung.',
				'{sp1} hat beim Kontakt etwas abbekommen. Nach einer kurzen Pause kann es ohne Auswechslung weitergehen.',
				'Das medizinische Team kümmert sich um {sp1}. Der Spieler schüttelt den Treffer ab und setzt die Partie fort.',
				'Nach dem Foul sitzt {sp1} kurz auf dem Rasen. Die Behandlung hilft, der Spieler kann weitermachen.',
				'{sp1} wird nach dem harten Kontakt kurz untersucht. Es bleibt bei einer Behandlungspause.',
				'Der Zweikampf hinterlässt Spuren bei {sp1}. Nach kurzer Versorgung geht es für den Spieler weiter.',
			),
			'sprint' => array(
				'{sp1} bricht den Sprint ab und greift sich kurz an den Muskel. Nach einer Behandlungspause kann der Spieler weitermachen.',
				'Beim Antritt verspürt {sp1} offenbar einen kurzen Schmerz. Die Betreuer prüfen die Situation, ein Wechsel ist nicht nötig.',
				'{sp1} bleibt ohne Gegnereinwirkung stehen. Nach kurzer medizinischer Kontrolle setzt der Spieler die Partie fort.',
				'Der intensive Lauf kostet {sp1} sichtbar Kraft. Eine kurze Behandlung genügt, danach geht es weiter.',
				'Kurze Unterbrechung nach einem Sprint von {sp1}. Der Spieler wird versorgt und kehrt zurück.',
				'{sp1} signalisiert nach dem Lauf Beschwerden. Die Behandlung bleibt vorsorglich, der Spieler kann weitermachen.',
				'Beim Tempowechsel muss {sp1} kurz abbrechen. Nach der Kontrolle gibt es Entwarnung.',
				'{sp1} dehnt den betroffenen Muskel am Spielfeldrand. Wenig später läuft die Partie mit ihm weiter.',
				'Die Belastung war für {sp1} in diesem Moment hoch. Eine kurze Pause reicht aus.',
				'{sp1} braucht nach dem Sprint einen Moment und wird behandelt. Eine Auswechslung ist nicht erforderlich.',
			),
			'shot' => array(
				'{sp1} kommt beim Abschluss unglücklich auf und bleibt kurz liegen. Nach der Behandlung kann der Spieler weitermachen.',
				'Der Schussversuch endet für {sp1} mit einer kurzen Behandlungspause. Ein Wechsel ist nicht nötig.',
				'{sp1} verdreht sich beim Abschluss leicht. Die Betreuer sind schnell da und geben anschließend Entwarnung.',
				'Nach dem Schuss hält sich {sp1} kurz das Bein. Wenig später geht es für den Spieler weiter.',
				'Die Bewegung beim Abschluss war unangenehm für {sp1}. Nach kurzer Versorgung setzt der Spieler die Partie fort.',
				'{sp1} braucht nach dem Abschluss medizinische Hilfe, kann das Spiel aber fortsetzen.',
				'Kurze Unterbrechung: {sp1} wird nach dem Schussversuch behandelt und kehrt anschließend zurück.',
				'{sp1} landet beim Abschluss unsauber. Die Untersuchung bleibt ohne ernsten Befund.',
				'Der Abschluss kostet {sp1} einen schmerzhaften Moment. Eine kurze Behandlung genügt.',
				'Nach der Schussbewegung muss {sp1} kurz versorgt werden. Der Spieler kann weitermachen.',
			),
			'cross' => array(
				'{sp1} rutscht bei der Flanke weg und bleibt kurz liegen. Nach der Behandlung kann der Spieler weitermachen.',
				'Die Hereingabe endet für {sp1} mit einer unglücklichen Bewegung. Eine kurze Pause reicht aus.',
				'{sp1} kommt nach dem Flankenversuch schlecht auf. Die Betreuer geben wenig später Entwarnung.',
				'Beim Schwung zur Flanke verspürt {sp1} offenbar Schmerzen. Nach kurzer Behandlung geht es weiter.',
				'Kurze Unterbrechung nach der Hereingabe von {sp1}. Ein Wechsel ist nicht erforderlich.',
				'{sp1} wird nach dem Flankenversuch am Spielfeldrand behandelt und kehrt anschließend zurück.',
				'Die Bewegung bei der Hereingabe war für {sp1} unangenehm. Die Partie läuft nach kurzer Pause weiter.',
				'{sp1} verliert bei der Flanke das Gleichgewicht. Die medizinische Kontrolle ergibt keinen Grund für einen Wechsel.',
				'Nach der Hereingabe muss {sp1} kurz versorgt werden. Danach ist der Spieler wieder einsatzbereit.',
				'{sp1} braucht nach dem Flankenversuch einen Moment. Eine kurze Behandlung genügt.',
			),
			'pass' => array(
				'{sp1} vertritt sich beim Abspiel und bleibt kurz stehen. Nach einer Behandlungspause kann der Spieler weitermachen.',
				'Der Pass ist gespielt, doch {sp1} signalisiert anschließend Beschwerden. Ein Wechsel ist nicht nötig.',
				'{sp1} kommt bei der Passbewegung unglücklich auf. Die Betreuer prüfen die Situation und geben Entwarnung.',
				'Kurze Unterbrechung nach dem Zuspiel von {sp1}. Der Spieler wird behandelt und setzt die Partie fort.',
				'{sp1} muss nach dem Abspiel kurz versorgt werden. Es bleibt bei einer Behandlungspause.',
				'Die Bewegung beim Pass bereitet {sp1} Probleme. Wenig später kann der Spieler weitermachen.',
				'{sp1} greift sich nach dem Zuspiel kurz an das Bein. Die medizinische Kontrolle bleibt ohne ernsten Befund.',
				'Nach dem Pass setzt sich {sp1} kurz auf den Rasen. Eine kurze Behandlung reicht aus.',
				'{sp1} braucht nach dem Abspiel einen Moment. Die Partie wird anschließend mit dem Spieler fortgesetzt.',
				'Das Zuspiel endet für {sp1} mit einer kurzen Behandlungspause, aber ohne Auswechslung.',
			),
		);
		$rows = array();
		foreach ($definitions as $cause => $messages) {
			foreach ($messages as $index => $message) {
				$rows[] = array(
					'aktion' => 'Behandlungspause',
					'nachricht' => $message,
					'context_hard' => json_encode(array('treatment_cause' => $cause)),
					'context_soft' => '',
					'variant_group' => 'behandlung_' . $cause . '_' . (int) floor($index / 5),
					'length_type' => 'medium',
					'intensity' => 'normal',
					'selection_weight' => 100,
					'context_version' => 1,
				);
			}
		}
		return $rows;
	}

	private static function _adaptContextSafeRows(array $rows) {
		$penaltyTails = array(
			'Der Schütze bleibt trotz der Unterbrechung konzentriert.',
			'Der Torwart entscheidet sich für eine Ecke, erreicht den Ball aber nicht.',
			'Die Ausführung ist ruhig, kontrolliert und regelkonform.',
			'Der Strafstoß entscheidet ausschließlich das Duell zwischen Schütze und Torwart.',
			'Der Ball liegt im Netz, die Elfmeterentscheidung ist damit abgeschlossen.',
		);
		$varNoGoalTails = array(
			'Der Spielstand bleibt nach der Korrektur unverändert.',
			'Der kurze Jubel endet, sobald die endgültige Entscheidung angezeigt wird.',
			'Die Partie wird ohne Treffer fortgesetzt.',
			'Die Videoentscheidung nimmt den vermeintlichen Treffer eindeutig zurück.',
			'Nach der Prüfung zählt allein die korrigierte Feldentscheidung.',
		);
		$goalTails = array(
			'Der Abschluss beendet den Spielzug konsequent.',
			'Die Chance wird ohne weiteren Kontakt genutzt.',
			'Der Torwart kann den platzierten Abschluss nicht mehr erreichen.',
			'Die vorbereitete Aktion wird sauber zu Ende gespielt.',
			'Der Treffer ist die direkte Folge dieses Angriffs.',
		);
		$noGoalTails = array(
			'Der Torwart verhindert den Treffer mit einer sicheren Parade.',
			'Der Versuch ist gefährlich, bleibt aber ohne Tor.',
			'Die Defensive übersteht diese Abschlussaktion.',
			'Der Abschluss bringt diesmal keine Änderung des Spielstands.',
			'Der Keeper entscheidet das Duell für sich.',
		);
		foreach ($rows as $index => &$row) {
			$action = (string) ($row['aktion'] ?? '');
			$message = trim((string) ($row['nachricht'] ?? ''));
			if ($action === 'Tor_mit_vorlage' && preg_match('/^Tor nach Vorlage[.!]?$/iu', $message)) {
				$message = '{sp2} erkennt den Laufweg von {sp1} und spielt den Ball im richtigen Moment. '
					. '{sp1} nimmt die Vorlage auf und schließt gegen {sp3} sicher zum Tor ab.';
			}
			if ($action === 'Tor_Kopfball'
					&& !preg_match('/\b(Flanke|Hereingabe|Ecke|Freisto(?:ß|ss)|hohe[nr]? Ball)\b/iu', $message)) {
				$message = 'Nach einer nicht sauber geklärten hohen Hereingabe entsteht Gefahr im Strafraum. ' . $message;
			}
			if ($action === 'Elfmeter_erfolg_VAR') {
				$message = str_replace(
					array(
						'Nach der VAR-Überprüfung bleibt die Elfmeterentscheidung bestehen.',
						'VAR geprüft, Elfmeter bestätigt',
					),
					array(
						'Nach der VAR-Überprüfung wird auf Elfmeter entschieden.',
						'VAR geprüft, Elfmeter gegeben',
					),
					$message
				);
			}
			$replacementTail = $goalTails[$index % count($goalTails)];
			if (preg_match('/(?:kein_Tor|daneben|Torschuss)/i', $action)) {
				$replacementTail = $noGoalTails[$index % count($noGoalTails)];
			} elseif (strpos($action, 'Elfmeter_') === 0) {
				$replacementTail = $penaltyTails[$index % count($penaltyTails)];
			} elseif ($action === 'Torschuss_auf_Tor_VAR_kein_Tor') {
				$replacementTail = $varNoGoalTails[$index % count($varNoGoalTails)];
			}
			$message = str_replace(
				array(
					'Die Aktion ist technisch anspruchsvoll und lässt der Defensive kaum Zeit, noch entscheidend einzugreifen.',
					'Der Schütze sucht sofort den Abschluss, verpasst jedoch die perfekte Ausführung.',
					'Eine Szene, die im Liveticker hängen bleibt: mutig ausgespielt, sauber abgeschlossen und erfolgreich beendet.',
				),
				array($replacementTail, $replacementTail, $replacementTail),
				$message
			);
			$message = preg_replace_callback(
				'/([.!?])\s+(jetzt|im entscheidenden Moment|die Defensive)/u',
				function ($match) { return $match[1] . ' ' . ucfirst($match[2]); },
				$message
			);
			$message = self::_repairTraceSpecificMessageText($action, $message, $index);
			$row['nachricht'] = self::_removeEditorialFiller(
				$action,
				trim(preg_replace('/\s+/u', ' ', $message))
			);
			$row = self::_ensureDirectionalContext($row);
		}
		unset($row);
		return $rows;
	}

	private static function _removeEditorialFiller($action, $message) {
		$message = trim((string) $message);
		$message = self::_editorialObservationText((string) $action, '', $message);
		$fillers = array(
			'Die Beteiligten reagieren sofort auf den Ausgang der Aktion.',
			'Danach ordnen sich beide Mannschaften neu.',
			'Danach ordnen sich beide Mannschaften wieder neu.',
			'Anschließend nimmt die Partie wieder ihren Lauf.',
			'Die Szene wird sofort wieder aufgenommen.',
			'Beide Teams stellen sich sofort auf die Fortsetzung ein.',
			'Danach geht das Geschehen in die nächste Phase über.',
			'Die Mannschaften formieren sich für den nächsten Spielzug neu.',
			'Anschließend wird die Partie aus dieser Situation fortgesetzt.',
			'Beide Seiten reagieren und nehmen ihre Positionen wieder ein.',
			'Danach läuft das Spiel ohne weitere Unterbrechung weiter.',
			'Die folgende Aktion schließt unmittelbar daran an.',
			'Nun richtet sich der Blick wieder auf den nächsten Spielzug.',
			'Der Liveticker hält damit genau den tatsächlichen Ablauf fest.',
			'So bleibt die Szene logisch an den vorherigen Spielzug gebunden.',
			'Der Ablauf bleibt damit klar und nachvollziehbar.',
			'Die Mannschaft findet Raum und bringt die Aktion in die gefährliche Zone.',
			'Die Szene entwickelt sich bis zur entscheidenden Aktion.',
			'Der Angriff kann nun mit Raum fortgesetzt werden.',
			'Der Moment ist vorbei, doch die Partie bleibt intensiv.',
			'Die Mannschaften stellen sich unmittelbar auf die neue Situation ein.',
			'Der Spielfluss wird anschließend wieder aufgenommen.',
			'Das Spiel nimmt danach wieder Tempo auf.',
			'Danach läuft das Spiel weiter.',
			'Die Aktion entwickelt sich schnell und wird vom Liveticker entsprechend festgehalten.',
			'Die Situation bleibt dabei klar nachvollziehbar.',
			'Eine kleine Szene, die im Verlauf der Partie dennoch Gewicht bekommt.',
			'Für einen kurzen Moment liegt die volle Aufmerksamkeit auf dieser Szene.',
			'Die Aktion passt zum bisherigen Verlauf der Partie.',
			'Für die Zuschauer ein aufregender Moment, während sich das Spiel entfaltet.',
		);
		$message = str_replace($fillers, '', $message);
		if ((string) $action === 'Sprintduell_Fluegel') {
			$message = str_replace(
				'Aus dem Flügelduell kann direkt eine Flanke oder ein Abbruch entstehen.',
				'{sp1} und {sp2} liefern sich an der Außenlinie ein offenes Laufduell.',
				$message
			);
		}
		$message = trim(preg_replace('/\s+/u', ' ', $message));
		$message = preg_replace('/\s+([,.!?;:])/u', '$1', $message);
		return trim($message);
	}

	private static function _repairTraceSpecificMessageText($action, $message, $variationSeed = 0) {
		$action = (string) $action;
		$message = trim((string) $message);
		$variationSeed = abs((int) $variationSeed);
		$message = str_replace('{team1}', '{ma1}', $message);
		$emptyAttackPhrases = array(
			'{sp1} stößt den Angriff an, {sp2} übernimmt die nächste Aktion und bringt die Mannschaft weiter nach vorne.',
			'Über {sp1} und {sp2} wird der Angriff sauber aufgebaut.',
		);
		if (in_array($message, $emptyAttackPhrases, true)
				&& in_array($action, array('Angriff_Abschluss_Daneben', 'Angriff_Abschluss_Gehalten', 'Angriff_Abschluss_Geblockt'), true)) {
			$attackTexts = self::_completeAttackOutcomeTexts($action);
			$message = $attackTexts[$variationSeed % count($attackTexts)];
		}
		if ($action === 'Angriff_Ballgewinn_Eingeleitet') {
			if (in_array($message, $emptyAttackPhrases, true)) {
				$ballWinTexts = self::_ballWinTexts();
				$message = $ballWinTexts[$variationSeed % count($ballWinTexts)];
			}
			$message = str_replace(
				'{sp1} stößt den Angriff an, {sp2} übernimmt die nächste Aktion und bringt die Mannschaft weiter nach vorne.',
				'{sp1} gewinnt den Ball und leitet sofort den nächsten Angriff ein. {sp2} kann den Ballverlust nicht mehr verhindern.',
				$message
			);
			$message = str_replace(
				array(
					'und leitet ohne Verzögerung den Gegenangriff über {sp3} ein.',
					'und spielt sofort auf {sp3} weiter. Der neue Angriff nimmt Tempo auf.',
					'Der Gewinner schaltet schnell um und bindet {sp3} in den nächsten Vorstoß ein.',
					'{sp3} bietet sich direkt für den ersten Pass an.',
					'{sp3} übernimmt den Ball und führt die Aktion fort.',
					'Über {sp1} und {sp2} wird der Angriff sauber aufgebaut.',
				),
				array(
					'und leitet ohne Verzögerung den Gegenangriff ein.',
					'und treibt den neuen Angriff sofort nach vorne.',
					'Der Ballgewinner schaltet schnell um und treibt den nächsten Vorstoß selbst an.',
					'Der nächste Angriff beginnt ohne Verzögerung.',
					'{sp1} leitet unmittelbar den nächsten Angriff ein.',
					'{sp1} erobert den Ball gegen {sp2} und schaltet sofort um.',
				),
				$message
			);
		}
		if ($action === 'Taktikaenderung'
				&& preg_match('/(?:steht im Mittelpunkt|nächste markante Szene|kreativ|innovativ|Umstellung|neue taktische Idee)/iu', $message)) {
			$variants = array(
				'{ma1} verändert die taktische Ausrichtung. Abstände und Laufwege werden für die nächste Spielphase neu angepasst.',
				'Taktischer Eingriff bei {ma1}: Die Mannschaft ordnet Aufbau, Pressing und Absicherung neu.',
				'{ma1} reagiert auf den bisherigen Spielverlauf und verändert die Aufgaben in mehreren Mannschaftsteilen.',
				'Neue taktische Vorgaben für {ma1}. Die Grundordnung bleibt in Bewegung, während Rollen und Risikoverteilung angepasst werden.',
				'{ma1} nimmt eine taktische Korrektur vor. Wie gut sie greift, werden die nächsten Minuten zeigen.',
				'{ma1} justiert den Matchplan. Die Mannschaft soll in der nächsten Phase andere Räume besetzen.',
				'Anpassung bei {ma1}: Pressinghöhe, Passwege und Absicherung werden neu aufeinander abgestimmt.',
				'{ma1} verändert die Risikoverteilung und gibt mehreren Positionen neue Aufgaben.',
				'Die Bank von {ma1} greift ein. Im Aufbau und gegen den Ball gelten ab jetzt veränderte Vorgaben.',
				'{ma1} reagiert taktisch, ohne den bisherigen Plan vollständig aufzugeben.',
				'Neue Ordnung bei {ma1}: Die Abstände zwischen den Mannschaftsteilen werden angepasst.',
				'{ma1} setzt einen neuen Schwerpunkt und verändert dafür Laufwege sowie Positionierung.',
				'Der Matchplan von {ma1} wird nachgeschärft. Die Wirkung muss sich nun auf dem Platz zeigen.',
				'{ma1} verschiebt die taktische Balance und geht die nächste Spielphase mit anderen Aufgaben an.',
				'Von der Seitenlinie kommen neue Vorgaben für {ma1}. Die Mannschaft sortiert sich entsprechend neu.',
			);
			$message = $variants[abs((int) crc32($message . '|' . $variationSeed)) % count($variants)];
		}
		$shotSavePrefix = '{sp1} bringt den Abschluss auf das Tor, doch der Keeper reagiert stark und hält den Ball. ';
		if ($action === 'Torschuss_kein_Tor_TW_haelt' && strpos($message, $shotSavePrefix) === 0) {
			$message = self::_ucfirstUtf8(substr($message, strlen($shotSavePrefix)));
		}
		$freeKickSavePrefix = '{sp1} bringt den Freistoß gefährlich auf das Tor, doch der Torwart reagiert und pariert den Ball. ';
		if ($action === 'Freistoss_daneben_TW_haelt' && strpos($message, $freeKickSavePrefix) === 0) {
			$message = preg_replace('/^freisto(?:ß|ss) für \{sp1\}:\s*/iu', '', substr($message, strlen($freeKickSavePrefix)));
			$message = self::_ucfirstUtf8($message);
		}
		$shotBlockPrefix = '{sp1} zieht ab, doch ein Verteidiger wirft sich in den Schuss und blockt den Abschluss. ';
		if ($action === 'Torschuss_kein_Tor_Block' && strpos($message, $shotBlockPrefix) === 0) {
			$message = self::_ucfirstUtf8(substr($message, strlen($shotBlockPrefix)));
		}
		if ($action === 'Torschuss_kein_Tor_Torlinientechnik'
				&& preg_match('/(?:über das Tor|drüber|daneben|vorbei)/iu', $message)) {
			$message = '{sp1} bringt den Ball gefährlich auf das Tor. {sp4} greift auf der Linie ein, '
				. 'die Torlinientechnik bestätigt jedoch: Der Ball war nicht vollständig hinter der Linie.';
		}
		if ($action === 'Tor_Torlinientechnik' && preg_match('/(?:knapp drüber|über das Tor|daneben)/iu', $message)) {
			$message = 'Der Ball springt von der Linie zurück, doch die Uhr des Schiedsrichters vibriert. '
				. 'Die Torlinientechnik bestätigt den Treffer von {sp1}.';
		}
		if (!preg_match('/^(?:Spielphase_|Halbzeit|Anpfiff|Schlusspfiff)/', $action)) {
			$message = preg_replace('/\{sp1\}\s+eröffnet die zweite Halbzeit direkt mit einem Fehlpass/iu', '{sp1} leistet sich im Aufbau einen Fehlpass', $message);
			$message = preg_replace('/Der Beginn der zweiten Halbzeit illustriert ein missratenes Passenspiel von\s+\{sp1\}/iu', 'Ein missratener Pass von {sp1}', $message);
			$message = preg_replace('/\bzu Beginn der zweiten Halbzeit\b/iu', 'in dieser Phase', $message);
		}
		$message = str_replace(
			'Eine hohe Hereingabe erreicht den Strafraum.',
			'Nach einer nicht sauber geklärten hohen Hereingabe entsteht Gefahr im Strafraum.',
			$message
		);
		$message = preg_replace(
			'/\{sp1\}\s+steigt zum Kopfball hoch und setzt den Ball mit der Stirn auf das Tor\.\s+\{sp1\}\s+bekommt die Möglichkeit und steigt hoch und köpft den Ball druckvoll und platziert ins Tor\./u',
			'{sp1} steigt hoch und köpft den Ball druckvoll und platziert ins Tor.',
			$message
		);
		$message = preg_replace(
			'/\{sp1\}\s+steigt zum Kopfball hoch und setzt den Ball mit der Stirn auf das Tor\.\s+jetzt geht es schnell:\s+\{sp1\}\s+steigt hoch und köpft den Ball druckvoll und platziert ins Tor, und der Ball landet hinter \{sp2\} im Netz\./iu',
			'{sp1} steigt hoch und köpft den Ball druckvoll und platziert ins Tor.',
			$message
		);
		$message = preg_replace(
			'/\{sp1\}\s+steigt zum Kopfball hoch und setzt den Ball mit der Stirn auf das Tor\.\s+im entscheidenden Moment fasst sich \{sp1\} ein Herz und steigt hoch und köpft den Ball druckvoll und platziert ins Tor\./iu',
			'{sp1} steigt hoch und köpft den Ball druckvoll und platziert ins Tor.',
			$message
		);
		$message = preg_replace(
			'/\{sp1\}\s+steigt zum Kopfball hoch und setzt den Ball mit der Stirn auf das Tor\.\s+die Defensive bekommt keinen Zugriff mehr auf \{sp1\}\. Der Angreifer steigt hoch und köpft den Ball druckvoll und platziert ins Tor und vollendet die Szene zum Tor\./iu',
			'Die Defensive bekommt keinen Zugriff mehr. {sp1} steigt hoch und köpft den Ball druckvoll und platziert ins Tor.',
			$message
		);
		$message = preg_replace('/\bvollendet\s+zum\s+\d+\s*:\s*\d+\b/iu', 'vollendet den Angriff zum Treffer', $message);
		$message = preg_replace('/\btrifft\s+zum\s+\d+\s*:\s*\d+\b/iu', 'trifft', $message);
		if ($action === 'Tor_VAR' && preg_match('/Tor nach VAR, wobei\s+\{?sp1\}?|In jedem Text wird die Überprüfung/iu', $message)) {
			return 'Der Treffer von {sp1} wird per VAR überprüft. Nach der Videoanalyse bleibt die Entscheidung bestehen: kein Abseits, kein Foul im Aufbau - das Tor zählt.';
		}
		return $message;
	}

	private static function _completeAttackOutcomeTexts($action) {
		$held = array(
			'{sp3} kommt nach einer flüssigen Kombination zum Abschluss. {sp4} steht richtig und hält sicher.',
			'Der Angriff öffnet den Weg für {sp3}, doch {sp4} liest die Situation früh und pariert.',
			'{sp3} erhält im letzten Drittel den Ball und zieht ab. {sp4} bekommt beide Hände hinter den Versuch.',
			'Die Passfolge endet bei {sp3} in Schussposition. {sp4} bleibt ruhig und nimmt den Ball auf.',
			'{sp3} sucht nach dem schnellen Aufbau den Abschluss, findet in {sp4} aber seinen Meister.',
			'Mehrere Pässe ziehen die Abwehr auseinander, ehe {sp3} schießt. {sp4} ist rechtzeitig unten.',
			'{sp3} löst sich im entscheidenden Moment und prüft {sp4}, der den Ball zur Seite abwehrt.',
			'Der Angriff wird bis in eine gute Schusszone ausgespielt. {sp3} schließt ab, {sp4} hält.',
			'{sp3} nimmt den Abschluss ohne lange Verzögerung. {sp4} reagiert aufmerksam und verhindert das Tor.',
			'Nach geduldigem Aufbau kommt {sp3} frei genug zum Schuss. {sp4} verkürzt den Winkel und pariert.',
			'{sp3} setzt den Schlusspunkt unter die Kombination, doch {sp4} fängt den platzierten Ball ab.',
			'Die Offensive findet {sp3} zwischen den Linien. Der folgende Abschluss ist für {sp4} eine sichere Beute.',
			'{sp3} zieht nach einer direkten Passfolge ab. {sp4} sieht den Ball früh und hält ihn fest.',
			'Ein schneller Angriff bringt {sp3} in Position. {sp4} bleibt lange stehen und wehrt den Schuss ab.',
			'{sp3} versucht es aus aussichtsreicher Lage, aber {sp4} reagiert mit einer kontrollierten Parade.',
			'Der letzte Pass erreicht {sp3}. Beim Abschluss ist {sp4} jedoch schon auf dem Weg in die richtige Ecke.',
			'{sp3} schließt den gut aufgebauten Angriff ab. {sp4} lenkt den Ball mit einer starken Reaktion weg.',
			'Die Kombination schafft Raum für {sp3}, doch {sp4} macht die kurze Ecke rechtzeitig zu.',
			'{sp3} nimmt den Ball sauber mit und schießt. {sp4} ist aufmerksam und hält den Versuch.',
			'Der Vorstoß endet mit dem Abschluss von {sp3}. {sp4} lässt sich davon nicht überraschen.',
		);
		$missed = array(
			'{sp3} kommt nach einer flüssigen Kombination zum Abschluss, setzt den Ball aber am Tor vorbei.',
			'Der Angriff öffnet den Weg für {sp3}. Beim Schuss fehlt jedoch die nötige Präzision.',
			'{sp3} erhält im letzten Drittel den Ball und zieht ab, verfehlt das Ziel aber knapp.',
			'Die Passfolge endet bei {sp3} in Schussposition. Der Versuch geht über das Tor.',
			'{sp3} sucht nach dem schnellen Aufbau den Abschluss und setzt den Ball neben den Pfosten.',
			'Mehrere Pässe ziehen die Abwehr auseinander, ehe {sp3} knapp vorbeischießt.',
			'{sp3} löst sich im entscheidenden Moment, bekommt den Abschluss aber nicht sauber aufs Tor.',
			'Der Angriff wird bis in eine gute Schusszone ausgespielt. {sp3} verzieht den letzten Versuch.',
			'{sp3} nimmt den Abschluss ohne lange Verzögerung, zielt dabei jedoch etwas zu hoch.',
			'Nach geduldigem Aufbau kommt {sp3} frei genug zum Schuss. Der Ball streicht am Tor vorbei.',
			'{sp3} setzt den Schlusspunkt unter die Kombination, trifft das Ziel diesmal aber nicht.',
			'Die Offensive findet {sp3} zwischen den Linien. Der folgende Abschluss geht neben das Tor.',
			'{sp3} zieht nach einer direkten Passfolge ab, setzt den Versuch jedoch über die Latte.',
			'Ein schneller Angriff bringt {sp3} in Position. Beim Abschluss rutscht der Ball am Pfosten vorbei.',
			'{sp3} versucht es aus aussichtsreicher Lage, verfehlt das Tor aber um einige Meter.',
			'Der letzte Pass erreicht {sp3}. Der Schütze trifft den Ball nicht sauber genug.',
			'{sp3} schließt den gut aufgebauten Angriff ab, kann den Ball aber nicht platzieren.',
			'Die Kombination schafft Raum für {sp3}, dessen Abschluss knapp am langen Eck vorbeigeht.',
			'{sp3} nimmt den Ball sauber mit und schießt, doch der Versuch senkt sich nicht rechtzeitig.',
			'Der Vorstoß endet mit dem Abschluss von {sp3}. Gefahr entsteht daraus diesmal nicht.',
		);
		$blocked = array(
			'{sp3} zieht nach einer schnellen Kombination ab, doch {sp4} wirft sich rechtzeitig in den Schuss.',
			'Der Angriff bringt {sp3} in Position. {sp4} liest den Abschluss und blockt entschlossen.',
			'{sp3} kommt im letzten Drittel zum Schuss, aber {sp4} steht genau in der Flugbahn.',
			'Die Passfolge öffnet kurz den Raum für {sp3}. {sp4} schließt ihn mit einem starken Block.',
			'{sp3} nimmt den Abschluss direkt, doch {sp4} bekommt im letzten Moment ein Bein dazwischen.',
			'Nach dem schnellen Vorstoß zieht {sp3} ab. {sp4} verhindert mit vollem Einsatz den Weg zum Tor.',
		);
		if ($action === 'Angriff_Abschluss_Gehalten') return $held;
		if ($action === 'Angriff_Abschluss_Geblockt') return $blocked;
		return $missed;
	}

	private static function _ballWinTexts() {
		return array(
			'{sp1} gewinnt den Ball gegen {sp2} und leitet sofort den nächsten Angriff ein.',
			'{sp1} liest die Aktion von {sp2}, geht dazwischen und schaltet ohne Verzögerung um.',
			'Ballgewinn für {sp1}: {sp2} verliert das Duell und die Spielrichtung dreht sich sofort.',
			'{sp1} setzt {sp2} unter Druck, erobert den Ball und treibt den neuen Vorstoß an.',
			'{sp1} kommt vor {sp2} an den Ball. Aus der Eroberung entsteht unmittelbar ein neuer Angriff.',
			'{sp2} findet keinen Weg aus dem Druck von {sp1}. Der Ball wechselt den Besitzer und es geht nach vorne.',
			'{sp1} entscheidet das Duell gegen {sp2} und nutzt den Moment für schnelles Umschalten.',
			'Aufmerksam von {sp1}: Der Ballgewinn gegen {sp2} öffnet direkt den nächsten Vorstoß.',
			'{sp1} stellt den Passweg zu, nimmt {sp2} den Ball ab und beschleunigt das Spiel.',
			'Der Zweikampf kippt zugunsten von {sp1}. {sp2} verliert den Ball und muss sofort hinterherlaufen.',
			'{sp1} setzt im richtigen Augenblick nach und gewinnt den Ball von {sp2}. Der Angriff beginnt aus der Eroberung.',
			'{sp2} wird von {sp1} sauber vom Ball getrennt. Ohne Umweg startet der nächste Vorstoß.',
			'{sp1} antizipiert die Aktion, erobert den Ball gegen {sp2} und bringt Tempo in den Gegenangriff.',
			'Der Zugriff von {sp1} sitzt. {sp2} verliert den Ball und die Mannschaft schaltet geschlossen um.',
			'{sp1} bleibt im Duell gegen {sp2} stabil, gewinnt den Ball und trägt ihn sofort nach vorne.',
		);
	}

	private static function _ucfirstUtf8($value) {
		$value = trim((string) $value);
		if ($value === '') return '';
		if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
			return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8')
				. mb_substr($value, 1, null, 'UTF-8');
		}
		return ucfirst($value);
	}

	/**
	 * Ergänzungsvarianten dürfen interne Kategorienamen nicht vorlesen.
	 * Die Aussage beschreibt deshalb immer die tatsächlich beobachtete
	 * taktische Wirkung und bleibt bewusst eine Mannschaftsbeobachtung.
	 */
	private static function _editorialObservationText($action, $variantGroup, $message) {
		$action = (string) $action;
		$message = trim((string) $message);
		$looksGenerated = strpos((string) $variantGroup, '_topup_') !== false
			|| preg_match('/(?:Hier wird die Formation greifbar|Die Formation zeigt in diesem Bereich|Im Formationsduell fällt|Die Grundordnung macht sich bemerkbar|Diese Szene zeigt, wie stark die Formation|Der taktische Schwerpunkt|Das taktische Muster|verändert gerade die Struktur des Spiels|In diesen Minuten prägt (?:dominanz|hektisch)|bestimmt (?:dominanz|hektisch) den Ablauf|von (?:dominanz|hektisch) geprägt)/iu', $message);
		if (!$looksGenerated) return $message;

		$phaseTexts = array(
			'Spielphase_abtasten' => array(
				'Beide Mannschaften gehen zunächst wenig Risiko ein und prüfen geduldig, wo sich im gegnerischen Verbund Räume öffnen.',
				'Die Partie beginnt mit vorsichtigem Positionsspiel. Noch möchte keine Seite ihre Ordnung für einen frühen Vorstoß aufgeben.',
				'Vieles spielt sich zwischen den Strafräumen ab. Beide Teams suchen erst nach Sicherheit, bevor sie das Tempo erhöhen.',
				'In dieser Phase werden Laufwege und Pressingabstände getestet, klare Angriffe bleiben zunächst selten.',
				'Beide Mannschaften beobachten einander genau. Der Ball läuft kontrolliert, ohne dass bereits großes Risiko entsteht.',
			),
			'Spielphase_dominanz' => array(
				'Eine Mannschaft übernimmt zunehmend die Kontrolle und drängt den Gegner mit längerem Ballbesitz tief in dessen Hälfte.',
				'Das Spiel läuft momentan fast nur in eine Richtung. Der Gegner findet kaum Entlastung und muss viel verteidigen.',
				'Der Druck entsteht nicht aus einer einzelnen Chance, sondern aus dauerhaftem Raumgewinn und schnell gewonnenen zweiten Bällen.',
				'Eine Seite bestimmt Tempo und Feldposition. Der Gegner kommt nur noch selten kontrolliert aus der eigenen Hälfte.',
				'Die Kräfteverhältnisse sind in diesen Minuten deutlich: viel Kontrolle auf der einen, kaum Entlastung auf der anderen Seite.',
			),
			'Spielphase_druck' => array(
				'Der Druck vor dem gegnerischen Strafraum nimmt zu. Mehrere Angriffe folgen aufeinander und die Defensive bekommt kaum Zeit zum Durchatmen.',
				'Eine Angriffswelle rollt auf die Abwehr zu. Klärungen landen immer wieder beim angreifenden Team.',
				'Das verteidigende Team wird tief gebunden. Zweite Bälle und schnelle Anschlussaktionen halten die Gefahr am Leben.',
				'Die Angriffe werden dichter und direkter. Die Defensive muss momentan nahezu jede Aktion unter hohem Druck lösen.',
				'Jetzt setzt sich eine Mannschaft rund um den Strafraum fest und erzwingt immer neue Abwehraktionen.',
			),
			'Spielphase_hektisch' => array(
				'Die Partie wird hektischer. Viele Bälle wechseln schnell den Besitzer und beide Teams treffen ihre Entscheidungen unter Zeitdruck.',
				'Kaum eine Mannschaft bekommt noch längere Kontrolle. Fehlpässe, zweite Bälle und direkte Duelle prägen diese Minuten.',
				'Das Tempo steigt, zugleich sinkt die Ruhe am Ball. Dadurch entstehen mehr Unterbrechungen und ungeordnete Anschlussaktionen.',
				'Beide Seiten suchen zu schnell den Weg nach vorne. Das sorgt für Ballverluste und viele intensive Duelle im Mittelfeld.',
				'Die Ordnung geht phasenweise verloren. Aktionen werden erzwungen, bevor die Mannschaften sauber gestaffelt sind.',
			),
			'Spielphase_schlussdruck' => array(
				'Das zurückliegende Team wirft in der Schlussphase immer mehr Spieler nach vorne und setzt die gegnerische Abwehr dauerhaft unter Druck.',
				'Jetzt zählt fast nur noch der Weg zum Tor. Die Absicherung wird reduziert, damit mehr Spieler den Strafraum besetzen können.',
				'Der Schlussspurt läuft: Bälle werden schneller in die Gefahrenzone gebracht und die Defensive verteidigt immer tiefer.',
				'Mit zunehmendem Zeitdruck steigt das Risiko. Das angreifende Team hält den Gegner rund um dessen Strafraum fest.',
				'In den letzten Minuten wird jede Gelegenheit für eine Hereingabe oder einen zweiten Ball genutzt.',
			),
			'Spielphase_verwaltung' => array(
				'Die führende Mannschaft nimmt Tempo und Risiko aus dem Spiel. Sichere Pässe und eine kompakte Staffelung haben jetzt Vorrang.',
				'Der Ball wird bewusst in den eigenen Reihen gehalten. Die Führung soll ohne unnötige offene Räume kontrolliert werden.',
				'Statt den nächsten Angriff zu erzwingen, entscheidet sich das führende Team immer wieder für Ruhe und Ballkontrolle.',
				'Die Partie wird kontrolliert heruntergespielt. Vorstöße gibt es nur noch, wenn die Absicherung stimmt.',
				'Jetzt geht es vor allem um Spielkontrolle: wenig Risiko mit Ball und kurze Wege nach einem möglichen Ballverlust.',
			),
			'Spielphase_wild' => array(
				'Jetzt geht es hin und her. Auf einen Angriff folgt beinahe sofort der Gegenstoß, weil beide Mannschaften große Räume anbieten.',
				'Das Spiel verliert seine Ordnung. Ballgewinne werden sofort nach vorne getragen und jede Umschaltsituation kann gefährlich werden.',
				'Beide Teams suchen den nächsten Treffer und vernachlässigen dabei zunehmend ihre Absicherung.',
				'Kaum ist eine Aktion geklärt, läuft bereits der Gegenangriff. Das Mittelfeld wird momentan fast vollständig überspielt.',
				'Die Partie ist offen und unberechenbar. Kurze Ballbesitzphasen, Konter und zweite Bälle folgen dicht aufeinander.',
			),
		);
		if (isset($phaseTexts[$action])) {
			return $phaseTexts[$action][self::_observationVariantIndex($variantGroup, $message)];
		}

		$findings = array(
			'Formation_Ballbesitzstruktur' => 'Die Abstände im Aufbau stimmen. Mehrere kurze Anspielstationen geben dem Ballführer sichere Lösungen nach vorne und zur Seite.',
			'Formation_Boxbesetzung' => 'Der Strafraum ist bei den Angriffen gut besetzt. Dadurch gibt es sowohl ein Ziel für die Hereingabe als auch Spieler für mögliche zweite Bälle.',
			'Formation_Defensivstruktur' => 'Die defensive Grundordnung bleibt kompakt. Zwischen den Mannschaftsteilen entstehen kaum freie Räume für einen direkten Pass.',
			'Formation_Mismatch_erkannt' => 'In der aktuellen Staffelung entsteht ein klares Zuordnungsproblem. Ein Gegenspieler wird wiederholt frei und kann den nächsten Angriffsschritt einleiten.',
			'Formation_Raum_hinter_Abwehr' => 'Hinter der letzten Linie öffnet sich Raum. Tiefenläufe und direkte Zuspiele werden dadurch zunehmend gefährlich.',
			'Formation_Restverteidigung_offen' => 'Nach eigenen Vorstößen bleiben zu wenige Spieler zur Absicherung zurück. Ein Ballverlust kann deshalb sofort einen gefährlichen Konter auslösen.',
			'Formation_Restverteidigung_stabil' => 'Die Angriffe sind gut abgesichert. Auch nach einem Ballverlust stehen genügend Spieler hinter dem Ball, um den Gegenstoß früh zu bremsen.',
			'Formation_Startstruktur' => 'Schon im frühen Aufbau werden die Aufgaben klar: Die Abstände bieten sichere Passwege, ohne die Absicherung hinter dem Ball aufzugeben.',
			'Formation_Stuermer_isoliert' => 'Der vorderste Angreifer erhält kaum Unterstützung. Zwischen ihm und dem Mittelfeld ist der Abstand zu groß für saubere Anschlussaktionen.',
			'Formation_Ueberzahl_Aussen' => 'Auf der Außenbahn entsteht eine Überzahl. Der Ballführer erhält dort eine zusätzliche Passoption und kann den Gegner auseinanderziehen.',
			'Formation_Ueberzahl_Zentrum' => 'Im Zentrum ist ein Spieler mehr anspielbar. Das erleichtert die Ballzirkulation und öffnet Wege zwischen den gegnerischen Linien.',
			'Formation_Unterzahl_Aussen' => 'Auf der Außenbahn fehlt eine passende Zuordnung. Der Gegner kann dort mit mehreren Spielern gegen einen Verteidiger anlaufen.',
			'Formation_Unterzahl_Zentrum' => 'Im Zentrum fehlen Anspielstationen und Zugriff. Der Gegner kann die wichtigen Passwege mit seiner Überzahl kontrollieren.',
			'Taktik_Abseitsfalle_funktioniert' => 'Die Abwehr rückt geschlossen heraus und erwischt den gestarteten Angreifer hinter der Abseitslinie.',
			'Taktik_Abseitsfalle_gescheitert' => 'Die Abseitsfalle greift nicht geschlossen. Ein Angreifer bleibt regelkonform frei hinter der letzten Linie.',
			'Taktik_Breite_ohne_Wirkung' => 'Die Mannschaft macht das Spiel breit, erreicht aus diesen Positionen aber weder gefährliche Hereingaben noch klare Anschlussaktionen.',
			'Taktik_Breite_zieht_Gegner_auseinander' => 'Die breite Staffelung zwingt den Gegner auseinander. Dadurch öffnen sich neue Passwege im Halbraum und im Zentrum.',
			'Taktik_Distanzschuss_Raum' => 'Vor dem Strafraum öffnet sich Platz für den Abschluss aus der Distanz.',
			'Taktik_Distanzschuss_erzwungen' => 'Der Weg in den Strafraum bleibt versperrt. Deshalb wird der Abschluss aus ungünstiger Distanz gesucht.',
			'Taktik_Distanzschuss_ineffektiv' => 'Mehrere Fernschüsse bringen bislang zu wenig Gefahr, weil Abschlussposition oder Präzision nicht stimmen.',
			'Taktik_Fluegelspiel_funktioniert' => 'Über die Außenbahnen gelingt wiederholt der Durchbruch. Die Angriffe erreichen von dort gefährliche Zonen.',
			'Taktik_Fluegelspiel_gestoppt' => 'Der Gegner schließt die Außenbahnen konsequent und verhindert gefährliche Hereingaben.',
			'Taktik_HoheLinie_ausgespielt' => 'Ein direkter Ball überwindet die hoch stehende Abwehr und öffnet Raum hinter der letzten Linie.',
			'Taktik_HoheLinie_funktioniert' => 'Die hohe Abwehr hält das Team kompakt und drängt den Gegner weit vom eigenen Tor weg.',
			'Taktik_Konter_Abgebrochen' => 'Der mögliche Gegenstoß wird mangels Unterstützung abgebrochen, bevor ein unnötiger Ballverlust entsteht.',
			'Taktik_Konter_Raum_erkannt' => 'Nach dem Ballgewinn wird der offene Raum sofort erkannt und mit einem direkten Lauf attackiert.',
			'Taktik_Konter_funktioniert' => 'Das schnelle Umschalten greift. Nach Ballgewinnen erreicht die Mannschaft zügig gefährliche Abschlussräume.',
			'Taktik_Konter_keine_Raeume' => 'Der Gegner sichert seine Angriffe gut ab. Nach Ballgewinnen fehlen deshalb freie Räume für einen schnellen Gegenstoß.',
			'Taktik_Konter_schlecht_ausgespielt' => 'Die Kontermöglichkeit ist vorhanden, doch der erste Pass oder Laufweg nimmt der Aktion die Gefahr.',
			'Taktik_Kurzpass_funktioniert' => 'Mit kurzen, sauberen Pässen wird der Gegner bewegt und die nächste Linie kontrolliert überspielt.',
			'Taktik_Kurzpass_unter_Druck' => 'Das Kurzpassspiel gerät unter Druck. Die Anspielstationen werden zugestellt und Ballverluste wahrscheinlicher.',
			'Taktik_Langball_funktioniert' => 'Der lange Ball überspielt mehrere Gegenspieler und findet vorne eine kontrollierbare Anschlussstation.',
			'Taktik_Langball_verloren' => 'Der direkte lange Ball findet keinen Abnehmer und wechselt ohne weitere Gefahr den Besitz.',
			'Taktik_Manndeckung_funktioniert' => 'Die enge Zuordnung nimmt einem wichtigen Gegenspieler Zeit und Raum für die Ballannahme.',
			'Taktik_Manndeckung_herausgezogen' => 'Die Manndeckung wird aus ihrer Position gezogen. Dahinter öffnet sich Raum für einen nachrückenden Spieler.',
			'Taktik_Pressing_Kraefte_lassen_nach' => 'Die Wege im Pressing werden länger. Die erste Linie kommt nicht mehr rechtzeitig in die Duelle und wird häufiger überspielt.',
			'Taktik_Pressing_Langball_erzwungen' => 'Das frühe Anlaufen schließt die kurzen Passwege und zwingt den Gegner zu einem unkontrollierten langen Ball.',
			'Taktik_Pressing_Rueckpass_erzwungen' => 'Das Pressing versperrt den Weg nach vorne und zwingt den Ballführer zum Rückpass.',
			'Taktik_Pressing_funktioniert' => 'Das Pressing greift. Der Gegner bekommt im Aufbau kaum Zeit und verliert früh die Kontrolle über den Ball.',
			'Taktik_Pressing_hoher_Ballgewinn' => 'Der Ball wird weit in der gegnerischen Hälfte erobert. Bis zum Strafraum sind es nur noch wenige Meter.',
			'Taktik_Pressing_teilweise' => 'Das Pressing erzeugt Druck, wird aber nicht durchgehend geschlossen. Neben Ballgewinnen entstehen deshalb auch offene Räume.',
			'Taktik_Pressing_ueberspielt' => 'Mit einem schnellen Pass wird die erste Pressinglinie überspielt. Dahinter öffnet sich Raum im Mittelfeld.',
			'Taktik_Seitenverlagerung_erfolgreich' => 'Die schnelle Verlagerung erreicht die ballferne Seite, bevor der Gegner vollständig nachschieben kann.',
			'Taktik_TieferBlock_funktioniert' => 'Der tiefe Block bleibt kompakt und gibt dem Gegner trotz Ballbesitz kaum Platz im Strafraum.',
			'Taktik_TieferBlock_zu_passiv' => 'Die tiefe Ausrichtung wird zu passiv. Der Gegner kann sich ohne Druck dauerhaft vor dem Strafraum festsetzen.',
			'Taktik_Ueberladung_Ballverlust' => 'Zu viele Spieler sammeln sich auf engem Raum. Der Ballverlust öffnet anschließend die verwaiste Gegenseite.',
			'Taktik_Ueberladung_funktioniert' => 'Die gezielte Überladung schafft auf engem Raum eine freie Anspielstation und löst den Gegnerdruck auf.',
			'Taktik_Zentrum_funktioniert' => 'Im Zentrum entstehen freie Verbindungen zwischen Aufbau und Angriff. Der Ball gelangt kontrolliert zwischen die Linien.',
			'Taktik_Zentrum_geschlossen' => 'Die zentralen Passwege sind geschlossen. Der Angriff muss abbrechen oder auf die Außenbahn ausweichen.',
			'Taktikaenderung_Wirkung_negativ' => 'Die Umstellung verschlechtert die Balance. Der eigene Raumgewinn nimmt ab, während der Gegner häufiger offene Räume findet.',
			'Taktikaenderung_Wirkung_neutral' => 'Die Umstellung verändert die Abläufe, bringt bislang aber keinen klaren taktischen Vorteil.',
			'Taktikaenderung_Wirkung_positiv' => 'Die Umstellung greift. Die Mannschaft kommt kontrollierter nach vorne und lässt zugleich weniger gegnerische Gefahr zu.',
		);
		if (!isset($findings[$action])) return $message;
		$base = $findings[$action];
		$variants = array(
			$base,
			'Die letzten Aktionen zeigen ein klares Muster: ' . lcfirst($base),
			'Der taktische Plan wird auf dem Platz sichtbar. ' . $base,
			'Diese Phase bestätigt die bisherige Entwicklung. ' . $base,
			$base . ' Das beeinflusst unmittelbar, wie der nächste Angriff fortgesetzt werden kann.',
		);
		return $variants[self::_observationVariantIndex($variantGroup, $message)];
	}

	private static function _observationVariantIndex($variantGroup, $message) {
		if (preg_match('/_topup_([1-5])$/', (string) $variantGroup, $match)) {
			return max(0, min(4, (int) $match[1] - 1));
		}
		return abs((int) crc32((string) $message)) % 5;
	}

	private static function _ensureDirectionalContext(array $row) {
		$message = (string) ($row['nachricht'] ?? '');
		$aktion = (string) ($row['aktion'] ?? '');
		$hard = (string) ($row['context_hard'] ?? '');
		if (stripos($hard, 'attack_side') !== false) {
			return $row;
		}
		if ($aktion === 'Taktik_Ueberladung_links' || strpos($aktion, '_links') !== false) {
			$row['context_hard'] = self::_mergeContextJson($hard, array('attack_side' => array('left', 'left_halfspace')));
			return $row;
		}
		if ($aktion === 'Taktik_Ueberladung_rechts' || strpos($aktion, '_rechts') !== false) {
			$row['context_hard'] = self::_mergeContextJson($hard, array('attack_side' => array('right', 'right_halfspace')));
			return $row;
		}
		if ($message === '') {
			return $row;
		}
		$left = preg_match('/\b(?:linke|linken|linker)\s+(?:Seite|Angriffsseite|Außenbahn|Flanke|Halbraum)\b|(?:über|von)\s+links\b/iu', $message);
		$right = preg_match('/\b(?:rechte|rechten|rechter)\s+(?:Seite|Angriffsseite|Außenbahn|Flanke|Halbraum)\b|(?:über|von)\s+rechts\b/iu', $message);
		if ($left && !$right) {
			$row['context_hard'] = self::_mergeContextJson($hard, array('attack_side' => array('left', 'left_halfspace')));
		} elseif ($right && !$left) {
			$row['context_hard'] = self::_mergeContextJson($hard, array('attack_side' => array('right', 'right_halfspace')));
		}
		return $row;
	}

	private static function _mergeContextJson($raw, array $additions) {
		$context = array();
		$raw = trim((string) $raw);
		if ($raw !== '') {
			$decoded = json_decode($raw, true);
			if (is_array($decoded)) {
				$context = $decoded;
			}
		}
		foreach ($additions as $key => $value) {
			if (!array_key_exists($key, $context)) {
				$context[$key] = $value;
			}
		}
		return json_encode($context);
	}

	private static function _standardOutcomeRows() {
		$definitions = array(
			'Abseits' => array(
				'Abseits gegen {sp1}. Der Pass von {sp2} kommt einen Moment zu spät und der Angriff ist beendet.',
				'Die Fahne geht hoch: {sp1} stand beim Zuspiel von {sp2} bereits hinter der entscheidenden Abwehrlinie.',
				'{sp1} löst sich gut, startet beim Pass von {sp2} aber einen Tick zu früh. Abseits.',
				'Knappes Abseits. {sp1} erreicht das Zuspiel von {sp2}, war beim Abspiel jedoch schon einen Schritt voraus.',
				'Die Abwehr rückt rechtzeitig heraus und stellt {sp1} beim Pass von {sp2} ins Abseits.',
				'Der Laufweg von {sp1} ist gefährlich, doch beim Zuspiel von {sp2} stimmt das Timing nicht ganz.',
			),
			'Abseits_Steilpass' => array(
				'Abseits! {sp2} sucht {sp1} mit dem Pass in die Tiefe, doch der Angreifer ist einen Moment zu früh gestartet.',
				'Der Steilpass von {sp2} findet {sp1}, aber die Fahne ist oben. Das Zuspiel kommt einen Tick zu spät.',
				'Zu früh gestartet: {sp1} löst sich hinter die Kette, steht beim Abspiel von {sp2} allerdings knapp im Abseits.',
				'{sp2} spielt den Ball eigentlich perfekt durch die Schnittstelle. {sp1} war beim Abspiel jedoch bereits voraus.',
				'Die Defensive rückt geschlossen heraus und lässt {sp1} beim tiefen Zuspiel von {sp2} ins Abseits laufen.',
				'Millimeterentscheidung beim Steilpass: {sp1} startet hauchdünn zu früh, deshalb wird die Szene abgepfiffen.',
			),
			'Abseits_Flanke' => array(
				'Die Flanke von {sp2} ist unterwegs, doch {sp1} stand bei der Ballabgabe bereits im Abseits.',
				'Abseits vor der Hereingabe. {sp1} startet einen Tick zu früh in den Strafraum und wird zurückgepfiffen.',
				'{sp2} bringt den Ball von außen, aber die Fahne ist oben: Zielspieler {sp1} war beim Zuspiel zu weit vorne.',
				'Der Angriff über außen wird unterbrochen. Beim Pass von {sp2} auf {sp1} stimmt die Abseitslinie nicht.',
				'Die Hereingabe findet zwar {sp1}, zählt aber nicht. Der Angreifer stand beim Abspiel von {sp2} knapp im Abseits.',
				'Gut verteidigt: Die Kette rückt vor der Flanke heraus und stellt {sp1} ins Abseits.',
			),
			'Abseits_Freistoss' => array(
				'{sp2} führt den Freistoß schnell aus und spielt in die Spitze. {sp1} ist allerdings zu früh gestartet.',
				'Die Freistoßhereingabe von {sp2} findet {sp1}, doch die Fahne geht sofort hoch.',
				'Abseits beim Freistoß: {sp1} steht beim Zuspiel von {sp2} bereits hinter der gegnerischen Kette.',
				'{sp2} hebt den ruhenden Ball in den Strafraum. Zielspieler {sp1} befindet sich beim Abspiel knapp im Abseits.',
				'Die Abwehr rückt bei der Freistoßausführung im richtigen Moment heraus und lässt {sp1} ins Abseits laufen.',
				'Kein Abschluss nach diesem Freistoß. Der anschließende Pass von {sp2} erreicht {sp1} in Abseitsposition.',
			),
			'Abseits_nach_Ecke' => array(
				'Nach der Ecke bleibt der Ball im Angriff. Beim folgenden Zuspiel von {sp2} steht {sp1} jedoch im Abseits.',
				'Die Ecke wird zunächst geklärt, dann folgt der nächste Pass. {sp1} startet dabei einen Moment zu früh.',
				'Kurze Ecke und anschließend der Ball hinter die Kette: {sp1} wird beim zweiten Zuspiel im Abseits erwischt.',
				'Nach dem Eckball gewinnt die angreifende Mannschaft den zweiten Ball. Der Pass von {sp2} auf {sp1} kommt aber zu spät.',
				'Der Eckball selbst ist regelgerecht, doch beim anschließenden Zuspiel steht {sp1} bereits im Abseits.',
				'Die Ecke bleibt zunächst gefährlich. Erst der nächste Pass von {sp2} auf {sp1} beendet die Szene wegen Abseits.',
			),
			'Abseits_Kombination' => array(
				'Schön kombiniert, aber zu früh gestartet: Beim letzten Pass von {sp2} steht {sp1} knapp im Abseits.',
				'Der Ball läuft schnell durch die Reihen. Beim entscheidenden Zuspiel auf {sp1} geht jedoch die Fahne hoch.',
				'Ein schneller Doppelpass öffnet beinahe die Abwehr, doch {sp1} war beim letzten Abspiel schon voraus.',
				'Gute Kombination, schlechtes Timing. {sp2} findet {sp1}, der Angriff endet aber mit einer Abseitsentscheidung.',
				'Die Passfolge zieht die Defensive auseinander. Zielspieler {sp1} startet beim letzten Zuspiel trotzdem zu früh.',
				'Nur der letzte Schritt passt nicht: Nach mehreren Pässen wird {sp1} im Abseits angespielt.',
			),
			'Abseits_Konter' => array(
				'Nach dem Ballgewinn geht es sofort in die Tiefe. {sp1} startet beim Pass von {sp2} jedoch zu früh.',
				'Der Konter nimmt Tempo auf, aber die Fahne beendet ihn: {sp1} stand beim ersten tiefen Zuspiel im Abseits.',
				'Gute Gelegenheit zum Umschalten. {sp2} spielt schnell nach vorne, doch {sp1} war bereits hinter der Linie.',
				'Schneller Gegenstoß, falsches Timing: Der Lauf von {sp1} beginnt einen Augenblick vor dem Pass von {sp2}.',
				'Die Abwehr hält beim Konter die Linie und stellt den gestarteten {sp1} ins Abseits.',
				'{sp2} erkennt den freien Raum sofort. Der Pass auf {sp1} kommt dennoch einen Tick zu spät.',
			),
			'Abseits_Behinderung' => array(
				'{sp1} steht in Abseitsposition und behindert Torwart {sp4} in dessen Sichtlinie. Der Pfiff ist folgerichtig.',
				'Abseits wegen aktiven Eingreifens: {sp1} nimmt {sp4} die Sicht und beeinflusst damit die Abwehraktion.',
				'{sp1} berührt den Ball nicht, greift aus seiner Abseitsposition aber klar in die Torwartaktion von {sp4} ein.',
				'Der Abschluss läuft, doch {sp1} steht vor {sp4} in Abseitsposition und behindert den Keeper entscheidend.',
				'Die Fahne geht hoch, weil {sp1} den Torwart aus einer Abseitsposition heraus am Eingreifen hindert.',
				'Kein regelgerechter Angriff: {sp1} beeinflusst {sp4} aus dem Abseits und die Szene wird unterbrochen.',
			),
			'Abseits_Abpraller' => array(
				'{sp4} wehrt den ersten Ball ab, doch {sp1} stand schon beim ursprünglichen Zuspiel im Abseits. Der Nachschuss zählt nicht.',
				'Der Ball springt nach der Parade von {sp4} zu {sp1}. Die Abseitsposition bleibt bestehen und die Fahne geht hoch.',
				'{sp1} lauert auf den Abpraller, war beim vorherigen Abschluss aber bereits im Abseits. Die Aktion wird abgepfiffen.',
				'Parade von {sp4}, anschließend landet der Ball bei {sp1}. Wegen der ursprünglichen Abseitsposition gibt es Freistoß.',
				'Der abgewehrte Ball hebt die Abseitsstellung nicht auf. {sp1} darf den Nachschuss deshalb nicht fortsetzen.',
				'{sp1} reagiert auf den Abpraller am schnellsten, stand beim entscheidenden Abspiel jedoch im Abseits.',
			),
			'Freistoss_Schnell_Ausgefuehrt' => array(
				'{sp1} erkennt die ungeordnete Defensive und führt den Freistoß sofort auf {sp2} aus.',
				'Keine lange Vorbereitung: {sp1} spielt den Freistoß schnell zu {sp2}.',
				'{sp1} wartet den Pfiff ab und bringt den Ball direkt zu {sp2} wieder ins Spiel.',
				'Die Abwehr sortiert sich noch, da hat {sp1} den Freistoß bereits auf {sp2} ausgeführt.',
				'{sp1} entscheidet sich gegen eine Hereingabe und findet {sp2} mit einem schnellen Zuspiel.',
				'Schnelle Freistoßvariante von {sp1}: {sp2} erhält den Ball, bevor die Defensive vollständig steht.',
				'{sp1} hält das Tempo hoch und führt den Freistoß kurz auf {sp2} aus.',
				'Der ruhende Ball ist sofort wieder im Spiel. {sp1} bedient {sp2} mit der schnellen Ausführung.',
				'{sp1} sieht den freien Mitspieler und spielt den Freistoß ohne Verzögerung zu {sp2}.',
				'Mit einem kurzen Freistoß setzt {sp1} den Angriff über {sp2} unmittelbar fort.',
				'{sp1} nutzt den Moment und schickt {sp2} mit einer schnellen Freistoßausführung nach vorne.',
				'Der Schiedsrichter gibt den Ball frei. {sp1} reagiert sofort und passt zu {sp2}.',
				'{sp1} führt den Freistoß überraschend schnell aus, {sp2} nimmt das Zuspiel auf.',
				'Noch während sich der Gegner ordnet, bringt {sp1} den Freistoß auf {sp2} ins Spiel.',
				'{sp1} wählt die kurze Lösung und setzt {sp2} mit dem Freistoß ein.',
				'Ein schneller Neustart: {sp1} spielt den Freistoß flach zu {sp2}.',
			),
			'Foul_ohne_Karte' => array(
				'Foul von {sp1} an {sp2}. Das Spiel wird unterbrochen, eine Karte gibt es nicht.',
				'{sp1} kommt gegen {sp2} einen Schritt zu spät. Der Schiedsrichter entscheidet auf Freistoß.',
				'Regelwidriger Einsatz von {sp1} gegen {sp2}. Es bleibt bei einer mündlichen Ermahnung.',
				'{sp2} wird von {sp1} gestoppt. Der Pfiff kommt sofort, der Schiedsrichter verzichtet aber auf eine Karte.',
				'Klares Foulspiel von {sp1}. {sp2} bekommt den Freistoß, weitere Konsequenzen gibt es nicht.',
				'{sp1} bringt {sp2} im Zweikampf zu Fall. Das Spiel wird mit einem Freistoß fortgesetzt.',
			),
			'Freistoss_Hereingabe_Geklaert' => array(
				'{sp1} bringt den Freistoß hoch in den Strafraum. {sp3} gewinnt das Luftduell vor {sp2} und köpft den Ball aus der Gefahrenzone.',
				'Die Hereingabe von {sp1} sucht {sp2}, doch {sp3} steht richtig und klärt mit dem ersten Kontakt.',
				'{sp1} zieht den Freistoß vor das Tor. {sp3} löst sich aus der Abwehrreihe und schlägt den Ball entschlossen heraus.',
				'Der ruhende Ball kommt gefährlich in die Mitte, aber {sp3} ist vor {sp2} am Ball und bereinigt die Szene.',
				'{sp1} visiert den Zielspieler an. {sp3} liest die Flugbahn früh und klärt den Freistoß ins Seitenaus.',
				'Die Defensive bleibt beim Freistoß aufmerksam: {sp3} steigt hoch und befördert die Hereingabe von {sp1} aus dem Strafraum.',
			),
			'Freistoss_Hereingabe_Gefangen' => array(
				'{sp1} hebt den Freistoß in den Strafraum, doch {sp4} kommt von der Linie und fängt den Ball sicher vor {sp2}.',
				'Die Hereingabe von {sp1} landet in den Armen von {sp4}. Der Torwart lässt {sp2} keine Kopfballchance.',
				'{sp4} liest den Freistoß früh, geht entschlossen zum Ball und nimmt die Hereingabe vor {sp2} auf.',
				'Der Ball dreht sich zum Tor, aber {sp4} beherrscht den Luftraum und fängt die Flanke von {sp1}.',
				'{sp1} sucht {sp2} am langen Pfosten. {sp4} macht zwei Schritte heraus und hält den Ball sicher fest.',
				'Keine Abschlusschance nach diesem Freistoß: {sp4} pflückt die Hereingabe von {sp1} aus der Luft.',
			),
			'Freistoss_Hereingabe_Herausgefaustet' => array(
				'{sp1} bringt den Freistoß mit Zug zum Tor. {sp4} geht durch die Spielergruppe und faustet den Ball aus der Gefahrenzone.',
				'Die Hereingabe fällt zwischen {sp2} und mehrere Verteidiger. {sp4} kommt heraus und klärt mit beiden Fäusten.',
				'{sp4} kann den Freistoß von {sp1} nicht fangen, faustet ihn aber weit aus dem Strafraum.',
				'Der Ball wird unangenehm nach innen gezogen. {sp4} entscheidet sich gegen das Fangen und boxt ihn konsequent weg.',
				'{sp1} sucht den Raum vor dem Tor, doch {sp4} ist rechtzeitig draußen und faustet vor {sp2}.',
				'Die Freistoßhereingabe sorgt kurz für Unruhe. {sp4} schafft mit einer Faustabwehr Entlastung.',
			),
			'Freistoss_Hereingabe_Abgefangen' => array(
				'{sp1} spielt den Freistoß auf {sp2}, aber {sp3} antizipiert den Laufweg und fängt das Zuspiel ab.',
				'Der einstudierte Freistoß findet keinen Abnehmer. {sp3} rückt heraus und geht vor {sp2} dazwischen.',
				'{sp3} erkennt die Variante von {sp1} früh und unterbindet die Hereingabe noch vor dem Abschluss.',
				'{sp1} versucht es mit einer flacheren Freistoßvariante. {sp3} stellt den Passweg zu {sp2} rechtzeitig zu.',
				'Die Zuordnung stimmt: {sp3} löst sich aus der Kette und fängt den Ball vor dem gestarteten {sp2} ab.',
				'Der Freistoß wird kurz in die Gefahrenzone gespielt, doch {sp3} liest die Idee und gewinnt den Ball.',
			),
			'Ecke_Geklaert' => array(
				'{sp1} schlägt die Ecke ins Zentrum. {sp3} steigt vor {sp2} hoch und köpft den Ball aus der Gefahrenzone.',
				'Der Eckball von {sp1} kommt mit Zug, doch {sp3} gewinnt das Luftduell und klärt weit heraus.',
				'{sp2} wartet am Fünfmeterraum. {sp3} hält dagegen und befördert die Hereingabe von {sp1} ins Seitenaus.',
				'Die Defensive bleibt bei der Ecke kompakt. {sp3} erreicht den Ball zuerst und löst die Situation.',
				'{sp1} findet mit der Ecke den gefährlichen Raum, aber {sp3} steht dort richtig und klärt per Kopf.',
				'Kein Abschluss nach dieser Ecke: {sp3} gewinnt das erste Duell und schlägt den Ball aus dem Strafraum.',
			),
			'Ecke_Gefangen' => array(
				'{sp1} bringt die Ecke hoch vor das Tor. {sp4} kommt heraus und fängt den Ball sicher vor {sp2}.',
				'Der Eckball von {sp1} dreht sich zum Fünfmeterraum, doch {sp4} beherrscht den Luftraum.',
				'{sp4} löst sich rechtzeitig von der Linie und nimmt die Hereingabe vor dem wartenden {sp2} auf.',
				'Die Ecke findet keinen Abnehmer: {sp4} pflückt den Ball sicher aus der Luft.',
				'{sp1} zielt in die dichte Spielergruppe. {sp4} setzt sich durch und hält den Ball fest.',
				'Ruhige Torwartaktion von {sp4}: Er liest die Ecke früh und fängt sie ohne Nachschussmöglichkeit.',
			),
			'Ecke_Herausgefaustet' => array(
				'{sp1} zieht die Ecke direkt vor das Tor. {sp4} kommt heraus und faustet den Ball entschlossen weg.',
				'Die Hereingabe fällt in den Fünfmeterraum, doch {sp4} boxt sie vor {sp2} aus der Gefahrenzone.',
				'{sp4} entscheidet sich gegen das Fangen und klärt die Ecke von {sp1} mit beiden Fäusten.',
				'Der Eckball sorgt für Gedränge. {sp4} verschafft seiner Abwehr mit einer Faustabwehr Luft.',
				'{sp1} bringt den Ball mit viel Schnitt. {sp4} geht mutig dazwischen und faustet ihn ins Mittelfeld.',
				'Die Ecke wird unangenehm, aber {sp4} erreicht sie vor {sp2} und boxt den Ball weit heraus.',
			),
			'Ecke_Abgefangen' => array(
				'{sp1} führt die Ecke kurz aus, doch {sp3} liest die Variante und fängt den Pass zu {sp2} ab.',
				'Die einstudierte Eckballidee scheitert an {sp3}, der den Laufweg von {sp2} rechtzeitig zustellt.',
				'{sp3} löst sich aus der Zuordnung und unterbindet die flache Hereingabe von {sp1}.',
				'Der Eckball kommt nicht bis zum Zielspieler. {sp3} geht dazwischen und gewinnt den Ball.',
				'{sp1} sucht {sp2} am kurzen Pfosten, aber {sp3} antizipiert die Flugbahn und klärt zuerst.',
				'Die Defensive erkennt die Eckballvariante. {sp3} fängt das Zuspiel ab und leitet die Entlastung ein.',
			),
			'Ecke_Abschluss_Daneben' => array(
				'{sp1} findet mit der Ecke {sp2}, dessen Kopfball knapp am Tor vorbeigeht.',
				'Die Hereingabe von {sp1} erreicht {sp2}. Der Abschluss gerät jedoch zu hoch.',
				'{sp2} setzt sich nach der Ecke von {sp1} in der Luft durch, verfehlt das Tor aber.',
				'Der Eckball kommt gefährlich ins Zentrum. {sp2} trifft den Ball nicht sauber und köpft daneben.',
				'{sp1} liefert die passende Flugbahn, doch {sp2} setzt den anschließenden Versuch über das Tor.',
				'Erstmals kommt nach der Ecke ein Angreifer zum Abschluss: {sp2} verfehlt das Ziel knapp.',
			),
			'Flanke_Geklaert' => array(
				'{sp1} flankt in Richtung {sp2}, doch {sp3} ist zuerst am Ball und klärt aus dem Strafraum.',
				'Die Hereingabe von {sp1} wird gefährlich, bis {sp3} sie mit einem entschlossenen Kopfball bereinigt.',
				'{sp3} hält die Position und schlägt die Flanke vor dem einlaufenden {sp2} heraus.',
				'{sp1} bringt den Ball von außen. {sp3} gewinnt das Duell gegen {sp2} und klärt.',
				'Die Flanke sucht den Raum am langen Pfosten, aber {sp3} steht richtig und befördert sie ins Aus.',
				'Kein Abschluss nach der Hereingabe: {sp3} erreicht den Ball vor {sp2}.',
			),
			'Flanke_Gefangen' => array(
				'{sp1} bringt die Flanke vor das Tor. {sp4} kommt heraus und fängt sie sicher vor {sp2}.',
				'Die Hereingabe von {sp1} landet in den Armen von {sp4}, bevor {sp2} eingreifen kann.',
				'{sp4} liest die Flanke früh und nimmt den Ball am Fünfmeterraum sicher auf.',
				'{sp1} sucht {sp2} im Zentrum, doch {sp4} beherrscht seinen Strafraum und fängt den Ball.',
				'Der Ball hängt lange in der Luft. {sp4} setzt sich durch und sichert die Hereingabe.',
				'Keine Abschlusschance: {sp4} ist bei der Flanke von {sp1} rechtzeitig zur Stelle.',
			),
			'Flanke_Herausgefaustet' => array(
				'{sp1} schlägt die Flanke mit Zug zum Tor. {sp4} kommt heraus und faustet den Ball weg.',
				'Die Hereingabe senkt sich gefährlich, doch {sp4} klärt vor {sp2} mit beiden Fäusten.',
				'{sp4} kann die Flanke von {sp1} nicht festhalten und boxt sie deshalb weit aus dem Strafraum.',
				'Der Ball kommt in eine dichte Spielergruppe. {sp4} schafft mit einer Faustabwehr Entlastung.',
				'{sp1} findet den Raum vor dem Tor, aber {sp4} geht mutig dazwischen und faustet heraus.',
				'Die Flanke ist schwer zu berechnen. {sp4} entscheidet sich für die sichere Faustabwehr.',
			),
			'Flanke_Abgefangen' => array(
				'{sp1} sucht {sp2} mit einer Flanke, doch {sp3} liest die Flugbahn und fängt den Ball ab.',
				'Die Hereingabe kommt nicht beim Zielspieler an. {sp3} rückt heraus und geht dazwischen.',
				'{sp3} antizipiert die Flanke von {sp1} und gewinnt den Ball vor {sp2}.',
				'{sp1} versucht es aus dem Halbfeld, aber {sp3} stellt den Weg zu {sp2} rechtzeitig zu.',
				'Die Abwehr verschiebt sauber. {sp3} unterbindet die Hereingabe und übernimmt den Ball.',
				'{sp2} startet in den Strafraum, doch {sp3} erkennt die Idee von {sp1} und fängt die Flanke ab.',
			),
		);
		$rows = array();
		foreach ($definitions as $action => $messages) {
			foreach ($messages as $message) {
				$rows[] = array(
					'aktion' => $action,
					'nachricht' => $message,
					'context_hard' => '',
					'context_soft' => '',
					'variant_group' => strtolower($action),
					'length_type' => 'medium',
					'intensity' => 'normal',
					'selection_weight' => 100,
					'context_version' => 1,
				);
			}
		}
		$quietDefinitions = array(
			'slow_buildup' => array(
				'Beide Mannschaften lassen sich im Spielaufbau viel Zeit. Der Ball läuft durch die Reihen, bislang fehlt aber das Tempo für einen gefährlichen Durchbruch.',
				'Der Aufbau bleibt auf beiden Seiten geduldig. Statt eines riskanten Zuspiels wird der Angriff immer wieder neu begonnen.',
				'Das Spieltempo ist momentan niedrig. Beide Teams sichern ihre Pässe ab und warten auf eine wirklich offene Lücke.',
				'Viel Ruhe im Aufbau: Der Ball zirkuliert, ohne dass eine Mannschaft die eigene Ordnung für einen schnellen Angriff aufgibt.',
				'Beide Teams wählen derzeit den sicheren Weg. Vorwärtsräume sind knapp, deshalb geht der Ball häufig noch einmal zurück.',
			),
			'midfield_stalemate' => array(
				'Das Geschehen spielt sich fast ausschließlich zwischen den Strafräumen ab. Beide Mannschaften nehmen sich im Mittelfeld gegenseitig die Räume.',
				'Im Zentrum neutralisieren sich die Teams momentan. Jeder Ansatz wird früh aufgenommen, bevor echte Gefahr entstehen kann.',
				'Die Partie ist im Mittelfeld festgefahren. Beide Seiten stehen kompakt und lassen nur wenig Raum für vertikale Zuspiele.',
				'Viele enge Situationen im Zentrum, aber kaum Raumgewinn. Noch findet keine Mannschaft den Weg durch die gegnerische Ordnung.',
				'Beide Mittelfeldreihen arbeiten aufmerksam. Der Ball wechselt die Seite, die gefährlichen Zonen bleiben jedoch geschlossen.',
			),
			'deep_defenses' => array(
				'Die Räume vor den Strafräumen sind eng. Beide Defensivreihen stehen tief und lassen kaum eine klare Anspielstation zu.',
				'Beide Mannschaften verteidigen kompakt hinter dem Ball. Für einen Abschluss fehlt im letzten Drittel bislang der Platz.',
				'Die Abwehrketten halten ihre Positionen und schieben geschlossen. So endet fast jeder Angriff noch vor der Gefahrenzone.',
				'Vor den Strafräumen gibt es kaum Lücken. Die Teams bleiben defensiv diszipliniert und zwingen den Gegner zu sicheren Pässen.',
				'Hier ist momentan kein Durchkommen. Beide Defensiven verkürzen die Räume und verhindern einen kontrollierten Abschluss.',
			),
			'low_risk' => array(
				'Noch will keine Mannschaft zu früh ins offene Messer laufen. Beide Teams halten ihre Ordnung und vermeiden unnötiges Risiko.',
				'Die Partie bleibt vorsichtig. Sobald sich vorne keine klare Möglichkeit bietet, wird der Ball lieber gesichert.',
				'Beide Seiten wägen ihre Aktionen genau ab. Das sorgt für Kontrolle, aber derzeit auch für wenig Torraumgefahr.',
				'Risiko ist momentan kaum gefragt. Die Mannschaften bleiben geduldig und schützen zuerst die eigene Balance.',
				'Keines der Teams öffnet seine Struktur. Der sichere Ballbesitz hat in dieser Phase Vorrang vor einem überhasteten Angriff.',
			),
			'dominant_no_chances' => array(
				'Eine Mannschaft bestimmt den Ballbesitz, findet gegen die kompakte Defensive aber noch keine klare Abschlussposition.',
				'Viel Kontrolle und lange Ballbesitzphasen, doch im letzten Drittel fehlt bislang die entscheidende Idee.',
				'Der Ball läuft fast nur in eine Richtung. Aus der optischen Überlegenheit entsteht momentan trotzdem keine echte Torchance.',
				'Die dominante Mannschaft hält den Gegner tief, kommt vor dem Strafraum aber nicht entscheidend durch.',
				'Deutliche Feldvorteile, aber wenig Durchschlagskraft. Die Defensive verschiebt aufmerksam und hält die gefährlichen Räume geschlossen.',
			),
			'underdog_pinned_back' => array(
				'Der Außenseiter kommt momentan kaum aus der eigenen Hälfte. Nach Ballgewinnen fehlen häufig sichere Anspielstationen.',
				'Das schwächere Team ist tief gebunden und findet nur selten Entlastung. Die meisten Angriffe enden schon im Aufbau.',
				'Der Favorit hält den Druck hoch, ohne bereits zum Abschluss zu kommen. Der Außenseiter verteidigt mit vielen Spielern hinter dem Ball.',
				'Für Entlastung bleibt kaum Zeit. Jeder Ballgewinn des Außenseiters wird früh unter Druck gesetzt.',
				'Die Rollen sind in dieser Phase klar verteilt: Der Favorit kontrolliert, der Außenseiter verteidigt kompakt und wartet auf einen Umschaltmoment.',
			),
			'poor_final_pass' => array(
				'Auf beiden Seiten fehlt im letzten Drittel die Präzision. Gute Ansätze enden immer wieder mit einem ungenauen letzten Pass.',
				'Die Angriffe kommen bis in aussichtsreiche Räume, doch das entscheidende Zuspiel findet noch keinen Abnehmer.',
				'Bis vor den Strafraum sieht das ordentlich aus. Beim letzten Pass fehlt den Teams momentan jedoch die nötige Genauigkeit.',
				'Mehrere Angriffe versanden an der letzten Verbindung. Noch gelingt es keiner Mannschaft, den freien Spieler sauber einzusetzen.',
				'Die Ideen sind vorhanden, die Ausführung noch nicht. Im entscheidenden Moment landet der Ball zu oft beim Gegner.',
			),
			'high_press_stalemate' => array(
				'Beide Mannschaften pressen früh und lassen kaum Zeit für einen sauberen Aufbau. Der Ballbesitz wechselt, echte Chancen bleiben aus.',
				'Intensives Pressing auf beiden Seiten verhindert längere Angriffsketten. Viel Arbeit, aber bislang wenig Raum vor den Toren.',
				'Jeder Aufbaupass wird sofort angelaufen. Dadurch bleibt das Spiel umkämpft, ohne dass eine Mannschaft kontrolliert ins letzte Drittel kommt.',
				'Der Druck auf den Ball ist hoch. Beide Teams erzwingen Fehler, können die Ballgewinne aber noch nicht in Gefahr umwandeln.',
				'Kaum ein Spieler bekommt Zeit am Ball. Das frühe Pressing neutralisiert den Aufbau beider Mannschaften.',
			),
			'leading_team_controls' => array(
				'Die führende Mannschaft kontrolliert das Tempo und muss nichts erzwingen. Der Ball wird sicher durch die eigenen Reihen bewegt.',
				'Mit der Führung im Rücken bleibt das Spiel ruhig. Das vorn liegende Team hält die Ordnung und wartet geduldig auf freie Räume.',
				'Die Führung wird derzeit über Ballkontrolle verwaltet. Der Gegner findet nur schwer Zugriff auf den Aufbau.',
				'Das vorn liegende Team nimmt bewusst Risiko aus der Partie. Sichere Pässe und gute Abstände bestimmen diese Phase.',
				'Keine Hektik bei der führenden Mannschaft. Sie hält den Ball, verschiebt geschlossen und zwingt den Gegner zum geduldigen Pressing.',
			),
			'late_game_management' => array(
				'Die führende Mannschaft nimmt in der Schlussphase Tempo aus dem Spiel. Der Gegner findet nur schwer einen klaren Zugriff.',
				'Jetzt zählt Kontrolle: Das vorn liegende Team hält den Ball möglichst weit vom eigenen Tor entfernt.',
				'Die Partie wird in der Schlussphase verwaltet. Sichere Zuspiele und eine kompakte Ordnung bremsen den Rhythmus.',
				'Wenig Spielfluss in diesen Minuten. Die führende Mannschaft schützt ihren Vorsprung, während der Gegner nach einer Lücke sucht.',
				'Die Uhr arbeitet für das Team in Führung. Es vermeidet offene Räume und lässt den Ball geduldig laufen.',
			),
		);
		foreach ($quietDefinitions as $reason => $messages) {
			foreach ($messages as $message) {
				$rows[] = array(
					'aktion' => 'Spielphase_ruhig',
					'nachricht' => $message,
					'context_hard' => json_encode(array('flow_phase' => 'quiet', 'quiet_reason' => $reason)),
					'context_soft' => '',
					'variant_group' => 'ruhephase_' . $reason,
					'length_type' => 'medium',
					'intensity' => 'normal',
					'selection_weight' => 100,
					'context_version' => 2,
				);
			}
		}
		return $rows;
	}

	private static function _allCurrentPackRowsExist(DbConnection $db) {
		return count(self::_missingCurrentPackRows($db)) === 0;
	}

	private static function _missingCurrentPackRows(DbConnection $db, $activeOnly = false) {
		$rows = self::_currentPackRows();
		if (!count($rows)) {
			return array(array('index' => 0, 'aktion' => 'Textpaket fehlt'));
		}
		$known = self::_fetchMessageKeys($db, $activeOnly);
		$missing = array();
		foreach ($rows as $index => $row) {
			if (empty($row['aktion']) || !isset($row['nachricht'])) {
				$missing[] = array(
					'index' => (int) $index,
					'aktion' => isset($row['aktion']) ? (string) $row['aktion'] : 'ungültige Paketzeile'
				);
				continue;
			}
			if (!isset($known[self::_messageKey($row['aktion'], $row['nachricht'])])) {
				$missing[] = array(
					'index' => (int) $index,
					'aktion' => (string) $row['aktion']
				);
			}
		}
		return $missing;
	}

	private static function _markCurrentTextPackInstalledIfComplete(DbConnection $db) {
		if (!self::_allCurrentPackRowsExist($db) || !self::_migrationRepositoryAvailable($db)) {
			return;
		}
		$id = $db->connection->real_escape_string(self::TEXT_PACK_MIGRATION_ID);
		$title = $db->connection->real_escape_string('Blueprint FM Liveticker V20 Textpaket 02.10.2026');
		$root = dirname(dirname(__DIR__));
		$file = $root . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'data'
			. DIRECTORY_SEPARATOR . 'liveticker_blueprint_v20_20261002.php';
		$checksum = is_file($file) ? hash_file('sha256', $file) : '';
		$checksum = $db->connection->real_escape_string((string) $checksum);
		$now = time();
		$sql = "INSERT INTO `core_database_migration` "
			. "(`migration_id`,`title`,`checksum`,`status`,`batch_no`,`started_at`,`finished_at`,`duration_ms`,`applied_by`,`last_error`) VALUES "
			. "('" . $id . "','" . $title . "','" . $checksum . "','applied',0," . $now . "," . $now . ",0,0,'') "
			. "ON DUPLICATE KEY UPDATE title=VALUES(title),checksum=VALUES(checksum),status='applied',"
			. "finished_at=VALUES(finished_at),last_error=''";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException(
				'Der Liveticker-Paketmarker konnte nicht gespeichert werden: ' . $db->connection->error
			);
		}
	}

	/**
	 * Einmalige Bestandskorrektur für Installationen, die alte generische
	 * Zweikampf- oder unsichere Vier-Spieler-Texte bereits gespeichert haben.
	 */
	public static function installLogicalStandardTexts(DbConnection $db) {
		if (!$db || !$db->connection) {
			throw new InvalidArgumentException('Database connection is required.');
		}
		@$db->connection->query(
			"DELETE FROM `spiel_text` WHERE `aktion` IN ('Duell_vor_Abschluss_gewonnen','Duell_vor_Abschluss_verloren')"
		);
		foreach (array(
			'Zweikampf: {sp1} gegen {sp2}.',
			'{sp1} eröffnet den Angriff, {sp2} findet {sp3}. {sp4} wirft sich in den Schuss und blockt.',
		) as $obsoleteMessage) {
			$db->queryDelete('spiel_text', "nachricht = '%s'", array($obsoleteMessage));
		}
		foreach (self::_logicalCorrectionRows() as $row) {
			if (!self::_messageExists($db, $row['aktion'], $row['nachricht'])) {
				self::_insert($db, $row['aktion'], $row['nachricht']);
			}
		}
	}

	private static function _widenSpielTextColumns(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query('ALTER TABLE `spiel_text` MODIFY COLUMN `aktion` VARCHAR(191) DEFAULT NULL, MODIFY COLUMN `nachricht` MEDIUMTEXT DEFAULT NULL');
	}

	private static function _fetchAktionCounts(DbConnection $db) {
		$map = array();
		$r = @$db->connection->query('SELECT `aktion`, COUNT(*) AS c FROM `spiel_text` GROUP BY `aktion`');
		if (!$r) {
			return $map;
		}
		while ($row = $r->fetch_array()) {
			$k = isset($row['aktion']) ? trim((string) $row['aktion']) : '';
			if (strlen($k)) {
				$map[$k] = (int) $row['c'];
			}
		}
		$r->free();
		return $map;
	}

	private static function _fetchRowsForAction(DbConnection $db, $aktion) {
		$rows = array();
		$aktionSql = $db->connection->real_escape_string((string) $aktion);
		$r = @$db->connection->query(
			"SELECT `nachricht` FROM `spiel_text` WHERE BINARY `aktion`='" . $aktionSql . "'"
		);
		if (!$r) {
			return $rows;
		}
		while ($row = $r->fetch_array()) {
			if (isset($row['nachricht']) && trim((string) $row['nachricht']) !== '') {
				$rows[] = array('nachricht' => (string) $row['nachricht']);
			}
		}
		$r->free();
		return $rows;
	}

	private static function _messageExists(DbConnection $db, $aktion, $nachricht) {
		$res = $db->querySelect('id', 'spiel_text', "aktion = '%s' AND nachricht = '%s'",
			array($aktion, $nachricht), 1);
		$hit = $res->fetch_array();
		$res->free();
		return !empty($hit['id']);
	}

	private static function _messageKey($aktion, $nachricht) {
		return hash('sha256', trim((string) $aktion) . "\0" . self::_normalizeMessageText($nachricht));
	}

	private static function _normalizeMessageText($nachricht) {
		$normalized = preg_replace('/\s+/u', ' ', trim((string) $nachricht));
		return is_string($normalized) ? $normalized : trim((string) $nachricht);
	}

	/**
	 * Ein SELECT statt mehrerer tausend Existenzabfragen beim ersten
	 * Simulationslauf. Das hält auch große gebündelte Textpakete schnell und
	 * macht das Einspielen weiterhin vollständig idempotent.
	 */
	private static function _fetchMessageKeys(DbConnection $db, $activeOnly = false) {
		$keys = array();
		$sql = 'SELECT `aktion`, `nachricht` FROM `spiel_text`';
		if ($activeOnly) {
			$sql .= ' WHERE `active`=1';
		}
		$result = @$db->connection->query($sql);
		if (!$result) {
			return $keys;
		}
		while ($row = $result->fetch_array()) {
			$keys[self::_messageKey($row['aktion'] ?? '', $row['nachricht'] ?? '')] = true;
		}
		$result->free();
		return $keys;
	}

	private static function _insert(DbConnection $db, $aktion, $nachricht) {
		$db->queryInsert(array(
			'aktion' => substr((string) $aktion, 0, 191),
			'nachricht' => (string) $nachricht,
			'competition_type' => 'all',
			'competition_phase' => 'all',
		), 'spiel_text');
	}

	/**
	 * Große Startdatenpakete in kompakten Batches einspielen. Falls ein Server
	 * Mehrfach-INSERTS ablehnt, bleibt der bewährte Einzelinsert als Fallback.
	 */
	private static function _insertRows(DbConnection $db, array $rows) {
		if (!count($rows)) {
			return;
		}
		foreach (array_chunk($rows, 200) as $chunk) {
			$values = array();
			foreach ($chunk as $row) {
				$values[] = "('"
					. $db->connection->real_escape_string(substr((string) $row['aktion'], 0, 191)) . "','"
					. $db->connection->real_escape_string((string) $row['nachricht']) . "','all','all')";
			}
			$sql = 'INSERT INTO `spiel_text` (`aktion`,`nachricht`,`competition_type`,`competition_phase`) VALUES '
				. implode(',', $values);
			if (@$db->connection->query($sql)) {
				continue;
			}
			foreach ($chunk as $row) {
				self::_insert($db, $row['aktion'], $row['nachricht']);
			}
		}
	}

	private static function _loadCustomOverridesFile() {
		$root = dirname(dirname(__DIR__));
		$dataDir = $root . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'data';
		$files = array(
			$dataDir . DIRECTORY_SEPARATOR . 'liveticker_custom_overrides.php',
			$dataDir . DIRECTORY_SEPARATOR . 'liveticker_text_pack_20260731.php',
		);
		$rows = array();
		$seen = array();
		foreach ($files as $file) {
			if (!is_file($file)) {
				continue;
			}
			$data = include $file;
			if (!is_array($data)) {
				continue;
			}
			foreach ($data as $row) {
				if (!is_array($row) || empty($row['aktion']) || !isset($row['nachricht'])) {
					continue;
				}
				$key = self::_messageKey($row['aktion'], $row['nachricht']);
				if (isset($seen[$key])) {
					continue;
				}
				$seen[$key] = true;
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Sinnvolle Standardzeile pro Schlüssel (Platzhalter {sp1} {sp2} {ma1} {ma2}).
	 */
	private static function _genericNachrichtForCode($code) {
		$c = (string) $code;
		if ($c === 'Tor') {
			return 'Tor für {sp1}!';
		}
		if ($c === 'Tor_mit_vorlage') {
			return 'Tor! scorer {sp1}, Vorlage {sp2}.';
		}
		if ($c === 'Auswechslung') {
			return '{ma1}: Wechsel — {sp1} kommt, {sp2} geht.';
		}
		if ($c === 'Taktikaenderung') {
			return '{ma1}: Taktik wird justiert ({sp1}).';
		}
		if (strpos($c, 'Tor_mit_vorlage_') === 0) {
			return 'Tor für {sp1}! Vorarbeit von {sp2}.';
		}
		if (strpos($c, 'Tor_') === 0 || strpos($c, 'Tor ') === 0) {
			return 'Tor durch {sp1}!';
		}
		if (strpos($c, 'Pass_daneben') === 0) {
			return 'Pass von {sp1} erreicht {sp2} nicht.';
		}
		if (strpos($c, 'Torschuss_') === 0) {
			return 'Torschuss von {sp1}, {sp2} involviert.';
		}
		if (strpos($c, 'Zweikampf_') === 0) {
			return strpos($c, 'verloren') !== false
				? '{sp2} setzt sich im direkten Duell gegen {sp1} durch und gewinnt den Ball.'
				: '{sp1} gewinnt den Zweikampf gegen {sp2} und sichert den Ball.';
		}
		if (strpos($c, 'Freistoss_') === 0 || strpos($c, 'Freisto') === 0) {
			return '{sp1} bringt den Freistoß in Richtung {sp2}.';
		}
		if (strpos($c, 'Elfmeter_') === 0) {
			return 'Elfmeter: {sp1} gegen {sp2}.';
		}
		if (strpos($c, 'Ecke') === 0) {
			return 'Eckball: {sp1} auf {sp2}.';
		}
		if ($c === 'Torwart bei Standard vorne') {
			return 'Der Torwart {sp1} ist bei der Standardsituation mit nach vorne gerückt.';
		}
		if ($c === 'Torwarttor bei Standard vorne') {
			return 'Torwarttor! {sp1} trifft nach aufgerückter Standardsituation.';
		}
		if ($c === 'Gegentor bei Torwartstandard vorne') {
			return 'Leeres Tor und Gegentreffer nach aufgerücktem Torwart.';
		}
		if ($c === 'Tor nach Vorlage Freistoß') {
			return 'Tor nach Vorlage Freistoß: {sp1} trifft nach Vorarbeit von {sp2}.';
		}
		if ($c === 'Spätes Entscheidungstor') {
			return 'Spätes Tor mit möglicher Vorentscheidung im Wettbewerb.';
		}
		if ($c === 'Schlusspfiff nach Entscheidungstor') {
			return 'Direkt danach folgt der Schlusspfiff.';
		}
		if (strpos($c, 'Karte_') === 0) {
			return '{sp1} wird vom Schiedsrichter bestraft.';
		}
		if (strpos($c, 'Verletzung') === 0) {
			return 'Verletzung bei {sp1}.';
		}
		if (strpos($c, 'Duell_vor') === 0) {
			if (strpos($c, 'verloren') !== false) {
				return '{sp2} stellt {sp1} kurz vor dem Abschluss. Die Chance ist dahin.';
			}
			return '{sp1} setzt sich kurz vor dem Abschluss gegen {sp2} durch. Jetzt wird es gefährlich.';
		}
		if ($c === 'pressing_interception') {
			return 'Pressinggewinn durch {sp1}.';
		}
		if (strpos($c, 'Seitenwechsel') === 0) {
			return '{sp1} verlagert das Spiel auf die andere Seite und öffnet neuen Raum.';
		}
		return 'Spielszene (' . $c . '): {sp1}.';
	}

	private static function _logicalCorrectionRows() {
		return array(
			array('aktion' => 'Zweikampf_gewonnen', 'nachricht' => '{sp1} liest die Situation früh, setzt sich gegen {sp2} durch und gewinnt den Ball.'),
			array('aktion' => 'Zweikampf_gewonnen', 'nachricht' => 'Starkes Timing von {sp1}: Im Duell mit {sp2} bleibt der Ball bei seiner Mannschaft.'),
			array('aktion' => 'Zweikampf_gewonnen', 'nachricht' => '{sp1} behauptet sich körperlich gegen {sp2} und leitet sofort den nächsten Angriff ein.'),
			array('aktion' => 'Zweikampf_gewonnen', 'nachricht' => '{sp1} bleibt im direkten Duell auf den Beinen und nimmt {sp2} sauber den Ball ab.'),
			array('aktion' => 'Zweikampf_gewonnen', 'nachricht' => 'Wichtiger Ballgewinn: {sp1} entscheidet den Zweikampf gegen {sp2} für sich.'),
			array('aktion' => 'Zweikampf_verloren', 'nachricht' => '{sp1} sucht den Weg nach vorne, doch {sp2} stellt ihn und erobert den Ball.'),
			array('aktion' => 'Zweikampf_verloren', 'nachricht' => '{sp2} bleibt eng an {sp1}, gewinnt das Duell und beendet den Angriff.'),
			array('aktion' => 'Zweikampf_verloren', 'nachricht' => '{sp1} kommt im direkten Duell nicht durch – {sp2} übernimmt den Ball.'),
			array('aktion' => 'Zweikampf_verloren', 'nachricht' => 'Gutes Stellungsspiel von {sp2}: {sp1} verliert den Zweikampf und den Ballbesitz.'),
			array('aktion' => 'Zweikampf_verloren', 'nachricht' => '{sp2} setzt sich gegen {sp1} durch und gibt seiner Mannschaft die Kontrolle zurück.'),
			array('aktion' => 'Angriff_Ballgewinn_Eingeleitet', 'nachricht' => '{sp1} nimmt {sp2} den Ball ab und schaltet ohne Verzögerung in den Angriff um.'),
			array('aktion' => 'Angriff_Ballgewinn_Eingeleitet', 'nachricht' => 'Ballgewinn von {sp1} gegen {sp2} – daraus entwickelt sich sofort der nächste Vorstoß.'),
			array('aktion' => 'Angriff_Pass_Abgefangen', 'nachricht' => '{sp1} sucht {sp2}, aber {sp3} erkennt den Passweg und geht dazwischen.'),
			array('aktion' => 'Angriff_Pass_Abgefangen', 'nachricht' => '{sp3} fängt das Zuspiel von {sp1} auf {sp2} ab und beendet den Angriff.'),
			array('aktion' => 'Angriff_Abschluss_Gehalten', 'nachricht' => '{sp1} eröffnet den Spielzug, {sp2} setzt {sp3} in Szene – {sp4} pariert den Abschluss.'),
			array('aktion' => 'Angriff_Abschluss_Gehalten', 'nachricht' => 'Über {sp1} und {sp2} kommt der Ball zu {sp3}. Der Schuss ist gut, doch {sp4} hält.'),
			array('aktion' => 'Angriff_Abschluss_Daneben', 'nachricht' => '{sp1} leitet ein, {sp2} findet {sp3} in Abschlussposition – der Schuss geht vorbei.'),
			array('aktion' => 'Angriff_Abschluss_Daneben', 'nachricht' => 'Die Kombination über {sp1} und {sp2} bringt {sp3} zum Abschluss, aber nicht aufs Tor.'),
			array('aktion' => 'Angriff_Abschluss_Geblockt', 'nachricht' => '{sp1} stößt den Angriff an, {sp2} legt für {sp3} auf – {sp4} blockt den Schuss.'),
			array('aktion' => 'Angriff_Abschluss_Geblockt', 'nachricht' => 'Nach dem Spielzug über {sp1} und {sp2} zieht {sp3} ab, doch {sp4} wirft sich dazwischen.'),
			array('aktion' => 'Angriff_Tor_Kombination', 'nachricht' => '{sp1} eröffnet den Spielzug, {sp2} bedient {sp3} – Tor, gegen {sp4} ist nichts zu machen.'),
			array('aktion' => 'Angriff_Tor_Kombination', 'nachricht' => 'Von {sp1} über {sp2} zu {sp3}: Die Kombination endet im Tor, {sp4} bleibt ohne Chance.'),
			array('aktion' => 'Torschuss_kein_Tor_Block', 'nachricht' => '{sp1} zieht ab, aber {sp2} stellt sich in die Schussbahn und blockt.'),
			array('aktion' => 'Torschuss_kein_Tor_Block', 'nachricht' => '{sp2} reagiert rechtzeitig und wirft sich in den Abschluss von {sp1}.'),
			array('aktion' => 'Torschuss_kein_Tor_Block', 'nachricht' => 'Der Schuss von {sp1} kommt nicht durch – {sp2} steht genau richtig.'),
		);
	}

	private static function _sceneEventRows() {
		return array(
			array('aktion' => 'Elfmeterschiessen_Treffer', 'nachricht' => '{sp1} übernimmt Verantwortung, bleibt vom Punkt ruhig und verwandelt sicher.'),
			array('aktion' => 'Elfmeterschiessen_Treffer', 'nachricht' => '{sp1} läuft an und setzt den Ball im Elfmeterschießen präzise ins Netz.'),
			array('aktion' => 'Elfmeterschiessen_Treffer', 'nachricht' => 'Keine Nerven gezeigt: {sp1} trifft im Elfmeterschießen.'),
			array('aktion' => 'Elfmeterschiessen_Treffer', 'nachricht' => '{sp1} entscheidet sich für eine Ecke und lässt dem Torhüter keine Abwehrchance.'),
			array('aktion' => 'Elfmeterschiessen_Verschossen', 'nachricht' => '{sp1} tritt an, verfehlt im Elfmeterschießen aber das Tor.'),
			array('aktion' => 'Elfmeterschiessen_Verschossen', 'nachricht' => '{sp1} scheitert vom Punkt – dieser Versuch bringt keinen Treffer.'),
			array('aktion' => 'Elfmeterschiessen_Verschossen', 'nachricht' => 'Der Druck ist zu groß: {sp1} kann seinen Elfmeter nicht verwandeln.'),
			array('aktion' => 'Elfmeterschiessen_Verschossen', 'nachricht' => '{sp1} läuft an, doch der Versuch im Elfmeterschießen bleibt ohne Erfolg.'),
			array('aktion' => 'Torwart_Auslaufen', 'nachricht' => '{sp1} spielt den Ball hinter die letzte Linie auf {sp2}. {sp3} erkennt die Gefahr früh, verlässt seinen Strafraum und erreicht das Zuspiel vor dem Angreifer.'),
			array('aktion' => 'Torwart_Auslaufen', 'nachricht' => '{sp2} startet in die Tiefe, doch {sp3} reagiert sofort. Der Torhüter sprintet aus seinem Kasten und bereinigt die Szene, bevor der Pass von {sp1} ankommt.'),
			array('aktion' => 'Torwart_Auslaufen', 'nachricht' => 'Für einen Moment scheint {sp2} nach dem Steilpass von {sp1} frei durch zu sein. {sp3} verkürzt den Weg mutig und ist einen Schritt früher am Ball.'),
			array('aktion' => 'Torwart_Auslaufen', 'nachricht' => '{sp1} versucht die Abwehr mit einem tiefen Zuspiel auf {sp2} zu überspielen. {sp3} liest den Laufweg, kommt weit heraus und beendet die Gefahr aufmerksam.'),
			array('aktion' => 'Torwart_Ball_abgelaufen', 'nachricht' => '{sp1} schickt {sp2} hinter die Abwehr, aber {sp3} spielt hervorragend mit. Der Keeper läuft den Ball außerhalb seiner unmittelbaren Torzone ab und nimmt ihn sicher auf.'),
			array('aktion' => 'Torwart_Ball_abgelaufen', 'nachricht' => '{sp2} beschleunigt nach dem Pass von {sp1}, doch {sp3} hat die Situation längst erkannt. Der Torwart wirft sich auf den Ball und verhindert das mögliche Eins-gegen-eins.'),
			array('aktion' => 'Torwart_Ball_abgelaufen', 'nachricht' => 'Der Pass von {sp1} öffnet beinahe den Weg für {sp2}. {sp3} kommt rechtzeitig von seiner Linie, sichert das Leder mit beiden Händen und beruhigt die Szene.'),
			array('aktion' => 'Torwart_Ball_abgelaufen', 'nachricht' => '{sp3} steht hoch und antizipiert den Lauf von {sp2}. Noch bevor der Angreifer das Zuspiel von {sp1} kontrollieren kann, hat der Torhüter den Ball aufgenommen.'),
			array('aktion' => 'Torwart_Klaerung', 'nachricht' => '{sp1} hebt den Ball in den Lauf von {sp2}. {sp3} muss weit aus seinem Tor kommen und schlägt das Zuspiel unter Druck kompromisslos ins Seitenaus.'),
			array('aktion' => 'Torwart_Klaerung', 'nachricht' => '{sp2} jagt dem Steilpass von {sp1} nach, doch {sp3} erreicht ihn zuerst. Der Keeper klärt mit dem Fuß und verhindert so eine klare Torchance.'),
			array('aktion' => 'Torwart_Klaerung', 'nachricht' => 'Die Abwehr ist nach dem Pass von {sp1} überspielt. {sp3} verlässt entschlossen seinen Strafraum und befördert den Ball unmittelbar vor {sp2} aus der Gefahrenzone.'),
			array('aktion' => 'Torwart_Klaerung', 'nachricht' => '{sp3} übernimmt die Rolle des letzten Verteidigers: Der Torwart kommt dem startenden {sp2} entgegen und klärt den langen Ball von {sp1} mit einem Befreiungsschlag.'),
			array('aktion' => 'Einwurf_Sicher', 'nachricht' => '{sp1} führt den Einwurf ruhig auf {sp2} aus. Der Empfänger löst sich kurz von {sp3}, kontrolliert den Ball und hält den Angriff an der Seitenlinie am Leben.'),
			array('aktion' => 'Einwurf_Sicher', 'nachricht' => '{sp2} bietet sich mit einer kurzen Gegenbewegung an. {sp1} findet ihn per Einwurf, anschließend wird der Ball unter dem Druck von {sp3} sauber behauptet.'),
			array('aktion' => 'Einwurf_Sicher', 'nachricht' => 'Keine unnötige Hektik beim Einwurf: {sp1} wartet auf den Laufweg von {sp2}. Der Ball kommt sicher an und die Mannschaft kann neu aufbauen.'),
			array('aktion' => 'Einwurf_Sicher', 'nachricht' => '{sp1} wirft präzise in den Fuß von {sp2}. Mit {sp4} als nächster Anspielstation bleibt die Mannschaft trotz des anlaufenden {sp3} in Ballbesitz.'),
			array('aktion' => 'Einwurf_Schnell', 'nachricht' => '{sp1} reagiert sofort und führt den Einwurf aus, bevor sich der Gegner sortieren kann. {sp2} nimmt Tempo auf und trägt den Ball in den freien Raum.'),
			array('aktion' => 'Einwurf_Schnell', 'nachricht' => 'Schnell geschaltet von {sp1}: Der Einwurf erreicht {sp2} in der Bewegung. {sp3} kommt zu spät in den Zweikampf und muss hinterherlaufen.'),
			array('aktion' => 'Einwurf_Schnell', 'nachricht' => '{sp1} erkennt die offene Seite und wirft ohne Verzögerung auf {sp2} ein. Über {sp4} kann die Szene direkt in einen Angriff übergehen.'),
			array('aktion' => 'Einwurf_Schnell', 'nachricht' => 'Während die Abwehr noch diskutiert, hat {sp1} den Ball bereits zu {sp2} gebracht. Der schnelle Einwurf verschafft der Mannschaft mehrere Meter Raumgewinn.'),
			array('aktion' => 'Einwurf_Lang', 'nachricht' => '{sp1} nimmt mehrere Schritte Anlauf und schleudert den Ball weit in die Gefahrenzone. {sp2} steigt gegen {sp3} hoch, während {sp4} auf den zweiten Ball lauert.'),
			array('aktion' => 'Einwurf_Lang', 'nachricht' => 'Der lange Einwurf von {sp1} wirkt beinahe wie eine Flanke. {sp2} verlängert unter Bedrängnis von {sp3}, im Zentrum entsteht eine unübersichtliche Situation.'),
			array('aktion' => 'Einwurf_Lang', 'nachricht' => '{sp1} bringt den Einwurf mit viel Wucht bis in den Strafraum. {sp2} versucht sich von {sp3} zu lösen und die Hereingabe für {sp4} abzulegen.'),
			array('aktion' => 'Einwurf_Lang', 'nachricht' => 'Weit in den gegnerischen Sechzehner: {sp1} sucht mit dem Einwurf gezielt {sp2}. {sp3} hält körperlich dagegen, der zweite Ball bleibt gefährlich.'),
			array('aktion' => 'Einwurf_Ballverlust', 'nachricht' => 'Der Einwurf von {sp1} gerät zu ungenau. {sp2} erreicht den Ball nicht, weil {sp3} aufmerksam dazwischengeht und sofort den Gegenangriff einleitet.'),
			array('aktion' => 'Einwurf_Ballverlust', 'nachricht' => '{sp1} findet keine sichere Lösung und wirft unter Druck auf {sp2}. {sp3} antizipiert das Zuspiel, gewinnt den Ball und dreht die Spielrichtung um.'),
			array('aktion' => 'Einwurf_Ballverlust', 'nachricht' => '{sp2} wird beim Einwurf von {sp1} eng zugestellt. {sp3} kommt vor den Zielspieler, übernimmt den Ball und beendet den kurzen Ballbesitz.'),
			array('aktion' => 'Einwurf_Ballverlust', 'nachricht' => 'Missverständnis an der Seitenlinie: {sp1} wirft in den Lauf, {sp2} bleibt stehen. {sp3} nutzt die offene Situation und erobert den Ball.'),
			array('aktion' => 'Einwurf_Zweikampf_gewonnen', 'nachricht' => '{sp1} wirft auf {sp2} ein. Der Zielspieler schirmt den Ball gegen {sp3} ab, gewinnt das körperliche Duell und legt kontrolliert auf {sp4} ab.'),
			array('aktion' => 'Einwurf_Zweikampf_gewonnen', 'nachricht' => 'Unmittelbar nach dem Einwurf von {sp1} setzt {sp3} den Empfänger unter Druck. {sp2} bleibt stabil, behauptet den Ball und hält die Aktion am Leben.'),
			array('aktion' => 'Einwurf_Zweikampf_gewonnen', 'nachricht' => '{sp2} verarbeitet den Einwurf von {sp1} mit dem Rücken zum Tor. Gegen {sp3} setzt er sich durch und öffnet anschließend den Weg für {sp4}.'),
			array('aktion' => 'Einwurf_Zweikampf_gewonnen', 'nachricht' => 'Der Einwurf wird zur direkten Duellsituation. {sp2} gewinnt sie gegen {sp3}, nimmt den zweiten Ball mit und verschafft seiner Mannschaft neuen Raum.'),
			array('aktion' => 'Einwurf_Zweikampf_verloren', 'nachricht' => '{sp1} sucht {sp2} per Einwurf. {sp3} bleibt eng am Zielspieler, entscheidet den folgenden Zweikampf für sich und bringt den Ball unter Kontrolle.'),
			array('aktion' => 'Einwurf_Zweikampf_verloren', 'nachricht' => '{sp2} kann den Einwurf von {sp1} nicht sauber festmachen. {sp3} setzt robust nach, gewinnt das Duell und leitet den Ballbesitzwechsel ein.'),
			array('aktion' => 'Einwurf_Zweikampf_verloren', 'nachricht' => 'Nach dem Einwurf entsteht an der Linie ein intensiver Zweikampf. {sp3} drängt {sp2} vom Ball und verhindert die geplante Ablage auf {sp4}.'),
			array('aktion' => 'Einwurf_Zweikampf_verloren', 'nachricht' => '{sp1} bringt den Ball auf {sp2}, doch {sp3} hat den Laufweg gelesen. Der Verteidiger geht entschlossen ins Duell und gewinnt den Ball.'),
			array('aktion' => 'Tor_Einwurf', 'nachricht' => 'Tor durch {sp1}! Der Einwurf wird schnell verlängert, {sp2} bereitet die zweite Aktion vor und der Schütze vollendet, bevor {sp3} reagieren kann.'),
			array('aktion' => 'Tor_Einwurf', 'nachricht' => 'Aus einem zunächst harmlosen Einwurf entsteht plötzlich höchste Gefahr. {sp2} findet {sp1} im Strafraum, der den Ball an {sp3} vorbei ins Netz setzt.'),
			array('aktion' => 'Tor_Einwurf', 'nachricht' => 'Die Abwehr bekommt den langen Einwurf nicht geklärt. {sp1} reagiert beim zweiten Ball am schnellsten und trifft aus kurzer Distanz gegen {sp3}.'), 
			array('aktion' => 'Tor_Einwurf', 'nachricht' => 'Ein sauber vorbereiteter Spielzug nach dem Einwurf: {sp2} legt ab, {sp1} nimmt den Ball direkt und lässt Torwart {sp3} keine Abwehrchance.'),
			array('aktion' => 'Tor_Einwurf', 'nachricht' => 'Der schnelle Einwurf zieht die Defensive auseinander. {sp1} stößt in die freie Zone, erhält die Vorlage von {sp2} und vollendet präzise.'),
			array('aktion' => 'Tor_Einwurf', 'nachricht' => 'Die Mannschaft hält den Ball nach dem Einwurf geschickt im Spiel. Über {sp2} gelangt er zu {sp1}, dessen Abschluss unhaltbar im Eck einschlägt.'),
		);
	}

	/** Aus RTF „Champions Manager“-Korpus gekürzt/Platzhalter-korrekt (Auszug); Wettbewerb/Phase all/all. */
	private static function _richBundledRows() {
		$rows = array(
			array('aktion' => 'Angriff_Ballgewinn_Eingeleitet', 'nachricht' => '{sp1} gewinnt den Ball gegen {sp2} und leitet sofort den nächsten Angriff ein.'),
			array('aktion' => 'Angriff_Ballgewinn_Eingeleitet', 'nachricht' => 'Ballgewinn von {sp1} gegen {sp2} – jetzt schaltet die Mannschaft schnell um.'),
			array('aktion' => 'Angriff_Pass_Abgefangen', 'nachricht' => '{sp1} will den Ball auf {sp2} spielen, doch {sp3} liest den Pass und fängt ihn ab.'),
			array('aktion' => 'Angriff_Pass_Abgefangen', 'nachricht' => '{sp3} geht aufmerksam dazwischen: Der Pass von {sp1} auf {sp2} kommt nicht an.'),
			array('aktion' => 'Angriff_Abschluss_Gehalten', 'nachricht' => '{sp1} eröffnet den Angriff, {sp2} findet {sp3} – doch {sp4} pariert den Abschluss.'),
			array('aktion' => 'Angriff_Abschluss_Gehalten', 'nachricht' => 'Nach der Einleitung von {sp1} setzt {sp2} den Schützen {sp3} ein. {sp4} ist zur Stelle.'),
			array('aktion' => 'Angriff_Abschluss_Daneben', 'nachricht' => '{sp1} leitet die Szene ein, {sp2} spielt auf {sp3}. Der Abschluss geht am Tor von {sp4} vorbei.'),
			array('aktion' => 'Angriff_Abschluss_Daneben', 'nachricht' => 'Die Kombination über {sp1} und {sp2} bringt {sp3} zum Abschluss – der Ball verfehlt das Tor.'),
			array('aktion' => 'Angriff_Abschluss_Geblockt', 'nachricht' => '{sp1} stößt den Angriff an, {sp2} legt für {sp3} auf – {sp4} blockt den Abschluss.'),
			array('aktion' => 'Angriff_Abschluss_Geblockt', 'nachricht' => 'Nach der Kombination über {sp1} und {sp2} zieht {sp3} ab – doch {sp4} steht genau richtig.'),
			array('aktion' => 'Angriff_Tor_Kombination', 'nachricht' => '{sp1} eröffnet den Angriff, {sp2} bereitet für {sp3} vor – Tor! {sp4} ist machtlos.'),
			array('aktion' => 'Angriff_Tor_Kombination', 'nachricht' => 'Ein zusammenhängender Spielzug: von {sp1} über {sp2} zu {sp3}, der gegen {sp4} vollendet.'),
			array('aktion' => 'Tor_Fehlpass_Abwehr', 'nachricht' => 'Tor durch {sp1}! Ein katastrophaler Abwehrfehler — der Ball springt dem Verteidiger unglücklich über den Schuh, {sp1} vollendet eiskalt.'),
			array('aktion' => 'Tor_Fehlpass_Abwehr', 'nachricht' => 'Torschuss von {sp1}! Ein günstiger Ballverlust in der Abwehr, der Stürmer steht allein vor dem Tor und schlägt ein.'),
			array('aktion' => 'Tor_Fehlpass_Abwehr', 'nachricht' => 'Und da ist das Tor für {sp1}! Die Abwehr bringt den Ball nicht sauber weg, zu kurz gepasst — {sp1} schnappt sich das Leder.'),
			array('aktion' => 'Tor_Fehlpass_Abwehr', 'nachricht' => 'Tor für das Team von {sp1}! Folgenschwerer Fehlpass in der Defensive, {sp1} netzt aus kurzer Distanz.'),
			array('aktion' => 'Tor_Fehlpass_Abwehr', 'nachricht' => 'Tor für {sp1}! Verworrenes Duell in der Abwehr, Ballverlust — Abschluss unhaltbar ins obere Eck.'),
			array('aktion' => 'Tor_mit_vorlage_Koerperteil', 'nachricht' => 'Tor! {sp1} lenkt mit der Brust nach Vorarbeit von {sp2} über die Linie.'),
			array('aktion' => 'Tor_mit_vorlage_Koerperteil', 'nachricht' => 'Tor durch {sp1}! Nach einem strammen Ball von {sp2} trifft die Schulter — der Keeper ist machtlos.'),
			array('aktion' => 'Tor_mit_vorlage_Koerperteil', 'nachricht' => 'Glückstor: {sp1} drückt mit dem Knie rein, {sp2} hatte vorbereitet.'),
			array('aktion' => 'Tor_mit_vorlage_Koerperteil', 'nachricht' => 'Abfälschung! {sp1} profitiert, die Vorarbeit kam von {sp2}.'),
			array('aktion' => 'Tor_Torlinientechnik', 'nachricht' => 'Tor! {sp1} jubelt — die Torlinientechnik bestätigt: der Ball war drin!'),
			array('aktion' => 'Tor_Torlinientechnik', 'nachricht' => 'Netzgewitter für {sp1}! Kurze Überprüfung, dann gilt der Treffer offiziell.'),
			array('aktion' => 'Tor_Torlinientechnik', 'nachricht' => 'Der Schiri nickt — {sp1}s Treffer zählt nach GLT-Einsatz.'),
			array('aktion' => 'Tor_Torlinientechnik', 'nachricht' => 'Stadion atmet auf: Tor für {sp1}, Technik sagt knapp drüber.'),
			array('aktion' => 'Karte_rot_Taetlichkeit', 'nachricht' => 'Schock! {sp1} sieht Rot wegen Tätlichkeit — der Schiri hat keine Wahl.'),
			array('aktion' => 'Karte_rot_Taetlichkeit', 'nachricht' => 'Platzverweis für {sp1}: eskalierte Szene, Tätlichkeit.'),
			array('aktion' => 'Karte_rot_Taetlichkeit', 'nachricht' => 'Rote Karte für {sp1} — Fair-Play-Grenze überschritten.'),
			array('aktion' => 'Tor_mit_vorlage_Torlinientechnik', 'nachricht' => 'Tor für {sp1} nach Vorlage von {sp2}! GLT bestätigt knapp drin.'),
			array('aktion' => 'Ecke_kein_Tor', 'nachricht' => 'Ecke — Kopfballchance, aber kein Tor für {ma1}.'),
			array('aktion' => 'Ecke_kein_Tor', 'nachricht' => 'Standardsituation {ma1}: Hereingabe, Abwehr klärt.'),
			array('aktion' => 'Torschuss_kein_Tor_Torlinientechnik', 'nachricht' => 'Torschuss {sp1}! GLT sagt: keine vollständige Linienüberquerung — kein Tor.'),
			array('aktion' => 'Torschuss_auf_Tor_VAR_kein_Tor', 'nachricht' => '{sp1} trifft scheinbar — VAR greift, Treffer wird aberkannt.'),
		);
		foreach (self::_generatedFlowRows() as $r) {
			$rows[] = $r;
		}
		foreach (self::_generatedSetPieceRows() as $r) {
			$rows[] = $r;
		}
		return $rows;
	}

	private static function _generatedFlowRows() {
		$out = array();
		$sets = array(
			'Duell_vor_Abschluss_gewonnen' => array(
				'{sp1} nimmt Tempo auf, setzt sich gegen {sp2} durch und schafft sich den Abschluss.',
				'Starkes Eins-gegen-eins von {sp1}: {sp2} kommt nicht in den Zweikampf, der Schuss ist frei.',
				'{sp1} behauptet den Ball im Strafraum, dreht sich an {sp2} vorbei und zieht ab.',
				'Kurzer Antritt von {sp1}, {sp2} verliert den Zugriff — Abschlusschance.',
				'{sp1} gewinnt das direkte Duell gegen {sp2}; jetzt wird es gefährlich.',
				'Gute Körpertäuschung von {sp1}, {sp2} ist geschlagen und der Weg zum Tor offen.',
				'{sp1} setzt sich robust durch, {sp2} kann nur noch hinterherlaufen.',
				'Feine Bewegung von {sp1}: Das Duell mit {sp2} geht klar an den Angreifer.',
				'{sp1} bleibt trotz engem Kontakt stabil und kommt gegen {sp2} zum Abschluss.',
				'{sp1} löst sich stark aus dem Zweikampf mit {sp2} und sucht sofort den Schuss.',
			),
			'Duell_vor_Abschluss_verloren' => array(
				'{sp1} sucht den Abschluss, aber {sp2} stellt den Körper rein und stoppt die Aktion.',
				'{sp2} liest die Bewegung von {sp1} früh und nimmt ihm den Ball vor dem Schuss ab.',
				'{sp1} kommt im direkten Duell nicht vorbei, {sp2} klärt mit gutem Timing.',
				'Das war zu durchsichtig: {sp2} blockt {sp1} noch vor dem Abschluss.',
				'{sp1} will sich Platz verschaffen, doch {sp2} bleibt eng dran und gewinnt den Zweikampf.',
				'Starke Defensivaktion von {sp2}; {sp1} verliert den Ball in aussichtsreicher Lage.',
				'{sp2} bleibt auf den Beinen und nimmt {sp1} die Schussbahn.',
				'{sp1} zögert einen Moment zu lange, {sp2} ist dazwischen.',
				'Der Abschluss bahnt sich an, aber {sp2} blockt {sp1} sauber weg.',
				'{sp1} versucht es im Eins-gegen-eins, {sp2} gewinnt dieses Duell klar.',
			),
			'Pass_daneben_Kombination' => array(
				'{sp1} sucht den Doppelpass mit {sp2}, aber das Zuspiel ist einen Schritt zu steil.',
				'Die Kombination wirkt gut vorbereitet, doch {sp1} spielt {sp2} in den Rücken.',
				'{sp1} will den Angriff schnell machen, findet {sp2} aber nicht sauber.',
				'Kurzes Kombinationsspiel, dann der Fehler: Der Pass von {sp1} auf {sp2} kommt nicht an.',
				'{sp1} spielt in den engen Raum, {sp2} startet anders — Ballverlust.',
				'Eine gute Idee von {sp1}, aber der Pass auf {sp2} ist zu ungenau.',
				'{sp1} versucht die direkte Ablage, doch {sp2} kann den Ball nicht kontrollieren.',
				'Im Zentrum wird es eng: {sp1} verpasst den richtigen Moment für {sp2}.',
				'{sp1} will den schnellen Wandpass, doch {sp2} erreicht das Zuspiel nicht.',
				'Der Angriff stockt, weil {sp1} den Kombinationspass auf {sp2} zu hart spielt.',
			),
			'Pass_daneben_Langball' => array(
				'{sp1} schlägt den langen Ball auf {sp2}, aber die Kugel segelt ins Aus.',
				'Der Diagonalball von {sp1} ist mutig, für {sp2} aber nicht erreichbar.',
				'{sp1} sucht mit einem langen Zuspiel die Tiefe — {sp2} kommt nicht mehr heran.',
				'Langer Ball von {sp1}, zu viel Druck dahinter, {sp2} kann nur abbremsen.',
				'{sp1} verlagert weit auf {sp2}, doch der Pass ist zu unpräzise.',
				'Der hohe Ball von {sp1} landet zwischen den Linien, {sp2} ist geschlagen.',
				'{sp1} versucht den Ball hinter die Kette, aber {sp2} startet zu spät.',
				'Zu lang gespielt: {sp1} findet {sp2} nicht, der Gegner baut neu auf.',
				'{sp1} setzt auf den schnellen langen Ball, doch {sp2} kommt nicht in den Lauf.',
				'Der Seitenwechsel per Langball misslingt, {sp1} erreicht {sp2} nicht.',
			),
			'Seitenwechsel' => array(
				'{sp1} verlagert das Spiel mit Übersicht auf die andere Seite.',
				'Seitenwechsel von {sp1}; das Team öffnet jetzt den Raum auf außen.',
				'{sp1} nimmt den Kopf hoch und bringt den Ball auf die freie Seite.',
				'Guter Rhythmuswechsel: {sp1} zieht das Spiel breit.',
				'{sp1} erkennt die freie Bahn und verlagert sauber.',
				'Das Spiel kippt auf die andere Seite, eingeleitet von {sp1}.',
				'{sp1} löst den Druck mit einem kontrollierten Seitenwechsel.',
				'Breit gemacht: {sp1} bringt den Ball raus auf die gegenüberliegende Seite.',
			),
			'pressing_interception' => array(
				'{sp1} läuft früh an und erobert den Ball im Pressing.',
				'Starkes Gegenpressing: {sp1} stellt den Passweg zu und gewinnt den Ball.',
				'{sp1} setzt sofort nach, zwingt den Gegner zum Fehler und schnappt sich den Ball.',
				'Früher Ballgewinn durch {sp1}; das Pressing greift.',
				'{sp1} liest den Aufbau und fängt den Ball im Mittelfeld ab.',
				'Hoher Druck zahlt sich aus: {sp1} erobert die Kugel.',
				'{sp1} geht energisch drauf und holt den Ball für sein Team zurück.',
				'Pressingfalle zugeschnappt: {sp1} gewinnt den Ball.',
			),
			'Ecke' => array(
				'Ecke für {ma1}: {sp1} bringt den Ball scharf in Richtung {sp2}.',
				'{sp1} tritt die Ecke, {sp2} läuft am ersten Pfosten ein.',
				'Standardsituation für {ma1}: Die Ecke von {sp1} sucht {sp2}.',
				'{sp1} hebt den Ball in den Strafraum, {sp2} lauert im Getümmel.',
				'Eckballvariante: {sp1} spielt hoch auf den zweiten Pfosten zu {sp2}.',
				'{ma1} bekommt eine Ecke, {sp1} legt sich den Ball zurecht.',
			),
			'Tor_mit_vorlage' => array(
				'Tor! {sp2} spielt genau im richtigen Moment, {sp1} vollendet.',
				'{sp1} trifft nach feiner Vorarbeit von {sp2}.',
				'Starker Angriff: {sp2} legt auf, {sp1} schiebt ein.',
				'Tor für {ma1}! {sp1} nutzt die Vorlage von {sp2}.',
				'{sp2} findet die Lücke, {sp1} bleibt vor dem Tor ruhig.',
			),
			'Tor_mit_vorlage_Ecke' => array(
				'Tor nach Ecke! {sp2} bringt den Ball, {sp1} ist in der Luft zuerst dran.',
				'Eckballtreffer: {sp1} verwertet die Hereingabe von {sp2}.',
				'{sp2} schlägt die Ecke gefährlich, {sp1} drückt den Ball über die Linie.',
				'Standard sitzt: Ecke von {sp2}, Abschluss von {sp1}, Tor.',
				'{sp1} steigt am höchsten und trifft nach der Ecke von {sp2}.',
			),
			'Tor_mit_vorlage_Flanke' => array(
				'Flanke von {sp2}, {sp1} kommt perfekt eingelaufen und trifft.',
				'{sp2} bringt den Ball von außen, {sp1} vollendet direkt.',
				'Tor über die Flanke: {sp2} serviert, {sp1} verwandelt.',
				'{sp1} ist nach der Hereingabe von {sp2} schneller als sein Gegenspieler.',
			),
			'Tor_mit_vorlage_Konter' => array(
				'Schneller Konter: {sp2} steckt durch, {sp1} bleibt eiskalt.',
				'{ma1} schaltet blitzschnell um, {sp2} legt für {sp1} auf.',
				'Kontertor! {sp1} trifft nach sauberem Zuspiel von {sp2}.',
				'{sp2} treibt den Umschaltmoment an, {sp1} macht ihn rein.',
			),
			'Tor_Kopfball' => array(
				'{sp1} gewinnt das Luftduell und köpft den Ball ins Tor.',
				'Kopfballtor! {sp1} steigt hoch und trifft platziert.',
				'{sp1} setzt sich im Strafraum durch und nickt ein.',
				'Hoher Ball, perfektes Timing: {sp1} trifft per Kopf.',
			),
			'Torschuss_kein_Tor_TW_haelt' => array(
				'{sp1} schießt platziert, aber {sp2} ist schnell unten und hält.',
				'Gute Parade von {sp2}: Der Abschluss von {sp1} war nicht ungefährlich.',
				'{sp1} zwingt {sp2} zur Reaktion, doch der Keeper bleibt Sieger.',
				'{sp2} macht sich breit und entschärft den Schuss von {sp1}.',
			),
			'Freistoss_Tor_per_Direkt' => array(
				'Direkter Freistoß von {sp1} — der Ball schlägt ein!',
				'{sp1} zirkelt den Freistoß über die Mauer ins Tor.',
				'Traumfreistoß! {sp1} lässt {sp2} keine Chance.',
				'{sp1} nimmt Maß und trifft direkt per Freistoß.',
			),
			'Freistoss_daneben_neben_Tor' => array(
				'{sp1} schlenzt den Freistoß knapp am Pfosten vorbei.',
				'Freistoß von {sp1}, {sp2} schaut hinterher — knapp daneben.',
				'{sp1} sucht das Eck, verfehlt das Tor aber um wenige Zentimeter.',
				'Der Freistoß von {sp1} senkt sich zu spät.',
			),
			'Elfmeter_TW_haelt' => array(
				'{sp1} tritt an, aber {sp2} ahnt die Ecke und hält den Elfmeter.',
				'Elfmeter gehalten! {sp2} bleibt lange stehen und pariert gegen {sp1}.',
				'{sp1} scheitert vom Punkt, {sp2} reißt die Arme hoch.',
				'{sp2} gewinnt das Nervenduell gegen {sp1}.',
			),
			'Elfmeter_daneben' => array(
				'{sp1} setzt den Elfmeter neben das Tor.',
				'Der Strafstoß von {sp1} geht vorbei, {sp2} wäre wohl nicht mehr rangekommen.',
				'{sp1} verzieht vom Punkt deutlich.',
				'Elfmeter vergeben: {sp1} trifft das Tor nicht.',
			),
		);
		unset($sets['Duell_vor_Abschluss_gewonnen'], $sets['Duell_vor_Abschluss_verloren']);
		foreach ($sets as $aktion => $messages) {
			foreach ($messages as $msg) {
				$out[] = array('aktion' => $aktion, 'nachricht' => $msg);
			}
		}
		return $out;
	}

	private static function _generatedSetPieceRows() {
		$out = array();

		$pre = array(
			'88. Minute und später,',
			'In der Schlussphase dieser Partie,',
			'Die Uhr läuft gegen das zurückliegende Team,',
			'Späte Standardlage unter höchstem Druck,',
			'Jetzt wird es zur Alles-oder-nichts-Situation,',
		);
		$goaliePush = array(
			'Torwart {sp1} rückt bei der Standardsituation mit auf und besetzt den Strafraum als zusätzliche Anspielstation.',
			'{sp1} verlässt den eigenen Strafraum und positioniert sich vorne zwischen den Verteidigern.',
			'{sp1} schaltet sich aktiv in die Standardoffensive ein und geht auf den zweiten Ball.',
			'Der Keeper {sp1} wird als zusätzlicher Zielspieler für die Hereingabe eingebunden.',
			'{sp1} geht das volle Risiko mit und rückt für den Standard in den gegnerischen Strafraum vor.',
		);
		self::_addGeneratedRows($out, 'Torwart bei Standard vorne', $pre, $goaliePush, 32);

		$goalieScores = array(
			'Torwarttor! {sp1} bleibt nach dem Standard vorne und drückt den Ball aus kurzer Distanz über die Linie.',
			'Das Stadion steht: {sp1} ist aufgerückt und vollendet die zweite Aktion im Fünfmeterraum.',
			'{sp1} reagiert am schnellsten auf den Abpraller und erzielt als Torwart den Treffer.',
			'Die Hereingabe wird verlängert, {sp1} steht richtig und trifft in der Schlussphase.',
			'TV-reif: Keeper {sp1} im Strafraum, Abschluss im Getümmel, Tor!',
		);
		$goalieScores2 = array(
			'Die Abwehr klärt nicht sauber, {sp1} setzt nach und schiebt aus kurzer Distanz ein.',
			'Maximales Risiko, maximaler Effekt: {sp1} belohnt das Aufrücken mit dem Tor.',
			'Im dichten Strafraumverkehr behält {sp1} die Ruhe und trifft präzise.',
			'Der Keeper wird zur Sturmspitze: {sp1} verwertet die Standardsituation.',
			'Kein Zufall, sondern konsequentes Nachsetzen: {sp1} trifft in der zweiten Welle.',
		);
		self::_addGeneratedRows($out, 'Torwarttor bei Standard vorne', $goalieScores, $goalieScores2, 30);

		$emptyNetA = array(
			'Leeres Tor auf der Gegenseite,',
			'Der aufgerückte Torwart fehlt im Rückraum,',
			'Nach misslungenem Standard ist die Restverteidigung offen,',
			'Ballverlust bei hohem Risiko, der Kasten ist unbesetzt,',
			'Sofortiger Umschaltmoment für das verteidigende Team,',
		);
		$emptyNetB = array(
			'{sp1} hebt den Kopf und trifft mit einem Distanzschuss in den verwaisten Kasten.',
			'{sp1} entscheidet sich aus großer Entfernung für den direkten Abschluss — ins leere Tor.',
			'{sp1} erkennt die offene Torlinie sofort und vollendet mit Ruhe aus der Tiefe.',
			'{sp1} schließt den Konter per Weitschuss in das unbewachte Tor ab.',
			'{sp1} nutzt den Moment, zieht aus der Distanz ab und bestraft das Risiko konsequent.',
		);
		self::_addGeneratedRows($out, 'Gegentor bei Torwartstandard vorne', $emptyNetA, $emptyNetB, 34);

		$fkAssistA = array(
			'Der Freistoß wird nicht direkt abgeschlossen:',
			'Einstudierte Variante bei ruhendem Ball:',
			'Sachlich stark gelöst in der Standardsituation:',
			'Kommentatorenton: kluger Freistoß-Mechanismus:',
			'Exaktes Timing bei der Ausführung:',
		);
		$fkAssistB = array(
			'{sp2} legt klug quer, {sp1} vollendet aus aussichtsreicher Position.',
			'{sp2} serviert präzise in den Lauf von {sp1}, der kontrolliert abschließt.',
			'{sp2} spielt in den Rücken der Abwehr, {sp1} nimmt direkt und trifft.',
			'{sp2} legt in den Rückraum ab, {sp1} setzt den Abschluss platziert.',
			'{sp2} täuscht den Direktschuss an und bedient {sp1}, der konsequent verwertet.',
		);
		self::_addGeneratedRows($out, 'Tor nach Vorlage Freistoß', $fkAssistA, $fkAssistB, 36);

		$lateDeciderA = array(
			'Späte Minute, enger Spielstand,',
			'In der Schlussphase dieser Partie,',
			'Unter maximalem Ergebnisdruck,',
			'Kurz vor dem Ende,',
			'Im entscheidenden Moment,',
		);
		$lateDeciderB = array(
			'{sp1} trifft und setzt ein mögliches Entscheidungssignal.',
			'der Treffer von {sp1} könnte den Wettbewerb jetzt kippen.',
			'{sp1} erzielt das Tor, das in diesem Kontext enormen Wert hat.',
			'{sp1} bringt sein Team mit einem späten Treffer in die Pole-Position.',
			'dieser Treffer von {sp1} verändert die Ausgangslage unmittelbar.',
		);
		self::_addGeneratedRows($out, 'Spätes Entscheidungstor', $lateDeciderA, $lateDeciderB, 28);

		$whistleA = array(
			'Der Schiedsrichter schaut auf die Uhr,',
			'Keine weitere Aktion mehr,',
			'Unmittelbar nach dem Treffer,',
			'Das Stadion hält den Atem an,',
			'Die Schlussphase ist vorbei,',
		);
		$whistleB = array(
			'und pfeift die Partie direkt ab.',
			'dann ertönt der sofortige Schlusspfiff.',
			'Schlusspfiff — das war die letzte Szene.',
			'der Abpfiff kommt ohne weitere Fortsetzung.',
			'und beendet das Spiel unmittelbar.',
		);
		self::_addGeneratedRows($out, 'Schlusspfiff nach Entscheidungstor', $whistleA, $whistleB, 26);

		return $out;
	}

	private static function _addGeneratedRows(array &$out, $aktion, array $partsA, array $partsB, $targetCount) {
		$count = 0;
		foreach ($partsA as $a) {
			foreach ($partsB as $b) {
				$out[] = array('aktion' => $aktion, 'nachricht' => trim($a . ' ' . $b));
				$count++;
				if ($count >= (int) $targetCount) {
					return;
				}
			}
		}
	}
}
