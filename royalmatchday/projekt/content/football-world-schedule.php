<?php foreach (['live'=>'Laufende Spiele','next'=>'Kommende Begegnungen'] as $stage=>$label):
    $matchesToday = $data['schedule'][$stage] ?? [];
    $matchesToday = array_filter($matchesToday,static fn($game)=>$matches($game['home_name'].' '.$game['guest_name'].' '.$game['pokalname']));
    if (!$matchesToday) continue;
?>
<h4 class="fw-analysis-label"><?= $e($label) ?></h4>
<?php
    $rows=[];
    foreach ($matchesToday as $game) {
        $target = $public ? $internal('public-results',['liga'=>$game['liga_id'],'saison'=>$cycle])
            : $internal('match',['id'=>$game['id']]);
        $separator = $stage==='live' ? ' '.$game['home_tore'].':'.$game['gast_tore'].' ' : ' – ';
        $crest = static function ($file) use ($load,$e): string {
            $image=$load('club',$file);
            return $image ? '<img src="'.$e($image).'" alt="" width="18" height="18" loading="lazy">' : '';
        };
        $label = '<a class="fw-fixture-link" href="'.$e($target).'">'.$crest($game['home_logo']).
            $e($game['home_name'].$separator.$game['guest_name']).$crest($game['guest_logo']).'</a>';
        $rows[]=[$label,$e($game['pokalname'] ?: $game['league_name']),
            $stage==='live' ? (int)$game['minutes'].'′' : $e(date('d.m. · H:i',(int)$game['datum']))];
    }
    $table(['Begegnung','Wettbewerb',$stage==='live'?'Minute':'Anstoß'],$rows);
endforeach ?>

