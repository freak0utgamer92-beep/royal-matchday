<?php
// Optional early diagnostics, before configuration/database/session work. No DB dependency.
$runtimeDiagnosticsFile=dirname(__DIR__,2).'/classes/RequestRuntimeDiagnostics.class.php';
if(is_file($runtimeDiagnosticsFile)){
	require_once $runtimeDiagnosticsFile;
	RequestRuntimeDiagnostics::start(dirname(__DIR__,2));
}
/******************************************************

	This file is part of owsPro.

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

	Forked from OpenWebSoccer-Sim by @author Ingo Hofmann

	owsPro by @autor Rolf Joseph

	owsPro ( open web-(soccer) system ) Professional
	A library driven, code readable, minified programming paradigmen,
	for faster code with less code overhead.
******************************************************/
define('DEBUG',FALSE);
if(DEBUG)error_reporting(E_ALL);
else error_reporting(E_ERROR);
function classes_autoloader($class){
	$dirs=['','constants/','domain/','converters/','skins/','models/','validators/','actions/','services/','jobs/','loginmethods/','events/','plugins/'];
	foreach($dirs as$dir){
		// Stop at the first hit: loading a second file that declares the same
		// class is an uncatchable fatal error that kills the whole request.
		if(file_exists(BASE_FOLDER.'/classes/'.$dir.$class.'.class.php')){require_once(BASE_FOLDER.'/classes/'.$dir.$class.'.class.php');return;}}}
spl_autoload_register('classes_autoloader');
define('FOLDER_MODULES',BASE_FOLDER.'/modules');
define('MODULE_CONFIG_FILENAME','module.xml');
define('GLOBAL_CONFIG_FILE',BASE_FOLDER.'/generated/config.inc.php');
define('CONFIGCACHE_FILE_FRONTEND',BASE_FOLDER.'/cache/wsconfigfront.inc.php');
define('CONFIGCACHE_FILE_ADMIN',BASE_FOLDER.'/cache/wsconfigadmin.inc.php');
define('CONFIGCACHE_MESSAGES',BASE_FOLDER.'/cache/messages_%s.inc.php');
define('CONFIGCACHE_ADMINMESSAGES',BASE_FOLDER.'/cache/adminmessages_%s.inc.php');
define('CONFIGCACHE_ENTITYMESSAGES',BASE_FOLDER.'/cache/entitymessages_%s.inc.php');
define('CONFIGCACHE_SETTINGS',BASE_FOLDER.'/cache/settingsconfig.inc.php');
define('CONFIGCACHE_EVENTS',BASE_FOLDER.'/cache/eventsconfig.inc.php');
define('UPLOAD_FOLDER',BASE_FOLDER.'/uploads/');
define('IMPRINT_FILE',BASE_FOLDER.'/generated/imprint.php');
define('TEMPLATES_FOLDER',BASE_FOLDER.'/templates');
define('PROFPIC_UPLOADFOLDER',UPLOAD_FOLDER.'users');
// Wenn keine Installation/Config vorhanden ist, direkt auf den Installer umleiten.
if(!file_exists(GLOBAL_CONFIG_FILE)) {
	header('location: install/index.php');
	exit;
}
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('configuration_load_begin');
include(GLOBAL_CONFIG_FILE);
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('configuration_load_returned');
if(!isset($conf)){
	header('location: install/index.php');
	exit;}
$page=null;
$action=null;
$block=null;
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('website_bootstrap_begin');
try{$website=WebSoccer::getInstance();
	if(!file_exists(CONFIGCACHE_FILE_FRONTEND))resetConfigCache();}
catch(Exception $e){
	try{$log=new FileWriter('errorlog.txt');
		$log->writeLine('Website Configuration Error: '.$e->getMessage());
		$log->close();}
	catch(Exception $e){}
	header('HTTP/1.0 500 Error');
	die();}
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('database_connect_begin');
try{$db=DbConnection::getInstance();
	$db->connect(getConfig('db_host'),getConfig('db_user'),getConfig('db_passwort'),getConfig('db_name'));
	if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('database_connected');
	// FPM workers reuse static caches: after schema changes (e.g. pokalname removed, cup_id added) stale probes must not persist.
	if (class_exists('MatchesDataService', true)) {
		MatchesDataService::resetSpielSchemaRuntimeCache();
	}
}
catch(Exception $e){
	try{$log=new FileWriter('dberrorlog.txt');
		$log->writeLine('DB Error: '.$e->getMessage());
		$log->close();
	} catch(Exception $e){}
	die('<h1>Sorry, our data base is currently not available</h1><p>We are working on it.</p>');}
$rmdNeedsPreviewSession=SeasonMaintenanceService::guardRequest($db);
if (!function_exists('owspro_can_use_db_sessions')) {
function owspro_can_use_db_sessions(DbConnection $db) {
	try {
		if (!($db->connection instanceof mysqli)) {
			return false;
		}
		$sessionId = 'probe' . substr(md5(uniqid('', true)), 0, 27);
		$sessionIdEsc = $db->connection->real_escape_string($sessionId);
		$now = (int) getNowAsTimestamp();
		$insert = @$db->connection->query(
			"INSERT INTO `session` SET `session_id`='" . $sessionIdEsc . "', `session_data`='', `expires`=" . ($now + 60)
		);
		if (!$insert) {
			return false;
		}
		$update = @$db->connection->query(
			"UPDATE `session` SET `expires`=" . ($now + 120) . " WHERE `session_id`='" . $sessionIdEsc . "'"
		);
		$delete = @$db->connection->query(
			"DELETE FROM `session` WHERE `session_id`='" . $sessionIdEsc . "'"
		);
		return (bool) $update && (bool) $delete;
	} catch (Throwable $e) {
		return false;
	}
}
}

// Admin-Backend: separates Session-Cookie (nicht PHPSESSID), damit Spieler-Session und Admin-Login nicht dieselbe DB-Session-Zeile teilen.
if (defined('OWSPRO_ADMIN_SESSION') && OWSPRO_ADMIN_SESSION && session_status() === PHP_SESSION_NONE) {
	session_name('owsproadmin');
}
CookieHelper::configureSessionCookie();
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('session_storage_probe_begin');
if (owspro_can_use_db_sessions($db)) {
	$handler=new DbSessionManager($db,$website);
	// PHP 8.1+ prefers passing the SessionHandlerInterface object directly.
	// Individual callbacks are deprecated in newer versions.
	session_set_save_handler($handler, true);
	register_shutdown_function('session_write_close');
} else {
	$fallbackSessionPath = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'generated' . DIRECTORY_SEPARATOR . 'sessions';
	if ((is_dir($fallbackSessionPath) || @mkdir($fallbackSessionPath, 0775, true)) && is_writable($fallbackSessionPath)) {
		session_save_path($fallbackSessionPath);
	}
}
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('session_start_begin');
session_start();
if ($rmdNeedsPreviewSession) SeasonMaintenanceService::guardRequest($db,true);
if(class_exists('RequestRuntimeDiagnostics',false))RequestRuntimeDiagnostics::stage('session_ready');
try{date_default_timezone_set(getConfig('time_zone'));}
catch(Exception $e){}
