<?php

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo createErrorMessage(getMessage('alert_error_title'), getMessage('error_access_denied'), true);
	return;
}

echo '<h1>' . escapeOutput(getMessage('liveticker-context-qa_navlabel')) . '</h1>';
echo '<p class="lead">Prüft aktive Spielberichtsmeldungen auf widersprüchliche Fakten, fehlende Kontextbedingungen und Dubletten.</p>';

if (!class_exists('LivetickerTextContextService') || !LivetickerTextContextService::schemaAvailable($db)) {
	echo createErrorMessage(getMessage('alert_error_title'), 'Die Liveticker-Kontextmigration fehlt. Bitte die Datenbankmigrationen bis 202608100002 ausführen.', true);
	return;
}

$rows = array();
$result = $db->querySelect(
	'id,aktion,nachricht,context_hard,context_soft,variant_group,length_type,intensity,selection_weight',
	'spiel_text',
	'`active`=1 ORDER BY aktion ASC,id ASC'
);
while ($row = $result->fetch_array(MYSQLI_ASSOC)) {
	$rows[] = $row;
}
$result->free();

$issues = array();
$contextual = 0;
$categoryCounts = array();
foreach ($rows as $row) {
	$category = (string) $row['aktion'];
	$text = (string) $row['nachricht'];
	$categoryCounts[$category] = ($categoryCounts[$category] ?? 0) + 1;
	$hardRaw = trim((string) $row['context_hard']);
	$softRaw = trim((string) $row['context_soft']);
	$hard = $hardRaw !== '' ? json_decode($hardRaw, true) : array();
	$soft = $softRaw !== '' ? json_decode($softRaw, true) : array();
	if (($hardRaw !== '' && !is_array($hard)) || ($softRaw !== '' && !is_array($soft))) {
		$issues[] = array($row, 'Ungültiges Kontext-JSON');
		continue;
	}
	$hard = is_array($hard) ? $hard : array();
	$soft = is_array($soft) ? $soft : array();
	$combinedContext = array_merge($soft, $hard);
	if ($category === 'Taktik_Ueberladung_links' && empty($combinedContext['attack_side'])) {
		$combinedContext['attack_side'] = array('left', 'left_halfspace');
	} elseif ($category === 'Taktik_Ueberladung_rechts' && empty($combinedContext['attack_side'])) {
		$combinedContext['attack_side'] = array('right', 'right_halfspace');
	}
	if ($hardRaw !== '' || $softRaw !== '') $contextual++;
	$lower = mb_strtolower($text, 'UTF-8');
	if (preg_match('/(?:^|\s)\d{1,2}:\d{1,2}(?:\s|[.!?,]|$)/u', $text)) {
		$issues[] = array($row, 'Fest eingebauter Spielstand');
	}
	if (preg_match('/\b(?:in der|nach) \d{1,3}\. minute\b/ui', $text)) {
		$issues[] = array($row, 'Fest eingebaute Spielminute');
	}
	if (preg_match('/\bausgleich(?:!|stor|streffer|strefferin|en|t)?\b|\bausgleicht\b/u', $lower)
			&& !preg_match('/\bindividuell ausgleichen\b|\bmismatch ausgleichen\b|\bausgeglichen\b/u', $lower)
			&& empty($combinedContext['score_effect'])) {
		$issues[] = array($row, 'Ausgleich behauptet, aber score_effect fehlt');
	}
	if (preg_match('/\bheimfans|heimpublikum|eigene fans|stadion explodiert|stadion steht kopf\b/u', $lower)
			&& empty($combinedContext['event_team'])) {
		$issues[] = array($row, 'Heimatmosphäre behauptet, aber event_team fehlt');
	}
	if (preg_match('/\brechte(?:n|r)? seite|rechten halbraum|über rechts\b/u', $lower)
			&& empty($combinedContext['attack_side'])) {
		$issues[] = array($row, 'Rechte Angriffsseite erwähnt, aber attack_side fehlt');
	}
	if (preg_match('/\blinke(?:n|r)? seite|linken halbraum|über links\b/u', $lower)
			&& empty($combinedContext['attack_side'])) {
		$issues[] = array($row, 'Linke Angriffsseite erwähnt, aber attack_side fehlt');
	}
	if (preg_match('/\b(?:an|gegen|vom|von dem|trifft)\s+(?:den|dem)?\s*pfosten\b|\bpfostentreffer\b|\bpfostenkracher\b/u', $lower)
			&& !preg_match('/\b(?:kurzen|kurzer|langen|langer|ersten|zweiten)\s+pfosten\b|\bam pfosten vorbei\b|\bpfosten vorbei\b/u', $lower)
			&& strpos($lower, 'pfosten oder latte') === false
			&& $category !== 'Torwart_Kollision_Pfosten'
			&& empty($combinedContext['frame_part'])) {
		$issues[] = array($row, 'Pfosten erwähnt, aber frame_part fehlt');
	}
	if (preg_match('/\b(?:an|gegen|von|von der|trifft)\s+(?:die|der)?\s*(?:latte|querlatte)\b|\blattenkracher\b|\blatten(?:treffer)?\b/u', $lower)
			&& !preg_match('/\büber die (?:latte|querlatte)\b|\bunter die (?:latte|querlatte)\b/u', $lower)
			&& strpos($lower, 'pfosten oder latte') === false
			&& empty($combinedContext['frame_part'])) {
		$issues[] = array($row, 'Latte erwähnt, aber frame_part fehlt');
	}
}

