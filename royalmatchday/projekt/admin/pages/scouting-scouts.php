<?php

require_once(__DIR__ . '/../../classes/services/ScoutingScoutDataService.class.php');

$mainTitle = getMessage('scouting-scouts_navlabel');

$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) $page = array();
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_daten';
if (!$admin['r_admin'] && !$admin['r_demo'] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage('error_access_denied'));
}

function scoutingScoutAdminInt($raw, $default = 0, $min = 0, $max = 100) {
	$v = trim((string) $raw);
	if ($v === '') $v = (string) $default;
	$v = preg_replace('/[^0-9\-]/', '', $v);
	$n = is_numeric($v) ? (int) $v : (int) $default;
	if ($n < $min) $n = $min;
	if ($n > $max) $n = $max;
	return $n;
}

ScoutingScoutDataService::ensureSchema($db);
ScoutingScoutDataService::seedDefaults($db);

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		$action = (string) ($_POST['scout_action'] ?? '');
		if ($action === 'save') {
			$id = scoutingScoutAdminInt($_POST['id'] ?? 0, 0, 0, 999999999);
			$cols = array(
				'name' => trim((string) ($_POST['name'] ?? '')),
				'nationality' => trim((string) ($_POST['nationality'] ?? '')),
				'age' => scoutingScoutAdminInt($_POST['age'] ?? 40, 40, 18, 80),
				'specialization' => trim((string) ($_POST['specialization'] ?? '')),
				'talent_rating' => scoutingScoutAdminInt($_POST['talent_rating'] ?? 70, 70, 1, 99),
				'player_analysis' => scoutingScoutAdminInt($_POST['player_analysis'] ?? 70, 70, 1, 99),
				'youth_rating' => scoutingScoutAdminInt($_POST['youth_rating'] ?? 70, 70, 1, 99),
				'accuracy' => scoutingScoutAdminInt($_POST['accuracy'] ?? 70, 70, 1, 99),
				'network' => scoutingScoutAdminInt($_POST['network'] ?? 70, 70, 1, 99),
				'experience' => scoutingScoutAdminInt($_POST['experience'] ?? 70, 70, 1, 99),
				'salary' => scoutingScoutAdminInt($_POST['salary'] ?? 50000, 50000, 0, 999999999),
				'contract_seasons' => scoutingScoutAdminInt($_POST['contract_seasons'] ?? 2, 2, 1, 10),
				'picture' => trim((string) ($_POST['picture'] ?? '')),
				'regions' => trim((string) ($_POST['regions'] ?? '')),
				'market_status' => ((string) ($_POST['market_status'] ?? 'available') === 'hidden') ? 'hidden' : 'available',
				'updated_at' => getNowAsTimestamp()
			);
			if ($cols['name'] !== '') {
				if ($id > 0) {
					$db->queryUpdate($cols, ScoutingScoutDataService::SCOUT_TABLE, 'id = %d', $id);
				} else {
					$cols['created_at'] = getNowAsTimestamp();
					$db->queryInsert($cols, ScoutingScoutDataService::SCOUT_TABLE);
				}
				$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('scouting_scout_admin_saved')) . '</p>';
			}
		} elseif ($action === 'delete') {
			$id = scoutingScoutAdminInt($_POST['id'] ?? 0, 0, 0, 999999999);
			if ($id > 0) {
				$db->queryUpdate(array('market_status' => 'hidden', 'updated_at' => getNowAsTimestamp()), ScoutingScoutDataService::SCOUT_TABLE, 'id = %d', $id);
				$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('scouting_scout_admin_deleted')) . '</p>';
			}
		}
	}
}

$editScout = null;
$editId = scoutingScoutAdminInt($_GET['edit'] ?? 0, 0, 0, 999999999);
if ($editId > 0) {
	$editScout = ScoutingScoutDataService::getScout($db, $editId);
}

