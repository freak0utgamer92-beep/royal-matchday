<?php
$clubTabs=['overview'=>'Übersicht','squad'=>'Kader','performance'=>'Leistungsdaten','fixtures'=>'Spielplan','transfers'=>'Transfers',
    'market'=>'Marktwerte','stadium'=>'Stadion','history'=>'Vereinsgeschichte','managers'=>'Managerhistorie','titles'=>'Titel & Erfolge','records'=>'Rekorde','media'=>'Medien'];
$clubTab=$param('profile');
if (!isset($clubTabs[$clubTab])) $clubTab='overview';
$clubUrl=static fn($tab,$params=[])=>$url('clubs',$params+['club'=>$clubId,'profile'=>$tab]);
$info=$data['clubInfo']??[];$stadium=$data['clubStadium']??[];
$squad=$param('squad');
if (!in_array($squad,['first','reserve','youth'],true) || $archive) $squad='first';
$positions=['T'=>'Torwart','IV'=>'Innenverteidiger','LV'=>'Linksverteidiger','RV'=>'Rechtsverteidiger','DM'=>'Defensives Mittelfeld','ZM'=>'Zentrales Mittelfeld','OM'=>'Offensives Mittelfeld','LM'=>'Linkes Mittelfeld','RM'=>'Rechtes Mittelfeld','LS'=>'Linksaußen','RS'=>'Rechtsaußen','MS'=>'Mittelstürmer'];
$groups=['Torhüter'=>['T'],'Abwehr'=>['IV','LV','RV'],'Mittelfeld'=>['DM','ZM','OM','LM','RM'],'Angriff'=>['LS','RS','MS']];
$players=[];
if ($snapshot) foreach ($data['archivedSquad']??[] as $row) {
    $pos=isset($positions[$row['position']])?$row['position']:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($row['position']);
    $players[]=['id'=>$row['player_id'],'name'=>$row['player_name'],'picture'=>$row['picture'],'position_main'=>$pos,'strength'=>$row['strength'],'value'=>$row['market_value']];
}
elseif (!$archive) $players=$data['clubRoster']??[];
$rosterRow=static function($player) use ($public,$squad,$url,$e,$nameCell,$n,$money,$positions,$nationalityMark) {
    $pos=$player['position_main']??'';
    $name=$squad==='youth'?$e($player['name']):$nameCell($url('players',['player'=>$player['id']]),$player['name'],'player',$player['picture']??'');
    return [$n($player['number']??null),$name,$e($positions[$pos]??$pos),$e(implode(', ',$player['positions']??[])),
        $nationalityMark($player['nation']??null),$n($player['age']??null),...($public?[]:[$n($player['strength']??null,1)]),$money($player['value']??null)];
};
$rosterHeaders=['Nr.','Spieler','Hauptposition','Nebenpositionen','Nationalität','Alter',...($public?[]:['Stärke']),'Marktwert'];
$matchRows=[];
foreach (array_merge($data['clubMatches']['items']??[],$data['clubNext']['items']??[]) as $match) {
    $matchRows[]=[$e(date('d.m.Y',(int)$match['date'])),$competitionLabel($match['competition']),
        $nameCell($url('clubs',['club'=>$match['home_id']]),$match['home'],'club',$match['home_picture']),
        $nameCell($url('clubs',['club'=>$match['away_id']]),$match['away'],'club',$match['away_picture']),
        $match['finished']?$n($match['home_goals']).':'.$n($match['away_goals']):'—'];
}
?>
<section class="fw-panel rfd-club-profile">
    <div class="rfd-entity-heading rfd-club-heading">
        <?php if ($logo=$load('club',$club['team_picture'])): ?><img src="<?= $e($logo) ?>" alt=""><?php endif ?>
        <div><h2><?= $e($club['team_name']) ?></h2><p><?= $nationLink(FootballWorldService::country($leagues[$club['league_id']])) ?> · <?= $leagueLink($leagues[$club['league_id']]) ?></p>
        <small><?= $n($club['squad_players']) ?> Spieler im Kader<?= !empty($info['team_user_name'])?' · Manager '.$a($url('managers',['manager'=>$info['team_user_id']]),$info['team_user_name']):'' ?></small></div>
        <strong><?= $money($club['squad_marketvalue']) ?><small>Gesamtkaderwert</small></strong>
    </div>
    <nav class="rfd-profile-tabs" aria-label="Vereinsprofil"><?php foreach ($clubTabs as $key=>$label): ?>
        <a <?= $clubTab===$key?'aria-current="page"':'' ?> href="<?= $e($clubUrl($key)) ?>"><?= $e($label) ?></a>
    <?php endforeach ?></nav>
