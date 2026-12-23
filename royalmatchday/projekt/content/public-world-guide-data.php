<?php
if (!defined('BASE_FOLDER')) exit;

$nations = [
    ['Deutschland','DFB-Pokal','DFB','DFL',[
        ['Bundesliga',18,true],['2. Bundesliga',18,true],['3. Liga',20,false],['Regionalliga',12,false],
    ]],
    ['England','FA Cup','The FA','Premier League / EFL',[['Premier League',20,true],['EFL Championship',24,false]]],
    ['Spanien','Copa del Rey','RFEF','LaLiga',[['LaLiga',20,true],['LaLiga Hypermotion',22,false]]],
    ['Italien','Coppa Italia','FIGC','Lega Serie A / Lega B',[['Serie A',20,true],['Serie B',20,false]]],
    ['Frankreich','Coupe de France','FFF','LFP',[['Ligue 1',18,true],['Ligue 2',18,false]]],
    ['Niederlande','KNVB Beker','KNVB','Eredivisie CV',[['Eredivisie',18,false]]],
    ['Belgien','Belgian Cup','RBFA','Pro League',[['Belgian Pro League',18,false]]],
    ['Portugal','Taça de Portugal','FPF','Liga Portugal',[['Liga Portugal',18,false]]],
    ['Türkei','Türkiye Kupası','TFF','–',[['Süper Lig',18,true]]],
    ['Österreich','ÖFB-Cup','ÖFB','Österreichische Fußball-Bundesliga',[['Österreichische Bundesliga',18,false]]],
    ['Schweiz','Schweizer Cup','SFV','Swiss Football League',[['Super League',18,false]]],
    ['Schottland','Scottish Cup','Scottish FA','SPFL',[['Scottish Premiership',18,false]]],
];
$leagueRows = $cupRows = $cupFormats = $closedNations = [];
$leagueGames = $activeLeagues = 0;
foreach ($nations as [$nation,$cup,$association,$leagueAssociation,$leagues]) {
    if (count($leagues) === 1) $closedNations[] = $nation;
    $entrants = array_sum(array_column($leagues,1));
    $cupRows[] = [$nation,$cup,$entrants,$entrants-1];
    if (!isset($cupFormats[$entrants])) {
        $main = 2;
        while ($main * 2 <= $entrants) $main *= 2;
        $qualifiers = $entrants - $main;
        $cupFormats[$entrants] = [$entrants,$qualifiers,$entrants-2*$qualifiers,$main];
    }
    foreach ($leagues as $level => [$league,$teams,$active]) {
        $leagueRows[] = [$nation,$level+1,$league,$teams,$active?'Aktiv':'Hintergrund'];
        $leagueGames += $teams * ($teams-1);
        $activeLeagues += (int)$active;
    }
}
[, $dfbQualifiers, , $dfbMain] = $cupFormats[$cupRows[0][2]];
$dfbRounds = [['Qualifikation',2*$dfbQualifiers,$dfbQualifiers]];
$dfbRoundNames = [64=>'1. Hauptrunde',32=>'2. Hauptrunde',16=>'Achtelfinale',8=>'Viertelfinale',4=>'Halbfinale',2=>'Finale'];
for ($teams = $dfbMain; $teams >= 2; $teams = intdiv($teams,2)) {
    $dfbRounds[] = [$dfbRoundNames[$teams],$teams,intdiv($teams,2)];
}
$cupCalendar = [
    [1,'Qualifikation','–','–'],
    [2,'Runde der 64','Qualifikation','–'],
    [3,'Runde der 32','Runde der 32','Qualifikation'],
    [4,'Achtelfinale','Achtelfinale','Achtelfinale'],
    [5,'Viertelfinale','Viertelfinale','Viertelfinale'],
    [6,'Halbfinale','Halbfinale','Halbfinale'],
    [7,'Finale','Finale','Finale'],
];
$money = static fn(int $amount): string => number_format($amount,0,',','.').' €';
$awards = static fn(array $amounts): array => array_map(static fn($label,$amount)=>[$label,$money($amount)],array_keys($amounts),$amounts);
$leaguePrize = [
    [15000,12000,8000,5000],[12000,10000,6500,4000],[10000,8000,5000,3250],[8500,6500,4000,2750],
    [7000,5500,3500,2250],[6000,4500,3000,2000],[5000,4000,2500,1750],[4500,3500,2250,1500],
    [4000,3000,2000,1250],[3500,2500,1750,1000],[3000,2250,1500,900],[2500,2000,1250,800],
    [2000,1750,1000,700],[1750,1500,900,600],[1500,1250,800,500],[1250,1000,700,400],
    [1000,750,600,300],[750,500,500,250],[500,350,250,150],[500,350,250,150],
];
$europe = [
    'CL'=>['name'=>'Champions League','matches'=>8,'entry'=>8000000,'win'=>1500000,'draw'=>500000,
        'places'=>[4000000,3000000,2000000,1000000,500000,250000],'rounds'=>[500000,3000000,5000000,7000000,10000000,15000000]],
    'EL'=>['name'=>'Europa League','matches'=>8,'entry'=>4000000,'win'=>750000,'draw'=>250000,
        'places'=>[2000000,1500000,1000000,500000,250000,100000],'rounds'=>[250000,1500000,2500000,4000000,6000000,9000000]],
    'ECL'=>['name'=>'Conference League','matches'=>6,'entry'=>2500000,'win'=>500000,'draw'=>150000,
        'places'=>[1250000,1000000,750000,400000,200000,100000],'rounds'=>[150000,1000000,1750000,2500000,4000000,6000000]],
];
$placements = ['1–4','5–8','9–16','17–24','25–30','31–36'];
$roundNames = ['Play-offs','Achtelfinale','Viertelfinale','Halbfinale','Finale','Titelgewinn zusätzlich'];
$acrossEurope = static fn(string $label,string $key,?int $index=null): array => [
    $label,...array_map(static fn($row)=>$money($index===null?$row[$key]:$row[$key][$index]),array_values($europe)),
];
$incomeLabels = ['Nationale TV-Gelder','Liga-Spielprämien','Platzierungsprämie','Aufstiegsprämie','Nationaler Pokal',
    'Champions League','Europa League','Conference League','Youth League','Solidaritätsförderung',
    'Eintrittskarten & Dauerkarten','Sponsoring','Fanshop','Transferverkäufe'];
