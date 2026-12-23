<?php
$scenario = CompetitionEconomySeasonScenario::class;
$profileInputs = $scenario::presets();
$profileLabels = $scenario::PROFILE_LABELS;
$moneyFields = $scenario::MONEY_FIELDS;
$profile = $_GET['core_profile'] ?? 'bayern';
if (!is_string($profile) || !isset($profileInputs[$profile])) $profile = 'bayern';
$override = $_GET['core_amount'] ?? [];
$hasInvalidInput = false;
$readInt = static function ($value, $default, $min, $max) use (&$hasInvalidInput): int {
    if ($value === null) return $default;
    $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($parsed !== false) return $parsed;
    $hasInvalidInput = true;
    return $default;
};
$localPercent = $readInt($_GET['core_local'] ?? null, 20, 0, 100);
$contractPercent = $readInt($_GET['core_tv'] ?? null, 100, 0, 200);
$prizePercent = $readInt($_GET['core_prizes'] ?? null, 100, 0, 200);
foreach ($profileInputs as $id => &$amountsByField) {
    $custom = is_array($override) ? ($override[$id] ?? []) : [];
    foreach ($amountsByField as $key => &$amount) {
        $amount = $readInt(is_array($custom) ? ($custom[$key] ?? null) : null, $amount, $key === 'opening' ? -2000000000 : 0, 2000000000);
    }
    unset($amount);
}
unset($amountsByField);
$tv = $scenario::tv($localPercent, $contractPercent);
$budget = $scenario::budget($tv, $prizePercent);
$results = [];
foreach ($profileInputs as $id => $flows) $results[$id] = $scenario::club($id, $flows, $tv, $prizePercent);
$selected = $results[$profile];
$normal = $selected['normal'];
$stress = $selected['stress'];
$domesticCost = $budget['placement'] + $budget['matches'] + $budget['promotion'] + $budget['national_cups'];
?>
<div id="core-saison">
    <h3>Saisonrechnungen für fünf Vereinstypen</h3>
    <p>Die TV-Grundversorgung kommt aus dem bestehenden Vereinsanteil der nationalen Verträge. Die internationale Modellprämie enthält den gesamten simulierten Zufluss aus dem Wettbewerb.</p>
    <p>Startbudgets und fixe Profigehälter stammen aus dem Teilstand vom 1. Oktober 2026. Bayern ist ein Einzelwert, die übrigen Profile sind historische Gruppenmittel. Liga 3 und 4 liefen im Hintergrund. Übrige Geschäftszahlen, sportlicher Verlauf und die Viertligaabgabe von 250.000 € sind Szenarioannahmen.</p>
    <form method="get" action="#core-saison">
        <input type="hidden" name="site" value="<?= $esc($site) ?>">
        <?php if ($club): ?><input type="hidden" name="finance_club" value="<?= (int)$clubId ?>"><?php endif ?>
        <?php if ($season): ?><input type="hidden" name="finance_season" value="<?= (int)$seasonId ?>"><?php endif ?>
        <div class="ac-settings-grid">
            <label>Detailansicht <select name="core_profile">
                <?php foreach ($profileLabels as $id => $name): ?>
                    <option value="<?= $id ?>"<?= $id === $profile ? ' selected' : '' ?>><?= $esc($name) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>TV-Vereinsanteil im eigenen Markt (%) <input name="core_local" type="number" min="0" max="100" value="<?= $localPercent ?>" required></label>
            <label>Nationale Vertragswerte (% der Basis) <input name="core_tv" type="number" min="0" max="200" value="<?= $contractPercent ?>" required></label>
            <label>Modellprämien (% der Vorlage) <input name="core_prizes" type="number" min="0" max="200" value="<?= $prizePercent ?>" required></label>
        </div>
        <?php foreach ($profileInputs as $id => $fields): ?>
            <details><summary><?= $esc($profileLabels[$id]) ?> · Annahmen in Euro</summary>
                <div class="ac-settings-grid">
                    <?php foreach ($moneyFields as $key => $label): ?>
                        <label><?= $esc($label) ?> <input name="core_amount[<?= $id ?>][<?= $key ?>]" type="number"
                            min="<?= $key === 'opening' ? -2000000000 : 0 ?>" max="2000000000" value="<?= $fields[$key] ?>" required></label>
                    <?php endforeach ?>
                </div>
            </details>
        <?php endforeach ?>
        <button type="submit" class="btn btn-primary">Saisonrechnungen aktualisieren</button>
    </form>
    <?php if ($hasInvalidInput): ?><p role="alert">Ungültige Eingaben wurden auf den jeweiligen Ausgangswert zurückgesetzt.</p><?php endif ?>
    <div style="overflow-x:auto">
        <table class="table">
            <thead><tr><th>Vereinstyp</th><th>TV-Grundversorgung</th><th>Regulärer Saldo</th><th>Stresssaldo</th><th>Liquidität nach 5 Stresssaisons</th></tr></thead>
            <tbody>
            <?php foreach ($results as $id => $result): ?>
                <tr><th scope="row"><?= $esc($profileLabels[$id]) ?></th><td><?= $money($result['normal']['lines']['TV-Grundversorgung']) ?></td>
                    <td><?= $money($result['normal']['recurring']) ?></td><td><?= $money($result['stress']['recurring']) ?></td>
                    <td><?= $money($result['stress_five']) ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <p>Der Stressfall kombiniert schwächere Ergebnisse, Ausscheiden in der ersten Pokalrunde, Wegfall internationaler Einnahmen, Jugendprämien und Fördermittel, 20 % weniger Sponsoring und übrige Einnahmen, 25 % weniger Spieltagserlöse sowie 10 % höhere Betriebs- und Personalkosten. Die Fünf-Saison-Rechnung wiederholt diesen laufenden Saldo bei konstanten Annahmen.</p>

    <details open><summary><?= $esc($profileLabels[$profile]) ?> · Einnahmen und Ausgaben</summary>
        <table class="table">
            <thead><tr><th>Geldfluss</th><th>Regulär</th><th>Stressfall</th></tr></thead>
            <tbody>
                <tr><th scope="row">Siege / Remis / Tabellenplatz</th><td><?= implode(' / ', $normal['record']) ?></td><td><?= implode(' / ', $stress['record']) ?></td></tr>
                <?php foreach ($normal['lines'] as $label => $amount): ?>
                    <tr><th scope="row"><?= $esc($label) ?></th><td><?= $money($amount) ?></td><td><?= $money($stress['lines'][$label]) ?></td></tr>
                <?php endforeach ?>
                <tr><th scope="row">Laufende Einnahmen außerhalb der Wettbewerbe</th><td><?= $money($normal['income']) ?></td><td><?= $money($stress['income']) ?></td></tr>
                <tr><th scope="row">Solidarität und Nachwuchsförderung</th><td><?= $money($normal['support']) ?></td><td><?= $money($stress['support']) ?></td></tr>
                <tr><th scope="row">Personal, Betrieb und Verbandsabgaben</th><td><?= $money(-$normal['costs']) ?></td><td><?= $money(-$stress['costs']) ?></td></tr>
                <tr><th scope="row">Laufender Saldo</th><td><?= $money($normal['recurring']) ?></td><td><?= $money($stress['recurring']) ?></td></tr>
                <tr><th scope="row">Endliquidität einschließlich eingegebener Kapitalflüsse</th><td><?= $money($selected['closing']) ?></td><td><?= $money($stress['closing'] + $profileInputs[$profile]['sales'] - $profileInputs[$profile]['investment']) ?></td></tr>
            </tbody>
        </table>
        <p>Vergleichswert aus der alten Liga-Standardvorlage bei gleicher Platzierung: <?= $money($selected['legacy_placement']) ?>. Rechnerischer Pro-Kopf-Mittelwert des deutschen TV-Vereinsanteils bei landesweiter Verteilung: <?= $money($selected['legacy_tv']) ?>. Der alte Verteilungsschlüssel kann den individuellen Betrag verändern.</p>
    </details>

    <details><summary>Nationale TV-Verteilung und Deckung der Prämien</summary>
        <p>Modell für 24 Ligen. Die Ligaebenen werden mit 100 / 65 / 40 / 25 gewichtet. Der verbleibende Anteil der nationalen TV-Vereinsgelder fließt in den gemeinsamen Topf aller elf Märkte. Das Modell verteilt rechnerisch höchstens <?= $money($tv['club_pool']) ?> an Vereine. Die simulierten Vertragswerte sind unabhängig von der aktuellen Vertragslage.</p>
        <table class="table">
            <thead><tr><th>Markt</th><th>TV-Vertrag</th><th>1. Liga je Verein</th><th>2. Liga</th><th>3. Liga</th><th>4. Liga</th></tr></thead>
            <tbody>
            <?php foreach ($tv['markets'] as $country => $market): ?>
                <tr><th scope="row"><?= $esc($country) ?></th><td><?= $money($market['gross']) ?></td>
                    <?php for ($tier = 1; $tier <= 4; $tier++): ?>
                        <td><?= isset($market['per_club'][$tier]) ? $money($market['per_club'][$tier]) : '–' ?></td>
                    <?php endfor ?>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <table class="table">
            <tbody>
                <tr><th scope="row">Alte zusätzliche Liga-Grundvergütung · Vergleich</th><td><?= $money($budget['old_base']) ?></td></tr>
                <tr><th scope="row">Alte Liga-Platzierungsprämien · Standardvorlage</th><td><?= $money($budget['legacy']) ?></td></tr>
                <tr><th scope="row">Bisherige Pokalvorlage einschließlich Finalteilnahme</th><td><?= $money($budget['legacy_cups']) ?></td></tr>
                <tr><th scope="row">Neue Liga-Platzierungsprämien</th><td><?= $money($budget['placement']) ?></td></tr>
                <tr><th scope="row">Liga-Spielprämien · rechnerische Obergrenze</th><td><?= $money($budget['matches']) ?></td></tr>
                <tr><th scope="row">Aufstiegsprämien · zwei Aufsteiger je Unterliga</th><td><?= $money($budget['promotion']) ?></td></tr>
                <tr><th scope="row">11 nationale Pokale · je Markt bis zu 64 Teilnehmer</th><td><?= $money($budget['national_cups']) ?></td></tr>
                <tr><th scope="row">Gesamter Prämienbedarf im Modell</th><td><?= $money($domesticCost) ?></td></tr>
                <tr><th scope="row">15 % nationaler TV-Gelder plus modellierte Verbandsabgaben</th><td><?= $money($budget['domestic_upper']) ?></td></tr>
                <tr><th scope="row">Theoretischer Rest nach Prämien</th><td><?= $money($budget['domestic_upper'] - $domesticCost) ?></td></tr>
            </tbody>
        </table>
        <p>Für die Pokale nimmt das Modell K.-o.-Runden mit je einem Spiel an. Freilose in der ersten Runde zählen für die Teilnahmevergütung. Die Deckungsrechnung bündelt alle Länder und unterstellt die vollständige Verfügbarkeit der Verbandsmittel. Verwaltung, Rücklagen, Umverteilung und Förderungen beanspruchen ebenfalls Teile davon. Die Vergleichsrechnung für den bisherigen Pokal lässt Überraschungsprämien weg. Bestehende nationale Jugendprämien sind zusätzliche Verpflichtungen außerhalb dieses Modellbudgets. Individuelle Abgaben und Fördermittel in den Vereinsprofilen dienen dem Szenario des jeweiligen Vereins.</p>
    </details>

    <details><summary>Internationale Saisonbudgets und Rücklagen</summary>
        <p>Je Wettbewerb 36 Teilnehmer. Das Finanzierungsbeispiel verwendet den Vereinsanteil am TV-Basisvertrag plus den jeweiligen UEFA-Saisonpool. Die Brutto-Prämienlast ist eine Obergrenze bei vollständig ausgespielten Runden. Für Solidarität sind zusätzlich 10 % des geplanten Prämienbedarfs der drei Profiwettbewerbe vorgemerkt.</p>
        <table class="table">
            <thead><tr><th>Wettbewerb</th><th>Prämienbedarf</th><th>TV und Saisonpool</th><th>Rest nach Prämien und Solidaritätsreserve</th></tr></thead>
            <tbody>
            <?php foreach ($budget['cups'] as $name => $amounts):
                $reserve = $name === 'Youth League' ? 0 : intdiv($amounts['cost'], 10); ?>
                <tr><th scope="row"><?= $esc($name) ?></th><td><?= $money($amounts['cost']) ?></td><td><?= $money($amounts['funding']) ?></td>
                    <td><?= $money($amounts['funding'] - $amounts['cost'] - $reserve) ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
        <p>Für die Youth League bleibt die Finanzierung aus der Nachwuchsförderung offen. Die nationalen Marktanteile der internationalen TV-Gelder fließen im Modell in das gemeinsame Budget des jeweiligen Wettbewerbs.</p>
    </details>
</div>

