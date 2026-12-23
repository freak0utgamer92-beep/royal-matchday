<?php

echo '<h1>' . escapeOutput(getMessage('stockmarket_monitor_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('StockMarketService')) {
	throw new Exception('StockMarketService not available.');
}

require __DIR__.'/stockmarket-navigation.inc.php';
$stockCsrf=$_SESSION['stockmarket_admin_csrf']??=bin2hex(random_bytes(32));
if ($_POST && empty($admin['r_demo']) && (!is_string($_POST['stock_csrf']??null) || !hash_equals($stockCsrf,$_POST['stock_csrf']))) {
    throw new RuntimeException('Bitte öffne die Börsenzentrale erneut.');
}
$stockToken='<input type="hidden" name="stock_csrf" value="'.escapeOutput($stockCsrf).'">';
$flash = '';
$filterListed = isset($_REQUEST['flt_listed']) ? trim((string) $_REQUEST['flt_listed']) : 'all';
$filterLeague = isset($_REQUEST['flt_liga']) ? (int) $_REQUEST['flt_liga'] : 0;
$filterCountry = isset($_REQUEST['flt_land']) ? trim((string) $_REQUEST['flt_land']) : '';

if (!function_exists('sm_cfg_val')) {
	function sm_cfg_val($key, $default = '') {
		$v = getConfig($key);
		$s = trim((string) $v);
		return strlen($s) ? $s : (string) $default;
	}
}

if (!empty($_POST['sm_save_cfg']) && empty($admin['r_demo'])) {
	$new = array();
	$new['stockmarket_enabled'] = isset($_POST['stockmarket_enabled']) ? '1' : '0';
	$new['stockmarket_auto_enabled'] = isset($_POST['stockmarket_auto_enabled']) ? '1' : '0';
	$new['stockmarket_social_feed_enabled'] = isset($_POST['stockmarket_social_feed_enabled']) ? '1' : '0';
	$new['stockmarket_newsmagazine_enabled'] = isset($_POST['stockmarket_newsmagazine_enabled']) ? '1' : '0';
	$new['stockmarket_allow_buyback'] = isset($_POST['stockmarket_allow_buyback']) ? '1' : '0';
	$new['stockmarket_shares_total'] = (string) max(10000, (int) (isset($_POST['stockmarket_shares_total']) ? $_POST['stockmarket_shares_total'] : 10000));
	$new['stockmarket_max_sell_percent'] = (string) max(1, min(49, (int) (isset($_POST['stockmarket_max_sell_percent']) ? $_POST['stockmarket_max_sell_percent'] : 49)));
	$new['stockmarket_ipo_initial_max_percent'] = (string) max(1, min((int) $new['stockmarket_max_sell_percent'], (int) (isset($_POST['stockmarket_ipo_initial_max_percent']) ? $_POST['stockmarket_ipo_initial_max_percent'] : 20)));
	$new['stockmarket_secondary_sell_max_percent'] = (string) max(1, min(20, (int) (isset($_POST['stockmarket_secondary_sell_max_percent']) ? $_POST['stockmarket_secondary_sell_max_percent'] : 10)));
	$new['stockmarket_buyback_seasons_delay'] = (string) max(0, (int) (isset($_POST['stockmarket_buyback_seasons_delay']) ? $_POST['stockmarket_buyback_seasons_delay'] : 1));
	$new['stockmarket_bank_fee_pct'] = (string) max(0, min(25, (float) (isset($_POST['stockmarket_bank_fee_pct']) ? $_POST['stockmarket_bank_fee_pct'] : 1.5)));
	$new['stockmarket_dividend_rate_pct'] = (string) max(0, min(10, (float) (isset($_POST['stockmarket_dividend_rate_pct']) ? $_POST['stockmarket_dividend_rate_pct'] : 0.6)));
	$new['stockmarket_volatility_pct'] = (string) max(0, min(50, (float) (isset($_POST['stockmarket_volatility_pct']) ? $_POST['stockmarket_volatility_pct'] : 4)));
	$new['stockmarket_social_feed_actor_name'] = trim((string) (isset($_POST['stockmarket_social_feed_actor_name']) ? $_POST['stockmarket_social_feed_actor_name'] : 'BoersenTicker'));
	if (!strlen($new['stockmarket_social_feed_actor_name'])) {
		$new['stockmarket_social_feed_actor_name'] = 'BoersenTicker';
	}
	$new['stockmarket_social_feed_min_change_pct'] = (string) max(0, min(50, (float) (isset($_POST['stockmarket_social_feed_min_change_pct']) ? $_POST['stockmarket_social_feed_min_change_pct'] : 8)));
	$new['stockmarket_max_league_tier'] = (string) max(1, min(10, (int) (isset($_POST['stockmarket_max_league_tier']) ? $_POST['stockmarket_max_league_tier'] : 2)));
	$new['stockmarket_min_club_value'] = (string) max(0, (int) (isset($_POST['stockmarket_min_club_value']) ? $_POST['stockmarket_min_club_value'] : 40000000));
	try {
		global $conf;
		ConfigFileWriter::getInstance($conf)->saveSettings($new);
		foreach ($new as $k => $v) {
			$conf[$k] = $v;
		}
		$flash = createSuccessMessage(getMessage('alert_save_success'), 'Börsen-Konfiguration gespeichert.');
	} catch (Exception $e) {
		$flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
} elseif (!empty($_POST['sm_save_cfg']) && !empty($admin['r_demo'])) {
	$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
}

$correctionLabels=[
    'recompute_all'=>'Kurse aller gelisteten Vereine berechnen',
    'recompute_team'=>'Kurs aus Fundamentalwert berechnen',
    'reset_price'=>'Kurs auf Emissionspreis setzen',
    'apply_event'=>'Kursereignis buchen',
    'inject_capital'=>'Kapitalzufuhr buchen',
];
$correction=null;
try {
    if (!empty($admin['r_admin']) && empty($admin['r_demo'])) {
        if (!empty($_POST['stock_confirm'])) {
            $pending=$_SESSION['stockmarket_admin_correction']??null;
            unset($_SESSION['stockmarket_admin_correction']);
            if (!$pending || $pending['expires']<time() || !is_string($_POST['stock_confirm'])
                || !hash_equals($pending['key'],$_POST['stock_confirm'])) {
                throw new BusinessRuleException('Bitte berechne eine aktuelle Vorschau der Korrektur.');
            }
            $actor='Admin #'.(int)($admin['id']??0);
            StockMarketService::confirmAdminCorrection($website,$db,$pending,$actor);
            $flash=createSuccessMessage(getMessage('alert_save_success'),'Börsenkorrektur gespeichert.');
        }
        foreach ($correctionLabels as $kind=>$label) {
            if (empty($_POST['sm_'.$kind])) continue;
            $team=(int)($_POST['team_id']??0);
            $input=array_intersect_key($_POST,array_flip(['event_key','event_impact','event_note','inject_amount','inject_reason']));
            $changes=StockMarketService::adminCorrectionPreview($db,$kind,$team,$input);
            $correction=$_SESSION['stockmarket_admin_correction']=[
                'kind'=>$kind,'team'=>$team,'input'=>$input,'changes'=>$changes,
                'key'=>bin2hex(random_bytes(32)),'expires'=>time()+600,
            ];
            break;
        }
    }

    if (!empty($_POST['sm_simulate_buyback'])) {
        $teamId=(int)($_POST['team_id']??0);
        $team=TeamsDataService::getTeamSummaryById($website,$db,$teamId);
        $quote=StockMarketService::capitalQuote($db,$team??[],'buyback',(float)($_POST['simulate_percent']??0));
        $flash=createSuccessMessage('Rückkaufvorschau',number_format($quote['quantity'],0,',','.').' Aktien · Gesamtkosten '
            .number_format(-$quote['cash'],0,',','.').' '.getConfig('game_currency'));
    }
} catch (BusinessRuleException $e) {
    $flash='<p class="alert alert-warning">'.escapeOutput($e->getMessage()).'</p>';
}

$rows = StockMarketService::getAdminOverview($db);
$leagueFilterOptions = array();
$countryFilterOptions = array();
foreach ($rows as $r) {
	$lid = (int) (isset($r['liga_id']) ? $r['liga_id'] : 0);
	$lname = (string) (isset($r['league_name']) ? $r['league_name'] : '');
	if ($lid > 0 && strlen($lname)) {
		$leagueFilterOptions[$lid] = $lname;
	}
}
if (!empty($leagueFilterOptions)) {
	$lidCsv = implode(',', array_map('intval', array_keys($leagueFilterOptions)));
	$lr = $db->querySelect('id,land', 'liga', 'id IN (' . $lidCsv . ')');
	while ($l = $lr->fetch_array()) {
		$land = trim((string) (isset($l['land']) ? $l['land'] : ''));
		if (strlen($land)) {
			$countryFilterOptions[$land] = $land;
		}
	}
	$lr->free();
}

echo $flash;
if ($correction && $correction['changes']) {
    $money=static fn($amount)=>number_format($amount,0,',','.').' '.escapeOutput(getConfig('game_currency','€'));
    $names=array_column($rows,'team_name','team_id');
    echo '<section class="well"><h2>Vorschau der Börsenkorrektur</h2><p>'.escapeOutput($correctionLabels[$correction['kind']]).'</p><ul>';
    foreach ($correction['changes'] as $id=>$change) {
        echo '<li>'.escapeOutput($names[$id]??('Verein '.$id)).' · ';
        echo $change['amount'] ? 'Liquidität '.$money($change['budget']).' → '.$money($change['budget']+$change['amount'])
            : 'Kurs '.$money($change['old']).' → '.$money($change['price']);
        echo $change['note']!=='' ? ' · '.escapeOutput($change['note']).'</li>' : '</li>';
    }
    echo '</ul><form method="post">'.$stockToken.'<button class="btn btn-danger" name="stock_confirm" value="'
        .escapeOutput($correction['key']).'">Korrektur bestätigen</button></form></section>';
}

$listed=StockMarketService::getListedClubsOverview($db);
$invalid=0;
$unreferenced=0;
$outliers=0;
foreach ($rows as $record) {
    if (!empty($record['is_listed']) && ((int)$record['last_price']<=0 || (int)$record['shares_total']<=0
        || (int)$record['shares_sold']>(int)$record['shares_total'])) $invalid++;
}
foreach ($listed as $record) {
    $change=$record['analytics']['change_season'];
    if ($change===null) $unreferenced++;
    elseif (abs($change)>100) $outliers++;
}
$stats=$db->connection->query("SELECT
    (SELECT COUNT(*) FROM stockmarket_holding WHERE shares>0) AS investors,
    (SELECT MAX(processed_ts) FROM stockmarket_processed_match) AS processed,
    (SELECT COUNT(*) FROM stockmarket_failed_match) AS failed,
    (SELECT MAX(created_ts) FROM stockmarket_price_history) AS last_quote,
    (SELECT COUNT(*) FROM stockmarket_operation O WHERE (
        SELECT COUNT(*) FROM konto K WHERE K.finance_source_system='stockmarket' AND K.finance_reference_id=O.id
    )<>CASE WHEN O.kind IN ('placement','buyback') AND COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(O.payload,'$.fee')) AS UNSIGNED),0)>0 THEN 2 ELSE 1 END) AS unbooked")->fetch_assoc();
