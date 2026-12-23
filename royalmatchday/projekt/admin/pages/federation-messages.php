<?php

if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
} else {
	$page = array('permissionrole' => 'r_admin');
}
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : 'r_admin';
if (!$admin['r_admin'] && !$admin['r_demo'] && (empty($admin[$permRole]))) {
	echo createErrorMessage(getMessage('alert_error_title'), getMessage('error_access_denied'), true);
	return;
}

FederationDataService::bootstrap($db);
$flash = '';

if (!empty($admin['r_demo']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$flash = '<p class="alert alert-danger">Im Demo-Modus sind keine Änderungen möglich.</p>';
}

if (!$flash && isset($_POST['save_template'])) {
	$data = array(
		'id' => (int) $_POST['template_id'],
		'template_key' => trim((string) $_POST['template_key']),
		'category' => trim((string) $_POST['category']),
		'locale' => trim((string) $_POST['locale']),
		'title' => trim((string) $_POST['title']),
		'body' => (string) $_POST['body']
	);
	if (!strlen($data['template_key']) || !strlen($data['body'])) {
		$flash = '<p class="alert alert-warning">Schlüssel und Text sind Pflichtfelder.</p>';
	} elseif (FederationDataService::saveMessageTemplate($db, $data)) {
		$flash = '<p class="alert alert-success">Vorlage gespeichert.</p>';
	} else {
		$flash = '<p class="alert alert-danger">Vorlage konnte nicht gespeichert werden.</p>';
	}
}

if (!$flash && isset($_POST['create_template'])) {
	$data = array(
		'id' => 0,
		'template_key' => trim((string) $_POST['new_template_key']),
		'category' => trim((string) $_POST['new_category']),
		'locale' => trim((string) $_POST['new_locale']),
		'title' => trim((string) $_POST['new_title']),
		'body' => (string) $_POST['new_body']
	);
	if (!strlen($data['template_key']) || !strlen($data['body'])) {
		$flash = '<p class="alert alert-warning">Schlüssel und Text sind Pflichtfelder.</p>';
	} elseif (FederationDataService::saveMessageTemplate($db, $data)) {
		$flash = '<p class="alert alert-success">Neue Vorlage angelegt.</p>';
	} else {
		$flash = '<p class="alert alert-danger">Vorlage konnte nicht angelegt werden (evtl. doppelter Schlüssel/Sprache).</p>';
	}
}

if (!$flash && isset($_POST['delete_template'])) {
	$id = (int) $_POST['delete_template_id'];
	if ($id > 0) {
		FederationDataService::deleteMessageTemplate($db, $id);
		$flash = '<p class="alert alert-success">Vorlage gelöscht.</p>';
	}
}

$localeFilter = isset($_GET['locale']) ? trim((string) $_GET['locale']) : '';
$templates = FederationDataService::getMessageTemplates($db, strlen($localeFilter) ? $localeFilter : null);

$logFilter = array();
if (!empty($_GET['log_country'])) {
	$logFilter['country_code'] = strtoupper(trim((string) $_GET['log_country']));
}
if (!empty($_GET['log_category'])) {
	$logFilter['category'] = trim((string) $_GET['log_category']);
}
$eventLog = FederationDataService::getFederationEventLog($db, $logFilter, 250, 0);

$categories = array('general', 'sportgericht', 'infrastructure', 'tax', 'insolvency', 'competition', 'social');
?>
<h1><?php echo escapeOutput(getMessage('federation_messages_admin_title')); ?></h1>
<p class="muted"><?php echo escapeOutput(getMessage('federation_messages_admin_intro')); ?></p>
<?php echo $flash; ?>

<h3>Vorlagen</h3>
<p>
	<a href="?site=<?php echo escapeOutput($site); ?>">Alle Sprachen</a>
	&middot; <a href="?site=<?php echo escapeOutput($site); ?>&amp;locale=de">nur DE</a>
	&middot; <a href="?site=<?php echo escapeOutput($site); ?>&amp;locale=en">nur EN</a>
</p>
<?php foreach ($templates as $tpl): ?>
<div class="card mb-3">
	<div class="card-body">
		<form method="post" class="row g-2 align-items-end">
			<input type="hidden" name="template_id" value="<?php echo (int) $tpl['id']; ?>">
			<div class="col-md-1"><label class="form-label">ID</label><div class="form-control-plaintext"><?php echo (int) $tpl['id']; ?></div></div>
			<div class="col-md-2"><label class="form-label">Schlüssel</label><input class="form-control form-control-sm" name="template_key" value="<?php echo escapeOutput($tpl['template_key']); ?>" required></div>
			<div class="col-md-2"><label class="form-label">Kategorie</label>
				<select class="form-select form-select-sm" name="category">
					<?php foreach ($categories as $c): ?>
					<option value="<?php echo escapeOutput($c); ?>"<?php echo ($tpl['category'] === $c) ? ' selected' : ''; ?>><?php echo escapeOutput($c); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="col-md-1"><label class="form-label">Sprache</label><input class="form-control form-control-sm" name="locale" value="<?php echo escapeOutput($tpl['locale']); ?>" maxlength="5"></div>
			<div class="col-md-2"><label class="form-label">Titel</label><input class="form-control form-control-sm" name="title" value="<?php echo escapeOutput((string) $tpl['title']); ?>"></div>
			<div class="col-md-3"><label class="form-label">Text</label><textarea class="form-control form-control-sm" name="body" rows="3" required><?php echo escapeOutput((string) $tpl['body']); ?></textarea></div>
			<div class="col-md-1"><button class="btn btn-primary btn-sm" type="submit" name="save_template" value="1">Speichern</button></div>
		</form>
		<form method="post" class="mt-2" onsubmit="return confirm('Vorlage wirklich löschen?');">
			<input type="hidden" name="delete_template_id" value="<?php echo (int) $tpl['id']; ?>">
			<button class="btn btn-outline-danger btn-sm" type="submit" name="delete_template" value="1">Diese Vorlage löschen</button>
		</form>
	</div>
</div>
<?php endforeach; ?>

<h4>Neue Vorlage</h4>
<form method="post" class="row g-2 mb-4">
	<div class="col-md-2"><input class="form-control" name="new_template_key" placeholder="template_key" required></div>
	<div class="col-md-2"><select class="form-select" name="new_category"><?php foreach ($categories as $c): ?><option value="<?php echo escapeOutput($c); ?>"><?php echo escapeOutput($c); ?></option><?php endforeach; ?></select></div>
	<div class="col-md-1"><input class="form-control" name="new_locale" value="de" maxlength="5"></div>
	<div class="col-md-2"><input class="form-control" name="new_title" placeholder="Titel"></div>
	<div class="col-md-5"><textarea class="form-control" name="new_body" rows="2" placeholder="Text mit Platzhaltern" required></textarea></div>
	<div class="col-12"><button class="btn btn-success" type="submit" name="create_template" value="1">Anlegen</button></div>
</form>

<h3>Protokoll (ausgespielte Meldungen)</h3>
<form method="get" class="row g-2 mb-3">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>">
	<?php if (strlen($localeFilter)) { ?><input type="hidden" name="locale" value="<?php echo escapeOutput($localeFilter); ?>"><?php } ?>
	<div class="col-md-3">
		<label class="form-label">Land (Code)</label>
		<input class="form-control" name="log_country" value="<?php echo isset($_GET['log_country']) ? escapeOutput((string) $_GET['log_country']) : ''; ?>" placeholder="z.B. DE">
	</div>
	<div class="col-md-3">
		<label class="form-label">Kategorie</label>
		<select class="form-select" name="log_category">
			<option value="">alle</option>
			<?php foreach ($categories as $c): ?>
			<option value="<?php echo escapeOutput($c); ?>"<?php echo (isset($_GET['log_category']) && $_GET['log_category'] === $c) ? ' selected' : ''; ?>><?php echo escapeOutput($c); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="col-md-2 align-self-end"><button class="btn btn-secondary" type="submit">Filtern</button></div>
</form>
<div class="table-responsive">
<table class="table table-sm table-striped">
	<thead>
		<tr>
			<th>Zeit</th><th>Verband</th><th>Kategorie</th><th>Land</th><th>Text</th><th>Template</th>
		</tr>
	</thead>
	<tbody>
	<?php foreach ($eventLog as $ev): ?>
	<tr>
		<td><?php echo escapeOutput(date('d.m.Y H:i', (int) $ev['created_at'])); ?></td>
		<td><?php echo escapeOutput((string) $ev['federation_name']); ?></td>
		<td><?php echo escapeOutput((string) $ev['category']); ?></td>
		<td><?php echo escapeOutput((string) $ev['country_code']); ?></td>
		<td><?php echo nl2br(escapeOutput((string) $ev['message_text'])); ?></td>
		<td><small><?php echo escapeOutput((string) $ev['template_key']); ?></small></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
