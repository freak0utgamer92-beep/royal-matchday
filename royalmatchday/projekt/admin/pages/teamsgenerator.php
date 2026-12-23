<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

$mainTitle = getMessage("teamsgenerator_navlabel");

require_once(dirname(__FILE__) . '/../../classes/services/PlayerStrengthReportService.class.php');
$teamsGeneratorWebsoccer = (isset($website) && $website instanceof WebSoccer) ? $website : WebSoccer::getInstance();

$teamsGeneratorRequestedTab = isset($_REQUEST['teamsgenerator_tab']) ? trim((string) $_REQUEST['teamsgenerator_tab']) : '';
$page = array();
if (isset($adminpage) && isset($adminpage[$site])) {
	$page = json_decode($adminpage[$site], true);
}
if (!is_array($page)) {
	$page = array();
}
$permRole = isset($page['permissionrole']) ? $page['permissionrole'] : '';
if (!$admin["r_admin"] && !$admin["r_demo"] && (!strlen($permRole) || empty($admin[$permRole]))) {
	throw new Exception(getMessage("error_access_denied"));
}
if ($teamsGeneratorRequestedTab==='testworld' && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
    echo '<p><a href="?site=teamsgenerator">← Zurück zu Vereine generieren</a></p>';
    require __DIR__.'/../includes/testworld-generator.php';
    return;
}

if (($_SERVER['HTTP_X_RMD_ATTRIBUTE_PROGRESS']??'')==='1' && ($_POST['ag_action']??'')==='continue') {
    include __DIR__.'/../includes/teamsgenerator-attributes.php';
    return;
}

if (!empty($_POST['player_strength_report_action'])) {
  try {
    $reportAction = (string) $_POST['player_strength_report_action'];
    if ($reportAction === 'resolve_all') {
      $resolvedCount = PlayerStrengthReportService::resolveAllOpenReports($db);
      $notifiedCount = PlayerStrengthReportService::notifyResolvedReports($teamsGeneratorWebsoccer, $db);
      echo createSuccessMessage('Stärkemeldungen erledigt', $resolvedCount . ' Meldung(en) wurden als erledigt markiert. ' . $notifiedCount . ' Manager-Benachrichtigung(en) wurden versendet.', true);
    } elseif ($reportAction === 'resolve') {
      PlayerStrengthReportService::resolveReport($db, (int) ($_POST['player_strength_report_id'] ?? 0));
      $notifiedCount = PlayerStrengthReportService::notifyResolvedReports($teamsGeneratorWebsoccer, $db);
      echo createSuccessMessage('Stärkemeldung erledigt', 'Die Meldung wurde als erledigt markiert. ' . $notifiedCount . ' Manager-Benachrichtigung(en) wurden versendet.', true);
    }
    $teamsGeneratorRequestedTab = 'maintenance';
  } catch (Throwable $e) {
    echo createErrorMessage('Stärkemeldung', escapeOutput($e->getMessage()), true);
    $teamsGeneratorRequestedTab = 'maintenance';
  }
}

// Einmaliger Nachversand für Meldungen, die bereits vor der Einführung der
// Rückmeldung erledigt wurden. Das Zeitstempel-Feld verhindert Doppelversand.
try {
  $retroactiveStrengthReportNotifications = PlayerStrengthReportService::notifyResolvedReports($teamsGeneratorWebsoccer, $db);
  if ($retroactiveStrengthReportNotifications > 0) {
    echo createSuccessMessage('Stärkemeldungen nachträglich informiert', $retroactiveStrengthReportNotifications . ' Manager-Benachrichtigung(en) wurden nachträglich versendet.', true);
  }
} catch (Throwable $e) {
  // Die Admin-Seite bleibt verfügbar, falls eine sehr alte Installation die
  // neue Zustellspalte noch nicht anlegen darf.
}


if (!function_exists('teamsgenerator_tm_flush_output')) {
  function teamsgenerator_tm_flush_output($withPadding = false) {
    if ($withPadding) {
      echo "\n<!-- " . str_repeat('tm-import-progress ', 512) . " -->\n";
    }
    if (function_exists('ob_flush')) {
      @ob_flush();
    }
    if (function_exists('flush')) {
      @flush();
    }
  }
}

if (!function_exists('teamsgenerator_tm_prepare_live_output')) {
  function teamsgenerator_tm_prepare_live_output($message) {
    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    if (function_exists('apache_setenv')) {
      @apache_setenv('no-gzip', '1');
    }
    if (!headers_sent()) {
      @header('X-Accel-Buffering: no');
      @header('Cache-Control: no-cache, no-store, must-revalidate');
      @header('Pragma: no-cache');
    }
    echo '<div id="tm-import-live-status" class="alert alert-info" style="margin:10px 0;padding:12px 14px;"><strong>' . htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8') . '</strong><br><small>Bitte warten, der Browser aktualisiert diese Seite automatisch sobald der Import fertig ist.</small></div>';
    echo '<script>(function(){var el=document.getElementById("tm-import-live-status");if(el){el.scrollIntoView({block:"center"});}}());</script>';
    teamsgenerator_tm_flush_output(true);
  }
}

if (!function_exists('teamsgenerator_tm_finish_live_output')) {
  function teamsgenerator_tm_finish_live_output($ok, $message) {
    $cls = $ok ? 'alert-success' : 'alert-danger';
    $prefix = $ok ? '[OK] ' : '[FEHLER] ';
    echo '<script>(function(){var el=document.getElementById("tm-import-live-status");if(el){el.className="alert ' . $cls . '";el.innerHTML="<strong>' . htmlspecialchars($prefix . (string) $message, ENT_QUOTES, 'UTF-8') . '</strong>";el.scrollIntoView({block:"center"});}}());</script>';
    teamsgenerator_tm_flush_output(true);
  }
}

if ($_SERVER['REQUEST_METHOD']==='POST' && !$_POST && !$_FILES
    && str_starts_with($_SERVER['CONTENT_TYPE']??'', 'multipart/form-data')) {
    $limit=ini_parse_quantity((string)ini_get('post_max_size'));
    if ($limit>0 && (int)($_SERVER['CONTENT_LENGTH']??0)>$limit) {
        echo createErrorMessage('Import zu groß','Die Anfrage überschreitet das PHP-Limit von '.escapeOutput(ini_get('post_max_size')).'.',true);
    }
}

// POST hat Vorrang (z. B. wenn $_REQUEST['show'] durch andere Konfiguration überschrieben wird)
if (isset($_POST['show']) && strlen((string) $_POST['show'])) {
	$show = $_POST['show'];
}

echo "<h1>$mainTitle</h1>";

