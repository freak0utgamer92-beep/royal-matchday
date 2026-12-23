<?php

/**
 * Jugendligen pro Land: Mitgliedschaft, Tabelle, Auswertung nach Ligaspielen (youthmatch).
 *
 * Hinweis: In Jugendligen nehmen nur die Jugendabteilungen der Profiklubs teil
 * (keine Reserve-/U-Teams als eigene Vereine).
 */
class YouthLeagueDataService {

	const T_LEAGUE = 'youth_league';
	const T_MEMBERSHIP = 'youth_league_membership';
	const T_STANDINGS = 'youth_league_standings';
	const T_MATCH_LOG = 'youth_league_match_log';
	const T_REWARD_LOG = 'youth_league_reward_log';
	const T_PROMOTION_LOG = 'youth_league_promotion_log';
	/** Tabellenfarben/-texte nur für Jugendligen (unabhängig von Profi-`liga` / `tabelle_markierung`). */
	const T_TABLE_MARKER = 'youth_tabelle_markierung';

	/** @var bool */
	private static $_tablesCreated = false;

	private static function _tableHasColumn(DbConnection $db, $table, $column) {
		$table = (string) $table;
		$column = (string) $column;
		$escapedCol = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($column)
			: addslashes($column);
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $escapedCol . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	public static function isEnabled() {
		return (int) getConfig('youth_league_enabled', 1) === 1;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) {
			self::_ensureDefaultYouthTableMarkers($db);
			return true;
		}
		if (!$db || !isset($db->connection)) {
			return;
		}

		if (!self::$_tablesCreated) {
			self::$_tablesCreated = true;

			$db->connection->query(
				'CREATE TABLE IF NOT EXISTS `' . self::T_LEAGUE . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`land` varchar(64) NOT NULL DEFAULT \'\',
				`name` varchar(128) NOT NULL DEFAULT \'\',
				`level` tinyint(3) NOT NULL DEFAULT 1,
				`sort_order` smallint(5) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_youth_league_land` (`land`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
			);

			$db->connection->query(
				'CREATE TABLE IF NOT EXISTS `' . self::T_MEMBERSHIP . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youth_league_id` int(10) NOT NULL,
				`verein_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uk_youth_league_member` (`youth_league_id`,`verein_id`,`saison_id`),
				KEY `idx_ylm_league_season` (`youth_league_id`,`saison_id`),
				KEY `idx_ylm_verein` (`verein_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
			);

			$db->connection->query(
				'CREATE TABLE IF NOT EXISTS `' . self::T_STANDINGS . '` (
				`youth_league_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				`verein_id` int(10) NOT NULL,
				`played` int(11) NOT NULL DEFAULT 0,
				`wins` int(11) NOT NULL DEFAULT 0,
				`draws` int(11) NOT NULL DEFAULT 0,
				`losses` int(11) NOT NULL DEFAULT 0,
				`goals_for` int(11) NOT NULL DEFAULT 0,
				`goals_against` int(11) NOT NULL DEFAULT 0,
				`points` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`youth_league_id`,`saison_id`,`verein_id`),
				KEY `idx_yls_sort` (`youth_league_id`,`saison_id`,`points`,`goals_for`,`goals_against`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
			);

			$db->connection->query(
				'CREATE TABLE IF NOT EXISTS `' . self::T_MATCH_LOG . '` (
				`match_id` int(10) NOT NULL,
				`processed_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`match_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
			);

			$db->connection->query(
				'CREATE TABLE IF NOT EXISTS `' . self::T_REWARD_LOG . '` (
				`youth_league_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				`processed_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`youth_league_id`,`saison_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
			);

			$db->connection->query(
				'CREATE TABLE IF NOT EXISTS `' . self::T_PROMOTION_LOG . '` (
				`ended_saison_id` int(10) NOT NULL,
				`land` varchar(64) NOT NULL DEFAULT \'\',
				`processed_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`ended_saison_id`,`land`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
			);
		}

		self::_ensureYouthMatchColumns($db);
		self::_ensureYouthLeagueExtraColumns($db);
		self::_ensureYouthTableMarkierung($db);
		self::_ensureDefaultYouthTableMarkers($db);
	}

	private static function _ensureYouthTableMarkierung(DbConnection $db) {
		if (!$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_TABLE_MARKER . '` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`youth_league_id` int(10) NOT NULL,
			`bezeichnung` varchar(128) NOT NULL DEFAULT \'\',
			`farbe` varchar(24) NOT NULL DEFAULT \'#ffffff\',
			`platz_von` smallint(5) NOT NULL DEFAULT 1,
			`platz_bis` smallint(5) NOT NULL DEFAULT 1,
			PRIMARY KEY (`id`),
			KEY `idx_ytm_league` (`youth_league_id`),
			KEY `idx_ytm_platz` (`youth_league_id`,`platz_von`,`platz_bis`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
	}

	private static function _ensureDefaultYouthTableMarkers(DbConnection $db) {
		if (!$db || !isset($db->connection)) {
			return;
		}
		$res = @$db->connection->query(
			'SELECT id, land, name, level FROM `' . self::T_LEAGUE . '` ORDER BY land ASC, level ASC, name ASC'
		);
		if (!$res) {
			return;
		}
		while ($league = $res->fetch_assoc()) {
			$leagueId = (int) ($league['id'] ?? 0);
			if ($leagueId < 1) {
				continue;
			}
			$exists = @$db->connection->query(
				'SELECT id FROM `' . self::T_TABLE_MARKER . '` WHERE youth_league_id = ' . $leagueId . ' LIMIT 1'
			);
			if ($exists && $exists->num_rows > 0) {
				$exists->free();
				continue;
			}
			if ($exists) {
				$exists->free();
			}
			$markers = self::_getDefaultYouthTableMarkersForLeague(
				(string) ($league['land'] ?? ''),
				(string) ($league['name'] ?? ''),
				(int) ($league['level'] ?? 0)
			);
			foreach ($markers as $marker) {
				$db->queryInsert(array(
					'youth_league_id' => (string) $leagueId,
					'bezeichnung' => (string) $marker['bezeichnung'],
					'farbe' => (string) $marker['farbe'],
					'platz_von' => (string) (int) $marker['platz_von'],
					'platz_bis' => (string) (int) $marker['platz_bis'],
				), self::T_TABLE_MARKER);
			}
		}
		$res->free();
	}

	private static function _getDefaultYouthTableMarkersForLeague($land, $name, $level) {
		$normLand = self::_normalizeYouthMarkerText($land);
		$normName = self::_normalizeYouthMarkerText($name);

		$champion = array('bezeichnung' => 'Meister', 'farbe' => '#d4af37', 'platz_von' => 1, 'platz_bis' => 1);
		$promotion = array('bezeichnung' => 'Aufstieg', 'farbe' => '#37a169', 'platz_von' => 1, 'platz_bis' => 2);
		$relegation14 = array('bezeichnung' => 'Abstieg', 'farbe' => '#c53030', 'platz_von' => 13, 'platz_bis' => 14);
		$relegation16 = array('bezeichnung' => 'Abstieg', 'farbe' => '#c53030', 'platz_von' => 15, 'platz_bis' => 16);

		$map = array(
			'deutschland|u19 bundesliga' => array($champion, $relegation16),
			'deutschland|u19 bundesliga 2' => array($promotion, $relegation14),
			'deutschland|u19 regionalliga' => array($promotion),
			'england|u19 premier league' => array($champion, $relegation14),
			'england|u19 championship' => array($promotion),
			'spanien|division de honor u19' => array($champion, $relegation14),
			'spanien|liga nacional u19' => array($promotion),
			'frankreich|championnat national u19' => array($champion, $relegation14),
			'frankreich|championnat national u19 2' => array($promotion),
			'italien|primavera 1' => array($champion, $relegation14),
			'italien|primavera 2' => array($promotion),
			'tuerkei|u19 super lig' => array($champion, $relegation14),
			'tuerkei|u19 1. lig' => array($promotion),
			'niederlande|eredivisie u19' => array($champion),
			'portugal|liga portugal u19' => array($champion),
		);
		$key = $normLand . '|' . $normName;
		if (isset($map[$key])) {
			return $map[$key];
		}

		if ($normLand === 'niederlande' || $normLand === 'portugal') {
			return array($champion);
		}
		if ((int) $level <= 1) {
			return array($champion, $relegation14);
		}
		return array($promotion);
	}

	private static function _normalizeYouthMarkerText($text) {
		$text = trim((string) $text);
		if (function_exists('mb_strtolower')) {
			$text = mb_strtolower($text, 'UTF-8');
		} else {
			$text = strtolower($text);
		}
		$map = array(
			'ä' => 'ae',
			'ö' => 'oe',
			'ü' => 'ue',
			'ß' => 'ss',
			'é' => 'e',
			'è' => 'e',
			'ê' => 'e',
			'á' => 'a',
			'à' => 'a',
			'â' => 'a',
			'í' => 'i',
			'ì' => 'i',
			'ó' => 'o',
			'ò' => 'o',
			'ô' => 'o',
			'ú' => 'u',
			'ù' => 'u',
			'û' => 'u',
			'ç' => 'c',
		);
		$text = strtr($text, $map);
		$text = preg_replace('/\s+/', ' ', $text);
		return $text;
	}

	private static function _ensureYouthLeagueExtraColumns(DbConnection $db) {
		$hasColumn = function ($column) use ($db) {
			$escaped = (string) $column;
			if (method_exists($db->connection, 'real_escape_string')) {
				$escaped = $db->connection->real_escape_string((string) $column);
			} else {
				$escaped = addslashes((string) $column);
			}
			$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_LEAGUE . "` LIKE '" . $escaped . "'");
			if (!$res) {
				return false;
			}
			$exists = ($res->num_rows > 0);
			$res->free();
			return $exists;
		};

		$defs = array(
			'relegate_down_count' => 'tinyint(3) DEFAULT NULL',
			'promote_up_count' => 'tinyint(3) DEFAULT NULL',
		);
		foreach ($defs as $col => $ddl) {
			if (!$hasColumn($col)) {
				@$db->connection->query('ALTER TABLE `' . self::T_LEAGUE . '` ADD COLUMN `' . $col . '` ' . $ddl);
			}
		}
	}

	private static function _ensureYouthMatchColumns(DbConnection $db) {
		$hasColumn = function ($column) use ($db) {
			$escaped = (string) $column;
			if (method_exists($db->connection, 'real_escape_string')) {
				$escaped = $db->connection->real_escape_string((string) $column);
			} else {
				$escaped = addslashes((string) $column);
			}
			$res = @$db->connection->query("SHOW COLUMNS FROM `youthmatch` LIKE '" . $escaped . "'");
			if (!$res) {
				return false;
			}
			$exists = ($res->num_rows > 0);
			$res->free();
			return $exists;
		};

		$defs = array(
			'youth_league_match' => "tinyint(1) NOT NULL DEFAULT 0",
			'youth_league_id' => "int(10) DEFAULT NULL",
			'youth_saison_id' => "int(10) DEFAULT NULL",
			'youth_spieltag' => "smallint(5) DEFAULT NULL",
		);

		foreach ($defs as $col => $ddl) {
			if (!$hasColumn($col)) {
				@$db->connection->query("ALTER TABLE `youthmatch` ADD COLUMN `" . $col . "` " . $ddl);
			}
		}
	}

	/**
	 * Aktuelle Saison (wie Profi-Weltrangliste).
	 */
	public static function getCurrentSeasonId(DbConnection $db) {
		if (class_exists('ClubWorldRankingService')) {
			return ClubWorldRankingService::getCurrentSeasonId($db);
		}
		$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}

	/**
	 * Offene Profi-Saison (saison) zu einem Land: über liga.land.
	 */
	public static function getOpenSeasonIdForLand(DbConnection $db, $land) {
		$land = trim((string) $land);
		if ($land === '') {
			return 0;
		}
		$escaped = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($land)
			: addslashes($land);
		$sql = 'SELECT S.id FROM saison AS S INNER JOIN liga AS L ON L.id = S.liga_id
			WHERE L.land = \'' . $escaped . '\' AND S.beendet = \'0\'
			ORDER BY S.id DESC LIMIT 1';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return (int) ($row['id'] ?? 0);
	}

	/**
	 * Latest existing season id (fallback if no open season exists).
	 */
	public static function getLatestSeasonId(DbConnection $db) {
		$r = $db->querySelect('id', 'saison', '1=1 ORDER BY id DESC', array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}

	/**
	 * Last season id that has memberships for the given youth league.
	 */
	public static function getLatestMembershipSeasonIdForLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return 0;
		}
		$r = $db->querySelect(
			'saison_id',
			self::T_MEMBERSHIP,
			'youth_league_id = %d ORDER BY saison_id DESC',
			$leagueId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['saison_id'] ?? 0);
	}

	public static function getLatestLeagueMatchSeasonIdForLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return 0;
		}
		$r = $db->querySelect(
			'youth_saison_id',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d ORDER BY youth_saison_id DESC',
			$leagueId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['youth_saison_id'] ?? 0);
	}

	public static function countMembershipsForLeagueSeason(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return 0;
		}
		$r = $db->querySelect(
			'COUNT(id) AS c',
			self::T_MEMBERSHIP,
			'youth_league_id = %d AND saison_id = %d',
			array($leagueId, $seasonId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function getPreferredSeasonIdForLeague(DbConnection $db, $leagueId, $land = '') {
		$leagueId = (int) $leagueId;
		$land = trim((string) $land);
		if ($leagueId < 1) {
			return 0;
		}

		$openSeason = ($land !== '') ? (int) self::getOpenSeasonIdForLand($db, $land) : 0;
		if ($openSeason > 0) {
			$openMemberships = self::countMembershipsForLeagueSeason($db, $leagueId, $openSeason);
			$openMatches = self::countLeagueMatches($db, $leagueId, $openSeason);
			if ($openMemberships > 0 || $openMatches > 0) {
				return $openSeason;
			}
		}

		$membershipSeason = (int) self::getLatestMembershipSeasonIdForLeague($db, $leagueId);
		if ($membershipSeason > 0) {
			return $membershipSeason;
		}

		$matchSeason = (int) self::getLatestLeagueMatchSeasonIdForLeague($db, $leagueId);
		if ($matchSeason > 0) {
			return $matchSeason;
		}

		if ($openSeason > 0) {
			return $openSeason;
		}

		$current = (int) self::getCurrentSeasonId($db);
		if ($current > 0) {
			return $current;
		}

		return (int) self::getLatestSeasonId($db);
	}

	/**
	 * Alle Jugendligen, gruppiert nach Land (sort_order, name).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLeaguesOverview(DbConnection $db) {
		self::ensureSchema($db);
		$rows = array();
		$sql = 'SELECT L.id, L.land, L.name, L.level, L.sort_order
			FROM `' . self::T_LEAGUE . '` L
			ORDER BY L.land ASC, L.sort_order ASC, L.name ASC';
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$leagueId = (int) ($row['id'] ?? 0);
				$land = (string) ($row['land'] ?? '');
				$openSeason = self::getOpenSeasonIdForLand($db, $land);
				$preferredSeason = self::getPreferredSeasonIdForLeague($db, $leagueId, $land);
				$row['open_season_id'] = (int) $openSeason;
				$row['display_season_id'] = (int) $preferredSeason;
				$row['team_count'] = self::countMembershipsForLeagueSeason($db, $leagueId, $preferredSeason);
				$rows[] = $row;
			}
			$res->free();
		}
		return $rows;
	}

	/**
	 * Ligazeile nach ID oder null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function getLeagueById(DbConnection $db, $leagueId) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return null;
		}
		$r = $db->querySelect('*', self::T_LEAGUE, 'id = %d', $leagueId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ?: null;
	}

	/**
	 * Profi-`liga.id` zu einer Jugendliga (Land + Name), wie früher für Tabellenmarkierungen gemappt.
	 *
	 * @return int liga_id oder 0
	 */
	public static function findMappedSeniorLigaId(DbConnection $db, $land, $name) {
		$land = trim((string) $land);
		$name = trim((string) $name);
		if ($land === '' || $name === '' || !$db || !isset($db->connection)) {
			return 0;
		}
		$escLand = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($land)
			: addslashes($land);
		$escName = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($name)
			: addslashes($name);
		$sql = "SELECT L.id
			FROM liga L
			WHERE LOWER(TRIM(COALESCE(L.land,''))) = LOWER(TRIM('" . $escLand . "'))
				AND (
					LOWER(TRIM(COALESCE(L.name,''))) = LOWER(TRIM('" . $escName . "'))
					OR LOWER(COALESCE(L.name,'')) LIKE CONCAT('%', LOWER('" . $escName . "'), '%')
					OR LOWER('" . $escName . "') LIKE CONCAT('%', LOWER(COALESCE(L.name,'')), '%')
				)
			ORDER BY L.id ASC
			LIMIT 1";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return (int) ($row['id'] ?? 0);
	}

	/**
	 * Markierungen aus Profi-`tabelle_markierung` in `youth_tabelle_markierung` übernehmen.
	 * Bestehende Jugend-Markierungen dieser Liga werden zuerst gelöscht.
	 *
	 * @return array ok, imported, error keys
	 */
	public static function importYouthTableMarkersFromSeniorLiga(DbConnection $db, $youthLeagueId) {
		self::ensureSchema($db);
		$youthLeagueId = (int) $youthLeagueId;
		if ($youthLeagueId < 1) {
			return array('ok' => false, 'error' => 'no_league');
		}
		$yl = self::getLeagueById($db, $youthLeagueId);
		if (!$yl) {
			return array('ok' => false, 'error' => 'no_league');
		}
		$ligaId = self::findMappedSeniorLigaId($db, (string) ($yl['land'] ?? ''), (string) ($yl['name'] ?? ''));
		if ($ligaId < 1) {
			return array('ok' => false, 'error' => 'no_map');
		}
		$rows = array();
		$mRes = $db->querySelect('bezeichnung,farbe,platz_von,platz_bis', 'tabelle_markierung', 'liga_id = %d ORDER BY platz_von ASC, id ASC', $ligaId);
		if ($mRes) {
			while ($m = $mRes->fetch_array()) {
				$rows[] = $m;
			}
			$mRes->free();
		}
		if (!count($rows)) {
			return array('ok' => false, 'error' => 'empty_src');
		}
		$db->queryDelete(self::T_TABLE_MARKER, 'youth_league_id = %d', $youthLeagueId);
		$n = 0;
		foreach ($rows as $m) {
			$data = array(
				'youth_league_id' => (string) $youthLeagueId,
				'bezeichnung' => (string) ($m['bezeichnung'] ?? ''),
				'farbe' => (string) ($m['farbe'] ?? '#ffffff'),
				'platz_von' => (string) max(1, (int) ($m['platz_von'] ?? 1)),
				'platz_bis' => (string) max(1, (int) ($m['platz_bis'] ?? 1)),
			);
			if ($data['bezeichnung'] === '') {
				continue;
			}
			$db->queryInsert($data, self::T_TABLE_MARKER);
			$n++;
		}
		return array('ok' => true, 'imported' => $n);
	}

	/**
	 * Tabelle: alle Vereine der Liga/Saison (Mitgliedschaft), inkl. 0 Punkte.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getStandingsRows(DbConnection $db, $leagueId, $seasonId, bool $readOnly = false) {
		if (!$readOnly) self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return array();
		}

		$order = 'points DESC, goal_diff DESC, goals_for DESC, club_name ASC, verein_id ASC';
        $forfeits=DatabaseMigrationService::isMigrationApplied($db,'202612130001')?'COALESCE(S.double_forfeits,0)':'0';
		$sql = 'SELECT V.id AS verein_id, V.name AS club_name, V.bild AS club_picture, ' . $forfeits . ' AS double_forfeits,
			COALESCE(S.played, 0) AS played,
			COALESCE(S.wins, 0) AS wins,
			COALESCE(S.draws, 0) AS draws,
			COALESCE(S.losses, 0) AS losses,
			COALESCE(S.goals_for, 0) AS goals_for,
			COALESCE(S.goals_against, 0) AS goals_against,
			COALESCE(S.points, 0) AS points,
			(COALESCE(S.goals_for, 0) - COALESCE(S.goals_against, 0)) AS goal_diff
			FROM `' . self::T_MEMBERSHIP . '` M
			INNER JOIN `verein` V ON V.id = M.verein_id
			LEFT JOIN `' . self::T_STANDINGS . '` S ON S.youth_league_id = M.youth_league_id
				AND S.saison_id = M.saison_id AND S.verein_id = M.verein_id
			WHERE M.youth_league_id = ' . $leagueId . ' AND M.saison_id = ' . $seasonId . '
			ORDER BY ' . $order;

		$rows = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			$rank = 1;
			while ($row = $res->fetch_assoc()) {
				$row['rank'] = $rank++;
				$rows[] = $row;
			}
			$res->free();
		}
		return $rows;
	}

	/**
	 * Erstellt automatisch Jugend-Ligaspiele (Round Robin) für eine Liga/Saison.
	 *
	 * @return array<string,int> created_matches, matchdays_per_round, rounds
	 */
	public static function generateLeagueSchedule(DbConnection $db, $leagueId, $seasonId, $firstMatchTimestamp, $timeBreakDays, $timeBreakRoundsDays, $rounds, $overwrite, ?string $kickoffTime=null) {
		self::ensureSchema($db);
        if (!RmdYouthCompetitionPlan::integrityReady($db)) {
            return self::writeLeagueSchedule($db,$leagueId,$seasonId,$firstMatchTimestamp,$timeBreakDays,$timeBreakRoundsDays,$rounds,$overwrite,$kickoffTime);
        }
        $work=static function()use($db,$leagueId,$seasonId,$firstMatchTimestamp,$timeBreakDays,$timeBreakRoundsDays,$rounds,$overwrite,$kickoffTime) {
            $league=self::getLeagueById($db,(int)$leagueId);
            if (!$league) throw new DomainException('Die Jugendliga ist nicht vorhanden.');
            RmdYouthCompetitionPlan::lockNation($db,$league['land']);
            $scope=RmdYouthCompetitionPlan::cycleScope($db,(int)$seasonId);
            if (!$scope || $scope['land']!==$league['land'] || $scope['beendet']==='1') {
                throw new DomainException('Für den Jugendspielplan ist eine offene Spielweltsaison der Nation erforderlich.');
            }
            if (!empty($league['rmd_code']) && self::countLeagueMatches($db,$leagueId,$seasonId)) {
                return ['created_matches'=>0,'matchdays_per_round'=>0,'rounds'=>(int)$rounds];
            }
            return self::writeLeagueSchedule($db,$leagueId,$seasonId,$firstMatchTimestamp,$timeBreakDays,$timeBreakRoundsDays,$rounds,$overwrite,$kickoffTime);
        };
        return TrainingCenterService::inTransaction($db)?$work():TrainingCenterService::atomic($db,$work);
    }

    private static function writeLeagueSchedule(DbConnection $db,$leagueId,$seasonId,$firstMatchTimestamp,$timeBreakDays,$timeBreakRoundsDays,$rounds,$overwrite,?string $kickoffTime): array {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$firstMatchTimestamp = (int) $firstMatchTimestamp;
		$timeBreakDays = (int) $timeBreakDays;
		$timeBreakRoundsDays = (int) $timeBreakRoundsDays;
		$rounds = (int) $rounds;
		$overwrite = (bool) $overwrite;

		if ($leagueId < 1 || $seasonId < 1) {
			throw new Exception('invalid league/season');
		}
		if ($firstMatchTimestamp < 1) {
			throw new Exception('invalid first match date');
		}
		if ($timeBreakDays < 1) {
			throw new Exception('invalid time break');
		}
		if ($rounds < 1 || $rounds > 4) {
			throw new Exception('invalid rounds');
		}

		self::autoAssignLeagueTeamsIfEmpty($db, $leagueId, $seasonId);
		$teamIds = self::getLeagueTeamIds($db, $leagueId, $seasonId);
		if (count($teamIds) < 2) {
			throw new Exception('not enough teams');
		}

		if ($overwrite) {
			self::deleteLeagueSchedule($db, $leagueId, $seasonId);
		} else {
			$existing = self::countLeagueMatches($db, $leagueId, $seasonId);
			if ($existing > 0) {
				throw new Exception('schedule already exists');
			}
		}

		$schedule = ScheduleGenerator::createRoundRobinSchedule($teamIds);
		$matchdaysPerRound = count($schedule);
		if ($matchdaysPerRound < 1) {
			throw new Exception('schedule generation failed');
		}

		$baseSchedule = $schedule;
		for ($round = 2; $round <= $rounds; $round++) {
			$startMatchday = count($schedule) + 1;
			$endMatchday = $startMatchday + $matchdaysPerRound - 1;
			for ($matchday = $startMatchday; $matchday <= $endMatchday; $matchday++) {
				$originalMatchday = $matchday - $matchdaysPerRound;
				foreach ($baseSchedule[$originalMatchday] as $match) {
					$schedule[$matchday][] = array((int) $match[1], (int) $match[0]);
				}
			}
		}

        RmdCompetitionRewards::freezeYouth($db,$seasonId,$leagueId);
		$created = 0;
		$matchTimestamp = $firstMatchTimestamp;
		$kickoffTime ??= RmdCompetitionTimes::day((int)$firstMatchTimestamp)->format('H:i');
        $slots=RmdSeasonCalendar::forSeason($db,$seasonId)['leagues']['y'.$leagueId]??[];
        if ($slots && array_keys($slots)!==array_keys($schedule)) {
            throw new DomainException('Jugendliga #'.$leagueId.' · Die Teilnehmerzahl hat sich seit der Terminplanung geändert.');
        }

		foreach ($schedule as $matchdayNo => $matches) {
            if ($slots) {
                $matchTimestamp=(int)$slots[$matchdayNo];
            } elseif (YouthInternationalCompetition::installed($db)) {
                $matchTimestamp=RmdYouthCompetitionPlan::freeMatchDate($db,$seasonId,$matchTimestamp,$kickoffTime,array_merge(...$matches),true);
            }
			foreach ($matches as $match) {
				$db->queryInsert(array(
					'matchdate' => (string) $matchTimestamp,
					'home_team_id' => (string) ((int) $match[0]),
					'guest_team_id' => (string) ((int) $match[1]),
					'simulated' => '0',
					'youth_league_match' => '1',
					'youth_league_id' => (string) $leagueId,
					'youth_saison_id' => (string) $seasonId,
					'youth_spieltag' => (string) ((int) $matchdayNo),
				), 'youthmatch');
				$created++;
			}

			$gap=$timeBreakDays;
			if (($matchdayNo % $matchdaysPerRound) === 0) $gap+=max(0,$timeBreakRoundsDays);
			$matchTimestamp=RmdCompetitionTimes::shift($matchTimestamp,$gap,$kickoffTime);
		}

		return array(
			'created_matches' => $created,
			'matchdays_per_round' => $matchdaysPerRound,
			'rounds' => $rounds
		);
	}

	/**
	 * Beim ersten Erzeugen: Vereine des Landes zufällig zuordnen (max. 8), falls Liga/Saison noch leer ist.
	 */
	public static function autoAssignLeagueTeamsIfEmpty(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return;
		}
        if (RmdYouthCompetitionPlan::ready($db)) {
            $managed=RmdSpotlightService::query($db,'SELECT land FROM youth_league WHERE id=? AND rmd_code IS NOT NULL',[$leagueId])[0]??null;
            if ($managed) return;
        }
		$existing = self::getLeagueTeamIds($db, $leagueId, $seasonId);
		if (count($existing) > 0) {
            RmdTestWorldService::assignYouthForSeason($db,$leagueId,$seasonId);
			return;
		}

		// Keep assignments stable across seasons:
		// if this youth league had memberships in a previous season, carry them over first.
		$prevRes = $db->querySelect(
			'saison_id',
			self::T_MEMBERSHIP,
			'youth_league_id = %d AND saison_id < %d ORDER BY saison_id DESC',
			array($leagueId, $seasonId),
			1
		);
		$prevRow = $prevRes ? $prevRes->fetch_array() : null;
		if ($prevRes) { $prevRes->free(); }
		$prevSeasonId = (int) ($prevRow['saison_id'] ?? 0);
		if ($prevSeasonId > 0) {
			$copyRes = $db->querySelect(
				'verein_id',
				self::T_MEMBERSHIP,
				'youth_league_id = %d AND saison_id = %d ORDER BY id ASC',
				array($leagueId, $prevSeasonId)
			);
			$copiedAny = false;
			while ($copyRow = $copyRes->fetch_array()) {
				$clubId = (int) ($copyRow['verein_id'] ?? 0);
				if ($clubId < 1) {
					continue;
				}
				$existsRes = $db->querySelect(
					'id',
					self::T_MEMBERSHIP,
					'youth_league_id = %d AND verein_id = %d AND saison_id = %d',
					array($leagueId, $clubId, $seasonId),
					1
				);
				$existsRow = $existsRes ? $existsRes->fetch_array() : null;
				if ($existsRes) { $existsRes->free(); }
				if ($existsRow) {
					continue;
				}
				$copiedAny=RmdYouthCompetitionPlan::insertMembership($db,$leagueId,$clubId,$seasonId) || $copiedAny;
			}
			$copyRes->free();
			if ($copiedAny) {
                RmdTestWorldService::assignYouthForSeason($db,$leagueId,$seasonId);
				return;
			}
		}

		$league = self::getLeagueById($db, $leagueId);
		$land = trim((string) ($league['land'] ?? ''));
		if ($land === '') {
			return;
		}

        RmdTestWorldService::assignYouthForSeason($db,$leagueId,$seasonId);
        $prepared=count(self::getLeagueTeamIds($db,$leagueId,$seasonId));

		$escapedLand = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($land)
			: addslashes($land);

		// Wichtig: Nur Profiteam-Vereine (keine Reserve-/U-Teams) zufällig zuordnen.
		// Die zusätzlichen Filterspalten sind optional (je nach DB-Stand).
		$hasIsReserve = self::_tableHasColumn($db, 'verein', 'is_reserve');
		$hasTeamType = self::_tableHasColumn($db, 'verein', 'team_type');

		$extraWhere = '';
		if ($hasIsReserve) {
			$extraWhere .= "\n\t\t\t\tAND COALESCE(V.is_reserve, 0) = 0";
		}
		if ($hasTeamType) {
			$extraWhere .= "\n\t\t\t\tAND COALESCE(V.team_type, 'first') = 'first'";
		}

        if (RmdCalendarContractService::installed($db)) {
            $extraWhere .= " AND NOT EXISTS (SELECT 1 FROM rmd_testworld_item I
                WHERE I.club_id=V.id AND I.state='done' AND JSON_EXTRACT(I.plan,'$.youth')>0)";
        }

		$sql = 'SELECT V.id
			FROM verein V
			INNER JOIN liga AS L ON L.id = V.liga_id
			WHERE L.land = \'' . $escapedLand . '\'
				AND (V.nationalteam IS NULL OR V.nationalteam <> 1)
				AND V.status = 1
' . $extraWhere . '
				AND V.id NOT IN (
					SELECT M.verein_id FROM `' . self::T_MEMBERSHIP . '` M
					WHERE M.saison_id = ' . $seasonId . '
				)';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return;
		}
		$candidates = array();
		while ($row = $res->fetch_assoc()) {
			$candidates[] = (int) $row['id'];
		}
		$res->free();
		if (!count($candidates)) {
			return;
		}

		shuffle($candidates);
		// Default: assign up to N teams (configurable). 0 => assign all candidates.
		$maxCfg = (int) getConfig('youth_league_auto_assign_max_teams', 18);
		$maxTeams = ($maxCfg < 1) ? count($candidates) : min(max(0,$maxCfg-$prepared), count($candidates));
		for ($i = 0; $i < $maxTeams; $i++) {
			RmdYouthCompetitionPlan::insertMembership($db,$leagueId,$candidates[$i],$seasonId);
		}
	}

	public static function countLeagueMatches(DbConnection $db, $leagueId, $seasonId) {
		$r = $db->querySelect(
			'COUNT(id) AS c',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d',
			array((int) $leagueId, (int) $seasonId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function getExpectedLeagueMatchesCount(DbConnection $db, $leagueId, $seasonId, $rounds = 2) {
		$teamCount = count(self::getLeagueTeamIds($db, $leagueId, $seasonId));
		if ($teamCount < 2) {
			return 0;
		}
		$rounds = max(1, (int) $rounds);
		return (int) (($teamCount * ($teamCount - 1) / 2) * $rounds);
	}

	public static function normalizeLeagueScheduleForSeason(DbConnection $db, $leagueId, $seasonId, $rounds = 2) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$rounds = max(1, (int) $rounds);
		if ($leagueId < 1 || $seasonId < 1) {
			throw new Exception('invalid league/season');
		}

		$teamIds = self::getLeagueTeamIds($db, $leagueId, $seasonId);
		if (count($teamIds) < 2) {
			throw new Exception('not enough teams');
		}

		$template = self::inferScheduleTemplateForLeagueSeason($db, $leagueId, $seasonId, $teamIds, $rounds);
		self::deleteLeagueSchedule($db, $leagueId, $seasonId);
		$gen = self::generateLeagueSchedule(
			$db,
			$leagueId,
			$seasonId,
			(int) $template['first_ts'],
			(int) $template['timebreak_days'],
			(int) $template['timebreak_rounds'],
			$rounds,
			false
		);
		return array(
			'created_matches' => (int) ($gen['created_matches'] ?? 0),
			'timebreak_days' => (int) $template['timebreak_days'],
			'timebreak_rounds' => (int) $template['timebreak_rounds'],
			'first_ts' => (int) $template['first_ts'],
		);
	}

	public static function leagueScheduleLooksValid(DbConnection $db, $leagueId, $seasonId, $rounds = 2) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$rounds = max(1, (int) $rounds);
		if ($leagueId < 1 || $seasonId < 1) {
			return true;
		}
		$teamIds = self::getLeagueTeamIds($db, $leagueId, $seasonId);
		$n = count($teamIds);
		if ($n < 2) {
			return true;
		}
		$expectedPerTeam = $rounds * ($n - 1);
		$expectedTotal = (int) (($n * ($n - 1) / 2) * $rounds);

		// Quick total check.
		$scheduled = self::countLeagueMatches($db, $leagueId, $seasonId);
		if ((int) $scheduled !== (int) $expectedTotal) {
			return false;
		}

		// Deep check: per-team match counts and per-pair counts.
		$teamSet = array();
		foreach ($teamIds as $tid) {
			$teamSet[(int) $tid] = true;
		}
		$perTeam = array();
		$perPair = array();

		$res = @$db->connection->query(
			"SELECT home_team_id, guest_team_id FROM youthmatch "
			. "WHERE youth_league_match = 1 AND youth_league_id = " . $leagueId . " AND youth_saison_id = " . $seasonId
		);
		if (!$res) {
			return true; // don't block on DB errors
		}
		while ($row = $res->fetch_assoc()) {
			$h = (int) ($row['home_team_id'] ?? 0);
			$g = (int) ($row['guest_team_id'] ?? 0);
			if ($h < 1 || $g < 1 || $h === $g) {
				$res->free();
				return false;
			}
			// Only count games between members (guards against stray inserts).
			if (!isset($teamSet[$h]) || !isset($teamSet[$g])) {
				$res->free();
				return false;
			}
			$perTeam[$h] = (int) ($perTeam[$h] ?? 0) + 1;
			$perTeam[$g] = (int) ($perTeam[$g] ?? 0) + 1;
			$a = min($h, $g);
			$b = max($h, $g);
			$key = $a . '-' . $b;
			$perPair[$key] = (int) ($perPair[$key] ?? 0) + 1;
		}
		$res->free();

		foreach ($teamSet as $tid => $_) {
			if ((int) ($perTeam[$tid] ?? 0) !== (int) $expectedPerTeam) {
				return false;
			}
		}
		// Each unordered pair must occur exactly $rounds times.
		foreach ($teamIds as $i => $ta) {
			for ($j = $i + 1; $j < $n; $j++) {
				$tb = (int) $teamIds[$j];
				$a = min((int) $ta, (int) $tb);
				$b = max((int) $ta, (int) $tb);
				$key = $a . '-' . $b;
				if ((int) ($perPair[$key] ?? 0) !== (int) $rounds) {
					return false;
				}
			}
		}
		return true;
	}

	private static function inferScheduleTemplateForLeagueSeason(DbConnection $db, $leagueId, $seasonId, array $teamIds, $rounds) {
		$firstTs = 0;
		$timeBreakDays = 7;
		$timeBreakRounds = 7;
		$mdRows = array();
		$r = $db->querySelect(
			'youth_spieltag, MIN(matchdate) AS ts',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d AND matchdate > 0 GROUP BY youth_spieltag ORDER BY youth_spieltag ASC',
			array((int) $leagueId, (int) $seasonId),
			600
		);
		while ($row = $r->fetch_array()) {
			$mdRows[] = array(
				'spieltag' => (int) ($row['youth_spieltag'] ?? 0),
				'ts' => (int) ($row['ts'] ?? 0),
			);
		}
		$r->free();

		if (count($mdRows) > 0 && (int) $mdRows[0]['ts'] > 0) {
			$firstTs = (int) $mdRows[0]['ts'];
		}
		if (count($mdRows) > 1) {
			$delta = max(86400, (int) $mdRows[1]['ts'] - (int) $mdRows[0]['ts']);
			$timeBreakDays = max(1, min(30, (int) round($delta / 86400)));
		}

		$baseSchedule = ScheduleGenerator::createRoundRobinSchedule($teamIds);
		$matchdaysPerRound = count($baseSchedule);
		if ($matchdaysPerRound > 0 && count($mdRows) > $matchdaysPerRound) {
			$delta = max(0, (int) $mdRows[$matchdaysPerRound]['ts'] - (int) $mdRows[$matchdaysPerRound - 1]['ts']);
			$gap = max(0, (int) round($delta / 86400) - $timeBreakDays);
			$timeBreakRounds = min(120, $gap);
		}

		if ($firstTs < 1) {
			$league = self::getLeagueById($db, $leagueId);
			$land = trim((string) ($league['land'] ?? ''));
			if ($land !== '') {
				$escLand = method_exists($db->connection, 'real_escape_string') ? $db->connection->real_escape_string($land) : addslashes($land);
				$sql = "SELECT MIN(SP.datum) AS ts FROM spiel SP INNER JOIN saison SA ON SA.id = SP.saison_id INNER JOIN liga LI ON LI.id = SA.liga_id
					WHERE LI.land = '" . $escLand . "' AND SP.spieltyp = 'Ligaspiel' AND SP.datum > 0";
				$res = @$db->connection->query($sql);
				if ($res) {
					$row = $res->fetch_assoc();
					$firstTs = (int) ($row['ts'] ?? 0);
					$res->free();
				}
			}
		}
		if ($firstTs < 1) {
			$firstTs = (int) getNowAsTimestamp() + 3600;
		}

		return array(
			'first_ts' => $firstTs,
			'timebreak_days' => $timeBreakDays,
			'timebreak_rounds' => $timeBreakRounds,
			'rounds' => max(1, (int) $rounds),
		);
	}

	public static function countSimulatedLeagueMatches(DbConnection $db, $leagueId, $seasonId) {
		$r = $db->querySelect(
			'COUNT(id) AS c',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d AND simulated = 1',
			array((int) $leagueId, (int) $seasonId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function countSimulatedLeagueMatchesAllSeasons(DbConnection $db, $leagueId) {
		$r = $db->querySelect(
			'COUNT(id) AS c',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d AND simulated = 1',
			array((int) $leagueId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function getDominantMatchSeasonIdForLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return 0;
		}
		$r = $db->querySelect(
			'youth_saison_id, COUNT(id) AS c',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d GROUP BY youth_saison_id ORDER BY c DESC, youth_saison_id DESC',
			array($leagueId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['youth_saison_id'] ?? 0);
	}

	public static function alignLeagueMatchesToSeason(DbConnection $db, $leagueId, $fromSeasonId, $toSeasonId) {
		$leagueId = (int) $leagueId;
		$fromSeasonId = (int) $fromSeasonId;
		$toSeasonId = (int) $toSeasonId;
		if ($leagueId < 1 || $fromSeasonId < 1 || $toSeasonId < 1 || $fromSeasonId === $toSeasonId) {
			return 0;
		}
		// Move existing schedule/matches to the target season id to match memberships/rebuild UI.
		// Keeps matchdate/hour/timing intact.
		@$db->connection->query(
			"UPDATE youthmatch SET youth_saison_id = " . $toSeasonId
			. " WHERE youth_league_match = 1 AND youth_league_id = " . $leagueId
			. " AND youth_saison_id = " . $fromSeasonId
		);
		return isset($db->connection->affected_rows) ? (int) $db->connection->affected_rows : 0;
	}

	public static function sumStandingsPlayed(DbConnection $db, $leagueId, $seasonId) {
		$r = $db->querySelect(
			'SUM(played) AS c',
			self::T_STANDINGS,
			'youth_league_id = %d AND saison_id = %d',
			array((int) $leagueId, (int) $seasonId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function getLeagueTeamIds(DbConnection $db, $leagueId, $seasonId) {
		$r = $db->querySelect(
			'verein_id',
			self::T_MEMBERSHIP,
			'youth_league_id = %d AND saison_id = %d ORDER BY id ASC',
			array((int) $leagueId, (int) $seasonId)
		);
		$ids = array();
		while ($row = $r->fetch_array()) {
			$ids[] = (int) $row['verein_id'];
		}
		$r->free();
		return $ids;
	}

	public static function deleteLeagueSchedule(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;

		$matchIds = array();
		$r = $db->querySelect(
			'id',
			'youthmatch',
			'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d',
			array($leagueId, $seasonId)
		);
		while ($row = $r->fetch_array()) {
			$matchIds[] = (int) $row['id'];
		}
		$r->free();

		if (count($matchIds)) {
			$idList = implode(',', $matchIds);
			@$db->connection->query('DELETE FROM `' . self::T_MATCH_LOG . '` WHERE match_id IN (' . $idList . ')');
		}
		$db->queryDelete('youthmatch', 'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d', array($leagueId, $seasonId));
		$db->queryDelete(self::T_STANDINGS, 'youth_league_id = %d AND saison_id = %d', array($leagueId, $seasonId));
		$db->queryDelete(self::T_REWARD_LOG, 'youth_league_id = %d AND saison_id = %d', array($leagueId, $seasonId));
	}

	/**
	 * Saison-Prämien Top 8 auszahlen (einmalig je Jugendliga/Saison).
	 *
	 * @param string|null $landFilter optional: nur Jugendligen dieses Landes (wie youth_league.land)
	 */
	public static function paySeasonRewardsForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId, $landFilter = null, bool $transactional = false) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return;
		}

		$rewardMap = array(
			1 => 5000000,
			2 => 4000000,
			3 => 3500000,
			4 => 3000000,
			5 => 2500000,
			6 => 2000000,
			7 => 1500000,
			8 => 1000000,
		);

		$landFilter = $landFilter !== null ? trim((string) $landFilter) : '';
		if ($landFilter !== '') {
			$escaped = method_exists($db->connection, 'real_escape_string')
				? $db->connection->real_escape_string($landFilter)
				: addslashes($landFilter);
			$sql = 'SELECT id FROM `' . self::T_LEAGUE . '` WHERE land = \'' . $escaped . '\'';
			$res = @$db->connection->query($sql);
			$leagueIds = array();
			if ($res) {
				while ($row = $res->fetch_assoc()) {
					$leagueIds[] = (int) $row['id'];
				}
				$res->free();
			}
		} else {
			$r = $db->querySelect('id', self::T_LEAGUE, '1=1');
			$leagueIds = array();
			while ($row = $r->fetch_array()) {
				$leagueIds[] = (int) $row['id'];
			}
			$r->free();
		}

		foreach ($leagueIds as $leagueId) {
			$already = $db->querySelect(
				'youth_league_id',
				self::T_REWARD_LOG,
				'youth_league_id = %d AND saison_id = %d',
				array($leagueId, $seasonId),
				1
			);
			$alreadyRow = $already->fetch_array();
			$already->free();
			if ($alreadyRow) {
				continue;
			}

			$rows = self::getStandingsRows($db, $leagueId, $seasonId);
            ClubMuseumService::youthSeason($db,$leagueId,$seasonId,$rows);
            $rules=RmdCompetitionRewards::snapshot($db,$seasonId,'youth',(string)$leagueId);
            if ($rules) {
                foreach ($rows as $offset=>$row) {
                    $amount=$rules['placement'][$offset+1]??0;
                    if (!$amount || !(int)$row['played']) continue;
                    CompetitionPrizeService::credit($websoccer,$db,(int)$row['verein_id'],$amount,'youth_league_reward_subject',
                        getConfig('projectname'),'youth_league',$leagueId,$seasonId,'placement:'.$leagueId.':'.($offset+1),$transactional);
                }
            }
			$pos = 1;
			foreach ($rules?[]:$rows as $row) {
				if (!isset($rewardMap[$pos])) {
					break;
				}
				$teamId = (int) ($row['verein_id'] ?? 0);
				if ($teamId > 0) {
					BankAccountDataService::creditAmount(
						$websoccer,
						$db,
						$teamId,
						$rewardMap[$pos],
						'youth_league_reward_subject',
						getConfig('projectname'), 0, 0, $transactional
					);
				}
				$pos++;
			}

			$db->queryInsert(array(
				'youth_league_id' => (string) $leagueId,
				'saison_id' => (string) $seasonId,
				'processed_ts' => (string) getNowAsTimestamp(),
			), self::T_REWARD_LOG);
		}
	}

	/**
	 * Auf-/Abstieg zwischen Jugendligen desselben Landes (level 1 = höchste Stufe).
	 *
	 * @param int $endedSeasonId gerade im Admin abgeschlossene Saison (saison.id)
	 * @param string|null $landFilter nur dieses Land; null = alle Länder
	 */
	public static function applyPromotionRelegationForEndedSeason(DbConnection $db, $endedSeasonId, $landFilter = null) {
		if (!self::isEnabled() || (int) getConfig('youth_league_promotion_enabled', 1) !== 1) {
			return;
		}
		self::ensureSchema($db);
		$endedSeasonId = (int) $endedSeasonId;
		if ($endedSeasonId < 1) {
			return;
		}

		$defaultSlots = (int) getConfig('youth_league_promotion_teams', 2);
		if ($defaultSlots < 1) {
			return;
		}

		$landFilter = $landFilter !== null ? trim((string) $landFilter) : '';
		if ($landFilter !== '') {
			$lands = array($landFilter);
		} else {
			$r = $db->querySelect('DISTINCT land', self::T_LEAGUE, "land <> '' ORDER BY land ASC");
			$lands = array();
			while ($row = $r->fetch_array()) {
				$lands[] = (string) $row['land'];
			}
			$r->free();
		}

		foreach ($lands as $land) {
			$land = trim($land);
			if ($land === '') {
				continue;
			}

            if (RmdYouthCompetitionPlan::leagues($db,$land)) continue;
			$nextSeasonId = self::_resolveNextOpenSeasonIdAfterForLand($db, $endedSeasonId, $land);
			if ($nextSeasonId < 1) {
				continue;
			}

			$logCheck = $db->querySelect(
				'ended_saison_id',
				self::T_PROMOTION_LOG,
				"ended_saison_id = %d AND land = '%s'",
				array($endedSeasonId, $land),
				1
			);
			if ($logCheck->fetch_array()) {
				$logCheck->free();
				continue;
			}
			$logCheck->free();

			if (self::_landHasAnyYouthMembershipForSeason($db, $land, $nextSeasonId)) {
				continue;
			}

			$leagues = self::_getYouthLeaguesOnePerLevel($db, $land);
			if (count($leagues) < 2) {
				continue;
			}

			$membersByLeague = array();
			foreach ($leagues as $lg) {
				$lid = (int) $lg['id'];
				$membersByLeague[$lid] = self::getLeagueTeamIds($db, $lid, $endedSeasonId);
			}
			foreach ($membersByLeague as $ids) {
				if (count($ids) < 1) {
					continue 2;
				}
			}

			for ($i = 0; $i < count($leagues) - 1; $i++) {
				$upper = $leagues[$i];
				$lower = $leagues[$i + 1];
				$upperId = (int) $upper['id'];
				$lowerId = (int) $lower['id'];

				$standUpper = self::getStandingsRows($db, $upperId, $endedSeasonId);
				$standLower = self::getStandingsRows($db, $lowerId, $endedSeasonId);
				if (!count($standUpper) || !count($standLower)) {
					continue;
				}

				$nUpper = self::_slotCountFromLeagueRow($upper, 'relegate_down_count', $defaultSlots);
				$nLower = self::_slotCountFromLeagueRow($lower, 'promote_up_count', $defaultSlots);
				$pairN = min($nUpper, $nLower);
				if ($pairN < 1) {
					continue;
				}

				$promoted = array_slice($standLower, 0, $pairN);
				$relegated = array_slice(array_reverse($standUpper), 0, $pairN);
				$n = min($pairN, count($promoted), count($relegated));
				if ($n < 1) {
					continue;
				}

				for ($k = 0; $k < $n; $k++) {
					$upTeam = (int) ($promoted[$k]['verein_id'] ?? 0);
					$downTeam = (int) ($relegated[$k]['verein_id'] ?? 0);
					if ($upTeam < 1 || $downTeam < 1) {
						continue;
					}
					$membersByLeague[$lowerId] = self::_arrayRemoveValue($membersByLeague[$lowerId], $upTeam);
					$membersByLeague[$upperId] = self::_arrayRemoveValue($membersByLeague[$upperId], $downTeam);
					if (!in_array($upTeam, $membersByLeague[$upperId])) {
						$membersByLeague[$upperId][] = $upTeam;
					}
					if (!in_array($downTeam, $membersByLeague[$lowerId])) {
						$membersByLeague[$lowerId][] = $downTeam;
					}
				}
			}

			foreach ($leagues as $lg) {
				$lid = (int) $lg['id'];
				foreach ($membersByLeague[$lid] as $vereinId) {
					RmdYouthCompetitionPlan::insertMembership($db,$lid,(int)$vereinId,$nextSeasonId);
				}
			}

			$db->queryInsert(array(
				'ended_saison_id' => (string) $endedSeasonId,
				'land' => $land,
				'processed_ts' => (string) getNowAsTimestamp(),
			), self::T_PROMOTION_LOG);
		}
	}

	private static function _resolveNextOpenSeasonIdAfterForLand(DbConnection $db, $endedSeasonId, $land) {
		$endedSeasonId = (int) $endedSeasonId;
		$land = trim((string) $land);
		if ($land === '') {
			return 0;
		}
		$escaped = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string($land)
			: addslashes($land);
		$sql = 'SELECT S.id FROM saison AS S INNER JOIN liga AS L ON L.id = S.liga_id
			WHERE L.land = \'' . $escaped . '\' AND S.id > ' . $endedSeasonId . ' AND S.beendet = \'0\'
			ORDER BY S.id ASC LIMIT 1';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return (int) ($row['id'] ?? 0);
	}

	private static function _slotCountFromLeagueRow(array $row, $column, $default) {
		if (!isset($row[$column]) || $row[$column] === '' || $row[$column] === null) {
			return max(1, (int) $default);
		}
		$v = (int) $row[$column];
		return $v > 0 ? $v : max(1, (int) $default);
	}

	private static function _landHasAnyYouthMembershipForSeason(DbConnection $db, $land, $seasonId) {
		$escaped = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string((string) $land)
			: addslashes((string) $land);
		$sql = 'SELECT COUNT(*) AS c FROM `' . self::T_MEMBERSHIP . '` M
			INNER JOIN `' . self::T_LEAGUE . '` L ON L.id = M.youth_league_id
			WHERE L.land = \'' . $escaped . '\' AND M.saison_id = ' . (int) $seasonId;
		$res = @$db->connection->query($sql);
		if (!$res) {
			return false;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return isset($row['c']) && (int) $row['c'] > 0;
	}

	/**
	 * Pro Stufe höchstens eine Liga (bei doppelter Stufe: erste nach sort_order, id).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function _getYouthLeaguesOnePerLevel(DbConnection $db, $land) {
		$escaped = method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string((string) $land)
			: addslashes((string) $land);
		$sql = 'SELECT * FROM `' . self::T_LEAGUE . '` WHERE land = \'' . $escaped . '\' ORDER BY level ASC, sort_order ASC, id ASC';
		$res = @$db->connection->query($sql);
		$byLevel = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$lv = (int) ($row['level'] ?? 0);
				if ($lv < 1) {
					continue;
				}
				if (!isset($byLevel[$lv])) {
					$byLevel[$lv] = $row;
				}
			}
			$res->free();
		}
		ksort($byLevel, SORT_NUMERIC);
		return array_values($byLevel);
	}

	private static function _arrayRemoveValue(array $arr, $value) {
		$out = array();
		foreach ($arr as $v) {
			if ((int) $v !== (int) $value) {
				$out[] = (int) $v;
			}
		}
		return $out;
	}

	/**
	 * Nach abgeschlossener Jugend-Simulation: Tabellenstände aktualisieren.
	 *
	 * @param int $matchId youthmatch.id
	 */
	public static function applyStandingsAfterCompletedYouthMatch(DbConnection $db, $matchId, bool $strict=false) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return;
		}

		$r = $db->querySelect(
			'*',
			'youthmatch',
			'id = %d',
			$matchId,
			1
		);
		$m = $r->fetch_array();
		$r->free();
		if (!$m) {
			return;
		}
		if ((string) ($m['simulated'] ?? '') !== '1') {
			return;
		}
		if ((int) ($m['youth_league_match'] ?? 0) !== 1) {
			return;
		}
		$leagueId = (int) ($m['youth_league_id'] ?? 0);
		$seasonId = (int) ($m['youth_saison_id'] ?? 0);
		if ($leagueId < 1 || $seasonId < 1) {
			return;
		}

		$homeId = (int) ($m['home_team_id'] ?? 0);
		$guestId = (int) ($m['guest_team_id'] ?? 0);
		if ($homeId < 1 || $guestId < 1) {
			return;
		}

		if (!self::_bothTeamsInLeague($db, $leagueId, $seasonId, $homeId, $guestId)) {
			return;
		}

		$ts = (int) getNowAsTimestamp();
		$ins = @$db->connection->query(
			'INSERT IGNORE INTO `' . self::T_MATCH_LOG . '` (match_id, processed_ts) VALUES (' . $matchId . ', ' . $ts . ')'
		);
		// mysqli returns TRUE for INSERT queries (no result set), so there is nothing to free here.
		if (!isset($db->connection->affected_rows) || (int) $db->connection->affected_rows < 1) {
			return;
		}

		$hg = (int) ($m['home_goals'] ?? 0);
		$gg = (int) ($m['guest_goals'] ?? 0);

		try {
			self::_applyPair($db, $leagueId, $seasonId, $homeId, $guestId, $hg, $gg, ($m['rmd_forfeit']??null)==='both');
		} catch (Exception $e) {
            if ($strict) throw $e;
			@$db->connection->query('DELETE FROM `' . self::T_MATCH_LOG . '` WHERE match_id = ' . $matchId);
		}
	}

	/**
	 * Rebuild standings for a youth league season from already simulated matches.
	 * Useful when memberships were assigned after match simulation or when match_log got out of sync.
	 *
	 * @return array{matches:int, reapplied:int}
	 */
	public static function rebuildStandingsForLeagueSeason(DbConnection $db, $leagueId, $seasonId, $fromMatchday = 0, $toMatchday = 0) {
		if (!self::isEnabled()) {
			return array('matches' => 0, 'reapplied' => 0);
		}
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$fromMatchday = (int) $fromMatchday;
		$toMatchday = (int) $toMatchday;
		if ($leagueId < 1 || $seasonId < 1) {
			return array('matches' => 0, 'reapplied' => 0);
		}

		$where = "youth_league_match = 1 AND youth_league_id = " . $leagueId . " AND youth_saison_id = " . $seasonId . " AND simulated = '1'";
		if ($fromMatchday > 0) {
			$where .= " AND youth_spieltag >= " . $fromMatchday;
		}
		if ($toMatchday > 0) {
			$where .= " AND youth_spieltag <= " . $toMatchday;
		}
		$ids = array();
		$res = @$db->connection->query("SELECT id FROM youthmatch WHERE " . $where . " ORDER BY id ASC");
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$ids[] = (int) ($row['id'] ?? 0);
			}
			$res->free();
		}
		$ids = array_values(array_filter($ids));
		if (!count($ids)) {
			return array('matches' => 0, 'reapplied' => 0);
		}

		// Reset standings for this league/season and allow re-processing by clearing match_log entries.
		@$db->connection->query(
			"DELETE FROM `" . self::T_STANDINGS . "` WHERE youth_league_id = " . $leagueId . " AND saison_id = " . $seasonId
		);
		$inList = implode(',', array_map('intval', $ids));
		@$db->connection->query(
			"DELETE FROM `" . self::T_MATCH_LOG . "` WHERE match_id IN (" . $inList . ")"
		);

		$reapplied = 0;
		foreach ($ids as $mid) {
			$before = isset($db->connection->affected_rows) ? (int) $db->connection->affected_rows : 0;
			self::applyStandingsAfterCompletedYouthMatch($db, (int) $mid);
			// applyStandings inserts into match_log when processed; we count by checking if it's now present
			$reapplied++;
		}
		return array('matches' => count($ids), 'reapplied' => $reapplied);
	}

	private static function _bothTeamsInLeague(DbConnection $db, $leagueId, $seasonId, $homeId, $guestId) {
		$r = $db->querySelect(
			'verein_id',
			self::T_MEMBERSHIP,
			'youth_league_id = %d AND saison_id = %d AND verein_id IN (%d, %d)',
			array($leagueId, $seasonId, $homeId, $guestId)
		);
		$ids = array();
		while ($row = $r->fetch_array()) {
			$ids[(int) $row['verein_id']] = true;
		}
		$r->free();
		return isset($ids[$homeId]) && isset($ids[$guestId]);
	}

	private static function _applyPair(DbConnection $db, $leagueId, $seasonId, $homeId, $guestId, $hg, $gg, bool $double=false) {
        if ($double) {
            self::_bumpTeam($db,$leagueId,$seasonId,$homeId,0,1,0,0,0,0,0,true);
            self::_bumpTeam($db,$leagueId,$seasonId,$guestId,0,1,0,0,0,0,0,true);
        } elseif ($hg > $gg) {
			self::_bumpTeam($db, $leagueId, $seasonId, $homeId, 3, 1, 1, 0, 0, $hg, $gg);
			self::_bumpTeam($db, $leagueId, $seasonId, $guestId, 0, 1, 0, 0, 1, $gg, $hg);
		} elseif ($hg < $gg) {
			self::_bumpTeam($db, $leagueId, $seasonId, $guestId, 3, 1, 1, 0, 0, $gg, $hg);
			self::_bumpTeam($db, $leagueId, $seasonId, $homeId, 0, 1, 0, 0, 1, $hg, $gg);
		} else {
			self::_bumpTeam($db, $leagueId, $seasonId, $homeId, 1, 1, 0, 1, 0, $hg, $gg);
			self::_bumpTeam($db, $leagueId, $seasonId, $guestId, 1, 1, 0, 1, 0, $gg, $hg);
		}
	}

	private static function _bumpTeam(DbConnection $db, $leagueId, $seasonId, $vereinId, $pts, $pl, $w, $d, $l, $gf, $ga, bool $double=false) {
        $increments=['points'=>$pts,'played'=>$pl,'wins'=>$w,'draws'=>$d,'losses'=>$l,'goals_for'=>$gf,'goals_against'=>$ga];
        if ($double) $increments['double_forfeits']=1;
        $fields=implode(',',array_keys($increments));
        $values=array_values($increments);
        $placeholders=implode(',',array_fill(0,count($increments),'?'));
        $updates=implode(',',array_map(static fn($field)=>"$field=$field+?",array_keys($increments)));
        RmdSpotlightService::query($db,
            'INSERT INTO '.self::T_STANDINGS." (youth_league_id,saison_id,verein_id,$fields)
             VALUES (?,?,?,$placeholders) ON DUPLICATE KEY UPDATE $updates",
            [(int)$leagueId,(int)$seasonId,(int)$vereinId,...$values,...$values]);
    }

	/**
	 * ISO-3166-1 alpha-2 aus Länderfeld (deutscher Name, englisch, oder schon „DE“/„GB“).
	 *
	 * @param string $land Wert aus youth_league.land
	 * @return string z.B. „DE“ oder leer
	 */
	public static function resolveLandToIso2($land) {
		$s = trim((string) $land);
		if ($s === '') {
			return '';
		}
		if (preg_match('/^[A-Za-z]{2}$/', $s)) {
			$u = strtoupper($s);
			if ($u === 'UK' || $u === 'EN') {
				return 'GB';
			}
			return $u;
		}
		$k = strtolower(preg_replace('/\s+/u', ' ', $s));
		static $map = array(
			'deutschland' => 'DE',
			'england' => 'GB',
			'schottland' => 'GB',
			'wales' => 'GB',
			'nordirland' => 'GB',
			'grossbritannien' => 'GB',
			'großbritannien' => 'GB',
			'vereinigtes königreich' => 'GB',
			'frankreich' => 'FR',
			'italien' => 'IT',
			'spanien' => 'ES',
			'portugal' => 'PT',
			'niederlande' => 'NL',
			'belgien' => 'BE',
			'österreich' => 'AT',
			'oesterreich' => 'AT',
			'schweiz' => 'CH',
			'polen' => 'PL',
			'tschechien' => 'CZ',
			'ungarn' => 'HU',
			'rumänien' => 'RO',
			'griechenland' => 'GR',
			'kroatien' => 'HR',
			'serbien' => 'RS',
			'slowenien' => 'SI',
			'slowakei' => 'SK',
			'bulgarien' => 'BG',
			'ukraine' => 'UA',
			'russland' => 'RU',
			'türkei' => 'TR',
			'tuerkei' => 'TR',
			'brasilien' => 'BR',
			'argentinien' => 'AR',
			'uruguay' => 'UY',
			'chile' => 'CL',
			'kolumbien' => 'CO',
			'peru' => 'PE',
			'ecuador' => 'EC',
			'venezuela' => 'VE',
			'paraguay' => 'PY',
			'bolivien' => 'BO',
			'mexiko' => 'MX',
			'usa' => 'US',
			'vereinigte staaten' => 'US',
			'kanada' => 'CA',
			'japan' => 'JP',
			'südkorea' => 'KR',
			'suedkorea' => 'KR',
			'china' => 'CN',
			'australien' => 'AU',
			'südafrika' => 'ZA',
			'suedafrika' => 'ZA',
			'ägypten' => 'EG',
			'aegypten' => 'EG',
			'marokko' => 'MA',
			'tunesien' => 'TN',
			'algerien' => 'DZ',
			'nigeria' => 'NG',
			'schweden' => 'SE',
			'norwegen' => 'NO',
			'dänemark' => 'DK',
			'daenemark' => 'DK',
			'finnland' => 'FI',
			'island' => 'IS',
			'irland' => 'IE',
		);
		return isset($map[$k]) ? $map[$k] : '';
	}

	/**
	 * PNG-Flagge (CDN) — zuverlässig sichtbar auch wenn DB/Seite kein utf8mb4 für Emoji hat.
	 *
	 * @param string $iso2 ISO-3166-1 alpha-2 (z.B. „de“, „BR“)
	 * @return string HTTPS-URL oder leer
	 */
	public static function getLandFlagImgUrl($iso2) {
		$iso2 = strtolower(preg_replace('/[^a-zA-Z]/', '', (string) $iso2));
		if (strlen($iso2) !== 2 || !ctype_alpha($iso2)) {
			return '';
		}
		return 'https://flagcdn.com/32x24/' . $iso2 . '.png';
	}

	/**
	 * Ligennamen ohne führendes Länderkürzel („BR Brasileiro …“ → „Brasileiro …“), wenn es zum Land passt.
	 */
	public static function formatYouthLeagueListTitle($name, $landIso2) {
		$name = trim((string) $name);
		$iso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $landIso2));
		if ($name === '' || strlen($iso) !== 2) {
			return $name;
		}
		if (preg_match('/^([A-Za-z]{2})\s+(.+)$/', $name, $m)) {
			if (strtoupper($m[1]) === $iso) {
				return trim($m[2]);
			}
		}
		return $name;
	}

	/**
	 * Unicode-Flagge (Regional-Indikatoren) aus ISO2, z.B. DE → 🇩🇪.
	 */
	public static function iso2ToRegionalFlag($iso2) {
		$iso2 = strtoupper(trim((string) $iso2));
		if (strlen($iso2) !== 2 || !ctype_alpha($iso2)) {
			return '';
		}
		$a = ord($iso2[0]) - 65 + 0x1F1E6;
		$b = ord($iso2[1]) - 65 + 0x1F1E6;
		if ($a < 0x1F1E6 || $a > 0x1F1FF || $b < 0x1F1E6 || $b > 0x1F1FF) {
			return '';
		}
		if (function_exists('mb_chr')) {
			return mb_chr($a, 'UTF-8') . mb_chr($b, 'UTF-8');
		}
		return self::_unicodeCodepointToUtf8($a) . self::_unicodeCodepointToUtf8($b);
	}

	private static function _unicodeCodepointToUtf8($cp) {
		if ($cp <= 0x7F) {
			return chr($cp);
		}
		if ($cp <= 0x7FF) {
			return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
		}
		if ($cp <= 0xFFFF) {
			return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
		}
		return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F))
			. chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
	}

	/**
	 * Flaggen-Darstellung für Jugend-Liga-Land (ISO2-Regionalzeichen oder Fallback-Globus).
	 */
	public static function getLandFlagUnicode($land) {
		$iso = self::resolveLandToIso2($land);
		$flag = self::iso2ToRegionalFlag($iso);
		if ($flag !== '') {
			return $flag;
		}
		return "\xF0\x9F\x8C\x8D";
	}

	/**
	 * @deprecated Nutzt intern getLandFlagUnicode (ISO2-Flaggen).
	 */
	public static function getLandFlagEmoji($land) {
		return self::getLandFlagUnicode($land);
	}

	/**
	 * Ligastärke 1–5: Stufe (1 = höchste Klasse), Ligaweite (sort_order) und Teamzahl.
	 * So sind nicht alle Stufen-1-Ligen automatisch 5 Sterne.
	 */
	public static function getLeagueStrengthStarsFromRow(array $row) {
		$level = (int) ($row['level'] ?? 1);
		if ($level < 1) {
			$level = 1;
		}
		$teams = (int) ($row['team_count'] ?? 0);
		$sortOrder = (int) ($row['sort_order'] ?? 0);
		$base = max(1, min(5, 6 - $level));
		$penSort = min(3, (int) floor($sortOrder / 5));
		$stars = $base - $penSort;
		if ($teams > 0 && $teams < 9) {
			$stars--;
		}
		if ($teams >= 14) {
			$stars++;
		}
		$land = (string) ($row['land'] ?? '');
		$lid = (int) ($row['id'] ?? 0);
		$u = sprintf('%u', crc32($land . "\0" . ($row['name'] ?? '') . "\0" . $lid));
		$shake = (int) ((int) $u % 3);
		$stars += $shake - 1;
		return max(1, min(5, $stars));
	}

	/**
	 * @param int $level nur Stufe (vereinfacht); für Übersicht getLeagueStrengthStarsFromRow bevorzugen.
	 */
	public static function getLeagueStrengthStarsFromLevel($level) {
		$level = (int) $level;
		if ($level < 1) {
			$level = 1;
		}
		return max(1, min(5, 6 - $level));
	}

	/**
	 * @return array<int,array{id:int,name:string,bild:string}>
	 */
	public static function getUserClubsInYouthLeagueSeason(DbConnection $db, $leagueId, $seasonId, $userId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$userId = (int) $userId;
		if ($leagueId < 1 || $seasonId < 1 || $userId < 1) {
			return array();
		}
		$out = array();
		$r = $db->querySelect(
			'V.id, V.name, V.bild',
			self::T_MEMBERSHIP . ' AS M INNER JOIN verein AS V ON V.id = M.verein_id',
			'M.youth_league_id = %d AND M.saison_id = %d AND V.user_id = %d ORDER BY V.name ASC',
			array($leagueId, $seasonId, $userId)
		);
		if ($r) {
			while ($row = $r->fetch_array()) {
				$out[] = array(
					'id' => (int) ($row['id'] ?? 0),
					'name' => (string) ($row['name'] ?? ''),
					'bild' => (string) ($row['bild'] ?? ''),
				);
			}
			$r->free();
		}
		return $out;
	}

	/**
	 * Alle Jugendliga-Mitgliedschaften eines Users (League+Saison), einmal für die Übersicht.
	 *
	 * @return array<string,array<int,array{id:int,name:string,bild:string}>>
	 */
	public static function getUserYouthMembershipIndexByLeagueSeason(DbConnection $db, $userId) {
		$userId = (int) $userId;
		$idx = array();
		if ($userId < 1) {
			return $idx;
		}
		$r = $db->querySelect(
			'M.youth_league_id, M.saison_id, V.id, V.name, V.bild',
			self::T_MEMBERSHIP . ' AS M INNER JOIN verein AS V ON V.id = M.verein_id',
			'V.user_id = %d',
			array($userId),
			10000
		);
		if ($r) {
			while ($row = $r->fetch_array()) {
				$key = (int) ($row['youth_league_id'] ?? 0) . '_' . (int) ($row['saison_id'] ?? 0);
				if (!isset($idx[$key])) {
					$idx[$key] = array();
				}
				$idx[$key][] = array(
					'id' => (int) ($row['id'] ?? 0),
					'name' => (string) ($row['name'] ?? ''),
					'bild' => (string) ($row['bild'] ?? ''),
				);
			}
			$r->free();
		}
		return $idx;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows von getLeaguesOverview
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichLeaguesOverviewRows(DbConnection $db, array $rows, $userId) {
		$userId = (int) $userId;
		$memIdx = self::getUserYouthMembershipIndexByLeagueSeason($db, $userId);
		foreach ($rows as &$row) {
			$lid = (int) ($row['id'] ?? 0);
			$sid = (int) ($row['display_season_id'] ?? 0);
			$land = (string) ($row['land'] ?? '');
			$row['land_iso2'] = self::resolveLandToIso2($land);
			$row['land_flag_url'] = self::getLandFlagImgUrl($row['land_iso2']);
			$row['land_flag_emoji'] = self::getLandFlagUnicode($land);
			$row['league_display_name'] = self::formatYouthLeagueListTitle((string) ($row['name'] ?? ''), $row['land_iso2']);
			$row['strength_stars'] = self::getLeagueStrengthStarsFromRow($row);
			$so = (int) ($row['sort_order'] ?? 0);
			$row['showcase_score'] = (int) ($row['strength_stars'] * 42) + min((int) ($row['team_count'] ?? 0), 18) * 2 + max(0, 24 - min($so, 24));
			$key = $lid . '_' . $sid;
			$row['my_clubs'] = isset($memIdx[$key]) ? $memIdx[$key] : array();
		}
		unset($row);
		return $rows;
	}

	/**
	 * Kennzahlen für die Jugendligen-Übersichtsseite (Mockup-Kacheln).
	 *
	 * @param array<int,array<string,mixed>> $enrichedRows
	 * @return array<string,mixed>
	 */
	public static function buildLeaguesOverviewSummary(array $enrichedRows) {
		$lands = array();
		$byLand = array();
		$myLeagueKeys = array();
		foreach ($enrichedRows as $row) {
			$land = trim((string) ($row['land'] ?? ''));
			if ($land !== '') {
				$lands[$land] = true;
				if (!isset($byLand[$land])) {
					$byLand[$land] = 0;
				}
				$byLand[$land]++;
			}
			if (!empty($row['my_clubs'])) {
				$myLeagueKeys[(int) ($row['id'] ?? 0)] = true;
			}
		}
		arsort($byLand, SORT_NUMERIC);
		$topLands = array();
		$i = 0;
		foreach ($byLand as $lname => $cnt) {
			$isoTop = self::resolveLandToIso2($lname);
			$topLands[] = array(
				'land' => $lname,
				'count' => (int) $cnt,
				'flag' => self::getLandFlagUnicode($lname),
				'flag_url' => self::getLandFlagImgUrl($isoTop),
				'iso2' => $isoTop,
			);
			if (++$i >= 3) {
				break;
			}
		}
		$myClubNames = array();
		foreach ($enrichedRows as $row) {
			if (empty($row['my_clubs']) || !is_array($row['my_clubs'])) {
				continue;
			}
			foreach ($row['my_clubs'] as $c) {
				$n = trim((string) ($c['name'] ?? ''));
				if ($n !== '') {
					$myClubNames[$n] = true;
				}
			}
		}
		return array(
			'country_count' => count($lands),
			'league_count' => count($enrichedRows),
			'top_nations' => $topLands,
			'my_leagues_count' => count($myLeagueKeys),
			'my_club_names' => array_keys($myClubNames),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $enrichedRows
	 * @return array<int,array<string,mixed>>
	 */
	public static function pickShowcaseLeagues(array $enrichedRows, $limit = 5) {
		$limit = (int) $limit;
		if ($limit < 1) {
			$limit = 5;
		}
		$copy = $enrichedRows;
		usort($copy, function ($a, $b) {
			$sa = (int) ($a['showcase_score'] ?? 0);
			$sb = (int) ($b['showcase_score'] ?? 0);
			if ($sa !== $sb) {
				return $sb - $sa;
			}
			$la = (int) ($a['level'] ?? 99);
			$lb = (int) ($b['level'] ?? 99);
			if ($la !== $lb) {
				return $la - $lb;
			}
			return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
		});
		return array_slice($copy, 0, $limit);
	}

	/**
	 * Ligaspiel-Snapshot für Kopfzeile (Spieltag / Fortschritt).
	 *
	 * @return array<string,int>
	 */
	public static function getLeagueSeasonMatchProgress(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1) {
			return array('total' => 0, 'played' => 0, 'last_matchday' => 0);
		}
		$sql = 'SELECT COUNT(*) AS total,'
			. ' SUM(CASE WHEN simulated = \'1\' THEN 1 ELSE 0 END) AS played,'
			. ' MAX(CASE WHEN simulated = \'1\' THEN youth_spieltag ELSE NULL END) AS last_md'
			. ' FROM youthmatch WHERE youth_league_match = 1 AND youth_league_id = ' . $leagueId
			. ' AND youth_saison_id = ' . $seasonId;
		$res = @$db->connection->query($sql);
		if (!$res) {
			return array('total' => 0, 'played' => 0, 'last_matchday' => 0);
		}
		$row = $res->fetch_assoc();
		$res->free();
		return array(
			'total' => (int) ($row['total'] ?? 0),
			'played' => (int) ($row['played'] ?? 0),
			'last_matchday' => (int) ($row['last_md'] ?? 0),
		);
	}

	/**
	 * Anzeigename der Profi-Saison (youth_saison_id entspricht meist saison.id).
	 */
	public static function getSaisonDisplayLabel(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1 || !$db) {
			return '';
		}
		$r = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $r->fetch_array();
		$r->free();
		$n = trim((string) ($row['name'] ?? ''));
		return $n !== '' ? $n : ('S' . $seasonId);
	}

	/**
	 * Höchster geplanter Spieltag in der Liga-Saison.
	 */
	public static function getYouthLeagueMaxMatchday(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1 || !isset($db->connection)) {
			return 0;
		}
		$sql = 'SELECT COALESCE(MAX(youth_spieltag), 0) AS mx FROM `youthmatch` WHERE youth_league_match = 1'
			. ' AND youth_league_id = ' . $leagueId . ' AND youth_saison_id = ' . $seasonId;
		$res = @$db->connection->query($sql);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return (int) ($row['mx'] ?? 0);
	}

	/**
	 * Marktwert in lesbarer Form (de-Locale).
	 */
	public static function formatYouthMarktwertShort($marktwert) {
		$mw = (int) $marktwert;
		if ($mw >= 1000000) {
			return number_format($mw / 1000000, 2, ',', '.') . ' Mio. €';
		}
		if ($mw >= 1000) {
			return number_format($mw / 1000, 0, ',', '.') . 'k €';
		}
		return number_format($mw, 0, ',', '.') . ' €';
	}

	/**
	 * Jugend-Kader-Kennzahlen je Verein (team_id = verein.id).
	 *
	 * @param array<int,int> $teamIds
	 * @return array<int,array<string,int|float>>
	 */
	public static function getYouthSquadAggregatesByTeamIds(DbConnection $db, array $teamIds) {
		$out = array();
		if (!$db || !isset($db->connection)) {
			return $out;
		}
		$ids = array();
		foreach ($teamIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = true;
			}
		}
		$list = array_keys($ids);
		if (!count($list)) {
			return $out;
		}
		$sql = 'SELECT team_id,'
			. ' SUM(CASE WHEN potenzial >= 88 THEN 1 ELSE 0 END) AS wonder,'
			. ' SUM(CASE WHEN potenzial >= 76 AND potenzial < 88 AND (potenzial - IFNULL(strength,0)) >= 8 THEN 1 ELSE 0 END) AS prospect,'
			. ' SUM(CASE WHEN IFNULL(strength,0) >= 74 THEN 1 ELSE 0 END) AS strong_youth,'
			. ' SUM(IFNULL(marktwert,0)) AS squad_mv,'
			. ' AVG(IFNULL(age, 17)) AS avg_age,'
			. ' AVG(IFNULL(strength,0)) AS avg_strength,'
			. ' MAX(IFNULL(st_goals,0)) AS max_st_goals'
			. ' FROM `youthplayer` WHERE team_id IN (' . implode(',', $list) . ') GROUP BY team_id';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $out;
		}
		while ($row = $res->fetch_assoc()) {
			$tid = (int) ($row['team_id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$w = (int) ($row['wonder'] ?? 0);
			$p = (int) ($row['prospect'] ?? 0);
			$highlight = min(9, $w + $p);
			$out[$tid] = array(
				'wonder' => $w,
				'prospect' => $p,
				'strong_youth' => (int) ($row['strong_youth'] ?? 0),
				'squad_mv' => (int) ($row['squad_mv'] ?? 0),
				'avg_age' => round((float) ($row['avg_age'] ?? 17), 1),
				'avg_strength' => round((float) ($row['avg_strength'] ?? 0), 1),
				'max_st_goals' => (int) ($row['max_st_goals'] ?? 0),
				'talent_highlight' => $highlight,
			);
		}
		$res->free();
		return $out;
	}

	/**
	 * Bester Jugendspieler pro Verein (Potenzial, dann Stärke).
	 *
	 * @param array<int,int> $teamIds
	 * @return array<int,array<string,mixed>>
	 */
	public static function getYouthTopPlayerByTeamIds(DbConnection $db, array $teamIds) {
		$out = array();
		if (!$db || !isset($db->connection)) {
			return $out;
		}
		$ids = array();
		foreach ($teamIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = true;
			}
		}
		$list = array_keys($ids);
		if (!count($list)) {
			return $out;
		}
		$sql = 'SELECT id, team_id, firstname, lastname, strength, potenzial, marktwert, st_goals'
			. ' FROM `youthplayer` WHERE team_id IN (' . implode(',', $list) . ')'
			. ' ORDER BY team_id ASC, potenzial DESC, strength DESC, id ASC';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $out;
		}
		while ($row = $res->fetch_assoc()) {
			$tid = (int) ($row['team_id'] ?? 0);
			if ($tid > 0 && !isset($out[$tid])) {
				$out[$tid] = $row;
			}
		}
		$res->free();
		return $out;
	}

	/**
	 * Tabellenmarkierungen für eine Jugendliga (eigene Tabelle, kein Profi-`liga`-Bezug).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getYouthLeagueTableMarkers(DbConnection $db, $youthLeagueId, ?int $teamCount=null) {
		$markers = array();
		$youthLeagueId = (int) $youthLeagueId;
		if ($youthLeagueId < 1 || !$db || !isset($db->connection)) {
			return $markers;
		}
		self::ensureSchema($db);
        $managed=RmdYouthCompetitionPlan::ready($db)
            ?(RmdSpotlightService::query($db,'SELECT level,rmd_capacity,promote_up_count,relegate_down_count FROM youth_league WHERE id=? AND rmd_code IS NOT NULL',[$youthLeagueId])[0]??null)
            :null;
        $res = $db->querySelect(
			'id,bezeichnung,farbe,platz_von,platz_bis',
			self::T_TABLE_MARKER,
			'youth_league_id = %d ORDER BY platz_von ASC, id ASC',
			$youthLeagueId
		);
		if ($res) {
			while ($m = $res->fetch_array()) {
				$label = function_exists('mb_strtolower') ? mb_strtolower((string) ($m['bezeichnung'] ?? ''), 'UTF-8') : strtolower((string) ($m['bezeichnung'] ?? ''));
                if ($managed) {
                    $size=$teamCount??(int)$managed['rmd_capacity'];
                    if (str_contains($label,'abstieg')) {
                        $slots=min((int)$managed['relegate_down_count'],max(0,$size-1));
                        if (!$slots) continue;
                        $m['platz_von']=$size-$slots+1;
                        $m['platz_bis']=$size;
                        $m['farbe']='#EF4444';
                    } elseif (str_contains($label,'aufstieg')) {
                        $slots=min((int)$managed['promote_up_count'],max(0,$size-1));
                        if (!$slots) continue;
                        $m['platz_bis']=$slots;
                        $m['farbe']='#22C55E';
                    } elseif (str_contains($label,'meister')) $m['farbe']='#2563EB';
                    elseif (preg_match('/champions|europa|international|youth league/',$label)) continue;
                    $markers[]=$m;
                    continue;
                }
				if (strpos($label, 'abstieg') !== false) {
					$m['farbe'] = '#EF4444';
				} elseif (strpos($label, 'meister') !== false || strpos($label, 'aufstieg') !== false) {
					$m['farbe'] = '#D4AF37';
					if (strpos($label, 'aufstieg') !== false && strpos($label, 'meister') === false) {
						$m['farbe'] = '#22C55E';
					}
				} elseif (strpos($label, 'champions') !== false || strpos($label, 'cl') !== false) {
					$m['farbe'] = '#2563EB';
				} elseif (strpos($label, 'europa') !== false) {
					$m['farbe'] = '#F59E0B';
				}
				$markers[] = $m;
			}
			$res->free();
		}
		return $markers;
	}

	/**
	 * Legende: nur Markierungen, die mindestens einen aktuellen Tabellenplatz treffen.
	 *
	 * @param array<int,array<string,mixed>> $markers
	 * @param array<int,array<string,mixed>> $standingsRows
	 * @return array<int,array<string,mixed>>
	 */
	public static function buildYouthLeagueTableLegendRows(array $markers, array $standingsRows) {
		$out = array();
		if (!count($markers) || !count($standingsRows)) {
			return $out;
		}
		$seen = array();
		foreach ($standingsRows as $r) {
			$rank = (int) ($r['rank'] ?? 0);
			if ($rank < 1) {
				continue;
			}
			foreach ($markers as $m) {
				$mid = (int) ($m['id'] ?? 0);
				$from = (int) ($m['platz_von'] ?? 0);
				$to = (int) ($m['platz_bis'] ?? 0);
				if ($mid < 1 || $from < 1 || $to < 1 || $rank < $from || $rank > $to) {
					continue;
				}
				if (!isset($seen[$mid])) {
					$seen[$mid] = true;
					$out[] = array(
						'id' => $mid,
						'farbe' => (string) ($m['farbe'] ?? '#ccc'),
						'bezeichnung' => (string) ($m['bezeichnung'] ?? ''),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Jugendspieler je Verein für das Tabellen-Popup: **nur** die, die in die Stern-Zählung einfließen
	 * (gleiche Regeln wie wonder/prospect in getYouthSquadAggregatesByTeamIds).
	 *
	 * @param array<int,int> $teamIds
	 * @param int $maxPerTeam
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public static function getYouthLeagueTalentListsByTeamIds(DbConnection $db, array $teamIds, $maxPerTeam = 10) {
		$out = array();
		$maxPerTeam = max(1, min(20, (int) $maxPerTeam));
		if (!$db || !isset($db->connection)) {
			return $out;
		}
		$ids = array();
		foreach ($teamIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = true;
			}
		}
		$list = array_keys($ids);
		if (!count($list)) {
			return $out;
		}
		$hiSql = '(IFNULL(potenzial,0) >= 88 OR (IFNULL(potenzial,0) >= 76 AND IFNULL(potenzial,0) < 88 AND (IFNULL(potenzial,0) - IFNULL(strength,0)) >= 8))';
		$sql = 'SELECT id, team_id, firstname, lastname, strength, potenzial'
			. ' FROM `youthplayer` WHERE team_id IN (' . implode(',', $list) . ') AND ' . $hiSql
			. ' ORDER BY team_id ASC, (IFNULL(potenzial,0) >= 88) DESC,'
			. ' (IFNULL(potenzial,0) - IFNULL(strength,0)) DESC, potenzial DESC, strength DESC, id ASC';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $out;
		}
		while ($row = $res->fetch_assoc()) {
			$tid = (int) ($row['team_id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			if (!isset($out[$tid])) {
				$out[$tid] = array();
			}
			if (count($out[$tid]) >= $maxPerTeam) {
				continue;
			}
			$out[$tid][] = $row;
		}
		$res->free();
		return $out;
	}

	/**
	 * User-Nicknames der Vereinsmanager (Trainer-Anzeige).
	 *
	 * @param array<int,int> $teamIds
	 * @return array<int,string>
	 */
	public static function getVereinUserNicknamesByIds(DbConnection $db, array $teamIds) {
		$out = array();
		if (!$db || !isset($db->connection)) {
			return $out;
		}
		$ids = array();
		foreach ($teamIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = true;
			}
		}
		$list = array_keys($ids);
		if (!count($list)) {
			return $out;
		}
		$sql = 'SELECT V.id AS vid, U.nick AS nick FROM `verein` AS V'
			. ' LEFT JOIN `user` AS U ON U.id = V.user_id'
			. ' WHERE V.id IN (' . implode(',', $list) . ')';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $out;
		}
		while ($row = $res->fetch_assoc()) {
			$vid = (int) ($row['vid'] ?? 0);
			$nick = trim((string) ($row['nick'] ?? ''));
			if ($vid > 0 && $nick !== '') {
				$out[$vid] = $nick;
			}
		}
		$res->free();
		return $out;
	}

	/**
	 * Top-Talent der Liga (Mitgliedschaft-Saison).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function getYouthLeagueSpotlightTopPlayer(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1 || !isset($db->connection)) {
			return null;
		}
		$sql = 'SELECT Y.id, Y.firstname, Y.lastname, Y.strength, Y.potenzial, Y.marktwert, Y.team_id,'
			. ' V.name AS club_name, V.bild AS club_bild'
			. ' FROM `youthplayer` AS Y'
			. ' INNER JOIN `' . self::T_MEMBERSHIP . "` AS M ON M.verein_id = Y.team_id AND M.youth_league_id = {$leagueId} AND M.saison_id = {$seasonId}"
			. ' INNER JOIN `verein` AS V ON V.id = Y.team_id'
			. ' ORDER BY Y.potenzial DESC, Y.strength DESC, Y.marktwert DESC, Y.id ASC LIMIT 1';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return null;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return $row ?: null;
	}

	/**
	 * Bester Ligatorschütze aus gewerteten Ligaspielen (youthmatch_player).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function getYouthLeagueSpotlightTopScorer(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		if ($leagueId < 1 || $seasonId < 1 || !isset($db->connection)) {
			return null;
		}
		$sql = 'SELECT P.player_id, SUM(P.goals) AS tg,'
			. ' MAX(YP.firstname) AS firstname, MAX(YP.lastname) AS lastname,'
			. ' MAX(V.id) AS club_id, MAX(V.name) AS club_name, MAX(V.bild) AS club_bild'
			. ' FROM `youthmatch_player` AS P'
			. ' INNER JOIN `youthmatch` AS M ON M.id = P.match_id'
			. ' INNER JOIN `youthplayer` AS YP ON YP.id = P.player_id'
			. ' INNER JOIN `verein` AS V ON V.id = YP.team_id'
			. " WHERE M.youth_league_match = '1' AND M.youth_league_id = {$leagueId} AND M.youth_saison_id = {$seasonId}"
			. " AND M.simulated = '1'"
			. ' GROUP BY P.player_id HAVING tg > 0 ORDER BY tg DESC LIMIT 1';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return null;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return $row ?: null;
	}

	/**
	 * Ligaweite Ø Stärke / Gesamt-Marktwert (Kader aller Mitgliedsvereine).
	 *
	 * @return array{avg_strength:float,total_mv:int,player_count:int}
	 */
	public static function getYouthLeagueSquadTotals(DbConnection $db, $leagueId, $seasonId) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$ret = array('avg_strength' => 0.0, 'total_mv' => 0, 'player_count' => 0);
		if ($leagueId < 1 || $seasonId < 1 || !isset($db->connection)) {
			return $ret;
		}
		$sql = 'SELECT AVG(IFNULL(Y.strength,0)) AS avs, SUM(IFNULL(Y.marktwert,0)) AS tmv, COUNT(*) AS pc'
			. ' FROM `youthplayer` AS Y'
			. " INNER JOIN `" . self::T_MEMBERSHIP . "` AS M ON M.verein_id = Y.team_id AND M.youth_league_id = {$leagueId} AND M.saison_id = {$seasonId}";
		$res = @$db->connection->query($sql);
		if ($res && ($row = $res->fetch_assoc())) {
			$ret['avg_strength'] = round((float) ($row['avs'] ?? 0), 1);
			$ret['total_mv'] = (int) ($row['tmv'] ?? 0);
			$ret['player_count'] = (int) ($row['pc'] ?? 0);
			$res->free();
		}
		return $ret;
	}

	/**
	 * Tabellenzeilen-Zonenklasse aus Markierungen (Farbe/Bezeichnung).
	 *
	 * @param array<int,array<string,mixed>> $markers
	 */
	public static function getYouthTableRowZoneClass($rank, array $markers, $leagueLevel) {
		$rank = (int) $rank;
		$leagueLevel = (int) $leagueLevel;
		foreach ($markers as $m) {
			$from = (int) ($m['platz_von'] ?? 0);
			$to = (int) ($m['platz_bis'] ?? 0);
			if ($from > 0 && $to > 0 && $rank >= $from && $rank <= $to) {
				$b = function_exists('mb_strtolower') ? mb_strtolower(trim((string) ($m['bezeichnung'] ?? '')), 'UTF-8') : strtolower(trim((string) ($m['bezeichnung'] ?? '')));
				if (strpos($b, 'abstieg') !== false) {
					return 'yl-zone-releg';
				}
				if (strpos($b, 'meister') !== false || strpos($b, 'meisterschaft') !== false || strpos($b, 'aufstieg') !== false) {
					return str_contains($b,'aufstieg')?'yl-zone-promo':'yl-zone-champ';
				}
				if (strpos($b, 'international') !== false || strpos($b, 'champions') !== false || strpos($b, 'europa') !== false || strpos($b, 'europ') !== false) {
					return 'yl-zone-intl';
				}
				return 'yl-zone-marker';
			}
		}
		if ($rank === 1) {
			return 'yl-zone-first';
		}
		if ($rank <= 3) {
			return 'yl-zone-podium';
		}
		if ($leagueLevel >= 2 && $rank <= 3) {
			return 'yl-zone-promo';
		}
		return '';
	}

	/**
	 * Tabellenzeilen für Jugendliga-Präsentation anreichern (Form, Talente, Trainer, Zonen).
	 *
	 * @param array<int,array<string,mixed>> $standingsRows
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichYouthLeagueStandingsForPresentation(DbConnection $db, $leagueId, $seasonId, array $standingsRows, array $markers, $leagueLevel) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$teamIds = array();
		foreach ($standingsRows as $r) {
			$tid = (int) ($r['verein_id'] ?? 0);
			if ($tid > 0) {
				$teamIds[] = $tid;
			}
		}
		$agg = self::getYouthSquadAggregatesByTeamIds($db, $teamIds);
		$nicks = self::getVereinUserNicknamesByIds($db, $teamIds);
		$topPl = self::getYouthTopPlayerByTeamIds($db, $teamIds);
		$talentLists = self::getYouthLeagueTalentListsByTeamIds($db, $teamIds, 10);
		foreach ($standingsRows as &$r) {
			$tid = (int) ($r['verein_id'] ?? 0);
			$a = isset($agg[$tid]) ? $agg[$tid] : array(
				'wonder' => 0, 'prospect' => 0, 'strong_youth' => 0, 'squad_mv' => 0,
				'avg_age' => 0.0, 'avg_strength' => 0.0, 'max_st_goals' => 0, 'talent_highlight' => 0,
			);
			$r['trainer_nick'] = isset($nicks[$tid]) ? $nicks[$tid] : '';
			$r['talent_wonder'] = (int) ($a['wonder'] ?? 0);
			$r['talent_prospect'] = (int) ($a['prospect'] ?? 0);
			$r['talent_highlight'] = (int) ($a['talent_highlight'] ?? 0);
			$r['squad_marktwert'] = (int) ($a['squad_mv'] ?? 0);
			$r['squad_marktwert_fmt'] = self::formatYouthMarktwertShort($r['squad_marktwert']);
			$r['top_youth_player'] = isset($topPl[$tid]) ? $topPl[$tid] : null;
			$r['talent_list'] = isset($talentLists[$tid]) ? $talentLists[$tid] : array();
			if (class_exists('YouthMatchesDataService')) {
				$r['form_letters'] = YouthMatchesDataService::getLastFiveYouthLeagueFormLetters($db, $tid, $seasonId, $leagueId);
				$r['form_entries'] = YouthMatchesDataService::getLastFiveYouthLeagueFormEntries($db, $tid, $seasonId, $leagueId);
			} else {
				$r['form_letters'] = array();
				$r['form_entries'] = array();
			}
			$r['row_zone'] = self::getYouthTableRowZoneClass((int) ($r['rank'] ?? 0), $markers, (int) $leagueLevel);
			$r['marker_label'] = '';
			$r['marker_tag'] = '';
			foreach ($markers as $m) {
				$from = (int) ($m['platz_von'] ?? 0);
				$to = (int) ($m['platz_bis'] ?? 0);
				if ($from < 1 || $to < $from || (int) ($r['rank'] ?? 0) < $from || (int) ($r['rank'] ?? 0) > $to) {
					continue;
				}
				$r['marker_label'] = (string) ($m['bezeichnung'] ?? '');
				$r['marker_tag'] = $r['row_zone'] === 'yl-zone-champ' || $r['row_zone'] === 'yl-zone-first' ? 'M' : ($r['row_zone'] === 'yl-zone-releg' ? 'AB' : ($r['row_zone'] === 'yl-zone-promo' ? 'AUF' : ''));
				break;
			}
		}
		unset($r);
		return $standingsRows;
	}

	/**
	 * Kennzahlen für Spotlight-Karten (beste Offensive/Defensive, formstärkstes Team).
	 *
	 * @param array<int,array<string,mixed>> $standingsRows bereits sortierte Tabelle
	 * @return array<string,mixed>
	 */
	public static function buildYouthLeagueTableSpotlights(DbConnection $db, $leagueId, $seasonId, array $standingsRows) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$bestOff = null;
		$bestDef = null;
		$bestFormTeam = null;
		$maxFormScore = -1;
		foreach ($standingsRows as $r) {
			$played = (int) ($r['played'] ?? 0);
			$gf = (int) ($r['goals_for'] ?? 0);
			$ga = (int) ($r['goals_against'] ?? 0);
			if ($played > 0) {
				if ($bestOff === null || $gf > (int) ($bestOff['goals_for'] ?? -1)) {
					$bestOff = $r;
				}
				if ($bestDef === null || $ga < (int) ($bestDef['goals_against'] ?? 99999)) {
					$bestDef = $r;
				}
			}
			$letters = isset($r['form_letters']) && is_array($r['form_letters']) ? $r['form_letters'] : array();
			$fs = 0;
			foreach ($letters as $L) {
				if ($L === 'W') {
					$fs += 3;
				} elseif ($L === 'D') {
					$fs += 1;
				}
			}
			if ($fs > $maxFormScore) {
				$maxFormScore = $fs;
				$bestFormTeam = $r;
			}
		}
		return array(
			'top_player' => self::getYouthLeagueSpotlightTopPlayer($db, $leagueId, $seasonId),
			'top_scorer' => self::getYouthLeagueSpotlightTopScorer($db, $leagueId, $seasonId),
			'best_offense_row' => $bestOff,
			'best_defense_row' => $bestDef,
			'best_form_row' => $bestFormTeam,
		);
	}
}
