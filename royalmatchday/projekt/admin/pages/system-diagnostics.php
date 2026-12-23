<?php
/**
 * System-Diagnose — zentrale Übersicht (Jobs, Simulation, Logs, Liveticker, Sponsoren).
 * Admin → ?site=system-diagnostics
 */

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . getMessage('error_access_denied') . '</p>';
	exit;
}

$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_SETTINGS, array('setting'), array('setting' => array()));
$setting = $configCache['setting'];

$clubId = isset($_REQUEST['club_id']) ? (int) $_REQUEST['club_id'] : 0;
$livetickerLimit = isset($_REQUEST['lt_limit']) ? (int) $_REQUEST['lt_limit'] : 100;
$matchId = isset($_REQUEST['match_id']) ? max(0, (int) $_REQUEST['match_id']) : 0;
$focus = isset($_REQUEST['focus']) ? (string) $_REQUEST['focus'] : 'issues';
if (!in_array($focus, array('issues', 'error', 'warn', 'all'), true)) {
	$focus = 'issues';
}

if (!class_exists('SystemDiagnosticsService', false)) {
	require_once BASE_FOLDER . '/classes/services/SystemDiagnosticsService.class.php';
}

$repairResults = array();
$logActionResults = array();
$sponsorRepairNeeded = SystemDiagnosticsService::sponsorPoolsNeedRepair($db);
if (
	$admin['r_admin']
	&& isset($_SERVER['REQUEST_METHOD'])
	&& strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
	&& isset($_POST['repair_schema'])
) {
	require_once BASE_FOLDER . '/classes/services/SystemSchemaRepairService.class.php';
	$repairResults = SystemSchemaRepairService::repair($db);
}
if (
	$admin['r_admin']
	&& isset($_SERVER['REQUEST_METHOD'])
	&& strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
	&& isset($_POST['repair_sponsors'])
) {
	if ($sponsorRepairNeeded) {
		require_once BASE_FOLDER . '/classes/services/SystemSchemaRepairService.class.php';
		$repairResults = SystemSchemaRepairService::repairSponsorPools($db);
		$sponsorRepairNeeded = SystemDiagnosticsService::sponsorPoolsNeedRepair($db);
	} else {
		$repairResults[] = array('level' => 'success', 'message' => 'Sponsor-Grunddaten sind bereits vollständig; es wurden keine Daten verändert.');
	}
}
if (
	$admin['r_admin']
	&& isset($_SERVER['REQUEST_METHOD'])
	&& strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
	&& isset($_POST['archive_frontend_error_log'])
) {
	$logPath = rtrim(BASE_FOLDER, '/\\') . '/generated/live_page_errors.log';
	if (is_file($logPath)) {
		$archivePath = $logPath . '.archived-' . date('Ymd-His');
		if (@rename($logPath, $archivePath)) {
			$logActionResults[] = array('level' => 'success', 'message' => 'Frontend-Fehlerlog archiviert: ' . basename($archivePath));
		} elseif (@file_put_contents($logPath, '') !== false) {
			$logActionResults[] = array('level' => 'success', 'message' => 'Frontend-Fehlerlog konnte nicht umbenannt werden, wurde aber geleert.');
		} else {
			$logActionResults[] = array('level' => 'danger', 'message' => 'Frontend-Fehlerlog konnte nicht archiviert oder geleert werden.');
		}
	} else {
		$logActionResults[] = array('level' => 'success', 'message' => 'Kein Frontend-Fehlerlog vorhanden.');
	}
}

$ws = (isset($website) && $website instanceof WebSoccer) ? $website : WebSoccer::getInstance();
$diagnosticFailure = '';
try {
	$report = SystemDiagnosticsService::runFullReport($ws, $db, array(
		'club_id' => $clubId,
		'liveticker_limit' => $livetickerLimit,
		'match_id' => $matchId,
	));
} catch (Throwable $e) {
	$diagnosticFailure = (string) $e->getMessage();
	$report = array(
		'summary' => array('error' => 1, 'warn' => 0, 'ok' => 0, 'info' => 0),
		'sections' => array(
			array(
				'id' => 'diagnostic-runtime-error',
				'title' => 'Diagnose konnte nicht vollständig ausgeführt werden',
				'severity' => 'error',
				'items' => array(
					array('level' => 'error', 'title' => 'Laufzeitfehler', 'detail' => $diagnosticFailure)
				)
			)
		)
	);
}
$summary = $report['summary'];
$sections = $report['sections'];

