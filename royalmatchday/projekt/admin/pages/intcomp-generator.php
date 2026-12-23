<?php

require_once BASE_FOLDER.'/classes/services/SeasonSchedulerService.class.php';

$mainTitle = getMessage('intcomp_generator_navlabel');
echo '<h1>' . $mainTitle . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	throw new Exception(getMessage('error_access_denied'));
}

$buildCompetitionStatus = function(DbConnection $db, $seasonIds, $cupName) {
	if (!is_array($seasonIds)) $seasonIds = array($seasonIds);
	$seasonIds = array_values(array_filter(array_map('intval', $seasonIds)));
	$seasonId = count($seasonIds) ? (int) $seasonIds[0] : 0;
	$seasonWhere = count($seasonIds) ? ('saison_id IN (' . implode(',', $seasonIds) . ')') : 'saison_id = 0';
	$cupName = trim((string) $cupName);
	if ($seasonId < 1 || $cupName === '') {
		return array('state' => 'Keine Daten', 'reason' => 'Ungültige Saison/Wettbewerb.');
	}
	$any = $db->querySelect('id', 'spiel', $seasonWhere . " AND pokalname = '%s'", $cupName, 1);
	$anyRow = $any->fetch_array();
	$any->free();
	if (!$anyRow) {
		return array('state' => 'Nicht gestartet', 'reason' => 'Noch kein Spielplan vorhanden.');
	}

	$final = $db->querySelect('berechnet', 'spiel', $seasonWhere . " AND pokalname = '%s' AND pokalrunde = 'Finale' ORDER BY id DESC", $cupName, 1);
	$fRow = $final->fetch_array();
	$final->free();
	if ($fRow && (string) ($fRow['berechnet'] ?? '0') === '1') {
		return array('state' => 'Abgeschlossen', 'reason' => 'Finale wurde berechnet.');
	}
	if ($fRow) {
		return array('state' => 'Finale ausstehend', 'reason' => 'Finale vorhanden, aber noch nicht berechnet.');
	}

	$open = $db->querySelect('id', 'spiel', $seasonWhere . " AND pokalname = '%s' AND berechnet != '1'", $cupName, 1);
	$oRow = $open->fetch_array();
	$open->free();
	if ($oRow) {
		return array('state' => 'Läuft', 'reason' => 'Es gibt noch offene Spiele.');
	}
	return array('state' => 'Läuft', 'reason' => 'Spielplan vorhanden, KO/Finale noch nicht angelegt.');
};

