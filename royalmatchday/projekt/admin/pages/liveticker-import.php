<?php

echo '<h1>' . escapeOutput(getMessage('liveticker-import_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo createErrorMessage(getMessage('alert_error_title'), getMessage('error_access_denied'), true);
	return;
}

function liveticker_import_action_codes(DbConnection $db) {
	$set = array();
	foreach (MatchTickerVariantService::getAllActionCodesForAdmin() as $c) {
		if ($c !== '') {
			$set[$c] = true;
		}
	}
	$result = $db->querySelect('DISTINCT aktion', 'spiel_text', '`active`=1 AND id > %d', 0);
	while ($row = $result->fetch_array()) {
		$a = isset($row['aktion']) ? trim((string) $row['aktion']) : '';
		if ($a !== '') {
			$set[$a] = true;
		}
	}
	$result->free();
	$all = array_keys($set);
	sort($all, SORT_STRING);
	return $all;
}

$competitionTypes = array('all', 'friendly', 'league', 'cup', 'cl', 'el', 'national', 'wm', 'em');
$competitionPhases = array('all', 'none', 'group', 'ko', 'quarter', 'semi', 'final');

$actionCodes = liveticker_import_action_codes($db);
$do = isset($_POST['do_liveticker_import']) ? (int) $_POST['do_liveticker_import'] : 0;
$postedSelect = isset($_POST['aktion_select']) ? (string) $_POST['aktion_select'] : '__filename__';
$postedCustom = isset($_POST['aktion_custom']) ? trim((string) $_POST['aktion_custom']) : '';
$postedCompType = isset($_POST['competition_type']) ? (string) $_POST['competition_type'] : 'all';
$postedCompPhase = isset($_POST['competition_phase']) ? (string) $_POST['competition_phase'] : 'all';
if (!in_array($postedCompType, $competitionTypes, true)) {
	$postedCompType = 'all';
}
if (!in_array($postedCompPhase, $competitionPhases, true)) {
	$postedCompPhase = 'all';
}
$postedReplace = isset($_POST['replace_names']) ? (string) $_POST['replace_names'] : '';
$postedUnique = !empty($_POST['unique_global']);

if ($do) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}

	$maxBytes = 4 * 1024 * 1024;
	$uploadOk = isset($_FILES['import_file'])
		&& is_array($_FILES['import_file'])
		&& isset($_FILES['import_file']['error'], $_FILES['import_file']['tmp_name'], $_FILES['import_file']['name'])
		&& $_FILES['import_file']['error'] === UPLOAD_ERR_OK
		&& is_uploaded_file($_FILES['import_file']['tmp_name'])
		&& is_readable($_FILES['import_file']['tmp_name']);

	if (!$uploadOk) {
		echo createErrorMessage(getMessage('alert_error_title'), getMessage('liveticker_import_error_upload'), true);
		$do = 0;
	} elseif (isset($_FILES['import_file']['size']) && (int) $_FILES['import_file']['size'] > $maxBytes) {
		echo createErrorMessage(getMessage('alert_error_title'), getMessage('liveticker_import_error_upload'), true);
		$do = 0;
	} else {
		$name = (string) $_FILES['import_file']['name'];
		$low = strtolower($name);
		if (substr($low, -4) !== '.rtf' && substr($low, -4) !== '.txt') {
			echo createErrorMessage(getMessage('alert_error_title'), getMessage('liveticker_import_error_upload'), true);
			$do = 0;
		}
	}

	if ($do) {
		$aktionForced = '';
		if ($postedSelect === '__filename__') {
			$aktionForced = '';
		} elseif ($postedSelect === '__custom__') {
			if ($postedCustom === '' || strlen($postedCustom) > 191 || !preg_match('/^[A-Za-z0-9_]+$/', $postedCustom)) {
				echo createErrorMessage(getMessage('alert_error_title'), getMessage('liveticker_import_error_aktion_custom'), true);
				$do = 0;
			} else {
				$aktionForced = $postedCustom;
			}
		} else {
			if (!in_array($postedSelect, $actionCodes, true)) {
				echo createErrorMessage(getMessage('alert_error_title'), getMessage('liveticker_import_error_aktion_choice'), true);
				$do = 0;
			} else {
				$aktionForced = $postedSelect;
			}
		}
	}

	if ($do) {
		$mysqli = $db->connection;
		$tmp = $_FILES['import_file']['tmp_name'];
		$basename = basename((string) $_FILES['import_file']['name']);

		$serviceOpts = array(
			'aktion_forced' => $aktionForced,
			// PHP benennt Uploads in phpXXXX.tmp um. Für "Kategorie aus
			// Dateiname" muss der fachliche Originalname erhalten bleiben.
			'original_basenames' => array($basename),
			'format' => 'auto',
			'competition_type' => $postedCompType,
			'competition_phase' => $postedCompPhase,
			'replace_names_raw' => $postedReplace,
			'unique_global' => $postedUnique,
			'mysqli' => $mysqli,
			'dry_run' => false,
			'out_php' => '',
			'base_folder' => BASE_FOLDER,
		);

		$result = LivetickerImportService::importFromFiles(array($tmp), $serviceOpts);
		foreach ($result['errors'] as $err) {
			echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($err), true);
		}
		if (!count($result['errors'])) {
			$st = $result['stats'];
			$summary = getMessage('liveticker_import_result');
			$summary = str_replace(
				array('{read}', '{inserted}', '{skipped_dup}', '{skipped_db}', '{skipped_empty}'),
				array((string) $st['read'], (string) $st['inserted'], (string) $st['skipped_dup'], (string) $st['skipped_db'], (string) $st['skipped_empty']),
				$summary
			);
			echo createSuccessMessage(getMessage('alert_save_success'), $summary, true);
		}
	}
}