echo '<section id="stock-quality"><h2>Datenqualität und Automatisierung</h2>';
echo '<p>Aktive Börsenvereine: '.count($listed).' · Marktkapitalisierung: '.number_format(array_sum(array_column($listed,'market_cap')),0,',','.').' '.escapeOutput(getConfig('game_currency','€')).'</p>';
echo '<p>Erfasste Beteiligungen: '.(int)$stats['investors'].' · Ungültige Kurs- oder Anteilsdaten: '.$invalid
    .' · Ohne gültigen Saisonvergleich: '.$unreferenced.' · Saisonbewegungen über 100 %: '.$outliers.' · Unreferenzierte Kapitalmaßnahmen: '.(int)$stats['unbooked'].' · Ausstehende Wiederholungen: '.(int)$stats['failed'].'</p>';
echo '<p>Letzter Kurs: '.($stats['last_quote']?date('d.m.Y H:i',(int)$stats['last_quote']):'–')
    .' · Letztes verarbeitetes Börsenspiel: '.($stats['processed']?date('d.m.Y H:i',(int)$stats['processed']):'–').'</p>';
echo '<p>Die Börse verarbeitet abgeschlossene Spiele über den bestehenden Spielablauf und protokolliert jeden Durchlauf je Spiel einmal.</p></section>';
echo '<h2 id="stock-clubs">Vereinsverwaltung &amp; Kapitalmaßnahmen</h2>';
echo '<form method="post" style="margin-bottom:16px; border:1px solid #333; padding:12px; border-radius:8px;">' . $stockToken;
echo '<h3 style="margin-top:0;">Börsen-Konfiguration</h3>';
echo '<p class="muted" style="margin-bottom:10px;">Empfohlen (balanced): Aktien gesamt 10.000, IPO Start 20%, Nachverkauf/Saison 10%, Bankgebühr 1,5%, Dividende 0,6%, Volatilität 4%.</p>';
echo '<p><label><input type="checkbox" name="stockmarket_enabled" value="1" ' . (sm_cfg_val('stockmarket_enabled', '1') === '1' ? 'checked' : '') . '> Feature aktiv</label> ';
echo '<label style="margin-left:12px;"><input type="checkbox" name="stockmarket_auto_enabled" value="1" ' . (sm_cfg_val('stockmarket_auto_enabled', '1') === '1' ? 'checked' : '') . '> Auto-Kursupdates</label> ';
echo '<label style="margin-left:12px;"><input type="checkbox" name="stockmarket_allow_buyback" value="1" ' . (sm_cfg_val('stockmarket_allow_buyback', '1') === '1' ? 'checked' : '') . '> Rückkauf erlaubt</label></p>';
echo '<p><label>Aktien gesamt</label> <input type="number" class="input-small" name="stockmarket_shares_total" min="10000" step="1000" value="' . (int) sm_cfg_val('stockmarket_shares_total', '10000') . '"> ';
echo '<span class="muted" style="margin-right:8px;">(Empfehlung: 10.000)</span> ';
echo '<label>Max. gesamt Verkauf %</label> <input type="number" class="input-mini" name="stockmarket_max_sell_percent" min="1" max="49" value="' . (int) sm_cfg_val('stockmarket_max_sell_percent', '49') . '"> ';
echo '<label>IPO Start % max</label> <input type="number" class="input-mini" name="stockmarket_ipo_initial_max_percent" min="1" max="49" value="' . (int) sm_cfg_val('stockmarket_ipo_initial_max_percent', '20') . '"> ';
echo '<label>Nachverkauf/Saison % max</label> <input type="number" class="input-mini" name="stockmarket_secondary_sell_max_percent" min="1" max="20" value="' . (int) sm_cfg_val('stockmarket_secondary_sell_max_percent', '10') . '"></p>';
echo '<p class="muted" style="margin-top:-6px;">IPO Start: 10–20%. Nachverkauf/Saison: 5–10% für langfristige Entwicklung.</p>';
echo '<p><label>Bankgebühr %</label> <input type="number" class="input-mini" step="0.1" name="stockmarket_bank_fee_pct" min="0" max="25" value="' . escapeOutput(sm_cfg_val('stockmarket_bank_fee_pct', '1.5')) . '"> ';
echo '<label>Dividende %</label> <input type="number" class="input-mini" step="0.1" name="stockmarket_dividend_rate_pct" min="0" max="10" value="' . escapeOutput(sm_cfg_val('stockmarket_dividend_rate_pct', '0.6')) . '"> ';
echo '<label>Volatilität %</label> <input type="number" class="input-mini" step="0.1" name="stockmarket_volatility_pct" min="0" max="50" value="' . escapeOutput(sm_cfg_val('stockmarket_volatility_pct', '4')) . '"> ';
echo '<label>Buyback Delay (Saisons)</label> <input type="number" class="input-mini" name="stockmarket_buyback_seasons_delay" min="0" max="10" value="' . (int) sm_cfg_val('stockmarket_buyback_seasons_delay', '1') . '"></p>';
echo '<p class="muted" style="margin-top:-6px;">Gebühr: 1–2%. Dividende: 0,5–1%. Volatilität: 3–6% für stabile Liga-Ökonomie.</p>';
echo '<p><label><input type="checkbox" name="stockmarket_social_feed_enabled" value="1" ' . (sm_cfg_val('stockmarket_social_feed_enabled', '1') === '1' ? 'checked' : '') . '> Social Feed</label> ';
echo '<label><input type="checkbox" name="stockmarket_newsmagazine_enabled" value="1" ' . (sm_cfg_val('stockmarket_newsmagazine_enabled', '1') === '1' ? 'checked' : '') . '> Newsmagazin</label> ';
echo '<label>Botname</label> <input type="text" class="input-medium" name="stockmarket_social_feed_actor_name" value="' . escapeOutput(sm_cfg_val('stockmarket_social_feed_actor_name', 'BoersenTicker')) . '"> ';
echo '<label>News-Schwelle %</label> <input type="number" class="input-mini" step="0.1" name="stockmarket_social_feed_min_change_pct" min="0" max="50" value="' . escapeOutput(sm_cfg_val('stockmarket_social_feed_min_change_pct', '8')) . '"></p>';
echo '<p><label>Max. Liga-Tier</label> <input type="number" class="input-mini" name="stockmarket_max_league_tier" min="1" max="10" value="' . (int) sm_cfg_val('stockmarket_max_league_tier', '2') . '"> ';
echo '<label>Min. Vereinswert</label> <input type="number" class="input-medium" name="stockmarket_min_club_value" min="0" step="1000000" value="' . (int) sm_cfg_val('stockmarket_min_club_value', '40000000') . '"></p>';
echo '<p class="muted" style="margin-top:-6px;">Min. Vereinswert Empfehlung: 30–80 Mio, abhängig von deiner Ligastruktur.</p>';
echo '<button class="btn btn-success" type="submit" name="sm_save_cfg" value="1">Konfiguration speichern</button>';
echo '</form>';

