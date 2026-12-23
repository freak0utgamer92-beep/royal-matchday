<?php
class CancelAbsenceRequestController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer = $websoccer; $this->_db = $db; }
	public function executeAction($parameters) {
		AbsencesDataService::cancelRequest($this->_websoccer, $this->_db, (int) $parameters['absence_id'], (int) $this->_websoccer->getUser()->id);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('absence_cancel_success'), ''));
		return 'absence';
	}
}
?>
