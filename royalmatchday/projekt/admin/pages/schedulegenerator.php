<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

$mainTitle = getMessage("schedulegenerator_navlabel");

echo "<h1>$mainTitle</h1>";

if (!$admin["r_admin"] && !$admin["r_demo"] && !$admin[$page["permissionrole"]]) {
	throw new Exception(getMessage("error_access_denied"));
}

if (!function_exists('generateReserveSchedulesFromProLeagueSeason')) {
	function generateReserveSchedulesFromProLeagueSeason(DbConnection $db, $leagueId, $seasonName, $leagueStartTs, $rounds, $timebreakDays, $timebreakRoundsDays) {
		$leagueId = (int) $leagueId;
		$leagueStartTs = (int) $leagueStartTs;
		$rounds = max(1, min(10, (int) $rounds));
		$timebreakDays = max(1, min(50, (int) $timebreakDays));
		$timebreakRoundsDays = max(0, min(90, (int) $timebreakRoundsDays));
		$out = array('created_seasons' => 0, 'created_matches' => 0, 'skipped' => 0);

		$rres = $db->querySelect('id,name', 'liga', 'is_reserve = 1 ORDER BY name ASC');
		$reserveLeagues = array();
		while ($rl = $rres->fetch_array()) { $reserveLeagues[] = $rl; }
		$rres->free();
		foreach ($reserveLeagues as $reserveLeague) {
			$resLeagueId = (int) ($reserveLeague['id'] ?? 0);
			if ($resLeagueId < 1) continue;
			$openRes = $db->querySelect('id', 'saison', "liga_id = %d AND beendet = '0'", $resLeagueId, 1);
			$open = $openRes ? $openRes->fetch_array() : null;
			if ($openRes) { $openRes->free(); }
			if ($open) { $out['skipped']++; continue; }

			$teamsRes = $db->querySelect('id', 'verein', "liga_id = %d AND status = '1'", $resLeagueId);
			$teams = array();
			while ($t = $teamsRes->fetch_array()) { $teams[] = (int) ($t['id'] ?? 0); }
			$teamsRes->free();
			$teams = array_values(array_filter($teams, function($x) { return $x > 0; }));
			if (!count($teams)) { $out['skipped']++; continue; }

			$schedule = ScheduleGenerator::createRoundRobinSchedule($teams);
			$numberOfMatchDaysPerRound = count($schedule);
			$baseSchedule = $schedule;
			for ($round = 2; $round <= $rounds; $round++) {
				$startMatchday = count($schedule) + 1;
				$endMatchday = $startMatchday + $numberOfMatchDaysPerRound - 1;
				for ($matchday = $startMatchday; $matchday <= $endMatchday; $matchday++) {
					$originalMatchDay = $matchday - $numberOfMatchDaysPerRound;
					foreach ($baseSchedule[$originalMatchDay] as $match) {
						$schedule[$matchday][] = array($match[1], $match[0]);
					}
				}
			}

			$reserveSeasonName = trim((string) $seasonName) . ' Reserve';
			$db->queryInsert(array('name' => $reserveSeasonName, 'liga_id' => $resLeagueId), 'saison');
			$resSeasonId = (int) $db->getLastInsertedId();
			$out['created_seasons']++;

			$matchTimestamp = $leagueStartTs;
			$timeBreakSeconds = 3600 * 24 * $timebreakDays;
			foreach ($schedule as $matchDay => $matches) {
				foreach ($matches as $match) {
					$db->queryInsert(array(
						'spieltyp' => 'Ligaspiel',
						'liga_id' => $resLeagueId,
						'saison_id' => $resSeasonId,
						'spieltag' => $matchDay,
						'home_verein' => (int) $match[0],
						'gast_verein' => (int) $match[1],
						'datum' => $matchTimestamp
					), 'spiel');
					$mid = (int) $db->getLastInsertedId();
					if ($mid > 0 && class_exists('RefereeDataService')) {
						try {
							$hc = $db->querySelect('L.land', 'verein V LEFT JOIN liga L ON L.id = V.liga_id', 'V.id = %d', (int) $match[0], 1);
							$hcr = $hc ? $hc->fetch_array() : null; if ($hc) $hc->free();
							$mi = array(
								'match_id' => $mid,
								'referee_id' => 0,
								'minutes' => 0,
								'type' => 'Ligaspiel',
								'home_id' => (int) $match[0],
								'guest_id' => (int) $match[1],
								'home_match_country' => trim((string) ($hcr['land'] ?? '')),
								'match_league_id' => (int) $resLeagueId,
								'cup_name' => '',
								'cup_roundname' => '',
							);
							$rid = RefereeDataService::pickRefereeForMatch($db, $mi);
							if ($rid > 0) {
								$db->queryUpdate(array('referee_id' => (int) $rid), 'spiel', 'id = %d', $mid);
							}
						} catch (Exception $e) {
						}
					}
					$out['created_matches']++;
				}
				$matchTimestamp += $timeBreakSeconds;
				if (($matchDay % $numberOfMatchDaysPerRound) == 0) {
					$matchTimestamp += 3600 * 24 * $timebreakRoundsDays;
				}
			}
		}
		return $out;
	}
}