</section>
<?php if (!$public) $rfiSave('club',['id'=>$clubId],'Verein beobachten'); ?>
<?php if ($clubTab==='overview'||$clubTab==='stadium'): ?>
    <div class="rfd-player-grid">
        <section class="fw-panel"><h3>Vereinsinformationen</h3><dl class="rfd-player-facts">
            <?php foreach (['Nation'=>$nationLink(FootballWorldService::country($leagues[$club['league_id']])),'Liga'=>$leagueLink($leagues[$club['league_id']]),
                'Manager'=>!empty($info['team_user_id'])?$a($url('managers',['manager'=>$info['team_user_id']]),$info['team_user_name']):'—','Kadergröße'=>$n($club['squad_players']),
                'Stadion'=>$e($stadium['name']??'—'),'Stadionplätze'=>$n($stadium['capacity']??$club['capacity']),
                'Tabellenplatz'=>$n(($club['points']??0)>0?$club['table_rank']:null)] as $label=>$value): ?>
                <div><dt><?= $e($label) ?></dt><dd><?= $value ?></dd></div>
            <?php endforeach ?>
        </dl></section>
        <section class="fw-panel"><h3>Stadion</h3>
            <?php if (!empty($stadium['image'])): ?><img class="rfd-stadium-image" src="<?= $e($root.$stadium['image']) ?>" alt="<?= $e($stadium['name']) ?>">
            <?php else: $noData('Kein Stadionbild verfügbar.'); endif ?>
            <?php if (!empty($stadium['name'])): ?><p class="fw-note"><?= $e($stadium['name']) ?> · <?= $n($stadium['capacity']) ?> Plätze</p><?php endif ?>
        </section>
    </div>
    <?php if ($clubTab==='overview'): ?>
        <section class="fw-panel"><h3>Wertvollste Spieler</h3><?php
            $top=$players;usort($top,static fn($a,$b)=>($b['value']??0)<=>($a['value']??0));
            $table($rosterHeaders,array_map($rosterRow,array_slice($top,0,5)));
        ?><p class="fw-more"><?= $a($clubUrl('squad'),'Zum vollständigen Kader →') ?></p></section>
        <section class="fw-panel"><h3>Letzte und nächste Spiele</h3><?php $table(['Datum','Wettbewerb','Heim','Gast','Ergebnis'],array_slice($matchRows,0,6)); ?></section>
    <?php endif ?>
