<?php
/**
 * Admin: Gemeldete Home-Shoutbox Nachrichten.
 */
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('HomeShoutboxService')) {
	echo '<p>HomeShoutboxService nicht gefunden.</p>';
	return;
}

HomeShoutboxService::ensureSchema($db);

$flash = '';

// Dismiss single report row
if (isset($_POST['hs_dismiss']) && empty($admin['r_demo'])) {
	$rid = (int) ($_POST['report_id'] ?? 0);
	if ($rid > 0) {
		$db->queryDelete(HomeShoutboxService::REPORT_TABLE, 'id = %d', $rid);
		$flash = '<p class="alert alert-success">Meldung entfernt.</p>';
	}
}

// Delete message (and all reports for it)
if (isset($_POST['hs_delete_message']) && empty($admin['r_demo'])) {
	$mid = (int) ($_POST['message_id'] ?? 0);
	if ($mid > 0) {
		$db->queryDelete(HomeShoutboxService::TABLE, 'id = %d', $mid);
		$db->queryDelete(HomeShoutboxService::REPORT_TABLE, 'message_id = %d', $mid);
		$flash = '<p class="alert alert-success">Nachricht gelöscht.</p>';
	}
}

// Mute / Unmute author
if (isset($_POST['hs_mute']) && empty($admin['r_demo'])) {
	$uid = (int) ($_POST['author_user_id'] ?? 0);
	$mins = (int) ($_POST['mins'] ?? 10);
	$mins = max(1, min(1440, $mins));
	if ($uid > 0) {
		$now = (int) getNowAsTimestamp();
		HomeShoutboxService::muteUser($db, $uid, $now + ($mins * 60), 'admin', (int) $admin['id'], $now);
		$flash = '<p class="alert alert-success">User gemutet (' . $mins . ' Minuten).</p>';
	}
}
if (isset($_POST['hs_unmute']) && empty($admin['r_demo'])) {
	$uid = (int) ($_POST['author_user_id'] ?? 0);
	if ($uid > 0) {
		HomeShoutboxService::unmuteUser($db, $uid);
		$flash = '<p class="alert alert-success">Mute entfernt.</p>';
	}
}

$cols = array(
	'R.id' => 'report_id',
	'R.message_id' => 'message_id',
	'R.channel' => 'channel',
	'R.reporter_user_id' => 'reporter_user_id',
	'R.created_at' => 'report_created_at',
	'M.user_id' => 'author_user_id',
	'M.message' => 'message_text',
	'M.created_at' => 'message_created_at',
	'U.nick' => 'reporter_nick',
	'A.nick' => 'author_nick',
);
$from = HomeShoutboxService::REPORT_TABLE . ' AS R'
	. ' INNER JOIN ' . HomeShoutboxService::TABLE . ' AS M ON M.id = R.message_id'
	. ' INNER JOIN `user` AS U ON U.id = R.reporter_user_id'
	. ' INNER JOIN `user` AS A ON A.id = M.user_id';
$where = '1=1 ORDER BY R.created_at DESC';
$result = $db->querySelect($cols, $from, $where, array(), 200);
$rows = array();
while ($row = $result->fetch_array()) {
	$rows[] = $row;
}
$result->free();

?>
<h1>Home Shoutbox — Meldungen</h1>
<p class="muted">Gemeldete Nachrichten aus der Startseiten-Shoutbox. Aktionen: löschen, mute/unmute, Meldung entfernen.</p>
<?php echo $flash; ?>

<?php if (!count($rows)) { ?>
	<p>Keine Meldungen vorhanden.</p>
<?php } else { ?>
	<table class="table table-striped table-bordered">
		<thead>
			<tr>
				<th>Datum</th>
				<th>Kanal</th>
				<th>Nachricht</th>
				<th>Autor</th>
				<th>Gemeldet von</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rows as $r) {
			$ts = (int) $r['report_created_at'];
			?>
			<tr>
				<td><?php echo escapeOutput(date('d.m.Y H:i', $ts)); ?></td>
				<td><?php echo escapeOutput($r['channel']); ?></td>
				<td><?php echo nl2br(escapeOutput($r['message_text'])); ?></td>
				<td><?php echo escapeOutput($r['author_nick']); ?> (ID <?php echo (int) $r['author_user_id']; ?>)</td>
				<td><?php echo escapeOutput($r['reporter_nick']); ?> (ID <?php echo (int) $r['reporter_user_id']; ?>)</td>
				<td style="white-space:nowrap;">
					<form method="post" style="display:inline;" onsubmit="return confirm('Nachricht wirklich löschen?');">
						<input type="hidden" name="message_id" value="<?php echo (int) $r['message_id']; ?>" />
						<button type="submit" name="hs_delete_message" value="1" class="btn btn-sm btn-danger">Löschen</button>
					</form>
					<form method="post" style="display:inline;margin-left:6px;">
						<input type="hidden" name="author_user_id" value="<?php echo (int) $r['author_user_id']; ?>" />
						<input type="number" name="mins" value="10" min="1" max="1440" style="width:72px;margin:0 6px 0 0;" />
						<button type="submit" name="hs_mute" value="1" class="btn btn-sm btn-warning">Mute</button>
					</form>
					<form method="post" style="display:inline;margin-left:6px;">
						<input type="hidden" name="author_user_id" value="<?php echo (int) $r['author_user_id']; ?>" />
						<button type="submit" name="hs_unmute" value="1" class="btn btn-sm">Unmute</button>
					</form>
					<form method="post" style="display:inline;margin-left:6px;">
						<input type="hidden" name="report_id" value="<?php echo (int) $r['report_id']; ?>" />
						<button type="submit" name="hs_dismiss" value="1" class="btn btn-sm">Dismiss</button>
					</form>
				</td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
<?php } ?>

