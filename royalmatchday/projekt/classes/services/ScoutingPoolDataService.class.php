<?php

require_once(__DIR__ . '/TransfermarktImportService.class.php');
require_once(__DIR__ . '/ScoutingVisibilityService.class.php');
require_once(__DIR__ . '/ReserveTeamsDataService.class.php');

class ScoutingPoolDataService {
	const SOURCE_TABLE = 'scouting_pool_sources';
	const PLAYER_TABLE = 'scouting_pool_players';
	const DISCOVERY_TABLE = 'scouting_pool_discoveries';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::SOURCE_TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`name` varchar(128) NOT NULL,
			`country` varchar(64) DEFAULT NULL,
			`source_type` varchar(32) NOT NULL DEFAULT 'transfermarkt',
			`category` varchar(64) DEFAULT NULL,
			`transfermarkt_url` varchar(255) DEFAULT NULL,
			`import_mode` varchar(32) NOT NULL DEFAULT 'manual',
			`player_count` int(11) NOT NULL DEFAULT 0,
			`status` varchar(32) NOT NULL DEFAULT 'active',
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::PLAYER_TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`source_id` int(11) NOT NULL DEFAULT 0,
			`name` varchar(128) NOT NULL,
			`age` int(11) NOT NULL DEFAULT 18,
			`position` varchar(32) DEFAULT NULL,
			`nationality` varchar(64) DEFAULT NULL,
			`external_club_name` varchar(128) DEFAULT NULL,
			`transfermarkt_url` varchar(255) DEFAULT NULL,
			`tm_player_id` int(11) NOT NULL DEFAULT 0,
			`position_main` varchar(32) DEFAULT NULL,
			`position_second` varchar(32) DEFAULT NULL,
			`position_third` varchar(32) DEFAULT NULL,
			`birthdate` varchar(32) DEFAULT NULL,
			`height_cm` int(11) NOT NULL DEFAULT 0,
			`strong_foot` varchar(32) DEFAULT NULL,
			`image_url` varchar(255) DEFAULT NULL,
			`market_value` int(11) NOT NULL DEFAULT 0,
			`strength` int(11) NOT NULL DEFAULT 50,
			`potential` int(11) NOT NULL DEFAULT 75,
			`attributes_json` text NULL,
			`pool_type` varchar(32) NOT NULL DEFAULT 'external',
			`scouting_status` int(11) NOT NULL DEFAULT 0,
			`status` varchar(32) NOT NULL DEFAULT 'pool_player',
			`description` text NULL,
			`created_player_id` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `source_id` (`source_id`),
			KEY `status` (`status`),
			KEY `potential` (`potential`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'tm_player_id', "`tm_player_id` int(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'position_main', "`position_main` varchar(32) DEFAULT NULL");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'position_second', "`position_second` varchar(32) DEFAULT NULL");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'position_third', "`position_third` varchar(32) DEFAULT NULL");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'birthdate', "`birthdate` varchar(32) DEFAULT NULL");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'height_cm', "`height_cm` int(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'strong_foot', "`strong_foot` varchar(32) DEFAULT NULL");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'image_url', "`image_url` varchar(255) DEFAULT NULL");
		self::addColumnIfMissing($db, self::PLAYER_TABLE, 'attributes_json', "`attributes_json` text NULL");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::DISCOVERY_TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`club_id` int(11) NOT NULL DEFAULT 0,
			`pool_player_id` int(11) NOT NULL DEFAULT 0,
			`search_order_id` int(11) NOT NULL DEFAULT 0,
			`scout_id` int(11) NOT NULL DEFAULT 0,
			`scouting_status` int(11) NOT NULL DEFAULT 0,
			`status` varchar(32) NOT NULL DEFAULT 'discovered',
			`discovered_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `club_player` (`club_id`, `pool_player_id`),
			KEY `club_id` (`club_id`),
			KEY `search_order_id` (`search_order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	public static function saveSource(DbConnection $db, array $data, $id = 0) {
		self::ensureSchema($db);
		$cols = array(
			'name' => trim((string) ($data['name'] ?? '')),
			'country' => trim((string) ($data['country'] ?? '')),
			'source_type' => trim((string) ($data['source_type'] ?? 'transfermarkt')),
			'category' => trim((string) ($data['category'] ?? '')),
			'transfermarkt_url' => trim((string) ($data['transfermarkt_url'] ?? '')),
			'import_mode' => trim((string) ($data['import_mode'] ?? 'manual')),
			'status' => trim((string) ($data['status'] ?? ScoutingStatus::ACTIVE)),
			'updated_at' => getNowAsTimestamp()
		);
		if ($cols['name'] === '') {
			return 0;
		}
		if ((int) $id > 0) {
			$db->queryUpdate($cols, self::SOURCE_TABLE, 'id = %d', (int) $id);
			self::refreshSourceCount($db, (int) $id);
			return (int) $id;
		}
		$cols['created_at'] = getNowAsTimestamp();
		$db->queryInsert($cols, self::SOURCE_TABLE);
		return (int) $db->getLastInsertedId();
	}

	public static function savePlayer(DbConnection $db, array $data, $id = 0) {
		self::ensureSchema($db);
		$sourceId = (int) ($data['source_id'] ?? 0);
		$cols = array(
			'source_id' => $sourceId,
			'name' => trim((string) ($data['name'] ?? '')),
			'age' => self::clampInt($data['age'] ?? 18, 15, 45),
			'position' => trim((string) ($data['position'] ?? '')),
			'position_main' => trim((string) ($data['position_main'] ?? ($data['position'] ?? ''))),
			'position_second' => trim((string) ($data['position_second'] ?? '')),
			'position_third' => trim((string) ($data['position_third'] ?? '')),
			'nationality' => trim((string) ($data['nationality'] ?? '')),
			'external_club_name' => trim((string) ($data['external_club_name'] ?? '')),
			'transfermarkt_url' => trim((string) ($data['transfermarkt_url'] ?? '')),
			'tm_player_id' => (int) ($data['tm_player_id'] ?? 0),
			'birthdate' => trim((string) ($data['birthdate'] ?? '')),
			'height_cm' => self::clampInt($data['height_cm'] ?? 0, 0, 250),
			'strong_foot' => trim((string) ($data['strong_foot'] ?? '')),
			'image_url' => trim((string) ($data['image_url'] ?? '')),
			'market_value' => self::moneyToInt($data['market_value'] ?? 0),
			'strength' => self::clampInt($data['strength'] ?? 50, 1, 99),
			'potential' => self::clampInt($data['potential'] ?? 75, 1, 99),
			'attributes_json' => trim((string) ($data['attributes_json'] ?? '')),
			'pool_type' => trim((string) ($data['pool_type'] ?? 'external')),
			'scouting_status' => self::clampInt($data['scouting_status'] ?? 0, 0, 100),
			'status' => trim((string) ($data['status'] ?? ScoutingStatus::POOL_PLAYER)),
			'description' => trim((string) ($data['description'] ?? '')),
			'updated_at' => getNowAsTimestamp()
		);
		if ($cols['name'] === '') {
			return 0;
		}
		if ((int) $id > 0) {
			$db->queryUpdate($cols, self::PLAYER_TABLE, 'id = %d', (int) $id);
			self::refreshSourceCount($db, $sourceId);
			return (int) $id;
		}
		$cols['created_at'] = getNowAsTimestamp();
		$db->queryInsert($cols, self::PLAYER_TABLE);
		self::refreshSourceCount($db, $sourceId);
		return (int) $db->getLastInsertedId();
	}

