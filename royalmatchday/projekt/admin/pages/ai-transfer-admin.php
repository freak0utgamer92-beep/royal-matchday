<?php

// KI-Transfersystem Phase 1–3 — Admin



if (empty($admin) || (!isset($admin['r_admin']) && !isset($admin['r_demo'])) || (!$admin['r_admin'] && !$admin['r_demo'])) {

	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';

	return;

}



require_once dirname(__FILE__) . '/../../classes/services/AiTransferSchemaService.class.php';

require_once dirname(__FILE__) . '/../../classes/services/AiTransferConfigService.class.php';

require_once dirname(__FILE__) . '/../../classes/services/AiTransferMarketService.class.php';

require_once dirname(__FILE__) . '/../../classes/services/AiTransferClubProfileService.class.php';
require_once dirname(__FILE__) . '/../../classes/services/AiTransferJobService.class.php';
require_once dirname(__FILE__) . '/../../classes/services/TransferProcessService.class.php';

if (!class_exists('AiTransferProfileInferenceService')) {
	$inferencePath = (defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..')
		. '/classes/services/AiTransferProfileInferenceService.class.php';
	if (is_file($inferencePath)) {
		require_once $inferencePath;
	}
}



AiTransferSchemaService::ensureSchema($db);



$flash = '';
$simulationResult = null;

$aiTransferJobLabels = array(
	'squad_analysis' => 'Kaderanalyse',
	'transferroom_demand' => 'TransferRoom-Gesuche',
	'transferroom_proposal' => 'TransferRoom-Vorschläge',
	'transferroom_review' => 'Vorschläge bewerten',
	'purchase' => 'Klassischer Einkauf',
	'sale' => 'Verkäufe',
	'negotiation' => 'Verhandlungen',
	'chain' => 'Transferketten',
	'cleanup' => 'Aufräumen',
);

if (!function_exists('aiTransferAdminTranslateToken')) {
	function aiTransferAdminTranslateToken($value) {
		$labels = array(
			'accepted' => 'angenommen',
			'active' => 'aktiv',
			'admin_pending' => 'wartet auf Adminfreigabe',
			'ai_buyer_completed' => 'KI-Käufer: abgeschlossen',
			'ai_buyer_error' => 'KI-Käufer: Abschlussfehler',
			'ai_buyer_player_reject' => 'Spieler lehnt KI-Angebot ab',
			'chain' => 'Transferkette',
			'cleanup' => 'Bereinigung',
			'club_ai' => 'KI-Verein',
			'completed' => 'abgeschlossen',
			'countered' => 'Gegenangebote',
			'counter_offer_requested' => 'Gegenangebot erbeten',
			'counter_wait_budget' => 'Gegenangebot wartet auf Budget',
			'error' => 'Fehler',
			'errors' => 'Fehler',
			'expired' => 'abgelaufen',
			'info' => 'Info',
			'incoming_accept' => 'Angebot angenommen',
			'incoming_accept_counter' => 'Gegenangebot angenommen',
			'incoming_counter' => 'Gegenangebot erstellt',
			'incoming_counter_wait_budget' => 'Gegenangebot wartet auf Budget',
			'incoming_reject' => 'Angebot abgelehnt',
			'offer_accepted' => 'Angebot angenommen',
			'transferroom_offer_accepted' => 'TransferRoom-Angebot angenommen',
			'reject_timeout' => 'Frist abgelaufen',
			'reject_low_offer' => 'Ablöse zu niedrig',
			'reject_last_position' => 'Position wäre zu dünn besetzt',
			'reject_squad_small' => 'Kader zu klein',
			'reject_core_top' => 'Kernspieler geschützt',
			'reject_core_sale_limit' => 'Kernspieler-Verkaufslimit erreicht',
			'listed' => 'gelistet',
			'need' => 'Bedarf',
			'need_detected' => 'Bedarf erkannt',
			'negotiating' => 'in Verhandlung',
			'negotiation' => 'Verhandlungen',
			'pending' => 'wartet',
			'player_rejected' => 'Spieler abgelehnt',
			'purchase_skipped' => 'Kauf übersprungen',
			'rejected' => 'abgelehnt',
			'rows' => 'Zeilen',
			'sale_review' => 'Verkaufsprüfung',
			'skipped' => 'übersprungen',
			'source' => 'Quelle',
			'transfer_chain_need' => 'Ersatzbedarf gespeichert',
			'transferroom_review' => 'TransferRoom-Prüfung',
			'direct_offer' => 'Direktangebot abgegeben',
			'direct_loan_offer' => 'Leihangebot abgegeben',
			'transfer_list_bid' => 'Gebot auf Transferliste',
			'ai_buyer_completed' => 'Spielerwechsel abgeschlossen',
			'transfer_completed' => 'Transfer abgeschlossen',
			'transfer_offer' => 'Transferangebot',
			'ai_need' => 'KI-Kaderbedarf',
			'offer_created' => 'Angebot erstellt',
			'purchase_completed' => 'Kauf abgeschlossen',
			'no_need' => 'kein Kaderbedarf',
			'candidate_rejected' => 'Kandidat abgelehnt',
			'valuation_too_high' => 'Bewertung zu hoch',
		);
		$key = (string) $value;
		return isset($labels[$key]) ? $labels[$key] : $key;
	}
}

if (!function_exists('aiTransferAdminTranslateText')) {
	function aiTransferAdminTranslateText($text) {
		$text = (string) $text;
		$exact = aiTransferAdminTranslateToken($text);
		if ($exact !== $text) return $exact;
		$replacements = array(
			'accepted' => 'angenommen',
			'rejected' => 'abgelehnt',
			'countered' => 'Gegenangebote',
			'completed' => 'abgeschlossen',
			'errors' => 'Fehler',
			'listed' => 'gelistet',
			'skipped' => 'übersprungen',
			'position' => 'Position',
			'priority' => 'Priorität',
			'type' => 'Typ',
			'reason' => 'Grund',
			'explanation' => 'Erklärung',
			'preferred_transfer_type' => 'bevorzugte Transferart',
			'need' => 'Kaderbedarf',
			'need_type' => 'Art des Kaderbedarfs',
			'position_gap' => 'Lücke auf dieser Position',
			'weak_line' => 'Mannschaftsteil ist zu schwach besetzt',
			'squad_shortage' => 'Kader ist zu klein',
			'replacement' => 'Ersatz für einen Abgang benötigt',
			'to_ai' => 'Angebot an KI-Verein',
			'to_user' => 'Angebot an Managerverein',
			'rows' => 'Zeilen',
			'Cooldown' => 'Wartezeit',
			'cooldown' => 'Wartezeit',
			'unknown' => 'unbekannt',
		);
		foreach ($replacements as $search => $replace) {
			$text = preg_replace('/\b' . preg_quote($search, '/') . '\b/u', $replace, $text);
		}
		return $text;
	}
}

if (!function_exists('aiTransferAdminFormatContext')) {
	function aiTransferAdminFormatContext($context) {
		if (!is_array($context)) {
			return '';
		}
		$parts = array();
		foreach ($context as $key => $value) {
			$displayValue = is_scalar($value) ? (string) $value : (string) json_encode($value);
			$parts[] = aiTransferAdminTranslateText((string) $key) . ': ' . aiTransferAdminTranslateText($displayValue);
		}
		return implode(' · ', $parts);
	}
}

if (!function_exists('aiTransferAdminExplainDecision')) {
	/** Turn technical decision context into an admin-readable transfer rationale. */
	function aiTransferAdminExplainDecision($context) {
		if (!is_array($context)) return 'Für diese ältere Entscheidung wurden keine Detaildaten gespeichert.';
		$lines = array();
		$reason = trim((string) ($context['explanation'] ?? $context['reason'] ?? $context['label'] ?? ''));
		if ($reason !== '') $lines[] = 'Anlass: ' . aiTransferAdminTranslateText($reason);
		if (!empty($context['position'])) {
			$priority = isset($context['priority']) ? ' · Priorität ' . (int) $context['priority'] . '/100' : '';
			$lines[] = 'Kaderbedarf: ' . aiTransferAdminTranslateText((string) $context['position']) . $priority;
		}
		if (isset($context['score'])) $lines[] = 'Spieler-/Matchingbewertung: ' . (int) $context['score'] . '/100';
		if (isset($context['amount'])) $lines[] = 'Vorgesehene Ablöse: ' . number_format((int) $context['amount'], 0, ',', '.') . ' €';
		if (isset($context['market_value'])) $lines[] = 'Marktwert: ' . number_format((int) $context['market_value'], 0, ',', '.') . ' €';
		if (isset($context['expected_low']) || isset($context['expected_high'])) $lines[] = 'KI-Bewertungskorridor: ' . number_format((int)($context['expected_low'] ?? 0), 0, ',', '.') . '–' . number_format((int)($context['expected_high'] ?? 0), 0, ',', '.') . ' €';
		if (isset($context['pain_limit'])) $lines[] = 'Maximale Zahlungsbereitschaft dieses Käufers: ' . number_format((int)$context['pain_limit'], 0, ',', '.') . ' €';
		if (isset($context['price_to_market_pct'])) $lines[] = 'Ablösequote: ' . (int)$context['price_to_market_pct'] . ' % des Marktwerts';
		if (!empty($context['valuation_factors']) && is_array($context['valuation_factors'])) {
			$f = $context['valuation_factors'];
			$lines[] = 'Spielerdaten bei Bewertung: Alter ' . (int)($f['age_years'] ?? 0)
				. ' · Stärke ' . (int)($f['strength'] ?? 0) . ' · Potenzial ' . (int)($f['potential'] ?? 0)
				. ' · Restpotenzial ' . (int)($f['potential_gap'] ?? 0) . ' · Vertrag ' . (int)($f['contract_years'] ?? 0) . ' Saison(en)';
			$parts = array();
			foreach (array('age'=>'Alter','potential'=>'Potenzial','development'=>'Entwicklung','position'=>'Position','contract'=>'Vertrag','listed'=>'Transferliste','demand'=>'Nachfrage','seller'=>'Verkäuferfinanzen') as $key=>$label) {
				if (isset($f[$key])) $parts[] = $label . ' ' . sprintf('%+.0f%%', ((float)$f[$key]) * 100);
			}
			if (count($parts)) $lines[] = 'Wertfaktoren: ' . implode(' · ', $parts);
			if (isset($f['hard_cap_multiple'])) $lines[] = 'Plausibilitätsgrenze: höchstens ' . number_format((float)$f['hard_cap_multiple'], 2, ',', '.') . ' × Marktwert';
		}
		if (isset($context['immediate_cost'])) $lines[] = 'Sofort fällige Belastung: ' . number_format((int) $context['immediate_cost'], 0, ',', '.') . ' €';
		if (!empty($context['installment_seasons'])) $lines[] = 'Raten: ' . (int) $context['installment_seasons'] . ' Saison(en)';
		if (!empty($context['loan'])) $lines[] = 'Transferart: Leihe' . (!empty($context['loan_fee']) ? ' · Leihgebühr ' . number_format((int) $context['loan_fee'], 0, ',', '.') . ' €' : '');
		if (!empty($context['seller_decision'])) $lines[] = 'Verkäufer: ' . aiTransferAdminTranslateText((string) $context['seller_decision']);
		if (!empty($context['player_decision'])) $lines[] = 'Spieler: ' . aiTransferAdminTranslateText((string) $context['player_decision']);
		if (!empty($context['decision']) && (string) $context['decision'] !== 'accepted') $lines[] = 'Entscheidung: ' . aiTransferAdminTranslateToken((string) $context['decision']);
		return count($lines) ? implode("\n", $lines) : aiTransferAdminFormatContext($context);
	}
}

if (!function_exists('aiTransferAdminProfileLabel')) {
	function aiTransferAdminProfileLabel($type, $value) {
		$value = (string) $value;
		if ($type === 'philosophy' && defined('AiTransferClubProfileService::PHILOSOPHIES')) {
			$labels = AiTransferClubProfileService::PHILOSOPHIES;
			return isset($labels[$value]) ? $labels[$value] : $value;
		}
		if ($type === 'risk' && defined('AiTransferClubProfileService::RISK_LEVELS')) {
			$labels = AiTransferClubProfileService::RISK_LEVELS;
			return isset($labels[$value]) ? $labels[$value] : $value;
		}
		if ($type === 'personality' && defined('AiTransferClubProfileService::PERSONALITIES')) {
			$labels = AiTransferClubProfileService::PERSONALITIES;
			return isset($labels[$value]) ? $labels[$value] : $value;
		}
		return $value;
	}
}

if (!function_exists('aiTransferAdminProfileHints')) {
	function aiTransferAdminProfileHints($hints) {
		$text = (string) $hints;
		$replacements = array(
			'top club' => 'Topverein',
			'small club' => 'kleiner Verein',
			'young squad' => 'junger Kader',
			'relegation zone' => 'Abstiegszone',
			'underperforming big club' => 'großer Verein unter Erwartung',
			'tradition club' => 'Traditionsverein',
			'top ' => 'Tabellenplatz ',
			'elite=' => 'Elitewert=',
			'reserve/youth club' => 'Reserve-/Jugendverein',
		);
		foreach ($replacements as $search => $replace) {
			$text = str_replace($search, $replace, $text);
		}
		return $text;
	}
}



if (isset($_POST['ai_transfer_save']) && $_POST['ai_transfer_save'] === '1' && empty($admin['r_demo'])) {

	$keys = array(

		'ai_transfer_enabled',

		'ai_transfer_clubs_per_run',

		'ai_transfer_max_actions_per_club',

		'ai_transfer_bid_start_pct',

		'ai_transfer_bid_step_pct',

		'ai_transfer_bid_max_pct',

		'ai_transfer_direct_start_pct',

		'ai_transfer_direct_min_score',

		'ai_transfer_direct_prefer_pct',

		'ai_transfer_max_direct_offers_day',
		'ai_transfer_player_move_cooldown_days',

		'ai_transfer_direct_reject_player_cooldown_hours',

		'ai_transfer_direct_reject_club_cooldown_hours',

		'ai_transfer_direct_reject_escalation_factor',

		'ai_transfer_direct_block_after_rejects',

		'ai_transfer_direct_max_userclub_contacts_day',

		'ai_transfer_min_squad_size',

		'ai_transfer_target_ttl_hours',

		'ai_transfer_loan_chance_pct',

		'ai_transfer_loan_need_score_min',

		'ai_transfer_loan_salary_share_max_pct',

		'ai_transfer_loan_buy_option_pct',

		'ai_transfer_exchange_enabled',

		'ai_transfer_exchange_max_value_diff_pct',

		'ai_transfer_exchange_min_squad_buffer',

		'ai_transfer_sell_min_pct',

		'ai_transfer_list_min_bid_pct',

		'ai_transfer_window_mode',

		'ai_transfer_offseason_activity_pct',

		'ai_transfer_competition_bids',

		'ai_transfer_incoming_per_run',

		'ai_transfer_rumor_enabled',

		'ai_transfer_rumor_named_pct',

		'ai_transfer_rumor_per_run',

		'ai_transfer_assistant_enabled',

		'ai_transfer_assistant_days_inactive',

		'ai_transfer_assistant_teams_per_run',

		'ai_transfer_chain_enabled',

		'ai_transfer_chain_ttl_hours',

		'ai_transfer_chain_bid_boost_pct',
		'ai_transfer_chain_max_active_club',
		'ai_transfer_chain_max_active_position',

		'ai_transfer_need_score_action_min',

		'ai_transfer_need_score_direct_min',

		'ai_transfer_need_score_transferroom_min',

		'ai_transfer_bid_max_rounds_player',

		'ai_transfer_protected_star_strength',

		'ai_transfer_protected_talent_age',

		'transferroom_ai_enabled',

		'transferroom_ai_request_frequency',

		'transferroom_ai_proposal_frequency',

		'transferroom_proposal_ttl_hours',

		'transferroom_ai_request_cooldown_hours',

		'transferroom_ai_proposal_cooldown_hours',

		'transferroom_ai_max_proposals_per_club_request',

		'transferroom_ai_max_proposals_per_player',

		'transferroom_ai_min_proposal_score',

		'transferroom_ai_review_min_age_hours',

	);

	$checkboxKeys = array(

		'ai_transfer_enabled',

		'ai_transfer_exchange_enabled',

		'ai_transfer_competition_bids',

		'ai_transfer_rumor_enabled',

		'ai_transfer_assistant_enabled',

		'ai_transfer_chain_enabled',

		'transferroom_ai_enabled',

	);
	foreach ($aiTransferJobLabels as $jobKey => $jobLabel) {
		$prefix = 'ai_transfer_job_' . $jobKey . '_';
		$keys[] = $prefix . 'enabled';
		$keys[] = $prefix . 'clubs';
		$keys[] = $prefix . 'actions';
		$keys[] = $prefix . 'lock_seconds';
		$keys[] = $prefix . 'timeout_seconds';
		$keys[] = $prefix . 'retries';
		$checkboxKeys[] = $prefix . 'enabled';
	}

	$newSettings = array();

	foreach ($keys as $key) {

		if (in_array($key, $checkboxKeys, true)) {

			$val = (isset($_POST[$key]) && ($_POST[$key] === '1' || $_POST[$key] === 'on')) ? '1' : '0';

		} elseif (isset($_POST[$key])) {

			$val = trim((string) $_POST[$key]);

		} else {

			continue;

		}

		$newSettings[$key] = $val;

	}

	if (count($newSettings)) {

		global $conf;

		if (!isset($conf) || !is_array($conf)) {

			$conf = array();

		}

		if (!class_exists('ConfigFileWriter')) {

			require_once dirname(__FILE__) . '/../../classes/ConfigFileWriter.class.php';

		}

		$cf = ConfigFileWriter::getInstance($conf);

		$cf->saveSettings($newSettings);

		foreach ($newSettings as $k => $v) {

			$conf[$k] = $v;

		}

		resetConfigCache();

		if (function_exists('opcache_invalidate') && defined('GLOBAL_CONFIG_FILE')) {

			@opcache_invalidate(GLOBAL_CONFIG_FILE, true);

		}

	}

	$flash = '<div class="alert alert-success">KI-Transfer Einstellungen gespeichert.</div>';

}

if (isset($_POST['ai_transfer_run_job']) && empty($admin['r_demo'])) {
	$runJobKey = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $_POST['ai_transfer_run_job']));
	if (isset($aiTransferJobLabels[$runJobKey])) {
		$jobWebsoccer = (isset($websoccer) && $websoccer instanceof WebSoccer)
			? $websoccer
			: ((isset($website) && $website instanceof WebSoccer) ? $website : WebSoccer::getInstance());
		$runResult = AiTransferJobService::run($runJobKey, $jobWebsoccer, $db);
		$flash = '<div class="alert alert-info">' . escapeOutput($aiTransferJobLabels[$runJobKey])
			. ' beendet: ' . (int) ($runResult['clubs'] ?? 0) . ' Vereine, '
			. (int) ($runResult['actions'] ?? 0) . ' Aktionen, '
			. (int) ($runResult['errors'] ?? 0) . ' Fehler.</div>';
	}
}