$scouts = array();
$res = $db->querySelect('*', ScoutingScoutDataService::SCOUT_TABLE, '1=1 ORDER BY name ASC', null, 500);
while ($row = $res->fetch_array()) $scouts[] = $row;
$res->free();

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo $flash;
echo '<p><a class="btn btn-secondary" href="?site=scouting-scout-bulk-import">' . escapeOutput(getMessage('scouting-scout-bulk-import_navlabel')) . '</a></p>';

$s = is_array($editScout) ? $editScout : array();
echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="scout_action" value="save">';
echo '<input type="hidden" name="id" value="' . (int) ($s['id'] ?? 0) . '">';
echo '<fieldset><legend>' . escapeOutput(($editScout ? 'Scout bearbeiten' : 'Neuen Scout anlegen')) . '</legend>';
echo '<div class="row">';
$fields = array(
	'name' => 'Name',
	'nationality' => 'Nationalität',
	'age' => 'Alter',
	'specialization' => 'Spezialisierung',
	'talent_rating' => 'Talentbewertung',
	'player_analysis' => 'Spieleranalyse',
	'youth_rating' => 'Jugendscouting',
	'accuracy' => 'Genauigkeit',
	'network' => 'Netzwerk',
	'experience' => 'Erfahrung',
	'salary' => 'Gehalt / Saison',
	'contract_seasons' => 'Vertrag (Saisons)',
	'picture' => 'Bildpfad',
	'regions' => 'Regionen (Name=Wert;Name=Wert)'
);
foreach ($fields as $name => $label) {
	$value = (string) ($s[$name] ?? '');
	$wide = ($name === 'regions' || $name === 'picture') ? 'col-md-6' : 'col-md-3';
	echo '<div class="' . $wide . '"><label><strong>' . escapeOutput($label) . '</strong><input class="form-control" type="text" name="' . escapeOutput($name) . '" value="' . escapeOutput($value) . '"></label></div>';
}
echo '<div class="col-md-3"><label><strong>Status</strong><select class="form-control" name="market_status">';
$status = (string) ($s['market_status'] ?? 'available');
echo '<option value="available"' . ($status === 'available' ? ' selected' : '') . '>Verfügbar</option>';
echo '<option value="hidden"' . ($status === 'hidden' ? ' selected' : '') . '>Ausgeblendet</option>';
echo '</select></label></div>';
echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button> <a class="btn" href="?site=scouting-scouts">Neu</a></div></fieldset></form>';

echo '<table class="table table-striped table-hover"><thead><tr><th>Name</th><th>Land</th><th>Spezialisierung</th><th>Talent</th><th>Analyse</th><th>Jugend</th><th>Genauigkeit</th><th>Netzwerk</th><th>Gehalt</th><th>Status</th><th></th></tr></thead><tbody>';
foreach ($scouts as $row) {
	echo '<tr>';
	echo '<td>' . escapeOutput($row['name']) . '</td>';
	echo '<td>' . escapeOutput($row['nationality']) . '</td>';
	echo '<td>' . escapeOutput($row['specialization']) . '</td>';
	echo '<td>' . (int) $row['talent_rating'] . '</td>';
	echo '<td>' . (int) $row['player_analysis'] . '</td>';
	echo '<td>' . (int) $row['youth_rating'] . '</td>';
	echo '<td>' . (int) $row['accuracy'] . '</td>';
	echo '<td>' . (int) $row['network'] . '</td>';
	echo '<td>' . number_format((int) $row['salary'], 0, ',', '.') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
	echo '<td>' . escapeOutput($row['market_status']) . '</td>';
	echo '<td><a class="btn btn-small" href="?site=scouting-scouts&amp;edit=' . (int) $row['id'] . '">Bearbeiten</a> ';
	echo '<form method="post" style="display:inline" onsubmit="return confirm(\'Scout wirklich ausblenden?\');"><input type="hidden" name="scout_action" value="delete"><input type="hidden" name="id" value="' . (int) $row['id'] . '"><button class="btn btn-small btn-danger" type="submit">Ausblenden</button></form></td>';
	echo '</tr>';
}
echo '</tbody></table>';

?>
