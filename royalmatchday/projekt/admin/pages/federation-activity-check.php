<?php

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}

$seasonId = isset($_REQUEST['season_id']) ? (int) $_REQUEST['season_id'] : 0;
$flash = '';
$canWrite = empty($admin['r_demo']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_rules'])) {
	if (!$canWrite) {
		$flash = '<p class="alert alert-danger">Im Demo-Modus sind keine Änderungen möglich.</p>';
	} else {
		$ok = FormationInactivityService::saveRules($db, array(
			'streak_warning' => (int) ($_POST['streak_warning'] ?? 2),
			'streak_dismiss' => (int) ($_POST['streak_dismiss'] ?? 3),
			'season_observation' => (int) ($_POST['season_observation'] ?? 3),
			'season_warning' => (int) ($_POST['season_warning'] ?? 4),
			'season_dismiss' => (int) ($_POST['season_dismiss'] ?? 5),
			'exclude_absence' => isset($_POST['exclude_absence']) ? 1 : 0,
			'national_enabled' => isset($_POST['national_enabled']) ? 1 : 0,
			'auto_dismiss' => isset($_POST['auto_dismiss']) ? 1 : 0,
		));
		$flash = $ok
			? '<p class="alert alert-success">Aktivitätsregeln wurden gespeichert.</p>'
			: '<p class="alert alert-danger">Regeln konnten nicht gespeichert werden. Bitte zuerst Migration 202608250004 ausführen.</p>';
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_exempt'])) {
	if (!$canWrite) {
		$flash = '<p class="alert alert-danger">Im Demo-Modus sind keine Änderungen möglich.</p>';
	} else {
		$ok = FormationInactivityService::setExempt(
			$db,
			(int) ($_POST['team_id'] ?? 0),
			(int) ($_POST['season_cycle_id'] ?? 0),
			(string) ($_POST['manager_type'] ?? 'club'),
			(int) ($_POST['exempt'] ?? 0)
		);
		$flash = $ok ? '<p class="alert alert-success">Ausnahmestatus wurde aktualisiert.</p>' : '<p class="alert alert-danger">Ausnahmestatus konnte nicht gespeichert werden.</p>';
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_check'])) {
	if (!$canWrite) {
		$flash = '<p class="alert alert-danger">Im Demo-Modus sind keine Änderungen möglich.</p>';
	} else {
		$res = FormationInactivityService::enforceDismissals($website, $db, $seasonId);
		$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('federation_activity_check_admin_run_done', array(
			(int) ($res['dismissed_clubs'] ?? 0), (int) ($res['dismissed_national'] ?? 0)
		))) . '</p>';
	}
}

$report = FormationInactivityService::buildReport($db, $seasonId);
$seasonId = (int) ($report['season_id'] ?? 0);
$cycleId = (int) ($report['season_cycle_id'] ?? 0);
$rules = $report['rules'] ?? FormationInactivityService::getRules($db);

$renderRows = function($rows, $managerType) use ($site, $seasonId, $cycleId) {
	echo '<div class="table-responsive"><table class="table table-striped table-sm">';
	echo '<thead><tr><th>Team / Manager</th><th>Abgaben</th><th>Abwesenheits-KI</th><th>Serie</th><th>Saison</th><th>Status</th><th>Admin</th></tr></thead><tbody>';
	if (!count($rows)) {
		echo '<tr><td colspan="7" class="muted">Keine aktiven Einträge.</td></tr>';
	} else {
		foreach ($rows as $row) {
			$statusKey = (string) ($row['status'] ?? 'active');
			$statusLabel = array('active'=>'Aktiv','notice'=>'Hinweis','warning'=>'Beobachtung','critical'=>'Letzte Warnung','dismissed'=>'Entlassung fällig');
			$statusClass = $statusKey === 'active' ? 'success' : (in_array($statusKey, array('notice','warning'), true) ? 'warning' : 'important');
			echo '<tr>';
			echo '<td><strong>' . escapeOutput((string) ($row['team_name'] ?? '')) . '</strong><br><span class="muted">' . escapeOutput((string) ($row['manager_name'] ?? '')) . '</span></td>';
			echo '<td>' . (int) ($row['lineups_submitted'] ?? 0) . ' / ' . (int) ($row['matches_total'] ?? 0) . '</td>';
			echo '<td>' . (int) ($row['absence_ai_count'] ?? 0) . '</td>';
			echo '<td>' . (int) ($row['miss_streak'] ?? 0) . '</td>';
			echo '<td>' . (int) ($row['miss_total'] ?? 0) . '</td>';
			echo '<td><span class="label label-' . $statusClass . '">' . escapeOutput($statusLabel[$statusKey] ?? $statusKey) . '</span></td>';
			echo '<td><form method="post" style="margin:0"><input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="season_id" value="' . $seasonId . '"><input type="hidden" name="season_cycle_id" value="' . $cycleId . '"><input type="hidden" name="team_id" value="' . (int) $row['team_id'] . '"><input type="hidden" name="manager_type" value="' . escapeOutput($managerType) . '"><input type="hidden" name="exempt" value="' . (!empty($row['exempt']) ? 0 : 1) . '"><button class="btn btn-small ' . (!empty($row['exempt']) ? 'btn-warning' : '') . '" name="toggle_exempt" value="1">' . (!empty($row['exempt']) ? 'Ausnahme aufheben' : 'Vom Check ausnehmen') . '</button></form></td>';
			echo '</tr>';
		}
	}
	echo '</tbody></table></div>';
};

echo '<h1>' . escapeOutput(getMessage('federation-activity-check-admin_navlabel')) . '</h1>';
echo '<p class="muted">Spielweltweite Aufstellungsabgaben, Warnstufen und Entlassungen verwalten.</p>';
echo $flash;

echo '<div class="well"><h3>Aktivitätsregeln</h3><form method="post">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="season_id" value="' . $seasonId . '">';
echo '<div class="row-fluid">';
$fields = array(
	'streak_warning' => 'Warnung ab Folge-Nichtabgaben',
	'streak_dismiss' => 'Entlassung bei Folge-Nichtabgaben',
	'season_observation' => 'Beobachtung ab Saison-Nichtabgaben',
	'season_warning' => 'Letzte Warnung ab Saison-Nichtabgaben',
	'season_dismiss' => 'Entlassung bei Saison-Nichtabgaben',
);
foreach ($fields as $name => $label) {
	echo '<label style="display:inline-block;width:185px;margin:0 12px 12px 0">' . escapeOutput($label) . '<input class="input-small" style="display:block;margin-top:4px" type="number" min="1" max="50" name="' . $name . '" value="' . (int) ($rules[$name] ?? 0) . '"></label>';
}
echo '</div>';
echo '<label class="checkbox"><input type="checkbox" name="exclude_absence" value="1" ' . (!empty($rules['exclude_absence']) ? 'checked' : '') . '> Offizielle Abwesenheit ausnehmen</label>';
echo '<label class="checkbox"><input type="checkbox" name="national_enabled" value="1" ' . (!empty($rules['national_enabled']) ? 'checked' : '') . '> Nationaltrainer prüfen</label>';
echo '<label class="checkbox"><input type="checkbox" name="auto_dismiss" value="1" ' . (!empty($rules['auto_dismiss']) ? 'checked' : '') . '> Automatische Entlassung aktiv</label>';
echo '<button type="submit" name="save_rules" value="1" class="btn btn-primary" style="margin-top:10px">Regeln speichern</button></form></div>';

echo '<form method="post" class="form-inline" style="margin-bottom:12px"><input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<label style="margin-right:8px">Saison-ID</label><input type="number" class="form-control" name="season_id" value="' . $seasonId . '" style="width:120px;margin-right:8px">';
echo '<button type="submit" name="reload" value="1" class="btn btn-default" style="margin-right:6px">Anzeigen</button>';
echo '<button type="submit" name="run_check" value="1" class="btn btn-danger">Globalen Sicherheitscheck ausführen</button></form>';

echo '<h3>Profi-Manager</h3>';
$renderRows($report['clubs'], 'club');
echo '<h3>Nationaltrainer</h3>';
$renderRows($report['national'], 'national');

?>
