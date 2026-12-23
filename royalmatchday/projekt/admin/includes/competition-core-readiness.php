<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;

$q = static fn($sql, $args = []) => RmdSpotlightService::query($db, $sql, $args);
$amount = static fn(int $value): string => number_format($value, 0, ',', '.').' €';
$installed = DatabaseMigrationService::isMigrationApplied($db, '202612100003')
    && $q("SHOW COLUMNS FROM competition_config LIKE 'competitioncore_rules'");
?>
<section class="competition-card" id="competitioncore-10">
    <h3>CompetitionCore 1.0 · Saisonvorbereitung</h3>
    <?php if (!$installed): ?>
        <p>Die Zielkonfiguration wird mit der Datenbankmigration 202612100003 eingerichtet.</p>
    <?php else:
        $national = [];
        $international = [];
        foreach ($q('SELECT competition_type,country_key,display_name,active,competitioncore_rules
            FROM competition_config WHERE competitioncore_rules IS NOT NULL') as $row) {
            $rules = json_decode($row['competitioncore_rules'], true, 512, JSON_THROW_ON_ERROR);
            if ($row['competition_type'] === 'national_cup') $national[] = $rules;
            if ($row['competition_type'] === 'international_club') $international[$row['country_key']] = $rules;
        }
        $leagueCounts = [];
        foreach ($q("SELECT L.id,L.land,L.name,L.visibility_mode,L.logo,L.promote_count,L.relegate_count,
            L.national_cup_eligible,L.international_eligible,COUNT(V.id) clubs
            FROM liga L LEFT JOIN verein V ON V.liga_id=L.id AND V.status='1'
                AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.nationalteam,'0')='0'
            WHERE COALESCE(L.is_reserve,0)=0 GROUP BY L.id") as $row) {
            $leagueCounts[(int)$row['id']] = $row;
        }
        usort($national, static fn($a, $b) => strcmp($a['country'] ?? $a['national_cup'], $b['country'] ?? $b['national_cup']));
        $sort = array_flip(array_keys(CompetitionCoreConfiguration::international()));
        uksort($international, static fn($a, $b) => ($sort[$a] ?? 9) <=> ($sort[$b] ?? 9));
        ?>
        <p>Die Vorschau verwendet die vorbereiteten Vorlagen und die vorhandenen Vereine. Die Freigabe erfordert besetzte Wettbewerbe und gedeckte Prämienbudgets.</p>
        <div style="overflow-x:auto">
            <table class="table">
                <caption>Nationale Zielstruktur und Deckungsprüfung</caption>
                <thead><tr><th>Nation und Pokal</th><th>Profiligen und Vereine</th><th>TV-Basis</th><th>Prämienbedarf</th><th>Prämienbudget aus TV und Abgaben</th><th>Offener Finanzierungsbedarf</th></tr></thead>
                <tbody>
                <?php foreach ($national as $rules):
                    $inputs = [];
                    foreach ($rules['leagues'] as $tier => $id) {
                        $league = $leagueCounts[(int)$id] ?? [];
                        $clubs = (int)($league['clubs'] ?? 0);
                        $inputs[$tier] = ['clubs'=>$clubs, 'cup_clubs'=>!empty($league['national_cup_eligible']) ? $clubs : 0,
                            'promote'=>(int)($league['promote_count'] ?? 0), 'relegate'=>(int)($league['relegate_count'] ?? 0)];
                    }
                    $forecast = CompetitionCoreConfiguration::nationalBudget($inputs); ?>
                    <tr>
                        <th scope="row"><?= escapeOutput($rules['country'] ?? $leagueCounts[(int)$rules['leagues'][1]]['land'] ?? '') ?><br>
                            <?= escapeOutput($rules['national_cup']) ?></th>
                        <td><?php foreach ($rules['leagues'] as $tier => $id):
                            $league = $leagueCounts[(int)$id] ?? [];
                            ?>
                            <div><?= escapeOutput($league['name'] ?? 'Liga fehlt') ?> · <?= $inputs[$tier]['clubs'] ?> Vereine
                                <?= ($league['visibility_mode'] ?? '') === 'disabled' ? ' · vorbereitet' : '' ?>
                                <?= empty($league['logo']) ? ' · Logo fehlt' : '' ?></div>
                        <?php endforeach ?></td>
                        <td><?= $amount($forecast['tv']) ?></td>
                        <td><?= $amount($forecast['maximum']) ?></td>
                        <td><?= $amount($forecast['funding']) ?></td>
                        <td><?= $amount($forecast['shortfall']) ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <p>Die nationale Rechnung unterstellt Hin- und Rückspiele, eine Pokalhauptrunde mit bis zu 32 Teams und 60 % der regulären Verbandsmittel für Prämien. Zusätzliche Zuschüsse sind in den Zahlen noch offen.</p>
        <div style="overflow-x:auto">
            <table class="table">
                <caption>Startplätze der ersten internationalen Saison</caption>
                <thead><tr><th>Nation</th><th>CL</th><th>EL</th><th>ECL</th><th>Vereine in zugelassenen Ligen</th><th>Fehlende Kandidaten</th></tr></thead>
                <tbody>
                <?php foreach ($national as $rules):
                    $candidates = 0;
                    foreach ($rules['leagues'] as $tier=>$id) {
                        $league = $leagueCounts[(int)$id] ?? [];
                        if ((int)$tier === 1 && in_array($league['visibility_mode'] ?? '', ['active','background'], true)) {
                            $candidates += (int)$league['clubs'];
                        }
                    }
                    $slots = CompetitionCoreQualification::SLOTS; ?>
                    <tr><th scope="row"><?= escapeOutput($rules['country'] ?? $leagueCounts[(int)$rules['leagues'][1]]['land'] ?? '') ?></th>
                        <td><?= (int)$slots['cl'] ?></td><td><?= (int)$slots['el'] ?></td><td><?= (int)$slots['ecl'] ?></td>
                        <td><?= $candidates ?></td><td><?= max(0, array_sum($slots) - $candidates) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <p>Die Kandidatenzahl verwendet die aktuell zugelassenen Ligen. Die sportliche Qualifikation und verfügbare Jugendkader sind zusätzlich zu prüfen.</p>
        <div style="overflow-x:auto">
            <table class="table">
                <caption>Internationale Vorlagen ab Saison 2</caption>
                <thead><tr><th>Wettbewerb</th><th>Zielgröße</th><th>TV-Basis</th><th>Prämienbudget</th><th>Maximalverpflichtung</th><th>Budgetrest</th></tr></thead>
                <tbody>
                <?php foreach ($international as $rules): $budget = CompetitionCoreConfiguration::internationalBudget($rules); ?>
                    <tr><th scope="row"><?= escapeOutput($rules['name']) ?></th><td><?= (int)$rules['teams'] ?></td>
                        <td><?= $amount($rules['tv']) ?></td><td><?= $amount($budget['budget']) ?></td>
                        <td><?= $amount($budget['maximum']) ?></td><td><?= $amount($budget['headroom']) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <p>Die internationalen Werte sind Vorlagen für den späteren Saisonbetrieb.</p>
    <?php endif ?>
</section>