$expenseLabels = ['Spielergehälter','Mitarbeiter','Transferkäufe','Spielerprämien','Stadion & Vereinsgelände',
    'Fanshop-Wareneinkauf','Nachwuchs','Sonstige Kosten & Abgaben'];
// Amounts in thousands of euros. Both the comparison and the calculator use these inputs.
$seasons = [
    ['FC Bayern München','Bundesliga · Triple und Youth-League-Sieg',
        '26 Siege, 5 Remis, 3 Niederlagen. Meister und Sieger im DFB-Pokal, in der Champions League und in der Youth League.',
        [17000,8300,15000,0,8850,62000,0,0,3685,0,30000,25000,8000,35000],[75000,5000,60000,6000,12000,3000,4000,3000],
        'Das Triple trägt trotz hoher Gehalts- und Transferkosten zu einem deutlichen Überschuss bei. 2.579.500 € aus der Youth League sind dem Nachwuchs vorbehalten.'],
    ['Ajax Amsterdam','Eredivisie · Nationales Double und Europa-League-Sieg',
        '25 Siege, 6 Remis, 3 Niederlagen. Meister und Sieger im KNVB Beker sowie in der Europa League.',
        [15800,8100,15000,0,8850,0,34000,0,0,0,19000,14000,4500,40000],[32000,3500,22000,3000,7000,1800,5000,2700],
        'Geringere laufende Kosten und hohe Transfererlöse ergeben den größten Überschuss im Vergleich.'],
    ['SK Rapid Wien','Österreichische Bundesliga · Internationaler Durchbruch',
        '18 Siege, 8 Remis, 6 Niederlagen. Platz 3, ÖFB-Cup-Halbfinale und Conference-League-Sieg. Damit folgt die Champions League über Platz 3.',
        [14500,6200,8500,0,2850,0,0,21650,0,0,9000,7000,2500,8000],[15000,2000,12000,2000,4000,1000,2000,1000],
        'Das internationale Preisgeld finanziert in diesem Beispiel mehr als die gesamte Saisonlohnsumme. Die Ligabilanz dient allein der Beispielrechnung.'],
    ['FC Schalke 04','2. Bundesliga · Wiederaufstieg',
        '23 Siege, 7 Remis, 4 Niederlagen. Zweitligameister und DFB-Pokal-Viertelfinalist.',
        [11000,5700,12000,5000,1600,0,0,0,0,800,18000,9000,5000,7000],[24000,3000,15000,2000,8000,2000,3000,2000],
        'Meister- und Aufstiegsprämie geben dem Verein finanziellen Spielraum für die erste Liga.'],
    ['Manchester United','Premier League · Sportliche und finanzielle Krise',
        '11 Siege, 10 Remis, 17 Niederlagen. Platz 14, FA-Cup-Sechzehntelfinale und Platz 28 in der Champions League bei zwei Siegen und zwei Remis.',
        [16500,4300,1750,0,350,12500,0,0,0,0,28000,22000,7000,15000],[70000,5000,45000,1000,10000,3000,4000,3000],
        'Der Kontostand sinkt deutlich. In der Folgesaison entfallen internationale Prämien, während Verträge und Betriebskosten weiterlaufen.'],
    ['Rot-Weiß Oberhausen','Regionalliga · Vereinsaufbau',
        '16 Siege, 4 Remis, 2 Niederlagen. Meister und Aufsteiger in die 3. Liga sowie DFB-Pokal-Achtelfinalist.',
        [3500,1700,5000,2000,850,0,0,0,0,500,2500,1800,500,1000],[3500,700,2500,400,3000,200,1000,500],
        'Aufstieg, zusätzliche Pokaleinnahmen und kontrollierte laufende Kosten schaffen ein Polster.'],
];

