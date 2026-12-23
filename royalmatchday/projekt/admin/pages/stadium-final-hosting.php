<?php

echo '<h1>' . escapeOutput(getMessage('stadium-final-hosting_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('StadiumFinalHostingService')) {
	throw new Exception('StadiumFinalHostingService not available.');
}

StadiumFinalHostingService::ensureSchema($db);
$flash = '';
$seasonId = isset($_REQUEST['season_id']) ? (int) $_REQUEST['season_id'] : 0;

if (!empty($_POST['sfh_save_cfg']) && empty($admin['r_demo'])) {
	$new = array();
	$new['stadium_final_cl_capacity_min'] = (string) max(10000, (int) ($_POST['stadium_final_cl_capacity_min'] ?? 60000));
	$new['stadium_final_cl_infra_min'] = (string) max(1, min(5, (int) ($_POST['stadium_final_cl_infra_min'] ?? 3)));
	$new['stadium_final_cl_bid_fee'] = (string) max(0, (int) ($_POST['stadium_final_cl_bid_fee'] ?? 5000000));
	$new['stadium_final_cl_prize'] = (string) max(0, (int) ($_POST['stadium_final_cl_prize'] ?? 15000000));
	$new['stadium_final_el_capacity_min'] = (string) max(10000, (int) ($_POST['stadium_final_el_capacity_min'] ?? 40000));
	$new['stadium_final_el_infra_min'] = (string) max(1, min(5, (int) ($_POST['stadium_final_el_infra_min'] ?? 2)));
	$new['stadium_final_el_bid_fee'] = (string) max(0, (int) ($_POST['stadium_final_el_bid_fee'] ?? 3000000));
	$new['stadium_final_el_prize'] = (string) max(0, (int) ($_POST['stadium_final_el_prize'] ?? 8000000));
	$new['stadium_final_sc_capacity_min'] = (string) max(10000, (int) ($_POST['stadium_final_sc_capacity_min'] ?? 30000));
	$new['stadium_final_sc_infra_min'] = (string) max(1, min(5, (int) ($_POST['stadium_final_sc_infra_min'] ?? 2)));
	$new['stadium_final_sc_bid_fee'] = (string) max(0, (int) ($_POST['stadium_final_sc_bid_fee'] ?? 1500000));
	$new['stadium_final_sc_prize'] = (string) max(0, (int) ($_POST['stadium_final_sc_prize'] ?? 4000000));
	try {
		global $conf;
		ConfigFileWriter::getInstance($conf)->saveSettings($new);
		foreach ($new as $k => $v) $conf[$k] = $v;
		$flash = createSuccessMessage(getMessage('alert_save_success'), 'Stadion-Finalkonfiguration gespeichert.');
	} catch (Exception $e) {
		$flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
}
if (!empty($_POST['sfh_override']) && empty($admin['r_demo'])) {
	$seasonIdOv = isset($_POST['season_id']) ? (int) $_POST['season_id'] : 0;
	$competition = isset($_POST['competition']) ? trim((string) $_POST['competition']) : '';
	$teamIdOv = isset($_POST['team_id']) ? (int) $_POST['team_id'] : 0;
	if ($seasonIdOv > 0 && strlen($competition)) {
		StadiumFinalHostingService::setAdminOverride($db, $seasonIdOv, $competition, $teamIdOv);
		$flash = createSuccessMessage(getMessage('alert_save_success'), 'Override gespeichert.');
	}
}

$overview = StadiumFinalHostingService::getAdminOverview($db, $seasonId);
$seasonId = (int) ($overview['season_id'] ?? 0);
$defs = StadiumFinalHostingService::getDefs();
$teams = array();
$tr = $db->querySelect('id,name', 'verein', 'status = 1 ORDER BY name ASC', null, 10000);
while ($t = $tr->fetch_array()) {
	$teams[(int) $t['id']] = (string) $t['name'];
}
$tr->free();

echo $flash;
echo '<form method="post" style="margin-bottom:16px;border:1px solid #333;padding:12px;border-radius:8px;">';
echo '<h3 style="margin-top:0;">Final-Bewerbung: Konfiguration</h3>';
echo '<p class="muted">Feature ist systemseitig immer aktiv. Hier konfigurieren Sie nur Anforderungen, Gebühren und Prämien.</p>';
foreach (array('cl', 'el', 'sc') as $code) {
	$lbl = escapeOutput((string) ($defs[$code]['label'] ?? strtoupper($code)));
	echo '<p><strong>' . $lbl . '</strong> ';
	echo 'Kapazität <input class="input-small" type="number" name="stadium_final_' . $code . '_capacity_min" value="' . (int) getConfig('stadium_final_' . $code . '_capacity_min', (int) $defs[$code]['cap']) . '"> ';
	echo 'Infra <input class="input-mini" type="number" min="1" max="5" name="stadium_final_' . $code . '_infra_min" value="' . (int) getConfig('stadium_final_' . $code . '_infra_min', (int) $defs[$code]['infra']) . '"> ';
	echo 'Gebühr <input class="input-medium" type="number" min="0" step="100000" name="stadium_final_' . $code . '_bid_fee" value="' . (int) getConfig('stadium_final_' . $code . '_bid_fee', (int) $defs[$code]['fee']) . '"> ';
	echo 'Prämie <input class="input-medium" type="number" min="0" step="100000" name="stadium_final_' . $code . '_prize" value="' . (int) getConfig('stadium_final_' . $code . '_prize', (int) $defs[$code]['prize']) . '"></p>';
}
echo '<button class="btn btn-success" type="submit" name="sfh_save_cfg" value="1">Speichern</button>';
echo '</form>';

echo '<h3>Bewerbungen (Saison #' . (int) $seasonId . ')</h3>';
echo '<table class="table table-striped table-bordered"><thead><tr><th>Wettbewerb</th><th>Verein</th><th>Gebühr</th><th>Status</th><th>Score</th></tr></thead><tbody>';
if (!count($overview['bids'])) {
	echo '<tr><td colspan="5">Keine Bewerbungen vorhanden.</td></tr>';
} else {
	foreach ($overview['bids'] as $row) {
		$code = strtolower((string) ($row['competition_code'] ?? ''));
		$lbl = (string) ($defs[$code]['label'] ?? strtoupper($code));
		echo '<tr>';
		echo '<td>' . escapeOutput($lbl) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['team_name'] ?? ('#' . (int) ($row['team_id'] ?? 0)))) . '</td>';
		echo '<td>' . number_format((int) ($row['bid_fee'] ?? 0), 0, ',', ' ') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['status'] ?? 'pending')) . '</td>';
		echo '<td>' . number_format((float) ($row['score'] ?? 0), 2, ',', '.') . '</td>';
		echo '</tr>';
	}
}
echo '</tbody></table>';

echo '<h3>Override setzen</h3>';
echo '<form method="post" class="form-inline">';
echo '<input type="hidden" name="season_id" value="' . (int) $seasonId . '">';
echo '<label>Wettbewerb</label> <select name="competition" class="input-medium">';
foreach (array('cl', 'el', 'sc') as $code) {
	echo '<option value="' . $code . '">' . escapeOutput((string) ($defs[$code]['label'] ?? strtoupper($code))) . '</option>';
}
echo '</select> ';
echo '<label>Verein</label> <select name="team_id" class="input-xxlarge">';
echo '<option value="0">-- Kein Override --</option>';
foreach ($teams as $tid => $tname) {
	echo '<option value="' . (int) $tid . '">' . escapeOutput($tname) . '</option>';
}
echo '</select> ';
echo '<button class="btn btn-primary" type="submit" name="sfh_override" value="1">Override speichern</button>';
echo '</form>';

?>
