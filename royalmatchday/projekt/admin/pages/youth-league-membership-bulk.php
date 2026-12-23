<?php

echo '<h1>' . escapeOutput(getMessage('youth_league_membership_bulk_navlabel')) . '</h1>';
if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('YouthLeagueDataService')) {
	throw new Exception('YouthLeagueDataService not available.');
}
YouthLeagueDataService::ensureSchema($db);
if (RmdYouthCompetitionPlan::integrityReady($db)) {
    $youthNations=array_values(array_unique(array_column(RmdYouthCompetitionPlan::leagues($db),'land')));
    include __DIR__.'/rmd-youth-assignment.inc.php';
    return;
}

$show = isset($_REQUEST['show']) ? (string) $_REQUEST['show'] : '';
if ($show==='assign' && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne das Formular erneut und bestätige die Aktion.',true);
 return;
}


if ($show !== 'assign') {
	echo '<p>' . escapeOutput(getMessage('youth_league_membership_bulk_intro')) . '</p>';
	echo '<form method="post" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal">';
	echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
	echo acActionField($acCsrf);
	echo '<input type="hidden" name="show" value="assign" />';

	$seasonId = YouthLeagueDataService::getCurrentSeasonId($db);

	$formFields = array();
	$formFields['youth_league_id'] = array(
		'type' => 'foreign_key',
		'labelcolumns' => 'land,name',
		'jointable' => 'youth_league',
		'entity' => 'youth_league',
		'value' => '',
		'required' => 'true'
	);
    $seasonChoices=RmdSpotlightService::query($db,"SELECT S.id,S.name,L.name AS league FROM saison S JOIN liga L ON L.id=S.liga_id
        WHERE COALESCE(L.is_reserve,0)=0 ORDER BY S.beendet,S.id DESC");
    echo '<label for="youth-bulk-season">Saison</label><select id="youth-bulk-season" name="season_id"><option value="0">Passende Saison automatisch finden</option>';
    foreach ($seasonChoices as $choice) {
        echo '<option value="'.(int)$choice['id'].'"'.((int)$choice['id']===$seasonId?' selected':'').'>'
            .escapeOutput($choice['name'].' · '.$choice['league']).'</option>';
    }
    echo '</select>';
	$formFields['mode'] = array('type' => 'select', 'selection' => 'land_u19', 'value' => 'land_u19', 'required' => 'true');
	$formFields['limit'] = array('type' => 'number', 'value' => 0, 'required' => false);

	foreach ($formFields as $fieldId => $fieldInfo) {
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo['value'], 'youth_league_membership_bulk_label_');
		if ($fieldId === 'mode') {
			echo '<div class="control-group"><label class="control-label"></label><div class="controls">';
			echo '<span class="help-inline">' . escapeOutput(getMessage('youth_league_membership_bulk_mode_land_u19')) . '</span>';
			echo '</div></div>';
		}
	}

	echo '<div class="form-actions">';
	echo '<label class="checkbox" style="display:block; margin-bottom:8px;"><input type="checkbox" name="rebuild_standings" value="1" checked> ' . escapeOutput(getMessage('youth_league_membership_bulk_rebuild_standings')) . '</label>';
	echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('youth_league_membership_bulk_submit')) . '</button>';
	echo '</div>';
	echo '</form>';
	return;
}

$leagueId = (int) ($_POST['youth_league_id'] ?? 0);
$seasonId = (int) ($_POST['season_id'] ?? 0);
$mode = (string) ($_POST['mode'] ?? 'land_u19');
$limit = (int) ($_POST['limit'] ?? 0);
$rebuildStandings = !empty($_POST['rebuild_standings']);
$yl = YouthLeagueDataService::getLeagueById($db, $leagueId);
$land = $yl ? trim((string) ($yl['land'] ?? '')) : '';
 

if ($leagueId < 1) {
	$err[] = getMessage('youth_league_membership_bulk_err_league');
}
if ($seasonId < 1) {
	$seasonId = YouthLeagueDataService::getOpenSeasonIdForLand($db, $land);
}
if ($seasonId < 1) {
	$seasonId = YouthLeagueDataService::getCurrentSeasonId($db);
}
if ($seasonId < 1) {
	$seasonId = YouthLeagueDataService::getLatestMembershipSeasonIdForLeague($db, $leagueId);
}
if ($seasonId < 1) {
	$seasonId = YouthLeagueDataService::getLatestSeasonId($db);
}
if ($seasonId < 1) {
	// Some setups start without season rows; keep membership usable.
	$seasonId = 1;
}
if ($admin['r_demo']) {
	$err[] = getMessage('validationerror_no_changes_as_demo');
}
if (isset($err)) {
	include 'validationerror.inc.php';
	return;
}

