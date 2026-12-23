<?php

/**
 * Kleine, globale Datenquelle für den ungelesen-Zähler an der oberen Glocke.
 */
class NotificationCountBlockModel implements IModel {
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
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		return array(
			'unseenNotifications' => (int) NotificationsDataService::countUnseenNotifications(
				$this->_websoccer,
				$this->_db,
				(int) $user->id,
				$clubId
			),
		);
	}
}

?>
