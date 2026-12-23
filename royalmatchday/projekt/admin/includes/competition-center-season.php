<?php
$ccLeagues = $ccGetLeagues();
$ccQualification = in_array($view,['overview','qualification','readiness'],true) ? $ccData->qualification($ccCycle) : [];
$ccAssigned = array_fill_keys([...array_keys(CompetitionCoreQualification::RANGES),'youth'], []);
$ccAppearances = [];
foreach ($ccQualification as $entry) {
    $id = (int)$entry['team_id'];
    $ccAssigned[$entry['competition']][$id] = $entry;
    if ($entry['competition'] !== 'youth') $ccAppearances[$id] = ($ccAppearances[$id] ?? 0) + 1;
}
$ccDuplicates = array_keys(array_filter($ccAppearances,static fn($count)=>$count>1));
$ccInvalid = count(array_filter($ccQualification,static fn($entry)=>!$entry['eligible']));
$ccNational = [];
$ccProblems = [];
$ccReferences = [];
$ccMissingCandidates = 0;
foreach ($ccNations as $code=>$nation) {
    $rules = $nation['rules'];
    $name = $rules['country'] ?? $nation['country_name'];
    $targetLeagues = $rules['leagues'];
    $counts = [];
    $candidates = 0;
    $countryAliases = match ($code) { 'EN'=>['EN','GB-ENG'], 'GB-SCT'=>['GB-SCT','SCO'], default=>[$code] };
    foreach ($targetLeagues as $tier=>$id) {
        $ccReferences[(int)$id] = true;
        $league = $ccLeagues[$id] ?? null;
        $clubs = (int)($league['clubs']??0);
        if (!$league || $clubs < 2 || $league['visibility_mode'] === 'disabled') {
            $ccProblems[]=[$name,$league['name']??('Ligaebene '.$tier),$clubs<2?'Teilnehmer fehlen':'Liga deaktiviert'];
        }
        if ($league && !in_array($league['country_code'],$countryAliases,true)) {
            $ccProblems[]=[$name,$league['name'],'Abweichender Ländercode '.$league['country_code']];
        }
        $counts[$tier] = ['clubs'=>$clubs,'cup_clubs'=>!empty($league['national_cup_eligible'])?$clubs:0,
            'promote'=>(int)($league['promote_count']??0),'relegate'=>(int)($league['relegate_count']??0)];
        if ((int)$tier === 1 && $league && $league['visibility_mode']!=='disabled') $candidates=$clubs;
    }
    $slots = array_sum(CompetitionCoreQualification::SLOTS);
    $missing=max(0,$slots-$candidates);
    $ccMissingCandidates+=$missing;
    $ccNational[$code]=['name'=>$name,'cup'=>$rules['national_cup'],'leagues'=>count($targetLeagues),'nation'=>$nation,
        'slots'=>$slots,'candidates'=>$candidates,'missing'=>$missing,'budget'=>CompetitionCoreConfiguration::nationalBudget($counts)];
}
$ccIntlGap = 0;
foreach ($ccInternational as $competition) {
    $ccIntlGap += max(0,-CompetitionCoreConfiguration::internationalBudget($competition['rules'])['headroom']);
}
$ccDomesticGap = array_sum(array_map(static fn($country)=>$country['budget']['shortfall'],$ccNational));
$ccTargets = array_fill_keys(array_keys(CompetitionCoreQualification::RANGES), CompetitionCoreQualification::FIELD_SIZE);
$ccFull = array_map('count',array_intersect_key($ccAssigned,$ccTargets)) === $ccTargets;
$ccYouthLinked = count($ccAssigned['youth']) === CompetitionCoreQualification::FIELD_SIZE
    && !array_diff_key($ccAssigned['cl'],$ccAssigned['youth']) && !array_diff_key($ccAssigned['youth'],$ccAssigned['cl']);
