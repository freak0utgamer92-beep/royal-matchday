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

// Robust fatal-error reporting for AJAX calls.
// Some hosts return HTTP 500 with empty body; ensure we still return a JSON payload.
@ob_start();
@ini_set('display_errors', '0');

register_shutdown_function(function () {
	$err = error_get_last();
	if (!$err) {
		return;
	}
	$type = isset($err['type']) ? (int) $err['type'] : 0;
	$fatalTypes = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
	if (!in_array($type, $fatalTypes, true)) {
		return;
	}

	// Clean any partial output.
	while (ob_get_level() > 0) {
		@ob_end_clean();
	}

	$msg = 'AJAX fatal error: ' . (isset($err['message']) ? $err['message'] : 'unknown') .
		' in ' . (isset($err['file']) ? $err['file'] : 'unknown') .
		':' . (isset($err['line']) ? $err['line'] : '0');

	@header('Content-type: application/json; charset=utf-8');
	echo json_encode(array(
		'messages' => $msg,
		'content' => '<div class="alert alert-error"><strong>AJAX fatal</strong><br>' .
			htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</div>'
	));
});

/*
 * Calls an action and/or renders a block. Accepts request parameters:
 * 		action: ID of action to execute.
 * 		block: ID of block to render.
 * 		contentonly: If "1", not a JSON string, but the rendered block will be printed.
 *
 * Result is by default a JSON string with an object having two properties: messages (front messages); content (HTML to display).
 * However, if request parameter "contentonly=1" is provided, then only the HTML to display will be delivered.
 */

define('BASE_FOLDER', __DIR__);

require(BASE_FOLDER . '/frontbase.inc.php');

setAjaxRequest(TRUE);

$output['messages'] = '';
$output['content'] = '';
$viewHandler = null;
$ajaxBlockRenderFailed = false;

header('Content-type: application/json; charset=utf-8');

// do not provide anything in offline mode for public users.
// Admin preview sessions (AdminCenter -> Website) must still receive AJAX data
// so live games, push widgets and dynamic blocks stay testable during maintenance.
$ajaxOfflineAllowed = !empty($_SESSION['admin_preview_until']) && (int) $_SESSION['admin_preview_until'] >= time();
if (getConfig('offline') !== 'offline' || $ajaxOfflineAllowed) {

	$parameters = array();
	$validationMessages = null;

	// handle action
	$actionId = $website->getRequestParameter(PARAM_ACTION);
	if ($actionId !== NULL) {
		try {
			ActionHandler::handleAction($website, $db, $i18n, $actionId);
		} catch (ValidationException $ve) {
			$validationMessages = $ve->getMessages();

			$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,
					getMessage('validation_error_box_title'),
					getMessage('validation_error_box_message')));
		} catch (Exception $e) {
			$message=$e->getMessage();
			if ($e instanceof mysqli_sql_exception || str_starts_with($message,'Database Query Error:')) {
				$reference=PageDiagnosticsHelper::logError($e,'ajax/action/'.(string)$actionId);
				$message='Die Aktion konnte nicht abgeschlossen werden. Fehlerreferenz '.$reference.'.';
			}
			$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,
					getMessage('errorpage_title'),
					$message));
		}
	}

	$viewHandler = new ViewHandler($website, $db, $i18n, $page, $block, $validationMessages);

	try {

		// get and render target block
		$blockId = $website->getRequestParameter(PARAM_BLOCK);
		if (strlen((string) $blockId) && isset($block[$blockId])) {
			// Page-Kontext setzen (z. B. match / youth-match), damit Links & Skin-Logik wie beim Voll-Seitenaufruf funktionieren.
			$pageIdForBlock = $website->getRequestParameter(PARAM_PAGE);
			if ($pageIdForBlock !== NULL && strlen((string) $pageIdForBlock)) {
				setPageId($pageIdForBlock);
			}
			$output['content'] = $viewHandler->renderBlock($blockId, json_decode($block[$blockId], TRUE), $parameters);
		} else if (strlen((string) $blockId)) {
			$ajaxBlockRenderFailed = true;
			$msg = 'AJAX block not found: ' . $blockId;
			$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, getMessage('errorpage_title'), $msg));
			$output['messages'] = $msg;
			$output['content'] = '<div class="alert alert-error"><strong>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</strong></div>';
		} else {
			// get and render page
			$pageId = $website->getRequestParameter(PARAM_PAGE);
			if ($pageId != null) {
				setPageId($pageId);
				$output['content'] = $viewHandler->handlePage($pageId, $parameters);
			}
		}

	} catch (Throwable $e) {
		$ajaxBlockRenderFailed = true;
		$website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,
				getMessage('errorpage_title'),
				$e->getMessage()));
		$output['messages'] = $e->getMessage();
		$output['content'] = '<div class="alert alert-error"><strong>AJAX render failed</strong><br>' .
			htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
	}

}

if ($website->getRequestParameter('contentonly')) {
	echo isset($output['content']) ? $output['content'] : '';
} elseif ($viewHandler instanceof ViewHandler && isset($block['messagesblock']) && !$ajaxBlockRenderFailed) {
		try {
			$output['messages'] = $viewHandler->renderBlock('messagesblock', json_decode($block['messagesblock'], TRUE));
		} catch (Throwable $e) {
			$output['messages'] = $e->getMessage();
		}
		echo json_encode($output);
} else {
		echo json_encode($output);
}
?>
