<?php

class AdventCalendarModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() { return true; }

	public function getTemplateParameters() {
		$user = $this->_websoccer->getUser();
		if (!$user || !(int) $user->id) throw new Exception(getMessage('error_access_denied'));
		$selected = (int) $this->_websoccer->getRequestParameter('door');
		$data = AdventCalendarService::getCalendarView($this->_websoccer, $this->_db, (int) $user->id, $selected);
		$data['active_page'] = 'advent-calendar';
		$data['community_user_id'] = (int) $user->id;
		return $data;
	}
}
?>
