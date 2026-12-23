<?php $acOnHubOverview=$site==='admin-area'; $acHubHeading=$acOnHubOverview?'h1':'h2'; ?>
<section class="ac-hub-heading" aria-labelledby="ac-hub-title">
 <div><<?=$acHubHeading?> id="ac-hub-title"><?=acEsc($acHub['title'])?></<?=$acHubHeading?>><p><?=acEsc($acHub['description'])?></p></div>
 <?=acIcon($acHub['icon'])?>
</section>
<?php if (isset($acHub['tabs']['youthmatch'])): ?>
 <p><a class="btn btn-primary" href="<?=acEsc($acHub['tabs']['youthmatch']['url'].'&show=add')?>">Jugendspiel manuell ansetzen</a></p>
<?php endif; ?>
<nav class="ac-hub-tabs" aria-label="<?=acEsc($acHub['title'])?>">
 <a href="<?=acEsc($acHub['url'])?>" <?=$acOnHubOverview?'aria-current="page"':''?>>Übersicht</a>
 <?php foreach($acHub['tabs'] as $acHubTab): ?>
 <a href="<?=acEsc($acHubTab['url'])?>" <?=($acPage['key']??null)===$acHubTab['key']?'aria-current="page"':''?>><?=acEsc($acHubTab['tabTitle'])?></a>
 <?php endforeach; ?>
</nav>
<?php if($acOnHubOverview): ?>
<div class="ac-module-grid ac-hub-cards">
 <?php foreach($acHub['tabs'] as $acHubTab): ?>
 <article class="ac-module-card">
  <?=acIcon($acHubTab['icon']??$acHub['icon'])?>
  <?php acFavoriteButton($acHubTab); ?>
  <h3><a href="<?=acEsc($acHubTab['url'])?>"><?=acEsc($acHubTab['tabTitle'])?></a></h3>
  <?php if(!empty($acHubTab['tabDescription'])): ?><p><?=acEsc($acHubTab['tabDescription'])?></p><?php endif; ?>
  <a href="<?=acEsc($acHubTab['url'])?>" aria-label="<?=acEsc($acHubTab['tabTitle'])?> öffnen">Öffnen →</a>
 </article>
 <?php endforeach; ?>
</div>
<?php else: ?>
<div class="ac-hub-favorite"><?php acFavoriteButton($acPage); ?></div>
<?php endif; ?>
