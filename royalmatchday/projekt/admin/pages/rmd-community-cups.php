<?php

if (empty($admin['r_admin']) || !empty($admin['r_demo'])) {
    echo createErrorMessage(getMessage('error_access_denied'), '', true);
    return;
}
if (!FootballWorldCommunityCups::ready($db)) {
    echo createErrorMessage('Das Turniermodul benötigt Migration 202612080001.', '', true);
    return;
}
$_SESSION['rmd_community_cups_admin_csrf'] ??= bin2hex(random_bytes(24));
$cupId = max(0,(int)($_GET['cup_id'] ?? 0));
$errorText = $successText = '';
if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && isset($_POST['cup_admin_op'])) {
    try {
        $csrf = $_POST['csrf'] ?? null;
        if (!is_string($csrf) || !hash_equals($_SESSION['rmd_community_cups_admin_csrf'],$csrf)) {
            throw new DomainException('Bitte öffne das Turnierformular erneut.');
        }
        $cupId = max(0,(int)($_POST['cup_id'] ?? 0));
        if ($_POST['cup_admin_op']==='remove') {
            FootballWorldCommunityCups::removeEntry($db,$cupId,(int)($_POST['entrant_id'] ?? 0));
            $successText = 'Teilnahme entfernt.';
        } elseif ($_POST['cup_admin_op']==='save') {
            $cupId = FootballWorldCommunityCups::save($db,$cupId,(int)($admin['id'] ?? 0),$_POST);
            $successText = 'Turnier gespeichert.';
        } else {
            throw new DomainException('Die Turnieraktion ist ungültig.');
        }
        $_SESSION['rmd_community_cups_admin_csrf'] = bin2hex(random_bytes(24));
    } catch (DomainException $error) {
        $errorText = $error->getMessage();
    } catch (Throwable $error) {
        error_log('Community Cups Admin: '.$error->getMessage());
        $errorText = 'Die Änderung konnte gerade nicht gespeichert werden.';
    }
}
$cupAdminEscape = static fn($value): string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$cupAdminPage = '?site=rmd-community-cups';
$cups = FootballWorldCommunityCups::list($db,0,true);
$editing = $cupId ? (RmdSpotlightService::query($db,'SELECT * FROM rmd_community_cup WHERE id=?',[$cupId])[0] ?? []) : [];
if ($cupId && !$editing) $cupId = 0;
$entries = $cupId ? FootballWorldCommunityCups::entries($db,$cupId) : [];
$states = ['draft'=>'Entwurf','published'=>'Veröffentlicht','cancelled'=>'Abgesagt'];
?>
<h2>RMD Community Cups</h2>
<p>Turniere, Anmeldefristen, Teilnehmer und Ergebnisse verwalten. Alle Termine sind in deutscher Ortszeit.</p>
<?php if ($errorText): ?><div class="alert alert-danger" role="alert"><?= $cupAdminEscape($errorText) ?></div><?php endif ?>
<?php if ($successText): ?><div class="alert alert-success" role="status"><?= $cupAdminEscape($successText) ?></div><?php endif ?>
<div class="row">
 <aside class="col-md-4">
  <p><a class="btn btn-default" href="<?= $cupAdminEscape($cupAdminPage) ?>">Neues Turnier</a></p>
  <div class="list-group">
   <?php foreach ($cups as $item): ?>
    <a class="list-group-item<?= (int)$item['id']===$cupId?' active':'' ?>" href="<?= $cupAdminEscape($cupAdminPage.'&cup_id='.$item['id']) ?>">
      <strong><?= $cupAdminEscape($item['title']) ?></strong><br>
      <?= $cupAdminEscape(FootballWorldCommunityCups::displayDate((int)$item['starts_at'])) ?> ·
      <?= (int)$item['entrants'] ?>/<?= (int)$item['capacity'] ?> · <?= $cupAdminEscape($states[$item['state']] ?? '') ?>
    </a>
   <?php endforeach ?>
  </div>
 </aside>
 <section class="col-md-8">
  <form method="post" action="<?= $cupAdminEscape($cupAdminPage) ?>">
   <input type="hidden" name="csrf" value="<?= $cupAdminEscape($_SESSION['rmd_community_cups_admin_csrf']) ?>">
   <input type="hidden" name="cup_id" value="<?= $cupId ?>">
   <input type="hidden" name="cup_admin_op" value="save">
   <div class="form-group"><label for="cup-title">Turniertitel</label>
    <input required maxlength="120" class="form-control" id="cup-title" name="title" value="<?= $cupAdminEscape($editing['title'] ?? '') ?>"></div>
   <div class="form-group"><label for="cup-rules">Turnierregeln und Ablauf</label>
    <textarea required maxlength="12000" class="form-control" id="cup-rules" name="rules" rows="5"><?= $cupAdminEscape($editing['rules'] ?? '') ?></textarea></div>
   <div class="row">
    <?php foreach (['registration_opens'=>'Anmeldestart','registration_closes'=>'Anmeldeschluss','starts_at'=>'Turnierbeginn'] as $name=>$label): ?>
     <div class="form-group col-md-4"><label for="cup-<?= $name ?>"><?= $label ?></label>
      <input required class="form-control" type="datetime-local" id="cup-<?= $name ?>" name="<?= $name ?>"
       value="<?= isset($editing[$name]) ? $cupAdminEscape(FootballWorldCommunityCups::displayDate((int)$editing[$name],'Y-m-d\TH:i')) : '' ?>"></div>
    <?php endforeach ?>
   </div>
   <div class="form-group"><label for="cup-capacity">Plätze</label>
    <input min="2" max="256" required class="form-control" type="number" id="cup-capacity" name="capacity" value="<?= (int)($editing['capacity'] ?? 16) ?>"></div>
   <div class="form-group"><label for="cup-state">Status</label>
    <select class="form-control" name="state" id="cup-state">
     <?php foreach ($states as $value=>$label): ?><option value="<?= $value ?>"<?= ($editing['state'] ?? 'draft')===$value?' selected':'' ?>><?= $label ?></option><?php endforeach ?>
    </select></div>
   <div class="form-group"><label for="cup-results">Ergebnisse</label>
    <textarea maxlength="12000" class="form-control" name="results" id="cup-results" rows="5"><?= $cupAdminEscape($editing['results'] ?? '') ?></textarea>
    <label><input type="checkbox" name="publish_result" value="1"<?= empty($editing['results_published_at'])?'':' checked' ?>> Ergebnisse veröffentlichen</label>
   </div>
   <button type="submit" class="btn btn-primary">Turnier speichern</button>
  </form>
  <?php if ($cupId): ?>
   <h3>Teilnehmer</h3>
   <?php if (!$entries): ?><p>Für dieses Turnier gibt es noch keine Anmeldungen.</p><?php else: ?>
   <table class="table table-striped"><thead><tr><th>Verein</th><th>Manager</th><th>Anmeldung</th><th>Aktion</th></tr></thead><tbody>
    <?php foreach ($entries as $entry): ?><tr>
     <td><?= $cupAdminEscape($entry['club_name'] ?? 'Verein #'.$entry['club_id']) ?></td>
     <td><?= $cupAdminEscape($entry['nick'] ?? 'Manager #'.$entry['user_id']) ?></td>
     <td><?= $cupAdminEscape(FootballWorldCommunityCups::displayDate((int)$entry['registered_at'])) ?></td>
     <td><form method="post" action="<?= $cupAdminEscape($cupAdminPage.'&cup_id='.$cupId) ?>">
      <input type="hidden" name="csrf" value="<?= $cupAdminEscape($_SESSION['rmd_community_cups_admin_csrf']) ?>">
      <input type="hidden" name="cup_id" value="<?= $cupId ?>">
      <input type="hidden" name="entrant_id" value="<?= (int)$entry['user_id'] ?>">
      <button class="btn btn-default btn-xs" name="cup_admin_op" value="remove">Teilnahme entfernen</button>
     </form></td>
    </tr><?php endforeach ?>
   </tbody></table>
   <?php endif ?>
  <?php endif ?>
 </section>
</div>

