<?php
/**
 * Admin: Vereine mit Manager, Inaktivität, Verein freigeben.
 * ?site=club-manager-overview
 */
if (!$admin['r_admin']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	exit;
}

if (!class_exists('ClubManagerAdminService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'ClubManagerAdminService', true);
	return;
}

$siteKey = isset($site) ? (string) $site : 'club-manager-overview';
$flash = '';

$minDays = isset($_REQUEST['min_days']) ? max(0, (int) $_REQUEST['min_days']) : 14;
$onlyInactive = !empty($_REQUEST['only_inactive']);
$includeReserve = !empty($_REQUEST['include_reserve']);
$includeNational = !empty($_REQUEST['include_national']);
$search = isset($_REQUEST['search']) ? trim((string) $_REQUEST['search']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($admin['r_demo'])) {
	$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = isset($_POST['action']) ? (string) $_POST['action'] : '';

	if ($action === 'free_one' && isset($_POST['verein_id'])) {
		$vid = (int) $_POST['verein_id'];
		$uid = isset($_POST['manager_user_id']) ? (int) $_POST['manager_user_id'] : 0;
		$res = ClubManagerAdminService::freeClub($db, $vid, $uid);
		if ((int) ($res['freed'] ?? 0) > 0) {
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('club_manager_overview_free_success_one')) . '</p>';
		} else {
			$err = isset($res['errors'][0]) ? (string) $res['errors'][0] : 'error';
			$flash = '<p class="alert alert-warning">' . escapeOutput(getMessage('club_manager_overview_free_error', $err)) . '</p>';
		}
	} elseif ($action === 'free_selected' && isset($_POST['verein_ids']) && is_array($_POST['verein_ids'])) {
		$map = array();
		foreach ($_POST['verein_ids'] as $vid) {
			$vid = (int) $vid;
			if ($vid > 0) {
				$uid = 0;
				if (isset($_POST['manager_user_id_map'][$vid])) {
					$uid = (int) $_POST['manager_user_id_map'][$vid];
				}
				$map[$vid] = $uid;
			}
		}
		if (count($map)) {
			$res = ClubManagerAdminService::freeClubsBulk($db, $map);
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('club_manager_overview_free_success_bulk', array(
				(int) ($res['freed'] ?? 0),
				(int) ($res['skipped'] ?? 0),
			))) . '</p>';
			if (!empty($res['errors'])) {
				$flash .= '<p class="alert alert-warning"><small>' . escapeOutput(implode('; ', $res['errors'])) . '</small></p>';
			}
		}
	} elseif ($action === 'free_filtered_inactive') {
		$rowsForBulk = ClubManagerAdminService::listManagedClubs($db, array(
			'min_days_inactive' => $minDays,
			'only_inactive' => true,
			'include_reserve' => $includeReserve,
			'include_national' => $includeNational,
			'search' => $search,
		));
		$map = array();
		foreach ($rowsForBulk as $row) {
			$map[(int) $row['verein_id']] = (int) ($row['manager_user_id'] ?? 0);
		}
		if (count($map)) {
			$res = ClubManagerAdminService::freeClubsBulk($db, $map);
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('club_manager_overview_free_success_bulk', array(
				(int) ($res['freed'] ?? 0),
				(int) ($res['skipped'] ?? 0),
			))) . '</p>';
		} else {
			$flash = '<p class="alert alert-info">' . escapeOutput(getMessage('empty_list')) . '</p>';
		}
	}
}

$rows = ClubManagerAdminService::listManagedClubs($db, array(
	'min_days_inactive' => $minDays,
	'only_inactive' => $onlyInactive,
	'include_reserve' => $includeReserve,
	'include_national' => $includeNational,
	'search' => $search,
));

$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
$inactiveCount = 0;
foreach ($rows as $row) {
	if ((int) ($row['days_inactive'] ?? 0) >= $minDays && $minDays > 0) {
		$inactiveCount++;
	}
}

echo '<h1>' . escapeOutput(getMessage('club_manager_overview_navlabel')) . '</h1>';
echo '<p class="text-muted">' . escapeOutput(getMessage('club_manager_overview_intro')) . '</p>';
echo $flash;