if (!function_exists('generateYouthSchedulesFromProLeagueSeason')) {
	function generateYouthSchedulesFromProLeagueSeason($website, DbConnection $db, $leagueId, $seasonId, $leagueStartTs, $rounds, $timebreakDays, $timebreakRoundsDays, $overwrite) {
		$out = array('created_leagues' => 0, 'created_matches' => 0, 'skipped' => 0);
		if (!class_exists('YouthLeagueDataService')) return $out;
		YouthLeagueDataService::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$leagueStartTs = (int) $leagueStartTs;
		$youthRounds = max(1, min(4, (int) $rounds));
		$timebreakDays = max(1, min(30, (int) $timebreakDays));
		$timebreakRoundsDays = max(0, min(120, (int) $timebreakRoundsDays));

		$lr = $db->querySelect('land', 'liga', 'id = %d', $leagueId, 1);
		$lrow = $lr ? $lr->fetch_array() : null;
		if ($lr) { $lr->free(); }
		$land = trim((string) ($lrow['land'] ?? ''));
		if ($land === '') return $out;

		$escapedLand = method_exists($db->connection, 'real_escape_string') ? $db->connection->real_escape_string($land) : addslashes($land);
		$sql = "SELECT id FROM `" . YouthLeagueDataService::T_LEAGUE . "` WHERE land = '" . $escapedLand . "' ORDER BY sort_order ASC, name ASC";
		$res = @$db->connection->query($sql);
		if (!$res) return $out;
		$youthLeagueIds = array();
		while ($row = $res->fetch_assoc()) {
			$youthLeagueIds[] = (int) ($row['id'] ?? 0);
		}
		$res->free();
		foreach ($youthLeagueIds as $ylId) {
			if ($ylId < 1) continue;
			try {
				$generated = YouthLeagueDataService::generateLeagueSchedule(
					$db,
					$ylId,
					$seasonId,
					$leagueStartTs,
					$timebreakDays,
					$timebreakRoundsDays,
					$youthRounds,
					$overwrite ? true : false
				);
				$out['created_leagues']++;
				$out['created_matches'] += (int) ($generated['created_matches'] ?? 0);
			} catch (Exception $e) {
				$out['skipped']++;
			}
		}
		return $out;
	}
}

// generation might take more time than usual
ignore_user_abort(TRUE);
set_time_limit(0);

