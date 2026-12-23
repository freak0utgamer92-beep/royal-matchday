<?php
/**
 * Zentrale Übersicht für den produktiven Standard-Liveticker.
 *
 * Die eigentliche Pflege bleibt bei der vorhandenen spiel_text-Entität.
 * Diese Seite bündelt Bestand, Vorschau, Import, Testsimulation und Diagnose,
 * ohne ein zweites Commentary-Schema anzulegen oder zur Laufzeit zu aktivieren.
 */

if (!$admin['r_admin'] && !$admin['r_pr'] && !$admin['r_daten']) {
	throw new AccessDeniedException(AccessDeniedException::$TYPE_FEATURE);
}

if (!class_exists('LivetickerCoverageDiagnosticsService', false)) {
	require_once BASE_FOLDER . '/classes/services/LivetickerCoverageDiagnosticsService.class.php';
}

$totalTexts = 0;
$totalActions = 0;
$contextTexts = 0;
$duplicateTexts = 0;

try {
	$result = $db->querySelect(
		'COUNT(*) AS total, COUNT(DISTINCT aktion) AS actions',
		'spiel_text',
		'`active`=1 AND id > %d',
		0
	);
	if ($row = $result->fetch_array()) {
		$totalTexts = (int) $row['total'];
		$totalActions = (int) $row['actions'];
	}
	$result->free();

	$result = $db->querySelect(
		'COUNT(*) AS total',
		'spiel_text',
		"`active`=1 AND ((competition_type <> '%s' AND competition_type <> '') OR (competition_phase <> '%s' AND competition_phase <> ''))",
		array('all', 'all')
	);
	if ($row = $result->fetch_array()) {
		$contextTexts = (int) $row['total'];
	}
	$result->free();

	$sql = "SELECT COUNT(*) AS total FROM (
		SELECT aktion, nachricht, competition_type, competition_phase
		FROM spiel_text
		WHERE `active`=1
		GROUP BY aktion, nachricht, competition_type, competition_phase
		HAVING COUNT(*) > 1
	) duplicate_liveticker_texts";
	$result = $db->connection->query($sql);
	if ($result && ($row = $result->fetch_array())) {
		$duplicateTexts = (int) $row['total'];
	}
	if ($result) {
		$result->free();
	}
} catch (Exception $e) {
	// Die Diagnose darunter zeigt strukturelle Probleme detaillierter an.
}

echo '<h1>Standard-Liveticker</h1>';
echo '<p class="lead">Eine produktive Matchpipeline: Simulation &rarr; <code>spiel_text</code> &rarr; <code>matchreport</code> &rarr; Liveticker und Spielbericht. Match Commentary V2 wird nicht verwendet.</p>';

echo '<div class="row-fluid" style="margin:18px 0">';
$cards = array(
	array($totalTexts, 'Liveticker-Texte', 'info'),
	array($totalActions, 'Aktionstypen', 'success'),
	array($contextTexts, 'Wettbewerbs-/Phasentexte', 'warning'),
	array($duplicateTexts, 'Doppelte Textgruppen', $duplicateTexts ? 'important' : 'success'),
);
foreach ($cards as $card) {
	echo '<div class="span3"><div class="well" style="text-align:center;min-height:92px">';
	echo '<div style="font-size:30px;font-weight:bold">' . (int) $card[0] . '</div>';
	echo '<div><span class="label label-' . escapeOutput($card[2]) . '">' . escapeOutput($card[1]) . '</span></div>';
	echo '</div></div>';
}
echo '</div>';

