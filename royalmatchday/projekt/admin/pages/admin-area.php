<?php
if (!isset($acAreas[$acArea])) {
 http_response_code(404);
 echo '<h1>Verwaltungsbereich nicht verfügbar</h1><p>Für diesen Bereich sind keine freigegebenen Module verfügbar.</p>';
 return;
}
$meta=$acAreaMeta[$acArea];
$moduleCount=array_sum(array_map(static function($section){return count($section['pages']);},$acAreas[$acArea]));
$areaStats=array(
 'clubs'=>array(array('Vereine','verein','manage|club'),array('Manager','user','manage|users'),array('Mitarbeiter','trainer','manage|trainer')),
 'players'=>array(array('Spieler','spieler','manage|player')),
 'competitions'=>array(array('Ligen','liga','manage|league'),array('Saisons','saison','manage|season')),
 'simulation'=>array(array('Spiele','spiel','manage|match')),
 'infrastructure'=>array(array('Stadien','stadion','manage|stadium')),
 'users'=>array(array('Manager','user','manage|users')),
);
?>
<section class="ac-area-intro">
 <h1><?=acEsc($meta[0])?></h1><p><?=acEsc($meta[2])?></p>
 <div class="ac-area-stats">
 <div><?=acIcon('list')?><strong><?=$moduleCount?></strong><span>Verfügbare Verwaltungsseiten</span></div>
 <?php foreach($areaStats[$acArea]??array() as [$label,$table,$key]):
 if(!isset($acVisible[$key]))continue;
 $count=AdminCenterWorkspace::count($db,$table);
 if($count===null)continue; ?>
 <div><?=acIcon($label==='Vereine'?'shield':'users')?><strong><?=number_format($count,0,',','.')?></strong><span><?=acEsc($label)?></span></div>
 <?php endforeach; ?>
 </div>
</section>
<?php foreach($acAreas[$acArea] as $id=>$section): ?>
<section class="ac-area-group" id="fachbereich-<?=acEsc($id)?>">
 <h2><?=acEsc($section['title'])?></h2>
 <div class="ac-module-grid">
 <?php foreach(AdminCenterWorkspace::sectionEntries($section['pages'],$acHubs) as $module): ?>
 <article class="ac-module-card">
  <?=acIcon($module['icon']??$meta[1])?>
  <?php if(!isset($module['tabs']))acFavoriteButton($module); ?>
  <h3><a href="<?=acEsc($module['url'])?>"><?=acEsc($module['title'])?></a></h3>
  <?php if(!empty($module['description'])): ?><p><?=acEsc($module['description'])?></p><?php endif; ?>
  <?php if(isset($module['tabs'])): ?><p><?=count($module['tabs'])?> Funktionen</p><?php endif; ?>
  <a href="<?=acEsc($module['url'])?>" aria-label="<?=acEsc($module['title'])?> verwalten">Verwalten →</a>
 </article>
 <?php endforeach; ?>
 </div>
</section>
<?php endforeach; ?>