echo '<form method="get" class="form-inline" style="margin-bottom: 12px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<label>' . escapeOutput(getMessage('stockmarket_monitor_filter_listed')) . '</label> ';
echo '<select name="flt_listed" class="input-medium">';
echo '<option value="all"' . ($filterListed === 'all' ? ' selected' : '') . '>' . escapeOutput(getMessage('stockmarket_monitor_filter_all')) . '</option>';
echo '<option value="listed"' . ($filterListed === 'listed' ? ' selected' : '') . '>' . escapeOutput(getMessage('stockmarket_monitor_filter_listed_opt_listed')) . '</option>';
echo '<option value="unlisted"' . ($filterListed === 'unlisted' ? ' selected' : '') . '>' . escapeOutput(getMessage('stockmarket_monitor_filter_listed_opt_unlisted')) . '</option>';
echo '</select> ';
echo '<label>' . escapeOutput(getMessage('stockmarket_monitor_filter_league')) . '</label> ';
echo '<select name="flt_liga" class="input-large"><option value="0">' . escapeOutput(getMessage('stockmarket_monitor_filter_all')) . '</option>';
foreach ($leagueFilterOptions as $lid => $lname) {
	echo '<option value="' . (int) $lid . '"' . ((int) $filterLeague === (int) $lid ? ' selected' : '') . '>' . escapeOutput($lname) . '</option>';
}
echo '</select> ';
echo '<label>' . escapeOutput(getMessage('stockmarket_monitor_filter_country')) . '</label> ';
echo '<select name="flt_land" class="input-large"><option value="">' . escapeOutput(getMessage('stockmarket_monitor_filter_all')) . '</option>';
foreach ($countryFilterOptions as $land) {
	echo '<option value="' . escapeOutput($land) . '"' . ($filterCountry === $land ? ' selected' : '') . '>' . escapeOutput($land) . '</option>';
}
echo '</select> ';
echo '<button class="btn" type="submit">' . escapeOutput(getMessage('stockmarket_monitor_apply')) . '</button>';
echo '</form>';

