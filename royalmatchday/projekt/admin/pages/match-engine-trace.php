<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

$serviceFile = BASE_FOLDER . '/classes/services/MatchSimulationTraceService.class.php';
if (!class_exists('MatchSimulationTraceService', false) && is_file($serviceFile)) {
	require_once $serviceFile;
}

$flash = '';
$matchId = max(0, (int) ($_REQUEST['match_id'] ?? 0));
$adminId = isset($admin['id']) ? (int) $admin['id'] : 0;
$isPost = isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST';

if ($isPost && isset($_POST['trace_action']) && !$admin['r_demo']) {
	try {
		$action = (string) $_POST['trace_action'];
		if ($matchId < 1) {
			throw new InvalidArgumentException('Bitte eine gueltige Spiel-ID angeben.');
		}
		if ($action === 'resume_pause') {
			if (empty($_SESSION['trace_resume_token']) || !is_string($_POST['trace_resume_token'] ?? null)
				|| !hash_equals($_SESSION['trace_resume_token'], $_POST['trace_resume_token'])) throw new RuntimeException('Formular abgelaufen. Seite neu laden.');
			if (!MatchSimulationTraceService::schemaAvailable($db)) throw new RuntimeException('Zuerst die angezeigte Datenbank-Migration ausführen.');
			MatchSimulationTraceService::resumeEmergencyPause();
			MatchSimulationTraceService::enable($db, $matchId, $adminId);
			$flash = createSuccessMessage('Match-Engine-Trace', 'Globale Diagnosepause aufgehoben; Trace für Spiel #' . $matchId . ' aktiviert. Vergangene Entscheidungen werden nicht nachträglich rekonstruiert.');
		} elseif ($action === 'enable') {
			$pauseReason = MatchSimulationTraceService::suspensionReason($db);
			if ($pauseReason !== null) throw new RuntimeException($pauseReason);
			MatchSimulationTraceService::enable($db, $matchId, $adminId);
			$flash = createSuccessMessage('Match-Engine-Trace', 'Trace fuer Spiel #' . $matchId . ' aktiviert.');
		} elseif ($action === 'disable') {
			MatchSimulationTraceService::disable($db, $matchId);
			$flash = createSuccessMessage('Match-Engine-Trace', 'Trace fuer Spiel #' . $matchId . ' deaktiviert.');
		} elseif ($action === 'clear') {
			MatchSimulationTraceService::clear($db, $matchId);
			$flash = createSuccessMessage('Match-Engine-Trace', 'Trace-Zeilen fuer Spiel #' . $matchId . ' geloescht.');
		}
	} catch (Throwable $e) {
		$flash = createErrorMessage(getMessage('alert_error_title'), $e->getMessage(), true);
	}
}

$schemaReady = class_exists('MatchSimulationTraceService', false)
	&& MatchSimulationTraceService::schemaAvailable($db);
$audit = class_exists('MatchSimulationTraceService', false)
	? MatchSimulationTraceService::featureAudit($db)
	: array();
$retentionHours = (int)(MatchSimulationTraceService::RETENTION_SECONDS / 3600);
if($matchId>0 && !empty($admin['r_admin']) && empty($admin['r_demo']))
    echo '<p><a class="btn" href="match-worker-export.php?match_id='.$matchId.'">Worker-Laufzeitdiagnose herunterladen</a></p>';

echo '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">';
echo '<div><h1>Match-Engine Live-Trace</h1>';
echo '<p class="muted">Diagnosetraces der Profispiele. Jugend und Reserve werden ohne Engine-Trace simuliert.</p></div>';
echo '<a class="btn" href="?site=simulationtest">Simulation Test</a></div>';
echo $flash;

$tracePauseReason = MatchSimulationTraceService::suspensionReason($db);
if ($tracePauseReason !== null) {
	echo '<div class="alert alert-warning">' . htmlspecialchars($tracePauseReason, ENT_QUOTES, 'UTF-8') . '</div>';
	if (!$admin['r_demo'] && $schemaReady && $matchId > 0) {
		if (empty($_SESSION['trace_resume_token'])) $_SESSION['trace_resume_token'] = bin2hex(random_bytes(24));
		echo '<form method="post"><input type="hidden" name="match_id" value="' . $matchId . '"><input type="hidden" name="trace_action" value="resume_pause">';
		echo '<input type="hidden" name="trace_resume_token" value="' . htmlspecialchars($_SESSION['trace_resume_token'], ENT_QUOTES, 'UTF-8') . '">';
		echo '<button class="btn btn-warning" type="submit">Globale Diagnosepause aufheben und Trace dieses Spiels aktivieren</button></form>';
	}
}

if (!$schemaReady) {
	echo '<div class="alert alert-warning"><strong>Migration erforderlich:</strong> '
		. '<code>202608080004</code> im Bereich Datenbank-Migrationen ausfuehren.</div>';
}

$okCount = 0;
$errorCount = 0;
$warningCount = 0;
foreach ($audit as $row) {
	if ($row['status'] === 'ok') $okCount++;
	elseif ($row['status'] === 'warning') $warningCount++;
	else $errorCount++;
}
echo '<div class="row" style="margin-bottom:16px">';
echo '<div class="col-md-3 col-sm-6"><div class="alert alert-success" style="text-align:center"><strong style="font-size:24px">' . $okCount . '</strong><br>Feature-Pfade OK</div></div>';
echo '<div class="col-md-3 col-sm-6"><div class="alert alert-' . ($errorCount ? 'danger' : 'success') . '" style="text-align:center"><strong style="font-size:24px">' . $errorCount . '</strong><br>Handlungsbedarf</div></div>';
echo '<div class="col-md-3 col-sm-6"><div class="alert alert-warning" style="text-align:center"><strong style="font-size:24px">' . $warningCount . '</strong><br>Teilweise</div></div>';
echo '<div class="col-md-3 col-sm-6"><div class="alert alert-info" style="text-align:center"><strong style="font-size:24px">' . $retentionHours . '</strong><br>Stunden nach Spielende</div></div>';
echo '</div>';

echo '<div class="panel panel-default"><div class="panel-heading"><strong>Spiel auswaehlen</strong></div><div class="panel-body">';
echo '<form method="get" class="form-inline" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">';
echo '<input type="hidden" name="site" value="match-engine-trace">';
echo '<label>Spiel-ID<br><input type="number" min="1" name="match_id" value="' . ($matchId ?: '') . '" style="width:130px"></label>';
echo '<button class="btn btn-primary" type="submit">Trace anzeigen</button></form>';
if($matchId>0 && !empty($admin['r_admin']) && empty($admin['r_demo']) && StandardMatchEventLedgerService::isAvailable($db)) {
    $eventCount=$db->connection->query('SELECT COUNT(*) AS n FROM standard_match_event WHERE match_id='.$matchId)->fetch_assoc()['n'];
    if($eventCount>0)echo '<p style="margin-top:14px"><a class="btn btn-primary" href="match-event-export.php?match_id='.$matchId.'">Spielereignisse und Liveticker herunterladen</a> '.(int)$eventCount.' gespeicherte Ereignisse. Der Download ist auch ohne zusätzlichen Diagnose-Trace verfügbar.</p>';
}

