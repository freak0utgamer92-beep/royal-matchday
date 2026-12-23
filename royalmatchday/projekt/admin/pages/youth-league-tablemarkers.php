<?php
/******************************************************
 * Jugendligen: Tabellenmarkierungen (Farben, Plätze, Text).
 * Eigene Tabelle youth_tabelle_markierung — unabhängig von Profi-liga / tabelle_markierung.
 ******************************************************/

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('YouthLeagueDataService')) {
	throw new Exception('YouthLeagueDataService not available.');
}
YouthLeagueDataService::ensureSchema($db);

function yltm_txt($key, $fallback) {
	$t = getMessage($key);
	if (!is_string($t) || $t === '' || strpos($t, '???') === 0) {
		return (string) $fallback;
	}
	return $t;
}

echo '<h1>' . escapeOutput(yltm_txt('youth_league_tablemarkers_navlabel', 'Jugendligen: Tabellenmarkierungen')) . '</h1>';
echo '<p class="muted">' . escapeOutput(yltm_txt('youth_league_tablemarkers_intro', 'Farben und Bezeichnungen (z. B. Meister, Aufstieg, Abstieg) nur für die Jugend-Tabelle. Keine Kopplung an die Profi-Liga — hier trägst du ein, was in der Jugendliga angezeigt werden soll.')) . '</p>';
echo '<p class="muted"><strong>Hinweis:</strong> ' . escapeOutput(yltm_txt('youth_league_tablemarkers_note_own_table', 'Die Daten liegen in der eigenen Tabelle youth_tabelle_markierung. Frühere Einträge über die Profi-Liga (tabelle_markierung) gelten für die Jugend-Tabelle nicht mehr — bitte Markierungen hier pro Jugendliga neu anlegen.')) . '</p>';

$leagueId = isset($_REQUEST['youth_league_id']) ? (int) $_REQUEST['youth_league_id'] : 0;
$show = isset($_REQUEST['show']) ? (string) $_REQUEST['show'] : '';

$youthLeagues = array();
$resYL = $db->querySelect('id,land,name,level', YouthLeagueDataService::T_LEAGUE, '1=1 ORDER BY land ASC, level ASC, sort_order ASC, name ASC');
while ($r = $resYL->fetch_array()) {
	$youthLeagues[] = $r;
}
$resYL->free();

if ($leagueId < 1 && count($youthLeagues)) {
	$leagueId = (int) ($youthLeagues[0]['id'] ?? 0);
}

$selectedYL = null;
foreach ($youthLeagues as $yl) {
	if ((int) ($yl['id'] ?? 0) === (int) $leagueId) {
		$selectedYL = $yl;
		break;
	}
}

if ($admin['r_demo']) {
	if ($show === 'save_marker' || $show === 'delete_marker' || $show === 'delete_all' || $show === 'import_from_liga') {
		echo createErrorMessage(getMessage('validationerror_no_changes_as_demo'), '', true);
		$show = '';
	}
}

$tMarker = YouthLeagueDataService::T_TABLE_MARKER;

if ($show === 'save_marker') {
	$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
	$bezeichnung = isset($_POST['bezeichnung']) ? trim((string) $_POST['bezeichnung']) : '';
	$farbe = isset($_POST['farbe']) ? trim((string) $_POST['farbe']) : '#ffffff';
	$von = isset($_POST['platz_von']) ? (int) $_POST['platz_von'] : 1;
	$bis = isset($_POST['platz_bis']) ? (int) $_POST['platz_bis'] : $von;

	if ($leagueId < 1) {
		echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_err_league', 'Jugendliga nicht gefunden.'), true);
	} elseif ($bezeichnung === '' || $von < 1 || $bis < 1 || $bis < $von) {
		echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_err_validation', 'Bitte Bezeichnung + gültigen Platzbereich angeben.'), true);
	} else {
		$data = array(
			'youth_league_id' => (string) $leagueId,
			'bezeichnung' => $bezeichnung,
			'farbe' => $farbe,
			'platz_von' => (string) $von,
			'platz_bis' => (string) $bis,
		);
		if ($id > 0) {
			$db->queryUpdate($data, $tMarker, 'id = %d AND youth_league_id = %d', array($id, $leagueId));
		} else {
			$db->queryInsert($data, $tMarker);
		}
		echo createSuccessMessage(getMessage('alert_save_success'), yltm_txt('youth_league_tablemarkers_saved', 'Markierung gespeichert.'), true);
	}
}