$duplicates = 0;
$dupResult = @$db->connection->query(
	"SELECT COUNT(*) AS amount FROM (SELECT 1 FROM spiel_text WHERE active=1 GROUP BY aktion,nachricht HAVING COUNT(*)>1) d"
);
if ($dupResult && ($dupRow = $dupResult->fetch_array())) $duplicates = (int) $dupRow['amount'];
if ($dupResult) $dupResult->free();

$expectedMinimumForCategory = function ($category) {
	$category = (string) $category;
	if (strpos($category, 'Taktik_') === 0 || strpos($category, 'Formation_') === 0
			|| strpos($category, 'Spielphase_') === 0
			|| strpos($category, 'Taktikaenderung_Wirkung_') === 0) {
		return 15;
	}
	return 20;
};
$lowCategories = array_filter($categoryCounts, function ($count, $category) use ($expectedMinimumForCategory) {
	return (int) $count < $expectedMinimumForCategory($category);
}, ARRAY_FILTER_USE_BOTH);
echo '<div class="row">';
foreach (array(
	array('Aktive Texte', count($rows), 'primary'),
	array('Kategorien', count($categoryCounts), 'info'),
	array('Kontextmarkiert', $contextual, 'success'),
	array('QA-Warnungen', count($issues), count($issues) ? 'danger' : 'success'),
	array('Dubletten-Gruppen', $duplicates, $duplicates ? 'warning' : 'success'),
	array('Kategorien unter 20 Texten', count($lowCategories), count($lowCategories) ? 'warning' : 'success'),
) as $item) {
	echo '<div class="col-md-2"><div class="panel panel-' . $item[2] . '"><div class="panel-heading">'
		. escapeOutput($item[0]) . '</div><div class="panel-body"><strong style="font-size:24px">'
		. (int) $item[1] . '</strong></div></div></div>';
}
echo '</div>';

if (count($issues)) {
	echo '<h2>Warnungen</h2><div class="table-responsive"><table class="table table-striped table-condensed">'
		. '<thead><tr><th>ID</th><th>Kategorie</th><th>Befund</th><th>Text</th></tr></thead><tbody>';
	foreach (array_slice($issues, 0, 250) as $issue) {
		$row = $issue[0];
		echo '<tr><td>' . (int) $row['id'] . '</td><td>' . escapeOutput($row['aktion']) . '</td><td>'
			. escapeOutput($issue[1]) . '</td><td>' . escapeOutput($row['nachricht']) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

echo '<h2>Kategorieabdeckung</h2><div class="table-responsive"><table class="table table-striped table-condensed">'
	. '<thead><tr><th>Kategorie</th><th>Aktive Texte</th><th>Status</th></tr></thead><tbody>';
foreach ($categoryCounts as $category => $count) {
	$minimum = $expectedMinimumForCategory($category);
	$status = $count < $minimum ? 'Prüfen' : 'OK';
	echo '<tr><td>' . escapeOutput($category) . '</td><td>' . (int) $count . '</td><td>' . escapeOutput($status) . '</td></tr>';
}
echo '</tbody></table></div>';

?>
