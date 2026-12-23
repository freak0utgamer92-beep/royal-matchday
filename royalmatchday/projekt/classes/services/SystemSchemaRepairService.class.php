<?php
/**
 * Idempotent repair of optional tables and upgrade columns reported by System Diagnostics.
 */
class SystemSchemaRepairService {

	public static function repair(DbConnection $db) {
		$results = array();
		$services = array(
			'ScoutingWatchlistDataService' => 'classes/services/ScoutingWatchlistDataService.class.php',
			'CompetitionAutoNewsService' => 'classes/services/CompetitionAutoNewsService.class.php',
			'LeagueCentralNewsService' => 'classes/services/LeagueCentralNewsService.class.php',
			'ClubRelationsService' => 'classes/services/ClubRelationsService.class.php',
			'FanEcosystemService' => 'classes/services/FanEcosystemService.class.php',
			'FanForumService' => 'classes/services/FanForumService.class.php',
			'YouthMatchesDataService' => 'classes/services/YouthMatchesDataService.class.php',
		);

		foreach ($services as $class => $relativeFile) {
			self::loadClass($class, $relativeFile);
		}

		self::runEnsure($results, 'Scouting-Beobachtungsliste', 'ScoutingWatchlistDataService', 'ensureSchema', $db, array('scouting_watchlist'));
		self::runEnsure($results, 'Automatische Wettbewerbsnews', 'CompetitionAutoNewsService', 'ensureSchema', $db, array('competition_auto_news_cfg', 'competition_auto_news_log'));
		self::runEnsure($results, 'Liga-Systemnews', 'LeagueCentralNewsService', 'ensureSchema', $db, array('league_system_news'));
		self::runEnsure($results, 'Vereinsbeziehungen', 'ClubRelationsService', 'ensureSchema', $db, array('club_relation'));
		self::runEnsure($results, 'Fanprofile', 'FanEcosystemService', 'ensureSchema', $db, array('club_fan_profile'));
		self::ensureFanProfileBaseline($db, $results);
		self::runEnsure($results, 'Fanforum', 'FanForumService', 'ensureSchema', $db, array('fanforum_post'), array('fanforum_post.content'));
		self::runEnsure(
			$results,
			'Erweiterte Jugendspiel-Statistiken',
			'YouthMatchesDataService',
			'ensureYouthMatchPlayerExtendedStatsSchema',
			$db,
			array('youthmatch_player'),
			array('youthmatch_player.performance_score')
		);

		self::ensureColumn(
			$db,
			$results,
			'spieler',
			'transfermarkt_player_id',
			'INT(11) NOT NULL DEFAULT 0',
			'Transfermarkt-Spieler-ID'
		);

		return $results;
	}