if ($show === 'delete_marker') {
	$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
	if ($id > 0 && $leagueId > 0) {
		$db->queryDelete($tMarker, 'id = %d AND youth_league_id = %d', array($id, $leagueId));
		echo createSuccessMessage(getMessage('alert_delete_success'), yltm_txt('youth_league_tablemarkers_deleted', 'Markierung gelöscht.'), true);
	}
}

if ($show === 'delete_all') {
	if ($leagueId > 0) {
		$db->queryDelete($tMarker, 'youth_league_id = %d', $leagueId);
		echo createSuccessMessage(getMessage('alert_delete_success'), yltm_txt('youth_league_tablemarkers_deleted_all', 'Alle Markierungen dieser Jugendliga wurden gelöscht.'), true);
	}
}

if ($show === 'import_from_liga') {
	if ($leagueId < 1) {
		echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_err_league', 'Jugendliga nicht gefunden.'), true);
	} else {
		$ret = YouthLeagueDataService::importYouthTableMarkersFromSeniorLiga($db, $leagueId);
		if (empty($ret['ok'])) {
			$err = isset($ret['error']) ? (string) $ret['error'] : '';
			if ($err === 'no_map') {
				echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_import_err_map', 'Keine passende Profi-Liga gefunden (Land/Name der Jugendliga).'), true);
			} elseif ($err === 'empty_src') {
				echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_import_empty_src', 'Für die zugeordnete Profi-Liga sind keine Tabellenmarkierungen hinterlegt.'), true);
			} else {
				echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_import_err_generic', 'Import nicht möglich.'), true);
			}
		} else {
			$n = (int) ($ret['imported'] ?? 0);
			echo createSuccessMessage(getMessage('alert_save_success'), sprintf(yltm_txt('youth_league_tablemarkers_import_ok', '%d Markierungen von der Profi-Liga übernommen (bisherige Jugend-Markierungen dieser Liga wurden ersetzt).'), $n), true);
		}
	}
}

