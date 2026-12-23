<?php

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('TvRightsService')) {
	throw new Exception('TvRightsService missing');
}

TvRightsService::ensureSchema($db);

$flash = '';
$selectedSeason = trim((string) ($_REQUEST['tv_season'] ?? ''));
$selectedCountry = strtoupper(trim((string) ($_REQUEST['tv_country'] ?? '')));
if ($selectedSeason === '') {
	$selectedSeason = trim((string) ($league['saison'] ?? ''));
}

if (!empty($admin['r_demo']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$flash = '<p class="alert alert-danger">Im Demo-Modus sind keine Änderungen möglich.</p>';
}

if ($flash === '' && isset($_POST['tv_update_ranking'])) {
	TvRightsService::updateCountryRankingForSeasonName($db, $selectedSeason);
	$flash = '<p class="alert alert-success">Ranking für Saison ' . escapeOutput($selectedSeason) . ' wurde aktualisiert.</p>';
}
if ($flash === '' && isset($_POST['tv_update_ranking_all'])) {
	TvRightsService::updateCountryRankingForAllSeasons($db);
	$flash = '<p class="alert alert-success">5-Jahreswertung für alle Saisons neu berechnet.</p>';
}
if ($flash === '' && isset($_POST['tv_run_start_all'])) {
	TvRightsService::triggerSeasonStartForAllCountries($website, $db, $selectedSeason);
	$flash = '<p class="alert alert-success">TV-Vertragslauf/Auszahlung für alle Länder in Saison ' . escapeOutput($selectedSeason) . ' ausgeführt.</p>';
}
if ($flash === '' && isset($_POST['tv_save_balancing'])) {
	$cfgInput = isset($_POST['tvcfg']) && is_array($_POST['tvcfg']) ? $_POST['tvcfg'] : array();
	TvRightsService::saveConfigFromAdmin($db, $cfgInput);
	$flash = '<p class="alert alert-success">TV-Balancing gespeichert.</p>';
}
if ($flash === '' && isset($_POST['tv_save_base_values'])) {
	$baseInput = isset($_POST['tvbase']) && is_array($_POST['tvbase']) ? $_POST['tvbase'] : array();
	TvRightsService::saveBaseValuesFromAdmin($db, $baseInput);
	$flash = '<p class="alert alert-success">Startwerte pro Land gespeichert.</p>';
}

$seasons = array();
$rSeasons = $db->querySelect('name', 'saison', 'name IS NOT NULL ORDER BY id DESC');
while ($row = $rSeasons->fetch_array()) {
	$seasons[] = (string) $row['name'];
}
$rSeasons->free();
if ($selectedSeason === '' && count($seasons)) {
	$selectedSeason = (string) $seasons[0];
}
$knownCountries = TvRightsService::getKnownCountryCodes($db);
if ($selectedCountry !== '' && !in_array($selectedCountry, $knownCountries, true)) {
	$selectedCountry = '';
}
$countryNameByCode = array(
	'DE' => 'Deutschland',
	'EN' => 'England',
	'ES' => 'Spanien',
	'IT' => 'Italien',
	'FR' => 'Frankreich',
	'NL' => 'Niederlande',
	'TR' => 'Tuerkei',
	'PT' => 'Portugal',
	'BR' => 'Brasilien',
	'AR' => 'Argentinien',
	'US' => 'USA',
	'SA' => 'Saudi-Arabien',
);
if (class_exists('FederationDataService')) {
	$countryRows = FederationDataService::getFederationCountriesForSelect($db);
	foreach ($countryRows as $cr) {
		$cc = strtoupper(trim((string) ($cr['country_code'] ?? '')));
		$cn = trim((string) ($cr['name'] ?? ''));
		if ($cc !== '' && $cn !== '') $countryNameByCode[$cc] = $cn;
	}
}
$countryLabel = function ($cc) use ($countryNameByCode) {
	$cc = strtoupper(trim((string) $cc));
	if ($cc === '') return '';
	$name = isset($countryNameByCode[$cc]) ? $countryNameByCode[$cc] : $cc;
	return $name . ' (' . $cc . ')';
};

$rankingSeason = TvRightsService::getRankingSeason($db, $selectedSeason);
$ranking5y = TvRightsService::getRanking5Y($db, $selectedSeason);
$contracts = TvRightsService::getContracts($db, $selectedCountry);
$payouts = TvRightsService::getPayoutsForSeason($db, $selectedSeason, $selectedCountry);
$clubDetails = TvRightsService::getClubPayoutDetailsForSeason($db, $selectedSeason, $selectedCountry, 250);
$summary = TvRightsService::getCountryPayoutSummary($db, $selectedSeason, $selectedCountry);
$tvCfg = TvRightsService::getConfigForAdmin($db);
$tvBase = TvRightsService::getBaseValuesForAdmin($db);
$partnerBids = TvRightsService::getPartnerBidsForAdmin($db, $selectedCountry);
$ranking5yHistory = TvRightsService::getRanking5YHistory($db, $selectedSeason);

if ($selectedCountry !== '') {
	$rankingSeason = array_values(array_filter($rankingSeason, function ($r) use ($selectedCountry) {
		return strtoupper((string) ($r['country_code'] ?? '')) === $selectedCountry;
	}));
	$ranking5y = array_values(array_filter($ranking5y, function ($r) use ($selectedCountry) {
		return strtoupper((string) ($r['country_code'] ?? '')) === $selectedCountry;
	}));
}

echo '<h1>' . escapeOutput(hasMessage('tv-rights_navlabel') ? getMessage('tv-rights_navlabel') : 'TV-Rechte') . '</h1>';
echo '<p class="muted">TV-Controlling: Verbandskoeffizient als rollierende 5-Jahreswertung (CL/EL/ECL), inkl. Saison-Detailwerte.</p>';
echo $flash;

echo '<form method="post" class="form-inline" style="margin-bottom:12px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<label style="margin-right:8px;">Saison</label>';
echo '<select name="tv_season" class="form-control" style="margin-right:8px;">';
foreach ($seasons as $s) {
	echo '<option value="' . escapeOutput($s) . '"' . ($s === $selectedSeason ? ' selected' : '') . '>' . escapeOutput($s) . '</option>';
}
echo '</select>';
echo '<label style="margin:0 8px 0 12px;">Land</label>';
echo '<select name="tv_country" class="form-control" style="margin-right:8px;">';
echo '<option value="">Alle</option>';
foreach ($knownCountries as $cc) {
	echo '<option value="' . escapeOutput($cc) . '"' . ($cc === $selectedCountry ? ' selected' : '') . '>' . escapeOutput($countryLabel($cc)) . '</option>';
}
echo '</select>';
echo '<button type="submit" name="tv_reload" value="1" class="btn btn-default" style="margin-right:6px;">Anzeigen</button>';
echo '<button type="submit" name="tv_update_ranking" value="1" class="btn btn-warning" style="margin-right:6px;">Ranking neu berechnen</button>';
echo '<button type="submit" name="tv_update_ranking_all" value="1" class="btn btn-warning" style="margin-right:6px;">Alle Saisons neu berechnen</button>';
echo '<button type="submit" name="tv_run_start_all" value="1" class="btn btn-success">Vertrag+Auszahlung (alle Länder)</button>';
echo '</form>';

echo '<h3>Balancing / Einstellungen</h3>';
echo '<p class="muted"><strong>Tab 1:</strong> Grundeinstellungen &nbsp; <strong>Tab 2:</strong> Länder-Ranking &nbsp; <strong>Tab 3:</strong> TV-Verträge &nbsp; <strong>Tab 4:</strong> Verteilung</p>';
echo '<form method="post" class="row">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<input type="hidden" name="tv_season" value="' . escapeOutput($selectedSeason) . '" />';
echo '<input type="hidden" name="tv_country" value="' . escapeOutput($selectedCountry) . '" />';
echo '<div class="col-md-2"><label>TV-System aktiv</label><input class="form-control" type="number" min="0" max="1" name="tvcfg[system_enabled]" value="' . (int) $tvCfg['system_enabled'] . '"></div>';
echo '<div class="col-md-2"><label>Manueller Modus</label><input class="form-control" type="number" min="0" max="1" name="tvcfg[manual_mode]" value="' . (int) $tvCfg['manual_mode'] . '"></div>';
echo '<div class="col-md-2"><label>Start ab Saison-Seq</label><input class="form-control" type="number" name="tvcfg[season_start_seq]" value="' . (int) $tvCfg['season_start_seq'] . '"></div>';
echo '<div class="col-md-2"><label>Vertragsdauer (empfohlen 5)</label><input class="form-control" type="number" min="1" max="10" name="tvcfg[contract_duration_seasons]" value="' . (int) $tvCfg['contract_duration_seasons'] . '"></div>';
echo '<div class="col-md-2"><label>Verband %</label><input class="form-control" type="number" name="tvcfg[association_percent]" value="' . (int) $tvCfg['association_percent'] . '"></div>';
echo '<div class="col-md-2"><label>Clubs %</label><input class="form-control" type="number" name="tvcfg[clubs_percent]" value="' . (int) $tvCfg['clubs_percent'] . '"></div>';
echo '<div class="col-md-2"><label>Split Gleich %</label><input class="form-control" type="number" name="tvcfg[split_equal_percent]" value="' . (int) $tvCfg['split_equal_percent'] . '"></div>';
echo '<div class="col-md-2"><label>Split Tabelle %</label><input class="form-control" type="number" name="tvcfg[split_table_percent]" value="' . (int) $tvCfg['split_table_percent'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Split Leistung %</label><input class="form-control" type="number" name="tvcfg[split_performance_percent]" value="' . (int) $tvCfg['split_performance_percent'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Bid-Zufall Min %</label><input class="form-control" type="number" name="tvcfg[bid_random_min_pct]" value="' . (int) $tvCfg['bid_random_min_pct'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Bid-Zufall Max %</label><input class="form-control" type="number" name="tvcfg[bid_random_max_pct]" value="' . (int) $tvCfg['bid_random_max_pct'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Mult 1-2</label><input class="form-control" type="number" step="0.1" name="tvcfg[multiplier_rank_1_2]" value="' . (float) $tvCfg['multiplier_rank_1_2'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Mult 3-4</label><input class="form-control" type="number" step="0.1" name="tvcfg[multiplier_rank_3_4]" value="' . (float) $tvCfg['multiplier_rank_3_4'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Mult 5-6</label><input class="form-control" type="number" step="0.1" name="tvcfg[multiplier_rank_5_6]" value="' . (float) $tvCfg['multiplier_rank_5_6'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Mult 7-8</label><input class="form-control" type="number" step="0.1" name="tvcfg[multiplier_rank_7_8]" value="' . (float) $tvCfg['multiplier_rank_7_8'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Mult 9-10</label><input class="form-control" type="number" step="0.1" name="tvcfg[multiplier_rank_9_10]" value="' . (float) $tvCfg['multiplier_rank_9_10'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Mult Rest</label><input class="form-control" type="number" step="0.1" name="tvcfg[multiplier_rank_rest]" value="' . (float) $tvCfg['multiplier_rank_rest'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>UEFA-Regeln aktiv</label><input class="form-control" type="number" min="0" max="1" name="tvcfg[tv_coef_use_uefa_rules]" value="' . (int) $tvCfg['tv_coef_use_uefa_rules'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Conference einbeziehen</label><input class="form-control" type="number" min="0" max="1" name="tvcfg[tv_coef_include_ecl]" value="' . (int) $tvCfg['tv_coef_include_ecl'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Punkte Sieg Hauptphase</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_points_win_main]" value="' . (float) $tvCfg['tv_coef_points_win_main'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Punkte Remis Hauptphase</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_points_draw_main]" value="' . (float) $tvCfg['tv_coef_points_draw_main'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Punkte Niederlage Hauptphase</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_points_loss_main]" value="' . (float) $tvCfg['tv_coef_points_loss_main'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Punkte Sieg Quali/PO</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_points_win_qual]" value="' . (float) $tvCfg['tv_coef_points_win_qual'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Punkte Remis Quali/PO</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_points_draw_qual]" value="' . (float) $tvCfg['tv_coef_points_draw_qual'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>Punkte Niederlage Quali/PO</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_points_loss_qual]" value="' . (float) $tvCfg['tv_coef_points_loss_qual'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>KO-Bonus CL/Runde</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_bonus_cl_ko_round]" value="' . (float) $tvCfg['tv_coef_bonus_cl_ko_round'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>KO-Bonus EL/Runde</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_bonus_el_ko_round]" value="' . (float) $tvCfg['tv_coef_bonus_el_ko_round'] . '"></div>';
echo '<div class="col-md-2" style="margin-top:8px;"><label>KO-Bonus ECL/Runde</label><input class="form-control" type="number" step="0.1" name="tvcfg[tv_coef_bonus_ecl_ko_round]" value="' . (float) $tvCfg['tv_coef_bonus_ecl_ko_round'] . '"></div>';
echo '<div class="col-md-12" style="margin-top:10px;"><button type="submit" name="tv_save_balancing" value="1" class="btn btn-primary">Balancing speichern</button></div>';
echo '</form>';

echo '<h4 style="margin-top:16px;">Startwert pro Land (Basis für erste Deals)</h4>';
echo '<form method="post">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<input type="hidden" name="tv_season" value="' . escapeOutput($selectedSeason) . '" />';
echo '<input type="hidden" name="tv_country" value="' . escapeOutput($selectedCountry) . '" />';
echo '<table class="table table-bordered table-sm"><thead><tr><th>Land</th><th>Basiswert (EUR)</th></tr></thead><tbody>';
foreach ($tvBase as $cc => $baseVal) {
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel((string) $cc)) . '</td>';
	echo '<td><input class="form-control" type="number" min="0" step="1000000" name="tvbase[' . escapeOutput((string) $cc) . ']" value="' . (int) $baseVal . '"></td>';
	echo '</tr>';
}
echo '</tbody></table>';
echo '<button type="submit" name="tv_save_base_values" value="1" class="btn btn-primary">Startwerte speichern</button>';
echo '</form>';

echo '<h4 style="margin-top:16px;">TV-Sender Startgebote (Auktionsbasis)</h4>';
echo '<p class="muted">Finales Gebot = Startgebot × Länderfaktor × Zufall (Min/Max aus Balancing).</p>';
echo '<table class="table table-striped table-sm"><thead><tr><th>Land</th><th>Sender</th><th>Startgebot</th></tr></thead><tbody>';
if (!count($partnerBids)) {
	echo '<tr><td colspan="3" class="muted">Keine Daten.</td></tr>';
}
foreach ($partnerBids as $row) {
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel((string) ($row['country_code'] ?? ''))) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['partner_name'] ?? '')) . '</td>';
	echo '<td>' . number_format((float) ($row['base_bid'] ?? 0), 0, ',', '.') . ' EUR</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<h4>5-Jahreswertung Detail (rollierend, S-4 bis S)</h4>';
echo '<table class="table table-bordered table-sm">';
echo '<thead><tr><th>Land</th><th>S1</th><th>S2</th><th>S3</th><th>S4</th><th>S5</th><th>Gesamt</th><th>Rang</th><th>Multiplikator</th></tr></thead><tbody>';
if (!count($ranking5yHistory)) {
	echo '<tr><td colspan="9" class="muted">Keine Daten.</td></tr>';
}
foreach ($ranking5yHistory as $r5) {
	$cc = (string) ($r5['country_code'] ?? '');
	if ($selectedCountry !== '' && strtoupper($cc) !== $selectedCountry) continue;
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel($cc)) . '</td>';
	echo '<td>' . number_format((float) ($r5['s1'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($r5['s2'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($r5['s3'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($r5['s4'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($r5['s5'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($r5['points_5y'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . (int) ($r5['rank_pos'] ?? 0) . '</td>';
	echo '<td>' . number_format((float) ($r5['multiplier'] ?? 0), 2, ',', '.') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<div class="row" style="margin-bottom:10px;">';
echo '<div class="col-md-3"><div class="well well-sm"><strong>Vertragssumme p.a.</strong><br>' . number_format((float) ($summary['contract_annual_total'] ?? 0), 0, ',', '.') . ' EUR</div></div>';
echo '<div class="col-md-3"><div class="well well-sm"><strong>Verbandsanteil</strong><br>' . number_format((float) ($summary['federation_total'] ?? 0), 0, ',', '.') . ' EUR</div></div>';
echo '<div class="col-md-3"><div class="well well-sm"><strong>Vereinsanteil gesamt</strong><br>' . number_format((float) ($summary['clubs_total'] ?? 0), 0, ',', '.') . ' EUR</div></div>';
echo '<div class="col-md-3"><div class="well well-sm"><strong>Split (50/30/20)</strong><br>'
	. number_format((float) ($summary['clubs_equal'] ?? 0), 0, ',', '.') . ' / '
	. number_format((float) ($summary['clubs_table'] ?? 0), 0, ',', '.') . ' / '
	. number_format((float) ($summary['clubs_performance'] ?? 0), 0, ',', '.') . ' EUR</div></div>';
echo '</div>';

echo '<h3>Verbandskoeffizient 5-Jahreswertung (Referenz: Saison ' . escapeOutput($selectedSeason) . ')' . ($selectedCountry ? ' – ' . escapeOutput($countryLabel($selectedCountry)) : '') . '</h3>';
echo '<table class="table table-striped table-sm">';
echo '<thead><tr><th>#</th><th>Land</th><th>Punkte 5Y</th><th>Multiplikator</th></tr></thead><tbody>';
if (!count($ranking5y)) {
	echo '<tr><td colspan="4" class="muted">Keine Daten.</td></tr>';
}
foreach ($ranking5y as $row) {
	echo '<tr>';
	echo '<td>' . (int) ($row['rank_pos'] ?? 0) . '</td>';
	echo '<td>' . escapeOutput($countryLabel((string) ($row['country_code'] ?? ''))) . '</td>';
	echo '<td>' . number_format((float) ($row['points_5y'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($row['multiplier'] ?? 0), 2, ',', '.') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<h3>Saisonpunkte (nur Detail je Saison, nicht Haupt-Ranking)</h3>';
echo '<table class="table table-bordered table-sm">';
echo '<thead><tr><th>Land</th><th>Rohpunkte</th><th>Teams</th><th>Normiert</th><th>Rank</th></tr></thead><tbody>';
if (!count($rankingSeason)) {
	echo '<tr><td colspan="5" class="muted">Keine Daten.</td></tr>';
}
foreach ($rankingSeason as $row) {
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel((string) ($row['country_code'] ?? ''))) . '</td>';
	echo '<td>' . number_format((float) ($row['points_raw'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . (int) ($row['teams_count'] ?? 0) . '</td>';
	echo '<td>' . number_format((float) ($row['points_norm'] ?? 0), 3, ',', '.') . '</td>';
	echo '<td>' . (int) ($row['rank_pos'] ?? 0) . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<h3>Aktive / letzte TV-Verträge</h3>';
echo '<table class="table table-striped table-sm">';
echo '<thead><tr><th>Land</th><th>Partner</th><th>Start</th><th>Dauer</th><th>Wert p.a.</th><th>Verband %</th><th>Vereine %</th></tr></thead><tbody>';
if (!count($contracts)) {
	echo '<tr><td colspan="7" class="muted">Keine Verträge.</td></tr>';
}
foreach ($contracts as $row) {
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel((string) ($row['country_code'] ?? ''))) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['tv_partner'] ?? '')) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['start_season_name'] ?? '')) . '</td>';
	echo '<td>' . (int) ($row['duration_seasons'] ?? 0) . '</td>';
	echo '<td>' . number_format((float) ($row['annual_value'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($row['association_share_pct'] ?? 0), 1, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($row['club_share_pct'] ?? 0), 1, ',', '.') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<h3>Auszahlungen Saison ' . escapeOutput($selectedSeason) . ($selectedCountry ? ' (' . escapeOutput($countryLabel($selectedCountry)) . ')' : '') . '</h3>';
echo '<h4>Verbände</h4>';
echo '<table class="table table-bordered table-sm"><thead><tr><th>Land</th><th>Verband-ID</th><th>Betrag</th><th>Vertrag-ID</th></tr></thead><tbody>';
if (!count($payouts['federation'])) {
	echo '<tr><td colspan="4" class="muted">Keine Auszahlungen.</td></tr>';
}
foreach ($payouts['federation'] as $row) {
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel((string) ($row['country_code'] ?? ''))) . '</td>';
	echo '<td>' . (int) ($row['federation_id'] ?? 0) . '</td>';
	echo '<td>' . number_format((float) ($row['amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . (int) ($row['contract_id'] ?? 0) . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<h4>Vereine (Drilldown, Top 250)</h4>';
echo '<table class="table table-striped table-sm"><thead><tr><th>Land</th><th>Liga</th><th>Verein</th><th>Gleich</th><th>Tabelle</th><th>Leistung</th><th>Gesamt</th></tr></thead><tbody>';
if (!count($clubDetails)) {
	echo '<tr><td colspan="7" class="muted">Keine Auszahlungen.</td></tr>';
}
foreach ($clubDetails as $row) {
	echo '<tr>';
	echo '<td>' . escapeOutput($countryLabel((string) ($row['country_code'] ?? ''))) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['league_name'] ?? ('#' . (int) ($row['league_id'] ?? 0))) ) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['team_name'] ?? ('#' . (int) ($row['team_id'] ?? 0))) ) . '</td>';
	echo '<td>' . number_format((float) ($row['equal_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($row['table_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($row['performance_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($row['total_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

?>
