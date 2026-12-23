<?php

if (!$admin['r_admin'] && !$admin['r_user'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

UserCareerDataService::ensureSchema($db);
if (empty($_SESSION['admincenter_csrf'])) $_SESSION['admincenter_csrf']=bin2hex(random_bytes(24));
if (in_array((string)($_REQUEST['show']??''),['save','delete','sync'],true) &&
    ($_SERVER['REQUEST_METHOD']!=='POST' || !hash_equals($_SESSION['admincenter_csrf'],(string)($_POST['admincenter_csrf']??'')))) {
    throw new RuntimeException('Das Formular ist abgelaufen. Bitte neu laden.');
}
function uca_audit($db,$admin,$id,$action,$reason,$before,$after) {
    if (!AdminAuditLogService::record($db,(int)($admin['id']??0),(string)($admin['name']??''),'manager-career.'.$action,'user_career',$id,
        'Managerhistorie geändert',['reason'=>$reason,'before'=>$before,'after'=>$after],'warn')) throw new RuntimeException('Die Änderung konnte nicht protokolliert werden.');
}


function uca_txt($key, $fallback) {
	$t = getMessage($key);
	if (!is_string($t) || $t === '' || strpos($t, '???') === 0) {
		return (string) $fallback;
	}
	return $t;
}

function uca_to_ts($raw) {
	$raw = trim((string) $raw);
	if ($raw === '') {
		return null;
	}
	$raw = str_replace('T', ' ', $raw);
	$ts = strtotime($raw);
	return ($ts !== false && $ts > 0) ? (int) $ts : null;
}

function uca_input_dt($ts) {
	$ts = (int) $ts;
	return $ts > 0 ? date('Y-m-d\TH:i', $ts) : '';
}

echo '<h1>' . escapeOutput(uca_txt('user_career_admin_navlabel', 'Benutzer-Karriere')) . '</h1>';
echo '<p class="muted">' . escapeOutput(uca_txt('user_career_admin_intro', 'Karriere-Stationen (Verein/Nationalteam) mit von/bis bearbeiten.')) . '</p>';

$userId = isset($_REQUEST['user_id']) ? (int) $_REQUEST['user_id'] : 0;
$show = isset($_REQUEST['show']) ? (string) $_REQUEST['show'] : '';

$users = array();
$uRes = $db->querySelect('id,nick', 'user', 'status = 1 ORDER BY nick ASC');
while ($u = $uRes->fetch_array()) {
	$users[] = $u;
}
$uRes->free();
if ($userId < 1 && count($users)) {
	$userId = (int) ($users[0]['id'] ?? 0);
}

$teams = array();
$tRes = $db->querySelect('id,name,nationalteam,status', 'verein', 'status = 1 ORDER BY nationalteam DESC, name ASC');
while ($t = $tRes->fetch_array()) {
	$teams[] = $t;
}
$tRes->free();

if ($admin['r_demo'] && in_array($show, array('save', 'delete', 'sync'), true)) {
	echo createErrorMessage(getMessage('validationerror_no_changes_as_demo'), '', true);
	$show = '';
}

if ($show === 'sync' && $userId > 0) {
	UserCareerDataService::ensureUserCareer($db, $userId);
	echo createSuccessMessage(getMessage('alert_save_success'), uca_txt('user_career_admin_sync_ok', 'Karriere wurde mit den aktuellen Team-Zuweisungen synchronisiert.'), true);
}

if ($show === 'save' && $userId > 0) {
	$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
	$teamId = isset($_POST['team_id']) ? (int) $_POST['team_id'] : 0;
	$dateFrom = uca_to_ts(isset($_POST['date_from']) ? $_POST['date_from'] : '');
	$dateTo = uca_to_ts(isset($_POST['date_to']) ? $_POST['date_to'] : '');
	$reason=trim((string)($_POST['reason']??''));

	if ($reason==='') {
		echo createErrorMessage(getMessage('alert_error_title'),'Bitte eine Begründung angeben.',true);
	} elseif ($teamId < 1 || !$dateFrom) {
		echo createErrorMessage(getMessage('alert_error_title'), uca_txt('user_career_admin_err_required', 'Bitte Team und Von-Datum angeben.'), true);
	} elseif ($dateTo && $dateTo < $dateFrom) {
		echo createErrorMessage(getMessage('alert_error_title'), uca_txt('user_career_admin_err_range', 'Bis-Datum darf nicht vor Von-Datum liegen.'), true);
	} else {
		$isNational = 0;
		$tn = $db->querySelect('nationalteam', 'verein', 'id = %d', $teamId, 1);
		$tr = $tn ? $tn->fetch_array() : null;
		if ($tn) { $tn->free(); }
		$isNational = ((int) ($tr['nationalteam'] ?? 0) === 1) ? 1 : 0;
		$now = time();
		$data = array(
			'user_id' => (string) $userId,
			'team_id' => (string) $teamId,
			'is_nationalteam' => (string) $isNational,
			'date_from' => (string) $dateFrom,
			'date_to' => $dateTo ? (string) $dateTo : null,
			'source' => 'manual',
			'updated_at' => (string) $now
		);
        $db->connection->begin_transaction();
        try {
            $q=[RmdSpotlightService::class,'query'];
            $q($db,'SELECT id FROM verein WHERE id=? FOR UPDATE',[$teamId]);
            if (!$tr) throw new RuntimeException('Der gewählte Verein ist nicht vorhanden.');
            $before=$id?$q($db,'SELECT * FROM user_career WHERE id=? AND user_id=? FOR UPDATE',[$id,$userId])[0]??null:null;
            if ($id && !$before) throw new RuntimeException('Der Karriereeintrag gehört nicht zu diesem Manager.');
            $overlap=$q($db,'SELECT id FROM user_career WHERE team_id=? AND id<>? AND source<>\'bootstrap\' AND date_from<COALESCE(?,4294967295) AND COALESCE(date_to,4294967295)>? FOR UPDATE',[$teamId,$id,$dateTo,$dateFrom]);
            if ($overlap) throw new RuntimeException('Die Amtszeit überschneidet sich mit einem vorhandenen Eintrag dieses Vereins.');
            if ($id>0) $db->queryUpdate($data,UserCareerDataService::TABLE,'id = %d AND user_id = %d',[$id,$userId]);
            else { $data['created_at']=(string)$now; $db->queryInsert($data,UserCareerDataService::TABLE); $id=(int)$db->connection->insert_id; }
            uca_audit($db,$admin,$id,'save',$reason,$before,$data);
            $db->connection->commit();
        } catch (Throwable $error) { $db->connection->rollback(); throw $error; }
		echo createSuccessMessage(getMessage('alert_save_success'), uca_txt('user_career_admin_saved', 'Karriereeintrag gespeichert.'), true);
	}
}

if ($show === 'delete') {
    $id=(int)($_POST['id']??0);$reason=trim((string)($_POST['reason']??''));
    if ($id>0 && $reason==='') throw new RuntimeException('Bitte eine Begründung angeben.');
    if ($id>0) {
        $db->connection->begin_transaction();
        try {
            $before=RmdSpotlightService::query($db,'SELECT * FROM user_career WHERE id=? AND user_id=? FOR UPDATE',[$id,$userId])[0]??null;
            if (!$before) throw new RuntimeException('Der Karriereeintrag gehört nicht zu diesem Manager.');
            $db->queryDelete(UserCareerDataService::TABLE,'id = %d AND user_id = %d',[$id,$userId]);
            uca_audit($db,$admin,$id,'delete',$reason,$before,null);
            $db->connection->commit();
        } catch (Throwable $error) {$db->connection->rollback();throw $error;}
        echo createSuccessMessage(getMessage('alert_save_success'),uca_txt('user_career_admin_deleted','Karriereeintrag gelöscht.'),true);
    }
}

if ($userId > 0) {
	UserCareerDataService::ensureUserCareer($db, $userId);
}
$entries = $userId > 0 ? UserCareerDataService::getEntriesForUser($db, $userId) : array();

echo '<form method="get" class="form-horizontal" action="' . escapeOutput($_SERVER['PHP_SELF']) . '">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<div class="control-group">';
echo '<label class="control-label" for="user_id"><strong>' . escapeOutput(uca_txt('user_career_admin_user', 'Benutzer')) . '</strong></label>';
echo '<div class="controls"><select id="user_id" name="user_id" onchange="this.form.submit()">';
foreach ($users as $u) {
	$uid = (int) ($u['id'] ?? 0);
	echo '<option value="' . $uid . '"' . ($uid === $userId ? ' selected' : '') . '>' . escapeOutput((string) ($u['nick'] ?? '')) . ' (#' . $uid . ')</option>';
}
echo '</select></div></div></form>';

echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" style="margin-bottom:14px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="user_id" value="' . (int) $userId . '">';
echo '<input type="hidden" name="admincenter_csrf" value="'.escapeOutput($_SESSION['admincenter_csrf']).'"><input type="hidden" name="show" value="sync">';
echo '<button type="submit" class="btn btn-small">' . escapeOutput(uca_txt('user_career_admin_sync_btn', 'Mit aktuellen Teams synchronisieren')) . '</button>';
echo '</form>';

echo '<h4>' . escapeOutput(uca_txt('user_career_admin_list', 'Einträge')) . '</h4>';
echo '<table class="table table-striped table-bordered">';
echo '<thead><tr><th>' . escapeOutput(uca_txt('career_type', 'Bereich')) . '</th><th>' . escapeOutput(uca_txt('entity_club', 'Verein')) . '</th><th>' . escapeOutput(uca_txt('career_date_from', 'Von')) . '</th><th>' . escapeOutput(uca_txt('career_date_to', 'Bis')) . '</th><th>' . escapeOutput(uca_txt('entity_actions', 'Aktionen')) . '</th></tr></thead><tbody>';
if (!count($entries)) {
	echo '<tr><td colspan="5" class="muted">' . escapeOutput(uca_txt('career_no_records', 'Keine Karriereeinträge vorhanden.')) . '</td></tr>';
} else {
	foreach ($entries as $e) {
		$id = (int) ($e['id'] ?? 0);
		$type = ((int) ($e['is_nationalteam'] ?? 0) === 1) ? uca_txt('career_type_nationalteam', 'Nationalmannschaft') : uca_txt('career_type_club', 'Verein');
		echo '<tr>';
		echo '<td>' . escapeOutput($type) . '</td>';
		echo '<td>' . escapeOutput((string) ($e['team_name'] ?? ('#' . (int) ($e['team_id'] ?? 0)))) . '</td>';
		echo '<td>' . (($e['date_from'] ?? null) ? date('d.m.Y H:i', (int) $e['date_from']) : '-') . '</td>';
		echo '<td>' . (($e['date_to'] ?? null) ? date('d.m.Y H:i', (int) $e['date_to']) : escapeOutput(uca_txt('career_present', 'Heute'))) . '</td>';
		echo '<td>';
		echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" style="display:inline;">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
		echo '<input type="hidden" name="user_id" value="' . (int) $userId . '">';
		echo '<input type="hidden" name="admincenter_csrf" value="'.escapeOutput($_SESSION['admincenter_csrf']).'"><input type="hidden" name="show" value="delete">';
		echo '<input name="reason" type="text" placeholder="Begründung" required>';
		echo '<input type="hidden" name="id" value="' . $id . '">';
		echo '<button type="submit" class="btn btn-danger btn-small" onclick="return confirm(\'' . escapeOutput(uca_txt('delete_confirm', 'Wirklich löschen?')) . '\');">' . escapeOutput(uca_txt('delete', 'Löschen')) . '</button>';
		echo '</form>';
		echo '</td>';
		echo '</tr>';
	}
}
echo '</tbody></table>';

echo '<h4>' . escapeOutput(uca_txt('user_career_admin_edit', 'Eintrag anlegen / bearbeiten')) . '</h4>';
echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="user_id" value="' . (int) $userId . '">';
echo '<input type="hidden" name="admincenter_csrf" value="'.escapeOutput($_SESSION['admincenter_csrf']).'"><input type="hidden" name="show" value="save">';

echo '<div class="control-group"><label class="control-label">ID</label><div class="controls"><input type="number" name="id" min="0" value="0" class="input-small"> <span class="help-inline">' . escapeOutput(uca_txt('user_career_admin_id_hint', '0 = neuer Eintrag, sonst bestehende ID überschreiben')) . '</span></div></div>';

echo '<div class="control-group"><label class="control-label"><strong>' . escapeOutput(uca_txt('entity_club', 'Verein')) . '</strong></label><div class="controls"><select name="team_id" required>';
echo '<option value="">' . escapeOutput(uca_txt('select', 'Bitte wählen')) . '</option>';
foreach ($teams as $t) {
	$tid = (int) ($t['id'] ?? 0);
	$isNt = ((int) ($t['nationalteam'] ?? 0) === 1);
	$label = (string) ($t['name'] ?? '') . ($isNt ? ' [NT]' : '');
	echo '<option value="' . $tid . '">' . escapeOutput($label) . ' (#' . $tid . ')</option>';
}
echo '</select></div></div>';

echo '<div class="control-group"><label class="control-label"><strong>' . escapeOutput(uca_txt('career_date_from', 'Von')) . '</strong></label><div class="controls"><input type="datetime-local" name="date_from" value="' . escapeOutput(uca_input_dt(time())) . '" required></div></div>';
echo '<div class="control-group"><label class="control-label"><strong>' . escapeOutput(uca_txt('career_date_to', 'Bis')) . '</strong></label><div class="controls"><input type="datetime-local" name="date_to" value=""></div></div>';

echo '<div class="control-group"><label class="control-label">Begründung</label><div class="controls"><input type="text" name="reason" maxlength="500" required></div></div>';

echo '<div class="form-actions"><button type="submit" class="btn btn-primary">' . escapeOutput(uca_txt('button_save', 'Speichern')) . '</button></div>';
echo '</form>';

?>
