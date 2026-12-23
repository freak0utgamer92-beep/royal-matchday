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
 * Updates user's own account profile and settings.
 */
class SaveProfileController implements IActionController {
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

		$user = $this->_websoccer->getUser();

		$columns = array();

		// save new password
		if ($parameters["newpassword"] != null) {

			// always create new salt (in order to invalid old cookies)
			$salt = SecurityUtil::generatePasswordSalt();
			$hashedPassword = SecurityUtil::hashPassword($parameters["newpassword"], $salt);

			$columns["passwort_salt"] = $salt;
			$columns["passwort"] = $hashedPassword;
		}

		$emailChangePending = false;

		// handle new e-mail
		if ($parameters["newemail"] != null) {

			$activationKey = SecurityUtil::generatePassword();

			$columns["schluessel"] = $activationKey;
			$columns["status"] = 2;
			$columns["email"] = $parameters["newemail"];
			$user->email = $parameters["newemail"];

			// send e-mail
			$querystr = "key=" . $columns["schluessel"] ."&userid=" . $user->id;
			$tplparameters["activationlink"] = getInternalActionUrl("activate", $querystr, "activate-user", TRUE);

			$emailChangePending = true;
			try {
				EmailHelper::sendSystemEmailFromTemplate($this->_websoccer, $this->_i18n,
					$user->email,
					getMessage("activation_changedemail_subject"),
					"changed_email_activation",
					$tplparameters);

				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING,
						getMessage("profile_changedemail_message_title"),
						getMessage("profile_changedemail_message_content")));
			} catch (Exception $e) {
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,
						getMessage("profile_changedemail_send_failed_title"),
						getMessage("profile_changedemail_send_failed_content")));
				error_log('OpenWebSoccer profile: changed e-mail activation failed for user ' . (int) $user->id . ': ' . $e->getMessage());
			}

		}

		$columns["name"] = $parameters["realname"];
		$columns["wohnort"] = $parameters["place"];
		$columns["land"] = $parameters["country"];
		$columns["beruf"] = $parameters["occupation"];
		$columns["interessen"] = $parameters["interests"];
		$columns["lieblingsverein"] = $parameters["favorite_club"];
		$columns["homepage"] = $parameters["homepage"];
		$columns["c_hideinonlinelist"] = $parameters["c_hideinonlinelist"];

		if ($parameters["birthday"]) {
			$dateObj = DateTime::createFromFormat(getConfig("date_format"), $parameters["birthday"]);
			if ($dateObj instanceof DateTime) {
				$columns["geburtstag"] = $dateObj->format("Y-m-d");
			}
		}

		// update record
		if (count($columns)) {
			$fromTable = "user";
			$whereCondition = "id = %d";
			$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $user->id);
		}

		// success message
		if (!$emailChangePending) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
					getMessage("saved_message_title"),""));
		}

		return "profile";
	}

}

?>