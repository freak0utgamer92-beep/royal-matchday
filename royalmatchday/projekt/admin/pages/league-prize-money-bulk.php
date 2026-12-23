<?php

if (empty($admin['r_admin']) && empty($admin['r_demo']) && empty($admin[$page['permissionrole']])) {
    throw new Exception(getMessage('error_access_denied'));
}
echo '<h1>Ligapreisgelder</h1>';
LeaguePrizeMoneyService::ensureSchema($db);
$q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
$leagues=array_column($q('SELECT * FROM liga ORDER BY land,name'),null,'id');
$leagueId=(int)($_REQUEST['league_id']??array_key_first($leagues));
$league=$leagues[$leagueId]??null;
$money=static fn($amount)=>number_format((int)$amount,0,',','.').' €';
$rules=$league?RmdCompetitionRewards::leagueRules($db,$league):[];
$editorAmounts=$rules['base_placement']??$rules['placement']??[];
$oldTotal=array_sum($editorAmounts);
$message='';
if (($_POST['show']??'')==='save') {
    try {
        if (!$league || !empty($league['is_reserve']) || !empty($admin['r_demo']) || !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
            throw new DomainException('Bitte Profiliga auswählen und das Formular erneut bestätigen.');
        }
        $values=[];
        $previous=PHP_INT_MAX;
        foreach ($editorAmounts as $rank=>$_) {
            $value=filter_var($_POST['amount_'.$rank]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if ($value===false || $value>$previous) throw new DomainException('Jeder Platz benötigt einen Betrag. Die Staffel muss absteigend sein.');
            $values[$rank]=$previous=$value;
        }
        TrainingCenterService::atomic($db,static function()use($q,$leagueId,$values) {
            foreach ($values as $rank=>$amount) $q('INSERT INTO league_prize_money (league_id,`rank`,amount) VALUES (?,?,?)
                ON DUPLICATE KEY UPDATE amount=?',[$leagueId,$rank,$amount,$amount]);
        });
        $editorAmounts=$values;
        $rules=RmdCompetitionRewards::leagueRules($db,$league);
        $message='Gespeichert für künftige Saisonstände. '.$money($oldTotal).' bisher, '.$money(array_sum($values)).' neu.';
    } catch (DomainException $error) { $message=$error->getMessage(); }
}
?>
<?php if ($message): ?><p role="status"><?= acEsc($message) ?></p><?php endif ?>
<form method="get" class="cc-actions">
    <input type="hidden" name="site" value="league-prize-money-bulk">
    <label for="league_id">Liga</label>
    <select name="league_id" id="league_id">
        <?php foreach ($leagues as $id=>$row): ?><option value="<?= (int)$id ?>" <?= (int)$id===$leagueId?'selected':'' ?>>
            <?= acEsc($row['land'].' · '.$row['name'].(!empty($row['is_reserve'])?' · Reserve':'')) ?></option><?php endforeach ?>
    </select>
    <button class="btn" type="submit">Anzeigen</button>
    <a href="?site=competition-management&amp;view=prizes">Wettbewerbsfinanzen</a>
</form>
<?php if ($league): ?>
    <p><?= (int)$rules['clubs'] ?> Plätze · <?= acEsc($money(array_sum($rules['placement']))) ?> Platzierungsprämien insgesamt.
        <?php if (!empty($rules['economy_factor']) && $rules['economy_factor']!==1.0): ?>Die Saisonvorschau enthält die wirtschaftliche Neubewertung.<?php endif ?></p>
    <?php if (!empty($league['is_reserve'])): ?>
        <p>Meisterschaft <?= acEsc($money($rules['placement'][1]??0)) ?> · Aufstieg <?= acEsc($rules['promotion']?$money($rules['promotion']):'Deaktiviert') ?></p>
    <?php elseif ($rules['placement']): ?>
        <form method="post" action="?site=league-prize-money-bulk">
            <?= acActionField($acCsrf) ?>
            <input type="hidden" name="show" value="save"><input type="hidden" name="league_id" value="<?= $leagueId ?>">
            <table class="table table-striped"><thead><tr><th>Platz</th><th>Betrag in Euro</th></tr></thead><tbody>
            <?php foreach ($editorAmounts as $rank=>$amount): ?>
                <tr><th scope="row"><?= (int)$rank ?></th><td><input aria-label="Preisgeld für Platz <?= (int)$rank ?>"
                    name="amount_<?= (int)$rank ?>" type="number" value="<?= (int)$amount ?>" min="1" max="2147483647" required></td></tr>
            <?php endforeach ?>
            </tbody></table>
            <button type="submit" class="btn btn-primary" <?= !empty($admin['r_demo'])?'disabled':'' ?>>Preisgeldstaffel speichern</button>
        </form>
    <?php else: ?><p>Für diese Liga ist noch keine vollständige Ligaebene oder Sollgröße eingerichtet.</p><?php endif ?>
<?php endif ?>
