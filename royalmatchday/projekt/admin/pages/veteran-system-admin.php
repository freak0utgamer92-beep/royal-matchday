<?php
// Veteran / Mentor / Euphoria admin overview.

if (empty($admin) || (!isset($admin['r_admin']) && !isset($admin['r_demo'])) || (!$admin['r_admin'] && !$admin['r_demo'])) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('PlayerReputationService')) {
	require_once dirname(__FILE__) . '/../../classes/services/PlayerReputationService.class.php';
}
if (!class_exists('TeamEffectsDataService')) {
	require_once dirname(__FILE__) . '/../../classes/services/TeamEffectsDataService.class.php';
}

PlayerReputationService::ensureSchema($db);
TeamEffectsDataService::ensureSchema($db);

$flash = '';
if (isset($_POST['veteran_expire_now']) && $_POST['veteran_expire_now'] === '1' && empty($admin['r_demo'])) {
	try {
		$removed = TeamEffectsDataService::expireDueEffects($db);
		$flash = '<div class="alert alert-success">Abgelaufene Effekte bereinigt: ' . (int) $removed . '</div>';
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
}

$playerIdLookup = isset($_GET['player_id']) ? (int) $_GET['player_id'] : 0;
$repRow = null;
if ($playerIdLookup > 0 && isset($_POST['veteran_refresh_player']) && empty($admin['r_demo'])) {
	try {
		$repRow = PlayerReputationService::refreshForPlayer($db, $playerIdLookup);
		$flash = '<div class="alert alert-success">Reputation für Spieler #' . $playerIdLookup . ' neu berechnet.</div>';
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
} elseif ($playerIdLookup > 0) {
	$repRow = PlayerReputationService::getByPlayerId($db, $playerIdLookup);
}

$cntRep = 0;
$cntEffects = 0;
$cntQueue = 0;
$now = getNowAsTimestamp();
foreach (array(
	array('table' => PlayerReputationService::T_REP, 'var' => 'cntRep'),
	array('table' => TeamEffectsDataService::T_EFFECTS, 'var' => 'cntEffects'),
	array('table' => PlayerReputationService::T_QUEUE, 'var' => 'cntQueue'),
) as $spec) {
	$q = @$db->connection->query('SELECT COUNT(*) AS c FROM `' . $spec['table'] . '`');
	if ($q) {
		$row = $q->fetch_array();
		${$spec['var']} = (int) ($row['c'] ?? 0);
		$q->free();
	}
}

$activeEffects = array();
$qEff = @$db->connection->query(
	'SELECT E.*, V.name AS team_name, P.vorname, P.nachname'
	. ' FROM `' . TeamEffectsDataService::T_EFFECTS . '` E'
	. ' LEFT JOIN verein V ON V.id = E.team_id'
	. ' LEFT JOIN spieler P ON P.id = E.player_id'
	. ' WHERE E.expires_at = 0 OR E.expires_at > ' . (int) $now
	. ' ORDER BY E.expires_at ASC LIMIT 40'
);
if ($qEff) {
	while ($row = $qEff->fetch_array()) {
		$activeEffects[] = $row;
	}
	$qEff->free();
}

if (isset($_POST['veteran_tm_sync_batch']) && $_POST['veteran_tm_sync_batch'] === '1' && empty($admin['r_demo'])) {
	try {
		if (function_exists('set_time_limit')) {
			@set_time_limit(120);
		}
		if (!class_exists('TmReputationSyncService')) {
			require_once dirname(__FILE__) . '/../../classes/services/TmReputationSyncService.class.php';
		}
		$batchSize = isset($_POST['veteran_tm_batch_size']) ? (int) $_POST['veteran_tm_batch_size'] : 5;
		$batchSize = max(1, min(10, $batchSize));
		$summary = PlayerReputationService::processTmSyncQueueBatch($db, $batchSize, true);
		$n = (int) ($summary['processed'] ?? 0);
		$okN = (int) ($summary['ok'] ?? 0);
		$failN = (int) ($summary['failed'] ?? 0);
		$flash = '<div class="alert alert-success">TM-Sync: ' . $n . ' verarbeitet, '
			. $okN . ' OK, ' . $failN . ' ohne TM-Profil (Ingame-Reputation trotzdem gesetzt).</div>';
		$errs = isset($summary['errors']) && is_array($summary['errors']) ? $summary['errors'] : array();
		if (count($errs)) {
			$sample = array_slice($errs, 0, 3, true);
			$parts = array();
			foreach ($sample as $pid => $msg) {
				$parts[] = 'Spieler #' . (int) $pid . ': ' . escapeOutput((string) $msg);
			}
			$flash .= '<br><small class="text-muted">HTTP 404 = TM-ID aus Bilddatei ungültig/veraltet — <strong>Ingame-Reputation wurde trotzdem aktualisiert</strong>, Eintrag landet als „fehlgeschlagen“ in der Queue. Spieler bei TM neu importieren oder Bild/ID korrigieren.</small>';
			$flash .= '<div class="alert alert-warning"><small>' . implode('<br>', $parts);
			if (count($errs) > 3) {
				$flash .= '<br>… und ' . (count($errs) - 3) . ' weitere';
			}
			$flash .= '</small></div>';
		}
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">TM-Sync abgebrochen: ' . escapeOutput($e->getMessage()) . '</div>';
	}
}

if (isset($_POST['veteran_tm_bulk_enqueue']) && $_POST['veteran_tm_bulk_enqueue'] === '1' && empty($admin['r_demo'])) {
	try {
		$n = PlayerReputationService::enqueueBulkTmSyncFromPictures($db, 5000);
		$flash = '<div class="alert alert-success">TM-Bulk (tm_p_*): ' . (int) $n . ' Spieler in die Sync-Queue eingereiht.</div>';
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
}

$veteranProgressContinueForm = '';

if (isset($_POST['veteran_bulk_active_chunk']) && $_POST['veteran_bulk_active_chunk'] === '1' && empty($admin['r_demo'])) {
	try {
		if (function_exists('set_time_limit')) {
			@set_time_limit(60);
		}
		$after = isset($_POST['veteran_after_player_id']) ? (int) $_POST['veteran_after_player_id'] : 0;
		$chunk = isset($_POST['veteran_chunk_size']) ? (int) $_POST['veteran_chunk_size'] : 400;
		$auto = isset($_POST['veteran_auto_continue']) && $_POST['veteran_auto_continue'] === '1';
		$stats = PlayerReputationService::enqueueBulkActivePlayersReputationChunk($db, $after, $chunk);
		$pstats = PlayerReputationService::getAdminProgressStats($db);
		$flash = '<div class="alert alert-success">Batch: ' . (int) ($stats['scanned'] ?? 0) . ' Spieler geprüft — '
			. (int) ($stats['tm_queued'] ?? 0) . ' TM-Queue, '
			. (int) ($stats['computed'] ?? 0) . ' lokal, '
			. (int) ($stats['skipped'] ?? 0) . ' übersprungen.</div>';
		$flash .= '<div class="alert alert-info">Fortschritt: Reputationen ' . (int) ($pstats['rep_rows'] ?? 0)
			. ' / ' . (int) ($pstats['active_players'] ?? 0)
			. ' · TM ausstehend: ' . (int) ($pstats['queue_pending'] ?? 0)
			. ' · erledigt: ' . (int) ($pstats['queue_done'] ?? 0)
			. ' · fehlgeschlagen: ' . (int) ($pstats['queue_failed'] ?? 0) . '</div>';
		if (!empty($stats['has_more'])) {
			$veteranProgressContinueForm = '<form method="post" class="mt-2" id="veteran-bulk-continue">'
				. '<input type="hidden" name="veteran_bulk_active_chunk" value="1" />'
				. '<input type="hidden" name="veteran_after_player_id" value="' . (int) ($stats['next_after_id'] ?? 0) . '" />'
				. '<input type="hidden" name="veteran_chunk_size" value="' . (int) $chunk . '" />'
				. '<input type="hidden" name="veteran_auto_continue" value="' . ($auto ? '1' : '0') . '" />'
				. '<button type="submit" class="btn btn-primary">Nächster Batch (ab ID ' . (int) ($stats['next_after_id'] ?? 0) . ')</button>'
				. '</form>';
			if ($auto) {
				$veteranProgressContinueForm .= '<script>setTimeout(function(){var f=document.getElementById("veteran-bulk-continue");if(f)f.submit();},400);</script>';
			}
		}
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
}

if (isset($_POST['veteran_recompute_batch']) && $_POST['veteran_recompute_batch'] === '1' && empty($admin['r_demo'])) {
	try {
		if (function_exists('set_time_limit')) {
			@set_time_limit(45);
		}
		$after = isset($_POST['veteran_recompute_after_id']) ? (int) $_POST['veteran_recompute_after_id'] : 0;
		$chunk = isset($_POST['veteran_recompute_chunk']) ? (int) $_POST['veteran_recompute_chunk'] : 120;
		$auto = isset($_POST['veteran_recompute_auto']) && $_POST['veteran_recompute_auto'] === '1';
		$batch = PlayerReputationService::recomputeActivePlayersBatch($db, $chunk, $after);
		$pstats = PlayerReputationService::getAdminProgressStats($db);
		$flash = '<div class="alert alert-success">Lokal neu berechnet: ' . (int) ($batch['processed'] ?? 0) . ' Spieler.</div>';
		$flash .= '<div class="alert alert-info">Reputationen gespeichert: ' . (int) ($pstats['rep_rows'] ?? 0)
			. ' / ' . (int) ($pstats['active_players'] ?? 0) . '</div>';
		if (!empty($batch['has_more'])) {
			$veteranProgressContinueForm = '<form method="post" class="mt-2" id="veteran-recompute-continue">'
				. '<input type="hidden" name="veteran_recompute_batch" value="1" />'
				. '<input type="hidden" name="veteran_recompute_after_id" value="' . (int) ($batch['next_after_id'] ?? 0) . '" />'
				. '<input type="hidden" name="veteran_recompute_chunk" value="' . (int) $chunk . '" />'
				. '<input type="hidden" name="veteran_recompute_auto" value="' . ($auto ? '1' : '0') . '" />'
				. '<button type="submit" class="btn btn-secondary">Nächster Recompute-Batch</button>'
				. '</form>';
			if ($auto) {
				$veteranProgressContinueForm .= '<script>setTimeout(function(){var f=document.getElementById("veteran-recompute-continue");if(f)f.submit();},400);</script>';
			}
		}
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
}

if (isset($_POST['veteran_rumor_reset']) && $_POST['veteran_rumor_reset'] === '1' && empty($admin['r_demo'])) {
	try {
		if (!class_exists('SocialFeedDataService')) {
			require_once dirname(__FILE__) . '/../../classes/services/SocialFeedDataService.class.php';
		}
		SocialFeedDataService::ensureSchema($db);
		$remaining = SocialFeedDataService::resetRumorScheduleForToday($db, 4, 12);
		$flash = '<div class="alert alert-success">Fiktive Transfergerüchte: Tagesplan zurückgesetzt (' . (int) $remaining . ' geplant für heute).</div>';
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
}

if (isset($_POST['veteran_mentor_weekly']) && $_POST['veteran_mentor_weekly'] === '1' && empty($admin['r_demo'])) {
	try {
		if (!class_exists('MentorSquadService')) {
			require_once dirname(__FILE__) . '/../../classes/services/MentorSquadService.class.php';
		}
		MentorSquadService::ensureSchema($db);
		$n = MentorSquadService::processWeeklyMentorEffects($db);
		$flash = '<div class="alert alert-success">Mentor-Wochenlauf: ' . (int) $n . ' Kader verarbeitet.</div>';
	} catch (Throwable $e) {
		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';
	}
}

$progressStats = PlayerReputationService::getAdminProgressStats($db);
$repPct = 0;
if ((int) ($progressStats['active_players'] ?? 0) > 0) {
	$repPct = (int) floor(min(100, ((int) ($progressStats['rep_rows'] ?? 0) * 100) / (int) $progressStats['active_players']));
}

$cntMentors = 0;
if (!class_exists('MentorSquadService')) {
	require_once dirname(__FILE__) . '/../../classes/services/MentorSquadService.class.php';
}
MentorSquadService::ensureSchema($db);
$qM = @$db->connection->query('SELECT COUNT(*) AS c FROM `' . MentorSquadService::T_MENTOR . '` WHERE player_id > 0');
if ($qM) {
	$rowM = $qM->fetch_array();
	$cntMentors = (int) ($rowM['c'] ?? 0);
	$qM->free();
}

echo '<h1>Veteran / Mentor / Euphoria</h1>';
echo $flash;

echo '<p class="text-muted">TM-Sync (Karriere + Titel von transfermarkt.de), Veteranen-Reputation, Führungsqualität, Euphorie nur für Stars/Legenden, fiktive Feed-Gerüchte. Große Mengen nur per Batch + Auto-Weiter (wie Spielerattribute-Rebuild).</p>';

echo '<h2>Live-Status</h2>';
echo '<div class="progress mb-2" style="height:22px;"><div class="progress-bar" style="width:' . $repPct . '%;">' . $repPct . '%</div></div>';
echo '<p class="small text-muted mb-3">Aktive Spieler: <strong>' . (int) ($progressStats['active_players'] ?? 0) . '</strong> · '
	. 'Reputationen: <strong>' . (int) ($progressStats['rep_rows'] ?? 0) . '</strong> · '
	. 'TM ausstehend: <strong>' . (int) ($progressStats['queue_pending'] ?? 0) . '</strong> · '
	. 'Retry: <strong>' . (int) ($progressStats['queue_retry'] ?? 0) . '</strong> · '
	. 'erledigt: <strong>' . (int) ($progressStats['queue_done'] ?? 0) . '</strong> · '
	. 'fehlgeschlagen (kein TM): <strong>' . (int) ($progressStats['queue_failed'] ?? 0) . '</strong></p>';
echo $veteranProgressContinueForm;

echo '<div class="row mb-3">';
echo '<div class="col-md-3"><div class="card"><div class="card-body"><strong>Spieler-Reputationen</strong><br>' . (int) $cntRep . '</div></div></div>';
echo '<div class="col-md-3"><div class="card"><div class="card-body"><strong>Aktive Effekte (DB)</strong><br>' . count($activeEffects) . ' (max. 40 angezeigt)</div></div></div>';
echo '<div class="col-md-3"><div class="card"><div class="card-body"><strong>TM-Sync Queue</strong><br>' . (int) $cntQueue . '</div></div></div>';
echo '<div class="col-md-3"><div class="card"><div class="card-body"><strong>Mannschafts-Mentoren</strong><br>' . (int) $cntMentors . '</div></div></div>';
echo '</div>';

echo '<form method="post" class="mb-2">';
echo '<input type="hidden" name="veteran_expire_now" value="1" />';
echo '<button type="submit" class="btn btn-secondary"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Abgelaufene Effekte jetzt löschen</button>';
echo '</form>';
echo '<form method="post" class="mb-2" style="display:inline-block;margin-right:8px;">';
echo '<input type="hidden" name="veteran_tm_sync_batch" value="1" />';
echo '<input type="hidden" name="veteran_tm_batch_size" value="5" />';
echo '<button type="submit" class="btn btn-info"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>TM-Sync (5) starten</button>';
echo '</form>';
echo '<p class="text-muted small mb-2">TM-Sync lädt transfermarkt.de (ca. 15s/Spieler). Nur <strong>5 pro Klick</strong> — Rest über Cron <code>teameff</code> (8/Lauf) oder mehrfach klicken.</p>';
echo '<form method="post" class="mb-2" style="display:inline-block;margin-right:8px;">';
echo '<input type="hidden" name="veteran_mentor_weekly" value="1" />';
echo '<button type="submit" class="btn btn-warning"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Mentor-Wochenlauf</button>';
echo '</form>';
echo '<form method="post" class="mb-2" style="display:inline-block;margin-right:8px;">';
echo '<input type="hidden" name="veteran_tm_bulk_enqueue" value="1" />';
echo '<button type="submit" class="btn btn-success"' . (!empty($admin['r_demo']) ? ' disabled' : '') . ' onclick="return confirm(\'Alle TM-Spieler (tm_p_*) in die Sync-Queue stellen?\');">TM-Bulk (tm_p_*)</button>';
echo '</form>';
echo '<form method="post" class="mb-2" style="display:inline-block;margin-right:8px;">';
echo '<input type="hidden" name="veteran_bulk_active_chunk" value="1" />';
echo '<input type="hidden" name="veteran_after_player_id" value="0" />';
echo '<input type="hidden" name="veteran_chunk_size" value="400" />';
echo '<input type="hidden" name="veteran_auto_continue" value="1" />';
echo '<button type="submit" class="btn btn-primary"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Alle aktiven Spieler — Batch starten</button>';
echo '</form>';
echo '<form method="post" class="mb-2" style="display:inline-block;margin-right:8px;">';
echo '<input type="hidden" name="veteran_recompute_batch" value="1" />';
echo '<input type="hidden" name="veteran_recompute_after_id" value="0" />';
echo '<input type="hidden" name="veteran_recompute_chunk" value="120" />';
echo '<input type="hidden" name="veteran_recompute_auto" value="1" />';
echo '<button type="submit" class="btn btn-secondary"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Lokale Reputation — Batch starten</button>';
echo '</form>';
echo '<form method="post" class="mb-4" style="display:inline-block;">';
echo '<input type="hidden" name="veteran_rumor_reset" value="1" />';
echo '<button type="submit" class="btn btn-outline-dark"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Feed-Gerüchte heute reset</button>';
echo '</form>';

echo '<h2>Spieler-Reputation prüfen</h2>';
echo '<form method="get" class="row g-2 mb-3">';
echo '<input type="hidden" name="site" value="veteran-system-admin" />';
echo '<div class="col-auto"><input type="number" name="player_id" class="form-control" placeholder="Spieler-ID" value="' . ($playerIdLookup > 0 ? $playerIdLookup : '') . '" /></div>';
echo '<div class="col-auto"><button type="submit" class="btn btn-primary">Laden</button></div>';
echo '</form>';

if ($playerIdLookup > 0) {
	echo '<form method="post" class="mb-3">';
	echo '<input type="hidden" name="site" value="veteran-system-admin" />';
	echo '<input type="hidden" name="player_id" value="' . $playerIdLookup . '" />';
	echo '<input type="hidden" name="veteran_refresh_player" value="1" />';
	echo '<button type="submit" class="btn btn-warning"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Neu berechnen</button>';
	echo '</form>';
}

if (is_array($repRow) && count($repRow)) {
	echo '<table class="table table-sm table-bordered"><tbody>';
	foreach ($repRow as $k => $v) {
		if ($k === 'player_id') {
			continue;
		}
		echo '<tr><th>' . escapeOutput((string) $k) . '</th><td>' . escapeOutput((string) $v) . '</td></tr>';
	}
	echo '</tbody></table>';
} elseif ($playerIdLookup > 0) {
	echo '<p class="text-muted">Keine gespeicherte Reputation — „Neu berechnen“ ausführen.</p>';
}

echo '<h2 class="mt-4">Aktive Team-Effekte</h2>';
if (!count($activeEffects)) {
	echo '<p class="text-muted">Keine aktiven Effekte.</p>';
} else {
	echo '<table class="table table-sm table-striped"><thead><tr>';
	echo '<th>ID</th><th>Team</th><th>Spieler</th><th>Typ</th><th>Wert</th><th>Bis</th>';
	echo '</tr></thead><tbody>';
	foreach ($activeEffects as $e) {
		$pname = trim((string) ($e['vorname'] ?? '') . ' ' . (string) ($e['nachname'] ?? ''));
		if ($pname === '' && (int) ($e['player_id'] ?? 0) > 0) {
			$pname = '#' . (int) $e['player_id'];
		}
		$exp = (int) ($e['expires_at'] ?? 0);
		echo '<tr>';
		echo '<td>' . (int) ($e['id'] ?? 0) . '</td>';
		echo '<td>' . escapeOutput((string) ($e['team_name'] ?? '')) . ' (' . (int) ($e['team_id'] ?? 0) . ')</td>';
		echo '<td>' . escapeOutput($pname) . '</td>';
		echo '<td>' . escapeOutput((string) ($e['effect_type'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput((string) ($e['effect_value'] ?? '')) . '</td>';
		echo '<td>' . ($exp > 0 ? escapeOutput(date('d.m.Y H:i', $exp)) : '—') . '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}