if (isset($_POST['ai_transfer_simulate']) && empty($admin['r_demo'])) {
	$simulationClubId = max(0, (int) ($_POST['simulation_club_id'] ?? 0));
	if ($simulationClubId > 0) {
		require_once dirname(__FILE__) . '/../../classes/services/AiTransferSquadAnalysisService.class.php';
		$simulationResult = AiTransferSquadAnalysisService::analyzeClub($db, $simulationClubId);
		$simulationResult['club_id'] = $simulationClubId;
		$flash = '<div class="alert alert-info">Trockenanalyse abgeschlossen. Es wurde keine Transferaktion ausgeführt.</div>';
	}
}



if (isset($_POST['ai_transfer_profile_save']) && $_POST['ai_transfer_profile_save'] === '1' && empty($admin['r_demo'])) {

	$clubId = (int) ($_POST['profile_club_id'] ?? 0);

	if ($clubId > 0) {

		AiTransferClubProfileService::saveProfile(

			$db,

			$clubId,

			(string) ($_POST['profile_philosophy'] ?? 'balanced'),

			(string) ($_POST['profile_risk'] ?? 'balanced'),

			(string) ($_POST['profile_personality'] ?? 'default'),

			isset($_POST['profile_ai_control']) ? 1 : 0

		);

		$flash = '<div class="alert alert-success">KI-Profil für Verein #' . $clubId . ' gespeichert.</div>';

	}

}



