<?php
if (!empty($admin['r_demo']) || (empty($admin['r_admin']) && empty($admin['r_daten']))) return;
$birthdayReady=ExternalPlayerIdentityService::ready($db)
    && RmdSpotlightService::query($db,"SHOW COLUMNS FROM youthplayer LIKE 'geburtstag'");
$birthdayPreview=null;
$birthdayResult=[];
$birthdayScope='all';
$birthdayTeam='youthplayer';
$birthdayKey='';
$birthdayAfter=0;
$birthdayCsrf=(string)($_SESSION['admincenter_csrf']??'');
if (isset($_POST['youth_birthday_action']) && $birthdayReady && $birthdayCsrf && AdminCenterWorkspace::actionConfirmed($birthdayCsrf)) {
    $action=$_POST['youth_birthday_action'];
    if ($action==='preview') {
        $birthdayScope=is_string($_POST['youth_birthday_scope']??null)?$_POST['youth_birthday_scope']:'all';
        $birthdayKey=is_string($_POST['youth_birthday_key']??null)?trim($_POST['youth_birthday_key']):'';
        $birthdayAfter=max(0,(int)($_POST['youth_birthday_after']??0));
        $birthdayTeam=($_POST['youth_birthday_team']??'')==='player'?'player':'youthplayer';
        $youthTeam=$birthdayTeam==='youthplayer';
        $table=$youthTeam?'youthplayer':'spieler';
        $clubColumn=$youthTeam?'team_id':'verein_id';
        $firstname=$youthTeam?'firstname':'vorname';
        $lastname=$youthTeam?'lastname':'nachname';
        $legacyId=$youthTeam?'NULL':'NULLIF(MAX(P.transfermarkt_player_id),0)';
        $filter=match($birthdayScope) {
            'player'=>' AND P.id=?', 'club'=>" AND P.$clubColumn=?", 'league'=>' AND L.id=?',
            'nation'=>' AND L.land=?','all'=>'',default=>' AND 0=1',
        };
        $args=[$birthdayAfter];
        if ($filter!=='' && $filter!==' AND 0=1') $args[]=$birthdayScope==='nation'?$birthdayKey:(int)$birthdayKey;
        $birthdayPreview=RmdSpotlightService::query($db,"SELECT P.id,P.$firstname firstname,P.$lastname lastname,V.name club,
            CASE WHEN COUNT(DISTINCT M.external_id)=1 THEN MIN(M.external_id)
                WHEN COUNT(DISTINCT M.external_id)=0 THEN $legacyId END tm
            FROM $table P LEFT JOIN verein V ON V.id=P.$clubColumn LEFT JOIN liga L ON L.id=V.liga_id
            LEFT JOIN external_import_mapping M ON M.source='transfermarkt' AND M.entity_type='player'
                AND M.internal_type='$birthdayTeam' AND M.internal_id=P.id
            WHERE (P.geburtstag IS NULL OR CAST(P.geburtstag AS CHAR) IN ('','0000-00-00')) AND P.id>? $filter
            GROUP BY P.id,P.$firstname,P.$lastname,V.name ORDER BY P.id LIMIT 2",$args);
        $verified=[];
        foreach ($birthdayPreview as &$row) {
            $row['birthday']=null;
            $tm=ctype_digit((string)$row['tm'])?(int)$row['tm']:0;
            if ($tm) {
                try { $row['birthday']=TransfermarktImportService::fetchVerifiedYouthBirthday($tm); }
                catch (Throwable $e) { error_log('Jugend-Stammdatenvorschau: '.$e->getMessage()); }
            }
            if ($row['birthday']) $verified[]=[$birthdayTeam,(int)$row['id'],$tm,$row['birthday']];
        }
        unset($row);
        $_SESSION['rmd_youth_birthday_preview']=['token'=>bin2hex(random_bytes(16)),'players'=>$verified];
    } elseif ($action==='apply') {
        $stored=$_SESSION['rmd_youth_birthday_preview']??[];
        $token=$_POST['youth_birthday_token']??null;
        if (is_string($token) && isset($stored['token']) && hash_equals($stored['token'],$token)) {
            unset($_SESSION['rmd_youth_birthday_preview']);
            foreach ($stored['players'] as $candidate) {
                [$scope,$id,$tm,$birthday]=count($candidate)===3?['youthplayer',...$candidate]:$candidate;
                try {
                    $saved=TransfermarktImportService::saveMissingVerifiedBirthday($db,$scope,$id,$tm,$birthday);
                    $birthdayResult[]='Spieler '.$id.' · '.($saved?'Geburtsdatum ergänzt':'Übersprungen, Bestand oder Zuordnung hat sich geändert');
                } catch (Throwable $e) {
                    error_log('Jugend-Stammdatenkorrektur: '.$e->getMessage());
                    $birthdayResult[]='Spieler '.$id.' · Aktualisierung fehlgeschlagen';
                }
            }
        }
    }
}
?>
<fieldset id="tm-youth-birthday" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
 <legend>Fehlende Transfermarkt-Geburtsdaten ergänzen</legend>
 <?php if (!$birthdayReady): ?>
 <p>Die Migrationen für Spieleridentitäten und Jugendstammdaten werden benötigt.</p>
 <?php else: ?>
 <p>Die Vorschau prüft bis zu zwei Spieler mit fehlendem Geburtsdatum und einer gespeicherten Transfermarkt-ID. Beim Speichern werden Geburtsdatum und daraus berechnetes Alter ergänzt.</p>
 <?php foreach ($birthdayResult as $message): ?><p role="status"><?=acEsc($message)?></p><?php endforeach; ?>
 <form method="post" action="?site=teamsgenerator&amp;teamsgenerator_tab=transfermarkt#tm-youth-birthday">
   <input type="hidden" name="admincenter_csrf" value="<?=acEsc($birthdayCsrf)?>">
   <input type="hidden" name="youth_birthday_action" value="preview">
   <label>Spielerverwaltung <select name="youth_birthday_team">
     <option value="youthplayer" <?= $birthdayTeam==='youthplayer'?'selected':'' ?>>Jugend</option>
     <option value="player" <?= $birthdayTeam==='player'?'selected':'' ?>>Profis und Reserve</option>
   </select></label>
   <label>Auswahl <select name="youth_birthday_scope">
    <?php foreach (['all'=>'Alle mit fehlendem Geburtsdatum','player'=>'Spieler','club'=>'Verein','league'=>'Profiliga','nation'=>'Nation'] as $value=>$label): ?>
     <option value="<?=$value?>" <?=$value===$birthdayScope?'selected':''?>><?=acEsc($label)?></option>
    <?php endforeach; ?>
   </select></label>
   <label>Spieler-, Vereins- oder Liga-ID oder Landesname <input name="youth_birthday_key" value="<?=acEsc($birthdayKey)?>"></label>
   <button class="btn btn-primary" type="submit">Vorschau starten</button>
   <?php if ($birthdayPreview): ?>
     <button class="btn" type="submit" name="youth_birthday_after" value="<?=(int)end($birthdayPreview)['id']?>">Nächste Spieler prüfen</button>
   <?php endif; ?>
 </form>
 <?php if ($birthdayPreview===[]): ?><p>Für diese Auswahl sind keine weiteren Spieler mit fehlendem Geburtsdatum vorhanden.</p><?php endif; ?>
 <?php if ($birthdayPreview): ?>
  <table class="table"><thead><tr><th>Spieler</th><th>Verein</th><th>Transfermarkt-ID</th><th>Vorschau</th></tr></thead><tbody>
  <?php foreach ($birthdayPreview as $row): ?>
    <tr><td><?=acEsc($row['firstname'].' '.$row['lastname'])?></td><td><?=acEsc($row['club'])?></td><td><?=acEsc($row['tm']??'Ungeklärt')?></td>
    <td><?=acEsc($row['birthday']??($row['tm']?'Kein verifiziertes Datum gefunden':'Eindeutige Transfermarkt-ID fehlt'))?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if (!empty($verified)): ?>
   <form method="post" action="?site=teamsgenerator&amp;teamsgenerator_tab=transfermarkt#tm-youth-birthday">
    <input type="hidden" name="admincenter_csrf" value="<?=acEsc($birthdayCsrf)?>">
    <input type="hidden" name="youth_birthday_token" value="<?=acEsc($_SESSION['rmd_youth_birthday_preview']['token'])?>">
    <button class="btn btn-primary" type="submit" name="youth_birthday_action" value="apply">Geprüfte Geburtsdaten speichern</button>
   </form>
  <?php endif; ?>
 <?php endif; ?>
 <?php endif; ?>
</fieldset>
