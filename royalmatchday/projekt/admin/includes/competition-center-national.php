<?php
$ccNational = $ccData->templates()['national_cup'] ?? [];
$ccCupSeasons = [];
if ($ccCycle && $ccData->has('competition_season') && $ccData->has('saison','season_cycle_id')) {
    $rows = $ccData->rows("SELECT C.config_id,C.cup_name,C.participant_count,C.status,
        (SELECT P.pokalrunde FROM spiel P WHERE P.saison_id=C.season_id AND P.pokalname=C.cup_name
            AND P.berechnet='0' ORDER BY P.datum,P.id LIMIT 1) AS next_round
        FROM competition_season C JOIN saison S ON S.id=C.season_id
        WHERE S.season_cycle_id=? ORDER BY C.id DESC", [$ccCycle]);
    foreach ($rows as $record) $ccCupSeasons[(int)$record['config_id']] ??= $record;
}
?>
<section class="cc-card">
    <h2>Nationale Pokale der Zielstruktur</h2>
    <?php if (!$ccNational): ?>
        <p class="cc-empty">Die Zielkonfiguration wird mit Migration 202612100003 eingerichtet. Die bestehenden Pokalregeln können unten geöffnet werden.</p>
    <?php else: ?>
        <div class="cc-grid">
        <?php foreach ($ccNational as $code=>$record):
            $cup = $ccCupSeasons[(int)$record['id']] ?? null;
            ?>
            <article class="cc-card">
                <h3><span class="cc-flag"><?= escapeOutput($code) ?></span> <?= escapeOutput($record['rules']['national_cup']) ?></h3>
                <p class="cc-muted"><?= escapeOutput($record['rules']['country']??$record['country_name']) ?></p>
                <?php if ($cup): ?>
                    <p><?= (int)$cup['participant_count'] ?> gemeldete Teilnehmer</p>
                    <?php if (!empty($cup['next_round'])): ?><p>Nächste Runde · <?= escapeOutput($cup['next_round']) ?></p><?php endif ?>
                    <?php if ($cup['cup_name']!==$record['rules']['national_cup']): ?>
                        <p class="cc-muted">Saisonname · <?= escapeOutput($cup['cup_name']) ?></p>
                    <?php endif ?>
                <?php else: ?><p class="cc-muted">Für diese Saison liegt noch keine Pokalmeldung vor.</p><?php endif ?>
                <a class="cc-button cc-secondary" href="<?= escapeOutput($ccUrl('national',$ccParams+['config_id'=>(int)$record['id']]).'#cc-cup-settings') ?>">Pokalregeln öffnen</a>
            </article>
        <?php endforeach ?>
        </div>
    <?php endif ?>
</section>

