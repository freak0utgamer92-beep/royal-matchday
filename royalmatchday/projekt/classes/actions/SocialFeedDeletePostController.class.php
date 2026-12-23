<?php
class SocialFeedDeletePostController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$postId = isset($parameters['post_id']) ? (int) $parameters['post_id'] : 0;
		SocialFeedDataService::deletePost($this->_db, $this->_websoccer, $postId);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('social_feed_deleted_post'), '');
		return 'social-feed';
	}
}
