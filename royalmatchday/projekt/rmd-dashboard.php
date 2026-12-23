<?php
define('BASE_FOLDER', __DIR__);
require BASE_FOLDER.'/frontbase.inc.php';
require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

try {
    $user = (int)$website->getUser()->id;
    if (!$user) {
        http_response_code(401);
        echo json_encode(['error'=>'Bitte anmelden.']);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action']??'') === 'spotlight') {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $spotlight = RmdSpotlightService::visible($db,$website,RmdSpotlightService::currentClub($db,$website));
        $version = hash('sha256',serialize($spotlight));
        $html = null;
        if ($version !== ($_GET['version']??'') && $spotlight) {
            $html = $website->getTemplateEngine($i18n)->loadTemplate('blocks/rmd_spotlight')->render([
                'home_spotlight'=>$spotlight,'home_now'=>getNowAsTimestamp()
            ]);
        }
        echo json_encode(['version'=>$version,'changed'=>$version!==($_GET['version']??''),'html'=>$html],JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $csrf = $_SESSION['rmd_dashboard_csrf'] ??= bin2hex(random_bytes(24));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrf, (string)($_POST['csrf']??''))) {
            http_response_code(403);
            throw new InvalidArgumentException('Die Sitzung ist abgelaufen.');
        }
        if (($_POST['action']??'') === 'dismiss') {
            $club = RmdSpotlightService::currentClub($db,$website);
            foreach (RmdSpotlightService::visible($db,$website,$club) as $row) {
                if ((int)$row['id'] !== (int)($_POST['id']??0) || empty($row['dismissible']) || (int)$row['priority']===2) continue;
                RmdSpotlightService::query($db, 'INSERT INTO rmd_spotlight_dismissal (user_id,spotlight_id,revision) VALUES (?,?,?) ON DUPLICATE KEY UPDATE revision=VALUES(revision)', [$user,(int)$row['id'],(int)$row['revision']]);
                echo json_encode(['ok'=>true]);
                exit;
            }
            throw new InvalidArgumentException('Diese Meldung kann nicht ausgeblendet werden.');
        }
        $hidden = json_decode((string)($_POST['hidden']??''), true);
        if (!is_array($hidden)) throw new InvalidArgumentException('Ungültige Widget-Auswahl.');
        $hidden = array_values(array_filter(RmdSpotlightService::WIDGETS, static function ($id) use ($hidden) {
            return in_array($id,$hidden,true);
        }));
        RmdSpotlightService::query($db, 'INSERT INTO rmd_dashboard_preference (user_id,hidden_widgets) VALUES (?,?) ON DUPLICATE KEY UPDATE hidden_widgets=VALUES(hidden_widgets)', [$user,json_encode($hidden)]);
        echo json_encode(['hidden'=>$hidden]);
        exit;
    }
    echo json_encode(['csrf'=>$csrf,'hidden'=>RmdSpotlightService::hiddenWidgets($db,$user)]);
} catch (InvalidArgumentException $e) {
    if (http_response_code()<400) http_response_code(422);
    echo json_encode(['error'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('RMD Dashboard: '.$e->getMessage());
    http_response_code(503);
    echo json_encode(['error'=>'Die Einstellungen sind derzeit nicht verfügbar.']);
}
