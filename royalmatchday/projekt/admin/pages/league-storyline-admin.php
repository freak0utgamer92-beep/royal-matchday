<?php
echo '<h1>' . escapeOutput(getMessage('league_storyline_admin_navlabel')) . '</h1>';
echo '<p class="text-muted">Vereinfachte Maske: Kategorie, Titel und Kurztext. Eintrag gilt fuer alle Ligen (Saison/Spieltag automatisch).</p>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (!class_exists('LeagueCentralNewsService')) {
	echo createErrorMessage(getMessage('alert_error_title'), 'LeagueCentralNewsService nicht gefunden.', true);
	return;
}

LeagueCentralNewsService::ensureSchema($db);

$eventOptions = array(
	'titelkampf' => 'Titelkampf',
	'spieltag_zusammenfassung' => 'Spieltag-Zusammenfassung',
	'krise' => 'Krise',
	'trainer_unter_druck' => 'Trainer unter Druck',
	'ueberraschungsteam' => 'Ueberraschungsteam',
	'spieler_im_fokus' => 'Spieler im Fokus',
);
$selectedEvent = isset($_POST['event_key']) ? trim((string) $_POST['event_key']) : 'krise';
$title = isset($_POST['title']) ? trim((string) $_POST['title']) : '';
$excerpt = isset($_POST['excerpt']) ? trim((string) $_POST['excerpt']) : '';
$poolKey = isset($_POST['pool_key']) ? trim((string) $_POST['pool_key']) : 'titel';
$copySource = isset($_POST['copy_source']) ? trim((string) $_POST['copy_source']) : '';
$bgPools = array(
	'titel' => array('prefix' => 'titel_custom_', 'label' => 'Storyline: Titelrennen'),
	'umbruch' => array('prefix' => 'umbruch_custom_', 'label' => 'Storyline: Liga im Umbruch'),
	'abstieg' => array('prefix' => 'abstieg_custom_', 'label' => 'Storyline: Abstieg/Keller'),
	'golden' => array('prefix' => 'golden_custom_', 'label' => 'Storyline: Golden Generation'),
	'news_titel' => array('prefix' => 'news_titel_', 'label' => 'News-Thema: Titelrennen'),
	'news_derby' => array('prefix' => 'news_derby_', 'label' => 'News-Thema: Derby / Duell'),
	'news_krise' => array('prefix' => 'news_krise_', 'label' => 'News-Thema: Krise'),
	'news_trainer' => array('prefix' => 'news_trainer_', 'label' => 'News-Thema: Trainer & Druck'),
	'news_ueberraschung' => array('prefix' => 'news_ueberraschung_', 'label' => 'News-Thema: Ueberraschungsteam'),
	'news_spieler' => array('prefix' => 'news_spieler_', 'label' => 'News-Thema: Spieler im Fokus'),
	'news_all' => array('prefix' => 'news_all_', 'label' => 'News-Thema: Allgemein (Fallback)'),
);
$storylineImgDir = BASE_FOLDER . '/img/storylines';

$existingImages = array();
if (is_dir($storylineImgDir)) {
	$list = @scandir($storylineImgDir);
	if (is_array($list)) {
		foreach ($list as $fn) {
			if ($fn === '.' || $fn === '..') {
				continue;
			}
			$full = $storylineImgDir . '/' . $fn;
			if (!is_file($full)) {
				continue;
			}
			if (!preg_match('/\.(png|jpg|jpeg|webp)$/i', $fn)) {
				continue;
			}
			$existingImages[] = $fn;
		}
		sort($existingImages);
	}
}
$poolCounts = array();
foreach ($bgPools as $k => $pool) {
	$prefix = (string) ($pool['prefix'] ?? '');
	$cnt = 0;
	if ($prefix !== '' && is_dir($storylineImgDir)) {
		$list = @scandir($storylineImgDir);
		if (is_array($list)) {
			$rx = '/^' . preg_quote($prefix, '/') . '[0-9]+\.(png|jpg|jpeg|webp)$/i';
			foreach ($list as $fn) {
				if (preg_match($rx, (string) $fn)) {
					$cnt++;
				}
			}
		}
	}
	$poolCounts[$k] = $cnt;
}