if ($schemaReady && $matchId > 0 && MatchSimulationTraceService::seniorMatch($db,$matchId)) {
	$active = MatchSimulationTraceService::isMatchEnabled($db, $matchId);
	echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">';
	if (!$admin['r_demo']) {
		echo '<form method="post"><input type="hidden" name="match_id" value="' . $matchId . '"><input type="hidden" name="trace_action" value="' . ($active ? 'disable' : 'enable') . '">';
		echo '<button class="btn btn-' . ($active ? 'warning' : 'success') . '" type="submit">' . ($active ? 'Trace deaktivieren' : 'Trace aktivieren') . '</button></form>';
		echo '<form method="post" onsubmit="return confirm(\'Trace-Zeilen dieses Spiels wirklich loeschen?\')"><input type="hidden" name="match_id" value="' . $matchId . '"><input type="hidden" name="trace_action" value="clear">';
		echo '<button class="btn btn-danger" type="submit">Trace leeren</button></form>';
	}
	echo '<span class="label label-' . ($active ? 'success' : 'default') . '" style="padding:8px 12px">' . ($active ? 'AUTOMATISCH AKTIV' : 'FUER DIESES SPIEL DEAKTIVIERT') . '</span></div>';
}
echo '</div></div>';

echo '<h2>Feature-Matrix</h2>';
echo '<table class="table table-striped table-bordered"><thead><tr><th>Bereich</th><th>Status</th><th>Nachweis</th><th>Patch-Hinweis</th></tr></thead><tbody>';
foreach ($audit as $row) {
	$ok = $row['status'] === 'ok';
	$warning = $row['status'] === 'warning';
	echo '<tr><td><strong>' . escapeOutput($row['feature']) . '</strong></td>';
	echo '<td><span class="label label-' . ($ok ? 'success' : ($warning ? 'warning' : 'important')) . '">' . ($ok ? 'OK' : ($warning ? 'TEILWEISE' : 'FEHLT')) . '</span></td>';
	echo '<td>' . escapeOutput($row['evidence']) . '</td>';
	echo '<td>' . escapeOutput($row['patch_hint']) . '</td></tr>';
}
echo '</tbody></table>';

