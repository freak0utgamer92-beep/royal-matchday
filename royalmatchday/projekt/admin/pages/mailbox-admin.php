<?php

if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
if (!DatabaseMigrationService::isMigrationApplied($db,'202611280001')) {
    echo '<p>Die Migration der Nachrichtenzentrale ist noch offen.</p>';
    return;
}

$token = $_SESSION['mailbox_admin_csrf'] ??= bin2hex(random_bytes(32));
$site = new PublicWebsiteService($db,$website);
$portalReady = $site->tableExists('public_site_post_details');
$operationsReady = MailboxOperations::ready($db);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($token,$_POST['csrf'])) {
        echo '<p class="alert alert-error">Bitte lade die Seite vor dem Speichern neu.</p>';
    } elseif ($operationsReady && ($_POST['operation'] ?? '') === 'campaign') {
        $request = $_SESSION['mail_campaign_nonce'] ?? '';
        unset($_SESSION['mail_campaign_nonce']);
        try {
            if (!$request || !is_string($_POST['nonce'] ?? null) || !hash_equals($request,$_POST['nonce']) || empty($_POST['campaign_confirm'])) {
                throw new InvalidArgumentException('Bitte die Zielgruppe prüfen und den Versand bestätigen.');
            }
            $number = MailboxCampaignService::enqueue($db,(int)$admin['id'],$_POST);
            echo '<p class="alert alert-success">Rundnachricht '.$number.' wurde eingeplant.</p>';
        } catch (InvalidArgumentException $e) {
            echo '<p class="alert alert-error">'.escapeOutput($e->getMessage()).'</p>';
        }
    } elseif ($operationsReady && ($_POST['operation'] ?? '') === 'retention') {
        $days = filter_input(INPUT_POST,'days',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>365]]);
        if (is_int($days) && ($days === 0 || !empty($_POST['retention_confirm']))) {
            $db->queryUpdate(['trash_days'=>$days],'mail_operation_config','id=%d',1);
            echo '<p class="alert alert-success">Aufbewahrung gespeichert.</p>';
        } else {
            echo '<p class="alert alert-error">Bitte die Aufbewahrung prüfen und die automatische Löschung bestätigen.</p>';
        }
    } elseif ($operationsReady && ($_POST['operation'] ?? '') === 'template') {
        try {
            MailboxTemplates::save($db,$_POST);
            echo '<p class="alert alert-success">Nachrichtenvorlage gespeichert.</p>';
        } catch (InvalidArgumentException $e) {
            echo '<p class="alert alert-error">'.escapeOutput($e->getMessage()).'</p>';
        }
    } elseif ($operationsReady && ($_POST['operation'] ?? '') === 'report-resolve') {
        $reportId = (int)filter_input(INPUT_POST,'report_id',FILTER_VALIDATE_INT);
        if ($reportId > 0) $db->queryUpdate(['resolved_at'=>time()],'mail_report','id=%d AND resolved_at=0',$reportId);
    } elseif ($portalReady && !empty($_POST['confirm_redispatch']) && MailboxNewsDeliveryService::queueRedispatch($db,(int)filter_input(INPUT_POST,'post',FILTER_VALIDATE_INT))) {
        echo '<p class="alert alert-success">Die erneute Zustellung wurde eingeplant.</p>';
    } else {
        echo '<p class="alert alert-error">Der Beitrag muss öffentlich veröffentlicht sein. Eine laufende Zustellung muss zuerst abgeschlossen werden.</p>';
    }
}
$ackCountSql = $operationsReady ? ",(SELECT COUNT(*) FROM mail_news_ack A JOIN briefe B ON B.id=A.message_id
        WHERE B.mail_news_post=D.post_id AND B.mail_news_dispatch=D.dispatch AND A.confirmed_at>0) AS confirmed" : '';
