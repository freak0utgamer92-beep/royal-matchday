<?php
$historyBase='?site=rmd-technology&tab=rfi-history';
?>
<section class="rt-panel">
<h2>Redaktionelle Historienpflege</h2>
<p>Quellenbelegte Ergänzungen erscheinen in der Vereinschronik und im RFI-Saisonarchiv.</p>
<?php if (!RfiPersonal::ready($db) || !FootballWorldArchive::rfiReady($db) || !ClubHistoryService::ready($db)): ?>
<p>Die Archivmigrationen müssen installiert sein.</p>
<?php else:
    $q=[RmdSpotlightService::class,'query'];
    $id=max(0,(int)($_GET['event']??0));
    if (($_SERVER['REQUEST_METHOD']??'')==='POST' && isset($_POST['history_edit'])) {
        try {
            if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException('Bestätige die Änderung im AdminCenter.');
            $id=RfiHistoryEditor::change($db,(int)($admin['id']??0),$_POST);
            ?><p role="status">Die Änderung wurde gespeichert und protokolliert.</p><?php
        } catch (DomainException $error) {
            ?><p role="alert"><?= $esc($error->getMessage()) ?></p><?php
        }
    }
    $entry=$id?($q($db,"SELECT E.*,COALESCE((SELECT MAX(R.revision) FROM rfi_history_revision R WHERE R.event_id=E.id),0) AS revision
        FROM club_history_events E WHERE E.id=? AND E.event_unique_key LIKE 'rfi:%'",[$id])[0]??[]):[];
    $meta=json_decode($entry['metadata_json']??'{}',true);
    if (($entry['event_subtype']??'')!=='rfi_withdrawn'):
?>
<form method="post" action="<?= $esc($historyBase.($id?'&event='.$id:'')) ?>" class="rt-actions">
    <?= acActionField($acCsrf) ?>
    <input type="hidden" name="history_edit" value="1">
    <input type="hidden" name="event_id" value="<?= (int)($entry['id']??0) ?>">
    <input type="hidden" name="revision" value="<?= (int)($entry['revision']??0) ?>">
    <input type="hidden" name="nonce" value="<?= bin2hex(random_bytes(16)) ?>">
    <p><label>Vereins-ID <input type="number" min="1" name="club_id" value="<?= $esc($entry['club_id']??'') ?>" required></label>
    <label>Abgeschlossene Ligasaison-ID <input type="number" min="1" name="season_id" value="<?= $esc($entry['season_id']??'') ?>" required></label>
    <label>Ereignisdatum <input type="date" name="event_date" value="<?= empty($entry['event_date'])?'':$esc(date('Y-m-d',(int)$entry['event_date'])) ?>" required></label></p>
    <p><label>Titel <input type="text" name="title" maxlength="190" value="<?= $esc($entry['title']??'') ?>" required></label>
    <label>Quelle <input type="text" name="source" maxlength="500" value="<?= $esc($meta['source']??'') ?>" required></label></p>
    <p><label>Beschreibung <textarea name="description" maxlength="3000"><?= $esc($entry['description']??'') ?></textarea></label>
    <label>Interne Änderungsbegründung <textarea name="reason" maxlength="500" required></textarea></label></p>
    <button class="btn" name="operation" value="save" type="submit">Veröffentlichen</button>
    <?php if ($entry): ?><button class="btn" name="operation" value="withdraw" type="submit">Eintrag zurücknehmen</button><?php endif ?>
</form>
<?php endif ?>
<?php if ($entry): ?>
<h3>Änderungsverlauf</h3>
<?php foreach ($q($db,'SELECT * FROM rfi_history_revision WHERE event_id=? ORDER BY revision DESC',[$id]) as $change): ?>
<details>
    <summary>Revision <?= (int)$change['revision'] ?> · <?= $esc(date('d.m.Y H:i',(int)$change['created_at'])) ?> · Admin #<?= (int)$change['admin_id'] ?></summary>
    <p><?= $esc($change['reason']) ?></p>
    <p>Vorher</p><pre><?= $esc($change['before_json']) ?></pre>
    <p>Nachher</p><pre><?= $esc($change['after_json']) ?></pre>
</details>
<?php endforeach ?><p><a href="<?= $esc($historyBase) ?>">Neuen Eintrag anlegen</a></p>
<?php endif ?>
<h3>Redaktionelle Einträge</h3>
<table class="table"><thead><tr><th>Titel</th><th>Verein</th><th>Ligasaison</th><th>Status</th></tr></thead><tbody>
<?php foreach ($q($db,"SELECT E.id,E.title,E.club_id,E.season_id,E.event_subtype,V.name
    FROM club_history_events E LEFT JOIN verein V ON V.id=E.club_id WHERE E.event_unique_key LIKE 'rfi:%'
    ORDER BY E.id DESC LIMIT 40") as $item): ?>
<tr><td><a href="<?= $esc($historyBase.'&event='.$item['id']) ?>"><?= $esc($item['title']) ?></a></td>
<td><?= $esc($item['name']) ?> (#<?= (int)$item['club_id'] ?>)</td><td>#<?= (int)$item['season_id'] ?></td>
<td><?= $item['event_subtype']==='rfi_withdrawn'?'Zurückgenommen':'Veröffentlicht' ?></td></tr>
<?php endforeach ?>
</tbody></table>
<?php endif ?>
</section>
