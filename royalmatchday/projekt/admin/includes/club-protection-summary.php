<?php

$protection=ClubProtectionService::report($db,(int)$protectionClubId);
if (!$protection) return;
$protectionTitles=[''=>'Managergeführt','vacant'=>'Managerlos – Finanz- und Vertragsschutz aktiv',
    'background'=>'Hintergrundverein – Finanz- und Vertragsschutz aktiv'];
$protectMoney=static fn($amount):string => $amount===null?'—':number_format((float)$amount,0,',','.').' €';
?>
<section class="ac-settings-card" id="club-protection">
    <h2>Finanz- und Vertragsschutz</h2>
    <p><strong><?= escapeOutput($protectionTitles[$protection['reason']]??'—') ?></strong></p>
    <dl class="ac-entity-field-grid">
        <div><dt>Aktueller Kontostand</dt><dd><?= $protectMoney($protection['balance']) ?></dd></div>
        <?php if (!empty($protection['started_at'])): ?>
        <div><dt>Schutzbeginn</dt><dd><?= date('d.m.Y H:i',(int)$protection['started_at']) ?></dd></div>
        <div><dt>Dauer in Spielwelttagen</dt><dd><?= max(0,(int)floor((getNowAsTimestamp()-(int)$protection['started_at'])/86400)) ?></dd></div>
        <div><dt>Kontostand bei Schutzbeginn</dt><dd><?= $protectMoney($protection['starting_balance']) ?></dd></div>
        <div><dt>Erfasste ausgesetzte Gehaltskosten</dt><dd><?= $protectMoney($protection['costs']['salary']??0) ?></dd></div>
        <div><dt>Erfasste ausgesetzte automatische Kosten</dt><dd><?= $protectMoney($protection['costs']['operating']??0) ?></dd></div>
        <div><dt>Vom System übernommene Verbandssteuer</dt><dd><?= $protectMoney($protection['tax']) ?></dd></div>
        <div><dt>Erhaltene Prämien</dt><dd><?= $protectMoney($protection['income']['prizes']) ?></dd></div>
        <div><dt>Sonstige Einnahmen</dt><dd><?= $protectMoney((int)$protection['income']['income']-(int)$protection['income']['prizes']) ?></dd></div>
        <?php endif ?>
    </dl>
    <?php if (!empty($protection['started_at'])): ?>
        <p>Ausgesetzte Beträge dienen der Übersicht. Daraus entstehen keine Forderungen.</p>
        <details><summary>Eingefrorene Vertragsrestlaufzeiten</summary>
            <ul><?php foreach ($protection['contracts'] as $term): ?>
                <li><?= (int)$term['players'] ?> Spieler · <?= $term['remaining']===null?'Restlaufzeit unbekannt':((int)$term['remaining']).($term['unit']==='days'?' Kalendertag(e)':' Saison(en)') ?></li>
            <?php endforeach ?>
            <?php foreach ($protection['staff'] as $term): ?>
                <li><?= (int)$term['employees'] ?> Mitarbeiter · <?= (int)$term['remaining'] ?> Saison(en)</li>
            <?php endforeach ?></ul>
        </details>
    <?php endif ?>
</section>