$show = isset($_REQUEST['show']) ? trim((string) $_REQUEST['show']) : '';
if ($show !== 'generate') {
	$seasonRows = array();
	$cycleTable = @$db->connection->query("SHOW TABLES LIKE 'season_cycle'");
	$hasCycleTable = $cycleTable && $cycleTable->num_rows > 0;
	if ($cycleTable) $cycleTable->free();
	$cycleColumn = @$db->connection->query("SHOW COLUMNS FROM `saison` LIKE 'season_cycle_id'");
	$hasCycleColumn = $cycleColumn && $cycleColumn->num_rows > 0;
	if ($cycleColumn) $cycleColumn->free();
	if ($hasCycleTable && $hasCycleColumn) {
		$seasonRes = @$db->connection->query("SELECT C.id AS cycle_id,C.name,C.status,GROUP_CONCAT(S.id ORDER BY S.id) AS season_ids,COUNT(S.id) AS technical_seasons FROM season_cycle C LEFT JOIN saison S ON S.season_cycle_id=C.id GROUP BY C.id,C.name,C.status ORDER BY C.id DESC LIMIT 20");
	} else {
		$seasonRes = @$db->connection->query("SELECT MIN(id) AS cycle_id,name,'legacy' AS status,GROUP_CONCAT(id ORDER BY id) AS season_ids,COUNT(*) AS technical_seasons FROM saison GROUP BY name ORDER BY MAX(id) DESC LIMIT 20");
	}
	if ($seasonRes) {
		while ($s = $seasonRes->fetch_assoc()) {
			$s['season_id_list'] = array_values(array_filter(array_map('intval', explode(',', (string) ($s['season_ids'] ?? '')))));
			$seasonRows[] = $s;
		}
		$seasonRes->free();
	}
	$clName = class_exists('InternationalCompetitionService') ? (string) getConfig('intcomp_cl_name', 'Champions League') : 'Champions League';
	$elName = class_exists('InternationalCompetitionService') ? (string) getConfig('intcomp_el_name', 'Europa League') : 'Europa League';
	$eclName = class_exists('InternationalCompetitionService') ? (string) getConfig('intcomp_ecl_name', 'Conference League') : 'Conference League';
	$scName = class_exists('InternationalCompetitionService') ? (string) getConfig('intcomp_supercup_name', 'Super Cup') : 'Super Cup';
	$eclEnabled = SeasonSchedulerService::conferenceLeagueEnabled($db);
	echo '<div class="alert alert-info"><strong>Feste Startplätze für die Folgesaison.</strong> Je Nation qualifizieren sich die Plätze 1–3 für die Champions League, 4–6 für die Europa League und 7–9 für die Conference League. Die Teilnehmer werden beim Saisonwechsel vergeben. <a href="?site=competition-management&amp;view=qualification">Internationale Qualifikation öffnen</a></div>';
	echo '<table class="table table-striped table-bordered"><thead><tr><th>Saison</th><th>' . escapeOutput($clName) . '</th><th>' . escapeOutput($elName) . '</th>';
	if ($eclEnabled) echo '<th>' . escapeOutput($eclName) . '</th>';
	echo '<th>' . escapeOutput($scName) . '</th></tr></thead><tbody>';
	foreach ($seasonRows as $sr) {
		$seasonIdList = (array) ($sr['season_id_list'] ?? array());
		$stCl = $buildCompetitionStatus($db, $seasonIdList, $clName);
		$stEl = $buildCompetitionStatus($db, $seasonIdList, $elName);
		$stEcl = $buildCompetitionStatus($db, $seasonIdList, $eclName);
		$stSc = $buildCompetitionStatus($db, $seasonIdList, $scName);
		echo '<tr>';
		echo '<td><strong>' . escapeOutput((string) ($sr['name'] ?? 'Saison')) . '</strong><br><small>' . escapeOutput((string) ($sr['status'] ?? '')) . ' · ' . (int) ($sr['technical_seasons'] ?? 0) . ' Liga-Saisons</small></td>';
		echo '<td><strong>' . escapeOutput($stCl['state']) . '</strong><br><small>' . escapeOutput($stCl['reason']) . '</small></td>';
		echo '<td><strong>' . escapeOutput($stEl['state']) . '</strong><br><small>' . escapeOutput($stEl['reason']) . '</small></td>';
		if ($eclEnabled) echo '<td><strong>' . escapeOutput($stEcl['state']) . '</strong><br><small>' . escapeOutput($stEcl['reason']) . '</small></td>';
		echo '<td><strong>' . escapeOutput($stSc['state']) . '</strong><br><small>' . escapeOutput($stSc['reason']) . '</small></td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
	?>
	<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal">
		<input type="hidden" name="show" value="generate">
		<input type="hidden" name="site" value="<?php echo $site; ?>">
		<fieldset>
			<legend><?php echo getMessage('intcomp_generator_label'); ?></legend>
			<div class="alert alert-info">Turnierformat und Finanzpools werden zentral unter <a href="?site=international-competition-settings"><strong>Internationale Einstellungen</strong></a> gepflegt und hier automatisch verwendet.</div>
			<?php
			$formFields = array();
			$formFields['season_id'] = array('type' => 'foreign_key', 'labelcolumns' => 'name', 'jointable' => 'saison', 'entity' => 'season', 'value' => '', 'required' => 'true');
			$formFields['competition'] = array('type' => 'select', 'value' => 'cl', 'required' => 'true', 'options' => array('cl' => 'Champions League', 'el' => 'Europa League'));
			$formFields['firstmatchday'] = array('type' => 'timestamp', 'value' => '');
			$formFields['timebreak'] = array('type' => 'number', 'value' => 2);
			$formFields['use_playoffs'] = array('type' => 'boolean', 'value' => (int) getConfig('intcomp_use_playoffs', 1));
			$formFields['avoid_same_league_phase'] = array('type' => 'boolean', 'value' => (int) getConfig('intcomp_avoid_same_league', 1));
			$formFields['ko_two_legs'] = array('type' => 'boolean', 'value' => (int) getConfig('intcomp_ko_two_legs', 1));
			$formFields['supercup_start'] = array('type' => 'timestamp', 'value' => '');
			$formFields['cl_pool_income'] = array('type' => 'number', 'value' => (int) getConfig('intcomp_cl_pool_income', 500000000));
			$formFields['el_pool_income'] = array('type' => 'number', 'value' => (int) getConfig('intcomp_el_pool_income', 200000000));
			$formFields['ecl_pool_income'] = array('type' => 'number', 'value' => (int) getConfig('intcomp_ecl_pool_income', 120000000));
			$formFields['fifa_global_income'] = array('type' => 'number', 'value' => (int) getConfig('intcomp_fifa_global_income', 1000000000));
			$formFields['fifa_share_pct'] = array('type' => 'number', 'value' => (int) getConfig('intcomp_uefa_to_fifa_percent', 7));
			echo FormBuilder::createFormGroup($i18n, 'season_id', $formFields['season_id'], $formFields['season_id']['value'], 'intcomp_generator_label_');
			echo '<div class="control-group"><label class="control-label">' . getMessage('intcomp_generator_label_competition') . '</label><div class="controls"><select name="competition">';
			echo '<option value="cl">Champions League</option>';
			echo '<option value="el">Europa League</option>';
			if ($eclEnabled) echo '<option value="ecl">' . escapeOutput($eclName) . '</option>';
			echo '</select></div></div>';
			echo FormBuilder::createFormGroup($i18n, 'firstmatchday', $formFields['firstmatchday'], $formFields['firstmatchday']['value'], 'intcomp_generator_label_');
			echo FormBuilder::createFormGroup($i18n, 'timebreak', $formFields['timebreak'], $formFields['timebreak']['value'], 'intcomp_generator_label_');
			echo FormBuilder::createFormGroup($i18n, 'supercup_start', $formFields['supercup_start'], $formFields['supercup_start']['value'], 'intcomp_generator_label_', 'Super Cup Startzeitpunkt');
			?>
		</fieldset>
		<div class="form-actions">
			<input type="submit" class="btn btn-primary" value="<?php echo getMessage('intcomp_generator_submit'); ?>">
		</div>
	</form>
	<?php
	return;
}

if ($admin['r_demo']) {
	throw new Exception(getMessage('validationerror_no_changes_as_demo'));
}

$seasonId = isset($_POST['season_id']) ? (int) $_POST['season_id'] : 0;
if ($seasonId < 1) {
	throw new Exception(getMessage('intcomp_generator_err_season'));
}
$dateTs = getNowAsTimestamp();
if (isset($_POST['firstmatchday_date']) && isset($_POST['firstmatchday_time'])) {
	$dt = DateTime::createFromFormat(getConfig('date_format') . ', H:i', $_POST['firstmatchday_date'] . ', ' . $_POST['firstmatchday_time']);
	if ($dt) $dateTs = (int) $dt->getTimestamp();
}
$days = isset($_POST['timebreak']) ? max(1, min(30, (int) $_POST['timebreak'])) : 2;
$usePlayoffs = (int) getConfig('intcomp_use_playoffs', 1);
$avoidSameLeaguePhase = (int) getConfig('intcomp_avoid_same_league', 1);
$koTwoLegs = (int) getConfig('intcomp_ko_two_legs', 1);
$superCupTs = 0;
if (isset($_POST['supercup_start_date']) && isset($_POST['supercup_start_time'])) {
	$sdt = DateTime::createFromFormat(getConfig('date_format') . ', H:i', $_POST['supercup_start_date'] . ', ' . $_POST['supercup_start_time']);
	if ($sdt) $superCupTs = (int) $sdt->getTimestamp();
}
$clPoolIncome = (int) getConfig('intcomp_cl_pool_income', 500000000);
$elPoolIncome = (int) getConfig('intcomp_el_pool_income', 200000000);
$eclPoolIncome = (int) getConfig('intcomp_ecl_pool_income', 120000000);
$fifaGlobalIncome = (int) getConfig('intcomp_fifa_global_income', 1000000000);
$fifaSharePct = (int) getConfig('intcomp_uefa_to_fifa_percent', 7);
$competition = isset($_POST['competition']) ? trim((string) $_POST['competition']) : 'cl';
if (!in_array($competition, array('cl', 'el', 'ecl'), true)) {
	$competition = 'cl';
}
if ($competition === 'ecl' && !SeasonSchedulerService::conferenceLeagueEnabled($db)) {
	$competition = 'cl';
}

if (!class_exists('InternationalCompetitionService')) {
	throw new Exception('InternationalCompetitionService not available.');
}
InternationalCompetitionService::ensureSchema($db);
InternationalCompetitionService::generateForSeason($website, $db, $seasonId, array(
	'start_ts' => $dateTs,
	'matchday_interval_days' => $days,
	'use_playoffs' => $usePlayoffs,
	'avoid_same_league_phase' => $avoidSameLeaguePhase,
	'competition' => $competition,
	'ko_two_legs' => $koTwoLegs,
	'supercup_start_ts' => $superCupTs,
	'cl_pool_income' => $clPoolIncome,
	'el_pool_income' => $elPoolIncome,
	'ecl_pool_income' => $eclPoolIncome,
	'fifa_global_income' => $fifaGlobalIncome,
	'fifa_share_pct' => $fifaSharePct,
));

echo createSuccessMessage(getMessage('alert_save_success'), getMessage('intcomp_generator_success'));
echo '<p>&raquo; <a href="?site=' . $site . '">' . getMessage('back_label') . '</a></p>';

?>
