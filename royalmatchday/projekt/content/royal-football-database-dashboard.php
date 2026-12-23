<?php
$focus=$data['focusPlayers'][0]??null;
$archiveLink=$url('history',['cycle'=>$data['latestReview']??0]);
$quickLinks=[
    ['players','Spieler','icon-user'],['clubs','Vereine','icon-shield'],['competitions','Wettbewerbe','icon-trophy'],
    ['transfers','Transfers','icon-exchange'],['market-values','Marktwerte','icon-bar-chart'],['statistics','Statistiken','icon-signal'],
    ['talents','Talente','icon-star'],['history','Saisonarchiv','icon-calendar'],
];
?>
<div class="rfd-dashboard">
    <section class="fw-panel rfd-feature" aria-labelledby="rfd-focus-title">
        <div class="rfd-feature-copy"><p>Spielerdatenbank</p>
        <?php if ($focus): ?>
            <h2 id="rfd-focus-title"><?= $e($focus['name']) ?></h2>
            <p><?= $e($clubs[$focus['verein_id']]['team_name']??'') ?> · <?= $e($money($focus['marktwert'])) ?></p>
            <?= $a($url('players',['player'=>$focus['id']]),'Spielerprofil öffnen →') ?>
        <?php else: ?>
            <h2 id="rfd-focus-title">Spieler und ihre Karrieren</h2>
            <p>Durchsuche Profile, Kader und die Statistiken aus den Spielzeiten von Royal Matchday.</p>
            <?= $a($url('players'),'Spielersuche öffnen →') ?>
        <?php endif ?></div>
        <?php $portrait=$focus?$load('player',$focus['picture']):'';
        if ($portrait): ?><img src="<?= $e($portrait) ?>" alt="" class="rfd-feature-portrait">
        <?php else: ?><div class="rfd-feature-stadium" aria-hidden="true"></div><?php endif ?>
    </section>
    <section class="fw-panel rfd-quick-panel"><h3>Schnellzugriff</h3><div class="rfi-quick">
        <?php foreach ($quickLinks as [$tab,$label,$icon]): ?>
            <a href="<?= $e($tab==='history'?$archiveLink:$url($tab)) ?>"><i class="<?= $icon ?>" aria-hidden="true"></i><?= $e($label) ?></a>
        <?php endforeach ?>
    </div></section>
    <section class="fw-panel"><h3>Wertvollste Spieler</h3><?php
        $rows=[];
        foreach ($data['focusPlayers']??[] as $player) $rows[]=[
            $nameCell($url('players',['player'=>$player['id']]),$player['name'],'player',$player['picture']),
            $clubLink($clubs[$player['verein_id']]),$money($player['marktwert'])];
        $table(['Spieler','Verein','Marktwert'],$rows);
    ?><p class="fw-more"><?= $a($url('market-values'),'Marktwertrangliste →') ?></p></section>
    <section class="fw-panel"><h3>Neueste bestätigte Transfers</h3><?php
        $rows=$transferRows($data['recentTransfers']??[]);
        $table($public?['Spieler','Von','Zu','Datum']:$transferHeaders,$public?
            array_map(static fn($row)=>[$row[0],$row[1],$row[2],$row[4]],$rows):$rows);
    ?><p class="fw-more"><?= $a($url('transfers'),'Zum Transferzentrum →') ?></p></section>
    <section class="fw-panel"><h3>Vereine nach Kaderwert</h3><?php
        $valuable=$clubs;
        uasort($valuable,static fn($a,$b)=>$b['squad_marketvalue']<=>$a['squad_marketvalue']);
        $table(['Verein','Kaderwert'],array_map(static fn($club)=>[$clubLink($club),$money($club['squad_marketvalue'])],array_slice($valuable,0,5)));
    ?><p class="fw-more"><?= $a($url('clubs'),'Vereinsübersicht →') ?></p></section>
    <section class="fw-panel"><h3>Wettbewerbe</h3><?php
        $rows=[];
        foreach (array_slice($leagues,0,6,true) as $item) $rows[]=[$leagueLink($item),$nationLink(FootballWorldService::country($item))];
        $table(['Liga','Nation'],$rows);
    ?><p class="fw-more"><?= $a($url('competitions'),'Alle Wettbewerbe →') ?></p></section>
    <section class="fw-panel"><h3>Bestwerte der Saison</h3><?php
        $rows=[];
        foreach (array_slice($data['seasonLeaders']??[],0,5) as $item) $rows[]=[
            $e($item['label']),$nameCell($url('players',['player'=>$item['player_id']]),$item['player_name'],'player',$item['player_picture']),
            $n($item['value']).' '.$e($item['suffix'])];
        $table(['Kategorie','Spieler','Wert'],$rows);
    ?><p class="fw-more"><?= $a($url('statistics'),'Statistikzentrum →') ?></p></section>
    <section class="fw-panel"><h3>Fußballgeschichte</h3>
        <div class="fw-links rfi-archive-links rfd-history-links"><?= $a($archiveLink,'Saisonarchiv →') ?>
            <?= $a($url('titles',['cycle'=>$data['latestReview']??0]),'Titel & Erfolge →') ?>
            <?= $a($url('records',['mode'=>'all-time']),'Rekorde →') ?>
            <?= $a($internal('media-center'),'Royal Media →') ?>
            <?= $a($internal(FootballPortalRoutes::INDEX),'Rankings und Analysen im RFI →') ?>
        </div>
    </section>
</div>
