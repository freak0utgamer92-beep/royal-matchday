<?php

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('ImportGovernanceService')) {
	require_once BASE_FOLDER . '/classes/services/ImportGovernanceService.class.php';
}

$dashboard = ImportGovernanceService::getDashboard($db);

echo '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">';
echo '<div><h1>Importer &amp; externe Daten</h1>';
echo '<p class="muted">Zentrale Übersicht für Importwarteschlange, externe IDs, Mapping und Feld-Eigentümerschaft. Karriereende/Tod ist bewusst nicht enthalten und kommt später separat.</p></div>';
echo '<div><a class="btn btn-primary" href="index.php?site=database-migrations">Datenbank-Migrationen öffnen</a></div>';
echo '</div>';
if (!empty($admin['r_admin'])) {
	echo '<p><a href="?site=rmd-admin-notes&amp;target=import">Interne Notizen zur Importzentrale</a></p>';
}

if (empty($dashboard['tables_ready'])) {
	echo createWarningMessage(
		'Migration ausstehend',
		'Bitte Migration 202607280010 ausführen. Danach stehen Importwarteschlange, Mapping und Feldschutz aktiv zur Verfügung.'
	);
}

echo '<div class="row" style="margin-bottom:16px">';
$cards = array(
	array('Importläufe', (int) $dashboard['queue_total'], 'info'),
	array('Nicht zugeordnet', (int) $dashboard['queue_unmapped'], ((int) $dashboard['queue_unmapped'] > 0 ? 'warning' : 'success')),
	array('Konflikte', (int) $dashboard['queue_conflicts'], ((int) $dashboard['queue_conflicts'] > 0 ? 'danger' : 'success')),
	array('Externe Mappings', (int) $dashboard['mappings'], 'info'),
);
foreach ($cards as $card) {
	echo '<div class="col-md-3 col-sm-6" style="margin-bottom:8px"><div class="alert alert-' . $card[2]
		. '" style="margin:0;text-align:center"><strong style="font-size:23px">' . escapeOutput((string) $card[1])
		. '</strong><br>' . escapeOutput($card[0]) . '</div></div>';
}
echo '</div>';

echo '<div class="panel panel-info"><div class="panel-heading"><strong>So ist Punkt 18 gedacht</strong></div><div class="panel-body">';
echo '<div class="row">';
echo '<div class="col-md-4"><h4>1. Vorschau statt Blindimport</h4><p>Ein Import soll zuerst zeigen: neu, geändert, nicht zugeordnet und Konflikt. Erst danach wird angewendet.</p></div>';
echo '<div class="col-md-4"><h4>2. Stabile Zuordnung</h4><p>Externe IDs werden mit internen Spielern, Vereinen oder Wettbewerben verbunden. Namensänderungen erzeugen dadurch keine Dubletten.</p></div>';
echo '<div class="col-md-4"><h4>3. Feld-Eigentum</h4><p>Marktwert, Stärke, Potenzial, Spielstil, Verträge und Historien bekommen klare Besitzer. Ein Import überschreibt nicht mehr alles blind.</p></div>';
echo '</div></div></div>';

echo '<div class="row">';
echo '<div class="col-md-6">';
echo '<div class="panel panel-default"><div class="panel-heading"><strong>Importwege und Verantwortlichkeit</strong></div><div class="panel-body">';
echo '<table class="table table-striped table-condensed"><thead><tr><th>Quelle</th><th>Darf pflegen</th><th>Darf nicht überschreiben</th></tr></thead><tbody>';
$sources = array(
	array('FMInside / FM Editor', 'Stärke, Potenzial, positionsbezogene Attribute, globale Attribute', 'Marktwert, Verträge, Vereinshistorie, Spielstil, manuelle Texte'),
	array('Transfermarkt', 'Marktwert, externe ID, Profil- und Zuordnungsdaten', 'interne Entwicklung, Verträge, Spielstil, Historien'),
	array('Reputationssync', 'Ruf- und Reputationssignale', 'Stärke, Marktwert, Potenzial, Vereinswechsel'),
	array('Admin / Spielsystem', 'manuelle Korrekturen, Historien, Verträge, Spielereignisse', 'wird nicht von externen Imports überstimmt'),
);
foreach ($sources as $row) {
	echo '<tr><td><strong>' . escapeOutput($row[0]) . '</strong></td><td>' . escapeOutput($row[1]) . '</td><td>' . escapeOutput($row[2]) . '</td></tr>';
}
echo '</tbody></table>';
echo '</div></div>';
echo '</div>';

