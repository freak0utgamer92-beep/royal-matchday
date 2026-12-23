<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
$manual=$site==='playersgenerator';
$esc=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$url=static fn(array $args=[])=>'?'.http_build_query(['site'=>$site]+($manual?[]:['teamsgenerator_tab'=>'testworld'])+$args);
$selected=is_string($_REQUEST['tw_league']??null)?$_REQUEST['tw_league']:'';
$selection=$manual?[]:['tw_league'=>$selected];
$runId=max(0,(int)($_GET['testworld_run']??0));
$csrf=$_SESSION['admincenter_csrf']??'';
$key=$manual?'rmd_test_player_draft':'rmd_testworld_draft';
$draft=RmdTestWorldService::restoreDraft(is_string($_SESSION[$key]??null)?$_SESSION[$key]:null);
$feedback=null;
$failed=false;
$isReady=RmdTestWorldService::ready($db);
if ($draft && ($draft['admin']!==(int)$admin['id'] || $draft['settings']['as_of']<getNowAsTimestamp()-3600)) {
    RmdTestWorldService::discardDraft($draft);
    unset($_SESSION[$key]);
    $draft=null;
}
$manualSelection=$draft['manual_selection']??[];
if ($manual && isset($_GET['leagueid'])) {
    $manualSelection=['scope'=>'leagues','leagues'=>[(int)$_GET['leagueid']]];
}
if ($manual && isset($_GET['teamid'])) {
    $manualSelection=['scope'=>'club','club'=>(int)$_GET['teamid']];
}
if ($isReady && ($_SERVER['REQUEST_METHOD']??'')==='POST' && is_string($_POST['testworld_action']??null)) {
    try {
        if (!$csrf || !AdminCenterWorkspace::actionConfirmed($csrf)) {
            throw new DomainException('Bitte das Formular erneut öffnen. Die Sicherheitsbestätigung ist ungültig.');
        }
        $action=$_POST['testworld_action'];
        switch ($action) {
            case 'replace_youth_preview':
            case 'preview':
                if ($action==='replace_youth_preview' && $manual) throw new DomainException('Bitte den Testweltgenerator öffnen.');
                if ($manual) {
                    $manualSelection=[
                        'scope'=>($_POST['scope']??'')==='leagues'?'leagues':'club',
                        'club'=>(int)($_POST['club']??0),
                        'leagues'=>array_map('intval',(array)($_POST['leagues']??[])),
                    ];
                }
                if ($draft) RmdTestWorldService::discardDraft($draft);
                unset($_SESSION[$key]);
                $draft=null;
                $draft=$action==='replace_youth_preview'
                    ?RmdTestWorldService::youthReplacementDraft($db,(int)$admin['id'],$_POST)
                    :RmdTestWorldService::draft($db,(int)$admin['id'],$_POST,$manual);
                $draft['selection']=$selected;
                if ($manual) $draft['manual_selection']=$manualSelection;
                try {
                    RmdTestWorldService::previewBatch($db,$draft);
                } finally {
                    $_SESSION[$key]=RmdTestWorldService::storeDraft($draft);
                }
                break;
            case 'advance':
            case 'enqueue':
                if (!$draft || !is_string($_POST['draft_token']??null) || !hash_equals($draft['token'],$_POST['draft_token'])) {
                    throw new DomainException('Die Vorschau ist nicht mehr verfügbar. Bitte erneut berechnen.');
                }
                if ($action==='advance') {
                    RmdTestWorldService::previewBatch($db,$draft);
                    $_SESSION[$key]=RmdTestWorldService::storeDraft($draft);
                } else {
                    $runId=RmdTestWorldService::enqueue($db,(int)$admin['id'],$draft);
                    RmdTestWorldService::discardDraft($draft);
                    unset($_SESSION[$key]);
                    $draft=null;
                    $feedback='Der Auftrag ist gespeichert. Im Test Season Center kann ein Auftrag für alle Profiligen direkt fortgesetzt werden.';
                }
                break;
            default:
                if ($action==='confirm' && ($_POST['confirm_generation']??null)!=='1') {
                    throw new DomainException('Bitte die Generierung ausdrücklich bestätigen.');
                }
                RmdTestWorldService::command($db,$runId,$action);
                $feedback='Auftrag für den Job Runner vorgemerkt.';
        }
    } catch (DomainException $error) {
        $feedback=$error->getMessage();
        $failed=true;
    } catch (Throwable $error) {
        error_log('RMD Testwelt: '.$error->getMessage());
        $feedback='Der Auftrag konnte nicht verarbeitet werden. Bitte erneut versuchen oder das Serverprotokoll prüfen.';
        $failed=true;
    }
}
?>
<style>
.rmd-tw{padding:clamp(1rem,2.4vw,2rem);background:var(--ac-card,#fff);border:1px solid var(--ac-border,#cbd6e6);border-radius:12px}
.rmd-tw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr));gap:1rem}
.rmd-tw-clubs{columns:15rem;list-style-position:inside;padding:0}
.rmd-tw details{margin:.65rem 0}.rmd-tw summary{cursor:pointer}.rmd-tw progress{max-width:100%}
</style>
<section class="rmd-tw mb-4" id="rmd-testworld">
<h2><?= $manual?'Synthetische Spieler generieren':'Vereine und Testkader generieren' ?></h2>
<?php if (!$isReady): ?>
    <p>Der Generator benötigt die Migrationen 202612110010 und 202612120001, Dezimalstärken und das PlayerEvolution-Schema.</p>
    <a class="btn btn-secondary" href="?site=database-migrations">Datenbankmigrationen öffnen</a>
