<?php
function acFavoriteButton(array $module){
 global $adminFavorites;
 $favorite=in_array($module['key'],$adminFavorites,true);
 ?>
 <button type="button" class="ac-star<?=$favorite?' is-on':''?>" data-favorite="<?=acEsc($module['key'])?>"
  aria-pressed="<?=$favorite?'true':'false'?>" aria-label="<?=acEsc($module['title'])?> als Favorit umschalten">★</button>
 <?php
}
function acNavLink(array $module,?bool $active=null){
 global $acPage;
 $active=$active??(($acPage['key']??null)===$module['key']);
 ?>
 <li class="ac-nav-item<?=$active?' is-active':''?>">
  <a href="<?=acEsc($module['url'])?>" <?=$active?'aria-current="page"':''?>><?=acEsc($module['title'])?></a>
  <?php if(!isset($module['tabs']))acFavoriteButton($module); ?>
 </li>
 <?php
}
?>
<a class="ac-skip" href="#ac-main">Zum Inhalt</a>
<header class="ac-header">
<button type="button" class="ac-icon-button ac-mobile-menu" id="ac-mobile-menu" aria-controls="ac-sidebar" aria-expanded="false" aria-label="Navigation öffnen"><?=acIcon('menu')?></button>
<a class="ac-brand" href="index.php">
 <?php if($acBrandLogo!==''): ?><img class="ac-brand-logo" src="<?=acEsc($acBrandLogo)?>" alt=""><?php endif; ?>
 <span><strong><?=acEsc(getConfig('projectname'))?></strong><small>AdminCenter <?=AdminCenterWorkspace::VERSION?></small></span>
</a>
<button type="button" class="ac-icon-button ac-mobile-search-button" id="ac-mobile-search" aria-controls="ac-search-dialog" aria-haspopup="dialog" aria-label="Suche öffnen"><?=acIcon('search')?></button>
<div class="ac-global-search" id="ac-search-box"><?=acIcon('search')?><input id="ac-search" type="search" autocomplete="off" placeholder="Module, Einstellungen oder Hilfe suchen …" aria-label="Verwaltungsseiten und Einstellungen durchsuchen" aria-controls="ac-search-results" aria-expanded="false"><kbd>Strg K</kbd><div id="ac-search-results" class="ac-search-results" hidden></div></div>
<a class="ac-header-website" href="<?=acEsc((getConfig('context_root')?:'/').'?page=home&admin_preview='.rawurlencode(adminPreviewToken($acId)))?>" title="Website trotz Wartungsmodus öffnen">Website ↗</a>
<?php if(isset($acVisible['admincenter-moderation|'])):?><a class="ac-icon-button" href="index.php?site=admincenter-moderation" aria-label="Administrative Hinweise" data-header-notices><?=acIcon('bell')?></a><?php endif;?>
<details class="ac-profile"><summary aria-label="Benutzermenü"><span class="ac-profile-avatar"><?=acIcon('shield')?></span><span><strong><?=acEsc($admin['name'])?></strong><small><?=!empty($admin['r_admin'])?'Administrator':'Verwaltung'?></small></span><span>⌄</span></summary><div><a href="index.php?site=profile">Mein Profil</a><?php if(isset($acVisible['admincenter-catalog|'])):?><a href="index.php?site=admincenter-catalog">Module & Prüfbericht</a><?php endif;?><a href="logout.php">Abmelden</a></div></details></header>
<dialog id="ac-search-dialog" class="ac-search-dialog" aria-labelledby="ac-search-dialog-title">
 <div class="ac-search-dialog-head"><h2 id="ac-search-dialog-title">AdminCenter durchsuchen</h2><button type="button" class="ac-icon-button" id="ac-close-search" aria-label="Suche schließen"><?=acIcon('close')?></button></div>
 <div id="ac-dialog-search-slot"></div>
