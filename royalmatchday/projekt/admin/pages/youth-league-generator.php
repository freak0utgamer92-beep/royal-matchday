<?php

echo '<h1>' . escapeOutput(getMessage('youth_league_generator_navlabel')) . '</h1>';
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('YouthLeagueDataService')) {
	throw new Exception('YouthLeagueDataService not available.');
}
YouthLeagueDataService::ensureSchema($db);

if (!function_exists('resolveScheduleTemplateFromLeague')) {
	function resolveScheduleTemplateFromLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return null;

		$sr = $db->querySelect('id', 'saison', 'liga_id = %d ORDER BY id DESC', $leagueId, 1);
		$srow = $sr ? $sr->fetch_array() : null;
		if ($sr) { $sr->free(); }
		$seasonId = $srow ? (int) ($srow['id'] ?? 0) : 0;
		if ($seasonId < 1) return null;

		$mr = $db->querySelect('spieltag, MIN(datum) AS ts', 'spiel', "liga_id = %d AND saison_id = %d AND spieltyp = 'Ligaspiel' GROUP BY spieltag ORDER BY spieltag ASC", array($leagueId, $seasonId), 40);
		$days = array();
		while ($m = $mr->fetch_array()) {
			$days[] = array('matchday' => (int) ($m['spieltag'] ?? 0), 'ts' => (int) ($m['ts'] ?? 0));
		}
		$mr->free();
		if (!count($days) || (int) ($days[0]['ts'] ?? 0) < 1) return null;

		$firstTs = (int) $days[0]['ts'];
		$gapDays = 7;
		if (count($days) >= 2) {
			$delta = max(86400, ((int) $days[1]['ts'] - (int) $days[0]['ts']));
			$gapDays = max(1, min(30, (int) round($delta / 86400)));
		}

		return array(
			'first_ts' => $firstTs,
			'timebreak_days' => $gapDays,
			'timebreak_rounds' => $gapDays,
			'rounds' => 2
		);
	}
}

$show = isset($_REQUEST['show']) ? $_REQUEST['show'] : '';
if ($show==='generate' && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne das Formular erneut und bestätige die Aktion.',true);
 return;
}


if ($show !== 'generate') {
	$seasonId = YouthLeagueDataService::getCurrentSeasonId($db);
	$proLeagues = array();
	$pres = $db->querySelect('id,name,land', 'liga', 'is_reserve = 0 ORDER BY land ASC, name ASC');
	while ($prow = $pres->fetch_array()) { $proLeagues[] = $prow; }
	$pres->free();
	echo '<p>' . escapeOutput(getMessage('youth_league_generator_intro')) . '</p>';
	echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal">';
	echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
	echo acActionField($acCsrf);
	echo '<input type="hidden" name="show" value="generate" />';

	$formFields = array();
	$formFields['youth_league_id'] = array(
		'type' => 'foreign_key',
		'labelcolumns' => 'land,name',
		'jointable' => 'youth_league',
		'entity' => 'youth_league',
		'value' => '',
		'required' => 'true'
	);
	$formFields['season_id'] = array('type' => 'number', 'value' => $seasonId, 'required' => false);
	$formFields['rounds'] = array('type' => 'number', 'value' => 2, 'required' => 'true');
	$formFields['firstmatchday'] = array('type' => 'timestamp', 'value' => '');
	$formFields['timebreak'] = array('type' => 'number', 'value' => 7, 'required' => 'true');
	$formFields['timebreak_rounds'] = array('type' => 'number', 'value' => 7, 'required' => 'true');
	$formFields['overwrite_existing'] = array('type' => 'boolean', 'value' => 0);

	foreach ($formFields as $fieldId => $fieldInfo) {
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo['value'], 'youth_league_generator_label_');
	}
	echo '<div class="control-group">';
	echo '<label class="control-label" for="copy_from_pro_league">Profi-Spielplan übernehmen</label>';
	echo '<div class="controls">';
	echo '<select id="copy_from_pro_league" name="copy_from_pro_league" class="form-control">';
	echo '<option value="0">Nein (manuell)</option>';
	foreach ($proLeagues as $pl) {
		$plId = (int) ($pl['id'] ?? 0);
		echo '<option value="' . $plId . '">' . escapeOutput(($pl['land'] ?? '') . ' - ' . ($pl['name'] ?? '')) . '</option>';
	}
	echo '</select>';
	echo '<span class="help-inline">Datum/Uhrzeit + Rhythmus werden aus der Profi-Liga übernommen.</span>';
	echo '</div>';
	echo '</div>';

	echo '<div class="form-actions">';
	echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('youth_league_generator_submit')) . '</button>';
	echo '</div>';
	echo '</form>';
	return;
}

