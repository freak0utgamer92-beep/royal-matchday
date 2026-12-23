<?php
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	throw new Exception(getMessage('error_access_denied'));
}

echo '<h1>' . escapeOutput(hasMessage('national-cup-config_navlabel') ? getMessage('national-cup-config_navlabel') : 'National Cup Konfiguration') . '</h1>';
$flash = '';
if (RmdCompetitionRewards::ready($db)) {
    echo '<p>Die dauerhaften Pokaldefinitionen stehen in der <a href="?site=manage&amp;entity=cup">Pokalverwaltung</a>.
        Teilnehmer und Runden werden bei der Saisonerstellung festgelegt.</p>
        <p><a class="btn btn-primary" href="?site=competition-management&amp;view=prizes&amp;type=Nationaler%20Pokal">Pokalprämien im Competition Center verwalten</a></p>';
    return;
}

if (isset($_POST['save_ncup_cfg'])) {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} else {
		$new = array();
		$new['national_cup_country_names'] = trim((string) ($_POST['national_cup_country_names'] ?? ''));
		$new['national_cup_competitions'] = trim((string) ($_POST['national_cup_competitions'] ?? ''));
		try {
			global $conf;
			ConfigFileWriter::getInstance($conf)->saveSettings($new);
			foreach ($new as $k => $v) $conf[$k] = $v;
			$flash = '<p class="alert alert-success">National-Cup-Konfiguration gespeichert.</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
		}
	}
}

if (isset($_POST['sync_ncup_names'])) {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} elseif (class_exists('NationalCupService')) {
		$resSync = NationalCupService::syncConfiguredCupNamesForCurrentSeasons($db);
		$msg = 'Geprüft: ' . (int) ($resSync['checked'] ?? 0)
			. ' | Umbenannt: ' . (int) ($resSync['renamed'] ?? 0)
			. ' | Übersprungen: ' . (int) ($resSync['skipped'] ?? 0);
		if (!empty($resSync['details']) && is_array($resSync['details'])) {
			$msg .= '<br>' . implode('<br>', array_map('escapeOutput', array_slice($resSync['details'], 0, 20)));
		}
		$flash = '<p class="alert alert-success">' . $msg . '</p>';
	}
}

if (isset($_POST['sync_cup_awards_zero'])) {
	if (!empty($admin['r_demo'])) {
		$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
	} elseif (class_exists('NationalCupService')) {
		$n = NationalCupService::backfillCupAwardsWhereZero($db);
		$flash = '<p class="alert alert-success">' . escapeOutput('Prämien nachgezogen: ' . (int) $n . ' Pokal(e) in der Tabelle cup aktualisiert (0 → Standard wie bei Neuanlage).') . '</p>';
	}
}

echo $flash;
$cn = (string) getConfig('national_cup_country_names', '');
$cg = (string) getConfig('national_cup_competitions', 'Copa Libertadores|Brasilien,Argentinien');
$lblCountry = hasMessage('settings_label_national_cup_country_names') ? getMessage('settings_label_national_cup_country_names') : 'Pokalnamen pro Land';
$helpCountry = hasMessage('settings_label_national_cup_country_names_help') ? getMessage('settings_label_national_cup_country_names_help') : 'Format: Deutschland:DFB-Pokal;England:FA Cup (Ländercodes weiterhin möglich)';
$lblComp = hasMessage('settings_label_national_cup_competitions') ? getMessage('settings_label_national_cup_competitions') : 'Länderübergreifende Pokal-Wettbewerbe';
$helpComp = hasMessage('settings_label_national_cup_competitions_help') ? getMessage('settings_label_national_cup_competitions_help') : 'Format: Wettbewerbsname|Land1,Land2; Beispiel: Copa Libertadores|BR,AR';
echo '<form method="post" class="form-horizontal">';
echo '<div class="control-group"><label class="control-label">' . escapeOutput($lblCountry) . '</label><div class="controls">';
echo '<input type="text" name="national_cup_country_names" style="width:min(100%,600px)" value="' . escapeOutput($cn) . '"/>';
echo '<p class="help-block">' . escapeOutput($helpCountry) . '</p>';
echo '</div></div>';
echo '<div class="control-group"><label class="control-label">' . escapeOutput($lblComp) . '</label><div class="controls">';
echo '<input type="text" name="national_cup_competitions" style="width:min(100%,600px)" value="' . escapeOutput($cg) . '"/>';
echo '<p class="help-block">' . escapeOutput($helpComp) . '</p>';
echo '</div></div>';
echo '<div class="form-actions"><button class="btn btn-primary" type="submit" name="save_ncup_cfg" value="1">Speichern</button></div>';
echo '</form>';
echo '<form method="post" style="margin:10px 0 16px 0;">';
echo '<button class="btn btn-warning" type="submit" name="sync_ncup_names" value="1">Aktuelle Saison: Cup-Namen mit Konfiguration synchronisieren</button>';
echo '</form>';
echo '<form method="post" style="margin:10px 0 16px 0;">';
echo '<button class="btn btn-info" type="submit" name="sync_cup_awards_zero" value="1" onclick="return confirm(\'Alle cup-Zeilen ohne Prämie (Summe = 0) auf die Standardwerte 2,5M / 1M / 150k setzen?\');">Cup-Prämien: fehlende Beträge auf Standard setzen</button>';
echo '<p class="help-block" style="margin-top:6px;">Betrifft z. B. manuell angelegte Einträge (Copa Libertadores mit 0/0/0). Bereits gesetzte Prämien bleiben unverändert.</p>';
echo '</form>';

echo '<h3>Vorschau Teilnehmer/Zuordnung</h3>';
if (class_exists('NationalCupService')) {
	$rows = NationalCupService::getCompetitionPreview($db);
	echo '<table class="table table-striped table-bordered"><thead><tr><th>Wettbewerb</th><th>Länder</th><th>Ligen</th><th>Teams</th></tr></thead><tbody>';
	if (!count($rows)) {
		echo '<tr><td colspan="4" class="muted">Keine Konfiguration erkannt.</td></tr>';
	}
	foreach ($rows as $r) {
		echo '<tr>';
		echo '<td>' . escapeOutput((string) ($r['name'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput(implode(', ', (array) ($r['countries'] ?? array()))) . '</td>';
		echo '<td>' . (int) ($r['league_count'] ?? 0) . '</td>';
		echo '<td>' . (int) ($r['team_count'] ?? 0) . '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}

