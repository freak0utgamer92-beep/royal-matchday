<?php
$compareValue=static fn(array $stats,string $key): string=>acEsc(PlayerRatingService::format($stats[$key]??null));
$beforeSquad=$squadComparison['before'];
$afterSquad=$squadComparison['after'];
?>
<p>Profikader <?=$compareValue($beforeSquad,'mean')?> → <?=$compareValue($afterSquad,'mean')?>
    · Vereinsstärke <?=$compareValue($beforeSquad,'overall')?> → <?=$compareValue($afterSquad,'overall')?>
    · Ø RMD-Potenzial <?=$compareValue($beforeSquad,'potential_mean')?> → <?=$compareValue($afterSquad,'potential_mean')?>
    <?php if (isset($beforeSquad['players'])): ?>
    (<?=(int)$beforeSquad['potential_known']?> → <?=(int)$afterSquad['potential_known']?> von <?=(int)$afterSquad['players']?> mit Potenzial)
    <?php endif; ?>
</p>
<?php foreach (['up'=>'Größte Aufwertungen','down'=>'Größte Abwertungen'] as $direction=>$label):
    if (!isset($squadComparison['extremes'][$direction])) continue;
    $extremes=$squadComparison['extremes'][$direction]; ?>
<p><?=acEsc($label)?> · <?=acEsc($extremes?implode(' · ',array_map(
    static fn($row)=>$row['name'].' '.PlayerRatingService::formatChange($row['delta']),$extremes)):'—')?></p>
<?php endforeach; ?>
<?php if (isset($squadComparison['missing'])): $missing=$squadComparison['missing']; ?>
<p>Quellenlücken bei <?=(int)$squadComparison['rated_first']?> Profis mit Bewertungsvorschlag ·
    FMInside <?=(int)$missing['fm']?> · Marktwert <?=(int)$missing['market']?> ·
    Positionsleistung <?=(int)$missing['performance']?> · FM-Karrierepotenzial <?=(int)$missing['potential']?></p>
<?php endif; ?>
