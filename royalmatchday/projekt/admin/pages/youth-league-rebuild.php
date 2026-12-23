<?php

echo '<h1>' . escapeOutput(getMessage('youth_league_rebuild_navlabel')) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('YouthLeagueDataService')) {
	throw new Exception('YouthLeagueDataService not available.');
}

YouthLeagueDataService::ensureSchema($db);

$leagueId = (int) ($_REQUEST['youth_league_id'] ?? 0);
$seasonId = (int) ($_REQUEST['season_id'] ?? 0);
$action = (string) ($_REQUEST['action'] ?? '');
if ($action!=='' && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne die Jugendliga-Zentrale und bestätige die gewünschte Aktion im Formular.',true);
 return;
}


$leagues = YouthLeagueDataService::getLeaguesOverview($db);
if (!count($leagues)) {
	echo createInfoMessage('', getMessage('youth_league_rebuild_no_leagues'), true);
	return;
}

if ($leagueId < 1) {
	$leagueId = (int) ($leagues[0]['id'] ?? 0);
}

$league = $leagueId > 0 ? YouthLeagueDataService::getLeagueById($db, $leagueId) : null;
$land = $league ? trim((string) ($league['land'] ?? '')) : '';

// If the selected league already has memberships, prefer that season id.
if ($seasonId < 1 && $leagueId > 0) {
	$seasonId = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $leagueId, $land);
}
if ($seasonId < 1) {
	$seasonId = (int) YouthLeagueDataService::getCurrentSeasonId($db);
}
if ($seasonId < 1) {
	$seasonId = (int) YouthLeagueDataService::getLatestSeasonId($db);
}
if ($seasonId < 1) {
	$seasonId = 1;
}

// Basic counts for display.
$teamCount = 0;
$matchCount = 0;
try {
	$teamIds = ($leagueId > 0) ? YouthLeagueDataService::getLeagueTeamIds($db, $leagueId, $seasonId) : array();
	$teamCount = count($teamIds);
	$matchCount = ($leagueId > 0) ? (int) YouthLeagueDataService::countLeagueMatches($db, $leagueId, $seasonId) : 0;
} catch (Exception $e) {
}

