<?php

require_once(__DIR__ . '/../../classes/services/ScoutingPoolDataService.class.php');

$mainTitle = getMessage('scouting-pool_navlabel');

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) $page = array();
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}

function scoutingPoolAdminInt($raw, $default = 0, $min = 0, $max = 999999999) {
	$v = preg_replace('/[^0-9\-]/', '', (string) $raw);
	$n = is_numeric($v) ? (int) $v : (int) $default;
	if ($n < $min) $n = $min;
	if ($n > $max) $n = $max;
	return $n;
}

ScoutingPoolDataService::ensureSchema($db);

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		$action = (string) ($_POST['pool_action'] ?? '');
		if ($action === 'save_source') {
			$id = scoutingPoolAdminInt($_POST['id'] ?? 0, 0, 0);
			$sourceId = ScoutingPoolDataService::saveSource($db, $_POST, $id);
			$importMsg = '';
			if ($sourceId > 0 && !empty($_POST['transfermarkt_url']) && (!empty($_POST['import_transfermarkt']) || !empty($_POST['run_import_now']))) {
				$import = ScoutingPoolDataService::importTransfermarktSource($db, $sourceId, 1000, true);
				$importMsg = ' Transfermarkt-Import: ' . (int) $import['found'] . ' Spieler gefunden, ' . (int) $import['created'] . ' neu, ' . (int) $import['updated'] . ' aktualisiert, ' . (int) $import['skipped'] . ' übersprungen.';
			}
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('scouting_pool_admin_saved') . $importMsg) . '</p>';
		} elseif ($action === 'delete_source') {
			ScoutingPoolDataService::deleteSource($db, scoutingPoolAdminInt($_POST['id'] ?? 0, 0, 0));
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('scouting_pool_admin_deleted')) . '</p>';
		} elseif ($action === 'save_player') {
			$id = scoutingPoolAdminInt($_POST['id'] ?? 0, 0, 0);
			ScoutingPoolDataService::savePlayer($db, $_POST, $id);
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('scouting_pool_admin_saved')) . '</p>';
		} elseif ($action === 'delete_player') {
			ScoutingPoolDataService::deletePlayer($db, scoutingPoolAdminInt($_POST['id'] ?? 0, 0, 0));
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('scouting_pool_admin_deleted')) . '</p>';
		}
	}
}

$editSource = null;
$editPlayer = null;
$editSourceId = scoutingPoolAdminInt($_GET['edit_source'] ?? 0, 0, 0);
$editPlayerId = scoutingPoolAdminInt($_GET['edit_player'] ?? 0, 0, 0);
if ($editSourceId > 0) $editSource = ScoutingPoolDataService::getSource($db, $editSourceId);
if ($editPlayerId > 0) $editPlayer = ScoutingPoolDataService::getPlayer($db, $editPlayerId);

$sources = ScoutingPoolDataService::getSources($db, 500);
$players = ScoutingPoolDataService::getPlayers($db, 500);

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo $flash;
echo '<p><a class="btn btn-secondary" href="?site=scouting-pool-bulk-import">' . escapeOutput(getMessage('scouting-pool-bulk-import_navlabel')) . '</a></p>';

