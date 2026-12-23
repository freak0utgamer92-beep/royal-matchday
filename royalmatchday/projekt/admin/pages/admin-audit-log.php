<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('AdminAuditLogService')) {
	require_once BASE_FOLDER . '/classes/services/AdminAuditLogService.class.php';
}

$filters = array();
$severity = isset($_GET['severity']) ? (string) $_GET['severity'] : '';
$actionKey = isset($_GET['action_key']) ? trim((string) $_GET['action_key']) : '';
if (in_array($severity, array('info','warn','critical'), true)) $filters['severity'] = $severity;
if (strlen($actionKey)) $filters['action_key'] = $actionKey;
$limit = isset($_GET['limit']) ? max(10, min(250, (int) $_GET['limit'])) : 80;

$ready = AdminAuditLogService::tableExists($db);
$rows = $ready ? AdminAuditLogService::latest($db, $limit, $filters) : array();

echo '<h1>Admin-Audit-Log</h1>';
echo '<p class="muted">Nachvollziehbare Chronik kritischer Adminaktionen: Migrationen, Systemeinstellungen und später weitere Fachaktionen wie Löschungen, Geld, Transfers, Wettbewerbe und Massenänderungen.</p>';

if (!$ready) {
	echo createWarningMessage('Audit-Migration ausstehend', 'Bitte Migration 202607280011 ausführen. Danach werden neue kritische Adminaktionen protokolliert.');
	echo '<p><a class="btn btn-primary" href="index.php?site=database-migrations">Datenbank-Migrationen öffnen</a></p>';
	return;
}

echo '<form class="form-inline" method="get" style="margin-bottom:16px">';
echo '<input type="hidden" name="site" value="admin-audit-log">';
echo '<label style="margin-right:8px">Schweregrad</label>';
echo '<select name="severity" class="form-control" style="margin-right:8px"><option value="">Alle</option>';
foreach (array('info' => 'Info', 'warn' => 'Warnung', 'critical' => 'Kritisch') as $key => $label) {
	echo '<option value="' . escapeOutput($key) . '"' . ($severity === $key ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select>';
echo '<label style="margin-right:8px">Aktion</label>';
echo '<input class="form-control" style="margin-right:8px" type="text" name="action_key" value="' . escapeOutput($actionKey) . '" placeholder="z.B. settings.save">';
echo '<label style="margin-right:8px">Limit</label>';
echo '<input class="form-control" style="margin-right:8px;width:90px" type="number" min="10" max="250" name="limit" value="' . (int) $limit . '">';
echo '<button class="btn btn-primary" type="submit">Filtern</button> ';
echo '<a class="btn btn-default" href="index.php?site=admin-audit-log">Zurücksetzen</a>';
echo '</form>';

if (!count($rows)) {
	echo '<div class="alert alert-info">Noch keine passenden Audit-Einträge vorhanden.</div>';
	return;
}

echo '<table class="table table-striped table-bordered"><thead><tr><th>Zeit</th><th>Schwere</th><th>Admin</th><th>Aktion</th><th>Ziel</th><th>Zusammenfassung</th><th>Kontext</th></tr></thead><tbody>';
foreach ($rows as $row) {
	$severityLabel = (string) $row['severity'];
	$badge = $severityLabel === 'critical' ? 'important' : ($severityLabel === 'warn' ? 'warning' : 'info');
	$payload = trim((string) $row['payload_json']);
	$payloadShort = '';
	if (strlen($payload)) {
		$decoded = json_decode($payload, true);
		if (is_array($decoded)) {
			$payloadShort = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
		} else {
			$payloadShort = $payload;
		}
	}
	echo '<tr>';
	echo '<td>' . escapeOutput(getFormattedDatetime((int) $row['created_at'])) . '</td>';
	echo '<td><span class="badge badge-' . $badge . '">' . escapeOutput($severityLabel) . '</span></td>';
	echo '<td>' . escapeOutput($row['admin_name']) . '<br><small>ID ' . (int) $row['admin_id'] . '</small></td>';
	echo '<td><code>' . escapeOutput($row['action_key']) . '</code></td>';
	echo '<td>' . escapeOutput($row['target_type']) . '<br><small>' . escapeOutput($row['target_id']) . '</small></td>';
	echo '<td>' . escapeOutput($row['summary']) . '</td>';
	echo '<td>';
	if (strlen($payloadShort)) {
		echo '<details><summary>anzeigen</summary><pre style="white-space:pre-wrap;max-width:420px">' . escapeOutput($payloadShort) . '</pre></details>';
	} else {
		echo '<span class="muted">-</span>';
	}
	echo '</td></tr>';
}
echo '</tbody></table>';

?>