$title = hasMessage('system_diagnostics_title') ? getMessage('system_diagnostics_title') : 'System-Diagnose';
$intro = hasMessage('system_diagnostics_intro')
	? getMessage('system_diagnostics_intro')
	: 'Prüft Kernfeatures, Klassen, Tabellen, Spalten, Adminseiten, Jobs, Logs, Simulation, Liveticker und Sponsoren.';
echo '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">';
echo '<h1 style="margin-bottom:0;">' . escapeOutput($title) . '</h1>';
echo '<a class="btn btn-primary" href="index.php?site=system-diagnostics&amp;club_id=' . (int) $clubId
	. '&amp;lt_limit=' . (int) $livetickerLimit . '&amp;match_id=' . (int) $matchId
	. '&amp;focus=' . escapeOutput($focus) . '"><i class="icon-refresh"></i> Erneut prüfen</a>';
echo '</div>';
echo '<p class="muted">' . escapeOutput($intro) . '</p>';
if ($diagnosticFailure !== '') {
	echo createErrorMessage(
		getMessage('alert_error_title'),
		$diagnosticFailure . ' – Die Seite bleibt verfügbar; beheben Sie den Fehler und starten Sie die Prüfung erneut.',
		true
	);
}

foreach ($repairResults as $repairResult) {
	$repairClass = (($repairResult['level'] ?? '') === 'danger') ? 'danger' : 'success';
	echo '<div class="alert alert-' . $repairClass . '">' . escapeOutput((string) ($repairResult['message'] ?? '')) . '</div>';
}
foreach ($logActionResults as $logActionResult) {
	$logClass = (($logActionResult['level'] ?? '') === 'danger') ? 'danger' : 'success';
	echo '<div class="alert alert-' . $logClass . '">' . escapeOutput((string) ($logActionResult['message'] ?? '')) . '</div>';
}

echo '<div class="row" style="margin-bottom:16px;">';
$summaryLabels = array(
	'error' => 'Fehler / läuft nicht',
	'warn' => 'Prüfen / anpassen',
	'ok' => 'OK',
	'info' => 'Info',
);
foreach (array('error' => 'danger', 'warn' => 'warning', 'ok' => 'success', 'info' => 'info') as $key => $cls) {
	$c = (int) ($summary[$key] ?? 0);
	echo '<div class="col-md-3 col-sm-6" style="margin-bottom:8px;">';
	$cardFocus = in_array($key, array('error', 'warn'), true) ? $key : 'all';
	echo '<a href="index.php?site=system-diagnostics&amp;club_id=' . (int) $clubId . '&amp;lt_limit=' . (int) $livetickerLimit
		. '&amp;match_id=' . (int) $matchId . '&amp;focus=' . escapeOutput($cardFocus) . '" style="text-decoration:none;color:inherit;">';
	echo '<div class="alert alert-' . $cls . '" style="margin:0;text-align:center;">';
	echo '<strong style="font-size:22px;">' . $c . '</strong><br>' . escapeOutput($summaryLabels[$key]);
	echo '</div></a></div>';
}
echo '</div>';

echo '<div class="btn-group" style="margin:0 0 16px;">';
$focusLabels = array(
	'issues' => 'Handlungsbedarf',
	'error' => 'Nur Fehler',
	'warn' => 'Nur Warnungen',
	'all' => 'Alle Ergebnisse',
);
foreach ($focusLabels as $focusKey => $focusLabel) {
	echo '<a class="btn ' . ($focus === $focusKey ? 'btn-primary' : 'btn-default') . '" href="index.php?site=system-diagnostics'
		. '&amp;club_id=' . (int) $clubId . '&amp;lt_limit=' . (int) $livetickerLimit . '&amp;match_id=' . (int) $matchId
		. '&amp;focus=' . escapeOutput($focusKey) . '">'
		. escapeOutput($focusLabel) . '</a>';
}
echo '</div>';
if ($focus !== 'all') {
	echo '<div class="alert alert-info"><strong>Aktiver Filter:</strong> '
		. escapeOutput($focusLabels[$focus])
		. '. Grüne und reine Informationseinträge sind ausgeblendet. Klicke auf „Alle Ergebnisse“, um sie einzublenden.</div>';
}

