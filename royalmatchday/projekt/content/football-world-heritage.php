<?php
$heritage = $data['heritage'];
$onlyLeague = static fn($entry)=>!$leagueId || (int)$entry['league_id']===$leagueId;
$inNation = static fn($entry)=>!$country || (isset($leagues[$entry['league_id']]) && FootballWorldService::country($leagues[$entry['league_id']])===$country);
$legends = array_filter($heritage['legends'] ?? [],static fn($entry)=>$onlyLeague($entry) && $inNation($entry) && $matches($entry['player_name'].' '.$entry['club_name']));
$moments = array_filter($heritage['milestones'] ?? [],static fn($entry)=>$onlyLeague($entry) && $inNation($entry) && $matches($entry['title'].' '.$entry['club_name']));
$managerLegends = $leagueId || $country ? [] : array_filter($heritage['managerLegends'] ?? [],static fn($entry)=>$matches($entry['nick']));
$dynasties = array_filter($heritage['dynasties'] ?? [],static fn($entry)=>$onlyLeague($entry) && $inNation($entry) && $matches($entry['club_name']));
?>
<form class="fw-panel fw-filters" action="<?= $e($root) ?>" method="get">
    <input type="hidden" name="page" value="<?= $e($route) ?>">
    <input type="hidden" name="section" value="heritage">
    <input type="hidden" name="mode" value="<?= $e($mode) ?>">
    <input type="hidden" name="cycle" value="<?= (int)$cycle ?>">
    <label>Land <?php $nationSelect('nation',$country,'Alle Nationen') ?></label>
    <label>Liga <?php $choice('liga',(string)$leagueId,'Alle Ligen',array_column($leagues,'name','id')) ?></label>
    <label>Suche <input type="search" name="q" value="<?= $e($query) ?>" maxlength="100"></label>
    <button type="submit">Filtern</button>
    <?= $a($url('heritage',$mode?['mode'=>$mode]:[]),'Zurücksetzen') ?>
</form>
<?php if ($mode==='legends'): ?>
    <section class="fw-panel" id="fw-legends"><h3>Spielerlegenden</h3>
        <div class="fw-records">
        <?php foreach (array_slice($legends,0,4) as $entry):
            $portrait = $load('player',$entry['player_picture']); ?>
            <article><div class="fw-record-cover">
                <?php if ($portrait): ?><img src="<?= $e($portrait) ?>" alt="" loading="lazy"><?php else: ?><i class="icon-user" aria-hidden="true"></i><?php endif ?>
                <div><h4><?= $a($internal('player',['id'=>$entry['player_id'],'tab'=>'statistics','stats_detail'=>1]),$entry['player_name']) ?></h4>
                <?= $nameCell($url('clubs',['club'=>$entry['club_id']]),$entry['club_name'],'club',$entry['crest']) ?>
                <small><?= $e($entry['nation'] ?? '') ?></small></div>
            </div><strong><?= $n($entry['legacy_points']) ?></strong></article>
        <?php endforeach ?>
        </div>
        <?php
        $rows=[];
        foreach ($legends as $entry) $rows[]=[
            $nameCell($internal('player',['id'=>$entry['player_id'],'tab'=>'statistics','stats_detail'=>1]),$entry['player_name'],'player',$entry['player_picture']),
            $nameCell($url('clubs',['club'=>$entry['club_id']]),$entry['club_name'],'club',$entry['crest']),
            $n($entry['appearances']),$n($entry['goals']),$n($entry['assists']),$n($entry['titles']),$n($entry['awards']),
            $entry['hall_of_fame_at']?$e(date('d.m.Y',(int)$entry['hall_of_fame_at'])):'—',
        ];
        $table(['Spieler','Verein','Spiele','Tore','Vorlagen','Titel','Awards','Aufnahme'],$rows);
        ?>
        <p class="fw-more"><?= $a($internal('halloffame'),'Zu den Auszeichnungen →') ?></p>
    </section>
    <?php if (!$country && !$leagueId): ?>
    <section class="fw-panel"><h3>Managerlegenden</h3><?php
        $rows=[];
        foreach ($managerLegends as $entry) $rows[]=[
            $nameCell($internal('user',['id'=>$entry['id']]).'#mp-career',$entry['nick'],'user',$entry['picture']),
            $n($entry['matches_total']),$n($entry['wins_total']),$n($entry['titles_total']),$n($entry['legacy_points'])];
        $table(['Manager','Spiele','Siege','Titel','Karrierepunkte'],$rows);
    ?></section><?php endif ?>
