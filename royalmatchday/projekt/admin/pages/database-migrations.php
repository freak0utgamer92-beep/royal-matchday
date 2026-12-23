<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

$isPost=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
$flash=$isPost?'':($_SESSION['rmd_migration_flash']??'');
if (!$isPost) unset($_SESSION['rmd_migration_flash']);
$adminId = isset($admin['id']) ? (int) $admin['id'] : 0;
$royalMatchdayMigrations = ['202612020001','202612020002','202612020003','202612020004','202612020005','202612020006','202612020007','202612020008','202612020009','202612020010','202612020011','202612020012','202612020013','202612020014','202612020015','202612020016','202612030001','202612030002','202612120005','202612120006','202612120007','202612180001','202612180002','202612180003','202612180004','202612180005','202612180006'];
if (!$admin['r_demo'] && isset($_SERVER['REQUEST_METHOD'])
		&& strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
		&& isset($_POST['squad_number_import_action'], $_POST['change_id'])) {
	try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException(getMessage('error_access_denied'));
		$approve = (string) $_POST['squad_number_import_action'] === 'approve';
		SquadNumberService::resolveImportedChange($db, (int) $_POST['change_id'], $approve);
		$flash = createSuccessMessage('Rückennummern-Import', $approve ? 'Die neue Rückennummer wurde übernommen.' : 'Die vorgeschlagene Änderung wurde verworfen.');
	} catch (Throwable $e) {
		$flash = createErrorMessage(getMessage('alert_error_title'), $e->getMessage(), true);
	}
}
if (!$admin['r_demo'] && isset($_SERVER['REQUEST_METHOD'])
		&& strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
		&& isset($_POST['migration_action'])) {
	try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException(getMessage('error_access_denied'));
		$action = (string) $_POST['migration_action'];
		if ($action === 'repair_installation_defaults') {
            if (empty($admin['r_admin']) || ($_POST['backup_confirmed'] ?? '') !== '1') {
                throw new DomainException('Bitte die vorhandene Datensicherung bestätigen.');
            }
            DatabaseMigrationService::executeMigration($db,'202612180005',$adminId,true);
            $flash = createSuccessMessage('Installationsstandard', 'Fehlende Modulstandards und die Standard-Reihenfolge der Startseite wurden geprüft.');
        } elseif ($action === 'rmd_feature') {
			$token = $_POST['admincenter_csrf'] ?? null;
			$id = $_POST['migration_id'] ?? '';
			if (empty($admin['r_admin']) || !is_string($token) || !hash_equals($acCsrf,$token)
				|| !in_array($id,$royalMatchdayMigrations,true)) {
				throw new DomainException(getMessage('error_access_denied'));
			}
			$result = DatabaseMigrationService::executeMigration($db,$id,$adminId);
			$flash = createSuccessMessage('Royal Matchday', $result['status']==='applied'
				? 'Migration '.$id.' wurde ausgeführt.' : 'Migration '.$id.' ist bereits angewendet.');
		} elseif ($action === 'next') {
			$result = DatabaseMigrationService::migrateNext($db, $adminId);
			$flash = createSuccessMessage(
				getMessage('database_migrations_success_title'),
				$result && $result['status']==='applied' ? getMessage('database_migrations_success_one', $result['id']) : getMessage('database_migrations_nothing_pending')
			);
		} elseif ($action === 'all') {
			$results = DatabaseMigrationService::migrateAll($db, $adminId);
			$applied=count(array_filter($results,static fn($result)=>$result['status']==='applied'));
			$flash = createSuccessMessage(
				getMessage('database_migrations_success_title'),
				$applied ? ($applied===1?'Eine Migration wurde erfolgreich angewendet.':$applied.' Migrationen wurden erfolgreich angewendet.')
                    : getMessage('database_migrations_nothing_pending')
			);
		} elseif ($action === 'retry' && !empty($_POST['migration_id'])) {
			$result = DatabaseMigrationService::executeMigration($db, (string) $_POST['migration_id'], $adminId);
			$flash = createSuccessMessage(
				getMessage('database_migrations_success_title'),
				getMessage('database_migrations_success_one', $result['id'])
			);
		} elseif ($action === 'rerun_changed') {
			@set_time_limit(0);
			$results = DatabaseMigrationService::migrateChanged($db, $adminId);
			$flash = createSuccessMessage(
				getMessage('database_migrations_success_title'),
				count($results) . ' veränderte Migration(en) wurden erneut ausgeführt.'
			);
		} elseif ($action === 'rerun_one' && !empty($_POST['migration_id'])) {
			$result = DatabaseMigrationService::executeMigration($db, (string) $_POST['migration_id'], $adminId, true);
			$flash = createSuccessMessage(
				getMessage('database_migrations_success_title'),
				'Migration ' . $result['id'] . ' wurde mit dem aktuellen Stand erneut ausgeführt.'
			);
		}
	} catch (Throwable $e) {
		$flash = createErrorMessage(getMessage('alert_error_title'), $e->getMessage(), true);
	}
}

