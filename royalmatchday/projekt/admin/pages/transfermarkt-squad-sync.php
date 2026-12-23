<?php
if (!$admin['r_admin'] && !$admin['r_demo'] && empty($admin['r_daten'])) throw new Exception(getMessage('error_access_denied'));
// Some installations keep service classes in OPcache after an update while this
// page itself is already refreshed.  Explicitly invalidate the two classes used
// by this tool so the preview always executes the installed loan parser.
if (function_exists('opcache_invalidate')) {
	@opcache_invalidate(BASE_FOLDER . '/classes/services/TransfermarktSquadSyncService.class.php', true);
	@opcache_invalidate(BASE_FOLDER . '/classes/services/TransfermarktImportService.class.php', true);
}
require_once BASE_FOLDER . '/classes/services/TransfermarktSquadSyncService.class.php';

$adminId = (int) ($admin['id'] ?? 0);
$adminName = (string) ($admin['name'] ?? '');
$message = '';
$error = '';
$queueId = isset($_REQUEST['queue_id']) ? (int) $_REQUEST['queue_id'] : 0;
$action = isset($_POST['sync_action']) ? (string) $_POST['sync_action'] : '';
$requestedClubIds = isset($_POST['club_ids']) && is_array($_POST['club_ids']) ? array_map('intval', $_POST['club_ids']) : array();
$requestedSeason = preg_match('/^\d{4}$/', (string) ($_POST['season_id'] ?? '')) ? (string) $_POST['season_id'] : date('Y');
$requestedLoanCheck = !empty($_POST['include_loan_data']);

if ($action !== '') {
	try {
		if (!empty($admin['r_demo'])) throw new Exception(getMessage('validationerror_no_changes_as_demo'));
		if ($action === 'preview') {
			$clubIds = $requestedClubIds;
			$result = TransfermarktSquadSyncService::buildPreview($db, $clubIds, $requestedSeason, $adminId, $requestedLoanCheck);
			$queueId = (int) $result['queue_id'];
			$message = 'Vorschau erstellt: ' . (int) $result['clubs_checked'] . ' Vereine, ' . (int) $result['changed'] . ' Vereinswechsel, ' . (int) ($result['loans'] ?? 0) . ' TM-Leihen, ' . (int) $result['new'] . ' neue Spieler, ' . (int) $result['unmapped'] . ' offene Abgänge, ' . (int) $result['conflict'] . ' Konflikte. Nachgetragene stabile TM-IDs: ' . (int) ($result['ids_backfilled'] ?? 0) . '.';
		} elseif ($action === 'apply_selected' || $action === 'apply_all') {
			$itemIds = $action === 'apply_selected' && isset($_POST['item_ids']) && is_array($_POST['item_ids']) ? $_POST['item_ids'] : array();
			if ($action === 'apply_selected' && !count($itemIds)) throw new Exception('Bitte mindestens eine Änderung auswählen.');
			$result = TransfermarktSquadSyncService::apply($db, $queueId, $itemIds, !empty($_POST['include_new_players']), $adminId, $adminName);
			$message = 'Übernommen: ' . (int) $result['applied'] . ', übersprungen: ' . (int) $result['skipped'] . ', Fehler: ' . count($result['failed']) . '.';
			if (count($result['failed'])) $error = implode(' | ', $result['failed']);
		} elseif ($action === 'apply_loans') {
			$result = TransfermarktSquadSyncService::applyLoans($db, $queueId, $adminId, $adminName);
			$message = (int) $result['applied'] . ' TM-Leihe(n) wurden aktiviert. Der Leihstatus ist jetzt im Spielerprofil und in den Kaderansichten sichtbar.';
			if (count($result['failed'])) $error = implode(' | ', $result['failed']);
		} elseif ($action === 'rollback') {
			$result = TransfermarktSquadSyncService::rollback($db, $queueId, $adminId, $adminName);
			$message = 'Zurückgesetzt: ' . (int) $result['restored'] . ' Vereinszuordnungen, ' . (int) $result['removed'] . ' durch diesen Lauf neu angelegte Spieler. Fehler: ' . count($result['failed']) . '.';
		} elseif (preg_match('/^resolve_(move|keep|delete):(\d+)$/', $action, $match)) {
			$itemId = (int) $match[2];
			$targetClubId = isset($_POST['manual_target'][$itemId]) ? (int) $_POST['manual_target'][$itemId] : 0;
			$result = TransfermarktSquadSyncService::resolveUnmapped($db, $queueId, $itemId, (string) $match[1], $targetClubId, $adminId, $adminName);
			$labels = array('move' => 'verschoben', 'keep' => 'im bisherigen Team belassen', 'delete' => 'deaktiviert und aus dem Kader entfernt');
			$message = 'Entscheidung übernommen: Spieler wurde ' . $labels[(string) $result['resolution']] . '.';
		}
	} catch (Throwable $e) { $error = $e->getMessage(); }
}

