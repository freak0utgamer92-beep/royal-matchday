<?php

class HomePollCommentController implements IActionController {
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
		$userId = (int) $this->_websoccer->getUser()->id;
		if ($userId < 1) {
			throw new Exception($this->_i18n->getMessage('homepoll_login_required'));
		}
		$pollId = isset($parameters['poll_id']) ? (int) $parameters['poll_id'] : 0;
		$comment = isset($parameters['comment']) ? (string) $parameters['comment'] : '';
		HomePollService::addComment($this->_db, $pollId, $userId, $comment);
		return 'home';
	}
}

?>
