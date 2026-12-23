<?php

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('HallOfFameService')) {
	throw new Exception('HallOfFameService missing');
}

HallOfFameService::ensureSchema($db);

$preLeagueId = isset($_REQUEST['league_id']) ? (int) $_REQUEST['league_id'] : 0;
$ctxRoot = rtrim((string) getConfig('context_root'), '/');

if (isset($_POST['save_hof_icon']) && !$admin['r_demo']) {
	try {
		HallOfFameService::saveAwardIconOverrideFromUpload(
			$i18n,
			$db,
			(string) ($_POST['icon_award_code'] ?? ''),
			(string) ($_POST['icon_context_type'] ?? ''),
			(string) ($_POST['icon_context_ref'] ?? ''),
			'icon_file'
		);
		echo createSuccessMessage(getMessage('alert_save_success'), getMessage('halloffame_icons_saved'), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), $e->getMessage(), true);
	}
}

if (isset($_POST['delete_hof_icon']) && !$admin['r_demo']) {
	$delId = (int) ($_POST['delete_icon_id'] ?? 0);
	if (HallOfFameService::deleteAwardIconOverride($db, $delId)) {
		echo createSuccessMessage(getMessage('alert_save_success'), getMessage('halloffame_icons_deleted'), true);
	}
}

$defs = HallOfFameService::getAwardDefinitions();
$globalAwardCodes = array();
$leagueAwardCodes = array();
foreach ($defs as $c => $d) {
	if (isset($d['scope']) && $d['scope'] === 'global_only') {
		$globalAwardCodes[$c] = $d['name'];
	}
	if (isset($d['scope']) && $d['scope'] === 'league_only') {
		$leagueAwardCodes[$c] = $d['name'];
	}
}

$intlComps = array(
	'cl' => getMessage('halloffame_icons_comp_cl'),
	'el' => getMessage('halloffame_icons_comp_el'),
	'ecl' => 'Conference League',
	'wm' => getMessage('halloffame_icons_comp_wm'),
	'em' => getMessage('halloffame_icons_comp_em'),
);

$leagues = array();
$lres = $db->querySelect('id, land, name', 'liga', '1=1 ORDER BY land ASC, name ASC');
while ($row = $lres->fetch_array()) {
	$leagues[] = $row;
}
$lres->free();

$overrides = HallOfFameService::listAwardIconOverrides($db);
$competitionAssets = array();
$assetQueries = array(
	array('Liga', 'liga', 'name', 'logo', 'league'),
	array('Pokal', 'cup', 'name', 'logo', 'cup'),
	array('Wettbewerb', 'competition_logo', 'name', 'logo', 'competitionlogo'),
	array('Verband', 'federation', 'name', 'logo', 'federation'),
);
foreach ($assetQueries as $assetQuery) {
	try {
		$ar = $db->connection->query("SELECT `" . $assetQuery[2] . "` AS `asset_name`,`" . $assetQuery[3] . "` AS `asset_file` FROM `" . $assetQuery[1] . "` WHERE TRIM(COALESCE(`" . $assetQuery[3] . "`,''))<>'' ORDER BY `" . $assetQuery[2] . "` ASC");
		if ($ar) {
			while ($assetRow = $ar->fetch_assoc()) {
				$assetRow['asset_type'] = $assetQuery[0];
				$assetRow['asset_bucket'] = $assetQuery[4];
				$competitionAssets[] = $assetRow;
			}
			$ar->free();
		}
	} catch (Throwable $e) {
		// Ältere Installationen können einzelne optionale Tabellen noch nicht besitzen.
	}
}

echo '<h1>' . escapeOutput(getMessage('halloffame_icons_title')) . '</h1>';
echo '<p class="muted">' . escapeOutput(getMessage('halloffame_icons_intro')) . '</p>';
echo '<p><a class="btn btn-default btn-sm" href="index.php?site=halloffame-admin">' . escapeOutput(getMessage('halloffame_admin_navlabel')) . '</a></p>';

