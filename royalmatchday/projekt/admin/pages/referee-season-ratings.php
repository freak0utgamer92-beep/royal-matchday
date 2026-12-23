<?php
/******************************************************
 * Übersicht referee_season_eval (Saisonende-Schiris).
 ******************************************************/

$mainTitle = getMessage('referee-season-ratings_navlabel');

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

if (class_exists('RefereeDataService')) {
	RefereeDataService::ensureSchema($db);
}
if (class_exists('RefereeSeasonService')) {
	RefereeSeasonService::ensureSchema($db);
}

$filterSid = isset($_REQUEST['filter_saison']) ? (int) $_REQUEST['filter_saison'] : 0;

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p>' . escapeOutput(getMessage('referee_season_ratings_intro')) . '</p>';

$seasonsRes = $db->querySelect('id, name', 'saison', 'beendet = \'1\' ORDER BY id DESC', null);
echo '<form method="get" class="form-inline mb-3">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<label class="me-2">' . escapeOutput(getMessage('referee_season_ratings_filter_season')) . '</label> ';
echo '<select name="filter_saison" class="form-select d-inline-block w-auto" onchange="this.form.submit()">';
echo '<option value="0">' . escapeOutput(getMessage('referee_season_ratings_all')) . '</option>';
while ($s = $seasonsRes->fetch_array()) {
	$sel = ($filterSid === (int) $s['id']) ? ' selected' : '';
	echo '<option value="' . (int) $s['id'] . '"' . $sel . '>' . escapeOutput($s['name']) . '</option>';
}
$seasonsRes->free();
echo '</select></form>';

$sql = 'SELECT E.*, R.name AS ref_name, S.name AS season_name FROM referee_season_eval AS E'
	. ' INNER JOIN referee AS R ON R.id = E.referee_id'
	. ' INNER JOIN saison AS S ON S.id = E.saison_id'
	. ' WHERE 1=1';
if ($filterSid > 0) {
	$sql .= ' AND E.saison_id = ' . $filterSid;
}
$sql .= ' ORDER BY E.saison_id DESC, R.name ASC LIMIT 500';
$res = @$db->connection->query($sql);

echo '<table class="table table-striped table-sm"><thead><tr>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_referee')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_season')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_matches')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_avg')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_wrong')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_var')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_action')) . '</th>';
echo '<th>' . escapeOutput(getMessage('referee_season_ratings_th_levels')) . '</th>';
echo '</tr></thead><tbody>';

if ($res) {
	while ($row = $res->fetch_array()) {
		echo '<tr>';
		echo '<td>' . escapeOutput($row['ref_name']) . '</td>';
		echo '<td>' . escapeOutput($row['season_name']) . '</td>';
		echo '<td>' . (int) $row['matches_rated'] . '</td>';
		echo '<td>' . escapeOutput($row['avg_rating']) . '</td>';
		echo '<td>' . (int) $row['wrong_decisions'] . '</td>';
		echo '<td>' . (int) $row['var_wrong'] . ' / ' . (int) $row['var_total'] . '</td>';
		echo '<td>' . escapeOutput($row['action']) . '</td>';
		echo '<td>' . escapeOutput($row['level_before']) . ' → ' . escapeOutput($row['level_after']) . '</td>';
		echo '</tr>';
	}
	$res->free();
}

echo '</tbody></table>';
