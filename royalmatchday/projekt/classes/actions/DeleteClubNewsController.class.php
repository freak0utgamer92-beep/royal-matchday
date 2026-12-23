<?php
class DeleteClubNewsController implements IActionController {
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
		$newsId = (int) ($parameters['news_id'] ?? 0);
		if ($newsId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$row = ClubNewsDataService::getNewsByIdIncludingUnpublished($this->_db, $newsId);
		if (!$row) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (!ClubNewsDataService::userCanEditNews($this->_db, $this->_websoccer, $row)) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$vereinId = (int) $row['verein_id'];
		ClubNewsDataService::deleteNews($this->_db, $this->_websoccer, $newsId);

		ClubNewsDataService::setFlash('success', $this->_i18n->getMessage('club_news_deleted'), '');
		$_REQUEST['id'] = (string) $vereinId;
		$_GET['id'] = (string) $vereinId;
		$_POST['id'] = (string) $vereinId;
		$_REQUEST['page'] = 'team';
		return 'team';
	}
}
