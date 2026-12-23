<?php
if (!defined('BASE_FOLDER')) exit;
if (empty($admin['r_admin']) && empty($admin['r_daten'])) {
    echo createErrorMessage(getMessage('alert_error_title'),getMessage('error_access_denied'),true);
    return;
}
?>
<h1>Fanshop-Diagnose</h1>
<p><a href="?site=fanshop_product">Produkte und Freischaltungen</a> · <a href="?site=fanshop_collection">Kollektionen</a> · <a href="?site=fanshop_special_edition">Sondereditionen</a> · <a href="?site=fanshop_player_presentation">Spielerpräsentationen</a></p>
<?php if (!MerchandisingService::ready($db)): ?>
<p>Die Fanshop-Diagnose erscheint nach Migration 202611260009.</p>
<?php return; endif;
$club=max(0,(int)($_GET['club']??0));
$token=$_SESSION['fanshop_admin_token']??=bin2hex(random_bytes(32));
$notice='';
$editions=MerchandisingService::rows($db,'SELECT id,name FROM fanshop_special_editions WHERE is_active=1 ORDER BY name');
if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    try {
        if (!empty($admin['r_demo']) || !is_string($_POST['fanshop_admin_token']??null)
            || !hash_equals($token,$_POST['fanshop_admin_token'])) throw new RuntimeException('Fehlende Berechtigung oder Formularbestätigung.');
        $club=(int)($_POST['club']??0);
        $edition=(int)($_POST['edition']??0);
        $source=mb_substr(trim((string)($_POST['source']??'')),0,180);
        $date=(string)($_POST['date']??'');
        $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        $now=getNowAsTimestamp();
        if (!$parsed || $parsed->format('Y-m-d')!==$date || $parsed->getTimestamp()>$now || $parsed->getTimestamp()<$now-45*86400
            || $source==='' || !isset(array_column($editions,null,'id')[$edition])
            || !MerchandisingService::rows($db,"SELECT id FROM verein WHERE id=$club AND nationalteam='0'")) {
            throw new RuntimeException('Verein, Edition, gültiges Datum der letzten 45 Spielwelttage und Quellenangabe sind erforderlich.');
        }
        $automatic=array_column(MerchandisingService::campaigns($db,$club)['edition'],null,'id')[$edition]['event']??0;
        if ($automatic>0) throw new RuntimeException('Für diese Edition liegt bereits ein automatisch erkanntes Ereignis vor.');
        $stmt=$db->connection->prepare('INSERT IGNORE INTO fanshop_verified_event(club_id,edition_id,occurred_at,source_label) VALUES (?,?,?,?)');
        $stmt->execute([$club,$edition,$parsed->getTimestamp(),$source]);
        $notice=$stmt->affected_rows?'Vereinsereignis bestätigt.':'Diese Quelle wurde für das Vereinsereignis bereits erfasst.';
        $stmt->close();
    } catch (Throwable $error) {
        $notice=$error->getMessage();
    }
}
$where=$club?"E.club_id=$club":"1=1";
$rows=MerchandisingService::rows($db,"SELECT E.*,V.name,COALESCE(L.units,0) units,COALESCE(L.revenue,0) revenue,
    COALESCE(K.revenue,0) booked FROM fanshop_sale_event E JOIN verein V ON V.id=E.club_id
    LEFT JOIN (SELECT club_id,channel,event_id,SUM(quantity) units,SUM(revenue) revenue FROM fanshop_sale_line GROUP BY club_id,channel,event_id) L
        USING(club_id,channel,event_id)
    LEFT JOIN (SELECT finance_idempotency_key,SUM(betrag) revenue FROM konto WHERE finance_source_system='fanshop'
        AND finance_idempotency_key LIKE 'fanshop/sale/%' GROUP BY finance_idempotency_key) K
        ON K.finance_idempotency_key=CONCAT('fanshop/sale/',E.club_id,'/',E.channel,'/',E.event_id)
    WHERE $where ORDER BY E.booked_at DESC,E.club_id LIMIT 50");
$orders=MerchandisingService::rows($db,"SELECT P.id,V.name club,A.name,P.quantity,P.cost_total,P.completes_at FROM fanshop_production P
    JOIN verein V ON V.id=P.verein_id LEFT JOIN fanshop_products A ON A.id=P.product_id WHERE ".($club?"P.verein_id=$club":"1=1")."
    ORDER BY P.completes_at LIMIT 50");
?>
<form method="get"><input name="site" type="hidden" value="fanshop-diagnostics"><label>Vereins-ID <input type="number" min="1" name="club" value="<?= $club?:'' ?>"></label><button class="btn btn-primary" type="submit">Anzeigen</button></form>
<?php if ($notice!==''): ?><p role="status"><?= escapeOutput($notice) ?></p><?php endif; ?>
<?php if (empty($admin['r_demo'])): ?>
<details><summary>Vereinsereignis für eine Sonderedition bestätigen</summary>
<p>Bestätige ein dokumentiertes Ereignis, wenn es im Spielstand keine automatische Ereignisquelle dafür gibt.</p>
<form method="post"><input type="hidden" name="fanshop_admin_token" value="<?= escapeOutput($token) ?>">
<label>Vereins-ID <input type="number" min="1" name="club" value="<?= $club?:'' ?>" required></label>
<label>Edition <select name="edition" required><?php foreach($editions as $edition): ?><option value="<?= (int)$edition['id'] ?>"><?= escapeOutput($edition['name']) ?></option><?php endforeach; ?></select></label>
<label>Datum <input type="date" name="date" max="<?= date('Y-m-d',getNowAsTimestamp()) ?>" required></label>
<label>Quellenbeleg <input type="text" name="source" maxlength="180" required></label>
<button type="submit" class="btn btn-primary">Ereignis bestätigen</button></form></details>
<?php endif; ?>
<h2>Verkäufe und Finanzabgleich</h2>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Verein</th><th>Saison-ID</th><th>Vertrieb</th><th>Stück</th><th>Umsatz</th><th>Abgleich</th></tr></thead><tbody>
<?php foreach($rows as $row): ?>
<tr><td><?= escapeOutput($row['name']) ?></td><td><?= (int)$row['season_id'] ?></td><td><?= escapeOutput(MerchandisingService::CHANNELS[$row['channel']]??$row['channel']) ?></td><td><?= number_format((int)$row['units'],0,',','.') ?></td><td><?= number_format((int)$row['revenue'],0,',','.') ?> €</td><td><?= (int)$row['revenue']===(int)$row['booked']?'Stimmt überein':'Abweichung prüfen' ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<h2>Offene Produktionsaufträge</h2>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Verein</th><th>Produkt</th><th>Stück</th><th>Kosten</th><th>Fällig</th></tr></thead><tbody>
<?php foreach($orders as $order): ?>
<tr><td><?= escapeOutput($order['club']) ?></td><td><?= escapeOutput($order['name']??'Unbekanntes Produkt') ?></td><td><?= number_format((int)$order['quantity'],0,',','.') ?></td><td><?= number_format((int)$order['cost_total'],0,',','.') ?> €</td><td><?= date('d.m.Y H:i',(int)$order['completes_at']) ?></td></tr>
<?php endforeach; ?></tbody></table></div>

