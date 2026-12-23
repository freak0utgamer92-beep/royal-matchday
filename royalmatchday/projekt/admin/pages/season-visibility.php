<?php
/******************************************************
 * Admin: Welche Saison(en) gelten als aktiv sichtbar vs. Hintergrund / Archiv.
 ******************************************************/

$page = isset($adminpage['season-visibility']) ? json_decode($adminpage['season-visibility'], true) : array('permissionrole' => 'r_spiele');
if (!is_array($page)) {
	$page = array('permissionrole' => 'r_spiele');
}
if (!isset($page['permissionrole'])) {
	$page['permissionrole'] = 'r_spiele';
}

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

echo '<h1>' . escapeOutput(getMessage('season_visibility_title')) . '</h1>';
echo '<p class="text-muted">' . escapeOutput(getMessage('season_visibility_intro')) . '</p>';

if (class_exists('LeagueVisibilityService')) {
	LeagueVisibilityService::ensureSchema($db);
}


$scoutingReserveLeagues = array();
$scoutingReserveResult = $db->querySelect(
	array('id' => 'id', 'name' => 'name', 'land' => 'land', 'COALESCE(scouting_reserve_access,0)' => 'scouting_reserve_access'),
	'liga',
	'COALESCE(is_reserve,0) = 0 ORDER BY land ASC, name ASC'
);
while ($scoutingReserveLeague = $scoutingReserveResult->fetch_array()) {
	$scoutingReserveLeagues[] = $scoutingReserveLeague;
}
$scoutingReserveResult->free();

if (isset($_POST['save_scouting_reserve_access'])) {
	$enabledLeagueIds = isset($_POST['scouting_reserve_access']) && is_array($_POST['scouting_reserve_access']) ? $_POST['scouting_reserve_access'] : array();
	foreach ($scoutingReserveLeagues as $scoutingReserveLeague) {
		$leagueId = (int) ($scoutingReserveLeague['id'] ?? 0);
		if ($leagueId > 0) {
			$db->queryUpdate(array('scouting_reserve_access' => isset($enabledLeagueIds[$leagueId]) ? 1 : 0), 'liga', 'id = %d', $leagueId);
		}
	}
	echo '<div class="alert alert-success">' . escapeOutput(getMessage('season_visibility_scouting_reserve_saved')) . '</div>';
	foreach ($scoutingReserveLeagues as &$scoutingReserveLeague) {
		$leagueId = (int) ($scoutingReserveLeague['id'] ?? 0);
		$scoutingReserveLeague['scouting_reserve_access'] = isset($enabledLeagueIds[$leagueId]) ? 1 : 0;
	}
	unset($scoutingReserveLeague);
}

echo '<section class="card mb-4"><div class="card-body">';
echo '<h2 class="h4">' . escapeOutput(getMessage('season_visibility_scouting_reserve_title')) . '</h2>';
echo '<p class="text-muted">' . escapeOutput(getMessage('season_visibility_scouting_reserve_intro')) . '</p>';
echo '<form method="post"><div class="table-responsive"><table class="table table-sm mb-3">';
echo '<thead><tr><th>' . escapeOutput(getMessage('season_visibility_col_league')) . '</th><th>' . escapeOutput(getMessage('season_visibility_col_land')) . '</th><th>' . escapeOutput(getMessage('season_visibility_scouting_reserve_col')) . '</th></tr></thead><tbody>';
foreach ($scoutingReserveLeagues as $scoutingReserveLeague) {
	$leagueId = (int) ($scoutingReserveLeague['id'] ?? 0);
	$checked = ((int) ($scoutingReserveLeague['scouting_reserve_access'] ?? 0) === 1) ? ' checked' : '';
	echo '<tr><td>' . escapeOutput((string) ($scoutingReserveLeague['name'] ?? '')) . '</td><td>' . escapeOutput((string) ($scoutingReserveLeague['land'] ?? '')) . '</td>';
	echo '<td><input class="form-check-input" type="checkbox" name="scouting_reserve_access[' . $leagueId . ']" value="1"' . $checked . '></td></tr>';
}
echo '</tbody></table></div><button class="btn btn-primary" type="submit" name="save_scouting_reserve_access" value="1">' . escapeOutput(getMessage('season_visibility_scouting_reserve_save')) . '</button></form>';
echo '</div></section>';

$globalSeasonId = 0;
if (class_exists('ClubWorldRankingService', false) && method_exists('ClubWorldRankingService', 'getCurrentSeasonId')) {
	$globalSeasonId = (int) ClubWorldRankingService::getCurrentSeasonId($db);
} else {
	$gr = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
	if ($gr) {
		$grow = $gr->fetch_array();
		$gr->free();
		$globalSeasonId = (int) ($grow['id'] ?? 0);
	}
}

