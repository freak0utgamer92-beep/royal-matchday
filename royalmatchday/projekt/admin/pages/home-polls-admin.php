<?php
echo '<h1>' . escapeOutput(getMessage('home-polls-admin_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

HomePollService::ensureSchema($db);

$editId = isset($_POST['edit_id']) ? (int) $_POST['edit_id'] : (isset($_GET['edit']) ? (int) $_GET['edit'] : 0);
$question = isset($_POST['question']) ? trim((string) $_POST['question']) : '';
$description = isset($_POST['description']) ? trim((string) $_POST['description']) : '';
$optionsText = isset($_POST['options_text']) ? (string) $_POST['options_text'] : '';
$isActive = isset($_POST['is_active']) ? 1 : 0;
$startAt = isset($_POST['start_at']) ? trim((string) $_POST['start_at']) : '';
$endAt = isset($_POST['end_at']) ? trim((string) $_POST['end_at']) : '';
$flash = '';

if ($editId > 0 && $question === '' && $optionsText === '') {
	$poll = HomePollService::getPollById($db, $editId, 0);
	if ($poll) {
		$question = (string) ($poll['question'] ?? '');
		$description = (string) ($poll['description'] ?? '');
		$isActive = ((int) ($poll['is_active'] ?? 0) === 1) ? 1 : 0;
		$startAt = ((int) ($poll['start_at'] ?? 0) > 0) ? date('Y-m-d\TH:i', (int) $poll['start_at']) : '';
		$endAt = ((int) ($poll['end_at'] ?? 0) > 0) ? date('Y-m-d\TH:i', (int) $poll['end_at']) : '';
		$optLines = array();
		foreach ((array) ($poll['options'] ?? array()) as $opt) {
			$optLines[] = (string) ($opt['text'] ?? '');
		}
		$optionsText = implode("\n", $optLines);
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'save_poll') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$options = preg_split('/\r\n|\r|\n/', $optionsText);
			$startTs = strlen($startAt) ? (int) strtotime($startAt) : 0;
			$endTs = strlen($endAt) ? (int) strtotime($endAt) : 0;
			if ($startTs > 0 && $endTs > 0 && $endTs < $startTs) {
				throw new Exception('Ende darf nicht vor Start liegen.');
			}
			if ($editId > 0) {
				HomePollService::updatePoll($db, $editId, $question, $description, $options, $isActive, $startTs, $endTs);
				$flash = createSuccessMessage(getMessage('alert_save_success'), 'Umfrage aktualisiert.', true);
			} else {
				HomePollService::createPoll($db, $question, $description, $options, $isActive, $startTs, $endTs);
				$flash = createSuccessMessage(getMessage('alert_save_success'), 'Umfrage erstellt.', true);
				$question = '';
				$description = '';
				$optionsText = '';
				$isActive = 0;
				$startAt = '';
				$endAt = '';
			}
		} catch (Exception $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'delete_poll') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$deleteId = (int) ($_POST['poll_id'] ?? 0);
		if ($deleteId > 0) {
			HomePollService::deletePoll($db, $deleteId);
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Umfrage gelöscht.', true);
			if ($editId === $deleteId) {
				$editId = 0;
				$question = '';
				$description = '';
				$optionsText = '';
				$isActive = 0;
			}
		}
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'delete_poll_comment') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$cid = (int) ($_POST['comment_id'] ?? 0);
		if ($cid > 0) {
			HomePollService::deleteComment($db, $cid);
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Kommentar gelöscht.', true);
		}
	}
}

echo $flash;
?>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_poll" />
	<input type="hidden" name="edit_id" value="<?php echo (int) $editId; ?>" />

	<div class="control-group">
		<label class="control-label" for="question"><strong>Frage</strong></label>
		<div class="controls">
			<input type="text" id="question" name="question" class="input-xxlarge" maxlength="255" required value="<?php echo escapeOutput($question); ?>" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="description"><strong>Beschreibung</strong></label>
		<div class="controls">
			<textarea id="description" name="description" rows="3" class="input-xxlarge"><?php echo escapeOutput($description); ?></textarea>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="options_text"><strong>Antwortoptionen</strong></label>
		<div class="controls">
			<textarea id="options_text" name="options_text" rows="6" class="input-xxlarge" required><?php echo escapeOutput($optionsText); ?></textarea>
			<p class="help-block">Eine Antwort pro Zeile.</p>
		</div>
	</div>

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="is_active" value="1"<?php echo $isActive ? ' checked' : ''; ?> />
				Aktiv (wird auf der Startseite angezeigt)
			</label>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="start_at"><strong>Start</strong></label>
		<div class="controls">
			<input type="datetime-local" id="start_at" name="start_at" value="<?php echo escapeOutput($startAt); ?>" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="end_at"><strong>Ende</strong></label>
		<div class="controls">
			<input type="datetime-local" id="end_at" name="end_at" value="<?php echo escapeOutput($endAt); ?>" />
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary"><?php echo $editId > 0 ? 'Speichern' : 'Erstellen'; ?></button>
		<?php if ($editId > 0): ?>
			<a href="index.php?site=<?php echo escapeOutput($site); ?>" class="btn">Neu</a>
		<?php endif; ?>
	</div>
