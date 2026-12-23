<?php
// Fanforum admin page (included by admin/index.php).

// Optional debug switch: add &show_errors=1 to URL.
if (isset($_REQUEST['show_errors']) && (string) $_REQUEST['show_errors'] === '1') {
	@ini_set('display_errors', '1');
	@ini_set('display_startup_errors', '1');
	@error_reporting(E_ALL);
}

// Permission check (admin is an array in backend).
if (empty($admin) || (!isset($admin['r_admin']) && !isset($admin['r_demo'])) || (!$admin['r_admin'] && !$admin['r_demo'])) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('FanForumService')) {
	require_once(dirname(__FILE__) . '/../../classes/services/FanForumService.class.php');
}
FanForumService::ensureSchema($db);

$cats = FanForumService::getCategories($db);

// Create a manual test thread (helps diagnose "forum stays empty").
$flash = '';

// Generation-Log leeren (damit Trigger erneut feuern; z. B. nach Bugfix / Phantom-Logs).
if (isset($_POST['ff_clear_generation_log']) && $_POST['ff_clear_generation_log'] === '1' && empty($admin['r_demo'])) {
	$scope = isset($_POST['ff_log_team_id']) ? (int) $_POST['ff_log_team_id'] : 0;
	try {
		FanForumService::clearGenerationLog($db, $scope);
		$flash = '<div class="alert alert-success">Generation-Log geleert'
			. ($scope > 0 ? (' (nur team_id=' . $scope . ')') : ' (alle Vereine)')
			. '. Beim nächsten Spiel/Seitenaufruf können Trigger erneut laufen.</div>';
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">Konnte Log nicht leeren: ' . escapeOutput($e->getMessage()) . '</div>';
	}
}
if (isset($_POST['ff_test_create']) && $_POST['ff_test_create'] === '1' && empty($admin['r_demo'])) {
	$clubId = isset($_POST['club_id']) ? (int) $_POST['club_id'] : 0;
	$title = isset($_POST['title']) ? trim((string) $_POST['title']) : '';
	if ($clubId > 0 && $title !== '') {
		try {
			$catId = 0;
			foreach ($cats as $c) {
				if ((string) ($c['cat_key'] ?? '') === 'general') { $catId = (int) ($c['id'] ?? 0); break; }
			}
			if ($catId < 1 && count($cats)) { $catId = (int) ($cats[0]['id'] ?? 0); }
			$now = (int) getNowAsTimestamp();
			$db->queryInsert(array(
				'team_id' => (string) $clubId,
				'category_id' => (string) $catId,
				'title' => substr($title, 0, 140),
				'mood' => 'neutral',
				'mood_score' => '0',
				'trigger_type' => 'admin_test',
				'match_id' => null,
				'created_at' => (string) $now,
				'last_activity_at' => (string) $now,
			), FanForumService::T_THREAD);
			$threadId = (int) $db->getLastInsertedId();
			$db->queryInsert(array(
				'thread_id' => (string) $threadId,
				'author_name' => 'AdminTest',
				'archetype' => 'mixed',
				'tone' => 'realistic',
				'mood' => 'neutral',
				'content' => 'Testpost: Wenn du das siehst, funktionieren DB + UI.',
				'votes_up' => '3',
				'votes_down' => '0',
				'is_gpt' => '0',
				'meta_json' => null,
				'created_at' => (string) ($now + 2),
			), FanForumService::T_POST);
			$db->queryUpdate(array('last_activity_at' => (string) ($now + 2)), FanForumService::T_THREAD, 'id = %d', $threadId);
			$flash = '<div class="alert alert-success">Test-Thread erstellt (Thread-ID ' . (int) $threadId . ').</div>';
		} catch (Throwable $e) {
			$flash = '<div class="alert alert-danger">Fehler beim Erstellen: ' . escapeOutput($e->getMessage()) . '</div>';
		}
	} else {
		$flash = '<div class="alert alert-warning">Bitte club_id und Titel angeben.</div>';
	}
}

// recent threads
$r = $db->querySelect(
	'T.* , C.title AS cat_title',
	FanForumService::T_THREAD . ' AS T INNER JOIN ' . FanForumService::T_CAT . ' AS C ON C.id = T.category_id',
	'1=1 ORDER BY T.last_activity_at DESC',
	array(),
	50
);
$threads = array();
while ($row = $r->fetch_array()) { $threads[] = $row; }
$r->free();