if (isset($_POST['ai_transfer_bulk_profiles']) && $_POST['ai_transfer_bulk_profiles'] === '1' && empty($admin['r_demo'])) {

	$res = AiTransferClubProfileService::bulkInitMissingProfiles($db, 500);

	$flash = '<div class="alert alert-success">' . (int) ($res['processed'] ?? 0) . ' fehlende KI-Profile angelegt (automatisch aus Liga/Stärke/Marktwert).</div>';

}



if (isset($_POST['ai_transfer_auto_profiles']) && $_POST['ai_transfer_auto_profiles'] === '1' && empty($admin['r_demo'])) {

	if (!class_exists('AiTransferProfileInferenceService')) {
		$flash = '<div class="alert alert-danger">Datei fehlt auf dem Server: <code>classes/services/AiTransferProfileInferenceService.class.php</code> — bitte per FTP/deploy hochladen.</div>';
	} else {
	$overwrite = isset($_POST['auto_profiles_overwrite']) && $_POST['auto_profiles_overwrite'] === '1';

	$res = AiTransferProfileInferenceService::bulkAssignProfiles($db, $overwrite, 500);

	$flash = '<div class="alert alert-success">' . (int) ($res['updated'] ?? 0) . ' Profile aus Spieldaten gesetzt'

		. ' (' . (int) ($res['processed'] ?? 0) . ' Vereine ausgewertet'

		. ($overwrite ? ', bestehende überschrieben' : ', nur ohne Profil bzw. Update') . '.</div>';

	}

}



if (isset($_POST['ai_transfer_run_now']) && $_POST['ai_transfer_run_now'] === '1' && empty($admin['r_demo'])) {

	try {

		$pipeline = AiTransferJobService::runPipeline($websoccer, $db);
		$clubs = 0;
		$actions = 0;
		$errors = 0;
		foreach ($pipeline as $phaseResult) {
			$clubs += (int) ($phaseResult['clubs'] ?? 0);
			$actions += (int) ($phaseResult['actions'] ?? 0);
			$errors += (int) ($phaseResult['errors'] ?? 0);
		}
		$flash = '<div class="alert alert-success">KI-Pipeline beendet: '
			. (int) $clubs . ' Vereinsprüfungen, '
			. (int) $actions . ' Aktionen in neun getrennten Phasen, '
			. (int) $errors . ' Fehler.</div>';

	} catch (Throwable $e) {

		$flash = '<div class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</div>';

	}

}



$cntProfiles = 0;

$cntTargets = 0;

$cntActivity = 0;

foreach (array(

	array('ai_club_profiles', 'cntProfiles'),

	array('ai_transfer_targets', 'cntTargets'),

	array('ai_transfer_activity', 'cntActivity'),

) as $spec) {

	$q = @$db->connection->query('SELECT COUNT(*) AS c FROM `' . $spec[0] . '`');

	if ($q) {

		$row = $q->fetch_array();

		${$spec[1]} = (int) ($row['c'] ?? 0);

		$q->free();

	}

}



$aiHistorySince = getNowAsTimestamp() - 48 * 3600;
$aiHistoryLeague = max(0, (int) ($_GET['history_league'] ?? 0));
$aiHistoryClub = max(0, (int) ($_GET['history_club'] ?? 0));
$aiHistoryStatus = (string) ($_GET['history_status'] ?? 'all');
if (!in_array($aiHistoryStatus, array('all','completed','rejected','pending','skipped','errors'), true)) $aiHistoryStatus = 'all';
$historyWhere = 'A.created_at >= ' . (int) $aiHistorySince;
if ($aiHistoryLeague > 0) $historyWhere .= ' AND V.liga_id=' . $aiHistoryLeague;
if ($aiHistoryClub > 0) $historyWhere .= ' AND A.club_id=' . $aiHistoryClub;
$activityStatusSql = array(
	'completed' => "A.action IN ('completed','accepted','transfer_completed','ai_buyer_completed','purchase_completed')",
	'rejected' => "(A.action LIKE '%reject%' OR A.action LIKE '%declin%')",
	'pending' => "A.action IN ('pending','negotiating','countered','offer_created','transferroom_suggestion')",
	'skipped' => "(A.action LIKE '%skip%' OR A.action LIKE '%no_need%')",
	'errors' => "A.action LIKE '%error%'",
);
if (isset($activityStatusSql[$aiHistoryStatus])) $historyWhere .= ' AND ' . $activityStatusSql[$aiHistoryStatus];

$recent = array();

$q = @$db->connection->query(

	'SELECT A.*, V.name AS club_name,V.liga_id,L.name AS league_name, TRIM(CONCAT(COALESCE(P.vorname,\'\'), \' \', COALESCE(P.nachname,\'\'))) AS player_name FROM `ai_transfer_activity` AS A'

	. ' LEFT JOIN verein AS V ON V.id = A.club_id'
	. ' LEFT JOIN liga AS L ON L.id = V.liga_id'
	. ' LEFT JOIN spieler AS P ON P.id = A.player_id'

	. ' WHERE ' . $historyWhere . ' ORDER BY A.id DESC LIMIT 1000'

);