// --- Global ---
echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_icons_section_global')) . '</h3>';
echo '<form method="post" enctype="multipart/form-data" class="form-horizontal" style="max-width:720px">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<input type="hidden" name="icon_context_type" value="global" />';
echo '<input type="hidden" name="icon_context_ref" value="" />';
echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_award')) . '</label><br/>';
echo '<select name="icon_award_code" class="form-control" required>';
foreach ($globalAwardCodes as $code => $label) {
	echo '<option value="' . escapeOutput($code) . '">' . escapeOutput($label . ' (' . $code . ')') . '</option>';
}
echo '</select></div>';
echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_image')) . '</label><br/>';
echo '<input type="file" name="icon_file" accept="image/png,image/jpeg,image/gif" required /></div>';
echo '<button type="submit" name="save_hof_icon" value="1" class="btn btn-primary">' . escapeOutput(getMessage('button_save')) . '</button>';
echo '</form>';

// --- League ---
echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_icons_section_league')) . '</h3>';
if (!count($leagues)) {
	echo '<p class="muted">' . escapeOutput(getMessage('halloffame_icons_no_leagues')) . '</p>';
} else {
	echo '<form method="post" enctype="multipart/form-data" class="form-horizontal" style="max-width:720px">';
	echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
	echo '<input type="hidden" name="icon_context_type" value="league" />';
	echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_league')) . '</label><br/>';
	echo '<select name="icon_context_ref" class="form-control" required>';
	foreach ($leagues as $L) {
		$lid = (int) $L['id'];
		$sel = ($preLeagueId === $lid) ? ' selected="selected"' : '';
		echo '<option value="' . $lid . '"' . $sel . '>' . escapeOutput($L['land'] . ' – ' . $L['name']) . '</option>';
	}
	echo '</select></div>';
	echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_award')) . '</label><br/>';
	echo '<select name="icon_award_code" class="form-control" required>';
	foreach ($leagueAwardCodes as $code => $label) {
		echo '<option value="' . escapeOutput($code) . '">' . escapeOutput($label . ' (' . $code . ')') . '</option>';
	}
	echo '</select></div>';
	echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_image')) . '</label><br/>';
	echo '<input type="file" name="icon_file" accept="image/png,image/jpeg,image/gif" required /></div>';
	echo '<button type="submit" name="save_hof_icon" value="1" class="btn btn-primary">' . escapeOutput(getMessage('button_save')) . '</button>';
	echo '</form>';
}

// --- International & WM/EM ---
echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_icons_section_intl')) . '</h3>';
echo '<form method="post" enctype="multipart/form-data" class="form-horizontal" style="max-width:720px" id="hofIconIntlForm">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<input type="hidden" name="icon_context_type" value="intl" />';
echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_competition')) . '</label><br/>';
echo '<select name="icon_context_ref" id="hofIntlComp" class="form-control" required>';
foreach ($intlComps as $ck => $clab) {
	echo '<option value="' . escapeOutput($ck) . '">' . escapeOutput($clab) . '</option>';
}
echo '</select></div>';
echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_award')) . '</label><br/>';
echo '<select name="icon_award_code" id="hofIntlAward" class="form-control" required>';
foreach ($intlComps as $ck => $_cl) {
	foreach ($defs as $c => $d) {
		if (preg_match('/^int_' . preg_quote($ck, '/') . '_/', $c)) {
			echo '<option value="' . escapeOutput($c) . '" data-comp="' . escapeOutput($ck) . '">' . escapeOutput($d['name'] . ' (' . $c . ')') . '</option>';
		}
	}
}
echo '</select></div>';
echo '<div class="mb-2"><label>' . escapeOutput(getMessage('halloffame_icons_field_image')) . '</label><br/>';
echo '<input type="file" name="icon_file" accept="image/png,image/jpeg,image/gif" required /></div>';
echo '<button type="submit" name="save_hof_icon" value="1" class="btn btn-primary">' . escapeOutput(getMessage('button_save')) . '</button>';
echo '</form>';
?>
<script>
(function () {
	var comp = document.getElementById('hofIntlComp');
	var award = document.getElementById('hofIntlAward');
	if (!comp || !award) return;
	function filterAwards() {
		var v = comp.value;
		var opts = award.querySelectorAll('option');
		var first = null;
		for (var i = 0; i < opts.length; i++) {
			var o = opts[i];
			var ok = o.getAttribute('data-comp') === v;
			o.style.display = ok ? '' : 'none';
			o.disabled = !ok;
			if (ok && !first) first = o;
		}
		if (first) {
			award.value = first.value;
		}
	}
	comp.addEventListener('change', filterAwards);
	filterAwards();
})();
</script>
<?php

