<?php

/** Global unread mailbox counter for the envelope in the top navigation. */
class MessageCountBlockModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return strlen((string) $this->_websoccer->getUser()->username) > 0;
	}

	public function getTemplateParameters() {
		return array('unreadMessages' => (int) MessagesDataService::countUnseenInboxMessages($this->_websoccer, $this->_db));
	}
}

?>
