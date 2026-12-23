<?php
/**
 * Admin: Vereinsübernahmen 2.0 / Bewerbungen.
 */
if (!$admin['r_admin']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	exit;
}

if (!class_exists('ClubTakeoverApplicationService')) {
	$svc = __DIR__ . '/../../classes/services/ClubTakeoverApplicationService.class.php';
	if (is_file($svc)) {
		require_once $svc;
	}
}

if (!class_exists('ClubTakeoverApplicationService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'ClubTakeoverApplicationService fehlt.', true);
	return;
}

ClubTakeoverApplicationService::ensureSchema($db);
$flash = '';
$activeTab = 'cta-all';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($admin['r_demo'])) {
	$flash = '<p class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = isset($_POST['action']) ? (string) $_POST['action'] : '';
	try {
		if ($action === 'save_settings') {
			$deadlineRaw = trim((string) ($_POST['application_deadline'] ?? ''));
			ClubTakeoverApplicationService::saveSettings($db, array(
				'enabled' => !empty($_POST['enabled']) ? '1' : '0',
				'marketvalue_threshold' => (string) max(0, (int) ($_POST['marketvalue_threshold'] ?? 40000000)),
				'application_deadline_at' => (string) ClubTakeoverApplicationService::parseDeadline($deadlineRaw),
				'nationalteam_default_mode' => (string) ($_POST['nationalteam_default_mode'] ?? 'application'),
				'nationalteam_vacancy_to_application' => !empty($_POST['nationalteam_vacancy_to_application']) ? '1' : '0',
			));
			$flash = '<p class="alert alert-success">Einstellungen gespeichert.</p>';
		} elseif ($action === 'league_rule') {
			ClubTakeoverApplicationService::setLeagueRule($db, (int) ($_POST['league_id'] ?? 0), (string) ($_POST['mode'] ?? 'direct'));
			$flash = '<p class="alert alert-success">Liga-Regel gespeichert.</p>';
		} elseif ($action === 'club_rule') {
			$deadlineRaw = trim((string) ($_POST['club_deadline'] ?? ''));
			ClubTakeoverApplicationService::setClubRule($db, (int) ($_POST['club_id'] ?? 0), (string) ($_POST['mode'] ?? 'direct'), ClubTakeoverApplicationService::parseDeadline($deadlineRaw));
			$flash = '<p class="alert alert-success">Vereins-Regel gespeichert.</p>';
		} elseif ($action === 'bulk_league_rule') {
			$leagueId = (int) ($_POST['bulk_league_id'] ?? 0);
			$mode = (string) ($_POST['bulk_mode'] ?? 'application');
			if (!in_array($mode, array('direct','application','locked'), true)) $mode = 'application';
			$bulkClubs = $db->querySelect('id', 'verein', 'liga_id = %d AND status = 1 AND nationalteam != \'1\'', $leagueId, 500);
			$changed = 0;
			while ($bc = $bulkClubs->fetch_array()) { ClubTakeoverApplicationService::setClubRule($db, (int) $bc['id'], $mode, 0); $changed++; }
			$bulkClubs->free();
			ClubTakeoverApplicationService::setLeagueRule($db, $leagueId, $mode);
			$flash = '<p class="alert alert-success">' . $changed . ' Vereine der Liga wurden gesammelt umgestellt.</p>';
		} elseif ($action === 'bulk_club_rules') {
			$activeTab = 'cta-bulk-only';
			$ids = isset($_POST['club_rule_ids']) && is_array($_POST['club_rule_ids']) ? array_map('intval', $_POST['club_rule_ids']) : array();
			$common = (string) ($_POST['selected_mode'] ?? '');
			$modes = array('direct','application','locked'); $changed = 0;
			foreach ($ids as $id) {
				$mode = $common !== '' ? $common : (string) ($_POST['club_rule_mode'][$id] ?? 'application');
				if (!in_array($mode, $modes, true)) $mode = 'application';
				ClubTakeoverApplicationService::setClubRule($db, $id, $mode, 0); $changed++;
			}
			$flash = '<p class="alert alert-success">' . $changed . ' ausgewählte Vereine aktualisiert.</p>';
		} elseif ($action === 'decide') {
			ClubTakeoverApplicationService::decideApplication($db, (int) ($_POST['application_id'] ?? 0), 0, (string) ($_POST['decision'] ?? 'reject'), (string) ($_POST['admin_note'] ?? ''));
			$flash = '<p class="alert alert-success">Bewerbung wurde entschieden.</p>';
		}
	} catch (Throwable $e) {
		$flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
}

$settings = ClubTakeoverApplicationService::getSettings($db);
$leagueRules = ClubTakeoverApplicationService::getLeagueRules($db);
$clubRules = ClubTakeoverApplicationService::getClubRules($db);
$apps = ClubTakeoverApplicationService::listApplications($db, 'all');

$leagues = array();
$lr = $db->querySelect('id, name, land', 'liga', '1=1 ORDER BY land ASC, name ASC', array(), 500);
while ($row = $lr->fetch_array()) {
	$leagues[] = $row;
}
$lr->free();

$clubs = array();
$cr = $db->querySelect(
	'id, name, liga_id, (SELECT COALESCE(SUM(P.marktwert),0) FROM spieler AS P WHERE P.verein_id = verein.id AND P.status = 1) AS squad_marketvalue',
	'verein',
	"status = 1 AND (user_id IS NULL OR user_id = 0 OR interimmanager = '1') AND nationalteam != '1' AND is_reserve != 1 ORDER BY liga_id ASC, name ASC",
	array(),
	500
);
while ($row = $cr->fetch_array()) {
	$clubs[] = $row;
}
$cr->free();

$nationalTeams = array();
$nr = $db->querySelect('id, name, kurz', 'verein', "status = 1 AND nationalteam = '1' AND name NOT LIKE '%% U19' ORDER BY name ASC", array(), 500);
while ($row = $nr->fetch_array()) {
	$nationalTeams[] = $row;
}
$nr->free();

if (!function_exists('ctaModeOptions')) {
	function ctaModeOptions($selected) {
		$modes = array('direct' => 'Direkt', 'application' => 'Bewerbung', 'locked' => 'Gesperrt');
		$out = '';
		foreach ($modes as $key => $label) {
			$out .= '<option value="' . escapeOutput($key) . '"' . ($selected === $key ? ' selected="selected"' : '') . '>' . escapeOutput($label) . '</option>';
		}
		return $out;
	}
}

// Muss exakt dieselbe Reihenfolge wie ClubTakeoverApplicationService::getAvailability()
// abbilden. Die Massenansicht darf nicht nur die gespeicherte Regel zeigen, denn
// die öffentliche Freie-Vereine-Seite berücksichtigt zusätzlich die Marktwert-Schwelle.
$effectiveClubAvailability = array();
$applicationsEnabled = (int) ($settings['enabled'] ?? 1) === 1;
$marketValueThreshold = max(0, (int) ($settings['marketvalue_threshold'] ?? 40000000));
foreach ($clubs as $club) {
	$clubId = (int) $club['id'];
	$leagueId = (int) $club['liga_id'];
	$marketValue = max(0, (int) ($club['squad_marketvalue'] ?? 0));
	$mode = 'direct';
	$source = $applicationsEnabled ? 'Globaler Standard' : 'Bewerbungen deaktiviert';
	if ($applicationsEnabled && array_key_exists($clubId, $clubRules)) {
		$rule = $clubRules[$clubId];
		$mode = is_array($rule) ? (string) ($rule['mode'] ?? 'direct') : (string) $rule;
		$source = 'Einzelverein-Regel';
	} elseif ($applicationsEnabled && array_key_exists($leagueId, $leagueRules)) {
		$mode = (string) $leagueRules[$leagueId];
		$source = 'Liga-Regel';
	} elseif ($applicationsEnabled && $marketValueThreshold > 0 && $marketValue >= $marketValueThreshold) {
		$mode = 'application';
		$source = 'Marktwert-Schwelle (' . number_format($marketValueThreshold, 0, ',', '.') . ' €)';
	}
	$effectiveClubAvailability[$clubId] = array(
		'mode' => in_array($mode, array('direct', 'application', 'locked'), true) ? $mode : 'direct',
		'source' => $source,
		'marketvalue' => $marketValue,
	);
}

echo '<h1>Vereinsbewerbungen</h1>';
echo '<p class="text-muted">Steuert, welche freien Vereine direkt übernommen werden können und welche nur per Bewerbung vergeben werden.</p>';
echo $flash;
echo '<style>.cta-tabbar{display:flex;gap:6px;margin:12px 0}.cta-tabbar button{padding:8px 14px;border:1px solid var(--ac-border);background:var(--ac-card);color:var(--ac-muted);border-radius:5px}.cta-tabbar button.active{background:var(--ac-red);color:#fff;}</style><div class="cta-tabbar"><button type="button" class="' . ($activeTab === 'cta-all' ? 'active' : '') . '" data-cta-target="cta-all">Regeln & Bewerbungen</button><button type="button" class="' . ($activeTab === 'cta-bulk-only' ? 'active' : '') . '" data-cta-target="cta-bulk-only">Massenregeln nach Liga</button></div>';

echo '<div class="row">';
echo '<div class="col-md-4" id="cta-rules-pane"' . ($activeTab === 'cta-bulk-only' ? ' style="display:none"' : '') . '>';
echo '<div class="card mb-3"><div class="card-header"><strong>Globale Regeln</strong></div><div class="card-body">';
echo '<form method="post">';
echo '<input type="hidden" name="action" value="save_settings" />';
echo '<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enabled" value="1"' . ((int) ($settings['enabled'] ?? 1) ? ' checked="checked"' : '') . ' /> Bewerbungen aktivieren</label>';
echo '<div class="mb-2"><label>Automatisch Bewerbung ab Marktwert</label><input class="form-control" type="number" name="marketvalue_threshold" value="' . (int) ($settings['marketvalue_threshold'] ?? 40000000) . '" /></div>';
echo '<div class="mb-2"><label>Standardfrist für Marktwert-/Liga-Regeln</label><input class="form-control" type="text" name="application_deadline" value="' . escapeOutput(date('Y-m-d H:i', ClubTakeoverApplicationService::parseDeadline($settings['application_deadline_at'] ?? ''))) . '" /><small class="text-muted">Format: 2026-07-31 20:00. Einzelvereine können darunter eine eigene Frist erhalten.</small></div>';
echo '<hr><h5>Nationalmannschaften</h5>';
echo '<div class="mb-2"><label>Standard-Vergabe für freie Nationalteams</label><select class="form-control" name="nationalteam_default_mode">' . ctaModeOptions((string) ($settings['nationalteam_default_mode'] ?? 'application')) . '</select></div>';
echo '<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="nationalteam_vacancy_to_application" value="1"' . ((int) ($settings['nationalteam_vacancy_to_application'] ?? 1) ? ' checked="checked"' : '') . ' /> Nach Rücktritt/Entlassung automatisch auf „Bewerbung“ stellen</label>';
echo '<button class="btn btn-primary" type="submit">Speichern</button>';
echo '</form>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-header"><strong>Liga-Regel</strong></div><div class="card-body">';
echo '<form method="post">';
echo '<input type="hidden" name="action" value="league_rule" />';
echo '<select class="form-control mb-2" name="league_id">';
foreach ($leagues as $league) {
	echo '<option value="' . (int) $league['id'] . '">' . escapeOutput((string) $league['land'] . ' · ' . (string) $league['name']) . '</option>';
}
echo '</select>';
echo '<select class="form-control mb-2" name="mode">' . ctaModeOptions('application') . '</select>';
echo '<button class="btn btn-secondary" type="submit">Liga-Regel setzen</button>';
echo '</form>';
if (count($leagueRules)) {
	echo '<hr><small>';
	foreach ($leagueRules as $lid => $mode) {
		echo 'Liga ' . (int) $lid . ': ' . escapeOutput($mode) . '<br>';
	}
	echo '</small>';
}
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-header"><strong>Einzelne Nationalmannschaft</strong></div><div class="card-body">';
echo '<p class="text-muted small">Überschreibt die globale Nationalteam-Regel. So kann jedes Land einzeln direkt, per Bewerbung oder gesperrt vergeben werden.</p>';
echo '<form method="post"><input type="hidden" name="action" value="club_rule" />';
echo '<select class="form-control mb-2" name="club_id">';
foreach ($nationalTeams as $team) {
	echo '<option value="' . (int) $team['id'] . '">' . escapeOutput((string) $team['name'] . ' (' . (string) $team['kurz'] . ')') . '</option>';
}
echo '</select>';
echo '<select class="form-control mb-2" name="mode">' . ctaModeOptions('application') . '</select>';
echo '<div class="mb-2"><label>Bewerbungsfrist</label><input class="form-control" type="text" name="club_deadline" value="' . escapeOutput(date('Y-m-d H:i', time() + 7 * 24 * 3600)) . '" /></div>';
echo '<button class="btn btn-secondary" type="submit">Nationalteam-Regel setzen</button></form>';
echo '</div></div>';

echo '<div class="card mb-3"><div class="card-header"><strong>Einzelverein-Regel</strong></div><div class="card-body">';
echo '<form method="post">';
echo '<input type="hidden" name="action" value="club_rule" />';
echo '<select class="form-control mb-2" name="club_id">';
foreach ($clubs as $club) {
	echo '<option value="' . (int) $club['id'] . '">' . escapeOutput((string) $club['name'] . ' (ID ' . (int) $club['id'] . ')') . '</option>';
}
echo '</select>';
echo '<select class="form-control mb-2" name="mode">' . ctaModeOptions('application') . '</select>';
echo '<div class="mb-2"><label>Bewerbungsfrist für diesen Verein</label><input class="form-control" type="text" name="club_deadline" value="' . escapeOutput(date('Y-m-d H:i', time() + 7 * 24 * 3600)) . '" /><small class="text-muted">Diese Frist überschreibt die Standardfrist.</small></div>';
echo '<button class="btn btn-secondary" type="submit">Vereins-Regel setzen</button>';
echo '</form>';
if (count($clubRules)) {
	echo '<hr><small>';
	foreach ($clubRules as $cid => $rule) {
		$mode = is_array($rule) ? (string) ($rule['mode'] ?? 'direct') : (string) $rule;
		$deadline = is_array($rule) ? (int) ($rule['deadline_at'] ?? 0) : 0;
		echo 'Verein ' . (int) $cid . ': ' . escapeOutput($mode);
		if ($deadline > 0) {
			echo ' · Frist: ' . escapeOutput(ClubTakeoverApplicationService::formatDeadline($deadline));
		}
		echo '<br>';
	}
	echo '</small>';
}
echo '</div></div>';
echo '</div>';

echo '<div id="cta-bulk-only"' . ($activeTab === 'cta-bulk-only' ? '' : ' style="display:none"') . ' class="card mb-3"><div class="card-header"><strong>Massenregeln: freie Vereine</strong></div><div class="card-body"><p class="text-muted">Es werden nur aktuell managerlose Vereine angezeigt. Eine manuelle Dropdown-Änderung markiert den Verein automatisch zum Speichern.</p><form method="post"><input type="hidden" name="action" value="bulk_club_rules" /><label>Liga filtern</label><select id="cta-league-filter" class="form-control mb-2"><option value="0">Alle Ligen</option>';
foreach ($leagues as $league) echo '<option value="' . (int)$league['id'] . '">' . escapeOutput((string)$league['land'] . ' · ' . (string)$league['name']) . '</option>';
echo '</select><div style="max-height:420px;overflow:auto"><table class="table table-condensed"><thead><tr><th></th><th>Verein</th><th>Kader-Marktwert</th><th>Wirksamer Status</th></tr></thead><tbody>';
foreach ($clubs as $club) {
	$cid = (int) $club['id'];
	$availability = $effectiveClubAvailability[$cid] ?? array('mode' => 'direct', 'source' => 'Globaler Standard', 'marketvalue' => 0);
	echo '<tr class="cta-club-row" data-league="' . (int) $club['liga_id'] . '">';
	echo '<td><input class="cta-club-check" type="checkbox" name="club_rule_ids[]" value="' . $cid . '"></td>';
	echo '<td>' . escapeOutput($club['name']) . '</td>';
	echo '<td>' . number_format((int) $availability['marketvalue'], 0, ',', '.') . ' €</td>';
	echo '<td><select class="cta-club-mode" name="club_rule_mode[' . $cid . ']">' . ctaModeOptions((string) $availability['mode']) . '</select><br><small class="muted">Wirksam auf Freie Vereine: ' . escapeOutput((string) $availability['mode']) . ' · Quelle: ' . escapeOutput((string) $availability['source']) . '</small></td>';
	echo '</tr>';
}
echo '</tbody></table></div><select name="selected_mode" class="form-control mb-2"><option value="">Einzelstatus verwenden</option>'.ctaModeOptions('application').'</select><button class="btn btn-primary" type="submit">Ausgewählte Vereine speichern</button></form></div></div>';

echo '<div class="col-md-8" id="cta-apps-pane"' . ($activeTab === 'cta-bulk-only' ? ' style="display:none"' : '') . '>';
echo '<div class="card"><div class="card-header"><strong>Bewerbungen</strong></div><div class="card-body">';
if (!count($apps)) {
	echo '<p class="text-muted">Noch keine Bewerbungen vorhanden.</p>';
} else {
	echo '<div class="table-responsive"><table class="table table-striped table-bordered align-middle">';
	echo '<thead><tr><th>Verein</th><th>Bewerber</th><th>Status</th><th>Bewerbung</th><th>Aktion</th></tr></thead><tbody>';
	foreach ($apps as $app) {
		$status = (string) ($app['status'] ?? '');
		echo '<tr>';
		echo '<td><strong>' . escapeOutput((string) ($app['club_name'] ?? '')) . '</strong><br><small>' . escapeOutput((string) ($app['league_name'] ?? '')) . '</small></td>';
		echo '<td><strong>' . escapeOutput((string) ($app['user_name'] ?? '')) . '</strong><br><small>Highscore: ' . (int) ($app['user_highscore'] ?? 0) . '</small></td>';
		echo '<td>' . escapeOutput($status) . '<br><small>Frist: ' . escapeOutput(ClubTakeoverApplicationService::formatDeadline((int) ($app['deadline_at'] ?? 0))) . '</small></td>';
		echo '<td><small><strong>Aktivität:</strong> ' . escapeOutput((string) ($app['activity_level'] ?? '')) . '</small><br>' . nl2br(escapeOutput((string) ($app['motivation'] ?? ''))) . '</td>';
		echo '<td>';
		if ($status === 'pending') {
			echo '<form method="post" style="margin-bottom:6px;">';
			echo '<input type="hidden" name="action" value="decide" />';
			echo '<input type="hidden" name="application_id" value="' . (int) $app['id'] . '" />';
			echo '<textarea class="form-control mb-1" name="admin_note" placeholder="Notiz/Nachricht"></textarea>';
			echo '<button class="btn btn-success btn-sm" name="decision" value="accept" type="submit">Annehmen</button> ';
			echo '<button class="btn btn-danger btn-sm" name="decision" value="reject" type="submit">Ablehnen</button>';
			echo '</form>';
		} else {
			echo '<small>' . escapeOutput((string) ($app['admin_note'] ?? '')) . '</small>';
		}
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}
echo '</div></div>';
echo '</div>';
echo '</div>';
echo '<script>(function(){var b=document.querySelectorAll("[data-cta-target]");for(var i=0;i<b.length;i++)b[i].onclick=function(){var t=this.getAttribute("data-cta-target");for(var j=0;j<b.length;j++)b[j].classList.remove("active");this.classList.add("active");var bulk=document.getElementById("cta-bulk-only"),rules=document.getElementById("cta-rules-pane"),apps=document.getElementById("cta-apps-pane");if(bulk)bulk.style.display=(t==="cta-bulk-only"?"block":"none");if(rules)rules.style.display=(t==="cta-bulk-only"?"none":"block");if(apps)apps.style.display=(t==="cta-bulk-only"?"none":"block");};})();</script>';
echo '<script>(function(){var s=document.getElementById("cta-league-filter");if(!s)return;s.onchange=function(){var rows=document.querySelectorAll(".cta-club-row");for(var i=0;i<rows.length;i++)rows[i].style.display=(!this.value||this.value==="0"||rows[i].getAttribute("data-league")===this.value)?"":"none";};})();</script>';
echo '<script>(function(){var modes=document.querySelectorAll(".cta-club-mode");for(var i=0;i<modes.length;i++)modes[i].onchange=function(){var row=this;while(row&&row.tagName!=="TR")row=row.parentNode;var check=row?row.querySelector(".cta-club-check"):null;if(check)check.checked=true;};})();</script>';
?>
