<?php
class SaveClubNewsController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		ClubNewsDataService::checkCsrf();
		ClubNewsDataService::ensureSchema($this->_db);
		$vereinId = isset($parameters['verein_id']) ? (int) $parameters['verein_id'] : 0;
		$newsId = isset($parameters['news_id']) ? (int) $parameters['news_id'] : 0;
		$title = isset($parameters['title']) ? (string) $parameters['title'] : '';
		$category = isset($parameters['category']) ? (string) $parameters['category'] : '';
		$rawBlocks = isset($_POST['blocks_json']) ? (string) $_POST['blocks_json'] : '';
		if (!strlen(trim($rawBlocks)) && $this->_websoccer->getRequestParameter('blocks_json')) {
			$rawBlocks = (string) $this->_websoccer->getRequestParameter('blocks_json');
		}
		$decoded = ClubNewsDataService::decodeRawBlocksJson($rawBlocks);
		if ($decoded === NULL) {
			throw new Exception(getMessage('club_news_error_invalid_blocks'));
		}
		$files = (isset($_FILES['cn_images']) && is_array($_FILES['cn_images'])) ? $_FILES['cn_images'] : NULL;
		$heroFile = (isset($_FILES['cn_hero_image']) && is_array($_FILES['cn_hero_image'])) ? $_FILES['cn_hero_image'] : NULL;
		$existingHero = isset($_POST['existing_hero_image']) ? (string) $_POST['existing_hero_image'] : '';
		$removeHero = !empty($_POST['remove_hero_image']);
		$status = isset($_POST['status']) ? (string) $_POST['status'] : 'published';
		$published = $status === 'published' ? 1 : 0;
		$publishDate = isset($_POST['publish_date']) ? trim((string) $_POST['publish_date']) : '';
		$publishTime = isset($_POST['publish_time']) ? trim((string) $_POST['publish_time']) : '00:00';
		$publishTimestamp = preg_match('/^\d{4}-\d{2}-\d{2}$/', $publishDate) && preg_match('/^\d{2}:\d{2}$/', $publishTime)
			? (int) strtotime($publishDate . ' ' . $publishTime) : 0;
		$tags = isset($_POST['tags']) ? (string) $_POST['tags'] : '';
		$newId = ClubNewsDataService::saveNewsWithBlocks($this->_db, $this->_websoccer, $vereinId, $newsId, $title, $category, $decoded, $files, $heroFile, $existingHero, $removeHero, $published, $publishTimestamp, $tags);

		// Every saved public club news item is checked for forum sync. Existing news are posted once when saved after this update; the sync table prevents duplicates.
		// The forum bridge selects FTG|Vorstand for that board. A bridge issue must
		// never prevent a manager from saving their WebSoccer news item.
		if ($published) {
			try {
				$publisherFile = dirname(__FILE__) . '/../services/ClubNewsForumPublisherService.class.php';
				if (!class_exists('ClubNewsForumPublisherService') && is_file($publisherFile)) require_once $publisherFile;
				if (class_exists('ClubNewsForumPublisherService')) {
					if (!ClubNewsForumPublisherService::publish($this->_db, $this->_websoccer, (int) $newId)) error_log('Club-News Forum Bridge: Veröffentlichung in Board 59 fehlgeschlagen.');
				}
			} catch (Throwable $e) {
				error_log('Club-News Forum Bridge: ' . $e->getMessage());
			}
		}
		if ($published && $newsId < 1 && class_exists('ManagerMissionService') && $this->_websoccer->getUser()) {
			ManagerMissionService::onClubNewsPublished($this->_websoccer, $this->_db, (int) $this->_websoccer->getUser()->id);
		}

		ClubNewsDataService::setFlash('success', $this->_i18n->getMessage('club_news_saved'), '');
		if (!$published) {
			$_REQUEST['newsid'] = (string) $newId;
			$_GET['newsid'] = (string) $newId;
			$_REQUEST['team'] = (string) $vereinId;
			$_GET['team'] = (string) $vereinId;
			$_REQUEST['page'] = 'club-news-edit';
			return 'club-news-edit';
		}
		$this->_websoccer->addContextParameter('cn_news_detail_id', (int) $newId);
		$_REQUEST['id'] = (string) $newId;
		$_GET['id'] = (string) $newId;
		$_POST['id'] = (string) $newId;
		$_REQUEST['page'] = 'club-news-details';
		return 'club-news-details';
	}
}



