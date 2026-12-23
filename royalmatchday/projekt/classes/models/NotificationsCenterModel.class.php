<?php

/**
 * Vollständige, filterbare Benachrichtigungsübersicht.
 */
class NotificationsCenterModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return strlen((string) $this->_websoccer->getUser()->username) > 0;
	}

	public function getTemplateParameters() {
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$filter = strtolower(trim((string) $this->_websoccer->getRequestParameter('filter')));
		if (!in_array($filter, array('all', 'unread'), true)) {
			$filter = 'all';
		}
		$all = NotificationsDataService::getLatestNotifications(
			$this->_websoccer,
			$this->_db,
			$this->_i18n,
			(int) $user->id,
			$clubId,
			500
		);
		$unread = 0;
		foreach ($all as $notification) {
			if ((int) $notification['seen'] === 0) {
				$unread++;
			}
		}
		$visible = $all;
		if ($filter === 'unread') {
			$visible = array_values(array_filter($all, function($notification) {
				return (int) $notification['seen'] === 0;
			}));
		}
		return array(
			'notification_center_items' => $visible,
			'notification_center_total' => count($all),
			'notification_center_unread' => $unread,
			'notification_center_filter' => $filter,
		);
	}
}

?>
