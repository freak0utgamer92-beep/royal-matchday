<?php

/**
 * Setzt eine einzelne Benachrichtigung auf gelesen und leitet anschließend
 * zum eigentlichen Ziel der Meldung weiter.
 */
class MarkNotificationReadController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		if (!$user || !$user->id) {
			throw new Exception(getMessage('error_access_denied'));
		}

		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$target = NotificationsDataService::markOneAsSeenAndGetTarget(
			$this->_websoccer,
			$this->_db,
			(int) $user->id,
			$clubId,
			(int) ($parameters['id'] ?? 0)
		);

		$page = is_array($target) && strlen($target['page']) ? $target['page'] : 'notifications-center';
		$query = is_array($target) ? (string) $target['query'] : '';
		$url = $this->_websoccer->getInternalUrl($page, $query);
		if (!headers_sent()) {
			header('Location: ' . $url, true, 303);
			exit;
		}
		return $page;
	}
}

?>