echo '<div class="alert alert-info mb-3">';
echo '<strong>' . escapeOutput(getMessage('season_visibility_global_label')) . '</strong> ';
echo '<code>' . (int) $globalSeasonId . '</code> — ';
echo escapeOutput(getMessage('season_visibility_global_hint'));
echo '</div>';

$canonicalByLiga = array();
$cr = $db->querySelect(
	array('liga_id' => 'liga_id', 'MAX(S.id)' => 'cid'),
	'saison AS S',
	"S.beendet = '0' GROUP BY S.liga_id"
);
while ($row = $cr->fetch_array()) {
	$lid = (int) ($row['liga_id'] ?? 0);
	if ($lid > 0) {
		$canonicalByLiga[$lid] = (int) ($row['cid'] ?? 0);
	}
}
$cr->free();

$dupLeagues = array();
$dr = $db->querySelect(
	array('liga_id' => 'liga_id', 'COUNT(*)' => 'c'),
	'saison',
	"beendet = '0' GROUP BY liga_id HAVING COUNT(*) > 1"
);
while ($row = $dr->fetch_array()) {
	$dupLeagues[(int) $row['liga_id']] = (int) $row['c'];
}
$dr->free();

if (count($dupLeagues)) {
	echo '<div class="alert alert-warning"><strong>' . escapeOutput(getMessage('season_visibility_dup_alert_title')) . '</strong> ';
	echo escapeOutput(getMessage('season_visibility_dup_alert_body')) . ' <code>' . (int) count($dupLeagues) . '</code>';
	$ids = array_keys($dupLeagues);
	sort($ids, SORT_NUMERIC);
	echo '<div class="small mt-1">' . escapeOutput(getMessage('season_visibility_dup_liga_ids')) . ' <code>' . escapeOutput(implode(', ', array_map('strval', $ids))) . '</code></div>';
	echo '</div>';
}

$noOpen = array();
$nr = $db->querySelect(
	array('L.id' => 'id', 'L.name' => 'name', 'L.land' => 'land', 'COALESCE(L.is_reserve,0)' => 'is_reserve'),
	'liga AS L LEFT JOIN saison AS S ON S.liga_id = L.id AND S.beendet = \'0\'',
	'S.id IS NULL ORDER BY L.id ASC'
);
while ($row = $nr->fetch_array()) {
	$noOpen[] = $row;
}
$nr->free();

if (count($noOpen)) {
	echo '<div class="alert alert-secondary"><strong>' . escapeOutput(getMessage('season_visibility_no_open_title')) . '</strong> ';
	echo escapeOutput(getMessage('season_visibility_no_open_body')) . '</div>';
	echo '<ul class="small">';
	foreach ($noOpen as $r) {
		$tag = ((int) ($r['is_reserve'] ?? 0) === 1) ? ' (' . escapeOutput(getMessage('season_visibility_reserve_tag')) . ')' : '';
		echo '<li>' . escapeOutput((string) $r['name']) . ' — ' . escapeOutput((string) $r['land']) . ', id=' . (int) $r['id'] . $tag . '</li>';
	}
	echo '</ul>';
}

$spielTotal = array();
$spielOpen = array();
$sr = $db->querySelect(
	array('saison_id' => 'saison_id', 'COUNT(*)' => 'tc'),
	'spiel',
	"saison_id > 0 GROUP BY saison_id"
);
while ($row = $sr->fetch_array()) {
	$sid = (int) ($row['saison_id'] ?? 0);
	if ($sid > 0) {
		$spielTotal[$sid] = (int) ($row['tc'] ?? 0);
	}
}
$sr->free();

$or = $db->querySelect(
	array('saison_id' => 'saison_id', 'COUNT(*)' => 'oc'),
	'spiel',
	"saison_id > 0 AND (berechnet IS NULL OR berechnet = '' OR berechnet = '0') GROUP BY saison_id"
);
while ($row = $or->fetch_array()) {
	$sid = (int) ($row['saison_id'] ?? 0);
	if ($sid > 0) {
		$spielOpen[$sid] = (int) ($row['oc'] ?? 0);
	}
}
$or->free();