if (RmdYouthCompetitionPlan::ready($db) && !empty($yl['rmd_code'])) {
    try {
        $chosen=RmdSpotlightService::query($db,"SELECT C.start_date,L.land FROM saison S
            JOIN season_cycle C ON C.id=S.season_cycle_id JOIN liga L ON L.id=S.liga_id
            WHERE S.id=? AND S.beendet='0'",[$seasonId])[0]??null;
        if (!$chosen || $chosen['land']!==$land) throw new DomainException('Bitte eine offene Saison der gewählten Nation auswählen.');
        $plan=RmdYouthCompetitionPlan::assign($db,$land,$seasonId,(int)$chosen['start_date'],[],$website);
        $count=array_sum(array_map('count',$plan['placed']??[]));
        echo createSuccessMessage('Jugendzuordnung geprüft',$count.' Vereine im nationalen Saisonplan.',true);
    } catch (DomainException $error) {
        echo createErrorMessage('Jugendzuordnung prüfen',escapeOutput($error->getMessage()),true);
    }
    return;
}

$clubs = array();
$teamTypeFilterUsed = false;
if ($mode === 'land_u19') {
	// Prefer explicit U19 teams when available. Fallback to regular first teams if team_type data is not maintained.
	$escLand = method_exists($db->connection, 'real_escape_string')
		? $db->connection->real_escape_string($land)
		: addslashes($land);

	$hasTeamType = false;
	$colRes = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'team_type'");
	if ($colRes && $colRes->num_rows > 0) {
		$hasTeamType = true;
	}
	if ($colRes && method_exists($colRes, 'free')) {
		$colRes->free();
	}

	$hasVereinIsReserve = false;
	$colResV = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'is_reserve'");
	if ($colResV && $colResV->num_rows > 0) {
		$hasVereinIsReserve = true;
	}
	if ($colResV && method_exists($colResV, 'free')) {
		$colResV->free();
	}

	$hasLigaIsReserve = false;
	$colResL = @$db->connection->query("SHOW COLUMNS FROM `liga` LIKE 'is_reserve'");
	if ($colResL && $colResL->num_rows > 0) {
		$hasLigaIsReserve = true;
	}
	if ($colResL && method_exists($colResL, 'free')) {
		$colResL->free();
	}

	$reserveWhere = '';
	if ($hasVereinIsReserve) {
		$reserveWhere .= " AND COALESCE(V.is_reserve, 0) = 0";
	}
	if ($hasLigaIsReserve) {
		$reserveWhere .= " AND COALESCE(L.is_reserve, 0) = 0";
	}

	$baseWhere = "V.status = '1' AND (V.nationalteam IS NULL OR V.nationalteam = '0' OR V.nationalteam = 0)
			AND LOWER(TRIM(COALESCE(L.land,''))) = LOWER(TRIM('" . $escLand . "'))";
	// IMPORTANT: youth leagues are tied to the pro club (`verein.id`), not to separate U19 club rows.
	// Therefore we always assign the regular clubs and do NOT filter by team_type=u19 (which can exclude clubs).
	$teamTypeWhere = '';
	$freeInSeasonWhere = " AND V.id NOT IN (
			SELECT M2.verein_id
			FROM `" . YouthLeagueDataService::T_MEMBERSHIP . "` M2
			WHERE M2.saison_id = " . (int) $seasonId . "
				AND M2.youth_league_id <> " . (int) $leagueId . "
		)";

	$sql = "SELECT V.id, V.name
		FROM verein V
		INNER JOIN liga L ON L.id = V.liga_id
		WHERE " . $baseWhere . $reserveWhere . $teamTypeWhere . $freeInSeasonWhere . "
			AND TRIM(COALESCE(V.name,'')) NOT REGEXP ' [Ii]{2,}$'
		ORDER BY RAND()";
	if ($limit > 0) {
		$sql .= " LIMIT " . (int) $limit;
	}
	$res = @$db->connection->query($sql);
	if ($res) {
		while ($row = $res->fetch_assoc()) {
			$clubs[] = array('id' => (int) ($row['id'] ?? 0), 'name' => (string) ($row['name'] ?? ''));
		}
		$res->free();
	}
	$teamTypeFilterUsed = false;
}

$created = 0;
$skipped = 0;
$skippedAlreadyInOtherLeague = 0;
$removedDuplicates = 0;

