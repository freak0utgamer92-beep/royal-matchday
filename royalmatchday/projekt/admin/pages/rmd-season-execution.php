<?php
if (empty($admin['r_admin'])) {
    http_response_code(403);
    return;
}
require_once BASE_FOLDER.'/classes/services/RmdSeasonExecution.class.php';
echo '<h1>Servergesteuerter Saisonwechsel</h1>';
if (empty($admin['r_demo'])) {
    echo '<p><a href="?site=teamsgenerator&amp;teamsgenerator_tab=testworld">Testwelt und Kader vorbereiten</a></p>';
    echo '<p><a href="?site=rmd-test-season-center">Test Season Center öffnen</a></p>';
}
if (!RmdSeasonExecution::ready($db)) {
    echo '<p><a href="?site=database-migrations#rmd-migrations">Migration 202612020010 einrichten</a></p>';
    return;
}
$query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
$id=max(0,(int)($_GET['cycle']??0));
$url='?site=rmd-season-execution&cycle='.$id;
if ($_SERVER['REQUEST_METHOD']==='POST' && $id) {
    if (!empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        http_response_code(403);
        return;
    }
    try {
        $operation=$_POST['operation']??'';
        if (is_string($operation) && str_starts_with($operation,'evolution_')) {
            if (!SeasonMaintenanceService::ready($db)) throw new DomainException('Bitte zuerst die Migration 202612100002 ausführen.');
            SeasonDevelopmentSchedule::command($db,$id,(string)($_POST['phase']??''),$acId,substr($operation,10),$_POST);
        } elseif ($operation==='plan') {
            $options=RmdSeasonExecution::canConfigureCompetitions($db) ? [
                'winter_break_days'=>(int)($_POST['winter_break_days']??0),
                'national_cup'=>isset($_POST['national_cup']),
                'international'=>isset($_POST['international']),
                'youth'=>isset($_POST['youth']),
            ] : null;
            RmdSeasonExecution::plan($db,$id,(string)($_POST['mode']??''),(string)($_POST['successor_name']??''),
                RmdSpotlightService::date($_POST['successor_start']??''),(int)($_POST['interval_days']??0),$options);
        } elseif ($operation==='approve') {
            RmdSeasonExecution::approve($db,$id,$acId);
        } elseif ($operation==='reschedule') {
            RmdSeasonExecution::reschedule($db,$id,RmdSpotlightService::date($_POST['successor_start']??''));
        } elseif ($operation==='reconcile') {
            RmdSeasonExecution::reconcile($db,$id,(int)($_POST['season_id']??0),$acId,(string)($admin['name']??''),
                (string)($_POST['decision']??''),(string)($_POST['reason']??''),
                (string)($_POST['module']??''),(int)($_POST['reference']??0));
        } else {
            throw new DomainException('Unbekannte Aktion.');
        }
        echo '<p class="alert alert-success" role="status">Die Änderung wurde gespeichert.</p>';
    } catch (DomainException $error) {
        echo '<p class="alert alert-warning">'.acEsc($error->getMessage()).'</p>';
    } catch (Throwable $error) {
        error_log('Season execution administration: '.$error->getMessage());
        echo '<p class="alert alert-danger">Die Änderung konnte nicht gespeichert werden.</p>';
    }
}
$cycles=$query("SELECT C.* FROM season_cycle C WHERE C.status='active'
    OR EXISTS (SELECT 1 FROM rmd_season_execution E WHERE E.cycle_id=C.id) ORDER BY C.id DESC");
$cycle=$id?($query('SELECT * FROM season_cycle WHERE id=?',[$id])[0]??null):null;
$plan=$id?($query('SELECT * FROM rmd_season_execution WHERE cycle_id=?',[$id])[0]??null):null;
$competitionOptions=$id?RmdSeasonExecution::options($db,$id):null;
$competitionReady=RmdSeasonExecution::canConfigureCompetitions($db);
$competitionSteps=$plan && $competitionReady ? $query('SELECT stage,COUNT(*) AS total FROM rmd_season_competition_step
    WHERE cycle_id=? GROUP BY stage ORDER BY stage',[$id]) : [];
$stageLabels=['national_cup'=>'Nationale Pokale','qualification'=>'Internationale Qualifikation',
    'international'=>'Internationale Wettbewerbe','youth'=>'Jugendligen','alignment'=>'Terminabgleich','league_inbox'=>'Spielpläne im Postfach'];
$steps=$id?$query('SELECT T.*,S.beendet,L.name FROM rmd_season_execution_step T
    JOIN saison S ON S.id=T.season_id JOIN liga L ON L.id=S.liga_id WHERE T.cycle_id=? ORDER BY T.started_at,T.season_id',[$id]):[];
?>
<section class="ac-settings-card">
    <h2>Saisons</h2>
    <ul><?php foreach ($cycles as $item): ?>
        <li><a href="?site=rmd-season-execution&amp;cycle=<?=(int)$item['id']?>"><?=acEsc($item['name'])?></a></li>
    <?php endforeach; ?></ul>
</section>
<?php if ($cycle): ?>
    <?php require __DIR__.'/../includes/rmd-evolution-schedule-panel.php' ?>
    <section class="ac-settings-card">
        <h2><?=acEsc($cycle['name'])?></h2>
        <?php if ($plan): ?>
            <p><?=acEsc(RmdSeasonExecution::MODES[$plan['mode']])?> · <?=acEsc($plan['successor_name'])?>
                <?= $plan['successor_start'] ? ' · '.date('d.m.Y H:i',$plan['successor_start']) : '' ?></p>
            <?php if ($plan['last_error']): ?><p role="status"><?=acEsc($plan['last_error'])?></p><?php endif; ?>
            <?php if ($plan['finished_at']): ?><p>Spielpläne der Folgesaison #<?=(int)$plan['successor_cycle']?> erstellt.</p>
            <?php elseif ($plan['successor_cycle']): ?><p>Wettbewerbsplanung für Folgesaison #<?=(int)$plan['successor_cycle']?> läuft.</p><?php endif; ?>
            <?php if ($competitionSteps): ?><h3>Abgeschlossene Planungsschritte</h3><ul>
                <?php foreach ($competitionSteps as $step): ?><li><?=acEsc($stageLabels[$step['stage']]??$step['stage'])?> · <?=(int)$step['total']?></li><?php endforeach; ?>
            </ul><?php endif; ?>
        <?php endif; ?>
        <?php if (!$steps && empty($plan['successor_cycle']) && $cycle['status']==='active' && empty($admin['r_demo'])): ?>
        <form method="post" action="<?=acEsc($url)?>">
            <?=acActionField($acCsrf)?>
            <div class="ac-settings-grid">
                <label>Betriebsmodus<select name="mode"><?php foreach (RmdSeasonExecution::MODES as $mode=>$label): ?>
                    <option value="<?=acEsc($mode)?>"<?=($plan['mode']??'manual')===$mode?' selected':''?>><?=acEsc($label)?></option>
                <?php endforeach; ?></select></label>
                <label>Folgesaison<input name="successor_name" maxlength="20" value="<?=acEsc($plan['successor_name']??'')?>"></label>
                <label>Erster Ligaspieltag<input type="datetime-local" name="successor_start"
                    value="<?=!empty($plan['successor_start'])?date('Y-m-d\TH:i',$plan['successor_start']):''?>"></label>
                <label>Tage zwischen Ligaspieltagen<input name="interval_days" type="number" min="1" max="30" value="<?=(int)($plan['interval_days']??3)?>" required></label>
                <?php if ($competitionReady): ?>
                    <label>Zusätzliche Tage Winterpause<input type="number" name="winter_break_days" min="0" max="60" value="<?=(int)($competitionOptions['winter_break_days']??0)?>" required></label>
                    <label><input type="checkbox" name="national_cup" <?=($competitionOptions['national_cup']??1)?'checked':''?>> Nationale Pokale</label>
                    <label><input type="checkbox" name="international" <?=($competitionOptions['international']??1)?'checked':''?>> Internationale Wettbewerbe nach Qualifikation</label>
                    <label><input type="checkbox" name="youth" <?=($competitionOptions['youth']??1)?'checked':''?>> Jugendligen der beteiligten Länder</label>
                <?php endif; ?>
            </div>
            <?php if (!$competitionReady): ?><p><a href="?site=database-migrations#rmd-migrations">Migration 202612020011 für weitere Wettbewerbe und Winterpause einrichten</a></p><?php endif; ?>
            <button class="btn btn-primary" name="operation" value="plan">Saisonwechsel speichern</button>
        </form>
        <?php endif; ?>
        <?php if ($plan && empty($plan['finished_at']) && empty($admin['r_demo'])): ?>
            <?php if ($plan['mode']==='approval' && !$plan['approved_at']): ?>
                <form method="post" action="<?=acEsc($url)?>"><?=acActionField($acCsrf)?>
                    <button class="btn btn-primary" name="operation" value="approve">Saisonwechsel freigeben</button>
                </form>
            <?php endif; ?>
            <?php if ($plan['mode']!=='manual' && $steps && !$plan['successor_cycle']): ?>
                <form method="post" action="<?=acEsc($url)?>"><?=acActionField($acCsrf)?>
                    <label>Neuer Start der Folgesaison<input type="datetime-local" name="successor_start" required></label>
                    <button class="btn btn-secondary" name="operation" value="reschedule">Termin ändern</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($steps): ?><h3>Verarbeitete Liga-Saisons</h3><ul><?php foreach ($steps as $step): ?>
            <li><?=acEsc($step['name'])?> · <?=$step['completed_at']?'Abgeschlossen':'Unterbrochen oder in Verarbeitung'?>
                <?php if (!$step['completed_at'] && empty($admin['r_demo']) && RmdSeasonCheckpoints::ready($db)):
                    $seasonId=(int)$step['season_id'];
                    $replayable=RmdSeasonCheckpoints::has($db,$seasonId,'replayable_close');
                    $pending=RmdSeasonCheckpoints::pending($db,$seasonId);
                    $outbox=RmdSeasonCheckpoints::has($db,$seasonId,'outbox_ready');
                    $beforeFollowups=RmdSeasonCheckpoints::has($db,$seasonId,'league_results')
                        && !RmdSeasonCheckpoints::has($db,$seasonId,'followup_started');
                    $reviewRows=$replayable ? $pending : ((!$outbox && !$beforeFollowups) ? [null] : []);
                    foreach ($reviewRows as $module): ?>
                    <details>
                        <summary><?= $module ? 'Modul abgleichen · '.acEsc($module['step_code']).' #'.(int)$module['reference_id'] : 'Unterbrochenen Altlauf abgleichen' ?></summary>
                        <form method="post" action="<?=acEsc($url)?>"><?=acActionField($acCsrf)?>
                            <input type="hidden" name="season_id" value="<?=$seasonId?>">
                            <?php if ($module): ?>
                                <input type="hidden" name="module" value="<?=acEsc($module['step_code'])?>">
                                <input type="hidden" name="reference" value="<?=(int)$module['reference_id']?>">
                                <label>Ergebnis des Abgleichs
                                    <select name="decision" required>
                                        <option value="">Bitte auswählen</option>
                                        <option value="retry_module">Auswirkungen vollständig zurückgenommen oder keine gespeichert</option>
                                        <option value="complete_module">Alle Auswirkungen vollständig nachgewiesen oder nachgetragen</option>
                                    </select>
                                </label>
                            <?php elseif ($step['beendet']==='1'): ?>
                                <input type="hidden" name="decision" value="complete_legacy">
                                <p>Alle fehlenden Nacharbeiten müssen vor der Bestätigung abgeglichen und nachgetragen sein. Der Job veröffentlicht danach den Saisonabschluss.</p>
                            <?php else: ?>
                                <input type="hidden" name="decision" value="resume_legacy">
                                <p>Bereits wirksame Änderungen ohne Prüfschritt müssen vor der Fortsetzung zurückgenommen sein. Bestätigte Prüfschritte bleiben erhalten.</p>
                            <?php endif; ?>
                            <label>Geprüfte Buchungen und Datenstand <textarea name="reason" minlength="12" maxlength="1000" required></textarea></label>
                            <button class="btn btn-secondary" name="operation" value="reconcile">Abgleich protokollieren und Wiederanlauf freigeben</button>
                        </form>
                    </details>
                    <?php endforeach; ?>
                <?php endif; ?>
            </li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
<?php endif; ?>