echo '<form method="get" class="well well-small" style="margin-bottom:16px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($siteKey) . '" />';
echo '<div class="form-inline">';
echo '<label style="margin-right:6px;">' . escapeOutput(getMessage('club_manager_overview_filter_days')) . '</label>';
echo '<input type="number" name="min_days" class="input-small" min="0" max="9999" value="' . (int) $minDays . '" style="width:70px;margin-right:12px;" />';
echo '<label class="checkbox" style="margin-right:12px;"><input type="checkbox" name="only_inactive" value="1"' . ($onlyInactive ? ' checked="checked"' : '') . ' /> ' . escapeOutput(getMessage('club_manager_overview_filter_only_inactive')) . '</label>';
echo '<label class="checkbox" style="margin-right:12px;"><input type="checkbox" name="include_reserve" value="1"' . ($includeReserve ? ' checked="checked"' : '') . ' /> ' . escapeOutput(getMessage('club_manager_overview_filter_reserve')) . '</label>';
echo '<label class="checkbox" style="margin-right:12px;"><input type="checkbox" name="include_national" value="1"' . ($includeNational ? ' checked="checked"' : '') . ' /> ' . escapeOutput(getMessage('club_manager_overview_filter_national')) . '</label>';
echo '<input type="text" name="search" class="input-medium" placeholder="' . escapeOutput(getMessage('club_manager_overview_filter_search')) . '" value="' . escapeOutput($search) . '" style="margin-right:8px;" />';
echo '<button type="submit" class="btn btn-default">' . escapeOutput(getMessage('button_display')) . '</button>';
echo '</div>';
echo '</form>';

echo '<p class="muted">' . escapeOutput(getMessage('club_manager_overview_stats', array(count($rows), $inactiveCount))) . '</p>';

if ($minDays > 0 && $inactiveCount > 0 && empty($admin['r_demo'])) {
	echo '<form method="post" style="margin-bottom:12px;" onsubmit="return confirm(' . json_encode(getMessage('club_manager_overview_confirm_bulk')) . ');">';
	echo '<input type="hidden" name="site" value="' . escapeOutput($siteKey) . '" />';
	echo '<input type="hidden" name="min_days" value="' . (int) $minDays . '" />';
	echo '<input type="hidden" name="only_inactive" value="' . ($onlyInactive ? '1' : '0') . '" />';
	echo '<input type="hidden" name="include_reserve" value="' . ($includeReserve ? '1' : '0') . '" />';
	echo '<input type="hidden" name="include_national" value="' . ($includeNational ? '1' : '0') . '" />';
	echo '<input type="hidden" name="search" value="' . escapeOutput($search) . '" />';
	echo '<input type="hidden" name="action" value="free_filtered_inactive" />';
	echo '<button type="submit" class="btn btn-danger">' . escapeOutput(getMessage('club_manager_overview_btn_free_inactive', $minDays)) . '</button>';
	echo '</form>';
}

if (!count($rows)) {
	echo createInfoMessage(getMessage('empty_list'), '', true);
	return;
}

echo '<form method="post" id="club-mgr-bulk-form">';
echo '<input type="hidden" name="site" value="' . escapeOutput($siteKey) . '" />';
echo '<input type="hidden" name="action" value="free_selected" />';

echo '<p style="margin-bottom:8px;">';
echo '<button type="submit" class="btn btn-warning" onclick="return confirm(' . json_encode(getMessage('club_manager_overview_confirm_selected')) . ');">' . escapeOutput(getMessage('club_manager_overview_btn_free_selected')) . '</button>';
echo '</p>';
echo '</form>';

echo '<div class="table-responsive"><table class="table table-striped table-bordered table-condensed">';
echo '<thead><tr>';
echo '<th style="width:28px;"><input type="checkbox" id="club-mgr-check-all" title="Alle" /></th>';
echo '<th>' . escapeOutput(getMessage('club_manager_overview_col_club')) . '</th>';
echo '<th>' . escapeOutput(getMessage('club_manager_overview_col_manager')) . '</th>';
echo '<th>' . escapeOutput(getMessage('club_manager_overview_col_last_online')) . '</th>';
echo '<th>' . escapeOutput(getMessage('club_manager_overview_col_days')) . '</th>';
echo '<th>' . escapeOutput(getMessage('club_manager_overview_col_type')) . '</th>';
echo '<th></th>';
echo '</tr></thead><tbody>';

