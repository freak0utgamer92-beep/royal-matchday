<?php
$assignmentNation=$_POST['assignment_nation']??$_GET['assignment_nation']??$_GET['youth_preview']??'';
if (!is_string($assignmentNation) || !in_array($assignmentNation,$youthNations,true)) $assignmentNation='';
$assignmentCanEdit=empty($admin['r_demo']) && (!empty($admin['r_admin']) || !empty($admin['r_daten']));
$assignmentNow=RmdTestSeasonCenter::seasonTimestamp($db);
$assignmentMessage='';
if (isset($_POST['assignment_action'])) {
    if (!$assignmentCanEdit || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        http_response_code(403);
        $assignmentMessage='Die Änderung konnte nicht bestätigt werden.';
    } else {
        try {
            $assignmentAction=$_POST['assignment_action'];
            if ($assignmentAction==='apply' || $assignmentAction==='all') {
                $results=[];
                foreach ($assignmentAction==='all'?$youthNations:array_filter([$assignmentNation]) as $nation) {
                    try {
                        $result=RmdYouthCompetitionPlan::prepare($db,$nation,$assignmentNow,true);
                        $ratings=$result['ratings']??[];
                        $teams=count(array_filter($ratings,static fn($r)=>$r['has_team']));
                        $problems=count(array_filter($ratings,static fn($r)=>!$r['fit']));
                        $results[]=$nation.' · '.count($ratings).' Profivereine erkannt, '.$teams.' Jugendmannschaften vorhanden, '
                            .(int)($result['added']??0).' neu zugeordnet, '.(int)($result['reserved']??0).' vorab belegt, '
                            .$problems.' Vereine mit offenen Kaderfragen';
                    } catch (DomainException $error) {
                        $results[]=$error->getMessage();
                    }
                }
                $assignmentMessage=implode(' | ',$results);
            } elseif ($assignmentNation && $assignmentAction==='repair') {
                if (empty($admin['r_admin'])) {
                    http_response_code(403);
                    throw new DomainException('Für eine Korrektur am veröffentlichten Spielplan werden Administratorrechte benötigt.');
                }
                RmdYouthCompetitionPlan::repairPublished($db,(int)($_POST['assignment_target']??0),
                    RmdYouthCompetitionPlan::openSeason($db,$assignmentNation),(int)($_POST['assignment_team']??0),
                    (int)($_POST['assignment_source']??0));
                $assignmentMessage='Teilnehmerzuordnung anhand des veröffentlichten Spielplans korrigiert.';
            } elseif ($assignmentNation && in_array($assignmentAction,['manual','move'],true)) {
                $source=$assignmentAction==='move'?(int)($_POST['assignment_source']??0):0;
                if ($assignmentAction==='move' && !$source) throw new DomainException('Bitte eine Ausgangsliga auswählen.');
                $selected=$assignmentAction==='move'?[(int)($_POST['assignment_team']??0)]:(array)($_POST['assignment_teams']??[]);
                $count=RmdYouthCompetitionPlan::manual($db,(int)($_POST['assignment_target']??0),
                    RmdYouthCompetitionPlan::openSeason($db,$assignmentNation),$selected,$source);
                $assignmentMessage=$count.' Zuordnungen gespeichert.';
            }
        } catch (DomainException $error) {
            $assignmentMessage=$error->getMessage();
        }
    }
}

