<?php
/******************************************************
 * Reserve seasons helper page (Phase 3 foundation).
 ******************************************************/

$mainTitle = getMessage('reserve_seasons_title');
echo '<h1>' . $mainTitle . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin[$page['permissionrole']]) {
	throw new Exception(getMessage('error_access_denied'));
}

ReserveTeamsDataService::ensureSchema($db);

if (!isset($show)) {
	$show = '';
}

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
		$gapDays = 5;
		if (count($days) >= 2) {
			$delta = max(86400, ((int) $days[1]['ts'] - (int) $days[0]['ts']));
			$gapDays = max(1, min(50, (int) round($delta / 86400)));
		}

		$teamCount = 0;
		$tr = $db->querySelect('COUNT(*) AS c', 'verein', 'liga_id = %d AND status = \'1\'', $leagueId, 1);
		$trow = $tr ? $tr->fetch_array() : null;
		if ($tr) { $tr->free(); }
		$teamCount = (int) ($trow['c'] ?? 0);
		$singleRoundDays = ($teamCount > 1) ? (($teamCount % 2 === 0) ? ($teamCount - 1) : $teamCount) : 0;
		$maxMd = (int) end($days)['matchday'];
		$rounds = 2;
		if ($singleRoundDays > 0 && $maxMd > 0) {
			$rounds = max(1, min(10, (int) round($maxMd / $singleRoundDays)));
		}

		return array(
			'first_ts' => $firstTs,
			'timebreak_days' => $gapDays,
			'timebreak_rounds' => 0,
			'rounds' => $rounds
		);
	}
}

if ($show === 'generate') {
	if ($admin['r_demo']) {
		$err[] = getMessage('validationerror_no_changes_as_demo');
	}
	if (!isset($_POST['league']) || (int) $_POST['league'] <= 0) {
		$err[] = getMessage('generator_validationerror_noleague');
	}
	$rounds = isset($_POST['rounds']) ? (int) $_POST['rounds'] : 2;
	$timeBreak = isset($_POST['timebreak']) ? (int) $_POST['timebreak'] : 5;
	$copyFromLeague = isset($_POST['copy_from_pro_league']) ? (int) $_POST['copy_from_pro_league'] : 0;
	$template = null;
	if ($copyFromLeague > 0) {
		$template = resolveScheduleTemplateFromLeague($db, $copyFromLeague);
		if ($template) {
			$rounds = (int) $template['rounds'];
			$timeBreak = (int) $template['timebreak_days'];
		}
	}
	if ($rounds < 1 || $rounds > 10) {
		$err[] = getMessage('schedulegenerator_err_invalidrounds');
	}
	if ($timeBreak < 1 || $timeBreak > 50) {
		$err[] = getMessage('schedulegenerator_err_invalidtimebreak');
	}

	if (isset($err)) {
		include('validationerror.inc.php');
	} else {
		$leagueId = (int) $_POST['league'];
		$res = $db->querySelect('id,is_reserve,name', 'liga', 'id = %d', $leagueId, 1);
		$league = $res->fetch_array();
		$res->free();
		if (!$league || (int) $league['is_reserve'] !== 1) {
			throw new Exception(getMessage('reserve_seasons_err_not_reserve_league'));
		}

		$res = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = \'0\'', $leagueId, 1);
		$openSeason = $res->fetch_array();
		$res->free();
		if ($openSeason) {
			throw new Exception(getMessage('reserve_seasons_err_open_season_exists'));
		}

		$result = $db->querySelect('id', 'verein', 'liga_id = %d AND status = \'1\'', $leagueId);
		$teams = array();
		while ($team = $result->fetch_array()) {
			$teams[] = $team['id'];
		}
		$result->free();
		if (!count($teams)) {
			throw new Exception(getMessage('schedulegenerator_err_noteams'));
		}

		$schedule = ScheduleGenerator::createRoundRobinSchedule($teams);
		$numberOfMatchDaysPerRound = count($schedule);
		for ($round = 2; $round <= $rounds; $round++) {
			$startMatchday = count($schedule) + 1;
			$endMatchday = $startMatchday + $numberOfMatchDaysPerRound - 1;
			for ($matchday = $startMatchday; $matchday <= $endMatchday; $matchday++) {
				$originalMatchDay = $matchday - $numberOfMatchDaysPerRound;
				foreach ($schedule[$originalMatchDay] as $match) {
					$schedule[$matchday][] = array($match[1], $match[0]);
				}
			}
		}

		$seasonName = isset($_POST['seasonname']) && strlen(trim((string) $_POST['seasonname'])) ? trim((string) $_POST['seasonname']) : date('Y') . ' Reserve';
		$db->queryInsert(array('name' => $seasonName, 'liga_id' => $leagueId), 'saison');
		$seasonId = (int) $db->getLastInsertedId();

		if ($template && (int) ($template['first_ts'] ?? 0) > 0) {
			$dateObj = new DateTime('@' . (int) $template['first_ts']);
			$dateObj->setTimezone(new DateTimeZone(date_default_timezone_get()));
		} else {
			$dateObj = DateTime::createFromFormat(
				getConfig('date_format') . ', H:i',
				$_POST['firstmatchday_date'] . ', ' . $_POST['firstmatchday_time']
			);
		}
		if (!$dateObj) {
			$dateObj = new DateTime();
		}
		$matchTimestamp = $dateObj->getTimestamp();
		$timeBreakSeconds = 3600 * 24 * $timeBreak;
		$timeBreakRounds = isset($_POST['timebreak_rounds']) ? (int) $_POST['timebreak_rounds'] : 0;
		if ($template) {
			$timeBreakRounds = (int) ($template['timebreak_rounds'] ?? 0);
		}

		foreach ($schedule as $matchDay => $matches) {
			foreach ($matches as $match) {
				$db->queryInsert(array(
					'spieltyp' => 'Ligaspiel',
					'liga_id' => $leagueId,
					'saison_id' => $seasonId,
					'spieltag' => $matchDay,
					'home_verein' => $match[0],
					'gast_verein' => $match[1],
					'datum' => $matchTimestamp
				), 'spiel');
			}
			$matchTimestamp += $timeBreakSeconds;
			if (($matchDay % $numberOfMatchDaysPerRound) == 0) {
				$matchTimestamp += 3600 * 24 * $timeBreakRounds;
			}
		}

		echo createSuccessMessage(getMessage('generator_success'), getMessage('reserve_seasons_generated_success'), true);
		echo "<p>&raquo; <a href=\"?site=" . $site . "\">" . getMessage('back_label') . "</a></p>\n";
		return;
	}
}