if ($q) {

	while ($row = $q->fetch_array()) {

		$recent[] = $row;

	}

	$q->free();

}

$recentDecisions = array();
$decisionWhere = 'D.created_at >= ' . (int) $aiHistorySince;
if ($aiHistoryLeague > 0) $decisionWhere .= ' AND V.liga_id=' . $aiHistoryLeague;
if ($aiHistoryClub > 0) $decisionWhere .= ' AND D.club_id=' . $aiHistoryClub;
if ($aiHistoryStatus === 'completed') $decisionWhere .= " AND D.decision IN ('accepted','completed','execute','buy','sell')";
elseif ($aiHistoryStatus === 'rejected') $decisionWhere .= " AND D.decision IN ('rejected','declined','reject')";
elseif ($aiHistoryStatus === 'pending') $decisionWhere .= " AND D.decision IN ('pending','review','counter')";
elseif ($aiHistoryStatus === 'skipped') $decisionWhere .= " AND (D.decision LIKE '%skip%' OR D.decision LIKE '%no_need%')";
elseif ($aiHistoryStatus === 'errors') $decisionWhere .= " AND D.decision LIKE '%error%'";
$q = @$db->connection->query(
	"SELECT D.*, V.name AS club_name,V.liga_id,L.name AS league_name, TRIM(CONCAT(COALESCE(P.vorname,''), ' ', COALESCE(P.nachname,''))) AS player_name FROM `ai_transfer_decisions` AS D"
	. " LEFT JOIN verein AS V ON V.id = D.club_id"
	. " LEFT JOIN liga AS L ON L.id = V.liga_id"
	. " LEFT JOIN spieler AS P ON P.id = D.player_id"
	. " WHERE " . $decisionWhere . " ORDER BY D.id DESC LIMIT 1000"
);
if ($q) {
	while ($row = $q->fetch_array()) {
		$recentDecisions[] = $row;
	}
	$q->free();
}



$clubSearch = trim((string) ($_GET['club_search'] ?? ''));
$adminTabs = array('overview' => 'Übersicht', 'settings' => 'Einstellungen & Jobs', 'profiles' => 'KI-Vereine', 'processes' => 'Transferprozesse', 'debug' => 'Simulation & Debug');
$activeTab = (string) ($_GET['tab'] ?? ($_POST['tab'] ?? 'overview'));
if (!isset($adminTabs[$activeTab])) $activeTab = 'overview';

$editClubId = (int) ($_GET['edit_club'] ?? 0);

$clubRows = AiTransferClubProfileService::searchAiClubsForAdmin($db, $clubSearch, 2000);
$clubTotal = count($clubRows);
$clubsPerPage = 25;
$clubPages = max(1, (int) ceil($clubTotal / $clubsPerPage));
$clubPage = max(1, min($clubPages, (int) ($_GET['club_page'] ?? 1)));
$clubRows = array_slice($clubRows, ($clubPage - 1) * $clubsPerPage, $clubsPerPage);

$editProfile = null;

if ($editClubId > 0) {

	$editProfile = AiTransferClubProfileService::ensureProfile($db, $editClubId);

}



echo '<h1>KI-Transfersystem (Phase 1–4)</h1>';

echo $flash;



echo '<p class="text-muted">KI-Vereine (<code>user_id = 0</code>): Kauf, Verkauf, Leihe, Tausch, Direktangebote an User. <strong>Philosophie &amp; Persönlichkeit</strong> pro Verein. <strong>Transferketten</strong>: nach Verkauf/Listung gezielte Ersatz-Suche. <strong>Gerüchte</strong> im Social Feed. <strong>Assistent</strong> für inaktive User-Teams. <strong>Keine Auktionen.</strong></p>';

echo '<ul class="nav nav-tabs mb-3">';
foreach ($adminTabs as $tabKey => $tabLabel) {
	$url = '?site=ai-transfer-admin&amp;tab=' . rawurlencode($tabKey);
	if ($tabKey === 'profiles' && $clubSearch !== '') $url .= '&amp;club_search=' . rawurlencode($clubSearch);
	echo '<li class="nav-item"><a class="nav-link' . ($activeTab === $tabKey ? ' active' : '') . '" href="' . $url . '">' . escapeOutput($tabLabel) . '</a></li>';
}
echo '</ul>';

if ($activeTab === 'overview') {
	echo '<div class="card card-body mb-3">';
	echo '<h2>Transfersteuerung auf einen Blick</h2>';
	echo '<p class="text-muted mb-3">Nutze die Tabs, um Einstellungen, die Profile der KI-Vereine, nachvollziehbare Transferentscheidungen und Debug-Werkzeuge getrennt zu verwalten.</p>';
	echo '<div class="row g-3">';
	echo '<div class="col-md-4"><a class="btn btn-outline-primary w-100" href="?site=ai-transfer-admin&amp;tab=profiles">KI-Vereine &amp; Profile</a><p class="small text-muted mt-2 mb-0">Philosophie und Persönlichkeit, 25 Vereine je Seite.</p></div>';
	echo '<div class="col-md-4"><a class="btn btn-outline-primary w-100" href="?site=ai-transfer-admin&amp;tab=processes">Zentrale Transferprozesse</a><p class="small text-muted mt-2 mb-0">Anlass, Angebot, Raten, Entscheidung und Verlauf prüfen.</p></div>';
	echo '<div class="col-md-4"><a class="btn btn-outline-primary w-100" href="?site=ai-transfer-admin&amp;tab=debug">Simulation &amp; Debug</a><p class="small text-muted mt-2 mb-0">Kaderbedarf eines Vereins ohne Transferaktion simulieren.</p></div>';
	echo '</div></div>';
}



echo '<div class="row mb-3">';

echo '<div class="col-md-4"><div class="card"><div class="card-body"><strong>KI-Profile</strong><br>' . (int) $cntProfiles . '</div></div></div>';

echo '<div class="col-md-4"><div class="card"><div class="card-body"><strong>Transferziele</strong><br>' . (int) $cntTargets . '</div></div></div>';

echo '<div class="col-md-4"><div class="card"><div class="card-body"><strong>Aktivitäts-Log</strong><br>' . (int) $cntActivity . '</div></div></div>';

echo '</div>';



