<?php

/**
 * Central dispatcher and runtime ledger for all jobs from jobs.xml.
 *
 * Existing job classes remain the business implementation. This service adds
 * ordering, dependencies, database locks, idempotency windows, retry policy and
 * isolated run history without coupling one job failure to unrelated jobs.
 */
class JobSchedulerService {
	const TABLE_STATE = 'core_job_state';
	const TABLE_RUN = 'core_job_run';
	const TABLE_CONFIG = 'core_job_scheduler_config';
	const DISPATCH_LOCK = 'ows_central_job_dispatcher';
	const LEGACY_MODE_COMPATIBILITY = 'scheduler';
	const LEGACY_MODE_DISABLED = 'disabled';
	const AI_PIPELINE_JOBS = ['aisquad','aitrdem','aitrprop','aitrrev','aibuy','aisale','ainegot','aichain','aiclean'];
	private static $_policies = array(
		'sim' => array('priority' => 10, 'group' => 'simulation', 'max_runtime' => 240, 'max_attempts' => 3, 'retry_delay' => 60),
		'retention' => array('priority' => 90, 'group' => 'maintenance', 'max_runtime' => 180, 'max_attempts' => 2, 'retry_delay' => 3600),
        'trace-retention' => array('priority' => 89, 'group' => 'maintenance', 'max_runtime' => 60, 'max_attempts' => 2, 'retry_delay' => 300),
		'livepresent' => array('priority' => 11, 'group' => 'simulation', 'depends_on' => 'sim', 'max_runtime' => 120, 'max_attempts' => 3, 'retry_delay' => 30),
		'domainevents' => array('priority' => 15, 'group' => 'integration', 'max_runtime' => 120, 'max_attempts' => 6, 'retry_delay' => 30),
		'extransf' => array('priority' => 20, 'group' => 'transfers'),
		'advtrans' => array('priority' => 21, 'group' => 'transfers', 'depends_on' => 'extransf'),
		'pauction' => array('priority' => 22, 'group' => 'transfers'),
		'aitrans' => array('priority' => 25, 'group' => 'transfers'),
		'aisquad' => array('priority' => 26, 'group' => 'transfers'),
		'aitrdem' => array('priority' => 27, 'group' => 'transfers', 'depends_on' => 'aisquad'),
		'aitrprop' => array('priority' => 28, 'group' => 'transfers', 'depends_on' => 'aitrdem'),
		'aitrrev' => array('priority' => 29, 'group' => 'transfers', 'depends_on' => 'aitrprop'),
		'aibuy' => array('priority' => 30, 'group' => 'transfers', 'depends_on' => 'aisquad'),
		'aisale' => array('priority' => 31, 'group' => 'transfers', 'depends_on' => 'aisquad'),
		'ainegot' => array('priority' => 32, 'group' => 'transfers'),
		'aichain' => array('priority' => 33, 'group' => 'transfers'),
		'aiclean' => array('priority' => 34, 'group' => 'transfers'),
		'nttour' => array('priority' => 40, 'group' => 'competitions', 'depends_on' => 'sim'),
		'stats' => array('priority' => 41, 'group' => 'competitions', 'depends_on' => 'sim'),
		'refseas' => array('priority' => 42, 'group' => 'competitions'),
		'fanshopprod' => array('priority' => 50, 'group' => 'club'),
		'fmtv' => array('priority' => 13,'group' => 'simulation','max_runtime' => 90,'retry_delay' => 45),
		'fancenter' => array('priority' => 51, 'group' => 'club'),
		'stadium' => array('priority' => 51, 'group' => 'club'),
		'training-center' => array('priority' => 48, 'group' => 'club'),
		'staffpay' => array('priority' => 52, 'group' => 'club'),
		'langcourse' => array('priority' => 53, 'group' => 'club'),
		'teameff' => array('priority' => 54, 'group' => 'club'),
		'boardmg' => array('priority' => 55, 'group' => 'club'),
		'freeclubsforum' => array('priority' => 57, 'group' => 'integration'),
		'lineupforum' => array('priority' => 58, 'group' => 'integration'),
		'sponnotify' => array('priority' => 56, 'group' => 'club'),
		'youthacad' => array('priority' => 60, 'group' => 'youth'),
		'addplyr' => array('priority' => 61, 'group' => 'transfers'),
		'usractv' => array('priority' => 70, 'group' => 'manager'),
		'mgractpay' => array('priority' => 71, 'group' => 'manager'),
		'sftrumor' => array('priority' => 80, 'group' => 'media'),
		'newsmag' => array('priority' => 81, 'group' => 'media', 'depends_on' => 'sim'),
		'autocnews' => array('priority' => 82, 'group' => 'media'),
		'mediacenter' => array('priority' => 83, 'group' => 'media', 'max_runtime' => 90, 'retry_delay' => 60),
		'rmd-award-delivery' => array('priority' => 84, 'group' => 'media', 'max_runtime' => 120, 'retry_delay' => 60),
		'rmd-season-preflight' => array('priority' => 85, 'group' => 'competitions', 'max_runtime' => 90),
		'rmd-player-data' => array('priority' => 105, 'group' => 'integration', 'max_runtime' => 30, 'retry_delay' => 60),
		'rmd-testworld' => array('priority' => 106, 'group' => 'integration', 'max_runtime' => 30, 'retry_delay' => 60),
		'rmd-simulation-lab' => array('priority' => 120, 'group' => 'diagnostics', 'max_runtime' => 30, 'retry_delay' => 60),
		'mediacenter' => array('priority' => 83, 'group' => 'media')
	);

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$sqlState = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_STATE . "` (
			`job_id` varchar(40) NOT NULL,
			`job_class` varchar(120) NOT NULL DEFAULT '',
			`job_name` varchar(190) NOT NULL DEFAULT '',
			`enabled` tinyint(1) NOT NULL DEFAULT 1,
			`priority` smallint(5) unsigned NOT NULL DEFAULT 100,
			`group_key` varchar(40) NOT NULL DEFAULT 'default',
			`depends_on` varchar(255) NOT NULL DEFAULT '',
			`interval_seconds` int(10) unsigned NOT NULL DEFAULT 60,
			`max_runtime_seconds` int(10) unsigned NOT NULL DEFAULT 300,
			`max_attempts` tinyint(3) unsigned NOT NULL DEFAULT 3,
			`retry_delay_seconds` int(10) unsigned NOT NULL DEFAULT 300,
			`policy_overridden` tinyint(1) NOT NULL DEFAULT 0,
			`status` varchar(20) NOT NULL DEFAULT 'idle',
			`last_started_at` int(10) unsigned NOT NULL DEFAULT 0,
			`last_finished_at` int(10) unsigned NOT NULL DEFAULT 0,
			`last_success_at` int(10) unsigned NOT NULL DEFAULT 0,
			`next_run_at` int(10) unsigned NOT NULL DEFAULT 0,
			`locked_until` int(10) unsigned NOT NULL DEFAULT 0,
			`lock_token` varchar(64) NOT NULL DEFAULT '',
			`consecutive_failures` smallint(5) unsigned NOT NULL DEFAULT 0,
			`last_run_id` bigint(20) unsigned NOT NULL DEFAULT 0,
			`last_error` text NULL,
			PRIMARY KEY (`job_id`),
			KEY `idx_core_job_due` (`enabled`,`next_run_at`,`priority`),
			KEY `idx_core_job_status` (`status`,`locked_until`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		$sqlRun = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_RUN . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`job_id` varchar(40) NOT NULL,
			`run_key` varchar(120) NOT NULL,
			`trigger_source` varchar(24) NOT NULL DEFAULT 'scheduler',
			`status` varchar(20) NOT NULL DEFAULT 'running',
			`attempt` tinyint(3) unsigned NOT NULL DEFAULT 1,
			`started_at` int(10) unsigned NOT NULL DEFAULT 0,
			`finished_at` int(10) unsigned NOT NULL DEFAULT 0,
			`duration_ms` int(10) unsigned NOT NULL DEFAULT 0,
			`process_id` int(10) unsigned NOT NULL DEFAULT 0,
			`error_message` text NULL,
			`metrics_json` text NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_core_job_run_key` (`job_id`,`run_key`),
			KEY `idx_core_job_run_history` (`job_id`,`started_at`),
			KEY `idx_core_job_run_status` (`status`,`started_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		$sqlConfig = "CREATE TABLE IF NOT EXISTS `" . self::TABLE_CONFIG . "` (
			`config_key` varchar(80) NOT NULL,
			`config_value` varchar(255) NOT NULL DEFAULT '',
			`updated_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`config_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($sqlState) || !$db->connection->query($sqlRun) || !$db->connection->query($sqlConfig)) {
			throw new RuntimeException('Scheduler-Tabellen konnten nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function isInstalled(DbConnection $db) {
		foreach (array(self::TABLE_STATE) as $table) {
			$escaped = $db->connection->real_escape_string($table);
			$result = @$db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) $result->free();
			if (!$exists) return false;
		}
		return true;
	}

