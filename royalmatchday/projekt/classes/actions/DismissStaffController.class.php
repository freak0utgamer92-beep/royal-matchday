<?php

/**
 * Dismisses a staff member from the active slot.
 */
class DismissStaffController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		try {
			if (!class_exists('StaffsDataService')) {
				return null;
			}
			if (!StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
				return null;
			}

			$user = $this->_websoccer->getUser();
			$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
			if ($teamId < 1) {
				throw new Exception(getMessage('feature_requires_team'));
			}

			if (StaffCenterService::installed($this->_db)) {
				$center = new StaffCenterService($this->_db, $this->_websoccer);
				if (!empty($center->settings()['enabled'])) {
					throw new DomainException('Bitte löse den Vertrag in der Mitarbeiterzentrale auf.');
				}
			}
			$position = isset($parameters['position']) ? (string) $parameters['position'] : '';
			if (!strlen($position)) {
				throw new Exception('Invalid position.');
			}

			$confirm = isset($parameters['confirm']) ? (string) $parameters['confirm'] : '0';
			$confirmed = ($confirm === '1' || $confirm === 'true' || $confirm === 'on');
			if (!$confirmed) {
				throw new Exception(getMessage('mitarbeiter_error_confirm_required'));
			}

			StaffsDataService::dismissStaff($this->_websoccer, $this->_db, $teamId, $position);

			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('mitarbeiter_success_fired'), ''));

			return 'mitarbeiter';
		} catch (Throwable $e) {
			// Prevent "white page" on action errors.
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR,
				$e->getMessage(), ''));
			return 'mitarbeiter';
		}
	}
}

?>

