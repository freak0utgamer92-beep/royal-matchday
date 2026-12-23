<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) {
    http_response_code(403);
    return;
}

require_once BASE_FOLDER.'/classes/services/MediaTextLibraryService.class.php';
require_once BASE_FOLDER.'/classes/services/MediaNewsroomService.class.php';
$newsroomReady=MediaNewsroomService::ready($db);
MediaTextLibraryService::useDatabase($db);
$libraryReady = (bool)$db->queryRows("SHOW TABLES LIKE 'media_text_override'");
$libraryToken = $_SESSION['royal_media_library_token'] ??= bin2hex(random_bytes(32));
$libraryNotice = '';
$libraryError = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['library_action'])) {
    try {
        if (!$libraryReady || !is_string($_POST['library_token']??null) || !hash_equals($libraryToken,$_POST['library_token'])) throw new RuntimeException('Formularbestätigung fehlt oder Migration ist ausstehend.');
        if ($_POST['library_action']==='newsroom_rules' && $newsroomReady) {
            $values=[];
            foreach (['editorial_daily_budget'=>24,'editorial_social_budget'=>36,'editorial_night_start'=>23,'editorial_night_end'=>23,'editorial_paused'=>1] as $key=>$max) {
                $value=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$max]]);
                if ($value===false) throw new InvalidArgumentException('Ungültige Veröffentlichungsregel.');
                $values[$key]=(int)$value;
            }
            $db->connection->begin_transaction();
            try { foreach($values as $key=>$value) $db->connection->query("INSERT INTO media_meta (meta_key,meta_value) VALUES ('$key',$value) ON DUPLICATE KEY UPDATE meta_value=VALUES(meta_value)");$db->connection->commit(); }
            catch(Throwable $e){$db->connection->rollback();throw $e;}
            $libraryNotice='Veröffentlichungsregeln gespeichert.';
        } elseif ($_POST['library_action']==='assess' && $newsroomReady) {
            $libraryNotice=MediaNewsroomService::assess($db,(int)($_POST['article_id']??0),(string)($_POST['assessment']??''),(int)getNowAsTimestamp())?'Bewertung gespeichert.':'Diese Meldung wurde bereits bewertet.';
        } elseif ($_POST['library_action']==='discard' && $newsroomReady) {
            $key=(string)($_POST['event_key']??'');if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new InvalidArgumentException('Ungültige Meldung.');
            $db->connection->query("UPDATE media_editorial_queue SET status='discarded',reason='Administrativ zurückgehalten' WHERE status='pending' AND event_key='$key'");
            $libraryNotice='Meldung zurückgehalten.';
        } elseif ($_POST['library_action']==='seed_newsroom' && $newsroomReady) {
            MediaNewsroomService::seed($db);$libraryNotice='Fehlende Startprofile ergänzt.';
        } elseif ($_POST['library_action']==='edit_journalist' && $newsroomReady) {
            MediaNewsroomService::editJournalist($db,(int)($_POST['journalist_id']??0),(int)($_POST['newsroom_id']??0),(array)($_POST['personality']??[]),!empty($_POST['enabled']),(int)getNowAsTimestamp());
            $libraryNotice='Journalistenprofil gespeichert.';
        } elseif ($_POST['library_action']==='contact' && $newsroomReady) {
            MediaNewsroomService::editContact($db,(int)($_POST['journalist_id']??0),(int)($_POST['club_id']??0),(int)($_POST['strength']??-1),(int)getNowAsTimestamp());
            $libraryNotice='Vereinskontakt gespeichert.';
        } elseif ($_POST['library_action']==='budget') {
            $budget=filter_var($_POST['daily_budget']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>30]]);
            if ($budget===false) throw new InvalidArgumentException('Bitte ein Tagesbudget zwischen 0 und 30 eingeben.');
            $db->connection->query("INSERT INTO media_meta (meta_key,meta_value) VALUES ('editorial_daily_budget','".(int)$budget."') ON DUPLICATE KEY UPDATE meta_value=VALUES(meta_value)");
            $libraryNotice='Redaktionelles Tagesbudget gespeichert.';
        } elseif ($_POST['library_action']==='import') {
            $file=$_FILES['library_file']??[];
            if (($file['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'') || (int)$file['size']>8*1024*1024) throw new InvalidArgumentException('Bitte eine JSON-Datei bis 8 MB wählen.');
            $data=json_decode(file_get_contents($file['tmp_name']),true,512,JSON_THROW_ON_ERROR);
            if (is_array($data) && array_is_list($data)) $data=['items'=>$data];
            if (!is_array($data['items']??null)) throw new InvalidArgumentException('Die JSON-Datei benötigt eine Liste items.');
            $libraryNotice=MediaTextLibraryService::save($db,$data['items']).' Textbausteine gespeichert.';
        } else {
            $item=json_decode((string)($_POST['library_item']??''),true,512,JSON_THROW_ON_ERROR);
            if (!is_array($item)) throw new InvalidArgumentException('Ungültiger Textbaustein.');
            MediaTextLibraryService::save($db,[$item]);
            $libraryNotice='Textbaustein gespeichert.';
        }
    } catch (Throwable $e) { $libraryError=$e->getMessage(); }
}
$statuses = array('draft'=>'Entwürfe','scheduled'=>'Geplant','published'=>'Veröffentlicht','archived'=>'Archiviert');
$sections = array(
    'media-articles'=>'Artikel und Veröffentlichungen', 'media-newsrooms'=>'Redaktionen',
    'media-journalists'=>'Journalisten', 'social-feed-reports'=>'Gemeldete Kommentare'
);
$counts = array();
$upcoming = array();
$lastRun = 0;
$articleTable = $db->queryRows("SHOW TABLES LIKE 'media_article'");
$showPreview = ($_GET['preview'] ?? '') === 'match';
if ($articleTable) {
    $counts = array_column($db->queryRows('SELECT status,COUNT(*) AS total FROM media_article GROUP BY status'), 'total', 'status');
    $upcoming = $db->queryRows("SELECT id,title,scheduled_at FROM media_article WHERE status='scheduled' ORDER BY scheduled_at,id LIMIT 20");
}
if ($db->queryRows("SHOW TABLES LIKE 'media_meta'")) {
    $lastRun = (int)($db->queryRows("SELECT meta_value FROM media_meta WHERE meta_key='last_generation'")[0]['meta_value'] ?? 0);
}
?>
<h1>Royal Media · Editorial Center</h1>
<p><a class="btn" href="?site=royal-media-admin&amp;view=library">Textbibliothek</a> <a class="btn" href="?site=royal-media-admin">Redaktionelle Übersicht</a></p>
<?php if (($_GET['view']??'')!=='library' && $newsroomReady) {
    $rules=MediaNewsroomService::rules($db); $now=(int)getNowAsTimestamp();
    $day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Berlin'))->setTime(0,0)->getTimestamp();
    $today=$db->queryRows("SELECT COUNT(*) articles,COUNT(DISTINCT journalist_id) authors FROM media_article WHERE status='published' AND published_at BETWEEN $day AND $now")[0];
    $social=$db->queryRows("SELECT COUNT(*) total FROM social_feed_post WHERE author_type='journalist' AND created_at BETWEEN $day AND $now")[0];
    $rooms=$db->queryRows('SELECT COUNT(*) total FROM media_newsroom')[0]['total'];$journalists=$db->queryRows('SELECT COUNT(*) total FROM media_journalist')[0]['total'];
    $queue=$db->queryRows("SELECT event_key,payload,news_score,created_at,status,reason FROM media_editorial_queue ORDER BY (status='pending') DESC,created_at DESC LIMIT 50");
    if ($libraryNotice) echo '<div class="alert alert-success">'.escapeOutput($libraryNotice).'</div>';
    if ($libraryError) echo '<div class="alert alert-error">'.escapeOutput($libraryError).'</div>';
    ?>
    <h2>Internationale Medienlandschaft</h2><table class="table"><tbody><tr><th>Redaktionen</th><td><?php echo (int)$rooms; ?></td><th>Journalisten</th><td><?php echo (int)$journalists; ?></td></tr><tr><th>Artikel heute</th><td><?php echo (int)$today['articles']; ?></td><th>Heute aktive Autoren</th><td><?php echo (int)$today['authors']; ?></td></tr><tr><th>Journalistische Social-Posts</th><td><?php echo (int)$social['total']; ?></td><th>Nachtsperre</th><td><?php echo MediaNewsroomService::isNight($now,$rules['editorial_night_start'],$rules['editorial_night_end'])?'Aktiv':'Inaktiv'; ?></td></tr></tbody></table>
    <form method="post"><input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>"><button class="btn" name="library_action" value="seed_newsroom">Fehlende Startprofile ergänzen</button></form>
    <h2>Journalistenpersönlichkeiten und Kontakte</h2>
    <form method="get"><input type="hidden" name="site" value="royal-media-admin"><label>Journalist <select name="edit_persona"><option value="0">Auswählen</option><?php foreach($db->queryRows('SELECT id,name,nationality FROM media_journalist ORDER BY name,id') as $j){ ?><option value="<?php echo (int)$j['id']; ?>"<?php echo (int)($_GET['edit_persona']??0)===(int)$j['id']?' selected':''; ?>><?php echo escapeOutput($j['name'].' · '.$j['nationality']); ?></option><?php } ?></select></label><button class="btn" type="submit">Profil laden</button></form>
    <?php $jid=max(0,(int)($_GET['edit_persona']??0));$editing=$jid?$db->queryRows('SELECT * FROM media_journalist WHERE id='.$jid)[0]??null:null;if($editing){$persona=json_decode($editing['persona_json']??'',true)?:[]; ?>
    <form method="post" class="well"><h3><?php echo escapeOutput($editing['name']); ?></h3><input type="hidden" name="journalist_id" value="<?php echo $jid; ?>"><input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>"><label>Redaktion <select name="newsroom_id"><?php foreach($db->queryRows('SELECT id,name FROM media_newsroom ORDER BY name') as $r){ ?><option value="<?php echo (int)$r['id']; ?>"<?php echo (int)$editing['newsroom_id']===(int)$r['id']?' selected':''; ?>><?php echo escapeOutput($r['name']); ?></option><?php } ?></select></label><label><input type="checkbox" name="enabled" value="1" <?php echo $editing['enabled']?'checked':''; ?>> Aktiv</label>
    <?php foreach(['research'=>'Recherche','contacts'=>'Kontakte','risk'=>'Risikobereitschaft','expertise'=>'Fachwissen','sensation'=>'Sensationsorientierung','network'=>'Netzwerk','tactics'=>'Taktik','data'=>'Datenverständnis','writing'=>'Schreibqualität','criticism'=>'Kritik','emotion'=>'Emotionalität','patience'=>'Geduld','activity'=>'Aktivität','exclusive'=>'Exklusivität','objectivity'=>'Objektivität','weekly_articles'=>'Artikel pro Woche','weekly_social'=>'Social-Posts pro Woche'] as $key=>$label){ ?><label><?php echo escapeOutput($label); ?> <input type="number" min="0" max="<?php echo str_starts_with($key,'weekly_')?20:100; ?>" name="personality[<?php echo $key; ?>]" value="<?php echo (int)($persona[$key]??50); ?>"></label><?php } ?>
    <button class="btn btn-primary" name="library_action" value="edit_journalist">Persönlichkeit speichern</button></form>
    <form method="post" class="well"><h3>Vertrauliches Kontaktnetzwerk</h3><input type="hidden" name="journalist_id" value="<?php echo $jid; ?>"><input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>"><label>Vereins-ID <input type="number" min="1" name="club_id" required></label><label>Kontaktstärke <input type="number" min="0" max="100" name="strength" required></label><button class="btn" name="library_action" value="contact">Kontakt speichern</button></form>
    <table class="table"><thead><tr><th>Verein</th><th>Kontaktstärke</th></tr></thead><tbody><?php foreach($db->queryRows('SELECT V.name,C.strength FROM media_journalist_contact C JOIN verein V ON V.id=C.club_id WHERE C.journalist_id='.$jid.' ORDER BY C.strength DESC') as $contact){ ?><tr><td><?php echo escapeOutput($contact['name']); ?></td><td><?php echo (int)$contact['strength']; ?></td></tr><?php } ?></tbody></table><?php } ?>
    <form method="post" class="well"><h2>Veröffentlichungsregeln</h2><input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>">
    <?php foreach (['editorial_daily_budget'=>['Artikel pro Tag',24],'editorial_social_budget'=>['Journalistische Social-Posts pro Tag',36],'editorial_night_start'=>['Nachtsperre ab Stunde',23],'editorial_night_end'=>['Nachtsperre bis Stunde (Berlin)',23],'editorial_paused'=>['Automatik pausiert (1=ja, 0=nein)',1]] as $key=>$field) { ?><label><?php echo escapeOutput($field[0]); ?><input name="<?php echo $key; ?>" type="number" min="0" max="<?php echo $field[1]; ?>" value="<?php echo $rules[$key]; ?>" required></label><?php } ?>
    <button class="btn btn-primary" name="library_action" value="newsroom_rules">Speichern</button></form>
    <h2>Veröffentlichungswarteschlange</h2><table class="table table-striped"><thead><tr><th>Thema</th><th>Relevanz</th><th>Erfasst</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($queue as $q){$event=json_decode($q['payload'],true)?:[]; ?><tr><td><?php echo escapeOutput($event['title']??'Unbekannt'); ?></td><td><?php echo (int)$q['news_score']; ?></td><td><?php echo escapeOutput(date('d.m.Y H:i',$q['created_at'])); ?></td><td><?php echo escapeOutput($q['status'].' '.$q['reason']); ?></td><td><?php if($q['status']==='pending'){ ?><form method="post"><input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>"><input type="hidden" name="event_key" value="<?php echo escapeOutput($q['event_key']); ?>"><button class="btn" name="library_action" value="discard">Zurückhalten</button></form><?php } ?></td></tr><?php } ?></tbody></table>
    <form method="post" class="well"><h2>Glaubwürdigkeitsprüfung</h2><input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>"><label>Artikel-ID <input type="number" name="article_id" min="1" required></label><label>Nachweisbare Bewertung <select name="assessment"><option value="confirmed_exclusive">Exklusive Information bestätigt</option><option value="confirmed_information">Korrekte Information</option><option value="correct_analysis">Korrekte Analyse</option><option value="transparent_correction">Transparente Korrektur</option><option value="false_information">Nachweislich falsche Information</option><option value="false_transfer">Falsche definitive Transfermeldung</option><option value="misleading">Irreführende Berichterstattung</option><option value="unresolved">Nicht aufklärbar</option></select></label><button class="btn btn-primary" name="library_action" value="assess">Bewertung speichern</button></form>
<?php } elseif (($_GET['view']??'')!=='library' && $libraryReady) {
    $budget=(int)($db->queryRows("SELECT meta_value FROM media_meta WHERE meta_key='editorial_daily_budget'")[0]['meta_value']??8);
    if ($libraryNotice) echo '<div class="alert alert-success">'.escapeOutput($libraryNotice).'</div>';
    if ($libraryError) echo '<div class="alert alert-error">'.escapeOutput($libraryError).'</div>';
    ?>
    <form method="post" action="?site=royal-media-admin" class="well">
        <h2>Veröffentlichungsregeln</h2>
        <input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>">
        <label>Tagesbudget der automatischen Redaktion <input type="number" name="daily_budget" min="0" max="30" value="<?php echo $budget; ?>" required></label>
        <button class="btn btn-primary" name="library_action" value="budget">Speichern</button>
    </form>
<?php } ?>
<?php if (($_GET['view']??'')==='library') {
    $items=MediaTextLibraryService::all();
    $selected=null;
    foreach ($items as $item) if ($item['id']===($_GET['item']??'')) $selected=$item;
    if (!$selected) $selected=['id'=>'custom-'.bin2hex(random_bytes(8)),'category'=>'rumor','scenario'=>'rumor speculation','language'=>'de-DE','version'=>1,'enabled'=>true,'template'=>''];
    $json=json_encode(['schema_version'=>2,'language'=>'de-DE','items'=>$items],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
    ?>
    <h2>Deutsche Textbibliothek</h2>
    <p><?php echo count($items); ?> Bausteine im Bestand · <?php echo count(array_filter($items,static fn($item)=>!empty($item['enabled']))); ?> aktiviert</p>
    <?php if ($libraryNotice) echo '<div class="alert alert-success">'.escapeOutput($libraryNotice).'</div>'; ?>
    <?php if ($libraryError) echo '<div class="alert alert-error">'.escapeOutput($libraryError).'</div>'; ?>
    <?php if (!$libraryReady) { ?><p>Bitte zuerst Migration 202612180001 im AdminCenter ausführen.</p><?php } ?>
    <details class="well"><summary>JSON exportieren</summary><p><a class="btn" download="royal-media-textbibliothek-de.json" href="data:application/json;base64,<?php echo base64_encode($json); ?>">JSON herunterladen</a></p></details>
    <?php if ($libraryReady) { ?>
    <form method="post" enctype="multipart/form-data" action="?site=royal-media-admin&amp;view=library" class="well">
        <input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>">
        <label>JSON-Textbibliothek importieren <input type="file" name="library_file" accept="application/json,.json" required></label>
        <button class="btn btn-primary" name="library_action" value="import">Importieren</button>
    </form>
    <form method="post" action="?site=royal-media-admin&amp;view=library" class="well">
        <input type="hidden" name="library_token" value="<?php echo escapeOutput($libraryToken); ?>">
        <h3><?php echo isset($_GET['item'])?'Baustein bearbeiten':'Neuen Baustein anlegen'; ?></h3>
        <label>Baustein (JSON, enabled: true oder false)<textarea name="library_item" rows="12" style="width:100%;box-sizing:border-box" required><?php echo escapeOutput(json_encode($selected,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)); ?></textarea></label>
        <button name="library_action" value="save" class="btn btn-primary">Speichern</button>
    </form>
    <?php } ?>
    <table class="table table-striped"><thead><tr><th>Kategorie</th><th>Szenario</th><th>Text</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($items as $item) { ?><tr><td><?php echo escapeOutput($item['category']); ?></td><td><?php echo escapeOutput($item['scenario']); ?></td><td><?php echo escapeOutput(mb_substr($item['template'],0,180)); ?></td><td><?php echo !empty($item['enabled'])?'Aktiv':'Deaktiviert'; ?></td><td><a href="?site=royal-media-admin&amp;view=library&amp;item=<?php echo rawurlencode($item['id']); ?>">Bearbeiten</a></td></tr><?php } ?>
    </tbody></table>
    <?php return; } ?>
<nav aria-label="Medienverwaltung">
    <ul class="nav nav-pills">
        <?php foreach ($sections as $section => $label) { ?>
        <li><a href="?site=<?php echo escapeOutput($section); ?>"><?php echo escapeOutput($label); ?></a></li>
        <?php } ?>
    </ul>
</nav>
<?php if (!$articleTable) { ?>
<p>Das Medienschema ist in dieser Spielwelt noch nicht installiert.</p>
<?php } else { ?>
<p>Letzter Redaktionslauf <?php echo $lastRun ? escapeOutput(date('d.m.Y H:i',$lastRun)) : 'ausstehend'; ?></p>
<table class="table table-striped">
    <caption>Artikel nach Veröffentlichungsstatus</caption>
    <thead><tr><th scope="col">Status</th><th scope="col">Artikel</th></tr></thead>
    <tbody>
        <?php foreach ($statuses as $status => $label) { ?>
        <tr><th scope="row"><?php echo escapeOutput($label); ?></th><td><?php echo (int)($counts[$status] ?? 0); ?></td></tr>
        <?php } ?>
    </tbody>
</table>
<h2>Spielberichtsvorschau</h2>
<p><a href="?site=royal-media-admin&amp;preview=match">Nächsten automatischen Spielbericht prüfen →</a></p>
<?php if ($showPreview) {
    $preview = MediaCenterDataService::previewMatchReport($db);
    if ($preview) { ?>
        <article class="well">
            <h3><?php echo escapeOutput($preview['title']); ?></h3>
            <p><?php echo escapeOutput($preview['subtitle']); ?></p>
            <p><?php echo nl2br(escapeOutput($preview['body'])); ?></p>
        </article>
    <?php } else { ?>
        <p>Derzeit erfüllt kein unveröffentlichtes Spiel die Auswahlkriterien.</p>
    <?php }
} ?>
<h2>Geplante Veröffentlichungen</h2>
<?php if (!$upcoming) { ?>
<p>Derzeit sind keine Veröffentlichungen geplant.</p>
<?php } else { ?>
<ul>
    <?php foreach ($upcoming as $article) { ?>
    <li><?php echo escapeOutput($article['title']); ?> · <?php echo $article['scheduled_at'] ? escapeOutput(date('d.m.Y H:i',(int)$article['scheduled_at'])) : 'Termin fehlt'; ?></li>
    <?php } ?>
</ul>
<?php } ?>
<?php } ?>