//********** Startseite **********
if (!$show) {

  ?>

  <form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal">
    <input type="hidden" name="show" value="generate">
	<input type="hidden" name="site" value="<?php echo $site; ?>">

	<fieldset>
    <legend><?php echo getMessage("schedulegenerator_label"); ?></legend>

	<?php
	$formFields = array();
	$seasonDefaultName = date("Y");

	$formFields["league"] = array("type" => "foreign_key", "labelcolumns" => "land,name", "jointable" => "liga", "entity" => "league", "value" => "", "required" => "true");
	$formFields["seasonname"] = array("type" => "text", "value" => $seasonDefaultName, "required" => "true");

	$formFields["rounds"] = array("type" => "number", "value" => 2, "required" => "true");

	$formFields["firstmatchday"] = array("type" => "timestamp", "value" => "");
	$formFields["timebreak"] = array("type" => "number", "value" => 5);
	$formFields["timebreak_rounds"] = array("type" => "number", "value" => 0);

	foreach ($formFields as $fieldId => $fieldInfo) {
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo["value"], "schedulegenerator_label_");
	}
	?>
	<div class="control-group">
		<label class="control-label" for="auto_scheduler_enabled">Season Scheduler Engine</label>
		<div class="controls">
			<label class="checkbox inline"><input type="checkbox" id="auto_scheduler_enabled" name="auto_scheduler_enabled" value="1" checked="checked"> Liga + Nationaler Pokal + CL/EL automatisch einplanen</label>
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="scheduler_generate_reserve">Reserve einplanen</label>
		<div class="controls">
			<label class="checkbox inline"><input type="checkbox" id="scheduler_generate_reserve" name="scheduler_generate_reserve" value="1"> Reserve-Ligen im selben Land mit identischem Rhythmus erzeugen</label>
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="scheduler_generate_youth">Jugend einplanen</label>
		<div class="controls">
			<label class="checkbox inline"><input type="checkbox" id="scheduler_generate_youth" name="scheduler_generate_youth" value="1"> Jugend-Ligen im selben Land mit identischem Rhythmus erzeugen</label>
			<label class="checkbox inline" style="margin-left:12px;"><input type="checkbox" id="scheduler_youth_overwrite" name="scheduler_youth_overwrite" value="1" checked="checked"> vorhandenen Jugend-Spielplan überschreiben</label>
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="scheduler_cup_time">Uhrzeit Pokal</label>
		<div class="controls">
			<input type="text" id="scheduler_cup_time" name="scheduler_cup_time" value="20:00" class="input-small" />
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="scheduler_international_time">Uhrzeit International (CL/EL)</label>
		<div class="controls">
			<input type="text" id="scheduler_international_time" name="scheduler_international_time" value="21:00" class="input-small" />
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="scheduler_finals_time">Uhrzeit Finals</label>
		<div class="controls">
			<input type="text" id="scheduler_finals_time" name="scheduler_finals_time" value="20:45" class="input-small" />
		</div>
	</div>
	</fieldset>
	<div class="form-actions">
		<input type="submit" class="btn btn-primary" accesskey="s" title="Alt + s" value="<?php echo getMessage("generator_button"); ?>">
		<input type="reset" class="btn" value="<?php echo getMessage("button_reset"); ?>">
	</div>
  </form>

  <?php

}