if (!$show) {

  ?>

  <?php
  $tmSubPrefillClubId = 0;
  $tmJumpTarget = '';
  $tmHasSpielerStatus = false;
  $tmHasYouthStatus = false;
  $tmHasNoReserveFlag = false;
  $tmHasNoU19Flag = false;
  $c1 = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'status'");
  if ($c1 && $c1->num_rows > 0) { $tmHasSpielerStatus = true; }
  if ($c1) { $c1->free(); }
  $c2 = @$db->connection->query("SHOW COLUMNS FROM `youthplayer` LIKE 'status'");
  if ($c2 && $c2->num_rows > 0) { $tmHasYouthStatus = true; }
  if ($c2) { $c2->free(); }
  $c3 = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'no_reserve_expected'");
  if ($c3 && $c3->num_rows > 0) { $tmHasNoReserveFlag = true; }
  if ($c3) { $c3->free(); }
  $c4 = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'no_u19_expected'");
  if ($c4 && $c4->num_rows > 0) { $tmHasNoU19Flag = true; }
  if ($c4) { $c4->free(); }
  if (isset($_POST['tm_sub_club_id'])) {
    $tmSubPrefillClubId = (int) $_POST['tm_sub_club_id'];
  } elseif (isset($_GET['tm_sub_club_id'])) {
    $tmSubPrefillClubId = (int) $_GET['tm_sub_club_id'];
  }
  if (isset($_GET['jump'])) {
    $tmJumpTarget = trim((string) $_GET['jump']);
  } elseif ($tmSubPrefillClubId > 0) {
    // Fallback: whenever a club is preselected via GET, jump to subimport block.
    $tmJumpTarget = 'tm-subimport';
  }
  ?>

  <p>Vereine und Kader importieren oder vorhandene Mannschaften mit FMInside-Daten ergänzen.</p>

  <style>
    .teamsgenerator-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 22px; padding:10px; border:1px solid var(--ac-border); border-radius:8px; background:var(--ac-card); }
    .teamsgenerator-tabs button { border:1px solid var(--ac-border); border-radius:5px; background:var(--ac-card); color:var(--ac-muted); padding:9px 14px; font-weight:600; cursor:pointer; }
    .teamsgenerator-tabs button[aria-selected="true"] { background:var(--ac-red); border-color:var(--ac-red); color:#fff; }
    .teamsgenerator-tabs button:hover { background:var(--ac-card); }
    .teamsgenerator-tab-panel[hidden] { display:none !important; }
    .tg-source-card { min-width:0; margin:.8rem 0; padding:1rem; background:var(--ac-card,#fff); border:1px solid var(--ac-border,#cbd6e6); border-radius:12px; }
    .tg-source-card :is(h2,h3,legend) { color:var(--ac-text,#0b1730); }
    .tg-source-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr)); gap:.8rem; }
    .tg-source-grid .tg-source-card { margin:0; }
    .tg-source-card :is(label,summary) { font-weight:600; }
    .tg-source-card label:not(.tg-check) { display:block; margin:.45rem 0; }
    .tg-source-card details,.tg-extra { margin:.6rem 0; }
    .tg-source-card summary,.tg-extra summary { cursor:pointer; padding:.45rem 0; }
    .tg-check { display:block; margin:.45rem 0; }
    .tg-options { margin-top:.8rem; display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr)); gap:0 .8rem; }
    @media (max-width: 640px) {
      .teamsgenerator-tabs { gap:6px; }
      .teamsgenerator-tabs button { flex:1 1 calc(50% - 6px); padding:8px 7px; font-size:13px; }
    }
  </style>
  <nav class="teamsgenerator-tabs" aria-label="Bereiche Vereine generieren" role="tablist">
    <button type="button" data-teamsgenerator-tab="import" role="tab" aria-selected="true">Vereinsimport</button>
    <?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])): ?>
      <button type="button" data-teamsgenerator-tab="testworld" role="tab" aria-selected="false">Testwelt generieren</button>
    <?php endif ?>
    <button type="button" data-teamsgenerator-tab="transfermarkt" role="tab" aria-selected="false">Transfermarkt-Nachimporte</button>
    <button type="button" data-teamsgenerator-tab="fminside" role="tab" aria-selected="false">FMInside-Nachimporte</button>
    <button type="button" data-teamsgenerator-tab="attributes" role="tab" aria-selected="false">Attributgenerator</button>
    <button type="button" data-teamsgenerator-tab="strength" role="tab" aria-selected="false">Stärkenbalancing</button>
    <button type="button" data-teamsgenerator-tab="maintenance" role="tab" aria-selected="false">FM-Editor &amp; Stärkemeldungen</button>
    <button type="button" data-teamsgenerator-tab="tools" role="tab" aria-selected="false">Werkzeuge</button>
  </nav>

  <?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])): ?>
    <div class="teamsgenerator-tab-panel" data-teamsgenerator-panel="testworld" hidden>
      <?php require __DIR__.'/../includes/testworld-generator.php'; ?>
    </div>
  <?php endif ?>

  <fieldset id="tm-subimport" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="import">
    <legend class="float-none w-auto px-2">Vereinsimport – Transfermarkt &amp; FMInside</legend>
    <p>Vereins- und Kaderdaten von Transfermarkt.de abrufen. Bei eindeutiger Zuordnung liefert FMInside die sportlichen Ausgangswerte.</p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" enctype="multipart/form-data" class="form-horizontal">
      <input type="hidden" name="show" value="tmimport">
      <input type="hidden" name="admincenter_csrf" value="<?= escapeOutput($_SESSION['admincenter_csrf']) ?>">
      <input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">

      <section class="tg-source-card">
      <h3>Transfermarkt · Vereins- und Kaderdaten</h3>
      <div class="mb-3">
        <label class="form-label" for="tm_url">Transfermarkt.de-Vereinslink</label>
        <input type="url" class="form-control" name="tm_url" id="tm_url" required
               placeholder="https://www.transfermarkt.de/…/startseite/verein/…"
               value="<?= isset($_POST['tm_url']) ? htmlspecialchars((string) $_POST['tm_url'], ENT_QUOTES, 'UTF-8') : '' ?>">
      </div>

      <div class="mb-3">
        <label class="form-label" for="tm_source_dump">Transfermarkt-Fallback-Quelltext (optional)</label>
        <textarea class="form-control" name="tm_source_dump" id="tm_source_dump" rows="6"
                  placeholder="Nur falls der Live-Abruf blockiert ist: vollständigen Quelltext der angegebenen Vereinsseite einfügen."><?= isset($_POST['tm_source_dump']) ? htmlspecialchars((string) $_POST['tm_source_dump'], ENT_QUOTES, 'UTF-8') : '' ?></textarea>
        <small class="form-text text-muted">Die normale Startseite ist zulässig und wird auch zur automatischen Erkennung der Jugendquelle verwendet. Eine .../plus/1-Seite liefert zusätzlich exakte Werte für Größe und Fuß.</small>
      </div>
      <fieldset class="border rounded p-3 mb-3">
        <legend class="float-none w-auto px-2">Jugendquelle für RMD U19</legend>
        <?php $tmPreferences=$_SESSION['teamsgenerator_import_preferences']??[]; ?>
        <p>RMD sucht in der Reihenfolge U19, U18, U20 oder Primavera, U17 und weitere geeignete Nachwuchskader.</p>
        <label for="tm_u19_url">Transfermarkt-Jugendlink (optional)</label>
        <input class="form-control mb-2" type="url" name="tm_u19_url" id="tm_u19_url">
        <details><summary>Quelltext der Jugendmannschaft</summary>
          <label for="tm_source_dump_u19">Transfermarkt-Seitenquelltext Jugend</label>
          <textarea class="form-control mb-3" name="tm_source_dump_u19" id="tm_source_dump_u19" rows="4"></textarea>
        </details>
        <label for="tm_additional_youth_urls">Weitere Jugendlinks (optional, ein Link je Zeile)</label>
        <textarea class="form-control" name="tm_additional_youth_urls" id="tm_additional_youth_urls" rows="3"></textarea>
      </fieldset>

      </section>
      <?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])):
          $fmLayout='new';$fmStored=[];include __DIR__.'/../includes/teamsgenerator-fminside-fields.php'; ?>
      <section class="tg-source-card">
        <h3>Automatische Spielerattribute</h3>
        <p>RMD erstellt individuelle Attribute für neu importierte Profis und Jugendspieler aus ihrer Stärke, Position und ihrem Alter.</p>
      </section>
      <details class="tg-source-card">
        <summary>Sofascore · ergänzende Leistungsdaten (optional)</summary>
        <label>Sofascore-Vereinslink<input type="url" class="form-control" name="sofa_reference_url" maxlength="255"></label>
        <label>Freigegebener Sofascore-Seitenquelltext<textarea class="form-control" name="sofa_reference_html" rows="4"></textarea></label>
        <p>Die Leistungsdaten werden als Referenz gespeichert. Sportliche FMInside-Ausgangswerte bleiben geschützt.</p>
      </details>
      <?php endif; ?>

      <?php
      // TM importer: show only pro leagues in target dropdown (no reserve leagues).
      $tmLeagueSelected = isset($_POST['tm_league']) ? (int) $_POST['tm_league'] : 0;
      echo '<div class="control-group">';
      echo '<label class="control-label" for="tm_league"><strong>' . escapeOutput(getMessage('transfermarkt_import_label_tm_league')) . '</strong></label>';
      echo '<div class="controls">';
      echo '<select required class="form-select" id="tm_league" name="tm_league">';
      echo '<option value="">' . escapeOutput(getMessage('manage_select_placeholder')) . '</option>';
      $tmLeagueRes = $db->querySelect('id,land,name', 'liga', '(is_reserve IS NULL OR is_reserve = 0) ORDER BY land ASC, name ASC', array(), 2000);
      while ($tmLeague = $tmLeagueRes->fetch_array()) {
        $lid = (int) ($tmLeague['id'] ?? 0);
        $label = trim((string) ($tmLeague['land'] ?? '')) . ' - ' . trim((string) ($tmLeague['name'] ?? ''));
        echo '<option value="' . $lid . '"' . ($tmLeagueSelected === $lid ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
      }
      $tmLeagueRes->free();
      echo '</select>';
      echo '</div>';
      echo '</div>';

      $tmBudgetValue = RmdClubInitialization::budget();
      $tmDownloadPortraitsChecked = $tmPreferences['tm_download_portraits']??true;
      $tmRemoveWhiteBgChecked = $tmPreferences['tm_remove_white_bg']??true;
      ?>

      <div class="mb-2">
        <label class="control-label" for="tm_budget"><strong><?= getMessage('transfermarkt_import_label_tm_budget') ?></strong></label>
        <div class="controls">
          <input type="number" class="form-control" id="tm_budget" name="tm_budget" value="<?= (int) $tmBudgetValue ?>" readonly> 
        </div>
      </div>

      <div class="mb-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="tm_download_portraits" name="tm_download_portraits" value="1"<?= $tmDownloadPortraitsChecked ? ' checked' : '' ?>>
          <label class="form-check-label" for="tm_download_portraits">
            <?= escapeOutput(getMessage('transfermarkt_import_label_tm_download_portraits')) ?>
          </label>
        </div>
      </div>

      <div class="mb-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="tm_remove_white_bg" name="tm_remove_white_bg" value="1"<?= $tmRemoveWhiteBgChecked ? ' checked' : '' ?>>
          <label class="form-check-label" for="tm_remove_white_bg">
            <?= escapeOutput(getMessage('transfermarkt_import_label_tm_remove_white_bg')) ?>
          </label>
        </div>
      </div>
      <?php foreach (['tm_check_duplicate_tm'=>'Vorhandenen Verein über die Transfermarkt-ID abgleichen',
                       'tm_check_duplicate_name'=>'Gleichnamige Vereinsneuanlagen in der Zielliga prüfen',
                       'tm_fill_positions'=>'Beim Nachimport nur fehlende, belegte Nebenpositionen ergänzen'] as $key=>$label): ?>
        <label class="form-check mb-2"><input type="checkbox" class="form-check-input" id="<?= $key ?>" name="<?= $key ?>" value="1"<?= ($tmPreferences[$key]??($key!=='tm_fill_positions'))?' checked':'' ?>> <?= escapeOutput($label) ?></label>
      <?php endforeach; ?>
      <div class="form-actions">
        <input type="submit" class="btn btn-primary" value="Kombinierte Importvorschau erstellen">
      </div>
    </form>
  </fieldset>


  <?php include __DIR__.'/../includes/teamsgenerator-fminside.php'; ?>
  <?php include __DIR__.'/../includes/teamsgenerator-attributes.php'; ?>
  <?php include __DIR__.'/../includes/teamsgenerator-strength.php'; ?>

  <fieldset id="fm-editor-import" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="maintenance">
    <legend class="float-none w-auto px-2">FM Editor Werteimport</legend>
    <p>Importiert Stärke, Talent/Potential und Attribute aus einem FM26-Export. Eine numerische CA wird als Stärke übernommen; fehlt sie, wird die Stärke aus mindestens sechs importierten, positionsgewichteten Detailattributen berechnet. FM-Attribute auf der 1–20-Skala werden automatisch auf FTG 1–100 normiert. Native .fmf-Dateien sind binär.</p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" enctype="multipart/form-data" class="form-horizontal">
      <input type="hidden" name="show" value="fmeditorimport">
      <input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">
      <div class="mb-3">
        <label class="form-label" for="fm_editor_file">FM Editor CSV/TSV-Datei</label>
        <input type="file" class="form-control" name="fm_editor_file" id="fm_editor_file" accept=".csv,.tsv,.txt,.fmf">
      </div>
      <div class="mb-3">
        <label class="form-label" for="fm_editor_text">Oder Export-Inhalt einfügen</label>
        <textarea class="form-control" name="fm_editor_text" id="fm_editor_text" rows="6" placeholder="Kopfzeile z. B.: Name;Date of Birth;Current Ability;Potential Ability;Acceleration;Passing;..."></textarea>
      </div>
      <div class="mb-2">
        <label><input type="checkbox" name="fm_editor_dry_run" value="1" checked> Nur prüfen, noch nichts aktualisieren</label>
      </div>
      <div class="form-actions">
        <input type="submit" class="btn btn-warning" value="FM Editor Werte importieren">
      </div>
    </form>
  </fieldset>

  <fieldset id="tm-gapcheck" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
    <legend class="float-none w-auto px-2">TM Subteam-Nachimport (ohne Neuimport des Profiteams)</legend>
    <p>Importiert nur Reserve/U23 und/oder U19/U17 nachträglich für einen bestehenden Verein.</p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" enctype="multipart/form-data" class="form-horizontal">
      <input type="hidden" name="show" value="tmsubimport">
      <input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">

      <div class="mb-2">
        <label class="control-label" for="tm_sub_club_id"><strong>Bestehender Verein (OWS)</strong></label>
        <div class="controls">
          <input type="text" class="form-control" id="tm_sub_club_search" placeholder="Team suchen (Name, Land, Liga) ..." style="margin-bottom:8px;">
          <select required class="form-select" id="tm_sub_club_id" name="tm_sub_club_id">
            <option value="">Bitte Team auswählen</option>
            <?php
            $tmSubTeamSelected = (int) $tmSubPrefillClubId;
            $tmSubTeamRes = $db->querySelect(
              'v.id, v.name, v.liga_id, l.land, l.name AS league_name',
              'verein AS v LEFT JOIN liga AS l ON l.id = v.liga_id',
              "(v.parent_club_id IS NULL OR v.parent_club_id = 0) AND (v.team_type IS NULL OR v.team_type = '' OR v.team_type = 'first') ORDER BY l.land ASC, l.name ASC, v.name ASC",
              array(),
              10000
            );
            while ($tmTeam = $tmSubTeamRes->fetch_array()) {
              $tid = (int) ($tmTeam['id'] ?? 0);
              $leagueIdOpt = (int) ($tmTeam['liga_id'] ?? 0);
              $leagueLandOpt = trim((string) ($tmTeam['land'] ?? ''));
              $leagueNameOpt = trim((string) ($tmTeam['league_name'] ?? ''));
              $label = trim((string) ($tmTeam['land'] ?? '')) . ' - ' . trim((string) ($tmTeam['league_name'] ?? '')) . ' - ' . trim((string) ($tmTeam['name'] ?? ''));
              echo '<option value="' . $tid . '" data-league-id="' . $leagueIdOpt . '" data-league-label="' . escapeOutput($leagueLandOpt . ' - ' . $leagueNameOpt) . '"' . ($tmSubTeamSelected === $tid ? ' selected' : '') . '>' . escapeOutput($label) . '</option>';
            }
            $tmSubTeamRes->free();
            ?>
          </select>
        </div>
      </div>
      <div class="mb-2">
        <label class="control-label" for="tm_sub_url"><strong>Transfermarkt Hauptteam-URL</strong></label>
        <div class="controls">
          <input type="url" class="form-control" id="tm_sub_url" name="tm_sub_url" placeholder="Optional – wird sonst automatisch aus transfermarkt_verein_id erzeugt">
        </div>
      </div>
      <div class="mb-2">
        <label class="control-label"><strong>Ziel-Liga (OWS)</strong></label>
        <div class="controls">
          <input type="hidden" id="tm_sub_league" name="tm_sub_league" value="">
          <div id="tm_sub_league_info" class="form-control" style="background:#f7f7f7;">Wird automatisch aus dem ausgewählten Verein übernommen.</div>
        </div>
      </div>
      <div class="mb-2">
        <label class="control-label" for="tm_sub_budget"><strong>Budgetreferenz für Gehälter im Nachimport</strong></label>
        <div class="controls">
          <input type="number" class="form-control" id="tm_sub_budget" name="tm_sub_budget" value="30000000" required>
        </div>
      </div>
      <div class="mb-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="tm_sub_import_u23" name="tm_sub_import_u23" value="1">
          <label class="form-check-label" for="tm_sub_import_u23">Genehmigte Reservemannschaft ausdrücklich zum Nachimport auswählen</label>
        </div>
      </div>
      <div class="mb-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="tm_sub_import_u19" name="tm_sub_import_u19" value="1" checked>
          <label class="form-check-label" for="tm_sub_import_u19">U19 nachimportieren (Fallback U18/U17)</label>
        </div>
      </div>
      <div class="mb-2">
        <label class="control-label" for="tm_sub_u23_url"><strong>Manuelle URL für Reserve/U23 (optional)</strong></label>
        <div class="controls">
          <input type="url" class="form-control" id="tm_sub_u23_url" name="tm_sub_u23_url" value="<?= isset($_POST['tm_sub_u23_url']) ? escapeOutput((string) $_POST['tm_sub_u23_url']) : '' ?>" placeholder="Link zum tatsächlichen Reservekader">
        </div>
      </div>
      <div class="mb-2">
        <label class="control-label" for="tm_sub_u19_url"><strong>Manuelle URL für U19 (optional)</strong></label>
        <div class="controls">
          <input type="url" class="form-control" id="tm_sub_u19_url" name="tm_sub_u19_url" value="<?= isset($_POST['tm_sub_u19_url']) ? escapeOutput((string) $_POST['tm_sub_u19_url']) : '' ?>" placeholder="Optional: z. B. direkte U17-URL als Quelle für U19">
        </div>
      </div>
      <details class="mb-3" style="margin-top:12px;">
        <summary><strong>Fallback bei Transfermarkt-Sperre: gespeicherten Quelltext verwenden</strong></summary>
        <p class="help-block" style="margin-top:8px;">
          Falls Transfermarkt Serverabrufe blockiert, kann hier der im Browser gespeicherte HTML-Quelltext hochgeladen oder eingefügt werden. Für die U19 bitte weiterhin oben die direkte U19-URL angeben.
        </p>
        <div class="mb-2">
          <label class="control-label" for="tm_sub_source_file_u23"><strong>U23/Reserve-Quelltextdatei (optional)</strong></label>
          <div class="controls">
            <input type="file" class="form-control" id="tm_sub_source_file_u23" name="tm_sub_source_file_u23" accept=".html,.htm,.txt,text/html,text/plain">
          </div>
        </div>
        <div class="mb-2">
          <label class="control-label" for="tm_sub_source_dump_u23"><strong>U23/Reserve-Quelltext einfügen (optional)</strong></label>
          <div class="controls">
            <textarea class="form-control" id="tm_sub_source_dump_u23" name="tm_sub_source_dump_u23" rows="4" placeholder="Vollständigen HTML-Quelltext einfügen"><?= isset($_POST['tm_sub_source_dump_u23']) ? escapeOutput((string) $_POST['tm_sub_source_dump_u23']) : '' ?></textarea>
          </div>
        </div>
        <div class="mb-2">
          <label class="control-label" for="tm_sub_source_file_u19"><strong>U19-Quelltextdatei (optional)</strong></label>
          <div class="controls">
            <input type="file" class="form-control" id="tm_sub_source_file_u19" name="tm_sub_source_file_u19" accept=".html,.htm,.txt,text/html,text/plain">
          </div>
        </div>
        <div class="mb-2">
          <label class="control-label" for="tm_sub_source_dump_u19"><strong>U19-Quelltext einfügen (optional)</strong></label>
          <div class="controls">
            <textarea class="form-control" id="tm_sub_source_dump_u19" name="tm_sub_source_dump_u19" rows="4" placeholder="Vollständigen HTML-Quelltext einfügen"><?= isset($_POST['tm_sub_source_dump_u19']) ? escapeOutput((string) $_POST['tm_sub_source_dump_u19']) : '' ?></textarea>
          </div>
        </div>
      </details>
      <p class="help-block" style="margin-top:6px;">
        Tipp für Clubs ohne II/U23: Bei Reserve/U23 die U19-URL setzen und bei U19 die U17-URL setzen.
      </p>
      <div class="form-actions">
        <input type="submit" class="btn btn-warning" value="Subteams jetzt nachimportieren">
      </div>
    </form>
    <script>
    (function() {
      var search = document.getElementById('tm_sub_club_search');
      var select = document.getElementById('tm_sub_club_id');
      if (!search || !select) return;
      var all = [];
      for (var i = 0; i < select.options.length; i++) {
        var o = select.options[i];
        all.push({ value: o.value, text: o.text });
      }
      var selected = select.value;
      var applyFilter = function(term) {
        var q = String(term || '').toLowerCase().trim();
        var oldValue = select.value;
        select.innerHTML = '';
        var hasMatch = false;
        for (var j = 0; j < all.length; j++) {
          var item = all[j];
          if (!q || item.text.toLowerCase().indexOf(q) !== -1 || item.value === '') {
            var opt = document.createElement('option');
            opt.value = item.value;
            opt.text = item.text;
            if (item.value === oldValue || item.value === selected) {
              opt.selected = true;
            }
            select.appendChild(opt);
            if (item.value !== '') hasMatch = true;
          }
        }
        if (!hasMatch) {
          var no = document.createElement('option');
          no.value = '';
          no.text = 'Keine Treffer';
          no.selected = true;
          select.appendChild(no);
        }
      };
      search.addEventListener('input', function() {
        applyFilter(search.value);
      });
      var leagueHidden = document.getElementById('tm_sub_league');
      var leagueInfo = document.getElementById('tm_sub_league_info');
      var syncLeagueByTeam = function() {
        if (!select) return;
        var opt = select.options[select.selectedIndex];
        var leagueId = opt ? String(opt.getAttribute('data-league-id') || '') : '';
        var leagueLabel = opt ? String(opt.getAttribute('data-league-label') || '') : '';
        if (leagueHidden) leagueHidden.value = leagueId;
        if (leagueInfo) leagueInfo.textContent = leagueLabel ? leagueLabel : 'Wird automatisch aus dem ausgewählten Verein übernommen.';
      };
      select.addEventListener('change', syncLeagueByTeam);
      syncLeagueByTeam();
    })();
    </script>
  </fieldset>

  <div class="teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
  <?php
  if (!class_exists('ReserveSquadApplicationService')) {
    $reserveSquadServiceFile = __DIR__ . '/../../classes/services/ReserveSquadApplicationService.class.php';
    if (is_file($reserveSquadServiceFile)) require_once $reserveSquadServiceFile;
  }
  $pendingReserveApplications = array();
  if (class_exists('ReserveSquadApplicationService') && ReserveSquadApplicationService::tableAvailable($db)) {
    foreach (ReserveSquadApplicationService::listAll($db) as $reserveApplication) {
      if (($reserveApplication['status'] ?? '') === 'pending') $pendingReserveApplications[] = $reserveApplication;
    }
  }
  if (count($pendingReserveApplications)) {
    echo '<div class="alert alert-warning"><strong>Reservekader-Anmeldungen:</strong> ' . count($pendingReserveApplications) . ' Verein(e) warten auf die Befüllung des Reservekaders.';
    echo '<ul style="margin:8px 0 0 18px;">';
    foreach ($pendingReserveApplications as $reserveApplication) {
      $applicationClubId = (int) ($reserveApplication['parent_club_id'] ?? 0);
      $applicationJumpUrl = '?site=' . rawurlencode($site) . '&tm_sub_club_id=' . $applicationClubId . '&jump=tm-subimport#tm-subimport';
      echo '<li><strong>' . escapeOutput((string) ($reserveApplication['club_name'] ?? 'Unbekannter Verein')) . '</strong> – <a href="' . escapeOutput($applicationJumpUrl) . '">Reserve im Nachimport auswählen</a></li>';
    }
    echo '</ul></div>';
  }
  ?>
  </div>

  <fieldset id="tm-reserve-gapcheck" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
    <legend class="float-none w-auto px-2">Lückencheck: Reserve/U19 ohne Spieler</legend>
    <p>Der Kader-Nachimport verwendet bereits zugeordnete FMInside-Daten aus dem Player Data Pool. <a href="?site=teamsgenerator#tg-tab-fminside">FMInside-Quellen ergänzen oder prüfen</a></p>
    <p>Zeigt Profi-Vereine, bei denen aktuell Reserve und/oder U19 leer ist.</p>
    <?php
    $missingRows = array();
    $spielerWhere = $tmHasSpielerStatus ? "WHERE status = '1'" : "";
    $youthWhere = $tmHasYouthStatus ? "WHERE status = '1'" : "";
    $q = "
      SELECT
        V.id AS club_id,
        V.name AS club_name,
        COALESCE(V.no_reserve_expected, 0) AS no_reserve_expected,
        COALESCE(V.no_u19_expected, 0) AS no_u19_expected,
        L.land AS league_land,
        L.name AS league_name,
        SUM(COALESCE(RS.cnt, 0)) AS reserve_players,
        COALESCE(YS.cnt, 0) AS youth_players
      FROM verein V
      LEFT JOIN liga L ON L.id = V.liga_id
      LEFT JOIN verein R
        ON R.parent_club_id = V.id
       AND (
         R.is_reserve = 1
         OR R.team_type = 'reserve'
         OR R.team_type = 'u23'
         OR R.name LIKE CONCAT(V.name, ' II')
       )
      LEFT JOIN (
        SELECT verein_id, COUNT(*) AS cnt
        FROM spieler
        " . $spielerWhere . "
        GROUP BY verein_id
      ) RS ON RS.verein_id = R.id
      LEFT JOIN (
        SELECT team_id, COUNT(*) AS cnt
        FROM youthplayer
        " . $youthWhere . "
        GROUP BY team_id
      ) YS ON YS.team_id = V.id
      WHERE (V.parent_club_id IS NULL OR V.parent_club_id = 0)
        AND (V.team_type IS NULL OR V.team_type = '' OR V.team_type = 'first')
      GROUP BY V.id, V.name, L.land, L.name, YS.cnt
      ORDER BY L.land ASC, L.name ASC, V.name ASC
    ";
    $resMissing = @$db->connection->query($q);
    if ($resMissing) {
      while ($mr = $resMissing->fetch_assoc()) {
        $reservePlayers = (int) ($mr['reserve_players'] ?? 0);
        $youthPlayers = (int) ($mr['youth_players'] ?? 0);
        $reserveMissing = ($reservePlayers < 1);
        $u19Missing = ($youthPlayers < 1);
        // Keep rows visible even when "expected missing" is flagged,
        // so admins can re-check and fill them later.
        if (!$reserveMissing && !$u19Missing) {
          continue;
        }
        $missingRows[] = $mr;
      }
      $resMissing->free();
    }
    if (!count($missingRows)) {
      echo '<div class="alert alert-success">Aktuell keine Lücken gefunden (Reserve und U19 überall befüllt).</div>';
    } else {
      echo '<div class="table-responsive"><table class="table table-striped table-condensed">';
      echo '<thead><tr><th>Land</th><th>Liga</th><th>Verein</th><th>Reserve</th><th>U19</th><th>Kein Reserve erwartet</th><th>Kein U19 erwartet</th><th>Aktion</th></tr></thead><tbody>';
      foreach ($missingRows as $row) {
        $cid = (int) ($row['club_id'] ?? 0);
        $land = trim((string) ($row['league_land'] ?? ''));
        $leagueName = trim((string) ($row['league_name'] ?? ''));
        $clubName = trim((string) ($row['club_name'] ?? ''));
        $reservePlayers = (int) ($row['reserve_players'] ?? 0);
        $youthPlayers = (int) ($row['youth_players'] ?? 0);
        $flagNoReserve = (int) ($row['no_reserve_expected'] ?? 0);
        $flagNoU19 = (int) ($row['no_u19_expected'] ?? 0);
        $reserveTxt = ($reservePlayers > 0) ? ($reservePlayers . ' Spieler') : '0 Spieler';
        $youthTxt = ($youthPlayers > 0) ? ($youthPlayers . ' Spieler') : '0 Spieler';
        $jumpUrl = '?site=' . rawurlencode($site) . '&tm_sub_club_id=' . $cid . '&jump=tm-subimport#tm-subimport';
        $moveForm = '';
        if ($reservePlayers < 1 && $youthPlayers > 0) {
          $moveForm .= '<form method="post" action="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;margin-left:6px;">';
          $moveForm .= '<input type="hidden" name="site" value="' . escapeOutput($site) . '">';
          $moveForm .= '<input type="hidden" name="show" value="tmmoveu19toreserve">';
          $moveForm .= '<input type="hidden" name="tm_move_club_id" value="' . $cid . '">';
          $moveForm .= '<button type="submit" class="btn btn-small btn-info" onclick="return confirm(\'Alle vorhandenen U19-Spieler dieses Vereins in den Reservekader verschieben?\');">U19 -> Reserve</button>';
          $moveForm .= '</form>';
        }
        echo '<tr>';
        echo '<td>' . escapeOutput($land) . '</td>';
        echo '<td>' . escapeOutput($leagueName) . '</td>';
        echo '<td>' . escapeOutput($clubName) . ' <small>(ID ' . $cid . ')</small></td>';
        echo '<td>' . escapeOutput($reserveTxt) . '</td>';
        echo '<td>' . escapeOutput($youthTxt) . '</td>';
        echo '<td>'
          . '<form method="post" action="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') . '" style="margin:0;">'
          . '<input type="hidden" name="site" value="' . escapeOutput($site) . '">'
          . '<input type="hidden" name="show" value="tmgapflagsave">'
          . '<input type="hidden" name="tm_flag_club_id" value="' . $cid . '">'
          . '<input type="hidden" name="tm_flag_target" value="reserve">'
          . '<input type="checkbox" name="tm_flag_value" value="1" ' . ($flagNoReserve ? 'checked' : '') . ' onchange="this.form.submit()">'
          . '</form>'
          . '</td>';
        echo '<td>'
          . '<form method="post" action="' . htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') . '" style="margin:0;">'
          . '<input type="hidden" name="site" value="' . escapeOutput($site) . '">'
          . '<input type="hidden" name="show" value="tmgapflagsave">'
          . '<input type="hidden" name="tm_flag_club_id" value="' . $cid . '">'
          . '<input type="hidden" name="tm_flag_target" value="u19">'
          . '<input type="checkbox" name="tm_flag_value" value="1" ' . ($flagNoU19 ? 'checked' : '') . ' onchange="this.form.submit()">'
          . '</form>'
          . '</td>';
        echo '<td><a class="btn btn-small btn-warning" href="' . escapeOutput($jumpUrl) . '">Im Nachimport auswählen</a>' . $moveForm . '</td>';
        echo '</tr>';
      }
      echo '</tbody></table></div>';
    }
    ?>
  </fieldset>
  <script>
  (function() {
    var jumpTarget = <?= json_encode($tmJumpTarget) ?>;
    if (!jumpTarget) return;
    var el = document.getElementById(jumpTarget);
    if (!el) return;
    setTimeout(function() {
      try {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch (e) {
        location.hash = '#' + jumpTarget;
      }
    }, 80);
  })();
  </script>

  <?php include __DIR__.'/../includes/teamsgenerator-youth-birthday.php'; ?>
  <fieldset id="tm-position-backfill" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
    <legend class="float-none w-auto px-2">Transfermarkt-Nebenpositionen nachziehen</legend>
    <p>Gleicht Nebenpositionen vorhandener Profis und Jugendspieler mit Transfermarkt ab. Die Spielerzuordnung erfolgt über die Transfermarkt-ID oder eindeutige Stammdaten.</p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" class="form-horizontal">
      <input type="hidden" name="show" value="tmpositionbackfill">
      <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
      <input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">
      <div class="row">
        <div class="col-md-7 mb-3">
          <label class="form-label" for="tm_backfill_club_id">Verein</label>
          <select class="form-select" name="tm_backfill_club_id" id="tm_backfill_club_id" required>
            <option value="">Bitte wählen</option>
            <?php
            $clubsRes = @$db->connection->query("SELECT id,name,transfermarkt_verein_id FROM `verein` WHERE transfermarkt_verein_id IS NOT NULL AND transfermarkt_verein_id <> '' ORDER BY name ASC");
            if ($clubsRes) {
              while ($clubRow = $clubsRes->fetch_assoc()) {
                $cid = (int) ($clubRow['id'] ?? 0);
                $tmid = (string) ($clubRow['transfermarkt_verein_id'] ?? '');
                $label = (string) ($clubRow['name'] ?? '') . ' · TM ' . $tmid . ' · ID ' . $cid;
                echo '<option value="' . $cid . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
              }
              $clubsRes->free();
            }
            ?>
          </select>
        </div>
        <div class="col-md-2 mb-3">
          <label class="form-label" for="tm_backfill_season_id">Saison</label>
          <input type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-control" name="tm_backfill_season_id" id="tm_backfill_season_id" value="<?= date('Y') ?>">
        </div>
        <div class="col-md-3 mb-3" style="padding-top:24px;">
          <input type="submit" class="btn btn-warning" value="Nebenpositionen nachziehen">
        </div>
      </div>
      <details class="mt-2">
        <summary>Einzelnes Transfermarkt-Profil aus Quelltext abgleichen</summary>
        <label for="tm_position_profile_source">HTML-Quelltext des Spielerprofils</label>
        <textarea class="form-control" id="tm_position_profile_source" name="tm_position_profile_source" rows="3" maxlength="4000000"></textarea>
      </details>
    </form>
  </fieldset>

  <fieldset id="tm-complete-import" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
    <legend class="float-none w-auto px-2">Abgebrochenen TM-Import vervollständigen &amp; Bilder nachladen</legend>
    <p>Vergleicht einen bereits importierten Verein über die gespeicherten Transfermarkt-IDs. Fehlende Spieler werden ergänzt; vorhandene Spieler werden nicht dupliziert und erhalten bei Bedarf ID und Portrait.</p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" class="form-horizontal">
      <input type="hidden" name="show" value="tmcompleteimport"><input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">
      <div class="row"><div class="col-md-7"><label>Verein</label><select class="form-select" name="tm_complete_club_id" required><option value="">Bitte wählen</option>
      <?php
      $clubsRes = @$db->connection->query("SELECT id,name,transfermarkt_verein_id FROM verein WHERE transfermarkt_verein_id IS NOT NULL AND transfermarkt_verein_id<>'' ORDER BY name");
      while ($clubsRes && ($clubRow = $clubsRes->fetch_assoc())) echo '<option value="' . (int) $clubRow['id'] . '">' . escapeOutput((string) $clubRow['name'] . ' · TM ' . (string) $clubRow['transfermarkt_verein_id']) . '</option>';
      if ($clubsRes) $clubsRes->free();
      ?>
      </select></div><div class="col-md-2"><label>Saison</label><input class="form-control" type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" name="tm_complete_season_id" value="<?= date('Y') ?>"></div>
      <div class="col-md-3" style="padding-top:24px"><button class="btn btn-warning">Kader vervollständigen</button></div></div>
      <label style="margin-top:8px"><input type="checkbox" name="tm_complete_remove_white_bg" value="1" checked> Portrait-Hintergrund entfernen</label>
    </form>
  </fieldset>

  <fieldset id="tm-squad-diagnostic" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
    <legend class="float-none w-auto px-2">TM-Kadercheck: fehlende Spieler &amp; Bilder</legend>
    <p>Vergleicht den aktuell bei Transfermarkt geführten Kader mit dem jetzigen WebSoccer-Datenbestand. Bereits nachgezogene Spieler und Bilder verschwinden beim nächsten Check automatisch aus der Liste.</p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" class="form-horizontal">
      <input type="hidden" name="show" value="tmsquaddiagnostic"><input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">
      <div class="row"><div class="col-md-7"><label>Verein</label><select class="form-select" name="tm_diag_club_id" required><option value="0">Alle Vereine prüfen</option>
      <?php
      $clubsRes = @$db->connection->query("SELECT id,name,transfermarkt_verein_id FROM verein WHERE transfermarkt_verein_id IS NOT NULL AND transfermarkt_verein_id<>'' ORDER BY name");
      while ($clubsRes && ($clubRow = $clubsRes->fetch_assoc())) echo '<option value="' . (int) $clubRow['id'] . '">' . escapeOutput((string) $clubRow['name'] . ' · TM ' . (string) $clubRow['transfermarkt_verein_id']) . '</option>';
      if ($clubsRes) $clubsRes->free();
      ?>
      </select></div><div class="col-md-2"><label>Saison</label><input class="form-control" type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" name="tm_diag_season_id" value="<?= date('Y') ?>"></div>
      <div class="col-md-3" style="padding-top:24px"><button class="btn btn-info" name="tm_diag_action" value="show">Fehlende prüfen</button> <button class="btn btn-warning" name="tm_diag_action" value="pictures" onclick="return confirm('Fehlende Bilder für die Auswahl jetzt nachziehen?');">Bilder nachziehen</button></div></div>
    </form>
  </fieldset>

  <?php
  $strengthReports = [];
  $strengthReportsUnavailable = false;
  try {
    $strengthReports = PlayerStrengthReportService::getOpenReports($db);
  } catch (Throwable $error) {
    $strengthReportsUnavailable = true;
    error_log('Spieler-Stärkemeldungen: ' . $error->getMessage());
  }
  $strengthReportCount = count($strengthReports);
  ?>
  <fieldset id="player-strength-reports" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="maintenance">
    <legend class="float-none w-auto px-2">Spieler-Stärkemeldungen <?php if ($strengthReportCount) echo '<span class="badge bg-danger">' . $strengthReportCount . ' offen</span>'; ?></legend>
    <p>Von Managern über ein Vereinsprofil gemeldete Spieler. Über „Vereinsbewertungen prüfen“ gelangst du zu den Bewertungsvorschlägen für den Verein.</p>
    <?php if ($strengthReportsUnavailable): ?>
      <p class="alert alert-warning mb-0">Die Stärkemeldungen konnten nicht geladen werden.</p>
    <?php elseif (!$strengthReportCount): ?>
      <p class="text-muted mb-0">Keine offenen Meldungen.</p>
    <?php else: ?>
      <form method="post" class="mb-3 text-end">
        <input type="hidden" name="player_strength_report_action" value="resolve_all">
        <input type="hidden" name="teamsgenerator_tab" value="maintenance">
        <button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Alle <?= $strengthReportCount ?> offenen Stärkemeldungen als erledigt markieren?');">Alle als erledigt markieren</button>
      </form>
      <div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr><th>Spieler</th><th>Verein</th><th>WS</th><th>Gemeldet von</th><th>Zuletzt gemeldet</th><th></th></tr></thead><tbody>
      <?php foreach ($strengthReports as $report):
        $repairUrl = 'index.php?site=player-assessment-review&tab=club&club_id=' . (int) $report['club_id'];
      ?>
        <tr><td><?= escapeOutput((string) $report['player_name']) ?> <small class="text-muted">#<?= (int) $report['player_id'] ?></small></td><td><?= escapeOutput((string) $report['club_name']) ?></td><td><?= (int) $report['ws_strength'] ?></td><td><?= escapeOutput((string) $report['reporter_name']) ?></td><td><?= date('d.m.Y H:i', (int) $report['updated_at']) ?></td><td class="text-nowrap"><a class="btn btn-sm btn-warning" href="<?= escapeOutput($repairUrl) ?>">Vereinsbewertungen prüfen</a> <form method="post" style="display:inline"><input type="hidden" name="player_strength_report_action" value="resolve"><input type="hidden" name="player_strength_report_id" value="<?= (int) $report['id'] ?>"><input type="hidden" name="teamsgenerator_tab" value="maintenance"><button class="btn btn-sm btn-outline-secondary" type="submit">Erledigt</button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </fieldset>

  <fieldset id="tm-reprocess" class="border rounded p-3 mb-4 teamsgenerator-tab-panel" data-teamsgenerator-panel="transfermarkt">
    <legend class="float-none w-auto px-2"><?= getMessage("transfermarkt_reprocess_legend") ?></legend>
    <p><?= getMessage("transfermarkt_reprocess_intro") ?></p>
    <form action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" class="form-horizontal">
      <input type="hidden" name="show" value="tmreprocess">
      <input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">
      <div class="form-actions">
        <input type="submit" class="btn btn-warning" value="<?= getMessage("transfermarkt_reprocess_submit") ?>">
      </div>
    </form>
  </fieldset>

  <section class="teamsgenerator-tab-panel" data-teamsgenerator-panel="tools">
  <?php if (!empty($admin['r_admin']) && empty($admin['r_demo'])): ?>
    <?php include __DIR__.'/../includes/teamsgenerator-player-tools.php'; ?>
  <?php endif; ?>
  <form id="legacy-team-generator" action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?site=' . rawurlencode($site), ENT_QUOTES, 'UTF-8') ?>" method="post" class="form-horizontal">
    <input type="hidden" name="show" value="generate">
    <input type="hidden" name="admincenter_csrf" value="<?= escapeOutput($_SESSION['admincenter_csrf'] ?? '') ?>">
	<input type="hidden" name="site" value="<?= htmlspecialchars($site, ENT_QUOTES, 'UTF-8') ?>">

	<fieldset>
    <legend><?= getMessage("generator_label") ?></legend>

	<?php
	$formFields = array();

	$formFields["league"] = array("type" => "foreign_key", "labelcolumns" => "land,name", "jointable" => "liga", "entity" => "league", "value" => "", "required" => "true");
	$formFields["numberofteams"] = array("type" => "number", "value" => 20, "required" => "true");
	echo '<p>Anfangsbudget je neuem Profiverein · '.number_format(RmdClubInitialization::budget(),0,',','.').' €</p>';

	$formFields["generatestadium"] = array("type" => "boolean", "value" => 1);
	$formFields["stadiumpattern"] = array("type" => "text", "value" => "Stadion %s");

	$formFields["stadium_p_stands"] = array("type" => "number", "value" => 1000);
	$formFields["stadium_p_seats"] = array("type" => "number", "value" => 5000);
	$formFields["stadium_p_stands_grand"] = array("type" => "number", "value" => 0);
	$formFields["stadium_p_seats_grand"] = array("type" => "number", "value" => 10000);
	$formFields["stadium_p_vip"] = array("type" => "number", "value" => 100);

	foreach ($formFields as $fieldId => $fieldInfo) {
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo["value"], "generator_label_");
	}
	?>
	</fieldset>
	<div class="form-actions">
		<input type="submit" class="btn btn-primary" accesskey="s" title="Alt + s" value="<?= getMessage("generator_button") ?>">
		<input type="reset" class="btn btn-secondary" value="<?= getMessage("button_reset") ?>">
	</div>
  </form>
  </section>

  <script>
  (function() {
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-teamsgenerator-panel]'));
    var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-teamsgenerator-tab]'));
    var requestedTab = <?= json_encode(isset($_POST['cs_action']) || isset($_GET['cs_league'])?'strength':
        (isset($_POST['ag_action']) || isset($_GET['ag_run']) || isset($_GET['ag_club'])
        ?'attributes':(isset($_POST['fm_action']) || isset($_GET['fm_club'])?'fminside':$teamsGeneratorRequestedTab))) ?>;
    if (!panels.length || !buttons.length) return;

    var validTabs = {};
    buttons.forEach(function(button) { validTabs[button.getAttribute('data-teamsgenerator-tab')] = true; });

    function activate(tab) {
      if (!validTabs[tab]) tab = 'import';
      panels.forEach(function(panel) {
        panel.hidden = panel.getAttribute('data-teamsgenerator-panel') !== tab;
      });
      buttons.forEach(function(button) {
        var selected = button.getAttribute('data-teamsgenerator-tab') === tab;
        button.setAttribute('aria-selected', selected ? 'true' : 'false');
      });
    }

    function activateForLocation() {
      var hash = window.location.hash ? decodeURIComponent(window.location.hash.substring(1)) : '';
      if (hash.indexOf('tg-tab-') === 0) {
        activate(hash.substring(7));
        return;
      }
      var target = hash ? document.getElementById(hash) : null;
      if (target) {
        var panel = target.closest ? target.closest('[data-teamsgenerator-panel]') : null;
        if (panel) {
          activate(panel.getAttribute('data-teamsgenerator-panel'));
          return;
        }
      }
      var jump = new URLSearchParams(window.location.search).get('jump');
      if (jump) {
        var jumpTarget = document.getElementById(jump);
        var jumpPanel = jumpTarget && jumpTarget.closest ? jumpTarget.closest('[data-teamsgenerator-panel]') : null;
        if (jumpPanel) {
          activate(jumpPanel.getAttribute('data-teamsgenerator-panel'));
          return;
        }
      }
      if (validTabs[requestedTab]) {
        activate(requestedTab);
        return;
      }
      activate('import');
    }

    buttons.forEach(function(button) {
      button.addEventListener('click', function() {
        activate(button.getAttribute('data-teamsgenerator-tab'));
      });
    });
    window.addEventListener('hashchange', activateForLocation);
    activateForLocation();
  })();
  </script>

  <?php

}

