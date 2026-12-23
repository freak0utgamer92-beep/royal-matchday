<?php
$playerName = static fn($row) => $row['player_name'] ?? $row['name'];
$playerProfile = static fn($id) => $internal('player',['id'=>$id]);
$playerRfi = static fn($id) => $url('players',['player'=>$id]);
$managerRfi = static fn($id) => $url('managers',['manager'=>$id]);
?>
<?php if ($section==='rfi-search'): ?>
<section class="fw-panel"><h3>Treffer für <?= $e($query) ?></h3>
    <?php $rows=[];
    foreach ($data['searchResults']??[] as $hit) $rows[]=[$e($hit['type']==='player'?'Spieler':'Verein'),
        $a($hit['type']==='player'?$playerRfi($hit['id']):$hit['url'],$hit['label']),$e($hit['meta'])];
    foreach (array_slice($data['searchLeagues']??[],0,12) as $entry) $rows[]=['Liga',$leagueLink($entry),$e($entry['land'])];
    foreach (array_slice($data['searchManagers']??[],0,12) as $entry) $rows[]=['Manager',$a($managerRfi($entry['id']),$entry['nick']),$e($entry['club_name']??'')];
    if ($public) {
        foreach (array_slice($data['searchPlayers']??[],0,20) as $entry) $rows[]=['Spieler',$nameCell($playerRfi($entry['id']),$entry['name'],'player',$entry['picture']),$nationalityMark($entry['nation']??'')];
        foreach (array_slice($data['searchClubs']??[],0,20) as $entry) $rows[]=['Verein',$clubLink($entry),$e($entry['league_name']??'')];
    }
    $table(['Typ','Treffer','Einordnung'],$rows); ?>
</section>
<?php elseif ($section==='players'): ?>
<nav class="fw-switch" aria-label="Spielerbereiche">
    <?= $a($url('players'),'Spielersuche').' '.$a($url('talents'),'Talentzentrum') ?>
    <?php if (!$public) echo $a($url('compare'),'Spieler vergleichen').' '.$a($internal('playerssearch'),'Erweiterte Spielersuche'); ?>
</nav>
<?php if ($id=max(0,(int)$param('player'))):
    require BASE_FOLDER.'/content/rfd-player-profile.php';
?>
<?php else: ?>
<section class="fw-panel"><h3><?= $mode==='talents'?'Talentzentrum · Profis':'Spieler der aktuellen Spielwelt' ?></h3>
    <form class="fw-filters" action="<?= $e($root) ?>" method="get">
        <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="players">
        <input type="hidden" name="mode" value="<?= $e($mode) ?>">
        <label>Spielername <input type="search" name="q" value="<?= $e($query) ?>" maxlength="100"></label>
        <?php if ($mode==='talents'): ?><label>Altersgruppe <?php $choice('age',$param('age'),'U21',[17=>'U17',19=>'U19']); ?></label><?php endif ?>
        <label>Nationalität <?php $nationalities=array_column($data['playerNations']??[],'nation'); $choice('nationality',$param('nationality'),'Alle Nationalitäten',$nationalities?array_combine($nationalities,$nationalities):[]); ?></label>
        <label>Wettbewerbsland <?php $nationSelect('nation',$country,'Alle Länder'); ?></label>
        <label>Liga <?php $choice('liga',$param('liga'),'Alle Ligen',array_column($leagues,'name','id')); ?></label>
        <label>Verein <?php $choice('club',$param('club'),'Alle Vereine',array_column($clubs,'team_name','team_id')); ?></label>
        <label>Position <?php $choice('position',$param('position'),'Alle Positionen',array_combine(
            ['T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS'],['Torwart','Linksverteidigung','Innenverteidigung','Rechtsverteidigung',
            'Linkes Mittelfeld','Defensives Mittelfeld','Zentrales Mittelfeld','Offensives Mittelfeld','Rechtes Mittelfeld','Linksaußen','Mittelsturm','Rechtsaußen'])); ?></label>
        <label>Sortierung <?php $choice('sort',$param('sort'),'Stärke',['market'=>'Marktwert']); ?></label>
        <?php foreach (['age_min'=>'Alter ab','age_max'=>'Alter bis','value_min'=>'Marktwert ab (€)','value_max'=>'Marktwert bis (€)'] as $field=>$label): ?>
            <label><?= $e($label) ?> <input type="number" min="0" name="<?= $e($field) ?>" value="<?= $e($param($field)) ?>"></label>
        <?php endforeach ?>
        <button>Filtern</button>
    </form>
    <?php $rows=[];
    $rfiSave('search',RfiPersonal::search($request),'Spielersuche speichern');
    foreach ($data['players']??[] as $player) $rows[]=[
        $nameCell($playerRfi($player['id']),$playerName($player),'player',$player['picture']),
        $clubLink($clubs[$player['verein_id']]),$nationalityMark($player['nation']),$e($player['position_main']),$n($player['age']),...($public?[]:[$n($player['w_staerke'],1)]),$money($player['marktwert'])];
    $table($public?['Spieler','Verein','Nationalität','Position','Alter','Marktwert']:['Spieler','Verein','Nationalität','Position','Alter','Stärke','Marktwert'],$rows,'players'); ?>
</section>
<?php if ($mode==='talents'): ?>
<section class="fw-panel"><h3>Größte archivierte Stärkeentwicklung</h3><?php
    $rows=[];$byId=array_column($data['players']??[],null,'id');
    foreach ($data['talentGrowth']??[] as $growth) {
        $p=$byId[$growth['player_id']];
        $rows[]=[$nameCell($playerRfi($p['id']),$p['name'],'player',$p['picture']),
            $e($growth['previous_season'].' → '.$growth['season']),$n($growth['previous_strength'],1),
            $n($growth['strength'],1),$e($delta($growth['improvement']))];
    }
    $table(['Spieler','Archivierte Stände','Vorher','Nachher','Änderung'],$rows);
    ?><p class="fw-more"><?= $a($internal(FootballPortalRoutes::INDEX,['section'=>'talent']),'Einsatzzeiten und Akademieübernahmen im RFI →') ?></p></section>
<?php endif ?>
<?php endif ?>
<?php elseif ($section==='managers'): ?>
<?php require BASE_FOLDER.'/content/rfd-manager-profile.php'; ?>
<?php endif ?>
