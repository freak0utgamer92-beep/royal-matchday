<?php
class LeagueNewsListModel implements IModel {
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
		LeagueNewsDataService::ensureSchema($this->_db);
		LeagueNewsDataService::pullFlashMessage($this->_websoccer);
		$ctx = $this->_websoccer->getContextParameters();
		$ligaId = isset($ctx['ln_liga_list_id']) ? (int) $ctx['ln_liga_list_id'] : 0;
		if ($ligaId < 1) {
			if (isset($_GET['id']) && is_scalar($_GET['id'])) {
				$ligaId = (int) $_GET['id'];
			} elseif (isset($_REQUEST['id']) && is_scalar($_REQUEST['id'])) {
				$ligaId = (int) $_REQUEST['id'];
			}
		}
		if ($ligaId < 1) {
			$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($clubId > 0) {
				$r = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
				$c = $r->fetch_array();
				$r->free();
				if ($c) {
					$ligaId = (int) $c['liga_id'];
				}
			}
		}
		if ($ligaId < 1) {
			return array(
				'ln_league' => NULL,
				'ln_liga_id' => 0,
				'ln_news' => array(),
				'ln_can_write' => FALSE,
				'ln_needs_league_selection' => TRUE,
				'ln_all_leagues' => LeagueDataService::getLeaguesSortedByCountry($this->_websoccer, $this->_db),
			);
		}

		$league = LeagueDataService::getLeagueById($this->_websoccer, $this->_db, $ligaId);
		if (!isset($league['league_id'])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$filter = isset($_GET['filter']) && is_scalar($_GET['filter']) ? trim((string) $_GET['filter']) : '';
		if (!in_array($filter, array('', 'bericht', 'vorschau', 'tabelle', 'pokal'), true)) {
			$filter = '';
		}
		$news = LeagueNewsDataService::getNewsForLeague($this->_db, $ligaId, 50, 0, $filter);
		$ctxRoot = rtrim((string) $this->_websoccer->getConfig('context_root'), '/');
		$leagueNameLc = strtolower((string) ($league['league_name'] ?? ''));
		$banner = 'asset_stadium_default_medium_night.webp';
		foreach (array('bundesliga' => 'bundesliga-banner.png', '2. bundesliga' => '2-bundesliga-banner.png', 'premier' => 'premier-league-banner.png', 'la liga' => 'laliga-banner.png', 'serie a' => 'serie-a-banner.png', 'ligue 1' => 'ligue-1-banner.png', 'eredivisie' => 'eredivisie-banner.png') as $needle => $file) {
			if (strpos($leagueNameLc, $needle) !== false) { $banner = $file; break; }
		}
		$headerBackgroundUrl = $ctxRoot . '/img/league-banners/' . $banner;
		if ($banner === 'asset_stadium_default_medium_night.webp') { $headerBackgroundUrl = $ctxRoot . '/img/assets/stadium/' . $banner; }
		foreach ($news as &$item) {
			$isCup = trim((string) ($item['cup_pokalname'] ?? '')) !== '';
			$category = (string) ($item['category'] ?? 'sonder');
			if ($isCup) {
				$item['type_key'] = 'pokal'; $item['type_label'] = 'Pokalnews'; $item['type_color'] = '#8B5CF6';
				$item['image_url'] = $ctxRoot . '/img/nationalcup-themes/dfb-pokal-bg.jpg';
			} elseif ($category === LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU) {
				$item['type_key'] = 'vorschau'; $item['type_label'] = 'Spieltagsvorschau'; $item['type_color'] = '#C0392B';
				$item['image_url'] = $ctxRoot . '/img/assets/stadium/asset_stadium_default_medium_night.webp';
			} elseif ($category === LeagueNewsDataService::CAT_SPIELTAG_BERICHT) {
				$item['type_key'] = 'bericht'; $item['type_label'] = 'Spieltagsbericht'; $item['type_color'] = '#2563EB';
				$item['image_url'] = $ctxRoot . '/img/match-pitch-reference.png';
			} elseif (in_array($category, array(LeagueNewsDataService::CAT_SAISON_ANALYSE, LeagueNewsDataService::CAT_TRANSFER_ANALYSE), true)) {
				$item['type_key'] = 'tabelle'; $item['type_label'] = 'Tabellennews'; $item['type_color'] = '#D4AF37';
				$item['image_url'] = $ctxRoot . '/img/league-banners/bundesliga-banner.png';
			} else {
				$item['type_key'] = 'info'; $item['type_label'] = 'Liga-Info'; $item['type_color'] = '#10B981';
				$item['image_url'] = $ctxRoot . '/img/assets/stadium/asset_stadium_default_medium.webp';
			}
			$customHero = LeagueNewsDataService::getHeroImageUrl($this->_websoccer, $this->_db, (int) $item['id']);
			if (strlen($customHero)) {
				$item['image_url'] = $customHero;
			}
			$item['teaser'] = trim((string) ($item['matchday_phase'] ?? ''));
			if ($item['teaser'] === '') {
				$item['teaser'] = $item['type_label'] . ' zur ' . (string) ($league['league_name'] ?? 'Liga') . '.';
			}
		}
		unset($item);
		$u = $this->_websoccer->getUser();
		$uid = ($u->id !== NULL) ? (int) $u->id : 0;
		$canWrite = $uid > 0 && LeagueNewsDataService::userCanManageLeague($this->_db, $this->_websoccer, $ligaId);

		return array(
			'ln_league' => $league,
			'ln_liga_id' => $ligaId,
			'ln_news' => $news,
			'ln_can_write' => $canWrite,
			'ln_filter' => $filter,
			'ln_header_background_url' => $headerBackgroundUrl,
			'ln_needs_league_selection' => FALSE,
			'ln_all_leagues' => array(),
		);
	}
}
