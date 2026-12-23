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

$mainTitle = getMessage("jobs_navlabel");

if (!$admin["r_admin"] && !$admin["r_demo"] && !$admin[$page["permissionrole"]]) {
	throw new Exception(getMessage("error_access_denied"));
}

if (!$show) {

  ?>

	<h1><?= $mainTitle; ?></h1>
	<p><?= getMessage("jobs_introduction"); ?></p>
	<p><a class="btn btn-primary" href="?site=job-scheduler"><i class="icon-tasks"></i> Zentraler Scheduler &amp; Laufhistorie</a></p>
	<?= createInfoMessage(getMessage("jobs_warning"), '', true) ?>
	<?php
		if (isset($_REQUEST['jobmsg']) && strlen((string) $_REQUEST['jobmsg'])) {
			echo createInfoMessage(getMessage("main_title"), escapeOutput((string) $_REQUEST['jobmsg']), true);
		}
	?>

  <?php
  	if ($action == "execute" && !$admin["r_demo"]) {
		$jobId = $_REQUEST["id"];
		if (!file_exists(JOBS_CONFIG_FILE)) {
			throw new Exception("Job config file not found: " . JOBS_CONFIG_FILE);
		}
		if (!is_readable(JOBS_CONFIG_FILE)) {
			throw new Exception("Job config file not readable: " . JOBS_CONFIG_FILE);
		}
		$xml = JobConfigFileService::load(JOBS_CONFIG_FILE, true);
		$jobConfig = $xml->xpath("//job[@id = '". $jobId . "']");
		if (!$jobConfig) {
			throw new Exception("Job config not found.");
		}
		$jobClass = (string) $jobConfig[0]->attributes()->class;
		if (!class_exists($jobClass)) {
			throw new Exception("class not found: " . $jobClass);
		}
		try {
			if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
				$result = JobSchedulerService::runJobById($website, $db, $i18n, $jobId, 'manual', true);
				if (($result['status'] ?? '') !== 'success') {
					throw new RuntimeException(isset($result['error']) ? $result['error'] : ($result['message'] ?? 'Job fehlgeschlagen.'));
				}
			} elseif (RmdTestSeasonRun::blocksRegularWork($db)) {
				throw new RuntimeException('Der Saisonprobelauf benötigt den zentralen Job Scheduler.');
			} else {
				$job = new $jobClass($website, $db, $i18n, $jobId, false);
				$job->execute();
			}
			echo createSuccessMessage(getMessage("jobs_executed"), "");
		} catch (Throwable $e) {
			$detail = $e->getMessage();
			if ($e->getFile()) {
				$detail .= ' (' . basename($e->getFile()) . ':' . (int) $e->getLine() . ')';
			}
			throw new Exception($detail, (int) $e->getCode(), $e);
		}
	}
  ?>
  <table class="table table-striped table-hover table-bordered">
  	<thead>
  		<tr>
  			<th><?= getMessage("jobs_head_name"); ?></th>
  			<th><?= getMessage("jobs_head_last_execution"); ?></th>
  			<th><?= getMessage("jobs_head_interval"); ?></th>
  			<th><?= getMessage("jobs_head_status"); ?></th>
  			<th><?= getMessage("jobs_head_startstop"); ?></th>
  		</tr>
  	</thead>
  	<tbody>
  	<?php
		$doc = new DOMDocument();
		JobConfigFileService::ensureHealthy(JOBS_CONFIG_FILE);
		if (!file_exists(JOBS_CONFIG_FILE)) {
			throw new Exception("Job config file not found: " . JOBS_CONFIG_FILE . " (does the file exist and is it readable?)");
		}
		if (!is_readable(JOBS_CONFIG_FILE)) {
			throw new Exception("Job config file not readable: " . JOBS_CONFIG_FILE . " (check file permissions)");
		}
		
		$fileSize = filesize(JOBS_CONFIG_FILE);
		if ($fileSize === 0) {
			throw new Exception("Job config file is empty: " . JOBS_CONFIG_FILE . " (" . $fileSize . " bytes). Please re-upload the file from your local workspace.");
		}
		if ($fileSize === false) {
			throw new Exception("Could not determine file size: " . JOBS_CONFIG_FILE);
		}
		
		// Disable libxml errors and enable user error handling
		$oldLibXmlErrors = libxml_use_internal_errors(true);
		
		$loaded = @$doc->load(JOBS_CONFIG_FILE);
		if (!$loaded) {
			$errors = libxml_get_errors();
			$errorMsg = "Could not parse XML config file: " . JOBS_CONFIG_FILE . " (" . $fileSize . " bytes)";
			if (!empty($errors)) {
				$errorMsg .= "\n\nXML Parsing Errors:\n";
				foreach ($errors as $error) {
					$errorMsg .= "- Line " . $error->line . ": " . trim($error->message) . "\n";
				}
			} else {
				$errorMsg .= "\n(No detailed XML errors available - check file encoding and syntax)";
			}
			libxml_clear_errors();
			libxml_use_internal_errors($oldLibXmlErrors);
			throw new Exception($errorMsg);
		}
		libxml_clear_errors();
		libxml_use_internal_errors($oldLibXmlErrors);

		$items = $doc->getElementsByTagName("job");
		$centralStates = array();
		if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
			$centralDashboard = JobSchedulerService::getDashboard($db, $i18n);
			foreach ($centralDashboard['jobs'] as $centralJob) {
				$centralStates[(string) $centralJob['id']] = $centralJob;
			}
		}

		$now = getNowAsTimestamp();

		foreach ($items as $item) {
			echo "<tr>";

			$jobid = (string) $item->getAttribute("id");

			$i18nJobNameAttr = "name_" . $i18n->getCurrentLanguage();
			if ($item->hasAttribute($i18nJobNameAttr)) {
				$name = (string) $item->getAttribute($i18nJobNameAttr);
			} else {
				$name = (string) $item->getAttribute("name");
			}

			$class = (string) $item->getAttribute("class");
			$interval = (string) $item->getAttribute("interval");
			$lastPing = (int) $item->getAttribute("last_ping");
			$error = (string) $item->getAttribute("error");
			$stop = (string) $item->getAttribute("stop");

			// A job should be considered active as soon as it has been started.
			// Relying solely on last_ping leads to a misleading "Läuft nicht" state
			// immediately after the user clicks "Starten".
			$minPing = $now - $interval * 60 - 5;
			$running = ($stop == 0 && $lastPing > 0 && $lastPing > $minPing);

			if (isset($centralStates[$jobid])) {
				$central = $centralStates[$jobid];
				$centralFailed = (string) ($central['status'] ?? '') === WorkflowStatus::FAILED;
				$running = !empty($central['enabled']) && !$centralFailed;
				$status = $centralFailed
					? '<span class="badge bg-danger">Fehlgeschlagen</span>'
					: ($running ? '<span class="badge bg-success">Zentral geplant</span>' : '<span class="badge bg-secondary">Deaktiviert</span>');
			} elseif ($running) {
				$status = '<span class="badge bg-success">'. getMessage('jobs_status_running') .'</span>';
			} else {
				$status = '<span class="badge bg-danger">'. getMessage('jobs_status_notrunning') .'</span>';
			}

			echo "<td>" . $name;
			if (strlen($error)) {
				echo createErrorMessage(getMessage("subpage_error_title"), $error, true);
			}
			echo "</td>";
			echo "<td>";
			if ($lastPing > 0) {
				echo getFormattedDatetime($lastPing);
			} else {
				echo "-";
			}
			echo "</td>";
			echo "<td>" . $interval . " ". getMessage("unit_minutes") ."</td>";
			echo "<td>" . $status . "</td>";
			echo "<td>";
			if (isset($centralStates[$jobid])) {
				echo '<a href="?site=job-scheduler" class="btn btn-primary">Im zentralen Scheduler verwalten</a>';
			} elseif ($running) {
				echo "<a href=\"job.php?action=stop&id=". $jobid . "\" class=\"btn btn-danger startStopJobLink\">". getMessage("jobs_button_stop") ."</a>";
			} else {
				echo "<a href=\"job.php?action=start&id=". $jobid . "\" class=\"btn btn-primary startStopJobLink\">". getMessage("jobs_button_start") ."</a>";
				echo " <a href=\"?site=". $site . "&action=execute&id=". $jobid . "\" class=\"btn btn-primary\">". getMessage("jobs_button_execute_once") ."</a>";
			}
			echo "</td>";

			echo "</tr>";
		}

	?>
  	</tbody>
  </table>

  <?php

}

?>
