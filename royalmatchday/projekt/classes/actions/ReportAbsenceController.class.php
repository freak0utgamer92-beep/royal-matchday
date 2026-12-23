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
 * Reports current user as absent.
 */
class ReportAbsenceController implements IActionController {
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

		$userId = $this->_websoccer->getUser()->id;

		// find deputy
		$deputyId = UsersDataService::getUserIdByNick($this->_websoccer, $this->_db, $parameters["deputynick"]);
		if ($deputyId < 1) {
			throw new Exception(getMessage("absence_err_invaliddeputy"));
		}

		// cannot assign to himself
		if ($userId == $deputyId) {
			throw new Exception(getMessage("absence_err_deputyisself"));
		}

		$fromDate = $this->parseDate($parameters['from_date'] ?? '');
		$toDate = $this->parseDate($parameters['to_date'] ?? '') + 86399;
		$permissionKeys = array('lineup','tactics','training','friendlies','squad','loans','contracts','release_players','transfer_offers','accept_offers','sell_players','auctions','sponsors','stadium','fanshop','large_expenses');
		$permissions = array();
		foreach ($permissionKeys as $key) $permissions[$key] = !empty($parameters['permission_' . $key]);
		AbsencesDataService::createRequest($this->_websoccer, $this->_db, $userId, $deputyId, $fromDate, $toDate, array(
			'reason' => $parameters['reason'] ?? 'vacation',
			'private_note' => $parameters['private_note'] ?? '',
			'deputy_note' => $parameters['deputy_note'] ?? '',
			'permission_profile' => $parameters['permission_profile'] ?? 'standard',
			'permissions' => $permissions
		));

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("absence_report_success"),""));

		return 'absence';
	}

	private function parseDate($value) {
		foreach (array('Y-m-d', 'd.m.Y') as $format) {
			$date = DateTime::createFromFormat('!' . $format, trim((string) $value));
			if ($date) return $date->getTimestamp();
		}
		throw new Exception(getMessage('absence_err_invalidperiod'));
	}


}

?>
