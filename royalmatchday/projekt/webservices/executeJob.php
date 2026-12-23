<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

define('BASE_FOLDER', __DIR__ .'/..');

// Global runtime hardening for shared-hosting cron calls.
@ignore_user_abort(true);
@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ini_set('memory_limit', '512M');

// Optional debug output for hosting environments that hide PHP errors behind generic 500 pages.
// Usage: add &debug=1 to the URL (still requires valid sectoken).
$__ws_debug = (isset($_GET['debug']) && $_GET['debug'] == '1');
if ($__ws_debug) {
	@ini_set('display_errors', '1');
	@ini_set('display_startup_errors', '1');
	@ini_set('log_errors', '1');
	@error_reporting(E_ALL);
	register_shutdown_function(function() {
		$err = error_get_last();
		if ($err) {
			header('Content-Type: text/plain; charset=UTF-8');
			echo "FATAL: " . ($err['message'] ?? '') . "\n";
			echo "FILE: " . ($err['file'] ?? '') . "\n";
			echo "LINE: " . ($err['line'] ?? '') . "\n";
		}
	});
	// Allows deeper code to decide whether to rethrow exceptions.
	if (!defined('WS_JOB_DEBUG')) {
		define('WS_JOB_DEBUG', true);
	}
}
include(BASE_FOLDER . '/admin/config/global.inc.php');

if (!function_exists('getConfig')) {
	require_once BASE_FOLDER . '/classes/WebSoccer.class.php';
}
if (!function_exists('getConfig')) {
	header('Content-Type: text/plain; charset=UTF-8');
	die('executeJob bootstrap failed: getConfig() is not available. Check admin/config/global.inc.php and generated/config.inc.php.');
}

// Ensure frontend config + i18n messages are loaded for background jobs.
// Otherwise getMessage() will return ???...??? placeholders inside cron executions (e.g. Fanshop reports).
if (defined('CONFIGCACHE_FILE_FRONTEND')) {
	$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_FILE_FRONTEND, array('page', 'block', 'action'));
	$page = $configCache['page'];
	$block = $configCache['block'];
	$action = $configCache['action'];
}

if ($__ws_debug) {
	header('Content-Type: text/plain; charset=UTF-8');
	echo "DEBUG: executeJob.php loaded\n";
	$msPath = BASE_FOLDER . '/classes/MatchSimulationExecutor.class.php';
	if (file_exists($msPath)) {
		echo "DEBUG: MatchSimulationExecutor md5=" . @md5_file($msPath) . "\n";
	}
	$fsPath = BASE_FOLDER . '/classes/services/FanshopDataService.class.php';
	if (file_exists($fsPath)) {
		echo "DEBUG: FanshopDataService md5=" . @md5_file($fsPath) . "\n";
	}
}

define('JOBS_CONFIG_FILE', BASE_FOLDER . '/admin/config/jobs.xml');

// Execution enabled?
// getConfig() may return empty string/null on fresh installs or if settings cache is outdated.
// Only disable if explicitly set to "0".
$enabledFlag = (string) getConfig('webjobexecution_enabled');
if ($enabledFlag === '0') {
	die('External job execution disabled (webjobexecution_enabled=' . $enabledFlag . ')');
}

if (!isset($_REQUEST['sectoken'])) {
	die('no security token provided');
}
if (!isset($_REQUEST['jobid'])) {
	die('no job ID provided');
}

$securityToken = $_REQUEST['sectoken'];
$jobId = $_REQUEST['jobid'];
$jobIdSafe = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $jobId);
if (!strlen($jobIdSafe)) {
	die('invalid job ID');
}

// Write per-job execution logs for post-mortem analysis when host kills requests.
$jobLogDir = BASE_FOLDER . '/admin/logs';
if (!is_dir($jobLogDir)) {
	@mkdir($jobLogDir, 0775, true);
}
if (!is_dir($jobLogDir)) {
	$jobLogDir = sys_get_temp_dir();
}
$jobLogFile = rtrim($jobLogDir, '/\\') . '/job-' . $jobIdSafe . '.log';
$jobStartedAt = microtime(true);
$jobRunId = date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 8);
$jobLog = function($message) use ($jobLogFile, $jobIdSafe, $jobRunId) {
	$line = '[' . date('Y-m-d H:i:s') . '][' . $jobIdSafe . '][' . $jobRunId . '] ' . $message . PHP_EOL;
	@file_put_contents($jobLogFile, $line, FILE_APPEND);
};

