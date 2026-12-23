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

/**
 * Validates registation form and creates a new (disabled) user in DB.
 */
class RegisterFormController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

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

		// registration enabled?
        $portal = new PublicWebsiteService($this->_db,$this->_websoccer);
        $mode = PublicWebsiteEnrollment::mode($portal);
		if (!PublicWebsiteEnrollment::open($mode)) {
			throw new Exception(getMessage("registration_disabled"));
		}

		// illegal user name? (in_array: array_search(…) ist bei Index 0 falsch-negativ)
		$illegalUsernames = explode(",", strtolower(str_replace(", ", ",", getConfig("illegal_usernames"))));
		if (in_array(strtolower($parameters["nick"]), $illegalUsernames, true)) {
			throw new Exception(getMessage("registration_illegal_username"));
		}

		// repeated e-mail correct?
		if ($parameters["email"] !== $parameters["email_repeat"]) {
			throw new Exception(getMessage("registration_repeated_email_notmatching"));
		}

		// repeated password correct?
		if ($parameters["pswd"] !== $parameters["pswd_repeat"]) {
			throw new Exception(getMessage("registration_repeated_password_notmatching"));
		}

		// check captcha
		if (getConfig("register_use_captcha")
				&& strlen(getConfig("register_captcha_publickey"))
				&& strlen(getConfig("register_captcha_privatekey"))) {

			include_once(BASE_FOLDER . "/lib/recaptcha/recaptchalib.php");

			$captchaResponse = recaptcha_check_answer(getConfig("register_captcha_privatekey"),
                                $_SERVER["REMOTE_ADDR"],
                                $_POST["recaptcha_challenge_field"],
                                $_POST["recaptcha_response_field"]);
			if (!$captchaResponse->is_valid) {
				throw new Exception(getMessage("registration_invalidcaptcha"));
			}
		}

		$columns = "COUNT(*) AS hits";
		$fromTable = "user";

		// check maximum number of users
		$maxNumUsers = (int)getConfig("max_number_of_users");
		if ($maxNumUsers > 0) {
			$wherePart = "status = 1";
			$result = $this->_db->querySelect($columns, $fromTable, $wherePart);
			$rows = $result->fetch_array();
			$result->free();

			if ($rows["hits"] >= $maxNumUsers) {
				throw new Exception(getMessage("registration_max_number_users_exceeded"));
			}
		}

        return PublicWebsiteEnrollment::withRegistrationLock($portal,$parameters,
            fn()=>$this->_register($parameters,$fromTable,$portal,$mode));
    }

    private function _register(array $parameters, string $fromTable, PublicWebsiteService $portal, string $mode): string {
        $columns = "COUNT(*) AS hits";
		// check if e-mail or user exists
		$wherePart = "UPPER(nick) = '%s' OR UPPER(email) = '%s'";
		$result = $this->_db->querySelect($columns, $fromTable, $wherePart, array(strtoupper($parameters["nick"]), strtoupper($parameters["email"])));
		$rows = $result->fetch_array();
		$result->free();
		if ($rows["hits"]) {
			throw new Exception(getMessage("registration_user_exists"));
		}

        $clubWish = max(0,(int) ($_SESSION['public_club_wish'] ?? 0));
        $confirm = $mode!=='inherit' || ($clubWish && $portal->tableExists('public_site_claims'));
        if ($confirm) {
            $this->_db->connection->begin_transaction();
            try {
                if ($mode==='beta') PublicWebsiteEnrollment::invite($portal,(string) ($_POST['public_invite'] ?? ''));
                $activation = bin2hex(random_bytes(32));
                $newUserId = $this->_createUser($parameters,$fromTable,substr($activation,0,10));
                $portal->execute("INSERT INTO public_site_activation (user_id,digest,expires_at) VALUES (?,?,?)",
                    [$newUserId,hash('sha256',$activation),time()+7*86400]);
                if (in_array($mode,['beta','open_beta'],true)) {
                    $portal->execute("INSERT INTO public_site_beta_users (user_id) VALUES (?)",[$newUserId]);
                }
                if ($clubWish && (!in_array($mode,['beta','open_beta'],true)
                    || in_array($clubWish,array_map('intval',$portal->settings()['project']['beta_clubs'] ?? []),true))) {
                    $portal->execute("INSERT INTO public_site_claims (user_id,club_id) VALUES (?,?)",[$newUserId,$clubWish]);
                }
                if (class_exists('ManagerReferralService')) {
                    ManagerReferralService::attachReferralOnRegistration($this->_db,$newUserId,(string) ($parameters['ref'] ?? ''));
                }
                $url = PublicWebsiteEnrollment::absolute($this->_websoccer,'activate-user',
                    ['action'=>'activate','userid'=>$newUserId,'key'=>$activation]);
                EmailHelper::sendSystemEmail($this->_websoccer,$parameters['email'],getConfig('projectname').' – Benutzerkonto bestätigen',
                    "Bestätige deine E-Mail-Adresse, um dein Konto freizuschalten:\n".$url);
                $this->_db->connection->commit();
            } catch (Throwable $e) {
                $this->_db->connection->rollback();
                throw new RuntimeException('Die Registrierung konnte nicht abgeschlossen werden. Prüfe bei geschlossener Beta deinen Einladungscode.');
            }
            unset($_SESSION['public_club_wish']);
            $this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'E-Mail bestätigen',
                'Wir haben dir einen Aktivierungslink für dein neues Konto geschickt.'));
            return 'register-success';
        }
		$newUserId = $this->_createUser($parameters, $fromTable);
		if ($newUserId > 0) {
			if (class_exists('ManagerReferralService')) {
				$ref = isset($parameters['ref']) ? (string) $parameters['ref'] : '';
				ManagerReferralService::attachReferralOnRegistration($this->_db, $newUserId, $ref);
			}
			SecurityUtil::loginFrontUserUsingApplicationSession($this->_websoccer, $newUserId);
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("register-success_message_title"),
			getMessage("register-success_message_content")));

		return (strlen($this->_websoccer->getUser()->username)) ? "office" : "enter-username";
	}

	private function _createUser($parameters, $fromTable, string $activation = '') {
		$dbcolumns = array();

		$dbcolumns["nick"] = $parameters["nick"];
		$dbcolumns["email"] = strtolower($parameters["email"]);
		$dbcolumns["passwort_salt"] = SecurityUtil::generatePasswordSalt();
		$dbcolumns["passwort"] = SecurityUtil::hashPassword($parameters["pswd"], $dbcolumns["passwort_salt"]);
		$dbcolumns["datum_anmeldung"] = getNowAsTimestamp();
		$dbcolumns["schluessel"] = $activation ?: str_replace("&", "_", SecurityUtil::generatePassword());
		$dbcolumns["status"] = $activation ? 2 : 1;
		$dbcolumns["lang"] = $this->_i18n->getCurrentLanguage();

		if (getConfig("premium_initial_credit")) {
			$dbcolumns["premium_balance"] = getConfig("premium_initial_credit");
		}

		$this->_db->queryInsert($dbcolumns, $fromTable);

        $newuser = ['id'=>(int) $this->_db->getLastInsertedId()];
        if ($activation) return $newuser['id'];

		// trigger plug-ins
		$event = new UserRegisteredEvent($this->_websoccer, $this->_db, $this->_i18n,
				$newuser["id"], $dbcolumns["nick"], $dbcolumns["email"]);
		PluginMediator::dispatchEvent($event);

		return (int) $newuser["id"];
	}
}

?>