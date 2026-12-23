<?php
/******************************************************
 * Schiri-Karriere: Stufe, Sperre, Saison-Neuverarbeitung.
 ******************************************************/

$mainTitle = getMessage('referee-career_navlabel');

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

$flash = '';
$refId = isset($_REQUEST['ref_id']) ? (int) $_REQUEST['ref_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ref_career_action'])) {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('referee_career_err_demo')) . '</p>';
	} elseif (class_exists('RefereeSeasonService') && class_exists('RefereeDataService')) {
		$action = (string) $_POST['ref_career_action'];
		$rid = isset($_POST['ref_id']) ? (int) $_POST['ref_id'] : 0;
		if ($rid > 0) {
			$refId = $rid;
			if ($action === 'set_level' && isset($_POST['new_level'])) {
				$lvl = strtoupper(trim((string) $_POST['new_level']));
				if (RefereeSeasonService::adminSetCareerLevel($db, $rid, $lvl)) {
					$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('referee_career_ok')) . '</p>';
				}
			} elseif ($action === 'suspend' && isset($_POST['suspend_days'])) {
				RefereeSeasonService::adminSuspend($db, $rid, (int) $_POST['suspend_days']);
				$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('referee_career_ok')) . '</p>';
			} elseif ($action === 'clear_susp') {
				RefereeSeasonService::adminClearSuspension($db, $rid);
				$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('referee_career_ok')) . '</p>';
			} elseif ($action === 'reprocess' && isset($_POST['reprocess_saison'])) {
				$sid = (int) $_POST['reprocess_saison'];
				if ($sid > 0) {
					$sr = $db->querySelect('liga_id', 'saison', 'id = %d', $sid, 1);
					$srow = $sr->fetch_array();
					$sr->free();
					if ($srow) {
						RefereeSeasonService::processCompletedSeason($website, $db, $sid, (int) $srow['liga_id'], TRUE);
						$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('referee_career_ok')) . '</p>';
					}
				}
			}
		}
	}
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo $flash;
echo '<p>' . escapeOutput(getMessage('referee_career_intro')) . '</p>';

echo '<form method="get" class="mb-3">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<label>' . escapeOutput(getMessage('referee_career_pick')) . '</label> ';
echo '<select name="ref_id" class="form-select d-inline-block w-auto" onchange="this.form.submit()">';
echo '<option value="0">—</option>';
$refs = $db->querySelect('id, name', 'referee', '1=1 ORDER BY name ASC', null);
while ($r = $refs->fetch_array()) {
	$sel = ($refId === (int) $r['id']) ? ' selected' : '';
	echo '<option value="' . (int) $r['id'] . '"' . $sel . '>' . escapeOutput($r['name']) . '</option>';
}
$refs->free();
echo '</select> ';
echo '<button type="submit" class="btn btn-secondary">' . escapeOutput(getMessage('referee_career_btn_load')) . '</button>';
echo '</form>';

if ($refId > 0) {
	$row = RefereeDataService::getRowById($db, $refId);
	if ($row) {
		$until = (int) $row['suspended_until'];
		$suspTxt = ($until > getNowAsTimestamp()) ? date('Y-m-d H:i', $until) : '—';
		echo '<p><strong>' . escapeOutput(getMessage('referee_career_current')) . ':</strong> '
			. escapeOutput($row['career_level']) . ' · suspended_until: ' . escapeOutput($suspTxt) . '</p>';

		echo '<form method="post" class="card card-body mb-3">';
		echo '<input type="hidden" name="ref_id" value="' . $refId . '" />';
		echo '<input type="hidden" name="ref_career_action" value="set_level" />';
		echo '<div class="mb-2"><label>' . escapeOutput(getMessage('referee_career_level_label')) . '</label> ';
		echo '<select name="new_level" class="form-select d-inline-block w-auto">';
		foreach (array('A', 'B', 'C', 'D') as $lv) {
			echo '<option value="' . $lv . '">' . $lv . '</option>';
		}
		echo '</select></div>';
		echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('referee_career_btn_level')) . '</button>';
		echo '</form>';

		echo '<form method="post" class="card card-body mb-3">';
		echo '<input type="hidden" name="ref_id" value="' . $refId . '" />';
		echo '<input type="hidden" name="ref_career_action" value="suspend" />';
		echo '<div class="mb-2"><label>' . escapeOutput(getMessage('referee_career_suspend_days')) . '</label> ';
		echo '<input type="number" name="suspend_days" class="form-control d-inline-block w-auto" value="7" min="1" max="365" /></div>';
		echo '<button type="submit" class="btn btn-warning">' . escapeOutput(getMessage('referee_career_btn_suspend')) . '</button>';
		echo '</form>';

		echo '<form method="post" class="card card-body mb-3">';
		echo '<input type="hidden" name="ref_id" value="' . $refId . '" />';
		echo '<input type="hidden" name="ref_career_action" value="clear_susp" />';
		echo '<button type="submit" class="btn btn-outline-secondary">' . escapeOutput(getMessage('referee_career_btn_clear_susp')) . '</button>';
		echo '</form>';

		echo '<h2>' . escapeOutput(getMessage('referee_career_reprocess_title')) . '</h2>';
		echo '<p class="text-muted">' . escapeOutput(getMessage('referee_career_reprocess_help')) . '</p>';
		echo '<form method="post" class="card card-body mb-3">';
		echo '<input type="hidden" name="ref_id" value="' . $refId . '" />';
		echo '<input type="hidden" name="ref_career_action" value="reprocess" />';
		echo '<select name="reprocess_saison" class="form-select d-inline-block w-auto mb-2">';
		$endS = $db->querySelect('id, name', 'saison', 'beendet = \'1\' ORDER BY id DESC', null);
		while ($es = $endS->fetch_array()) {
			echo '<option value="' . (int) $es['id'] . '">' . escapeOutput($es['name']) . '</option>';
		}
		$endS->free();
		echo '</select><br />';
		echo '<button type="submit" class="btn btn-danger">' . escapeOutput(getMessage('referee_career_btn_reprocess')) . '</button>';
		echo '</form>';

		echo '<h2>' . escapeOutput(getMessage('referee_career_history')) . '</h2>';
		echo '<table class="table table-sm"><thead><tr>';
		echo '<th>Saison</th><th>Ø</th><th>Aktion</th><th>Stufe</th></tr></thead><tbody>';
		$hr = @$db->connection->query(
			'SELECT E.*, S.name AS sn FROM referee_season_eval E INNER JOIN saison S ON S.id = E.saison_id'
			. ' WHERE E.referee_id = ' . $refId . ' ORDER BY E.saison_id DESC LIMIT 20'
		);
		if ($hr) {
			while ($h = $hr->fetch_array()) {
				echo '<tr><td>' . escapeOutput($h['sn']) . '</td><td>' . escapeOutput($h['avg_rating']) . '</td>'
					. '<td>' . escapeOutput($h['action']) . '</td><td>' . escapeOutput($h['level_before']) . '→' . escapeOutput($h['level_after']) . '</td></tr>';
			}
			$hr->free();
		}
		echo '</tbody></table>';
	}
}
