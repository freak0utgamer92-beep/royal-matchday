<?php
class SocialFeedFollowToggleController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$vereinId = isset($parameters['verein_id']) ? (int) $parameters['verein_id'] : 0;
		SocialFeedDataService::toggleFollow($this->_db, $this->_websoccer, $vereinId);
		$post = $this->_websoccer->getRequestParameter('post');
		if ($post !== NULL && is_numeric($post)) {
			$_GET['post'] = (string) (int) $post;
			$_REQUEST['post'] = (string) (int) $post;
		}
		return 'social-feed';
	}
}