$deliveries = !$portalReady ? [] : $db->queryRows("SELECT D.*, P.title, P.slug,
        (P.status='published' AND P.visibility='public' AND COALESCE(X.archived,0)=0) AS live,
        (SELECT COUNT(*) FROM briefe B WHERE B.mail_news_post=D.post_id AND B.mail_news_dispatch=D.dispatch) AS delivered,
        (SELECT COUNT(*) FROM briefe B WHERE B.mail_news_post=D.post_id AND B.mail_news_dispatch=D.dispatch AND B.gelesen='1') AS opened$ackCountSql
    FROM mail_news_delivery D JOIN public_site_posts P ON P.id=D.post_id
    LEFT JOIN public_site_post_details X ON X.post_id=P.id
    ORDER BY D.post_id DESC LIMIT 50");
$campaignNonce = $_SESSION['mail_campaign_nonce'] ??= bin2hex(random_bytes(32));
$campaigns = $operationsReady ? $db->queryRows("SELECT C.id,C.subject,C.finished,C.confirm_read,
    (SELECT COUNT(*) FROM mail_campaign_receipt R WHERE R.campaign_id=C.id) AS delivered,
    (SELECT COUNT(*) FROM mail_campaign_receipt R WHERE R.campaign_id=C.id AND R.confirmed_at>0) AS confirmed
    FROM mail_campaign C ORDER BY C.id DESC LIMIT 50") : [];
$reports = $operationsReady ? $db->queryRows("SELECT id,subject,reason,body,created_at FROM mail_report WHERE resolved_at=0 ORDER BY id LIMIT 50") : [];
$templates = $operationsReady ? MailboxTemplates::all($db) : [];
$trashDays = $operationsReady ? (int)($db->queryRows('SELECT trash_days FROM mail_operation_config WHERE id=1')[0]['trash_days'] ?? 0) : 0;
$types = [
    'transfer'=>'Transferangebot','loan'=>'Leihangebot','sponsor'=>'Sponsorenangebot',
    'contract'=>'Spielervertrag','staff'=>'Mitarbeitervertrag','medical'=>'Medizinischer Bericht',
    'scouting'=>'Scoutingbericht','finance'=>'Finanzbuchung','match'=>'Spielbericht',
    'draw'=>'Pokalauslosung','fans'=>'Fanaktion','shop'=>'Fanshopereignis','stadium'=>'Stadionausbau',
    'news'=>'Offizielle Mitteilung','broadcast'=>'Rundnachricht',
];
$example = is_string($_GET['example'] ?? null) && isset($types[$_GET['example']]) ? $_GET['example'] : 'transfer';
$exampleFacts = [
    'contract'=>['Spieler'=>'Alex Beispiel','Gehalt pro Saison'=>'1.200.000 €','Laufzeit'=>'3 Saisons','Einsatzprämie'=>'40.000 €'],
    'staff'=>['Mitarbeiter'=>'Kim Beispiel','Rolle'=>'Co-Trainer','Gehalt pro Saison'=>'360.000 €','Laufzeit'=>'2 Saisons'],
    'medical'=>['Diagnose'=>'Muskelverletzung','Voraussichtlicher Ausfall'=>'8 Tage'],
    'scouting'=>['Position'=>'IV','Stärke'=>'71','Potenzial'=>'82','Bericht'=>'Auswertung nach drei Sichtungen'],
    'finance'=>['Buchung'=>'Ticketeinnahmen','Betrag'=>'+840.000 €','Zeitraum'=>'12. Spieltag'],
    'match'=>['Wettbewerb'=>'Musterliga · 12. Spieltag','Torschüsse'=>'16 : 9','Ballbesitz'=>'58 % : 42 %'],
    'draw'=>['Wettbewerb'=>'Musterpokal','Runde'=>'Viertelfinale','Auslosungstermin'=>date('d.m.Y H:i',time()+86400).' Uhr'],
    'fans'=>['Aktion'=>'Offenes Training','Teilnehmer'=>'1.240','Fanentwicklung'=>'+245'],
    'shop'=>['Artikel'=>'Heimtrikot','Lagerbestand'=>'120 Stück','Status'=>'Nachproduktion empfohlen'],
    'stadium'=>['Projekt'=>'Ausbau der Nordtribüne','Fortschritt'=>'75 %','Zusätzliche Plätze'=>'3.200'],
    'broadcast'=>['Betreff'=>'Geplante Wartung','Zielgruppe'=>'Manager der Musterliga','Priorität'=>'Wichtig'],
];
$sample = match ($example) {
    'transfer','loan' => [
        'player_card'=>['name'=>'Alex Beispiel','position'=>'LV','age'=>23,'strength'=>81,'market_value'=>12500000,'club'=>'FC Musterstadt'],
        'transfer_offer'=>['kind'=>$example==='loan'?'Leihe':'Kauf','amount'=>9000000,'total'=>9500000,'bonus'=>500000,
            'from_club'=>'SV Testhausen','resale'=>10,'loan_seasons'=>1,'salary_share'=>50,'buy_option'=>11000000],
    ],
    'sponsor'=>['sponsor_offers'=>[['name'=>'Musterpartner','slot'=>'main','guaranteed'=>12000000,'seasons'=>3,
        'deadline'=>time()+7*86400,'current'=>'open','comparison'=>['name'=>'Bisheriger Partner','base'=>10000000],
        'bonuses'=>['Pokalprämie'=>1500000]]]],
    'medical','scouting'=>['entity_card'=>['name'=>'Alex Beispiel']],
    'match'=>['match_result'=>[['name'=>'FC Musterstadt','score'=>3],['name'=>'SV Testhausen','score'=>1]]],
    'news'=>['news'=>['category'=>'Entwicklertagebuch','published_at'=>time(),'title'=>'Vorschau der nächsten Saison']],
    default=>[],
};
foreach ($exampleFacts[$example] ?? [] as $label=>$value) {
    $sample['facts'][] = ['label'=>$label,'value'=>$value];
}
?>
<link rel="stylesheet" href="../css/messages-hub.css?v=20">
<h1>Nachrichtenzentrale</h1>
<section class="well">
    <h2>Zustellung offizieller Beiträge</h2>
    <?php if (!$deliveries): ?><p>Es liegen noch keine Zustellungen vor.</p><?php else: ?>
    <table class="table table-striped">
        <thead><tr><th>Beitrag</th><th>Versand</th><th>Zugestellt</th><th>Gelesen</th><th>Bestätigt</th><th>Status</th><th>Erneut zustellen</th></tr></thead>
        <tbody>
        <?php foreach ($deliveries as $delivery): ?>
            <tr>
                <td><?= escapeOutput($delivery['title']) ?></td>
                <td><?= (int)$delivery['dispatch'] ?></td><td><?= (int)$delivery['delivered'] ?></td><td><?= (int)$delivery['opened'] ?></td><td><?= (int)($delivery['confirmed']??0) ?></td>
                <td><?= !$delivery['live'] ? 'Zurückgezogen' : ($delivery['finished'] ? 'Abgeschlossen' : 'In Zustellung') ?></td>
                <td><?php if ($delivery['live'] && $delivery['finished']): ?>
                <form method="post" action="?site=mailbox-admin">
                    <input type="hidden" name="csrf" value="<?= escapeOutput($token) ?>">
                    <input type="hidden" name="post" value="<?= (int)$delivery['post_id'] ?>">
                    <label><input type="checkbox" name="confirm_redispatch" required> Erneute Zustellung bestätigen</label>
                    <button class="btn" type="submit">Zustellung einplanen</button>
                </form>
                <?php endif ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php endif ?>
</section>

<?php if ($operationsReady): ?>
<section class="well" id="mailbox-campaigns">
    <h2>Rundnachrichten</h2>
    <form method="post" action="?site=mailbox-admin#mailbox-campaigns">
        <input type="hidden" name="csrf" value="<?= escapeOutput($token) ?>">
        <input type="hidden" name="nonce" value="<?= escapeOutput($campaignNonce) ?>">
        <input type="hidden" name="operation" value="campaign">
        <label>Titel <input name="subject" maxlength="50" required></label>
        <label>Nachricht <textarea name="body" rows="4" maxlength="6000" required></textarea></label>
        <label>Zielgruppe <select name="target">
            <option value="manager">Einzelner Manager</option><option value="club">Verein</option><option value="league">Liga</option>
            <option value="country">Land</option><option value="competition">Teilnehmer einer offiziellen Auslosung</option><option value="selection">Ausgewählte Manager</option><option value="managed">Manager mit Verein</option>
            <option value="clubless">Manager ohne Verein</option><option value="all">Alle aktiven Manager dieser Spielwelt</option>
        </select></label>
        <label>Manager-, Vereins-, Liga- oder Sendungs-ID, kommaseparierte Manager-IDs oder Land <input name="target_value" maxlength="255"></label>
        <label>Priorität <select name="priority"><option value="info">Normal</option><option value="important">Wichtig</option><option value="critical">Dringend</option></select></label>
        <label><input type="checkbox" name="confirm_read"> Lesebestätigung anfordern</label>
        <label><input type="checkbox" name="campaign_confirm" required> Zielgruppe und Versand bestätigen</label>
        <button class="btn btn-primary" type="submit">Zustellung einplanen</button>
    </form>
    <?php if ($campaigns): ?>
    <table class="table table-striped"><thead><tr><th>Titel</th><th>Status</th><th>Zugestellt</th><th>Bestätigt</th></tr></thead><tbody>
        <?php foreach ($campaigns as $c): ?><tr><td><?= escapeOutput($c['subject']) ?></td><td><?= $c['finished']?'Abgeschlossen':'In Zustellung' ?></td>
            <td><?= (int)$c['delivered'] ?></td><td><?= $c['confirm_read']?(int)$c['confirmed']:'–' ?></td></tr><?php endforeach ?>
    </tbody></table>
    <?php endif ?>
</section>
<section class="well" id="mailbox-reports">
    <h2>Gemeldete Nachrichten</h2>
    <?php if (!$reports): ?><p>Keine offenen Meldungen.</p><?php endif ?>
    <?php foreach ($reports as $report): ?>
        <details><summary><?= escapeOutput($report['subject']) ?> · <?= date('d.m.Y H:i',(int)$report['created_at']) ?></summary>
        <p><?= escapeOutput($report['reason']) ?></p><p style="white-space:pre-wrap"><?= escapeOutput($report['body']) ?></p>
        <form method="post" action="?site=mailbox-admin#mailbox-reports">
            <input type="hidden" name="csrf" value="<?= escapeOutput($token) ?>"><input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
            <button class="btn" type="submit" name="operation" value="report-resolve">Prüfung abschließen</button>
        </form></details>
    <?php endforeach ?>
</section>
<section class="well" id="mailbox-templates">
    <h2>Optionale Nachrichtenvorlagen</h2>
    <?php foreach (MailboxTemplates::OPTIONAL as $key=>$label):
        $row=$templates[$key]??[]; ?>
        <details><summary><?= escapeOutput($label) ?></summary>
        <form method="post" action="?site=mailbox-admin#mailbox-templates">
            <input type="hidden" name="csrf" value="<?= escapeOutput($token) ?>">
            <input type="hidden" name="category" value="<?= escapeOutput($key) ?>">
            <label><input type="checkbox" name="template_enabled"<?= ($row['enabled']??1)?' checked':'' ?>> Zustellung möglich</label>
            <label>Betreff <input name="subject_format" maxlength="160" placeholder="{subject}" value="<?= escapeOutput($row['subject_format']??'') ?>"></label>
            <label>Text <textarea name="body_format" maxlength="3000" placeholder="{text}"><?= escapeOutput($row['body_format']??'') ?></textarea></label>
            <p>Die Platzhalter übernehmen den Betreff und den tatsächlichen Ereignistext.</p>
            <button class="btn" name="operation" value="template" type="submit">Vorlage speichern</button>
        </form></details>
    <?php endforeach ?>
</section>
<section class="well" id="mailbox-retention">
    <h2>Papierkorb-Aufbewahrung</h2>
    <form method="post" action="?site=mailbox-admin#mailbox-retention">
        <input type="hidden" name="csrf" value="<?= escapeOutput($token) ?>">
        <label>Tage im Papierkorb <input name="days" type="number" min="0" max="365" value="<?= $trashDays ?>" required></label>
        <p>0 deaktiviert die automatische Löschung. Verwaltungsmitteilungen mit Zustellnachweis werden aufbewahrt.</p>
        <label><input type="checkbox" name="retention_confirm"> Automatische Löschung nach Frist erlauben</label>
        <button class="btn" type="submit" name="operation" value="retention">Aufbewahrung speichern</button>
    </form>
</section>
<?php endif ?>
<section class="well">
    <h2>Teststudio</h2>
    <form method="get">
        <input type="hidden" name="site" value="mailbox-admin">
        <label for="mailbox-example">Nachrichtenvorlage</label>
        <select id="mailbox-example" name="example">
            <?php foreach ($types as $key=>$label): ?>
                <option value="<?= escapeOutput($key) ?>"<?= $key===$example?' selected':'' ?>><?= escapeOutput($label) ?></option>
            <?php endforeach ?>
        </select>
        <button type="submit" class="btn">Vorschau anzeigen</button>
    </form>
    <div class="clubmail" style="background:white;border-radius:12px">
        <?= $website->getTemplateEngine($i18n)->loadTemplate('blocks/message-details')->render([
            'in_mailbox'=>true,'mailbox_preview_only'=>true,
            'message'=>['subject'=>$types[$example],'inbox_sender_initial'=>'QA','sender_name'=>'Teststudio','recipient_name'=>'Testkonto',
                'inbox_content_visible'=>'Testdaten für die Vorschau. Diese Nachricht wird nicht zugestellt.',
                'date'=>time(),'inbox_structured'=>$sample,'inbox_offer_status'=>'Offen'],
        ]) ?>
    </div>
</section>
