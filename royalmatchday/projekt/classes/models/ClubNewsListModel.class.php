<?php
class ClubNewsListModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_teamId;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$this->_teamId = (int) $this->_websoccer->getRequestParameter('team');
		if ($this->_teamId < 1) {
			header('Location: ' . $this->_websoccer->getInternalUrl('media-center', 'section=clubnews'), true, 302);
			exit;
		}
		return true;
	}

	public function getTemplateParameters() {
		ClubNewsDataService::ensureSchema($this->_db);
		ClubNewsDataService::pullFlash($this->_websoccer);

		if (LeagueVisibilityService::isHiddenClub($this->_db,$this->_teamId)) throw new DomainException(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		$canWrite=(int)$this->_websoccer->getUser()->id>0
			&& ClubNewsDataService::userCanManageClub($this->_db,$this->_websoccer,$this->_teamId);
		$drafts=$canWrite && $this->_websoccer->getRequestParameter('drafts')==='1';
		$category = trim((string) $this->_websoccer->getRequestParameter('cat'));
		if (!in_array($category, ClubNewsDataService::getCategoryKeys(), true)) {
			$category = '';
		}
		$page = max(1, (int) $this->_websoccer->getRequestParameter('p'));
		$perPage = 12;
		$where = 'N.verein_id = %d AND N.published = '.($drafts?'0':'1');
		$params = array($this->_teamId);
        if (!$drafts && ClubPublishingService::ready($this->_db)) {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM club_news_studio S WHERE S.news_id=N.id AND S.channel_club=0)';
        }
		if ($category !== '') {
			$where .= " AND N.category = '%s'";
			$params[] = $category;
		}

		$countResult = $this->_db->querySelect(
			'COUNT(*) AS hits',
			ClubNewsDataService::T_NEWS . ' AS N',
			$where,
			$params,
			1
		);
		$countRow = $countResult->fetch_array();
		$countResult->free();
		$total = (int) ($countRow['hits'] ?? 0);
		$totalPages = max(1, (int) ceil($total / $perPage));
		$page = min($page, $totalPages);
		$offset = ($page - 1) * $perPage;

		$columns = array(
			'N.id' => 'id',
			'N.verein_id' => 'verein_id',
			'N.title' => 'title',
			'N.category' => 'category',
			'N.created_at' => 'created_at',
			'U.nick' => 'author_nick',
		);
		$from = ClubNewsDataService::T_NEWS . ' AS N LEFT JOIN `user` AS U ON U.id = N.author_user_id';
		$result = $this->_db->querySelect(
			$columns,
			$from,
			$where . ' ORDER BY N.created_at DESC, N.id DESC',
			$params,
			$offset . ',' . $perPage
		);
		$items = array();
		while ($row = $result->fetch_array()) {
			$row['date_formatted'] = $this->_websoccer->getFormattedDatetime((int) $row['created_at'], $this->_i18n);
			$row['hero_image'] = ClubNewsDataService::getHeroImageUrlForNews(
				$this->_websoccer,
				$this->_db,
				(int) $row['id']
			);
			$row['excerpt'] = $this->getExcerpt((int) $row['id']);
			$row['tags'] = '';
			$items[] = $row;
		}
		$result->free();

		$club = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $this->_teamId);
		if (!$club) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$club = ClubNewsDataService::enrichClubForView($this->_websoccer, $this->_db, $club);

		return array(
			'cn_list_club' => LeagueNewsDataService::utf8SafeForView($club),
			'cn_list_verein_id' => $this->_teamId,
			'cn_list_category' => $category,
			'cn_list_page' => $page,
			'cn_list_total_pages' => $totalPages,
			'cn_categories' => ClubNewsDataService::getCategoryKeys(),
			'cn_news_list' => LeagueNewsDataService::utf8SafeForView($items),
			'cn_can_write' => $canWrite,
			'cn_list_drafts' => $drafts,
			'cn_csrf' => ClubNewsDataService::csrf(),
		);
	}

	private function getExcerpt($newsId) {
		$studio = ClubPublishingService::get($this->_db, $newsId);
		if ($studio) {
			$document = $studio['document'];
			if (!empty($document['subtitle'])) return $document['subtitle'];
			foreach ($document['blocks'] as $block) {
				if ($block['type']==='text' && !empty($block['html'])) {
					return trim(strip_tags($block['html']));
				}
			}
		}
		foreach (ClubNewsDataService::getBlocksForNews($this->_db, $newsId) as $block) {
			if (($block['block_type'] ?? '') !== ClubNewsDataService::BLK_TEXT) {
				continue;
			}
			$data = json_decode((string) ($block['content_json'] ?? ''), true);
			$text = is_array($data) ? trim(strip_tags((string) ($data['body'] ?? ''))) : '';
			if ($text !== '') {
				return $text;
			}
		}
		return '';
	}
}
