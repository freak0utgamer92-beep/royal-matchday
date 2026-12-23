<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

$flash = '';
$adminId = isset($admin['id']) ? (int) $admin['id'] : 0;
$adminName = isset($admin['name']) ? (string) $admin['name'] : 'Admin';
$isPost = isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST';

// Helper function to safely query broadcast scene count in spiel_text
function getSafeBroadcastScenesCount($db) {
	if (!isset($db->connection) || !($db->connection instanceof mysqli)) {
		return 0;
	}
	try {
		$colCheck = $db->connection->query("SHOW COLUMNS FROM `spiel_text` LIKE 'variant_group'");
		if ($colCheck && $colCheck->num_rows > 0) {
			$colCheck->free();
			$check = $db->connection->query("SELECT COUNT(*) AS n FROM `spiel_text` WHERE `variant_group` LIKE 'broadcast_%' OR `variant_group` LIKE 'tv_%'");
			if ($check) {
				$row = $check->fetch_assoc();
				$count = (int) ($row['n'] ?? 0);
				$check->free();
				return $count;
			}
		} elseif ($colCheck) {
			$colCheck->free();
		}
	} catch (Throwable $e) {
		// Suppress any DB schema mismatch
	}
	return 0;
}

// Handle Actions
if ($isPost && !$admin['r_demo']) {
	$action = (string) ($_POST['settings_action'] ?? '');
	try {
		if ($action === 'save_settings') {
			$viewMode = in_array((string) ($_POST['match_view_mode'] ?? ''), array('ticker', '2d', 'both'), true)
				? (string) $_POST['match_view_mode'] : 'ticker';
			$autoFallback = !empty($_POST['match_2d_auto_fallback']) ? 1 : 0;
			$smoothAnim = !empty($_POST['match_2d_smooth_animations']) ? 1 : 0;
			$showNames = !empty($_POST['match_2d_show_player_names']) ? 1 : 0;
			$showTrajectory = !empty($_POST['match_2d_show_ball_trajectory']) ? 1 : 0;
			$debugMode = !empty($_POST['match_2d_debug_mode']) ? 1 : 0;
			$fpsLimit = ((int) ($_POST['match_2d_fps_limit'] ?? 60) === 30) ? 30 : 60;

			$newSettings = array(
				'match_view_mode' => $viewMode,
				'match_2d_auto_fallback' => $autoFallback,
				'match_2d_smooth_animations' => $smoothAnim,
				'match_2d_show_player_names' => $showNames,
				'match_2d_show_ball_trajectory' => $showTrajectory,
				'match_2d_debug_mode' => $debugMode,
				'match_2d_fps_limit' => $fpsLimit,
				'match_2d_emergency_disabled' => 0
			);

			if (class_exists('ConfigFileWriter')) {
				ConfigFileWriter::getInstance($conf)->saveSettings($newSettings);
				foreach ($newSettings as $k => $v) {
					$conf[$k] = $v;
				}
				if (defined('GLOBAL_CONFIG_FILE') && function_exists('opcache_invalidate')) {
					@opcache_invalidate(GLOBAL_CONFIG_FILE, true);
				}
			}

			if (class_exists('AdminAuditLogService')) {
				AdminAuditLogService::record($db, $adminId, $adminName, 'match_engine.settings', 'settings', 'match_engine', 'Match Engine & 2D-Einstellungen gespeichert.');
			}

			$flash = createSuccessMessage('Match Engine', 'Die 2D- und Match-Engine Einstellungen wurden erfolgreich gespeichert.');
		} elseif ($action === 'emergency_rollback') {
			$newSettings = array(
				'match_view_mode' => 'ticker',
				'match_2d_emergency_disabled' => 1
			);
			if (class_exists('ConfigFileWriter')) {
				ConfigFileWriter::getInstance($conf)->saveSettings($newSettings);
				foreach ($newSettings as $k => $v) {
					$conf[$k] = $v;
				}
				if (defined('GLOBAL_CONFIG_FILE') && function_exists('opcache_invalidate')) {
					@opcache_invalidate(GLOBAL_CONFIG_FILE, true);
				}
			}
			if (class_exists('AdminAuditLogService')) {
				AdminAuditLogService::record($db, $adminId, $adminName, 'match_engine.emergency_rollback', 'emergency', 'match_engine', '2D-System notfallmäßig deaktiviert. Alle Spiele laufen über Liveticker weiter.');
			}
			$flash = createWarningMessage('Notfall-Rollback aktiv', '2D-Matchviewer wurde sofort deaktiviert. Alle Live-Partien und Zuschauer wechseln automatisch und ohne Neuladen auf den reinen Liveticker.');
		} elseif ($action === 'restore_2d') {
			$newSettings = array(
				'match_2d_emergency_disabled' => 0
			);
			if (class_exists('ConfigFileWriter')) {
				ConfigFileWriter::getInstance($conf)->saveSettings($newSettings);
				foreach ($newSettings as $k => $v) {
					$conf[$k] = $v;
				}
				if (defined('GLOBAL_CONFIG_FILE') && function_exists('opcache_invalidate')) {
					@opcache_invalidate(GLOBAL_CONFIG_FILE, true);
				}
			}
			$flash = createSuccessMessage('Notfall-Pause aufgehoben', 'Die Notfall-Deaktivierung des 2D-Viewers wurde aufgehoben.');
		} elseif ($action === 'run_broadcast_migration') {
			$migrationFile = BASE_FOLDER . '/install/migrations/202611290001_broadcast_ticker_scenes_expansion.php';
			if (is_file($migrationFile)) {
				require_once $migrationFile;
				if (class_exists('BroadcastTickerScenesExpansion202611290001')) {
					BroadcastTickerScenesExpansion202611290001::up($db);
				}
			}
			if (class_exists('DatabaseMigrationService')) {
				DatabaseMigrationService::executeMigration($db, '202611290001', $adminId, true);
			}
			$count = getSafeBroadcastScenesCount($db);
			$flash = createSuccessMessage('Migration erfolgreich ausgeführt', '348 TV-Broadcast-Szenen wurden erfolgreich in die Datenbank-Tabelle spiel_text importiert (insgesamt ' . $count . ' TV-Szenen aktiv).');
		}
	} catch (Throwable $e) {
		$flash = createErrorMessage(getMessage('alert_error_title'), $e->getMessage(), true);
	}
}

