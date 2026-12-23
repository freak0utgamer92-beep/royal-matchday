<?php
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

echo '<h1>' . escapeOutput(getMessage('matchticker-icons_navlabel')) . '</h1>';

if (!class_exists('MatchTickerIconService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'MatchTickerIconService nicht gefunden.', true);
	return;
}

MatchTickerIconService::ensureSchema($db);
$flash = '';

if (isset($_POST['save_icon'])) {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$actionKey = trim((string) ($_POST['action_key'] ?? ''));
			if ($actionKey === '') {
				throw new Exception('Bitte Aktionstyp wählen.');
			}

			if (!empty($_POST['remove_icon'])) {
				MatchTickerIconService::removeOverride($db, $actionKey);
				$flash = createSuccessMessage(getMessage('alert_save_success'), 'Icon-Zuordnung entfernt.', true);
			} else {
				if (!isset($_FILES['icon_file']) || (int) ($_FILES['icon_file']['error'] ?? 4) !== 0) {
					throw new Exception('Bitte eine Icon-Datei auswählen.');
				}
				$tmp = (string) ($_FILES['icon_file']['tmp_name'] ?? '');
				$orig = (string) ($_FILES['icon_file']['name'] ?? '');
				if (!is_uploaded_file($tmp)) {
					throw new Exception('Upload ungültig.');
				}
				$ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
				$allowed = array('png', 'svg', 'gif', 'jpg', 'jpeg', 'webp');
				if (!in_array($ext, $allowed, true)) {
					throw new Exception('Nur png, svg, gif, jpg, jpeg, webp erlaubt.');
				}
				$base = preg_replace('/[^a-z0-9_\-]+/i', '_', strtolower($actionKey));
				$fileName = $base . '_' . time() . '.' . $ext;
				$dir = MatchTickerIconService::ensureUploadDir();
				$target = $dir . DIRECTORY_SEPARATOR . $fileName;
				if (!@move_uploaded_file($tmp, $target)) {
					throw new Exception('Datei konnte nicht gespeichert werden.');
				}
				MatchTickerIconService::saveOverride($db, $actionKey, $fileName);
				$flash = createSuccessMessage(getMessage('alert_save_success'), 'Icon gespeichert.', true);
			}
		} catch (Exception $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['bulk_remove_icons'])) {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$keys = $_POST['remove_keys'] ?? array();
			if ((!is_array($keys) || count($keys) < 1) && !empty($_POST['remove_keys_payload'])) {
				$keys = explode("\n", (string) $_POST['remove_keys_payload']);
			}
			if (!is_array($keys) || count($keys) < 1) {
				throw new Exception('Bitte mindestens einen Aktionstyp auswählen.');
			}
			$removed = 0;
			foreach ($keys as $key) {
				$actionKey = trim((string) $key);
				if ($actionKey === '') {
					continue;
				}
				MatchTickerIconService::removeOverride($db, $actionKey);
				$removed++;
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), $removed . ' Icon-Zuordnungen entfernt.', true);
		} catch (Exception $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['bulk_apply_icon'])) {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$keys = $_POST['action_keys'] ?? array();
			if ((!is_array($keys) || count($keys) < 1) && !empty($_POST['action_keys_payload'])) {
				$keys = explode("\n", (string) $_POST['action_keys_payload']);
			}
			$cleanKeys = array();
			if (is_array($keys)) {
				foreach ($keys as $k) {
					$k = trim((string) $k);
					if ($k !== '') {
						$cleanKeys[$k] = true;
					}
				}
			}
			$keys = array_keys($cleanKeys);
			if (count($keys) < 1) {
				throw new Exception('Bitte mindestens einen Aktionstyp auswählen.');
			}
			if (!isset($_FILES['bulk_icon_file']) || (int) ($_FILES['bulk_icon_file']['error'] ?? 4) !== 0) {
				throw new Exception('Bitte eine Icon-Datei auswählen.');
			}
			$tmp = (string) ($_FILES['bulk_icon_file']['tmp_name'] ?? '');
			$orig = (string) ($_FILES['bulk_icon_file']['name'] ?? '');
			if (!is_uploaded_file($tmp)) {
				throw new Exception('Upload ungültig.');
			}
			$ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
			$allowed = array('png', 'svg', 'gif', 'jpg', 'jpeg', 'webp');
			if (!in_array($ext, $allowed, true)) {
				throw new Exception('Nur png, svg, gif, jpg, jpeg, webp erlaubt.');
			}
			$dir = MatchTickerIconService::ensureUploadDir();
			$uploaded = 0;
			foreach ($keys as $actionKey) {
				$base = preg_replace('/[^a-z0-9_\-]+/i', '_', strtolower($actionKey));
				$fileName = $base . '_' . time() . '_' . $uploaded . '.' . $ext;
				$target = $dir . DIRECTORY_SEPARATOR . $fileName;
				if ($uploaded === 0) {
					if (!@move_uploaded_file($tmp, $target)) {
						throw new Exception('Datei konnte nicht gespeichert werden.');
					}
				} else {
					if (!@copy($dir . DIRECTORY_SEPARATOR . $firstFile, $target)) {
						throw new Exception('Datei konnte nicht kopiert werden.');
					}
				}
				if ($uploaded === 0) {
					$firstFile = $fileName;
				}
				MatchTickerIconService::saveOverride($db, $actionKey, $fileName);
				$uploaded++;
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Icon für ' . $uploaded . ' Aktionstyp(en) gespeichert.', true);
		} catch (Exception $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['bulk_set_no_icon'])) {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$keys = $_POST['action_keys'] ?? array();
			if ((!is_array($keys) || count($keys) < 1) && !empty($_POST['action_keys_payload'])) {
				$keys = explode("\n", (string) $_POST['action_keys_payload']);
			}
			$cleanKeys = array();
			if (is_array($keys)) {
				foreach ($keys as $k) {
					$k = trim((string) $k);
					if ($k !== '') {
						$cleanKeys[$k] = true;
					}
				}
			}
			$keys = array_keys($cleanKeys);
			if (count($keys) < 1) {
				throw new Exception('Bitte mindestens einen Aktionstyp auswählen.');
			}
			$changed = 0;
			foreach ($keys as $actionKey) {
				MatchTickerIconService::saveOverride($db, $actionKey, '__none__');
				$changed++;
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Für ' . $changed . ' Aktionstyp(en) wurde "kein Icon" gesetzt.', true);
		} catch (Exception $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

echo $flash;

$actionKeys = MatchTickerIconService::getActionKeysFromSpielText($db);
$overrides = MatchTickerIconService::getOverridesMap($db);
$filterMode = trim((string) ($_REQUEST['filter_mode'] ?? 'all'));
if ($filterMode !== 'custom' && $filterMode !== 'default') {
	$filterMode = 'all';
}
$spriteUrl = rtrim((string) getConfig('context_root'), '/') . '/img/icons-websoccer-32.png';
$defaultSpritePositions = array(
	'websoccericon-goal' => '-95px -32px',
	'websoccericon-yellowcard' => '-223px -96px',
	'websoccericon-redcard' => '-160px -96px',
	'websoccericon-substitution' => '-223px -163px',
	'websoccericon-injury' => '-222px -224px',
	'websoccericon-shoot' => '-95px -225px',
	'websoccericon-attempt' => '-31px -225px',
	'websoccericon-penalty' => '-160px -224px',
	'websoccericon-matchcompleted' => '-159px -30px',
	'websoccericon-corner' => '-31px -160px',
	'websoccericon-tacticschange' => '-95px -160px',
);
?>

<p class="muted">Für jeden Liveticker-Aktionstyp kannst du ein eigenes Icon hochladen, "kein Icon" erzwingen oder die Zuordnung entfernen.</p>
<p class="muted"><strong>Hinweis:</strong> Neue Tor-Kategorien in <code>spiel_text</code> sollten mit <code>Tor_</code> oder <code>Tor </code> beginnen (z.&nbsp;B. <code>Tor_Kopfball</code>), damit sie in der Übersicht als Torschütze zählen und ein Tor-Icon erhalten. Bei „Kein Standard-Icon“ kannst du trotzdem ein Custom-Icon hochladen.</p>
<form method="get" class="form-inline" style="margin-bottom: 12px;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<label for="filter_mode"><strong>Filter:</strong></label>
	<select id="filter_mode" name="filter_mode" style="margin-left:8px;">
		<option value="all"<?php echo ($filterMode === 'all') ? ' selected="selected"' : ''; ?>>Alle</option>
		<option value="custom"<?php echo ($filterMode === 'custom') ? ' selected="selected"' : ''; ?>>Nur mit Custom-Icon</option>
		<option value="default"<?php echo ($filterMode === 'default') ? ' selected="selected"' : ''; ?>>Nur Standard</option>
	</select>
	<button type="submit" class="btn btn-small" style="margin-left:8px;">Anwenden</button>
</form>
<form method="post" enctype="multipart/form-data" class="well well-small" onsubmit="(function(f){var c=document.querySelectorAll('.js-action-select:checked');var vals=[];for(var i=0;i<c.length;i++){vals.push(c[i].value);}f.action_keys_payload.value=vals.join('\n');})(this);return true;" style="margin-bottom:12px;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="filter_mode" value="<?php echo escapeOutput($filterMode); ?>" />
	<input type="hidden" name="action_keys_payload" value="" />
	<strong>Bulk-Aktion:</strong>
	<input type="file" name="bulk_icon_file" accept=".png,.svg,.gif,.jpg,.jpeg,.webp" style="margin-left:8px;" />
	<button type="submit" class="btn btn-primary btn-small" name="bulk_apply_icon" value="1" style="margin-left:8px;">Ein Icon auf Auswahl anwenden</button>
	<button type="submit" class="btn btn-warning btn-small" name="bulk_set_no_icon" value="1" style="margin-left:8px;">Für Auswahl: Kein Icon</button>
	<button type="submit" class="btn btn-danger btn-small" name="bulk_remove_icons" value="1" style="margin-left:8px;" onclick="return confirm('Ausgewählte Custom-Icons wirklich entfernen?');">Ausgewählte entfernen</button>
</form>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th style="width:44px;">Auswahl</th>
		<th>Aktionstyp</th>
		<th>Standard (Vorschau)</th>
		<th>Aktuelles Icon</th>
		<th>Neu hochladen / Entfernen</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($actionKeys as $key): ?>
		<?php
			$hasCustom = isset($overrides[$key]);
			if (($filterMode === 'custom' && !$hasCustom) || ($filterMode === 'default' && $hasCustom)) {
				continue;
			}
		?>
		<tr>
			<td style="text-align:center;">
				<input type="checkbox" class="js-action-select" value="<?php echo escapeOutput($key); ?>" />
			</td>
			<td><code><?php echo escapeOutput($key); ?></code></td>
			<td>
				<?php $defaultClass = MatchTickerViewHelper::getIconCssClass($key); ?>
				<?php if ($defaultClass !== ''): ?>
					<?php if (isset($defaultSpritePositions[$defaultClass])): ?>
						<span title="<?php echo escapeOutput($defaultClass); ?>" style="display:inline-block;width:34px;height:32px;background-image:url('<?php echo escapeOutput($spriteUrl); ?>');background-repeat:no-repeat;background-position:<?php echo escapeOutput($defaultSpritePositions[$defaultClass]); ?>;"></span>
					<?php else: ?>
						<i class="<?php echo escapeOutput($defaultClass); ?>" title="<?php echo escapeOutput($defaultClass); ?>"></i>
					<?php endif; ?>
				<?php else: ?>
					<span class="muted">Kein Standard-Icon</span>
				<?php endif; ?>
			</td>
			<td>
				<?php if (isset($overrides[$key])): ?>
					<?php if ((string) $overrides[$key] === '__none__'): ?>
						<span class="label label-warning">Kein Icon</span>
					<?php else: ?>
						<img src="<?php echo escapeOutput(MatchTickerIconService::getPublicIconUrl($overrides[$key])); ?>" alt="" style="width:20px;height:20px;object-fit:contain;" />
						<small><?php echo escapeOutput($overrides[$key]); ?></small>
					<?php endif; ?>
				<?php else: ?>
					<span class="muted">Standard-Icon</span>
				<?php endif; ?>
			</td>
			<td>
				<form method="post" enctype="multipart/form-data" class="form-inline" style="margin:0;">
					<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
					<input type="hidden" name="action_key" value="<?php echo escapeOutput($key); ?>" />
					<input type="file" name="icon_file" accept=".png,.svg,.gif,.jpg,.jpeg,.webp" />
					<button type="submit" class="btn btn-primary btn-small" name="save_icon" value="1">Speichern</button>
					<button type="submit" class="btn btn-warning btn-small" name="bulk_set_no_icon" value="1" style="margin-left:6px;" onclick="return matchticker_fillPayloadWithSelection(this.form, '<?php echo escapeOutput($key); ?>', 'action_keys_payload');">Kein Icon</button>
					<button type="submit" class="btn btn-danger btn-small" name="bulk_remove_icons" value="1" style="margin-left:6px;" onclick="return matchticker_fillPayloadWithSelection(this.form, '<?php echo escapeOutput($key); ?>', 'remove_keys_payload');">Entfernen</button>
					<input type="hidden" name="action_keys_payload" value="" />
					<input type="hidden" name="remove_keys_payload" value="" />
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<script>
(function() {
	function getSelectedActionKeys() {
		var c = document.querySelectorAll('.js-action-select:checked');
		var vals = [];
		for (var i = 0; i < c.length; i++) {
			if (c[i] && c[i].value) vals.push(c[i].value);
		}
		return vals;
	}
	window.matchticker_fillPayloadWithSelection = function(form, fallbackKey, fieldName) {
		if (!form) return true;
		var vals = getSelectedActionKeys();
		if (!vals.length && fallbackKey) {
			vals = [fallbackKey];
		}
		var field = form.querySelector('input[name="' + fieldName + '"]');
		if (!field) return true;
		field.value = vals.join('\n');
		return true;
	};
})();
</script>
<form method="post" class="form-inline" onsubmit="(function(f){var c=document.querySelectorAll('.js-action-select:checked');var vals=[];for(var i=0;i<c.length;i++){vals.push(c[i].value);}f.remove_keys_payload.value=vals.join('\n');})(this);return confirm('Ausgewählte Custom-Icons wirklich entfernen?');">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="filter_mode" value="<?php echo escapeOutput($filterMode); ?>" />
	<input type="hidden" name="remove_keys_payload" value="" />
	<button type="button" class="btn btn-small" onclick="(function(){var c=document.querySelectorAll('.js-action-select');for(var i=0;i<c.length;i++){c[i].checked=true;}})();">Alle markieren</button>
	<button type="button" class="btn btn-small" style="margin-left:6px;" onclick="(function(){var c=document.querySelectorAll('.js-action-select');for(var i=0;i<c.length;i++){c[i].checked=false;}})();">Alle abwählen</button>
	<button type="submit" class="btn btn-danger btn-small" style="margin-left:10px;" name="bulk_remove_icons" value="1">Ausgewählte entfernen</button>
</form>