$installed = TransfermarktSquadSyncService::isInstalled($db);
$clubs = $installed ? TransfermarktSquadSyncService::getTrackedClubs($db) : array();
$resolutionTargets = $installed ? TransfermarktSquadSyncService::getResolutionTargets($db) : array();
$filters = array('status' => trim((string) ($_GET['status'] ?? '')), 'club_id' => (int) ($_GET['club_id'] ?? 0));
$run = $installed ? TransfermarktSquadSyncService::getRun($db, $queueId, $filters) : array('queue' => null, 'items' => array(), 'summary' => array());

echo '<h1>Transfermarkt Kader-Abgleich</h1>';
echo '<p class="muted">Abgleich-Version: <strong>v25</strong> · TM-Leihparser: <strong>v24 Transfermarkt-API</strong></p>';
echo '<p class="muted">Real-Life-Synchronisierung mit Vorschau. Sie erzeugt <strong>keine</strong> Ablöse, Budgetbuchung, WS-Transferhistorie, Transfernews oder KI-Reaktion.</p>';
if (!$installed) echo createWarningMessage('Migration ausstehend', 'Bitte zuerst Migration 202608130004 ausführen.');
if ($message !== '') echo createSuccessMessage('Kader-Abgleich', escapeOutput($message), true);
if ($error !== '') echo createErrorMessage('Kader-Abgleich fehlgeschlagen', escapeOutput($error), true);