	public static function importTransfermarktSource(DbConnection $db, $sourceId, $limit = 80, $updateExisting = true) {
		self::ensureSchema($db);
		$source = self::getSource($db, (int) $sourceId);
		$result = array('found' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0);
		if (!$source || empty($source['transfermarkt_url'])) {
			return $result;
		}
		$sourceUrl = (string) $source['transfermarkt_url'];
		$sourceHtml = '';
		$effectiveUrl = $sourceUrl;
		try {
			$fetch = TransfermarktImportService::fetchUrl($sourceUrl, 18);
			$sourceHtml = (string) ($fetch['html'] ?? '');
			$effectiveUrl = (string) ($fetch['effective_url'] ?? $sourceUrl);
		} catch (Throwable $e) {
			$result['errors']++;
		}

		if (strlen($sourceHtml) && self::isTransfermarktBlockedHtml($sourceHtml)) {
			$result['errors']++;
			self::refreshSourceCount($db, (int) $sourceId);
			return $result;
		}

		if (strlen($sourceHtml) && (self::isTransfermarktCompetitionUrl($sourceUrl) || self::isTransfermarktCompetitionUrl($effectiveUrl))) {
			$leagueLimit = max(300, min(1200, (int) $limit));
			$leagueRows = self::extractTransfermarktCompetitionSquadRows($sourceHtml, $effectiveUrl, $leagueLimit);
			if (count($leagueRows)) {
				$result['found'] = count($leagueRows);
				foreach ($leagueRows as $leagueRow) {
					$row = self::buildPoolPlayerFromTransfermarktSquadRow($leagueRow['row'], $source, $leagueRow['source_url']);
					self::saveImportedPoolRow($db, $row, (bool) $updateExisting, $result);
				}
				self::refreshSourceCount($db, (int) $sourceId);
				return $result;
			}
		}

		if (strlen($sourceHtml)) {
			$squadRows = TransfermarktImportService::parseSquadFromStartseite($sourceHtml);
			if (count($squadRows)) {
				$result['found'] = min(count($squadRows), (int) $limit);
				foreach (array_slice($squadRows, 0, (int) $limit) as $squadRow) {
					$row = self::buildPoolPlayerFromTransfermarktSquadRow($squadRow, $source, $effectiveUrl);
					self::saveImportedPoolRow($db, $row, (bool) $updateExisting, $result);
				}
				self::refreshSourceCount($db, (int) $sourceId);
				return $result;
			}
		}

		$links = self::extractTransfermarktProfileLinksFromHtml($sourceHtml, $effectiveUrl, (int) $limit);
		if (!count($links)) {
			$links = self::extractTransfermarktProfileLinks($sourceUrl, (int) $limit);
		}
		$result['found'] = count($links);
		if (!count($links) && strlen($sourceHtml)) {
			$result['errors']++;
		}
		foreach ($links as $profileUrl) {
			try {
				$fetch = TransfermarktImportService::fetchUrl($profileUrl, 18);
				$html = (string) ($fetch['html'] ?? '');
			} catch (Throwable $e) {
				$html = '';
			}
			if (!strlen((string) $html)) {
				$result['errors']++;
				continue;
			}
			$row = self::buildPoolPlayerFromTransfermarktProfile($html, $profileUrl, $source);
			self::saveImportedPoolRow($db, $row, (bool) $updateExisting, $result);
		}
		self::refreshSourceCount($db, (int) $sourceId);
		return $result;
	}

	public static function deleteSource(DbConnection $db, $id) {
		self::ensureSchema($db);
		$db->queryUpdate(array('status' => ScoutingStatus::ARCHIVED, 'updated_at' => getNowAsTimestamp()), self::SOURCE_TABLE, 'id = %d', (int) $id);
	}

	public static function deletePlayer(DbConnection $db, $id) {
		self::ensureSchema($db);
		$row = self::getPlayer($db, $id);
		$db->queryUpdate(array('status' => ScoutingStatus::ARCHIVED, 'updated_at' => getNowAsTimestamp()), self::PLAYER_TABLE, 'id = %d', (int) $id);
		if ($row) {
			self::refreshSourceCount($db, (int) $row['source_id']);
		}
	}

