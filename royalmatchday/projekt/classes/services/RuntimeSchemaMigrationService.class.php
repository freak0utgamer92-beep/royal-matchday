<?php

/**
 * Einmalige Übernahme der verbliebenen Legacy-Schema-Installer.
 *
 * Die Installer bleiben für bestehende Installationen als Migrationsquelle
 * erhalten, dürfen nach Migration 202607280017 aber in keinem normalen
 * Request, Job oder Simulationslauf mehr DDL ausführen.
 */
class RuntimeSchemaMigrationService {

	public static function migrateKnownSchemas(DbConnection $db) {
		$files = self::schemaFiles();
		$executed = array();
		$failed = array();

		$driver = new mysqli_driver();
		$previousReportMode = $driver->report_mode;
		mysqli_report(MYSQLI_REPORT_OFF);
		try {
			foreach ($files as $relativeFile) {
				$absolute = BASE_FOLDER . '/' . $relativeFile;
				$source = @file_get_contents($absolute);
				if (!is_string($source)) {
					$failed[] = $relativeFile . ': Datei nicht lesbar';
					continue;
				}
				$className = self::classNameFromSource($source);
				if ($className === '') {
					continue;
				}
				try {
					self::loadDependenciesForFile($relativeFile, $source, $className);
					require_once $absolute;
					if (!class_exists($className, false)) {
						$failed[] = $relativeFile . ': Klasse ' . $className . ' fehlt';
						continue;
					}
					$reflection = new ReflectionClass($className);
					foreach (self::schemaMethods($reflection) as $method) {
						if (!$method->isPublic()) {
							$method->setAccessible(true);
						}
						$method->invoke(null, $db);
						$executed[] = $className . '::' . $method->getName();
					}
				} catch (Throwable $e) {
					$failed[] = $className . ': ' . $e->getMessage();
				}
			}
			if (class_exists('LeagueDataService')) {
				LeagueDataService::ensureLeagueLogoColumn($db, 'liga');
				LeagueDataService::ensureLeagueStructureColumns($db, 'liga');
				$executed[] = 'LeagueDataService::ensureLeagueColumns(liga)';
			}
			self::migrateDirectLegacyStructures($db);
			$executed[] = __CLASS__ . '::migrateDirectLegacyStructures';
		} finally {
			mysqli_report($previousReportMode);
		}

		if (count($failed)) {
			throw new RuntimeException(
				'Legacy-Schemas konnten nicht vollständig übernommen werden: '
				. implode(' | ', array_slice($failed, 0, 12))
			);
		}
		return $executed;
	}

	public static function getGuardReport() {
		$files = self::schemaFiles();
		$guarded = array();
		$unguarded = array();
		foreach ($files as $relativeFile) {
			$source = @file_get_contents(BASE_FOLDER . '/' . $relativeFile);
			if (!is_string($source)) {
				continue;
			}
			if (strpos($source, 'DatabaseMigrationService::shouldBlockRuntimeDdl') !== false) {
				$guarded[] = $relativeFile;
			} else {
				$unguarded[] = $relativeFile;
			}
		}
		return array(
			'total' => count($files),
			'guarded' => count($guarded),
			'unguarded' => $unguarded,
		);
	}

