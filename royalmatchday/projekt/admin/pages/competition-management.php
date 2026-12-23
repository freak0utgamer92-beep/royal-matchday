<?php
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	throw new Exception(getMessage('error_access_denied'));
}

require __DIR__.'/../includes/competition-center-navigation.php';
$requestedView = $_GET['view'] ?? 'overview';
$view = is_string($requestedView) && in_array($requestedView,$ccViews,true) ? $requestedView : 'overview';
if (!$ccCan($view)) {
    http_response_code(403);
    throw new Exception(getMessage('error_access_denied'));
}
$ccData = new CompetitionCenterData($db);
$ccCycles = $ccData->cycles();
$ccRequestedCycle = filter_var($_GET['cycle']??null,FILTER_VALIDATE_INT);
$ccActiveCycles = array_filter($ccCycles,static fn($row)=>$row['status']==='active');
$ccCycle = isset($ccCycles[(int)$ccRequestedCycle]) ? (int)$ccRequestedCycle : (int)(array_key_first($ccActiveCycles ?: $ccCycles)??0);
if (!in_array($view,$ccLegacy,true)) {
    require __DIR__.'/../includes/competition-center-header.php';
    require __DIR__.'/../includes/competition-center-content.php';
    echo '</div>';
    return;
}

$ccActions = array_intersect(['competition_cycle_action','reconcile_national_cups','save_competition_config','save_round_config'],array_keys($_POST));
if ($ccActions && (!empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($acCsrf))) {
    http_response_code(403);
    throw new RuntimeException('Die Formularbestätigung fehlt oder das Konto besitzt nur Demo-Zugriff.');
}
if (count($ccActions)>1) throw new DomainException('Bitte jeweils nur eine Verwaltungsaktion ausführen.');
CompetitionConfigurationService::ensureSchema($db);
$configs = CompetitionConfigurationService::syncDiscoveredCountries($db);
$ccCsrfField = acActionField($acCsrf);
$ccConfigIds = array_map('intval',array_column($configs,'id'));
$ccIntField = static function (array $input,string $field,int $min,int $max): int {
    $value = filter_var($input[$field]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($value === false) throw new DomainException('Bitte den Wert für „'.$field.'“ prüfen.');
    return $value;
};
$flash = '';
$competitionRegistry = array();
$competitionStatusCounts = array('draft' => 0, 'planned' => 0, 'active' => 0, 'completed' => 0, 'archived' => 0);
$calendarDiagnostics = array('competition_matches' => 0, 'friendly_matches' => 0, 'buffer_minutes' => 30, 'conflicts' => array());
if (class_exists('CompetitionPlanningService') && CompetitionPlanningService::isInstalled($db)) {
	CompetitionPlanningService::syncRegistry($db);
	$competitionRegistry = CompetitionPlanningService::getRegistry($db, 100);
	$competitionStatusCounts = CompetitionPlanningService::getStatusCounts($db);
	$calendarDiagnostics = CompetitionPlanningService::getCalendarDiagnostics($db);
}

if (isset($_POST['competition_cycle_action']) && class_exists('CompetitionPlanningService') && CompetitionPlanningService::isInstalled($db)) {
	if (!empty($admin['r_demo'])) {
		$flash = '<div class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</div>';
	} else {
		$cycleAction = $_POST['competition_cycle_action'];
		$cycleId = $ccIntField($_POST,'competition_cycle_id',1,PHP_INT_MAX);
		if ($view!=='registry' || !in_array($cycleAction,['archive','reopen'],true)) throw new DomainException('Ungültige Registeraktion.');
		CompetitionPlanningService::setArchived($db, $cycleId, $cycleAction === 'archive');
		$competitionRegistry = CompetitionPlanningService::getRegistry($db, 100);
		$competitionStatusCounts = CompetitionPlanningService::getStatusCounts($db);
		$flash = '<div class="alert alert-success">Wettbewerbsstatus wurde aktualisiert. Spiele und Ergebnisse blieben unverändert.</div>';
	}
}

if (isset($_POST['reconcile_national_cups'])) {
	if (!empty($admin['r_demo'])) {
		$flash = '<div class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</div>';
	} else {
		$repair = NationalCupService::reconcileCurrentNationalCups($website, $db);
		$flash = '<div class="alert alert-success"><strong>Pokalstruktur geprüft.</strong> '
			. (int) ($repair['checked'] ?? 0) . ' Wettbewerbe geprüft, '
			. (int) ($repair['created_matches'] ?? 0) . ' Spiele und '
			. (int) ($repair['created_pending'] ?? 0) . ' Freilos-Zuordnungen ergänzt.</div>';
	}
}

if (isset($_POST['save_competition_config'])) {
	if (!empty($admin['r_demo'])) {
		$flash = '<div class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</div>';
	} else {
		$configId = $ccIntField($_POST,'config_id',1,PHP_INT_MAX);
		if (!in_array($configId,$ccConfigIds,true)) throw new DomainException('Die Pokalkonfiguration ist unbekannt.');
		$name = $_POST['display_name'] ?? null;
		if (!is_string($name) || trim($name)==='' || mb_strlen(trim($name))>160) throw new DomainException('Der Pokalname benötigt 1 bis 160 Zeichen.');
		$size = $ccIntField($_POST,'main_field_size',0,128);
		if (!in_array($size,[0,8,16,32,64,128],true)) throw new DomainException('Die Hauptfeldgröße ist unzulässig.');
		if (!in_array($_POST['draw_mode']??null,['free','seeded'],true)
			|| !in_array($_POST['underdog_home_mode']??null,['always','early_rounds','first_round','random','disabled'],true)) {
			throw new DomainException('Die Auslosungs- oder Heimregel ist ungültig.');
		}
		$stadium = $ccIntField($_POST,'final_stadium_id',0,2147483647);
		if ($stadium && !$ccData->rows('SELECT id FROM stadion WHERE id=?',[$stadium])) throw new DomainException('Das gewählte Finalstadion wurde nicht gefunden.');
		CompetitionConfigurationService::saveNationalConfig($db, $configId, array(
			'display_name' => trim($name),
			'active' => !empty($_POST['active']),
			'main_field_size' => $size,
			'draw_mode' => (string) ($_POST['draw_mode'] ?? 'free'),
			'underdog_home_mode' => (string) ($_POST['underdog_home_mode'] ?? 'early_rounds'),
			'underdog_home_until_round' => $ccIntField($_POST,'underdog_home_until_round',0,20),
			'final_stadium_id' => $stadium,
			'minimum_rest_days' => $ccIntField($_POST,'minimum_rest_days',0,14),
			'round_gap_days' => $ccIntField($_POST,'round_gap_days',1,90),
		));
		$configs = CompetitionConfigurationService::syncDiscoveredCountries($db);
		$flash = '<div class="alert alert-success">Wettbewerbskonfiguration dauerhaft gespeichert.</div>';
	}
}

$roundFlash = '';
if (isset($_POST['save_round_config'])) {
	if (!empty($admin['r_demo'])) {
		$roundFlash = '<div class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</div>';
	} else {
		$configId = $ccIntField($_POST,'config_id',1,PHP_INT_MAX);
		if (!in_array($configId,$ccConfigIds,true) || !is_array($_POST['rounds']??null)) {
			throw new DomainException('Die Pokalkonfiguration oder Rundenliste ist ungültig.');
		}
		$existingRules = array_column(CompetitionConfigurationService::getRoundConfigs($db,$configId),null,'id');
		$rounds = $_POST['rounds'];
		foreach ($rounds as $id=>&$rule) {
			if (!isset($existingRules[$id]) || !is_array($rule)) throw new DomainException('Die Runde gehört nicht zu diesem Pokal.');
			$ccIntField($rule,'legs',1,2);
			$ccIntField($rule,'day_offset',0,730);
			if (!in_array($rule['home_rule']??null,['configured','random','underdog','neutral'],true)) throw new DomainException('Die Heimregel ist ungültig.');
			unset($rule['prize_amount']);
		}
		unset($rule);
		CompetitionConfigurationService::saveRoundConfigs($db,$configId,$rounds);
		$roundFlash = '<div class="alert alert-success">Rundenregeln dauerhaft gespeichert.</div>';
	}
}

$selectedId = (int) ($_GET['config_id'] ?? ($_POST['config_id'] ?? 0));
if ($selectedId < 1 && count($configs)) {
	$selectedId = (int) ($configs[0]['id'] ?? 0);
}
$selected = array();
foreach ($configs as $config) {
	if ((int) ($config['id'] ?? 0) === $selectedId) {
		$selected = $config;
		break;
	}
}

echo '<style>
.competition-admin{background:var(--ac-card);color:var(--ac-muted);border:1px solid var(--ac-border);border-radius:6px;padding:22px}
.competition-admin h1,.competition-admin h2,.competition-admin h3{color:var(--ac-muted)}
.competition-admin .lead,.competition-admin .muted{color:var(--ac-muted)}
.competition-tabs{display:flex;flex-wrap:wrap;gap:8px;border-bottom:1px solid var(--ac-border);margin:18px 0;padding-bottom:12px}
.competition-tabs a{color:var(--ac-muted);padding:10px 14px;border-radius:5px;text-decoration:none}
.competition-tabs a.active,.competition-tabs a:hover{background:var(--ac-red);color:#fff}
.competition-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px}
.competition-card{background:var(--ac-card);border:1px solid var(--ac-border);border-radius:6px;padding:16px;margin-bottom:14px}
.competition-card label{color:var(--ac-muted);font-weight:600}
.competition-card input,.competition-card select{width:100%;box-sizing:border-box;background:var(--ac-card);color:var(--ac-muted);border:1px solid var(--ac-border);border-radius:4px;padding:9px}
.competition-card input[type=checkbox]{width:auto}
.competition-stat{font-size:28px;font-weight:700;color:var(--ac-muted)}
.competition-admin table{color:var(--ac-muted);background:var(--ac-card)}
.competition-admin table th{color:var(--ac-muted)}
.competition-actions{display:flex;flex-wrap:wrap;gap:8px}
.competition-actions .btn{margin:0}
</style>';
require __DIR__.'/../includes/competition-center-header.php';
echo '<div class="competition-admin">';
echo $flash;

if ($view === 'registry') {

	$active = 0;
	foreach ($configs as $config) {
		if ((int) ($config['active'] ?? 0) === 1) {
			$active++;
		}
	}
	echo '<div class="competition-grid">';
	echo '<div class="competition-card"><div class="muted">Erkannte Länder</div><div class="competition-stat">' . count($configs) . '</div></div>';
	echo '<div class="competition-card"><div class="muted">Aktivierte Pokalkonfigurationen</div><div class="competition-stat">' . $active . '</div></div>';
	echo '<div class="competition-card"><div class="muted">Ligaphasen-Spiele je Verein</div><div class="competition-stat">' . (int) getConfig('intcomp_league_phase_matchdays', 8) . '</div></div>';
	echo '<div class="competition-card"><div class="muted">Aktive Wettbewerbe</div><div class="competition-stat">' . (int) ($competitionStatusCounts['active'] ?? 0) . '</div></div>';
	echo '</div>';
	if (!count($competitionRegistry)) {
		echo '<div class="competition-card"><h3>Einheitlicher Turnierstatus</h3><p class="muted">Nach der Datenbankmigration 202607280008 erscheinen Liga, Pokale, internationale Wettbewerbe und Nationalteam-Turniere hier mit den Zuständen Entwurf, geplant, aktiv, abgeschlossen oder archiviert.</p></div>';
	} else {
		echo '<div class="competition-card"><h3>Einheitlicher Turnierstatus</h3>';
		echo '<p class="muted">Die Fachsysteme erzeugen ihre Spiele weiterhin selbst. Diese Übersicht liest nur tatsächlich vorhandene Spielpläne. Beendete Saisons werden als abgeschlossen gewertet; sicher gelöschte Saisons verschwinden beim Öffnen dieser Seite automatisch aus dem Register.</p>';
		echo '<div style="overflow-x:auto"><table class="table"><thead><tr><th>Wettbewerb</th><th>Typ</th><th>Saison</th><th>Zeitraum</th><th>Fortschritt</th><th>Status</th><th></th></tr></thead><tbody>';
		foreach (array_slice($competitionRegistry, 0, 30) as $competition) {
			echo '<tr><td><strong>' . escapeOutput((string) ($competition['name'] ?? 'Wettbewerb')) . '</strong></td>';
			echo '<td>' . escapeOutput((string) ($competition['type_label'] ?? '')) . '</td>';
			echo '<td>' . (int) ($competition['season_id'] ?? 0) . '</td>';
			echo '<td>' . ((int) ($competition['start_ts'] ?? 0) > 0 ? getFormattedDate((int) $competition['start_ts']) : '-')
				. ' – ' . ((int) ($competition['end_ts'] ?? 0) > 0 ? getFormattedDate((int) $competition['end_ts']) : '-') . '</td>';
			echo '<td>' . (int) ($competition['completed_match_count'] ?? 0) . ' / ' . (int) ($competition['match_count'] ?? 0) . '</td>';
			$statusLabel = (string) ($competition['status_label'] ?? '');
			$remainingMatches = max(0, (int) ($competition['match_count'] ?? 0) - (int) ($competition['completed_match_count'] ?? 0));
			if ((string) ($competition['status'] ?? '') === 'completed' && $remainingMatches > 0) {
				$statusLabel .= ' · ' . $remainingMatches . ' offener Altdatensatz' . ($remainingMatches === 1 ? '' : 'e');
			}
			echo '<td>' . escapeOutput($statusLabel) . '</td>';
			echo '<td><form method="post" style="margin:0">' . $ccCsrfField . '<input type="hidden" name="competition_cycle_id" value="' . (int) $competition['id'] . '">';
			if ((string) ($competition['status'] ?? '') === 'archived') {
				echo '<button class="btn" type="submit" name="competition_cycle_action" value="reopen">Wieder öffnen</button>';
			} else {
				echo '<button class="btn" type="submit" name="competition_cycle_action" value="archive">Archivieren</button>';
			}
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div></div>';
	}
	echo '<div class="competition-card"><h3>Pokalkonfigurationen nach Land</h3>';
	echo '<p class="muted">Diese Liste zeigt Vorlagen für neue Saisons – keine aktuell laufenden Pokalwettbewerbe.</p>';
	echo '<table class="table"><thead><tr><th>Land</th><th>Pokal</th><th>Hauptfeld</th><th>Pause</th><th>Konfiguration</th><th></th></tr></thead><tbody>';
	foreach ($configs as $config) {
		echo '<tr><td>' . escapeOutput((string) ($config['country_name'] ?? $config['country_code'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput((string) ($config['display_name'] ?? '')) . '</td>';
		echo '<td>' . ((int) ($config['main_field_size'] ?? 0) > 0 ? (int) $config['main_field_size'] : 'Automatisch') . '</td>';
		echo '<td>' . (int) ($config['minimum_rest_days'] ?? 2) . ' Tage</td>';
		echo '<td>' . ((int) ($config['active'] ?? 0) === 1 ? 'Für neue Saisons aktiv' : 'Deaktiviert') . '</td>';
		echo '<td><a class="btn btn-primary" href="index.php?site=competition-management&amp;view=national&amp;config_id=' . (int) $config['id'] . '">Konfigurieren</a></td></tr>';
	}
	echo '</tbody></table></div>';
}

if ($view === 'calendar') {
	echo '<div class="cc-actions">'.$ccLink('rmd-season-execution','Season Center öffnen',$ccParams)
		.$ccLink('job-scheduler','Job Scheduler öffnen').$ccLink('jobs','Job-Verarbeitung').'</div>';
	echo '<div class="competition-card"><h2>Zentraler Saisonkalender</h2>';
	echo '<p>Liga, nationale Pokale, internationale Wettbewerbe und Nationalmannschaften bleiben in ihren bewährten Generatoren. Für Terminprüfungen gilt jedoch <code>spiel.datum</code> als gemeinsame, verbindliche Quelle.</p>';
	echo '<div class="competition-grid">';
	echo '<div><div class="muted">Pflichtspiele (kommende 365 Tage)</div><div class="competition-stat">' . (int) ($calendarDiagnostics['competition_matches'] ?? 0) . '</div></div>';
	echo '<div><div class="muted">Freundschaftsspiele</div><div class="competition-stat">' . (int) ($calendarDiagnostics['friendly_matches'] ?? 0) . '</div></div>';
	echo '<div><div class="muted">Automatischer Schutzabstand</div><div class="competition-stat">± ' . (int) ($calendarDiagnostics['buffer_minutes'] ?? 30) . ' Min.</div></div>';
	echo '<div><div class="muted">Gefundene Altkollisionen</div><div class="competition-stat">' . count((array) ($calendarDiagnostics['conflicts'] ?? array())) . '</div></div>';
	echo '</div>';
	echo '<p><strong>Beispiel:</strong> Findet um 20:00 Uhr irgendwo ein Liga-, Pokal-, internationales oder Nationalteamspiel statt, sind Freundschaftsspiele für alle Vereine von 19:30 bis einschließlich 20:30 Uhr gesperrt. Außerhalb dieses globalen Fensters bleiben Testspiele möglich. Manuelle Sperrzeiten gelten zusätzlich.</p>';
	if (count((array) ($calendarDiagnostics['conflicts'] ?? array()))) {
		echo '<div class="alert alert-warning"><strong>Bereits vorhandene Überschneidungen:</strong><ul>';
		foreach ((array) $calendarDiagnostics['conflicts'] as $conflict) {
			echo '<li>Wettbewerbsspiel #' . (int) $conflict['first_match_id']
				. ' und Freundschaftsspiel #' . (int) $conflict['second_match_id'] . ' liegen nur ' . (int) $conflict['distance_minutes'] . ' Minuten auseinander.</li>';
		}
		echo '</ul><p>Diese Diagnose verschiebt bestehende Spiele nicht automatisch. Neue Anfragen werden sofort verhindert.</p></div>';
	} else {
		echo '<div class="alert alert-success">Keine bestehende Freundschaftsspiel-Kollision im automatischen Schutzfenster gefunden.</div>';
	}
	echo '</div>';
}

if ($view === 'national') require __DIR__.'/../includes/competition-center-national.php';

if (in_array($view, array('national', 'calendar', 'venues'), true)) {
	echo '<div class="competition-card" id="cc-cup-settings"><form method="get"><input type="hidden" name="cycle" value="' . $ccCycle . '"><input type="hidden" name="site" value="competition-management"><input type="hidden" name="view" value="' . escapeOutput($view) . '">';
	echo '<label for="competition-country">Land auswählen</label><select id="competition-country" name="config_id" onchange="this.form.submit()">';
	foreach ($configs as $config) {
		$id = (int) ($config['id'] ?? 0);
		echo '<option value="' . $id . '"' . ($id === $selectedId ? ' selected' : '') . '>' . escapeOutput((string) ($config['country_name'] ?? $config['country_code'] ?? '')) . '</option>';
	}
	echo '</select></form></div>';
	if (count($selected)) {
		echo '<form method="post">' . $ccCsrfField . '<input type="hidden" name="config_id" value="' . $selectedId . '"><input type="hidden" name="save_competition_config" value="1">';
		echo '<div class="competition-card"><h2>' . escapeOutput((string) ($selected['country_name'] ?? 'Nationaler Pokal')) . '</h2>';
		echo '<div class="competition-grid">';
		echo '<div><label><input type="checkbox" name="active" value="1"' . ((int) ($selected['active'] ?? 0) === 1 ? ' checked' : '') . '> Wettbewerb aktiv</label></div>';
		echo '<div><label>Pokalname</label><input name="display_name" value="' . escapeOutput((string) ($selected['display_name'] ?? '')) . '"></div>';
		echo '<div><label>Hauptfeldgröße</label><select name="main_field_size">';
		foreach (array(0 => 'Automatisch', 8 => '8', 16 => '16', 32 => '32', 64 => '64', 128 => '128') as $size => $label) {
			echo '<option value="' . $size . '"' . ((int) ($selected['main_field_size'] ?? 0) === $size ? ' selected' : '') . '>' . $label . '</option>';
		}
		echo '</select></div>';
		echo '<div><label>Auslosung</label><select name="draw_mode"><option value="free"' . (($selected['draw_mode'] ?? '') === 'free' ? ' selected' : '') . '>Freie Auslosung</option><option value="seeded"' . (($selected['draw_mode'] ?? '') === 'seeded' ? ' selected' : '') . '>Gesetzte Töpfe</option></select></div>';
		echo '<div><label>Heimrecht unterklassiger Verein</label><select name="underdog_home_mode">';
		$homeModes = array('always' => 'Immer', 'early_rounds' => 'Frühe Runden', 'first_round' => 'Nur erste Runde', 'random' => 'Zufällig', 'disabled' => 'Deaktiviert');
		foreach ($homeModes as $key => $label) {
			echo '<option value="' . escapeOutput($key) . '"' . (($selected['underdog_home_mode'] ?? '') === $key ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
		}
		echo '</select></div>';
		echo '<div><label>Heimregel bis Runde</label><input type="number" min="0" max="20" name="underdog_home_until_round" value="' . (int) ($selected['underdog_home_until_round'] ?? 3) . '"></div>';
		echo '<div><label>Finalstadion-ID (0 = automatisch)</label><input type="number" min="0" name="final_stadium_id" value="' . (int) ($selected['final_stadium_id'] ?? 0) . '"></div>';
		echo '<div><label>Mindestabstand Pflichtspiele</label><input type="number" min="0" max="14" name="minimum_rest_days" value="' . (int) ($selected['minimum_rest_days'] ?? 2) . '"><span class="muted"> Tage</span></div>';
		echo '<div><label>Abstand zwischen Pokalrunden</label><input type="number" min="1" max="90" name="round_gap_days" value="' . (int) ($selected['round_gap_days'] ?? 14) . '"><span class="muted"> Tage</span></div>';
		echo '<p class="muted" style="grid-column:1/-1;margin:0;">Beim Erzeugen einer Saison setzt der Season Scheduler beide Abstände automatisch passend zur Spieltagspause. Beispiel: 3 Tage Spieltagspause ergeben 2 Tage Mindestabstand und 12 Tage zwischen Pokalrunden. Manuelle Werte gelten bis zum nächsten Scheduler-Lauf.</p>';
		echo '</div><p class="muted">Reserve- und Jugendvereine sind unabhängig von diesen Werten vom nationalen Pokal ausgeschlossen.</p>';
		echo '<button class="btn btn-primary" type="submit">Änderungen speichern</button></div></form>';
		if ($view === 'national') {
			$roundConfigs = CompetitionConfigurationService::getRoundConfigs($db, $selectedId);
			echo $roundFlash;
			echo '<div class="competition-card"><h2>Rundenregeln</h2>';
			if (!count($roundConfigs)) {
				echo '<p class="muted">Die Runden werden beim ersten Pokal-Abgleich automatisch aus der Teilnehmerzahl erzeugt. Danach bleiben alle hier gesetzten Regeln auch für neue Saisons erhalten.</p>';
				echo '<form method="post">' . $ccCsrfField . '<button class="btn btn-success" type="submit" name="reconcile_national_cups" value="1">Pokalrunden jetzt abgleichen</button></form>';
			} else {
				echo '<form method="post">' . $ccCsrfField . '<input type="hidden" name="config_id" value="' . $selectedId . '"><input type="hidden" name="save_round_config" value="1">';
				echo '<div style="overflow-x:auto"><table class="table"><thead><tr><th>Runde</th><th>Spiele</th><th>Verlängerung</th><th>Elfmeterschießen</th><th>Heimrecht</th><th>Neutral</th><th>Tag ab Start</th><th>Preisgeld</th></tr></thead><tbody>';
				foreach ($roundConfigs as $round) {
					$roundId = (int) ($round['id'] ?? 0);
					$prefix = 'rounds[' . $roundId . ']';
					echo '<tr><td><strong>' . escapeOutput((string) ($round['round_name'] ?? 'Runde')) . '</strong></td>';
					echo '<td><select name="' . $prefix . '[legs]"><option value="1"' . ((int) ($round['legs'] ?? 1) === 1 ? ' selected' : '') . '>Ein Spiel</option><option value="2"' . ((int) ($round['legs'] ?? 1) === 2 ? ' selected' : '') . '>Hin und Rück</option></select></td>';
					echo '<td><input type="checkbox" name="' . $prefix . '[extra_time]" value="1"' . ((int) ($round['extra_time'] ?? 0) === 1 ? ' checked' : '') . '></td>';
					echo '<td><input type="checkbox" name="' . $prefix . '[penalties]" value="1"' . ((int) ($round['penalties'] ?? 0) === 1 ? ' checked' : '') . '></td>';
					echo '<td><select name="' . $prefix . '[home_rule]">';
					foreach (array('configured' => 'Pokalregel', 'random' => 'Zufällig', 'underdog' => 'Unterklassig', 'neutral' => 'Neutral') as $homeKey => $homeLabel) {
						echo '<option value="' . $homeKey . '"' . (($round['home_rule'] ?? '') === $homeKey ? ' selected' : '') . '>' . $homeLabel . '</option>';
					}
					echo '</select></td>';
					echo '<td><input type="checkbox" name="' . $prefix . '[neutral_venue]" value="1"' . ((int) ($round['neutral_venue'] ?? 0) === 1 ? ' checked' : '') . '></td>';
					echo '<td><input type="number" min="0" max="730" name="' . $prefix . '[day_offset]" value="' . (int) ($round['day_offset'] ?? 0) . '"></td>';
					echo '<td>' . number_format((int) ($round['prize_amount'] ?? 0),0,',','.') . ' €</td></tr>';
				}
				echo '</tbody></table></div><button class="btn btn-primary" type="submit">Rundenregeln speichern</button></form>';
			}
			echo '</div>';
		}
	}
}

if ($view === 'diagnostics') {
	echo '<div class="cc-actions">'.$ccLink('rmd-data-quality','Datenqualität öffnen')
		.'<a class="cc-button cc-secondary" href="'.escapeOutput($ccUrl('readiness',$ccParams)).'">Befunde der Saisonbereitschaft</a></div>';
	echo '<div class="competition-card"><h2>Diagnose und Reparatur</h2>';
	echo '<p>Die Saison- und Wettbewerbsdiagnose ist der primäre Einstieg. Die bisherigen Einzelwerkzeuge bleiben für kontrollierte Altdaten-Reparaturen erreichbar.</p>';
	echo '<div class="competition-actions">';
	echo '<a class="btn btn-primary" href="index.php?site=season-game-diagnostics&amp;refresh=1">Erneut prüfen</a>';
	echo '<form method="post" style="display:inline">' . $ccCsrfField . '<button class="btn btn-success" type="submit" name="reconcile_national_cups" value="1">Nationale Pokale abgleichen</button></form>';
	echo '<a class="btn" href="index.php?site=cup-match-diagnostics">Pokal-Duplikate</a>';
	echo '<a class="btn" href="index.php?site=spiel-cup-schema-diagnostics">Cup-Schema</a>';
	echo '<a class="btn btn-warning" href="index.php?site=fix-cup-matches">Legacy-Reparaturwerkzeuge</a>';
	echo '</div><p class="muted">Der Abgleich ergänzt nur fehlende Strukturen und Paarungen. Bereits vorhandene Spiele werden nicht neu erzeugt.</p></div>';
}

echo '</div></div>';