echo '<p class="muted">' . escapeOutput(getMessage('youth_league_rebuild_intro')) . '</p>';
echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal">';
echo acActionField($acCsrf);
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<div class="control-group"><label class="control-label">' . escapeOutput(getMessage('youth_league_rebuild_label_league')) . '</label><div class="controls">';
echo '<select name="youth_league_id" class="input-xxlarge" onchange="if(this.form.season_id){this.form.season_id.value=\'\';} this.form.submit()">';
foreach ($leagues as $l) {
	$id = (int) ($l['id'] ?? 0);
	$label = trim((string) ($l['land'] ?? '') . ' · ' . (string) ($l['name'] ?? ''));
	echo '<option value="' . $id . '"' . ($id === $leagueId ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select>';
echo '</div></div>';

echo '<div class="control-group"><label class="control-label">' . escapeOutput(getMessage('youth_league_rebuild_label_season')) . '</label><div class="controls">';
echo '<input type="number" name="season_id" value="' . (int) $seasonId . '" class="input-small" min="1" />';

$openSeasonId = ($land !== '') ? (int) YouthLeagueDataService::getOpenSeasonIdForLand($db, $land) : 0;
$latestMemberSeasonId = ($leagueId > 0) ? (int) YouthLeagueDataService::getLatestMembershipSeasonIdForLeague($db, $leagueId) : 0;
$hints = array();
if ($openSeasonId > 0) $hints[] = getMessage('youth_league_rebuild_hint_open_season', array($openSeasonId));
if ($latestMemberSeasonId > 0) $hints[] = getMessage('youth_league_rebuild_hint_member_season', array($latestMemberSeasonId));

echo '<span class="help-inline">' . escapeOutput(getMessage('youth_league_rebuild_hint_counts', array((int) $teamCount, (int) $matchCount)));
if (count($hints)) {
	echo ' · ' . escapeOutput(implode(' · ', $hints));
}
echo '</span>';
echo '</div></div>';

echo '<div class="control-group"><label class="control-label">' . escapeOutput(getMessage('youth_league_rebuild_label_matchdays')) . '</label><div class="controls">';
echo '<input type="number" name="from_md" value="' . (int) ($_REQUEST['from_md'] ?? 0) . '" class="input-small" min="0" /> - ';
echo '<input type="number" name="to_md" value="' . (int) ($_REQUEST['to_md'] ?? 0) . '" class="input-small" min="0" />';
echo '<span class="help-inline">' . escapeOutput(getMessage('youth_league_rebuild_hint_matchdays')) . '</span>';
echo '</div></div>';

echo '<div class="form-actions">';
if (!$admin['r_demo']) {
	echo '<button class="btn btn-primary" type="submit" name="action" value="rebuild">' . escapeOutput(getMessage('youth_league_rebuild_submit')) . '</button>';
} else {
	echo '<span class="muted">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</span>';
}
echo '</div>';
echo '</form>';

if ($action === 'rebuild' && !$admin['r_demo'] && $leagueId > 0 && $seasonId > 0) {
	$fromMd = (int) ($_REQUEST['from_md'] ?? 0);
	$toMd = (int) ($_REQUEST['to_md'] ?? 0);
	try {
		$res = YouthLeagueDataService::rebuildStandingsForLeagueSeason($db, $leagueId, $seasonId, $fromMd, $toMd);
		echo createSuccessMessage(getMessage('alert_save_success'), escapeOutput(getMessage('youth_league_rebuild_done', array((int) ($res['matches'] ?? 0)))), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}

if ($action === 'generate_schedule' && !$admin['r_demo'] && $leagueId > 0 && $seasonId > 0) {
	try {
		$startTs = 0;
		$qr = @$db->connection->query(
			"SELECT MIN(matchdate) AS ts FROM youthmatch WHERE youth_league_match = 1 AND youth_saison_id = " . (int) $seasonId . " AND matchdate > 0"
		);
		if ($qr) {
			$qrow = $qr->fetch_assoc();
			$startTs = (int) ($qrow['ts'] ?? 0);
			$qr->free();
		}
		if ($startTs < 1) {
			$startTs = (int) getNowAsTimestamp() + 3600;
		}
		$res = YouthLeagueDataService::generateLeagueSchedule(
			$db,
			$leagueId,
			$seasonId,
			$startTs,
			7,  // days between matchdays
			7,  // break days between rounds
			2,  // home + away
			false
		);
		echo createSuccessMessage(getMessage('alert_save_success'), escapeOutput(getMessage('youth_league_rebuild_schedule_done', array((int) ($res['created_matches'] ?? 0)))), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}

if ($action === 'bulk_fix_schedule_all' && !$admin['r_demo']) {
	$fixed = 0;
	$skipped = 0;
	try {
		$allLeagues = YouthLeagueDataService::getLeaguesOverview($db);
		foreach ($allLeagues as $yl) {
			$lid = (int) ($yl['id'] ?? 0);
			$lland = (string) ($yl['land'] ?? '');
			if ($lid < 1) {
				continue;
			}
			$sid = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $lid, $lland);
			if ($sid < 1) {
				$skipped++;
				continue;
			}
			$teams = YouthLeagueDataService::countMembershipsForLeagueSeason($db, $lid, $sid);
			if ($teams < 2) {
				$skipped++;
				continue;
			}
			if (YouthLeagueDataService::leagueScheduleLooksValid($db, $lid, $sid, 2)) {
				$skipped++;
				continue;
			}
			YouthLeagueDataService::normalizeLeagueScheduleForSeason($db, $lid, $sid, 2);
			$fixed++;
		}
		echo createSuccessMessage(getMessage('alert_save_success'), escapeOutput(getMessage('youth_league_rebuild_bulk_fix_done', array($fixed, $skipped))), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}

if ($action === 'bulk_rebuild_today' && !$admin['r_demo']) {
	$rebuilt = 0;
	$matchesProcessed = 0;
	try {
		$todayStart = strtotime(date('Y-m-d 00:00:00'));
		$todayEnd = strtotime(date('Y-m-d 23:59:59'));
		$allLeagues = YouthLeagueDataService::getLeaguesOverview($db);
		foreach ($allLeagues as $yl) {
			$lid = (int) ($yl['id'] ?? 0);
			$lland = (string) ($yl['land'] ?? '');
			if ($lid < 1) {
				continue;
			}
			$sid = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $lid, $lland);
			if ($sid < 1) {
				continue;
			}
			$rToday = $db->querySelect(
				'COUNT(id) AS c',
				'youthmatch',
				'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d AND simulated = 1 AND matchdate BETWEEN %d AND %d',
				array($lid, $sid, (int) $todayStart, (int) $todayEnd),
				1
			);
			$todayRow = $rToday->fetch_array();
			$rToday->free();
			$todayCount = (int) ($todayRow['c'] ?? 0);
			if ($todayCount < 1) {
				continue;
			}
			$res = YouthLeagueDataService::rebuildStandingsForLeagueSeason($db, $lid, $sid, 0, 0);
			$rebuilt++;
			$matchesProcessed += (int) ($res['matches'] ?? 0);
		}
		echo createSuccessMessage(getMessage('alert_save_success'), escapeOutput(getMessage('youth_league_rebuild_bulk_today_done', array($rebuilt, $matchesProcessed))), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}

if ($action === 'bulk_rebuild_today_tomorrow' && !$admin['r_demo']) {
	$rebuilt = 0;
	$matchesProcessed = 0;
	try {
		$start = strtotime(date('Y-m-d 00:00:00'));
		$end = strtotime(date('Y-m-d 23:59:59')) + 86400; // include tomorrow
		$allLeagues = YouthLeagueDataService::getLeaguesOverview($db);
		foreach ($allLeagues as $yl) {
			$lid = (int) ($yl['id'] ?? 0);
			$lland = (string) ($yl['land'] ?? '');
			if ($lid < 1) {
				continue;
			}
			$sid = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $lid, $lland);
			if ($sid < 1) {
				continue;
			}
			$rToday = $db->querySelect(
				'COUNT(id) AS c',
				'youthmatch',
				'youth_league_match = 1 AND youth_league_id = %d AND youth_saison_id = %d AND simulated = 1 AND matchdate BETWEEN %d AND %d',
				array($lid, $sid, (int) $start, (int) $end),
				1
			);
			$todayRow = $rToday->fetch_array();
			$rToday->free();
			$cnt = (int) ($todayRow['c'] ?? 0);
			if ($cnt < 1) {
				continue;
			}
			$res = YouthLeagueDataService::rebuildStandingsForLeagueSeason($db, $lid, $sid, 0, 0);
			$rebuilt++;
			$matchesProcessed += (int) ($res['matches'] ?? 0);
		}
		echo createSuccessMessage(getMessage('alert_save_success'), escapeOutput(getMessage('youth_league_rebuild_bulk_today_tomorrow_done', array($rebuilt, $matchesProcessed))), true);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}

if ($action === 'bulk_align_seasons_and_rebuild' && !$admin['r_demo']) {
	$aligned = 0;
	$rebuilt = 0;
	$matchesProcessed = 0;
	try {
		$allLeagues = YouthLeagueDataService::getLeaguesOverview($db);
		foreach ($allLeagues as $yl) {
			$lid = (int) ($yl['id'] ?? 0);
			$lland = (string) ($yl['land'] ?? '');
			if ($lid < 1) {
				continue;
			}
			$targetSeason = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $lid, $lland);
			if ($targetSeason < 1) {
				continue;
			}
			$simAll = (int) YouthLeagueDataService::countSimulatedLeagueMatchesAllSeasons($db, $lid);
			$simTarget = (int) YouthLeagueDataService::countSimulatedLeagueMatches($db, $lid, $targetSeason);
			if ($simAll > 0 && $simTarget < 1) {
				$dominantSeason = (int) YouthLeagueDataService::getDominantMatchSeasonIdForLeague($db, $lid);
				if ($dominantSeason > 0 && $dominantSeason !== $targetSeason) {
					$changed = YouthLeagueDataService::alignLeagueMatchesToSeason($db, $lid, $dominantSeason, $targetSeason);
					if ($changed > 0) {
						$aligned++;
					}
				}
			}
			// After alignment (or when seasons already match), rebuild if there are simulated matches in target season.
			$simNow = (int) YouthLeagueDataService::countSimulatedLeagueMatches($db, $lid, $targetSeason);
			if ($simNow > 0) {
				$res = YouthLeagueDataService::rebuildStandingsForLeagueSeason($db, $lid, $targetSeason, 0, 0);
				$rebuilt++;
				$matchesProcessed += (int) ($res['matches'] ?? 0);
			}
		}
		echo createSuccessMessage(
			getMessage('alert_save_success'),
			escapeOutput(getMessage('youth_league_rebuild_bulk_align_done', array($aligned, $rebuilt, $matchesProcessed))),
			true
		);
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}

if ($matchCount < 1 && $teamCount >= 2 && !$admin['r_demo']) {
	echo '<hr>';
	echo '<p class="muted"><strong>' . escapeOutput(getMessage('youth_league_rebuild_schedule_missing_title')) . '</strong><br>' . escapeOutput(getMessage('youth_league_rebuild_schedule_missing_body')) . '</p>';
	echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '">';
echo acActionField($acCsrf);
	echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
	echo '<input type="hidden" name="youth_league_id" value="' . (int) $leagueId . '">';
	echo '<input type="hidden" name="season_id" value="' . (int) $seasonId . '">';
	echo '<button class="btn btn-warning" type="submit" name="action" value="generate_schedule">' . escapeOutput(getMessage('youth_league_rebuild_schedule_generate')) . '</button>';
	echo '</form>';
}

// Quick diagnostics so admins can immediately find broken leagues.
$diagRows = array();
try {
	$allLeagues = YouthLeagueDataService::getLeaguesOverview($db);
	foreach ($allLeagues as $yl) {
		$lid = (int) ($yl['id'] ?? 0);
		$lland = (string) ($yl['land'] ?? '');
		$lname = (string) ($yl['name'] ?? '');
		if ($lid < 1) {
			continue;
		}
		$sid = (int) YouthLeagueDataService::getPreferredSeasonIdForLeague($db, $lid, $lland);
		if ($sid < 1) {
			continue;
		}
		$teams = (int) YouthLeagueDataService::countMembershipsForLeagueSeason($db, $lid, $sid);
		$scheduled = (int) YouthLeagueDataService::countLeagueMatches($db, $lid, $sid);
		$simulated = (int) YouthLeagueDataService::countSimulatedLeagueMatches($db, $lid, $sid);
		$simAll = (int) YouthLeagueDataService::countSimulatedLeagueMatchesAllSeasons($db, $lid);
		$playedSum = (int) YouthLeagueDataService::sumStandingsPlayed($db, $lid, $sid);
		$expectedPlayedSum = $simulated * 2;
		$missingSchedule = ($teams >= 2 && $scheduled < 1);
		$staleStandings = ($simulated > 0 && $playedSum !== $expectedPlayedSum);
		$seasonMismatch = ($simAll > 0 && $simulated < 1);
		$scheduleInvalid = false;
		if (!$missingSchedule && $teams >= 2 && $scheduled > 0) {
			$scheduleInvalid = !YouthLeagueDataService::leagueScheduleLooksValid($db, $lid, $sid, 2);
		}
		if ($missingSchedule || $staleStandings || $scheduleInvalid || $seasonMismatch) {
			$diagRows[] = array(
				'league_id' => $lid,
				'land' => $lland,
				'name' => $lname,
				'season_id' => $sid,
				'teams' => $teams,
				'scheduled' => $scheduled,
				'simulated' => $simulated,
				'simulated_all' => $simAll,
				'played_sum' => $playedSum,
				'expected_played_sum' => $expectedPlayedSum,
				'missing_schedule' => $missingSchedule ? 1 : 0,
				'stale_standings' => $staleStandings ? 1 : 0,
				'schedule_invalid' => $scheduleInvalid ? 1 : 0,
				'season_mismatch' => $seasonMismatch ? 1 : 0,
			);
		}
	}
} catch (Exception $e) {
}

if (count($diagRows)) {
	echo '<hr>';
	echo '<h3>' . escapeOutput(getMessage('youth_league_rebuild_diag_title')) . '</h3>';
	echo '<p class="muted">' . escapeOutput(getMessage('youth_league_rebuild_diag_intro')) . '</p>';
	if (!$admin['r_demo']) {
		echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-inline" style="margin-bottom:8px;">';
echo acActionField($acCsrf);
		echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
		echo '<button class="btn btn-warning" type="submit" name="action" value="bulk_fix_schedule_all">' . escapeOutput(getMessage('youth_league_rebuild_bulk_fix_btn')) . '</button> ';
		echo '<button class="btn btn-primary" type="submit" name="action" value="bulk_rebuild_today">' . escapeOutput(getMessage('youth_league_rebuild_bulk_today_btn')) . '</button> ';
		echo '<button class="btn btn-info" type="submit" name="action" value="bulk_rebuild_today_tomorrow">' . escapeOutput(getMessage('youth_league_rebuild_bulk_today_tomorrow_btn')) . '</button>';
		echo ' <button class="btn btn-danger" type="submit" name="action" value="bulk_align_seasons_and_rebuild">' . escapeOutput(getMessage('youth_league_rebuild_bulk_align_btn')) . '</button>';
		echo '</form>';
	}
	echo '<table class="table table-striped table-condensed">';
	echo '<thead><tr>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_league')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_season')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_teams')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_sched')) . '</th>';
echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_sched_per_team')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_sim')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_played')) . '</th>';
	echo '<th>' . escapeOutput(getMessage('youth_league_rebuild_diag_col_status')) . '</th>';
	echo '<th></th>';
	echo '</tr></thead><tbody>';
	foreach ($diagRows as $dr) {
		$label = trim((string) $dr['land'] . ' · ' . (string) $dr['name']);
		$statusBits = array();
		if ((int) $dr['missing_schedule'] === 1) {
			$statusBits[] = getMessage('youth_league_rebuild_diag_status_missing_schedule');
		}
		if ((int) ($dr['season_mismatch'] ?? 0) === 1) {
			$statusBits[] = getMessage('youth_league_rebuild_diag_status_season_mismatch');
		}
		if ((int) ($dr['schedule_invalid'] ?? 0) === 1) {
			$statusBits[] = getMessage('youth_league_rebuild_diag_status_schedule_invalid');
		}
		if ((int) $dr['stale_standings'] === 1) {
			$statusBits[] = getMessage('youth_league_rebuild_diag_status_stale');
		}
		$link = $_SERVER['PHP_SELF'] . '?site=' . urlencode($site) . '&youth_league_id=' . (int) $dr['league_id'] . '&season_id=' . (int) $dr['season_id'];
		$teams = (int) $dr['teams'];
		$perTeamExpected = ($teams > 1) ? (2 * ($teams - 1)) : 0;
		$perTeamScheduled = ($teams > 0) ? (int) floor(((int) $dr['scheduled'] * 2) / $teams) : 0;
		echo '<tr>';
		echo '<td>' . escapeOutput($label) . '</td>';
		echo '<td>' . (int) $dr['season_id'] . '</td>';
		echo '<td>' . $teams . '</td>';
		echo '<td>' . (int) $dr['scheduled'] . '</td>';
		echo '<td>' . $perTeamScheduled . ' / ' . $perTeamExpected . '</td>';
		echo '<td>' . (int) $dr['simulated'] . '</td>';
		echo '<td>' . (int) $dr['played_sum'] . ' / ' . (int) $dr['expected_played_sum'] . '</td>';
		echo '<td>' . escapeOutput(implode(' · ', $statusBits)) . '</td>';
		echo '<td><a class="btn btn-mini" href="' . escapeOutput($link) . '">' . escapeOutput(getMessage('youth_league_rebuild_diag_open')) . '</a></td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}

