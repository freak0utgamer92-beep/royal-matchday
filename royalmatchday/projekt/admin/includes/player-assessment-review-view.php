<?php

function arEsc($value): string {
    return htmlspecialchars(is_scalar($value)?(string)$value:'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

function arUrl(string $tab,array $query=[]): string {
    return arEsc('index.php?'.http_build_query(['site'=>'player-assessment-review','tab'=>$tab]+$query));
}

function arValue($value): string {
    return $value===null || $value===''?'Nicht verfügbar':arEsc($value);
}

function arDifference($before,$after): string {
    if ($before===null || $after===null) return '–';
    return sprintf('%+d',(int)$after-(int)$before);
}

function arTable(array $headings,array $rows): void {
    if (!$rows) { echo '<p class="assessment-muted">Keine passenden Daten vorhanden.</p>'; return; }
    echo '<div class="assessment-table"><table><thead><tr>';
    foreach ($headings as $heading) echo '<th scope="col">'.arEsc($heading).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) echo '<tr><td>'.implode('</td><td>',$row).'</td></tr>';
    echo '</tbody></table></div>';
}

function arMetrics(array $data): void {
    $labels=['players'=>'Spieler insgesamt','sofa'=>'Mit Sofascore-Daten','tm'=>'Mit Transfermarkt-ID','proposals'=>'Mit Vorschlag',
        'incomplete'=>'Unzureichende Daten','pending'=>'Offene Freigaben','flagged'=>'Auffällige Bewertungen','identities'=>'Ungeklärte Identitäten',
        'approved'=>'Freigegeben','reviewed'=>'Geprüfte Spieler','rejected'=>'Abgelehnt','average_difference'=>'Ø Stärkedifferenz'];
    echo '<div class="assessment-metrics">';
    foreach ($labels as $field=>$title) {
        if (array_key_exists($field,$data)) echo '<div><span>'.arEsc($title).'</span><strong>'.arValue($data[$field]).'</strong></div>';
    }
    echo '</div>';
}

function arActivity(string $title,array $items,callable $format): void {
    echo '<section class="assessment-card"><h2>'.arEsc($title).'</h2>';
    if (!$items) echo '<p class="assessment-muted">Keine Einträge.</p>';
    else {
        echo '<ul class="assessment-activity">';
        foreach ($items as $item) {
            [$url,$name,$sub]=$format($item);
            echo '<li><a href="'.arEsc($url).'">'.arEsc($name).'</a><small>'.arEsc($sub).'</small></li>';
        }
        echo '</ul>';
    }
    echo '</section>';
}

function arPagination(string $tab,int $page,bool $more,array $filter=[]): void {
    if ($page<=1 && !$more) return;
    echo '<nav class="assessment-pagination" aria-label="Seiten">';
    if ($page>1) echo '<a href="'.arUrl($tab,['p'=>$page-1]+$filter).'">Zurück</a>';
    echo '<span>Seite '.$page.'</span>';
    if ($more) echo '<a href="'.arUrl($tab,['p'=>$page+1]+$filter).'">Weiter</a>';
    echo '</nav>';
}

function arSelect(string $name,string $label,array $options,$current,string $empty='Alle'): void {
    echo '<label>'.arEsc($label).'<select name="'.arEsc($name).'" aria-label="'.arEsc($label).'"><option value="">'.arEsc($empty).'</option>';
    foreach ($options as $value=>$title) {
        echo '<option value="'.arEsc($value).'"'.((string)$value===(string)$current?' selected':'').'>'.arEsc($title).'</option>';
    }
    echo '</select></label>';
}

function arClubOptions(array $clubs): array {
    $options=[];
    foreach ($clubs as $club) $options[$club['id']]=$club['name'].($club['league']?' · '.$club['league']:'');
    return $options;
}

function arClub(array $clubs,int $selected,array $counts): void {
    echo '<form method="get" class="assessment-card assessment-form"><input type="hidden" name="site" value="player-assessment-review">'
        .'<input type="hidden" name="tab" value="club">';
    arSelect('club_id','Verein und Liga',arClubOptions($clubs),$selected,'Verein auswählen');
    echo '<button type="submit">Kader anzeigen</button></form>';
    if ($counts) {
        $label=arClubOptions($clubs)[$selected]??'Verein';
        echo '<h2>'.arEsc($label).'</h2>';
        arMetrics(array_intersect_key($counts,array_flip(['players','sofa','proposals','flagged','incomplete','approved'])));
    }
}

function arFilters(string $tab,array $filter,array $options): void {
    echo '<form method="get" class="assessment-card"><input type="hidden" name="site" value="player-assessment-review">'
        .'<input type="hidden" name="tab" value="'.arEsc($tab).'"><div class="assessment-filters">';
    arSelect('filter[club_id]','Verein',arClubOptions($options['clubs']),$filter['club_id']??'');
    arSelect('filter[league_id]','Liga',array_column($options['leagues'],'name','id'),$filter['league_id']??'');
    $countries=array_column($options['countries'],'land');
    arSelect('filter[country]','Land',array_combine($countries,$countries),$filter['country']??'');
    $positions=['T','IV','LV','RV','DM','ZM','OM','LM','RM','LS','RS','MS'];
    arSelect('filter[position]','Position',array_combine($positions,$positions),$filter['position']??'');
    foreach (['age'=>'Alter','strength'=>'Stärke IST','proposed'=>'Stärke NEU','difference'=>'Differenz','seasons'=>'Saisons'] as $key=>$label) {
        echo '<label>'.arEsc($label).'<input type="number" name="filter['.$key.']" value="'.arEsc($filter[$key]??'').'"></label>';
    }
    arSelect('filter[quality]','Datenqualität',PlayerAssessmentReviewService::QUALITY,$filter['quality']??'');
    arSelect('filter[review_status]','Freigabestatus',PlayerAssessmentReviewService::STATUS,$filter['review_status']??'');
    arSelect('filter[flagged]','Auffälligkeiten',[1=>'Auffällig',0=>'Unauffällig'],$filter['flagged']??'');
    arSelect('filter[source]','Quelle',['sofascore'=>'Sofascore','transfermarkt'=>'Transfermarkt','historical'=>'Historische Engine','none'=>'Ohne Quelle'],$filter['source']??'');
    arSelect('filter[sort]','Sortieren nach',['name'=>'Name','club'=>'Verein','age'=>'Alter','strength'=>'Stärke IST','proposed'=>'Stärke NEU',
        'difference'=>'Differenz','quality'=>'Datenqualität','review_status'=>'Status','assessed_at'=>'Bewertungsdatum'],$filter['sort']??'');
    arSelect('filter[direction]','Reihenfolge',['asc'=>'Aufsteigend','desc'=>'Absteigend'],$filter['direction']??'');
    echo '</div><button type="submit">Filtern</button> <a href="'.arUrl($tab).'">Auswahl zurücksetzen</a></form>';
}

function arPicture($picture,string $scope): string {
    if ($scope==='youthplayer' && preg_match('~^/(?:generated/youth_scout_portraits|uploads/player)/([a-zA-Z0-9_.-]+)$~D',(string)$picture)
        && is_file(BASE_FOLDER.$picture)) {
        return '<img class="assessment-photo" src="'.arEsc('..'.$picture).'" alt="" loading="lazy">';
    }
    $file=basename(str_replace('\\','/',(string)$picture));
    if ($file==='' || $file==='.' || $file==='..') return '';
    $folders=$scope==='youthplayer'?['youthplayer','player']:['player','player_auction'];
    foreach ($folders as $folder) {
        if (is_file(BASE_FOLDER.'/uploads/'.$folder.'/'.$file)) {
            return '<img class="assessment-photo" src="../uploads/'.$folder.'/'.rawurlencode($file).'" alt="" loading="lazy">';
        }
    }
    return '';
}

function arPost(string $csrf,string $op='',string $case='',string $token=''): string {
    $html='<input type="hidden" name="csrf" value="'.arEsc($csrf).'">';
    if ($op!=='') $html.='<input type="hidden" name="operation" value="'.arEsc($op).'">';
    if ($case!=='') $html.='<input type="hidden" name="case" value="'.arEsc($case).'">';
    if ($token!=='') $html.='<input type="hidden" name="token" value="'.arEsc($token).'">';
    return $html;
}

function arPlayers(array $players,string $csrf,string $tab,int $club): void {
    if (!$players) { arTable([],[]); return; }
    $rows=[];
    foreach ($players as $player) {
        $status=PlayerAssessmentReviewService::STATUS[$player['review_status']]??'Offen';
        $quality=PlayerAssessmentReviewService::QUALITY[$player['quality']]??'Unzureichend';
        $rows[]=['<input type="checkbox" name="cases[]" value="'.arEsc($player['case_key']).'" aria-label="'
            .arEsc($player['name']).' auswählen" data-quality="'.arEsc($player['quality']).'" data-clean="'.(empty($player['flagged'])?'1':'0').'"'
            .($player['proposed']===null?' disabled':'').'>',
            arPicture($player['picture'],$player['scope']).arEsc($player['name']),arValue($player['age']),arValue($player['club']),
            arValue($player['position']),arValue($player['strength']),arValue($player['proposed']),arDifference($player['strength'],$player['proposed']),
            arValue($player['potential']),arValue($player['potential_proposed']),arEsc($quality),arEsc($player['seasons']),
            arEsc($status).(!empty($player['flagged'])?'<span class="assessment-tag">Auffällig</span>':''),
            '<a href="'.arUrl($tab,['case'=>$player['case_key'],'club_id'=>$club?:null]).'">Prüfen</a>'];
    }
    echo '<form method="post" action="'.arUrl($tab,['club_id'=>$club?:null]).'" data-review-selection>'.arPost($csrf,'bulk_preview');
    arTable(['Auswahl','Spieler','Alter','Verein','Position','Stärke IST','Stärke NEU','Differenz','Potenzial IST','Potenzial NEU','Qualität','Saisons','Status','Aktion'],$rows);
    echo '<div class="assessment-form"><button type="button" data-select-quality="high">Hohe Qualität auf dieser Seite</button>'
        .'<button type="button" data-select-quality="clean">Unauffällige auf dieser Seite</button>'
        .'<button type="button" data-select-quality="none">Auswahl leeren</button></div><div class="assessment-card assessment-form">';
    $options=['selected'=>'Markierte Spieler'];
    if ($club) $options+=['club_eligible'=>'Ganzer Kader, alle geeigneten','club_high'=>'Ganzer Kader, hohe Qualität','club_clean'=>'Ganzer Kader, unauffällige Vorschläge'];
    arSelect('selection','Auswahl',$options,'selected','Auswahl wählen');
    arSelect('decision','Sammelaktion',['approve'=>'Freigeben','deferred'=>'Zurückstellen','rejected'=>'Ablehnen'],'approve','Aktion wählen');
    echo '<button type="submit">Sammelaktion prüfen</button></div></form>';
}

function arBulkPreview(array $pending,string $csrf,string $tab,int $club): void {
    $eligible=0;$strength=0;$attrs=0;$potential=0;$rows=[];
    foreach ($pending['items'] as $key=>$item) {
        $rowStrength=0;$rowAttributes=0;$rowPotential=0;
        if (!$item['issue']) {
            $eligible++;
            if ($pending['decision']==='approve') foreach ($item['changes'] as $column=>$value) {
                if (in_array($column,['strength','w_staerke'],true)) { $strength++; $rowStrength++; }
                if (str_starts_with($column,'ga_')) { $attrs++; $rowAttributes++; }
                if ($column==='potenzial') { $potential++; $rowPotential++; }
            }
        }
        $rows[]=[arEsc($item['name']),arEsc($item['issue']??'Geeignet'),
            $item['issue']?'–':'<label><input type="checkbox" name="exclude[]" value="'.arEsc($key)
            .'" data-strength="'.$rowStrength.'" data-attributes="'.$rowAttributes.'" data-potential="'.$rowPotential.'"> Ausschließen</label>'];
    }
    echo '<section class="assessment-card" data-review-confirm data-total="'.count($pending['items']).'"><h2>Zusammenfassung der Sammelaktion</h2><p>Ausgewählt '.count($pending['items'])
        .' · Geeignet <output data-remaining="eligible">'.$eligible.'</output> · Ausgeschlossen <output data-remaining="excluded">'.(count($pending['items'])-$eligible)
        .'</output></p><p>Geplante Änderungen: Stärke <output data-remaining="strength">'.$strength.'</output> · Attribute <output data-remaining="attributes">'
        .$attrs.'</output> · Potenzial <output data-remaining="potential">'.$potential.'</output></p><form method="post" action="'.arUrl($tab,['club_id'=>$club?:null]).'">'
        .arPost($csrf,'bulk_confirm','',$pending['id']);
    arTable(['Spieler','Vorprüfung','Auswahl'],$rows);
    if ($eligible) {
        echo '<label>Begründung<textarea name="reason" required maxlength="1000"></textarea></label>'
            .'<label><input type="checkbox" name="confirm" value="1" required> Ich bestätige die Sammelaktion.</label> '
            .'<button type="submit">Sammelaktion bestätigen</button>';
    }
    echo '</form></section>';
}

function arDecisionForm(array $data,string $csrf,string $tab): void {
    echo '<form class="assessment-card" method="post" action="'.arUrl($tab,['case'=>$data['key']]).'">'
        .arPost($csrf,'',$data['key'],$data['token']).'<label>Begründung<textarea name="reason" maxlength="1000" required></textarea></label>'
        .'<div class="assessment-form"><button name="operation" value="deferred">Zurückstellen</button>'
        .'<button name="operation" value="rejected">Ablehnen</button><button name="operation" value="open">Wieder öffnen</button></div></form>';
}

function arSource(array $data): void {
    if (empty($data['source']['seasons']) && empty($data['source']['unassigned'])) return;
    echo '<section class="assessment-card"><h3>Leistungsdaten und Saisongewichtung</h3>'
        .'<p>Standardgewichtung 60 / 30 / 10. Die tatsächlich verwendeten Gewichte berücksichtigen verfügbare Saisons.</p>';
    $rows=[];
    foreach ($data['source']['seasons']??[] as $entry) {
        $year=(int)($entry['year']??0);
        $used=$data['proposal']['seasons'][$year]['weight']??null;
        $coverage=['complete'=>'Vollständig','partial'=>'Teilweise','events'=>'Einzelspiele','unknown'=>'Unbekannt'];
        $stats=[];
        foreach (['goals'=>'Tore','assists'=>'Vorlagen','xg'=>'xG','saves'=>'Paraden','passes'=>'Pässe','interceptions'=>'Abfangen','duels_won'=>'Gewonnene Zweikämpfe'] as $key=>$unit) {
            if (isset($entry[$key])) $stats[]=$unit.' '.round((float)$entry[$key],2);
        }
        foreach ($entry['metrics']??[] as $metric=>$value) $stats[]=str_replace('_',' ',$metric).' '.$value;
        $rows[]=[arValue($entry['name']??$year),arValue($entry['competition']?:($entry['competition_id']??null)),
            arValue($entry['team']??$entry['team_id']??null),arValue($entry['appearances']??null),arValue($entry['minutes']??null),
            isset($entry['rating'])?arEsc(number_format($entry['rating'],2,',','.')):'–',arEsc(implode(' · ',$stats))?:'–',
            arEsc(($coverage[$entry['coverage']??'unknown']??'Unbekannt').(!empty($entry['closed'])?'':' · Laufend').(!empty($entry['conflict'])?' · Konflikt':'')),
            !empty($entry['closed']) && $used!==null?arEsc(round($used*100,2)).' %':'–'];
    }
    arTable(['Saison','Wettbewerb','Verein','Einsätze','Minuten','Bewertung','Leistungsdaten','Abdeckung','Saisongewicht'],$rows);
    if (!empty($data['source']['unassigned'])) echo '<p>'.(int)$data['source']['unassigned'].' Einsätze ohne gesicherten Saisonkalender.</p>';
    echo '</section>';
}

function arDetail(array $data,string $csrf,string $tab): void {
    echo '<h2>'.arPicture($data['row']['picture']??$data['row']['portrait_url']??null,$data['scope']).arEsc($data['playerName']?:$data['key']).'</h2>';
    $row=$data['row']??[];
    $p=$data['proposal'];$q=$data['quality'];
    $profile=$data['source']['profile']??[];
    $tm=(int)($data['source']['tm']??$row['transfermarkt_player_id']??0);
    $meta=['Alter'=>$row?(int)GamePlayerDevelopmentService::age($row,(int)getNowAsTimestamp()):null,'Geburtsdatum'=>$row['geburtstag']??$profile['birthday']??null,
        'Nationalität'=>$row['nation']??$profile['nationality']??null,'Verein'=>$data['club']['name']??$profile['team']??null,
        'Position'=>$row['position_main']??implode(', ',$profile['positions']??[]),'Transfermarkt-ID'=>$tm?:null,
        'Sofascore-ID'=>$data['type']==='s'?$data['id']:null,'Blueprint-ID'=>$data['playerId']?$data['scope'].':'.$data['playerId']:null,
        'Zuordnung'=>$data['identity']?'Bestätigt':'Offen','Status'=>PlayerAssessmentReviewService::STATUS[$data['status']]];
    echo '<dl class="assessment-card assessment-meta">';
    foreach ($meta as $name=>$value) echo '<div><dt>'.arEsc($name).'</dt><dd>'.arValue($value).'</dd></div>';
    echo '</dl>';
    if ($data['type']==='s') {
        echo '<p>Archivierte Sofascore-Bewertung</p>';
        return;
    }
    if (!$p) {
        echo '<p class="assessment-warning">Für diesen Spieler ist keine belastbare Neubewertung verfügbar.</p>';
        return;
    }
    $current=$row['w_staerke']??$row['strength']??null;
    echo '<div class="assessment-grid"><section class="assessment-card"><h3>Grundstärke</h3><strong class="assessment-score">'
        .arValue($current).' → '.arValue($p['strength_proposal']??null).'</strong><p>Differenz '.arDifference($current,$p['strength_proposal']??null).'</p></section>'
        .'<section class="assessment-card"><h3>Potenzial</h3><strong class="assessment-score">'.arValue($row['potenzial']??null).' → '
        .arValue($q['potential_supported']?$p['potential_proposal']??null:null).'</strong><p>'
        .($q['potential_supported']?'Belastbare Leistungsdaten und Altersprofil der historischen Engine.':'Die belegte Stichprobe reicht für eine Potenzialfreigabe nicht aus.')
        .'</p></section><section class="assessment-card"><h3>Datenqualität</h3><strong class="assessment-score">'
        .arEsc(PlayerAssessmentReviewService::QUALITY[$q['quality']]).'</strong><p>'.(int)$q['minutes'].' Minuten · '.(int)$q['rated']
        .' bewertete Spiele · '.(int)$q['full'].' vollständige Abschnitte · '.round(100*$q['confidence'],1).' % Sicherheit der Engine</p></section></div>';
    if ($data['stale']) echo '<p class="assessment-warning">Vorschlag veraltet – erneute Prüfung erforderlich.</p>';
    if ($data['already_used']) echo '<p class="assessment-notice">Diese Leistungsgrundlage wurde bereits freigegeben.</p>';
    if ($data['flags']) {
        echo '<section class="assessment-card"><h3>Auffälligkeiten</h3><ul>';
        foreach ($data['flags'] as $flag) echo '<li>'.arEsc($flag).'</li>';
        echo '</ul></section>';
    }
    arSource($data+['source'=>['seasons'=>[]]]);
    $request=$data['draft']['request']??PlayerAssessmentReviewService::defaultChanges($data);
    $editable=$data['identity'] && !$data['stale'] && $data['status']!=='approved' && !$data['already_used'];
    $action=arUrl($tab,['case'=>$data['key']]);
    echo '<section class="assessment-card"><h3>Einzelattribute</h3>';
    if ($editable) echo '<form method="post" action="'.$action.'">'.arPost($csrf,'draft',$data['key'],$data['token']);
    $rows=[];
    foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $skill) {
        $key='ga_'.$skill;
        if (!isset($row[$key])) continue;
        $candidate=$p['attributes'][$key]??null;
        $value=$candidate['value']??null;
        $cells=[arEsc(ucfirst(str_replace('_',' ',$skill))),arValue($row[$key]),
            $value===null?'Keine belastbare Neubewertung verfügbar':arEsc($value),arDifference($row[$key],$value),
            $candidate?round(100*(float)$candidate['confidence'],1).' %':'–'];
        if ($editable) {
            $allowed=!PlayerGlobalAttributeService::isExternallyManagedAttribute($skill)
                && !PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($skill,$row['position_main']??'ZM');
            $cells[]=$allowed?'<input type="checkbox" value="1" name="selected['.$key.']" aria-label="'.arEsc($skill).' übernehmen"'
                .(isset($request['attrs'][$key])?' checked':'').'> <input type="number" min="1" max="99" name="attribute['.$key.']" aria-label="'
                .arEsc($skill).' bearbeiten" value="'.arEsc($request['attrs'][$key]??$value??'').'">':'–';
        }
        $rows[]=$cells;
    }
    foreach (['standard_corner'=>'Ecken','standard_freekick'=>'Freistöße','standard_penalty'=>'Elfmeter (Standards)'] as $key=>$label) {
        if (isset($row[$key])) $rows[]=array_merge([arEsc($label),arValue($row[$key]),'Keine belastbare Neubewertung verfügbar','–','–'],$editable?['–']:[]);
    }
    arTable(array_merge(['Attribut','IST','Vorschlag','Differenz','Sicherheit'],$editable?['Auswahl und Korrektur']:[]),$rows);
    if ($editable) {
        echo '<p>Die resultierende Grundstärke folgt den ausgewählten Attributen und der vorhandenen Positionsbewertung.</p>'
            .'<div class="assessment-form"><label><input type="checkbox" name="use_strength" value="1"'.($request['strength']!==null?' checked':'')
            .'> Zielstärke prüfen <input type="number" min="1" max="99" name="strength" aria-label="Zielstärke" value="'.arEsc($request['strength']??$p['strength_proposal']??'').'"></label>';
        if ($q['potential_supported']) echo '<label><input type="checkbox" name="use_potential" value="1"'.($request['potential']!==null?' checked':'')
            .'> Potenzial übernehmen <input type="number" min="1" max="99" name="potential" aria-label="Potenzialvorschlag" value="'.arEsc($request['potential']??$p['potential_proposal']??'').'"></label>';
        echo '</div><label>Begründung des Entwurfs<textarea name="reason" required maxlength="1000">'.arEsc($data['draft']['reason']??'').'</textarea></label>'
            .'<button type="submit">Entwurf speichern</button></form>';
    }
    echo '</section>';
    if ($data['identity']) {
        if (!PlayerAssessmentReviewService::issue($data,false)) {
            echo '<form class="assessment-card" method="post" action="'.$action.'">'.arPost($csrf,'approve',$data['key'],$data['token'])
                .'<h3>Einzelfreigabe</h3><p>Resultierende Stärke '.arValue($data['plan']['strength']).' · '
                .count($data['plan']['changes']).' Datenbankfelder ändern sich.</p>';
            $changes=[];
            foreach ($data['plan']['changes'] as $field=>$value) {
                $changes[]=[arEsc($field),arValue($row[$field]??null),arValue($value)];
            }
            arTable(['Geplantes Feld','Vorher','Nachher'],$changes);
            if ($data['flags'] || $q['quality']!=='high') echo '<label><input type="checkbox" name="ack" value="1" required> Ich habe Qualitäts- und Warnhinweise einzeln geprüft.</label>';
            echo '<label>Begründung<textarea name="reason" required maxlength="1000">'.arEsc($data['draft']['reason']??'').'</textarea></label>'
                .'<label><input type="checkbox" name="confirm" value="1" required> Ich bestätige die produktive Änderung.</label> '
                .'<button type="submit">Bewertung freigeben</button></form>';
        }
        if ($data['stale']) {
            echo '<form class="assessment-card" method="post" action="'.$action.'">'.arPost($csrf,'refresh',$data['key'],$data['token'])
                .'<label>Begründung der erneuten Prüfung<textarea name="reason" required maxlength="1000"></textarea></label>'
                .'<button>Auf aktuellem Stand neu berechnen</button></form>';
        }
    }
    if ($data['status']!=='approved') arDecisionForm($data,$csrf,$tab);
}

