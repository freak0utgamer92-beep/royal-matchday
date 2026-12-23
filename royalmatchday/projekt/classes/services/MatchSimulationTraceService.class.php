<?php

/**
 * Decision trace for the productive match engine.
 *
 * Full tracing follows the global admin setting, unless an individual match
 * explicitly overrides it in the trace target table.
 */
final class MatchSimulationTraceService {
	const TARGET_TABLE = 'match_simulation_trace_target';
	const TRACE_TABLE = 'match_simulation_trace';
	const RETENTION_SECONDS = 14400;

	private static $connections = array();
	private static $enabled = array();
	private static $sequence = array();
	private static $dbWritable = array();
	const PREVIEW_PAYLOAD_BYTES = 65536;
	const PREVIEW_TOTAL_BYTES = 2097152;
	private static $previewLimited = false;
	const MAX_RECORD_PAYLOAD_BYTES = 65536;
	const MAX_FALLBACK_FILE_BYTES = 16777216;
	const MAX_MATCH_TRACE_ROWS = 1000;
	private static $budgetCache = array();

	private static function databaseBudgetAvailable(DbConnection $db) {
		$key = spl_object_hash($db);
		if (array_key_exists($key, self::$budgetCache)) return self::$budgetCache[$key];
		$expiry = null;
		try {
			// MySQL 8 caches table sizes for 24h, including pre-TRUNCATE values.
			$r = $db->connection->query("SHOW SESSION VARIABLES LIKE 'information_schema_stats_expiry'");
			$setting = $r ? $r->fetch_assoc() : null;
			if ($r) $r->free();
			if ($setting) {
				$expiry = (int)$setting['Value'];
				$db->connection->query('SET SESSION information_schema_stats_expiry=0');
			}
			$r = $db->connection->query("SELECT data_length+index_length AS bytes FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='match_simulation_trace'");
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) $r->free();
			return self::$budgetCache[$key] = ($row && (int)$row['bytes'] < 268435456);
		} catch (Throwable $e) { return self::$budgetCache[$key] = false; }
		finally {
			if ($expiry !== null) {
				try { $db->connection->query('SET SESSION information_schema_stats_expiry=' . $expiry); }
				catch (Throwable $ignored) {}
			}
		}
	}

	private static function emergencyPaused() {
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(dirname(__DIR__));
		return is_file($base . '/generated/trace-db-paused.flag');
	}

	public static function boundedDiagnosticPayload(array $payload) {
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (is_string($json) && strlen($json) <= self::MAX_RECORD_PAYLOAD_BYTES) return $payload;
		return array('trace_payload_omitted'=>true, 'original_bytes'=>is_string($json)?strlen($json):null,
			'sha256'=>is_string($json)?hash('sha256',$json):null,
			'reason'=>'Diagnostic payload exceeds 64 KiB; physical event ledger is unchanged.');
	}

	public static function previewWasLimited() { return self::$previewLimited; }

	public static function attach(DbConnection $db, SimulationMatch $match) {
		if (self::emergencyPaused()) return false;
		$matchId = (int) $match->id;
		if ($matchId < 1 || (defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE)
            || !self::seniorMatch($db,$matchId)) {
			return false;
		}
		$schema=self::schemaAvailable($db);
		$targetState = $schema?self::targetState($db, $matchId):null;
		self::$enabled[$matchId] = $targetState === null ? self::automaticEnabled() : $targetState;
		if (!self::$enabled[$matchId]) {
			return false;
		}
		$databaseWritable=$schema && self::databaseBudgetAvailable($db);
		self::$connections[$matchId] = $db;
		self::$dbWritable[$matchId] = $databaseWritable;
		self::$sequence[$matchId] = max($schema?self::maxSequence($db,$matchId):0,self::maxFileSequence($matchId));
		self::record($match, 'engine', 'trace_attached', 'info', '', '',
			'Trace ist fuer dieses Spiel aktiv.', self::contextPayload($match));
		self::recordTacticalMatchup($match);
		return true;
	}

	public static function isEnabled(SimulationMatch $match) {
        if (defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE) return false;
		$matchId = (int) $match->id;
		return !self::emergencyPaused() && $matchId > 0 && !empty(self::$enabled[$matchId]) && isset(self::$connections[$matchId]);
	}

	public static function automaticEnabled() {
		// The global expert setting is the default for every match which has no
		// per-match override. Cast to int first: the string "0" is truthy in PHP.
		return (int) getConfig('sim_match_trace_auto_enabled') === 1;
	}

	public static function isMatchEnabled(DbConnection $db, $matchId) {
		if (self::suspensionReason($db) !== null || !self::seniorMatch($db,(int)$matchId)) return false;
		$state = self::targetState($db, max(1, (int) $matchId));
		return $state === null ? self::automaticEnabled() : $state;
	}

    public static function seniorMatch(DbConnection $db,int $matchId): bool {
        return (bool)self::scalar($db,"SELECT 1 FROM spiel M
            JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            LEFT JOIN liga L ON L.id=M.liga_id
            WHERE M.id=$matchId AND COALESCE(H.is_reserve,0)=0
                AND COALESCE(G.is_reserve,0)=0 AND COALESCE(L.is_reserve,0)=0 LIMIT 1",0);
    }

	public static function suspensionReason(DbConnection $db) {
		if (self::emergencyPaused()) return 'Diagnosetraces und automatischer JSON-Export sind durch generated/trace-db-paused.flag pausiert. Diese Datei erst nach bestaetigtem Schreibzugriff in FileZilla umbenennen. Bereits geloeschte Trace-Daten werden nicht rekonstruiert.';
		// A database budget restriction switches to bounded file tracing; it is not a global pause.
		return null;
	}

	/** Explicit administrator action only; never called by a match worker. */
	public static function resumeEmergencyPause() {
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(dirname(__DIR__));
		$flag = $base . '/generated/trace-db-paused.flag';
		if (!is_file($flag)) return;
		$backup = $flag . '.resumed-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
		if (!rename($flag, $backup)) throw new RuntimeException('Diagnosepause konnte nicht aufgehoben werden: Schreibrechte im generated-Ordner prüfen.');
	}

	public static function generatedRelativePath($matchId) {
		return 'generated/match-engine-traces/match-' . max(1, (int) $matchId) . '.json';
	}

	public static function generatedReadableRelativePath($matchId) {
		return 'generated/match-engine-traces/match-' . max(1, (int) $matchId) . '-trace.txt';
	}

	public static function ensureReadableGeneratedFile($matchId) {
		$matchId = max(1, (int) $matchId);
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$jsonFile = $base . '/' . self::generatedRelativePath($matchId);
		$readableFile = $base . '/' . self::generatedReadableRelativePath($matchId);
		if (is_file($readableFile)) {
			return true;
		}
		if (!is_file($jsonFile)) {
			return false;
		}
		// Old exports can be hundreds of MB. Never decode those in an admin request.
		if ((int) @filesize($jsonFile) > 4194304) return false;
		$document = json_decode((string) @file_get_contents($jsonFile), true);
		if (!is_array($document)) {
			return false;
		}
		return @file_put_contents($readableFile, self::buildReadableTrace($document), LOCK_EX) !== false;
	}

	public static function record(
		SimulationMatch $match,
		$feature,
		$decision,
		$status = 'info',
		$requestedKey = '',
		$resolvedKey = '',
		$reason = '',
		array $payload = array()
	) {
		if (!self::isEnabled($match)) {
			return false;
		}
		$matchId = (int) $match->id;
		$db = self::$connections[$matchId];
		$seq = isset(self::$sequence[$matchId]) ? (int) self::$sequence[$matchId] + 1 : 1;
		self::$sequence[$matchId] = $seq;
		if ($seq > self::MAX_MATCH_TRACE_ROWS) self::$dbWritable[$matchId]=false;
		$phase = strlen((string) ($match->phase ?? '')) ? (string) $match->phase : self::phaseForMinute((int) $match->minute);
		$payload = self::boundedDiagnosticPayload($payload);
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (!is_string($json)) {
			$json = '{}';
		}
		$minute = max(0, (int) $match->minute);
		$created = time();
		$feature = substr((string) $feature, 0, 48);
		$decision = substr((string) $decision, 0, 64);
		$status = substr((string) $status, 0, 20);
		$requestedKey = substr((string) $requestedKey, 0, 191);
		$resolvedKey = substr((string) $resolvedKey, 0, 191);
		$reason = substr((string) $reason, 0, 1000);
		$row = array(
			'match_id' => $matchId,
			'minute' => $minute,
			'sequence_no' => $seq,
			'phase' => $phase,
			'feature_key' => $feature,
			'decision_key' => $decision,
			'status_key' => $status,
			'requested_key' => $requestedKey,
			'resolved_key' => $resolvedKey,
			'reason_text' => $reason,
			'payload' => $payload,
			'created_at' => $created,
		);
		if (isset(self::$dbWritable[$matchId]) && !self::$dbWritable[$matchId]) {
			return self::appendGeneratedTraceRow($matchId, $row);
		}
		try {
			$stmt = $db->connection->prepare(
				'INSERT INTO `' . self::TRACE_TABLE . '` '
				. '(`match_id`,`minute`,`sequence_no`,`phase`,`feature_key`,`decision_key`,`status_key`,'
				. '`requested_key`,`resolved_key`,`reason_text`,`payload_json`,`created_at`) '
				. 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
			);
			if (!$stmt) {
				self::$dbWritable[$matchId] = false;
				return self::appendGeneratedTraceRow($matchId, $row);
			}
			$stmt->bind_param(
				'iiissssssssi',
				$matchId,
				$minute,
				$seq,
				$phase,
				$feature,
				$decision,
				$status,
				$requestedKey,
				$resolvedKey,
				$reason,
				$json,
				$created
			);
			$ok = $stmt->execute();
			$stmt->close();
			if (!$ok) {
				self::$dbWritable[$matchId] = false;
				return self::appendGeneratedTraceRow($matchId, $row);
			}
			return true;
		} catch (Throwable $e) {
			self::$dbWritable[$matchId] = false;
			$row['status_key'] = 'fallback';
			$row['reason_text'] = trim($row['reason_text'] . ' Trace-DB nicht beschreibbar: ' . $e->getMessage());
			return self::appendGeneratedTraceRow($matchId, $row);
		}
	}

	/**
	 * Schreibt gezielte Fehler-/Reparaturdiagnosen auch ohne aktivierten Volltrace.
	 * Erfolgreiche Standardaktionen erzeugen weiterhin keine Trace-Daten.
	 */
	public static function recordDiagnostic(
		DbConnection $db,
		$matchId,
		$minute,
		$feature,
		$decision,
		$status,
		$reason,
		array $payload = array()
	) {
		if (self::emergencyPaused() || !self::databaseBudgetAvailable($db)) return false;
		$payload = self::boundedDiagnosticPayload($payload);
		$matchId = (int) $matchId;
		if ($matchId < 1 || !self::seniorMatch($db,$matchId)) {
			return false;
		}
		$minute = max(0, (int) $minute);
		$feature = substr((string) $feature, 0, 48);
		$decision = substr((string) $decision, 0, 64);
		if (self::schemaAvailable($db)) {
			$featureEsc = $db->connection->real_escape_string($feature);
			$decisionEsc = $db->connection->real_escape_string($decision);
			$duplicate = @$db->connection->query(
				'SELECT `id` FROM `' . self::TRACE_TABLE . '` WHERE `match_id`=' . $matchId
				. ' AND `minute`=' . $minute . " AND `feature_key`='" . $featureEsc
				. "' AND `decision_key`='" . $decisionEsc . "' LIMIT 1"
			);
			$alreadyRecorded = $duplicate && (int) $duplicate->num_rows > 0;
			if ($duplicate) {
				$duplicate->free();
			}
			if ($alreadyRecorded) {
				return true;
			}
		}
		$sequence = self::schemaAvailable($db) ? self::maxSequence($db, $matchId) + 1 : 1;
		if ($sequence > self::MAX_MATCH_TRACE_ROWS) return false;
		$row = array(
			'match_id' => $matchId,
			'minute' => $minute,
			'sequence_no' => $sequence,
			'phase' => self::phaseForMinute($minute),
			'feature_key' => $feature,
			'decision_key' => $decision,
			'status_key' => substr((string) $status, 0, 20),
			'requested_key' => '',
			'resolved_key' => '',
			'reason_text' => substr((string) $reason, 0, 1000),
			'payload' => $payload,
			'created_at' => time(),
		);
		if (!self::schemaAvailable($db)) {
			return self::appendGeneratedTraceRow($matchId, $row);
		}
		$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (!is_string($json)) {
			$json = '{}';
		}
		try {
			$stmt = $db->connection->prepare(
				'INSERT INTO `' . self::TRACE_TABLE . '` '
				. '(`match_id`,`minute`,`sequence_no`,`phase`,`feature_key`,`decision_key`,`status_key`,'
				. '`requested_key`,`resolved_key`,`reason_text`,`payload_json`,`created_at`) '
				. 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
			);
			if (!$stmt) {
				return self::appendGeneratedTraceRow($matchId, $row);
			}
			$phase = (string) $row['phase'];
			$featureKey = (string) $row['feature_key'];
			$decisionKey = (string) $row['decision_key'];
			$statusKey = (string) $row['status_key'];
			$requested = '';
			$resolved = '';
			$reasonText = (string) $row['reason_text'];
			$createdAt = (int) $row['created_at'];
			$stmt->bind_param('iiissssssssi', $matchId, $minute, $sequence, $phase, $featureKey,
				$decisionKey, $statusKey, $requested, $resolved, $reasonText, $json, $createdAt);
			$ok = $stmt->execute();
			$stmt->close();
			return $ok ? true : self::appendGeneratedTraceRow($matchId, $row);
		} catch (Throwable $e) {
			$row['reason_text'] = trim($row['reason_text'] . ' Trace-DB nicht beschreibbar: ' . $e->getMessage());
			return self::appendGeneratedTraceRow($matchId, $row);
		}
	}

	public static function minuteStart(SimulationMatch $match) {
		return self::record($match, 'engine', 'minute_start', 'info', '', '',
			'Minutenkontext vor den Aktionen.', self::contextPayload($match));
	}

	public static function beforeAction(SimulationMatch $match, $actionName, $actionIndex) {
		if (!self::isEnabled($match)) {
			return array();
		}
		$snapshot = self::stateSnapshot($match);
		self::record($match, 'engine', 'action_selected', 'triggered', (string) $actionName,
			(string) $actionName, 'Die Aktionsgewichtung hat diese Aktion ausgewaehlt.', array(
				'action_index' => (int) $actionIndex,
				'before' => $snapshot,
			));
		return $snapshot;
	}

	public static function afterAction(SimulationMatch $match, $actionName, array $before) {
		if (!self::isEnabled($match)) {
			return;
		}
		$after = self::stateSnapshot($match);
		$delta = self::snapshotDelta($before, $after);
		$visible = count($delta) > 0;
		self::record(
			$match,
			'engine',
			'action_resolved',
			$visible ? 'triggered' : 'info',
			(string) $actionName,
			(string) $actionName,
			$visible
				? 'Die Aktion hat den Spielzustand oder eine Statistik veraendert.'
				: 'Kein sichtbarer Zustandswechsel; die Aktion kann dennoch interne Wahrscheinlichkeiten beeinflusst haben.',
			array('delta' => $delta, 'after' => $after)
		);
	}

	public static function probabilityAdjustment(SimulationMatch $match, $feature, $decision, array $before, array $after, $reason) {
		if ($before === $after) {
			return;
		}
		self::record($match, $feature, $decision, 'replaced', '', '', $reason, array(
			'before' => $before,
			'after' => $after,
		));
	}

	public static function substitutionCheck(SimulationMatch $match, SimulationTeam $team, $removedBefore) {
		if (!self::isEnabled($match)) {
			return;
		}
		$removedAfter = count((array) $team->removedPlayers);
		if ($removedAfter <= (int) $removedBefore) {
			return;
		}
		self::record(
			$match,
			'substitutions',
			'substitution_check',
			'triggered',
			'planned_or_forced_substitution',
			'player_replaced_or_removed',
			'Die Wechselpruefung hat die Mannschaftsbesetzung veraendert.',
			array('team_id' => (int) $team->id, 'team' => (string) $team->name,
				'removed_before' => (int) $removedBefore, 'removed_after' => $removedAfter)
		);
	}

	public static function enable(DbConnection $db, $matchId, $adminId = 0) {
		self::requireSchema($db);
		$matchId = max(1, (int) $matchId);
		if (!self::seniorMatch($db,$matchId)) throw new DomainException('Engine-Traces stehen nur für Profispiele zur Verfügung.');
		$adminId = max(0, (int) $adminId);
		$now = time();
		$expires = 0;
		$sql = 'INSERT INTO `' . self::TARGET_TABLE . '` '
			. '(`match_id`,`enabled`,`created_by`,`created_at`,`expires_at`) VALUES ('
			. $matchId . ',1,' . $adminId . ',' . $now . ',' . $expires . ') '
			. 'ON DUPLICATE KEY UPDATE `enabled`=1,`created_by`=VALUES(`created_by`),'
			. '`created_at`=VALUES(`created_at`),`expires_at`=VALUES(`expires_at`)';
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Trace konnte nicht aktiviert werden: ' . $db->connection->error);
		}
		unset(self::$enabled[$matchId]);
	}

	public static function disable(DbConnection $db, $matchId) {
		self::requireSchema($db);
		$matchId = max(1, (int) $matchId);
		$now = time();
		$sql = 'INSERT INTO `' . self::TARGET_TABLE . '` '
			. '(`match_id`,`enabled`,`created_by`,`created_at`,`expires_at`) VALUES ('
			. $matchId . ',0,0,' . $now . ',0) ON DUPLICATE KEY UPDATE `enabled`=0,`expires_at`=0';
		$db->connection->query($sql);
		unset(self::$enabled[$matchId], self::$connections[$matchId]);
	}

	public static function clear(DbConnection $db, $matchId) {
		self::requireSchema($db);
		$matchId = max(1, (int) $matchId);
		$db->connection->query('DELETE FROM `' . self::TRACE_TABLE . '` WHERE `match_id`=' . $matchId);
		unset(self::$sequence[$matchId]);
	}

	public static function loadTrace(DbConnection $db, $matchId, $limit = 4000) {
		self::$previewLimited = false;
		if (!self::schemaAvailable($db)) {
			return array();
		}
		$matchId = max(1, (int) $matchId);
		$limit = max(1, min(10000, (int) $limit));
		$rows = array();
		$bytes = 0;
		$result = $db->connection->query(
			'SELECT `id`,`match_id`,`minute`,`sequence_no`,`phase`,`feature_key`,`decision_key`, '
			. '`status_key`,`requested_key`,`resolved_key`,`reason_text`,`created_at`, '
			. 'OCTET_LENGTH(`payload_json`) AS payload_bytes, '
			. 'LEFT(`payload_json`,' . (self::PREVIEW_PAYLOAD_BYTES + 1) . ') AS payload_json '
			. 'FROM `' . self::TRACE_TABLE . '` WHERE `match_id`=' . $matchId
			. ' ORDER BY `minute` ASC,`sequence_no` ASC LIMIT ' . $limit,
			MYSQLI_USE_RESULT
		);
		while ($result && ($row = $result->fetch_assoc())) {
			$size = (int) $row['payload_bytes'];
			if ($size > self::PREVIEW_PAYLOAD_BYTES || $bytes + $size > self::PREVIEW_TOTAL_BYTES) {
				self::$previewLimited = true;
				$payload = array('_preview_omitted' => true, 'payload_bytes' => $size,
					'note' => 'Rohdaten nur in der Vorschau ausgelassen; DB und Export bleiben vollstaendig.');
			} else {
				$bytes += $size;
				$payload = json_decode((string) $row['payload_json'], true);
			}
			unset($row['payload_json']);
			$row['payload'] = is_array($payload) ? $payload : array();
			$rows[] = $row;
		}
		if ($result) {
			$result->free();
		}
		return $rows;
	}

	public static function finalizeMatch(SimulationMatch $match) {
		if (!self::isEnabled($match)) {
			return false;
		}
		self::record($match, 'engine', 'match_completed', 'triggered', 'match', 'completed',
			'Das Spiel ist beendet; Rohdaten und lesbarer Trace werden automatisch exportiert.', self::contextPayload($match));
		$matchId = (int) $match->id;
		$db = self::$connections[$matchId];
		$document = array(
			'format' => 'ftg-match-engine-trace-v1',
			'exported_at' => date('c'),
			'match' => array(
				'id' => $matchId,
				'type' => (string) $match->type,
				'minute' => (int) $match->minute,
				'score' => $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals(),
				'home' => self::teamContext($match->homeTeam),
				'guest' => self::teamContext($match->guestTeam),
			),
		);
		try {
			return self::exportTraceRows(self::iterateTraceRows($db, $matchId), $document);
		} catch (Throwable $e) {
			// Diagnostics must not prevent the completed match from being saved.
			error_log('[trace-export-error] match_id=' . $matchId . ' ' . $e->getMessage());
			return false;
		}
	}

	private static function iterateTraceRows(DbConnection $db, $matchId) {
		if (self::schemaAvailable($db)) {
			$result = $db->connection->query('SELECT * FROM `' . self::TRACE_TABLE
				. '` WHERE `match_id`=' . (int) $matchId . ' ORDER BY `minute`,`sequence_no`', MYSQLI_USE_RESULT);
			if (!$result && (!isset(self::$dbWritable[$matchId]) || self::$dbWritable[$matchId])) {
				throw new RuntimeException('Trace-Abfrage fehlgeschlagen.');
			}
			if ($result) {
				try {
					while ($row = $result->fetch_assoc()) yield $row;
				} finally { $result->free(); }
			}
		}
		// Include the file fallback as well as successfully persisted earlier rows.
		if (isset(self::$dbWritable[$matchId]) && !self::$dbWritable[$matchId]) {
			$path = self::generatedLiveTracePath($matchId);
			$handle = is_file($path) ? @fopen($path, 'rb') : false;
			if ($handle) {
				try {
					while (($line = fgets($handle)) !== false) {
						$row = json_decode($line, true);
						if (is_array($row)) yield $row;
					}
				} finally { fclose($handle); }
			}
		}
	}

	/** Streaming export: one raw row at a time, no full decoded trace in RAM. */
	public static function exportTraceRows(iterable $rows, array $document) {
		$matchId = max(1, (int) ($document['match']['id'] ?? 0));
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$dir = $base . '/generated/match-engine-traces';
		if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
			throw new RuntimeException('Trace-Exportverzeichnis nicht beschreibbar.');
		}
		$paths = array();
		$handles = array();
		try {
			foreach (array('json', 'body', 'txt') as $kind) {
				$path = tempnam($dir, '.trace-');
				if ($path === false) throw new RuntimeException('Trace-Tempdatei fehlgeschlagen.');
				$paths[$kind] = $path;
				$handles[$kind] = fopen($path, 'w+b');
				if (!$handles[$kind]) throw new RuntimeException('Trace-Tempdatei nicht beschreibbar.');
			}
			$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
			$counts = array('triggered'=>0,'replaced'=>0,'fallback'=>0,'suppressed'=>0,'error'=>0,'info'=>0);
			$aggregate = array('features'=>array(), 'decisions'=>array(), 'expected'=>0, 'attention'=>0);
			$header = json_encode($document, $flags);
			self::writeAll($handles['json'], substr($header, 0, -1) . ',"trace":[');
			$first = true;
			foreach ($rows as $row) {
				$payload = isset($row['payload_json']) ? (string) $row['payload_json']
					: json_encode((array) ($row['payload'] ?? array()), $flags);
				if ($payload === '') $payload = '{}';
				unset($row['payload_json'], $row['payload']);
				$encoded = json_encode($row, $flags);
				self::writeAll($handles['json'], ($first ? '' : ',') . substr($encoded, 0, -1)
					. ',"payload":' . $payload . '}');
				$first = false;
				$status = isset($counts[$row['status_key'] ?? '']) ? $row['status_key'] : 'info';
				$counts[$status]++;
				self::aggregateReadableRow($aggregate, $row);
				self::writeAll($handles['body'], self::readableRow($row, $payload));
			}
			self::writeAll($handles['json'], '],"summary":' . json_encode($counts, $flags) . '}');
			$document['summary'] = $counts;
			$document['_aggregate'] = $aggregate;
			$document['trace'] = array();
			self::writeAll($handles['txt'], self::buildReadableTrace($document));
			rewind($handles['body']);
			if (stream_copy_to_stream($handles['body'], $handles['txt']) === false) {
				throw new RuntimeException('Lesbarer Trace konnte nicht kopiert werden.');
			}
			foreach ($handles as $handle) fclose($handle);
			$handles = array();
			if (!rename($paths['json'], $dir . '/match-' . $matchId . '.json')) {
				throw new RuntimeException('JSON-Trace konnte nicht veroeffentlicht werden.');
			}
			if (!rename($paths['txt'], $dir . '/match-' . $matchId . '-trace.txt')) {
				throw new RuntimeException('Lesbarer Trace konnte nicht veroeffentlicht werden.');
			}
			return true;
		} finally {
			foreach ($handles as $handle) if (is_resource($handle)) fclose($handle);
			foreach ($paths as $path) if (is_file($path)) @unlink($path);
		}
	}

	private static function writeAll($handle, $text) {
		$length = strlen($text);
		$offset = 0;
		while ($offset < $length) {
			$written = fwrite($handle, substr($text, $offset));
			if (!$written) throw new RuntimeException('Trace-Schreibfehler (Dateirechte/Speicherplatz).');
			$offset += $written;
		}
	}

	private static function generatedLiveTracePath($matchId) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		return $base . '/generated/match-engine-traces/match-' . max(1, (int) $matchId) . '-live.jsonl';
	}
	private static function maxFileSequence($matchId) {
		$path=self::generatedLiveTracePath($matchId);$handle=is_file($path)?@fopen($path,'rb'):false;$max=0;
		if(!$handle)return 0;
		while(($line=fgets($handle))!==false){$row=json_decode($line,true);$max=max($max,(int)($row['sequence_no']??0));}
		fclose($handle);return $max;
	}

	private static function appendGeneratedTraceRow($matchId, array $row) {
		if (self::emergencyPaused()) return false;
		$path = self::generatedLiveTracePath($matchId);
		$dir = dirname($path);
		if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
			return false;
		}
		$line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (!is_string($line)) {
			return false;
		}
		clearstatcache(true, $path);
		if ((is_file($path) ? (int)filesize($path) : 0) + strlen($line) + 1 > self::MAX_FALLBACK_FILE_BYTES) {
			error_log('[trace-file-budget] match='.$matchId.' limit=16MiB');return false;
		}
		$ok=@file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX) !== false;
		if(!$ok)error_log('[trace-file-write-error] match='.$matchId.' directory not writable');
		return $ok;
	}

	private static function loadGeneratedTraceRows($matchId, $limit = 10000) {
		$path = self::generatedLiveTracePath($matchId);
		if (!is_file($path) || !is_readable($path)) {
			return array();
		}
		$limit = max(1, min(10000, (int) $limit));
		$rows = array();
		$fh = @fopen($path, 'rb');
		if (!$fh) {
			return array();
		}
		while (!feof($fh) && count($rows) < $limit) {
			$line = fgets($fh);
			if (!is_string($line) || trim($line) === '') {
				continue;
			}
			$row = json_decode($line, true);
			if (is_array($row)) {
				$rows[] = $row;
			}
		}
		fclose($fh);
		return $rows;
	}

	private static function buildReadableTrace(array $document) {
		$match = (array) ($document['match'] ?? array());
		$summary = (array) ($document['summary'] ?? array());
		$trace = (array) ($document['trace'] ?? array());
		$featureCounts = array();
		$decisionCounts = array();
		$expected = 0;
		$attention = 0;
		foreach ($trace as $row) {
			$feature = (string) ($row['feature_key'] ?? 'unknown');
			$status = (string) ($row['status_key'] ?? 'info');
			$decision = (string) ($row['decision_key'] ?? '');
			$reason = (string) ($row['reason_text'] ?? '');
			$key = $feature . ' | ' . $status;
			$featureCounts[$key] = isset($featureCounts[$key]) ? $featureCounts[$key] + 1 : 1;
			$decisionKey = $feature . ' | ' . $decision . ' | ' . $status . ' | ' . $reason;
			$decisionCounts[$decisionKey] = isset($decisionCounts[$decisionKey]) ? $decisionCounts[$decisionKey] + 1 : 1;
			$isExpected = ($feature === 'weather' && $status === 'replaced')
				|| ($feature === 'substitutions' && $status === 'suppressed')
				|| ($feature === 'discipline' && $decision === 'foul_card_roll' && $status === 'suppressed')
				|| ($feature === 'injuries' && $decision === 'injury_roll' && $status === 'suppressed')
				|| ($feature === 'var' && in_array($decision, array('video_review_roll', 'video_review_decision'), true) && $status === 'suppressed')
				|| ($feature === 'ticker' && $decision === 'ambient_visibility' && $status === 'suppressed')
				|| ($feature === 'goalkeeper' && $decision === 'action_constraint' && $status === 'suppressed')
				// Keep older traces readable while new traces use the explicit feature.
				|| ($feature === 'formation' && $decision === 'goalkeeper_action_constraint' && $status === 'fallback');
			if ($isExpected) {
				$expected++;
			} elseif ($status === 'error' || $status === 'fallback'
					|| ($feature === 'ticker' && $status === 'suppressed')) {
				$attention++;
			}
		}
		if (isset($document['_aggregate'])) {
			$featureCounts = $document['_aggregate']['features'];
			$decisionCounts = $document['_aggregate']['decisions'];
			$expected = $document['_aggregate']['expected'];
			$attention = $document['_aggregate']['attention'];
		}
		arsort($featureCounts);
		arsort($decisionCounts);
		$lines = array();
		$lines[] = 'Timeline Spiel #' . (int) ($match['id'] ?? 0);
		$lines[] = 'Wettbewerb: ' . (string) ($match['type'] ?? '');
		$lines[] = 'Ergebnis: ' . (string) ($match['score'] ?? '');
		$lines[] = 'Exportiert: ' . (string) ($document['exported_at'] ?? '');
		$lines[] = '';

		// Tactical analysis if present
		$tactics = null;
		if (isset($document['match']['tactics']) && is_array($document['match']['tactics'])) {
			$tactics = $document['match']['tactics'];
		} else {
			foreach ($trace as $row) {
				if ((string) ($row['feature_key'] ?? '') === 'tactics' && (string) ($row['decision_key'] ?? '') === 'tactical_matchup' && is_array($row['payload'] ?? null)) {
					$tactics = $row['payload'];
					break;
				}
			}
		}
		if (is_array($tactics) && isset($tactics['home'], $tactics['guest'])) {
			$lines[] = '==================================================';
			$lines[] = 'TAKTIK- & FORMATIONS-DIAGNOSE (MATCHUP & ANWEISUNGEN)';
			$lines[] = '==================================================';
			$h = (array) $tactics['home'];
			$g = (array) $tactics['guest'];
			$m = (array) ($tactics['matchup'] ?? array());
			$lines[] = 'HEIM: ' . ($h['name'] ?? 'Heim') . ' | Formation: ' . ($h['preset_label'] ?? $h['preset'] ?? 'Standard') . ' (' . ($h['setup'] ?? '') . ')';
			if (!empty($h['ratings'])) {
				$lines[] = '  Bewertung: Off ' . ($h['ratings']['offense'] ?? '-') . '/10 | Def ' . ($h['ratings']['defense'] ?? '-') . '/10 | Ctrl ' . ($h['ratings']['control'] ?? '-') . '/10 | Risk ' . ($h['ratings']['risk'] ?? '-') . '/10';
			}
			$lines[] = '  Taktik: Def=' . ($h['tactic_def'] ?? '-') . ' | Mid=' . ($h['tactic_mid'] ?? '-') . ' | Att=' . ($h['tactic_att'] ?? '-') . ' | Pressing=' . implode('/', (array) ($h['pressing'] ?? array()));
			$lines[] = '';
			$lines[] = 'GAST: ' . ($g['name'] ?? 'Gast') . ' | Formation: ' . ($g['preset_label'] ?? $g['preset'] ?? 'Standard') . ' (' . ($g['setup'] ?? '') . ')';
			if (!empty($g['ratings'])) {
				$lines[] = '  Bewertung: Off ' . ($g['ratings']['offense'] ?? '-') . '/10 | Def ' . ($g['ratings']['defense'] ?? '-') . '/10 | Ctrl ' . ($g['ratings']['control'] ?? '-') . '/10 | Risk ' . ($g['ratings']['risk'] ?? '-') . '/10';
			}
			$lines[] = '  Taktik: Def=' . ($g['tactic_def'] ?? '-') . ' | Mid=' . ($g['tactic_mid'] ?? '-') . ' | Att=' . ($g['tactic_att'] ?? '-') . ' | Pressing=' . implode('/', (array) ($g['pressing'] ?? array()));
			$lines[] = '';
			$lines[] = 'MATCHUP-KRÄFTEVERHÄLTNIS:';
			$lines[] = '  Formations-Modifikator: Heim ' . sprintf('%+d%%', (int) ($m['formation_modifier_home'] ?? 0)) . ' | Gast ' . sprintf('%+d%%', (int) ($m['formation_modifier_guest'] ?? 0));
			$lines[] = '  Mittelfeld-Verhältnis: Delta ' . sprintf('%+d Spieler', (int) ($m['midfield_delta'] ?? 0));
			$lines[] = '  Fluegelduell: Heim-Drang vs Gast-Absicherung ' . sprintf('%+d', (int) ($m['wing_clash_home'] ?? 0)) . ' | Gast-Drang vs Heim-Absicherung ' . sprintf('%+d', (int) ($m['wing_clash_guest'] ?? 0));
			$lines[] = '  Zentrumsduell: ' . sprintf('%+d', (int) ($m['central_clash'] ?? 0));
			$lines[] = '  Strafraum vs Restabsicherung: Heim ' . sprintf('%+d', (int) ($m['box_clash_home'] ?? 0)) . ' | Gast ' . sprintf('%+d', (int) ($m['box_clash_guest'] ?? 0));
			$lines[] = '';
			if (!empty($tactics['diagnostics'])) {
				$lines[] = 'TAKTIK-DIAGNOSE & WARNUNGEN:';
				foreach ((array) $tactics['diagnostics'] as $diag) {
					$prefix = strtoupper((string) ($diag['type'] ?? 'INFO'));
					$lines[] = '  [' . $prefix . '] ' . ($diag['title'] ?? '') . ': ' . ($diag['message'] ?? '');
				}
				$lines[] = '';
			}
			$lines[] = '==================================================';
			$lines[] = '';
		}
		$lines[] = 'ROHSTATUS';
		$lines[] = 'Ausgeloest: ' . (int) ($summary['triggered'] ?? 0);
		$lines[] = 'Ersetzt: ' . (int) ($summary['replaced'] ?? 0);
		$lines[] = 'Fallback: ' . (int) ($summary['fallback'] ?? 0);
		$lines[] = 'Unterdrueckt: ' . (int) ($summary['suppressed'] ?? 0);
		$lines[] = 'Fehler: ' . (int) ($summary['error'] ?? 0);
		$lines[] = 'Info: ' . (int) ($summary['info'] ?? 0);
		$lines[] = '';
		$lines[] = 'DIAGNOSE-EINORDNUNG';
		$lines[] = 'Erwartete Modifikationen/Leerlaufpruefungen: ' . $expected;
		$lines[] = 'Pruefbeduerftige Fallbacks/Unterdrueckungen: ' . $attention;
		$lines[] = 'Hinweis: Wetter-Anpassungen, faire Zweikaempfe, nicht faellige Wechsel, nicht eingetretene Verletzungen und Torwart-Passschutz sind normale Engine-Entscheidungen.';
		$lines[] = '';
		$lines[] = 'FEATURE-MATRIX';
		$lines[] = "Anzahl\tFeature | Status";
		foreach ($featureCounts as $key => $amount) {
			$lines[] = $amount . "\t" . $key;
		}
		$lines[] = '';
		$lines[] = 'HAEUFIGSTE ENTSCHEIDUNGEN';
		$lines[] = "Anzahl\tFeature | Entscheidung | Status | Grund";
		foreach (array_slice($decisionCounts, 0, 60, true) as $key => $amount) {
			$lines[] = $amount . "\t" . str_replace(array("\r", "\n", "\t"), ' ', $key);
		}
		$lines[] = '';
		$lines[] = 'VOLLSTAENDIGE TIMELINE';
		$lines[] = 'Min.\t#\tPhase\tStatus\tFeature\tEntscheidung\tAngefordert\tVerwendet\tGrund\tRohdaten';
		foreach ($trace as $row) {
			$payload = json_encode((array) ($row['payload'] ?? array()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$values = array(
				(int) ($row['minute'] ?? 0),
				(int) ($row['sequence_no'] ?? 0),
				(string) ($row['phase'] ?? ''),
				(string) ($row['status_key'] ?? ''),
				(string) ($row['feature_key'] ?? ''),
				(string) ($row['decision_key'] ?? ''),
				(string) ($row['requested_key'] ?? ''),
				(string) ($row['resolved_key'] ?? ''),
				(string) ($row['reason_text'] ?? ''),
				is_string($payload) ? $payload : '{}',
			);
			$values = array_map(function ($value) {
				return str_replace(array("\r", "\n", "\t"), ' ', (string) $value);
			}, $values);
			$lines[] = implode("\t", $values);
		}
		return implode(PHP_EOL, $lines) . PHP_EOL;
	}

	private static function aggregateReadableRow(array &$aggregate, array $row) {
		$feature = (string) ($row['feature_key'] ?? 'unknown');
		$status = (string) ($row['status_key'] ?? 'info');
		$decision = (string) ($row['decision_key'] ?? '');
		$key = $feature . ' | ' . $status;
		$aggregate['features'][$key] = ($aggregate['features'][$key] ?? 0) + 1;
		// Reasons may be unique per row: bound the diagnostic summary, not the trace.
		$key = $feature . ' | ' . $decision . ' | ' . $status . ' | ' . ($row['reason_text'] ?? '');
		if (!isset($aggregate['decisions'][$key]) && count($aggregate['decisions']) >= 512) {
			$key = '[weitere unterschiedliche Entscheidungsgruende]';
		}
		$aggregate['decisions'][$key] = ($aggregate['decisions'][$key] ?? 0) + 1;
		$expected = ($feature === 'weather' && $status === 'replaced')
			|| ($feature === 'substitutions' && $status === 'suppressed')
			|| ($feature === 'discipline' && $decision === 'foul_card_roll' && $status === 'suppressed')
			|| ($feature === 'injuries' && $decision === 'injury_roll' && $status === 'suppressed')
			|| ($feature === 'var' && in_array($decision, array('video_review_roll', 'video_review_decision'), true) && $status === 'suppressed')
			|| ($feature === 'ticker' && $decision === 'ambient_visibility' && $status === 'suppressed')
			|| ($feature === 'goalkeeper' && $decision === 'action_constraint' && $status === 'suppressed')
			|| ($feature === 'formation' && $decision === 'goalkeeper_action_constraint' && $status === 'fallback');
		if ($expected) $aggregate['expected']++;
		elseif ($status === 'error' || $status === 'fallback' || ($feature === 'ticker' && $status === 'suppressed')) {
			$aggregate['attention']++;
		}
	}

	private static function readableRow(array $row, $payload) {
		$values = array($row['minute'] ?? 0, $row['sequence_no'] ?? 0, $row['phase'] ?? '',
			$row['status_key'] ?? '', $row['feature_key'] ?? '', $row['decision_key'] ?? '',
			$row['requested_key'] ?? '', $row['resolved_key'] ?? '', $row['reason_text'] ?? '', $payload);
		return implode("\t", array_map(function ($value) {
			return str_replace(array("\r", "\n", "\t"), ' ', (string) $value);
		}, $values)) . PHP_EOL;
	}

	public static function schemaAvailable(DbConnection $db) {
		if (!$db || !$db->connection) {
			return false;
		}
		foreach (array(self::TARGET_TABLE, self::TRACE_TABLE) as $table) {
			$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists) {
				return false;
			}
		}
		return true;
	}

	public static function featureAudit(DbConnection $db) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$checks = array();
		self::addAudit($checks, 'Formation',
			self::fileContains($base . '/classes/MatchSimulationExecutor.class.php', 'ensureSimulationFormation')
			&& self::fileContains($base . '/classes/SimulationFormationHelper.class.php', 'getSlotPositionCodesForPreset'),
			'Formationen werden vor dem ersten Simulationsschritt validiert; fehlende Aufstellungen nutzen den konfigurierten Ersatzpfad.',
			'Bei Fehlern Aufstellungs-ID, 11 Startspieler und Positionsslots des betroffenen Spiels pruefen.');
		self::addAudit($checks, 'Taktik und Pressing',
			self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'TacticalSystemService::formationMatchupModifier')
			|| self::fileContains($base . '/classes/services/TacticalSystemService.class.php', 'getPlayerStrengthMultiplier'),
			'Formation, Mittelfelddichte, Pressing-Synergie und Spieler-Taktikfit veraendern Aktions- und Staerkewerte.',
			'Falls keine Wirkung sichtbar ist, formationPreset/setup sowie tacticDef/tacticMid/tacticAtt im Trace vergleichen.');
		self::addAudit($checks, 'Spieleranweisungen (Tactics V2)',
			self::fileContains($base . '/classes/services/TacticsV2Service.class.php', 'tendency')
			&& self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'TacticsV2Service::tendency'),
			'Individuelle Spieleranweisungen (Schuss, Dribbling, Pressing, Zweikampf, Tiefe) modulieren Aktionen und Entscheidungen.',
			'Rollen und Anweisungen im Aufstellungseditor pro Spieler einstellen.');
		self::addAudit($checks, 'Wetter',
			self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'MatchWeatherImpact::adjustShootGoal')
			&& self::fileContains($base . '/classes/Simulator.class.php', 'MatchWeatherImpact::applyMinuteFatigue'),
			'Wetter beeinflusst Pass, Abschluss, Dribbling/Zweikampf, Verletzungsrisiko und Hitzeermuedung.',
			'Wetter aktivieren und pruefen, ob weather_type/temp/wind am Spiel gespeichert sind.');
		self::addAudit($checks, 'Schiedsrichter',
			self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'RefereeSimulationBridge::adjustTackleCardProbabilities')
			&& self::fileContains($base . '/classes/DiscreteSpatialMatchStrategy.class.php', 'RefereeSimulationBridge::adjustTackleCardProbabilities'),
			'Schiedsrichterprofil veraendert Karten- und Elfmeterwahrscheinlichkeiten.',
			'Ohne referee_id oder aktives Profil arbeitet die Engine mit neutralen Basiswerten.');
		self::addAudit($checks, 'VAR-Regelentscheidung',
			self::fileContains($base . '/classes/services/LivetickerVarReviewHelper.class.php', 'video_review_decision')
			&& self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'reviewGoalDecision'),
			'Der VAR laeuft auch ohne Schiedsrichter mit neutralen Basisquoten. Gepruefte Tore werden vor Ergebnis- und Statistikverbuchung bestaetigt oder wegen Abseits/Foul aberkannt; ein vorhandenes Schiedsrichterprofil beeinflusst die Pruefquote.',
			'Im Trace video_review_decision sowie source, review_roll, overturn_roll und die verwendete VAR-Textkategorie pruefen.');
		self::addAudit($checks, 'Fouls, Karten und Standards',
			self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', "pTackle['foul']")
			&& self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'ambient_foul_card_roll')
			&& !self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', '(int) $candidate->position'),
			'Die textbasierten Positionen werden typsicher verglichen. Direkte Zweikaempfe und stille Freistoesse erzeugen echte Fouls; Foul ohne Karte, Gelb und Rot sind getrennte Ausgaenge.',
			'Migration 202608080003 ausfuehren und sim_card_foul_check_pct auf etwa 15-25 setzen.');
		self::addAudit($checks, 'Spielerattribute und Spielstile',
			self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'PlayerAttributeSimulationBridge')
			&& self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'PlayerPlayingStyleService'),
			'Positionsattribute und Spielstile greifen in Zweikaempfe, Paesse, Abschluesse und Standards ein.',
			'Bei neutralen Effekten PA-Slots/Playstyle-Slots am Spieler und die jeweiligen Aktivierungssettings pruefen.');
		self::addAudit($checks, 'Mentalitaet und Selbstvertrauen',
			self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', 'PlayerConfidenceService')
			&& self::fileContains($base . '/classes/MatchSimulationExecutor.class.php', 'MentalFactorsService::applyToMatch'),
			'Selbstvertrauen, Druck, Beziehungen und Angst liefern gedeckelte Modifikatoren.',
			'Bei fehlender Wirkung sim_mentality_enabled und gespeicherte Confidence-/Beziehungswerte pruefen.');
		self::addAudit($checks, 'Training und Mitarbeiter',
			self::fileContains($base . '/classes/MatchSimulationExecutor.class.php', 'TrainingCenterService::applyToMatch')
			&& self::fileContains($base . '/classes/MatchSimulationExecutor.class.php', 'getAnalystBonusPct'),
			'Trainingsboosts werden beim Spielstart verbraucht und auf Standards, Verletzungsrisiko und Teamwerte gelegt; Analyst und Stadionsprecher liefern Mannschaftsboni.',
			'Im Minutenkontext training_* sowie analyst_bonus_pct und announcer_home_bonus_pct beider Teams vergleichen.');
		self::addAudit($checks, 'Verletzungen und Wechsel',
			self::fileContains($base . '/classes/Simulator.class.php', 'checkAndExecuteSubstitutions')
			&& self::fileContains($base . '/classes/DefaultSimulationStrategy.class.php', '_tryMatchPlayerInjury'),
			'Geplante und erzwungene Wechsel sowie Kontakt-/Sprintverletzungen sind in den Minutenlauf eingebunden.',
			'Bei Ausfaellen Bank, Wechselminute, Verletzungssettings und Wettbewerbsausnahmen pruefen.');
		self::addAudit($checks, 'Ereignisjournal',
			self::tableExists($db, 'standard_match_event'),
			'Tatsaechliche sichtbare und unsichtbare Engine-Ereignisse koennen dauerhaft gespeichert werden.',
			'Migration 202607280026 ausfuehren, falls die Tabelle fehlt.');
		self::addAudit($checks, 'Entscheidungs-Trace', self::schemaAvailable($db),
			'Der automatische Minuten-Trace speichert Ausloesung, Ersetzung, Fallback und Unterdrueckung und exportiert beendete Spiele als JSON.',
			'Migration 202608080004 ausfuehren, falls die Trace-Tabellen fehlen.');

		$textGroups = array(
			'Karten' => "aktion LIKE 'Karte_%' OR aktion LIKE 'Rot_%'",
			'Freistoesse' => "aktion LIKE 'Freistoss_%' OR aktion LIKE 'Freistoß_%'",
			'Elfmeter' => "aktion LIKE 'Elfmeter_%'",
			'VAR' => "aktion LIKE '%VAR%'",
		);
		foreach ($textGroups as $label => $where) {
			$count = self::scalar($db, 'SELECT COUNT(*) FROM `spiel_text` WHERE ' . $where, 0);
			self::addAudit($checks, 'DB-Texte: ' . $label, $count > 0,
				$count . ' Textzeilen gefunden.',
				$count > 0 ? 'Keine Aktion erforderlich.' : 'Textmigration ausfuehren oder Kategorien im Adminbereich anlegen.');
		}
		return $checks;
	}

	private static function contextPayload(SimulationMatch $match) {
		return array(
			'score' => $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals(),
			'ball_holder' => (($p = $match->getPlayerWithBall()) instanceof SimulationPlayer) ? $p->name : '',
			'weather' => array('type' => $match->weatherType, 'temp_c' => (int) $match->weatherTempC, 'wind_kmh' => (int) $match->weatherWindKmh),
			'referee_attached' => is_array($match->refereeProfile) && count($match->refereeProfile) > 0,
			'home' => self::teamContext($match->homeTeam),
			'guest' => self::teamContext($match->guestTeam),
			'tactics' => self::tacticalAnalysisContext($match),
		);
	}

	private static function teamContext(SimulationTeam $team) {
		$presetId = (string) ($team->formationPreset ?? '');
		$presetLabel = class_exists('TacticalSystemService') ? TacticalSystemService::getPresetLabel($presetId) : $presetId;
		return array(
			'id' => (int) $team->id,
			'name' => (string) $team->name,
			'setup' => (string) $team->setup,
			'formation_preset' => $presetId,
			'formation_preset_label' => $presetLabel,
			'formation_ratings' => class_exists('TacticalSystemService') ? TacticalSystemService::getTeamFormationRatings($team) : array(),
			'formation_structure' => class_exists('TacticalSystemService') ? TacticalSystemService::getTeamFormationStructure($team) : array(),
			'tactic_def' => (string) ($team->tacticDef ?? ''),
			'tactic_mid' => (string) ($team->tacticMid ?? ''),
			'tactic_att' => (string) ($team->tacticAtt ?? ''),
			'pressing' => array((int) $team->pressDef, (int) $team->pressMid, (int) $team->pressAtt),
			'tactics_v2' => class_exists('TacticsV2Service') ? TacticsV2Service::team($team) : null,
			'training_standards_boost_pct' => (float) ($team->trainingStandardsBoostPct ?? 0),
			'training_injury_risk_pct' => (float) ($team->trainingInjuryRiskPct ?? 0),
			'analyst_bonus_pct' => (float) ($team->analystBonusPct ?? 0),
			'announcer_home_bonus_pct' => (float) ($team->announcerHomeBonusPct ?? 0),
			'players' => self::playerCount($team),
		);
	}

	public static function recordTacticalMatchup(SimulationMatch $match) {
		if (!self::isEnabled($match)) {
			return false;
		}
		$context = self::tacticalAnalysisContext($match);
		$hasIssue = false;
		foreach ((array) ($context['diagnostics'] ?? array()) as $diag) {
			if (in_array((string) ($diag['type'] ?? ''), array('warning', 'conflict'), true)) {
				$hasIssue = true;
				break;
			}
		}
		$homePreset = (string) ($context['home']['preset'] ?? 'default');
		$guestPreset = (string) ($context['guest']['preset'] ?? 'default');
		return self::record(
			$match,
			'tactics',
			'tactical_matchup',
			$hasIssue ? 'warning' : 'info',
			$homePreset,
			$guestPreset,
			'Taktisches Matchup, Formationen, Spieler-Anweisungen und automatische Konflikt-/Synergiepruefung analysiert.',
			$context
		);
	}

	public static function tacticalAnalysisContext(SimulationMatch $match) {
		$home = $match->homeTeam;
		$guest = $match->guestTeam;

		$homePreset = (string) ($home->formationPreset ?? '');
		if ($homePreset === '' && class_exists('TacticalSystemService')) {
			$homePreset = (string) TacticalSystemService::presetIdFromSetupString((string) $home->setup);
		}
		$guestPreset = (string) ($guest->formationPreset ?? '');
		if ($guestPreset === '' && class_exists('TacticalSystemService')) {
			$guestPreset = (string) TacticalSystemService::presetIdFromSetupString((string) $guest->setup);
		}
		$homeLabel = class_exists('TacticalSystemService') ? TacticalSystemService::getPresetLabel($homePreset) : $homePreset;
		$guestLabel = class_exists('TacticalSystemService') ? TacticalSystemService::getPresetLabel($guestPreset) : $guestPreset;

		$homeRatings = class_exists('TacticalSystemService') ? TacticalSystemService::getTeamFormationRatings($home) : array();
		$guestRatings = class_exists('TacticalSystemService') ? TacticalSystemService::getTeamFormationRatings($guest) : array();
		$homeStructure = class_exists('TacticalSystemService') ? TacticalSystemService::getTeamFormationStructure($home) : array();
		$guestStructure = class_exists('TacticalSystemService') ? TacticalSystemService::getTeamFormationStructure($guest) : array();

		$formationModHome = class_exists('TacticalSystemService') ? TacticalSystemService::formationMatchupModifier($home, $guest) : 0;
		$formationModGuest = class_exists('TacticalSystemService') ? TacticalSystemService::formationMatchupModifier($guest, $home) : 0;
		$midfieldDelta = class_exists('TacticalSystemService') ? TacticalSystemService::midfieldMatchupDelta($home, $guest) : 0;

		$tacticsV2Home = class_exists('TacticsV2Service') ? TacticsV2Service::team($home) : null;
		$tacticsV2Guest = class_exists('TacticsV2Service') ? TacticsV2Service::team($guest) : null;

		$homePlayers = self::extractTeamPlayerInstructions($home);
		$guestPlayers = self::extractTeamPlayerInstructions($guest);

		$wingClashHome = (int) ($homeStructure['width'] ?? 6) - (int) ($guestStructure['wing_protection'] ?? 6);
		$wingClashGuest = (int) ($guestStructure['width'] ?? 6) - (int) ($homeStructure['wing_protection'] ?? 6);
		$centralClash = (int) ($homeStructure['central_density'] ?? 6) - (int) ($guestStructure['central_density'] ?? 6);
		$boxClashHome = (int) ($homeStructure['box_occupation'] ?? 6) - (int) ($guestStructure['rest_defense'] ?? 6);
		$boxClashGuest = (int) ($guestStructure['box_occupation'] ?? 6) - (int) ($homeStructure['rest_defense'] ?? 6);

		$diagnostics = self::evaluateTacticalDiagnostics(
			$home, $guest, $homeStructure, $guestStructure, $tacticsV2Home, $tacticsV2Guest, $homePlayers, $guestPlayers, $midfieldDelta
		);

		return array(
			'home' => array(
				'team_id' => (int) $home->id,
				'name' => (string) $home->name,
				'setup' => (string) $home->setup,
				'preset' => $homePreset,
				'preset_label' => $homeLabel,
				'ratings' => $homeRatings,
				'structure' => $homeStructure,
				'tactic_def' => (string) ($home->tacticDef ?? ''),
				'tactic_mid' => (string) ($home->tacticMid ?? ''),
				'tactic_att' => (string) ($home->tacticAtt ?? ''),
				'pressing' => array((int) $home->pressDef, (int) $home->pressMid, (int) $home->pressAtt),
				'tactics_v2' => $tacticsV2Home,
				'players' => $homePlayers,
			),
			'guest' => array(
				'team_id' => (int) $guest->id,
				'name' => (string) $guest->name,
				'setup' => (string) $guest->setup,
				'preset' => $guestPreset,
				'preset_label' => $guestLabel,
				'ratings' => $guestRatings,
				'structure' => $guestStructure,
				'tactic_def' => (string) ($guest->tacticDef ?? ''),
				'tactic_mid' => (string) ($guest->tacticMid ?? ''),
				'tactic_att' => (string) ($guest->tacticAtt ?? ''),
				'pressing' => array((int) $guest->pressDef, (int) $guest->pressMid, (int) $guest->pressAtt),
				'tactics_v2' => $tacticsV2Guest,
				'players' => $guestPlayers,
			),
			'matchup' => array(
				'formation_modifier_home' => $formationModHome,
				'formation_modifier_guest' => $formationModGuest,
				'midfield_delta' => $midfieldDelta,
				'wing_clash_home' => $wingClashHome,
				'wing_clash_guest' => $wingClashGuest,
				'central_clash' => $centralClash,
				'box_clash_home' => $boxClashHome,
				'box_clash_guest' => $boxClashGuest,
			),
			'diagnostics' => $diagnostics,
		);
	}

	private static function extractTeamPlayerInstructions(SimulationTeam $team) {
		$out = array();
		foreach (self::players($team) as $player) {
			$info = array(
				'id' => (int) $player->id,
				'name' => (string) $player->name,
				'position' => (string) $player->position,
				'main_position' => (string) $player->mainPosition,
				'role' => '',
				'duty' => '',
				'instructions' => array(),
				'intent' => array(),
			);
			if (class_exists('TacticsV2Service')) {
				$t2 = TacticsV2Service::player($player);
				if (is_array($t2)) {
					$info['role'] = (string) ($t2['role'] ?? '');
					$info['duty'] = (string) ($t2['duty'] ?? '');
					$info['instructions'] = (array) ($t2['instructions'] ?? array());
					$info['intent'] = (array) ($t2['intent'] ?? array());
				}
			}
			$out[] = $info;
		}
		return $out;
	}

	private static function countStrikersInTeam(SimulationTeam $team) {
		$c = 0;
		foreach (self::players($team) as $p) {
			if ($p->position == PLAYER_POSITION_STRIKER) {
				$c++;
			}
		}
		return $c;
	}

	private static function countDefendersInTeam(SimulationTeam $team) {
		$c = 0;
		foreach (self::players($team) as $p) {
			if ($p->position == PLAYER_POSITION_DEFENCE) {
				$c++;
			}
		}
		return $c;
	}

	private static function evaluateTacticalDiagnostics(
		SimulationTeam $home,
		SimulationTeam $guest,
		array $homeStruct,
		array $guestStruct,
		?array $homeV2,
		?array $guestV2,
		array $homePlayers,
		array $guestPlayers,
		$midfieldDelta
	) {
		$diag = array();

		// Check 1: Midfield superiority
		if ($midfieldDelta >= 2) {
			$diag[] = array(
				'team' => 'home',
				'type' => 'synergy',
				'title' => 'Mittelfeld-Dominanz (Heim)',
				'message' => 'Heimteam hat ein Übergewicht von +' . $midfieldDelta . ' Spielern im Mittelfeld (höhere Ballkontrolle, weniger Passfehler).'
			);
		} elseif ($midfieldDelta <= -2) {
			$diag[] = array(
				'team' => 'home',
				'type' => 'warning',
				'title' => 'Mittelfeld-Unterzahl (Heim)',
				'message' => 'Heimteam ist im Mittelfeld mit ' . abs($midfieldDelta) . ' Spielern in Unterzahl (erhöhtes Risiko für Ballverluste im Zentrum).'
			);
		}

		// Check 2: Striker Box Isolation
		$homeStrikers = self::countStrikersInTeam($home);
		$guestDefenders = self::countDefendersInTeam($guest);
		if ($homeStrikers === 1 && ($guestDefenders >= 5 || (int) ($guestStruct['rest_defense'] ?? 0) >= 9)) {
			$diag[] = array(
				'team' => 'home',
				'type' => 'warning',
				'title' => 'Stürmer-Isolation in der Box',
				'message' => 'Alleiniger Stürmer des Heimteams trifft auf eine 5er-Kette / hohe Restabsicherung (' . ($guestStruct['rest_defense'] ?? 0) . '/10). Gefahr: -18% Duell-Malus im Sechzehner.'
			);
		}
		$guestStrikers = self::countStrikersInTeam($guest);
		$homeDefenders = self::countDefendersInTeam($home);
		if ($guestStrikers === 1 && ($homeDefenders >= 5 || (int) ($homeStruct['rest_defense'] ?? 0) >= 9)) {
			$diag[] = array(
				'team' => 'guest',
				'type' => 'warning',
				'title' => 'Stürmer-Isolation in der Box',
				'message' => 'Alleiniger Stürmer des Gastteams trifft auf eine 5er-Kette / hohe Restabsicherung (' . ($homeStruct['rest_defense'] ?? 0) . '/10). Gefahr: -18% Duell-Malus im Sechzehner.'
			);
		}

		// Check 3: High Line without Pressing (Offene Schnittstellen)
		$teams = array(
			array('team' => 'home', 'obj' => $home, 'v2' => $homeV2, 'name' => 'Heimteam'),
			array('team' => 'guest', 'obj' => $guest, 'v2' => $guestV2, 'name' => 'Gastteam'),
		);
		foreach ($teams as $t) {
			$isHighLine = ($t['obj']->tacticDef === 'high_line') || in_array((string) ($t['v2']['defensive_line'] ?? ''), array('high', 'very_high'), true);
			$isPassivePress = ((int) $t['obj']->pressDef === 0) || in_array((string) ($t['v2']['press_intensity'] ?? ''), array('low', 'stand_off'), true);
			if ($isHighLine && $isPassivePress) {
				$diag[] = array(
					'team' => $t['team'],
					'type' => 'conflict',
					'title' => 'Taktischer Widerspruch: Hohe Kette ohne Pressing (' . $t['name'] . ')',
					'message' => $t['name'] . ' spielt mit hoher Abwehrlinie, übt aber kaum Pressing auf den Ballführenden aus. Hohe Anfälligkeit für Steilpässe hinter die Kette!'
				);
			}
		}

		// Check 4: Wing Focus without Width
		foreach ($teams as $idx => $t) {
			$struct = $idx === 0 ? $homeStruct : $guestStruct;
			$isWingTactic = ($t['obj']->tacticAtt === 'wings') || ($t['obj']->tacticMid === 'wing_play');
			if ($isWingTactic && (int) ($struct['width'] ?? 6) <= 5) {
				$diag[] = array(
					'team' => $t['team'],
					'type' => 'conflict',
					'title' => 'Flügeltaktik bei enger Formation (' . $t['name'] . ')',
					'message' => $t['name'] . ' fordert Flügelspiel, die gewählte Formation besitzt jedoch geringe natürliche Breite (' . ($struct['width'] ?? 0) . '/10).'
				);
			}
		}

		// Check 5: Counter vs High Line Synergy
		if ($home->tacticAtt === 'counter' && (($guest->tacticDef === 'high_line') || in_array((string) ($guestV2['defensive_line'] ?? ''), array('high', 'very_high'), true))) {
			$diag[] = array(
				'team' => 'home',
				'type' => 'synergy',
				'title' => 'Konter-Synergie (Heim)',
				'message' => 'Heimteam setzt auf Konterangriffe gegen eine hochstehende gegnerische Abwehrkette. Hohe Durchbruchschancen bei Umschaltmomenten.'
			);
		}
		if ($guest->tacticAtt === 'counter' && (($home->tacticDef === 'high_line') || in_array((string) ($homeV2['defensive_line'] ?? ''), array('high', 'very_high'), true))) {
			$diag[] = array(
				'team' => 'guest',
				'type' => 'synergy',
				'title' => 'Konter-Synergie (Gast)',
				'message' => 'Gastteam setzt auf Konterangriffe gegen eine hochstehende gegnerische Abwehrkette. Hohe Durchbruchschancen bei Umschaltmomenten.'
			);
		}

		// Check 6: Player Instruction Anomalies
		$allP = array(array('team' => 'home', 'players' => $homePlayers, 'name' => 'Heim'), array('team' => 'guest', 'players' => $guestPlayers, 'name' => 'Gast'));
		foreach ($allP as $grp) {
			foreach ($grp['players'] as $p) {
				if ($p['position'] == PLAYER_POSITION_DEFENCE) {
					$dribble = $p['instructions']['dribbling'] ?? '';
					$runs = $p['instructions']['runs'] ?? '';
					if ($dribble === 'more' || $runs === 'depth') {
						$diag[] = array(
							'team' => $grp['team'],
							'type' => 'warning',
							'title' => 'Riskante Abwehr-Anweisung (' . $p['name'] . ')',
							'message' => 'Verteidiger ' . $p['name'] . ' (' . $grp['name'] . ') hat Anweisung "' . ($dribble === 'more' ? 'Mehr Dribblings' : 'Tiefenläufe') . '". Gefahr von folgenschweren Ballverlusten in der eigenen Hälfte.'
						);
					}
				}
			}
		}

		return $diag;
	}

	private static function stateSnapshot(SimulationMatch $match) {
		$holder = $match->getPlayerWithBall();
		return array(
			'home_goals' => (int) $match->homeTeam->getGoals(),
			'guest_goals' => (int) $match->guestTeam->getGoals(),
			'holder_player_id' => $holder instanceof SimulationPlayer ? (int) $holder->id : 0,
			'holder_team_id' => $holder instanceof SimulationPlayer ? (int) $holder->team->id : 0,
			'event_sequence' => (int) $match->standardEventSequence,
			'home' => self::teamStats($match->homeTeam),
			'guest' => self::teamStats($match->guestTeam),
		);
	}

	private static function teamStats(SimulationTeam $team) {
		$stats = array('fouls' => 0, 'yellow' => 0, 'red' => 0, 'shots' => 0, 'passes_ok' => 0,
			'passes_failed' => 0, 'tackles_won' => 0, 'free_kicks' => (int) $team->freeKicksAwarded,
			'corners' => (int) $team->cornersWon);
		foreach (self::players($team) as $player) {
			$stats['fouls'] += (int) $player->getFoulsCommitted();
			$stats['yellow'] += (int) $player->yellowCards;
			$stats['red'] += (int) $player->redCard;
			$stats['shots'] += (int) $player->getShoots();
			$stats['passes_ok'] += (int) $player->getPassesSuccessed();
			$stats['passes_failed'] += (int) $player->getPassesFailed();
			$stats['tackles_won'] += (int) $player->getWonTackles();
		}
		return $stats;
	}

	private static function players(SimulationTeam $team) {
		$out = array();
		$seen = array();
		foreach ((array) $team->positionsAndPlayers as $players) {
			foreach ((array) $players as $player) {
				if ($player instanceof SimulationPlayer && !isset($seen[$player->id])) {
					$out[] = $player;
					$seen[$player->id] = true;
				}
			}
		}
		foreach ((array) $team->removedPlayers as $player) {
			if ($player instanceof SimulationPlayer && !isset($seen[$player->id])) {
				$out[] = $player;
				$seen[$player->id] = true;
			}
		}
		return $out;
	}

	private static function playerCount(SimulationTeam $team) {
		$count = 0;
		foreach ((array) $team->positionsAndPlayers as $players) {
			$count += count((array) $players);
		}
		return $count;
	}

	private static function snapshotDelta(array $before, array $after, $prefix = '') {
		$delta = array();
		foreach ($after as $key => $value) {
			$path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
			$old = isset($before[$key]) ? $before[$key] : null;
			if (is_array($value)) {
				$delta = array_merge($delta, self::snapshotDelta(is_array($old) ? $old : array(), $value, $path));
			} elseif ($old !== $value) {
				$delta[$path] = array('before' => $old, 'after' => $value);
			}
		}
		return $delta;
	}

	private static function targetState(DbConnection $db, $matchId) {
		if (!self::schemaAvailable($db)) {
			return null;
		}
		$result = @$db->connection->query(
			'SELECT `enabled`,`expires_at` FROM `' . self::TARGET_TABLE . '` WHERE `match_id`=' . (int) $matchId . ' LIMIT 1'
		);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		if (!$row) {
			return null;
		}
		if ((int) $row['expires_at'] > 0 && (int) $row['expires_at'] < time()) {
			return null;
		}
		return (int) $row['enabled'] === 1;
	}

    /** Clear diagnostic data after the final whistle and leave active senior matches alone. */
    public static function cleanupExpired(DbConnection $db,?int $now=null): array {
        $cutoff=($now??time())-self::RETENTION_SECONDS;
        $counts=['traces'=>0,'targets'=>0,'files'=>0];
        if (!self::schemaAvailable($db)) return $counts;
        $base=defined('BASE_FOLDER')?BASE_FOLDER:dirname(dirname(__DIR__));
        $files=[];
        foreach (glob($base.'/generated/match-engine-traces/match-*.*')?:[] as $file) {
            if (is_file($file) && preg_match('/^match-(\d+)(?:\.json|-trace\.txt|-live\.jsonl)$/D',basename($file),$m)) {
                $files[(int)$m[1]][]=$file;
            }
        }
        $result=$db->connection->query('SELECT match_id,MAX(created_at) last_trace FROM '.self::TRACE_TABLE.' GROUP BY match_id');
        $lastTrace=[];
        while ($row=$result->fetch_assoc()) $lastTrace[(int)$row['match_id']]=(int)$row['last_trace'];
        $result->free();
        $result=$db->connection->query('SELECT match_id,created_at FROM '.self::TARGET_TABLE);
        $targets=[];
        while ($row=$result->fetch_assoc()) $targets[(int)$row['match_id']]=(int)$row['created_at'];
        $result->free();
        $ids=array_unique(array_merge(array_keys($lastTrace),array_keys($files),array_keys($targets)));
        $ledger=self::tableExists($db,'standard_match_event');
        $eligible=[];
        foreach (array_chunk($ids,200) as $chunk) {
            $list=implode(',',$chunk);
            $result=$db->connection->query("SELECT M.id,M.berechnet,M.datum,M.live_presentation_started_at,M.live_presentation_finished,
                (COALESCE(H.is_reserve,0)=1 OR COALESCE(G.is_reserve,0)=1 OR COALESCE(L.is_reserve,0)=1) AS reserve_match
                FROM spiel M LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein G ON G.id=M.gast_verein
                LEFT JOIN liga L ON L.id=M.liga_id WHERE M.id IN ($list)");
            $matches=[];
            while ($row=$result->fetch_assoc()) $matches[(int)$row['id']]=$row;
            $result->free();
            $ends=[];
            if ($ledger) {
                $result=$db->connection->query("SELECT match_id,MAX(created_at) final_at FROM standard_match_event
                    WHERE match_id IN ($list) AND event_type='match_boundary' AND outcome='full_time' GROUP BY match_id");
                while ($row=$result->fetch_assoc()) $ends[(int)$row['match_id']]=(int)$row['final_at'];
                $result->free();
            }
            foreach ($chunk as $id) {
                $match=$matches[$id]??null;
                if ($match && !(int)$match['reserve_match'] && ($match['berechnet']!=='1'
                    || ((int)$match['live_presentation_started_at']>0 && !(int)$match['live_presentation_finished']))) continue;
                $last=max($lastTrace[$id]??0,$ends[$id]??0,$targets[$id]??0);
                foreach ($files[$id]??[] as $file) $last=max($last,(int)filemtime($file));
                if ($match && !(int)$match['reserve_match'] && !isset($ends[$id]) && !isset($lastTrace[$id])) {
                    $last=max($last,(int)$match['datum']+7200);
                }
                if (($match && (int)$match['reserve_match']) || ($last>0 && $last<=$cutoff)) $eligible[]=$id;
            }
        }
        foreach (array_chunk($eligible,200) as $chunk) {
            $list=implode(',',$chunk);
            $db->connection->query("DELETE FROM ".self::TRACE_TABLE." WHERE match_id IN ($list)");
            $counts['traces']+=$db->connection->affected_rows;
            $db->connection->query("DELETE FROM ".self::TARGET_TABLE." WHERE match_id IN ($list)");
            $counts['targets']+=$db->connection->affected_rows;
            foreach ($chunk as $id) foreach ($files[$id]??[] as $file) if (@unlink($file)) $counts['files']++;
        }
        return $counts;
    }

	private static function maxSequence(DbConnection $db, $matchId) {
		return (int) self::scalar($db,
			'SELECT COALESCE(MAX(`sequence_no`),0) FROM `' . self::TRACE_TABLE . '` WHERE `match_id`=' . (int) $matchId,
			0);
	}

	private static function phaseForMinute($minute) {
		if ($minute >= 76) return 'late';
		if ($minute >= 31) return 'mid';
		return 'early';
	}

	private static function requireSchema(DbConnection $db) {
		if (!self::schemaAvailable($db)) {
			throw new RuntimeException('Trace-Schema fehlt. Bitte zuerst Datenbank-Migration 202608080004 ausfuehren.');
		}
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $table);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$ok = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $ok;
	}

	private static function scalar(DbConnection $db, $sql, $default) {
		$result = @$db->connection->query($sql);
		$row = $result ? $result->fetch_array(MYSQLI_NUM) : null;
		if ($result) $result->free();
		return $row && isset($row[0]) ? $row[0] : $default;
	}

	private static function fileContains($path, $needle) {
		$content = is_readable($path) ? @file_get_contents($path) : false;
		return is_string($content) && strpos($content, (string) $needle) !== false;
	}

	private static function addAudit(array &$checks, $feature, $ok, $evidence, $hint) {
		$status = is_string($ok) ? $ok : ($ok ? 'ok' : 'error');
		$checks[] = array(
			'feature' => (string) $feature,
			'status' => $status,
			'evidence' => (string) $evidence,
			'patch_hint' => (string) $hint,
		);
	}
}

?>
