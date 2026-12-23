<?php
if (empty($admin['r_admin']) || !StaffCenterService::installed($db)) return;

$staffAdmin=new StaffCenterService($db,$website);
$positionCount=count(StaffCenterService::catalog()['positions']);
$staffAdminRanges=[
    'market_size'=>['Zielgröße Mitarbeitermarkt',$positionCount,500],
    'small_limit'=>['Stellenlimit kleiner Vereine',1,$positionCount],
    'medium_limit'=>['Stellenlimit mittlerer Vereine',1,$positionCount],
    'large_limit'=>['Stellenlimit großer Vereine',1,$positionCount],
    'minimum_reserve'=>['Finanzielle Mindestreserve (€)',0,1000000000],
];
$staffSwitches=['enabled'=>'Mitarbeiterzentrale aktivieren','automation'=>'Delegierte Ausführung zulassen','development'=>'Karriereentwicklung pro Saison'];
$staffAdminMessage='';
$staffRoles=$staffAdmin->roles();
if (isset($_POST['save_staff_center']) && empty($admin['r_demo'])) {
    $db->connection->begin_transaction();
    try {
        if (!is_string($_POST['staff_token']??null) || !hash_equals(StaffCenterService::csrf(),$_POST['staff_token'])) {
            throw new DomainException('Sitzung abgelaufen. Bitte öffne das AdminCenter erneut.');
        }
        $values=[];
        foreach ($staffAdminRanges as $key=>[$label,$min,$max]) {
            $value=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
            if ($value===false) throw new DomainException('Ungültiger Wert: '.$label);
            $values[$key]=$value;
        }
        if ($values['small_limit']>$values['medium_limit'] || $values['medium_limit']>$values['large_limit']) {
            throw new DomainException('Die Stellenlimits müssen nach Vereinsgröße aufsteigend sein.');
        }
        foreach ($staffSwitches as $key=>$label) $values[$key]=isset($_POST[$key])?1:0;
        foreach ($values as $key=>$val) $staffAdmin->query('UPDATE staff_center_settings SET value=? WHERE setting=?',[$val,$key]);
        foreach ($staffRoles as $key=>$role) {
            $entry=$_POST['staff_roles'][$key]??[];
            $minimum=filter_var($entry['min']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100000000]]);
            $maximum=filter_var($entry['max']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100000000]]);
            if ($minimum===false || $maximum===false || $maximum<$minimum) throw new DomainException('Ungültiger Gehaltsrahmen: '.$role['label']);
            $weights=[];
            foreach (explode(',',(string)($entry['weights']??'')) as $pair) {
                [$attribute,$weight]=array_pad(array_map('trim',explode(':',$pair,2)),2,'');
                if (!isset(StaffCenterService::ATTRIBUTES[$attribute]) || isset($weights[$attribute])
                    || !ctype_digit($weight) || (int)$weight<1 || (int)$weight>100) {
                    throw new DomainException('Ungültige Gewichtung: '.$role['label']);
                }
                $weights[$attribute]=(int)$weight;
            }
            if (array_sum($weights)!==100) throw new DomainException('Die Gewichtung muss 100 % ergeben: '.$role['label']);
            $staffAdmin->query('UPDATE staff_center_role SET enabled=?,min_salary=?,max_salary=?,weights=? WHERE role_code=?',
                [isset($entry['enabled'])?1:0,$minimum,$maximum,json_encode($weights,JSON_THROW_ON_ERROR),$key]);
        }
        $db->connection->commit();
        $staffAdminMessage='Einstellungen gespeichert.';
        $staffRoles=$staffAdmin->roles();
    } catch (Throwable $error) {
        $db->connection->rollback();
        if (!$error instanceof DomainException) error_log((string)$error);
        $staffAdminMessage=$error instanceof DomainException ? $error->getMessage() : 'Einstellungen konnten nicht gespeichert werden.';
    }
}
$staffBoardRoles=['president'=>'Präsidium','sport'=>'Sportvorstand','finance'=>'Finanzvorstand'];
$staffBoardClub=max(0,(int)($_POST['staff_board_club']??$_GET['staff_board_club']??0));
$staffBoardTeam=$staffBoardClub ? $staffAdmin->query("SELECT id,name FROM verein WHERE id=? AND nationalteam=0",[$staffBoardClub])[0]??null : null;
if ($staffBoardTeam && isset($_POST['save_staff_board']) && empty($admin['r_demo'])) {
    $db->connection->begin_transaction();
    try {
        if (!is_string($_POST['staff_token']??null) || !hash_equals(StaffCenterService::csrf(),$_POST['staff_token'])) {
            throw new DomainException('Sitzung abgelaufen. Bitte öffne das AdminCenter erneut.');
        }
        foreach ($staffBoardRoles as $key=>$label) {
            $entry=$_POST['staff_board'][$key]??[];
            $name=trim((string)($entry['name']??''));
            $portrait=trim((string)($entry['portrait']??''));
            if (mb_strlen($name)>90 || ($portrait && (!preg_match('~^(?:img/assets/board/portraits|uploads/staff)/[A-Za-z0-9_.-]+\\.(?:png|jpe?g|webp)$~iD',$portrait)
                || !is_file(BASE_FOLDER.'/'.$portrait)))) throw new DomainException('Name oder Porträtdatei ungültig: '.$label);
            if ($name==='') $staffAdmin->query('DELETE FROM staff_center_board WHERE team_id=? AND role=?',[$staffBoardClub,$key]);
            else $staffAdmin->query('INSERT INTO staff_center_board(team_id,role,name,portrait) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE name=?,portrait=?',
                [$staffBoardClub,$key,$name,$portrait,$name,$portrait]);
        }
        $db->connection->commit();
        $staffAdminMessage='Vorstand gespeichert.';
    } catch (Throwable $error) {
        $db->connection->rollback();
        if (!$error instanceof DomainException) error_log((string)$error);
        $staffAdminMessage=$error instanceof DomainException ? $error->getMessage() : 'Der Vorstand konnte nicht gespeichert werden.';
    }
}
$staffBoardRoster=$staffBoardTeam ? array_column($staffAdmin->query('SELECT * FROM staff_center_board WHERE team_id=?',[$staffBoardClub]),null,'role') : [];
$staffAdminSettings=$staffAdmin->settings();
?>
<section id="staff-center-admin">
<h2>Mitarbeiterzentrale</h2>
<?php if ($staffAdminMessage): ?><p role="status"><?=escapeOutput($staffAdminMessage)?></p><?php endif; ?>
<form method="post" action="#staff-center-admin">
<input type="hidden" name="staff_token" value="<?=escapeOutput(StaffCenterService::csrf())?>">
<?php foreach ($staffSwitches as $key=>$label): ?>
<p><label><input name="<?=$key?>" type="checkbox" <?=!empty($staffAdminSettings[$key])?'checked':''?>> <?=escapeOutput($label)?></label></p>
<?php endforeach; ?>
<div class="row g-2">
<?php foreach ($staffAdminRanges as $key=>[$label,$min,$max]): ?>
<label class="col-md-4"><?=escapeOutput($label)?><input class="form-control" type="number" required name="<?=$key?>" min="<?=$min?>" max="<?=$max?>" value="<?=(int)$staffAdminSettings[$key]?>"></label>
<?php endforeach; ?>
</div>
<details class="mt-3"><summary>Positionen, Gehaltsrahmen und Gewichtungen</summary>
<p>Gewichtungen als kommagetrennte Paare eingeben. Die Summe muss 100 ergeben. Die Feldnamen stehen in den vorhandenen Gewichtungen.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Position</th><th>Aktiv</th><th>Minimum (€)</th><th>Maximum (€)</th><th>Attributgewichtung (%)</th></tr></thead><tbody>
<?php foreach ($staffRoles as $key=>$role): ?>
<tr><th><?=escapeOutput($role['label'])?></th>
<td><input aria-label="<?=escapeOutput($role['label'])?> aktiv" name="staff_roles[<?=$key?>][enabled]" type="checkbox" <?=$role['enabled']?'checked':''?>></td>
<td><input aria-label="Minimum <?=escapeOutput($role['label'])?>" name="staff_roles[<?=$key?>][min]" type="number" min="0" required value="<?=$role['min']?>"></td>
<td><input aria-label="Maximum <?=escapeOutput($role['label'])?>" name="staff_roles[<?=$key?>][max]" type="number" min="0" required value="<?=$role['max']?>"></td>
<td><input aria-label="Gewichtungen <?=escapeOutput($role['label'])?>" name="staff_roles[<?=$key?>][weights]" type="text" required size="46"
value="<?=escapeOutput(implode(', ',array_map(static fn($attribute,$value)=>$attribute.':'.$value,array_keys($role['weights']),$role['weights'])))?>"></td></tr>
<?php endforeach; ?>
</tbody></table></div></details>
<?php if (empty($admin['r_demo'])): ?><button class="btn btn-primary mt-2" type="submit" name="save_staff_center" value="1">Mitarbeitereinstellungen speichern</button><?php endif; ?>
</form>
<details class="mt-3" <?=$staffBoardTeam?'open':''?>><summary>Vorstandsmitglieder je Verein</summary>
<form method="get" action="#staff-center-admin">
<input type="hidden" name="site" value="board-management">
<label>Vereins-ID <input name="staff_board_club" type="number" min="1" value="<?=$staffBoardClub?:''?>" required></label>
<button type="submit" class="btn btn-secondary">Verein öffnen</button>
</form>
<?php if ($staffBoardClub && !$staffBoardTeam): ?><p>Verein nicht gefunden.</p><?php endif; ?>
<?php if ($staffBoardTeam): ?>
<h3><?=escapeOutput($staffBoardTeam['name'])?></h3>
<form method="post" action="#staff-center-admin">
<input type="hidden" name="staff_token" value="<?=escapeOutput(StaffCenterService::csrf())?>">
<input type="hidden" name="staff_board_club" value="<?=$staffBoardClub?>">
<p>Bei leerem Namen verwendet der Verein die automatisch erzeugte Besetzung. Gib für ein Porträt den Pfad einer vorhandenen lokalen Bilddatei an.</p>
<?php foreach ($staffBoardRoles as $key=>$label): ?>
<div class="row g-2">
<label class="col-md-5"><?=escapeOutput($label)?><input class="form-control" name="staff_board[<?=$key?>][name]" value="<?=escapeOutput($staffBoardRoster[$key]['name']??'')?>" maxlength="90"></label>
<label class="col-md-7">Porträtdatei<input class="form-control" name="staff_board[<?=$key?>][portrait]" value="<?=escapeOutput($staffBoardRoster[$key]['portrait']??'')?>" placeholder="img/assets/board/portraits/datei.webp" maxlength="200"></label>
</div>
<?php endforeach; ?>
<?php if (empty($admin['r_demo'])): ?><button type="submit" class="btn btn-primary mt-2" name="save_staff_board" value="1">Vorstand speichern</button><?php endif; ?>
</form>
<?php endif; ?>
</details>
<details class="mt-3"><summary>Letzte Mitarbeiteraktivitäten</summary>
<ul><?php foreach ($staffAdmin->query('SELECT V.name,L.event,L.detail,L.event_at FROM staff_center_log L JOIN verein V ON V.id=L.team_id ORDER BY L.id DESC LIMIT 25') as $row): ?>
<li><?=escapeOutput(date('d.m.Y H:i',$row['event_at']).' · '.$row['name'].' · '.$row['event'].' · '.$row['detail'])?></li>
<?php endforeach; ?></ul></details>
</section>

