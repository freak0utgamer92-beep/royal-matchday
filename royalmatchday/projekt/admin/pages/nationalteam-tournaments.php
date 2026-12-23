<?php

echo '<h1>' . getMessage('nationalteam_tournaments_navlabel') . ' 2.0</h1>';
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('NationalTeamTournamentService')) {
	throw new Exception('NationalTeamTournamentService not available.');
}
NationalTeamTournamentService::ensureSchema($db);

function ntTournamentAdminTs($field, $fallback = 0) {
	$value = isset($_POST[$field]) ? trim((string) $_POST[$field]) : '';
	if ($value === '') return (int) $fallback;
	$ts = strtotime(str_replace('T', ' ', $value));
	return $ts ? (int) $ts : (int) $fallback;
}

function ntTournamentAdminDateValue($ts) {
	return date('Y-m-d\TH:i', (int) $ts);
}

function ntTournamentAdminCompetitionName($competition) {
	$names = array(
		'wc' => 'Weltmeisterschaft (32)',
		'ec' => 'Europameisterschaft (24)',
		'wc_u19' => 'U19-Weltmeisterschaft (32)',
		'ec_u19' => 'U19-Europameisterschaft (24)'
	);
	return isset($names[$competition]) ? $names[$competition] : $competition;
}

$show = isset($_REQUEST['show']) ? trim((string) $_REQUEST['show']) : '';
$preview = null;
$selectedCompetition = isset($_REQUEST['competition']) ? trim((string) $_REQUEST['competition']) : 'wc';
if (!in_array($selectedCompetition, array('wc','ec','wc_u19','ec_u19'), true)) $selectedCompetition = 'wc';

if ($show === 'preview') {
	$preview = NationalTeamTournamentService::previewQualification($db, $selectedCompetition);
}

if (in_array($show, array('generate','publish','redraw','save_cycle','save_country','correct_group','correct_winner'), true)) {
	if ($admin['r_demo']) throw new Exception(getMessage('validationerror_no_changes_as_demo'));
}

if ($show === 'generate') {
	$seasonId = isset($_POST['season_id']) ? (int) $_POST['season_id'] : 0;
	if ($seasonId < 1) throw new Exception(getMessage('intcomp_generator_err_season'));
	$expectedCompetition = NationalTeamTournamentService::expectedSeniorCompetitionForSeason($db, $seasonId);
	if (in_array($selectedCompetition, array('wc','ec'), true) && $expectedCompetition !== '' && $selectedCompetition !== $expectedCompetition) {
		throw new Exception('Der aktive Vier-Saisons-Zyklus sieht für diese Saison ' . ntTournamentAdminCompetitionName($expectedCompetition) . ' vor.');
	}
	$md1 = ntTournamentAdminTs('group_md1');
	$options = array(
		'qualification_cutoff_ts' => ntTournamentAdminTs('qualification_cutoff'),
		'draw_ts' => ntTournamentAdminTs('draw_at'),
		'squad_deadline_ts' => ntTournamentAdminTs('squad_deadline'),
		'start_ts' => $md1,
		'group_md2_ts' => ntTournamentAdminTs('group_md2'),
		'group_md3_ts' => ntTournamentAdminTs('group_md3'),
		'round_of_16_ts' => ntTournamentAdminTs('round_of_16'),
		'quarterfinal_ts' => ntTournamentAdminTs('quarterfinal'),
		'semifinal_ts' => ntTournamentAdminTs('semifinal'),
		'third_place_ts' => ntTournamentAdminTs('third_place'),
		'final_ts' => ntTournamentAdminTs('final_at'),
		'group_time_offset_minutes' => isset($_POST['group_time_offset_minutes']) ? max(0, (int) $_POST['group_time_offset_minutes']) : 0,
		'prize_budget' => isset($_POST['prize_budget']) ? max(0, (int) $_POST['prize_budget']) : 0,
		'third_place_match' => !empty($_POST['third_place_match']) ? 1 : 0,
		'publish' => false
	);
	$tournamentId = NationalTeamTournamentService::generateTournamentForSeason($website, $db, $seasonId, $selectedCompetition, $options);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Turnierplanung wurde angelegt. Teilnehmer-Snapshot und Auslosung werden zu den festgelegten Stichtagen erstellt; der Spielplan bleibt bis zur Veröffentlichung gesperrt.');
	$_REQUEST['tournament_id'] = $tournamentId;
}

