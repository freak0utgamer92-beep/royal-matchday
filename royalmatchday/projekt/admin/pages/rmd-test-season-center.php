<?php

if (empty($admin['r_admin']) || !empty($admin['r_demo'])) {
    http_response_code(403);
    return;
}

require_once BASE_FOLDER.'/classes/services/RmdTestSeasonCenter.class.php';
require_once BASE_FOLDER.'/classes/services/RmdSeasonExecution.class.php';

$url = static fn(array $params = []): string => '?'.http_build_query(['site'=>'rmd-test-season-center']+$params);
$date = static fn($value): string => $value ? RmdCompetitionTimes::day((int)$value)->format('d.m.Y H:i') : 'Offen';
$format = static fn($value): string => number_format((int)$value, 0, ',', '.');
$installed = RmdTestSeasonCenter::installed($db);
$feedback='';
$tabs = [
    'overview'=>'Übersicht', 'world'=>'Testwelt', 'config'=>'Testlauf konfigurieren',
    'calendar'=>'Saisonkalender', 'run'=>'Saisonprobelauf', 'checks'=>'Systemprüfung', 'archive'=>'Testarchiv',
];
$tab = is_string($_GET['section'] ?? null) ? $_GET['section'] : 'overview';
if (!isset($tabs[$tab])) $tab = 'overview';
$error = '';
$reportId = (int)($_GET['report'] ?? 0);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action=$_POST['run_action']??'';
    if (!$installed || empty($acCsrf) || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        http_response_code(403);
        echo '<p role="alert">Die Vorprüfung ist für diese Anfrage nicht freigegeben.</p>';
        return;
    }
    try {
        if ($action==='release_testworld') {
            RmdTestSeasonCenter::releaseInstallation($db,(int)$admin['id']);
            $tab='world';
            $feedback='Die Testdatenbank ist freigegeben. Alle Profiligen können jetzt aufgefüllt werden.';
        } elseif (in_array($action,['budget_preview','budget_apply'],true)) {
            $tab='world';
            $testEnvKey=RmdTestSeasonCenter::databaseName($db);
            if ($action==='budget_preview') {
                $testClubIds=array_map('intval',is_array($_POST['club_ids']??null)?$_POST['club_ids']:[]);
                $testBudgetRows=array_filter(RmdClubInitialization::eligibleTestClubs($db),
                    static fn($row)=>in_array((int)$row['id'],$testClubIds,true));
                if (!$testBudgetRows) throw new DomainException('Bitte mindestens einen geeigneten Testverein auswählen.');
                $_SESSION['rmd_test_opening_budget']=['db'=>$testEnvKey,'token'=>bin2hex(random_bytes(16)),
                    'budget'=>RmdClubInitialization::budget(),'rows'=>$testBudgetRows];
            } else {
                $testDraft=$_SESSION['rmd_test_opening_budget']??null;
                if (!$testDraft || $testDraft['db']!==$testEnvKey || !hash_equals($testDraft['token'],(string)($_POST['budget_token']??''))) {
                    throw new DomainException('Bitte die Startbudget-Vorschau erneut berechnen.');
                }
                $count=RmdClubInitialization::prepareTestClubs($db,array_column($testDraft['rows'],'finanz_budget','id'),
                    $testDraft['budget'],(int)$admin['id']);
                unset($_SESSION['rmd_test_opening_budget']);
                $feedback=$count.' Testvereine initialisiert.';
            }
        } elseif ($action==='assign_youth') {
            $tab='world';
            $nation=is_string($_POST['nation']??null)?$_POST['nation']:'';
            if (!in_array($nation,array_column(RmdYouthCompetitionPlan::leagues($db),'land'),true)) {
                throw new DomainException('Bitte ein Land mit eingerichteter Jugendliga auswählen.');
            }
            $plan=RmdYouthCompetitionPlan::prepare($db,$nation,RmdTestSeasonCenter::seasonTimestamp($db),true);
            $feedback=$nation.' · '.($plan['added']??0).' neu zugeordnet · '.($plan['reserved']??0).' für die erste Saison vorgemerkt.';
            if (!empty($plan['fixed'])) $feedback.=' Die laufende Saison oder der Spielplan ist bereits verbindlich.';
            if (!empty($plan['waiting'])) $feedback.=' '.count($plan['waiting']).' Mannschaften warten auf einen freien Platz.';
        } elseif ($action==='cleanup_test_leagues') {
            $reportId=(int)($_POST['report_id']??$reportId);
            $tab=$reportId?'archive':'world';
            if (($_POST['confirm_test_league_cleanup']??'')!=='1'
                || !DatabaseMigrationService::isMigrationApplied($db,RmdTestLeagueCleanup::MIGRATION)
                || ($reportId && (!RmdTestSeasonCenter::report($db,$reportId) || RmdTestSeasonCenter::reportUsed($db,$reportId)))) {
                throw new DomainException('Bitte die Testligen-Bereinigung für eine ungenutzte Vorprüfung bestätigen.');
            }
            $cleanup=RmdTestLeagueCleanup::apply($db,true);
            if ($reportId) JobSchedulerService::withExclusiveDispatch($db,static fn()=>RmdTestSeasonCenter::work($db,$reportId));
            $feedback=$cleanup['removed'].' überschüssige Vereinszuordnungen aus den Testligen entfernt.';
            if (!empty($cleanup['cancelled'])) $feedback.=' Veraltete Generatoraufträge beendet: #'.implode(', #',$cleanup['cancelled']).'.';
            if ($cleanup['blocked']) $error=implode(' ',$cleanup['blocked']);
        } elseif ($action==='run_preflight') {
            $tab='archive';
            $reportId=(int)($_POST['report_id']??0);
            if ($reportId<1 || !RmdTestSeasonCenter::report($db,$reportId) || RmdTestSeasonCenter::reportUsed($db,$reportId)) {
                throw new DomainException('Bitte eine Vorprüfung ohne gestarteten Probelauf auswählen.');
            }
            JobSchedulerService::withExclusiveDispatch($db,static fn()=>RmdTestSeasonCenter::work($db,$reportId));
        } elseif ($action==='delete_preflight') {
            $tab='archive';
            $reportId=(int)($_POST['report_id']??0);
            if (($_POST['confirm_delete_preflight']??'')!=='1') throw new DomainException('Bitte das Löschen der Vorprüfung bestätigen.');
            RmdTestSeasonCenter::deleteUnusedReport($db,$reportId);
            $reportId=0;
            $feedback='Die Vorprüfung wurde gelöscht.';
        } elseif ($action==='activate_preflight_evolution') {
            $tab='archive';
            $reportId=(int)($_POST['report_id']??0);
            if (($_POST['confirm_evolution']??'')!=='1' || !$reportId || !RmdTestSeasonCenter::report($db,$reportId)) {
                throw new DomainException('Bitte die Freigabe der Spielerentwicklung für diese Spielwelt bestätigen.');
            }
            JobSchedulerService::withExclusiveDispatch($db,static function()use($db,$admin,$reportId) {
                if (RmdTestSeasonCenter::reportUsed($db,$reportId)) throw new DomainException('Diese Vorprüfung wurde bereits verwendet.');
                PlayerEvolutionCycleService::activate($db,(int)$admin['id']);
                RmdTestSeasonCenter::work($db,$reportId);
            });
            $feedback='PlayerEvolution wurde aktiviert und die Vorprüfung aktualisiert.';
        } elseif ($action==='start') {
            $tab='run';
            if (($_POST['confirm_test_run']??'')!=='1') throw new DomainException('Bitte den schreibenden Probelauf in dieser Spielwelt bestätigen.');
            RmdTestSeasonRun::start($db,(int)($_POST['report_id']??0));
        } elseif ($action==='install_realtime_migration') {
            $tab='run';
            if (empty($admin['r_admin']) || !empty($admin['r_demo']) || !RmdTestSeasonRun::enabled($db)) {
                throw new DomainException('Bitte die Migration als Administrator ausführen.');
            }
            JobSchedulerService::withExclusiveDispatch($db,static fn()=>DatabaseMigrationService::executeMigration(
                $db,RmdTestSeasonRun::REALTIME_MIGRATION,(int)$admin['id']));
            if (!DatabaseMigrationService::isMigrationApplied($db,RmdTestSeasonRun::REALTIME_MIGRATION)) {
                throw new DomainException('Die Migration konnte nicht angewendet werden. Bitte das Migrationsprotokoll prüfen.');
            }
            $feedback='Die Umschaltung auf Echtzeit ist verfügbar.';
        } elseif ($action==='switch_realtime') {
            $tab='run';
            if (empty($admin['r_admin']) || !empty($admin['r_demo']) || ($_POST['confirm_realtime']??'')!=='1') {
                throw new DomainException('Bitte die Übernahme als Administrator bestätigen.');
            }
            RmdTestSeasonRun::switchToRealtime($db);
            $feedback='Der bestehende Lauf folgt jetzt der Echtzeit und dem vorhandenen Spielplan.';
        } elseif (in_array($action,['pause','resume','retry','recover','cancel'],true)) {
            $tab='run';
            if ($action==='recover' && ($_POST['confirm_recover']??'')!=='1') throw new DomainException('Bitte die sichere Prüfung des gespeicherten Arbeitsstands bestätigen.');
            if ($action==='retry' && ($_POST['confirm_retry']??'')!=='1') throw new DomainException('Bitte die Wiederholung nach Prüfung des letzten Jobs bestätigen.');
            if ($action==='cancel' && ($_POST['confirm_cancel']??'')!=='1') throw new DomainException('Bitte den Abbruch bestätigen.');
            RmdTestSeasonRun::control($db,$action);
        } elseif ($action==='save_schedule' || $action==='preflight') {
            $tab='config';
            $testDraft=array_intersect_key($_POST,
                array_flip(['name','cycle','seasons','mode','seed','stop_target','description','start_date','rounds','interval_days','winter_days','summer_days','scope','league_date','league_time','youth_date','youth_time','scheduler_inherited']));
            $_SESSION['rmd_test_season_schedule'][RmdTestSeasonCenter::databaseName($db)][(int)$admin['id']]=$testDraft;
            RmdTestSeasonCenter::storeConfiguration($db,(int)$admin['id'],$testDraft);
            if ($action==='save_schedule') {
                $feedback='Die Eingaben für diesen Testlauf wurden gespeichert.';
            } else {
                $reportId = RmdTestSeasonCenter::enqueue($db, (int)$admin['id'], $_POST);
                $tab = 'archive';
            }
        } else {
            throw new DomainException('Unbekannte Aktion für den Testlauf.');
        }
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    }
}
$cycles = $installed ? RmdTestSeasonCenter::cycles($db) : [];
$open = array_filter($cycles, static fn($cycle) => !in_array($cycle['status'], ['completed','cancelled'], true));
$cycleId = (int)($_GET['cycle'] ?? $_POST['cycle'] ?? $open[array_key_first($open)]['id'] ?? $cycles[0]['id'] ?? 0);
$cycle = array_column($cycles, null, 'id')[$cycleId] ?? null;
$audit = $installed && in_array($tab, ['overview','world','calendar','checks'], true)
    ? RmdTestSeasonCenter::inspect($db,$cycle) : null;
