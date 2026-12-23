<?php
/******************************************************
  KI Support Bot – Admin-Verwaltung
  Themen, Keywords, Antworten, Begrüßung, Fallback
******************************************************/

$mainTitle = 'KI Support Bot';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
$topicId = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;

// Speichern: Thema
if ($action === 'save_topic' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($admin['r_demo']) {
		echo createErrorMessage('Fehler', getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$title = isset($_POST['title']) ? trim($_POST['title']) : '';
		$keywords = isset($_POST['keywords']) ? trim($_POST['keywords']) : '';
		$content = isset($_POST['content']) ? $_POST['content'] : '';
		$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
		$sortOrder = isset($_POST['sort_order']) ? (int) $_POST['sort_order'] : 0;
		$linkUrl = isset($_POST['link_url']) ? trim($_POST['link_url']) : '';
		$linkLabel = isset($_POST['link_label']) ? trim($_POST['link_label']) : '';

		if (!strlen($title) || !strlen($keywords) || !strlen($content)) {
			echo createErrorMessage('Fehler', 'Titel, Keywords und Inhalt sind erforderlich.', true);
		} else {
			SupportBotDataService::saveTopic($db, $id, $title, $keywords, $content, $sortOrder, $linkUrl, $linkLabel);
			echo createSuccessMessage('Gespeichert', 'Das Thema wurde erfolgreich gespeichert.', true);
		}
	}
}

// Speichern: Konfiguration (Begrüßung, Fallback)
if ($action === 'save_config' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if ($admin['r_demo']) {
		echo createErrorMessage('Fehler', getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$greeting = isset($_POST['greeting']) ? trim($_POST['greeting']) : '';
		$fallback = isset($_POST['fallback']) ? trim($_POST['fallback']) : '';
		SupportBotDataService::setConfig($db, 'greeting', $greeting);
		SupportBotDataService::setConfig($db, 'fallback', $fallback);
		echo createSuccessMessage('Gespeichert', 'Die Konfiguration wurde aktualisiert.', true);
	}
}

// Löschen: Thema
if ($action === 'delete_topic' && $topicId > 0) {
	if ($admin['r_demo']) {
		echo createErrorMessage('Fehler', getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		SupportBotDataService::deleteTopic($db, $topicId);
		echo createSuccessMessage('Gelöscht', 'Das Thema wurde entfernt.', true);
	}
}

$topics = SupportBotDataService::getAllTopics($db);
$greeting = SupportBotDataService::getGreeting($db);
$fallback = SupportBotDataService::getFallback($db);

$editTopic = null;
if ($topicId && $action === 'edit') {
	$editTopic = SupportBotDataService::getTopicById($db, $topicId);
}
?>
<h1><?= htmlspecialchars($mainTitle) ?></h1>

<div class="card mt-3">
	<div class="card-header">Konfiguration</div>
	<div class="card-body">
		<form method="post" class="mb-4">
			<input type="hidden" name="site" value="supportbot">
			<input type="hidden" name="action" value="save_config">
			<div class="mb-3">
				<label class="form-label" for="greeting">Begrüßungstext (wird angezeigt, wenn der Chat geöffnet wird)</label>
				<textarea class="form-control" id="greeting" name="greeting" rows="3"><?= htmlspecialchars($greeting) ?></textarea>
			</div>
			<div class="mb-3">
				<label class="form-label" for="fallback">Fallback-Text (wenn keine passende Antwort gefunden wird)</label>
				<textarea class="form-control" id="fallback" name="fallback" rows="2"><?= htmlspecialchars($fallback) ?></textarea>
			</div>
			<button type="submit" class="btn btn-primary">Speichern</button>
		</form>
	</div>
</div>

<div class="card mt-3">
	<div class="card-header d-flex justify-content-between align-items-center">
		<span>Themen (Keywords &amp; Antworten)</span>
		<?php if (!$editTopic): ?>
		<button type="button" class="btn btn-sm btn-success" data-bs-toggle="collapse" data-bs-target="#topicForm">+ Neues Thema</button>
		<?php endif; ?>
	</div>
	<div class="card-body">
		<?php if ($editTopic): ?>
		<div id="topicForm" class="collapse show">
			<form method="post" class="mb-4 p-3 bg-light rounded">
				<input type="hidden" name="site" value="supportbot">
				<input type="hidden" name="action" value="save_topic">
				<input type="hidden" name="id" value="<?= (int) $editTopic['id'] ?>">
				<div class="mb-2">
					<label class="form-label">Titel</label>
					<input type="text" class="form-control" name="title" value="<?= htmlspecialchars($editTopic['title']) ?>" required>
				</div>
				<div class="mb-2">
					<label class="form-label">Keywords (kommagetrennt)</label>
					<input type="text" class="form-control" name="keywords" value="<?= htmlspecialchars($editTopic['keywords']) ?>" placeholder="z.B. transfer, wechsel, spieler kaufen" required>
				</div>
				<div class="mb-2">
					<label class="form-label">Antworttext (HTML erlaubt)</label>
					<textarea class="form-control" name="content" rows="8" required><?= htmlspecialchars($editTopic['content']) ?></textarea>
				</div>
				<div class="mb-2">
					<label class="form-label">Direktlink (interne Seite, z. B. ?page=training)</label>
					<input type="text" class="form-control" name="link_url" value="<?= htmlspecialchars(isset($editTopic['link_url']) ? $editTopic['link_url'] : '') ?>" placeholder="?page=...">
				</div>
				<div class="mb-2">
					<label class="form-label">Link-Beschriftung</label>
					<input type="text" class="form-control" name="link_label" value="<?= htmlspecialchars(isset($editTopic['link_label']) ? $editTopic['link_label'] : '') ?>" placeholder="Passenden Bereich öffnen">
				</div>
				<div class="mb-2">
					<label class="form-label">Sortierung (niedriger = höher priorisiert)</label>
					<input type="number" class="form-control form-control-sm" name="sort_order" value="<?= (int) $editTopic['sort_order'] ?>" style="max-width:120px">
				</div>
				<button type="submit" class="btn btn-primary">Speichern</button>
				<a href="?site=supportbot" class="btn btn-secondary">Abbrechen</a>
			</form>
		</div>
		<?php else: ?>
		<div id="topicForm" class="collapse">
			<form method="post" class="mb-4 p-3 bg-light rounded">
				<input type="hidden" name="site" value="supportbot">
				<input type="hidden" name="action" value="save_topic">
				<div class="mb-2">
					<label class="form-label">Titel</label>
					<input type="text" class="form-control" name="title" required>
				</div>
				<div class="mb-2">
					<label class="form-label">Keywords (kommagetrennt)</label>
					<input type="text" class="form-control" name="keywords" placeholder="z.B. transfer, wechsel, spieler kaufen" required>
				</div>
				<div class="mb-2">
					<label class="form-label">Antworttext (HTML erlaubt)</label>
					<textarea class="form-control" name="content" rows="8" required></textarea>
				</div>
				<div class="mb-2">
					<label class="form-label">Direktlink (interne Seite, z. B. ?page=training)</label>
					<input type="text" class="form-control" name="link_url" placeholder="?page=...">
				</div>
				<div class="mb-2">
					<label class="form-label">Link-Beschriftung</label>
					<input type="text" class="form-control" name="link_label" placeholder="Passenden Bereich öffnen">
				</div>
				<div class="mb-2">
					<label class="form-label">Sortierung</label>
					<input type="number" class="form-control form-control-sm" name="sort_order" value="0" style="max-width:120px">
				</div>
				<button type="submit" class="btn btn-primary">Speichern</button>
			</form>
		</div>
		<?php endif; ?>

		<table class="table table-striped table-sm">
			<thead>
				<tr>
					<th>Titel</th>
					<th>Keywords</th>
					<th>Sort.</th>
					<th width="120">Aktionen</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($topics as $t): ?>
				<tr>
					<td><?= htmlspecialchars($t['title']) ?></td>
					<td><small class="text-muted"><?= htmlspecialchars(mb_substr($t['keywords'], 0, 60)) ?><?= mb_strlen($t['keywords']) > 60 ? '…' : '' ?></small></td>
					<td><?= (int) $t['sort_order'] ?></td>
					<td>
						<a href="?site=supportbot&amp;action=edit&amp;id=<?= (int) $t['id'] ?>" class="btn btn-sm btn-outline-primary">Bearbeiten</a>
						<a href="?site=supportbot&amp;action=delete_topic&amp;id=<?= (int) $t['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Thema wirklich löschen?');">Löschen</a>
					</td>
				</tr>
				<?php endforeach; ?>
				<?php if (!count($topics)): ?>
				<tr><td colspan="4" class="text-muted">Noch keine Themen angelegt. Erstelle ein neues Thema mit Keywords und Antworttext.</td></tr>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>

<p class="text-muted mt-3 small">Die DB-Tabellen <code>supportbot_topic</code> und <code>supportbot_config</code> müssen existieren. Führe ggf. <code>install/updates/supportbot.sql</code> aus.</p>
