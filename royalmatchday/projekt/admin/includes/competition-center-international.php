<?php
$ccEntries = $ccData->qualification($ccCycle);
$ccByCompetition = [];
foreach ($ccEntries as $row) $ccByCompetition[$row['competition']][]=$row;
$ccOfficialNames = [
    'cl'=>(string)getConfig('intcomp_cl_name','Champions League'),
    'el'=>(string)getConfig('intcomp_el_name','Europa League'),
    'ecl'=>SeasonSchedulerService::conferenceLeagueName(),
    'youth'=>'UEFA Youth League',
];
$ccChosen = $view === 'youth' ? 'youth' : $ccText('competition');
if ($ccChosen !== '' && !isset($ccOfficialNames[$ccChosen])) $ccChosen = '';
if ($view === 'international' && $ccChosen === '') {
    echo '<div class="cc-grid">';
    foreach ($ccCompetitionCodes as $code=>$label) {
        $spec = $ccInternational[$code] ?? null;
        $rules = $spec['rules'] ?? null;
        echo '<article class="cc-card"><div class="cc-card-head"><h2>'.$ccE($spec['display_name']??$label).'</h2>';
        echo '<span class="cc-chip">'.($rules?'Vorlage ab Saison '.(int)$rules['season_start']:'Bestand').'</span></div>';
        $ccTable(['Eintrag','Wert'],[
            ['Registrierte Profivereine',$code==='youth'?'Siehe Kaderprüfung':count($ccByCompetition[$code]??[])],
            ['Zielgröße',$rules['teams']??'—'],['TV-Vertragsbasis · Soll',$ccMoney($rules['tv']??null)]]);
        $target = $code==='youth'?$ccUrl('youth',$ccParams):$ccUrl('international',$ccParams+['competition'=>$code]);
        echo '<p><a class="cc-button cc-secondary" href="'.$ccE($target).'">Wettbewerbsdetails</a></p></article>';
    }
    echo '</div><div class="cc-actions">'.$ccLink('intcomp-generator','Profiwettbewerbe verwalten')
        .$ccLink('international-competition-settings','Internationale Einstellungen').'</div>';
    return;
}
$ccSpec = $ccInternational[$ccChosen]['rules']??null;
$ccYouthRegistered = $ccChosen === 'youth' && !empty($ccByCompetition['youth']);
$ccRegisteredTeams = $ccChosen === 'youth' ? ($ccByCompetition['youth'] ?? $ccByCompetition['cl'] ?? [])
    : ($ccByCompetition[$ccChosen] ?? []);
$ccIds = array_values(array_unique(array_filter(array_map('intval',array_column($ccRegisteredTeams,'team_id')))));
$ccRosterDate = (int)($ccCycles[$ccCycle]['start_date'] ?? 0);
$ccSquads = $ccChosen === 'youth' ? $ccData->youthRosterCheck($ccIds, $ccRosterDate) : null;
$ccMetrics([[$ccChosen==='youth'?($ccYouthRegistered?'Registrierte Jugendteams':'CL-Vereine zur Kaderprüfung'):'Registrierte Vereine',count($ccIds),'users'],
    ['Zielgröße',$ccSpec['teams']??'—','cup'],['Spiele je Team · Soll',$ccSpec['matches_per_team']??'—','calendar'],
    ['TV-Vertragsbasis · Soll',$ccMoney($ccSpec['tv']??null),'server']]);