</dialog>
<button class="ac-scrim" type="button" id="ac-scrim" aria-label="Navigation schließen" hidden></button>
<nav class="ac-sidebar" id="ac-sidebar" aria-label="Hauptnavigation">
<div class="ac-mobile-nav-head"><strong>Navigation</strong><button type="button" class="ac-icon-button" id="ac-close-menu" aria-label="Navigation schließen"><?=acIcon('close')?></button></div>
<a class="ac-dashboard-link<?=$site==='home'?' is-active':''?>" href="index.php" <?=$site==='home'?'aria-current="page"':''?>><?=acIcon('home')?><span>Leitstelle</span></a>
<details class="ac-nav-category ac-favorites" data-nav-group="favorites"><summary><span class="ac-fav-icon">★</span><span>Meine Favoriten</span><span class="ac-chevron">⌄</span></summary><ul id="ac-favorites-list"><?php foreach($adminFavorites as $key)acNavLink($acVisible[$key]);?></ul><p class="ac-empty-favorites" <?=count($adminFavorites)?'hidden':''?>>Mit einem Stern häufig genutzte Seiten merken.</p></details>
<details class="ac-nav-category" data-nav-group="recent"><summary><?=acIcon('calendar')?><span>Zuletzt verwendet</span><span class="ac-chevron">⌄</span></summary><ul><?php foreach(array_slice($acRecent,0,6) as $key)acNavLink($acVisible[$key]);?></ul><?php if(!$acRecent): ?><p class="ac-empty-favorites">Noch keine Modulaufrufe.</p><?php endif; ?></details>
<p class="ac-sidebar-label">Verwaltungsbereiche</p>
<?php foreach($acAreas as $cat=>$sections): $meta=$acAreaMeta[$cat];$current=$acCurrentArea===$cat; ?>
<details class="ac-nav-category ac-nav-main" name="ac-main-categories" data-nav-area="<?=acEsc($cat)?>" <?=$current?'open data-current-area':''?>>
 <summary><?=acIcon($meta[1])?><span><?=acEsc($meta[0])?></span><span class="ac-chevron" aria-hidden="true">⌄</span></summary>
 <a class="ac-nav-area-link" href="index.php?site=admin-area&amp;area=<?=acEsc($cat)?>" <?=$site==='admin-area'&&$current&&!$acHub?'aria-current="page"':''?>>Übersicht öffnen →</a>
 <?php foreach($sections as $id=>$section):
  $entries=AdminCenterWorkspace::sectionEntries($section['pages'],$acHubs);
  $entries=array_filter($entries,static function($entry)use($acPage,$acHub){
   if(isset($entry['tabs'])) {
    if(($acHub['key']??null)===$entry['key']) return true;
    return (bool)array_filter($entry['tabs'],static function($tab){return $tab['menu']??true;});
   }
   return ($entry['menu']??true)||($acPage['key']??null)===$entry['key'];
  });
  if (!$entries) continue;
  $sectionOpen=$current&&$acSection===$id;
 ?>
 <details class="ac-nav-section" name="ac-sections-<?=acEsc($cat)?>" data-nav-section="<?=acEsc($id)?>" <?=$sectionOpen?'open':''?>>
  <summary><?=acIcon($section['icon'])?><span><?=acEsc($section['title'])?></span><span class="ac-nav-count"><?=count($entries)?></span><span class="ac-chevron" aria-hidden="true">⌄</span></summary>
  <ul><?php foreach($entries as $entry)acNavLink($entry,isset($entry['tabs'])?(($acHub['key']??null)===$entry['key']):null); ?></ul>
 </details>
 <?php endforeach; ?>
</details>
<?php endforeach; ?>
<?php if (isset($acVisible['support-tickets-admin|'])): ?>
 <a class="ac-dashboard-link" href="<?=acEsc($acVisible['support-tickets-admin|']['url'])?>" <?=$site==='support-tickets-admin'?'aria-current="page"':''?>><?=acIcon('chat')?><span>Support Center</span></a>
<?php endif; ?>
<button type="button" class="ac-collapse-menu" id="ac-collapse-menu"><?=acIcon('arrow')?><span>Menü einklappen</span></button></nav>
<div class="ac-toast" id="ac-toast" role="status" hidden></div>
