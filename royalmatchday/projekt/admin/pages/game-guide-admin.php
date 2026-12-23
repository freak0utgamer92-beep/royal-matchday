<?php
/** Editierbare Inhalts-Overrides für die Ingame-Spielanleitung. */
if (empty($admin) || (empty($admin['r_admin']) && empty($admin['r_demo']))) {
	throw new Exception(getMessage('error_access_denied'));
}
if (!class_exists('GameGuideContentService')) {
	require_once(dirname(__FILE__) . '/../../classes/services/GameGuideContentService.class.php');
}
GameGuideContentService::ensureOverrideSchema($db);

$defaults = GameGuideContentService::topics();
$topicId = isset($_REQUEST['topic']) ? (string) $_REQUEST['topic'] : 'welcome';
if (!isset($defaults[$topicId])) $topicId = 'welcome';
$message = '';

if (!empty($_POST['gg_reset']) && empty($admin['r_demo'])) {
	GameGuideContentService::resetOverride($db, $topicId);
	$message = '<div class="alert alert-success"><strong>Zurückgesetzt.</strong> Das Thema verwendet wieder den mitgelieferten Standardtext.</div>';
}

if (!empty($_POST['gg_save'])) {
	if (!empty($admin['r_demo'])) {
		$message = '<div class="alert alert-danger">' . escapeOutput(getMessage('validationerror_no_changes_as_demo')) . '</div>';
	} else {
		$sections = array();
		$sectionTitles = isset($_POST['section_title']) ? (array) $_POST['section_title'] : array();
		$sectionTexts = isset($_POST['section_text']) ? (array) $_POST['section_text'] : array();
		$sectionSteps = isset($_POST['section_steps']) ? (array) $_POST['section_steps'] : array();
		for ($i = 0; $i < max(count($sectionTitles), count($sectionTexts)); $i++) {
			$title = trim(isset($sectionTitles[$i]) ? (string) $sectionTitles[$i] : '');
			$text = trim(isset($sectionTexts[$i]) ? (string) $sectionTexts[$i] : '');
			if ($title === '' && $text === '') continue;
			$steps = preg_split('/\r\n|\r|\n/', isset($sectionSteps[$i]) ? (string) $sectionSteps[$i] : '');
			$steps = array_values(array_filter(array_map('trim', $steps), 'strlen'));
			$sections[] = array('title' => $title, 'text' => $text, 'steps' => $steps);
		}
		$faq = array();
		$faqQuestions = isset($_POST['faq_question']) ? (array) $_POST['faq_question'] : array();
		$faqAnswers = isset($_POST['faq_answer']) ? (array) $_POST['faq_answer'] : array();
		for ($i = 0; $i < max(count($faqQuestions), count($faqAnswers)); $i++) {
			$q = trim(isset($faqQuestions[$i]) ? (string) $faqQuestions[$i] : '');
			$a = trim(isset($faqAnswers[$i]) ? (string) $faqAnswers[$i] : '');
			if ($q !== '' || $a !== '') $faq[] = array('q' => $q, 'a' => $a);
		}
		$related = array();
		foreach (preg_split('/[\s,;]+/', (string) ($_POST['related'] ?? '')) as $relatedId) {
			$relatedId = trim($relatedId);
			if ($relatedId !== '' && $relatedId !== $topicId && isset($defaults[$relatedId])) $related[] = $relatedId;
		}
		$data = array(
			'title' => trim((string) ($_POST['title'] ?? '')),
			'summary' => trim((string) ($_POST['summary'] ?? '')),
			'path' => trim((string) ($_POST['menu_path'] ?? '')),
			'sections' => $sections,
			'tip' => trim((string) ($_POST['tip'] ?? '')),
			'notice' => trim((string) ($_POST['notice'] ?? '')),
			'warning' => trim((string) ($_POST['warning'] ?? '')),
			'faq' => $faq,
			'related' => array_values(array_unique($related)),
			'image' => ltrim(trim((string) ($_POST['image'] ?? '')), '/')
		);
		$errors = array();
		if ($data['title'] === '') $errors[] = 'Der Titel darf nicht leer sein.';
		if ($data['summary'] === '') $errors[] = 'Die Kurzbeschreibung darf nicht leer sein.';
		if ($data['path'] === '') $errors[] = 'Der Menüpfad darf nicht leer sein.';
		if (!count($data['sections'])) $errors[] = 'Mindestens ein Inhaltsabschnitt ist erforderlich.';
		if (count($errors)) {
			foreach ($errors as $error) $message .= '<div class="alert alert-danger">' . escapeOutput($error) . '</div>';
		} else {
			GameGuideContentService::saveOverride($db, $topicId, $data);
			$message = '<div class="alert alert-success"><strong>Gespeichert.</strong> Die Änderung ist sofort in der Spielanleitung sichtbar.</div>';
		}
	}
}

