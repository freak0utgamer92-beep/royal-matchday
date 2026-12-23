<?php
class ClubNewsDetailsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		ClubNewsDataService::ensureSchema($this->_db);
		ClubNewsDataService::pullFlash($this->_websoccer);
		$ctx = $this->_websoccer->getContextParameters();
		$id = isset($ctx['cn_news_detail_id']) ? (int) $ctx['cn_news_detail_id'] : 0;
		if ($id < 1) {
			if (isset($_GET['id']) && is_scalar($_GET['id'])) {
				$id = (int) $_GET['id'];
			} elseif (isset($_REQUEST['id']) && is_scalar($_REQUEST['id'])) {
				$id = (int) $_REQUEST['id'];
			}
		}
		if ($id < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$row = ClubNewsDataService::getNewsById($this->_db, $id);
		if (!$row) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		require_once __DIR__.'/../services/ClubPublishingService.class.php';
		$studio=ClubNewsDataService::studioSource($this->_db,$id);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($this->_db,(int)$row['verein_id'])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if ($studio && $studio['status']==='published') {
			ClubPublishingService::view($this->_db,$id,(int)($this->_websoccer->getUser()->id??0));
		}

		$rAuth = $this->_db->querySelect('nick', '`user`', 'id = %d', (int) $row['author_user_id'], 1);
		$au = $rAuth->fetch_array();
		$rAuth->free();

		$vereinId = (int) $row['verein_id'];
		$blockRows = ClubNewsDataService::getBlocksForNews($this->_db, $id);
		foreach ($blockRows as $blockRow) {
			if ((string) ($blockRow['block_type'] ?? '') !== ClubNewsDataService::BLK_META) {
				continue;
			}
			$meta = json_decode((string) ($blockRow['content_json'] ?? '{}'), TRUE);
			if (is_array($meta)) {
				$row['tags'] = (string) ($meta['tags'] ?? '');
			}
		}
		$row['publish_time'] = date('H:i', (int) $row['created_at']);
		$blocks = ClubNewsDataService::decodeBlocksFromRows($this->_websoccer, $this->_db, $blockRows, $vereinId);

		$canEdit = ClubNewsDataService::userCanEditNews($this->_db, $this->_websoccer, $row);

		foreach ($row as $k => $v) {
			if (is_string($v)) {
				$row[$k] = LeagueNewsDataService::utf8SafeForView($v);
			}
		}
		$blocks = LeagueNewsDataService::utf8SafeForView($blocks);
		$authorNick = $au ? LeagueNewsDataService::utf8SafeForView((string) $au['nick']) : '';

		$team = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $vereinId);
		$team = ClubNewsDataService::enrichClubForView($this->_websoccer, $this->_db, $team);
		$furtherNews = ClubNewsDataService::getFurtherNewsForClub($this->_websoccer, $this->_db, $this->_i18n, $vereinId, $id, 4);

		return array(
			'cn_csrf'=>ClubNewsDataService::csrf(),
			'cn_article' => $row,
			'cn_article_datetime_formatted' => $this->_websoccer->getFormattedDatetime((int) $row['created_at'], $this->_i18n),
			'cn_club' => $team,
			'cn_author_nick' => $authorNick,
			'cn_blocks' => $blocks,
			'cn_can_edit' => $canEdit,
			'cn_further_news' => LeagueNewsDataService::utf8SafeForView($furtherNews),
			'cn_hero_image' => ClubNewsDataService::getHeroImageUrlForNews($this->_websoccer, $this->_db, $id),
		);
	}
}