$columns = array(
	'S.id' => 'id',
	'S.liga_id' => 'liga_id',
	'S.name' => 'name',
	'S.beendet' => 'beendet',
	'L.name' => 'league_name',
	'L.land' => 'league_land',
	'COALESCE(L.is_reserve,0)' => 'is_reserve',
	'COALESCE(L.visibility_mode,\'active\')' => 'visibility_mode',
	'COALESCE(L.league_level,1)' => 'league_level',
	'COALESCE(L.simulation_depth,\'full\')' => 'simulation_depth',
);
$result = $db->querySelect($columns, 'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id', '1=1 ORDER BY S.liga_id ASC, S.id DESC');

echo '<div class="table-responsive">';
echo '<table class="table table-striped table-sm align-middle">';
echo '<thead><tr>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_status')) . '</th>';
echo '<th>' . escapeOutput(getMessage('entity_season_name')) . '</th>';
echo '<th>ID</th>';
echo '<th>' . escapeOutput(getMessage('entity_season_liga_id')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_league')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_land')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_reserve')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_league_mode')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_simulation_depth')) . '</th>';
echo '<th>' . escapeOutput(getMessage('entity_season_beendet')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_spiele')) . '</th>';
echo '<th>' . escapeOutput(getMessage('season_visibility_col_offen')) . '</th>';
echo '</tr></thead><tbody>';

while ($row = $result->fetch_array()) {
	$sid = (int) ($row['id'] ?? 0);
	$lid = (int) ($row['liga_id'] ?? 0);
	$beendet = trim((string) ($row['beendet'] ?? '0'));
	$canon = isset($canonicalByLiga[$lid]) ? (int) $canonicalByLiga[$lid] : 0;

	$rowClass = '';
	$statusKey = '';
	if ($beendet === '1') {
		$statusKey = 'season_visibility_status_ended';
		$rowClass = 'table-secondary';
	} elseif ($canon > 0 && $sid === $canon) {
		$leagueMode = class_exists('LeagueVisibilityService') ? LeagueVisibilityService::normalizeMode($row['visibility_mode'] ?? 'active') : (string) ($row['visibility_mode'] ?? 'active');
		if ($leagueMode === 'background') {
			$statusKey = 'season_visibility_status_config_background';
			$rowClass = 'table-warning';
		} elseif ($leagueMode === 'disabled') {
			$statusKey = 'season_visibility_status_disabled';
			$rowClass = 'table-secondary';
		} else {
			$statusKey = 'season_visibility_status_visible';
			$rowClass = 'table-success';
		}
	} elseif ($beendet === '0' && $canon > 0 && $sid !== $canon) {
		$statusKey = 'season_visibility_status_background';
		$rowClass = 'table-warning';
	} elseif ($beendet === '0' && $canon < 1) {
		$statusKey = 'season_visibility_status_open_no_canon';
		$rowClass = 'table-info';
	} else {
		$statusKey = 'season_visibility_status_unknown';
	}

	$globalMark = ($globalSeasonId > 0 && $sid === $globalSeasonId) ? ' <span class="badge text-bg-primary">' . escapeOutput(getMessage('season_visibility_badge_global')) . '</span>' : '';

	echo '<tr class="' . escapeOutput($rowClass) . '">';
	echo '<td><strong>' . escapeOutput(getMessage($statusKey)) . '</strong>' . $globalMark . '</td>';
	echo '<td>' . escapeOutput((string) ($row['name'] ?? '')) . '</td>';
	echo '<td>' . $sid . '</td>';
	echo '<td>' . $lid . '</td>';
	echo '<td>' . escapeOutput((string) ($row['league_name'] ?? '')) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['league_land'] ?? '')) . '</td>';
	echo '<td>' . (((int) ($row['is_reserve'] ?? 0) === 1) ? escapeOutput(getMessage('option_yes')) : escapeOutput(getMessage('option_no'))) . '</td>';
	echo '<td>' . escapeOutput(getMessage('season_visibility_mode_' . (string) ($row['visibility_mode'] ?? 'active'))) . ' · Level ' . (int) ($row['league_level'] ?? 1) . '</td>';
	echo '<td>' . escapeOutput(getMessage('season_visibility_depth_' . (string) ($row['simulation_depth'] ?? 'full'))) . '</td>';
	echo '<td>' . escapeOutput($beendet === '1' ? getMessage('option_yes') : getMessage('option_no')) . '</td>';
	$tc = isset($spielTotal[$sid]) ? (int) $spielTotal[$sid] : 0;
	$oc = isset($spielOpen[$sid]) ? (int) $spielOpen[$sid] : 0;
	echo '<td>' . $tc . '</td>';
	echo '<td>' . $oc . '</td>';
	echo '</tr>';
}
$result->free();

echo '</tbody></table></div>';

echo '<p class="small text-muted mt-2">' . escapeOutput(getMessage('season_visibility_footnote')) . '</p>';