$selectedReport=$installed && $reportId?RmdTestSeasonCenter::report($db,$reportId):null;
$reportResult=!empty($selectedReport['result'])?json_decode($selectedReport['result'],true,64,JSON_THROW_ON_ERROR):[];
if ($tab==='calendar' && $selectedReport && ($reportResult['calendar_version']??0)<RmdTestSeasonCenter::CALENDAR_VERSION
    && !RmdTestSeasonCenter::reportUsed($db,$reportId)) {
    $calendarSchedule=json_decode($selectedReport['options'],true,64,JSON_THROW_ON_ERROR)['schedule']??null;
    if ($calendarSchedule) $reportResult=RmdTestSeasonCenter::scheduleAudit($db,$calendarSchedule);
}
$draftAudit=null;
if ($installed && $tab==='checks' && !$selectedReport) {
    $draft=RmdTestSeasonCenter::storedConfiguration($db,(int)$admin['id'])
        ?:($_SESSION['rmd_test_season_schedule'][RmdTestSeasonCenter::databaseName($db)][(int)$admin['id']]??[]);
    if (($draft['cycle']??'')==='new') {
        try {
            $draftAudit=RmdTestSeasonCenter::scheduleAudit($db,RmdTestSeasonCenter::configuration($db,$draft));
        } catch (DomainException $exception) {
            $draftAudit=['blockers'=>[$exception->getMessage()],'warnings'=>[]];
        }
    }
}
$inspectionCalendar=$reportResult['calendar']??[];
$publishedCalendar=$installed && $tab==='calendar' && $cycleId?RmdTestSeasonCenter::publishedCalendar($db,$cycleId):[];
$showPublished=$publishedCalendar && !$reportId;
$calendarRows=$showPublished?$publishedCalendar:$inspectionCalendar;
$states = ['queued'=>'Vorgemerkt','ready'=>'Startbereit', 'blocked'=>'Simulationsstart blockiert', 'failed'=>'Vorprüfung fehlgeschlagen'];
$fields = [
    'leagues'=>'Profiligen', 'nations'=>'Nationseinträge', 'clubs'=>'Aktive Profivereine',
    'leagues_without_clubs'=>'Ligen ohne aktive Vereine',
    'without_pro'=>'Vereine mit weniger als 11 Profis',
    'without_youth'=>'Vereine mit weniger als 11 U20-Jugendspielern',
];
?>
<style>
.rmd-test-season-nav{display:flex;flex-wrap:wrap;gap:.45rem;margin:1rem 0}
.rmd-test-season-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr));gap:.75rem}
.rmd-test-season-stats div{padding:.75rem;border:1px solid var(--ac-border,#cbd6e6);border-radius:.5rem}
.rmd-test-season-stats dd{margin:0;font-size:1.55rem;font-weight:650}
</style>

<section class="ac-settings-card">
    <h1>RMD Test Season Center</h1>
    <p>Vorbereitung und Prüfung automatisierter Mehrsaisonläufe.</p>
    <?php if ($feedback): ?><p role="status"><?= acEsc($feedback) ?></p><?php endif ?>
    <?php if (!$installed): ?>
        <p role="status">Für die Vorprüfung fehlt <a href="?site=database-migrations#rmd-migrations">Migration <?= RmdTestSeasonCenter::MIGRATION ?></a>.</p>
    <?php else: ?>
        <p role="status"><strong>Test Season Center verfügbar.</strong> Es verwendet die Spielwelt dieser Installation.</p>
        <?php if (!RmdTestSeasonRun::enabled($db)): ?><p>Für den schreibenden Probelauf fehlen noch <a href="?site=database-migrations">Migrationen für Saisonbetrieb, Vereinsschutz oder Jobsteuerung</a>.</p><?php endif ?>
    <?php endif ?>
</section>
<?php if (!$installed) return; ?>

<nav class="rmd-test-season-nav" aria-label="Test Season Center">
    <?php foreach ($tabs as $key=>$label): ?>
        <a class="btn <?= $tab===$key ? 'btn-primary' : 'btn-secondary' ?>"
            href="<?= acEsc($url(['section'=>$key,'cycle'=>$cycleId]+($reportId && in_array($key,['calendar','checks','archive'],true)?['report'=>$reportId]:[]))) ?>" <?= $tab===$key ? 'aria-current="page"' : '' ?>><?= acEsc($label) ?></a>
    <?php endforeach ?>
</nav>

<?php if ($tab==='run'):
    $current=RmdTestSeasonRun::current($db);
    $runnerEnabled=RmdTestSeasonRun::enabled($db);
    $runProgress=$current?RmdTestSeasonRun::progress($db,$current):null;
    $draws=$current && FmtvService::ready($db)?FmtvService::rows($db,"SELECT F.competition,F.round_name,F.status,F.scheduled_at,F.last_error
        FROM fmtv_show F JOIN saison S ON S.id=F.season_id WHERE S.season_cycle_id=? AND F.mode='official'
        ORDER BY (F.status IN ('scheduled','live')) DESC,F.scheduled_at DESC,F.id DESC LIMIT 25",[(int)$current['cycle_id']]):[];
    $runStates=['running'=>'Läuft','paused'=>'Pausiert','completed'=>'Testsaisons abgeschlossen','interrupted'=>'Unterbrochen','cancelled'=>'Abgebrochen'];
    ?>
    <section class="ac-settings-card">
        <h2>Saisonprobelauf</h2>
        <?php $realtime=RmdTestSeasonRun::isRealtime($current); ?>
        <p><?= $realtime?'Der Probebetrieb folgt der realen Uhrzeit und den gespeicherten Terminen.':'Ein älterer Teststand ist gespeichert. Zur Fortsetzung ist die Umstellung auf Echtzeit erforderlich.' ?></p>
        <?php if (!empty($feedback)): ?><p role="status"><?= acEsc($feedback) ?></p><?php endif ?>
        <?php if ($error): ?><p role="alert"><?= acEsc($error) ?></p><?php endif ?>
        <?php if (!$runnerEnabled): ?>
            <p>Der Probelauf benötigt die Migrationen <?= RmdTestSeasonRun::MIGRATION ?>, 202612120005 und 202612120006 sowie einen eingerichteten Job Runner.</p>
        <?php endif ?>
        <?php if ($current): ?>
            <div id="rmd-test-live">
            <?php $calendarProgress=RmdTestSeasonRun::publicProgress($db,$current); ?>
            <p><strong><?= acEsc($runStates[$current['state']]??$current['state']) ?></strong> · Testsaisons abgeschlossen <?= (int)$current['completed'] ?> von <?= (int)$current['planned'] ?> · <?= $realtime?'Echtzeit':'Spielweltzeit' ?> <?= acEsc($date($calendarProgress['virtual_at'])) ?></p>
            <?php if ($realtime && $current['state']==='running'): ?>
                <?php
                $testPreview=rawurlencode(adminPreviewToken((int)$admin['id']));
                $testRoot=getConfig('context_root')?:'/';
                ?>
                <p><a class="btn btn-primary" href="<?= acEsc($testRoot.'?page=home&admin_preview='.$testPreview) ?>">Spielwelt live öffnen</a>
                    <a class="btn" href="<?= acEsc($testRoot.'?page=todaysmatches&admin_preview='.$testPreview) ?>">Heutige Spiele</a>
                    <a class="btn" href="<?= acEsc($testRoot.'?page=results&admin_preview='.$testPreview) ?>">Ergebnisse und Spielplan</a>
                    <?php if ($runProgress['next_fixture']): ?> · Nächster offener Anstoß <?= acEsc($date($runProgress['next_fixture'])) ?> Uhr<?php endif ?>
                </p>
            <?php elseif (!$realtime && $runnerEnabled && !empty($admin['r_admin']) && empty($admin['r_demo'])
                && in_array($current['state'],['running','paused','interrupted'],true) && !$current['claimed_job']): ?>
                <?php if (DatabaseMigrationService::isMigrationApplied($db,RmdTestSeasonRun::REALTIME_MIGRATION)): ?>
                    <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>">
                        <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                        <label><input type="checkbox" name="confirm_realtime" value="1" required> Vorhandenen Spielstand übernehmen und zukünftige Termine beibehalten</label>
                        <button class="btn btn-primary" name="run_action" value="switch_realtime">In Echtzeit weiterführen</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>">
                        <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                        <button class="btn" name="run_action" value="install_realtime_migration">Echtzeit-Probebetrieb vorbereiten</button>
                    </form>
                <?php endif ?>
            <?php endif ?>
            <progress max="100" value="<?= acEsc($calendarProgress['percent']) ?>" aria-label="Fortschritt des Saisonkalenders" style="width:100%;accent-color:#b52330"></progress>
            <p><strong><?= number_format($calendarProgress['percent'],1,',','.') ?> %</strong> Gesamtfortschritt · <?= number_format($calendarProgress['season_percent'],1,',','.') ?> % aktuelle Testsaison
            </p>
            <?php if ($calendarProgress['state']==='running' && $calendarProgress['phase']==='preparing'): ?>
                <p><strong>Saison wird vorbereitet.</strong> <?= $calendarProgress['prepared'] ?> von <?= $calendarProgress['expected'] ?> Ligaspielplänen erstellt. Pokal- und Jugendspielpläne folgen vor Simulationsbeginn.</p>
            <?php endif ?>
            <?php if ($calendarProgress['stale']): ?><p role="alert">Seit mehr als fünf Minuten kein gespeicherter Fortschritt. Der Job kann noch laufen. <a href="?site=job-scheduler">Job Runner und Laufprotokoll prüfen</a>.</p><?php endif ?>
            <p>Letzter gespeicherter Fortschritt <?= acEsc($date($calendarProgress['updated_at'])) ?> · Letzter erfolgreicher zentraler Aufruf <?= acEsc($date($calendarProgress['heartbeat'])) ?> · Aktueller Job <?= acEsc($calendarProgress['claimed_job']??'Keiner') ?> · <?= $format($runProgress['job_metrics']['jobs']??0) ?> protokollierte Jobläufe · <?= $format($runProgress['job_metrics']['successful']??0) ?> erfolgreich</p>
            <p><?= $format($runProgress['played']) ?> abgeschlossene Begegnungen dieser Saison
                <?php if ($runProgress['last_job']): ?> · Letzter abgeschlossener Job <?= acEsc($runProgress['last_job']['job_id']) ?><?php endif ?>
            </p>
            <?php if ($runProgress['last_job_error']): ?><p role="alert"><?= acEsc($runProgress['last_job_error']) ?></p><?php endif ?>
            <p><?= acEsc($runProgress['season']) ?> · <?= $format($runProgress['jobs']) ?> eingeplante Jobs
                <?php if ($runProgress['elapsed']!==null): ?> · <?= $format($runProgress['elapsed']) ?> Sekunden Echtzeit · <?= $format($runProgress['job_metrics']['failed']) ?> fehlgeschlagene Jobläufe<?php endif ?></p>
            <?php if ($realtime && (int)$current['cycle_id']>0): $integrity=RmdTestSeasonRun::calendarIntegrity($db,(int)$current['cycle_id'],time()); ?>
                <?php if ((int)$integrity['early']>0): ?><p role="alert"><?= (int)$integrity['early'] ?> zukünftige Begegnungen enthalten bereits Berechnungsdaten. Bitte den gespeicherten Spielstand prüfen.</p><?php endif ?>
                <?php if (RefereeDataService::isEnabled() && (int)$integrity['referees']>0): ?><p role="alert"><?= (int)$integrity['referees'] ?> Begegnungen in den nächsten 24 Stunden haben noch keine Schiedsrichterzuordnung.</p><?php endif ?>
            <?php endif ?>
            <?php if ($current['last_error']): ?><p role="alert"><?= acEsc($current['last_error']) ?></p><?php endif ?>
            <?php if ($runnerEnabled && $realtime && in_array($current['state'],['running','paused'],true)): ?>
                <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>" data-ac-confirmation-form>
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <button class="btn btn-primary" name="run_action" value="<?= $current['state']==='running'?'pause':'resume' ?>"><?= $current['state']==='running'?'Pausieren':'Fortsetzen' ?></button>
                </form>
            <?php endif ?>
            <?php if ($runnerEnabled && $realtime && $current['state']==='interrupted' && (!$current['claimed_job'] || in_array($current['claimed_job'],['sim',SeasonMaintenanceService::JOB],true))): ?>
                <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>" data-ac-confirmation-form>
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <label class="d-block"><input type="checkbox" name="confirm_retry" value="1" required> Ich habe den unterbrochenen Job geprüft.</label>
                    <button class="btn btn-primary mt-2" name="run_action" value="retry">Am selben Zeitpunkt erneut versuchen</button>
                </form>
            <?php endif ?>
            <?php if ($runnerEnabled && in_array($current['state'],['running','paused','interrupted'],true)): ?>
                <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>" data-ac-confirmation-form>
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <label class="d-block"><input type="checkbox" name="confirm_cancel" value="1" required> Lauf im aktuellen Stand beenden</label>
                    <button class="btn btn-secondary" name="run_action" value="cancel">Testlauf abbrechen</button>
                </form>
            <?php endif ?>
            <?php if ($calendarProgress['stale'] && $runnerEnabled): ?>
            <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>">
                <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                <label><input type="checkbox" name="confirm_recover" value="1" required> Arbeitsstand und Jobsperren prüfen</label>
                <button class="btn btn-primary" name="run_action" value="recover">Stillstand sicher prüfen</button>
            </form>
            <?php endif ?>
            <p><a href="?site=job-scheduler">Job Runner öffnen</a> · <a href="?site=jobs">Jobverwaltung</a> · <a href="?site=clearcache">Cache-Verwaltung</a></p>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Wettbewerb</th><th>Abgeschlossen</th><th>Ausstehend</th></tr></thead><tbody>
                <?php foreach ($runProgress['matches'] as $entry):
                    $label=$entry['cup']?:($entry['spieltyp']==='Ligaspiel'?($entry['reserve']?'Reserveligen':($entry['background']?'Hintergrundligen':'Aktive Ligen')):$entry['spieltyp']);
                ?>
                    <tr><th scope="row"><?= acEsc($label) ?></th><td><?= $format($entry['played']) ?></td>
                        <td><?= $format($entry['total']-$entry['played']) ?></td></tr>
                <?php endforeach ?>
                <?php foreach ($runProgress['youth_groups'] as $entry): ?>
                    <tr><th scope="row"><?= $entry['international']?'UEFA Youth League':'Nationale Jugendwettbewerbe' ?></th><td><?= $format($entry['played']) ?></td><td><?= $format($entry['total']-$entry['played']) ?></td></tr>
                <?php endforeach ?>
                <?php if (!$runProgress['youth_groups']): ?><tr><th scope="row">Jugendwettbewerbe</th><td colspan="2">Noch keine Begegnungen erzeugt</td></tr><?php endif ?>
                </tbody></table></div>
            </div><p id="rmd-test-live-error" role="status" hidden></p>
            <script>
            (()=>{const tick=async()=>{
                try {
                    const response=await fetch(location.href,{cache:'no-store'});
                    if (!response.ok) throw new Error('Statusabruf');
                    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
                    const next=doc.querySelector('#rmd-test-live'),current=document.querySelector('#rmd-test-live');
                    if (!next||!current) throw new Error('Status nicht erreichbar');
                    if (!current.contains(document.activeElement)) current.replaceWith(next);
                    document.querySelector('#rmd-test-live-error').hidden=true;
                } catch (_) {const error=document.querySelector('#rmd-test-live-error');error.textContent='Live-Status vorübergehend nicht erreichbar.';error.hidden=false;}
                finally {setTimeout(tick,15000);}
            };setTimeout(tick,15000);})();
            </script>
            <?php if ($draws): ?>
                <h3>fmTV-Auslosungen dieser Saison</h3>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>Wettbewerb</th><th>Runde</th><th>Sendetermin</th><th>Status</th></tr></thead>
                    <tbody><?php foreach ($draws as $draw): ?>
                        <tr><th scope="row"><?= acEsc($draw['competition']) ?></th><td><?= acEsc($draw['round_name']) ?></td>
                        <td><?= acEsc($date($draw['scheduled_at'])) ?></td><td><?= acEsc(match($draw['status']) {
                            'scheduled'=>'Geplant','live'=>'Auf Sendung','finished'=>'Veröffentlicht','cancelled'=>'Abgesagt',default=>$draw['status']
                        }) ?><?php if ($draw['last_error']): ?> · <?= acEsc($draw['last_error']) ?><?php endif ?></td></tr>
                    <?php endforeach ?></tbody>
                </table></div>
            <?php endif ?>
            <?php if ($runProgress['protection']): $protection=$runProgress['protection']; ?>
                <p><?= $format($protection['clubs']) ?> geschützte Vereine · <?= $format($protection['payments']) ?> vom System bezahlte Verbandssteuern in dieser Saison (<?= $format($protection['tax']) ?> €)</p>
            <?php endif ?>
            <?php if (!empty($runProgress['economy']['clubs'])): ?>
                <h3>Vereinsbudgets und Prämien</h3>
                <?php if ($runProgress['economy']['rewards']!==null): ?><p>Gebuchte Wettbewerbsprämien dieser Saison
                    <?= $format($runProgress['economy']['rewards']['total']['amount']) ?> €.</p>
                    <ul><?php $rewardLabels=['league_match'=>'Ligaspielprämien','league'=>'Platzierungsprämien','league_promotion'=>'Profi-Aufstieg',
                        'national_cup'=>'Nationale Pokalprämien','international'=>'Internationale Prämien','youth_league'=>'Jugendmeisterschaft',
                        'youth_promotion'=>'Jugend-Aufstieg','reserve_league'=>'Reserveprämien','reserve_promotion'=>'Reserve-Aufstieg',
                        'youth_international'=>'Youth League'];
                    foreach ($runProgress['economy']['rewards']['types'] as $item): ?>
                        <li><?= acEsc($rewardLabels[$item['type']]??'Weitere Wettbewerbsvergütungen') ?> · <?= $format($item['amount']) ?> €</li>
                    <?php endforeach ?></ul>
                <?php endif ?>
                <div class="table-responsive"><table class="table"><thead><tr><th>Liga</th><th>Betrieb</th><th>Kontostände</th><th>Davon managerlos</th></tr></thead><tbody>
                    <?php foreach ($runProgress['economy']['clubs'] as $entry): ?>
                        <tr><th scope="row"><?= acEsc($entry['name']) ?></th><td><?= $entry['visibility_mode']==='background'?'Hintergrund':'Aktiv' ?></td>
                        <td><?= $format($entry['balance']) ?> €</td><td><?= $format($entry['free_balance']) ?> €</td></tr>
                    <?php endforeach ?>
                </tbody></table></div>
            <?php endif ?>
            <?php if ($runProgress['stadium']): ?>
                <p><?= $format(count($runProgress['stadium'])) ?> Stadionbilanzen · <?= $format(count(array_filter($runProgress['stadium'],static fn($row)=>$row['factors']!==null))) ?> automatische Bewertungen</p>
            <?php endif ?>
        <?php else: ?>
            <p>Der Start erfolgt aus der Vorprüfung. Die Ausgangssaison kann direkt im Test Season Center geplant werden.</p>
            <a href="<?= acEsc($url(['section'=>'archive'])) ?>">Testarchiv öffnen</a>
        <?php endif ?>
        <p><a href="<?= acEsc($url(['section'=>'run'])) ?>">Status aktualisieren</a>
        <?php if ($current && $current['state']==='running'): ?> · <a href="?site=job-scheduler">Job Runner prüfen</a><?php endif ?></p>
    </section>
<?php endif ?>

<?php if (in_array($tab, ['overview','calendar','checks'], true) && $cycles): ?>
    <form method="get" class="ac-settings-card">
        <input type="hidden" name="site" value="rmd-test-season-center">
        <input type="hidden" name="section" value="<?= acEsc($tab) ?>">
        <label for="rmd-ts-cycle">Spielwelt-Saison</label>
        <select class="form-select" name="cycle" id="rmd-ts-cycle">
            <?php foreach ($cycles as $item): ?>
                <option value="<?= (int)$item['id'] ?>" <?= $cycleId===(int)$item['id']?'selected':'' ?>><?= acEsc($item['name']) ?></option>
            <?php endforeach ?>
        </select>
        <button class="btn btn-secondary mt-2">Saison anzeigen</button>
    </form>
<?php endif ?>

<?php if ($tab==='world' && RmdYouthCompetitionPlan::integrityReady($db)): ?>
    <section class="ac-settings-card">
        <h2>Nationale Jugendzuordnung</h2>
        <p>Vor der ersten Saison speichert die automatische Zuordnung konkrete Staffelplätze als Vormerkungen.</p>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Nation</th><th>Jugendligen</th><th>Profivereine</th><th>Jugendmannschaften</th><th>Aktion</th></tr></thead>
            <tbody><?php foreach (array_unique(array_column(RmdYouthCompetitionPlan::leagues($db),'land')) as $nation):
                $teams=array_filter(RmdYouthCompetitionPlan::clubs($db,$nation),static fn($club)=>(int)$club['status']===1);
                $youth=count(array_filter($teams,static fn($club)=>$club['has_squad']||$club['has_youth_team'])); ?>
                <tr><th scope="row"><?= acEsc($nation) ?></th><td><?= count(RmdYouthCompetitionPlan::leagues($db,$nation)) ?></td>
                    <td><?= count($teams) ?></td><td><?= $youth ?></td>
                    <td><form method="post" action="<?= acEsc($url(['section'=>'world'])) ?>" data-ac-confirmation-form>
                       <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                       <input type="hidden" name="nation" value="<?= acEsc($nation) ?>">
                       <button class="btn btn-secondary" name="run_action" value="assign_youth">Automatisch zuordnen</button>
                    </form></td></tr>
            <?php endforeach ?></tbody>
        </table></div>
        <a href="?site=youth-league-generator">Manuelle Jugendzuordnungen öffnen</a>
    </section>
<?php endif ?>

<?php if ($tab==='world' && $audit['generator_ready']): ?>
    <section class="ac-settings-card" id="rmd-testworld-quick">
        <h2>Vereine und U19-Kader für die Testwelt</h2>
        <?php require __DIR__.'/../includes/testworld-quick.php'; ?>
    </section>
<?php endif ?>

<?php if ($tab === 'overview' || $tab === 'world'): ?>
    <?php if ($tab==='world' && DatabaseMigrationService::isMigrationApplied($db,RmdTestLeagueCleanup::MIGRATION)): ?>
        <section class="ac-settings-card">
            <h2>Teilnehmergrößen der Testligen</h2>
            <p>Überzählige Vereine ohne Manager oder aktive Reserve werden aus ihrer Liga entfernt und archiviert. Die bestätigte Bereinigung beendet offene Generatoraufträge und berücksichtigt auch importierte Vereine in Championship und Segunda División.</p>
            <form method="post" action="<?= acEsc($url(['section'=>'world'])) ?>">
                <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                <label><input type="checkbox" name="confirm_test_league_cleanup" value="1" required> Bereinigung dieser Testligen bestätigen (einschließlich überzähliger importierter Vereine in Championship und Segunda División)</label>
                <button class="btn btn-primary" name="run_action" value="cleanup_test_leagues">Testligen bereinigen</button>
            </form>
        </section>
    <?php endif ?>
    <section class="ac-settings-card">
        <h2>Testwelt</h2>
        <?php if ($audit['generator_ready']): ?>
            <dl class="rmd-test-season-stats">
                <?php foreach ($fields as $key=>$label): ?>
                    <div><dt><?= acEsc($label) ?></dt><dd><?= $format($audit['world'][$key]) ?></dd></div>
                <?php endforeach ?>
            </dl>
            <div class="rmd-test-season-nav">
                <?php if (RmdTestWorldService::quickAvailable($db) && $tab==='world'): ?>
                    <button class="btn btn-primary" type="submit" form="rmd-testworld-quick-form" id="rmd-testworld-start"><?= $quickPending?'Auftrag fortsetzen':'Vereine und Kader ergänzen' ?></button>
                <?php elseif (RmdTestWorldService::quickAvailable($db)): ?>
                    <a class="btn btn-primary" href="<?= acEsc($url(['section'=>'world'])) ?>#rmd-testworld-quick">Vereine und Kader ergänzen</a>
                <?php else: ?>
                    <a class="btn btn-secondary" href="<?= acEsc($url(['section'=>'world'])) ?>#rmd-testworld-quick">Status der Testwelt-Generierung</a>
                <?php endif ?>
                <a class="btn btn-secondary" href="?site=playersgenerator">Profis generieren</a>
            </div>
        <?php else: ?>
            <p>Der Testwelt-Generator benötigt die ausstehenden Generator-Migrationen und das vollständige Spielerschema.</p>
        <?php endif ?>
    </section>
<?php endif ?>

<?php if ($tab==='world' && RmdCompetitionRewards::ready($db)):
    $budgetClubs=RmdClubInitialization::eligibleTestClubs($db);
    $budgetLeague=(int)($_GET['budget_league']??0);
    $budgetNation=is_string($_GET['budget_nation']??null)?$_GET['budget_nation']:'';
    $budgetDraft=$_SESSION['rmd_test_opening_budget']??null;
    if (($budgetDraft['db']??null)!==RmdTestSeasonCenter::databaseName($db)) $budgetDraft=null;
    $budgetVisible=array_filter($budgetClubs,static fn($club)=>(!$budgetLeague || (int)$club['league_id']===$budgetLeague)
        && (!$budgetNation || $club['land']===$budgetNation));
    ?>
    <section class="ac-settings-card">
        <h2>Startbudget der Testvereine</h2>
        <?php if ($error): ?><p role="alert"><?= acEsc($error) ?></p><?php endif ?>
        <?php if ($feedback): ?><p role="status"><?= acEsc($feedback) ?></p><?php endif ?>
        <?php if ($budgetDraft): ?>
            <form method="post" action="<?= acEsc($url(['section'=>'world','cycle'=>$cycleId])) ?>">
                <?= acActionField($acCsrf) ?>
                <input type="hidden" name="budget_token" value="<?= acEsc($budgetDraft['token']) ?>">
                <h3>Vorschau</h3>
                <div class="table-responsive"><table class="table"><thead><tr><th>Verein</th><th>Bisher</th><th>Neu</th><th>Differenz</th></tr></thead><tbody>
                <?php foreach ($budgetDraft['rows'] as $testClub): ?>
                    <tr><th scope="row"><?= acEsc($testClub['name']) ?></th><td><?= $format($testClub['finanz_budget']) ?> €</td>
                        <td><?= $format($budgetDraft['budget']) ?> €</td><td><?= $format($budgetDraft['budget']-(int)$testClub['finanz_budget']) ?> €</td></tr>
                <?php endforeach ?>
                </tbody></table></div>
                <button class="btn btn-primary" name="run_action" value="budget_apply">Startbudget verbindlich initialisieren</button>
            </form>
        <?php endif ?>
        <?php if (!$budgetClubs): ?><p>Für die Initialisierung stehen gegenwärtig keine geeigneten Testvereine zur Verfügung.</p><?php else: ?>
        <form method="get">
            <input type="hidden" name="site" value="rmd-test-season-center"><input type="hidden" name="section" value="world">
            <label>Nation <select name="budget_nation"><option value="">Alle Nationen</option>
                <?php foreach (array_unique(array_column($budgetClubs,'land')) as $nation): ?>
                    <option <?= $nation===$budgetNation?'selected':'' ?>><?= acEsc($nation) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Liga <select name="budget_league"><option value="0">Alle Ligen</option>
                <?php foreach (array_column($budgetClubs,null,'league_id') as $league): ?>
                    <option value="<?= (int)$league['league_id'] ?>" <?= (int)$league['league_id']===$budgetLeague?'selected':'' ?>><?= acEsc($league['land'].' · '.$league['league']) ?></option>
                <?php endforeach ?>
            </select></label>
            <button type="submit" class="btn">Filtern</button>
        </form>
        <form method="post" action="<?= acEsc($url(['section'=>'world','cycle'=>$cycleId,'budget_nation'=>$budgetNation,'budget_league'=>$budgetLeague])) ?>">
            <?= acActionField($acCsrf) ?>
            <fieldset><legend>Testvereine für die Vorschau auswählen</legend>
                <label><input type="checkbox" onclick="for(const checkbox of this.form.querySelectorAll('[name=&quot;club_ids[]&quot;]')) checkbox.checked=this.checked"> Alle angezeigten Vereine</label>
                <?php foreach ($budgetVisible as $testClub): ?>
                    <label class="checkbox"><input type="checkbox" name="club_ids[]" value="<?= (int)$testClub['id'] ?>">
                    <?= acEsc($testClub['name'].' · '.$testClub['league']) ?> · <?= $format($testClub['finanz_budget']) ?> €</label>
                <?php endforeach ?>
            </fieldset>
            <button class="btn" name="run_action" value="budget_preview">Vorschau berechnen</button>
        </form>
        <?php endif ?>
    </section>
<?php endif ?>

<?php if ($tab === 'config'): ?>
    <section class="ac-settings-card">
        <h2>Testlauf konfigurieren</h2>
        <?php if ($error): ?><p role="alert"><?= acEsc($error) ?></p><?php endif ?>
            <p>Testwelt <?= acEsc(RmdTestSeasonCenter::databaseName($db)) ?> · Europe/Berlin</p>
            <?php
            $scheduleForm=($_POST['run_action']??'')==='preflight' || ($_POST['run_action']??'')==='save_schedule'
                ?$_POST:(RmdTestSeasonCenter::storedConfiguration($db,(int)$admin['id'])
                    ?:($_SESSION['rmd_test_season_schedule'][RmdTestSeasonCenter::databaseName($db)][(int)$admin['id']]??[]));
            $value = static fn(string $key, string $fallback = ''): string => is_string($scheduleForm[$key] ?? null) ? $scheduleForm[$key] : $fallback;
            $commonScheduleDate=$value('start_date',RmdCompetitionTimes::day(time())->modify('+7 days')->format('Y-m-d'));
            ?>
            <form data-schedule-form method="post" action="<?= acEsc($url(['section'=>'config','cycle'=>$cycleId])) ?>" data-ac-confirmation-form>
                <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                <input type="hidden" name="request_token" value="<?= bin2hex(random_bytes(16)) ?>">
                <div class="row g-3">
                    <label class="col-md-6">Name des Testlaufs <input class="form-control" name="name" maxlength="100" required value="<?= acEsc($value('name')) ?>"></label>
                    <label class="col-md-6">Ausgangssaison
                        <select class="form-select" name="cycle" id="rmd-ts-cycle-mode" required>
                            <option value="new" <?= $value('cycle','new')==='new'?'selected':'' ?>>Neue Ausgangssaison vorbereiten</option>
                            <?php foreach ($open as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (int)$item['id']===(int)$value('cycle',(string)$cycleId)?'selected':'' ?>><?= acEsc($item['name']) ?></option><?php endforeach ?>
                        </select>
                    </label>
                    <label class="col-md-4">Anzahl der Testsaisons
                        <input class="form-control" name="seasons" type="number" min="1" max="20" list="rmd-ts-counts" required value="<?= acEsc($value('seasons','5')) ?>">
                        <datalist id="rmd-ts-counts"><?php foreach ([1,2,3,5,10,20] as $n): ?><option value="<?= $n ?>"><?php endforeach ?></datalist>
                    </label>
                    <label class="col-md-4">Ausführungsmodus
                        <select class="form-select" name="mode" id="rmd-ts-mode" required>
                            <?php foreach (RmdTestSeasonCenter::MODES as $mode=>$label): ?>
                                <option value="<?= acEsc($mode) ?>" <?= $mode===$value('mode','automatic')?'selected':'' ?>><?= acEsc($label) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label class="col-md-4">Zufallsseed (optional) <input class="form-control" name="seed" maxlength="64" value="<?= acEsc($value('seed')) ?>"></label>
                    <label class="col-md-6" id="rmd-ts-stop">Stoppdatum (JJJJ-MM-TT) oder Ereignis
                        <input class="form-control" name="stop_target" maxlength="120" value="<?= acEsc($value('stop_target')) ?>">
                    </label>
                    <label class="col-12">Beschreibung (optional) <textarea class="form-control" name="description" rows="2" maxlength="1000"><?= acEsc($value('description')) ?></textarea></label>
                </div>
                <fieldset id="rmd-ts-settings" class="mt-4">
                    <legend>Saisonkonfiguration</legend>
                    <div class="row g-3">
                        <label class="col-md-6">Gemeinsamer Saisonstart <input aria-describedby="rmd-season-start-help" class="form-control" type="date" name="start_date" data-schedule-date
                            value="<?= acEsc($commonScheduleDate) ?>"></label>
                        <?php foreach (['rounds'=>['Spielrunden',2,1,4],'interval_days'=>['Tage zwischen Spieltagen',3,1,30],
                            'winter_days'=>['Winterpause in Tagen',7,0,60],'summer_days'=>['Sommerpause in Tagen',7,1,60]] as $key=>[$label,$default,$min,$max]): ?>
                            <label class="col-md-6"><?= acEsc($label) ?><input class="form-control" type="number" name="<?= $key ?>"
                                min="<?= $min ?>" max="<?= $max ?>" value="<?= acEsc($value($key,(string)$default)) ?>"></label>
                        <?php endforeach ?>
                    </div>
                    <p class="mt-3">Standard-Spielzeiten werden aus der Wettbewerbsverwaltung übernommen. Individuelle Ligaangaben haben Vorrang.</p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button class="btn btn-outline-secondary" type="button" data-schedule-apply>Standard-Spielzeiten übernehmen</button>
                        <button class="btn btn-outline-secondary" type="button" data-schedule-reset>Standard-Spielzeiten wiederherstellen</button>
                    </div>
                    <details open>
                        <summary>Startdatum und Uhrzeit je Liga anpassen</summary>
                        <?php $sequence=RmdTestSeasonCenter::nextSequence($db); ?>
                        <div class="table-responsive"><table class="table">
                            <thead><tr><th>Liga</th><th>Standard</th><th>Startdatum</th><th>Uhrzeit</th></tr></thead>
                            <tbody><?php foreach ([...RmdCompetitionTimes::leagues($db,$sequence),...RmdCompetitionTimes::reserveLeagues($db,$sequence),...RmdTestSeasonCenter::youthStartRows($db,$sequence)] as $league):
                                $id=(int)$league['id']; ?>
                                <tr><th scope="row"><?= acEsc($league['land'].' · '.$league['name']) ?></th>
                                    <td><?= acEsc($league['rmd_kickoff_time']??'Offen') ?></td>
                                    <?php foreach (['date'=>'Startdatum','time'=>'Uhrzeit'] as $fieldMode=>$label):
                                        $fieldGroup=($league['field_prefix']??'league').'_'.$fieldMode;
                                        $field=$fieldGroup.'['.$id.']';
                                        $fieldValue=$scheduleForm[$fieldGroup][$id]??'';
                                        if (!is_string($fieldValue)) $fieldValue='';
                                        $fieldTime=$league['rmd_kickoff_time'];
                                        $fieldLabel=$league['name'].' · '.$label; ?>
                                        <td><?php require __DIR__.'/../includes/rmd-schedule-field.php'; ?></td>
                                    <?php endforeach ?></tr>
                            <?php endforeach ?></tbody>
                        </table></div>
                    </details>
                    <p>Der Probebetrieb umfasst die regulär konfigurierten Ligen und Wettbewerbe einschließlich internationaler Wettbewerbe ab der dafür vorgesehenen Saison.</p>
                </fieldset>
                <p id="rmd-season-start-help">Das Startdatum ist ein echter Kalendertermin. Nach Vorprüfung und Bestätigung erstellt der Job Runner die Spielpläne. Für Anstöße und Auslosungen gelten die reguläre Uhrzeit und die gespeicherten Termine.</p>
                <button class="btn btn-primary mt-3" name="run_action" value="preflight">Testlauf prüfen und vorbereiten</button>
                <button class="btn btn-outline-secondary mt-3" name="run_action" value="save_schedule" formnovalidate>Eingaben speichern</button>
            </form>
            <script src="js/rmd-schedule-times.js?v=20261214" defer></script>
            <script>
            (() => {
                const mode = document.getElementById('rmd-ts-mode');
                const stop = document.getElementById('rmd-ts-stop');
                const input = stop.querySelector('input');
                const season = document.getElementById('rmd-ts-cycle-mode');
                const settings = document.getElementById('rmd-ts-settings');
                function update() {
                    settings.hidden = season.value !== 'new';
                    settings.disabled = settings.hidden;
                    stop.hidden = !['date', 'event'].includes(mode.value);
                    input.required = !stop.hidden;
                }
                mode.addEventListener('change', update);
                season.addEventListener('change', update);
                update();
            })();
            </script>
    </section>
<?php endif ?>

<?php if ($tab === 'calendar'): ?>
    <section class="ac-settings-card">
        <h2>Spieltermine und Auslosungen</h2>
        <?php if (!$showPublished && !empty($selectedReport['cycle_id'])): ?>
            <p><a href="<?= acEsc($url(['section'=>'calendar','cycle'=>(int)$selectedReport['cycle_id']])) ?>">Gespeicherte Spieltermine dieser Saison öffnen</a></p>
        <?php endif ?>
        <?php if (!$showPublished && !empty($reportResult['competition_times'])): ?>
            <details class="mb-3">
                <summary>Standard-Spielzeiten für Pokale und internationale Wettbewerbe</summary>
                <ul><?php foreach ($reportResult['competition_times'] as $item): ?>
                    <li><?= acEsc($item['name'].' · '.$item['kickoff'].' Uhr') ?>
                        <?php if ($item['final']): ?> · Finale <?= acEsc($item['final']) ?> Uhr<?php endif ?>
                        <?php if ($item['from']>1): ?> · ab Saison <?= (int)$item['from'] ?><?php endif ?></li>
                <?php endforeach ?></ul>
            </details>
        <?php endif ?>
        <?php if ($calendarRows): ?>
            <p><?= $showPublished?'Gespeicherte Spieltermine und offizielle Auslosungen dieser Saison.':'Die Vorschau enthält Ligaspiele, Pokalrunden und Auslosungen. Termine für die internationale Folgesaison können sich bei der Vorbereitung verschieben.' ?></p>
            <?php if (!$showPublished && !empty($reportResult['blockers'])): ?>
                <details open><summary>Blocker für den Saisonstart</summary><ul>
                    <?php foreach ($reportResult['blockers'] as $problem): ?><li><?= acEsc($problem) ?></li><?php endforeach ?>
                </ul></details>
            <?php endif ?>
            <?php $nationFilter=is_string($_GET['nation']??null)?$_GET['nation']:'';
            $areaFilter=is_string($_GET['area']??null)?$_GET['area']:'';
            $competitionFilter=is_string($_GET['competition']??null)?$_GET['competition']:'';
            $seasonFilter=is_string($_GET['calendar_season']??null)?$_GET['calendar_season']:'';
            $filters=['nation'=>['Nation',$nationFilter],'area'=>['Mannschaftsbereich',$areaFilter],'competition'=>['Wettbewerb',$competitionFilter]];
            if (!$showPublished) $filters['season']=['Saison',$seasonFilter]; ?>
            <form method="get" class="mb-3">
                <input type="hidden" name="site" value="rmd-test-season-center"><input type="hidden" name="section" value="calendar">
                <input type="hidden" name="report" value="<?= $reportId ?>">
                <input type="hidden" name="cycle" value="<?= $cycleId ?>">
                <?php foreach ($filters as $key=>[$label,$selected]): ?>
                    <label><?= acEsc($label) ?> <select name="<?= $key==='season'?'calendar_season':$key ?>"><option value="">Alle</option>
                        <?php foreach (array_unique(array_column($calendarRows,$key)) as $item): ?>
                            <option value="<?= acEsc($item) ?>" <?= $selected===(string)$item?'selected':'' ?>><?= acEsc($key==='season'?'Saison '.$item:$item) ?></option>
                        <?php endforeach ?>
                    </select></label>
                <?php endforeach ?>
                <button class="btn btn-secondary">Anzeigen</button>
            </form>
            <?php $calendarLogos=[]; ?>
            <div class="table-responsive"><table class="table"><thead><tr>
                <?php if (!$showPublished): ?><th>Saison</th><?php endif ?>
                <th>Wettbewerb</th><th>Spieltag / Runde</th><th>Ereignis</th><th>Termin</th><th>Spiele</th>
                <?php if (!$showPublished): ?><th>Ursprünglicher Termin</th><th>Verlegungsgrund</th><?php endif ?>
            </tr></thead><tbody>
            <?php foreach ($calendarRows as $row):
                if (($nationFilter && $row['nation']!==$nationFilter) || ($areaFilter && $row['area']!==$areaFilter)
                    || ($competitionFilter && $row['competition']!==$competitionFilter)
                    || ($seasonFilter && !$showPublished && (string)($row['season']??'')!==$seasonFilter)) continue;
                $name=$row['competition'];
                if (!array_key_exists($name,$calendarLogos)) $calendarLogos[$name]=ClubCenterService::competitionLogo($db,$name);
                $logo=$calendarLogos[$name]; ?>
                <tr><?php if (!$showPublished): ?><td><?= acEsc($row['season']??'—') ?></td><?php endif ?>
                    <th scope="row"><?php if ($logo): ?><img src="../<?= acEsc($logo) ?>" width="24" height="24" alt="" loading="lazy"> <?php endif ?>
                        <?= acEsc($name) ?></th><td><?= acEsc((string)$row['round']) ?></td>
                    <td><?= acEsc($row['event']??($showPublished?'Anstoß':'Anstoß · Vorschau')) ?></td>
                    <td><?= acEsc($date($row['at'])) ?></td><td><?= $row['matches']??'—' ?></td>
                    <?php if (!$showPublished): ?><td><?= !empty($row['original_at'])?acEsc($date($row['original_at'])):'—' ?></td>
                        <td><?= acEsc($row['reason']??'—') ?></td><?php endif ?>
                </tr>
            <?php endforeach ?>
            </tbody></table></div>
        <?php elseif ($audit['calendar']): ?>
            <table class="table">
                <thead><tr><th>Termin</th><th>Zeitpunkt</th></tr></thead>
                <tbody>
                    <?php foreach (['start'=>'Saisonstart','winter_cutoff'=>'Letzter Spieltermin vor der Winterpause','return'=>'Beginn der Rückrunde',
                        'end'=>'Letztes geplantes Pflichtspiel','change'=>'Saisonwechsel erfasst'] as $key=>$label): ?>
                        <tr><th scope="row"><?= acEsc($label) ?></th><td><?= acEsc($date($audit['calendar'][$key])) ?></td></tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        <?php else: ?><p>Für die gewählte Saison ist kein gemeinsamer Meilensteinkalender verfügbar.</p><?php endif ?>
        <a href="?site=rmd-admin-calendar">Termine und Auszeichnungen im Administratorkalender öffnen</a>
    </section>
<?php endif ?>

<?php if ($installed && $tab === 'checks' && $cycleId && StadiumEconomyService::ready($db)): ?>
    <?php $stadiumArchive = StadiumEconomyService::archive($db, $cycleId); ?>
    <section class="ac-settings-card">
        <h2>Zuschauer und Stadionwirtschaft</h2>
        <?php if (!$stadiumArchive): ?>
            <p>Für diesen Saisonzyklus liegt noch keine Stadionbilanz aus dem Saisonabschluss vor.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Liga</th><th>Spiele</th><th>Zuschauerschnitt</th><th>Ticketeinnahmen</th><th>Ligabewertung</th></tr></thead>
            <tbody><?php foreach ($stadiumArchive as $entry): $m=json_decode($entry['metrics'],true); ?>
                <tr><th scope="row"><?= acEsc($entry['land'].' · '.$entry['name']) ?></th><td><?= $format($m['matches']) ?></td>
                    <td><?= $format($m['average']) ?></td><td><?= $format($m['booked']) ?> €</td>
                    <td><?= $entry['factors']===null?'Keine Bewertung in diesem Zyklus':'Bewertet' ?></td></tr>
            <?php endforeach ?></tbody>
        </table></div>
        <?php endif ?>
        <p><a href="?site=economy-report&amp;stadium_cycle=<?= (int)$cycleId ?>#stadium-economy">Auswertung im Wirtschaftsmonitor öffnen</a></p>
    </section>
<?php endif ?>

<?php if ($tab === 'overview' || $tab === 'checks'): ?>
    <section class="ac-settings-card">
        <h2>Systemprüfung</h2>
        <?php $checksForReport=$tab==='checks' && $selectedReport && array_key_exists('blockers',$reportResult);
        $checkResult=$checksForReport?$reportResult:$draftAudit;
        $problems=$checkResult['blockers']??$audit['blockers']; ?>
        <?php if ($draftAudit): ?><p>Die Prüfung verwendet den gespeicherten Testlaufentwurf und die aktuellen Spielweltdaten.</p>
        <?php elseif (!$checksForReport): ?><p>Die allgemeine Prüfung zeigt den Zustand der Installation. Die Vorprüfung berücksichtigt zusätzlich die gewählte Saison, den Termin und die Teilnehmer.</p><?php endif ?>
        <?php if ($problems): ?><ul><?php foreach ($problems as $message): ?><li><?= acEsc($message) ?></li><?php endforeach ?></ul>
        <?php elseif ($checkResult): ?><p>Die geprüfte Konfiguration enthält keine blockierenden Fehler.</p><?php endif ?>
        <?php if (!empty($checkResult['warnings'])): ?>
            <h3>Warnungen</h3><ul><?php foreach ($checkResult['warnings'] as $message): ?><li><?= acEsc($message) ?></li><?php endforeach ?></ul>
        <?php endif ?>
        <?php if ($tab === 'checks' && $audit['checks'] !== null): $checks = $audit['checks']; ?>
            <h3>Reguläre Saisonabschlussprüfung</h3>
            <p><?= count($checks['leagues']) ?> Liga-Saisons · <?= count($checks['cases']) ?> offene Verfahren · <?= count($checks['awards']) ?> ausstehende Award-Ergebnisse</p>
            <?php foreach ($checks['competitions'] as $message): ?><p><?= acEsc($message) ?></p><?php endforeach ?>
            <?php if ($cycle): ?><a href="?site=season-scheduler&amp;check_cycle=<?= (int)$cycle['id'] ?>#season-close-check">Details im regulären Saisonplaner</a><?php endif ?>
        <?php endif ?>
    </section>
<?php endif ?>

<?php if ($tab === 'archive'):
    $report = $selectedReport;
    $history = RmdTestSeasonCenter::reports($db);
    $completedRun=RmdTestSeasonRun::archive($db,$reportId);
    ?>
    <?php if ($error): ?><p role="alert"><?= acEsc($error) ?></p><?php endif ?>
    <?php if ($report):
        $options = json_decode($report['options'], true, 64, JSON_THROW_ON_ERROR);
        $result = $report['result'] ? json_decode($report['result'], true, 64, JSON_THROW_ON_ERROR) : null;
        $unused=!RmdTestSeasonCenter::reportUsed($db,(int)$report['id']);
        ?>
        <section class="ac-settings-card">
            <h2>Vorprüfung #<?= (int)$report['id'] ?> · <?= acEsc($report['name']) ?></h2>
            <p role="status"><strong><?= acEsc($states[$report['status']] ?? $report['status']) ?></strong></p>
            <p><?= acEsc($options['cycle_name']) ?> · <?= (int)$options['seasons'] ?> Testsaisons geplant · <?= acEsc(RmdTestSeasonCenter::MODES[$options['mode']] ?? $options['mode']) ?>
                <?php if (!empty($options['schedule'])): ?> · <?= ($options['schedule']['scope']??'full')==='domestic'?'Teiltest · nationale Wettbewerbe':'Vollständiger Systemtest' ?><?php endif ?></p>
            <p>Seed <code><?= acEsc($options['seed']) ?></code> · Stand <?= acEsc($options['version']) ?><?php if ($options['target']): ?> · Stopp bei <?= acEsc($options['target']) ?><?php endif ?></p>
            <?php if ($unused && ($report['status']==='ready' || ($report['status']==='blocked' && empty($options['schedule']))) && $options['mode']==='automatic' && RmdTestSeasonRun::enabled($db)): ?>
                <form method="post" action="<?= acEsc($url(['section'=>'run'])) ?>" data-ac-confirmation-form>
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                    <label class="d-block"><input type="checkbox" name="confirm_test_run" value="1" required> Saisonprobelauf starten und Änderungen an dieser Spielwelt bestätigen</label>
                    <button class="btn btn-primary mt-2" name="run_action" value="start">Testlauf starten</button>
                </form>
            <?php endif ?>
            <?php if ($options['description']): ?><p><?= nl2br(acEsc($options['description'])) ?></p><?php endif ?>
            <?php if ($result): ?>
                <?php if (!empty($result['generator_ready'])): ?>
                    <dl class="rmd-test-season-stats">
                        <?php foreach ($fields as $key=>$label): ?>
                            <div><dt><?= acEsc($label) ?></dt><dd><?= $format($result['world'][$key]) ?></dd></div>
                        <?php endforeach ?>
                    </dl>
                <?php endif ?>
                <?php if (!empty($result['blockers'])): ?><h3>Blockierende Fehler</h3>
                    <ul><?php foreach ($result['blockers'] as $message): ?><li><?= acEsc($message) ?></li><?php endforeach ?></ul>
                <?php endif ?>
                <?php if (!empty($result['warnings'])): ?><h3>Warnungen</h3>
                    <ul><?php foreach ($result['warnings'] as $message): ?><li><?= acEsc($message) ?></li><?php endforeach ?></ul>
                <?php endif ?>
                <?php if (!empty($result['calendar']) && !empty($options['schedule'])): ?>
                    <a class="btn btn-secondary" href="<?= acEsc($url(['section'=>'calendar','report'=>$reportId])) ?>">Termin-Vorschau öffnen</a>
                    <a class="btn btn-secondary" href="<?= acEsc($url(['section'=>'checks','report'=>$reportId])) ?>">Systemprüfung öffnen</a>
                <?php endif ?>
            <?php else: ?>
                <p>Die Vorprüfung wartet auf den Job Runner. Du kannst sie hier sofort ausführen.</p>
            <?php endif ?>
            <?php if ($unused): ?>
                <?php if (!empty($options['schedule']) && DatabaseMigrationService::isMigrationApplied($db,RmdTestLeagueCleanup::MIGRATION)): ?>
                    <form method="post" class="mt-3" action="<?= acEsc($url(['section'=>'archive','report'=>(int)$report['id']])) ?>">
                        <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                        <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                        <label class="d-block"><input type="checkbox" name="confirm_test_league_cleanup" value="1" required> Überzählige Testvereine aus ihren Ligen entfernen</label>
                        <p>Die bestätigte Bereinigung berücksichtigt importierte Vereine in Championship und Segunda División und beendet offene Generatoraufträge auf Basis der bisherigen Ligabesetzung. Vereinsdaten und bereits gespeicherte Kader bleiben erhalten.</p>
                        <button class="btn btn-primary" name="run_action" value="cleanup_test_leagues">Testligen bereinigen und erneut prüfen</button>
                    </form>
                <?php endif ?>
                <?php if (PlayerEvolutionCycleService::activation($db)===[]): ?>
                    <form method="post" class="mt-3" action="<?= acEsc($url(['section'=>'archive','report'=>(int)$report['id']])) ?>">
                        <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                        <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                        <label class="d-block"><input type="checkbox" name="confirm_evolution" value="1" required> Spielerentwicklung für diese Spielwelt freigeben</label>
                        <button class="btn btn-primary" name="run_action" value="activate_preflight_evolution">PlayerEvolution aktivieren und erneut prüfen</button>
                    </form>
                <?php endif ?>
                <form method="post" class="d-inline" action="<?= acEsc($url(['section'=>'archive','report'=>(int)$report['id']])) ?>">
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                    <button class="btn btn-secondary" name="run_action" value="run_preflight"><?= $result?'Vorprüfung erneut ausführen':'Vorprüfung jetzt ausführen' ?></button>
                </form>
                <form method="post" class="mt-3" action="<?= acEsc($url(['section'=>'archive','report'=>(int)$report['id']])) ?>">
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                    <label class="d-block"><input type="checkbox" name="confirm_delete_preflight" value="1" required> Diese ungenutzte Vorprüfung aus dem Archiv entfernen</label>
                    <button class="btn btn-danger" name="run_action" value="delete_preflight">Vorprüfung löschen</button>
                </form>
            <?php endif ?>
        </section>
    <?php endif ?>
    <?php if ($completedRun): $run=$completedRun['run']; ?>
        <section class="ac-settings-card">
            <h2>Auswertung des Testlaufs</h2>
            <p><?= (int)$run['completed'] ?> von <?= (int)$run['planned'] ?> Saisons abgeschlossen · <?= acEsc($run['state']) ?></p>
            <?php if ($run['last_error']): ?><p><?= acEsc($run['last_error']) ?></p><?php endif ?>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Saison</th><th>Status</th><th>Profis und Reserve</th><th>Jugend</th><th>Davon administrativ</th><th>RFI-Archiv</th></tr></thead>
                <tbody><?php foreach ($completedRun['seasons'] as $entry): ?>
                    <tr><th scope="row"><?= acEsc($entry['name']) ?></th><td><?= acEsc($entry['status']) ?></td>
                        <td><?= $format($entry['senior']) ?></td><td><?= $format($entry['youth']['n']) ?></td>
                        <td><?= $format($entry['youth']['administrative']) ?></td><td>
                            <?php if ($rfi=$entry['rfi']??[]): ?>
                                <a href="../?page=royal-football-database&amp;section=history&amp;cycle=<?= (int)$entry['id'] ?>"><?= $rfi['sealed']?'Versiegelt':'Noch offen' ?></a>
                                · <?= $format($rfi['captured']) ?>/<?= $format($rfi['expected']) ?> Ligen
                                · <?= $format($rfi['clubs']) ?> Vereine · <?= $format($rfi['players']) ?> Spieler<br>
                                <?= $format($rfi['moves']) ?> bestätigte und <?= $format($rfi['pending_moves']) ?> offene Ligawechsel
                                <?php if ($rfi['orphan_players']): ?><br><strong><?= $format($rfi['orphan_players']) ?> Spielerstände ohne Vereinsstand</strong><?php endif ?>
                            <?php else: ?>—<?php endif ?>
                        </td></tr>
                <?php endforeach ?></tbody>
            </table></div>
        </section>
    <?php endif ?>
    <section class="ac-settings-card">
        <h2>Testarchiv</h2>
        <?php if (!$history): ?><p>Es sind noch keine Vorprüfungen gespeichert.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Vorprüfung</th><th>Erstellt</th><th>Status</th></tr></thead>
                    <tbody><?php foreach ($history as $item): ?>
                        <tr><th scope="row"><a href="<?= acEsc($url(['section'=>'archive','report'=>(int)$item['id']])) ?>"><?= acEsc($item['name']) ?></a></th>
                        <td><?= acEsc($date($item['created_at'])) ?></td><td><?= acEsc($states[$item['status']] ?? $item['status']) ?></td></tr>
                    <?php endforeach ?></tbody>
                </table>
            </div>
        <?php endif ?>
    </section>
<?php endif ?>