echo '<div style="margin-bottom:14px;padding:10px 14px;background:#d1ecf1;border:1px solid #bee5eb;border-radius:3px;font-size:13px;">'
    . '🤖 <strong>Neu:</strong> <a href="index.php?site=liveticker-ai-generator">KI-Textgenerator</a> — '
    . 'Lässt die KI automatisch deutsche Kommentartexte für alle Aktionstypen generieren (Option A + B).'
    . '</div>';

echo '<p class="text-muted">' . getMessage('liveticker_import_intro') . '</p>';

echo '<form action="index.php?site=liveticker-import" method="post" class="form-horizontal" enctype="multipart/form-data" id="liveticker-import-form">';

echo '<div class="control-group mb-3"><label class="control-label">' . escapeOutput(getMessage('liveticker_import_file_label')) . '</label><div class="controls">';
echo '<input type="file" name="import_file" accept=".rtf,.txt" required class="form-control" />';
echo '</div></div>';

echo '<div class="control-group mb-3"><label class="control-label">' . escapeOutput(getMessage('liveticker_import_aktion_label')) . '</label><div class="controls">';
echo '<select name="aktion_select" id="liveticker_aktion_select" class="form-control">';
$selFn = $postedSelect === '__filename__' ? ' selected="selected"' : '';
echo '<option value="__filename__"' . $selFn . '>' . escapeOutput(getMessage('liveticker_import_aktion_filename')) . '</option>';
foreach ($actionCodes as $code) {
	$sel = ($postedSelect === $code) ? ' selected="selected"' : '';
	echo '<option value="' . escapeOutput($code) . '"' . $sel . '>' . escapeOutput($code) . '</option>';
}
$selCu = $postedSelect === '__custom__' ? ' selected="selected"' : '';
echo '<option value="__custom__"' . $selCu . '>' . escapeOutput(getMessage('liveticker_import_aktion_custom')) . '</option>';
echo '</select>';

$customDisplay = $postedSelect === '__custom__' ? '' : ' style="display:none"';
echo '<div id="liveticker_aktion_custom_wrap" class="mt-2"' . $customDisplay . '>';
echo '<label for="aktion_custom">' . escapeOutput(getMessage('liveticker_import_aktion_custom_label')) . '</label> ';
echo '<input type="text" name="aktion_custom" id="aktion_custom" class="form-control" maxlength="191" value="' . escapeOutput($postedCustom) . '" placeholder="z.B. Ecke_kein_Tor" />';
echo '<p class="help-block text-muted small">' . getMessage('liveticker_import_aktion_custom_help') . '</p>';
echo '</div>';
echo '</div></div>';

echo '<div class="control-group mb-3"><label class="control-label">' . escapeOutput(getMessage('liveticker_import_competition_type')) . '</label><div class="controls">';
echo '<select name="competition_type" class="form-control">';
foreach ($competitionTypes as $v) {
	$sel = ($postedCompType === $v) ? ' selected="selected"' : '';
	echo '<option value="' . escapeOutput($v) . '"' . $sel . '>' . escapeOutput($v) . '</option>';
}
echo '</select></div></div>';

echo '<div class="control-group mb-3"><label class="control-label">' . escapeOutput(getMessage('liveticker_import_competition_phase')) . '</label><div class="controls">';
echo '<select name="competition_phase" class="form-control">';
foreach ($competitionPhases as $v) {
	$sel = ($postedCompPhase === $v) ? ' selected="selected"' : '';
	echo '<option value="' . escapeOutput($v) . '"' . $sel . '>' . escapeOutput($v) . '</option>';
}
echo '</select></div></div>';

echo '<div class="control-group mb-3"><label class="control-label">' . escapeOutput(getMessage('liveticker_import_replace_names')) . '</label><div class="controls">';
echo '<textarea name="replace_names" class="form-control" rows="2">' . escapeOutput($postedReplace) . '</textarea>';
echo '<p class="help-block text-muted small">' . getMessage('liveticker_import_replace_names_help') . '</p>';
echo '</div></div>';

$chk = $postedUnique ? ' checked="checked"' : '';
echo '<div class="control-group mb-3"><div class="controls"><label class="checkbox">';
echo '<input type="checkbox" name="unique_global" value="1"' . $chk . ' /> ' . escapeOutput(getMessage('liveticker_import_unique_global'));
echo '</label>';
echo '<p class="help-block text-muted small">' . getMessage('liveticker_import_unique_global_help') . '</p>';
echo '</div></div>';

echo '<div class="form-actions"><button type="submit" class="btn btn-primary" name="do_liveticker_import" value="1">' . escapeOutput(getMessage('liveticker_import_submit')) . '</button></div>';
echo '</form>';

echo '<script>
(function() {
	var sel = document.getElementById("liveticker_aktion_select");
	var wrap = document.getElementById("liveticker_aktion_custom_wrap");
	if (!sel || !wrap) return;
	function sync() { wrap.style.display = (sel.value === "__custom__") ? "block" : "none"; }
	sel.addEventListener("change", sync);
	sync();
})();
</script>';
