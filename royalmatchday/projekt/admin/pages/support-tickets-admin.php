<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) {
    echo '<p>Zugriff verweigert.</p>';
    return;
}

$ws = WebSoccer::getInstance();
$actor = (int)($_SESSION['userid'] ?? 0);
$admin['id'] = $actor;
$legal = SupportHelpService::legalAccess($admin);
$tid = max(0,(int)($_POST['tid'] ?? $_GET['tid'] ?? 0));
$ticket = $tid ? SupportTicketDataService::getTicketRow($db,$tid) : null;
$contact = $ticket && (int)$ticket['user_id'] === 0 ? SupportHelpService::contact($db,$tid) : null;
if ($tid && (!$ticket || (!$contact && (int)$ticket['user_id'] === 0) || (!$legal && SupportHelpService::sensitive($contact)))) {
    echo '<p>Anfrage nicht verfügbar.</p>';
    return;
}

$base = 'index.php?site=support-tickets-admin';
$tabs = ['all'=>'Alle Anfragen','managers'=>'Manager','external'=>'Externe','feedback'=>'Feedback'];
if ($legal) $tabs['legal'] = 'Rechtliches';
$tabs += ['articles'=>'Wissensdatenbank','incidents'=>'Störungen','ideas'=>'Ideen','templates'=>'Antwortvorlagen','categories'=>'Kategorien','stats'=>'Statistik'];
$tab = (string)($_GET['desk'] ?? 'all');
if (!isset($tabs[$tab])) $tab = 'all';
$esc = static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$csrf = $_SESSION['admincenter_csrf'];
$hidden = '<input type="hidden" name="admincenter_csrf" value="'.$esc($csrf).'">';
if ($tid) $hidden .= '<input type="hidden" name="tid" value="'.$tid.'">';
$flash = '';
$flashClass = 'hc-notice';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $posted = $_POST['admincenter_csrf'] ?? null;
        if (!is_string($posted) || !hash_equals($csrf,$posted)) throw new ApplicationValidationException('Formularbestätigung ungültig.');
        SupportHelpService::consumeFormNonce('desk');
        $op = (string)($_POST['op'] ?? '');
        switch ($op) {
            case 'reply':
                if (!$ticket) throw new ApplicationValidationException('Anfrage fehlt.');
                $body = SupportHelpService::text('body',2,8000);
                $internal = ($_POST['internal'] ?? '') === '1';
                $upload = SupportHelpService::upload();
                SupportTicketDataService::staffReply($db,$ws,$i18n,$tid,$body,'',$internal,$upload);
                SupportHelpService::audit($db,$tid,$actor,$internal?'note':'reply',$internal?'Interne Notiz ergänzt':'Antwort veröffentlicht');
                if (!$internal && $contact) SupportHelpService::notifyGuest($db,$ws,$tid,'Neue Antwort vom Support');
                break;
            case 'case':
                if (!$ticket) throw new ApplicationValidationException('Anfrage fehlt.');
                $status = SupportTicketDataService::normalizeStatus($_POST['case_status'] ?? '');
                $priority = SupportTicketDataService::normalizePriority($_POST['priority'] ?? '');
                $team = SupportHelpService::text('team',0,64);
                $roadmap = SupportHelpService::text('roadmap',0,120);
                if ($roadmap !== '' && !preg_match('/^[a-z0-9_-]+$/D',$roadmap)) throw new ApplicationValidationException('Ungültige Roadmap-Kennung.');
                $assignee = max(0,(int)($_POST['assignee'] ?? 0));
                if ($assignee) {
                    $target = SupportHelpService::db($db,"SELECT id,r_admin,r_demo FROM admin WHERE id=? AND r_admin='1' AND COALESCE(r_demo,'0')='0'",[$assignee])[0] ?? null;
                    if (!$target || (SupportHelpService::sensitive($contact) && !SupportHelpService::legalAccess($target))) {
                        throw new ApplicationValidationException('Die Person hat keine passende Berechtigung.');
                    }
                }
                $related = max(0,(int)($_POST['related'] ?? 0));
                if ($related) {
                    $linked = SupportHelpService::contact($db,$related);
                    if ($related === $tid || (!SupportTicketDataService::getTicketRow($db,$related))
                        || SupportHelpService::sensitive($linked) !== SupportHelpService::sensitive($contact)) {
                        throw new ApplicationValidationException('Die verknüpfte Anfrage ist nicht verfügbar.');
                    }
                }
                $now = getNowAsTimestamp();
                SupportHelpService::db($db,'UPDATE support_ticket SET status=?,priority=?,assignment_team=?,updated_at=? WHERE id=?',[$status,$priority,$team,$now,$tid]);
                SupportHelpService::db($db,'INSERT INTO rmd_support_case (ticket_id,assigned_admin,roadmap_key,related_ticket,assigned_at)
                    VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE assigned_at=IF(NOT(assigned_admin <=> VALUES(assigned_admin)),VALUES(assigned_at),assigned_at),
                    assigned_admin=VALUES(assigned_admin),roadmap_key=VALUES(roadmap_key),related_ticket=VALUES(related_ticket)',
                    [$tid,$assignee?:null,$roadmap,$related?:null,$assignee?$now:null]);
                SupportHelpService::audit($db,$tid,$actor,'case',mb_substr('Status '.$ticket['status'].' → '.$status.' · Priorität '.$priority.' · Team '.$team.' · Bearbeiter '.$assignee,0,255));
                if ($ticket['status']!==$status) {
                    if ($status==='rueckfrage' && $contact) SupportHelpService::notifyGuest($db,$ws,$tid,'Rückmeldung erforderlich');
                    if (in_array($status,['geschlossen','abgelehnt'],true)) {
                        if ($contact) SupportHelpService::notifyGuest($db,$ws,$tid,'Anfrage abgeschlossen');
                        else SupportTicketDataService::notifyUserTicketClosed($ws,$db,(int)$ticket['user_id'],$tid,$ticket['title']);
                    }
                }
                break;
            case 'article':
            case 'incident':
            case 'template':
                $name = SupportHelpService::text('title',3,$op==='template'?120:180);
                $body = SupportHelpService::text('body',3,16000);
                $id = max(0,(int)($_POST['record'] ?? 0));
                $published = ($_POST['published'] ?? '') === '1' ? 1 : 0;
                if ($op === 'article') {
                    $topic = SupportHelpService::text('topic',1,55);
                    if (!in_array($topic,SupportHelpService::TOPICS,true)) throw new ApplicationValidationException('Ungültiges Thema.');
                    $table = 'rmd_support_article';
                    $data = ['title'=>$name,'body'=>$body,'topic'=>$topic,'published'=>$published,'updated_at'=>time()];
                } elseif ($op === 'incident') {
                    $component = SupportHelpService::text('component',1,50);
                    $status = SupportHelpService::text('incident_status',1,16);
                    if (!in_array($component,SupportHelpService::COMPONENTS,true) || !isset(SupportHelpService::INCIDENT_STATUS[$status])) {
                        throw new ApplicationValidationException('Ungültige Statusmeldung.');
                    }
                    $table = 'rmd_support_incident';
                    $data = ['title'=>$name,'body'=>$body,'component'=>$component,'status'=>$status,'published'=>$published,'updated_at'=>time()];
                } else {
                    $table = 'rmd_support_template';
                    $data = ['title'=>$name,'body'=>$body];
                }
                $columns = array_keys($data);
                $values = array_values($data);
                if ($id) {
                    SupportHelpService::db($db,'UPDATE '.$table.' SET '.implode('=?,',$columns).'=? WHERE id=?',[...$values,$id]);
                } else {
                    SupportHelpService::db($db,'INSERT INTO '.$table.' ('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',$values);
                }
                if ($id && $op === 'incident' && $published) {
                    foreach (SupportHelpService::db($db,"SELECT user_id FROM rmd_support_interest WHERE kind='incident' AND subject_id=?",[$id]) as $subscriber) {
                        NotificationsDataService::createNotification($ws,$db,(int)$subscriber['user_id'],'support_help_incident_update',
                            ['title'=>$name],'support_ticket','help-center','view=status',null);
                    }
                }
                break;
            case 'idea':
                $id = max(0,(int)($_POST['record'] ?? 0));
                $state = SupportHelpService::text('idea_status',1,20);
                if (!isset(SupportHelpService::IDEA_STATUS[$state])) throw new ApplicationValidationException('Ungültiger Status.');
                $roadmap = SupportHelpService::text('roadmap',0,120);
                if ($roadmap !== '' && !preg_match('/^[a-z0-9_-]+$/D',$roadmap)) throw new ApplicationValidationException('Ungültige Roadmap-Kennung.');
                SupportHelpService::db($db,'UPDATE rmd_support_idea SET approved=?,status=?,roadmap_key=? WHERE id=? AND wants_public=1',
                    [($_POST['approved'] ?? '')==='1'?1:0,$state,$roadmap,$id]);
                break;
            case 'contact_category':
                $kind = SupportHelpService::text('record',1,32);
                if (!isset(SupportHelpService::CATEGORIES[$kind])) throw new ApplicationValidationException('Unbekannte Kontaktkategorie.');
                $label = SupportHelpService::text('title',2,100);
                $active = $kind==='general' || ($_POST['active'] ?? '')==='1';
                SupportHelpService::db($db,'UPDATE rmd_support_contact_category SET label=?,active=? WHERE kind=?',[$label,(int)$active,$kind]);
                break;
            case 'purge':
                $retention = (int)getConfig('support_external_retention_days',0);
                if (!$contact || $retention < 1 || ($_POST['confirm_delete'] ?? '') !== '1') {
                    throw new ApplicationValidationException('Die Anfrage kann noch nicht gelöscht werden.');
                }
                $db->connection->begin_transaction();
                try {
                    $locked = SupportHelpService::db($db,'SELECT status,updated_at FROM support_ticket WHERE id=? FOR UPDATE',[$tid])[0] ?? null;
                    if (!$locked || !in_array($locked['status'],['geschlossen','abgelehnt'],true)
                        || (int)$locked['updated_at'] > getNowAsTimestamp()-$retention*86400) {
                        throw new ApplicationValidationException('Die Aufbewahrungsfrist ist noch nicht abgelaufen.');
                    }
                    SupportHelpService::db($db,'DELETE FROM support_ticket_message WHERE ticket_id=?',[$tid]);
                    SupportHelpService::db($db,'UPDATE rmd_support_case SET related_ticket=NULL WHERE related_ticket=?',[$tid]);
                    SupportHelpService::db($db,'DELETE FROM support_ticket WHERE id=? AND user_id=0',[$tid]);
                    SupportHelpService::db($db,'INSERT INTO rmd_support_deletion (ticket_id,admin_id,deleted_at) VALUES (?,?,?)',[$tid,$actor,time()]);
                    $db->connection->commit();
                    $ticket = null;
                    $tid = 0;
                    $tab = 'external';
                } catch (Throwable $e) {
                    $db->connection->rollback();
                    throw $e;
                }
                break;
            case 'category':
                SupportTicketDataService::createCategory($db,SupportHelpService::text('title',2,64));
                break;
            case 'category_disable':
                $category = SupportHelpService::text('record',1,32);
                if ($category==='allgemein') throw new ApplicationValidationException('Die Standardkategorie bleibt verfügbar.');
                SupportTicketDataService::deactivateCategory($db,$category);
                break;
            default:
                throw new ApplicationValidationException('Ungültige Aktion.');
        }
        $flash = 'Änderungen gespeichert.';
    } catch (ApplicationValidationException $e) {
        $flash = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Support Desk: '.$e->getMessage());
        $flash = 'Die Aktion konnte nicht vollständig verarbeitet werden.';
    }
}