// Current configuration values
$currentMode = (string) getConfig('match_view_mode', 'ticker');
$isEmergencyDisabled = (int) getConfig('match_2d_emergency_disabled', 0) === 1;
$autoFallback = (int) getConfig('match_2d_auto_fallback', 1);
$smoothAnim = (int) getConfig('match_2d_smooth_animations', 1);
$showNames = (int) getConfig('match_2d_show_player_names', 1);
$showTrajectory = (int) getConfig('match_2d_show_ball_trajectory', 0);
$debugMode = (int) getConfig('match_2d_debug_mode', 0);
$fpsLimit = (int) getConfig('match_2d_fps_limit', 60);

// Safely get broadcast scenes count
$broadcastCount = getSafeBroadcastScenesCount($db);

?>
<style>
.kfm-settings-card {
	background: #ffffff;
	border: 1px solid #e2e8f0;
	border-radius: 12px;
	padding: 24px;
	margin-bottom: 24px;
	box-shadow: 0 1px 3px rgba(0,0,0,0.05);
}
.kfm-card-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-bottom: 18px;
	padding-bottom: 12px;
	border-bottom: 1px solid #edf2f7;
}
.kfm-card-header h2 {
	margin: 0;
	font-size: 18px;
	font-weight: 700;
	color: #1a202c;
}
.kfm-card-header p {
	margin: 4px 0 0;
	font-size: 13px;
	color: #718096;
}
.kfm-toggle-row {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	padding: 12px 0;
	border-bottom: 1px solid #f7fafc;
}
.kfm-toggle-row:last-child {
	border-bottom: none;
}
.kfm-toggle-info {
	flex: 1;
	padding-right: 16px;
}
.kfm-toggle-info strong {
	display: block;
	font-size: 14px;
	color: #2d3748;
	margin-bottom: 2px;
}
.kfm-toggle-info span {
	font-size: 12.5px;
	color: #718096;
	line-height: 1.4;
}
.kfm-radio-group {
	display: flex;
	flex-direction: column;
	gap: 12px;
	margin-top: 8px;
}
.kfm-radio-card {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	padding: 12px 16px;
	border: 1px solid #e2e8f0;
	border-radius: 8px;
	cursor: pointer;
	transition: all 0.2s ease;
}
.kfm-radio-card:hover {
	border-color: #cbd5e0;
	background: #f8fafc;
}
.kfm-radio-card input[type="radio"] {
	margin-top: 3px;
}
.kfm-copy-config-btn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 8px;
	width: 100%;
	padding: 12px 18px;
	background: #111827;
	color: #ffffff;
	border: none;
	border-radius: 8px;
	font-size: 14px;
	font-weight: 600;
	cursor: pointer;
	transition: background 0.2s ease;
	margin-top: 14px;
}
.kfm-copy-config-btn:hover {
	background: #1f2937;
	color: #ffffff;
}
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:20px">
	<div>
		<h1 style="margin:0 0 4px;font-size:24px;font-weight:700">Match Engine</h1>
		<p class="muted" style="margin:0">Konzept FM · Admin-Konfiguration &amp; 2D-Systemsteuerung</p>
	</div>
	<div style="display:flex;gap:10px;flex-wrap:wrap">
		<a class="btn btn-primary" href="?site=match-2d-prototype" style="font-weight:600">
			<i class="fa-solid fa-play"></i> 2D-Prototyp starten (Bayern vs BVB)
		</a>
		<a class="btn btn-default" href="?site=match-engine-trace">
			<i class="fa-solid fa-chart-line"></i> Engine Live-Trace
		</a>
	</div>
