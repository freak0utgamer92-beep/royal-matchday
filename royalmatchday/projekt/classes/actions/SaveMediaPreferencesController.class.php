<?php
class SaveMediaPreferencesController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$userId = ($user->id !== null) ? (int) $user->id : 0;
		if ($userId < 1) throw new Exception(getMessage(MSG_KEY_ERROR_NOT_LOGGED_IN));
		MediaPreferenceService::savePreferences($this->_db, $userId, $parameters);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Medienfilter gespeichert.', 'Die Auswahl gilt jetzt auch für den Social Feed auf der Startseite.'));
		return null;
	}
}
?>
