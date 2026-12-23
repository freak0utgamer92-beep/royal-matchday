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
 * Disables own user's account.
 */
class DisableAccountController implements IActionController {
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
		if ((int) ($parameters['confirm'] ?? 0) !== 1) {
			throw new Exception(getMessage('cancellation_confirmation_required'));
		}

		// fire user
		$userId = (int) $this->_websoccer->getUser()->id;
		$managedIds = BoardManagementService::getManagedTeamIds($this->_db, $userId);
		if (class_exists('UserCareerDataService')) {
			foreach ($managedIds as $managedId) {
				UserCareerDataService::closeAssignment($this->_db, $userId, (int) $managedId, 'account_closed', 'account_closed');
			}
		}
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$nationalTeamIds = array();
		$ntRes = $this->_db->querySelect('id', 'verein', "user_id = %d AND nationalteam = '1'", (int) $this->_websoccer->getUser()->id, 20);
		while ($nt = $ntRes->fetch_array()) $nationalTeamIds[] = (int) $nt['id'];
		$ntRes->free();
		if ($clubId || count($nationalTeamIds)) {
			$this->_db->queryUpdate(array("user_id" => '', "captain_id" => '', "interimmanager" => '1'),"verein",
					"user_id = %d", $this->_websoccer->getUser()->id);
			if (class_exists('ClubTakeoverApplicationService')) {
				foreach ($nationalTeamIds as $nationalTeamId) {
					ClubTakeoverApplicationService::markNationalTeamVacant($this->_db, $nationalTeamId);
				}
			}
		}

		// disable user
		$this->_db->queryUpdate(array("status" => "0"),"user",
				"id = %d", $this->_websoccer->getUser()->id);

		// logout user
		$authenticatorClasses = explode(",",getConfig("authentication_mechanism"));
		foreach ($authenticatorClasses as $authenticatorClass) {
			$authenticatorClass = trim($authenticatorClass);
			if (!class_exists($authenticatorClass)) {
				throw new Exception("Class not found: " . $authenticatorClass);
			}
			$authenticator = new $authenticatorClass($this->_websoccer);
			$authenticator->logoutUser($this->_websoccer->getUser());
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,getMessage("cancellation_success"),""));

		return "home";
	}

}

?>