	public static function repairSponsorPools(DbConnection $db) {
		$results = array();
		self::loadClass('SponsorsDataService', 'classes/services/SponsorsDataService.class.php');
		self::loadClass('StadiumSponsoringDataService', 'classes/services/StadiumSponsoringDataService.class.php');

		try {
			if (!class_exists('SponsorsDataService', false)) {
				throw new RuntimeException('SponsorsDataService fehlt.');
			}
			SponsorsDataService::ensureSchema($db);
			$leagueResult = $db->querySelect(
				'DISTINCT liga_id',
				'verein',
				"status = '1' AND nationalteam = '0' AND liga_id > 0",
				array(),
				0
			);
			$leagueCount = 0;
			$created = 0;
			while ($league = $leagueResult->fetch_array()) {
				$leagueId = (int) ($league['liga_id'] ?? 0);
				if ($leagueId < 1) {
					continue;
				}
				$leagueCount++;
				$created += (int) SponsorsDataService::generateSponsorPoolForLeague($db, $leagueId);
			}
			$leagueResult->free();
			$mainCount = self::countRows(
				$db,
				'sponsor',
				"sponsor_type = 'main'"
			);
			if ($mainCount < 1) {
				throw new RuntimeException('Es konnten keine Hauptsponsoren angelegt werden. Bitte Liga- und Vereinseinträge prüfen.');
			}
			$results[] = array(
				'level' => 'success',
				'message' => 'Hauptsponsor-Pools geprüft: ' . $leagueCount . ' aktive Liga(n), '
					. $created . ' Datensätze neu angelegt, ' . $mainCount . ' Hauptsponsoren verfügbar.'
			);
		} catch (Throwable $e) {
			$results[] = array('level' => 'danger', 'message' => 'Hauptsponsor-Pools: ' . $e->getMessage());
		}

		try {
			if (!class_exists('StadiumSponsoringDataService', false)) {
				throw new RuntimeException('StadiumSponsoringDataService fehlt.');
			}
			StadiumSponsoringDataService::ensureSchema($db);
			StadiumSponsoringDataService::ensureDefaultSponsorPool($db);
			$namingCount = self::countRows($db, 'stadium_sponsor', "sponsor_type = 'naming' AND active = 1");
			$adsCount = self::countRows($db, 'stadium_sponsor', "sponsor_type = 'ads' AND active = 1");
			if ($namingCount < 1 || $adsCount < 1) {
				throw new RuntimeException('Der Standardpool blieb unvollständig (Naming: '
					. $namingCount . ', Banden: ' . $adsCount . ').');
			}
			$results[] = array(
				'level' => 'success',
				'message' => 'Stadion-Sponsor-Pool geprüft: ' . $namingCount
					. ' Naming- und ' . $adsCount . ' Banden-Sponsoren verfügbar.'
			);
		} catch (Throwable $e) {
			$results[] = array('level' => 'danger', 'message' => 'Stadion-Sponsor-Pool: ' . $e->getMessage());
		}

		return $results;
	}

