<?php
class SocialFeedDeleteCommentController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$commentId = isset($parameters['comment_id']) ? (int) $parameters['comment_id'] : 0;
		$c = SocialFeedDataService::getCommentById($this->_db, $commentId);
		$postId = $c ? (int) $c['post_id'] : 0;
		SocialFeedDataService::deleteComment($this->_db, $this->_websoccer, $commentId);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('social_feed_deleted_comment'), '');
		if ($postId > 0) {
			$_GET['post'] = (string) $postId;
			$_REQUEST['post'] = (string) $postId;
		}
		return 'social-feed';
	}
}
