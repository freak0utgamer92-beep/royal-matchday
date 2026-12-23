<?php
$mainTitle = getMessage('leaguecup_fix_schedule_title');
echo '<h1>' . escapeOutput($mainTitle) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

echo '<p>' . escapeOutput(getMessage('leaguecup_fix_schedule_intro')) . '</p>';

$seasonOptions = array();
$res = $db->querySelect(
	'S.id AS sid, S.name AS sname, S.liga_id AS lid, L.name AS lname, L.land AS lland',
	'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id',
	"S.beendet = '0' ORDER BY S.id DESC",
	array(),
	800
);
while ($row = $res->fetch_array()) {
	$seasonOptions[] = $row;
}
$res->free();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_shift'])) {
	if ($admin['r_demo']) {
		$err[] = getMessage('validationerror_no_changes_as_demo');
	} else {
		$seasonId = isset($_POST['saison_id']) ? (int) $_POST['saison_id'] : 0;
		if ($seasonId < 1) {
			$err[] = getMessage('leaguecup_fix_schedule_err_noseason');
		} else {
			$sr = $db->querySelect('liga_id', 'saison', 'id = %d', $seasonId, 1);
			$srow = $sr ? $sr->fetch_array() : null;
			if ($sr) {
				$sr->free();
			}
			$ligaId = (int) ($srow['liga_id'] ?? 0);
			if ($ligaId < 1) {
				$err[] = getMessage('leaguecup_fix_schedule_err_noseason');
			} elseif (class_exists('LeagueCupScheduleConflictService')) {
				$out = LeagueCupScheduleConflictService::shiftLeagueMatchesForCupBusyDays($db, $seasonId, $ligaId);
				$msg = sprintf(getMessage('leaguecup_fix_schedule_result'), (int) $out['scanned'], (int) $out['shifted']);
				echo createSuccessMessage($msg, '', true);
			}
		}
	}
}

if (isset($err) && count($err)) {
	foreach ($err as $e) {
		echo createErrorMessage($e);
	}
}

echo '<form method="post" action="">';
echo '<p><label for="saison_id">' . escapeOutput(getMessage('leaguecup_fix_schedule_label_season')) . '</label><br>';
echo '<select name="saison_id" id="saison_id" required>';
echo '<option value="">' . escapeOutput(getMessage('leaguecup_fix_schedule_placeholder')) . '</option>';
foreach ($seasonOptions as $o) {
	$sid = (int) ($o['sid'] ?? 0);
	if ($sid < 1) {
		continue;
	}
	$label = trim((string) ($o['lland'] ?? '') . ' — ' . ($o['lname'] ?? '') . ' — ' . ($o['sname'] ?? ''));
	echo '<option value="' . (int) $sid . '">' . escapeOutput($label) . '</option>';
}
echo '</select></p>';
echo '<p><button type="submit" name="run_shift" value="1">' . escapeOutput(getMessage('leaguecup_fix_schedule_submit')) . '</button></p>';
echo '</form>';
