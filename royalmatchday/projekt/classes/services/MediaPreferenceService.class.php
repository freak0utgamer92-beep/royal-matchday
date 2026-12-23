<?php
/**
 * Zentrale, nutzerbezogene Relevanzfilter für Medienzentrum und Social Feed.
 * Ohne gespeicherten Datensatz gilt bewusst "alles": Updates blenden keine
 * bestehenden Inhalte aus.
 */
class MediaPreferenceService {
	const TABLE = 'user_media_preference';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
		self::installSchema($db);
	}

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
				`user_id` int(10) NOT NULL,
				`scope_mode` varchar(12) NOT NULL DEFAULT 'all',
				`include_own_club` tinyint(1) NOT NULL DEFAULT 1,
				`include_own_league` tinyint(1) NOT NULL DEFAULT 1,
				`include_rivals` tinyint(1) NOT NULL DEFAULT 1,
				`include_watchlist` tinyint(1) NOT NULL DEFAULT 1,
				`include_global` tinyint(1) NOT NULL DEFAULT 1,
				`countries_csv` text NULL,
				`league_ids_csv` text NULL,
				`categories_csv` text NULL,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
	}

	public static function defaults() {
		return array(
			'scope_mode' => 'all',
			'include_own_club' => 1,
			'include_own_league' => 1,
			'include_rivals' => 1,
			'include_watchlist' => 1,
			'include_global' => 1,
			'countries' => array(),
			'league_ids' => array(),
			'categories' => array(),
		);
	}

	public static function getPreferences(DbConnection $db, $userId) {
		$prefs = self::defaults();
		$userId = (int) $userId;
		if ($userId < 1) return $prefs;
		self::ensureSchema($db);
		if (!self::tableExists($db)) return $prefs;
		$r = $db->querySelect('*', self::TABLE, 'user_id = %d', $userId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) return $prefs;
		$prefs['scope_mode'] = ((string) ($row['scope_mode'] ?? 'all') === 'custom') ? 'custom' : 'all';
		foreach (array('include_own_club','include_own_league','include_rivals','include_watchlist','include_global') as $key) {
			$prefs[$key] = !empty($row[$key]) ? 1 : 0;
		}
		$prefs['countries'] = self::csvStrings($row['countries_csv'] ?? '');
		$prefs['league_ids'] = self::csvInts($row['league_ids_csv'] ?? '');
		$prefs['categories'] = self::csvStrings($row['categories_csv'] ?? '');
		return $prefs;
	}

	public static function savePreferences(DbConnection $db, $userId, array $values) {
		$userId = (int) $userId;
		if ($userId < 1) return;
		self::ensureSchema($db);
		if (!self::tableExists($db)) {
			throw new RuntimeException('Die Datenbankmigration für den Medienfilter ist noch nicht ausgeführt.');
		}
		$data = array(
			'scope_mode' => (($values['scope_mode'] ?? 'all') === 'custom') ? 'custom' : 'all',
			'include_own_club' => !empty($values['include_own_club']) ? '1' : '0',
			'include_own_league' => !empty($values['include_own_league']) ? '1' : '0',
			'include_rivals' => !empty($values['include_rivals']) ? '1' : '0',
			'include_watchlist' => !empty($values['include_watchlist']) ? '1' : '0',
			'include_global' => !empty($values['include_global']) ? '1' : '0',
			'countries_csv' => implode(',', self::csvStrings($values['countries_csv'] ?? '')),
			'league_ids_csv' => implode(',', self::csvInts($values['league_ids_csv'] ?? '')),
			'categories_csv' => implode(',', self::allowedCategories($values['categories_csv'] ?? '')),
			'updated_at' => (string) getNowAsTimestamp(),
		);
		$r = $db->querySelect('user_id', self::TABLE, 'user_id = %d', $userId, 1);
		$exists = $r->fetch_array();
		$r->free();
		if ($exists) {
			$db->queryUpdate($data, self::TABLE, 'user_id = %d', $userId);
		} else {
			$data['user_id'] = (string) $userId;
			$db->queryInsert($data, self::TABLE);
		}
	}

	public static function getFilterOptions(DbConnection $db, array $prefs) {
		$countries = array();
		$leagues = array();
		$r = @$db->connection->query("SELECT id,name,land FROM liga WHERE COALESCE(land,'')<>'' ORDER BY land ASC,name ASC");
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$land = trim((string) $row['land']);
				$countries[$land] = $land;
				$row['selected'] = in_array((int) $row['id'], $prefs['league_ids'], true);
				$leagues[] = $row;
			}
			$r->free();
		}
		$outCountries = array();
		foreach ($countries as $country) {
			$outCountries[] = array('name' => $country, 'selected' => in_array($country, $prefs['countries'], true));
		}
		$categoryLabels = array(
			'transfer' => 'Transfers', 'matches' => 'Spiele', 'youth' => 'Jugend',
			'tactics' => 'Taktik', 'finance' => 'Finanzen', 'trainer' => 'Trainer',
			'interview' => 'Interviews', 'general' => 'Allgemeines',
		);
		$categories = array();
		foreach ($categoryLabels as $id => $label) {
			$categories[] = array('id' => $id, 'label' => $label, 'selected' => in_array($id, $prefs['categories'], true));
		}
		return array('countries' => $outCountries, 'leagues' => $leagues, 'categories' => $categories);
	}

	public static function filterItems(DbConnection $db, array $items, array $prefs, $userId, $clubId) {
		if (($prefs['scope_mode'] ?? 'all') !== 'custom') return $items;
		$context = self::viewerContext($db, (int) $userId, (int) $clubId);
		$out = array();
		foreach ($items as $item) {
			if (self::matches($db, $item, $prefs, $context)) $out[] = $item;
		}
		return $out;
	}

	private static function matches(DbConnection $db, array $item, array $prefs, array $viewer) {
		$category = self::itemCategory($item);
		if (count($prefs['categories']) && !in_array($category, $prefs['categories'], true)) return false;

		$clubIds = self::itemClubIds($item);
		$eventData = array();
		if (!empty($item['event_data_json'])) {
			$decoded = json_decode((string) $item['event_data_json'], true);
			if (is_array($decoded)) $eventData = $decoded;
		}
		$itemLeagueId = (int) ($item['liga_id'] ?? ($eventData['league_id'] ?? 0));
		if ($itemLeagueId > 0) {
			if (!empty($prefs['include_own_league']) && $itemLeagueId === $viewer['league_id']) return true;
			if (in_array($itemLeagueId, $prefs['league_ids'], true)) return true;
			$leagueCountry = self::leagueCountry($db, $itemLeagueId);
			if ($leagueCountry !== '' && in_array($leagueCountry, $prefs['countries'], true)) return true;
		}
		$playerId = (int) ($item['player_id'] ?? 0);
		if ($playerId < 1) $playerId = (int) ($eventData['player_id'] ?? 0);
		$hasSpecificContext = count($clubIds) > 0 || $playerId > 0 || $itemLeagueId > 0;
		foreach ($clubIds as $clubId) {
			if (!empty($prefs['include_own_club']) && $clubId === $viewer['club_id']) return true;
			if (!empty($prefs['include_rivals']) && in_array($clubId, $viewer['rival_ids'], true)) return true;
			$clubCtx = self::clubContext($db, $clubId);
			if (!empty($prefs['include_own_league']) && $clubCtx['league_id'] === $viewer['league_id'] && $viewer['league_id'] > 0) return true;
			if (in_array($clubCtx['league_id'], $prefs['league_ids'], true)) return true;
			if ($clubCtx['country'] !== '' && in_array($clubCtx['country'], $prefs['countries'], true)) return true;
		}
		if (!empty($prefs['include_watchlist']) && $playerId > 0 && in_array($playerId, $viewer['watchlist_ids'], true)) return true;

		$hasActiveSelectors = !empty($prefs['include_own_club']) || !empty($prefs['include_own_league'])
			|| !empty($prefs['include_rivals']) || !empty($prefs['include_watchlist'])
			|| count($prefs['countries']) || count($prefs['league_ids']);
		if (!$hasSpecificContext || !$hasActiveSelectors) return !empty($prefs['include_global']);
		return false;
	}

	private static function viewerContext(DbConnection $db, $userId, $clubId) {
		$club = self::clubContext($db, $clubId);
		$rivals = array();
		if ($clubId > 0 && class_exists('ClubRelationsService')) {
			ClubRelationsService::ensureSchema($db);
			$r = @$db->connection->query("SELECT club_a_id,club_b_id FROM club_relation WHERE relation_type='derby' AND status='accepted' AND (club_a_id=" . $clubId . " OR club_b_id=" . $clubId . ")");
			if ($r) {
				while ($row = $r->fetch_assoc()) $rivals[] = ((int) $row['club_a_id'] === $clubId) ? (int) $row['club_b_id'] : (int) $row['club_a_id'];
				$r->free();
			}
		}
		$watchlist = array();
		if ($clubId > 0 && class_exists('ScoutingWatchlistDataService')) {
			$watchlist = ScoutingWatchlistDataService::getPlayerIds($db, $clubId);
		}
		return array('user_id' => $userId, 'club_id' => $clubId, 'league_id' => $club['league_id'], 'country' => $club['country'], 'rival_ids' => $rivals, 'watchlist_ids' => $watchlist);
	}

	private static function clubContext(DbConnection $db, $clubId) {
		static $cache = array();
		$clubId = (int) $clubId;
		if ($clubId < 1) return array('league_id' => 0, 'country' => '');
		if (isset($cache[$clubId])) return $cache[$clubId];
		$r = @$db->connection->query("SELECT V.liga_id,COALESCE(L.land,'') country FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=" . $clubId . " LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $cache[$clubId] = array('league_id' => (int) ($row['liga_id'] ?? 0), 'country' => trim((string) ($row['country'] ?? '')));
	}

	private static function leagueCountry(DbConnection $db, $leagueId) {
		static $cache = array();
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return '';
		if (isset($cache[$leagueId])) return $cache[$leagueId];
		$r = @$db->connection->query("SELECT COALESCE(land,'') country FROM liga WHERE id=" . $leagueId . " LIMIT 1");
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $cache[$leagueId] = trim((string) ($row['country'] ?? ''));
	}

	private static function itemClubIds(array $item) {
		$ids = array();
		foreach (array('verein_id','target_verein_id','club_id','home_verein','gast_verein') as $key) {
			$id = (int) ($item[$key] ?? 0);
			if ($id > 0) $ids[$id] = $id;
		}
		if (!empty($item['event_data_json'])) {
			$data = json_decode((string) $item['event_data_json'], true);
			if (is_array($data)) {
				foreach (array('club_id','current_club_id','home_verein','gast_verein','home_club_id','guest_club_id','source_verein_id','target_verein_id') as $key) {
					$id = (int) ($data[$key] ?? 0);
					if ($id > 0) $ids[$id] = $id;
				}
				foreach ((array) ($data['interested_club_ids'] ?? array()) as $id) {
					$id = (int) $id;
					if ($id > 0) $ids[$id] = $id;
				}
			}
		}
		return array_values($ids);
	}

	private static function itemCategory(array $item) {
		$category = strtolower(trim((string) ($item['category'] ?? '')));
		if ($category !== '') {
			if (strpos($category, 'transfer') !== false) return 'transfer';
			if (strpos($category, 'spieltag') !== false || strpos($category, 'saison') !== false || !empty($item['cup_pokalname'])) return 'matches';
			if (in_array($category, array('transfer','matches','youth','tactics','finance','trainer','interview','general'), true)) return $category;
			return 'general';
		}
		if (!empty($item['rumor_type'])) return 'transfer';
		$feed = strtolower(trim((string) ($item['feed_category'] ?? '')));
		if ($feed === 'club_news') return 'general';
		return 'general';
	}

	private static function csvStrings($value) {
		$parts = is_array($value) ? $value : explode(',', (string) $value);
		$out = array();
		foreach ($parts as $part) {
			$part = trim(strip_tags((string) $part));
			if ($part !== '' && strlen($part) <= 80) $out[$part] = $part;
		}
		return array_values($out);
	}

	private static function csvInts($value) {
		$out = array();
		foreach (self::csvStrings($value) as $part) {
			$id = (int) $part;
			if ($id > 0) $out[$id] = $id;
		}
		return array_values($out);
	}

	private static function allowedCategories($value) {
		$allowed = array('transfer','matches','youth','tactics','finance','trainer','interview','general');
		return array_values(array_intersect(self::csvStrings($value), $allowed));
	}

	private static function tableExists(DbConnection $db) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$exists = $r && $r->num_rows > 0;
		if ($r) $r->free();
		return $exists;
	}
}
?>
