<?php

$stadiumQuery = [RmdSpotlightService::class, 'query'];
if (($_POST['stadium_economy_action'] ?? '') === 'vip') {
    $capacity = filter_var($_POST['vip_seats_per_unit'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>64]]);
    if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        http_response_code(403);
        echo createErrorMessage('Aktion konnte nicht bestätigt werden', 'Öffne das Formular erneut.', true);
    } elseif ($capacity !== false) {
        $stadiumQuery($db, 'UPDATE stadion SET rmd_vip_seats_per_unit=? WHERE id=?', [$capacity,$id]);
        echo createSuccessMessage('VIP-Kapazität gespeichert', '', true);
    } else {
        echo createErrorMessage('VIP-Kapazität prüfen', 'Gib 1 bis 64 Plätze pro Loge ein.', true);
    }
}
$vip = $stadiumQuery($db, 'SELECT p_vip,rmd_vip_seats_per_unit FROM stadion WHERE id=?', [$id])[0] ?? null;
if (!$vip) return;
?>
<section class="ac-settings-card" id="stadium-vip">
    <h2>VIP-Logen und Plätze</h2>
    <p><?= (int)$vip['p_vip'] ?> Logen · <?= (int)$vip['p_vip']*(int)$vip['rmd_vip_seats_per_unit'] ?> VIP-Plätze insgesamt.
       Eintrittspreise gelten pro Platz. Der Preis für alle Plätze einer Loge entspricht dem Einzelpreis mal Platzzahl.</p>
    <form method="post" action="?site=manage&amp;entity=stadium&amp;show=edit&amp;id=<?= (int)$id ?>#stadium-vip" data-admin-no-savebar>
        <input type="hidden" name="admincenter_csrf" value="<?= escapeOutput($acCsrf) ?>">
        <label>Plätze pro VIP-Loge <input class="form-control" type="number" name="vip_seats_per_unit" min="1" max="64" required value="<?= (int)$vip['rmd_vip_seats_per_unit'] ?>"></label>
        <button class="btn btn-primary" type="submit" name="stadium_economy_action" value="vip">VIP-Kapazität speichern</button>
    </form>
</section>