$s = is_array($editSource) ? $editSource : array();
echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="pool_action" value="save_source">';
echo '<input type="hidden" name="id" value="' . (int) ($s['id'] ?? 0) . '">';
echo '<fieldset><legend>' . escapeOutput($editSource ? 'Quelle bearbeiten' : 'Neue Scoutingpool-Quelle') . '</legend><div class="row">';
$sourceFields = array(
	'name' => 'Name',
	'country' => 'Land',
	'category' => 'Kategorie',
	'transfermarkt_url' => 'Transfermarkt-Link'
);
foreach ($sourceFields as $name => $label) {
	$value = (string) ($s[$name] ?? '');
	$wide = ($name === 'transfermarkt_url') ? 'col-md-6' : 'col-md-3';
	echo '<div class="' . $wide . '"><label><strong>' . escapeOutput($label) . '</strong><input class="form-control" type="text" name="' . escapeOutput($name) . '" value="' . escapeOutput($value) . '"></label></div>';
}
echo '<div class="col-md-3"><label><strong>Typ</strong><select class="form-control" name="source_type">';
foreach (array('transfermarkt' => 'Transfermarkt-Link', 'manual' => 'Manuell', 'country_pool' => 'Länderpool') as $value => $label) {
	echo '<option value="' . escapeOutput($value) . '"' . (((string) ($s['source_type'] ?? 'transfermarkt') === $value) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select></label></div>';
echo '<div class="col-md-3"><label><strong>Import-Modus</strong><select class="form-control" name="import_mode">';
foreach (array('manual' => 'Manuell/Bulk', 'preview' => 'Vorschau') as $value => $label) {
	echo '<option value="' . escapeOutput($value) . '"' . (((string) ($s['import_mode'] ?? 'manual') === $value) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select></label></div>';
echo '<div class="col-md-3"><label style="margin-top:24px;"><input type="checkbox" name="import_transfermarkt" value="1" checked> Spieler aus Transfermarkt-Link importieren</label></div>';
echo '<div class="col-md-3"><label><strong>Status</strong><select class="form-control" name="status">';
foreach (array('active' => 'Aktiv', 'hidden' => 'Ausgeblendet') as $value => $label) {
	echo '<option value="' . escapeOutput($value) . '"' . (((string) ($s['status'] ?? 'active') === $value) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select></label></div>';
echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit">Quelle speichern & importieren</button> <button class="btn" type="submit" name="run_import_now" value="1">Import erneut starten</button> <a class="btn" href="?site=scouting-pool">Neu</a></div></fieldset></form>';

$p = is_array($editPlayer) ? $editPlayer : array();
echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="pool_action" value="save_player">';
echo '<input type="hidden" name="id" value="' . (int) ($p['id'] ?? 0) . '">';
echo '<fieldset><legend>' . escapeOutput($editPlayer ? 'Pool-Spieler bearbeiten' : 'Neuen Pool-Spieler anlegen') . '</legend><div class="row">';
echo '<div class="col-md-3"><label><strong>Quelle</strong><select class="form-control" name="source_id"><option value="0">Ohne Quelle</option>';
foreach ($sources as $source) {
	$selected = ((int) ($p['source_id'] ?? 0) === (int) $source['id']) ? ' selected' : '';
	echo '<option value="' . (int) $source['id'] . '"' . $selected . '>' . escapeOutput($source['name']) . '</option>';
}
echo '</select></label></div>';
$playerFields = array(
	'name' => 'Name',
	'age' => 'Alter',
	'position' => 'Position',
	'position_main' => 'Hauptposition',
	'position_second' => 'Nebenposition 1',
	'position_third' => 'Nebenposition 2',
	'nationality' => 'Nationalität',
	'birthdate' => 'Geburtsdatum',
	'height_cm' => 'Größe (cm)',
	'strong_foot' => 'Starker Fuß',
	'external_club_name' => 'Externer Verein',
	'market_value' => 'Marktwert',
	'strength' => 'Stärke',
	'potential' => 'Potential',
	'scouting_status' => 'Scoutingstand',
	'tm_player_id' => 'Transfermarkt-ID',
	'image_url' => 'Bild-URL',
	'transfermarkt_url' => 'Transfermarkt-Link'
);
foreach ($playerFields as $name => $label) {
	$value = (string) ($p[$name] ?? '');
	$wide = ($name === 'transfermarkt_url' || $name === 'image_url') ? 'col-md-6' : 'col-md-3';
	echo '<div class="' . $wide . '"><label><strong>' . escapeOutput($label) . '</strong><input class="form-control" type="text" name="' . escapeOutput($name) . '" value="' . escapeOutput($value) . '"></label></div>';
}
echo '<div class="col-md-3"><label><strong>Pool-Typ</strong><select class="form-control" name="pool_type">';
foreach (array('external' => 'Externer Verein', 'free' => 'Vertragslos', 'youth' => 'Jugendpool') as $value => $label) {
	echo '<option value="' . escapeOutput($value) . '"' . (((string) ($p['pool_type'] ?? 'external') === $value) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select></label></div>';
echo '<div class="col-md-3"><label><strong>Status</strong><select class="form-control" name="status">';
foreach (array('pool_player' => 'Pool-Spieler', 'hidden' => 'Ausgeblendet', 'signed' => 'Verpflichtet') as $value => $label) {
	echo '<option value="' . escapeOutput($value) . '"' . (((string) ($p['status'] ?? 'pool_player') === $value) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select></label></div>';
echo '<div class="col-md-12"><label><strong>Beschreibung</strong><textarea class="form-control" name="description" rows="3">' . escapeOutput((string) ($p['description'] ?? '')) . '</textarea></label></div>';
echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit">Spieler speichern</button> <a class="btn" href="?site=scouting-pool">Neu</a></div></fieldset></form>';

echo '<h2>Quellen</h2>';
echo '<table class="table table-striped table-hover"><thead><tr><th>Name</th><th>Land</th><th>Kategorie</th><th>Spieler</th><th>Link</th><th>Status</th><th></th></tr></thead><tbody>';
foreach ($sources as $source) {
	echo '<tr><td>' . escapeOutput($source['name']) . '</td><td>' . escapeOutput($source['country']) . '</td><td>' . escapeOutput($source['category']) . '</td><td>' . (int) $source['players'] . '</td><td>' . escapeOutput($source['url']) . '</td><td>' . escapeOutput($source['status']) . '</td>';
	echo '<td><a class="btn btn-small" href="?site=scouting-pool&amp;edit_source=' . (int) $source['id'] . '">Bearbeiten</a> <form method="post" style="display:inline" onsubmit="return confirm(\'Quelle ausblenden?\');"><input type="hidden" name="pool_action" value="delete_source"><input type="hidden" name="id" value="' . (int) $source['id'] . '"><button class="btn btn-small btn-danger" type="submit">Ausblenden</button></form></td></tr>';
}
echo '</tbody></table>';

echo '<h2>Pool-Spieler</h2>';
echo '<table class="table table-striped table-hover"><thead><tr><th>Name</th><th>Alter</th><th>Pos</th><th>Nation</th><th>Verein</th><th>Stärke</th><th>Potential</th><th>Marktwert</th><th>Scouting</th><th>Quelle</th><th></th></tr></thead><tbody>';
foreach ($players as $player) {
	$positions = array_filter(array($player['position_main'], $player['position_second'], $player['position_third']));
	$positionLabel = count($positions) ? implode(' / ', $positions) : $player['position'];
	echo '<tr><td>' . escapeOutput($player['name']) . '</td><td>' . (int) $player['age'] . '</td><td>' . escapeOutput($positionLabel) . '</td><td>' . escapeOutput($player['nationality']) . '</td><td>' . escapeOutput($player['club']) . '</td><td>' . (int) $player['strength'] . '</td><td>' . (int) $player['potential'] . '</td><td>' . escapeOutput($player['market_value']) . '</td><td>' . (int) $player['scouting_status'] . '%</td><td>' . escapeOutput($player['source']) . '</td>';
	echo '<td><a class="btn btn-small" href="?site=scouting-pool&amp;edit_player=' . (int) $player['id'] . '">Bearbeiten</a> <form method="post" style="display:inline" onsubmit="return confirm(\'Spieler ausblenden?\');"><input type="hidden" name="pool_action" value="delete_player"><input type="hidden" name="id" value="' . (int) $player['id'] . '"><button class="btn btn-small btn-danger" type="submit">Ausblenden</button></form></td></tr>';
}
echo '</tbody></table>';

?>
