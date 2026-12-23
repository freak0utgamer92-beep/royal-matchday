<?php
/******************************************************

This file is part of OpenWebSoccer-Sim.

OpenWebSoccer-Sim is free software: you can redistribute it
and/or modify it under the terms of the
GNU Lesser General Public License as published by the Free Software Foundation,
either version 3 of the License, or any later version.

******************************************************/
$result=array();
$failed=false;
$duration=null;
$operation=$_POST['cache_operation']??'templates';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 if (!empty($admin['r_demo']) || !is_string($_POST['admincenter_csrf']??null)
     || !hash_equals($acCsrf,$_POST['admincenter_csrf']) || !in_array($operation,['templates','configuration'],true)) {
  $failed=true;
  $result[]='Die Ausführung konnte nicht bestätigt werden.';
 } else {
  $start=microtime(true);
  try {
   if ($operation==='configuration') {
    if (!resetConfigCache(false)) throw new RuntimeException('Die Konfiguration wird bereits neu aufgebaut. Bitte prüfe den Status nach Abschluss.');
    $result[]='Konfigurationscache neu aufgebaut.';
   } else {
    TemplateEngine::rotateCacheGeneration();
    $result[]='Neuer Vorlagen-Cache aktiv.';
   }
  } catch (Throwable $e) {
   $failed=true;
   $result[]=$e->getMessage();
  }
  $duration=(microtime(true)-$start)*1000;
 }
}
?>
<h1>Cache leeren</h1>
<section class="ac-settings-card">
 <p>Ein neuer Vorlagen-Cache wird sofort aktiv. Der nächste Aufruf erstellt die benötigten Vorlagen. Die Konfiguration kann separat neu aufgebaut werden.</p>
 <?php if($result): ?>
 <div class="alert <?=$failed?'alert-danger':'alert-info'?>" role="<?=$failed?'alert':'status'?>">
 <strong><?=$failed?'Ausführung unvollständig':'Cache-Aktion ausgeführt'?></strong>
 <p><?=acEsc(date('d.m.Y, H:i:s'))?><?php if($duration!==null): ?> · <?=number_format($duration,0,',','.')?> ms<?php endif; ?></p>
 <ul><?php foreach($result as $message): ?><li><?=acEsc($message)?></li><?php endforeach; ?></ul></div>
 <?php endif; ?>
 <?php if(empty($admin['r_demo'])): ?>
 <form method="post" action="index.php?site=clearcache">
 <input type="hidden" name="admincenter_csrf" value="<?=acEsc($acCsrf)?>">
 <button class="btn btn-primary" type="submit" name="cache_operation" value="templates">Cache jetzt leeren</button>
 <button class="btn" type="submit" name="cache_operation" value="configuration">Konfiguration neu aufbauen</button>
 </form>
 <?php endif; ?>
 <a href="index.php?site=admin-area&amp;area=system">Zurück zu System &amp; Technik</a>
</section>
