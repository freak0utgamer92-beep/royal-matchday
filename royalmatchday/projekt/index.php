<?php
/******************************************************
 * Main frontend controller for Football-To-Glory.
 ******************************************************/

define('BASE_FOLDER', __DIR__);

// Keep bootstrap output out of binary media responses.
$publicMediaBuffer = null;
if (($_GET['page'] ?? null) === 'public-media') {
    $publicMediaBuffer = ob_get_level();
    ob_start();
}

// Optional diagnostics for a server that hides PHP errors. Never enable this
// permanently; append show_errors=1 only while diagnosing an installation.
$showErrors = isset($_REQUEST['show_errors']) && (string) $_REQUEST['show_errors'] === '1';
if ($showErrors) {
	@ini_set('display_errors', '1');
	@ini_set('display_startup_errors', '1');
	@error_reporting(E_ALL);
}

register_shutdown_function(function() use ($showErrors) {
	$error = error_get_last();
	if (!$error || !in_array((int) $error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) return;
	if (class_exists('PageDiagnosticsHelper')) {
		PageDiagnosticsHelper::recordShutdownFatal($error);
		return;
	}
	if ($showErrors && !headers_sent()) {
		http_response_code(500);
		header('Content-Type: text/plain; charset=utf-8');
		echo "FATAL ERROR\n" . (string) $error['message'] . "\n\n" . (string) $error['file'] . ':' . (int) $error['line'];
	}
});

include BASE_FOLDER . '/frontbase.inc.php';

if (class_exists('PageDiagnosticsHelper')) PageDiagnosticsHelper::restoreFrontMessages($website);

$isOffline = false;
if (getConfig('offline') === 'offline') {
	$isOffline = true;
} else {
	$offlineTimeSpansConfig = (string) getConfig('offline_times');
	if ($offlineTimeSpansConfig !== '') {
		$now = getNowAsTimestamp();
		foreach (explode(',', $offlineTimeSpansConfig) as $timeSpan) {
			$elements = explode('-', trim($timeSpan));
			if (count($elements) !== 2) throw new Exception('Configuration error: Recurring offline mode time span must have a format like 15:00-17:00.');
			$from = strtotime('today ' . trim($elements[0]));
			$to = strtotime('today ' . trim($elements[1]));
			if ($from <= $now && $now <= $to) { $isOffline = true; break; }
		}
	}
}

if ($isOffline) {
	http_response_code(503);
	$parameters['frontend_offline'] = true;
	$parameters['offline_message'] = nl2br(getConfig('offline_text'));
	$parameters['offline_image'] = getConfig('offline_image','');
	echo getTemplateEngine($i18n)->loadTemplate('views/offline')->render($parameters);
	exit;
}

if (array_key_exists('award_preview',$_GET)) {
	require BASE_FOLDER.'/content/award-page-preview.php';
	exit;
}

// Check once per session whether the manager earned a membership badge.
if (!isset($_SESSION['badgechecked']) && $website->getUser()->getRole() == ROLE_USER
		&& $website->getUser()->getClubId($website, $db)) {
	$userId = (int) $website->getUser()->id;
	$result = $db->querySelect('datum_anmeldung', 'user', 'id = %d', $userId);
	$userInfo = $result ? $result->fetch_array() : null;
	if ($result) $result->free();
	if ($userInfo && !empty($userInfo['datum_anmeldung'])) {
		$days = round((getNowAsTimestamp() - (int) $userInfo['datum_anmeldung']) / 86400);
		BadgesDataService::awardBadgeIfApplicable($website, $db, $userId, 'membership_since_x_days', $days);
	}
	$_SESSION['badgechecked'] = 1;
}

$pageId = $website->getRequestParameter(PARAM_PAGE);
$legacyMatchId = $pageId === 'livematch' ? filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : false;
if (in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true) && $legacyMatchId && !$website->getRequestParameter(PARAM_ACTION)) {
	header('Location: '.$website->getInternalUrl('match','id='.$legacyMatchId));
	exit;
}
if (in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true) && !$website->getRequestParameter(PARAM_ACTION)
    && in_array($pageId,['today-in-ftg','public-world'],true) && ($target=FootballPortalRoutes::legacy($pageId,$_GET))) {
    header('Location: '.$website->getInternalUrl($target[0],http_build_query($target[1])));
    exit;
}
$pageId = PageIdRouter::getTargetPageId($website, $i18n, $pageId);
setPageId($pageId);
$validationMessages = null;
$parameters['publicWebsiteCsrf'] = PublicWebsiteEnrollment::token();

$actionId = $website->getRequestParameter(PARAM_ACTION);
if ($actionId !== null) {
	try {
		$targetId = ActionHandler::handleAction($website, $db, $i18n, $actionId);
		if ($targetId !== null) $pageId = $targetId;
	} catch (ValidationException $e) {
		$validationMessages = $e->getMessages();
		$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, getMessage('validation_error_box_title'), getMessage('validation_error_box_message')));
	} catch (Throwable $e) {
		$message=$e->getMessage();
		if ($e instanceof mysqli_sql_exception || str_starts_with($message,'Database Query Error:')) {
			$reference=PageDiagnosticsHelper::logError($e,'frontend/action/'.(string)$actionId);
			$message='Die Aktion konnte nicht abgeschlossen werden. Fehlerreferenz '.$reference.'.';
		}
		$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,getMessage('errorpage_title'),$message));
	}
}

