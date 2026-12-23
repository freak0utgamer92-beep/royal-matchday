<?php
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('CompetitionAutoNewsService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'CompetitionAutoNewsService nicht gefunden.', true);
	return;
}

CompetitionAutoNewsService::ensureSchema($db);

// Admin bootstrap exposes the runtime as $website. Keep one validated instance
// for both the manual run and the overview so this page also works in isolation.
$autoNewsWebSoccer = (isset($website) && $website instanceof WebSoccer)
	? $website
	: WebSoccer::getInstance();

$flash = '';
if (isset($_POST['action']) && (string) $_POST['action'] === 'run_comp_auto_news_now') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			CompetitionAutoNewsService::processAutoGeneration($autoNewsWebSoccer, $db);
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Fällige Vor- und Nachberichte wurden jetzt geprüft und nachgeholt.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['action']) && (string) $_POST['action'] === 'save_comp_auto_news_cfg') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$scope = isset($_POST['scope']) ? (string) $_POST['scope'] : '';
			$scopeId = isset($_POST['scope_id']) ? (int) $_POST['scope_id'] : 0;
			$scopeKey = isset($_POST['scope_key']) ? (string) $_POST['scope_key'] : '';
			$payload = array(
				'enabled' => isset($_POST['enabled']) ? 1 : 0,
				'preview_hours_before' => isset($_POST['preview_hours_before']) ? (int) $_POST['preview_hours_before'] : 24,
				'review_delay_minutes' => isset($_POST['review_delay_minutes']) ? (int) $_POST['review_delay_minutes'] : 10,
				'forum_enabled' => isset($_POST['forum_enabled']) ? 1 : 0,
				'forum_board_preview_id' => isset($_POST['forum_board_preview_id']) ? (int) $_POST['forum_board_preview_id'] : 0,
				'forum_board_review_id' => isset($_POST['forum_board_review_id']) ? (int) $_POST['forum_board_review_id'] : 0,
				'forum_thread_mode' => isset($_POST['forum_thread_mode']) ? (string) $_POST['forum_thread_mode'] : CompetitionAutoNewsService::FORUM_THREAD_MODE_COMBINED,
			);
			CompetitionAutoNewsService::saveConfigForScope($db, $scope, $scopeId, $scopeKey, $payload);
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Einstellungen gespeichert.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}
if (isset($_POST['action']) && (string) $_POST['action'] === 'save_comp_auto_news_cfg_all') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$cfgRows = isset($_POST['cfg']) && is_array($_POST['cfg']) ? $_POST['cfg'] : array();
			$saved = 0;
			foreach ($cfgRows as $cfgId => $row) {
				if (!is_array($row)) {
					continue;
				}
				$scope = isset($row['scope']) ? (string) $row['scope'] : '';
				$scopeId = isset($row['scope_id']) ? (int) $row['scope_id'] : 0;
				$scopeKey = isset($row['scope_key']) ? (string) $row['scope_key'] : '';
				if ($scope === '') {
					continue;
				}
				$payload = array(
					'enabled' => isset($row['enabled']) ? 1 : 0,
					'preview_hours_before' => isset($row['preview_hours_before']) ? (int) $row['preview_hours_before'] : 24,
					'review_delay_minutes' => isset($row['review_delay_minutes']) ? (int) $row['review_delay_minutes'] : 10,
					'forum_enabled' => isset($row['forum_enabled']) ? 1 : 0,
					'forum_board_preview_id' => isset($row['forum_board_preview_id']) ? (int) $row['forum_board_preview_id'] : 0,
					'forum_board_review_id' => isset($row['forum_board_review_id']) ? (int) $row['forum_board_review_id'] : 0,
					'forum_thread_mode' => isset($row['forum_thread_mode']) ? (string) $row['forum_thread_mode'] : CompetitionAutoNewsService::FORUM_THREAD_MODE_COMBINED,
				);
				foreach (['preview_reminder_hours','preview_second_hours','preview_last_hours','review_second_hours','review_last_hours'] as $setting) if (isset($row[$setting])) $payload[$setting]=(int)$row[$setting];
                CompetitionAutoNewsService::saveConfigForScope($db, $scope, $scopeId, $scopeKey, $payload);
                $saved++;
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Alle Einstellungen gespeichert (' . (int) $saved . ' Eintraege).', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

if (isset($_POST['action']) && (string) $_POST['action'] === 'apply_comp_auto_news_forum_defaults') {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			$overview = CompetitionAutoNewsService::getAdminOverview($autoNewsWebSoccer, $db);
			$updated = 0;
			foreach (array('leagues' => 'league', 'cups' => 'cup') as $listKey => $scope) {
				foreach ((array) ($overview[$listKey] ?? array()) as $row) {
					$name = ($scope === 'league') ? (string) ($row['name'] ?? '') : (string) ($row['pokalname'] ?? '');
					$leagueId=(int)($scope==='league'?($row['id']??0):0);
					$boardId = CompetitionAutoNewsService::suggestedForumBoardId($db,$scope,$leagueId,$name);
					$reviewBoard = CompetitionAutoNewsService::suggestedForumBoardId($db,$scope,$leagueId,$name,true);
					if ($boardId < 1 || $reviewBoard < 1) continue;
					$cfg = (array) ($row['cfg'] ?? array());
					CompetitionAutoNewsService::saveConfigForScope($db, $scope, (int) ($scope === 'league' ? ($row['id'] ?? 0) : 0), $scope === 'cup' ? $name : '', array(
						'enabled' => (int) ($cfg['enabled'] ?? 1),
						'preview_hours_before' => (int) ($cfg['preview_hours_before'] ?? 24),
						'review_delay_minutes' => (int) ($cfg['review_delay_minutes'] ?? 10),
						'forum_enabled' => 1,
						'forum_board_preview_id' => $boardId,
						'forum_board_review_id' => $reviewBoard,
						'forum_thread_mode' => CompetitionAutoNewsService::FORUM_THREAD_MODE_SEPARATE,
					));
					$updated++;
				}
			}
			$flash = createSuccessMessage(getMessage('alert_save_success'), $updated . ' Wettbewerbe wurden den RMD-Foren zugeordnet.', true);
		} catch (Throwable $e) {
			$flash = createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

$enableForumTest=RmdForumStructure::ready($db) && !empty($admin['r_admin']) && empty($admin['r_demo']);
if (($_POST['action']??'')==='test_comp_auto_news_forum') {
    try {
        if (!$enableForumTest || !AdminCenterWorkspace::actionConfirmed($_SESSION['admincenter_csrf']??'')) throw new DomainException('Der Forumstest ist für diese Anfrage nicht freigegeben.');
        $author=(int)(RmdSpotlightService::query($db,'SELECT user_id FROM rmd_ingame_admin WHERE admin_id=? AND enabled=1 LIMIT 1',[(int)$admin['id']])[0]['user_id']??0);
        $forumScenario=is_string($_POST['report_scenario']??null)?$_POST['report_scenario']:'opening';
        $forumScenario=isset(MatchdayReportDemo::SCENARIOS[$forumScenario])?$forumScenario:'opening';
        $pair=CompetitionAutoNewsService::buildForumTestReportPair($autoNewsWebSoccer,$db,'league',0,'',$forumScenario);
        $ids=RmdForumStructure::publishDemo($db,$author,$forumScenario,$pair);
        $flash=createSuccessMessage(getMessage('alert_save_success'),'Fiktiver Vorbericht #'.$ids['preview'].' und Nachbericht #'.$ids['review'].' im geschützten RMD-Testforum vorhanden.',true);
    } catch (Throwable $error) {
        $flash=createErrorMessage(getMessage('alert_error_title'),escapeOutput($error->getMessage()),true);
    }
}

echo '<h1>' . escapeOutput(getMessage('competition_auto_news_admin_navlabel')) . '</h1>';
echo '<p><a class="btn btn-secondary" href="?site=competition-auto-news-admin&amp;report_tab=preview#rmd-matchday-test">Testbericht erstellen</a> <a class="btn btn-secondary" href="?site=competition-auto-news-admin">Einstellungen</a></p>';
if (($_GET['report_tab']??'')==='preview') {
    echo $flash;
    if ($enableForumTest) {
        foreach (RmdSpotlightService::query($db,"SELECT id,title FROM forum_thread WHERE rmd_demo_key IS NOT NULL ORDER BY id") as $record) {
            echo '<p><a href="../?page=home#forum-topic='.(int)$record['id'].'">'.acEsc($record['title']).'</a></p>';
        }
    }
    require BASE_FOLDER.'/admin/includes/matchday-report-preview.php';
    return;
}
$data = CompetitionAutoNewsService::getAdminOverview($autoNewsWebSoccer, $db);
$leagues = isset($data['leagues']) && is_array($data['leagues']) ? $data['leagues'] : array();
$cups = isset($data['cups']) && is_array($data['cups']) ? $data['cups'] : array();

echo '<p class="text-muted">Automatische Ersatzberichte, wenn zur eingestellten Frist noch kein Spieltagsbericht veröffentlicht wurde. Vorbericht spätestens 24 Stunden vor Anstoß. Nachbericht ohne Ligaleiter fünf Minuten nach Abschluss, mit Ligaleiter innerhalb von zwölf Stunden.</p>';
echo '<p class="text-muted">Vorberichte und Nachberichte erscheinen als eigene Themen in den zugeordneten RMD-Wettbewerbsforen.</p>';
echo $flash;
if (RmdMatchdayTask::ready($db)) {
    echo '<h3>Berichtsaufträge</h3><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Wettbewerb</th><th>Runde</th><th>Bericht</th><th>Zuständigkeit</th><th>Frist</th><th>Status</th><th>Links</th></tr></thead><tbody>';
    foreach(RmdSpotlightService::query($db,"SELECT T.*,L.name competition,U.nick,M.channel,N.editorial_origin FROM competition_auto_news_log T LEFT JOIN liga L ON L.id=T.scope_id LEFT JOIN user U ON U.id=T.editor_user_id LEFT JOIN home_shoutbox_message M ON M.id=T.chat_message_id LEFT JOIN league_news N ON N.id=CAST(SUBSTRING(T.news_ref,8) AS UNSIGNED) WHERE T.deadline>0 ORDER BY (T.news_ref<>'' AND T.forum_thread_id>0),T.deadline DESC LIMIT 300") as $task) {
        $news=(int)substr($task['news_ref'],7);$thread=(int)$task['forum_thread_id'];
        $status=$news?($thread?'Veröffentlicht ('.($task['editorial_origin']==='automated'?'automatisch':'manuell').')':'Forum ausstehend'):($task['decision']==='auto'?'Automatik beauftragt':($task['draft_news_id']?'Entwurf vorhanden':'Entscheidung ausstehend'));
        if (!$news && (int)$task['deadline']<time()) $status.=' · Überfällig';
        echo '<tr><td>'.acEsc($task['competition']?:$task['scope_key']).'</td><td>'.acEsc($task['round_key']).'</td><td>'.($task['kind']==='review'?'Nachbericht':'Vorbericht').'</td><td>'.acEsc($task['nick']?:'System').'</td><td>'.date('d.m.Y H:i',(int)$task['deadline']).'</td><td>'.acEsc($status).($task['last_error']?' · '.acEsc($task['last_error']):'').'</td><td>';
        if ($task['chat_message_id']) echo '<a href="../?page=home#chat-channel='.rawurlencode($task['channel']??'').'&amp;chat-message='.(int)$task['chat_message_id'].'">Chat</a> ';
        if ($news) echo '<a href="../?page=league-news-details&amp;id='.$news.'">News</a> ';
        elseif ($task['draft_news_id']) echo '<a href="../?page=league-news-edit&amp;newsid='.(int)$task['draft_news_id'].'">Entwurf</a> ';
        if ($thread) echo '<a href="../?page=home#forum-topic='.$thread.'">Forum</a>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
?>

<form method="post" style="margin-bottom:16px;display:inline-block;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="run_comp_auto_news_now" />
	<button type="submit" class="btn btn-info">Fällige Berichte jetzt nachholen</button>
	<span class="text-muted">Prüft auch bereits beendete Pokalfinals sofort.</span>
</form>

<form method="post" style="margin:0 0 16px 8px;display:inline-block;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="apply_comp_auto_news_forum_defaults" />
	<button type="submit" class="btn btn-warning">RMD-Forumzuordnung übernehmen</button>
	<span class="text-muted">Aktiviert separate Vor- und Nachberichtsthemen für die zugeordneten Wettbewerbe.</span>
</form>

<form method="post">
<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
<input type="hidden" name="action" value="save_comp_auto_news_cfg_all" />
<p><button type="submit" class="btn btn-success">Alle speichern</button></p>

<h3>Ligen</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>Liga</th>
		<th>Ligaleiter</th>
		<th>Aktiv</th>
		<th>Vorbericht (h vorher)</th>
		<th>Nachbericht (min)</th><th>Erinnerungen (Std.)</th>
		<th>Forum aktiv</th>
		<th>Board Vorbericht</th>
		<th>Board Nachbericht</th>
		<th>Thread-Modus</th>
		<th>Aktion</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($leagues as $row): ?>
		<?php
		$cfg = isset($row['cfg']) && is_array($row['cfg']) ? $row['cfg'] : array();
		$cfgId = (int) ($cfg['id'] ?? 0);
		$isLeader = (int) ($row['has_league_leader'] ?? 0) === 1;
		?>
		<tr>
				<td><?php echo escapeOutput((string) ($row['name'] ?? '')); ?></td>
				<td><?php echo $isLeader ? '<span class="text-warning">ja (manuell)</span>' : '<span class="text-success">nein</span>'; ?></td>
				<td><input type="checkbox" name="cfg[<?php echo $cfgId; ?>][enabled]" value="1" <?php echo ((int) ($cfg['enabled'] ?? 1) === 1) ? 'checked' : ''; ?> /></td>
				<td>24</td>
				<td>5 / 12 Std.</td>
                <td><?php if (RmdMatchdayTask::ready($db)) foreach (['preview_reminder_hours'=>['Erste Vorbericht',48],'preview_second_hours'=>['Erinnerung Vorbericht',30],'preview_last_hours'=>['Letzte Vorbericht',26],'review_second_hours'=>['Erinnerung Nachbericht',6],'review_last_hours'=>['Letzte Nachbericht',10]] as $setting=>[$label,$default]): ?><label style="display:block;font-size:.85em"><?php echo acEsc($label); ?> <input type="number" min="1" max="168" name="cfg[<?php echo $cfgId; ?>][<?php echo acEsc($setting); ?>]" value="<?php echo (int)($cfg[$setting]??$default); ?>" style="width:65px"></label><?php endforeach; ?></td>
				<td>Ja</td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_preview_id]" readonly min="0" value="<?php echo (int) ($cfg['forum_board_preview_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_review_id]" readonly min="0" value="<?php echo (int) ($cfg['forum_board_review_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td>Separate Themen</td>
				<td>
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope]" value="league" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_id]" value="<?php echo (int) ($row['id'] ?? 0); ?>" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_key]" value="" />
				</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h3>Pokale / Internationale Wettbewerbe</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>Wettbewerb</th>
		<th>Aktiv</th>
		<th>Vorbericht (h vorher)</th>
		<th>Nachbericht (min)</th><th>Erinnerungen (Std.)</th>
		<th>Forum aktiv</th>
		<th>Board Vorbericht</th>
		<th>Board Nachbericht</th>
		<th>Thread-Modus</th>
		<th>Aktion</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($cups as $row): ?>
		<?php
		$cfg = isset($row['cfg']) && is_array($row['cfg']) ? $row['cfg'] : array();
		$cfgId = (int) ($cfg['id'] ?? 0);
		?>
		<tr>
				<td><?php echo escapeOutput((string) ($row['pokalname'] ?? '')); ?></td>
				<td><input type="checkbox" name="cfg[<?php echo $cfgId; ?>][enabled]" value="1" <?php echo ((int) ($cfg['enabled'] ?? 1) === 1) ? 'checked' : ''; ?> /></td>
				<td>24</td>
				<td>5 / 12 Std.</td>
                <td><?php if (RmdMatchdayTask::ready($db)) foreach (['preview_reminder_hours'=>['Erste Vorbericht',48],'preview_second_hours'=>['Erinnerung Vorbericht',30],'preview_last_hours'=>['Letzte Vorbericht',26],'review_second_hours'=>['Erinnerung Nachbericht',6],'review_last_hours'=>['Letzte Nachbericht',10]] as $setting=>[$label,$default]): ?><label style="display:block;font-size:.85em"><?php echo acEsc($label); ?> <input type="number" min="1" max="168" name="cfg[<?php echo $cfgId; ?>][<?php echo acEsc($setting); ?>]" value="<?php echo (int)($cfg[$setting]??$default); ?>" style="width:65px"></label><?php endforeach; ?></td>
				<td>Ja</td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_preview_id]" readonly min="0" value="<?php echo (int) ($cfg['forum_board_preview_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td><input type="number" name="cfg[<?php echo $cfgId; ?>][forum_board_review_id]" readonly min="0" value="<?php echo (int) ($cfg['forum_board_review_id'] ?? 0); ?>" style="width:110px;" /></td>
				<td>Separate Themen</td>
				<td>
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope]" value="cup" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_id]" value="0" />
					<input type="hidden" name="cfg[<?php echo $cfgId; ?>][scope_key]" value="<?php echo escapeOutput((string) ($row['pokalname'] ?? '')); ?>" />
				</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<p><button type="submit" class="btn btn-success">Alle speichern</button></p>
</form>

