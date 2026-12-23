<?php
/** Standalone report for one saved Simulation Lab run. */
$escape = static fn($value): string => htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$number = static fn($value,$decimals=0): string => $value===null?'–':number_format((float)$value,$decimals,',','.');
$percent = static fn($part,$total): string => $total?$number(100*$part/$total,2).' %':'–';
$pairs = static function(array $values): iterable {
    foreach ($values as $label=>$value) yield [$label,$value];
};
$table = static function(array $columns,iterable $rows) use ($escape): void {
    echo '<table><thead><tr>';
    foreach ($columns as $column) echo '<th scope="col">'.$escape($column).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $value) echo '<td>'.$escape($value??'–').'</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
};
$counts = static function(array $values) use ($number): string {
    $items = [];
    foreach ($values as $label=>$value) $items[] = $label.' '.$number($value);
    return $items ? implode(' · ',$items) : '–';
};
$analysis = $run['analysis'];
$games = (int)$run['done'];
$scores = $run['score_rows']??[];
$frequency = [];
$highestMargin = $highestTotal = 0;
foreach ($scores as [$home,$away]) {
    $score = $home.':'.$away;
    $frequency[$score] = ($frequency[$score]??0)+1;
    $highestMargin = max($highestMargin,abs($home-$away));
    $highestTotal = max($highestTotal,$home+$away);
}
arsort($frequency);
$highestWins = $highestScores = [];
foreach (array_keys($frequency) as $score) {
    [$home,$away] = array_map('intval',explode(':',$score));
    if ($highestMargin && abs($home-$away)===$highestMargin) $highestWins[] = $score;
    if ($home+$away===$highestTotal) $highestScores[] = $score;
}
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>RMD Simulation Lab – Auswertung <?= $escape($run['id']) ?></title>
<style>
body{font:1rem/1.5 system-ui,sans-serif;color:#172b4d;background:#f1f5fb;margin:0}
main{max-width:90rem;margin:auto;padding:clamp(.65rem,3vw,2rem)}
header,section{margin:0 0 1.25rem;padding:clamp(.65rem,2.5vw,1.5rem);border:1px solid #d6e0ef;border-radius:.75rem;background:white}
header{background:#0b1730;color:white}header h1,header p{margin:.25rem 0}section h2{margin-top:0}
nav{display:flex;flex-wrap:wrap;gap:.45rem 1rem;margin:0 0 1.25rem} a{color:#1b437e}
h3{margin-top:1.75rem}table{border-collapse:collapse;width:100%;margin:.5rem 0 1.25rem}
th,td{text-align:left;vertical-align:top;padding:.45rem .65rem;border-bottom:1px solid #d6e0ef;overflow-wrap:anywhere;white-space:pre-wrap}
th{background:#e8eff9}tbody tr:nth-child(even){background:#f6f8fc}
@media print{body{background:white;color:black}header{background:white;color:black}thead{display:table-header-group}tr{break-inside:avoid}nav{display:none}}
</style>
</head>
<body><main>
<header>
    <h1>RMD Simulation Lab · Auswertung</h1>
    <p>Lauf <?= $escape($run['id']) ?> · <?= $run['status']==='complete'?'Abgeschlossener Testlauf':'Zwischenstand' ?> · <?= $number($games) ?> von <?= $number($run['target']) ?> Spielen</p>
</header>
<nav aria-label="Abschnitte">
    <a href="#lauf">Testlauf</a><a href="#kennzahlen">Kennzahlen</a><a href="#ergebnisse">Ergebnisse</a>
    <?php if ($report): ?><a href="#abdeckung">Kategorien und Texte</a><a href="#textvarianten">Textvarianten</a><?php endif ?>
</nav>
<section id="lauf">
    <h2>Testlauf</h2>
    <?php
    $table(['Angabe','Wert'],$pairs([
        'Szenario'=>RmdSimulationLab::SCENARIOS[$run['scenario']]??$run['scenario'],
        'Analysemodus'=>RmdSimulationLab::MODES[$run['mode']]??$run['mode'],
        'Gemessene Analysen'=>implode(' · ',array_map(static fn($key)=>RmdSimulationLab::ANALYSES[$key]??$key,$analysis)),
        'Status'=>['complete'=>'Abgeschlossen','paused'=>'Pausiert','cancelled'=>'Abgebrochen','running'=>'Läuft'][$run['status']]??$run['status'],
        'Start (UTC)'=>gmdate('d.m.Y H:i:s',(int)$run['created']),
        'Seed'=>$run['seed'],'Engine'=>$run['strategy'],'Engine-Version'=>$run['engine']??'–',
        'Einstellungen'=>$run['settings']??'–','Archivierter Textbestand'=>$run['inventory']??'–',
    ])); ?>
    <?php if (!empty($run['scenario_counts'])): ?>
        <h3>Szenarien im Lauf</h3>
        <?php $table(['Szenario','Spiele'],array_map(static fn($key,$count)=>[RmdSimulationLab::scenarioLabel($key),$count],
            array_keys($run['scenario_counts']),array_values($run['scenario_counts']))); ?>
    <?php endif ?>
</section>
<section id="kennzahlen">
    <h2>Kennzahlen und Ereignisse</h2>
    <?php $reference = RmdSimulationLab::reference($run); ?>
    <p><?= $escape($reference['note']) ?></p>
    <?php $metrics = RmdSimulationLab::metrics($run);
    $table(['Kennzahl','Richtwert','Messwert'],(static function()use($metrics,$reference,$number) {
        foreach (RmdSimulationLab::TARGETS as $key=>[$label]) {
            if (isset($metrics[$key])) yield [$label,$reference['targets'][$key]??'–',$number($metrics[$key],2)];
        }
    })());
    if (array_intersect($analysis,['stats','tactics'])):
        foreach (['Taktikvergleich nach Spielzeit'=>'team_metrics','Torarten'=>'goal_types','Schusspositionen'=>'shot_zones',
            'Schussentfernungen'=>'shot_distances','Ereignisse'=>'events','Taktik je Mannschaft'=>'tactics'] as $label=>$key):
            if (empty($run[$key])) continue; ?>
            <h3><?= $escape($label) ?></h3>
            <?php $table(['Merkmal','Anzahl'],(static function()use($run,$key) {
                foreach ($run[$key] as $name=>$value) yield [$key==='shot_zones'?(MatchEventMetrics::SHOT_ZONES[$name]??$name):$name,$value];
            })()); ?>
        <?php endforeach;
    else: ?><p>Für diesen Analysemodus wurden keine erweiterten Matchstatistiken ausgewertet.</p><?php endif ?>
    <h3>Torverteilung</h3>
    <?php $table(['Tore','Spiele','Anteil'],(static function()use($run,$number,$percent,$games) {
        foreach ($run['histogram'] as $goals=>$total) yield [$goals===6?'6+':$goals,$number($total),$percent($total,$games)];
    })()); ?>
</section>
<section id="ergebnisse">
    <h2>Ergebnisverteilung</h2>
    <?php $table(['Kennzahl','Anteil'],(static function()use($reference,$number) {
        foreach ($reference['distribution'] as $label=>$value) {
            yield [$label,$number($value,2).($label==='Abstand Heim- und Auswärtssiege'?' Prozentpunkte':' %')];
        }
    })()); ?>
    <p>Höchste Siege <?= $escape(implode(', ',$highestWins)?:'–') ?> · Torreichste Ergebnisse <?= $escape(implode(', ',$highestScores)?:'–') ?></p>
    <?php $table(['Ergebnis','Spiele','Anteil'],(static function()use($frequency,$number,$percent,$games) {
        foreach ($frequency as $score=>$total) yield [$score,$number($total),$percent($total,$games)];
    })()); ?>
    <h3>Alle Einzelergebnisse</h3>
    <?php $table(['Spiel','Heimtore','Gasttore','Ergebnis'],(static function()use($scores) {
        foreach ($scores as $index=>[$home,$away]) yield [$index+1,$home,$away,$home.':'.$away];
    })()); ?>
</section>
<?php if ($report):
    $textMeasured = (bool)array_intersect($analysis,['texts','diagnose']);
    $diagnose = in_array('diagnose',$analysis,true);
    $categories = $report['categories'];
    usort($categories,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
    $summary = [
        ['Kategorien angeboten',$report['triggered'],$report['category_count']],
        ['Aktive Kategorien angeboten',$report['active_triggered'],$report['active']],
        ['Angeboten bei beobachteter Anbindung',$report['reached_triggered'],$report['reached']],
    ];
    if ($textMeasured) $summary[] = ['Texte ausgegeben',$report['used'],$report['text_count']];
    ?>
<section id="abdeckung">
    <h2>Kategorien- und Textabdeckung</h2>
    <?php if (($run['coverage']['rotation']??'')==='least_tried'): ?>
        <p>Die Qualitätsprüfung probiert unter passenden Varianten bevorzugt bisher selten ausgewählte Texte. Die Häufigkeit der Spielszenen wird von der Textrotation nicht beeinflusst.</p>
    <?php endif ?>
    <?php $table(['Kennzahl','Erfasst','Gesamt','Anteil'],array_map(static fn($row)=>
        [$row[0],$number($row[1]),$number($row[2]),$percent($row[1],$row[2])],$summary)); ?>
    <?php if (!$textMeasured): ?><p>Der Textbestand ist enthalten. Die Nutzung einzelner Textvarianten wurde in diesem Modus nicht gemessen.</p><?php endif ?>
    <h3>Abdeckung nach beobachtetem Ereignisbereich</h3>
    <?php $table(['Ereignisbereich','Angeboten','Gesamt','Anteil'],(static function()use($report,$percent) {
        foreach ($report['groups'] as $name=>$group) yield [$name,$group['offered'],$group['total'],$percent($group['offered'],$group['total'])];
    })()); ?>
    <?php if ($diagnose): ?>
        <h3>Ursachen und bestätigte Befunde</h3>
        <p><?= $number($report['issues']) ?> Texte mit bestätigten Befunden</p>
        <?php $table(['Hauptgrund für fehlende Textausgabe','Texte'],$pairs($report['reasons'])); ?>
    <?php endif ?>
    <?php foreach (['Ausgaben und Ereignisausschlüsse'=>'output','Physische und redaktionelle Ereignisschlüssel'=>'physical'] as $label=>$key): ?>
        <h3><?= $escape($label) ?></h3>
        <?php $table(['Ereignis','Anzahl'],$pairs($report[$key])); ?>
    <?php endforeach ?>
    <?php if ($report['event_outcomes']): ?>
        <h3>Ereignisse nach Ausgang</h3>
        <?php $table(['Ereignis','Ausgang','Anzahl'],(static function()use($report) {
            foreach ($report['event_outcomes'] as $type=>$outcomes) {
                foreach ($outcomes as $outcome=>$count) yield [$type,$outcome===''?'–':$outcome,$count];
            }
        })()); ?>
    <?php endif ?>
    <h3>Alle Kategorien</h3>
    <p>Die angebotenen Kategorien stammen aus den Beobachtungen dieses Laufs. Passende Angebote haben die Prüfung gegen den Spielkontext bestanden. Die Textnutzung zählt ausgegebene Varianten. Es gibt keine Sollquote pro Kategorie.</p>
    <?php $table(['Kategorie','Angeboten','Passend','Spiele','Anteil Spiele','Pro Spiel','Textnutzung','Aktive Texte','Befunde','Status','Verwandte Journalereignisse','Familienkontexte je Auswahlversuch','Ausschlüsse vor Textauswahl','Beispielkontext'],
        (static function()use($categories,$number,$textMeasured,$diagnose,$counts) {
            foreach ($categories as $category) {
                $example = $category['example']??null;
                yield [$category['name'],$category['attempts'],$category['allowed']??'–',$category['matches'],$number($category['match_percent'],2).' %',$number($category['per_match'],2),
                    $textMeasured?$category['used'].' / '.$category['texts']:'– / '.$category['texts'],
                    $category['active'],$diagnose?$category['issues']:'–',
                    $category['audit']['status'],
                    $category['audit']['measured']?$counts($category['audit']['related']):'–',
                    $category['audit']['measured']?$counts($category['audit']['sources']):'–',
                    $category['audit']['measured']?$counts($category['audit']['gates']):'–',
                    $example?'Minute '.$example['minute'].' · '.$example['event'].' · '.$example['outcome']:'–'];
            }
        })()); ?>
</section>
<section id="textvarianten">
    <h2>Alle Textvarianten</h2>
    <?php $table(['Kategorie','Text-ID','Status','Text','Messung','Gewicht','Platzhalter','Hauptgrund','Bestätigte Befunde','Hinweise',
        'Wettbewerbstyp','Wettbewerbsphase','Verbindlicher Textkontext','Bevorzugter Textkontext'],
        (static function()use($categories,$counts) {
            foreach ($categories as $category) foreach ($category['entries'] as $entry) {
                yield [$category['name'],$entry['id'],$entry['active']?'Aktiv':'Deaktiviert',$entry['text'],
                    $counts($entry['metrics']),$entry['weight']??'–',implode(', ',$entry['placeholders']??[])?:'–',
                    $entry['main']??'–',implode("\n",$entry['findings']['error']??[])?:'–',
                    implode("\n",$entry['findings']['notice']??[])?:'–',
                    $entry['competition_type']??'–',$entry['competition_phase']??'–',
                    $entry['context_hard']??'–',$entry['context_soft']??'–'];
            }
        })()); ?>
</section>
<?php else: ?>
<section id="abdeckung">
    <h2>Kategorien- und Textabdeckung</h2>
    <p>Für diesen Testlauf wurden keine Daten zur Kategorien- und Textabdeckung erhoben.</p>
</section>
<?php endif ?>
</main></body></html>
