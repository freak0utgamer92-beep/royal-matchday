<?php
require_once __DIR__.'/../includes/admin-match-overview.php';
$youth=$entity==='youthmatch';
$preferences=$acPrefs['matchViews'][$entity]??['view'=>'table','presets'=>[]];
$request=$_GET;
$selectedPreset=AdminMatchOverview::value($request,'preset');
if (isset($preferences['presets'][$selectedPreset])) {
    $request=$preferences['presets'][$selectedPreset]['query']+$request;
}
$overview=new AdminMatchOverview($db,$youth,$request,$preferences['view']);
if (isset($_GET['view']) && $preferences['view']!==$overview->view && !$admin['r_demo']) {
    $preferences['view']=$overview->view;
    $acPrefs['matchViews'][$entity]=$preferences;
    AdminCenterWorkspace::savePreferences($acId,$acPrefs);
}
if (!empty($_POST['match_view_action'])) {
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !AdminCenterWorkspace::actionConfirmed($acCsrf) || $admin['r_demo']) {
        http_response_code(403);
        echo '<p role="alert">Die Aktion konnte nicht bestätigt werden.</p>';
        return;
    }
    if ($_POST['match_view_action']==='save') {
        $name=AdminMatchOverview::value($_POST,'preset_name');
        if ($name!=='' && count($preferences['presets'])<30) {
            parse_str(ltrim($overview->url(),'?'),$stored);
            $preferences['presets'][bin2hex(random_bytes(6))]=['label'=>mb_substr($name,0,65),'query'=>$stored];
        } else {
            echo '<p role="alert">Bitte einen Namen eingeben. Bis zu 30 Filterkombinationen können gespeichert werden.</p>';
        }
    } elseif ($_POST['match_view_action']==='remove') {
        unset($preferences['presets'][AdminMatchOverview::value($_POST,'preset_id')]);
    }
    $acPrefs['matchViews'][$entity]=$preferences;
    AdminCenterWorkspace::savePreferences($acId,$acPrefs);
}
$deleteEnabled=empty($admin['r_demo']) && (string)$overviewConfig[0]->attributes()->delete==='true';
if ($deleteEnabled && $action==='delete') {
    if (($_POST['confirm_match_delete']??'')!=='1') {
        echo '<p role="alert">Bitte das Löschen der ausgewählten Begegnungen bestätigen.</p>';
    } else {
        $removed=AdminMatchOperations::deleteFriendlies($db,$youth,$_POST['del_id']??[]);
        echo '<p role="status">'.(int)$removed.' Begegnungen gelöscht.</p>';
    }
}
if (strlen($action) && !in_array($action,['save','delete'],true)
    && is_file(__DIR__.'/../actions/'.$action.'.inc.php')) {
    include __DIR__.'/../actions/'.$action.'.inc.php';
}
$total=$overview->total();
$pages=max(1,(int)ceil($total/$overview->limit));
$currentPage=min($pages,$overview->page);
$rows=$overview->rows($currentPage);
$counts=$overview->counts();
$labels=['season'=>'Saison','nation'=>'Nation','kind'=>'Wettbewerbsart','competition'=>'Wettbewerb / Liga',
    'matchday'=>'Spieltag','round'=>'Runde','state'=>'Spielstatus','club'=>'Verein','operation'=>'Wettbewerbsbetrieb',
    'home'=>'Heimverein','away'=>'Gastverein','referee'=>'Schiedsrichter','venue'=>'Stadion','report'=>'Spielbericht','ticker'=>'Liveticker'];