echo '<form method="get" class="form-inline well" style="margin-bottom:16px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<input type="hidden" name="focus" value="' . escapeOutput($focus) . '">';
echo '<label>Verein-ID (Sponsor-Detail) </label>';
echo '<input type="number" name="club_id" value="' . (int) $clubId . '" min="0" class="input-small" style="width:90px;margin:0 8px;">';
echo '<label>Liveticker-Spiele </label>';
echo '<input type="number" name="lt_limit" value="' . (int) $livetickerLimit . '" min="10" max="500" class="input-small" style="width:70px;margin:0 8px;">';
echo '<label>Spiel-ID (Live-Zonen-Diagnose) </label>';
echo '<input type="number" name="match_id" value="' . (int) $matchId . '" min="0" class="input-small" style="width:90px;margin:0 8px;">';
echo '<button type="submit" class="btn btn-primary">Prüfung aktualisieren</button>';
echo ' <a class="btn btn-default" href="index.php?site=simulationtest">Simulation Test</a>';
echo ' <a class="btn btn-default" href="index.php?site=file-compatibility-diagnostics">Dateien &amp; Kompatibilität prüfen</a>';
echo ' <a class="btn btn-default" href="index.php?site=database-migrations">Datenbank-Migrationen</a>';
echo '</form>';

if (!empty($admin['r_admin']) && empty($admin['r_demo'])) {
    $platform=['Datenbanksystem'=>'Unbekannt','Version'=>'–','PHP'=>PHP_VERSION,'Treiber'=>mysqli_get_client_info(),
        'Verbindung'=>'Nicht verifiziert','Migrationen'=>'Nicht verifiziert','Kompatibilität'=>'Prüfung erforderlich'];
    try {
        $info=RmdSpotlightService::query($db,'SELECT VERSION() version,@@version_comment version_comment,DATABASE() db_name')[0];
        $signature=$info['version'].' '.$info['version_comment'];
        $maria=stripos($signature,'mariadb')!==false;
        $platform['Datenbanksystem']=$maria?'MariaDB':(stripos($signature,'mysql')!==false?'MySQL':$info['version_comment']);
        $platform['Version']=$info['version'];
        $platform['Verbindung']=$info['db_name']?'Erreichbar · Datenbank ausgewählt':'Erreichbar · keine Datenbank ausgewählt';
        $platform['Kompatibilität']=!$maria && preg_match('/^8\.0\./',$info['version'])
            ?'MySQL 8.0 erkannt':($maria&&preg_match('/^11\.8\./',$info['version'])?'MariaDB 11.8 erkannt':'Datenbankversion separat prüfen');
        if (RmdSpotlightService::query($db,"SHOW TABLES LIKE 'core_database_migration'")) {
            $migrations=DatabaseMigrationService::getReport($db);
            $summary=$migrations['summary'];
            $platform['Migrationen']=$migrations['current_version'].' · '.$summary['pending'].' offen · '
                .$summary['failed'].' fehlgeschlagen · '.$summary['drift'].' mit geänderter Prüfsumme';
        } else {
            $platform['Migrationen']='Migrationsverzeichnis fehlt';
        }
    } catch (Throwable $error) {
        error_log('AdminCenter-Datenbankdiagnose: '.$error->getMessage());
    }
    try {
        $requiredSchema = ['public_site_settings'=>['section','content'], 'public_site_posts'=>['slug','status'],
            'rmd_dashboard_preference'=>['user_id','hidden_widgets'], 'core_database_migration'=>['migration_id','checksum'],
            'youthplayer'=>['geburtstag','strength','potenzial'], 'spieler'=>['w_staerke'], 'season_cycle'=>['status']];
        $present = RmdSpotlightService::query($db,'SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()');
        $inventory=[];
        foreach ($present as $column) $inventory[$column['TABLE_NAME']][$column['COLUMN_NAME']]=true;
        $missing=[];
        foreach ($requiredSchema as $table=>$columns) {
            if (!isset($inventory[$table])) { $missing[]=$table; continue; }
            foreach ($columns as $column) if (!isset($inventory[$table][$column])) $missing[]=$table.'.'.$column;
        }
        $platform['Installationsprüfung (Kernschema)']=$missing?implode(', ',$missing):'Erwartete Tabellen und Spalten vorhanden';
        $missingDefaults=array_keys(array_diff_key(RmdInstallationDefaults::settings(),$conf));
        $platform['Modulstandards']=$missingDefaults?implode(', ',$missingDefaults):'Konfigurierte Modulstandards vorhanden';
        $missingFiles=[];
        foreach (DatabaseMigrationService::getDefinitions() as $definition) foreach ($definition['files'] as $file) {
            if (str_starts_with($file,'install/migrations/') && !is_file(BASE_FOLDER.'/'.$file)) $missingFiles[$file]=true;
        }
        $platform['Registrierte Migrationsdateien']=$missingFiles?implode(', ',array_keys($missingFiles)):'Vorhanden';
        $jobs=JobConfigFileService::load(JOBS_CONFIG_FILE,false);
        $missingJobs=[];
        foreach ($jobs->xpath('//job') ?: [] as $job) {
            $class=(string)($job['class']??'');
            if ($class!=='' && !class_exists($class)) $missingJobs[]=$class;
        }
        $platform['Registrierte Hintergrundprozesse']=$missingJobs?implode(', ',array_unique($missingJobs)):'Jobdatei lesbar, registrierte Klassen verfügbar';
        $platform['Dokumentenstamm']=realpath(BASE_FOLDER) ?: BASE_FOLDER;
        $platform['OPcache']=ini_get('opcache.enable')?'Aktiv':'Inaktiv';
    } catch (Throwable $error) {
        error_log('RMD-Installationsprüfung: '.$error->getMessage());
        $platform['Installationsprüfung']='Ein Teil der Diagnose konnte nicht ausgeführt werden.';
    }
    echo '<section class="ac-settings-card"><h2>Datenbankdiagnose</h2><table class="table"><tbody>';
    foreach ($platform as $label=>$value) echo '<tr><th scope="row">'.escapeOutput($label).'</th><td>'.escapeOutput($value).'</td></tr>';
    echo '</tbody></table></section>';
}

