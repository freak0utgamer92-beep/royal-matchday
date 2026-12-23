<?php
class ClubNewsEditModel implements IModel {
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
		$user = $this->_websoccer->getUser();
		if ($user->id == NULL) {
			throw new Exception(getMessage('error_access_denied'));
		}

		$newsId = (int) $this->_websoccer->getRequestParameter('newsid');
		$vereinId = (int) $this->_websoccer->getRequestParameter('team');
		if ($vereinId < 1) {
			$vereinId = (int) $user->getClubId($this->_websoccer, $this->_db);
		}

		if ($vereinId < 1 || !ClubNewsDataService::userCanManageClub($this->_db, $this->_websoccer, $vereinId)) {
			throw new Exception(getMessage('error_access_denied'));
		}

		$row = NULL;
		$blocksPayload = array();
		$heroImageFile = '';
		$heroImageUrl = '';
		if ($newsId > 0) {
			$row = ClubNewsDataService::getNewsByIdIncludingUnpublished($this->_db, $newsId);
			if (!$row || (int) $row['verein_id'] !== $vereinId) {
				throw new Exception(getMessage('error_access_denied'));
			}
			if (!ClubNewsDataService::userCanEditNews($this->_db, $this->_websoccer, $row)) {
				throw new Exception(getMessage('error_access_denied'));
			}
			ClubNewsDataService::assertStudioImported($this->_db,$newsId);
			$br = ClubNewsDataService::getBlocksForNews($this->_db, $newsId);
			foreach ($br as $b) {
				$type = (string) $b['block_type'];
				$data = json_decode((string) $b['content_json'], TRUE);
				if (!is_array($data)) {
					$data = array();
				}
				if ($type === ClubNewsDataService::BLK_HERO_IMAGE) {
					$heroImageFile = basename((string) ($data['file'] ?? ''));
					$heroImageUrl = ClubNewsDataService::uploadPublicPath($this->_websoccer, $heroImageFile);
					continue;
				}
				if ($type === ClubNewsDataService::BLK_META) {
					$row['tags'] = (string) ($data['tags'] ?? '');
					continue;
				}
				$blocksPayload[] = array('type' => $type, 'content' => $data);
			}
			$row['status'] = !empty($row['published']) ? 'published' : 'draft';
			$row['publish_date'] = date('Y-m-d', (int) $row['created_at']);
			$row['publish_time'] = date('H:i', (int) $row['created_at']);
		}

		$matches = ClubNewsDataService::getMatchesForClubPicker($this->_websoccer, $this->_db, $vereinId);

		// Fetch squad players and transfer players for dropdowns
		$squadPlayers = ClubNewsDataService::getSquadPlayersForPicker($this->_db, $vereinId);
		$transferPlayers = ClubNewsDataService::getTransferPlayersForPicker($this->_websoccer, $this->_db, $vereinId);

		// Fetch club data
		$club = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $vereinId);
		$club = ClubNewsDataService::enrichClubForView($this->_websoccer, $this->_db, $club);

		$uiLabels = array(
			'remove' => $this->_i18n->getMessage('club_news_editor_remove'),
			'text' => $this->_i18n->getMessage('club_news_block_text'),
			'image' => $this->_i18n->getMessage('club_news_block_image'),
			'quote' => $this->_i18n->getMessage('club_news_block_quote'),
			'list' => $this->_i18n->getMessage('club_news_block_list'),
			'div' => $this->_i18n->getMessage('club_news_block_divider'),
			'club_logo' => $this->_i18n->getMessage('club_news_block_club_logo'),
			'match' => $this->_i18n->getMessage('club_news_block_match'),
			'caption' => $this->_i18n->getMessage('club_news_image_caption'),
			'attribution' => $this->_i18n->getMessage('club_news_quote_attr'),
		);

		return array(
			'cn_csrf' => ClubNewsDataService::csrf(),
			'cn_edit_verein_id' => $vereinId,
			'cn_edit_news' => $row,
			'cn_edit_blocks_json' => LeagueNewsDataService::jsonEncodeForInlineScript($blocksPayload),
			'cn_edit_matches_json' => LeagueNewsDataService::jsonEncodeForInlineScript($matches),
			'cn_editor_ui_json' => LeagueNewsDataService::jsonEncodeForInlineScript($uiLabels),
			'cn_context_root' => rtrim($this->_websoccer->getConfig('context_root'), '/'),
			'cn_categories' => ClubNewsDataService::getCategoryKeys(),
			'cn_squad_players_json' => LeagueNewsDataService::jsonEncodeForInlineScript($squadPlayers),
			'cn_transfer_players_json' => LeagueNewsDataService::jsonEncodeForInlineScript($transferPlayers),
			'cn_club' => $club,
			'cn_hero_image_file' => $heroImageFile,
			'cn_hero_image_url' => $heroImageUrl,
			'cn_default_hero_image_url' => !empty($club['stadium_image']) ? $club['stadium_image'] : rtrim($this->_websoccer->getConfig('context_root'), '/') . '/img/stadium-bg.webp',
		);
	}
}
