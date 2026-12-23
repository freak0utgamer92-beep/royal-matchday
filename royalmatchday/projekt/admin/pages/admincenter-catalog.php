<?php
if(empty($admin['r_admin'])&&empty($admin['r_demo'])){http_response_code(403);echo 'Keine Berechtigung.';return;}
$registeredCount=count($acCatalog);
$sectionDefinitions=AdminCenterWorkspace::navigationDefinition()['sections'];
$diagnostics=AdminCenterWorkspace::diagnostics($adminpage,$acCatalog,$adminpage);
$regular=array_filter($acCatalog,function($page){return !empty($page['visible'])&&$page['category']!=='dashboard';});
$navMessage='';
$navError='';
if (isset($_POST['navigation_action']) && !empty($admin['r_admin'])) {
 $lock=null;
 try {
  if (!hash_equals($acCsrf,(string)($_POST['admincenter_csrf']??''))) throw new RuntimeException('Das Formular ist abgelaufen.');
  $action=$_POST['navigation_action'];
  $file=__DIR__.'/../config/admincenter-navigation.inc.php';
  $lock=@fopen($file.'.lock','c');
  if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Die Navigation konnte nicht gesperrt werden.');
  if (function_exists('opcache_invalidate')) @opcache_invalidate($file,true);
  $overrides=is_file($file)?include $file:array();
  if (!is_array($overrides)) $overrides=array();
  if ($action==='reset') {
   $overrides=array();
  } elseif ($action==='area') {
   $key=(string)($_POST['area_key']??'');
   $label=trim((string)($_POST['area_label']??''));
   if (!isset($acAreaMeta[$key]) || $label==='' || strlen($label)>96) throw new RuntimeException('Bereich und Name prüfen.');
   $overrides['areas'][$key]=$label;
  } elseif ($action==='module') {
   $key=(string)($_POST['module_key']??'');
   $module=$regular[$key]??array();
   $fixed=!empty($module['hub'])||in_array($module['id']??'',AdminCenterWorkspace::REQUIRED_MENU,true);
   $category=$fixed?($module['category']??''):(string)($_POST['module_category']??'');
   $section=$fixed?($module['sectionId']??''):(string)($_POST['module_section']??'');
   $icon=(string)($_POST['module_icon']??'');
   $description=trim((string)($_POST['module_description']??''));
   if (!isset($regular[$key],$sectionDefinitions[$category][$section]) || !in_array($icon,array('gear','users','ball','play','chat','puzzle','shield','cup','bolt','list','server','calendar','news'),true) || strlen($description)>700) throw new RuntimeException('Modul, Bereich, Symbol und Beschreibung prüfen.');
   $overrides['modules'][$key]=array('description'=>$description,'icon'=>$icon,'order'=>max(-1000,min(1000,(int)($_POST['module_order']??0))),'menu'=>isset($_POST['module_menu']));
   if (!$fixed) {
    $overrides['modules'][$key]['category']=$category;
    $overrides['modules'][$key]['sectionId']=$section;
   }
  } else {
   throw new RuntimeException('Unbekannte Aktion.');
  }
  $tmp=tempnam(dirname($file),'navigation-');
  if (!$tmp) throw new RuntimeException('Die Navigation konnte nicht gespeichert werden.');
  if (file_put_contents($tmp,'<?php return '.var_export($overrides,true).';',LOCK_EX)===false || !rename($tmp,$file)) {
   @unlink($tmp);
   throw new RuntimeException('Die Navigation konnte nicht gespeichert werden.');
  }
  if (function_exists('opcache_invalidate')) @opcache_invalidate($file,true);
  $navMessage='Navigation gespeichert. Navigation und Suche übernehmen die Änderung beim nächsten Seitenaufruf.';
 } catch (RuntimeException $e) {$navError=$e->getMessage();}
 finally {if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
}
$missingLabels=array();foreach($acSettings as $s)if($s['description']===''||$s['title']===str_replace('_',' ',$s['id']))$missingLabels[]=$s;
?>
<h1>Modulregister</h1>
<p>Verwaltungsseiten, Route und Berechtigung aus dem gemeinsamen Modulregister.</p>
<div class="ac-area-stats"><div><strong><?=$registeredCount?></strong><span>Erfasste Routen</span></div><div><strong><?=count($regular)?></strong><span>Reguläre Module</span></div><div><strong><?=count($diagnostics)?></strong><span>Prüfhinweise</span></div></div>
<section class="ac-area-group"><h2>Modulprüfung</h2>
<?php if (!$diagnostics): ?><p>Die geprüften Modulrouten, Rollenangaben, Hauptkategorien, Fachbereiche und Verwaltungszentralen sind vollständig.</p>
<?php else: ?><ul><?php foreach ($diagnostics as [$id,$issue]): ?><li><strong><?=acEsc($id)?></strong> · <?=acEsc($issue)?></li><?php endforeach; ?></ul><?php endif; ?>
<a class="btn" href="index.php?site=admincenter-catalog">Modulstruktur erneut prüfen</a>
</section>
<?php if(!empty($admin['r_admin'])): ?>
<section class="ac-area-group">
<h2>Navigation verwalten</h2>
<?php if($navMessage): ?><p class="alert alert-success" role="status"><?=acEsc($navMessage)?></p><?php endif; ?>
<?php if($navError): ?><p class="alert alert-danger" role="alert"><?=acEsc($navError)?></p><?php endif; ?>
<form method="post" class="ac-settings-grid" id="ac-navigation-form">
 <input type="hidden" name="admincenter_csrf" value="<?=acEsc($acCsrf)?>">
 <label>Modul<select name="module_key" id="ac-module-key">
 <?php foreach ($regular as $key=>$item): if(empty($item['sectionId'])) continue; ?>
 <option value="<?=acEsc($key)?>" data-category="<?=acEsc($item['category'])?>" data-section="<?=acEsc($item['sectionId'])?>" data-fixed="<?=!empty($item['hub'])||in_array($item['id'],AdminCenterWorkspace::REQUIRED_MENU,true)?'1':'0'?>" data-required="<?=in_array($item['id'],AdminCenterWorkspace::REQUIRED_MENU,true)?'1':'0'?>" data-description="<?=acEsc($item['description']??'')?>" data-icon="<?=acEsc($item['icon'])?>" data-order="<?=(int)($item['order']??0)?>" data-menu="<?=($item['menu']??true)?'1':'0'?>"><?=acEsc($item['title'])?></option>
 <?php endforeach; ?></select></label>
 <label>Bereich<select name="module_category"><?php foreach ($acAreaMeta as $key=>$meta): ?><option value="<?=acEsc($key)?>"><?=acEsc($meta[0])?></option><?php endforeach; ?></select></label>
 <label>Fachbereich<select name="module_section">
 <?php foreach ($sectionDefinitions as $area=>$sections): foreach ($sections as $id=>$section): ?>
 <option data-area="<?=acEsc($area)?>" value="<?=acEsc($id)?>"><?=acEsc($section['title'])?></option>
 <?php endforeach; endforeach; ?>
 </select></label>
 <label>Beschreibung<input name="module_description" maxlength="175"></label>
 <label>Symbol<select name="module_icon"><?php foreach(array('gear'=>'Technik','users'=>'Personen','ball'=>'Fußball','play'=>'Spielbetrieb','chat'=>'Community','puzzle'=>'Gestaltung','shield'=>'Vereine','cup'=>'Wettbewerb','bolt'=>'Werkzeuge','list'=>'Verzeichnis','server'=>'System','calendar'=>'Termine','news'=>'Medien') as $icon=>$title): ?><option value="<?=$icon?>"><?=acEsc($title)?></option><?php endforeach; ?></select></label>
 <label>Sortierung<input name="module_order" type="number" min="-1000" max="1000"></label>
 <label class="ac-checkbox"><input type="checkbox" name="module_menu"> In der Seitenleiste anzeigen</label>
 <div><button class="btn btn-primary" name="navigation_action" value="module">Modul speichern</button></div>
</form>
<form method="post" class="ac-settings-grid">
 <input type="hidden" name="admincenter_csrf" value="<?=acEsc($acCsrf)?>">
 <label>Bereich<select name="area_key"><?php foreach($acAreaMeta as $key=>$meta): ?><option value="<?=acEsc($key)?>"><?=acEsc($meta[0])?></option><?php endforeach; ?></select></label>
 <label>Neuer Bereichsname<input name="area_label" required maxlength="48"></label>
 <div><button class="btn btn-primary" name="navigation_action" value="area">Bereich umbenennen</button></div>
</form>
<form method="post">
 <input type="hidden" name="admincenter_csrf" value="<?=acEsc($acCsrf)?>">
 <button class="btn" name="navigation_action" value="reset">Standardnavigation wiederherstellen</button>
</form>
</section>
<?php endif; ?>
<nav class="ac-module-tabs" aria-label="Prüfbericht"><a class="btn btn-primary" href="#ac-modules">Verwaltungsseiten</a><a class="btn btn-outline-light" href="#ac-translation-report">Übersetzungen & Hilfe</a></nav>
<p class="ac-help-note">Der Status bezieht sich auf die Registrierung. Eine zentrale Abschaltung fachlicher Module wird nur dort angeboten, wo das jeweilige Modul sie unterstützt. Einstellungen findest du über den zugehörigen Verwaltungsbereich.</p>
<input class="ac-catalog-search" type="search" data-catalog-filter placeholder="Module, Kennungen oder Rechte durchsuchen …" aria-label="Modulverzeichnis durchsuchen">
<div class="ac-catalog-list" id="ac-modules"><?php foreach($acVisible as $p):?><article class="ac-catalog-item"><small><?=acEsc(AdminCenterWorkspace::categories()[$p['category']][0]??'Dashboard')?> / <?=acEsc($p['section'])?></small><h3><?=acEsc($p['title'])?></h3><small>Modul: <?=acEsc($p['module']??'AdminCenter')?> · Recht: <?=acEsc($p['permissionrole'])?></small><small><?=acEsc($p['id'])?></small><a href="<?=acEsc($p['url'])?>">Verwaltung öffnen →</a></article><?php endforeach;?></div>
<h2 id="ac-translation-report" style="margin-top:30px">Übersetzungen & Hilfe</h2><p>Dieser Prüfbericht listet fehlende Beschreibungen oder nicht übersetzte technische Kennungen. Fachliche Auswirkungen und empfohlene Grenzwerte werden erst nach Prüfung der jeweiligen Spielmechanik ergänzt.</p>
<div class="ac-table-scroll"><table class="table"><thead><tr><th>Einstellung</th><th>Bereich</th><th>Prüfhinweis</th><th>Öffnen</th></tr></thead><tbody><?php foreach($missingLabels as $s):?><tr><td><?=acEsc($s['id'])?></td><td><?=acEsc($s['category'])?></td><td><?=$s['description']===''?'Fachliche Beschreibung fehlt':'Deutsche Bezeichnung prüfen'?></td><td><a href="index.php?site=all_settings&amp;ac_setting=<?=rawurlencode($s['id'])?>">Einstellung</a></td></tr><?php endforeach;?></tbody></table></div>
