<?php

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('HallOfFameService')) {
	throw new Exception('HallOfFameService missing');
}

HallOfFameService::ensureSchema($db);

echo '<h1>' . escapeOutput(getMessage('halloffame_admin_title')) . '</h1>';
echo '<p>' . escapeOutput(getMessage('halloffame_admin_intro')) . '</p>';
echo '<div class="alert alert-info"><strong>Vergabelogik:</strong> Liga-Awards werden pro Liga vergeben. Ballon d’Or, The Best, Goldener Schuh, Kopa-, Yashin- und weitere Welt-Awards werden genau einmal für den gemeinsamen Saisonzyklus aller gleich benannten Saisons vergeben. Die automatische Vergabe startet erst, wenn alle zugehörigen Ligen beendet sind.</div>';

if (isset($_POST['repair_scopes']) && !$admin['r_demo']) {
	$repair = HallOfFameService::repairGlobalAwardScopes($db);
	echo '<div class="alert alert-success">Award-Bereiche bereinigt: '
		. (int) ($repair['removed'] ?? 0) . ' Dubletten entfernt, '
		. (int) ($repair['normalized'] ?? 0) . ' Einträge dem gemeinsamen Saisonzyklus zugeordnet.</div>';
}

if (isset($_POST['run_global']) && !$admin['r_demo']) {
	$sid = (int) ($_POST['global_season_id'] ?? 0);
	$force = !empty($_POST['global_force']);
	$res = HallOfFameService::processGlobalSeasonEnd($website, $db, $sid, $force);
	if (!empty($res['ok'])) {
		echo '<div class="alert alert-success">' . escapeOutput(getMessage('halloffame_admin_run_global_done')) . '</div>';
	} else {
		echo '<div class="alert alert-warning">' . escapeOutput(getMessage('halloffame_admin_run_global_skip')) . '</div>';
	}
}

if (isset($_POST['save_manual']) && !$admin['r_demo']) {
	$code = (string) ($_POST['manual_award'] ?? '');
	$sid = (int) ($_POST['manual_season'] ?? 0);
	$lid = (int) ($_POST['manual_league'] ?? 0);
	$pid = (int) ($_POST['manual_player'] ?? 0);
	$uid = (int) ($_POST['manual_user'] ?? 0);
	$tid = (int) ($_POST['manual_team'] ?? 0);
	$st = (string) ($_POST['manual_stat'] ?? '');
	HallOfFameService::assignWinnerManual($db, $code, $sid, $lid, $pid, $uid, $tid, $st);
	echo '<div class="alert alert-success">' . escapeOutput(getMessage('alert_save_success')) . '</div>';
}

if (isset($_POST['save_desc']) && !$admin['r_demo']) {
	$c = (string) ($_POST['desc_code'] ?? '');
	$d = (string) ($_POST['desc_text'] ?? '');
	if (HallOfFameService::updateAwardDescription($db, $c, $d)) {
		echo '<div class="alert alert-success">' . escapeOutput(getMessage('halloffame_admin_desc_saved')) . '</div>';
	}
}

echo '<p class="muted">' . escapeOutput(getMessage('halloffame_admin_config_hint')) . '</p>';
echo '<p><a class="btn btn-default btn-sm" href="index.php?site=halloffame-award-icons">' . escapeOutput(getMessage('halloffame_award_icons_navlabel')) . '</a> — ' . escapeOutput(getMessage('halloffame_admin_icons_link_hint')) . '</p>';

$seasons = HallOfFameService::getSeasonOptions($db, TRUE);
$awards = HallOfFameService::getAwardRowsFromDb($db);
$defs = HallOfFameService::getAwardDefinitions();

echo '<h3>' . escapeOutput(getMessage('halloffame_admin_run_global')) . '</h3>';
echo '<form method="post" style="margin-bottom:12px"><input type="hidden" name="site" value="' . escapeOutput($site) . '" />'
	. '<button type="submit" name="repair_scopes" value="1" class="btn btn-info">Globale Award-Bereiche prüfen und reparieren</button></form>';
