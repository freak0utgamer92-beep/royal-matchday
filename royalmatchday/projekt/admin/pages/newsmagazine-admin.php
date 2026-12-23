<?php
@ini_set('display_errors', '1');
@ini_set('display_startup_errors', '1');
@error_reporting(E_ALL);
try {
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}
if (!class_exists('NewsmagazineService')) {
	echo '<p>NewsmagazineService nicht gefunden.</p>';
	return;
}
NewsmagazineService::ensureSchema($db);
if (isset($website) && $website instanceof WebSoccer) {
	NewsmagazineService::processAutoGeneration($website, $db);
} else {
	NewsmagazineService::publishDueDrafts($db);
}
$flash = '';
$selectedLiga = isset($_REQUEST['liga_id']) ? (int) $_REQUEST['liga_id'] : 0;

if (isset($_POST['nm_save_settings']) && empty($admin['r_demo'])) {
	$selectedLiga = isset($_POST['liga_id']) ? (int) $_POST['liga_id'] : 0;
	NewsmagazineService::saveSettings($db, $selectedLiga, array(
		'enabled' => isset($_POST['enabled']) ? 1 : 0,
		'rhythm' => (int) (isset($_POST['rhythm']) ? $_POST['rhythm'] : 1),
		'auto_publish' => isset($_POST['auto_publish']) ? 1 : 0,
		'delay_minutes' => (int) (isset($_POST['delay_minutes']) ? $_POST['delay_minutes'] : 10),
		'style_key' => (string) (isset($_POST['style_key']) ? $_POST['style_key'] : 'neutral'),
		'cat_matchreport' => isset($_POST['cat_matchreport']) ? 1 : 0,
		'cat_preview' => isset($_POST['cat_preview']) ? 1 : 0,
		'cat_rumor' => isset($_POST['cat_rumor']) ? 1 : 0,
		'cat_column' => isset($_POST['cat_column']) ? 1 : 0,
		'cat_interview' => isset($_POST['cat_interview']) ? 1 : 0,
		'cat_voices' => isset($_POST['cat_voices']) ? 1 : 0,
		'gpt_enabled' => isset($_POST['gpt_enabled']) ? 1 : 0,
		'gpt_api_key' => isset($_POST['gpt_api_key']) ? (string) $_POST['gpt_api_key'] : '',
		'gpt_model' => isset($_POST['gpt_model']) ? (string) $_POST['gpt_model'] : 'gpt-4o-mini',
		'style_mode' => isset($_POST['style_mode']) ? (string) $_POST['style_mode'] : 'fixed',
		'variation_level' => isset($_POST['variation_level']) ? (string) $_POST['variation_level'] : 'mittel',
		'length_key' => isset($_POST['length_key']) ? (string) $_POST['length_key'] : 'mittel',
		'expert_mode' => isset($_POST['expert_mode']) ? (string) $_POST['expert_mode'] : 'rotate'
	));
	$flash = '<p class="alert alert-success">Einstellungen gespeichert.</p>';
}

if (isset($_POST['nm_generate_now']) && empty($admin['r_demo'])) {
	$selectedLiga = isset($_POST['liga_id']) ? (int) $_POST['liga_id'] : 0;
	$seasonId = 0;
	$r = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = \'0\' ORDER BY id DESC', $selectedLiga, 1);
	$sr = $r ? $r->fetch_array() : null;
	if ($r) { $r->free(); }
	$seasonId = $sr ? (int) $sr['id'] : 0;
	if ($seasonId > 0) {
		$sql = "SELECT M.spieltag
			FROM spiel M
			WHERE M.saison_id = " . $seasonId . " AND M.liga_id = " . $selectedLiga . " AND M.spieltyp = 'Ligaspiel'
			GROUP BY M.spieltag
			HAVING SUM(CASE WHEN M.berechnet = '1' THEN 1 ELSE 0 END) = COUNT(*)
			ORDER BY M.spieltag DESC LIMIT 1";
		$res = @$db->connection->query($sql);
		$mdRow = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		$md = $mdRow ? (int) $mdRow['spieltag'] : 0;
		if ($md > 0) {
			$settings = NewsmagazineService::getSettings($db, $selectedLiga);
			if (!is_array($settings)) {
				throw new Exception('Ungültige Newsmagazin-Einstellungen.');
			}
			$ws = (isset($website) && $website instanceof WebSoccer) ? $website : null;
			if (!$ws) {
				throw new Exception('WebSoccer-Kontext fehlt im Admin.');
			}
			$id = NewsmagazineService::generateIssueForMatchday($ws, $db, $selectedLiga, $seasonId, $md, $settings, true);
			$flash = $id > 0 ? '<p class="alert alert-success">Ausgabe erzeugt (ID ' . (int) $id . ').</p>' : '<p class="alert alert-warning">Keine Ausgabe erzeugt.</p>';
		} else {
			$flash = '<p class="alert alert-warning">Kein vollständiger Spieltag gefunden.</p>';
		}
	}
}