$permissions=static fn(string $route,string $target=''): bool=>AdminCenterWorkspace::canRoute($acCatalog,$admin,$route,$target);
$select=static function(string $key)use($overview,$labels): void {
    $options=$overview->options[$key]??[];
    $isClub=in_array($key,['club','home','away'],true);
    if (!$options && in_array($key,['referee','venue'],true)) return;
    $selected=$overview->filters[$key]??'';
    ?>
    <label class="rmd-match-field"><?= acEsc($labels[$key]) ?>
        <select name="<?= acEsc($key) ?>" data-match-field="<?= acEsc($key) ?>" <?= $isClub?'data-match-club':'' ?>>
            <option value="">Alle</option>
            <?php foreach ($options as $id=>$name):
                $logo=$isClub?ClubCenterService::asset('uploads/club',$overview->clubs[$id]['bild']??null):null; ?>
                <option value="<?= acEsc($id) ?>" <?= (string)$id===$selected?'selected':'' ?> <?= $logo?'data-logo="'.acEsc('../'.$logo).'"':'' ?>><?= acEsc($name) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <?php
};
$crest=static function(?string $file): string {
    $asset=ClubCenterService::asset('uploads/club',$file);
    return $asset?'<img class="rmd-match-logo" src="'.acEsc('../'.$asset).'" width="24" height="24" alt="" loading="lazy">':'';
};
$logo=static function(array $row)use($db): string {
    $path=ClubCenterService::asset('uploads/league',$row['competition_logo'])
        ??ClubCenterService::competitionLogo($db,$row['competition']);
    return $path?'<img class="rmd-match-logo" src="'.acEsc('../'.$path).'" width="24" height="24" alt="" loading="lazy">':'';
};
$actions=static function(array $row)use($overview,$youth,$admin,$overviewConfig,$permissions): void {
    $id=(int)$row['id'];
    $detail='../?page='.($youth?'youth-match':'match').'&id='.$id;
    ?>
    <div class="rmd-match-actions">
        <?php if (!$admin['r_demo'] && (string)$overviewConfig[0]->attributes()->edit==='true'): ?>
            <a href="<?= acEsc($overview->url(['show'=>'edit','id'=>$id])) ?>" aria-label="Spiel <?= $id ?> bearbeiten" title="Spiel bearbeiten"><i class="fa-solid fa-pen" aria-hidden="true"></i></a>
        <?php endif ?>
        <a href="<?= acEsc($detail) ?>" aria-label="Spiel <?= $id ?> öffnen" title="Spiel öffnen"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></a>
        <details><summary aria-label="Weitere Aktionen für Spiel <?= $id ?>">⋮</summary><div>
            <?php if ($row['report_present'] || $row['state']==='finished'): ?><a href="<?= acEsc($detail.'&tab=live#reportarea') ?>">Spielbericht öffnen</a><?php endif ?>
            <?php if ($row['ticker_present'] || $row['state']==='live'): ?><a href="<?= acEsc($detail.'&tab=live#live') ?>">Liveticker öffnen</a><?php endif ?>
            <?php if (!$youth && $row['state']==='finished'): ?><a href="<?= acEsc($detail.'&tab=analysis#analysis') ?>">Matchanalyse öffnen</a><?php endif ?>
            <?php if (!$youth && $permissions('manage-match-playerstatistics')): ?>
                <a href="?site=manage-match-playerstatistics&amp;match=<?= $id ?>">Spielerstatistik</a>
            <?php endif ?>
            <?php if (!$youth && $permissions('manage-match-reportitems')): ?>
                <a href="?site=manage-match-reportitems&amp;match=<?= $id ?>">Berichtsmeldungen</a>
            <?php endif ?>
            <?php if (!$youth && empty($admin['r_demo']) && in_array($row['state'],['planned','soon','error'],true) && $permissions('manage-match-complete')): ?>
                <a href="?site=manage-match-complete&amp;match=<?= $id ?>">Spiel manuell beenden</a>
            <?php endif ?>
            <?php if (!$youth && $permissions('match-engine-trace')): ?><a href="?site=match-engine-trace&amp;match_id=<?= $id ?>">Simulationsdetails</a><?php endif ?>
            <?php if ($row['simulation_error'] && empty($admin['r_demo'])): ?><p><?= acEsc($row['simulation_error']) ?></p><?php endif ?>
        </div></details>
    </div>
    <?php
};
$status=static fn(array $row): string=>'<span class="rmd-match-status status-'.acEsc($row['state']).'">'.acEsc(AdminMatchOverview::STATES[$row['state']]).'</span>';
$removals=['period'=>'all','from'=>null,'to'=>null];
$active=array_diff_key($overview->filters,['from'=>true,'to'=>true]);
if (in_array($active['period']??'', ['all','upcoming'],true)) unset($active['period']);
$bulk=static function()use($deleteEnabled,$rows): bool {
    foreach ($rows as $row) if ($deleteEnabled && AdminMatchOperations::canRemove($row)) return true;
    return false;
};
$hasBulk=$bulk();
?>
<link rel="stylesheet" href="css/admin-match-overview.css?v=1">
<script defer src="js/admin-match-overview.js?v=2"></script>
<section class="rmd-match-overview" data-match-overview>
    <div class="rmd-match-heading">
        <div><h1><?= $youth?'Jugend-Spielübersicht':'Spielübersicht' ?></h1><p>Spielverwaltung &amp; Spielplanung</p></div>
        <div class="rmd-match-buttons">
            <?php if (!$youth && $permissions('schedulegenerator')): ?><a class="btn btn-secondary" href="?site=schedulegenerator">Spielplan generieren</a><?php endif ?>
            <?php if (!$admin['r_demo'] && (string)$overviewConfig[0]->attributes()->add!=='false'): ?>
                <a class="btn btn-primary" href="<?= acEsc($overview->url(['show'=>'add'])) ?>">Spiel anlegen</a>
            <?php endif ?>
        </div>
    </div>
    <div class="rmd-match-heading">
        <?php if (!$youth): ?>
            <nav class="rmd-match-tabs" aria-label="Mannschaftsbereich">
                <?php foreach (['all','first','reserve'] as $area): ?>
                    <a href="<?= acEsc($overview->url(['area'=>$area])) ?>" <?= $area===$overview->area?'aria-current="page"':'' ?>><?= acEsc(AdminMatchOverview::AREAS[$area]) ?></a>
                <?php endforeach ?>
            </nav>
        <?php endif ?>
        <?php if ($permissions('manage',$youth?'match':'youthmatch')): ?>
            <a class="btn btn-secondary" href="?site=manage&amp;entity=<?= $youth?'match':'youthmatch' ?>"><?= $youth?'Zur Spielübersicht':'Zur Jugend-Spielübersicht' ?> →</a>
        <?php endif ?>
    </div>
    <nav class="rmd-match-kpis" aria-label="Kennzahlen für <?= acEsc(AdminMatchOverview::AREAS[$overview->area]) ?>">
        <?php foreach (['today'=>['Heute','calendar-days','today',null],'live'=>['Live','tower-broadcast','all','live'],
            'finished'=>['Abgeschlossen','circle-check','all','finished'],'pending'=>['Ausstehend','layer-group','all','pending'],
            'error'=>['Simulationsfehler','triangle-exclamation','all','error']] as $key=>[$label,$icon,$period,$state]): ?>
            <a href="<?= acEsc('?'.http_build_query(['site'=>'manage','entity'=>$entity,'area'=>$overview->area,'view'=>$overview->view,
                'period'=>$period,'state'=>$state,'limit'=>$overview->limit])) ?>">
                <i class="fa-solid fa-<?= $icon ?>" aria-hidden="true"></i><span><?= acEsc($label) ?><strong><?= (int)$counts[$key] ?></strong></span>
            </a>
        <?php endforeach ?>
    </nav>
    <div class="rmd-match-filter">
        <form method="get" data-match-form>
            <input type="hidden" name="site" value="manage"><input type="hidden" name="entity" value="<?= acEsc($entity) ?>">
            <input type="hidden" name="area" value="<?= acEsc($overview->area) ?>"><input type="hidden" name="limit" value="<?= $overview->limit ?>">
            <input type="hidden" name="view" value="<?= acEsc($overview->view) ?>"><input type="hidden" name="sort" value="<?= acEsc($overview->sort) ?>">
            <input type="hidden" name="dir" value="<?= strtolower($overview->direction) ?>">
            <div class="rmd-match-periods">
                <?php foreach (AdminMatchOverview::PERIODS as $key=>$label): if ($key==='upcoming') continue; ?>
                    <a class="btn btn-secondary" href="<?= acEsc($overview->url(['period'=>$key]+($key==='past'?['sort'=>'kickoff','dir'=>'desc']:[]))) ?>" data-match-period-button="<?= $key ?>" <?= $overview->filters['period']===$key?'aria-current="page"':'' ?>><?= acEsc($label) ?></a>
                <?php endforeach ?>
            </div>
            <div class="rmd-match-dates">
                <label>Zeitraum <select name="period" data-match-period>
                    <?php foreach (AdminMatchOverview::PERIODS as $key=>$label): ?>
                        <option value="<?= $key ?>" <?= $overview->filters['period']===$key?'selected':'' ?>><?= acEsc($label) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label>Datum von <input type="date" name="from" value="<?= acEsc($overview->filters['from']??'') ?>"></label>
                <label>Datum bis <input type="date" name="to" value="<?= acEsc($overview->filters['to']??'') ?>"></label>
            </div>
            <?php if ($overview->dateError): ?><p role="alert"><?= acEsc($overview->dateError) ?></p><?php endif ?>
            <div class="rmd-match-filter-grid">
                <?php foreach (['season','nation','kind','competition','matchday','round','state','club'] as $key) $select($key); ?>
            </div>
            <details class="rmd-match-advanced" <?= array_intersect(['operation','home','away','referee','venue','report','ticker'],array_keys($overview->filters))?'open':'' ?>>
                <summary>Weitere Filter</summary>
                <div class="rmd-match-filter-grid"><?php foreach (['operation','home','away','referee','venue','report','ticker'] as $key) $select($key); ?></div>
            </details>
            <div class="rmd-match-buttons rmd-filter-actions">
                <a class="btn btn-secondary" href="<?= acEsc($overview->url(array_fill_keys(array_keys($overview->filters),null)+['filterreset'=>1])) ?>">Zurücksetzen</a>
                <button class="btn btn-primary" type="submit">Filter anwenden</button>
            </div>
        </form>
        <?php if (!$admin['r_demo']): ?>
            <details class="rmd-match-advanced">
                <summary>Gespeicherte Filter</summary>
                <form method="post" class="rmd-match-buttons" action="<?= acEsc($overview->url()) ?>">
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <label>Filtername <input name="preset_name" maxlength="65" required></label>
                    <button type="submit" class="btn btn-secondary" name="match_view_action" value="save">Filterkombination speichern</button>
                </form>
                <?php foreach ($preferences['presets'] as $id=>$preset): ?>
                    <form method="post" class="rmd-match-buttons" action="<?= acEsc($overview->url()) ?>">
                        <a href="?site=manage&amp;entity=<?= acEsc($entity) ?>&amp;preset=<?= acEsc($id) ?>"><?= acEsc($preset['label']) ?></a>
                        <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                        <input type="hidden" name="preset_id" value="<?= acEsc($id) ?>">
                        <button class="btn btn-secondary" name="match_view_action" value="remove" aria-label="<?= acEsc('Filter '.$preset['label'].' löschen') ?>">Löschen</button>
                    </form>
                <?php endforeach ?>
            </details>
        <?php endif ?>
    </div>
    <?php if ($active): ?><nav class="rmd-match-chips" aria-label="Aktive Filter">
        <?php foreach ($active as $key=>$value):
            $label=$overview->options[$key][$value]??($key==='period'?AdminMatchOverview::PERIODS[$value]:$value);
            if ($key==='period' && $value==='custom') $label=($overview->filters['from']??'Offen').' bis '.($overview->filters['to']??'Offen'); ?>
            <a href="<?= acEsc($overview->url($key==='period'?$removals:[$key=>null])) ?>" title="Filter entfernen"><?= acEsc($label) ?> ×</a>
        <?php endforeach ?>
    </nav><?php endif ?>
    <div class="rmd-match-heading rmd-match-results">
        <strong><?= $total ?> Spiele gefunden</strong>
        <div class="rmd-match-buttons">
            <nav class="rmd-match-tabs" aria-label="Ansicht">
                <?php foreach (['table'=>'Tabelle','grouped'=>'Gruppiert'] as $key=>$label): ?>
                    <a href="<?= acEsc($overview->url(['view'=>$key])) ?>" <?= $overview->view===$key?'aria-current="page"':'' ?>><?= acEsc($label) ?></a>
                <?php endforeach ?>
            </nav>
            <?php if (!$admin['r_demo']): ?>
                <details><summary>CSV exportieren</summary><div class="rmd-match-buttons">
                    <a href="<?= acEsc($overview->url(['match_csv'=>'page','page'=>$currentPage])) ?>">Aktuelle Seite</a>
                    <a href="<?= acEsc($overview->url(['match_csv'=>'filtered'])) ?>">Gefilterte Ergebnisse</a>
                </div></details>
            <?php endif ?>
        </div>
    </div>
    <?php if (!$rows): ?>
        <div class="rmd-match-empty">
            <p><?= (int)$counts['total']?'Für diese Auswahl sind keine Begegnungen gespeichert.':'In diesem Mannschaftsbereich sind keine Spiele gespeichert.' ?></p>
            <?php if ((int)$counts['total'] && $overview->filters['period']!=='all'): ?>
                <a href="<?= acEsc($overview->url(['period'=>'all','from'=>null,'to'=>null])) ?>">Ohne Datumsgrenze suchen</a>
            <?php endif ?>
        </div>
    <?php elseif ($overview->view==='grouped'):
        $groups=[];
        foreach ($rows as $row) {
            $day=$overview->kickoff($row['kickoff'],'d.m.Y');
            $groups[$day][$row['competition'].'|'.AdminMatchOverview::round($row)][]=$row;
        }
        foreach ($groups as $day=>$competitions): ?>
            <section class="rmd-match-group"><h2><?= acEsc($day) ?></h2>
                <?php foreach ($competitions as $games): $head=$games[0]; ?>
                    <h3><?= $logo($head) ?> <?= acEsc($head['competition'].' · '.AdminMatchOverview::round($head)) ?></h3>
                    <ul><?php foreach ($games as $row): ?>
                        <li><time><?= acEsc($overview->kickoff($row['kickoff'],'H:i')) ?></time>
                            <span><?= $crest($row['home_logo']) ?> <?= acEsc($row['home']??'—') ?></span>
                            <strong><?= acEsc(AdminMatchOverview::score($row)) ?></strong>
                            <span><?= $crest($row['away_logo']) ?> <?= acEsc($row['away']??'—') ?></span>
                            <?= $status($row) ?><?php $actions($row); ?>
                        </li>
                    <?php endforeach ?></ul>
                <?php endforeach ?>
            </section>
        <?php endforeach ?>
    <?php else: ?>
        <form method="post" action="<?= acEsc($overview->url(['action'=>'delete','page'=>$currentPage])) ?>" data-match-bulk>
            <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
            <div class="ac-table-scroll"><table class="table table-hover rmd-match-table" data-ac-table-key="rmd-match-<?= acEsc($entity) ?>">
                <thead><tr>
                    <th scope="col"><?php if ($hasBulk): ?><input type="checkbox" aria-label="Löschbare Spiele auf dieser Seite auswählen" data-match-all><?php else: ?>Auswahl<?php endif ?></th>
                    <?php foreach (['kickoff'=>'Anstoß','area'=>'Bereich','nation'=>'Nation','competition'=>'Wettbewerb',
                        'matchday'=>'Spieltag / Runde','home'=>'Heim','score'=>'Ergebnis','away'=>'Gast','state'=>'Status',
                        'referee'=>'Schiedsrichter','report'=>'Spielbericht'] as $key=>$label): ?>
                        <th scope="col" <?= $overview->sort===$key?'aria-sort="'.($overview->direction==='ASC'?'ascending':'descending').'"':'' ?>>
                            <?php if (isset(AdminMatchOverview::SORT[$key])): ?>
                                <a href="<?= acEsc($overview->url(['sort'=>$key,'dir'=>$overview->sort===$key&&$overview->direction==='ASC'?'desc':'asc'])) ?>"><?= acEsc($label) ?></a>
                            <?php else: ?><?= acEsc($label) ?><?php endif ?>
                        </th>
                    <?php endforeach ?><th scope="col">Aktionen</th>
                </tr></thead>
                <tbody><?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?php if ($hasBulk && AdminMatchOperations::canRemove($row)): ?><input type="checkbox" name="del_id[]" value="<?= (int)$row['id'] ?>" aria-label="Spiel <?= (int)$row['id'] ?> auswählen"><?php else: ?>—<?php endif ?></td>
                        <td><?= acEsc($overview->kickoff($row['kickoff'])) ?></td><td><?= acEsc(AdminMatchOverview::AREAS[$row['area']]) ?></td>
                        <td><?= acEsc($row['nation']?:'—') ?></td><td><?= $logo($row) ?> <?= acEsc($row['competition']) ?></td>
                        <td><?= acEsc(AdminMatchOverview::round($row)) ?></td>
                        <td><?= $crest($row['home_logo']) ?> <?= acEsc($row['home']??'—') ?></td>
                        <td class="rmd-match-score"><?= acEsc(AdminMatchOverview::score($row)) ?></td>
                        <td><?= $crest($row['away_logo']) ?> <?= acEsc($row['away']??'—') ?></td><td><?= $status($row) ?></td>
                        <td><?= acEsc($row['referee']??'—') ?></td><td><?= $row['report_present']?'Vorhanden':'—' ?></td>
                        <td><?php $actions($row); ?></td>
                    </tr>
                <?php endforeach ?></tbody>
            </table></div>
            <?php if ($hasBulk): ?>
                <details class="rmd-match-advanced"><summary>Ausgewählte Spiele löschen</summary>
                    <label><input type="checkbox" name="confirm_match_delete" value="1" required> Löschen der ausgewählten Freundschaftsspiele bestätigen</label>
                    <button class="btn btn-danger" type="submit">Auswahl löschen</button>
                </details>
            <?php endif ?>
        </form>
    <?php endif ?>
    <nav class="rmd-match-heading rmd-match-pagination" aria-label="Seitennavigation">
        <span>Seite <?= $currentPage ?> von <?= $pages ?></span>
        <div class="rmd-match-buttons">
            <?php foreach ([20,50,100] as $limit): ?><a href="<?= acEsc($overview->url(['limit'=>$limit])) ?>" <?= $overview->limit===$limit?'aria-current="page"':'' ?>><?= $limit ?> pro Seite</a><?php endforeach ?>
            <?php if ($currentPage>1): ?><a href="<?= acEsc($overview->url(['page'=>$currentPage-1])) ?>">Zurück</a><?php endif ?>
            <?php for ($index=max(1,$currentPage-2);$index<=min($pages,$currentPage+2);$index++): ?>
                <a href="<?= acEsc($overview->url(['page'=>$index])) ?>" <?= $currentPage===$index?'aria-current="page"':'' ?>><?= $index ?></a>
            <?php endfor ?>
            <?php if ($currentPage<$pages): ?><a href="<?= acEsc($overview->url(['page'=>$currentPage+1])) ?>">Weiter</a><?php endif ?>
        </div>
    </nav>
</section>
