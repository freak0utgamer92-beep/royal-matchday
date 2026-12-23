<?php
/**
 * Admin monitor page for youth scout missions.
 * Shows where clubs send scouts and current mission status.
 */

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) {
	$page = array();
}
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('YouthScoutingMissionService')) {
	require_once(dirname(__FILE__) . '/../../classes/services/YouthScoutingMissionService.class.php');
}
YouthScoutingMissionService::ensureSchema($db);

$title = getMessage('youth-scout-missions_navlabel');
if (!strlen((string) $title) || strpos((string) $title, '???') === 0) {
	$title = 'Jugend: Scout Einsaetze';
}
echo '<h1>' . escapeOutput($title) . '</h1>';

$teamId = isset($_REQUEST['team_id']) ? (int) $_REQUEST['team_id'] : 0;
$status = trim((string) ($_REQUEST['status'] ?? 'all'));
$allowedStatus = array('all', 'running', 'report_ready', 'resolved_signed', 'resolved_rejected', 'resolved_empty', 'cancelled');
if (!in_array($status, $allowedStatus, true)) {
	$status = 'all';
}

$where = '1=1';
$params = array();
if ($teamId > 0) {
	$where .= ' AND m.team_id = %d';
	$params[] = $teamId;
}
if ($status !== 'all') {
	$where .= " AND m.status = '%s'";
	$params[] = $status;
}
$where .= ' ORDER BY m.started_at DESC, m.id DESC';

$rows = array();
$res = $db->querySelect(
	'm.id, m.team_id, m.scout_id, m.country, m.duration_key, m.started_at, m.due_at, m.status, m.fee_paid, m.found_flag, m.created_player_id, m.resolved_at, v.name AS team_name, s.name AS scout_name',
	YouthScoutingMissionService::TABLE_MISSION . ' AS m LEFT JOIN verein AS v ON v.id = m.team_id LEFT JOIN youthscout AS s ON s.id = m.scout_id',
	$where,
	$params,
	500
);
while ($r = $res->fetch_array()) {
	$rows[] = $r;
}
$res->free();

$teams = array();
$tr = $db->querySelect(
	'DISTINCT v.id, v.name',
	YouthScoutingMissionService::TABLE_MISSION . ' AS m INNER JOIN verein AS v ON v.id = m.team_id',
	'1=1 ORDER BY v.name ASC'
);
while ($t = $tr->fetch_array()) {
	$teams[] = $t;
}
$tr->free();

echo '<form method="get" class="form-inline" style="margin:8px 0 14px 0;">';
echo '<input type="hidden" name="site" value="youth-scout-missions" />';
echo '<label style="margin-right:6px;"><strong>Verein</strong></label>';
echo '<select name="team_id" style="min-width:260px;margin-right:10px;">';
echo '<option value="0">Alle</option>';
foreach ($teams as $t) {
	$tid = (int) ($t['id'] ?? 0);
	$sel = ($tid === $teamId) ? ' selected' : '';
	echo '<option value="' . $tid . '"' . $sel . '>' . escapeOutput((string) $t['name']) . ' (#' . $tid . ')</option>';
}
echo '</select>';
echo '<label style="margin-right:6px;"><strong>Status</strong></label>';
echo '<select name="status" style="min-width:180px;margin-right:10px;">';
foreach ($allowedStatus as $st) {
	$sel = ($st === $status) ? ' selected' : '';
	echo '<option value="' . escapeOutput($st) . '"' . $sel . '>' . escapeOutput($st) . '</option>';
}
echo '</select>';
echo '<button type="submit" class="btn btn-primary">Filtern</button>';
echo '</form>';

echo '<table class="table table-striped table-bordered">';
echo '<thead><tr>';
echo '<th>ID</th>';
echo '<th>Verein</th>';
echo '<th>Scout</th>';
echo '<th>Ziel</th>';
echo '<th>Dauer</th>';
echo '<th>Status</th>';
echo '<th>Start</th>';
echo '<th>Faellig</th>';
echo '<th>Erledigt</th>';
echo '<th>Gebuehr</th>';
echo '</tr></thead><tbody>';

if (!count($rows)) {
	echo '<tr><td colspan="10" class="muted">Keine Scout-Einsaetze gefunden.</td></tr>';
}

foreach ($rows as $row) {
	$missionId = (int) ($row['id'] ?? 0);
	$tName = (string) ($row['team_name'] ?? '');
	$sName = (string) ($row['scout_name'] ?? '');
	$country = (string) ($row['country'] ?? '');
	$duration = (string) ($row['duration_key'] ?? '');
	$st = (string) ($row['status'] ?? '');
	$startAt = (int) ($row['started_at'] ?? 0);
	$dueAt = (int) ($row['due_at'] ?? 0);
	$resolvedAt = (int) ($row['resolved_at'] ?? 0);
	$fee = (int) ($row['fee_paid'] ?? 0);

	echo '<tr>';
	echo '<td>' . $missionId . '</td>';
	echo '<td>' . escapeOutput($tName) . ' (#' . (int) ($row['team_id'] ?? 0) . ')</td>';
	echo '<td>' . escapeOutput($sName) . ' (#' . (int) ($row['scout_id'] ?? 0) . ')</td>';
	echo '<td>' . escapeOutput($country) . '</td>';
	echo '<td>' . escapeOutput($duration) . '</td>';
	echo '<td>' . escapeOutput($st) . '</td>';
	echo '<td>' . ($startAt > 0 ? escapeOutput($website->getFormattedDatetime($startAt)) : '-') . '</td>';
	echo '<td>' . ($dueAt > 0 ? escapeOutput($website->getFormattedDatetime($dueAt)) : '-') . '</td>';
	echo '<td>' . ($resolvedAt > 0 ? escapeOutput($website->getFormattedDatetime($resolvedAt)) : '-') . '</td>';
	echo '<td>' . number_format($fee, 0, ',', '.') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

?>