if ($activeTab === 'settings') {

echo '<form method="post" class="card card-body mb-3">';

echo '<input type="hidden" name="tab" value="settings" />';
echo '<input type="hidden" name="ai_transfer_save" value="1" />';

echo '<h2>Globale Einstellungen</h2>';

$fields = array(

	'ai_transfer_enabled' => array('label' => 'KI-Transfers aktiv', 'type' => 'checkbox'),

	'ai_transfer_clubs_per_run' => array('label' => 'KI-Vereine pro Cron-Lauf', 'type' => 'number'),

	'ai_transfer_max_actions_per_club' => array('label' => 'Max. Aktionen pro Verein/Lauf', 'type' => 'number'),

	'ai_transfer_bid_start_pct' => array('label' => 'Listen-Gebot Start (% Marktwert)', 'type' => 'number'),

	'ai_transfer_bid_step_pct' => array('label' => 'Listen-Gebot Steigerung (%)', 'type' => 'number'),

	'ai_transfer_bid_max_pct' => array('label' => 'Listen-Gebot Maximum (% Marktwert)', 'type' => 'number'),

	'ai_transfer_bid_max_rounds_player' => array('label' => 'Max. Bieterrunden je Spieler', 'type' => 'number'),

	'ai_transfer_direct_start_pct' => array('label' => 'Direktangebot an User (% Marktwert)', 'type' => 'number'),

	'ai_transfer_direct_min_score' => array('label' => 'Direktangebot: Mindest-Spielerfit', 'type' => 'number'),

	'ai_transfer_direct_prefer_pct' => array('label' => 'Direktangebot vor Listen-Gebot versuchen (%)', 'type' => 'number'),

	'ai_transfer_max_direct_offers_day' => array('label' => 'Max. Direktangebote/User-Tag pro KI-Verein', 'type' => 'number'),
	'ai_transfer_player_move_cooldown_days' => array('label' => 'Sperre nach vollzogenem Spielerwechsel (Tage)', 'type' => 'number'),

	'ai_transfer_direct_reject_player_cooldown_hours' => array('label' => 'Nach Ablehnung: gleicher Spieler Cooldown (Stunden)', 'type' => 'number'),

	'ai_transfer_direct_reject_club_cooldown_hours' => array('label' => 'Nach Ablehnung: gleicher User-Verein Cooldown (Stunden)', 'type' => 'number'),

	'ai_transfer_direct_reject_escalation_factor' => array('label' => 'Ablehnungs-Cooldown Multiplikator', 'type' => 'number'),

	'ai_transfer_direct_block_after_rejects' => array('label' => 'Spieler blockieren nach Ablehnungen', 'type' => 'number'),

	'ai_transfer_direct_max_userclub_contacts_day' => array('label' => 'Max. KI-Kontakte je User-Verein/Tag', 'type' => 'number'),

	'ai_transfer_min_squad_size' => array('label' => 'Min. Kadergröße (0 = System-Default)', 'type' => 'number'),

	'ai_transfer_target_ttl_hours' => array('label' => 'Transferziel gültig (Stunden)', 'type' => 'number'),

	'ai_transfer_loan_chance_pct' => array('label' => 'Leihangebot-Wahrscheinlichkeit (%)', 'type' => 'number'),

	'ai_transfer_loan_need_score_min' => array('label' => 'Leihe: Mindest-Bedarfscore', 'type' => 'number'),

	'ai_transfer_loan_salary_share_max_pct' => array('label' => 'Leihe: max. Gehaltsübernahme (%)', 'type' => 'number'),

	'ai_transfer_loan_buy_option_pct' => array('label' => 'Leihe: Kaufoption (% Marktwert)', 'type' => 'number'),

	'ai_transfer_exchange_enabled' => array('label' => 'Spielertausch in Direktangeboten', 'type' => 'checkbox'),

	'ai_transfer_exchange_max_value_diff_pct' => array('label' => 'Tausch: max. Marktwertdifferenz (%)', 'type' => 'number'),

	'ai_transfer_exchange_min_squad_buffer' => array('label' => 'Tausch: Kaderpuffer je Position', 'type' => 'number'),

	'ai_transfer_sell_min_pct' => array('label' => 'KI verkauft (Annahme) ab (% Marktwert)', 'type' => 'number'),

	'ai_transfer_list_min_bid_pct' => array('label' => 'KI-Listing Mindestgebot (% Marktwert)', 'type' => 'number'),

	'ai_transfer_window_mode' => array('label' => 'Fenster-Modus (1=Sommer/Winter voll)', 'type' => 'number'),

	'ai_transfer_offseason_activity_pct' => array('label' => 'Aktivität außerhalb Fenster (%)', 'type' => 'number'),

	'ai_transfer_competition_bids' => array('label' => 'Bietergefecht (Nachbieten)', 'type' => 'checkbox'),

	'ai_transfer_incoming_per_run' => array('label' => 'Eingehende Angebote prüfen / Lauf', 'type' => 'number'),

	'ai_transfer_rumor_enabled' => array('label' => 'Transfergerüchte (Social Feed)', 'type' => 'checkbox'),

	'ai_transfer_rumor_named_pct' => array('label' => 'Gerüchte mit Spielernamen (%)', 'type' => 'number'),

	'ai_transfer_rumor_per_run' => array('label' => 'Gerüchte pro Cron-Lauf', 'type' => 'number'),

	'ai_transfer_assistant_enabled' => array('label' => 'Assistent für inaktive User-Teams', 'type' => 'checkbox'),

	'ai_transfer_assistant_days_inactive' => array('label' => 'Assistent: Inaktiv nach (Tagen)', 'type' => 'number'),

	'ai_transfer_assistant_teams_per_run' => array('label' => 'Assistent: Teams pro Lauf', 'type' => 'number'),

	'ai_transfer_chain_enabled' => array('label' => 'Transferketten aktiv', 'type' => 'checkbox'),

	'ai_transfer_chain_ttl_hours' => array('label' => 'Transferkette gültig (Stunden)', 'type' => 'number'),

	'ai_transfer_chain_bid_boost_pct' => array('label' => 'Kette: Extra-Gebot (%)', 'type' => 'number'),
	'ai_transfer_chain_max_active_club' => array('label' => 'Kette: maximal gleichzeitig pro Verein', 'type' => 'number'),
	'ai_transfer_chain_max_active_position' => array('label' => 'Kette: maximal gleichzeitig pro Position', 'type' => 'number'),

	'ai_transfer_need_score_action_min' => array('label' => 'Mindest-Bedarfscore für KI-Aktion', 'type' => 'number'),

	'ai_transfer_need_score_direct_min' => array('label' => 'Mindest-Bedarfscore für Direktangebote', 'type' => 'number'),

	'ai_transfer_need_score_transferroom_min' => array('label' => 'Mindest-Bedarfscore für TransferRoom-Gesuch', 'type' => 'number'),

	'ai_transfer_protected_star_strength' => array('label' => 'Schutzgrenze Star-Stärke', 'type' => 'number'),

	'ai_transfer_protected_talent_age' => array('label' => 'Schutzgrenze Talent-Alter', 'type' => 'number'),

	'transferroom_ai_enabled' => array('label' => 'TransferRoom durch KI nutzen', 'type' => 'checkbox'),

	'transferroom_ai_request_frequency' => array('label' => 'KI-Gesuch-Wahrscheinlichkeit (%)', 'type' => 'number'),

	'transferroom_ai_proposal_frequency' => array('label' => 'KI-Vorschlag-Wahrscheinlichkeit (%)', 'type' => 'number'),

	'transferroom_proposal_ttl_hours' => array('label' => 'Vorschlagsfrist (Stunden)', 'type' => 'number'),

	'transferroom_ai_request_cooldown_hours' => array('label' => 'TransferRoom: KI-Gesuch Cooldown (Stunden)', 'type' => 'number'),

	'transferroom_ai_proposal_cooldown_hours' => array('label' => 'TransferRoom: KI-Vorschlag Cooldown (Stunden)', 'type' => 'number'),

	'transferroom_ai_max_proposals_per_club_request' => array('label' => 'TransferRoom: Max. KI-Vorschläge je Verein/Gesuch', 'type' => 'number'),

	'transferroom_ai_max_proposals_per_player' => array('label' => 'TransferRoom: Max. KI-Vorschläge je Spieler/Woche', 'type' => 'number'),

	'transferroom_ai_min_proposal_score' => array('label' => 'TransferRoom: Mindest-Matching für KI-Vorschlag', 'type' => 'number'),

	'transferroom_ai_review_min_age_hours' => array('label' => 'TransferRoom: KI prüft Vorschläge nach (Stunden)', 'type' => 'number'),

);

echo '<div class="row">';

foreach ($fields as $key => $meta) {

	$defaults = array(
		'ai_transfer_direct_prefer_pct' => 35,
	);
	$val = getConfig($key, isset($defaults[$key]) ? $defaults[$key] : null);

	echo '<div class="col-md-6 mb-2"><label class="form-label">' . escapeOutput($meta['label']) . '</label>';

	if ($meta['type'] === 'checkbox') {

		$checked = ((int) $val === 1) ? ' checked' : '';

		echo '<div><input type="checkbox" name="' . escapeOutput($key) . '" value="1"' . $checked . ' /></div>';

	} else {

		echo '<input class="form-control" type="number" name="' . escapeOutput($key) . '" value="' . escapeOutput((string) $val) . '" />';

	}

	echo '</div>';

}

echo '</div>';

echo '<hr><h2>Jobsystem</h2>';
echo '<p class="text-muted small">Jede Phase besitzt ein eigenes Aktionsbudget und Lock. Die Einzeljobs sind in Admin → Jobs zunächst gestoppt; solange <code>aitrans</code> aktiv ist, führt er dieselben Phasen kompatibel nacheinander aus.</p>';
$jobStatus = array();
$jobStatusQuery = @$db->connection->query("SELECT * FROM `ai_transfer_jobs`");
if ($jobStatusQuery) {
	while ($jobStatusRow = $jobStatusQuery->fetch_array()) {
		$jobStatus[(string) $jobStatusRow['job_key']] = $jobStatusRow;
	}
	$jobStatusQuery->free();
}
echo '<div class="row">';
foreach ($aiTransferJobLabels as $jobKey => $jobLabel) {
	$prefix = 'ai_transfer_job_' . $jobKey . '_';
	$status = isset($jobStatus[$jobKey]) ? $jobStatus[$jobKey] : array();
	echo '<div class="col-md-6 mb-3"><div class="card card-body h-100">';
	echo '<h4>' . escapeOutput($jobLabel) . '</h4>';
	echo '<label><input type="checkbox" name="' . escapeOutput($prefix . 'enabled') . '" value="1"'
		. ((int) getConfig($prefix . 'enabled', 1) === 1 ? ' checked' : '') . '> aktiv</label>';
	echo '<div class="row mt-2">';
	$jobNumberFields = array(
		'clubs' => 'Vereine/Lauf',
		'actions' => 'Max. Aktionen',
		'lock_seconds' => 'Lock (Sek.)',
		'timeout_seconds' => 'Timeout (Sek.)',
		'retries' => 'Retries',
	);
	foreach ($jobNumberFields as $suffix => $label) {
		echo '<div class="col-md-6 mb-2"><label class="form-label small">' . escapeOutput($label) . '</label>';
		echo '<input class="form-control" type="number" name="' . escapeOutput($prefix . $suffix)
			. '" value="' . escapeOutput((string) getConfig($prefix . $suffix)) . '"></div>';
	}
	echo '</div>';
	echo '<p class="small mb-1">Letzter Status: <strong>' . escapeOutput((string) ($status['last_status'] ?? 'noch nie')) . '</strong></p>';
	if (!empty($status['last_error'])) {
		echo '<p class="text-danger small">' . escapeOutput((string) $status['last_error']) . '</p>';
	}
	echo '<button class="btn btn-outline-primary btn-sm" type="submit" name="ai_transfer_run_job" value="'
		. escapeOutput($jobKey) . '"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Testlauf</button>';
	echo '</div></div>';
}
echo '</div>';

echo '<p class="mt-3"><button type="submit" class="btn btn-primary"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Speichern</button></p>';

echo '</form>';

}



