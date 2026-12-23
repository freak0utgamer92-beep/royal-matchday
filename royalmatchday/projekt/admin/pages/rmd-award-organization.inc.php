<?php
$awardPolicy = RmdHybridAwards::settings($db);
$awardToggles = [
    'enabled'=>'Liga-Abstimmungen aktiv', 'auto_create'=>'Liga-Abstimmungen automatisch anlegen',
    'auto_missing'=>'Ohne zuständigen Ligaleiter oder Ligadirektor automatisch übernehmen',
    'auto_deadline'=>'Bei verpasster Frist automatisch übernehmen','auto_results'=>'Ergebnisse automatisch auswerten',
    'auto_fmtv'=>'Liga-Awards automatisch für fmTV vorbereiten',
    'publish_manager_ballots'=>'Manager-Stimmzettel in neuen Top-3-Wahlen nach der Gala namentlich veröffentlichen',
];
$awardNumbers = [
    'review_hours'=>['Prüffrist (Stunden)',1,336],
    'vote_hours'=>['Wahldauer (Stunden)',1,336],'reminder_hours'=>['Erinnerung vor Ablauf (Stunden, 0 deaktiviert)',0,336],
];
$awardNewsrooms = $query("SHOW TABLES LIKE 'media_newsroom'") ? $query('SELECT N.id,N.name,S.country,S.region,S.conflict_club
    FROM media_newsroom N LEFT JOIN rmd_award_media_scope S ON S.newsroom_id=N.id WHERE N.enabled=1 ORDER BY N.name') : [];
$awardSlots = $query('SELECT P.*,L.name AS league,C.name AS season,A.released,A.starts_at,A.ends_at,A.publish_at,
    U.nick AS manager,X.settled_at,G.show_id FROM rmd_award_schedule P JOIN liga L ON L.id=P.league_id
    JOIN season_cycle C ON C.id=P.cycle_id
    LEFT JOIN rmd_award_ballot A ON A.id=P.ballot_id LEFT JOIN user U ON U.id=P.responsible_id
    LEFT JOIN rmd_award_closed X ON X.ballot_id=A.id LEFT JOIN rmd_award_gala G ON G.ballot_id=A.id
    WHERE C.status=\'active\' ORDER BY L.name,P.period_end DESC,P.category');
?>
<details class="ac-settings-card">
    <summary>Liga-Automatik und Wahlregeln</summary>
    <p>Neue Trainer- und Transfer-Awards zählen die gültigen Stimmen der Community. Ohne gültige Stimme bleibt die Wahl ohne Sieger. Bereits freigegebene Abstimmungen behalten ihre veröffentlichten Regeln.</p>
    <form method="post" action="<?=acEsc($url)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <?php foreach ($awardToggles as $key=>$label): ?>
                <label class="ac-checkbox"><input type="checkbox" name="<?=acEsc($key)?>" <?=$awardPolicy[$key] ? 'checked' : ''?>> <?=acEsc($label)?></label>
            <?php endforeach; ?>
            <?php foreach ($awardNumbers as $key=>[$label,$min,$max]): ?>
                <label><?=acEsc($label)?><input type="number" name="<?=acEsc($key)?>" min="<?=$min?>" max="<?=$max?>" value="<?=(int)$awardPolicy[$key]?>" required></label>
            <?php endforeach; ?>
            <label>Eigene Transfers
                <select name="transfer_conflict"><?php foreach (['both'=>'Kauf und Verkauf sperren','buyer'=>'Nur Kauf sperren','none'=>'Eigene Transfers erlauben'] as $value=>$label): ?>
                    <option value="<?=acEsc($value)?>" <?=$awardPolicy['transfer_conflict']===$value ? 'selected' : ''?>><?=acEsc($label)?></option>
                <?php endforeach; ?></select>
            </label>
        </div>
        <button class="btn btn-primary" name="award_operation" value="policy">Wahlregeln speichern</button>
    </form>
</details>
<details class="ac-settings-card">
    <summary>Journalisten und geografische Zuordnung</summary>
    <p>Aktive Journalisten werden aus den vorhandenen Medien ausgewählt. Die Zuordnung gilt für die Redaktion. Der Konfliktverein schließt betroffene Kandidaten für deren Journalisten aus.</p>
    <?php if ($awardNewsrooms): ?>
        <form method="post" action="<?=acEsc($url)?>">
            <?=acActionField($acCsrf)?>
            <div class="ac-settings-grid">
                <label>Redaktion<select name="newsroom" required><?php foreach ($awardNewsrooms as $room): ?>
                    <option value="<?=(int)$room['id']?>"><?=acEsc($room['name'].($room['country'] || $room['region'] ? ' · '.$room['country'].' '.$room['region'] : '').($room['conflict_club'] ? ' · Vereins-ID '.$room['conflict_club'] : ''))?></option>
                <?php endforeach; ?></select></label>
                <label>Land<select name="media_country"><option value="">International</option><?php foreach ($countries as $country): ?><option><?=acEsc($country)?></option><?php endforeach; ?></select></label>
                <label>Kontinent<input name="media_region" maxlength="40"></label>
                <label>Vereins-ID bei Interessenkonflikt<input name="conflict_club" type="number" min="0" value="0"></label>
            </div>
            <button class="btn btn-primary" name="award_operation" value="media_scope">Redaktion zuordnen</button>
        </form>
    <?php else: ?><p>Im Medienzentrum sind keine aktiven Redaktionen verfügbar.</p><?php endif; ?>
    <form method="post" action="<?=acEsc($url)?>">
        <?=acActionField($acCsrf)?>
        <div class="ac-settings-grid">
            <label>Liga-Land<select name="league_country" required><?php foreach ($countries as $country): ?><option><?=acEsc($country)?></option><?php endforeach; ?></select></label>
            <label>Kontinent des Liga-Lands<input name="league_region" maxlength="40" required></label>
        </div>
        <button class="btn btn-secondary" name="award_operation" value="country_region">Liga-Land zuordnen</button>
    </form>
</details>
<details class="ac-settings-card" <?=$awardSlots ? 'open' : ''?>>
    <summary>Organisation pro Liga</summary>
    <?php if (!$awardSlots): ?><p>Für die aktive Saison sind noch keine Liga-Awards eingeplant.</p><?php else: ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Liga und Saison</th><th>Award</th><th>Zuständigkeit</th><th>Prüffrist</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($awardSlots as $slot): ?>
            <tr>
                <td><?=acEsc($slot['league'].' · '.$slot['season'])?></td>
                <td><?php if ($slot['ballot_id']): ?><a href="<?=acEsc($url.'&id='.$slot['ballot_id'])?>"><?php endif; ?><?=acEsc(RmdCommunityAwards::CATEGORIES[$slot['category']] ?? $slot['category'])?><?php if ($slot['ballot_id']): ?></a><?php endif; ?></td>
                <td><?=acEsc($slot['manager'] ?: 'System')?></td>
                <td><?=date('d.m.Y H:i',(int)$slot['deadline'])?></td>
                <td><?= $slot['settled_at'] ? 'Ausgewertet' : ($slot['released'] ? (time() < $slot['ends_at'] ? 'Freigegeben' : 'Wahl beendet') : ($slot['status']==='review' ? 'In Prüfung' : 'Geplant')) ?>
                    <?php if ($slot['show_id']): ?> · fmTV<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</details>
