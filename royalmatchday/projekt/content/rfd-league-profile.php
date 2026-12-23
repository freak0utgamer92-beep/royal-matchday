<?php
$leagueTabs=['overview'=>'Übersicht','table'=>'Tabelle','fixtures'=>'Spielplan','clubs'=>'Vereine','players'=>'Spieler','market'=>'Marktwerte','transfers'=>'Transfers','statistics'=>'Statistiken','history'=>'Historie','records'=>'Rekorde'];
$leagueTab=$param('profile');
if (!isset($leagueTabs[$leagueTab])) $leagueTab='overview';
$leagueUrl=static fn($tab)=>$url('competitions',['liga'=>$leagueId,'profile'=>$tab]);
$participants=$archive&&!$snapshot?[]:array_filter($clubs,static fn($entry)=>(int)$entry['league_id']===$leagueId);
usort($participants,static fn($a,$b)=>[(int)$a['table_rank'],$a['team_name']]<=>[(int)$b['table_rank'],$b['team_name']]);
$value=array_sum(array_column($participants,'squad_marketvalue'));
$played=$data['leaguePlayed']??[];
$hasGames=array_sum(array_column($played,'played'))>0 || array_sum(array_column($participants,'played'))>0;
$status=$snapshot?'Saison abgeschlossen':($hasGames?'Saison läuft':'Vor Saisonstart');
$leagueRows=[];
foreach ($participants as $entry) {
    $stats=$played[$entry['team_id']]??[];
    $games=$entry['played']??$stats['played']??null;
    $leagueRows[]=[$hasGames?$n($entry['table_rank']):'—',$clubLink($entry),$n($games??($snapshot?null:0)),
        $n($entry['wins']??$stats['wins']??($snapshot?null:0)),$n($entry['draws']??$stats['draws']??($snapshot?null:0)),
        $n($entry['losses']??$stats['losses']??($snapshot?null:0)),$n($entry['goals_for']).':'.$n($entry['goals_against']),
        $n((int)$entry['goals_for']-(int)$entry['goals_against']),$n($entry['points'])];
}
$tableSection=static function()use($table,$leagueRows,$snapshot){echo '<section class="fw-panel"><h3>'.($snapshot?'Abschlusstabelle':'Ligatabelle').'</h3>';$table(['Platz','Verein','Sp.','S','U','N','Tore','TD','Pkt.'],$leagueRows);echo '</section>';};
$topRows=[];foreach ($data['leagueTopPlayers']??[] as $player) $topRows[]=[$nameCell($url('players',['player'=>$player['id']]),$player['name'],'player',$player['picture']),$clubLink($clubs[$player['verein_id']]),$money($player['marktwert'])];
$titleRows=[];foreach ($data['leagueTitles']??[] as $title) {
    $club=$clubs[$title['club_id']]??null;
    if (!$club) continue;
    $titleRows[]=[$clubLink($club),$n($title['titles']),$e($seasons[$title['latest_cycle']]['name']??'—')];
}
?>
<section class="fw-panel">
    <div class="rfd-entity-heading">
        <?php if ($logo=$competitionImage($league)): ?><img src="<?= $e($logo) ?>" alt=""><?php endif ?>
        <div><h2><?= $e($league['name']) ?></h2><p><?= $nationLink(FootballWorldService::country($league)) ?> · <?= $n($league['league_level']) ?>. Spielklasse</p><small><?= $e($status) ?></small></div>
    </div>
    <?php $cards(['Vereine'=>$n(count($participants)),'Gesamtkaderwert'=>$money($value),'Ligastufe'=>$n($league['league_level'])]); ?>
    <nav class="rfd-profile-tabs" aria-label="Wettbewerbsprofil"><?php foreach ($leagueTabs as $key=>$label): ?><a <?= $leagueTab===$key?'aria-current="page"':'' ?> href="<?= $e($leagueUrl($key)) ?>"><?= $e($label) ?></a><?php endforeach ?></nav>
</section>
<?php if (!$public) $rfiSave('league',['id'=>$leagueId],'Wettbewerb beobachten'); ?>
<?php if ($leagueTab==='overview'||$leagueTab==='clubs'): ?>
    <div class="rfd-player-grid"><section class="fw-panel"><h3>Teilnehmende Vereine</h3><?php $table(['Verein','Kaderwert'],array_map(static fn($c)=>[$clubLink($c),$money($c['squad_marketvalue'])],$participants)); ?></section>
        <section class="fw-panel"><h3>Wettbewerbsinformationen</h3><dl class="rfd-player-facts">
            <div><dt>Nation</dt><dd><?= $nationLink(FootballWorldService::country($league)) ?></dd></div><div><dt>Wettbewerbsart</dt><dd>Liga</dd></div>
            <div><dt>Saisonstatus</dt><dd><?= $e($status) ?></dd></div><div><dt>Saison</dt><dd><?= $e($seasons[$cycle]['name']??'—') ?></dd></div>
        </dl></section></div>
<?php endif ?>
<?php if ($leagueTab==='overview'||$leagueTab==='table') $tableSection(); ?>
<?php if (in_array($leagueTab,['overview','players','market'],true)): ?>
    <section class="fw-panel"><h3>Wertvollste Spieler</h3><?php $table(['Spieler','Verein','Marktwert'],$topRows); ?>
        <p class="fw-more"><?= $a($url('players',['liga'=>$leagueId]),'Spieler dieser Liga →') ?></p></section>
<?php endif ?>
<?php if (in_array($leagueTab,['overview','fixtures'],true)): ?>
    <section class="fw-panel"><h3>Spielplan</h3><?php $rows=[];
        foreach ($data['leagueFixtures']??[] as $match) $rows[]=[$e(date('d.m.Y',(int)$match['datum'])),$e($match['home_name']),$e($match['guest_name']),
            (int)$match['berechnet']===1?$n($match['home_tore']).':'.$n($match['gast_tore']):'—'];
        $table(['Datum','Heim','Gast','Ergebnis'],$rows);
    ?><p class="fw-more"><?= $a($internal('public-results',['liga'=>$leagueId,'saison'=>$cycle]),'Vollständiger Spielplan →') ?></p></section>
<?php endif ?>
<?php if (in_array($leagueTab,['overview','history','records'],true)): ?>
    <section class="fw-panel"><h3>Meisterhistorie</h3><?php $table(['Verein','Meistertitel','Letzter Titel'],$titleRows); ?></section>
<?php elseif ($leagueTab==='statistics'): ?>
    <section class="fw-panel"><h3>Wettbewerbsstatistik</h3><?php $cards(['Erfasste Spiele'=>$n(array_sum(array_column($played,'played'))/2),'Vereine'=>$n(count($participants)),'Gesamtkaderwert'=>$money($value)]); ?></section>
<?php elseif ($leagueTab==='transfers'): ?>
    <section class="fw-panel"><h3>Transfers</h3><p class="fw-more"><?= $a($url('markets',['nation'=>FootballWorldService::country($league)]),'Zum Transferzentrum der Nation →') ?></p></section>
<?php endif ?>
<p class="fw-more"><?= $a($internal(FootballPortalRoutes::INDEX,['section'=>'reputation','liga'=>$leagueId,'cycle'=>$cycle]),'RFI-Reputationsanalyse →') ?></p>