	public static function getSource(DbConnection $db, $id) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', self::SOURCE_TABLE, 'id = %d', (int) $id, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : null;
	}

	public static function getPlayer(DbConnection $db, $id) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', self::PLAYER_TABLE, 'id = %d', (int) $id, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : null;
	}

	public static function getSources(DbConnection $db, $limit = 100) {
		self::ensureSchema($db);
		$out = array();
		$res = $db->querySelect('*', self::SOURCE_TABLE, "status != 'archived' ORDER BY name ASC", null, (int) $limit);
		while ($row = $res->fetch_array()) {
			$out[] = self::decorateSource($row);
		}
		$res->free();
		return $out;
	}

	public static function getPlayers(DbConnection $db, $limit = 100) {
		self::ensureSchema($db);
		$out = array();
		$res = $db->querySelect('P.*, S.name AS source_name, S.transfermarkt_url AS source_url', self::PLAYER_TABLE . ' AS P LEFT JOIN ' . self::SOURCE_TABLE . " AS S ON S.id = P.source_id", "P.status != 'archived' ORDER BY P.potential DESC, P.age ASC, P.name ASC", null, (int) $limit);
		while ($row = $res->fetch_array()) {
			$out[] = self::decoratePlayer($row);
		}
		$res->free();
		return $out;
	}

	public static function getDiscoveredPlayers(DbConnection $db, $clubId, $limit = 100, $archived = false) {
		self::ensureSchema($db);
		$out = array();
		$where = "D.club_id = " . (int) $clubId . " AND P.status != 'archived' AND D.status " . ($archived ? "= 'archived'" : "!= 'archived'");
		$from = self::DISCOVERY_TABLE . ' AS D '
			. 'INNER JOIN ' . self::PLAYER_TABLE . ' AS P ON P.id = D.pool_player_id '
			. 'LEFT JOIN ' . self::SOURCE_TABLE . ' AS S ON S.id = P.source_id';
		$fields = 'P.*, S.name AS source_name, S.transfermarkt_url AS source_url, D.scouting_status AS club_scouting_status, D.status AS discovery_status, D.discovered_at, D.search_order_id, D.scout_id';
		$res = $db->querySelect($fields, $from, $where . ' ORDER BY D.updated_at DESC, P.potential DESC, P.age ASC', null, (int) $limit);
		while ($row = $res->fetch_array()) {
			$out[] = self::decoratePlayer($row);
		}
		$res->free();
		return $out;
	}

	public static function getDiscoveredSummary(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$players = self::getDiscoveredPlayers($db, $clubId, 1000);
		$sources = self::getSources($db, 1000);
		$total = self::countPoolPlayers($db);
		$activeScouts = 0;
		$resScouts = @$db->querySelect('COUNT(*) AS c', 'scouting_club_scouts', "club_id = %d AND status = 'mission'", (int) $clubId, 1);
		if ($resScouts && $row = $resScouts->fetch_array()) {
			$activeScouts = (int) $row['c'];
			$resScouts->free();
		}
		$complete = 0;
		foreach ($players as $player) {
			if ((int) $player['scouting_status'] >= 75) $complete++;
		}
		$player = array(
			'players' => count($players),
			'pool_total' => $total,
			'sources' => count($sources),
			'complete' => $complete,
			'new_week' => max(0, count($players)),
			'active_scouts' => $activeScouts
		);
	}

	public static function runDiscoveryTicks(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		self::addColumnIfMissing($db, 'scouting_search_order', 'last_discovery_tick', "`last_discovery_tick` int(11) NOT NULL DEFAULT 0");
		$tick = self::currentDiscoveryTick();
		if ($tick < 1) return 0;

		$found = 0;
		$res = @$db->querySelect('*', 'scouting_search_order', "club_id = %d AND status = 'active' AND (last_discovery_tick IS NULL OR last_discovery_tick < %d)", array((int) $clubId, (int) $tick), 50);
		if (!$res) return 0;
		while ($order = $res->fetch_array()) {
			$sourcesText = trim((string) ($order['sources'] ?? ''));
			if ($sourcesText !== ''
				&& !self::sourceEnabled($sourcesText, 'pool')
				&& !self::sourceEnabled($sourcesText, 'scoutingpool')
				&& !self::sourceEnabled($sourcesText, 'external')) {
				$db->queryUpdate(array('last_discovery_tick' => (int) $tick), 'scouting_search_order', 'id = %d', (int) $order['id']);
				continue;
			}
			$limit = self::discoveryLimitForPriority((string) ($order['priority'] ?? 'medium'));
			$matches = self::findPoolMatchesForOrder($db, $order, $limit);
			foreach ($matches as $player) {
				if (self::upsertDiscovery($db, $clubId, $order, $player)) {
					$found++;
				}
			}
			$db->queryUpdate(array('last_discovery_tick' => (int) $tick), 'scouting_search_order', 'id = %d', (int) $order['id']);
		}
		$res->free();
		return $found;
	}


        /**
         * Run discovery ticks for WebSoccer in-game players (spieler table).
         * Mirrors the 12:00/18:00 tick system used for pool discovery.
         * Results go into scouting_ws_discoveries. Triggered for sources
         * 'pro', 'youth', 'reserve', or 'free'.
         */
        public static function runWebsoccerDiscoveryTicks(DbConnection $db, $clubId) {
                self::ensureWsDiscoverySchema($db);
                self::purgeReserveDiscoveries($db);
                self::addColumnIfMissing($db, 'scouting_search_order', 'last_ws_discovery_tick', "`last_ws_discovery_tick` int(11) NOT NULL DEFAULT 0");
                $tick = self::currentDiscoveryTick();
                if ($tick < 1) return 0;
                $found = 0;
                $res = @$db->querySelect('*', 'scouting_search_order', "club_id = %d AND status = 'active' AND (last_ws_discovery_tick IS NULL OR last_ws_discovery_tick < %d)", array((int) $clubId, (int) $tick), 50);
                if (!$res) return 0;
                while ($order = $res->fetch_array()) {
                        $sources = strtolower((string) ($order['sources'] ?? ''));
                        $wantWs = (strpos($sources, 'pro') !== false || strpos($sources, 'youth') !== false || strpos($sources, 'reserve') !== false || strpos($sources, 'free') !== false);
                        if (!$wantWs) {
                                @$db->queryUpdate(array('last_ws_discovery_tick' => (int) $tick), 'scouting_search_order', 'id = %d', (int) $order['id']);
                                continue;
                        }
                        $limit = self::discoveryLimitForPriority((string) ($order['priority'] ?? 'medium'));
                        $players = self::findWebsoccerMatchesForOrder($db, $order, $limit);
                        foreach ($players as $player) {
                                if (self::upsertWsDiscovery($db, $clubId, $order, $player)) $found++;
                        }
                        @$db->queryUpdate(array('last_ws_discovery_tick' => (int) $tick), 'scouting_search_order', 'id = %d', (int) $order['id']);
                }
                $res->free();
                return $found;
        }

        public static function getWebsoccerDiscoveries(DbConnection $db, $clubId, $limit = 50) {
                self::ensureWsDiscoverySchema($db);
                self::purgeReserveDiscoveries($db);

                $sql = "SELECT D.id, D.ws_player_id AS player_id, D.discovered_at, "
                        . "S.vorname, S.nachname, S.kunstname, S.position, S.age, S.marktwert, S.potenzial AS potential, S.w_staerke AS strength, "
                        . "C.name AS club_name, SC.name AS scout_name "
                        . "FROM scouting_ws_discoveries AS D "
                        . "LEFT JOIN spieler AS S ON S.id = D.ws_player_id "
                        . "LEFT JOIN verein AS C ON C.id = S.verein_id "
                        . "LEFT JOIN liga AS L ON L.id = C.liga_id "
                        . "LEFT JOIN scouting_club_scouts AS CS ON CS.id = D.scout_id "
                        . "LEFT JOIN scouting_scouts AS SC ON SC.id = CS.scout_id "
                        . "WHERE D.club_id = " . (int) $clubId . " "
                        . "AND (COALESCE(C.is_reserve, 0) = 0 OR COALESCE(L.scouting_reserve_access, 0) = 1) "
                        . "AND (S.verein_id IS NULL OR S.verein_id = 0 OR COALESCE(L.visibility_mode,'active') = 'active') "
                        . "ORDER BY D.discovered_at DESC, D.id DESC LIMIT " . (int) $limit;

                $res = @$db->connection->query($sql);
                if (!$res) return array();

                $rows = array();
                while ($row = $res->fetch_array()) {
                        $name = trim((string) ($row['kunstname'] ?? ''));
                        if ($name === '') {
                                $name = trim(trim((string) ($row['vorname'] ?? '')) . ' ' . trim((string) ($row['nachname'] ?? '')));
                        }
                        if ($name === '') $name = 'Unbekannter Spieler';

                        $position = self::normalizePlayerPosition($row['position'] ?? '');
                        $age = (int) ($row['age'] ?? 0);
                        $parts = array();
                        if ($position !== '') $parts[] = $position;
                        if ($age > 0) $parts[] = $age . ' Jahre';
                        if (trim((string) ($row['club_name'] ?? '')) !== '') $parts[] = trim((string) $row['club_name']);

                        $text = count($parts) ? implode(' | ', $parts) : 'Spieler gefunden';
                        if (trim((string) ($row['scout_name'] ?? '')) !== '') {
                                $text .= ' · Scout ' . trim((string) $row['scout_name']);
                        }

                        $rows[] = array(
                                'id' => (int) ($row['id'] ?? 0),
                                'player_id' => (int) ($row['player_id'] ?? 0),
                                'name' => $name,
                                'text' => $text,
                                'date' => date('d.m.Y', (int) ($row['discovered_at'] ?: getNowAsTimestamp())),
                                'potential' => (int) ($row['potential'] ?? 0),
                                'strength' => (int) ($row['strength'] ?? 0),
						'market_value' => MarketValuePresentationService::format((int) ($row['marktwert'] ?? 0), getConfig('game_currency')),
                                'type' => 'websoccer'
                        );
                }
                $res->free();
                return $rows;
        }

        private static function findWebsoccerMatchesForOrder(DbConnection $db, array $order, $limit) {
                $where = array('1=1');
                $ageMin   = (int) ($order['age_min']      ?? 0);
                $ageMax   = (int) ($order['age_max']      ?? 0);
                $potential = (int) ($order['potential_min'] ?? 0);
                $strength  = (int) ($order['min_strength']  ?? 0);
                $market    = (int) ($order['market_value_max'] ?? 0);
                if ($ageMin > 0) $where[] = 'S.age >= ' . $ageMin;
                if ($ageMax > 0) $where[] = 'S.age <= ' . $ageMax;
                if ($potential === 101)      $where[] = 'S.potenzial >= (S.w_staerke + 20)';
                elseif ($potential === 102)  $where[] = 'S.potenzial >= (S.w_staerke + 50)';
                elseif ($potential > 0 && $potential <= 99) $where[] = 'S.potenzial >= ' . $potential;
                if ($strength > 0) $where[] = 'S.w_staerke >= ' . max(1, $strength - 12);
                if ($market > 0)   $where[] = 'S.marktwert <= ' . $market;
                $position = strtoupper(trim((string) ($order['position'] ?? '')));
                if ($position !== '' && $position !== 'ALLE') {
                        $esc = $db->connection->real_escape_string($position);
                        $posMap = array('TW'=>'Torwart','IV'=>'Abwehr','LV'=>'Abwehr','RV'=>'Abwehr','DM'=>'Mittelfeld','ZM'=>'Mittelfeld','OM'=>'Mittelfeld','LA'=>'Mittelfeld','RA'=>'Sturm','ST'=>'Sturm');
                        $wsPos = isset($posMap[$position]) ? $posMap[$position] : $position;
                        $escWs = $db->connection->real_escape_string($wsPos);
                        $where[] = "(S.position = '" . $esc . "' OR S.position = '" . $escWs . "' OR S.position_main = '" . $esc . "')";
                }
                $countries = self::selectedCountriesForOrder($order);
                if (count($countries)) $where[] = "S.nation IN (" . self::quotedList($db, $countries) . ")";
                // Reserve squads stay excluded unless their league explicitly permits them for scouting.
                $where[] = '(COALESCE(C.is_reserve, 0) = 0 OR COALESCE(L.scouting_reserve_access, 0) = 1)';
                $where[] = "(S.verein_id IS NULL OR S.verein_id = 0 OR COALESCE(L.visibility_mode,'active') = 'active')";
                $sql = "SELECT S.id, CONCAT(IFNULL(S.vorname,''),' ',IFNULL(S.nachname,'')) AS name, S.kunstname, S.position, S.age, S.nation, S.marktwert, S.potenzial AS potential, S.w_staerke AS strength, C.name AS club_name FROM spieler AS S LEFT JOIN verein AS C ON C.id = S.verein_id LEFT JOIN liga AS L ON L.id = C.liga_id WHERE " . implode(' AND ', $where) . " ORDER BY S.potenzial DESC, S.age ASC LIMIT " . (int) $limit;
                $out = array();
                $res = @$db->connection->query($sql);
                if ($res) { while ($row = $res->fetch_array()) $out[] = $row; $res->free(); }
                return $out;
        }

        private static function upsertWsDiscovery(DbConnection $db, $clubId, array $order, array $player) {
                $wsId = (int) ($player['id'] ?? 0);
                if ($wsId < 1) return false;
                $existing = $db->querySelect('id', 'scouting_ws_discoveries', 'club_id = %d AND ws_player_id = %d', array((int) $clubId, $wsId), 1);
                $row = $existing->fetch_array(); $existing->free();
                $data = array('search_order_id' => (int) ($order['id'] ?? 0), 'scout_id' => (int) ($order['scout_id'] ?? 0), 'updated_at' => getNowAsTimestamp());
                if ($row) { $db->queryUpdate($data, 'scouting_ws_discoveries', 'id = %d', (int) $row['id']); return false; }
                $data['club_id'] = (int) $clubId;
                $data['ws_player_id'] = $wsId;
                $data['discovered_at'] = getNowAsTimestamp();
                $db->queryInsert($data, 'scouting_ws_discoveries');
                return true;
        }

        private static function ensureWsDiscoverySchema(DbConnection $db) {
                ReserveTeamsDataService::ensureSchema($db);
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `scouting_ws_discoveries` (`id` int(11) NOT NULL AUTO_INCREMENT,`club_id` int(11) NOT NULL DEFAULT 0,`ws_player_id` int(11) NOT NULL DEFAULT 0,`search_order_id` int(11) NOT NULL DEFAULT 0,`scout_id` int(11) NOT NULL DEFAULT 0,`status` varchar(32) NOT NULL DEFAULT 'discovered',`discovered_at` int(11) NOT NULL DEFAULT 0,`updated_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `club_ws_player` (`club_id`,`ws_player_id`),KEY `club_id` (`club_id`),KEY `search_order_id` (`search_order_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		self::addColumnIfMissing($db, 'scouting_ws_discoveries', 'status', "`status` varchar(32) NOT NULL DEFAULT 'discovered'");
        }

        /** Remove legacy scouting hits that point at a reserve/second team. */
        private static function purgeReserveDiscoveries(DbConnection $db) {
                @$db->connection->query(
                        "DELETE D FROM `scouting_ws_discoveries` AS D "
                        . "INNER JOIN `spieler` AS S ON S.id = D.ws_player_id "
                        . "INNER JOIN `verein` AS C ON C.id = S.verein_id "
                        . "LEFT JOIN `liga` AS L ON L.id = C.liga_id "
                        . "WHERE COALESCE(C.is_reserve, 0) = 1 AND COALESCE(L.scouting_reserve_access, 0) = 0"
                );
        }

	public static function getSummary(DbConnection $db) {
		self::ensureSchema($db);
		$players = self::getPlayers($db, 1000);
		$sources = self::getSources($db, 1000);
		$value = 0;
		$potential = 0;
		$complete = 0;
		foreach ($players as $player) {
			$value += (int) $player['market_value_raw'];
			$potential += (int) $player['potential'];
			if ((int) $player['scouting_status'] >= 75) $complete++;
		}
		$count = count($players);
		return array(
			'players' => $count,
			'sources' => count($sources),
			'complete' => $complete,
			'avg_potential' => $count ? (int) round($potential / $count) : 0,
			'total_market_value' => MarketValuePresentationService::format($value, getConfig('game_currency'))
		);
	}

	public static function bulkImportPlayers(DbConnection $db, $sourceId, $payload, $updateExisting = false) {
		self::ensureSchema($db);
		$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);
		foreach (self::parseBulkPlayers($payload) as $data) {
			$data['source_id'] = (int) $sourceId;
			if (trim((string) ($data['name'] ?? '')) === '') {
				$result['skipped']++;
				continue;
			}
			$existsRes = $db->querySelect('id', self::PLAYER_TABLE, "name = '%s' AND source_id = %d", array((string) $data['name'], (int) $sourceId), 1);
			$exists = $existsRes->fetch_array();
			$existsRes->free();
			if ($exists) {
				if ($updateExisting) {
					self::savePlayer($db, $data, (int) $exists['id']);
					$result['updated']++;
				} else {
					$result['skipped']++;
				}
			} else {
				self::savePlayer($db, $data);
				$result['created']++;
			}
		}
		self::refreshSourceCount($db, (int) $sourceId);
		return $result;
	}

	private static function countPoolPlayers(DbConnection $db) {
		$res = @$db->connection->query("SELECT COUNT(*) AS c FROM `" . self::PLAYER_TABLE . "` WHERE `status` != 'archived'");
		if (!$res) return 0;
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function currentDiscoveryTick() {
		$now = getNowAsTimestamp();
		$day = strtotime(date('Y-m-d', $now));
		$slots = array(12, 15, 18, 21);
		$current = 0;
		foreach ($slots as $hour) {
			$tick = $day + ((int) $hour * 3600);
			if ($now >= $tick) $current = $tick;
		}
		if ($current > 0) return $current;
		return strtotime(date('Y-m-d 21:00:00', $now - 86400));
	}

	private static function discoveryLimitForPriority($priority) {
		if ($priority === 'high') return 7;
		if ($priority === 'low') return 2;
		return 4;
	}

	private static function sourceEnabled($csv, $needle) {
		$parts = array_map('trim', explode(',', strtolower((string) $csv)));
		return in_array(strtolower((string) $needle), $parts, true);
	}

	private static function isTransfermarktBlockedHtml($html) {
		$sample = strtolower(substr((string) $html, 0, 250000));
		if ($sample === '') return false;
		foreach (array(
			'access denied',
			'zugriff verweigert',
			'captcha',
			'are you a human',
			'bot detection',
			'cloudflare',
			'datadome',
			'__cf_chl',
			'please enable javascript'
		) as $needle) {
			if (strpos($sample, $needle) !== false) {
				return true;
			}
		}
		return false;
	}

	private static function findPoolMatchesForOrder(DbConnection $db, array $order, $limit) {
		$where = array("P.status != 'archived'");
		$ageMin = (int) ($order['age_min'] ?? 0);
		$ageMax = (int) ($order['age_max'] ?? 0);
		$potential = (int) ($order['potential_min'] ?? 0);
		$strength = (int) ($order['min_strength'] ?? 0);
		$market = (int) ($order['market_value_max'] ?? 0);
		if ($ageMin > 0) $where[] = 'P.age >= ' . $ageMin;
		if ($ageMax > 0) $where[] = 'P.age <= ' . $ageMax;
		if ($potential === 101) {
			// Potential +20: potential >= strength + 20
			$where[] = 'P.potential >= (P.strength + 20)';
		} elseif ($potential === 102) {
			// Potential +50: potential >= strength + 50
			$where[] = 'P.potential >= (P.strength + 50)';
		} elseif ($potential > 0) {
			$where[] = 'P.potential >= ' . $potential;
		}
		if ($strength > 0) $where[] = 'P.strength >= ' . max(1, $strength - 12);
		if ($market > 0) $where[] = 'P.market_value <= ' . $market;

		$position = strtoupper(trim((string) ($order['position'] ?? '')));
		if ($position !== '' && $position !== 'ALLE') {
			$pos = $db->connection->real_escape_string($position);
			$where[] = "(P.position = '" . $pos . "' OR P.position_main = '" . $pos . "' OR P.position_second = '" . $pos . "' OR P.position_third = '" . $pos . "')";
		}

		$countries = self::expandCountryAliases(self::selectedCountriesForOrder($order));
		if (count($countries)) {
			$where[] = "(P.nationality IN (" . self::quotedList($db, $countries) . ") OR S.country IN (" . self::quotedList($db, $countries) . "))";
		}
		$leagues = self::selectedLeaguesForOrder($order);
		if (count($leagues)) {
			$where[] = "(S.category IN (" . self::quotedList($db, $leagues) . ") OR S.name IN (" . self::quotedList($db, $leagues) . ") OR P.external_club_name IN (" . self::quotedList($db, $leagues) . "))";
		}

		$from = self::PLAYER_TABLE . ' AS P LEFT JOIN ' . self::SOURCE_TABLE . ' AS S ON S.id = P.source_id';
		$sqlWhere = implode(' AND ', $where) . ' ORDER BY P.potential DESC, P.age ASC, P.market_value ASC';
		$out = array();
		$res = $db->querySelect('P.*, S.name AS source_name, S.country AS source_country, S.category AS source_category', $from, $sqlWhere, null, (int) $limit);
		while ($row = $res->fetch_array()) {
			$out[] = $row;
		}
		$res->free();
		return $out;
	}

	private static function selectedCountriesForOrder(array $order) {
		$countries = array();
		$map = json_decode((string) ($order['countries'] ?? ''), true);
		if (is_array($map)) {
			foreach ($map as $values) {
				foreach (self::asList($values) as $country) $countries[] = $country;
			}
		}
		if (trim((string) ($order['nationality_country'] ?? '')) !== '') {
			$countries[] = trim((string) $order['nationality_country']);
		}
		if (!count($countries)) {
			foreach (explode(',', (string) ($order['regions'] ?? '')) as $region) {
				$countries = array_merge($countries, self::countriesForRegion(trim($region)));
			}
		}
		return self::uniqueValues($countries);
	}

	private static function selectedLeaguesForOrder(array $order) {
		$leagues = array();
		$map = json_decode((string) ($order['leagues'] ?? ''), true);
		if (is_array($map)) {
			foreach ($map as $values) {
				foreach (self::asList($values) as $league) $leagues[] = $league;
			}
		}
		return self::uniqueValues($leagues);
	}

	private static function expandCountryAliases(array $countries) {
		$aliases = array(
			array('Österreich', 'Oesterreich', 'Austria', 'AT'),
			array('Deutschland', 'Germany', 'DE'),
			array('Schweiz', 'Switzerland', 'CH'),
			array('Niederlande', 'Netherlands', 'Holland', 'NL'),
			array('Belgien', 'Belgium', 'BE'),
			array('Dänemark', 'Daenemark', 'Denmark', 'DK'),
			array('Schweden', 'Sweden', 'SE'),
			array('Norwegen', 'Norway', 'NO'),
			array('Polen', 'Poland', 'PL'),
			array('Tschechien', 'Czech Republic', 'Czechia', 'CZ'),
			array('Slowakei', 'Slovakia', 'SK'),
			array('Türkei', 'Tuerkei', 'Turkey', 'Türkiye', 'TR'),
			array('Griechenland', 'Greece', 'GR'),
			array('Kroatien', 'Croatia', 'HR'),
			array('Serbien', 'Serbia', 'RS'),
			array('Ungarn', 'Hungary', 'HU'),
			array('Rumänien', 'Rumaenien', 'Romania', 'RO'),
			array('Brasilien', 'Brazil', 'BR'),
			array('Argentinien', 'Argentina', 'AR'),
			array('Kolumbien', 'Colombia', 'CO'),
			array('Südkorea', 'Suedkorea', 'South Korea', 'Korea Republic', 'KR'),
			array('Saudi-Arabien', 'Saudi Arabia', 'Saudi Arabia (KSA)', 'SA'),
			array('Katar', 'Qatar', 'QA'),
			array('Mexiko', 'Mexico', 'MX'),
			array('Vereinigte Staaten', 'USA', 'United States', 'US'),
			array('Elfenbeinküste', 'Elfenbeinkueste', 'Ivory Coast', 'Cote d Ivoire', 'CI'),
			array('Ägypten', 'Aegypten', 'Egypt', 'EG')
		);

		$out = self::uniqueValues($countries);
		$keys = array();
		foreach ($out as $country) $keys[self::geoAliasKey($country)] = true;

		foreach ($aliases as $group) {
			$matches = false;
			foreach ($group as $alias) {
				if (isset($keys[self::geoAliasKey($alias)])) {
					$matches = true;
					break;
				}
			}
			if (!$matches) continue;
			foreach ($group as $alias) $out[] = $alias;
		}

		return self::uniqueValues($out);
	}

	private static function geoAliasKey($value) {
		$value = strtolower(trim((string) $value));
		$value = strtr($value, array(
			'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
			'á' => 'a', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
			'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u',
			'ç' => 'c', 'ñ' => 'n'
		));
		return preg_replace('/[^a-z0-9]+/', '', $value);
	}

	private static function normalizePlayerPosition($position) {
		$position = trim((string) $position);
		$map = array(
			'Torwart' => 'TW',
			'Abwehr' => 'IV',
			'Mittelfeld' => 'ZM',
			'Sturm' => 'ST'
		);
		return isset($map[$position]) ? $map[$position] : $position;
	}

	private static function upsertDiscovery(DbConnection $db, $clubId, array $order, array $player) {
		$existing = $db->querySelect('id, scouting_status', self::DISCOVERY_TABLE, 'club_id = %d AND pool_player_id = %d', array((int) $clubId, (int) $player['id']), 1);
		$row = $existing->fetch_array();
		$existing->free();
		$status = self::discoveryScoutingStatus($order, $player, (int) ($row['scouting_status'] ?? 0));
		$data = array(
			'search_order_id' => (int) ($order['id'] ?? 0),
			'scout_id' => (int) ($order['scout_id'] ?? 0),
			'scouting_status' => $status,
			'status' => ScoutingStatus::DISCOVERED,
			'updated_at' => getNowAsTimestamp()
		);
		if ($row) {
			$db->queryUpdate($data, self::DISCOVERY_TABLE, 'id = %d', (int) $row['id']);
			return false;
		}
		$data['club_id'] = (int) $clubId;
		$data['pool_player_id'] = (int) $player['id'];
		$data['discovered_at'] = getNowAsTimestamp();
		$db->queryInsert($data, self::DISCOVERY_TABLE);
		return true;
	}

	private static function discoveryScoutingStatus(array $order, array $player, $existing) {
		$progress = 0;
		if (class_exists('ScoutingSearchOrderDataService')) {
			$progress = (int) ScoutingSearchOrderDataService::computeProgress($order);
		}
		$priority = (string) ($order['priority'] ?? 'medium');
		$bonus = $priority === 'high' ? 12 : ($priority === 'low' ? 3 : 7);
		$base = 24 + (int) floor($progress / 3) + $bonus + ((int) ($player['potential'] ?? 70) >= 88 ? 8 : 0);
		return self::clampInt(max((int) $existing, $base), 18, 100);
	}

	private static function countriesForRegion($region) {
		$map = array(
			'europe' => array('Deutschland', 'Spanien', 'England', 'Frankreich', 'Italien', 'Portugal', 'Niederlande', 'Belgien', 'Kroatien', 'Schweden', 'Norwegen', 'Dänemark', 'Österreich', 'Schweiz', 'Polen', 'Tschechien', 'Slowakei', 'Türkei'),
			'southamerica' => array('Brasilien', 'Argentinien', 'Uruguay', 'Chile', 'Kolumbien', 'Peru', 'Paraguay', 'Ecuador', 'Bolivien', 'Venezuela'),
			'africa' => array('Nigeria', 'Marokko', 'Ghana', 'Senegal', 'Kamerun', 'Elfenbeinküste', 'Ägypten', 'Südafrika', 'Algerien', 'Tunesien'),
			'asia' => array('Japan', 'Südkorea', 'China', 'Saudi-Arabien', 'Katar', 'Iran'),
			'northamerica' => array('USA', 'Mexiko', 'Kanada', 'Costa Rica', 'Jamaika'),
			'oceania' => array('Australien', 'Neuseeland')
		);
		return $map[$region] ?? array();
	}

	private static function asList($value) {
		if (is_array($value)) return $value;
		$value = trim((string) $value);
		return $value === '' ? array() : array($value);
	}

	private static function uniqueValues(array $values) {
		$out = array();
		foreach ($values as $value) {
			$value = trim((string) $value);
			if ($value !== '') $out[$value] = $value;
		}
		return array_values($out);
	}

	private static function quotedList(DbConnection $db, array $values) {
		$quoted = array();
		foreach (self::uniqueValues($values) as $value) {
			$quoted[] = "'" . $db->connection->real_escape_string($value) . "'";
		}
		return count($quoted) ? implode(',', $quoted) : "''";
	}

	private static function decorateSource(array $row) {
		return array(
			'id' => (int) $row['id'],
			'name' => (string) $row['name'],
			'country' => (string) ($row['country'] ?? ''),
			'type' => (string) ($row['source_type'] ?? ''),
			'category' => (string) ($row['category'] ?? ''),
			'url' => (string) ($row['transfermarkt_url'] ?? ''),
			'players' => (int) ($row['player_count'] ?? 0),
			'status' => (string) ($row['status'] ?? ScoutingStatus::ACTIVE),
			'flag' => self::countryCode((string) ($row['country'] ?? ''))
		);
	}

	private static function decoratePlayer(array $row) {
		$market = (int) ($row['market_value'] ?? 0);
		$type = (string) ($row['pool_type'] ?? 'external');
		$fee = self::computeTransferFee($market, $type, (int) ($row['potential'] ?? 75));
		$scouting = self::clampInt($row['club_scouting_status'] ?? ($row['scouting_status'] ?? 0), 0, 100);
		$nationality = (string) ($row['nationality'] ?? '');
		return array(
			'id' => (int) $row['id'],
			'name' => (string) $row['name'],
			'age' => (int) $row['age'],
			'position' => (string) ($row['position'] ?? ''),
			'position_main' => (string) ($row['position_main'] ?? ''),
			'position_second' => (string) ($row['position_second'] ?? ''),
			'position_third' => (string) ($row['position_third'] ?? ''),
			'nationality' => $nationality,
			'nation_flag' => self::flagFilename($nationality),
			'club' => strlen((string) ($row['external_club_name'] ?? '')) ? (string) $row['external_club_name'] : 'Vereinslos',
			'strength' => (int) ($row['strength'] ?? 0),
			'potential' => (int) ($row['potential'] ?? 0),
			'market_value_raw' => $market,
			'market_value' => MarketValuePresentationService::format($market, getConfig('game_currency')),
			'transfer_fee_raw' => $fee,
			'transfer_fee' => $fee > 0 ? self::formatMoney($fee) : '0 ' . getConfig('game_currency'),
			'scouting_status' => $scouting,
			'status_label' => self::statusLabel($scouting),
			'status_tone' => self::statusTone($scouting),
			'pool_type' => $type,
			'image_url' => (string) ($row['image_url'] ?? ''),
			'birthdate' => (string) ($row['birthdate'] ?? ''),
			'height_cm' => (int) ($row['height_cm'] ?? 0),
			'strong_foot' => (string) ($row['strong_foot'] ?? ''),
			'source' => (string) ($row['source_name'] ?? ''),
			'transfermarkt_url' => (string) ($row['transfermarkt_url'] ?? ''),
			'description' => (string) ($row['description'] ?? ''),
			'discovered_at' => (int) ($row['discovered_at'] ?? 0),
			'search_order_id' => (int) ($row['search_order_id'] ?? 0),
			'scout_id' => (int) ($row['scout_id'] ?? 0)
		);
		return ScoutingVisibilityService::decorate($player, $scouting);
	}

	private static function addColumnIfMissing(DbConnection $db, $table, $column, $definition) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		if ($res && $res->num_rows > 0) {
			$res->free();
			return;
		}
		if ($res) $res->free();
		@$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN " . $definition);
	}

	private static function saveImportedPoolRow(DbConnection $db, array $row, $updateExisting, array &$result) {
		if (trim((string) ($row['name'] ?? '')) === '') {
			$result['skipped']++;
			return;
		}
		$existingId = self::findExistingTmPlayer($db, $row);
		if ($existingId > 0) {
			if ($updateExisting) {
				self::savePlayer($db, $row, $existingId);
				$result['updated']++;
			} else {
				$result['skipped']++;
			}
			return;
		}
		self::savePlayer($db, $row);
		$result['created']++;
	}

	private static function extractTransfermarktProfileLinks($url, $limit = 80) {
		$url = self::normalizeTransfermarktProfileUrl($url);
		if (self::extractTmPlayerId($url) > 0) {
			return array($url);
		}
		try {
			$fetch = TransfermarktImportService::fetchUrl($url, 18);
			$html = (string) ($fetch['html'] ?? '');
			$effectiveUrl = (string) ($fetch['effective_url'] ?? $url);
		} catch (Throwable $e) {
			$html = '';
			$effectiveUrl = $url;
		}
		if (!strlen((string) $html)) {
			return array();
		}
		return self::extractTransfermarktProfileLinksFromHtml($html, $effectiveUrl, (int) $limit);
	}

	private static function isTransfermarktCompetitionUrl($url) {
		return (bool) preg_match('#/(?:startseite/)?wettbewerb/#i', (string) $url);
	}

	private static function extractTransfermarktCompetitionSquadRows($html, $baseUrl, $limit = 80) {
		$clubs = self::extractTransfermarktClubLinksFromHtml($html, $baseUrl, 40);
		$out = array();
		$seen = array();
		foreach ($clubs as $club) {
			if (count($out) >= (int) $limit) break;
			$clubUrl = (string) ($club['url'] ?? '');
			if ($clubUrl === '') continue;
			try {
				$parsed = TransfermarktImportService::parseClubUrl($clubUrl);
				$squadUrl = (string) ($parsed['squad_url'] ?? $clubUrl);
			} catch (Throwable $e) {
				$squadUrl = $clubUrl;
			}
			try {
				$fetch = TransfermarktImportService::fetchUrl($squadUrl, 18);
				$squadHtml = (string) ($fetch['html'] ?? '');
				$effectiveUrl = (string) ($fetch['effective_url'] ?? $squadUrl);
			} catch (Throwable $e) {
				continue;
			}
			$squadRows = TransfermarktImportService::parseSquadFromStartseite($squadHtml);
			foreach ($squadRows as $row) {
				$profile = self::absoluteTransfermarktUrl((string) ($row['profile_href'] ?? ''), $effectiveUrl);
				$tmId = (int) ($row['tm_player_id'] ?? self::extractTmPlayerId($profile));
				$key = $tmId > 0 ? 'tm:' . $tmId : md5($profile . '|' . (string) ($row['full_name'] ?? ''));
				if (isset($seen[$key])) continue;
				$seen[$key] = true;
				if (trim((string) ($row['club'] ?? '')) === '') {
					$row['club'] = (string) ($club['name'] ?? '');
				}
				$out[] = array('row' => $row, 'source_url' => $effectiveUrl);
				if (count($out) >= (int) $limit) break 2;
			}
		}
		return $out;
	}

	private static function extractTransfermarktClubLinksFromHtml($html, $baseUrl, $limit = 40) {
		if (!strlen((string) $html)) return array();
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . (string) $html);
		$xpath = new DOMXPath($doc);
		$nodes = $xpath->query("//a[contains(@href,'/startseite/verein/') or contains(@href,'/profil/verein/') or contains(@href,'/verein/')]");
		$out = array();
		$seen = array();
		for ($i = 0; $i < $nodes->length; $i++) {
			$a = $nodes->item($i);
			if (!($a instanceof DOMElement)) continue;
			$href = trim((string) $a->getAttribute('href'));
			if ($href === '' || strpos($href, '/verein/') === false) continue;
			if (!preg_match('#/verein/(\d+)#', $href, $m)) continue;
			$clubId = (int) $m[1];
			if ($clubId < 1 || isset($seen[$clubId])) continue;
			$seen[$clubId] = true;
			$url = self::absoluteTransfermarktUrl($href, $baseUrl);
			$name = self::cleanText($a->getAttribute('title'));
			if ($name === '') $name = self::cleanText($a->textContent);
			$out[] = array('url' => $url, 'name' => $name);
			if (count($out) >= (int) $limit) break;
		}
		if (count($out) < (int) $limit && preg_match_all('#href=["\']([^"\']*/(?:startseite|profil)?/?verein/[0-9][^"\']*)#i', (string) $html, $matches)) {
			foreach ($matches[1] as $href) {
				if (!preg_match('#/verein/(\d+)#', $href, $m)) continue;
				$clubId = (int) $m[1];
				if ($clubId < 1 || isset($seen[$clubId])) continue;
				$seen[$clubId] = true;
				$out[] = array('url' => self::absoluteTransfermarktUrl($href, $baseUrl), 'name' => '');
				if (count($out) >= (int) $limit) break;
			}
		}
		return $out;
	}

	private static function extractTransfermarktProfileLinksFromHtml($html, $baseUrl, $limit = 80) {
		if (!strlen((string) $html)) {
			return array();
		}
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		$nodes = $xpath->query("//a[contains(@href,'/profil/spieler/') or contains(@href,'/spieler/profil/')]");
		$out = array();
		$seen = array();
		for ($i = 0; $i < $nodes->length; $i++) {
			$a = $nodes->item($i);
			if (!($a instanceof DOMElement)) continue;
			$href = trim((string) $a->getAttribute('href'));
			if ($href === '') continue;
			$profile = self::absoluteTransfermarktUrl($href, $baseUrl);
			$tmId = self::extractTmPlayerId($profile);
			$key = $tmId > 0 ? 'tm:' . $tmId : md5($profile);
			if (isset($seen[$key])) continue;
			$seen[$key] = true;
			$out[] = $profile;
			if (count($out) >= (int) $limit) break;
		}
		if (count($out) < (int) $limit && preg_match_all('#href=["\']([^"\']*(?:/profil/spieler/|/spieler/profil/)[^"\']*)#i', (string) $html, $matches)) {
			foreach ($matches[1] as $href) {
				$profile = self::absoluteTransfermarktUrl($href, $baseUrl);
				$tmId = self::extractTmPlayerId($profile);
				$key = $tmId > 0 ? 'tm:' . $tmId : md5($profile);
				if (isset($seen[$key])) continue;
				$seen[$key] = true;
				$out[] = $profile;
				if (count($out) >= (int) $limit) break;
			}
		}
		return $out;
	}

	private static function cleanText($text) {
		$text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
		$text = preg_replace('/\s+/u', ' ', $text);
		return trim((string) $text);
	}

	private static function buildPoolPlayerFromTransfermarktSquadRow(array $tmRow, array $source, $sourceUrl) {
		$name = trim((string) ($tmRow['full_name'] ?? ''));
		$birthdate = (string) ($tmRow['birthday'] ?? '');
		$age = (int) ($tmRow['age'] ?? 0);
		if ($age < 14 && strlen($birthdate)) {
			$age = self::ageFromBirthdate($birthdate);
		}
		if ($age < 14) $age = 18;
		$market = (int) ($tmRow['marktwert_eur'] ?? 0);
		$positionMain = trim((string) ($tmRow['position_main_code'] ?? ''));
		$ratings = self::generateRatings($age, $market, $positionMain);
		$profileUrl = self::absoluteTransfermarktUrl((string) ($tmRow['profile_href'] ?? ''), $sourceUrl);
		$club = trim((string) ($tmRow['club'] ?? ''));
		if ($club === '') $club = trim((string) ($source['name'] ?? ''));
		return array(
			'source_id' => (int) ($source['id'] ?? 0),
			'name' => $name,
			'age' => $age,
			'position' => trim((string) ($tmRow['position_group'] ?? $positionMain)),
			'position_main' => $positionMain,
			'position_second' => trim((string) ($tmRow['position_second_code'] ?? '')),
			'position_third' => trim((string) ($tmRow['position_third_code'] ?? '')),
			'nationality' => trim((string) ($tmRow['nation'] ?? ($source['country'] ?? ''))),
			'external_club_name' => $club,
			'transfermarkt_url' => $profileUrl,
			'tm_player_id' => (int) ($tmRow['tm_player_id'] ?? self::extractTmPlayerId($profileUrl)),
			'birthdate' => $birthdate,
			'height_cm' => (int) ($tmRow['groesse'] ?? 0),
			'strong_foot' => trim((string) ($tmRow['starker_fuss'] ?? '')),
			'image_url' => trim((string) ($tmRow['portrait_url'] ?? '')),
			'market_value' => $market,
			'strength' => $ratings['strength'],
			'potential' => $ratings['potential'],
			'attributes_json' => json_encode($ratings['attributes']),
			'pool_type' => self::sourcePoolType($source),
			'scouting_status' => 0,
			'status' => ScoutingStatus::POOL_PLAYER,
			'description' => 'Importiert aus Transfermarkt-Quelle: ' . (string) ($source['name'] ?? '')
		);
	}

	private static function buildPoolPlayerFromTransfermarktProfile($html, $profileUrl, array $source) {
		$bundle = TransfermarktImportService::parsePlayerProfileBundleFromHtml($html);
		$name = trim((string) ($bundle['full_name'] ?? ''));
		if ($name === '') {
			$nameParts = TransfermarktImportService::extractPlayerNamePartsFromProfileHtml($html);
			$name = trim((string) ($nameParts[2] ?? ''));
		}
		$birthdate = (string) ($bundle['geburtstag'] ?? '');
		$age = self::ageFromBirthdate($birthdate);
		if ($age < 15) {
			$age = (int) self::firstRegex($html, array('/Alter:\s*<\/span>\s*<span[^>]*>(\d{1,2})/i', '/"age"\s*:\s*"?(\d{1,2})"?/i'), 18);
		}
		$market = (int) ($bundle['marktwert'] ?? 0);
		$positionMain = trim((string) ($bundle['position_main'] ?? ''));
		$position = trim((string) ($bundle['position'] ?? ''));
		$ratings = self::generateRatings($age, $market, $positionMain);
		return array(
			'source_id' => (int) ($source['id'] ?? 0),
			'name' => $name,
			'age' => $age,
			'position' => $position !== '' ? $position : $positionMain,
			'position_main' => $positionMain,
			'position_second' => trim((string) ($bundle['position_second'] ?? '')),
			'position_third' => trim((string) ($bundle['position_third'] ?? '')),
			'nationality' => trim((string) ($bundle['nation'] ?? ($source['country'] ?? ''))),
			'external_club_name' => self::extractExternalClubName($html),
			'transfermarkt_url' => self::normalizeTransfermarktProfileUrl($profileUrl),
			'tm_player_id' => self::extractTmPlayerId($profileUrl),
			'birthdate' => $birthdate,
			'height_cm' => (int) ($bundle['groesse'] ?? 0),
			'strong_foot' => trim((string) ($bundle['starker_fuss'] ?? '')),
			'image_url' => trim((string) ($bundle['tm_picture_url'] ?? '')),
			'market_value' => $market,
			'strength' => $ratings['strength'],
			'potential' => $ratings['potential'],
			'attributes_json' => json_encode($ratings['attributes']),
			'pool_type' => self::sourcePoolType($source),
			'scouting_status' => 0,
			'status' => ScoutingStatus::POOL_PLAYER,
			'description' => 'Importiert aus Transfermarkt-Quelle: ' . (string) ($source['name'] ?? '')
		);
	}

	private static function findExistingTmPlayer(DbConnection $db, array $row) {
		if ((int) ($row['tm_player_id'] ?? 0) > 0) {
			$res = $db->querySelect('id', self::PLAYER_TABLE, 'tm_player_id = %d', (int) $row['tm_player_id'], 1);
			$hit = $res->fetch_array();
			$res->free();
			if ($hit) return (int) $hit['id'];
		}
		if (!strlen((string) ($row['transfermarkt_url'] ?? ''))) {
			return 0;
		}
		$res = $db->querySelect('id', self::PLAYER_TABLE, "transfermarkt_url = '%s'", (string) ($row['transfermarkt_url'] ?? ''), 1);
		$hit = $res->fetch_array();
		$res->free();
		return $hit ? (int) $hit['id'] : 0;
	}

	private static function sourcePoolType(array $source) {
		$text = strtolower((string) ($source['category'] ?? '') . ' ' . (string) ($source['source_type'] ?? '') . ' ' . (string) ($source['name'] ?? ''));
		if (strpos($text, 'vertrag') !== false || strpos($text, 'free') !== false || strpos($text, 'vereinslos') !== false) {
			return 'free';
		}
		if (strpos($text, 'jugend') !== false || preg_match('/\bu\d{2}\b/i', $text)) {
			return 'youth';
		}
		return 'external';
	}

	private static function absoluteTransfermarktUrl($href, $baseUrl = '') {
		$href = trim((string) $href);
		if ($href === '') return '';
		if (strpos($href, '//') === 0) return 'https:' . $href;
		if (preg_match('#^https?://#i', $href)) return $href;
		$host = 'https://www.transfermarkt.de';
		if (preg_match('#^(https?://[^/]+)#i', (string) $baseUrl, $m)) {
			$host = $m[1];
		}
		return rtrim($host, '/') . '/' . ltrim($href, '/');
	}

	private static function normalizeTransfermarktProfileUrl($url) {
		$url = trim((string) $url);
		if (strpos($url, '//') === 0) $url = 'https:' . $url;
		if (!preg_match('#^https?://#i', $url)) {
			$url = 'https://www.transfermarkt.de/' . ltrim($url, '/');
		}
		return $url;
	}

	private static function extractTmPlayerId($url) {
		if (preg_match('#/spieler/([0-9]+)#', (string) $url, $m)) return (int) $m[1];
		if (preg_match('#spieler_id=([0-9]+)#', (string) $url, $m)) return (int) $m[1];
		return 0;
	}

	private static function extractExternalClubName($html) {
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . (string) $html);
		$xpath = new DOMXPath($doc);
		$queries = array(
			"//*[contains(@class,'data-header__club')]//a",
			"//*[contains(@class,'data-header__box--big')]//a[contains(@href,'/verein/')]",
			"//span[contains(@class,'data-header__content')]//a[contains(@href,'/verein/')]"
		);
		foreach ($queries as $query) {
			$nodes = $xpath->query($query);
			if ($nodes && $nodes->length) {
				$text = trim(preg_replace('/\s+/', ' ', $nodes->item(0)->textContent));
				if ($text !== '') return $text;
			}
		}
		return '';
	}

	private static function generateRatings($age, $marketValue, $positionMain) {
		$age = max(15, min(40, (int) $age));
		$marketValue = max(0, (int) $marketValue);
		$marketScore = $marketValue > 0 ? min(38, (int) round(log(max(1, $marketValue / 100000), 1.75))) : 0;
		$youthBonus = max(0, 23 - $age);
		$strength = self::clampInt(48 + $marketScore + (int) floor(($age - 18) / 3), 1, 99);
		$potential = self::clampInt($strength + 8 + $youthBonus + ($marketValue >= 5000000 ? 4 : 0), $strength, 99);
		$seed = abs(crc32((string) $positionMain . ':' . $age . ':' . $marketValue));
		$base = max(45, $strength - 6);
		$attributes = array(
			'pace' => self::clampInt($base + ($seed % 15), 1, 99),
			'technique' => self::clampInt($base + (($seed >> 3) % 16), 1, 99),
			'passing' => self::clampInt($base + (($seed >> 5) % 14), 1, 99),
			'finishing' => self::clampInt($base + (($seed >> 7) % 16), 1, 99),
			'defense' => self::clampInt($base + (($seed >> 9) % 13), 1, 99),
			'goalkeeping' => strtoupper((string) $positionMain) === 'T' ? self::clampInt($strength + 5, 1, 99) : self::clampInt(12 + ($seed % 20), 1, 99)
		);
		return array('strength' => $strength, 'potential' => $potential, 'attributes' => $attributes);
	}

	private static function ageFromBirthdate($birthdate) {
		$birthdate = trim((string) $birthdate);
		if ($birthdate === '') return 0;
		if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $birthdate, $m)) {
			$ts = mktime(0, 0, 0, (int) $m[2], (int) $m[1], (int) $m[3]);
			return (int) floor((getNowAsTimestamp() - $ts) / 31557600);
		}
		if (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})/', $birthdate, $m)) {
			$ts = mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
			return (int) floor((getNowAsTimestamp() - $ts) / 31557600);
		}
		return 0;
	}

	private static function firstRegex($text, array $patterns, $fallback = '') {
		foreach ($patterns as $pattern) {
			if (preg_match($pattern, (string) $text, $m)) return trim((string) $m[1]);
		}
		return $fallback;
	}

	private static function parseBulkPlayers($text) {
		$lines = preg_split('/\r\n|\n|\r/', (string) $text);
		$rows = array();
		$current = null;
		foreach ($lines as $lineRaw) {
			$line = trim((string) $lineRaw);
			if ($line === '') continue;
			if (strpos($line, ';') !== false) {
				$parts = array_map('trim', explode(';', $line));
				if (count($parts) >= 6) {
					$rows[] = array(
						'name' => $parts[0],
						'age' => $parts[1] ?? 18,
						'position' => $parts[2] ?? '',
						'nationality' => $parts[3] ?? '',
						'external_club_name' => $parts[4] ?? '',
						'market_value' => $parts[5] ?? 0,
						'strength' => $parts[6] ?? 50,
						'potential' => $parts[7] ?? 75,
						'scouting_status' => $parts[8] ?? 0,
						'transfermarkt_url' => $parts[9] ?? '',
						'pool_type' => $parts[10] ?? 'external'
					);
					continue;
				}
			}
			if (preg_match('/^\d+\.\s*(.+)$/', $line, $m)) {
				if (is_array($current) && trim((string) ($current['name'] ?? '')) !== '') $rows[] = $current;
				$current = array('name' => trim($m[1]));
				continue;
			}
			if ($current === null) $current = array();
			$pos = strpos($line, ':');
			if ($pos !== false) {
				$key = self::normalizeKey(substr($line, 0, $pos));
				$current[$key] = trim(substr($line, $pos + 1));
			} elseif (empty($current['name'])) {
				$current['name'] = $line;
			}
		}
		if (is_array($current) && trim((string) ($current['name'] ?? '')) !== '') $rows[] = $current;
		return array_map(array(__CLASS__, 'normalizeBulkRow'), $rows);
	}

	private static function normalizeBulkRow(array $row) {
		return array(
			'name' => $row['name'] ?? '',
			'age' => $row['alter'] ?? ($row['age'] ?? 18),
			'position' => $row['position'] ?? ($row['pos'] ?? ''),
			'nationality' => $row['nationalitaet'] ?? ($row['nationalität'] ?? ($row['nation'] ?? '')),
			'external_club_name' => $row['verein'] ?? ($row['club'] ?? ($row['externerverein'] ?? '')),
			'market_value' => $row['marktwert'] ?? ($row['marketvalue'] ?? 0),
			'strength' => $row['staerke'] ?? ($row['stärke'] ?? ($row['strength'] ?? 50)),
			'potential' => $row['potential'] ?? ($row['potenzial'] ?? 75),
			'scouting_status' => $row['scoutingstand'] ?? ($row['scouting'] ?? 0),
			'transfermarkt_url' => $row['transfermarkt'] ?? ($row['transfermarktlink'] ?? ($row['url'] ?? '')),
			'pool_type' => $row['typ'] ?? ($row['pooltyp'] ?? ($row['pool_type'] ?? 'external')),
			'description' => $row['beschreibung'] ?? ($row['description'] ?? '')
		);
	}

	private static function normalizeKey($key) {
		$key = strtolower(trim((string) $key));
		$key = strtr($key, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
		return preg_replace('/[^a-z0-9]+/', '', $key);
	}

	private static function refreshSourceCount(DbConnection $db, $sourceId) {
		if ((int) $sourceId < 1) return;
		$res = $db->querySelect('COUNT(*) AS cnt', self::PLAYER_TABLE, "source_id = %d AND status != 'archived'", (int) $sourceId, 1);
		$row = $res->fetch_array();
		$res->free();
		$db->queryUpdate(array('player_count' => (int) ($row['cnt'] ?? 0), 'updated_at' => getNowAsTimestamp()), self::SOURCE_TABLE, 'id = %d', (int) $sourceId);
	}

	private static function computeTransferFee($market, $type, $potential) {
		$market = (int) $market;
		if ($type === 'free') return 0;
		$factor = ($type === 'youth') ? 1.2 : 1.35;
		if ((int) $potential >= 90) $factor += .45;
		elseif ((int) $potential >= 85) $factor += .25;
		return (int) round($market * $factor);
	}

	private static function statusLabel($scouting) {
		if ($scouting >= 75) return 'Vollständig gescoutet';
		if ($scouting >= 25) return 'Teilweise gescoutet';
		return 'Ungescoutet';
	}

	private static function statusTone($scouting) {
		if ($scouting >= 75) return 'green';
		if ($scouting >= 25) return 'gold';
		return 'violet';
	}

	private static function countryCode($country) {
		$country = trim((string) $country);
		if ($country === '') return 'POOL';
		return strtoupper(substr($country, 0, 2));
	}

	private static function flagFilename($country) {
		$country = trim((string) $country);
		if ($country === '') return '';
		if (class_exists('PlayersDataService')) {
			return PlayersDataService::getFlagFilename($country);
		}
		$map = array(
			'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue',
			'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue',
			'ß' => 'ss'
		);
		return strtr($country, $map);
	}

	public static function moneyToInt($raw) {
		$value = trim((string) $raw);
		if ($value === '') return 0;
		$isMillion = (stripos($value, 'mio') !== false || stripos($value, 'million') !== false);
		$value = str_replace(array('€', 'EUR', 'eur', ' '), '', $value);
		$value = str_replace('.', '', $value);
		$value = str_replace(',', '.', $value);
		$value = preg_replace('/[^0-9\.\-]/', '', $value);
		$number = is_numeric($value) ? (float) $value : 0;
		if ($isMillion || $number < 1000) {
			$number *= 1000000;
		}
		return (int) round($number);
	}

	private static function formatMoney($amount) {
		return number_format((int) $amount, 0, ',', '.') . ' ' . getConfig('game_currency');
	}

	private static function clampInt($raw, $min, $max) {
		$n = (int) preg_replace('/[^0-9\-]/', '', (string) $raw);
		if ($n < $min) $n = $min;
		if ($n > $max) $n = $max;
		return $n;
	}
}

?>
