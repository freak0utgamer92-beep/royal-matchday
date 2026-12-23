<?php
class SocialFeedLikeToggleController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$postId = isset($parameters['post_id']) ? (int) $parameters['post_id'] : 0;
		$returnPage = isset($parameters['return_page']) ? trim((string) $parameters['return_page']) : '';
		SocialFeedDataService::toggleLike($this->_db, $this->_websoccer, $postId);
		if ($returnPage === 'home') {
			unset($_GET['post'], $_REQUEST['post']);
			return 'home';
		}
		if ($returnPage === 'media-center') {
			unset($_GET['post'], $_REQUEST['post']);
			$_GET['section'] = $_REQUEST['section'] = 'social';
			return 'media-center';
		}
		$_GET['post'] = (string) $postId;
		$_REQUEST['post'] = (string) $postId;
		return 'social-feed';
	}
}