<?php else:
    $overview=$manual?[]:RmdTestWorldService::leagueOverview($db,null,$selected==='all');
    $scope=$overview[(int)$selected]??null;
    $bulkPreviewAvailable=!$manual && RmdTestSeasonCenter::legacyTestWorldAuthorized($db);
    $pageNumber=max(1,(int)($_GET['testworld_page']??1));
    $run=$runId?RmdTestWorldService::run($db,$runId):null;
    $states=['planning'=>'Vorschau wird berechnet','review'=>'Vorschau zur Freigabe','queued'=>'Generierung läuft',
        'done'=>'Auftrag verarbeitet','failed'=>'Generierung pausiert','plan_failed'=>'Vorschau pausiert',
        'blocked'=>'Vereine fehlen','preview'=>'Geplant','skipped'=>'Übersprungen'];
    ?>
    <?php if (!$manual && $selected!=='all'): ?><p><a href="?site=rmd-test-season-center&amp;section=world#rmd-testworld-quick">Zum Schnelllauf im Test Season Center →</a></p><?php endif ?>
    <?php if ($feedback): ?><p role="<?= $failed?'alert':'status' ?>"><?= $esc($feedback) ?></p><?php endif ?>
    <?php if (!$manual): ?>
        <form method="get" action="index.php">
            <input type="hidden" name="site" value="<?= $esc($site) ?>">
            <input type="hidden" name="teamsgenerator_tab" value="testworld">
            <label for="rmd-tw-league">Liga</label>
            <select class="form-select" name="tw_league" id="rmd-tw-league">
                <option value="">Bitte auswählen</option>
                <option value="all" <?= $selected==='all'?'selected':'' ?>>Alle eingerichteten Profiligen</option>
                <?php foreach ($overview as $id=>$row): ?><option value="<?= $id ?>" <?= $selected===(string)$id?'selected':'' ?>><?= $esc(RmdTestSquadService::leagueNation($row['league']).' · '.$row['league']['name']) ?></option><?php endforeach ?>
            </select>
            <noscript><button class="btn btn-secondary mt-2">Liga anzeigen</button></noscript>
        </form>
        <script>document.getElementById('rmd-tw-league').addEventListener('change',function(){this.form.submit();});</script>
        <?php if ($scope): ?>
            <h3 class="mt-3">Vorhandene Vereine (<?= count($scope['members']) ?>)</h3>
            <?php if ($scope['members']): ?>
                <ul class="rmd-tw-clubs"><?php foreach ($scope['members'] as $entry): ?><li><?= $esc($entry['name']) ?><?= (int)$entry['status']!==1?' (inaktiv)':'' ?></li><?php endforeach ?></ul>
            <?php endif ?>
        <?php elseif ($selected==='all'): ?>
            <p><?= count($overview) ?> eingerichtete Profiligen · <?= array_sum(array_column($overview,'free')) ?> bekannte freie Plätze</p>
            <section id="rmd-testworld-quick"><?php require __DIR__.'/testworld-quick.php'; ?></section>
        <?php endif ?>
        <?php if (($scope || ($selected==='all' && $bulkPreviewAvailable)) && RmdTestWorldService::canReplaceYouth($db)): ?>
            <details class="mt-3">
                <summary>Vorhandene Testjugend neu generieren</summary>
                <p>Die Vorschau enthält nur eindeutig gekennzeichnete Testjugendspieler ohne Spiel- oder Entwicklungsdaten und ohne internationale Registrierung. Vereinszuordnungen und Spieler-IDs bleiben erhalten.</p>
                <form method="post" action="<?= $esc($url($selection)) ?>#rmd-tw-preview" data-ac-confirmation-form>
                    <input type="hidden" name="admincenter_csrf" value="<?= $esc($csrf) ?>">
                    <input type="hidden" name="tw_league" value="<?= $esc($selected) ?>">
                    <?php if ($scope): ?>
                        <label for="rmd-tw-replacement-club">Verein für die Testjugend</label>
                        <select class="form-select" name="replacement_club" id="rmd-tw-replacement-club">
                            <option value="0">Alle Vereine dieser Liga</option>
                            <?php foreach ($scope['members'] as $entry): if ((int)$entry['status']!==1) continue; ?>
                                <option value="<?= (int)$entry['id'] ?>"><?= $esc($entry['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    <?php endif ?>
                    <button class="btn btn-secondary mt-2" name="testworld_action" value="replace_youth_preview">Austauschvorschau berechnen</button>
                </form>
            </details>
        <?php endif ?>
    <?php endif ?>
    <?php if ($manual || ($selected==='all' && $bulkPreviewAvailable) || $scope): ?>
    <form method="post" action="<?= $esc($url($selection)) ?>#rmd-tw-preview" data-ac-confirmation-form class="mt-3">
        <input type="hidden" name="admincenter_csrf" value="<?= $esc($csrf) ?>">
        <input type="hidden" name="testworld_action" value="preview">
        <?php if (!$manual): ?>
            <input type="hidden" name="tw_league" value="<?= $esc($selected) ?>">
            <div class="rmd-tw-grid">
                <?php if ($selected!=='all'): ?>
                    <label>Anzahl neuer Vereine
                        <input class="form-control" type="number" name="new_clubs" value="<?= (int)($_POST['new_clubs']??$draft['groups'][(int)$selected]['new']??0) ?>" min="0" max="<?= RmdTestWorldService::MAX_NEW_CLUBS ?>" required>
                    </label>
                <?php endif ?>
                <label>Profispieler je neuem oder leerem Kader <input class="form-control" type="number" name="pro" value="<?= (int)($_POST['pro']??26) ?>" min="11" max="45" required></label>
                <label>Jugendspieler je Verein <input class="form-control" type="number" name="youth" value="<?= (int)($_POST['youth']??24) ?>" min="11" max="36" required></label>
            </div>
            <p class="mt-3"><label><input type="checkbox" name="include_empty_pro" value="1" <?= isset($_POST['include_empty_pro'])?'checked':'' ?>> Fehlende Profikader bei bestehenden Vereinen anlegen</label></p>
            <p><label><input type="checkbox" name="include_youth" value="1" <?= !isset($_POST['pro']) || isset($_POST['include_youth'])?'checked':'' ?>> Fehlende Jugendmannschaften erstellen und Jugendkader ergänzen</label></p>
        <?php else:
            $leagues=RmdTestWorldService::leagues($db);
            $clubs=RmdTestWorldService::clubs($db);
            $byLeague=($manualSelection['scope']??'club')==='leagues';
        ?>
        <div class="row g-3">
            <label class="col-md-4">Generierungsumfang
                <select class="form-select" name="scope" id="rmd-tw-player-scope">
                    <option value="club" <?= !$byLeague?'selected':'' ?>>Ein Verein</option>
                    <option value="leagues" <?= $byLeague?'selected':'' ?>>Alle Vereine einer oder mehrerer Ligen</option>
                </select>
            </label>
            <label class="col-md-8" id="rmd-tw-player-club">Verein
                <select class="form-select" name="club"><option value="">Bitte auswählen</option>
                    <?php foreach ($clubs as $club): ?><option value="<?= (int)$club['id'] ?>"
                       <?= ($manualSelection['club']??0)===(int)$club['id']?'selected':'' ?>>
                        <?= $esc($club['name'].' · '.$club['pro'].' Profis · '.$club['youth'].' Jugend') ?></option><?php endforeach ?>
                </select>
            </label>
            <div class="col-md-8" id="rmd-tw-player-leagues">
                <label for="rmd-tw-player-league-choices">Ligen</label>
                <select class="form-select" id="rmd-tw-player-league-choices" name="leagues[]" multiple size="5" aria-describedby="rmd-tw-player-league-help">
                    <?php foreach ($leagues as $league): ?><option value="<?= (int)$league['id'] ?>"
                       <?= in_array((int)$league['id'],$manualSelection['leagues']??[],true)?'selected':'' ?>>
                        <?= $esc(RmdTestSquadService::leagueNation($league).' · '.$league['name'].' · #'.$league['id']) ?></option><?php endforeach ?>
                </select>
                <p class="form-text mb-0" id="rmd-tw-player-league-help">Die Vorschau umfasst alle aktiven Vereine der ausgewählten Ligen. Für mehrere Ligen beim Anklicken Strg oder ⌘ gedrückt halten.</p>
            </div>
            <label class="col-md-4">Neue Profispieler je Verein <input class="form-control" type="number" name="pro" value="26" min="11" max="45" required></label>
            <label class="col-md-4">Vertrag mindestens (Jahre) <input class="form-control" type="number" name="min_years" value="1" min="1" max="5" required></label>
            <label class="col-md-4">Vertrag höchstens (Jahre) <input class="form-control" type="number" name="max_years" value="5" min="1" max="5" required></label>
        </div>
        <script>
        (() => {
            const scope = document.getElementById('rmd-tw-player-scope');
            const club = document.getElementById('rmd-tw-player-club');
            const leagues = document.getElementById('rmd-tw-player-leagues');
            function updateScope() {
                for (const [field, mode] of [[club, 'club'], [leagues, 'leagues']]) {
                    const active = scope.value === mode;
                    const select = field.querySelector('select');
                    field.hidden = !active;
                    select.disabled = !active;
                    select.required = active;
                }
            }
            scope.addEventListener('change', updateScope);
            window.addEventListener('pageshow', updateScope);
            updateScope();
        })();
        </script>
        <details class="mt-3"><summary>Erweiterte Spielerkonfiguration</summary>
                <div class="row g-3">
                <label class="col-md-4">Nationalität (optional)<input class="form-control" name="nationality" maxlength="25"></label>
                <label class="col-md-4">Zielstärke (optional)<input class="form-control" name="target" inputmode="decimal" placeholder="Nach Liga"></label>
                <label class="col-md-4">Grundgehalt je RMD-Saison<input class="form-control" name="salary" type="number" value="0" min="0" max="10000000"></label>
                <p class="col-12">Gehalt 0 berechnet individuelle Vertragsgehälter. Eine explizite Positionsliste ersetzt die Standardkadergröße.</p>
                <?php foreach (array_unique(RmdTestSquadService::POSITIONS) as $position): ?>
                    <label class="col-md-2 col-6"><?= $esc($position) ?><input class="form-control" name="positions[<?= $esc($position) ?>]" type="number" min="0" max="20" value="0"></label>
                <?php endforeach ?>
                </div>
            </details>
        <details class="mt-2"><summary>Altersstruktur</summary>
            <div class="row g-3">
            <?php foreach (RmdTestSquadService::AGE_GROUPS as $i=>[$min,$max,$count]): ?>
                <label class="col-md-2 col-6"><?= $min ?>–<?= $max ?> Jahre<input class="form-control" name="ages[<?= $i ?>]" type="number" min="0" max="50" value="<?= $count ?>"></label>
            <?php endforeach ?>
            </div>
        </details>

        <?php endif ?>
        <button class="btn btn-primary mt-3" type="submit">Vorschau berechnen</button>
    </form>
    <?php endif ?>

    <?php
    $items=[]; $total=0; $args=$selection; $detailNumber=max(0,(int)($_GET['testworld_detail']??0)); $detail=null;
    $replaceMode=($run?json_decode($run['options'],true)['mode']??null:$draft['settings']['mode']??null)==='replace_youth';
    if ($run):
        $args=['testworld_run'=>$runId];
        $progress=RmdTestWorldService::progress($db,$runId,$pageNumber);
        $items=$progress['items'];
        $total=array_sum($progress['counts']);
        $pending=($progress['counts']['planning']??0)+($run['state']==='review'?0:($progress['counts']['preview']??0));
        $totals=$progress['totals'];
        if ($detailNumber) $detail=RmdTestWorldService::playerPreview($db,$runId,$detailNumber);
        ?>
        <h3 class="mt-4">Auftrag <?= $runId ?> · <?= $esc($states[$run['state']]??$run['state']) ?></h3>
        <p><progress value="<?= $total-$pending ?>" max="<?= max(1,$total) ?>" aria-label="Bearbeitete Vereinspositionen"></progress> <?= $total-$pending ?> von <?= $total ?> · <a href="<?= $esc($url($args)) ?>">Status aktualisieren</a></p>
        <?php if ($replaceMode): ?>
            <p><?= (int)$totals['replaced_youth'] ?> Testjugendspieler ersetzt</p>
        <?php else: ?>
            <p>Erstellt <?= (int)$totals['created_clubs'] ?> Vereine · <?= (int)$totals['created_pro'] ?> Profis · <?= (int)$totals['created_youth'] ?> Jugendspieler</p>
        <?php endif ?>
        <?php if ($progress['current'] && $run['state']==='queued'): ?><p>Nächster Verein <?= $esc($progress['current']['league'].' · '.$progress['current']['club_name']) ?></p><?php endif ?>
        <?php if ($run['error_text']): ?><p role="alert"><?= $esc($run['error_text']) ?></p><?php endif ?>
        <?php if (in_array($run['state'],['review','failed','plan_failed'],true)): ?>
            <form method="post" action="<?= $esc($url($args)) ?>" class="mt-3" data-ac-confirmation-form>
                <input type="hidden" name="admincenter_csrf" value="<?= $esc($csrf) ?>">
                <?php if ($run['state']==='review'): ?>
                    <label><input type="checkbox" name="confirm_generation" value="1" required> Frühere Vorschau freigeben</label>
                    <button class="btn btn-primary" name="testworld_action" value="confirm">Generierung freigeben</button>
                <?php else: ?>
                    <button class="btn btn-secondary" name="testworld_action" value="<?= $run['state']==='failed'?'retry':'retry_preview' ?>">Auftrag fortsetzen</button>
                <?php endif ?>
            </form>
        <?php endif ?>
    <?php elseif ($draft && ($manual || $selected===($draft['selection']??''))):
        $total=count($draft['items']);
        $ready=$total===$draft['computed'];
        ?>
        <h3 class="mt-4" id="rmd-tw-preview">Vorschau</h3>
        <?php foreach ($draft['warnings'] as $warning): ?><p><?= $esc($warning) ?></p><?php endforeach ?>
        <?php if (!$ready): ?>
            <p><progress value="<?= $draft['computed'] ?>" max="<?= $total ?>"></progress> <?= $draft['computed'] ?> von <?= $total ?> Vereinsprofilen berechnet</p>
        <?php elseif (!$total): ?><p>Mit diesen Einstellungen gibt es im gewählten Bereich nichts zu ergänzen.</p><?php endif ?>
        <details <?= count($draft['groups'])===1?'open':'' ?>><summary><?= count($draft['groups']) ?> betroffene Ligen</summary>
            <?php foreach ($draft['groups'] as $group): ?>
                <h4><?= $esc($group['nation'].' · '.$group['name']) ?></h4>
                <p><?= count($group['existing']) ?> <?= $replaceMode?'Vereine mit austauschbaren Jugendspielern':'vorhandene Vereine · '.(int)$group['new'].' neue Vereine' ?></p>
                <?php if ($group['existing']): ?><p><?= $esc(implode(' · ',$group['existing'])) ?></p><?php endif ?>
            <?php endforeach ?>
        </details>
        <?php if ($total): ?>
            <form method="post" id="rmd-tw-draft-action" action="<?= $esc($url($selection)) ?>#rmd-tw-preview" data-ac-confirmation-form>
                <input type="hidden" name="admincenter_csrf" value="<?= $esc($csrf) ?>">
                <input type="hidden" name="draft_token" value="<?= $esc($draft['token']) ?>">
                <input type="hidden" name="testworld_action" value="<?= $ready?'enqueue':'advance' ?>">
                <button class="btn btn-primary" type="submit"><?= $ready?($replaceMode?'Ausgewählte Testjugend ersetzen':($manual?'Spieler generieren':'Vereine und Kader generieren')):'Vorschau weiter berechnen' ?></button>
            </form>
            <?php if (!$ready && !$failed): ?>
                <script>window.addEventListener('load',function(){document.getElementById('rmd-tw-draft-action').requestSubmit();},{once:true});</script>
            <?php endif ?>
        <?php endif ?>
        <?php if ($ready):
            $totals=array_fill_keys(['clubs','pro','youth_teams','youth','topups'],0);
            foreach ($draft['items'] as $index=>$item) {
                $plan=json_decode($item['plan'],true);
                $totals['clubs']+=(int)$plan['stadium'];
                $totals['pro']+=$plan['pro'];
                $totals['youth']+=$plan['youth'];
                $totals['youth_teams']+=(int)($plan['youth']>0 && !$plan['known_youth']);
                $totals['topups']+=(int)($plan['youth']>0 && $plan['known_youth']>0);
                if (intdiv($index,25)===$pageNumber-1) $items[]=$item+['number'=>$index+1,'state'=>'preview'];

            }
            if ($detailNumber) {
                try { $detail=RmdTestWorldService::draftPlayers($draft,$detailNumber); }
                catch (DomainException $error) { echo '<p role="alert">'.$esc($error->getMessage()).'</p>'; }
            }
        endif ?>
    <?php endif ?>
    <?php if ($items): ?>
        <?php if ($replaceMode): ?>
            <p class="mt-3"><?= (int)$totals['youth'] ?> Testjugendspieler zum Austausch eingeplant</p>
        <?php else: ?>
            <p class="mt-3">Geplant <?= (int)$totals['clubs'] ?> Vereine · <?= (int)$totals['pro'] ?> Profis · <?= (int)$totals['youth_teams'] ?> neue Jugendmannschaften · <?= (int)$totals['youth'] ?> Jugendspieler · <?= (int)$totals['topups'] ?> Jugendkaderergänzungen</p>
        <?php endif ?>
        <div style="overflow:auto"><table class="table table-striped">
            <thead><tr><th>Liga und Verein</th><th>Status</th><th>Profis und Jugend</th><th>Kaderprofile</th><th>Finanzen und Hinweise</th></tr></thead>
            <tbody><?php foreach ($items as $item):
                $plan=json_decode($item['plan'],true);
                $summary=json_decode($item['summary']??'null',true)??[];
                ?>
                <tr><th scope="row"><?= $esc($item['club_name']) ?><br><small><?= $esc($plan['nation'].' · '.$plan['league']) ?></small></th>
                    <td><?= $esc($states[$item['state']]??$item['state']) ?><br><?= empty($plan['stadium'])?'Bestehender Verein':'Neuer Verein' ?></td>
                    <td><?php if (isset($plan['replace_ids'])): ?><?= count($plan['replace_ids']) ?> Testjugendspieler ersetzen
                        <?php else: ?><?= (int)($plan['pro']??0) ?> Profis · <?= (int)($plan['youth']??0) ?> Jugendspieler<?php endif ?>
                        <?php if ($item['state']==='preview' && !empty($summary)): ?><br><a href="<?= $esc($url($args+['testworld_page'=>$pageNumber,'testworld_detail'=>$item['number']])) ?>#rmd-tw-detail">Spielervorschau</a><?php endif ?></td>
                    <td><?php foreach (['pro'=>'Profis','youth'=>'Jugend'] as $kind=>$label):
                       $stats=$summary[$kind]??[];
                       if (empty($stats['n'])) continue;
                       ?>
                       <?php $roster=$stats['roster']??$stats; ?>
                       <details><summary><?= $label ?> · <?= (int)$roster['n'] ?> Spieler · Ø Stärke <?= PlayerRatingService::format($roster['average']) ?></summary>
                           <?php if (!empty($stats['academy'])): ?>
                               <p><?= $esc($stats['academy']) ?></p>
                               <p>Ø Alter <?= PlayerRatingService::format($roster['age']) ?> Jahre · Stärke <?= PlayerRatingService::format($roster['min']) ?>–<?= PlayerRatingService::format($roster['max']) ?> · Ø Potenzial <?= PlayerRatingService::format($roster['potential_average']) ?> · Höchstes Potenzial <?= PlayerRatingService::format($roster['potential'][1]??null) ?></p>
                               <p><?= (int)$stats['major'] ?> große Talente · <?= (int)$stats['exceptional'] ?> Ausnahmetalente unter den klassifizierten Testspielern · Kaderwert <?= number_format($roster['market'],0,',','.') ?> €</p>
                           <?php else: ?>
                               <p>Alter Ø <?= PlayerRatingService::format($stats['age']) ?> Jahre · Stärke <?= PlayerRatingService::format($stats['min']) ?>–<?= PlayerRatingService::format($stats['max']) ?> · Potenzial <?= PlayerRatingService::format($stats['potential'][0]) ?>–<?= PlayerRatingService::format($stats['potential'][1]) ?></p>
                           <?php endif ?>
                           <?php foreach (['positions'=>'Positionen','ages'=>'Alter','nationalities'=>'Nationalitäten'] as $distribution=>$name):
                               $values=$stats[$distribution]??[];
                               if (!$values) continue;
                               if ($distribution==='ages') ksort($values); else arsort($values);
                               ?>
                               <p><?= $name ?> · <?= $esc(implode(' · ',array_map(static fn($v,$n)=>"$v ($n)",array_keys($values),$values))) ?></p>
                           <?php endforeach ?>
                           <?php if (!empty($stats['market_range'])): ?><p>Marktwert <?= number_format($stats['market_range'][0],0,',','.') ?>–<?= number_format($stats['market_range'][1],0,',','.') ?> €</p><?php endif ?>
                       </details>
                    <?php endforeach ?></td>
                    <td><?php if ($summary): ?>
                        <?= $esc($summary['philosophy']??'') ?><br>
                        Gesamtmarktwert <?= number_format(($summary['pro']['market']??0)+($summary['youth']['market']??0),0,',','.') ?> €<br>
                        Grundgehälter <?= number_format($summary['wages']??0,0,',','.') ?> € je Saison<br>
                        Budget <?= number_format($summary['budget']??0,0,',','.') ?> €
                        <?php foreach ($summary['issues'] as $issue): ?><br><?= $esc($issue) ?><?php endforeach ?>
                    <?php endif ?></td></tr>
            <?php endforeach ?></tbody>
        </table></div>
        <?php if ($pageNumber>1): ?><a href="<?= $esc($url($args+['testworld_page'=>$pageNumber-1])) ?>">Vorherige Seite</a><?php endif ?>
        <?php if ($total>$pageNumber*25): ?> <a href="<?= $esc($url($args+['testworld_page'=>$pageNumber+1])) ?>">Nächste Seite</a><?php endif ?>
    <?php endif ?>
    <?php if ($detail): ?>
        <h4 id="rmd-tw-detail">Spielervorschau · <?= $esc($detail['club']) ?></h4>
        <div style="overflow:auto"><table class="table table-striped">
            <thead><tr><th>Testspieler</th><th>Nationalität</th><th>Geburtsdatum</th><th>Alter</th><th>Positionen</th><th>Stärke</th><th>Potenzial</th><?php if (!$manual): ?><th>Entwicklungsprofil</th><?php endif ?><th>Marktwert</th><th>Vertragsende</th></tr></thead>
            <tbody><?php foreach ($detail['players'] as $rows): foreach ($rows as $row):
                $initial=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)['initial_rating']??[];
                ?>
                <tr><th scope="row"><?= $esc(($row['vorname']??$row['firstname']).' '.($row['nachname']??$row['lastname'])) ?></th>
                    <td><?= $esc($row['nation']) ?></td><td><?= $esc($row['geburtstag']) ?></td><td><?= (int)$row['age'] ?> Jahre</td>
                    <td><?= $esc(implode(' / ',array_filter([$row['position_main'],$row['position_second']??'',$row['position_third']??'']))) ?></td>
                    <td><?= PlayerRatingService::format($row['w_staerke']??$row['strength']) ?></td>
                    <td><?= PlayerRatingService::format($row['potenzial']) ?></td>
                    <?php if (!$manual): ?><td><?= $esc(RmdTestYouthProfile::label($initial['youth_profile']??'')) ?></td><?php endif ?>
                    <td><?= number_format($row['marktwert'],0,',','.') ?> €</td>
                    <td><?= $esc($row['rmd_contract_until']??'–') ?></td></tr>
            <?php endforeach; endforeach ?></tbody>
        </table></div>
    <?php endif ?>
    <?php if ($run && $run['state']==='done' && !$replaceMode): $readiness=RmdTestWorldService::readiness($db,$runId); ?>
        <h4>Prüfung der Generierung</h4>
        <p><?= (int)$readiness['clubs'] ?> Vereine in <?= (int)$readiness['leagues'] ?> geprüften Ligen</p>
        <?php if ($readiness['issues']): ?>
            <details open><summary><?= count($readiness['issues']) ?> Hinweise vor dem Saisonstart</summary>
                <ul><?php foreach ($readiness['issues'] as $issue): ?><li><?= $esc($issue) ?></li><?php endforeach ?></ul>
            </details>
        <?php endif ?>
    <?php endif ?>
    <?php $recent=RmdTestWorldService::recent($db); if ($recent): ?>
        <details class="mt-3"><summary>Letzte Generatoraufträge</summary>
            <ul><?php foreach ($recent as $entry): ?><li><a href="<?= $esc($url(['testworld_run'=>$entry['id']])) ?>">#<?= (int)$entry['id'] ?> · <?= $esc($states[$entry['state']]??$entry['state']) ?> · <?= $esc(date('d.m.Y H:i',(int)$entry['created_at'])) ?></a></li><?php endforeach ?></ul>
        </details>
    <?php endif ?>
<?php endif ?>
</section>
