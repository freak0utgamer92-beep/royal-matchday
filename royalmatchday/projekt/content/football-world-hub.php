<?php
    $historyRows=[];
    $seriesRows=$data['observatory'] ?? [];
    foreach ($seriesRows as $item) {
        $historyRows[]=[$a($url('history',['cycle'=>$item['cycle_id']]),$item['name']),$n($item['clubs']),$money($item['value'])];
        if (!$public) $historyRows[array_key_last($historyRows)][]=$money($item['average_fee']);
    }
    ?>
    <section class="fw-panel"><h3>Wirtschaftsentwicklung nach Saison</h3>
        <?php
        $marketRows = array_values(array_filter($seriesRows,static fn(array $item): bool => (int)$item['value']>0));
        if ($marketRows):
            $maxMarket = max(array_column($marketRows,'value'));
        ?>
        <figure class="fw-market-chart" aria-label="Gesamter Kaderwert je archivierter Saison">
            <?php foreach (array_slice($marketRows,-6) as $item): ?>
                <div>
                    <span><?= $e($item['name']) ?></span>
                    <meter aria-label="<?= $e($item['name'].' – '.$money($item['value'])) ?>" min="0" max="<?= (int)$maxMarket ?>" value="<?= (int)$item['value'] ?>"></meter>
                    <strong><?= $e($money($item['value'])) ?></strong>
                </div>
            <?php endforeach ?>
        </figure>
        <?php endif ?>
        <?php $head=['Saison','Archivierte Vereine','Gesamter Kaderwert']; if (!$public) $head[]='Ø erfasste Ablöse'; $table($head,$historyRows); ?>
        <p class="fw-more"><?= $a($url('markets'),'Zu Global Markets →') ?></p>
    </section>
    <?php require BASE_FOLDER.'/content/football-world-observatory.php'; ?>
    <div class="fw-grid">
        <section class="fw-panel"><h3>RMD Football Index · Ligen</h3><?php
            $table(['Liga','Nation','Reputation','Klasse','Entw.'],$leagueRows(array_slice(array_keys($ranking),0,8)));
        ?><p class="fw-more"><?= $a($url('rankings',['mode'=>'leagues']),'Vollständiger Liga-Index →') ?></p></section>
        <section class="fw-panel"><h3>Weitere Ranglisten und Talente</h3>
            <div class="fw-links"><?=
                $a($url('rankings',['mode'=>'nations']),'Nationen-Index').' '.
                $a($url('rankings',['mode'=>'power']),'Club Power Index').' '.
                $a($url('rankings',['mode'=>'clubs']),'Vereinsrangliste').' '.
                $a($url('rankings',['mode'=>'talents']),'Talent World')
            ?></div>
        </section>
    </div>

<?php if (!$public && !empty($data['youthInternational'])): $youth = $data['youthInternational']; ?>
<section class="fw-panel"><h3>UEFA Youth League</h3>
    <?php $cards(['Freigegebene Jugendteams'=>$n($youth['approved_teams']),
        'Veröffentlichte Spiele'=>$n(count($youth['fixtures'])),'Abgeschlossen'=>$n($youth['completed'])]); ?>
    <?php $table(['Jugendmannschaft','Nachwuchskoeffizient'],
        array_map(static fn($row)=>[$e($row[0]),$n($row[1])],array_slice($youth['coefficients'],0,5))); ?>
    <p class="fw-more"><?= $a($internal('youth-international'),'Wettbewerbsübersicht') ?></p>
</section>
<?php endif; ?>
