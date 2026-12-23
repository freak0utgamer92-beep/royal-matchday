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
define("SLEEP_SECONDS_ON_FAILURE", 5);
define("REMEMBERME_COOKIE_LIFETIME_DAYS", 30);

/**
 * Signs in user by either e-mail or user name and password.
 */
class FormLoginController implements IActionController {
	private $_i18n;
	private $_db;
	private $_websoccer;

	/**
	 * Creates new instance.
	 * @param I18n $i18n Messages context.
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 */
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {

		$loginMethodClass = getConfig("login_method");
		if (!class_exists($loginMethodClass)) {
			throw new Exception("Login method class does not exist: " . $loginMethodClass);
		}

		$loginMethod = new $loginMethodClass($this->_websoccer, $this->_db);

		// sign in with configured primary login type
		if (getConfig("login_type") == "email") {
			$userId = $loginMethod->authenticateWithEmail($parameters["loginstr"], $parameters["loginpassword"]);

			// sign in with user name
		} else {
			$userId = $loginMethod->authenticateWithUsername($parameters["loginstr"], $parameters["loginpassword"]);
		}

		// Fallback: accept the other login type as well to avoid lockouts after config changes.
		if (!$userId) {
			if (getConfig("login_type") == "email") {
				$userId = $loginMethod->authenticateWithUsername($parameters["loginstr"], $parameters["loginpassword"]);
			} else {
				$userId = $loginMethod->authenticateWithEmail($parameters["loginstr"], $parameters["loginpassword"]);
			}
		}

		// sign in failed
		if (!$userId) {
			sleep(SLEEP_SECONDS_ON_FAILURE);
			throw new ApplicationValidationException(getMessage("formlogin_invalid_data"));
		}

		SecurityUtil::loginFrontUserUsingApplicationSession($this->_websoccer, $userId);

		if (class_exists('ManagerActivityService')) {
			ManagerActivityService::recordDailyLogin($this->_websoccer, $this->_db, (int) $userId);
			if (class_exists('ManagerReferralService')) {
				ManagerReferralService::tryQualifyReferral($this->_websoccer, $this->_db, (int) $userId);
			}
		}

		// Drop stale "remember me" cookie unless user opted in (otherwise mobile keeps auto-login as previous account).
		if (!isset($parameters["rememberme"]) || (int) $parameters["rememberme"] !== 1) {
			CookieHelper::destroyCookie("user");
		}

		// "remember me"
		if (isset($parameters["rememberme"]) && $parameters["rememberme"] == 1) {

			$fromTable = "user";
			$whereCondition = "id = %d";
			$parameter = $userId;

			// get password salt
			$result = $this->_db->querySelect("passwort_salt", $fromTable, $whereCondition, $parameter);
			$saltinfo = $result->fetch_array();
			$result->free();

			$salt = $saltinfo["passwort_salt"];
			if (!strlen($salt)) {
				$salt = SecurityUtil::generatePasswordSalt();
			}

			$sessionToken = SecurityUtil::generateSessionToken($userId, $salt);
			$columns = array("tokenid" => $sessionToken, "passwort_salt" => $salt);

			$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameter);

			CookieHelper::createCookie("user", $sessionToken, REMEMBERME_COOKIE_LIFETIME_DAYS);
		}

        $portal = new PublicWebsiteService($this->_db,$this->_websoccer);
        if (strlen($this->_websoccer->getUser()->username) && $portal->tableExists('public_site_claims')) {
            $wish = $portal->rows('SELECT club_id FROM public_site_claims WHERE user_id='.(int) $userId)[0] ?? [];
            if ($wish && !$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db)) {
                $_SESSION['public_confirmed_wish'] = (int) $wish['club_id'];
                return 'public-directory';
            }
        }
		return (strlen($this->_websoccer->getUser()->username)) ? "office" : "enter-username";
	}

}

?>