echo '<form method="post" class="form-inline">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<select name="global_season_id" class="form-control">';
foreach ($seasons as $s) {
	echo '<option value="' . (int) $s['id'] . '">' . escapeOutput($s['name']) . '</option>';
}
echo '</select> ';
echo '<label class="checkbox"><input type="checkbox" name="global_force" value="1" /> ' . escapeOutput(getMessage('halloffame_admin_force')) . '</label> ';
echo '<button type="submit" name="run_global" value="1" class="btn btn-warning">' . escapeOutput(getMessage('halloffame_admin_run_global')) . '</button>';
echo '</form>';

echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_admin_manual_title')) . '</h3>';
echo '<form method="post" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<p><select name="manual_award" class="form-control" style="max-width:400px">';
foreach ($defs as $c => $d) {
	echo '<option value="' . escapeOutput($c) . '">' . escapeOutput($d['name']) . '</option>';
}
echo '</select></p>';
echo '<p>Saison: <select name="manual_season" class="form-control">';
foreach ($seasons as $s) {
	echo '<option value="' . (int) $s['id'] . '">' . escapeOutput($s['name']) . '</option>';
}
echo '</select></p>';
echo '<p>' . escapeOutput(getMessage('halloffame_admin_league')) . ': <input type="number" name="manual_league" value="0" class="form-control" style="width:100px;display:inline-block" /></p>';
echo '<p>' . escapeOutput(getMessage('halloffame_admin_player_id')) . ': <input type="number" name="manual_player" value="0" class="form-control" style="width:120px;display:inline-block" /></p>';
echo '<p>' . escapeOutput(getMessage('halloffame_admin_user_id')) . ': <input type="number" name="manual_user" value="0" class="form-control" style="width:120px;display:inline-block" /></p>';
echo '<p>' . escapeOutput(getMessage('halloffame_admin_team_id')) . ': <input type="number" name="manual_team" value="0" class="form-control" style="width:120px;display:inline-block" /></p>';
echo '<p>' . escapeOutput(getMessage('halloffame_admin_stat')) . ': <input type="text" name="manual_stat" class="form-control" style="max-width:400px;display:inline-block" /></p>';
echo '<button type="submit" name="save_manual" value="1" class="btn btn-primary">' . escapeOutput(getMessage('halloffame_admin_save')) . '</button>';
echo '</form>';

echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_admin_edit_desc')) . '</h3>';
echo '<form method="post">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<select name="desc_code" class="form-control" style="max-width:400px">';
foreach ($awards as $a) {
	echo '<option value="' . escapeOutput($a['code']) . '">' . escapeOutput($a['name']) . '</option>';
}
echo '</select><br/>';
echo '<textarea name="desc_text" rows="4" class="form-control" style="max-width:600px;margin-top:8px">';
echo '</textarea><br/>';
echo '<button type="submit" name="save_desc" value="1" class="btn">' . escapeOutput(getMessage('button_save')) . '</button>';
echo '</form>';

echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_admin_list')) . '</h3>';
echo '<table class="table table-striped"><thead><tr><th>Code</th><th>Name</th><th>Bereich</th><th>Modus</th></tr></thead><tbody>';
foreach ($awards as $a) {
	$scopeLabel = ($a['scope'] ?? '') === 'league_only' ? 'Je Liga'
		: ((($a['scope'] ?? '') === 'global_only') ? 'Einmal weltweit' : 'Je internationaler Wettbewerb');
	echo '<tr><td>' . escapeOutput($a['code']) . '</td><td>' . escapeOutput($a['name']) . '</td><td>'
		. escapeOutput($scopeLabel) . '</td><td>' . escapeOutput($a['mode']) . '</td></tr>';
}
echo '</tbody></table>';

?>
