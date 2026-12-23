<?php
if(!isset($acVisible))return;
$acSnapshot=AdminCenterWorkspace::snapshot($db,$acCatalog,$admin);
$control=AdminCenterWorkspace::controlStatus($db,$acCatalog,$admin);
$number=function($v){return $v===null?'—':number_format($v,0,',','.');};
$quickDefaults=array('rmd-team-roles|','rmd-admin-notes|','rmd-simulation-lab|','simulationtest|','manage|club','manage|player','manage|match','manage|youthmatch','import-governance|','rmd-spotlight|','job-scheduler|');
$quick=array_values(array_unique(array_merge($adminFavorites,$quickDefaults)));$quick=array_slice(array_filter($quick,function($key)use($acVisible){return isset($acVisible[$key]);}),0,8);
$openKnown=0;$unknown=0;foreach($acSnapshot['tasks'] as $t){if($t['count']===null)$unknown++;else $openKnown+=$t['count'];}
$spotlight=array();
if(isset($acVisible['rmd-spotlight|'])) {
 $now=(int)time();
 $spotlight=AdminCenterWorkspace::query($db,"SELECT id,title,description,image,kind,state FROM rmd_spotlight WHERE state='published' AND audience='all' AND (starts_at=0 OR starts_at IS NULL OR starts_at<=$now) AND (ends_at=0 OR ends_at IS NULL OR ends_at>=$now) ORDER BY (priority=2) DESC,pinned DESC,priority DESC,sort_order,starts_at DESC,id DESC LIMIT 1")[0]??array();
}
?>
<div class="ac-dashboard ac-control" id="ac-dashboard">
<header class="ac-control-heading">
 <div><p>Willkommen, <strong><?=acEsc($admin['name'])?></strong></p><h1>RMD Control Center</h1><p>Deine zentrale Verwaltungsleitstelle für Royal Matchday</p></div>
 <div class="ac-control-date"><?=acIcon('calendar')?><time datetime="<?=date('Y-m-d')?>"><?=date('d.m.Y')?></time></div>
</header>
<?php if (isset($acVisible['rmd-test-season-center|']) && RmdTestSeasonRun::blocksRegularWork($db)): ?>
<div class="ac-panel" role="status"><p>Die Testwelt hält den regulären Spielbetrieb an. Die Leitstelle und der Saisonprobelauf sind weiterhin verfügbar.</p><p><a href="index.php?site=rmd-test-season-center&amp;section=run">Saisonprobelauf öffnen und Fortschritt anzeigen →</a></p></div>
<?php endif ?>
<div class="ac-metrics">
 <div class="ac-control-metric"><?=acIcon('server')?><small>Systemzustand</small><strong class="<?=$acSnapshot['connected']&&!$acSnapshot['maintenance']?'ac-success':'ac-warning'?>"><?=$acSnapshot['maintenance']?'Wartung':($acSnapshot['connected']?'Erreichbar':'Prüfen')?></strong></div>
 <div class="ac-control-metric"><?=acIcon('list')?><small>Offene Verwaltungsvorgänge</small><strong><?=$unknown ? '—' : $number($acSnapshot['tasks'] ? $openKnown : null)?></strong></div>
 <div class="ac-control-metric"><?=acIcon('calendar')?><small>Heutige Spiele</small><strong data-control-value="games"><?=$number($control['games'])?></strong></div>
 <div class="ac-control-metric"><?=acIcon('bolt')?><small>Hintergrundjobs aktiv</small><strong data-control-value="active"><?=$number($control['active'])?></strong></div>
 <div class="ac-control-metric"><?=acIcon('chat')?><small>Offene Tickets</small><strong data-control-value="tickets"><?=$number($control['tickets'])?></strong></div>
