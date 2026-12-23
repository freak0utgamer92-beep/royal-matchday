<?php

$mainTitle = getMessage('player-development-log_navlabel');
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

if (!function_exists('pdl_decode')) {
	function pdl_decode($json) {
		$data = json_decode((string) $json, true);
		return is_array($data) ? $data : array();
	}
	function pdl_changed($before, $after, $key) {
		return isset($before[$key]) || isset($after[$key])
			? (string) ($before[$key] ?? '') !== (string) ($after[$key] ?? '')
			: false;
	}
	function pdl_delta_cell($before, $after, $key, $money = false) {
		$old = $before[$key] ?? null;
		$new = $after[$key] ?? null;
		if ($old === null && $new === null) return '<span class="muted">–</span>';
		$format = function($value) use ($money) {
			if ($money) return number_format((int) $value, 0, ',', '.') . ' €';
			return is_numeric($value) ? number_format((float) $value, 2, ',', '.') : (string) $value;
		};
		$changed = (string) $old !== (string) $new;
		return '<span' . ($changed ? ' class="label label-info"' : '') . '>'
			. escapeOutput($format($old)) . ' → ' . escapeOutput($format($new)) . '</span>';
	}
	function pdl_attribute_changes(array $before, array $after) {
		$a = isset($before['attributes']) && is_array($before['attributes']) ? $before['attributes'] : array();
		$b = isset($after['attributes']) && is_array($after['attributes']) ? $after['attributes'] : array();
		$keys = array_unique(array_merge(array_keys($a), array_keys($b)));
		$count = 0;
		foreach ($keys as $key) if ((string) ($a[$key] ?? '') !== (string) ($b[$key] ?? '')) $count++;
		return $count;
	}
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p class="text-muted">Nachvollziehbare Änderungen durch Pflichtspiele, Saisonabschluss und administrative Datenimporte. Neue FMInside-Nachziehvorgänge werden hier ebenfalls protokolliert.</p>';

$dynamicEnabled = (int) getConfig('marketvalue_dynamic_system_enabled', 0) === 1;
$matchEnabled = (int) getConfig('marketvalue_dynamic_match_enabled', 0) === 1;
echo '<div class="well"><strong>Aktive Marktwertlogik:</strong> Dynamisches System: '
	. ($dynamicEnabled ? '<span class="label label-success">aktiv</span>' : '<span class="label">aus</span>')
	. ' &nbsp; Marktwert nach jedem Ligaspiel: '
	. ($matchEnabled ? '<span class="label label-warning">aktiv</span>' : '<span class="label label-success">aus</span>')
	. ' &nbsp; Saisonabschluss: ' . ($dynamicEnabled ? '<span class="label label-success">aktiv</span>' : '<span class="label">aus</span>')
	. '<br><small>Die Spieltags-Marktwertänderung ist standardmäßig ausgeschaltet. Stärkeentwicklung sammelt weiterhin Leistungspunkte und ändert die Stärke nur beim Erreichen einer Entwicklungsschwelle.</small></div>';

$tableExists = false;
$check = @$db->connection->query("SHOW TABLES LIKE 'core_player_development_run'");
if ($check) { $tableExists = $check->num_rows > 0; $check->free(); }
if (!$tableExists) {
	echo '<div class="alert alert-info">Noch kein Entwicklungsprotokoll vorhanden. Es wird beim nächsten Pflichtspiel oder Saisonabschluss automatisch angelegt.</div>';
	return;
}

$q = trim((string) ($_GET['q'] ?? ''));
$type = trim((string) ($_GET['type'] ?? ''));
$showAll = (string) ($_GET['show'] ?? '') === 'all';
$allowedTypes = array('match','season_end_player','fminside_attribute_import');
if (!in_array($type, $allowedTypes, true)) $type = '';

echo '<form method="get" class="form-inline well">';
echo '<input type="hidden" name="site" value="player-development-log">';
echo '<input type="text" name="q" value="' . escapeOutput($q) . '" placeholder="Spieler suchen …" class="input-xlarge"> ';
echo '<select name="type"><option value="">Alle Anlässe</option>';
$typeLabels = array('match'=>'Pflichtspiel','season_end_player'=>'Saisonabschluss','fminside_attribute_import'=>'FMInside-Nachziehen');
foreach ($typeLabels as $key => $label) echo '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
echo '</select> ';
echo '<label class="checkbox"><input type="checkbox" name="show" value="all"' . ($showAll ? ' checked' : '') . '> auch unveränderte Läufe</label> ';
echo '<button type="submit" class="btn btn-primary">Anzeigen</button></form>';

$where = "R.player_type='senior' AND R.status='completed'";
if ($type !== '') $where .= " AND R.evaluation_type='" . $db->connection->real_escape_string($type) . "'";
if ($q !== '') {
	$safeQ = $db->connection->real_escape_string($q);
	$where .= " AND (P.vorname LIKE '%" . $safeQ . "%' OR P.nachname LIKE '%" . $safeQ . "%' OR P.kunstname LIKE '%" . $safeQ . "%' OR CONCAT(P.vorname,' ',P.nachname) LIKE '%" . $safeQ . "%')";
}
$sql = "SELECT R.*,P.vorname,P.nachname,P.kunstname,V.name AS club_name FROM core_player_development_run R "
	. "LEFT JOIN spieler P ON P.id=R.player_id LEFT JOIN verein V ON V.id=P.verein_id WHERE " . $where
	. " ORDER BY R.started_at DESC,R.id DESC LIMIT 500";
$res = @$db->connection->query($sql);
$rows = array();
if ($res) {
	while ($row = $res->fetch_assoc()) {
		$before = pdl_decode($row['before_json'] ?? '');
		$result = pdl_decode($row['result_json'] ?? '');
		$after = isset($result['after']) && is_array($result['after']) ? $result['after'] : array();
		$changed = pdl_changed($before,$after,'strength') || pdl_changed($before,$after,'market_value')
			|| pdl_changed($before,$after,'attribute_average') || pdl_attribute_changes($before,$after) > 0;
		if (!$showAll && !$changed) continue;
		$row['_before'] = $before; $row['_after'] = $after; $row['_changed'] = $changed;
		$rows[] = $row;
	}
	$res->free();
}

echo '<p><strong>' . count($rows) . '</strong> protokollierte Änderung(en) angezeigt.</p>';
echo '<table class="table table-striped table-bordered"><thead><tr><th>Zeitpunkt</th><th>Spieler / Verein</th><th>Anlass</th><th>Stärke</th><th>Attribute Ø</th><th>Marktwert</th><th>Details</th></tr></thead><tbody>';
if (!count($rows)) echo '<tr><td colspan="7" class="muted">Keine passenden Änderungen gefunden.</td></tr>';
foreach ($rows as $row) {
	$before = $row['_before']; $after = $row['_after'];
	$name = trim((string) ($row['kunstname'] ?? ''));
	if ($name === '') $name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	$evaluation = (string) ($row['evaluation_type'] ?? '');
	$reason = $typeLabels[$evaluation] ?? $evaluation;
	if ($evaluation === 'match') $reason .= ' #' . (int) ($row['source_id'] ?? 0);
	if ($evaluation === 'season_end_player') $reason .= ' · Saison-ID ' . (int) ($row['season_id'] ?? 0);
	$attrChanges = pdl_attribute_changes($before, $after);
	echo '<tr>';
	echo '<td>' . ((int) ($row['started_at'] ?? 0) > 0 ? escapeOutput(date('d.m.Y H:i', (int) $row['started_at'])) : '–') . '</td>';
	echo '<td><strong>' . escapeOutput($name !== '' ? $name : ('Spieler #' . (int) $row['player_id'])) . '</strong><br><small>' . escapeOutput((string) ($row['club_name'] ?? '')) . '</small></td>';
	echo '<td>' . escapeOutput($reason) . '</td>';
	echo '<td>' . pdl_delta_cell($before,$after,'strength') . '</td>';
	echo '<td>' . pdl_delta_cell($before,$after,'attribute_average') . '</td>';
	echo '<td>' . pdl_delta_cell($before,$after,'market_value',true) . '</td>';
	echo '<td>' . ($attrChanges > 0 ? '<span class="label label-info">' . $attrChanges . ' Einzelattribute</span>' : '<span class="muted">keine Einzelattribute</span>') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

?>