if (isset($_POST['nm_publish_issue']) && empty($admin['r_demo'])) {
	$issueId = (int) (isset($_POST['issue_id']) ? $_POST['issue_id'] : 0);
	if ($issueId > 0) {
		NewsmagazineService::publishIssue($db, $issueId);
		$flash = '<p class="alert alert-success">Ausgabe veröffentlicht.</p>';
	}
}
if (isset($_POST['nm_save_prompts']) && empty($admin['r_demo'])) {
	$map = array('cat_standard','cat_preview','cat_rumor','cat_interview','cat_derby','cat_column');
	foreach ($map as $k) {
		$txt = isset($_POST[$k]) ? trim((string) $_POST[$k]) : '';
		$r = $db->querySelect('id', 'newsmagazine_prompt', "style_key = '%s'", $k, 1);
		$rw = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if ($rw) {
			$db->queryUpdate(array('prompt_template' => $txt), 'newsmagazine_prompt', "style_key = '%s'", $k);
		} else {
			$db->queryInsert(array('style_key' => $k, 'prompt_template' => $txt), 'newsmagazine_prompt');
		}
	}
	$flash = '<p class="alert alert-success">Prompt-Vorlagen gespeichert.</p>';
}

$leagues = array();
$lr = $db->querySelect('id,name,land', 'liga', "is_reserve = 0 ORDER BY land ASC, name ASC", array(), 500);
while ($lrow = $lr->fetch_array()) {
	$leagues[] = array(
		'league_id' => (int) $lrow['id'],
		'league_name' => (string) $lrow['name']
	);
}
$lr->free();
if ($selectedLiga < 1 && is_array($leagues) && count($leagues) > 0) {
	$selectedLiga = (int) $leagues[0]['league_id'];
}
$settings = NewsmagazineService::getSettings($db, $selectedLiga);
$prompts = array();
$pr = $db->querySelect('style_key,prompt_template', 'newsmagazine_prompt', "style_key IN ('cat_standard','cat_preview','cat_rumor','cat_interview','cat_derby','cat_column') ORDER BY style_key ASC");
while ($prow = $pr->fetch_array()) {
	$prompts[(string) $prow['style_key']] = (string) $prow['prompt_template'];
}
$pr->free();
$issues = $selectedLiga > 0 ? $db->querySelect('*', 'newsmagazine_issue', 'liga_id = %d ORDER BY id DESC', $selectedLiga, 25) : null;
?>
<h1>Newsmagazin</h1>
<?php echo $flash; ?>
<form method="post" style="margin-bottom:12px;">
	<label>Liga</label>
	<select name="liga_id" onchange="this.form.submit()">
		<?php foreach ($leagues as $l) { ?>
			<option value="<?php echo (int) $l['league_id']; ?>" <?php echo ((int) $l['league_id'] === $selectedLiga ? 'selected' : ''); ?>>
				<?php echo escapeOutput($l['league_name']); ?>
			</option>
		<?php } ?>
	</select>
</form>

