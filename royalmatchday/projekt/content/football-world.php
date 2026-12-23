<?php
$e = [PublicWebsiteService::class,'escape'];
$n = static fn($value,$decimals=0)=>$value === null ? '—' : number_format((float)$value,$decimals,',','.');
$money = static fn($value)=>$value === null ? '—' : (abs($value)>=1e9 ? $n($value/1e9,2).' Mrd. €' : (abs($value)>=1e6 ? $n($value/1e6,2).' Mio. €' : $n($value).' €'));
$delta = static fn($value)=>$value === null ? '—' : ($value>0?'+':'').$n($value,2);
$a = static fn($href,$label)=>'<a href="'.$e($href).'">'.$e($label).'</a>';
$load = static function (string $folder, $filename) use ($root): string {
    $filename = basename(str_replace('\\','/',(string)$filename));
    return preg_match('/\.(?:png|jpe?g|gif|webp|svg|avif)$/iD',$filename) && is_file(BASE_FOLDER.'/uploads/'.$folder.'/'.$filename)
        ? $root.'uploads/'.$folder.'/'.rawurlencode($filename) : '';
};
$nameCell = static function ($href,$label,$folder,$file) use ($a,$e,$load): string {
    $image = $load($folder,$file);
    return '<span class="fw-name">'.($image ? '<img src="'.$e($image).'" alt="" width="24" height="24" loading="lazy">' : '').$a($href,$label).'</span>';
};
$competitionImage=static function(array $entry,string $folder='league') use ($load,$db,$root): string {
    if ($asset=$load($folder,$entry['logo']??'')) return $asset;
    if ($asset=ClubCenterService::competitionLogo($db,$entry['name'])) return $root.$asset;
    if ($folder==='league') {
        $key=TeamTitlesService::leagueAssetKey($entry['name']);
        foreach (['png','webp'] as $ext) {
            $path='img/league-awards-logos/'.$key.'.'.$ext;
            if ($key!=='' && is_file(BASE_FOLDER.'/'.$path)) return $root.$path;
        }
    }
    return '';
};
$param = static fn($key)=>FootballWorldService::param($request,$key);
$names = FootballWorldService::TABS;
$seasons = $data['cycles'] ?? [];
$leagues = $data['leagues'] ?? [];
$nations = $data['nations'] ?? [];
$clubs = $data['clubs'] ?? [];
$ranking = $data['ranking'] ?? [];
$country = $data['country'] ?? '';
$nation = $nations[$country] ?? null;
$leagueId = $data['leagueId'] ?? 0;
$league = $leagues[$leagueId] ?? null;
$clubId = $data['clubId'] ?? 0;
$club = $clubs[$clubId] ?? null;
$archive = $data['archive'] ?? false;
$snapshot = $data['snapshot'] ?? null;
$period = $snapshot ? ' zum Saisonabschluss' : ' (heute)';
$mode = $param('mode');
$query = $param('q');
$filter = $param('kind');
$page = max(1,(int)$param('p'));
$filters = array_filter(['nation'=>$country,'liga'=>$leagueId,'club'=>$clubId,'mode'=>$mode,'q'=>$query,'kind'=>$filter,'age'=>$param('age'),'position'=>$param('position'),'sort'=>$param('sort'),'layer'=>$param('layer'),'compare'=>$param('compare'),'with'=>$param('with'),
    'nationality'=>$param('nationality'),'age_min'=>$param('age_min'),'age_max'=>$param('age_max'),'value_min'=>$param('value_min'),'value_max'=>$param('value_max')],static fn($value)=>$value!=='' && $value!==0);
