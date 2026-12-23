<?php
class SocialFeedCommentController implements IActionController {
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
		$text = isset($parameters['text']) ? (string) $parameters['text'] : '';
		SocialFeedDataService::createComment($this->_db, $this->_websoccer, $postId, $text);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('social_feed_saved_comment'), '');
		$this->_websoccer->addContextParameter('sf_post_id', $postId);
		$_GET['post'] = (string) $postId;
		$_REQUEST['post'] = (string) $postId;
		return 'social-feed';
	}
}
