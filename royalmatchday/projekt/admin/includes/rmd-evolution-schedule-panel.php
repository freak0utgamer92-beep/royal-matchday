<?php
if (empty($admin['r_admin']) || !SeasonMaintenanceService::ready($db)) return;
$calendar=SeasonDevelopmentSchedule::calendar($db,$id);
$stamp=static fn($time)=>$time?date('d.m.Y H:i',(int)$time):'Offen';
$control=static fn($cmd)=>'evolution_'.$cmd;
$owner=SeasonMaintenanceService::active($db);
?>
<section class="ac-settings-card" id="entwicklungsupdates">
    <h2>Entwicklungsupdates</h2>
    <dl class="ac-settings-grid">
        <div><dt>Saisonbeginn</dt><dd><?=acEsc($stamp($calendar['start']))?></dd></div>
        <div><dt>Hinrundenende</dt><dd><?=acEsc($stamp($calendar['winter_cutoff']))?></dd></div>
        <div><dt>Rückrundenbeginn</dt><dd><?=acEsc($stamp($calendar['return']))?></dd></div>
        <div><dt>Letztes Pflichtspiel</dt><dd><?=acEsc($stamp($calendar['end']))?></dd></div>
        <div><dt>Saisonwechsel</dt><dd><?=acEsc($stamp($calendar['change']?:($plan['successor_start']??0)))?></dd></div>
        <div><dt>Wartung</dt><dd><?=$owner?'Aktiv':'Regulärer Betrieb'?></dd></div>
    </dl>
    <?php foreach (PlayerEvolutionCycleService::PHASES as $phase=>$title):
        $job=SeasonDevelopmentSchedule::get($db,$id,$phase);
        $event=PlayerEvolutionCycleService::event($db,$id,$phase);
        $preview='?site=rmd-technology&tab=playerevolution&cycle='.$id.'&phase='.$phase;
        $blockers=json_decode($job['blockers']??'[]',true)?:[];
        $stage=$job['stage']??'waiting';
        $owns=(int)($owner['cycle_id']??0)===$id && ($owner['phase']??null)===$phase;
        $worker=$query("SELECT status,locked_until,next_run_at FROM core_job_state WHERE job_id='rmd-season-preflight'")[0]??null;
        $mode=$job['mode']??'automatic';
        ?>
        <article class="ac-panel">
            <h3><?=acEsc($title)?> · Entwicklungsupdate <?=$phase==='winter'?'I':'II'?></h3>
            <p><?=acEsc(SeasonDevelopmentSchedule::STAGES[$stage]??$stage)?> · <?=acEsc(SeasonDevelopmentSchedule::MODES[$mode])?></p>
            <p>Geplanter Beginn <?=acEsc($stamp($job['planned_at']??0))?>
                <?php if (!empty($job['planned_at'])): ?> · Fenster <?=acEsc($stamp((int)$job['planned_at']+SeasonDevelopmentSchedule::window($db,(int)$job['total'])))?><?php endif ?></p>
            <p>Erfasster Pflichtspielstichtag <?=acEsc($stamp($event['cutoff']??0))?> · Letzte Aktualisierung <?=acEsc($stamp($job['updated_at']??0))?></p>
            <p>Abhängigkeiten <?= $phase==='winter'?'Liga, Reserve, Jugend und bis zum Stichtag angesetzte Pokale':'Pflichtwettbewerbe, Liga-Awards und Golden Night' ?></p>
            <p><?= (int)($job['processed']??0) ?> von <?= (int)($job['total']??0) ?> Spielern verarbeitet ·
                <?= (int)($job['packages']??0) ?> Pakete · <?= (int)($job['checked']??0) ?> geprüft</p>
            <?php if ($worker): ?><p>Job Runner <?=acEsc($worker['status'])?> · Nächster Lauf <?=acEsc($stamp($worker['next_run_at']))?>
                <?php if ($worker['status']==='running'): ?> · Sperre bis <?=acEsc($stamp($worker['locked_until']))?><?php endif ?></p><?php endif ?>
            <?php if ($blockers): ?><ul><?php foreach ($blockers as $reason): ?><li><?=acEsc($reason)?></li><?php endforeach ?></ul><?php endif ?>
            <?php if (!empty($event['last_error'])): ?><p role="status"><?=acEsc($event['last_error'])?></p><?php endif ?>
            <?php if (!empty($event['completed_at'])): ?><p>Abgeschlossen am <?=acEsc($stamp($event['completed_at']))?></p><?php endif ?>
            <p><a href="<?=acEsc($preview)?>">Entwicklungsvorschau öffnen</a>
                <?php if ($stage!=='done'): ?> · <a href="<?=acEsc($preview.'&simulate=1')?>">Update simulieren</a><?php endif ?></p>
            <?php if ($job && empty($admin['r_demo'])): ?>
                <form method="post" action="<?=acEsc($url)?>#entwicklungsupdates">
                    <?=acActionField($acCsrf)?>
                    <input type="hidden" name="phase" value="<?=acEsc($phase)?>">
                    <?php if (!$owner && in_array($stage,['waiting','preview','planned'],true)): ?>
                    <label>Ausführungsmodus <select name="evolution_mode"><?php foreach (SeasonDevelopmentSchedule::MODES as $key=>$name): ?>
                        <option value="<?=acEsc($key)?>"<?=$mode===$key?' selected':''?>><?=acEsc($name)?></option>
                    <?php endforeach ?></select></label>
                    <label>Gewünschter Termin <input type="datetime-local" name="planned_at"
                        value="<?=empty($job['planned_at'])?'':date('Y-m-d\TH:i',(int)$job['planned_at'])?>"></label>
                    <button class="btn" type="submit" name="operation" value="<?=$control('plan')?>">Modus und Termin speichern</button>
                    <?php if (($event['status']??'')==='ready' && empty($job['approved_at']) && $mode==='approval'): ?>
                    <button class="btn btn-primary" type="submit" name="operation" value="<?=$control('approve')?>">Update freigeben</button>
                    <?php elseif (($event['status']??'')==='ready' && empty($job['approved_at']) && $mode==='manual'): ?>
                    <button class="btn btn-primary" type="submit" name="operation" value="<?=$control('start')?>">Sonderausführung starten</button>
                    <?php endif ?>
                    <?php elseif ($stage==='failed'): ?>
                    <button class="btn" type="submit" name="operation" value="<?=$control('resume')?>">Verarbeitung fortsetzen</button>
                    <?php endif ?>
                    <?php if ($owns && in_array($stage,['applying','checking','economy','failed'],true)): ?>
                    <label><input type="checkbox" name="confirm_restore" value="1"> Spielerbuchungen dieses Updates zurücksetzen</label>
                    <button class="btn btn-danger" type="submit" name="operation" value="<?=$control('restore')?>">Wiederherstellung starten</button>
                    <?php endif ?>
                </form>
            <?php endif ?>
        </article>
    <?php endforeach ?>
</section>
