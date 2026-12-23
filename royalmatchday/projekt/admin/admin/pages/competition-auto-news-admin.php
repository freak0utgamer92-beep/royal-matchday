<?php
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('CompetitionAutoNewsService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'CompetitionAutoNewsService nicht gefunden.', true);
	return;
}

CompetitionAutoNewsService::ensureSchema($db);

// Admin bootstrap exposes the runtime as $website. Keep one validated instance
// for both the manual run and the overview so this page also works in isolation.
$autoNewsWebSoccer = (isset($website) && $website instanceof WebSoccer)
	? $website
	: WebSoccer::getInstance();

$flash = '';
if (isset($_POST['action']) && (string) $_POST['action'] === 'run_comp_auto_news_now') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			CompetitionAutoNewsService::processAutoGeneration($autoNewsWebSoccer, $db);
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Fällige Vor- und Nachberichte wurden jetzt geprüft und nachgeholt.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['action']) && (string) $_POST['action'] === 'save_comp_auto_news_cfg') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$scope = isset($_POST['scope']) ? (string) $_POST['scope'] : '';
			$scopeId = isset($_POST['scope_id']) ? (int) $_POST['scope_id'] : 0;
			$scopeKey = isset($_POST['scope_key']) ? (string) $_POST['scope_key'] : '';
			$payload = array(
				'enabled' => isset($_POST['enabled']) ? 1 : 0,
				'preview_hours_before' => isset($_POST['preview_hours_before']) ? (int) $_POST['preview_hours_before'] : 24,
				'review_delay_minutes' => isset($_POST['review_delay_minutes']) ? (int) $_POST['review_delay_minutes'] : 10,
				'forum_enabled' => isset($_POST['forum_enabled']) ? 1 : 0,
				'forum_board_preview_id' => isset($_POST['forum_board_preview_id']) ? (int) $_POST['forum_board_preview_id'] : 0,
				'forum_board_review_id' => isset($_POST['forum_board_review_id']) ? (int) $_POST['forum_board_review_id'] : 0,
				'forum_thread_mode' => isset($_POST['forum_thread_mode']) ? (string) $_POST['forum_thread_mode'] : CompetitionAutoNewsService::FORUM_THREAD_MODE_COMBINED,
			);
			CompetitionAutoNewsService::saveConfigForScope($db, $scope, $scopeId, $scopeKey, $payload);
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Einstellungen gespeichert.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['action']) && (string) $_POST['action'] === 'save_comp_auto_news_cfg_all') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$cfgRows = isset($_POST['cfg']) && is_array($_POST['cfg']) ? $_POST['cfg'] : array();
			$saved = 0;
			foreach ($cfgRows as $cfgId => $row) {
				if (!is_array($row)) {
					continue;
				}
				$scope = isset($row['scope']) ? (string) $row['scope'] : '';
				$scopeId = isset($row['scope_id']) ? (int) $row['scope_id'] : 0;
				$scopeKey = isset($row['scope_key']) ? (string) $row['scope_key'] : '';
				if ($scope === '') {
					continue;
				}
				$payload = array(
					'enabled' => isset($row['enabled']) ? 1 : 0,
					'preview_hours_before' => isset($row['preview_hours_before']) ? (int) $row['preview_hours_before'] : 24,
					'review_delay_minutes' => isset($row['review_delay_minutes']) ? (int) $row['review_delay_minutes'] : 10,
					'forum_enabled' => isset($row['forum_enabled']) ? 1 : 0,
					'forum_board_preview_id' => isset($row['forum_board_preview_id']) ? (int) $row['forum_board_preview_id'] : 0,
					'forum_board_review_id' => isset($row['forum_board_review_id']) ? (int) $row['forum_board_review_id'] : 0,
					'forum_thread_mode' => isset($row['forum_thread_mode']) ? (string) $row['forum_thread_mode'] : CompetitionAutoNewsService::FORUM_THREAD_MODE_COMBINED,
				);
				CompetitionAutoNewsService::saveConfigForScope($db, $scope, $scopeId, $scopeKey, $payload);
				$saved++;
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Alle Einstellungen gespeichert (' . (int) $saved . ' Eintraege).', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

if (isset($_POST['action']) && (string) $_POST['action'] === 'apply_comp_auto_news_forum_defaults') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$overview = CompetitionAutoNewsService::getAdminOverview($autoNewsWebSoccer, $db);
			$updated = 0;
			foreach (array('leagues' => 'league', 'cups' => 'cup') as $listKey => $scope) {
				foreach ((array) ($overview[$listKey] ?? array()) as $row) {
					$name = ($scope === 'league') ? (string) ($row['name'] ?? '') : (string) ($row['pokalname'] ?? '');
					$boardId = CompetitionAutoNewsService::suggestedForumBoardId($scope, $name);
					if ($boardId < 1) continue;
					$cfg = (array) ($row['cfg'] ?? array());
					CompetitionAutoNewsService::saveConfigForScope($db, $scope, (int) ($scope === 'league' ? ($row['id'] ?? 0) : 0), $scope === 'cup' ? $name : '', array(
						'enabled' => (int) ($cfg['enabled'] ?? 1),
						'preview_hours_before' => (int) ($cfg['preview_hours_before'] ?? 24),
						'review_delay_minutes' => (int) ($cfg['review_delay_minutes'] ?? 10),
						'forum_enabled' => 1,
						'forum_board_preview_id' => $boardId,
						'forum_board_review_id' => $boardId,
						'forum_thread_mode' => CompetitionAutoNewsService::FORUM_THREAD_MODE_COMBINED,
					));
					$updated++;
				}
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), $updated . ' Wettbewerbe wurden den FTG-Forenboards zugeordnet.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

if (isset($_POST['action']) && (string) $_POST['action'] === 'test_comp_auto_news_forum') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$boardId = (int) ($_POST['test_board_id'] ?? 0);
			$name = trim((string) ($_POST['test_competition_name'] ?? 'Wettbewerb'));
			if ($boardId < 1) throw new Exception('Für diesen Wettbewerb ist kein Forum-Board hinterlegt.');
			if (!class_exists('WoltLabForumBridgeService')) require_once BASE_FOLDER . '/classes/services/WoltLabForumBridgeService.class.php';
			$preview = '<strong>TEST — Vorbericht</strong><br><br>Dies ist ein Testbeitrag für <strong>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</strong>.<br>Der folgende Nachbericht muss als Antwort in genau diesem Thread erscheinen.';
			$result = WoltLabForumBridgeService::publishSquadThread(array('boardId' => $boardId, 'title' => '[TEST] Vorbericht | ' . $name, 'message' => $preview));
			$threadId = (int) ($result['threadId'] ?? 0);
			if (empty($result['ok']) || $threadId < 1) throw new Exception((string) ($result['error'] ?? 'Testthread konnte nicht erstellt werden.'));
			$review = '<strong>TEST — Nachbericht</strong><br><br>Dieser Beitrag wurde als Antwort auf den Test-Vorbericht veröffentlicht. Damit ist der gemeinsame Thread-Modus geprüft.';
			$reply = WoltLabForumBridgeService::replyToThread($threadId, $review);
			if (empty($reply['ok'])) throw new Exception((string) ($reply['error'] ?? 'Vorbericht wurde erstellt, aber der Nachbericht konnte nicht als Antwort gesendet werden.'));
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Test erfolgreich: Vor- und Nachbericht wurden gemeinsam im Thread ' . $threadId . ' veröffentlicht.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

$data = CompetitionAutoNewsService::getAdminOverview($autoNewsWebSoccer, $db);
$leagues = isset($data['leagues']) && is_array($data['leagues']) ? $data['leagues'] : array();
$cups = isset($data['cups']) && is_array($data['cups']) ? $data['cups'] : array();

echo '<h1>' . escapeOutput(getMessage('competition_auto_news_admin_navlabel')) . '</h1>';
echo '<p class="text-muted">Automatische Vor-/Nachberichte ohne Ligaleiter. Standard: Vorbericht 24h vorher, Nachbericht 10 Minuten nach kompletter Rundenberechnung. <strong>Liga:</strong> offizielle Liga-News. <strong>Pokal:</strong> dieselben Liga-News-Artikel (Layout wie Liga) in der Startseiten-Spalte &bdquo;Liga- und Pokalnews&ldquo; &mdash; nicht mehr unter allgemeinen Neuigkeiten (<code>news</code>).</p>';
echo '<p class="text-muted"><strong>Forum-Standard:</strong> Der Nachbericht wird als neuer Beitrag im zugehörigen Vorbericht-Thread veröffentlicht. Falls kein Vorbericht-Thread vorhanden ist, legt das System ersatzweise einen eigenen Nachbericht-Thread an.</p>';
echo $flash;
?>

<form method="post" style="margin-bottom:16px;display:inline-block;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="run_comp_auto_news_now" />
	<button type="submit" class="btn btn-info">Fällige Berichte jetzt nachholen</button>
	<span class="text-muted">Prüft auch bereits beendete Pokalfinals sofort.</span>
</form>

<form method="post" style="margin:0 0 16px 8px;display:inline-block;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="apply_comp_auto_news_forum_defaults" />
	<button type="submit" class="btn btn-warning">FTG-Board-Zuordnung übernehmen</button>
	<span class="text-muted">Setzt die bekannten Liga-, Pokal- und internationalen Boards und aktiviert den gemeinsamen Thread-Modus.</span>
</form>

<form method="post">
<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
<input type="hidden" name="action" value="save_comp_auto_news_cfg_all" />
<input type="hidden" name="test_board_id" id="autoNewsTestBoard" value="0" />
<input type="hidden" name="test_competition_name" id="autoNewsTestCompetition" value="" />
<p><button type="submit" class="btn btn-success">Alle speichern</button></p>

<h3>Ligen</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>Liga</th>
		<th>Ligaleiter</th>
		<th>Aktiv</th>
		<th>Vorbericht (h vorher)</th>
		<th>Nachbericht Delay (min)</th>
		<th>Forum aktiv</th>
		<th>Board Vorbericht</th>
		<th>Board Nachbericht</th>
		<th>Thread-Modus</th>
		<th>Aktion</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($leagues as $row): ?>
		<?php
		$cfg = isset($row['cfg']) && is_array($row['cfg']) ? $row['cfg'] : array();
		$cfgId = (int) ($cfg['id'] ?? 0);
		$isLeader = (int) ($row['has_league_leader'] ?? 0) === 1;
		?>
		<tr>
				<td><?php echo escapeOutput((string) ($row['name'] ?? '')); ?></td>
				<td><?php echo $isLeader ? '<span class="text-warning">ja (manuell)</span>' : '<span class="text-success">nein</span>'; ?></td>
				<td><input type="checkbox" name="cfg[<?php echo $cfgId; ?>][enabled]" value="1" <?php echo ((int) ($cfg['enabled'] ?? 1) === 1) ? 'checked' : ''; ?> /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][preview_hours_before]" min="1" max="168" value="<?php echo (int) ($cfg['preview_hours_before'] ?? 24); ?>" style="width:90px;" /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][review_delay_minutes]" min="0" max="1440" value="<?php echo (int) ($cfg['review_delay_minutes'] ?? 10); ?>" style="width:90px;" /></td>
				<td><input type="checkbox" name="cfg[<?php echo $cfgId; ?>][forum_enabled]" value="1" <?php echo ((int) ($cfg['forum_enabled'] ?? 0) === 1) ? 'checked' : ''; ?> /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_preview_id]" min="0" value="<?php echo (int) ($cfg['forum_board_preview_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_review_id]" min="0" value="<?php echo (int) ($cfg['forum_board_review_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td><select name="cfg[<?php echo $cfgId; ?>][forum_thread_mode]" style="width:190px;"><option value="combined" <?php echo (($cfg['forum_thread_mode'] ?? 'combined') === 'combined') ? 'selected' : ''; ?>>Gemeinsamer Thread (Standard)</option><option value="separate" <?php echo (($cfg['forum_thread_mode'] ?? 'combined') === 'separate') ? 'selected' : ''; ?>>Separate Threads</option></select></td>
				<td>
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope]" value="league" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_id]" value="<?php echo (int) ($row['id'] ?? 0); ?>" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_key]" value="" />
					<button type="button" class="btn btn-xs btn-default auto-news-forum-test" data-board="<?php echo (int) ($cfg['forum_board_preview_id'] ?? 0); ?>" data-competition="<?php echo escapeOutput((string) ($row['name'] ?? '')); ?>">Vor-/Nachbericht testen</button>
				</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h3>Pokale / Internationale Wettbewerbe</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>Wettbewerb</th>
		<th>Aktiv</th>
		<th>Vorbericht (h vorher)</th>
		<th>Nachbericht Delay (min)</th>
		<th>Forum aktiv</th>
		<th>Board Vorbericht</th>
		<th>Board Nachbericht</th>
		<th>Thread-Modus</th>
		<th>Aktion</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($cups as $row): ?>
		<?php
		$cfg = isset($row['cfg']) && is_array($row['cfg']) ? $row['cfg'] : array();
		$cfgId = (int) ($cfg['id'] ?? 0);
		?>
		<tr>
				<td><?php echo escapeOutput((string) ($row['pokalname'] ?? '')); ?></td>
				<td><input type="checkbox" name="cfg[<?php echo $cfgId; ?>][enabled]" value="1" <?php echo ((int) ($cfg['enabled'] ?? 1) === 1) ? 'checked' : ''; ?> /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][preview_hours_before]" min="1" max="168" value="<?php echo (int) ($cfg['preview_hours_before'] ?? 24); ?>" style="width:90px;" /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][review_delay_minutes]" min="0" max="1440" value="<?php echo (int) ($cfg['review_delay_minutes'] ?? 10); ?>" style="width:90px;" /></td>
				<td><input type="checkbox" name="cfg[<?php echo $cfgId; ?>][forum_enabled]" value="1" <?php echo ((int) ($cfg['forum_enabled'] ?? 0) === 1) ? 'checked' : ''; ?> /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_preview_id]" min="0" value="<?php echo (int) ($cfg['forum_board_preview_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_review_id]" min="0" value="<?php echo (int) ($cfg['forum_board_review_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td><select name="cfg[<?php echo $cfgId; ?>][forum_thread_mode]" style="width:190px;"><option value="combined" <?php echo (($cfg['forum_thread_mode'] ?? 'combined') === 'combined') ? 'selected' : ''; ?>>Gemeinsamer Thread (Standard)</option><option value="separate" <?php echo (($cfg['forum_thread_mode'] ?? 'combined') === 'separate') ? 'selected' : ''; ?>>Separate Threads</option></select></td>
				<td>
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope]" value="cup" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_id]" value="0" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_key]" value="<?php echo escapeOutput((string) ($row['pokalname'] ?? '')); ?>" />
					<button type="button" class="btn btn-xs btn-default auto-news-forum-test" data-board="<?php echo (int) ($cfg['forum_board_preview_id'] ?? 0); ?>" data-competition="<?php echo escapeOutput((string) ($row['pokalname'] ?? '')); ?>">Vor-/Nachbericht testen</button>
				</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<p><button type="submit" class="btn btn-success">Alle speichern</button></p>
</form>

<script>
(function () {
	var buttons = document.querySelectorAll('.auto-news-forum-test');
	for (var i = 0; i < buttons.length; i++) {
		buttons[i].addEventListener('click', function () {
			var board = parseInt(this.getAttribute('data-board'), 10) || 0;
			var competition = this.getAttribute('data-competition') || 'Wettbewerb';
			if (board < 1) { alert('Bitte zuerst die Board-Zuordnung speichern.'); return; }
			if (!window.confirm('Einen klar markierten TEST-Vorbericht und den TEST-Nachbericht als Antwort im Forum veröffentlichen?')) return;
			document.getElementById('autoNewsTestBoard').value = board;
			document.getElementById('autoNewsTestCompetition').value = competition;
			this.form.querySelector('input[name="action"]').value = 'test_comp_auto_news_forum';
			this.form.submit();
		});
	}
}());
</script>

<?php
