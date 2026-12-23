<?php
$portraitQuery=static function(string $key): string {
    return is_string($_GET[$key]??null)?$_GET[$key]:'';
};
?>
<section id="fmtv-award-portraits">
<h2>Award-Fotos</h2>
<?php $portraitNotice=$portraitFeedback['notice']??(isset($_POST['save_award_portrait'])?$notice:''); ?>
<?php $portraitError=$portraitFeedback['error']??(isset($_POST['save_award_portrait'])?$error:''); ?>
<?php if ($portraitNotice): ?><p role="status" class="alert alert-success"><?=escapeOutput($portraitNotice)?></p><?php endif; ?>
<?php if ($portraitError): ?><p role="alert" class="alert alert-danger"><?=escapeOutput($portraitError)?></p><?php endif; ?>
<p>Lade ein zusätzliches Porträt vom PC hoch. Das Foto bleibt dem Spieler auch für spätere Galas zugeordnet.</p>
<?php if (!FmtvAwardPortrait::ready($db)): ?>
  <p>Für die Fotovorbereitung bitte die Datenbankmigration 202612030003 anwenden.</p>
<?php else:
    $league=max(0,(int)$portraitQuery('foto_liga'));
    $search=mb_substr(trim($portraitQuery('foto_suche')),0,80);
    $missing=$portraitQuery('foto_fehlt')==='1';
    $nominees=$portraitQuery('foto_nominierte')==='1';
    $portraits=FmtvAwardPortrait::roster($db,$league,$search,$missing,$nominees,(int)$portraitQuery('foto_seite'));
    $filters=['site'=>'fmtv','foto_liga'=>$league,'foto_suche'=>$search,'foto_fehlt'=>(int)$missing,'foto_nominierte'=>(int)$nominees];
    $portraitUrl=static fn(int $page): string=>'index.php?'.http_build_query($filters+['foto_seite'=>$page]).'#fmtv-award-portraits';
    $uploadUrl='index.php?'.http_build_query($filters+['foto_seite'=>$portraits['page'],'foto_upload'=>1]);
    $leagues=FmtvService::rows($db,"SELECT id,name FROM liga WHERE is_reserve=0 ORDER BY name,id");
    $deadlines=FmtvAwardPortrait::deadlines($db);
?>
  <p>„Bereits freigegebene Nominierte“ zeigt Spieler aus freigegebenen Liga-Abstimmungen. Für Weltelf, Ligaelf und weitere Ehrungen kannst du den gesamten Kader über die Spielersuche vorbereiten.</p>
  <?php if ($deadlines): ?>
    <h3>Anstehende Fotovorbereitung</h3>
    <ul>
    <?php foreach ($deadlines as $item): ?>
      <li><a href="index.php?site=fmtv&amp;foto_liga=<?=(int)$item['league_id']?>&amp;foto_fehlt=1#fmtv-award-portraits"><?=escapeOutput($item['title'])?></a>
        · Fotos möglichst bis <?=date('d.m.Y, H:i',(int)$item['photo_due'])?> Uhr
        · Sendung <?=date('d.m.Y, H:i',(int)$item['scheduled_at'])?> Uhr</li>
    <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <form method="get" action="index.php#fmtv-award-portraits">
    <input type="hidden" name="site" value="fmtv">
    <label>Spieler oder Verein <input type="search" name="foto_suche" maxlength="80" value="<?=escapeOutput($search)?>"></label>
    <label>Liga <select name="foto_liga">
      <option value="0">Alle Ligen</option>
      <?php foreach ($leagues as $row): ?>
      <option value="<?=(int)$row['id']?>"<?=((int)$row['id']===$league?' selected':'')?>><?=escapeOutput($row['name'])?></option>
      <?php endforeach; ?>
    </select></label>
    <label><input type="checkbox" name="foto_fehlt" value="1"<?=$missing?' checked':''?>> Ohne Award-Foto</label>
    <label><input type="checkbox" name="foto_nominierte" value="1"<?=$nominees?' checked':''?>> Bereits freigegebene Nominierte</label>
    <button class="btn" type="submit">Spieler finden</button>
  </form>
  <?php if ($portraits['count']): ?>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Spieler</th><th>Verein</th><th>Award-Foto</th><th>Datei vom PC</th></tr></thead>
      <tbody>
      <?php foreach ($portraits['players'] as $player): ?>
      <tr>
        <th scope="row"><?=escapeOutput($player['name'])?></th>
        <td><?=escapeOutput($player['club']??'–')?></td>
        <td><?php if ($player['token']): ?>
          <img loading="lazy" width="56" height="70" style="object-fit:contain" src="../award-portrait.php?photo=<?=escapeOutput($player['token'])?>" alt="Gespeichertes Award-Foto">
        <?php else: ?>Fehlt<?php endif; ?></td>
        <td><form method="post" enctype="multipart/form-data" action="<?=escapeOutput($uploadUrl)?>">
          <input type="hidden" name="award_photo_csrf" value="<?=escapeOutput($acCsrf)?>">
          <input type="hidden" name="player_id" value="<?=(int)$player['id']?>">
          <input aria-label="Award-Foto für <?=escapeOutput($player['name'])?>" type="file" name="award_portrait" accept="image/jpeg,image/png,image/webp" required>
          <button type="submit" class="btn btn-primary" name="save_award_portrait" value="1"><?=$player['token']?'Ersetzen':'Speichern'?></button>
        </form></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($portraits['pages']>1): ?>
  <nav aria-label="Spielerliste">
    <?php if ($portraits['page']>1): ?><a href="<?=escapeOutput($portraitUrl($portraits['page']-1))?>">Zurück</a><?php endif; ?>
    Seite <?=$portraits['page']?> von <?=$portraits['pages']?>
    <?php if ($portraits['page']<$portraits['pages']): ?><a href="<?=escapeOutput($portraitUrl($portraits['page']+1))?>">Weiter</a><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php else: ?><p>Für diese Filter wurden keine Spieler gefunden.</p><?php endif; ?>
<?php endif; ?>
</section>
