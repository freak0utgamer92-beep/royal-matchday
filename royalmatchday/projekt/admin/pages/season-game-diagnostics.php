<?php

$page = isset($adminpage['season-game-diagnostics'])
	? json_decode($adminpage['season-game-diagnostics'], true)
	: array('permissionrole' => 'r_spiele');
if (!is_array($page)) {
	$page = array('permissionrole' => 'r_spiele');
}
if (!isset($page['permissionrole'])) {
	$page['permissionrole'] = 'r_spiele';
}
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

require_once BASE_FOLDER . '/classes/services/SeasonGameDiagnosticsService.class.php';
$report = SeasonGameDiagnosticsService::run($db);
$summary = (array) $report['summary'];
$readiness = (string) $report['readiness'];

$readinessMap = array(
	'ok' => array('success', 'Saison und Spielpläne sind startklar', 'In den geprüften Strukturen wurden keine Fehler oder Warnungen gefunden.'),
	'warn' => array('warning', 'Saison grundsätzlich nutzbar, Hinweise prüfen', 'Es gibt keine zwingende Blockade, aber mindestens ein Punkt sollte vor Saisonstart kontrolliert werden.'),
	'error' => array('danger', 'Saison oder Spielpläne nicht startklar', 'Mindestens ein Fehler kann Auslosung, Simulation oder Saisonwechsel beschädigen.'),
);
$state = isset($readinessMap[$readiness]) ? $readinessMap[$readiness] : $readinessMap['warn'];

echo '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;">';
echo '<div><h1 style="margin-bottom:4px;">Saison- &amp; Spielplan-Diagnose</h1>';
echo '<p class="muted">Zentrale, rein lesende Prüfung für Profis, Reserve, Jugend, nationale Pokale, internationale Wettbewerbe und die nächste Saison.</p></div>';
echo '<a class="btn btn-primary" href="index.php?site=season-game-diagnostics"><i class="icon-refresh"></i> Erneut prüfen</a>';
echo '</div>';

echo '<div class="alert alert-' . escapeOutput($state[0]) . '" style="margin:14px 0 16px;">';
echo '<strong style="font-size:18px;">' . escapeOutput($state[1]) . '</strong><br>';
echo escapeOutput($state[2]);
echo '</div>';

$summaryMeta = array(
	'error' => array('danger', 'Fehler'),
	'warn' => array('warning', 'Hinweise'),
	'ok' => array('success', 'OK'),
	'info' => array('info', 'Informationen'),
);
echo '<div class="row" style="margin-bottom:16px;">';
foreach ($summaryMeta as $key => $meta) {
	echo '<div class="col-md-3 col-sm-6" style="margin-bottom:8px;"><div class="alert alert-' . $meta[0] . '" style="margin:0;text-align:center;">';
	echo '<strong style="font-size:24px;">' . (int) ($summary[$key] ?? 0) . '</strong><br>' . escapeOutput($meta[1]);
	echo '</div></div>';
}
echo '</div>';

echo '<div class="well" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">';
echo '<a class="btn" href="index.php?site=season-scheduler">Season Scheduler</a>';
echo '<a class="btn" href="index.php?site=season-visibility">Saison-Sichtbarkeit</a>';
echo '<a class="btn" href="index.php?site=cup-match-diagnostics">Pokal-Diagnose</a>';
echo '<a class="btn" href="index.php?site=youth-match-diagnostics">Jugendspiel-Diagnose</a>';
echo '<a class="btn" href="index.php?site=leaguecup-fix-schedule">Liga/Pokal-Termine</a>';
echo '<span class="muted" style="align-self:center;">Diese Seite ändert keine Saison und löscht keine Spiele.</span>';
echo '</div>';

$panelClasses = array('error' => 'danger', 'warn' => 'warning', 'ok' => 'success', 'info' => 'info');
foreach ((array) $report['sections'] as $section) {
	$severity = (string) ($section['severity'] ?? 'info');
	$panelClass = isset($panelClasses[$severity]) ? $panelClasses[$severity] : 'default';
	echo '<div class="panel panel-' . escapeOutput($panelClass) . '" style="margin-bottom:14px;">';
	echo '<div class="panel-heading"><strong>' . escapeOutput((string) $section['title']) . '</strong>';
	echo ' <span class="muted">(' . count((array) $section['items']) . ' Prüfungen)</span></div>';
	echo '<div class="panel-body" style="padding:0;"><div class="table-responsive">';
	echo '<table class="table table-condensed" style="margin:0;background:#fff;">';
	echo '<thead><tr><th style="width:82px;">Status</th><th style="width:250px;">Prüfung</th><th>Ergebnis</th><th style="width:30%;">Fehlerlösung</th></tr></thead><tbody>';
	foreach ((array) $section['items'] as $item) {
		$level = (string) ($item['level'] ?? 'info');
		$badge = isset($panelClasses[$level]) ? $panelClasses[$level] : 'default';
		echo '<tr>';
		echo '<td><span class="label label-' . escapeOutput($badge) . '">' . escapeOutput(strtoupper($level)) . '</span></td>';
		echo '<td><strong>' . escapeOutput((string) ($item['title'] ?? '')) . '</strong></td>';
		echo '<td><div style="white-space:pre-wrap;">' . escapeOutput((string) ($item['detail'] ?? '')) . '</div></td>';
		$solution = trim((string) ($item['solution'] ?? ''));
		echo '<td>' . ($solution !== '' ? escapeOutput($solution) : '<span class="muted">Keine Aktion erforderlich.</span>') . '</td>';
		echo '</tr>';
	}
	echo '</tbody></table></div></div></div>';
}

echo '<div class="alert alert-info"><strong>Was die Diagnose sicher feststellen kann:</strong> '
	. 'Doppelte oder parallele Saisons, fehlende und unausgeglichene Spielpläne, fehlerhafte Paarungen, doppelte Teilnehmer, '
	. 'Terminüberschneidungen, überfällige Spiele und fehlende Scheduler-Komponenten. '
	. 'Sportliche Auslosungsregeln wie Setzlisten werden anhand der gespeicherten Paarungen geprüft; eine Zufallsauslosung lässt sich im Nachhinein nicht mathematisch beweisen.</div>';

