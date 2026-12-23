<?php
class DeleteLeagueNewsController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
        LeagueNewsDataService::requireEditToken();
		$newsId = (int) ($parameters['news_id'] ?? 0);
		if ($newsId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$row = LeagueNewsDataService::getNewsByIdIncludingUnpublished($this->_db, $newsId);
		if (!$row) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (!LeagueNewsDataService::userCanEditNews($this->_db, $this->_websoccer, $row)) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$ligaId = (int) $row['liga_id'];
		LeagueNewsDataService::deleteNews($this->_db, $newsId);

		$_SESSION['league_news_flash'] = array(
			'type' => 'success',
			'title' => $this->_i18n->getMessage('league_news_deleted'),
			'message' => '',
		);

		$this->_websoccer->addContextParameter('ln_liga_list_id', (int) $ligaId);
		$_REQUEST['id'] = (string) $ligaId;
		$_GET['id'] = (string) $ligaId;
		$_POST['id'] = (string) $ligaId;
		$_REQUEST['page'] = 'league-news';
		return 'league-news';
	}
}
