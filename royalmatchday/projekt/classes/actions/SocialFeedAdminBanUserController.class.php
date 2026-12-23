<?php
class SocialFeedAdminBanUserController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$userId = isset($parameters['user_id']) ? (int) $parameters['user_id'] : 0;
		$hours = isset($parameters['hours']) ? (int) $parameters['hours'] : 24;
		SocialFeedDataService::banUserHours($this->_db, $this->_websoccer, $userId, $hours);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('social_feed_admin_banned'), '');
		return 'social-feed';
	}
}
