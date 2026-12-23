<?php
$agAnchor='#tg-tab-attributes';
$agPage='?site=teamsgenerator';
$agAdmin=(int)($admin['id']??0);
$agCsrf=(string)($_SESSION['admincenter_csrf']??'');
$agId=(int)($_GET['ag_run']??0);
$agClub=(int)($_GET['ag_club']??0);
$agError='';
$agBatch=null;
$agClubs=[];
$agCounts=[];
$agProblems=[];
$agAllowed=!empty($admin['r_admin']) && empty($admin['r_demo']) && $agAdmin>0;
try {
    if (!$agAllowed) throw new DomainException('Der Attributgenerator benötigt Administratorrechte.');
    if (!AttributeGenerationRunService::ready($db)) {
        throw new DomainException('Im AdminCenter zuerst die Migration 202612090003 für den Attributgenerator anwenden.');
    }
    $agAction=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['ag_action']??''):'';
    if ($agAction!=='') {
        $token=$_POST['admincenter_csrf']??null;
        if ($agCsrf==='' || !is_string($token) || !hash_equals($agCsrf,$token)) {
            throw new DomainException('Die Formularbestätigung ist abgelaufen. Bitte die Seite neu laden.');
        }
        if ($agAction==='start') {
            if (($_POST['ag_confirm']??'')!=='1') throw new DomainException('Bitte die Neugenerierung bestätigen.');
            $agClub=(int)($_POST['ag_club']??0);
            $nonce=$_POST['ag_start']??null;
            if (!is_string($nonce) || !preg_match('/^[a-f0-9]{32}$/D',$nonce)) throw new DomainException('Bitte die Vereinsauswahl neu laden.');
            $started=$_SESSION['rmd_attribute_starts']??[];
            $agId=$started[$nonce]??AttributeGenerationRunService::startClub($db,$agClub,$agAdmin);
            $_SESSION['rmd_attribute_starts']=array_slice($started+[$nonce=>$agId],-12,null,true);
        } elseif (!$agId || !AttributeGenerationRunService::batch($db,$agId,$agAdmin)) {
            throw new DomainException('Dieser Generatorlauf ist nicht verfügbar.');
        } elseif ($agAction==='revert') {
            AttributeGenerationRunService::decide($db,$agId,$agAdmin,'revert',$_POST);
        } elseif ($agAction!=='continue') {
            throw new DomainException('Die ausgewählte Aktion ist ungültig.');
        }
        AttributeGenerationRunService::process($db,$agId);
    }
} catch (DomainException $error) {
    $agError=$error->getMessage();
} catch (Throwable $error) {
    error_log('RMD Attributgenerator · Lauf '.$agId.' · Verein '.$agClub.' · '.get_class($error).' '.$error->getCode().' · '.$error->getMessage());
    $agError=match((int)$error->getCode()) {
        1054,1146=>'Der Datenbank fehlen benötigte Tabellen oder Spalten. Bitte den Migrationsstatus im AdminCenter prüfen.',
        1205,1213=>'Ein anderer Datenbankvorgang hat diesen Abschnitt blockiert. Der gespeicherte Lauf kann fortgesetzt werden.',
        1406,1366=>'Die Datenbank konnte einen Spielerwert nicht speichern. Der Abschnitt wurde zurückgesetzt. Details stehen im Fehlerprotokoll.',
        default=>'Der aktuelle Abschnitt konnte nicht gespeichert werden. Der letzte gespeicherte Fortschritt ist verfügbar. Details stehen im Fehlerprotokoll.',
    };
}
try {
    if ($agAllowed && AttributeGenerationRunService::ready($db)) {
        if ($agId) {
            $agBatch=AttributeGenerationRunService::batch($db,$agId,$agAdmin);
        } elseif (!isset($_GET['ag_club'])) {
            $agBatch=AttributeGenerationRunService::recentClub($db,$agAdmin);
        }
        if ($agBatch) {
            $agPlan=PlayerDataEngineService::decode($agBatch['changes_json']);
            if (($agPlan['kind']??'')==='club_attributes') {
                $agId=(int)$agBatch['id'];
                $agClub=(int)$agPlan['club'];
                $agClubRow=RmdSpotlightService::query($db,'SELECT name,bild FROM verein WHERE id=?',[$agClub])[0]??null;
                $agCounts=AttributeGenerationRunService::overview($db,$agId);
                if (!in_array($agBatch['status'],['ag_club','ag_revert'],true)) $agProblems=AttributeGenerationRunService::problems($db,$agId);
            } else {
                $agBatch=null;
                $agError=$agError?:'Dieser ältere Lauf verwendet das frühere Verfahren. Starte für den Verein einen neuen Lauf.';
            }
        }
        if (!$agBatch) {
            $agClubs=array_column(AttributeGenerationRunService::clubs($db),null,'id');
            if ($agClub && !isset($agClubs[$agClub])) {
                $agClub=(int)(RmdSpotlightService::query($db,'SELECT parent_club_id FROM verein WHERE id=?',[$agClub])[0]['parent_club_id']??0);
            }
        }
    }
} catch (Throwable $error) {
    error_log('RMD Attributgenerator · Status · Lauf '.$agId.' · '.$error->getMessage());
    $agError=$agError?:'Die Kader oder der gespeicherte Lauf konnten nicht gelesen werden. Bitte den Migrationsstatus prüfen.';
}
$agRunUrl=$agPage.'&ag_run='.$agId.$agAnchor;
$agClubRow=$agClubRow??$agClubs[$agClub]??null;
$agStatus=$agBatch['status']??'';
$agRunning=in_array($agStatus,['ag_club','ag_revert'],true);
$agRestoring=in_array($agStatus,['ag_revert','ag_reverted'],true);
$agTotal=$agProcessed=$agSuccess=$agFailed=0;
$agCurrent='';
foreach (AttributeGenerationRunService::SQUADS as $scope=>$label) {
    $counts=$agCounts[$scope]??[];
    $agTotal+=array_sum($counts);
    $left=$counts[$agRestoring?'applied':'queued']??0;
    $agProcessed+=array_sum($counts)-$left;
    $agSuccess+=$counts[$agRestoring?'restored':'applied']??0;
    $agFailed+=($counts['conflict']??0)+($counts['undo_conflict']??0)+($counts['stale']??0);
    if ($left && $agCurrent==='') $agCurrent=$label;
}
$agPercent=$agTotal?(int)floor(100*$agProcessed/$agTotal):0;
?>
<section class="teamsgenerator-tab-panel ac-settings-card" data-teamsgenerator-panel="attributes" hidden>
  <div id="rmd-attribute-content" <?= $agBatch?'data-ag-url="'.acEsc($agRunUrl).'"':'' ?>>
    <h2>Spielerattribute generieren</h2>
    <?php if ($agError!==''): ?><p class="alert alert-warning" role="alert"><?= acEsc($agError) ?>
      <?php if ($agAllowed): ?> <a href="?site=database-migrations#rmd-migrations">Datenbankmigrationen</a><?php endif; ?></p><?php endif; ?>
    <?php if ($agBatch): ?>
      <div class="tg-source-card">
        <h3><?php if (!empty($agClubRow['bild'])): ?><img src="../uploads/club/<?= rawurlencode(basename($agClubRow['bild'])) ?>" alt="" width="42" height="42"><?php endif; ?>
            <?= acEsc($agClubRow['name']??('Verein #'.$agClub)) ?></h3>
        <div aria-live="polite">
          <p><strong><?= $agRunning?($agRestoring?'Wiederherstellung läuft':'Spielerattribute werden generiert'):($agRestoring?'Wiederherstellung beendet':'Generierung beendet') ?></strong> · <?= $agPercent ?> %</p>
          <progress aria-label="Fortschritt" value="<?= $agPercent ?>" max="100" style="width:100%;accent-color:var(--ac-red,#bd1638)"></progress>
          <p><?= $agProcessed ?> von <?= $agTotal ?> Spielern verarbeitet · <?= $agSuccess ?> erfolgreich · <?= $agFailed ?> mit Fehlern
            <?php if ($agCurrent!==''): ?> · <?= acEsc($agCurrent) ?><?php endif; ?></p>
        </div>
        <div class="tg-source-grid">
        <?php foreach (AttributeGenerationRunService::SQUADS as $scope=>$label):
            $counts=$agCounts[$scope]??[];$total=array_sum($counts); ?>
          <div class="tg-source-card"><strong><?= acEsc($label) ?></strong>
            <div><?= $total-($counts[$agRestoring?'applied':'queued']??0) ?> / <?= $total ?></div></div>
        <?php endforeach; ?>
        </div>
        <?php if ($agProblems): ?>
          <details <?= $agFailed<=3?'open':'' ?>><summary>Spieler mit Fehlern</summary><ul>
            <?php foreach ($agProblems as $problem): $details=PlayerDataEngineService::decode($problem['proposal']); ?>
              <li><?= acEsc((!empty($details['name'])?$details['name']:'Spieler #'.$problem['player_id']).' · '.($details['error']??'Konflikt')) ?></li>
            <?php endforeach; ?>
          </ul><?php if ($agFailed>20): ?><p>Die ersten 20 Fehler werden angezeigt.</p><?php endif; ?></details>
        <?php endif; ?>
        <?php if ($agRunning): ?>
          <form method="post" action="<?= acEsc($agRunUrl) ?>" data-ag-continue <?= $agError===''?'data-ag-auto':'' ?>>
            <input type="hidden" name="admincenter_csrf" value="<?= acEsc($agCsrf) ?>">
            <input type="hidden" name="ag_action" value="continue">
            <button type="submit" class="btn btn-primary">Fortsetzen</button>
          </form>
        <?php else: ?>
          <p><a href="<?= acEsc($agPage.'&ag_club='.$agClub.$agAnchor) ?>">Verein auswählen</a></p>
          <?php if (!$agRestoring && $agSuccess): ?>
            <details><summary>Wiederherstellungspunkt</summary>
              <form method="post" action="<?= acEsc($agRunUrl) ?>">
                <input type="hidden" name="admincenter_csrf" value="<?= acEsc($agCsrf) ?>">
                <label><input type="checkbox" name="ag_confirm" value="1" required> Frühere Attribute wiederherstellen</label>
                <button type="submit" class="btn btn-secondary" name="ag_action" value="revert">Wiederherstellen</button>
              </form>
            </details>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php elseif ($agClubs): ?>
      <form class="tg-source-card" method="post" action="<?= acEsc($agPage.$agAnchor) ?>" data-ag-start>
        <input type="hidden" name="admincenter_csrf" value="<?= acEsc($agCsrf) ?>">
        <input type="hidden" name="ag_action" value="start">
        <input type="hidden" name="ag_start" value="<?= bin2hex(random_bytes(16)) ?>">
        <label for="ag-club-select">Verein auswählen</label>
        <select name="ag_club" id="ag-club-select" class="form-select" required>
          <option value="">Bitte auswählen …</option>
          <?php foreach ($agClubs as $club):
              $logo=empty($club['bild'])?'':'../uploads/club/'.rawurlencode(basename($club['bild'])); ?>
            <option value="<?= (int)$club['id'] ?>" data-logo="<?= acEsc($logo) ?>"
              data-first="<?= (int)$club['first_count'] ?>" data-reserve="<?= (int)$club['reserve_count'] ?>" data-youth="<?= (int)$club['youth_count'] ?>"
              <?= $agClub===(int)$club['id']?'selected':'' ?>><?= acEsc(implode(' · ',array_filter([$club['name'],$club['land'],$club['league']]))) ?></option>
          <?php endforeach; ?>
        </select>
        <img data-ag-logo alt="" width="48" height="48" hidden>
        <div class="tg-source-grid" aria-live="polite">
          <?php foreach (AttributeGenerationRunService::SQUADS as $scope=>$label): ?>
            <div class="tg-source-card"><strong data-ag-count="<?= $scope ?>"><?= $agClubRow?(int)$agClubRow[$scope.'_count']:'–' ?></strong>
              <div><?= acEsc($label) ?></div></div>
          <?php endforeach; ?>
        </div>
        <p>Stärke und Potenzial bleiben erhalten. RMD legt automatisch einen Wiederherstellungspunkt an.</p>
        <label><input type="checkbox" name="ag_confirm" value="1" required> Attribute für alle Mannschaften des Vereins neu generieren</label>
        <button type="submit" class="btn btn-danger w-100">Attribute neu generieren</button>
      </form>
    <?php elseif ($agError===''): ?>
      <p>Es sind noch keine Vereine vorhanden.</p>
    <?php endif; ?>
  </div>
</section>
<script defer src="js/teamsgenerator-attributes.js?v=1"></script>