$ccFixtures = in_array($view,['overview','readiness'],true) ? $ccData->matchGroups($ccCycle) : [];
$ccRegistered = count(array_filter($ccLeagues, static fn($l)=>isset($ccReferences[(int)$l['id']]) && $l['has_fixtures']));
$ccYouthIssue = 'Handlungsbedarf';
$ccYouthDetail = 'Keine registrierten CL-Vereine für die Kaderprüfung.';
if ($ccAssigned['cl']) {
    $youthSquads = $ccData->youthRosterCheck(array_keys($ccAssigned['cl']), (int)($ccCycles[$ccCycle]['start_date'] ?? 0));
    if ($youthSquads === null) {
        $ccYouthDetail = 'Die Jugendkaderdaten sind nicht verfügbar.';
    } else {
        $emptySquads = count(array_filter($youthSquads, static fn($squad) => $squad['players'] === 0));
        $openAges = array_sum(array_column($youthSquads, 'unknown'));
        $withoutU19 = count(array_filter($youthSquads, static fn($squad) => $squad['players'] > 0 && $squad['u19'] === 0));
        if (!$emptySquads && !$openAges && !$withoutU19) $ccYouthIssue = $ccYouthLinked ? 'Geprüft' : 'Offen';
        $ccYouthDetail = $emptySquads.' fehlende Kader, '.$openAges.' ungeprüfte Altersangaben, '
            .$withoutU19.' vorhandene Kader ohne bestätigten U19-Spieler. '
            .($ccYouthLinked ? '36 Jugendteams übernommen.' : 'Übernahme der Jugendteams steht aus.');
    }
}
$ccChecks = [
    ['Nationen und Liga-Zuordnungen',$ccNational && !$ccProblems?'Geprüft':'Handlungsbedarf',
        $ccNational ? count($ccProblems).' Befunde zu Ligen und Länderzuordnungen' : 'Zielkonfiguration fehlt','leagues'],
    ['Nationale Spielpläne',$ccRegistered && $ccRegistered===count($ccReferences)?'Geprüft':'Handlungsbedarf',
        $ccRegistered.' von '.count($ccReferences).' vorgesehenen Ligen mit Spielplan','statistics'],
    ['Internationale Profiteilnehmer',$ccFull && !$ccDuplicates && !$ccInvalid?'Geprüft':'Handlungsbedarf',
        count($ccAppearances).' registrierte Profivereine, '.count($ccDuplicates).' Mehrfachzuordnungen, '.$ccInvalid.' unzulässige Zuordnungen','qualification'],
    ['Youth-League-Kader',$ccYouthIssue,$ccYouthDetail,'youth'],
    ['Preisgelddeckung der Vorlagen',!$ccIntlGap && !$ccDomesticGap && $ccNational && $ccInternational?'Geprüft':'Handlungsbedarf',
        'Offene Deckung im Modell '.$ccMoney($ccDomesticGap+$ccIntlGap),'prizes'],
    ['TV-Verträge, Wartungsfenster und Jobs','Einzelprüfung','Vertragsverwaltung und Season Center zeigen die vorhandenen Einträge.','calendar'],
];
if ($view === 'overview') {
    $ccMetrics([['Nationen · Zielkonfiguration',count($ccNational),'shield'],['Profiligen · Zielkonfiguration',count($ccReferences),'ball'],
        ['Nationale Pokalvorlagen',count($ccNations),'cup'],['Internationale Vorlagen',count($ccInternational),'cup'],
        ['Profistartplätze · Soll',array_sum($ccTargets),'users'],['Youth-League-Plätze · Soll',$ccInternational['youth']['rules']['teams']??'—','users']]);
    if ($ccCan('payouts')) {
        $paid = $ccData->payouts($ccCycle,'',false);
        $tvBasis = $ccNational && $ccInternational
            ? array_sum(array_map(static fn($record)=>$record['budget']['tv'],$ccNational))
                + array_sum(array_map(static fn($record)=>$record['rules']['tv'],$ccInternational))
            : null;
        $prizeCeiling = $ccNational && $ccInternational
            ? array_sum(array_map(static fn($record)=>$record['budget']['maximum'],$ccNational))
                + array_sum(array_map(static fn($record)=>CompetitionCoreConfiguration::internationalBudget($record['rules'])['maximum'],$ccInternational))
            : null;
        $ccMetrics([['TV-Vertragsbasis · Modell',$ccMoney($tvBasis),'server'],
            ['Maximalprämien · Modell',$ccMoney($prizeCeiling),'cup'],
            ['Gebuchte Prämien',$ccMoney($paid['total']['amount']??null),'check'],
            ['Verbandskassen · aktueller Bestand',$ccMoney($ccData->fundBalance()),'server']]);
    }
    echo '<div class="cc-columns"><section class="cc-card"><h2>Wettbewerbsübersicht</h2>';
    $rows=[];
    foreach ($ccNational as $code=>$record) {
        $rows[]=[$ccNavigation('nations',$record['name'],['country'=>$code]),$record['leagues'],$record['budget']['clubs'],
            $record['missing'],$ccMoney($record['budget']['shortfall'])];
    }
    $ccTable(['Nation','Ligen · Soll','Vereine im Bestand','Fehlende Kandidaten','Budgetlücke · Modell'],$rows,
        'Die CompetitionCore-Zielkonfiguration wird mit Migration 202612100003 eingerichtet.');
    echo '</section><aside><section class="cc-card"><h2>Handlungsbedarf</h2>';
    foreach (array_slice($ccProblems,0,6) as [$country,$league,$problem]) {
        echo '<p><strong>'.$ccE($league).'</strong><br><span class="cc-muted">'.$ccE($country.' · '.$problem).'</span></p>';
    }
    if (!$ccProblems) echo '<p class="cc-empty">Für die geprüften Liga-Zuordnungen liegen keine Befunde vor.</p>';
    echo '<a class="cc-button cc-secondary" href="'.$ccE($ccUrl('readiness',$ccParams)).'">Alle Prüfungen</a></section>';
    echo '<section class="cc-card"><h2>Nächste Spieltermine</h2>';
    $next = array_values(array_filter($ccFixtures,static fn($r)=>(int)$r['next_match']>getNowAsTimestamp()));
    usort($next,static fn($a,$b)=>(int)$a['next_match']<=>(int)$b['next_match']);
    $ccTable(['Wettbewerb','Termin'],array_map(static fn($r)=>[$r['competition'],$ccDate($r['next_match'])],array_slice($next,0,5)));
    echo '</section><section class="cc-card"><h2>Nächste Auslosungen</h2>';
    $ccTable(['Wettbewerb','Runde','Termin'],array_map(static fn($d)=>[$d['competition'],$d['round_name'],$ccDate($d['scheduled_at'])],
        $ccData->nextDraws($ccCycle,getNowAsTimestamp())));
    echo '</section></aside></div>';
}
if ($view === 'overview' || $view === 'readiness') {
    $passed = count(array_filter($ccChecks,static fn($r)=>$r[1]==='Geprüft'));
    echo '<section class="cc-card"><div class="cc-section-head"><h2>Saisonbereitschaft</h2><strong>'.$passed.' von '.count($ccChecks).' Prüfbereichen bestätigt</strong></div>';
    echo '<progress value="'.$passed.'" max="'.count($ccChecks).'" aria-label="Bestätigte Prüfbereiche"></progress>';
    $ccTable(['Prüfbereich','Status','Befund'],array_map(static fn($r)=>[$ccNavigation($r[3],$r[0]),$r[1],$r[2]],$ccChecks));
    echo '<p class="cc-alert">Die Übersicht dient der Vorbereitung. Die verbindliche Freigabe erfolgt im bestehenden Season Center.</p>';
    echo $ccLink('rmd-season-execution','Season Center öffnen',$ccParams).'</section>';
    if ($view === 'readiness' && $ccCycle && $ccData->has('rmd_season_execution') && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
        $checks = RmdSeasonCloseChecks::forCycle($db,$ccCycle);
        $pending = array_sum(array_column($checks['leagues'],'pending'));
        echo '<section class="cc-card"><h2>Kontrollen aus dem Season Center</h2>';
        $ccTable(['Prüfung','Offene Einträge'],[['Pflichtspiele',$pending],['Sportgerichtsverfahren',count($checks['cases'])],
            ['Saison-Awards',count($checks['awards'])]]);
        if ($ccData->has('rmd_evolution_schedule')) {
            $rows=[];
            foreach (['winter'=>'Winterpause','final'=>'Saisonende'] as $phase=>$label) {
                $window=SeasonDevelopmentSchedule::get($db,$ccCycle,$phase);
                $rows[]=[$label,SeasonDevelopmentSchedule::STAGES[$window['stage']??'waiting']??'Offen'];
            }
            $ccTable(['Spielerentwicklungsupdate','Status'],$rows);
        }
        echo '</section>';
    }
    if ($view === 'readiness' && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
        echo '<details class="cc-card"><summary>Detailrechnungen der Saisonvorbereitung</summary>';
        require __DIR__.'/competition-core-readiness.php';
        echo '</details>';
    }
}
if ($view === 'nations') {
    $ccFilters(['country'=>['Nation',array_map(static fn($r)=>$r['name'],$ccNational)],'q'=>['Nation suchen',null]],$view);
    $feds = $ccData->has('federation') ? array_column($ccData->rows("SELECT id,name,code,logo FROM federation WHERE federation_type='national'"),null,'id') : [];
    echo '<div class="cc-grid">';
    foreach ($ccNational as $code=>$record) {
        if ($ccText('country')!=='' && $ccText('country')!==$code) continue;
        if (!$ccMatch($record['name'],$ccText('q'))) continue;
        $fed = $feds[$record['nation']['rules']['federation_id']] ?? null;
        $flag = strtolower($code);
        $flagPath = 'img/fmpad-flags/'.$flag.'.svg';
        $badge = is_file(BASE_FOLDER.'/'.$flagPath)
            ? '<img class="cc-logo" src="../'.$ccE($flagPath).'" alt="">'
            : '<span class="cc-flag">'.$ccE($code).'</span>';
        $logo = basename((string)($fed['logo']??''));
        echo '<article class="cc-card"><div class="cc-card-head"><h2>'.$badge.' '.$ccE($record['name']).'</h2>';
        if ($logo && is_file(BASE_FOLDER.'/uploads/federation/'.$logo)) echo '<img class="cc-logo" src="../uploads/federation/'.$ccE(rawurlencode($logo)).'" alt="">';
        echo '</div>';
        echo '<p class="cc-muted">'.$ccE($fed ? $fed['name'].' · '.$fed['code'] : 'Verbandszuordnung fehlt').'</p>';
        $ccTable(['Ligen · Soll','Pokalvorlage','Startplätze · Soll'],[[$record['leagues'],$record['cup'],$record['slots']]]);
        echo '<p>'.$ccLink('federations','Verbandsverwaltung öffnen').'</p></article>';
    }
    if (!$ccNational) echo '<p class="cc-empty">Die Zielkonfiguration wurde noch nicht eingerichtet.</p>';
    echo '</div>';
}
if ($view === 'qualification') {
    $metrics=[];
    foreach ($ccAssigned as $code=>$clubs) $metrics[]=[$ccCompetitionCodes[$code],count($clubs).' / '.CompetitionCoreQualification::FIELD_SIZE,'cup'];
    $metrics[]=['Mehrfachzuordnungen bei Profis',count($ccDuplicates),'info'];
    $ccMetrics($metrics);
    if ($ccDuplicates || $ccInvalid || ($ccQualification && (!$ccFull || !$ccYouthLinked))) {
        echo '<p class="cc-alert">Die gespeicherte Startliste weicht von der festen Sollbelegung ab. Die Saisonansicht kann historische Startlisten enthalten.</p>';
    }
    echo '<section class="cc-card"><h2>Verbindliche Startplätze</h2>';
    echo '<p>Die Plätze 1–3, 4–6 und 7–9 der jeweiligen ersten Liga führen in die Champions League, Europa League und Conference League. Die Jugendteams der CL-Vereine qualifizieren sich für die Youth League.</p>';
    $rows=[];
    foreach (CompetitionCoreQualification::NATIONS as $code=>$label) {
        $slots = CompetitionCoreQualification::SLOTS;
        $rows[]=[$label,$slots['cl'],$slots['el'],$slots['ecl'],array_sum($slots)];
    }
    $ccTable(['Nation','CL','EL','ECL','Gesamt'],$rows);
    echo '</section><section class="cc-card"><h2>Registrierte Profiteilnehmer der gewählten Saison</h2>';
    $ccFilters(['q'=>['Verein suchen',null],'competition'=>['Wettbewerb',array_intersect_key($ccCompetitionCodes,$ccTargets)]],$view);
    $rows=[];
    foreach ($ccQualification as $entry) {
        if ($entry['competition'] === 'youth') continue;
        if (!$ccMatch($entry['club'],$ccText('q')) || ($ccText('competition')!=='' && $ccText('competition')!==$entry['competition'])) continue;
        $status = in_array((int)$entry['team_id'],$ccDuplicates,true) ? 'Mehrfach zugeordnet' : ($entry['eligible'] ? 'In zugelassener Liga' : 'Zulassung prüfen');
        $rows[]=[$entry['club']??('#'.$entry['team_id']),$entry['country'],$ccCompetitionCodes[$entry['competition']],$entry['rank_pos'],$status];
    }
    $ccTable(['Verein','Nation','Wettbewerb','Ligaplatz','Prüfstatus'],$rows);
    echo $ccLink('intcomp-generator','Internationale Wettbewerbsverwaltung').'</section>';
    if ($ccCycle && $ccNational && DatabaseMigrationService::isMigrationApplied($db,'202612100004')) {
        $plan = CompetitionCoreQualification::preview($db,$ccCycle);
        $preview = $plan['entries'];
        echo '<section class="cc-card"><h2>Startliste für die Folgesaison · Vorschau</h2>';
        if ($plan['issues']) {
            echo '<p class="cc-alert">Kritisch: Die Abschlusstabellen ergeben keine vollständige, gültige Startliste.</p>';
            $ccTable(['Befund'],array_map(static fn($issue)=>[$issue],$plan['issues']));
        }
        $ids = array_values(array_unique(array_map('intval',array_column(array_merge(...array_values($preview)),'team_id'))));
        $names = $ids ? array_column($ccData->rows('SELECT id,name FROM verein WHERE id IN ('
            .implode(',',array_fill(0,count($ids),'?')).')',$ids),'name','id') : [];
        $rows = [];
        foreach ($preview as $competition=>$clubs) {
            echo '<p>'.$ccE($ccCompetitionCodes[$competition]).' · '.count($clubs).' von 36 Plätzen</p>';
            foreach ($clubs as $club) {
                $rows[] = [$names[$club['team_id']]??('#'.$club['team_id']),$club['country'],
                    $ccCompetitionCodes[$competition],$club['position'],$competition === 'youth' ? 'Jugendteam des CL-Vereins' : 'Abschlusstabelle'];
            }
        }
        $ccTable(['Verein','Nation','Wettbewerb','Ligaplatz','Qualifikation über'],$rows,
            'Es liegen noch keine endgültigen Abschlusstabellen für die Auswahl vor.');
        echo '</section>';
    }
}