$link = static fn(string $view)=>$base.'&desk='.$view;
$hidden .= '<input type="hidden" name="help_form" value="'.$esc(SupportHelpService::formNonce('desk')).'">';
?>
<link rel="stylesheet" href="../css/rmd-help-center.css?v=20261208-1">
<section class="hc">
<header class="hc-banner"><span class="hc-banner-icon">☏</span><div><h1>RMD Support Desk</h1><p>Zentrale Anfrageverwaltung im AdminCenter</p></div></header>
<nav class="hc-nav" aria-label="Support Desk">
<?php foreach ($tabs as $key=>$label): ?><a href="<?= $esc($link($key)) ?>" <?= !$tid && $tab===$key ? 'aria-current="page"' : '' ?>><?= $esc($label) ?></a><?php endforeach ?>
</nav>
<?php if ($flash !== ''): ?><p class="<?= $flashClass ?>" role="status"><?= $esc($flash) ?></p><?php endif ?>
<?php if ($ticket):
$ticket = SupportTicketDataService::getTicketRow($db,$tid);
$case = SupportHelpService::db($db,'SELECT * FROM rmd_support_case WHERE ticket_id=?',[$tid])[0] ?? [];
$history = SupportHelpService::db($db,'SELECT * FROM rmd_support_history WHERE ticket_id=? ORDER BY id DESC LIMIT 100',[$tid]);
$files = SupportHelpService::attachments($db,$tid,true);
$templates = SupportHelpService::db($db,'SELECT * FROM rmd_support_template ORDER BY title LIMIT 100');
$nameForTemplate = (int)$ticket['user_id'] > 0
    ? SupportHelpService::db($db,'SELECT nick FROM user WHERE id=?',[(int)$ticket['user_id']])[0]['nick'] ?? 'Manager' : '';