$liveZoneSection = null;
foreach ($sections as $candidateSection) {
	if ((string) ($candidateSection['id'] ?? '') === 'match-live-dynamics') {
		$liveZoneSection = $candidateSection;
		break;
	}
}
if ($liveZoneSection !== null) {
	$liveLevelClass = array('error' => 'danger', 'warn' => 'warning', 'ok' => 'success', 'info' => 'info');
	$liveSeverity = (string) ($liveZoneSection['severity'] ?? 'info');
	$livePanelClass = $liveLevelClass[$liveSeverity] ?? 'info';
	echo '<div id="live-zone-diagnostics" class="panel panel-' . escapeOutput($livePanelClass) . '" style="margin:0 0 16px;">';
	echo '<div class="panel-heading"><strong>Live-Zonen-Diagnose</strong> ';
	echo '<span class="muted">— immer sichtbar, unabhängig vom Ergebnisfilter</span></div>';
	echo '<div class="panel-body">';
	if ($matchId < 1) {
		echo '<p>Oben die Spiel-ID eingeben und auf <strong>Prüfung aktualisieren</strong> klicken.</p>';
		echo '<p class="muted">Beispiel: Für <code>?page=match&amp;id=971</code> ist die Spiel-ID <strong>971</strong>.</p>';
	} else {
		echo '<p><strong>Geprüftes Spiel:</strong> ' . (int) $matchId . '</p>';
	}
	foreach ((array) ($liveZoneSection['items'] ?? array()) as $liveItem) {
		$liveLevel = (string) ($liveItem['level'] ?? 'info');
		$liveAlertClass = $liveLevelClass[$liveLevel] ?? 'info';
		echo '<div class="alert alert-' . escapeOutput($liveAlertClass) . '">';
		echo '<strong>' . escapeOutput((string) ($liveItem['title'] ?? '')) . '</strong><br>';
		echo nl2br(escapeOutput((string) ($liveItem['detail'] ?? '')));
		echo '</div>';
	}
	echo '</div></div>';
}

