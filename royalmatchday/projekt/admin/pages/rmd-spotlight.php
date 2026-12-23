<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) throw new Exception(getMessage('error_access_denied'));

require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
if (!RmdSpotlightService::ready($db)) {
    echo createWarningMessage('Migration ausstehend', 'Bitte zuerst Migration 202611280007 ausführen.');
    return;
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$token = $_SESSION['rmd_spotlight_csrf'] ??= bin2hex(random_bytes(24));
$nonce = $_SESSION['rmd_spotlight_nonce'] ??= bin2hex(random_bytes(24));
$escape = static function ($s) { return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); };
$q = static function ($sql,$args=[]) use ($db) { return RmdSpotlightService::query($db,$sql,$args); };
$states = ['draft'=>'Entwurf','published'=>'Veröffentlicht','paused'=>'Pausiert','archived'=>'Archiviert'];
$audiences = ['all'=>'Alle','manager'=>'Angemeldete Manager','club'=>'Verein','league'=>'Liga','country'=>'Land','competition'=>'Pokalwettbewerb','group'=>'Forumgruppe'];
$themes = ['dark'=>'Dunkel','light'=>'Hell','warning'=>'Wartung'];
$priorities = ['Normal','Hoch','Dringend'];
$articleGroups = ['Admin-News'=>[],'Öffentliche Startseitenbeiträge'=>[]];
$sourceLabels = ['official'=>'Admin-News','public'=>'Startseitenbeitrag','league'=>'Liga/Pokal','media'=>'Medienzentrum'];
foreach ($q('SELECT id,titel FROM news WHERE status=1 AND datum<=? ORDER BY datum DESC,id DESC',[getNowAsTimestamp()]) as $entry) {
    $articleGroups['Admin-News']['official:'.$entry['id']] = $entry['titel'];
}
try {
    foreach (RmdSpotlightService::websitePosts($db) as $entry) {
        $articleGroups['Öffentliche Startseitenbeiträge']['public:'.$entry['id']] = $entry['category'].' · '.$entry['title'];
    }
} catch (Throwable $e) {
    error_log('RMD Spotlight Startseitenbeiträge: '.$e->getMessage());
}
$id = max(0,(int)($_POST['id']??$_GET['id']??0));
$row = $id ? ($q('SELECT * FROM rmd_spotlight WHERE id=?',[$id])[0]??[]) : [];
$flash = '';
$error = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $uploaded = '';
    try {
        if (!hash_equals($token,(string)($_POST['csrf']??''))) throw new InvalidArgumentException('Sitzung abgelaufen. Bitte die Seite neu laden.');
        if (!hash_equals($nonce,(string)($_POST['nonce']??''))) throw new InvalidArgumentException('Dieses Formular wurde bereits verarbeitet. Bitte die Meldung erneut öffnen.');
        if (!AdminAuditLogService::tableExists($db)) throw new RuntimeException('Das Admin-Audit-Log muss installiert sein.');
        $operation = (string)($_POST['spotlight_operation']??'');
        if ($id && !$row) throw new InvalidArgumentException('Meldung wurde nicht gefunden.');
        $db->connection->begin_transaction();
        $now = getNowAsTimestamp();
        if ($id) {
            $row = $q('SELECT * FROM rmd_spotlight WHERE id=? FOR UPDATE',[$id])[0]??[];
            if ((int)($row['revision']??0) !== (int)($_POST['revision']??0)) throw new InvalidArgumentException('Die Meldung wurde inzwischen geändert. Bitte erneut öffnen.');
        }
        $fields = 'kind,title,description,article_id,article_source,icon,destination,image,button_label,theme,starts_at,ends_at,priority,pinned,sort_order,state,audience,audience_value,countdown_at,dismissible,created_by,updated_at';
        $target = $id;
        if ($operation==='duplicate' && $id) {
            $q("INSERT INTO rmd_spotlight ($fields) SELECT kind,title,description,article_id,article_source,icon,destination,image,button_label,theme,starts_at,ends_at,priority,pinned,sort_order,'draft',audience,audience_value,countdown_at,dismissible,?,? FROM rmd_spotlight WHERE id=?",
                [(int)$admin['id'],$now,$id]);
            $target = (int)$db->connection->insert_id;
        } elseif (in_array($operation,['pause','archive'],true) && $id) {
            $q('UPDATE rmd_spotlight SET state=?,updated_at=? WHERE id=?',[$operation==='pause'?'paused':'archived',$now,$id]);
        } elseif ($operation==='save') {
            $text = static function ($key,$max) {
                $value = trim((string)($_POST[$key]??''));
                if (mb_strlen($value)>$max || preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F]/u',$value)) throw new InvalidArgumentException('Ein Textfeld enthält unzulässige Zeichen oder ist zu lang.');
                return $value;
            };
            $title = $text('title',180);
            $description = $text('description',360);
            $article = 0;
            $source = 'media';
            $reference = (string)($_POST['article_id']??'');
            if ($reference !== '' && $reference !== '0') {
                if (!preg_match('/^(media|official|league|public):([1-9][0-9]{0,9})$/D',$reference,$parts)) throw new InvalidArgumentException('Ungültige Beitragsverknüpfung.');
                $source = $parts[1];
                $article = (int)$parts[2];
                $previousReference = ($row['article_source']??'').':'.($row['article_id']??0);
                if (in_array($source,['media','league'],true) && $reference !== $previousReference) {
                    throw new InvalidArgumentException('Bitte Admin-News oder einen öffentlichen Startseitenbeitrag auswählen.');
                }
                if (!RmdSpotlightService::article($db,$source,$article)) throw new InvalidArgumentException('Der gewählte Beitrag ist nicht veröffentlicht.');
            }
            $icon = (string)($_POST['icon']??'');
            if ($icon!=='' && !isset(RmdSpotlightService::ICONS[$icon])) throw new InvalidArgumentException('Ungültiges Icon.');
            if ($title==='' && !$article) throw new InvalidArgumentException('Bitte einen Titel eingeben oder einen veröffentlichten Beitrag auswählen.');
            $kind = $_POST['kind']??'other';
            $theme = $_POST['theme']??'dark';
            $state = $_POST['state']??'draft';
            $audience = $_POST['audience']??'all';
            if (!isset(RmdSpotlightService::TYPES[$kind],$themes[$theme],$states[$state],$audiences[$audience])) throw new InvalidArgumentException('Ungültige Meldungseinstellungen.');
            $audienceValue = $text('audience_value',120);
            if ($audience==='club' || $audience==='league') {
                $table = $audience==='club' ? 'verein' : 'liga';
                if (!ctype_digit($audienceValue) || !$q("SELECT id FROM $table WHERE id=?",[(int)$audienceValue])) throw new InvalidArgumentException('Verein oder Liga wurde nicht gefunden.');
                $audienceValue = (string)(int)$audienceValue;
            } elseif ($audience==='country') {
                if (!$q('SELECT id FROM liga WHERE land=? LIMIT 1',[$audienceValue])) throw new InvalidArgumentException('Das Land wurde nicht gefunden.');
            } elseif ($audience==='competition') {
                if (!$q("SELECT id FROM cup WHERE name=? AND archived='0' LIMIT 1",[$audienceValue])) throw new InvalidArgumentException('Pokalwettbewerb wurde nicht gefunden.');
            } elseif ($audience==='group') {
                if (!ctype_digit($audienceValue) || !$q('SELECT id FROM forum_group WHERE id=? AND active=1',[(int)$audienceValue])) throw new InvalidArgumentException('Forumgruppe wurde nicht gefunden.');
                $audienceValue = (string)(int)$audienceValue;
            } else $audienceValue = '';
            $start = RmdSpotlightService::date($_POST['starts_at']??'') ?: $now;
            $end = RmdSpotlightService::date($_POST['ends_at']??'');
            if ($end && $end <= $start) throw new InvalidArgumentException('Das Ende muss nach dem Veröffentlichungsbeginn liegen.');
            $countdown = RmdSpotlightService::date($_POST['countdown_at']??'');
            $priority = max(0,min(2,(int)($_POST['priority']??0)));
            $pinned = (int)!empty($_POST['pinned']);
            $dismissible = (int)($priority!==2 && !empty($_POST['dismissible']));
            $destination = RmdSpotlightService::destination((string)($_POST['destination']??''));
            $image = empty($_POST['remove_image']) ? ($row['image']??'') : '';
            $existing = (string)($_POST['existing_image']??'');
            if ($existing!=='' && preg_match('/^[a-f0-9]{40}\.webp$/D',$existing) && is_file(BASE_FOLDER.'/uploads/spotlight/'.$existing)) $image=$existing;
            if (!empty($_FILES['image']) && $_FILES['image']['error']!==UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['image'];
                if ($file['error']!==UPLOAD_ERR_OK || $file['size']>3000000 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Bitte ein Bild bis 3 MB auswählen.');
                $info = getimagesize($file['tmp_name']);
                if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true) || $info[0]>2400 || $info[1]>1600 || $info[0]*$info[1]>3000000) {
                    throw new InvalidArgumentException('Erlaubt sind JPEG, PNG und WebP bis 2400 × 1600 Pixel.');
                }
                if (!function_exists('imagewebp')) throw new RuntimeException('Für den Bild-Upload wird die GD-Erweiterung mit WebP benötigt.');
                $resource = imagecreatefromstring(file_get_contents($file['tmp_name']));
                if (!$resource) throw new InvalidArgumentException('Das Bild konnte nicht gelesen werden.');
                $folder = BASE_FOLDER.'/uploads/spotlight';
                if (!is_dir($folder) && !mkdir($folder,0755) && !is_dir($folder)) throw new RuntimeException('Bildordner nicht verfügbar.');
                $image = bin2hex(random_bytes(20)).'.webp';
                $uploaded = $folder.'/'.$image;
                if (!imagewebp($resource,$uploaded,86) || !is_file($uploaded) || !filesize($uploaded)) throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
            }
            $args = [$kind,$title,$description,$article,$source,$icon,$destination,$image,$text('button_label',60),$theme,$start,$end,$priority,$pinned,
                max(-10000,min(10000,(int)($_POST['sort_order']??0))),$state,$audience,$audienceValue,$countdown,$dismissible];
            if ($id) {
                $q('UPDATE rmd_spotlight SET kind=?,title=?,description=?,article_id=?,article_source=?,icon=?,destination=?,image=?,button_label=?,theme=?,starts_at=?,ends_at=?,priority=?,pinned=?,sort_order=?,state=?,audience=?,audience_value=?,countdown_at=?,dismissible=?,updated_at=?,revision=revision+1 WHERE id=?',
                    array_merge($args,[$now,$id]));
            } else {
                $q("INSERT INTO rmd_spotlight ($fields) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",array_merge($args,[(int)$admin['id'],$now]));
                $target = (int)$db->connection->insert_id;
            }
        } else throw new InvalidArgumentException('Unbekannte Aktion.');
        if (!AdminAuditLogService::record($db,(int)$admin['id'],$admin['name'],'rmd_spotlight_'.$operation,'rmd_spotlight',$target,'RMD Spotlight bearbeitet',
            ['operation'=>$operation,'previous_state'=>$row['state']??null,'new_state'=>$state??null,'priority'=>$priority??null])) throw new RuntimeException('Der Audit-Eintrag konnte nicht gespeichert werden.');
        $db->connection->commit();
        $nonce = $_SESSION['rmd_spotlight_nonce'] = bin2hex(random_bytes(24));
        $uploaded = '';
        $id = $target;
        $row = $q('SELECT * FROM rmd_spotlight WHERE id=?',[$id])[0]??[];
        $flash = 'Die Spotlight-Meldung wurde gespeichert.';
    } catch (Throwable $e) {
        $db->connection->rollback();
        if ($uploaded && is_file($uploaded)) unlink($uploaded);
        if (!($e instanceof InvalidArgumentException)) error_log('RMD Spotlight Admin: '.$e->getMessage());
        $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Speichern fehlgeschlagen. Bitte prüfe das Systemprotokoll.';
    }
}
$rows = $q('SELECT S.*,A.name creator FROM rmd_spotlight S LEFT JOIN admin A ON A.id=S.created_by ORDER BY S.updated_at DESC,S.id DESC LIMIT 150');
$images = array_filter(array_unique(array_column($rows,'image')));
$option = static function ($value,$label,$selected) use ($escape) {
    echo '<option value="'.$escape($value).'"'.((string)$value===(string)$selected?' selected':'').'>'.$escape($label).'</option>';
};
$dateValue = static function ($n) {return $n ? date('Y-m-d\TH:i',(int)$n) : '';};
$weekdays = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
$startDefault = (int)($row['starts_at']??getNowAsTimestamp());
$startValue = $dateValue($startDefault);
$startHint = $startDefault ? $weekdays[(int)date('w',$startDefault)].', '.date('d.m.Y · H:i',$startDefault).' Uhr' : 'Ohne Angabe sofort';
$current = empty($row['article_id']) ? '0' : $row['article_source'].':'.$row['article_id'];
$url='index.php?site=rmd-spotlight';
?>
<div class="rmd-spotlight-admin">
<div class="rmd-spotlight-toolbar">
    <h1>RMD Spotlight</h1>
    <a href="<?= $url ?>#rmd-spotlight-editor" class="btn">Neue Meldung</a>