$agents = array_filter(SupportHelpService::db($db,"SELECT id,name,r_admin,r_demo FROM admin WHERE r_admin='1' AND COALESCE(r_demo,'0')='0' ORDER BY name"),
    static fn($agent)=>!SupportHelpService::sensitive($contact)||SupportHelpService::legalAccess($agent));
?>
<section class="hc-card"><h2>RMD-<?= $tid ?> · <?= $esc($contact['subject'] ?? $ticket['title']) ?></h2>
<div class="hc-body"><span><?= $contact ? $esc(SupportHelpService::CATEGORIES[$contact['kind']] ?? $contact['kind']) : 'Manager' ?> · <?= $esc(date('d.m.Y H:i',(int)$ticket['created_at'])) ?></span></div></section>
<div class="hc-detail-grid">
 <section class="hc-card"><h2>Gespräch</h2><div class="hc-body">
 <?php foreach (SupportTicketDataService::getMessagesForTicket($db,$tid,true) as $msg): ?>
 <article class="hc-message <?= $msg['is_staff'] ? 'hc-staff' : '' ?>">
  <header><strong><?= $msg['is_internal'] ? 'Interne Notiz' : ($msg['is_staff'] ? 'RMD Support' : 'Anfragesteller') ?></strong><time><?= $esc(date('d.m.Y H:i',(int)$msg['created_at'])) ?></time></header>
  <p><?= $esc($msg['body']) ?></p>
  <?php foreach ($files as $file): if ((int)$file['message_id'] !== (int)$msg['id']) continue; ?>
   <a class="hc-file" href="<?= $esc($base.'&tid='.$tid.'&file='.$file['id']) ?>"><?= $esc($file['filename']) ?></a>
  <?php endforeach ?>
  <?php if (!empty($msg['attachment_path'])): ?><a class="hc-file" href="<?= $esc($base.'&tid='.$tid.'&legacy_message='.$msg['id']) ?>">Anhang</a><?php endif ?>
 </article>
 <?php endforeach ?>
 <?php if (!empty($ticket['screenshot_path'])): ?><a class="hc-file" href="<?= $esc($base.'&tid='.$tid.'&legacy_message=0') ?>">Ursprünglicher Screenshot</a><?php endif ?>
 <form class="hc-form" method="post" enctype="multipart/form-data"><?= $hidden ?><input type="hidden" name="op" value="reply">
  <?php if ($templates): ?><label>Antwortvorlage<select data-hc-template><option value="">Vorlage auswählen</option><?php foreach ($templates as $tpl):
      $preview = strtr($tpl['body'],['{ticket}'=>'RMD-'.$tid,'{betreff}'=>$contact['subject'] ?? $ticket['title'],
          '{name}'=>$contact['sender'] ?? ($nameForTemplate ?? 'Manager'),'{team}'=>$ticket['assignment_team'] ?: 'Support']); ?>
      <option value="<?= $esc($preview) ?>"><?= $esc($tpl['title']) ?></option><?php endforeach ?></select></label><?php endif ?>
  <label>Antwort oder Notiz<textarea name="body" required rows="5" maxlength="8000"></textarea></label>
  <label class="hc-check"><input type="checkbox" name="internal" value="1">Nur als interne Notiz speichern</label>
  <label class="hc-upload">Anhang (optional)<input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
  <button class="hc-button">Speichern</button>
 </form></div></section>
 <div>
 <section class="hc-card"><h2>Ticketakte</h2><div class="hc-body">
 <?php if ($contact): ?><p><?= $esc($contact['sender']) ?> · <?= $esc($contact['email']) ?></p><?php else: ?><p>Manager-ID <?= (int)$ticket['user_id'] ?><?php if (!empty($ticket['team_id'])): ?> · Verein-ID <?= (int)$ticket['team_id'] ?><?php endif ?></p><?php endif ?>
 <form class="hc-form" method="post"><?= $hidden ?><input type="hidden" name="op" value="case">
  <label>Status<select name="case_status"><?php foreach (SupportTicketDataService::statuses() as $key): ?><option value="<?= $esc($key) ?>" <?= $key===$ticket['status']?'selected':'' ?>><?= $esc($i18n->getMessage('support_ticket_status_'.$key)) ?></option><?php endforeach ?></select></label>
  <label>Priorität<select name="priority"><?php foreach (SupportTicketDataService::priorities() as $key): ?><option value="<?= $esc($key) ?>" <?= $key===$ticket['priority']?'selected':'' ?>><?= $esc($i18n->getMessage('support_ticket_priority_'.$key)) ?></option><?php endforeach ?></select></label>
  <label>Zuständiges Team<input name="team" maxlength="64" value="<?= $esc($ticket['assignment_team'] ?? '') ?>"></label>
  <label>Bearbeiter<select name="assignee"><option value="0">Nicht zugewiesen</option><?php foreach ($agents as $agent): ?><option value="<?= (int)$agent['id'] ?>" <?= (int)($case['assigned_admin'] ?? 0)===(int)$agent['id']?'selected':'' ?>><?= $esc($agent['name']) ?></option><?php endforeach ?></select></label>
  <label>Verwandte Anfrage<input type="number" min="0" name="related" value="<?= (int)($case['related_ticket'] ?? 0) ?>"></label>
  <?php if (!empty($case['related_ticket'])): ?><a href="<?= $esc($base.'&tid='.$case['related_ticket']) ?>">Verknüpfte Anfrage öffnen</a><?php endif ?>
  <label>Roadmap-Kennung<input name="roadmap" maxlength="120" value="<?= $esc($case['roadmap_key'] ?? '') ?>"></label>
 <?php if (!empty($case['roadmap_key'])): ?><a href="<?= $esc('index.php?site=public-website&section=roadmap#roadmap-'.rawurlencode($case['roadmap_key'])) ?>">Roadmap-Eintrag öffnen</a><?php endif ?>
  <button class="hc-button">Akte speichern</button>
 </form>
 <?php $retention=(int)getConfig('support_external_retention_days',0);
 if ($contact && $retention>0 && in_array($ticket['status'],['geschlossen','abgelehnt'],true) && (int)$ticket['updated_at']<=getNowAsTimestamp()-$retention*86400): ?>
 <form class="hc-form" method="post"><?= $hidden ?><input type="hidden" name="op" value="purge">
  <label class="hc-check"><input type="checkbox" required name="confirm_delete" value="1">Externe Anfrage und Anhänge endgültig löschen</label>
  <button class="hc-button">Löschen</button>
 </form><?php endif ?>
 </div></section>
 <section class="hc-card"><h2>Bearbeitungshistorie</h2><div class="hc-body">
 <?php foreach ($history as $event): ?><p><time><?= $esc(date('d.m.Y H:i',(int)$event['created_at'])) ?></time> · <?= $esc($event['detail']) ?><?= $event['admin_id'] ? ' · Admin #'.(int)$event['admin_id'] : '' ?></p><?php endforeach ?>
 <?php if (!$history): ?><p>Es sind noch keine Änderungen protokolliert.</p><?php endif ?>
 </div></section>
 </div>