if ($admin['r_admin']) {
	echo '<div id="repair-tools" class="well" style="margin:0 0 16px;">';
	echo '<strong style="display:block;margin-bottom:10px;">Sichere Reparaturwerkzeuge</strong>';
	echo '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">';
	echo '<form method="post" style="margin:0;" onsubmit="return confirm(\'Fehlende optionale Tabellen und Upgrade-Spalten jetzt sicher ergänzen?\');">';
	echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
	echo '<input type="hidden" name="club_id" value="' . (int) $clubId . '">';
	echo '<input type="hidden" name="lt_limit" value="' . (int) $livetickerLimit . '">';
	echo '<input type="hidden" name="match_id" value="' . (int) $matchId . '">';
	echo '<button type="submit" name="repair_schema" value="1" class="btn btn-warning">';
	echo '<i class="icon-wrench"></i> Fehlende DB-Strukturen reparieren</button>';
	echo '</form>';
	if ($sponsorRepairNeeded) {
		echo '<form method="post" style="margin:0;" onsubmit="return confirm(\'Fehlende Haupt- und Stadion-Sponsor-Grunddaten jetzt anlegen?\');">';
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
		echo '<input type="hidden" name="club_id" value="' . (int) $clubId . '">';
		echo '<input type="hidden" name="lt_limit" value="' . (int) $livetickerLimit . '">';
		echo '<input type="hidden" name="match_id" value="' . (int) $matchId . '">';
		echo '<button type="submit" name="repair_sponsors" value="1" class="btn btn-primary">';
		echo '<i class="icon-briefcase"></i> Fehlende Sponsor-Grunddaten anlegen</button>';
		echo '</form>';
	} else {
		echo '<span class="muted"><i class="icon-ok"></i> Sponsor-Grunddaten vollständig; kein Datenpatch erforderlich.</span>';
	}
	echo '<form method="post" style="margin:0;" onsubmit="return confirm(\'Aktuelles Frontend-Fehlerlog archivieren? Wenn der Fehler noch besteht, wird danach beim nächsten Seitenaufruf ein neuer Eintrag erzeugt.\');">';
	echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
	echo '<input type="hidden" name="club_id" value="' . (int) $clubId . '">';
	echo '<input type="hidden" name="lt_limit" value="' . (int) $livetickerLimit . '">';
	echo '<input type="hidden" name="match_id" value="' . (int) $matchId . '">';
	echo '<button type="submit" name="archive_frontend_error_log" value="1" class="btn btn-default">';
	echo '<i class="icon-folder-close"></i> Frontend-Fehlerlog archivieren</button>';
	echo '</form>';
	echo '</div><p class="muted" style="margin:10px 0 0;">DB-Reparatur ergänzt fehlende Strukturen. Log-Archivierung räumt alte 500-Einträge weg; echte neue Fehler erscheinen danach erneut. Quellcode und Geschäftsdaten werden nicht automatisch gepatcht.</p>';
	echo '</div>';
}

$levelClass = array(
	'error' => 'danger',
	'warn' => 'warning',
	'ok' => 'success',
	'info' => 'info',
);

