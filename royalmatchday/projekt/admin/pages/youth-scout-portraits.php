<?php
echo '<h1>' . escapeOutput(getMessage('youth-scout-portraits_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	return;
}

if (!class_exists('YouthScoutingMissionService')) {
	echo '<p class="text-error">' . escapeOutput(getMessage('youth_scout_portraits_err_service')) . '</p>';
	return;
}
try {
	YouthScoutingMissionService::ensureSchema($db);
} catch (Exception $e) {
	// fail open: keep page renderable even on partial schema issues
}

if ((int) getConfig('youth_enabled', 1) !== 1) {
	echo '<p class="text-muted">' . escapeOutput(getMessage('youth_scout_portraits_err_disabled')) . '</p>';
	return;
}

try {
	if (isset($_POST['run_regen']) && $_POST['run_regen'] === '1') {
		if ($admin['r_demo']) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
		} else {
			$limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 5000;
			$limit = max(1, min(5000, $limit));
			$mode = isset($_POST['mode']) ? (string) $_POST['mode'] : 'missing';
			$onlyMissing = ($mode !== 'all');
			$stats = YouthScoutingMissionService::regenerateCandidatePortraits($db, $onlyMissing, $limit);
			echo createSuccessMessage(getMessage('alert_save_success'), getMessage('youth_scout_portraits_success', array(
				(string) ($stats['updated'] ?? 0),
				(string) ($stats['scanned'] ?? 0)
			)), true);
		}
	}
} catch (Throwable $e) {
	echo createErrorMessage('Scout-Portraits Fehler', escapeOutput($e->getMessage()), true);
}

try {
	if (isset($_POST['run_player_backfill']) && $_POST['run_player_backfill'] === '1') {
		if ($admin['r_demo']) {
			echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
		} else {
			$limit = isset($_POST['player_limit']) ? (int) $_POST['player_limit'] : 5000;
			$limit = max(1, min(5000, $limit));
			$mode = isset($_POST['player_mode']) ? (string) $_POST['player_mode'] : 'missing';
			$onlyMissing = ($mode !== 'all');
			$stats = YouthScoutingMissionService::backfillYouthPlayerPortraits($db, $onlyMissing, $limit);
			echo createSuccessMessage(getMessage('alert_save_success'), getMessage('youth_scout_player_portraits_success', array(
				(string) ($stats['updated'] ?? 0),
				(string) ($stats['scanned'] ?? 0)
			)), true);
		}
	}
} catch (Throwable $e) {
	echo createErrorMessage('Scout-Player-Portraits Fehler', escapeOutput($e->getMessage()), true);
}

$candTotal = 0;
$candWithUrl = 0;
$candLocal = 0;
$candMissing = 0;
$candExternal = 0;
if (class_exists('YouthScoutingMissionService')) {
	try {
		$rTotal = $db->querySelect('COUNT(*) AS c', YouthScoutingMissionService::TABLE_CANDIDATE, '1=1', array(), 1);
		$rowTotal = $rTotal ? $rTotal->fetch_array() : null;
		if ($rTotal) { $rTotal->free(); }
		$candTotal = (int) ($rowTotal['c'] ?? 0);

		$rWith = $db->querySelect('COUNT(*) AS c', YouthScoutingMissionService::TABLE_CANDIDATE, "portrait_url IS NOT NULL AND portrait_url <> ''", array(), 1);
		$rowWith = $rWith ? $rWith->fetch_array() : null;
		if ($rWith) { $rWith->free(); }
		$candWithUrl = (int) ($rowWith['c'] ?? 0);

		$rLocal = $db->querySelect('COUNT(*) AS c', YouthScoutingMissionService::TABLE_CANDIDATE, "portrait_url LIKE '/generated/youth_scout_portraits/%%'", array(), 1);
		$rowLocal = $rLocal ? $rLocal->fetch_array() : null;
		if ($rLocal) { $rLocal->free(); }
		$candLocal = (int) ($rowLocal['c'] ?? 0);

		$candMissing = max(0, $candTotal - $candWithUrl);
		$candExternal = max(0, $candWithUrl - $candLocal);
	} catch (Throwable $e) {
		// stats are optional; keep page functional
		echo createErrorMessage('Portrait-Status Fehler', escapeOutput($e->getMessage()), true);
	}
}
?>

<p class="text-muted"><?php echo escapeOutput(getMessage('youth_scout_portraits_intro')); ?></p>
<div class="alert alert-info" style="max-width:860px;">
	<strong>Portrait-Status (Kandidaten):</strong>
	Gesamt: <strong><?php echo (int) $candTotal; ?></strong> ·
	mit `portrait_url`: <strong><?php echo (int) $candWithUrl; ?></strong> ·
	lokal gecached: <strong><?php echo (int) $candLocal; ?></strong> ·
	extern (noch nicht lokal): <strong><?php echo (int) $candExternal; ?></strong> ·
	ohne Bild: <strong><?php echo (int) $candMissing; ?></strong>
</div>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="run_regen" value="1" />

	<div class="control-group">
		<label class="control-label" for="mode"><?php echo escapeOutput(getMessage('youth_scout_portraits_label_mode')); ?></label>
		<div class="controls">
			<select id="mode" name="mode">
				<option value="missing"><?php echo escapeOutput(getMessage('youth_scout_portraits_mode_missing')); ?></option>
				<option value="all"><?php echo escapeOutput(getMessage('youth_scout_portraits_mode_all')); ?></option>
			</select>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="limit"><?php echo escapeOutput(getMessage('youth_scout_portraits_label_limit')); ?></label>
		<div class="controls">
			<input type="number" id="limit" name="limit" value="5000" min="1" max="5000" class="input-small" />
			<span class="help-inline"><?php echo escapeOutput(getMessage('youth_scout_portraits_help_limit')); ?></span>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo escapeOutput(getMessage('youth_scout_portraits_submit')); ?></button>
	</div>
</form>

<hr />
<p class="text-muted"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_intro')); ?></p>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="run_player_backfill" value="1" />

	<div class="control-group">
		<label class="control-label" for="player_mode"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_label_mode')); ?></label>
		<div class="controls">
			<select id="player_mode" name="player_mode">
				<option value="missing"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_mode_missing')); ?></option>
				<option value="all"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_mode_all')); ?></option>
			</select>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="player_limit"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_label_limit')); ?></label>
		<div class="controls">
			<input type="number" id="player_limit" name="player_limit" value="5000" min="1" max="5000" class="input-small" />
			<span class="help-inline"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_help_limit')); ?></span>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo escapeOutput(getMessage('youth_scout_player_portraits_submit')); ?></button>
	</div>
</form>