function arConflicts(array $rows): void {
    $items=[];
    foreach ($rows as $row) {
        $p=PlayerAssessmentReviewService::decode($row['profile']);
        $r=PlayerAssessmentReviewService::decode($row['result']);
        $candidates=[];
        foreach ($r['candidates']??[] as $candidate) $candidates[]=$candidate['name'].' · '.$candidate['scope'].':'.$candidate['id'].($candidate['tm']?' · TM '.$candidate['tm']:'');
        $items[]=[arEsc($row['name']),arEsc($row['id']),arValue($row['transfermarkt_id']),arValue(implode(', ',$candidates)),
            arValue($row['birthday']),arValue($p['nationality']??null),arValue(implode(', ',$p['positions']??[])),
            arValue(implode(', ',array_unique(array_filter(array_merge([$p['team']??''],array_values($p['past_clubs']??[])))))),
            arEsc(($r['status']??'')==='conflict'?'Konkurrierende Identitäten':'Keine eindeutige Zuordnung'),
            arEsc(PlayerAssessmentReviewService::STATUS[$row['review_status']]??'Offen'),
            '<a href="'.arUrl('identity',['case'=>'s:'.$row['id']]).'">Klären</a>'];
    }
    arTable(['Spieler','Sofascore-ID','Transfermarkt','Interne Kandidaten','Geburtstag','Nationalität','Position','Bekannte Vereine','Grund','Status','Aktion'],$items);
}

