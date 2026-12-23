<?php
switch ($view) {
    case 'tv':
        echo '<section class="cc-card"><div class="cc-section-head"><h2>Vorhandene Verträge</h2><div class="cc-actions">'
            .$ccLink('tv-rights','Nationale TV-Rechte verwalten').$ccLink('intcomp-tv-rights','Internationale TV-Rechte verwalten').'</div></div>';
        $ccFilters(['type'=>['Vertragstyp',['National'=>'National','International'=>'International']], 'q'=>['Anbieter oder Wettbewerb suchen',null]],$view);
        $contracts = $ccData->contracts();
        $rows=[];
        foreach ($contracts as $contract) {
            if ($ccText('type')!=='' && $ccText('type')!==$contract['type']) continue;
            if (!$ccMatch($contract['competition'].' '.$contract['tv_partner'],$ccText('q'))) continue;
            $rows[]=[$contract['tv_partner'],$contract['competition'],$contract['type'],
                $contract['start_season_seq'],$contract['end_season_seq'],$ccMoney($contract['annual_value'])];
        }
        $ccTable(['TV-Partner','Nation oder Wettbewerb','Vertragstyp','Beginn · Saisonfolge','Ende · Saisonfolge','Saisonwert'],$rows);
        echo '<p class="cc-muted">Die Vertragsliste umfasst alle vorhandenen Laufzeiten. Die Saisonwahl im Kopf gilt für Spiel- und Buchungsdaten.</p></section>';
        if ($ccNations) {
            $template = reset($ccNations)['rules']['tv'];
            echo '<section class="cc-card"><h2>Nationale Vertragsvorlage</h2>';
            $ccTable(['Vereinsanteil','Verbandsanteil','Saisonbeginn','Winterpause','Saisonende'],[[
                $template['club_percent'].' %',$template['association_percent'].' %',...array_map(static fn($v)=>$v.' %',$template['installments'])]]);
            echo '<details><summary>Vorgesehene Anbieter je Nation</summary>';
            $ccTable(['Nation','Anbieter · Vorlage'],array_map(static fn($row)=>[
                $row['rules']['country']??$row['country_name'],implode(', ',$row['rules']['tv']['partners'])
            ],$ccNations));
            echo '</details></section>';
        }
        break;

    case 'prizes':
        if (RmdCompetitionRewards::ready($db)) {
            require __DIR__.'/competition-center-rewards.php';
            break;
        }
        echo '<section class="cc-card"><div class="cc-section-head"><h2>Preisgeldvorschau nach Ligaebene</h2>'
            .$ccLink('league-prize-money-bulk','Bestehende Ligapreisgelder verwalten').'</div>';
        $ccBad = false;
        $ccInt = static function ($value,int $default,int $min,int $max) use (&$ccBad): int {
            if ($value === null) return $default;
            $parsed = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            if ($parsed !== false) return $parsed;
            $ccBad=true;
            return $default;
        };
        $tier=$ccInt($_GET['tier']??null,1,1,4);
        $rates=CompetitionCoreConfiguration::LEAGUE_PRIZES[$tier];
        $clubs=$ccInt($_GET['clubs']??null,18,2,100);
        $wins=$ccInt($_GET['wins']??null,$rates['win'],0,100000000);
        $draw=$ccInt($_GET['draw']??null,$rates['draw'],0,100000000);
        $pct=$ccInt($_GET['draw_pct']??null,25,0,100);
        $games=$clubs*($clubs-1);
        $projection=intdiv($games*((100-$pct)*$wins+$pct*2*$draw),100);
        $maximum=$games*max($wins,2*$draw);
        echo '<form method="get" class="cc-filters"><input type="hidden" name="site" value="competition-management"><input type="hidden" name="view" value="prizes">';
        echo '<input type="hidden" name="cycle" value="'.$ccCycle.'">';
        foreach (['tier'=>['Ligaebene',$tier,1,4],'clubs'=>['Vereine',$clubs,2,100],'wins'=>['Siegprämie (€)',$wins,0,100000000],
            'draw'=>['Remis je Verein (€)',$draw,0,100000000],'draw_pct'=>['Remisquote (%)',$pct,0,100]] as $key=>[$label,$value,$min,$max]) {
            echo '<label>'.$ccE($label).'<input type="number" name="'.$key.'" min="'.$min.'" max="'.$max.'" value="'.$value.'" required></label>';
        }
        echo '<button class="cc-button" type="submit">Berechnen</button><a class="cc-button cc-secondary" href="'.$ccE($ccUrl('prizes',$ccParams)).'">Vorlage laden</a></form>';
        if ($ccBad) echo '<p role="alert" class="cc-alert">Ungültige Werte wurden auf die Modellvorgabe zurückgesetzt.</p>';
        $ccMetrics([['Ligaspiele',$games,'ball'],['Prognose · Spielprämien',$ccMoney($projection),'server'],
            ['Maximal · Spielprämien',$ccMoney($maximum),'server'],['Durchschnitt je Verein',$ccMoney(intdiv($projection,$clubs)),'users']]);
        echo '<p class="cc-muted">Simulation für Hin- und Rückspiele. Ein Remis vergütet beide Vereine. Die Berechnung speichert keine Preisgeldansprüche.</p>';
        $rows=[];
        for ($rank=1;$rank<=$clubs;$rank++) $rows[]=[$rank,$ccMoney(CompetitionCoreConfiguration::leaguePlacement($tier,$clubs,$rank))];
        echo '<details><summary>Platzierungsprämien der Vorlage für '.$clubs.' Vereine</summary>';
        $ccTable(['Tabellenplatz','Prämie'],$rows);
        echo '</details></section>';
        if ($ccInternational) {
            echo '<section class="cc-card"><h2>Internationale Preisgeldvorlagen</h2>';
            $rows=[];
            foreach ($ccInternational as $template) {
                $rules=$template['rules'];
                $budget=CompetitionCoreConfiguration::internationalBudget($rules);
                $rows[]=[$rules['name'],$ccMoney($rules['entry']),$ccMoney($rules['win']),$ccMoney($rules['draw']),
                    $ccMoney($budget['maximum']),$ccMoney($budget['budget']),$ccMoney($budget['headroom'])];
            }
            $ccTable(['Wettbewerb','Teilnahme','Sieg','Remis','Maximalbedarf','Budget','Rest'],$rows);
            echo '</section>';
        }
        break;

    case 'federation-finance':
    case 'solidarity':
    case 'youth-funding':
        $federation = $view==='federation-finance';
        $youth = $view==='youth-funding';
        echo '<section class="cc-card"><div class="cc-section-head"><h2>'.($federation?'Verbandsmittel':($youth?'Nachwuchsförderung':'Solidaritätsfonds')).'</h2>'
            .$ccLink('federations','Verbandskassen und Finanzordnung öffnen').'</div>';
        if ($federation && $ccData->has('federation_fund') && $ccData->has('federation')) {
            $funds = $ccData->rows("SELECT F.name,F.code,K.balance FROM federation_fund K JOIN federation F ON F.id=K.federation_id
                WHERE F.federation_type IN ('national','continental','global') ORDER BY F.federation_type,F.name");
            $ccTable(['Verband','Kürzel','Aktueller Kassenbestand'],array_map(static fn($fund)=>[
                $fund['name'],$fund['code'],$ccMoney($fund['balance'])],$funds));
        }
        if ($ccNations && $federation) {
            $allocation=reset($ccNations)['rules']['federation_allocation'];
            echo '<h3 style="margin-top:16px">Vorgesehene nationale Verteilung</h3>';
            $labels=['prizes'=>'Preisgelder','solidarity'=>'Solidarität','youth'=>'Nachwuchs','administration'=>'Verwaltung','reserve'=>'Rücklage'];
            foreach ($allocation as $key=>$part) {
                echo '<p><label>'.$ccE($labels[$key]).' · '.(int)$part.' % <progress max="100" value="'.(int)$part.'"></progress></label></p>';
            }
        }
        if (!$federation) {
            $rows=[];
            foreach ($ccInternational as $code=>$row) {
                if (($code==='youth')!==$youth) continue;
                $rules=$row['rules'];
                if (!isset($rules['solidarity_share'])) continue;
                $rows[]=[$rules['name'],$rules['solidarity_share'].' %',$ccMoney(intdiv($rules['tv']*$rules['solidarity_share'],100))];
            }
            $ccTable(['Wettbewerb','Vertragsanteil · Soll','Geplanter Rahmen · Vorlage'],$rows);
            echo '<p class="cc-muted">Die Vorlagen zeigen den rechnerischen Fondsrahmen. Saisonansprüche und Auszahlungstermine sind noch nicht angebunden.</p>';
            if ($youth) echo '<div class="cc-actions">'.$ccLink('youth-academy-admin','Jugendakademien verwalten')
                .'<a class="cc-button cc-secondary" href="'.$ccE($ccUrl('youth',$ccParams)).'">Youth-League-Kader prüfen</a></div>';
            else echo '<a class="cc-button cc-secondary" href="'.$ccE($ccUrl('simulation',$ccParams)).'">Solidarität simulieren</a>';
        }
        echo '</section>';
        break;

    case 'payouts':
        echo '<section class="cc-card"><h2>Nachgewiesene Buchungen</h2>';
        $ccFilters(['q'=>['Verein, Beschreibung oder Referenztyp suchen',null]],$view);
        $paid=$ccData->payouts($ccCycle,$ccText('q'));
        if ($paid===null) echo '<p class="cc-empty">Das saisonbezogene Finanzjournal ist auf dieser Installation noch nicht verfügbar.</p>';
        else {
            $ccMetrics([['Gebuchte Wettbewerbsprämien',$ccMoney($paid['total']['amount']),'check'],
                ['Buchungen im Filter',$paid['total']['count'],'list']]);
            $rows=[];
            foreach ($paid['rows'] as $entry) $rows[]=[$entry['club']??'—',$entry['season']??'Ohne Saison',
                $entry['verwendung'],$ccMoney($entry['betrag']),$ccDate($entry['datum']),
                ['#'.$entry['id'],$ccUrl('payouts',$ccParams+['q'=>$ccText('q'),'booking'=>(int)$entry['id']]).'#cc-booking']];
            $ccTable(['Empfänger','Saison','Buchungstext','Betrag','Gebucht am','Referenz'],$rows);
            $booking=array_column($paid['rows'],null,'id')[(int)$ccText('booking')]??null;
            if ($booking) {
                echo '<section id="cc-booking" class="cc-card" style="margin-top:14px"><h3>Buchung #'.(int)$booking['id'].'</h3>';
                $ccTable(['Merkmal','Wert'],[['Empfänger',$booking['club']],['Absender',$booking['absender']],
                    ['Betrag',$ccMoney($booking['betrag'])],['Buchungsquelle',$booking['finance_source_system']],
                    ['Referenztyp',$booking['finance_reference_type']],['Referenz-ID',(int)$booking['finance_reference_id']],
                    ['Saison',$booking['season']],['Gebucht am',$ccDate($booking['datum'])]]);
                echo '</section>';
            }
            if ((int)$paid['total']['count']>count($rows)) echo '<p class="cc-muted">Die Liste zeigt die 200 jüngsten Buchungen. Die Summen berücksichtigen alle Treffer.</p>';
        }
        if ($ccCycle && $ccData->has('competition_youth_grant')) {
            $rows=[];
            $cashStatus=$ccData->has('competition_youth_grant','cash_booked')?'G.cash_booked':'NULL';
            foreach ($ccData->rows("SELECT V.name,S.name season,G.claim_code,G.cash_amount,G.restricted_amount,G.remaining_amount,
                G.created_at,$cashStatus cash_booked FROM competition_youth_grant G JOIN verein V ON V.id=G.team_id
                JOIN saison S ON S.id=G.season_id WHERE S.season_cycle_id=?
                AND (?='' OR V.name LIKE CONCAT('%',?,'%') OR G.claim_code LIKE CONCAT('%',?,'%'))
                ORDER BY G.created_at DESC,G.team_id,G.claim_code LIMIT 200",
                [$ccCycle,$ccText('q'),$ccText('q'),$ccText('q')]) as $grant) {
                $rows[]=[$grant['name'],$grant['season'],$grant['claim_code'],$ccMoney($grant['cash_amount']),
                    $grant['cash_booked']===null?'Ungeprüft':((int)$grant['cash_booked']?'Gebucht':'Ausstehend'),
                    $ccMoney($grant['restricted_amount']),$ccMoney($grant['remaining_amount']),$ccDate($grant['created_at'])];
            }
            echo '<h2>Nachwuchsmittel der UEFA Youth League</h2>';
            $ccTable(['Verein','Saison','Anspruch','Freie Mittel','Auszahlung','Zweckgebunden','Verbleibend','Erfasst am'],$rows);
        }
        echo '<p class="cc-muted">Angezeigt werden im Finanzjournal eindeutig zugeordnete Wettbewerbs- und Pokalprämien. Vorgemerkte, laufende und fehlgeschlagene Ansprüche benötigen den saisonbezogenen Auszahlungsprozess.</p>';
        echo '<div class="cc-actions">'.$ccLink('tv-rights','Nationale TV-Auszahlungen ansehen').$ccLink('intcomp-tv-rights','Internationale TV-Auszahlungen ansehen')
            .$ccLink('economy-report','Wirtschaftsbericht öffnen').'</div></section>';
        break;
}