echo '<div class="well">';
echo '<h3>Verwaltung und Prüfung</h3>';
echo '<p>Alle Schaltflächen arbeiten mit dem vorhandenen Standard-Liveticker. Es wird keine V2-Tabelle erzeugt oder aktiviert.</p>';
echo '<p>';
echo '<a class="btn btn-primary" href="?site=matchtext"><i class="icon-pencil icon-white"></i> Texte bearbeiten</a> ';
echo '<a class="btn" href="?site=liveticker-import"><i class="icon-upload"></i> Texte importieren</a> ';
echo '<a class="btn" href="?site=matchticker-icons"><i class="icon-picture"></i> Icons verwalten</a> ';
echo '<a class="btn btn-success" href="?site=simulationtest"><i class="icon-play icon-white"></i> Testsimulation &amp; Vorschau</a>';
echo '</p>';
echo '</div>';

echo '<div class="row-fluid">';
echo '<div class="span6"><div class="well">';
echo '<h3>Beispiel: So entsteht eine Meldung</h3>';
echo '<ol>';
echo '<li>Die Match Engine erzeugt genau ein Ereignis, zum Beispiel <code>Tor_mit_vorlage</code>.</li>';
echo '<li>Der Standard-Liveticker wählt einen passenden Text aus <code>spiel_text</code> nach Wettbewerb und Phase.</li>';
echo '<li>Spieler, Minute, Spielstand und aktive Mannschaft werden einmal in <code>matchreport</code> gespeichert.</li>';
echo '<li>Timeline, Statistik und Spielbericht lesen dasselbe gespeicherte Ereignis.</li>';
echo '</ol>';
echo '<p><strong>Beispieltext:</strong> <code>{sp1}</code> trifft nach Vorlage von <code>{sp2}</code>.</p>';
echo '<p><strong>Vorschau:</strong> Jamal Musiala trifft nach Vorlage von Joshua Kimmich.</p>';
echo '</div></div>';
echo '<div class="span6"><div class="well">';
echo '<h3>Ergebnis als einzige Wahrheit</h3>';
echo '<p>Das endgültige Ergebnis wird von der Match Engine gespeichert. Verlängerung und Elfmeterschießen gehören zu diesem Abschluss. Der Liveticker erklärt den Verlauf, berechnet oder korrigiert das Resultat aber nicht nachträglich.</p>';
echo '<p>Fehlt für einen Aktionstyp ein Text, bleibt das Ergebnis trotzdem gültig. Die fehlende Abdeckung erscheint unten und kann anschließend gezielt ergänzt werden.</p>';
echo '</div></div>';
echo '</div>';

echo '<h2>Spielerrollen je neuer Textkategorie</h2>';
echo '<p>Diese feste Zuordnung zeigt, welche reale Szenenrolle hinter <code>{sp1}</code> bis <code>{sp4}</code> steht. So bleiben importierte Texte und Match Engine logisch deckungsgleich.</p>';
if (class_exists('StandardMatchEventService')) {
	$roleRows = StandardMatchEventService::roleHelp();
	echo '<table class="table table-striped table-bordered"><thead><tr><th>Textkategorie</th><th>sp1</th><th>sp2</th><th>sp3</th><th>sp4</th></tr></thead><tbody>';
	foreach ($roleRows as $category => $roles) {
		echo '<tr><td><code>' . escapeOutput((string) $category) . '</code></td>';
		foreach (array('sp1', 'sp2', 'sp3', 'sp4') as $slot) {
			echo '<td>' . escapeOutput((string) ($roles[$slot] ?? '–')) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

echo '<h2>Abdeckung des Standard-Livetickers</h2>';
echo '<p>Die Diagnose vergleicht von der Simulation verwendete Aktionstypen, vorhandene Texte und die tatsächlich ausgelösten Meldungen der letzten Spiele.</p>';

try {
	$report = LivetickerCoverageDiagnosticsService::buildReport($db, 250, 0);
	LivetickerCoverageDiagnosticsService::renderHtml($report, '', true);
} catch (Exception $e) {
	echo createErrorMessage(
		getMessage('alert_error_title'),
		'Die Liveticker-Diagnose konnte nicht geladen werden: ' . escapeOutput($e->getMessage()),
		true
	);
}
