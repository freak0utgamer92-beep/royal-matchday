<?php
class SocialFeedClubReplyController implements IActionController {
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
		$text = isset($parameters['text']) ? (string) $parameters['text'] : '';
		$c = SocialFeedDataService::getCommentById($this->_db, $commentId);
		if (!$c) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$postId = (int) $c['post_id'];
		SocialFeedDataService::createClubReply($this->_db, $this->_websoccer, $commentId, $text);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('social_feed_saved_reply'), '');
		$_GET['post'] = (string) $postId;
		$_REQUEST['post'] = (string) $postId;
		return 'social-feed';
	}
}