if ($show === 'publish') {
	$tournamentId = isset($_REQUEST['tournament_id']) ? (int) $_REQUEST['tournament_id'] : 0;
	NationalTeamTournamentService::publishTournament($db, $tournamentId);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Der Spielplan wurde veröffentlicht. Die Auslosung ist jetzt gesperrt.');
}

if ($show === 'redraw') {
	$tournamentId = isset($_REQUEST['tournament_id']) ? (int) $_REQUEST['tournament_id'] : 0;
	NationalTeamTournamentService::redrawTournament($db, $tournamentId);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Die Auslosung wurde neu durchgeführt und mit neuer Revision protokolliert.');
}

if ($show === 'save_cycle') {
	NationalTeamTournamentService::saveCycleSettings(
		$db,
		!empty($_POST['cycle_enabled']),
		isset($_POST['cycle_start_season_id']) ? (int) $_POST['cycle_start_season_id'] : 0
	);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Der WM-/EM-Zyklus wurde gespeichert.');
}

if ($show === 'save_country') {
	NationalTeamTournamentService::saveCountryLink(
		$db,
		isset($_POST['country_team_id']) ? (int) $_POST['country_team_id'] : 0,
		isset($_POST['country_id']) ? (int) $_POST['country_id'] : 0,
		isset($_POST['age_category']) ? (string) $_POST['age_category'] : 'senior'
	);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Die direkte Länder- und Verbandszuordnung wurde gespeichert.');
}

if ($show === 'correct_group') {
	NationalTeamTournamentService::correctParticipantGroup(
		$db,
		isset($_POST['tournament_id']) ? (int) $_POST['tournament_id'] : 0,
		isset($_POST['participant_id']) ? (int) $_POST['participant_id'] : 0,
		isset($_POST['target_group']) ? (string) $_POST['target_group'] : ''
	);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Gruppenzuordnung wurde als protokollierter Lostopf-Tausch korrigiert.');
}

if ($show === 'correct_winner') {
	NationalTeamTournamentService::correctMatchWinner(
		$db,
		isset($_POST['tournament_id']) ? (int) $_POST['tournament_id'] : 0,
		isset($_POST['match_id']) ? (int) $_POST['match_id'] : 0,
		isset($_POST['winner_team_id']) ? (int) $_POST['winner_team_id'] : 0,
		isset($_POST['reason']) ? (string) $_POST['reason'] : ''
	);
	echo createSuccessMessage(getMessage('alert_save_success'), 'Der Match-Sieger wurde korrigiert und protokolliert.');
}

$now = getNowAsTimestamp();
$defaults = array(
	'qualification_cutoff' => $now,
	'draw_at' => $now,
	'squad_deadline' => $now + (2 * 86400),
	'group_md1' => $now + (5 * 86400),
	'group_md2' => $now + (9 * 86400),
	'group_md3' => $now + (13 * 86400),
	'round_of_16' => $now + (16 * 86400),
	'quarterfinal' => $now + (22 * 86400),
	'semifinal' => $now + (26 * 86400),
	'third_place' => $now + (30 * 86400),
	'final_at' => $now + (31 * 86400)
);

echo '<div class="alert alert-info"><strong>Turnier-System 2.0:</strong> Qualifikation ausschließlich über die Weltrangliste, fester Ranking-Stichtag, gespeicherte Teilnehmer, vier Lostöpfe, drei Gruppenspieltage und ein fester K.-o.-Baum. Es wird niemals nach Team-ID aufgefüllt.</div>';

