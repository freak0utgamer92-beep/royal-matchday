<?php
$archiveYear=(int)($_GET['archive_year']??0);
if ($archiveYear<2020 || $archiveYear>2099) $archiveYear=0;
$archiveWhere=$archiveYear?' AND E.real_at>=? AND E.real_at<?':'';
$archiveArgs=$archiveYear?[strtotime($archiveYear.'-01-01'),strtotime(($archiveYear+1).'-01-01')]:[];
$snapshots=$q("SELECT E.cycle_id,E.phase,E.real_at,E.completed_at,C.name
    FROM rmd_evolution_event E JOIN season_cycle C ON C.id=E.cycle_id
    WHERE E.status='done'$archiveWhere ORDER BY E.real_at DESC,E.cycle_id DESC,E.phase LIMIT 36",$archiveArgs);
$selectedArchive=null;
foreach ($snapshots as $snapshot) {
    if ((int)$snapshot['cycle_id']===$cycle && $snapshot['phase']===$phase) {
        $selectedArchive=$snapshot;
        break;
    }
}
$selectedArchive??=$snapshots[0]??null;
?>
<details<?= !empty($_GET['monitor'])?' open':'' ?>>
<summary>Entwicklungsmonitor und Marktwertentwicklung</summary>
<form method="get">
    <input type="hidden" name="site" value="rmd-technology">
    <input type="hidden" name="tab" value="playerevolution">
    <input type="hidden" name="monitor" value="1">
    <label>Kalenderjahr <input name="archive_year" type="number" min="2020" max="2099"
        value="<?= $archiveYear ?: '' ?>" placeholder="Alle Jahre"></label>
    <button type="submit">Archiv filtern</button>
</form>
<?php if (!$selectedArchive): ?>
    <p>Für diesen Zeitraum liegt noch kein abgeschlossenes Update vor.</p>
<?php else:
    $snapshotArgs=[(int)$selectedArchive['cycle_id'],$selectedArchive['phase']];
    $data=$q("WITH players AS (
        SELECT I.squad,
        CASE WHEN I.age=0 THEN 'Unbekannt' WHEN I.age<18 THEN 'Unter 18' WHEN I.age<21 THEN '18–20'
            WHEN I.age<25 THEN '21–24' WHEN I.age<30 THEN '25–29' WHEN I.age<35 THEN '30–34' ELSE 'Ab 35' END age_group,
        COALESCE(L.name,'Keine Ligareferenz im Archiv') league,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(I.outcome,'$.after.strength')) AS DECIMAL(7,4)) strength,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(I.outcome,'$.after.potential')) AS DECIMAL(7,4)) potential,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(I.outcome,'$.before.market_value')) AS UNSIGNED) market_before,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(I.outcome,'$.after.market_value')) AS UNSIGNED) market_after,
        CAST(JSON_UNQUOTE(JSON_EXTRACT(I.forecast,'$.age_effect')) AS DECIMAL(10,4)) age_effect,
        I.delta,I.breakthrough
        FROM rmd_evolution_item I
        LEFT JOIN liga L ON L.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(I.forecast,'$.league_id')) AS UNSIGNED)
        WHERE I.cycle_id=? AND I.phase=? AND JSON_CONTAINS_PATH(I.outcome,'one','$.after.strength')=1
    ), roster_groups AS (
        SELECT 'Gesamt' category,'Alle Spieler' label,P.* FROM players P
        UNION ALL SELECT 'Mannschaft',squad,P.* FROM players P
        UNION ALL SELECT 'Alter',age_group,P.* FROM players P
        UNION ALL SELECT 'Liga',league,P.* FROM players P
    )
    SELECT category,label,COUNT(*) n,AVG(strength) strength,AVG(NULLIF(potential,0)) potential,AVG(delta) delta,
        AVG(CASE WHEN age_effect<0 THEN age_effect END) age_loss,SUM(breakthrough) talent,
        SUM(strength>80) over80,SUM(strength>90) over90,SUM(strength>95) over95,
        SUM(market_before) market_before,SUM(market_after) market_after
    FROM roster_groups GROUP BY category,label ORDER BY FIELD(category,'Gesamt','Mannschaft','Alter','Liga'),label",$snapshotArgs);
    $money=static fn($value)=>$value===null?'–':number_format((float)$value,0,',','.').' €';
    ?>
    <p>
    <?php foreach ($snapshots as $snapshot): ?>
        <a href="<?= $esc($link(['cycle'=>$snapshot['cycle_id'],'phase'=>$snapshot['phase'],'archive_year'=>$archiveYear,'monitor'=>1,'simulate'=>0])) ?>">
            <?= $esc($snapshot['name'].' · '.PlayerEvolutionCycleService::PHASES[$snapshot['phase']].' · '.date('d.m.Y',(int)$snapshot['real_at'])) ?>
        </a><br>
    <?php endforeach ?>
    </p>
    <div style="overflow:auto">
    <table class="table table-striped">
        <caption><?= $esc($selectedArchive['name'].' · '.PlayerEvolutionCycleService::PHASES[$selectedArchive['phase']]) ?></caption>
        <thead><tr><th>Gruppe</th><th>Spieler</th><th>Ø Stärke</th><th>Ø Potenzial</th><th>Ø Stärkeänderung</th>
            <th>Ø Altersverlust¹</th><th>Stärke &gt;80 / &gt;90 / &gt;95</th><th>Talentdurchbrüche</th><th>Marktwert vorher / nachher</th></tr></thead>
        <tbody>
        <?php foreach ($data as $group): ?>
            <tr><th scope="row"><?= $esc($group['category'].' · '.($squads[$group['label']]??$group['label'])) ?></th>
                <td><?= (int)$group['n'] ?></td><td><?= $esc(PlayerRatingService::format($group['strength'])) ?></td>
                <td><?= $esc(PlayerRatingService::format($group['potential'])) ?></td><td><?= $esc(PlayerRatingService::formatChange($group['delta'])) ?></td>
                <td><?= $group['age_loss']===null?'–':$esc(number_format((float)$group['age_loss'],3,',','.')) ?></td>
                <td><?= (int)$group['over80'] ?> / <?= (int)$group['over90'] ?> / <?= (int)$group['over95'] ?></td>
                <td><?= (int)$group['talent'] ?></td><td><?= $esc($money($group['market_before']).' / '.$money($group['market_after'])) ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table>
    </div>
    <p><small>¹ Interne altersbedingte Attributpunkte der betroffenen Spieler je Update.</small></p>
<?php endif ?>
</details>
