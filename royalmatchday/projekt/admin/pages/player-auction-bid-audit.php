<?php
/******************************************************
 * Admin: Auktionsgebote – wer, wann, wie viel, welcher Verein.
 * ?site=player-auction-bid-audit
 ******************************************************/

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('PlayerAuctionBidAuditService', false)) {
	require_once BASE_FOLDER . '/classes/services/PlayerAuctionBidAuditService.class.php';
}

$currency = (string) getConfig('game_currency');
$filters = array(
	'player_name' => trim((string) ($_REQUEST['player_name'] ?? '')),
	'auction_id' => (int) ($_REQUEST['auction_id'] ?? 0),
	'team_name' => trim((string) ($_REQUEST['team_name'] ?? '')),
	'team_id' => (int) ($_REQUEST['team_id'] ?? 0),
	'date_from' => trim((string) ($_REQUEST['date_from'] ?? '')),
	'date_to' => trim((string) ($_REQUEST['date_to'] ?? '')),
);
$limit = isset($_REQUEST['limit']) ? (int) $_REQUEST['limit'] : 500;
$chronological = !empty($_REQUEST['chronological']);
$exportCsv = !empty($_REQUEST['export']) && empty($admin['r_demo']);

$result = PlayerAuctionBidAuditService::searchBids($db, $filters, $limit);
$rows = $result['rows'];
$total = (int) $result['total'];

if ($chronological && count($rows)) {
	$rows = array_reverse($rows);
}
$rows = PlayerAuctionBidAuditService::addBidIncrements($rows);
if (!$chronological) {
	usort($rows, function($a, $b) {
		$ta = (int) ($a['created_ts'] ?? 0);
		$tb = (int) ($b['created_ts'] ?? 0);
		if ($ta === $tb) {
			return (int) ($b['bid_id'] ?? 0) - (int) ($a['bid_id'] ?? 0);
		}
		return $tb - $ta;
	});
}

if ($exportCsv) {
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="auktionsgebote-' . date('Y-m-d-His') . '.csv"');
	echo "\xEF\xBB\xBF";
	$out = fopen('php://output', 'w');
	fputcsv($out, array(
		'Datum',
		'Spieler',
		'Auktion-ID',
		'Betrag',
		'Erhöhung',
		'Verein',
		'Verein-ID',
		'User',
		'Auktionsstatus',
		'Gewinner',
	), ';');
	foreach ($rows as $r) {
		fputcsv($out, array(
			date('d.m.Y H:i:s', (int) ($r['created_ts'] ?? 0)),
			$r['player_name'] ?? '',
			(int) ($r['auction_id'] ?? 0),
			(int) ($r['amount_int'] ?? 0),
			(int) ($r['increment'] ?? 0),
			$r['team_name'] ?? '',
			(int) ($r['team_id'] ?? 0),
			$r['user_nick'] ?? '',
			$r['auction_status'] ?? '',
			$r['winner_team_name'] ?? '',
		), ';');
	}
	fclose($out);
	exit;
}

$title = getMessage('player_auction_bid_audit_navlabel');
echo '<h1>' . escapeOutput($title) . '</h1>';
echo '<p class="muted">' . escapeOutput(getMessage('player_auction_bid_audit_intro')) . '</p>';

echo '<form method="get" class="well" style="margin-bottom:16px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<div class="row">';
echo '<div class="col-md-4" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_player')) . '</label>';
echo '<input type="text" name="player_name" class="form-control" value="' . escapeOutput($filters['player_name']) . '" placeholder="z. B. Müller"></div>';
echo '<div class="col-md-2" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_auction_id')) . '</label>';
echo '<input type="number" name="auction_id" class="form-control" value="' . (int) $filters['auction_id'] . '" min="0"></div>';
echo '<div class="col-md-3" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_team')) . '</label>';
echo '<input type="text" name="team_name" class="form-control" value="' . escapeOutput($filters['team_name']) . '"></div>';
echo '<div class="col-md-2" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_team_id')) . '</label>';
echo '<input type="number" name="team_id" class="form-control" value="' . (int) $filters['team_id'] . '" min="0"></div>';
echo '</div>';
echo '<div class="row">';
echo '<div class="col-md-2" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_date_from')) . '</label>';
echo '<input type="text" name="date_from" class="form-control" value="' . escapeOutput($filters['date_from']) . '" placeholder="TT.MM.JJJJ"></div>';
echo '<div class="col-md-2" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_date_to')) . '</label>';
echo '<input type="text" name="date_to" class="form-control" value="' . escapeOutput($filters['date_to']) . '" placeholder="TT.MM.JJJJ"></div>';
echo '<div class="col-md-2" style="margin-bottom:8px;"><label>' . escapeOutput(getMessage('player_auction_bid_audit_limit')) . '</label>';
echo '<input type="number" name="limit" class="form-control" value="' . (int) $limit . '" min="10" max="2000"></div>';
echo '<div class="col-md-3" style="margin-bottom:8px;padding-top:24px;">';
echo '<label class="checkbox"><input type="checkbox" name="chronological" value="1"' . ($chronological ? ' checked' : '') . '> '
	. escapeOutput(getMessage('player_auction_bid_audit_chronological')) . '</label></div>';
