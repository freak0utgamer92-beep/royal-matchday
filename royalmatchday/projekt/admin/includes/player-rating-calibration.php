<?php
if (!CompetitionStrengthService::ratingReferencesReady($db)) {
    echo '<h2>PlayerRating &amp; League Quality Index</h2><p><a href="?site=database-migrations#rmd-migrations">Datenbankmigration 202612110002 einrichten</a></p>';
    return;
}
$ratingRefs=CompetitionStrengthService::realCompetitions($db);
$ratingClubs=RmdSpotlightService::query($db,"SELECT id,name FROM verein WHERE COALESCE(parent_club_id,0)=0
    AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0 ORDER BY name,id");
$ratingPreview=null;
$ratingError='';
$playerQuery=is_string($_GET['rating_q']??null)?mb_substr(trim($_GET['rating_q']),0,80):'';
$playerNeedsReview=($_GET['rating_review']??'')==='1';
$ratingFormat=static fn($value)=>PlayerRatingService::format($value===null?null:(float)$value);
$ratingInternal=static fn($value)=>$value===null?'–':number_format((float)$value,4,',','');
if ($clubId>0) {
    try {
        $ratingPreview=CompetitionStrengthService::rateClub($db,$clubId);
    } catch (DomainException $error) {
        $ratingError=$error->getMessage();
    }
}
?>
<h2>PlayerRating &amp; League Quality Index</h2>
<p>Bewertungsvorschau · Referenzsaison 2026/27 · Modell <?=acEsc(CompetitionStrengthService::RATING_MODEL)?></p>
<form method="get" class="form-inline">
  <input type="hidden" name="site" value="player-data-engine">
  <input type="hidden" name="view" value="rating">
  <label for="rating-club">Profiverein</label>
  <select id="rating-club" name="club" class="form-control" required>
    <option value="">Bitte auswählen</option>
    <?php foreach ($ratingClubs as $team): ?>
    <option value="<?=(int)$team['id']?>" <?=((int)$team['id']===$clubId)?'selected':''?>><?=acEsc($team['name'])?></option>
    <?php endforeach; ?>
  </select>
  <label for="rating-search">Spieler oder Position</label>
  <input id="rating-search" type="search" class="form-control" name="rating_q" maxlength="80" value="<?=acEsc($playerQuery)?>">
  <label><input type="checkbox" name="rating_review" value="1" <?=$playerNeedsReview?'checked':''?>> Mit Datenlücken</label>
  <button class="btn btn-primary" type="submit">Vorschau berechnen</button>
</form>
<?php if ($ratingError): ?><p role="alert" class="alert alert-warning"><?=acEsc($ratingError)?></p><?php endif; ?>
<?php if ($ratingPreview):
    $reference=$ratingPreview['reference'];
    $after=$ratingPreview['after'];
?>
<h3><?=acEsc($ratingPreview['club']['name'])?></h3>
<p>Reale Liga <?=acEsc($reference['name']??$ratingPreview['reference_status']['reason']??'Nicht belegt')?> · RMD-Liga <?=acEsc($ratingPreview['club']['rmd_league']??'–')?> ·
  <?= (int)($ratingPreview['sample']['fm_count']??0) ?> geprüfte FMInside-Werte im Ligavergleich</p>
<?php if ($ratingPreview['reference_status']['status']==='pending_lqi'): ?>
    <p><a href="<?=acEsc($ratingPreview['reference_status']['current']['membership_source'])?>" rel="noopener noreferrer">Realen Saisonbeleg ansehen</a></p>
<?php endif; ?>
<?php if ($ratingPreview['reference_status']['status']==='conflict'): $conflict=$ratingPreview['reference_status']; ?>
<p class="alert alert-warning">Widersprüchliche Belege ·
    <?php if (!empty($conflict['current']['membership_source'])): ?>
        <a href="<?=acEsc($conflict['current']['membership_source'])?>" rel="noopener noreferrer"><?=acEsc($conflict['current']['name']??$conflict['current']['membership_key'])?></a> /
    <?php endif; ?>
    <a href="<?=acEsc($conflict['proposed']['source_url'])?>" rel="noopener noreferrer"><?=acEsc($conflict['proposed']['competition_key'])?></a>
</p>
<?php endif; ?>
<?php
    $squadComparison=$ratingPreview+['extremes'=>CompetitionStrengthService::ratingExtremes($ratingPreview['players'])];
    require __DIR__.'/player-rating-squad-comparison.php';
?>
<p>Startelf <?=acEsc($ratingFormat($after['lineup']))?> · Ersatzbank <?=acEsc($ratingFormat($after['bench']))?>
  (<?=(int)$after['coverage']?>/7) · <?=acEsc($after['formation']??'Startelf unvollständig')?></p>
<?php if ($canWrite): ?>
<form method="post" action="<?=acEsc($base.'&view=rating&club='.$clubId)?>">
  <?php $form('rating-preview'); ?>
  <input type="hidden" name="club_id" value="<?=$clubId?>">
<?php endif; ?>
<div class="table-responsive"><table class="table">
  <thead><tr><?php if ($canWrite): ?><th>Auswahl</th><?php endif; ?><th>Spieler</th><th>Position</th><th>Aktuell</th><th>Attributstärke</th><th>RMD-Ziel</th><th>Neue Basis</th><th>Differenz</th><th>FMInside</th>
    <th>Kalibriert</th><th>Marktwert</th><th>Leistung</th><th>Potenzial RMD bisher / neu</th><th>Datenqualität</th></tr></thead>
  <tbody>
  <?php
  $visible=array_filter($ratingPreview['players'],static fn($row)=>
      (!$playerNeedsReview || $row['flags']) && ($playerQuery==='' || mb_stripos($row['name'].' '.($row['full_name']??'').' '.$row['position'],$playerQuery)!==false));
  if (!$visible): ?><tr><td colspan="<?=$canWrite?14:13?>">Keine Spieler für diesen Filter.</td></tr><?php endif; ?>
  <?php foreach ($visible as $row): ?>
  <tr><?php if ($canWrite): ?><td><input type="checkbox" name="rating_players[]" value="<?=(int)$row['id']?>" aria-label="<?=acEsc($row['name'].' auswählen')?>"></td><?php endif; ?><th scope="row"><?=acEsc($row['name'])?><?php if (!empty($row['full_name']) && $row['full_name']!==$row['name']): ?><br><small><?=acEsc($row['full_name'])?></small><?php endif; ?></th><td><?=acEsc($row['position'])?></td>
    <?php foreach (['old','attribute_score','strength','actual','delta','fm_original','fm_calibrated','market','performance'] as $column): ?>
    <td class="<?=$column==='delta'?($row['delta']>0?'text-success':($row['delta']<0?'text-danger':'')):''?>"><?=acEsc($column==='delta'?PlayerRatingService::formatChange($row[$column]):$ratingFormat($row[$column]))?></td>
    <?php endforeach; ?>
    <td><?=acEsc($ratingFormat($row['old_potential']?:null))?> / <?=acEsc($ratingFormat($row['new_potential']?:null))?></td>
    <td><?=acEsc($row['status'].' · '.$row['source'])?><br><small><?=acEsc(implode(' · ',array_filter([$row['review'],...$row['flags']])))?></small></td>
  </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php if ($canWrite): ?>
  <?php if (PlayerDataEngineService::ready($db)):
      $otherPlayers=array_filter(FMInsideClubWorkflow::existingTargets($db,$clubId),
          static fn($candidate)=>$candidate['scope']==='youthplayer' || (int)$candidate['row']['verein_id']!==$clubId);
      if ($otherPlayers): ?>
      <label>Einzelne Reserve- und Jugendspieler
        <select class="form-control" name="rating_players[]" multiple size="5">
          <?php foreach ($otherPlayers as $candidate): ?>
            <option value="<?=acEsc($candidate['scope'].':'.$candidate['id'])?>"><?=acEsc($candidate['name'].' · '.$candidate['row']['club_name'])?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
  <?php endif; ?>
  <p><label><input type="checkbox" name="rating_allow_book_value" value="1"> Für diese Vorschau vorhandene Bestandsmarktwerte freigeben, falls ein datierter Transfermarkt-Beleg fehlt.</label></p>
  <p><label><input type="checkbox" name="rating_reset_initial" value="1"> Einmalige Neufestlegung für die Testphase vorbereiten</label></p>
  <button class="btn btn-primary" name="rating_selection" value="all">Profikader prüfen</button>
  <button class="btn btn-default" name="rating_selection" value="family">Gesamten Verein prüfen</button>
  <button class="btn btn-default" name="rating_selection" value="reserve">Reserve prüfen</button>
  <button class="btn btn-default" name="rating_selection" value="youth">Jugend prüfen</button>
  <button class="btn btn-default" name="rating_selection" value="selected">Ausgewählte Spieler prüfen</button>
  <button class="btn btn-default" name="rating_selection" value="fallback">Ersatzbewertungen prüfen</button>
</form>
<?php endif; ?>
<?php endif; ?>
<?php if ($canWrite):
    $ratingLeagues=RmdSpotlightService::query($db,"SELECT id,name,land FROM liga ORDER BY land,name,id");
    $ratingCountries=array_unique(array_filter(array_column($ratingLeagues,'land')));
?>
<details class="ac-settings-card">
  <summary>Globale Bestandsprüfung und Gruppenvorschau</summary>
  <form method="post" action="<?=acEsc($base.'&view=rating')?>">
    <?php $form('rating-group'); ?>
    <label>Umfang <select class="form-control" name="rating_scope">
      <option value="all">Alle vorhandenen Profivereine</option><option value="clubs">Ausgewählte Vereine</option><option value="league">RMD-Liga</option>
      <option value="country">Nation der RMD-Liga</option>
    </select></label>
    <label>Vereine <select class="form-control" name="rating_clubs[]" multiple size="6">
      <?php foreach ($ratingClubs as $team): ?><option value="<?=(int)$team['id']?>"><?=acEsc($team['name'])?></option><?php endforeach; ?>
    </select></label>
    <label>Liga <select class="form-control" name="rating_league"><option value="">Bitte auswählen</option>
      <?php foreach ($ratingLeagues as $league): ?><option value="<?=(int)$league['id']?>"><?=acEsc($league['name'].' · '.$league['land'])?></option><?php endforeach; ?>
    </select></label>
    <label>Nation <select class="form-control" name="rating_country"><option value="">Bitte auswählen</option>
      <?php foreach ($ratingCountries as $country): ?><option><?=acEsc($country)?></option><?php endforeach; ?>
    </select></label>
    <fieldset><legend>Kaderbereiche</legend>
    <?php foreach (['first'=>'Profis','reserve'=>'Reserve','youth'=>'U19 / Jugend'] as $squadKey=>$squadLabel): ?>
        <label><input type="checkbox" name="rating_squads[]" value="<?=acEsc($squadKey)?>" checked> <?=acEsc($squadLabel)?></label>
    <?php endforeach; ?>
    </fieldset>
    <p><label><input type="checkbox" name="rating_allow_book_value" value="1"> Für diesen Gruppenlauf vorhandene Bestandsmarktwerte freigeben, falls ein datierter Transfermarkt-Beleg fehlt.</label></p>
    <p><label><input type="checkbox" name="rating_reset_initial" value="1"> Einmalige Neufestlegung für die Testphase vorbereiten</label></p>
    <p>Die Neufestlegung kann bisherige Basiswerte auch bei Entwicklungsmarkierungen ersetzen. Sie benötigt nach der Vorschau eine eigene Freigabe.</p>
    <button class="btn btn-default" name="rating_run" value="audit" type="submit">Nur Bestandsprüfung starten</button>
    <button class="btn btn-primary" type="submit">Gruppenvorschau starten</button>
  </form>
</details>
<?php endif; ?>
<h3>Reale Wettbewerbe</h3>
<?php if ($canWrite): ?>
    <details class="ac-settings-card">
        <summary>Reale Liga für einen Profiverein belegen</summary>
        <?php if (!CompetitionStrengthService::conflictTrackingReady($db)): ?>
            <p><a href="?site=database-migrations#rmd-migrations">Migration 202612110008 einrichten</a></p>
        <?php else: ?>
        <form method="post" action="<?=acEsc($base.'&view=rating&club='.$clubId)?>">
            <?php $form('rating-assignment'); ?>
            <label>Profiverein <select name="club_id" class="form-control" required>
                <option value="">Bitte auswählen</option>
                <?php foreach ($ratingClubs as $team): ?>
                <option value="<?=(int)$team['id']?>" <?=(int)$team['id']===$clubId?'selected':''?>><?=acEsc($team['name'])?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Realer Wettbewerb <select name="competition" class="form-control" required>
                <option value="">Bitte auswählen</option>
                <?php foreach ($ratingRefs as $item): ?>
                <option value="<?=acEsc($item['competition_key'])?>"><?=acEsc($item['country'].' · '.$item['name'])?></option>
                <?php endforeach; ?>
            </select></label>
            <label>HTTPS-Saisonbeleg für den Verein <input type="url" name="evidence_url" class="form-control" maxlength="255" required></label>
            <p><label><input type="checkbox" name="resolve_conflict" value="1"> Offenen Widerspruch mit diesem geprüften Beleg auflösen</label></p>
            <button type="submit" class="btn btn-primary">Vereinsbeleg speichern</button>
        </form>
        <?php endif; ?>
    </details>
    <details class="ac-settings-card">
        <summary>Realen Wettbewerb für 2026/27 ergänzen</summary>
        <form method="post" action="<?=acEsc($base.'&view=rating&club='.$clubId)?>">
            <?php $form('rating-competition'); ?>
            <label>Wettbewerbsname <input name="competition_name" class="form-control" maxlength="120" required></label>
            <label>Wettbewerbsschlüssel <input name="competition" class="form-control" maxlength="24" required></label>
            <label>Landeskürzel <input name="country" class="form-control" maxlength="6" placeholder="DE, GB-ENG, GB-SCT" required></label>
            <label>Reale Ligastufe <input name="tier" type="number" class="form-control" min="1" max="255" required></label>
            <label>LQI <input name="lqi" type="number" class="form-control" min="1" max="100" step="0.01" required></label>
            <label>Untergrenze der Ligareferenz <input name="rating_low" type="number" class="form-control" min="1" max="100" step="0.1" required></label>
            <label>Obergrenze der Ligareferenz <input name="rating_high" type="number" class="form-control" min="1" max="100" step="0.1" required></label>
            <label>HTTPS-Saisonquelle <input name="evidence_url" type="url" class="form-control" maxlength="255" required></label>
            <button type="submit" class="btn btn-primary">Wettbewerb speichern</button>
        </form>
    </details>
<?php endif; ?>
<div class="table-responsive"><table class="table">
  <thead><tr><th>Niveau</th><th>Wettbewerb</th><th>Zielbereich</th><th>Erste Mannschaften 2026/27</th><th>Quellenreferenz</th><th>LQI · Version</th></tr></thead>
  <tbody>
  <?php foreach ($ratingRefs as $item): ?>
  <tr><td><?=acEsc($item['country'])?> · <?=(int)$item['tier']?></td><th scope="row"><?=acEsc($item['name'])?></th>
    <td><?=acEsc($ratingFormat($item['rating_low']))?>–<?=acEsc($ratingFormat($item['rating_high']))?></td>
    <td><?=(int)$item['memberships']?></td>
    <td><a href="<?=acEsc($item['source_url'])?>" rel="noopener noreferrer"><?=acEsc($item['competition_key'])?></a></td>
    <td>
    <?php if ($canWrite && $item['competition_key']!=='GB1'): ?>
    <form method="post" class="form-inline" action="<?=acEsc($base.'&view=rating&club='.$clubId)?>">
      <?php $form('rating-lqi'); ?>
      <input type="hidden" name="competition" value="<?=acEsc($item['competition_key'])?>">
      <input type="hidden" name="version" value="<?=(int)$item['version']?>">
      <input class="form-control input-sm" name="lqi" type="number" step="0.01" min="1" max="100"
             aria-label="<?=acEsc('LQI '.$item['name'])?>" value="<?=acEsc($item['lqi'])?>" required>
      <button class="btn btn-default btn-sm" type="submit">Version speichern</button>
      <small>v<?=(int)$item['version']?></small>
    </form>
    <?php else: ?>
      <?=acEsc($item['lqi'])?> · v<?=(int)$item['version']?>
    <?php endif; ?>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table></div>

<details>
  <summary>Startkoeffizienten je Ligastufe</summary>
  <div class="table-responsive"><table class="table">
    <thead><tr><th>Nation</th><th>1. Liga</th><th>2. Liga</th><th>3. Liga</th><th>4. Liga</th><th>5. Liga</th></tr></thead>
    <tbody>
    <?php foreach (CompetitionStrengthService::initialLqi() as $country=>$coefficients): ?>
    <tr><th scope="row"><?=acEsc($country)?></th>
      <?php foreach ($coefficients as $coefficient): ?><td><?=(int)$coefficient?> %</td><?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</details>
