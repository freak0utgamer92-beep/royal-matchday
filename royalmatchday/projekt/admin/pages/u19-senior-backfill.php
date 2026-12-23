<?php

echo '<h1>' . escapeOutput(getMessage('u19-senior-backfill_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	return;
}

if (!class_exists('YouthPlayersDataService')) {
	echo '<p class="text-error">' . escapeOutput(getMessage('u19_senior_backfill_err_service')) . '</p>';
	return;
}

if ((int) getConfig('youth_enabled', 1) !== 1) {
	echo '<p class="text-muted">' . escapeOutput(getMessage('u19_senior_backfill_err_disabled')) . '</p>';
	return;
}

if (isset($_POST['run_backfill']) && $_POST['run_backfill'] === '1') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$chunk = isset($_POST['chunk_size']) ? (int) $_POST['chunk_size'] : 500;
		$chunk = max(50, min(5000, $chunk));
		$maxPasses = isset($_POST['max_passes']) ? (int) $_POST['max_passes'] : 200;
		$maxPasses = max(1, min(2000, $maxPasses));

		$afterId = 0;
		$afterYouthId = 0;
		$totalUpdated = 0;
		$totalUpdatedMv = 0;
		$totalCappedLegacy = 0;
		$totalCappedAttrs = 0;
		$totalScanned = 0;
		$passes = 0;
		$incomplete = false;

		for ($i = 0; $i < $maxPasses; $i++) {
			$r = YouthPlayersDataService::backfillSeniorU19EconomyAndStrengthBatch($db, $chunk, $afterId);
			$ry = YouthPlayersDataService::backfillYouthPlayerEconomyAndStrengthBatch($db, $chunk, $afterYouthId);
			$totalUpdated += (int) ($r['updated'] ?? 0);
			$totalUpdated += (int) ($ry['updated'] ?? 0);
			$totalUpdatedMv += (int) ($r['updated_mv'] ?? 0);
			$totalUpdatedMv += (int) ($ry['updated_mv'] ?? 0);
			$totalCappedLegacy += (int) ($r['capped_legacy'] ?? 0);
			$totalCappedLegacy += (int) ($ry['capped_legacy'] ?? 0);
			$totalCappedAttrs += (int) ($r['capped_attributes'] ?? 0);
			$totalCappedAttrs += (int) ($ry['capped_attributes'] ?? 0);
			$totalScanned += (int) ($r['scanned'] ?? 0);
			$totalScanned += (int) ($ry['scanned'] ?? 0);
			$passes++;
			if (!empty($r['no_more_ids']) && !empty($ry['no_more_ids'])) {
				break;
			}
			$afterId = (int) ($r['next_after_id'] ?? 0);
			$afterYouthId = (int) ($ry['next_after_id'] ?? 0);
			if ($i + 1 >= $maxPasses) {
				$incomplete = true;
			}
		}

		$body = getMessage('u19_senior_backfill_result', array(
			(string) $totalUpdated,
			(string) $totalUpdatedMv,
			(string) $totalCappedLegacy,
			(string) $totalCappedAttrs,
			(string) $totalScanned,
			(string) $passes
		));
		if ($incomplete) {
			$body .= ' ' . getMessage('u19_senior_backfill_warn_incomplete');
		}
		echo createSuccessMessage(getMessage('alert_save_success'), $body, true);
	}
}
?>

<p class="text-muted"><?php echo getMessage('u19_senior_backfill_intro'); ?></p>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="run_backfill" value="1" />

	<div class="control-group">
		<label class="control-label" for="chunk_size"><?php echo getMessage('u19_senior_backfill_label_chunk'); ?></label>
		<div class="controls">
			<input type="number" id="chunk_size" name="chunk_size" value="500" min="50" max="5000" class="input-small" />
			<span class="help-inline"><?php echo getMessage('u19_senior_backfill_help_chunk'); ?></span>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="max_passes"><?php echo getMessage('u19_senior_backfill_label_passes'); ?></label>
		<div class="controls">
			<input type="number" id="max_passes" name="max_passes" value="200" min="1" max="2000" class="input-small" />
			<span class="help-inline"><?php echo getMessage('u19_senior_backfill_help_passes'); ?></span>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo getMessage('u19_senior_backfill_submit'); ?></button>
	</div>
</form>