</div>
<div class="ac-dashboard-controls"><button type="button" id="ac-layout-toggle">Leitstelle anpassen</button><button type="button" id="ac-control-refresh-now">Spiel-, Job- und Ticketzahlen aktualisieren</button><span>Stand <span data-control-value="clock"><?=acEsc($control['clock'])?></span> Uhr</span></div>
<form class="ac-layout-controls" id="ac-layout-controls" hidden><span>Blöcke mit dem Griff verschieben.</span><div id="ac-widget-choices"></div><label>Einträge <select id="ac-entry-limit"><?php foreach(array(3,5,8,12) as $n):?><option <?=$n===5?'selected':''?>><?=$n?></option><?php endforeach;?></select></label><label>Aktualisierung <select id="ac-dashboard-refresh"><option value="0">Manuell</option><option value="60">Jede Minute</option><option value="120">Alle 2 Minuten</option><option value="300">Alle 5 Minuten</option></select></label><button type="button" id="ac-layout-reset">Standard wiederherstellen</button></form>
<div class="ac-overview-top"><div>
<div class="ac-dashboard-grid" id="ac-dashboard-grid">
<section class="ac-panel ac-notices" aria-labelledby="ac-attention-title">
 <header><h2 id="ac-attention-title"><?=acIcon('info')?> Aktueller Handlungsbedarf</h2></header>
 <?php if (!$acSnapshot['connected']): ?><p class="ac-empty" role="status">Die Datenbankverbindung konnte nicht geprüft werden.</p><?php endif; ?>
 <?php if ($acSnapshot['job_errors']): ?><a class="ac-task-row" href="index.php?site=job-scheduler"><?=acIcon('bolt')?><span>Fehlgeschlagene Läufe im Job-Protokoll</span><strong><?=$number($acSnapshot['job_errors'])?></strong></a><?php endif; ?>
 <?php foreach ($acSnapshot['tasks'] as $task): if (!$task['count']) continue; ?>
 <a class="ac-task-row" href="<?=acEsc($task['url'])?>"><?=acIcon('list')?><span><?=acEsc($task['title'])?></span><strong><?=$number($task['count'])?></strong></a>
 <?php endforeach; ?>
 <?php if (!$openKnown && !$acSnapshot['job_errors'] && $acSnapshot['connected']): ?><p class="ac-empty"><?=$unknown ? 'Einzelne Quellen sind nicht verfügbar.' : 'Keine offenen Meldungen in den verfügbaren Quellen.'?></p><?php endif; ?>
</section>
<section class="ac-panel ac-control-agenda" data-dashboard="agenda">
 <header><h2><?=acIcon('calendar')?> Heute im Manager</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header>
 <?php foreach ($control['agenda'] as $event): ?>
 <a class="ac-task-row" href="<?=acEsc($event['url'])?>"><time><?=date('H:i', $event['at'])?></time><span><?=acEsc($event['label'])?></span><span>›</span></a>
 <?php endforeach; ?>
 <?php if (!$control['agenda']): ?><p class="ac-empty"><?=$control['games']===null?'Spieltermine sind nicht verfügbar.':'Heute sind keine Spiele eingetragen.'?></p><?php endif; ?>
 <?php if (isset($acVisible['rmd-admin-calendar|'])): ?><a class="ac-panel-more" href="index.php?site=rmd-admin-calendar">Administratorkalender öffnen →</a><?php endif; ?>
</section>
<?php if (isset($acVisible['job-scheduler|'])): ?>
<section class="ac-panel ac-control-jobs" data-dashboard="jobs">
 <header><h2><?=acIcon('server')?> System &amp; Jobs</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header>
 <?php foreach ($control['jobs'] as $job):
   $jobStatus = ['running'=>(int)$job['locked_until'] > time() ? 'Läuft' : 'Sperre abgelaufen', 'failed'=>'Fehlgeschlagen', 'success'=>'Erfolgreich', 'idle'=>'Bereit'][$job['status']] ?? (string)$job['status'];
   $jobTime = $job['status']==='idle' ? $job['next_run_at'] : $job['last_finished_at'];
 ?>
 <a class="ac-task-row" href="index.php?site=job-scheduler"><?=acIcon('bolt')?><span><?=acEsc($job['job_name'] ?: $job['job_id'])?></span><small><?=acEsc($jobStatus)?><?= $jobTime ? ' · '.date('d.m., H:i', (int)$jobTime) : ''?></small></a>
 <?php endforeach; ?>
 <?php if (!$control['jobs']): ?><p class="ac-empty">Keine Job-Zustände verfügbar.</p><?php endif; ?>
 <a class="ac-panel-more" href="index.php?site=job-scheduler">Zum Job-Monitor →</a>
