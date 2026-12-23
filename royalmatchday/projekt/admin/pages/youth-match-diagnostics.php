<?php
/******************************************************
 * Admin: Jugendspiele – Diagnose & Bereinigung
 * Entfernt offene Spiele, die nicht zur aktuellen Ligasaison
 * im Nutzer-Spielplan gehören (Simulation läuft sonst weiter).
 ******************************************************/

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('YouthMatchCleanupService')) {
	throw new Exception('YouthMatchCleanupService not available.');
}
if (class_exists('YouthLeagueDataService')) {
	YouthLeagueDataService::ensureSchema($db);
}

$leagueId = (int) ($_REQUEST['youth_league_id'] ?? 0);
$previewCat = trim((string) ($_REQUEST['preview_cat'] ?? ''));
$flash = null;

$leagues = class_exists('YouthLeagueDataService') ? YouthLeagueDataService::getLeaguesOverview($db) : array();
$categories = YouthMatchCleanupService::getCategories();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ymc_action'])) {
	$action = (string) $_POST['ymc_action'];
	if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) {
		http_response_code(403);
		$flash=array('type'=>'danger','text'=>'Aktion nicht bestätigt. Öffne das Formular erneut.');
	} elseif (!empty($admin['r_demo'])) {
		$flash = array('type' => 'danger', 'text' => getMessage('validationerror_no_changes_as_demo'));
    } elseif ($action === 'decide_double_forfeit') {
        if (empty($admin['r_admin']) || !DatabaseMigrationService::isMigrationApplied($db,'202612130001')
            || !YouthInternationalCompetition::installed($db)) {
            $flash=['type'=>'danger','text'=>getMessage('error_access_denied')];
        } else {
            try {
                YouthInternationalCompetition::decideDoubleForfeit($db,(int)($_POST['match_id']??0),(int)($_POST['advancing_team']??0));
                $flash=['type'=>'success','text'=>'Weiterkommen bestätigt. Der reguläre Youth-League-Job übernimmt die nächste Runde.'];
            } catch (DomainException $error) {
                $flash=['type'=>'warning','text'=>$error->getMessage()];
            }
        }
	} elseif ($action === 'delete_selected' && empty($_POST['ymc_confirm'])) {
		$flash = array('type' => 'warning', 'text' => getMessage('youth_match_cleanup_confirm_required'));
	} elseif ($action === 'delete_selected') {
		$selected = isset($_POST['ymc_categories']) && is_array($_POST['ymc_categories'])
			? $_POST['ymc_categories'] : array();
		$valid = array();
		foreach ($selected as $c) {
			if (isset($categories[$c])) {
				$valid[] = $c;
			}
		}
		if (!count($valid)) {
			$flash = array('type' => 'warning', 'text' => getMessage('youth_match_cleanup_no_categories'));
		} else {
			try {
				$result = YouthMatchCleanupService::deleteOpenMatches($db, $valid, $leagueId);
				$flash = array(
					'type' => 'success',
					'text' => getMessage('youth_match_cleanup_deleted_flash', array((int) $result['deleted'])),
				);
			} catch (Throwable $e) {
				$flash = array('type' => 'danger', 'text' => $e->getMessage());
			}
		}
	}
}

$counts = YouthMatchCleanupService::countByCategory($db, $leagueId);

if (!function_exists('ymc_render_flash')) {
	function ymc_render_flash($flash) {
		if (!is_array($flash) || !isset($flash['type'], $flash['text'])) {
			return;
		}
		$cls = 'alert-info';
		if ($flash['type'] === 'success') {
			$cls = 'alert-success';
		} elseif ($flash['type'] === 'warning') {
			$cls = 'alert-warning';
		} elseif ($flash['type'] === 'danger') {
			$cls = 'alert-danger';
		}
		echo '<div class="alert ' . escapeOutput($cls) . '">' . escapeOutput($flash['text']) . '</div>';
	}
}

if (!function_exists('ymc_edit_url')) {
	function ymc_edit_url($matchId) {
		return 'index.php?site=manage&amp;entity=youthmatch&amp;show=edit&amp;id=' . (int) $matchId;
	}
}

echo '<h1>' . escapeOutput(getMessage('youth_match_cleanup_title')) . '</h1>';
echo '<p class="muted">' . escapeOutput(getMessage('youth_match_cleanup_intro')) . '</p>';

ymc_render_flash($flash);

