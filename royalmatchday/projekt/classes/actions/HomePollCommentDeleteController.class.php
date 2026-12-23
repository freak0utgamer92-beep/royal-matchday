<?php

class HomePollCommentDeleteController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		HomePollService::ensureSchema($this->_db);
		if (!$this->_websoccer->getUser()->isAdmin()) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$commentId = isset($parameters['comment_id']) ? (int) $parameters['comment_id'] : 0;
		HomePollService::deleteComment($this->_db, $commentId);
		return 'home';
	}
}

?>
