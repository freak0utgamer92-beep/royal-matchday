<?php
/** Permanently deletes a manager-owned selection of inbox/outbox messages. */
class DeleteMessagesController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$rawIds = isset($parameters['ids']) ? (string) $parameters['ids'] : '';
		$ids = preg_split('/\s*,\s*/', $rawIds, -1, PREG_SPLIT_NO_EMPTY);
		$deleted = MessagesDataService::deleteMessagesForUser($this->_websoccer, $this->_db, $ids);
		if ($deleted < 1) {
			throw new Exception('Bitte mindestens eine gültige Nachricht auswählen.');
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			$deleted === 1 ? 'Die Nachricht wurde gelöscht.' : $deleted . ' Nachrichten wurden gelöscht.',
			''
		));
		return null;
	}
}
?>