//********** validate, generate **********
elseif ($show == "generate") {

  if (!isset($_POST['league']) || $_POST['league'] <= 0) $err[] = getMessage("generator_validationerror_noleague");
  if (!isset($_POST['rounds']) || $_POST['rounds'] <= 0 || $_POST['rounds'] > 10) $err[] = getMessage("schedulegenerator_err_invalidrounds");
  if (!isset($_POST['timebreak']) || $_POST['timebreak'] <= 0 || $_POST['timebreak'] > 50) $err[] = getMessage("schedulegenerator_err_invalidtimebreak");
  if ($admin['r_demo']) $err[] = getMessage("validationerror_no_changes_as_demo");
  $autoSchedulerEnabled = isset($_POST['auto_scheduler_enabled']) && $_POST['auto_scheduler_enabled'] == '1';
  if ($autoSchedulerEnabled) {
	  $cupTime = trim((string) ($_POST['scheduler_cup_time'] ?? '20:00'));
	  $intTime = trim((string) ($_POST['scheduler_international_time'] ?? '21:00'));
	  $finalTime = trim((string) ($_POST['scheduler_finals_time'] ?? '20:45'));
	  if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $cupTime)) $err[] = 'Ungültige Pokal-Uhrzeit (HH:MM).';
	  if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $intTime)) $err[] = 'Ungültige International-Uhrzeit (HH:MM).';
	  if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $finalTime)) $err[] = 'Ungültige Final-Uhrzeit (HH:MM).';
  }

  //##### Output error messages #####
  if (isset($err)) {

    include("validationerror.inc.php");

  }
  //##### Save #####
  else {
	$extraSchedulerMessages = array();

	// get teams
  	$result = $db->querySelect("id","verein", "liga_id = %d", $_POST['league']);
	if (!$result->num_rows) {
		throw new Exception(getMessage("schedulegenerator_err__noteams"));
	}
	$teams = array();
	while ($team = $result->fetch_array()) {
		$teams[] = $team["id"];
	}
	$result->free();

	$schedule = ScheduleGenerator::createRoundRobinSchedule($teams);
	$numberOfMatchDaysPerRound = count($schedule);

	// add additional rounds (always swap home/guest)
	$rounds = (int) $_POST['rounds'];
	for ($round = 2; $round <= $rounds; $round++) {

		$startMatchday = count($schedule) + 1;
		$endMatchday = $startMatchday + $numberOfMatchDaysPerRound - 1;
		for ($matchday = $startMatchday; $matchday <= $endMatchday; $matchday++) {
			$originalMatchDay = $matchday - $numberOfMatchDaysPerRound;

			foreach ($schedule[$originalMatchDay] as $match) {
				$homeTeam = $match[1];
				$guestTeam = $match[0];
				$schedule[$matchday][] = array($homeTeam, $guestTeam);
			}
		}

	}

	// create season
	$seasoncolumns["name"] = $_POST["seasonname"];
	$seasoncolumns["liga_id"] = $_POST["league"];
	$db->queryInsert($seasoncolumns,"saison");
	$saisonId = $db->getLastInsertedId();

	// Parse first league match timestamp once; used by league schedule and scheduler engine.
	$dateObj = DateTime::createFromFormat(getConfig("date_format") .", H:i",
			$_POST["firstmatchday_date"] .", ". $_POST["firstmatchday_time"]);
	if (!$dateObj) {
		throw new Exception(getMessage("generator_validationerror_formedinvalid"));
	}
	$leagueStartTs = (int) $dateObj->getTimestamp();

	// Apply federation finance order (annual tax + insolvency activation) at season start.
	if (class_exists('FederationFinanceOrderService') && isset($website)) {
		FederationFinanceOrderService::applyForSeasonStart($website, $db, (int) $saisonId, (int) $_POST["league"]);
	}
	if (class_exists('TvRightsService') && isset($website)) {
		TvRightsService::applySeasonStartByLeague($website, $db, (string) $_POST["seasonname"], (int) $_POST["league"]);
	}
	if (class_exists('SponsorsDataService') && isset($website)) {
		SponsorsDataService::creditSeasonBaseForLeagueSeason($website, $db, (int) $saisonId, (int) $_POST["league"]);
	}
	if (class_exists('FederationFFPService') && isset($website)) {
		FederationFFPService::runSeasonStartChecks($website, $db, (int) $saisonId, (int) $_POST["league"]);
	}

	// create matches
	$matchTimestamp = $leagueStartTs;
	$timeBreakSeconds = 3600 * 24 * $_POST['timebreak'];

	$matchTable = "spiel";

	foreach($schedule as $matchDay => $matches) {
		// creates matches of match day
		foreach ($matches as $match) {

			$homeTeam = $match[0];
			$guestTeam = $match[1];

			$teamcolumns = array();
			$teamcolumns["spieltyp"] = "Ligaspiel";
			$teamcolumns["liga_id"] = $_POST["league"];
			$teamcolumns["saison_id"] = $saisonId;
			$teamcolumns["spieltag"] = $matchDay;
			$teamcolumns["home_verein"] = $homeTeam;
			$teamcolumns["gast_verein"] = $guestTeam;
			$teamcolumns["datum"] = $matchTimestamp;

			$db->queryInsert($teamcolumns, $matchTable);
			$mid = (int) $db->getLastInsertedId();
			if ($mid > 0 && class_exists('RefereeDataService')) {
				try {
					$mi = array(
						'match_id' => $mid,
						'referee_id' => 0,
						'minutes' => 0,
						'type' => 'Ligaspiel',
						'home_id' => (int) $homeTeam,
						'guest_id' => (int) $guestTeam,
						'home_match_country' => '',
						'match_league_id' => (int) $_POST["league"],
						'cup_name' => '',
						'cup_roundname' => '',
					);
					$rid = RefereeDataService::pickRefereeForMatch($db, $mi);
					if ($rid > 0) {
						$db->queryUpdate(array('referee_id' => (int) $rid), 'spiel', 'id = %d', $mid);
					}
				} catch (Exception $e) {
				}
			}
		}

		$matchTimestamp += $timeBreakSeconds;

		// add additional break between two rounds
		if (($matchDay % $numberOfMatchDaysPerRound) == 0) {
			$matchTimestamp += 3600 * 24 * $_POST['timebreak_rounds'];
		}
	}

	// Central Season Scheduler Engine (MVP): auto plan national cup + CL/EL + final sequence.
	if ($autoSchedulerEnabled && isset($website)) {
		$cupHm = class_exists('SeasonSchedulerService')
			? SeasonSchedulerService::parseHmOrDefault($_POST['scheduler_cup_time'] ?? '20:00', '20:00')
			: array(20, 0);
		$intHm = class_exists('SeasonSchedulerService')
			? SeasonSchedulerService::parseHmOrDefault($_POST['scheduler_international_time'] ?? '21:00', '21:00')
			: array(21, 0);
		$finalHm = class_exists('SeasonSchedulerService')
			? SeasonSchedulerService::parseHmOrDefault($_POST['scheduler_finals_time'] ?? '20:45', '20:45')
			: array(20, 45);

		$timeBreak = max(1, (int) $_POST['timebreak']);
		$cadence = SeasonSchedulerService::buildCompetitionCadence(
			$leagueStartTs,
			$timeBreak,
			$cupHm,
			$intHm,
			$finalHm
		);
		$cupStartTs = (int) $cadence['cup_start_ts'];
		$intStartTs = (int) $cadence['international_start_ts'];
		if (class_exists('CompetitionConfigurationService')) {
			CompetitionConfigurationService::applySchedulerCadenceForLeague(
				$db,
				(int) $_POST['league'],
				$timeBreak
			);
		}

		if (class_exists('NationalCupService')) {
			NationalCupService::applySeasonStartByLeague(
				$website,
				$db,
				(int) $saisonId,
				(string) $_POST["seasonname"],
				(int) $_POST["league"],
				(int) $leagueStartTs,
				array(
					'first_cup_ts' => (int) $cupStartTs,
					'round_gap_days' => (int) $cadence['cup_round_gap_days']
				)
			);
		}
		if (class_exists('InternationalCompetitionService')) {
			InternationalCompetitionService::generateForSeason($website, $db, (int) $saisonId, array(
				'start_ts' => (int) $intStartTs,
				'matchday_interval_days' => (int) $cadence['international_interval_days'],
				'supercup_start_ts' => (int) $cadence['supercup_start_ts'],
				'use_playoffs' => 1,
				'avoid_same_league_phase' => 1,
				'ko_two_legs' => 1
			));
		}

		$lr = $db->querySelect('MAX(datum) AS mx', 'spiel', "saison_id = %d AND spieltyp = 'Ligaspiel' AND liga_id = %d", array((int) $saisonId, (int) $_POST["league"]), 1);
		$lrow = $lr->fetch_array();
		$lr->free();
		$leagueEndTs = (int) ($lrow['mx'] ?? 0);
		$nationalCupName = class_exists('NationalCupService')
			? NationalCupService::getCupNameForLeagueSeason($db, (int) $_POST["league"], (string) $_POST["seasonname"])
			: '';
		if (class_exists('SeasonSchedulerService')) {
			SeasonSchedulerService::alignFinalSequence(
				$db,
				$leagueEndTs,
				(int) $saisonId,
				(string) $nationalCupName,
				(int) $finalHm[0],
				(int) $finalHm[1],
				$timeBreak
			);
		}
	}

	if (class_exists('LeagueCupScheduleConflictService')) {
		LeagueCupScheduleConflictService::shiftLeagueMatchesForCupBusyDays(
			$db,
			(int) $saisonId,
			(int) $_POST['league'],
			max(1, (int) $_POST['timebreak'])
		);
	}

	$generateReserve = isset($_POST['scheduler_generate_reserve']) && $_POST['scheduler_generate_reserve'] == '1';
	$generateYouth = isset($_POST['scheduler_generate_youth']) && $_POST['scheduler_generate_youth'] == '1';
	if ($generateReserve) {
		$reserveGen = generateReserveSchedulesFromProLeagueSeason(
			$db,
			(int) $_POST["league"],
			(string) $_POST["seasonname"],
			(int) $leagueStartTs,
			(int) $_POST['rounds'],
			(int) $_POST['timebreak'],
			(int) $_POST['timebreak_rounds']
		);
		$extraSchedulerMessages[] = 'Reserve: ' . (int) $reserveGen['created_seasons'] . ' Saisons, ' . (int) $reserveGen['created_matches'] . ' Spiele erstellt, ' . (int) $reserveGen['skipped'] . ' übersprungen.';
	}
	if ($generateYouth) {
		$youthOverwrite = isset($_POST['scheduler_youth_overwrite']) && $_POST['scheduler_youth_overwrite'] == '1';
		$youthGen = generateYouthSchedulesFromProLeagueSeason(
			$website,
			$db,
			(int) $_POST["league"],
			(int) $saisonId,
			(int) $leagueStartTs,
			(int) $_POST['rounds'],
			(int) $_POST['timebreak'],
			(int) $_POST['timebreak_rounds'],
			$youthOverwrite
		);
		$extraSchedulerMessages[] = 'Jugend: ' . (int) $youthGen['created_leagues'] . ' Ligen, ' . (int) $youthGen['created_matches'] . ' Spiele erstellt, ' . (int) $youthGen['skipped'] . ' übersprungen.';
	}

	echo createSuccessMessage(getMessage("generator_success"), "");
	if (count($extraSchedulerMessages)) {
		echo '<ul>';
		foreach ($extraSchedulerMessages as $msg) {
			echo '<li>' . escapeOutput($msg) . '</li>';
		}
		echo '</ul>';
	}

      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";

  }

}

?>