	public static function schemaFiles() {
		// Dedicated migration classes are invoked by the versioned runner. The runtime
		// audit still checks other files, including runtime services listed in definitions.
		// This migration's definition lists its install entry file while its callback
		// calls the dedicated implementation in classes/services directly.
		$migrationFiles = array('classes/services/PlayerProfileSettingsMigration202611090002.class.php' => true);
		foreach (DatabaseMigrationService::getDefinitions() as $definition) {
			foreach ($definition['files'] ?? array() as $file) {
				$pattern = '~^classes/services/[A-Za-z][A-Za-z0-9]*Migration' . preg_quote($definition['id'], '~') . '\.class\.php$~D';
				if (preg_match($pattern, $file)) {
					$migrationFiles[$file] = true;
				}
			}
		}
		$roots = array(
			BASE_FOLDER . '/classes',
			BASE_FOLDER . '/classes/services',
			BASE_FOLDER . '/classes/converters',
			BASE_FOLDER . '/classes/actions',
			BASE_FOLDER . '/classes/jobs',
			BASE_FOLDER . '/classes/models',
			BASE_FOLDER . '/admin/pages',
		);
		$files = array();
		foreach ($roots as $root) {
			if (!is_dir($root)) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
			);
			foreach ($iterator as $file) {
				if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
					continue;
				}
				$source = @file_get_contents($file->getPathname());
				if (!is_string($source)
						|| !preg_match('/\b(CREATE\s+TABLE|ALTER\s+TABLE)\b/i', $source)) {
					continue;
				}
				$relative = str_replace('\\', '/', substr($file->getPathname(), strlen(BASE_FOLDER) + 1));
				if (isset($migrationFiles[$relative])
						|| $relative === 'classes/services/DatabaseMigrationService.class.php'
						|| $relative === 'classes/services/RuntimeSchemaMigrationService.class.php'
						|| $relative === 'classes/services/SystemSchemaRepairService.class.php'
						|| $relative === 'classes/services/GameGuideContentService.class.php'
						|| $relative === 'classes/services/ManagerEconomyService.class.php'
						|| $relative === 'classes/services/StandardMatchEventLedgerService.class.php'
						|| $relative === 'admin/pages/db-permissions-diagnostics.php'
						|| $relative === 'classes/models/HomeDashboardModel.class.php') {
					continue;
				}
				$files[] = $relative;
			}
		}
		sort($files);
		return array_values(array_unique($files));
	}

	private static function classNameFromSource($source) {
		if (preg_match('/\bclass\s+([A-Za-z_][A-Za-z0-9_]*)\b/', (string) $source, $match)) {
			return (string) $match[1];
		}
		return '';
	}

	private static function loadDependenciesForFile($relativeFile, $source, $className) {
		$normalizedFile = str_replace('\\', '/', (string) $relativeFile);
		$source = (string) $source;
		if (strpos($normalizedFile, 'classes/converters/') === 0) {
			self::requireIfExists('classes/converters/IConverter.class.php');
		}
		if (strpos($normalizedFile, 'classes/actions/') === 0 || strpos($source, 'implements IActionController') !== false) {
			self::requireIfExists('classes/actions/IActionController.class.php');
		}
		if (strpos($normalizedFile, 'classes/models/') === 0 || strpos($source, 'implements IModel') !== false) {
			self::requireIfExists('classes/models/IModel.class.php');
		}
		if (strpos($source, 'implements ISimulatorObserver') !== false) {
			self::requireIfExists('classes/ISimulatorObserver.class.php');
		}
		if (strpos($normalizedFile, 'classes/domain/') === 0 && $className !== 'DomainEntity') {
			self::requireIfExists('classes/domain/DomainEntity.class.php');
		}
		if ($className === 'TransferDomain') {
			self::requireIfExists('classes/constants/TransferStatus.class.php');
			self::requireIfExists('classes/domain/PlayerDomain.class.php');
			self::requireIfExists('classes/domain/ClubDomain.class.php');
			self::requireIfExists('classes/domain/SquadDomain.class.php');
			self::requireIfExists('classes/domain/FinanceTransactionDomain.class.php');
			self::requireIfExists('classes/constants/FinanceTransactionType.class.php');
		}
		if ($className === 'TransferProcessService') {
			self::requireIfExists('classes/constants/TransferStatus.class.php');
			self::requireIfExists('classes/domain/TransferDomain.class.php');
		}
		if ($className === 'StadiumExpansionDataService') {
			self::requireIfExists('classes/services/StadiumsDataService.class.php');
		}
		if ($className === 'YouthDevelopmentService') {
			self::requireIfExists('classes/services/YouthPlayersDataService.class.php');
		}
	}

	private static function requireIfExists($relativeFile) {
		$absolute = BASE_FOLDER . '/' . ltrim((string) $relativeFile, '/\\');
		if (is_file($absolute)) {
			require_once $absolute;
		}
	}

	private static function schemaMethods(ReflectionClass $reflection) {
		$methods = array();
		foreach ($reflection->getMethods() as $method) {
			if (!$method->isStatic()
					|| !preg_match('/(?:ensure|install|widen).*(?:schema|table|column)|(?:schema|table|column).*(?:ensure|install|widen)/i', $method->getName())) {
				continue;
			}
			if ($method->getNumberOfRequiredParameters() > 1) {
				continue;
			}
			$params = $method->getParameters();
			if (!count($params)) {
				continue;
			}
			$type = $params[0]->getType();
			if (!$type || (string) $type !== 'DbConnection') {
				continue;
			}
			$methods[] = $method;
		}
		return $methods;
	}

	private static function migrateDirectLegacyStructures(DbConnection $db) {
		$queries = array(
			"CREATE TABLE IF NOT EXISTS `_ticker_ai_config` (
				`name` varchar(100) NOT NULL,
				`wert` text,
				PRIMARY KEY (`name`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS `player_mentality` (
				`player_id` int(10) unsigned NOT NULL,
				`nerves` tinyint(3) unsigned NOT NULL DEFAULT 50,
				`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (`player_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			"CREATE TABLE IF NOT EXISTS `team_player_relation` (
				`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
				`team_id` int(10) unsigned NOT NULL,
				`player_a` int(10) unsigned NOT NULL,
				`player_b` int(10) unsigned NOT NULL,
				`relation` tinyint(2) NOT NULL DEFAULT 0,
				`strength` tinyint(3) unsigned NOT NULL DEFAULT 50,
				`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_pair` (`team_id`,`player_a`,`player_b`),
				KEY `idx_team` (`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			"CREATE TABLE IF NOT EXISTS `match_live_change_log` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`match_id` int(10) NOT NULL,
				`minute` smallint(4) NOT NULL DEFAULT 0,
				`active_home` enum('0','1') NOT NULL DEFAULT '1',
				`manager_user_id` int(10) NOT NULL DEFAULT 0,
				`offensive_before` tinyint(4) NOT NULL DEFAULT 0,
				`offensive_after` tinyint(4) NOT NULL DEFAULT 0,
				`longpasses_before` enum('0','1') NOT NULL DEFAULT '0',
				`longpasses_after` enum('0','1') NOT NULL DEFAULT '0',
				`counter_before` enum('0','1') NOT NULL DEFAULT '0',
				`counter_after` enum('0','1') NOT NULL DEFAULT '0',
				`created_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_match_live_change_lookup` (`match_id`,`active_home`,`minute`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		foreach ($queries as $sql) {
			if (!$db->connection->query($sql)) {
				throw new RuntimeException('Direkte Legacy-Struktur konnte nicht migriert werden: ' . $db->connection->error);
			}
		}
		self::ensureColumn($db, 'verein', 'no_reserve_expected', "tinyint(1) NOT NULL DEFAULT 0");
		self::ensureColumn($db, 'verein', 'no_u19_expected', "tinyint(1) NOT NULL DEFAULT 0");
		self::ensureColumn($db, 'spieler', 'strength_last_change', "smallint NOT NULL DEFAULT 0");
		self::ensureColumn($db, 'spieler', 'position_change_saison_id', "int(10) NOT NULL DEFAULT 0");
		self::ensureColumn($db, 'spieler', 'position_change_count', "tinyint(3) unsigned NOT NULL DEFAULT 0");
	}

	private static function ensureColumn(DbConnection $db, $table, $column, $definition) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		$result = $db->connection->query(
			"SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'"
		);
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		if (!$exists && !$db->connection->query(
			"ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition
		)) {
			throw new RuntimeException(
				'Migrationsspalte ' . $table . '.' . $column . ' konnte nicht angelegt werden: '
				. $db->connection->error
			);
		}
	}
}

?>
