<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
require_once BASE_FOLDER.'/classes/services/RmdTechnologyRegistry.class.php';
require_once BASE_FOLDER.'/classes/services/LeagueReputationService.class.php';
$entries = RmdTechnologyRegistry::entries();
$mainTitle = 'RMD Technology Center';
$tabLabels = ['overview'=>'Übersicht','technologies'=>'Technologien','dependencies'=>'Abhängigkeiten','configuration'=>'Konfiguration',
    'events'=>'Ereignisse','playerevolution'=>'PlayerEvolution','football-world'=>'RFD-Archivdiagnose','rfi-history'=>'RFI-Historienpflege','quality'=>'Datenqualität','health'=>'Systemzustand','history'=>'Historie'];
$tab = $_GET['tab'] ?? 'overview';
if (!is_string($tab) || !isset($tabLabels[$tab])) $tab = 'overview';
$key = $_GET['technology'] ?? '';
$selected = is_string($key) ? ($entries[$key] ?? null) : null;
$esc = static fn($text)=>htmlspecialchars((string)$text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$config = LeagueReputationService::settings($db);
$seeds = LeagueReputationService::seeds($db,$config);
$seed = array_column($seeds,null,'key')[is_string($_GET['league'] ?? null) ? $_GET['league'] : ''] ?? null;
$feedback = '';
$error = false;
if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && isset($_POST['rmd_save_settings'])) {
    try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException('Bitte bestätige die Aktion im AdminCenter.');
        LeagueReputationService::save($db,(int)($admin['id'] ?? 0),(int)($_POST['revision'] ?? 0),
            $_POST['weights'] ?? null,$_POST['season_cap'] ?? null,$seed['key'] ?? null,$_POST['seed'] ?? null);
        $config = LeagueReputationService::settings($db);
        $seeds = LeagueReputationService::seeds($db,$config);
        if ($seed) $seed = array_column($seeds,null,'key')[$seed['key']];
        $feedback = 'Konfiguration gespeichert. Die nächste Saisonwertung verwendet diese Fassung.';
    } catch (DomainException | InvalidArgumentException $exception) {
        $feedback = $exception->getMessage();
        $error = true;
    }
}
if ($tab==='playerevolution' && isset($_POST['rmd_save_evolution_limits'])) {
    try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf) || !PlayerEvolutionCycleService::ready($db)) {
            throw new DomainException('Die Entwicklungsgrenzen konnten nicht bestätigt werden.');
        }
        PlayerEvolutionCycleService::save($db,(int)($_POST['revision']??-1),$_POST['limits']??null,(int)$admin['id'],
            is_array($_POST['development_policy']??null)?$_POST['development_policy']:[]);
        $feedback='Entwicklungsgrenzen gespeichert.';
    } catch (DomainException $exception) {
        $feedback=$exception->getMessage();
    }
}
if ($tab==='playerevolution' && ($_SERVER['REQUEST_METHOD']??'')==='POST' && isset($_POST['rmd_activate_evolution'])) {
    try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf) || ($_POST['confirm_career_start']??null)!=='1') {
            throw new DomainException('Bitte den Entwicklungsstart ausdrücklich bestätigen.');
        }
        PlayerEvolutionCycleService::activate($db,(int)$admin['id']);
        $feedback='Entwicklungsstart gespeichert. Neue Ereignisse werden automatisch verarbeitet.';
    } catch (DomainException $exception) {
        $feedback=$exception->getMessage();
    }
}
if ($tab==='playerevolution' && ($_SERVER['REQUEST_METHOD']??'')==='POST' && isset($_POST['rmd_reverse_development_match'])) {
    try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf) || ($_POST['confirm_development_reversal']??null)!=='1'
            || !in_array($_POST['player_scope']??null,['senior','youth'],true)) {
            throw new DomainException('Bitte die Korrektur ausdrücklich bestätigen.');
        }
        PlayerDevelopmentPipelineService::reverseUnpublishedMatch($db,$_POST['player_scope']==='youth',
            (int)($_POST['development_player']??0),(int)($_POST['development_match']??0),(int)$admin['id'],
            is_string($_POST['development_reason']??null)?trim($_POST['development_reason']):'');
        $feedback='Entwicklungsbuchung zurückgenommen. Die nächste Simulation des Spiels kann den Fortschritt neu erfassen.';
    } catch (DomainException $exception) {
        $feedback=$exception->getMessage();
        $error=true;
    }
}
$unmapped = array_filter($seeds,static fn($row)=>!$row['league_id']);
$footballWorld = [];
$publicWorld = true;
if ($tab==='football-world') {
    try {
        $site = new PublicWebsiteService($db,$website);
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && isset($_POST['rmd_save_football_world'])) {
            if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) {
                $feedback = 'Bitte bestätige die Aktion im AdminCenter.';
                $error = true;
            } elseif ($site->ready()) {
                $site->updateSetting('football-world',static fn($value)=>array_replace($value,['enabled'=>isset($_POST['enabled'])]));
                $feedback = 'Öffentliche Sichtbarkeit gespeichert.';
            }
        }
        $publicWorld = !empty($site->settings()['football-world']['enabled']);
        $worldLeagues = $site->leagues(false);
        $worldRanking = array_column(LeagueReputationService::ranking($db),null,'league_id');
        $rfiDiagnostics=FootballWorldArchive::rfiReady($db);
        $rfiColumns=$rfiDiagnostics?",(SELECT COUNT(*) FROM rmd_world_player_snapshot P WHERE P.cycle_id=W.cycle_id) AS players,
            (SELECT COUNT(*) FROM rmd_season_execution_move M WHERE M.cycle_id=W.cycle_id AND M.completed_at>0) AS moves":'';
        $sealed = FootballWorldArchive::ready($db)?$site->rows(
            'SELECT W.cycle_id,W.captured_at,C.name,(SELECT COUNT(*) FROM rmd_world_club_snapshot A WHERE A.cycle_id=W.cycle_id) AS clubs,
            (SELECT COUNT(*) FROM rmd_world_club_finance F WHERE F.cycle_id=W.cycle_id) AS finance'.$rfiColumns.'
            FROM rmd_world_season_snapshot W JOIN season_cycle C ON C.id=W.cycle_id ORDER BY W.cycle_id DESC LIMIT 20'):[];
        $footballWorld = ['leagues'=>$worldLeagues,'ranking'=>$worldRanking,'sealed'=>$sealed,
            'snapshots'=>$site->tableExists('rmd_league_reputation_snapshot')
                ? ($site->rows('SELECT COUNT(*) AS amount,MAX(created_at) AS latest FROM rmd_league_reputation_snapshot')[0] ?? []) : []];
    } catch (RuntimeException $exception) {
        error_log('RMD Football World diagnostics: '.$exception->getMessage());
    }
}
$missing = [];
foreach ($entries as $id=>$row) {
    $missing[$id] = array_values(array_filter($row['services'],static fn($name)=>!is_file(BASE_FOLDER.'/classes/services/'.$name.'.class.php')));
}
$events = [];
$counts = [];
$weekly = [];
if (in_array($tab,['overview','events'],true)) {
    try {
        DomainEventOutboxService::assertSchemaInstalled($db);
        $counts = array_column(RmdSpotlightService::query($db,'SELECT status,COUNT(*) amount FROM core_domain_event GROUP BY status',[]),'amount','status');
        if ($tab==='overview') {
            $today = new DateTimeImmutable('today',new DateTimeZone('Europe/Berlin'));
            $start = $today->modify('-6 days');
            for ($day=0;$day<7;$day++) $weekly[$start->modify("+$day days")->format('d.m.')] = 0;
            foreach (RmdSpotlightService::query($db,'SELECT created_at FROM core_domain_event ORDER BY id DESC LIMIT 150',[]) as $recent) {
                if ((int)$recent['created_at'] < $start->getTimestamp()) continue;
                $date = (new DateTimeImmutable('@'.(int)$recent['created_at']))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.');
                if (isset($weekly[$date])) $weekly[$date]++;
            }
        }
        if ($tab==='events') $events = DomainEventOutboxService::getRecentEvents($db,50);
    } catch (Throwable $ignored) {}
}
?>
<link rel="stylesheet" href="../css/rmd-technology.css?v=1">
<section class="rt-wrap">
    <header class="rt-header"><img src="../img/royal-matchday-logo.png" alt="Royal Matchday"><h1>RMD Technology Center</h1></header>
    <nav class="rt-tabs" aria-label="Technology Center">
        <?php foreach ($tabLabels as $id=>$label): ?><a href="?site=rmd-technology&amp;tab=<?= $id ?>"<?= $tab===$id?' aria-current="page"':'' ?>><?= $esc($label) ?></a><?php endforeach ?>
    </nav>
    <?php if ($tab==='playerevolution'): ?>
        <?php require __DIR__.'/../includes/rmd-evolution-panel.php' ?>
    <?php elseif ($tab==='rfi-history'): ?>
        <?php require __DIR__.'/../includes/rfi-history-editor.php'; ?>
    <?php elseif ($tab==='football-world'): ?>
    <section class="rt-panel">
        <h2>Royal Football Database · Archivdiagnose</h2>
        <form method="post">
            <?= acActionField($acCsrf) ?>
            <label><input type="checkbox" name="enabled" value="1" <?= $publicWorld?'checked':'' ?>> Football World für Gäste freigeben</label>
            <button type="submit" class="btn" name="rmd_save_football_world" value="1">Sichtbarkeit speichern</button>
        </form>
        <?php if ($footballWorld): ?>
        <p><?= count(array_unique(array_filter(array_map([FootballWorldService::class,'country'],$footballWorld['leagues'])))) ?> aktive Nationen ·
           <?= count($footballWorld['leagues']) ?> sichtbare Ligen ·
           <?= array_sum(array_column($footballWorld['leagues'],'clubs')) ?> sichtbare Vereine ·
           <?= (int)($footballWorld['snapshots']['amount'] ?? 0) ?> archivierte Ligawertungen</p>
        <p>Letzte archivierte Wertung <?= empty($footballWorld['snapshots']['latest'])?'—':$esc(date('d.m.Y H:i',(int)$footballWorld['snapshots']['latest'])) ?></p>
        <table class="table"><thead><tr><th>Liga</th><th>Land</th><th>Reputationsprofil</th><th>Datenstand</th></tr></thead><tbody>
            <?php foreach ($footballWorld['leagues'] as $league):
                $rating = $footballWorld['ranking'][$league['id']] ?? null; ?>
            <tr><td><?= $esc($league['name']) ?></td><td><?= $esc($league['land']) ?></td>
            <td><?= $rating?$esc(number_format($rating['score'],2,',','.')):'Ausgangsprofil fehlt' ?></td>
            <td><?= $rating ? ((int)$rating['cycle_id']?'Archiviert':'Ausgangswert') : '—' ?></td></tr>
            <?php endforeach ?>
        </tbody></table>
        <?php else: ?><p>Für die Diagnose liegen keine Daten vor.</p><?php endif ?>
        <?php if (!empty($footballWorld['sealed'])): ?>
        <h3>Saisonarchive</h3><table class="table"><thead><tr><th>Saison</th><th>Vereinsstände</th><th>Interne Finanzstände</th><th>Spielerstände</th><th>Bestätigte Ligawechsel</th><th>Archiviert</th></tr></thead><tbody>
            <?php foreach ($footballWorld['sealed'] as $row): ?><tr><td><a href="../?page=royal-football-database&amp;section=history&amp;cycle=<?= (int)$row['cycle_id'] ?>"><?= $esc($row['name']) ?></a></td>
                <td><?= (int)$row['clubs'] ?></td><td><?= (int)$row['finance'] ?></td><td><?= isset($row['players'])?(int)$row['players']:'—' ?></td><td><?= isset($row['moves'])?(int)$row['moves']:'—' ?></td><td><?= $esc(date('d.m.Y H:i',(int)$row['captured_at'])) ?></td></tr><?php endforeach ?>
        </tbody></table>
        <?php endif ?>
        <p><a href="?site=rmd-technology&amp;tab=configuration">Bewertungsfaktoren bearbeiten</a> ·
           <a href="?site=rmd-simulation-lab#rmd-lab-leagues">Simulation Lab</a> · <a href="?site=rmd-simulation-lab#rmd-lab-world-forecast">Mehrsaisonvergleich</a> ·
           <a href="../?page=public-world">Öffentliche Ansicht</a> ·
           <a href="../?page=royal-football-database">Royal Football Database</a> · <a href="../?page=royal-football-index">Royal Football Index</a></p>
    </section>
    <?php endif ?>
    <?php if ($feedback): ?><p role="status" class="alert <?= $error?'alert-error':'alert-success' ?>"><?= $esc($feedback) ?></p><?php endif ?>
    <?php if ($tab==='overview' || $tab==='technologies'): ?>
        <?php if ($tab==='overview'): ?>
            <div class="rt-tiles">
                <div><strong><?= count($entries) ?></strong> Technologien</div>
                <div><strong><?= $weekly || $counts ? array_sum($counts) : '–' ?></strong> Ereignisse</div>
                <div><strong><?= $counts['failed'] ?? ($weekly ? 0 : '–') ?></strong> Fehlgeschlagene Ereignisse</div>
                <div><strong><?= count($unmapped) ?></strong> Offene Ligazuordnungen</div>
            </div>
            <?php if ($weekly): ?>
                <section class="rt-card"><h2 class="rt-bar">Bis zu 150 letzte Ereignisse · 7 Tage</h2><div class="rt-body rt-chart">
                    <?php foreach ($weekly as $day=>$count): ?><div><strong><?= $count ?></strong>
                        <meter min="0" max="<?= max(1,max($weekly)) ?>" value="<?= $count ?>" aria-label="<?= $esc($day) ?>"></meter><small><?= $esc($day) ?></small></div><?php endforeach ?>
                </div></section>
            <?php endif ?>
        <?php endif ?>
        <?php if ($selected): ?>
            <article class="rt-card"><h2 class="rt-bar"><?= $esc($selected['name']) ?></h2><div class="rt-body">
                <p><?= $esc($selected['description']) ?></p>
                <?php if ($key==='playerevolution'): ?><p><a href="?site=rmd-technology&amp;tab=playerevolution">Entwicklungsvorschau und Konfiguration</a></p><?php endif ?>
                <p><?= $esc($selected['status']) ?> · Fassung <?= $esc($selected['version']) ?> · Stand <?= $esc($selected['updated']) ?></p>
                <p>Services: <?= $esc(implode(', ',$selected['services'])) ?></p><p>Ereignisse: <?= $esc(implode(', ',$selected['events']) ?: 'Keine in der Registry zugeordnet') ?></p>
                <p>Konfiguration im Technology Center: <?= $esc(implode(', ',$selected['config']) ?: 'Keine') ?></p>
            </div></article>
        <?php endif ?>
        <div class="rt-cards">
            <?php foreach ($entries as $id=>$row): ?><article class="rt-card"><h3 class="rt-bar"><i class="<?= $esc($row['icon']) ?>" aria-hidden="true"></i> <?= $esc($row['name']) ?></h3>
                <div class="rt-body"><p><?= $esc($row['summary']) ?></p><p><?= $esc($row['status']) ?> · <?= $esc($row['version']) ?></p>
                    <a href="?site=rmd-technology&amp;tab=technologies&amp;technology=<?= $esc($id) ?>">Details</a>
                </div></article><?php endforeach ?>
        </div>
    <?php elseif ($tab==='dependencies'): ?>
        <div class="rt-cards">
        <?php foreach ($entries as $id=>$row): ?><article class="rt-card"><h2 class="rt-bar"><?= $esc($row['name']) ?></h2>
            <div class="rt-body"><?php foreach ($row['dependencies'] as $dependency): ?><a href="?site=rmd-technology&amp;tab=technologies&amp;technology=<?= $esc($dependency) ?>"><?= $esc($entries[$dependency]['name']) ?></a><br><?php endforeach ?>
            <?php if (!$row['dependencies']): ?><p>Gemeinsame Stammdatenbasis</p><?php endif ?></div>
        </article><?php endforeach ?>
        </div>
    <?php elseif ($tab==='configuration'): ?>
        <article class="rt-card"><h2 class="rt-bar">WorldDynamics · Konfiguration</h2><div class="rt-body">
            <?php if (!$config['id']): ?><p>Die Migration 202612070001 steht aus.</p><?php else: ?>
            <form method="get" class="rt-actions"><input type="hidden" name="site" value="rmd-technology"><input type="hidden" name="tab" value="configuration">
                <label>Startwert einer Liga <select name="league">
                    <option value="">Nur Gewichtungen</option>
                    <?php foreach ($seeds as $row): ?><option value="<?= $esc($row['key']) ?>"<?= ($seed['key'] ?? '')===$row['key']?' selected':'' ?>><?= $esc($row['country'].' · '.$row['league_name']) ?></option><?php endforeach ?>
                </select></label><button class="btn" type="submit">Liga auswählen</button>
            </form>
            <form method="post">
                <?= acActionField($acCsrf) ?>
                <input type="hidden" name="revision" value="<?= (int)$config['id'] ?>">
                <div class="rt-sliders">
                <?php foreach (LeagueReputationService::FACTORS as $i=>$factor): ?>
                    <label><?= $esc($factor) ?> · bisher <?= $esc($config['weights'][$i]) ?> %
                        <input type="number" min="0" max="100" step=".01" required name="weights[]" value="<?= $esc($config['weights'][$i]) ?>">
                    </label>
                <?php endforeach ?>
                <label>Saisonobergrenze · bisher <?= $esc($config['season_cap']) ?> Punkte
                    <input type="number" min="0" max="100" step=".01" required name="season_cap" value="<?= $esc($config['season_cap']) ?>">
                </label></div>
                <?php if ($seed): ?>
                    <h3>Startwerte · <?= $esc($seed['league_name']) ?></h3>
                    <div class="rt-sliders"><?php foreach (LeagueReputationService::FACTORS as $i=>$factor): ?>
                        <label><?= $esc($factor) ?> · bisher <?= $esc($seed['factors'][$i]) ?>
                        <input type="number" min="0" max="100" step=".01" required name="seed[]" value="<?= $esc($seed['factors'][$i]) ?>"></label>
                    <?php endforeach ?></div>
                <?php endif ?>
                <p>Gespeicherte historische Wertungen behalten ihre Konfigurationsfassung.</p>
                <button class="btn btn-primary" type="submit" name="rmd_save_settings" value="1">Änderung bestätigen</button>
            </form>
            <?php endif ?>
        </div></article>
    <?php elseif ($tab==='events'): ?>
        <article class="rt-card"><h2 class="rt-bar">Ereignisse aus der bestehenden Warteschlange</h2><div class="rt-body">
            <p><a href="?site=domain-events">Ereignisdetails und kontrollierte Wiederholung öffnen</a></p>
            <?php foreach ($events as $row): ?><p><strong><?= $esc($row['event_type']) ?></strong> · #<?= (int)$row['id'] ?> · <?= $esc($row['status']) ?> · <?= (int)($row['attempts'] ?? 0) ?> Versuche · <?= $esc(date('d.m.Y H:i',(int)$row['created_at'])) ?>
                <?php if (!empty($row['last_error'])): ?><small> · Fehlerdetails in der Ereignisverwaltung</small><?php endif ?></p><?php endforeach ?>
        </div></article>
    <?php elseif ($tab==='quality' || $tab==='health'): ?>
        <article class="rt-card"><h2 class="rt-bar"><?= $esc($tabLabels[$tab]) ?></h2><div class="rt-body">
            <p><a href="?site=rmd-data-quality">Datenqualitätszentrum</a> · <a href="?site=system-diagnostics">Systemdiagnose</a></p>
            <p>Zuordnungen der Ligastartwerte: <?= count($seeds)-count($unmapped) ?> von <?= count($seeds) ?> erkannt.</p>
            <ul><?php foreach ($unmapped as $row): ?><li><?= $esc($row['country'].' · '.$row['league_name']) ?></li><?php endforeach ?></ul>
            <?php foreach ($missing as $id=>$files): if (!$files) continue; ?><p><?= $esc($entries[$id]['name'].': '.implode(', ',$files)) ?></p><?php endforeach ?>
            <p>Integrationsprüfungen stehen bei den Technologien und in der Projekt-Roadmap.</p>
        </div></article>
    <?php elseif ($tab==='history'): ?>
        <article class="rt-card"><h2 class="rt-bar">Konfigurationshistorie</h2><div class="rt-body">
            <?php if ($config['id']): foreach (RmdSpotlightService::query($db,'SELECT * FROM rmd_league_reputation_config ORDER BY id DESC LIMIT 50',[]) as $row): ?>
                <p><strong>Fassung <?= (int)$row['id'] ?></strong> · <?= $esc(date('d.m.Y H:i',(int)$row['created_at'])) ?> · Admin <?= (int)$row['changed_by'] ?> · <?= $esc($row['weights']) ?> · ±<?= $esc($row['season_cap']) ?> Punkte</p>
            <?php endforeach; endif ?>
        </div></article>
    <?php endif ?>
    <p><a href="?site=rmd-simulation-lab#rmd-lab-leagues">RMD Simulation Lab öffnen →</a> · <a href="../?page=today-in-ftg">Football World öffnen →</a></p>
</section>
