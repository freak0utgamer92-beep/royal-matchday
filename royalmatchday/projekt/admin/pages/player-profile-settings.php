<?php
if(empty($admin['r_admin'])&&empty($admin['r_demo']))throw new RuntimeException('Kein Zugriff.');
$esc=function($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');};
if(empty($_SESSION['player_profile_csrf']))$_SESSION['player_profile_csrf']=bin2hex(random_bytes(24));
$cfg=PlayerProfilePolicyService::load($db);$flash='';$error=false;
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    try{
        if(!empty($admin['r_demo']))throw new RuntimeException('Im Demo-Modus können keine Einstellungen gespeichert werden.');
        if(!hash_equals($_SESSION['player_profile_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Das Formular ist abgelaufen. Bitte neu laden.');
        if(!$cfg['ready'])throw new RuntimeException('Bitte zuerst Migration 202611090002 im AdminCenter ausführen.');
        $new=isset($_POST['reset'])?PlayerProfilePolicyService::defaults():PlayerProfilePolicyService::validateConfiguration($_POST);
        PlayerProfilePolicyService::save($db,$new);$cfg=PlayerProfilePolicyService::load($db);$flash='Spielerprofil-Einstellungen gespeichert.';
    }catch(Throwable $e){$flash=$e->getMessage();$error=true;}
}
$sections=PlayerProfilePolicyService::sections();$definitions=PlayerProfilePolicyService::fields();
$labels=array('show_images'=>'Spielerbilder anzeigen','show_attributes'=>'Spielerattribute anzeigen','show_averages'=>'Attribut-Durchschnitte anzeigen','show_potential'=>'Potenzial anzeigen','foreign_salaries'=>'Gehälter fremder Spieler grundsätzlich freigeben','allow_watch'=>'Spieler beobachten erlauben','allow_transfer'=>'Transferangebote erlauben','allow_contract'=>'Vertragsverhandlungen erlauben','allow_language_courses'=>'Sprachkurse erlauben','show_market_history'=>'Marktwertverlauf anzeigen','show_form'=>'Leistungsnoten anzeigen','attribute_colors'=>'Attributfarben verwenden');
?>
<link rel="stylesheet" href="../css/player-profile-admin.css?v=20261109-p1">
<div class="profile-settings" id="profileSettings">
<header><h1>Spielerprofil</h1><p>Bereiche, Sichtbarkeit, Aktionen und Anordnung zentral verwalten.</p></header>
<?php if($flash):?><p role="status" class="pps-message <?=$error?'is-error':''?>"><?=$esc($flash)?></p><?php endif;?>
<?php if(!$cfg['ready']):?><p class="pps-message is-error">Die Profilkonfiguration ist noch nicht eingerichtet. Bitte <a href="index.php?site=database-migrations">Datenbankmigration 202611090002</a> ausführen. Es werden keine Spielerdaten verändert.</p><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=$esc($_SESSION['player_profile_csrf'])?>">
<nav><a href="#pps-global">Allgemein</a><?php foreach($sections as$key=>$section):?><a href="#pps-<?=$esc($key)?>"><?=$esc($section[0])?></a><?php endforeach;?></nav>
<section class="pps-card" id="pps-global"><h2>Allgemeine Einstellungen</h2><div class="pps-global-grid">
<?php foreach($labels as$key=>$label):?><label><input type="checkbox" name="settings[<?=$esc($key)?>]" value="1" <?=!empty($cfg['settings'][$key])?'checked':''?>> <?=$esc($label)?></label><?php endforeach;?>
<label>Standard-Design <select name="settings[theme]"><?php foreach(array('stadium_light'=>'Stadium Light – Dashboard / Aufstellung','stadium_dark'=>'Stadium Dark')as$key=>$label):?><option value="<?=$key?>" <?=$cfg['settings']['theme']===$key?'selected':''?>><?=$esc($label)?></option><?php endforeach;?></select></label>
<label>Standard-Attributansicht <select name="settings[attribute_view]"><option value="all" <?=$cfg['settings']['attribute_view']==='all'?'selected':''?>>Alle Attribute</option><option value="compact" <?=$cfg['settings']['attribute_view']==='compact'?'selected':''?>>Kompakt – fünf je Kategorie</option></select></label>
<?php foreach(array('weak_max'=>'Schwach bis','average_max'=>'Unterdurchschnittlich bis','solid_max'=>'Solide bis','strong_max'=>'Stark bis')as$key=>$label):?><label><?=$esc($label)?> <input type="number" name="settings[<?=$key?>]" min="0" max="100" required value="<?=$esc($cfg['settings'][$key])?>"></label><?php endforeach;?>
</div><p>Die Freigabe fremder Gehälter ersetzt keine Feldrechte. Beide Regeln müssen den Zugriff erlauben. Schreibaktionen behalten zusätzlich die bestehenden Vereins- und Spielregeln.</p></section>
<section class="pps-card"><h2>Layoutvorschau</h2><label>Sicht des Managers <select id="ppsPreviewAudience"><option value="own">Eigener Verein</option><option value="all">Fremder Verein</option><option value="admin">Administrator</option></select></label><p>Zeigt die freigegebenen Feldnamen und die Reihenfolge der Übersicht. Vorschau ohne echte Spielerdaten.</p><div id="ppsPreview" class="pps-preview" aria-live="polite"></div></section>
<?php foreach($sections as$sectionKey=>$section):$sectionField=$cfg['fields']['section:'.$sectionKey];?>
<section class="pps-card" id="pps-<?=$esc($sectionKey)?>"><h2><?=$esc($section[0])?></h2><div class="pps-bulk"><button type="button" data-pps-all="1">Alle Felder an</button><button type="button" data-pps-all="0">Alle Felder aus</button></div>
<div class="pps-table-wrap"><table><thead><tr><th>Bereich / Datenfeld</th><th>Aktiv</th><th>Sichtbarkeit</th><th>Reihenfolge</th><th>In Übersicht</th><th>Spalte</th></tr></thead><tbody>
<?php $rows=array('section:'.$sectionKey=>array($sectionKey,'Gesamter Bereich','all',''));foreach($definitions as$key=>$definition)if($definition[0]===$sectionKey)$rows[$key]=$definition;
foreach($rows as$key=>$definition):$field=$cfg['fields'][$key];$isSection=strpos($key,'section:')===0;$prefix='fields['.$key.']';?>
<tr data-pps-row data-section="<?=$esc($sectionKey)?>" data-is-section="<?=$isSection?'1':'0'?>"><th scope="row"><?=$esc($definition[1])?></th>
<td><input aria-label="<?=$esc($definition[1])?> aktiv" type="checkbox" name="<?=$esc($prefix)?>[is_enabled]" value="1" <?=!empty($field['is_enabled'])?'checked':''?>></td>
<td><select aria-label="Sichtbarkeit <?=$esc($definition[1])?>" name="<?=$esc($prefix)?>[visibility]"><?php foreach(array('all'=>'Alle angemeldeten Manager','own'=>'Eigener Verein / Administratoren','admin'=>'Nur Administratoren','none'=>'Niemand')as$value=>$label):?><option value="<?=$value?>" <?=$field['visibility']===$value?'selected':''?>><?=$esc($label)?></option><?php endforeach;?></select></td>
<td><input aria-label="Reihenfolge <?=$esc($definition[1])?>" type="number" min="0" max="999" name="<?=$esc($prefix)?>[sort_order]" value="<?=$esc($field['sort_order'])?>" required></td>
<td><input aria-label="<?=$esc($definition[1])?> in Übersicht" type="checkbox" name="<?=$esc($prefix)?>[overview_enabled]" value="1" <?=!empty($field['overview_enabled'])?'checked':''?>></td>
<td><?php if($isSection&&$section[1]>0):?><select name="<?=$esc($prefix)?>[layout_column]" aria-label="Spalte <?=$esc($definition[1])?>"><?php for($col=1;$col<=4;$col++):?><option value="<?=$col?>" <?=(int)$field['layout_column']===$col?'selected':''?>><?=$col?></option><?php endfor;?></select><?php else:?>—<?php endif;?></td></tr>
<?php endforeach;?></tbody></table></div>
<p>„In Übersicht“ steuert die kompakte Startansicht. „Aktiv“ und „Sichtbarkeit“ sperren die Information auch in Detailtabs und serverseitigen Profildaten.</p></section>
<?php endforeach;?>
<aside class="pps-savebar"><strong id="ppsCount"></strong><button type="submit" <?=!$cfg['ready']?'disabled':''?>>Einstellungen speichern</button><button type="submit" name="reset" value="1" <?=!$cfg['ready']?'disabled':''?>>Standardwerte</button><button type="button" id="ppsExport">Konfiguration kopieren</button><span id="ppsExportStatus" role="status"></span></aside>
</form></div>
<script src="../js/player-profile-admin.js?v=20261109-p1"></script>