<form method="post">
	<input type="hidden" name="liga_id" value="<?php echo (int) $selectedLiga; ?>">
	<h3>Einstellungen</h3>
	<label><input type="checkbox" name="enabled" value="1" <?php echo ((int) $settings['enabled'] === 1 ? 'checked' : ''); ?>> Feature aktiv</label><br>
	<label><input type="checkbox" name="auto_publish" value="1" <?php echo ((int) $settings['auto_publish'] === 1 ? 'checked' : ''); ?>> Auto-Publish</label><br>
	<label>Rhythmus</label>
	<select name="rhythm">
		<?php for ($i=1; $i<=3; $i++) { ?>
			<option value="<?php echo $i; ?>" <?php echo ((int) $settings['rhythm'] === $i ? 'selected' : ''); ?>><?php echo $i; ?></option>
		<?php } ?>
	</select>
	<label>Delay (Minuten)</label>
	<input type="number" min="0" max="240" class="input-small" name="delay_minutes" value="<?php echo (int) $settings['delay_minutes']; ?>">
	<label>Stil</label>
	<select name="style_key">
		<?php $styles = array('neutral','serioes','emotional','humor','boulevard'); foreach ($styles as $s) { ?>
			<option value="<?php echo $s; ?>" <?php echo ((string) $settings['style_key'] === $s ? 'selected' : ''); ?>><?php echo $s; ?></option>
		<?php } ?>
	</select>
	<label>Stil-Auswahl</label>
	<select name="style_mode">
		<option value="fixed" <?php echo ((string) (isset($settings['style_mode']) ? $settings['style_mode'] : 'fixed') === 'fixed' ? 'selected' : ''); ?>>Fix</option>
		<option value="random" <?php echo ((string) (isset($settings['style_mode']) ? $settings['style_mode'] : 'fixed') === 'random' ? 'selected' : ''); ?>>Random</option>
	</select>
	<label>Variation</label>
	<select name="variation_level">
		<option value="niedrig" <?php echo ((string) (isset($settings['variation_level']) ? $settings['variation_level'] : 'mittel') === 'niedrig' ? 'selected' : ''); ?>>niedrig</option>
		<option value="mittel" <?php echo ((string) (isset($settings['variation_level']) ? $settings['variation_level'] : 'mittel') === 'mittel' ? 'selected' : ''); ?>>mittel</option>
		<option value="hoch" <?php echo ((string) (isset($settings['variation_level']) ? $settings['variation_level'] : 'mittel') === 'hoch' ? 'selected' : ''); ?>>hoch</option>
	</select>
	<label>Länge</label>
	<select name="length_key">
		<option value="kurz" <?php echo ((string) (isset($settings['length_key']) ? $settings['length_key'] : 'mittel') === 'kurz' ? 'selected' : ''); ?>>kurz</option>
		<option value="mittel" <?php echo ((string) (isset($settings['length_key']) ? $settings['length_key'] : 'mittel') === 'mittel' ? 'selected' : ''); ?>>mittel</option>
		<option value="lang" <?php echo ((string) (isset($settings['length_key']) ? $settings['length_key'] : 'mittel') === 'lang' ? 'selected' : ''); ?>>lang</option>
	</select>
	<label>Experten-Auswahl</label>
	<select name="expert_mode">
		<option value="rotate" <?php echo ((string) (isset($settings['expert_mode']) ? $settings['expert_mode'] : 'rotate') === 'rotate' ? 'selected' : ''); ?>>Rotation (realistisch)</option>
		<option value="random" <?php echo ((string) (isset($settings['expert_mode']) ? $settings['expert_mode'] : 'rotate') === 'random' ? 'selected' : ''); ?>>Random</option>
	</select>
	<div style="margin-top:8px;">
		<label><input type="checkbox" name="gpt_enabled" value="1" <?php echo ((int) (isset($settings['gpt_enabled']) ? $settings['gpt_enabled'] : 0) === 1 ? 'checked' : ''); ?>> GPT-Generierung aktiv</label><br>
		<label>OpenAI API Key</label>
		<input type="text" class="input-xxlarge" name="gpt_api_key" value="<?php echo escapeOutput(isset($settings['gpt_api_key']) ? $settings['gpt_api_key'] : ''); ?>" placeholder="sk-...">
		<label>GPT-Modell</label>
		<input type="text" class="input-large" name="gpt_model" value="<?php echo escapeOutput(isset($settings['gpt_model']) ? $settings['gpt_model'] : 'gpt-4o-mini'); ?>" placeholder="gpt-4o-mini">
	</div>
	<div style="margin-top:8px;">
		<label><input type="checkbox" name="cat_matchreport" value="1" <?php echo ((int) $settings['cat_matchreport'] === 1 ? 'checked' : ''); ?>> Spielberichte</label>
		<label><input type="checkbox" name="cat_preview" value="1" <?php echo ((int) $settings['cat_preview'] === 1 ? 'checked' : ''); ?>> Vorschau</label>
		<label><input type="checkbox" name="cat_rumor" value="1" <?php echo ((int) $settings['cat_rumor'] === 1 ? 'checked' : ''); ?>> Gerüchte</label>
		<label><input type="checkbox" name="cat_column" value="1" <?php echo ((int) $settings['cat_column'] === 1 ? 'checked' : ''); ?>> Expertenmeinung</label>
		<label><input type="checkbox" name="cat_interview" value="1" <?php echo ((int) $settings['cat_interview'] === 1 ? 'checked' : ''); ?>> Interview</label>
		<label><input type="checkbox" name="cat_voices" value="1" <?php echo ((int) (isset($settings['cat_voices']) ? $settings['cat_voices'] : 1) === 1 ? 'checked' : ''); ?>> Stimmen (Presse)</label>
	</div>
	<div style="margin-top:8px;">
		<button class="btn btn-primary" type="submit" name="nm_save_settings" value="1">Speichern</button>
		<button class="btn" type="submit" name="nm_generate_now" value="1">Beispiel generieren</button>
	</div>
