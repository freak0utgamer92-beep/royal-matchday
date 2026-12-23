<?php
$ccE = static fn($value): string => escapeOutput((string)$value);
$ccMoney = static fn($value): string => $value === null ? '—' : number_format((int)$value,0,',','.').' €';
$ccDate = static fn($value): string => (int)$value > 0 ? getFormattedDate((int)$value) : '—';
$ccText = static function (string $key): string {
    $value = $_GET[$key] ?? '';
    return is_string($value) && strlen($value) <= 120 ? trim($value) : '';
};
$ccMatch = static fn($label,$keyword) => $keyword === '' || mb_stripos((string)$label,$keyword,0,'UTF-8') !== false;
$ccNavigation = static fn($view,$label,$params=[]) => [$label,$ccUrl($view,$params + $ccParams)];
$ccStatus = ['active'=>'Aktiv','background'=>'Hintergrundbetrieb','disabled'=>'Deaktiviert'];
$ccTable = static function (array $columns, array $rows, string $empty = 'Für diese Auswahl liegen keine Daten vor.') use ($ccE): void {
    if (!$rows) {
        echo '<p class="cc-empty">'.$ccE($empty).'</p>';
        return;
    }
    echo '<div class="cc-table-scroll"><table class="cc-table"><thead><tr>';
    foreach ($columns as $label) echo '<th scope="col">'.$ccE($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $column=>$value) {
            $tag = $column === 0 ? 'th scope="row"' : 'td';
            echo '<'.$tag.'>';
            echo is_array($value) ? '<a href="'.$ccE($value[1]).'">'.$ccE($value[0]).'</a>' : $ccE($value ?? '—');
            echo $column === 0 ? '</th>' : '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
};
$ccMetrics = static function (array $metrics) use ($ccE): void {
    echo '<div class="cc-grid cc-metrics">';
    foreach ($metrics as [$label,$value,$icon]) {
        echo '<div class="cc-metric">'.acIcon($icon).'<small>'.$ccE($label).'</small><strong>'.$ccE($value).'</strong></div>';
    }
    echo '</div>';
};
$ccFilters = static function (array $filters, string $view) use ($ccCycle,$ccE,$ccText,$ccUrl,$ccParams): void {
    echo '<form method="get" class="cc-filters"><input type="hidden" name="site" value="competition-management">';
    echo '<input type="hidden" name="view" value="'.$ccE($view).'"><input type="hidden" name="cycle" value="'.$ccCycle.'">';
    foreach ($filters as $key=>[$label,$choices]) {
        $picked=$ccText($key);
        echo '<label>'.$ccE($label);
        if ($choices === null) {
            echo '<input type="search" name="'.$ccE($key).'" value="'.$ccE($picked).'" maxlength="120">';
        } else {
            echo '<select name="'.$ccE($key).'"><option value="">Alle</option>';
            foreach ($choices as $value=>$option) {
                echo '<option value="'.$ccE($value).'"'.((string)$value === $picked?' selected':'').'>'.$ccE($option).'</option>';
            }
            echo '</select>';
        }
        echo '</label>';
    }
    echo '<button class="cc-button" type="submit">Filtern</button><a class="cc-button cc-secondary" href="'.$ccE($ccUrl($view,$ccParams)).'">Zurücksetzen</a></form>';
};
$ccTemplates = $ccData->templates();
$ccNations = $ccTemplates['national_cup'] ?? [];
$ccInternational = $ccTemplates['international_club'] ?? [];
$ccCompetitionCodes = ['cl'=>'Champions League','el'=>'Europa League','ecl'=>'Conference League','youth'=>'UEFA Youth League'];
$ccCycleName = $ccCycles[$ccCycle]['name'] ?? '';
$ccGetLeagues = static function () use ($ccData,$ccCycle): array { return array_column($ccData->leagues($ccCycle),null,'id'); };
switch ($view) {
    case 'overview':
    case 'readiness':
    case 'nations':
    case 'qualification':
        require __DIR__.'/competition-center-season.php';
        break;

    case 'leagues':
    case 'squads':
        $isYouth = $view === 'squads' && $ccText('squad') === 'youth';
        if ($view === 'squads') {
            echo '<div class="cc-actions cc-card"><div class="cc-actions"><a class="cc-button '.($isYouth?'cc-secondary':'').'" href="'.$ccE($ccUrl('squads',$ccParams)).'">Reservewettbewerbe</a>';
            echo '<a class="cc-button '.(!$isYouth?'cc-secondary':'').'" href="'.$ccE($ccUrl('squads',$ccParams+['squad'=>'youth'])).'">Jugendwettbewerbe</a></div>';
            echo $ccLink('rmd-technology','PlayerEvolution öffnen',['tab'=>'playerevolution']+$ccParams).'</div>';
        }
        $items = $isYouth
            ? ($ccData->has('youth_league') ? $ccData->rows('SELECT id,name,land FROM youth_league ORDER BY land,sort_order,id') : [])
            : $ccData->leagues($ccCycle,$view === 'squads');
        echo '<section class="cc-card">';
        $countryNames = array_column($items,'land','land');
        ksort($countryNames);
        if (!$isYouth) {
            $ccMetrics([['Aktive Ligen',count(array_filter($items,static fn($r)=>$r['visibility_mode']==='active')),'ball'],
                ['Vereine im aktuellen Bestand',array_sum(array_column($items,'clubs')),'users'],
                ['Ligen mit Spielzeit in dieser Saison',count(array_filter(array_column($items,'season_id'))),'calendar'],
                ['Ligen ohne Vereine',count(array_filter($items,static fn($r)=>!(int)$r['clubs'])),'info']]);
        }
        $ccFilters(['country'=>['Nation',$countryNames], 'q'=>['Wettbewerb suchen',null]] + ($isYouth ? ['squad'=>['Mannschaftsbereich',['youth'=>'Jugend']]] :
            ['tier'=>['Ligaebene',[1=>'1',2=>'2',3=>'3',4=>'4']], 'status'=>['Status',$ccStatus]]),$view);
        if ($isYouth) {
            $rows=[];
            $membershipCounts=$reservedCounts=[];
            if (RmdYouthCompetitionPlan::integrityReady($db)) {
                if ($ccCycle) $membershipCounts=array_column(RmdSpotlightService::query($db,
                    'SELECT youth_league_id,COUNT(*) n FROM youth_league_membership WHERE season_cycle_id=? GROUP BY youth_league_id',
                    [(int)$ccCycle]),'n','youth_league_id');
                $reservedCounts=array_column(RmdSpotlightService::query($db,
                    'SELECT youth_league_id,COUNT(*) n FROM rmd_youth_assignment_pending WHERE youth_league_id IS NOT NULL GROUP BY youth_league_id'),
                    'n','youth_league_id');
            } elseif ($ccCycle && $ccData->has('youth_league_membership')) {
                $membershipCounts=array_column(RmdSpotlightService::query($db,'SELECT M.youth_league_id,COUNT(DISTINCT M.verein_id) n
                    FROM youth_league_membership M JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? GROUP BY M.youth_league_id',
                    [(int)$ccCycle]),'n','youth_league_id');
            }
            foreach ($items as $item) {
                if ($ccText('country')!=='' && $ccText('country')!==$item['land']) continue;
                if (!$ccMatch($item['name'],$ccText('q'))) continue;
                $rows[]=[$item['name'],$item['land'],(int)($membershipCounts[$item['id']]??0),(int)($reservedCounts[$item['id']]??0)];
            }
            $ccTable(['Wettbewerb','Nation','Teilnehmer der gewählten Saison','Vorab zugeordnet'],$rows);
            echo '<div class="cc-actions">'. $ccLink('youth-league-generator','Jugendspielpläne verwalten')
                .$ccLink('youth-league-membership-bulk','Jugendmitgliedschaften verwalten').'</div>';
        } else {
            $rows=[];
            foreach ($items as $item) {
                if (!$ccMatch($item['name'],$ccText('q'))) continue;
                if ($ccText('country')!=='' && $ccText('country')!==$item['land']) continue;
                if ($ccText('tier')!=='' && (string)$item['league_level']!==$ccText('tier')) continue;
                if ($ccText('status')!=='' && $ccText('status')!==$item['visibility_mode']) continue;
                $rows[]=[$ccNavigation($view,$item['name'],['league'=>(int)$item['id'],'q'=>$item['name']]),$item['land'],$item['league_level'],
                    $item['clubs'],$item['season_id'] ? '#'.$item['season_id'] : 'Offen',$ccStatus[$item['visibility_mode']]??$item['visibility_mode']];
            }
            $ccTable(['Wettbewerb','Nation','Ebene','Vereine','Liga-Saison','Status'],$rows);
            $league = array_column($items,null,'id')[(int)$ccText('league')] ?? null;
            if ($league) {
                echo '<h2 style="margin-top:16px">'.$ccE($league['name']).'</h2>';
                $ccTable(['Pokalzulassung','International zugelassen','Aufstiegsplätze','Abstiegsplätze'],[
                    [$league['national_cup_eligible']?'Ja':'Nein',$league['international_eligible']?'Ja':'Nein',$league['promote_count'],$league['relegate_count']]]);
                echo '<div class="cc-actions">'.$ccLink('manage','Ligaverwaltung öffnen',['entity'=>'league']).$ccLink('season-scheduler','Spielplan verwalten').'</div>';
            }
            if ($view === 'squads') echo $ccLink('reserve-seasons','Reservesaisons verwalten');
        }
        echo '</section>';
        break;

    case 'international':
    case 'youth':
        require __DIR__.'/competition-center-international.php';
        break;

    case 'tv':
    case 'prizes':
    case 'federation-finance':
    case 'solidarity':
    case 'youth-funding':
    case 'payouts':
        require __DIR__.'/competition-center-finance.php';
        break;

    case 'statistics':
        echo '<section class="cc-card"><h2>Spielverarbeitung pro Wettbewerb</h2>';
        $ccFilters(['q'=>['Wettbewerb suchen',null],'kind'=>['Spieltyp',['Ligaspiel'=>'Liga','Pokalspiel'=>'Pokal']]],$view);
        $rows = [];
        foreach ($ccData->matchGroups($ccCycle) as $match) {
            if (!$ccMatch($match['competition'],$ccText('q')) || ($ccText('kind')!=='' && $ccText('kind')!==$match['kind'])) continue;
            $rows[]=[$match['competition'],$match['country'],$match['kind'],$match['fixtures'],$match['played'],
                (int)$match['fixtures']-(int)$match['played'],$ccDate($match['next_match'])];
        }
        $ccTable(['Wettbewerb','Nation','Spieltyp','Spiele','Verarbeitet','Offen','Nächste Partie'],$rows);
        echo '</section>';
        break;

    case 'reputation':
        echo '<section class="cc-card"><h2>Ligareputation</h2>';
        $ranking = LeagueReputationService::ranking($db,$ccCycle);
        $rows = [];
        foreach ($ranking as $row) $rows[]=[$row['league_name'],$row['country_code'],
            number_format((float)$row['score'],2,',','.'),empty($row['cycle_id'])?'Startwert':'Saisonwert'];
        $ccTable(['Liga','Nation','Reputation','Grundlage'],$rows);
        echo '<div class="cc-actions">'.$ccLink('rmd-technology','WorldDynamics öffnen',['tab'=>'worlddynamics'])
            .'</div></section>';
        $ranking5Y = $ccCycleName !== '' && $ccData->has(TvRightsService::TABLE_RANKING_5Y)
            ? TvRightsService::getRanking5Y($db,$ccCycleName) : [];
        echo '<section class="cc-card"><h2>Fünfjahreswertung der Nationen</h2>';
        $ccTable(['Rang','Nation','Punkte'],array_map(static fn($row) => [
            $row['rank_pos'],$row['country_name'],$row['points_5y']
        ],$ranking5Y),'Für die gewählte Saison ist keine Fünfjahreswertung gespeichert.');
        echo '</section>';
        break;

    case 'archive':
        echo '<section class="cc-card"><h2>Saisonarchiv</h2>';
        $archive = FootballWorldArchive::load($db,$ccCycle);
        if ($archive) {
            $clubs = FootballWorldArchive::clubs($db,$ccCycle);
            $rows = [];
            foreach ($clubs as $club) {
                if (!$ccMatch($club['team_name'],$ccText('q'))) continue;
                $rows[]=[$club['team_name'],$club['league_name'],$club['table_rank'],$club['points'],$club['goals_for'],$club['goals_against']];
            }
            $ccFilters(['q'=>['Verein suchen',null]],$view);
            $ccTable(['Verein','Wettbewerb','Platz','Punkte','Tore','Gegentore'],$rows);
        } else echo '<p class="cc-empty">Für diese Saison liegt noch kein abgeschlossenes Football-World-Archiv vor.</p>';
        echo '</section>';
        if ($ccCycle && $ccData->has('youthmatch','international_phase')) {
            $rows=[];
            foreach ($ccData->rows("SELECT S.name,S.id season,V.name winner,M.home_goals,M.guest_goals
                FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id JOIN verein V ON V.id=M.international_winner
                WHERE S.season_cycle_id=? AND S.beendet='1' AND M.international_phase=5 AND M.simulated='1'",[$ccCycle]) as $final) {
                $rows[]=[$final['name'],$final['winner'],$final['home_goals'].':'.$final['guest_goals']];
            }
            if ($rows) {
                echo '<section class="cc-card"><h2>UEFA Youth League</h2>';
                $ccTable(['Saison','Sieger','Finalstand'],$rows);
                echo '<p><a href="'.$ccE($ccUrl('youth',$ccParams)).'">Wettbewerbsarchiv öffnen</a></p></section>';
            }
        }
        break;

    case 'simulation':
        echo '<section class="cc-card"><h2>Wirtschaftssimulation im Wirtschaftsbericht</h2>';
        echo '<p>Die vorhandene Simulation vergleicht fünf Vereinsprofile, die reguläre Saison und einen Stressfall. Annahmen bleiben im Bericht veränderbar.</p>';
        echo $ccLink('economy-report','Wirtschaftsbericht und Simulation öffnen').'</section>';
        if ($ccData->has('rmd_world_club_finance') && $ccData->has('season_cycle')) {
            $balance=$ccData->rows("SELECT C.name,SUM(F.budget) total,ROUND(AVG(F.budget)) mean,
                SUM(F.budget<0) negative,MIN(F.budget) minimum,MAX(F.budget) maximum
                FROM rmd_world_club_finance F JOIN season_cycle C ON C.id=F.cycle_id
                WHERE F.budget IS NOT NULL AND C.status='completed'
                GROUP BY C.id,C.name,C.completed_at ORDER BY C.completed_at DESC,C.id DESC LIMIT 10");
            echo '<section class="cc-card"><h2>Archivierte Vereinsguthaben</h2>';
            $body=[];
            foreach ($balance as $row) $body[]=[$row['name'],$ccMoney($row['total']),$ccMoney($row['mean']),
                $row['negative'],$ccMoney($row['minimum']),$ccMoney($row['maximum'])];
            $ccTable(['Saison','Summe der Vereinsguthaben','Durchschnitt','Vereine im Minus','Niedrigstes Guthaben','Höchstes Guthaben'],$body);
            echo '</section>';
        }
        break;

    case 'evolution':
        echo '<section class="cc-card"><h2>Interne Entwicklungsvorschau</h2>';
        echo '<p>Die Vorschau für Winterpause und Saisonende verwendet den bestehenden PlayerEvolution-Ablauf.</p>';
        echo $ccLink('rmd-technology','Entwicklungsvorschau in PlayerEvolution öffnen',['tab'=>'playerevolution']+$ccParams)
            .$ccLink('rmd-season-execution','Season Center öffnen',$ccParams).'</section>';
        break;
}

