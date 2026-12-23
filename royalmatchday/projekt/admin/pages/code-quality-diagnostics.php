<?php
$mainTitle = 'Codebereinigung und Qualität';
echo '<h1>' . $mainTitle . '</h1>';
echo '<p class="muted">Read-only Übersicht über deaktivierte Dateien, freie Wettbewerbs-/Status-Strings, sehr große Services und Testlücken. Diese Seite löscht bewusst nichts automatisch.</p>';

if (!$admin['r_admin']) {
	echo createErrorMessage(getMessage('alert_error_title'), getMessage('error_access_denied'), true);
	return;
}

require_once(BASE_FOLDER . '/classes/services/CodeQualityDiagnosticsService.class.php');

$report = CodeQualityDiagnosticsService::buildReport(BASE_FOLDER);
$smokeReport = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['save_snapshot']) && empty($admin['r_demo'])) {
	try {
		CodeQualityDiagnosticsService::saveSnapshot($db, $report);
		echo '<p class="alert alert-success">Snapshot gespeichert.</p>';
	} catch (Throwable $e) {
		echo '<p class="alert alert-danger">Snapshot konnte nicht gespeichert werden: ' . escapeOutput($e->getMessage()) . '</p>';
	}
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['run_smoke_tests'])) {
	$smokeReport = CodeQualityDiagnosticsService::runSmokeTests(BASE_FOLDER);
}

$summary = $report['summary'];
echo '<div class="row" style="margin-bottom:16px">';
$cards = array(
	array('Altdateien', (int) $summary['legacy_files'], 'warning'),
	array('Status-Strings', (int) $summary['state_literal_hits'], 'info'),
	array('Große Services', (int) $summary['large_services'], 'warning'),
	array('Tests', $summary['test_status'] === 'present' ? 'vorhanden' : 'fehlen', $summary['test_status'] === 'present' ? 'success' : 'danger'),
);
foreach ($cards as $card) {
	echo '<div class="col-md-3 col-sm-6"><div class="alert alert-' . $card[2] . '"><strong style="font-size:22px">' . escapeOutput((string) $card[1]) . '</strong><br>' . escapeOutput($card[0]) . '</div></div>';
}
echo '</div>';

echo '<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px">';
echo '<form method="post" style="margin:0"><button class="btn btn-primary" name="save_snapshot" value="1">Qualitäts-Snapshot speichern</button></form>';
echo '<form method="post" style="margin:0"><button class="btn btn-warning" name="run_smoke_tests" value="1"><i class="icon-ok"></i> Smoke-Tests ausführen</button></form>';
echo '</div>';

if (is_array($smokeReport)) {
	$alertClass = $smokeReport['failed'] > 0 ? 'danger' : 'success';
	echo '<div class="alert alert-' . $alertClass . '">';
	echo '<strong>Smoke-Tests: ' . escapeOutput($smokeReport['status']) . '</strong> — '
		. (int) $smokeReport['passed'] . ' bestanden, ' . (int) $smokeReport['failed'] . ' fehlgeschlagen.';
	echo '</div>';
	echo '<table class="table table-striped"><thead><tr><th>Status</th><th>Test</th><th>Prüfung</th></tr></thead><tbody>';
	foreach ($smokeReport['tests'] as $test) {
		echo '<tr><td><span class="label label-' . ($test['ok'] ? 'success' : 'danger') . '">'
			. ($test['ok'] ? 'OK' : 'FEHLER') . '</span></td><td>'
			. escapeOutput($test['title']) . '</td><td>' . escapeOutput($test['detail']) . '</td></tr>';
	}
	echo '</tbody></table>';
}

echo '<h2>Deaktivierte und verdächtige Altdateien</h2>';
if (!count($report['legacy_files'])) {
	echo '<p class="muted">Keine Altdateien im Produktivbaum gefunden.</p>';
} else {
	echo '<table class="table table-striped"><thead><tr><th>Datei</th><th>Größe</th><th>Empfehlung</th></tr></thead><tbody>';
	foreach ($report['legacy_files'] as $row) {
		echo '<tr><td><code>' . escapeOutput($row['file']) . '</code></td><td>' . number_format((int) $row['size'], 0, ',', '.') . ' B</td><td>' . escapeOutput($row['recommendation']) . '</td></tr>';
	}
	echo '</tbody></table>';
}

