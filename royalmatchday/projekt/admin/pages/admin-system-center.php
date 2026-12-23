<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('AdminAuditLogService')) {
	require_once BASE_FOLDER . '/classes/services/AdminAuditLogService.class.php';
}

$migrationSummary = array('pending' => 0, 'failed' => 0, 'drift' => 0, 'current' => '-');
try {
	$migrationReport = DatabaseMigrationService::getReport($db);
	$migrationSummary['pending'] = (int) $migrationReport['summary']['pending'];
	$migrationSummary['failed'] = (int) $migrationReport['summary']['failed'];
	$migrationSummary['drift'] = (int) $migrationReport['summary']['drift'];
	$migrationSummary['current'] = (string) $migrationReport['current_version'];
} catch (Throwable $e) {
	$migrationSummary['error'] = $e->getMessage();
}

$audit = AdminAuditLogService::dashboard($db);

$jobState = array('jobs' => 0, 'active' => 0, 'errors' => 0, 'last_ping' => 0);
if (defined('JOBS_CONFIG_FILE') && is_readable(JOBS_CONFIG_FILE)) {
	$xml = JobConfigFileService::load(JOBS_CONFIG_FILE, true);
	if ($xml) {
		foreach ($xml->job as $job) {
			$jobState['jobs']++;
			if ((string) $job['stop'] !== '1') $jobState['active']++;
			if (strlen((string) $job['error'])) $jobState['errors']++;
			$jobState['last_ping'] = max($jobState['last_ping'], (int) $job['last_ping']);
		}
	}
}
$schedulerRuntime = null;
try {
	if (class_exists('JobSchedulerService') && JobSchedulerService::isGovernanceInstalled($db)) {
		$schedulerRuntime = JobSchedulerService::getRuntimeStatus($db);
		$schedulerDashboard = JobSchedulerService::getDashboard($db, $i18n);
		$jobState['jobs'] = count($schedulerDashboard['jobs']);
		$jobState['active'] = (int) $schedulerDashboard['summary']['enabled'];
		$jobState['errors'] = (int) $schedulerDashboard['summary']['failed'];
		$jobState['last_ping'] = (int) $schedulerRuntime['last_central_run'];
	}
} catch (Throwable $e) {
	$schedulerRuntime = null;
}

$jobDetail = $jobState['errors'] . ' Fehler · ' . $jobState['jobs'] . ' Jobs';
$jobCardState = $jobState['errors'] ? 'danger' : 'success';
if ($schedulerRuntime) {
	if ($schedulerRuntime['legacy_mode'] !== JobSchedulerService::LEGACY_MODE_DISABLED) {
		$jobDetail .= ' · Übergangsmodus';
		$jobCardState = $jobState['errors'] ? 'danger' : 'warning';
	} else {
		$jobDetail .= ' · nur zentral';
	}
	$jobDetail .= $schedulerRuntime['last_central_run']
		? ' · letzter Dispatcher ' . getFormattedDatetime((int) $schedulerRuntime['last_central_run'])
		: ' · zentraler Cron noch nicht erkannt';
}

$systemCards = array(
	array('title' => 'Datenbank & Migrationen', 'value' => $migrationSummary['pending'] . ' offen', 'detail' => 'Aktuelle Version: ' . $migrationSummary['current'], 'state' => ($migrationSummary['failed'] || $migrationSummary['drift']) ? 'danger' : ($migrationSummary['pending'] ? 'warning' : 'success'), 'url' => 'database-migrations'),
	array('title' => 'Jobs & Cronjobs', 'value' => $jobState['active'] . ' aktiv', 'detail' => $jobDetail, 'state' => $jobCardState, 'url' => 'job-scheduler'),
	array('title' => 'Diagnose', 'value' => 'Systemcheck', 'detail' => 'DB, Dateien, Simulation, Imports, Logs', 'state' => 'info', 'url' => 'system-diagnostics'),
	array('title' => 'Audit-Log', 'value' => $audit['ready'] ? ((int) $audit['total'] . ' Einträge') : 'Migration offen', 'detail' => $audit['ready'] ? ((int) $audit['critical'] . ' kritisch · ' . (int) $audit['warn'] . ' Warnungen') : 'Migration 202607280011 ausführen', 'state' => !$audit['ready'] || $audit['critical'] ? 'warning' : 'success', 'url' => 'admin-audit-log'),
);

echo '<h1>Admin-Systemzentrale</h1>';
echo '<p class="muted">Zentrale Schaltstelle für Einstellungen, Diagnose, Migrationen, Jobs, Imports, Testmodus und nachvollziehbare Adminänderungen.</p>';

