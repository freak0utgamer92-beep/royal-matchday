<?php
if (!defined('BASE_FOLDER')) exit;

$tabs = ['grundlagen'=>'Grundlagen','staerke'=>'Stärke & Attribute','potenzial'=>'Potenzial & Entwicklung','karriere'=>'Alter & Karriere','beispiele'=>'Spielerbeispiele','nachwuchs'=>'Nachwuchs & Training'];
$fmt = static fn($n) => number_format($n,1,',','.');
$photo = static function ($key,$name) use ($asset,$esc) {
    ?><img class="pe-photo" src="<?= $esc($asset('img/player-evolution/'.$key.'.png')) ?>" alt="<?= $esc($name) ?>" loading="lazy"><?php
};
$table = static function ($head,$rows) use ($esc) {
    ?><div class="pe-table" tabindex="0"><table><thead><tr><?php foreach ($head as $cell): ?><th scope="col"><?= $esc($cell) ?></th><?php endforeach ?></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($row as $i=>$cell): ?><?php if ($i===0): ?><th scope="row"><?= $esc($cell) ?></th><?php else: ?><td><?= $esc($cell) ?></td><?php endif ?><?php endforeach ?></tr><?php endforeach ?></tbody></table></div><?php
};
$bar = static function ($label,$value,$display=null,$color='blue') use ($esc) {
    ?><div class="pe-bar"><div><span><?= $esc($label) ?></span><strong><?= $esc($display??$value) ?></strong></div><div class="pe-track"><span class="pe-<?= $esc($color) ?>" style="width:<?= (float)$value ?>%"></span></div></div><?php
};
$chart = static function ($values,$labels) use ($fmt,$esc) {
    ?><div class="pe-chart" data-chart="<?= $esc(json_encode($values)) ?>" data-labels="<?= $esc(json_encode($labels)) ?>"><canvas aria-hidden="true"></canvas><div class="pe-chart-values"><?php foreach ($values as $i=>$value): ?><span><small><?= $esc($labels[$i]) ?></small><b><?= $fmt($value) ?></b></span><?php endforeach ?></div></div><?php
};
$changes = static function ($rows) use ($table) {
    $table(['Attribut','Vorher','Nachher','Änderung'],array_map(static function($row) {
        $diff=$row[2]-$row[1];
        return [...$row,($diff>0?'+':'').$diff];
    },$rows));
};
$matrices = [
    'Mittelstürmer'=>[['Abschluss',25,92],['Positionierung',17,90],['Offensivlaufwege',14,88],['Abschluss unter Druck',12,91],['Kopfball',12,85],['Ballannahme',12,87],['Kaltschnäuzigkeit',8,94]],
    'Flügelspieler'=>[['Dribbling',19,92],['Geschwindigkeit',16,94],['Flanken',16,85],['Offensivlaufwege',13,88],['Antritt',12,93],['Ballkontrolle',13,90],['Abschluss',11,83]],
];
?>
<article class="pw-container pw-subpage pw-world-wide pwg pe" id="player-evolution">
    <header class="pe-hero">
        <p class="pwg-kicker">Spielwelt · Spieler &amp; Spielerentwicklung</p>
        <h1>Jeder Spieler schreibt seine eigene Geschichte.</h1>
        <p><?= $esc($guide['intro']) ?></p>
        <div class="pe-brand"><span>ROYAL MATCHDAY TECHNOLOGY</span><strong>PLAYER EVOLUTION</strong><span>Every player. Every decision. Every career.</span></div>
        <dl class="pe-facts"><div><dt>Stärkeabstufungen</dt><dd>991</dd></div><div><dt>Stärkenupdates pro Saison</dt><dd>2</dd></div><div><dt>Mannschaftsbereiche</dt><dd>3</dd></div></dl>
    </header>
    <nav class="pe-tabs" aria-label="Themen zur Spielerentwicklung"><?php foreach ($tabs as $id=>$name): ?><a href="#<?= $id ?>"><?= $esc($name) ?></a><?php endforeach ?></nav>
    <div class="pe-section" id="grundlagen">
        <section class="pw-panel pe-panel"><h2>Mehr als nur eine Spielerstärke</h2>
            <p>Bei Royal Matchday besitzt jeder Spieler individuelle Fähigkeiten, unterschiedliche Spielstile, ein eigenes Entwicklungspotenzial und eine persönliche Karrieregeschichte. Während die reale Fußballwelt die Grundlage für die erstmalige Bewertung bildet, schreiben die Spieler anschließend ihre eigene Geschichte innerhalb von Royal Matchday.</p>
            <p>Ein heute noch unbekannter Nachwuchsspieler könnte in einigen Saisons zu einem gefragten Nationalspieler werden. Gleichzeitig kann ein hoch eingeschätztes Talent hinter seinen Erwartungen zurückbleiben. Deine Entscheidungen als Manager können dabei einen entscheidenden Unterschied machen.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Unser Spielersystem im Überblick</h2>
            <?php $table(['Eigenschaft','RMD-System'],[['Spielerstärke','1,0 bis 100,0'],['Potenzial','1,0 bis 100,0'],['Einzelattribute','1 bis 100'],['Stärkeentwicklung','Eine Nachkommastelle'],['Alterung','Nach realem Geburtsdatum'],['Stärkenupdates','Winterpause und Saisonende'],['Entwicklungsberechnung','Kontinuierlich im Hintergrund'],['Individuelle Spielstile','Bis zu drei pro Spieler'],['Mannschaften','Profis, Reserve und Jugend']]); ?>
            <h3>Fünf Spieler derselben Position</h3>
            <?php foreach ([85.7,85.3,85,84.6,84.2] as $i=>$v) $bar('Spieler '.chr(65+$i),$v,$fmt($v)); ?>
            <p>Durch die feinere Abstufung werden auch kleinere Entwicklungen sichtbar.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Woher kommen die Spielerstärken?</h2><p>Die erstmalige Bewertung realer Fußballspieler basiert auf verschiedenen Informationsquellen, die für unsere Fußballwelt aufbereitet werden.</p>
            <?php $table(['Datenquelle','Verwendung'],[['Transfermarkt','Spielerdaten, Alter, Position, Verein und Marktwert'],['FMInside','Ausgangsstärke und Potenzial'],['Leistungsdaten','Einsatzzeiten, Statistiken und Leistungen, sofern verfügbar'],['Reales Wettbewerbsniveau','Einordnung der sportlichen Qualität'],['RMD-Spielstil-System','Individuelle Spielereigenschaften']]); ?>
            <ol class="pe-flow"><?php foreach ([['Reale Spielerdaten','Transfermarkt, FMInside und Leistungsinformationen'],['RMD-Ausgangsbewertung','Berechnung von Zielstärke und Potenzial'],['Individuelle Attributgenerierung','Position, Alter, Spielstil und Spielertyp'],['Fertiger RMD-Spieler','Beginn der individuellen Karriere'],['RMD PlayerEvolution','Langfristige Entwicklung innerhalb der Spielwelt']] as [$title,$desc]): ?><li><b><?= $esc($title) ?></b><span><?= $esc($desc) ?></span></li><?php endforeach ?></ol>
            <h3>Beispiele aus unserer Importvorschau</h3><div class="pe-grid two">
            <?php foreach ([['grabara','Kamil Grabara',72,'74,3','75,9'],['vicario','Guglielmo Vicario',73,'75,3','77,8']] as [$key,$name,$fm,$strength,$potential]): ?><div class="pe-card"><?php $photo($key,$name); ?><h3><?= $esc($name) ?></h3><p>Torwart</p><?php $table(['Merkmal','Wert'],[['Marktwert','12 Mio. €'],['FMInside',$fm],['RMD-Stärke',$strength],['Potenzial',$potential]]); ?></div><?php endforeach ?></div>
            <p>Obwohl beide Spieler denselben Marktwert besitzen, unterscheiden sich ihre Spielerstärken und Entwicklungsmöglichkeiten. Auch Spieler ohne bekannten Marktwert oder vollständige Leistungsdaten erhalten eine alters-, positions- und wettbewerbsbezogene Bewertung.</p>
        </section>
    </div>
    <div class="pe-section" id="staerke">
        <section class="pw-panel pe-panel"><h2>Gleiche Position – unterschiedliche Fußballer</h2><p>Manche Mittelstürmer leben von ihrer Geschwindigkeit, andere von ihrer körperlichen Präsenz, ihrer Technik oder ihrem außergewöhnlichen Torinstinkt. Genau diese Unterschiede bilden individuelle Spielerattribute und Spielstile ab.</p>
            <div class="pe-grid three"><?php foreach ([['kane','Harry Kane','Kompletter Torjäger'],['haaland','Erling Haaland','Physischer Torjäger'],['mbappe','Kylian Mbappé','Explosiver Angreifer']] as [$key,$name,$type]): ?><div class="pe-card pe-portrait"><?php $photo($key,$name); ?><h3><?= $esc($name) ?></h3><p><?= $esc($type) ?></p></div><?php endforeach ?></div>
            <h3>Attributvergleich</h3>
            <?php foreach ([['Abschluss',96,97,94],['Geschwindigkeit',73,91,99],['Körperkraft',88,96,79],['Dribbling',84,79,97],['Übersicht',94,78,87],['Kopfball',93,95,76],['Kaltschnäuzigkeit',97,95,94]] as [$label,$a,$b,$c]): ?><div class="pe-comparison"><h4><?= $esc($label) ?></h4><?php $bar('Kane',$a,null,'red'); $bar('Haaland',$b); $bar('Mbappé',$c,null,'slate'); ?></div><?php endforeach ?>
            <p class="pe-note">Beispielhafte Attributwerte zur Veranschaulichung der Spielertypen.</p><p>Bei der Kaderplanung entscheidet auch, welcher Spieler am besten zu deiner taktischen Ausrichtung passt.</p>
            <h3>Individuelle Spielstile</h3><p>Jeder Spieler kann bis zu drei individuelle Spielstile besitzen.</p><?php $bar('Primärer Spielstil',100,'100 %'); $bar('Sekundärer Spielstil',60,'60 %'); $bar('Dritter Spielstil',30,'30 %'); ?><p class="pe-note">Relative Gewichtung der Spielstile, keine direkten Stärkeboni.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Wie wird die Spielerstärke berechnet?</h2><p>Die Gesamtstärke ergibt sich aus positionsrelevanten Attributen. Ein Torwart benötigt andere Fähigkeiten als ein Mittelstürmer, ein Innenverteidiger andere als ein offensiver Flügelspieler.</p>
            <h3>Beispielhafte Attributgewichtungen</h3><div class="pe-grid two"><?php foreach ($matrices as $position=>$rows): ?><div class="pe-card"><h3><?= $esc($position) ?></h3><?php foreach ($rows as [$name,$weight]) $bar($name,$weight*4,$weight.' %',$position==='Mittelstürmer'?'red':'blue'); ?></div><?php endforeach ?></div>
            <h3>Berechne selbst eine Spielerstärke</h3><div class="pe-calculator pe-card" data-matrices="<?= $esc(json_encode($matrices,JSON_UNESCAPED_UNICODE)) ?>"><h3>RMD Stärkerechner</h3>
                <label for="pe-position">Position</label> <select id="pe-position"><?php foreach ($matrices as $name=>$rows): ?><option><?= $esc($name) ?></option><?php endforeach ?></select>
                <div class="pe-result"><span>Berechnete Spielerstärke</span><output id="pe-score" aria-live="polite">89,7</output><div class="pe-track"><span class="pe-blue" id="pe-score-bar" style="width:89.7%"></span></div></div>
                <div id="pe-sliders"></div><button type="button" class="pw-button" id="pe-reset">Ausgangswerte wiederherstellen</button><noscript>Für den interaktiven Rechner ist JavaScript erforderlich.</noscript>
                <p class="pe-note">Demonstration anhand der beispielhaften positionsbezogenen Gewichtungsmatrizen.</p>
            </div><p>Die Spielerstärke ist das Ergebnis der individuellen Fähigkeiten eines Spielers.</p>
        </section>
    </div>
    <div class="pe-section" id="potenzial">
        <section class="pw-panel pe-panel"><h2>Potenzial – wie gut kann dein Spieler werden?</h2><p>Das Potenzial beschreibt das Leistungsniveau, das ein Spieler perspektivisch erreichen könnte. Es ist jedoch keine Garantie dafür, dass er dieses Niveau tatsächlich erreicht.</p>
            <div class="pe-card"><h3>Beispiel: 16-jähriges Nachwuchstalent</h3><dl class="pe-facts light"><div><dt>Stärke</dt><dd>43,2</dd></div><div><dt>Potenzial</dt><dd>82,5</dd></div><div><dt>Spielraum</dt><dd>39,3</dd></div></dl><div class="pe-track pe-stacked"><span class="pe-blue" style="width:43.2%"></span><span class="pe-green" style="width:39.3%"></span></div><p><span class="pe-dot blue"></span> Aktuelle Stärke &nbsp; <span class="pe-dot green"></span> Entwicklungsspielraum</p></div>
            <h3>Unterschiedliche Spielerprofile</h3><?php $table(['Spielertyp','Alter','Stärke','Potenzial'],[['Jugendtalent',16,'43,2','82,5'],['Top-Talent',18,'71,4','94,2'],['Nachwuchsprofi',21,'76,5','86,3'],['Stammspieler',26,'85,2','87,1'],['Weltklassespieler',29,'94,2','95,0'],['Veteran',35,'87,4','87,4']]); ?>
            <p>Auch das Potenzial kann sich im Laufe einer Karriere verändern. Außergewöhnliche Leistungen und besonders gute Entwicklung können neue Möglichkeiten eröffnen. Fehlende Spielpraxis und langfristige Stagnation können sich negativ auswirken.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Wie entwickeln sich deine Spieler?</h2><p>Nach der erstmaligen Bewertung übernimmt RMD PlayerEvolution die weitere Entwicklung. Zahlreiche Faktoren werden gemeinsam berücksichtigt.</p>
            <div class="pe-grid three"><?php foreach ([['Alter','Individuelle Karrierephase'],['Spielpraxis','Tatsächliche Einsatzminuten'],['Leistung','Individuelle Spielleistungen'],['Position','Positionsbezogene Bewertung'],['Potenzial','Entwicklungsmöglichkeiten'],['Wettbewerbsniveau','Sportliche Herausforderung'],['Verletzungen','Ausfallzeiten und Folgen'],['Konstanz','Regelmäßige Leistungen'],['Karrierehistorie','Bisherige Entwicklung']] as [$name,$desc]): ?><div class="pe-card"><h3><?= $esc($name) ?></h3><p><?= $esc($desc) ?></p></div><?php endforeach ?></div>
            <h3>Spielpraxis ist nicht gleich Spielpraxis</h3><?php $table(['Spieler','Einsätze','Minuten','Ø Note'],[['Spieler A',15,'1.280','7,4'],['Spieler B',15,240,'7,4'],['Spieler C',15,'1.300','6,1'],['Spieler D',5,450,'8,2']]); ?>
            <p>Spieler A hat bei gleicher Einsatzanzahl und Note wesentlich mehr Spielpraxis als Spieler B. Spieler D hat außergewöhnliche Leistungen gezeigt, allerdings über einen deutlich kürzeren Zeitraum.</p>
            <h3>Jede Position wird individuell bewertet</h3><?php $table(['Position','Relevante Leistungen, unter anderem'],[['Torwart','Paraden, Fehler, gehaltene Chancen'],['Innenverteidiger','Zweikämpfe, Blocks, abgefangene Bälle'],['Außenverteidiger','Defensivaktionen, Flanken'],['Defensives Mittelfeld','Ballgewinne, Absicherung'],['Zentrales Mittelfeld','Passqualität, Spielaufbau'],['Offensives Mittelfeld','Vorlagen, kreierte Chancen'],['Flügelspieler','Dribblings, Flanken, Torbeteiligungen'],['Mittelstürmer','Tore, Chancenverwertung, Laufwege']]); ?><p>Ein Innenverteidiger muss keine zehn Tore erzielen, um sich hervorragend zu entwickeln.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Wann verändern sich die Spielerstärken?</h2><p>Die Entwicklung wird kontinuierlich im Hintergrund berechnet. Die offiziellen Stärkenupdates finden zweimal pro Saison statt.</p>
            <ol class="pe-timeline"><?php foreach ([['Saisonstart','Basisstärke'],['Hinrunde','Entwicklung'],['Winterpause','Stärkenupdate'],['Rückrunde','Entwicklung'],['Saisonende','Stärkenupdate']] as [$name,$desc]): ?><li class="<?= $desc==='Stärkenupdate'?'update':'' ?>"><b><?= $esc($name) ?></b><span><?= $esc($desc) ?></span></li><?php endforeach ?></ol>
            <p>Die veröffentlichte Basisstärke bleibt während der Hin- und Rückrunde konstant. Form, Frische und Kondition können sich weiterhin verändern. Auch kleine interne Entwicklungsfortschritte gehen nicht verloren.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Deine Spielerentwicklung im Überblick</h2><p>Nach einem offiziellen Stärkenupdate kannst du die Entwicklung deiner Spieler nachvollziehen.</p>
            <div class="pe-report pe-card"><div class="pe-report-head"><span>RMD TECHNOLOGY</span><h3>PLAYER EVOLUTION</h3><p>Entwicklungsbericht · Saison 3 · Winterpause</p></div><h3>Beispielspieler</h3><p>19 Jahre · Zentrales Mittelfeld · <strong class="pe-positive">Sehr gute Entwicklung</strong></p>
                <dl class="pe-facts light"><div><dt>Stärke</dt><dd>76,8</dd><small>+1,2</small></div><div><dt>Einsätze</dt><dd>18</dd><small>1.420 Min.</small></div><div><dt>Ø Spielnote</dt><dd>7,6</dd><small>Über Erwartung</small></div></dl>
                <h3>Stärkeverlauf</h3><?php $chart([70.2,71.4,72.8,74.1,75.6,76.8],['Import','S1 WP','S1 SE','S2 WP','S2 SE','S3 WP']); ?>
                <h3>Attributveränderungen</h3><?php $changes([['Passgenauigkeit',76,78],['Übersicht',73,75],['Ballkontrolle',77,78],['Pressingresistenz',72,74],['Ausdauer',75,76]]); ?>
                <h3>Entwicklungsbewertung</h3><ul class="pe-checks"><li>Regelmäßige Spielpraxis</li><li>Überdurchschnittliche Leistungen</li><li>Positive technische Entwicklung</li></ul><p class="pe-note">Illustrative Darstellung eines Entwicklungsberichts.</p>
            </div>
        </section>
    </div>
    <div class="pe-section" id="karriere">
        <section class="pw-panel pe-panel"><h2>Spieler altern bei uns in Echtzeit</h2><p>Eine Saison bei Royal Matchday dauert ungefähr zwei bis drei reale Monate. Unsere Spieler altern anhand ihres tatsächlichen Geburtsdatums. Ein 18-jähriges Talent bleibt auch nach mehreren RMD-Saisons ein junger Spieler.</p>
            <h3>Ein reales Jahr – vier abgeschlossene RMD-Saisons</h3><?php $table(['Saison','Zeitpunkt','Alter'],[['Saison 1','Januar 2027','18 Jahre'],['Saison 2','April 2027','18 Jahre'],['Saison 3','Juli 2027','18 Jahre'],['Saison 4','Oktober 2027','18 Jahre'],['Saison 5','Januar 2028','19 Jahre – Geburtstag']]); ?>
            <h3>Unterschiedliche Altersphasen</h3><?php $table(['Alter','Typische Karrierephase'],[['15–17','Hohe Entwicklungsfähigkeit'],['18–21','Besonders wichtige Entwicklungsjahre'],['22–24','Etablierung im Profifußball'],['25–28','Häufig sportliche Hochphase'],['29–31','Stabilisierung'],['32–34','Individuelle Altersentwicklung'],['35–37','Häufig körperlicher Leistungsrückgang'],['Ab 38','Stärker altersabhängige Entwicklung']]); ?>
            <p>Ein erfahrener Torwart kann länger auf höchstem Niveau spielen als ein Flügelspieler, dessen Spielweise besonders von Geschwindigkeit und Explosivität abhängig ist.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Verletzungen, Transfers und Leihgeschäfte</h2><p>Ein Spieler besitzt seine eigene Karrierehistorie. Diese bleibt unabhängig von seinem aktuellen Verein erhalten.</p>
            <?php $table(['Ereignis','Auswirkungen'],[['Vereinswechsel','Entwicklung bleibt erhalten'],['Leihgeschäft','Entwicklung läuft beim Leihverein weiter'],['Leihende','Keine Zurücksetzung'],['Aufstieg in den Profikader','Attribute bleiben erhalten'],['Wechsel in die Reserve','Keine automatische Abwertung'],['Managerwechsel','Keine Zurücksetzung'],['Saisonwechsel','Keine Neugenerierung']]); ?>
            <p>Ausfallzeiten können die Entwicklung verlangsamen, während schwere oder wiederkehrende Verletzungen individuelle langfristige Auswirkungen haben können. Ein erfolgreiches Comeback bleibt möglich.</p>
        </section>
    </div>
    <div class="pe-section" id="beispiele">
        <section class="pw-panel pe-panel"><h2>Nicht jeder Spieler entwickelt sich gleich</h2><p>Wie könnte sich ein Spieler innerhalb von fünf RMD-Saisons entwickeln? Die folgenden Beispiele zeigen unterschiedliche Karriereverläufe.</p>
            <div class="pe-grid two">
            <?php foreach ([
                ['Das außergewöhnliche Weltklasse-Talent','Lamine Yamal','yamal','Regelmäßige Einsätze · Herausragende Leistungen',[88.4,89.6,90.8,92,93.1,94],'Ein außergewöhnliches Talent entwickelt sich zu einem der besten Fußballer der Spielwelt.'],
                ['Der junge Leistungsträger','Jamal Musiala','musiala','Stammspieler · Konstant gute Leistungen',[91.2,91.7,92.1,92.5,92.9,93.3],'Auf einem bereits sehr hohen Leistungsniveau fallen weitere Entwicklungsschritte kleiner aus.'],
                ['Der erfahrene Weltklassespieler','Harry Kane','kane','Hohe Spielpraxis · Altersbedingte Veränderungen',[95.3,95.4,95.2,95,94.8,94.6],'Erfahrung, Spielintelligenz und gute Leistungen können körperliche Veränderungen teilweise ausgleichen.'],
                ['Das stagnierende Talent','Beispielspieler','','20 Jahre · Hohes Potenzial · Wenig Spielpraxis',[72.4,72.5,72.5,72.4,72.6,72.7],'Eine Leihe oder ein Vereinswechsel könnte neue Entwicklungsmöglichkeiten bieten.'],
                ['Der unerwartete Durchbruch','Beispielspieler','','22 Jahre · Kleiner Verein · Außergewöhnliche Leistungen',[54.2,55.3,56.7,58.5,60.3,62.1],'Auch bisher unbekannte Spieler können sich einen Namen machen und zu interessanten Transferzielen werden.'],
            ] as [$title,$name,$key,$desc,$values,$explanation]): $delta=end($values)-$values[0]; ?>
                <div class="pe-card pe-career"><h3><?= $esc($title) ?></h3><div class="pe-career-person"><?php if ($key) $photo($key,$name); ?><div><strong><?= $esc($name) ?></strong><p><?= $esc($desc) ?></p><b class="<?= $delta<0?'pe-negative':'pe-positive' ?>"><?= $delta>0?'+':'' ?><?= $fmt($delta) ?> Stärke</b></div></div>
                    <?php $chart($values,['Start','S1','S2','S3','S4','S5']); ?><dl class="pe-facts light"><div><dt>Ausgangsstärke</dt><dd><?= $fmt($values[0]) ?></dd></div><div><dt>Nach fünf Saisons</dt><dd><?= $fmt(end($values)) ?></dd></div></dl><p><?= $esc($explanation) ?></p>
                </div>
            <?php endforeach ?></div><p class="pe-note">Alle Karriereverläufe sind illustrative Beispiele und keine garantierten Entwicklungen oder tatsächlichen Simulationsergebnisse. Die Zwischenwerte dienen der Veranschaulichung.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Wie verändern sich die einzelnen Attribute?</h2><p>Ein Spieler kann technisch besser werden, während seine körperlichen Fähigkeiten stagnieren oder nachlassen.</p><div class="pe-grid two">
            <div class="pe-card"><h3>19-jähriger Nachwuchsstürmer</h3><p>Sehr gute Hinrunde</p><?php $changes([['Abschluss',74,76],['Positionierung',72,73],['Offensivlaufwege',71,72],['Abschluss unter Druck',68,69],['Kopfball',65,65],['Ballannahme',70,71],['Kaltschnäuzigkeit',71,72]]); ?></div>
            <div class="pe-card"><h3>34-jähriger Torjäger</h3><p>Regelmäßige Spielpraxis</p><?php $changes([['Abschluss',94,94],['Geschwindigkeit',79,77],['Antritt',76,75],['Ausdauer',81,80],['Positionierung',92,93],['Übersicht',89,90],['Kaltschnäuzigkeit',95,95]]); ?></div>
            </div><p>Während der junge Spieler seine technischen Fähigkeiten verbessert, verliert der erfahrene Torjäger etwas an Geschwindigkeit und Ausdauer, entwickelt sich aber in Spielübersicht und Positionierung weiter.</p>
        </section>
    </div>
    <div class="pe-section" id="nachwuchs">
        <section class="pw-panel pe-panel"><h2>Training und Spielerentwicklung</h2><p>Bei Royal Matchday verzichten wir bewusst auf ein Trainingssystem, bei dem Manager durch tägliches Training dauerhaft die Stärke ihrer Spieler erhöhen können.</p>
            <?php $table(['Eigenschaft','Durch Training beeinflussbar'],[['Kondition','Ja'],['Frische','Ja'],['Regeneration','Ja'],['Verletzungsrisiko','Ja'],['Spielvorbereitung','Ja'],['Dauerhafte Stärke','Nein'],['Dauerhafte Attribute','Nein'],['Potenzial','Nicht direkt']]); ?><p>Ein gut vorbereiteter Spieler kann bessere Leistungen zeigen und sich dadurch indirekt positiv entwickeln. Das eigentliche Wachstum erfolgt über RMD PlayerEvolution.</p>
        </section>
        <section class="pw-panel pe-panel"><h2>Profis, Reserve und Jugend</h2><div class="pe-grid three"><?php foreach ([['profis','Profimannschaft','Entwicklung durch nationale und internationale Pflichtspiele, individuelle Leistungen und regelmäßige Einsatzzeiten.'],['reserve','Reservemannschaft','Wertvolle Spielpraxis für Spieler, die noch keinen regelmäßigen Platz in der Profimannschaft besitzen.'],['jugend','Jugendmannschaft','Individuelle Nachwuchsentwicklung mit dem Ziel, eigene Talente langfristig an den Profifußball heranzuführen.']] as [$key,$title,$desc]): ?><div class="pe-card"><?php $photo($key,$title); ?><h3><?= $esc($title) ?></h3><p><?= $esc($desc) ?></p></div><?php endforeach ?></div><p>Alle drei Mannschaftsbereiche verwenden dieselbe grundlegende Entwicklungs-Engine. Das jeweilige Wettbewerbsniveau wird bei der Bewertung berücksichtigt.</p></section>
        <section class="pe-closing"><h2>Deine Entscheidungen schreiben Fußballgeschichte</h2><p>Verpflichtest du einen erfahrenen Weltklassespieler? Investierst du in ein junges Talent? Leihst du einen Nachwuchsspieler aus, damit er regelmäßig zum Einsatz kommt? Oder entdeckst du einen bisher unbekannten Fußballer in einer kleineren Liga?</p><p>Unsere Spieler besitzen individuelle Fähigkeiten, Entwicklungsmöglichkeiten und Karriereverläufe. Dadurch werden Scouting, Transfers, Nachwuchsförderung und langfristige Kaderplanung zu wichtigen Bestandteilen deiner Managerkarriere.</p><h3>Wir entwickeln Fußballer.</h3><p>Powered by RMD PlayerEvolution.</p></section>
    </div>
</article>