</div>
<?php if ($flash) { ?><p class="alert alert-success" role="status"><?= $escape($flash) ?></p><?php } ?>
<?php if ($error) { ?><p class="alert alert-error" role="alert"><?= $escape($error) ?></p><?php } ?>
<section class="rmd-spotlight-list" aria-label="Spotlight-Meldungen">
<?php if (!$rows) { ?>
<p class="rmd-empty">Du hast noch keine Spotlight-Meldung erstellt.</p>
<?php } else { ?>
<div class="rmd-spotlight-table">
<table class="table table-striped">
<thead><tr><th>Meldung</th><th>Art / Quelle</th><th>Priorität</th><th>Zielgruppe</th><th>Zeitraum</th><th>Status</th><th>Erstellt von</th><th>Zuletzt geändert</th></tr></thead>
<tbody>
<?php foreach ($rows as $entry) {
    $now=getNowAsTimestamp();
    $status=$states[$entry['state']]??'';
    if ($entry['state']==='published') $status=$entry['starts_at']>$now?'Geplant':($entry['ends_at'] && $entry['ends_at']<=$now?'Abgelaufen':'Aktiv');
?>
<tr>
<td><a href="<?= $url ?>&amp;id=<?= (int)$entry['id'] ?>#rmd-spotlight-editor"><?= $escape($entry['title']?:'Artikel #'.$entry['article_id']) ?></a></td>
<td><?= $escape(RmdSpotlightService::TYPES[$entry['kind']]??'') ?> · <?= $entry['article_id']?$escape($sourceLabels[$entry['article_source']]??'Beitrag'):'Redaktion' ?></td>
<td><?= $priorities[$entry['priority']] ?><?= $entry['pinned']?' · Angeheftet':'' ?></td>
<td><?= $escape(($audiences[$entry['audience']]??'').' '.$entry['audience_value']) ?></td>
<td><?= $escape(date('d.m.Y H:i',$entry['starts_at'])) ?> – <?= $entry['ends_at']?$escape(date('d.m.Y H:i',$entry['ends_at'])):'Offen' ?></td>
<td><?= $escape($status) ?></td><td><?= $escape($entry['creator']) ?></td><td><?= $escape(date('d.m.Y H:i',$entry['updated_at'])) ?></td></tr>
<?php } ?>
</tbody></table>
</div>
<?php } ?>
</section>
<h2 id="rmd-spotlight-editor"><?= $id?'Spotlight bearbeiten':'Spotlight erstellen' ?></h2>
<form method="post" enctype="multipart/form-data" action="<?= $url ?>" id="rmd-spotlight-form">
<input type="hidden" name="id" value="<?= $id ?>">
<input type="hidden" name="revision" value="<?= (int)($row['revision']??0) ?>">
<input type="hidden" name="csrf" value="<?= $escape($token) ?>">
<input type="hidden" name="nonce" value="<?= $escape($nonce) ?>">
<fieldset>
<legend>Meldung</legend>
<div class="rmd-form-grid">
<label>Art der Meldung <select name="kind"><?php foreach(RmdSpotlightService::TYPES as $key=>$label) $option($key,$label,$row['kind']??'news'); ?></select></label>
<div class="rmd-editor-field">
<label>Verknüpfter Beitrag <select name="article_id"><?php
$option('0','Kein Beitrag',$current);
if ($current!=='0'
    && !isset($articleGroups['Admin-News'][$current]) && !isset($articleGroups['Öffentliche Startseitenbeiträge'][$current])) {
    $option($current,($sourceLabels[$row['article_source']]??'Beitrag').' #'.$row['article_id'].' (bestehende Verknüpfung)',$current);
}
foreach ($articleGroups as $group=>$articles) {
    if (!$articles) continue;
    echo '<optgroup label="'.$escape($group).'">';
    foreach ($articles as $key=>$title) $option($key,$title,$current);
    echo '</optgroup>';
} ?></select></label>
<small>Beiträge verwalten unter <a href="index.php?site=news">Admin-News</a> oder <a href="index.php?site=public-website&amp;section=posts">Startseite · Beiträge</a>.</small>
</div>
<label class="rmd-field-wide">Titel <input type="text" name="title" maxlength="180" value="<?= $escape($row['title']??'') ?>"></label>
<label class="rmd-field-wide">Kurzbeschreibung <textarea name="description" maxlength="360"><?= $escape($row['description']??'') ?></textarea></label>
</div>
</fieldset>
<fieldset>
<legend>Veröffentlichung</legend>
<div class="rmd-form-grid rmd-form-dates">
<?php foreach (['starts_at'=>['Sichtbar ab',$startHint], 'ends_at'=>['Sichtbar bis','Ohne Angabe unbefristet'], 'countdown_at'=>['Countdown bis','Optional']] as $key=>[$label,$hint]) { ?>
<div class="rmd-date-field">
    <label for="rmd-<?= $key ?>"><?= $label ?></label>
    <input type="datetime-local" id="rmd-<?= $key ?>" name="<?= $key ?>" value="<?= $key==='starts_at' ? $startValue : $dateValue($row[$key]??0) ?>" aria-describedby="rmd-hint-<?= $key ?>">
    <div class="rmd-field-note">
        <small id="rmd-hint-<?= $key ?>"<?= $key==='starts_at' ? ' aria-live="polite"' : '' ?>><?= $escape($hint) ?></small>
        <?php if ($key==='starts_at') { ?><button type="button" class="btn" data-rmd-start-now>Jetzt</button><?php } ?>
    </div>
</div>
<?php } ?>
</div>
<div class="rmd-form-grid">
<label>Status <select name="state"><?php foreach($states as $key=>$label) $option($key,$label,$row['state']??'draft'); ?></select></label>
<label>Zielgruppe <select name="audience"><?php foreach($audiences as $key=>$label) $option($key,$label,$row['audience']??'all'); ?></select></label>
<label class="rmd-field-wide" data-rmd-audience>Vereins-, Liga- oder Gruppen-ID / Landes- oder Pokalname <input name="audience_value" maxlength="120" value="<?= $escape($row['audience_value']??'') ?>"></label>
<label>Priorität <select name="priority"><?php foreach($priorities as $key=>$label) $option($key,$label,$row['priority']??0); ?></select></label>
<label>Sortierung <input type="number" name="sort_order" value="<?= (int)($row['sort_order']??0) ?>"></label>
</div>
<div class="rmd-form-options">
<label><input type="checkbox" name="pinned" <?= !empty($row['pinned'])?'checked':'' ?>> Meldung anheften</label>
<label><input type="checkbox" name="dismissible" <?= !empty($row['dismissible'])?'checked':'' ?>> Manager dürfen die Meldung ausblenden</label>
</div>
</fieldset>
<fieldset>
<legend>Darstellung und Verlinkung</legend>
<div class="rmd-form-grid">
<label>Schaltflächenbeschriftung <input name="button_label" maxlength="60" value="<?= $escape($row['button_label']??'') ?>"></label>
<div class="rmd-editor-field">
<label>Zieladresse <input name="destination" maxlength="500" placeholder="https://discord.gg/… oder ?page=public-home" value="<?= $escape($row['destination']??'') ?>" aria-describedby="rmd-target-hint"></label>
<div class="rmd-field-note">
    <small id="rmd-target-hint">Eine Zieladresse hat Vorrang vor dem Beitragslink. Externe HTTP- und HTTPS-Links öffnen sich in einem neuen Tab.</small>
    <button type="button" class="btn" data-rmd-home-target>Startseite als Ziel</button>
