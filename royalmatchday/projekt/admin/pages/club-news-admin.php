<?php
/**
 * Admin: Vereinsnews moderieren.
 */
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('ClubNewsDataService')) {
	echo '<p>ClubNewsDataService nicht gefunden.</p>';
	return;
}

ClubNewsDataService::ensureSchema($db);

$flash = '';
$ws = WebSoccer::getInstance();
$csrf = $_SESSION['rmd_club_news_admin_csrf'] ??= bin2hex(random_bytes(24));

if (isset($_POST['cn_delete_news']) && empty($admin['r_demo'])) {
    if (!hash_equals($csrf,(string)($_POST['club_news_admin_csrf']??''))) throw new RuntimeException('Formular abgelaufen.');
	$nid = (int) ($_POST['news_id'] ?? 0);
	if ($nid > 0) {
		$row = ClubNewsDataService::getNewsByIdIncludingUnpublished($db, $nid);
		if ($row) {
			ClubNewsDataService::deleteNews($db, $ws, $nid);
			$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('club_news_admin_deleted')) . '</p>';
		}
	}
}

$cols = array(
	'N.id' => 'id',
	'N.title' => 'title',
	'N.created_at' => 'created_at',
	'N.published' => 'published',
	'N.verein_id' => 'verein_id',
	'V.name' => 'verein_name',
);
$from = 'club_news AS N INNER JOIN verein AS V ON V.id = N.verein_id';
$result = $db->querySelect($cols, $from, '1 ORDER BY N.created_at DESC', array(), 150);
$rows = array();
while ($row = $result->fetch_array()) {
	$rows[] = $row;
}
$result->free();

$ctx = rtrim((string) getConfig('context_root'), '/');
?>
<h1><?php echo escapeOutput(hasMessage('club-news-admin_navlabel') ? getMessage('club-news-admin_navlabel') : 'Vereinsnews'); ?></h1>
<p class="muted"><?php echo escapeOutput(getMessage('club_news_admin_intro')); ?></p>
<?php echo $flash; ?>
<?php if (!count($rows)) { ?>
	<p><?php echo escapeOutput(getMessage('club_news_admin_empty')); ?></p>
<?php } else { ?>
	<table class="table table-striped table-bordered">
		<thead>
			<tr>
				<th><?php echo escapeOutput(getMessage('club_news_admin_col_date')); ?></th>
				<th><?php echo escapeOutput(getMessage('club_news_admin_col_title')); ?></th>
				<th><?php echo escapeOutput(getMessage('club_news_admin_col_club')); ?></th>
				<th>Status</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rows as $r) {
			$url = $ctx . '/?page=club-news-details&id=' . (int) $r['id'];
			$ts = (int) $r['created_at'];
			?>
			<tr>
				<td><?php echo escapeOutput(date('d.m.Y H:i', $ts)); ?></td>
				<td><?php echo escapeOutput($r['title']); ?></td>
				<td><?php echo escapeOutput($r['verein_name']); ?></td>
				<td><?php echo (int)$r['published'] === 1 ? 'Veröffentlicht' : 'Entwurf'; ?></td>
				<td>
					<?php if ((int)$r['published'] === 1) { ?>
					<a class="btn btn-mini" href="<?php echo escapeOutput($url); ?>" target="_blank" rel="noopener"><?php echo escapeOutput(getMessage('club_news_admin_open')); ?></a>
					<?php } ?>
					<?php if (empty($admin['r_demo'])) { ?>
					<form method="post" style="display:inline;margin-left:6px;" onsubmit="return confirm('<?php echo escapeOutput(getMessage('club_news_delete_confirm')); ?>');">
						<input type="hidden" name="club_news_admin_csrf" value="<?php echo escapeOutput($csrf); ?>" /><input type="hidden" name="page" value="club-news-admin" />
						<input type="hidden" name="news_id" value="<?php echo (int) $r['id']; ?>" />
						<button type="submit" name="cn_delete_news" value="1" class="btn btn-mini btn-danger"><?php echo escapeOutput(getMessage('club_news_delete')); ?></button>
					</form>
					<?php } ?>
				</td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
<?php } ?>
