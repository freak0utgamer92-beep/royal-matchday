<?php
/******************************************************
 * Optional request timing + SQL profiling (frontend only when enabled in settings).
 * Activate: Admin → Einstellungen → request_profiler_enabled = Ja, request_profiler_secret setzen (mind. 8 Zeichen),
 * dann im Browser z. B. ?ws_reqprof=DEIN_SECRET anhängen (setzt 2h-Cookie). Mit ?ws_reqprof=0 Cookie löschen.
 ******************************************************/

class RequestProfiler {

	private static $_active = false;
	private static $_startedAt = 0.0;
	private static $_queries = array();
	private static $_pageId = '';

	/**
	 * Call from frontbase after frontend config is loaded (getConfig available).
	 */
	public static function bootstrap() {
		self::$_active = self::_computeActive();
		if (!self::$_active) {
			return;
		}
		self::$_startedAt = microtime(true);
		if (isset($_GET['page']) && is_scalar($_GET['page'])) {
			self::$_pageId = (string) $_GET['page'];
		}
	}

	public static function isActive() {
		return self::$_active;
	}

	/**
	 * DbConnection::executeQuery calls this when profiling is on.
	 *
	 * @param string $sql
	 * @param float $seconds
	 */
	public static function recordQuery($sql, $seconds) {
		if (!self::$_active) {
			return;
		}
		$sql = (string) $sql;
		if (strlen($sql) > 600) {
			$sql = substr($sql, 0, 600) . '…';
		}
		self::$_queries[] = array(
			'sql' => $sql,
			'ms' => (float) $seconds * 1000.0,
		);
		if (count(self::$_queries) > 200) {
			array_shift(self::$_queries);
		}
	}