register_shutdown_function(function() use ($jobLog, $jobStartedAt) {
	$elapsedMs = (int) round((microtime(true) - $jobStartedAt) * 1000);
	$err = error_get_last();
	if ($err && isset($err['type']) && in_array((int) $err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true)) {
		$jobLog('FATAL after ' . $elapsedMs . 'ms: ' . ($err['message'] ?? 'unknown error') . ' @ ' . ($err['file'] ?? '?') . ':' . ($err['line'] ?? '?'));
		return;
	}
	$jobLog('END after ' . $elapsedMs . 'ms');
});
$jobLog('START');

// Prefer a dedicated token per job. Keep the former global token as a
// backwards-compatible fallback until per-job tokens have been generated.
$expectedSecurityToken = (string) getConfig('webjobexecution_key');
$jobTokenFile = BASE_FOLDER . '/admin/config/jobtokens.inc.php';
if (is_file($jobTokenFile)) {
	$jobTokens = include $jobTokenFile;
	if (is_array($jobTokens) && isset($jobTokens[$jobIdSafe]) && strlen((string) $jobTokens[$jobIdSafe])) {
		$expectedSecurityToken = (string) $jobTokens[$jobIdSafe];
	}
}
if (!strlen($expectedSecurityToken) || !hash_equals($expectedSecurityToken, (string) $securityToken)) {
	die('invalid security token');
}

