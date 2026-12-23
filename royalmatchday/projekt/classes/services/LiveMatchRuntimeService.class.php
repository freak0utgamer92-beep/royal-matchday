<?php

/** Keeps an actively watched match only a small distance ahead of its presenter. */
class LiveMatchRuntimeService {
	private static $_schemaAvailable = null;

	/** No engine execution from GET requests; a failed heartbeat cannot hide stored reports. */
	public static function heartbeatForView(WebSoccer $websoccer, DbConnection $db, $matchId) {
		try {
			if ((int)$matchId > 0 && self::schemaAvailable($db)) {
				$db->queryUpdate(array('live_last_poll_at' => (string)$websoccer->getNowAsTimestamp()),
					'spiel', 'id = %d', (int)$matchId);
			}
			return null;
		} catch (Throwable $e) {
			error_log('[live-view-heartbeat] match_id='.(int)$matchId.' '.$e->getMessage());
			return 'Live-Aktualisierung gestört. Gespeicherte Spieldaten werden angezeigt; die Simulation ist dadurch nicht abgeschlossen.';
		}
	}

	public static function pulse(WebSoccer $websoccer, DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1 || (int) getConfig('live_match_output_enabled', 1) !== 1
				|| !self::schemaAvailable($db)) {
			return;
		}
		$now = (int) $websoccer->getNowAsTimestamp();
		$db->queryUpdate(array('live_last_poll_at' => (string) $now), 'spiel', 'id = %d', $matchId);

		$result = $db->connection->query("SELECT `minutes`,`berechnet`,`blocked`,`datum` FROM `spiel` WHERE `id`=" . $matchId . " LIMIT 1");
		$match = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		if (!$match || (int) $match['berechnet'] === 1 || (int) $match['blocked'] === 1 || (int) $match['datum'] > $now) {
			return;
		}

		$presentedMinute = 0;
		$presenterFile = dirname(__FILE__) . '/LiveMatchPresentationService.class.php';
		if (!class_exists('LiveMatchPresentationService', false) && is_file($presenterFile)) require_once $presenterFile;
		if (class_exists('LiveMatchPresentationService', false)) {
			$state = LiveMatchPresentationService::displayState($db, $matchId, $now);
			$presentedMinute = (int) ($state['minute'] ?? 0);
		}
		$lead = max(1, min(6, (int) getConfig('live_match_engine_lead_minutes', 3)));
		if ((int) $match['minutes'] > $presentedMinute + $lead) return;

		$lockFolder = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') . '/generated' : sys_get_temp_dir();
		if (!is_dir($lockFolder)) @mkdir($lockFolder, 0775, true);
		$handle = @fopen($lockFolder . '/live-match-' . $matchId . '.lock', 'c');
		if (!$handle || !@flock($handle, LOCK_EX | LOCK_NB)) {
			if ($handle) fclose($handle);
			return;
		}
		try {
			$executorFile = dirname(dirname(__FILE__)) . '/MatchSimulationExecutor.class.php';
			if (!class_exists('MatchSimulationExecutor', false) && is_file($executorFile)) require_once $executorFile;
			if (class_exists('MatchSimulationExecutor', false)) {
				$chunk = max(1, min(3, (int) getConfig('live_match_engine_chunk_minutes', 2)));
				MatchSimulationExecutor::simulateLiveMatchChunk($websoccer, $db, $matchId, $chunk);
				if (class_exists('LiveMatchPresentationService', false)) {
					LiveMatchPresentationService::scheduleMatch($db, $matchId, $now);
				}
			}
		} finally {
			@flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	public static function resetSchemaCache() {
		self::$_schemaAvailable = null;
	}

	private static function schemaAvailable(DbConnection $db) {
		if (self::$_schemaAvailable !== null) return self::$_schemaAvailable;
		$result = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE 'live_last_poll_at'");
		self::$_schemaAvailable = $result && $result->num_rows > 0;
		if ($result) $result->free();
		return self::$_schemaAvailable;
	}
}