</div>
</div>
<label>Bannerbild <input name="image" type="file" accept="image/jpeg,image/png,image/webp"></label>
<?php if ($images) { ?><label>Vorhandenes Bannerbild <select name="existing_image"><?php $option('','Aktuelles Bild behalten',''); foreach($images as $index=>$image) $option($image,'Bannerbild '.($index+1),''); ?></select></label><?php } ?>
<?php if (!empty($row['image'])) { ?><label class="rmd-file-remove"><input type="checkbox" name="remove_image"> Bild entfernen</label><?php } ?>
<label>Icon <select name="icon"><?php $option('','Passend zur Meldungsart',$row['icon']??''); foreach(RmdSpotlightService::ICONS as $key=>$label) $option($key,$label,$row['icon']??''); ?></select></label>
<label>Gestaltung <select name="theme"><?php foreach($themes as $key=>$label) $option($key,$label,$row['theme']??'dark'); ?></select></label>
</div>
</fieldset>
<h3>Live-Vorschau</h3>
<div id="rmd-admin-preview" style="padding:14px;border-radius:12px;background:#0b1730;color:#fff;overflow-wrap:anywhere">
<img data-image src="<?= empty($row['image'])?'':$escape(rtrim(getConfig('context_root'),'/').'/uploads/spotlight/'.$row['image']) ?>" alt="" hidden style="width:78px;height:48px;object-fit:cover;border-radius:6px;float:right;margin-left:10px">
<small data-kind></small><h4 data-title style="color:inherit"></h4><p data-copy></p><b data-button></b>
</div>
<div class="rmd-form-actions"><button class="btn btn-primary" name="spotlight_operation" value="save">Speichern</button>
<?php if ($id) { ?><button class="btn" name="spotlight_operation" value="duplicate">Duplizieren</button> <button class="btn" name="spotlight_operation" value="pause">Pausieren</button> <button class="btn" name="spotlight_operation" value="archive">Archivieren</button><?php } ?></div>
</form>
</div>
<script>
(() => {
    const form = document.getElementById('rmd-spotlight-form');
    const preview = document.getElementById('rmd-admin-preview');
    const image = preview.querySelector('[data-image]');
    const original = image.getAttribute('src');
    const configured = <?= json_encode(rtrim(getConfig('context_root'),'/').'/uploads/spotlight/',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    let previewUrl = '';
    let currentFile;
    function update() {
        const file = form.elements.image.files[0];
        if (file !== currentFile) {
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = file ? URL.createObjectURL(file) : '';
            currentFile = file;
        }
        const selected = form.elements.existing_image?.value;
        const source = previewUrl || (selected ? configured+encodeURIComponent(selected) : (form.elements.remove_image?.checked ? '' : original));
        if (source) image.src = source;
        else image.removeAttribute('src');
        image.hidden = !source;
        preview.style.background = {dark:'#0b1730',light:'#eaf3fc',warning:'#fff0f3'}[form.elements.theme.value];
        preview.style.color = form.elements.theme.value === 'dark' ? '#fff' : '#1c2b45';
        preview.querySelector('[data-kind]').textContent = form.elements.kind.selectedOptions[0].textContent;
        preview.querySelector('[data-title]').textContent = form.elements.title.value || (form.elements.article_id.value !== '0' ? form.elements.article_id.selectedOptions[0].textContent : 'Titel der Meldung');
        preview.querySelector('[data-copy]').textContent = form.elements.description.value;
        preview.querySelector('[data-button]').textContent = form.elements.button_label.value;
    }
    form.querySelectorAll('input[type="datetime-local"]').forEach(input => {
        input.addEventListener('click', () => {
            if (typeof input.showPicker !== 'function') return;
            try { input.showPicker(); } catch {}
        });
    });
    const start = form.elements.starts_at;
    const startHint = document.getElementById('rmd-hint-starts_at');
    const weekday = new Intl.DateTimeFormat('de-DE', {weekday: 'long', timeZone: 'UTC'});
    const clock = new Intl.DateTimeFormat('en-GB', {
        timeZone: <?= json_encode(date_default_timezone_get()) ?>,
        year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    });
    start.addEventListener('input', () => {
        if (!start.value) {
            startHint.textContent = 'Ohne Angabe sofort';
            return;
        }
        const [date, time] = start.value.split('T');
        const [year, month, day] = date.split('-');
        startHint.textContent = weekday.format(new Date(date + 'T00:00:00Z')) + ', ' + day + '.' + month + '.' + year + ' · ' + time + ' Uhr';
    });
    form.querySelector('[data-rmd-start-now]').addEventListener('click', () => {
        const now = new Date(Date.now() + <?= (int)getConfig('time_offset') ?> * 1000);
        const parts = Object.fromEntries(clock.formatToParts(now).map(({type, value}) => [type, value]));
        start.value = parts.year + '-' + parts.month + '-' + parts.day + 'T' + parts.hour + ':' + parts.minute;
        start.dispatchEvent(new Event('input', {bubbles: true}));
    });
    form.querySelector('[data-rmd-home-target]').addEventListener('click', () => {
        const destination = form.elements.destination;
        destination.value = '?page=public-home';
        destination.dispatchEvent(new Event('input', {bubbles: true}));
    });
    const audience = form.elements.audience;
    const audienceField = form.querySelector('[data-rmd-audience]');
    function updateAudience() {
        audienceField.hidden = ['all','manager'].includes(audience.value);
    }
    audience.addEventListener('change', updateAudience);
    updateAudience();
    form.addEventListener('input',update);
    update();
})();
</script>