if (isset($_POST['action']) && $_POST['action'] === 'upload_bg_pool') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			if (!isset($bgPools[$poolKey])) {
				throw new Exception('Ungueltige Kategorie.');
			}
			if (!is_dir($storylineImgDir)) {
				@mkdir($storylineImgDir, 0775, true);
			}
			$prefix = (string) $bgPools[$poolKey]['prefix'];
			$didWrite = false;
			$nextIdx = 1;
			$all = @scandir($storylineImgDir);
			if (is_array($all)) {
				$maxIdx = 0;
				$rx = '/^' . preg_quote($prefix, '/') . '([0-9]+)\.(png|jpg|jpeg|webp)$/i';
				foreach ($all as $fn) {
					if (preg_match($rx, (string) $fn, $m)) {
						$maxIdx = max($maxIdx, (int) $m[1]);
					}
				}
				$nextIdx = $maxIdx + 1;
			}

			if (isset($_FILES['bg_file']) && is_array($_FILES['bg_file']) && (int) ($_FILES['bg_file']['error'] ?? 1) === 0) {
				$tmp = (string) ($_FILES['bg_file']['tmp_name'] ?? '');
				$name = (string) ($_FILES['bg_file']['name'] ?? '');
				if ($tmp === '' || !is_uploaded_file($tmp)) {
					throw new Exception('Upload nicht gültig.');
				}
				if (!preg_match('/\.(png|jpg|jpeg|webp)$/i', $name)) {
					throw new Exception('Nur PNG/JPG/WEBP erlaubt.');
				}
				$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
				if ($ext === 'jpeg') {
					$ext = 'jpg';
				}
				$dest = $storylineImgDir . '/' . $prefix . $nextIdx . '.' . $ext;
				if (@move_uploaded_file($tmp, $dest) === false) {
					throw new Exception('Bild konnte nicht gespeichert werden.');
				}
				$didWrite = true;
			} elseif ($copySource !== '') {
				$src = basename($copySource);
				$srcPath = $storylineImgDir . '/' . $src;
				if (!is_file($srcPath)) {
					throw new Exception('Quellbild nicht gefunden.');
				}
				$ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
				if (!in_array($ext, array('png', 'jpg', 'webp'), true)) {
					$ext = 'png';
				}
				$dest = $storylineImgDir . '/' . $prefix . $nextIdx . '.' . $ext;
				if (@copy($srcPath, $dest) === false) {
					throw new Exception('Bild konnte nicht in die Kategorie kopiert werden.');
				}
				$didWrite = true;
			}

			if (!$didWrite) {
				throw new Exception('Bitte Datei hochladen oder ein vorhandenes Bild auswählen.');
			}
			echo createSuccessMessage(getMessage('alert_save_success'), 'Neues Background-Bild zur Kategorie hinzugefuegt: ' . $bgPools[$poolKey]['label'], true);
		} catch (Throwable $e) {
			echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

$pickSeasonForLeague = function($ligaId) use ($db) {
	$ligaId = (int) $ligaId;
	if ($ligaId < 1) {
		return 0;
	}
	$r = $db->querySelect('id', 'saison', 'liga_id = %d ORDER BY beendet ASC, id DESC', $ligaId, 1);
	$row = $r ? $r->fetch_array() : null;
	if ($r) { $r->free(); }
	return (int) ($row['id'] ?? 0);
};

$pickCurrentMatchday = function($ligaId, $seasonId) use ($db) {
	$ligaId = (int) $ligaId;
	$seasonId = (int) $seasonId;
	if ($ligaId < 1 || $seasonId < 1) {
		return 1;
	}
	$r = $db->querySelect(
		'MAX(spieltag) AS md',
		'spiel',
		"liga_id = %d AND saison_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'",
		array($ligaId, $seasonId),
		1
	);
	$row = $r ? $r->fetch_array() : null;
	if ($r) { $r->free(); }
	return max(1, (int) ($row['md'] ?? 1));
};

if (isset($_POST['action']) && $_POST['action'] === 'add_storyline') {
	if ($admin['r_demo']) {
		echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		try {
			if (!isset($eventOptions[$selectedEvent])) {
				throw new Exception('Ungültige Kategorie.');
			}
			if ($title === '' || $excerpt === '') {
				throw new Exception('Bitte Titel und Kurztext ausfüllen.');
			}
			$now = (int) getNowAsTimestamp();
			$tt = $db->connection->real_escape_string(substr($title, 0, 255));
			$xx = $db->connection->real_escape_string($excerpt);
			$ev = $db->connection->real_escape_string($selectedEvent);
			$allLeagues = array();
			$resAll = $db->querySelect('id', 'liga', '1=1 ORDER BY id ASC');
			while ($lr = $resAll->fetch_array()) {
				$allLeagues[] = (int) ($lr['id'] ?? 0);
			}
			$resAll->free();
			$saved = 0;
			foreach ($allLeagues as $lid) {
				if ($lid < 1) {
					continue;
				}
				$seasonId = $pickSeasonForLeague($lid);
				if ($seasonId < 1) {
					continue;
				}
				$matchday = $pickCurrentMatchday($lid, $seasonId);
				$sql = 'INSERT INTO `league_system_news` (liga_id,saison_id,spieltag,event_key,title,excerpt,hero_player_picture,hero_team_logo,hero_player_name,time_label,created_at,updated_at)
					VALUES (' . (int) $lid . ',' . (int) $seasonId . ',' . (int) $matchday . ',\'' . $ev . '\',\'' . $tt . '\',\'' . $xx . '\',\'\',\'\',\'\',\'vor 1 Std.\',' . $now . ',' . $now . ')
					ON DUPLICATE KEY UPDATE title = VALUES(title), excerpt = VALUES(excerpt), updated_at = VALUES(updated_at)';
				$db->executeQuery($sql);
				$saved++;
			}
			echo createSuccessMessage(getMessage('alert_save_success'), 'Storyline wurde fuer ' . (int) $saved . ' Ligen gespeichert.', true);
			$title = '';
			$excerpt = '';
		} catch (Throwable $e) {
			echo createErrorMessage(getMessage('alert_error_title'), escapeOutput($e->getMessage()), true);
		}
	}
}

?>

<div class="alert alert-info" style="max-width:980px;">
	<strong>Background-Kategorien fuer Storylines und News-Themen</strong><br>
	Hier werden Bilder <b>nicht ersetzt</b>. Jeder Upload fuegt ein weiteres Bild zur gewaehlten Kategorie hinzu.
	Die Anzeige waehlt pro Eintrag automatisch variabel aus allen Bildern der Kategorie.
</div>

<form method="post" enctype="multipart/form-data" class="form-horizontal" style="margin-bottom:20px;">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="upload_bg_pool" />

	<div class="control-group">
		<label class="control-label" for="pool_key"><strong>Kategorie</strong></label>
		<div class="controls">
			<select id="pool_key" name="pool_key" class="form-select">
				<?php foreach ($bgPools as $k => $pool): ?>
					<option value="<?php echo escapeOutput($k); ?>"<?php echo ($k === $poolKey) ? ' selected' : ''; ?>>
						<?php echo escapeOutput($pool['label']); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="bg_file"><strong>Neues Bild hochladen</strong></label>
		<div class="controls">
			<input type="file" id="bg_file" name="bg_file" accept=".png,.jpg,.jpeg,.webp" />
			<span class="help-inline">Hinweis: Das Bild wird der ausgewaehlten Kategorie hinzugefuegt (kein Ersetzen).</span>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="copy_source"><strong>Oder vorhandenes Bild nutzen</strong></label>
		<div class="controls">
			<select id="copy_source" name="copy_source" class="form-select">
				<option value="">-- bitte wählen --</option>
				<?php foreach ($existingImages as $img): ?>
					<option value="<?php echo escapeOutput($img); ?>"><?php echo escapeOutput($img); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Bild zur Kategorie hinzufuegen</button>
	</div>
</form>

<div class="alert alert-secondary" style="max-width:980px;">
	<strong>Pool-Status</strong><br>
	<?php foreach ($bgPools as $k => $pool): ?>
		<div><?php echo escapeOutput($pool['label']); ?>: <strong><?php echo (int) ($poolCounts[$k] ?? 0); ?></strong> Bilder</div>
	<?php endforeach; ?>
</div>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="add_storyline" />

	<div class="control-group">
		<label class="control-label" for="event_key"><strong>Kategorie</strong></label>
		<div class="controls">
			<select id="event_key" name="event_key" class="form-select">
				<?php foreach ($eventOptions as $evKey => $evLabel): ?>
					<option value="<?php echo escapeOutput($evKey); ?>"<?php echo ($evKey === $selectedEvent) ? ' selected' : ''; ?>>
						<?php echo escapeOutput($evLabel); ?>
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
		<label class="control-label" for="excerpt"><strong>Kurztext</strong></label>
		<div class="controls">
			<textarea id="excerpt" name="excerpt" class="form-control" rows="4" required placeholder="Kurzer Storyline-Text..."><?php echo escapeOutput($excerpt); ?></textarea>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Storyline hinzufügen</button>
	</div>
</form>

<?php
$rows = array();
$sql = 'S.id, S.title, S.event_key, S.saison_id, S.spieltag, S.created_at, L.land, L.name AS league_name';
$from = 'league_system_news AS S INNER JOIN liga AS L ON L.id = S.liga_id';
$res = $db->querySelect($sql, $from, '1=1 ORDER BY S.id DESC', array(), 20);
while ($r = $res->fetch_array()) {
	$rows[] = $r;
}
$res->free();
?>

<h3>Letzte Storylines</h3>
<table class="table table-striped table-bordered">
	<thead>
	<tr>
		<th>ID</th>
		<th>Liga</th>
		<th>Kategorie</th>
		<th>Titel</th>
		<th>Saison/Spieltag</th>
		<th>Erstellt</th>
	</tr>
	</thead>
	<tbody>
	<?php foreach ($rows as $r): ?>
		<tr>
			<td><?php echo (int) ($r['id'] ?? 0); ?></td>
			<td><?php echo escapeOutput(trim((string) ($r['land'] ?? '')) . ' - ' . trim((string) ($r['league_name'] ?? ''))); ?></td>
			<?php $eventKey = (string) ($r['event_key'] ?? ''); ?>
			<td><?php echo escapeOutput(isset($eventOptions[$eventKey]) ? $eventOptions[$eventKey] : $eventKey); ?></td>
			<td><?php echo escapeOutput((string) ($r['title'] ?? '')); ?></td>
			<td><?php echo (int) ($r['saison_id'] ?? 0); ?> / <?php echo (int) ($r['spieltag'] ?? 0); ?></td>
			<td><?php echo (int) ($r['created_at'] ?? 0); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
