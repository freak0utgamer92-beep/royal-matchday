<?php
$mainTitle = 'Sanktionen Übersicht';
echo '<h1>' . $mainTitle . '</h1>';

if (!$admin['r_admin']) {
    echo createErrorMessage(getMessage('access_denied'));
    return;
}

require_once(BASE_FOLDER . '/classes/models/SanctionsOverviewModel.class.php');

$model = new SanctionsOverviewModel();
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['revoke_sanctions']) && empty($admin['r_demo'])) {
    $selected = isset($_POST['selected_sanctions']) && is_array($_POST['selected_sanctions']) ? $_POST['selected_sanctions'] : array();
    if (empty($selected)) {
        $flash = '<p class="alert alert-warning">Bitte mindestens eine Sanktion auswählen.</p>';
    } else {
        if (!class_exists('WebSoccer')) {
            throw new RuntimeException('Anwendungskontext für Finanzrückerstattungen fehlt.');
        }
        $result = $model->revokeSanctions($selected, WebSoccer::getInstance());
        if (!empty($result['removed'])) {
            $flash = '<p class="alert alert-success">' . (int) $result['removed'] . ' Sanktion(en) erfolgreich zurückgenommen.</p>';
        }
        if (!empty($result['errors'])) {
            $errorMessages = array();
            foreach ($result['errors'] as $error) {
                $errorMessages[] = escapeOutput($error);
            }
            $flash .= '<p class="alert alert-danger">' . implode('<br>', $errorMessages) . '</p>';
        }
    }
}
$sanctions = $model->getSanctions();
$counts = $model->getSanctionCounts();

echo $flash;
echo '<p class="muted">Übersicht über Sanktionen aus dem Sportgericht, Infrastruktur-Sanktionen und Verbandssanktionen (FFP).</p>';
echo '<p class="muted">Sportgericht-Einträge: ' . (int) $counts['sportcourt'] . ' · Infrastruktur-Einträge: ' . (int) $counts['infra'] . ' · FFP-Einträge: ' . (int) $counts['ffp'] . '</p>';
if (!count($sanctions)) {
    echo '<p class="muted">Keine Sanktionen gefunden.</p>';
    return;
}

echo '<form method="post">';
echo '<div style="margin-bottom:8px;">';
echo '<button type="button" class="btn btn-small" onclick="(function(){var c=document.querySelectorAll(\'.sanction-checkbox\');for(var i=0;i<c.length;i++){c[i].checked=true;}})();">Alle auswählen</button>';
echo ' <button type="button" class="btn btn-small" style="margin-left:6px;" onclick="(function(){var c=document.querySelectorAll(\'.sanction-checkbox\');for(var i=0;i<c.length;i++){c[i].checked=false;}})();">Alle abwählen</button>';
echo ' <button type="submit" class="btn btn-danger" name="revoke_sanctions" value="1" onclick="return confirm(\'Ausgewählte Sanktionen wirklich zurücknehmen? Dies kann Geld- und Punkte-Strafen rückgängig machen.\');">Sanktionen zurücknehmen</button>';
echo '</div>';
echo '<table class="table table-striped">';
echo '<thead><tr><th style="width:40px;"><input type="checkbox" id="sanction_select_all" onclick="var c=document.querySelectorAll(\'.sanction-checkbox\');for(var i=0;i<c.length;i++){c[i].checked=this.checked;}"></th><th>Quelle</th><th>Verein</th><th>Liga / Verband</th><th>Punkte</th><th>Geldstrafe</th><th>Grund / Urteil / FFP</th><th>Datum</th><th>Aktion</th></tr></thead>';
echo '<tbody>';
foreach ($sanctions as $sanction) {
    if ($sanction['source'] === 'sportcourt') {
        $sourceLabel = 'Sportgericht';
        $leagueName = !empty($sanction['federation_name']) ? $sanction['federation_name'] : ($sanction['league_name'] ?? '');
    } elseif ($sanction['source'] === 'infra') {
        $sourceLabel = 'Infrastruktur';
        $leagueName = $sanction['league_name'] ?? '';
    } else {
        $sourceLabel = 'FFP';
        $leagueName = !empty($sanction['federation_name']) ? $sanction['federation_name'] : ($sanction['league_name'] ?? '');
    }

    $action = '';
    if ($sanction['source'] === 'sportcourt' && !empty($sanction['case_id'])) {
        $action = '<a class="btn btn-small" href="?site=sportcourt&amp;show=detail&amp;case_id=' . (int) $sanction['case_id'] . '">Fall öffnen</a>';
    }

    $notes = '';
    if ($sanction['source'] === 'ffp') {
        $parts = array();
        if (!empty($sanction['notes'])) {
            $parts[] = $sanction['notes'];
        }
        if (!empty($sanction['status'])) {
            $parts[] = 'Status: ' . $sanction['status'];
        }
        if (isset($sanction['ffp_balance']) && $sanction['ffp_balance'] !== '') {
            $parts[] = 'FFP-Bilanz: ' . $sanction['ffp_balance'];
        }
        if (isset($sanction['account_balance']) && $sanction['account_balance'] !== '') {
            $parts[] = 'Konto: ' . $sanction['account_balance'];
        }
        $notes = implode(' / ', $parts);
    } else {
        $notes = $sanction['notes'] ?? '';
    }

    echo '<tr>';
    echo '<td><input class="sanction-checkbox" type="checkbox" name="selected_sanctions[]" value="' . escapeOutput($sanction['source'] . '|' . $sanction['record_id']) . '" /></td>';
    echo '<td>' . escapeOutput($sourceLabel) . '</td>';
    echo '<td>' . escapeOutput($sanction['team_name']) . '</td>';
    echo '<td>' . escapeOutput($leagueName) . '</td>';
    echo '<td>' . escapeOutput($sanction['points_deduction'] ?? '') . '</td>';
    echo '<td>' . escapeOutput($sanction['fine_amount'] ?? '') . '</td>';
    echo '<td>' . nl2br(escapeOutput($notes)) . '</td>';
    echo '<td>' . date('d.m.Y H:i', (int) ($sanction['created_at'] ?? 0)) . '</td>';
    echo '<td>' . $action . '</td>';
    echo '</tr>';
}
echo '</tbody></table>';
echo '</form>';
