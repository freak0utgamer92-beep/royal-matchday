<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
$esc=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
$input=$_GET['competition_scenario']??null;
$defaults=['tier'=>2,'fixtures'=>34,'wins'=>20,'draws'=>8,'clubs'=>18,'rank'=>1,'relegation'=>3,'promotion'=>1];
$comparison=null;
if ($club && $season) {
    $leagueSeason=$query("SELECT S.id,L.league_level,L.relegate_count,
        (SELECT COUNT(*) FROM team_league_statistics T WHERE T.season_id=S.id) clubs
        FROM saison S JOIN liga L ON L.id=S.liga_id
        WHERE COALESCE(L.is_reserve,0)=0
        AND ((?>0 AND S.season_cycle_id=?) OR (?=0 AND S.id=?))
        AND EXISTS (SELECT 1 FROM spiel M WHERE M.saison_id=S.id AND M.spieltyp='Ligaspiel'
            AND (M.home_verein=? OR M.gast_verein=?))
        ORDER BY S.id DESC",[(int)$season['cycle'],(int)$season['cycle'],(int)$season['cycle'],(int)$season['id'],$clubId,$clubId]);
    if (count($leagueSeason)===1) {
        $period=$leagueSeason[0];
        $fixture=$query("SELECT COUNT(*) fixtures,SUM(M.berechnet='1') played,
            SUM(M.berechnet='1' AND IF(M.home_verein=?,M.home_tore>M.gast_tore,M.gast_tore>M.home_tore)) wins,
            SUM(M.berechnet='1' AND M.home_tore=M.gast_tore) draws
            FROM spiel M WHERE M.saison_id=? AND M.spieltyp='Ligaspiel' AND (M.home_verein=? OR M.gast_verein=?)",
            [$clubId,(int)$period['id'],$clubId,$clubId])[0];
        $tier=(int)$period['league_level'];
        if (isset(CompetitionEconomyPreview::LEAGUE[$tier]) && (int)$fixture['fixtures']>0) {
            $clubsInTable=(int)$period['clubs'];
            $observedRank=null;
            if ($season['closed'] && $season['cycle'] && $query("SHOW TABLES LIKE 'rmd_world_club_snapshot'")) {
                $observedRank=(int)($query('SELECT table_rank FROM rmd_world_club_snapshot WHERE cycle_id=? AND club_id=?',
                    [(int)$season['cycle'],$clubId])[0]['table_rank']??0);
            }
            $fixtures=(int)$fixture['fixtures'];
            $defaults=['tier'=>$tier,'fixtures'=>$fixtures,'wins'=>(int)$fixture['wins'],'draws'=>(int)$fixture['draws'],
                'clubs'=>$clubsInTable>=2?$clubsInTable:min(100,max(2,intdiv($fixtures,2)+1)),
                'rank'=>$observedRank>0?$observedRank:1,'relegation'=>(int)$period['relegate_count'],'promotion'=>0];
            $comparison=['played'=>(int)$fixture['played'],'rank'=>$observedRank,'period'=>(int)$period['id']];
        }
    }
}
foreach ($defaults as $key=>$value) {
    if (is_array($input) && array_key_exists($key,$input)) {
        $parsed=filter_var($input[$key],FILTER_VALIDATE_INT);
        if ($parsed!==false) $defaults[$key]=$parsed;
    }
}
$tvAmount=filter_var($_GET['competition_tv_amount']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2000000000]]);
$amounts=[];
$error='';
try {
    $leagueArguments=array_replace($defaults,['promotion'=>(bool)$defaults['promotion']]);
    $leagueArguments['tv']=$tvAmount===false?0:$tvAmount;
    $amounts=CompetitionEconomyPreview::league(...array_values($leagueArguments));
} catch (DomainException $problem) {
    $error=$problem->getMessage();
}
$fundInput=filter_var($_GET['solidarity_budget']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000000000]]);
$eligible=[];
foreach (CompetitionEconomyPreview::LEAGUE as $tier=>$_) {
    $eligible[$tier]=filter_var($_GET['eligible'][$tier]??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]])?:0;
}
$fund=$fundInput?CompetitionEconomyPreview::solidarity($fundInput,$eligible):[];
$champions=[];
foreach (['cl'=>[6,2],'el'=>[6,2],'ecl'=>[5,1]] as $code=>[$wins,$draws]) {
    $champions[CompetitionEconomyPreview::CUPS[$code][0]]=array_sum(CompetitionEconomyPreview::cup(
        $code,$wins,$draws,1,['r16','quarter','semi','final','title']));
}
?>
<section class="ac-settings-card" id="competitioncore">
    <h2>CompetitionCore · Wirtschaftssimulation</h2>
    <?php
    (static function () use ($esc,$money,$site,$club,$season,$clubId,$seasonId) {
        require __DIR__.'/competition-economy-season-scenarios.php';
    })();
    ?>
    <h3>Liga-Prämienrechner</h3>
    <p>Balancing-Entwurf pro RMD-Saison. Liga-Spielprämien werden auf <?= CompetitionEconomyPreview::REFERENCE_FIXTURES ?> Spiele normiert. Die TV-Grundversorgung kann als eigener Szenariowert aus der Tabelle oben übernommen werden.</p>
    <?php if ($comparison): ?>
        <p>Spielplandaten für <?= $esc($club['name']) ?> · <?= (int)$comparison['played'] ?> Spiele mit verbuchtem Ergebnis.
            <?= $comparison['rank']?'Die Platzierung stammt aus dem Saisonarchiv.':'Die Abschlussplatzierung ist eine Eingabe für das Szenario.' ?></p>
    <?php endif ?>
    <form method="get" action="#competitioncore">
        <input type="hidden" name="site" value="<?= $esc($site) ?>">
        <?php if ($club): ?><input type="hidden" name="finance_club" value="<?= $clubId ?>"><?php endif ?>
        <?php if ($season): ?><input type="hidden" name="finance_season" value="<?= $seasonId ?>"><?php endif ?>
        <div class="ac-settings-grid">
        <label>TV-Grundversorgung in Euro <input name="competition_tv_amount" type="number" min="0" max="2000000000" value="<?= (int)$tvAmount ?>" required></label>
        <?php foreach (['tier'=>['Ligaebene',1,4],'fixtures'=>['Ligaspiele pro Verein',1,200],'wins'=>['Siege',0,200],
            'draws'=>['Unentschieden',0,200],'clubs'=>['Vereine in der Liga',2,100],'rank'=>['Abschlussplatz',1,100],
            'relegation'=>['Direkte Abstiegsplätze',0,99]] as $key=>[$label,$min,$max]): ?>
            <label><?= $esc($label) ?><input name="competition_scenario[<?= $esc($key) ?>]" type="number" min="<?= $min ?>"
                max="<?= $max ?>" value="<?= $defaults[$key] ?>" required></label>
        <?php endforeach ?>
        <label><input type="hidden" name="competition_scenario[promotion]" value="0">
            <input type="checkbox" name="competition_scenario[promotion]" value="1" <?= $defaults['promotion']?'checked':'' ?>> Aufstieg im Szenario</label>
        </div>
        <button type="submit" class="btn btn-primary">Szenario berechnen</button>
    </form>
    <?php if ($error): ?><p role="alert"><?= $esc($error) ?></p><?php endif ?>
    <?php if ($amounts): ?>
        <table class="table"><thead><tr><th>Ligaeinnahmen im Szenario</th><th>Betrag</th></tr></thead><tbody>
            <?php foreach ($amounts as $label=>$amount): ?><tr><th scope="row"><?= $esc($label) ?></th><td><?= $money($amount) ?></td></tr><?php endforeach ?>
            <tr><th scope="row">Gesamt</th><td><strong><?= $money(array_sum($amounts)) ?></strong></td></tr>
        </tbody></table>
    <?php endif ?>
    <?php if ($club && $season):
        $booked=$query("SELECT COALESCE(SUM(IF(betrag>0 AND finance_source_system IN ('sponsor','sponsoring'),betrag,0)),0) sponsorship,
            COALESCE(-SUM(IF(betrag<0 AND (finance_source_system='payroll'
                OR finance_category IN ('wages','bonuses')),betrag,0)),0) payroll,
            COALESCE(SUM(IF(betrag>0 AND finance_source_system='competition' AND finance_reference_type='league',betrag,0)),0) league_prizes
            FROM konto WHERE $scope")[0];
        $salary=0;
        foreach ($clubIds as $team) {
            $salary+=SeasonEndSalaryPaymentsService::seniorSeasonCompensation($db,(int)$team)['total'];
        }
        ?>
        <h3>Vergleich mit der Vereinsbuchhaltung</h3>
        <table class="table"><thead><tr><th><?= $esc($club['name'].' · '.$season['name']) ?></th><th>Betrag</th></tr></thead><tbody>
            <tr><th scope="row">Verbuchte Einnahmen</th><td><?= $money($total['income']) ?></td></tr>
            <tr><th scope="row">Davon separat erfasstes Sponsoring</th><td><?= $money($booked['sponsorship']) ?></td></tr>
            <tr><th scope="row">Davon eindeutig zugeordnete Liga-Preisgelder</th><td><?= $money($booked['league_prizes']) ?></td></tr>
            <tr><th scope="row">Verbuchte Ausgaben</th><td><?= $money($total['expense']) ?></td></tr>
            <tr><th scope="row">Davon separat erfasste Personalausgaben</th><td><?= $money($booked['payroll']) ?></td></tr>
            <tr><th scope="row">Aktueller Profikader einschließlich Reserve · Gehälter und aufgelaufene Prämien</th><td><?= $money($salary) ?></td></tr>
            <?php if ($amounts): ?>
            <tr><th scope="row">Differenz der modellierten Platzierungsprämie zu eindeutig zugeordneten Liga-Preisgeldern</th><td><?= $money($amounts['Platzierungsprämie']-(int)$booked['league_prizes']) ?></td></tr>
            <?php endif ?>
        </tbody></table>
        <p>Der aktuelle Kaderwert für Gehälter und Prämien verwendet den heutigen Vertrags- und Leistungsstand. Altbuchungen ohne passende Kennung sind in den Gesamtsummen enthalten. Die Differenz vergleicht ausschließlich die eindeutig zugeordneten Liga-Preisgelder. Sie bildet keinen vollständigen Saisonüberschuss ab.</p>
    <?php else: ?>
        <p>Für den Abgleich mit tatsächlichen Buchungen oben einen Verein und eine Saison auswählen.</p>
    <?php endif ?>
    <details><summary>Beispielauszahlungen für internationale Titel</summary>
        <p>Direkter Achtelfinaleinzug, sechs Siege und zwei Remis in CL/EL, fünf Siege und ein Remis in der ECL.</p>
        <dl><?php foreach ($champions as $label=>$amount): ?><dt><?= $esc($label) ?></dt><dd><?= $money($amount) ?></dd><?php endforeach ?></dl>
    </details>
    <details><summary>Nationale Pokale und Youth League</summary>
        <table class="table"><thead><tr><th>Prämie</th><th>Nationaler Pokal</th><th>Youth League</th></tr></thead><tbody>
        <?php $national=CompetitionEconomyPreview::CUPS['national']; $youth=CompetitionEconomyPreview::CUPS['youth']; ?>
        <tr><th scope="row">Teilnahme</th><td><?= $money($national[1]) ?></td><td><?= $money($youth[1]) ?></td></tr>
        <tr><th scope="row">Sieg in der Ligaphase</th><td>–</td><td><?= $money($youth[2]) ?></td></tr>
        <tr><th scope="row">Remis in der Ligaphase</th><td>–</td><td><?= $money($youth[3]) ?></td></tr>
        <?php foreach (CompetitionEconomyPreview::ROUNDS as $code=>$name): if (!isset($national[5][$code]) && !isset($youth[5][$code])) continue; ?>
            <tr><th scope="row"><?= $esc($name) ?></th><td><?= isset($national[5][$code])?$money($national[5][$code]):'–' ?></td>
            <td><?= isset($youth[5][$code])?$money($youth[5][$code]):'–' ?></td></tr>
        <?php endforeach ?>
        </tbody></table>
    </details>
    <details<?= $fund?' open':'' ?>><summary>Solidaritätsfonds simulieren</summary>
        <p>Der Entwurf reserviert 10 % des geplanten internationalen Prämienbudgets. Anteile ohne Empfänger bleiben im Fonds.</p>
        <form method="get" action="#competitioncore">
            <input type="hidden" name="site" value="<?= $esc($site) ?>">
            <?php if ($club): ?><input type="hidden" name="finance_club" value="<?= $clubId ?>"><?php endif ?>
            <?php if ($season): ?><input type="hidden" name="finance_season" value="<?= $seasonId ?>"><?php endif ?>
            <?php foreach ($defaults as $key=>$value): ?>
                <input type="hidden" name="competition_scenario[<?= $esc($key) ?>]" value="<?= $value ?>">
            <?php endforeach ?>
            <input type="hidden" name="competition_tv_amount" value="<?= (int)$tvAmount ?>">
            <label>Internationales Prämienbudget in Euro <input name="solidarity_budget" type="number" min="0"
                max="1000000000000" value="<?= (int)$fundInput ?>" required></label>
            <?php foreach ($eligible as $tier=>$count): ?>
                <label><?= $tier ?>. Liga · anspruchsberechtigte Vereine <input name="eligible[<?= $tier ?>]"
                    type="number" min="0" max="10000" value="<?= $count ?>" required></label>
            <?php endforeach ?>
            <button type="submit" class="btn">Fonds berechnen</button>
        </form>
        <?php if ($fund): ?>
        <table class="table"><thead><tr><th>Ligaebene</th><th>Teiltopf</th><th>Je berechtigtem Verein</th></tr></thead><tbody>
            <?php foreach ($fund as $tier=>$group): ?><tr><th scope="row"><?= $tier ?>. Liga</th>
                <td><?= $money($group['budget']) ?></td><td><?= $group['clubs']?$money($group['per_club']):'Keine Empfänger' ?></td></tr><?php endforeach ?>
        </tbody></table>
        <?php endif ?>
    </details>
</section>