foreach ($sections as $sec) {
	if ((string) ($sec['id'] ?? '') === 'match-live-dynamics') {
		continue;
	}
	$visibleItems = array();
	foreach ((array) ($sec['items'] ?? array()) as $candidate) {
		$candidateLevel = (string) ($candidate['level'] ?? 'info');
		$show = $focus === 'all'
			|| ($focus === 'issues' && in_array($candidateLevel, array('error', 'warn'), true))
			|| $candidateLevel === $focus;
		if ($show) {
			$visibleItems[] = $candidate;
		}
	}
	if (!count($visibleItems)) {
		continue;
	}
	usort($visibleItems, function($a, $b) {
		$order = array('error' => 0, 'warn' => 1, 'ok' => 2, 'info' => 3);
		return ($order[(string) ($a['level'] ?? 'info')] ?? 4) <=> ($order[(string) ($b['level'] ?? 'info')] ?? 4);
	});
	$sev = (string) ($sec['severity'] ?? 'info');
	$panelCls = isset($levelClass[$sev]) ? $levelClass[$sev] : 'default';
	$sectionId = (string) ($sec['id'] ?? '');
	$isCollapsed = in_array($sectionId, array('module-inventory', 'logs', 'config'), true);
	if ($isCollapsed) {
		echo '<details id="' . escapeOutput($sectionId) . '" class="panel panel-' . escapeOutput($panelCls) . '" style="margin-bottom:12px;">';
		echo '<summary class="panel-heading" style="cursor:pointer;display:list-item;">';
		echo '<strong>' . escapeOutput((string) ($sec['title'] ?? '')) . '</strong>';
		echo ' <span class="muted">(' . count($visibleItems) . ' sichtbare Einträge, zum Anzeigen öffnen)</span>';
		echo '</summary>';
	} else {
		echo '<div id="' . escapeOutput($sectionId) . '" class="panel panel-' . escapeOutput($panelCls) . '" style="margin-bottom:12px;">';
		echo '<div class="panel-heading"><strong>' . escapeOutput((string) ($sec['title'] ?? '')) . '</strong></div>';
	}
	echo '<div class="panel-body" style="padding:0;">';
	echo '<table class="table table-condensed" style="margin:0;background:#fff;">';
	echo '<thead><tr><th style="width:85px;">Status</th><th style="width:210px;">Thema</th><th>Befund</th><th style="width:36%;">Was prüfen / anpassen?</th></tr></thead><tbody>';
	foreach ($visibleItems as $item) {
		$lvl = (string) ($item['level'] ?? 'info');
		$badge = isset($levelClass[$lvl]) ? $levelClass[$lvl] : 'default';
		$actionPlan = SystemDiagnosticsService::getActionPlan($item, $sectionId);
		echo '<tr>';
		echo '<td><span class="label label-' . escapeOutput($badge) . '">' . escapeOutput(strtoupper($lvl)) . '</span></td>';
		echo '<td>' . escapeOutput((string) ($item['title'] ?? '')) . '</td>';
		echo '<td><pre style="margin:0;white-space:pre-wrap;font-size:12px;border:0;background:transparent;">'
			. escapeOutput((string) ($item['detail'] ?? '')) . '</pre></td>';
		echo '<td>';
		echo '<strong>Ursache:</strong> ' . escapeOutput((string) $actionPlan['cause']) . '<br>';
		echo '<strong>Prüfen:</strong> ' . escapeOutput((string) $actionPlan['check']) . '<br>';
		echo '<strong>Anpassen:</strong> ' . escapeOutput((string) $actionPlan['change']);
		if ((string) $actionPlan['action_url'] !== '') {
			echo '<div style="margin-top:8px;"><a class="btn btn-small btn-primary" href="' . escapeOutput((string) $actionPlan['action_url']) . '">'
				. escapeOutput((string) $actionPlan['action_label']) . '</a>';
			if (!empty($actionPlan['automatic'])) {
				echo ' <span class="label label-success">sichere Aktion vorhanden</span>';
			}
			echo '</div>';
		}
		if ((string) $actionPlan['patch'] !== '') {
			echo '<details style="margin-top:8px;"><summary style="cursor:pointer;"><strong>Empfohlener Patch / Lösungsweg</strong></summary>';
			echo '<pre style="white-space:pre-wrap;margin-top:6px;font-size:12px;">' . escapeOutput((string) $actionPlan['patch']) . '</pre></details>';
		}
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody></table></div>' . ($isCollapsed ? '</details>' : '</div>');
}

echo '<div class="alert alert-warning"><strong>Hinweis zu Fehlerlogs:</strong> Logeinträge bleiben als Historie sichtbar, '
	. 'auch wenn ihre Ursache inzwischen repariert wurde. Entscheidend ist, ob nach der Reparatur neue Einträge entstehen.</div>';

echo '<div class="alert alert-info">';
echo '<strong>' . escapeOutput(getMessage('system_diagnostics_limits_title')) . '</strong><br>';
echo escapeOutput(getMessage('system_diagnostics_limits_body'));
echo '</div>';
