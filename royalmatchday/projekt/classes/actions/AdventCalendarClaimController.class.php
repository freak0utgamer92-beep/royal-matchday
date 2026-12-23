<?php

class AdventCalendarClaimController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		if (!$user || !(int) $user->id) throw new Exception(getMessage('error_access_denied'));
		$result = AdventCalendarService::claim($this->_websoccer, $this->_db, (int) $user->id, (int) $parameters['day']);
		if (!empty($result['already_claimed'])) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_INFO, 'Tür bereits geöffnet', 'Diese Belohnung wurde für dich bereits gutgeschrieben.'));
		} else {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Adventsbelohnung erhalten', 'Tür ' . (int) $result['day'] . ' wurde geöffnet. Die Belohnung ist verbucht.'));
		}
		return 'advent-calendar&door=' . (int) $parameters['day'];
	}
}
?>
