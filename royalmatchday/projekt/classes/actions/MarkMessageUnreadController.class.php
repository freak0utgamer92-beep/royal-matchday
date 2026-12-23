<?php

/** Marks one own inbox message as unread. */
class MarkMessageUnreadController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$id = (int) $parameters['id'];
		$message = MessagesDataService::getMessageById($this->_websoccer, $this->_db, $id);
		if ($message === null || (string) ($message['brief_typ'] ?? '') !== 'eingang') {
			throw new Exception(getMessage('messages_delete_invalidid'));
		}
		$this->_db->queryUpdate(array('gelesen'=>'0'), 'briefe', 'id = %d', $id);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Nachricht als ungelesen markiert.', ''));
		return null;
	}
}

?>