</section>
<?php endif; ?>
<section class="ac-panel ac-quick" data-dashboard="quick"><header><h2><?=acIcon('bolt')?> Schnellzugriff</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header><p class="ac-panel-description">Häufig genutzte Bereiche auf einen Blick</p><div class="ac-quick-grid"><?php foreach($quick as $key):$p=$acVisible[$key];?><a href="<?=acEsc($p['url'])?>"><?=acIcon($p['icon'])?><span><?=acEsc($p['title'])?></span></a><?php endforeach;?></div></section>
<section class="ac-panel ac-notices" data-dashboard="notices"><header><h2><?=acIcon('info')?> Aktuelle Hinweise</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header><div class="ac-notice"><span class="ac-round <?=$acSnapshot['connected']?'ac-green':'ac-yellow'?>"><?=acIcon($acSnapshot['connected']?'check':'info')?></span><div><strong>Datenbank</strong><p><?=$acSnapshot['connected']?'Die Datenbankverbindung ist erreichbar.':'Verbindung konnte nicht geprüft werden.'?></p></div></div><div class="ac-notice"><span class="ac-round <?=$openKnown?'ac-yellow':'ac-green'?>"><?=acIcon('list')?></span><div><strong><?=$unknown&&$openKnown===0?'Offene Verwaltungsvorgänge nicht vollständig prüfbar':$openKnown.' offene Verwaltungsvorgänge'?></strong><p><?=$unknown?'Einzelne Quellen sind nicht verfügbar.':'Aus den freigegebenen Verwaltungsbereichen.'?></p></div></div><?php if(AdminCenterWorkspace::canRoute($acCatalog,$admin,'maintenance-admin')):?><a class="ac-notice" href="index.php?site=maintenance-admin"><span class="ac-round ac-blue"><?=acIcon('gear')?></span><div><strong>Wartung & Zugriff</strong><p><?=acEsc(SeasonMaintenanceService::accessMessage($db,(bool)$acSnapshot['maintenance']))?></p></div><span>›</span></a><?php endif;?><?php if($acSnapshot['job_errors']!==null):?><a class="ac-notice" href="index.php?site=job-scheduler"><span class="ac-round <?=$acSnapshot['job_errors']?'ac-yellow':'ac-blue'?>"><?=acIcon('play')?></span><div><strong>Hintergrundaufgaben</strong><p><?=$number($acSnapshot['job_errors'])?> fehlgeschlagene Ausführungen im Protokoll</p></div></a><?php endif;?></section>
<section class="ac-panel ac-system" data-dashboard="system"><header><h2><?=acIcon('server')?> Systeminformationen</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header><dl><div><dt>Projekt</dt><dd><?=acEsc(getConfig('projectname'))?></dd></div><div><dt>Verwaltung</dt><dd>AdminCenter <?=AdminCenterWorkspace::VERSION?></dd></div><div><dt>Basisversion</dt><dd><?=acEsc(trim((string)@file_get_contents(__DIR__.'/../config/version.txt'))?:'Nicht angegeben')?></dd></div><div><dt>Datenbank</dt><dd><?=acEsc($acSnapshot['database'])?></dd></div><div><dt>PHP</dt><dd><?=acEsc($acSnapshot['php'])?></dd></div><div><dt>PHP-Speicher</dt><dd><?=number_format($acSnapshot['memory']/1048576,1,',','.')?> MB <small>dieser Anfrage</small></dd></div><div><dt>Speichergrenze</dt><dd><?=acEsc($acSnapshot['memory_limit'])?></dd></div></dl></section>
<section class="ac-panel ac-activity" data-dashboard="activity"><header><h2><?=acIcon('list')?> Letzte administrative Änderungen</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header><div class="ac-activity-list"><?php foreach($acSnapshot['activities'] as $a):?><div class="ac-activity-row"><?=acIcon('shield')?><div><strong><?=acEsc($a['summary'])?></strong><small><?=acEsc($a['admin_name'])?></small></div><time><?=date('d.m., H:i',(int)$a['created_at'])?></time></div><?php endforeach;?><?php if(!$acSnapshot['activities']):?><p class="ac-empty">Keine freigegebenen Protokolleinträge vorhanden.</p><?php endif;?></div><?php if(isset($acVisible['admin-audit-log|'])):?><a class="ac-panel-more" href="index.php?site=admin-audit-log">Änderungsprotokoll öffnen →</a><?php endif;?></section>
<section class="ac-panel ac-tasks" data-dashboard="tasks"><header><h2><?=acIcon('check')?> Offene Aufgaben</h2><button class="ac-drag-handle" title="Block verschieben" type="button">⠿</button></header><?php foreach($acSnapshot['tasks'] as $t):?><a class="ac-task-row" href="<?=acEsc($t['url'])?>"><span class="ac-count <?=$t['count']?'has-items':''?>"><?=$number($t['count'])?></span><span><?=acEsc($t['title'])?></span><span>›</span></a><?php endforeach;?><?php if(!$acSnapshot['tasks']):?><p class="ac-empty">Keine Aufgabenbereiche für diese Berechtigungen freigegeben.</p><?php endif;?></section>
</div>
</div>
<aside class="ac-overview-personal" aria-label="Persönlicher Schnellzugriff">
<section class="ac-panel"><header><h2><?=acIcon('calendar')?> Zuletzt verwendet</h2></header>
<?php foreach(array_slice($acRecent,0,4) as $key): $item=$acVisible[$key]; ?><a class="ac-task-row" href="<?=acEsc($item['url'])?>"><?=acIcon($item['icon'])?><span><?=acEsc($item['title'])?></span><span>›</span></a><?php endforeach; ?>
<?php if(!$acRecent): ?><p class="ac-empty">Besuchte Module erscheinen hier.</p><?php endif; ?>
</section>
<section class="ac-panel"><header><h2>★ Favoriten</h2></header><ul id="ac-dashboard-favorites">
<?php foreach($adminFavorites as $key)acNavLink($acVisible[$key]); ?>
</ul><p class="ac-empty" id="ac-dashboard-favorites-empty" <?=$adminFavorites?'hidden':''?>>Über den Stern in der Navigation oder im Verwaltungsbereich hinzufügen.</p></section>
</aside></div>
<div class="ac-dashboard-extras">
<?php if(isset($acVisible['admincenter-catalog|'])): ?>
<section class="ac-panel"><header><h2><?=acIcon('list')?> Modulregister</h2></header><a class="ac-task-row" href="index.php?site=admincenter-catalog"><span>Modulstruktur prüfen</span><span>›</span></a></section>
<?php endif; ?>
<?php if(isset($acVisible['rmd-spotlight|'])): ?>
<section class="ac-panel"><header><h2><?=acIcon('news')?> RMD Spotlight</h2></header>
<?php if($spotlight): ?><a class="ac-spotlight-preview" href="index.php?site=rmd-spotlight&amp;id=<?=(int)$spotlight['id']?>#rmd-spotlight-editor">
<img src="<?=preg_match('/^[a-f0-9]{40}\.webp$/D',(string)$spotlight['image'])?'../uploads/spotlight/'.acEsc($spotlight['image']):'../img/stadium-bg.webp'?>" alt="">
<span><strong><?=acEsc($spotlight['title']?:'RMD Spotlight')?></strong><small><?=acEsc($spotlight['description'])?></small></span></a>
<?php else: ?><p class="ac-empty">Aktuell ist kein Spotlight für alle Manager veröffentlicht.</p><?php endif; ?>
<a class="ac-panel-more" href="index.php?site=rmd-spotlight">Spotlight verwalten →</a></section>
<?php endif; ?>
</div></div>