if (!empty($admin['r_admin']) && DatabaseMigrationService::isMigrationApplied($db,'202612130001')
    && YouthInternationalCompetition::installed($db)) {
    $pending=RmdSpotlightService::query($db,"SELECT M.id,M.home_team_id,M.guest_team_id,H.name home_name,A.name away_name
        FROM youthmatch M JOIN verein H ON H.id=M.home_team_id JOIN verein A ON A.id=M.guest_team_id
        WHERE M.rmd_forfeit='both' AND M.international_phase>0 AND M.simulated='1' AND COALESCE(M.international_winner,0)=0
        ORDER BY M.matchdate,M.id LIMIT 50");
    if ($pending) {
        echo '<h2>Offene Entscheidungen in der Youth League</h2>';
        foreach ($pending as $fixture) {
            echo '<form method="post" class="card card-body mb-3">';
            echo '<input type="hidden" name="admincenter_csrf" value="'.escapeOutput($acCsrf).'">';
            echo '<input type="hidden" name="ymc_action" value="decide_double_forfeit">';
            echo '<input type="hidden" name="match_id" value="'.(int)$fixture['id'].'">';
            echo '<label for="youth-advance-'.(int)$fixture['id'].'">'.escapeOutput($fixture['home_name'].' – '.$fixture['away_name'].' · beidseitige Nichtantretung').'</label>';
            echo '<select class="form-control" name="advancing_team" id="youth-advance-'.(int)$fixture['id'].'" required>';
            echo '<option value="">Mannschaft für das Weiterkommen auswählen</option>';
            echo '<option value="'.(int)$fixture['home_team_id'].'">'.escapeOutput($fixture['home_name']).'</option>';
            echo '<option value="'.(int)$fixture['guest_team_id'].'">'.escapeOutput($fixture['away_name']).'</option></select>';
            echo '<button type="submit" class="btn btn-primary mt-2">Weiterkommen bestätigen</button></form>';
        }
    }
}

echo '<div class="alert alert-secondary small">';
echo escapeOutput(getMessage('youth_match_cleanup_user_filter_hint'));
echo '</div>';

echo '<form method="get" action="' . escapeOutput($_SERVER['PHP_SELF']) . '" class="form-horizontal" style="margin-bottom:16px;">';
echo '<input type="hidden" name="site" value="' . escapeOutput($site) . '" />';
echo '<div class="control-group"><label class="control-label">' . escapeOutput(getMessage('youth_match_cleanup_label_league')) . '</label><div class="controls">';
echo '<select name="youth_league_id" class="input-xxlarge" onchange="this.form.submit()">';
echo '<option value="0"' . ($leagueId === 0 ? ' selected' : '') . '>' . escapeOutput(getMessage('youth_match_cleanup_all_leagues')) . '</option>';
foreach ($leagues as $L) {
	$id = (int) ($L['id'] ?? 0);
	$label = trim((string) ($L['land'] ?? '') . ' · ' . (string) ($L['name'] ?? ''));
	echo '<option value="' . $id . '"' . ($id === $leagueId ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
}
echo '</select>';
echo '<span class="help-inline">' . escapeOutput(getMessage('youth_match_cleanup_league_help')) . '</span>';
echo '</div></div>';
echo '</form>';

echo '<h2 class="h5">' . escapeOutput(getMessage('youth_match_cleanup_counts_title')) . '</h2>';
echo '<p class="small text-muted">' . escapeOutput(getMessage('youth_match_cleanup_counts_help')) . '</p>';

echo '<div class="table-responsive"><table class="table table-striped table-sm"><thead><tr>';
echo '<th>' . escapeOutput(getMessage('youth_match_cleanup_col_category')) . '</th>';
echo '<th>' . escapeOutput(getMessage('youth_match_cleanup_col_open')) . '</th>';
echo '<th></th>';
echo '</tr></thead><tbody>';
foreach ($categories as $key => $msgId) {
	$cnt = isset($counts[$key]) ? (int) $counts[$key] : 0;
	echo '<tr>';
	echo '<td>' . escapeOutput(getMessage($msgId)) . '</td>';
	echo '<td><strong>' . $cnt . '</strong></td>';
	echo '<td>';
	if ($cnt > 0) {
		$qs = 'site=' . urlencode($site) . '&youth_league_id=' . $leagueId . '&preview_cat=' . urlencode($key);
		echo '<a class="btn btn-mini" href="index.php?' . escapeOutput($qs) . '">' . escapeOutput(getMessage('youth_match_cleanup_preview_btn')) . '</a>';
	}
	echo '</td>';
	echo '</tr>';
}
echo '</tbody></table></div>';

$totalOpen = array_sum($counts);
echo '<p><strong>' . escapeOutput(getMessage('youth_match_cleanup_total_open', array($totalOpen))) . '</strong></p>';

if (!$admin['r_demo']) {
	echo '<div class="alert alert-warning">';
	echo '<form method="post" action="index.php?site=' . escapeOutput($site) . '&amp;youth_league_id=' . $leagueId . '">';
	echo acActionField($acCsrf);
	echo '<input type="hidden" name="ymc_action" value="delete_selected" />';
	echo '<p class="small mb-2">' . escapeOutput(getMessage('youth_match_cleanup_delete_intro')) . '</p>';
	foreach ($categories as $key => $msgId) {
		$cnt = isset($counts[$key]) ? (int) $counts[$key] : 0;
		$disabled = $cnt < 1 ? ' disabled' : '';
		echo '<label class="checkbox inline small" style="margin-right:14px;">';
		echo '<input type="checkbox" name="ymc_categories[]" value="' . escapeOutput($key) . '"' . $disabled;
		if ($cnt > 0 && in_array($key, array(YouthMatchCleanupService::CAT_FRIENDLY, YouthMatchCleanupService::CAT_STALE_SEASON, YouthMatchCleanupService::CAT_DUPLICATE_LEAGUE), true)) {
			echo ' checked';
		}
		echo ' /> ' . escapeOutput(getMessage($msgId)) . ' (' . $cnt . ')';
		echo '</label>';
	}
	echo '<div style="margin-top:10px;">';
	echo '<label class="checkbox small">';
	echo '<input type="checkbox" name="ymc_confirm" value="1" /> ' . escapeOutput(getMessage('youth_match_cleanup_confirm_label'));
	echo '</label>';
	echo '</div>';
	echo '<button type="submit" class="btn btn-danger" style="margin-top:8px;">' . escapeOutput(getMessage('youth_match_cleanup_delete_btn')) . '</button>';
	echo '</form></div>';
} else {
	echo '<p class="muted">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</p>';
}

if ($previewCat !== '' && isset($categories[$previewCat])) {
	$rows = YouthMatchCleanupService::getPreviewRows($db, $previewCat, $leagueId, 50);
	echo '<h2 class="h5 mt-4">' . escapeOutput(getMessage('youth_match_cleanup_preview_title', array(getMessage($categories[$previewCat])))) . '</h2>';
	if (!count($rows)) {
		echo '<p class="muted">' . escapeOutput(getMessage('youth_match_cleanup_preview_empty')) . '</p>';
	} else {
		echo '<div class="table-responsive"><table class="table table-condensed table-sm"><thead><tr>';
		echo '<th>ID</th><th>' . escapeOutput(getMessage('youth_match_cleanup_col_date')) . '</th>';
		echo '<th>' . escapeOutput(getMessage('youth_match_cleanup_col_match')) . '</th>';
		echo '<th>' . escapeOutput(getMessage('youth_match_cleanup_col_league')) . '</th>';
		echo '<th>' . escapeOutput(getMessage('youth_match_cleanup_col_season')) . '</th>';
		echo '<th>' . escapeOutput(getMessage('youth_match_cleanup_col_matchday')) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ($rows as $r) {
			$mid = (int) ($r['id'] ?? 0);
			echo '<tr>';
			echo '<td><a href="' . ymc_edit_url($mid) . '">' . $mid . '</a></td>';
			echo '<td>' . escapeOutput($r['matchdate'] ? date('d.m.Y H:i', (int) $r['matchdate']) : '—') . '</td>';
			echo '<td>' . escapeOutput(($r['home_name'] ?? '') . ' – ' . ($r['guest_name'] ?? '')) . '</td>';
			echo '<td>' . escapeOutput($r['league_name'] ?? '—') . '</td>';
			echo '<td>' . (int) ($r['youth_saison_id'] ?? 0) . '</td>';
			echo '<td>' . (int) ($r['youth_spieltag'] ?? 0) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
}

echo '<p class="small muted" style="margin-top:20px;">';
echo '<a href="index.php?site=youth_league_rebuild">' . escapeOutput(getMessage('youth_league_rebuild_navlabel')) . '</a>';
echo ' · <a href="index.php?site=manage&amp;entity=youthmatch">' . escapeOutput(getMessage('entity_youthmatch')) . '</a>';
echo '</p>';

?>