</div>
<script>document.querySelector('[data-hc-template]')?.addEventListener('change',function(){const field=this.form.elements.body;if(this.value&&(!field.value||confirm('Vorhandenen Text durch die Vorlage ersetzen?')))field.value=this.value;});</script>
<?php elseif (in_array($tab,['articles','incidents','templates','ideas','categories'],true)):
$catalog = ['articles'=>['article','rmd_support_article'],'incidents'=>['incident','rmd_support_incident'],
    'templates'=>['template','rmd_support_template'],'ideas'=>['idea','rmd_support_idea'],'categories'=>['category','support_ticket_category']];
[$operation,$table] = $catalog[$tab];
$rows = SupportHelpService::db($db,'SELECT * FROM '.$table.($tab==='categories'?' ORDER BY active DESC,sort_order':' ORDER BY id DESC').' LIMIT 100');
if ($tab !== 'ideas') array_unshift($rows,[]);
?>
<section class="hc-card"><h2><?= $esc($tabs[$tab]) ?></h2><div class="hc-body">
<?php foreach ($rows as $record):
 if ($tab === 'categories' && $record): ?>
 <form class="hc-row" method="post"><?= $hidden ?><span><?= $esc($record['category_label']) ?></span>
 <?php if ($record['category_id']!=='allgemein' && $record['active']): ?><input type="hidden" name="record" value="<?= $esc($record['category_id']) ?>"><button class="hc-button hc-secondary" name="op" value="category_disable">Ausblenden</button><?php endif ?>
 </form>
 <?php continue; endif ?>
 <details class="hc-article" <?= !$record ? 'open' : '' ?>><summary><?= $esc($record['title'] ?? 'Neuen Eintrag anlegen') ?></summary>
 <form class="hc-form" method="post"><?= $hidden ?><input type="hidden" name="op" value="<?= $operation ?>"><input type="hidden" name="record" value="<?= (int)($record['id'] ?? 0) ?>">
 <?php if ($tab==='ideas'): ?><p><?= $esc($record['body']) ?></p>
  <label>Status<select name="idea_status"><?php foreach(SupportHelpService::IDEA_STATUS as $key=>$label): ?><option value="<?= $key ?>" <?= $record['status']===$key?'selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?></select></label>
  <label>Roadmap-Kennung<input name="roadmap" maxlength="120" value="<?= $esc($record['roadmap_key']) ?>"></label>
  <label class="hc-check"><input type="checkbox" name="approved" value="1" <?= $record['approved']?'checked':'' ?>>Öffentlich freigeben</label>
 <?php else: ?>
  <label>Titel<input name="title" value="<?= $esc($record['title'] ?? '') ?>" required maxlength="<?= $tab==='categories'?64:180 ?>"></label>
  <?php if ($tab==='templates'): ?><p>Platzhalter: {ticket}, {betreff}, {name}, {team}. Die fertige Antwort wird vor dem Versand in das Antwortfeld übernommen.</p><?php endif ?>
  <?php if ($tab!=='categories'): ?><label>Text<textarea name="body" rows="5" required maxlength="16000"><?= $esc($record['body'] ?? '') ?></textarea></label><?php endif ?>
  <?php if ($tab==='articles'): ?><label>Thema<select name="topic"><?php foreach (SupportHelpService::TOPICS as $topic): ?><option <?= ($record['topic']??'')===$topic?'selected':'' ?>><?= $esc($topic) ?></option><?php endforeach ?></select></label><?php endif ?>
  <?php if ($tab==='incidents'): ?>
   <label>Komponente<select name="component"><?php foreach (SupportHelpService::COMPONENTS as $item): ?><option <?= ($record['component']??'')===$item?'selected':'' ?>><?= $esc($item) ?></option><?php endforeach ?></select></label>
   <label>Status<select name="incident_status"><?php foreach (SupportHelpService::INCIDENT_STATUS as $key=>$label): ?><option value="<?= $key ?>" <?= ($record['status']??'')===$key?'selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?></select></label>
  <?php endif ?>
  <?php if (in_array($tab,['articles','incidents'],true)): ?><label class="hc-check"><input name="published" type="checkbox" value="1" <?= !empty($record['published'])?'checked':'' ?>>Veröffentlichen</label><?php endif ?>
 <?php endif ?>
 <button class="hc-button">Speichern</button>
 </form></details>