if (!empty($migrationRedirect) && $isPost) {
    $_SESSION['rmd_migration_flash']=$flash;
    return;
}

$report = DatabaseMigrationService::getReport($db);
$summary = $report['summary'];
$inventory = $report['inventory'];
$featureRows = array_intersect_key(array_column($report['migrations'],null,'id'),array_fill_keys($royalMatchdayMigrations,true));

echo '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">';
echo '<div><h1>' . escapeOutput(getMessage('database_migrations_title')) . '</h1>';
$dbVersion=$db->queryRows('SELECT VERSION() AS version')[0]['version']??'';
echo '<p>Verbundener Datenbankserver <strong>'.escapeOutput($dbVersion).'</strong></p>';
echo '<p class="muted">' . escapeOutput(getMessage('database_migrations_intro')) . '</p></div>';
echo '</div>';
echo $flash;
echo '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">';
if ($featureRows) {
	$openFeatures=count(array_filter($featureRows,static fn($feature)=>$feature['status']!=='applied'||$feature['drift']));
	echo '<section class="ac-settings-card" id="rmd-migrations"><h2>Royal Matchday</h2>';
	if (!$openFeatures) echo '<p role="status">Die Royal-Matchday-Migrationen sind angewendet.</p>';
	echo '<details'.($openFeatures?' open':'').'><summary>Migrationsdetails ('.count($featureRows).')</summary><ol>';
	foreach ($featureRows as $feature) {
		$status = getMessage('database_migrations_status_'.$feature['status']);
		echo '<li id="migration-'.escapeOutput($feature['id']).'"><strong>'.escapeOutput($feature['title']).'</strong> · <code>'.escapeOutput($feature['id']).'</code> · '.escapeOutput($feature['drift']?getMessage('database_migrations_status_drift'):$status);
		if (!empty($admin['r_admin']) && empty($admin['r_demo']) && in_array($feature['status'],['pending','failed'],true)) {
			echo '<form method="post" action="?site=database-migrations#rmd-migrations">'.acActionField($acCsrf)
				.'<input type="hidden" name="migration_id" value="'.escapeOutput($feature['id']).'">'
				.'<button class="btn btn-primary btn-small" name="migration_action" value="rmd_feature" type="submit">Migration ausführen</button></form>';
		}
		echo '</li>';
	}
	echo '</ol></details></section>';
}
if (!$admin['r_demo']) {
	echo '<div style="display:flex;gap:8px;flex-wrap:wrap">';
	if ($summary['pending'] || $summary['failed'] || $summary['running']) {
	echo '<form method="post">'.acActionField($acCsrf).'<input type="hidden" name="migration_action" value="next">'
		. '<button class="btn btn-primary" type="submit">' . escapeOutput(getMessage('database_migrations_run_next')) . '</button></form>';
	echo '<form method="post" onsubmit="return confirm(\'' . escapeOutput(getMessage('database_migrations_confirm_all')) . '\')">'
		. acActionField($acCsrf).'<input type="hidden" name="migration_action" value="all">'
		. '<button class="btn btn-warning" type="submit">' . escapeOutput(getMessage('database_migrations_run_all')) . '</button></form>';
	} else {
		echo '<p role="status">Alle registrierten Migrationen sind angewendet.</p>';
	}
	if ((int) $summary['drift'] > 0) {
		echo '<form method="post" onsubmit="return confirm(\'Alle ' . (int) $summary['drift'] . ' Migrationen mit veränderter Prüfsumme jetzt erneut ausführen?\')">'
			. acActionField($acCsrf).'<input type="hidden" name="migration_action" value="rerun_changed">'
			. '<button class="btn btn-danger" type="submit">Alle veränderten erneut ausführen (' . (int) $summary['drift'] . ')</button></form>';
	}
	echo '</div>';
}
echo '</div>';

