<?php
/**
 * migrate-batch.php — Batch-Migration für lima-city Shared Hosting
 * Hochladen nach: websoccer/admin/pages/migrate-batch.php
 * Navigation:     Wartung & Entwicklerwerkzeuge → Datenbank → Batch-Migration
 */

if (!$admin['r_admin'] && !$admin['r_demo']) {
    throw new Exception('Kein Zugriff.');
}

// === Konfiguration ===
$batchSize  = 1;  // 1 Migration pro Request — sicherster Modus für Shared Hosting
$autoReload = 1;  // Sekunden zwischen Batches

// === CSRF-Token (GET-basiert, stündlich gültig) ===
$token   = hash_hmac('sha256', 'mb:' . date('YmdH') . ':' . session_id(), 'mbtkn9');
$prevTok = hash_hmac('sha256', 'mb:' . date('YmdH', time() - 3600) . ':' . session_id(), 'mbtkn9');
$run     = isset($_GET['run'])
    && (hash_equals($token, (string)($_GET['token'] ?? ''))
        || hash_equals($prevTok, (string)($_GET['token'] ?? '')));

$done  = [];
$error = null;

// === Shutdown-Handler: zeigt Fehler auch bei Fatal/Timeout ===
register_shutdown_function(function() {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        echo '<div style="background:var(--ac-error-bg);border:1px solid var(--ac-red);border-radius:4px;padding:12px 16px;margin-top:12px;color:var(--ac-error-text);font-size:.85rem">'
            . '⚠ PHP-Fehler: ' . htmlspecialchars($e['message'], ENT_QUOTES, 'UTF-8')
            . ' (Zeile ' . (int)$e['line'] . ')</div>';
        echo '<p style="color:var(--ac-muted);font-size:.85rem">Diese Migration konnte nicht ausgeführt werden. '
            . '<a href="index.php?site=database-migrations" style="color:#54B6F5">Migrationsübersicht öffnen</a> '
            . 'und manuell mit "Nächste Migration" fortfahren.</p>';
    }
    echo '</div>'; // .mb schließen
});

// === Migration ausführen ===
if (!$admin['r_demo'] && $run) {
    @set_time_limit(45);
    $adminId = isset($admin['id']) ? (int)$admin['id'] : 0;
    try {
        $result = DatabaseMigrationService::migrateNext($db, $adminId);
        if ($result !== null) {
            $done[] = $result['id'];
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// === Status abfragen ===
$report   = DatabaseMigrationService::getReport($db);
$summary  = $report['summary'];
$pending  = (int)($summary['pending'] ?? 0);
$total    = (int)($summary['total']   ?? 0);
$applied  = $total - $pending;
$pct      = $total > 0 ? round($applied / $total * 100) : 100;
$finished = ($pending === 0);

$nextUrl = 'index.php?site=migrate-batch&run=1&token=' . urlencode($token);
$esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

?>
<style>
.mb{background:var(--ac-card);border:1px solid var(--ac-border);border-radius:8px;padding:28px;max-width:700px}
.mb h2{margin-top:0;color:var(--ac-muted);font-size:1.35rem}
.mb-meta{color:var(--ac-muted);font-size:.9rem;margin:4px 0 16px}
.mb-bar-wrap{background:var(--ac-card);border-radius:6px;height:24px;margin:0 0 18px;overflow:hidden}
.mb-bar{background:var(--ac-raised);height:24px;border-radius:6px;transition:width .4s ease;display:flex;align-items:center;justify-content:flex-end;padding-right:10px;font-size:.8rem;color:var(--ac-text);font-weight:bold;white-space:nowrap;min-width:36px}
.mb-last{font-size:.83rem;color:var(--ac-muted);margin:0 0 14px}
.mb-err{color:var(--ac-muted);background:var(--ac-card);border:1px solid var(--ac-border);border-radius:4px;padding:10px 14px;margin-bottom:14px;font-size:.88rem}
.mb-ok-box{color:var(--ac-muted);font-size:1.1rem;font-weight:bold;margin-bottom:12px}
.mb-btn{display:inline-block;background:var(--ac-raised);color:var(--ac-muted);border:none;border-radius:5px;padding:9px 22px;font-size:.92rem;cursor:pointer;text-decoration:none;margin-right:8px}
.mb-btn:hover{background:var(--ac-card);color:var(--ac-muted)}
.mb-cd{color:var(--ac-muted);font-weight:bold}
</style>

<div class="mb">
<h2>⚙ Batch-Migration</h2>

<?php if ($finished): ?>
  <p class="mb-ok-box">✓ Alle <?= $total ?> Migrationen erfolgreich angewendet.</p>
  <p class="mb-meta">Datenbank ist aktuell. Du kannst diese Seite jetzt schließen.</p>
  <a class="btn btn-secondary" href="index.php?site=database-migrations">Migrationsübersicht</a>

<?php else: ?>
  <p class="mb-meta">
    Angewendet: <strong style="color:#F5F8FF"><?= $applied ?></strong> / <?= $total ?>
    &nbsp;·&nbsp; Noch ausstehend: <strong style="color:#F2B84B"><?= $pending ?></strong>
  </p>
  <div class="mb-bar-wrap">
    <div class="mb-bar" style="width:<?= max($pct, 3) ?>%"><?= $pct ?>%</div>
  </div>

  <?php if ($error): ?>
    <div class="mb-err">⚠ Fehler: <?= $esc($error) ?></div>
    <a class="btn btn-secondary" href="<?= $esc($nextUrl) ?>">Nächste Migration trotzdem versuchen</a>
    <a class="btn btn-secondary" href="index.php?site=database-migrations">Übersicht öffnen</a>
  <?php else: ?>
    <?php if (!empty($done)): ?>
      <p class="mb-last">✓ Zuletzt: <strong><?= $esc($done[0]) ?></strong></p>
    <?php endif; ?>
    <p class="mb-meta">Nächste Migration in <span class="mb-cd" id="mbcd"><?= $autoReload ?></span> Sek. …</p>
    <script>
    (function(){
      var n=<?= (int)$autoReload ?>, el=document.getElementById('mbcd');
      var t=setInterval(function(){
        n--; if(el)el.textContent=n;
        if(n<=0){ clearInterval(t); location.href=<?= json_encode($nextUrl) ?>; }
      },1000);
    })();
    </script>
    <a class="btn btn-secondary" href="<?= $esc($nextUrl) ?>">▶ Sofort weiter</a>
    <a class="btn btn-secondary" href="index.php?site=database-migrations">Übersicht</a>
  <?php endif; ?>

<?php endif; ?>

<?php /* shutdown handler schließt .mb */ ?>