foreach ($rows as $row) {
	$vid = (int) ($row['verein_id'] ?? 0);
	$uid = (int) ($row['manager_user_id'] ?? 0);
	$days = (int) ($row['days_inactive'] ?? 0);
	$lastOnline = (int) ($row['lastonline'] ?? 0);
	$rowClass = ($minDays > 0 && $days >= $minDays) ? ' class="warning"' : '';

	$typeLabel = getMessage('club_manager_overview_type_pro');
	if (!empty($row['is_national'])) {
		$typeLabel = getMessage('club_manager_overview_type_national');
	} elseif (!empty($row['is_reserve_team'])) {
		$typeLabel = getMessage('club_manager_overview_type_reserve');
	}

	echo '<tr' . $rowClass . '>';
	echo '<td><input type="checkbox" class="club-mgr-row-cb" form="club-mgr-bulk-form" name="verein_ids[]" value="' . $vid . '" />';
	echo '<input type="hidden" form="club-mgr-bulk-form" name="manager_user_id_map[' . $vid . ']" value="' . $uid . '" /></td>';
	echo '<td><strong>' . escapeOutput((string) ($row['verein_name'] ?? '')) . '</strong><br><small>ID ' . $vid;
	if ((int) ($row['liga_id'] ?? 0) > 0) {
		echo ' · Liga ' . (int) $row['liga_id'];
	}
	echo '</small></td>';
	echo '<td>';
	echo escapeOutput((string) ($row['nick'] ?? ''));
	echo '<br><small>User #' . $uid . ' · ' . escapeOutput((string) ($row['email'] ?? '')) . '</small>';
	if (!empty($row['has_deputy'])) {
		echo '<br><span class="label label-info">' . escapeOutput(getMessage('club_manager_overview_deputy')) . '</span>';
	}
	echo '</td>';
	echo '<td>' . escapeOutput(ClubManagerAdminService::formatTimestamp($lastOnline));
	if (strlen(trim((string) ($row['lastaction'] ?? '')))) {
		echo '<br><small class="muted">' . escapeOutput((string) $row['lastaction']) . '</small>';
	}
	echo '</td>';
	echo '<td><strong>' . escapeOutput(ClubManagerAdminService::formatDaysInactive($days)) . '</strong></td>';
	echo '<td>' . escapeOutput($typeLabel) . '</td>';
	echo '<td style="white-space:nowrap;">';
	echo '<a class="btn btn-mini" href="?site=manage&amp;entity=club&amp;id=' . $vid . '">' . escapeOutput(getMessage('club_manager_overview_edit_club')) . '</a> ';
	echo '<a class="btn btn-mini" href="?site=manage&amp;entity=users&amp;id=' . $uid . '">' . escapeOutput(getMessage('club_manager_overview_edit_user')) . '</a>';
	if (empty($admin['r_demo'])) {
		echo '<form method="post" style="display:inline;margin:0;" onsubmit="return confirm(' . json_encode(getMessage('club_manager_overview_confirm_one')) . ');">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($siteKey) . '" />';
		echo '<input type="hidden" name="action" value="free_one" />';
		echo '<input type="hidden" name="verein_id" value="' . $vid . '" />';
		echo '<input type="hidden" name="manager_user_id" value="' . $uid . '" />';
		echo '<button type="submit" class="btn btn-mini btn-danger" style="margin-left:4px;">' . escapeOutput(getMessage('club_manager_overview_btn_free')) . '</button>';
		echo '</form>';
	}
	echo '</td>';
	echo '</tr>';
}

echo '</tbody></table></div>';

echo '<script>
(function () {
	var all = document.getElementById("club-mgr-check-all");
	if (!all) return;
	all.addEventListener("change", function () {
		var boxes = document.querySelectorAll(".club-mgr-row-cb");
		for (var i = 0; i < boxes.length; i++) {
			boxes[i].checked = all.checked;
		}
	});
})();
</script>';