if (!empty($admin['r_admin']) && empty($admin['r_demo'])) {
    echo '<details class="ac-settings-card"><summary>Installationsstandard reparieren</summary>'
        .'<p>Erstelle vor der Reparatur einen Datenbankexport im Hosting-Kundenbereich. Die Reparatur ergänzt fehlende Modulstandards und aktualisiert die frühere Standard-Reihenfolge der öffentlichen Startseite.</p>'
        .'<form method="post">'.acActionField($acCsrf)
        .'<label><input type="checkbox" name="backup_confirmed" value="1" required> Sicherung vorhanden</label> '
        .'<button class="btn btn-primary" type="submit" name="migration_action" value="repair_installation_defaults">Installationsstandards prüfen und reparieren</button></form></details>';
}
echo '<div class="row" style="margin-bottom:16px">';
$cards = array(
	array(getMessage('database_migrations_current_version'), $report['current_version'], 'info'),
	array(getMessage('database_migrations_pending'), (int) $summary['pending'], $summary['pending'] ? 'warning' : 'success'),
	array(getMessage('database_migrations_failed'), (int) $summary['failed'], $summary['failed'] ? 'danger' : 'success'),
	array(getMessage('database_migrations_drift'), (int) $summary['drift'], $summary['drift'] ? 'danger' : 'success')
);
foreach ($cards as $card) {
	echo '<div class="col-md-3 col-sm-6" style="margin-bottom:8px"><div class="alert alert-' . $card[2]
		. '" style="margin:0;text-align:center"><strong style="font-size:23px">' . escapeOutput((string) $card[1])
		. '</strong><br>' . escapeOutput($card[0]) . '</div></div>';
}
echo '</div>';

echo '<table class="table table-striped table-bordered"><thead><tr>'
	. '<th>' . escapeOutput(getMessage('database_migrations_column_version')) . '</th>'
	. '<th>' . escapeOutput(getMessage('database_migrations_column_migration')) . '</th>'
	. '<th>' . escapeOutput(getMessage('database_migrations_column_status')) . '</th>'
	. '<th>' . escapeOutput(getMessage('database_migrations_column_time')) . '</th>'
	. '<th>' . escapeOutput(getMessage('database_migrations_column_error')) . '</th><th></th></tr></thead><tbody>';
foreach ($report['migrations'] as $migration) {
	$status = (string) $migration['status'];
	$label = $migration['drift'] ? getMessage('database_migrations_status_drift') : getMessage('database_migrations_status_' . $status);
	$badge = $migration['drift'] || $status === 'failed' ? 'important' : ($status === 'applied' ? 'success' : 'warning');
	echo '<tr><td><code>' . escapeOutput($migration['id']) . '</code></td>';
	echo '<td><strong>' . escapeOutput($migration['title']) . '</strong><br><small>'
		. escapeOutput($migration['description'] ?? '') . '</small></td>';
	echo '<td><span class="badge badge-' . $badge . '">' . escapeOutput($label) . '</span>';
	if ($migration['drift']) {
		echo '<br><small>' . escapeOutput(getMessage('database_migrations_checksum_changed')) . '</small>';
	}
	echo '</td><td>' . ($migration['finished_at'] ? escapeOutput(getFormattedDatetime($migration['finished_at'])) : '-')
		. '<br><small>' . (int) $migration['duration_ms'] . ' ms</small></td>';
	echo '<td><small>' . escapeOutput($migration['last_error']) . '</small></td><td>';
	if (!$admin['r_demo'] && $migration['drift']) {
		echo '<form method="post">'.acActionField($acCsrf).'<input type="hidden" name="migration_action" value="rerun_one">'
			. '<input type="hidden" name="migration_id" value="' . escapeOutput($migration['id']) . '">'
			. '<button class="btn btn-danger btn-small" type="submit">Erneut ausführen</button></form>';
	} elseif (!$admin['r_demo'] && $status === 'failed') {
		echo '<form method="post">'.acActionField($acCsrf).'<input type="hidden" name="migration_action" value="retry">'
			. '<input type="hidden" name="migration_id" value="' . escapeOutput($migration['id']) . '">'
			. '<button class="btn btn-warning btn-small" type="submit">' . escapeOutput(getMessage('database_migrations_retry')) . '</button></form>';
	}
	echo '</td></tr>';
}
echo '</tbody></table>';

