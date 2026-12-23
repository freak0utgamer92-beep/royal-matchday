<?php

if (empty($admin['r_admin']) || !empty($admin['r_demo'])) {
    http_response_code(403);
    exit;
}
if ($_SERVER['REQUEST_METHOD']!=='POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$filters=['site'=>'fmtv'];
foreach (['foto_liga','foto_suche','foto_fehlt','foto_nominierte','foto_seite'] as $key) {
    if (is_string($_GET[$key]??null)) $filters[$key]=mb_substr($_GET[$key],0,80);
}
$returnUrl='index.php?'.http_build_query($filters).'#fmtv-award-portraits';
try {
    $submitted=$_POST['award_photo_csrf']??null;
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH']??0)>0) {
        throw new InvalidArgumentException('Der Server hat die Upload-Daten nicht angenommen. Bitte ein kleineres Bild auswählen.');
    }
    if ($acCsrf==='' || !is_string($submitted) || !hash_equals($acCsrf,$submitted)) {
        throw new InvalidArgumentException('Die Formularbestätigung ist ungültig. Bitte das Bild hier erneut auswählen.');
    }
    $player=filter_var($_POST['player_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$player) throw new InvalidArgumentException('Spieler nicht gefunden.');
    FmtvAwardPortrait::save($db,$player,$_FILES['award_portrait']??[],$acId);
    $_SESSION['fmtv_portrait_feedback']=['notice'=>'Award-Foto gespeichert. Es steht auch für kommende Galas bereit.'];
} catch (InvalidArgumentException $exception) {
    $_SESSION['fmtv_portrait_feedback']=['error'=>$exception->getMessage()];
} catch (Throwable $exception) {
    error_log('fmTV award photo upload: '.$exception->getMessage());
    $_SESSION['fmtv_portrait_feedback']=['error'=>'Das Award-Foto konnte nicht gespeichert werden.'];
}
header('Location: '.$returnUrl,true,303);