</form>
<h3 style="margin-top:14px;">GPT-Prompt Vorlagen</h3>
<form method="post">
	<div><label>Standard</label><textarea name="cat_standard" rows="4" class="input-xxlarge"><?php echo escapeOutput(isset($prompts['cat_standard']) ? $prompts['cat_standard'] : ''); ?></textarea></div>
	<div><label>Vorschau</label><textarea name="cat_preview" rows="3" class="input-xxlarge"><?php echo escapeOutput(isset($prompts['cat_preview']) ? $prompts['cat_preview'] : ''); ?></textarea></div>
	<div><label>Gerüchte</label><textarea name="cat_rumor" rows="3" class="input-xxlarge"><?php echo escapeOutput(isset($prompts['cat_rumor']) ? $prompts['cat_rumor'] : ''); ?></textarea></div>
	<div><label>Interview</label><textarea name="cat_interview" rows="3" class="input-xxlarge"><?php echo escapeOutput(isset($prompts['cat_interview']) ? $prompts['cat_interview'] : ''); ?></textarea></div>
	<div><label>Derby</label><textarea name="cat_derby" rows="3" class="input-xxlarge"><?php echo escapeOutput(isset($prompts['cat_derby']) ? $prompts['cat_derby'] : ''); ?></textarea></div>
	<div><label>Expertenmeinung</label><textarea name="cat_column" rows="3" class="input-xxlarge"><?php echo escapeOutput(isset($prompts['cat_column']) ? $prompts['cat_column'] : ''); ?></textarea></div>
	<div style="margin-top:8px;"><button class="btn btn-primary" type="submit" name="nm_save_prompts" value="1">Prompt-Vorlagen speichern</button></div>
</form>

<h3 style="margin-top:14px;">Ausgaben</h3>
<table class="table table-striped table-bordered">
	<thead><tr><th>ID</th><th>Titel</th><th>Status</th><th>Spieltag</th><th>Aktion</th></tr></thead>
	<tbody>
	<?php if ($issues) { while ($i = $issues->fetch_array()) { ?>
	<tr>
		<td><?php echo (int) $i['id']; ?></td>
		<td><?php echo escapeOutput($i['title']); ?></td>
		<td><?php echo escapeOutput($i['status']); ?></td>
		<td><?php echo (int) $i['spieltag']; ?></td>
		<td>
			<?php if ((string) $i['status'] !== 'published') { ?>
				<form method="post" style="margin:0;">
					<input type="hidden" name="issue_id" value="<?php echo (int) $i['id']; ?>">
					<button class="btn btn-mini" type="submit" name="nm_publish_issue" value="1">Veröffentlichen</button>
				</form>
			<?php } else { echo '-'; } ?>
		</td>
	</tr>
	<?php } $issues->free(); } ?>
	</tbody>
</table>
<?php
} catch (Throwable $e) {
	echo '<p class="alert alert-error">Newsmagazin Admin-Fehler: ' . escapeOutput($e->getMessage()) . '</p>';
}
?>
