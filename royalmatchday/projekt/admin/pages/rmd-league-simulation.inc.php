<?php
require_once BASE_FOLDER.'/classes/services/LeagueReputationService.class.php';
$leagueConfig = LeagueReputationService::settings($db);
$leagueSeeds = LeagueReputationService::seeds($db,$leagueConfig);
$worldSeeds = array_column($leagueSeeds,null,'key');
$worldParam = static fn(string $key): string=>is_scalar($_GET[$key] ?? null)?(string)$_GET[$key]:'';
$firstKey = isset($worldSeeds[$worldParam('world_league')])?$worldParam('world_league'):'NL-1';
$secondKey = isset($worldSeeds[$worldParam('world_other')])?$worldParam('world_other'):'DE-1';
$firstScenario = isset(WorldDynamicsSimulation::SCENARIOS[$worldParam('world_scenario')])?$worldParam('world_scenario'):'international';
$secondScenario = isset(WorldDynamicsSimulation::SCENARIOS[$worldParam('world_other_scenario')])?$worldParam('world_other_scenario'):'steady';
$worldYears = max(1,min(10,(int)($worldParam('world_years')?:10)));
$rtEscape = static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<link rel="stylesheet" href="../css/rmd-technology.css?v=1">
<script defer src="js/rmd-league-simulation.js?v=1"></script>
<section class="rt-card" id="rmd-lab-leagues" data-league-lab>
    <h2 class="rt-bar">WorldDynamics · Ligareputation</h2>
    <div class="rt-body">
        <p>Verändere die Startfaktoren oder das Gewicht internationaler Leistungen. Die Vorschau bleibt im Browser.</p>
        <script type="application/json" data-league-data><?= json_encode(['leagues'=>$leagueSeeds,'weights'=>$leagueConfig['weights'],'configVersion'=>(int)$leagueConfig['id']],
            JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
        <label>Liga <select data-league-select>
        <?php foreach ($leagueSeeds as $row): ?>
            <option value="<?= $rtEscape($row['key']) ?>"><?= $rtEscape($row['country'].' · '.$row['league_name']) ?></option>
        <?php endforeach ?>
        </select></label>
        <dl class="rt-tiles rt-lab-totals" aria-live="polite">
            <div><dt>Ausgangswert</dt><dd data-league-base></dd></div>
            <div><dt>Simulation</dt><dd data-league-result></dd></div>
            <div><dt>Veränderung</dt><dd data-league-change></dd></div>
        </dl>
        <div class="rt-sliders">
        <?php foreach (LeagueReputationService::FACTORS as $i=>$factor): ?>
            <label><?= $rtEscape($factor) ?> <small data-league-weight="<?= $i ?>"></small>
                <input type="range" min="0" max="100" step=".01" data-league-factor="<?= $i ?>"><output data-league-value="<?= $i ?>"></output>
            </label>
        <?php endforeach ?>
        </div>
        <label>Gewicht internationaler Leistungen (Rest proportional)
            <input type="range" min="0" max="100" step="1" data-league-weight-slider>
        </label>
        <div class="rt-actions">
            <button type="button" class="btn" data-league-reset>Zurücksetzen</button>
            <button type="button" class="btn" data-league-copy>Werte kopieren</button>
            <button type="button" class="btn" data-league-save>Testlauf im Browser speichern</button>
        </div>
        <p role="status" data-league-feedback></p>
        <details><summary>Testläufe dieses Browsers</summary><ul data-league-history></ul></details>
    </div>
</section>

<section class="rt-card" id="rmd-lab-world-forecast">
    <h2 class="rt-bar">WorldDynamics · Mehrsaisonvergleich</h2>
    <div class="rt-body">
        <p>Vergleiche zwei Entwicklungspfade mit den aktuellen Gewichten und der saisonalen Obergrenze.
            Die Szenarien verändern beobachtete Faktoren im Arbeitsspeicher. In der ersten Saison fließen keine internationalen Ergebnisse ein.</p>
        <form method="get" action="#rmd-lab-world-forecast">
            <input type="hidden" name="site" value="rmd-simulation-lab">
            <div class="rt-sliders">
            <?php foreach ([
                ['world_league','Erste Liga',$worldSeeds,$firstKey],
                ['world_scenario','Erstes Szenario',WorldDynamicsSimulation::SCENARIOS,$firstScenario],
                ['world_other','Zweite Liga',$worldSeeds,$secondKey],
                ['world_other_scenario','Zweites Szenario',WorldDynamicsSimulation::SCENARIOS,$secondScenario],
            ] as [$field,$label,$choices,$selected]): ?>
                <label><?= $rtEscape($label) ?><select name="<?= $rtEscape($field) ?>">
                <?php foreach ($choices as $key=>$choice): ?>
                    <option value="<?= $rtEscape($key) ?>"<?= $key===$selected?' selected':'' ?>><?= $rtEscape(is_array($choice)?$choice['country'].' · '.$choice['league_name']:$choice) ?></option>
                <?php endforeach ?>
                </select></label>
            <?php endforeach ?>
                <label>Saisons <input type="number" name="world_years" min="1" max="10" value="<?= $worldYears ?>" required></label>
            </div>
            <button type="submit" class="btn btn-primary">Szenarien vergleichen</button>
        </form>
        <?php if (isset($worldSeeds[$firstKey],$worldSeeds[$secondKey])):
            $forecast = static function(string $key,string $scenario) use ($worldSeeds,$leagueConfig,$worldYears): array {
                $league = $worldSeeds[$key];
                return WorldDynamicsSimulation::forecast($league,$leagueConfig,$scenario,$worldYears,(int)$league['tier']===1);
            };
            $firstRun = $forecast($firstKey,$firstScenario);
            $secondRun = $forecast($secondKey,$secondScenario);
            $metric = static fn($value)=>$value===null?'—':number_format((float)$value,2,',','.');
        ?>
        <div class="rmd-lab-scroll" tabindex="0" role="region" aria-label="Ergebnisse des Mehrsaisonvergleichs">
        <table class="rmd-lab-table">
            <thead><tr><th>Saison</th><th><?= $rtEscape($worldSeeds[$firstKey]['league_name']) ?></th><th>Veränderung</th>
                <th><?= $rtEscape($worldSeeds[$secondKey]['league_name']) ?></th><th>Veränderung</th></tr></thead>
            <tbody>
            <?php foreach ($firstRun as $year=>$row): ?><tr>
                <th scope="row"><?= $year ?: 'Startwert' ?></th>
                <td><?= $metric($row['score']) ?></td><td><?= $metric($row['delta']) ?></td>
                <td><?= $metric($secondRun[$year]['score']) ?></td><td><?= $metric($secondRun[$year]['delta']) ?></td>
            </tr><?php endforeach ?>
            </tbody>
        </table>
        </div>
        <?php endif ?>
    </div>
</section>
