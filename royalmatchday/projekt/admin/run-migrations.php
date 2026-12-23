<?php
/**
 * run-migrations.php — Standalone Migrations-Runner
 * ===================================================
 * Hochladen nach: websoccer/admin/run-migrations.php
 * Direktaufruf:   https://konzeptfmo.4lima.de/admin/run-migrations.php
 *
 * Kein AdminCenter-Framework, kein Twig, kein CSS/JS-Loading.
 * Lädt nur die minimale Bootstrap-Kette und führt eine Migration aus.
 * Selbst-refreshend bis alle Migrationen durch sind.
 */
@ini_set('display_errors', '1');
@ini_set('memory_limit', '512M');  // Liveticker-Migrationen brauchen viel RAM
error_reporting(E_ALL);
@set_time_limit(55);

define('BASE_FOLDER', __DIR__ . '/..');
define('OWSPRO_ADMIN_SESSION', true);

// Minimales Bootstrap
require_once BASE_FOLDER . '/admin/config/global.inc.php';
require_once BASE_FOLDER . '/admin/functions.inc.php';

// Session & Login prüfen
session_name('owspro_admin');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

if (!SecurityUtil::isAdminLoggedIn()) {
    header('Location: login.php?forwarded=1');
    exit;
}

// Admin laden
$result = $db->querySelect('*', 'admin', 'id = %d', $_SESSION['userid']);
$admin  = $result->fetch_array();
$result->free();

if (empty($admin['r_admin'])) {
    die('<p style="color:red;font-family:sans-serif">Kein Zugriff — nur für Administratoren.</p>');
}

// Token (stündlich gültig, Session-gebunden)
$token   = hash_hmac('sha256', 'rmig:' . date('YmdH') . ':' . session_id(), 'rmig7k');
$prevTok = hash_hmac('sha256', 'rmig:' . date('YmdH', time() - 3600) . ':' . session_id(), 'rmig7k');
$run     = isset($_GET['run'])
    && (hash_equals($token, (string)($_GET['t'] ?? ''))
        || hash_equals($prevTok, (string)($_GET['t'] ?? '')));

$done  = null;
$error = null;

if ($run) {
    try {
        $adminId = (int)($admin['id'] ?? 0);
        $done    = DatabaseMigrationService::migrateNext($db, $adminId);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Status
$report  = DatabaseMigrationService::getReport($db);
$summary = $report['summary'];
$pending = (int)($summary['pending'] ?? 0);
$total   = (int)($summary['total']   ?? 0);
$applied = $total - $pending;
$pct     = $total > 0 ? round($applied / $total * 100) : 100;
$finished = ($pending === 0);

$nextUrl = 'run-migrations.php?run=1&t=' . urlencode($token);
$esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Konzept FM · Batch-Migration</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:32px 20px;background:#071326;color:#F5F8FF;font-family:system-ui,sans-serif}
h1{font-size:1.4rem;margin:0 0 6px;color:#54B6F5}
.sub{color:#A9BCD4;font-size:.9rem;margin:0 0 24px}
.card{background:#102743;border:1px solid #294D75;border-radius:8px;padding:24px;max-width:640px}
.stat{display:flex;gap:32px;margin-bottom:20px;flex-wrap:wrap}
.stat-n{font-size:2rem;font-weight:700;line-height:1}
.stat-l{font-size:.8rem;color:#A9BCD4;margin-top:2px}
.bar-wrap{background:#071326;border-radius:6px;height:26px;overflow:hidden;margin-bottom:20px}
.bar{background:linear-gradient(90deg,#22C78A,#54B6F5);height:26px;border-radius:6px;display:flex;align-items:center;justify-content:flex-end;padding-right:10px;font-size:.82rem;color:#071326;font-weight:700;transition:width .4s;min-width:40px}
.ok{color:#22C78A;font-size:1.1rem;font-weight:700;margin-bottom:12px}
.err{background:#1a0a0e;border:1px solid #E34B62;border-radius:4px;padding:10px 14px;color:#E34B62;font-size:.85rem;margin-bottom:16px;word-break:break-word}
.last{color:#22C78A;font-size:.85rem;margin-bottom:14px}
.info{color:#A9BCD4;font-size:.85rem;margin-bottom:14px}
.cd{color:#F2B84B;font-weight:700}
a.btn{display:inline-block;background:#315FCC;color:#fff;padding:9px 22px;border-radius:5px;text-decoration:none;font-size:.9rem;margin-right:8px;margin-top:8px}
a.btn:hover{background:#20456E}
a.btn.sec{background:#294D75}
a.btn.danger{background:#E34B62}
</style>
</head>
<body>
<h1>⚙ Konzept FM · Batch-Migration</h1>
<p class="sub">Standalone Runner · Keine AdminCenter-Abhängigkeiten</p>

<div class="card">
<?php if ($finished): ?>
  <p class="ok">✓ Alle <?= $total ?> Migrationen erfolgreich angewendet!</p>
  <p class="info">Datenbank ist aktuell. Du kannst diese Datei jetzt per FTP löschen.</p>
  <a class="btn" href="index.php?site=database-migrations">Migrationsübersicht im AdminCenter</a>

<?php else: ?>
  <div class="stat">
    <div><div class="stat-n" style="color:#22C78A"><?= $applied ?></div><div class="stat-l">Angewendet</div></div>
    <div><div class="stat-n" style="color:#F2B84B"><?= $pending ?></div><div class="stat-l">Ausstehend</div></div>
    <div><div class="stat-n"><?= $total ?></div><div class="stat-l">Gesamt</div></div>
  </div>
  <div class="bar-wrap"><div class="bar" style="width:<?= max($pct,3) ?>%"><?= $pct ?>%</div></div>

  <?php if ($error): ?>
    <div class="err">⚠ Fehler: <?= $esc($error) ?></div>
    <p class="info">Diese Migration konnte nicht ausgeführt werden. Manuell im <a href="index.php?site=database-migrations" style="color:#54B6F5">AdminCenter</a> weitermachen.</p>
    <a class="btn danger" href="<?= $esc($nextUrl) ?>">Nächste Migration versuchen</a>
  <?php else: ?>
    <?php if ($done !== null): ?>
      <p class="last">✓ Zuletzt ausgeführt: <strong><?= $esc($done['id']) ?></strong></p>
    <?php endif; ?>
    <p class="info">Nächste Migration in <span class="cd" id="cd">1</span> Sek. …</p>
    <script>
    var n=1,el=document.getElementById('cd');
    var t=setInterval(function(){n--;if(el)el.textContent=n;if(n<=0){clearInterval(t);location.href=<?= json_encode($nextUrl) ?>;}},1000);
    </script>
    <a class="btn" href="<?= $esc($nextUrl) ?>">▶ Sofort weiter</a>
    <a class="btn sec" href="index.php?site=database-migrations">Übersicht</a>
  <?php endif; ?>

<?php endif; ?>
</div>
</body>
</html>
