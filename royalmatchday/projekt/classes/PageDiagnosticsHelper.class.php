<?php
/******************************************************
 * Frontend page diagnostics: redirect flash messages, visible errors instead of WSOD.
 ******************************************************/

class PageDiagnosticsHelper {

	const SESSION_FRONT_MESSAGES = 'ows_pending_front_messages';
	const SESSION_PAGE_ERROR = 'ows_page_error';

	/**
	 * @param WebSoccer $websoccer
	 */
	public static function stashFrontMessagesForRedirect(WebSoccer $websoccer) {
		$out = array();
		foreach ($websoccer->getFrontMessages() as $msg) {
			if ($msg instanceof FrontMessage) {
				$out[] = array(
					'type' => $msg->type,
					'title' => $msg->title,
					'message' => $msg->message,
				);
			}
		}
		if (count($out)) {
			$_SESSION[self::SESSION_FRONT_MESSAGES] = $out;
		}
	}

	/**
	 * @param WebSoccer $websoccer
	 */
	public static function restoreFrontMessages(WebSoccer $websoccer) {
		if (empty($_SESSION[self::SESSION_FRONT_MESSAGES]) || !is_array($_SESSION[self::SESSION_FRONT_MESSAGES])) {
			return;
		}
		foreach ($_SESSION[self::SESSION_FRONT_MESSAGES] as $row) {
			if (!is_array($row) || empty($row['type'])) {
				continue;
			}
			$websoccer->addFrontMessage(new FrontMessage(
				(string) $row['type'],
				(string) ($row['title'] ?? ''),
				(string) ($row['message'] ?? '')
			));
		}
		unset($_SESSION[self::SESSION_FRONT_MESSAGES]);
	}

	/**
	 * @param Throwable $e
	 * @param string $pageId
	 * @return string reference code (8 chars)
	 */
	public static function recordPageError(Throwable $e, $pageId = '') {
		$code = self::logError($e, (string) $pageId);
		$showDetail = self::shouldShowTechnicalDetails();
		$_SESSION[self::SESSION_PAGE_ERROR] = array(
			'code' => $code,
			'title' => function_exists('getMessage') ? getMessage('errorpage_title') : 'Fehler',
			'message' => $showDetail
				? (get_class($e) . ': ' . $e->getMessage())
				: (function_exists('getMessage') && function_exists('hasMessage') && hasMessage('match_live_page_error_generic')
					? getMessage('match_live_page_error_generic', $code)
					: ('Technischer Fehler. Referenz: ' . $code)),
			'detail' => $showDetail ? ($e->getFile() . ':' . $e->getLine()) : '',
			'page' => (string) $pageId,
		);
		return $code;
	}

	public static function logError(Throwable $e, string $pageId): string {
		$code = strtoupper(substr(md5($pageId . '|' . microtime(true) . '|' . $e->getMessage()), 0, 8));
		$logLine = date('Y-m-d H:i:s') . ' [' . $code . '] page=' . $pageId . ' '
			. get_class($e) . ': ' . $e->getMessage() . "\n"
			. $e->getFile() . ':' . $e->getLine() . "\n"
			. $e->getTraceAsString() . "\n---\n";
		$logDir = defined('BASE_FOLDER') ? (BASE_FOLDER . '/generated') : (__DIR__ . '/../generated');
		if (!is_dir($logDir)) {
			@mkdir($logDir, 0755, true);
		}
		$logPath = $logDir . '/live_page_errors.log';
		if (class_exists('LogFileUtil', true)) {
			LogFileUtil::append($logPath, $logLine);
		} else {
			@file_put_contents($logPath, $logLine, FILE_APPEND | LOCK_EX);
		}

		return $code;
	}

	/**
	 * @return array<string,string>|null
	 */
	public static function consumePageError() {
		if (empty($_SESSION[self::SESSION_PAGE_ERROR]) || !is_array($_SESSION[self::SESSION_PAGE_ERROR])) {
			return null;
		}
		$err = $_SESSION[self::SESSION_PAGE_ERROR];
		unset($_SESSION[self::SESSION_PAGE_ERROR]);
		return $err;
	}

	/**
	 * @return bool
	 */
	public static function shouldShowTechnicalDetails() {
		if (defined('DEBUG') && DEBUG) {
			return true;
		}
		if (isset($_REQUEST['show_errors']) && (string) $_REQUEST['show_errors'] === '1') {
			return true;
		}
		if (function_exists('getConfig') && trim((string) getConfig('frontend_show_fatal_errors', '0')) === '1') {
			return true;
		}
		global $website;
		if (isset($website) && is_object($website) && method_exists($website, 'getUser')) {
			$user = $website->getUser();
			if ($user && method_exists($user, 'isAdmin') && $user->isAdmin()) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Emit minimal HTML when PHP fatals before normal layout (WSOD).
	 *
	 * @param array<string,mixed>|null $err
	 */
	public static function renderFatalHtml($err = null) {
		if (headers_sent()) {
			return;
		}
		$code = is_array($err) && isset($err['code']) ? (string) $err['code'] : 'FATAL';
		$title = is_array($err) && isset($err['title']) ? (string) $err['title'] : 'Seitenfehler';
		$message = is_array($err) && isset($err['message']) ? (string) $err['message'] : 'Die Seite konnte nicht geladen werden.';
		$detail = is_array($err) && isset($err['detail']) ? (string) $err['detail'] : '';
		http_response_code(500);
		header('Content-Type: text/html; charset=utf-8');
		echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>';
		echo '<style>body{font-family:system-ui,sans-serif;background:#1a1d24;color:#eee;margin:0;padding:24px}'
			. '.box{max-width:720px;margin:40px auto;background:#2b303b;border:1px solid #c0392b;border-radius:8px;padding:20px}'
			. 'code{background:#111;padding:2px 8px;border-radius:4px}pre{white-space:pre-wrap;word-break:break-word;font-size:13px}</style></head><body>';
		echo '<div class="box"><h1 style="margin-top:0">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>';
		echo '<p><strong>Referenz:</strong> <code>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</code></p>';
		echo '<pre>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</pre>';
		if (strlen($detail)) {
			echo '<pre style="opacity:.85">' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</pre>';
		}
		echo '<p style="opacity:.8;font-size:14px">Details stehen in <code>generated/live_page_errors.log</code> auf dem Server. '
			. 'Zum Debuggen die URL mit <code>&amp;show_errors=1</code> aufrufen.</p>';
		echo '<p><a href="javascript:history.back()" style="color:#7fdbff">Zurück</a></p></div></body></html>';
	}

	/**
	 * @param array{type?:int,message?:string,file?:string,line?:int} $phpErr
	 */
	public static function recordShutdownFatal(array $phpErr) {
		$ex = new ErrorException(
			(string) ($phpErr['message'] ?? 'Fatal error'),
			0,
			(int) ($phpErr['type'] ?? E_ERROR),
			(string) ($phpErr['file'] ?? ''),
			(int) ($phpErr['line'] ?? 0)
		);
		$code = self::recordPageError($ex, (string) (function_exists('getPageId') ? getPageId() : ''));
		self::renderFatalHtml(isset($_SESSION[self::SESSION_PAGE_ERROR]) ? $_SESSION[self::SESSION_PAGE_ERROR] : array('code' => $code));
		unset($_SESSION[self::SESSION_PAGE_ERROR]);
	}
}
