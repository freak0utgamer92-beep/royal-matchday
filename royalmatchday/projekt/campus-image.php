<?php

define('BASE_FOLDER',__DIR__);
require BASE_FOLDER.'/frontbase.inc.php';

$id = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$id || !CampusCenterService::ready($db)) {
    http_response_code(404);
    exit;
}
$manager = (int)$website->getUser()->id;
$image=CampusCenterMedia::readImage($db,$id,$manager,isset($_GET['thumb']));
if ($image === null) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/webp');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: '.strlen($image));
echo $image;

