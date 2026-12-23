<?php
if (!$admin['r_admin']) {
    echo createErrorMessage(getMessage('alert_error_title'),getMessage('error_access_denied'),true);
    return;
}

$db = DbConnection::getInstance();
$env = WebSoccer::getInstance();
$club = max(0,(int) ($_GET['club'] ?? 0));
$id = max(0,(int) ($_GET['match'] ?? 0));
$match = $sale = null;
echo '<h1>Ticketing-Diagnose</h1>';
echo '<p><a href="index.php?site=all_settings">Preisgrenzen und Nachfrageparameter in den Spieleinstellungen</a></p>';
echo '<form method="get" class="form-inline"><input type="hidden" name="site" value="ticketing-diagnostics">';
echo '<label>Vereins-ID <input type="number" name="club" min="1" value="' . ($club ?: '') . '"></label> ';
echo '<label>Spiel-ID <input type="number" name="match" min="1" value="' . ($id ?: '') . '"></label> ';
echo '<button type="submit" class="btn btn-primary">Diagnose anzeigen</button></form>';
if (!$id && !$club) return;

if ($id) {
    $r = $db->querySelect('M.id,M.home_verein,M.gast_verein,M.stadion_id,M.spieltyp,M.pokalname,M.pokalrunde,M.zuschauer,V.name',
        'spiel M INNER JOIN verein V ON V.id=M.home_verein','M.id=%d AND (%d=0 OR M.home_verein=%d)',[$id,$club,$club],1);
    $match = $r->fetch_assoc();
    $r->free();
    if (!$match) {
        echo '<p class="alert">Das Heimspiel wurde für diesen Verein nicht gefunden.</p>';
        return;
    }
    $club = (int) $match['home_verein'];
    $sale = TicketingService::settled($db,$id);
} else {
    $r = $db->querySelect('name','verein','id=%d',[$club],1);
    $team = $r->fetch_assoc();
    $r->free();
    if (!$team) {
        echo '<p class="alert">Dieser Verein wurde nicht gefunden.</p>';
        return;
    }
}
$input = SimulationAudienceCalculator::ticketInput($env,$db,$club,(int) ($match['gast_verein'] ?? 0),
    $match['spieltyp'] ?? 'Ligaspiel',(string) ($match['pokalname'] ?? ''),(int) ($match['stadion_id'] ?? 0),(string) ($match['pokalrunde'] ?? ''));
[$prices,$origin] = TicketingService::priceForMatch($db,$input,$id,$club);
$projection = SimulationAudienceCalculator::ticketEstimate($input,$prices);
$quote = $sale ?? $projection;
if ($sale) $origin = $sale['origin'];
$money = static fn($n) => number_format((float) $n,0,',','.') . ' ' . escapeOutput((string) $env->getConfig('game_currency','€'));
echo '<h2>' . escapeOutput($match['name'] ?? $team['name']) . ' · ' . ($id ? 'Heimspiel #' . $id : 'Liga-Grundlage') . '</h2>';
echo '<p><strong>' . ($sale ? 'Verbindliche Abrechnung' : 'Vorschau mit aktuellen Einstellungen') . '</strong> · ' . match($origin) {
    'individual' => 'Individueller Spielpreis', 'automatic' => 'Automatische Strategie', default => 'Wettbewerbspreise'
} . '</p>';
echo '<p>Nutzbare Plätze ' . $quote['capacity'] . ' · ' . ($sale ? 'Tatsächliche Zuschauer ' : 'Erwartete Zuschauer ') . $quote['audience'];
echo ' · Ticketerlös ' . $money($quote['revenue']) . '</p>';
if ($match && !$sale && $match['zuschauer'] !== null) {
    echo '<p>Tatsächliche Zuschauer laut Spielbericht ' . (int) $match['zuschauer'] . ' · Historische Platzaufteilung nicht erfasst</p>';
}
if ($id) {
    $r = $db->querySelect('id,datum,betrag','konto',
        "verein_id=%d AND finance_reference_type='match' AND finance_reference_id=%d AND (finance_category='ticket_sales' OR verwendung='match_ticketrevenue_subject')",[$club,$id]);
    echo '<p><strong>Finanzbuchungen</strong>';
    foreach ($r as $booking) echo ' · #' . (int) $booking['id'] . ' ' . $money($booking['betrag']);
    if (!$r->num_rows) echo ' · Keine eindeutige Spielbuchung.';
    echo '</p>';
    $r->free();
}

echo '<table class="table table-striped"><thead><tr><th>Kategorie</th><th>Plätze</th><th>Grundnachfrage</th><th>Preis</th><th>Tickets</th><th>Erlös</th></tr></thead><tbody>';
$fields = ['stands'=>'stands','seats'=>'seats','guest'=>'stands','stands_grand'=>'stands_grand','seats_grand'=>'seats_grand','vip'=>'vip'];
foreach ($quote['sectors'] as $key => $row) {
    $baseline = $quote['base_sales'][$key] ?? (!$sale ? ($input['home']['avg_sales_' . $fields[$key]] ?? null) : null);
    echo '<tr><th>' . escapeOutput(TicketingService::SECTORS[$key][1]) . '</th><td>' . $row['capacity'] . '</td><td>'
        . ($baseline === null ? '—' : (float) $baseline . ' %') . '</td><td>' . $money($row['price']) . '</td><td>'
        . $row['sold'] . '</td><td>' . $money($row['revenue']) . '</td></tr>';
}
echo '</tbody></table>';
$factors = $sale['factors'] ?? $input['factors'];
$labels = ['competition'=>'Wettbewerb','derbyBonus'=>'Derbyaufschlag','closeness'=>'Tabellennähe','roundBonus'=>'Spielrundenaufschlag','tableBonus'=>'Tabellenkonstellation','historyFactor'=>'Vergleichbare Heimspiele','draw'=>'Gegnerattraktivität',
    'form'=>'Formfaktor','fanBase'=>'Fanbasis','teamEffect'=>'Vereinseffekt','building'=>'Vereinsgelände','popularity'=>'Fanbeliebtheit Heim',
    'guest'=>'Fanbeliebtheit Gäste','demand'=>'Gesamtnachfrage'];
echo '<h3>Nachfragefaktoren</h3><dl class="dl-horizontal">';
foreach ($labels as $key => $label) {
    $value = isset($factors[$key]) ? number_format((float) $factors[$key],3,',','.') : '—';
    echo '<dt>' . escapeOutput($label) . '</dt><dd>' . $value . '</dd>';
}
if ($sale) echo '<dt>Spielschwankung</dt><dd>' . number_format((float) $sale['variation'],4,',','.') . '</dd>';
echo '</dl>';