$ccYouthModel = null;
if ($ccChosen==='youth' && $ccCycle) {
    $season = $ccData->rows("SELECT MIN(Q.season_id) AS id FROM international_competition_qualification Q
        JOIN saison S ON S.id=Q.season_id WHERE S.season_cycle_id=? AND Q.competition='youth'",[$ccCycle])[0]['id']??0;
    $ccYouthModel = (int)$season > 0 && YouthInternationalCompetition::installed($db)
        ? YouthInternationalCompetition::overview($db,(int)$season) : null;
}
if ($ccChosen==='youth') {
    echo '<p class="cc-alert">'.($ccYouthRegistered?'Diese Jugendteams wurden aus der CL-Startliste übernommen.':'Kaderprüfung für die registrierten CL-Vereine.').
        ' Die Altersprüfung nutzt das Geburtsdatum und die Grenze von 19 Jahren zum Saisonbeginn'
        .($ccRosterDate > 0 ? ' am '.$ccE(date('d.m.Y', $ccRosterDate)) : '. Der Termin fehlt')
        .'.</p>';
    echo '<img src="../img/rmd-youth-league.png" alt="" width="56" height="56">';
    if ($ccYouthModel) $ccMetrics([['Geplante Spiele',count($ccYouthModel['fixtures']),'calendar'],
        ['Abgeschlossen',$ccYouthModel['completed'],'cup'],['Freigegebene Kader',$ccYouthModel['approved_teams'],'users'],
        ['Spielberechtigte Spieler',$ccYouthModel['approved_players'],'users']]);
}
echo '<section class="cc-card"><h2>'.($ccChosen==='youth'?'Jugendkader der registrierten CL-Vereine':'Registrierte Teilnehmer').'</h2>';
$rows=[];
foreach ($ccRegisteredTeams as $club) {
    $id=(int)$club['team_id'];
    $label = $club['club']??('#'.$id);
    if ($ccChosen==='youth') {
        $squad = $ccSquads[$id] ?? null;
        $status = match (true) {
            $squad === null => 'Datenquelle fehlt',
            $squad['players'] === 0 => 'Jugendkader fehlt',
            $ccRosterDate <= 0 => 'Saisonbeginn fehlt',
            $squad['unknown'] > 0 => 'Geburtsdaten prüfen',
            $squad['u19'] === 0 => 'Kein U19-Spieler am Stichtag',
            default => $ccYouthRegistered ? 'Für die Youth League registriert' : 'Registrierung offen',
        };
        $rows[]=[$label,$club['country'],$squad['players']??null,$squad['u19']??null,
            $squad['over_age']??null,$squad['unknown']??null,$status];
    } else $rows[]=[$label,$club['country'],$club['rank_pos'],$club['eligible']?'In zugelassener Liga':'Prüfen'];
}
$ccTable($ccChosen==='youth'?['CL-Verein','Nation','Jugendspieler','U19 am Stichtag','Über Altersgrenze','Alter offen','Prüfstatus']:['Verein','Nation','Ligaplatz','Zulassung'],$rows);
echo '</section>';
if ($ccSpec) {
    $budget=CompetitionCoreConfiguration::internationalBudget($ccSpec);
    echo '<section class="cc-card"><h2>Preisgeld und Deckung · Vorlage</h2>';
    $ccTable(['Teilnahme','Ligaphase','Platzierung','K.-o.-Prämien','Höchstverpflichtung','Prämienbudget'],[
        array_map($ccMoney,[$budget['entry'],$budget['matches'],$budget['placements'],$budget['rounds'],$budget['maximum'],$budget['budget']])]);
    if ($ccChosen==='youth') echo '<p>Vorgesehene Zweckbindung der Youth-League-Prämien · 70 % Nachwuchs und 30 % frei verfügbares Vereinsbudget.</p>';
    echo '</section>';
}
if ($ccChosen!=='youth') {
    $actual=[];
    foreach ($ccData->matchGroups($ccCycle) as $row) {
        if ($row['kind'] !== 'Pokalspiel' || !in_array($row['competition'],[$ccOfficialNames[$ccChosen],$ccSpec['name']??''],true)) continue;
        $actual[]=[$row['competition'],$row['fixtures'],$row['played'],$ccDate($row['next_match'])];
    }
    echo '<section class="cc-card"><h2>Spielbetrieb und Auslosung</h2>';
    $ccTable(['Wettbewerb','Spiele','Verarbeitet','Nächste Partie'],$actual);
    echo '<div class="cc-actions">'.$ccLink('intcomp-generator','Wettbewerb verwalten').$ccLink('fmtv','fmTV-Auslosungen öffnen')
        .$ccLink('intcomp-tv-rights','Internationale TV-Verträge').'</div></section>';
    if ($ccCycle && $ccData->has('saison','season_cycle_id')) {
        $stages=$ccData->rows("SELECT DISTINCT M.saison_id,M.pokalname FROM saison S JOIN spiel M ON M.saison_id=S.id
            WHERE S.season_cycle_id=? AND M.spieltyp='Pokalspiel' AND M.pokalname IN (?,?)
            ORDER BY M.saison_id",[$ccCycle,$ccOfficialNames[$ccChosen],$ccSpec['name']??$ccOfficialNames[$ccChosen]]);
        foreach ($stages as $stage) {
            $overview=InternationalCompetitionService::getCompetitionOverview($db,(int)$stage['saison_id'],$stage['pokalname']);
            $ids=array_values(array_unique(array_filter(array_map('intval',array_merge(
                array_column($overview['matches'],'home_verein'),array_column($overview['matches'],'gast_verein'))))));
            $names=$ids ? array_column($ccData->rows('SELECT id,name FROM verein WHERE id IN ('
                .implode(',',array_fill(0,count($ids),'?')).')',$ids),'name','id') : [];
            echo '<section class="cc-card"><h2>Ligaphase · '.$ccE($stage['pokalname']).'</h2>';
            $rows=[];
            foreach ($overview['table'] as $rank=>$position) $rows[]=[$rank+1,
                $names[$position['team_id']]??('#'.$position['team_id']),$position['played'],$position['gf'],$position['ga'],$position['pts']];
            $ccTable(['Platz','Verein','Spiele','Tore','Gegentore','Punkte'],$rows);
            echo '<details><summary>Alle Partien und K.-o.-Runden</summary>';
            $rows=[];
            foreach ($overview['matches'] as $match) $rows[]=[$match['pokalrunde'],$ccDate($match['datum']),
                $names[$match['home_verein']]??('#'.$match['home_verein']),$names[$match['gast_verein']]??('#'.$match['gast_verein']),
                (string)$match['berechnet']==='1'?$match['home_tore'].':'.$match['gast_tore']:'Offen'];
            $ccTable(['Runde','Termin','Heim','Gast','Ergebnis'],$rows);
            echo '</details></section>';
        }
    }
} else {
    $checks = YouthInternationalCompetition::installed($db)
        ? YouthInternationalCompetition::assess($db,$ccIds,$ccRosterDate) : [];
    if ($checks) {
        echo '<section class="cc-card"><h2>Mannschaftsfreigabe und Kaderprüfung</h2>';
        $rows=[];
        foreach ($ccRegisteredTeams as $club) {
            $id=(int)$club['team_id'];
            $check=$checks[$id];
            $rows[]=[$club['club'],$check['players'],count($check['eligible']),
                $check['unknown']+$check['over_age'],implode(', ',$check['issues']) ?: 'Kaderanforderungen erfüllt'];
        }
        $ccTable(['Verein','Kader','Berechtigt','Ungeklärt oder über Altersgrenze','Prüfstatus'],$rows);
        echo $ccLink('youth-league-membership-bulk','Jugendkaderverwaltung öffnen').'</section>';
    }
    if ($ccYouthModel) {
        echo '<section class="cc-card"><h2>Ligaphase</h2>';
        $rows=[];
        foreach ($ccYouthModel['table'] as $index=>$row) $rows[]=[$index+1,$row['name'],$row['played'],$row['w'],$row['d'],$row['l'],$row['gf'].':'.$row['ga'],$row['points']];
        $ccTable(['Platz','Jugendteam','Spiele','S','U','N','Tore','Punkte'],$rows);
        echo '</section><section class="cc-card"><h2>Spielplan, K.-o.-Phase und Ergebnisse</h2>';
        $rows=[];
        foreach ($ccYouthModel['fixtures'] as $match) $rows[]=[$match['round'],$ccDate($match['matchdate']),
            $match['home_name'],$match['away_name'],$match['result'],$match['international_last_error']??''];
        $ccTable(['Runde','Termin','Heim','Gast','Ergebnis','Handlungsbedarf'],$rows);
        echo '</section>';
        echo '<section class="cc-card"><h2>Preisgelder und Nachwuchsförderung</h2>';
        $ccTable(['Prämienbudget','Gebucht','Freie Vereinsmittel','Zweckgebunden','Nachwuchsrestmittel'],[[
            $ccMoney($ccYouthModel['budget']['available']??null),$ccMoney($ccYouthModel['budget']['spent']??null),
            $ccMoney($ccYouthModel['grants']['cash']),$ccMoney($ccYouthModel['grants']['restricted']),$ccMoney($ccYouthModel['grants']['available'])]]);
        echo '</section><section class="cc-card"><h2>Nachwuchskoeffizienten</h2>';
        $ccTable(['Jugendmannschaft','Punkte'],$ccYouthModel['coefficients']);
        echo '</section><section class="cc-card"><h2>Titelhistorie</h2>';
        $ccTable(['Saison','Sieger'],array_map(static fn($title)=>[$title['season_name'],$title['winner_name']],$ccYouthModel['titles']));
        echo '</section>';
    }
}

