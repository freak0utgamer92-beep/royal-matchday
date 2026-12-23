<?php
$youthStructures=RmdYouthCompetitionPlan::leagues($db);
if (!$youthStructures) return;
$youthQuery=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
$youthCapacityMessage='';
if (isset($_POST['youth_capacity_save']) && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
    $youthEditId=(int)($_POST['youth_capacity_league']??0);
    $youthCapacity=filter_var($_POST['youth_capacity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>2,'max_range'=>80]]);
    if ($youthCapacity!==false && $youthCapacity!==null && AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        $youthQuery('UPDATE youth_league SET rmd_capacity=? WHERE id=? AND rmd_code IS NOT NULL',[$youthCapacity,$youthEditId]);
        $youthStructures=RmdYouthCompetitionPlan::leagues($db);
        $youthCapacityMessage='Sollgröße für die künftige Saisonplanung gespeichert.';
    } else {
        $youthCapacityMessage='Bitte eine gültige Sollgröße zwischen 2 und 80 eingeben und das Formular erneut bestätigen.';
    }
}
$youthCycles=$youthQuery("SELECT id,name,start_date FROM season_cycle ORDER BY id DESC");
$youthSelected=(int)($_GET['youth_cycle']??$youthCycles[0]['id']??0);
$youthDuplicates=$youthSelected?$youthQuery("SELECT V.name,COUNT(*) n FROM youth_league_membership M
    JOIN saison S ON S.id=M.saison_id JOIN verein V ON V.id=M.verein_id
    WHERE S.season_cycle_id=? GROUP BY V.id,V.name HAVING COUNT(*)>1 ORDER BY V.name",[$youthSelected]):[];
$youthStats=array_column($youthQuery("SELECT Y.id,
    (SELECT COUNT(DISTINCT M.verein_id) FROM youth_league_membership M JOIN saison S ON S.id=M.saison_id
        WHERE M.youth_league_id=Y.id AND S.season_cycle_id=?) teams,
    (SELECT COUNT(*) FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
        WHERE M.youth_league_id=Y.id AND M.youth_league_match='1' AND S.season_cycle_id=?) fixtures,
    (SELECT COUNT(*) FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id
        WHERE M.youth_league_id=Y.id AND M.youth_league_match='1' AND S.season_cycle_id=? AND M.simulated='1') played
    FROM youth_league Y WHERE Y.rmd_code IS NOT NULL",[$youthSelected,$youthSelected,$youthSelected]),null,'id');
$youthNations=array_values(array_unique(array_column($youthStructures,'land')));
$youthTimes=RmdCompetitionTimes::settings($db)['youth'];
$youthReservations=[];
if (RmdYouthCompetitionPlan::integrityReady($db)) {
    include __DIR__.'/rmd-youth-assignment.inc.php';
    $youthReservations=array_column($youthQuery('SELECT youth_league_id,COUNT(*) n FROM rmd_youth_assignment_pending
        WHERE youth_league_id IS NOT NULL GROUP BY youth_league_id'),'n','youth_league_id');
}
?>
<section class="ac-settings-card">
    <h2>Jugendliga-Zentrale</h2>
    <p><?= count($youthNations) ?> Nationen · <?= count($youthStructures) ?> Jugendligen · <?= (int)array_sum(array_column($youthStructures,'rmd_capacity')) ?> Soll-Plätze</p>
    <p><?= (int)array_sum(array_column($youthStats,'teams')) ?> belegte Plätze · <?= YouthLeagueDataService::isEnabled()?'Automatische Saisonplanung verfügbar':'Jugendligabetrieb deaktiviert' ?></p>
    <p><a href="?site=youth_league_membership_bulk">Teilnehmer prüfen</a> ·
        <a href="?site=youth_league_rebuild">Tabellen neu berechnen</a> ·
        <a href="?site=youth-league-tablemarkers">Tabellenmarkierungen</a> ·
        <a href="?site=youth-match-diagnostics">Spieldiagnose</a></p>
    <?php if ($youthDuplicates): ?>
        <p role="status">Mehrfache nationale Zuordnung bei <?= (int)count($youthDuplicates) ?> Vereinen.</p>
        <details><summary>Betroffene Vereine</summary>
            <ul><?php foreach ($youthDuplicates as $youthDuplicate): ?><li><?= acEsc($youthDuplicate['name']) ?></li><?php endforeach ?></ul>
        </details>
    <?php endif ?>
    <form method="get">
        <input type="hidden" name="site" value="manage"><input type="hidden" name="entity" value="youth_league">
        <label for="youth-cycle">Saison</label>
        <select id="youth-cycle" name="youth_cycle">
            <?php foreach ($youthCycles as $youthChoice): ?><option value="<?= (int)$youthChoice['id'] ?>" <?= (int)$youthChoice['id']===$youthSelected?'selected':'' ?>><?= acEsc($youthChoice['name']) ?></option><?php endforeach ?>
        </select>
        <label for="youth-preview">Teilnehmervorschau für die nächste Saison</label>
        <select id="youth-preview" name="youth_preview"><option value="">Übersicht</option>
            <?php foreach ($youthNations as $youthNation): ?><option <?= ($_GET['youth_preview']??'')===$youthNation?'selected':'' ?>><?= acEsc($youthNation) ?></option><?php endforeach ?>
        </select>
        <button type="submit" class="btn">Anzeigen</button>
    </form>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Nation</th><th>Jugendliga</th><th>Stufe</th><th>Ist / Soll der Saison</th><th>Vorab</th><th>Anstoß</th><th>Auf / Ab</th><th>Gespielt / geplant</th></tr></thead>
        <tbody>
        <?php foreach ($youthStructures as $youthLeague):
            $youthStatsRow=$youthStats[$youthLeague['id']]??[];
            $youthTime=$youthTimes[RmdCompetitionTimes::country($youthLeague['land'])][0]??''; ?>
            <tr><td><?= acEsc($youthLeague['land']) ?></td><th><?= acEsc($youthLeague['name']) ?></th><td><?= (int)$youthLeague['level'] ?></td>
            <td><?= (int)($youthStatsRow['teams']??0) ?> / <?= (int)$youthLeague['rmd_capacity'] ?></td>
            <td><?= (int)($youthReservations[$youthLeague['id']]??0) ?></td><td><?= acEsc($youthTime) ?> Uhr</td>
            <td><?= (int)$youthLeague['promote_up_count'] ?> / <?= (int)$youthLeague['relegate_down_count'] ?></td>
            <td><?= (int)($youthStatsRow['played']??0) ?> / <?= (int)($youthStatsRow['fixtures']??0) ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
    <?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])): ?>
        <details<?= $youthCapacityMessage?' open':'' ?>><summary>Sollgröße für künftige Saisonplanung ändern</summary>
            <?php if ($youthCapacityMessage): ?><p role="status"><?= acEsc($youthCapacityMessage) ?></p><?php endif ?>
            <form method="post" action="?site=manage&amp;entity=youth_league">
                <?= acActionField($acCsrf) ?>
                <label for="youth-capacity-league">Jugendliga</label>
                <select id="youth-capacity-league" name="youth_capacity_league">
                    <?php foreach ($youthStructures as $youthLeague): ?><option value="<?= (int)$youthLeague['id'] ?>"><?= acEsc($youthLeague['land'].' · '.$youthLeague['name']) ?></option><?php endforeach ?>
                </select>
                <label for="youth-capacity">Sollgröße</label>
                <input type="number" id="youth-capacity" name="youth_capacity" min="2" max="80" required>
                <button type="submit" class="btn" name="youth_capacity_save" value="1">Speichern</button>
            </form>
        </details>
    <?php endif ?>
    <?php $youthPreview=(string)($_GET['youth_preview']??'');
    if (!RmdYouthCompetitionPlan::integrityReady($db) && in_array($youthPreview,$youthNations,true)):
        try {
            $youthNext=1+RmdCompetitionTimes::sequence((string)($youthCycles[0]['name']??''),0);
            $youthPlan=RmdYouthCompetitionPlan::plan($db,$youthPreview,0,RmdTestSeasonCenter::seasonTimestamp($db),
                array_column(RmdCompetitionTimes::leagues($db,$youthNext),'id')); ?>
            <h3><?= acEsc($youthPreview) ?> · <?= !empty($youthPlan['initial'])?'Ersteinstufung':'Folgesaison' ?></h3>
            <p>Die Kaderprüfung verwendet das aktuelle Spielweltdatum. Bei der Saisonerstellung gilt der gewählte Starttermin.</p>
            <?php if (!$youthPlan): ?><p>Für die ausgewählte Nation sind noch keine teilnehmenden Vereine vorhanden.</p><?php endif ?>
            <?php foreach ($youthPlan['leagues']??[] as $youthDivision): ?>
                <h4><?= acEsc($youthDivision['name']) ?></h4>
                <ol><?php foreach ($youthPlan['placed'][(int)$youthDivision['id']] as $youthClub):
                    $youthRating=$youthPlan['ratings'][$youthClub]; ?>
                    <li><?= acEsc($youthRating['name']) ?>
                        <?php if ($youthPlan['initial']): ?> · <?= number_format($youthRating['score'],2,',','.') ?><?php endif ?>
                        <?php if (!$youthRating['fit']): ?> · <strong>Kader prüfen</strong> <?= acEsc(implode(', ',$youthRating['issues'])) ?><?php endif ?>
                    </li>
                <?php endforeach ?></ol>
            <?php endforeach ?>
        <?php } catch (DomainException $youthError) { ?>
            <p role="status"><?= acEsc($youthError->getMessage()) ?></p>
        <?php } ?>
    <?php endif ?>
</section>