	/**
	 * Append fixed debug bar to full HTML pages (not AJAX JSON).
	 *
	 * @param string $html
	 * @param string $pageId
	 * @return string
	 */
	public static function appendHtmlFooter($html, $pageId = '') {
		if (!self::$_active || isAjaxRequest()) {
			return $html;
		}
		$pageId = $pageId !== '' ? $pageId : self::$_pageId;
		$totalMs = (microtime(true) - self::$_startedAt) * 1000.0;
		$sumDb = 0.0;
		foreach (self::$_queries as $q) {
			$sumDb += $q['ms'];
		}
		$nq = count(self::$_queries);
		$slow = self::$_queries;
		usort($slow, function ($a, $b) {
			if ($a['ms'] === $b['ms']) {
				return 0;
			}
			return ($a['ms'] < $b['ms']) ? 1 : -1;
		});
		$slow = array_slice($slow, 0, 12);

		$nFiles = count(get_included_files());
		$memMb = memory_get_peak_usage(true) / 1048576.0;
		$phpSapi = PHP_SAPI;
		$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';

		$gap = max(0.0, $totalMs - $sumDb);
		$dbPct = $totalMs > 0.01 ? round(100.0 * $sumDb / $totalMs) : 0;
		$phpPct = $totalMs > 0.01 ? max(0, 100 - $dbPct) : 0;

		$rows = '';
		foreach ($slow as $row) {
			$rows .= '<tr><td style="padding:2px 6px;white-space:nowrap">' . sprintf('%.1f', $row['ms']) . ' ms</td>'
				. '<td style="padding:2px 6px;font-family:monospace;font-size:10px;word-break:break-all">'
				. htmlspecialchars($row['sql'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
		}

		$panel = '<div id="ws-request-profiler" style="position:fixed;left:0;right:0;bottom:0;max-height:42vh;overflow:auto;'
			. 'z-index:99999;background:#1a1a1a;color:#eee;font:12px/1.35 sans-serif;border-top:3px solid #c9a227;'
			. 'box-shadow:0 -4px 16px rgba(0,0,0,.45)">'
			. '<div style="padding:8px 12px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;border-bottom:1px solid #333">'
			. '<strong style="color:#c9a227">WS Profiler</strong>'
			. '<span>Seite: <code>' . htmlspecialchars($pageId !== '' ? $pageId : '(?)', ENT_QUOTES, 'UTF-8') . '</code></span>'
			. '<span>Gesamt: <strong>' . sprintf('%.0f', $totalMs) . ' ms</strong></span>'
			. '<span>SQL: <strong>' . sprintf('%.0f', $sumDb) . ' ms</strong> (' . $nq . ' Queries, ca. ' . $dbPct . '%)</span>'
			. '<span>PHP/sonst: ca. <strong>' . sprintf('%.0f', $gap) . ' ms</strong> (~' . $phpPct . '%)</span>'
			. '<span>RAM peak: ' . sprintf('%.2f', $memMb) . ' MB</span>'
			. '<span>Includes: ' . (int) $nFiles . '</span>'
			. '<span>SAPI: ' . htmlspecialchars($phpSapi, ENT_QUOTES, 'UTF-8') . '</span>'
			. '<span>Host: ' . htmlspecialchars($host, ENT_QUOTES, 'UTF-8') . '</span>'
			. '<span style="opacity:.85">Hinweis: große Lücke PHP↔SQL → Twig/externe URLs/Logik; hohe SQL-Zeit → DB/Indizes.</span>'
			. '<span style="opacity:.75">Zeitbasis: ab Ende des Frontend-Config-Loads (ohne allerfrühestes PHP-Bootstrap).</span>'
			. '</div>'
			. '<table style="width:100%;border-collapse:collapse"><thead><tr style="background:#222">'
			. '<th style="text-align:left;padding:4px 6px;width:90px">Zeit</th><th style="text-align:left;padding:4px 6px">SQL (Auszug)</th></tr></thead>'
			. '<tbody>' . $rows . '</tbody></table>'
			. '</div>';

		if (preg_match('/<\/body>/i', $html)) {
			return preg_replace('/<\/body>/i', $panel . '</body>', $html, 1);
		}
		return $html . $panel;
	}

	private static function _computeActive() {
		if ((int) getConfig('request_profiler_enabled', 0) !== 1) {
			return false;
		}
		$secret = trim((string) getConfig('request_profiler_secret', ''));
		if (strlen($secret) < 8) {
			return false;
		}
		$token = self::_cookieToken($secret);

		if (isset($_GET['ws_reqprof']) && (string) $_GET['ws_reqprof'] === '0') {
			self::_clearCookie();
			return false;
		}
		if (isset($_GET['ws_reqprof']) && (string) $_GET['ws_reqprof'] === $secret) {
			self::_setCookie($token);
			return true;
		}
		if (isset($_COOKIE['ws_reqprof']) && (string) $_COOKIE['ws_reqprof'] === $token) {
			return true;
		}
		return false;
	}

	private static function _cookieToken($secret) {
		$salt = 'owspro_reqprof_v1';
		if (function_exists('hash')) {
			return hash('sha256', $secret . '|' . $salt);
		}
		return substr(sha1($secret . '|' . $salt), 0, 40);
	}

	private static function _setCookie($value) {
		$exp = time() + 7200;
		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
		if (PHP_VERSION_ID >= 70300) {
			setcookie('ws_reqprof', $value, array(
				'expires' => $exp,
				'path' => '/',
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			));
		} else {
			setcookie('ws_reqprof', $value, $exp, '/', '', $secure, true);
		}
		$_COOKIE['ws_reqprof'] = $value;
	}

	private static function _clearCookie() {
		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
		if (PHP_VERSION_ID >= 70300) {
			setcookie('ws_reqprof', '', array(
				'expires' => time() - 3600,
				'path' => '/',
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			));
		} else {
			setcookie('ws_reqprof', '', time() - 3600, '/', '', $secure, true);
		}
		unset($_COOKIE['ws_reqprof']);
	}
}