	public static function isGovernanceInstalled(DbConnection $db) {
		if (!self::isInstalled($db) || !self::tableExists($db, self::TABLE_CONFIG)) return false;
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . self::TABLE_STATE . "` LIKE 'policy_overridden'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	public static function loadJobDefinitions(?I18n $i18n = null) {
		if (!defined('JOBS_CONFIG_FILE')) {
			if (defined('BASE_FOLDER')) {
				define('JOBS_CONFIG_FILE', rtrim(BASE_FOLDER, '/\\') . '/admin/config/jobs.xml');
			} else {
				throw new RuntimeException('Job-Konfiguration ist nicht lesbar: JOBS_CONFIG_FILE ist nicht definiert.');
			}
		}
		if (!class_exists('JobConfigFileService')) {
			require_once dirname(__FILE__) . '/JobConfigFileService.class.php';
		}
		try {
			$xml = JobConfigFileService::load(JOBS_CONFIG_FILE, true);
		} catch (Throwable $e) {
			throw new RuntimeException('Job-Konfiguration ist nicht lesbar: ' . JOBS_CONFIG_FILE . ' (' . $e->getMessage() . ')', 0, $e);
		}
		$language = $i18n ? $i18n->getCurrentLanguage() : 'de';
		$jobs = array();
		foreach ($xml->job as $node) {
			$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $node['id']);
			if ($id === '') continue;
			$policy = isset(self::$_policies[$id]) ? self::$_policies[$id] : array();
			$nameAttr = 'name_' . $language;
			$name = isset($node[$nameAttr]) && trim((string) $node[$nameAttr]) !== ''
				? (string) $node[$nameAttr] : (string) $node['name'];
			$jobs[$id] = array(
				'id' => $id,
				'name' => $name,
				'class' => (string) $node['class'],
				'enabled' => ((string) $node['stop'] !== '1'),
				'interval_seconds' => $id===SeasonMaintenanceService::JOB ? 60 : max(60, (int) $node['interval'] * 60),
				'legacy_last_ping' => (int) $node['last_ping'],
				'legacy_error' => trim((string) $node['error']),
				'priority' => isset($policy['priority']) ? (int) $policy['priority'] : 100,
				'group' => isset($policy['group']) ? (string) $policy['group'] : 'default',
				'depends_on' => isset($policy['depends_on']) ? (string) $policy['depends_on'] : '',
				'max_runtime' => isset($policy['max_runtime']) ? (int) $policy['max_runtime'] : 300,
				'max_attempts' => isset($policy['max_attempts']) ? (int) $policy['max_attempts'] : 3,
				'retry_delay' => isset($policy['retry_delay']) ? (int) $policy['retry_delay'] : 300
			);
		}
		if (!isset($jobs['fmtv'])) {
			$jobs['fmtv']=['id'=>'fmtv','name'=>'fmTV-Auslosungen verarbeiten','class'=>'FmtvJob','enabled'=>true,
				'interval_seconds'=>60,'legacy_last_ping'=>0,'legacy_error'=>'','priority'=>13,'group'=>'simulation',
				'depends_on'=>'','max_runtime'=>90,'max_attempts'=>3,'retry_delay'=>45];
		}
        if (!isset($jobs['trace-retention'])) {
            try {
                JobConfigFileService::registerJob(JOBS_CONFIG_FILE,'trace-retention',[
                    'name'=>'Clean expired match diagnostics','name_de'=>'Match-Diagnosen und abgeschlossene Laufzeitstände bereinigen',
                    'class'=>'MatchTraceRetentionJob','interval'=>15,'last_ping'=>0,'stop'=>0,'error'=>'','inittime'=>0,
                ]);
                return self::loadJobDefinitions($i18n);
            } catch (Throwable $error) {
                error_log('Trace-Bereinigung: Jobregistrierung fehlgeschlagen: '.$error->getMessage());
            }
        }
		uasort($jobs, function($a, $b) {
			if ($a['priority'] === $b['priority']) return strcmp($a['id'], $b['id']);
			return $a['priority'] < $b['priority'] ? -1 : 1;
		});
		return $jobs;
	}

	public static function syncDefinitions(DbConnection $db, ?I18n $i18n = null) {
		if (!self::isInstalled($db)) {
			throw new RuntimeException('Scheduler-Datenbankmigration 202607280002 ist noch nicht installiert.');
		}
		$jobs = self::loadJobDefinitions($i18n);
		$states=array_column(RmdSpotlightService::query($db,'SELECT * FROM core_job_state'),null,'job_id');
		foreach ($jobs as $job) {
			$values = array(
				'job_id' => $job['id'],
				'job_class' => $job['class'],
				'job_name' => $job['name'],
				'enabled' => $job['enabled'] ? 1 : 0,
				'priority' => $job['priority'],
				'group_key' => $job['group'],
				'depends_on' => $job['depends_on'],
				'interval_seconds' => $job['interval_seconds'],
				'max_runtime_seconds' => $job['max_runtime'],
				'max_attempts' => $job['max_attempts'],
				'retry_delay_seconds' => $job['retry_delay']
			);
			$escaped = array();
			$existing=$states[$job['id']]??null;
			if ($existing) {
				$compare=$values;
				if ((int)$existing['policy_overridden']===1) $compare=array_intersect_key($compare,array_flip(['job_class','job_name']));
				$changed=false;
				foreach ($compare as $field=>$value) {
					if ((string)$existing[$field] !== (string)$value) { $changed=true; break; }
				}
				if (!$changed) continue;
			}
			foreach ($values as $key => $value) {
				$escaped[$key] = $db->connection->real_escape_string((string) $value);
			}
			if ($existing) {
				$sql = "UPDATE `" . self::TABLE_STATE . "` SET "
					. "job_class='" . $escaped['job_class'] . "',"
					. "job_name='" . $escaped['job_name'] . "',"
					. "enabled=IF(policy_overridden=1,enabled," . (int) $values['enabled'] . "),"
					. "priority=IF(policy_overridden=1,priority," . (int) $values['priority'] . "),"
					. "group_key=IF(policy_overridden=1,group_key,'" . $escaped['group_key'] . "'),"
					. "depends_on=IF(policy_overridden=1,depends_on,'" . $escaped['depends_on'] . "'),"
					. "interval_seconds=IF(policy_overridden=1,interval_seconds," . (int) $values['interval_seconds'] . "),"
					. "max_runtime_seconds=IF(policy_overridden=1,max_runtime_seconds," . (int) $values['max_runtime_seconds'] . "),"
					. "max_attempts=IF(policy_overridden=1,max_attempts," . (int) $values['max_attempts'] . "),"
					. "retry_delay_seconds=IF(policy_overridden=1,retry_delay_seconds," . (int) $values['retry_delay_seconds'] . ") "
					. "WHERE job_id='" . $escaped['job_id'] . "'";
			} else {
				$sql = "INSERT INTO `" . self::TABLE_STATE . "` "
					. "(`job_id`,`job_class`,`job_name`,`enabled`,`priority`,`group_key`,`depends_on`,`interval_seconds`,`max_runtime_seconds`,`max_attempts`,`retry_delay_seconds`) VALUES "
					. "('" . $escaped['job_id'] . "','" . $escaped['job_class'] . "','" . $escaped['job_name'] . "',"
					. (int) $values['enabled'] . "," . (int) $values['priority'] . ",'" . $escaped['group_key'] . "','" . $escaped['depends_on'] . "',"
					. (int) $values['interval_seconds'] . "," . (int) $values['max_runtime_seconds'] . "," . (int) $values['max_attempts'] . ","
					. (int) $values['retry_delay_seconds'] . ")";
			}
			if (!$db->connection->query($sql)) {
				error_log('OpenWebSoccer: job definition sync skipped for ' . $job['id'] . ': ' . $db->connection->error);
			}
		}
		$result = $db->querySelect('*', self::TABLE_STATE, '1=1');
		while ($state = $result->fetch_array()) {
			$id = (string) $state['job_id'];
			if (!isset($jobs[$id])) continue;
			$jobs[$id]['enabled'] = (int) $state['enabled'] === 1;
			$jobs[$id]['priority'] = (int) $state['priority'];
			$jobs[$id]['group'] = (string) $state['group_key'];
			$jobs[$id]['depends_on'] = (string) $state['depends_on'];
			$jobs[$id]['interval_seconds'] = (int) $state['interval_seconds'];
			$jobs[$id]['max_runtime'] = (int) $state['max_runtime_seconds'];
			$jobs[$id]['max_attempts'] = (int) $state['max_attempts'];
			$jobs[$id]['retry_delay'] = (int) $state['retry_delay_seconds'];
			$jobs[$id]['policy_overridden'] = (int) ($state['policy_overridden'] ?? 0);
		}
		$result->free();
		if (!isset($jobs['fmtv'])) {
			$jobs['fmtv']=['id'=>'fmtv','name'=>'fmTV-Auslosungen verarbeiten','class'=>'FmtvJob','enabled'=>true,
				'interval_seconds'=>60,'legacy_last_ping'=>0,'legacy_error'=>'','priority'=>13,'group'=>'simulation',
				'depends_on'=>'','max_runtime'=>90,'max_attempts'=>3,'retry_delay'=>45];
		}
		uasort($jobs, function($a, $b) {
			if ($a['priority'] === $b['priority']) return strcmp($a['id'], $b['id']);
			return $a['priority'] < $b['priority'] ? -1 : 1;
		});
		return $jobs;
	}

	public static function updatePolicy(DbConnection $db, $jobId, array $policy) {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $jobId);
		if ($jobId === '' || !self::getState($db, $jobId)) {
			throw new InvalidArgumentException('Unbekannter Scheduler-Job.');
		}
		$group = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($policy['group'] ?? 'default'));
		$dependencies = array();
		foreach (explode(',', (string) ($policy['depends_on'] ?? '')) as $dependency) {
			$dependency = preg_replace('/[^A-Za-z0-9_-]/', '', trim($dependency));
			if ($dependency !== '' && $dependency !== $jobId) $dependencies[$dependency] = $dependency;
		}
		$db->queryUpdate(array(
			'enabled' => !empty($policy['enabled']) ? '1' : '0',
			'priority' => (string) max(1, min(999, (int) ($policy['priority'] ?? 100))),
			'group_key' => $group !== '' ? $group : 'default',
			'depends_on' => implode(',', $dependencies),
			'interval_seconds' => (string) max(60, min(2592000, (int) ($policy['interval_seconds'] ?? 60))),
			'max_runtime_seconds' => (string) max(30, min(86400, (int) ($policy['max_runtime'] ?? 300))),
			'max_attempts' => (string) max(1, min(20, (int) ($policy['max_attempts'] ?? 3))),
			'retry_delay_seconds' => (string) max(10, min(86400, (int) ($policy['retry_delay'] ?? 300))),
			'policy_overridden' => '1'
		), self::TABLE_STATE, "job_id = '%s'", $jobId);
	}

	public static function resetPolicy(DbConnection $db, I18n $i18n, $jobId) {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $jobId);
		$db->queryUpdate(array('policy_overridden' => '0'), self::TABLE_STATE, "job_id = '%s'", $jobId);
		self::syncDefinitions($db, $i18n);
	}

	public static function resumeJob(DbConnection $db, $jobId) {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $jobId);
		self::withExclusiveDispatch($db,static function()use($db,$jobId): void {
			$state=self::getState($db,$jobId);
			if (!$state || (int)$state['locked_until']>time()) {
				throw new DomainException('Der Job fehlt oder besitzt noch eine aktive Sperre.');
			}
			self::clearStaleLocks($db);
			$db->queryUpdate([
				'status'=>'idle','consecutive_failures'=>'0','last_error'=>'','next_run_at'=>(string)time()
			],self::TABLE_STATE,"job_id = '%s' AND locked_until=0",$jobId);
		});
	}

	public static function getSchedulerConfig(DbConnection $db, $key, $default = '') {
		if (!self::tableExists($db, self::TABLE_CONFIG)) return $default;
		$result = $db->querySelect('config_value', self::TABLE_CONFIG, "config_key = '%s'", (string) $key, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? (string) $row['config_value'] : $default;
	}

	public static function setSchedulerConfig(DbConnection $db, $key, $value) {
		if (!self::tableExists($db, self::TABLE_CONFIG)) {
			throw new RuntimeException('Scheduler-Governance-Migration 202607280014 ist noch nicht installiert.');
		}
		$keyEsc = $db->connection->real_escape_string((string) $key);
		$valueEsc = $db->connection->real_escape_string((string) $value);
		$sql = "INSERT INTO `" . self::TABLE_CONFIG . "` (`config_key`,`config_value`,`updated_at`) VALUES ('"
			. $keyEsc . "','" . $valueEsc . "'," . time() . ") ON DUPLICATE KEY UPDATE "
			. "config_value=VALUES(config_value),updated_at=VALUES(updated_at)";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Scheduler-Einstellung konnte nicht gespeichert werden.');
		}
	}

	public static function getLegacyEndpointMode(DbConnection $db) {
		$mode = self::getSchedulerConfig($db, 'legacy_endpoint_mode', self::LEGACY_MODE_COMPATIBILITY);
		return $mode === self::LEGACY_MODE_DISABLED ? self::LEGACY_MODE_DISABLED : self::LEGACY_MODE_COMPATIBILITY;
	}

	public static function getRuntimeStatus(DbConnection $db) {
		$status = array(
			'installed' => self::isInstalled($db),
			'governance_ready' => self::tableExists($db, self::TABLE_CONFIG),
			'legacy_mode' => self::LEGACY_MODE_COMPATIBILITY,
			'last_central_request' => 0,
			'last_central_run' => 0,
			'last_legacy_run' => 0
		);
		if (!$status['installed']) return $status;
		$status['legacy_mode'] = self::getLegacyEndpointMode($db);
		$status['last_central_run'] = (int) self::getSchedulerConfig($db, 'last_central_dispatch_at', '0');
		$status['last_central_request'] = (int) self::getSchedulerConfig($db, 'last_central_request_at', '0');
		$status['last_legacy_run'] = (int) self::getSchedulerConfig($db, 'last_legacy_dispatch_at', '0');
		return $status;
	}

	public static function runDueJobs(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $limit = 50, $trigger = 'scheduler') {
		if (!self::acquireDispatchLock($db)) {
			return array(array('status' => 'busy', 'message' => 'Scheduler läuft bereits.'));
		}
		$results = array();
		try {
			$jobs = self::syncDefinitions($db, $i18n);
			// A host-killed request never reaches failTrackedRun and would keep the
			// job at 'running' until an admin presses the button by hand.
			self::clearStaleLocks($db);
			$testRun=RmdTestSeasonRun::current($db);
			$realtime=RmdTestSeasonRun::isRealtime($testRun) && $testRun['state']==='running';
            if (RmdTestSeasonRun::blocksRegularWork($db)) {
                RmdTestSeasonCenter::work($db);
                return [['status'=>'held','message'=>'Der gespeicherte Probelauf wartet auf die Freigabe zur Echtzeit.']];
            }
            if ($realtime && ($preparation=RmdTestSeasonRun::prepareRealtime($websoccer,$db,$testRun))!==null) {
                return $preparation;
            }
			$runRegular=static function()use($websoccer,$db,$i18n,$jobs,$limit,$trigger,$testRun,$realtime): array {
			$results=[];
			$due=array_column(RmdSpotlightService::query($db,'SELECT job_id,next_run_at FROM core_job_state'),'next_run_at','job_id');
			uasort($jobs,static fn($a,$b)=>[(int)($due[$a['id']]??0),$a['priority'],$a['id']]
				<=>[(int)($due[$b['id']]??0),$b['priority'],$b['id']]);
			$attempted=0;
			foreach ($jobs as $job) {
				if ($attempted >= max(1, (int) $limit)) break;
				if (!$job['enabled']) continue;
				if (!empty($jobs['aitrans']['enabled']) && in_array($job['id'],self::AI_PIPELINE_JOBS,true)) continue;
				if ($job['id']!==SeasonMaintenanceService::JOB && SeasonMaintenanceService::active($db)) continue;
				$state = self::getState($db, $job['id']);
				if ($state && (int) $state['next_run_at'] > time()) continue;
				try {
					if ($realtime) {
						$job['test_context']=['test_run_id'=>(int)$testRun['id'],'season_cycle_id'=>(int)$testRun['cycle_id'],
							'season_number'=>(int)$testRun['completed']+1,'mode'=>'realtime'];
					}
					$result=self::executeDefinition($websoccer, $db, $i18n, $job, $trigger, false);
					$results[]=$result;
					if (!in_array($result['status'],['busy','dependency','not_due','maintenance'],true)) $attempted++;
				} catch (Throwable $e) {
					$attempted++;
					// Auch Fehler vor dem eigentlichen Joblauf (z. B. beim
					// Anlegen der Laufhistorie) dürfen nachfolgende, unabhängige
					// Jobs nicht mehr aus dem zentralen Durchlauf werfen.
					$results[] = array(
						'job_id' => (string) ($job['id'] ?? ''),
						'status' => WorkflowStatus::FAILED,
						'message' => 'Scheduler-Rahmenfehler: ' . $e->getMessage(),
						'error' => $e->getMessage(),
					);
				}
			}
			return $results;
			};
			if ($realtime) {
				$results=RmdTestSeasonRun::withRealtimeRun($db,$testRun,$runRegular);
				RmdTestSeasonRun::advanceRealtimeRun($db,$testRun);
				if ($results) RmdSpotlightService::query($db,'UPDATE rmd_test_season_run SET updated_at=? WHERE id=? AND state=\'running\'',[time(),(int)$testRun['id']]);
			} else {
				$results=$runRegular();
			}
		} finally {
			self::releaseDispatchLock($db);
		}
		return $results;
	}

	public static function runJobById(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $jobId, $trigger = 'manual', $force = true) {
		if (!self::acquireDispatchLock($db)) {
			return ['job_id'=>$jobId, 'status'=>'busy', 'message'=>'Scheduler läuft bereits.'];
		}
		try {
			if (RmdTestSeasonRun::blocksRegularWork($db)) {
				return ['job_id'=>$jobId, 'status'=>'busy', 'message'=>'Die Spielwelt ist vorübergehend angehalten.'];
			}
			$jobs = self::syncDefinitions($db, $i18n);
			if (!isset($jobs[$jobId])) {
				throw new InvalidArgumentException('Unbekannter Job: ' . (string) $jobId);
			}
			if (!empty($jobs['aitrans']['enabled']) && in_array($jobId,self::AI_PIPELINE_JOBS,true)) {
				return ['job_id'=>$jobId,'status'=>'covered','message'=>'Diese Phase wird vom Sammeljob aitrans ausgeführt.'];
			}
			self::clearStaleLocks($db);
			$execute=static fn()=>self::executeDefinition($websoccer,$db,$i18n,$jobs[$jobId],$trigger,$force);
			$run=RmdTestSeasonRun::current($db);
			return RmdTestSeasonRun::isRealtime($run) && $run['state']==='running'
				? RmdTestSeasonRun::withRealtimeRun($db,$run,$execute) : $execute();
		} finally {
			self::releaseDispatchLock($db);
		}
	}

	public static function beginTrackedRun(DbConnection $db, array $job, $trigger, $force = false) {
		$state = self::getState($db, $job['id']);
		if (!$state) {
			return array('accepted' => false, 'status' => 'missing', 'message' => 'Schedulerstatus fehlt.');
		}
		$now = time();
		if (!$job['enabled'] && !$force) {
			return array('accepted' => false, 'status' => 'disabled', 'message' => 'Job ist deaktiviert.');
		}
		if (!$force && (int) $state['next_run_at'] > $now) {
			return array('accepted' => false, 'status' => 'not_due', 'message' => 'Job ist noch nicht fällig.');
		}
		$dependencyError = self::dependencyError($db, $job);
		if ($dependencyError !== '' && !$force) {
			return array('accepted' => false, 'status' => 'dependency', 'message' => $dependencyError);
		}
		$interval = max(60, (int) $job['interval_seconds']);
		$runKey = $force
			? $trigger . ':' . $now . ':' . substr(hash('sha256', uniqid('', true)), 0, 12)
			: 'window:' . (int) floor($now / $interval);
		if (!$force && self::tableExists($db,self::TABLE_RUN) && self::getRunByKey($db,$job['id'],$runKey)) {
			return ['accepted'=>false,'status'=>'not_due','message'=>'Für dieses Zeitfenster wurde bereits eine Ausführung protokolliert.'];
		}
		$token = hash('sha256', $job['id'] . ':' . $runKey . ':' . uniqid('', true));
		$lockUntil = $now + max(60, (int) $job['max_runtime']);
		$id = $db->connection->real_escape_string($job['id']);
		$tokenEsc = $db->connection->real_escape_string($token);
		$test=$trigger==='test-season' && isset($job['test_context']);
		$sql = "UPDATE `" . self::TABLE_STATE . "` SET locked_until=" . (int) $lockUntil . ",lock_token='" . $tokenEsc
			. "'" . ($test?'':",status='running',last_started_at=" . (int)$now) . " WHERE job_id='" . $id
			. "' AND (locked_until=0 OR locked_until<=" . (int) $now . ")";
		$db->connection->query($sql);
		if ((int) $db->connection->affected_rows < 1) {
			return array('accepted' => false, 'status' => 'busy', 'message' => 'Job läuft bereits.');
		}
        $runId = 0;
        $attempt = max(1, (int) ($state['consecutive_failures'] ?? 0) + 1);
        if (self::tableExists($db,self::TABLE_RUN)) {
            try {
                RmdSpotlightService::query($db,"INSERT INTO core_job_run(job_id,run_key,trigger_source,status,attempt,started_at,process_id,metrics_json) VALUES (?,?,?,'running',?,?,?,?)",
                    [$job['id'],$runKey,$trigger,min(255,$attempt),$now,(int)getmypid(),json_encode($job['test_context']??[],JSON_THROW_ON_ERROR)]);
                $runId=(int)$db->connection->insert_id;
            } catch (Throwable $e) {
                $db->connection->query("UPDATE ".self::TABLE_STATE." SET locked_until=0,lock_token=''".($test?'':",status='failed'")." WHERE job_id='".$id."' AND lock_token='".$tokenEsc."'");
                throw $e;
            }
        }
		return array(
			'accepted' => true,
			'run_id' => $runId,
			'run_key' => $runKey,
			'token' => $token,
			'started_micro' => microtime(true),
			'attempt' => $attempt,'test_context'=>$test
		);
	}

	public static function completeTrackedRun(DbConnection $db, array $job, array $run, array $metrics = array()) {
		$now = time();
        $nextRun=$job['id']==='sim'
            ? (intdiv($now,max(60,(int)$job['interval_seconds']))+1)*max(60,(int)$job['interval_seconds'])
            : $now+(int)$job['interval_seconds'];
		$duration = max(0, (int) round((microtime(true) - (float) $run['started_micro']) * 1000));
		$id = $db->connection->real_escape_string($job['id']);
		$token = $db->connection->real_escape_string($run['token']);
		if (!empty($run['test_context'])) {
			self::releaseStateLock($db,$job['id'],$run['token']);
		} else $db->connection->query(
			"UPDATE `" . self::TABLE_STATE . "` SET status='success',last_finished_at=" . $now . ",last_success_at=" . $now
			. ",next_run_at=" . $nextRun . ",locked_until=0,lock_token='',consecutive_failures=0,last_error=''"
			. " WHERE job_id='" . $id . "' AND lock_token='" . $token . "'"
		);
		$metrics=($job['test_context']??[])+$metrics;
        if ($run['run_id']) RmdSpotlightService::query($db,"UPDATE core_job_run SET status='success',finished_at=?,duration_ms=?,metrics_json=? WHERE id=? AND status='running'",[$now,$duration,json_encode($metrics,JSON_THROW_ON_ERROR),(int)$run['run_id']]);
		return array('job_id' => $job['id'], 'status' => WorkflowStatus::SUCCESS, 'run_id' => $run['run_id'], 'duration_ms' => $duration,'metrics'=>$metrics);
	}

	public static function failTrackedRun(DbConnection $db, array $job, array $run, Throwable $error) {
		$now = time();
		$duration = max(0, (int) round((microtime(true) - (float) $run['started_micro']) * 1000));
		$classification = null;
		try {
			if (class_exists('ErrorHandlingService')) {
				$classification = ErrorHandlingService::capture($db, $error, array(
					'component' => 'job-scheduler',
					'operation' => (string) $job['id'],
					'run_id' => (int) $run['run_id'],
					'attempt' => (int) $run['attempt'],
				));
			}
		} catch (Throwable $loggingError) {
			$classification = null;
		}
		$messagePrefix = is_array($classification)
			? '[' . $classification['category'] . '/' . $classification['disposition'] . '] '
			: '[unknown/permanent] ';
		$source = basename((string) $error->getFile()) . ':' . (int) $error->getLine();
		$message = substr(
			$messagePrefix . get_class($error) . ': ' . trim((string) $error->getMessage()) . ' (' . $source . ')',
			0,
			8000
		);
		$id = $db->connection->real_escape_string($job['id']);
		$token = $db->connection->real_escape_string($run['token']);
		$errorEsc = $db->connection->real_escape_string($message);
		$state = self::getState($db, $job['id']);
		$failureCount = max(1, (int) ($state['consecutive_failures'] ?? 0) + 1);
		$threshold = max(1, (int) $job['max_attempts']);
		$backoffLevel = max(0, $failureCount - $threshold + 1);
		$isRetryable = is_array($classification) ? !empty($classification['retryable']) : true;
		$retryDelay = $isRetryable
			? min(86400, max(10, (int) $job['retry_delay']) * min(12, 1 << min(4, $backoffLevel)))
			: max(60, (int) $job['interval_seconds']);
		if (!empty($run['test_context'])) {
			self::releaseStateLock($db,$job['id'],$run['token']);
		} else $db->connection->query(
			"UPDATE `" . self::TABLE_STATE . "` SET status='failed',last_finished_at=" . $now
			. ",next_run_at=" . ($now + $retryDelay) . ",locked_until=0,lock_token='',"
			. "consecutive_failures=consecutive_failures+1,last_error='" . $errorEsc . "'"
			. " WHERE job_id='" . $id . "' AND lock_token='" . $token . "'"
		);
        if ($run['run_id']) RmdSpotlightService::query($db,"UPDATE core_job_run SET status='failed',finished_at=?,duration_ms=?,error_message=? WHERE id=? AND status='running'",[$now,$duration,$message,(int)$run['run_id']]);
		return array('job_id' => $job['id'], 'status' => WorkflowStatus::FAILED, 'run_id' => $run['run_id'], 'duration_ms' => $duration, 'error' => $message);
	}

	public static function getDashboard(DbConnection $db, I18n $i18n) {
		$jobs = self::syncDefinitions($db, $i18n);
		$result = $db->querySelect('*', self::TABLE_STATE, '1=1 ORDER BY priority ASC,job_id ASC');
		$states = array();
		while ($row = $result->fetch_array()) $states[(string) $row['job_id']] = $row;
		$result->free();
		$rows = array();
		$summary = array('enabled'=>0,'running'=>0,'success'=>0,'failed'=>0,'overdue'=>0,'blocked'=>0,'held'=>0);
		$now = time();
		$test=RmdTestSeasonRun::current($db);
		$held=RmdTestSeasonRun::blocksRegularWork($db);
		$realtime=RmdTestSeasonRun::isRealtime($test) && $test['state']==='running';
		foreach ($jobs as $id => $job) {
			$state = isset($states[$id]) ? $states[$id] : array();
			$row = array_merge($job, $state);
			$covered=!empty($jobs['aitrans']['enabled']) && in_array($id,self::AI_PIPELINE_JOBS,true);
			$row['context']=$covered?'Sammeljob aitrans':($realtime?'Echtzeit-Probebetrieb':($held?'Regulärer Betrieb (ausgesetzt)':'Regulärer Betrieb'));
			$row['active_status']='scheduled';
			$row['status_reason']='';
			$row['test_due_at']=null;
			$due=(int)($state['next_run_at']??0);
			$dependency=$held || !$job['enabled'] || $covered?'':self::dependencyError($db,$job);
			if ($job['enabled'] && !$covered) $summary['enabled']++;
			if ((int)($state['locked_until']??0)>$now) {
				$row['active_status']='running';
			} elseif ($covered || !$job['enabled']) {
				$row['active_status']=$covered?'covered':'disabled';
			} elseif ($held) {
				$row['active_status']='held';
			} elseif ($dependency!=='') {
				$row['active_status']='blocked';
				$row['status_reason']=$dependency;
			} elseif (($state['status']??'')===WorkflowStatus::FAILED) {
				$row['active_status']='failed';
			} elseif ($due>0 && $due<$now-max(60,(int)$job['interval_seconds'])) {
				$row['active_status']='overdue';
			} elseif ($due<=$now) {
				$row['active_status']='due';
			}
			$row['overdue']=$row['active_status']==='overdue';
			if (in_array($row['active_status'],['running','failed','overdue','blocked','held'],true)) $summary[$row['active_status']]++;
			if ((int)($state['last_success_at']??0)>0) $summary['success']++;
			$rows[] = $row;
		}
        $history = self::tableExists($db,self::TABLE_RUN)
            ? RmdSpotlightService::query($db,'SELECT * FROM core_job_run ORDER BY id DESC LIMIT 100') : [];
		return array('summary' => $summary, 'jobs' => $rows, 'history' => $history);
	}

	public static function clearStaleLocks(DbConnection $db) {
		$now = time();
        if (self::tableExists($db,self::TABLE_RUN)) {
            RmdSpotlightService::query($db,"UPDATE core_job_run R JOIN core_job_state S ON S.job_id=R.job_id SET R.status='failed',R.finished_at=?,R.error_message='Veraltete Jobsperre: kein gespeicherter Abschluss' WHERE R.status='running' AND S.locked_until>0 AND S.locked_until<?",[$now,$now]);
        }
		// MySQL evaluates SET left to right, so last_error must be assigned before
		// status flips away from 'running' — otherwise the reason is never recorded.
		$sql = "UPDATE `" . self::TABLE_STATE . "` SET locked_until=0,lock_token='',"
			. "last_error=IF(status='running','Veraltete Sperre wurde automatisch gelöst.',last_error),"
			. "status=IF(status='running','failed',status)"
			. " WHERE locked_until>0 AND locked_until<" . (int) $now;
		$db->connection->query($sql);
		return (int) $db->connection->affected_rows;
	}

	private static function executeDefinition(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $job, $trigger, $force) {
        $lease=$job['id']===SeasonMaintenanceService::JOB?'':SeasonMaintenanceService::enter($db,'Job '.$job['name']);
        if ($lease===null) return ['job_id'=>$job['id'],'status'=>'maintenance','message'=>'Entwicklungsupdate läuft.'];
        try {
            return self::executeTrackedDefinition($websoccer,$db,$i18n,$job,$trigger,$force);
        } finally {
            SeasonMaintenanceService::leave($db,$lease);
        }
    }

    private static function executeTrackedDefinition(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $job, $trigger, $force) {
		$run = self::beginTrackedRun($db, $job, $trigger, $force);
		if (empty($run['accepted'])) {
			return array('job_id' => $job['id'], 'status' => $run['status'], 'message' => $run['message']);
		}
		// A PHP fatal error or a host-side kill never reaches the catch below. The
		// row would stay 'running' and every later attempt would report
		// "Job läuft bereits" without any error ever being recorded.
		$completed = false;
		$memoryReserve = str_repeat(' ', 262144);
		register_shutdown_function(function () use ($db, $job, $run, &$completed, &$memoryReserve) {
			if ($completed) return;
			$memoryReserve = null;
			$last = error_get_last();
			$fatalTypes = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
			$message = is_array($last) && in_array($last['type'], $fatalTypes, true)
				? 'PHP-Fatal: ' . $last['message'] . ' (' . basename($last['file']) . ':' . (int) $last['line'] . ')'
				: 'Prozess endete ohne Abschluss (Host-Timeout oder vorzeitiges exit).';
			try {
				self::failTrackedRun($db, $job, $run, new RuntimeException($message));
			} catch (Throwable $ignored) {
				// Database already gone; the expired lock is cleared on the next pass.
			}
		});
		try {
			$class = $job['class'];
			self::loadJobClass($class);
			if (!class_exists($class)) {
				throw new RuntimeException('Jobklasse nicht gefunden: ' . $class);
			}
			$instance = new $class($websoccer, $db, $i18n, $job['id'], false);
			if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::job('start',(string)$job['id']);
			$metrics=$instance->execute();
			if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::job('success',(string)$job['id']);
			$result = self::completeTrackedRun($db, $job, $run,is_array($metrics)?$metrics:[]);
			$completed = true;
			return $result;
		} catch (Throwable $e) {
			if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::job('failed',(string)$job['id'],$e);
			$result = self::failTrackedRun($db, $job, $run, $e);
			$completed = true;
			return $result;
		} finally {
			// Completed runs no longer need the fatal-handler reserve retained by its closure.
			if($completed)$memoryReserve=null;
		}
	}

	private static function loadJobClass($class) {
		$class = preg_replace('/[^A-Za-z0-9_]/', '', (string) $class);
		if ($class === '' || class_exists($class, false)) return;
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$abstract = $base . '/classes/jobs/AbstractJob.class.php';
		$file = $base . '/classes/jobs/' . $class . '.class.php';
		if (!class_exists('AbstractJob', false) && is_file($abstract)) require_once $abstract;
		if (is_file($file)) require_once $file;
	}

	private static function dependencyError(DbConnection $db, array $job) {
		$dependencies = array_filter(array_map('trim', explode(',', (string) $job['depends_on'])));
		foreach ($dependencies as $dependencyId) {
			$state = self::getState($db, $dependencyId);
			if (!$state || (int) $state['last_success_at'] < 1) {
				return 'Abhängigkeit noch nicht erfolgreich: ' . $dependencyId;
			}
			if ((string) $state['status'] === WorkflowStatus::FAILED && (int) $state['last_finished_at'] >= (int) $state['last_success_at']) {
				return 'Abhängigkeit fehlgeschlagen: ' . $dependencyId;
			}
			// Ordering within a dispatch pass is already guaranteed by priority.
			// Demanding a dependency success newer than our own last success froze
			// every dependent permanently as soon as the dependency stopped succeeding.
		}
		return '';
	}

	private static function getState(DbConnection $db, $jobId) {
		$result = $db->querySelect('*', self::TABLE_STATE, "job_id = '%s'", (string) $jobId, 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	private static function getRunByKey(DbConnection $db, $jobId, $runKey) {
		$result = $db->querySelect('*', self::TABLE_RUN, "job_id = '%s' AND run_key = '%s'", array($jobId, $runKey), 1);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	private static function releaseStateLock(DbConnection $db, $jobId, $token) {
		$db->queryUpdate(
			array('locked_until' => '0', 'lock_token' => ''),
			self::TABLE_STATE,
			"job_id = '%s' AND lock_token = '%s'",
			array($jobId, $token)
		);
	}

	public static function withExclusiveDispatch(DbConnection $db,callable $work): void {
		if (!self::acquireDispatchLock($db)) throw new DomainException('Der Scheduler läuft bereits.');
		try {
			$work();
		} finally {
			self::releaseDispatchLock($db);
		}
	}

	private static function acquireDispatchLock(DbConnection $db) {
		$name = $db->connection->real_escape_string(self::DISPATCH_LOCK);
		$result = $db->connection->query("SELECT GET_LOCK('" . $name . "',0) AS acquired");
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return $row && (int) $row['acquired'] === 1;
	}

	private static function releaseDispatchLock(DbConnection $db) {
		$name = $db->connection->real_escape_string(self::DISPATCH_LOCK);
		@$db->connection->query("SELECT RELEASE_LOCK('" . $name . "')");
	}

	private static function tableExists(DbConnection $db, $table) {
		$escaped = $db->connection->real_escape_string((string) $table);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}
}

?>