<?php elseif ($clubTab==='squad'): ?>
    <?php if (!$archive): ?><nav class="fw-switch" aria-label="Mannschaft">
        <?php foreach (['first'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'] as $key=>$label):
            if ($key==='reserve'&&empty($data['clubReserve'])) continue; ?>
            <a <?= $squad===$key?'aria-current="page"':'' ?> href="<?= $e($clubUrl('squad',['squad'=>$key])) ?>"><?= $e($label) ?></a>
        <?php endforeach ?>
    </nav><?php endif ?>
    <section class="fw-panel"><h3><?= $snapshot?'Historischer Profikader':'Kaderübersicht' ?></h3>
        <nav class="fw-switch" aria-label="Kadersortierung"><?php foreach ([''=>'Position','market'=>'Marktwert','strength'=>'Stärke','age'=>'Alter','name'=>'Name'] as $key=>$label):
            if ($public&&$key==='strength') continue; ?>
            <a <?= $param('sort')===$key?'aria-current="page"':'' ?> href="<?= $e($clubUrl('squad',['squad'=>$squad,'sort'=>$key])) ?>"><?= $e($label) ?></a>
        <?php endforeach ?></nav>
        <?php
        $sort=$param('sort');
        if ($sort==='name') usort($players,static fn($a,$b)=>strcasecmp($a['name'],$b['name']));
        elseif ($sort==='market'||$sort==='age'||(!$public&&$sort==='strength')) {
            $field=$sort==='market'?'value':$sort;
            usort($players,static fn($a,$b)=>($b[$field]??0)<=>($a[$field]??0));
        }
        if ($sort==='') {
            foreach ($groups as $label=>$codes) {
                $group=array_values(array_filter($players,static fn($p)=>in_array($p['position_main']??'',$codes,true)));
                if (!$group) continue;
                usort($group,static fn($a,$b)=>array_search($a['position_main'],$codes)<=>array_search($b['position_main'],$codes) ?: strcasecmp($a['name'],$b['name']));
                echo '<h4 class="rfd-squad-group">'.$e($label).'</h4>';$table($rosterHeaders,array_map($rosterRow,$group));
            }
            $unknown=array_values(array_filter($players,static fn($p)=>!isset($positions[$p['position_main']??''])));
            if ($unknown) {echo '<h4 class="rfd-squad-group">Position nicht verfügbar</h4>';$table($rosterHeaders,array_map($rosterRow,$unknown));}
        } else $table($rosterHeaders,array_map($rosterRow,$players));
        if (!$players && $sort==='') $noData();
        ?>
    </section>
<?php elseif ($clubTab==='managers'): ?>
    <section class="fw-panel"><h3>Managerhistorie</h3><?php $rows=[];
        foreach ($data['clubManagerHistory']??[] as $manager) foreach ($manager['career']['stations'] as $station) {
            if ((int)$station['club_id']!==$clubId) continue;
            $stats=$station['stats'];$end=$station['date_to']?:getNowAsTimestamp();
            $rows[]=['date'=>(int)$station['date_from'],'cells'=>[$nameCell($url('managers',['manager'=>$manager['id']]),$manager['nick'],'users',$manager['picture']),
                $station['date_from']?$e(date('d.m.Y',(int)$station['date_from'])):'—',$station['date_to']?$e(date('d.m.Y',(int)$station['date_to'])):'—',
                $station['date_from']?$n(max(0,(int)floor(($end-$station['date_from'])/86400))).' Tage':'—',$n($stats['matches']),$n($stats['wins']),
                $stats['matches']?$n(100*$stats['wins']/$stats['matches'],1).' %':'—',$n($stats['titles'])]];
        }
        usort($rows,static fn($a,$b)=>$b['date']<=>$a['date']);$table(['Manager','Amtsbeginn','Amtsende','Amtsdauer','Pflichtspiele','Siege','Siegquote','Titel'],array_column($rows,'cells')); ?></section>
<?php elseif ($clubTab==='titles'): ?>
    <section class="fw-panel"><h3>Meisterschaften</h3><?php $table(['Saison','Wettbewerb'],array_map(static fn($r)=>[$e($r['season']),$competitionLabel($r['league_name']??'—')],$data['clubTitles']??[])); ?></section>
<?php elseif ($clubTab==='history'||$clubTab==='market'): ?>
    <section class="fw-panel"><h3><?= $clubTab==='market'?'Kaderwertentwicklung':'Vereinsentwicklung nach Saison' ?></h3><?php
        $rows=[]; foreach ($data['clubHistory']??[] as $row) {
            if (!isset($seasons[$row['cycle_id']])) continue;
            $rows[]=[$a($url('clubs',['club'=>$clubId,'cycle'=>$row['cycle_id']]),$seasons[$row['cycle_id']]['name']),$competitionLabel($row['league_name']??'—'),$n($row['table_rank']),$n($row['points']),$money($row['market_value'])];
        }
        $table(['Saison','Liga','Platz','Punkte','Kaderwert'],$rows);
    ?></section>
    <?php if (!$public&&$clubTab==='history') require BASE_FOLDER.'/content/rfi-league-moves.php'; ?>
<?php elseif ($clubTab==='performance'||$clubTab==='fixtures'): ?>
    <section class="fw-panel"><h3><?= $clubTab==='fixtures'?'Spielplan und Ergebnisse':'Sportliche Kennzahlen' ?></h3>
        <?php $cards(['Tabellenplatz'=>$n($club['table_rank']??null),'Punkte'=>$n($club['points']??null),'Tore'=>$n($club['goals_for']??null),'Gegentore'=>$n($club['goals_against']??null)]); ?>
        <?php $table(['Datum','Wettbewerb','Heim','Gast','Ergebnis'],$matchRows); ?>
        <p class="fw-more"><?= $a($internal('public-results',['liga'=>$club['league_id'],'saison'=>$cycle]),'Spielplan des Wettbewerbs →') ?></p>
    </section>
<?php else: ?>
    <section class="fw-panel"><h3><?= $e($clubTabs[$clubTab]) ?></h3><?php $noData(); ?>
        <p class="fw-more"><?= $a($url($clubTab==='transfers'?'markets':($clubTab==='media'?'live':'records')),'Zur entsprechenden Portalübersicht →') ?></p>
    </section>
<?php endif ?>
<p class="fw-more"><?= $a($internal(FootballPortalRoutes::INDEX,['section'=>'clubs','club'=>$clubId,'cycle'=>$cycle]),'RFI-Vereinsanalyse →') ?></p>