<?php elseif ($mode==='dynasties'): ?>
    <section class="fw-panel" id="fw-dynasties"><h3>RMD Dynasties</h3>
        <nav class="fw-switch" aria-label="Dynastietypen">
            <?= $a($url('heritage',['mode'=>'dynasties','nation'=>$country,'liga'=>$leagueId,'q'=>$query]),'Alle Ären') ?>
            <?php foreach (array_unique(array_column($dynasties,'type')) as $type): ?>
                <a <?= $filter===$type?'aria-current="true"':'' ?> href="<?= $e($url('heritage',['mode'=>'dynasties','kind'=>$type,'nation'=>$country,'liga'=>$leagueId,'q'=>$query])) ?>"><?= $e($type) ?></a>
            <?php endforeach ?>
        </nav>
        <?php
        $rows=[];
        foreach ($dynasties as $entry) {
            if ($filter!=='' && $filter!==$entry['type']) continue;
            $timeline = '';
            foreach ($entry['seasons'] as $entrySeason) {
                $timeline .= $a($url('history',['cycle'=>$entrySeason['cycle_id']]),$entrySeason['label']
                    .' · '.((int)$entrySeason['table_rank']>0 ? 'Platz '.$entrySeason['table_rank'] : 'keine Platzierung')
                    .($entrySeason['titles'] ? ' · '.$entrySeason['titles'].' Titel' : ''));
            }
            $rows[] = [$nameCell($url('clubs',['club'=>$entry['club_id'],'cycle'=>$entry['endCycle']]),$entry['club_name'],'club',$entry['crest']),
                $e($entry['type']).'<br><small>'.$e($entry['description']).'</small>',
                $e($entry['start'].' – '.$entry['end']).'<div class="fw-timeline">'.$timeline.'</div>',
                $n($entry['titles']),$entry['winRate']===null?'—':$n($entry['winRate'],1).' %',$n($entry['score'])];
        }
        $table(['Verein','Ära','Saisonverlauf','Titel','Siegquote','Index'],$rows);
        ?><p class="fw-note">Ausgewertet werden drei bis zwölf zusammenhängend archivierte Saisons. Der Index verbindet typabhängige Nachweise, Dauer und Ligasiegquote.</p>
    </section>
<?php else:
    $rows=[];
    foreach ($moments as $entry) $rows[]=[
        $entry['player_id']?$nameCell($internal('player',['id'=>$entry['player_id'],'tab'=>'statistics','stats_detail'=>1]),$entry['title'],'player',$entry['player_picture']):$e($entry['title']),
        $nameCell($url('clubs',['club'=>$entry['club_id']]),$entry['club_name'],'club',$entry['crest']),$e(date('d.m.Y',(int)$entry['event_date'])),
    ];
    if ($mode==='milestones'): ?>
        <section class="fw-panel" id="fw-milestones"><h3>RMD Milestones</h3><?php $table(['Meilenstein','Verein','Erreicht am'],$rows); ?></section>
    <?php else:
        $completed = count(array_filter($seasons,static fn($season)=>in_array($season['status'],['completed','finished'],true)));
        $cards(['Abgeschlossene Saisons'=>$n($completed),'Angezeigte Spielerlegenden'=>$n(count($legends)),
            'Angezeigte Vereinsären'=>$n(count($dynasties)),'Meilensteine in der Auswahl'=>$n(count($moments))]);
    ?>
    <div class="fw-grid">
        <section class="fw-panel" id="fw-milestones"><h3>Historische Momente</h3>
            <?php $table(['Meilenstein','Verein','Erreicht am'],array_slice($rows,0,5)); ?>
            <p class="fw-more"><?= $a($url('heritage',['mode'=>'milestones']),'Alle Meilensteine →') ?></p>
        </section>
        <section class="fw-panel" id="fw-legends"><h3>Persönlichkeiten und Titel</h3>
            <?php
                $rows=[];
                foreach (array_slice($legends,0,3) as $entry) $rows[]=[
                    $nameCell($internal('player',['id'=>$entry['player_id'],'tab'=>'statistics']),$entry['player_name'],'player',$entry['player_picture']),
                    $e($entry['club_name']),$n($entry['titles'])];
                foreach (array_slice($managerLegends,0,3) as $manager) $rows[]=[
                    $nameCell($internal('user',['id'=>$manager['id']]).'#mp-career',$manager['nick'],'user',$manager['picture']),
                    'Managerkarriere',$n($manager['titles_total'])];
                $table(['Name','Station','Titel'],$rows);
            ?>
            <p class="fw-more"><?= $a($url('heritage',['mode'=>'legends']),'Zu den Legends →') ?></p>
        </section>
    </div>
    <?php if (!empty($data['titles'])): ?>
    <section class="fw-panel"><h3>Meister der gewählten Saison</h3><?php
        $rows=[];
        foreach ($data['titles'] as $title) {
            $league = $title['league'];
            if (($leagueId && (int)$league['id']!==$leagueId) || ($country && FootballWorldService::country($league)!==$country)
                || !$matches($title['club']['team_name'].' '.$league['name'])) continue;
            $rows[]=[$leagueLink($league),$clubLink($title['club'])];
        }
        $table(['Wettbewerb','Meister'],$rows);
    ?></section>
    <?php endif ?>
    <section class="fw-panel"><h3>Saisonchronik</h3>
        <div class="fw-links"><?php foreach (array_slice(array_filter($seasons,static fn($season)=>in_array($season['status'],['completed','finished'],true)),0,6) as $season)
            echo $a($url('history',['cycle'=>$season['id']]),$season['name']); ?>
            <?= $a($url('records'),'Rekordbuch öffnen') ?>
        </div>
    </section>
    <?php endif ?>
<?php endif ?>