if ($activeTab === 'profiles') {

echo '<div class="card card-body mb-3">';

echo '<h2>KI-Verein: Philosophie &amp; Persönlichkeit</h2>';

echo '<form method="get" class="row g-2 mb-3">';

echo '<input type="hidden" name="site" value="ai-transfer-admin" />';
echo '<input type="hidden" name="tab" value="profiles" />';

echo '<div class="col-auto"><input class="form-control" type="text" name="club_search" placeholder="ID oder Vereinsname" value="' . escapeOutput($clubSearch) . '" /></div>';

echo '<div class="col-auto"><button type="submit" class="btn btn-secondary">Suchen</button></div>';

echo '</form>';

echo '<p class="text-muted small">Profile werden aus <strong>Liga</strong>, <strong>Kader-Marktwert</strong>, <strong>Vereinsstärke</strong>, <strong>Tabellenplatz</strong> und <strong>Meisterschaften</strong> abgeleitet. Reserve/II → Talentförderer. Top-Liga + hoher MV → Starverein.</p>';

echo '<form method="post" class="mb-2" style="display:inline;margin-right:8px;">';

echo '<input type="hidden" name="tab" value="profiles" />';
echo '<input type="hidden" name="ai_transfer_bulk_profiles" value="1" />';

echo '<button type="submit" class="btn btn-outline-secondary btn-sm"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Fehlende Profile anlegen (max. 500)</button>';

echo '</form>';

echo '<form method="post" class="mb-2" style="display:inline;">';

echo '<input type="hidden" name="tab" value="profiles" />';
echo '<input type="hidden" name="ai_transfer_auto_profiles" value="1" />';

echo '<label class="form-check-label small me-2"><input type="checkbox" name="auto_profiles_overwrite" value="1" /> Bestehende überschreiben</label>';

echo '<button type="submit" class="btn btn-warning btn-sm"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Alle Profile aus Spieldaten (max. 500)</button>';

echo '</form>';



if (count($clubRows)) {

	echo '<p class="text-muted small">' . (int) $clubTotal . ' KI-Vereine · Seite ' . (int) $clubPage . ' von ' . (int) $clubPages . ' · 25 Vereine je Seite</p>';

	echo '<table class="table table-sm table-striped"><thead><tr><th>ID</th><th>Verein</th><th>Liga</th><th>Philosophie</th><th>Risiko</th><th>Persönlichkeit</th><th>KI aktiv</th><th></th></tr></thead><tbody>';

	foreach ($clubRows as $cr) {

		$cid = (int) ($cr['id'] ?? 0);

		$phil = (string) ($cr['philosophy'] ?? '—');

		$risk = (string) ($cr['risk_level'] ?? '—');

		$pers = (string) ($cr['personality'] ?? '—');

		$ctrl = (int) ($cr['ai_transfer_control'] ?? 1);

		echo '<tr><td>' . $cid . '</td><td>' . escapeOutput((string) ($cr['name'] ?? '')) . '</td>';

		echo '<td><small>' . escapeOutput((string) ($cr['liga_name'] ?? '')) . '</small></td>';

		echo '<td>' . escapeOutput(aiTransferAdminProfileLabel('philosophy', $phil)) . '</td><td>' . escapeOutput(aiTransferAdminProfileLabel('risk', $risk)) . '</td><td>' . escapeOutput(aiTransferAdminProfileLabel('personality', $pers)) . '</td>';

		echo '<td>' . ($ctrl ? 'ja' : 'nein') . '</td>';

		echo '<td><a href="?site=ai-transfer-admin&amp;tab=profiles&amp;edit_club=' . $cid . '&amp;club_search=' . rawurlencode($clubSearch) . '&amp;club_page=' . (int) $clubPage . '">Bearbeiten</a></td></tr>';

	}

	echo '</tbody></table>';

	if ($clubPages > 1) {
		echo '<nav aria-label="KI-Vereine Seiten"><ul class="pagination pagination-sm">';
		for ($p = 1; $p <= $clubPages; $p++) {
			$url = '?site=ai-transfer-admin&amp;tab=profiles&amp;club_page=' . $p . '&amp;club_search=' . rawurlencode($clubSearch);
			echo '<li class="page-item' . ($p === $clubPage ? ' active' : '') . '"><a class="page-link" href="' . $url . '">' . $p . '</a></li>';
		}
		echo '</ul></nav>';
	}

}



if ($editProfile && $editClubId > 0) {

	$philCur = (string) ($editProfile['philosophy'] ?? 'balanced');

	$riskCur = (string) ($editProfile['risk_level'] ?? 'balanced');

	$persCur = (string) ($editProfile['personality'] ?? 'default');

	$ctrlCur = (int) ($editProfile['ai_transfer_control'] ?? 1);

	echo '<hr><h3>Profil bearbeiten: Verein #' . $editClubId . '</h3>';

	if (class_exists('AiTransferProfileInferenceService')) {
		$suggest = AiTransferProfileInferenceService::inferProfile($db, $editClubId);
		echo '<p class="text-muted small">Vorschlag aus Spieldaten: <strong>' . escapeOutput(aiTransferAdminProfileLabel('philosophy', (string) ($suggest['philosophy'] ?? '')))

		. '</strong> / ' . escapeOutput(aiTransferAdminProfileLabel('risk', (string) ($suggest['risk_level'] ?? '')))

		. ' / ' . escapeOutput(aiTransferAdminProfileLabel('personality', (string) ($suggest['personality'] ?? '')))

		. ' <span class="text-muted">(' . escapeOutput(aiTransferAdminProfileHints((string) ($suggest['hints'] ?? ''))) . ')</span></p>';
	} else {
		echo '<p class="alert alert-warning small">Vorschlag nicht verfügbar: <code>AiTransferProfileInferenceService.class.php</code> fehlt auf dem Server.</p>';
	}

	echo '<form method="post" class="row g-3">';

	echo '<input type="hidden" name="tab" value="profiles" />';
	echo '<input type="hidden" name="ai_transfer_profile_save" value="1" />';

	echo '<input type="hidden" name="profile_club_id" value="' . $editClubId . '" />';

	echo '<div class="col-md-4"><label class="form-label">Philosophie</label><select class="form-select" name="profile_philosophy">';

	foreach (AiTransferClubProfileService::PHILOSOPHIES as $k => $label) {

		$sel = ($k === $philCur) ? ' selected' : '';

		echo '<option value="' . escapeOutput($k) . '"' . $sel . '>' . escapeOutput($label) . '</option>';

	}

	echo '</select></div>';

	echo '<div class="col-md-4"><label class="form-label">Risiko</label><select class="form-select" name="profile_risk">';

	foreach (AiTransferClubProfileService::RISK_LEVELS as $k => $label) {

		$sel = ($k === $riskCur) ? ' selected' : '';

		echo '<option value="' . escapeOutput($k) . '"' . $sel . '>' . escapeOutput($label) . '</option>';

	}

	echo '</select></div>';

	echo '<div class="col-md-4"><label class="form-label">Persönlichkeit</label><select class="form-select" name="profile_personality">';

	foreach (AiTransferClubProfileService::PERSONALITIES as $k => $label) {

		$sel = ($k === $persCur) ? ' selected' : '';

		echo '<option value="' . escapeOutput($k) . '"' . $sel . '>' . escapeOutput($label) . '</option>';

	}

	echo '</select></div>';

	echo '<div class="col-12"><label><input type="checkbox" name="profile_ai_control" value="1"' . ($ctrlCur ? ' checked' : '') . '> KI-Transfers für diesen Verein aktiv</label></div>';

	echo '<div class="col-12"><button type="submit" class="btn btn-primary"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Profil speichern</button></div>';

	echo '</form>';

	echo '<p class="text-muted small mt-2"><strong>Philosophie:</strong> balanced = normal; talent = hält junge Talente; stars = verkauft Stars selten; budget = verkauft teure Spieler eher.<br>';

	echo '<strong>Persönlichkeit:</strong> frugal = sparsam + mehr Verkäufe; talent_scout = junge Spieler; star_hunter = ältere Stars abgeben; panic_buyer = kauft teurer, verkauft nicht; club_romantic = verkauft seltener.</p>';

}

echo '</div>';

}



