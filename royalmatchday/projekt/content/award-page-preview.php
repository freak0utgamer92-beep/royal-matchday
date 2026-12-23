<?php

require_once BASE_FOLDER.'/classes/services/FmtvAwardTestStudio.class.php';
require_once BASE_FOLDER.'/classes/services/RmdAwardPagePreview.class.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: text/html; charset=utf-8');
$previewPage=$_GET['page']??'';
if (($_GET['award_preview']??null)!=='1' || !in_array($previewPage,RmdAwardPagePreview::PAGES,true)) {
    http_response_code(404);
    echo 'Diese Award-Testseite ist nicht verfügbar.';
    return;
}
if (!FmtvAwardTestStudio::canUseFrontend($db,$website->getUser())) {
    http_response_code(403);
    echo 'Bitte mit einem berechtigten Administrator-Konto in der Spielwelt anmelden.';
    return;
}
if ($_SERVER['REQUEST_METHOD']==='POST' && $previewPage==='awards-center' && !isset($_GET['action']) && !isset($_POST['action'])) {
    $awardId=filter_var($_POST['award_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    try {
        $_SESSION['rmd_award_preview_message']=['ok'=>true,'text'=>RmdAwardPagePreview::vote($_POST)];
    } catch (InvalidArgumentException $exception) {
        $_SESSION['rmd_award_preview_message']=['ok'=>false,'text'=>$exception->getMessage()];
    }
    header('Location: '.$website->getInternalUrl('awards-center','award_preview=1&id='.(int)$awardId),true,303);
    return;
}
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
    http_response_code(405);
    header('Allow: GET, HEAD'.($previewPage==='awards-center'?', POST':''));
    return;
}

setPageId($previewPage);
if ($website instanceof WebSoccer) $website->setPageId($previewPage);
require_once BASE_FOLDER.'/classes/services/NavigationCenterService.class.php';
try {
    $parameters['navigationCenter']=NavigationCenterService::frontend($db,$website,$i18n,$page,$previewPage);
} catch (Throwable $exception) {
    error_log('Award preview navigation: '.$exception->getMessage());
    $parameters['navigationCenter']=['settings'=>[],'top'=>[],'left'=>[],'mobileTop'=>[],'mobileLeft'=>[]];
}
$parameters['breadcrumbItems']=BreadcrumbBuilder::getBreadcrumbItems($website,$i18n,$page,$previewPage);
$previewModel=RmdAwardPagePreview::model($db,$previewPage,array_filter($_GET,'is_string'));
if ($previewPage==='player' && isset($_GET['id'])) {
    $id=filter_var($_GET['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $selected=$id ? RmdAwardPagePreview::profilePlayers($db,'',$id) : [];
    if (!$selected) {
        http_response_code(404);
        $previewModel['previewPlayerError']='Der ausgewählte Spieler wurde nicht gefunden. Bitte wähle einen Spieler aus der Liste.';
        unset($previewModel['previewContext']['id']);
    } else {
        $model=new PlayerDetailsWithDependenciesModel($db,$i18n,$website);
        $profile=$model->getTemplateParameters();
        $previewModel=RmdAwardPagePreview::applyPlayerPreview($previewModel,$profile,$selected[0]);
    }
}
if ($previewPage==='awards-center') {
    $previewModel['award_preview_message']=$_SESSION['rmd_award_preview_message']??null;
    unset($_SESSION['rmd_award_preview_message']);
}
$viewHandler=new ViewHandler($website,$db,$i18n,$page,$block);
echo $viewHandler->handlePage($previewPage,$parameters,$previewModel);
