<?php
echo '<h1>' . escapeOutput(getMessage('league_news_admin_navlabel')) . '</h1>';
echo '<p class="text-muted">Vereinfachte Maske: Liga, Kategorie, Titel und Kurztext. Der Beitrag wird direkt als Liga-News gespeichert.</p>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('LeagueNewsDataService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'LeagueNewsDataService nicht gefunden.', true);
	return;
}

LeagueNewsDataService::ensureSchema($db);

$categoryOptions = LeagueNewsDataService::getCategoryKeys();
$selectedLigaId = isset($_POST['liga_id']) ? (int) $_POST['liga_id'] : 0;
$selectedCategory = isset($_POST['category']) ? trim((string) $_POST['category']) : LeagueNewsDataService::CAT_SONDER;
$title = isset($_POST['title']) ? trim((string) $_POST['title']) : '';
$teaser = isset($_POST['teaser']) ? trim((string) $_POST['teaser']) : '';

if (isset($_POST['action']) && $_POST['action'] === 'add_league_news') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			if ($selectedLigaId < 1) {
				throw new Exception('Bitte eine Liga auswählen.');
			}
			if ($title === '') {
				throw new Exception('Bitte einen Titel angeben.');
			}
			if (!in_array($selectedCategory, $categoryOptions, true)) {
				$selectedCategory = LeagueNewsDataService::CAT_SONDER;
			}

			$authorUserId = max(1, (int) ($admin['id'] ?? 0));
			$blocks = array(
				array(
					'type' => LeagueNewsDataService::BLK_TEXT,
					'content' => array(
						'body' => ($teaser !== '' ? $teaser : 'Kurzer redaktioneller Hinweis zur Lage in der Liga.'),
					),
				),
			);
			LeagueNewsDataService::insertAutomatedNewsArticle(
				$db,
				$selectedLigaId,
				$title,
				$selectedCategory,
				$blocks,
				$authorUserId
			);
			echo createSuccessMessage(getMessage('alert_save_success'), 'Liga-News Beitrag wurde erstellt.', true);
			$title = '';
			$teaser = '';
		} catch (Throwable $e) {
			echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

$leagues = array();
$resL = $db->querySelect('id, land, name', 'liga', '1=1 ORDER BY land ASC, name ASC');
while ($l = $resL->fetch_array()) {
	$leagues[] = $l;
}
$resL->free();
if ($selectedLigaId < 1 && count($leagues)) {
	$selectedLigaId = (int) $leagues[0]['id'];
}
?>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="add_league_news" />

	<div class="control-group">
		<label class="control-label" for="liga_id"><strong>Liga</strong></label>
		<div class="controls">
			<select id="liga_id" name="liga_id" class="form-select">
				<?php foreach ($leagues as $lg): ?>
					<?php $lid = (int) $lg['id']; ?>
					<option value="<?php echo $lid; ?>"<?php echo ($lid === $selectedLigaId) ? ' selected' : ''; ?>>
						<?php echo escapeOutput(trim((string) ($lg['land'] ?? '')) . ' - ' . trim((string) ($lg['name'] ?? ''))); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="category"><strong>Kategorie</strong></label>
		<div class="controls">
			<select id="category" name="category" class="form-select">
				<?php foreach ($categoryOptions as $cat): ?>
					<option value="<?php echo escapeOutput($cat); ?>"<?php echo ($cat === $selectedCategory) ? ' selected' : ''; ?>>
						<?php echo escapeOutput($cat); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="title"><strong>Titel</strong></label>
		<div class="controls">
			<input type="text" id="title" name="title" class="form-control" maxlength="255" required value="<?php echo escapeOutput($title); ?>" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="teaser"><strong>Kurztext</strong></label>
		<div class="controls">
			<textarea id="teaser" name="teaser" class="form-control" rows="4" placeholder="Kurzer Teaser für den Beitrag..."><?php echo escapeOutput($teaser); ?></textarea>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Beitrag hinzufügen</button>
	</div>
</form>

<?php
$rows = array();
$sql = 'N.id, N.title, N.category, N.created_at, L.land, L.name AS league_name';
$from = 'league_news AS N INNER JOIN liga AS L ON L.id = N.liga_id';
$res = $db->querySelect($sql, $from, '1=1 ORDER BY N.id DESC', array(), 20);
while ($r = $res->fetch_array()) {
	$rows[] = $r;
}
$res->free();
?>

<h3>Letzte Liga-News</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>ID</th>
		<th>Liga</th>
		<th>Kategorie</th>
		<th>Titel</th>
		<th>Erstellt</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($rows as $r): ?>
		<tr>
			<td><?php echo (int) ($r['id'] ?? 0); ?></td>
			<td><?php echo escapeOutput(trim((string) ($r['land'] ?? '')) . ' - ' . trim((string) ($r['league_name'] ?? ''))); ?></td>
			<td><?php echo escapeOutput((string) ($r['category'] ?? '')); ?></td>
			<td><?php echo escapeOutput((string) ($r['title'] ?? '')); ?></td>
			<td><?php echo (int) ($r['created_at'] ?? 0); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
