<?php
if (empty($admin['r_admin'])) {
    echo createErrorMessage(getMessage('alert_error_title'),getMessage('error_access_denied'),true);
    return;
}
$db = DbConnection::getInstance();
$id = max(0,(int)($_REQUEST['stadium_id'] ?? 0));
$token = $_SESSION['admin_stadium_center_token'] ??= bin2hex(random_bytes(32));
echo '<h1>Stadionverwaltung</h1><div class="well">';
$sections = [
    'Stadionstammdaten und offizielle Bilder'=>'?site=manage&entity=stadium',
    'Stadiongrenzen, Baukosten, Wartung und Sponsoring'=>'?site=all_settings',
    'Finalbewerbungen und Vergaben'=>'?site=stadium-final-hosting',
];
foreach ($sections as $label=>$url) echo '<p><a href="' . escapeOutput($url) . '">' . escapeOutput($label) . '</a></p>';
echo '</div>';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$admin['r_demo']) {
    $submitted = $_POST['stadium_admin_token'] ?? '';
    if (!is_string($submitted) || !hash_equals($token,$submitted)) {
        echo '<p class="alert alert-error">Bitte öffne das Formular erneut.</p>';
        return;
    }
    $raw = $_POST['opened_year'] ?? '';
    $year = $raw === '' ? null : filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1800,'max_range'=>(int)date('Y')+10]]);
    if (!$id || $year === false) {
        echo '<p class="alert alert-error">Bitte prüfe Stadion und Baujahr.</p>';
    } else {
        $c = $db->connection;
        $stmt = $c->prepare('INSERT INTO stadium_center_layout(stadium_id,opened_year) SELECT id,? FROM stadion WHERE id=?
            ON DUPLICATE KEY UPDATE opened_year=VALUES(opened_year),revision=revision+1');
        $stmt->bind_param('ii',$year,$id);
        $stmt->execute();
        $stmt->close();
        echo '<p class="alert alert-success">Baujahr gespeichert.</p>';
    }
}
echo '<form method="get" class="form-inline"><input type="hidden" name="site" value="stadium-center"><label>Stadion-ID <input type="number" name="stadium_id" min="1" value="' . ($id ?: '') . '"></label> <button class="btn">Stadion öffnen</button></form>';
if (!$id) return;
$r = $db->querySelect('name,picture,p_steh,p_sitz,p_haupt_steh,p_haupt_sitz,p_vip','stadion','id=%d',[$id],1);
$stadium = $r->fetch_assoc();
$r->free();
if (!$stadium) {
    echo '<p class="alert">Das Stadion wurde nicht gefunden.</p>';
    return;
}
$layout = StadiumCenterLayout::decodeForView(StadiumCenterLayout::load($db,$id));
echo '<h2>' . escapeOutput($stadium['name']) . '</h2>';
echo '<p>Offizielles Bild ' . escapeOutput($stadium['picture'] ?: 'Nicht hinterlegt') . ' · Managerbild '
    . escapeOutput($layout['image'] ?: 'Nicht hinterlegt') . '</p>';
echo '<p>Bauliche Kapazität ' . number_format(array_sum(StadiumCenterLayout::baseline($stadium)),0,',','.') . ' Plätze</p>';
if (!$admin['r_demo']) {
    echo '<form method="post"><input type="hidden" name="site" value="stadium-center"><input type="hidden" name="stadium_id" value="' . $id . '">';
    echo '<input type="hidden" name="stadium_admin_token" value="' . $token . '"><label>Baujahr <input type="number" name="opened_year" min="1800" max="'
        . ((int)date('Y')+10) . '" value="' . (int)($layout['opened_year'] ?? 0 ?: '') . '"></label> <button class="btn btn-primary">Baujahr speichern</button></form>';
}