// recent generation log (what actually fired)
$logs = array();
$rl = @$db->connection->query('SELECT team_id, event_key, created_at FROM `' . FanForumService::T_LOG . '` ORDER BY created_at DESC LIMIT 120');
if ($rl) {
	while ($row = $rl->fetch_array()) { $logs[] = $row; }
	$rl->free();
}

// recent debug log (DB-backed when fanforum_debug=1)
$debugRows = array();
$rd = @$db->connection->query('SELECT created_at, message FROM `' . FanForumService::T_DEBUG . '` ORDER BY created_at DESC, id DESC LIMIT 80');
if ($rd) {
	while ($row = $rd->fetch_array()) { $debugRows[] = $row; }
	$rd->free();
}

// settings snapshot (helps detect config blockers)
$settingsSnapshot = array(
	'fanforum_enabled' => (int) getConfig('fanforum_enabled', 1),
	'fanforum_after_match_enabled' => (int) getConfig('fanforum_after_match_enabled', 1),
	'fanforum_include_friendlies' => (int) getConfig('fanforum_include_friendlies', 1),
	'fanforum_event_engine_enabled' => (int) getConfig('fanforum_event_engine_enabled', 1),
	'fanforum_max_threads_per_match' => (int) getConfig('fanforum_max_threads_per_match', 8),
	'fanforum_title_cooldown_days' => (int) getConfig('fanforum_title_cooldown_days', 365),
	'fanforum_weekly_enabled' => (int) getConfig('fanforum_weekly_enabled', 0),
	'fanforum_max_threads_per_week' => (int) getConfig('fanforum_max_threads_per_week', 2),
	'fanforum_posts_min' => (int) getConfig('fanforum_posts_min', 5),
	'fanforum_posts_max' => (int) getConfig('fanforum_posts_max', 12),
	'fanforum_gpt_enabled' => (int) getConfig('fanforum_gpt_enabled', 0),
	'fanforum_debug' => (int) getConfig('fanforum_debug', 0),
);

// thread counts per club
$counts = array();
$rc = @$db->connection->query('SELECT team_id, COUNT(*) AS c FROM `' . FanForumService::T_THREAD . '` GROUP BY team_id ORDER BY c DESC LIMIT 30');
if ($rc) {
	while ($row = $rc->fetch_array()) { $counts[] = $row; }
	$rc->free();
}

$simSnapshot = FanForumService::simulationAdminSnapshot($db);
?>

<h2>Fanforum (Admin)</h2>
<p class="text-muted">Hinweis: Einstellungen laufen über globale Settings (<code>fanforum_*</code>).</p>
<?php echo $flash; ?>

<h3>Diagnose</h3>
<div class="row">
	<div class="col-12 col-md-6">
		<form method="post" class="mb-3 border rounded p-3 bg-light">
			<h5 class="mt-0">Generation-Log zurücksetzen</h5>
			<p class="small text-muted mb-2">
				Wenn im Log Einträge stehen, aber keine passenden Threads existieren, blockieren die Keys weitere Versuche.
				Log leeren → nächstes Spiel oder <code>ensureOfftopicThread</code> kann wieder Threads anlegen. Bestehende Themen bleiben.
			</p>
			<input type="hidden" name="ff_clear_generation_log" value="1">
			<div class="mb-2">
				<label class="form-label">team_id (0 = alle)</label>
				<input type="number" class="form-control" name="ff_log_team_id" value="0" min="0">
			</div>
			<button class="btn btn-warning" type="submit" onclick="return confirm('Generation-Log wirklich leeren?');">Generation-Log leeren</button>
		</form>
		<form method="post" class="mb-3">
			<input type="hidden" name="ff_test_create" value="1">
			<div class="mb-2">
				<label class="form-label">club_id</label>
				<input type="number" class="form-control" name="club_id" value="0" min="1">
			</div>
			<div class="mb-2">
				<label class="form-label">Titel</label>
				<input type="text" class="form-control" name="title" value="Test: Forum lebt" maxlength="140">
			</div>
			<button class="btn btn-primary" type="submit">Test-Thread erstellen</button>
			<span class="text-muted ms-2">Wenn der im Frontend nicht erscheint, liest das UI falschen Verein/Category.</span>
		</form>
	</div>
	<div class="col-12 col-md-6">
		<h5>Settings Snapshot</h5>
		<table class="table table-sm table-striped table-bordered">
			<thead><tr><th>Setting</th><th>Value</th></tr></thead>
			<tbody>
			<?php foreach ($settingsSnapshot as $k => $v): ?>
				<tr>
					<td><code><?php echo escapeOutput($k); ?></code></td>
					<td><?php echo escapeOutput((string) $v); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h5>Threads pro Verein (Top 30)</h5>
		<table class="table table-sm table-striped table-bordered">
			<thead><tr><th>team_id</th><th>threads</th></tr></thead>
			<tbody>
			<?php foreach ($counts as $c): ?>
				<tr><td><?php echo (int) ($c['team_id'] ?? 0); ?></td><td><?php echo (int) ($c['c'] ?? 0); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<h3>Ereignisbasierte Simulation</h3>
