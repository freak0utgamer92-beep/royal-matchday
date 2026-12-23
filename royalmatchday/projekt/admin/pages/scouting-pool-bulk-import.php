<?php

require_once(__DIR__ . '/../../classes/services/ScoutingPoolDataService.class.php');

$mainTitle = getMessage('scouting-pool-bulk-import_navlabel');

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) $page = array();
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}

ScoutingPoolDataService::ensureSchema($db);
$sources = ScoutingPoolDataService::getSources($db, 500);

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['pool_bulk_action'] ?? '') === 'import') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		try {
			$sourceId = (int) ($_POST['source_id'] ?? 0);
			$result = ScoutingPoolDataService::bulkImportPlayers($db, $sourceId, (string) ($_POST['payload'] ?? ''), !empty($_POST['update_existing']));
			$flash = '<p class="alert alert-success">' . escapeOutput(sprintf(getMessage('scouting_pool_bulk_result'), $result['created'], $result['updated'], $result['skipped'])) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput(sprintf(getMessage('scouting_pool_bulk_error'), $e->getMessage())) . '</p>';
		}
	}
}

$template = "1. João Silva\n"
	. "Alter: 18\n"
	. "Position: ST\n"
	. "Nationalität: Brasilien\n"
	. "Verein: FC Porto U19\n"
	. "Marktwert: 4,5 Mio\n"
	. "Stärke: 76\n"
	. "Potential: 91\n"
	. "Scoutingstand: 58\n"
	. "Transfermarkt: https://www.transfermarkt.de/...\n"
	. "Typ: external\n\n"
	. "2. Lucas Santos\n"
	. "Alter: 16\n"
	. "Position: RM\n"
	. "Nationalität: Brasilien\n"
	. "Verein: Santos U20\n"
	. "Marktwert: 1,1 Mio\n"
	. "Stärke: 58\n"
	. "Potential: 93\n"
	. "Scoutingstand: 35\n"
	. "Typ: youth\n\n"
	. "Oder als Zeile:\n"
	. "Miguel Costa;17;ZOM;Portugal;Benfica B;3,2 Mio;72;88;42;https://www.transfermarkt.de/...;external\n";

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('scouting_pool_bulk_intro')) . '</p>';
echo $flash;
echo '<p><a class="btn" href="?site=scouting-pool">Zur Scoutingpool-Verwaltung</a></p>';
echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="pool_bulk_action" value="import">';
echo '<fieldset><legend>Importziel</legend>';
echo '<label><strong>Quelle</strong><select class="form-control" name="source_id">';
echo '<option value="0">Ohne Quelle</option>';
foreach ($sources as $source) {
	$selected = ((int) ($_POST['source_id'] ?? 0) === (int) $source['id']) ? ' selected' : '';
	echo '<option value="' . (int) $source['id'] . '"' . $selected . '>' . escapeOutput($source['name']) . '</option>';
}
echo '</select></label>';
echo '<label><input type="checkbox" name="update_existing" value="1"' . (!empty($_POST['update_existing']) ? ' checked' : '') . '> Bestehende Pool-Spieler aktualisieren</label>';
echo '</fieldset>';
echo '<h3>Importdaten</h3>';
echo '<textarea class="form-control" name="payload" rows="18">' . escapeOutput((string) ($_POST['payload'] ?? '')) . '</textarea>';
echo '<div class="form-actions"><button class="btn btn-primary" type="submit">Pool-Spieler importieren</button></div>';
echo '<h3>Vorlage</h3>';
echo '<textarea class="form-control" rows="18" readonly>' . escapeOutput($template) . '</textarea>';
echo '</form>';

?>
