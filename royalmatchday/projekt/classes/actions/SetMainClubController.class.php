<?php

class SetMainClubController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		if (!$user || !$user->id) {
			throw new Exception(getMessage('error_access_denied'));
		}
		if (!class_exists('ManagerMainClubService') || !ManagerMainClubService::isEnabled()) {
			throw new Exception(getMessage('manager_main_club_disabled'));
		}

		$clubId = (int) ($parameters['club_id'] ?? 0);
		if ($clubId < 1) {
			throw new Exception(getMessage('manager_main_club_invalid'));
		}

		$userId = (int) $user->id;
		$hadClub = ManagerMainClubService::getLegacyClubId($this->_db, $userId) > 0;
		if ($hadClub && !ManagerMainClubService::canChangeClub($this->_db, $userId)) {
			throw new Exception(getMessage('manager_main_club_change_denied'));
		}

		if (!ManagerMainClubService::setMainClub($this->_websoccer, $this->_db, $userId, $clubId)) {
			throw new Exception(getMessage('manager_main_club_invalid'));
		}
		if (class_exists('DirectTransfersDataService')) {
			DirectTransfersDataService::expireOpenOffersForUserOutsideClub($this->_db, $userId, $clubId);
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('manager_main_club_success_title'),
			getMessage('manager_main_club_success_content')
		));

		return 'managerworld';
	}
}
