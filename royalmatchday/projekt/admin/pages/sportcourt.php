<?php

$mainTitle = 'Sportgericht Verwaltung';
echo '<h1>' . escapeOutput($mainTitle) . '</h1>';

if (!$admin["r_admin"] && !$admin["r_demo"]) {
	throw new Exception(getMessage("error_access_denied"));
}

if (class_exists('SportCourtDataService')) {
	SportCourtDataService::ensureSchema($db);
}

$show = isset($_REQUEST['show']) ? trim((string) $_REQUEST['show']) : '';
$caseId = isset($_REQUEST['case_id']) ? (int) $_REQUEST['case_id'] : 0;
if (!empty($admin['r_admin'])) {
	echo '<p><a href="?site=rmd-team-reviews&amp;kind=court'.($caseId > 0 ? '&amp;record='.$caseId : '').'">Interne Beratung im TeamCenter</a></p>';
}
$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : '';
require_once BASE_FOLDER.'/classes/services/RmdCourtAppeals.class.php';

if ($action==='resolve_appeal' && $caseId>0) {
	if (empty($admin['r_admin']) || !empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
		http_response_code(403);
		return;
	}
	try {
		if (!RmdCourtAppeals::ready($db)) throw new DomainException('Bitte zuerst die Royal-Matchday-Migration 202612020009 ausführen.');
		RmdCourtAppeals::resolve($db,(int)($_POST['appeal_id']??0),$caseId,$acId,
			(string)($_POST['outcome']??''),(string)($_POST['ruling']??''));
		echo createSuccessMessage('Sportgericht','Einspruch bearbeitet.');
	} catch (DomainException $error) {
		echo createErrorMessage('Sportgericht',acEsc($error->getMessage()),true);
	}
}

if ($action === 'setstatus' && $caseId > 0) {
	$status = isset($_POST['status']) ? trim((string) $_POST['status']) : '';
	$oldRes = $db->querySelect('status', SportCourtDataService::T_CASE, 'id = %d', $caseId, 1);
	$oldRow = $oldRes->fetch_array();
	$oldRes->free();
	$oldStatus = strtolower(trim((string) ($oldRow['status'] ?? '')));
	SportCourtDataService::setCaseStatus($db, $caseId, $status);
	$newStatus = strtolower(trim($status));
	if ($newStatus === 'entscheidung' && $oldStatus !== 'entscheidung') {
		SportCourtDataService::pushFederationSocialForCase($db, $caseId, array());
	}
	echo createSuccessMessage(getMessage('alert_save_success'), '');
	$show = 'detail';
}

if ($action === 'update_case_text' && $caseId > 0) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	try {
		SportCourtDataService::updateCaseNarrative($db, $caseId,
			(string) ($_POST['case_subject'] ?? ''),
			(string) ($_POST['case_description'] ?? ''));
		echo createSuccessMessage(getMessage('alert_save_success'), getMessage('sportcourt_admin_case_text_saved'));
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
	$show = 'detail';
}

if ($action === 'push_social_feed' && $caseId > 0) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	SportCourtDataService::pushFederationSocialForCase($db, $caseId, array());
	echo createSuccessMessage(getMessage('alert_save_success'), getMessage('sportcourt_admin_push_feed_ok'));
	$show = 'detail';
}

if ($action === 'push_forum' && $caseId > 0) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	$forumBoardOverride = isset($_POST['forum_board_id']) ? (int) $_POST['forum_board_id'] : 0;
	$forumRes = SportCourtDataService::publishCaseToWoltLabForum($db, $caseId, $forumBoardOverride);
	if (is_array($forumRes) && !empty($forumRes['ok'])) {
		$forumHint = getMessage('sportcourt_admin_forum_ok');
		if (!empty($forumRes['url'])) {
			$forumHint .= ' ' . escapeOutput((string) $forumRes['url']);
		}
		echo createSuccessMessage(getMessage('alert_save_success'), $forumHint);
	} else {
		$forumErr = (is_array($forumRes) && isset($forumRes['error']) && strlen(trim((string) $forumRes['error'])))
			? trim((string) $forumRes['error'])
			: getMessage('sportcourt_admin_forum_failed');
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($forumErr), true);
	}
	$show = 'detail';
}

if ($action === 'sendcourtmsg' && $caseId > 0) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	$rec = isset($_POST['msg_recipient']) ? trim((string) $_POST['msg_recipient']) : '';
	$sub = isset($_POST['msg_subject']) ? trim((string) $_POST['msg_subject']) : '';
	$body = isset($_POST['msg_body']) ? trim((string) $_POST['msg_body']) : '';
	try {
		SportCourtDataService::sendAdminCourtMessage($db, $caseId, $rec, $sub, $body);
		echo createSuccessMessage(getMessage('alert_save_success'), getMessage('sportcourt_admin_msg_success'));
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
	}
	$show = 'detail';
}

if ($action === 'decide' && $caseId > 0) {
	if ($admin['r_demo']) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	$decisionText = isset($_POST['decision_text']) ? trim((string) $_POST['decision_text']) : '';
	$judgmentTemplateId = isset($_POST['judgment_template_id']) ? (int) $_POST['judgment_template_id'] : 0;
	if (!strlen($decisionText) && $judgmentTemplateId > 0) {
		$tr = $db->querySelect('body', 'sport_court_judgment_template', 'id = %d AND active = 1', $judgmentTemplateId, 1);
		$trow = $tr->fetch_array();
		$tr->free();
		if ($trow && strlen((string) ($trow['body'] ?? ''))) {
			$decisionText = trim((string) $trow['body']);
		}
	}
	$warn = isset($_POST['sanction_warning']) ? 1 : 0;
	$fine = isset($_POST['sanction_fine_eur']) ? (int) $_POST['sanction_fine_eur'] : 0;
	$points = isset($_POST['sanction_points']) ? (int) $_POST['sanction_points'] : 0;
	$blockDays = isset($_POST['sanction_transfer_block_days']) ? (int) $_POST['sanction_transfer_block_days'] : 0;
	$managerBanDays = isset($_POST['sanction_manager_ban_days']) ? (int) $_POST['sanction_manager_ban_days'] : 0;
	$competitionExclusion = isset($_POST['sanction_competition_exclusion']) ? 1 : 0;
	$playerRemoveId = isset($_POST['sanction_player_remove_id']) ? (int) $_POST['sanction_player_remove_id'] : 0;
	$transferAnnulOfferId = isset($_POST['sanction_transfer_annul_offer_id']) ? (int) $_POST['sanction_transfer_annul_offer_id'] : 0;
	$transferAnnulTransferIds = isset($_POST['sanction_transfer_annul_transfer_ids']) ? (array) $_POST['sanction_transfer_annul_transfer_ids'] : array();
	SportCourtDataService::applyDecisionAndSanctions($website, $db, array(
		'case_id' => $caseId,
		'admin_user_id' => (int) ($admin['id'] ?? 0),
		'decision_text' => $decisionText,
		'sanction_warning' => $warn,
		'sanction_fine_eur' => $fine,
		'sanction_points' => $points,
		'sanction_transfer_block_days' => $blockDays,
		'sanction_manager_ban_days' => $managerBanDays,
		'sanction_competition_exclusion' => $competitionExclusion,
		'sanction_player_remove_id' => $playerRemoveId,
		'sanction_transfer_annul_offer_id' => $transferAnnulOfferId,
		'sanction_transfer_annul_transfer_ids' => $transferAnnulTransferIds
	));
	echo createSuccessMessage(getMessage('alert_save_success'), '');
	$show = 'detail';
}