$numberChanges = class_exists('SquadNumberService') ? SquadNumberService::getPendingImportChanges($db) : array();
if (count($numberChanges)) {
	echo '<div class="panel panel-warning"><div class="panel-heading"><strong>Rückennummern aus Transfermarkt-Import prüfen</strong></div><div class="panel-body">';
	echo '<p>Erkannte Änderungen werden nicht automatisch übernommen. Jede Nummer muss bestätigt oder verworfen werden.</p>';
	echo '<table class="table table-striped table-bordered"><thead><tr><th>Spieler</th><th>Kader</th><th>Änderung</th><th>Quelle</th><th>Aktion</th></tr></thead><tbody>';
	foreach ($numberChanges as $change) {
		echo '<tr><td><strong>' . escapeOutput($change['player_name']) . '</strong></td>';
		echo '<td>' . escapeOutput($change['team_name']) . ' · ' . escapeOutput($change['squad_scope']) . '</td>';
		echo '<td><strong>#' . (int) $change['old_number'] . ' → #' . (int) $change['new_number'] . '</strong></td>';
		echo '<td><small>' . escapeOutput($change['source_url']) . '</small></td><td style="white-space:nowrap">';
		if (!$admin['r_demo']) {
			echo '<form method="post" style="display:inline-block;margin-right:6px">'.acActionField($acCsrf).'<input type="hidden" name="squad_number_import_action" value="approve"><input type="hidden" name="change_id" value="' . (int) $change['id'] . '"><button class="btn btn-success btn-small" type="submit">Übernehmen</button></form>';
			echo '<form method="post" style="display:inline-block">'.acActionField($acCsrf).'<input type="hidden" name="squad_number_import_action" value="reject"><input type="hidden" name="change_id" value="' . (int) $change['id'] . '"><button class="btn btn-danger btn-small" type="submit">Verwerfen</button></form>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div></div>';
}

echo '<div class="panel panel-info"><div class="panel-heading"><strong>'
	. escapeOutput(getMessage('database_migrations_inventory_title')) . '</strong></div><div class="panel-body">';
echo '<p>' . escapeOutput(getMessage(
	'database_migrations_inventory_summary',
	array(
		(int) $inventory['ensure_schema_definitions'],
		(int) $inventory['runtime_ddl_statements'],
		count($inventory['runtime_ddl_files']),
		count($inventory['legacy_sql_files'])
	)
)) . '</p>';
echo '<p class="muted">' . escapeOutput(getMessage('database_migrations_inventory_note')) . '</p>';
echo '<div class="alert alert-' . (count($inventory['unguarded_ddl_files']) ? 'danger' : 'success') . '">'
	. escapeOutput(getMessage(
		'database_migrations_runtime_guard_summary',
		array(count($inventory['guarded_ddl_files']), count($inventory['unguarded_ddl_files']))
	)) . '</div>';
echo '<details><summary>' . escapeOutput(getMessage('database_migrations_runtime_files')) . ' ('
	. count($inventory['runtime_ddl_files']) . ')</summary><pre style="margin-top:8px;white-space:pre-wrap">'
	. escapeOutput(implode("\n", $inventory['runtime_ddl_files'])) . '</pre></details>';
if (count($inventory['unguarded_ddl_files'])) {
	echo '<details style="margin-top:8px"><summary>'
		. escapeOutput(getMessage('database_migrations_unguarded_files')) . ' ('
		. count($inventory['unguarded_ddl_files']) . ')</summary><pre style="margin-top:8px;white-space:pre-wrap">'
		. escapeOutput(implode("\n", $inventory['unguarded_ddl_files'])) . '</pre></details>';
}
echo '<details style="margin-top:8px"><summary>' . escapeOutput(getMessage('database_migrations_legacy_files')) . ' ('
	. count($inventory['legacy_sql_files']) . ')</summary><pre style="margin-top:8px;white-space:pre-wrap">'
	. escapeOutput(implode("\n", $inventory['legacy_sql_files'])) . '</pre></details>';
echo '</div></div>';

?>
