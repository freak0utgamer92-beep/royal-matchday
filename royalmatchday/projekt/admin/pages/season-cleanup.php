<?php
$mainTitle = 'Saison sicher löschen';
echo '<h1>' . $mainTitle . '</h1>';
$canManageSeasons = !empty($admin['r_admin'])
	|| !empty($admin['r_spiele'])
	|| !empty($admin['r_demo']);
if (!$canManageSeasons) {
	echo createErrorMessage(
		getMessage('alert_error_title'),
		getMessage('error_access_denied'),
		true
	);
	return;
}
require_once(BASE_FOLDER . '/classes/services/SeasonDeletionService.class.php');
$db = DbConnection::getInstance();
$seasonId = max(0, (int) ($_REQUEST['season_id'] ?? 0));
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['delete_season']) && empty($admin['r_demo'])) {
	try {
		$season = SeasonDeletionService::getSeason($db, $seasonId);
		$confirmation = trim((string) ($_POST['confirmation'] ?? ''));
		$expected = $season ? 'LOESCHEN' : '';
		if (!$season || $confirmation !== $expected) {
			throw new RuntimeException('Bestätigung stimmt nicht. Erwartet: ' . $expected);
		}
		$result = SeasonDeletionService::deleteSeasonCycle($db, $seasonId, (int) ($admin['id'] ?? 0));
		$flash = '<p class="alert alert-success">Saisonzyklus vollständig gelöscht. ' . (int) ($result['seasons_deleted'] ?? 0) . ' Liga-Saisons und ' . (int) $result['deleted_rows'] . ' abhängige Datensätze entfernt; ' . number_format((int) $result['reversed_finance_amount'], 0, ',', '.') . ' € saisonbezogene Budgetwirkung rückgerechnet.</p>';
		$seasonId = 0;
	} catch (Throwable $e) {
		$flash = '<p class="alert alert-danger">Löschung abgebrochen: ' . escapeOutput($e->getMessage()) . '</p>';
	}
}
echo $flash;
echo '<p class="muted">Diese Funktion löscht immer den vollständigen Saisonzyklus mit allen enthaltenen Liga-Saisons, Pokalspielen, Tabellen, Jugenddaten, Sanktionen, Jobmarkern und Finanzbuchungen. Ein bloßes Saisonende archiviert dagegen weiterhin die Historie.</p>';
$seasons = SeasonDeletionService::getSeasonsForSelection($db);
echo '<form method="get"><input type="hidden" name="site" value="season-cleanup"><label for="season-cleanup-select"><strong>Saison auswählen</strong></label><br>';
echo '<select id="season-cleanup-select" name="season_id" required style="width:min(100%,420px)"><option value="">Bitte Saison auswählen …</option>';
foreach ($seasons as $availableSeason) {
	$id = (int) $availableSeason['id'];
	$seasonName = trim((string) ($availableSeason['name'] ?? ''));
	$leagueName = trim((string) ($availableSeason['league_name'] ?? ''));
	$status = ((string) ($availableSeason['beendet'] ?? '0') === '1') ? 'beendet' : 'laufend';
	if (!empty($availableSeason['is_cycle'])) {
		$count = max(0, (int) ($availableSeason['season_count'] ?? 0));
		$background = max(0, (int) ($availableSeason['background_count'] ?? 0));
		$label = ($seasonName !== '' ? $seasonName : 'Saison ohne Namen')
			. ' · ' . $status
			. ' · ' . $count . ' Liga-Saison' . ($count === 1 ? '' : 's')
			. ($background > 0 ? ' (' . $background . ' Hintergrund)' : '');
	} else {
		$label = ($seasonName !== '' ? $seasonName : 'Saison ohne Namen')
			. ($leagueName !== '' ? ' · ' . $leagueName : '')
			. ' · ' . $status;
	}
	echo '<option value="' . $id . '"' . ($seasonId === $id ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select> <button class="btn" type="submit">Vorschau laden</button></form>';
if (!count($seasons)) {
	echo '<p class="alert alert-info">Es sind keine Saisons vorhanden.</p>';
}
if ($seasonId > 0) {
	try {
		$preview = SeasonDeletionService::previewCycle($db, $seasonId);
		$s = $preview['season'];
		echo '<h2>' . escapeOutput($s['name']) . '</h2>';
		echo '<p><strong>Enthaltene Liga-Saisons:</strong> ' . count($preview['seasons']) . ' · <strong>Saisonbuchungen:</strong> ' . (int) ($preview['finance']['rows'] ?? 0) . ' · <strong>Netto-Budgetwirkung:</strong> ' . number_format((int) ($preview['finance']['net'] ?? 0), 0, ',', '.') . ' €</p><ul>';
		foreach ($preview['seasons'] as $cycleSeason) echo '<li>' . escapeOutput(($cycleSeason['league_name'] ?? '') ?: ('Liga ' . (int) $cycleSeason['liga_id'])) . ' · ' . (((string) ($cycleSeason['beendet'] ?? '0') === '1') ? 'beendet' : 'laufend') . '</li>';
		echo '</ul>';
		echo '<table class="table table-striped"><thead><tr><th>Tabelle</th><th>Saisonspalte</th><th>Aktion</th><th>Datensätze</th></tr></thead><tbody>';
		foreach ($preview['actions'] as $a) {
			if ((int) $a['rows'] < 1) continue;
			echo '<tr><td>' . escapeOutput($a['table']) . '</td><td>' . escapeOutput($a['column']) . '</td><td>' . ($a['action'] === 'reset' ? 'Saisonmarker zurücksetzen' : 'Saisondaten löschen') . '</td><td>' . (int) $a['rows'] . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<div class="alert alert-danger"><strong>Endgültige Aktion:</strong> Vorher Datenbank-Backup erstellen. Nicht zuordenbare alte Buchungen ohne Saison-ID werden bewusst nicht geraten oder automatisch verändert.</div>';
		echo '<form method="post"><input type="hidden" name="season_id" value="' . (int) $seasonId . '"><label>Zur Bestätigung exakt <code>LOESCHEN</code> eingeben:<br><input type="text" name="confirmation" autocomplete="off"></label><br><button class="btn btn-danger" type="submit" name="delete_season" value="1" onclick="return confirm(\'Gesamten Saisonzyklus und alle angezeigten Abhängigkeiten endgültig löschen?\');">Gesamten Saisonzyklus löschen</button></form>';
	} catch (Throwable $e) {
		echo '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
}
?>
