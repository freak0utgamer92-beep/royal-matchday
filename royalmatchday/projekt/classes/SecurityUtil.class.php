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
class SecurityUtil{
	static function hashPassword($password,$salt){
		return hash('sha256',$salt.hash('sha256',$password));}
	static function isAdminLoggedIn(){
		// Do not bind admin session to User-Agent: iOS Safari (and "Desktop-Website") can vary the UA string
		// between requests, which previously caused immediate logout / endless login loops on phones.
		if (!isset($_SESSION['userid'])) {
			return false;
		}
		$uid = (int) $_SESSION['userid'];
		if ($uid < 1) {
			return false;
		}
		if (!isset($_SESSION['valid'])) {
			return false;
		}
		$v = $_SESSION['valid'];
		return ($v === 1 || $v === true || $v === '1');
	}
	static function logoutAdmin(){
		$_SESSION=[];
		CookieHelper::destroyCookie(RmdIngameAdmin::LINK_COOKIE);
		CookieHelper::expireSessionCookie();
		session_destroy();}
	static function generatePassword(){
		$chars='abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789%!=?';
		return substr(str_shuffle($chars),0,8);}
	static function generatePasswordSalt(){
		return substr(self::generatePassword(),0,4);}
	static function generateSessionToken($userId, $salt){
		$useragent=(isset($_SESSION['HTTP_USER_AGENT']))?$_SESSION['HTTP_USER_AGENT']:'n.a.';
		return md5($salt.$useragent.$userId);}
	static function loginFrontUserUsingApplicationSession(WebSoccer $websoccer,$userId){
		$_SESSION['frontuserid']=$userId;
		unset($_SESSION['office_previous_login'],$_SESSION['office_club_previous']);
		// false: keep old session row until GC — some handlers + Safari are flaky with delete_old_session on regenerate
		if (function_exists('session_regenerate_id')) {
			@session_regenerate_id(false);
		}
		// Last login IP for admin duplicate-IP checks (user.ip / user.ip_time).
		try {
			$uid = (int) $userId;
			if ($uid > 0) {
				$rawIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
				if ($rawIp !== '' && class_exists('DbConnection')) {
					$db = DbConnection::getInstance();
					$previous = $db->querySelect('ip_time','user','id=%d',$uid,1);
					$_SESSION['office_previous_login']=(int)($previous->fetch_array()['ip_time']??0);
					$previous->free();
					$ip = substr(trim($rawIp), 0, 25);
					if ($ip !== '' && function_exists('getNowAsTimestamp')) {
						$db->queryUpdate(
							array('ip' => $ip, 'ip_time' => (string) getNowAsTimestamp()),
							'user',
							'id = %d',
							$uid
						);
						// Append-only log for admin duplicate-IP history (generated/user_login_ip.log).
						$logPath = dirname(__FILE__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'generated' . DIRECTORY_SEPARATOR . 'user_login_ip.log';
						$line = $uid . "\t" . $ip . "\t" . (string) time() . "\n";
						@file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
					}
				}
			}
		} catch (Exception $e) {
			// non-fatal
		}
		$userProvider=new SessionBasedUserAuthentication($websoccer);
		$userProvider->verifyAndUpdateCurrentUser($websoccer->getUser());}
}
