<?php
$profile=$data['playerProfile']??[];
$history=$public?($data['playerHistory']??[]):($profile['history']??[]);
$last=$history[0]??[];
$name=$profile['name']??$last['player_name']??'Spielerprofil';
$tabs=['overview'=>'Übersicht','performance'=>'Leistungsdaten','attributes'=>'Attribute','evolution'=>'Entwicklung',
    'market'=>'Marktwert','transfers'=>'Transfers','career'=>'Karriere','awards'=>'Titel & Erfolge'];
if (!$public && isset($profile['vertrag_spiele'])) $tabs['contracts']='Vertrag';
$tab=$param('profile');
$tab=isset($tabs[$tab])?$tab:'overview';
$portrait=$load('player',$profile['picture']??$last['picture']??'');
$positions=['T'=>[8,50],'LV'=>[25,15],'IV'=>[25,50],'RV'=>[25,85],'LM'=>[50,15],'DM'=>[39,50],
    'ZM'=>[52,50],'OM'=>[65,50],'RM'=>[50,85],'LS'=>[83,15],'MS'=>[85,50],'RS'=>[83,85]];
$playerPositions=array_values(array_unique(array_filter([$profile['position_main']??null,$profile['position_second']??null,$profile['position_third']??null])));
$performance=$profile['performance']??[];
$careerRows=[];
foreach ($history as $row) {
    $careerRows[]=[
        $a($url('history',['cycle'=>$row['cycle_id']]),$row['season']),
        empty($row['club_name'])?'—':$nameCell($url('clubs',['club'=>$row['club_id'],'cycle'=>$row['cycle_id']]),$row['club_name'],'club',$row['club_picture']),
        $competitionLabel($row['league_name']??'—'),$e($row['position']),...($public?[]:[$n($row['strength'],1)]),$money($row['market_value'])
    ];
}
$currentMarket=$profile['marktwert']??null;
$marketPoints=[];
foreach (array_reverse($history) as $row) if ($row['market_value']!==null && !empty($row['recorded_at'])) {
    $marketPoints[]=['at'=>(int)$row['recorded_at'],'value'=>(int)$row['market_value'],'season'=>$row['season'],
        'cycle'=>(int)$row['cycle_id'],'club'=>$row['club_name'],'crest'=>$row['club_picture']];
}
$now=(int)getNowAsTimestamp();
if ($currentMarket!==null) $marketPoints[]=['at'=>$now,'value'=>(int)$currentMarket,'season'=>'Aktuell',
    'cycle'=>(int)(array_key_first($seasons)??0),'club'=>$profile['club_name']??'','crest'=>$profile['crest']??''];
