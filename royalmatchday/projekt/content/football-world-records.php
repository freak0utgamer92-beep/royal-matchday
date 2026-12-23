<?php
$categories = [''=>'Übersicht','goals'=>'Saisontore','assists'=>'Saisonvorlagen','matches'=>'Saisoneinsätze','fixtures'=>'Pflichtspiele','attendance'=>'Zuschauer'];
if (!$public) $categories['transfers']='Transfers';
$periodName = $mode==='all-time' ? 'Gesamte Spielwelt' : 'Ausgewählte Saison';
?>
<nav class="fw-switch" aria-label="Rekordkategorien">
    <?php foreach ($categories as $kind=>$label): ?>
        <a <?= $filter===$kind?'aria-current="page"':'' ?> href="<?= $e($url('records',['kind'=>$kind,'mode'=>$mode,'nation'=>$country,'liga'=>$leagueId])) ?>"><?= $e($label) ?></a>
    <?php endforeach ?>
</nav>
<form class="fw-panel fw-filters" action="<?= $e($root) ?>" method="get">
    <input type="hidden" name="page" value="<?= $e($route) ?>">
    <input type="hidden" name="section" value="records">
    <input type="hidden" name="kind" value="<?= $e($filter) ?>">
    <input type="hidden" name="cycle" value="<?= (int)$cycle ?>">
    <label>Zeitraum <select name="mode">
        <option value=""<?= $mode!=='all-time'?' selected':'' ?>>Ausgewählte Saison</option>
        <option value="all-time"<?= $mode==='all-time'?' selected':'' ?>>Gesamte Spielwelt</option>
    </select></label>
    <?php if (!in_array($filter,['fixtures','transfers'],true)): ?>
        <label>Land <?php $nationSelect('nation',$country,'Alle Nationen') ?></label>
        <label>Liga <?php $choice('liga',(string)($data['attendanceLeague']??$leagueId),'Alle Ligen',$data['attendanceLeagues']??array_column($leagues,'name','id')) ?></label>
    <?php endif ?>
    <?php if ($filter==='attendance'): ?>
        <label>Heimverein <?php $choice('club',(string)($data['attendanceClub']??0),'Alle Vereine',$data['attendanceClubs']??array_column($clubs,'name','id')) ?></label>
    <?php endif ?>
    <button type="submit">Filtern</button>
</form>
<?php if ($filter==='attendance'): ?>
<section class="fw-panel">
    <h3>Zuschauerrekorde · <?= $e($periodName) ?></h3>
    <?php if (empty($data['attendanceRecords'])): $noData('Für diese Auswahl sind noch keine Zuschauerrekorde dokumentiert.'); endif ?>
    <?php foreach ($data['attendanceRecords']??[] as $competition=>$records): ?>
        <h4><?= $e($competition) ?></h4>
        <?php $rows=[];
        foreach ($records as $record) {
            $detail=$record['match'] && !$public?$a($internal('match',['id'=>$record['match']]),'Spiel #'.$record['match']):'—';
            $formatted=number_format($record['value'],$record['unit']==='%'?1:0,',','.');
            $rows[]=[$e($record['label']),$e($record['club_name']?:'—'),$e($record['season']),$detail,
                $e($formatted.($record['unit']?' '.$record['unit']:''))];
        }
        $table(['Rekord','Heimverein','Saison','Spiel','Wert'],$rows); ?>
    <?php endforeach ?>
</section>
<?php endif ?>
<?php if (!$public && !$filter && !$country): ?>
<section class="fw-panel"><h3>Meiste archivierte Ligatitel</h3><?php
    $rows=[];
    foreach ($data['titleRecords']??[] as $record) {
        $winner=$data['titleClubs'][$record['latest_cycle']][$record['club_id']]??null;
        if (!$winner) continue;
        $links=[];
        foreach (array_slice(explode(',',$record['seasons']),0,6) as $recordCycle) {
            if (isset($seasons[$recordCycle])) $links[]=$a($url('history',['cycle'=>$recordCycle]),$seasons[$recordCycle]['name']);
        }
        $rows[]=[
            $nameCell($url('clubs',['club'=>$record['club_id'],'cycle'=>$record['latest_cycle']]),
                $winner['team_name'],'club',$winner['team_picture']),
            $n($record['titles']),implode(' · ',$links)];
    }
    $table(['Verein','Ligatitel','Letzte Titelsaisons'],$rows);
