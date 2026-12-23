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

/*
 * Starts or stops a job from config/jobs.xml.
 * Request parameters:
 * 		id: Job-ID
 * 		action: start|stop
 */

define('BASE_FOLDER', __DIR__ .'/..');

include(BASE_FOLDER . '/admin/adminglobal.inc.php');

if ($admin['r_demo']) {
	$isAjax = false;
	if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
		$isAjax = true;
	}
	$msg = 'ERROR: Job actions are disabled for demo administrators.';
	if ($isAjax) {
		header('Content-Type: text/plain; charset=utf-8');
		echo $msg;
		exit;
	}
	header('Location: index.php?site=jobs&jobmsg=' . urlencode($msg));
	exit;
}

try {
	$jobId = isset($_REQUEST['id']) ? trim((string) $_REQUEST['id']) : '';
	$actionReq = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : '';
	if (!strlen($jobId)) {
		throw new Exception('Missing job ID.');
	}
	if ($actionReq !== 'start' && $actionReq !== 'stop') {
		throw new Exception('Invalid job action.');
	}

	$xml = JobConfigFileService::load(JOBS_CONFIG_FILE, true);
	$jobConfig = $xml->xpath('//job[@id = \''. $jobId . '\']');
	if (!$jobConfig || !isset($jobConfig[0])) {
		throw new Exception('Job config not found.');
	}

	// Shared-hosting safe behavior:
	// The Admin button only toggles status flags in jobs.xml.
	$attributes = array();
	if ($actionReq === 'start') {
		$attributes = array('stop' => '0', 'error' => '', 'inittime' => '0', 'last_ping' => (string) getNowAsTimestamp());
	} else {
		$attributes = array('stop' => '1', 'inittime' => '0', 'last_ping' => '0', 'error' => '');
	}
	JobConfigFileService::updateJobAttributes(JOBS_CONFIG_FILE, $jobId, $attributes);

	// Emergency recovery for stuck per-job lock states on shared hosting.
	// If admin explicitly stops a job, remove its run-lock file so next start can proceed.
	if ($actionReq === 'stop') {
		$safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $jobId);
		if (strlen($safeId)) {
			$runLock = BASE_FOLDER . '/admin/config/jobrun_' . $safeId . '.lock';
			if (file_exists($runLock)) {
				@unlink($runLock);
			}
		}
	}

	$msg = 'OK: ' . $actionReq . ' ' . $jobId;
	$isAjax = false;
	if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
		$isAjax = true;
	}
	if ($isAjax) {
		header('Content-Type: text/plain; charset=utf-8');
		echo $msg;
		exit;
	}
	if ($actionReq === 'start') {
		header('Location: index.php?site=jobs&action=execute&id=' . urlencode($jobId) . '&jobmsg=' . urlencode($msg));
		exit;
	}
	header('Location: index.php?site=jobs&jobmsg=' . urlencode($msg));
	exit;
} catch (Throwable $e) {
	$msg = 'ERROR: ' . $e->getMessage();
	$isAjax = false;
	if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
		$isAjax = true;
	}
	if ($isAjax) {
		header('Content-Type: text/plain; charset=utf-8');
		echo $msg;
		exit;
	}
	header('Location: index.php?site=jobs&jobmsg=' . urlencode($msg));
	exit;
}

?>