if ($action === 'manual_decide') {
	if ($admin['r_demo']) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	try {
		$accusedTeamId = isset($_POST['accused_team_id']) ? (int) $_POST['accused_team_id'] : 0;
		$complTeamId = isset($_POST['complainant_team_id']) ? (int) $_POST['complainant_team_id'] : 0;
		$federationId = isset($_POST['federation_id']) ? (int) $_POST['federation_id'] : 0;
		$leagueId = 0;
		if ($accusedTeamId > 0) {
			$lr = $db->querySelect('liga_id', 'verein', 'id = %d', $accusedTeamId, 1);
			$lrow = $lr->fetch_array();
			$lr->free();
			$leagueId = (int) ($lrow['liga_id'] ?? 0);
		}
		if ($federationId < 1 && $leagueId > 0) {
			$fr = $db->querySelect('federation_id', 'liga', 'id = %d', $leagueId, 1);
			$frow = $fr->fetch_array();
			$fr->free();
			$federationId = (int) ($frow['federation_id'] ?? 0);
		}
		$subject = trim((string) ($_POST['subject'] ?? 'Manuelles Urteil'));
		$description = trim((string) ($_POST['description'] ?? $subject));
		$incidentTs = getNowAsTimestamp();
		$complUserId = 0;
		$accUserId = 0;
		if ($complTeamId > 0) {
			$ur = $db->querySelect('user_id', 'verein', 'id = %d', $complTeamId, 1);
			$urow = $ur->fetch_array();
			$ur->free();
			$complUserId = (int) ($urow['user_id'] ?? 0);
		}
		if ($accusedTeamId > 0) {
			$ur = $db->querySelect('user_id', 'verein', 'id = %d', $accusedTeamId, 1);
			$urow = $ur->fetch_array();
			$ur->free();
			$accUserId = (int) ($urow['user_id'] ?? 0);
		}
		$newCaseId = SportCourtDataService::createComplaint($website, $db, array(
			'federation_id' => $federationId,
			'league_id' => $leagueId,
			'complainant_user_id' => $complUserId,
			'complainant_team_id' => $complTeamId,
			'accused_user_id' => $accUserId,
			'accused_team_id' => $accusedTeamId,
			'subject' => $subject,
			'description' => (strlen($description) ? $description : $subject),
			'evidence' => (string) ($_POST['evidence'] ?? ''),
			'incident_ts' => $incidentTs
		));
		SportCourtDataService::applyDecisionAndSanctions($website, $db, array(
			'case_id' => $newCaseId,
			'admin_user_id' => (int) ($admin['id'] ?? 0),
			'decision_text' => trim((string) ($_POST['decision_text'] ?? '')),
			'sanction_warning' => isset($_POST['sanction_warning']) ? 1 : 0,
			'sanction_fine_eur' => isset($_POST['sanction_fine_eur']) ? (int) $_POST['sanction_fine_eur'] : 0,
			'sanction_points' => isset($_POST['sanction_points']) ? (int) $_POST['sanction_points'] : 0,
			'sanction_transfer_block_days' => isset($_POST['sanction_transfer_block_days']) ? (int) $_POST['sanction_transfer_block_days'] : 0,
			'sanction_manager_ban_days' => isset($_POST['sanction_manager_ban_days']) ? (int) $_POST['sanction_manager_ban_days'] : 0,
			'sanction_competition_exclusion' => isset($_POST['sanction_competition_exclusion']) ? 1 : 0,
			'sanction_player_remove_id' => isset($_POST['sanction_player_remove_id']) ? (int) $_POST['sanction_player_remove_id'] : 0,
			'sanction_transfer_annul_transfer_ids' => isset($_POST['sanction_transfer_annul_transfer_ids']) ? (array) $_POST['sanction_transfer_annul_transfer_ids'] : array()
		));
		echo createSuccessMessage(getMessage('alert_save_success'), 'Urteil gespeichert. Neuer Fall #' . (int) $newCaseId);
		$show = 'detail';
		$caseId = (int) $newCaseId;
	} catch (Exception $e) {
		echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		$show = 'manual';
	}
}