echo '<div class="panel panel-info"><div class="panel-heading"><strong>Neuen Abgleich vorbereiten</strong></div><div class="panel-body">';
echo '<form method="post"><input type="hidden" name="sync_action" value="preview">';
echo '<div class="row"><div class="col-md-2"><label>Saison</label><input class="form-control" type="number" min="2000" max="2100" name="season_id" value="' . escapeOutput($requestedSeason) . '"></div>';
echo '<div class="col-md-8"><label>Vereine (keine Auswahl = alle)</label><select class="form-select" name="club_ids[]" multiple size="7">';
foreach ($clubs as $club) {
	$label = trim((string) ($club['land'] ?? '') . ' · ' . (string) ($club['league_name'] ?? '') . ' · ' . (string) $club['name']) . ' · TM ' . (string) $club['transfermarkt_verein_id'];
	echo '<option value="' . (int) $club['id'] . '"' . (in_array((int) $club['id'], $requestedClubIds, true) ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select><small class="form-text text-muted">Mehrfachauswahl mit Strg/Cmd. Die Vorschau erkennt Änderungen; anschließend müssen sie übernommen werden.</small></div>';
echo '<div class="col-md-2" style="padding-top:24px"><label class="checkbox"><input type="checkbox" name="include_loan_data" value="1"' . ($requestedLoanCheck ? ' checked' : '') . '> TM-Leihen prüfen</label><button class="btn btn-primary"' . (!$installed || !empty($admin['r_demo']) ? ' disabled' : '') . '>Vorschau erstellen</button></div></div><p class="text-muted">Die Leihprüfung liest die TM-Zugangsseite jedes ausgewählten Vereins einmal. Eine als „Leihe“ markierte Zugangszeile ordnet den aktuellen Kaderverein als Leihverein und den in der Zeile genannten Verein als Stammverein zu.</p></form>';
echo '</div></div>';

if (!empty($run['queue'])) {
	$q = $run['queue']; $summary = $run['summary'];
	$runPayload = json_decode((string) ($q['payload_json'] ?? ''), true);
	echo '<div class="panel panel-default"><div class="panel-heading"><strong>' . escapeOutput((string) $q['label']) . '</strong> <span class="badge">' . escapeOutput((string) $q['status']) . '</span></div><div class="panel-body">';
	echo '<div class="row">';
	$cards = array('loan_ready' => 'TM-Leihen', 'ready' => 'Vereinswechsel', 'new' => 'Neue Spieler', 'unmapped' => 'Prüfung nötig', 'conflict' => 'Konflikte', 'unchanged' => 'Unverändert', 'applied' => 'Übernommen', 'ignored' => 'Bewusst behalten');
	foreach ($cards as $key => $label) echo '<div class="col-md-2 col-sm-4"><div class="alert alert-' . ($key === 'conflict' ? 'danger' : ($key === 'unmapped' ? 'warning' : 'info')) . '" style="text-align:center"><strong style="font-size:20px">' . (int) ($summary[$key] ?? 0) . '</strong><br>' . escapeOutput($label) . '</div></div>';
	echo '</div>';
	if (!$admin['r_demo'] && (int) ($summary['loan_ready'] ?? 0) > 0) {
		echo '<div class="alert alert-warning"><strong>Die Leihen wurden bisher nur erkannt.</strong> Damit Spielerprofil und Kaderansichten den Leihstatus anzeigen, müssen sie einmal übernommen werden. '
			. '<form method="post" style="display:inline-block;margin-left:10px"><input type="hidden" name="queue_id" value="' . (int) $q['id'] . '">'
			. '<button class="btn btn-success" name="sync_action" value="apply_loans" onclick="return confirm(\'Alle eindeutig erkannten TM-Leihen dieser Vorschau aktivieren?\')">'
			. 'Erkannte TM-Leihen jetzt aktivieren (' . (int) $summary['loan_ready'] . ')</button></form></div>';
	}
	if (!empty($runPayload['loan_diagnostics']) && is_array($runPayload['loan_diagnostics'])) {
		echo '<div class="alert alert-info"><strong>TM-Leihdiagnose</strong><br>';
		foreach ($runPayload['loan_diagnostics'] as $diag) echo escapeOutput((string) ($diag['player'] ?? '') . ' · TM ' . (int) ($diag['tm_player_id'] ?? 0) . ' · Stammverein: ' . (string) ($diag['lender'] ?? '') . ' (TM ' . (int) ($diag['lender_tm_id'] ?? 0) . ') · interne Spielertreffer: ' . (int) ($diag['candidates'] ?? 0) . ' · Ergebnis: ' . (string) ($diag['result'] ?? '')) . '<br>';
		echo '</div>';
	}
	if (!empty($runPayload['include_loan_data']) && isset($runPayload['loan_scan_counts']) && is_array($runPayload['loan_scan_counts'])) {
		echo '<div class="alert alert-info"><strong>Gelesene TM-Leihzeilen</strong><br>';
		foreach ($runPayload['loan_scan_counts'] as $scan) echo escapeOutput((string) ($scan['club'] ?? '') . ' (TM ' . (int) ($scan['tm_club_id'] ?? 0) . '): ' . (int) ($scan['rows'] ?? 0)) . '<br>';
		echo '</div>';
	}
	echo '<form method="get" class="form-inline" style="margin-bottom:12px"><input type="hidden" name="site" value="transfermarkt-squad-sync"><input type="hidden" name="queue_id" value="' . (int) $q['id'] . '">';
	echo '<select class="form-select" name="status"><option value="">Alle Status</option>';
	foreach ($cards as $key => $label) echo '<option value="' . escapeOutput($key) . '"' . ($filters['status'] === $key ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
	echo '</select> <select class="form-select" name="club_id"><option value="0">Alle Zielvereine</option>';
	foreach ($clubs as $club) echo '<option value="' . (int) $club['id'] . '"' . ($filters['club_id'] === (int) $club['id'] ? ' selected' : '') . '>' . escapeOutput((string) $club['name']) . '</option>';
	echo '</select> <button class="btn">Filtern</button></form>';

	echo '<form method="post"><input type="hidden" name="queue_id" value="' . (int) $q['id'] . '"><div class="table-responsive"><table class="table table-striped table-condensed">';
	echo '<thead><tr><th></th><th>Status</th><th>Spieler</th><th>Aktuell in FTG</th><th>Letzter TM-Wechsel</th><th>Ziel in FTG</th><th>TM-ID</th><th>Hinweis / Entscheidung</th></tr></thead><tbody>';
	foreach ($run['items'] as $item) {
		$c = $item['changes']; $selectable = in_array((string) $item['status'], array('loan_ready','ready','new'), true);
		$badge = in_array((string) $item['status'], array('ready','loan_ready'), true) ? 'success' : ((string) $item['status'] === 'new' ? 'info' : (in_array((string) $item['status'], array('conflict','unmapped'), true) ? 'warning' : 'default'));
		$hint = isset($item['conflict']['reason']) ? (string) $item['conflict']['reason'] : ((string) $item['status'] === 'new' ? 'Kann als neuer Spieler importiert werden.' : ((string) $item['status'] === 'loan_ready' ? 'Leihe: ' . (string) ($c['loan_lender_club_name'] ?? '') . ' → ' . (string) ($c['new_club_name'] ?? '') . ' · Rückkehr nach einer Saison.' : ''));
		$tmTransfer = isset($c['tm_last_transfer']) && is_array($c['tm_last_transfer']) ? $c['tm_last_transfer'] : array();
		echo '<tr><td>' . ($selectable ? '<input type="checkbox" name="item_ids[]" value="' . (int) $item['id'] . '"' . ((string) $item['status'] === 'loan_ready' ? ' checked' : '') . '>' : '') . '</td>';
		echo '<td><span class="badge badge-' . $badge . '">' . escapeOutput((string) $item['status']) . '</span></td><td><strong>' . escapeOutput((string) ($c['player_name'] ?? '')) . '</strong></td>';
		echo '<td>' . escapeOutput((string) ($c['old_club_name'] ?? '—')) . '</td><td>' . (count($tmTransfer) ? escapeOutput((string) ($tmTransfer['from_name'] ?? '—')) . ' → ' . escapeOutput((string) ($tmTransfer['to_name'] ?? '—')) . '<br><small>' . escapeOutput((string) ($tmTransfer['date'] ?? '') . (!empty($tmTransfer['season']) ? ' · Saison ' . (string) $tmTransfer['season'] : '')) . '</small>' : '—') . '</td>';
		echo '<td>' . escapeOutput((string) ($c['new_club_name'] ?? '—')) . '</td>';
		$tmHistoryUrl = trim((string) ($c['tm_history_url'] ?? ''));
		if ($tmHistoryUrl === '') $tmHistoryUrl = 'https://www.transfermarkt.de/transfers/spieler/' . rawurlencode((string) $item['external_id']);
		echo '<td><a href="' . escapeOutput($tmHistoryUrl) . '" target="_blank" rel="noopener">' . escapeOutput((string) $item['external_id']) . ' ↗</a></td><td>' . escapeOutput($hint);
		if ((string) $item['status'] === 'unmapped') {
			echo '<div style="margin-top:8px;min-width:310px"><label style="display:block;margin-bottom:4px">Zielverein im WebSoccer</label><select class="form-select" name="manual_target[' . (int) $item['id'] . ']" style="width:100%;margin-bottom:6px"><option value="0">Bitte auswählen …</option>';
			foreach ($resolutionTargets as $target) {
				$targetId = (int) $target['id'];
				$targetType = trim((string) ($target['team_type'] ?? 'first'));
				$targetLabel = trim((string) ($target['land'] ?? '') . ' · ' . (string) $target['name'] . ($targetType !== '' && $targetType !== 'first' ? ' [' . strtoupper($targetType) . ']' : '') . (!empty($target['transfermarkt_verein_id']) ? ' · TM ' . (string) $target['transfermarkt_verein_id'] : ''));
				echo '<option value="' . $targetId . '"' . ((int) ($c['new_club_id'] ?? 0) === $targetId ? ' selected' : '') . '>' . escapeOutput($targetLabel) . '</option>';
			}
			echo '</select><button class="btn btn-primary btn-small" name="sync_action" value="resolve_move:' . (int) $item['id'] . '">Verschieben</button> ';
			echo '<button class="btn btn-small" name="sync_action" value="resolve_keep:' . (int) $item['id'] . '" onclick="return confirm(\'Spieler bewusst im aktuellen FTG-Team belassen?\')">Im Team lassen</button> ';
			echo '<button class="btn btn-danger btn-small" name="sync_action" value="resolve_delete:' . (int) $item['id'] . '" onclick="return confirm(\'Spieler wirklich aus dem Kader entfernen? Er wird sicher deaktiviert und kann über „Lauf zurücksetzen“ wiederhergestellt werden.\')">Löschen</button></div>';
		} elseif ((string) $item['status'] === 'ignored') {
			echo '<div style="margin-top:6px"><strong>Entscheidung:</strong> im bisherigen Team belassen</div>';
		} elseif ((string) $item['status'] === 'applied' && !empty($c['manual_resolution'])) {
			$decisionLabels = array('move' => 'verschoben', 'delete' => 'aus Kader entfernt');
			echo '<div style="margin-top:6px"><strong>Entscheidung:</strong> ' . escapeOutput((string) ($decisionLabels[$c['manual_resolution']] ?? $c['manual_resolution'])) . '</div>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
	echo '<label style="margin-right:14px"><input type="checkbox" name="include_new_players" value="1"> Neue Spieler bei vorhandenem Zielverein erstellen</label> ';
	echo '<button class="btn btn-primary" name="sync_action" value="apply_selected"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Ausgewählte übernehmen</button> ';
	echo '<button class="btn btn-warning" name="sync_action" value="apply_all" onclick="return confirm(\'Alle eindeutigen Vereinswechsel und optional neue Spieler übernehmen?\')"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Alle eindeutigen Änderungen übernehmen</button> ';
	echo '<button class="btn btn-danger" name="sync_action" value="rollback" onclick="return confirm(\'Alle durch diesen Lauf übernommenen Änderungen zurücksetzen?\')"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Lauf zurücksetzen</button>';
	echo '</form></div></div>';
}
?>