// Transitional compatibility gateway:
// once scheduler governance is installed, this legacy URL never executes the
// old standalone path. It either delegates to the central scheduler service
// (with the same locks/idempotency/history) or is explicitly disabled.
if (class_exists('JobSchedulerService') && JobSchedulerService::isGovernanceInstalled($db)) {
	header('Content-Type: application/json; charset=UTF-8');
	if (JobSchedulerService::getLegacyEndpointMode($db) === JobSchedulerService::LEGACY_MODE_DISABLED) {
		http_response_code(410);
		echo json_encode(array(
			'status' => 'disabled',
			'message' => 'Der alte Einzel-Cron-Endpunkt ist deaktiviert. Bitte ausschließlich executeScheduler.php verwenden.'
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
	try {
		$i18n = I18n::getInstance(getConfig('supported_languages'));
        if (RmdTestSeasonRun::current($db)) {
            $results=JobSchedulerService::runDueJobs($website,$db,$i18n,50,'legacy-gateway');
            if (array_filter($results,static fn($entry)=>($entry['status']??'')==='success')) {
                JobSchedulerService::setSchedulerConfig($db,'last_legacy_dispatch_at',(string)time());
            }
            echo json_encode(['status'=>'delegated','message'=>'Saisonprobelauf über zentralen Scheduler verarbeitet.','results'=>$results],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            exit;
        }
		$result = JobSchedulerService::runJobById($website, $db, $i18n, $jobIdSafe, 'legacy-gateway', false);
		echo json_encode(array(
			'status' => 'delegated',
			'message' => 'Legacy-Aufruf wurde sicher über den zentralen Scheduler verarbeitet.',
			'result' => $result
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	} catch (Throwable $e) {
		echo json_encode(array('status' => 'error', 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}
	exit;
}

if (RmdTestSeasonRun::blocksRegularWork($db)) {
	http_response_code(503);
	header('Content-Type: application/json; charset=UTF-8');
	echo json_encode(['status'=>'blocked','message'=>'Der Saisonprobelauf benötigt den zentralen Job Scheduler.'], JSON_UNESCAPED_UNICODE);
	exit;
}

// Per-job mutex: avoid overlapping same job calls and host overload.
$lockDir = BASE_FOLDER . '/admin/config';
$lockPath = $lockDir . '/jobrun_' . $jobIdSafe . '.lock';
$lockFp = @fopen($lockPath, 'c+');
if ($lockFp === false) {
	$jobLog('WARN lockfile open failed: ' . $lockPath);
	$lockFp = null;
} else {
	if (!@flock($lockFp, LOCK_EX | LOCK_NB)) {
		$jobLog('BUSY another instance still running');
		$lockedPid = trim((string) @file_get_contents($lockPath));
		$lockAgeSec = 0;
		$mt = @filemtime($lockPath);
		if ($mt !== false) {
			$lockAgeSec = max(0, time() - (int) $mt);
		}
		header('Content-Type: text/plain; charset=UTF-8');
		echo "BUSY: job already running (" . $jobIdSafe . "), pid=" . ($lockedPid !== '' ? $lockedPid : 'unknown') . ", lock_age_sec=" . $lockAgeSec;
		exit;
	}
	ftruncate($lockFp, 0);
	fwrite($lockFp, (string) getmypid());
	fflush($lockFp);
}

// get job
try {
	$xml = JobConfigFileService::load(JOBS_CONFIG_FILE, true);
} catch (Throwable $e) {
	header('Content-Type: text/plain; charset=UTF-8');
	die('Job config file could not be read, parsed or recovered: ' . JOBS_CONFIG_FILE);
}
$jobConfig = $xml->xpath('//job[@id = \''. $jobId . '\']');
if (!$jobConfig || !isset($jobConfig[0])) {
	die('Job config not found.');
}

// Respect jobs.xml stop flag: Admin "Anhalten" must disable HTTP/cron execution too.
$jobStop = isset($jobConfig[0]['stop']) ? trim((string) $jobConfig[0]['stop']) : '0';
if ($jobStop === '1') {
	$jobLog('SKIP disabled stop=1');
	if ($lockFp !== null) {
		@flock($lockFp, LOCK_UN);
		@fclose($lockFp);
	}
	header('Content-Type: text/plain; charset=UTF-8');
	echo 'SKIPPED: job disabled (stop=1 in jobs.xml). Enable via Admin > Jobs > Starten. jobid=' . $jobIdSafe;
	exit;
}

// execute
$jobClass = (string) $jobConfig[0]->attributes()->class;
if (!class_exists($jobClass)) {
	$jobLog('ERROR class not found: ' . $jobClass);
	die('class not found: ' . $jobClass);
}

try {
	$i18n = I18n::getInstance(getConfig('supported_languages'));
	// Load message caches for the chosen language (default language for cron context).
	// This populates global $msg used by getMessage().
	$lang = $i18n->getCurrentLanguage();
	try {
		$messageCache = ConfigCacheRuntimeLoader::load(sprintf(CONFIGCACHE_MESSAGES, $lang), array('msg'), array('msg' => array()));
		$messageCache = ConfigCacheRuntimeLoader::load(sprintf(CONFIGCACHE_ENTITYMESSAGES, $lang), array('msg'), array('msg' => $messageCache['msg']));
		$msg = $messageCache['msg'];
	} catch (\Throwable $ignored) {
		// Keep running; missing messages should not break simulation.
	}
	FanshopDataService::ensureFanshopMessagesLoaded($lang);
	if (class_exists('HallOfFameService')) {
		HallOfFameService::ensureHalloffameMessagesLoaded($lang);
	}
	// For URL-based execution, it is common that another run is still active.
	// Do not hard-fail in that case; we handle it gracefully below.
	$job = new $jobClass($website, $db, $i18n, $jobId, false);
} catch (\Throwable $e) {
	$msg = (string) $e->getMessage();
	$jobLog('ERROR init failed: ' . $msg);
	if (stripos($msg, 'already running') !== false) {
		header('Content-Type: text/plain; charset=UTF-8');
		echo "BUSY: job already running (" . $jobId . ")";
		exit;
	}
	header('Content-Type: text/plain; charset=UTF-8');
	// Do not emit HTTP 500 for cron calls on shared hosting:
	// providers may auto-disable or classify the job as broken.
	echo "ERROR init failed: " . $jobId . " - " . $msg;
	exit;
}

// Best-effort: mark job ping in jobs.xml without using lockfile.txt.
// Some shared hosts have issues with long-lived lockfile locks; this keeps the admin status usable.
$__ws_updateJobPing = function($jobIdToPing) use ($jobLog) {
	try {
		if (!defined('JOBS_CONFIG_FILE') || !is_readable(JOBS_CONFIG_FILE)) {
			return;
		}
		JobConfigFileService::updateJobAttributes(JOBS_CONFIG_FILE, $jobIdToPing, array('last_ping' => (string) getNowAsTimestamp()));
	} catch (\Throwable $e) {
		$jobLog('WARN ping update failed: ' . $e->getMessage());
	}
};

$beforeOpenMatches = null;
if ($jobId === 'sim') {
	try {
		if ($__ws_debug) {
			echo "DEBUG: sim_simulator_observers=" . (string) getConfig('sim_simulator_observers') . "\n";
			echo "DEBUG: sim_simulation_observers=" . (string) getConfig('sim_simulation_observers') . "\n";

			$last = null;
			$resL = $db->querySelect('id,spieltyp,datum,home_verein,gast_verein,berechnet,minutes', 'spiel', "spieltyp = 'Freundschaft' ORDER BY datum DESC", array(), 1);
			$last = $resL ? $resL->fetch_array() : null;
			if ($resL) $resL->free();
			if ($last) {
				echo "DEBUG: last_friendly id=" . (int) $last['id'] . " datum=" . (int) $last['datum'] . " berechnet=" . (string) $last['berechnet'] . " minutes=" . (string) ($last['minutes'] ?? '') . " home=" . (int) $last['home_verein'] . "\n";

				$homeTeamIdDbg = (int) $last['home_verein'];
				$uRes = $db->querySelect('COALESCE(user_id_actual,user_id) AS user_id', 'verein', 'id = %d', $homeTeamIdDbg, 1);
				$uRow = $uRes->fetch_array();
				$uRes->free();
				$uid = (int) ($uRow['user_id'] ?? 0);
				echo "DEBUG: home_user_id=" . $uid . "\n";

				try {
					// IMPORTANT: DbConnection uses vsprintf() internally for WHERE conditions.
					// Therefore we must escape literal percent signs in LIKE patterns as '%%'.
					$resB = $db->querySelect(
						'COUNT(*) AS hits',
						'briefe',
						"betreff LIKE '%%Fanshop%%' OR betreff LIKE '%%Merchandise%%' OR betreff LIKE '%%Fanartikel%%' OR absender_name LIKE '%%Fanbeauftragter%%'",
						null,
						1
					);
					$rb = $resB->fetch_array();
					$resB->free();
					echo "DEBUG: briefe_fanshop_hits=" . (int) ($rb['hits'] ?? 0) . "\n";

					if ($uid > 0) {
						$mb = $db->querySelect('betreff,datum', 'briefe', 'empfaenger_id = %d ORDER BY datum DESC', $uid, 5);
						while ($mbr = $mb->fetch_array()) {
							echo "DEBUG: briefe_latest subject=" . (string) ($mbr['betreff'] ?? '') . " ts=" . (string) ($mbr['datum'] ?? '') . "\n";
						}
						$mb->free();
					}
				} catch (\Throwable $e) {
					echo "DEBUG: briefe_debug_error=" . (string) $e->getMessage() . "\n";
				}

				try {
					// `konto.verwendung` is typically the translated subject text, not the message key.
					$resK = $db->querySelect('COUNT(*) AS hits', 'konto', "verwendung LIKE '%%Fanshop%%' OR verwendung LIKE '%%Merch%%'", null, 1);
					$rk = $resK->fetch_array();
					$resK->free();
					echo "DEBUG: konto_fanshop_hits=" . (int) ($rk['hits'] ?? 0) . "\n";

					$mf = $db->querySelect('verwendung,betrag,datum,verein_id', 'konto', "(verwendung LIKE '%%Fanshop%%' OR verwendung LIKE '%%Merch%%') ORDER BY datum DESC", null, 10);
					while ($mfr = $mf->fetch_array()) {
						echo "DEBUG: konto_fanshop_row subj=" . (string) ($mfr['verwendung'] ?? '') . " amount=" . (string) ($mfr['betrag'] ?? '') . " ts=" . (string) ($mfr['datum'] ?? '') . " club=" . (string) ($mfr['verein_id'] ?? '') . "\n";
					}
					$mf->free();

					$mk = $db->querySelect('verwendung,betrag,datum', 'konto', 'verein_id = %d ORDER BY datum DESC', $homeTeamIdDbg, 5);
					while ($mkr = $mk->fetch_array()) {
						echo "DEBUG: konto_latest subj=" . (string) ($mkr['verwendung'] ?? '') . " amount=" . (string) ($mkr['betrag'] ?? '') . " ts=" . (string) ($mkr['datum'] ?? '') . "\n";
					}
					$mk->free();
				} catch (\Throwable $e) {
					echo "DEBUG: konto_debug_error=" . (string) $e->getMessage() . "\n";
				}
			}
		}

		// Unblock stale simulation locks (crash/timeout mid-run).
		if (!class_exists('MatchSimulationExecutor')) {
			require_once BASE_FOLDER . '/classes/MatchSimulationExecutor.class.php';
		}
		if (class_exists('MatchSimulationExecutor')) {
			MatchSimulationExecutor::releaseStaleBlockedMatches($db, 120);
		} else {
			$now = (int) getNowAsTimestamp();
			$db->queryUpdate(
				array('blocked' => '0'),
				'spiel',
				"berechnet != '1' AND blocked = '1' AND datum <= %d",
				array($now)
			);
		}

		$res = $db->querySelect(
			'COUNT(*) AS hits',
			'spiel',
			"berechnet != '1' AND blocked != '1' AND datum <= %d",
			getNowAsTimestamp(),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		$beforeOpenMatches = (int) ($row['hits'] ?? 0);
	} catch (\Throwable $e) {
		$beforeOpenMatches = null;
	}
}

$lease=$jobIdSafe===SeasonMaintenanceService::JOB?'':SeasonMaintenanceService::enter($db,'Cron '.$jobIdSafe);
if ($lease===null) {
    echo 'SKIPPED scheduler: Entwicklungsupdate läuft.';
    exit;
}
if ($lease!=='') register_shutdown_function(static function()use($db,$lease) {
    try {SeasonMaintenanceService::leave($db,$lease);} catch (Throwable $ignored) {}
});
$schedulerJob = null;
$schedulerRun = null;
if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
	try {
		$schedulerDefinitions = JobSchedulerService::syncDefinitions($db, $i18n);
		if (isset($schedulerDefinitions[$jobIdSafe])) {
			$schedulerJob = $schedulerDefinitions[$jobIdSafe];
			$schedulerRun = JobSchedulerService::beginTrackedRun($db, $schedulerJob, 'legacy-cron', false);
			if (empty($schedulerRun['accepted'])) {
				$jobLog('SKIP scheduler: ' . ($schedulerRun['message'] ?? $schedulerRun['status']));
				echo 'SKIPPED scheduler: ' . ($schedulerRun['message'] ?? $schedulerRun['status']);
				exit;
			}
		}
	} catch (\Throwable $e) {
		// Compatibility: a scheduler bookkeeping problem must not disable the
		// established individual cron URL.
		$jobLog('WARN scheduler tracking unavailable: ' . $e->getMessage());
		$schedulerJob = null;
		$schedulerRun = null;
	}
}

try {
	$job->execute();
	if ($schedulerJob && $schedulerRun) {
		JobSchedulerService::completeTrackedRun($db, $schedulerJob, $schedulerRun);
	}
	$jobLog('OK execute completed');
	$__ws_updateJobPing($jobIdSafe);
} catch (\Throwable $e) {
	if ($schedulerJob && $schedulerRun) {
		try {
			JobSchedulerService::failTrackedRun($db, $schedulerJob, $schedulerRun, $e);
		} catch (\Throwable $trackingError) {
			$jobLog('WARN scheduler failure tracking failed: ' . $trackingError->getMessage());
		}
	}
	$jobLog('ERROR execute failed: ' . $e->getMessage());
	// Keep HTTP 200 to avoid auto-deactivation by hosting cron supervisors.
	echo "ERROR execute failed: " . $jobId . " - " . $e->getMessage();
	exit;
}

if ($jobId === 'sim') {
	try {
		$res = $db->querySelect(
			'COUNT(*) AS hits',
			'spiel',
			"berechnet != '1' AND blocked != '1' AND datum <= %d",
			getNowAsTimestamp(),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		$afterOpenMatches = (int) ($row['hits'] ?? 0);
		echo "OK sim executed. open_matches_before=" . (is_null($beforeOpenMatches) ? 'n/a' : $beforeOpenMatches) . " open_matches_after=" . $afterOpenMatches;
	} catch (\Throwable $e) {
		echo "OK sim executed. open_matches_before=" . (is_null($beforeOpenMatches) ? 'n/a' : $beforeOpenMatches) . " open_matches_after=n/a";
	}
} else {
	echo "OK job executed: " . $jobId;
}
?>
