<?php

if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdAdminNotes.class.php';
echo '<h1>Admin-Notizen</h1>';
if (!RmdAdminNotes::ready($db)) {
    echo '<p>Projektmigration 202612020003 erforderlich.</p>';
    return;
}
$query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
$type = is_string($_GET['target'] ?? null) ? $_GET['target'] : '';
$targetId = max(0,(int)($_GET['target_id'] ?? 0));
$targetName = $type === '' ? null : RmdAdminNotes::target($db,$type,$targetId);
$base = 'index.php?site=rmd-admin-notes';
$url = $type === '' ? $base : RmdAdminNotes::link($type,$targetId);
$archived = ($_GET['archive'] ?? '') === '1';
$noteId = (int)($_GET['note'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['admincenter_csrf'] ?? null;
    if (!empty($admin['r_demo']) || !is_string($csrf) || !hash_equals($acCsrf,$csrf)) {
        http_response_code(403);
        return;
    }
    try {
        $operation = $_POST['operation'] ?? '';
        $now = time();
        if ($operation === 'save') {
            $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
            $body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
            $followup = $_POST['follow_up_at'] ?? '';
            $due = $followup === '' ? 0 : RmdSpotlightService::date($followup);
            $pinned = isset($_POST['pinned']) ? 1 : 0;
            if ($title === '' || $body === '' || mb_strlen($title)>120 || mb_strlen($body)>10000
                || ($followup !== '' && !$due)) throw new DomainException('Bitte Titel, Text und eine gültige Wiedervorlage angeben.');
            if ($noteId) {
                $version = (int)($_POST['updated_at'] ?? 0);
                $changed = 0;
                RmdSpotlightService::query($db,'UPDATE rmd_admin_note SET title=?,body=?,follow_up_at=?,pinned=?,updated_by=?,updated_at=?
                    WHERE id=? AND updated_at=? AND archived=0',[$title,$body,$due,$pinned,$acId,max($now,$version+1),$noteId,$version],$changed);
                if ($changed !== 1) throw new DomainException('Die Notiz wurde in der Zwischenzeit geändert. Bitte öffne sie erneut.');
            } else {
                if ($targetName === null) throw new DomainException('Bitte zuerst einen gültigen Datensatz oder ein Modul auswählen.');
                $query('INSERT INTO rmd_admin_note
                    (target_type,target_id,target_label,title,body,created_by,updated_by,created_at,updated_at,follow_up_at,pinned)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$type,$targetId,$targetName,$title,$body,$acId,$acId,$now,$now,$due,$pinned]);
            }
        } elseif ($noteId && in_array($operation,['archive','restore'],true)) {
            $query('UPDATE rmd_admin_note SET archived=?,updated_by=?,updated_at=GREATEST(updated_at+1,?) WHERE id=?',
                [$operation==='archive'?1:0,$acId,$now,$noteId]);
        } elseif ($noteId && $archived && $operation==='delete' && ($_POST['confirm_delete']??'')==='1') {
            $changed=0;
            RmdSpotlightService::query($db,'DELETE FROM rmd_admin_note WHERE id=? AND archived=1 AND updated_at=?',
                [$noteId,(int)($_POST['updated_at']??0)],$changed);
            if ($changed!==1) throw new DomainException('Die archivierte Notiz wurde in der Zwischenzeit geändert.');
        } else {
            throw new DomainException('Unbekannte Aktion.');
        }
        $noteId=0;
        echo '<p class="alert alert-success" role="status">'.($operation==='delete'?'Die Notiz wurde gelöscht.':'Die Notiz wurde gespeichert.').'</p>';
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('Admin note: '.$error->getMessage());
        echo '<p class="alert alert-danger">Die Notiz konnte nicht gespeichert werden.</p>';
    }
}
$selected = $noteId ? ($query('SELECT * FROM rmd_admin_note WHERE id=? AND archived=0',[$noteId])[0] ?? null) : null;
$sql = 'SELECT N.*,A.name AS author FROM rmd_admin_note N LEFT JOIN admin A ON A.id=N.created_by WHERE N.archived=?';
$params = [$archived?1:0];
if ($type !== '') {
    $sql .= ' AND N.target_type=? AND N.target_id=?';
    array_push($params,$type,$targetId);
}
$notes = $query($sql.' ORDER BY N.pinned DESC,N.updated_at DESC,N.id DESC LIMIT 100',$params);
?>
<section class="ac-settings-card">
    <nav aria-label="Notizen">
        <a href="<?=acEsc($base)?>">Alle aktiven Notizen</a> ·
        <a href="<?=acEsc($url.($archived?'':'&archive=1'))?>"><?=$archived?'Aktive Notizen':'Archiv'?></a>
    </nav>
    <?php if (empty($admin['r_demo'])): ?>
        <p><a class="btn btn-primary" href="<?=acEsc($targetName!==null?$url.'#neue-notiz':RmdAdminNotes::link('general').'#neue-notiz')?>">Neue Notiz</a></p>
    <?php endif; ?>
    <form method="get" action="index.php" class="ac-settings-grid">
        <input type="hidden" name="site" value="rmd-admin-notes">
        <label>Datensatztyp<select name="target">
            <option value="">Alle anzeigen</option>
            <?php foreach (RmdAdminNotes::TARGETS as $key=>$target): ?>
                <option value="<?=acEsc($key)?>"<?=$type===$key?' selected':''?>><?=acEsc($target[0])?></option>
            <?php endforeach; ?>
        </select></label>
        <label>Datensatz-ID (bei Modulen 0)<input type="number" min="0" name="target_id" value="<?=$targetId?>"></label>
        <button class="btn btn-secondary">Notizen öffnen</button>
    </form>
</section>
<?php if ($type !== '' && $targetName===null): ?><p>Der gewählte Datensatz ist nicht verfügbar.</p><?php endif; ?>
<?php if (!$archived && empty($admin['r_demo']) && ($targetName !== null || $selected)): ?>
<section class="ac-settings-card" id="neue-notiz">
    <h2><?=acEsc($selected ? 'Notiz bearbeiten · '.$selected['target_label'] : 'Neue Notiz · '.$targetName)?></h2>
    <form method="post" action="<?=acEsc($url.($selected?'&note='.$selected['id']:''))?>">
        <?=acActionField($acCsrf)?>
        <?php if ($selected): ?><input type="hidden" name="updated_at" value="<?=(int)$selected['updated_at']?>"><?php endif; ?>
        <div class="ac-settings-grid">
            <label>Titel<input name="title" maxlength="120" value="<?=acEsc($selected['title']??'')?>" required></label>
            <label>Wiedervorlage<input name="follow_up_at" type="datetime-local" value="<?=!empty($selected['follow_up_at'])?date('Y-m-d\TH:i',$selected['follow_up_at']):''?>"></label>
            <label>Notiz<textarea name="body" maxlength="10000" required><?=acEsc($selected['body']??'')?></textarea></label>
            <label><input name="pinned" type="checkbox"<?=!empty($selected['pinned'])?' checked':''?>> Anheften</label>
        </div>
        <button class="btn btn-primary" name="operation" value="save">Notiz speichern</button>
    </form>
</section>
<?php endif; ?>
<section class="ac-settings-card">
    <h2><?=acEsc($targetName ?? 'Notizen')?></h2>
    <?php if (!$notes): ?><p>Es liegen keine Notizen vor.</p><?php endif; ?>
    <?php foreach ($notes as $note): ?>
        <article class="ac-module-card" id="note-<?=(int)$note['id']?>">
            <p><?=acEsc($note['target_label'])?><?=$note['pinned']?' · Angeheftet':''?></p>
            <h3><?=acEsc($note['title'])?></h3>
            <p><?=nl2br(acEsc($note['body']))?></p>
            <small><?=acEsc($note['author']??'Ehemaliger Administrator')?> · <?=date('d.m.Y H:i',$note['created_at'])?>
                <?=!empty($note['follow_up_at'])?' · Wiedervorlage '.date('d.m.Y H:i',$note['follow_up_at']):''?>
            </small>
            <form method="post" action="<?=acEsc($url.'&note='.$note['id'].($archived?'&archive=1':''))?>">
                <?=acActionField($acCsrf)?>
                <?php if (!$archived): ?><a href="<?=acEsc($url.'&note='.$note['id'])?>">Bearbeiten</a><?php endif; ?>
                <button class="btn btn-secondary" name="operation" value="<?=$archived?'restore':'archive'?>"><?=$archived?'Wiederherstellen':'Archivieren'?></button>
            </form>
            <?php if ($archived && empty($admin['r_demo'])): ?>
                <details><summary>Endgültig löschen</summary>
                    <form method="post" action="<?=acEsc($url.'&note='.$note['id'].'&archive=1')?>">
                        <?=acActionField($acCsrf)?>
                        <input type="hidden" name="updated_at" value="<?=(int)$note['updated_at']?>">
                        <label><input type="checkbox" name="confirm_delete" value="1" required> Diese Notiz endgültig löschen</label>
                        <button class="btn btn-danger" name="operation" value="delete">Notiz löschen</button>
                    </form>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>
