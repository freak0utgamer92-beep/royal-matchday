<?php

$mainTitle = hasMessage('intcomp_tv_rights_navlabel') ? getMessage('intcomp_tv_rights_navlabel') : 'Internationale TV-Rechte';
echo '<h1>' . escapeOutput($mainTitle) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('InternationalCompetitionService')) {
	throw new Exception('InternationalCompetitionService missing');
}

InternationalCompetitionService::ensureSchema($db);

$selectedSeasonId = isset($_REQUEST['season_id']) ? (int) $_REQUEST['season_id'] : 0;
if ($selectedSeasonId < 1) {
	$sr = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
	$srow = $sr->fetch_array();
	$sr->free();
	$selectedSeasonId = (int) ($srow['id'] ?? 0);
}

$seasons = array();
$rs = $db->querySelect('id,name', 'saison', '1=1 ORDER BY id DESC', array(), 100);
while ($row = $rs->fetch_array()) $seasons[] = $row;
$rs->free();

echo '<form method="get" class="form-inline" style="margin-bottom:10px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<label style="margin-right:8px;">Saison</label>';
echo '<select name="season_id" class="form-control" style="margin-right:8px;">';
foreach ($seasons as $s) {
	$sid = (int) ($s['id'] ?? 0);
	echo '<option value="' . $sid . '"' . ($sid === $selectedSeasonId ? ' selected' : '') . '>' . escapeOutput((string) ($s['name'] ?? ('#' . $sid))) . '</option>';
}
echo '</select>';
echo '<button class="btn btn-default" type="submit">Anzeigen</button>';
echo '</form>';

$contracts = array();
$rc = $db->querySelect('*', InternationalCompetitionService::T_TV_CONTRACT, '1=1 ORDER BY start_season_seq DESC, competition_code ASC', array(), 200);
while ($row = $rc->fetch_array()) $contracts[] = $row;
$rc->free();

echo '<h3>Globale TV-Verträge</h3>';
echo '<table class="table table-striped table-sm"><thead><tr><th>Wettbewerb</th><th>Sender</th><th>Laufzeit</th><th>Wert p.a.</th><th>Clubs %</th><th>Verband %</th><th>FIFA %</th></tr></thead><tbody>';
if (!count($contracts)) echo '<tr><td colspan="7" class="muted">Keine Verträge.</td></tr>';
foreach ($contracts as $c) {
	echo '<tr>';
	echo '<td>' . escapeOutput((string) ($c['competition_name'] ?? $c['competition_code'] ?? '')) . '</td>';
	echo '<td>' . escapeOutput((string) ($c['tv_partner'] ?? '')) . '</td>';
	echo '<td>' . (int) ($c['start_season_seq'] ?? 0) . ' - ' . (int) ($c['end_season_seq'] ?? 0) . '</td>';
	echo '<td>' . number_format((float) ($c['annual_value'] ?? 0), 0, ',', '.') . ' EUR</td>';
	echo '<td>' . (int) ($c['club_share_pct'] ?? 0) . '</td>';
	echo '<td>' . (int) ($c['federation_share_pct'] ?? 0) . '</td>';
	echo '<td>' . (int) ($c['fifa_share_pct'] ?? 0) . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

$payouts = array();
$rp = $db->querySelect('*', InternationalCompetitionService::T_TV_PAYOUT, 'season_id = %d ORDER BY competition_code ASC, total_amount DESC', $selectedSeasonId, 2000);
while ($row = $rp->fetch_array()) $payouts[] = $row;
$rp->free();

$sum = array();
foreach ($payouts as $p) {
	$code = (string) ($p['competition_code'] ?? '');
	if (!isset($sum[$code])) {
		$sum[$code] = array('equal' => 0, 'perf' => 0, 'market' => 0, 'total' => 0, 'teams' => 0);
	}
	$sum[$code]['equal'] += (int) ($p['equal_amount'] ?? 0);
	$sum[$code]['perf'] += (int) ($p['performance_amount'] ?? 0);
	$sum[$code]['market'] += (int) ($p['marketpool_amount'] ?? 0);
	$sum[$code]['total'] += (int) ($p['total_amount'] ?? 0);
	$sum[$code]['teams']++;
}

echo '<h3>TV-Ausschüttung je Wettbewerb (Saison-ID ' . (int) $selectedSeasonId . ')</h3>';
echo '<table class="table table-bordered table-sm"><thead><tr><th>Code</th><th>Teams</th><th>Equal</th><th>Leistung</th><th>Marktpool</th><th>Gesamt</th></tr></thead><tbody>';
if (!count($sum)) echo '<tr><td colspan="6" class="muted">Keine Auszahlungen.</td></tr>';
foreach ($sum as $code => $s) {
	echo '<tr>';
	echo '<td>' . escapeOutput((string) $code) . '</td>';
	echo '<td>' . (int) $s['teams'] . '</td>';
	echo '<td>' . number_format((float) $s['equal'], 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) $s['perf'], 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) $s['market'], 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) $s['total'], 0, ',', '.') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

echo '<h4>Team-Drilldown</h4>';
echo '<table class="table table-striped table-sm"><thead><tr><th>Code</th><th>Verein</th><th>Land</th><th>Equal</th><th>Leistung</th><th>Marktpool</th><th>Gesamt</th></tr></thead><tbody>';
if (!count($payouts)) echo '<tr><td colspan="7" class="muted">Keine Daten.</td></tr>';
foreach ($payouts as $p) {
	$teamId = (int) ($p['team_id'] ?? 0);
	$tr = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
	$trow = $tr->fetch_array();
	$tr->free();
	echo '<tr>';
	echo '<td>' . escapeOutput((string) ($p['competition_code'] ?? '')) . '</td>';
	echo '<td>' . escapeOutput((string) ($trow['name'] ?? ('#' . $teamId))) . '</td>';
	echo '<td>' . escapeOutput((string) ($p['country_code'] ?? '')) . '</td>';
	echo '<td>' . number_format((float) ($p['equal_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($p['performance_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($p['marketpool_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '<td>' . number_format((float) ($p['total_amount'] ?? 0), 0, ',', '.') . '</td>';
	echo '</tr>';
}
echo '</tbody></table>';

?>
