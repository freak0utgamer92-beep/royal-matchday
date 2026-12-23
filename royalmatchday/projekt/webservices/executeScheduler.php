<?php

define('BASE_FOLDER', __DIR__ . '/..');
// A missing/malformed credential must not bootstrap the database or create a session.
$diagnosticsFile=BASE_FOLDER.'/classes/RequestRuntimeDiagnostics.class.php';
if(is_file($diagnosticsFile)){require_once $diagnosticsFile;RequestRuntimeDiagnostics::start(BASE_FOLDER);}
$credential=$_REQUEST['sectoken']??null;
if(!is_string($credential)||$credential===''){
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_denied');
	http_response_code(403);header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
	echo json_encode(array('status'=>'denied','message'=>'Ungültiger Sicherheitsschlüssel.'));exit;
}
include BASE_FOLDER . '/admin/config/global.inc.php';
if (!function_exists('getConfig')) require_once BASE_FOLDER . '/classes/WebSoccer.class.php';
if (defined('CONFIGCACHE_FILE_FRONTEND')) {
	$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_FILE_FRONTEND, array('page', 'block', 'action'));
	$page = $configCache['page'];
	$block = $configCache['block'];
	$action = $configCache['action'];
}
define('JOBS_CONFIG_FILE', BASE_FOLDER . '/admin/config/jobs.xml');

header('Content-Type: application/json; charset=UTF-8');
if ((string) getConfig('webjobexecution_enabled') === '0') {
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_disabled');
	echo json_encode(array('status' => 'disabled', 'message' => 'Externe Jobausführung ist deaktiviert.'));
	exit;
}
$provided = (string) ($_REQUEST['sectoken'] ?? '');
$expected = (string) getConfig('webjobexecution_key');
if ($expected === '' || !hash_equals($expected, $provided)) {
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_denied');
	http_response_code(403);
	echo json_encode(array('status' => 'denied', 'message' => 'Ungültiger Sicherheitsschlüssel.'));
	exit;
}
// Only authenticated scheduler work may raise the runtime/memory budget.
@ignore_user_abort(true);
@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ini_set('memory_limit', '512M');
// Jobs use their own persisted state, not a writable browser session.
if(session_status()===PHP_SESSION_ACTIVE){
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_session_release_begin');
	session_write_close();
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_session_released');
}
if (!class_exists('JobSchedulerService') || !JobSchedulerService::isInstalled($db)) {
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_schema_missing');
	echo json_encode(array('status' => 'migration_required', 'message' => 'Datenbankmigration 202607280002 ist erforderlich.'));
	exit;
}
if (!JobSchedulerService::isGovernanceInstalled($db)) {
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_governance_missing');
	echo json_encode(array('status' => 'migration_required', 'message' => 'Datenbankmigration 202607280014 ist erforderlich.'));
	exit;
}

try {
	JobSchedulerService::setSchedulerConfig($db, 'last_central_request_at', (string) time());
	$i18n = I18n::getInstance(getConfig('supported_languages'));
	$limit = max(1, min(100, (int) ($_REQUEST['limit'] ?? 50)));
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_dispatch_begin');
	$results = JobSchedulerService::runDueJobs($website, $db, $i18n, $limit, 'central-cron');
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_dispatch_returned');
	$busy = count($results) === 1 && ($results[0]['status'] ?? '') === 'busy';
	$summary = array('success' => 0, 'failed' => 0, 'skipped' => 0);
	foreach ($results as $result) {
		if (($result['status'] ?? '') === 'success') $summary['success']++;
		elseif (($result['status'] ?? '') === 'failed') $summary['failed']++;
		else $summary['skipped']++;
	}
	// Stamping before dispatch made the dashboard show a healthy cron even when
	// the dispatcher was blocked and no job ran at all.
	if (!$busy && $summary['success'] + $summary['failed'] > 0 && JobSchedulerService::isGovernanceInstalled($db)) {
		JobSchedulerService::setSchedulerConfig($db, 'last_central_dispatch_at', (string) time());
	}
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage($busy?'scheduler_busy':(count($results)===0?'scheduler_no_jobs':($summary['failed']>0?'scheduler_jobs_failed':'scheduler_dispatch_complete')));
	echo json_encode(array('status' => $busy ? 'busy' : 'ok', 'summary' => $summary, 'results' => $results), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('scheduler_dispatch_error');
	echo json_encode(array('status' => 'error', 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

?>
