<?php
$mainTitle = 'Wirtschafts- und Finanzbericht';
echo '<h1>' . $mainTitle . '</h1>';
if (!$admin['r_admin']) {
	echo createErrorMessage(
		getMessage('alert_error_title'),
		getMessage('error_access_denied'),
		true
	);
	return;
}
require_once(BASE_FOLDER . '/classes/models/EconomyReportModel.class.php');
$report = (new EconomyReportModel())->getReport();
$o = $report['overview'];
$c = $report['cashflow'];
$money = function($value) { return number_format((float) $value, 0, ',', '.') . ' €'; };
echo '<p class="muted">Zentrale, schreibgeschützte Balanceübersicht. Sie verändert keine Vereinsbudgets.</p>';
echo '<div class="row-fluid">';
echo '<div class="span3 well"><strong>Geldmenge</strong><br><span style="font-size:22px">' . $money($o['money_supply'] ?? 0) . '</span><br><small>aktive Vereine</small></div>';
echo '<div class="span3 well"><strong>Ø Vereinsbudget</strong><br><span style="font-size:22px">' . $money($o['average_budget'] ?? 0) . '</span><br><small>' . (int) ($o['clubs'] ?? 0) . ' Vereine</small></div>';
echo '<div class="span3 well"><strong>30 Tage netto</strong><br><span style="font-size:22px">' . $money($c['net'] ?? 0) . '</span><br><small>Einnahmen ' . $money($c['income'] ?? 0) . ' / Ausgaben ' . $money($c['expense'] ?? 0) . '</small></div>';
echo '<div class="span3 well"><strong>Transferinflation</strong><br><span style="font-size:22px">' . number_format((float) $report['transfer']['change_percent'], 1, ',', '.') . ' %</span><br><small>Ø letzte 90 Tage gegen vorherige 90 Tage</small></div>';
echo '</div>';
echo '<p><strong>Vereine mit negativem Budget:</strong> ' . (int) ($o['clubs_negative'] ?? 0) . '</p>';

echo '<h2>Systeme – letzte 30 Tage</h2>';
echo '<table class="table table-striped"><thead><tr><th>Quelle</th><th>Buchungen</th><th>Einnahmen</th><th>Ausgaben</th><th>Netto</th></tr></thead><tbody>';
foreach ($report['systems'] as $row) {
	echo '<tr><td>' . escapeOutput($row['source_system']) . '</td><td>' . (int) $row['bookings'] . '</td><td>' . $money($row['income']) . '</td><td>' . $money($row['expense']) . '</td><td>' . $money($row['net']) . '</td></tr>';
}
echo '</tbody></table>';
echo '<h2>Saisonbezogene Buchungen</h2>';
echo '<table class="table table-striped"><thead><tr><th>Saison</th><th>Buchungen</th><th>Einnahmen</th><th>Ausgaben</th><th>Netto</th></tr></thead><tbody>';
foreach ($report['seasons'] as $row) {
	echo '<tr><td>' . escapeOutput($row['season_name']) . ' (#' . (int) $row['finance_season_id'] . ')</td><td>' . (int) $row['bookings'] . '</td><td>' . $money($row['income']) . '</td><td>' . $money($row['expense']) . '</td><td>' . $money($row['net']) . '</td></tr>';
}
echo '</tbody></table>';

$db = DbConnection::getInstance();
echo '<h2>Vereinsabrechnung nach Saison</h2>';
$clubId = filter_input(INPUT_GET, 'finance_club', FILTER_VALIDATE_INT) ?: 0;
$seasonId = filter_input(INPUT_GET, 'finance_season', FILTER_VALIDATE_INT) ?: 0;
$clubs = $db->querySelect('id,name,liga_id', 'verein', 'status=1 AND (is_reserve=0 OR is_reserve IS NULL) ORDER BY name,id');
$club = [];
echo '<form method="get"><input type="hidden" name="site" value="' . escapeOutput((string) $site) . '">';
echo '<label for="finance-club">Verein</label><select id="finance-club" name="finance_club"><option value="">Verein wählen</option>';
foreach ($clubs as $row) {
	$selected = (int) $row['id'] === $clubId;
	if ($selected) $club = $row;
	echo '<option value="' . (int) $row['id'] . '"' . ($selected ? ' selected' : '') . '>' . escapeOutput($row['name']) . '</option>';
}
echo '</select>';
$season = [];
if ($club) {
	$service = new FinanceSeasonViewService($db, WebSoccer::getInstance(), I18n::getInstance(getConfig('supported_languages')));
	$seasons = $service->seasons($clubId, (int) $club['liga_id']);
	echo '<label for="finance-season">Saison</label><select id="finance-season" name="finance_season"><option value="0">Gesamthistorie</option>';
	foreach ($seasons as $item) {
		$selected = $item['id'] === $seasonId;
		if ($selected) $season = $item;
		echo '<option value="' . $item['id'] . '"' . ($selected ? ' selected' : '') . '>' . escapeOutput($item['name']) . '</option>';
	}
	echo '</select>';
}
echo ' <button class="btn" type="submit">Auswerten</button></form>';
$clubs->free();
if ($club) {
	$linked = ReserveTeamsDataService::getLinkedClubsByClubId($db, $clubId);
	$clubIds = [$clubId];
	if ((int) $linked['reserve_club_id'] > 0) $clubIds[] = (int) $linked['reserve_club_id'];
	$scope = $service->scope($season, $clubIds);
	$result = $db->querySelect('COUNT(*) AS bookings,COALESCE(SUM(GREATEST(betrag,0)),0) AS income,COALESCE(SUM(GREATEST(-betrag,0)),0) AS expense,COALESCE(SUM(betrag),0) AS net', 'konto', $scope);
	$total = $result->fetch_assoc();
	$result->free();
	echo '<p><strong>' . escapeOutput($club['name']) . ' · ' . escapeOutput($season['name'] ?? 'Gesamthistorie') . '</strong><br>'
		. (int) $total['bookings'] . ' Buchungen · Einnahmen ' . $money($total['income']) . ' · Ausgaben ' . $money($total['expense']) . ' · Saldo ' . $money($total['net']) . '</p>';
}
if (empty($admin['r_demo'])) {
    if (ClubProtectionService::ready($db)) {
        $scopeSeason=(int)($season['id']??0);
        $taxAmounts=array_column(RmdSpotlightService::query($db,"SELECT T.payer,SUM(T.amount) AS amount
            FROM rmd_club_protection_tax T LEFT JOIN saison S ON S.id=T.season_id
            LEFT JOIN saison Selected ON Selected.id=?
            WHERE (?=0 OR T.season_id=? OR (Selected.season_cycle_id>0 AND Selected.season_cycle_id=S.season_cycle_id))
            GROUP BY T.payer",[$scopeSeason,$scopeSeason,$scopeSeason]),'amount','payer');
        echo '<section class="ac-settings-card"><h2>Verbandssteuer nach Zahler</h2><dl>'
            .'<dt>Vom System übernommen</dt><dd>'.$money($taxAmounts['system']??0).'</dd>'
            .'<dt>Von Vereinen bezahlt</dt><dd>'.$money($taxAmounts['club']??0).'</dd></dl></section>';
        if ($club) {
            $protectionClubId=(int)$clubId;
            require __DIR__.'/../includes/club-protection-summary.php';
        }
    }
    require __DIR__.'/../includes/competition-economy-preview.php';
    if (StadiumEconomyService::ready($db)) require __DIR__.'/../includes/stadium-economy-monitor.php';
}