echo '<hr /><h3>' . escapeOutput(getMessage('halloffame_icons_list_title')) . '</h3>';
if (!count($overrides)) {
	echo '<p class="muted">' . escapeOutput(getMessage('halloffame_icons_list_empty')) . '</p>';
} else {
	$delConfirmJs = json_encode(getMessage('halloffame_icons_delete_confirm'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
	echo '<table class="table table-striped table-bordered"><thead><tr>';
	echo '<th>' . escapeOutput(getMessage('halloffame_icons_col_preview')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('halloffame_icons_col_context')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('halloffame_icons_col_award')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('halloffame_icons_col_file')) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody>';
	foreach ($overrides as $ov) {
		$fn = basename((string) $ov['image_file']);
		$imgUrl = $ctxRoot . '/uploads/hof_awards/' . rawurlencode($fn);
		$ctxLabel = (string) $ov['context_type'];
		if ($ctxLabel === 'global') {
			$ctxLabel = getMessage('halloffame_icons_ctx_global');
		} elseif ($ctxLabel === 'league') {
			$ln = strlen((string) $ov['league_name']) ? $ov['league_name'] : ('ID ' . $ov['context_ref']);
			$ctxLabel = getMessage('halloffame_icons_ctx_league') . ': ' . $ln;
		} elseif ($ctxLabel === 'intl') {
			$ck = (string) $ov['context_ref'];
			$ctxLabel = isset($intlComps[$ck]) ? $intlComps[$ck] : $ck;
		}
		$awardLabel = isset($defs[$ov['award_code']]) ? $defs[$ov['award_code']]['name'] : $ov['award_code'];
		echo '<tr>';
		echo '<td style="width:72px"><img src="' . escapeOutput($imgUrl) . '" alt="" style="max-width:64px;max-height:64px;object-fit:contain" /></td>';
		echo '<td>' . escapeOutput($ctxLabel) . '</td>';
		echo '<td>' . escapeOutput($awardLabel) . '<br/><span class="muted">' . escapeOutput($ov['award_code']) . '</span></td>';
		echo '<td><code>' . escapeOutput($fn) . '</code></td>';
		echo '<td><form method="post" style="margin:0" onsubmit=\'return confirm(' . $delConfirmJs . ');\'>';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
		echo '<input type="hidden" name="delete_icon_id" value="' . (int) $ov['id'] . '" />';
		echo '<button type="submit" name="delete_hof_icon" value="1" class="btn btn-danger btn-sm">' . escapeOutput(getMessage('button_delete')) . '</button>';
		echo '</form></td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}

echo '<hr /><h3>Weitere aktive Wettbewerbsgrafiken</h3>';
echo '<p class="muted">Hier werden zusätzlich alle aktuell zugeordneten Liga-, Pokal-, Wettbewerbs- und Verbandslogos angezeigt.</p>';
if (!count($competitionAssets)) {
	echo '<p class="muted">Keine weiteren Wettbewerbsgrafiken zugeordnet.</p>';
} else {
	echo '<table class="table table-striped table-bordered"><thead><tr><th>Vorschau</th><th>Typ</th><th>Zuordnung</th><th>Datei</th></tr></thead><tbody>';
	foreach ($competitionAssets as $asset) {
		$fn = basename(str_replace('\\', '/', (string) $asset['asset_file']));
		$url = $ctxRoot . '/uploads/' . rawurlencode((string) $asset['asset_bucket']) . '/' . rawurlencode($fn);
		echo '<tr><td style="width:72px"><img src="' . escapeOutput($url) . '" alt="" style="max-width:64px;max-height:64px;object-fit:contain" /></td>';
		echo '<td>' . escapeOutput($asset['asset_type']) . '</td><td>' . escapeOutput($asset['asset_name']) . '</td><td><code>' . escapeOutput($fn) . '</code></td></tr>';
	}
	echo '</tbody></table>';
}
