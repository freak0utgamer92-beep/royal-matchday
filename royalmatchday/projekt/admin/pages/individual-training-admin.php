<?php

echo '<h1>' . escapeOutput(getMessage('individual-training-admin_navlabel')) . '</h1>';

if (empty($admin) || ((!$admin['r_admin']) && (!$admin['r_demo']))) {
	throw new Exception(getMessage('error_access_denied'));
}

require_once __DIR__.'/../../classes/services/TrainingCenterService.class.php';
if (!TrainingCenterService::installed($db)) {
    echo '<p>Die Datenbankmigration der Trainingszentrale steht noch aus.</p>';
    return;
}

$flash = '';
$teamId = (int)($_REQUEST['team_id'] ?? 0);
$cancelAll = !empty($_POST['it_admin_cancel_all']);
$cancelSelected = !empty($_POST['it_admin_cancel_selected']);
if ($cancelAll || $cancelSelected) {
    if (!empty($admin['r_demo'])) {
        $flash = '<p class="alert alert-danger">'.escapeOutput(getMessage('validationerror_no_changes_as_demo')).'</p>';
    } elseif ($teamId>0 && is_string($_POST['training_admin_token']??null)
        && !empty($_SESSION['training_admin_token']) && hash_equals($_SESSION['training_admin_token'],$_POST['training_admin_token'])) {
        $ids = array_map('intval',(array)($_POST['training_ids']??[]));
        $trainings = IndividualTrainingService::getTeamActiveTrainings($db,$teamId);
        $sender = getMessage('individual_training_refund_sender_admin');
        $totals = ['cancelled'=>0,'refunded'=>0];
        foreach (['senior','youth'] as $scope) {
            $selected = array_filter($trainings, static fn($row)=>$row['player_scope']===$scope && ($cancelAll || in_array((int)$row['id'],$ids,true)));
            if (!$selected) continue;
            $result = TrainingCenterService::atomic($db,static fn()=>IndividualTrainingService::cancelAndRefundTrainings(
                $website,$db,$teamId,array_column($selected,'id'),$sender,true,$scope));
            foreach ($result as $key=>$amount) $totals[$key]+=$amount;
        }
        $flash = createSuccessMessage(getMessage('alert_save_success'),getMessage('individual_training_admin_cancel_done',
            [$totals['cancelled'],$totals['refunded'],getConfig('game_currency')]));
    } else {
        $flash = '<p class="alert alert-danger">Bitte lade die Seite neu und versuche es erneut.</p>';
    }
}
$_SESSION['training_admin_token']=$_SESSION['training_admin_token']??bin2hex(random_bytes(32));

echo $flash;

$teamOptions = array();
// Only list clubs that actually have active individual training entries.
$tr = $db->querySelect(
	'V.id, V.name',
	IndividualTrainingService::TABLE . " AS T INNER JOIN verein AS V ON V.id = T.team_id",
	"T.status = 'active' GROUP BY V.id, V.name ORDER BY V.name ASC"
);
while ($row = $tr->fetch_array()) {
	$teamOptions[] = $row;
}
$tr->free();

$activeTrainings = array();
if ($teamId > 0) {
	$activeTrainings = IndividualTrainingService::getTeamActiveTrainings($db, $teamId);
}

echo '<form method="get" class="form-inline" style="margin: 8px 0 14px 0;">';
echo '<input type="hidden" name="site" value="individual-training-admin" />';
echo '<label style="margin-right:8px;"><strong>Verein</strong></label>';
echo '<select name="team_id" style="min-width:280px;margin-right:8px;">';
echo '<option value="0">--</option>';
foreach ($teamOptions as $opt) {
	$selected = ((int) $opt['id'] === $teamId) ? ' selected' : '';
	echo '<option value="' . (int) $opt['id'] . '"' . $selected . '>' . escapeOutput($opt['name']) . ' (#' . (int) $opt['id'] . ')</option>';
}
echo '</select>';
echo '<button class="btn btn-primary" type="submit">Anzeigen</button>';
echo '</form>';

if ($teamId > 0) {
	echo '<form method="post">';
	echo '<input type="hidden" name="training_admin_token" value="'.escapeOutput($_SESSION['training_admin_token']).'">';
	echo '<input type="hidden" name="team_id" value="' . (int) $teamId . '" />';
	echo '<table class="table table-striped table-bordered">';
	echo '<thead><tr>';
	echo '<th style="width:30px;"><input type="checkbox" onclick="var c=document.querySelectorAll(\'.it-admin-box\');for(var i=0;i<c.length;i++){c[i].checked=this.checked;}" /></th>';
	echo '<th>ID</th><th>' . escapeOutput(getMessage('entity_player')) . '</th><th>' . escapeOutput(getMessage('individual_training_type')) . '</th><th>' . escapeOutput(getMessage('individual_training_intensity')) . '</th><th>' . escapeOutput(getMessage('individual_training_progress_days')) . '</th><th>' . escapeOutput(getMessage('individual_training_end')) . '</th><th>Betrag</th>';
	echo '</tr></thead><tbody>';
	if (!count($activeTrainings)) {
		echo '<tr><td colspan="8" class="muted">' . escapeOutput(getMessage('individual_training_admin_no_active')) . '</td></tr>';
	}
	foreach ($activeTrainings as $row) {
		$name = (strlen((string) ($row['kunstname'] ?? '')) > 0) ? (string) $row['kunstname'] : trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
		echo '<tr>';
		echo '<td><input class="it-admin-box" type="checkbox" name="training_ids[]" value="' . (int) $row['id'] . '" /></td>';
		echo '<td>' . (int) $row['id'] . '</td>';
		echo '<td>' . escapeOutput($name) . ($row['player_scope']==='youth'?' · Jugend':'') . ' (#' . (int) $row['player_id'] . ')</td>';
		// AdminCenter uses admin message bundles; avoid ??? by printing normalized keys.
		echo '<td>' . escapeOutput(ucfirst((string) $row['training_type'])) . '</td>';
		echo '<td>' . escapeOutput(ucfirst((string) $row['intensity'])) . '</td>';
		echo '<td>' . (int) $row['days_processed'] . '/' . (int) $row['days_total'] . '</td>';
		echo '<td>' . escapeOutput($website->getFormattedDate((int) $row['date_end'])) . '</td>';
		echo '<td>' . number_format((int) $row['total_cost'], 0, ',', '.') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
	echo '<div class="form-actions">';
	echo '<button class="btn btn-warning" type="submit" name="it_admin_cancel_selected" value="1">' . escapeOutput(getMessage('individual_training_admin_cancel_selected')) . '</button> ';
	echo '<button class="btn btn-danger" type="submit" name="it_admin_cancel_all" value="1">' . escapeOutput(getMessage('individual_training_admin_cancel_all')) . '</button>';
	echo '</div>';
	echo '</form>';
}

?>
