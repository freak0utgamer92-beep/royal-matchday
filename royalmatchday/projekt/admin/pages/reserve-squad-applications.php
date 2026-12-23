<?php
if (!class_exists('ReserveSquadApplicationService')) require_once __DIR__ . '/../../classes/services/ReserveSquadApplicationService.class.php';
if (!$admin['r_admin']) { echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>'; return; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$admin['r_demo']) {
	try {
		$action = (string) ($_POST['action'] ?? ''); $id = (int) ($_POST['application_id'] ?? 0); $note = (string) ($_POST['admin_note'] ?? '');
		if ($action === 'approve') { $reserveId = ReserveSquadApplicationService::approve($db, $id, $note); echo createSuccessMessage('Anmeldung erledigt', 'Die Anmeldung wurde als erledigt markiert. Reserveverein #' . $reserveId . ' ist mit dem Profiverein verknüpft.', true); }
		elseif ($action === 'reject') { ReserveSquadApplicationService::reject($db, $id, $note); echo createSuccessMessage('Anmeldung abgelehnt', 'Die Entscheidung wurde gespeichert.', true); }
	} catch (Throwable $e) { echo createErrorMessage('Fehler', escapeOutput($e->getMessage()), true); }
}
echo '<h1>Reservekader-Anmeldungen</h1><p>Offene Anmeldungen erscheinen auch im Dashboard und unter „Vereine generieren“. Öffne dort den Nachimport, um den Reservekader zu befüllen; anschließend markierst du die Anmeldung hier als erledigt.</p>';
if (!ReserveSquadApplicationService::tableAvailable($db)) { echo createErrorMessage('Migration erforderlich', 'Bitte zuerst die Datenbank-Migration „Reservekader-Anmeldungen“ ausführen.', true); return; }
$apps = ReserveSquadApplicationService::listAll($db);
echo '<table class="table table-striped"><thead><tr><th>Verein</th><th>Manager</th><th>Angemeldet</th><th>Status</th><th>Entscheidung</th></tr></thead><tbody>';
foreach ($apps as $app) { echo '<tr><td>' . escapeOutput($app['club_name']) . '</td><td>' . escapeOutput($app['user_name']) . '</td><td>' . date('d.m.Y H:i', (int) $app['requested_at']) . '</td><td>' . escapeOutput($app['status']) . '</td><td>'; if ($app['status'] === 'pending') { $generatorUrl = 'index.php?site=teamsgenerator&tm_sub_club_id=' . (int) $app['parent_club_id'] . '&jump=tm-subimport#tm-subimport'; echo '<a class="btn btn-warning" href="' . escapeOutput($generatorUrl) . '">Im Vereinsgenerator öffnen</a> <form method="post" style="display:inline;margin:0"><input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="application_id" value="' . (int) $app['id'] . '"><input class="input-medium" name="admin_note" placeholder="Notiz (optional)"> <button class="btn btn-primary" name="action" value="approve">Als erledigt markieren</button> <button class="btn" name="action" value="reject">Ablehnen</button></form>'; } else { echo escapeOutput((string) $app['admin_note']); } echo '</td></tr>'; }
if (!count($apps)) echo '<tr><td colspan="5">Keine Reservekader-Anmeldungen vorhanden.</td></tr>';
echo '</tbody></table>';