echo '<div class="col-md-6">';
echo '<div class="panel panel-default"><div class="panel-heading"><strong>Mapping-Zusammenfassung</strong></div><div class="panel-body">';
if (!count($dashboard['mapping_summary'])) {
	echo '<p class="muted">Noch keine externen Mappings gespeichert. Nach den ersten Preview-/Importläufen erscheinen hier Quelle und Objekttyp.</p>';
} else {
	echo '<table class="table table-striped table-condensed"><thead><tr><th>Quelle</th><th>Typ</th><th>Anzahl</th></tr></thead><tbody>';
	foreach ($dashboard['mapping_summary'] as $row) {
		echo '<tr><td>' . escapeOutput($row['source']) . '</td><td>' . escapeOutput($row['entity_type']) . '</td><td>' . (int) $row['amount'] . '</td></tr>';
	}
	echo '</tbody></table>';
}
echo '</div></div>';
echo '</div>';
echo '</div>';

echo '<div class="panel panel-default"><div class="panel-heading"><strong>Feld-Eigentümerschaft</strong></div><div class="panel-body">';
echo '<p class="muted">Diese Regeln werden von neuen Importstrecken und bereits vom FM-Editor-Updatepfad beachtet. Geschützte Felder landen in der Vorschau beziehungsweise werden beim Update übersprungen.</p>';
echo '<table class="table table-striped table-condensed"><thead><tr><th>Quelle</th><th>Objekt</th><th>Feld</th><th>Besitzer</th><th>Regel</th><th>Erklärung</th></tr></thead><tbody>';
foreach ($dashboard['field_policies_preview'] as $row) {
	echo '<tr><td>' . escapeOutput($row['source']) . '</td><td>' . escapeOutput($row['entity_type']) . '</td><td><code>' . escapeOutput($row['field_name']) . '</code></td><td>'
		. escapeOutput($row['owner']) . '</td><td><span class="badge badge-' . (((string) $row['write_policy'] === 'allow') ? 'success' : (((string) $row['write_policy'] === 'protect') ? 'warning' : 'important')) . '">'
		. escapeOutput($row['write_policy']) . '</span></td><td><small>' . escapeOutput($row['description']) . '</small></td></tr>';
}
echo '</tbody></table>';
echo '</div></div>';

echo '<div class="panel panel-default"><div class="panel-heading"><strong>Bestehende Importseiten</strong></div><div class="panel-body">';
echo '<p class="muted">Die vorhandenen Importseiten bleiben erhalten. Diese Seite ist die neue Kontrollschicht darüber, nicht ein Ersatz für jede einzelne Spezialfunktion.</p>';
echo '<p>';
$links = array(
	'Transfermarkt Kader-Abgleich' => 'transfermarkt-squad-sync',
	'Teamsgenerator' => 'teamsgenerator',
	'Spielergenerator' => 'playersgenerator',
	'Nationalteams-Import' => 'nationalteams-import',
	'Sponsor-Bulk-Import' => 'sponsor-bulk-import',
	'Stadion-Bulk-Import' => 'stadiumbuilder-bulk-import',
	'Scoutingpool-Bulk-Import' => 'scouting-pool-bulk-import',
);
foreach ($links as $label => $site) {
	echo '<a class="btn btn-small" style="margin:0 6px 6px 0" href="index.php?site=' . escapeOutput($site) . '">' . escapeOutput($label) . '</a>';
}
echo '</p></div></div>';

?>
