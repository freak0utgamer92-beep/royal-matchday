<?php
class RespondAbsenceRequestController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer = $websoccer; $this->_db = $db; }
	public function executeAction($parameters) {
		$accepted = ($parameters['decision'] ?? '') === 'accept';
		AbsencesDataService::respondToRequest($this->_websoccer, $this->_db, (int) $parameters['absence_id'], (int) $this->_websoccer->getUser()->id, $accepted);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage($accepted ? 'absence_accept_success' : 'absence_decline_success'), ''));
		return 'absence';
	}
}
?>
