<?php
$moveRows=[];
foreach ($data['leagueMoves'] ?? [] as $move) {
    $from=(int)$move['source_tier'];
    $to=(int)$move['target_tier'];
    $label='Ligaveränderung';
    $class='';
    if ($move['decision_kind']==='sanction') $label='Ligazuweisung · Sanktion';
    if ($move['decision_kind']==='sporting' && $from && $to && $from!==$to) {
        $label=$to<$from?'↑ Aufstieg':'↓ Abstieg';
        $class=$to<$from?'rfi-up':'rfi-down';
    }
    $season=$seasons[$move['cycle_id']]['name'] ?? 'Saison #'.$move['cycle_id'];
    $successor=$seasons[$move['successor_cycle']]['name'] ?? '—';
    $clubLinkValue = isset($clubs[$move['club_id']])
        ? $nameCell($url('clubs',['club'=>$move['club_id']]),$move['club_name'],'club',$move['crest'])
        : $e($move['club_name'] ?? 'Verein #'.$move['club_id']);
    $moveRows[]=[
        $a($url('history',['cycle'=>$move['cycle_id']]).'#fw-season-moves',$season),
        $clubLinkValue,
        '<b class="'.$class.'">'.$e($label).'</b>',
        $e($move['source_name'].' → '.$move['target_name']),
        $n($move['table_rank']),$n($move['points']),
        $e($successor),$e(date('d.m.Y',(int)$move['completed_at'])),
    ];
}
?>
<section class="fw-panel" id="fw-season-moves"><h3>Auf- und Abstiege &amp; Ligaveränderungen</h3>
    <?php if ($moveRows): $table(['Saison','Verein','Entscheidung','Bisherige → neue Liga','Abschlussplatz','Punkte','Folgesaison','Bestätigt'],$moveRows);
    else: $noData('Für diese Auswahl sind keine bestätigten Ligaveränderungen dokumentiert.'); endif ?>
</section>