return [
    'spielwelt-ligen'=>[
        'title'=>'Zwölf Nationen, 19 Profiligen',
        'intro'=>'Die vorgesehene RMD-Startstruktur zeigt, welche Ligen zur Vereinsvergabe offenstehen, wie viele Vereine teilnehmen und wie die nationalen Pokale aufgebaut sind.',
        'image'=>'img/public-website-hero.webp',
        'facts'=>[count($leagueRows)=>'Profiligen',array_sum(array_column($cupRows,2))=>'Profivereine',
            $activeLeagues=>'aktive Ligen',(count($leagueRows)-$activeLeagues)=>'Hintergrundligen'],
        'calculator'=>'finance',
        'finance'=>['opening'=>50000,'clubs'=>$seasons,'incomeLabels'=>$incomeLabels,'expenseLabels'=>$expenseLabels],
        'chapters'=>[
            ['title'=>'Ligen & Nationen','text'=>[
                'In aktiven Ligen können Manager Vereine übernehmen. Für Hintergrundligen ist die vollständige Simulation mit denselben sportlichen und wirtschaftlichen Regeln vorgesehen. Die reguläre Vereinsvergabe bleibt dort geschlossen.',
                'Österreich, die Schweiz und Schottland starten jeweils mit 18 Vereinen. Sechs Vereine aus der jeweiligen zweiten Spielklasse ergänzen die höchste Liga einmalig zur Einrichtung.',
            ],'tables'=>[
                ['Aktive Ligen der Startstruktur',['Nation','Liga','Ligastufe','Teams'],array_values(array_map(
                    static fn($row)=>[$row[0],$row[2],$row[1],$row[3]],array_filter($leagueRows,static fn($row)=>$row[4]==='Aktiv'))),false,true],
                ['Hintergrundligen der Startstruktur',['Nation','Liga','Ligastufe','Teams'],array_values(array_map(
                    static fn($row)=>[$row[0],$row[2],$row[1],$row[3]],array_filter($leagueRows,static fn($row)=>$row[4]==='Hintergrund'))),false,true],
            ],'after'=>'Bei Hin- und Rückspielen umfasst diese Ligastruktur '.number_format($leagueGames,0,',','.').' Ligaspiele pro Saison.'],
            ['title'=>'Aufstieg und Abstieg','text'=>[
                'Deutschland, England, Spanien, Italien und Frankreich haben jeweils mehrere Profiligen. Auf- und Abstiege finden zwischen benachbarten eingerichteten Ligen statt. Die unterste Liga bildet die Grenze des Auf- und Abstiegssystems. In Deutschland bleibt die Regionalliga bei zwölf Teams.',
                implode(', ',array_slice($closedNations,0,-1)).' und '.end($closedNations).' haben zur Einrichtung jeweils eine geschlossene Profiliga. Alle 18 Teams bleiben nach Saisonende in derselben Liga. Auf- und Abstiege können erst mit einer ausdrücklich eingerichteten weiteren Liga zum Saisonwechsel hinzukommen.',
            ]],
            ['title'=>'Spiel-, Platzierungs- und Aufstiegsprämien','text'=>[
                'Auf derselben Ligaebene gelten in jeder Nation identische sportliche Grundprämien. Ein Sieg in Österreichs Bundesliga bringt dieselbe Spielprämie wie ein Sieg in der Premier League. Niederlagen und Freundschaftsspiele bringen keine regulären Liga-Spielprämien.',
                'Die Platzierungsprämien beziehen sich auf eine Liga mit 20 Vereinen. Bei einer anderen Teilnehmerzahl richtet sich die Prämie nach der relativen Tabellenposition. Meisterprämien und Mindestpreisgelder bleiben erhalten.',
            ],'tables'=>[
                ['Spielprämien',['Ligaebene','Sieg','Unentschieden'],[
                    ['Erste Liga','300.000 €','100.000 €'],['Zweite Liga','225.000 €','75.000 €'],
                    ['Dritte Liga','150.000 €','50.000 €'],['Vierte Liga','100.000 €','35.000 €'],
                ]],
                ['Platzierungsprämien in Mio. €',['Platz','1. Liga','2. Liga','3. Liga','4. Liga'],
                    array_map(static fn($rank,$row)=>[$rank+1,...array_map(static fn($value)=>number_format($value/1000,2,',',''),$row)],array_keys($leaguePrize),$leaguePrize),true],
                ['Aufstieg und Abstieg',['Ligaebenen','Prämie bei Aufstieg','Förderung bei Abstieg'],[
                    ['2. und 1. Liga','5.000.000 €','2.000.000 €'],['3. und 2. Liga','3.500.000 €','1.000.000 €'],['4. und 3. Liga','2.000.000 €','500.000 €'],
                ]],
                ['Beispiel · Zweitligameister und Aufsteiger',['Einnahme','Betrag'],[
                    ['TV-Einnahmen (angenommen)','10 Mio. €'],['20 Siege','4,5 Mio. €'],['8 Unentschieden','0,6 Mio. €'],
                    ['Meisterprämie','12 Mio. €'],['Aufstiegsprämie','5 Mio. €'],['Summe vor Vereinsausgaben','32,1 Mio. €'],
                ]],
            ]],
            ['title'=>'Nationale Pokalwettbewerbe','text'=>[
                'Jede der '.count($cupRows).' Nationen hat einen nationalen Pokal für alle ihre Profivereine. Jugend- und Reservemannschaften spielen in eigenen Wettbewerben. Jede Pokalpaarung wird in einem K.-o.-Spiel entschieden.',
                'Die Startstruktur ergibt '.array_sum(array_column($cupRows,2)).' Pokalteilnahmen und '.array_sum(array_column($cupRows,3)).' Pokalspiele pro Saison. Vereine mit Freilos steigen direkt in die erste Hauptrunde ein.',
            ],'tables'=>[
                ['Teilnehmer und Spiele je Wettbewerb',['Nation','Pokal','Teilnehmer','Spiele'],$cupRows,false,true],
                ['Qualifikation und Freilose',['Teilnehmer','Qualifikationsspiele','Freilose','Teams in der Hauptrunde'],array_values($cupFormats)],
                ['Gemeinsamer Pokalkalender',['Termin','Deutschland · 68 Teams','Pokale mit 36–44 Teams','Pokale mit 18 Teams'],$cupCalendar],
            ],'after'=>'Ab dem Achtelfinale spielen alle nationalen Pokale in derselben Wettbewerbsphase. Die sieben Termine bilden den Rahmen für den jeweiligen RMD-Saisonkalender.'],
            ['title'=>'DFB-Pokal','text'=>[
                'Das Teilnehmerfeld umfasst 18 Bundesligisten, 18 Zweitligisten, 20 Drittligisten und zwölf Regionalligisten. Alle 36 Vereine aus den beiden höchsten Ligen sind für die 1. Hauptrunde gesetzt.',
                'Für die Qualifikation sind acht Regionalligisten vorgesehen. Maßgeblich sind die niedrigsten Plätze der Vorsaison. In der ersten Saison bestimmt eine reproduzierbare Auslosung die acht Teams.',
            ],'tables'=>[
                ['Runden im DFB-Pokal',['Runde','Teams','Spiele'],$dfbRounds],
            ]],
            ['title'=>'Pokalauslosungen und Preisgelder','image'=>'img/fmtv-draw.webp','caption'=>'Pokalauslosungen auf fmTV','text'=>[
                'Für die nationalen Pokale sind automatische Auslosungen mit Veröffentlichung auf fmTV vorgesehen. Die nächste Runde richtet sich nach den bestätigten Siegern der vorherigen Runde.',
            ],'tables'=>[
                ['Pokalpreisgelder',['Ereignis','Preisgeld'],$awards([
                    'Teilnahme am Hauptwettbewerb'=>100000,'Sieg in einer Vorrunde'=>150000,'Sechzehntelfinale'=>250000,
                    'Achtelfinale'=>500000,'Viertelfinale'=>750000,'Halbfinale'=>1250000,'Finale'=>2000000,'Pokalsieg zusätzlich'=>4000000,
                ])],
            ],'callout'=>['8.850.000 € für einen Pokalsieg','Beispiel ab dem Sechzehntelfinale. Teilnahme, erreichte Runden und Titelprämie werden addiert. Tickets und individuelle Sponsorenprämien können hinzukommen.']],
            ['title'=>'Reserve & Nachwuchs','lead'=>'Die Stars von morgen entstehen in deinem Verein','text'=>[
                'Die Reserve sammelt Spielpraxis, führt Spieler nach Verletzungen wieder heran und bereitet sie auf Einsätze bei den Profis vor. Ihre Prämien gehen an den Stammverein.',
                'Auch die Jugend spielt unter Wettbewerbsbedingungen. Leistungen, Einsatzzeiten und der Übergang in die Profimannschaft prägen die Nachwuchsarbeit. Die nationalen Jugendprämien fließen in das Nachwuchsbudget.',
            ],'tables'=>[
                ['Nationale Prämien',['Ereignis','Reserve','Jugend'],[
                    ['Sieg','20.000 €','15.000 €'],['Unentschieden','7.500 €','5.000 €'],['Meister','500.000 €','400.000 €'],
                    ['Zweiter Platz','300.000 €','250.000 €'],['Dritter Platz','150.000 €','125.000 €'],
                ]],
                ['Verteilung der nationalen Nachwuchsförderung',['Kriterium','Anteil'],[
                    ['Gleichmäßige Grundförderung','50 %'],['Einsatz selbst entwickelter Jugendspieler','25 %'],
                    ['Übergänge in den Profikader','15 %'],['Nachhaltige Nachwuchsentwicklung','10 %'],
                ]],
            ]],
            ['title'=>'Fußballverbände & Solidarität','text'=>[
                'Nationale Verbände und Ligaverbände organisieren die Wettbewerbe und ihre Finanzierungsregeln. Im internationalen Rahmen übernehmen UEFA und FIFA organisatorische und finanzielle Aufgaben.',
                'Frei verfügbare nationale Verbandsmittel werden nach Berücksichtigung zweckgebundener Zusagen und bestehender Verpflichtungen verteilt. Bei einer Verbandsstrafe erhalten die anderen berechtigten Ligavereine 70 % und der Verband 30 %. Eine Strafe von 100.000 € ergibt daher 70.000 € und 30.000 €. Der verursachende Verein ist von der direkten Rückverteilung ausgeschlossen.',
            ],'tables'=>[
                ['Die nationalen Verbände',['Nation','Fußballverband','Ligaverband'],
                    array_map(static fn($n)=>[$n[0],$n[2],$n[3]],$nations),true],
                ['Beispiel · 100 Mio. € frei verfügbare Verbandsmittel',['Verwendung','Anteil','Betrag'],[
                    ['Liga- und Pokalpreisgelder','60 %','60 Mio. €'],['Solidaritätsförderung','15 %','15 Mio. €'],
                    ['Nachwuchsförderung','10 %','10 Mio. €'],['Verwaltung','10 %','10 Mio. €'],['Sicherheitsrücklagen','5 %','5 Mio. €'],
                ]],
                ['Internationaler Profisolidaritätsfonds von 175 Mio. €',['Empfänger','Budget','Anteil','Höchstbetrag je Verein'],[
                    ['Erstligisten ohne internationale Teilnahme','70 Mio. €','40 %','1.500.000 €'],
                    ['Zweitligisten','61,25 Mio. €','35 %','1.250.000 €'],['Drittligisten','26,25 Mio. €','15 %','1.000.000 €'],
                    ['Viertligisten','17,5 Mio. €','10 %','750.000 €'],
                ]],
            ],'after'=>'Der Fonds wird innerhalb der berechtigten Empfängergruppen gleichmäßig bis zum jeweiligen Höchstbetrag verteilt. Überschüsse können im Fonds verbleiben. Der Nachwuchs hat zusätzlich einen separaten Fonds von 6 Mio. €.'],
            ['title'=>'TV-Rechte & Fußballwirtschaft','text'=>[
                'Die Basis nationaler TV-Verträge hängt von Ligaebenen und Teilnehmern ab. Reputation, Zuschauerzahlen und Attraktivität können den simulierten Vertragswert beeinflussen. Die nationale Abweichung vom Grundbudget ist auf ±10 % begrenzt, die reguläre Veränderung je Saison auf ±5 %.',
                '85 % eines nationalen Vertrags fließen an die Vereine und 15 % an den Verband. Innerhalb der Liga gehen 70 % in die gleichmäßige Grundversorgung, 20 % richten sich nach der Platzierung der Vorsaison und 10 % nach Reichweite und Attraktivität.',
                'Die nationalen TV-Gelder werden zu Saisonbeginn, in der Winterpause und am Saisonende ausgezahlt. Internationale Vereine erhalten ihren Anteil aus der TV-Basis über sportliche Prämien.',
            ],'tables'=>[
                ['Angestrebte TV-Einnahmen je Verein und Saison',['Ligaebene','Durchschnitt'],[
                    ['Erste Liga','15 Mio. €'],['Zweite Liga','10 Mio. €'],['Dritte Liga','6 Mio. €'],['Vierte Liga','3,5 Mio. €'],
                ]],
                ['Beispiel · TV-Budget für die vier deutschen Ligen',['Aufteilung','Betrag'],[
                    ['Bundesliga · 18 Vereine','270 Mio. €'],['2. Bundesliga · 18 Vereine','180 Mio. €'],['3. Liga · 20 Vereine','120 Mio. €'],['Regionalliga · 12 Vereine','42 Mio. €'],
                    ['Vereinsanteil gesamt (85 %)','612 Mio. €'],['Verbandsanteil (15 %)','108 Mio. €'],['TV-Vertrag gesamt','720 Mio. €'],
                ]],
                ['Beispiel · 270 Mio. € Bundesliga-Budget',['Verwendung','Betrag'],[
                    ['Gleichmäßige Grundversorgung (70 %)','189 Mio. €'],['Platzierung (20 %)','54 Mio. €'],['Reichweite und Attraktivität (10 %)','27 Mio. €'],
                    ['Gleichmäßige Grundversorgung je Verein bei 18 Vereinen','10,5 Mio. €'],
                ]],
                ['Internationale Vertragsbasis und Aufteilung in Mio. €',['Wettbewerb','TV-Basis','Preisgelder 80 %','Solidarität 10 %','UEFA 8 %','FIFA 2 %'],[
                    ['Champions League','950','760','95','76','19'],['Europa League','500','400','50','40','10'],
                    ['Conference League','300','240','30','24','6'],['Youth League','60','48','6','4,8','1,2'],
                    ['Gesamt','1.810','1.448','181','144,8','36,2'],
                ]],
            ],'widget'=>'finance'],
            ['title'=>'Saisonablauf & Fußballgeschichte','lead'=>'Eine Spielzeit in zwei bis drei Monaten','steps'=>[
                ['Saisonvorbereitung','Teilnehmer, Auf- und Abstiege, internationale Qualifikation, TV-Verträge, Spielpläne und Auslosungen.'],
                ['Saisonbeginn','Erste TV-Ausschüttung, Teilnahmeprämien, Verbandsabgaben und Wettbewerbsstarts.'],
                ['Hinrunde','Liga, Pokal, internationale Begegnungen und fortlaufende Spielprämien.'],
                ['Winterpause','Erstes Spielerentwicklungsupdate, zweite TV-Ausschüttung und finanzielle Zwischenbilanz.'],
                ['Rückrunde','Entscheidende Spiele um Titel, Aufstieg und Klassenerhalt.'],
                ['Wettbewerbsfinale','Meisterschaften, Pokalfinals, Platzierungsprämien und Aufstiegsförderungen.'],
                ['Saisonabschluss','Dritte TV-Ausschüttung, Solidaritätszahlungen, Nachwuchsförderung, Spielerentwicklung und Reputationsupdates.'],
                ['Ein neues Kapitel','Auszeichnungen, Archivierung und Vorbereitung der folgenden Spielzeit.'],
            ],'after'=>'Meisterschaften, Pokalsiege, internationale Titel, Vereinsrekorde, Spielerleistungen, Zuschauerentwicklungen und historische Finanzwerte bleiben Teil der Vereinsgeschichte.'],
        ],
    ],
    'spielwelt-international'=>[
        'title'=>'Europa wartet auf dich',
        'intro'=>'Ab der zweiten RMD-Saison spielen 108 Profivereine aus zwölf Nationen um internationale Titel. Auch die besten Nachwuchsteams erhalten eine eigene europäische Bühne.',
        'image'=>'img/stadium-bg.webp',
        'facts'=>['108'=>'Profivereine','36 je'=>'Profiewettbewerb','9'=>'Profistartplätze pro Nation','36 Jugendteams'=>'in der Youth League'],
        'calculator'=>'europe',
        'europe'=>['competitions'=>$europe,'placements'=>$placements,'rounds'=>$roundNames],
        'chapters'=>[
            ['title'=>'Drei Wettbewerbe, gleiche Qualifikationschancen','cards'=>[
                ['UEFA Champions League','36 Vereine mit acht Ligaphasenspielen.','img/competition-trophies/champions-league-trophy.png'],
                ['UEFA Europa League','36 Vereine mit acht Ligaphasenspielen.','img/competition-trophies/europa-league-trophy.png'],
                ['UEFA Conference League','36 Vereine mit sechs Ligaphasenspielen.','img/competition-trophies/conference-league-trophy.png'],
            ],'text'=>[
                'Entscheidend ist der Abschlusstabellenplatz in der höchsten nationalen Liga. Auch Pokalsieger und Titelverteidiger qualifizieren sich über ihre Ligaplatzierung. Die Fünfjahreswertung verändert das Kontingent der Nationen nicht.',
            ],'tables'=>[
                ['Nationale Qualifikation',['Platz','Wettbewerb'],[
                    ['1–3','Champions League'],['4–6','Europa League'],['7–9','Conference League'],['Ab Platz 10','Keine internationale Qualifikation'],
                ]],
                ['Die gemeinsame Ligaphase',['Platz','Weiterer Verlauf'],[
                    ['1–8','Direkt ins Achtelfinale'],['9–24','K.-o.-Play-offs'],['25–36','Ausgeschieden'],
                ]],
            ],'after'=>'Champions League und Europa League spielen je viermal zu Hause und auswärts, die Conference League je dreimal. Die K.-o.-Runden werden in Hin- und Rückspiel ausgetragen. Das Finale ist eine einzelne Begegnung.'],
            ['title'=>'Internationale Preisgelder','text'=>[
                'Spielprämien gelten in der Ligaphase. In den K.-o.-Runden kommen die jeweiligen Runden- und Titelprämien hinzu. Bei gleicher sportlicher Leistung erhält ein schottischer Verein dieselben Beträge wie ein englischer Verein.',
            ],'tables'=>[
                ['Teilnahme und Ligaphase',['Ereignis','CL','EL','ECL'],[
                    $acrossEurope('Teilnahme','entry'),$acrossEurope('Sieg','win'),$acrossEurope('Unentschieden','draw'),['Niederlage','0 €','0 €','0 €'],
                ]],
                ['Platzierungsprämien',['Platz','CL','EL','ECL'],
                    array_map(static fn($slot,$label)=>$acrossEurope($label,'places',$slot),array_keys($placements),$placements),true],
                ['K.-o.- und Titelprämien',['Runde','CL','EL','ECL'],
                    array_map(static fn($slot,$label)=>$acrossEurope($label,'rounds',$slot),array_keys($roundNames),$roundNames),true],
                ['Drei Wege zum Titel',['Wettbewerb','Ligaphase','Gesamtpreisgeld'],[
                    ['Champions League','6 Siege, 2 Remis, Top 4','62 Mio. €'],['Europa League','6 Siege, 2 Remis, Top 4','34 Mio. €'],
                    ['Conference League','5 Siege, 1 Remis, Top 4','21,65 Mio. €'],
                ]],
            ],'widget'=>'europe'],
            ['title'=>'UEFA Youth League','lead'=>'Europas Nachwuchselite','text'=>[
                'Die Jugendteams der 36 Champions-League-Teilnehmer starten ab Saison 2. In der Ligaphase gibt es drei Heim- und drei Auswärtsspiele. Die ersten acht erreichen direkt das Achtelfinale, die Plätze 9 bis 24 die Play-offs. Die K.-o.-Runden bestehen aus einzelnen Begegnungen.',
                'Der Wettbewerb hat eigene Rekorde, Preise und Nachwuchskoeffizienten. Zusätzlich gibt es einen internationalen Nachwuchssolidaritätsfonds von 6 Mio. € für berechtigte Jugendabteilungen ohne Youth-League-Teilnahme.',
            ],'tables'=>[
                ['Youth-League-Preisgelder',['Ereignis','Preisgeld'],$awards([
                    'Teilnahme'=>500000,'Sieg in der Ligaphase'=>100000,'Unentschieden'=>35000,'Platz 1–4'=>250000,'Platz 5–8'=>175000,
                    'Platz 9–16'=>100000,'Platz 17–24'=>75000,'Platz 25–36'=>25000,'Play-offs'=>50000,'Achtelfinale'=>150000,
                    'Viertelfinale'=>250000,'Halbfinale'=>400000,'Finale'=>600000,'Titelgewinn zusätzlich'=>1000000,
                ]),true],
                ['Beispiel · 5 Siege, 1 Remis, Top 4 und Titel',['Verwendung','Anteil','Betrag'],[
                    ['Nachwuchsbudget','70 %','2.579.500 €'],['Freies Vereinsbudget','30 %','1.105.500 €'],['Gesamtpreisgeld','100 %','3.685.000 €'],
                ]],
            ]],
            ['title'=>'Reputation & internationale Wertungen','lead'=>'Heute Außenseiter, morgen Fußballmacht','text'=>[
                'Sportlicher Erfolg, Wirtschaftskraft, Nachwuchsarbeit, Infrastruktur, Reichweite und internationale Leistungen verändern die Bedeutung von Vereinen, Ligen und Nationen. Im vorgesehenen Modell bewegt sich die Ligareputation um bis zu drei Punkte pro Saison.',
                'Die Fünfjahreswertung summiert die letzten fünf abgeschlossenen internationalen RMD-Spielzeiten und dient dem sportlichen Vergleich. Vereine und Nachwuchsteams haben eigene Koeffizienten. Vereinskoeffizienten können bei Setzlisten und Auslosungen berücksichtigt werden. Die Zahl der internationalen Startplätze je Nation bleibt gleich.',
            ],'tables'=>[
                ['Grundpunkte der Nationenwertung',['Ergebnis','Punkte'],[['Sieg','2'],['Unentschieden','1'],['Niederlage','0']]],
                ['Wettbewerbsbonus',['Ereignis','CL','EL','ECL'],[
                    ['Teilnahme','4','2','1'],['Je erreichte Runde von Achtelfinale bis Finale','1,5','1','0,5'],['Titel','2','1,5','1'],
                ]],
            ],'callout'=>['90 Punkte ÷ 9 Teilnehmer = 10,000 Punkte','Sammeln die neun internationalen Teilnehmer einer Nation zusammen 90 Punkte, zählt diese Saison mit 10,000 Punkten für die Nationenwertung.']],
        ],
    ],
];