echo '<p>' . getMessage('reserve_seasons_intro') . '</p>';

$reserveLeagues = array();
$rres = $db->querySelect('id,name,land', 'liga', 'is_reserve = 1 ORDER BY name ASC');
while ($row = $rres->fetch_array()) {
	$reserveLeagues[] = $row;
}
$rres->free();

$proLeagues = array();
$pres = $db->querySelect('id,name,land', 'liga', 'is_reserve = 0 ORDER BY land ASC, name ASC');
while ($prow = $pres->fetch_array()) {
	$proLeagues[] = $prow;
}
$pres->free();

if (!count($reserveLeagues)) {
	echo '<p><strong>' . getMessage('reserve_seasons_no_leagues') . '</strong></p>';
	return;
}

?>
<div class="alert alert-info">Reserveligen sind international organisiert und nicht an das Land der Profiliga gebunden. Das Liga-Land dient hier nur noch als Legacy-/Anzeigeinformation.</div>
<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal">
	<input type="hidden" name="show" value="generate">
	<input type="hidden" name="site" value="<?php echo $site; ?>">
	<fieldset>
		<legend><?php echo getMessage('reserve_seasons_form_title'); ?></legend>
		<?php
		$defaultLeague = count($reserveLeagues) ? (int) $reserveLeagues[0]['id'] : 0;
		$currentLeague = isset($_POST['league']) ? (int) $_POST['league'] : $defaultLeague;
		echo '<div class="mb-2">';
		echo '<label class="control-label" for="league"><strong>' . getMessage('schedulegenerator_label_league') . '</strong></label>';
		echo '<div class="controls">';
		echo '<select required class="form-select" id="league" name="league">';
		echo '<option value="">' . getMessage('manage_select_placeholder') . '</option>';
		foreach ($reserveLeagues as $league) {
			$lid = (int) $league['id'];
			$label = $league['land'] . ' - ' . $league['name'];
			echo '<option value="' . $lid . '"';
			if ($lid === $currentLeague) {
				echo ' selected';
			}
			echo '>' . escapeOutput($label) . '</option>';
		}
		echo '</select>';
		echo '</div>';
		echo '</div>';

		$formFields = array();
		$formFields['seasonname'] = array('type' => 'text', 'value' => date('Y') . ' Reserve', 'required' => 'true');
		$formFields['rounds'] = array('type' => 'number', 'value' => 2, 'required' => 'true');
		$formFields['firstmatchday'] = array('type' => 'timestamp', 'value' => '');
		$formFields['timebreak'] = array('type' => 'number', 'value' => 5);
		$formFields['timebreak_rounds'] = array('type' => 'number', 'value' => 0);
		foreach ($formFields as $fieldId => $fieldInfo) {
			echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo['value'], 'schedulegenerator_label_');
		}

		echo '<div class="mb-2">';
		echo '<label class="control-label" for="copy_from_pro_league"><strong>Profi-Spielplan übernehmen</strong></label>';
		echo '<div class="controls">';
		echo '<select class="form-select" id="copy_from_pro_league" name="copy_from_pro_league">';
		echo '<option value="0">Nein (manuell)</option>';
		foreach ($proLeagues as $pl) {
			$plId = (int) ($pl['id'] ?? 0);
			echo '<option value="' . $plId . '">' . escapeOutput(($pl['land'] ?? '') . ' - ' . ($pl['name'] ?? '')) . '</option>';
		}
		echo '</select>';
		echo '<div class="help-inline">Wenn gewählt, werden Datum/Uhrzeit und Rhythmus 1:1 aus der Profi-Liga übernommen.</div>';
		echo '</div>';
		echo '</div>';
		?>
	</fieldset>
	<div class="form-actions">
		<input type="submit" class="btn btn-primary" value="<?php echo getMessage('reserve_seasons_create_button'); ?>">
	</div>
</form>

<h3><?php echo getMessage('reserve_seasons_overview_title'); ?></h3>
<table class="table table-striped">
	<thead>
		<tr>
			<th><?php echo getMessage('entity_league'); ?></th>
			<th><?php echo getMessage('entity_season_name'); ?></th>
			<th><?php echo getMessage('entity_season_beendet'); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php foreach ($reserveLeagues as $league) { ?>
		<?php
		$season = null;
		$sres = $db->querySelect('id,name,beendet', 'saison', 'liga_id = %d ORDER BY id DESC', $league['id'], 1);
		$season = $sres->fetch_array();
		$sres->free();
		?>
		<tr>
			<td><?php echo escapeOutput($league['land'] . ' - ' . $league['name']); ?></td>
			<td><?php echo $season ? escapeOutput($season['name']) : '-'; ?></td>
			<td><?php echo $season ? ((string) $season['beendet'] === '1' ? '1' : '0') : '-'; ?></td>
		</tr>
	<?php } ?>
	</tbody>
</table>
