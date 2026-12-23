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

define('COOKIE_PREFIX', 'ws');

/**
 * Helps handling cookies.
 * 
 * @author Ingo Hofmann
 */
class CookieHelper {

	/**
	 * Whether the current request is served over HTTPS (incl. reverse-proxy hints).
	 */
	public static function isHttpsConnection() {
		if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
			return true;
		}
		if (isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443') {
			return true;
		}
		// Standard: X-Forwarded-Proto ignorieren. Manche Shared-Hoster (z. B. lima-city) setzen „https“,
		// obwohl der Browser per HTTP läuft — dann wäre Secure-Cookie gesetzt und wird nie mitgeschickt → kein Login.
		// Hinter echtem SSL-Terminator: in den Systemeinstellungen „trust_forwarded_https_proto“ aktivieren.
		if (function_exists('getConfig') && getConfig('trust_forwarded_https_proto', '0') === '1') {
			if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Apply path /, HttpOnly, SameSite=Lax, Secure on HTTPS — required for reliable cookies on mobile Safari/Chrome.
	 * Must run before session_start().
	 */
	public static function configureSessionCookie() {
		$secure = self::isHttpsConnection();
		if (PHP_VERSION_ID >= 70300) {
			session_set_cookie_params(array(
				'lifetime' => 0,
				'path' => '/',
				'domain' => '',
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax'
			));
		} else {
			session_set_cookie_params(0, '/', '', $secure, true);
		}
	}

	/**
	 * Remove the PHP session cookie at the browser (path must match configureSessionCookie).
	 */
	public static function expireSessionCookie() {
		$name = session_name();
		if (!strlen($name)) {
			return;
		}
		$secure = self::isHttpsConnection();
		if (PHP_VERSION_ID >= 70300) {
			setcookie($name, '', array(
				'expires' => time() - 3600,
				'path' => '/',
				'domain' => '',
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax'
			));
		} else {
			setcookie($name, '', time() - 3600, '/', '', $secure, true);
		}
	}

	/**
	 * Creates new cookie.
	 * 
	 * @param string $name cookie name (without application prefix).
	 * @param string $value cookie value.
	 * @param string|NULL $lifetimeInDays lifetime in days or NULL if it shall expire after user session.
	 */
	public static function createCookie($name, $value, $lifetimeInDays = null) {
		$expiry = ($lifetimeInDays != null) ? time() + 86400 * $lifetimeInDays : 0;
		$secure = self::isHttpsConnection();
		if (PHP_VERSION_ID >= 70300) {
			setcookie(COOKIE_PREFIX . $name, $value, array(
				'expires' => $expiry,
				'path' => '/',
				'domain' => '',
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax'
			));
		} else {
			setcookie(COOKIE_PREFIX . $name, $value, $expiry, '/', '', $secure, true);
		}
	}
	
	/**
	 * 
	 * @param string $name cookie name (without application prefix)
	 * @return NULL|sring Cookie value or NULL if there is no cookie with specified name.
	 */
	public static function getCookieValue($name) {
		if (!isset($_COOKIE[COOKIE_PREFIX . $name])) {
			return null;
		}
		
		return $_COOKIE[COOKIE_PREFIX . $name];
	}
	
	/**
	 * Deletes cookie with specified name.
	 * 
	 * @param string $name cookie name  (without application prefix).
	 */
	public static function destroyCookie($name) {
		$secure = self::isHttpsConnection();
		if (PHP_VERSION_ID >= 70300) {
			setcookie(COOKIE_PREFIX . $name, '', array(
				'expires' => time() - 86400,
				'path' => '/',
				'domain' => '',
				'secure' => $secure,
				'httponly' => true,
				'samesite' => 'Lax'
			));
		} else {
			setcookie(COOKIE_PREFIX . $name, '', time() - 86400, '/', '', $secure, true);
		}
		unset($_COOKIE[COOKIE_PREFIX . $name]);
	}
	
}
?>