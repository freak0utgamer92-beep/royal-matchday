<?php

$mainTitle = 'Jobs, Cronjobs & Simulation';
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!empty($admin['r_admin']) && empty($admin['r_demo']) && !headers_sent()) {
	header('Cache-Control: private, no-store');
}

if (!$show) {
	?>
	<h1><?= escapeOutput($mainTitle) ?></h1>
	<?php
	if (!class_exists('JobSchedulerService') || !JobSchedulerService::isInstalled($db)) {
		echo createErrorMessage('Migration erforderlich', 'Bitte zuerst die Datenbankmigration 202607280002 unter „Datenbank & Migrationen“ ausführen.', true);
		?>
		<p><a class="btn btn-primary" href="?site=database-migrations">Zu Datenbank &amp; Migrationen</a></p>
		<?php
		return;
	}
	if (!JobSchedulerService::isGovernanceInstalled($db)) {
		echo createErrorMessage('Migration erforderlich', 'Bitte die neue Migration 202607280014 ausführen. Erst danach werden Admin-Richtlinien dauerhaft gespeichert und der alte Cron-Endpunkt kontrolliert umgestellt.', true);
		?>
		<p><a class="btn btn-primary" href="?site=database-migrations">Zu Datenbank &amp; Migrationen</a></p>
		<?php
		return;
	}

	$resultMessage = (string)($_SESSION['scheduler_key_message']??'');
	unset($_SESSION['scheduler_key_message']);
	$requestedAction = (string) ($_REQUEST['action'] ?? $action);
	if (in_array($requestedAction,['save-policy','reset-policy','resume-job','save-endpoint-mode','run-due','run-one','clear-stale','rotate-central-key'],true)
		&& ($_SERVER['REQUEST_METHOD']!=='POST' || !AdminCenterWorkspace::actionConfirmed($acCsrf))) {
		http_response_code(403);
		throw new DomainException('Die Formularbestätigung für die Jobverwaltung fehlt.');
	}
	if ($requestedAction==='rotate-central-key') {
		if (empty($admin['r_admin']) || !empty($admin['r_demo']) || ($_POST['confirm_rotation']??'')!=='1') {
			http_response_code(403);
			throw new DomainException('Bitte den Schlüsseltausch als Administrator bestätigen.');
		}
		$loadConfig=static function(): array {
			$conf=[];
			require GLOBAL_CONFIG_FILE;
			return $conf;
		};
		$newKey=bin2hex(random_bytes(32));
		ConfigFileWriter::getInstance($loadConfig())->saveSettings(['webjobexecution_key'=>$newKey]);
		if (function_exists('opcache_invalidate')) @opcache_invalidate(GLOBAL_CONFIG_FILE,true);
		$_SESSION['scheduler_key_message']='Der zentrale Cron-Schlüssel wurde ersetzt. Übernimm die neue URL in den bestehenden Cronjob.';
		header('Location: index.php?site=job-scheduler#scheduler-central-cron',true,303);
		exit;
	} elseif (!$admin['r_demo'] && $requestedAction === 'save-policy') {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['id'] ?? ''));
		JobSchedulerService::updatePolicy($db, $jobId, array(
			'enabled' => isset($_POST['enabled']),
			'priority' => $_POST['priority'] ?? 100,
			'group' => $_POST['group'] ?? 'default',
			'depends_on' => $_POST['depends_on'] ?? '',
			'interval_seconds' => max(1, (int) ($_POST['interval_minutes'] ?? 1)) * 60,
			'max_runtime' => $_POST['max_runtime'] ?? 300,
			'max_attempts' => $_POST['max_attempts'] ?? 3,
			'retry_delay' => $_POST['retry_delay'] ?? 300
		));
		$resultMessage = 'Richtlinie für „' . $jobId . '“ wurde dauerhaft gespeichert.';
	} elseif (!$admin['r_demo'] && $requestedAction === 'reset-policy') {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['id'] ?? ''));
		JobSchedulerService::resetPolicy($db, $i18n, $jobId);
		$resultMessage = 'Richtlinie für „' . $jobId . '“ wurde auf den Code-Standard zurückgesetzt.';
	} elseif (!$admin['r_demo'] && $requestedAction === 'resume-job') {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['id'] ?? ''));
		JobSchedulerService::resumeJob($db, $jobId);
		$resultMessage = 'Job „' . $jobId . '“ wurde entsperrt und für einen neuen Versuch freigegeben.';
	} elseif (!$admin['r_demo'] && $requestedAction === 'save-endpoint-mode') {
		$mode = (string) ($_POST['legacy_endpoint_mode'] ?? JobSchedulerService::LEGACY_MODE_COMPATIBILITY);
		if ($mode !== JobSchedulerService::LEGACY_MODE_DISABLED) $mode = JobSchedulerService::LEGACY_MODE_COMPATIBILITY;
		JobSchedulerService::setSchedulerConfig($db, 'legacy_endpoint_mode', $mode);
		$resultMessage = $mode === JobSchedulerService::LEGACY_MODE_DISABLED
			? 'Der alte Einzel-Cron-Endpunkt ist jetzt deaktiviert.'
			: 'Der alte Endpunkt arbeitet vorübergehend als Scheduler-Kompatibilitätsgateway.';
	} elseif (!$admin['r_demo'] && $requestedAction === 'run-due') {
		if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
		ignore_user_abort(true);
		$results = JobSchedulerService::runDueJobs($website, $db, $i18n, 50, 'admin-scheduler');
		$success = 0;
		$failed = 0;
		$other = [];
		foreach ($results as $result) {
			if (($result['status'] ?? '') === 'success') $success++;
			elseif (($result['status'] ?? '') === 'failed') $failed++;
			elseif (!empty($result['message'])) $other[]=$result['message'];
		}
		$resultMessage = $success . ' Job(s) erfolgreich, ' . $failed . ' fehlgeschlagen.';
		if ($other) $resultMessage.=' '.implode(' ',array_unique($other));
	} elseif (!$admin['r_demo'] && $requestedAction === 'run-one') {
		$jobId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_REQUEST['id'] ?? ''));
		$result = JobSchedulerService::runJobById($website, $db, $i18n, $jobId, 'admin-manual', true);
		$resultMessage = ($result['status'] === 'success')
			? 'Job „' . $jobId . '“ wurde erfolgreich ausgeführt.'
			: 'Job „' . $jobId . '“: ' . ($result['error'] ?? $result['message'] ?? $result['status']);
	} elseif (!$admin['r_demo'] && $requestedAction === 'clear-stale') {
		$cleared=0;
        JobSchedulerService::withExclusiveDispatch($db,static function()use($db,&$cleared) { $cleared=JobSchedulerService::clearStaleLocks($db); });
        $resultMessage = $cleared . ' veraltete Sperre(n) wurden gelöst.';
	}
	if ($resultMessage !== '') echo createInfoMessage('Scheduler', escapeOutput($resultMessage), true);

	$dashboard = JobSchedulerService::getDashboard($db, $i18n);
	$summary = $dashboard['summary'];
	$runtimeStatus = JobSchedulerService::getRuntimeStatus($db);
	$statusLabels=['scheduled'=>'Geplant','due'=>'Fällig','running'=>'Läuft','failed'=>'Fehlgeschlagen',
		'overdue'=>'Überfällig','blocked'=>'Wartet auf Abhängigkeit','held'=>'Ausgesetzt',
		'virtual'=>'Virtuell eingeplant','covered'=>'Im Sammeljob','disabled'=>'Deaktiviert'];
	?>
	<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.75rem;margin:1rem 0">
		<?php foreach (['enabled'=>'Aktiv','running'=>'Läuft','success'=>'Mit letztem Erfolg','overdue'=>'Überfällig','blocked'=>'Blockiert','held'=>'Ausgesetzt','failed'=>'Fehlgeschlagen'] as $key => $label): ?>
			<div class="well" style="padding:.65rem .85rem;margin:0"><strong style="display:block;font-size:1.55rem"><?= (int) $summary[$key] ?></strong><?= $label ?></div>
		<?php endforeach; ?>
	</div>
	<p>
		<form method="post" action="?site=job-scheduler" style="display:inline">
            <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
            <button type="submit" class="btn btn-primary" name="action" value="run-due">Alle fälligen Jobs ausführen</button>
            <button type="submit" class="btn" name="action" value="clear-stale">Veraltete Sperren lösen</button>
        </form>
		<a class="btn" href="?site=jobs">Klassische Jobverwaltung</a>
	</p>
	<div class="alert alert-info" id="scheduler-central-cron">
		<strong>Zentraler Cron-Endpunkt</strong>
		<?php $schedulerBaseUrl = preg_replace('#^http://#i', 'https://', rtrim((string) getConfig('homepage'), '/')); ?>
		<code><?= escapeOutput($schedulerBaseUrl . '/webservices/executeScheduler.php') ?></code>
		<?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])):
			$cronKey=(string)getConfig('webjobexecution_key','');
		?>
			<details style="margin-top:.75rem">
				<summary>Zentralen Cron-Schlüssel verwalten</summary>
				<?php if ($cronKey!==''): ?>
					<label for="scheduler-cron-url">Vollständige URL für den bestehenden Cronjob</label>
					<input type="password" id="scheduler-cron-url" readonly autocomplete="off" style="width:min(100%,52rem)"
						value="<?= acEsc($schedulerBaseUrl . '/webservices/executeScheduler.php?sectoken=' . rawurlencode($cronKey)) ?>">
					<button type="button" class="btn" id="scheduler-copy-cron-url">URL kopieren</button>
					<span id="scheduler-copy-cron-status" role="status"></span>
					<script>
					document.getElementById('scheduler-copy-cron-url').addEventListener('click', async () => {
						const input = document.getElementById('scheduler-cron-url');
						const status = document.getElementById('scheduler-copy-cron-status');
						try {
							await navigator.clipboard.writeText(input.value);
							status.textContent = 'URL kopiert';
						} catch {
							input.type = 'text';
							input.select();
							status.textContent = 'Markierte URL mit Strg+C kopieren';
						}
					});
					</script>
				<?php endif; ?>
				<form method="post" action="?site=job-scheduler">
					<input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
					<label><input type="checkbox" name="confirm_rotation" value="1" required> Bisherige URL ungültig machen</label>
					<button type="submit" class="btn" name="action" value="rotate-central-key">Neuen zentralen Schlüssel erzeugen</button>
				</form>
			</details>
		<?php endif; ?>
	</div>
	<div class="alert <?= $runtimeStatus['legacy_mode'] === JobSchedulerService::LEGACY_MODE_DISABLED ? 'alert-success' : 'alert-warning' ?>">
		<strong>Betriebsart:</strong>
		<?php if ($runtimeStatus['legacy_mode'] === JobSchedulerService::LEGACY_MODE_DISABLED): ?>
			Nur der zentrale Scheduler ist freigegeben. Alte <code>executeJob.php</code>-Aufrufe werden mit HTTP 410 abgewiesen.
		<?php else: ?>
			Übergangsmodus aktiv. Alte <code>executeJob.php</code>-Aufrufe werden nicht mehr eigenständig ausgeführt, sondern sicher an denselben Scheduler delegiert.
		<?php endif; ?>
		<br>
		<small>
			Letzte zentrale Anfrage <?= $runtimeStatus['last_central_request'] ? escapeOutput(getFormattedDatetime($runtimeStatus['last_central_request'])) : 'noch nicht erkannt' ?> ·
			Letzte zentrale Verarbeitung <?= $runtimeStatus['last_central_run'] ? escapeOutput(getFormattedDatetime($runtimeStatus['last_central_run'])) : 'noch nicht erkannt' ?> ·
			Letzter Legacy-Aufruf: <?= $runtimeStatus['last_legacy_run'] ? escapeOutput(getFormattedDatetime($runtimeStatus['last_legacy_run'])) : 'keiner erkannt' ?>
		</small>
		<?php if (!$admin['r_demo']): ?>
			<form method="post" style="margin-top:10px">
				<input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
				<input type="hidden" name="action" value="save-endpoint-mode">
				<select name="legacy_endpoint_mode">
					<option value="scheduler" <?= $runtimeStatus['legacy_mode'] === JobSchedulerService::LEGACY_MODE_COMPATIBILITY ? 'selected' : '' ?>>Übergang: alte URLs an Scheduler delegieren</option>
					<option value="disabled" <?= $runtimeStatus['legacy_mode'] === JobSchedulerService::LEGACY_MODE_DISABLED ? 'selected' : '' ?>>Produktiv: nur executeScheduler.php erlauben</option>
				</select>
				<button class="btn btn-primary" type="submit">Betriebsart speichern</button>
			</form>
		<?php endif; ?>
	</div>
	<h2>Jobplan</h2>
	<p class="muted">Admin-Richtlinien überschreiben den PHP-Standard dauerhaft. „Max. Versuche“ ist die Schwelle für eine längere automatische Abkühlzeit; der Job wird danach selbstständig erneut geprüft und kann zusätzlich manuell entsperrt werden.</p>
	<div id="scheduler-job-filters" style="display:flex;flex-wrap:wrap;gap:.65rem;margin:1rem 0">
		<?php foreach (['group'=>'Jobgruppe','active_status'=>'Status','priority'=>'Priorität','context'=>'Ausführungskontext','depends_on'=>'Abhängigkeit'] as $field=>$label):
			$values=array_unique(array_map('strval',array_column($dashboard['jobs'],$field)));
			sort($values,SORT_NATURAL);
		?>
			<label><?= $label ?>
				<select data-job-filter="<?= $field ?>"><option value="">Alle</option>
					<?php foreach ($values as $value): if ($value==='') continue; ?>
						<option value="<?= escapeOutput($value) ?>"><?= escapeOutput($field==='active_status'?($statusLabels[$value]??$value):$value) ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		<?php endforeach; ?>
		<label>Letzte Ausführung
			<select data-job-filter="last_execution"><option value="">Alle</option><option value="recent">Letzte 24 Stunden</option><option value="older">Älter</option><option value="none">Ohne Eintrag</option></select>
		</label>
	</div>
	<table id="scheduler-job-table" class="table table-striped table-hover table-bordered">
		<thead><tr><th>Priorität</th><th>Gruppe / Job</th><th>Abhängigkeit</th><th>Intervall</th><th>Status</th><th>Letzter Lauf</th><th>Nächste Fälligkeit</th><th>Fehler</th><th>Aktionen / Richtlinie</th></tr></thead>
		<tbody>
		<?php foreach ($dashboard['jobs'] as $job): ?>
			<tr <?php foreach (['group','active_status','priority','context','depends_on'] as $field): ?>data-<?= str_replace('_','-',$field) ?>="<?= escapeOutput((string)$job[$field]) ?>" <?php endforeach; ?>
				data-last-execution="<?= !(int)$job['last_finished_at']?'none':((int)$job['last_finished_at']>=time()-86400?'recent':'older') ?>">
				<td><?= (int) $job['priority'] ?></td>
				<td><small><?= escapeOutput($job['group']) ?></small><br><strong><?= escapeOutput($job['name']) ?></strong><br><code><?= escapeOutput($job['id']) ?></code></td>
				<td><?= $job['depends_on'] !== '' ? escapeOutput($job['depends_on']) : '—' ?></td>
				<td><?= (int) ceil($job['interval_seconds'] / 60) ?> Min.</td>
				<td><strong><?= escapeOutput($statusLabels[$job['active_status']]) ?></strong><br><small><?= escapeOutput($job['context']) ?></small>
					<?php if ($job['status_reason']): ?><br><small><?= escapeOutput($job['status_reason']) ?></small><?php endif; ?></td>
				<td><?= (int) $job['last_finished_at'] > 0 ? getFormattedDatetime((int) $job['last_finished_at']) : '—' ?>
					<?php if ((int)$job['last_success_at']>0): ?><br><small>Letzter Erfolg <?= getFormattedDatetime((int)$job['last_success_at']) ?></small><?php endif; ?></td>
				<td><?php if ($job['active_status']==='virtual'): ?>Im Test Season Center
					<?php elseif (in_array($job['active_status'],['held','covered','disabled'],true)): ?>—
					<?php else: ?><?= (int) $job['next_run_at'] > 0 ? getFormattedDatetime((int) $job['next_run_at']) : 'sofort' ?><?php endif; ?></td>
				<td><?= (int) $job['consecutive_failures'] ?> / <?= (int) $job['max_attempts'] ?><?php if (trim((string) $job['last_error']) !== ''): ?><br><small><?= escapeOutput($job['last_error']) ?></small><?php endif; ?></td>
				<td>
					<?php if (!$admin['r_demo'] && $job['context']==='Regulärer Betrieb'): ?>
						<form method="post" style="display:inline">
							<input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
							<input type="hidden" name="id" value="<?= escapeOutput($job['id']) ?>">
							<button class="btn btn-small" name="action" value="run-one">Jetzt ausführen</button>
						</form>
					<?php endif; ?>
					<?php if ((int) $job['consecutive_failures'] >= (int) $job['max_attempts'] && !$admin['r_demo']): ?>
						<form method="post" style="display:inline">
							<input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
							<input type="hidden" name="action" value="resume-job"><input type="hidden" name="id" value="<?= escapeOutput($job['id']) ?>">
							<button class="btn btn-small btn-warning" type="submit">Entsperren</button>
						</form>
					<?php endif; ?>
					<details style="margin-top:8px;min-width:250px">
						<summary><?= !empty($job['policy_overridden']) ? 'Admin-Richtlinie' : 'Standard-Richtlinie' ?></summary>
						<form method="post" style="padding-top:8px">
							<input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
							<input type="hidden" name="id" value="<?= escapeOutput($job['id']) ?>">
							<label class="checkbox"><input type="checkbox" name="enabled" value="1" <?= $job['enabled'] ? 'checked' : '' ?>> Aktiv</label>
							<label>Priorität <input class="input-small" type="number" name="priority" min="1" max="999" value="<?= (int) $job['priority'] ?>"></label>
							<label>Gruppe <input class="input-medium" type="text" name="group" value="<?= escapeOutput($job['group']) ?>"></label>
							<label>Abhängigkeiten <input class="input-medium" type="text" name="depends_on" value="<?= escapeOutput($job['depends_on']) ?>" placeholder="sim,anderer_job"></label>
							<label>Intervall (Min.) <input class="input-small" type="number" name="interval_minutes" min="1" value="<?= (int) ceil($job['interval_seconds'] / 60) ?>"></label>
							<label>Max. Laufzeit (Sek.) <input class="input-small" type="number" name="max_runtime" min="30" value="<?= (int) $job['max_runtime'] ?>"></label>
							<label>Fehler bis längere Pause <input class="input-small" type="number" name="max_attempts" min="1" max="20" value="<?= (int) $job['max_attempts'] ?>"></label>
							<label>Wartezeit nach Fehler (Sek.) <input class="input-small" type="number" name="retry_delay" min="10" value="<?= (int) $job['retry_delay'] ?>"></label>
							<button class="btn btn-small btn-primary" type="submit" name="action" value="save-policy">Speichern</button>
							<?php if (!empty($job['policy_overridden'])): ?>
								<button class="btn btn-small" type="submit" name="action" value="reset-policy">Standard laden</button>
							<?php endif; ?>
						</form>
					</details>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<script>
	(() => {
		const filters = document.querySelectorAll('#scheduler-job-filters select');
		const rows = document.querySelectorAll('#scheduler-job-table tbody tr');
		for (const filter of filters) filter.addEventListener('change', () => {
			for (const row of rows) row.hidden = Array.from(filters).some(control => control.value &&
				row.getAttribute('data-' + control.dataset.jobFilter.replaceAll('_', '-')) !== control.value);
		});
	})();
	</script>
	<h2>Letzte Ausführungen</h2>
	<table class="table table-striped table-bordered">
		<thead><tr><th>Zeit</th><th>Job</th><th>Auslöser</th><th>Status</th><th>Versuch</th><th>Dauer</th><th>Fehler</th></tr></thead>
		<tbody>
		<?php foreach ($dashboard['history'] as $run): ?>
			<?php $metrics=json_decode($run['metrics_json']??'',true)??[]; ?>
			<tr>
				<td><?= (int) $run['started_at'] > 0 ? getFormattedDatetime((int) $run['started_at']) : '—' ?></td>
				<td><code><?= escapeOutput($run['job_id']) ?></code></td>
				<td><?= escapeOutput($run['trigger_source']) ?>
					<?php if (isset($metrics['test_run_id'])): ?><br><small>Lauf #<?= (int)$metrics['test_run_id'] ?> · Saison <?= (int)$metrics['season_number'] ?><?php if (!empty($metrics['virtual_at'])): ?> · Historische Spielweltzeit <?= getFormattedDatetime((int)$metrics['virtual_at']) ?><?php endif; ?></small><?php endif; ?></td>
				<td><?= escapeOutput(['processed'=>'Verarbeitet','partial'=>'Restarbeit','no_work'=>'Keine Arbeit','no_progress'=>'Blockiert'][$metrics['outcome']??'']??$run['status']) ?>
					<?php if (isset($metrics['found'])): ?><br><small><?= (int)$metrics['found'] ?> fällig · <?= (int)$metrics['completed'] ?> abgeschlossen · <?= (int)$metrics['remaining'] ?> offen</small><?php endif; ?></td>
				<td><?= (int) $run['attempt'] ?></td>
				<td><?= (int) $run['duration_ms'] ?> ms</td>
				<td><?= escapeOutput($run['error_message']) ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

?>
