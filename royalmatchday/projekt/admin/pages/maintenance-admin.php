<?php
$mainTitle = 'Wartung & Offline-Modus';

function maintenanceAdminEsc($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function maintenanceAdminSaveConfig(array $overrides) {
	global $conf, $setting;
	$newSettings = array();
	foreach ($setting as $settingId => $settingData) {
		$newSettings[$settingId] = array_key_exists($settingId, $overrides)
			? (string) $overrides[$settingId]
			: (string) getConfig($settingId);
	}
	foreach ($overrides as $settingId => $value) {
		if (!array_key_exists($settingId, $newSettings)) {
			$newSettings[$settingId] = (string) $value;
		}
	}
	$writer = ConfigFileWriter::getInstance($conf);
	$writer->saveSettings($newSettings);
	foreach ($overrides as $key => $value) {
		$conf[$key] = (string) $value;
	}
	if (function_exists('opcache_invalidate')) {
		@opcache_invalidate(GLOBAL_CONFIG_FILE, true);
	}
}

$scheduledMaintenance=SeasonMaintenanceService::active($db);
if ($scheduledMaintenance) {
    $cycle=(int)$scheduledMaintenance['cycle_id'];
    echo '<p class="alert alert-info">PlayerEvolution hält die Spielwelt im Wartungsmodus. <a href="?site=rmd-season-execution&amp;cycle='.$cycle.'#entwicklungsupdates">Fortschritt und Wiederherstellung öffnen</a></p>';
}

$notice = '';
$noticeType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	try {
		if (!empty($admin['r_demo'])) {
			throw new Exception('Demo-Admins dürfen den Wartungsmodus nicht ändern.');
		}

		$offline = ((string) ($_POST['offline'] ?? 'online') === 'offline') ? 'offline' : 'online';
		$text = trim((string) ($_POST['offline_text'] ?? ''));
		$image = (string) getConfig('offline_image', '');

		if (isset($_POST['remove_image'])) {
			$image = '';
		} elseif (isset($_FILES['offline_image_upload']) && is_array($_FILES['offline_image_upload'])
				&& (int) ($_FILES['offline_image_upload']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
			if ((int) $_FILES['offline_image_upload']['error'] !== UPLOAD_ERR_OK) {
				throw new Exception('Das Wartungsbild konnte nicht hochgeladen werden.');
			}
			$ext = strtolower(pathinfo((string) $_FILES['offline_image_upload']['name'], PATHINFO_EXTENSION));
			if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif'), true)) {
				throw new Exception('Bitte nur JPG, PNG, WebP oder GIF hochladen.');
			}
			if ((int) $_FILES['offline_image_upload']['size'] > 4 * 1024 * 1024) {
				throw new Exception('Das Wartungsbild darf maximal 4 MB groß sein.');
			}
			$dir = BASE_FOLDER . '/uploads/maintenance';
			if (!is_dir($dir)) {
				@mkdir($dir, 0775, true);
			}
			$file = 'maintenance-' . date('Ymd-His') . '-' . substr(sha1((string) mt_rand()), 0, 8) . '.' . $ext;
			if (!@move_uploaded_file($_FILES['offline_image_upload']['tmp_name'], $dir . '/' . $file)) {
				throw new Exception('Das Wartungsbild konnte nicht gespeichert werden.');
			}
			$image = 'uploads/maintenance/' . $file;
		}

		maintenanceAdminSaveConfig(array(
			'offline' => $offline,
			'offline_text' => $text,
			'offline_image' => $image,
		));
		$notice = 'Wartungseinstellungen wurden gespeichert.';
	} catch (Throwable $e) {
		$notice = $e->getMessage();
		$noticeType = 'danger';
	}
}

$currentImage = (string) getConfig('offline_image', '');
$previewUrl = (strlen($currentImage) && preg_match('#^uploads/#', $currentImage))
	? rtrim((string) getConfig('context_root'), '/') . '/' . $currentImage
	: $currentImage;
?>
<h1>Wartung & Offline-Modus</h1>
<p class="text-muted">Hier steuerst du den Offline-Modus, den sichtbaren Wartungstext und ein optionales Wartungsbild.</p>

<?php if (strlen($notice)): ?>
	<div class="alert alert-<?= maintenanceAdminEsc($noticeType) ?>"><?= maintenanceAdminEsc($notice) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="maintenance-admin-form">
	<div class="row">
		<div class="col-md-7">
			<div class="card mb-3">
				<div class="card-header">Website-Modus</div>
				<div class="card-body">
					<label class="form-label">Modus</label>
					<select name="offline" class="form-control">
						<option value="online" <?= getConfig('offline') === 'offline' ? '' : 'selected' ?>>Online</option>
						<option value="offline" <?= getConfig('offline') === 'offline' ? 'selected' : '' ?>>Offline / Wartung</option>
					</select>
					<p class="form-text">Admins können über den oberen AdminCenter-Link „Website“ trotzdem eine 15-Minuten-Vorschau öffnen.</p>
				</div>
			</div>
			<div class="card mb-3">
				<div class="card-header">Infotext für Besucher</div>
				<div class="card-body">
					<textarea name="offline_text" rows="8" class="form-control"><?= maintenanceAdminEsc(getConfig('offline_text')) ?></textarea>
				</div>
			</div>
		</div>
		<div class="col-md-5">
			<div class="card mb-3">
				<div class="card-header">Wartungsbild</div>
				<div class="card-body">
					<?php if (strlen($previewUrl)): ?>
						<img src="<?= maintenanceAdminEsc($previewUrl) ?>" alt="Wartungsbild" style="max-width:100%;border-radius:8px;margin-bottom:12px;border:1px solid #21477e">
						<label><input type="checkbox" name="remove_image" value="1"> Bild entfernen</label>
					<?php else: ?>
						<p class="text-muted">Noch kein Wartungsbild hinterlegt.</p>
					<?php endif; ?>
					<input type="file" name="offline_image_upload" class="form-control mt-2" accept="image/png,image/jpeg,image/webp,image/gif">
					<p class="form-text">JPG, PNG, WebP oder GIF bis 4 MB.</p>
				</div>
			</div>
			<button class="btn btn-primary btn-lg" type="submit">Wartung speichern</button>
			<a class="btn btn-secondary btn-lg" href="index.php?site=home">Abbrechen</a>
		</div>
	</div>
</form>