usort($marketPoints,static fn($a,$b)=>$a['at']<=>$b['at']);
$range=$param('range');
$ranges=['current'=>'Aktuelle Saison','previous'=>'Letzte Saison','6m'=>'6 Monate','1y'=>'1 Jahr','2y'=>'2 Jahre','all'=>'Gesamt'];
if (!isset($ranges[$range])) $range='all';
$marketChart=static function() use ($marketPoints,$money,$e,$noData,$ranges,$range,$now,$url,$id,$seasons,$load) {
    if (!$marketPoints) { $noData(); return; }
    $last=$marketPoints[array_key_last($marketPoints)];
    $high=$marketPoints[0];
    foreach ($marketPoints as $point) if ($point['value']>$high['value']) $high=$point;
    $previous=count($marketPoints)>1?$marketPoints[count($marketPoints)-2]:null;
    echo '<div class="rfd-trend-summary"><div>Aktueller Stand<strong>'.$e($money($last['value'])).'</strong></div><div>Höchster erfasster Wert<strong>'.$e($money($high['value'])).'</strong><small>'.date('d.m.Y',$high['at']).'</small></div>';
    if ($previous) { $diff=$last['value']-$previous['value']; echo '<div>Letzte Veränderung<strong>'.$e(($diff>0?'+':'').$money($diff)).'</strong><small>'.($previous['value']>0?$e(number_format(100*$diff/$previous['value'],1,',','.').' %'):'—').'</small></div>'; }
    echo '</div><nav class="fw-switch rfd-chart-ranges" aria-label="Marktwertzeitraum">';
    foreach ($ranges as $key=>$label) echo '<a '.($key===$range?'aria-current="page"':'').' href="'.$e($url('players',['player'=>$id,'profile'=>'market','range'=>$key])).'">'.$e($label).'</a>';
    echo '</nav>';
    $cycles=array_keys($seasons);
    $filtered=array_values(array_filter($marketPoints,static fn($p)=>match($range){
        'current'=>$p['cycle']===(int)($cycles[0]??0),'previous'=>$p['cycle']===(int)($cycles[1]??0),
        '6m'=>$p['at']>=strtotime('-6 months',$now),'1y'=>$p['at']>=strtotime('-1 year',$now),'2y'=>$p['at']>=strtotime('-2 years',$now),default=>true}));
    if (!$filtered) { $noData('Für diesen Zeitraum sind keine veröffentlichten Marktwerte vorhanden.'); return; }
    $max=max(1,max(array_column($filtered,'value')));$top=ceil($max/4)*4;
    $first=$filtered[0]['at'];$end=$filtered[array_key_last($filtered)]['at'];$duration=max(1,$end-$first);
    echo '<div class="rfd-chart-frame"><svg viewBox="0 0 760 280" class="rfd-market-line" role="group" aria-label="Marktwertverlauf in Euro">';
    for ($i=0;$i<=4;$i++) { $y=20+$i*53; echo '<line x1="120" y1="'.$y.'" x2="735" y2="'.$y.'" class="rfd-chart-grid"/><text x="110" y="'.($y+4).'" text-anchor="end">'.$e($money($top*(4-$i)/4)).'</text>'; }
    $coords=[];$labels=[];
    foreach ($filtered as $index=>$point) {
        $x=$first===$end?425:120+615*($point['at']-$first)/$duration;$y=232-212*$point['value']/$top;$coords[]=[$x,$y];
        if ($index===0 || $index===count($filtered)-1 || $index%max(1,(int)ceil(count($filtered)/5))===0) $labels[]=[$x,date('d.m.y',$point['at'])];
    }
    if (count($coords)>1) echo '<polyline class="rfd-chart-line" points="'.implode(' ',array_map(static fn($v)=>implode(',',$v),$coords)).'"/>';
    foreach ($filtered as $index=>$point) {
        [$x,$y]=$coords[$index];$prior=$filtered[$index-1]['value']??null;
        $tip=date('d.m.Y',$point['at']).' · '.$money($point['value']).' · '.$point['club'].' · '.$point['season'].($prior!==null?' · Veränderung '.$money($point['value']-$prior):'');
        echo '<circle class="rfd-chart-point" tabindex="0" role="img" aria-label="'.$e($tip).'" cx="'.$x.'" cy="'.$y.'" r="6"><title>'.$e($tip).'</title></circle>';
    }
    foreach ($labels as [$x,$label]) echo '<text x="'.$x.'" y="257" text-anchor="middle">'.$e($label).'</text>';
    echo '</svg></div><div class="rfd-chart-career">';
    $lastClub=null;
    foreach ($filtered as $point) if ($point['club']!==$lastClub && $point['club']) {
        $lastClub=$point['club'];$crest=$load('club',$point['crest']);
        echo '<span>'.($crest?'<img src="'.$e($crest).'" alt="">':'').$e($point['club']).'</span>';
    }
    echo '</div><p class="fw-note">Dargestellt werden tatsächlich archivierte Stände und der aktuelle Marktwert.</p>';
};
?>
<?php if (!$profile && !$last): ?>
    <section class="fw-panel"><?php $noData('Dieses Spielerprofil ist nicht verfügbar.'); ?></section>