echo '</div>';
echo '<p style="margin-top:8px;">';
echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('player_auction_bid_audit_search')) . '</button> ';
$query = $_GET;
$query['export'] = '1';
echo '<a class="btn btn-default" href="index.php?' . escapeOutput(http_build_query($query)) . '">CSV</a> ';
echo '<a class="btn btn-link" href="index.php?site=' . escapeOutput($site) . '">' . escapeOutput(getMessage('player_auction_bid_audit_reset')) . '</a>';
echo '</p>';
echo '</form>';

$shown = count($rows);
echo '<p><strong>' . (int) $total . '</strong> ' . escapeOutput(getMessage('player_auction_bid_audit_total'))
	. ($total > $shown ? ' — ' . escapeOutput(getMessage('player_auction_bid_audit_truncated', array($shown))) : '')
	. '</p>';

if (!count($rows)) {
	echo '<div class="alert alert-info">' . escapeOutput(getMessage('player_auction_bid_audit_empty')) . '</div>';
	return;
}

echo '<div class="table-responsive">';
echo '<table class="table table-striped table-bordered table-condensed">';
echo '<thead><tr>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_time')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_player')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_auction')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_amount')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_increment')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_team')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_user')) . '</th>';
echo '<th>' . escapeOutput(getMessage('player_auction_bid_audit_col_status')) . '</th>';
echo '</tr></thead><tbody>';

foreach ($rows as $r) {
	$amt = (int) ($r['amount_int'] ?? 0);
	$inc = (int) ($r['increment'] ?? 0);
	$isWinner = ((int) ($r['winner_team_id'] ?? 0) === (int) ($r['team_id'] ?? 0) && (int) ($r['team_id'] ?? 0) > 0
		&& (string) ($r['auction_status'] ?? '') === 'processed');
	echo '<tr' . ($isWinner ? ' class="success"' : '') . '>';
	echo '<td>' . escapeOutput(date('d.m.Y H:i:s', (int) ($r['created_ts'] ?? 0))) . '</td>';
	echo '<td><strong>' . escapeOutput((string) ($r['player_name'] ?? '')) . '</strong>'
		. ' <span class="muted">#' . (int) ($r['player_id'] ?? 0) . '</span></td>';
	echo '<td><a href="index.php?site=player_auction&amp;show=edit&amp;id=' . (int) ($r['auction_id'] ?? 0) . '">'
		. '#' . (int) ($r['auction_id'] ?? 0) . '</a></td>';
	echo '<td style="white-space:nowrap;"><strong>' . escapeOutput(number_format($amt, 0, ',', ' ')) . ' ' . escapeOutput($currency) . '</strong></td>';
	echo '<td style="white-space:nowrap;">' . ($inc > 0 ? '+' . escapeOutput(number_format($inc, 0, ',', ' ')) : '—') . '</td>';
	echo '<td>' . escapeOutput((string) ($r['team_name'] ?? '')) . ' <span class="muted">#' . (int) ($r['team_id'] ?? 0) . '</span></td>';
	echo '<td>' . escapeOutput((string) ($r['user_nick'] ?? '')) . '</td>';
	$status = (string) ($r['auction_status'] ?? '');
	$statusLabel = $status;
	if ($isWinner) {
		$statusLabel .= ' ✓';
	}
	echo '<td><code>' . escapeOutput($statusLabel) . '</code></td>';
	echo '</tr>';
}

echo '</tbody></table></div>';

echo '<p class="muted small">' . escapeOutput(getMessage('player_auction_bid_audit_footer')) . '</p>';
