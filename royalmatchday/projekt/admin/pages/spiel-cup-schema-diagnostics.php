<?php
/******************************************************
 * Admin: Diagnose spiel ↔ Cup (Spalten, Probes, Dry-Run-SQL).
 * Hilft bei „Unknown column 'm.pokalname'“ / Schema-Mismatch.
 ******************************************************/

$page = isset($adminpage['spiel-cup-schema-diagnostics']) ? json_decode($adminpage['spiel-cup-schema-diagnostics'], true) : array('permissionrole' => 'r_spiele');
if (!is_array($page)) {
	$page = array('permissionrole' => 'r_spiele');
}
if (!isset($page['permissionrole'])) {
	$page['permissionrole'] = 'r_spiele';
}

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('MatchesDataService')) {
	throw new Exception('MatchesDataService not available.');
}

MatchesDataService::resetSpielSchemaRuntimeCache();
$diag = MatchesDataService::getSpielCupSchemaDiagnostics($db);

echo '<h1>' . escapeOutput(getMessage('spiel_cup_schema_diag_title')) . '</h1>';
echo '<p class="text-muted">' . escapeOutput(getMessage('spiel_cup_schema_diag_intro')) . '</p>';
echo '<p class="small">' . escapeOutput(getMessage('spiel_cup_schema_diag_cache_hint')) . '</p>';
echo '<p><a class="btn btn-sm btn-outline-secondary" href="index.php?site=cup-match-diagnostics">' . escapeOutput(getMessage('cup-match-diagnostics_navlabel')) . '</a> ';
echo '<a class="btn btn-sm btn-outline-secondary" href="index.php?site=fix-cup-matches">' . escapeOutput(getMessage('fix-cup-matches_navlabel')) . '</a></p>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_db')) . '</h2>';
echo '<table class="table table-sm table-bordered"><tbody>';
echo '<tr><th scope="row">' . escapeOutput(getMessage('spiel_cup_schema_diag_col_database')) . '</th><td><code>' . escapeOutput((string) ($diag['database_name'] ?? '')) . '</code></td></tr>';
echo '<tr><th scope="row">' . escapeOutput(getMessage('spiel_cup_schema_diag_col_spiel_cols')) . '</th><td>' . (int) ($diag['spiel_column_count'] ?? 0) . '</td></tr>';
echo '</tbody></table>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_probe')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('spiel_cup_schema_diag_probe_help')) . '</p>';
echo '<table class="table table-sm table-bordered"><thead><tr><th>spiel.…</th><th>' . escapeOutput(getMessage('spiel_cup_schema_diag_probe_usable')) . '</th></tr></thead><tbody>';
foreach ((array) ($diag['probe_flags'] ?? array()) as $col => $ok) {
	echo '<tr><td><code>' . escapeOutput((string) $col) . '</code></td><td>' . ($ok ? '<span class="text-success">ja</span>' : '<span class="text-muted">nein</span>') . '</td></tr>';
}
echo '</tbody></table>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_matchlist')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('spiel_cup_schema_diag_matchlist_help')) . '</p>';
echo '<table class="table table-sm table-bordered"><thead><tr><th>M.…</th><th>' . escapeOutput(getMessage('spiel_cup_schema_diag_probe_usable')) . '</th></tr></thead><tbody>';
foreach ((array) ($diag['match_list_selectable'] ?? array()) as $col => $ok) {
	echo '<tr><td><code>' . escapeOutput((string) $col) . '</code></td><td>' . ($ok ? '<span class="text-success">ja</span>' : '<span class="text-muted">nein</span>') . '</td></tr>';
}
echo '</tbody></table>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_select')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('spiel_cup_schema_diag_select_help')) . '</p>';
echo '<table class="table table-sm table-bordered"><thead><tr><th>Ausdruck (SELECT)</th><th>Alias</th></tr></thead><tbody>';
foreach ((array) ($diag['appendSpielCupSelectColumns'] ?? array()) as $row) {
	echo '<tr><td style="white-space:pre-wrap;word-break:break-word;"><code>' . escapeOutput((string) ($row['expr'] ?? '')) . '</code></td><td><code>' . escapeOutput((string) ($row['alias'] ?? '')) . '</code></td></tr>';
}
echo '</tbody></table>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_group')) . '</h2>';
echo '<table class="table table-sm table-bordered"><thead><tr><th>Ausdruck</th><th>Alias</th></tr></thead><tbody>';
foreach ((array) ($diag['appendSpielCupGroupColumn'] ?? array()) as $row) {
	echo '<tr><td style="white-space:pre-wrap;word-break:break-word;"><code>' . escapeOutput((string) ($row['expr'] ?? '')) . '</code></td><td><code>' . escapeOutput((string) ($row['alias'] ?? '')) . '</code></td></tr>';
}
echo '</tbody></table>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_from')) . '</h2>';
echo '<pre style="white-space:pre-wrap;word-break:break-word;font-size:11px;background:#f8f9fa;padding:12px;border:1px solid #dee2e6;border-radius:4px;">' . escapeOutput((string) ($diag['from_clause'] ?? '')) . '</pre>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_dry')) . '</h2>';
$dryOk = $diag['dry_run_ok'];
if ($dryOk === true) {
	echo '<p class="text-success">' . escapeOutput(getMessage('spiel_cup_schema_diag_dry_ok')) . '</p>';
} elseif ($dryOk === false) {
	echo '<p class="text-danger"><strong>' . escapeOutput(getMessage('spiel_cup_schema_diag_dry_fail')) . '</strong> ' . escapeOutput((string) ($diag['dry_run_error'] ?? '')) . '</p>';
} else {
	echo '<p class="text-muted">' . escapeOutput(getMessage('spiel_cup_schema_diag_dry_skip')) . '</p>';
}
echo '<pre style="white-space:pre-wrap;word-break:break-word;font-size:11px;background:#fff3cd;padding:12px;border:1px solid #ffc107;border-radius:4px;">' . escapeOutput((string) ($diag['dry_run_sql'] ?? '')) . '</pre>';

echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('spiel_cup_schema_diag_section_allcols')) . '</h2>';
$all = (array) ($diag['spiel_columns'] ?? array());
echo '<p class="small text-muted">' . escapeOutput(getMessage('spiel_cup_schema_diag_allcols_help')) . '</p>';
echo '<pre style="white-space:pre-wrap;word-break:break-word;font-size:11px;background:#f8f9fa;padding:12px;border:1px solid #dee2e6;border-radius:4px;">' . escapeOutput(implode(', ', $all)) . '</pre>';
