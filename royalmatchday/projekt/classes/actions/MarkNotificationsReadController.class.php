<?php

/**
 * Setzt alle im aktuellen Vereinskontext sichtbaren Benachrichtigungen auf gelesen.
 */
class MarkNotificationsReadController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		NotificationsDataService::markAllAsSeen(
			$this->_websoccer,
			$this->_db,
			(int) $user->id,
			$clubId
		);
		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			'Benachrichtigungen',
			'Alle Benachrichtigungen wurden als gelesen markiert.'
		));
		return null;
	}
}

?>
