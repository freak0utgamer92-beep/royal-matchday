<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
if (!FmtvService::ready($db)) {
    echo '<p>Bitte zuerst die fmTV-Migration 202611270002 anwenden.</p>';
    return;
}
$token=$_SESSION['fmtv_admin_token']??=bin2hex(random_bytes(24));
$notice='';
$error='';
$portraitFeedback=$_SESSION['fmtv_portrait_feedback']??[];
unset($_SESSION['fmtv_portrait_feedback']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!is_string($_POST['csrf']??null) || !hash_equals($token,$_POST['csrf'])) throw new InvalidArgumentException('Bitte das Formular neu öffnen.');
        if (isset($_POST['save_award_portrait'])) {
            FmtvAwardPortrait::save($db,(int)($_POST['player_id']??0),$_FILES['award_portrait']??[],(int)$acId);
            $notice='Award-Foto gespeichert. Es steht auch für kommende Galas bereit.';
        } elseif (isset($_POST['save_settings'])) {
            $spacing=max(12,min(60,(int)($_POST['spacing']??28)));
            $lead=max(1,min(168,(int)($_POST['lead_hours']??24)));
            FmtvService::rows($db,'UPDATE fmtv_settings SET official=?,test_studio=?,test_public=?,test_replay=?,sound=?,spacing=?,lead_hours=? WHERE id=1',
                [(int)isset($_POST['official']),(int)isset($_POST['test_studio']),(int)isset($_POST['test_public']),
                    (int)isset($_POST['test_replay']),(int)isset($_POST['sound']),$spacing,$lead]);
        } elseif ((isset($_POST['save_logo_layout']) || isset($_POST['reset_logo_layout'])) && FmtvMedia::ready($db)) {
            $studioId=is_string($_POST['studio_id']??null)?$_POST['studio_id']:'';
            FmtvMedia::saveLogoLayout($db,$studioId,isset($_POST['reset_logo_layout'])?null:$_POST);
        } elseif (isset($_POST['reset_media']) && FmtvMedia::ready($db)) {
            $competition=is_string($_POST['competition']??null)?$_POST['competition']:'';
            if ($competition==='') throw new InvalidArgumentException('Bitte einen Wettbewerb auswählen.');
            FmtvService::rows($db,'DELETE FROM fmtv_media_profile WHERE competition=?',[$competition]);
        } elseif (isset($_POST['save_media']) && FmtvMedia::ready($db)) {
            $competition=is_string($_POST['competition']??null)?trim($_POST['competition']):'';
            $competitions=FmtvTestStudio::competitions($db);
            if ($competition!=='' && !isset($competitions[$competition])) throw new InvalidArgumentException('Dieser Wettbewerb steht nicht zur Verfügung.');
            $profile=FmtvMedia::options(['theme'=>$_POST['theme']??null,'reveal'=>$_POST['reveal']??null,
                'presenter'=>isset($_POST['presenter']),'gif'=>isset($_POST['gif']),
                'voice'=>isset($_POST['voice']),'music'=>isset($_POST['music']),'replay'=>isset($_POST['media_replay'])]);
            FmtvService::rows($db,'INSERT INTO fmtv_media_profile (competition,profile) VALUES (?,?)
                ON DUPLICATE KEY UPDATE profile=VALUES(profile)',[$competition,json_encode($profile,JSON_THROW_ON_ERROR)]);
        } elseif (isset($_POST['save_show'])) {
            $id=(int)($_POST['id']??0);
            $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',(string)($_POST['scheduled_at']??''));
            $show=FmtvService::rows($db,"SELECT * FROM fmtv_show WHERE id=? AND mode='official' AND status='scheduled'",[$id])[0]??[];
            $spacing=max(12,min(60,(int)($_POST['spacing']??28)));
            $span=($show['format']??'')==='league'?36:(int)($show['expected']??0);
            $at=$date?$date->getTimestamp():0;
            if (!$show || $at<=getNowAsTimestamp() || $at+$span*$spacing+30>=(int)$show['kickoff']) {
                throw new InvalidArgumentException('Der Termin muss in der Zukunft liegen und vor dem ersten Spiel ausreichend Sendezeit lassen.');
            }
            FmtvService::rows($db,"UPDATE fmtv_show SET scheduled_at=?,spacing=?,replay=? WHERE id=? AND status='scheduled'",
                [$at,$spacing,(int)isset($_POST['replay']),$id]);
        }
        if ($notice==='') $notice='Gespeichert.';
    } catch (Throwable $exception) {
        $error=$exception->getMessage();
    }
}
$settings=FmtvService::settings($db);
$shows=FmtvService::rows($db,"SELECT S.*,(SELECT COUNT(*) FROM fmtv_fixture F WHERE F.show_id=S.id AND F.reveal=1) staged
    FROM fmtv_show S WHERE S.mode<>'private' ORDER BY (S.status IN ('scheduled','live')) DESC,S.scheduled_at DESC LIMIT 120");
?>
<h1>fmTV – Auslosungen und Award-Teststudio</h1>
<?php require_once BASE_FOLDER.'/classes/services/RmdAwardPortal.class.php'; ?>
<details class="ac-settings-card">
    <summary>Award-Testseiten und Zustände</summary>
    <p>Geschützte Frontend-Vorschauen mit Beispieldaten. Stimmzettel werden nur in der Sitzung gespeichert.</p>
    <ul>
        <?php foreach (RmdAwardPortal::sections() as $item): ?>
            <li><a href="<?=escapeOutput('../?page='.$item['page'].'&'.$item['query'].'&award_preview=1')?>" target="_blank" rel="noopener"><?=escapeOutput($item['label'])?> ↗</a></li>
        <?php endforeach; ?>
        <li><a href="../?page=halloffame&amp;section=detail&amp;ceremony=2&amp;award=ballon_dor&amp;award_preview=1" target="_blank" rel="noopener">Award-Detailseite · Ballon d’Or ↗</a></li>
        <li><a href="../?page=halloffame&amp;section=nominees&amp;scenario=empty&amp;award_preview=1" target="_blank" rel="noopener">Keine Nominierungen ↗</a></li>
        <li><a href="../?page=halloffame&amp;section=detail&amp;ceremony=3&amp;award=ballon_dor&amp;award_preview=1" target="_blank" rel="noopener">Vor der Enthüllung ↗</a></li>
        <li><a href="../?page=halloffame&amp;tab=overview&amp;scenario=empty&amp;award_preview=1" target="_blank" rel="noopener">Hall of Fame ohne historische Ergebnisse ↗</a></li>
    </ul>
</details>
<section id="fmtv-award-studio" class="fmtv" data-award-studio data-csrf="<?=escapeOutput($token)?>">
    <h2>fmTV | Award-Teststudio</h2>
    <p role="status">Das Teststudio wird geladen …</p>
</section>
<link rel="stylesheet" href="../css/fmtv.css?v=20261203-ceremony26">
<link rel="stylesheet" href="../css/fmtv-ceremony.css?v=2.7-portrait">
<script src="../js/fmtv-media.js?v=20261203-ceremony24" defer></script>
<script src="../js/fmtv-ceremony.js?v=2.7-portrait" defer></script>
<script src="../js/fmtv.js?v=20261207-world" defer></script>
<?php if ($notice && !isset($_POST['save_award_portrait'])) { ?><p class="alert alert-success"><?=escapeOutput($notice)?></p><?php } ?>
<?php if ($error && !isset($_POST['save_award_portrait'])) { ?><p class="alert alert-danger"><?=escapeOutput($error)?></p><?php } ?>
<?php include __DIR__.'/fmtv-award-portraits.inc.php'; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=escapeOutput($token)?>">
<h2>Sendungen und Teststudio</h2>
<p>Die offizielle Ausstrahlung gilt für neu erzeugte Wettbewerbsrunden. Bestehende Spielpläne bleiben im Spielplan sichtbar.</p>
<?php foreach (['official'=>'Offizielle Sendungen für neue Runden aktivieren','test_studio'=>'Teststudio im fmPad aktivieren',
    'test_public'=>'Öffentliche Testsendungen erlauben','test_replay'=>'Test-Re-Live freigeben','sound'=>'Soundeffekte anbieten'] as $key=>$label) { ?>
<p><label><input type="checkbox" name="<?=$key?>" <?=$settings[$key]?'checked':''?>> <?=escapeOutput($label)?></label></p>
<?php } ?>
<p><label>Zeit je Paarung oder Vereinsenthüllung (Sekunden) <input name="spacing" type="number" min="12" max="60" value="<?=(int)$settings['spacing']?>"></label></p>
<p><label>Vorlauf zum ersten Spiel (Stunden) <input name="lead_hours" type="number" min="1" max="168" value="<?=(int)$settings['lead_hours']?>"></label></p>
<button class="btn btn-primary" name="save_settings" value="1">Einstellungen speichern</button>
</form>
<?php if (FmtvMedia::ready($db)) {
    $profiles=FmtvMedia::profiles($db);
    $names=array_keys(FmtvTestStudio::competitions($db));
    $competitions=[''=>'Standard für alle Wettbewerbe']+array_combine($names,$names);
    $selected=is_string($_GET['studio_competition']??null)?$_GET['studio_competition']:'';
    if (!isset($competitions[$selected])) $selected='';
    $profile=FmtvMedia::options(($profiles[$selected]??[])+($profiles['']??[]));
?>
<h2>Studio und Medien</h2>
<form method="get">
<input type="hidden" name="site" value="fmtv">
<label>Studio für <select name="studio_competition">
<?php foreach ($competitions as $key=>$label) { ?>
<option value="<?=escapeOutput($key)?>" <?=$key===$selected?'selected':''?>><?=escapeOutput($label)?></option>
<?php } ?>
</select></label>
<button class="btn" type="submit">Profil öffnen</button>
</form>
<form method="post">
<input type="hidden" name="csrf" value="<?=escapeOutput($token)?>">
<input type="hidden" name="competition" value="<?=escapeOutput($selected)?>">
<?php foreach (['theme'=>['Studio',FmtvMedia::THEMES],'reveal'=>['Enthüllungsart',FmtvMedia::REVEALS]] as $key=>[$label,$choices]) { ?>
<p><label><?=escapeOutput($label)?> <select name="<?=$key?>">
<?php foreach ($choices as $value=>$choice) { ?>
<option value="<?=$value?>" <?=$profile[$key]===$value?'selected':''?>><?=escapeOutput($choice)?></option>
<?php } ?>
</select></label></p>
<?php } ?>
<?php foreach (['presenter'=>'Virtuellen Moderator zeigen','gif'=>'GIF als Rückfall erlauben','voice'=>'Sprachmoderation anbieten','music'=>'Studiomusik anbieten'] as $key=>$label) { ?>
<p><label><input type="checkbox" name="<?=$key?>" <?=$profile[$key]?'checked':''?>> <?=escapeOutput($label)?></label></p>
<?php } ?>
<p><label><input type="checkbox" name="media_replay" <?=$profile['replay']?'checked':''?>> Re-Live für neue offizielle Sendungen freigeben</label></p>
<button class="btn btn-primary" name="save_media" value="1">Studioprofil speichern</button>
<?php if ($selected!=='' && isset($profiles[$selected])) { ?><button class="btn" name="reset_media" value="1">Standard übernehmen</button><?php } ?>
</form>
<?php
    $editorStudios=[];
    foreach (FmtvMedia::studioPack()['competitions']??[] as $entry) {
        if (empty($entry['position_logo']) || empty($entry['sendelogo'])) continue;
        $editorStudios[$entry['id']]=[
            'name'=>$entry['name'],'position'=>$entry['position_logo'],
            'saved'=>FmtvMedia::logoLayout($db,$entry['id']),
        ];
    }
    $postedStudio=$_POST['studio_id']??null;
    $editorSelected=is_string($postedStudio)&&isset($editorStudios[$postedStudio])?$postedStudio:FmtvMedia::studioId($selected);
    if ($editorStudios) {
?>
<h2 id="fmtv-logo-layout">Logo und Moderator im Studio platzieren</h2>
<form method="post" action="#fmtv-logo-layout" data-fmtv-logo-editor data-studios="<?=escapeOutput(json_encode($editorStudios,JSON_THROW_ON_ERROR))?>">
<input type="hidden" name="csrf" value="<?=escapeOutput($token)?>">
<p><label>Wettbewerbsstudio <select name="studio_id">
<?php foreach ($editorStudios as $id=>$entry) { ?>
<option value="<?=escapeOutput($id)?>" <?=$id===$editorSelected?'selected':''?>><?=escapeOutput($entry['name'])?></option>
<?php } ?>
</select></label></p>
<div class="fmtv-editor-targets" role="group" aria-label="Element auswählen">
<button type="button" class="btn btn-primary" data-editor-target="logo" aria-pressed="true">Logo</button>
<button type="button" class="btn" data-editor-target="moderator" aria-pressed="false">Moderator</button>
</div>
<p>Zieh das ausgewählte Element an die gewünschte Stelle. Beim Logo kannst du zusätzlich die Ecke unten rechts ziehen.</p>
<div class="fmtv fmtv-editor-preview" data-editor-preview></div>
<p data-editor-status role="status"></p>
<div class="fmtv-editor-fields" data-editor-fields="logo">
<label>Horizontal <input name="x" type="number" min="0" max="1600" step="1" required></label>
<label>Vertikal <input name="y" type="number" min="0" max="900" step="1" required></label>
<label>Größe (%) <input name="scale" type="number" min="35" max="250" step="1" required></label>
</div>
<div class="fmtv-editor-fields" data-editor-fields="moderator" hidden>
<label>Horizontal <input name="moderator[x]" type="number" min="0" max="1600" step="1" required></label>
<label>Vertikal <input name="moderator[y]" type="number" min="0" max="900" step="1" required></label>
</div>
<button class="btn btn-primary" name="save_logo_layout" value="1" disabled>Studio-Platzierung speichern</button>
<button class="btn" name="reset_logo_layout" value="1" formnovalidate disabled>Studio-Standard übernehmen</button>
</form>

<?php } ?>
<details id="fmtv-estimate">
<summary>Speicher- und Übertragungsrechner</summary>
<p>Schätzung für vollständige Wiedergabe ohne Browser-Cache und ohne Protokoll-Overhead.</p>
<label>Clips <input data-factor="clips" type="number" min="1" max="1000" value="8"></label>
<label>Sekunden pro Clip <input data-factor="seconds" type="number" min="1" max="120" step="0.1" value="2.5"></label>
<label>Videobitrate (Mbit/s) <input data-factor="bitrate" type="number" min="0.01" max="40" step="0.01" value="0.3"></label>
<label>Gleichzeitige Zuschauer <input data-factor="viewers" type="number" min="1" max="10000" value="50"></label>
<label>Sendungsdauer (Minuten) <input data-factor="minutes" type="number" min="1" max="180" value="10"></label>
<p aria-live="polite"><output data-metric="storage"></output> Speicher ·
<output data-metric="transfer"></output> pro Sendung ·
<output data-metric="bandwidth"></output> gleichzeitig</p>
</details>
<script src="../js/fmtv-estimate.js?v=20261127-v2" defer></script>
<?php } else { ?><p>Für Studio- und Medieneinstellungen Migration 202611270003 anwenden.</p><?php } ?>
<h2>Geplante und ausgestrahlte Sendungen</h2>
<?php foreach ($shows as $show) { ?>
<details>
<summary><?=escapeOutput($show['competition'].' · '.$show['round_name'].' · '.date('d.m.Y H:i',(int)$show['scheduled_at']))?></summary>
<p><?=escapeOutput(['scheduled'=>'Geplant','live'=>'Live','finished'=>'Abgeschlossen','cancelled'=>'Beendet'][$show['status']]??$show['status'])?>
 · <?=(int)$show['staged']?> / <?=(int)$show['expected']?> Paarungen vorbereitet</p>
<?php if ($show['last_error']) { ?><p class="alert alert-warning"><?=escapeOutput($show['last_error'])?></p><?php } ?>
<?php if ($show['status']==='scheduled' && $show['mode']==='official') { ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=escapeOutput($token)?>">
<input type="hidden" name="id" value="<?=(int)$show['id']?>">
<label>Auslosungstermin <input type="datetime-local" name="scheduled_at" value="<?=date('Y-m-d\TH:i',(int)$show['scheduled_at'])?>" required></label>
<label>Zeit je Enthüllung (Sekunden) <input type="number" name="spacing" min="12" max="60" value="<?=(int)$show['spacing']?>"></label>
<label><input type="checkbox" name="replay" <?=$show['replay']?'checked':''?>> Re-Live freigeben</label>
<button class="btn" name="save_show" value="1">Sendung speichern</button>
</form>
<?php } ?>
</details>
<?php } ?>