$noData = static function (string $message='Für diese Auswahl liegen keine veröffentlichten Daten vor.') use ($e): void {
    echo '<p class="fw-empty">'.$e($message).'</p>';
};
$cards = static function (array $values) use ($e): void {
    echo '<dl class="fw-kpis">';
    foreach ($values as $label=>$value) echo '<div><dt>'.$e($label).'</dt><dd>'.$e($value).'</dd></div>';
    echo '</dl>';
};
$table = static function (array $headers,array $rows,?string $tab=null) use ($e,$url,$filters,$page,$noData): void {
    if (!$rows) { $noData(); return; }
    $pages = $tab ? (int)ceil(count($rows)/20) : 1;
    $current = min($pages,$page);
    $slice = $tab ? array_slice($rows,($current-1)*20,20) : $rows;
    echo '<div class="fw-scroll" tabindex="0" role="region" aria-label="Datentabelle"><table><thead><tr>';
    foreach ($headers as $label) echo '<th scope="col">'.$e($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($slice as $row) {
        echo '<tr>';
        foreach ($row as $cell) echo '<td>'.$cell.'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    if ($pages>1) {
        echo '<nav class="fw-pagination" aria-label="Tabellenseiten">';
        if ($current>1) echo '<a href="'.$e($url($tab,['p'=>$current-1]+$filters)).'">← Zurück</a>';
        echo '<span>Seite '.$current.' von '.$pages.'</span>';
        if ($current<$pages) echo '<a href="'.$e($url($tab,['p'=>$current+1]+$filters)).'">Weiter →</a>';
        echo '</nav>';
    }
};
$competitionLabel=static function(string $name,?string $href=null,?string $logo=null) use ($competitionImage,$a,$e): string {
    $image=$competitionImage(['name'=>$name,'logo'=>$logo]);
    return '<span class="fw-name">'.($image?'<img src="'.$e($image).'" alt="" loading="lazy">':'').($href?$a($href,$name):$e($name)).'</span>';
};
$leagueLink=static fn($row)=>$competitionLabel($row['name'],$url('competitions',['liga'=>$row['id']]),$row['logo']??null);
$nationalityMark=static function($name) use ($root,$e): string {
    if (!$name) return '—';
    $flag=ClubCenterService::countryFlag($name);
    return '<span class="rfd-nationality">'.($flag?'<img src="'.$e($root.$flag).'" alt="" loading="lazy">':'').$e($name).'</span>';
};
$clubLink = static fn($row)=>$nameCell($url('clubs',['club'=>$row['team_id']]),$row['team_name'],'club',$row['team_picture']);
$nationLink = static function ($code) use ($nations,$a,$url,$e,$root): string {
    if (!isset($nations[$code])) return $e($code);
    $flag = preg_match('/^[A-Z]{2}(?:-[A-Z]{3})?$/D',(string)$code) ? strtolower($code) : '';
    $image = preg_match('/^[a-z]{2}(?:-[a-z]{3})?$/D',$flag) && is_file(BASE_FOLDER.'/img/fmpad-flags/'.$flag.'.svg')
        ? '<img src="'.$e($root.'img/fmpad-flags/'.$flag.'.svg').'" width="20" height="14" alt="" loading="lazy">' : '';
    return '<span class="fw-name">'.$image.$a($url('nations',['nation'=>$code]),$nations[$code]['name']).'</span>';
};
$matches = static fn($haystack)=>$query==='' || mb_stripos($haystack,$query)!==false;
$leagueRows = static function (array $ids) use ($leagues,$ranking,$leagueLink,$nationLink,$n,$delta,$e): array {
    $rows = [];
    foreach ($ids as $id) {
        $item = $leagues[$id];
        $score = $ranking[$id] ?? [];
        $rows[] = [$leagueLink($item),$nationLink(FootballWorldService::country($item)),$e($n($score['score'] ?? null,2)),
            $e($score['classification'] ?? '—'),$e($delta($score['delta'] ?? null))];
    }
    return $rows;
};
$series = static function (array $points) use ($seasons,$n,$table): void {
    if (count($points)>1) {
        $low = max(0,floor(min($points)-2));
        $high = min(100,ceil(max($points)+2));
        $line = [];
        foreach (array_values($points) as $index=>$score) {
            $line[] = [44+($index*435/(count($points)-1)),116-($score-$low)*96/($high-$low)];
        }
        echo '<svg class="fw-trend" viewBox="0 0 510 142" aria-hidden="true">';
        foreach ([20=>$high,68=>($high+$low)/2,116=>$low] as $y=>$label) {
            echo '<line x1="44" x2="479" y1="'.$y.'" y2="'.$y.'"/><text x="35" y="'.($y+4).'" text-anchor="end">'.$n($label,1).'</text>';
        }
        $coordinates = implode(' ',array_map(static fn($point)=>implode(',',$point),$line));
        echo '<polyline points="'.$coordinates.'"/>';
        foreach ($line as [$x,$y]) echo '<circle cx="'.$x.'" cy="'.$y.'" r="4"/>';
        echo '</svg>';
    }
    $rows = [];
    foreach ($points as $id=>$score) $rows[] = [PublicWebsiteService::escape($seasons[$id]['name']),PublicWebsiteService::escape($n($score,2)),
        '<progress max="100" value="'.(float)$score.'" aria-label="Reputation von 100"></progress>'];
    $table(['Saison','Reputation','Verlauf'], $rows);
};
$events = static function (array $entries) use ($noData,$e,$a,$url,$internal,$public): void {
    if (!$entries) { $noData(); return; }
    foreach ($entries as $event) {
        $params = $event['params'];
        $href = $event['type']==='match' ? $internal('public-results',$params) : $url($params['section'] ?? 'live',array_diff_key($params,['section'=>true]));
        if (isset($event['page'])) $href = $internal($event['page'],$event['params']);
        echo '<article class="fw-event"><span class="fw-tag">'.$e($event['label']).'</span><div><h3>'.$a($href,$event['title']).'</h3>';
        echo '<small>'.$e(['','Lokal','National','International','Historisch'][$event['level']]).'</small></div>';
        echo '<time datetime="'.$e(date(DATE_ATOM,$event['time'])).'">'.$e(date('d.m.Y · H:i',$event['time'])).'</time></article>';
    }
};
$transferRows = static function (array $list) use ($e,$money,$a,$url): array {
    return array_map(static fn($item)=>[!empty($item['player_id']) && $item['player_name']!==''
        ?$a($url('players',['player'=>$item['player_id']]),$item['player_name']):$e($item['player_name']),
        $e($item['seller']),$e($item['buyer']),
        $e($money($item['amount'])),$e(date('d.m.Y',(int)$item['datum']))],$list);
};
$transferHeaders = ['Spieler','Von','Zu','Erfasste Ablöse','Datum'];
$choice = static function (string $field, string $value, string $all, array $options) use ($e): void {
    echo '<select name="'.$e($field).'"><option value="">'.$e($all).'</option>';
    foreach ($options as $id=>$name) echo '<option value="'.$e($id).'"'.($value===(string)$id?' selected':'').'>'.$e($name).'</option>';
    echo '</select>';
};
$rfiSave = static function ($kind,$fields,$label='In Mein RFD speichern',$operation='save') use ($data,$internal,$e): void {
    if (empty($data['rfiToken'])) return;
    ?><form class="rfi-save" method="post" action="<?= $e($internal(FootballPortalRoutes::DATABASE,['action'=>'rfi-personal','section'=>'my-rfd'])) ?>">
        <input type="hidden" name="csrf" value="<?= $e($data['rfiToken']) ?>">
        <input type="hidden" name="kind" value="<?= $e($kind) ?>"><input type="hidden" name="operation" value="<?= $e($operation) ?>">
        <?php foreach ($fields as $key=>$value): ?><input type="hidden" name="<?= $e($key) ?>" value="<?= $e($value) ?>"><?php endforeach ?>
        <button type="submit"><?= $e($label) ?></button>
    </form><?php
};
$nationSelect = static function (string $field, string $value, string $all) use ($e,$nations): void {
    echo '<select name="'.$e($field).'"><option value="">'.$e($all).'</option>';
    foreach ($nations as $code=>$entry) echo '<option value="'.$e($code).'"'.($value===$code?' selected':'').'>'.$e($entry['name']).'</option>';
    echo '</select>';
};
?>
<link rel="stylesheet" href="<?= $e($root.'css/football-world.css?v=7') ?>">
<section class="fw rfi rfd" aria-label="Royal Football Database">
    <header class="fw-hero">
        <div class="rfi-brand"><span class="rfd-mark" aria-hidden="true">RFD</span>
            <div><h1>Royal Football Database</h1>
            <p>Spieler, Vereine und Geschichte der RMD-Fußballwelt</p></div>
        </div>
        <dl class="fw-meta">
            <div><dt>Saison</dt><dd><?= $e($data['cycle']['name'] ?? 'Keine Saison verfügbar') ?></dd></div>
            <div><dt><?= $archive?'Saisonabschluss':'Spielweltdatum' ?></dt><dd><?php
                $worldDate = $archive ? (int)($data['cycle']['completed_at'] ?? 0) : (int)getNowAsTimestamp();
                echo $e($worldDate ? date('d.m.Y',$worldDate) : '—');
            ?></dd></div>
            <div><dt>Letzter erfasster Stand</dt><dd><?= $e(empty($data['lastUpdate'])?'—':date('d.m.Y · H:i',$data['lastUpdate'])) ?></dd></div>
        </dl>
    </header>
    <nav class="fw-tabs" aria-label="RFD-Navigation">
        <?php
        $primary=['overview'=>'Übersicht','players'=>'Spieler','clubs'=>'Vereine','competitions'=>'Wettbewerbe',
            'nations'=>'Nationen','markets'=>'Transfers','market-values'=>'Marktwerte','statistics'=>'Statistiken',
            'managers'=>'Manager','history'=>'Saisonarchiv','titles'=>'Titel & Erfolge','records'=>'Rekorde','talents'=>'Talente','compare'=>'Vergleiche','my-rfd'=>'Mein RFD'];
        $activeSection=isset($primary[$requestedSection])?$requestedSection:$section;
        $groups=['overview'=>[],'players'=>['players','talents','compare'],'clubs'=>[],'competitions'=>['competitions','nations'],
            'markets'=>[],'market-values'=>[],'statistics'=>['statistics','records'],'history'=>['history','titles'],'more'=>['managers','my-rfd']];
        foreach ($groups as $tab=>$children):
            $label=$primary[$tab]??'Mehr';
            $children=array_filter($children,static fn($child)=>!$public||!in_array($child,['compare','my-rfd'],true));
            if ($children): ?>
                <details class="rfd-nav-group" <?= in_array($activeSection,$children,true)?'data-active="true"':'' ?>>
                    <summary><?= $e($label) ?></summary>
                    <div><?php foreach ($children as $child):
                        $target=in_array($child,['history','titles'],true)?$url($child,['cycle'=>$data['latestReview']??0]):$url($child);
                    ?><a <?= $activeSection===$child?'aria-current="page"':'' ?> href="<?= $e($target) ?>"><?= $e($primary[$child]) ?></a><?php endforeach ?></div>
                </details>
            <?php else: ?><a <?= $activeSection===$tab?'aria-current="page"':'' ?> href="<?= $e($url($tab)) ?>"><?= $e($label) ?></a>
            <?php endif; endforeach ?>
    </nav>
    <form class="rfi-search fw-panel rfd-search" method="get" action="<?= $e($root) ?>">
        <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="search">
        <label for="rfi-query">RFD-Suche</label>
        <input id="rfi-query" type="search" name="q" minlength="2" maxlength="100" required
            value="<?= $e($section==='rfi-search'?$query:'') ?>" placeholder="Spieler, Verein, Manager oder Liga">
        <button type="submit">Suchen</button>
        <?= $a($internal(FootballPortalRoutes::INDEX),'Zum Royal Football Index →') ?>
    </form>
    <?php if (!$data): $noData('Die Royal Football Database ist gerade nicht verfügbar.'); else: ?>
    <?php if ($section==='heritage' || ($section==='records' && $requestedSection!=='statistics')): ?>
    <nav class="fw-switch fw-section-nav" aria-label="Football Heritage">
        <?php foreach ([''=>'Übersicht','legends'=>'Legends','dynasties'=>'Dynasties','milestones'=>'Milestones','records'=>'Records'] as $key=>$label):
            $active = $section==='records' ? $key==='records' : $key===$mode;
        ?><a <?= $active?'aria-current="page"':'' ?> href="<?= $e($key==='records'?$url('records'):$url('heritage',$key?['mode'=>$key]:[])) ?>"><?= $e($label) ?></a><?php endforeach ?>
    </nav><?php endif ?>
    <div class="fw-heading"><?php if ($section!=='overview'): ?><h2><?= $e(($section==='nations'?$nation['name'] ?? null:null) ?? ($section==='competitions'?$league['name'] ?? null:null) ?? ($section==='clubs'?$club['team_name'] ?? null:null) ?? $primary[$activeSection] ?? $names[$section]) ?></h2><?php endif ?>
    <?php if ($seasons && !in_array($section,['players','managers','rfi-search','compare','my-rfi'],true)): ?>
        <form class="fw-filters fw-season-filter" action="<?= $e($root) ?>" method="get">
            <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="<?= $e($requestedSection?:$section) ?>">
            <?php foreach ($filters as $key=>$value): ?><input type="hidden" name="<?= $e($key) ?>" value="<?= $e($value) ?>"><?php endforeach ?>
            <label>Saison <select name="cycle">
            <?php foreach ($seasons as $id=>$season): ?><option value="<?= (int)$id ?>"<?= $cycle===$id?' selected':'' ?>><?= $e($season['name']) ?></option><?php endforeach ?>
            </select></label><button type="submit">Anzeigen</button>
        </form>
    <?php endif ?>
    </div>

    <?php if ($section==='overview'):
        require BASE_FOLDER.'/content/royal-football-database-dashboard.php';
    elseif (!$public && in_array($section,['compare','my-rfi'],true)):
        require BASE_FOLDER.'/content/'.($section==='compare'?'rfi-comparison.php':'rfi-personal.php');
    elseif (in_array($section,['players','managers','rfi-search'],true)):
        require BASE_FOLDER.'/content/rfi-profiles.php';
    elseif ($section==='nations' && !$nation && isset($data['configuredNations'][$param('nation')])):
        ?><section class="fw-panel"><h3><?= $e($data['configuredNations'][$param('nation')]) ?></h3><?php $noData('Für diese konfigurierte Nation sind noch keine aktiven Wettbewerbsdaten verfügbar.'); ?><p class="fw-more"><?= $a($url('nations'),'Zur Nationenübersicht →') ?></p></section>
    <?php elseif ($section==='nations' && $nation):
        $cards(['Ligen'=>$n(count($nation['leagues'])),('Vereine'.$period)=>$n($nation['clubs']),('Spieler'.$period)=>$n($nation['players']),
            ('Kaderwert'.$period)=>$money($nation['value']),('Stadionplätze'.$period)=>$n($nation['capacity'] ?: null)]); ?>
        <section class="fw-panel"><h3>Ligen</h3><?php $rows=[];
            foreach ($nation['leagues'] as $id) if (isset($leagues[$id])) $rows[]=[$leagueLink($leagues[$id]),$n($leagues[$id]['league_level']),$n($leagues[$id]['clubs'])];
            $table(['Liga','Spielklasse','Vereine'],$rows); ?>
            <p class="fw-more"><?= $a($internal(FootballPortalRoutes::INDEX,['section'=>'nations','nation'=>$country]),'RFI-Länderindex →') ?></p></section>
        <section class="fw-panel"><h3><?= $public?'Spieler nach Marktwert':'Spieler nach Stärke' ?></h3><?php
            $rows=array_map(static fn($p)=>[$e($p['name']),$clubLink($clubs[$p['verein_id']]),$e($money($p['marktwert']))],array_slice($data['players'],0,12));
            $table(['Spieler','Verein','Marktwert'],$rows);
        ?></section>
    <?php elseif ($section==='competitions' && $league):
        require BASE_FOLDER.'/content/rfd-league-profile.php';
    elseif ($section==='clubs' && $club):
        require BASE_FOLDER.'/content/rfd-club-profile.php';
    elseif ($section==='community-events'):
        require BASE_FOLDER.'/content/football-world-community.php';
    elseif (in_array($section,['nations','competitions','clubs','markets','rankings','live'],true)): ?>
        <?php if ($section==='nations'): require BASE_FOLDER.'/content/football-world-atlas.php'; endif ?>
        <?php
        $subtabs = $section==='rankings' ? ['market-values'=>'Marktwerte','players'=>'Spieler','talents'=>'Talente'] : [];
        if ($subtabs && !isset($subtabs[$mode])) $mode='market-values';
        $categories = $section==='live' ? [''=>'Alle Ereignisse','match'=>'Spiele','transfer'=>'Transfers','title'=>'Titel','award'=>'Awards','reputation'=>'Reputation'] : [];
        ?>
        <?php if ($subtabs): ?><nav class="fw-switch" aria-label="Marktwert-Ranglisten">
            <?php foreach ($subtabs as $key=>$label): ?><a <?= $mode===$key?'aria-current="true"':'' ?> href="<?= $e($url('rankings',['mode'=>$key])) ?>"><?= $e($label) ?></a><?php endforeach ?>
        </nav><?php endif ?>
        <form class="fw-panel fw-filters" action="<?= $e($root) ?>" method="get">
            <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="<?= $e($section) ?>">
            <input type="hidden" name="cycle" value="<?= $cycle ?>"><input type="hidden" name="mode" value="<?= $e($mode) ?>">
            <?php if ($section!=='nations' && $section!=='live' && !($section==='rankings' && in_array($mode,['nations','managers'],true))): ?>
                <label>Nation <?php $nationSelect('nation',$country,'Alle Nationen'); ?></label>
            <?php endif ?>
            <?php if ($categories): ?><label>Kategorie <select name="kind"><?php foreach ($categories as $key=>$label): ?>
                <option value="<?= $e($key) ?>"<?= $filter===$key?' selected':'' ?>><?= $e($label) ?></option><?php endforeach ?></select></label>
            <?php endif ?>
            <?php if ($section==='competitions'): ?><label>Art <select name="kind">
                <?php foreach ([''=>'Alle Wettbewerbe','league'=>'Liga','cup'=>'Pokal','intl'=>'International'] as $key=>$label): ?>
                <option value="<?= $e($key) ?>"<?= $filter===$key?' selected':'' ?>><?= $e($label) ?></option><?php endforeach ?>
            </select></label><?php endif ?>
            <label>Suche <input type="search" name="q" value="<?= $e($query) ?>" maxlength="100"></label>
            <button type="submit">Filtern</button><?= $a($url($section,$mode?['mode'=>$mode]:[]),'Zurücksetzen') ?>
        </form>
        <?php if ($section==='rankings' && $mode==='managers'): ?>
            <section class="fw-panel"><h3>Managerindex</h3><?php
                $rows=[];
                foreach (($data['managerIndex'] ?? []) as $index=>$manager) {
                    if (!$matches($manager['nick'])) continue;
                    $rows[] = [$index+1,$nameCell($internal('user',['id'=>$manager['id']]).'#mp-career',$manager['nick'],'user',$manager['picture']),
                        $n($manager['legacy_points']),$n($manager['matches_total']),$n($manager['titles_total'])];
                }
                $table(['Rang','Manager','Karrierepunkte','Spiele','Titel'],$rows,'rankings');
            ?><p class="fw-note">Die Rangliste verwendet die Karrierepunkte aus der Managerkarriere. Historische Ranglistenstände erscheinen, sobald sie archiviert sind.</p></section>
        <?php elseif ($section==='rankings' && $mode==='market-values'): ?>
            <section class="fw-panel"><h3>Spieler nach Marktwert</h3><?php
                $rows=[];
                foreach ($data['players'] as $entry) $rows[]=[
                    $nameCell($url('players',['player'=>$entry['id']]),$entry['name'],'player',$entry['picture']),
                    $clubLink($clubs[$entry['verein_id']]),$n($entry['age']),$money($entry['marktwert'])];
                $table(['Spieler','Verein','Alter','Marktwert'],$rows,'rankings');
            ?></section>
        <?php elseif ($section==='rankings' && $mode==='power'): ?>
            <section class="fw-panel"><h3>RMD Club Power Index</h3><?php
                $rows = [];
                foreach ($data['power'] as $index=>$item) {
                    if (($country && $country!==FootballWorldService::country($leagues[$item['league_id']])) || !$matches($item['team_name'])) continue;
                    $previous = $data['previousPower'][$item['team_id']] ?? null;
                    $row = [$index+1,$clubLink($item),$e($n($item['score'],2)),$e($n($item['matches']))];
                    if (isset($data['previousPowerName'])) {
                        $row[] = $previous?$n($previous['rank']):'—';
                        $row[] = $previous?$delta($item['score']-$previous['score']):'—';
                    }
                    foreach ($item['factors'] as $value) $row[] = $e($n($value,1));
                    $rows[] = $row;
                }
                $headers = ['Rang','Verein','Index','Ligaspiele'];
                if (isset($data['previousPowerName'])) array_push($headers,'Rang · '.$data['previousPowerName'],'Indexänderung');
                $table([...$headers,'Ergebnisse · 30 %','Kader · 25 %',
                    'International · 20 %','Form · 15 %','Konstanz · 10 %'],$rows,'rankings');
            ?>
                <p class="fw-note">Die Faktoren liegen auf einer Skala von 0 bis 100. Ergebnisse und internationale Leistung verwenden Punkte pro Spiel. Die Kaderqualität nutzt den durchschnittlichen Spielermarktwert im Vergleich zum höchstbewerteten Kader. Die Form beruht auf den letzten fünf Ligaspielen, Konstanz auf dem Saisonpunkteschnitt mit Abzug für schwankende Ergebnisse.</p>
                <p class="fw-note">Bei fehlendem Kaderwert oder ohne dokumentierten internationalen Einsatz des Vereins werden die verfügbaren Gewichte anteilig umgerechnet.</p>
            </section>
        <?php elseif ($section==='nations' || ($section==='rankings' && $mode==='nations')): ?>
            <section class="fw-panel"><h3>Nationale Fußballwelt</h3><?php
            $rows=[];
            foreach ($nations as $code=>$item) {
                if (!$matches($item['name'])) continue;
                $rows[] = [$nationLink($code),$e($n(count($item['leagues']))),$e($n($item['clubs'])),$e($money($item['value']))];
            }
            $table(['Nation','Ligen','Vereine'.$period,'Kaderwert'.$period],$rows,$section);
            ?><p class="fw-more"><?= $a($internal(FootballPortalRoutes::INDEX,['section'=>'nations']),'Zum RFI-Länderindex →') ?></p></section>
            <section class="fw-panel"><h3>Nationen vergleichen</h3>
                <form class="fw-filters" action="<?= $e($root) ?>" method="get">
                    <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="nations">
                    <input type="hidden" name="cycle" value="<?= $cycle ?>">
                    <label>Nation A <?php $nationSelect('compare',$param('compare'),'Auswählen'); ?></label>
                    <label>Nation B <?php $nationSelect('kind',$filter,'Auswählen'); ?></label><button type="submit">Vergleichen</button>
                </form>
                <?php
                $first = $nations[$param('compare')] ?? null; $second = $nations[$filter] ?? null;
                if ($first && $second) $table(['Kennzahl',$first['name'],$second['name']],[
                    ['Vereine (heute)',$e($n($first['clubs'])),$e($n($second['clubs']))],
                    ['Kaderwert (heute)',$e($money($first['value'])),$e($money($second['value']))],
                ]); ?>
            </section>
        <?php elseif ($section==='competitions' || ($section==='rankings' && $mode==='leagues')):
            $items = $section==='rankings' ? array_intersect_key(array_replace($ranking,$leagues),$ranking) : $leagues;
            $items = array_filter($items,static fn($item)=>(!$country || FootballWorldService::country($item)===$country) && $matches($item['name']));
            if (!in_array($filter,['cup','intl'],true)): ?><section class="fw-panel"><h3>Wettbewerbe entdecken</h3><?php
            $grouped=[];
            foreach ($items as $item) $grouped[FootballWorldService::country($item)][]=$item;
            foreach ($grouped as &$entries) usort($entries,static fn($a,$b)=>[(int)$a['league_level'],$a['name']]<=>[(int)$b['league_level'],$b['name']]);
            unset($entries);
            foreach ($grouped as $code=>$entries): ?>
                <div class="rfd-competition-group"><h4><?= $nationLink($code) ?></h4><div class="rfd-competition-grid">
                <?php foreach ($entries as $item): ?><a href="<?= $e($url('competitions',['liga'=>$item['id']])) ?>">
                    <?php if ($logo=$competitionImage($item)): ?><img src="<?= $e($logo) ?>" alt=""><?php else: ?><span class="rfd-competition-placeholder" aria-hidden="true"><?= $e(mb_substr($item['name'],0,2)) ?></span><?php endif ?>
                    <strong><?= $e($item['name']) ?></strong><small><?= $n($item['clubs']) ?> Vereine</small>
                </a><?php endforeach ?></div></div>
            <?php endforeach; if (!$grouped) $noData(); ?></section><?php endif ?>
            <?php if ($section==='competitions' && $filter!=='league'): ?>
            <section class="fw-panel" id="international"><h3>Pokalwettbewerbe</h3><?php
            $cupItems=array_column($data['cups']??[],null,'name');
            $registered=array_column($data['registeredCompetitions']??[],null,'name');
            if (!$archive) foreach ($registered as $name=>$item) {
                if (!isset($cupItems[$name])) $cupItems[$name]=['id'=>$item['id'],'name'=>$name,'type'=>'International','countries'=>[],'fixtures'=>0];
            }
            $visible=[];
            foreach ($cupItems as $cup) {
                if ($country && !in_array($country,$cup['countries'],true)) continue;
                if (!$matches($cup['name']) || ($filter==='intl' && $cup['type']!=='International') || ($filter==='cup' && $cup['type']!=='Pokal')) continue;
                $visible[]=$cup;
            }
            ?><div class="rfd-competition-group"><div class="rfd-competition-grid"><?php foreach ($visible as $cup):
                $image=$competitionImage(['name'=>$cup['name'],'logo'=>$registered[$cup['name']]['logo']??''],'cup');
                $href=$cup['id']?$internal('public-results',['wettbewerb'=>$cup['id'],'saison'=>$cycle]):$internal('public-results',['saison'=>$cycle]);
            ?><a href="<?= $e($href) ?>"><?php if ($image): ?><img src="<?= $e($image) ?>" alt=""><?php else: ?><span class="rfd-competition-placeholder" aria-hidden="true"><?= $e(mb_substr($cup['name'],0,2)) ?></span><?php endif ?>
                <strong><?= $e($cup['name']) ?></strong><small><?= $e($cup['type']) ?> · <?= $n($cup['fixtures']) ?> Spiele</small></a><?php endforeach ?></div></div>
                <?php if (!$visible) $noData(); ?></section><?php endif ?>

        <?php elseif ($section==='clubs' || ($section==='rankings' && $mode==='clubs')):
            $items = $section==='rankings' ? array_intersect_key(array_replace($data['clubPoints'],$clubs),$data['clubPoints']) : $clubs;
            $rows=[];
            foreach ($items as $item) {
                $itemNation = FootballWorldService::country($leagues[$item['league_id']]);
                if (($country && $country!==$itemNation) || !$matches($item['team_name'])) continue;
                $rows[]=[$clubLink($item),$nationLink($itemNation),$leagueLink($leagues[$item['league_id']]),
                    $n($item['squad_players']),$n($item['table_rank']),$e($money($item['squad_marketvalue']))];
            }
            ?><section class="fw-panel"><h3>Vereinsübersicht</h3><?php $table(['Verein','Nation','Liga','Kadergröße','Tabellenplatz','Kaderwert'.$period],$rows,$section); ?></section>

        <?php elseif ($section==='rankings'):
            $rows=[];
            foreach ($data['players'] as $item) {
                if (!$matches($item['name'])) continue;
                $row=[$e($item['name']),$clubLink($clubs[$item['verein_id']]),$e($n($item['age']))];
                if (!$public) $row[]=$e($n($item['w_staerke']));
                $rows[] = [...$row,$e($money($item['marktwert']))];
            }
            ?><section class="fw-panel"><h3><?= $e($subtabs[$mode]) ?></h3>
            <?php $table($public?['Spieler','Verein','Alter','Marktwert']:['Spieler','Verein','Alter','Stärke','Marktwert'],$rows,$section); ?>
            <?php if (!$archive && $mode==='talents'): ?><p class="fw-note">Aktive Kaderspieler von 15 bis 21 Jahren, sortiert nach <?= $public?'Marktwert':'Stärke' ?>.</p><?php endif ?></section>

        <?php elseif ($section==='markets'):
            $flows=[]; $total=0; $sales=0; $spend=0;
            foreach ($data['transferFlows'] as $flow) {
                if ($country && !in_array($country,[$flow['from'],$flow['to']],true)) continue;
                $total += $flow['transfers'];
                if (!$country || $flow['from']===$country) $sales += $flow['amount'];
                if (!$country || $flow['to']===$country) $spend += $flow['amount'];
                if ($flow['from']!==$flow['to']) $flows[]=[$nationLink($flow['from']),$nationLink($flow['to']),$e($n($flow['transfers'])),$e($money($flow['amount']))];
            }
            $cards(['Transfers'=>$n($total)]+($public?[]:['Erfasste Einnahmen'=>$money($sales),'Erfasste Ausgaben'=>$money($spend),'Transferbilanz'=>$money($sales-$spend)]));
            ?><p class="fw-note">Vollzogene, öffentlich sichtbare Transfers der ausgewählten Saison. <?= $snapshot?'Länderzuordnung anhand der archivierten Ligazugehörigkeit.':'Länderzuordnung nach aktueller Ligazugehörigkeit.' ?>
            <?= $public?'':'Beträge laut erfasster Transferablöse.' ?></p>
            <section class="fw-panel"><h3>Internationale Transferströme</h3><?php $table($public?['Herkunft','Ziel','Transfers']:['Herkunft','Ziel','Transfers','Volumen'],
                $public?array_map(static fn($row)=>array_slice($row,0,3),$flows):$flows,$section); ?></section>
            <section class="fw-panel"><h3>Football Economy · Führende Kaderwerte</h3><?php
                $leaders = array_filter($clubs,static fn($club)=>!$country || FootballWorldService::country($leagues[$club['league_id']])===$country);
                uasort($leaders,static fn($a,$b)=>$b['squad_marketvalue']<=>$a['squad_marketvalue'] ?: strcmp($a['team_name'],$b['team_name']));
                $table(['Verein','Wettbewerb','Kaderwert'.$period],array_map(static fn($club)=>[
                    $clubLink($club),$leagueLink($leagues[$club['league_id']]),$e($money($club['squad_marketvalue'])),
                ],array_slice($leaders,0,10)));
            ?></section>
            <section class="fw-panel"><h3><?= $public?'Letzte Transfers':'Größte Transfers' ?></h3><?php
            $rows = $transferRows(array_filter($data['transferLeaders'],static fn($item)=>$matches($item['player_name'].' '.$item['buyer'].' '.$item['seller'])));
            $table($public?['Spieler','Von','Zu','Datum']:$transferHeaders,$public?array_map(static fn($row)=>[$row[0],$row[1],$row[2],$row[4]],$rows):$rows); ?></section>

        <?php else: ?>
            <section class="fw-panel"><h3>Aktuelles Weltgeschehen</h3><div id="fw-live-feed"><?php if ($filter==='' || $filter==='match') require BASE_FOLDER.'/content/football-world-schedule.php'; ?><?php
                $events(array_values(array_filter($data['events'],static fn($item)=>(!$filter || $filter===$item['type']) && $matches($item['title']))));
            ?></div><?php if (!$archive): ?><script src="<?= $e($root.'js/football-world-live.js?v=1') ?>" defer></script><?php endif ?><p class="fw-more"><?= $a($url('live',$filters),'Ereignisse aktualisieren ↻') ?></p>
            <?php if (!$public): ?><p class="fw-more"><?= $a($internal('media-center'),'Zum Medienzentrum →').' · '.$a($internal(FootballPortalRoutes::DATABASE,['section'=>'live','fmpad-tv'=>1]),'fmTV öffnen →') ?></p><?php endif ?>
            </section>
        <?php endif ?>
        <?php if ($section==='competitions' || $section==='clubs'):
            $isClub = $section==='clubs';
            $options = $isClub ? array_column($clubs,'team_name','team_id') : array_column($leagues,'name','id');
            $firstId = (int)$param('compare');
            $secondId = (int)$param('with');
            ?>
            <section class="fw-panel"><h3><?= $isClub?'Vereine':'Ligen' ?> vergleichen</h3>
            <form class="fw-filters" action="<?= $e($root) ?>" method="get">
                <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="<?= $e($section) ?>">
                <input type="hidden" name="cycle" value="<?= $cycle ?>">
                <label>Erste Auswahl <?php $choice('compare',$param('compare'),'Auswählen',$options); ?></label>
                <label>Zweite Auswahl <?php $choice('with',$param('with'),'Auswählen',$options); ?></label>
                <button type="submit">Vergleichen</button>
            </form>
            <?php if (isset($options[$firstId],$options[$secondId])):
                $first = $isClub ? $clubs[$firstId] : $leagues[$firstId];
                $second = $isClub ? $clubs[$secondId] : $leagues[$secondId];
                $rows = $isClub ? [
                    ['Kaderwert (heute)',$money($first['squad_marketvalue']),$money($second['squad_marketvalue'])],
                    ['Spieler (heute)',$n($first['squad_players']),$n($second['squad_players'])],
                    ['Weltranglistenpunkte (gesamt)',$n($data['clubPoints'][$firstId]['points'] ?? null),$n($data['clubPoints'][$secondId]['points'] ?? null)],
                ] : [
                    ['Ligareputation',$n($ranking[$firstId]['score'] ?? null,2),$n($ranking[$secondId]['score'] ?? null,2)],
                    ['Veränderung',$delta($ranking[$firstId]['delta'] ?? null),$delta($ranking[$secondId]['delta'] ?? null)],
                    ['Vereine (heute)',$n($first['clubs']),$n($second['clubs'])],
                ];
                $table(['Kennzahl',$options[$firstId],$options[$secondId]],$rows);
            endif; ?>
            </section>
        <?php endif ?>

    <?php elseif ($section==='heritage'):
        require BASE_FOLDER.'/content/football-world-heritage.php';
    elseif ($section==='observatory'):
        require BASE_FOLDER.'/content/football-world-hub.php';
    elseif ($section==='records'):
        require BASE_FOLDER.'/content/football-world-records.php';
    elseif ($section==='history' && $requestedSection==='titles'):
        ?><section class="fw-panel"><h3>Meister und Pokalsieger</h3><?php
            $rows=array_map(static fn($title)=>[$leagueLink($title['league']),$clubLink($title['club'])],$data['titles']??[]);
            foreach ($data['cupWinners']??[] as $name=>$winner) $rows[]=[$e($name),$e($winner)];
            $table(['Wettbewerb','Sieger'],$rows);
        ?><p class="fw-more"><?= $a($url('history'),'Zum Saisonarchiv →') ?> · <?= $a($internal('halloffame'),'Zu den Auszeichnungen →') ?></p></section><?php
    elseif ($section==='history'):
        if (!$archive): $noData('Wähle eine abgeschlossene Saison für die Saisonchronik.');
        else:
            $cards(['Abgeschlossene Spiele'=>$n($data['completedMatches']),'Erfasste Transfers'=>$n(array_sum(array_column($data['transferFlows'],'transfers'))),
                'Archivierte Ligawertungen'=>$n(count($ranking))]+($snapshot?['Archivierte Vereine'=>$n(count($clubs)),
                'Kaderwert am Saisonende'=>$money(array_sum(array_column($clubs,'squad_marketvalue')))]:[]));
            $broadcast = $data['broadcast'] ?? [];
            ?>
            <nav class="fw-switch fw-section-nav" aria-label="Saisonarchiv">
                <a href="#fw-season-compare">Saisonvergleich</a>
                <a href="#fw-season-competitions">Wettbewerbe</a>
                <?php if ($snapshot && isset($clubs[$data['viewerClub'] ?? 0])): ?><a href="#fw-season-my-club">Mein Verein</a><?php endif ?>
                <?php if (!$public): ?><a href="#fw-season-moves">Auf- und Abstiege</a><?php endif ?>
                <a href="#fw-season-players">Spieler</a>
                <a href="#fw-season-transfers">Transfers</a>
                <a href="#fw-season-awards">Auszeichnungen</a>
                <a href="#fw-season-timeline">Saisonereignisse</a>
            </nav>
            <?php if (!empty($broadcast['article']) || (!$public && !empty($broadcast['show']))): ?>
            <section class="fw-panel"><h3>Saisonrückblick</h3><div class="fw-links">
                <?php if (!empty($broadcast['article'])) echo $a($internal('media-center',['section'=>'articles','article'=>$broadcast['article']]),'Bericht im Medienzentrum →'); ?>
                <?php if (!$public && !empty($broadcast['show'])) echo $a($url('history',['fmtv'=>$broadcast['show']]),'Rückblick im fmTV →'); ?>
            </div></section>
            <?php endif ?>
            <section class="fw-panel" id="fw-season-compare"><h3>Saisonvergleich</h3>
                <form class="fw-filters" action="<?= $e($root) ?>" method="get">
                    <input type="hidden" name="page" value="<?= $e($route) ?>"><input type="hidden" name="section" value="history">
                    <input type="hidden" name="cycle" value="<?= $cycle ?>">
                    <label>Vergleichssaison <select name="compare" required><option value="">Auswählen</option>
                    <?php foreach ($seasons as $id=>$season): if ($id===$cycle || !in_array($season['status'],['completed','finished'],true)) continue; ?>
                    <option value="<?= (int)$id ?>"<?= (int)$param('compare')===$id?' selected':'' ?>><?= $e($season['name']) ?></option>
                    <?php endforeach ?>
                    </select></label><button type="submit">Vergleichen</button>
                </form>
                <?php if ($comparison=$data['comparison'] ?? null) $table(['Kennzahl',$data['cycle']['name'],$comparison['name']],[
                    ['Abgeschlossene Spiele',$n($data['completedMatches']),$n($comparison['matches'])],
                    ['Archivierte Ligawertungen',$n(count($ranking)),$n($comparison['ratings'])],
                    ['Archivierte Vereine',$n($snapshot?count($clubs):null),$n($comparison['clubs'])],
                    ['Kaderwerte am Saisonende',$money($snapshot?array_sum(array_column($clubs,'squad_marketvalue')):null),$money($comparison['market_value'])],
                    ['Erfasste Transfers',$n(array_sum(array_column($data['transferFlows'],'transfers'))),$n($comparison['transfers'])],
                ]); ?>
            </section>
            <div class="fw-grid"><section class="fw-panel" id="fw-season-competitions"><h3>Meister und Pokalsieger</h3><?php
                $rows=array_map(static fn($title)=>[$leagueLink($title['league']),$clubLink($title['club'])],$data['titles']);
                foreach ($data['cupWinners'] as $name=>$winner) $rows[]=[$e($name),$e($winner)];
                $table(['Wettbewerb','Sieger'],$rows);
            ?></section><section class="fw-panel"><h3>Archivierte Ligareputation</h3><?php
                $table(['Liga','Nation','Reputation','Klasse','Entw.'],$leagueRows(array_keys($ranking)),'history');
            ?></section></div>
            <?php if (!$public) require BASE_FOLDER.'/content/rfi-league-moves.php'; ?>
            <?php if ($snapshot): ?><section class="fw-panel"><h3>Archivierte Abschlusstabellen</h3><?php
                foreach ($leagues as $archivedLeague) {
                    $rows=[];
                    foreach ($clubs as $team) {
                        if ((int)$team['league_id']!==(int)$archivedLeague['id']) continue;
                        $rows[]=[$n($team['table_rank']),$clubLink($team),$n($team['points']),$n($team['goals_for']).':'.$n($team['goals_against'])];
                    }
                    if (!$rows) continue;
                    echo '<details class="rfi-table-group"><summary>'.$e($archivedLeague['name']).'</summary>';
                    $table(['Platz','Verein','Punkte','Tore'],$rows);
                    echo '</details>';
                }
            ?></section><?php endif ?>
            <?php if ($snapshot && ($reviewClub = $clubs[$data['viewerClub'] ?? 0] ?? null)): ?>
                <section class="fw-panel" id="fw-season-my-club"><h3>Mein Verein · <?= $e($reviewClub['team_name']) ?></h3>
                    <?php $cards(['Tabellenplatz'=>$n($reviewClub['table_rank']),'Punkte'=>$n($reviewClub['points']),
                        'Tore'=>$n($reviewClub['goals_for']),'Gegentore'=>$n($reviewClub['goals_against']),
                        'Kaderwert am Saisonende'=>$money($reviewClub['squad_marketvalue'])]); ?>
                </section>
            <?php endif ?>
            <div class="fw-grid">
                <section class="fw-panel" id="fw-season-players"><h3>Spielerbestmarken der Saison</h3><?php
                    $rows=[];
                    foreach ($data['seasonLeaders'] as $leader) $rows[]=[
                        $e($leader['label']),$nameCell($internal('player',['id'=>$leader['player_id'],'tab'=>'statistics',
                            'stats_detail'=>1,'stats_season'=>$leader['season_id']]),$leader['player_name'],'player',$leader['player_picture']),
                        $e($leader['club_name']),$n($leader['value'])];
                    $table(['Kategorie','Spieler','Verein','Wert'],$rows);
                ?><p class="fw-more"><?= $a($url('records'),'Saisonrekorde →') ?></p></section>
                <section class="fw-panel" id="fw-season-transfers"><h3>Transfers der Saison</h3><?php
                    $rows = $transferRows(array_slice($data['transferLeaders'],0,5));
                    $table($public?['Spieler','Von','Zu','Datum']:$transferHeaders,$public?
                        array_map(static fn($row)=>[$row[0],$row[1],$row[2],$row[4]],$rows):$rows);
                ?></section>
            </div>
            <section class="fw-panel" id="fw-season-awards"><h3>Veröffentlichte Awards</h3><?php
                $table(['Auszeichnung','Gewinner'],array_map(static fn($award)=>[
                    $a($internal('halloffame',['section'=>'detail','ceremony'=>$award['id'],'award'=>$award['code']]),$award['label']),$e($award['winner']),
                ],$data['awards']),'history');
            ?></section>
            <section class="fw-panel" id="fw-season-timeline"><h3>Saisonereignisse</h3><?php $events($data['events']);
                foreach ($data['editorialHistory']??[] as $entry): $meta=json_decode($entry['metadata_json'],true); ?>
                <article class="fw-event"><span class="fw-tag">Vereinschronik</span><div>
                    <h3><?= $e($entry['title']) ?></h3>
                    <p><?= $nameCell($url('clubs',['club'=>$entry['club_id']]),$entry['club_name'],'club',$entry['club_picture']) ?> · <?= $e($entry['description']) ?></p>
                    <small>Quelle · <?= $e($meta['source']??'') ?></small></div>
                    <time><?= $e(date('d.m.Y',(int)$entry['event_date'])) ?></time>
                </article><?php endforeach ?></section>
        <?php endif ?>
    <?php endif ?>
    <?php endif ?>
</section>