?></section>
<?php endif ?>
<?php if (!in_array($filter,['fixtures','transfers','attendance'],true)): ?>
<section class="fw-panel"><h3><?= $e($categories[$filter] ?? 'Rekorde') ?> · <?= $e($periodName) ?></h3>
    <?php $items = $data['playerRecords']; ?>
    <?php if (!$items): $noData('Für diese Auswahl sind noch keine Spielerbestmarken dokumentiert.'); else: ?>
        <div class="fw-records"><?php foreach (array_slice($items,0,$filter===''?3:1) as $item):
            $portrait = $load('player',$item['player_picture']);
        ?>
            <article><div class="fw-record-cover">
                <?php if ($portrait): ?><img src="<?= $e($portrait) ?>" alt="" loading="lazy"><?php else: ?><i class="icon-user" aria-hidden="true"></i><?php endif ?>
                <div><h4><?= $e($item['label']) ?></h4>
                <?= $a($internal('player',['id'=>$item['player_id'],'tab'=>'statistics','stats_detail'=>1,'stats_season'=>$item['season_id']]),$item['player_name']) ?>
                <?= $nameCell($url('clubs',['club'=>$item['club_id']]),$item['club_name'],'club',$item['crest']) ?>
                <small><?= $e($item['season'].' · '.$item['league_name']) ?></small></div>
            </div><strong><?= $e($n($item['value']).' '.$item['suffix']) ?></strong></article>
        <?php endforeach ?></div>
        <?php if ($filter===''): ?>
            <div class="fw-links"><?php foreach ($items as $item) echo $a($url('records',['kind'=>$item['metric'],'mode'=>$mode]),$item['label'].' →'); ?></div>
        <?php else:
            $rows=[];
            foreach ($items as $i=>$item) {
                $rows[] = [$i+1,$nameCell($internal('player',['id'=>$item['player_id'],'tab'=>'statistics','stats_detail'=>1,'stats_season'=>$item['season_id']]),
                    $item['player_name'],'player',$item['player_picture']),
                    $nameCell($url('clubs',['club'=>$item['club_id']]),$item['club_name'],'club',$item['crest']),
                    $leagueLink($leagues[$item['league_id']]),$e($item['season']),$n($item['value'])];
            }
            $table(['Rang','Spieler','Verein','Wettbewerb','Saison','Wert'],$rows);
        endif ?>
    <?php endif ?>
</section>
<?php endif ?>
<?php if ($filter==='fixtures' || ($filter==='' && !$country && !$leagueId)): ?>
<section class="fw-panel"><h3>Torreichstes Pflichtspiel</h3><?php
    $rows=[];
    if ($record = $data['matchRecord']) {
        $home = $clubs[$record['home_id'] ?? 0] ?? null;
        $away = $clubs[$record['away_id'] ?? 0] ?? null;
        $rows[] = [
            $home?$clubLink($home):$e($record['home_name']),
            $public?$e($record['home_tore'].':'.$record['gast_tore']):$a($internal('match',['id'=>$record['id']]),$record['home_tore'].':'.$record['gast_tore']),
            $away?$clubLink($away):$e($record['guest_name']),
            $e(date('d.m.Y',(int)$record['datum']))];
    }
    $table(['Heim','Ergebnis','Gast','Datum'],$rows);
?></section>
<?php endif ?>
<?php if (!$public && ($filter==='transfers' || ($filter==='' && !$country && !$leagueId))): ?>
<section class="fw-panel"><h3>Höchste dokumentierte Ablösen</h3>
    <?php
        $list = array_slice(array_filter($data['transferLeaders'] ?? [],static fn($item)=>$item['amount']>0),0,$filter===''?3:10);
        $table($transferHeaders,$transferRows($list));
    ?>
</section>
<?php endif ?>


<?php if (!$public && !empty($data['youthInternational']) && $filter===''): $youth=$data['youthInternational']; ?>
<section class="fw-panel"><h3>UEFA Youth League · Rekorde</h3>
    <?php
    $titleCount=array_count_values(array_column($youth['titles'],'winner_name'));
    arsort($titleCount,SORT_NUMERIC);
    $matches=array_values(array_filter($youth['fixtures'],static fn($match)=>(int)$match['simulated']===1));
    usort($matches,static fn($a,$b)=>abs($b['home_goals']-$b['guest_goals'])<=>abs($a['home_goals']-$a['guest_goals']));
    $rows=[];
    if ($titleCount) $rows[]=['Meiste Titel',$e((string)array_key_first($titleCount)),$n(reset($titleCount))];
    if ($scorer=$youth['stats'][0]??null) $rows[]=['Meiste Saisontore',$e($scorer['name']),$n($scorer['goals'])];
    $appearance=$youth['stats'];
    usort($appearance,static fn($a,$b)=>$b['games']<=>$a['games']);
    if ($record=$appearance[0]??null) $rows[]=['Meiste Saisoneinsätze',$e($record['name']),$n($record['games'])];
    if ($record=$matches[0]??null) $rows[]=['Höchster Saisonsieg',
        $a($internal('youth-match',['id'=>$record['id']]),$record['home_name'].' – '.$record['away_name']),$e($record['result'])];
    $table(['Rekord','Verein oder Spieler','Wert'],$rows);
    ?>
</section>
<?php endif; ?>