function arHistory(array $entries): void {
    $rows=[];
    foreach ($entries as $entry) {
        $rows[]=[arEsc(date('d.m.Y H:i',$entry['created_at'])),arEsc($entry['player_name']?:$entry['case_key']),arEsc($entry['admin_name']),
            arEsc(arAction($entry['action'])),arEsc($entry['mode']==='bulk'?'Sammelaktion':'Einzelaktion'),arEsc($entry['reason']),
            '<a href="'.arUrl('history',['log'=>$entry['id']]).'">Details</a>'];
    }
    arTable(['Zeitpunkt','Spieler','Administrator','Aktion','Art','Begründung','Details'],$rows);
}

function arAction(string $action): string {
    return ['draft'=>'Entwurf','approved'=>'Freigegeben','reverted'=>'Zurückgenommen','failed'=>'Fehlgeschlagen','refreshed'=>'Neu berechnet',
        'identity'=>'Identität bestätigt','deferred'=>'Zurückgestellt','rejected'=>'Abgelehnt','open'=>'Wieder geöffnet'][$action]??$action;
}

function arHistoryDetail(array $entry,string $csrf,DbConnection $db): void {
    $detail=$entry['detail'];
    echo '<section class="assessment-card"><h2>Historie #'.(int)$entry['id'].' · '.arEsc(arAction($entry['action'])).'</h2>'
        .'<p><a href="'.arUrl('players',['case'=>$entry['case_key']]).'">'.arEsc($detail['name']??$entry['case_key']).'</a> · '
        .arEsc($entry['admin_name']).' · '.arEsc(date('d.m.Y H:i',$entry['created_at'])).' · '.($entry['mode']==='bulk'?'Sammelaktion':'Einzelaktion').'</p>'
        .'<p>'.arEsc($entry['reason']).'</p>';
    if (!empty($detail['error'])) echo '<p class="assessment-warning">'.arEsc($detail['error']).'</p>';
    if (isset($detail['proposal'])) echo '<p>Quelle '.arValue($detail['proposal']['source']??'Historische Bewertungs-Engine').' · Version '
        .arValue($detail['proposal']['version']??null).' · Bewertete Saisons '.arEsc(implode(', ',array_keys($detail['proposal']['seasons']??[]))).'</p>';
    $current=[];
    try {
        $record=PlayerAssessmentReviewService::detail($db,$entry['case_key']);
        if ($record['row']) $current=PlayerAssessmentReviewService::snapshot($record['row']);
    } catch (InvalidArgumentException $ignored) {}
    $rows=[];
    $changes=$detail['changed']??[];
    if (!empty($detail['after'])) {
        foreach ($detail['after'] as $key=>$value) {
            if (in_array($key,['w_staerke','strength','potenzial'],true) || (array_key_exists($key,$current) && $current[$key]!==$value)) {
                $changes[]=$key;
            }
        }
    }
    foreach (array_unique($changes) as $key) $rows[]=[arEsc($key),arValue($detail['before'][$key]??null),
        arValue($detail['after'][$key]??null),arValue($current[$key]??null)];
    if ($rows) arTable(['Feld','Vorher','Nachher','Heute'],$rows);
    if ($entry['action']==='identity') arTable(['Zuordnung','Intern','Transfermarkt'],[
        ['Vorher',arValue($detail['old']['name']??$detail['old']['id']??null),arValue($detail['old_tm']??null)],
        ['Nachher',arValue($detail['new']['name']??$detail['new']['id']??null),arValue($detail['new_tm']??null)]]);
    if ($entry['action']==='approved') {
        if ($current && $current!=($detail['after']??[])) {
            echo '<p class="assessment-warning">Seit der Freigabe wurden Spielerwerte geändert. Eine automatische Rücknahme erfordert den identischen Stand nach der Freigabe.</p>';
        }
        echo '<form method="post" action="'.arUrl('history',['log'=>$entry['id']]).'">'.arPost($csrf,'rollback')
            .'<input type="hidden" name="log_id" value="'.(int)$entry['id'].'"><label>Begründung<textarea name="reason" required maxlength="1000"></textarea></label>'
            .'<label><input type="checkbox" name="confirm" value="1" required> Ich bestätige die Rücknahme.</label> '
            .'<button type="submit">Freigabe zurücknehmen</button></form>';
    }
    echo '</section>';
}

function arStatistics(array $counts,array $stats): void {
    arMetrics(array_intersect_key($counts,array_flip(['reviewed','approved','rejected','pending','average_difference'])));
    if ((int)$counts['players']>0) echo '<p>Anteil mit unzureichenden Daten '.round(100*(int)$counts['incomplete']/(int)$counts['players'],1).' %</p>';
    $categories=[];
    foreach ($stats as $row) $categories[$row['category']][]=$row;
    echo '<div class="assessment-grid">';
    foreach ($categories as $category=>$rows) {
        echo '<section class="assessment-card"><h2>'.arEsc($category).'</h2>';
        arTable(['Gruppe','Spieler','Vorschläge','Freigegeben'],array_map(static fn($row)=>[arEsc($row['label']),
            '<meter min="0" max="'.max(1,(int)$counts['players']).'" value="'.(int)$row['total'].'" aria-label="'.arEsc($row['label']).'"></meter> '.(int)$row['total'],
            (int)$row['proposals'],(int)$row['approved']],$rows));
        echo '</section>';
    }
    echo '</div>';
}
