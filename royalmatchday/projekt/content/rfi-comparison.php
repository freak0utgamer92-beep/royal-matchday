<?php
$selected=$data['comparisonPlayers']??[];
$candidates=$selected+array_column($data['comparisonCandidates']??[],null,'id');
$selectedIds=implode(',',array_keys($selected));
$comparisonCycle=(int)($data['cycle']['id']??0);
$min=$data['comparisonMinimum']??450;
?>
<script src="<?= $e($root.'js/rfi-comparison.js?v=1') ?>" defer></script>
<section class="fw-panel"><h3>Spieler auswählen</h3>
    <form class="fw-filters" action="<?= $e($root) ?>" method="get">
        <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="compare">
        <input type="hidden" name="players" value="<?= $e($selectedIds) ?>"><input type="hidden" name="cycle" value="<?= $comparisonCycle ?>">
        <label>Spielername <input type="search" name="q" value="<?= $e($query) ?>" maxlength="100"></label><button>Suchen</button>
    </form>
    <form action="<?= $e($root) ?>" method="get" class="rfi-compare-form" data-rfi-compare>
        <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="compare">
        <input type="hidden" name="q" value="<?= $e($query) ?>">
        <label>Saison für Leistungsdaten <?php $choice('cycle',(string)$comparisonCycle,'Aktuelle Saison',array_column($seasons,'name','id')); ?></label>
        <fieldset><legend>Zwei bis vier Spieler</legend>
        <div class="rfi-compare-options">
            <?php foreach ($candidates as $id=>$item): ?><label><input type="checkbox" name="players[]" value="<?= (int)$id ?>"<?= isset($selected[$id])?' checked':'' ?>> <?= $e($item['name']) ?></label><?php endforeach ?>
        </div></fieldset>
        <span data-rfi-selection aria-live="polite"></span>
        <button type="submit">Vergleichen</button>
    </form>
</section>
<?php if (count($selected)<2): $noData('Wähle mindestens zwei sichtbare Spieler.'); return; endif ?>
<?php $rfiSave('comparison',['players'=>$selectedIds,'cycle'=>$comparisonCycle],'Vergleich speichern'); ?>
<div class="rfi-compare-cards">
<?php foreach ($selected as $player): ?>
    <article class="fw-panel">
        <h3><?= $a($url('players',['player'=>$player['id']]),$player['name']) ?></h3>
        <div class="rfi-compare-person">
            <?php if ($portrait=$load('player',$player['picture'])): ?><img src="<?= $e($portrait) ?>" alt="" loading="lazy"><?php endif ?>
            <div><?= !empty($player['verein_id'])?$nameCell($url('clubs',['club'=>$player['verein_id']]),$player['club_name'],'club',$player['crest']):'—' ?>
            <p><?= $e(implode(' · ',array_filter([$player['position_main']?:$player['position'],$player['nation'],$player['age']?$player['age'].' Jahre':'']))) ?></p></div>
        </div>
    </article>