<?php endforeach ?>
<?php if (!$rows): ?><p>Es sind keine Einträge vorhanden.</p><?php endif ?>
</div></section>
<?php if ($tab === 'categories'): ?>
 <section class="hc-card"><h2>Öffentliche Kontaktkategorien</h2><div class="hc-body">
 <?php foreach (SupportHelpService::db($db,'SELECT * FROM rmd_support_contact_category ORDER BY label') as $record): ?>
 <form class="hc-row hc-form" method="post"><?= $hidden ?><input type="hidden" name="op" value="contact_category"><input type="hidden" name="record" value="<?= $esc($record['kind']) ?>">
 <label>Beschriftung<input name="title" value="<?= $esc($record['label']) ?>" maxlength="100" required></label>
 <label class="hc-check"><input type="checkbox" name="active" value="1" <?= $record['active']?'checked':'' ?>>Im Formular verfügbar</label><button class="hc-button hc-secondary">Speichern</button>
 </form>
 <?php endforeach ?>
 </div></section>
<?php endif ?>
<?php elseif ($tab === 'stats'):
$scope = $legal ? '1=1' : "(C.kind IS NULL OR C.kind NOT IN ('privacy','legal'))";
$days = max(7,min(365,(int)($_GET['days'] ?? 30)));
$since = getNowAsTimestamp()-$days*86400;
$stats = SupportHelpService::db($db,"SELECT COUNT(T.id) AS total,COUNT(C.id) AS guests,
    COUNT(CASE WHEN T.status IN ('geschlossen','abgelehnt') THEN 1 END) AS closed,
    AVG(CASE WHEN H.first_reply>=T.created_at THEN H.first_reply-T.created_at END) AS reply_seconds,
    SUM(COALESCE(H.reopened,0)) AS reopened
    FROM support_ticket T LEFT JOIN rmd_support_contact C ON C.ticket_id=T.id
    LEFT JOIN (SELECT ticket_id,MIN(CASE WHEN event='reply' AND admin_id>0 THEN created_at END) AS first_reply,
          SUM(event='reopened') AS reopened FROM rmd_support_history GROUP BY ticket_id) H ON H.ticket_id=T.id
    WHERE ".$scope." AND T.created_at>=?",[$since])[0];
$grouped = SupportHelpService::db($db,"SELECT T.category,C.kind,COUNT(*) AS total FROM support_ticket T
    LEFT JOIN rmd_support_contact C ON C.ticket_id=T.id WHERE ".$scope." AND T.created_at>=?
    GROUP BY T.category,C.kind ORDER BY total DESC",[$since]);
?>
<section class="hc-card"><h2>Supportstatistik</h2><div class="hc-body">
<form class="hc-search" method="get"><input type="hidden" name="site" value="support-tickets-admin"><input type="hidden" name="desk" value="stats">
<label>Zeitraum in Tagen<input type="number" name="days" min="7" max="365" value="<?= $days ?>"></label><button class="hc-button">Anzeigen</button></form>
<dl class="hc-facts">
 <div><dt>Eingegangen</dt><dd><?= (int)$stats['total'] ?></dd></div>
 <div><dt>Davon extern</dt><dd><?= (int)$stats['guests'] ?></dd></div>
 <div><dt>Abgeschlossen</dt><dd><?= (int)$stats['closed'] ?></dd></div>
 <div><dt>Wiedereröffnungen</dt><dd><?= (int)$stats['reopened'] ?></dd></div>
 <div><dt>Ø Zeit bis zur protokollierten Teamantwort</dt><dd><?= $stats['reply_seconds']===null ? 'Keine protokollierten Antworten' : $esc(number_format($stats['reply_seconds']/3600,1,',','.').' Std.') ?></dd></div>
</dl>
<h3>Anfragen nach Kategorie</h3>
<?php foreach ($grouped as $group): ?><div class="hc-row"><span><?= $esc($group['kind'] ? (SupportHelpService::CATEGORIES[$group['kind']] ?? $group['kind']) : SupportTicketDataService::resolveCategoryLabel($db,$group['category'])) ?></span><strong><?= (int)$group['total'] ?></strong></div><?php endforeach ?>
</div></section>
<?php else:
$scope = $legal ? '1=1' : "(C.kind IS NULL OR C.kind NOT IN ('privacy','legal'))";
$conditions = [$scope];
$conditions[] = match ($tab) {
    'managers'=>'C.id IS NULL', 'external'=>'C.id IS NOT NULL',
    'feedback'=>"(T.category='verbesserung' OR C.kind='feedback')",
    'legal'=>"C.kind IN ('privacy','legal')", default=>'1=1',
};
$join = ' FROM support_ticket T LEFT JOIN rmd_support_contact C ON C.ticket_id=T.id';
$metrics = SupportHelpService::db($db,"SELECT COUNT(CASE WHEN T.status='offen' THEN 1 END) AS opened,
    COUNT(CASE WHEN T.status IN ('in_bearbeitung','rueckfrage') THEN 1 END) AS working,COUNT(C.id) AS external_count,
    COUNT(CASE WHEN T.priority='hoch' AND T.status NOT IN ('geschlossen','abgelehnt') THEN 1 END) AS urgent".$join.' WHERE '.$scope)[0];
$search = mb_substr(trim((string)($_GET['q'] ?? '')),0,100);
$status = (string)($_GET['status'] ?? '');
$params = [];
if ($search !== '') { $conditions[] = "LOCATE(?,CONCAT('RMD-',T.id,' ',COALESCE(C.subject,T.title)))>0"; $params[] = $search; }
if (in_array($status,SupportTicketDataService::statuses(),true)) { $conditions[] = 'T.status=?'; $params[] = $status; }
$priority = (string)($_GET['priority'] ?? '');
if (in_array($priority,SupportTicketDataService::priorities(),true)) { $conditions[] = 'T.priority=?'; $params[] = $priority; }
$league = max(0,(int)($_GET['league'] ?? 0));
if ($league) { $conditions[] = 'T.liga_id=?'; $params[] = $league; }
$category = (string)($_GET['category'] ?? '');
$categoryOptions = SupportTicketDataService::categoryOptions($db);
if (isset($categoryOptions[$category])) { $conditions[] = 'T.category=?'; $params[] = $category; }
$since = (string)($_GET['since'] ?? '');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$since) && ($timestamp=strtotime($since.' 00:00:00'))) {
    $conditions[] = 'T.created_at>=?'; $params[] = $timestamp;
}
$where = ' WHERE '.implode(' AND ',$conditions);
$total = (int)SupportHelpService::db($db,'SELECT COUNT(*) AS result'.$join.$where,$params)[0]['result'];
$page = max(1,min(max(1,(int)ceil($total/25)),(int)($_GET['pg'] ?? 1)));
$rows = SupportHelpService::db($db,'SELECT T.id,T.status,T.priority,T.created_at,T.assignment_team,T.category,
    COALESCE(C.subject,T.title) AS title,C.kind,U.nick'.$join.' LEFT JOIN user U ON U.id=T.user_id'.$where.
    ' ORDER BY T.last_reply_at DESC,T.id DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
?>
<div class="hc-metrics">
<?php foreach (['opened'=>'Offen','working'=>'In Bearbeitung','external_count'=>'Externe Anfragen','urgent'=>'Dringend'] as $key=>$label): ?><div class="hc-metric"><div><strong><?= (int)$metrics[$key] ?></strong><?= $label ?></div></div><?php endforeach ?>
</div>
<section class="hc-card"><h2><?= $esc($tabs[$tab]) ?></h2><div class="hc-body">
<form class="hc-search" method="get"><input type="hidden" name="site" value="support-tickets-admin"><input type="hidden" name="desk" value="<?= $esc($tab) ?>">
 <label>Suche<input type="search" name="q" value="<?= $esc($search) ?>"></label>
 <label>Status<select name="status"><option value="">Alle</option><?php foreach(SupportTicketDataService::statuses() as $value): ?><option value="<?= $value ?>" <?= $status===$value?'selected':'' ?>><?= $esc($i18n->getMessage('support_ticket_status_'.$value)) ?></option><?php endforeach ?></select></label>
 <label>Priorität<select name="priority"><option value="">Alle</option><?php foreach(SupportTicketDataService::priorities() as $value): ?><option value="<?= $value ?>" <?= $priority===$value?'selected':'' ?>><?= $esc($i18n->getMessage('support_ticket_priority_'.$value)) ?></option><?php endforeach ?></select></label>
 <label>Kategorie<select name="category"><option value="">Alle</option><?php foreach ($categoryOptions as $key=>$label): ?><option value="<?= $esc($key) ?>" <?= $category===$key?'selected':'' ?>><?= $esc($label) ?></option><?php endforeach ?></select></label>
 <label>Liga<select name="league"><option value="0">Alle</option><?php foreach (SupportTicketDataService::getLeaguesForFilter($db) as $entry): ?><option value="<?= (int)$entry['id'] ?>" <?= $league===(int)$entry['id']?'selected':'' ?>><?= $esc($entry['name']) ?></option><?php endforeach ?></select></label>
 <label>Eingegangen ab<input type="date" name="since" value="<?= $esc($since) ?>"></label>
 <button class="hc-button">Filtern</button>
</form>
<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Anfrage</th><th>Herkunft</th><th>Zuständigkeit</th><th>Status</th><th>Priorität</th><th>Eingegangen</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr>
 <td><small>RMD-<?= (int)$row['id'] ?></small><br><a href="<?= $esc($base.'&tid='.$row['id']) ?>"><?= $esc($row['title']) ?></a></td>
 <td><?= $row['kind'] ? 'Extern · '.$esc(SupportHelpService::CATEGORIES[$row['kind']] ?? $row['kind']) : 'Manager · '.$esc($row['nick'] ?? '–') ?></td>
 <td><?= $esc($row['assignment_team'] ?: 'Support') ?></td>
 <td><span class="hc-tag <?= $esc($row['status']) ?>"><?= $esc($i18n->getMessage('support_ticket_status_'.$row['status'])) ?></span></td>
 <td><?= $esc($i18n->getMessage('support_ticket_priority_'.$row['priority'])) ?></td><td><?= $esc(date('d.m.Y H:i',(int)$row['created_at'])) ?></td>
</tr><?php endforeach ?>
<?php if (!$rows): ?><tr><td colspan="6">Keine Anfragen für diese Auswahl.</td></tr><?php endif ?>
</tbody></table></div>
<div class="hc-actions"><span><?= $total ?> Anfragen · Seite <?= $page ?></span>
<?php foreach ([-1=>'Zurück',1=>'Weiter'] as $offset=>$label): if ($page+$offset<1||($page+$offset-1)*25 >= $total) continue;
echo '<a class="hc-button hc-secondary" href="'.$esc($link($tab).'&'.http_build_query(['q'=>$search,'status'=>$status,'priority'=>$priority,'category'=>$category,'league'=>$league,'since'=>$since,'pg'=>$page+$offset])).'">'.$label.'</a>'; endforeach ?>
</div></div></section>
<?php endif ?>
</section>

