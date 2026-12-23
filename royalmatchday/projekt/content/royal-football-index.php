<?php
$e=[PublicWebsiteService::class,'escape'];
$n=static fn($value,$decimals=0)=>$value===null?'—':number_format((float)$value,$decimals,',','.');
$signed=static fn($value)=>$value===null?'—':($value>0?'+':'').$n($value,2);
$a=static fn($href,$text)=>'<a href="'.$e($href).'">'.$e($text).'</a>';
$dbUrl=static fn($section,$params=[])=>$internal(FootballPortalRoutes::DATABASE,$params+['section'=>$section]+($cycle?['cycle'=>$cycle]:[]));
$asset=static function ($folder,$file) use ($root): string {
    $file=basename(str_replace('\\','/',(string)$file));
    return preg_match('/\.(?:png|webp|jpe?g|svg|gif|avif)$/iD',$file) && is_file(BASE_FOLDER.'/uploads/'.$folder.'/'.$file)
        ? $root.'uploads/'.$folder.'/'.rawurlencode($file):'';
};
$imageLink=static function ($href,$label,$folder,$filename) use ($asset,$a,$e): string {
    $src=$asset($folder,$filename);
    return '<span class="fw-name">'.($src?'<img src="'.$e($src).'" alt="" width="24" height="24" loading="lazy">':'').$a($href,$label).'</span>';
};
$seasons=$data['cycles']??[];
$leagues=$data['leagues']??[];
$nations=$data['nations']??[];
$rankings=$data['ranking']??[];
$clubs=$data['clubs']??[];
$teamPower=array_column($data['power']??[],null,'team_id');
$positions=array_flip(array_keys($teamPower));
$clubId=(int)($data['clubId']??0);
$leagueId=(int)($data['leagueId']??0);
$query=FootballWorldService::param($request,'q');
$country=$data['country']??'';
$filters=array_filter(['nation'=>$country,'liga'=>$leagueId,'q'=>$query]);
$search=static fn($label)=>$query===''||mb_stripos($label,$query)!==false;
$clubLink=static fn($team)=>$imageLink($url('clubs',['club'=>$team['team_id']]),$team['team_name'],'club',$team['team_picture']);
$leagueLink=static fn($league)=>$imageLink($url('leagues',['liga'=>$league['id']]),$league['name'],'league',$league['logo']);
$nationLink=static function ($code) use ($nations,$e,$a,$url,$root): string {
    $name=$nations[$code]['name']??$code;
    $flag=strtolower($code);
    $img=preg_match('/^[a-z]{2}$/D',$flag) && is_file(BASE_FOLDER.'/img/fmpad-flags/'.$flag.'.svg')
        ? '<img src="'.$e($root.'img/fmpad-flags/'.$flag.'.svg').'" alt="" width="21" height="15" loading="lazy">':'';
    return '<span class="fw-name">'.$img.$a($url('nations',['nation'=>$code]),$name).'</span>';
};
$table=static function (array $headers,array $rows,bool $paginate=false) use($e,$section,$request,$url,$filters): void {
    if (!$rows) { echo '<p class="fw-empty">Für diese Auswahl sind keine dokumentierten Werte verfügbar.</p>'; return; }
    $pages=$paginate?(int)ceil(count($rows)/25):1;
    $page=max(1,min($pages,(int)FootballWorldService::param($request,'p')));
    if ($paginate) $rows=array_slice($rows,($page-1)*25,25);
    echo '<div class="fw-scroll" tabindex="0" role="region" aria-label="Datentabelle"><table><thead><tr>';
    foreach ($headers as $head) echo '<th scope="col">'.$e($head).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $cell) echo '<td>'.$cell.'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    if ($pages>1) {
        echo '<nav class="fw-pagination" aria-label="Tabellenseiten">';
        if ($page>1) echo '<a href="'.$e($url($section,['p'=>$page-1]+$filters)).'">← Zurück</a>';
        echo '<span>Seite '.$page.' von '.$pages.'</span>';
        if ($page<$pages) echo '<a href="'.$e($url($section,['p'=>$page+1]+$filters)).'">Weiter →</a>';
        echo '</nav>';
    }
};
$clubRows=[];
foreach ($teamPower as $id=>$item) {
    $competition=$leagues[$item['league_id']]??null;
    $code=$competition?FootballWorldService::country($competition):'';
    if (($country && $country!==$code)||($leagueId && (int)$item['league_id']!==$leagueId)||!$search($item['team_name'])) continue;
    $previous=$data['previousPower'][$id]??null;
    $clubRows[]=[$positions[$id]+1,$clubLink($item),$competition?$leagueLink($competition):'—',$nationLink($code),
        $n($item['score'],2),$previous?$signed($item['score']-$previous['score']):'—'];
}
$leagueRows=[];
foreach (array_keys($rankings) as $position=>$id) {
    $score=$rankings[$id];$league=$leagues[$id]??null;
    if (!$league || ($country && $country!==FootballWorldService::country($league)) || !($leagueId===0 || $leagueId===(int)$id) || !$search($league['name'])) continue;
    $leagueRows[]=[$position+1,$leagueLink($league),$nationLink(FootballWorldService::country($league)),
        $n($league['clubs']),$n($score['score'],2),$signed($score['delta']),$e($score['classification']??'—')];
}
$managerRows=[];
foreach ($data['managerIndex']??[] as $rank=>$person) {
    if (!$search($person['nick'])) continue;
    $managerRows[]=[$rank+1,$imageLink($dbUrl('managers',['manager'=>$person['id']]),$person['nick'],'user',$person['picture']),
        $n($person['legacy_points']),$n($person['matches_total']),$n($person['titles_total'])];
}
$nationRows=[];
foreach ($nations as $code=>$nation) {
    if (($country && $country!==$code)||!$search($nation['name'])) continue;
    $nationRows[]=[$nationLink($code),$n($nation['score'],2),$signed($nation['delta']),$n(count($nation['leagues'])),$n($nation['clubs'])];
}
$clock=(int)($data['lastUpdate']??0);
$leagueHeaders=['Rang','Liga','Nation','Vereine','Reputation','Änderung','Klasse'];
$clubHeaders=['Rang','Verein','Liga','Nation','Index','Änderung'];
$managerHeaders=['Rang','Manager','Karrierepunkte','Spiele','Titel'];
$nationHeaders=['Nation','Index','Änderung','Ligen','Vereine'];
?>
<link rel="stylesheet" href="<?= $e($root.'css/football-world.css?v=7') ?>">
<link rel="stylesheet" href="<?= $e($root.'css/royal-football-index.css?v=1') ?>">
<section class="fw rfi-index" aria-label="Royal Football Index">
    <header class="fw-hero rfi-index-hero">
        <div class="rfi-index-brand"><strong aria-hidden="true">RFI</strong><div><h1>Royal Football Index</h1><p>World Rankings &amp; Football Observatory</p></div></div>
        <dl class="fw-meta"><div><dt>Saison</dt><dd><?= $e($data['cycle']['name']??'—') ?></dd></div>
        <div><dt>Letzter archivierter oder veröffentlichter Stand</dt><dd><?= $clock?$e(date('d.m.Y · H:i',$clock)):'—' ?></dd></div></dl>
    </header>
    <nav class="fw-tabs" aria-label="RFI-Navigation">
        <?php foreach ($tabs as $tab=>$label): if ($public && $tab==='my-rfi') continue; ?>
            <a <?= $section===$tab?'aria-current="page"':'' ?> href="<?= $e($url($tab,$tab==='history'?['cycle'=>0]:[])) ?>"><?= $e($label) ?></a>
        <?php endforeach ?>
    </nav>
    <div class="fw-heading"><h2><?= $e($tabs[$section]) ?></h2><?= $a($dbUrl('overview'),'Royal Football Database →') ?></div>
    <?php if ($data && $section!=='my-rfi'): ?>
    <form class="fw-filters fw-panel rfi-index-filters" method="get" action="<?= $e($root) ?>">
        <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="<?= $e($section) ?>">
        <?php if ($clubId): ?><input type="hidden" name="club" value="<?= $clubId ?>"><?php endif ?>
        <label>Saison <select name="cycle">
            <?php foreach ($seasons as $id=>$season): ?><option value="<?= (int)$id ?>"<?= (int)$id===$cycle?' selected':'' ?>><?= $e($season['name']) ?></option><?php endforeach ?>
        </select></label>
        <?php if (in_array($section,['observatory','clubs','leagues','nations','reputation','history'],true)): ?>
        <label>Nation <select name="nation"><option value="">Alle Nationen</option>
            <?php foreach ($nations as $code=>$nation): ?><option value="<?= $e($code) ?>"<?= $country===$code?' selected':'' ?>><?= $e($nation['name']) ?></option><?php endforeach ?>
        </select></label>
        <?php endif ?>
        <?php if (in_array($section,['clubs','leagues','reputation','history'],true)): ?>
        <label>Liga <select name="liga"><option value="">Alle Ligen</option>
            <?php foreach ($leagues as $id=>$league): ?><option value="<?= (int)$id ?>"<?= (int)$id===$leagueId?' selected':'' ?>><?= $e($league['name']) ?></option><?php endforeach ?>
        </select></label>
        <?php endif ?>
        <label>Suche <input type="search" name="q" value="<?= $e($query) ?>" maxlength="100" placeholder="Rangliste filtern"></label><button>Auswerten</button>
    </form>
    <?php endif ?>
    <?php if (!$data): ?><p class="fw-empty">Die Analysedaten sind gerade nicht verfügbar.</p>
    <?php elseif ($section==='observatory'): ?>
        <div class="rfi-index-dashboard">
            <section class="fw-panel"><h3>Top 10 · Vereinsindex</h3><?php $table($clubHeaders,array_slice($clubRows,0,10)); ?><p class="fw-more"><?= $a($url('clubs'),'Vollständiger Vereinsindex →') ?></p></section>
            <section class="fw-panel"><h3>Top 10 · Ligaindex</h3><?php $table($leagueHeaders,array_slice($leagueRows,0,10)); ?><p class="fw-more"><?= $a($url('leagues'),'Vollständiger Ligaindex →') ?></p></section>
            <section class="fw-panel"><h3>Top 10 · Managerindex</h3><?php $table($managerHeaders,array_slice($managerRows,0,10)); ?><p class="fw-more"><?= $a($url('managers'),'Vollständiger Managerindex →') ?></p></section>
            <section class="fw-panel"><h3>Größte Reputationsveränderungen</h3><?php
                $changes=array_filter($rankings,static fn($row)=>$row['delta']!==null && (float)$row['delta']!==0.0);
                uasort($changes,static fn($a,$b)=>abs($b['delta'])<=>abs($a['delta']));
                $rows=[];
                foreach (array_slice($changes,0,8,true) as $id=>$row) if (isset($leagues[$id])) $rows[]=[$leagueLink($leagues[$id]),$signed($row['delta'])];
                $table(['Liga','Änderung'],$rows);
            ?><p class="fw-more"><?= $a($url('reputation'),'Zum Reputationszentrum →') ?></p></section>
            <section class="fw-panel"><h3>Nationen im Überblick</h3><?php $table($nationHeaders,array_slice($nationRows,0,8)); ?><p class="fw-more"><?= $a($url('nations'),'Vollständiger Länderindex →') ?></p></section>
            <section class="fw-panel"><h3>Nachwuchs und Spielpraxis</h3><?php
                $talent=$data['talentAnalysis']??[];
                $table(['Kennzahl','Saisonwert'],[['U21 mit Ligaeinsatz',$n($talent['players']??null)],['U21-Ligaminuten',$n($talent['minutes']??null)],['Akademieübernahmen in die U19',$n($talent['promotions']??null)]]);
            ?><p class="fw-more"><?= $a($url('talent'),'Talent World →') ?></p></section>
        </div>
    <?php elseif ($section==='clubs'): ?>
        <?php if ($club=$clubs[$clubId]??null): $analysis=$teamPower[$clubId]??[]; ?>
        <section class="fw-panel"><h3><?= $e($club['team_name']) ?> · Indexanalyse</h3><?php
            $rows=[];
            foreach (['results'=>'Sportliche Leistung','squad'=>'Kaderqualität nach Marktwert','international'=>'Internationale Leistung',
                'form'=>'Form der letzten fünf Ligaspiele','consistency'=>'Konstanz'] as $key=>$label) {
                $value=$analysis['factors'][$key]??null;
                $rows[]=[$label,$n(FootballWorldAnalytics::WEIGHTS[$key]).' %',$n($value,2),
                    $value===null?'—':'<progress max="100" value="'.(float)$value.'" aria-label="'.$e($label).'"></progress>'];
            }
            $table(['Faktor','Regelgewicht','Wert','Skala 0–100'],$rows);
            $previous=$data['previousPower'][$clubId]??null;
        ?><p class="fw-note">Rang <?= isset($positions[$clubId])?$n($positions[$clubId]+1):'—' ?> · Index <?= $n($analysis['score']??null,2) ?> · Änderungen zur letzten archivierten Saison <?= $signed($previous && isset($analysis['score'])?$analysis['score']-$previous['score']:null) ?>. Fehlende Faktoren werden anteilig aus der Gewichtung genommen.</p>
            <p class="fw-more"><?= $a($dbUrl('clubs',['club'=>$clubId]),'Zum Vereinsprofil im RFD →') ?></p>
        </section><?php endif ?>
        <section class="fw-panel"><h3>Vereinsweltrangliste</h3><?php $table($clubHeaders,$clubRows,true); ?></section>
    <?php elseif ($section==='leagues'||$section==='reputation'||$section==='history'): ?>
        <section class="fw-panel"><h3><?= $section==='history'?'Ligawertungen der ausgewählten Saison':'Ligaindex und Reputationsklassen' ?></h3>
            <?php $table($leagueHeaders,$leagueRows,true); ?>
            <?php if ($league=$leagues[$leagueId]??null): ?><p class="fw-more"><?= $a($dbUrl('competitions',['liga'=>$leagueId]),'Zum Wettbewerbsprofil im RFD →') ?></p><?php endif ?>
        </section>
        <?php if ($league && !empty($rankings[$leagueId]['factors'])): ?>
        <section class="fw-panel"><h3>Reputationsfaktoren · <?= $e($league['name']) ?></h3><?php
            $rows=[];
            $weights=$rankings[$leagueId]['weights']??[];
            foreach ($rankings[$leagueId]['factors'] as $key=>$value) {
                if (!isset(LeagueReputationService::FACTORS[$key])) continue;
                $rows[]=[$e(LeagueReputationService::FACTORS[$key]),$n($value,2),isset($weights[$key])?$n($weights[$key],1).' %':'—'];
            }
            $table(['Faktor','Wert','Gewichtung'],$rows);
        ?></section>
        <?php endif ?>
        <?php if ($section!=='leagues'||$leagueId): ?>
            <section class="fw-panel"><h3>Veröffentlichte Reputationsstände</h3><?php
            $rows=[];
            foreach ($data['history']['league']??[] as $id=>$values) {
                if (($leagueId && $leagueId!==(int)$id)||($country && FootballWorldService::country($leagues[$id])!==$country)||!$search($leagues[$id]['name'])) continue;
                foreach ($values as $year=>$value) $rows[]=[$leagueLink($leagues[$id]),$a($url('history',['cycle'=>$year,'liga'=>$id]),$seasons[$year]['name']),$n($value,2),
                    '<progress max="100" value="'.(float)$value.'" aria-label="Reputation"></progress>'];
            }
            $table(['Liga','Saison','Reputation','Skala 0–100'],$rows,true);
            ?></section>
        <?php endif ?>
        <?php if ($section==='history'): ?><section class="fw-panel"><h3>Archivierter Vereinsindex</h3><?php $table($clubHeaders,$clubRows,true); ?></section><?php endif ?>
    <?php elseif ($section==='nations'): ?>
        <section class="fw-panel"><h3>Länder nach Ligaqualität</h3><?php $table($nationHeaders,$nationRows,true); ?>
            <p class="fw-note">Der Länderindex gewichtet die dokumentierten Ligawertungen nach Spielklasse.</p>
            <p class="fw-more"><?= $a($dbUrl('nations',$country?['nation'=>$country]:[]),'Zur Nationenübersicht im RFD →') ?></p></section>
    <?php elseif ($section==='managers'): ?>
        <section class="fw-panel"><h3>Manager nach Karrierepunkten</h3><?php $table($managerHeaders,$managerRows,true); ?>
            <p class="fw-note">Die Rangliste verwendet die im bestehenden Managerprofil erfassten Karrierepunkte.</p></section>
    <?php elseif ($section==='points'): ?>
        <section class="fw-panel"><h3>Weltranglistenpunkte der Vereine</h3><?php
        $rows=[]; foreach ($data['clubPoints']??[] as $id=>$item) {
            if (!$search($clubs[$id]['team_name'])) continue;
            $rows[]=[$n($item['rank_num']),$clubLink($clubs[$id]),$n($item['points']),$n($item['rank_num_prev']?:null)];
        }
        $table(['Rang','Verein','Punkte','Vorheriger Rang'],$rows,true);
        ?><p class="fw-note">Die Fünfjahreswertung dient der Analyse. Die internationale Startplatzverteilung folgt den Regeln der Wettbewerbe.</p></section>
    <?php elseif ($section==='talent'): ?>
        <section class="fw-panel" id="fw-talent-analysis"><h3>Talent World · Einsatzzeiten und Ausbildungsarbeit</h3><?php
        $talent=$data['talentAnalysis']??[];$rows=[];
        foreach ($talent['nations']??[] as $nation=>$item) $rows[]=[$e($nation),$n($item['players']),$n($item['minutes'])];
        $table(['Nation','U21-Spieler mit Ligaeinsatz','U21-Ligaminuten'],$rows,true);
        ?><p class="fw-note">In die Altersgruppen fließt das Alter am Saisonstart ein.</p>
        <p class="fw-more"><?= $a($dbUrl('talents'),'Zum RFD-Talentzentrum →') ?></p></section>
    <?php elseif ($section==='my-rfi'): ?>
        <section class="fw-panel"><h3>Beobachtete Vereine und Ligen</h3><?php
        $rows=[];
        foreach ($data['indexWatch']??[] as $kind=>$entries) foreach ($entries as $entry) {
            if (!($entity=$entry['entity']??null)) continue;
            $rows[]=[$kind==='club'?'Verein':'Liga',$a($url($kind==='club'?'clubs':'leagues',[$kind==='club'?'club':'liga'=>$entity['id']]),$entity['name']),$e($entity['detail'])];
        }
        $table(['Typ','Analyse','Einordnung'],$rows);
        ?><p class="fw-more"><?= $a($dbUrl('my-rfd'),'Beobachtungen verwalten →') ?></p></section>
    <?php endif ?>
</section>