if ($activeTab === 'debug') {

echo '<form method="post" class="mb-3" style="display:inline-block;margin-right:8px;">';
echo '<input type="hidden" name="tab" value="debug" />';

echo '<input type="hidden" name="ai_transfer_run_now" value="1" />';

echo '<button type="submit" class="btn btn-info"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>KI-Lauf jetzt (einmalig)</button>';

echo '</form>';

echo '<p class="text-muted small">Cron-Job <code>aitrans</code> in Admin → Jobs. SQL: <code>install/updates/ai_transfer_system.sql</code></p>';

echo '<div class="card card-body mb-3"><h2>Simulation &amp; Debug</h2>';
echo '<p class="text-muted small">Analysiert einen Verein und erklärt seine Bedarfe, ohne Gesuch, Vorschlag oder Angebot zu erzeugen.</p>';
echo '<form method="post" class="row g-2">';
echo '<input type="hidden" name="ai_transfer_simulate" value="1">';
echo '<input type="hidden" name="tab" value="debug">';
echo '<div class="col-md-4"><input class="form-control" type="number" min="1" name="simulation_club_id" placeholder="Vereins-ID" required></div>';
echo '<div class="col-auto"><button class="btn btn-secondary" type="submit"' . (!empty($admin['r_demo']) ? ' disabled' : '') . '>Kaderanalyse simulieren</button></div>';
echo '</form>';
if (is_array($simulationResult)) {
	echo '<div class="mt-3"><strong>Kader:</strong> ' . (int) ($simulationResult['squad_count'] ?? 0)
		. ' &nbsp; <strong>Ø Alter:</strong> ' . number_format((float) ($simulationResult['avg_age'] ?? 0), 1, ',', '.') . '</div>';
	echo '<table class="table table-sm mt-2"><thead><tr><th>Position</th><th>Typ</th><th>Priorität</th><th>Grund</th></tr></thead><tbody>';
	foreach ((array) ($simulationResult['needs'] ?? array()) as $need) {
		echo '<tr><td>' . escapeOutput((string) ($need['group'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput((string) ($need['need_type'] ?? '')) . '</td>';
		echo '<td>' . (int) ($need['priority_score'] ?? 0) . '/100</td>';
		echo '<td>' . escapeOutput((string) ($need['label'] ?? $need['reason'] ?? '')) . '</td></tr>';
	}
	echo '</tbody></table>';
}
echo '</div>';

}



if ($activeTab === 'processes') {
	$filterLeagues = array(); $filterClubs = array();
	$fq = @$db->connection->query("SELECT id,name FROM liga ORDER BY name");
	while ($fq && ($fr = $fq->fetch_array())) $filterLeagues[] = $fr;
	if ($fq) $fq->free();
	$fq = @$db->connection->query("SELECT id,name,liga_id FROM verein WHERE name<>'' ORDER BY name");
	while ($fq && ($fr = $fq->fetch_array())) $filterClubs[] = $fr;
	if ($fq) $fq->free();
	echo '<div class="card card-body mb-3"><h2>KI-Transfers · letzte 48 Stunden</h2>';
	echo '<div class="btn-group mb-3">';
	foreach (array('all'=>'Alle','completed'=>'Abgeschlossen','rejected'=>'Abgelehnt','pending'=>'Offen','skipped'=>'Kein Bedarf / übersprungen','errors'=>'Fehler') as $key=>$label) {
		$url = '?site=ai-transfer-admin&tab=processes&history_status=' . urlencode($key) . '&history_league=' . $aiHistoryLeague . '&history_club=' . $aiHistoryClub;
		echo '<a class="btn ' . ($aiHistoryStatus === $key ? 'btn-primary' : 'btn-outline-secondary') . '" href="' . escapeOutput($url) . '">' . escapeOutput($label) . '</a>';
	}
	echo '</div><form method="get" class="row g-2"><input type="hidden" name="site" value="ai-transfer-admin"><input type="hidden" name="tab" value="processes"><input type="hidden" name="history_status" value="' . escapeOutput($aiHistoryStatus) . '">';
	echo '<div class="col-md-4"><select class="form-control" name="history_league"><option value="0">Alle Ligen</option>';
	foreach ($filterLeagues as $r) echo '<option value="' . (int) $r['id'] . '"' . ($aiHistoryLeague === (int) $r['id'] ? ' selected' : '') . '>' . escapeOutput($r['name']) . '</option>';
	echo '</select></div><div class="col-md-5"><select class="form-control" name="history_club"><option value="0">Alle Vereine</option>';
	foreach ($filterClubs as $r) {
		if ($aiHistoryLeague > 0 && (int) $r['liga_id'] !== $aiHistoryLeague) continue;
		echo '<option value="' . (int) $r['id'] . '"' . ($aiHistoryClub === (int) $r['id'] ? ' selected' : '') . '>' . escapeOutput($r['name']) . '</option>';
	}
	echo '</select></div><div class="col-auto"><button class="btn btn-primary">Filtern</button></div></form></div>';
}

if ($activeTab === 'processes' && count($recent)) {

	echo '<h2>Letzte KI-Aktivitäten</h2><table class="table table-sm table-striped"><thead><tr><th>Zeit</th><th>Liga</th><th>Verein</th><th>Spieler</th><th>Aktion</th><th>Betrag</th><th>Detail</th></tr></thead><tbody>';

	foreach ($recent as $row) {

		echo '<tr><td>' . escapeOutput(date('d.m.Y H:i', (int) ($row['created_at'] ?? 0))) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['league_name'] ?? '—')) . '</td>';

		echo '<td>' . escapeOutput((string) ($row['club_name'] ?? '#' . ($row['club_id'] ?? ''))) . '</td>';

		$activityPlayer = trim((string) ($row['player_name'] ?? ''));
		echo '<td>' . escapeOutput($activityPlayer !== '' ? $activityPlayer : ('#' . (int) ($row['player_id'] ?? 0))) . '</td>';

		echo '<td>' . escapeOutput(aiTransferAdminTranslateToken((string) ($row['action'] ?? ''))) . '</td>';

		echo '<td>' . number_format((int) ($row['amount'] ?? 0), 0, ',', '.') . '</td>';

		echo '<td><small>' . escapeOutput(aiTransferAdminTranslateText((string) ($row['detail'] ?? ''))) . '</small></td></tr>';

	}

	echo '</tbody></table>';

}

if ($activeTab === 'processes' && count($recentDecisions)) {
	echo '<h2>KI-Entscheidungsprotokoll</h2>';
	echo '<p class="text-muted small">Zeigt auch bewusst nicht ausgeführte Aktionen und ihre Gründe.</p>';
	echo '<table class="table table-sm table-striped"><thead><tr><th>Zeit</th><th>Liga</th><th>Verein</th><th>Spieler</th><th>Phase</th><th>Entscheidung</th><th>Warum?</th></tr></thead><tbody>';
	foreach ($recentDecisions as $row) {
		$context = json_decode((string) ($row['reason_data'] ?? ''), true);
		$explanation = aiTransferAdminExplainDecision($context);
		$summary = trim(strtok($explanation, "\n"));
		echo '<tr><td>' . escapeOutput(date('d.m.Y H:i', (int) ($row['created_at'] ?? 0))) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['league_name'] ?? '—')) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['club_name'] ?? ((int) ($row['club_id'] ?? 0) > 0 ? '#' . (int) $row['club_id'] : 'System'))) . '</td>';
		$decisionPlayer = trim((string) ($row['player_name'] ?? ''));
		echo '<td>' . escapeOutput($decisionPlayer !== '' ? $decisionPlayer : ('#' . (int) ($row['player_id'] ?? 0))) . '</td>';
		echo '<td>' . escapeOutput(aiTransferAdminTranslateToken((string) ($row['action_type'] ?? ''))) . '</td>';
		echo '<td>' . escapeOutput(aiTransferAdminTranslateToken((string) ($row['decision'] ?? ''))) . ' (' . (int) ($row['score'] ?? 0) . '/100)</td>';
		echo '<td><details><summary><small>' . escapeOutput($summary !== '' ? $summary : 'Details anzeigen') . '</small></summary><small style="white-space:pre-line">'
			. escapeOutput($explanation) . '</small></details></td></tr>';
	}
	echo '</tbody></table>';
}