echo '<form action="' . $_SERVER['PHP_SELF'] . '" method="post" class="form-horizontal">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
echo '<fieldset><legend>Neues Turnier planen</legend>';
$formFields = array();
$formFields['season_id'] = array('type'=>'foreign_key','labelcolumns'=>'name','jointable'=>'saison','entity'=>'season','value'=>'','required'=>'true');
echo FormBuilder::createFormGroup($i18n, 'season_id', $formFields['season_id'], $formFields['season_id']['value'], 'intcomp_generator_label_');
echo '<div class="control-group"><label class="control-label">Wettbewerb</label><div class="controls"><select name="competition">';
foreach (array('wc','ec','wc_u19','ec_u19') as $competition) {
	echo '<option value="' . $competition . '"' . ($selectedCompetition === $competition ? ' selected' : '') . '>' . escapeOutput(ntTournamentAdminCompetitionName($competition)) . '</option>';
}
echo '</select><span class="help-block">Die regulären Formate sind fest: WM 32 Teams, EM 24 Teams.</span></div></div>';
$dateLabels = array(
	'qualification_cutoff'=>'Ranking-Stichtag',
	'draw_at'=>'Auslosung',
	'squad_deadline'=>'Kaderfrist',
	'group_md1'=>'Gruppenspieltag 1 / Turnierstart',
	'group_md2'=>'Gruppenspieltag 2',
	'group_md3'=>'Gruppenspieltag 3',
	'round_of_16'=>'Achtelfinale',
	'quarterfinal'=>'Viertelfinale',
	'semifinal'=>'Halbfinale',
	'third_place'=>'Spiel um Platz 3',
	'final_at'=>'Finale'
);
foreach ($dateLabels as $field => $label) {
	echo '<div class="control-group"><label class="control-label">' . escapeOutput($label) . '</label><div class="controls"><input type="datetime-local" name="' . $field . '" value="' . ntTournamentAdminDateValue($defaults[$field]) . '" required></div></div>';
}
echo '<div class="control-group"><label class="control-label">Zeitversatz je Gruppe/Spiel</label><div class="controls"><input type="number" min="0" name="group_time_offset_minutes" value="0"> Minuten</div></div>';
echo '<div class="control-group"><label class="control-label">FIFA-/UEFA-Turnierbudget</label><div class="controls"><input type="number" min="0" name="prize_budget" value="0"><span class="help-block">Von FIFA bzw. UEFA bereitgestelltes Budget; keine Teilnahmegebühr der Länder.</span></div></div>';
echo '<div class="control-group"><label class="control-label">Spiel um Platz 3</label><div class="controls"><label class="checkbox"><input type="checkbox" name="third_place_match" value="1"> aktivieren</label></div></div>';
echo '</fieldset><div class="form-actions">';
echo '<button type="submit" name="show" value="preview" class="btn">Qualifikation prüfen</button> ';
echo '<button type="submit" name="show" value="generate" class="btn btn-primary">Entwurf mit Auslosung anlegen</button>';
echo '</div></form>';

