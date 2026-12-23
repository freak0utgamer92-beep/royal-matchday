<?php
if (!isset($entity) || $entity !== 'youthplayer' || !class_exists('PlayerGlobalAttributeService')) {
	return;
}
if (class_exists('DbConnection')) {
	try {
		$dbGa = DbConnection::getInstance();
		PlayerGlobalAttributeService::ensureYouthplayerSchema($dbGa);
	} catch (Throwable $e) {
		// ignore
	}
}
if (!class_exists('PlayerAttributeDefinitionService')) {
	return;
}
$pg = 'Mittelfeld';
$pm = '';
if (isset($row) && is_array($row)) {
	$pg = isset($row['position']) ? (string) $row['position'] : 'Mittelfeld';
	$pm = isset($row['position_main']) ? trim((string) $row['position_main']) : '';
}
if (isset($show) && $show === 'add') {
	if (isset($_REQUEST['position']) && strlen(trim((string) $_REQUEST['position']))) {
		$pg = (string) $_REQUEST['position'];
	}
	if (isset($_REQUEST['position_main'])) {
		$pm = trim((string) $_REQUEST['position_main']);
	}
}
if (array_key_exists('position', $_POST)) {
	$pg = (string) $_POST['position'];
}
if (array_key_exists('position_main', $_POST)) {
	$pm = trim((string) $_POST['position_main']);
}
if (!strlen($pm)) {
	$pm = PlayerAttributeDefinitionService::defaultMainPositionFromGroup($pg);
}
?>
<fieldset class="mb-3" data-admin-attribute-fieldset="global">
	<legend><?php echo getMessage('youthplayer_admin_fieldset_ga'); ?></legend>
	<p class="text-muted small"><?php echo getMessage('youthplayer_admin_fieldset_ga_hint'); ?></p>
	<div class="row">
	<?php
	foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
		if (PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($gaKey, $pm)) {
			continue;
		}
		$col = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
		$lab = PlayerGlobalAttributeService::getAttributeLabelDe($gaKey);
		$val = '';
		if (array_key_exists($col, $_POST)) {
			$val = (int) $_POST[$col];
		} elseif (isset($row) && is_array($row) && isset($row[$col])) {
			$val = (int) $row[$col];
		} else {
			$val = 50;
		}
		echo '<div class="col-md-3 col-6 mb-2" data-admin-field="' . escapeOutput($col) . '">';
		echo '<label class="form-label" for="' . escapeOutput($col) . '">' . escapeOutput($lab) . '</label>';
		echo '<input type="number" class="form-control" name="' . escapeOutput($col) . '" id="' . escapeOutput($col) . '" min="1" max="99" value="' . (int) $val . '" />';
		echo '</div>';
	}
	?>
	</div>
</fieldset>