if ($show === 'detail' && $caseId > 0) {
	$r = $db->querySelect('*', SportCourtDataService::T_CASE, 'id = %d', $caseId, 1);
	$case = $r->fetch_array();
	$r->free();
	if (!$case) {
		echo '<p class="alert alert-error">Fall nicht gefunden.</p>';
	} else {
		$stmts = SportCourtDataService::getStatementsByCaseId($db, $caseId);
		$decs = SportCourtDataService::getDecisionsByCaseId($db, $caseId);
		if (RmdCourtAppeals::ready($db)) {
			$appealRows = RmdSpotlightService::query($db,'SELECT A.*,U.nick FROM rmd_court_appeal A
				LEFT JOIN user U ON U.id=A.user_id WHERE A.case_id=? ORDER BY A.id DESC',[$caseId]);
			if ($appealRows) {
				echo '<section class="ac-settings-card"><h2>Vertrauliche Einsprüche</h2>';
				foreach ($appealRows as $appeal) {
					echo '<article><h3>'.acEsc($appeal['nick']??'#'.$appeal['user_id']).' · Urteil #'.(int)$appeal['decision_id'].'</h3>';
					echo '<p>'.nl2br(acEsc($appeal['reason'])).'</p>';
					if ($appeal['outcome']==='open' && empty($admin['r_demo'])) {
						echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;action=resolve_appeal&amp;case_id='.$caseId.'">'.acActionField($acCsrf)
							.'<input type="hidden" name="appeal_id" value="'.(int)$appeal['id'].'"><label>Entscheidung<select name="outcome">';
						foreach (RmdCourtAppeals::OUTCOMES as $key=>$label) echo '<option value="'.acEsc($key).'">'.acEsc($label).'</option>';
						echo '</select></label><label>Begründung<textarea name="ruling" minlength="10" maxlength="5000" required></textarea></label>'
							.'<button type="submit" class="btn btn-primary">Einspruch entscheiden</button></form>';
					} else {
						echo '<p>'.acEsc(RmdCourtAppeals::OUTCOMES[$appeal['outcome']]??'Eingegangen').' · '.acEsc($appeal['ruling']??'').'</p>';
					}
					echo '</article>';
				}
				echo '</section>';
			}
		}
		$accusedTeamId = (int) ($case['accused_team_id'] ?? 0);
		$templates = $db->querySelect('id,title,body', 'sport_court_judgment_template', "active = 1 AND locale = 'de' ORDER BY id DESC", array(), 200);
		$templateRows = array();
		while ($tr = $templates->fetch_array()) $templateRows[] = $tr;
		$templates->free();
		$playerRows = array();
		if ($accusedTeamId > 0) {
			$pres = $db->querySelect(
				'id,vorname,nachname,kunstname,position,status',
				'spieler',
				'verein_id = %d AND status = 1 ORDER BY marktwert DESC, w_staerke DESC, id DESC',
				$accusedTeamId,
				300
			);
			while ($pr = $pres->fetch_array()) $playerRows[] = $pr;
			$pres->free();
		}
		$transferRows = array();
		if ($accusedTeamId > 0 && @method_exists($db, 'querySelect')) {
			$tres = $db->querySelect(
				'id,spieler_id,seller_club_id,buyer_club_id,directtransfer_amount,datum',
				'transfer',
				'(seller_club_id = %d OR buyer_club_id = %d) ORDER BY id DESC',
				array($accusedTeamId, $accusedTeamId),
				300
			);
			while ($trf = $tres->fetch_array()) $transferRows[] = $trf;
			$tres->free();
		}
		$teamNames = array();
		$playerNames = array();
		if (count($transferRows)) {
			$teamIds = array();
			$playerIds = array();
			foreach ($transferRows as $or) {
				$teamIds[(int) ($or['seller_club_id'] ?? 0)] = true;
				$teamIds[(int) ($or['buyer_club_id'] ?? 0)] = true;
				$pid = (int) ($or['spieler_id'] ?? 0);
				if ($pid > 0) $playerIds[$pid] = true;
			}
			foreach (array_keys($teamIds) as $tid) {
				if ($tid < 1) continue;
				$tr = $db->querySelect('name', 'verein', 'id = %d', $tid, 1);
				$trow = $tr->fetch_array();
				$tr->free();
				$teamNames[$tid] = (string) ($trow['name'] ?? ('#' . $tid));
			}
			foreach (array_keys($playerIds) as $pid) {
				$pr = $db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', $pid, 1);
				$prow = $pr->fetch_array();
				$pr->free();
				$pseudo = (string) ($prow['kunstname'] ?? '');
				$full = trim((string) ($prow['vorname'] ?? '') . ' ' . (string) ($prow['nachname'] ?? ''));
				$playerNames[$pid] = strlen($pseudo) ? $pseudo : (strlen($full) ? $full : ('Spieler #' . $pid));
			}
		}
		echo '<h3>Fall #' . (int) $caseId . '</h3>';
		echo '<p><strong>Status:</strong> ' . escapeOutput((string) ($case['status'] ?? '')) . '</p>';
		echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $caseId . '&amp;action=setstatus" class="form-inline">';
		$currentStatus = strtolower(trim((string) ($case['status'] ?? 'eingegangen')));
		echo '<label>Status ändern: <select name="status">'
			. '<option value="eingegangen"' . ($currentStatus === 'eingegangen' ? ' selected' : '') . '>Eingegangen</option>'
			. '<option value="in_pruefung"' . ($currentStatus === 'in_pruefung' ? ' selected' : '') . '>In Prüfung</option>'
			. '<option value="stellungnahme"' . ($currentStatus === 'stellungnahme' ? ' selected' : '') . '>Stellungnahme läuft</option>'
			. '<option value="entscheidung"' . ($currentStatus === 'entscheidung' ? ' selected' : '') . '>Entscheidung gefallen</option>'
			. '<option value="abgelehnt"' . ($currentStatus === 'abgelehnt' ? ' selected' : '') . '>Abgelehnt</option>'
			. '</select></label> '
			. '<button class="btn btn-small" type="submit">Speichern</button></form>';
		echo '<p><strong>Betreff:</strong> ' . escapeOutput((string) ($case['subject'] ?? '')) . '</p>';
		echo '<p><strong>Beschreibung:</strong><br>' . nl2br(escapeOutput((string) ($case['description'] ?? ''))) . '</p>';
		echo '<h4>' . escapeOutput(getMessage('sportcourt_admin_edit_case_heading')) . '</h4>';
		echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $caseId . '&amp;action=update_case_text" class="form-horizontal" style="max-width:960px;margin-bottom:20px">';
		echo '<div class="control-group"><label>' . escapeOutput(getMessage('sportcourt_field_subject')) . '</label>';
		echo '<input class="input-xxlarge" type="text" name="case_subject" value="' . escapeOutput((string) ($case['subject'] ?? '')) . '" maxlength="180" /></div>';
		echo '<div class="control-group"><label>' . escapeOutput(getMessage('sportcourt_field_description')) . '</label>';
		echo '<textarea class="input-xxlarge" name="case_description" rows="14">' . escapeOutput((string) ($case['description'] ?? '')) . '</textarea></div>';
		echo '<button type="submit" class="btn btn-primary">' . escapeOutput(getMessage('button_save')) . '</button></form>';
		echo '<h4>' . escapeOutput(getMessage('sportcourt_admin_feed_heading')) . '</h4>';
		echo '<p class="muted"><small>' . escapeOutput(getMessage('sportcourt_admin_feed_hint')) . '</small></p>';
		echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $caseId . '&amp;action=push_social_feed" style="margin-bottom:22px">';
		echo '<button type="submit" class="btn">' . escapeOutput(getMessage('sportcourt_admin_push_feed_button')) . '</button></form>';
		$defaultForumBoard = (int) getConfig('woltlab_forum_board_id_sportcourt', 0);
		if ($defaultForumBoard < 1) {
			$defaultForumBoard = (int) getConfig('woltlab_forum_board_id', 0);
		}
		echo '<h4>' . escapeOutput(getMessage('sportcourt_admin_forum_heading')) . '</h4>';
		echo '<p class="muted"><small>' . escapeOutput(getMessage('sportcourt_admin_forum_hint')) . '</small></p>';
		echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $caseId . '&amp;action=push_forum" class="form-inline" style="margin-bottom:22px">';
		echo '<label>' . escapeOutput(getMessage('sportcourt_admin_forum_board_label')) . ' ';
		echo '<input type="number" name="forum_board_id" value="0" min="0" step="1" style="width:100px" title="' . escapeOutput(getMessage('sportcourt_admin_forum_board_label')) . '" /></label> ';
		if ($defaultForumBoard > 0) {
			echo '<span class="muted" style="margin-right:10px"><small>Standard: ' . (int) $defaultForumBoard . '</small></span> ';
		}
		echo '<button type="submit" class="btn">' . escapeOutput(getMessage('sportcourt_admin_forum_button')) . '</button></form>';
		$ev = (string) ($case['evidence'] ?? '');
		echo '<p><strong>Beweise:</strong><br>';
		if (strlen($ev) && (strpos($ev, 'uploads/') === 0 || strpos($ev, '/uploads/') !== false)) {
			echo '<a target="_blank" href="/' . ltrim($ev, '/') . '">' . escapeOutput($ev) . '</a>';
		} else {
			echo nl2br(escapeOutput($ev));
		}
		echo '</p>';

		$complUserId = (int) ($case['complainant_user_id'] ?? 0);
		$accUserId = (int) ($case['accused_user_id'] ?? 0);
		$complTeamId = (int) ($case['complainant_team_id'] ?? 0);
		$accTeamId = (int) ($case['accused_team_id'] ?? 0);
		$teamName = function ($tid) use ($db) {
			if ($tid < 1) {
				return '';
			}
			$tr = $db->querySelect('name', 'verein', 'id = %d', $tid, 1);
			$trow = $tr->fetch_array();
			$tr->free();
			return (string) ($trow['name'] ?? ('Verein #' . $tid));
		};
		$userInfo = function ($uid) use ($db) {
			if ($uid < 1) {
				return array('', '');
			}
			$ur = $db->querySelect('nick,email', 'user', 'id = %d', $uid, 1);
			$urow = $ur->fetch_array();
			$ur->free();
			if (!$urow) {
				return array('', '');
			}
			return array((string) ($urow['nick'] ?? ''), (string) ($urow['email'] ?? ''));
		};
		list($cnick, $cemail) = $userInfo($complUserId);
		list($anick, $aemail) = $userInfo($accUserId);
		$participantUserIds = array();
		if ($complUserId > 0) {
			$participantUserIds[$complUserId] = true;
		}
		if ($accUserId > 0) {
			$participantUserIds[$accUserId] = true;
		}
		$courtSenderLabel = trim((string) getMessage('sportcourt_sender_name'));
		$courtUserId = 0;
		if (strlen($courtSenderLabel)) {
			$cur = $db->querySelect('id', 'user', "nick = '%s'", $courtSenderLabel, 1);
			$curow = $cur->fetch_array();
			$cur->free();
			$courtUserId = (int) ($curow['id'] ?? 0);
		}
		echo '<h4>Beteiligte</h4><ul>';
		echo '<li><strong>Beschwerdeführer</strong>: User #' . (int) $complUserId;
		if (strlen($cnick)) {
			echo ' — ' . escapeOutput($cnick);
		}
		if (strlen($cemail)) {
			echo ' — ' . escapeOutput($cemail);
		}
		if ($complTeamId > 0) {
			echo ' — ' . escapeOutput($teamName($complTeamId)) . ' (Verein-ID ' . (int) $complTeamId . ')';
		}
		echo '</li>';
		echo '<li><strong>Beschuldigter Verein / Manager</strong>: User #' . (int) $accUserId;
		if (strlen($anick)) {
			echo ' — ' . escapeOutput($anick);
		}
		if (strlen($aemail)) {
			echo ' — ' . escapeOutput($aemail);
		}
		if ($accTeamId > 0) {
			echo ' — ' . escapeOutput($teamName($accTeamId)) . ' (Verein-ID ' . (int) $accTeamId . ')';
		}
		echo '</li></ul>';

		$postboxReplies = array();
		if (count($participantUserIds)) {
			$whereIn = implode(',', array_map('intval', array_keys($participantUserIds)));
			if ($courtUserId > 0) {
				$sqlReplies = 'SELECT id, datum, absender_id, IFNULL(absender_name, \'\') AS absender_name, betreff, nachricht'
					. ' FROM briefe'
					. ' WHERE empfaenger_id = ' . (int) $courtUserId
					. ' AND absender_id IN (' . $whereIn . ')'
					. ' ORDER BY datum ASC, id ASC';
			} else {
				// Fallback for installations without a dedicated "Sportgericht" user account.
				$sqlReplies = 'SELECT id, datum, absender_id, IFNULL(absender_name, \'\') AS absender_name, betreff, nachricht'
					. ' FROM briefe'
					. ' WHERE absender_id IN (' . $whereIn . ')'
					. ' AND typ = \'ausgang\''
					. ' AND (betreff LIKE \'%#' . (int) $caseId . '%\' OR nachricht LIKE \'%#' . (int) $caseId . '%\')'
					. ' ORDER BY datum ASC, id ASC';
			}
			$rr = $db->executeQuery($sqlReplies);
			while ($msg = $rr->fetch_array()) {
				$postboxReplies[] = $msg;
			}
			$rr->free();
		}
		echo '<p class="muted"><small>Direkt im Manager-Postfach („Briefe“) antworten: Nachricht erscheint mit Absender <strong>' . escapeOutput(getMessage('sportcourt_sender_name')) . '</strong>, nicht über das Nutzer-Sportgericht-Panel.</small></p>';
		echo '<h4>Antworten aus Manager-Postfach</h4>';
		if (!count($postboxReplies)) {
			echo '<p class="muted">Keine Postfach-Antworten gefunden.</p>';
		} else {
			echo '<ul>';
			foreach ($postboxReplies as $pm) {
				$senderId = (int) ($pm['absender_id'] ?? 0);
				list($snick,) = $userInfo($senderId);
				$senderLabel = strlen($snick) ? $snick : ('User #' . $senderId);
				$sub = trim((string) ($pm['betreff'] ?? ''));
				$body = trim((string) ($pm['nachricht'] ?? ''));
				echo '<li><small>'
					. date('d.m.Y H:i', (int) ($pm['datum'] ?? 0))
					. ' — ' . escapeOutput($senderLabel)
					. (strlen($sub) ? (' — <strong>' . escapeOutput($sub) . '</strong>') : '')
					. '<br>' . nl2br(escapeOutput($body))
					. '</small></li>';
			}
			echo '</ul>';
		}

		if (!$admin['r_demo']) {
			echo '<h4>Nachricht als Sportgericht (Postfach)</h4>';
			echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $caseId . '&amp;action=sendcourtmsg" class="form-horizontal">';
			echo '<div class="control-group"><label>Empfänger</label><select name="msg_recipient" class="input-xlarge">';
			echo '<option value="both">Beide Manager (falls getrennte User)</option>';
			echo '<option value="complainant">Nur Beschwerdeführer</option>';
			echo '<option value="accused">Nur Beschuldigter</option>';
			echo '</select></div>';
			echo '<div class="control-group"><label>Betreff</label><input type="text" name="msg_subject" class="input-xxlarge" maxlength="50" placeholder="max. 50 Zeichen (Datenbankfeld)"></div>';
			echo '<div class="control-group"><label>Text</label><textarea name="msg_body" class="input-xxlarge" rows="5" required></textarea></div>';
			echo '<div class="form-actions"><button class="btn btn-primary" type="submit">Ins Postfach senden</button></div>';
			echo '</form>';
		} else {
			echo '<p class="muted">Demo-Account: Versand deaktiviert.</p>';
		}

		echo '<h4>Stellungnahmen</h4>';
		if (!count($stmts)) {
			echo '<p class="muted">Keine Stellungnahmen.</p>';
		} else {
			echo '<ul>';
			foreach ($stmts as $s) {
				echo '<li><small>' . date('d.m.Y H:i', (int) ($s['created_at'] ?? 0)) . ' — ' . escapeOutput((string) ($s['author_team_name'] ?? '')) . ': ' . escapeOutput((string) ($s['statement'] ?? '')) . '</small></li>';
			}
			echo '</ul>';
		}

		echo '<h4>Entscheidung treffen</h4>';
		echo '<p class="muted">Urteilstext und Begründung tragen Sie frei ein (erscheint in den Urteilen). Die Checkboxen und Beträge steuern nur die <strong>automatischen Spielwirkungen</strong> (Konto, Punkte, Sperren). Textvorlagen sind optional.</p>';
		echo '<form method="post" action="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $caseId . '&amp;action=decide">';
		if (count($templateRows)) {
			echo '<details style="margin-bottom:12px;"><summary>Textvorlagen (optional)</summary>';
			echo '<div class="control-group"><label>Urteilstext-Vorlage</label><select id="judgment-template-select" name="judgment_template_id" class="input-xxlarge"><option value="">— Vorlage wählen —</option>';
			foreach ($templateRows as $tpl) {
				echo '<option value="' . (int) $tpl['id'] . '" data-body="' . escapeOutput((string) ($tpl['body'] ?? '')) . '">' . escapeOutput((string) ($tpl['title'] ?? 'Vorlage')) . '</option>';
			}
			echo '</select></div>';
			echo '<p class="muted"><small>Beim Auswählen wird der Text in das Feld unten übernommen; Sie können ihn danach beliebig anpassen.</small></p>';
			echo '</details>';
		}
		echo '<div class="control-group"><label>Urteilstext / Begründung (Pflicht)</label><textarea name="decision_text" class="input-xxlarge" rows="8" required placeholder="Vollständigen Urteilstext hier eintragen …"></textarea></div>';
		echo '<div class="control-group"><label><input type="checkbox" name="sanction_warning" value="1"> Verwarnung</label></div>';
		echo '<div class="control-group"><label>Geldstrafe (EUR)</label><input type="number" name="sanction_fine_eur" value="0"></div>';
		echo '<div class="control-group"><label>Punkteabzug</label><input type="number" name="sanction_points" value="0"></div>';
		echo '<div class="control-group"><label>Transfersperre (Tage)</label><input type="number" name="sanction_transfer_block_days" value="0"></div>';
		echo '<div class="control-group"><label>Managersperre (Tage)</label><input type="number" name="sanction_manager_ban_days" value="0"></div>';
		echo '<div class="control-group"><label><input type="checkbox" name="sanction_competition_exclusion" value="1"> Wettbewerbsausschluss</label></div>';
		echo '<div class="control-group"><label>Spielerentzug</label><select name="sanction_player_remove_id" class="input-xxlarge"><option value="0">— kein Spielerentzug —</option>';
		foreach ($playerRows as $pr) {
			$pid = (int) ($pr['id'] ?? 0);
			$pname = strlen((string) ($pr['kunstname'] ?? '')) ? (string) $pr['kunstname'] : trim((string) ($pr['vorname'] ?? '') . ' ' . (string) ($pr['nachname'] ?? ''));
			$ppos = (string) ($pr['position'] ?? '');
			echo '<option value="' . $pid . '">#' . $pid . ' - ' . escapeOutput($pname . (strlen($ppos) ? (' (' . $ppos . ')') : '')) . '</option>';
		}
		echo '</select></div>';
		echo '<div class="control-group"><label>Transferannullierung (Mehrfachauswahl)</label><select name="sanction_transfer_annul_transfer_ids[]" class="input-xxlarge" multiple size="6">';
		foreach ($transferRows as $or) {
			$oid = (int) ($or['id'] ?? 0);
			$pid = (int) ($or['spieler_id'] ?? 0);
			$senderId = (int) ($or['seller_club_id'] ?? 0);
			$receiverId = (int) ($or['buyer_club_id'] ?? 0);
			$amount = (int) ($or['directtransfer_amount'] ?? 0);
			$senderName = isset($teamNames[$senderId]) ? $teamNames[$senderId] : ('#' . $senderId);
			$receiverName = isset($teamNames[$receiverId]) ? $teamNames[$receiverId] : ('#' . $receiverId);
			$playerName = isset($playerNames[$pid]) ? $playerNames[$pid] : ('Spieler #' . $pid);
			echo '<option value="' . $oid . '">#' . $oid . ' - ' . escapeOutput($playerName . ' | ' . $senderName . ' -> ' . $receiverName . ' | ' . number_format($amount, 0, ',', '.') . ' EUR') . '</option>';
		}
		echo '</select><small class="muted">Strg/Shift für Mehrfachauswahl. Das System versucht Spieler und Zahlungsfluss rückgängig zu machen.</small></div>';
		echo '<div class="form-actions"><button class="btn btn-primary" type="submit">Entscheidung speichern & Sanktionen anwenden</button></div>';
		echo '</form>';
		if (count($templateRows)) {
			echo "<script>
			(function(){
				var sel = document.getElementById('judgment-template-select');
				if (!sel) return;
				sel.addEventListener('change', function() {
					var o = sel.options[sel.selectedIndex];
					var body = o ? (o.getAttribute('data-body') || '') : '';
					var ta = document.querySelector('textarea[name=\"decision_text\"]');
					if (ta && body.length) ta.value = body;
				});
			})();
			</script>";
		}
		echo '<h4>Entscheidungen</h4>';
		if (!count($decs)) {
			echo '<p class="muted">Noch keine Entscheidung gespeichert.</p>';
		} else {
			foreach ($decs as $d) {
				echo '<div class="well">';
				echo '<p><strong>Datum:</strong> ' . date('d.m.Y H:i', (int) ($d['created_at'] ?? 0)) . '</p>';
				echo '<p><strong>Begruendung:</strong><br>' . nl2br(escapeOutput((string) ($d['decision_text'] ?? ''))) . '</p>';
				$parts = array();
				if ((int) ($d['sanction_warning'] ?? 0) === 1) $parts[] = 'Verwarnung';
				if ((int) ($d['sanction_fine_eur'] ?? 0) > 0) $parts[] = 'Geldstrafe ' . (int) $d['sanction_fine_eur'] . ' EUR';
				if ((int) ($d['sanction_points'] ?? 0) > 0) $parts[] = 'Punkteabzug ' . (int) $d['sanction_points'];
				if ((int) ($d['sanction_transfer_block_days'] ?? 0) > 0) $parts[] = 'Transfersperre ' . (int) $d['sanction_transfer_block_days'] . ' Tage';
					if ((int) ($d['sanction_manager_ban_days'] ?? 0) > 0) $parts[] = 'Managersperre ' . (int) $d['sanction_manager_ban_days'] . ' Tage';
					if ((int) ($d['sanction_competition_exclusion'] ?? 0) === 1) $parts[] = 'Wettbewerbsausschluss';
					if ((int) ($d['sanction_player_remove_id'] ?? 0) > 0) $parts[] = 'Spielerentzug (ID ' . (int) $d['sanction_player_remove_id'] . ')';
					if ((int) ($d['sanction_transfer_annul_offer_id'] ?? 0) > 0) $parts[] = 'Transferannullierung (Angebot ' . (int) $d['sanction_transfer_annul_offer_id'] . ')';
					$annulTransferIdsStr = trim((string) ($d['sanction_transfer_annul_transfer_ids'] ?? ''));
					if (strlen($annulTransferIdsStr)) $parts[] = 'Transfer-Rueckabwicklung [' . $annulTransferIdsStr . ']';
				echo '<p><strong>Maßnahmen:</strong> ' . escapeOutput(count($parts) ? implode(', ', $parts) : 'keine') . '</p>';
				echo '</div>';
			}
		}

		echo '<p>&raquo; <a href="?site=sportcourt">Zurück</a></p>';
	}
	return;
}

if ($show === 'manual') {
	$gameCurrency = function_exists('getConfig') ? trim((string) getConfig('game_currency')) : 'EUR';
	if ($gameCurrency === '') {
		$gameCurrency = 'EUR';
	}

	$teams = array();
	$tres = $db->querySelect('id,name,liga_id,user_id', 'verein', 'status = 1 ORDER BY name ASC', array(), 3000);
	while ($tr = $tres->fetch_array()) {
		$teams[] = $tr;
	}
	$tres->free();
	$federations = array();
	$fres = $db->querySelect('id,name', 'federation', '1=1 ORDER BY name ASC', array(), 300);
	while ($fr = $fres->fetch_array()) {
		$federations[] = $fr;
	}
	$fres->free();
	$selectedAccused = isset($_REQUEST['accused_team_id']) ? (int) $_REQUEST['accused_team_id'] : 0;
	$recentTransfers = array();
	$teamIdToName = array();
	$playerIdToName = array();
	if ($selectedAccused > 0) {
		$rr = $db->querySelect(
			'id,spieler_id,seller_club_id,buyer_club_id,directtransfer_amount,datum',
			'transfer',
			'(seller_club_id = %d OR buyer_club_id = %d) ORDER BY id DESC',
			array($selectedAccused, $selectedAccused),
			400
		);
		while ($row = $rr->fetch_array()) {
			$recentTransfers[] = $row;
		}
		$rr->free();

		$needTeamIds = array();
		$needPlayerIds = array();
		foreach ($recentTransfers as $r) {
			$needTeamIds[(int) ($r['seller_club_id'] ?? 0)] = true;
			$needTeamIds[(int) ($r['buyer_club_id'] ?? 0)] = true;
			$needPlayerIds[(int) ($r['spieler_id'] ?? 0)] = true;
		}
		foreach (array_keys($needTeamIds) as $tid) {
			if ($tid < 1) {
				continue;
			}
			$tr = $db->querySelect('name', 'verein', 'id = %d', $tid, 1);
			$trow = $tr->fetch_array();
			$tr->free();
			$teamIdToName[$tid] = (string) ($trow['name'] ?? ('Verein #' . $tid));
		}
		foreach (array_keys($needPlayerIds) as $pid) {
			if ($pid < 1) {
				continue;
			}
			$pr = $db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', $pid, 1);
			$prow = $pr->fetch_array();
			$pr->free();
			$pseudo = (string) ($prow['kunstname'] ?? '');
			$full = trim((string) ($prow['vorname'] ?? '') . ' ' . (string) ($prow['nachname'] ?? ''));
			$playerIdToName[$pid] = strlen($pseudo) ? $pseudo : (strlen($full) ? $full : ('Spieler #' . $pid));
		}
	}

	$accusedTeamLabel = '';
	if ($selectedAccused > 0) {
		foreach ($teams as $tm) {
			if ((int) ($tm['id'] ?? 0) === $selectedAccused) {
				$accusedTeamLabel = (string) ($tm['name'] ?? ('Verein #' . $selectedAccused));
				break;
			}
		}
		if ($accusedTeamLabel === '') {
			$accusedTeamLabel = 'Verein #' . $selectedAccused;
		}
	}

	echo '<style>
.sportcourt-manual .control-group{margin-bottom:14px;}
.sportcourt-manual .control-group>label{display:block;font-weight:600;margin-bottom:6px;}
.sportcourt-manual textarea.input-xxlarge,.sportcourt-manual input[type=text].input-xxlarge,.sportcourt-manual select.input-xxlarge{width:100%;max-width:920px;box-sizing:border-box;}
.sportcourt-manual select.sportcourt-transfer-multi{width:100%;max-width:920px;min-height:240px;font-size:13px;line-height:1.35;}
.sportcourt-manual .sanctions-grid{display:flex;flex-wrap:wrap;gap:14px 28px;align-items:flex-end;margin-bottom:8px;}
.sportcourt-manual .sanctions-grid .control-group{margin-bottom:0;}
.sportcourt-manual .sanctions-grid input[type=number]{width:110px;}
.sportcourt-manual .sportcourt-step-well{margin-bottom:22px;padding:16px;background:#f8f9fa;border:1px solid #e3e3e3;border-radius:4px;max-width:960px;}
</style>';

	echo '<div class="sportcourt-manual">';
	echo '<h3>Manuelles Urteil erstellen</h3>';
	echo '<p class="muted">Eigenständige Erfassung ohne bestehenden Fall. Die Transferliste bezieht sich auf den gewählten <strong>beschuldigten Verein</strong> (Käufer oder Verkäufer in der Transfer-Historie).</p>';

	// Schritt 1: GET — erst nach Auswahl werden Transfers geladen (sonst bleibt die Multiselect-Liste leer).
	echo '<div class="sportcourt-step-well">';
	echo '<h4 style="margin-top:0;">Schritt 1: Beschuldigten Verein wählen</h4>';
	echo '<p class="muted" style="margin-bottom:10px;">Nach der Auswahl lädt diese Seite neu und zeigt die letzten Transfers dieses Vereins für die Annullierung.</p>';
	echo '<form method="get" action="index.php" class="form-inline">';
	echo '<input type="hidden" name="site" value="sportcourt">';
	echo '<input type="hidden" name="show" value="manual">';
	echo '<select name="accused_team_id" class="input-xxlarge" title="Verein wählen" onchange="if(this.form){this.form.submit();}">';
	echo '<option value="0">— Verein wählen (Transfers laden) —</option>';
	foreach ($teams as $tm) {
		$tid = (int) ($tm['id'] ?? 0);
		if ($tid < 1) {
			continue;
		}
		echo '<option value="' . $tid . '"' . ($selectedAccused === $tid ? ' selected' : '') . '>' . escapeOutput((string) ($tm['name'] ?? ('#' . $tid))) . '</option>';
	}
	echo '</select> ';
	echo '<noscript><button type="submit" class="btn">Transfers laden</button></noscript>';
	echo '</form>';
	if ($selectedAccused > 0) {
		echo '<p style="margin-top:12px;margin-bottom:0;"><strong>Aktueller beschuldigter Verein:</strong> ' . escapeOutput($accusedTeamLabel)
			. ' &nbsp; <a class="btn btn-small" href="index.php?site=sportcourt&amp;show=manual">Andere Auswahl</a></p>';
	}
	echo '</div>';

	if ($selectedAccused < 1) {
		echo '<div class="alert alert-info" style="max-width:920px;">Bitte oben einen Verein auswählen. Ohne Auswahl können keine Transfers angezeigt und kein Urteil mit Transfer-Rückabwicklung erstellt werden.</div>';
		echo '</div>';
		return;
	}

	echo '<h4>Schritt 2: Urteil &amp; Sanktionen</h4>';
	echo '<form method="post" action="?site=sportcourt&amp;show=manual&amp;action=manual_decide" class="form-horizontal">';
	echo '<input type="hidden" name="accused_team_id" value="' . (int) $selectedAccused . '">';

	echo '<div class="control-group"><label>Verband</label><select name="federation_id" class="input-xxlarge"><option value="0">— automatisch über Liga des Beschuldigten —</option>';
	foreach ($federations as $fed) {
		echo '<option value="' . (int) $fed['id'] . '">' . escapeOutput((string) ($fed['name'] ?? 'Verband')) . '</option>';
	}
	echo '</select></div>';

	echo '<div class="control-group"><label>Beschuldigter Verein</label>';
	echo '<p class="muted" style="margin:0 0 8px 0;">Festgelegt in Schritt 1: <strong>' . escapeOutput($accusedTeamLabel) . '</strong> (ID ' . (int) $selectedAccused . ')</p>';
	echo '</div>';

	echo '<div class="control-group"><label>Beschwerdeführer Verein (optional)</label><select name="complainant_team_id" class="input-xxlarge">';
	echo '<option value="0">— optional —</option>';
	foreach ($teams as $tm) {
		$tid = (int) ($tm['id'] ?? 0);
		echo '<option value="' . $tid . '">' . escapeOutput((string) ($tm['name'] ?? ('#' . $tid))) . '</option>';
	}
	echo '</select></div>';

	echo '<div class="control-group"><label>Betreff</label><input type="text" name="subject" class="input-xxlarge" maxlength="180" required></div>';
	echo '<div class="control-group"><label>Beschreibung</label><textarea name="description" class="input-xxlarge" rows="4" placeholder="Sachverhalt"></textarea></div>';
	echo '<div class="control-group"><label>Beweis / Notiz</label><textarea name="evidence" class="input-xxlarge" rows="3" placeholder="Nachweise, interne Notizen"></textarea></div>';

	echo '<hr style="max-width:920px;">';
	echo '<div class="control-group"><label>Urteilstext / Begründung (Pflicht)</label><textarea name="decision_text" class="input-xxlarge" rows="10" required placeholder="Text des Urteils"></textarea></div>';

	echo '<fieldset style="max-width:920px;border:1px solid #ddd;padding:14px 16px;margin:16px 0;"><legend style="width:auto;margin-bottom:0;padding:0 8px;border:0;">Sanktionen</legend>';
	echo '<div class="control-group"><label><input type="checkbox" name="sanction_warning" value="1"> Verwarnung</label></div>';
	echo '<div class="control-group"><label><input type="checkbox" name="sanction_competition_exclusion" value="1"> Wettbewerbsausschluss</label></div>';
	echo '<div class="sanctions-grid">';
	echo '<div class="control-group"><label>Geldstrafe (' . escapeOutput($gameCurrency) . ')</label><input type="number" name="sanction_fine_eur" value="0" min="0"></div>';
	echo '<div class="control-group"><label>Punkteabzug</label><input type="number" name="sanction_points" value="0"></div>';
	echo '<div class="control-group"><label>Transfersperre (Tage)</label><input type="number" name="sanction_transfer_block_days" value="0" min="0"></div>';
	echo '<div class="control-group"><label>Managersperre (Tage)</label><input type="number" name="sanction_manager_ban_days" value="0" min="0"></div>';
	echo '</div>';
	echo '</fieldset>';

	echo '<div class="control-group"><label>Transferannullierung (abgeschlossene Transfers, Mehrfachauswahl mit Strg/Klick)</label>';
	if (!count($recentTransfers)) {
		echo '<p class="muted">Keine Einträge in der Tabelle <code>transfer</code> gefunden, bei denen dieser Verein Käufer oder Verkäufer ist.</p>';
		echo '<select name="sanction_transfer_annul_transfer_ids[]" class="sportcourt-transfer-multi" multiple disabled><option>(keine Daten)</option></select>';
	} else {
		echo '<p class="muted">' . (int) count($recentTransfers) . ' Einträge geladen (neueste zuerst). Halten Sie <kbd>Strg</kbd> gedrückt, um mehrere Zeilen zu markieren.</p>';
		echo '<select name="sanction_transfer_annul_transfer_ids[]" class="sportcourt-transfer-multi" multiple size="12">';
		foreach ($recentTransfers as $trf) {
			$xferId = (int) ($trf['id'] ?? 0);
			$pid = (int) ($trf['spieler_id'] ?? 0);
			$sid = (int) ($trf['seller_club_id'] ?? 0);
			$bid = (int) ($trf['buyer_club_id'] ?? 0);
			$amount = (int) ($trf['directtransfer_amount'] ?? 0);
			$ts = (int) ($trf['datum'] ?? 0);
			$playerName = isset($playerIdToName[$pid]) ? (string) $playerIdToName[$pid] : ('Spieler #' . $pid);
			$sellerName = $sid > 0 && isset($teamIdToName[$sid]) ? (string) $teamIdToName[$sid] : ($sid > 0 ? ('#' . $sid) : '—');
			$buyerName = $bid > 0 && isset($teamIdToName[$bid]) ? (string) $teamIdToName[$bid] : ($bid > 0 ? ('#' . $bid) : '—');
			$dateStr = $ts > 0 ? date('d.m.Y H:i', $ts) : '—';
			$label = '#' . $xferId . ' | ' . $dateStr . ' | ' . $playerName . ' | ' . $sellerName . ' → ' . $buyerName . ' | ' . number_format($amount, 0, ',', ' ') . ' ' . $gameCurrency;
			echo '<option value="' . $xferId . '">' . escapeOutput($label) . '</option>';
		}
		echo '</select>';
	}
	echo '</div>';

	echo '<div class="form-actions"><button class="btn btn-primary" type="submit">Urteil speichern &amp; Sanktionen anwenden</button> ';
	echo '<a class="btn" href="?site=sportcourt">Zurück zur Übersicht</a></div>';
	echo '</form>';
	echo '</div>';
	return;
}

// Overview
$manualUrl = '?site=sportcourt&amp;show=manual';
echo '<p><a class="btn btn-primary" href="' . $manualUrl . '">Eigenes Urteil erstellen</a></p>';
$res = $db->querySelect('*', SportCourtDataService::T_CASE, '1=1 ORDER BY id DESC', array(), 200);
echo '<table class="table table-striped">';
echo '<thead><tr><th>#</th><th>Datum</th><th>Status</th><th>Betreff</th><th>Aktion</th></tr></thead><tbody>';
while ($row = $res->fetch_array()) {
	$id = (int) ($row['id'] ?? 0);
	echo '<tr>';
	echo '<td>' . $id . '</td>';
	echo '<td>' . date('d.m.Y H:i', (int) ($row['filed_ts'] ?? 0)) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['status'] ?? '')) . '</td>';
	echo '<td>' . escapeOutput((string) ($row['subject'] ?? '')) . '</td>';
	echo '<td><a class="btn btn-small" href="?site=sportcourt&amp;show=detail&amp;case_id=' . $id . '">Öffnen</a></td>';
	echo '</tr>';
}
$res->free();
echo '</tbody></table>';

?>