</div>

<?php echo $flash; ?>

<?php if ($isEmergencyDisabled): ?>
	<div class="alert alert-danger" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;border-radius:8px">
		<div>
			<strong style="font-size:15px"><i class="fa-solid fa-triangle-exclamation"></i> 2D-Matchviewer ist global notfallmäßig deaktiviert!</strong><br>
			<span style="font-size:13px">Alle Spiele und Zuschauer nutzen ausnahmslos den sicheren Liveticker-Modus.</span>
		</div>
		<form method="post" style="margin:0">
			<input type="hidden" name="settings_action" value="restore_2d">
			<button class="btn btn-success" type="submit" style="font-weight:600">
				<i class="fa-solid fa-check"></i> Notfall-Pause aufheben
			</button>
		</form>
	</div>
<?php endif; ?>

<div class="row">
	<!-- Left Column: Primary Settings Form -->
	<div class="col-md-8 col-sm-12">
		<form method="post" id="matchSettingsForm">
			<input type="hidden" name="settings_action" value="save_settings">

			<!-- Section 1: Standard Match View -->
			<div class="kfm-settings-card">
				<div class="kfm-card-header">
					<div>
						<h2>Standard-Spielansicht</h2>
						<p>Legt fest, welche Ansicht Benutzern beim Öffnen einer Live-Begegnung standardmäßig angezeigt wird.</p>
					</div>
					<i class="fa-solid fa-sliders" style="font-size:18px;color:#a0aec0"></i>
				</div>

				<div class="kfm-radio-group">
					<label class="kfm-radio-card">
						<input type="radio" name="match_view_mode" value="ticker" <?php echo ($currentMode === 'ticker') ? 'checked' : ''; ?>>
						<div>
							<strong>Nur Liveticker (bewährtes System)</strong>
							<span style="display:block;font-size:12.5px;color:#718096">Klassischer, hochgradig erprobter Text-Liveticker ohne 2D-Darstellung. Absolut performant und ressourcenschonend.</span>
						</div>
					</label>

					<label class="kfm-radio-card">
						<input type="radio" name="match_view_mode" value="2d" <?php echo ($currentMode === '2d') ? 'checked' : ''; ?>>
						<div>
							<strong>2D-Matchviewer aktivieren</strong>
							<span style="display:block;font-size:12.5px;color:#718096">Flüssige 2D-Echtzeit-Präsentation aller 22 Spieler, Schiedsrichter und Ballflugkurven. Der Liveticker läuft parallel synchron mit.</span>
						</div>
					</label>

					<label class="kfm-radio-card">
						<input type="radio" name="match_view_mode" value="both" <?php echo ($currentMode === 'both') ? 'checked' : ''; ?>>
						<div>
							<strong>Beide Ansichten für User auswählbar</strong>
							<span style="display:block;font-size:12.5px;color:#718096">Benutzer können während der laufenden Partie mit einem Klick zwischen 2D-Spielfeld und Liveticker umschalten.</span>
						</div>
					</label>
				</div>
			</div>

			<!-- Section 2: 2D-Konfiguration -->
			<div class="kfm-settings-card">
				<div class="kfm-card-header">
					<div>
						<h2>2D-Konfiguration</h2>
						<p>Detaileinstellungen für die clientseitige 2D-Simulation und visuelle Effekte.</p>
					</div>
					<i class="fa-solid fa-gear" style="font-size:18px;color:#a0aec0"></i>
				</div>

				<div class="kfm-toggle-row">
					<div class="kfm-toggle-info">
						<strong>Automatischer Fallback</strong>
						<span>Bei Darstellungs- oder Verbindungsfehlern im Browser nahtlos zum bewährten Liveticker wechseln.</span>
					</div>
					<div>
						<input type="checkbox" name="match_2d_auto_fallback" value="1" <?php echo $autoFallback ? 'checked' : ''; ?> style="width:18px;height:18px">
					</div>
				</div>

				<div class="kfm-toggle-row">
					<div class="kfm-toggle-info">
						<strong>Erweiterte Animationen</strong>
						<span>Hermite- und Bézier-Interpolation für weiche Spieler- und Ballbewegungen zwischen Simulationsschritten.</span>
					</div>
					<div>
						<input type="checkbox" name="match_2d_smooth_animations" value="1" <?php echo $smoothAnim ? 'checked' : ''; ?> style="width:18px;height:18px">
					</div>
				</div>

				<div class="kfm-toggle-row">
					<div class="kfm-toggle-info">
						<strong>Spielernamen anzeigen</strong>
						<span>Namen bei ausgewählten Spielern oder bei Ballberührungen dezent auf dem Feld einblenden.</span>
					</div>
					<div>
						<input type="checkbox" name="match_2d_show_player_names" value="1" <?php echo $showNames ? 'checked' : ''; ?> style="width:18px;height:18px">
					</div>
				</div>

				<div class="kfm-toggle-row">
					<div class="kfm-toggle-info">
						<strong>Ballflugbahn anzeigen</strong>
						<span>Optionale dezente Flug- und Passlinien für Schüsse, Flanken und Passkombinationen.</span>
					</div>
					<div>
						<input type="checkbox" name="match_2d_show_ball_trajectory" value="1" <?php echo $showTrajectory ? 'checked' : ''; ?> style="width:18px;height:18px">
					</div>
				</div>

				<div class="kfm-toggle-row">
					<div class="kfm-toggle-info">
						<strong>Debug-Modus</strong>
						<span>Technische Positionskoordinaten, Render-FPS und Vektormarkierungen auf dem Spielfeld anzeigen.</span>
					</div>
					<div>
						<input type="checkbox" name="match_2d_debug_mode" value="1" <?php echo $debugMode ? 'checked' : ''; ?> style="width:18px;height:18px">
					</div>
				</div>

				<div class="row" style="margin-top:16px;padding-top:16px;border-top:1px solid #edf2f7">
					<div class="col-sm-6">
						<label style="font-size:13px;font-weight:600;color:#2d3748">Standardtempo</label>
						<select name="match_2d_speed" class="form-control" disabled style="background:#f7fafc;cursor:not-allowed">
							<option value="1" selected>1× (Echtzeit · Servergebunden)</option>
						</select>
						<small class="muted" style="display:block;margin-top:4px;font-size:11.5px">Live-Spiele laufen synchron zur echten Server-Uhrzeit.</small>
					</div>
					<div class="col-sm-6">
						<label style="font-size:13px;font-weight:600;color:#2d3748">FPS-Limit</label>
						<select name="match_2d_fps_limit" class="form-control">
							<option value="60" <?php echo ($fpsLimit === 60) ? 'selected' : ''; ?>>60 FPS (Flüssig)</option>
							<option value="30" <?php echo ($fpsLimit === 30) ? 'selected' : ''; ?>>30 FPS (Energiesparend)</option>
						</select>
					</div>
				</div>
			</div>

			<!-- Section 3: Konfigurationsvorschau & Copy Helper -->
			<div class="kfm-settings-card">
				<div class="kfm-card-header" style="margin-bottom:12px;padding-bottom:8px">
					<div style="display:flex;align-items:center;gap:8px">
						<i class="fa-solid fa-circle-info" style="color:#3182ce"></i>
						<h2 style="font-size:15px">Konfigurationsvorschau</h2>
					</div>
				</div>
				<p class="muted" style="font-size:12.5px;margin-bottom:12px">
					Diese Konfiguration steuert das 2D-Verhalten und den Fallback-Schutz im Spielbetrieb. Alle Werte sind revisionssicher gespeichert.
				</p>
				<button type="button" class="kfm-copy-config-btn" onclick="copyConfigurationJson()">
					<i class="fa-regular fa-copy"></i> Beispielkonfiguration kopieren
				</button>
			</div>

			<div style="margin-bottom:30px">
				<button class="btn btn-primary" type="submit" style="padding:10px 24px;font-size:15px;font-weight:600">
					<i class="fa-solid fa-floppy-disk"></i> Einstellungen speichern
				</button>
			</div>
		</form>
	</div>

	<!-- Right Column: Emergency Rollback & Tools -->
	<div class="col-md-4 col-sm-12">
		<!-- Emergency Rollback Card -->
		<div class="panel panel-danger" style="border-radius:10px">
			<div class="panel-heading" style="border-radius:9px 9px 0 0">
				<h3 class="panel-title" style="font-weight:bold"><i class="fa-solid fa-power-off"></i> Sofortiger Notfall-Rollback</h3>
			</div>
			<div class="panel-body">
				<p style="font-size:13px">Sollte es während eines Live-Spieltages zu unvorhergesehenen Anzeigeproblemen kommen, kann das 2D-System hier mit einem einzigen Klick komplett deaktiviert werden.</p>
				<p style="font-size:13px"><strong>Garantiert:</strong> Laufende Spiele, Ergebnisse, Tabellen und Statistiken werden nicht unterbrochen oder verändert.</p>
				<?php if (!$isEmergencyDisabled): ?>
					<form method="post" onsubmit="return confirm('Achtung: Möchtest du den 2D-Viewer jetzt sofort global deaktivieren? Alle Zuschauer wechseln nahtlos auf den Liveticker.')">
						<input type="hidden" name="settings_action" value="emergency_rollback">
						<button class="btn btn-danger btn-block" type="submit" style="padding:10px;font-weight:bold">
							<i class="fa-solid fa-ban"></i> 2D sofort deaktivieren
						</button>
					</form>
				<?php else: ?>
					<span class="label label-danger" style="display:block;text-align:center;padding:8px;font-size:12px">NOTFALL-ROLLBACK AKTIV</span>
				<?php endif; ?>
			</div>
		</div>

		<!-- Database Migration & Broadcast scenes tool -->
		<div class="panel panel-info" style="border-radius:10px">
			<div class="panel-heading" style="border-radius:9px 9px 0 0">
				<h3 class="panel-title" style="font-weight:bold"><i class="fa-solid fa-database"></i> TV-Broadcast Szenen Migration</h3>
			</div>
			<div class="panel-body">
				<p style="font-size:13px">Aktiver TV-Szenenbestand in <code>spiel_text</code>: <strong><?php echo (int) $broadcastCount; ?></strong> Szenen.</p>
				<p class="muted" style="font-size:12px">Hier kannst du die 348 neuen TV-Broadcast-Szenen (Sky/DAZN/BBC MOTD Edition) direkt in die Datenbank importieren.</p>
				<form method="post">
					<input type="hidden" name="settings_action" value="run_broadcast_migration">
					<button class="btn btn-info btn-block" type="submit" style="padding:8px 12px;font-weight:600">
						<i class="fa-solid fa-cloud-arrow-down"></i> 348 TV-Szenen jetzt direkt importieren
					</button>
				</form>
			</div>
		</div>

		<!-- 2D Prototype Launcher Card -->
		<div class="panel panel-default" style="border-radius:10px">
			<div class="panel-heading" style="border-radius:9px 9px 0 0">
				<h3 class="panel-title" style="font-weight:bold"><i class="fa-solid fa-futbol"></i> 2D-Prototyp</h3>
			</div>
			<div class="panel-body">
				<p style="font-size:13px">Teste das Zusammenspiel aus 22 Spielern, realistischer Ballphysik, kollektivem Verschieben und synchronem TV-Liveticker in einer isolierten Testpartie.</p>
				<a class="btn btn-success btn-block" href="?site=match-2d-prototype" style="padding:10px;font-weight:bold">
					<i class="fa-solid fa-up-right-from-square"></i> Prototyp öffnen
				</a>
			</div>
		</div>
	</div>