$assignmentCountries=$assignmentErrors=[];
$assignmentTotals=array_fill_keys(['clubs','missingClubs','squads','assigned','free','initial','pending'],0);
foreach ($youthNations as $nation) {
    try {
        $country=RmdYouthCompetitionPlan::prepare($db,$nation,$assignmentNow);
        if (!$country) continue;
        $placements=$country['current'];
        foreach ($country['pending'] as $team=>$reservation) {
            if (!empty($reservation['youth_league_id'])) $placements[$team]=(int)$reservation['youth_league_id'];
        }
        $active=array_filter($country['ratings'],static fn($rating)=>$rating['active']);
        $squads=array_filter($active,static fn($rating)=>$rating['has_team']);
        $capacity=array_sum(array_column($country['leagues'],'rmd_capacity'));
        $counts=['clubs'=>count($active),'missingClubs'=>max(0,$capacity-count($active)),
            'squads'=>count($squads),'assigned'=>count($placements),'free'=>max(0,$capacity-count($placements)),
            'initial'=>$country['initial'] && count($placements)<$capacity?1:0,'pending'=>count(array_diff_key($squads,$placements))];
        foreach ($counts as $key=>$count) $assignmentTotals[$key]+=$count;
        $assignmentCountries[$nation]=$country+['counts'=>$counts,'capacity'=>$capacity,'placements'=>$placements];
    } catch (DomainException $error) {
        $assignmentErrors[$nation]=$error->getMessage();
    }
}
$assignmentDetail=$assignmentCountries[$assignmentNation]??null;
$assignmentUrl='?site=manage&amp;entity=youth_league';
?>
<section class="ac-settings-card" id="jugendzuordnung" style="color:#172B4D">
    <div style="background:#0B1730;color:white;border-radius:12px;padding:1rem 1.25rem;margin-bottom:1rem">
        <h2 style="margin:0;color:inherit">Automatische Mannschaftszuordnung</h2>
    </div>
    <?php if ($assignmentMessage): ?><p role="status"><?= acEsc($assignmentMessage) ?></p><?php endif ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Profivereine</th><th>Fehlende Profivereine</th><th>Jugendkader</th><th>Fehlende Kader</th>
            <th>Zuordnungen</th><th>Ohne Liga</th><th>Freie Plätze</th><th>Offene Ersteinteilungen</th><th>Konflikte</th></tr></thead>
        <tbody><tr><td><?= $assignmentTotals['clubs'] ?></td><td><?= $assignmentTotals['missingClubs'] ?></td><td><?= $assignmentTotals['squads'] ?></td>
            <td><?= $assignmentTotals['clubs']-$assignmentTotals['squads'] ?></td><td><?= $assignmentTotals['assigned'] ?></td>
            <td><?= $assignmentTotals['pending'] ?></td><td><?= $assignmentTotals['free'] ?></td><td><?= $assignmentTotals['initial'] ?></td>
            <td><?= count($assignmentErrors) ?></td></tr></tbody>
    </table></div>
    <?php if ($assignmentCanEdit): ?>
        <form method="post" action="<?= $assignmentUrl ?>#jugendzuordnung">
            <?= acActionField($acCsrf) ?>
            <button type="submit" class="btn" name="assignment_action" value="all">Alle Länder prüfen und zuordnen</button>
        </form>
    <?php endif ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Nation</th><th>Jugendkader</th><th>Ligen</th><th>Saison / Soll</th><th>Vorgemerkt</th><th>Ohne Liga</th><th>Freie Plätze</th><th>Saisonvorbereitung</th></tr></thead>
        <tbody>
        <?php foreach ($assignmentCountries as $nation=>$country): ?>
            <tr><th><a href="<?= $assignmentUrl ?>&amp;assignment_nation=<?= rawurlencode($nation) ?>#jugendzuordnung"><?= acEsc($nation) ?></a></th>
                <td><?= $country['counts']['squads'] ?></td><td><?= count($country['leagues']) ?></td>
                <td><?= count($country['current']) ?> / <?= $country['capacity'] ?></td>
                <td><?= count($country['placements'])-count($country['current']) ?></td>
                <td><?= $country['counts']['pending'] ?></td><td><?= $country['counts']['free'] ?></td>
                <td><?= $country['fixed']?'Spielplan oder Saison verbindlich':($country['counts']['initial']?'Ersteinteilung offen':($country['season']?'Teilnehmer prüfen':'Ersteinteilung vorgemerkt')) ?>
                    <?php if ($country['counts']['missingClubs']): ?> · <?= $country['counts']['missingClubs'] ?> Profivereine fehlen<?php endif ?></td></tr>
        <?php endforeach ?>
        <?php foreach ($assignmentErrors as $nation=>$message): ?>
            <tr><th><?= acEsc($nation) ?></th><td colspan="7"><?= acEsc($message) ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
    <?php if ($assignmentDetail): ?>
        <h3><?= acEsc($assignmentNation) ?></h3>
        <p><?= $assignmentDetail['fixed']?'Vormerkungen für die kommende Saison.':'Teilnehmervorschau und aktuelle Zuordnungen.' ?></p>
        <?php if ($assignmentCanEdit): ?>
            <form method="post" action="<?= $assignmentUrl ?>#jugendzuordnung">
                <?= acActionField($acCsrf) ?>
                <input type="hidden" name="assignment_nation" value="<?= acEsc($assignmentNation) ?>">
                <button type="submit" class="btn btn-primary" style="background:#C8102E;border-color:#C8102E;color:white"
                    name="assignment_action" value="apply">Automatische Zuordnung ausführen</button>
            </form>
        <?php endif ?>
        <?php foreach ($assignmentDetail['leagues'] as $division):
            $divisionId=(int)$division['id'];
            $members=array_filter($assignmentDetail['placements'],static fn($id)=>$id===$divisionId);
            $proposed=$assignmentDetail['placed'][$divisionId];
            $free=max(0,(int)$division['rmd_capacity']-count($members)); ?>
            <details>
                <summary><?= acEsc($division['name']) ?> · <?= count($members) ?> / <?= (int)$division['rmd_capacity'] ?></summary>
                <p><strong>Zugeordnet</strong></p>
                <ul><?php foreach ($members as $team=>$league): ?>
                    <li><?= acEsc($assignmentDetail['ratings'][$team]['name']??('Verein '.$team)) ?><?= isset($assignmentDetail['current'][$team])?'':' · Vorläufig zugeordnet' ?>
                        <?php $entry=$assignmentDetail['ratings'][$team]??null; if ($entry): ?>
                            · <?= $entry['players'] ?> Spieler · <?= $entry['eligible'] ?> spielberechtigt
                            <?php if ($entry['issues']): ?> · <?= acEsc(implode(', ',$entry['issues'])) ?><?php endif; ?>
                        <?php endif; ?></li>
                <?php endforeach ?></ul>
                <p><strong>Vorschau</strong></p>
                <ol><?php foreach ($proposed as $team): ?>
                    <li><?= acEsc($assignmentDetail['ratings'][$team]['name']) ?>
                        <?= $assignmentDetail['initial']?' · '.number_format($assignmentDetail['ratings'][$team]['score'],2,',','.') : '' ?>
                        <?php if (!$assignmentDetail['ratings'][$team]['fit']): ?>
                            · <?= acEsc(implode(', ',$assignmentDetail['ratings'][$team]['issues'])) ?>
                        <?php endif ?></li>
                <?php endforeach ?></ol>
                <?php if ($assignmentCanEdit && $assignmentDetail['season'] && !$assignmentDetail['fixed'] && $free): ?>
                    <form method="post" action="<?= $assignmentUrl ?>#jugendzuordnung">
                        <?= acActionField($acCsrf) ?>
                        <input type="hidden" name="assignment_nation" value="<?= acEsc($assignmentNation) ?>">
                        <input type="hidden" name="assignment_target" value="<?= $divisionId ?>">
                        <label for="youth-pick-<?= $divisionId ?>">Manuelle Zuordnung · bis zu <?= $free ?> freie Plätze</label>
                        <select id="youth-pick-<?= $divisionId ?>" name="assignment_teams[]" size="5" multiple required>
                            <?php foreach ($assignmentDetail['ratings'] as $team=>$rating):
                                if (!$rating['has_squad'] || isset($assignmentDetail['placements'][$team])) continue; ?>
                                <option value="<?= (int)$team ?>"><?= acEsc($rating['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                        <button class="btn" name="assignment_action" value="manual">Auswahl zuordnen</button>
                    </form>
                <?php endif ?>
            </details>
        <?php endforeach ?>
        <details><summary>Mannschaften ohne Ligazugehörigkeit und fehlende Jugendkader</summary>
            <ul><?php foreach ($assignmentDetail['ratings'] as $team=>$rating):
                if (isset($assignmentDetail['placements'][$team])) continue; ?>
                <li><?= acEsc($rating['name']) ?> · <?= acEsc(!$rating['has_team']?'Jugendmannschaft fehlt':
                    (!$rating['fit']?implode(', ',$rating['issues']):($assignmentDetail['fixed']?'Für die kommende Saison vorgesehen':
                    (in_array($team,$assignmentDetail['waiting'],true)?'Kein freier Ligaplatz':'Ersteinteilung ausstehend')))) ?></li>
            <?php endforeach ?></ul>
        </details>
        <?php $assignmentRepair=$assignmentDetail['fixed'] && !empty($admin['r_admin']);
        if ($assignmentCanEdit && ($assignmentRepair || ($assignmentDetail['season'] && !$assignmentDetail['fixed']))
            && $assignmentDetail['current'] && count($assignmentDetail['leagues'])>1): ?>
            <details><summary><?= $assignmentRepair?'Zuordnung anhand des Spielplans korrigieren':'Bestehende Zuordnung verschieben' ?></summary>
                <?php if ($assignmentRepair): ?><p>Die Korrektur ist möglich, wenn der veröffentlichte Spielplan die Mannschaft eindeutig der Zielliga zuordnet.</p><?php endif ?>
                <form method="post" action="<?= $assignmentUrl ?>#jugendzuordnung">
                    <?= acActionField($acCsrf) ?>
                    <input type="hidden" name="assignment_nation" value="<?= acEsc($assignmentNation) ?>">
                    <label for="assignment-team">Mannschaft</label>
                    <select id="assignment-team" name="assignment_team" required>
                        <?php foreach ($assignmentDetail['current'] as $team=>$league): ?>
                            <option value="<?= (int)$team ?>"><?= acEsc($assignmentDetail['ratings'][$team]['name']??('Verein '.$team)) ?></option>
                        <?php endforeach ?>
                    </select>
                    <?php foreach (['source'=>'Ausgangsliga','target'=>'Zielliga'] as $field=>$label): ?>
                        <label for="assignment-<?= $field ?>"><?= $label ?></label>
                        <select id="assignment-<?= $field ?>" name="assignment_<?= $field ?>" required>
                            <option value="">Auswählen</option>
                            <?php foreach ($assignmentDetail['leagues'] as $division): ?>
                                <option value="<?= (int)$division['id'] ?>"><?= acEsc($division['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    <?php endforeach ?>
                    <button class="btn" name="assignment_action" value="<?= $assignmentRepair?'repair':'move' ?>">
                        <?= $assignmentRepair?'Spielplan prüfen und Zuordnung korrigieren':'Verschiebung bestätigen' ?>
                    </button>
                </form>
            </details>
        <?php endif ?>
    <?php endif ?>
</section>
