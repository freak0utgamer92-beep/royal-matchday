<?php
/**
 * Admin: Gemeldete Social-Feed-Kommentare.
 */
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('SocialFeedDataService')) {
	echo '<p>SocialFeedDataService nicht gefunden.</p>';
	return;
}

SocialFeedDataService::ensureSchema($db);

$flash = '';

if (isset($_POST['sf_dismiss']) && empty($admin['r_demo'])) {
	$rid = (int) ($_POST['report_id'] ?? 0);
	if ($rid > 0) {
		$db->queryUpdate(array('status' => '1'), 'social_feed_comment_report', 'id = %d', $rid);
		$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('social_feed_admin_dismiss_ok')) . '</p>';
	}
}

if (isset($_POST['sf_delete_comment']) && empty($admin['r_demo'])) {
	$cid = (int) ($_POST['comment_id'] ?? 0);
	if ($cid > 0) {
		try {
			SocialFeedDataService::purgeCommentById($db, $cid);
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('social_feed_deleted_comment')) . '</p>';
		} catch (Exception $e) {
			$flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
		}
	}
}

$cols = array(
	'R.id' => 'report_id',
	'R.comment_id' => 'comment_id',
	'R.reporter_user_id' => 'reporter_user_id',
	'R.created_at' => 'created_at',
	'C.text' => 'comment_text',
	'C.post_id' => 'post_id',
	'U.nick' => 'reporter_nick',
);
$from = 'social_feed_comment_report AS R INNER JOIN social_feed_comment AS C ON C.id = R.comment_id INNER JOIN `user` AS U ON U.id = R.reporter_user_id';
$where = 'R.status = %d ORDER BY R.created_at DESC';
$result = $db->querySelect($cols, $from, $where, 0, 200);
$rows = array();
while ($row = $result->fetch_array()) {
	$rows[] = $row;
}
$result->free();

$ctx = rtrim((string) getConfig('context_root'), '/');
?>
<h1><?php echo escapeOutput(hasMessage('social-feed-reports_navlabel') ? getMessage('social-feed-reports_navlabel') : 'Social Feed — Meldungen'); ?></h1>
<p class="muted"><?php echo escapeOutput(getMessage('social_feed_admin_reports_intro')); ?></p>
<?php echo $flash; ?>

<?php if (!count($rows)) { ?>
	<p><?php echo escapeOutput(getMessage('social_feed_admin_reports_empty')); ?></p>
<?php } else { ?>
	<table class="table table-striped table-bordered">
		<thead>
			<tr>
				<th><?php echo escapeOutput(getMessage('social_feed_admin_col_date')); ?></th>
				<th><?php echo escapeOutput(getMessage('social_feed_admin_col_comment')); ?></th>
				<th><?php echo escapeOutput(getMessage('social_feed_admin_col_reporter')); ?></th>
				<th><?php echo escapeOutput(getMessage('social_feed_admin_col_post')); ?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rows as $r) {
			$postUrl = $ctx . '/?page=social-feed&post=' . (int) $r['post_id'];
			$ts = (int) $r['created_at'];
			?>
			<tr>
				<td><?php echo escapeOutput(date('d.m.Y H:i', $ts)); ?></td>
				<td><?php echo nl2br(escapeOutput($r['comment_text'])); ?></td>
				<td><?php echo escapeOutput($r['reporter_nick']); ?> (ID <?php echo (int) $r['reporter_user_id']; ?>)</td>
				<td><a href="<?php echo escapeOutput($postUrl); ?>" target="_blank" rel="noopener"><?php echo escapeOutput(getMessage('social_feed_admin_open_thread')); ?></a></td>
				<td style="white-space:nowrap;">
					<form method="post" style="display:inline;" onsubmit="return confirm('<?php echo escapeOutput(getMessage('social_feed_delete_confirm_cmt')); ?>');">
						<input type="hidden" name="comment_id" value="<?php echo (int) $r['comment_id']; ?>" />
						<button type="submit" name="sf_delete_comment" value="1" class="btn btn-sm btn-danger"><?php echo escapeOutput(getMessage('social_feed_delete_comment')); ?></button>
					</form>
					<form method="post" style="display:inline;margin-left:6px;">
						<input type="hidden" name="report_id" value="<?php echo (int) $r['report_id']; ?>" />
						<button type="submit" name="sf_dismiss" value="1" class="btn btn-sm btn-secondary"><?php echo escapeOutput(getMessage('social_feed_admin_dismiss')); ?></button>
					</form>
				</td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
<?php } ?>