echo '<h2>Freie Wettbewerbs-Strings</h2>';
echo '<p class="muted">Neue Logik soll <code>CompetitionType</code> und <code>WorkflowStatus</code> verwenden. Die Trefferliste zeigt Stellen, die später schrittweise ersetzt werden können.</p>';
if (!count($report['string_literals'])) {
	echo '<p class="muted">Keine Treffer gefunden.</p>';
} else {
	echo '<table class="table table-striped"><thead><tr><th>Datei</th><th>Treffer</th></tr></thead><tbody>';
	foreach ($report['string_literals'] as $row) {
		echo '<tr><td><code>' . escapeOutput($row['file']) . '</code></td><td>' . (int) $row['hits'] . '</td></tr>';
	}
echo '</tbody></table>';
}

echo '<h2>Freie Status- und Phasen-Strings</h2>';
echo '<p class="muted">Diese Liste ist eine schrittweise Refactoring-Warteschlange. Ein Treffer ist nicht automatisch ein Fehler; angefasste Fachlogik soll jedoch die passende zentrale Typklasse verwenden.</p>';
if (!count($report['state_literals'])) {
	echo '<p class="muted">Keine Treffer gefunden.</p>';
} else {
	echo '<table class="table table-striped"><thead><tr><th>Datei</th><th>Treffer</th></tr></thead><tbody>';
	foreach ($report['state_literals'] as $row) {
		echo '<tr><td><code>' . escapeOutput($row['file']) . '</code></td><td>' . (int) $row['hits'] . '</td></tr>';
	}
	echo '</tbody></table>';
}

echo '<h2>Sehr große Services</h2>';
echo '<p class="muted">Diese Kandidaten sollten nicht sofort umgebaut werden. Erst Schnittstellen und Tests festlegen, dann Lesen/Berechnen/Schreiben/Präsentation trennen.</p>';
if (!count($report['large_services'])) {
	echo '<p class="muted">Keine auffällig großen Services gefunden.</p>';
} else {
	echo '<table class="table table-striped"><thead><tr><th>Datei</th><th>Zeilen</th><th>Größe</th><th>Hinweise</th></tr></thead><tbody>';
	foreach ($report['large_services'] as $row) {
		echo '<tr><td><code>' . escapeOutput($row['file']) . '</code></td><td>' . (int) $row['lines'] . '</td><td>' . number_format((int) $row['size'], 0, ',', '.') . ' B</td><td>' . escapeOutput($row['responsibilities']) . '</td></tr>';
	}
	echo '</tbody></table>';
}

echo '<h2>Test-Prioritäten</h2>';
echo '<p>Status: <strong>' . escapeOutput($report['tests']['status']) . '</strong>, PHPUnit-Konfiguration: ' . ($report['tests']['phpunit_config'] ? 'ja' : 'nein') . ', Testdateien: ' . (int) $report['tests']['file_count'] . '</p>';
echo '<div class="alert alert-info">';
echo '<strong>Wo liegen die Tests?</strong><br>';
echo '<code>phpunit.xml.dist</code><br>';
echo '<code>tests/bootstrap.php</code><br>';
echo '<code>tests/CriticalSystemSmokeTest.php</code><br>';
echo 'CLI, falls PHPUnit auf dem Server/ lokal vorhanden ist: <code>vendor/bin/phpunit -c phpunit.xml.dist</code>. ';
echo 'Der Button oben führt zusätzlich einen kleinen Admin-Smoke-Test ohne PHPUnit aus.';
echo '</div>';
echo '<ul>';
foreach ($report['tests']['priority'] as $line) {
	echo '<li>' . escapeOutput($line) . '</li>';
}
echo '</ul>';

echo '<h2>Konstanten-Basis</h2>';
echo '<ul>';
$constantLabels = array(
	'competition_type' => 'CompetitionType',
	'workflow_status' => 'WorkflowStatus',
	'transfer_status' => 'TransferStatus',
	'contract_status' => 'ContractStatus',
	'player_squad_level' => 'PlayerSquadLevel',
	'match_status' => 'MatchStatus',
	'building_status' => 'BuildingStatus',
	'finance_transaction_type' => 'FinanceTransactionType',
	'scouting_status' => 'ScoutingStatus',
	'season_phase' => 'SeasonPhase',
);
foreach ($constantLabels as $key => $label) {
	echo '<li>' . escapeOutput($label) . ': ' . (!empty($report['constants'][$key]) ? 'vorhanden' : 'fehlt') . '</li>';
}
echo '</ul>';
?>
