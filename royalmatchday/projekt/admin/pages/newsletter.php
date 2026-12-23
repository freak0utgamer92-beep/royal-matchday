<?php

$mainTitle = 'Newsletter';
echo '<h1>' . escapeOutput($mainTitle) . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	throw new Exception(getMessage('error_access_denied'));
}

if (!class_exists('EmailHelper')) {
	throw new Exception('EmailHelper nicht verfügbar.');
}

$action = isset($_REQUEST['action']) ? trim((string) $_REQUEST['action']) : '';

if ($action === 'send_test') {
	if ($admin['r_demo']) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}
	$recipient = trim((string) ($_POST['test_recipient'] ?? ''));
	$subject = trim((string) ($_POST['subject'] ?? ''));
	$body = trim((string) ($_POST['body'] ?? ''));
	if (!strlen($recipient) || !strlen($subject) || !strlen($body)) {
		echo createErrorMessage(getMessage('alert_error_title'), 'Bitte Empfänger, Betreff und Inhalt angeben.', true);
	} else {
		try {
			EmailHelper::sendSystemEmail($website, $recipient, $subject, $body);
			echo createSuccessMessage(getMessage('alert_save_success'), 'Testmail wurde versendet.');
		} catch (Exception $e) {
			echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

if ($action === 'send_batch') {
	if ($admin['r_demo']) {
		throw new Exception(getMessage('validationerror_no_changes_as_demo'));
	}
	$subject = trim((string) ($_POST['subject'] ?? ''));
	$body = trim((string) ($_POST['body'] ?? ''));
	$offset = max(0, (int) ($_POST['offset'] ?? 0));
	$batchSize = (int) ($_POST['batch_size'] ?? 100);
	$batchSize = max(10, min(500, $batchSize));
	if (!strlen($subject) || !strlen($body)) {
		echo createErrorMessage(getMessage('alert_error_title'), 'Bitte Betreff und Inhalt angeben.', true);
	} else {
		$sql = "SELECT id, nick, email FROM `user`
				WHERE email IS NOT NULL AND TRIM(email) <> ''
				ORDER BY id ASC
				LIMIT " . (int) $offset . ", " . (int) $batchSize;
		$res = $db->connection->query($sql);
		$rows = array();
		if ($res) {
			while ($r = $res->fetch_assoc()) {
				$rows[] = $r;
			}
			$res->free();
		}

		$sent = 0;
		$failed = 0;
		foreach ($rows as $u) {
			$recipient = trim((string) ($u['email'] ?? ''));
			if (!strlen($recipient)) {
				continue;
			}
			try {
				EmailHelper::sendSystemEmail($website, $recipient, $subject, $body);
				$sent++;
			} catch (Exception $e) {
				$failed++;
			}
		}

		echo createSuccessMessage(
			getMessage('alert_save_success'),
			'Batch verarbeitet. Erfolgreich: ' . (int) $sent . ', fehlgeschlagen: ' . (int) $failed . '.'
		);

		$nextOffset = $offset + count($rows);
		$nextUrl = '?site=newsletter&offset=' . (int) $nextOffset
			. '&batch_size=' . (int) $batchSize
			. '&subject=' . urlencode($subject)
			. '&body=' . urlencode($body);
		if (count($rows) >= $batchSize) {
			echo '<p><a class="btn btn-primary" href="' . $nextUrl . '">Nächsten Batch senden</a></p>';
		} else {
			echo '<p><strong>Fertig:</strong> Keine weiteren Empfänger im nächsten Batch.</p>';
		}
	}
}

$prefillOffset = max(0, (int) ($_REQUEST['offset'] ?? 0));
$prefillBatch = (int) ($_REQUEST['batch_size'] ?? 100);
$prefillBatch = max(10, min(500, $prefillBatch));
$prefillSubject = (string) ($_REQUEST['subject'] ?? '');
$prefillBody = (string) ($_REQUEST['body'] ?? '');

$countRes = $db->connection->query("SELECT COUNT(*) AS c FROM `user` WHERE email IS NOT NULL AND TRIM(email) <> ''");
$totalRecipients = 0;
if ($countRes) {
	$row = $countRes->fetch_assoc();
	$totalRecipients = (int) ($row['c'] ?? 0);
	$countRes->free();
}

echo '<p class="muted">Sende Rundmails an alle registrierten User mit hinterlegter E-Mail-Adresse.</p>';
echo '<p><strong>Empfänger gesamt (mit E-Mail):</strong> ' . (int) $totalRecipients . '</p>';
echo '<div class="alert alert-info">Empfehlung: Immer erst Testmail senden, dann in Batches versenden.</div>';

echo '<h3>Testmail</h3>';
echo '<form method="post" action="?site=newsletter&action=send_test" class="form-horizontal">';
echo '<div class="control-group"><label>Test-Empfänger</label><input type="email" name="test_recipient" class="input-xxlarge" required></div>';
echo '<div class="control-group"><label>Betreff</label><input type="text" name="subject" maxlength="180" class="input-xxlarge" value="' . escapeOutput($prefillSubject) . '" required></div>';
echo '<div class="control-group"><label>Inhalt</label><textarea name="body" rows="8" class="input-xxlarge" required>' . escapeOutput($prefillBody) . '</textarea></div>';
echo '<div class="form-actions"><button type="submit" class="btn btn-primary">Testmail senden</button></div>';
echo '</form>';

echo '<h3>Newsletter (Batch)</h3>';
echo '<form method="post" action="?site=newsletter&action=send_batch" class="form-horizontal">';
echo '<div class="control-group"><label>Start-Offset</label><input type="number" name="offset" class="input-small" value="' . (int) $prefillOffset . '" min="0"></div>';
echo '<div class="control-group"><label>Batch-Größe</label><input type="number" name="batch_size" class="input-small" value="' . (int) $prefillBatch . '" min="10" max="500"></div>';
echo '<div class="control-group"><label>Betreff</label><input type="text" name="subject" maxlength="180" class="input-xxlarge" value="' . escapeOutput($prefillSubject) . '" required></div>';
echo '<div class="control-group"><label>Inhalt</label><textarea name="body" rows="10" class="input-xxlarge" required>' . escapeOutput($prefillBody) . '</textarea></div>';
echo '<div class="form-actions"><button type="submit" class="btn btn-danger">Batch jetzt senden</button></div>';
echo '</form>';