// Cleanup legacy duplicates once per run:
// one club may only be assigned to one youth league per season.
$dupSql = "SELECT M.verein_id, M.saison_id, COUNT(*) AS c
	FROM `" . YouthLeagueDataService::T_MEMBERSHIP . "` M
	WHERE M.saison_id = " . (int) $seasonId . "
	GROUP BY M.verein_id, M.saison_id
	HAVING COUNT(*) > 1";
$dupRes = @$db->connection->query($dupSql);
if ($dupRes) {
	while ($dup = $dupRes->fetch_assoc()) {
		$vereinIdDup = (int) ($dup['verein_id'] ?? 0);
		$saisonIdDup = (int) ($dup['saison_id'] ?? 0);
		if ($vereinIdDup < 1 || $saisonIdDup < 1) {
			continue;
		}

		$rowsSql = "SELECT M.id, COALESCE(YL.level, 9999) AS lvl
			FROM `" . YouthLeagueDataService::T_MEMBERSHIP . "` M
			LEFT JOIN `youth_league` YL ON YL.id = M.youth_league_id
			WHERE M.verein_id = " . $vereinIdDup . " AND M.saison_id = " . $saisonIdDup . "
			ORDER BY lvl ASC, M.id ASC";
		$rowsRes = @$db->connection->query($rowsSql);
		if (!$rowsRes) {
			continue;
		}
		$keepId = 0;
		while ($mrow = $rowsRes->fetch_assoc()) {
			$mid = (int) ($mrow['id'] ?? 0);
			if ($mid < 1) {
				continue;
			}
			if ($keepId < 1) {
				$keepId = $mid;
				continue;
			}
			$db->queryDelete(YouthLeagueDataService::T_MEMBERSHIP, 'id = %d', $mid);
			$removedDuplicates++;
		}
		$rowsRes->free();
	}
	$dupRes->free();
}

foreach ($clubs as $c) {
	$vid = (int) ($c['id'] ?? 0);
	if ($vid < 1) continue;

	// Important: one club should only be in ONE youth league per season.
	$chkOtherLeague = $db->querySelect(
		'id,youth_league_id',
		YouthLeagueDataService::T_MEMBERSHIP,
		'verein_id = %d AND saison_id = %d AND youth_league_id <> %d',
		array($vid, $seasonId, $leagueId),
		1
	);
	$existsOtherLeague = $chkOtherLeague ? $chkOtherLeague->fetch_array() : null;
	if ($chkOtherLeague) { $chkOtherLeague->free(); }
	if ($existsOtherLeague) {
		$skippedAlreadyInOtherLeague++;
		continue;
	}

	$chk = $db->querySelect('id', YouthLeagueDataService::T_MEMBERSHIP, 'youth_league_id = %d AND verein_id = %d AND saison_id = %d', array($leagueId, $vid, $seasonId), 1);
	$exists = $chk ? $chk->fetch_array() : null;
	if ($chk) { $chk->free(); }
	if ($exists) {
		$skipped++;
		continue;
	}
	$db->queryInsert(
		array(
			'youth_league_id' => (string) $leagueId,
			'verein_id' => (string) $vid,
			'saison_id' => (string) $seasonId,
		),
		YouthLeagueDataService::T_MEMBERSHIP
	);
	$created++;
}

$resultMessage = getMessage('youth_league_membership_bulk_result', array($created, $skipped));
if ($skippedAlreadyInOtherLeague > 0) {
	$resultMessage .= ' ' . $skippedAlreadyInOtherLeague . ' übersprungen (bereits in anderer Jugendliga derselben Saison).';
}
if ($removedDuplicates > 0) {
	$resultMessage .= ' ' . $removedDuplicates . ' vorhandene Duplikate bereinigt.';
}
if ($created === 0 && $skipped === 0) {
	$detail = 'Keine passenden Vereine gefunden. Land der Jugendliga: ' . ($land !== '' ? $land : '(leer)');
	if ($teamTypeFilterUsed) {
		$detail .= '. Hinweis: Es wurden zuerst team_type=u19 gesucht, dann Fallback auf team_type=first geprüft.';
	}
	echo createSuccessMessage(getMessage('youth_league_membership_bulk_navlabel'), $resultMessage . ' ' . $detail);
} else {
echo createSuccessMessage(getMessage('youth_league_membership_bulk_navlabel'), $resultMessage);
}

if ($rebuildStandings) {
	try {
		$rb = YouthLeagueDataService::rebuildStandingsForLeagueSeason($db, $leagueId, $seasonId);
		echo '<p class="muted"><small>' . escapeOutput(getMessage('youth_league_membership_bulk_rebuild_done', array((int) ($rb['matches'] ?? 0)))) . '</small></p>';
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
}
echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '">' . getMessage('back_label') . '</a></p>';

?>