<div class="row">
	<div class="col-12 col-md-4">
		<table class="table table-sm table-striped table-bordered">
			<tbody>
				<tr><th>Status</th><td><?php echo !empty($simSnapshot['enabled']) ? 'aktiv' : 'deaktiviert'; ?></td></tr>
				<tr><th>Trigger-Konfigurationen</th><td><?php echo (int) ($simSnapshot['triggers'] ?? 0); ?></td></tr>
				<tr><th>Fan-Personas</th><td><?php echo (int) ($simSnapshot['personas'] ?? 0); ?></td></tr>
				<tr><th>Threadtitel im Startpool</th><td><?php echo (int) ($simSnapshot['title_templates'] ?? 0); ?></td></tr>
				<tr><th>Antwortbausteine je Basissatz</th><td><?php echo (int) ($simSnapshot['reply_templates'] ?? 0); ?></td></tr>
			</tbody>
		</table>
	</div>
	<div class="col-12 col-md-8">
		<p class="text-muted">
			Die Match-Erzeugung sammelt jetzt konkrete Ereignisse (z. B. Derby, hohe Niederlage, Topspiel, Taktik, Spielerleistung),
			modifiziert die Wahrscheinlichkeit über die Fanstruktur und erzeugt daraus 0 bis 8 unterschiedliche Threads pro Verein.
		</p>
		<table class="table table-sm table-striped table-bordered">
			<thead><tr><th>Trigger</th><th>Kategorie</th><th>Chance</th><th>Relevanz</th><th>Mood</th></tr></thead>
			<tbody>
			<?php foreach ((array) ($simSnapshot['sample_triggers'] ?? array()) as $triggerKey => $cfg): ?>
				<tr>
					<td><code><?php echo escapeOutput((string) $triggerKey); ?></code></td>
					<td><?php echo escapeOutput((string) ($cfg['cat'] ?? '')); ?></td>
					<td><?php echo (int) ($cfg['chance'] ?? 0); ?>%</td>
					<td><?php echo (int) ($cfg['relevance'] ?? 0); ?></td>
					<td><?php echo (int) ($cfg['mood'] ?? 0); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<h4>Persona-Beispiele</h4>
<table class="table table-sm table-striped table-bordered">
	<thead><tr><th>Name</th><th>Typ</th><th>Fanstruktur</th><th>Taktik</th><th>Transfers</th><th>Tradition</th><th>Erfolg</th><th>Aktivität</th></tr></thead>
	<tbody>
	<?php foreach ((array) ($simSnapshot['sample_personas'] ?? array()) as $p): ?>
		<tr>
			<td><?php echo escapeOutput((string) ($p['name'] ?? '')); ?></td>
			<td><?php echo escapeOutput((string) ($p['type'] ?? '')); ?></td>
			<td><?php echo escapeOutput((string) ($p['fan_group'] ?? '')); ?></td>
			<td><?php echo (int) ($p['tactic'] ?? 0); ?></td>
			<td><?php echo (int) ($p['transfer'] ?? 0); ?></td>
			<td><?php echo (int) ($p['tradition'] ?? 0); ?></td>
			<td><?php echo (int) ($p['success'] ?? 0); ?></td>
			<td><?php echo (int) ($p['activity'] ?? 0); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h3>Letzte Fanforum-Trigger (Generation Log)</h3>