<?php else: ?>
<article class="rfd-player">
    <section class="fw-panel rfd-player-header">
        <div class="rfd-player-identity">
            <?php if ($portrait): ?><img class="rfd-player-portrait" src="<?= $e($portrait) ?>" alt="<?= $e($name) ?>">
            <?php else: ?><span class="rfd-player-placeholder" aria-label="Kein Spielerbild verfügbar">👤</span><?php endif ?>
            <div class="rfd-player-name">
                <small><?= !empty($profile['number'])?'#'.$e($profile['number']).' · ':'' ?><?= $e($profile['position_main']??$last['position']??'') ?></small>
                <h2><?= $e($name) ?></h2>
                <?php if (!empty($profile['club_name'])): ?><p><?= $nameCell($url('clubs',['club'=>$profile['verein_id']]),$profile['club_name'],'club',$profile['crest']??'') ?><?php if (!empty($profile['league_id'])): ?> · <?= $leagueLink(['id'=>$profile['league_id'],'name'=>$profile['league_name'],'logo'=>$profile['league_logo']]) ?><?php endif ?></p><?php endif ?>
                <p><?= $nationalityMark($profile['nation']??null) ?> · <?= $e(implode(' · ',array_filter([isset($profile['age'])?$profile['age'].' Jahre':null,
                    ['first'=>'Profimannschaft','reserve'=>'Reserve','u19'=>'Jugend'][$profile['team_type']??'']??null]))) ?></p>
            </div>
            <dl class="rfd-player-metrics"><div><dt>Marktwert</dt><dd><?= $money($currentMarket) ?></dd></div>
                <?php if (!$public): ?><div><dt>Spielerstärke</dt><dd><?= $n($profile['w_staerke']??null,1) ?></dd></div><?php endif ?></dl>
        </div>
        <nav class="rfd-profile-tabs" aria-label="Spielerprofil">
            <?php foreach ($tabs as $key=>$label): ?><a href="<?= $e($url('players',['player'=>$id,'profile'=>$key])) ?>" <?= $tab===$key?'aria-current="page"':'' ?>><?= $e($label) ?></a><?php endforeach ?>
        </nav>
    </section>
    <?php if ($tab==='overview'): ?>
    <div class="rfd-player-grid">
        <section class="fw-panel"><h3>Spielerdaten</h3><dl class="rfd-player-facts">
            <?php foreach (['Geburtsdatum'=>$profile['geburtstag']??null,'Alter'=>$profile['age']??null,'Nationalität'=>$profile['nation']??null,
                'Position'=>$profile['position_main']??null,'Rückennummer'=>$profile['number']??null,'Größe'=>isset($profile['groesse'])?$profile['groesse'].' cm':null,'Starker Fuß'=>$profile['starker_fuss']??null] as $label=>$value): ?>
                <div><dt><?= $e($label) ?></dt><dd><?= $label==='Nationalität'?$nationalityMark($value):$e($value??'—') ?></dd></div>
            <?php endforeach ?>
        </dl></section>
        <section class="fw-panel"><h3>Positionsprofil</h3><?php if (!$playerPositions) $noData('Für diesen Spieler sind noch keine genauen Positionsdaten veröffentlicht.'); ?><div class="rfd-profile-pitch" role="img" aria-label="<?= $e('Positionen: '.implode(', ',$playerPositions)) ?>">
            <i class="rfd-pitch-mid"></i><i class="rfd-pitch-circle"></i><i class="rfd-pitch-box left"></i><i class="rfd-pitch-box right"></i>
            <?php foreach ($playerPositions as $index=>$pos): if (!isset($positions[$pos])) continue; [$x,$y]=$positions[$pos]; ?>
                <b class="<?= $index?'secondary':'' ?>" style="left:<?= $x ?>%;top:<?= $y ?>%"><?= $e($pos) ?></b>
            <?php endforeach ?>
        </div></section>
        <section class="fw-panel"><h3>Marktwertentwicklung</h3><?php $marketChart(); ?><p class="fw-more"><?= $a($url('players',['player'=>$id,'profile'=>'market']),'Marktwertdetails →') ?></p></section>
        <section class="fw-panel"><h3>Saisonleistung</h3><?php $cards(['Spiele'=>$n($performance['matches']??null),'Tore'=>$n($performance['goals']??null),'Vorlagen'=>$n($performance['assists']??null),'Ø Note'=>$n($performance['grade_avg']??null,2)]); ?></section>
    </div>
    <?php elseif ($tab==='market'): ?>
        <section class="fw-panel"><h3>Marktwertentwicklung</h3><?php $marketChart(); ?></section>
    <?php elseif ($tab==='transfers'): ?>
        <section class="fw-panel"><h3>Transferhistorie</h3><?php $rows=[];
            foreach ($data['playerTransfers']??[] as $entry) $rows[]=[$e(date('d.m.Y',(int)$entry['datum'])),
                $nameCell($url('clubs',['club'=>$entry['from_id']]),$entry['from_name'],'club',$entry['from_logo']),
                $nameCell($url('clubs',['club'=>$entry['to_id']]),$entry['to_name'],'club',$entry['to_logo']),
                $e((int)$entry['loan']?'Leihe':'Transfer'),...($public?[]:[$money($entry['amount'])])];
            $table($public?['Datum','Von','Zu','Art']:['Datum','Von','Zu','Art','Ablöse / Leihgebühr'],$rows); ?>
        </section>
    <?php elseif ($tab==='contracts'): ?>
        <section class="fw-panel"><h3>Vertrag</h3><?php $cards(['Restlaufzeit (Spiele)'=>$n($profile['vertrag_spiele']??null)]); ?></section>
    <?php elseif ($tab==='performance'): ?>
        <section class="fw-panel"><h3>Leistungsdaten der ausgewählten Saison</h3><?php
            $rows=[]; foreach (['matches'=>'Spiele','minutes'=>'Minuten','goals'=>'Tore','assists'=>'Vorlagen','yellow'=>'Gelbe Karten','red'=>'Rote Karten','grade_avg'=>'Ø Note'] as $key=>$label)
                if (isset($performance[$key])) $rows[]=[$e($label),$n($performance[$key],$key==='grade_avg'?2:0)];
            $table(['Statistik','Wert'],$rows); ?></section>
    <?php elseif ($tab==='attributes'): ?>
        <section class="fw-panel"><h3>Spielerattribute</h3>
            <?php if (empty($profile['attribute_groups'])) $noData(); ?>
            <div class="rfd-attribute-grid"><?php foreach ($profile['attribute_groups']??[] as $group): ?>
                <section><h4><?= $e($group['label']) ?></h4>
                    <?php foreach ($group['items'] as $attr): $value=(int)$attr['value']; ?>
                        <div class="rfd-attribute"><label><?= $e($attr['label']) ?></label><strong><?= $n($value) ?></strong>
                            <progress max="100" value="<?= $value ?>" class="<?= $value>=80?'high':($value>=70?'medium':'low') ?>" aria-label="<?= $e($attr['label']) ?>"></progress>
                        </div>
                    <?php endforeach ?>
                </section>
            <?php endforeach ?></div>
        </section>
        <?php if (!empty($profile['playstyles'])): ?><section class="fw-panel"><h3>Individuelle Spielweisen</h3><div class="rfd-attribute-grid">
            <?php foreach ($profile['playstyles'] as $index=>$style): ?><section><small><?= $e(['Primär','Sekundär','Dritte'][$index]) ?></small><h4><?= $e($style) ?></h4></section><?php endforeach ?>
        </div></section><?php endif ?>
    <?php elseif ($tab==='evolution'): ?>
        <section class="fw-panel"><h3>Stärkenentwicklung</h3><?php $rows=[];
            foreach ($profile['evolution']??[] as $entry) $rows[]=[$e(date('d.m.Y',(int)$entry['at'])),$n($entry['strength'],1)];
            $table(['Datum','Stärke'],$rows); ?></section>
    <?php elseif ($tab==='awards'): ?>
        <section class="fw-panel"><h3>Titel & Erfolge</h3><?php $rows=[];
            foreach ($profile['awards']??[] as $entry) $rows[]=[$e($entry['award_name']??'—'),$e($entry['season_name']??'—'),$competitionLabel($entry['league_name']??'—')];
            $table(['Auszeichnung','Saison','Wettbewerb'],$rows); ?></section>
    <?php endif ?>
    <?php if ($tab==='overview'||$tab==='career'): ?><section class="fw-panel"><h3>Karrierehistorie</h3>
        <?php $table($public?['Saison','Verein','Liga','Position','Archivierter Marktwert']:['Saison','Verein','Liga','Position','Archivierte Stärke','Archivierter Marktwert'],$careerRows); ?></section><?php endif ?>
    <?php if (!$public): ?><p class="fw-more"><?= $a($playerProfile($id),'Vollständiges Manager-Spielerprofil →') ?> · <?= $a($url('compare',['players'=>(string)$id]),'Mit weiteren Spielern vergleichen →') ?></p><?php endif ?>
</article>
<?php endif ?>