if ($schemaReady && $matchId > 0) {
	$trace = MatchSimulationTraceService::loadTrace($db, $matchId, 6000);
	if (MatchSimulationTraceService::previewWasLimited()) {
		echo '<div class="alert alert-info">Speicherschonende Vorschau: grosse Rohdaten werden hier ausgelassen. Die gespeicherten DB-Daten und der Export bleiben vollstaendig.</div>';
	}
	$counts = array('triggered' => 0, 'replaced' => 0, 'fallback' => 0, 'suppressed' => 0, 'error' => 0, 'info' => 0, 'warning' => 0);
	$categoryCounts = array();
	$messageIds = array();
	foreach ($trace as $row) {
		$key = isset($counts[$row['status_key']]) ? $row['status_key'] : 'info';
		$counts[$key]++;
		$isV1Ticker = ((string) $row['feature_key'] === 'ticker' && (string) $row['decision_key'] === 'text_selection'
				&& strlen((string) $row['resolved_key']));
		$isV2Ticker = ((string) $row['feature_key'] === 'ticker_v2' && (string) $row['decision_key'] === 'output'
				&& (string) $row['status_key'] === 'triggered' && !empty($row['payload']['output']['category']));
		if ($isV1Ticker) {
			$category = (string) $row['resolved_key'];
			$categoryCounts[$category] = isset($categoryCounts[$category]) ? $categoryCounts[$category] + 1 : 1;
			$messageId = (int) ($row['payload']['message_id'] ?? 0);
			if ($messageId > 0) $messageIds[$messageId] = true;
		} elseif ($isV2Ticker) {
			$category = (string) $row['payload']['output']['category'];
			$categoryCounts[$category] = isset($categoryCounts[$category]) ? $categoryCounts[$category] + 1 : 1;
			$messageId = (int) ($row['payload']['output']['message_id'] ?? 0);
			if ($messageId > 0) $messageIds[$messageId] = true;
		}
	}

	$tacticalData = null;
	foreach ($trace as $row) {
		if ((string) ($row['feature_key'] ?? '') === 'tactics' && (string) ($row['decision_key'] ?? '') === 'tactical_matchup' && is_array($row['payload'] ?? null)) {
			$tacticalData = $row['payload'];
			break;
		}
		if (isset($row['payload']['tactics']) && is_array($row['payload']['tactics'])) {
			$tacticalData = $row['payload']['tactics'];
			break;
		}
	}
	if ($tacticalData && isset($tacticalData['home'], $tacticalData['guest'])) {
		$homeT = (array) $tacticalData['home'];
		$guestT = (array) $tacticalData['guest'];
		$matchupT = (array) ($tacticalData['matchup'] ?? array());
		$diagnosticsT = (array) ($tacticalData['diagnostics'] ?? array());

		echo '<div class="panel panel-primary" style="margin-top:20px">';
		echo '<div class="panel-heading"><h3 class="panel-title" style="font-weight:bold;font-size:16px;">Taktik- &amp; Formations-Diagnose (Matchup, Anweisungen &amp; Konflikte)</h3></div>';
		echo '<div class="panel-body">';

		// Team comparison cards
		echo '<div class="row">';
		echo '<div class="col-md-6 col-sm-12">';
		echo '<div class="well well-sm" style="background:#fdfdfd;border-left:4px solid #337ab7">';
		echo '<h4 style="margin-top:0"><strong>' . escapeOutput($homeT['name'] ?? 'Heim') . '</strong> <span class="label label-primary">Heim</span></h4>';
		echo '<p><strong>Formation:</strong> ' . escapeOutput($homeT['preset_label'] ?? $homeT['preset'] ?? 'Standard') . ' <code>' . escapeOutput($homeT['setup'] ?? '') . '</code></p>';
		if (!empty($homeT['ratings'])) {
			echo '<p style="margin-bottom:8px"><strong>Profil:</strong> ';
			echo '<span class="label label-info">Off: ' . (int) ($homeT['ratings']['offense'] ?? 0) . '/10</span> ';
			echo '<span class="label label-info">Def: ' . (int) ($homeT['ratings']['defense'] ?? 0) . '/10</span> ';
			echo '<span class="label label-info">Ctrl: ' . (int) ($homeT['ratings']['control'] ?? 0) . '/10</span> ';
			echo '<span class="label label-info">Risk: ' . (int) ($homeT['ratings']['risk'] ?? 0) . '/10</span>';
			echo '</p>';
		}
		echo '<p><strong>Taktik:</strong> Def: <code>' . escapeOutput($homeT['tactic_def'] ?? '') . '</code> | Mid: <code>' . escapeOutput($homeT['tactic_mid'] ?? '') . '</code> | Att: <code>' . escapeOutput($homeT['tactic_att'] ?? '') . '</code><br>';
		echo '<strong>Pressing:</strong> ' . implode('/', (array) ($homeT['pressing'] ?? array()));
		if (!empty($homeT['tactics_v2'])) {
			$v2 = (array) $homeT['tactics_v2'];
			echo '<br><strong>Tactics V2:</strong> Mentalitaet: <code>' . escapeOutput($v2['mentality'] ?? 'balanced') . '</code>, Tempo: <code>' . escapeOutput($v2['tempo'] ?? 'normal') . '</code>, Kette: <code>' . escapeOutput($v2['defensive_line'] ?? 'normal') . '</code>, Pressinghoehe: <code>' . escapeOutput($v2['press_height'] ?? 'mid') . '</code>';
		}
		echo '</p></div></div>';

		echo '<div class="col-md-6 col-sm-12">';
		echo '<div class="well well-sm" style="background:#fdfdfd;border-left:4px solid #5cb85c">';
		echo '<h4 style="margin-top:0"><strong>' . escapeOutput($guestT['name'] ?? 'Gast') . '</strong> <span class="label label-success">Gast</span></h4>';
		echo '<p><strong>Formation:</strong> ' . escapeOutput($guestT['preset_label'] ?? $guestT['preset'] ?? 'Standard') . ' <code>' . escapeOutput($guestT['setup'] ?? '') . '</code></p>';
		if (!empty($guestT['ratings'])) {
			echo '<p style="margin-bottom:8px"><strong>Profil:</strong> ';
			echo '<span class="label label-info">Off: ' . (int) ($guestT['ratings']['offense'] ?? 0) . '/10</span> ';
			echo '<span class="label label-info">Def: ' . (int) ($guestT['ratings']['defense'] ?? 0) . '/10</span> ';
			echo '<span class="label label-info">Ctrl: ' . (int) ($guestT['ratings']['control'] ?? 0) . '/10</span> ';
			echo '<span class="label label-info">Risk: ' . (int) ($guestT['ratings']['risk'] ?? 0) . '/10</span>';
			echo '</p>';
		}
		echo '<p><strong>Taktik:</strong> Def: <code>' . escapeOutput($guestT['tactic_def'] ?? '') . '</code> | Mid: <code>' . escapeOutput($guestT['tactic_mid'] ?? '') . '</code> | Att: <code>' . escapeOutput($guestT['tactic_att'] ?? '') . '</code><br>';
		echo '<strong>Pressing:</strong> ' . implode('/', (array) ($guestT['pressing'] ?? array()));
		if (!empty($guestT['tactics_v2'])) {
			$v2 = (array) $guestT['tactics_v2'];
			echo '<br><strong>Tactics V2:</strong> Mentalitaet: <code>' . escapeOutput($v2['mentality'] ?? 'balanced') . '</code>, Tempo: <code>' . escapeOutput($v2['tempo'] ?? 'normal') . '</code>, Kette: <code>' . escapeOutput($v2['defensive_line'] ?? 'normal') . '</code>, Pressinghoehe: <code>' . escapeOutput($v2['press_height'] ?? 'mid') . '</code>';
		}
		echo '</p></div></div>';
		echo '</div>'; // row

		// Matchup Clashes
		echo '<div style="margin-bottom:14px">';
		echo '<h4><strong>Matchup-Kräfteverhältnis (Clash-Matrix)</strong></h4>';
		echo '<div style="display:flex;gap:10px;flex-wrap:wrap">';
		$modHome = (int) ($matchupT['formation_modifier_home'] ?? 0);
		$modGuest = (int) ($matchupT['formation_modifier_guest'] ?? 0);
		echo '<div class="alert alert-' . ($modHome >= 0 ? 'success' : 'warning') . '" style="padding:8px 12px;margin-bottom:0"><strong>Formationsvorteil Heim:</strong> ' . sprintf('%+d%%', $modHome) . '</div>';
		echo '<div class="alert alert-' . ($modGuest >= 0 ? 'success' : 'warning') . '" style="padding:8px 12px;margin-bottom:0"><strong>Formationsvorteil Gast:</strong> ' . sprintf('%+d%%', $modGuest) . '</div>';
		$midDelta = (int) ($matchupT['midfield_delta'] ?? 0);
		echo '<div class="alert alert-' . ($midDelta === 0 ? 'info' : ($midDelta > 0 ? 'success' : 'warning')) . '" style="padding:8px 12px;margin-bottom:0"><strong>Mittelfeld-Verhältnis:</strong> ' . sprintf('%+d Spieler (Heim)', $midDelta) . '</div>';
		$wingH = (int) ($matchupT['wing_clash_home'] ?? 0);
		$wingG = (int) ($matchupT['wing_clash_guest'] ?? 0);
		echo '<div class="alert alert-info" style="padding:8px 12px;margin-bottom:0"><strong>Fluegel-Balance:</strong> Heim-Drang vs Gast ' . sprintf('%+d', $wingH) . ' | Gast-Drang vs Heim ' . sprintf('%+d', $wingG) . '</div>';
		$boxH = (int) ($matchupT['box_clash_home'] ?? 0);
		$boxG = (int) ($matchupT['box_clash_guest'] ?? 0);
		echo '<div class="alert alert-info" style="padding:8px 12px;margin-bottom:0"><strong>Strafraum vs Restabsicherung:</strong> Heim ' . sprintf('%+d', $boxH) . ' | Gast ' . sprintf('%+d', $boxG) . '</div>';
		echo '</div></div>';

		// Automated Diagnostics & Conflicts
		if (!empty($diagnosticsT)) {
			echo '<h4><strong>Automatische Taktik-Warnungen &amp; Synergien</strong></h4>';
			foreach ($diagnosticsT as $diag) {
				$type = (string) ($diag['type'] ?? 'info');
				$alertClass = ($type === 'conflict' || $type === 'error') ? 'danger' : (($type === 'warning') ? 'warning' : 'success');
				echo '<div class="alert alert-' . $alertClass . '" style="padding:10px 14px;margin-bottom:8px">';
				echo '<strong>[' . strtoupper(escapeOutput($type)) . '] ' . escapeOutput($diag['title'] ?? '') . ':</strong> ' . escapeOutput($diag['message'] ?? '');
				echo '</div>';
			}
		}

		// Player instructions details table
		$homePlayers = (array) ($homeT['players'] ?? array());
		$guestPlayers = (array) ($guestT['players'] ?? array());
		if (count($homePlayers) || count($guestPlayers)) {
			echo '<details style="margin-top:12px"><summary style="cursor:pointer;font-weight:bold;padding:6px 0">Spieler-Rollen &amp; individuelle Anweisungen anzeigen (' . (count($homePlayers) + count($guestPlayers)) . ' Spieler)</summary>';
			echo '<div style="margin-top:10px">';
			echo '<div class="row">';
			foreach (array(array('name' => $homeT['name'] ?? 'Heim', 'players' => $homePlayers, 'badge' => 'primary'), array('name' => $guestT['name'] ?? 'Gast', 'players' => $guestPlayers, 'badge' => 'success')) as $col) {
				echo '<div class="col-md-6 col-sm-12">';
				echo '<h5><span class="label label-' . $col['badge'] . '">' . escapeOutput($col['name']) . '</span> Startspieler &amp; Anweisungen</h5>';
				echo '<table class="table table-condensed table-striped table-bordered" style="font-size:12px"><thead><tr><th>Spieler</th><th>Pos</th><th>Rolle / Duty</th><th>Anweisungen</th></tr></thead><tbody>';
				foreach ($col['players'] as $p) {
					$instrParts = array();
					foreach ((array) ($p['instructions'] ?? array()) as $ik => $iv) {
						if ($iv !== 'normal' && $iv !== 'situational' && $iv !== 'balanced') {
							$instrParts[] = '<code>' . escapeOutput($ik . ': ' . $iv) . '</code>';
						}
					}
					$instrStr = count($instrParts) ? implode(' ', $instrParts) : '<span class="muted">Standard</span>';
					$roleDuty = (!empty($p['role']) || !empty($p['duty'])) ? (escapeOutput($p['role'] . ' (' . $p['duty'] . ')')) : '<span class="muted">-</span>';
					echo '<tr><td><strong>' . escapeOutput($p['name']) . '</strong></td><td><span class="badge">' . escapeOutput($p['main_position'] ?: $p['position']) . '</span></td><td>' . $roleDuty . '</td><td>' . $instrStr . '</td></tr>';
				}
				echo '</tbody></table></div>';
			}
			echo '</div></div></details>';
		}

		echo '</div></div>';
	}

	// Comprehensive Simulation, Tactics & Ticker Quality Diagnostics
	$diagV2Total = 0;
	$diagV2LibraryUsed = 0;
	$diagV2Fallback = 0;
	$diagSelDiag = array('families' => 0, 'family_rejected' => 0, 'role_rejected' => 0, 'hard_rejected' => 0, 'contract_rejected' => 0, 'placeholder_rejected' => 0, 'repeat_rejected' => 0);
	$diagFailureReasons = array();
	$diagNoLibByEvent = array();
	$diagErrors = array();
	$diagRefAttached = null;
	$diagWeather = '';
	$diagTacticsWeightTraces = 0;
	foreach ($trace as $row) {
		$sk = (string) ($row['status_key'] ?? '');
		if ($sk === 'error') {
			$diagErrors[] = (int) ($row['minute'] ?? 0) . '\' [' . (string) ($row['feature_key'] ?? '') . '/' . (string) ($row['decision_key'] ?? '') . '] ' . (string) ($row['reason_text'] ?? '');
		}
		if ((string) ($row['feature_key'] ?? '') === 'tactics' && (string) ($row['decision_key'] ?? '') === 'action_weights') {
			$diagTacticsWeightTraces++;
		}
		if ($diagRefAttached === null && isset($row['payload']['referee_attached'])) {
			$diagRefAttached = (bool) $row['payload']['referee_attached'];
		}
		if ($diagWeather === '' && !empty($row['payload']['weather']['type'])) {
			$diagWeather = (string) $row['payload']['weather']['type'] . ' (' . (int) ($row['payload']['weather']['temp_c'] ?? 0) . '°C)';
		}
		if ((string) ($row['feature_key'] ?? '') === 'ticker_v2' && (string) ($row['decision_key'] ?? '') === 'output' && $sk === 'triggered') {
			$diagV2Total++;
			$out = (array) ($row['payload']['output'] ?? array());
			$src = (string) ($out['commentary_source'] ?? '');
			$libUsed = !empty($out['library_text_used']) || $src === 'database' || $src === 'v21_sequence_with_verified_library';
			if ($libUsed) {
				$diagV2LibraryUsed++;
			} else {
				$diagV2Fallback++;
				$et = (string) ($out['event_type'] ?? $row['requested_key'] ?? 'unknown');
				if ($et === '') $et = 'unknown';
				if ($et !== 'match_boundary') {
					$diagNoLibByEvent[$et] = ($diagNoLibByEvent[$et] ?? 0) + 1;
				}
			}
			$sd = (array) ($out['selection_diagnostics'] ?? $row['payload']['selection_diagnostics'] ?? array());
			foreach ($diagSelDiag as $sdk => $sdv) {
				$diagSelDiag[$sdk] += (int) ($sd[$sdk] ?? 0);
			}
			foreach ((array) ($out['selection_failures'] ?? $row['payload']['selection_failures'] ?? array()) as $fk => $fc) {
				$diagFailureReasons[$fk] = ($diagFailureReasons[$fk] ?? 0) + (int) $fc;
			}
		}
	}

	// Runtime verification from StandardMatchEventLedgerService
	$ledgerEvents = class_exists('StandardMatchEventLedgerService') ? StandardMatchEventLedgerService::loadEvents($db, $matchId, 5000, false) : array();
    $ledgerCount=count($ledgerEvents);
    require_once BASE_FOLDER.'/classes/services/MatchTraceFacts.class.php';
    $shotFacts=MatchTraceFacts::shots($ledgerEvents);
    $formatCounts=static function(array $counts): string {
        $parts=[];
        foreach ($counts as $label=>$count) $parts[]=$label.' '.$count;
        return implode(' · ',$parts);
    };
    $tacticsPassModCount=0;
    $tacticsTackleModCount=0;
    $shotCount=array_sum(array_column($shotFacts['teams'],'attempts'));
    $goalCount=array_sum(array_column($shotFacts['teams'],'goals'));
	$cardCount = 0;
	$injuryCount = 0;
	$subMarks = array();
	$diagSubs = array();
	$diagTacticChanges = array();
	foreach ($ledgerEvents as $lev) {
		$let = (string) ($lev['event_type'] ?? '');
		$lout = (string) ($lev['outcome'] ?? '');
        $lflags=(array)($lev['flags']??[]);
		if (in_array($let, array('yellow_card', 'yellow_red_card', 'red_card'), true)) $cardCount++;
		if ($let === 'injury') $injuryCount++;
		if ($let === 'substitution') {
			$subInName = (string) ($lev['roles']['sub_in']['name'] ?? $lev['sub_in']['name'] ?? $lflags['sub_in']['name'] ?? '');
			$subOutName = (string) ($lev['roles']['sub_out']['name'] ?? $lev['sub_out']['name'] ?? $lflags['sub_out']['name'] ?? '');
			$subMark = $lev['sub_out']['mark'] ?? $lflags['sub_out']['mark'] ?? null;
			if ($subMark !== null) {
				$subMarks[] = (float) $subMark;
			}
			$diagSubs[] = array(
				'minute' => (int) ($lev['minute'] ?? 0),
				'team_id' => (int) ($lev['team_id'] ?? 0),
				'in' => $subInName,
				'out' => $subOutName,
				'mark' => $subMark,
				'reason' => (string) ($lflags['substitution_reason'] ?? $lout ?: 'taktisch'),
			);
		}
		if ($let === 'tactical_change') {
			$tc = (array) ($lflags['tactical_change'] ?? array());
			$diagTacticChanges[] = array(
				'minute' => (int) ($lev['minute'] ?? 0),
				'team_id' => (int) ($lev['team_id'] ?? 0),
				'fields' => (array) ($tc['changed_fields'] ?? array()),
				'before' => (array) ($tc['before'] ?? array()),
				'after' => (array) ($tc['after'] ?? array()),
			);
		}
		$targetOpts = $lflags['target_selection']['options'] ?? $lev['target_selection']['options'] ?? null;
		if (!empty($targetOpts) && is_array($targetOpts)) {
			foreach ($targetOpts as $opt) {
				if (isset($opt['tactics_v2_adjustment']) && abs((float) $opt['tactics_v2_adjustment']) > 0.001) {
					$tacticsPassModCount++;
					break;
				}
			}
		}
		$tv2Factor = $lflags['sliding_tackle_resolution']['tactics_v2_factor'] ?? $lflags['selection']['tactics_v2_factor'] ?? $lflags['tactics_v2_factor'] ?? $lev['selection']['tactics_v2_factor'] ?? $lev['tactics_v2_factor'] ?? null;
		if ($tv2Factor !== null && abs((float) $tv2Factor - 1.0) > 0.001) {
			$tacticsTackleModCount++;
		}
	}

	echo '<div class="panel panel-info" style="margin-top:20px">';
	echo '<div class="panel-heading"><h3 class="panel-title" style="font-weight:bold;font-size:16px;">Simulations-, Taktik- &amp; Text-Qualitäts-Diagnose (Spiel #' . $matchId . ')</h3></div>';
	echo '<div class="panel-body">';
	echo '<table class="table table-condensed table-bordered" style="margin-bottom:12px"><thead><tr><th style="width:220px">Prüfpunkt</th><th style="width:110px">Status</th><th>Befund</th></tr></thead><tbody>';

	// 1. Tactics V2 & Roles check
	$rolesAssigned = 0;
	$rolesTotal = 0;
	$distinctRoleKeys = array();
	$customInstrPlayers = 0;
	$v2HomeOk = !empty($tacticalData['home']['tactics_v2']);
	$v2GuestOk = !empty($tacticalData['guest']['tactics_v2']);
	if ($tacticalData) {
		foreach (array_merge((array) ($tacticalData['home']['players'] ?? array()), (array) ($tacticalData['guest']['players'] ?? array())) as $tp) {
			$rolesTotal++;
			if (!empty($tp['role']) && !empty($tp['duty'])) {
				$rolesAssigned++;
				$distinctRoleKeys[(string) $tp['role'] . ':' . (string) $tp['duty']] = true;
			}
			if (!empty($tp['instructions']) && is_array($tp['instructions'])) {
				$customInstrPlayers++;
			}
		}
	}
	$rolesStatus = ($v2HomeOk && $v2GuestOk && $rolesTotal > 0 && $rolesAssigned === $rolesTotal) ? 'success' : ($rolesAssigned > 0 ? 'warning' : 'danger');
	$rolesBadge = $rolesStatus === 'success' ? 'OK' : ($rolesStatus === 'warning' ? 'TEILWEISE' : 'FEHLT');
	echo '<tr><td><strong>Tactics V2 &amp; Spielerrollen</strong></td><td><span class="label label-' . $rolesStatus . '">' . $rolesBadge . '</span></td><td>';
	echo 'Heim Tactics V2: <code>' . ($v2HomeOk ? 'AKTIV' : 'NULL (Standard)') . '</code> | Gast Tactics V2: <code>' . ($v2GuestOk ? 'AKTIV' : 'NULL (Standard)') . '</code> | Rollen zugewiesen: <strong>' . $rolesAssigned . '/' . $rolesTotal . '</strong> (' . count($distinctRoleKeys) . ' versch. Rollen-Kombis, ' . $customInstrPlayers . ' Spieler mit Anweisungen)';
	echo '</td></tr>';

	// 1b. Runtime Tactics & Instructions Execution check
	$runtimeTacticsActive = ($tacticsPassModCount > 0 || $tacticsTackleModCount > 0 || $diagTacticsWeightTraces > 0);
	$runtimeStatus = $ledgerCount === 0 ? 'default' : ($runtimeTacticsActive ? 'success' : 'warning');
	$runtimeBadge = $ledgerCount === 0 ? 'KEIN LEDGER' : ($runtimeTacticsActive ? 'GREIFT' : 'PASSIV');
	$markSpreadStr = count($subMarks) > 0 ? (number_format(min($subMarks), 2, ',', '') . '–' . number_format(max($subMarks), 2, ',', '')) : 'keine Auswechslungs-Noten';
	echo '<tr><td><strong>Wirkungs-Nachweis (90 Min)</strong></td><td><span class="label label-' . $runtimeStatus . '">' . $runtimeBadge . '</span></td><td>';
	echo 'Ledger-Events: <strong>' . $ledgerCount . '</strong> | Pass-Modifikationen (Rollen/Anw.): <strong>' . $tacticsPassModCount . 'x</strong> | Zweikampf-Modifikationen: <strong>' . $tacticsTackleModCount . 'x</strong> | Noten-Spanne (Ausw.): <strong>' . $markSpreadStr . '</strong> | Abschlüsse: <strong>' . $shotCount . '</strong>, Tore: <strong>' . $goalCount . '</strong>, Karten: <strong>' . $cardCount . '</strong>, Verl.: <strong>' . $injuryCount . '</strong>';
	echo '</td></tr>';

	// 2. Formation & Matchup Impact check
	$hLabel = (string) ($tacticalData['home']['preset_label'] ?? '');
	$gLabel = (string) ($tacticalData['guest']['preset_label'] ?? '');
	$formOk = ($hLabel !== '' && stripos($hLabel, 'Unbekannte') === false && $gLabel !== '' && stripos($gLabel, 'Unbekannte') === false);
	$mHomeMod = isset($tacticalData['matchup']['formation_modifier_home']) ? round((float) $tacticalData['matchup']['formation_modifier_home'], 1) : 0;
	$mGuestMod = isset($tacticalData['matchup']['formation_modifier_guest']) ? round((float) $tacticalData['matchup']['formation_modifier_guest'], 1) : 0;
	echo '<tr><td><strong>Formationen &amp; Matchup</strong></td><td><span class="label label-' . ($formOk ? 'success' : 'warning') . '">' . ($formOk ? 'OK' : 'PRÜFEN') . '</span></td><td>';
	echo 'Heim: <strong>' . escapeOutput($hLabel ?: '-') . '</strong> (Matchup: ' . ($mHomeMod >= 0 ? '+' : '') . $mHomeMod . '%) | Gast: <strong>' . escapeOutput($gLabel ?: '-') . '</strong> (Matchup: ' . ($mGuestMod >= 0 ? '+' : '') . $mGuestMod . '%)';
	echo '</td></tr>';

    $homeTeamId=(int)($tacticalData['home']['team_id']??0);
    $guestTeamId=(int)($tacticalData['guest']['team_id']??0);
    $homeShotFacts=$shotFacts['teams'][$homeTeamId]??[];
    $guestShotFacts=$shotFacts['teams'][$guestTeamId]??[];
    $hShots=$homeShotFacts['attempts']??0;
    $gShots=$guestShotFacts['attempts']??0;
    $hGoals=$homeShotFacts['goals']??0;
    $gGoals=$guestShotFacts['goals']??0;
    $hSaved=$homeShotFacts['stopped']??0;
    $gSaved=$guestShotFacts['stopped']??0;
	$hAvgStr = null; $gAvgStr = null;
	if ($homeTeamId > 0 && $guestTeamId > 0 && isset($db->connection)) {
		$qStr = @$db->connection->query('SELECT M.team_id, AVG(P.w_staerke) AS avg_str FROM spiel_berechnung M INNER JOIN spieler P ON P.id=M.spieler_id WHERE M.spiel_id=' . (int) $matchId . ' AND (M.minuten_gespielt > 0 OR M.feld=\'1\') GROUP BY M.team_id');
		if ($qStr) {
			while ($sr = $qStr->fetch_assoc()) {
				if ((int) $sr['team_id'] === $homeTeamId) $hAvgStr = round((float) $sr['avg_str'], 1);
				elseif ((int) $sr['team_id'] === $guestTeamId) $gAvgStr = round((float) $sr['avg_str'], 1);
			}
			$qStr->free();
		}
	}
    $whyParts=[];
    if ($hAvgStr!==null && $gAvgStr!==null) {
        $whyParts[]='Aktuelle Stärke der eingesetzten Spieler Ø · Heim <strong>'.$hAvgStr.'</strong> vs. Gast <strong>'.$gAvgStr.'</strong>';
    }
    $whyParts[]='Schüsse <strong>'.$hShots.':'.$gShots.'</strong> · Tore <strong>'.$hGoals.':'.$gGoals.'</strong> · Paraden <strong>'.$gSaved.':'.$hSaved.'</strong>';
    echo '<tr><td><strong>Abschlüsse und Ergebnis</strong></td><td><span class="label label-info">EREIGNISJOURNAL</span></td><td>';
    echo $ledgerCount?implode(' | ',$whyParts):'Für dieses Spiel sind keine Engine-Ereignisse verfügbar.';
    if ($shotCount) {
        echo '<br><small>Abschlusszonen · '.escapeOutput($formatCounts($shotFacts['zones']))
            .'<br>Entfernung zum Tor · '.escapeOutput($formatCounts($shotFacts['distances'])).'</small>';
    }
    echo '</td></tr>';

	// 3. Referee & Weather
	$refOk = ($diagRefAttached === true);
	echo '<tr><td><strong>Schiedsrichter &amp; Wetter</strong></td><td><span class="label label-' . ($refOk ? 'success' : 'warning') . '">' . ($refOk ? 'OK' : 'NEUTRAL') . '</span></td><td>';
	echo 'Schiedsrichterprofil: <code>' . ($refOk ? 'ANGEBUNDEN' : 'FEHLT / NEUTRAL') . '</code> | Wetter: <code>' . escapeOutput($diagWeather ?: 'unbekannt') . '</code>';
	echo '</td></tr>';

	// 4. DB-Texte & Kategorien
	$libPct = $diagV2Total > 0 ? (int) round(100 * $diagV2LibraryUsed / $diagV2Total) : 0;
	$libStatus = $diagV2LibraryUsed > 0 ? ($libPct >= 35 ? 'success' : 'warning') : 'danger';
	echo '<tr><td><strong>DB-Texte &amp; Kategorien</strong></td><td><span class="label label-' . $libStatus . '">' . $libPct . '% DB</span></td><td>';
	echo 'Sichtbare Szenen: <strong>' . $diagV2Total . '</strong> | DB-Text genutzt: <strong>' . $diagV2LibraryUsed . '</strong> | Composer/Fallback: <strong>' . $diagV2Fallback . '</strong> | Verwendete Kategorien: <strong>' . count($categoryCounts) . '</strong> | Verschiedene DB-IDs: <strong>' . count($messageIds) . '</strong>';
	echo '</td></tr>';

	// 5. Engine errors
	$errStatus = count($diagErrors) === 0 ? 'success' : 'danger';
	echo '<tr><td><strong>Engine-Fehler im Trace</strong></td><td><span class="label label-' . $errStatus . '">' . count($diagErrors) . ' Fehler</span></td><td>';
	echo count($diagErrors) === 0 ? 'Keine Laufzeitfehler im Trace protokolliert.' : escapeOutput(implode(' | ', array_slice($diagErrors, 0, 5)));
	echo '</td></tr>';
	echo '</tbody></table>';

	// Rejection details
	if ($diagV2Total > 0) {
		echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">';
		echo '<span class="label label-default">Kategorien geprüft: ' . $diagSelDiag['families'] . '</span>';
		echo '<span class="label label-warning">Kategorie-Binding: ' . $diagSelDiag['family_rejected'] . '</span>';
		echo '<span class="label label-warning">Rollen unvollständig: ' . $diagSelDiag['role_rejected'] . '</span>';
		echo '<span class="label label-warning">Wettbewerb/Kontext: ' . $diagSelDiag['hard_rejected'] . '</span>';
		echo '<span class="label label-danger">Fakten-Vertrag (Contract): ' . $diagSelDiag['contract_rejected'] . '</span>';
		echo '<span class="label label-danger">Platzhalter-Fehler: ' . $diagSelDiag['placeholder_rejected'] . '</span>';
		echo '<span class="label label-info">Wiederholungssperre: ' . $diagSelDiag['repeat_rejected'] . '</span>';
		echo '</div>';
		if (count($diagFailureReasons)) {
			arsort($diagFailureReasons);
			echo '<details style="margin-bottom:8px"><summary><strong>Top-Ablehnungsgründe für DB-Texte (' . count($diagFailureReasons) . ' Gründe)</strong></summary><div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">';
			foreach (array_slice($diagFailureReasons, 0, 20, true) as $fr => $fc) {
				echo '<span class="label label-warning" style="padding:5px 8px"><code>' . escapeOutput($fr) . '</code> ' . (int) $fc . 'x</span>';
			}
			echo '</div></details>';
		}
		if (count($diagNoLibByEvent)) {
			arsort($diagNoLibByEvent);
			echo '<details><summary><strong>Ereignistypen ohne DB-Text (Fallback auf Composer)</strong></summary><div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">';
			foreach ($diagNoLibByEvent as $et => $ec) {
				echo '<span class="label label-default" style="padding:5px 8px"><code>' . escapeOutput($et) . '</code> ' . (int) $ec . 'x</span>';
			}
			echo '</div></details>';
		}
	}

	if (count($diagSubs) || count($diagTacticChanges)) {
		$subPlayerStats = array();
		$starterRoleByName = array();
		$starterInstrByName = array();
		if ($tacticalData) {
			foreach (array('home', 'guest') as $sideKey) {
				foreach ((array) ($tacticalData[$sideKey]['players'] ?? array()) as $tp) {
					$pnameKey = (string) ($tp['name'] ?? '');
					$starterRoleByName[$pnameKey] = (string) ($tp['role'] ?? '') . (!empty($tp['duty']) ? ' (' . $tp['duty'] . ')' : '');
					$instrPairs = array();
					foreach ((array) ($tp['instructions'] ?? array()) as $ik => $iv) $instrPairs[] = $ik . ': ' . $iv;
					$starterInstrByName[$pnameKey] = $instrPairs ? implode(', ', $instrPairs) : 'Standard';
				}
			}
		}
		if (isset($db->connection)) {
			$qSubMarks = @$db->connection->query('SELECT P.vorname, P.nachname, P.kunstname, M.note FROM spiel_berechnung M INNER JOIN spieler P ON P.id=M.spieler_id WHERE M.spiel_id=' . (int) $matchId);
			if ($qSubMarks) {
				while ($smr = $qSubMarks->fetch_assoc()) {
					$sn = trim((string) ($smr['kunstname'] ?? ''));
					if ($sn === '') $sn = trim((string) ($smr['vorname'] ?? '') . ' ' . (string) ($smr['nachname'] ?? ''));
					$sn = class_exists('MatchPlayerName') ? MatchPlayerName::clean($sn) : $sn;
					if ($sn !== '' && (float) ($smr['note'] ?? 0) > 0) {
						$subPlayerStats[$sn] = (float) $smr['note'];
					}
				}
				$qSubMarks->free();
			}
		}
		echo '<details style="margin-top:8px"><summary><strong>Ersatzspieler-Wechsel (' . count($diagSubs) . ') &amp; Taktik-/Formations-Änderungen im Spiel (' . count($diagTacticChanges) . ')</strong></summary>';
		echo '<div style="margin-top:8px">';
		if (count($diagSubs)) {
			echo '<table class="table table-condensed table-bordered"><thead><tr><th>Min</th><th>Team-ID</th><th>Einwechslung (Geerbte Rolle &amp; Anweisungen)</th><th>Endnote (Rein)</th><th>Auswechslung</th><th>Note (Raus)</th><th>Grund</th></tr></thead><tbody>';
			foreach ($diagSubs as $ds) {
				$inheritedRole = $starterRoleByName[$ds['out']] ?? '-';
				$inheritedInstr = $starterInstrByName[$ds['out']] ?? 'Standard';
				$inNote = $subPlayerStats[$ds['in']] ?? null;
				$outNote = $ds['mark'] !== null ? (float) $ds['mark'] : ($subPlayerStats[$ds['out']] ?? null);
				echo '<tr><td>' . (int) $ds['minute'] . '\'</td><td>' . (int) $ds['team_id'] . '</td><td>' . escapeOutput($ds['in'] ?: '-') . ' <small class="text-muted"><code>' . escapeOutput($inheritedRole) . '</code> · ' . escapeOutput($inheritedInstr) . '</small></td><td>' . ($inNote !== null ? number_format($inNote, 2, ',', '') : '-') . '</td><td>' . escapeOutput($ds['out'] ?: '-') . '</td><td>' . ($outNote !== null ? number_format($outNote, 2, ',', '') : '-') . '</td><td><code>' . escapeOutput($ds['reason']) . '</code></td></tr>';
			}
			echo '</tbody></table>';
		}
		if (count($diagTacticChanges)) {
			echo '<table class="table table-condensed table-bordered"><thead><tr><th>Min</th><th>Team-ID</th><th>Geänderte Felder</th><th>Details (Vorher → Nachher)</th></tr></thead><tbody>';
			foreach ($diagTacticChanges as $dtc) {
				$pairs = array();
				foreach ($dtc['fields'] as $cf) {
					$bVal = $dtc['before'][$cf] ?? '-';
					$aVal = $dtc['after'][$cf] ?? '-';
					$pairs[] = $cf . ': ' . (is_scalar($bVal) ? $bVal : json_encode($bVal)) . ' → ' . (is_scalar($aVal) ? $aVal : json_encode($aVal));
				}
				echo '<tr><td>' . (int) $dtc['minute'] . '\'</td><td>' . (int) $dtc['team_id'] . '</td><td><code>' . escapeOutput(implode(', ', $dtc['fields'])) . '</code></td><td>' . escapeOutput(implode(' | ', $pairs)) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></details>';
	}

    if ($ledgerCount) {
        echo '<details style="margin-top:8px"><summary><strong>Aufgezeichnete Spielszenen</strong></summary>';
        echo '<p>Die Angaben stammen aus dem Ereignisjournal. Die verwendeten Tickertexte sind separat ausgewiesen.</p><ul>';
        foreach (MatchTraceFacts::coreEvents($ledgerEvents) as $label=>$events) {
            $minutes=array_values(array_unique(array_column($events,'minute')));
            $examples=array_slice($minutes,0,6);
            echo '<li><strong>'.escapeOutput($label).'</strong> · ';
            echo $events ? count($events).' Ereignisse · Min. '.escapeOutput(implode(', ',$examples)).(count($minutes)>6?' …':'')
                : 'Im vorliegenden Journal kein Ereignis erfasst.';
            echo '</li>';
        }
        echo '</ul></details>';
    }

	// Overall Engine Assessment: Good vs Bad/Notable
	$goodPoints = array();
	$badPoints = array();
	if (count($diagErrors) === 0) {
		$goodPoints[] = 'Keine Laufzeit- oder Engine-Fehler im Trace.';
	} else {
		$badPoints[] = count($diagErrors) . ' Laufzeit-/Trace-Fehler aufgetreten.';
	}
	if ($v2HomeOk && $v2GuestOk && $rolesTotal > 0 && $rolesAssigned === $rolesTotal) {
		$goodPoints[] = 'Tactics V2 &amp; alle ' . $rolesTotal . ' Spielerrollen sind aktiv (' . count($distinctRoleKeys) . ' Rollen-Kombis).';
	} else {
		$badPoints[] = 'Tactics V2 oder Spielerrollen waren unvollständig (Heim: ' . ($v2HomeOk ? 'ok' : 'fehlt') . ', Gast: ' . ($v2GuestOk ? 'ok' : 'fehlt') . ').';
	}
	if ($ledgerCount > 0) {
		if ($runtimeTacticsActive) {
			$goodPoints[] = 'Rollen &amp; Anweisungen greifen im Spiel (' . $tacticsPassModCount . ' Pass-Anpassungen, ' . $tacticsTackleModCount . ' Zweikampf-Faktoren).';
		} else {
			$badPoints[] = 'Rollen/Anweisungen hatten 0 messbare Modifikationen bei Pässen oder Zweikämpfen.';
		}
		if ($shotCount >= 12 && $shotCount <= 42) {
			$goodPoints[] = 'Schussvolumen im Orientierungsbereich (' . $shotCount . ' Abschlüsse, ' . $goalCount . ' Tore).';
		} elseif ($shotCount > 42) {
			$badPoints[] = 'Sehr hohes Schussvolumen (' . $shotCount . ' Abschlüsse) — Schussfrequenz ggf. zu hoch.';
		} elseif ($shotCount > 0 && $shotCount < 10) {
			$badPoints[] = 'Sehr wenige Abschlüsse (' . $shotCount . ' in 90 Min).';
		}
		if ($injuryCount > 3) {
			$badPoints[] = 'Auffällig viele Verletzungen (' . $injuryCount . ').';
		}
	}
	if ($diagRefAttached === true) {
		$goodPoints[] = 'Schiedsrichterprofil aktiv in Zweikampf-/Kartenberechnung eingebunden.';
	} else {
		$badPoints[] = 'Kein individuelles Schiedsrichterprofil aktiv (Neutral-Werte).';
	}
	if ($diagV2Total > 0) {
		if ($libPct >= 45) {
			$goodPoints[] = 'Gute DB-Textabdeckung (' . $libPct . '% aus DB, ' . count($messageIds) . ' verschiedene Texte in ' . count($categoryCounts) . ' Kategorien).';
		} else {
			$badPoints[] = 'Niedrige DB-Textquote (' . $libPct . '%) — viele Szenen fallen auf den Composer zurück.';
		}
		if ($diagSelDiag['placeholder_rejected'] > 0) {
			$badPoints[] = $diagSelDiag['placeholder_rejected'] . ' DB-Texte wegen unaufgelöster Platzhalter verworfen.';
		}
		if ($diagSelDiag['contract_rejected'] > 0) {
			$badPoints[] = $diagSelDiag['contract_rejected'] . ' DB-Texte vom Fakten-Vertrag abgelehnt.';
		}
	}
	echo '<div class="row" style="margin-top:12px">';
	echo '<div class="col-md-6"><div class="alert alert-success" style="margin-bottom:0"><strong>Was läuft gut:</strong><ul style="margin:6px 0 0 18px">';
	foreach ($goodPoints as $gp) echo '<li>' . $gp . '</li>';
	if (!count($goodPoints)) echo '<li>Noch keine positiven Kennzahlen ermittelt.</li>';
	echo '</ul></div></div>';
	echo '<div class="col-md-6"><div class="alert alert-' . (count($badPoints) ? 'warning' : 'info') . '" style="margin-bottom:0"><strong>Was ist auffällig / schlecht:</strong><ul style="margin:6px 0 0 18px">';
	foreach ($badPoints as $bp) echo '<li>' . $bp . '</li>';
	if (!count($badPoints)) echo '<li>Die automatischen Prüfungen haben keine Warnung ausgegeben.</li>';
	echo '</ul></div></div>';
	echo '</div>';
	echo '</div></div>';

	echo '<h2>Timeline Spiel #' . $matchId . '</h2>';
	echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">';
	$labels = array('triggered' => 'Ausgeloest', 'replaced' => 'Ersetzt', 'fallback' => 'Fallback', 'suppressed' => 'Unterdrueckt', 'error' => 'Fehler', 'warning' => 'Warnung', 'info' => 'Info');
	$classes = array('triggered' => 'success', 'replaced' => 'warning', 'fallback' => 'info', 'suppressed' => 'important', 'error' => 'important', 'warning' => 'warning', 'info' => 'default');
	foreach ($labels as $key => $label) {
		echo '<span class="label label-' . $classes[$key] . '" style="padding:7px 10px">' . escapeOutput($label) . ': ' . (int) $counts[$key] . '</span>';
	}
	echo '<span class="label label-info" style="padding:7px 10px">Kategorien: ' . count($categoryCounts) . '</span>';
	echo '<span class="label label-info" style="padding:7px 10px">Verschiedene Texte: ' . count($messageIds) . '</span>';
	echo '</div>';
	if (count($categoryCounts)) {
		arsort($categoryCounts);
		echo '<details><summary><strong>Verwendete Liveticker-Kategorien</strong></summary><div style="display:flex;gap:6px;flex-wrap:wrap;margin:8px 0 14px">';
		foreach ($categoryCounts as $category => $amount) {
			echo '<span class="label label-default" style="padding:6px 8px"><code>' . escapeOutput($category) . '</code> ' . (int) $amount . 'x</span>';
		}
		echo '</div></details>';
	}
	if (!count($trace)) {
		$enabled = MatchSimulationTraceService::isMatchEnabled($db, $matchId);
		echo '<div class="alert alert-info">Diagnose-Schlüssel: <code>match-' . $matchId . '</code>. Noch keine gespeicherten Trace-Zeilen. '
			. ($enabled ? 'Aktiv: Aufzeichnung ab dem nächsten Simulationsschritt. Bei bereits beendetem Spiel entsteht kein neuer Trace.'
				: 'Aufzeichnung ist deaktiviert oder global pausiert. Ein aktivierter Schalter allein rekonstruiert keine vergangenen Entscheidungen.') . '</div>';
	} else {
		$generatedRelative = MatchSimulationTraceService::generatedRelativePath($matchId);
		$generatedAbsolute = BASE_FOLDER . '/' . $generatedRelative;
		echo '<p class="muted"><strong>JSON-Diagnose:</strong> <code>' . escapeOutput($generatedRelative) . '</code> '
			. (is_file($generatedAbsolute) ? '<span class="label label-success">ERZEUGT</span>' : '<span class="label label-default">WIRD BEI SPIELENDE ERZEUGT</span>') . '</p>';
		$readableRelative = MatchSimulationTraceService::generatedReadableRelativePath($matchId);
		$readableAbsolute = BASE_FOLDER . '/' . $readableRelative;
		if (!is_file($readableAbsolute)) {
			MatchSimulationTraceService::ensureReadableGeneratedFile($matchId);
		}
		echo '<p class="muted"><strong>Lesbarer Trace:</strong> <code>' . escapeOutput($readableRelative) . '</code> '
			. (is_file($readableAbsolute) ? '<span class="label label-success">ERZEUGT</span>' : '<span class="label label-default">WIRD BEI SPIELENDE ERZEUGT</span>') . '</p>';
		echo '<table class="table table-condensed table-striped table-bordered"><thead><tr><th>Min.</th><th>Status</th><th>Feature</th><th>Entscheidung</th><th>Angefordert</th><th>Verwendet</th><th>Grund / Daten</th></tr></thead><tbody>';
		foreach ($trace as $row) {
			$status = isset($labels[$row['status_key']]) ? $row['status_key'] : 'info';
			echo '<tr><td><strong>' . (int) $row['minute'] . '\'</strong><br><small>#' . (int) $row['sequence_no'] . '</small></td>';
			echo '<td><span class="label label-' . $classes[$status] . '">' . escapeOutput($labels[$status]) . '</span></td>';
			echo '<td><code>' . escapeOutput($row['feature_key']) . '</code><br><small>' . escapeOutput($row['phase']) . '</small></td>';
			echo '<td>' . escapeOutput($row['decision_key']) . '</td>';
			echo '<td><code>' . escapeOutput($row['requested_key']) . '</code></td>';
			echo '<td><code>' . escapeOutput($row['resolved_key']) . '</code></td>';
			echo '<td>' . escapeOutput($row['reason_text']);
			if (count($row['payload'])) {
				$pretty = json_encode($row['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				echo '<details open style="margin-top:5px"><summary>Rohdaten</summary><pre style="white-space:pre-wrap;max-height:320px;overflow:auto">' . escapeOutput($pretty) . '</pre></details>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
}

echo '<h2>Letzte Spiele</h2>';
$traceJoin = $schemaReady
	? " LEFT JOIN (SELECT match_id,COUNT(*) AS trace_rows,MAX(created_at) AS trace_at FROM match_simulation_trace GROUP BY match_id) T ON T.match_id=M.id "
	: " LEFT JOIN (SELECT 0 AS match_id,0 AS trace_rows,0 AS trace_at) T ON 1=0 ";
$matchSql = "SELECT M.id,M.datum,M.minutes,M.berechnet,M.spieltyp,COALESCE(H.name,CONCAT('Verein #',M.home_verein)) AS home_name,"
	. "COALESCE(G.name,CONCAT('Verein #',M.gast_verein)) AS guest_name,COALESCE(T.trace_rows,0) AS trace_rows,COALESCE(T.trace_at,0) AS trace_at "
	. "FROM spiel M LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein G ON G.id=M.gast_verein " . $traceJoin
	. "ORDER BY CASE WHEN COALESCE(T.trace_rows,0)>0 THEN 0 ELSE 1 END ASC,T.trace_at DESC,M.berechnet DESC,M.id DESC LIMIT 100";
$matches = @$db->connection->query($matchSql);
echo '<p class="muted">Spiele mit aufgezeichneten Diagnosedaten stehen immer zuerst. Freundschaftsspiele sind eingeschlossen.</p>';
echo '<table class="table table-condensed table-striped"><thead><tr><th>ID</th><th>Partie</th><th>Typ</th><th>Minute</th><th>Trace</th><th>Status</th><th></th></tr></thead><tbody>';
while ($matches && ($row = $matches->fetch_assoc())) {
	echo '<tr><td>' . (int) $row['id'] . '</td><td>' . escapeOutput($row['home_name']) . ' - ' . escapeOutput($row['guest_name']) . '</td>';
	echo '<td>' . escapeOutput($row['spieltyp']) . '</td><td>' . (int) $row['minutes'] . '</td><td>' . (int) $row['trace_rows'] . ' Zeilen</td><td>' . ((string) $row['berechnet'] === '1' ? 'Beendet' : 'Offen/Live') . '</td>';
	echo '<td><a class="btn btn-small" href="?site=match-engine-trace&amp;match_id=' . (int) $row['id'] . '">Oeffnen</a></td></tr>';
}
if ($matches) $matches->free();
echo '</tbody></table>';

?>
