<?php
$mainTitle = 'Lizenzgebühren Übersicht';
echo '<h1>' . $mainTitle . '</h1>';

if (!$admin['r_admin']) {
    echo createErrorMessage(
        getMessage('alert_error_title'),
        getMessage('error_access_denied'),
        true
    );
    return;
}

require_once(BASE_FOLDER . '/classes/models/LicenseFeesOverviewModel.class.php');

$model = new LicenseFeesOverviewModel();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['assign_legacy']) && !empty($_POST['transaction_id']) && !empty($_POST['season_id']) && empty($admin['r_demo'])) {
    try {
        $model->assignLegacyFee((int) $_POST['transaction_id'], (int) $_POST['season_id']);
        $flash = '<p class="alert alert-success">Alte Lizenzbuchung wurde der Saison zugeordnet.</p>';
    } catch (Throwable $e) {
        $flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['refund_legacy']) && !empty($_POST['transaction_id']) && empty($admin['r_demo'])) {
    try {
        $model->refundLegacyFee((int) $_POST['transaction_id']);
        $flash = '<p class="alert alert-success">Ausgewählte alte Lizenzbuchung wurde einmalig erstattet.</p>';
    } catch (Throwable $e) {
        $flash = '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['refund_fee']) && !empty($_POST['team_id']) && !empty($_POST['season_id']) && empty($admin['r_demo'])) {
    $teamId = (int) $_POST['team_id'];
    $seasonId = (int) $_POST['season_id'];

    try {
        $count = $model->refundLicenseFee($teamId, $seasonId);
        $flash = '<p class="alert alert-success">' . (int) $count . ' doppelte Lizenzgebühr(en) nachvollziehbar zurückerstattet.</p>';
    } catch (Exception $e) {
        $flash = '<p class="alert alert-danger">Fehler bei der Rückerstattung: ' . escapeOutput($e->getMessage()) . '</p>';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['refund_all_fees']) && empty($admin['r_demo'])) {
    try {
        $result = $model->refundAllDuplicateLicenseFees();
        $flash = '<p class="alert alert-success">' . (int) $result['refunded'] . ' doppelte Lizenzgebühr(en) aus ' . (int) $result['groups'] . ' Verein/Saison-Gruppe(n) zurückerstattet.</p>';
        if (!empty($result['errors'])) {
            $flash .= '<p class="alert alert-warning">Einige Gruppen konnten nicht verarbeitet werden:<br>' . nl2br(escapeOutput(implode("\n", $result['errors']))) . '</p>';
        }
    } catch (Throwable $e) {
        $flash = '<p class="alert alert-danger">Fehler bei der Sammel-Erstattung: ' . escapeOutput($e->getMessage()) . '</p>';
    }
}

$teams = $model->getTeamsWithMultipleLicenseFees();

echo $flash;
echo '<p class="muted">Übersicht über Vereine, die innerhalb derselben Saison mehr als eine Lizenzgebühr gezahlt haben. Gebühren verschiedener Saisons sind keine Duplikate.</p>';
if (!$model->isLedgerReady()) {
    echo '<p class="alert alert-warning">Bitte zuerst Datenbankmigration 202607280006 ausführen. Erst danach können Lizenzgebühren eindeutig einer Saison zugeordnet werden.</p>';
    return;
}

echo '<form method="post" style="margin:12px 0 18px 0;">';
echo '<button type="submit" name="refund_all_fees" value="1" class="btn btn-warning" '
    . (!count($teams) ? 'disabled="disabled" ' : '')
    . 'onclick="return confirm(\'Alle aktuell gelisteten doppelten Lizenzgebühren wirklich zurückerstatten? Alte Buchungen ohne Saisonzuordnung bleiben unberührt.\');">Alle Duplikate erstatten</button>';
echo ' <span class="muted">' . (!count($teams)
    ? 'Keine erstattbaren Duplikate vorhanden.'
    : ((int) count($teams) . ' Verein/Saison-Gruppe(n) mit Duplikaten gefunden.')) . '</span>';
echo '</form>';

if (!count($teams)) {
    echo '<p class="muted">Keine doppelten saisonbezogenen Lizenzgebühren gefunden.</p>';
} else {
    echo '<table class="table table-striped">';
    echo '<thead><tr><th>Verein</th><th>Liga</th><th>Saison</th><th>Anzahl Gebühren</th><th>Gesamtbetrag</th><th>Erste Zahlung</th><th>Letzte Zahlung</th><th>Aktion</th></tr></thead>';
    echo '<tbody>';

    foreach ($teams as $team) {
        echo '<tr>';
        echo '<td>' . escapeOutput($team['team_name']) . '</td>';
        echo '<td>' . escapeOutput($team['league_name']) . '</td>';
        echo '<td>' . escapeOutput($team['season_name']) . ' (#' . (int) $team['finance_season_id'] . ')</td>';
        echo '<td>' . (int) $team['fee_count'] . '</td>';
        echo '<td>' . number_format($team['total_amount'], 0, ',', '.') . ' €</td>';
        echo '<td>' . date('d.m.Y H:i', $team['first_payment_date']) . '</td>';
        echo '<td>' . date('d.m.Y H:i', $team['last_payment_date']) . '</td>';
        echo '<td>';
        echo '<form method="post" style="display:inline;">';
        echo '<input type="hidden" name="team_id" value="' . (int) $team['verein_id'] . '">';
        echo '<input type="hidden" name="season_id" value="' . (int) $team['finance_season_id'] . '">';
        echo '<button type="submit" name="refund_fee" value="1" class="btn btn-small btn-warning" onclick="return confirm(\'Alle zusätzlichen Gebühren dieser Saison wirklich zurückerstatten?\');">Duplikate erstatten</button>';
        echo '</form>';
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody>';
    echo '</table>';
}

$legacy = $model->getLegacyFees();
echo '<h2>Alte Buchungen ohne Saisonzuordnung</h2>';
echo '<p class="muted">Diese Einträge stammen aus der Zeit vor dem neuen Finanzbuchungssystem. Sie werden nicht automatisch geraten. Ordne einen Eintrag der richtigen Saison zu oder erstatte exakt diesen Eintrag.</p>';
if (!count($legacy)) {
    echo '<p class="muted">Keine offenen alten Lizenzbuchungen vorhanden.</p>';
} else {
    echo '<table class="table table-striped"><thead><tr><th>ID</th><th>Verein</th><th>Liga</th><th>Betrag</th><th>Datum</th><th>Zuordnen / Erstatten</th></tr></thead><tbody>';
    foreach ($legacy as $fee) {
        echo '<tr><td>#' . (int) $fee['id'] . '</td><td>' . escapeOutput($fee['team_name']) . '</td><td>' . escapeOutput($fee['league_name']) . '</td><td>' . number_format(abs((int) $fee['betrag']), 0, ',', '.') . ' €</td><td>' . date('d.m.Y H:i', (int) $fee['datum']) . '</td><td>';
        echo '<form method="post" style="display:inline"><input type="hidden" name="transaction_id" value="' . (int) $fee['id'] . '"><select name="season_id"><option value="">Saison wählen</option>';
        foreach ($model->getSeasonsForLeague((int) $fee['liga_id']) as $season) {
            echo '<option value="' . (int) $season['id'] . '">' . escapeOutput($season['name']) . ' (#' . (int) $season['id'] . ')</option>';
        }
        echo '</select> <button class="btn btn-small" name="assign_legacy" value="1">Zuordnen</button></form> ';
        echo '<form method="post" style="display:inline"><input type="hidden" name="transaction_id" value="' . (int) $fee['id'] . '"><button class="btn btn-small btn-warning" name="refund_legacy" value="1" onclick="return confirm(\'Exakt diese alte Lizenzgebühr erstatten?\');">Erstatten</button></form>';
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}
?>
