<?php

define('BASE_FOLDER', __DIR__);
// The frontend bootstrap may emit whitespace or diagnostics.
ob_start();
require BASE_FOLDER.'/frontbase.inc.php';

$product = filter_input(INPUT_GET, 'product', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
$club = filter_input(INPUT_GET, 'club', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$revision = $_GET['v'] ?? '';
$user = $website->getUser();
$image = is_int($product) && is_int($club) && is_string($revision) && (int)$user->id>0
    && $club === (int)$user->getClubId($website, $db)
    ? FanshopMediaService::read($db, $club, $product, $revision, (int)$user->id) : null;

ob_end_clean();
header('Cache-Control: private, no-store');
if (!$image) {
    http_response_code(404);
    exit;
}
header('Content-Type: '.$image['mime']);
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Content-Length: '.strlen($image['image']));
echo $image['image'];