<p class="text-muted mb-2">
	Wenn hier <strong>nichts</strong> steht, feuern die Trigger nicht (oder es kommt vor dem LogOnce zum Abbruch).
	Wenn hier Einträge stehen, aber im Frontend nichts auftaucht, ist es sehr wahrscheinlich ein Anzeige-/Filterproblem (falscher <code>clubid</code>/<code>catid</code>).
</p>
<table class="table table-sm table-striped table-bordered">
	<thead><tr><th>Zeit</th><th>team_id</th><th>event_key</th></tr></thead>
	<tbody>
	<?php if (!count($logs)): ?>
		<tr><td colspan="3" class="text-muted">Keine Einträge in <code><?php echo escapeOutput(FanForumService::T_LOG); ?></code>.</td></tr>
	<?php else: ?>
		<?php foreach ($logs as $l): ?>
			<tr>
				<td><?php echo date('Y-m-d H:i:s', (int) ($l['created_at'] ?? 0)); ?></td>
				<td><?php echo (int) ($l['team_id'] ?? 0); ?></td>
				<td><code><?php echo escapeOutput((string) ($l['event_key'] ?? '')); ?></code></td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	</tbody>
</table>

<h3>Letzte Fanforum-Fehler (Debug Log)</h3>
<p class="text-muted mb-2">
	Diese Liste füllt sich nur, wenn <code>fanforum_debug=1</code>. Hier stehen die echten SQL-/Runtime-Fehler, die die Thread-Erstellung verhindern.
</p>
<table class="table table-sm table-striped table-bordered">
	<thead><tr><th>Zeit</th><th>message</th></tr></thead>
	<tbody>
	<?php if (!count($debugRows)): ?>
		<tr><td colspan="2" class="text-muted">Keine Einträge in <code><?php echo escapeOutput(FanForumService::T_DEBUG); ?></code>.</td></tr>
	<?php else: ?>
		<?php foreach ($debugRows as $d): ?>
			<tr>
				<td style="white-space:nowrap"><?php echo date('Y-m-d H:i:s', (int) ($d['created_at'] ?? 0)); ?></td>
				<td><code><?php echo escapeOutput((string) ($d['message'] ?? '')); ?></code></td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	</tbody>
</table>

<h3>Kategorien</h3>
<table class="table table-striped table-bordered">
	<thead><tr><th>ID</th><th>Team</th><th>Key</th><th>Titel</th><th>Special</th><th>Sort</th><th>Enabled</th></tr></thead>
	<tbody>
	<?php foreach ($cats as $c): ?>
		<tr>
			<td><?php echo (int) $c['id']; ?></td>
			<td><?php echo isset($c['team_id']) ? (int) $c['team_id'] : 0; ?></td>
			<td><?php echo escapeOutput($c['cat_key']); ?></td>
			<td><?php echo escapeOutput($c['title']); ?></td>
			<td><?php echo (int) ($c['is_special'] ?? 0); ?></td>
			<td><?php echo (int) $c['sort_order']; ?></td>
			<td><?php echo (int) ($c['enabled'] ?? 1); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h3>Letzte Threads</h3>
<table class="table table-striped table-bordered">
	<thead><tr><th>Zeit</th><th>Verein</th><th>Kategorie</th><th>Titel</th><th>Mood</th><th>Trigger</th><th>Match</th></tr></thead>
	<tbody>
	<?php foreach ($threads as $t): ?>
		<tr>
			<td><?php echo date('Y-m-d H:i', (int) $t['last_activity_at']); ?></td>
			<td><?php echo (int) $t['team_id']; ?></td>
			<td><?php echo escapeOutput($t['cat_title']); ?></td>
			<td><?php echo escapeOutput($t['title']); ?></td>
			<td><?php echo escapeOutput($t['mood']); ?></td>
			<td><?php echo escapeOutput($t['trigger_type']); ?></td>
			<td><?php echo (int) ($t['match_id'] ?? 0); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
