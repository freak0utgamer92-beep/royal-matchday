<?php

$stadiumProfile = StadiumEconomyService::profile($db, $id);
if (!$stadiumProfile || !empty($stadiumProfile['league']['is_reserve'])) return;
$stadiumUrl = '?site=manage&entity=league&show=edit&id='.(int)$id.'#stadium-economy';
$stadiumAction = $_POST['stadium_economy_action'] ?? '';
if (in_array($stadiumAction, ['save','reset'], true)) {
    if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) {
        http_response_code(403);
        echo createErrorMessage('Aktion konnte nicht bestätigt werden', 'Öffne das Formular erneut.', true);
    } else {
        try {
            if ($stadiumAction === 'reset' && ($_POST['confirm_stadium_reset'] ?? '') !== '1') {
                throw new DomainException('Bitte das Zurücksetzen bestätigen.');
            }
            StadiumEconomyService::save($db, $id, $_POST, $stadiumAction === 'reset');
            $stadiumProfile = StadiumEconomyService::profile($db, $id);
            echo createSuccessMessage('Zuschauer und Wirtschaft gespeichert', '', true);
        } catch (DomainException $error) {
            echo createErrorMessage('Einstellungen prüfen', $error->getMessage(), true);
        }
    }
}
$stadiumCurrent = $stadiumProfile['current'];
$stadiumBaseline = $stadiumProfile['baseline'];
$stadiumRules = $stadiumCurrent['rules'];
$stadiumReviews = StadiumEconomyService::history($db, $id);
$activeCycle = (int)(RmdSpotlightService::query($db,"SELECT id FROM season_cycle WHERE status<>'cancelled' ORDER BY start_date DESC,id DESC LIMIT 1")[0]['id']??0);
$stadiumStats = $activeCycle ? StadiumEconomyService::attendance($db,$activeCycle,$id,0,'league') : null;
?>
<section class="ac-settings-card" id="stadium-economy">
    <h2>Zuschauer und Wirtschaft</h2>
    <p>Referenzpreise steuern die Nachfrage. Die Ticketpreise der Vereine werden separat verwaltet.</p>
    <dl class="ac-entity-field-grid">
        <div><dt>Ligaattraktivität</dt><dd><?= number_format($stadiumRules['appeal'],1,',','.') ?></dd></div>
        <div><dt>Ø Auslastung</dt><dd><?= isset($stadiumStats['occupancy'])?number_format($stadiumStats['occupancy'],1,',','.').' %':'—' ?></dd></div>
        <div><dt>Ø Zuschauer</dt><dd><?= isset($stadiumStats['average'])?number_format($stadiumStats['average'],0,',','.'):'—' ?></dd></div>
        <div><dt>Ø erzielter Preis</dt><dd><?= isset($stadiumStats['average_price'])?number_format($stadiumStats['average_price'],2,',','.').' €':'—' ?></dd></div>
        <div><dt>Ticketeinnahmen</dt><dd><?= isset($stadiumStats['booked'])?number_format($stadiumStats['booked'],2,',','.').' €':'—' ?></dd></div>
    </dl>
    <p>Letzte Bewertung: <?= escapeOutput($stadiumReviews[0]['name'] ?? 'Ausstehend') ?> ·
       Nächste Bewertung: <?= $stadiumRules['auto'] ? 'In '.StadiumEconomyService::countdown($db, $id, (int)$stadiumRules['interval']).' abgeschlossenen Saisons' : 'Deaktiviert' ?></p>
    <form method="post" action="<?= escapeOutput($stadiumUrl) ?>" data-admin-no-savebar>
        <input type="hidden" name="admincenter_csrf" value="<?= escapeOutput($acCsrf) ?>">
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Stadionbereich</th><th>Auslastung (%)</th><th>Referenzpreis (€)</th><th>Ausgangswerte</th></tr></thead>
            <tbody>
            <?php foreach (StadiumEconomyService::RATES as $key => $unused): $sectorLabel = TicketingService::SECTORS[$key][1]; ?>
            <tr>
                <th scope="row"><?= escapeOutput($sectorLabel) ?></th>
                <td><input class="form-control" aria-label="Auslastung <?= escapeOutput($sectorLabel) ?>" name="rate[<?= $key ?>]" type="number" min="0" max="100" step="1" value="<?= $stadiumCurrent['rates'][$key] ?>" required></td>
                <td><input class="form-control" aria-label="Referenzpreis <?= escapeOutput($sectorLabel) ?>" name="price[<?= $key ?>]" type="number" min="1" max="100000" step="0.01" value="<?= $stadiumCurrent['prices'][$key] ?>" required></td>
                <td><?= $stadiumBaseline['rates'][$key] ?> % · <?= number_format($stadiumBaseline['prices'][$key], 2, ',', '.') ?> €</td>
            </tr>
            <?php endforeach ?>
            </tbody>
        </table></div>
        <details>
            <summary>Nachfragefaktoren und automatische Bewertung</summary>
            <div class="ac-entity-field-grid">
                <?php foreach (StadiumEconomyService::RULES as $key => [$default, $min, $max, $label]): ?>
                    <label><?= escapeOutput($label) ?>
                        <input class="form-control" type="number" name="rule[<?= $key ?>]" min="<?= $min ?>" max="<?= $max ?>" step="<?= $key==='interval'?'1':'0.001' ?>" value="<?= $stadiumRules[$key] ?>" required>
                    </label>
                <?php endforeach ?>
            </div>
            <p><label><input type="checkbox" name="auto" value="1" <?= $stadiumRules['auto']?'checked':'' ?>> Automatische Ligabewertung</label></p>
        </details>
        <p><button class="btn btn-primary" type="submit" name="stadium_economy_action" value="save">Einstellungen speichern</button></p>
        <details>
            <summary>Ausgangswerte wiederherstellen</summary>
            <p><label><input type="checkbox" name="confirm_stadium_reset" value="1"> Ausgangswerte für dieses Ligaprofil wiederherstellen</label></p>
            <button class="btn" type="submit" name="stadium_economy_action" value="reset" formnovalidate>Ausgangswerte wiederherstellen</button>
        </details>
    </form>
    <?php if ($stadiumReviews): ?>
    <details>
        <summary>Bewertungsverlauf</summary>
        <div class="table-responsive"><table class="table"><thead><tr><th>Saison</th><th>Ligaattraktivität</th><th>Einflussfaktoren</th></tr></thead><tbody>
        <?php foreach ($stadiumReviews as $entry):
            $before = json_decode($entry['previous_values'], true);
            $after = json_decode($entry['current_values'], true);
            $signals = json_decode($entry['factors'], true);
            $factorLabels = ['international'=>'Internationaler Erfolg','reputation'=>'Reputation','attendance'=>'Auslastung','competition'=>'Wettbewerbsspannung','strength'=>'Spielerstärke','economy'=>'Wirtschaft'];
        ?>
            <tr><th scope="row"><?= escapeOutput($entry['name']) ?></th><td><?= number_format($before['rules']['appeal'],1,',','.') ?> → <?= number_format($after['rules']['appeal'],1,',','.') ?></td>
            <td><?php foreach ($factorLabels as $factor => $label): if (isset($signals[$factor])): ?>
                <span><?= escapeOutput($label) ?> <?= escapeOutput(sprintf('%+.0f %%',100*$signals[$factor]['signal'])) ?> </span>
            <?php endif; endforeach ?></td></tr>
        <?php endforeach ?>
        </tbody></table></div>
    </details>
    <?php endif ?>
</section>
