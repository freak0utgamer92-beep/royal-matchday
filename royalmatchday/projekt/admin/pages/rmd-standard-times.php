<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) { http_response_code(403); return; }
?>
<h1>Standard-Spielzeiten</h1>
<p>Alle Uhrzeiten gelten in der Zeitzone Europe/Berlin.</p>
<?php if (!RmdCompetitionTimes::ready($db)): ?>
    <p>Wende zuerst <a href="?site=database-migrations">Migration <?= RmdCompetitionTimes::MIGRATION ?></a> an.</p>
    <?php return; ?>
<?php endif ?>
<?php
if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
    try {
        if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException('Bitte die Seite erneut öffnen.');
        RmdCompetitionTimes::save($db,(array)($_POST['league']??[]),(array)($_POST['times']??[]));
        echo '<p role="status">Die Standard-Spielzeiten wurden gespeichert.</p>';
    } catch (DomainException $error) {
        echo '<p role="alert">'.acEsc($error->getMessage()).'</p>';
    }
}
$times=RmdCompetitionTimes::settings($db);
$leagues=RmdSpotlightService::query($db,"SELECT id,name,land,is_reserve,visibility_mode,simulation_depth,rmd_kickoff_time,rmd_schedule_from
    FROM liga ORDER BY is_reserve,land,league_level,name");
$groups=['active'=>'Aktive Profiligen','background'=>'Hintergrundligen','disabled'=>'Weitere Profiligen','reserve'=>'Reserveligen'];
$scopes=['youth'=>'Nationale Jugendwettbewerbe','cup'=>'Nationale Pokalwettbewerbe','international'=>'Internationale Wettbewerbe'];
?>
<form method="post" action="?site=rmd-standard-times" data-ac-confirmation-form>
    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
    <?php foreach ($groups as $mode=>$heading): ?>
        <section class="ac-settings-card">
            <h2><?= acEsc($heading) ?></h2>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Nation</th><th>Liga</th><th>Simulation</th><th>Anstoß</th><th>Einplanen ab Saison</th></tr></thead>
                <tbody><?php foreach ($leagues as $league):
                    $group=(int)$league['is_reserve']===1?'reserve':$league['visibility_mode'];
                    if ($group!==$mode) continue;
                    $id=(int)$league['id']; ?>
                    <tr id="standard-times-league-<?= $id ?>"><td><?= acEsc($league['land']) ?></td><th scope="row"><?= acEsc($league['name']) ?></th>
                        <td><?= $league['simulation_depth']==='full'?'Vollständig':'Reduziert' ?> · <?= $league['visibility_mode']==='active'?'Live, ca. 20 Min.':'Intern, Job Runner' ?></td>
                        <td><input aria-label="<?= acEsc($league['name'].' · Standard-Spielzeit') ?>" type="time" name="league[<?= $id ?>][time]" value="<?= acEsc($league['rmd_kickoff_time']??'') ?>"></td>
                        <td><input aria-label="<?= acEsc($league['name'].' · Start ab Saison') ?>" type="number" min="1" max="10000" name="league[<?= $id ?>][from]" value="<?= acEsc($league['rmd_schedule_from']??'') ?>"></td>
                    </tr>
                <?php endforeach ?></tbody>
            </table></div>
        </section>
    <?php endforeach ?>
    <?php foreach ($scopes as $kind=>$heading): ?>
        <section class="ac-settings-card">
            <h2><?= acEsc($heading) ?></h2>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Wettbewerb</th><th>Ausführung</th><th>Anstoß</th><th><?= $kind==='cup'?'Finale':'Einplanung' ?></th></tr></thead>
                <tbody><?php foreach ($times[$kind] as $key=>[$time,$final,$from]):
                    $nation=CompetitionCoreConfiguration::NATIONS[$key]??null;
                    $name=match($kind) {'youth'=>$nation[0], 'cup'=>$nation[3], default=>RmdCompetitionTimes::INTERNATIONAL[$key][0]};
                    $direct=$kind==='youth'||$key==='yl'; ?>
                    <tr><th scope="row"><?= acEsc($name) ?></th><td><?= $direct?'Direkte Simulation':'K.-o.-Live bis ca. 30 Min.' ?></td>
                        <td><input required aria-label="<?= acEsc($name.' · Standard-Spielzeit') ?>" type="time" name="times[<?= $kind ?>][<?= $key ?>][time]" value="<?= acEsc($time) ?>"></td>
                        <td><?php if ($kind==='cup'): ?>
                            <input required aria-label="<?= acEsc($name.' · Finalzeit') ?>" type="time" name="times[<?= $kind ?>][<?= $key ?>][final]" value="<?= acEsc($final) ?>">
                        <?php elseif ($key==='sc'): ?>
                            <input aria-label="Super Cup ab Saison" type="number" min="1" max="10000" name="times[international][sc][from]" placeholder="Inaktiv" value="<?= acEsc($from??'') ?>">
                        <?php else: ?>Ab Saison <?= (int)$from ?><?php endif ?></td>
                    </tr>
                <?php endforeach ?></tbody>
            </table></div>
        </section>
    <?php endforeach ?>
    <section class="ac-settings-card"><h2>Auslosungen und Sonderveranstaltungen</h2>
        <a href="?site=rmd-admin-calendar">Administratorkalender öffnen</a> · <a href="?site=fmtv">Auslosungen in fmTV verwalten</a>
    </section>
    <button class="btn btn-primary" type="submit">Standard-Spielzeiten speichern</button>
    <a class="btn btn-secondary" href="?site=season-scheduler">Saisonplanung</a>
</form>