$processTable = @$db->connection->query("SHOW TABLES LIKE 'core_transfer_process'");
$hasProcessTable = $processTable && (int) $processTable->num_rows > 0;
if ($processTable) $processTable->free();
if ($activeTab === 'processes' && $hasProcessTable) {
	$processWhere = array();
	if ($aiHistoryClub > 0) $processWhere[] = '(P.buyer_club_id=' . $aiHistoryClub . ' OR P.seller_club_id=' . $aiHistoryClub . ')';
	if ($aiHistoryLeague > 0) $processWhere[] = '(B.liga_id=' . $aiHistoryLeague . ' OR S.liga_id=' . $aiHistoryLeague . ')';
	$processStateSql = array(
		'completed' => "P.state IN ('completed','accepted','admin_pending')",
		'rejected' => "P.state IN ('rejected','declined','cancelled')",
		'pending' => "P.state IN ('pending','negotiating','countered','reviewing')",
		'skipped' => "(P.state LIKE '%skip%' OR P.reason_code LIKE '%no_need%' OR P.reason_code LIKE '%skip%')",
		'errors' => "(P.state LIKE '%error%' OR P.reason_code LIKE '%error%')",
	);
	if (isset($processStateSql[$aiHistoryStatus])) $processWhere[] = $processStateSql[$aiHistoryStatus];
	$processWhereSql = count($processWhere) ? ' WHERE ' . implode(' AND ', $processWhere) : '';
	$processRows = @$db->connection->query(
		"SELECT P.*,B.name AS buyer_name,S.name AS seller_name,TRIM(CONCAT(COALESCE(PL.vorname,''),' ',COALESCE(PL.nachname,''))) AS player_name,"
		. " PL.marktwert AS player_market_value,O.offer_amount,O.installment_seasons,O.loan_enabled,O.loan_fee,O.contract_salary,"
		. " VL.market_value AS valuation_market_value,VL.expected_low,VL.expected_high,VL.pain_limit,VL.factors_json AS valuation_factors_json FROM core_transfer_process P"
		. " LEFT JOIN verein B ON B.id=P.buyer_club_id LEFT JOIN verein S ON S.id=P.seller_club_id"
		. " LEFT JOIN spieler PL ON PL.id=P.player_id LEFT JOIN transfer_offer O ON O.id=P.offer_id"
		. " LEFT JOIN ai_transfer_valuation_log VL ON VL.id=(SELECT MAX(V2.id) FROM ai_transfer_valuation_log V2 WHERE V2.player_id=P.player_id AND V2.buyer_club_id=P.buyer_club_id AND (P.seller_club_id=0 OR V2.seller_club_id=P.seller_club_id) AND V2.created_at<=P.updated_at)"
		. $processWhereSql
		. " ORDER BY P.updated_at DESC LIMIT 100"
	);
	echo '<h2>Zentrale Transferprozesse</h2>';
	echo '<p class="text-muted small">Gemeinsame Spur für Bedarf → Kandidat → Prüfung → Verhandlung → Abschluss oder Abbruch. Jede Zeile enthält den sportlichen Anlass, die Preislogik und den vollständigen Verlauf.</p>';
	echo '<table class="table table-sm table-striped"><thead><tr><th>Zeit</th><th>Quelle</th><th>Käufer</th><th>Verkäufer</th><th>Spieler</th><th>Status</th><th>Entscheidungsgrund &amp; Konditionen</th></tr></thead><tbody>';
	while ($processRows && ($row = $processRows->fetch_array())) {
		$context = json_decode((string) ($row['context_json'] ?? ''), true);
		if (is_array($context) && isset($context['decision_context']) && is_array($context['decision_context'])) $context = $context['decision_context'];
		if (!is_array($context)) $context = array();
		if ((int) ($row['offer_amount'] ?? 0) > 0) {
			$context['amount'] = (int) $row['offer_amount'];
			if ((int)($row['player_market_value'] ?? 0) > 0) {
				$context['market_value'] = (int)$row['player_market_value'];
				$context['explanation'] = trim((string)($context['explanation'] ?? ''));
				if ($context['explanation'] === '') {
					$quote = round(((int)$row['offer_amount'] / max(1, (int)$row['player_market_value'])) * 100);
					$context['explanation'] = 'Das Angebot wurde zum damaligen Regelstand angenommen. Ablösequote: ' . $quote . '% des Marktwerts. Für ältere Abschlüsse wurden weitere Bewertungsfaktoren noch nicht vollständig protokolliert.';
				}
			}
			$context['installment_seasons'] = (int) ($row['installment_seasons'] ?? 1);
			$context['loan'] = (int) ($row['loan_enabled'] ?? 0);
			$context['loan_fee'] = (int) ($row['loan_fee'] ?? 0);
		}
		if ((int)($row['valuation_market_value'] ?? 0) > 0) {
			$context['market_value'] = (int)$row['valuation_market_value'];
			$context['expected_low'] = (int)($row['expected_low'] ?? 0);
			$context['expected_high'] = (int)($row['expected_high'] ?? 0);
			$context['pain_limit'] = (int)($row['pain_limit'] ?? 0);
			$context['valuation_factors'] = json_decode((string)($row['valuation_factors_json'] ?? ''), true);
		}
		if ((int)($context['amount'] ?? 0) > 0 && (int)($context['market_value'] ?? 0) > 0) {
			$context['price_to_market_pct'] = (int)round(((int)$context['amount'] / (int)$context['market_value']) * 100);
		}
		$explanation = aiTransferAdminExplainDecision($context);
		$historyLines = array();
		$historyQuery = @$db->connection->query("SELECT to_state,reason_code,context_json,created_at FROM core_transfer_process_history WHERE process_id=" . (int) $row['id'] . " ORDER BY id DESC LIMIT 8");
		while ($historyQuery && ($history = $historyQuery->fetch_array())) {
			$historyLines[] = date('d.m. H:i', (int) $history['created_at']) . ': ' . aiTransferAdminTranslateToken((string) $history['to_state'])
				. ' – ' . aiTransferAdminTranslateText((string) $history['reason_code']);
		}
		if ($historyQuery) $historyQuery->free();
		echo '<tr><td>' . escapeOutput(date('d.m.Y H:i', (int) $row['updated_at'])) . '</td>';
		echo '<td>' . escapeOutput(aiTransferAdminTranslateToken((string)$row['source_type']) . ' #' . $row['source_ref_id']) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['buyer_name'] ?: '#' . $row['buyer_club_id'])) . '</td>';
		echo '<td>' . escapeOutput((string) ($row['seller_name'] ?: ($row['seller_club_id'] ? '#' . $row['seller_club_id'] : '—'))) . '</td>';
		$processPlayer = trim((string) ($row['player_name'] ?? ''));
		echo '<td>' . escapeOutput($processPlayer !== '' ? $processPlayer : ('#' . (int) $row['player_id'])) . '</td><td><strong>' . escapeOutput(aiTransferAdminTranslateToken($row['state'])) . '</strong></td>';
		echo '<td><details><summary>' . escapeOutput(aiTransferAdminTranslateText((string) ($row['reason_code'] ?? 'Details'))) . '</summary><small style="white-space:pre-line">'
			. escapeOutput($explanation) . '</small>';
		if (count($historyLines)) echo '<hr class="my-1"><small>Verlauf:<br>' . escapeOutput(implode("\n", $historyLines)) . '</small>';
		if ((int) ($row['offer_id'] ?? 0) > 0) echo '<br><small>Angebot #' . (int) $row['offer_id'] . '</small>';
		echo '</details></td></tr>';
	}
	if ($processRows) $processRows->free();
	echo '</tbody></table>';
}