//********** validate, generate **********
elseif ($show == "generate") {

  $leagueId=filter_var($_POST['league']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $number=filter_var($_POST['numberofteams']??null,FILTER_VALIDATE_INT);
  if (!$leagueId) $err[] = getMessage("generator_validationerror_noleague");
  if ($number===false || $number<=0) $err[] = getMessage("generator_validationerror_numberofitems");
  if ($number>100) $err[] = getMessage("generator_validationerror_numberofitems_max");
  if ($admin['r_demo']) $err[] = getMessage("validationerror_no_changes_as_demo");
  $csrf=$_SESSION['admincenter_csrf']??'';
  if (!$csrf || !AdminCenterWorkspace::actionConfirmed($csrf)) $err[] = 'Bitte das Generatorformular erneut öffnen. Die Sicherheitsbestätigung ist ungültig.';

  if (isset($err)) {

    include("validationerror.inc.php");

  }
  else {

	try {
		DataGeneratorService::generateTeams($website, $db, $number, $leagueId, RmdClubInitialization::budget(),
		(isset($_POST['generatestadium']) && $_POST['generatestadium']), $_POST['stadiumpattern'], $_POST['stadium_p_stands'], $_POST['stadium_p_seats'], $_POST['stadium_p_stands_grand'], $_POST['stadium_p_seats_grand'], $_POST['stadium_p_vip'] );
		echo createSuccessMessage(getMessage("generator_success"), "");
	} catch (DomainException $error) {
		echo createErrorMessage(getMessage("generator_label"), escapeOutput($error->getMessage()), true);
	}

      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";

  }

}

elseif ($show == "fmeditorimport") {

  if ($admin['r_demo']) {
    echo createErrorMessage('FM Editor Werteimport', getMessage("validationerror_no_changes_as_demo"), true);
    echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
  } else {
    try {
      require_once dirname(__FILE__) . '/../../classes/services/FMEditorImportService.class.php';
      @set_time_limit(0);
      @ini_set('max_execution_time', '0');
      $text = isset($_POST['fm_editor_text']) ? trim((string) $_POST['fm_editor_text']) : '';
      if ($text === '' && isset($_FILES['fm_editor_file']) && is_array($_FILES['fm_editor_file']) && (int) ($_FILES['fm_editor_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $tmp = (string) ($_FILES['fm_editor_file']['tmp_name'] ?? '');
        if ($tmp !== '' && is_uploaded_file($tmp)) {
          $text = (string) file_get_contents($tmp);
        }
      }
      if ($text === '') {
        throw new Exception('Bitte eine CSV/TSV-Datei hochladen oder Export-Inhalt einfügen.');
      }
      $stats = FMEditorImportService::importText($db, $text, array('dry_run' => !empty($_POST['fm_editor_dry_run'])));
      echo '<h2>FM Editor Werteimport</h2>';
      echo createSuccessMessage(
        'FM Editor Werteimport abgeschlossen',
        'Zeilen: ' . (int) $stats['rows'] . ', gefunden: ' . (int) $stats['matched'] . ', würde aktualisieren: ' . (int) ($stats['would_update'] ?? 0) . ', aktualisiert: ' . (int) $stats['updated'] . ', übersprungen: ' . (int) $stats['skipped'],
        true
      );
      if (!empty($stats['details'])) {
        echo '<div class="table-responsive"><table class="table table-striped table-bordered table-sm">';
        echo '<thead><tr><th>Export-Name</th><th>Websoccer</th><th>Kader</th><th>ID</th><th>Stärke</th><th>Quelle</th><th>CA</th><th>PA</th><th>Attribute</th><th>Erkannte Spalten</th><th>Status</th></tr></thead><tbody>';
        $limit = 200;
        $i = 0;
        foreach ($stats['details'] as $row) {
          if ($i++ >= $limit) break;
          echo '<tr>';
          echo '<td>' . htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
          echo '<td>' . htmlspecialchars((string) ($row['websoccer_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
          echo '<td>' . htmlspecialchars((string) ($row['player_scope'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
          echo '<td>' . (int) ($row['player_id'] ?? 0) . '</td>';
          echo '<td>' . (int) ($row['strength_before'] ?? 0) . ' → ' . (int) ($row['strength_after'] ?? 0) . '</td>';
          echo '<td>' . htmlspecialchars((string) ($row['strength_source'] ?? 'unverändert'), ENT_QUOTES, 'UTF-8') . '</td>';
          echo '<td>' . (int) ($row['ca'] ?? 0) . '</td>';
          echo '<td>' . (int) ($row['pa'] ?? 0) . '</td>';
          echo '<td>' . (int) ($row['attributes'] ?? 0) . '</td>';
          echo '<td style="max-width:420px;white-space:normal;">' . htmlspecialchars((string) ($row['columns'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
          echo '<td>' . htmlspecialchars((string) ($row['status'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>';
          echo '</tr>';
        }
        echo '</tbody></table></div>';
      }
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
    } catch (\Throwable $e) {
      echo createErrorMessage('FM Editor Werteimport fehlgeschlagen', htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), true);
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
    }
  }

}

elseif ($show == "tmimport") {
  require __DIR__ . '/../includes/teamsgenerator-club-import.php';
}

elseif ($show == "tmpositionbackfill") {
  if ($admin['r_demo']) {
    echo createErrorMessage('Transfermarkt-Nebenpositionen nachziehen', getMessage("validationerror_no_changes_as_demo"), true);
    echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
  } else {
    try {
      if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException('Bitte den Importer erneut öffnen. Die Sicherheitsbestätigung ist ungültig.');
      @set_time_limit(0);
      @ini_set('max_execution_time', '0');
      teamsgenerator_tm_prepare_live_output('TM-Nebenpositionen werden für vorhandene Spieler nachgezogen…');
      $clubId = isset($_POST['tm_backfill_club_id']) ? (int) $_POST['tm_backfill_club_id'] : 0;
      $seasonId = isset($_POST['tm_backfill_season_id']) ? trim((string) $_POST['tm_backfill_season_id']) : '';
      $stats = TransfermarktImportService::backfillExistingPlayerFinePositions($db, $clubId, $seasonId, ['progress_output'=>true,'profile_source'=>is_string($_POST['tm_position_profile_source']??null)?$_POST['tm_position_profile_source']:'']);
      $detail = 'Verein: ' . htmlspecialchars((string) $stats['club'], ENT_QUOTES, 'UTF-8')
        . '<br>Geprüft: ' . (int) $stats['checked']
        . '<br>Transfermarkt mit Nebenposition: ' . (int) $stats['api_secondary']
        . '<br>Im OWS gefunden: ' . (int) $stats['matched']
        . '<br>Aktualisiert: ' . (int) $stats['updated']
        . '<br>Bereits korrekt: ' . (int) $stats['unchanged']
        . '<br>Ohne belegte Nebenposition: ' . (int) $stats['without_secondary']
        . '<br>Nicht eindeutig gefunden: ' . (int) $stats['not_matched'];
      if (!empty($stats['examples']) && is_array($stats['examples'])) {
        $escapedExamples = array();
        foreach ($stats['examples'] as $example) {
          $escapedExamples[] = htmlspecialchars((string) $example, ENT_QUOTES, 'UTF-8');
        }
        $detail .= '<br><br>Beispiele: ' . implode(' | ', $escapedExamples);
      }
      teamsgenerator_tm_finish_live_output(true, 'TM-Nebenpositionen nachgezogen');
      echo createSuccessMessage('Transfermarkt-Nebenpositionen nachgezogen', $detail, true);
      echo "<p>&raquo; <a href=\"?site=". $site ."#tm-position-backfill\">". getMessage("back_label") . "</a></p>\n";
      teamsgenerator_tm_flush_output(true);
    } catch (\Throwable $e) {
      teamsgenerator_tm_finish_live_output(false, $e->getMessage());
      echo createErrorMessage('Transfermarkt-Nebenpositionen nachziehen', htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), true);
      echo "<p>&raquo; <a href=\"?site=". $site ."#tm-position-backfill\">". getMessage("back_label") . "</a></p>\n";
      teamsgenerator_tm_flush_output(true);
    }
  }
}

elseif ($show == "tmcompleteimport") {
  if ($admin['r_demo']) {
    echo createErrorMessage('TM-Import vervollständigen', getMessage("validationerror_no_changes_as_demo"), true);
  } else {
    try {
      @set_time_limit(0); @ini_set('max_execution_time', '0'); @ignore_user_abort(true);
      teamsgenerator_tm_prepare_live_output('Vorhandener Verein wird mit dem aktuellen TM-Kader abgeglichen…');
      $stats = TransfermarktImportService::completeExistingClubSquad(
        $db,
        (int) ($_POST['tm_complete_club_id'] ?? 0),
        (string) ($_POST['tm_complete_season_id'] ?? date('Y')),
        array('progress_output' => true, 'download_portraits' => true, 'remove_white_bg' => !empty($_POST['tm_complete_remove_white_bg']))
      );
      teamsgenerator_tm_finish_live_output(true, 'Kader vervollständigt');
      echo createSuccessMessage('TM-Import vervollständigt', 'Verein: ' . escapeOutput((string) $stats['club']) . '<br>TM-Kader: ' . (int) $stats['tm_players'] . '<br>Vorher: ' . (int) $stats['before'] . '<br>Neu ergänzt: ' . (int) $stats['added'] . '<br>Jetzt: ' . (int) $stats['after'], true);
    } catch (Throwable $e) {
      teamsgenerator_tm_finish_live_output(false, $e->getMessage());
      echo createErrorMessage('TM-Import vervollständigen', escapeOutput($e->getMessage()), true);
    }
    echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '#tm-complete-import">' . getMessage('back_label') . '</a></p>';
  }
}

elseif ($show == "tmsquaddiagnostic") {
  try {
    @set_time_limit(0); @ini_set('max_execution_time', '0');
    $clubId=(int) ($_POST['tm_diag_club_id'] ?? 0); $season=(string) ($_POST['tm_diag_season_id'] ?? date('Y'));
    if ((string) ($_POST['tm_diag_action'] ?? 'show') === 'pictures') { teamsgenerator_tm_prepare_live_output($clubId>0?'Fehlende Bilder des Vereins werden schnell nachgezogen…':'Alle Vereine werden geprüft und fehlende Bilder nachgezogen…'); $pull=TransfermarktImportService::downloadMissingClubPortraits($db,$clubId,$season); teamsgenerator_tm_finish_live_output(true,'Bilderlauf abgeschlossen'); echo createSuccessMessage('Bilderlauf abgeschlossen','Vereine geprüft: '.(int)$pull['clubs_checked'].' · Vorher fehlend: '.(int)$pull['missing'].' · Nachgezogen: '.(int)$pull['downloaded'].' · Nicht abrufbar: '.(int)$pull['failed'],true); }
    $all=TransfermarktImportService::diagnoseClubPortraits($db,$clubId,$season);
    echo '<h2>TM-Kadercheck: '.($clubId>0?'Ausgewählter Verein':'Alle Vereine').'</h2>'; echo createInfoMessage('Ergebnis','Vereine geprüft: '.(int)$all['clubs_checked'].' · TM-Spieler: '.(int)$all['tm_players'].' · Fehlende Spieler: '.(int)$all['missing_players'].' · Fehlende Bilder: '.(int)$all['missing_pictures'],true);
    foreach($all['clubs'] as $stats){ echo '<h3>'.escapeOutput((string)$stats['club']).' · Spieler '.count($stats['missing_players']).' · Bilder '.count($stats['missing_pictures']).'</h3>'; if(count($stats['missing_players'])){echo '<h4>Fehlende Spieler</h4><table class="table table-striped"><tbody>';foreach($stats['missing_players'] as $row)echo '<tr><td>'.escapeOutput((string)$row['name']).'</td><td>'.(int)$row['tm_player_id'].'</td></tr>';echo '</tbody></table>';} if(count($stats['missing_pictures'])){echo '<h4>Fehlende Bilder</h4><table class="table table-striped"><tbody>';foreach($stats['missing_pictures'] as $row)echo '<tr><td>'.escapeOutput((string)$row['name']).'</td><td>'.(int)$row['tm_player_id'].'</td><td>'.(!empty($row['source_available'])?'Bei TM verfügbar':'Keine Quelle').'</td></tr>';echo '</tbody></table>';}}
    foreach(array_unique(array_merge($all['errors'],$pull['errors']??[])) as $error) echo '<p class="text-danger">'.escapeOutput($error).'</p>';
    if(!count($all['clubs']) && !count($all['errors'])) echo '<div class="alert alert-success">Keine Spieler oder Bilder fehlen.</div>';
  } catch (Throwable $e) { echo createErrorMessage('TM-Kadercheck', escapeOutput($e->getMessage()), true); }
  echo '<p>&raquo; <a href="?site=' . escapeOutput($site) . '&amp;overview=1#tm-squad-diagnostic">' . getMessage('back_label') . '</a></p>';
}

elseif ($show == "tmreprocess") {
  if ($admin['r_demo']) {
    echo createErrorMessage(getMessage("transfermarkt_reprocess_error_title"), getMessage("validationerror_no_changes_as_demo"), true);
    echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
  } else {
    try {
      $stats = TransfermarktImportService::reprocessExistingPortraits($db, BASE_FOLDER . '/uploads/player');
      $detail = sprintf(
        getMessage("transfermarkt_reprocess_success_detail"),
        (int) $stats['scanned'],
        (int) $stats['converted'],
        (int) $stats['updated'],
        (int) $stats['skipped']
      );
      echo createSuccessMessage(getMessage("transfermarkt_reprocess_success_title"), $detail, true);
      if ((int) $stats['scanned'] > 0 && (int) $stats['converted'] === 0) {
        echo createInfoMessage('Hinweis zu den übersprungenen Porträts', 'Dieses Werkzeug lädt keine fehlenden Bilder nach. Es prüft ausschließlich bereits gespeicherte TM-Bilder und stellt nur einen sicher erkannten weißen Rand frei. „Übersprungen“ bedeutet daher nicht „Bild fehlt“. Fehlende Bilder bitte beim jeweiligen Verein über „Abgebrochenen TM-Import vervollständigen & Bilder nachladen“ ergänzen.', true);
      }
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
    } catch (\Throwable $e) {
      echo createErrorMessage(getMessage("transfermarkt_reprocess_error_title"), htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), true);
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
    }
  }
}

elseif ($show == "tmgapflagsave") {
  $err = array();
  if ($admin['r_demo']) {
    $err[] = getMessage("validationerror_no_changes_as_demo");
  }
  $clubId = isset($_POST['tm_flag_club_id']) ? (int) $_POST['tm_flag_club_id'] : 0;
  $target = isset($_POST['tm_flag_target']) ? trim((string) $_POST['tm_flag_target']) : '';
  $value = isset($_POST['tm_flag_value']) ? 1 : 0;
  if ($clubId < 1) {
    $err[] = 'Ungültige Vereins-ID.';
  }
  if ($target !== 'reserve' && $target !== 'u19') {
    $err[] = 'Ungültiges Flag-Ziel.';
  }
  if (count($err)) {
    include("validationerror.inc.php");
  } else {
    $col = ($target === 'reserve') ? 'no_reserve_expected' : 'no_u19_expected';
    $hasCol = false;
    $c = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE '" . addslashes($col) . "'");
    if ($c && $c->num_rows > 0) { $hasCol = true; }
    if ($c) { $c->free(); }
    if (!$hasCol) {
      throw new RuntimeException(
        'Die benötigte Spalte verein.' . $col
        . ' fehlt. Bitte zuerst die offenen Datenbankmigrationen ausführen.'
      );
    }
    $db->queryUpdate(array($col => (string) $value), 'verein', 'id = %d', $clubId);
    $redir = '?site=' . rawurlencode($site) . '&tm_sub_club_id=' . $clubId . '&jump=tm-gapcheck#tm-gapcheck';
    // Avoid header() redirect issues (headers may already be sent on admin pages).
    echo '<p>Gespeichert. Weiterleitung…</p>';
    echo '<p><a href="' . escapeOutput($redir) . '">Zurück</a></p>';
    echo '<script>(function(){ try { window.location.href = ' . json_encode($redir) . '; } catch(e) {} })();</script>';
    return;
  }
}

elseif ($show == "tmmoveu19toreserve") {
  $err = array();
  if ($admin['r_demo']) {
    $err[] = getMessage("validationerror_no_changes_as_demo");
  }
  $clubId = isset($_POST['tm_move_club_id']) ? (int) $_POST['tm_move_club_id'] : 0;
  if ($clubId < 1) {
    $err[] = 'Ungültige Vereins-ID.';
  }
  if (count($err)) {
    include("validationerror.inc.php");
  } else {
    try {
      YouthPlayersDataService::ensureSchema($db);
      ReserveTeamsDataService::ensureSchema($db);
      TransfermarktImportService::ensureSchema($db);
      if (class_exists('PlayerPotentialService')) {
        PlayerPotentialService::ensureSchema($db);
      }
      if (class_exists('PlayerGlobalAttributeService')) {
        PlayerGlobalAttributeService::ensureSchema($db);
        PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
      }

      $clubRes = $db->querySelect('id,name', 'verein', 'id = %d', array($clubId), 1);
      $club = $clubRes ? $clubRes->fetch_array() : null;
      if ($clubRes) { $clubRes->free(); }
      if (!$club) {
        throw new Exception('Verein nicht gefunden.');
      }

      $links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $clubId);
      $reserveId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
      if ($reserveId < 1) {
        $reserveId = (int) ReserveTeamsDataService::createReserveTeamForClub($db, $clubId);
      }

      $hasYouthStatus = false;
      $cs = @$db->connection->query("SHOW COLUMNS FROM `youthplayer` LIKE 'status'");
      if ($cs && $cs->num_rows > 0) { $hasYouthStatus = true; }
      if ($cs) { $cs->free(); }
      $hasSpielerTeamType = false;
      $ct = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'team_type'");
      if ($ct && $ct->num_rows > 0) { $hasSpielerTeamType = true; }
      if ($ct) { $ct->free(); }

      $yWhere = $hasYouthStatus ? "team_id = %d AND status = '1'" : "team_id = %d";
      $yRes = $db->querySelect('*', 'youthplayer', $yWhere . ' ORDER BY id ASC', array($clubId), 2000);
      $moved = 0;
      $skipped = 0;
      while ($yp = $yRes->fetch_array()) {
        $first = trim((string) ($yp['firstname'] ?? ''));
        $last = trim((string) ($yp['lastname'] ?? ''));
        $age = max(14, (int) ($yp['age'] ?? 17));
        if ($first === '' || $last === '') {
          $skipped++;
          continue;
        }
        $birthdayTs = strtotime('-' . $age . ' years', getNowAsTimestamp());
        $birthday = date('Y-m-d', $birthdayTs);
        $dupRes = $db->querySelect(
          'id',
          'spieler',
          "verein_id = %d AND vorname = '%s' AND nachname = '%s' AND geburtstag = '%s' AND status = '1'",
          array($reserveId, $first, $last, $birthday),
          1
        );
        $dup = $dupRes ? $dupRes->fetch_array() : null;
        if ($dupRes) { $dupRes->free(); }
        if ($dup) {
          $db->queryDelete('youthplayer', 'id = %d', (int) $yp['id']);
          $skipped++;
          continue;
        }

        $mainPos = trim((string) ($yp['position_main'] ?? ''));
        if ($mainPos === '') {
          $pos = (string) ($yp['position'] ?? 'Mittelfeld');
          if ($pos === 'Torwart') $mainPos = 'T';
          elseif ($pos === 'Abwehr') $mainPos = 'IV';
          elseif ($pos === 'Sturm') $mainPos = 'MS';
          else $mainPos = 'ZM';
        }
        $mv = max(1, (int) ($yp['marktwert'] ?? 0));
        if ($mv < 1) {
          $mv = max(10000, ((int) ($yp['strength'] ?? 20)) * 25000);
        }

        $cols = array(
          'verein_id' => $reserveId,
          'vorname' => $first,
          'nachname' => $last,
          'geburtstag' => $birthday,
          'age' => (string) $age,
          'position' => (string) ($yp['position'] ?? 'Mittelfeld'),
          'position_main' => $mainPos,
          'nation' => (string) ($yp['nation'] ?? ''),
          'groesse' => (int) (($yp['groesse'] ?? 0) > 0 ? $yp['groesse'] : mt_rand(165, 198)),
          'starker_fuss' => (string) ($yp['starker_fuss'] ?? 'rechts'),
          'w_frische' => (string) getConfig('youth_professionalmove_freshness'),
          'w_zufriedenheit' => (string) getConfig('youth_professionalmove_satisfaction'),
          'vertrag_gehalt' => (int) getConfig('youth_salary_per_strength') * max(1, (int) ($yp['strength'] ?? 20)),
          'vertrag_spiele' => (string) getConfig('youth_professionalmove_matches'),
          'vertrag_torpraemie' => '0',
          'marktwert' => $mv,
          'status' => '1'
        );
        if ($hasSpielerTeamType) {
          $cols['team_type'] = 'reserve';
        }

        if (class_exists('PlayerAttributeDefinitionService')) {
          $anchorStrength = max(1, min(99, (int) ($yp['strength'] ?? 20)));
          $pa = PlayerAttributeDefinitionService::generateSlotsInCorridor($mainPos, max(1, $anchorStrength - 6), min(99, $anchorStrength + 6));
          $cols = array_merge($cols, $pa);
          $drow = array_merge($cols, array('position_main' => $mainPos));
          $leg = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($drow);
          $cols['w_staerke'] = (string) $anchorStrength;
          $cols['w_technik'] = (string) ($leg['w_technik'] ?? 20);
          $cols['w_kondition'] = (string) ($leg['w_kondition'] ?? 20);
        } else {
          $cols['w_staerke'] = (string) max(1, (int) ($yp['strength'] ?? 20));
          $cols['w_technik'] = (string) max(1, min(99, (int) round(((int) ($yp['strength'] ?? 20)) * 0.95)));
          $cols['w_kondition'] = (string) max(1, min(99, (int) round(((int) ($yp['strength'] ?? 20)) * 0.9)));
        }

        $db->queryInsert($cols, 'spieler');
        $newSpielerId = (int) $db->getLastInsertedId();
        if ($newSpielerId > 0 && class_exists('KopfballStaerkeService')) {
          KopfballStaerkeService::applyToPlayerId($db, $newSpielerId);
        }
        $db->queryDelete('youthplayer', 'id = %d', (int) $yp['id']);
        $moved++;
      }
      if ($yRes) { $yRes->free(); }

      $detail = 'Verein: ' . escapeOutput((string) ($club['name'] ?? '')) .
        '<br>Reserve-Team-ID: ' . (int) $reserveId .
        '<br>U19 -> Reserve verschoben: ' . (int) $moved .
        '<br>Übersprungen/duplikatbereinigt: ' . (int) $skipped;
      echo createSuccessMessage('U19 in Reserve verschoben', $detail, true);
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
    } catch (\Throwable $e) {
      echo createErrorMessage(getMessage("transfermarkt_import_error_title"), htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), true);
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
    }
  }
}

elseif ($show == "tmsubimport") {
  $err = array();
  if ($admin['r_demo']) {
    $err[] = getMessage("validationerror_no_changes_as_demo");
  }
  $url = isset($_POST['tm_sub_url']) ? trim((string) $_POST['tm_sub_url']) : '';
  $clubId = isset($_POST['tm_sub_club_id']) ? (int) $_POST['tm_sub_club_id'] : 0;
  $leagueId = 0;
  if ($clubId < 1) $err[] = 'Ungültige Vereins-ID.';
  $clubTmId = '';
  if ($clubId > 0) {
    $clubLeagueRes = $db->querySelect('liga_id, transfermarkt_verein_id', 'verein', 'id = %d', array($clubId), 1);
    $clubLeagueRow = $clubLeagueRes ? $clubLeagueRes->fetch_array() : null;
    if ($clubLeagueRes) { $clubLeagueRes->free(); }
    $leagueId = (int) ($clubLeagueRow['liga_id'] ?? 0);
    $clubTmId = trim((string) ($clubLeagueRow['transfermarkt_verein_id'] ?? ''));
  }
  if (!strlen($url) && strlen($clubTmId)) {
    $url = 'https://www.transfermarkt.de/-/startseite/verein/' . rawurlencode($clubTmId);
  }
  if (!strlen($url)) {
    $err[] = 'Keine Transfermarkt-Hauptteam-URL vorhanden. Bitte URL eintragen oder transfermarkt_verein_id im Verein pflegen.';
  }
  if ($leagueId < 1) $err[] = 'Für den ausgewählten Verein konnte keine Ziel-Liga ermittelt werden.';

  $readTmSubSource = static function($field, $textField, array &$errors) {
    $text = isset($_POST[$textField]) ? trim((string) $_POST[$textField]) : '';
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
      return $text;
    }
    $uploadError = (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_OK) {
      $errors[] = 'Die Quelltextdatei konnte nicht hochgeladen werden (' . $field . ', Fehlercode ' . $uploadError . ').';
      return $text;
    }
    $size = (int) ($_FILES[$field]['size'] ?? 0);
    if ($size < 1 || $size > 5000000) {
      $errors[] = 'Die Quelltextdatei ' . $field . ' ist leer oder größer als 5 MB.';
      return $text;
    }
    $tmpName = (string) ($_FILES[$field]['tmp_name'] ?? '');
    $uploaded = strlen($tmpName) ? @file_get_contents($tmpName) : false;
    if ($uploaded === false || !strlen(trim((string) $uploaded))) {
      $errors[] = 'Die Quelltextdatei ' . $field . ' konnte nicht gelesen werden.';
      return $text;
    }
    return trim((string) $uploaded);
  };
  $sourceDumpU23 = $readTmSubSource('tm_sub_source_file_u23', 'tm_sub_source_dump_u23', $err);
  $sourceDumpU19 = $readTmSubSource('tm_sub_source_file_u19', 'tm_sub_source_dump_u19', $err);

  if (count($err)) {
    include("validationerror.inc.php");
  } else {
    try {
      @set_time_limit(0);
      @ini_set('max_execution_time', '0');
      @ignore_user_abort(true);
      if (function_exists('createInfoMessage')) {
        echo createInfoMessage('TM Subteam-Nachimport läuft...', '', true);
        teamsgenerator_tm_flush_output(true);
      }
      $options = array(
        'progress_output' => true,
        'download_portraits' => false,
        'remove_white_bg' => false,
        'check_duplicate_tm' => false,
        'check_duplicate_name' => false,
        'import_u23' => !empty($_POST['tm_sub_import_u23']),
        'import_u19' => !empty($_POST['tm_sub_import_u19']),
        'u23_url' => isset($_POST['tm_sub_u23_url']) ? trim((string) $_POST['tm_sub_u23_url']) : '',
        'u19_url' => isset($_POST['tm_sub_u19_url']) ? trim((string) $_POST['tm_sub_u19_url']) : '',
        'source_dump' => '',
        'source_dump_u23' => $sourceDumpU23,
        'source_dump_u19' => $sourceDumpU19,
      );
      $budget = isset($_POST['tm_sub_budget']) ? (int) $_POST['tm_sub_budget'] : 30000000;
      $result = TransfermarktImportService::importSubTeamsForExistingClub(
        $website, $db, $clubId, $url, $leagueId, $budget, $options
      );
      $u23 = isset($result['subteams']['u23']) ? $result['subteams']['u23'] : array();
      $u19 = isset($result['subteams']['u19']) ? $result['subteams']['u19'] : array();
      $u23Reason = isset($u23['message']) ? htmlspecialchars((string) $u23['message'], ENT_QUOTES, 'UTF-8') : '';
      $u19Reason = isset($u19['message']) ? htmlspecialchars((string) $u19['message'], ENT_QUOTES, 'UTF-8') : '';
      $u23Txt = (!empty($u23['imported']))
        ? ('[OK] U23/Reserve nachimportiert (Reserve-Team-ID ' . (int) $u23['team_id'] . ', Spieler: ' . (int) $u23['players_imported'] . ')')
        : ('[X] U23/Reserve nicht gefunden/importiert' . (strlen($u23Reason) ? (' [' . $u23Reason . ']') : ''));
      $u19Txt = (!empty($u19['imported']))
        ? ('[OK] U19 nachimportiert (Verein-ID ' . (int) $u19['team_id'] . ', Spieler: ' . (int) $u19['players_imported'] . ')')
        : ('[X] U19 nicht gefunden/importiert' . (strlen($u19Reason) ? (' [' . $u19Reason . ']') : ''));
      $detail = $u23Txt . '<br>' . $u19Txt;
      $anythingImported = !empty($u23['imported']) || !empty($u19['imported']);
      if ($anythingImported) {
        echo createSuccessMessage('TM Subteam-Nachimport abgeschlossen', $detail, true);
      } else {
        echo createErrorMessage('TM Subteam-Nachimport ohne Import', $detail, true);
      }
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
      teamsgenerator_tm_flush_output(true);
    } catch (\Throwable $e) {
      echo createErrorMessage(getMessage("transfermarkt_import_error_title"), htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), true);
      echo "<p>&raquo; <a href=\"?site=". $site ."\">". getMessage("back_label") . "</a></p>\n";
      teamsgenerator_tm_flush_output(true);
    }
  }
}

?>
