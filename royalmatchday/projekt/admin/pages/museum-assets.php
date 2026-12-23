<?php
if (empty($admin['r_admin']) && empty($admin['r_daten'])) throw new Exception(getMessage('error_access_denied'));
if (!ClubMuseumService::ready($db)) { echo '<p>Bitte zuerst die Migration 202609050001 im AdminCenter ausführen.</p>'; return; }
if(empty($_SESSION['museum_csrf'])) $_SESSION['museum_csrf']=bin2hex(random_bytes(32));
$message='';
if($_SERVER['REQUEST_METHOD']==='POST') {
 if(!empty($admin['r_demo']) || !hash_equals($_SESSION['museum_csrf'],(string)($_POST['csrf']??''))) throw new Exception(getMessage('error_access_denied'));
 $key=(string)($_POST['competition_id']??'');$path=(string)($_POST['asset_path']??'');
 $category=(string)($_POST['category']??'National');
 if(!in_array($category,array('National','International','Supercups','Jugend','Reserve'),true))throw new Exception('Ungültige Kategorie.');
 if($path!=='' && ClubMuseumService::safeAsset($path)==='')throw new Exception('Bitte ein vorhandenes FTG-Bild aus img/ oder uploads/ auswählen.');
 ClubMuseumService::saveAsset($db,$key,$path,$category);
 $message='Asset-Zuordnung gespeichert.';
}
$assets=array();$base=dirname(__DIR__,2);
foreach(array('img/verein_titel','img/competition-trophies','uploads/cup','uploads/hof_awards') as $dir) {
 foreach(glob($base.'/'.$dir.'/*')?:array() as $file){$path=$dir.'/'.basename($file);if(ClubMuseumService::safeAsset($path)!=='')$assets[]=$path;}
}
sort($assets);
echo '<h1>Vereinsmuseum · Pokalassets</h1><p>Wettbewerbe werden bei ihrem ersten Titel automatisch ergänzt. Zuordnungen gelten für alle bestehenden und zukünftigen Exponate. Hier werden keine Titel vergeben.</p><p>'.escapeOutput($message).'</p>';
foreach(ClubMuseumService::rows($db,'SELECT * FROM club_museum_assets ORDER BY category,label') as $row){
 echo '<form method="post" style="padding:15px;border-bottom:1px solid #555"><strong>'.escapeOutput($row['label']).'</strong> ';
 echo '<input type="hidden" name="csrf" value="'.escapeOutput($_SESSION['museum_csrf']).'"><input type="hidden" name="competition_id" value="'.escapeOutput($row['competition_id']).'">';
 echo '<select name="category" aria-label="Kategorie">';foreach(array('National','International','Supercups','Jugend','Reserve') as $cat)echo '<option'.($row['category']===$cat?' selected':'').'>'.$cat.'</option>';echo '</select> ';
 echo '<select name="asset_path" aria-label="Pokalasset"><option value="">Noch nicht zugeordnet</option>';
 foreach($assets as $path)echo '<option value="'.escapeOutput($path).'"'.($row['asset_path']===$path?' selected':'').'>'.escapeOutput($path).'</option>';
 echo '</select> <button type="submit">Speichern</button></form>';
}