if (is_array($preview)) {
	$qualified = !empty($preview['qualified']);
	echo '<div class="alert ' . ($qualified ? 'alert-success' : 'alert-error') . '"><strong>Qualifikationsvorschau:</strong> '
		. (int) $preview['eligible_count'] . ' gültig gerankte Teams, benötigt werden ' . (int) $preview['required'] . '. '
		. ($qualified ? 'Das Teilnehmerfeld kann eingefroren werden.' : 'Das Turnier darf in diesem Zustand nicht erzeugt werden.') . '</div>';
	if (count($preview['unmapped'])) {
		echo '<h4>Ohne gültige Länder-/Verbandszuordnung</h4><ul>';
		foreach ($preview['unmapped'] as $row) echo '<li>' . escapeOutput((string) $row['name']) . '</li>';
		echo '</ul>';
	}
	if (count($preview['missing_u19'])) {
		echo '<h4>Fehlende U19-Verknüpfungen</h4><ul>';
		foreach ($preview['missing_u19'] as $row) echo '<li>' . escapeOutput((string) $row['name']) . '</li>';
		echo '</ul>';
	}
	echo '<h4>Aktuell qualifiziert</h4><div style="overflow-x:auto"><table class="table table-striped"><thead><tr><th>Weltrang</th><th>Team</th><th>Punkte</th><th>Kontinentalrang</th></tr></thead><tbody>';
	foreach ($preview['selected'] as $row) {
		echo '<tr><td>' . (int) $row['world_rank'] . '</td><td>' . escapeOutput((string) $row['name']) . '</td><td>' . escapeOutput((string) $row['points']) . '</td><td>' . ((int) $row['continental_rank'] ?: '-') . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

$tournaments = NationalTeamTournamentService::getAdminTournaments($db, 100);
echo '<fieldset><legend>Turnierübersicht</legend>';
if (!count($tournaments)) {
	echo '<p>Noch kein Turnier im System 2.0 vorhanden.</p>';
} else {
	echo '<div style="overflow-x:auto"><table class="table table-striped"><thead><tr><th>Saison</th><th>Turnier</th><th>Status</th><th>Stichtag</th><th>Auslosung</th><th>Start</th><th>Teilnehmer</th><th>Aktionen</th></tr></thead><tbody>';
	foreach ($tournaments as $t) {
		$id = (int) $t['id'];
		echo '<tr><td>' . escapeOutput((string) ($t['season_name'] ?: $t['season_id'])) . '</td><td>' . escapeOutput((string) $t['name']) . '</td><td><strong>' . escapeOutput((string) $t['status']) . '</strong></td>';
		echo '<td>' . date('d.m.Y H:i', (int) $t['qualification_cutoff_ts']) . '</td><td>' . date('d.m.Y H:i', (int) $t['draw_ts']) . ' (Rev. ' . (int) $t['draw_revision'] . ')</td>';
		echo '<td>' . date('d.m.Y H:i', (int) $t['start_ts']) . '</td><td>' . (int) $t['team_count'] . '</td><td>';
		echo '<a class="btn btn-mini" href="?site=' . urlencode($site) . '&tournament_id=' . $id . '">Details</a> ';
		if ((int) $t['published_at'] < 1 && (int) $t['draw_revision'] > 0) {
			echo '<a class="btn btn-mini" href="?site=' . urlencode($site) . '&show=redraw&tournament_id=' . $id . '">Neu auslosen</a> ';
			echo '<a class="btn btn-mini btn-primary" href="?site=' . urlencode($site) . '&show=publish&tournament_id=' . $id . '">Spielplan veröffentlichen</a>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
}
echo '</fieldset>';

$detailId = isset($_REQUEST['tournament_id']) ? (int) $_REQUEST['tournament_id'] : 0;
if ($detailId > 0) {
	$detail = NationalTeamTournamentService::getTournament($db, $detailId);
	if ($detail) {
		echo '<fieldset><legend>' . escapeOutput((string) $detail['name']) . ' – Teilnehmer, Lostöpfe und Gruppen</legend>';
		$participants = NationalTeamTournamentService::getTournamentParticipants($db, $detailId);
		echo '<div style="overflow-x:auto"><table class="table table-striped"><thead><tr><th>Topf</th><th>Gruppe</th><th>Team</th><th>Weltrang am Stichtag</th><th>Punkte</th><th>Qualifikation</th><th>Korrektur</th></tr></thead><tbody>';
		foreach ($participants as $p) {
			echo '<tr><td>' . (int) $p['pot_number'] . '</td><td>' . escapeOutput((string) $p['group_name']) . '</td><td>' . escapeOutput((string) $p['name']) . '</td><td>' . (int) $p['world_rank'] . '</td><td>' . escapeOutput((string) $p['ranking_points']) . '</td><td>' . escapeOutput((string) $p['qualification_type']) . '</td><td>';
			if ((int) $detail['published_at'] < 1) {
				echo '<form method="post" action="' . $_SERVER['PHP_SELF'] . '" style="margin:0;white-space:nowrap"><input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="show" value="correct_group"><input type="hidden" name="tournament_id" value="' . $detailId . '"><input type="hidden" name="participant_id" value="' . (int) $p['id'] . '"><select name="target_group" class="input-mini">';
				for ($g = 0; $g < (int) $detail['group_count']; $g++) {
					$group = chr(65 + $g);
					echo '<option value="' . $group . '"' . ((string) $p['group_name'] === $group ? ' selected' : '') . '>' . $group . '</option>';
				}
				echo '</select> <button type="submit" class="btn btn-mini">Tauschen</button></form>';
			} else echo '-';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		$winnerIssues = $db->querySelect(
			'M.id,M.pokalrunde,M.home_verein,M.gast_verein,H.name AS home_name,G.name AS guest_name',
			'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein',
			"M.nationalteam_tournament_id = %d AND M.berechnet = '1' AND M.elfmeter = '1' AND M.winner_team_id = 0 ORDER BY M.datum ASC,M.id ASC",
			$detailId,
			100
		);
		$issueRows = array();
		while ($issue = $winnerIssues->fetch_array()) $issueRows[] = $issue;
		$winnerIssues->free();
		if (count($issueRows)) {
			echo '<h4>K.-o.-Spiele ohne eindeutigen Match-Engine-Sieger</h4><div class="alert alert-error">Die Turnierautomatik bleibt bei diesen Spielen bewusst stehen. Es gibt keinen Team-ID-Fallback.</div>';
			foreach ($issueRows as $issue) {
				echo '<form method="post" action="' . $_SERVER['PHP_SELF'] . '" class="form-inline"><input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="show" value="correct_winner"><input type="hidden" name="tournament_id" value="' . $detailId . '"><input type="hidden" name="match_id" value="' . (int) $issue['id'] . '"><strong>' . escapeOutput((string) $issue['pokalrunde']) . ' #' . (int) $issue['id'] . ':</strong> <select name="winner_team_id"><option value="' . (int) $issue['home_verein'] . '">' . escapeOutput((string) $issue['home_name']) . '</option><option value="' . (int) $issue['gast_verein'] . '">' . escapeOutput((string) $issue['guest_name']) . '</option></select> <input type="text" name="reason" placeholder="Begründung" required> <button class="btn btn-danger" type="submit">Sieger korrigieren</button></form>';
			}
		}
		echo '<h4>Protokoll</h4><table class="table table-striped"><thead><tr><th>Zeit</th><th>Ereignis</th><th>Hinweis</th></tr></thead><tbody>';
		foreach (NationalTeamTournamentService::getTournamentEvents($db, $detailId, 100) as $event) {
			echo '<tr><td>' . date('d.m.Y H:i', (int) $event['created_at']) . '</td><td>' . escapeOutput((string) $event['event_type']) . '</td><td>' . escapeOutput((string) $event['message']) . '</td></tr>';
		}
		echo '</tbody></table></fieldset>';
	}
}

$cycle = NationalTeamTournamentService::getCycleSettings($db);
echo '<form action="' . $_SERVER['PHP_SELF'] . '" method="post" class="form-horizontal"><input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="show" value="save_cycle">';
echo '<fieldset><legend>WM-/EM-Zyklus</legend>';
echo '<div class="control-group"><label class="control-label">Zyklus aktiv</label><div class="controls"><label class="checkbox"><input type="checkbox" name="cycle_enabled" value="1"' . (!empty($cycle['enabled']) ? ' checked' : '') . '> EM in Saison +1, WM in Saison +3; danach alle vier Saisons</label></div></div>';
echo '<div class="control-group"><label class="control-label">Start-Saison (Saison 1)</label><div class="controls"><input type="number" min="1" name="cycle_start_season_id" value="' . (int) ($cycle['cycle_start_season_id'] ?? 0) . '"><span class="help-block">Saison 1 ist turnierfrei. Das System verhindert gleichzeitige WM und EM; die Anlage bleibt bewusst admin-gesteuert.</span></div></div>';
echo '</fieldset><div class="form-actions"><button class="btn btn-primary" type="submit">Zyklus speichern</button></div></form>';

$nationalTeams = array();
$teamsRes = $db->querySelect('id,name', 'verein', "nationalteam = '1' ORDER BY name ASC", array(), 1000);
while ($row = $teamsRes->fetch_array()) $nationalTeams[] = $row;
$teamsRes->free();
$countries = array();
$countriesRes = $db->querySelect('FC.id,FC.name,F.code AS federation_code', 'federation_country AS FC LEFT JOIN federation AS F ON F.id = FC.continental_federation_id', '1=1 ORDER BY FC.name ASC', array(), 1000);
while ($row = $countriesRes->fetch_array()) $countries[] = $row;
$countriesRes->free();
echo '<form action="' . $_SERVER['PHP_SELF'] . '" method="post" class="form-horizontal"><input type="hidden" name="site" value="' . escapeOutput($site) . '"><input type="hidden" name="show" value="save_country">';
echo '<fieldset><legend>Länder-/Verbandszuordnung korrigieren</legend><div class="alert alert-info">Diese direkte Zuordnung ersetzt den unsicheren Namensvergleich. Für die EM zählt der hier hinterlegte Kontinentalverband UEFA.</div>';
echo '<div class="control-group"><label class="control-label">Nationalteam</label><div class="controls"><select name="country_team_id">';
foreach ($nationalTeams as $team) echo '<option value="' . (int) $team['id'] . '">' . escapeOutput((string) $team['name']) . '</option>';
echo '</select></div></div>';
echo '<div class="control-group"><label class="control-label">Land / Verband</label><div class="controls"><select name="country_id">';
foreach ($countries as $country) echo '<option value="' . (int) $country['id'] . '">' . escapeOutput((string) $country['name']) . ' (' . escapeOutput((string) ($country['federation_code'] ?: '-')) . ')</option>';
echo '</select></div></div>';
echo '<div class="control-group"><label class="control-label">Altersklasse</label><div class="controls"><select name="age_category"><option value="senior">A-Nationalteam</option><option value="u19">U19</option></select></div></div>';
echo '</fieldset><div class="form-actions"><button class="btn btn-primary" type="submit">Zuordnung speichern</button></div></form>';

?>
