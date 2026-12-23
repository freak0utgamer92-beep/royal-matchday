<?php
class SocialFeedPostController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		SocialFeedDataService::ensureSchema($this->_db);
		$text = isset($parameters['text']) ? (string) $parameters['text'] : '';
		$linkUrl = isset($parameters['link_url']) ? (string) $parameters['link_url'] : '';
		$linkLabel = isset($parameters['link_label']) ? (string) $parameters['link_label'] : '';
		$feedCategory = isset($parameters['feed_category']) ? (string) $parameters['feed_category'] : (string) ($this->_websoccer->getRequestParameter('feed_category') ?: 'social');
		// Einige Action-Dispatcher liefern nicht alle POST-Felder in $parameters zuverlässig mit.
		// Daher actor_verein_id direkt aus dem Request lesen.
		$actorRaw = $this->_websoccer->getRequestParameter('actor_verein_id');
		$actorVereinId = ($actorRaw !== NULL && is_numeric($actorRaw)) ? (int) $actorRaw : 0;
		if ($actorVereinId < 1) {
			$actorVereinId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		}
		if ($actorVereinId < 1) {
			throw new Exception(getMessage('social_feed_err_no_club'));
		}
		$articleId = filter_var($this->_websoccer->getRequestParameter('club_article_id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
		if ($articleId) {
			$linkUrl = '?page=club-news-details&id='.$articleId;
		}
		// createPost() prüft Berechtigung (Verein oder Nationalteam) serverseitig.
		SocialFeedDataService::createPost($this->_db, $this->_websoccer, $actorVereinId, $text, $linkUrl, $linkLabel, $feedCategory);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('social_feed_saved_post'), '');
		$returnPage = isset($parameters['return_page']) ? (string) $parameters['return_page'] : (string) ($this->_websoccer->getRequestParameter('return_page') ?: '');
		if ($returnPage === 'media-center') {
			$_GET['section'] = $_REQUEST['section'] = 'social';
			return 'media-center';
		}
		return 'social-feed';
	}
}