<?php endforeach ?>
</div>
<?php $head=['Merkmal',...array_column($selected,'name')]; ?>
<section class="fw-panel"><h3>Spielerprofil</h3><?php
$rows=[];
foreach (['w_staerke'=>'Stärke','potenzial'=>'Potenzial','marktwert'=>'Marktwert','vertrag_spiele'=>'Vertragslaufzeit (Spiele)','team_type'=>'Mannschaft'] as $field=>$label) {
    $row=[$label];
    foreach ($selected as $player) {
        $value=$player[$field];
        $row[]=match($field) {
            'marktwert'=>$money($value),'w_staerke','potenzial'=>$n($value && $value>0?$value:null,1),
            'team_type'=>match($value){'first'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend',default=>'—'},
            default=>$n($value),
        };
    }
    $rows[]=$row;
}
$table($head,$rows);
?></section>
<section class="fw-panel"><h3>Positionsattribute · Skala 1–100</h3><?php
$keys=[];
foreach ($selected as $player) foreach ($player['attributes'] as $key=>$attr) $keys[$key]=$attr['label'];
$rows=[];
foreach ($keys as $key=>$label) {
    $row=[$e($label)];
    foreach ($selected as $player) {
        $value=$player['attributes'][$key]['value']??null;
        $row[]=$value===null?'—':'<span class="rfi-attribute"><progress max="100" value="'.(int)$value.'" aria-label="'.$e($label).'"></progress><b>'.(int)$value.'</b></span>';
    }
    $rows[]=$row;
}
$table($head,$rows);
?><p class="fw-note">Die gezeigten Attribute richten sich nach der Hauptposition des Spielers.</p></section>
<section class="fw-panel"><h3>Pflichtspielleistung · <?= $e($data['cycle']['name']??'Saison') ?></h3><?php
$rows=[];
foreach (['matches'=>'Spiele','minutes'=>'Minuten','goals'=>'Tore','assists'=>'Vorlagen','scorer'=>'Scorer','grade_avg'=>'Ø Note',
    'saves'=>'Paraden','tackles'=>'Gewonnene Zweikämpfe','interceptions'=>'Abgefangene Bälle','goals90'=>'Tore pro 90 Min.',
    'assists90'=>'Vorlagen pro 90 Min.'] as $key=>$label) {
    $row=[$label];
    foreach ($selected as $player) {
        $perf=$player['performance'];
        $minutes=$perf['minutes']??0;
        $value=match($key) {
            'scorer'=>$minutes?$perf['goals']+$perf['assists']:null,
            'goals90'=>$minutes>=$min?$perf['goals']*90/$minutes:null,
            'assists90'=>$minutes>=$min?$perf['assists']*90/$minutes:null,
            'grade_avg'=>!empty($perf[$key])?$perf[$key]:null,
            default=>$perf[$key]??null,
        };
        $row[]=$n($value,in_array($key,['grade_avg','goals90','assists90'],true)?2:0);
    }
    $rows[]=$row;
}
$table($head,$rows);
?><p class="fw-note">Werte pro 90 Minuten erscheinen ab <?= $n($min) ?> Einsatzminuten in der gewählten Saison.</p></section>
<section class="fw-panel"><h3>Saisonverläufe und Vereinsstationen</h3><?php
$bySeason=[];
foreach ($selected as $player) foreach ($player['history'] as $row) {
    $bySeason[$row['cycle_id']][$player['id']]=$row;
}
krsort($bySeason,SORT_NUMERIC);
$rows=[];
foreach ($bySeason as $cycleId=>$entries) {
    $row=[$a($url('history',['cycle'=>$cycleId]),reset($entries)['season'])];
    foreach ($selected as $player) {
        $record=$entries[$player['id']]??[];
        $row[]=$record?$e(($record['club_name']?:'—').' · '.$n($record['strength'],1).' · '.$money($record['market_value'])):'—';
    }
    $rows[]=$row;
}
$table(['Saison · Verein, Stärke und Marktwert',...array_column($selected,'name')],$rows);
?><div class="rfi-compare-form">
<?php foreach ($selected as $player): ?>
<p><b><?= $e($player['name']) ?></b> · <?= $a($internal('player',['id'=>$player['id'],'tab'=>'history']),'Spielerhistorie mit Transfers') ?>
    <?php if ($player['awards']): ?> · <?= $e(implode(', ',array_unique(array_filter(array_column($player['awards'],'award_name'))))) ?><?php endif ?></p>
<?php endforeach ?>
</div></section>

<section class="fw-panel"><h3>Veröffentlichte Stärkenupdates</h3><?php
$updates=[];
foreach ($selected as $player) foreach (array_slice($player['evolution'],0,12) as $update) {
    $day=date('Y-m-d',(int)$update['at']);
    $updates[$day][$player['id']]??=$update['strength'];
}
krsort($updates);
$rows=[];
foreach ($updates as $day=>$values) {
    $row=[date('d.m.Y',strtotime($day))];
    foreach ($selected as $player) $row[]=$n($values[$player['id']]??null,1);
    $rows[]=$row;
}
$table(['Veröffentlicht am',...array_column($selected,'name')],$rows);
?></section>
