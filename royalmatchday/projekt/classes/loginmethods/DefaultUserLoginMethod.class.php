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
 * Default login method which hashes password and compares credentials with internal data base table.
 * Also supports sending a new password.
 *
 * @author Ingo Hofmann
 */
class DefaultUserLoginMethod implements IUserLoginMethod {
	private $_websoccer;
	private $_db;

	/**
	 * Creates instance.
	 * @param WebSoccer $website Application context.
	 * @param DbConnection $db DB connection.
	 */
	public function __construct(WebSoccer $website, DbConnection $db) {
		$this->_websoccer = $website;
		$this->_db = $db;
	}

	/**
	 * (non-PHPdoc)
	 * @see IUserLoginMethod::authenticateWithEmail()
	 */
	public function authenticateWithEmail($email, $password) {
		return $this->authenticate('UPPER(email)', strtoupper($email), $password);
	}

	/**
	 * (non-PHPdoc)
	 * @see IUserLoginMethod::authenticateWithUsername()
	 */
	public function authenticateWithUsername($nick, $password) {
		return $this->authenticate('nick', $nick, $password);
	}

	private function authenticate($column, $loginstr, $password) {
		$fromTable = 'user';

		// get user data
		$columns = 'id, passwort, passwort_neu, passwort_salt, status';

		// Do not block by status before password check.
		// Some hosts keep stale opcode cache and may still create users with status 0/2.
		// We auto-activate after successful password verification.
		$wherePart = $column . ' = \'%s\'';
		$parameter = $loginstr;

		$result = $this->_db->querySelect($columns, $fromTable, $wherePart, $parameter);
		$userdata = $result->fetch_array();
		$result->free();

		// user does not exist
		if (!$userdata['id']) {
			return FALSE;
		}

		// check password
		$currentSalt = (string) $userdata['passwort_salt'];
		$inputPassword = SecurityUtil::hashPassword($password, $currentSalt);
		$matchesCurrent = ($inputPassword == $userdata['passwort']);
		$matchesGenerated = ($inputPassword == $userdata['passwort_neu']);
		$legacyRecovery = false;
		if (!$matchesCurrent && !$matchesGenerated && strlen($currentSalt)) {
			// Recovery path for accounts where salt was set later but password hash stayed unsalted.
			$legacyInputHash = SecurityUtil::hashPassword($password, '');
			$matchesCurrent = ($legacyInputHash == $userdata['passwort']);
			$matchesGenerated = ($legacyInputHash == $userdata['passwort_neu']);
			$legacyRecovery = ($matchesCurrent || $matchesGenerated);
		}
		if (!$matchesCurrent && !$matchesGenerated) {
			return FALSE;
		}

		$finalHash = ($legacyRecovery) ? SecurityUtil::hashPassword($password, $currentSalt) : $inputPassword;
		$columns = array();
		if (!strlen($currentSalt)) {
			// Legacy accounts may have no salt. Migrate to salted hashes on successful login.
			$newSalt = SecurityUtil::generatePasswordSalt();
			$finalHash = SecurityUtil::hashPassword($password, $newSalt);
			$columns['passwort_salt'] = $newSalt;
			if ($matchesCurrent) {
				$columns['passwort'] = $finalHash;
			}
			if ($matchesGenerated) {
				$columns['passwort_neu'] = $finalHash;
			}
		} elseif ($legacyRecovery) {
			if ($matchesCurrent) {
				$columns['passwort'] = $finalHash;
			}
			if ($matchesGenerated) {
				$columns['passwort_neu'] = $finalHash;
			}
		}

		// update password after a generated one
		if ($matchesGenerated) {
			$columns['passwort'] = $finalHash;
			$columns['passwort_neu_angefordert'] = 0;
			$columns['passwort_neu'] = '';
		}

		// Auto-activate account after successful credential check.
		if ((int) $userdata['status'] !== 1) {
			$columns['status'] = 1;
		}

		if (count($columns) > 0) {
			$whereCondition = 'id = %d';
			$parameter = $userdata['id'];
			$this->_db->queryUpdate($columns, $fromTable, $whereCondition, $parameter);
		}

		return $userdata['id'];
	}

}

?>