$leagueId = (int) ($_POST['youth_league_id'] ?? 0);
$seasonId = (int) ($_POST['season_id'] ?? 0);
if ($leagueId > 0 && $seasonId < 1 && class_exists('YouthLeagueDataService')) {
	$yl = YouthLeagueDataService::getLeagueById($db, $leagueId);
	if ($yl) {
		$seasonId = YouthLeagueDataService::getOpenSeasonIdForLand($db, (string) ($yl['land'] ?? ''));
	}
}
// Fallback: if no matching open season could be resolved by land, use current open season.
if ($leagueId > 0 && $seasonId < 1) {
	$seasonId = YouthLeagueDataService::getCurrentSeasonId($db);
}
$rounds = (int) ($_POST['rounds'] ?? 2);
$timeBreak = (int) ($_POST['timebreak'] ?? 7);
$timeBreakRounds = (int) ($_POST['timebreak_rounds'] ?? 7);
$overwrite = (int) ($_POST['overwrite_existing'] ?? 0) === 1;
$copyFromLeague = (int) ($_POST['copy_from_pro_league'] ?? 0);
$template = null;
if ($copyFromLeague > 0) {
	$template = resolveScheduleTemplateFromLeague($db, $copyFromLeague);
	if ($template) {
		$rounds = (int) ($template['rounds'] ?? $rounds);
		$timeBreak = (int) ($template['timebreak_days'] ?? $timeBreak);
		$timeBreakRounds = (int) ($template['timebreak_rounds'] ?? $timeBreakRounds);
	}
}

if ($leagueId < 1) {
	$err[] = getMessage('youth_league_generator_err_league');
}
if ($seasonId < 1) {
	$err[] = getMessage('youth_league_generator_err_season');
}
if ($rounds < 1 || $rounds > 4) {
	$err[] = getMessage('youth_league_generator_err_rounds');
}
if ($timeBreak < 1 || $timeBreak > 30) {
	$err[] = getMessage('youth_league_generator_err_timebreak');
}
if ($timeBreakRounds < 0 || $timeBreakRounds > 120) {
	$err[] = getMessage('youth_league_generator_err_timebreakrounds');
}

$firstDate = (string) ($_POST['firstmatchday_date'] ?? '');
$firstTime = (string) ($_POST['firstmatchday_time'] ?? '');
$dateObj = null;
if ($template && (int) ($template['first_ts'] ?? 0) > 0) {
	$dateObj = new DateTime('@' . (int) $template['first_ts']);
	$dateObj->setTimezone(new DateTimeZone(date_default_timezone_get()));
} else {
	$dateObj = DateTime::createFromFormat(getConfig('date_format') . ', H:i', $firstDate . ', ' . $firstTime);
}
if (!$dateObj) {
	$err[] = getMessage('youth_league_generator_err_firstdate');
}

if ($admin['r_demo']) {
	$err[] = getMessage('validationerror_no_changes_as_demo');
}

if (isset($err)) {
	include 'validationerror.inc.php';
	echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '">' . getMessage('back_label') . '</a></p>';
	return;
}

try {
	$result = YouthLeagueDataService::generateLeagueSchedule(
		$db,
		$leagueId,
		$seasonId,
		$dateObj->getTimestamp(),
		$timeBreak,
		$timeBreakRounds,
		$rounds,
		$overwrite
	);
	$msg = getMessage('youth_league_generator_success', $result['created_matches'], $result['matchdays_per_round'], $result['rounds']);
	echo createSuccessMessage($msg, '');
} catch (Exception $e) {
	$map = array(
		'not enough teams' => 'youth_league_generator_err_noteams',
		'schedule already exists' => 'youth_league_generator_err_exists',
		'invalid league/season' => 'youth_league_generator_err_season',
		'invalid first match date' => 'youth_league_generator_err_firstdate',
		'invalid time break' => 'youth_league_generator_err_timebreak',
		'invalid rounds' => 'youth_league_generator_err_rounds',
	);
	$key = $map[$e->getMessage()] ?? '';
	$title = $key ? getMessage($key) : $e->getMessage();
	echo createErrorMessage($title, '');
}

echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '">' . getMessage('back_label') . '</a></p>';

?>
