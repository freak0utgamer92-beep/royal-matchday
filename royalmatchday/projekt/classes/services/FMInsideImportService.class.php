<?php

/**
 * FMinside is used as quality source only:
 * - rating/CA (FM scale 1-200) -> Websoccer start strength (1-100)
 * - potential/PA (FM scale 1-200) -> potential and talent (1-100)
 * - attributes 0-20 or 0-99 -> Websoccer attributes 0-100
 *
 * Market value remains untouched and is handled by Transfermarkt.
 */
class FMInsideImportService {

	const BASE_URL = 'https://fminside.net';

	private static $profileCache = array();
	private static $persistentIndexReady = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::addColumn($db, 'verein', 'fminside_club_url', "VARCHAR(255) NULL DEFAULT NULL");
		self::addColumn($db, 'spieler', 'fminside_player_id', "VARCHAR(32) NULL DEFAULT NULL");
		self::addColumn($db, 'spieler', 'fminside_player_url', "VARCHAR(255) NULL DEFAULT NULL");
		self::addColumn($db, 'spieler', 'fminside_rating', "TINYINT(3) NULL DEFAULT NULL");
		self::addColumn($db, 'spieler', 'fminside_potential', "TINYINT(3) NULL DEFAULT NULL");
		self::addColumn($db, 'spieler', 'fminside_attributes_json', "MEDIUMTEXT NULL");
		self::addColumn($db, 'spieler', 'talent', "TINYINT(3) NOT NULL DEFAULT 50");
		self::addColumn($db, 'spieler', 'development_rate', "SMALLINT(4) NOT NULL DEFAULT 100");
		self::addColumn($db, 'spieler', 'pro_readiness', "TINYINT(3) NOT NULL DEFAULT 50");
		self::addColumn($db, 'spieler', 'standard_corner', "TINYINT(3) NOT NULL DEFAULT 50");
		self::addColumn($db, 'spieler', 'standard_freekick', "TINYINT(3) NOT NULL DEFAULT 50");
		self::addColumn($db, 'spieler', 'standard_penalty', "TINYINT(3) NOT NULL DEFAULT 50");
		self::addColumn($db, 'youthplayer', 'talent', "TINYINT(3) NOT NULL DEFAULT 50");
		self::addColumn($db, 'youthplayer', 'development_rate', "SMALLINT(4) NOT NULL DEFAULT 100");
		self::addColumn($db, 'youthplayer', 'pro_readiness', "TINYINT(3) NOT NULL DEFAULT 40");
	}

	private static function addColumn(DbConnection $db, $table, $column, $definition) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string($table) . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `" . $db->connection->real_escape_string($table) . "` ADD COLUMN `" . $db->connection->real_escape_string($column) . "` " . $definition);
		}
		if ($res) {
			$res->free();
		}
	}

	public static function normalizeName($name) {
		$name = html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8');
		$name = trim(preg_replace('/\s+/u', ' ', $name));
		$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
		if ($ascii !== false && strlen($ascii)) {
			$name = $ascii;
		}
		$name = strtolower($name);
		$name = preg_replace('/[^a-z0-9\s-]/', '', $name);
		$name = str_replace('-', ' ', $name);
		$name = trim(preg_replace('/\s+/', ' ', $name));
		return $name;
	}

	public static function playerDisplayName(array $player) {
		$parts = array();
		foreach (array('full_name', 'kunstname', 'vorname', 'nachname') as $key) {
			if (isset($player[$key]) && strlen(trim((string) $player[$key]))) {
				$parts[] = trim((string) $player[$key]);
			}
		}
		if (isset($player['full_name']) && strlen(trim((string) $player['full_name']))) {
			return trim((string) $player['full_name']);
		}
		$name = trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
		if ($name === '' && isset($player['kunstname'])) {
			$name = trim((string) $player['kunstname']);
		}
		return $name;
	}

	public static function buildClubPlayerIndex($clubUrl, $sourceDump = '') {
		$clubUrl = trim((string) $clubUrl);
		if ($clubUrl === '' && trim((string) $sourceDump) === '') {
			return array();
		}
		$html = trim((string) $sourceDump);
		if ($html === '') {
			$html = self::fetchUrl($clubUrl);
		}
		if ($html === '') {
			return array();
		}

		$players = self::parseClubPlayers($html, $clubUrl);
		$index = array();
		foreach ($players as $row) {
			$aliases = isset($row['aliases']) && is_array($row['aliases']) ? $row['aliases'] : array($row['name']);
			foreach ($aliases as $alias) {
				$key = self::normalizeName($alias);
				if ($key === '') {
					continue;
				}
				if (!isset($index[$key]) || self::scoreRow($row) > self::scoreRow($index[$key])) {
					$index[$key] = $row;
				}
			}
		}
		return $index;
	}

	/**
	 * Stores every player seen on an FMInside squad page. The cache deliberately
	 * has no club relation: FMInside often trails real transfers and the same
	 * exact player must remain reusable after a move or while he is a free agent.
	 */
	public static function rememberPlayerIndex(DbConnection $db, array $index) {
		if (!self::persistentIndexTableExists($db) || !count($index)) return 0;
		$stored = 0;
		$unique = array();
		foreach ($index as $row) {
			$name = trim((string) ($row['name'] ?? ''));
			$key = self::normalizeName($name);
			if ($key === '') continue;
			$id = trim((string) ($row['id'] ?? ''));
			$unique[$key . '|' . $id] = $row;
		}
		foreach ($unique as $row) {
			$name = trim((string) ($row['name'] ?? ''));
			$key = self::normalizeName($name);
			$id = trim((string) ($row['id'] ?? ''));
			$url = trim((string) ($row['url'] ?? ''));
			if (empty($row['attributes'])) {
				$lookupId = $db->connection->real_escape_string($id);
				$lookupKey = $db->connection->real_escape_string($key);
				$oldRes = @$db->connection->query("SELECT `player_json` FROM `fminside_player_cache` WHERE `normalized_name`='" . $lookupKey . "' AND `fminside_player_id`='" . $lookupId . "' LIMIT 1");
				if ($oldRes && ($old = $oldRes->fetch_assoc())) {
					$oldJson = json_decode((string) ($old['player_json'] ?? ''), true);
					if (is_array($oldJson) && !empty($oldJson['attributes']) && is_array($oldJson['attributes'])) {
						$row['attributes'] = $oldJson['attributes'];
					}
				}
				if ($oldRes) $oldRes->free();
			}
			$json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if ($json === false) continue;
			$sql = "INSERT INTO `fminside_player_cache` (`normalized_name`,`player_name`,`fminside_player_id`,`player_url`,`rating`,`potential`,`player_json`,`last_seen_at`) VALUES ('"
				. $db->connection->real_escape_string($key) . "','" . $db->connection->real_escape_string($name) . "','"
				. $db->connection->real_escape_string($id) . "','" . $db->connection->real_escape_string($url) . "',"
				. (int) ($row['rating'] ?? 0) . "," . (int) ($row['potential'] ?? 0) . ",'"
				. $db->connection->real_escape_string($json) . "'," . time() . ") ON DUPLICATE KEY UPDATE `player_name`=VALUES(`player_name`),`player_url`=VALUES(`player_url`),`rating`=GREATEST(`rating`,VALUES(`rating`)),`potential`=GREATEST(`potential`,VALUES(`potential`)),`player_json`=VALUES(`player_json`),`last_seen_at`=VALUES(`last_seen_at`)";
			if (@$db->connection->query($sql)) $stored++;
		}
		return $stored;
	}

	/** Returns a cached row only for an exact normalized name and no ambiguity. */
	public static function findRememberedPlayer(DbConnection $db, $displayName) {
		$key = self::normalizeName($displayName);
		if ($key === '' || !self::persistentIndexTableExists($db)) return null;
		$safe = $db->connection->real_escape_string($key);
		$res = @$db->connection->query("SELECT `player_json`,`fminside_player_id` FROM `fminside_player_cache` WHERE `normalized_name`='" . $safe . "' ORDER BY `last_seen_at` DESC LIMIT 3");
		if (!$res) return null;
		$rows = array(); $ids = array();
		while ($cacheRow = $res->fetch_assoc()) {
			$decoded = json_decode((string) ($cacheRow['player_json'] ?? ''), true);
			if (!is_array($decoded)) continue;
			$id = trim((string) ($cacheRow['fminside_player_id'] ?? ''));
			$identity = $id !== '' ? $id : trim((string) ($decoded['url'] ?? ''));
			$ids[$identity] = true;
			$rows[] = $decoded;
		}
		$res->free();
		// Never guess between genuinely different people with the same exact name.
		if (!count($rows) || count($ids) > 1) return null;
		return $rows[0];
	}

	private static function persistentIndexTableExists(DbConnection $db) {
		if (self::$persistentIndexReady) return true;
		$res = @$db->connection->query("SHOW TABLES LIKE 'fminside_player_cache'");
		$ok = $res && $res->num_rows > 0;
		if ($res) $res->free();
		if ($ok) self::$persistentIndexReady = true;
		return $ok;
	}

	/** Lists active WS players whose FMInside attributes are absent and whether a cached exact match exists. */
	public static function auditMissingAttributes(DbConnection $db, $clubId = 0, $limit = 1000) {
		self::backfillCacheFromExistingPlayers($db);
		$clubId = (int) $clubId; $limit = max(1, min(5000, (int) $limit));
		$where = "S.status = '1' AND (S.fminside_attributes_json IS NULL OR S.fminside_attributes_json = '')";
		if ($clubId > 0) $where .= ' AND S.verein_id = ' . $clubId;
		$sql = "SELECT S.*,V.name AS club_name FROM `spieler` S LEFT JOIN `verein` V ON V.id=S.verein_id WHERE " . $where . " ORDER BY V.name,S.nachname,S.vorname LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$out = array('missing' => 0, 'cached_ready' => 0, 'cached_profile_needed' => 0, 'not_cached' => 0, 'players' => array());
		if (!$res) return $out;
		while ($player = $res->fetch_assoc()) {
			$name = trim((string) ($player['kunstname'] ?? ''));
			if ($name === '') $name = trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
			$cached = self::findRememberedPlayer($db, $name);
			$status = 'not_cached';
			if ($cached) $status = !empty($cached['attributes']) ? 'cached_ready' : 'cached_profile_needed';
			$out['missing']++; $out[$status]++;
			$out['players'][] = array('id' => (int) $player['id'], 'name' => $name, 'club' => (string) ($player['club_name'] ?? ''), 'status' => $status, 'cached' => $cached, 'player' => $player);
		}
		$res->free();
		return $out;
	}

	/** Lists clubs whose active players still miss FMInside ratings or detail attributes. */
	public static function auditClubsMissingFmInside(DbConnection $db, $onlyProblems = true, $limit = 1000) {
		$limit = max(1, min(5000, (int) $limit));
		$onlyProblems = (bool) $onlyProblems;
		$sql = "SELECT V.id,V.name,V.fminside_club_url,"
			. "COUNT(S.id) AS player_count,"
			. "SUM(CASE WHEN S.fminside_player_id IS NOT NULL AND S.fminside_player_id<>'' THEN 1 ELSE 0 END) AS with_player_id,"
			. "SUM(CASE WHEN S.fminside_rating IS NOT NULL AND S.fminside_rating>0 THEN 1 ELSE 0 END) AS with_rating,"
			. "SUM(CASE WHEN S.fminside_potential IS NOT NULL AND S.fminside_potential>0 THEN 1 ELSE 0 END) AS with_potential,"
			. "SUM(CASE WHEN S.fminside_attributes_json IS NOT NULL AND S.fminside_attributes_json<>'' THEN 1 ELSE 0 END) AS with_attributes "
			. "FROM `verein` V LEFT JOIN `spieler` S ON S.verein_id=V.id AND S.status='1' "
			. "WHERE V.status='1' AND (V.nationalteam IS NULL OR V.nationalteam<>'1') "
			. "GROUP BY V.id,V.name,V.fminside_club_url "
			. "HAVING player_count > 0 "
			. ($onlyProblems ? "AND (with_rating < player_count OR with_potential < player_count OR with_attributes < player_count) " : '')
			. "ORDER BY (player_count - with_rating) DESC,(player_count - with_attributes) DESC,V.name ASC LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$out = array('clubs' => array(), 'club_count' => 0, 'players' => 0, 'missing_rating' => 0, 'missing_potential' => 0, 'missing_attributes' => 0);
		if (!$res) {
			return $out;
		}
		while ($row = $res->fetch_assoc()) {
			$players = (int) ($row['player_count'] ?? 0);
			$missingRating = max(0, $players - (int) ($row['with_rating'] ?? 0));
			$missingPotential = max(0, $players - (int) ($row['with_potential'] ?? 0));
			$missingAttributes = max(0, $players - (int) ($row['with_attributes'] ?? 0));
			$row['player_count'] = $players;
			$row['with_player_id'] = (int) ($row['with_player_id'] ?? 0);
			$row['with_rating'] = (int) ($row['with_rating'] ?? 0);
			$row['with_potential'] = (int) ($row['with_potential'] ?? 0);
			$row['with_attributes'] = (int) ($row['with_attributes'] ?? 0);
			$row['missing_rating'] = $missingRating;
			$row['missing_potential'] = $missingPotential;
			$row['missing_attributes'] = $missingAttributes;
			$row['status'] = ($missingRating === 0 && $missingPotential === 0 && $missingAttributes === 0) ? 'OK' : (($missingRating >= $players || $missingPotential >= $players) ? 'FMInside fehlt' : 'Teilweise');
			$out['clubs'][] = $row;
			$out['club_count']++;
			$out['players'] += $players;
			$out['missing_rating'] += $missingRating;
			$out['missing_potential'] += $missingPotential;
			$out['missing_attributes'] += $missingAttributes;
		}
		$res->free();
		return $out;
	}

	/** Seeds the new cache from players imported before migration 202608130005. */
	public static function backfillCacheFromExistingPlayers(DbConnection $db) {
		if (!self::persistentIndexTableExists($db)) return 0;
		$res = @$db->connection->query("SELECT vorname,nachname,kunstname,fminside_player_id,fminside_player_url,fminside_rating,fminside_potential,fminside_attributes_json FROM `spieler` WHERE fminside_player_id IS NOT NULL AND fminside_player_id<>''");
		if (!$res) return 0; $index = array();
		while ($p = $res->fetch_assoc()) {
			$name = trim((string) ($p['kunstname'] ?? '')); if ($name === '') $name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
			$attrs = json_decode((string) ($p['fminside_attributes_json'] ?? ''), true); if (!is_array($attrs)) $attrs = array();
			$index[] = array('id'=>(string) $p['fminside_player_id'],'name'=>$name,'url'=>(string) ($p['fminside_player_url'] ?? ''),'rating'=>(int) ($p['fminside_rating'] ?? 0),'potential'=>(int) ($p['fminside_potential'] ?? 0),'attributes'=>$attrs);
		}
		$res->free(); return self::rememberPlayerIndex($db, $index);
	}

	/** Reloads all FMInside club URLs already stored at WS clubs into the global cache. */
	public static function refreshStoredClubIndexes(DbConnection $db) {
		$res = @$db->connection->query("SELECT id,name,fminside_club_url FROM `verein` WHERE fminside_club_url IS NOT NULL AND fminside_club_url<>'' ORDER BY name");
		$out = array('clubs'=>0,'players'=>0,'failed'=>0);
		if (!$res) return $out;
		while ($club = $res->fetch_assoc()) {
			try { $idx = self::buildClubPlayerIndex((string) $club['fminside_club_url'], ''); if (!count($idx)) { $out['failed']++; continue; } $out['clubs']++; $out['players'] += self::rememberPlayerIndex($db, $idx); }
			catch (\Throwable $e) { $out['failed']++; }
		}
		$res->free(); self::backfillCacheFromExistingPlayers($db); return $out;
	}

	/** Applies exact cached matches to currently missing player attribute rows. */
	public static function applyRememberedAttributes(DbConnection $db, $clubId = 0, $updateCoreRatings = false) {
		$audit = self::auditMissingAttributes($db, $clubId, 5000);
		$stats = array('checked' => count($audit['players']), 'updated' => 0, 'profile_loaded' => 0, 'failed' => 0, 'not_cached' => 0);
		$tableCols = array();
		$colRes = @$db->connection->query('SHOW COLUMNS FROM `spieler`');
		if ($colRes) { while ($c = $colRes->fetch_assoc()) $tableCols[(string) $c['Field']] = true; $colRes->free(); }
		foreach ($audit['players'] as $entry) {
			$cached = $entry['cached'];
			if (!$cached) { $stats['not_cached']++; continue; }
			if (empty($cached['attributes'])) {
				$cached = self::hydrateProfileAttributes($cached);
				if (!empty($cached['attributes'])) { $stats['profile_loaded']++; self::rememberPlayerIndex($db, array($cached)); }
			}
			if (empty($cached['attributes']) || (int) ($cached['rating'] ?? 0) < 1) { $stats['failed']++; continue; }
			$p = $entry['player'];
			$tmPlayer = array('full_name' => $entry['name'], 'age' => !empty($p['geburtstag']) ? max(16, (int) date('Y') - (int) substr((string) $p['geburtstag'], 0, 4)) : 22);
			$current = array(); foreach ($p as $k => $v) if (strpos((string) $k, 'pa_') === 0) $current[$k] = $v;
			$position = trim((string) ($p['position_main'] ?? 'ZM')); if ($position === '') $position = 'ZM';
			$cols = self::buildColumnsForPlayer($cached, $tmPlayer, $position, (string) ($p['team_type'] ?? 'first'), $current);
			if (!$updateCoreRatings) {
				// "Attribute nachziehen" darf standardmaessig eine bereits
				// ausbalancierte WS-Spielstaerke nicht veraendern.
				foreach (array('w_staerke','potenzial','potenzial_band_min','potenzial_band_max','potenzial_trend','potenzial_trait','talent','talent_factor','development_rate','pro_readiness') as $protectedColumn) {
					unset($cols[$protectedColumn]);
				}
			}
			$filtered = array(); foreach ($cols as $k => $v) if (isset($tableCols[$k])) $filtered[$k] = $v;
			if (!count($filtered)) { $stats['failed']++; continue; }
			try {
				$beforeAudit = class_exists('PlayerDevelopmentPipelineService')
					? PlayerDevelopmentPipelineService::captureSeniorSnapshot($db, (int) $p['id'])
					: array();
				$db->queryUpdate($filtered, 'spieler', 'id = %d', (int) $p['id']);
				if (class_exists('PlayerDevelopmentPipelineService')) {
					PlayerDevelopmentPipelineService::recordSeniorAdministrativeChange(
						$db,
						(int) $p['id'],
						'fminside_attribute_import',
						(string) ($cached['id'] ?? ''),
						$beforeAudit
					);
				}
				$stats['updated']++;
			} catch (\Throwable $e) { $stats['failed']++; }
		}
		return $stats;
	}

	/**
	 * Finds the old FMInside scale bug without touching legitimate top players.
	 *
	 * Older imports only divided CA/PA values above 100 by two. A raw FM value
	 * such as 98 therefore became FTG strength 98 instead of 49. The combination
	 * of an imported 80-100 rating, matching 80+ strength and a market value up to
	 * two million is the reliable signature of that bug in existing databases.
	 *
	 * @return array{checked:int,candidates:int,players:array<int,array<string,mixed>>}
	 */
	public static function auditMisScaledRatings(DbConnection $db, $clubId = 0, $limit = 5000) {
		$clubId = max(0, (int) $clubId);
		$limit = max(1, min(20000, (int) $limit));
		$where = "P.status='1' AND P.fminside_rating BETWEEN 80 AND 100"
			. " AND P.w_staerke>=80 AND P.marktwert<=2000000";
		if ($clubId > 0) {
			$where .= ' AND P.verein_id=' . $clubId;
		}
		$sql = "SELECT P.*,V.name AS club_name FROM `spieler` P LEFT JOIN `verein` V ON V.id=P.verein_id"
			. " WHERE " . $where . " ORDER BY P.w_staerke DESC,P.id ASC LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$players = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$raw = (int) ($row['fminside_rating'] ?? 0);
				$row['corrected_strength'] = self::toCfmRating($raw);
				$row['display_name'] = self::playerDisplayName($row);
				$players[] = $row;
			}
			$res->free();
		}
		return array('checked' => count($players), 'candidates' => count($players), 'players' => $players);
	}

	/**
	 * Repairs only rows returned by auditMisScaledRatings(). Market values stay
	 * untouched. Existing real FMInside detail attributes are retained; generated
	 * attributes are rebuilt around the corrected strength.
	 *
	 * @return array{checked:int,updated:int,failed:int,players:array<int,array<string,mixed>>}
	 */
	public static function repairMisScaledRatings(DbConnection $db, $clubId = 0) {
		$audit = self::auditMisScaledRatings($db, $clubId, 20000);
		$stats = array('checked' => (int) $audit['candidates'], 'updated' => 0, 'failed' => 0, 'players' => array());
		$tableCols = array();
		$colRes = @$db->connection->query('SHOW COLUMNS FROM `spieler`');
		if ($colRes) {
			while ($column = $colRes->fetch_assoc()) $tableCols[(string) $column['Field']] = true;
			$colRes->free();
		}
		foreach ($audit['players'] as $player) {
			$rawRating = (int) ($player['fminside_rating'] ?? 0);
			$rawPotential = (int) ($player['fminside_potential'] ?? 0);
			$attributes = json_decode((string) ($player['fminside_attributes_json'] ?? ''), true);
			if (!is_array($attributes)) $attributes = array();
			$current = array();
			foreach ($player as $key => $value) {
				if (strpos((string) $key, 'pa_') === 0 || in_array((string) $key, array('w_staerke','w_technik','w_kondition'), true)) {
					$current[$key] = $value;
				}
			}
			$fmPlayer = array(
				'id' => (string) ($player['fminside_player_id'] ?? ''),
				'url' => (string) ($player['fminside_player_url'] ?? ''),
				'name' => (string) ($player['display_name'] ?? ''),
				'rating' => $rawRating,
				'potential' => ($rawPotential >= $rawRating && $rawPotential <= 100) ? $rawPotential : 0,
				'attributes' => $attributes,
			);
			$tmPlayer = array(
				'full_name' => (string) ($player['display_name'] ?? ''),
				'age' => (int) ($player['age'] ?? 22),
			);
			$position = trim((string) ($player['position_main'] ?? 'ZM'));
			if ($position === '') $position = 'ZM';
			$columns = self::buildColumnsForPlayer($fmPlayer, $tmPlayer, $position, (string) ($player['team_type'] ?? 'first'), $current);
			$filtered = array();
			foreach ($columns as $key => $value) if (isset($tableCols[$key])) $filtered[$key] = $value;
			try {
				$before = class_exists('PlayerDevelopmentPipelineService')
					? PlayerDevelopmentPipelineService::captureSeniorSnapshot($db, (int) $player['id']) : array();
				$db->queryUpdate($filtered, 'spieler', 'id = %d', (int) $player['id']);
				if (class_exists('PlayerDevelopmentPipelineService')) {
					PlayerDevelopmentPipelineService::recordSeniorAdministrativeChange(
						$db, (int) $player['id'], 'fminside_scale_repair', (string) ($player['fminside_player_id'] ?? ''), $before
					);
				}
				$stats['updated']++;
				$stats['players'][] = array(
					'name' => (string) ($player['display_name'] ?? ''), 'club' => (string) ($player['club_name'] ?? ''),
					'before' => (int) ($player['w_staerke'] ?? 0), 'after' => (int) ($columns['w_staerke'] ?? 0), 'status' => 'Korrigiert'
				);
			} catch (Throwable $e) {
				$stats['failed']++;
				$stats['players'][] = array(
					'name' => (string) ($player['display_name'] ?? ''), 'club' => (string) ($player['club_name'] ?? ''),
					'before' => (int) ($player['w_staerke'] ?? 0), 'after' => 0, 'status' => $e->getMessage()
				);
			}
		}
		return $stats;
	}

	/** Applies one pasted/current FMInside club source directly to already imported WS players. */
	public static function applyClubSourceToExistingPlayers(DbConnection $db, $clubId, $clubUrl, $sourceDump = '', $updateCoreRatings = true, $fetchProfiles = true) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			throw new Exception('Bitte einen Verein auswaehlen.');
		}
		$index = self::buildClubPlayerIndex($clubUrl, $sourceDump);
		if (!count($index)) {
			throw new Exception('FMInside-Quelle enthaelt keine lesbaren Spieler. Bitte Vereinslink oder Quelltext pruefen.');
		}
		self::rememberPlayerIndex($db, $index);
		$tableCols = array();
		$colRes = @$db->connection->query('SHOW COLUMNS FROM `spieler`');
		if ($colRes) {
			while ($c = $colRes->fetch_assoc()) $tableCols[(string) $c['Field']] = true;
			$colRes->free();
		}
		$res = @$db->connection->query('SELECT * FROM `spieler` WHERE `verein_id`=' . $clubId . " AND `status`='1' ORDER BY `id` ASC");
		$stats = array(
			'index' => count($index),
			'checked' => 0,
			'matched' => 0,
			'updated' => 0,
			'failed' => 0,
			'not_matched' => 0,
			'with_attributes' => 0,
			'without_attributes' => 0,
			'estimated_attributes' => 0,
			'profile_attempted' => 0,
			'profile_success' => 0,
			'profile_failed' => 0,
			'details' => array()
		);
		if (!$res) {
			return $stats;
		}
		while ($p = $res->fetch_assoc()) {
			$stats['checked']++;
			$name = trim((string) ($p['kunstname'] ?? ''));
			if ($name === '') $name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
			$match = self::matchPlayer($index, $name);
			$matchSource = 'Vereinsquelle';
			if (!$match) {
				$match = self::findRememberedPlayer($db, $name);
				$matchSource = 'interner Cache';
			}
			if (!$match) {
				$stats['not_matched']++;
				$stats['details'][] = array('name' => $name, 'status' => 'Nicht gefunden');
				continue;
			}
			$stats['matched']++;
			$profileAttempted = false;
			if ($fetchProfiles && empty($match['attributes']) && (int) ($match['rating'] ?? 0) > 0 && !empty($match['url'])) {
				$profileAttempted = true;
				$stats['profile_attempted']++;
				$match = self::hydrateProfileAttributes($match);
			}
			$attributeCount = isset($match['attributes']) && is_array($match['attributes']) ? count($match['attributes']) : 0;
			if ($attributeCount > 0) {
				$stats['with_attributes']++;
				if ($profileAttempted) $stats['profile_success']++;
				self::rememberPlayerIndex($db, array($match));
			} else {
				$stats['without_attributes']++;
				if ($profileAttempted) $stats['profile_failed']++;
				if ((int) ($match['rating'] ?? 0) > 0) {
					$stats['estimated_attributes']++;
				}
			}
			$age = !empty($p['geburtstag']) ? max(16, (int) date('Y') - (int) substr((string) $p['geburtstag'], 0, 4)) : (int) ($p['age'] ?? 22);
			$current = array();
			foreach ($p as $k => $v) {
				if (strpos((string) $k, 'pa_') === 0 || in_array((string) $k, array('w_staerke','w_technik','w_kondition'), true)) $current[$k] = $v;
			}
			$position = trim((string) ($p['position_main'] ?? 'ZM'));
			if ($position === '') $position = 'ZM';
			$cols = self::buildColumnsForPlayer($match, array('full_name' => $name, 'age' => $age), $position, (string) ($p['team_type'] ?? 'first'), $current);
			if ($attributeCount < 1) {
				$cols = self::keepExistingAttributeColumnsWhenEstimated($cols);
			}
			if (!$updateCoreRatings) {
				foreach (array('w_staerke','potenzial','potenzial_band_min','potenzial_band_max','potenzial_trend','potenzial_trait','talent','talent_factor','development_rate','pro_readiness') as $protectedColumn) {
					unset($cols[$protectedColumn]);
				}
			}
			$filtered = array();
			foreach ($cols as $k => $v) {
				if (isset($tableCols[$k])) $filtered[$k] = $v;
			}
			if (!count($filtered)) {
				$stats['failed']++;
				$stats['details'][] = array('name' => $name, 'status' => 'Keine passenden DB-Spalten');
				continue;
			}
			try {
				$beforeAudit = class_exists('PlayerDevelopmentPipelineService')
					? PlayerDevelopmentPipelineService::captureSeniorSnapshot($db, (int) $p['id'])
					: array();
				$db->queryUpdate($filtered, 'spieler', 'id = %d', (int) $p['id']);
				if (class_exists('PlayerDevelopmentPipelineService')) {
					PlayerDevelopmentPipelineService::recordSeniorAdministrativeChange($db, (int) $p['id'], 'fminside_club_source_repair', (string) ($match['id'] ?? ''), $beforeAudit);
				}
				$stats['updated']++;
				$status = ($attributeCount > 0 ? 'Aktualisiert mit echten Detailattributen' : 'Aktualisiert mit Basisattributen aus Rating/Position') . ' (' . $matchSource . ')';
				if ($profileAttempted && $attributeCount < 1) {
					$status .= ' - Profilabruf ohne lesbare Attribute';
				}
				$stats['details'][] = array('name' => $name, 'status' => $status, 'rating' => (int) ($match['rating'] ?? 0), 'potential' => (int) ($match['potential'] ?? 0), 'attributes' => $attributeCount);
			} catch (\Throwable $e) {
				$stats['failed']++;
				$stats['details'][] = array('name' => $name, 'status' => 'Fehler: ' . $e->getMessage());
			}
		}
		$res->free();
		if (trim((string) $clubUrl) !== '') {
			$db->queryUpdate(array('fminside_club_url' => trim((string) $clubUrl)), 'verein', 'id = %d', $clubId);
		}
		return $stats;
	}

	/** Applies one FMInside player profile source to one already imported WS player. */
	public static function applyPlayerProfileSourceToExistingPlayer(DbConnection $db, $clubId, $profileUrl, $sourceDump = '', $playerId = 0, $updateCoreRatings = true, $ratingOverride = 0, $potentialOverride = 0) {
		$clubId = (int) $clubId;
		$playerId = (int) $playerId;
		$row = self::buildProfilePlayerRow($profileUrl, $sourceDump);
		$ratingOverride = max(0, min(200, (int) $ratingOverride));
		$potentialOverride = max(0, min(200, (int) $potentialOverride));
		$coreSource = 'Quelltext';
		if ($ratingOverride > 0) {
			$row['rating'] = $ratingOverride;
			$coreSource = 'manuelle FMInside-Kopfwerte';
		}
		if ($potentialOverride > 0) {
			$row['potential'] = $potentialOverride;
			$coreSource = 'manuelle FMInside-Kopfwerte';
		}
		if (empty($row['attributes'])) {
			throw new Exception('FMInside-Spielerprofil enthaelt keine lesbaren Detailattribute. Bitte wirklich den Quelltext der Spielerprofilseite einfuegen.');
		}

		self::rememberPlayerIndex($db, array($row));

		$where = "`status`='1'";
		if ($playerId > 0) {
			$where .= ' AND `id`=' . $playerId;
		} else {
			if ($clubId > 0) {
				$where .= ' AND `verein_id`=' . $clubId;
			}
			$where .= " ORDER BY `id` ASC";
		}
		$res = @$db->connection->query('SELECT * FROM `spieler` WHERE ' . $where . ($playerId > 0 ? ' LIMIT 1' : ''));
		if (!$res) {
			throw new Exception('Spieler konnten nicht gelesen werden.');
		}

		$target = null;
		$ambiguous = false;
		if ($playerId > 0) {
			$target = $res->fetch_assoc();
		} else {
			while ($p = $res->fetch_assoc()) {
				$name = trim((string) ($p['kunstname'] ?? ''));
				if ($name === '') $name = trim((string) ($p['vorname'] ?? '') . ' ' . (string) ($p['nachname'] ?? ''));
				if (self::matchPlayer(array(self::normalizeName((string) $row['name']) => $row), $name)) {
					if ($target !== null) {
						$ambiguous = true;
						break;
					}
					$target = $p;
				}
			}
		}
		$res->free();

		if ($ambiguous) {
			throw new Exception('Mehrere Spieler passen auf dieses FMInside-Profil. Bitte Spieler-ID gezielt auswaehlen.');
		}
		if (!$target) {
			throw new Exception('Kein passender Spieler im Websoccer-Bestand gefunden.');
		}

		$tableCols = array();
		$colRes = @$db->connection->query('SHOW COLUMNS FROM `spieler`');
		if ($colRes) {
			while ($c = $colRes->fetch_assoc()) $tableCols[(string) $c['Field']] = true;
			$colRes->free();
		}

		$name = trim((string) ($target['kunstname'] ?? ''));
		if ($name === '') $name = trim((string) ($target['vorname'] ?? '') . ' ' . (string) ($target['nachname'] ?? ''));
		$age = !empty($target['geburtstag']) ? max(16, (int) date('Y') - (int) substr((string) $target['geburtstag'], 0, 4)) : (int) ($target['age'] ?? 22);
		$current = array();
		foreach ($target as $k => $v) {
			if (strpos((string) $k, 'pa_') === 0 || in_array((string) $k, array('w_staerke','w_technik','w_kondition'), true)) $current[$k] = $v;
		}
		$position = trim((string) ($target['position_main'] ?? 'ZM'));
		if ($position === '') $position = 'ZM';
		$cols = self::buildColumnsForPlayer($row, array('full_name' => $name, 'age' => $age), $position, (string) ($target['team_type'] ?? 'first'), $current);
		$coreValuesAvailable = ((int) ($row['rating'] ?? 0) > 0 && (int) ($row['potential'] ?? 0) > 0);
		$coreRatingsApplied = ($updateCoreRatings && $coreValuesAvailable);
		if (!$coreRatingsApplied) {
			foreach (array('w_staerke','potenzial','potenzial_band_min','potenzial_band_max','potenzial_trend','potenzial_trait','talent','talent_factor','development_rate','pro_readiness','fminside_rating','fminside_potential') as $protectedColumn) {
				unset($cols[$protectedColumn]);
			}
		}
		$filtered = array();
		foreach ($cols as $k => $v) {
			if (isset($tableCols[$k])) $filtered[$k] = $v;
		}
		if (!count($filtered)) {
			throw new Exception('Keine passenden DB-Spalten fuer die FMInside-Werte gefunden.');
		}
		$beforeAudit = class_exists('PlayerDevelopmentPipelineService')
			? PlayerDevelopmentPipelineService::captureSeniorSnapshot($db, (int) $target['id'])
			: array();
		$db->queryUpdate($filtered, 'spieler', 'id = %d', (int) $target['id']);
		if (class_exists('PlayerDevelopmentPipelineService')) {
			PlayerDevelopmentPipelineService::recordSeniorAdministrativeChange($db, (int) $target['id'], 'fminside_profile_source_repair', (string) ($row['id'] ?? ''), $beforeAudit);
		}
		return array(
			'player_id' => (int) $target['id'],
			'name' => $name,
			'fminside_name' => (string) ($row['name'] ?? ''),
			'rating' => (int) ($row['rating'] ?? 0),
			'potential' => (int) ($row['potential'] ?? 0),
			'attributes' => count($row['attributes']),
			'core_ratings_applied' => $coreRatingsApplied,
			'core_source' => $coreSource,
		);
	}

	/**
	 * Reads one FMInside profile for a new player form (auction or youth).
	 * Unlike the repair flow this does not write to the database. It returns
	 * identity, position, rating/potential and ready-to-use FTG attributes.
	 *
	 * @return array<string,mixed>
	 */
	public static function extractProfileForNewPlayer($profileUrl, $sourceDump = '', $teamType = 'first') {
		$profileUrl = trim((string) $profileUrl);
		$html = trim((string) $sourceDump);
		if ($html === '' && $profileUrl !== '') {
			$html = self::fetchUrl($profileUrl);
		}
		if ($html === '') {
			throw new Exception('FMInside-Spielerprofil konnte nicht gelesen werden. Bitte einen Profil-Link oder den Seitenquelltext einfügen.');
		}

		$profile = self::buildProfilePlayerRow($profileUrl, $html);
		if (empty($profile['attributes'])) {
			throw new Exception('FMInside-Spielerprofil enthält keine lesbaren Detailattribute. Bitte wirklich den Quelltext der Spielerprofilseite einfügen.');
		}

		$identity = self::extractProfileIdentityForNewPlayer($html, (string) ($profile['name'] ?? ''));
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition((string) $identity['position_main']);
		$rating = self::toCfmRating((int) ($profile['rating'] ?? 0));
		$age = (int) $identity['age'];
		if ($age < 14 || $age > 45) {
			$age = strtolower((string) $teamType) === 'u19' ? 17 : 22;
		}
		$columns = self::buildColumnsForPlayer(
			$profile,
			array('full_name' => (string) $identity['name'], 'age' => $age),
			$positionMain,
			(string) $teamType,
			array('w_staerke' => $rating)
		);

		return array_merge($identity, array(
			'profile_url' => (string) ($profile['url'] ?? $profileUrl),
			'profile_id' => (string) ($profile['id'] ?? ''),
			'rating' => $rating,
			'potential' => self::toCfmRating((int) ($profile['potential'] ?? 0)),
			'attributes_count' => count((array) ($profile['attributes'] ?? array())),
			'columns' => $columns,
		));
	}

	/** @return array<string,mixed> */
	private static function extractProfileIdentityForNewPlayer($html, $fallbackName = '') {
		$text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8');
		$text = trim(preg_replace('/\s+/u', ' ', $text));
		$name = trim((string) $fallbackName);
		if (preg_match('/\bName:\s*([^:]{3,90}?)(?:\s+Full name:|\s+Date of birth:|\s+Age:|\s+Positions?:)/iu', $text, $m)) {
			$name = trim((string) $m[1]);
		}
		$parts = preg_split('/\s+/u', $name, 2);
		$first = isset($parts[0]) ? trim((string) $parts[0]) : '';
		$last = isset($parts[1]) ? trim((string) $parts[1]) : '';
		if ($last === '') {
			$last = $first;
			$first = '-';
		}

		$positionText = '';
		if (preg_match('/\bPositions?:\s*(.{2,160}?)(?:\s+(?:Preferred foot|Foot|Nationality|Date of birth|Age|Height):|$)/iu', $text, $m)) {
			$positionText = trim((string) $m[1]);
		}
		$positionLower = function_exists('mb_strtolower') ? mb_strtolower($positionText, 'UTF-8') : strtolower($positionText);
		$position = 'Mittelfeld';
		$positionMain = 'ZM';
		if (preg_match('/goalkeeper|torwart/u', $positionLower)) {
			$position = 'Torwart'; $positionMain = 'T';
		} elseif (preg_match('/left[ -]?(back|wing.?back)|linksverteid/u', $positionLower)) {
			$position = 'Abwehr'; $positionMain = 'LV';
		} elseif (preg_match('/right[ -]?(back|wing.?back)|rechtsverteid/u', $positionLower)) {
			$position = 'Abwehr'; $positionMain = 'RV';
		} elseif (preg_match('/centre[ -]?back|center[ -]?back|central defender|innenverteid/u', $positionLower)) {
			$position = 'Abwehr'; $positionMain = 'IV';
		} elseif (preg_match('/defensive midfield|defensive midfielder|sechser/u', $positionLower)) {
			$position = 'Mittelfeld'; $positionMain = 'DM';
		} elseif (preg_match('/attacking midfield|attacking midfielder|offensive midfield|zehner/u', $positionLower)) {
			$position = 'Mittelfeld'; $positionMain = 'OM';
		} elseif (preg_match('/left (midfielder|winger)|left midfield|linkes mittelfeld/u', $positionLower)) {
			$position = 'Mittelfeld'; $positionMain = 'LM';
		} elseif (preg_match('/right (midfielder|winger)|right midfield|rechtes mittelfeld/u', $positionLower)) {
			$position = 'Mittelfeld'; $positionMain = 'RM';
		} elseif (preg_match('/left forward|left wing|left attacker|linksaußen/u', $positionLower)) {
			$position = 'Sturm'; $positionMain = 'LS';
		} elseif (preg_match('/right forward|right wing|right attacker|rechtsaußen/u', $positionLower)) {
			$position = 'Sturm'; $positionMain = 'RS';
		} elseif (preg_match('/striker|centre forward|center forward|forward|stürmer/u', $positionLower)) {
			$position = 'Sturm'; $positionMain = 'MS';
		} elseif (preg_match('/central midfield|centre midfield|center midfield|mittelfeld/u', $positionLower)) {
			$position = 'Mittelfeld'; $positionMain = 'ZM';
		}

		$age = 0;
		if (preg_match('/\bAge:\s*(\d{1,2})\b/iu', $text, $m)) {
			$age = (int) $m[1];
		}
		$birthday = '';
		if (preg_match('/\bDate of birth:\s*(\d{1,2}[.\/-]\d{1,2}[.\/-]\d{4})/iu', $text, $m)) {
			$rawBirthday = str_replace('/', '.', (string) $m[1]);
			foreach (array('d.m.Y', 'm.d.Y', 'Y.m.d') as $format) {
				$date = DateTime::createFromFormat($format, $rawBirthday);
				if ($date) { $birthday = $date->format('Y-m-d'); break; }
			}
		}
		if ($age < 1 && $birthday !== '') {
			$age = (int) (new DateTime($birthday))->diff(new DateTime('today'))->y;
		}
		return array('name' => $name, 'vorname' => $first, 'nachname' => $last, 'age' => $age, 'geburtstag' => $birthday, 'position' => $position, 'position_main' => $positionMain);
	}

	private static function scoreRow(array $row) {
		return (int) ($row['rating'] ?? 0) + (int) ($row['potential'] ?? 0);
	}

	private static function fetchUrl($url) {
		return ''; // Only supplied, authorized HTML is accepted by the import center.
	}

	private static function looksLikeBlockedPage($html) {
		$html = (string) $html;
		if ($html === '') return true;
		foreach (array('Attention Required', 'cf-error-code', 'Just a moment...', 'Enable JavaScript and cookies', 'Access denied') as $marker) {
			if (stripos($html, $marker) !== false) return true;
		}
		return false;
	}

	private static function parseClubPlayers($html, $clubUrl) {
		$out = array();
		$pageText = html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8');
		$pageText = trim(preg_replace('/\s+/u', ' ', $pageText));
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$ok = $dom->loadHTML('<?xml encoding="UTF-8">' . (string) $html);
		libxml_clear_errors();
		if (!$ok) {
			return $out;
		}
		$xpath = new DOMXPath($dom);
		$tableRows = $xpath->query("//*[@data-club-squad-row and .//a[contains(@href,'/players/')]]");
		if ($tableRows && $tableRows->length > 0) {
			foreach ($tableRows as $rowNode) {
				if (!$rowNode instanceof DOMElement) {
					continue;
				}
				$aNodes = $xpath->query(".//a[contains(@href,'/players/')]", $rowNode);
				if (!$aNodes || $aNodes->length < 1 || !($aNodes->item(0) instanceof DOMElement)) {
					continue;
				}
				$a = $aNodes->item(0);
				$href = (string) $a->getAttribute('href');
				$url = self::absoluteUrl($href, $clubUrl);
				$nameFromData = trim((string) $rowNode->getAttribute('data-name'));
				$nameFromTitle = trim(preg_replace('/\s+/u', ' ', (string) $a->getAttribute('title')));
				$nameFromLink = trim(preg_replace('/\s+/u', ' ', $a->textContent));
				$nameFromUrl = self::extractPlayerNameFromUrl($url);
				$name = strlen($nameFromTitle) >= 3 ? $nameFromTitle : (strlen($nameFromLink) >= 3 ? $nameFromLink : (strlen($nameFromData) >= 3 ? $nameFromData : $nameFromUrl));
				if ($name === '' || strlen($name) < 3) {
					continue;
				}
				$ability = (int) $rowNode->getAttribute('data-ability');
				$potential = (int) $rowNode->getAttribute('data-potential');
				if ($ability < 1) {
					$numbers = self::extractLeadingRatingNumbers(self::nearestContainerText($a), array($name, $nameFromLink, $nameFromUrl));
					$ability = isset($numbers[0]) ? (int) $numbers[0] : 0;
					$potential = isset($numbers[1]) ? (int) $numbers[1] : $potential;
				}
				$aliases = array();
				foreach (array($nameFromTitle, $nameFromLink, $nameFromData, $nameFromUrl, $name) as $alias) {
					$alias = trim((string) $alias);
					if (strlen($alias) >= 3) $aliases[] = $alias;
				}
				$out[] = array(
					'name' => $name,
					'aliases' => array_values(array_unique($aliases)),
					'url' => $url,
					'id' => self::extractPlayerId($url),
					'rating' => max(0, min(200, $ability)),
					'potential' => max(0, min(200, $potential)),
					'rating_source' => $ability > 0 ? 'club-table' : '',
				);
			}
			if (count($out)) {
				return $out;
			}
		}
		$rows = $xpath->query("//*[@id='player_table']//ul[contains(concat(' ', normalize-space(@class), ' '), ' player ')][.//a[contains(@href,'/players/')]]");
		if (!$rows || $rows->length < 1) {
			$rows = $xpath->query("//ul[contains(concat(' ', normalize-space(@class), ' '), ' player ')][.//a[contains(@href,'/players/')]]");
		}
		foreach ($rows as $rowNode) {
			if (!$rowNode instanceof DOMElement) {
				continue;
			}
			$aNodes = $xpath->query(".//a[contains(@href,'/players/')]", $rowNode);
			if (!$aNodes || $aNodes->length < 1 || !($aNodes->item(0) instanceof DOMElement)) {
				continue;
			}
			$a = $aNodes->item(0);
			$href = (string) $a->getAttribute('href');
			$url = self::absoluteUrl($href, $clubUrl);
			$nameFromLink = trim(preg_replace('/\s+/u', ' ', $a->textContent));
			$nameFromTitle = trim(preg_replace('/\s+/u', ' ', (string) $a->getAttribute('title')));
			$nameFromUrl = self::extractPlayerNameFromUrl($url);
			$name = strlen($nameFromTitle) >= 3 ? $nameFromTitle : (strlen($nameFromLink) >= 3 ? $nameFromLink : $nameFromUrl);
			if ($name === '' || strlen($name) < 3) {
				continue;
			}
			$aliases = array();
			foreach (array($nameFromTitle, $nameFromLink, $nameFromUrl, $name) as $alias) {
				$alias = trim((string) $alias);
				if (strlen($alias) >= 3) {
					$aliases[] = $alias;
				}
			}
			$ratingNodes = $xpath->query(".//li[contains(concat(' ', normalize-space(@class), ' '), ' rating ')]", $rowNode);
			$numbers = array();
			if ($ratingNodes && $ratingNodes->length > 0 && $ratingNodes->item(0) instanceof DOMElement) {
				$numbers = self::extractCardNumbersFromNode($ratingNodes->item(0));
			}
			if (count($numbers) < 1) {
				$containerText = self::nearestContainerText($a);
				$numbers = self::extractLeadingRatingNumbers($containerText, $aliases);
			}
			if (count($numbers) < 1) {
				$numbers = self::extractRatingNumbersNearName($pageText, $aliases);
			}
			$row = array(
				'name' => $name,
				'aliases' => array_values(array_unique($aliases)),
				'url' => $url,
				'id' => self::extractPlayerId($url),
				'rating' => isset($numbers[0]) ? (int) $numbers[0] : 0,
				'potential' => isset($numbers[1]) ? (int) $numbers[1] : 0,
				'rating_source' => count($numbers) >= 1 ? 'club' : '',
			);
			$out[] = $row;
		}
		if (count($out)) {
			return $out;
		}
		$nodes = $xpath->query("//a[contains(@href,'/players/')]");
		foreach ($nodes as $a) {
			if (!$a instanceof DOMElement) {
				continue;
			}
			$href = (string) $a->getAttribute('href');
			$url = self::absoluteUrl($href, $clubUrl);
			$nameFromLink = trim(preg_replace('/\s+/u', ' ', $a->textContent));
			$nameFromUrl = self::extractPlayerNameFromUrl($url);
			$name = strlen($nameFromLink) >= 3 ? $nameFromLink : $nameFromUrl;
			if ($name === '' || strlen($name) < 3) {
				continue;
			}
			$aliases = array();
			if (strlen($nameFromLink) >= 3) { $aliases[] = $nameFromLink; }
			if (strlen($nameFromUrl) >= 3) { $aliases[] = $nameFromUrl; }
			$containerText = self::nearestContainerText($a);
			$numbers = self::extractLeadingRatingNumbers($containerText, $aliases);
			if (count($numbers) < 1) {
				$numbers = self::extractRatingNumbersNearName($pageText, $aliases);
			}
			$row = array(
				'name' => $name,
				'aliases' => array_values(array_unique($aliases)),
				'url' => $url,
				'id' => self::extractPlayerId($url),
				'rating' => isset($numbers[0]) ? (int) $numbers[0] : 0,
				'potential' => isset($numbers[1]) ? (int) $numbers[1] : 0,
				'rating_source' => count($numbers) >= 1 ? 'club' : '',
			);
			$out[] = $row;
		}
		return $out;
	}

	private static function buildProfilePlayerRow($profileUrl, $sourceDump = '') {
		$profileUrl = trim((string) $profileUrl);
		$html = trim((string) $sourceDump);
		if ($html === '' && $profileUrl !== '') {
			$html = self::fetchUrl($profileUrl);
		}
		if ($html === '') {
			throw new Exception('FMInside-Spielerprofil konnte nicht gelesen werden. Bitte Profil-Quelltext einfuegen.');
		}

		$url = $profileUrl;
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$ok = $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
		libxml_clear_errors();
		if ($ok) {
			$xpath = new DOMXPath($dom);
			if ($url === '') {
				$canon = $xpath->query("//link[translate(@rel,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='canonical']");
				if ($canon && $canon->length > 0 && $canon->item(0) instanceof DOMElement) {
					$url = trim((string) $canon->item(0)->getAttribute('href'));
				}
			}
		}

		$text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
		$text = trim(preg_replace('/\s+/u', ' ', $text));
		$name = '';
		if (preg_match('/\bName:\s*([^:]{3,80}?)(?:\s+Full name:|\s+Date of birth:|\s+Age:|\s+Positions:)/iu', $text, $m)) {
			$name = trim((string) $m[1]);
		}
		if ($name === '' && $ok) {
			$titles = $dom->getElementsByTagName('title');
			if ($titles && $titles->length > 0) {
				$title = trim(preg_replace('/\s+/u', ' ', $titles->item(0)->textContent));
				$title = preg_replace('/\s+FM\d+.*$/iu', '', $title);
				$title = preg_replace('/\s+-\s+.*$/u', '', $title);
				if (strlen($title) >= 3) $name = trim($title);
			}
		}
		if ($name === '') {
			$name = self::extractPlayerNameFromUrl($url);
		}
		if ($name === '') {
			throw new Exception('FMInside-Spielername konnte nicht erkannt werden.');
		}

		$attrs = self::parseProfileAttributes($html);
		$rp = self::parseProfileRatingPotential($html, $name);
		return array(
			'name' => $name,
			'aliases' => array($name, self::extractPlayerNameFromUrl($url)),
			'url' => $url,
			'id' => self::extractPlayerId($url),
			'rating' => (int) ($rp['rating'] ?? 0),
			'potential' => (int) ($rp['potential'] ?? 0),
			'attributes' => $attrs,
			'rating_source' => 'profile',
		);
	}

	private static function extractCardNumbersFromNode(DOMElement $node) {
		$nums = array();
		$xpath = new DOMXPath($node->ownerDocument);
		$spans = $xpath->query(".//span[contains(concat(' ', normalize-space(@class), ' '), ' card ')]", $node);
		foreach ($spans as $span) {
			if (!$span instanceof DOMElement) {
				continue;
			}
			$text = trim(preg_replace('/\s+/u', ' ', $span->textContent));
			if (preg_match('/\b([1-9][0-9]?|1[0-9]{2}|200)\b/', $text, $m)) {
				$nums[] = (int) $m[1];
				continue;
			}
			$title = (string) $span->getAttribute('data-title');
			if (preg_match('/Potential\s+between\s+([1-9][0-9]?|1[0-9]{2}|200)\s+and\s+([1-9][0-9]?|1[0-9]{2}|200)/i', $title, $m)) {
				$nums[] = (int) $m[2];
			}
		}
		if (count($nums) < 1) {
			$text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
			preg_match_all('/\b([1-9][0-9]?|1[0-9]{2}|200)\b/', $text, $m);
			foreach ($m[1] as $n) {
				$nums[] = (int) $n;
				if (count($nums) >= 2) {
					break;
				}
			}
		}
		return array_slice($nums, 0, 2);
	}

	private static function nearestContainerText(DOMNode $node) {
		$cur = $node;
		for ($i = 0; $i < 5 && $cur; $i++) {
			$txt = trim(preg_replace('/\s+/u', ' ', $cur->textContent));
			if (strlen($txt) > 20 && strlen($txt) < 500) {
				return $txt;
			}
			$cur = $cur->parentNode;
		}
		return trim(preg_replace('/\s+/u', ' ', $node->textContent));
	}

	private static function extractLeadingRatingNumbers($text, $names) {
		$prefix = (string) $text;
		$names = is_array($names) ? $names : array($names);
		$bestPos = false;
		foreach ($names as $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			$pos = stripos($prefix, $name);
			if ($pos !== false && ($bestPos === false || $pos < $bestPos)) {
				$bestPos = $pos;
			}
		}
		if ($bestPos !== false) {
			$prefix = substr($prefix, 0, $bestPos);
		}
		preg_match_all('/\b([1-9][0-9]?|1[0-9]{2}|200)\b/', $prefix, $m);
		$nums = array();
		foreach ($m[1] as $n) {
			$v = (int) $n;
			if ($v >= 1 && $v <= 200) {
				$nums[] = $v;
			}
			if (count($nums) >= 2) {
				break;
			}
		}
		if (count($nums) < 2) {
			$nums = array();
			preg_match_all('/\b([1-9][0-9]?|1[0-9]{2}|200)\b/', (string) $text, $all);
			foreach ($all[1] as $n) {
				$v = (int) $n;
				if ($v >= 35 && $v <= 200) {
					$nums[] = $v;
				}
				if (count($nums) >= 2) {
					break;
				}
			}
		}
		return $nums;
	}

	private static function extractRatingNumbersNearName($text, $names) {
		$text = trim(preg_replace('/\s+/u', ' ', (string) $text));
		if ($text === '') {
			return array();
		}
		$names = is_array($names) ? $names : array($names);
		$best = array();
		$bestScore = -1;
		foreach ($names as $name) {
			$name = trim((string) $name);
			if ($name === '') {
				continue;
			}
			$offset = 0;
			while (($pos = stripos($text, $name, $offset)) !== false) {
				$prefix = substr($text, max(0, $pos - 180), min(180, $pos));
				preg_match_all('/\b([3-9][0-9]|1[0-9]{2}|200)\b/', $prefix, $m, PREG_OFFSET_CAPTURE);
				$nums = array();
				if (!empty($m[1])) {
					$captures = array_slice($m[1], -2);
					foreach ($captures as $cap) {
						$nums[] = (int) $cap[0];
					}
				}
				if (count($nums) >= 1) {
					$distance = 999;
					$last = end($m[1]);
					if (is_array($last) && isset($last[1])) {
						$distance = strlen($prefix) - ((int) $last[1] + strlen((string) $last[0]));
					}
					$score = count($nums) * 100 - $distance;
					if ($score > $bestScore) {
						$bestScore = $score;
						$best = $nums;
					}
				}
				$offset = $pos + max(1, strlen($name));
			}
		}
		return $best;
	}

	private static function absoluteUrl($href, $baseUrl) {
		$href = trim((string) $href);
		if (stripos($href, 'http') === 0) {
			return $href;
		}
		return rtrim(self::BASE_URL, '/') . '/' . ltrim($href, '/');
	}

	private static function extractPlayerId($url) {
		if (preg_match('#/players/[^/]+/([0-9]+)-#', (string) $url, $m)) {
			return (string) $m[1];
		}
		return '';
	}

	private static function extractPlayerNameFromUrl($url) {
		if (!preg_match('#/players/[^/]+/[0-9]+-([^/?#]+)#', (string) $url, $m)) {
			return '';
		}
		$slug = (string) $m[1];
		$slug = str_replace('-', ' ', $slug);
		return trim(ucwords($slug));
	}

	public static function matchPlayer(array $index, $displayName) {
		$key = self::normalizeName($displayName);
		if ($key !== '' && isset($index[$key])) {
			return $index[$key];
		}
		// FMInside sometimes uses a complete first name while the WS roster uses
		// a shortened or compound name (e.g. "Francesco Pio Esposito" / "Pio
		// Esposito"). Accept only one unambiguous token match before falling back
		// to edit distance, so a same-surname player cannot be selected randomly.
		$nameMatches = array();
		$nameMatchIds = array();
		$keyParts = $key === '' ? array() : explode(' ', $key);
		foreach ($index as $candidateKey => $row) {
			$candidateParts = $candidateKey === '' ? array() : explode(' ', $candidateKey);
			$isContained = count($keyParts) >= 2
				&& (strpos(' ' . $candidateKey . ' ', ' ' . $key . ' ') !== false
					|| strpos(' ' . $key . ' ', ' ' . $candidateKey . ' ') !== false);
			$sameFirstAndLast = count($keyParts) >= 2 && count($candidateParts) >= 2
				&& $keyParts[0] === $candidateParts[0]
				&& $keyParts[count($keyParts) - 1] === $candidateParts[count($candidateParts) - 1];
			if (!$isContained && !$sameFirstAndLast) {
				continue;
			}
			$identity = trim((string) ($row['id'] ?? ''));
			if ($identity === '') {
				$identity = trim((string) ($row['url'] ?? $candidateKey));
			}
			if (!isset($nameMatchIds[$identity])) {
				$nameMatchIds[$identity] = true;
				$nameMatches[] = $row;
			}
		}
		if (count($nameMatches) === 1) {
			return $nameMatches[0];
		}
		// Ratings and attributes must never be assigned using a fuzzy spelling.
		// "Pedro" and "Pedri", for example, are different players despite an
		// edit distance of one. Exact normalized names and the unambiguous,
		// multi-token containment above are the only accepted matches.
		return null;
	}

	public static function hydrateProfileAttributes(array $row) {
		$url = isset($row['url']) ? trim((string) $row['url']) : '';
		if ($url === '') {
			return $row;
		}
		$hasClubRating = (int) ($row['rating'] ?? 0) > 0;
		$hasClubPotential = (int) ($row['potential'] ?? 0) > 0;
		if (isset(self::$profileCache[$url])) {
			$cached = self::$profileCache[$url];
			$row['attributes'] = isset($cached['attributes']) && is_array($cached['attributes']) ? $cached['attributes'] : array();
			if (!$hasClubRating && (int) ($cached['rating'] ?? 0) > 0) {
				$row['rating'] = (int) $cached['rating'];
				$row['rating_source'] = 'profile';
			}
			if (!$hasClubPotential && (int) ($cached['potential'] ?? 0) > 0) {
				$row['potential'] = (int) $cached['potential'];
			}
			return $row;
		}
		$html = self::fetchUrl($url);
		if ($html === '') {
			self::$profileCache[$url] = array('attributes' => array(), 'rating' => 0, 'potential' => 0);
			$row['attributes'] = array();
			return $row;
		}
		$row['attributes'] = self::parseProfileAttributes($html);
		$rp = self::parseProfileRatingPotential($html, isset($row['name']) ? (string) $row['name'] : '');
		if (!$hasClubRating && (int) ($rp['rating'] ?? 0) > 0) {
			$row['rating'] = (int) $rp['rating'];
			$row['rating_source'] = 'profile';
		}
		if (!$hasClubPotential && (int) ($rp['potential'] ?? 0) > 0) {
			$row['potential'] = (int) $rp['potential'];
		}
		self::$profileCache[$url] = array(
			'attributes' => $row['attributes'],
			'rating' => (int) ($row['rating'] ?? 0),
			'potential' => (int) ($row['potential'] ?? 0),
		);
		return $row;
	}

	public static function parseProfileRatingPotential($html, $name = '') {
		$source = html_entity_decode((string) $html, ENT_QUOTES, 'UTF-8');
		$text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8');
		$text = trim(preg_replace('/\s+/u', ' ', $text));
		$name = trim((string) $name);
		$out = array('rating' => 0, 'potential' => 0);
		// Some FMInside page versions keep the headline values only in their
		// hydrated JSON/data attributes. Read those before reducing the page to
		// visible text, which deliberately drops HTML attributes.
		$ratingKeys = '(?:current[_-]?ability|currentAbility|ability[_-]?rating|rating|\\bca\\b)';
		$potentialKeys = '(?:potential[_-]?ability|potentialAbility|potential|\\bpa\\b)';
		$value = '([1-9][0-9]?|1[0-9]{2}|200)';
		if (preg_match('/' . $ratingKeys . '\\s*["\\\']?\\s*[:=]\\s*["\\\']?' . $value . '.{0,180}?' . $potentialKeys . '\\s*["\\\']?\\s*[:=]\\s*["\\\']?' . $value . '/isu', $source, $rawPair)
				|| preg_match('/' . $potentialKeys . '\\s*["\\\']?\\s*[:=]\\s*["\\\']?' . $value . '.{0,180}?' . $ratingKeys . '\\s*["\\\']?\\s*[:=]\\s*["\\\']?' . $value . '/isu', $source, $rawPairReverse)) {
			if (isset($rawPairReverse)) {
				$out['rating'] = (int) $rawPairReverse[2];
				$out['potential'] = (int) $rawPairReverse[1];
			} else {
				$out['rating'] = (int) $rawPair[1];
				$out['potential'] = (int) $rawPair[2];
			}
			return $out;
		}
		// Current FMInside player profiles expose both core values explicitly on
		// a 1-100 scale ("Current ability 68 / 100", "Potential 76 / 100").
		// Read these labels before any older page-layout fallbacks.
		if (preg_match('/\bCurrent\s+ability\b.{0,40}?\b([1-9][0-9]?|100)\s*\/\s*100\b/iu', $text, $ratingMatch)
				&& preg_match('/\bPotential\b.{0,40}?\b([1-9][0-9]?|100)\s*\/\s*100\b/iu', $text, $potentialMatch)) {
			$out['rating'] = (int) $ratingMatch[1];
			$out['potential'] = (int) $potentialMatch[1];
			return $out;
		}
		if ($name !== '') {
			$quoted = preg_quote($name, '/');
			if (preg_match('/' . $quoted . '.{0,300}?\b([1-9][0-9]?|1[0-9]{2}|200)\s+([1-9][0-9]?|1[0-9]{2}|200)\s*€/iu', $text, $m)) {
				$out['rating'] = (int) $m[1];
				$out['potential'] = (int) $m[2];
				return $out;
			}
		}
		// "DF11" in the standard image credit contains digits, so do not require
		// a digit-free gap between "Image by" and the two headline ratings.
		if (preg_match('/Image by.{0,180}?\b([1-9][0-9]?|1[0-9]{2}|200)\s+([1-9][0-9]?|1[0-9]{2}|200)\s*(?:€|&euro;)/isu', $text, $m)) {
			$out['rating'] = (int) $m[1];
			$out['potential'] = (int) $m[2];
			return $out;
		}
		if (preg_match('/Player info.{0,500}?\b([1-9][0-9]?|1[0-9]{2}|200)\s+([1-9][0-9]?|1[0-9]{2}|200)\s*€/iu', $text, $m)) {
			$out['rating'] = (int) $m[1];
			$out['potential'] = (int) $m[2];
		}
		return $out;
	}

	public static function parseProfileAttributes($html) {
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$ok = $dom->loadHTML('<?xml encoding="UTF-8">' . (string) $html);
		libxml_clear_errors();
		if ($ok) {
			$xpath = new DOMXPath($dom);
			$out = array();
			$buttons = $xpath->query("//*[@data-player-stat-name]");
			if ($buttons && $buttons->length > 0) {
				foreach ($buttons as $button) {
					if (!$button instanceof DOMElement) {
						continue;
					}
					$label = trim((string) $button->getAttribute('data-player-stat-name'));
					if ($label === '') {
						$label = trim((string) $button->textContent);
					}
					if ($label === '') {
						continue;
					}
					$row = $button;
					while ($row && !($row instanceof DOMElement && strtolower($row->tagName) === 'tr')) {
						$row = $row->parentNode;
					}
					if (!$row instanceof DOMElement) {
						continue;
					}
					$valueNodes = $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' stat ')]", $row);
					$value = 0;
					if ($valueNodes && $valueNodes->length > 0) {
						$valueText = trim(preg_replace('/\s+/u', ' ', $valueNodes->item(0)->textContent));
						if (preg_match('/\b([1-9][0-9]?|100)\b/', $valueText, $m)) {
							$value = (int) $m[1];
						}
					}
					if ($value < 1) {
						$rowText = trim(preg_replace('/\s+/u', ' ', $row->textContent));
						if (preg_match('/\b' . preg_quote($label, '/') . '\b\s*([1-9][0-9]?|100)\b/i', $rowText, $m)) {
							$value = (int) $m[1];
						}
					}
					if ($value > 0) {
						$out[strtolower($label)] = max(1, min(100, $value));
					}
				}
				if (count($out) >= 10) {
					return $out;
				}
			}
		}
		$text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8');
		$text = preg_replace('/\s+/u', ' ', $text);
		$labels = self::knownFmAttributeLabels();
		$out = array();
		foreach ($labels as $label) {
			$pattern = '/\b' . preg_quote($label, '/') . '\b(?:\s*\([^)]+\))?\s*([1-9][0-9]?|100)\b/i';
			if (preg_match($pattern, $text, $m)) {
				$out[strtolower($label)] = (int) $m[1];
			}
		}
		return $out;
	}

	public static function buildColumnsForPlayer(array $fmPlayer, array $tmPlayer, $positionMain, $teamType, array $currentPa) {
		$rating = self::toCfmRating((int) ($fmPlayer['rating'] ?? 0));
		$potential = self::toCfmRating((int) ($fmPlayer['potential'] ?? 0));
		$age = isset($tmPlayer['age']) ? (int) $tmPlayer['age'] : 22;
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);

		if ($rating <= 0) {
			$rating = isset($currentPa['w_staerke']) ? (int) $currentPa['w_staerke'] : 50;
		}
		if ($potential <= 0) {
			$potential = self::fallbackPotential($rating, $age, $teamType);
		}
		$talent = self::talentFromPotential($potential, $rating, $age);

		$attrValues = isset($fmPlayer['attributes']) && is_array($fmPlayer['attributes']) ? $fmPlayer['attributes'] : array();
		if (count($attrValues)) {
			$gaCols = self::buildGlobalAttributeColumns($attrValues, $positionMain);
			$paCols = self::buildPositionSlotColumns($attrValues, $positionMain, $rating, $currentPa);
		} else {
			$paCols = self::buildEstimatedPositionSlotColumns($positionMain, $rating, (string) ($tmPlayer['full_name'] ?? $fmPlayer['name'] ?? ''));
			$gaCols = self::buildEstimatedGlobalAttributeColumns($positionMain, $paCols, $rating);
		}
		$legacy = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow(array_merge($paCols, array('position_main' => $positionMain)));
		$legacy['w_staerke'] = $rating;

		$cols = array(
			'w_staerke' => (string) max(1, min(100, $rating)),
			'w_technik' => (string) max(1, min(100, (int) $legacy['w_technik'])),
			'w_kondition' => (string) max(1, min(100, (int) $legacy['w_kondition'])),
			'potenzial' => (string) max(1, min(100, $potential)),
			'talent' => (string) max(1, min(100, $talent)),
			'talent_factor' => sprintf('%.4f', max(0.60, min(1.80, $talent / 70.0))),
			'development_rate' => (string) max(60, min(180, (int) round(70 + ($talent * 0.8) + max(0, 22 - $age) * 2))),
			'pro_readiness' => (string) self::proReadiness($rating, $age, $teamType),
			'fminside_player_id' => (string) ($fmPlayer['id'] ?? ''),
			'fminside_player_url' => (string) ($fmPlayer['url'] ?? ''),
			'fminside_rating' => (string) max(1, min(100, $rating)),
			'fminside_potential' => (string) max(1, min(100, $potential)),
		);
		if (count($attrValues)) {
			$cols['fminside_attributes_json'] = json_encode($attrValues);
		}
		return array_merge($cols, $paCols, $gaCols);
	}

	private static function keepExistingAttributeColumnsWhenEstimated(array $cols) {
		foreach (array('w_technik', 'w_kondition', 'standard_corner', 'standard_freekick', 'standard_penalty') as $column) {
			unset($cols[$column]);
		}
		for ($i = 1; $i <= 8; $i++) {
			unset($cols['pa_' . $i]);
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				unset($cols[PlayerGlobalAttributeService::getDbColumnForKey($gaKey)]);
			}
		}
		return $cols;
	}

	private static function toCfmRating($value) {
		$value = (int) $value;
		if ($value <= 0) {
			return 0;
		}
		// Current FMInside profiles use a 1-100 scale. Keep those values intact;
		// accept legacy 1-200 imports as well when such a value is encountered.
		if ($value <= 100) {
			return max(1, $value);
		}
		return max(1, min(100, (int) round(min(200, $value) / 2)));
	}

	private static function fallbackPotential($rating, $age, $teamType) {
		$age = max(15, min(40, (int) $age));
		$bonus = ($age <= 18) ? 18 : (($age <= 21) ? 12 : (($age <= 24) ? 7 : (($age <= 28) ? 3 : 0)));
		if (strtolower((string) $teamType) === 'u19') {
			$bonus += 6;
		}
		return max(1, min(100, (int) $rating + $bonus));
	}

	private static function talentFromPotential($potential, $rating, $age) {
		$gap = max(0, (int) $potential - (int) $rating);
		$ageBonus = max(0, 24 - max(15, (int) $age));
		return max(1, min(100, (int) round($potential * 0.78 + $gap * 0.70 + $ageBonus * 0.8)));
	}

	private static function proReadiness($rating, $age, $teamType) {
		$base = (int) $rating + max(0, ((int) $age - 16) * 2);
		if (strtolower((string) $teamType) === 'u19') {
			$base -= 8;
		}
		return max(1, min(100, $base));
	}

	private static function buildGlobalAttributeColumns(array $attributes, $positionMain) {
		$cols = array();
		foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
			if (PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($gaKey, $positionMain)) {
				continue;
			}
			$value = self::localAttributeValue($gaKey, $attributes);
			if ($value !== null) {
				$cols[PlayerGlobalAttributeService::getDbColumnForKey($gaKey)] = (string) $value;
			}
		}
		return $cols;
	}

	private static function buildPositionSlotColumns(array $attributes, $positionMain, $rating, array $currentPa) {
		$defs = PlayerAttributeDefinitionService::getSlotDefinitions($positionMain);
		$out = array();
		foreach (self::standardColumnMapping() as $label => $column) {
			if (isset($attributes[$label])) {
				$out[$column] = (string) self::attr20To100($attributes[$label]);
			}
		}
		for ($i = 0; $i < 8; $i++) {
			$key = (string) $defs[$i]['key'];
			$value = null;
			if (count($attributes)) {
				$value = self::localAttributeValue($key, $attributes);
			}
			if ($value === null) {
				$slot = 'pa_' . ($i + 1);
				$value = isset($currentPa[$slot]) ? (int) $currentPa[$slot] : (int) $rating;
			}
			$out['pa_' . ($i + 1)] = (string) max(1, min(100, (int) $value));
		}
		return $out;
	}

	private static function buildEstimatedPositionSlotColumns($positionMain, $rating, $seedText = '') {
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$defs = PlayerAttributeDefinitionService::getSlotDefinitions($positionMain);
		$rating = max(1, min(99, (int) $rating));
		$out = array();
		for ($i = 0; $i < 8; $i++) {
			$key = (string) ($defs[$i]['key'] ?? ('slot' . $i));
			$cat = (string) ($defs[$i]['cat'] ?? '');
			$offset = self::estimatedSlotOffset($positionMain, $key, $cat);
			$spread = self::stableSignedSpread((string) $seedText . '|' . $positionMain . '|' . $key, 5);
			$value = $rating + $offset + $spread;
			$out['pa_' . ($i + 1)] = (string) max(1, min(99, (int) round($value)));
		}
		return $out;
	}

	private static function estimatedSlotOffset($positionMain, $key, $cat) {
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$key = (string) $key;
		$cat = (string) $cat;
		$primary = array(
			'T' => array('reflexe','stellungsspiel','eins_gegen_eins','fangtechnik','strafraumbeherrschung'),
			'IV' => array('zweikampf','stellungsspiel','kopfballspiel','tackling','konzentration'),
			'LV' => array('antritt','ausdauer','tackling','flanken','schnelligkeit'),
			'RV' => array('antritt','ausdauer','tackling','flanken','schnelligkeit'),
			'DM' => array('balleroberung','stellungsspiel','passspiel_sicher','antizipation','zweikampf','spielintelligenz'),
			'ZM' => array('passspiel_lang','uebersicht','technik','laufstaerke','entscheidungsfreude','schusskraft'),
			'OM' => array('kreativitaet','steilpaesse','dribbling','technik','uebersicht','spielintelligenz'),
			'LM' => array('flanken','schnelligkeit','dribbling','ausdauer','technik'),
			'RM' => array('flanken','schnelligkeit','dribbling','ausdauer','technik'),
			'LS' => array('tempo','dribbling','flanken_hineinziehen','abschluss','technik','ballkontrolle'),
			'RS' => array('tempo','dribbling','flanken_schuss_distanz','abschluss','technik','ballkontrolle'),
			'MS' => array('abschluss','kopfballspiel','positionierung','antritt','kaltschnaeuzigkeit'),
		);
		$secondaryPenalty = ($cat === PlayerAttributeDefinitionService::CAT_DEF && in_array($positionMain, array('LS','RS','MS','OM'), true)) ? -7 : 0;
		$secondaryPenalty += ($cat === PlayerAttributeDefinitionService::CAT_OFF && in_array($positionMain, array('IV','T'), true)) ? -8 : 0;
		if (isset($primary[$positionMain]) && in_array($key, $primary[$positionMain], true)) {
			return 4 + $secondaryPenalty;
		}
		if ($cat === PlayerAttributeDefinitionService::CAT_PHY || $cat === PlayerAttributeDefinitionService::CAT_STAM || $cat === PlayerAttributeDefinitionService::CAT_MEN) {
			return 0 + $secondaryPenalty;
		}
		return -2 + $secondaryPenalty;
	}

	private static function stableSignedSpread($seed, $range) {
		$range = max(0, (int) $range);
		if ($range === 0) {
			return 0;
		}
		$hash = sprintf('%u', crc32((string) $seed));
		$span = ($range * 2) + 1;
		return ((int) ($hash % $span)) - $range;
	}

	private static function buildEstimatedGlobalAttributeColumns($positionMain, array $paCols, $rating) {
		$positionMain = PlayerAttributeDefinitionService::normalizeMainPosition($positionMain);
		$defs = PlayerAttributeDefinitionService::getSlotDefinitions($positionMain);
		$byKey = array();
		for ($i = 0; $i < 8; $i++) {
			$key = (string) ($defs[$i]['key'] ?? '');
			if ($key !== '') {
				$byKey[$key] = (int) ($paCols['pa_' . ($i + 1)] ?? $rating);
			}
		}
		$cols = array();
		foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
			if (PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($gaKey, $positionMain)) {
				continue;
			}
			$value = isset($byKey[$gaKey])
				? (int) $byKey[$gaKey]
				: max(1, min(99, (int) $rating + self::stableSignedSpread($positionMain . '|ga|' . $gaKey, 7)));
			$cols[PlayerGlobalAttributeService::getDbColumnForKey($gaKey)] = (string) max(1, min(99, $value));
		}
		return $cols;
	}

	private static function attr20To100($value) {
		$value = (int) $value;
		// FMinside website profiles already expose normalized 0-99 values.
		// FM Editor exports with 0-20 attributes are scaled in FMEditorImportService.
		return max(1, min(100, $value));
	}

	private static function fmLabelForLocalKey($key) {
		$map = array(
			'reflexe' => 'reflexes',
			'stellungsspiel' => 'positioning',
			'eins_gegen_eins' => 'one on ones',
			'fangtechnik' => 'handling',
			'abschlaege' => 'kicking',
			'sprungkraft' => 'jumping reach',
			'kommunikation' => 'communication',
			'strafraumbeherrschung' => 'command of area',
			'zweikampf' => 'tackling',
			'kopfballspiel' => 'heading',
			'tackling' => 'tackling',
			'antizipation' => 'anticipation',
			'robustheit' => 'strength',
			'passspiel_kurz' => 'passing',
			'passspiel_lang' => 'passing',
			'passspiel' => 'passing',
			'passspiel_sicher' => 'passing',
			'konzentration' => 'concentration',
			'antritt' => 'acceleration',
			'ausdauer' => 'stamina',
			'flanken' => 'crossing',
			'schnelligkeit' => 'pace',
			'balleroberung' => 'tackling',
			'uebersicht' => 'vision',
			'spielintelligenz' => 'decisions',
			'technik' => 'technique',
			'laufstaerke' => 'work rate',
			'entscheidungsfreude' => 'decisions',
			'defensivverhalten' => 'marking',
			'schusskraft' => 'long shots',
			'kreativitaet' => 'flair',
			'steilpaesse' => 'passing',
			'dribbling' => 'dribbling',
			'abschluss_distanz' => 'long shots',
			'freistoesse' => 'free kick taking',
			'rueckwaertsarbeit' => 'work rate',
			'tempo' => 'pace',
			'flanken_hineinziehen' => 'crossing',
			'flanken_schuss_distanz' => 'crossing',
			'abschluss' => 'finishing',
			'spielwitz' => 'flair',
			'ballkontrolle' => 'first touch',
			'positionierung' => 'off the ball',
			'kaltschnaeuzigkeit' => 'composure',
			'ballannahme' => 'first touch',
			'beweglichkeit' => 'agility',
		);
		return isset($map[$key]) ? $map[$key] : null;
	}

	private static function localAttributeValue($localKey, array $attributes) {
		$localKey = (string) $localKey;
		$formulas = self::localAttributeFormulas();
		if (isset($formulas[$localKey])) {
			return self::weightedAttributeValue($attributes, $formulas[$localKey]);
		}
		$label = self::fmLabelForLocalKey($localKey);
		if ($label !== null) {
			return self::fmAttr($attributes, $label, null);
		}
		return null;
	}

	private static function weightedAttributeValue(array $attributes, array $terms) {
		$sum = 0.0;
		$weight = 0.0;
		foreach ($terms as $term) {
			$label = isset($term[0]) ? (string) $term[0] : '';
			$w = isset($term[1]) ? (float) $term[1] : 0.0;
			if ($label === '' || $w <= 0) {
				continue;
			}
			$value = self::fmAttr($attributes, $label, null);
			if ($value === null) {
				continue;
			}
			$sum += $value * $w;
			$weight += $w;
		}
		if ($weight <= 0.0) {
			return null;
		}
		return max(1, min(100, (int) round($sum / $weight)));
	}

	private static function fmAttr(array $attributes, $label, $default = null) {
		$key = strtolower((string) $label);
		if (array_key_exists($key, $attributes)) {
			return self::attr20To100($attributes[$key]);
		}
		return $default;
	}

	private static function localAttributeFormulas() {
		return array(
			'antritt' => array(array('acceleration', 0.75), array('pace', 0.15), array('agility', 0.10)),
			'schnelligkeit' => array(array('pace', 0.75), array('acceleration', 0.15), array('natural fitness', 0.10)),
			'beschleunigung' => array(array('acceleration', 0.85), array('agility', 0.15)),
			'reaktionsgeschwindigkeit' => array(array('reflexes', 0.45), array('anticipation', 0.25), array('agility', 0.20), array('acceleration', 0.10)),
			'tempowechsel' => array(array('pace', 0.45), array('acceleration', 0.35), array('agility', 0.20)),

			'dribbling' => array(array('dribbling', 0.70), array('technique', 0.20), array('flair', 0.10)),
			'technik' => array(array('technique', 0.65), array('first touch', 0.20), array('dribbling', 0.15)),
			'ballkontrolle' => array(array('first touch', 0.55), array('technique', 0.30), array('dribbling', 0.15)),
			'ballannahme' => array(array('first touch', 0.75), array('technique', 0.15), array('composure', 0.10)),
			'beweglichkeit' => array(array('agility', 0.80), array('balance', 0.20)),
			'eins_gegen_eins_offensiv' => array(array('dribbling', 0.45), array('flair', 0.25), array('technique', 0.20), array('agility', 0.10)),

			'abschluss' => array(array('finishing', 0.75), array('composure', 0.15), array('off the ball', 0.10)),
			'schusskraft' => array(array('long shots', 0.55), array('strength', 0.25), array('finishing', 0.20)),
			'kopfballspiel' => array(array('heading', 0.65), array('jumping reach', 0.25), array('strength', 0.10)),
			'positionierung' => array(array('off the ball', 0.60), array('anticipation', 0.25), array('decisions', 0.15)),
			'kaltschnaeuzigkeit' => array(array('composure', 0.55), array('finishing', 0.30), array('decisions', 0.15)),
			'abschluss_distanz' => array(array('long shots', 0.70), array('technique', 0.15), array('finishing', 0.15)),
			'abschluss_unter_druck' => array(array('composure', 0.45), array('finishing', 0.35), array('decisions', 0.20)),
			'chancenverwertung' => array(array('finishing', 0.55), array('off the ball', 0.20), array('composure', 0.20), array('decisions', 0.05)),
			'offensivlaufwege' => array(array('off the ball', 0.70), array('anticipation', 0.20), array('work rate', 0.10)),
			'elfmeter' => array(array('penalty taking', 0.85), array('composure', 0.15)),

			'zweikampf' => array(array('tackling', 0.55), array('aggression', 0.20), array('strength', 0.15), array('bravery', 0.10)),
			'tackling' => array(array('tackling', 0.75), array('decisions', 0.15), array('aggression', 0.10)),
			'stellungsspiel' => array(array('positioning', 0.50), array('anticipation', 0.25), array('concentration', 0.15), array('decisions', 0.10)),
			'antizipation' => array(array('anticipation', 0.80), array('decisions', 0.20)),
			'defensivverhalten' => array(array('marking', 0.45), array('positioning', 0.25), array('tackling', 0.20), array('decisions', 0.10)),
			'konzentration' => array(array('concentration', 0.75), array('decisions', 0.15), array('composure', 0.10)),
			'balleroberung' => array(array('tackling', 0.45), array('anticipation', 0.20), array('work rate', 0.20), array('aggression', 0.15)),
			'abfangverhalten' => array(array('anticipation', 0.45), array('positioning', 0.30), array('concentration', 0.15), array('pace', 0.10)),
			'defensives_stellungsspiel' => array(array('positioning', 0.60), array('marking', 0.20), array('concentration', 0.20)),
			'pressingresistenz' => array(array('composure', 0.35), array('technique', 0.25), array('first touch', 0.20), array('balance', 0.20)),
			'defensivlaufwege' => array(array('positioning', 0.35), array('work rate', 0.25), array('anticipation', 0.25), array('stamina', 0.15)),
			'strafraumbeherrschung' => array(array('command of area', 0.50), array('aerial reach', 0.25), array('communication', 0.15), array('handling', 0.10)),
			'elfmeter_halten' => array(array('one on ones', 0.40), array('reflexes', 0.30), array('anticipation', 0.20), array('composure', 0.10)),

			'passspiel_kurz' => array(array('passing', 0.75), array('technique', 0.15), array('decisions', 0.10)),
			'passspiel_lang' => array(array('passing', 0.60), array('technique', 0.15), array('vision', 0.15), array('decisions', 0.10)),
			'passspiel' => array(array('passing', 0.70), array('technique', 0.15), array('vision', 0.15)),
			'passspiel_sicher' => array(array('passing', 0.55), array('decisions', 0.25), array('composure', 0.20)),
			'passgenauigkeit' => array(array('passing', 0.70), array('technique', 0.15), array('decisions', 0.15)),
			'uebersicht' => array(array('vision', 0.65), array('decisions', 0.20), array('anticipation', 0.15)),
			'steilpaesse' => array(array('passing', 0.45), array('vision', 0.35), array('flair', 0.20)),
			'kreativitaet' => array(array('flair', 0.40), array('vision', 0.35), array('technique', 0.25)),
			'spielintelligenz' => array(array('decisions', 0.45), array('vision', 0.30), array('anticipation', 0.25)),
			'entscheidungsverhalten' => array(array('decisions', 0.75), array('composure', 0.15), array('teamwork', 0.10)),
			'ballverteilung' => array(array('passing', 0.45), array('vision', 0.30), array('decisions', 0.15), array('technique', 0.10)),
			'flankenpraezision' => array(array('crossing', 0.75), array('technique', 0.15), array('passing', 0.10)),
			'kommunikation' => array(array('communication', 0.55), array('leadership', 0.25), array('teamwork', 0.20)),
			'abschlaege' => array(array('kicking', 0.55), array('throwing', 0.20), array('passing', 0.15), array('technique', 0.10)),

			'ausdauer' => array(array('stamina', 0.75), array('natural fitness', 0.15), array('work rate', 0.10)),
			'robustheit' => array(array('strength', 0.70), array('balance', 0.15), array('bravery', 0.15)),
			'sprungkraft' => array(array('jumping reach', 0.80), array('strength', 0.20)),
			'koerperbalance' => array(array('balance', 0.70), array('strength', 0.20), array('agility', 0.10)),
			'belastbarkeit' => array(array('natural fitness', 0.55), array('stamina', 0.25), array('work rate', 0.20)),

			'eins_gegen_eins' => array(array('one on ones', 0.70), array('reflexes', 0.15), array('composure', 0.15)),
			'fangtechnik' => array(array('handling', 0.70), array('concentration', 0.15), array('composure', 0.15)),
			'reflexe' => array(array('reflexes', 0.80), array('agility', 0.20)),
			'laufstaerke' => array(array('work rate', 0.50), array('stamina', 0.35), array('natural fitness', 0.15)),
			'entscheidungsfreude' => array(array('decisions', 0.65), array('flair', 0.20), array('vision', 0.15)),
			'freistoesse' => array(array('free kick taking', 0.80), array('technique', 0.20)),
			'rueckwaertsarbeit' => array(array('work rate', 0.45), array('teamwork', 0.25), array('stamina', 0.20), array('tackling', 0.10)),
			'tempo' => array(array('pace', 0.55), array('acceleration', 0.35), array('agility', 0.10)),
			'flanken_hineinziehen' => array(array('crossing', 0.35), array('dribbling', 0.30), array('technique', 0.20), array('flair', 0.15)),
			'flanken_schuss_distanz' => array(array('crossing', 0.35), array('long shots', 0.30), array('technique', 0.20), array('flair', 0.15)),
			'spielwitz' => array(array('flair', 0.50), array('vision', 0.25), array('technique', 0.25)),
		);
	}

    public static function publicAttributeLabels(): array {
        return self::knownFmAttributeLabels();
    }

    public static function publicMapping(string $position): array {
        $direct=[
            'antritt'=>'acceleration','beschleunigung'=>'acceleration','schnelligkeit'=>'pace','tempo'=>'pace',
            'dribbling'=>'dribbling','technik'=>'technique','ballannahme'=>'first touch','beweglichkeit'=>'agility',
            'abschluss'=>'finishing','kopfballspiel'=>'heading','positionierung'=>'off the ball','kaltschnaeuzigkeit'=>'composure',
            'abschluss_distanz'=>'long shots','elfmeter'=>'penalty taking','tackling'=>'tackling','antizipation'=>'anticipation',
            'stellungsspiel'=>'positioning','defensives_stellungsspiel'=>'positioning','konzentration'=>'concentration',
            'passspiel'=>'passing','passgenauigkeit'=>'passing','uebersicht'=>'vision','flanken'=>'crossing',
            'flankenpraezision'=>'crossing','entscheidungsverhalten'=>'decisions','entscheidungsfreude'=>'decisions',
            'ausdauer'=>'stamina','robustheit'=>'strength','sprungkraft'=>'jumping reach','koerperbalance'=>'balance',
            'reflexe'=>'reflexes','eins_gegen_eins'=>'one on ones','fangtechnik'=>'handling','abschlaege'=>'kicking',
            'kommunikation'=>'communication','strafraumbeherrschung'=>'command of area','freistoesse'=>'free kick taking'
        ];
        if ($position==='T') $direct['reaktionsgeschwindigkeit']='reflexes';
        $formulas=self::localAttributeFormulas();
        $columns=[];
        foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) $columns['ga_'.$key]=$key;
        foreach (PlayerAttributeDefinitionService::getSlotDefinitions($position) as $index=>$slot) {
            $columns['pa_'.($index+1)]=$slot['key'];
        }
        $map=[];
        foreach ($columns as $column=>$key) {
            $map[$column]=isset($direct[$key])?['type'=>'FMInside','terms'=>[[$direct[$key],1]]]:
                (isset($formulas[$key])?['type'=>'RMD-Formel','terms'=>$formulas[$key]]:['type'=>'Manuell prüfen','terms'=>[]]);
        }
        foreach (self::standardColumnMapping() as $label=>$column) {
            $map[$column]=['type'=>'FMInside','terms'=>[[$label,1]]];
        }
        foreach (['w_kondition','w_frische','w_zufriedenheit','form_rating','last_performance_score'] as $column) {
            $map[$column]=['type'=>'RMD-Dynamik','terms'=>[]];
        }
        return $map;
    }

    public static function mapPublicAttributes(array $attributes,string $position): array {
        $mapped=[];
        foreach (self::publicMapping($position) as $column=>$entry) {
            if (!$entry['terms']) continue;
            $sum=0; $weight=0;
            foreach ($entry['terms'] as [$label,$fraction]) {
                if (!isset($attributes[$label])) continue 2;
                $sum+=$attributes[$label]*$fraction;
                $weight+=$fraction;
            }
            $mapped[]=['column'=>$column,'value'=>(int)round($sum/$weight),'type'=>$entry['type']];
        }
        return $mapped;
    }

	private static function knownFmAttributeLabels() {
		$labels = array(
			'aerial reach', 'command of area', 'communication', 'eccentricity', 'first touch',
			'handling', 'kicking', 'one on ones', 'passing', 'punching', 'punching tendency',
			'reflexes', 'rushing out', 'rushing out tendency', 'throwing',
			'crossing', 'dribbling', 'finishing', 'heading', 'long shots', 'marking',
			'tackling', 'technique',
			'aggression', 'anticipation', 'bravery', 'composure', 'concentration',
			'decisions', 'determination', 'flair', 'leadership', 'off the ball',
			'positioning', 'teamwork', 'vision', 'work rate',
			'acceleration', 'agility', 'balance', 'jumping reach', 'natural fitness',
			'pace', 'stamina', 'strength',
			'corners', 'free kick taking', 'long throws', 'penalty taking'
		);
		return array_values(array_unique(array_merge($labels, array_keys(self::attributeMapping()))));
	}

	private static function attributeMapping() {
		return array(
			'acceleration' => array('antritt', 'beschleunigung'),
			'pace' => array('schnelligkeit', 'tempowechsel'),
			'agility' => array('beweglichkeit'),
			'balance' => array('koerperbalance'),
			'jumping reach' => array('sprungkraft'),
			'natural fitness' => array('belastbarkeit'),
			'stamina' => array('ausdauer'),
			'strength' => array('robustheit'),
			'dribbling' => array('dribbling', 'eins_gegen_eins_offensiv'),
			'technique' => array('technik'),
			'first touch' => array('ballannahme', 'ballkontrolle'),
			'finishing' => array('abschluss', 'chancenverwertung'),
			'long shots' => array('abschluss_distanz', 'schusskraft'),
			'heading' => array('kopfballspiel'),
			'off the ball' => array('offensivlaufwege', 'positionierung'),
			'composure' => array('kaltschnaeuzigkeit', 'abschluss_unter_druck'),
			'tackling' => array('zweikampf', 'tackling', 'balleroberung'),
			'marking' => array('defensivverhalten', 'stellungsspiel'),
			'positioning' => array('defensives_stellungsspiel', 'stellungsspiel'),
			'anticipation' => array('antizipation', 'abfangverhalten'),
			'concentration' => array('konzentration'),
			'passing' => array('passspiel_kurz', 'passspiel_lang', 'passgenauigkeit', 'ballverteilung'),
			'vision' => array('uebersicht', 'spielintelligenz'),
			'decisions' => array('entscheidungsverhalten', 'spielintelligenz'),
			'flair' => array('kreativitaet'),
			'crossing' => array('flankenpraezision'),
			'free kick taking' => array('freistoesse'),
			'penalty taking' => array('elfmeter'),
			'work rate' => array('belastbarkeit'),
			'teamwork' => array('kommunikation'),
			'communication' => array('kommunikation'),
			'kicking' => array('abschlaege'),
			'command of area' => array('strafraumbeherrschung'),
			'handling' => array('strafraumbeherrschung'),
			'one on ones' => array('strafraumbeherrschung'),
			'reflexes' => array('reaktionsgeschwindigkeit'),
		);
	}

	private static function standardColumnMapping() {
		return array(
			'corners' => 'standard_corner',
			'free kick taking' => 'standard_freekick',
			'penalty taking' => 'standard_penalty',
		);
	}
}