	private static function loadClass($class, $relativeFile) {
		if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false)) {
			return;
		}
		$normalizedFile = str_replace('\\', '/', $relativeFile);
		if (strpos($normalizedFile, 'classes/domain/') === 0 && $class !== 'DomainEntity') {
			self::loadClass('DomainEntity', 'classes/domain/DomainEntity.class.php');
		}
		$dependencies = array(
			'TransferDomain' => array(
				array('TransferStatus', 'classes/constants/TransferStatus.class.php'),
				array('PlayerDomain', 'classes/domain/PlayerDomain.class.php'),
				array('ClubDomain', 'classes/domain/ClubDomain.class.php'),
				array('SquadDomain', 'classes/domain/SquadDomain.class.php'),
				array('FinanceTransactionDomain', 'classes/domain/FinanceTransactionDomain.class.php'),
				array('FinanceTransactionType', 'classes/constants/FinanceTransactionType.class.php')
			),
			'TransferProcessService' => array(
				array('TransferStatus', 'classes/constants/TransferStatus.class.php'),
				array('TransferDomain', 'classes/domain/TransferDomain.class.php')
			)
		);
		if (isset($dependencies[$class])) {
			foreach ($dependencies[$class] as $dependency) {
				self::loadClass($dependency[0], $dependency[1]);
			}
		}
		if (strpos($normalizedFile, 'classes/converters/') === 0
				&& !interface_exists('IConverter', false)) {
			$interfacePath = rtrim(BASE_FOLDER, '/\\') . '/classes/converters/IConverter.class.php';
			if (is_file($interfacePath)) {
				require_once $interfacePath;
			}
		}
		$path = rtrim(BASE_FOLDER, '/\\') . '/' . $relativeFile;
		if (is_file($path)) {
			require_once $path;
		}
	}

	private static function runEnsure(
		array &$results,
		$label,
		$class,
		$method,
		DbConnection $db,
		array $expectedTables = array(),
		array $expectedColumns = array()
	) {
		try {
			if (!class_exists($class, false) || !is_callable(array($class, $method))) {
				throw new RuntimeException('Benötigte Reparaturklasse fehlt: ' . $class);
			}
			call_user_func(array($class, $method), $db);
			foreach ($expectedTables as $table) {
				if (!self::tableExists($db, $table)) {
					throw new RuntimeException('Tabelle ' . $table . ' konnte nicht angelegt werden.');
				}
			}
			foreach ($expectedColumns as $reference) {
				$parts = explode('.', $reference, 2);
				if (count($parts) !== 2 || !self::columnExists($db, $parts[0], $parts[1])) {
					throw new RuntimeException('Spalte ' . $reference . ' konnte nicht angelegt werden.');
				}
			}
			$results[] = array('level' => 'success', 'message' => $label . ' geprüft/repariert.');
		} catch (Throwable $e) {
			$results[] = array('level' => 'danger', 'message' => $label . ': ' . $e->getMessage());
		}
	}

	private static function ensureColumn(DbConnection $db, array &$results, $table, $column, $definition, $label) {
		try {
			$tableEsc = $db->connection->real_escape_string($table);
			$columnEsc = $db->connection->real_escape_string($column);
			$tableResult = $db->connection->query("SHOW TABLES LIKE '" . $tableEsc . "'");
			$tableExists = $tableResult && (int) $tableResult->num_rows > 0;
			if ($tableResult) {
				$tableResult->free();
			}
			if (!$tableExists) {
				throw new RuntimeException('Tabelle ' . $table . ' fehlt.');
			}
			$columnResult = $db->connection->query(
				"SHOW COLUMNS FROM `" . $table . "` LIKE '" . $columnEsc . "'"
			);
			$exists = $columnResult && (int) $columnResult->num_rows > 0;
			if ($columnResult) {
				$columnResult->free();
			}
			if (!$exists) {
				$db->executeQuery(
					"ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition
				);
			}
			if (!self::columnExists($db, $table, $column)) {
				throw new RuntimeException('Spalte konnte nicht angelegt werden.');
			}
			$results[] = array('level' => 'success', 'message' => $label . ' geprüft/repariert.');
		} catch (Throwable $e) {
			$results[] = array('level' => 'danger', 'message' => $label . ': ' . $e->getMessage());
		}
	}

	private static function ensureFanProfileBaseline(DbConnection $db, array &$results) {
		try {
			if (self::tableExists($db, 'club_fan_profile')) {
				return;
			}
			$db->executeQuery(
				"CREATE TABLE IF NOT EXISTS `club_fan_profile` (
					`club_id` int(10) NOT NULL,
					`fans_total` int(11) NOT NULL DEFAULT 0,
					`fan_mood` tinyint(3) NOT NULL DEFAULT 70,
					`hardcore_pct` decimal(5,2) NOT NULL DEFAULT 15.00,
					`core_pct` decimal(5,2) NOT NULL DEFAULT 35.00,
					`family_pct` decimal(5,2) NOT NULL DEFAULT 20.00,
					`fairweather_pct` decimal(5,2) NOT NULL DEFAULT 15.00,
					`casual_pct` decimal(5,2) NOT NULL DEFAULT 10.00,
					`corporate_pct` decimal(5,2) NOT NULL DEFAULT 5.00,
					`last_growth_pct` decimal(6,3) NOT NULL DEFAULT 0.000,
					`updated_ts` int(11) NOT NULL DEFAULT 0,
					PRIMARY KEY (`club_id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
			);
			if (!self::tableExists($db, 'club_fan_profile')) {
				throw new RuntimeException('Tabelle club_fan_profile konnte auch per Baseline nicht angelegt werden.');
			}
			$results[] = array('level' => 'success', 'message' => 'Fanprofil-Basistabelle direkt angelegt.');
		} catch (Throwable $e) {
			$results[] = array('level' => 'danger', 'message' => 'Fanprofil-Basistabelle: ' . $e->getMessage());
		}
	}

	private static function tableExists(DbConnection $db, $table) {
		$escaped = $db->connection->real_escape_string((string) $table);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		if (!self::tableExists($db, $table)) {
			return false;
		}
		$escaped = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query(
			"SHOW COLUMNS FROM `" . $table . "` LIKE '" . $escaped . "'"
		);
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		return $exists;
	}

	private static function countRows(DbConnection $db, $table, $where) {
		$result = $db->querySelect('COUNT(*) AS hits', $table, $where, array(), 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return (int) ($row['hits'] ?? 0);
	}
}