echo '<form method="post" style="margin-bottom: 12px;">' . $stockToken;
echo '<button class="btn btn-primary" type="submit" name="sm_recompute_all" value="1">' . escapeOutput(getMessage('stockmarket_monitor_recompute_all_button')) . '</button>';
echo '</form>';

echo '<table class="table table-striped table-bordered">';
echo '<thead><tr>';
echo '<th>Team</th><th>Liga</th><th>Status</th><th>Anteile</th><th>Kurs</th><th>IPO</th><th>Kapitalzufluss</th><th>Budget</th><th>Aktion</th>';
echo '</tr></thead><tbody>';

if (!count($rows)) {
	echo '<tr><td colspan="9">' . escapeOutput(getMessage('stockmarket_monitor_no_rows')) . '</td></tr>';
} else {
	foreach ($rows as $row) {
		$teamId = (int) (isset($row['team_id']) ? $row['team_id'] : 0);
		$isListed = ((int) (isset($row['is_listed']) ? $row['is_listed'] : 0) === 1);
		if ($filterListed === 'listed' && !$isListed) {
			continue;
		}
		if ($filterListed === 'unlisted' && $isListed) {
			continue;
		}
		if ($filterLeague > 0 && (int) (isset($row['liga_id']) ? $row['liga_id'] : 0) !== $filterLeague) {
			continue;
		}
		if (strlen($filterCountry)) {
			$land = '';
			$lid = (int) (isset($row['liga_id']) ? $row['liga_id'] : 0);
			if ($lid > 0) {
				$lr2 = $db->querySelect('land', 'liga', 'id = %d', $lid, 1);
				$l2 = $lr2 ? $lr2->fetch_array() : null;
				if ($lr2) { $lr2->free(); }
				$land = trim((string) ($l2 ? $l2['land'] : ''));
			}
			if ($land !== $filterCountry) {
				continue;
			}
		}
		echo '<tr>';
		echo '<td><a href="?site=edit-team&id=' . $teamId . '">' . escapeOutput((string) (isset($row['team_name']) ? $row['team_name'] : ('#' . $teamId))) . '</a></td>';
		echo '<td>' . escapeOutput((string) (isset($row['league_name']) ? $row['league_name'] : '-')) . '</td>';
		echo '<td>' . ($isListed ? '<span class="label label-success">listed</span>' : '<span class="label">unlisted</span>') . '</td>';
		echo '<td>' . number_format((float) (isset($row['listed_percent']) ? $row['listed_percent'] : 0), 2, ',', '.') . '%</td>';
		echo '<td>' . number_format((int) (isset($row['last_price']) ? $row['last_price'] : 0), 0, ',', ' ') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
		echo '<td>' . number_format((int) (isset($row['ipo_price']) ? $row['ipo_price'] : 0), 0, ',', ' ') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
		echo '<td>' . number_format((int) (isset($row['cash_raised_total']) ? $row['cash_raised_total'] : 0), 0, ',', ' ') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
		echo '<td>' . number_format((int) (isset($row['finanz_budget']) ? $row['finanz_budget'] : 0), 0, ',', ' ') . ' ' . escapeOutput(getConfig('game_currency')) . '</td>';
		echo '<td>';
		echo '<form method="post" style="margin:0;">' . $stockToken;
		echo '<input type="hidden" name="team_id" value="' . $teamId . '">';
		echo '<button class="btn btn-mini" type="submit" name="sm_recompute_team" value="1">' . escapeOutput(getMessage('stockmarket_monitor_recompute_team_button')) . '</button>';
		echo '</form>';
		echo '<form method="post" style="margin:4px 0 0 0;">' . $stockToken;
		echo '<input type="hidden" name="team_id" value="' . $teamId . '">';
		echo '<button class="btn btn-mini" type="submit" name="sm_reset_price" value="1">' . escapeOutput(getMessage('stockmarket_monitor_reset_button')) . '</button>';
		echo '</form>';
		echo '<form method="post" class="form-inline" style="margin:4px 0 0 0;">' . $stockToken;
		echo '<input type="hidden" name="team_id" value="' . $teamId . '">';
		echo '<input type="number" min="1" name="inject_amount" class="input-small" placeholder="1000000">';
		echo '<input type="text" name="inject_reason" class="input-medium" placeholder="Admin">';
		echo '<button class="btn btn-mini" type="submit" name="sm_inject_capital" value="1">' . escapeOutput(getMessage('stockmarket_monitor_inject_button')) . '</button>';
		echo '</form>';
		echo '<form method="post" class="form-inline" style="margin:4px 0 0 0;">' . $stockToken;
		echo '<input type="hidden" name="team_id" value="' . $teamId . '">';
		echo '<input type="number" min="1" max="49" name="simulate_percent" class="input-mini" value="10">';
		echo '<button class="btn btn-mini" type="submit" name="sm_simulate_buyback" value="1">' . escapeOutput(getMessage('stockmarket_monitor_sim_button')) . '</button>';
		echo '</form>';
		echo '<form method="post" class="form-inline" style="margin:4px 0 0 0;">' . $stockToken;
		echo '<input type="hidden" name="team_id" value="' . $teamId . '">';
		echo '<select name="event_key" class="input-medium">';
		echo '<option value="title_won">Titel gewonnen</option>';
		echo '<option value="sponsor_lost">Großsponsor abgesprungen</option>';
		echo '<option value="missed_international">Internationalen Platz verpasst</option>';
		echo '<option value="top_transfer">Top-Transfer</option>';
		echo '<option value="financial_warning">Finanzwarnung</option>';
		echo '</select>';
		echo '<input type="number" step="0.1" name="event_impact" class="input-mini" placeholder="+/- %">';
		echo '<input type="text" name="event_note" class="input-medium" placeholder="Notiz">';
		echo '<button class="btn btn-mini" type="submit" name="sm_apply_event" value="1">' . escapeOutput(getMessage('stockmarket_monitor_event_button')) . '</button>';
		echo '</form>';
		echo '</td>';
		echo '</tr>';
	}
}

echo '</tbody></table>';

?>
