<?php
$focus=$data['focusPlayers'][0]??null;
$archiveLink=$url('history',['cycle'=>$data['latestReview']??0]);
$quickLinks=[
    ['players','Spieler','icon-user',[]],['clubs','Vereine','icon-shield',[]],['competitions','Wettbewerbe','icon-trophy',[]],
    ['managers','Manager','icon-user',[]],['markets','Transfers','icon-exchange',[]],
    ['rankings','Marktwerte','icon-bar-chart',['mode'=>'market-values']],['records','Rekorde','icon-trophy',['mode'=>'all-time']],
    ['history','Saisonarchiv','icon-calendar',['cycle'=>$data['latestReview']??0]],
];
?>
<div class="rfi-dashboard">
    <section class="rfi-focus" aria-labelledby="rfi-focus-title">
        <?php $portrait=$focus?$load('player',$focus['picture']):''; if ($portrait): ?>
            <img src="<?= $e($portrait) ?>" alt="" class="rfi-focus-photo">
        <?php endif ?>
        <div>
        <?php if ($focus): ?>
            <p class="rfi-category">Spieler im Fokus</p>
            <h2 id="rfi-focus-title"><?= $e($focus['name']) ?></h2>
            <p><?= $e($clubs[$focus['verein_id']]['team_name']) ?> · <?= $e($money($focus['marktwert'])) ?></p>
            <?= $a($url('players',['player'=>$focus['id']]),'Spielerkarriere ansehen →') ?>
        <?php else: ?>
            <p class="rfi-category">Saisonarchiv</p>
            <h2 id="rfi-focus-title">Die Geschichte der Spielwelt</h2>
            <p>Abschlusstabellen, Titel, Kader und Ligaveränderungen aus dokumentierten Saisons.</p>
            <?= $a($archiveLink,'Saisonarchiv öffnen →') ?>
        <?php endif ?>
        </div>
    </section>
    <section class="fw-panel"><h3>Schnellzugriff</h3><div class="rfi-quick">
        <?php foreach ($quickLinks as [$tab,$label,$icon,$params]): ?>
        <a href="<?= $e($url($tab,$params)) ?>"><i class="<?= $icon ?>" aria-hidden="true"></i><?= $e($label) ?></a>
        <?php endforeach ?>
    </div></section>
    <section class="fw-panel"><h3>Höchste dokumentierte Ablösen</h3><?php
        $table($transferHeaders,$transferRows(array_slice($data['transferLeaders'],0,5)));
        ?><p class="fw-more"><?= $a($url('markets'),'Alle Transfers →') ?></p>
    </section>
    <section class="fw-panel"><h3>Wertvollste Spieler</h3><?php
        $rows=[];
        foreach ($data['focusPlayers']??[] as $player) $rows[]=[
            $nameCell($url('players',['player'=>$player['id']]),$player['name'],'player',$player['picture']),
            $clubLink($clubs[$player['verein_id']]),$money($player['marktwert'])];
        $table(['Spieler','Verein','Marktwert'],$rows);
        ?><p class="fw-more"><?= $a($url('rankings',['mode'=>'market-values']),'Marktwertrangliste →') ?></p>
    </section>
    <section class="fw-panel"><h3>Wettbewerbe im Fokus</h3><?php
        $rows=[];
        foreach (array_slice($leagues,0,5,true) as $item) $rows[]=[$leagueLink($item),$nationLink(FootballWorldService::country($item))];
        $table(['Liga','Nation'],$rows);
        ?><p class="fw-more"><?= $a($url('competitions'),'Alle Wettbewerbe →') ?></p>
    </section>
    <section class="fw-panel"><h3>Vereine im Fokus</h3><?php
        $table(['Verein','Club Power Index'],array_map(static fn($club)=>[$clubLink($club),$n($club['score'],2)],array_slice($data['power'],0,5)));
        ?><p class="fw-more"><?= $a($url('rankings',['mode'=>'power']),'Vereinsindex →') ?></p>
    </section>
    <section class="fw-panel"><h3>Fußballgeschichte</h3>
        <div class="fw-links rfi-archive-links">
            <?= $a($archiveLink,'Saisonarchiv →') ?>
            <?= $a($url('heritage',['mode'=>'dynasties']),'Vereinsdynastien →') ?>
            <?= $a($url('heritage',['mode'=>'legends']),'Spieler- und Managerlegenden →') ?>
            <?= $a($url('records',['mode'=>'all-time']),'Rekorde der Spielwelt →') ?>
            <?= $a($internal('media-center'),'Royal Media →') ?>
            <?= $a($url('live'),'Spielbetrieb und fmTV →') ?>
            <?= $a($url('players',['mode'=>'talents']),'Talentzentrum →') ?>
            <?= $a($url('compare'),'Spieler vergleichen →') ?>
            <?= $a($url('my-rfi'),'Mein RFI →') ?>
        </div>
    </section>
</div>