echo '<form method="get" class="form-horizontal" action="' . escapeOutput($_SERVER['PHP_SELF']) . '">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<div class="mb-2">';
echo '<label class="control-label" for="youth_league_id"><strong>' . escapeOutput(yltm_txt('youth_league_tablemarkers_select', 'Jugendliga')) . '</strong></label>';
echo '<div class="controls">';
echo '<select class="form-select" id="youth_league_id" name="youth_league_id" onchange="this.form.submit()">';
foreach ($youthLeagues as $yl) {
	$id = (int) ($yl['id'] ?? 0);
	$label = (string) ($yl['land'] ?? '') . ' - ' . (string) ($yl['name'] ?? '') . ' (Stufe ' . (int) ($yl['level'] ?? 1) . ')';
	echo '<option value="' . $id . '"' . ($id === $leagueId ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select>';
echo '</div></div></form>';

if (!$selectedYL) {
	echo createErrorMessage(getMessage('alert_error_title'), yltm_txt('youth_league_tablemarkers_err_league', 'Jugendliga nicht gefunden.'), true);
	return;
}

echo '<div class="well" style="margin-top:16px;padding:12px 14px;">';
echo '<h4 style="margin:0 0 8px;">' . escapeOutput(yltm_txt('youth_league_tablemarkers_import_title', 'Import von der Profi-Liga')) . '</h4>';
echo '<p class="muted" style="margin-bottom:10px;">' . escapeOutput(yltm_txt('youth_league_tablemarkers_import_desc', 'Sucht die Profi-Liga mit gleichem Land/ähnlichem Namen und kopiert deren Tabellenmarkierungen in diese Jugendliga. Ersetzt alle bisherigen Jugend-Markierungen für die ausgewählte Liga.')) . '</p>';
echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" style="margin:0;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="youth_league_id" value="' . (int) $leagueId . '">';
echo '<input type="hidden" name="show" value="import_from_liga">';
echo '<button type="submit" class="btn btn-info" onclick="return confirm(' . "'" . escapeOutput(yltm_txt('youth_league_tablemarkers_import_confirm_js', 'Alle Jugend-Markierungen dieser Liga löschen und die Markierungen der zugeordneten Profi-Liga importieren?')) . "'" . ');">' . escapeOutput(yltm_txt('youth_league_tablemarkers_import_btn', 'Von Profi-Liga übernehmen')) . '</button>';
echo '</form>';
echo '</div>';

$markers = array();
$mRes = $db->querySelect('id,bezeichnung,farbe,platz_von,platz_bis', $tMarker, 'youth_league_id = %d ORDER BY platz_von ASC, id ASC', $leagueId);
while ($m = $mRes->fetch_array()) {
	$markers[] = $m;
}
$mRes->free();

echo '<h4 style="margin-top:14px;">' . escapeOutput(yltm_txt('youth_league_tablemarkers_list', 'Markierungen')) . '</h4>';
echo '<table class="table table-striped table-bordered">';
echo '<thead><tr><th>Bezeichnung</th><th>Platz</th><th>Farbe</th><th style="width:220px;">Aktion</th></tr></thead><tbody>';
if (!count($markers)) {
	echo '<tr><td colspan="4" class="muted">' . escapeOutput(yltm_txt('youth_league_tablemarkers_empty', 'Keine Markierungen vorhanden.')) . '</td></tr>';
} else {
	foreach ($markers as $m) {
		$mid = (int) ($m['id'] ?? 0);
		echo '<tr>';
		echo '<td>' . escapeOutput((string) ($m['bezeichnung'] ?? '')) . '</td>';
		echo '<td>' . (int) ($m['platz_von'] ?? 0) . ' - ' . (int) ($m['platz_bis'] ?? 0) . '</td>';
		echo '<td><span style="display:inline-block;width:14px;height:14px;border-radius:3px;border:1px solid #aaa;background:' . escapeOutput((string) ($m['farbe'] ?? '#fff')) . ';"></span> ' . escapeOutput((string) ($m['farbe'] ?? '')) . '</td>';
		echo '<td>';
		echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" style="display:inline;">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
		echo '<input type="hidden" name="youth_league_id" value="' . (int) $leagueId . '">';
		echo '<input type="hidden" name="show" value="delete_marker">';
		echo '<input type="hidden" name="id" value="' . (int) $mid . '">';
		echo '<button type="submit" class="btn btn-danger btn-small" onclick="return confirm(\'Markierung wirklich löschen?\');">Löschen</button>';
		echo '</form>';
		echo '</td>';
		echo '</tr>';
	}
}
echo '</tbody></table>';

echo '<h4 style="margin-top:14px;">' . escapeOutput(yltm_txt('youth_league_tablemarkers_add', 'Markierung anlegen')) . '</h4>';
echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="youth_league_id" value="' . (int) $leagueId . '">';
echo '<input type="hidden" name="show" value="save_marker">';
echo '<div class="row" style="margin-bottom:10px;">';
echo '  <div class="span4"><label><strong>Bezeichnung</strong></label><input class="form-control" name="bezeichnung" required placeholder="z. B. Meister, Aufstieg, Absteiger"></div>';
echo '  <div class="span2"><label><strong>Von</strong></label><input class="form-control" type="number" name="platz_von" min="1" value="1" required></div>';
echo '  <div class="span2"><label><strong>Bis</strong></label><input class="form-control" type="number" name="platz_bis" min="1" value="1" required></div>';
echo '  <div class="span2"><label><strong>Farbe</strong></label><input class="form-control" type="color" name="farbe" value="#ffffff" required></div>';
echo '</div>';
echo '<div class="form-actions"><button type="submit" class="btn btn-primary">Speichern</button></div>';
echo '</form>';

echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" style="margin-top:10px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="youth_league_id" value="' . (int) $leagueId . '">';
echo '<input type="hidden" name="show" value="delete_all">';
echo '<button type="submit" class="btn btn-danger" onclick="return confirm(\'Wirklich ALLE Markierungen dieser Jugendliga löschen?\');">Alle Markierungen löschen</button>';
echo '</form>';

?>