echo '<div class="row" style="margin-bottom:16px">';
foreach ($systemCards as $card) {
	echo '<div class="col-md-3 col-sm-6" style="margin-bottom:10px"><div class="alert alert-' . $card['state'] . '" style="min-height:128px">';
	echo '<h4 style="margin-top:0">' . escapeOutput($card['title']) . '</h4>';
	echo '<strong style="font-size:22px">' . escapeOutput($card['value']) . '</strong><br>';
	echo '<small>' . escapeOutput($card['detail']) . '</small><br>';
	echo '<a class="btn btn-small btn-primary" style="margin-top:10px" href="index.php?site=' . escapeOutput($card['url']) . '">Öffnen</a>';
	echo '</div></div>';
}
echo '</div>';

echo '<div class="row">';
echo '<div class="col-md-6">';
echo '<div class="panel panel-default"><div class="panel-heading"><strong>Admin-Workflow</strong></div><div class="panel-body">';
$workflow = array(
	array('1', 'Ändern', 'Einstellungen oder Fachseite öffnen und bewusst speichern.'),
	array('2', 'Prüfen', 'Systemdiagnose, Datei-/Kompatibilitätsprüfung oder Simulationstest nutzen.'),
	array('3', 'Nachvollziehen', 'Audit-Log zeigt Admin, Zeitpunkt, Ziel und Kontext.'),
	array('4', 'Wiederholen', 'Jobs, Migrationen oder Imports nur über die vorgesehenen Wiederholfunktionen erneut starten.'),
);
echo '<table class="table table-striped"><tbody>';
foreach ($workflow as $row) {
	echo '<tr><td><span class="badge badge-info">' . escapeOutput($row[0]) . '</span></td><td><strong>' . escapeOutput($row[1]) . '</strong><br><small>' . escapeOutput($row[2]) . '</small></td></tr>';
}
echo '</tbody></table>';
echo '</div></div>';
echo '</div>';

echo '<div class="col-md-6">';
echo '<div class="panel panel-default"><div class="panel-heading"><strong>Schnellzugriffe</strong></div><div class="panel-body">';
$links = array(
	'Systemeinstellungen' => 'all_settings',
	'Datenbank-Migrationen' => 'database-migrations',
	'System-Diagnose' => 'system-diagnostics',
	'DB-Rechte Diagnose' => 'db-permissions-diagnostics',
	'Dateien & Kompatibilität' => 'file-compatibility-diagnostics',
	'Codequalität & Bereinigung' => 'code-quality-diagnostics',
	'Job-Scheduler' => 'job-scheduler',
	'Simulation Test' => 'simulationtest',
	'Importer & externe Daten' => 'import-governance',
	'Ereignisse' => 'domain-events',
	'Audit-Log' => 'admin-audit-log',
);
foreach ($links as $label => $siteId) {
	echo '<a class="btn btn-default" style="margin:0 8px 8px 0" href="index.php?site=' . escapeOutput($siteId) . '">' . escapeOutput($label) . '</a>';
}
echo '</div></div>';
echo '</div>';
echo '</div>';

echo '<div class="panel panel-info"><div class="panel-heading"><strong>Vorschau und Testmodus</strong></div><div class="panel-body">';
echo '<p>Viele kritische Bereiche besitzen bereits einen sicheren Prüfpfad: Simulationstest für Match Engine, Import-Governance für externe Daten, Datenbank-Migrationen mit Retry und Job-Scheduler mit Status. Diese Systemzentrale bündelt sie, statt bestehende Spezialseiten zu ersetzen.</p>';
echo '<ul><li><strong>Simulation:</strong> Tests ausführen, ohne echte Spieltage blind weiterlaufen zu lassen.</li><li><strong>Imports:</strong> Vorschau, Mapping und Feldschutz vor dem Anwenden.</li><li><strong>Migrationen:</strong> Nächsten Schritt oder alle offenen Schritte mit Fehlerstatus ausführen.</li><li><strong>Audit:</strong> kritische Änderungen zeitlich und fachlich zurückverfolgen.</li></ul>';
echo '</div></div>';

if (!$audit['ready']) {
	echo createWarningMessage('Audit-Migration ausstehend', 'Bitte Migration 202607280011 ausführen. Danach werden neue kritische Adminaktionen protokolliert.');
} elseif (count($audit['recent'])) {
	echo '<div class="panel panel-default"><div class="panel-heading"><strong>Letzte Adminänderungen</strong></div><div class="panel-body">';
	echo '<table class="table table-striped"><thead><tr><th>Zeit</th><th>Admin</th><th>Aktion</th><th>Ziel</th><th>Zusammenfassung</th></tr></thead><tbody>';
	foreach ($audit['recent'] as $row) {
		echo '<tr><td>' . escapeOutput(getFormattedDatetime((int) $row['created_at'])) . '</td><td>' . escapeOutput($row['admin_name']) . '</td><td><code>' . escapeOutput($row['action_key']) . '</code></td><td>' . escapeOutput($row['target_type'] . ':' . $row['target_id']) . '</td><td>' . escapeOutput($row['summary']) . '</td></tr>';
	}
	echo '</tbody></table></div></div>';
}

?>
