<?php

/**
 * Hires a staff member from the market.
 */
class HireStaffController implements IActionController {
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
					try {
						if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($_POST['staff_token'] ?? null)
							|| !hash_equals(StaffCenterService::csrf(), $_POST['staff_token'])) {
							throw new DomainException('Bitte öffne die Mitarbeiterzentrale erneut.');
						}
						$message = $center->update($teamId, (int)$user->id, $_POST);
						$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, $message, ''));
					} catch (DomainException $error) {
						$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, $error->getMessage(), ''));
					} catch (Throwable $error) {
						$reference = PageDiagnosticsHelper::logError($error, 'mitarbeiter/'.(($_POST['operation']??'')==='task'?'aufgaben':'personal'));
						$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, 'Die Änderung konnte nicht gespeichert werden. Fehlerreferenz '.$reference.'.', ''));
					}
					$_GET['staff_tab'] = is_string($_POST['staff_tab'] ?? null) ? $_POST['staff_tab'] : 'overview';
					return 'mitarbeiter';
				}
			}
			$staffId = isset($parameters['id']) ? (int) $parameters['id'] : 0;
			if ($staffId < 1) {
				throw new Exception('Invalid staff ID.');
			}

			$staff = StaffsDataService::getStaffMemberById($this->_db, $staffId);
			if (!$staff) {
				throw new Exception('Invalid staff.');
			}
			if ((int) $staff['team_id'] !== 0 || $staff['status'] !== 'market') {
				throw new Exception('Illegal staff selection.');
			}

			$position = (string) $staff['position'];
			$existing = StaffsDataService::getActiveStaffByPosition($this->_db, $teamId, $position);
			if ($existing) {
				throw new Exception(getMessage('mitarbeiter_error_slot_not_free'));
			}

			StaffsDataService::hireStaff($this->_websoccer, $this->_db, $teamId, $staffId);

			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('mitarbeiter_success_hired'), ''));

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