</form>

<?php
$rows = HomePollService::getPollsForAdmin($db);
?>
<h3>Vorhandene Umfragen</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>ID</th>
		<th>Frage</th>
		<th>Status</th>
		<th>Zeitraum</th>
		<th>Votes</th>
		<th>Kommentare</th>
		<th>Aktionen</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($rows as $r): ?>
		<tr>
			<td><?php echo (int) ($r['id'] ?? 0); ?></td>
			<td><?php echo escapeOutput((string) ($r['question'] ?? '')); ?></td>
			<td><?php echo ((int) ($r['is_active'] ?? 0) === 1) ? '<span class="label label-success">Aktiv</span>' : '<span class="label">Inaktiv</span>'; ?></td>
			<td>
				<?php
				$sa = (int) ($r['start_at'] ?? 0);
				$ea = (int) ($r['end_at'] ?? 0);
				echo escapeOutput(($sa > 0 ? date('d.m.Y H:i', $sa) : '—') . ' bis ' . ($ea > 0 ? date('d.m.Y H:i', $ea) : '—'));
				?>
			</td>
			<td><?php echo (int) ($r['vote_count'] ?? 0); ?></td>
			<td><?php echo (int) ($r['comment_count'] ?? 0); ?></td>
			<td>
				<a class="btn btn-mini" href="index.php?site=<?php echo escapeOutput($site); ?>&edit=<?php echo (int) ($r['id'] ?? 0); ?>">Bearbeiten</a>
				<form method="post" style="display:inline;" onsubmit="return confirm('Umfrage wirklich löschen?');">
					<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
					<input type="hidden" name="action" value="delete_poll" />
					<input type="hidden" name="poll_id" value="<?php echo (int) ($r['id'] ?? 0); ?>" />
					<button type="submit" class="btn btn-mini btn-danger">Löschen</button>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<?php if ($editId > 0): ?>
<?php $comments = HomePollService::getPollComments($db, $editId, 1000, 0); ?>
<h3>Kommentare zu dieser Umfrage</h3>
<table class="table table-striped table-bordered">
	<thead><tr><th>ID</th><th>User</th><th>Kommentar</th><th>Erstellt</th><th>Bearbeitet</th><th>Aktion</th></tr></thead>
	<tbody>
	<?php foreach ($comments as $c): ?>
		<tr>
			<td><?php echo (int) ($c['id'] ?? 0); ?></td>
			<td><?php echo escapeOutput((string) ($c['user_name'] ?? 'User')); ?></td>
			<td><?php echo nl2br(escapeOutput((string) ($c['comment'] ?? ''))); ?></td>
			<td><?php echo escapeOutput(date('d.m.Y H:i', (int) ($c['created_at'] ?? 0))); ?></td>
			<td><?php echo ((int) ($c['edited_flag'] ?? 0) === 1) ? escapeOutput(date('d.m.Y H:i', (int) ($c['updated_at'] ?? 0))) : '—'; ?></td>
			<td>
				<form method="post" onsubmit="return confirm('Kommentar löschen?');" style="margin:0;">
					<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
					<input type="hidden" name="edit" value="<?php echo (int) $editId; ?>" />
					<input type="hidden" name="edit_id" value="<?php echo (int) $editId; ?>" />
					<input type="hidden" name="action" value="delete_poll_comment" />
					<input type="hidden" name="comment_id" value="<?php echo (int) ($c['id'] ?? 0); ?>" />
					<button type="submit" class="btn btn-mini btn-danger">Löschen</button>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php endif; ?>
