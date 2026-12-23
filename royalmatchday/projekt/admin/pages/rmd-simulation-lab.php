<?php
if (empty($admin['r_admin']) || !empty($admin['r_demo'])) return;
require_once BASE_FOLDER.'/classes/services/RmdSimulationLabQueue.class.php';
$escape = static fn($value) => htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$areas = [
    ['icon-play','Match-Engine','#rmd-lab-match'],['icon-screenshot','Taktik','#rmd-lab-match','press'],
    ['icon-signal','Spielerentwicklung','#rmd-lab-development'],['icon-briefcase','Wirtschaft','#rmd-lab-checks',null,'finance'],
    ['icon-trophy','Wettbewerbe','#rmd-lab-checks',null,'competitions'],['icon-exchange','Verträge & Transfers','#rmd-lab-checks',null,'transfers'],
    ['icon-group','Jugendentwicklung','#rmd-lab-development',null,'youth'],['icon-globe','Ligareputation','#rmd-lab-leagues'],['icon-check','Regressionstests','#rmd-lab-checks',null,'regressions'],
];
$counts = [100=>'Schnelltest',1000=>'Standardtest',5000=>'Coverage-Test',10000=>'Balancingtest',50000=>'Umfangreicher lokaler Test'];
$local = RmdSimulationLab::isLocalRequest($_SERVER);
$state = $_SESSION['rmd_simulation_lab'] ?? ['history'=>[]];
$owner = (int)($admin['id']??0);
$queue = isset($db) && $owner>0 && RmdSimulationLabQueue::ready($db);
$run = $queue ? RmdSimulationLabQueue::latest($db,$owner) : null;
unset($state['run']);
if ($run) $state['run'] = array_diff_key($run,array_flip(['score_rows','coverage']))+['coverage_available'=>!empty($run['coverage'])];
$state['archives'] = $queue ? RmdSimulationLabQueue::archives($db,$owner) : [];
$state['metrics'] = RmdSimulationLab::metrics($run ?? []);
$state['reference'] = RmdSimulationLab::reference($run ?? []);
$state['shot_zone_labels'] = MatchEventMetrics::SHOT_ZONES;
?>
<link rel="stylesheet" href="css/rmd-simulation-lab.css?v=3">
<script defer src="js/rmd-simulation-lab.js?v=11"></script>
<div class="rmd-lab" data-rmd-lab data-csrf="<?= $escape($acCsrf) ?>">
    <header class="rmd-lab-hero">
        <img src="../img/royal-matchday-logo.png" alt="Royal Matchday">
        <h1>RMD Simulation Lab</h1>
        <p>Match-Engine · Qualitätskontrolle</p>
    </header>
    <nav class="rmd-lab-areas" aria-label="Testbereiche">
        <?php foreach ($areas as $area) { ?>
        <a href="<?= $escape($area[2]) ?>"<?= isset($area[3]) ? ' data-lab-scenario="'.$escape($area[3]).'"' : '' ?>
           <?= isset($area[4]) ? ' data-lab-area="'.$escape($area[4]).'"' : '' ?>>
            <i class="<?= $escape($area[0]) ?>" aria-hidden="true"></i><strong><?= $escape($area[1]) ?></strong>
        </a>
        <?php } ?>
    </nav>
    <section class="rmd-lab-panel">
        <h2>Testläufe und Schnellprüfungen</h2>
        <ul class="rmd-lab-history" data-history></ul>
    </section>
    <?php require __DIR__.'/rmd-league-simulation.inc.php'; ?>
    <section class="rmd-lab-panel" id="rmd-lab-match">
        <h2>Neue Match-Engine-Simulation</h2>
        <form data-match-form>
            <fieldset>
                <legend>Anzahl der Testspiele</legend>
                <?php foreach ($counts as $count=>$label) { ?>
                    <label class="rmd-lab-radio"><input type="radio" name="count" value="<?= $count ?>" <?= $count===1000?'checked':'' ?> <?= $count===50000&&!$local?'disabled':'' ?>>
                        <?= number_format($count,0,',','.') ?> – <?= $escape($label) ?></label>
                <?php } ?>
                <label class="rmd-lab-radio"><input type="radio" name="count" value="custom"> Eigene Anzahl</label>
                <input name="custom_count" type="number" min="1" max="<?= $local?50000:10000 ?>" value="1000" aria-label="Eigene Spielanzahl" disabled>
            </fieldset>
            <label>Analysemodus
                <select name="mode">
                    <?php foreach (RmdSimulationLab::MODES as $key=>$label) { ?>
                    <option value="<?= $escape($key) ?>"><?= $escape($label) ?></option>
                    <?php } ?>
                </select>
            </label>
            <fieldset data-custom-analysis hidden>
                <legend>Analyseumfang</legend>
                <?php foreach (RmdSimulationLab::ANALYSES as $key=>$label) { ?>
                    <label class="rmd-lab-radio"><input type="checkbox" name="analysis[]" value="<?= $escape($key) ?>" <?= $key==='scores'?'checked':'' ?>>
                        <?= $escape($label) ?></label>
                <?php } ?>
            </fieldset>
            <label>Zufallsseed <input name="seed" type="number" min="1" max="1000000000" placeholder="Automatisch"></label>
            <label>Testszenario
                <select name="scenario" aria-describedby="rmd-lab-scenario-inputs">
                    <?php foreach (RmdSimulationLab::SCENARIOS as $key=>$label) { ?>
                    <option value="<?= $escape($key) ?>"><?= $escape($label) ?></option>
                    <?php } ?>
                </select>
            </label>
            <div class="rmd-lab-callout">
                <strong><i class="icon-lock" aria-hidden="true"></i> Isolierter Testmodus</strong>
                <p id="rmd-lab-scenario-inputs">Das Lab nutzt die konfigurierte Match-Engine mit Formationen und Taktik. Die räumliche Engine berücksichtigt auch Spielerrollen und Einzelanweisungen. Kader und Vorgaben stammen aus dem Testszenario. Für konkrete Vereine und Aufstellungen eignen sich Freundschaftsspiele.</p>
            </div>
            <?php if (!$queue) { ?><p class="alert">Für gespeicherte Testläufe wird die Migration 202612020016 benötigt.</p><?php } ?>
            <p data-selection></p>
            <div class="rmd-lab-actions">
                <button class="btn btn-primary" type="submit" <?= $queue?'':'disabled' ?>>Simulation starten</button>
                <button class="btn" type="button" data-resume hidden>Testlauf fortsetzen</button>
                <button class="btn" type="button" data-pause hidden>Pausieren</button>
                <button class="btn" type="button" data-cancel hidden>Abbrechen</button>
            </div>
            <noscript>Für die Testläufe muss JavaScript aktiviert sein.</noscript>
        </form>
        <progress value="0" max="1" data-progress hidden aria-label="Fortschritt des Testlaufs"></progress>
        <p data-status role="status"></p>
    </section>
    <section class="rmd-lab-panel" id="rmd-lab-results">
        <h2>Match-Engine-Auswertung</h2>
        <p data-results-caption>Starte einen Testlauf für die Match-Engine-Auswertung.</p>
        <div class="rmd-lab-actions" data-export-panel hidden>
            <button type="button" class="btn btn-primary" data-export-report>Gesamte Auswertung herunterladen</button>
            <span data-export-status role="status"></span>
        </div>
        <p data-reference-note></p>
        <p data-result-distribution hidden></p>
        <div data-detailed-stats hidden>
        <table class="rmd-lab-table">
            <thead><tr><th scope="col">Kennzahl</th><th scope="col">Richtwert</th><th scope="col">Messwert</th></tr></thead>
            <tbody>
            <?php foreach (RmdSimulationLab::TARGETS as $key=>[$label,$target]) { ?>
            <tr><th scope="row"><?= $escape($label) ?></th><td data-metric-target>–</td><td data-metric="<?= $escape($key) ?>">–</td></tr>
            <?php } ?>
            </tbody>
        </table>
        <h3>Torverteilung</h3>
        <div class="rmd-lab-bars" data-histogram></div>
        <p data-team-comparison hidden></p>
        <details data-tactical-stats><summary>Torarten, Schusspositionen und weitere Ereignisse</summary>
            <div class="rmd-lab-event-grid" data-events></div>
        </details>
        </div>
        <div data-score-panel hidden>
            <h3>Ergebnisverteilung</h3>
            <p data-score-summary></p>
            <div class="rmd-lab-scroll" data-score-frequency></div>
            <h3>Einzelergebnisse</h3>
            <form data-score-form class="rmd-lab-inline">
                <label>Ergebnis <input name="score" placeholder="z. B. 0:0" pattern="[0-9]+:[0-9]+"></label>
                <label>Mindestens so viele Tore <input name="min_goals" type="number" min="0" value="0"></label>
                <button class="btn">Filtern</button>
                <button class="btn" type="button" data-score-csv>CSV exportieren</button>
            </form>
            <div class="rmd-lab-scroll" data-score-results></div>
            <div class="rmd-lab-actions" data-score-pages></div>
        </div>
    </section>
    <section class="rmd-lab-panel" data-coverage-panel hidden>
        <h2>Kategorien- und Textabdeckung</h2>
        <p>„Angeboten“ zählt die Kandidaten, „passend“ zählt Angebote nach Prüfung des Spielkontexts. Die Textnutzung zählt ausgegebene Varianten. Es gibt keine Sollquote pro Kategorie.</p>
        <div class="rmd-lab-summary" data-coverage-summary></div>
        <div data-coverage-reasons></div>
        <div class="rmd-lab-inline">
            <label>Kategorie suchen <input type="search" data-category-search></label>
            <label>Filter <select data-category-filter>
                <option value="all">Alle Kategorien</option><option value="missing">Ohne Auslösung</option>
                <option value="active">Mit aktiven Texten</option><option value="inactive">Nur deaktivierte Texte</option>
                <option value="errors">Bestätigte Befunde</option><option value="unknown">Anbindung ungeklärt</option>
            </select></label>
            <label>Sortierung <select data-category-sort>
                <option value="name">Name</option><option value="attempts">Auslösungen</option>
                <option value="used">Verwendete Texte</option><option value="issues">Befunde</option>
            </select></label>
        </div>
        <div class="rmd-lab-scroll" data-coverage-categories></div>
        <div data-coverage-details></div>
    </section>
    <section class="rmd-lab-panel" id="rmd-lab-archive" <?= $queue?'':'hidden' ?>>
        <h2>Abgeschlossene Simulationen</h2>
        <form data-archive-form class="rmd-lab-inline">
            <label>Erster Lauf <select name="id"></select></label>
            <label>Zweiter Lauf <select name="other"></select></label>
            <button type="button" class="btn" data-open-archive>Ersten Lauf öffnen</button>
            <button class="btn">Vergleichen</button>
        </form>
        <div data-compare-results aria-live="polite"></div>
    </section>
    <section class="rmd-lab-panel" id="rmd-lab-bench" <?= $queue?'':'hidden' ?>>
        <h2>RMD Event Test Bench</h2>
        <p>Erzwungene Ereignisse und direkte Textprüfung mit festem Testkontext. Die Messwerte fließen ausschließlich in diesen Einzeltest ein.</p>
        <form data-bench-form>
            <div class="rmd-lab-inline">
                <label>Spielsituation <select name="event" required></select></label>
                <label>Textkategorie <select name="category" required></select></label>
                <label>Text-ID (optional) <input name="text_id" type="number" min="1"></label>
                <label>Durchläufe <select name="count"><option>10</option><option>100</option><option>1000</option></select></label>
            </div>
            <button class="btn btn-primary" type="submit">Ereignistest starten</button>
        </form>
        <p role="status" data-bench-status></p>
        <div data-bench-results></div>
    </section>
    <section class="rmd-lab-panel" id="rmd-lab-development">
        <h2>Spielerentwicklung simulieren</h2>
        <form data-development-form>
            <div class="rmd-lab-dev-controls">
                <label>Spielerprofil <select name="profile">
                    <?php foreach (RmdSimulationLab::PROFILES as $key=>$label) { ?>
                    <option value="<?= $escape($key) ?>"><?= $escape($label) ?></option>
                    <?php } ?>
                </select></label>
                <label>Spielbewertung (0–100) <input name="performance" type="number" value="70" min="0" max="100" required></label>
                <label>Verletzungspause je Saison (Wochen) <input name="injury" type="number" value="0" min="0" max="30" required></label>
            </div>
            <button type="submit" class="btn btn-primary">Entwicklung berechnen</button>
        </form>
        <p data-development-status role="status"></p>
        <div class="rmd-lab-development-chart" data-development-chart hidden>
            <canvas width="840" height="270" aria-hidden="true"></canvas>
            <table class="rmd-lab-table" aria-label="Stärke nach Saison">
                <thead><tr><th scope="col">Spielpraxis</th><th scope="col">Start</th><th scope="col">Saison 1</th><th scope="col">Saison 2</th><th scope="col">Saison 3</th></tr></thead>
                <tbody data-development-data></tbody>
            </table>
            <p data-breakthrough></p>
        </div>
        <p>Beide Verläufe verwenden dieselbe Leistungs- und Alterslogik. Mannschafts- und Einzeltraining erhöhen Stärke, Attribute und Marktwert nicht unmittelbar.</p>
    </section>
    <section class="rmd-lab-panel" id="rmd-lab-checks">
        <h2>Fachliche Schnellprüfungen</h2>
        <form data-check-form>
            <label>Prüfung <select name="check">
            <?php foreach (RmdSimulationLab::CHECKS as $key=>[$label,$scope]) { ?>
                <option value="<?= $escape($key) ?>"><?= $escape($label.' · '.$scope) ?></option>
            <?php } ?>
            </select></label>
            <button type="submit" class="btn btn-primary">Prüfung ausführen</button>
        </form>
        <p data-check-status role="status"></p>
        <a href="?site=simulationtest">Spielbetrieb und Engine-Diagnose öffnen</a>
    </section>
    <script type="application/json" data-lab-state><?= json_encode($state,JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
</div>