$currentData = GameGuideContentService::all($db);
$current = $currentData['topics'][$topicId];
$override = GameGuideContentService::getOverride($db, $topicId);
$chapters = GameGuideContentService::chapters();
$coverage = GameGuideFeatureRegistryService::coverage($currentData['topics']);
$coverageSummary = $coverage['summary'];
$reviewItems = array_filter($coverage['items'], function($item) {
	return $item['state'] !== 'current';
});
?>
<style>
.gga{max-width:1480px}.gga-head{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;margin-bottom:18px}.gga-head h1{margin:0 0 5px}.gga-state{padding:8px 12px;border-radius:4px;background:<?php echo $override ? 'var(--ac-raised)' : 'var(--ac-raised)'; ?>;color:var(--ac-muted);font-weight:bold}.gga-sync{display:grid;grid-template-columns:repeat(5,minmax(130px,1fr));gap:10px;background:var(--ac-card);border:1px solid var(--ac-border);border-radius:5px;padding:14px;margin-bottom:18px;color:var(--ac-muted)}.gga-sync div{padding:10px;border-left:3px solid var(--ac-border);background:var(--ac-card)}.gga-sync b{display:block;color:var(--ac-muted);font-size:22px}.gga-sync small{display:block;color:var(--ac-muted)}.gga-sync .warn{border-left-color:#f0ad4e}.gga-sync-note{grid-column:1/-1;padding:0!important;border:0!important;background:transparent!important}.gga-select{background:var(--ac-card);border:1px solid var(--ac-border);border-radius:5px;padding:14px;margin-bottom:18px}.gga-select form{margin:0;display:flex;gap:10px;align-items:center}.gga-select select{min-width:520px}.gga-grid{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:18px}.gga-card{background:var(--ac-card);border:1px solid var(--ac-border);border-radius:5px;padding:16px;margin-bottom:14px}.gga-card h2{font-size:18px;margin:0 0 14px}.gga-card label{display:block;font-weight:bold;margin:0 0 5px}.gga-card input[type=text],.gga-card textarea{width:100%;box-sizing:border-box}.gga-card textarea{min-height:90px}.gga-section{border:1px solid var(--ac-border);background:var(--ac-card);border-radius:4px;padding:12px;margin-bottom:12px}.gga-section h3{font-size:15px;margin:0 0 10px}.gga-section textarea.steps{min-height:62px}.gga-help{font-size:12px;color:var(--ac-text);margin-top:4px}.gga-actions{position:sticky;top:15px}.gga-actions .btn{width:100%;box-sizing:border-box;margin-bottom:9px;padding:11px}.gga-preview{background:var(--ac-card);color:var(--ac-muted);border-radius:5px;padding:14px}.gga-preview b{display:block;color:var(--ac-muted);margin-bottom:6px}.gga-preview h3{color:var(--ac-muted);margin:0 0 7px}.gga-preview p{color:var(--ac-muted)}.gga-faq-row{display:grid;grid-template-columns:1fr 1.5fr;gap:10px;margin-bottom:10px}@media(max-width:1100px){.gga-sync{grid-template-columns:1fr 1fr}.gga-grid{grid-template-columns:1fr}.gga-actions{position:static}.gga-select select{min-width:0;width:100%}}
</style>
<div class="gga">
	<div class="gga-head"><div><h1>Spielanleitung verwalten</h1><p class="lead">Texte überschreiben, ohne die mitgelieferten Standardinhalte zu verändern.</p></div><span class="gga-state"><?php echo $override ? 'INDIVIDUELL ANGEPASST' : 'STANDARDTEXT'; ?></span></div>
	<?php echo $message; ?>
	<div class="gga-sync">
		<div><b><?php echo (int) $coverageSummary['total']; ?></b><small>verknüpfte Funktionen</small></div>
		<div class="<?php echo (int) $coverageSummary['pages_unmapped'] > 0 ? 'warn' : ''; ?>"><b><?php echo (int) $coverageSummary['pages_mapped']; ?> / <?php echo (int) $coverageSummary['pages_total']; ?></b><small>Projektseiten erklärt</small></div>
		<div><b><?php echo (int) $coverageSummary['current']; ?></b><small>Dokumentation aktuell</small></div>
		<div class="<?php echo (int) $coverageSummary['review'] > 0 ? 'warn' : ''; ?>"><b><?php echo (int) $coverageSummary['review']; ?></b><small>nach Codeänderung prüfen</small></div>
		<div class="<?php echo ((int) $coverageSummary['missing_topic'] + (int) $coverageSummary['missing_source']) > 0 ? 'warn' : ''; ?>"><b><?php echo (int) $coverageSummary['missing_topic'] + (int) $coverageSummary['missing_source']; ?></b><small>fehlende Zuordnungen</small></div>
		<p class="gga-sync-note">Produktive Modelle, Services und Templates sind mit ihren Hilfethemen verbunden. Wird eine Funktionsdatei später geändert, erscheint sie hier automatisch als prüfbedürftig. Ausführliche Erklärungen werden bewusst redaktionell bestätigt und nicht aus Quellcode geraten.</p>
		<?php if (count($reviewItems)): ?><p class="gga-sync-note"><strong>Offen:</strong> <?php echo escapeOutput(implode(', ', array_map(function($item) { return $item['label']; }, $reviewItems))); ?></p><?php endif; ?>
	</div>
	<div class="gga-select"><form method="get"><input type="hidden" name="site" value="game-guide-admin"><label><strong>Thema auswählen</strong></label><select name="topic" onchange="this.form.submit()">
	<?php foreach ($chapters as $chapterId => $chapter): ?><optgroup label="<?php echo escapeOutput($chapter['title']); ?>"><?php foreach ($defaults as $id => $topic): if ($topic['chapter'] !== $chapterId) continue; ?><option value="<?php echo escapeOutput($id); ?>"<?php echo $id === $topicId ? ' selected' : ''; ?>><?php echo escapeOutput($topic['title']); ?> (<?php echo escapeOutput($id); ?>)</option><?php endforeach; ?></optgroup><?php endforeach; ?>
	</select><noscript><button class="btn">Öffnen</button></noscript></form></div>
	<form method="post"><input type="hidden" name="topic" value="<?php echo escapeOutput($topicId); ?>">
	<div class="gga-grid"><main>
		<section class="gga-card"><h2>Grunddaten</h2><label>Titel</label><input type="text" name="title" maxlength="255" value="<?php echo escapeOutput($current['title']); ?>"><label>Kurzbeschreibung</label><textarea name="summary"><?php echo escapeOutput($current['summary']); ?></textarea><label>Menüpfad</label><input type="text" name="menu_path" maxlength="255" value="<?php echo escapeOutput($current['path']); ?>"><label>Artikelbild (relativer Pfad, optional)</label><input type="text" name="image" maxlength="255" value="<?php echo escapeOutput($current['image']); ?>"><p class="gga-help">Beispiel: img/game-guide/mein-bild.webp</p></section>
		<section class="gga-card"><h2>Inhaltsabschnitte</h2><p>Leere Zusatzblöcke werden beim Speichern ignoriert. Ein Schritt pro Zeile.</p>
		<?php $editSections=$current['sections'];while(count($editSections)<8)$editSections[]=array('title'=>'','text'=>'','steps'=>array());foreach($editSections as $i=>$section): ?>
		<div class="gga-section"><h3>Abschnitt <?php echo $i+1; ?></h3><label>Zwischenüberschrift</label><input type="text" name="section_title[]" value="<?php echo escapeOutput($section['title']); ?>"><label>Erklärung</label><textarea name="section_text[]"><?php echo escapeOutput($section['text']); ?></textarea><label>Schritte (optional)</label><textarea class="steps" name="section_steps[]"><?php echo escapeOutput(implode("\n",isset($section['steps'])?$section['steps']:array())); ?></textarea></div>
		<?php endforeach; ?></section>
		<section class="gga-card"><h2>Hinweisboxen</h2><label>Tipp (gelb)</label><textarea name="tip"><?php echo escapeOutput($current['tip']); ?></textarea><label>Hinweis (blau)</label><textarea name="notice"><?php echo escapeOutput($current['notice']); ?></textarea><label>Warnung (rot)</label><textarea name="warning"><?php echo escapeOutput($current['warning']); ?></textarea></section>
		<section class="gga-card"><h2>FAQ</h2><?php $editFaq=$current['faq'];while(count($editFaq)<6)$editFaq[]=array('q'=>'','a'=>'');foreach($editFaq as $entry): ?><div class="gga-faq-row"><input type="text" name="faq_question[]" placeholder="Frage" value="<?php echo escapeOutput($entry['q']); ?>"><textarea name="faq_answer[]" placeholder="Antwort"><?php echo escapeOutput($entry['a']); ?></textarea></div><?php endforeach; ?></section>
	</main><aside class="gga-actions">
		<section class="gga-card"><button class="btn btn-primary" type="submit" name="gg_save" value="1">ÄNDERUNGEN SPEICHERN</button><?php if($override): ?><button class="btn btn-danger" type="submit" name="gg_reset" value="1" onclick="return confirm('Individuelle Änderungen dieses Themas wirklich löschen?');">STANDARD WIEDERHERSTELLEN</button><?php endif; ?><a class="btn" target="_blank" href="../?page=game-guide&amp;topic=<?php echo rawurlencode($topicId); ?>">FRONTEND-VORSCHAU</a></section>
		<section class="gga-card"><label>Verwandte Themen</label><input type="text" name="related" value="<?php echo escapeOutput(implode(', ', $current['related'])); ?>"><p class="gga-help">Themen-IDs kommasepariert. Ungültige IDs werden ignoriert.</p></section>
		<section class="gga-preview"><b>VORSCHAU</b><h3><?php echo escapeOutput($current['title']); ?></h3><p><?php echo escapeOutput($current['summary']); ?></p><small><?php echo escapeOutput($current['path']); ?></small></section>
	</aside></div></form>
</div>
