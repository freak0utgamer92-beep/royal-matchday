<?php
/**
 * Player career reputation (computed from in-game data; TM sync queue for Phase 2).
 */
class PlayerReputationService {

	const T_REP = 'cfm_player_reputation';
	const T_QUEUE = 'cfm_tm_sync_queue';

	/** @var bool */
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		if (self::$_schemaEnsured) {
			return;
		}
		self::$_schemaEnsured = true;

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_REP . "` (
				`player_id` INT(10) UNSIGNED NOT NULL,
				`tm_player_id` VARCHAR(20) NULL DEFAULT NULL,
				`career_reputation` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`mentor_value` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`fan_pull` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`media_pull` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`tm_national_caps` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`tm_clubs_count` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`tm_career_mv_eur` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`leadership_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`reputation_tier` VARCHAR(16) NOT NULL DEFAULT 'unknown',
				`source` VARCHAR(16) NOT NULL DEFAULT 'computed',
				`meta_json` TEXT NULL,
				`tm_synced_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`player_id`),
				KEY `idx_cfm_rep_tier` (`reputation_tier`),
				KEY `idx_cfm_rep_tm` (`tm_player_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		self::_ensureReputationColumns($db);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_QUEUE . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`player_id` INT(10) UNSIGNED NOT NULL,
				`tm_player_id` VARCHAR(20) NULL DEFAULT NULL,
				`priority` TINYINT(3) UNSIGNED NOT NULL DEFAULT 5,
				`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
				`next_run_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`attempts` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`last_error` VARCHAR(255) NOT NULL DEFAULT '',
				`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_cfm_tm_player` (`player_id`),
				KEY `idx_cfm_tm_queue_run` (`status`,`next_run_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	private static function _ensureReputationColumns(DbConnection $db) {
		$cols = array(
			'tm_national_caps' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
			'tm_clubs_count' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
			'tm_career_mv_eur' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
			'leadership_score' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
			'meta_json' => "TEXT NULL",
			'tm_synced_at' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
		);
		foreach ($cols as $name => $def) {
			$safe = preg_replace('/[^a-z0-9_]/', '', (string) $name);
			$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_REP . "` LIKE '" . $safe . "'");
			if ($res && $res->num_rows > 0) {
				$res->free();
				continue;
			}
			@$db->connection->query("ALTER TABLE `" . self::T_REP . "` ADD COLUMN `" . $name . "` " . $def);
		}
	}

	public static function isEnabled() {
		return ((int) getConfig('veteran_system_enabled', 1) === 1);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function getByPlayerId(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return null;
		}
		$r = $db->querySelect('*', self::T_REP, 'player_id = %d', $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : null;
	}

	/**
	 * Load player row and compute + persist reputation.
	 *
	 * @return array<string,mixed>
	 */
	public static function refreshForPlayer(DbConnection $db, $playerId, $tmPlayerId = null) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		$player = self::_loadPlayerRow($db, $playerId);
		if (!$player) {
			return self::_emptyReputation($playerId);
		}

		$computed = self::computeFromPlayerRow($db, $player);
		$now = getNowAsTimestamp();
		$existing = self::getByPlayerId($db, $playerId);
		$tmStored = $tmPlayerId !== null && strlen(trim((string) $tmPlayerId))
			? trim((string) $tmPlayerId)
			: (isset($existing['tm_player_id']) ? trim((string) $existing['tm_player_id']) : '');

		$data = array(
			'player_id' => (string) $playerId,
			'tm_player_id' => strlen($tmStored) ? $tmStored : null,
			'career_reputation' => (string) $computed['career_reputation'],
			'mentor_value' => (string) $computed['mentor_value'],
			'fan_pull' => (string) $computed['fan_pull'],
			'media_pull' => (string) $computed['media_pull'],
			'leadership_score' => (string) (int) ($computed['leadership_score'] ?? 0),
			'reputation_tier' => (string) $computed['reputation_tier'],
			'source' => 'computed',
			'updated_at' => (string) $now,
		);

		if ($existing) {
			unset($data['player_id']);
			$db->queryUpdate($data, self::T_REP, 'player_id = %d', $playerId);
		} else {
			$data['tm_synced_at'] = '0';
			$db->queryInsert($data, self::T_REP);
		}

		if (!strlen($tmStored) && class_exists('TmReputationSyncService')) {
			$tmStored = TmReputationSyncService::resolveTmPlayerIdFromDb($db, $playerId);
		}
		if (strlen($tmStored)) {
			self::enqueueTmSync($db, $playerId, $tmStored, 3);
		}

		return array_merge($computed, array(
			'player_id' => $playerId,
			'tm_player_id' => $tmStored,
			'updated_at' => $now,
		));
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function computeFromPlayerRow(DbConnection $db, array $player) {
		$mv = max(0, (int) ($player['marktwert'] ?? 0));
		$strength = max(0, (int) ($player['w_staerke'] ?? 0));
		$age = self::_resolveAge($player);
		$matches = max(0, (int) ($player['st_spiele'] ?? 0) + (int) ($player['sa_spiele'] ?? 0));
		$goals = max(0, (int) ($player['st_tore'] ?? 0) + (int) ($player['sa_tore'] ?? 0));

		$mvScore = self::_scoreFromMarketValue($mv);
		$strengthScore = min(100, (int) round($strength * 4.2));
		$ageScore = self::_scoreFromAge($age);
		$transferScore = self::_scoreFromTransferHistory($db, (int) ($player['id'] ?? 0));
		$statsScore = min(100, (int) round(min(40, $matches * 0.35) + min(35, $goals * 1.5)));

		$career = (int) round(
			0.35 * $mvScore
			+ 0.25 * $strengthScore
			+ 0.15 * $ageScore
			+ 0.15 * $transferScore
			+ 0.10 * $statsScore
		);
		$career = max(0, min(100, $career));

		$mentorAgeFactor = ($age >= 32) ? 1.0 : (($age >= 28) ? 0.85 : (($age >= 24) ? 0.55 : 0.25));
		$experienceFactor = min(1.0, 0.4 + ($matches / 250.0));
		$mentor = (int) round($career * $mentorAgeFactor * $experienceFactor);
		$mentor = max(0, min(100, $mentor));

		$fanPull = (int) round(0.6 * $career + 0.4 * $mvScore);
		$fanPull = max(0, min(100, $fanPull));
		$mediaPull = (int) round(0.5 * $fanPull + 0.5 * $career);
		$mediaPull = max(0, min(100, $mediaPull));

		$clubsCount = self::_countPlayerTransfers($db, (int) ($player['id'] ?? 0));
		$leadership = self::_computeLeadershipScore($age, $clubsCount, 0, $mv);

		return array(
			'career_reputation' => $career,
			'mentor_value' => $mentor,
			'fan_pull' => $fanPull,
			'media_pull' => $mediaPull,
			'leadership_score' => $leadership,
			'reputation_tier' => self::tierFromReputation($career,$age),
		);
	}

	public static function tierFromReputation($careerReputation,$age=0) {
		$r = (int) $careerReputation;
		if ($r >= 85) {
			return 'legend';
		}
		if ($r >= 60) {
			return 'star';
		}
		if ($r >= 35) {
			return self::tierForAge('talent',(int)$age);
		}
		return 'unknown';
	}

	private static function tierForAge(string $tier,int $age): string {
		return $tier==='talent' && $age>=24?'established':$tier;
	}

	public static function tierLabelDe($tier) {
		$map = array(
			'legend' => 'Legende',
			'star' => 'Star',
			'talent' => 'Talent',
			'established' => 'Etabliert',
			'unknown' => 'Unbekannt',
		);
		return isset($map[$tier]) ? $map[$tier] : 'Unbekannt';
	}

	public static function tierLabelKey($tier) {
		$tier = (string) $tier;
		if (in_array($tier,['legend','star','talent','established'],true)) {
			return 'veteran_tier_' . $tier;
		}
		return 'veteran_tier_unknown';
	}

	/**
	 * Profile/UI payload for twig.
	 *
	 * @return array<string,mixed>
	 */
	public static function getProfilePayload(DbConnection $db, $playerId, int $age=0) {
		$row = self::getByPlayerId($db, (int) $playerId);
		if (!$row) {
			return array('has_reputation' => false);
		}
		$tier = self::tierForAge((string)($row['reputation_tier']??'unknown'),$age);
		return array(
			'has_reputation' => ((int) ($row['career_reputation'] ?? 0) > 0),
			'career_reputation' => (int) ($row['career_reputation'] ?? 0),
			'mentor_value' => (int) ($row['mentor_value'] ?? 0),
			'fan_pull' => (int) ($row['fan_pull'] ?? 0),
			'media_pull' => (int) ($row['media_pull'] ?? 0),
			'tm_national_caps' => (int) ($row['tm_national_caps'] ?? 0),
			'tm_clubs_count' => (int) ($row['tm_clubs_count'] ?? 0),
			'tm_career_mv_eur' => (int) ($row['tm_career_mv_eur'] ?? 0),
			'leadership_score' => (int) ($row['leadership_score'] ?? 0),
			'reputation_tier' => $tier,
			'tier_label_de' => self::tierLabelDe($tier),
			'tier_label_key' => self::tierLabelKey($tier),
			'source' => (string) ($row['source'] ?? 'computed'),
			'tm_synced_at' => (int) ($row['tm_synced_at'] ?? 0),
		);
	}

	/**
	 * Enqueue TM sync for all active players with tm_p_* picture (admin bulk).
	 *
	 * @return int Number of players enqueued or refreshed in queue
	 */
	/**
	 * Alle aktiven Feldspieler: TM-Import in Queue, übrige nur Ingame-Berechnung.
	 *
	 * @return array{tm_queued:int,computed:int,skipped:int}
	 */
	public static function enqueueBulkActivePlayersReputation(DbConnection $db, $limit = 20000) {
		$out = array('tm_queued' => 0, 'computed' => 0, 'skipped' => 0, 'has_more' => false, 'next_after_id' => 0);
		$after = 0;
		$maxLoops = 80;
		$chunk = max(200, min(800, (int) floor($limit / 10)));
		while ($maxLoops-- > 0) {
			$batch = self::enqueueBulkActivePlayersReputationChunk($db, $after, $chunk);
			$out['tm_queued'] += (int) ($batch['tm_queued'] ?? 0);
			$out['computed'] += (int) ($batch['computed'] ?? 0);
			$out['skipped'] += (int) ($batch['skipped'] ?? 0);
			$after = (int) ($batch['next_after_id'] ?? $after);
			$out['next_after_id'] = $after;
			if (empty($batch['has_more'])) {
				$out['has_more'] = false;
				break;
			}
			$out['has_more'] = true;
		}
		return $out;
	}

	/**
	 * Aktive Spieler in kleinen Batches einreihen/berechnen (Admin-Fortschritt).
	 *
	 * @return array{tm_queued:int,computed:int,skipped:int,has_more:bool,next_after_id:int,scanned:int}
	 */
	public static function enqueueBulkActivePlayersReputationChunk(DbConnection $db, $afterPlayerId = 0, $limit = 400) {
		if (!self::isEnabled()) {
			return array('tm_queued' => 0, 'computed' => 0, 'skipped' => 0, 'has_more' => false, 'next_after_id' => 0, 'scanned' => 0);
		}
		self::ensureSchema($db);
		$afterPlayerId = max(0, (int) $afterPlayerId);
		$limit = max(50, min(1000, (int) $limit));
		$q = @$db->connection->query(
			"SELECT P.id, P.picture FROM spieler AS P"
			. " INNER JOIN verein AS V ON V.id = P.verein_id AND V.status = '1' AND V.nationalteam = '0'"
			. " WHERE P.status = '1' AND P.verein_id > 0 AND P.id > " . $afterPlayerId
			. " ORDER BY P.id ASC LIMIT " . $limit
		);
		$tmQueued = 0;
		$computed = 0;
		$skipped = 0;
		$scanned = 0;
		$lastId = $afterPlayerId;
		if (!$q) {
			return array('tm_queued' => 0, 'computed' => 0, 'skipped' => 0, 'has_more' => false, 'next_after_id' => $lastId, 'scanned' => 0);
		}
		while ($row = $q->fetch_array()) {
			$scanned++;
			$playerId = (int) ($row['id'] ?? 0);
			$lastId = $playerId;
			if ($playerId < 1) {
				$skipped++;
				continue;
			}
			$tmId = '';
			if (preg_match('/^tm_p_(\d+)/', (string) ($row['picture'] ?? ''), $m)) {
				$tmId = $m[1];
			}
			if ($tmId !== '' && ((int) getConfig('veteran_tm_sync_enabled', 1) === 1)) {
				self::enqueueTmSync($db, $playerId, $tmId, 5);
				$tmQueued++;
				continue;
			}
			$existing = self::getByPlayerId($db, $playerId);
			$needsLocal = (!$existing)
				|| (int) ($existing['leadership_score'] ?? 0) < 1
				|| (int) ($existing['career_reputation'] ?? 0) < 1;
			if ($needsLocal) {
				self::refreshForPlayer($db, $playerId);
				$computed++;
			} else {
				$skipped++;
			}
		}
		$q->free();
		return array(
			'tm_queued' => $tmQueued,
			'computed' => $computed,
			'skipped' => $skipped,
			'has_more' => ($scanned >= $limit),
			'next_after_id' => $lastId,
			'scanned' => $scanned,
		);
	}

	/**
	 * Alte error-Einträge mit 404 dauerhaft als failed markieren (Zähler „fehlgeschlagen“).
	 *
	 * @return int
	 */
	public static function reconcileTmQueuePermanentFailures(DbConnection $db) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		$sql = 'UPDATE `' . self::T_QUEUE . '` SET status = \'failed\', next_run_at = ' . (int) ($now + 86400 * 90)
			. ' WHERE status = \'error\' AND ('
			. 'last_error LIKE \'%404%\' OR last_error LIKE \'%not found%\' OR last_error LIKE \'%profile not found%\''
			. ' OR last_error LIKE \'%nicht geladen%\' OR last_error LIKE \'%Seite konnte nicht%\')';
		@$db->connection->query($sql);
		return (int) @$db->connection->affected_rows;
	}

	/**
	 * @return array{active_players:int,rep_rows:int,queue_pending:int,queue_retry:int,queue_done:int,queue_failed:int,queue_total:int}
	 */
	public static function getAdminProgressStats(DbConnection $db) {
		self::reconcileTmQueuePermanentFailures($db);
		$stats = array(
			'active_players' => 0,
			'rep_rows' => 0,
			'queue_pending' => 0,
			'queue_retry' => 0,
			'queue_done' => 0,
			'queue_failed' => 0,
			'queue_total' => 0,
		);
		$queries = array(
			'active_players' => "SELECT COUNT(*) AS c FROM spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id AND V.status = '1' AND V.nationalteam = '0' WHERE P.status = '1' AND P.verein_id > 0",
			'rep_rows' => 'SELECT COUNT(*) AS c FROM `' . self::T_REP . '`',
			'queue_pending' => "SELECT COUNT(*) AS c FROM `" . self::T_QUEUE . "` WHERE status = 'pending'",
			'queue_retry' => "SELECT COUNT(*) AS c FROM `" . self::T_QUEUE . "` WHERE status = 'error'",
			'queue_done' => "SELECT COUNT(*) AS c FROM `" . self::T_QUEUE . "` WHERE status = 'done'",
			'queue_failed' => "SELECT COUNT(*) AS c FROM `" . self::T_QUEUE . "` WHERE status = 'failed'",
			'queue_total' => 'SELECT COUNT(*) AS c FROM `' . self::T_QUEUE . '`',
		);
		foreach ($queries as $key => $sql) {
			$q = @$db->connection->query($sql);
			if ($q) {
				$row = $q->fetch_array();
				$stats[$key] = (int) ($row['c'] ?? 0);
				$q->free();
			}
		}
		return $stats;
	}

	/**
	 * Aktive Vereinsspieler ohne TM-Queue neu berechnen (Führungsqualität aus Ingame-Daten).
	 */
	/**
	 * @return array{processed:int,has_more:bool,next_after_id:int}
	 */
	public static function recomputeActivePlayersBatch(DbConnection $db, $limit = 500, $afterPlayerId = 0) {
		if (!self::isEnabled()) {
			return array('processed' => 0, 'has_more' => false, 'next_after_id' => 0);
		}
		self::ensureSchema($db);
		$limit = max(1, min(300, (int) $limit));
		$afterPlayerId = max(0, (int) $afterPlayerId);
		$q = @$db->connection->query(
			"SELECT P.id FROM spieler AS P"
			. " INNER JOIN verein AS V ON V.id = P.verein_id AND V.status = '1' AND V.nationalteam = '0'"
			. " WHERE P.status = '1' AND P.verein_id > 0 AND P.id > " . $afterPlayerId
			. " ORDER BY P.id ASC LIMIT " . $limit
		);
		if (!$q) {
			return array('processed' => 0, 'has_more' => false, 'next_after_id' => $afterPlayerId);
		}
		$n = 0;
		$lastId = $afterPlayerId;
		while ($row = $q->fetch_array()) {
			$playerId = (int) ($row['id'] ?? 0);
			$lastId = $playerId;
			if ($playerId < 1) {
				continue;
			}
			try {
				self::refreshForPlayer($db, $playerId);
				$n++;
			} catch (Throwable $e) {
				// Einzelner Spieler darf Batch nicht abbrechen
			}
		}
		$q->free();
		return array(
			'processed' => $n,
			'has_more' => ($n >= $limit),
			'next_after_id' => $lastId,
		);
	}

	public static function enqueueBulkTmSyncFromPictures(DbConnection $db, $limit = 5000) {
		if (!self::isEnabled() || ((int) getConfig('veteran_tm_sync_enabled', 1) !== 1)) {
			return 0;
		}
		self::ensureSchema($db);
		$limit = max(1, min(20000, (int) $limit));
		$q = @$db->connection->query(
			"SELECT id, picture FROM spieler WHERE status = '1' AND picture LIKE 'tm_p_%' ORDER BY id ASC LIMIT " . $limit
		);
		if (!$q) {
			return 0;
		}
		$count = 0;
		while ($row = $q->fetch_array()) {
			$playerId = (int) ($row['id'] ?? 0);
			if ($playerId < 1) {
				continue;
			}
			$tmId = '';
			if (preg_match('/^tm_p_(\d+)/', (string) ($row['picture'] ?? ''), $m)) {
				$tmId = $m[1];
			}
			if ($tmId !== '') {
				self::enqueueTmSync($db, $playerId, $tmId, 6);
				$count++;
			}
		}
		$q->free();
		return $count;
	}

	public static function enqueueTmSync(DbConnection $db, $playerId, $tmPlayerId, $priority = 5) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		$tmPlayerId = trim((string) $tmPlayerId);
		if ($playerId < 1 || !strlen($tmPlayerId)) {
			return;
		}
		$now = getNowAsTimestamp();
		$r = $db->querySelect('id,status,last_error,tm_player_id', self::T_QUEUE, 'player_id = %d', $playerId, 1);
		$existing = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if ($existing && ($existing['status'] ?? '') === 'failed') {
			$sameTm = trim((string) ($existing['tm_player_id'] ?? '')) === $tmPlayerId;
			$err = (string) ($existing['last_error'] ?? '');
			$was404 = (stripos($err, '404') !== false || stripos($err, 'not found') !== false
				|| stripos($err, 'profile not found') !== false || stripos($err, 'nicht geladen') !== false);
			if ($sameTm && $was404) {
				return;
			}
		}
		$row = array(
			'tm_player_id' => $tmPlayerId,
			'priority' => (string) max(1, min(9, (int) $priority)),
			'status' => 'pending',
			'next_run_at' => (string) $now,
			'updated_at' => (string) $now,
			'last_error' => '',
			'attempts' => '0',
		);
		if ($existing) {
			$db->queryUpdate($row, self::T_QUEUE, 'player_id = %d', $playerId);
		} else {
			$row['player_id'] = (string) $playerId;
			$row['created_at'] = (string) $now;
			$row['attempts'] = '0';
			$row['last_error'] = '';
			$db->queryInsert($row, self::T_QUEUE);
		}
	}

	/**
	 * Process TM sync queue (Transfermarkt profile + career signals).
	 *
	 * @return int|array{processed:int,ok:int,failed:int,errors:array<int,string>}
	 */
	public static function processTmSyncQueueBatch(DbConnection $db, $limit = 5, $returnSummary = false) {
		if (!self::isEnabled() || ((int) getConfig('veteran_tm_sync_enabled', 1) !== 1)) {
			return $returnSummary ? array('processed' => 0, 'ok' => 0, 'failed' => 0, 'errors' => array()) : 0;
		}
		if (!class_exists('TmReputationSyncService')) {
			require_once dirname(__FILE__) . '/TmReputationSyncService.class.php';
		}
		self::ensureSchema($db);
		self::reconcileTmQueuePermanentFailures($db);
		$limit = max(1, min(50, (int) $limit));
		if ($limit > 8 && function_exists('set_time_limit')) {
			@set_time_limit(max(90, $limit * 18));
		}
		$now = getNowAsTimestamp();
		$q = @$db->connection->query(
			'SELECT * FROM `' . self::T_QUEUE . '`'
			. " WHERE status IN ('pending','error') AND next_run_at <= " . (int) $now
			. ' ORDER BY priority ASC, id ASC LIMIT ' . $limit
		);
		if (!$q) {
			return $returnSummary ? array('processed' => 0, 'ok' => 0, 'failed' => 0, 'errors' => array()) : 0;
		}
		$processed = 0;
		$ok = 0;
		$failed = 0;
		$errors = array();
		while ($row = $q->fetch_array()) {
			$queueId = (int) ($row['id'] ?? 0);
			$playerId = (int) ($row['player_id'] ?? 0);
			$tmId = isset($row['tm_player_id']) ? trim((string) $row['tm_player_id']) : '';
			$attempts = (int) ($row['attempts'] ?? 0) + 1;
			if ($playerId < 1) {
				continue;
			}

			try {
				$playerRow = self::_loadPlayerRow($db, $playerId);
				if (!$playerRow) {
					$db->queryUpdate(array(
						'status' => 'failed',
						'last_error' => 'player not found',
						'attempts' => (string) $attempts,
						'updated_at' => (string) $now,
					), self::T_QUEUE, 'id = %d', $queueId);
					$processed++;
					$failed++;
					$errors[$playerId] = 'player not found';
					continue;
				}
				$computed = self::computeFromPlayerRow($db, $playerRow);
				$result = TmReputationSyncService::syncPlayer($db, $playerId, $tmId);
				if (!empty($result['ok'])) {
					$finalTmId = trim((string) ($result['tm_player_id'] ?? $tmId));
					$merged = TmReputationSyncService::mergeWithComputed($computed, (array) ($result['signals'] ?? array()));
					self::_persistReputationRow($db, $playerId, $merged, $finalTmId, 'hybrid', $now);
					$db->queryUpdate(array(
						'status' => 'done',
						'last_error' => '',
						'attempts' => (string) $attempts,
						'updated_at' => (string) $now,
						'next_run_at' => (string) ($now + 86400 * 30),
						'tm_player_id' => strlen($finalTmId) ? $finalTmId : (string) $tmId,
					), self::T_QUEUE, 'id = %d', $queueId);
					$ok++;
				} else {
					$err = substr((string) ($result['error'] ?? 'sync failed'), 0, 250);
					$resolvedTm = trim((string) ($result['tm_player_id'] ?? $tmId));
					$is404 = (stripos($err, '404') !== false || stripos($err, 'not found') !== false
						|| stripos($err, 'profile not found') !== false);
					$retry = $now + min(86400 * 7, 3600 * (int) pow(2, min(5, $attempts)));
					// Ungültige tm_p_*-ID: Namenssuche schlägt fehl → nicht wochenlang retryen
					$failFast = $is404;
					$db->queryUpdate(array(
						'status' => ($failFast || $attempts >= 5 ? 'failed' : 'error'),
						'last_error' => $err,
						'attempts' => (string) $attempts,
						'updated_at' => (string) $now,
						'next_run_at' => (string) ($failFast ? ($now + 86400 * 90) : $retry),
						'tm_player_id' => strlen($resolvedTm) ? $resolvedTm : (string) $tmId,
					), self::T_QUEUE, 'id = %d', $queueId);
					self::refreshForPlayer($db, $playerId, $resolvedTm);
					$failed++;
					$errors[$playerId] = (strlen($resolvedTm) ? 'TM#' . $resolvedTm . ': ' : '') . $err;
				}
			} catch (Throwable $e) {
				$err = substr($e->getMessage(), 0, 250);
				$retry = $now + min(86400 * 7, 3600 * (int) pow(2, min(5, $attempts)));
				@$db->queryUpdate(array(
					'status' => ($attempts >= 5 ? 'failed' : 'error'),
					'last_error' => $err,
					'attempts' => (string) $attempts,
					'updated_at' => (string) $now,
					'next_run_at' => (string) $retry,
				), self::T_QUEUE, 'id = %d', $queueId);
				$failed++;
				$errors[$playerId] = $err;
			}
			$processed++;
		}
		$q->free();
		if ($returnSummary) {
			return array(
				'processed' => $processed,
				'ok' => $ok,
				'failed' => $failed,
				'errors' => $errors,
			);
		}
		return $processed;
	}

	/**
	 * @param array<string,mixed> $merged
	 */
	private static function _persistReputationRow(DbConnection $db, $playerId, array $merged, $tmPlayerId, $source, $now) {
		$data = array(
			'tm_player_id' => strlen($tmPlayerId) ? $tmPlayerId : null,
			'career_reputation' => (string) (int) ($merged['career_reputation'] ?? 0),
			'mentor_value' => (string) (int) ($merged['mentor_value'] ?? 0),
			'fan_pull' => (string) (int) ($merged['fan_pull'] ?? 0),
			'media_pull' => (string) (int) ($merged['media_pull'] ?? 0),
			'tm_national_caps' => (string) (int) ($merged['tm_national_caps'] ?? 0),
			'tm_clubs_count' => (string) (int) ($merged['tm_clubs_count'] ?? 0),
			'tm_career_mv_eur' => (string) (int) ($merged['tm_career_mv_eur'] ?? 0),
			'leadership_score' => (string) (int) ($merged['leadership_score'] ?? 0),
			'reputation_tier' => (string) ($merged['reputation_tier'] ?? 'unknown'),
			'source' => (string) $source,
			'tm_synced_at' => (string) $now,
			'updated_at' => (string) $now,
		);
		$existing = self::getByPlayerId($db, $playerId);
		if ($existing) {
			$db->queryUpdate($data, self::T_REP, 'player_id = %d', $playerId);
		} else {
			$data['player_id'] = (string) $playerId;
			$db->queryInsert($data, self::T_REP);
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function _loadPlayerRow(DbConnection $db, $playerId) {
		$cols = 'id,vorname,nachname,kunstname,geburtstag,age,marktwert,w_staerke,st_spiele,st_tore,sa_spiele,sa_tore,verein_id,status';
		$r = $db->querySelect($cols, 'spieler', 'id = %d AND status = \'1\'', (int) $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : null;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private static function _resolveAge(array $player) {
		if (isset($player['age']) && (int) $player['age'] > 0) {
			return (int) $player['age'];
		}
		$bday = isset($player['geburtstag']) ? trim((string) $player['geburtstag']) : '';
		if ($bday !== '' && $bday !== '0000-00-00') {
			$ts = strtotime($bday);
			if ($ts) {
				return max(16, min(45, (int) date('Y') - (int) date('Y', $ts)));
			}
		}
		return 25;
	}

	private static function _scoreFromMarketValue($mvEur) {
		$mv = max(0, (int) $mvEur);
		if ($mv <= 0) {
			return 5;
		}
		$log = log10(max(1, $mv));
		// 10k ~ 20, 1M ~ 55, 100M ~ 100
		$score = (int) round(($log - 4) * 22);
		return max(0, min(100, $score));
	}

	private static function _scoreFromAge($age) {
		$age = (int) $age;
		if ($age >= 27 && $age <= 33) {
			return 100;
		}
		if ($age < 20) {
			return max(20, 35 + ($age - 16) * 4);
		}
		if ($age < 27) {
			return (int) round(55 + (($age - 20) / 7) * 45);
		}
		return max(25, 100 - (($age - 33) * 8));
	}

	private static function _computeLeadershipScore($age, $clubsCount, $nationalCaps, $mvEur) {
		if (class_exists('TmReputationSyncService')) {
			return (int) TmReputationSyncService::computeLeadershipScore($age, $clubsCount, $nationalCaps, $mvEur, 0);
		}
		$age = (int) $age;
		$agePart = ($age >= 30) ? 30 : (($age >= 26) ? 20 : 10);
		return max(0, min(100, $agePart + min(25, (int) $clubsCount * 4) + min(20, (int) round($nationalCaps * 1.2))));
	}

	private static function _countPlayerTransfers(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return 0;
		}
		$r = $db->querySelect('COUNT(*) AS cnt', 'transfer', 'spieler_id = %d', $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return min(15, (int) ($row['cnt'] ?? 0));
	}

	private static function _scoreFromTransferHistory(DbConnection $db, $playerId) {
		$cnt = self::_countPlayerTransfers($db, $playerId);
		return min(100, $cnt * 12);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function _emptyReputation($playerId) {
		return array(
			'player_id' => (int) $playerId,
			'career_reputation' => 0,
			'mentor_value' => 0,
			'fan_pull' => 0,
			'media_pull' => 0,
			'leadership_score' => 0,
			'reputation_tier' => 'unknown',
		);
	}
}