// The guest website uses its own layout and only exposes explicitly public data.
$isGuest = $website->getUser()->getRole() == ROLE_GUEST;
$requested = (string) $website->getRequestParameter(PARAM_PAGE);
$publicPages = PublicWebsiteEnrollment::PAGES;
$publicRoute = null;
$authTemplates = ['register','register-success','activate-user','forgot-password','imprint','termsandconditions','help-center'];
if ($isGuest && $pageId === 'login') {
    $publicRoute = 'public-login';
} elseif ($isGuest && $pageId === 'home') {
    $publicRoute = 'public-home';
} elseif ($isGuest && $pageId === 'freeclubs') {
    $publicRoute = 'public-clubs';
} elseif (in_array($pageId,$publicPages,true) && ($pageId===$requested || $pageId==='public-directory')) {
    $publicRoute = $pageId;
} elseif ($isGuest && in_array($pageId,$authTemplates,true)) {
    $publicRoute = 'public-auth';
}
if ($publicRoute !== null) {
    require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
    if ($publicRoute !== 'public-media') header('Content-Type: text/html; charset=utf-8');
    if ($publicRoute === 'public-auth') {
        setPageId($pageId);
        $handler = new ViewHandler($website,$db,$i18n,$page,$block,$validationMessages);
        $parameters['publicAuthShell'] = true;
        if ($pageId==='register') {
            $registrationMode = PublicWebsiteEnrollment::mode(new PublicWebsiteService($db,$website));
            $parameters['publicWebsiteInvitation'] = $registrationMode==='beta';
            $parameters['publicWebsiteWish'] = !empty($_SESSION['public_club_wish']);
            if (!PublicWebsiteEnrollment::open($registrationMode)) {
                $publicAuthContent = '<section class="pw-panel pw-auth"><h1>Registrierung</h1><p>Neue Konten können derzeit nicht erstellt werden.</p>';
                if ($registrationMode==='waitlist') {
                    $publicAuthContent .= '<a class="pw-button pw-primary" href="'.PublicWebsiteService::escape($website->getInternalUrl('public-interest')).'">Zur Interessentenliste</a>';
                }
                $publicAuthContent .= '</section>';
            }
        }
        $publicAuthContent ??= $handler->handlePage($pageId,$parameters);
        $publicAuthTitle = [
            'register'=>'Registrieren','register-success'=>'Registrierung','activate-user'=>'Konto aktivieren',
            'forgot-password'=>'Passwort vergessen','imprint'=>'Impressum','termsandconditions'=>'Nutzungsbedingungen','help-center'=>'Hilfe & Kontakt',
        ][$pageId];
    }
    require BASE_FOLDER.'/content/public-website.php';
    exit;
}
// Navigation visibility is independent of direct page access.
// Their normal page roles are still enforced by ViewHandler.
setPageId($pageId);
try {
    require_once BASE_FOLDER.'/classes/services/NavigationCenterService.class.php';
    $parameters['navigationCenter']=NavigationCenterService::frontend($db,$website,$i18n,$page,$pageId);
} catch (Throwable $error) {
    error_log('NavigationCenter: '.$error->getMessage());
    $parameters['navigationCenter']=['settings'=>[],'top'=>[],'left'=>[],'mobileTop'=>[],'mobileLeft'=>[]];
}
$parameters['breadcrumbItems'] = BreadcrumbBuilder::getBreadcrumbItems($website, $i18n, $page, $pageId);
header('Content-Type: text/html; charset=utf-8');
$viewHandler = new ViewHandler($website, $db, $i18n, $page, $block, $validationMessages);
try {
	$html = $viewHandler->handlePage($pageId, $parameters);
	if ($html === '' || $html === null) throw new Exception('Die Seite "' . (string) $pageId . '" lieferte keine Ausgabe.');
	echo $html;
} catch (AccessDeniedException $e) {
	if ($website->getUser()->getRole() == ROLE_GUEST) {
		$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, $e->getMessage(), ''));
        require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
        $publicRoute = 'public-login';
        require BASE_FOLDER.'/content/public-website.php';
	} else {
		renderFtgErrorPage($i18n, $viewHandler, $e->getMessage(), $parameters, 403);
	}
} catch (mysqli_sql_exception $e) {
    error_log('Frontend-Datenbankfehler ['.$pageId.']: '.$e->getMessage());
    renderFtgErrorPage($i18n, $viewHandler, 'Die Seite konnte gerade nicht geladen werden.', $parameters, 500);
} catch (Throwable $e) {
    if (str_starts_with($e->getMessage(),'Database Query Error:')) {
        error_log('Frontend-Datenbankfehler ['.$pageId.']: '.$e->getMessage());
        renderFtgErrorPage($i18n, $viewHandler, 'Die Seite konnte gerade nicht geladen werden.', $parameters, 500);
        return;
    }
	if ($showErrors) throw $e;
	$status = $e->getMessage() === getMessage(MSG_KEY_ERROR_PAGENOTFOUND) ? 404 : 500;
	renderFtgErrorPage($i18n, $viewHandler, $e->getMessage(), $parameters, $status);
}

function renderFtgErrorPage($i18n, $viewHandler, $message, $parameters, int $status) {
	http_response_code($status);
	$parameters['title'] = getMessage('errorpage_title');
	$parameters['message'] = (string) $message;
	echo getTemplateEngine($i18n, $viewHandler)->loadTemplate('error')->render($parameters);
}