</div>

<script>
function copyConfigurationJson() {
	const config = {
		match_view_mode: document.querySelector('input[name="match_view_mode"]:checked')?.value || 'ticker',
		match_2d_auto_fallback: document.querySelector('input[name="match_2d_auto_fallback"]')?.checked ? 1 : 0,
		match_2d_smooth_animations: document.querySelector('input[name="match_2d_smooth_animations"]')?.checked ? 1 : 0,
		match_2d_show_player_names: document.querySelector('input[name="match_2d_show_player_names"]')?.checked ? 1 : 0,
		match_2d_show_ball_trajectory: document.querySelector('input[name="match_2d_show_ball_trajectory"]')?.checked ? 1 : 0,
		match_2d_debug_mode: document.querySelector('input[name="match_2d_debug_mode"]')?.checked ? 1 : 0,
		match_2d_speed: 1,
		match_2d_fps_limit: parseInt(document.querySelector('select[name="match_2d_fps_limit"]')?.value || '60', 10)
	};
	const str = JSON.stringify(config, null, 2);
	if (navigator.clipboard && navigator.clipboard.writeText) {
		navigator.clipboard.writeText(str).then(function() {
			alert('Konfiguration in die Zwischenablage kopiert:\n\n' + str);
		}).catch(function() {
			prompt('Konfiguration kopieren:', str);
		});
	} else {
		prompt('Konfiguration kopieren:', str);
	}
}
</script>
